<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\Refocus;

use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\DoubtRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\MentorWorkflowRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Exceptions\StalePlannerConflictException;
use CNM\Dashboard\Exceptions\WeeklyReviewConflictException;
use CNM\Dashboard\Services\ChapterPriorityEngine;
use CNM\Dashboard\Services\Mentoring\MentorWorkflowService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * Domain Service for REFOCUS Weekly Review & Mentorship v1.
 *
 * Reuses existing stores and services without creating duplicate systems:
 * - Canonical planner & revision guards: `PlanJourneyService` (`power_planner/default`)
 * - Focus Block sessions: `wp_cnm_focus_sessions` (per-date midnight-split attribution)
 * - Learning & checkpoint attempts: `PracticeLoopRepository` (`wp_cnm_checkpoint_attempts`, `wp_cnm_practice_events`, `wp_cnm_practice_reassessments`)
 * - Mock Autopsy records: `wp_cnm_mock_autopsies`, `wp_cnm_mock_autopsy_items`
 * - Topic ratings & priority engine: `rank_snapshot`, `ChapterPriorityEngine`, `CourseRepository`
 * - Wins & doubts: `wp_cnm_win_vault`, `DoubtRepository` (`wp_cnm_doubts`)
 * - Mentoring & shared snapshots: `MentorWorkflowService`, `MentorWorkflowRepository` (`wp_cnm_mentor_shared_reviews`, `wp_cnm_mentor_review_feedback`)
 */
class WeeklyReviewService
{
    public const REVIEW_STATUS_LABELS = [
        'not_started' => 'Not started',
        'draft'       => 'Draft',
        'completed'   => 'Completed',
    ];

    public const MENTORSHIP_STATUS_LABELS = [
        'not_shared'         => 'Not shared',
        'awaiting_feedback'  => 'Awaiting feedback',
        'feedback_available' => 'Feedback available',
        'discussion_closed'  => 'Discussion closed',
    ];

    public const BLOCKER_OPTIONS = [
        'workload'                   => 'Workload',
        'concept_difficulty'         => 'Concept difficulty',
        'practice_gap'               => 'Practice gap',
        'distractions_interruptions' => 'Distractions/interruptions',
        'tiredness'                  => 'Tiredness',
        'schedule_changes'           => 'Schedule changes',
        'other'                      => 'Other',
    ];

    public const PROPOSAL_TYPES = [
        'move_task'              => [
            'label'           => 'Move existing work',
            'task_type'       => 'Revision',
            'default_minutes' => 45,
            'creates_new'     => false,
        ],
        'reduce_scope'           => [
            'label'           => 'Reduce scope',
            'task_type'       => 'Practice',
            'default_minutes' => 30,
            'creates_new'     => false,
        ],
        'add_concept'            => [
            'label'           => 'Add relevant concept work',
            'task_type'       => 'Theory',
            'default_minutes' => 35,
            'creates_new'     => true,
        ],
        'add_practice'           => [
            'label'           => 'Add independent practice',
            'task_type'       => 'Practice',
            'default_minutes' => 40,
            'creates_new'     => true,
        ],
        'schedule_correction'    => [
            'label'           => 'Schedule correction/reassessment',
            'task_type'       => 'Revision',
            'default_minutes' => 25,
            'creates_new'     => true,
        ],
        'rebalance_availability' => [
            'label'           => 'Rebalance around changed availability',
            'task_type'       => 'Revision',
            'default_minutes' => 45,
            'creates_new'     => false,
        ],
        'custom_action'          => [
            'label'           => 'Student-defined action',
            'task_type'       => 'Practice',
            'default_minutes' => 30,
            'creates_new'     => true,
        ],
    ];

    public const ORIGINAL_HISTORY_UNAVAILABLE_NOTICE = 'Based on the current saved plan; original commitment history unavailable.';

    protected wpdb $wpdb;
    protected UniversalToolRepository $toolRepo;
    protected EntitlementRepository $entitlementRepo;
    protected CourseRepository $courseRepo;
    protected CheckpointRepository $checkpointRepo;
    protected PracticeLoopRepository $practiceRepo;
    protected DoubtRepository $doubtRepo;
    protected PlanJourneyService $planService;
    protected WeeklyPlannerService $weeklyPlannerService;
    protected MentorWorkflowRepository $mentorRepo;
    protected MentorWorkflowService $mentorService;

    /** @var array<string, string> */
    protected array $simulatedFailures = [];

    /** @var callable|null */
    protected $failureInjectionHook = null;

    public function __construct(
        ?wpdb $wpdb = null,
        ?UniversalToolRepository $toolRepo = null,
        ?EntitlementRepository $entitlementRepo = null,
        ?CourseRepository $courseRepo = null,
        ?CheckpointRepository $checkpointRepo = null,
        ?PracticeLoopRepository $practiceRepo = null,
        ?DoubtRepository $doubtRepo = null,
        ?PlanJourneyService $planService = null,
        ?WeeklyPlannerService $weeklyPlannerService = null,
        ?MentorWorkflowRepository $mentorRepo = null,
        ?MentorWorkflowService $mentorService = null
    ) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->toolRepo = $toolRepo ?? (function_exists('cnm_app') ? cnm_app(UniversalToolRepository::class) : new UniversalToolRepository());
        $this->entitlementRepo = $entitlementRepo ?? (function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository($this->wpdb));
        $this->courseRepo = $courseRepo ?? (function_exists('cnm_app') ? cnm_app(CourseRepository::class) : new CourseRepository($this->entitlementRepo, $this->wpdb));
        $this->checkpointRepo = $checkpointRepo ?? (function_exists('cnm_app') ? cnm_app(CheckpointRepository::class) : new CheckpointRepository($this->courseRepo));
        $this->practiceRepo = $practiceRepo ?? (function_exists('cnm_app') ? cnm_app(PracticeLoopRepository::class) : new PracticeLoopRepository($this->wpdb));
        $this->doubtRepo = $doubtRepo ?? (function_exists('cnm_app') ? cnm_app(DoubtRepository::class) : new DoubtRepository($this->wpdb));
        $this->planService = $planService ?? new PlanJourneyService($this->toolRepo);
        $this->weeklyPlannerService = $weeklyPlannerService ?? new WeeklyPlannerService($this->planService, $this->toolRepo, null, $this->wpdb);
        $this->mentorRepo = $mentorRepo ?? (function_exists('cnm_app') ? cnm_app(MentorWorkflowRepository::class) : new MentorWorkflowRepository($this->wpdb));
        $this->mentorService = $mentorService ?? (function_exists('cnm_app') ? cnm_app(MentorWorkflowService::class) : new MentorWorkflowService($this->mentorRepo, $this->planService, $this->practiceRepo, $this->doubtRepo, $this->toolRepo, $this->wpdb));
    }

    public function getPlanJourneyService(): PlanJourneyService
    {
        return $this->planService;
    }

    /**
     * Normalize `PlanJourneyService::getRawPlannerState` tuple `[$rawData, $revision, $rowExists]`
     * into an associative array `['data' => $rawData, 'revision' => $revision]`.
     *
     * @return array{data:array<string,mixed>,revision:int}
     */
    protected function fetchRawPlannerState(int $studentId): array
    {
        $info = $this->planService->getRawPlannerState($studentId);
        $data = isset($info['data']) && is_array($info['data'])
            ? $info['data']
            : (isset($info[0]) && is_array($info[0]) ? $info[0] : []);
        $rev = isset($info['revision'])
            ? (int) $info['revision']
            : (int) ($info[1] ?? ($data['revision'] ?? 0));
        return [
            'data'     => $data,
            'revision' => $rev,
        ];
    }

    /**
     * Extract unscheduled tasks from `power_planner/default` supporting both `unscheduled` and `unscheduled_tasks`.
     *
     * @param array<string, mixed> $rawPlannerData
     * @return array<int, mixed>
     */
    protected function extractUnscheduledTasks(array $rawPlannerData): array
    {
        $merged = [];
        if (isset($rawPlannerData['unscheduled']) && is_array($rawPlannerData['unscheduled'])) {
            $merged = array_merge($merged, $rawPlannerData['unscheduled']);
        }
        if (isset($rawPlannerData['unscheduled_tasks']) && is_array($rawPlannerData['unscheduled_tasks'])) {
            $merged = array_merge($merged, $rawPlannerData['unscheduled_tasks']);
        }
        return $merged;
    }

    public function setSimulatedFailure(string $sourceKey, string $message): void
    {
        $this->simulatedFailures[$sourceKey] = $message;
    }

    public function clearSimulatedFailures(): void
    {
        $this->simulatedFailures = [];
    }

    public function setFailureInjectionHook(?callable $hook): void
    {
        $this->failureInjectionHook = $hook;
    }

    public function clearFailureInjectionHook(): void
    {
        $this->failureInjectionHook = null;
    }

    /**
     * Trigger deterministic failure checkpoints for tests & disposable browser fixtures:
     * - `read_workspace`
     * - `save_reflection`
     * - `save_proposals_draft`
     * - `after_first_planner_mutation`
     * - `before_final_review_save`
     * - `share_review`
     *
     * @param array<string, mixed> $context
     */
    protected function triggerFailureCheckpointIfArmed(int $studentId, string $checkpoint, array $context = []): void
    {
        if ($this->failureInjectionHook !== null) {
            ($this->failureInjectionHook)($checkpoint, $studentId, $context);
        }

        if (isset($this->simulatedFailures[$checkpoint])) {
            $msg = $this->simulatedFailures[$checkpoint];
            unset($this->simulatedFailures[$checkpoint]);
            throw new RuntimeException($msg, 503);
        }

        if ($studentId > 0 && !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true))) {
            $transientKey = 'cnm_test_wr_fail_' . $studentId;
            $cfg = get_transient($transientKey);
            if (is_array($cfg) && (int) ($cfg['remaining'] ?? 0) > 0) {
                $armedOp = strtolower(trim((string) ($cfg['operation'] ?? ($cfg['source'] ?? ''))));
                if ($armedOp === $checkpoint || $armedOp === 'all') {
                    $cfg['remaining'] = (int) $cfg['remaining'] - 1;
                    if ($cfg['remaining'] <= 0) {
                        delete_transient($transientKey);
                    } else {
                        set_transient($transientKey, $cfg, 300);
                    }
                    throw new RuntimeException((string) ($cfg['message'] ?? "Simulated Weekly Review failure at {$checkpoint}."), 503);
                }
            }
        }
    }

    /**
     * Resolve week boundaries (Monday–Sunday) in the student's timezone.
     *
     * @return array{
     *   week_key:string,
     *   iso_year:int,
     *   iso_week:int,
     *   monday_date:string,
     *   sunday_date:string,
     *   range_label:string,
     *   is_current_week:bool,
     *   is_week_so_far:bool,
     *   week_progress_label:?string,
     *   next_week_key:string,
     *   next_monday_date:string,
     *   next_sunday_date:string,
     *   next_range_label:string,
     *   next_week_days:array<int, array{date:string,day_short:string,day_label:string}>,
     *   prev_week_key:string,
     *   student_today:string,
     *   timezone:string
     * }
     */
    public function resolveWeekBounds(int $studentId, ?string $weekKey = null): array
    {
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $now = $this->planService->resolveStudentNow($studentId, $tz);
        $studentToday = $now->format('Y-m-d');
        $currentWeekKey = sprintf('%04d-W%02d', (int) $now->format('o'), (int) $now->format('W'));

        $targetWeekKey = ($weekKey !== null && trim($weekKey) !== '') ? strtoupper(trim($weekKey)) : $currentWeekKey;
        if (!preg_match('/^(\d{4})-W(\d{2})$/', $targetWeekKey, $m)) {
            throw new InvalidArgumentException('Invalid week_key format. Expected YYYY-Www.');
        }

        $isoYear = (int) $m[1];
        $isoWeek = (int) $m[2];
        if ($isoWeek < 1 || $isoWeek > 53) {
            throw new InvalidArgumentException('Invalid ISO week number.');
        }

        $monday = $now->setISODate($isoYear, $isoWeek, 1)->setTime(0, 0, 0);
        if ((int) $monday->format('o') !== $isoYear || (int) $monday->format('W') !== $isoWeek) {
            throw new InvalidArgumentException('Invalid ISO week for the specified year.');
        }
        $sunday = $monday->modify('+6 days');
        $mondayStr = $monday->format('Y-m-d');
        $sundayStr = $sunday->format('Y-m-d');

        $nextMonday = $monday->modify('+7 days');
        $nextSunday = $nextMonday->modify('+6 days');
        $nextWeekKey = sprintf('%04d-W%02d', (int) $nextMonday->format('o'), (int) $nextMonday->format('W'));

        $prevMonday = $monday->modify('-7 days');
        $prevWeekKey = sprintf('%04d-W%02d', (int) $prevMonday->format('o'), (int) $prevMonday->format('W'));

        $isCurrentWeek = ($targetWeekKey === $currentWeekKey);
        $isWeekSoFar = ($mondayStr <= $studentToday && $studentToday <= $sundayStr);

        $nextWeekDays = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $nextMonday->modify("+{$i} days");
            $nextWeekDays[] = [
                'date'      => $d->format('Y-m-d'),
                'day_short' => $d->format('D'),
                'day_label' => $d->format('D, j M'),
            ];
        }

        return [
            'week_key'            => $targetWeekKey,
            'iso_year'            => $isoYear,
            'iso_week'            => $isoWeek,
            'monday_date'         => $mondayStr,
            'sunday_date'         => $sundayStr,
            'range_label'         => $this->formatDateRangeLabel($monday, $sunday),
            'is_current_week'     => $isCurrentWeek,
            'is_week_so_far'      => $isWeekSoFar,
            'week_progress_label' => $isWeekSoFar ? 'Week so far' : null,
            'next_week_key'       => $nextWeekKey,
            'next_monday_date'    => $nextMonday->format('Y-m-d'),
            'next_sunday_date'    => $nextSunday->format('Y-m-d'),
            'next_range_label'    => $this->formatDateRangeLabel($nextMonday, $nextSunday),
            'next_week_days'      => $nextWeekDays,
            'prev_week_key'       => $prevWeekKey,
            'student_today'       => $studentToday,
            'timezone'            => $tz->getName(),
        ];
    }

    protected function formatDateRangeLabel(DateTimeImmutable $start, DateTimeImmutable $end): string
    {
        if ($start->format('Y') !== $end->format('Y')) {
            return $start->format('j M Y') . ' – ' . $end->format('j M Y');
        }
        if ($start->format('M') !== $end->format('M')) {
            return $start->format('j M') . ' – ' . $end->format('j M Y');
        }
        return $start->format('j') . '–' . $end->format('j M Y');
    }

    /**
     * Alias entry point used by RefocusWeeklyReviewController::getWorkspace().
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function getWorkspace(int $studentId, array $params = [], array $context = []): array
    {
        $isParentViewer = !empty($context['is_parent_viewer']) || !empty($params['is_parent_view']);
        $options = array_merge($params, [
            'is_parent_view' => $isParentViewer,
            'can_edit'       => !$isParentViewer,
        ]);
        return $this->getWorkspaceEnvelope($studentId, $options);
    }

    /**
     * Build complete Weekly Review workspace & home envelope (zero DB mutations on read).
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getWorkspaceEnvelope(int $studentId, array $options = []): array
    {
        $this->triggerFailureCheckpointIfArmed($studentId, 'read_workspace', $options);

        $isParentView = !empty($options['is_parent_view']);
        $canEdit = !$isParentView && (!array_key_exists('can_edit', $options) || !empty($options['can_edit']));
        $requestedWeekKey = isset($options['week_key']) && trim((string) $options['week_key']) !== ''
            ? trim((string) $options['week_key'])
            : null;
        $requestedView = isset($options['view']) && trim((string) $options['view']) !== ''
            ? strtolower(trim((string) $options['view']))
            : null;
        $requestedStep = isset($options['step']) && is_numeric($options['step'])
            ? max(1, min(3, (int) $options['step']))
            : null;

        $weekBounds = $this->resolveWeekBounds($studentId, $requestedWeekKey);
        $weekKey = $weekBounds['week_key'];

        // 1. Load canonical planner state read-only
        $this->wpdb->last_error = '';
        $rawPlannerInfo = $this->fetchRawPlannerState($studentId);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Planner database read error: ' . $this->wpdb->last_error, 503);
        }
        $rawPlannerData = is_array($rawPlannerInfo['data'] ?? null) ? $rawPlannerInfo['data'] : [];
        $plannerRevision = (int) ($rawPlannerInfo['revision'] ?? 0);

        // 2. Load saved wp_cnm_weekly_reviews row for this week (or hydrate from legacy power_planner.reviews if present)
        $reviewRecord = $this->loadReviewRowReadOnly($studentId, $weekBounds, $rawPlannerData);

        // 3. Synchronize mentorship_status with assigned mentor & shared review / feedback state
        $mentorshipData = $this->buildMentorshipStateReadOnly($studentId, $weekKey, $reviewRecord, $rawPlannerData);
        $mentorshipStatus = (string) $mentorshipData['mentorship_status'];
        $reviewStatus = (string) $reviewRecord['review_status'];

        // 4. Build Step 1 Evidence (if review is completed and has frozen evidence_snapshot, use it for reviewed history
        //    while keeping live follow-through separate!)
        $liveStep1Evidence = $this->buildStep1Evidence($studentId, $weekBounds, $rawPlannerData);
        if ($reviewStatus === 'completed' && !empty($reviewRecord['evidence_snapshot']) && is_array($reviewRecord['evidence_snapshot'])) {
            $step1Evidence = $reviewRecord['evidence_snapshot'];
            $step1Evidence['is_frozen_snapshot'] = true;
            $step1Evidence['snapshot_captured_at'] = $reviewRecord['completed_at'];
            if (!isset($step1Evidence['plan_history_notice'])) {
                $step1Evidence['original_history_available'] = $liveStep1Evidence['original_history_available'];
                $step1Evidence['plan_history_notice'] = $liveStep1Evidence['plan_history_notice'];
            }
            $step1Evidence['live_follow_through'] = [
                'task_outcomes' => $liveStep1Evidence['task_outcomes'],
                'study_time'    => $liveStep1Evidence['study_time'],
            ];
        } else {
            $step1Evidence = $liveStep1Evidence;
            $step1Evidence['is_frozen_snapshot'] = false;
            $step1Evidence['snapshot_captured_at'] = null;
        }

        // 5. Build Step 2 Reflection state (including authorised evidence attachment options)
        $step2Reflection = $this->buildStep2ReflectionView($studentId, $weekBounds, $reviewRecord, $step1Evidence, $rawPlannerData);

        // 6. Build Step 3 Adjustment Proposals & Exact Pre-Application Plan Comparison
        $step3Adjustments = $this->buildStep3AdjustmentsView(
            $studentId,
            $weekBounds,
            $reviewRecord,
            $step1Evidence,
            $step2Reflection,
            $rawPlannerData,
            $plannerRevision
        );

        // 7. Build Review History list (recent weeks + all saved reviews for this student)
        $historyItems = $this->buildReviewHistoryListReadOnly($studentId, $weekBounds, $rawPlannerData);
        foreach ($historyItems as &$hItem) {
            if (is_array($hItem) && !isset($hItem['week_label'])) {
                $hItem['week_label'] = $hItem['range_label'] ?? $hItem['week_key'];
            }
        }
        unset($hItem);

        $pendingOperation = $this->findInProgressApplyOperation($reviewRecord);

        $activeStep = $requestedStep ?? ($pendingOperation !== null ? 3 : (int) ($reviewRecord['current_step'] ?? 1));
        $activeStep = max(1, min(3, $activeStep));

        $activeView = 'workspace';
        if ($requestedView !== null && in_array($requestedView, ['home', 'workspace', 'detail', 'mentorship'], true)) {
            $activeView = $requestedView;
        } elseif ($requestedWeekKey === null && $requestedStep === null && $reviewStatus === 'not_started') {
            $activeView = 'workspace';
        } elseif ($reviewStatus === 'completed' && $requestedStep === null && $requestedView === null) {
            $activeView = 'detail';
        }

        // Build normalized UI evidence alias with both list and {count, items} structures
        $fbSessions = is_array($step1Evidence['contextual_evidence']['focus_blocks'] ?? null)
            ? $step1Evidence['contextual_evidence']['focus_blocks']
            : [];
        $maList = is_array($step1Evidence['contextual_evidence']['mock_autopsies'] ?? null)
            ? $step1Evidence['contextual_evidence']['mock_autopsies']
            : [];
        $trList = is_array($step1Evidence['contextual_evidence']['topic_rating_changes'] ?? null)
            ? $step1Evidence['contextual_evidence']['topic_rating_changes']
            : [];
        $winList = is_array($step1Evidence['contextual_evidence']['wins'] ?? null)
            ? $step1Evidence['contextual_evidence']['wins']
            : [];
        $bwList = is_array($step1Evidence['contextual_evidence']['blocked_work'] ?? null)
            ? $step1Evidence['contextual_evidence']['blocked_work']
            : [];
        $pendingReassessCount = 0;
        foreach ($maList as $maEntry) {
            if (is_array($maEntry)) {
                $pendingReassessCount += count($maEntry['unscheduled_items'] ?? []);
            }
        }

        $uiEvidence = [
            'task_outcomes' => array_merge($step1Evidence['task_outcomes'] ?? [], [
                'total_committed_tasks'   => (int) ($step1Evidence['task_outcomes']['total_scheduled'] ?? 0),
                'mutually_exclusive_note' => (string) ($step1Evidence['task_outcomes']['self_reported_notice'] ?? ''),
            ]),
            'study_time' => array_merge($step1Evidence['study_time'] ?? [], [
                'timer_recorded_formatted'    => (string) ($step1Evidence['study_time']['timer_recorded_label'] ?? '0 min'),
                'manually_reported_minutes'   => (int) ($step1Evidence['study_time']['manual_reported_minutes'] ?? 0),
                'manually_reported_formatted' => (string) ($step1Evidence['study_time']['manual_reported_label'] ?? '0 min'),
                'separation_note'             => (string) ($step1Evidence['study_time']['missing_timer_notice'] ?? ''),
            ]),
            'learning_results' => array_merge($step1Evidence['learning_results'] ?? [], [
                'independent_correct'          => (int) ($step1Evidence['learning_results']['independent_correct_count'] ?? 0),
                'independent_label'            => sprintf(
                    '%d / %d',
                    (int) ($step1Evidence['learning_results']['independent_correct_count'] ?? 0),
                    (int) ($step1Evidence['learning_results']['independent_denominator'] ?? 0)
                ),
                'activity_overlap_explanation' => (string) ($step1Evidence['learning_results']['overlap_explanation'] ?? ''),
            ]),
            'contextual_evidence' => [
                'focus_blocks' => [
                    'session_count' => count($fbSessions),
                    'total_minutes' => (int) ($step1Evidence['study_time']['timer_recorded_minutes'] ?? 0),
                    'items'         => array_map(static function (array $s): array {
                        $s['title'] = $s['objective'] ?? 'Focus Block';
                        $s['minutes_in_week'] = $s['duration_minutes'] ?? 0;
                        return $s;
                    }, $fbSessions),
                ],
                'mock_autopsy' => [
                    'autopsies_count'             => count($maList),
                    'pending_reassessments_count' => $pendingReassessCount,
                    'autopsies'                   => array_map(static function (array $m): array {
                        $m['test_title'] = $m['attempt_key'] ?? ($m['autopsy_uid'] ?? 'Mock Test');
                        return $m;
                    }, $maList),
                ],
                'topic_rating_changes' => [
                    'count' => count($trList),
                    'items' => $trList,
                ],
                'wins' => [
                    'count' => count($winList),
                    'items' => $winList,
                ],
                'blocked_work' => [
                    'count' => count($bwList),
                    'items' => array_map(static function (array $b): array {
                        $b['outcome_note'] = $b['student_note'] ?? '';
                        return $b;
                    }, $bwList),
                ],
            ],
        ];

        $uiAttachments = [];
        foreach (($step2Reflection['attachable_candidates'] ?? []) as $cand) {
            if (is_array($cand)) {
                $uiAttachments[] = [
                    'type'          => (string) ($cand['evidence_type'] ?? ''),
                    'id'            => (string) ($cand['evidence_id'] ?? ''),
                    'evidence_type' => (string) ($cand['evidence_type'] ?? ''),
                    'evidence_id'   => (string) ($cand['evidence_id'] ?? ''),
                    'label'         => (string) ($cand['label'] ?? ''),
                    'meta'          => (string) ($cand['meta'] ?? ''),
                ];
            }
        }

        $attachedEvList = [];
        foreach (($step2Reflection['attached_evidence'] ?? []) as $attEv) {
            if (is_array($attEv)) {
                $attachedEvList[] = array_merge($attEv, [
                    'type' => (string) ($attEv['evidence_type'] ?? ($attEv['type'] ?? '')),
                    'id'   => (string) ($attEv['evidence_id'] ?? ($attEv['id'] ?? '')),
                ]);
            }
        }

        $uiReflections = [
            'what_worked'          => (string) ($step2Reflection['what_worked'] ?? ''),
            'what_got_in_way'      => (string) ($step2Reflection['what_got_in_way'] ?? ''),
            'what_will_change'     => (string) ($step2Reflection['what_will_change'] ?? ''),
            'mentor_question'      => (string) ($step2Reflection['mentor_question'] ?? ''),
            'blockers'             => $step2Reflection['blockers'] ?? [],
            'selected_blockers'    => $step2Reflection['blockers'] ?? [],
            'other_blocker_note'   => (string) ($step2Reflection['other_blocker_note'] ?? ''),
            'attached_evidence'    => $attachedEvList,
            'evidence_attachments' => $attachedEvList,
        ];

        $rawComp = $step3Adjustments['plan_comparison'] ?? [];
        $uiPlanComparison = array_merge($rawComp, [
            'unscheduled_tasks_before' => (int) ($rawComp['unscheduled_count_before'] ?? 0),
            'unscheduled_tasks_after'  => (int) ($rawComp['unscheduled_count_after'] ?? 0),
            'availability_is_set'      => !empty($rawComp['availability']['is_set']),
            'weekly_available_minutes' => $rawComp['availability']['available_minutes'] ?? null,
            'availability_label'       => (string) ($rawComp['availability']['label'] ?? 'Availability not set'),
        ]);

        $normalizedAmendments = [];
        foreach (($reviewRecord['amendments'] ?? []) as $am) {
            if (is_array($am)) {
                $normalizedAmendments[] = array_merge($am, [
                    'amended_at'     => (string) ($am['created_at'] ?? ($am['amended_at'] ?? '')),
                    'amendment_note' => (string) ($am['note'] ?? ($am['amendment_note'] ?? '')),
                ]);
            }
        }

        $envelope = [
            'status'                     => 'ok',
            'can_edit'                   => $canEdit,
            'is_parent_view'             => $isParentView,
            'active_view'                => $activeView,
            'active_step'                => $activeStep,
            'week_key'                   => $weekKey,
            'week_label'                 => $weekBounds['range_label'],
            'is_week_so_far'             => $weekBounds['is_week_so_far'],
            'week_status_badge'          => $weekBounds['week_progress_label'],
            'timezone'                   => $weekBounds['timezone'],
            'next_week_key'              => $weekBounds['next_week_key'],
            'next_week_label'            => $weekBounds['next_range_label'],
            'next_week_start'            => $weekBounds['next_monday_date'],
            'next_week_end'              => $weekBounds['next_sunday_date'],
            'week_bounds'                => $weekBounds,
            'plan_history'               => [
                'original_history_available' => (bool) ($step1Evidence['original_history_available'] ?? false),
                'notice'                     => (string) ($step1Evidence['plan_history_notice'] ?? self::ORIGINAL_HISTORY_UNAVAILABLE_NOTICE),
            ],
            'review'                     => [
                'id'                      => $reviewRecord['id'],
                'week_key'                => $weekKey,
                'review_status'           => $reviewStatus,
                'review_status_label'     => self::REVIEW_STATUS_LABELS[$reviewStatus] ?? 'Not started',
                'mentorship_status'       => $mentorshipStatus,
                'mentorship_status_label' => self::MENTORSHIP_STATUS_LABELS[$mentorshipStatus] ?? 'Not shared',
                'current_step'            => $activeStep,
                'version'                 => (int) $reviewRecord['version'],
                'completed_at'            => $reviewRecord['completed_at'],
                'updated_at'              => $reviewRecord['updated_at'],
                'is_frozen_snapshot'      => !empty($step1Evidence['is_frozen_snapshot']),
                'amendments'              => $normalizedAmendments,
                'applied_adjustments'     => $this->enrichAppliedAdjustmentsWithLiveTasks(
                    $studentId,
                    $reviewRecord['applied_adjustments'],
                    $rawPlannerData
                ),
                'pending_operation'       => $pendingOperation !== null ? [
                    'action_id'    => $pendingOperation['action_id'],
                    'op'           => $pendingOperation['entry']['op'] ?? 'apply_adjustments',
                    'progress'     => $pendingOperation['entry']['progress'] ?? [],
                    'started_at'   => $pendingOperation['entry']['started_at'] ?? null,
                ] : null,
            ],
            'planner_revision'           => $plannerRevision,
            'evidence'                   => $uiEvidence,
            'reflections'                => $uiReflections,
            'blocker_catalog'            => self::BLOCKER_OPTIONS,
            'available_attachments'      => $uiAttachments,
            'proposals'                  => $step3Adjustments['proposals'] ?? [],
            'plan_comparison'            => $uiPlanComparison,
            'available_weeks'            => $historyItems,
            'step1_review'               => $step1Evidence,
            'step2_reflect'              => $step2Reflection,
            'step3_adjust'               => $step3Adjustments,
            'mentorship'                 => $mentorshipData,
            'history'                    => $historyItems,
            'blocker_options'            => $this->getBlockerOptionsList(),
            'proposal_type_options'      => $this->getProposalTypeOptionsList(),
        ];

        if ($isParentView) {
            return self::filterEnvelopeForParent($envelope);
        }

        return $envelope;
    }

    /**
     * Strip private student reflections, blockers, mentor questions/conversations/feedback, and Focus Block
     * distraction notes from parent read-only responses (Step 10).
     *
     * @param array<string, mixed> $envelope
     * @return array<string, mixed>
     */
    public static function filterEnvelopeForParent(array $envelope): array
    {
        $envelope['can_edit'] = false;
        $envelope['is_parent_view'] = true;

        if (isset($envelope['review']) && is_array($envelope['review'])) {
            $envelope['review']['mentorship_status'] = 'redacted_for_parent';
            $envelope['review']['mentorship_status_label'] = 'Private to student';
            $envelope['review']['amendments'] = [];
            $envelope['review']['pending_operation'] = null;
        }

        // Remove private distraction notes and personal blocker notes from Step 1 task_outcomes & contextual_evidence
        foreach (['step1_review', 'evidence'] as $evRootKey) {
            if (!isset($envelope[$evRootKey]) || !is_array($envelope[$evRootKey])) {
                continue;
            }
            foreach (['completed_tasks', 'partial_tasks', 'blocked_tasks', 'unfinished_tasks'] as $tBucket) {
                if (isset($envelope[$evRootKey]['task_outcomes'][$tBucket]) && is_array($envelope[$evRootKey]['task_outcomes'][$tBucket])) {
                    foreach ($envelope[$evRootKey]['task_outcomes'][$tBucket] as &$tRow) {
                        if (is_array($tRow)) {
                            unset($tRow['student_note'], $tRow['completion_note'], $tRow['blocker_reason'], $tRow['outcome_note']);
                        }
                    }
                    unset($tRow);
                }
                if (isset($envelope[$evRootKey]['live_follow_through']['task_outcomes'][$tBucket])
                    && is_array($envelope[$evRootKey]['live_follow_through']['task_outcomes'][$tBucket])
                ) {
                    foreach ($envelope[$evRootKey]['live_follow_through']['task_outcomes'][$tBucket] as &$ltRow) {
                        if (is_array($ltRow)) {
                            unset($ltRow['student_note'], $ltRow['completion_note'], $ltRow['blocker_reason'], $ltRow['outcome_note']);
                        }
                    }
                    unset($ltRow);
                }
            }
        }

        if (isset($envelope['step1_review']['contextual_evidence']['focus_blocks'])
            && is_array($envelope['step1_review']['contextual_evidence']['focus_blocks'])
        ) {
            foreach ($envelope['step1_review']['contextual_evidence']['focus_blocks'] as &$fb) {
                if (is_array($fb)) {
                    unset($fb['distraction_notes'], $fb['quick_note']);
                }
            }
            unset($fb);
        }

        if (isset($envelope['step1_review']['contextual_evidence']['blocked_work'])
            && is_array($envelope['step1_review']['contextual_evidence']['blocked_work'])
        ) {
            foreach ($envelope['step1_review']['contextual_evidence']['blocked_work'] as &$bw) {
                if (is_array($bw)) {
                    unset($bw['student_note'], $bw['completion_note'], $bw['blocker_reason'], $bw['outcome_note']);
                }
            }
            unset($bw);
        }

        if (isset($envelope['evidence']['contextual_evidence']['focus_blocks']['items'])
            && is_array($envelope['evidence']['contextual_evidence']['focus_blocks']['items'])
        ) {
            foreach ($envelope['evidence']['contextual_evidence']['focus_blocks']['items'] as &$fbi) {
                if (is_array($fbi)) {
                    unset($fbi['distraction_notes'], $fbi['quick_note']);
                }
            }
            unset($fbi);
        }

        if (isset($envelope['evidence']['contextual_evidence']['blocked_work']['items'])
            && is_array($envelope['evidence']['contextual_evidence']['blocked_work']['items'])
        ) {
            foreach ($envelope['evidence']['contextual_evidence']['blocked_work']['items'] as &$bwi) {
                if (is_array($bwi)) {
                    unset($bwi['student_note'], $bwi['completion_note'], $bwi['blocker_reason'], $bwi['outcome_note']);
                }
            }
            unset($bwi);
        }

        // Redact any personal student note quotes from Step 3 proposals for parent view
        if (isset($envelope['proposals']) && is_array($envelope['proposals'])) {
            foreach ($envelope['proposals'] as &$pCard) {
                if (is_array($pCard)) {
                    if (isset($pCard['supporting_evidence_items']) && is_array($pCard['supporting_evidence_items'])) {
                        $pCard['supporting_evidence_items'] = array_values(array_filter(
                            $pCard['supporting_evidence_items'],
                            static fn($line) => is_string($line) && !str_starts_with($line, 'Student note:') && !str_starts_with($line, 'Step 2 student-reported blocker:')
                        ));
                    }
                    if (isset($pCard['supporting_evidence']) && is_array($pCard['supporting_evidence'])) {
                        unset($pCard['supporting_evidence']['summary']);
                        $pCard['supporting_evidence'] = array_values(array_filter(
                            $pCard['supporting_evidence'],
                            static fn($line) => is_string($line) && !str_starts_with($line, 'Student note:') && !str_starts_with($line, 'Step 2 student-reported blocker:')
                        ));
                    }
                }
            }
            unset($pCard);
        }
        if (isset($envelope['step3_adjust']['proposals']) && is_array($envelope['step3_adjust']['proposals'])) {
            $envelope['step3_adjust']['proposals'] = $envelope['proposals'] ?? [];
        }

        // Completely strip Step 2 private reflections, blockers, mentor questions, and attached evidence
        $envelope['step2_reflect'] = [
            'redacted_for_parent' => true,
            'privacy_notice'      => 'Personal weekly reflections, blockers, and mentor conversations are private to the student.',
        ];
        unset($envelope['reflections'], $envelope['available_attachments']);

        // Completely strip mentorship conversations, shared review snapshots, and mentor feedback
        unset($envelope['mentorship']);

        // In history list, strip mentorship status details and reflection previews
        foreach (['history', 'available_weeks'] as $hKey) {
            if (isset($envelope[$hKey]) && is_array($envelope[$hKey])) {
                foreach ($envelope[$hKey] as &$h) {
                    if (is_array($h)) {
                        unset($h['mentorship_status'], $h['mentorship_status_label'], $h['what_worked_excerpt']);
                    }
                }
                unset($h);
            }
        }

        return $envelope;
    }

    /**
     * Load a saved review row from `wp_cnm_weekly_reviews` read-only (never mutating on GET).
     * If no row exists in `wp_cnm_weekly_reviews` yet, checks legacy `power_planner.reviews[$weekKey]`.
     *
     * @param array<string, mixed> $weekBounds
     * @param array<string, mixed> $rawPlannerData
     * @return array<string, mixed>
     */
    protected function loadReviewRowReadOnly(int $studentId, array $weekBounds, array $rawPlannerData): array
    {
        $weekKey = (string) $weekBounds['week_key'];
        $table = $this->wpdb->prefix . 'cnm_weekly_reviews';

        $this->wpdb->last_error = '';
        $tableExists = ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Weekly reviews schema check failed: ' . $this->wpdb->last_error, 503);
        }

        if ($tableExists) {
            $this->wpdb->last_error = '';
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$table} WHERE student_id = %d AND week_key = %s LIMIT 1",
                $studentId,
                $weekKey
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                throw new RuntimeException('Weekly review read failed: ' . $this->wpdb->last_error, 503);
            }
            if (is_array($row)) {
                return $this->hydrateReviewRow($row);
            }
        }

        // Check if legacy power_planner has a draft for this week
        $legacyReview = is_array($rawPlannerData['reviews'][$weekKey] ?? null) ? $rawPlannerData['reviews'][$weekKey] : null;
        if ($legacyReview !== null) {
            $hasContent = trim((string) ($legacyReview['what_worked'] ?? '')) !== ''
                || trim((string) ($legacyReview['what_got_in_way'] ?? '')) !== ''
                || trim((string) ($legacyReview['mentor_question'] ?? '')) !== ''
                || !empty($legacyReview['adjustments']);
            if ($hasContent) {
                return [
                    'id'                  => null,
                    'student_id'          => $studentId,
                    'week_key'            => $weekKey,
                    'week_start_date'     => $weekBounds['monday_date'],
                    'week_end_date'       => $weekBounds['sunday_date'],
                    'review_status'       => 'draft',
                    'mentorship_status'   => 'not_shared',
                    'current_step'        => 2,
                    'reflection'          => [
                        'what_worked'        => (string) ($legacyReview['what_worked'] ?? ''),
                        'what_got_in_way'    => (string) ($legacyReview['what_got_in_way'] ?? ''),
                        'what_will_change'   => '',
                        'mentor_question'    => (string) ($legacyReview['mentor_question'] ?? ''),
                        'blockers'           => [],
                        'other_blocker_note' => '',
                        'attached_evidence'  => [],
                    ],
                    'proposals_draft'     => [],
                    'applied_adjustments' => [],
                    'evidence_snapshot'   => null,
                    'amendments'          => [],
                    'action_ledger'       => [],
                    'version'             => 0,
                    'completed_at'        => null,
                    'updated_at'          => $legacyReview['saved_at'] ?? null,
                ];
            }
        }

        return [
            'id'                  => null,
            'student_id'          => $studentId,
            'week_key'            => $weekKey,
            'week_start_date'     => $weekBounds['monday_date'],
            'week_end_date'       => $weekBounds['sunday_date'],
            'review_status'       => 'not_started',
            'mentorship_status'   => 'not_shared',
            'current_step'        => 1,
            'reflection'          => [
                'what_worked'        => '',
                'what_got_in_way'    => '',
                'what_will_change'   => '',
                'mentor_question'    => '',
                'blockers'           => [],
                'other_blocker_note' => '',
                'attached_evidence'  => [],
            ],
            'proposals_draft'     => [],
            'applied_adjustments' => [],
            'evidence_snapshot'   => null,
            'amendments'          => [],
            'action_ledger'       => [],
            'version'             => 0,
            'completed_at'        => null,
            'updated_at'          => null,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    protected function hydrateReviewRow(array $row): array
    {
        $reflection = json_decode((string) ($row['reflection_json'] ?? '{}'), true);
        if (!is_array($reflection)) {
            $reflection = [];
        }
        $proposalsDraft = json_decode((string) ($row['proposals_draft_json'] ?? '[]'), true);
        if (!is_array($proposalsDraft)) {
            $proposalsDraft = [];
        }
        $appliedAdjustments = json_decode((string) ($row['applied_adjustments_json'] ?? '[]'), true);
        if (!is_array($appliedAdjustments)) {
            $appliedAdjustments = [];
        }
        $evidenceSnapshot = null;
        if (!empty($row['evidence_snapshot_json'])) {
            $decodedSnap = json_decode((string) $row['evidence_snapshot_json'], true);
            if (is_array($decodedSnap)) {
                $evidenceSnapshot = $decodedSnap;
            }
        }
        $amendments = json_decode((string) ($row['amendments_json'] ?? '[]'), true);
        if (!is_array($amendments)) {
            $amendments = [];
        }
        $actionLedger = json_decode((string) ($row['action_ledger_json'] ?? '{}'), true);
        if (!is_array($actionLedger)) {
            $actionLedger = [];
        }

        return [
            'id'                  => (int) $row['id'],
            'student_id'          => (int) $row['student_id'],
            'week_key'            => (string) $row['week_key'],
            'week_start_date'     => (string) $row['week_start_date'],
            'week_end_date'       => (string) $row['week_end_date'],
            'review_status'       => (string) ($row['review_status'] ?: 'not_started'),
            'mentorship_status'   => (string) ($row['mentorship_status'] ?: 'not_shared'),
            'current_step'        => max(1, min(3, (int) ($row['current_step'] ?? 1))),
            'reflection'          => [
                'what_worked'        => (string) ($reflection['what_worked'] ?? ''),
                'what_got_in_way'    => (string) ($reflection['what_got_in_way'] ?? ''),
                'what_will_change'   => (string) ($reflection['what_will_change'] ?? ''),
                'mentor_question'    => (string) ($reflection['mentor_question'] ?? ''),
                'blockers'           => array_values(is_array($reflection['blockers'] ?? null) ? $reflection['blockers'] : []),
                'other_blocker_note' => (string) ($reflection['other_blocker_note'] ?? ''),
                'attached_evidence'  => array_values(is_array($reflection['attached_evidence'] ?? null) ? $reflection['attached_evidence'] : []),
            ],
            'proposals_draft'     => $proposalsDraft,
            'applied_adjustments' => array_values($appliedAdjustments),
            'evidence_snapshot'   => $evidenceSnapshot,
            'amendments'          => array_values($amendments),
            'action_ledger'       => $actionLedger,
            'version'             => (int) ($row['version'] ?? 1),
            'completed_at'        => !empty($row['completed_at']) ? (string) $row['completed_at'] : null,
            'updated_at'          => !empty($row['updated_at']) ? (string) $row['updated_at'] : null,
        ];
    }

    /**
     * Build Step 1 ("Review your week") evidence strictly from real stores without inventing a weekly score
     * or equating task completion / solution views with mastery.
     *
     * @param array<string, mixed> $weekBounds
     * @param array<string, mixed> $rawPlannerData
     * @return array<string, mixed>
     */
    public function buildStep1Evidence(int $studentId, array $weekBounds, array $rawPlannerData): array
    {
        $mondayStr = (string) $weekBounds['monday_date'];
        $sundayStr = (string) $weekBounds['sunday_date'];
        $weekKey = (string) $weekBounds['week_key'];
        $tz = new DateTimeZone((string) $weekBounds['timezone']);

        // 1. Check whether original start-of-week commitment history is available in wp_cnm_universal_tool_history
        $originalHistoryAvailable = $this->hasOriginalWeekCommitmentHistory($studentId, $mondayStr, $sundayStr);
        $planHistoryNotice = $originalHistoryAvailable ? null : self::ORIGINAL_HISTORY_UNAVAILABLE_NOTICE;

        // 2. Summary 1: Task outcomes (mutually exclusive buckets: completed, partial, blocked, unfinished)
        $plannerDays = is_array($rawPlannerData['planner'] ?? null) ? $rawPlannerData['planner'] : [];
        $seenTaskIds = [];
        $completedTasks = [];
        $partialTasks = [];
        $blockedTasks = [];
        $unfinishedTasks = [];
        $scheduledMinutesTotal = 0;
        $completedScheduledMinutes = 0;
        $untimedScheduledCount = 0;

        // Track manual minutes reported on tasks by date within [$mondayStr .. $sundayStr]
        $manualMinutesByTaskDate = [];

        $curDate = new DateTimeImmutable($mondayStr, $tz);
        for ($i = 0; $i < 7; $i++) {
            $dStr = $curDate->modify("+{$i} days")->format('Y-m-d');
            $dayBlocks = is_array($plannerDays[$dStr]['blocks'] ?? null) ? $plannerDays[$dStr]['blocks'] : [];
            foreach ($dayBlocks as $blk) {
                if (!is_array($blk)) {
                    continue;
                }
                $statusRaw = (string) ($blk['status'] ?? 'Not Started');
                if (strcasecmp($statusRaw, 'Cancelled') === 0) {
                    continue;
                }
                $tid = trim((string) ($blk['id'] ?? ''));
                if ($tid === '') {
                    continue;
                }
                $dedupKey = $tid;
                if (isset($seenTaskIds[$dedupKey])) {
                    continue;
                }
                $seenTaskIds[$dedupKey] = true;

                $isUntimed = !empty($blk['is_untimed'])
                    || (!isset($blk['duration']) && !isset($blk['estimated_minutes']))
                    || ((int) ($blk['duration'] ?? ($blk['estimated_minutes'] ?? 0)) <= 0 && empty($blk['duration']));
                $dur = $isUntimed ? 0 : max(0, (int) ($blk['duration'] ?? ($blk['estimated_minutes'] ?? 0)));
                if ($isUntimed || $dur <= 0) {
                    $untimedScheduledCount++;
                } else {
                    $scheduledMinutesTotal += $dur;
                }

                // Collect dated manual minutes reported on this block
                $this->collectTaskManualMinutesInRange($blk, $tid, $dStr, $mondayStr, $sundayStr, $manualMinutesByTaskDate);

                $bucket = $this->classifyScheduledTaskOutcome($blk);
                $taskSummary = [
                    'task_id'              => $tid,
                    'title'                => (string) ($blk['title'] ?? 'Study Task'),
                    'subject'              => (string) ($blk['subject'] ?? 'General'),
                    'chapter'              => (string) ($blk['chapter'] ?? ($blk['topic'] ?? '')),
                    'task_type'            => (string) ($blk['task_type'] ?? 'Practice'),
                    'scheduled_date'       => $dStr,
                    'duration_minutes'     => $dur,
                    'is_untimed'           => ($isUntimed || $dur <= 0),
                    'outcome_bucket'       => $bucket,
                    'status_label'         => ucfirst($bucket),
                    'completion_criterion' => (string) ($blk['completion_criterion'] ?? ''),
                    'student_note'         => (string) ($blk['completion_note'] ?? ($blk['blocker_reason'] ?? '')),
                    'lesson_id'            => !empty($blk['lesson_id']) ? (int) $blk['lesson_id'] : ((!empty($blk['source_id']) && ($blk['source'] ?? '') === 'lesson') ? (int) $blk['source_id'] : null),
                ];

                if ($bucket === 'completed') {
                    $completedTasks[] = $taskSummary;
                    $completedScheduledMinutes += $dur;
                } elseif ($bucket === 'partial') {
                    $partialTasks[] = $taskSummary;
                } elseif ($bucket === 'blocked') {
                    $blockedTasks[] = $taskSummary;
                } else {
                    $unfinishedTasks[] = $taskSummary;
                }
            }
        }

        // Also scan all planner days and unscheduled_tasks for manual_minutes_by_date / completion_history entries dated inside [$mondayStr .. $sundayStr]
        foreach ($plannerDays as $anyDateStr => $dayObj) {
            foreach (($dayObj['blocks'] ?? []) as $blk) {
                if (!is_array($blk)) {
                    continue;
                }
                $tid = trim((string) ($blk['id'] ?? ''));
                if ($tid !== '') {
                    $this->collectTaskManualMinutesInRange($blk, $tid, (string) $anyDateStr, $mondayStr, $sundayStr, $manualMinutesByTaskDate);
                }
            }
        }

        $unscheduledTasksRaw = $this->extractUnscheduledTasks($rawPlannerData);
        $unscheduledCount = 0;
        $unscheduledMinutes = 0;
        foreach ($unscheduledTasksRaw as $ut) {
            if (!is_array($ut) || strcasecmp((string) ($ut['status'] ?? ''), 'Cancelled') === 0) {
                continue;
            }
            $utId = trim((string) ($ut['id'] ?? ''));
            if ($utId !== '') {
                $this->collectTaskManualMinutesInRange($ut, $utId, '', $mondayStr, $sundayStr, $manualMinutesByTaskDate);
            }
            if (!empty($ut['is_completed']) || strcasecmp((string) ($ut['status'] ?? ''), 'Completed') === 0) {
                continue;
            }
            $unscheduledCount++;
            $utUntimed = !empty($ut['is_untimed']) || (int) ($ut['duration'] ?? 0) <= 0;
            if (!$utUntimed) {
                $unscheduledMinutes += max(0, (int) ($ut['duration'] ?? 0));
            }
        }

        $totalScheduled = count($completedTasks) + count($partialTasks) + count($blockedTasks) + count($unfinishedTasks);
        $taskOutcomesSummary = [
            'total_scheduled'             => $totalScheduled,
            'completed_count'             => count($completedTasks),
            'partial_count'               => count($partialTasks),
            'blocked_count'               => count($blockedTasks),
            'unfinished_count'            => count($unfinishedTasks),
            'denominator_label'           => sprintf('%d of %d scheduled %s completed', count($completedTasks), $totalScheduled, $totalScheduled === 1 ? 'task' : 'tasks'),
            'scheduled_minutes_total'     => $scheduledMinutesTotal,
            'completed_scheduled_minutes' => $completedScheduledMinutes,
            'untimed_scheduled_count'     => $untimedScheduledCount,
            'unscheduled_count'           => $unscheduledCount,
            'unscheduled_minutes'         => $unscheduledMinutes,
            'self_reported_notice'        => 'Task outcomes reflect your self-reported mission updates against your saved plan.',
            'completed_tasks'             => $completedTasks,
            'partial_tasks'               => $partialTasks,
            'blocked_tasks'               => $blockedTasks,
            'unfinished_tasks'            => $unfinishedTasks,
        ];

        // 3. Summary 2: Study time (Timer-recorded vs Manually reported shown strictly separately)
        $focusEvidence = $this->loadWeekFocusSessionsEvidence($studentId, $mondayStr, $sundayStr, $tz);
        $manualMinutesTotal = 0;
        $manualEntriesCount = 0;
        foreach ($manualMinutesByTaskDate as $mins) {
            if ($mins > 0) {
                $manualMinutesTotal += $mins;
                $manualEntriesCount++;
            }
        }

        $studyTimeSummary = [
            'timer_recorded_minutes' => $focusEvidence['timer_recorded_minutes'],
            'timer_recorded_label'   => $this->formatMinutesLabel($focusEvidence['timer_recorded_minutes']),
            'timer_sessions_count'   => $focusEvidence['timer_sessions_count'],
            'manual_reported_minutes'=> $manualMinutesTotal,
            'manual_reported_label'  => $this->formatMinutesLabel($manualMinutesTotal),
            'manual_entries_count'   => $manualEntriesCount,
            'shown_separately'       => true,
            'missing_timer_notice'   => 'Missing timer data does not mean you did not study. Timer-recorded Focus Blocks and manually reported task time are shown separately and are never added together.',
        ];

        // 4. Summary 3: Learning results (Independent correctness with denominator vs separate activity measures)
        $learningResults = $this->loadWeekLearningResults($studentId, $mondayStr, $sundayStr, $tz);

        // 5. Contextual evidence: Focus Blocks, Mock Autopsy follow-through, topic-rating changes, wins, blocked work
        $mockAutopsies = $this->loadWeekMockAutopsiesEvidence($studentId, $mondayStr, $sundayStr, $rawPlannerData);
        $topicRatingChanges = $this->loadWeekTopicRatingChanges($studentId, $mondayStr, $sundayStr);
        $wins = $this->loadWeekWinsEvidence($studentId, $mondayStr, $sundayStr);
        $blockedWork = array_values(array_merge($blockedTasks, $partialTasks, $unfinishedTasks));

        return [
            'week_key'                   => $weekKey,
            'original_history_available' => $originalHistoryAvailable,
            'plan_history_notice'        => $planHistoryNotice,
            'no_weekly_score_notice'     => 'Weekly Review shows factual execution and learning evidence without a composite weekly score. Task completion and solution viewing do not equal mastery.',
            'task_outcomes'              => $taskOutcomesSummary,
            'study_time'                 => $studyTimeSummary,
            'learning_results'           => $learningResults,
            'contextual_evidence'        => [
                'focus_blocks'         => $focusEvidence['sessions'],
                'mock_autopsies'       => $mockAutopsies,
                'topic_rating_changes' => $topicRatingChanges,
                'wins'                 => $wins,
                'blocked_work'         => $blockedWork,
            ],
        ];
    }

    /**
     * Check whether an original pre-week commitment snapshot saved before the Monday of the reviewed week
     * (`$mondayStr 00:00:00`) exists in `wp_cnm_universal_tool_history` or `$rawPlannerData['original_commitments']`.
     */
    protected function hasOriginalWeekCommitmentHistory(int $studentId, string $mondayStr, string $sundayStr): bool
    {
        $histTable = $this->wpdb->prefix . 'cnm_universal_tool_history';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $histTable)) !== $histTable) {
            return false;
        }
        $this->wpdb->last_error = '';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT data, created_at
             FROM {$histTable}
             WHERE student_id = %d
               AND tool_type = 'power_planner'
               AND COALESCE(tool_key, 'default') = 'default'
               AND created_at < %s
             ORDER BY created_at DESC, id DESC
             LIMIT 5",
            $studentId,
            $mondayStr . ' 00:00:00'
        ), ARRAY_A) ?: [];
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Tool history read failed: ' . $this->wpdb->last_error, 503);
        }

        foreach ($rows as $r) {
            $decoded = json_decode((string) ($r['data'] ?? '{}'), true);
            if (!is_array($decoded) || empty($decoded['planner']) || !is_array($decoded['planner'])) {
                continue;
            }
            foreach ($decoded['planner'] as $dStr => $dayObj) {
                if ($dStr >= $mondayStr && $dStr <= $sundayStr && !empty($dayObj['blocks'])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Classify a scheduled task block into a single mutually exclusive outcome bucket:
     * `completed` | `partial` | `blocked` | `unfinished`
     *
     * @param array<string, mixed> $blk
     */
    protected function classifyScheduledTaskOutcome(array $blk): string
    {
        $statusLower = strtolower(trim((string) ($blk['status'] ?? 'not started')));
        $latestOutcome = strtolower(trim((string) ($blk['latest_outcome'] ?? ($blk['outcome'] ?? ''))));

        if (!empty($blk['is_completed'])
            || in_array($statusLower, ['completed', 'done', 'complete'], true)
            || $latestOutcome === 'completed'
        ) {
            return 'completed';
        }

        if (in_array($statusLower, ['partially done', 'partial', 'in progress', 'in_progress'], true)
            || $latestOutcome === 'partial'
            || ((int) ($blk['progress_pct'] ?? 0) > 0 && (int) ($blk['progress_pct'] ?? 0) < 100)
        ) {
            return 'partial';
        }

        if ($statusLower === 'blocked'
            || $latestOutcome === 'blocked'
            || !empty($blk['is_blocked'])
            || trim((string) ($blk['blocker_reason'] ?? '')) !== ''
        ) {
            return 'blocked';
        }

        return 'unfinished';
    }

    /**
     * Collect dated manual study minutes recorded on a task block within `[$mondayStr .. $sundayStr]`
     * without duplicating minutes across `manual_minutes_by_date` and `completion_history`.
     *
     * @param array<string, mixed> $blk
     * @param array<string, int>   $manualMinutesByTaskDate
     */
    protected function collectTaskManualMinutesInRange(
        array $blk,
        string $taskId,
        string $fallbackDate,
        string $mondayStr,
        string $sundayStr,
        array &$manualMinutesByTaskDate
    ): void {
        if (isset($blk['manual_minutes_by_date']) && is_array($blk['manual_minutes_by_date'])) {
            foreach ($blk['manual_minutes_by_date'] as $dStr => $mins) {
                $dStr = trim((string) $dStr);
                $mVal = max(0, (int) $mins);
                if ($mVal > 0 && $dStr >= $mondayStr && $dStr <= $sundayStr) {
                    $key = $taskId . ':' . $dStr;
                    $manualMinutesByTaskDate[$key] = max($manualMinutesByTaskDate[$key] ?? 0, $mVal);
                }
            }
        }

        if (isset($blk['completion_history']) && is_array($blk['completion_history'])) {
            $summedHistoryByDate = [];
            foreach ($blk['completion_history'] as $hist) {
                if (!is_array($hist)) {
                    continue;
                }
                $hDate = trim((string) ($hist['date'] ?? substr((string) ($hist['recorded_at'] ?? ''), 0, 10)));
                if ($hDate === '') {
                    $hDate = $fallbackDate;
                }
                $hMins = max(0, (int) ($hist['manual_minutes'] ?? ($hist['self_reported_minutes'] ?? 0)));
                if ($hMins > 0 && $hDate >= $mondayStr && $hDate <= $sundayStr) {
                    $summedHistoryByDate[$hDate] = ($summedHistoryByDate[$hDate] ?? 0) + $hMins;
                }
            }
            foreach ($summedHistoryByDate as $dStr => $hMins) {
                $key = $taskId . ':' . $dStr;
                if (!isset($manualMinutesByTaskDate[$key])) {
                    $manualMinutesByTaskDate[$key] = $hMins;
                }
            }
        }

        if (isset($blk['manual_minutes']) && (int) $blk['manual_minutes'] > 0 && $fallbackDate >= $mondayStr && $fallbackDate <= $sundayStr) {
            $key = $taskId . ':' . $fallbackDate;
            if (!isset($manualMinutesByTaskDate[$key])) {
                $manualMinutesByTaskDate[$key] = max(0, (int) $blk['manual_minutes']);
            }
        }
    }

    /**
     * Load timer-recorded Focus Block study time and session list for `[$mondayStr .. $sundayStr]`,
     * using per-date `daily_attribution_json` (midnight-split attribution) and deduplicating by `session_uuid`/`session_id`.
     *
     * @return array{timer_recorded_minutes:int,timer_sessions_count:int,sessions:array<int, array<string, mixed>>}
     */
    protected function loadWeekFocusSessionsEvidence(
        int $studentId,
        string $mondayStr,
        string $sundayStr,
        DateTimeZone $tz
    ): array {
        $focusTable = $this->wpdb->prefix . 'cnm_focus_sessions';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $focusTable)) !== $focusTable) {
            return [
                'timer_recorded_minutes' => 0,
                'timer_sessions_count'   => 0,
                'sessions'               => [],
            ];
        }

        $this->wpdb->last_error = '';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT *
             FROM {$focusTable}
             WHERE student_id = %d
               AND COALESCE(completion_status, '') NOT IN ('abandoned', 'cancelled', 'active', 'running')
             ORDER BY COALESCE(completed_at, started_at) DESC, session_id DESC
             LIMIT 250",
            $studentId
        ), ARRAY_A) ?: [];
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Focus sessions read failed: ' . $this->wpdb->last_error, 503);
        }

        $seenKeys = [];
        $totalSecondsInWeek = 0;
        $sessionsInWeek = [];

        foreach ($rows as $row) {
            $uuid = trim((string) ($row['session_uuid'] ?? ''));
            $sid = (int) ($row['session_id'] ?? 0);
            $dedupKey = $uuid !== '' ? ('uuid:' . $uuid) : ('id:' . $sid);
            if (isset($seenKeys[$dedupKey])) {
                continue;
            }
            $seenKeys[$dedupKey] = true;

            $durSec = max(0, (int) ($row['duration_seconds'] ?? 0));
            if ($durSec <= 0) {
                continue;
            }

            $weekSecForSession = 0;
            $sessionPrimaryDate = '';

            if (!empty($row['daily_attribution_json'])) {
                $attr = json_decode((string) $row['daily_attribution_json'], true);
                if (is_array($attr) && !empty($attr)) {
                    foreach ($attr as $attrDate => $sec) {
                        $attrDate = trim((string) $attrDate);
                        $sVal = max(0, (int) $sec);
                        if ($sVal > 0 && $attrDate >= $mondayStr && $attrDate <= $sundayStr) {
                            $weekSecForSession += $sVal;
                            if ($sessionPrimaryDate === '') {
                                $sessionPrimaryDate = $attrDate;
                            }
                        }
                    }
                }
            }

            if ($weekSecForSession === 0 && empty($row['daily_attribution_json'])) {
                $rawTs = (string) ($row['started_at'] ?? ($row['completed_at'] ?? ''));
                $sessionDate = substr($rawTs, 0, 10);
                if ($sessionDate >= $mondayStr && $sessionDate <= $sundayStr) {
                    $weekSecForSession = $durSec;
                    $sessionPrimaryDate = $sessionDate;
                }
            }

            if ($weekSecForSession <= 0) {
                continue;
            }

            $totalSecondsInWeek += $weekSecForSession;
            $distractions = [];
            $distractionNotes = [];
            $rawDistJson = (string) ($row['distraction_log_json'] ?? ($row['distractions_json'] ?? ''));
            if ($rawDistJson !== '') {
                $decDist = json_decode($rawDistJson, true);
                if (is_array($decDist)) {
                    $distractions = $decDist;
                    foreach ($decDist as $dItem) {
                        if (is_array($dItem) && !empty($dItem['note'])) {
                            $distractionNotes[] = trim((string) $dItem['note']);
                        }
                    }
                }
            }

            $quickNoteVal = !empty($row['notes'])
                ? (string) $row['notes']
                : (!empty($row['quick_note']) ? (string) $row['quick_note'] : null);

            $sessionsInWeek[] = [
                'session_id'        => $sid,
                'session_uuid'      => $uuid !== '' ? $uuid : null,
                'objective'         => (string) ($row['objective'] ?? 'Focus Block'),
                'subject'           => (string) ($row['subject_label'] ?? ($row['subject'] ?? 'General')),
                'date'              => $sessionPrimaryDate,
                'duration_minutes'  => max(1, (int) round($weekSecForSession / 60)),
                'completion_status' => (string) ($row['completion_status'] ?? 'completed'),
                'distraction_count' => isset($row['distraction_count']) ? (int) $row['distraction_count'] : count($distractions),
                'distraction_notes' => $distractionNotes,
                'quick_note'        => $quickNoteVal,
                'evidence_label'    => 'Recorded focus session',
            ];
        }

        return [
            'timer_recorded_minutes' => (int) round($totalSecondsInWeek / 60),
            'timer_sessions_count'   => count($sessionsInWeek),
            'sessions'               => $sessionsInWeek,
        ];
    }

    /**
     * Load Step 1 Learning Results for `[$mondayStr .. $sundayStr]`:
     * - Independent correctness with denominator (`independent_correct_count / independent_total_questions`)
     * - Assisted attempts and solution views as separate activity measures
     * - Explicit explanation that activity measures may overlap and must not be added together
     *
     * @return array<string, mixed>
     */
    protected function loadWeekLearningResults(
        int $studentId,
        string $mondayStr,
        string $sundayStr,
        DateTimeZone $tz
    ): array {
        $attemptsTable = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        $eventsTable = $this->wpdb->prefix . 'cnm_practice_events';
        $lessonsTable = $this->wpdb->prefix . 'cnm_course_lessons';

        $startBound = $mondayStr . ' 00:00:00';
        $endBound = $sundayStr . ' 23:59:59';

        $indCorrect = 0;
        $indIncorrect = 0;
        $totalQuestionsAttempted = 0;
        $unansweredQuestionsCount = 0;
        $assistedAttemptsCount = 0;
        $solutionViewsCount = 0;
        $attemptItems = [];
        $completedScopeKeys = [];

        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $attemptsTable)) === $attemptsTable) {
            $this->wpdb->last_error = '';
            $attempts = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT a.id, a.checkpoint_id, a.lesson_id, a.attempt_number, a.total_questions,
                        a.correct_count, a.detailed_results, a.submitted_at,
                        l.title AS lesson_title
                 FROM {$attemptsTable} a
                 LEFT JOIN {$lessonsTable} l ON l.id = a.lesson_id
                 WHERE a.student_id = %d
                   AND a.status = 'completed'
                   AND a.submitted_at >= %s
                   AND a.submitted_at <= %s
                 ORDER BY a.submitted_at DESC, a.id DESC",
                $studentId,
                $startBound,
                $endBound
            ), ARRAY_A) ?: [];
            if (!empty($this->wpdb->last_error)) {
                throw new RuntimeException('Checkpoint attempts read failed: ' . $this->wpdb->last_error, 503);
            }

            foreach ($attempts as $att) {
                $cid = (int) $att['checkpoint_id'];
                $attNum = (int) $att['attempt_number'];
                $completedScopeKeys[$cid . ':' . $attNum] = true;

                $detailed = json_decode((string) ($att['detailed_results'] ?? '[]'), true);
                if (!is_array($detailed)) {
                    $detailed = [];
                }
                $sum = $this->practiceRepo->buildSummary($studentId, $cid, $attNum, $detailed);
                $c = $sum['counts'] ?? [];

                $attRecordedQuestions = (int) ($sum['total_questions'] ?? count($detailed));
                $attTotalQ = max($attRecordedQuestions, (int) ($att['total_questions'] ?? $attRecordedQuestions));
                $attIndCorrect = (int) ($c['independent_correct'] ?? 0);
                $attIndIncorrect = (int) ($c['independent_incorrect'] ?? 0);
                $attIndDenominator = $attIndCorrect + $attIndIncorrect;
                $attAssisted = (int) (($c['assisted_correct'] ?? 0) + ($c['assisted_incorrect'] ?? 0));
                $attSolViewed = (int) (($c['solution_viewed_correct'] ?? 0) + ($c['solution_viewed_incorrect'] ?? 0));
                $attUnanswered = (int) ($c['unanswered'] ?? 0) + max(0, $attTotalQ - $attRecordedQuestions);

                $totalQuestionsAttempted += $attTotalQ;
                $indCorrect += $attIndCorrect;
                $indIncorrect += $attIndIncorrect;
                $assistedAttemptsCount += $attAssisted;
                $solutionViewsCount += $attSolViewed;
                $unansweredQuestionsCount += $attUnanswered;

                $attemptItems[] = [
                    'attempt_id'              => (int) $att['id'],
                    'checkpoint_id'           => $cid,
                    'lesson_id'               => (int) $att['lesson_id'],
                    'lesson_title'            => (string) ($att['lesson_title'] ?: ('Lesson #' . (int) $att['lesson_id'])),
                    'attempt_number'          => $attNum,
                    'total_questions'         => $attTotalQ,
                    'independent_correct'     => $attIndCorrect,
                    'independent_incorrect'   => $attIndIncorrect,
                    'independent_denominator' => $attIndDenominator,
                    'assisted_questions'      => $attAssisted,
                    'solution_views'          => $attSolViewed,
                    'unanswered_questions'    => $attUnanswered,
                    'submitted_at'            => (string) $att['submitted_at'],
                ];
            }
        }

        // Also include hint / solution events recorded in the week on in-progress attempts
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $eventsTable)) === $eventsTable) {
            $this->wpdb->last_error = '';
            $evRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT checkpoint_id, attempt_number, question_id, event_type
                 FROM {$eventsTable}
                 WHERE student_id = %d
                   AND created_at >= %s
                   AND created_at <= %s",
                $studentId,
                $startBound,
                $endBound
            ), ARRAY_A) ?: [];
            if (!empty($this->wpdb->last_error)) {
                throw new RuntimeException('Practice events read failed: ' . $this->wpdb->last_error, 503);
            }

            $extraHints = [];
            $extraSolutions = [];
            foreach ($evRows as $ev) {
                $scopeKey = ((int) $ev['checkpoint_id']) . ':' . ((int) $ev['attempt_number']);
                if (isset($completedScopeKeys[$scopeKey])) {
                    continue;
                }
                $qKey = $scopeKey . ':' . ((int) $ev['question_id']);
                if ($ev['event_type'] === PracticeLoopRepository::EVENT_SOLUTION) {
                    $extraSolutions[$qKey] = true;
                } elseif ($ev['event_type'] === PracticeLoopRepository::EVENT_HINT) {
                    $extraHints[$qKey] = true;
                }
            }
            $assistedAttemptsCount += count($extraHints);
            $solutionViewsCount += count($extraSolutions);
        }

        // Independent correctness denominator includes ONLY independently answered questions.
        // Assisted, solution-viewed, and unanswered questions never enter this denominator.
        $independentDenominator = $indCorrect + $indIncorrect;
        $independentAccuracyPct = $independentDenominator > 0
            ? round(($indCorrect / $independentDenominator) * 100, 1)
            : null;

        // Separately labelled coverage measure: independent successes / all questions (never "independent accuracy").
        $coverageDenominator = $totalQuestionsAttempted;
        $coveragePct = $coverageDenominator > 0
            ? round(($indCorrect / $coverageDenominator) * 100, 1)
            : null;

        return [
            'independent_correct_count'        => $indCorrect,
            'independent_incorrect_count'      => $indIncorrect,
            'independent_denominator'          => $independentDenominator,
            'independent_label'                => sprintf('%d / %d independent answers', $indCorrect, $independentDenominator),
            'independent_accuracy_pct'         => $independentAccuracyPct,
            'total_questions_count'            => $coverageDenominator,
            'unanswered_questions_count'       => $unansweredQuestionsCount,
            'independent_coverage_count'       => $indCorrect,
            'independent_coverage_denominator' => $coverageDenominator,
            'independent_coverage_pct'         => $coveragePct,
            'independent_coverage_label'       => sprintf('%d / %d total questions solved independently (coverage)', $indCorrect, $coverageDenominator),
            'assisted_attempts_count'          => $assistedAttemptsCount,
            'assisted_questions_count'         => $assistedAttemptsCount,
            'solution_views_count'             => $solutionViewsCount,
            'solution_viewed_questions_count'  => $solutionViewsCount,
            'activity_measures_separate'       => true,
            'overlap_explanation'              => 'Assisted attempts and solution views are separate activity measures. Because a student may use a hint and also view a solution on the same question, these activity measures may overlap and must not be added together or treated as independent mastery.',
            'attempts'                         => $attemptItems,
        ];
    }

    /**
     * Load Mock Autopsy analyses relevant to the reviewed week.
     *
     * @param array<string, mixed> $rawPlannerData
     * @return array<int, array<string, mixed>>
     */
    protected function loadWeekMockAutopsiesEvidence(
        int $studentId,
        string $mondayStr,
        string $sundayStr,
        array $rawPlannerData
    ): array {
        $tAutopsies = $this->wpdb->prefix . 'cnm_mock_autopsies';
        $tItems = $this->wpdb->prefix . 'cnm_mock_autopsy_items';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tAutopsies)) !== $tAutopsies) {
            return [];
        }

        $this->wpdb->last_error = '';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT *
             FROM {$tAutopsies}
             WHERE student_id = %d
             ORDER BY updated_at DESC, id DESC
             LIMIT 10",
            $studentId
        ), ARRAY_A) ?: [];
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Mock Autopsy read failed: ' . $this->wpdb->last_error, 503);
        }

        $out = [];
        foreach ($rows as $r) {
            $uid = (string) ($r['autopsy_uid'] ?? '');
            $corrList = [];
            if (!empty($r['selected_corrections_json'])) {
                $dec = json_decode((string) $r['selected_corrections_json'], true);
                if (is_array($dec)) {
                    $corrList = $dec;
                }
            }
            $publishedCount = 0;
            $pendingCount = 0;
            foreach ($corrList as $c) {
                if (!is_array($c) || ($c['schedule_choice'] ?? '') === 'skip') {
                    continue;
                }
                if (!empty($c['already_scheduled']) || !empty($c['scheduled_task_id'])) {
                    $publishedCount++;
                } else {
                    $pendingCount++;
                }
            }

            // Also check wp_cnm_mock_autopsy_items if selected_corrections_json was empty
            $unscheduledItems = [];
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tItems)) === $tItems && $uid !== '') {
                $itemRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT entry_uid, question_id, subject, chapter_link, primary_cause, corrective_action, action_task_published, planner_task_id
                     FROM {$tItems}
                     WHERE autopsy_uid = %s AND student_id = %d
                     ORDER BY id ASC",
                    $uid,
                    $studentId
                ), ARRAY_A) ?: [];
                foreach ($itemRows as $ir) {
                    if (!empty($ir['action_task_published']) || !empty($ir['planner_task_id'])) {
                        if (empty($corrList)) {
                            $publishedCount++;
                        }
                    } else {
                        if (empty($corrList)) {
                            $pendingCount++;
                        }
                        $unscheduledItems[] = $ir;
                    }
                }
            }

            $attemptKey = !empty($r['checkpoint_attempt_id'])
                ? ('chk_' . (int) $r['checkpoint_attempt_id'])
                : (!empty($r['score_id']) ? ('score_' . (int) $r['score_id']) : '');

            $out[] = [
                'id'                          => (int) $r['id'],
                'autopsy_uid'                 => $uid,
                'attempt_key'                 => $attemptKey,
                'status'                      => (string) ($r['status'] ?? 'in_progress'),
                'published_corrections_count' => $publishedCount,
                'pending_corrections_count'   => $pendingCount,
                'unscheduled_items'           => $unscheduledItems,
                'selected_corrections'        => $corrList,
                'updated_at'                  => (string) ($r['updated_at'] ?? ''),
                'url'                         => $attemptKey !== ''
                    ? add_query_arg('attempt_key', $attemptKey, site_url('/dashboard/refocus/mock-autopsy'))
                    : site_url('/dashboard/refocus/mock-autopsy'),
            ];
        }

        return $out;
    }

    /**
     * Load student-owned topic rating changes recorded in `rank_snapshot` during the reviewed week.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function loadWeekTopicRatingChanges(int $studentId, string $mondayStr, string $sundayStr): array
    {
        $rankState = $this->toolRepo->getCurrentState($studentId, 'rank_snapshot', 'default');
        if ($rankState === null || !is_array($rankState->data_decoded ?? null)) {
            return [];
        }
        $data = $rankState->data_decoded;
        $changes = [];

        if (isset($data['rating_history']) && is_array($data['rating_history'])) {
            foreach ($data['rating_history'] as $rh) {
                if (!is_array($rh)) {
                    continue;
                }
                $ts = substr((string) ($rh['updated_at'] ?? ($rh['recorded_at'] ?? '')), 0, 10);
                if ($ts >= $mondayStr && $ts <= $sundayStr) {
                    $changes[] = [
                        'topic_key'      => (string) ($rh['topic_key'] ?? ($rh['chapter'] ?? '')),
                        'title'          => (string) ($rh['title'] ?? ($rh['chapter'] ?? 'Topic')),
                        'subject'        => (string) ($rh['subject'] ?? 'General'),
                        'previous_grade' => isset($rh['previous_grade']) ? (string) $rh['previous_grade'] : null,
                        'current_grade'  => (string) ($rh['current_grade'] ?? ($rh['grade'] ?? '')),
                        'updated_at'     => (string) ($rh['updated_at'] ?? ($rh['recorded_at'] ?? '')),
                        'evidence_label' => 'Student self-rating',
                    ];
                }
            }
        }

        if (empty($changes) && isset($data['chapters']) && is_array($data['chapters'])) {
            foreach ($data['chapters'] as $chapKey => $chapInfo) {
                if (!is_array($chapInfo)) {
                    continue;
                }
                $ts = substr((string) ($chapInfo['updated_at'] ?? ''), 0, 10);
                if ($ts === '' || ($ts >= $mondayStr && $ts <= $sundayStr)) {
                    $changes[] = [
                        'topic_key'      => (string) $chapKey,
                        'title'          => (string) ($chapInfo['title'] ?? ucwords(str_replace(['_', '-'], ' ', (string) $chapKey))),
                        'subject'        => (string) ($chapInfo['subject'] ?? 'General'),
                        'previous_grade' => isset($chapInfo['previous_grade']) ? (string) $chapInfo['previous_grade'] : null,
                        'current_grade'  => (string) ($chapInfo['grade'] ?? ($chapInfo['current_grade'] ?? '')),
                        'updated_at'     => (string) ($chapInfo['updated_at'] ?? ''),
                        'evidence_label' => 'Student self-rating',
                    ];
                }
            }
        }

        return array_slice($changes, 0, 10);
    }

    /**
     * Load Win Vault records created during `[$mondayStr .. $sundayStr]` with explicit provenance labels.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function loadWeekWinsEvidence(int $studentId, string $mondayStr, string $sundayStr): array
    {
        $winTable = $this->wpdb->prefix . 'cnm_win_vault';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $winTable)) !== $winTable) {
            return [];
        }

        $this->wpdb->last_error = '';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT win_id, source_tool, source_event, win_type, title, description, category, created_at
             FROM {$winTable}
             WHERE student_id = %d
               AND created_at >= %s
               AND created_at <= %s
             ORDER BY created_at DESC, win_id DESC
             LIMIT 15",
            $studentId,
            $mondayStr . ' 00:00:00',
            $sundayStr . ' 23:59:59'
        ), ARRAY_A) ?: [];
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Win Vault read failed: ' . $this->wpdb->last_error, 503);
        }

        $wins = [];
        foreach ($rows as $r) {
            $sourceTool = strtolower((string) ($r['source_tool'] ?? ''));
            $winType = strtolower((string) ($r['win_type'] ?? ''));
            if (in_array($sourceTool, ['practice_mastery', 'checkpoint', 'test_score'], true)
                || str_contains($winType, 'checkpoint')
                || str_contains($winType, 'mastery')
            ) {
                $evidenceKind = 'assessed';
                $evidenceLabel = 'Assessed';
            } elseif (in_array($sourceTool, ['focus_block', 'focus_blocks'], true)
                || str_contains($winType, 'focus')
            ) {
                $evidenceKind = 'recorded_focus_session';
                $evidenceLabel = 'Recorded focus session';
            } else {
                $evidenceKind = 'self_reported';
                $evidenceLabel = 'Self-reported';
            }

            $wins[] = [
                'win_id'         => (int) $r['win_id'],
                'title'          => (string) ($r['title'] ?? 'Win'),
                'description'    => (string) ($r['description'] ?? ''),
                'category'       => (string) ($r['category'] ?? 'General'),
                'evidence_kind'  => $evidenceKind,
                'evidence_label' => $evidenceLabel,
                'created_at'     => (string) ($r['created_at'] ?? ''),
            ];
        }

        return $wins;
    }

    public function formatMinutesLabel(int $minutes): string
    {
        $minutes = max(0, $minutes);
        if ($minutes === 0) {
            return '0 min';
        }
        $hours = intdiv($minutes, 60);
        $rem = $minutes % 60;
        if ($hours > 0 && $rem > 0) {
            return sprintf('%dh %dm', $hours, $rem);
        }
        if ($hours > 0) {
            return sprintf('%dh', $hours);
        }
        return sprintf('%d min', $rem);
    }

    /**
     * Build Step 2 ("Reflect") view model including authorised student-owned evidence candidates that can be attached.
     *
     * @param array<string, mixed> $weekBounds
     * @param array<string, mixed> $reviewRecord
     * @param array<string, mixed> $step1Evidence
     * @param array<string, mixed> $rawPlannerData
     * @return array<string, mixed>
     */
    protected function buildStep2ReflectionView(
        int $studentId,
        array $weekBounds,
        array $reviewRecord,
        array $step1Evidence,
        array $rawPlannerData
    ): array {
        $refl = is_array($reviewRecord['reflection'] ?? null) ? $reviewRecord['reflection'] : [];
        $attachableItems = $this->listAuthorisedAttachableEvidence($studentId, $step1Evidence, $rawPlannerData);

        return [
            'provenance_label'     => 'Student-reported reflection (optional — not an automatic diagnosis)',
            'privacy_notice'       => 'Your personal reflections and blockers stay private unless you explicitly choose to include them when sharing with your mentor.',
            'what_worked'          => (string) ($refl['what_worked'] ?? ''),
            'what_got_in_way'      => (string) ($refl['what_got_in_way'] ?? ''),
            'what_will_change'     => (string) ($refl['what_will_change'] ?? ''),
            'mentor_question'      => (string) ($refl['mentor_question'] ?? ''),
            'blockers'             => array_values(is_array($refl['blockers'] ?? null) ? $refl['blockers'] : []),
            'other_blocker_note'   => (string) ($refl['other_blocker_note'] ?? ''),
            'attached_evidence'    => array_values(is_array($refl['attached_evidence'] ?? null) ? $refl['attached_evidence'] : []),
            'attachable_candidates'=> $attachableItems,
        ];
    }

    /**
     * List student-owned evidence items that can be attached in Step 2.
     *
     * @param array<string, mixed> $step1Evidence
     * @param array<string, mixed> $rawPlannerData
     * @return array<int, array{evidence_type:string,evidence_id:string,label:string,meta:string}>
     */
    protected function listAuthorisedAttachableEvidence(
        int $studentId,
        array $step1Evidence,
        array $rawPlannerData
    ): array {
        $candidates = [];

        // 1. Tasks from reviewed week
        $allWeekTasks = array_merge(
            $step1Evidence['task_outcomes']['completed_tasks'] ?? [],
            $step1Evidence['task_outcomes']['partial_tasks'] ?? [],
            $step1Evidence['task_outcomes']['blocked_tasks'] ?? [],
            $step1Evidence['task_outcomes']['unfinished_tasks'] ?? []
        );
        foreach ($allWeekTasks as $t) {
            if (!is_array($t) || empty($t['task_id'])) {
                continue;
            }
            $candidates[] = [
                'evidence_type' => 'task',
                'evidence_id'   => (string) $t['task_id'],
                'label'         => (string) $t['title'],
                'meta'          => sprintf('Task · %s · %s', (string) ($t['subject'] ?? 'General'), (string) ($t['status_label'] ?? '')),
            ];
        }

        // 2. Focus Block sessions
        foreach (($step1Evidence['contextual_evidence']['focus_blocks'] ?? []) as $fb) {
            if (!is_array($fb) || empty($fb['session_id'])) {
                continue;
            }
            $candidates[] = [
                'evidence_type' => 'focus_session',
                'evidence_id'   => (string) $fb['session_id'],
                'label'         => (string) ($fb['objective'] ?? 'Focus Block'),
                'meta'          => sprintf('Focus Block · %d min · %s', (int) ($fb['duration_minutes'] ?? 0), (string) ($fb['date'] ?? '')),
            ];
        }

        // 3. Mock Autopsy analyses
        foreach (($step1Evidence['contextual_evidence']['mock_autopsies'] ?? []) as $ma) {
            if (!is_array($ma) || empty($ma['autopsy_uid'])) {
                continue;
            }
            $candidates[] = [
                'evidence_type' => 'mock_autopsy',
                'evidence_id'   => (string) $ma['autopsy_uid'],
                'label'         => 'Mock Autopsy (' . (string) ($ma['attempt_key'] ?: $ma['autopsy_uid']) . ')',
                'meta'          => 'Mock Autopsy · ' . ucfirst((string) ($ma['status'] ?? 'in_progress')),
            ];
        }

        // 4. Checkpoint attempts
        foreach (($step1Evidence['learning_results']['attempts'] ?? []) as $att) {
            if (!is_array($att) || empty($att['attempt_id'])) {
                continue;
            }
            $candidates[] = [
                'evidence_type' => 'checkpoint_attempt',
                'evidence_id'   => (string) $att['attempt_id'],
                'label'         => (string) ($att['lesson_title'] ?? ('Checkpoint Attempt #' . (int) $att['attempt_id'])),
                'meta'          => sprintf('Practice · %d/%d independent', (int) ($att['independent_correct'] ?? 0), (int) ($att['total_questions'] ?? 0)),
            ];
        }

        // 5. Student-owned contextual doubts
        $doubts = $this->doubtRepo->getDoubtsForStudent($studentId, [], 10, 0);
        foreach ($doubts as $dbt) {
            if (!is_array($dbt) || empty($dbt['id'])) {
                continue;
            }
            $candidates[] = [
                'evidence_type' => 'doubt',
                'evidence_id'   => (string) $dbt['id'],
                'label'         => (string) ($dbt['title'] ?? ('Doubt #' . (int) $dbt['id'])),
                'meta'          => 'Doubt · ' . (string) ($dbt['subject_name'] ?? 'General'),
            ];
        }

        return $candidates;
    }

    /**
     * Validate and normalize Step 2 Reflection input, strictly verifying student ownership
     * on every attached evidence item.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $existingReflection
     * @param array<string, mixed> $rawPlannerData
     * @return array<string, mixed>
     */
    protected function validateAndNormalizeReflectionInput(
        int $studentId,
        array $input,
        array $existingReflection,
        array $rawPlannerData
    ): array {
        $whatWorked = array_key_exists('what_worked', $input)
            ? mb_substr(trim(sanitize_textarea_field((string) $input['what_worked'])), 0, 2000)
            : (string) ($existingReflection['what_worked'] ?? '');

        $whatGotInWay = array_key_exists('what_got_in_way', $input)
            ? mb_substr(trim(sanitize_textarea_field((string) $input['what_got_in_way'])), 0, 2000)
            : (string) ($existingReflection['what_got_in_way'] ?? '');

        $whatWillChange = array_key_exists('what_will_change', $input)
            ? mb_substr(trim(sanitize_textarea_field((string) $input['what_will_change'])), 0, 2000)
            : (string) ($existingReflection['what_will_change'] ?? '');

        $mentorQuestion = array_key_exists('mentor_question', $input)
            ? mb_substr(trim(sanitize_textarea_field((string) $input['mentor_question'])), 0, 1500)
            : (string) ($existingReflection['mentor_question'] ?? '');

        $otherBlockerNote = array_key_exists('other_blocker_note', $input)
            ? mb_substr(trim(sanitize_text_field((string) $input['other_blocker_note'])), 0, 300)
            : (string) ($existingReflection['other_blocker_note'] ?? '');

        $rawBlockers = array_key_exists('blockers', $input) && is_array($input['blockers'])
            ? $input['blockers']
            : ((array_key_exists('selected_blockers', $input) && is_array($input['selected_blockers']))
                ? $input['selected_blockers']
                : ($existingReflection['blockers'] ?? []));
        $cleanBlockers = [];
        foreach ($rawBlockers as $bCode) {
            $bCode = strtolower(trim((string) $bCode));
            if (isset(self::BLOCKER_OPTIONS[$bCode]) && !in_array($bCode, $cleanBlockers, true)) {
                $cleanBlockers[] = $bCode;
            }
        }

        $rawAttachments = array_key_exists('attached_evidence', $input) && is_array($input['attached_evidence'])
            ? $input['attached_evidence']
            : ((array_key_exists('evidence_attachments', $input) && is_array($input['evidence_attachments']))
                ? $input['evidence_attachments']
                : ($existingReflection['attached_evidence'] ?? []));
        $cleanAttachments = [];
        foreach ($rawAttachments as $att) {
            if (!is_array($att)) {
                continue;
            }
            $evType = strtolower(trim((string) ($att['evidence_type'] ?? ($att['type'] ?? ''))));
            $evId = trim((string) ($att['evidence_id'] ?? ($att['id'] ?? '')));
            if ($evType === '' || $evId === '') {
                continue;
            }
            $verified = $this->verifyStudentOwnsEvidenceItem($studentId, $evType, $evId, $rawPlannerData);
            if ($verified === null) {
                throw new WeeklyReviewConflictException(
                    'Access denied: attached evidence item does not belong to this student or does not exist.',
                    'unauthorized_evidence_attachment',
                    ['evidence_type' => $evType, 'evidence_id' => $evId],
                    403
                );
            }
            $cleanAttachments[] = $verified;
        }

        return [
            'what_worked'        => $whatWorked,
            'what_got_in_way'    => $whatGotInWay,
            'what_will_change'   => $whatWillChange,
            'mentor_question'    => $mentorQuestion,
            'blockers'           => $cleanBlockers,
            'other_blocker_note' => $otherBlockerNote,
            'attached_evidence'  => $cleanAttachments,
        ];
    }

    /**
     * Verify server-side that an attached evidence item (`task`, `focus_session`, `mock_autopsy`, `checkpoint_attempt`, `doubt`)
     * belongs to `$studentId`. Returns normalized attachment array or null if unauthorized/missing.
     *
     * @param array<string, mixed> $rawPlannerData
     * @return array{evidence_type:string,evidence_id:string,label:string,provenance:string}|null
     */
    protected function verifyStudentOwnsEvidenceItem(
        int $studentId,
        string $evType,
        string $evId,
        array $rawPlannerData
    ): ?array {
        if ($evType === 'task') {
            foreach (($rawPlannerData['planner'] ?? []) as $dayObj) {
                foreach (($dayObj['blocks'] ?? []) as $blk) {
                    if (is_array($blk) && (string) ($blk['id'] ?? '') === $evId) {
                        return [
                            'evidence_type' => 'task',
                            'evidence_id'   => $evId,
                            'label'         => (string) ($blk['title'] ?? 'Study Task'),
                            'provenance'    => 'Student-reported task',
                        ];
                    }
                }
            }
            foreach ($this->extractUnscheduledTasks($rawPlannerData) as $ut) {
                if (is_array($ut) && (string) ($ut['id'] ?? '') === $evId) {
                    return [
                        'evidence_type' => 'task',
                        'evidence_id'   => $evId,
                        'label'         => (string) ($ut['title'] ?? 'Unscheduled Task'),
                        'provenance'    => 'Student-reported task',
                    ];
                }
            }
            return null;
        }

        if ($evType === 'focus_session') {
            $focusTable = $this->wpdb->prefix . 'cnm_focus_sessions';
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT session_id, objective FROM {$focusTable} WHERE session_id = %d AND student_id = %d LIMIT 1",
                (int) $evId,
                $studentId
            ), ARRAY_A);
            if (!$row) {
                return null;
            }
            return [
                'evidence_type' => 'focus_session',
                'evidence_id'   => (string) $row['session_id'],
                'label'         => (string) ($row['objective'] ?: 'Focus Block'),
                'provenance'    => 'Recorded focus session',
            ];
        }

        if ($evType === 'mock_autopsy') {
            $tAutopsies = $this->wpdb->prefix . 'cnm_mock_autopsies';
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT autopsy_uid FROM {$tAutopsies} WHERE autopsy_uid = %s AND student_id = %d LIMIT 1",
                $evId,
                $studentId
            ), ARRAY_A);
            if (!$row) {
                return null;
            }
            return [
                'evidence_type' => 'mock_autopsy',
                'evidence_id'   => (string) $row['autopsy_uid'],
                'label'         => 'Mock Autopsy (' . (string) $row['autopsy_uid'] . ')',
                'provenance'    => 'Student-reported reflection',
            ];
        }

        if ($evType === 'checkpoint_attempt') {
            $attemptsTable = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT id, checkpoint_id FROM {$attemptsTable} WHERE id = %d AND student_id = %d LIMIT 1",
                (int) $evId,
                $studentId
            ), ARRAY_A);
            if (!$row) {
                return null;
            }
            return [
                'evidence_type' => 'checkpoint_attempt',
                'evidence_id'   => (string) $row['id'],
                'label'         => 'Checkpoint Attempt #' . (int) $row['id'],
                'provenance'    => 'Assessed checkpoint attempt',
            ];
        }

        if ($evType === 'doubt') {
            $doubtsTable = $this->wpdb->prefix . 'cnm_doubts';
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT id, title FROM {$doubtsTable} WHERE id = %d AND student_id = %d LIMIT 1",
                (int) $evId,
                $studentId
            ), ARRAY_A);
            if (!$row) {
                return null;
            }
            return [
                'evidence_type' => 'doubt',
                'evidence_id'   => (string) $row['id'],
                'label'         => (string) ($row['title'] ?: ('Doubt #' . (int) $row['id'])),
                'provenance'    => 'Student-reported doubt',
            ];
        }

        return null;
    }

    /**
     * Save Step 2 reflection & step progress (`POST /refocus/weekly-review/reflect`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function saveReflection(int $studentId, array $payload): array
    {
        $actionId = $this->requireValidActionId($payload);
        $expectedVersion = $this->requireExpectedVersion($payload);
        $weekBounds = $this->resolveWeekBounds($studentId, isset($payload['week_key']) ? (string) $payload['week_key'] : null);
        $weekKey = $weekBounds['week_key'];
        $nextStep = isset($payload['next_step']) && is_numeric($payload['next_step'])
            ? max(1, min(3, (int) $payload['next_step']))
            : 3;

        $this->triggerFailureCheckpointIfArmed($studentId, 'save_reflection', $payload);

        return $this->withStudentWeeklyReviewLock($studentId, function () use (
            $studentId, $payload, $actionId, $expectedVersion, $weekBounds, $weekKey, $nextStep
        ) {
            $rawPlannerInfo = $this->fetchRawPlannerState($studentId);
            $rawPlannerData = is_array($rawPlannerInfo['data'] ?? null) ? $rawPlannerInfo['data'] : [];
            $reviewRecord = $this->loadReviewRowReadOnly($studentId, $weekBounds, $rawPlannerData);

            $normalizedReflection = $this->validateAndNormalizeReflectionInput(
                $studentId,
                $payload,
                $reviewRecord['reflection'],
                $rawPlannerData
            );

            $payloadHash = hash('sha256', (string) wp_json_encode([
                'op'         => 'save_reflection',
                'week_key'   => $weekKey,
                'reflection' => $normalizedReflection,
                'next_step'  => $nextStep,
            ]));

            $replay = $this->checkReviewActionLedger($studentId, $reviewRecord, $actionId, $payloadHash, $weekKey);
            if ($replay !== null) {
                return $replay;
            }

            if ($reviewRecord['review_status'] === 'completed') {
                throw new WeeklyReviewConflictException(
                    'This weekly review is already completed and its historical record is protected. Use an explicit dated amendment to record post-completion additions.',
                    'completed_review_immutable',
                    [
                        'current_version' => (int) $reviewRecord['version'],
                        'review_status'   => 'completed',
                        'workspace'       => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'view' => 'detail', 'can_edit' => true]),
                    ],
                    409
                );
            }

            $currentVersion = (int) $reviewRecord['version'];
            if ($expectedVersion !== $currentVersion) {
                throw new WeeklyReviewConflictException(
                    'This weekly review was updated in another tab or session. Review the latest state and retry.',
                    'version_conflict',
                    [
                        'current_version' => $currentVersion,
                        'workspace'       => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
                    ],
                    409
                );
            }

            $nextVersion = $currentVersion + 1;
            $targetStatus = ($reviewRecord['review_status'] === 'completed') ? 'completed' : 'draft';
            $ledger = $reviewRecord['action_ledger'];
            $now = current_time('mysql');

            $ledger[$actionId] = [
                'op'                => 'save_reflection',
                'state'             => 'completed',
                'payload_hash'      => $payloadHash,
                'version'           => $nextVersion,
                'committed_at'      => $now,
                'committed_summary' => [
                    'review_status' => $targetStatus,
                    'current_step'  => $nextStep,
                ],
            ];
            $ledger = $this->trimCompletedLedgerEntries($ledger);

            $this->persistReviewRow(
                $studentId,
                $weekBounds,
                $reviewRecord,
                [
                    'review_status'      => $targetStatus,
                    'current_step'       => $nextStep,
                    'reflection_json'    => wp_json_encode($normalizedReflection),
                    'action_ledger_json' => wp_json_encode($ledger),
                    'version'            => $nextVersion,
                    'updated_at'         => $now,
                ]
            );

            // Also sync working draft fields into canonical power_planner for connected continuity
            $this->planService->saveWeeklyReview($studentId, $weekKey, [
                'what_worked'     => $normalizedReflection['what_worked'],
                'what_got_in_way' => $normalizedReflection['what_got_in_way'],
                'mentor_question' => $normalizedReflection['mentor_question'],
                'adjustments'     => $normalizedReflection['what_will_change'] !== '' ? [$normalizedReflection['what_will_change']] : [],
            ], false);

            return [
                'status'            => 'ok',
                'idempotent_replay' => false,
                'action_id'         => $actionId,
                'version'           => $nextVersion,
                'workspace'         => $this->getWorkspaceEnvelope($studentId, [
                    'week_key' => $weekKey,
                    'step'     => $nextStep,
                    'can_edit' => true,
                ]),
            ];
        });
    }

    /**
     * Build Step 3 ("Adjust next week") view model:
     * - Evidence-supported, editable proposals across the 6 canonical types + custom student-defined actions
     * - Authoritative linkage for already applied proposals (linking to Daily Missions / Weekly Planner)
     * - Exact before/after confirmation comparison (`plan_comparison`)
     * - Button labels with actual counts (`"Review N changes"` / `"Apply N changes"`)
     *
     * @param array<string, mixed> $weekBounds
     * @param array<string, mixed> $reviewRecord
     * @param array<string, mixed> $step1Evidence
     * @param array<string, mixed> $step2Reflection
     * @param array<string, mixed> $rawPlannerData
     * @return array<string, mixed>
     */
    public function buildStep3AdjustmentsView(
        int $studentId,
        array $weekBounds,
        array $reviewRecord,
        array $step1Evidence,
        array $step2Reflection,
        array $rawPlannerData,
        int $plannerRevision
    ): array {
        $proposals = $this->buildStep3Proposals(
            $studentId,
            $weekBounds,
            $reviewRecord,
            $step1Evidence,
            $step2Reflection,
            $rawPlannerData
        );

        $planComparison = $this->buildPlanComparison(
            $studentId,
            $weekBounds,
            $proposals,
            $rawPlannerData,
            $plannerRevision
        );

        $selectedCount = (int) $planComparison['selected_changes_count'];
        $reviewBtnLabel = sprintf('Review %d %s', $selectedCount, $selectedCount === 1 ? 'change' : 'changes');
        $applyBtnLabel = sprintf('Apply %d %s', $selectedCount, $selectedCount === 1 ? 'change' : 'changes');

        return [
            'target_week_key'       => $weekBounds['next_week_key'],
            'target_monday_date'    => $weekBounds['next_monday_date'],
            'target_sunday_date'    => $weekBounds['next_sunday_date'],
            'target_range_label'    => $weekBounds['next_range_label'],
            'target_week_days'      => $weekBounds['next_week_days'],
            'plan_history_notice'   => $step1Evidence['plan_history_notice'],
            'proposals'             => $proposals,
            'selected_changes_count'=> $selectedCount,
            'review_button_label'   => $reviewBtnLabel,
            'apply_button_label'    => $applyBtnLabel,
            'complete_no_changes_label' => 'Complete without changes',
            'plan_comparison'       => $planComparison,
        ];
    }

    /**
     * Generate evidence-supported proposals for next week, merged with any saved student draft edits
     * and synchronized against live `power_planner/default` tasks.
     *
     * @param array<string, mixed> $weekBounds
     * @param array<string, mixed> $reviewRecord
     * @param array<string, mixed> $step1Evidence
     * @param array<string, mixed> $step2Reflection
     * @param array<string, mixed> $rawPlannerData
     * @return array<int, array<string, mixed>>
     */
    protected function buildStep3Proposals(
        int $studentId,
        array $weekBounds,
        array $reviewRecord,
        array $step1Evidence,
        array $step2Reflection,
        array $rawPlannerData
    ): array {
        $weekKey = (string) $weekBounds['week_key'];
        $nextWeekKey = (string) $weekBounds['next_week_key'];
        $nextMondayStr = (string) $weekBounds['next_monday_date'];
        $nextSundayStr = (string) $weekBounds['next_sunday_date'];
        $nextDays = $weekBounds['next_week_days'];
        $day1 = $nextDays[0]['date'] ?? $nextMondayStr;
        $day2 = $nextDays[1]['date'] ?? $nextMondayStr;
        $day3 = $nextDays[2]['date'] ?? $nextMondayStr;
        $day4 = $nextDays[3]['date'] ?? $nextMondayStr;
        $day5 = $nextDays[4]['date'] ?? $nextMondayStr;

        $plannerDays = is_array($rawPlannerData['planner'] ?? null) ? $rawPlannerData['planner'] : [];
        $nextWeekTasksByDate = [];
        $allNextWeekTasks = [];
        foreach ($nextDays as $nd) {
            $dStr = $nd['date'];
            $nextWeekTasksByDate[$dStr] = [];
            foreach (($plannerDays[$dStr]['blocks'] ?? []) as $blk) {
                if (!is_array($blk) || strcasecmp((string) ($blk['status'] ?? ''), 'Cancelled') === 0) {
                    continue;
                }
                if (!empty($blk['is_completed']) || strcasecmp((string) ($blk['status'] ?? ''), 'Completed') === 0) {
                    continue;
                }
                $blk['scheduled_date'] = $dStr;
                $nextWeekTasksByDate[$dStr][] = $blk;
                $allNextWeekTasks[] = $blk;
            }
        }

        $generated = [];

        // 1. Move existing work (`move_task`):
        //    Prefer unfinished/blocked/partial task from reviewed week, or an existing task in next week.
        $blockedOrUnfinished = $step1Evidence['contextual_evidence']['blocked_work'] ?? [];
        if (!empty($blockedOrUnfinished) && is_array($blockedOrUnfinished[0] ?? null)) {
            $srcTask = $blockedOrUnfinished[0];
            $srcTaskId = (string) $srcTask['task_id'];
            $srcDur = (int) ($srcTask['duration_minutes'] ?? 45);
            $srcUntimed = !empty($srcTask['is_untimed']);
            $pid = 'wr_prop_' . $weekKey . '_move_' . preg_replace('/[^A-Za-z0-9_]/', '', $srcTaskId);

            $generated[$pid] = [
                'proposal_id'         => $pid,
                'proposal_type'       => 'move_task',
                'proposal_type_label' => self::PROPOSAL_TYPES['move_task']['label'],
                'is_custom'           => false,
                'provenance_label'    => 'Evidence-supported proposal',
                'target_task_id'      => $srcTaskId,
                'source_date'         => (string) ($srcTask['scheduled_date'] ?? ''),
                'source_in_next_week' => false,
                'subject'             => (string) ($srcTask['subject'] ?? 'General'),
                'chapter'             => (string) ($srcTask['chapter'] ?? ''),
                'task_type'           => (string) ($srcTask['task_type'] ?? 'Revision'),
                'title'               => (string) $srcTask['title'],
                'description'         => sprintf(
                    'Move unfinished task "%s" (%s) from %s into next week (%s).',
                    (string) $srcTask['title'],
                    $srcUntimed ? 'Untimed' : ($srcDur . ' min'),
                    (string) ($srcTask['scheduled_date'] ?? 'this week'),
                    $day1
                ),
                'reason'              => sprintf(
                    'Marked %s on %s in your saved plan.',
                    strtolower((string) ($srcTask['status_label'] ?? 'unfinished')),
                    (string) ($srcTask['scheduled_date'] ?? 'this week')
                ),
                'supporting_evidence' => array_values(array_filter([
                    sprintf('Saved task status on %s: %s.', (string) ($srcTask['scheduled_date'] ?? 'this week'), (string) ($srcTask['status_label'] ?? 'Unfinished')),
                    !empty($srcTask['student_note']) ? ('Student note: "' . (string) $srcTask['student_note'] . '"') : null,
                    'No tasks are rolled over automatically without your confirmation.',
                ])),
                'before_minutes'      => $srcUntimed ? 0 : $srcDur,
                'estimated_minutes'   => $srcUntimed ? null : $srcDur,
                'is_untimed'          => $srcUntimed,
                'schedule_choice'     => 'date',
                'scheduled_date'      => $day1,
                'selected'            => true,
                'lesson_id'           => $srcTask['lesson_id'] ?? null,
                'completion_criterion'=> (string) ($srcTask['completion_criterion'] ?: 'Complete moved mission and verify key steps.'),
            ];
        } elseif (!empty($allNextWeekTasks)) {
            $srcTask = $allNextWeekTasks[0];
            $srcTaskId = (string) ($srcTask['id'] ?? '');
            $srcDate = (string) ($srcTask['scheduled_date'] ?? $day1);
            $destDate = ($srcDate === $day1) ? $day3 : $day1;
            $srcUntimed = !empty($srcTask['is_untimed']) || (int) ($srcTask['duration'] ?? 0) <= 0;
            $srcDur = $srcUntimed ? 0 : max(0, (int) ($srcTask['duration'] ?? 45));
            $pid = 'wr_prop_' . $weekKey . '_move_' . preg_replace('/[^A-Za-z0-9_]/', '', $srcTaskId);

            $generated[$pid] = [
                'proposal_id'         => $pid,
                'proposal_type'       => 'move_task',
                'proposal_type_label' => self::PROPOSAL_TYPES['move_task']['label'],
                'is_custom'           => false,
                'provenance_label'    => 'Evidence-supported proposal',
                'target_task_id'      => $srcTaskId,
                'source_date'         => $srcDate,
                'source_in_next_week' => true,
                'subject'             => (string) ($srcTask['subject'] ?? 'General'),
                'chapter'             => (string) ($srcTask['chapter'] ?? ''),
                'task_type'           => (string) ($srcTask['task_type'] ?? 'Revision'),
                'title'               => (string) ($srcTask['title'] ?? 'Study Task'),
                'description'         => sprintf(
                    'Move "%s" (%s) from %s to %s within next week.',
                    (string) ($srcTask['title'] ?? 'Study Task'),
                    $srcUntimed ? 'Untimed' : ($srcDur . ' min'),
                    $srcDate,
                    $destDate
                ),
                'reason'              => 'Allows you to shift existing next-week work to a better day without adding weekly allocated time.',
                'supporting_evidence' => [
                    sprintf('Currently scheduled on %s (%s).', $srcDate, $srcUntimed ? 'Untimed' : ($srcDur . ' min')),
                    'Moving within the target week adds 0 min to weekly allocated time.',
                ],
                'before_minutes'      => $srcDur,
                'estimated_minutes'   => $srcUntimed ? null : $srcDur,
                'is_untimed'          => $srcUntimed,
                'schedule_choice'     => 'skip',
                'scheduled_date'      => $destDate,
                'selected'            => false,
                'lesson_id'           => !empty($srcTask['lesson_id']) ? (int) $srcTask['lesson_id'] : null,
                'completion_criterion'=> (string) ($srcTask['completion_criterion'] ?? ''),
            ];
        }

        // 2. Reduce scope (`reduce_scope`):
        //    Look for a next-week task with duration >= 45m (or a second unfinished task) to offer a scope reduction.
        $scopeCandidate = null;
        $scopeInNextWeek = false;
        foreach ($allNextWeekTasks as $nwt) {
            $d = (int) ($nwt['duration'] ?? 0);
            if ($d >= 45) {
                $scopeCandidate = $nwt;
                $scopeInNextWeek = true;
                break;
            }
        }
        if ($scopeCandidate !== null) {
            $scId = (string) ($scopeCandidate['id'] ?? '');
            $scDate = (string) ($scopeCandidate['scheduled_date'] ?? $day2);
            $beforeMins = (int) ($scopeCandidate['duration'] ?? 60);
            $afterMins = max(20, $beforeMins - 20);
            $pid = 'wr_prop_' . $weekKey . '_scope_' . preg_replace('/[^A-Za-z0-9_]/', '', $scId);
            $hasWorkloadBlocker = in_array('workload', $step2Reflection['blockers'] ?? [], true)
                || in_array('tiredness', $step2Reflection['blockers'] ?? [], true);

            $generated[$pid] = [
                'proposal_id'         => $pid,
                'proposal_type'       => 'reduce_scope',
                'proposal_type_label' => self::PROPOSAL_TYPES['reduce_scope']['label'],
                'is_custom'           => false,
                'provenance_label'    => 'Evidence-supported proposal',
                'target_task_id'      => $scId,
                'source_date'         => $scDate,
                'source_in_next_week' => $scopeInNextWeek,
                'subject'             => (string) ($scopeCandidate['subject'] ?? 'General'),
                'chapter'             => (string) ($scopeCandidate['chapter'] ?? ''),
                'task_type'           => (string) ($scopeCandidate['task_type'] ?? 'Practice'),
                'title'               => (string) ($scopeCandidate['title'] ?? 'Study Task'),
                'description'         => sprintf(
                    'Reduce scope of "%s" on %s from %d min to %d min (-%d min).',
                    (string) ($scopeCandidate['title'] ?? 'Study Task'),
                    $scDate,
                    $beforeMins,
                    $afterMins,
                    $beforeMins - $afterMins
                ),
                'reason'              => $hasWorkloadBlocker
                    ? 'You reported workload or tiredness in Step 2; shortening this block protects completion quality.'
                    : sprintf('Scheduled for %d min on %s; a focused %d min block reduces overload risk.', $beforeMins, $scDate, $afterMins),
                'supporting_evidence' => array_values(array_filter([
                    sprintf('Existing task on %s currently allocates %d min.', $scDate, $beforeMins),
                    $hasWorkloadBlocker ? 'Step 2 student-reported blocker: Workload / Tiredness.' : null,
                    sprintf('Reduces weekly allocated time by %d min while keeping the task on %s.', $beforeMins - $afterMins, $scDate),
                ])),
                'before_minutes'      => $beforeMins,
                'estimated_minutes'   => $afterMins,
                'is_untimed'          => false,
                'schedule_choice'     => $hasWorkloadBlocker ? 'date' : 'skip',
                'scheduled_date'      => $scDate,
                'selected'            => $hasWorkloadBlocker,
                'lesson_id'           => !empty($scopeCandidate['lesson_id']) ? (int) $scopeCandidate['lesson_id'] : null,
                'completion_criterion'=> (string) ($scopeCandidate['completion_criterion'] ?? 'Complete focused core problems first.'),
            ];
        }

        // 3. Add relevant concept work (`add_concept`):
        //    Grounded in real published & entitled courses/lessons or C/B-rated chapters.
        $conceptCandidate = $this->findRealConceptCandidate($studentId, $step1Evidence, $step2Reflection);
        if ($conceptCandidate !== null) {
            $pid = 'wr_prop_' . $weekKey . '_concept_' . $conceptCandidate['key'];
            $cIsCustom = !empty($conceptCandidate['is_custom']);
            $cChoice = (string) ($conceptCandidate['schedule_choice'] ?? ($cIsCustom ? 'skip' : 'date'));
            $generated[$pid] = [
                'proposal_id'                 => $pid,
                'proposal_type'               => 'add_concept',
                'proposal_type_label'         => self::PROPOSAL_TYPES['add_concept']['label'],
                'is_custom'                   => $cIsCustom,
                'provenance_label'            => (string) ($conceptCandidate['provenance_label'] ?? ($cIsCustom ? 'Student-defined action' : 'Evidence-supported proposal')),
                'target_task_id'              => null,
                'source_date'                 => null,
                'source_in_next_week'         => false,
                'subject'                     => $conceptCandidate['subject'],
                'chapter'                     => $conceptCandidate['chapter'],
                'task_type'                   => 'Theory',
                'title'                       => $conceptCandidate['title'],
                'description'                 => sprintf(
                    'Add %d min (Editable estimate) concept review for %s (%s).',
                    $conceptCandidate['duration_minutes'],
                    $conceptCandidate['title'],
                    $conceptCandidate['subject']
                ),
                'reason'                      => $conceptCandidate['reason'],
                'supporting_evidence'         => $conceptCandidate['supporting_evidence'],
                'before_minutes'              => 0,
                'estimated_minutes'           => $conceptCandidate['duration_minutes'],
                'effort_is_editable_estimate' => true,
                'effort_estimate_label'       => 'Editable estimate',
                'is_untimed'                  => false,
                'schedule_choice'             => $cChoice,
                'scheduled_date'              => $cChoice === 'date' ? $day2 : null,
                'selected'                    => array_key_exists('selected', $conceptCandidate) ? (bool) $conceptCandidate['selected'] : ($cChoice !== 'skip'),
                'lesson_id'                   => $conceptCandidate['lesson_id'],
                'completion_criterion'        => $conceptCandidate['completion_criterion'],
            ];
        }

        // 4. Add independent practice (`add_practice`):
        //    Grounded in checkpoint attempts, practice_gap blocker, or priority chapters.
        $practiceCandidate = $this->findRealPracticeCandidate($studentId, $step1Evidence, $step2Reflection);
        if ($practiceCandidate !== null) {
            $pid = 'wr_prop_' . $weekKey . '_practice_' . $practiceCandidate['key'];
            $pIsCustom = !empty($practiceCandidate['is_custom']);
            $pChoice = (string) ($practiceCandidate['schedule_choice'] ?? ($pIsCustom ? 'skip' : 'date'));
            $pDefaultSelected = array_key_exists('selected', $practiceCandidate)
                ? (bool) $practiceCandidate['selected']
                : (!$pIsCustom && $pChoice !== 'skip' && count($generated) < 3);
            if (!$pDefaultSelected && !isset($practiceCandidate['schedule_choice'])) {
                $pChoice = 'skip';
            }
            $generated[$pid] = [
                'proposal_id'                 => $pid,
                'proposal_type'               => 'add_practice',
                'proposal_type_label'         => self::PROPOSAL_TYPES['add_practice']['label'],
                'is_custom'                   => $pIsCustom,
                'provenance_label'            => (string) ($practiceCandidate['provenance_label'] ?? ($pIsCustom ? 'Student-defined action' : 'Evidence-supported proposal')),
                'target_task_id'              => null,
                'source_date'                 => null,
                'source_in_next_week'         => false,
                'subject'                     => $practiceCandidate['subject'],
                'chapter'                     => $practiceCandidate['chapter'],
                'task_type'                   => 'Practice',
                'title'                       => $practiceCandidate['title'],
                'description'                 => sprintf(
                    'Add %d min (Editable estimate) independent problem-solving block for %s.',
                    $practiceCandidate['duration_minutes'],
                    $practiceCandidate['title']
                ),
                'reason'                      => $practiceCandidate['reason'],
                'supporting_evidence'         => $practiceCandidate['supporting_evidence'],
                'before_minutes'              => 0,
                'estimated_minutes'           => $practiceCandidate['duration_minutes'],
                'effort_is_editable_estimate' => true,
                'effort_estimate_label'       => 'Editable estimate',
                'is_untimed'                  => false,
                'schedule_choice'             => $pChoice,
                'scheduled_date'              => $pChoice === 'date' ? $day3 : null,
                'selected'                    => $pDefaultSelected,
                'lesson_id'                   => $practiceCandidate['lesson_id'],
                'completion_criterion'        => $practiceCandidate['completion_criterion'],
            ];
        }

        // 5. Schedule correction/reassessment (`schedule_correction`):
        //    Grounded in Mock Autopsy unscheduled items or pending spaced reassessments (`wp_cnm_practice_reassessments`).
        $correctionCandidate = $this->findRealCorrectionOrReassessmentCandidate($studentId, $step1Evidence);
        if ($correctionCandidate !== null) {
            $pid = 'wr_prop_' . $weekKey . '_corr_' . $correctionCandidate['key'];
            $generated[$pid] = [
                'proposal_id'                 => $pid,
                'proposal_type'               => 'schedule_correction',
                'proposal_type_label'         => self::PROPOSAL_TYPES['schedule_correction']['label'],
                'is_custom'                   => !empty($correctionCandidate['is_custom']),
                'provenance_label'            => (string) ($correctionCandidate['provenance_label'] ?? 'Evidence-supported proposal'),
                'target_task_id'              => null,
                'source_date'                 => null,
                'source_in_next_week'         => false,
                'subject'                     => $correctionCandidate['subject'],
                'chapter'                     => $correctionCandidate['chapter'],
                'task_type'                   => 'Revision',
                'title'                       => $correctionCandidate['title'],
                'description'                 => sprintf(
                    'Schedule %d min (Editable estimate) correction/reassessment block: %s.',
                    $correctionCandidate['duration_minutes'],
                    $correctionCandidate['title']
                ),
                'reason'                      => $correctionCandidate['reason'],
                'supporting_evidence'         => $correctionCandidate['supporting_evidence'],
                'before_minutes'              => 0,
                'estimated_minutes'           => $correctionCandidate['duration_minutes'],
                'effort_is_editable_estimate' => true,
                'effort_estimate_label'       => 'Editable estimate',
                'is_untimed'                  => false,
                'schedule_choice'             => 'unscheduled',
                'scheduled_date'              => null,
                'selected'                    => false,
                'lesson_id'                   => $correctionCandidate['lesson_id'],
                'completion_criterion'=> $correctionCandidate['completion_criterion'],
            ];
        }

        // 6. Rebalance around changed availability (`rebalance_availability`):
        //    When a day in next week has >= 2 tasks (or > 90m) and another day is lighter, offer a rebalance move.
        $rebalanceCandidate = $this->findRebalanceAvailabilityCandidate($nextWeekTasksByDate, $nextDays);
        if ($rebalanceCandidate !== null) {
            $rbTask = $rebalanceCandidate['task'];
            $rbId = (string) ($rbTask['id'] ?? '');
            $pid = 'wr_prop_' . $weekKey . '_rebal_' . preg_replace('/[^A-Za-z0-9_]/', '', $rbId);
            if (!isset($generated[$pid])) {
                $rbUntimed = !empty($rbTask['is_untimed']) || (int) ($rbTask['duration'] ?? 0) <= 0;
                $rbDur = $rbUntimed ? 0 : max(0, (int) ($rbTask['duration'] ?? 45));
                $generated[$pid] = [
                    'proposal_id'         => $pid,
                    'proposal_type'       => 'rebalance_availability',
                    'proposal_type_label' => self::PROPOSAL_TYPES['rebalance_availability']['label'],
                    'is_custom'           => false,
                    'provenance_label'    => 'Evidence-supported proposal',
                    'target_task_id'      => $rbId,
                    'source_date'         => $rebalanceCandidate['from_date'],
                    'source_in_next_week' => true,
                    'subject'             => (string) ($rbTask['subject'] ?? 'General'),
                    'chapter'             => (string) ($rbTask['chapter'] ?? ''),
                    'task_type'           => (string) ($rbTask['task_type'] ?? 'Revision'),
                    'title'               => (string) ($rbTask['title'] ?? 'Study Task'),
                    'description'         => sprintf(
                        'Rebalance "%s" (%s) from heavier day %s to lighter day %s.',
                        (string) ($rbTask['title'] ?? 'Study Task'),
                        $rbUntimed ? 'Untimed' : ($rbDur . ' min'),
                        $rebalanceCandidate['from_date'],
                        $rebalanceCandidate['to_date']
                    ),
                    'reason'              => $rebalanceCandidate['reason'],
                    'supporting_evidence' => $rebalanceCandidate['supporting_evidence'],
                    'before_minutes'      => $rbDur,
                    'estimated_minutes'   => $rbUntimed ? null : $rbDur,
                    'is_untimed'          => $rbUntimed,
                    'schedule_choice'     => 'skip',
                    'scheduled_date'      => $rebalanceCandidate['to_date'],
                    'selected'            => false,
                    'lesson_id'           => !empty($rbTask['lesson_id']) ? (int) $rbTask['lesson_id'] : null,
                    'completion_criterion'=> (string) ($rbTask['completion_criterion'] ?? ''),
                ];
            }
        }

        // Merge saved student draft overrides (`proposals_draft` on wp_cnm_weekly_reviews)
        $draftList = is_array($reviewRecord['proposals_draft'] ?? null) ? $reviewRecord['proposals_draft'] : [];
        if (!empty($draftList)) {
            foreach ($generated as &$gProp) {
                $gProp['schedule_choice'] = 'skip';
                $gProp['selected'] = false;
            }
            unset($gProp);
        }
        foreach ($draftList as $dItem) {
            if (!is_array($dItem)) {
                continue;
            }
            $pid = trim((string) ($dItem['proposal_id'] ?? ''));
            if ($pid === '') {
                continue;
            }
            $isCustom = !empty($dItem['is_custom']) || (($dItem['proposal_type'] ?? '') === 'custom_action');
            if (isset($generated[$pid])) {
                $base = $generated[$pid];
                if (isset($dItem['title']) && trim((string) $dItem['title']) !== '') {
                    $base['title'] = mb_substr(trim(sanitize_text_field((string) $dItem['title'])), 0, 180);
                }
                if (isset($dItem['subject']) && trim((string) $dItem['subject']) !== '') {
                    $base['subject'] = mb_substr(trim(sanitize_text_field((string) $dItem['subject'])), 0, 60);
                }
                if (array_key_exists('is_untimed', $dItem)) {
                    $base['is_untimed'] = !empty($dItem['is_untimed']);
                }
                if ($base['is_untimed']) {
                    $base['estimated_minutes'] = null;
                } elseif (isset($dItem['estimated_minutes']) && is_numeric($dItem['estimated_minutes'])) {
                    $base['estimated_minutes'] = max(5, min(480, (int) $dItem['estimated_minutes']));
                }
                if (isset($dItem['schedule_choice']) && in_array($dItem['schedule_choice'], ['date', 'unscheduled', 'skip'], true)) {
                    $base['schedule_choice'] = (string) $dItem['schedule_choice'];
                }
                if ($base['schedule_choice'] === 'date') {
                    $candDate = trim((string) ($dItem['scheduled_date'] ?? ($base['scheduled_date'] ?? $day1)));
                    if ($candDate >= $nextMondayStr && $candDate <= $nextSundayStr) {
                        $base['scheduled_date'] = $candDate;
                    } else {
                        $base['scheduled_date'] = $day1;
                    }
                    $base['selected'] = true;
                } elseif ($base['schedule_choice'] === 'unscheduled') {
                    $base['scheduled_date'] = null;
                    $base['selected'] = true;
                } else {
                    $base['schedule_choice'] = 'skip';
                    $base['selected'] = false;
                }
                $generated[$pid] = $base;
            } else {
                $dType = strtolower(trim((string) ($dItem['proposal_type'] ?? 'custom_action')));
                if (!isset(self::PROPOSAL_TYPES[$dType])) {
                    $dType = 'custom_action';
                }
                $cUntimed = !empty($dItem['is_untimed']);
                $cDur = $cUntimed ? null : max(5, min(480, (int) ($dItem['estimated_minutes'] ?? 30)));
                $cChoice = in_array($dItem['schedule_choice'] ?? 'date', ['date', 'unscheduled', 'skip'], true)
                    ? (string) $dItem['schedule_choice']
                    : 'date';
                $cDate = null;
                if ($cChoice === 'date') {
                    $candDate = trim((string) ($dItem['scheduled_date'] ?? $day1));
                    $cDate = ($candDate >= $nextMondayStr && $candDate <= $nextSundayStr) ? $candDate : $day1;
                }
                $cTitle = mb_substr(trim(sanitize_text_field((string) ($dItem['title'] ?? 'Custom study block'))), 0, 180);
                if ($cTitle === '') {
                    continue;
                }
                $cSubj = mb_substr(trim(sanitize_text_field((string) ($dItem['subject'] ?? 'General'))), 0, 60) ?: 'General';
                $targetTid = !empty($dItem['target_task_id']) ? trim((string) $dItem['target_task_id']) : null;
                $generated[$pid] = [
                    'proposal_id'         => $pid,
                    'proposal_type'       => $dType,
                    'proposal_type_label' => self::PROPOSAL_TYPES[$dType]['label'] ?? 'Student-defined action',
                    'is_custom'           => $isCustom,
                    'provenance_label'    => $isCustom ? 'Student-defined action' : 'Evidence-supported proposal',
                    'target_task_id'      => $targetTid,
                    'source_date'         => !empty($dItem['source_date']) ? (string) $dItem['source_date'] : null,
                    'source_in_next_week' => !empty($dItem['source_in_next_week']),
                    'subject'             => $cSubj,
                    'chapter'             => $isCustom ? 'Student-defined action' : $cTitle,
                    'task_type'           => 'Practice',
                    'title'               => $cTitle,
                    'description'         => sprintf(
                        '%s "%s" (%s).',
                        $targetTid !== null ? 'Update existing task' : 'Add task',
                        $cTitle,
                        $cUntimed ? 'Untimed' : ($cDur . ' min')
                    ),
                    'reason'              => mb_substr(trim(sanitize_textarea_field((string) ($dItem['reason'] ?? 'Added during Weekly Review.'))), 0, 300),
                    'supporting_evidence' => [
                        $isCustom
                            ? 'Student-defined action: estimate and objective entered directly by you.'
                            : 'Configured during Weekly Review.',
                    ],
                    'before_minutes'      => (int) ($dItem['before_minutes'] ?? 0),
                    'estimated_minutes'   => $cDur,
                    'is_untimed'          => $cUntimed,
                    'schedule_choice'     => $cChoice,
                    'scheduled_date'      => $cDate,
                    'selected'            => ($cChoice !== 'skip'),
                    'lesson_id'           => !empty($dItem['lesson_id']) ? (int) $dItem['lesson_id'] : null,
                    'completion_criterion'=> mb_substr(trim(sanitize_textarea_field((string) ($dItem['completion_criterion'] ?? 'Complete study action.'))), 0, 300),
                ];
            }
        }

        // Synchronize against applied_adjustments, any active in-progress operation's applied_by_proposal,
        // and live power_planner tasks so already-applied proposals show their existing task link and are never re-applied as duplicates
        $appliedByProposalId = [];
        foreach (($reviewRecord['applied_adjustments'] ?? []) as $appAdj) {
            if (is_array($appAdj) && !empty($appAdj['proposal_id'])) {
                $appliedByProposalId[(string) $appAdj['proposal_id']] = $appAdj;
            }
        }
        $inProgOpForProposals = $this->findInProgressApplyOperation($reviewRecord);
        if ($inProgOpForProposals !== null) {
            foreach (($inProgOpForProposals['entry']['progress']['applied_by_proposal'] ?? []) as $pKey => $appAdj) {
                if (is_array($appAdj)) {
                    $appliedByProposalId[(string) ($appAdj['proposal_id'] ?? $pKey)] = $appAdj;
                }
            }
        }

        if (!empty($draftList)) {
            $draftPids = [];
            $draftNonCustomTypes = [];
            foreach ($draftList as $dItem) {
                if (is_array($dItem) && !empty($dItem['proposal_id'])) {
                    $dPid = (string) $dItem['proposal_id'];
                    $draftPids[$dPid] = true;
                    $dType = (string) ($dItem['proposal_type'] ?? '');
                    if ($dType !== '' && $dType !== 'custom_action' && empty($dItem['is_custom'])) {
                        $draftNonCustomTypes[$dType] = true;
                    }
                }
            }
            $orderedGenerated = [];
            foreach ($draftList as $dItem) {
                if (is_array($dItem) && !empty($dItem['proposal_id'])) {
                    $dPid = (string) $dItem['proposal_id'];
                    if (isset($generated[$dPid])) {
                        $orderedGenerated[$dPid] = $generated[$dPid];
                    }
                }
            }
            foreach ($generated as $gPid => $gProp) {
                if (isset($orderedGenerated[$gPid])) {
                    continue;
                }
                $gType = (string) ($gProp['proposal_type'] ?? '');
                if (isset($draftNonCustomTypes[$gType]) && !isset($appliedByProposalId[$gPid])) {
                    continue;
                }
                $orderedGenerated[$gPid] = $gProp;
            }
            $generated = $orderedGenerated;
        }

        $liveTaskLookup = $this->buildLivePlannerTaskLookup($rawPlannerData);
        $studentToday = (string) $weekBounds['student_today'];
        $finalProposals = [];

        foreach ($generated as $pid => $prop) {
            $matchedTask = null;
            if (isset($appliedByProposalId[$pid])) {
                $appTaskId = (string) ($appliedByProposalId[$pid]['task_id'] ?? '');
                if ($appTaskId !== '' && isset($liveTaskLookup['by_id'][$appTaskId])) {
                    $matchedTask = $liveTaskLookup['by_id'][$appTaskId];
                }
            }
            if ($matchedTask === null && isset($liveTaskLookup['by_proposal_id'][$pid])) {
                $matchedTask = $liveTaskLookup['by_proposal_id'][$pid];
            }

            if ($matchedTask !== null) {
                $prop['already_applied'] = true;
                $prop['status'] = 'applied';
                $prop['selected'] = false;
                $prop['applied_task_id'] = (string) $matchedTask['id'];
                $prop['applied_scheduled_date'] = $matchedTask['scheduled_date'];
                $prop['applied_is_unscheduled'] = !empty($matchedTask['is_unscheduled']);
                $prop['applied_task_url'] = $this->buildExistingTaskDestinationUrl(
                    (string) $matchedTask['id'],
                    $matchedTask['scheduled_date'],
                    !empty($matchedTask['is_unscheduled']),
                    $studentToday,
                    $nextWeekKey
                );
                $prop['applied_task_link_label'] = ($matchedTask['scheduled_date'] === $studentToday)
                    ? 'View task in Daily Missions'
                    : 'View task in Weekly Planner';
                $prop['applied_task_link'] = [
                    'task_id'            => (string) $matchedTask['id'],
                    'weekly_planner_url' => add_query_arg(['week_key' => $nextWeekKey, 'highlight_task' => (string) $matchedTask['id']], site_url('/dashboard/refocus/weekly-planner')),
                    'daily_missions_url' => ($matchedTask['scheduled_date'] === $studentToday)
                        ? add_query_arg('highlight_task', (string) $matchedTask['id'], site_url('/dashboard/refocus/daily-missions'))
                        : null,
                ];
            } else {
                $prop['already_applied'] = false;
                $prop['applied_task_id'] = null;
                $prop['applied_task_url'] = null;
                $prop['applied_task_link_label'] = null;
                $prop['applied_task_link'] = null;
                $prop['selected'] = ($prop['schedule_choice'] !== 'skip');
                $prop['status'] = $prop['selected'] ? 'selected' : 'skipped';
            }

            $isFixedEffortEstimate = in_array((string) ($prop['proposal_type'] ?? ''), ['add_concept', 'add_practice', 'schedule_correction', 'custom_action', 'reduce_scope'], true)
                || !empty($prop['effort_is_editable_estimate'])
                || !empty($prop['is_custom']);
            $prop['effort_is_editable_estimate'] = $isFixedEffortEstimate;
            $prop['effort_estimate_label'] = !empty($prop['is_untimed'])
                ? 'Untimed'
                : ($isFixedEffortEstimate ? 'Editable estimate' : 'Saved task duration');
            $prop['effort_label'] = !empty($prop['is_untimed'])
                ? 'Untimed'
                : ($isFixedEffortEstimate
                    ? (((int) ($prop['estimated_minutes'] ?? 0)) . ' min (Editable estimate)')
                    : (((int) ($prop['estimated_minutes'] ?? 0)) . ' min'));
            $prop['impact_summary'] = $this->computeProposalImpactLine($prop, $nextMondayStr, $nextSundayStr);

            // Normalized UI aliases for refocus-weekly-review.js
            $prop['duration_minutes'] = !empty($prop['is_untimed']) ? 0 : (int) ($prop['estimated_minutes'] ?? 0);
            $prop['original_duration_minutes'] = (int) ($prop['before_minutes'] ?? $prop['duration_minutes']);
            $prop['target_date'] = $prop['scheduled_date'] ?? null;
            $prop['what_changes'] = (string) ($prop['description'] ?? '');
            $prop['why'] = (string) ($prop['reason'] ?? '');
            $prop['is_student_defined'] = !empty($prop['is_custom']);
            $prop['is_student_defined_estimate'] = !empty($prop['is_custom']) || $isFixedEffortEstimate;
            $prop['impact_on_existing_work'] = $prop['impact_summary'];
            if (is_array($prop['supporting_evidence'] ?? null) && isset($prop['supporting_evidence'][0])) {
                $prop['supporting_evidence_items'] = $prop['supporting_evidence'];
                $prop['supporting_evidence'] = array_merge($prop['supporting_evidence'], [
                    'summary' => implode(' ', array_filter($prop['supporting_evidence'], 'is_string')),
                ]);
            }

            $finalProposals[] = $prop;
        }

        return $finalProposals;
    }

    /**
     * Compute human-readable impact summary for a single proposal card, keeping time arithmetic exact.
     *
     * @param array<string, mixed> $prop
     */
    protected function computeProposalImpactLine(array $prop, string $nextMondayStr, string $nextSundayStr): string
    {
        if (!empty($prop['already_applied'])) {
            return 'Already applied to your saved study plan.';
        }
        $choice = (string) ($prop['schedule_choice'] ?? 'skip');
        if ($choice === 'skip') {
            return 'Skipped — no change to next week\'s plan.';
        }

        $type = (string) ($prop['proposal_type'] ?? '');
        $isUntimed = !empty($prop['is_untimed']);
        $estMins = $isUntimed ? 0 : max(0, (int) ($prop['estimated_minutes'] ?? 0));
        $beforeMins = max(0, (int) ($prop['before_minutes'] ?? 0));
        $dateStr = (string) ($prop['scheduled_date'] ?? '');

        if (in_array($type, ['move_task', 'rebalance_availability'], true)) {
            $inNextWeek = !empty($prop['source_in_next_week']);
            if ($choice === 'date') {
                if ($inNextWeek) {
                    return sprintf(
                        'Moves existing %s task from %s to %s (+0 min net weekly allocated time).',
                        $isUntimed ? 'untimed' : ($estMins . ' min'),
                        (string) ($prop['source_date'] ?? 'next week'),
                        $dateStr
                    );
                }
                return sprintf(
                    'Moves existing task into %s (%s weekly allocated time).',
                    $dateStr,
                    $isUntimed ? '+0 min (untimed)' : ('+' . $estMins . ' min')
                );
            }
            // choice === 'unscheduled'
            if ($inNextWeek) {
                return sprintf(
                    'Moves task from %s to unscheduled queue (-%d min allocated time, +%d min unscheduled work).',
                    (string) ($prop['source_date'] ?? 'next week'),
                    $beforeMins,
                    $estMins
                );
            }
            return sprintf(
                'Moves task to unscheduled queue (+0 min allocated time, +%s unscheduled work).',
                $isUntimed ? '1 untimed task' : ($estMins . ' min')
            );
        }

        if ($type === 'reduce_scope') {
            $delta = $estMins - $beforeMins;
            if ($choice === 'date') {
                return sprintf(
                    'Updates existing task on %s from %d min to %d min (%s%d min weekly allocated time).',
                    $dateStr,
                    $beforeMins,
                    $estMins,
                    $delta >= 0 ? '+' : '',
                    $delta
                );
            }
            return sprintf(
                'Moves reduced task (%d min) to unscheduled queue (-%d min allocated time, +%d min unscheduled work).',
                $estMins,
                $beforeMins,
                $estMins
            );
        }

        // New task proposals (`add_concept`, `add_practice`, `schedule_correction`, `custom_action`)
        if ($choice === 'unscheduled') {
            return sprintf(
                'Adds 1 new task to unscheduled work (%s) · +0 min weekly allocated time.',
                $isUntimed ? 'Untimed' : ('+' . $estMins . ' min unscheduled')
            );
        }

        return sprintf(
            'Adds 1 new task on %s (%s weekly allocated time).',
            $dateStr,
            $isUntimed ? '+0 min (untimed)' : ('+' . $estMins . ' min')
        );
    }

    /**
     * Build the exact pre-application Confirmation Comparison (`plan_comparison`) for Step 3:
     * - Exact before/after task details for modified existing tasks
     * - New tasks listed separately
     * - Time allocated before/after (moving 45m within target week adds 0m; adding 20m unscheduled adds 0m allocated)
     * - Unscheduled work before/after
     * - Known availability or "Availability not set."
     *
     * @param array<string, mixed>              $weekBounds
     * @param array<int, array<string, mixed>>  $proposals
     * @param array<string, mixed>              $rawPlannerData
     * @return array<string, mixed>
     */
    public function buildPlanComparison(
        int $studentId,
        array $weekBounds,
        array $proposals,
        array $rawPlannerData,
        int $plannerRevision
    ): array {
        $nextWeekKey = (string) $weekBounds['next_week_key'];
        $nextMondayStr = (string) $weekBounds['next_monday_date'];
        $nextSundayStr = (string) $weekBounds['next_sunday_date'];
        $nextDays = $weekBounds['next_week_days'];

        $plannerDays = is_array($rawPlannerData['planner'] ?? null) ? $rawPlannerData['planner'] : [];
        $seenScheduledIds = [];
        $allocatedMinutesBefore = 0;
        $scheduledTasksCountBefore = 0;
        $untimedScheduledCountBefore = 0;
        $existingTasksById = [];

        foreach ($nextDays as $nd) {
            $dStr = (string) $nd['date'];
            foreach (($plannerDays[$dStr]['blocks'] ?? []) as $blk) {
                if (!is_array($blk) || strcasecmp((string) ($blk['status'] ?? ''), 'Cancelled') === 0) {
                    continue;
                }
                $tid = trim((string) ($blk['id'] ?? ''));
                if ($tid === '' || isset($seenScheduledIds[$tid])) {
                    continue;
                }
                $seenScheduledIds[$tid] = true;
                $isUntimed = !empty($blk['is_untimed'])
                    || (!isset($blk['duration']) && !isset($blk['estimated_minutes']))
                    || ((int) ($blk['duration'] ?? ($blk['estimated_minutes'] ?? 0)) <= 0 && empty($blk['duration']));
                $dur = $isUntimed ? 0 : max(0, (int) ($blk['duration'] ?? ($blk['estimated_minutes'] ?? 0)));

                $scheduledTasksCountBefore++;
                if ($isUntimed || $dur <= 0) {
                    $untimedScheduledCountBefore++;
                } else {
                    $allocatedMinutesBefore += $dur;
                }

                $existingTasksById[$tid] = [
                    'task_id'          => $tid,
                    'title'            => (string) ($blk['title'] ?? 'Study Task'),
                    'subject'          => (string) ($blk['subject'] ?? 'General'),
                    'scheduled_date'   => $dStr,
                    'in_target_week'   => true,
                    'is_unscheduled'   => false,
                    'duration_minutes' => $dur,
                    'is_untimed'       => ($isUntimed || $dur <= 0),
                ];
            }
        }

        // Also index tasks outside next week so a move from the reviewed week has accurate before details
        foreach ($plannerDays as $anyDateStr => $dayObj) {
            if ($anyDateStr >= $nextMondayStr && $anyDateStr <= $nextSundayStr) {
                continue;
            }
            foreach (($dayObj['blocks'] ?? []) as $blk) {
                if (!is_array($blk) || strcasecmp((string) ($blk['status'] ?? ''), 'Cancelled') === 0) {
                    continue;
                }
                $tid = trim((string) ($blk['id'] ?? ''));
                if ($tid === '' || isset($existingTasksById[$tid])) {
                    continue;
                }
                $isUntimed = !empty($blk['is_untimed']) || (int) ($blk['duration'] ?? 0) <= 0;
                $dur = $isUntimed ? 0 : max(0, (int) ($blk['duration'] ?? 0));
                $existingTasksById[$tid] = [
                    'task_id'          => $tid,
                    'title'            => (string) ($blk['title'] ?? 'Study Task'),
                    'subject'          => (string) ($blk['subject'] ?? 'General'),
                    'scheduled_date'   => (string) $anyDateStr,
                    'in_target_week'   => false,
                    'is_unscheduled'   => false,
                    'duration_minutes' => $dur,
                    'is_untimed'       => $isUntimed,
                ];
            }
        }

        $unscheduledCountBefore = 0;
        $unscheduledMinutesBefore = 0;
        $unscheduledUntimedCountBefore = 0;
        foreach ($this->extractUnscheduledTasks($rawPlannerData) as $ut) {
            if (!is_array($ut) || strcasecmp((string) ($ut['status'] ?? ''), 'Cancelled') === 0) {
                continue;
            }
            if (!empty($ut['is_completed']) || strcasecmp((string) ($ut['status'] ?? ''), 'Completed') === 0) {
                continue;
            }
            $unscheduledCountBefore++;
            $utUntimed = !empty($ut['is_untimed']) || (int) ($ut['duration'] ?? 0) <= 0;
            $utDur = $utUntimed ? 0 : max(0, (int) ($ut['duration'] ?? 0));
            if ($utUntimed) {
                $unscheduledUntimedCountBefore++;
            } else {
                $unscheduledMinutesBefore += $utDur;
            }
        }

        $allocatedMinutesAfter = $allocatedMinutesBefore;
        $scheduledTasksCountAfter = $scheduledTasksCountBefore;
        $unscheduledCountAfter = $unscheduledCountBefore;
        $unscheduledMinutesAfter = $unscheduledMinutesBefore;

        $beforeAfterPairs = [];
        $newTasksList = [];
        $selectedCount = 0;

        foreach ($proposals as $prop) {
            if (!is_array($prop) || !empty($prop['already_applied'])) {
                continue;
            }
            $choice = (string) ($prop['schedule_choice'] ?? 'skip');
            if ($choice === 'skip' || empty($prop['selected'])) {
                continue;
            }

            $selectedCount++;
            $type = (string) ($prop['proposal_type'] ?? '');
            $isUntimed = !empty($prop['is_untimed']);
            $afterMins = $isUntimed ? 0 : max(0, (int) ($prop['estimated_minutes'] ?? 0));
            $targetDate = ($choice === 'date') ? (string) ($prop['scheduled_date'] ?? $nextMondayStr) : null;
            $targetTaskId = !empty($prop['target_task_id']) ? (string) $prop['target_task_id'] : null;

            if ($targetTaskId !== null && isset($existingTasksById[$targetTaskId])
                && in_array($type, ['move_task', 'reduce_scope', 'rebalance_availability'], true)
            ) {
                $beforeInfo = $existingTasksById[$targetTaskId];
                $beforeMins = (int) $beforeInfo['duration_minutes'];
                $wasInTargetWeek = !empty($beforeInfo['in_target_week']);

                if ($wasInTargetWeek) {
                    if ($choice === 'date') {
                        // Moving or reducing scope within target week:
                        // Moving 45m within target week: -45 + 45 = 0 net allocated delta!
                        // Reducing 60m -> 40m within target week: -60 + 40 = -20 net allocated delta!
                        $allocatedMinutesAfter = $allocatedMinutesAfter - $beforeMins + $afterMins;
                    } else {
                        // Moved from a scheduled date in target week to unscheduled queue:
                        $allocatedMinutesAfter = max(0, $allocatedMinutesAfter - $beforeMins);
                        $scheduledTasksCountAfter = max(0, $scheduledTasksCountAfter - 1);
                        $unscheduledCountAfter += 1;
                        $unscheduledMinutesAfter += $afterMins;
                    }
                } else {
                    // Task was in an earlier week (not in target week's before total):
                    if ($choice === 'date') {
                        $allocatedMinutesAfter += $afterMins;
                        $scheduledTasksCountAfter += 1;
                    } else {
                        $unscheduledCountAfter += 1;
                        $unscheduledMinutesAfter += $afterMins;
                    }
                }

                $beforeAfterPairs[] = [
                    'proposal_id'   => (string) $prop['proposal_id'],
                    'proposal_type' => $type,
                    'task_id'       => $targetTaskId,
                    'before'        => [
                        'title'            => $beforeInfo['title'],
                        'subject'          => $beforeInfo['subject'],
                        'scheduled_date'   => $beforeInfo['scheduled_date'],
                        'schedule_label'   => $beforeInfo['scheduled_date'],
                        'duration_minutes' => $beforeMins,
                        'duration_label'   => $beforeInfo['is_untimed'] ? 'Untimed' : ($beforeMins . ' min'),
                    ],
                    'after'         => [
                        'title'            => (string) $prop['title'],
                        'subject'          => (string) $prop['subject'],
                        'scheduled_date'   => $targetDate,
                        'is_unscheduled'   => ($choice === 'unscheduled'),
                        'schedule_label'   => ($choice === 'unscheduled') ? 'Unscheduled' : (string) $targetDate,
                        'duration_minutes' => $afterMins,
                        'duration_label'   => $isUntimed ? 'Untimed' : ($afterMins . ' min'),
                    ],
                ];
            } else {
                // New task creation (`add_concept`, `add_practice`, `schedule_correction`, `custom_action`)
                if ($choice === 'date') {
                    $allocatedMinutesAfter += $afterMins;
                    $scheduledTasksCountAfter += 1;
                } else {
                    // Unscheduled new task: changes unscheduled work, NOT time allocated!
                    $unscheduledCountAfter += 1;
                    $unscheduledMinutesAfter += $afterMins;
                }

                $newTasksList[] = [
                    'proposal_id'      => (string) $prop['proposal_id'],
                    'proposal_type'    => $type,
                    'title'            => (string) $prop['title'],
                    'subject'          => (string) $prop['subject'],
                    'scheduled_date'   => $targetDate,
                    'is_unscheduled'   => ($choice === 'unscheduled'),
                    'schedule_label'   => ($choice === 'unscheduled') ? 'Unscheduled' : (string) $targetDate,
                    'duration_minutes' => $afterMins,
                    'is_untimed'       => $isUntimed,
                    'duration_label'   => $isUntimed ? 'Untimed' : ($afterMins . ' min'),
                    'provenance_label' => (string) ($prop['provenance_label'] ?? 'Evidence-supported proposal'),
                ];
            }
        }

        // Evaluate known availability for target week (never inventing 28.5h!)
        $availabilityInfo = $this->evaluateTargetWeekAvailability($rawPlannerData, $nextMondayStr, $nextSundayStr);
        $availMins = $availabilityInfo['available_minutes'];
        $availIsSet = !empty($availabilityInfo['is_set']);

        $allocatedDelta = $allocatedMinutesAfter - $allocatedMinutesBefore;
        $unscheduledMinutesDelta = $unscheduledMinutesAfter - $unscheduledMinutesBefore;
        $unscheduledCountDelta = $unscheduledCountAfter - $unscheduledCountBefore;

        return [
            'target_week_key'             => $nextWeekKey,
            'planner_revision'            => $plannerRevision,
            'selected_changes_count'      => $selectedCount,
            'modified_existing_tasks'     => $beforeAfterPairs,
            'new_tasks'                   => $newTasksList,
            'allocated_minutes_before'    => $allocatedMinutesBefore,
            'allocated_before_label'      => $this->formatMinutesLabel($allocatedMinutesBefore),
            'allocated_minutes_after'     => $allocatedMinutesAfter,
            'allocated_after_label'       => $this->formatMinutesLabel($allocatedMinutesAfter),
            'allocated_minutes_delta'     => $allocatedDelta,
            'allocated_delta_label'       => ($allocatedDelta >= 0 ? '+' : '-') . $this->formatMinutesLabel(abs($allocatedDelta)),
            'scheduled_tasks_before'      => $scheduledTasksCountBefore,
            'scheduled_tasks_after'       => $scheduledTasksCountAfter,
            'unscheduled_count_before'    => $unscheduledCountBefore,
            'unscheduled_count_after'     => $unscheduledCountAfter,
            'unscheduled_count_delta'     => $unscheduledCountDelta,
            'unscheduled_minutes_before'  => $unscheduledMinutesBefore,
            'unscheduled_before_label'    => sprintf('%d %s (%s)', $unscheduledCountBefore, $unscheduledCountBefore === 1 ? 'task' : 'tasks', $this->formatMinutesLabel($unscheduledMinutesBefore)),
            'unscheduled_minutes_after'   => $unscheduledMinutesAfter,
            'unscheduled_after_label'     => sprintf('%d %s (%s)', $unscheduledCountAfter, $unscheduledCountAfter === 1 ? 'task' : 'tasks', $this->formatMinutesLabel($unscheduledMinutesAfter)),
            'unscheduled_minutes_delta'   => $unscheduledMinutesDelta,
            'availability'                => [
                'is_set'            => $availIsSet,
                'available_minutes' => $availMins,
                'label'             => $availIsSet
                    ? ($this->formatMinutesLabel((int) $availMins) . ' available')
                    : 'Availability not set.',
                'is_overloaded_after' => ($availIsSet && $availMins !== null && $allocatedMinutesAfter > $availMins),
                'excess_minutes_after'=> ($availIsSet && $availMins !== null && $allocatedMinutesAfter > $availMins)
                    ? ($allocatedMinutesAfter - (int) $availMins)
                    : 0,
            ],
        ];
    }

    /**
     * Evaluate known weekly availability for the target week without inventing any fallback capacity.
     *
     * @param array<string, mixed> $rawPlannerData
     * @return array{is_set:bool,available_minutes:?int}
     */
    protected function evaluateTargetWeekAvailability(array $rawPlannerData, string $mondayStr, string $sundayStr): array
    {
        $assumptions = is_array($rawPlannerData['assumptions'] ?? null) ? $rawPlannerData['assumptions'] : [];
        if (array_key_exists('weekly_availability_minutes', $assumptions)
            && $assumptions['weekly_availability_minutes'] !== null
            && $assumptions['weekly_availability_minutes'] !== ''
            && is_numeric($assumptions['weekly_availability_minutes'])
        ) {
            return [
                'is_set'            => true,
                'available_minutes' => max(0, (int) round((float) $assumptions['weekly_availability_minutes'])),
            ];
        }
        if (array_key_exists('weekly_availability_hours', $assumptions)
            && $assumptions['weekly_availability_hours'] !== null
            && $assumptions['weekly_availability_hours'] !== ''
            && is_numeric($assumptions['weekly_availability_hours'])
        ) {
            return [
                'is_set'            => true,
                'available_minutes' => max(0, (int) round(((float) $assumptions['weekly_availability_hours']) * 60)),
            ];
        }
        if (!empty($rawPlannerData['availability_entries']) && is_array($rawPlannerData['availability_entries'])) {
            $totalMins = 0;
            $hasValid = false;
            foreach ($rawPlannerData['availability_entries'] as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                if (isset($entry['minutes']) && is_numeric($entry['minutes'])) {
                    $totalMins += max(0, (int) $entry['minutes']);
                    $hasValid = true;
                }
            }
            if ($hasValid) {
                return [
                    'is_set'            => true,
                    'available_minutes' => $totalMins,
                ];
            }
        }

        return [
            'is_set'            => false,
            'available_minutes' => null,
        ];
    }

    /**
     * Normalize an academic subject string from source metadata without ever defaulting to Physics.
     */
    protected function normalizeAcademicSubject(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $clean = trim($raw);
        if ($clean === '') {
            return null;
        }
        $lower = strtolower($clean);
        if (in_array($lower, ['general', 'none', 'unknown', 'unmapped', 'n/a', 'na'], true)) {
            return null;
        }
        if (str_contains($lower, 'chem')) {
            return 'Chemistry';
        }
        if (str_contains($lower, 'math')) {
            return 'Mathematics';
        }
        if (str_contains($lower, 'phys')) {
            return 'Physics';
        }
        if (str_contains($lower, 'bio') || str_contains($lower, 'botan') || str_contains($lower, 'zoolog')) {
            return 'Biology';
        }
        return ucwords($clean);
    }

    /**
     * Derive an academic subject from course/lesson/chapter titles when explicit subject metadata is absent,
     * returning null when no justified academic subject mapping exists (never defaulting to Physics).
     */
    protected function deriveSubjectFromText(string ...$texts): ?string
    {
        foreach ($texts as $txt) {
            $lower = strtolower(trim($txt));
            if ($lower === '') {
                continue;
            }
            if (preg_match('/\b(chemistry|organic|inorganic|stoichiometr|mole\s+concept|equilibrium|electrochem|thermochem|chemical|atomic\s+structure|periodic|coordination|aldehyd|ketone|amine|haloalkane|polymer|biomolecule|redox|ionic|p-block|d-block|s-block|solutions|kinetics)\b/i', $lower)) {
                return 'Chemistry';
            }
            if (preg_match('/\b(mathematics|maths|math|calculus|algebra|trigonometr|coordinate\s+geometr|parabola|ellipse|hyperbola|conic|integral|integration|differential|derivative|probability|permutation|combination|binomial|matrix|matrices|determinant|vector|complex\s+number|quadratic|sequence|series|straight\s+line|circle|limits|continuity)\b/i', $lower)) {
                return 'Mathematics';
            }
            if (preg_match('/\b(physics|kinematics|rotational|electrostatics|magnetism|optics|gravitation|thermodynamics|waves|oscillations|shm|current\s+electricity|capacitor|inductance|alternating\s+current|modern\s+physics|semiconductor|nuclear|photoelectric|mechanics|fluid|friction|work\s+power|newton|torque|coulomb|gauss)\b/i', $lower)) {
                return 'Physics';
            }
            if (preg_match('/\b(biology|botany|zoology|genetics|ecology|cell\s+biology|photosynthesis|respiration|physiology|reproduction|evolution|biotechnology)\b/i', $lower)) {
                return 'Biology';
            }
        }
        return null;
    }

    /**
     * Verify that a lesson is published, belongs to a published course, is entitled for `$studentId`,
     * and has a justified academic/syllabus mapping.
     *
     * @return array{lesson_id:int,lesson_title:string,course_title:string,subject:string,chapter:string,topic_id:?int,sub_topic_id:?int}|null
     */
    protected function resolveEntitledPublishedLesson(int $studentId, int $lessonId, int $checkpointId = 0): ?array
    {
        $lessonsTable = $this->wpdb->prefix . 'cnm_course_lessons';
        $coursesTable = $this->wpdb->prefix . 'cnm_courses';
        $checkpointsTable = $this->wpdb->prefix . 'cnm_checkpoints';

        if ($lessonId <= 0 && $checkpointId > 0
            && $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $checkpointsTable)) === $checkpointsTable
        ) {
            $cpLessonId = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT lesson_id FROM {$checkpointsTable} WHERE id = %d LIMIT 1",
                $checkpointId
            ));
            if ($cpLessonId > 0) {
                $lessonId = $cpLessonId;
            }
        }

        if ($lessonId <= 0) {
            return null;
        }

        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $lessonsTable)) !== $lessonsTable
            || $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $coursesTable)) !== $coursesTable
        ) {
            return null;
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT l.id AS lesson_id, l.course_id, l.title AS lesson_title, l.status AS lesson_status,
                    c.title AS course_title, c.status AS course_status, c.product_code
             FROM {$lessonsTable} l
             INNER JOIN {$coursesTable} c ON c.id = l.course_id
             WHERE l.id = %d
             LIMIT 1",
            $lessonId
        ), ARRAY_A);

        if (!is_array($row) || empty($row['lesson_id'])) {
            return null;
        }

        // 1. Verify both lesson and course publication status
        if (strtolower(trim((string) ($row['lesson_status'] ?? ''))) !== 'published'
            || strtolower(trim((string) ($row['course_status'] ?? ''))) !== 'published'
        ) {
            return null;
        }

        // 2. Verify student entitlement for the course product_code
        $productCode = trim((string) ($row['product_code'] ?? ''));
        if ($productCode !== '' && !$this->entitlementRepo->hasAccess($studentId, $productCode)) {
            return null;
        }
        if ($this->courseRepo->getLessonForStudent($lessonId, $studentId) === null) {
            return null;
        }

        // 3. Resolve academic mapping from lesson metadata, syllabus taxonomy, and course/lesson records
        $meta = $this->courseRepo->getLessonMeta($lessonId);
        if (!empty($meta['unmapped']) || !empty($meta['missing_mapping'])) {
            return null;
        }

        $courseTitle = trim((string) ($row['course_title'] ?? ''));
        $lessonTitle = trim((string) ($row['lesson_title'] ?? ''));

        $subject = $this->normalizeAcademicSubject(isset($meta['subject']) ? (string) $meta['subject'] : null);
        $chapter = trim((string) ($meta['chapter'] ?? ($meta['topic_title'] ?? ($meta['chapter_title'] ?? ''))));

        $metaSubTopicId = !empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : null;
        $metaTopicId = !empty($meta['topic_id']) ? (int) $meta['topic_id'] : null;
        $metaSubjectId = !empty($meta['subject_id']) ? (int) $meta['subject_id'] : null;
        $taxonomy = $this->courseRepo->resolveAcademicTaxonomy($metaSubTopicId, $metaTopicId, $metaSubjectId);
        $topicId = !empty($taxonomy['topic_id']) ? (int) $taxonomy['topic_id'] : $metaTopicId;
        $subTopicId = !empty($taxonomy['sub_topic_id']) ? (int) $taxonomy['sub_topic_id'] : $metaSubTopicId;

        if ($subject === null && !empty($taxonomy['subject_name'])) {
            $subject = $this->normalizeAcademicSubject((string) $taxonomy['subject_name']);
        }
        if ($chapter === '' && !empty($taxonomy['topic_name'])) {
            $chapter = trim((string) $taxonomy['topic_name']);
        }

        if (($subject === null || $chapter === '') && $topicId !== null && $topicId > 0) {
            $topicsTable = $this->wpdb->prefix . 'cnm_syllabus_topics';
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $topicsTable)) === $topicsTable) {
                $tRow = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT title, subject FROM {$topicsTable} WHERE id = %d LIMIT 1",
                    $topicId
                ), ARRAY_A);
                if (is_array($tRow)) {
                    if ($subject === null && !empty($tRow['subject'])) {
                        $subject = $this->normalizeAcademicSubject((string) $tRow['subject']);
                    }
                    if ($chapter === '' && !empty($tRow['title'])) {
                        $chapter = trim((string) $tRow['title']);
                    }
                }
            }
        }

        if ($subject === null) {
            $subject = $this->deriveSubjectFromText($chapter, $lessonTitle, $courseTitle);
        }

        // Require a justified academic subject mapping (never fall back to hardcoded Physics)
        if ($subject === null) {
            return null;
        }

        if ($chapter === '') {
            $chapter = $lessonTitle !== '' ? $lessonTitle : $courseTitle;
        }
        if ($chapter === '') {
            return null;
        }

        return [
            'lesson_id'    => (int) $row['lesson_id'],
            'lesson_title' => $lessonTitle !== '' ? $lessonTitle : $chapter,
            'course_title' => $courseTitle,
            'subject'      => $subject,
            'chapter'      => $chapter,
            'topic_id'     => $topicId,
            'sub_topic_id' => $subTopicId,
        ];
    }

    /**
     * Find a published, entitled lesson that is explicitly mapped to the given chapter/subject for `$studentId`.
     * Never selects an arbitrary first published lesson.
     */
    protected function findEntitledPublishedLessonForChapter(int $studentId, string $chapterTitle, string $subject): ?int
    {
        $lessonsTable = $this->wpdb->prefix . 'cnm_course_lessons';
        $coursesTable = $this->wpdb->prefix . 'cnm_courses';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $lessonsTable)) !== $lessonsTable
            || $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $coursesTable)) !== $coursesTable
        ) {
            return null;
        }

        $normTarget = strtolower(preg_replace('/[^a-z0-9]+/', '', $chapterTitle));
        if ($normTarget === '') {
            return null;
        }

        $rows = $this->wpdb->get_results(
            "SELECT l.id AS lesson_id, l.title AS lesson_title
             FROM {$lessonsTable} l
             INNER JOIN {$coursesTable} c ON c.id = l.course_id
             WHERE l.status = 'published' AND c.status = 'published'
             ORDER BY l.id ASC LIMIT 50",
            ARRAY_A
        ) ?: [];

        foreach ($rows as $r) {
            $lid = (int) ($r['lesson_id'] ?? 0);
            if ($lid <= 0) {
                continue;
            }
            $ctx = $this->resolveEntitledPublishedLesson($studentId, $lid);
            if ($ctx === null) {
                continue;
            }
            if (strcasecmp($ctx['subject'], $subject) !== 0) {
                continue;
            }
            $normChap = strtolower(preg_replace('/[^a-z0-9]+/', '', $ctx['chapter']));
            $normTitle = strtolower(preg_replace('/[^a-z0-9]+/', '', $ctx['lesson_title']));
            if (($normChap !== '' && ($normChap === $normTarget || str_contains($normChap, $normTarget) || str_contains($normTarget, $normChap)))
                || ($normTitle !== '' && ($normTitle === $normTarget || str_contains($normTitle, $normTarget) || str_contains($normTarget, $normTitle)))
            ) {
                return $lid;
            }
        }

        return null;
    }

    /**
     * Resolve chapter title, subject, and optional entitled lesson mapping from a `rank_snapshot` chapter key.
     * Returns null if the chapter key has no valid academic subject mapping (never hardcoding Physics).
     *
     * @param array<string, mixed> $rankData
     * @return array{chapter_title:string,subject:string,lesson_id:?int}|null
     */
    protected function resolveChapterMetadata(int $studentId, string $chapterKey, array $rankData): ?array
    {
        $rawChapters = is_array($rankData['chapters'] ?? null) ? $rankData['chapters'] : [];
        $entry = is_array($rawChapters[$chapterKey] ?? null) ? $rawChapters[$chapterKey] : null;
        if ($entry !== null && (!empty($entry['unmapped']) || !empty($entry['missing_mapping']))) {
            return null;
        }

        $subject = $entry !== null
            ? $this->normalizeAcademicSubject(isset($entry['subject']) ? (string) $entry['subject'] : null)
            : null;
        $chapTitle = $entry !== null
            ? trim((string) ($entry['title'] ?? ($entry['chapter_title'] ?? ($entry['name'] ?? ''))))
            : '';

        $master = ChapterPriorityEngine::getMasterChaptersList();
        $normKey = strtolower(preg_replace('/[^a-z0-9]+/', '', $chapterKey));

        foreach ($master as $classNorm => $subjectsMap) {
            if (!is_array($subjectsMap)) {
                continue;
            }
            foreach ($subjectsMap as $masterSubj => $chapList) {
                if (!is_array($chapList)) {
                    continue;
                }
                foreach ($chapList as $masterChapName) {
                    $chapId = md5($classNorm . '_' . $masterSubj . '_' . $masterChapName);
                    $normMaster = strtolower(preg_replace('/[^a-z0-9]+/', '', (string) $masterChapName));
                    if ($chapterKey === $chapId
                        || strcasecmp($chapterKey, (string) $masterChapName) === 0
                        || ($normKey !== '' && $normMaster !== '' && ($normKey === $normMaster || str_contains($normMaster, $normKey) || str_contains($normKey, $normMaster)))
                    ) {
                        if ($subject === null) {
                            $subject = $this->normalizeAcademicSubject((string) $masterSubj);
                        }
                        if ($chapTitle === '') {
                            $chapTitle = (string) $masterChapName;
                        }
                        break 3;
                    }
                }
            }
        }

        if ($chapTitle === '' && !preg_match('/^[a-f0-9]{32}$/i', $chapterKey)) {
            $chapTitle = ucwords(str_replace(['_', '-'], ' ', $chapterKey));
        }

        if ($subject === null && $chapTitle !== '') {
            $subject = $this->deriveSubjectFromText($chapTitle);
        }

        if ($subject === null || $chapTitle === '') {
            return null;
        }

        $linkedLessonId = $this->findEntitledPublishedLessonForChapter($studentId, $chapTitle, $subject);

        return [
            'chapter_title' => $chapTitle,
            'subject'       => $subject,
            'lesson_id'     => $linkedLessonId,
        ];
    }

    /**
     * Find a real published & entitled concept lesson or B/C-rated syllabus chapter for `add_concept`.
     * Never invents lessons or chapters outside the student's real syllabus/courses, never hardcodes Physics,
     * and never selects the first published lesson as a fallback recommendation.
     *
     * @param array<string, mixed> $step1Evidence
     * @param array<string, mixed> $step2Reflection
     * @return array<string, mixed>|null
     */
    protected function findRealConceptCandidate(
        int $studentId,
        array $step1Evidence,
        array $step2Reflection
    ): ?array {
        // 1. Check if any checkpoint attempt in the week had non-mastered questions on a published, entitled, mapped lesson
        foreach (($step1Evidence['learning_results']['attempts'] ?? []) as $att) {
            if (!is_array($att)) {
                continue;
            }
            $lid = (int) ($att['lesson_id'] ?? 0);
            $cid = (int) ($att['checkpoint_id'] ?? 0);
            $indCorr = (int) ($att['independent_correct'] ?? 0);
            $indDenom = (int) ($att['independent_denominator'] ?? 0);
            $totQ = (int) ($att['total_questions'] ?? 0);
            if ($totQ > $indCorr || $indDenom > $indCorr) {
                $lessonCtx = $this->resolveEntitledPublishedLesson($studentId, $lid, $cid);
                if ($lessonCtx === null) {
                    continue;
                }
                $resolvedLid = (int) $lessonCtx['lesson_id'];
                $lessonTitle = (string) $lessonCtx['lesson_title'];
                return [
                    'key'                         => 'les_' . $resolvedLid,
                    'lesson_id'                   => $resolvedLid,
                    'subject'                     => $lessonCtx['subject'],
                    'chapter'                     => $lessonCtx['chapter'],
                    'title'                       => 'Concept review: ' . $lessonTitle,
                    'duration_minutes'            => 35,
                    'effort_is_editable_estimate' => true,
                    'effort_estimate_label'       => 'Editable estimate',
                    'reason'                      => sprintf(
                        'Independent checkpoint score was %d/%d (%d/%d total questions) on %s this week.',
                        $indCorr,
                        $indDenom,
                        $indCorr,
                        $totQ,
                        $lessonTitle
                    ),
                    'supporting_evidence'         => [
                        sprintf('Assessed checkpoint attempt: %d/%d independent answers (%d/%d total coverage) on "%s" (%s).', $indCorr, $indDenom, $indCorr, $totQ, $lessonTitle, $lessonCtx['subject']),
                        'Linked to published & entitled lesson #' . $resolvedLid . '.',
                    ],
                    'completion_criterion'        => 'Review core concept derivation and solve 2 foundational examples without hints.',
                ];
            }
        }

        // 2. Check student's B/C-rated chapters from Rank Snapshot (resolving actual subject & academic mapping)
        $rankState = $this->toolRepo->getCurrentState($studentId, 'rank_snapshot', 'default');
        $rankData = ($rankState && is_array($rankState->data_decoded ?? null)) ? $rankState->data_decoded : [];
        $grades = ChapterPriorityEngine::extractEffectiveChapterGrades($rankData, $studentId);
        foreach (($rankData['chapters'] ?? []) as $ck => $ci) {
            if (!isset($grades[$ck]) && is_array($ci) && !empty($ci['grade'])) {
                $grades[(string) $ck] = strtoupper(trim((string) $ci['grade']));
            }
        }
        foreach ($grades as $chapKey => $grade) {
            if (in_array((string) $grade, ['C', 'B'], true)) {
                $chapMeta = $this->resolveChapterMetadata($studentId, (string) $chapKey, $rankData);
                if ($chapMeta === null) {
                    continue;
                }
                $chapTitle = $chapMeta['chapter_title'];
                $chapSubject = $chapMeta['subject'];
                $hasMappedLesson = !empty($chapMeta['lesson_id']);
                return [
                    'key'                         => 'chap_' . substr(md5((string) $chapKey), 0, 8),
                    'lesson_id'                   => $chapMeta['lesson_id'],
                    'is_custom'                   => !$hasMappedLesson,
                    'provenance_label'            => $hasMappedLesson ? 'Evidence-supported proposal' : 'Student-defined action',
                    'subject'                     => $chapSubject,
                    'chapter'                     => $chapTitle,
                    'title'                       => 'Concept reinforcement: ' . $chapTitle,
                    'duration_minutes'            => 35,
                    'effort_is_editable_estimate' => true,
                    'effort_estimate_label'       => 'Editable estimate',
                    'reason'                      => sprintf('Your saved Rank Snapshot rating for %s (%s) is %s.', $chapTitle, $chapSubject, (string) $grade),
                    'supporting_evidence'         => [
                        sprintf('Student self-rating in Rank Snapshot: %s (%s · %s).', (string) $grade, $chapTitle, $chapSubject),
                    ],
                    'completion_criterion'        => 'Summarize core formulas and complete 3 concept checks independently.',
                ];
            }
        }

        // 3. Do NOT select the first published lesson as a fallback recommendation.
        //    If the student explicitly reported `concept_difficulty` in Step 2 but no mapped lesson/chapter exists,
        //    offer an explicitly student-defined action.
        if (in_array('concept_difficulty', $step2Reflection['blockers'] ?? [], true)) {
            return [
                'key'                         => 'student_defined_concept',
                'lesson_id'                   => null,
                'is_custom'                   => true,
                'provenance_label'            => 'Student-defined action',
                'subject'                     => 'General',
                'chapter'                     => 'Student-defined action',
                'title'                       => 'Student-defined concept review block',
                'duration_minutes'            => 35,
                'effort_is_editable_estimate' => true,
                'effort_estimate_label'       => 'Editable estimate',
                'schedule_choice'             => 'skip',
                'selected'                    => false,
                'reason'                      => 'You reported Concept difficulty in Step 2, and no mapped lesson or chapter was found for an automatic proposal.',
                'supporting_evidence'         => [
                    'Student-defined action: choose your own subject, topic, and editable effort estimate.',
                ],
                'completion_criterion'        => 'Define the concept topic you want to review and summarize its core principles.',
            ];
        }

        return null;
    }

    /**
     * Find a real independent practice candidate for `add_practice`, deriving subject and academic mappings
     * from actual source records and verifying lesson publication, entitlement, and mapping.
     *
     * @param array<string, mixed> $step1Evidence
     * @param array<string, mixed> $step2Reflection
     * @return array<string, mixed>|null
     */
    protected function findRealPracticeCandidate(
        int $studentId,
        array $step1Evidence,
        array $step2Reflection
    ): ?array {
        $lr = $step1Evidence['learning_results'] ?? [];
        $assistedCount = (int) ($lr['assisted_attempts_count'] ?? 0);
        $solViews = (int) ($lr['solution_views_count'] ?? 0);
        $indDenom = (int) ($lr['independent_denominator'] ?? 0);
        $indCorr = (int) ($lr['independent_correct_count'] ?? 0);
        $totQ = (int) ($lr['total_questions_count'] ?? 0);
        $hasPracticeBlocker = in_array('practice_gap', $step2Reflection['blockers'] ?? [], true)
            || in_array('concept_difficulty', $step2Reflection['blockers'] ?? [], true);

        // 1. Check checkpoint attempts in the reviewed week for a verified published, entitled, mapped lesson
        foreach (($lr['attempts'] ?? []) as $att) {
            if (!is_array($att)) {
                continue;
            }
            $lid = (int) ($att['lesson_id'] ?? 0);
            $cid = (int) ($att['checkpoint_id'] ?? 0);
            $lessonCtx = $this->resolveEntitledPublishedLesson($studentId, $lid, $cid);
            if ($lessonCtx === null) {
                continue;
            }
            $resolvedLid = (int) $lessonCtx['lesson_id'];
            $lessonTitle = (string) $lessonCtx['lesson_title'];
            return [
                'key'                         => 'att_' . (int) ($att['attempt_id'] ?? $resolvedLid),
                'lesson_id'                   => $resolvedLid,
                'subject'                     => $lessonCtx['subject'],
                'chapter'                     => $lessonCtx['chapter'],
                'title'                       => 'Independent practice: ' . $lessonTitle,
                'duration_minutes'            => 40,
                'effort_is_editable_estimate' => true,
                'effort_estimate_label'       => 'Editable estimate',
                'reason'                      => sprintf(
                    'This week recorded %d/%d independent answers (%d/%d total questions; %d assisted, %d solution views) on %s.',
                    $indCorr,
                    $indDenom,
                    $indCorr,
                    $totQ,
                    $assistedCount,
                    $solViews,
                    $lessonTitle
                ),
                'supporting_evidence'         => [
                    sprintf('Weekly learning results on "%s" (%s): %d/%d independent answers.', $lessonTitle, $lessonCtx['subject'], $indCorr, $indDenom),
                    sprintf('Separate activity measures: %d assisted attempts, %d solution views.', $assistedCount, $solViews),
                ],
                'completion_criterion'        => 'Solve 6 problems independently without opening hints or worked solutions.',
            ];
        }

        // 2. If no attempt resolved to a published & entitled lesson, check if a B/C-rated Rank Snapshot chapter
        //    provides a justified academic mapping (only when no unentitled/unmapped attempt was the sole trigger,
        //    or when the student has a saved B/C chapter rating).
        $rankState = $this->toolRepo->getCurrentState($studentId, 'rank_snapshot', 'default');
        $rankData = ($rankState && is_array($rankState->data_decoded ?? null)) ? $rankState->data_decoded : [];
        $grades = ChapterPriorityEngine::extractEffectiveChapterGrades($rankData, $studentId);
        foreach (($rankData['chapters'] ?? []) as $ck => $ci) {
            if (!isset($grades[$ck]) && is_array($ci) && !empty($ci['grade'])) {
                $grades[(string) $ck] = strtoupper(trim((string) $ci['grade']));
            }
        }
        foreach ($grades as $chapKey => $grade) {
            if (in_array((string) $grade, ['C', 'B'], true)) {
                $chapMeta = $this->resolveChapterMetadata($studentId, (string) $chapKey, $rankData);
                if ($chapMeta === null) {
                    continue;
                }
                $hasMappedLesson = !empty($chapMeta['lesson_id']);
                return [
                    'key'                         => 'prac_chap_' . substr(md5((string) $chapKey), 0, 8),
                    'lesson_id'                   => $chapMeta['lesson_id'],
                    'is_custom'                   => !$hasMappedLesson,
                    'provenance_label'            => $hasMappedLesson ? 'Evidence-supported proposal' : 'Student-defined action',
                    'subject'                     => $chapMeta['subject'],
                    'chapter'                     => $chapMeta['chapter_title'],
                    'title'                       => 'Independent practice: ' . $chapMeta['chapter_title'],
                    'duration_minutes'            => 40,
                    'effort_is_editable_estimate' => true,
                    'effort_estimate_label'       => 'Editable estimate',
                    'reason'                      => sprintf(
                        'Grounded in your %s Rank Snapshot rating (%s) and %d/%d independent answers this week.',
                        $chapMeta['chapter_title'],
                        (string) $grade,
                        $indCorr,
                        $indDenom
                    ),
                    'supporting_evidence'         => array_values(array_filter([
                        sprintf('Saved Rank Snapshot chapter rating: %s in %s (%s).', (string) $grade, $chapMeta['chapter_title'], $chapMeta['subject']),
                        sprintf('Weekly independent checkpoint answers: %d / %d.', $indCorr, $indDenom),
                        $hasPracticeBlocker ? 'Step 2 student-reported blocker: Practice gap.' : null,
                    ])),
                    'completion_criterion'        => 'Complete 8 timed questions independently before checking any solutions.',
                ];
            }
        }

        // 3. If no justified academic/lesson mapping exists, offer an explicitly student-defined action when
        //    the student reported a practice/concept blocker, or no automatic proposal otherwise.
        if ($hasPracticeBlocker) {
            return [
                'key'                         => 'student_defined_practice',
                'lesson_id'                   => null,
                'is_custom'                   => true,
                'provenance_label'            => 'Student-defined action',
                'subject'                     => 'General',
                'chapter'                     => 'Student-defined action',
                'title'                       => 'Student-defined independent practice block',
                'duration_minutes'            => 40,
                'effort_is_editable_estimate' => true,
                'effort_estimate_label'       => 'Editable estimate',
                'schedule_choice'             => 'skip',
                'selected'                    => false,
                'reason'                      => 'You selected Practice gap / Concept difficulty in Step 2, and no mapped lesson or chapter was found for an automatic recommendation.',
                'supporting_evidence'         => [
                    'Student-defined action: no automatic subject or lesson mapping was assumed.',
                    'Step 2 student-reported blocker: Practice gap / Concept difficulty.',
                ],
                'completion_criterion'        => 'Define your target topic and solve problems independently without hints or solutions.',
            ];
        }

        return null;
    }

    /**
     * Find a real Mock Autopsy correction or spaced reassessment candidate for `schedule_correction`,
     * deriving subject and academic mappings from actual source records without hardcoding Physics.
     *
     * @param array<string, mixed> $step1Evidence
     * @return array<string, mixed>|null
     */
    protected function findRealCorrectionOrReassessmentCandidate(int $studentId, array $step1Evidence): ?array
    {
        foreach (($step1Evidence['contextual_evidence']['mock_autopsies'] ?? []) as $ma) {
            if (!is_array($ma)) {
                continue;
            }
            foreach (($ma['unscheduled_items'] ?? []) as $ui) {
                if (!is_array($ui)) {
                    continue;
                }
                $entryUid = (string) ($ui['entry_uid'] ?? 'item');
                $chap = trim((string) ($ui['chapter_link'] ?? ''));
                $subj = $this->normalizeAcademicSubject(isset($ui['subject']) ? (string) $ui['subject'] : null);
                if ($subj === null && $chap !== '') {
                    $subj = $this->deriveSubjectFromText($chap);
                }
                if ($subj === null || $chap === '') {
                    continue;
                }
                $cause = (string) ($ui['primary_cause'] ?: 'Error follow-up');
                return [
                    'key'                         => preg_replace('/[^A-Za-z0-9_]/', '', $entryUid),
                    'lesson_id'                   => null,
                    'subject'                     => $subj,
                    'chapter'                     => $chap,
                    'title'                       => 'Mock Autopsy correction: ' . $chap,
                    'duration_minutes'            => 25,
                    'effort_is_editable_estimate' => true,
                    'effort_estimate_label'       => 'Editable estimate',
                    'reason'                      => sprintf('Unscheduled Mock Autopsy correction item (%s · %s).', $subj, $cause),
                    'supporting_evidence'         => [
                        sprintf('Mock Autopsy (%s): %s (%s) · %s.', (string) ($ma['autopsy_uid'] ?? ''), $chap, $subj, $cause),
                    ],
                    'completion_criterion'        => 'Rework the missed question independently without looking at the solution.',
                ];
            }
        }

        $reassessTable = $this->wpdb->prefix . 'cnm_practice_reassessments';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $reassessTable)) === $reassessTable) {
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT id, lesson_id, checkpoint_id, question_id, due_date, status
                 FROM {$reassessTable}
                 WHERE student_id = %d AND status != 'passed'
                 ORDER BY due_date ASC, id ASC LIMIT 10",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($rows as $row) {
                if (!is_array($row) || empty($row['id'])) {
                    continue;
                }
                $rid = (int) $row['id'];
                $lid = !empty($row['lesson_id']) ? (int) $row['lesson_id'] : 0;
                $cid = !empty($row['checkpoint_id']) ? (int) $row['checkpoint_id'] : 0;
                $lessonCtx = $this->resolveEntitledPublishedLesson($studentId, $lid, $cid);
                if ($lessonCtx === null) {
                    continue;
                }
                return [
                    'key'                         => 'reassess_' . $rid,
                    'lesson_id'                   => (int) $lessonCtx['lesson_id'],
                    'subject'                     => $lessonCtx['subject'],
                    'chapter'                     => $lessonCtx['chapter'],
                    'title'                       => sprintf('Spaced reassessment: %s (Question #%d)', $lessonCtx['lesson_title'], (int) ($row['question_id'] ?? $rid)),
                    'duration_minutes'            => 20,
                    'effort_is_editable_estimate' => true,
                    'effort_estimate_label'       => 'Editable estimate',
                    'reason'                      => sprintf('Pending spaced reassessment on %s (%s) from a previously assisted or missed checkpoint question.', $lessonCtx['lesson_title'], $lessonCtx['subject']),
                    'supporting_evidence'         => [
                        sprintf('Pending reassessment #%d on "%s" (%s, status: %s).', $rid, $lessonCtx['lesson_title'], $lessonCtx['subject'], (string) ($row['status'] ?? 'pending')),
                    ],
                    'completion_criterion'        => 'Pass the reassessment question independently without hints or solution views.',
                ];
            }
        }

        return null;
    }

    /**
     * Find a rebalance candidate when a day in next week has multiple tasks or heavy load compared to a lighter day.
     *
     * @param array<string, array<int, array<string, mixed>>> $nextWeekTasksByDate
     * @param array<int, array{date:string,day_short:string,day_label:string}> $nextDays
     * @return array<string, mixed>|null
     */
    protected function findRebalanceAvailabilityCandidate(array $nextWeekTasksByDate, array $nextDays): ?array
    {
        $heaviestDate = null;
        $heaviestMins = 0;
        $heaviestTasks = [];
        $lightestDate = null;
        $lightestMins = PHP_INT_MAX;

        foreach ($nextDays as $nd) {
            $dStr = $nd['date'];
            $tasks = $nextWeekTasksByDate[$dStr] ?? [];
            $dayMins = 0;
            foreach ($tasks as $t) {
                $dayMins += max(0, (int) ($t['duration'] ?? 0));
            }
            if ((count($tasks) >= 2 || $dayMins >= 90) && $dayMins > $heaviestMins) {
                $heaviestMins = $dayMins;
                $heaviestDate = $dStr;
                $heaviestTasks = $tasks;
            }
            if ($dayMins < $lightestMins) {
                $lightestMins = $dayMins;
                $lightestDate = $dStr;
            }
        }

        if ($heaviestDate === null || $lightestDate === null || $heaviestDate === $lightestDate || empty($heaviestTasks)) {
            return null;
        }

        $candidateTask = $heaviestTasks[count($heaviestTasks) - 1];
        return [
            'task'                => $candidateTask,
            'from_date'           => $heaviestDate,
            'to_date'             => $lightestDate,
            'reason'              => sprintf(
                '%s has %d min scheduled while %s has %d min; moving one block balances your daily load.',
                $heaviestDate,
                $heaviestMins,
                $lightestDate,
                $lightestMins === PHP_INT_MAX ? 0 : $lightestMins
            ),
            'supporting_evidence' => [
                sprintf('Next week schedule: %s has %d min across %d tasks; %s has %d min.', $heaviestDate, $heaviestMins, count($heaviestTasks), $lightestDate, $lightestMins === PHP_INT_MAX ? 0 : $lightestMins),
                'Rebalancing within next week keeps total weekly allocated time unchanged (+0 min).',
            ],
        ];
    }

    /**
     * Build lookup maps over active tasks in `power_planner/default` (`by_id` and `by_proposal_id`).
     *
     * @param array<string, mixed> $rawPlannerData
     * @return array{by_id:array<string, array<string, mixed>>,by_proposal_id:array<string, array<string, mixed>>}
     */
    protected function buildLivePlannerTaskLookup(array $rawPlannerData): array
    {
        $byId = [];
        $byProposalId = [];

        foreach (($rawPlannerData['planner'] ?? []) as $dateStr => $dayObj) {
            foreach (($dayObj['blocks'] ?? []) as $blk) {
                if (!is_array($blk) || strcasecmp((string) ($blk['status'] ?? ''), 'Cancelled') === 0) {
                    continue;
                }
                $tid = trim((string) ($blk['id'] ?? ''));
                if ($tid === '') {
                    continue;
                }
                $entry = $blk;
                $entry['scheduled_date'] = (string) $dateStr;
                $entry['is_unscheduled'] = false;
                $byId[$tid] = $entry;
                $propRef = (string) ($blk['weekly_review_proposal_id'] ?? ($blk['review_item_uid'] ?? ''));
                if ($propRef !== '') {
                    $byProposalId[$propRef] = $entry;
                }
            }
        }

        foreach ($this->extractUnscheduledTasks($rawPlannerData) as $ut) {
            if (!is_array($ut) || strcasecmp((string) ($ut['status'] ?? ''), 'Cancelled') === 0) {
                continue;
            }
            $tid = trim((string) ($ut['id'] ?? ''));
            if ($tid === '') {
                continue;
            }
            $entry = $ut;
            $entry['scheduled_date'] = null;
            $entry['is_unscheduled'] = true;
            $byId[$tid] = $entry;
            $propRef = (string) ($ut['weekly_review_proposal_id'] ?? ($ut['review_item_uid'] ?? ''));
            if ($propRef !== '') {
                $byProposalId[$propRef] = $entry;
            }
        }

        return [
            'by_id'          => $byId,
            'by_proposal_id' => $byProposalId,
        ];
    }

    protected function buildExistingTaskDestinationUrl(
        string $taskId,
        ?string $scheduledDate,
        bool $isUnscheduled,
        string $studentToday,
        string $fallbackWeekKey
    ): string {
        if (!$isUnscheduled && $scheduledDate !== null && $scheduledDate === $studentToday) {
            return add_query_arg('highlight_task', $taskId, site_url('/dashboard/refocus/daily-missions'));
        }
        return add_query_arg([
            'week_key'       => $fallbackWeekKey,
            'highlight_task' => $taskId,
        ], site_url('/dashboard/refocus/weekly-planner'));
    }

    /**
     * Enrich applied adjustments with live follow-through status from `power_planner/default`,
     * keeping historical review evidence snapshots separate from live task follow-through.
     *
     * @param array<int, array<string, mixed>> $appliedAdjustments
     * @param array<string, mixed>             $rawPlannerData
     * @return array<int, array<string, mixed>>
     */
    protected function enrichAppliedAdjustmentsWithLiveTasks(
        int $studentId,
        array $appliedAdjustments,
        array $rawPlannerData
    ): array {
        $lookup = $this->buildLivePlannerTaskLookup($rawPlannerData);
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $todayStr = $this->planService->resolveStudentNow($studentId, $tz)->format('Y-m-d');
        $out = [];

        foreach ($appliedAdjustments as $adj) {
            if (!is_array($adj)) {
                continue;
            }
            $tid = (string) ($adj['task_id'] ?? '');
            $liveTask = ($tid !== '' && isset($lookup['by_id'][$tid])) ? $lookup['by_id'][$tid] : null;
            $adj['live_task_exists'] = ($liveTask !== null);
            $adj['live_status'] = $liveTask !== null
                ? (!empty($liveTask['is_completed']) ? 'Completed' : (string) ($liveTask['status'] ?? 'Not Started'))
                : 'Removed or cancelled';
            $adj['task_url'] = $tid !== ''
                ? $this->buildExistingTaskDestinationUrl(
                    $tid,
                    $liveTask['scheduled_date'] ?? ($adj['scheduled_date'] ?? null),
                    !empty($liveTask['is_unscheduled']) || !empty($adj['is_unscheduled']),
                    $todayStr,
                    (string) ($adj['target_week_key'] ?? wp_date('o-\WW'))
                )
                : site_url('/dashboard/refocus/weekly-planner');
            $out[] = $adj;
        }

        return $out;
    }

    /**
     * Save Step 3 adjustment proposal draft choices without applying them to the planner yet
     * (`POST /refocus/weekly-review/proposals-draft`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function saveProposalsDraft(int $studentId, array $payload): array
    {
        $actionId = $this->requireValidActionId($payload);
        $expectedVersion = $this->requireExpectedVersion($payload);
        $weekBounds = $this->resolveWeekBounds($studentId, isset($payload['week_key']) ? (string) $payload['week_key'] : null);
        $weekKey = $weekBounds['week_key'];

        $this->triggerFailureCheckpointIfArmed($studentId, 'save_proposals_draft', $payload);

        return $this->withStudentWeeklyReviewLock($studentId, function () use (
            $studentId, $payload, $actionId, $expectedVersion, $weekBounds, $weekKey
        ) {
            $rawPlannerInfo = $this->fetchRawPlannerState($studentId);
            $rawPlannerData = is_array($rawPlannerInfo['data'] ?? null) ? $rawPlannerInfo['data'] : [];
            $reviewRecord = $this->loadReviewRowReadOnly($studentId, $weekBounds, $rawPlannerData);

            $rawProposals = is_array($payload['proposals'] ?? null) ? $payload['proposals'] : [];
            $normalizedDrafts = $this->normalizeProposalDraftItems($rawProposals, $weekBounds);

            $payloadHash = hash('sha256', (string) wp_json_encode([
                'op'        => 'save_proposals_draft',
                'week_key'  => $weekKey,
                'proposals' => $normalizedDrafts,
            ]));

            $replay = $this->checkReviewActionLedger($studentId, $reviewRecord, $actionId, $payloadHash, $weekKey);
            if ($replay !== null) {
                return $replay;
            }

            if ($reviewRecord['review_status'] === 'completed') {
                throw new WeeklyReviewConflictException(
                    'This weekly review is already completed and its historical record is protected. Use an explicit dated amendment to record post-completion additions.',
                    'completed_review_immutable',
                    [
                        'current_version' => (int) $reviewRecord['version'],
                        'review_status'   => 'completed',
                        'workspace'       => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'view' => 'detail', 'can_edit' => true]),
                    ],
                    409
                );
            }

            $currentVersion = (int) $reviewRecord['version'];
            if ($expectedVersion !== $currentVersion) {
                throw new WeeklyReviewConflictException(
                    'This weekly review was updated in another tab or session. Review the latest state and retry.',
                    'version_conflict',
                    [
                        'current_version' => $currentVersion,
                        'workspace'       => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'step' => 3, 'can_edit' => true]),
                    ],
                    409
                );
            }

            $nextVersion = $currentVersion + 1;
            $targetStatus = ($reviewRecord['review_status'] === 'completed') ? 'completed' : 'draft';
            $ledger = $reviewRecord['action_ledger'];
            $now = current_time('mysql');

            $ledger[$actionId] = [
                'op'                => 'save_proposals_draft',
                'state'             => 'completed',
                'payload_hash'      => $payloadHash,
                'version'           => $nextVersion,
                'committed_at'      => $now,
                'committed_summary' => [
                    'proposals_count' => count($normalizedDrafts),
                ],
            ];
            $ledger = $this->trimCompletedLedgerEntries($ledger);

            $this->persistReviewRow(
                $studentId,
                $weekBounds,
                $reviewRecord,
                [
                    'review_status'        => $targetStatus,
                    'current_step'         => 3,
                    'proposals_draft_json' => wp_json_encode($normalizedDrafts),
                    'action_ledger_json'   => wp_json_encode($ledger),
                    'version'              => $nextVersion,
                    'updated_at'           => $now,
                ]
            );

            return [
                'status'            => 'ok',
                'idempotent_replay' => false,
                'action_id'         => $actionId,
                'version'           => $nextVersion,
                'workspace'         => $this->getWorkspaceEnvelope($studentId, [
                    'week_key' => $weekKey,
                    'step'     => 3,
                    'can_edit' => true,
                ]),
            ];
        });
    }

    /**
     * Normalize student-submitted proposal draft items for Step 3.
     *
     * @param array<int, mixed>    $rawProposals
     * @param array<string, mixed> $weekBounds
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeProposalDraftItems(array $rawProposals, array $weekBounds): array
    {
        $nextMondayStr = (string) $weekBounds['next_monday_date'];
        $nextSundayStr = (string) $weekBounds['next_sunday_date'];
        $out = [];

        foreach ($rawProposals as $item) {
            if (!is_array($item)) {
                continue;
            }
            $pid = trim(sanitize_text_field((string) ($item['proposal_id'] ?? '')));
            if ($pid === '') {
                continue;
            }
            $type = strtolower(trim((string) ($item['proposal_type'] ?? 'custom_action')));
            if ($type === 'custom' || !isset(self::PROPOSAL_TYPES[$type])) {
                $type = 'custom_action';
            }
            $isCustom = !empty($item['is_custom']) || !empty($item['is_student_defined']) || ($type === 'custom_action');
            $isAlreadyAppliedItem = !empty($item['already_applied']) || (($item['status'] ?? '') === 'applied');
            $choice = strtolower(trim((string) ($item['schedule_choice'] ?? 'skip')));
            if (!in_array($choice, ['date', 'unscheduled', 'skip'], true)) {
                $choice = (!empty($item['selected']) || $isAlreadyAppliedItem) ? 'date' : 'skip';
            }
            if ((($item['status'] ?? '') === 'skipped')
                || (!$isAlreadyAppliedItem && array_key_exists('selected', $item) && empty($item['selected']))
            ) {
                $choice = 'skip';
            } elseif ((!empty($item['selected']) || $isAlreadyAppliedItem) && $choice === 'skip' && (($item['status'] ?? '') !== 'skipped')) {
                $choice = 'date';
            }

            $schedDate = null;
            if ($choice === 'date') {
                $candDate = trim((string) ($item['scheduled_date'] ?? ($item['target_date'] ?? $nextMondayStr)));
                if ($candDate === '') {
                    $candDate = $nextMondayStr;
                }
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $candDate) || $candDate < $nextMondayStr || $candDate > $nextSundayStr) {
                    throw new InvalidArgumentException("Scheduled date ({$candDate}) must fall within next week ({$nextMondayStr} to {$nextSundayStr}).");
                }
                $schedDate = $candDate;
            }

            $isUntimed = !empty($item['is_untimed']);
            $estMins = null;
            if (!$isUntimed) {
                $rawMins = $item['estimated_minutes'] ?? ($item['duration_minutes'] ?? null);
                $estMins = ($rawMins !== null && is_numeric($rawMins))
                    ? max(5, min(480, (int) $rawMins))
                    : (self::PROPOSAL_TYPES[$type]['default_minutes'] ?? 30);
            }

            $out[] = [
                'proposal_id'          => $pid,
                'proposal_type'        => $type,
                'is_custom'            => $isCustom,
                'target_task_id'       => !empty($item['target_task_id']) ? trim((string) $item['target_task_id']) : null,
                'title'                => mb_substr(trim(sanitize_text_field((string) ($item['title'] ?? ''))), 0, 180),
                'subject'              => mb_substr(trim(sanitize_text_field((string) ($item['subject'] ?? 'General'))), 0, 60) ?: 'General',
                'reason'               => mb_substr(trim(sanitize_textarea_field((string) ($item['reason'] ?? ($item['why'] ?? '')))), 0, 300),
                'completion_criterion' => mb_substr(trim(sanitize_textarea_field((string) ($item['completion_criterion'] ?? ''))), 0, 300),
                'is_untimed'           => $isUntimed,
                'estimated_minutes'    => $estMins,
                'schedule_choice'      => $choice,
                'scheduled_date'       => $schedDate,
                'selected'             => ($choice !== 'skip'),
            ];
        }

        return $out;
    }

    /**
     * Apply confirmed Step 3 adjustments (or complete without changes) and mark Weekly Review completed
     * (`POST /refocus/weekly-review/apply`).
     *
     * Supports:
     * - Complete without changes (`complete_without_changes = true` or 0 selected proposals)
     * - Revision guards (`expected_version` and `expected_planner_revision`)
     * - Identical retry replay (`action_id` + `payload_hash`) without duplicate tasks or repeated moves
     * - Durable `in_progress` operation progress across multi-step `PlanJourneyService` calls
     * - Explicit reconciliation (`reconcile_resolution = 'apply_edits' | 'keep_committed'`) when a request is edited
     *   after an interrupted partial commit
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function applyAdjustmentsAndComplete(int $studentId, array $payload): array
    {
        $actionId = $this->requireValidActionId($payload);
        $expectedVersion = $this->requireExpectedVersion($payload);
        $completeWithoutChanges = !empty($payload['complete_without_changes']);
        $completeReview = array_key_exists('complete_review', $payload) ? !empty($payload['complete_review']) : true;
        $reconcileResolution = isset($payload['reconcile_resolution'])
            ? strtolower(trim((string) $payload['reconcile_resolution']))
            : (isset($payload['reconcile_decision']) ? strtolower(trim((string) $payload['reconcile_decision'])) : '');

        $weekBounds = $this->resolveWeekBounds($studentId, isset($payload['week_key']) ? (string) $payload['week_key'] : null);
        $weekKey = $weekBounds['week_key'];
        $nextWeekKey = $weekBounds['next_week_key'];

        return $this->withStudentWeeklyReviewLock($studentId, function () use (
            $studentId, $payload, $actionId, $expectedVersion, $completeWithoutChanges,
            $completeReview, $reconcileResolution, $weekBounds, $weekKey, $nextWeekKey
        ) {
            $rawPlannerInfo = $this->fetchRawPlannerState($studentId);
            $rawPlannerData = is_array($rawPlannerInfo['data'] ?? null) ? $rawPlannerInfo['data'] : [];
            $livePlannerRevision = (int) ($rawPlannerInfo['revision'] ?? 0);

            $reviewRecord = $this->loadReviewRowReadOnly($studentId, $weekBounds, $rawPlannerData);
            $rawProposalsInput = is_array($payload['proposals'] ?? null)
                ? $payload['proposals']
                : $reviewRecord['proposals_draft'];

            if ($completeWithoutChanges) {
                foreach ($rawProposalsInput as &$rp) {
                    if (is_array($rp)) {
                        $rp['schedule_choice'] = 'skip';
                        $rp['selected'] = false;
                    }
                }
                unset($rp);
            }

            $normalizedDrafts = $this->normalizeProposalDraftItems($rawProposalsInput, $weekBounds);
            $payloadHash = hash('sha256', (string) wp_json_encode([
                'op'                       => 'apply_adjustments',
                'week_key'                 => $weekKey,
                'complete_without_changes' => $completeWithoutChanges,
                'complete_review'          => $completeReview,
                'proposals'                => $normalizedDrafts,
            ]));

            // 1. Check completed ledger entries for identical replay or post-commit modified draft conflict
            $replay = $this->checkReviewActionLedger($studentId, $reviewRecord, $actionId, $payloadHash, $weekKey);
            if ($replay !== null) {
                return $replay;
            }

            // 2. Check if there is an existing durable `in_progress` operation in `action_ledger_json`
            $inProgressOp = $this->findInProgressApplyOperation($reviewRecord);

            // Protect completed historical reviews when no in-progress recovery operation is active
            if ($inProgressOp === null && $reviewRecord['review_status'] === 'completed') {
                throw new WeeklyReviewConflictException(
                    'This weekly review is already completed and its historical snapshot is protected. Use an explicit dated amendment to record post-completion notes.',
                    'completed_review_immutable',
                    [
                        'current_version' => (int) $reviewRecord['version'],
                        'review_status'   => 'completed',
                        'workspace'       => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'view' => 'detail', 'can_edit' => true]),
                    ],
                    409
                );
            }

            // 3. Enforce review version guard (both on initial apply and during recovery/reconciliation)
            $currentVersion = (int) $reviewRecord['version'];
            if ($expectedVersion !== $currentVersion) {
                throw new WeeklyReviewConflictException(
                    'This weekly review was updated in another tab or session. Review the latest state and retry.',
                    'version_conflict',
                    [
                        'current_version' => $currentVersion,
                        'workspace'       => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'step' => 3, 'can_edit' => true]),
                    ],
                    409
                );
            }

            $resumingInProgress = false;
            $isIdenticalRetry = false;
            $effectiveOpActionId = $actionId;
            $effectivePayloadHash = $payloadHash;
            $effectiveDrafts = $normalizedDrafts;
            $inProgHash = '';
            $inProgOriginalDrafts = [];

            if ($inProgressOp !== null) {
                $inProgActionId = (string) $inProgressOp['action_id'];
                $inProgEntry = $inProgressOp['entry'];
                $inProgHash = (string) ($inProgEntry['payload_hash'] ?? '');
                $inProgOriginalDrafts = is_array($inProgEntry['drafts'] ?? null) ? $inProgEntry['drafts'] : [];

                $isEquivalentRetryDrafts = hash_equals($inProgHash, $payloadHash)
                    || $this->areProposalDraftsEquivalentForRetry($inProgOriginalDrafts, $normalizedDrafts);

                if ($isEquivalentRetryDrafts && $reconcileResolution === '') {
                    $resumingInProgress = true;
                    $isIdenticalRetry = true;
                    $effectiveOpActionId = $inProgActionId;
                    $effectiveDrafts = !empty($inProgOriginalDrafts) ? $inProgOriginalDrafts : $normalizedDrafts;
                    $effectivePayloadHash = $inProgHash;
                } else {
                    $allowedResolutions = [
                        'apply_edits',
                        'keep_committed',
                        'keep_committed_finish_remaining',
                        'keep_committed_cancel_remaining',
                    ];
                    if (!in_array($reconcileResolution, $allowedResolutions, true)) {
                        $appliedSoFar = is_array($inProgEntry['progress']['applied_by_proposal'] ?? null)
                            ? $inProgEntry['progress']['applied_by_proposal']
                            : [];
                        $remainingOriginalCount = 0;
                        foreach ($inProgOriginalDrafts as $od) {
                            if (is_array($od)
                                && !empty($od['selected'])
                                && (($od['schedule_choice'] ?? 'skip') !== 'skip')
                                && !isset($appliedSoFar[(string) ($od['proposal_id'] ?? '')])
                            ) {
                                $remainingOriginalCount++;
                            }
                        }
                        throw new WeeklyReviewConflictException(
                            'Part of your previous Weekly Review plan application already committed before the connection was interrupted, and your draft has since been edited. Choose whether to apply your edited details (updating already-committed tasks in place) or keep the committed details (and either finish or cancel remaining original operations).',
                            'partial_commit_reconciliation_required',
                            [
                                'in_progress_action_id'    => $inProgActionId,
                                'committed_progress'       => $inProgEntry['progress'] ?? [],
                                'original_drafts'          => $inProgOriginalDrafts,
                                'remaining_original_count' => $remainingOriginalCount,
                                'reconciliation_options'   => [
                                    [
                                        'decision'    => 'apply_edits',
                                        'label'       => 'Apply edited details',
                                        'description' => 'Updates already-applied tasks with your edited details (preserving task IDs) and completes remaining selected proposals.',
                                    ],
                                    [
                                        'decision'    => 'keep_committed_finish_remaining',
                                        'label'       => 'Keep committed details & finish remaining',
                                        'description' => sprintf('Preserves already-committed tasks as originally requested and finishes the %d remaining original selected operation(s).', $remainingOriginalCount),
                                    ],
                                    [
                                        'decision'    => 'keep_committed_cancel_remaining',
                                        'label'       => 'Keep committed details & cancel remaining',
                                        'description' => sprintf('Preserves already-committed tasks as originally requested and cancels the %d remaining unapplied operation(s).', $remainingOriginalCount),
                                    ],
                                ],
                                'current_version'          => $currentVersion,
                                'current_planner_revision' => $livePlannerRevision,
                                'workspace'                => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'step' => 3, 'can_edit' => true]),
                            ],
                            409
                        );
                    }

                    $resumingInProgress = true;
                    $effectiveOpActionId = $inProgActionId;

                    if (in_array($reconcileResolution, ['keep_committed', 'keep_committed_finish_remaining'], true)) {
                        $effectiveDrafts = !empty($inProgOriginalDrafts) ? $inProgOriginalDrafts : $normalizedDrafts;
                        $effectivePayloadHash = $inProgHash;
                    } elseif ($reconcileResolution === 'keep_committed_cancel_remaining') {
                        $appliedMap = is_array($inProgEntry['progress']['applied_by_proposal'] ?? null)
                            ? $inProgEntry['progress']['applied_by_proposal']
                            : [];
                        $cancelledDrafts = [];
                        foreach ($inProgOriginalDrafts as $od) {
                            if (!is_array($od)) {
                                continue;
                            }
                            $odPid = (string) ($od['proposal_id'] ?? '');
                            if ($odPid !== '' && isset($appliedMap[$odPid])) {
                                $cancelledDrafts[] = $od;
                            } else {
                                $od['schedule_choice'] = 'skip';
                                $od['scheduled_date'] = null;
                                $od['selected'] = false;
                                $cancelledDrafts[] = $od;
                            }
                        }
                        $effectiveDrafts = $cancelledDrafts;
                        $effectivePayloadHash = $inProgHash;
                    }
                }
            }

            // Build merged proposals with the effective drafts
            $tempRecord = $reviewRecord;
            $tempRecord['proposals_draft'] = $effectiveDrafts;
            $step1Evidence = $this->buildStep1Evidence($studentId, $weekBounds, $rawPlannerData);
            $step2Reflection = $this->buildStep2ReflectionView($studentId, $weekBounds, $tempRecord, $step1Evidence, $rawPlannerData);
            $mergedProposals = $this->buildStep3Proposals(
                $studentId,
                $weekBounds,
                $tempRecord,
                $step1Evidence,
                $step2Reflection,
                $rawPlannerData
            );

            $inProgAppliedMap = ($resumingInProgress && isset($reviewRecord['action_ledger'][$effectiveOpActionId]['progress']['applied_by_proposal']) && is_array($reviewRecord['action_ledger'][$effectiveOpActionId]['progress']['applied_by_proposal']))
                ? $reviewRecord['action_ledger'][$effectiveOpActionId]['progress']['applied_by_proposal']
                : [];

            $selectedToApply = [];
            $alreadyAppliedToUpdate = [];

            foreach ($mergedProposals as $mp) {
                $mpId = (string) ($mp['proposal_id'] ?? '');
                if ($resumingInProgress && isset($inProgAppliedMap[$mpId])) {
                    if ($reconcileResolution === 'apply_edits') {
                        $prevApp = $inProgAppliedMap[$mpId];
                        $committedTaskId = (string) ($prevApp['task_id'] ?? '');
                        if ($committedTaskId !== '') {
                            $reqChoice = (string) ($mp['schedule_choice'] ?? 'date');
                            $reqIsUnscheduled = ($reqChoice === 'unscheduled');
                            $reqDate = $reqIsUnscheduled ? null : (string) ($mp['scheduled_date'] ?? '');
                            $reqUntimed = !empty($mp['is_untimed']);
                            $reqMins = $reqUntimed ? 0 : max(5, (int) ($mp['estimated_minutes'] ?? 30));
                            $reqTitle = trim((string) ($mp['title'] ?? ''));
                            $reqSubject = trim((string) ($mp['subject'] ?? 'General'));
                            $reqCrit = trim((string) ($mp['completion_criterion'] ?? ''));

                            $prevIsUnscheduled = !empty($prevApp['is_unscheduled']);
                            $prevDate = $prevIsUnscheduled ? null : (string) ($prevApp['scheduled_date'] ?? '');
                            $prevUntimed = !empty($prevApp['is_untimed']);
                            $prevMins = $prevUntimed ? 0 : (int) ($prevApp['duration_minutes'] ?? 0);
                            $prevTitle = trim((string) ($prevApp['title'] ?? ''));
                            $prevSubject = trim((string) ($prevApp['subject'] ?? 'General'));
                            $prevCrit = trim((string) ($prevApp['completion_criterion'] ?? ''));

                            $detailsChanged = (
                                $reqChoice === 'skip'
                                || $reqTitle !== $prevTitle
                                || $reqSubject !== $prevSubject
                                || $reqIsUnscheduled !== $prevIsUnscheduled
                                || $reqDate !== $prevDate
                                || $reqUntimed !== $prevUntimed
                                || $reqMins !== $prevMins
                                || ($reqCrit !== '' && $prevCrit !== '' && $reqCrit !== $prevCrit)
                            );
                            if ($detailsChanged) {
                                $mp['committed_task_id'] = $committedTaskId;
                                $mp['prev_applied'] = $prevApp;
                                $alreadyAppliedToUpdate[] = $mp;
                            }
                        }
                    }
                    continue;
                }
                if (!empty($mp['already_applied'])) {
                    continue;
                }
                if (($mp['schedule_choice'] ?? 'skip') !== 'skip' && !empty($mp['selected'])) {
                    $selectedToApply[] = $mp;
                }
            }

            // 4. Enforce canonical planner revision guard when applying plan changes (including during recovery!)
            //    Account for planner revisions caused by this operation itself, while detecting external planner edits.
            $needsPlannerCheck = !$completeWithoutChanges && (!empty($selectedToApply) || !empty($alreadyAppliedToUpdate) || $resumingInProgress);
            if ($needsPlannerCheck) {
                if (!array_key_exists('expected_planner_revision', $payload)
                    || $payload['expected_planner_revision'] === null
                    || $payload['expected_planner_revision'] === ''
                ) {
                    throw new InvalidArgumentException('expected_planner_revision is required when applying plan changes.');
                }
                $expectedPlannerRev = (int) $payload['expected_planner_revision'];
                $opEntryForRev = ($resumingInProgress && isset($reviewRecord['action_ledger'][$effectiveOpActionId]) && is_array($reviewRecord['action_ledger'][$effectiveOpActionId]))
                    ? $reviewRecord['action_ledger'][$effectiveOpActionId]
                    : null;
                $lastOpPlannerRev = $opEntryForRev !== null
                    ? (int) ($opEntryForRev['last_planner_revision'] ?? $livePlannerRevision)
                    : $livePlannerRevision;
                $initOpPlannerRev = $opEntryForRev !== null
                    ? (int) ($opEntryForRev['initial_planner_revision'] ?? $lastOpPlannerRev)
                    : $livePlannerRevision;

                $externalPlannerEditOccurred = $resumingInProgress && ($livePlannerRevision !== $lastOpPlannerRev);
                $revisionAcceptable = false;
                if (!$resumingInProgress) {
                    $revisionAcceptable = ($expectedPlannerRev === $livePlannerRevision);
                } elseif ($externalPlannerEditOccurred) {
                    // External edit happened after partial commit -> caller MUST have refreshed comparison at livePlannerRevision
                    $revisionAcceptable = ($expectedPlannerRev === $livePlannerRevision);
                } else {
                    // No external edit: accept either the current planner revision (after partial commit) or the initial revision of this operation
                    $revisionAcceptable = ($expectedPlannerRev === $livePlannerRevision || $expectedPlannerRev === $initOpPlannerRev);
                }

                if (!$revisionAcceptable) {
                    $refreshedComparison = $this->buildPlanComparison(
                        $studentId,
                        $weekBounds,
                        $mergedProposals,
                        $rawPlannerData,
                        $livePlannerRevision
                    );
                    throw new WeeklyReviewConflictException(
                        'Your study plan changed since this comparison was generated. Review the refreshed before/after comparison and confirm again.',
                        'planner_revision_conflict',
                        [
                            'current_planner_revision'      => $livePlannerRevision,
                            'external_planner_edit'         => $externalPlannerEditOccurred,
                            'operation_last_planner_rev'    => $lastOpPlannerRev,
                            'operation_initial_planner_rev' => $initOpPlannerRev,
                            'plan_comparison'               => $refreshedComparison,
                            'refreshed_comparison'          => $refreshedComparison,
                            'workspace'                     => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'step' => 3, 'can_edit' => true]),
                        ],
                        409
                    );
                }
            }

            // 5. Initialize or resume durable `in_progress` operation record in `action_ledger_json`
            //    Preserve original request identity (`payload_hash` and `drafts`) on `$opRecord`.
            $ledger = $reviewRecord['action_ledger'];
            $opRecord = ($resumingInProgress && isset($ledger[$effectiveOpActionId]) && is_array($ledger[$effectiveOpActionId]))
                ? $ledger[$effectiveOpActionId]
                : [
                    'op'                       => 'apply_adjustments',
                    'state'                    => 'in_progress',
                    'payload_hash'             => $effectivePayloadHash,
                    'drafts'                   => $effectiveDrafts,
                    'started_at'               => current_time('mysql'),
                    'initial_review_version'   => $currentVersion,
                    'initial_planner_revision' => $livePlannerRevision,
                    'last_planner_revision'    => $livePlannerRevision,
                    'progress'                 => [
                        'applied_by_proposal' => [],
                    ],
                ];

            // If an external planner edit was acknowledged with a refreshed expected_planner_revision, sync last_planner_revision
            $opRecord['last_planner_revision'] = $livePlannerRevision;
            $ledger[$effectiveOpActionId] = $opRecord;
            $reviewRecord = $this->persistReviewRow(
                $studentId,
                $weekBounds,
                $reviewRecord,
                [
                    'proposals_draft_json' => wp_json_encode($effectiveDrafts),
                    'action_ledger_json'   => wp_json_encode($ledger),
                    'updated_at'           => current_time('mysql'),
                ]
            );

            // 6. Execute updates to already-applied proposals (when `apply_edits`) and remaining selected proposals
            $runningPlannerRevision = $livePlannerRevision;
            $mutationsThisRun = 0;
            $reconciledUpdatedTaskIds = [];

            if (!$completeWithoutChanges && $reconcileResolution !== 'keep_committed_cancel_remaining') {
                try {
                    // 6a. If `apply_edits`, explicitly update already-applied tasks whose requested details changed, preserving task_id
                    if ($resumingInProgress && $reconcileResolution === 'apply_edits' && !empty($alreadyAppliedToUpdate)) {
                        foreach ($alreadyAppliedToUpdate as $updProp) {
                            $pid = (string) $updProp['proposal_id'];
                            $committedTaskId = (string) $updProp['committed_task_id'];
                            $prevApp = is_array($updProp['prev_applied'] ?? null) ? $updProp['prev_applied'] : [];
                            $choice = (string) ($updProp['schedule_choice'] ?? 'date');

                            if ($choice === 'skip') {
                                if (($prevApp['operation_kind'] ?? '') === 'created_new') {
                                    $remRes = $this->planService->removeTask($studentId, [
                                        'task_id'           => $committedTaskId,
                                        'action'            => 'cancel',
                                        'expected_revision' => $runningPlannerRevision,
                                    ]);
                                    $runningPlannerRevision = (int) ($remRes['revision'] ?? $runningPlannerRevision);
                                }
                                unset($opRecord['progress']['applied_by_proposal'][$pid]);
                            } else {
                                $isUnscheduled = ($choice === 'unscheduled');
                                $targetDate = $isUnscheduled ? null : (string) $updProp['scheduled_date'];
                                $isUntimed = !empty($updProp['is_untimed']);
                                $estMins = $isUntimed ? null : max(5, (int) ($updProp['estimated_minutes'] ?? 30));

                                $updRes = $this->planService->updateTask($studentId, [
                                    'task_id'              => $committedTaskId,
                                    'title'                => (string) $updProp['title'],
                                    'subject'              => (string) $updProp['subject'],
                                    'is_unscheduled'       => $isUnscheduled,
                                    'schedule_mode'        => $isUnscheduled ? 'unscheduled' : 'scheduled',
                                    'new_date'             => $targetDate,
                                    'target_date'          => $targetDate,
                                    'date'                 => $targetDate,
                                    'is_untimed'           => $isUntimed,
                                    'duration'             => $estMins,
                                    'completion_criterion' => (string) ($updProp['completion_criterion'] ?: 'Complete weekly review adjustment.'),
                                    'expected_revision'    => $runningPlannerRevision,
                                ]);
                                $runningPlannerRevision = (int) ($updRes['revision'] ?? $runningPlannerRevision);
                                $reconciledUpdatedTaskIds[] = $committedTaskId;

                                $opRecord['progress']['applied_by_proposal'][$pid] = [
                                    'proposal_id'          => $pid,
                                    'proposal_type'        => (string) $updProp['proposal_type'],
                                    'operation_kind'       => (string) ($prevApp['operation_kind'] ?? 'created_new'),
                                    'reconciled_updated'   => true,
                                    'task_id'              => (string) ($updRes['task']['id'] ?? $committedTaskId),
                                    'title'                => (string) ($updRes['task']['title'] ?? $updProp['title']),
                                    'subject'              => (string) ($updRes['task']['subject'] ?? $updProp['subject']),
                                    'scheduled_date'       => $updRes['task']['scheduled_date'] ?? $targetDate,
                                    'is_unscheduled'       => !empty($updRes['task']['is_unscheduled']),
                                    'duration_minutes'     => $isUntimed ? 0 : (int) $estMins,
                                    'is_untimed'           => $isUntimed,
                                    'completion_criterion' => (string) ($updProp['completion_criterion'] ?? ''),
                                    'target_week_key'      => $nextWeekKey,
                                    'applied_at'           => $prevApp['applied_at'] ?? current_time('mysql'),
                                    'updated_at'           => current_time('mysql'),
                                ];
                            }

                            $opRecord['last_planner_revision'] = $runningPlannerRevision;
                            $ledger[$effectiveOpActionId] = $opRecord;
                            $reviewRecord = $this->persistReviewRow(
                                $studentId,
                                $weekBounds,
                                $reviewRecord,
                                [
                                    'action_ledger_json' => wp_json_encode($ledger),
                                    'updated_at'         => current_time('mysql'),
                                ]
                            );
                        }
                    }

                    // 6b. Apply remaining selected proposals (for initial run, identical retry, `apply_edits`, or `keep_committed` / `keep_committed_finish_remaining`)
                    foreach ($selectedToApply as $prop) {
                        $pid = (string) $prop['proposal_id'];
                        if (isset($opRecord['progress']['applied_by_proposal'][$pid])) {
                            continue;
                        }

                        $pType = (string) $prop['proposal_type'];
                        $choice = (string) $prop['schedule_choice'];
                        $isUnscheduled = ($choice === 'unscheduled');
                        $targetDate = $isUnscheduled ? null : (string) $prop['scheduled_date'];
                        $isUntimed = !empty($prop['is_untimed']);
                        $estMins = $isUntimed ? null : max(5, (int) ($prop['estimated_minutes'] ?? 30));
                        $targetTaskId = !empty($prop['target_task_id']) ? (string) $prop['target_task_id'] : null;

                        $appliedEntry = null;

                        if ($targetTaskId !== null && in_array($pType, ['move_task', 'reduce_scope', 'rebalance_availability'], true)) {
                            $updRes = $this->planService->updateTask($studentId, [
                                'task_id'           => $targetTaskId,
                                'title'             => (string) $prop['title'],
                                'subject'           => (string) $prop['subject'],
                                'is_unscheduled'    => $isUnscheduled,
                                'schedule_mode'     => $isUnscheduled ? 'unscheduled' : 'scheduled',
                                'new_date'          => $targetDate,
                                'target_date'       => $targetDate,
                                'date'              => $targetDate,
                                'is_untimed'        => $isUntimed,
                                'duration'          => $estMins,
                                'expected_revision' => $runningPlannerRevision,
                            ]);
                            $runningPlannerRevision = (int) ($updRes['revision'] ?? $runningPlannerRevision);
                            $appliedEntry = [
                                'proposal_id'          => $pid,
                                'proposal_type'        => $pType,
                                'operation_kind'       => 'updated_existing',
                                'task_id'              => (string) ($updRes['task']['id'] ?? $targetTaskId),
                                'title'                => (string) ($updRes['task']['title'] ?? $prop['title']),
                                'subject'              => (string) ($updRes['task']['subject'] ?? $prop['subject']),
                                'scheduled_date'       => $updRes['task']['scheduled_date'] ?? $targetDate,
                                'is_unscheduled'       => !empty($updRes['task']['is_unscheduled']),
                                'duration_minutes'     => $isUntimed ? 0 : (int) $estMins,
                                'is_untimed'           => $isUntimed,
                                'completion_criterion' => (string) ($prop['completion_criterion'] ?? ''),
                                'target_week_key'      => $nextWeekKey,
                                'applied_at'           => current_time('mysql'),
                            ];
                        } else {
                            $taskActionId = 'wr_plan_' . substr(hash('sha256', $studentId . ':' . $effectiveOpActionId . ':' . $pid), 0, 28);
                            $createRes = $this->planService->createTask($studentId, [
                                'title'                     => (string) $prop['title'],
                                'subject'                   => (string) $prop['subject'],
                                'chapter'                   => (string) ($prop['chapter'] ?? ''),
                                'task_type'                 => (string) ($prop['task_type'] ?? 'Practice'),
                                'is_unscheduled'            => $isUnscheduled,
                                'schedule_mode'             => $isUnscheduled ? 'unscheduled' : 'scheduled',
                                'date'                      => $targetDate,
                                'is_untimed'                => $isUntimed,
                                'duration'                  => $estMins,
                                'completion_criterion'      => (string) ($prop['completion_criterion'] ?: 'Complete weekly review adjustment.'),
                                'origin'                    => 'weekly_review',
                                'source'                    => !empty($prop['lesson_id']) ? 'lesson' : 'weekly_review',
                                'source_id'                 => !empty($prop['lesson_id']) ? (int) $prop['lesson_id'] : null,
                                'review_item_uid'           => $pid,
                                'weekly_review_proposal_id' => $pid,
                                'weekly_review_week_key'    => $weekKey,
                                'action_id'                 => $taskActionId,
                                'expected_revision'         => $runningPlannerRevision,
                            ]);
                            $runningPlannerRevision = (int) ($createRes['revision'] ?? $runningPlannerRevision);
                            $appliedEntry = [
                                'proposal_id'          => $pid,
                                'proposal_type'        => $pType,
                                'operation_kind'       => 'created_new',
                                'task_id'              => (string) ($createRes['task']['id'] ?? ''),
                                'title'                => (string) ($createRes['task']['title'] ?? $prop['title']),
                                'subject'              => (string) ($createRes['task']['subject'] ?? $prop['subject']),
                                'scheduled_date'       => $createRes['task']['scheduled_date'] ?? $targetDate,
                                'is_unscheduled'       => !empty($createRes['task']['is_unscheduled']),
                                'duration_minutes'     => $isUntimed ? 0 : (int) $estMins,
                                'is_untimed'           => $isUntimed,
                                'completion_criterion' => (string) ($prop['completion_criterion'] ?: 'Complete weekly review adjustment.'),
                                'target_week_key'      => $nextWeekKey,
                                'applied_at'           => current_time('mysql'),
                            ];
                        }

                        $opRecord['progress']['applied_by_proposal'][$pid] = $appliedEntry;
                        $opRecord['last_planner_revision'] = $runningPlannerRevision;
                        $ledger[$effectiveOpActionId] = $opRecord;

                        $reviewRecord = $this->persistReviewRow(
                            $studentId,
                            $weekBounds,
                            $reviewRecord,
                            [
                                'action_ledger_json' => wp_json_encode($ledger),
                                'updated_at'         => current_time('mysql'),
                            ]
                        );

                        $mutationsThisRun++;
                        if ($mutationsThisRun === 1) {
                            $this->triggerFailureCheckpointIfArmed($studentId, 'after_first_planner_mutation', [
                                'action_id'   => $effectiveOpActionId,
                                'proposal_id' => $pid,
                            ]);
                        }
                    }
                } catch (StalePlannerConflictException $pEx) {
                    $freshPlannerInfo = $this->fetchRawPlannerState($studentId);
                    $freshPlannerData = is_array($freshPlannerInfo['data'] ?? null) ? $freshPlannerInfo['data'] : [];
                    $freshRev = (int) ($freshPlannerInfo['revision'] ?? 0);
                    $freshComparison = $this->buildPlanComparison($studentId, $weekBounds, $mergedProposals, $freshPlannerData, $freshRev);
                    throw new WeeklyReviewConflictException(
                        'Your study plan changed while applying adjustments. Review the refreshed plan comparison and retry.',
                        'planner_revision_conflict',
                        [
                            'current_planner_revision' => $freshRev,
                            'plan_comparison'          => $freshComparison,
                            'workspace'                => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'step' => 3, 'can_edit' => true]),
                        ],
                        409
                    );
                }
            }

            // 7. Failure checkpoint immediately before final review completion save
            $this->triggerFailureCheckpointIfArmed($studentId, 'before_final_review_save', [
                'action_id' => $effectiveOpActionId,
            ]);

            // 8. Finalize review status, freeze Step 1 evidence snapshot on completion, and mark ledger entry completed
            $freshAfterInfo = $this->fetchRawPlannerState($studentId);
            $freshAfterData = is_array($freshAfterInfo['data'] ?? null) ? $freshAfterInfo['data'] : [];
            $finalPlannerRev = (int) ($freshAfterInfo['revision'] ?? $runningPlannerRevision);

            $newlyApplied = array_values($opRecord['progress']['applied_by_proposal'] ?? []);
            $existingApplied = is_array($reviewRecord['applied_adjustments'] ?? null) ? $reviewRecord['applied_adjustments'] : [];
            $combinedAppliedByProp = [];
            foreach ($existingApplied as $ea) {
                if (is_array($ea) && !empty($ea['proposal_id'])) {
                    $combinedAppliedByProp[(string) $ea['proposal_id']] = $ea;
                }
            }
            foreach ($newlyApplied as $na) {
                if (is_array($na) && !empty($na['proposal_id'])) {
                    $combinedAppliedByProp[(string) $na['proposal_id']] = $na;
                }
            }
            $allAppliedList = array_values($combinedAppliedByProp);

            $now = current_time('mysql');
            $nextVersion = $currentVersion + 1;
            $targetReviewStatus = ($completeReview || $completeWithoutChanges) ? 'completed' : 'draft';
            $completedAt = ($targetReviewStatus === 'completed')
                ? ($reviewRecord['completed_at'] ?: $now)
                : $reviewRecord['completed_at'];

            // Freeze Step 1 evidence snapshot when completing the review (preserving historical reviewed evidence)
            $frozenSnapshot = $reviewRecord['evidence_snapshot'];
            if ($targetReviewStatus === 'completed' && empty($frozenSnapshot)) {
                $frozenSnapshot = $step1Evidence;
            }

            $remainingOpsStatus = 'completed_all';
            $reconcileExplanation = null;
            if ($resumingInProgress && $reconcileResolution !== '') {
                if ($reconcileResolution === 'apply_edits') {
                    $remainingOpsStatus = 'applied_edits_and_finished_remaining';
                    $reconcileExplanation = 'Updated already-committed task details in place (preserving task IDs) and completed remaining selected adjustments.';
                } elseif ($reconcileResolution === 'keep_committed_cancel_remaining') {
                    $remainingOpsStatus = 'cancelled_remaining';
                    $reconcileExplanation = 'Preserved already-committed task details from your original request and cancelled remaining unapplied adjustments.';
                } else {
                    $remainingOpsStatus = 'finished_original';
                    $reconcileExplanation = 'Preserved already-committed task details from your original request and finished applying the remaining original selected adjustments.';
                }
            }

            $isEditedReconcile = ($resumingInProgress && !$isIdenticalRetry && (!hash_equals($inProgHash, $payloadHash) || $reconcileResolution === 'apply_edits'));
            $reconcileOpActionId = $isEditedReconcile
                ? (($actionId !== $effectiveOpActionId) ? $actionId : ($effectiveOpActionId . '_reconcile_' . substr($payloadHash, 0, 8)))
                : null;

            $committedSummary = [
                'review_status'               => $targetReviewStatus,
                'complete_without_changes'    => ($completeWithoutChanges || empty($newlyApplied)),
                'applied_count'               => count($newlyApplied),
                'applied_adjustments'         => $newlyApplied,
                'reconciled_updated_task_ids' => $reconciledUpdatedTaskIds,
                'planner_revision'            => $finalPlannerRev,
                'resumed_partial'             => $resumingInProgress,
                'original_action_id'          => $effectiveOpActionId,
                'reconcile_operation_id'      => $reconcileOpActionId,
                'reconcile_resolution'        => $reconcileResolution !== '' ? $reconcileResolution : null,
                'remaining_operations_status' => $remainingOpsStatus,
                'reconciliation_explanation'  => $reconcileExplanation,
            ];

            // Preserve original request identity (`payload_hash` and `drafts`) on `$ledger[$effectiveOpActionId]`;
            // record edited reconciliation under a separately identifiable operation `$ledger[$reconcileOpActionId]`.
            $ledger[$effectiveOpActionId] = [
                'op'                       => 'apply_adjustments',
                'state'                    => $isEditedReconcile ? 'reconciled' : 'completed',
                'payload_hash'             => $inProgHash !== '' ? $inProgHash : $effectivePayloadHash,
                'drafts'                   => !empty($inProgOriginalDrafts) ? $inProgOriginalDrafts : $effectiveDrafts,
                'initial_planner_revision' => $opRecord['initial_planner_revision'] ?? $livePlannerRevision,
                'last_planner_revision'    => $finalPlannerRev,
                'reconciled_by_action_id'  => $reconcileOpActionId,
                'reconcile_resolution'     => $reconcileResolution !== '' ? $reconcileResolution : null,
                'version'                  => $nextVersion,
                'committed_at'             => $now,
                'committed_summary'        => $committedSummary,
            ];
            if ($reconcileOpActionId !== null) {
                $ledger[$reconcileOpActionId] = [
                    'op'                   => 'apply_adjustments_reconcile',
                    'state'                => 'completed',
                    'payload_hash'         => $payloadHash,
                    'drafts'               => $effectiveDrafts,
                    'reconciled_action_id' => $effectiveOpActionId,
                    'resolution'           => $reconcileResolution,
                    'version'              => $nextVersion,
                    'committed_at'         => $now,
                    'committed_summary'    => $committedSummary,
                ];
            } elseif ($actionId !== $effectiveOpActionId) {
                $ledger[$actionId] = [
                    'op'                   => 'apply_adjustments_reconcile',
                    'state'                => 'completed',
                    'payload_hash'         => $payloadHash,
                    'reconciled_action_id' => $effectiveOpActionId,
                    'resolution'           => $reconcileResolution,
                    'version'              => $nextVersion,
                    'committed_at'         => $now,
                    'committed_summary'    => $committedSummary,
                ];
            }
            $ledger = $this->trimCompletedLedgerEntries($ledger);

            $this->persistReviewRow(
                $studentId,
                $weekBounds,
                $reviewRecord,
                [
                    'review_status'            => $targetReviewStatus,
                    'current_step'             => 3,
                    'proposals_draft_json'     => wp_json_encode($effectiveDrafts),
                    'applied_adjustments_json' => wp_json_encode($allAppliedList),
                    'evidence_snapshot_json'   => $frozenSnapshot !== null ? wp_json_encode($frozenSnapshot) : null,
                    'action_ledger_json'       => wp_json_encode($ledger),
                    'version'                  => $nextVersion,
                    'completed_at'             => $completedAt,
                    'updated_at'               => $now,
                ]
            );

            $workspaceOut = $this->getWorkspaceEnvelope($studentId, [
                'week_key' => $weekKey,
                'view'     => $targetReviewStatus === 'completed' ? 'detail' : 'workspace',
                'step'     => 3,
                'can_edit' => true,
            ]);

            if ($targetReviewStatus === 'completed' && class_exists(\CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::class)) {
                try {
                    \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::recordWinEvent($studentId, [
                        'source_tool'        => 'weekly_review',
                        'source_event'       => 'weekly_review_completed',
                        'event_key'          => "weekly_review_completed_{$studentId}_{$weekKey}",
                        'win_type'           => 'reflection',
                        'category'           => 'REVIEW',
                        'title'              => 'Completed Weekly Review (' . ($weekBounds['label'] ?? $weekKey) . ')',
                        'description'        => count($allAppliedList) > 0
                            ? sprintf('Reviewed weekly evidence and applied %d plan adjustment%s.', count($allAppliedList), count($allAppliedList) === 1 ? '' : 's')
                            : 'Reviewed weekly evidence and completed reflection.',
                        'xp_earned'          => 0,
                        'created_at'         => $completedAt ?: $now,
                        'evidence_reference' => 'Weekly Review ' . $weekKey,
                        'metadata'           => [
                            'week_key'       => $weekKey,
                            'review_version' => $nextVersion,
                            'applied_count'  => count($allAppliedList),
                            'study_date'     => substr((string) ($completedAt ?: $now), 0, 10),
                        ],
                    ]);
                } catch (\Throwable $winEx) {
                    // Non-fatal
                }
            }

            return [
                'status'            => 'ok',
                'idempotent_replay' => false,
                'action_id'         => $actionId,
                'version'           => $nextVersion,
                'summary'           => $committedSummary,
                'apply_summary'     => $committedSummary,
                'workspace'         => $workspaceOut,
            ];
        });
    }

    /**
     * Add an explicit dated amendment to a completed review (`POST /refocus/weekly-review/amend`),
     * preserving the original completed reflection, frozen `evidence_snapshot_json`, and any shared mentor snapshot.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function amendCompletedReview(int $studentId, array $payload): array
    {
        $actionId = $this->requireValidActionId($payload);
        $expectedVersion = $this->requireExpectedVersion($payload);
        $weekBounds = $this->resolveWeekBounds($studentId, isset($payload['week_key']) ? (string) $payload['week_key'] : null);
        $weekKey = $weekBounds['week_key'];

        $note = mb_substr(trim(sanitize_textarea_field((string) ($payload['note'] ?? ($payload['amendment_note'] ?? '')))), 0, 2000);
        if ($note === '') {
            throw new InvalidArgumentException('Please enter an amendment note.');
        }

        return $this->withStudentWeeklyReviewLock($studentId, function () use (
            $studentId, $actionId, $expectedVersion, $weekBounds, $weekKey, $note
        ) {
            $rawPlannerInfo = $this->fetchRawPlannerState($studentId);
            $rawPlannerData = is_array($rawPlannerInfo['data'] ?? null) ? $rawPlannerInfo['data'] : [];
            $reviewRecord = $this->loadReviewRowReadOnly($studentId, $weekBounds, $rawPlannerData);

            $payloadHash = hash('sha256', (string) wp_json_encode([
                'op'       => 'amend_completed_review',
                'week_key' => $weekKey,
                'note'     => $note,
            ]));

            $replay = $this->checkReviewActionLedger($studentId, $reviewRecord, $actionId, $payloadHash, $weekKey);
            if ($replay !== null) {
                return $replay;
            }

            if ($reviewRecord['review_status'] !== 'completed') {
                throw new InvalidArgumentException('Only a completed weekly review can be amended.');
            }

            $currentVersion = (int) $reviewRecord['version'];
            if ($expectedVersion !== $currentVersion) {
                throw new WeeklyReviewConflictException(
                    'This weekly review was updated in another tab or session. Review the latest state and retry.',
                    'version_conflict',
                    [
                        'current_version' => $currentVersion,
                        'workspace'       => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'view' => 'detail', 'can_edit' => true]),
                    ],
                    409
                );
            }

            $now = current_time('mysql');
            $nextVersion = $currentVersion + 1;
            $amendments = is_array($reviewRecord['amendments'] ?? null) ? $reviewRecord['amendments'] : [];
            $amendmentEntry = [
                'amendment_id'   => 'amd_' . substr(hash('sha256', $studentId . ':' . $weekKey . ':' . $actionId), 0, 16),
                'action_id'      => $actionId,
                'note'           => $note,
                'amendment_note' => $note,
                'created_at'     => $now,
            ];
            $amendments[] = $amendmentEntry;

            $ledger = $reviewRecord['action_ledger'];
            $ledger[$actionId] = [
                'op'                => 'amend_completed_review',
                'state'             => 'completed',
                'payload_hash'      => $payloadHash,
                'version'           => $nextVersion,
                'committed_at'      => $now,
                'committed_summary' => $amendmentEntry,
            ];
            $ledger = $this->trimCompletedLedgerEntries($ledger);

            $this->persistReviewRow(
                $studentId,
                $weekBounds,
                $reviewRecord,
                [
                    'amendments_json'    => wp_json_encode($amendments),
                    'action_ledger_json' => wp_json_encode($ledger),
                    'version'            => $nextVersion,
                    'updated_at'         => $now,
                ]
            );

            return [
                'status'            => 'ok',
                'idempotent_replay' => false,
                'action_id'         => $actionId,
                'version'           => $nextVersion,
                'amendment'         => $amendmentEntry,
                'workspace'         => $this->getWorkspaceEnvelope($studentId, [
                    'week_key' => $weekKey,
                    'view'     => 'detail',
                    'can_edit' => true,
                ]),
            ];
        });
    }

    /**
     * Build mentorship state read-only for the student workspace:
     * - Separate `mentorship_status`: `not_shared` / `awaiting_feedback` / `feedback_available` / `discussion_closed`
     * - Assigned mentor details or honest unassigned state (`"No mentor assigned"`)
     * - Preview of exact snapshot to be shared (with opt-in reflection & distraction-note privacy controls)
     * - Enriched mentor feedback proposals with pre-application plan comparison and `Accept` / `Edit` / `Discuss` / `Skip` states
     *
     * @param array<string, mixed> $reviewRecord
     * @param array<string, mixed> $rawPlannerData
     * @return array<string, mixed>
     */
    protected function buildMentorshipStateReadOnly(
        int $studentId,
        string $weekKey,
        array $reviewRecord,
        array $rawPlannerData
    ): array {
        $assignedMentor = $this->mentorService->getAssignedMentorForStudent($studentId);
        $latestShare = $this->mentorRepo->getLatestShareForStudentWeek($studentId, $weekKey);
        $feedbackRows = $this->mentorRepo->listFeedbackForStudentWeek($studentId, $weekKey);
        $liveLookup = $this->buildLivePlannerTaskLookup($rawPlannerData);

        $isRetrievableByCurrentMentor = false;
        if ($latestShare !== null && $assignedMentor !== null) {
            $check = $this->mentorRepo->getShareForAssignedMentor(
                (int) $latestShare['id'],
                (int) $assignedMentor['mentor_id'],
                $studentId
            );
            $isRetrievableByCurrentMentor = ($check !== null);
        }

        // Compute effective mentorship_status (strictly separate from review_status)
        $mentorshipStatus = 'not_shared';
        if ($latestShare !== null && $isRetrievableByCurrentMentor) {
            $discStatus = (string) ($latestShare['discussion_status'] ?? '');
            if ($discStatus === 'discussion_closed' || ($reviewRecord['mentorship_status'] ?? '') === 'discussion_closed') {
                $mentorshipStatus = 'discussion_closed';
            } elseif (!empty($feedbackRows) && $discStatus !== 'awaiting_feedback') {
                $mentorshipStatus = 'feedback_available';
            } elseif (!empty($feedbackRows) && ($reviewRecord['mentorship_status'] ?? '') === 'feedback_available') {
                $mentorshipStatus = 'feedback_available';
            } else {
                $mentorshipStatus = 'awaiting_feedback';
            }
        }

        $weekBounds = $this->resolveWeekBounds($studentId, $weekKey);
        $plannerRev = 0;
        if (isset($rawPlannerData['revision']) && is_numeric($rawPlannerData['revision'])) {
            $plannerRev = (int) $rawPlannerData['revision'];
        }

        $enrichedFeedback = [];
        foreach ($feedbackRows as $fb) {
            $fbId = (int) ($fb['id'] ?? 0);
            $fbVersion = max(1, (int) ($fb['feedback_version'] ?? 1));
            $decisions = is_array($fb['student_decisions'] ?? null) ? $fb['student_decisions'] : [];
            $enrichedProposals = [];
            foreach (($fb['proposals'] ?? []) as $mp) {
                if (!is_array($mp)) {
                    continue;
                }
                $mpId = (string) ($mp['proposal_id'] ?? 'mp_1');
                $dec = is_array($decisions[$mpId] ?? null) ? $decisions[$mpId] : null;
                $liveTask = $this->locateMentorProposalTaskInPlanner(
                    $studentId,
                    $fbId,
                    $fbVersion,
                    $mpId,
                    $dec,
                    $liveLookup
                );
                $linkedTaskId = $liveTask !== null
                    ? (string) $liveTask['id']
                    : (string) ($dec['task_id'] ?? ($fb['added_task_id'] ?? ''));

                $targetDate = !empty($mp['target_date']) ? (string) $mp['target_date'] : $weekBounds['next_monday_date'];
                $mpUntimed = !empty($mp['is_untimed']);
                $mpDur = $mpUntimed ? 0 : max(5, (int) ($mp['duration_minutes'] ?? 30));

                $effectiveTitle = $liveTask !== null
                    ? (string) ($liveTask['title'] ?? ($dec['edited_title'] ?? $mp['title']))
                    : (string) ($dec['edited_title'] ?? $mp['title']);
                $effectiveSubject = $liveTask !== null
                    ? (string) ($liveTask['subject'] ?? ($mp['subject'] ?? 'General'))
                    : (string) ($mp['subject'] ?? 'General');
                $effectiveUntimed = $liveTask !== null
                    ? (!empty($liveTask['is_untimed']) || (int) ($liveTask['duration'] ?? 0) <= 0)
                    : (array_key_exists('is_untimed', $dec ?? []) ? !empty($dec['is_untimed']) : $mpUntimed);
                $effectiveDur = $effectiveUntimed
                    ? null
                    : ($liveTask !== null
                        ? (int) ($liveTask['duration'] ?? $mpDur)
                        : (int) ($dec['edited_duration'] ?? $mpDur));
                $effectiveChoice = $liveTask !== null
                    ? (!empty($liveTask['is_unscheduled']) ? 'unscheduled' : 'date')
                    : (string) ($dec['schedule_choice'] ?? 'date');
                $effectiveSchedDate = $liveTask !== null
                    ? ($liveTask['scheduled_date'] ?? null)
                    : (string) ($dec['scheduled_date'] ?? $targetDate);

                // Build explicit pre-application plan comparison for this mentor proposal
                $syntheticProposal = [[
                    'proposal_id'       => $mpId,
                    'proposal_type'     => (string) ($mp['action_type'] ?? 'add_practice'),
                    'title'             => $effectiveTitle,
                    'subject'           => $effectiveSubject,
                    'is_untimed'        => $effectiveUntimed,
                    'estimated_minutes' => $effectiveDur,
                    'schedule_choice'   => $effectiveChoice,
                    'scheduled_date'    => $effectiveSchedDate,
                    'selected'          => true,
                    'already_applied'   => false,
                    'provenance_label'  => 'Mentor-proposed action',
                ]];
                $mpComparison = $this->buildPlanComparison($studentId, $weekBounds, $syntheticProposal, $rawPlannerData, $plannerRev);

                $mp['feedback_id'] = $fbId;
                $mp['feedback_version'] = $fbVersion;
                $mp['proposal_identity_key'] = sprintf('stu_%d:fb_%d:v_%d:prop_%s', $studentId, $fbId, $fbVersion, $mpId);
                $mp['already_applied'] = ($liveTask !== null);
                $mp['decision'] = $dec['decision'] ?? ($liveTask !== null ? 'accepted' : 'pending');
                $mp['decided_at'] = $dec['decided_at'] ?? ($fb['added_at'] ?? null);
                $mp['decision_history'] = is_array($dec['decision_history'] ?? null) ? $dec['decision_history'] : [];
                $mp['scheduled_task_id'] = $liveTask !== null ? (string) $liveTask['id'] : ($linkedTaskId !== '' ? $linkedTaskId : null);
                $mp['scheduled_task_url'] = ($mp['scheduled_task_id'] !== null)
                    ? $this->buildExistingTaskDestinationUrl(
                        (string) $mp['scheduled_task_id'],
                        $liveTask['scheduled_date'] ?? $targetDate,
                        !empty($liveTask['is_unscheduled']),
                        $weekBounds['student_today'],
                        $weekBounds['next_week_key']
                    )
                    : null;
                $mp['plan_comparison'] = $mpComparison;
                $enrichedProposals[] = $mp;
            }
            $fb['proposals'] = $enrichedProposals;
            $enrichedFeedback[] = $fb;
        }

        $defaultSharePreview = $this->buildShareableSnapshotData(
            $studentId,
            $weekBounds,
            $reviewRecord,
            $rawPlannerData,
            $assignedMentor,
            [
                'include_reflections'       => false,
                'include_distraction_notes' => false,
                'mentor_question'           => (string) ($reviewRecord['reflection']['mentor_question'] ?? ''),
            ]
        );

        return [
            'mentorship_status'          => $mentorshipStatus,
            'mentorship_status_label'    => self::MENTORSHIP_STATUS_LABELS[$mentorshipStatus] ?? 'Not shared',
            'has_assigned_mentor'        => ($assignedMentor !== null),
            'assigned_mentor'            => $assignedMentor,
            'mentor_id'                  => $assignedMentor['mentor_id'] ?? null,
            'mentor_name'                => $assignedMentor['mentor_name'] ?? null,
            'unassigned_notice'          => ($assignedMentor === null)
                ? 'No mentor assigned. You can complete your weekly review and apply next-week adjustments independently.'
                : null,
            'honest_no_mentor_notice'    => ($assignedMentor === null)
                ? 'No mentor assigned. You can complete your weekly review and apply next-week adjustments independently.'
                : null,
            'is_shared'                  => ($latestShare !== null && $isRetrievableByCurrentMentor),
            'shared_review'              => ($latestShare !== null && $isRetrievableByCurrentMentor) ? $latestShare : null,
            'shared_snapshot'            => ($latestShare !== null && $isRetrievableByCurrentMentor) ? $latestShare : null,
            'share_preview'              => $defaultSharePreview,
            'feedback_items'             => $enrichedFeedback,
            'feedback_history'           => $enrichedFeedback,
            'latest_feedback'            => $enrichedFeedback[0] ?? null,
            'discussion_thread'          => ($latestShare !== null && $isRetrievableByCurrentMentor)
                ? array_map(static function (array $msg): array {
                    $msg['author_name'] = $msg['sender_name'] ?? ($msg['author_name'] ?? 'User');
                    $msg['author_role'] = $msg['sender_role'] ?? ($msg['author_role'] ?? 'student');
                    return $msg;
                }, $latestShare['discussion_thread'] ?? [])
                : [],
            'default_privacy_flags'      => [
                'include_reflections'       => false,
                'include_distraction_notes' => false,
            ],
        ];
    }

    /**
     * Build the exact server-side shareable snapshot and immutable `snapshot_hash` binding
     * used for both the preview modal (`getSharePreview`) and share submission (`shareWithMentor`).
     *
     * @param array<string, mixed>      $weekBounds
     * @param array<string, mixed>      $reviewRecord
     * @param array<string, mixed>      $rawPlannerData
     * @param array<string, mixed>|null $assignedMentor
     * @param array<string, mixed>      $options
     * @return array<string, mixed>
     */
    protected function buildShareableSnapshotData(
        int $studentId,
        array $weekBounds,
        array $reviewRecord,
        array $rawPlannerData,
        ?array $assignedMentor,
        array $options = []
    ): array {
        $weekKey = (string) $weekBounds['week_key'];
        $reviewVersion = (int) ($reviewRecord['version'] ?? 1);
        $reviewStatus = (string) ($reviewRecord['review_status'] ?? 'not_started');
        $recipientMentorId = $assignedMentor !== null ? (int) $assignedMentor['mentor_id'] : null;
        $recipientMentorName = $assignedMentor['mentor_name'] ?? null;

        $includeReflections = !empty($options['include_reflections']);
        $includeDistractionNotes = !empty($options['include_distraction_notes']);
        $privacyFlags = [
            'include_reflections'       => $includeReflections,
            'include_distraction_notes' => $includeDistractionNotes,
        ];

        $refl = is_array($reviewRecord['reflection'] ?? null) ? $reviewRecord['reflection'] : [];
        $mentorQuestion = array_key_exists('mentor_question', $options)
            ? mb_substr(trim(sanitize_textarea_field((string) $options['mentor_question'])), 0, 1500)
            : (string) ($refl['mentor_question'] ?? '');

        $step1 = ($reviewStatus === 'completed' && !empty($reviewRecord['evidence_snapshot']))
            ? $reviewRecord['evidence_snapshot']
            : $this->buildStep1Evidence($studentId, $weekBounds, $rawPlannerData);

        if (!$includeDistractionNotes && isset($step1['contextual_evidence']['focus_blocks'])
            && is_array($step1['contextual_evidence']['focus_blocks'])
        ) {
            foreach ($step1['contextual_evidence']['focus_blocks'] as &$fb) {
                if (is_array($fb)) {
                    unset($fb['distraction_notes'], $fb['quick_note']);
                }
            }
            unset($fb);
        }

        $appliedAdjs = is_array($reviewRecord['applied_adjustments'] ?? null) ? $reviewRecord['applied_adjustments'] : [];
        $plannedDraftAdjs = [];
        $adjTitles = [];
        foreach ($appliedAdjs as $aa) {
            if (is_array($aa) && !empty($aa['title'])) {
                $adjTitles[] = (string) $aa['title'];
            }
        }
        foreach (($reviewRecord['proposals_draft'] ?? []) as $pd) {
            if (is_array($pd) && !empty($pd['selected']) && (($pd['schedule_choice'] ?? 'skip') !== 'skip')) {
                $plannedDraftAdjs[] = $pd;
                if (empty($appliedAdjs) && !empty($pd['title'])) {
                    $adjTitles[] = (string) $pd['title'];
                }
            }
        }

        $snapshot = [
            'what_worked'         => $includeReflections ? (string) ($refl['what_worked'] ?? '') : '',
            'what_got_in_way'     => $includeReflections ? (string) ($refl['what_got_in_way'] ?? '') : '',
            'what_will_change'    => $includeReflections ? (string) ($refl['what_will_change'] ?? '') : '',
            'blockers'            => $includeReflections ? array_values(is_array($refl['blockers'] ?? null) ? $refl['blockers'] : []) : [],
            'other_blocker_note'  => $includeReflections ? (string) ($refl['other_blocker_note'] ?? '') : '',
            'attached_evidence'   => $includeReflections ? array_values(is_array($refl['attached_evidence'] ?? null) ? $refl['attached_evidence'] : []) : [],
            'amendments'          => $includeReflections ? array_values(is_array($reviewRecord['amendments'] ?? null) ? $reviewRecord['amendments'] : []) : [],
            'adjustments'         => array_slice($adjTitles, 0, 5),
            'applied_adjustments' => $appliedAdjs,
            'planned_adjustments' => $plannedDraftAdjs,
            'mentor_question'     => $mentorQuestion,
            'privacy_flags'       => $privacyFlags,
            'step1_summary'       => [
                'task_outcomes'       => $step1['task_outcomes'],
                'study_time'          => $step1['study_time'],
                'learning_results'    => $step1['learning_results'],
                'contextual_evidence' => $step1['contextual_evidence'],
            ],
            'auto_summary'        => [
                'total_scheduled'  => (int) ($step1['task_outcomes']['total_scheduled'] ?? 0),
                'total_completed'  => (int) ($step1['task_outcomes']['completed_count'] ?? 0),
                'total_unfinished' => (int) ($step1['task_outcomes']['unfinished_count'] ?? 0),
                'total_minutes'    => (int) ($step1['study_time']['timer_recorded_minutes'] ?? 0),
            ],
        ];

        $snapshotHash = hash('sha256', (string) wp_json_encode([
            'week_key'            => $weekKey,
            'review_version'      => $reviewVersion,
            'review_status'       => $reviewStatus,
            'recipient_mentor_id' => $recipientMentorId,
            'privacy_flags'       => $privacyFlags,
            'mentor_question'     => $mentorQuestion,
            'snapshot'            => $snapshot,
        ]));

        return [
            'week_key'              => $weekKey,
            'review_version'        => $reviewVersion,
            'review_status'         => $reviewStatus,
            'recipient_mentor_id'   => $recipientMentorId,
            'recipient_mentor_name' => $recipientMentorName,
            'privacy_flags'         => $privacyFlags,
            'mentor_question'       => $mentorQuestion,
            'snapshot_hash'         => $snapshotHash,
            'preview_token'         => $snapshotHash,
            'snapshot'              => $snapshot,
            'sections'              => [
                'task_outcomes'       => $step1['task_outcomes'],
                'study_time'          => $step1['study_time'],
                'learning_results'    => $step1['learning_results'],
                'contextual_evidence' => $step1['contextual_evidence'],
                'reflections'         => [
                    'included'           => $includeReflections,
                    'what_worked'        => $snapshot['what_worked'],
                    'what_got_in_way'    => $snapshot['what_got_in_way'],
                    'what_will_change'   => $snapshot['what_will_change'],
                    'blockers'           => $snapshot['blockers'],
                    'other_blocker_note' => $snapshot['other_blocker_note'],
                    'attached_evidence'  => $snapshot['attached_evidence'],
                ],
                'adjustments'         => [
                    'titles'              => $snapshot['adjustments'],
                    'applied_adjustments' => $appliedAdjs,
                    'planned_adjustments' => $plannedDraftAdjs,
                ],
                'mentor_question'     => $mentorQuestion,
            ],
        ];
    }

    /**
     * Public endpoint helper to generate an exact server-built shareable snapshot preview
     * bound to `review_version`, `recipient_mentor_id`, `privacy_flags`, and `snapshot_hash`.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function getSharePreview(int $studentId, array $payload = []): array
    {
        $weekBounds = $this->resolveWeekBounds($studentId, isset($payload['week_key']) ? (string) $payload['week_key'] : null);
        $rawPlannerInfo = $this->fetchRawPlannerState($studentId);
        $rawPlannerData = is_array($rawPlannerInfo['data'] ?? null) ? $rawPlannerInfo['data'] : [];
        $reviewRecord = $this->loadReviewRowReadOnly($studentId, $weekBounds, $rawPlannerData);
        $assignedMentor = $this->mentorService->getAssignedMentorForStudent($studentId);

        return $this->buildShareableSnapshotData(
            $studentId,
            $weekBounds,
            $reviewRecord,
            $rawPlannerData,
            $assignedMentor,
            $payload
        );
    }

    /**
     * Student deliberately shares an immutable dated Weekly Review snapshot with their assigned mentor
     * (`POST /refocus/weekly-review/share`), enforcing:
     * - Opt-in personal reflections and default exclusion of distraction notes
     * - Server-side binding to `expected_version` (`review_version`), `expected_mentor_id` (`recipient_mentor_id`),
     *   `privacy_flags`, and `expected_snapshot_hash` (`snapshot_hash`)
     * - Stable `action_id` replay across failure, reload, and retry without creating duplicate share versions
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function shareWithMentor(int $studentId, array $payload): array
    {
        $actionId = $this->requireValidActionId($payload);
        $weekBounds = $this->resolveWeekBounds($studentId, isset($payload['week_key']) ? (string) $payload['week_key'] : null);
        $weekKey = $weekBounds['week_key'];

        $this->triggerFailureCheckpointIfArmed($studentId, 'share_review', $payload);

        $assignedMentor = $this->mentorService->getAssignedMentorForStudent($studentId);
        if ($assignedMentor === null) {
            throw new WeeklyReviewConflictException(
                'No mentor is currently assigned to your account. You can complete your weekly review privately without a mentor.',
                'no_mentor_assigned',
                ['has_assigned_mentor' => false],
                409
            );
        }

        return $this->withStudentWeeklyReviewLock($studentId, function () use (
            $studentId, $payload, $actionId, $weekBounds, $weekKey, $assignedMentor
        ) {
            $mentorId = (int) $assignedMentor['mentor_id'];
            $rawPlannerInfo = $this->fetchRawPlannerState($studentId);
            $rawPlannerData = is_array($rawPlannerInfo['data'] ?? null) ? $rawPlannerInfo['data'] : [];
            $reviewRecord = $this->loadReviewRowReadOnly($studentId, $weekBounds, $rawPlannerData);

            // 1. Check if this share `action_id` already committed on an earlier attempt (before a lost response / reload)
            $existingShare = $this->mentorRepo->findShareByStudentAction($studentId, $actionId);
            if ($existingShare !== null) {
                $storedSnap = is_array($existingShare['snapshot'] ?? null) ? $existingShare['snapshot'] : [];
                $storedFlags = is_array($existingShare['privacy_flags'] ?? null)
                    ? $existingShare['privacy_flags']
                    : (is_array($storedSnap['privacy_flags'] ?? null) ? $storedSnap['privacy_flags'] : []);
                $storedBinding = is_array($storedSnap['share_binding'] ?? null) ? $storedSnap['share_binding'] : [];

                $reqIncludeRefl = !empty($payload['include_reflections']);
                $reqIncludeDist = !empty($payload['include_distraction_notes']);
                $reqQuestion = array_key_exists('mentor_question', $payload)
                    ? mb_substr(trim(sanitize_textarea_field((string) $payload['mentor_question'])), 0, 1500)
                    : (string) ($storedSnap['mentor_question'] ?? '');
                $reqSnapHash = isset($payload['expected_snapshot_hash'])
                    ? trim((string) $payload['expected_snapshot_hash'])
                    : (isset($payload['snapshot_hash']) ? trim((string) $payload['snapshot_hash']) : '');

                $sameSelection = (
                    (string) $existingShare['week_key'] === $weekKey
                    && (int) $existingShare['mentor_id'] === $mentorId
                    && (!empty($storedFlags['include_reflections']) === $reqIncludeRefl)
                    && (!empty($storedFlags['include_distraction_notes']) === $reqIncludeDist)
                    && ((string) ($storedSnap['mentor_question'] ?? '') === $reqQuestion)
                );
                if ($sameSelection && $reqSnapHash !== '' && !empty($storedBinding['snapshot_hash'])) {
                    $sameSelection = hash_equals((string) $storedBinding['snapshot_hash'], $reqSnapHash);
                }

                if (!$sameSelection) {
                    $freshPreview = $this->buildShareableSnapshotData(
                        $studentId,
                        $weekBounds,
                        $reviewRecord,
                        $rawPlannerData,
                        $assignedMentor,
                        $payload
                    );
                    throw new WeeklyReviewConflictException(
                        'Your previous share request already succeeded on the server, and your share selection has since changed. Review the current snapshot preview and submit as an explicit new share.',
                        'action_already_committed_modified_draft',
                        [
                            'shared_review' => $existingShare,
                            'share_preview' => $freshPreview,
                            'workspace'     => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
                        ],
                        409
                    );
                }

                return [
                    'status'            => 'ok',
                    'idempotent_replay' => true,
                    'action_id'         => $actionId,
                    'shared_review'     => $existingShare,
                    'workspace'         => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
                ];
            }

            // 2. Build the authoritative server-side shareable snapshot for the current state & privacy selections
            $livePreview = $this->buildShareableSnapshotData(
                $studentId,
                $weekBounds,
                $reviewRecord,
                $rawPlannerData,
                $assignedMentor,
                $payload
            );

            // 3. Enforce preview bindings server-side (`review_version`, `recipient_mentor_id`, `snapshot_hash`)
            $expectedReviewVersion = $payload['expected_version'] ?? ($payload['expected_review_version'] ?? ($payload['review_version'] ?? null));
            $expectedMentorId = $payload['expected_mentor_id'] ?? ($payload['recipient_mentor_id'] ?? ($payload['mentor_id'] ?? null));
            $expectedSnapshotHash = $payload['expected_snapshot_hash'] ?? ($payload['snapshot_hash'] ?? ($payload['preview_token'] ?? null));

            $staleReason = null;
            if ($expectedReviewVersion === null || $expectedReviewVersion === '' || !is_numeric($expectedReviewVersion)
                || $expectedMentorId === null || $expectedMentorId === '' || !is_numeric($expectedMentorId)
                || !is_string($expectedSnapshotHash) || trim($expectedSnapshotHash) === ''
            ) {
                $staleReason = 'preview_binding_required';
            } elseif ((int) $expectedReviewVersion !== (int) $reviewRecord['version']) {
                $staleReason = 'review_version_changed';
            } elseif ((int) $expectedMentorId !== $mentorId) {
                $staleReason = 'mentor_assignment_changed';
            } elseif (!hash_equals((string) $livePreview['snapshot_hash'], trim($expectedSnapshotHash))) {
                $staleReason = 'snapshot_hash_mismatch';
            }

            if ($staleReason !== null) {
                throw new WeeklyReviewConflictException(
                    'The weekly review, mentor assignment, or selected snapshot content changed since your preview was generated. Review the refreshed snapshot preview before sharing.',
                    'share_preview_stale',
                    [
                        'stale_reason'            => $staleReason,
                        'current_version'         => (int) $reviewRecord['version'],
                        'current_mentor_id'       => $mentorId,
                        'current_snapshot_hash'   => $livePreview['snapshot_hash'],
                        'share_preview'           => $livePreview,
                        'workspace'               => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
                    ],
                    409
                );
            }

            $privacyFlags = $livePreview['privacy_flags'];
            $mentorQuestion = (string) $livePreview['mentor_question'];
            $snapshot = $livePreview['snapshot'];
            $snapshot['share_binding'] = [
                'snapshot_hash'       => $livePreview['snapshot_hash'],
                'review_version'      => (int) $reviewRecord['version'],
                'recipient_mentor_id' => $mentorId,
                'privacy_flags'       => $privacyFlags,
            ];

            $payloadHash = hash('sha256', (string) wp_json_encode([
                'week_key'        => $weekKey,
                'mentor_id'       => $mentorId,
                'privacy_flags'   => $privacyFlags,
                'mentor_question' => $mentorQuestion,
                'snapshot_hash'   => $livePreview['snapshot_hash'],
            ]));

            $isFixture = !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true));
            $initialThread = [];
            if ($mentorQuestion !== '') {
                $initialThread[] = [
                    'message_id'  => 'msg_q_' . substr(hash('sha256', $studentId . ':' . $actionId), 0, 16),
                    'action_id'   => $actionId,
                    'sender_role' => 'student',
                    'sender_id'   => $studentId,
                    'sender_name' => 'Student',
                    'message'     => $mentorQuestion,
                    'created_at'  => current_time('mysql'),
                ];
            }

            $created = $this->mentorRepo->createSharedSnapshot(
                $studentId,
                $mentorId,
                $weekKey,
                $snapshot,
                $actionId,
                $payloadHash,
                $isFixture,
                $privacyFlags,
                'awaiting_feedback',
                $initialThread
            );

            $now = current_time('mysql');
            $nextVersion = ((int) $reviewRecord['version']) + 1;
            $targetReviewStatus = ($reviewRecord['review_status'] === 'not_started') ? 'draft' : $reviewRecord['review_status'];

            $this->persistReviewRow(
                $studentId,
                $weekBounds,
                $reviewRecord,
                [
                    'review_status'     => $targetReviewStatus,
                    'mentorship_status' => 'awaiting_feedback',
                    'version'           => $nextVersion,
                    'updated_at'        => $now,
                ]
            );

            $this->triggerFailureCheckpointIfArmed($studentId, 'after_share_committed', [
                'action_id' => $actionId,
                'share_id'  => $created['share']['id'] ?? null,
            ]);

            return [
                'status'            => 'ok',
                'idempotent_replay' => (bool) $created['replayed'],
                'action_id'         => $actionId,
                'shared_review'     => $created['share'],
                'share_preview'     => $livePreview,
                'workspace'         => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
            ];
        });
    }

    /**
     * Locate an already-applied planner task for a mentor proposal by `(student_id, feedback_id, feedback_version, proposal_id)`
     * across both `student_decisions` and live `power_planner/default` blocks.
     *
     * @param array<string, mixed>|null $existingDecision
     * @param array<string, mixed>      $liveLookup
     * @return array<string, mixed>|null
     */
    protected function locateMentorProposalTaskInPlanner(
        int $studentId,
        int $feedbackId,
        int $feedbackVersion,
        string $proposalId,
        ?array $existingDecision,
        array $liveLookup
    ): ?array {
        $byId = is_array($liveLookup['by_id'] ?? null) ? $liveLookup['by_id'] : [];

        if ($existingDecision !== null) {
            $decTaskId = trim((string) ($existingDecision['task_id'] ?? ($existingDecision['scheduled_task_id'] ?? '')));
            if ($decTaskId !== '' && isset($byId[$decTaskId])) {
                return $byId[$decTaskId];
            }
            foreach (($existingDecision['decision_history'] ?? []) as $hEntry) {
                if (is_array($hEntry)) {
                    $hTid = trim((string) ($hEntry['task_id'] ?? ''));
                    if ($hTid !== '' && isset($byId[$hTid])) {
                        return $byId[$hTid];
                    }
                }
            }
        }

        $proposalIdentityKey = sprintf('stu_%d:fb_%d:v_%d:prop_%s', $studentId, $feedbackId, $feedbackVersion, $proposalId);
        $deterministicTaskActionId = 'wr_mprop_' . substr(hash('sha256', $proposalIdentityKey), 0, 24);

        foreach ($byId as $task) {
            if (!is_array($task)) {
                continue;
            }
            if ((string) ($task['mentor_proposal_key'] ?? '') === $proposalIdentityKey) {
                return $task;
            }
            if ((string) ($task['action_id'] ?? '') === $deterministicTaskActionId) {
                return $task;
            }
            if ((int) ($task['mentor_feedback_id'] ?? 0) === $feedbackId
                && (string) ($task['mentor_proposal_id'] ?? '') === $proposalId
            ) {
                if (empty($task['mentor_feedback_version']) || (int) $task['mentor_feedback_version'] === $feedbackVersion) {
                    return $task;
                }
            }
        }

        return null;
    }

    /**
     * Student responds to a mentor proposal (`Accept` / `Edit` / `Discuss` / `Skip`)
     * (`POST /refocus/weekly-review/mentor-proposal-action`).
     *
     * Identifies applied mentor proposals by `(student_id, feedback_id, feedback_version, proposal_id)`—not only
     * the current request `action_id`:
     * - Repeated acceptance with a fresh `action_id` returns the existing linked task without creating duplicates.
     * - Editing an already-applied proposal updates the existing task in-place via an explicit edit/reconciliation path.
     * - Maintains a durable `decision_history` across all actions on the proposal.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function respondToMentorProposal(int $studentId, array $payload): array
    {
        $actionId = $this->requireValidActionId($payload);
        $feedbackId = (int) ($payload['feedback_id'] ?? 0);
        if ($feedbackId <= 0) {
            throw new InvalidArgumentException('Valid feedback_id is required.');
        }
        $proposalId = trim(sanitize_text_field((string) ($payload['proposal_id'] ?? '')));
        $decision = strtolower(trim((string) ($payload['decision'] ?? '')));
        if (!in_array($decision, ['accept', 'edit', 'discuss', 'skip'], true)) {
            throw new InvalidArgumentException('Invalid decision. Expected accept, edit, discuss, or skip.');
        }

        return $this->withStudentWeeklyReviewLock($studentId, function () use (
            $studentId, $payload, $actionId, $feedbackId, $proposalId, $decision
        ) {
            $fb = $this->mentorRepo->getFeedbackById($feedbackId);
            if ($fb === null) {
                throw new RuntimeException('Mentor feedback record not found.', 404);
            }
            if ((int) $fb['student_id'] !== $studentId) {
                throw new WeeklyReviewConflictException(
                    'Access denied: this mentor feedback belongs to another student.',
                    'forbidden',
                    [],
                    403
                );
            }

            $feedbackVersion = max(1, (int) ($fb['feedback_version'] ?? 1));
            $weekKey = (string) $fb['week_key'];
            $weekBounds = $this->resolveWeekBounds($studentId, $weekKey);
            $proposals = is_array($fb['proposals'] ?? null) ? $fb['proposals'] : [];
            $targetProposal = null;
            foreach ($proposals as $mp) {
                if (is_array($mp) && ($proposalId === '' || (string) ($mp['proposal_id'] ?? '') === $proposalId)) {
                    $targetProposal = $mp;
                    break;
                }
            }
            if ($targetProposal === null) {
                throw new InvalidArgumentException('Specified mentor proposal_id was not found on this feedback record.');
            }
            $effectiveProposalId = (string) $targetProposal['proposal_id'];
            $proposalIdentityKey = sprintf('stu_%d:fb_%d:v_%d:prop_%s', $studentId, $feedbackId, $feedbackVersion, $effectiveProposalId);
            $deterministicTaskActionId = 'wr_mprop_' . substr(hash('sha256', $proposalIdentityKey), 0, 24);

            $decisions = is_array($fb['student_decisions'] ?? null) ? $fb['student_decisions'] : [];
            $existingDecision = is_array($decisions[$effectiveProposalId] ?? null) ? $decisions[$effectiveProposalId] : null;
            $decisionHistory = is_array($existingDecision['decision_history'] ?? null) ? $existingDecision['decision_history'] : [];
            if ($existingDecision !== null && empty($decisionHistory) && !empty($existingDecision['action_id'])) {
                $seedEntry = $existingDecision;
                unset($seedEntry['decision_history']);
                $decisionHistory[] = $seedEntry;
            }

            $editedTitle = isset($payload['title']) && trim((string) $payload['title']) !== ''
                ? mb_substr(trim(sanitize_text_field((string) $payload['title'])), 0, 180)
                : (string) $targetProposal['title'];
            $editedSubject = isset($payload['subject']) && trim((string) $payload['subject']) !== ''
                ? mb_substr(trim(sanitize_text_field((string) $payload['subject'])), 0, 60)
                : (string) ($targetProposal['subject'] ?: 'General');
            $isUntimed = array_key_exists('is_untimed', $payload)
                ? !empty($payload['is_untimed'])
                : !empty($targetProposal['is_untimed']);
            $editedDuration = $isUntimed
                ? 0
                : (isset($payload['duration_minutes']) && is_numeric($payload['duration_minutes'])
                    ? max(5, min(480, (int) $payload['duration_minutes']))
                    : max(5, (int) ($targetProposal['duration_minutes'] ?? 30)));
            $scheduleChoice = isset($payload['schedule_choice']) && in_array($payload['schedule_choice'], ['date', 'unscheduled'], true)
                ? (string) $payload['schedule_choice']
                : 'date';
            $scheduledDate = ($scheduleChoice === 'unscheduled')
                ? null
                : (isset($payload['scheduled_date']) && trim((string) $payload['scheduled_date']) !== ''
                    ? trim((string) $payload['scheduled_date'])
                    : (isset($payload['target_date']) && trim((string) $payload['target_date']) !== ''
                        ? trim((string) $payload['target_date'])
                        : (!empty($targetProposal['target_date']) ? (string) $targetProposal['target_date'] : $weekBounds['next_monday_date'])));
            $discussionNote = isset($payload['discussion_note'])
                ? mb_substr(trim(sanitize_textarea_field((string) $payload['discussion_note'])), 0, 1500)
                : '';

            $payloadHash = hash('sha256', (string) wp_json_encode([
                'feedback_id'      => $feedbackId,
                'feedback_version' => $feedbackVersion,
                'proposal_id'      => $effectiveProposalId,
                'decision'         => $decision,
                'title'            => $editedTitle,
                'subject'          => $editedSubject,
                'is_untimed'       => $isUntimed,
                'duration'         => $editedDuration,
                'schedule_choice'  => $scheduleChoice,
                'scheduled_date'   => $scheduledDate,
                'discussion_note'  => $discussionNote,
            ]));

            $rawPlannerInfo = $this->fetchRawPlannerState($studentId);
            $rawPlannerData = is_array($rawPlannerInfo['data'] ?? null) ? $rawPlannerInfo['data'] : [];
            $livePlannerRev = (int) ($rawPlannerInfo['revision'] ?? 0);
            $liveLookup = $this->buildLivePlannerTaskLookup($rawPlannerData);

            // Locate any existing linked task by `(student_id, feedback_id, feedback_version, proposal_id)`
            $existingLinkedTask = $this->locateMentorProposalTaskInPlanner(
                $studentId,
                $feedbackId,
                $feedbackVersion,
                $effectiveProposalId,
                $existingDecision,
                $liveLookup
            );

            // 1. Check durable `decision_history` for this exact `action_id`
            foreach ($decisionHistory as $histItem) {
                if (!is_array($histItem) || ($histItem['action_id'] ?? '') !== $actionId) {
                    continue;
                }
                if (($histItem['payload_hash'] ?? '') !== $payloadHash) {
                    throw new WeeklyReviewConflictException(
                        'Your previous mentor proposal action already succeeded with different parameters.',
                        'action_already_committed_modified_draft',
                        [
                            'committed_decision' => $histItem,
                            'workspace'          => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
                        ],
                        409
                    );
                }
                return [
                    'status'            => 'ok',
                    'idempotent_replay' => true,
                    'already_applied'   => ($existingLinkedTask !== null),
                    'action_id'         => $actionId,
                    'task_id'           => $existingLinkedTask !== null ? (string) $existingLinkedTask['id'] : ($histItem['task_id'] ?? null),
                    'decision'          => $existingDecision ?? $histItem,
                    'workspace'         => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
                ];
            }

            // 2. If the mentor proposal already has an applied linked task in the planner,
            //    enforce stable proposal identity (`student_id`, `feedback_id`, `feedback_version`, `proposal_id`).
            $createdTaskId = $existingLinkedTask !== null ? (string) $existingLinkedTask['id'] : null;
            $wasAlreadyApplied = ($existingLinkedTask !== null);
            $updatedExistingTask = false;

            if (in_array($decision, ['accept', 'edit'], true)) {
                if ($existingLinkedTask !== null) {
                    $existingIsUnscheduled = !empty($existingLinkedTask['is_unscheduled']);
                    $existingDate = $existingIsUnscheduled ? null : (string) ($existingLinkedTask['scheduled_date'] ?? '');
                    $existingUntimed = !empty($existingLinkedTask['is_untimed']) || (int) ($existingLinkedTask['duration'] ?? 0) <= 0;
                    $existingDur = $existingUntimed ? 0 : (int) ($existingLinkedTask['duration'] ?? 0);
                    $existingTitle = trim((string) ($existingLinkedTask['title'] ?? ''));
                    $existingSubject = trim((string) ($existingLinkedTask['subject'] ?? 'General'));

                    $detailsMatchExisting = (
                        $existingTitle === $editedTitle
                        && $existingSubject === $editedSubject
                        && $existingIsUnscheduled === ($scheduleChoice === 'unscheduled')
                        && $existingDate === $scheduledDate
                        && $existingUntimed === $isUntimed
                        && $existingDur === ($isUntimed ? 0 : $editedDuration)
                    );

                    $reconcileFlag = strtolower(trim((string) ($payload['reconcile_decision'] ?? ($payload['reconcile_resolution'] ?? ''))));
                    $isExplicitEditUpdate = ($decision === 'edit')
                        || !empty($payload['update_existing'])
                        || in_array($reconcileFlag, ['update_existing', 'apply_edits'], true);

                    if ($detailsMatchExisting && ($decision === 'accept' || !$isExplicitEditUpdate)) {
                        // Repeated acceptance (even with a fresh action_id or after a post-task-creation failure before decision save):
                        // Return the existing linked task without creating a duplicate, and ensure decision history is persisted.
                        $now = current_time('mysql');
                        $historyRecord = [
                            'proposal_id'            => $effectiveProposalId,
                            'feedback_id'            => $feedbackId,
                            'feedback_version'       => $feedbackVersion,
                            'proposal_identity_key'  => $proposalIdentityKey,
                            'decision'               => 'accepted',
                            'raw_decision'           => $decision,
                            'action_id'              => $actionId,
                            'payload_hash'           => $payloadHash,
                            'edited_title'           => $editedTitle,
                            'edited_subject'         => $editedSubject,
                            'edited_duration'        => $isUntimed ? null : $editedDuration,
                            'is_untimed'             => $isUntimed,
                            'schedule_choice'        => $scheduleChoice,
                            'scheduled_date'         => $scheduledDate,
                            'task_id'                => $createdTaskId,
                            'scheduled_task_id'      => $createdTaskId,
                            'reused_existing_task'   => true,
                            'decided_at'             => $now,
                        ];
                        $decisionHistory[] = $historyRecord;
                        $decisionEntry = $historyRecord;
                        $decisionEntry['decision_history'] = $decisionHistory;
                        $decisions[$effectiveProposalId] = $decisionEntry;

                        $this->mentorRepo->updateFeedbackDecisions(
                            $feedbackId,
                            $decisions,
                            $createdTaskId,
                            $actionId
                        );

                        return [
                            'status'            => 'ok',
                            'idempotent_replay' => true,
                            'already_applied'   => true,
                            'action_id'         => $actionId,
                            'task_id'           => $createdTaskId,
                            'decision'          => $decisionEntry,
                            'workspace'         => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
                        ];
                    }

                    if (!$detailsMatchExisting && !$isExplicitEditUpdate) {
                        throw new WeeklyReviewConflictException(
                            'This mentor proposal has already been applied to your study plan. To change its title, duration, or schedule, use an explicit edit/update action to update the existing task.',
                            'mentor_proposal_already_applied_modified',
                            [
                                'proposal_id'      => $effectiveProposalId,
                                'existing_task_id' => $createdTaskId,
                                'existing_task'    => $existingLinkedTask,
                                'workspace'        => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
                            ],
                            409
                        );
                    }

                    // Explicit edit/reconciliation of an already-applied mentor proposal:
                    // Enforce planner concurrency guard and update the existing task in-place preserving `task_id`.
                    if (!array_key_exists('expected_planner_revision', $payload)
                        || $payload['expected_planner_revision'] === null
                        || $payload['expected_planner_revision'] === ''
                    ) {
                        throw new InvalidArgumentException('expected_planner_revision is required when updating an applied mentor proposal.');
                    }
                    $expectedPlannerRev = (int) $payload['expected_planner_revision'];
                    if ($expectedPlannerRev !== $livePlannerRev) {
                        $synthetic = [[
                            'proposal_id'       => $effectiveProposalId,
                            'proposal_type'     => 'move_task',
                            'target_task_id'    => $createdTaskId,
                            'title'             => $editedTitle,
                            'subject'           => $editedSubject,
                            'is_untimed'        => $isUntimed,
                            'estimated_minutes' => $isUntimed ? null : $editedDuration,
                            'schedule_choice'   => $scheduleChoice,
                            'scheduled_date'    => $scheduledDate,
                            'selected'          => true,
                            'already_applied'   => false,
                            'provenance_label'  => 'Mentor-proposed action (update)',
                        ]];
                        $refreshedComparison = $this->buildPlanComparison($studentId, $weekBounds, $synthetic, $rawPlannerData, $livePlannerRev);
                        throw new WeeklyReviewConflictException(
                            'Your study plan changed since this mentor proposal comparison was generated. Review the refreshed comparison and confirm again.',
                            'planner_revision_conflict',
                            [
                                'current_planner_revision' => $livePlannerRev,
                                'plan_comparison'          => $refreshedComparison,
                                'workspace'                => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
                            ],
                            409
                        );
                    }

                    if (!$detailsMatchExisting) {
                        $isUnscheduled = ($scheduleChoice === 'unscheduled');
                        $updRes = $this->planService->updateTask($studentId, [
                            'task_id'              => $createdTaskId,
                            'title'                => $editedTitle,
                            'subject'              => $editedSubject,
                            'is_unscheduled'       => $isUnscheduled,
                            'schedule_mode'        => $isUnscheduled ? 'unscheduled' : 'scheduled',
                            'new_date'             => $isUnscheduled ? null : $scheduledDate,
                            'target_date'          => $isUnscheduled ? null : $scheduledDate,
                            'date'                 => $isUnscheduled ? null : $scheduledDate,
                            'is_untimed'           => $isUntimed,
                            'duration'             => $isUntimed ? null : $editedDuration,
                            'completion_criterion' => (string) ($targetProposal['completion_criterion'] ?: 'Complete mentor-suggested action.'),
                            'expected_revision'    => $livePlannerRev,
                        ]);
                        $createdTaskId = (string) ($updRes['task']['id'] ?? $createdTaskId);
                        $updatedExistingTask = true;
                    }
                } else {
                    // First-time application of this mentor proposal
                    if (!array_key_exists('expected_planner_revision', $payload)
                        || $payload['expected_planner_revision'] === null
                        || $payload['expected_planner_revision'] === ''
                    ) {
                        throw new InvalidArgumentException('expected_planner_revision is required when accepting or editing a mentor proposal into your study plan.');
                    }
                    $expectedPlannerRev = (int) $payload['expected_planner_revision'];
                    if ($expectedPlannerRev !== $livePlannerRev) {
                        $synthetic = [[
                            'proposal_id'       => $effectiveProposalId,
                            'proposal_type'     => (string) ($targetProposal['action_type'] ?? 'add_practice'),
                            'title'             => $editedTitle,
                            'subject'           => $editedSubject,
                            'is_untimed'        => $isUntimed,
                            'estimated_minutes' => $isUntimed ? null : $editedDuration,
                            'schedule_choice'   => $scheduleChoice,
                            'scheduled_date'    => $scheduledDate,
                            'selected'          => true,
                            'already_applied'   => false,
                            'provenance_label'  => 'Mentor-proposed action',
                        ]];
                        $refreshedComparison = $this->buildPlanComparison($studentId, $weekBounds, $synthetic, $rawPlannerData, $livePlannerRev);
                        throw new WeeklyReviewConflictException(
                            'Your study plan changed since this mentor proposal comparison was generated. Review the refreshed comparison and confirm again.',
                            'planner_revision_conflict',
                            [
                                'current_planner_revision' => $livePlannerRev,
                                'plan_comparison'          => $refreshedComparison,
                                'workspace'                => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
                            ],
                            409
                        );
                    }

                    $isUnscheduled = ($scheduleChoice === 'unscheduled');
                    $taskRes = $this->planService->createTask($studentId, [
                        'title'                   => $editedTitle,
                        'subject'                 => $editedSubject,
                        'task_type'               => (string) ($targetProposal['task_type'] ?: 'Practice'),
                        'is_unscheduled'          => $isUnscheduled,
                        'schedule_mode'           => $isUnscheduled ? 'unscheduled' : 'scheduled',
                        'date'                    => $isUnscheduled ? null : $scheduledDate,
                        'is_untimed'              => $isUntimed,
                        'duration'                => $isUntimed ? null : $editedDuration,
                        'completion_criterion'    => (string) ($targetProposal['completion_criterion'] ?: 'Complete mentor-suggested action.'),
                        'origin'                  => 'mentor_suggestion',
                        'source'                  => !empty($targetProposal['lesson_id']) ? 'lesson' : 'mentor_suggestion',
                        'source_id'               => !empty($targetProposal['lesson_id']) ? (int) $targetProposal['lesson_id'] : $feedbackId,
                        'source_title'            => 'Mentor Suggestion · ' . (string) ($fb['mentor_name'] ?? 'Assigned Mentor'),
                        'mentor_feedback_id'      => $feedbackId,
                        'mentor_feedback_version' => $feedbackVersion,
                        'mentor_proposal_id'      => $effectiveProposalId,
                        'mentor_proposal_key'     => $proposalIdentityKey,
                        'mentor_id'               => (int) $fb['mentor_id'],
                        'action_id'               => $deterministicTaskActionId,
                        'expected_revision'       => $livePlannerRev,
                    ]);
                    $createdTaskId = (string) ($taskRes['task']['id'] ?? '');
                }

                // Failure checkpoint after task creation/update but before decision persistence in wp_cnm_mentor_review_feedback
                $this->triggerFailureCheckpointIfArmed($studentId, 'after_mentor_proposal_task_created', [
                    'action_id'   => $actionId,
                    'feedback_id' => $feedbackId,
                    'proposal_id' => $effectiveProposalId,
                    'task_id'     => $createdTaskId,
                ]);
            }

            $now = current_time('mysql');
            $historyRecord = [
                'proposal_id'           => $effectiveProposalId,
                'feedback_id'           => $feedbackId,
                'feedback_version'      => $feedbackVersion,
                'proposal_identity_key' => $proposalIdentityKey,
                'decision'              => $decision === 'accept' ? 'accepted' : ($decision === 'edit' ? 'edited' : ($decision === 'skip' ? 'skipped' : $decision)),
                'raw_decision'          => $decision,
                'action_id'             => $actionId,
                'payload_hash'          => $payloadHash,
                'edited_title'          => $editedTitle,
                'edited_subject'        => $editedSubject,
                'edited_duration'       => $isUntimed ? null : $editedDuration,
                'is_untimed'            => $isUntimed,
                'schedule_choice'       => $scheduleChoice,
                'scheduled_date'        => $scheduledDate,
                'task_id'               => $createdTaskId,
                'scheduled_task_id'     => $createdTaskId,
                'updated_existing_task' => $updatedExistingTask,
                'discussion_note'       => $discussionNote !== '' ? $discussionNote : null,
                'decided_at'            => $now,
            ];
            $decisionHistory[] = $historyRecord;
            $decisionEntry = $historyRecord;
            $decisionEntry['decision_history'] = $decisionHistory;
            $decisions[$effectiveProposalId] = $decisionEntry;

            $this->mentorRepo->updateFeedbackDecisions(
                $feedbackId,
                $decisions,
                $createdTaskId,
                $createdTaskId !== null ? $actionId : null
            );

            // If student chose `discuss`, append message to discussion_thread_json and set status to awaiting_feedback
            if ($decision === 'discuss') {
                $share = $this->mentorRepo->getShareById((int) $fb['shared_review_id']);
                if ($share !== null) {
                    $thread = is_array($share['discussion_thread'] ?? null) ? $share['discussion_thread'] : [];
                    $thread[] = [
                        'message_id'  => 'msg_s_' . substr(hash('sha256', $studentId . ':' . $actionId), 0, 16),
                        'action_id'   => $actionId,
                        'sender_role' => 'student',
                        'sender_id'   => $studentId,
                        'sender_name' => 'Student',
                        'proposal_id' => $effectiveProposalId,
                        'message'     => $discussionNote !== '' ? $discussionNote : ('Requested clarification on proposal: ' . $editedTitle),
                        'created_at'  => $now,
                    ];
                    $this->mentorRepo->updateShareDiscussion((int) $share['id'], 'awaiting_feedback', $thread);
                    $this->mentorService->syncWeeklyReviewMentorshipStatus($studentId, $weekKey, 'awaiting_feedback');
                }
            }

            return [
                'status'                => 'ok',
                'idempotent_replay'     => false,
                'already_applied'       => ($wasAlreadyApplied || $createdTaskId !== null),
                'updated_existing_task' => $updatedExistingTask,
                'action_id'             => $actionId,
                'task_id'               => $createdTaskId,
                'decision'              => $decisionEntry,
                'workspace'             => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
            ];
        });
    }

    /**
     * Alias for RefocusWeeklyReviewController::postStudentDiscussion().
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function postStudentDiscussion(int $studentId, array $payload): array
    {
        if (empty($payload['action_id'])) {
            $payload['action_id'] = 'wr_disc_' . $studentId . '_' . substr(md5((string) wp_json_encode($payload) . ':' . microtime(true)), 0, 12);
        }
        return $this->postStudentDiscussionMessage($studentId, $payload);
    }

    /**
     * Student posts a discussion reply or closes the mentor discussion (`POST /refocus/weekly-review/discussion`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function postStudentDiscussionMessage(int $studentId, array $payload): array
    {
        if (empty($payload['action_id'])) {
            $payload['action_id'] = 'wr_disc_' . $studentId . '_' . substr(md5((string) wp_json_encode($payload) . ':' . microtime(true)), 0, 12);
        }
        $actionId = $this->requireValidActionId($payload);
        $weekBounds = $this->resolveWeekBounds($studentId, isset($payload['week_key']) ? (string) $payload['week_key'] : null);
        $weekKey = $weekBounds['week_key'];
        $message = mb_substr(trim(sanitize_textarea_field((string) ($payload['message'] ?? ''))), 0, 1500);
        $closeDiscussion = !empty($payload['close_discussion']);

        if ($message === '' && !$closeDiscussion) {
            throw new InvalidArgumentException('Please enter a message or choose to close the discussion.');
        }

        return $this->withStudentWeeklyReviewLock($studentId, function () use (
            $studentId, $actionId, $weekKey, $message, $closeDiscussion
        ) {
            $share = $this->mentorRepo->getLatestShareForStudentWeek($studentId, $weekKey);
            if ($share === null) {
                throw new InvalidArgumentException('No shared weekly review exists for this week.');
            }

            $thread = is_array($share['discussion_thread'] ?? null) ? $share['discussion_thread'] : [];
            foreach ($thread as $entry) {
                if (is_array($entry) && ($entry['action_id'] ?? '') === $actionId) {
                    $same = (($entry['message'] ?? '') === ($message !== '' ? $message : 'Closed mentor discussion.'))
                        && (!empty($entry['closed_discussion']) === $closeDiscussion);
                    if (!$same) {
                        throw new WeeklyReviewConflictException(
                            'Your previous discussion message already succeeded with different content.',
                            'action_already_committed_modified_draft',
                            [],
                            409
                        );
                    }
                    return [
                        'status'            => 'ok',
                        'idempotent_replay' => true,
                        'action_id'         => $actionId,
                        'workspace'         => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
                    ];
                }
            }

            $nextStatus = $closeDiscussion ? 'discussion_closed' : 'awaiting_feedback';
            $thread[] = [
                'message_id'        => 'msg_s_' . substr(hash('sha256', $studentId . ':' . $actionId), 0, 16),
                'action_id'         => $actionId,
                'sender_role'       => 'student',
                'sender_id'         => $studentId,
                'sender_name'       => 'Student',
                'message'           => $message !== '' ? $message : 'Closed mentor discussion.',
                'closed_discussion' => $closeDiscussion,
                'created_at'        => current_time('mysql'),
            ];

            $this->mentorRepo->updateShareDiscussion((int) $share['id'], $nextStatus, $thread);
            $this->mentorService->syncWeeklyReviewMentorshipStatus($studentId, $weekKey, $nextStatus);

            return [
                'status'            => 'ok',
                'idempotent_replay' => false,
                'action_id'         => $actionId,
                'workspace'         => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
            ];
        });
    }

    /**
     * Build the Weekly Review History list across recent weeks + saved reviews in `wp_cnm_weekly_reviews`.
     *
     * @param array<string, mixed> $activeWeekBounds
     * @param array<string, mixed> $rawPlannerData
     * @return array<int, array<string, mixed>>
     */
    protected function buildReviewHistoryListReadOnly(
        int $studentId,
        array $activeWeekBounds,
        array $rawPlannerData
    ): array {
        $table = $this->wpdb->prefix . 'cnm_weekly_reviews';
        $savedByWeek = [];

        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$table} WHERE student_id = %d ORDER BY week_start_date DESC, id DESC LIMIT 20",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($rows as $r) {
                $hydrated = $this->hydrateReviewRow($r);
                $savedByWeek[(string) $hydrated['week_key']] = $hydrated;
            }
        }

        $tz = $this->planService->resolveStudentTimezone($studentId);
        $now = $this->planService->resolveStudentNow($studentId, $tz);
        $curMonday = $now->setISODate((int) $now->format('o'), (int) $now->format('W'), 1)->setTime(0, 0, 0);

        $weekKeysToShow = [];
        for ($i = 0; $i < 4; $i++) {
            $m = $curMonday->modify("-{$i} weeks");
            $wk = sprintf('%04d-W%02d', (int) $m->format('o'), (int) $m->format('W'));
            $weekKeysToShow[$wk] = true;
        }
        $weekKeysToShow[(string) $activeWeekBounds['week_key']] = true;
        foreach (array_keys($savedByWeek) as $savedWk) {
            $weekKeysToShow[$savedWk] = true;
        }

        $history = [];
        foreach (array_keys($weekKeysToShow) as $wk) {
            try {
                $wb = $this->resolveWeekBounds($studentId, $wk);
            } catch (Throwable $e) {
                continue;
            }
            $rec = $savedByWeek[$wk] ?? $this->loadReviewRowReadOnly($studentId, $wb, $rawPlannerData);
            $revStatus = (string) $rec['review_status'];
            $menStatus = (string) $rec['mentorship_status'];
            $latestShare = $this->mentorRepo->getLatestShareForStudentWeek($studentId, $wk);
            if ($latestShare !== null && $menStatus === 'not_shared') {
                $fbRows = $this->mentorRepo->listFeedbackForShare((int) $latestShare['id']);
                $menStatus = !empty($fbRows) ? 'feedback_available' : 'awaiting_feedback';
            }

            $history[] = [
                'week_key'                => $wk,
                'range_label'             => $wb['range_label'],
                'is_current_week'         => $wb['is_current_week'],
                'is_week_so_far'          => $wb['is_week_so_far'],
                'week_progress_label'     => $wb['week_progress_label'],
                'is_selected'             => ($wk === $activeWeekBounds['week_key']),
                'review_status'           => $revStatus,
                'review_status_label'     => self::REVIEW_STATUS_LABELS[$revStatus] ?? 'Not started',
                'mentorship_status'       => $menStatus,
                'mentorship_status_label' => self::MENTORSHIP_STATUS_LABELS[$menStatus] ?? 'Not shared',
                'completed_at'            => $rec['completed_at'],
                'updated_at'              => $rec['updated_at'],
                'amendments_count'        => count($rec['amendments'] ?? []),
                'applied_count'           => count($rec['applied_adjustments'] ?? []),
            ];
        }

        usort($history, static fn(array $a, array $b): int => strcmp((string) $b['week_key'], (string) $a['week_key']));
        return $history;
    }

    /**
     * Insert or update a row in `wp_cnm_weekly_reviews` and return the freshly hydrated record.
     *
     * @param array<string, mixed> $weekBounds
     * @param array<string, mixed> $existingRecord
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    protected function persistReviewRow(
        int $studentId,
        array $weekBounds,
        array $existingRecord,
        array $fields
    ): array {
        $table = $this->wpdb->prefix . 'cnm_weekly_reviews';
        $weekKey = (string) $weekBounds['week_key'];
        $isFixture = !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true)) ? 1 : 0;
        $now = current_time('mysql');

        $existingId = !empty($existingRecord['id']) ? (int) $existingRecord['id'] : 0;
        if ($existingId <= 0) {
            $existingId = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT id FROM {$table} WHERE student_id = %d AND week_key = %s LIMIT 1",
                $studentId,
                $weekKey
            ));
        }

        if ($existingId > 0) {
            $this->wpdb->last_error = '';
            $upd = $this->wpdb->update($table, $fields, ['id' => $existingId]);
            if ($upd === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to update weekly review record: ' . $this->wpdb->last_error, 503);
            }
        } else {
            $insertData = array_merge([
                'student_id'               => $studentId,
                'week_key'                 => $weekKey,
                'week_start_date'          => $weekBounds['monday_date'],
                'week_end_date'            => $weekBounds['sunday_date'],
                'review_status'            => 'draft',
                'mentorship_status'        => 'not_shared',
                'current_step'             => 1,
                'reflection_json'          => wp_json_encode($existingRecord['reflection'] ?? []),
                'proposals_draft_json'     => wp_json_encode($existingRecord['proposals_draft'] ?? []),
                'applied_adjustments_json' => wp_json_encode($existingRecord['applied_adjustments'] ?? []),
                'evidence_snapshot_json'   => null,
                'amendments_json'          => wp_json_encode([]),
                'action_ledger_json'       => wp_json_encode([]),
                'version'                  => 1,
                'completed_at'             => null,
                'is_test_fixture'          => $isFixture,
                'created_at'               => $now,
                'updated_at'               => $now,
            ], $fields);

            $this->wpdb->last_error = '';
            $ok = $this->wpdb->insert($table, $insertData);
            $existingId = (int) $this->wpdb->insert_id;
            if ($ok === false || $existingId <= 0 || !empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to create weekly review record: ' . $this->wpdb->last_error, 503);
            }
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$table} WHERE id = %d LIMIT 1",
            $existingId
        ), ARRAY_A);
        if (!is_array($row)) {
            throw new RuntimeException('Failed to read back persisted weekly review record.', 503);
        }

        return $this->hydrateReviewRow($row);
    }

    /**
     * @template T
     * @param callable():T $fn
     * @return T
     */
    protected function withStudentWeeklyReviewLock(int $studentId, callable $fn): mixed
    {
        $lockName = 'cnm_weekly_review_lock_' . $studentId;
        $got = (int) $this->wpdb->get_var($this->wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lockName));
        if ($got !== 1) {
            throw new WeeklyReviewConflictException(
                'Weekly Review is busy processing an earlier save. Please retry.',
                'weekly_review_lock_timeout',
                [],
                409
            );
        }
        try {
            return $fn();
        } finally {
            $this->wpdb->query($this->wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lockName));
        }
    }

    /**
     * Check completed action ledger entries for idempotent replay (`200`) or post-commit modified draft conflict (`409`).
     *
     * @param array<string, mixed> $reviewRecord
     * @return array<string, mixed>|null
     */
    protected function checkReviewActionLedger(
        int $studentId,
        array $reviewRecord,
        string $actionId,
        string $payloadHash,
        string $weekKey
    ): ?array {
        $ledger = is_array($reviewRecord['action_ledger'] ?? null) ? $reviewRecord['action_ledger'] : [];
        if (!isset($ledger[$actionId]) || !is_array($ledger[$actionId])) {
            return null;
        }

        $stored = $ledger[$actionId];
        $state = (string) ($stored['state'] ?? 'completed');
        if ($state === 'in_progress') {
            return null;
        }
        if ($state === 'reconciled') {
            $recOpId = (string) ($stored['reconciled_by_action_id'] ?? '');
            if ($recOpId !== '' && isset($ledger[$recOpId]) && is_array($ledger[$recOpId])) {
                $recHash = (string) ($ledger[$recOpId]['payload_hash'] ?? '');
                if ($recHash !== '' && hash_equals($recHash, $payloadHash)) {
                    return [
                        'status'            => 'ok',
                        'idempotent_replay' => true,
                        'action_id'         => $actionId,
                        'version'           => (int) $reviewRecord['version'],
                        'summary'           => $ledger[$recOpId]['committed_summary'] ?? null,
                        'workspace'         => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
                    ];
                }
            }
        }
        if (!in_array($state, ['completed', 'reconciled'], true)) {
            return null;
        }

        $storedHash = (string) ($stored['payload_hash'] ?? '');
        if ($storedHash !== '' && hash_equals($storedHash, $payloadHash)) {
            return [
                'status'            => 'ok',
                'idempotent_replay' => true,
                'action_id'         => $actionId,
                'version'           => (int) $reviewRecord['version'],
                'summary'           => $stored['committed_summary'] ?? null,
                'workspace'         => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
            ];
        }

        throw new WeeklyReviewConflictException(
            'Your previous save already succeeded on the server, and your draft has since been edited. Review the committed record before saving new changes as a fresh action.',
            'action_already_committed_modified_draft',
            [
                'action_id'        => $actionId,
                'current_version'  => (int) $reviewRecord['version'],
                'committed_record' => $stored['committed_summary'] ?? null,
                'workspace'        => $this->getWorkspaceEnvelope($studentId, ['week_key' => $weekKey, 'can_edit' => true]),
            ],
            409
        );
    }

    /**
     * Check whether incoming normalized drafts represent an unedited reload/retry of `$originalDrafts`.
     *
     * @param array<int, array<string, mixed>> $originalDrafts
     * @param array<int, array<string, mixed>> $incomingDrafts
     */
    protected function areProposalDraftsEquivalentForRetry(array $originalDrafts, array $incomingDrafts): bool
    {
        if (empty($originalDrafts) && empty($incomingDrafts)) {
            return true;
        }
        $origSelected = [];
        $origAll = [];
        foreach ($originalDrafts as $od) {
            if (!is_array($od) || empty($od['proposal_id'])) {
                continue;
            }
            $pid = (string) $od['proposal_id'];
            $origAll[$pid] = $od;
            if (!empty($od['selected']) && (($od['schedule_choice'] ?? 'skip') !== 'skip')) {
                $origSelected[$pid] = $od;
            }
        }

        $incSelected = [];
        foreach ($incomingDrafts as $id) {
            if (!is_array($id) || empty($id['proposal_id'])) {
                continue;
            }
            $pid = (string) $id['proposal_id'];
            if (!empty($id['selected']) && (($id['schedule_choice'] ?? 'skip') !== 'skip')) {
                $incSelected[$pid] = $id;
            } elseif (isset($origSelected[$pid])) {
                return false;
            }
        }

        if (count($origSelected) !== count($incSelected)) {
            return false;
        }

        foreach ($origSelected as $pid => $od) {
            if (!isset($incSelected[$pid])) {
                return false;
            }
            $id = $incSelected[$pid];
            if ((string) ($od['title'] ?? '') !== (string) ($id['title'] ?? '')
                || (string) ($od['subject'] ?? 'General') !== (string) ($id['subject'] ?? 'General')
                || (string) ($od['schedule_choice'] ?? 'date') !== (string) ($id['schedule_choice'] ?? 'date')
                || (string) ($od['scheduled_date'] ?? '') !== (string) ($id['scheduled_date'] ?? '')
                || (!empty($od['is_untimed']) !== !empty($id['is_untimed']))
                || ((int) ($od['estimated_minutes'] ?? 0) !== (int) ($id['estimated_minutes'] ?? 0))
            ) {
                return false;
            }
            $origCrit = trim((string) ($od['completion_criterion'] ?? ''));
            $incCrit = trim((string) ($id['completion_criterion'] ?? ''));
            if ($origCrit !== '' && $incCrit !== '' && $origCrit !== $incCrit) {
                return false;
            }
        }

        return true;
    }

    /**
     * Locate any durable `in_progress` `apply_adjustments` operation record in `action_ledger_json`.
     *
     * @param array<string, mixed> $reviewRecord
     * @return array{action_id:string,entry:array<string,mixed>}|null
     */
    protected function findInProgressApplyOperation(array $reviewRecord): ?array
    {
        $ledger = is_array($reviewRecord['action_ledger'] ?? null) ? $reviewRecord['action_ledger'] : [];
        foreach ($ledger as $aid => $entry) {
            if (is_array($entry) && ($entry['state'] ?? '') === 'in_progress') {
                return [
                    'action_id' => (string) $aid,
                    'entry'     => $entry,
                ];
            }
        }
        return null;
    }

    /**
     * @param array<string, array<string, mixed>> $ledger
     * @return array<string, array<string, mixed>>
     */
    protected function trimCompletedLedgerEntries(array $ledger): array
    {
        if (count($ledger) <= 120) {
            return $ledger;
        }
        $inProgress = [];
        foreach ($ledger as $k => $v) {
            if (is_array($v) && ($v['state'] ?? 'completed') === 'in_progress') {
                $inProgress[$k] = $v;
            }
        }
        $sliced = array_slice($ledger, -120, 120, true);
        return array_merge($inProgress, $sliced);
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function requireValidActionId(array $payload): string
    {
        $actionId = isset($payload['action_id']) ? trim((string) $payload['action_id']) : '';
        if ($actionId === '') {
            throw new InvalidArgumentException('action_id is required.');
        }
        if (strlen($actionId) > 120 || !preg_match('/^[A-Za-z0-9_\-:.]+$/', $actionId)) {
            throw new InvalidArgumentException('Invalid action_id format.');
        }
        return $actionId;
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function requireExpectedVersion(array $payload): int
    {
        if (!array_key_exists('expected_version', $payload) || $payload['expected_version'] === null || $payload['expected_version'] === '') {
            throw new InvalidArgumentException('expected_version is required.');
        }
        if (!is_numeric($payload['expected_version']) || (int) $payload['expected_version'] < 0) {
            throw new InvalidArgumentException('Invalid expected_version.');
        }
        return (int) $payload['expected_version'];
    }

    /**
     * @return array<int, array{code:string,label:string}>
     */
    public function getBlockerOptionsList(): array
    {
        $out = [];
        foreach (self::BLOCKER_OPTIONS as $code => $label) {
            $out[] = ['code' => $code, 'label' => $label];
        }
        return $out;
    }

    /**
     * @return array<int, array{code:string,label:string}>
     */
    public function getProposalTypeOptionsList(): array
    {
        $out = [];
        foreach (self::PROPOSAL_TYPES as $code => $meta) {
            $out[] = ['code' => $code, 'label' => $meta['label']];
        }
        return $out;
    }
}
