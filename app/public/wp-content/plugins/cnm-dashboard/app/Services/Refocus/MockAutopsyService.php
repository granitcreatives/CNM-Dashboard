<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\Refocus;

use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\MockAutopsyRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\ReviewQueueRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Exceptions\MockAutopsyConflictException;
use CNM\Dashboard\Exceptions\StalePlannerConflictException;
use CNM\Dashboard\Services\ChapterWeightageData;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use wpdb;

/**
 * Domain Service for REFOCUS Mock Autopsy v1.
 *
 * Reuses existing infrastructure without creating parallel stores:
 * - Authoritative test records: `wp_cnm_checkpoint_attempts` (+ `wp_cnm_checkpoints`,
 *   `wp_cnm_practice_events`, `wp_cnm_practice_reassessments`) and `wp_cnm_test_scores`.
 * - Reflection & classification persistence: `wp_cnm_mock_autopsies`, `wp_cnm_mock_autopsy_items`,
 *   `wp_cnm_mock_autopsy_followups`.
 * - Canonical planning follow-through: `PlanJourneyService` (`wp_cnm_universal_tool_states`,
 *   `tool_type = 'power_planner'`, `tool_key = 'default'`).
 * - Spaced revision & reassessment: `ReviewQueueRepository` (`wp_cnm_review_items`) and
 *   `PracticeLoopRepository` (`wp_cnm_practice_reassessments`).
 */
class MockAutopsyService
{
    /**
     * Canonical error classification codes mapped to v1 student-facing labels.
     * Reuses MockAutopsyRepository::PRIMARY_CAUSES codes without creating duplicate taxonomies.
     *
     * @var array<string, string>
     */
    public const CAUSE_LABELS = [
        'Concept gap'            => 'Concept gap',
        'Method or application'  => 'Application / problem-solving gap',
        'Calculation or algebra' => 'Calculation or algebra error',
        'Misread question'       => 'Misread question / missed condition',
        'Time allocation'        => 'Time management',
        'Guessing or selection'  => 'Guessing / answer-selection error',
        'Not studied yet'        => 'Not studied yet',
        'Recall gap'             => 'Formula / recall gap',
        'Other'                  => 'Other',
        'Not sure'               => 'Unsure / not classified',
    ];

    /**
     * Canonical correction action types offered in Step 3.
     *
     * @var array<string, array{label:string,task_type:string,default_minutes:int}>
     */
    public const CORRECTION_ACTION_TYPES = [
        'revisit_concept_lesson'        => [
            'label'           => 'Revisit the relevant concept lesson',
            'task_type'       => 'Theory',
            'default_minutes' => 35,
        ],
        'targeted_independent_practice' => [
            'label'           => 'Attempt targeted independent practice',
            'task_type'       => 'Practice',
            'default_minutes' => 40,
        ],
        'rework_without_solution'       => [
            'label'           => 'Rework question without the solution',
            'task_type'       => 'Revision',
            'default_minutes' => 20,
        ],
        'calculation_or_reading_drill'  => [
            'label'           => 'Complete a calculation or reading drill',
            'task_type'       => 'Practice',
            'default_minutes' => 25,
        ],
        'schedule_reassessment'         => [
            'label'           => 'Schedule a later reassessment',
            'task_type'       => 'Revision',
            'default_minutes' => 20,
        ],
        'ask_contextual_doubt'          => [
            'label'           => 'Ask a contextual doubt',
            'task_type'       => 'Revision',
            'default_minutes' => 15,
        ],
    ];

    protected wpdb $wpdb;
    protected UniversalToolRepository $toolRepo;
    protected EntitlementRepository $entitlementRepo;
    protected CourseRepository $courseRepo;
    protected CheckpointRepository $checkpointRepo;
    protected PracticeLoopRepository $practiceRepo;
    protected ReviewQueueRepository $reviewRepo;
    protected PlanJourneyService $planService;
    protected DateTimeZone $timezone;

    /** @var array<string, string> */
    protected array $simulatedFailures = [];

    public function __construct(
        ?wpdb $wpdb = null,
        ?UniversalToolRepository $toolRepo = null,
        ?EntitlementRepository $entitlementRepo = null,
        ?CourseRepository $courseRepo = null,
        ?CheckpointRepository $checkpointRepo = null,
        ?PracticeLoopRepository $practiceRepo = null,
        ?ReviewQueueRepository $reviewRepo = null,
        ?PlanJourneyService $planService = null
    ) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->toolRepo = $toolRepo ?? (function_exists('cnm_app') ? cnm_app(UniversalToolRepository::class) : new UniversalToolRepository());
        $this->entitlementRepo = $entitlementRepo ?? (function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository($this->wpdb));
        $this->courseRepo = $courseRepo ?? (function_exists('cnm_app') ? cnm_app(CourseRepository::class) : new CourseRepository($this->entitlementRepo, $this->wpdb));
        $this->checkpointRepo = $checkpointRepo ?? (function_exists('cnm_app') ? cnm_app(CheckpointRepository::class) : new CheckpointRepository($this->wpdb, $this->courseRepo, $this->entitlementRepo));
        $this->practiceRepo = $practiceRepo ?? (function_exists('cnm_app') ? cnm_app(PracticeLoopRepository::class) : new PracticeLoopRepository($this->wpdb));
        $this->reviewRepo = $reviewRepo ?? (function_exists('cnm_app') ? cnm_app(ReviewQueueRepository::class) : new ReviewQueueRepository());
        $this->planService = $planService ?? new PlanJourneyService($this->toolRepo);
        $this->timezone = new DateTimeZone('Asia/Kolkata');
    }

    public function setSimulatedFailure(string $sourceKey, string $message): void
    {
        $this->simulatedFailures[$sourceKey] = $message;
    }

    public function clearSimulatedFailures(): void
    {
        $this->simulatedFailures = [];
    }

    /**
     * Execute a database read with explicit `$wpdb->last_error` verification.
     * Never silently fabricates empty test history or zero errors on DB outage.
     *
     * @template T
     * @param callable():T $fn
     * @return T
     */
    protected function runCheckedDbRead(string $sourceKey, callable $fn, string $errorLabel): mixed
    {
        if (isset($this->simulatedFailures[$sourceKey]) || isset($this->simulatedFailures['all'])) {
            $msg = $this->simulatedFailures[$sourceKey] ?? $this->simulatedFailures['all'];
            throw new RuntimeException($msg);
        }

        $prevSuppress = $this->wpdb->suppress_errors(true);
        $this->wpdb->last_error = '';
        try {
            $result = $fn();
            $err = trim((string) $this->wpdb->last_error);
        } finally {
            $this->wpdb->suppress_errors($prevSuppress);
        }

        if ($err !== '') {
            throw new RuntimeException($errorLabel . ': ' . $err);
        }

        return $result;
    }

    /**
     * Build Mock Autopsy Home view model (View A).
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getHomeViewModel(int $studentId, array $options = []): array
    {
        $isParentViewer = !empty($options['is_parent_viewer']);
        $isAdmin = !empty($options['is_admin']);

        $plannerLookup = $this->loadPlannerTasksLookupReadOnly($studentId);
        $reassessLookup = $this->loadReassessmentsLookupReadOnly($studentId);
        $autopsiesData = $this->loadStudentAutopsiesReadOnly($studentId);

        // 1. Load completed question-level REINFORCE / checkpoint attempts
        $tAttempts = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        $tCheckpoints = $this->wpdb->prefix . 'cnm_checkpoints';
        $tLessons = $this->wpdb->prefix . 'cnm_course_lessons';
        $tCourses = $this->wpdb->prefix . 'cnm_courses';

        $chkRows = $this->runCheckedDbRead('checkpoint_attempts', function () use ($tAttempts, $tCheckpoints, $tLessons, $tCourses, $studentId) {
            return $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT att.id, att.attempt_uuid, att.checkpoint_id, att.lesson_id, att.student_id,
                        att.attempt_number, att.status, att.score_percentage, att.score_obtained,
                        att.total_questions, att.correct_count, att.incorrect_count, att.unattempted_count,
                        att.snapshot_data, att.submitted_at, att.created_at,
                        chk.title AS checkpoint_title, chk.status AS checkpoint_status,
                        les.title AS lesson_title, les.status AS lesson_status,
                        crs.id AS course_id, crs.title AS course_title, crs.product_code, crs.status AS course_status
                 FROM {$tAttempts} att
                 LEFT JOIN {$tCheckpoints} chk ON att.checkpoint_id = chk.id
                 LEFT JOIN {$tLessons} les ON att.lesson_id = les.id
                 LEFT JOIN {$tCourses} crs ON les.course_id = crs.id
                 WHERE att.student_id = %d AND att.status = 'completed'
                 ORDER BY COALESCE(att.submitted_at, att.updated_at, att.created_at) DESC, att.id DESC",
                $studentId
            ), ARRAY_A);
        }, 'Unable to read completed REINFORCE assessment attempts');

        // 2. Load aggregate / manual test score records from wp_cnm_test_scores
        $tScores = $this->wpdb->prefix . 'cnm_test_scores';
        $tRecords = $this->wpdb->prefix . 'cnm_test_records';

        $scoreRows = $this->runCheckedDbRead('test_scores', function () use ($tScores, $tRecords, $studentId) {
            return $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT s.score_id, s.student_id, s.test_id, s.score_percentage, s.score_obtained,
                        s.max_marks, s.correct_count, s.incorrect_count, s.unattempted_count,
                        s.time_taken_seconds, s.attempt_date, s.submitted_at, s.test_source,
                        s.is_manual, s.test_name_custom, s.test_type, s.test_scope,
                        r.test_name AS record_test_name, r.total_questions AS record_total_questions,
                        r.total_score AS record_total_score
                 FROM {$tScores} s
                 LEFT JOIN {$tRecords} r ON s.test_id = r.test_id
                 WHERE s.student_id = %d
                 ORDER BY s.attempt_date DESC, s.submitted_at DESC, s.score_id DESC",
                $studentId
            ), ARRAY_A);
        }, 'Unable to read student test score history');

        $eligibleTests = [];

        foreach (($chkRows ?: []) as $row) {
            $attId = (int) $row['id'];
            $attemptKey = 'chk_' . $attId;
            $autopsy = $autopsiesData['by_chk'][$attId] ?? null;
            $items = $autopsy ? ($autopsiesData['items_by_autopsy'][$autopsy['autopsy_uid']] ?? []) : [];

            $snapshot = !empty($row['snapshot_data']) ? (json_decode((string) $row['snapshot_data'], true) ?: []) : [];
            $scheme = $this->extractMarkingSchemeFromSnapshot($snapshot, (int) $row['total_questions'], (float) $row['score_obtained']);

            $correct = (int) $row['correct_count'];
            $incorrect = (int) $row['incorrect_count'];
            $unattempted = (int) $row['unattempted_count'];
            $totalQ = (int) $row['total_questions'];
            $attempted = $correct + $incorrect;
            $attemptedAcc = $attempted > 0 ? round(($correct / $attempted) * 100, 1) : null;

            $prodCode = strtolower(trim((string) ($row['product_code'] ?? '')));
            $chkTitle = trim((string) ($row['checkpoint_title'] ?? ''));
            $lesTitle = trim((string) ($row['lesson_title'] ?? ''));
            $title = $chkTitle !== '' ? $chkTitle : ($lesTitle !== '' ? ($lesTitle . ' Assessment') : ('Assessment Attempt #' . $attId));
            if ((int) ($row['attempt_number'] ?? 1) > 1) {
                $title .= ' (Attempt #' . (int) $row['attempt_number'] . ')';
            }

            $sourceAvailable = (($row['checkpoint_status'] ?? '') === 'published')
                && (($row['lesson_status'] ?? '') === 'published')
                && (($row['course_status'] ?? '') === 'published')
                && ($isAdmin || ($prodCode !== '' && $this->entitlementRepo->hasAccess($studentId, $prodCode)));

            $reviewInfo = $this->deriveReviewStatusAndAction($autopsy, $items, $totalQ);
            $followThrough = $this->computeFollowThroughSummary(
                $autopsy,
                $items,
                (int) $row['checkpoint_id'],
                $attId,
                true,
                $plannerLookup,
                $reassessLookup
            );

            $dateRaw = !empty($row['submitted_at']) ? (string) $row['submitted_at'] : (string) ($row['created_at'] ?? '');

            $eligibleTests[] = [
                'attempt_key'            => $attemptKey,
                'source_type'            => 'checkpoint_attempt',
                'checkpoint_attempt_id'  => $attId,
                'checkpoint_id'          => (int) $row['checkpoint_id'],
                'lesson_id'              => (int) $row['lesson_id'],
                'score_id'               => null,
                'is_aggregate_only'      => false,
                'is_self_reported'       => false,
                'source_content_available' => $sourceAvailable,
                'source_badge'           => $prodCode === 'reinforce' ? 'REINFORCE assessment' : 'Authoritative checkpoint',
                'test_title'             => $title,
                'course_title'           => (string) ($row['course_title'] ?? ''),
                'lesson_title'           => $lesTitle,
                'attempt_number'         => (int) ($row['attempt_number'] ?? 1),
                'attempt_date_iso'       => $dateRaw,
                'attempt_date_label'     => $this->formatDateLabel($dateRaw),
                'sort_ts'                => $dateRaw !== '' ? (int) strtotime($dateRaw) : 0,
                'score_obtained'         => $scheme['score_obtained'],
                'max_marks'              => $scheme['max_marks'],
                'score_display'          => $this->formatNumber($scheme['score_obtained']) . ' / ' . $this->formatNumber($scheme['max_marks']),
                'score_percentage'       => round((float) $row['score_percentage'], 1),
                'total_questions'        => $totalQ,
                'correct_count'          => $correct,
                'incorrect_count'        => $incorrect,
                'unattempted_count'      => $unattempted,
                'attempted_count'        => $attempted,
                'attempted_accuracy_pct' => $attemptedAcc,
                'marking_scheme_label'   => $scheme['label'],
                'review_status'          => $reviewInfo['review_status'],
                'review_status_label'    => $reviewInfo['review_status_label'],
                'reviewed_questions_count' => $reviewInfo['reviewed_questions_count'],
                'current_step'           => $reviewInfo['current_step'],
                'primary_action_key'     => $reviewInfo['primary_action_key'],
                'primary_action_label'   => $reviewInfo['primary_action_label'],
                'follow_through'         => $followThrough,
                'autopsy_uid'            => $autopsy['autopsy_uid'] ?? null,
                'autopsy_version'        => $autopsy ? (int) $autopsy['version'] : 0,
            ];
        }

        foreach (($scoreRows ?: []) as $sRow) {
            $scoreId = (int) $sRow['score_id'];
            $attemptKey = 'score_' . $scoreId;
            $autopsy = $autopsiesData['by_score'][$scoreId] ?? null;
            $items = $autopsy ? ($autopsiesData['items_by_autopsy'][$autopsy['autopsy_uid']] ?? []) : [];

            $isManual = ((int) ($sRow['is_manual'] ?? 0) === 1)
                || in_array(strtolower(trim((string) ($sRow['test_source'] ?? ''))), ['manual', 'custom', 'self_reported'], true);

            $rawTitle = trim((string) ($sRow['record_test_name'] ?? ''));
            if ($rawTitle === '') {
                $rawTitle = trim((string) ($sRow['test_name_custom'] ?? ''));
            }
            if ($rawTitle === '') {
                $rawTitle = 'Test Attempt #' . $scoreId;
            }

            $maxMarks = ($sRow['max_marks'] !== null && (float) $sRow['max_marks'] > 0)
                ? (float) $sRow['max_marks']
                : (($sRow['record_total_score'] !== null && (float) $sRow['record_total_score'] > 0) ? (float) $sRow['record_total_score'] : null);
            $scoreObt = (float) ($sRow['score_obtained'] ?? 0.0);

            $correct = (int) ($sRow['correct_count'] ?? 0);
            $incorrect = (int) ($sRow['incorrect_count'] ?? 0);
            $unattempted = (int) ($sRow['unattempted_count'] ?? 0);
            $totalQ = (int) ($sRow['record_total_questions'] ?? 0);
            if ($totalQ <= 0 && ($correct + $incorrect + $unattempted) > 0) {
                $totalQ = $correct + $incorrect + $unattempted;
            }
            $attempted = $correct + $incorrect;
            $attemptedAcc = $attempted > 0 ? round(($correct / $attempted) * 100, 1) : null;

            $reviewInfo = $this->deriveReviewStatusAndAction($autopsy, $items, 0, true);
            $followThrough = $this->computeFollowThroughSummary(
                $autopsy,
                $items,
                0,
                0,
                false,
                $plannerLookup,
                $reassessLookup
            );

            $dateRaw = !empty($sRow['attempt_date']) ? (string) $sRow['attempt_date'] : (string) ($sRow['submitted_at'] ?? '');

            $eligibleTests[] = [
                'attempt_key'              => $attemptKey,
                'source_type'              => 'test_score',
                'checkpoint_attempt_id'    => null,
                'checkpoint_id'            => null,
                'lesson_id'                => null,
                'score_id'                 => $scoreId,
                'is_aggregate_only'        => true,
                'is_self_reported'         => $isManual,
                'source_content_available' => true,
                'source_badge'             => $isManual ? 'Self-reported manual test log · Aggregate only' : 'Aggregate test record',
                'test_title'               => $rawTitle,
                'course_title'             => '',
                'lesson_title'             => '',
                'attempt_number'           => 1,
                'attempt_date_iso'         => $dateRaw,
                'attempt_date_label'       => $this->formatDateLabel($dateRaw),
                'sort_ts'                  => $dateRaw !== '' ? (int) strtotime($dateRaw) : 0,
                'score_obtained'           => $scoreObt,
                'max_marks'                => $maxMarks,
                'score_display'            => $maxMarks !== null
                    ? ($this->formatNumber($scoreObt) . ' / ' . $this->formatNumber($maxMarks))
                    : $this->formatNumber($scoreObt),
                'score_percentage'         => round((float) ($sRow['score_percentage'] ?? 0.0), 1),
                'total_questions'          => $totalQ > 0 ? $totalQ : null,
                'correct_count'            => $correct,
                'incorrect_count'          => $incorrect,
                'unattempted_count'        => $unattempted,
                'attempted_count'          => $attempted,
                'attempted_accuracy_pct'   => $attemptedAcc,
                'marking_scheme_label'     => 'Marking scheme unavailable',
                'review_status'            => $reviewInfo['review_status'],
                'review_status_label'      => $reviewInfo['review_status_label'],
                'reviewed_questions_count' => $reviewInfo['reviewed_questions_count'],
                'current_step'             => $reviewInfo['current_step'],
                'primary_action_key'       => $reviewInfo['primary_action_key'],
                'primary_action_label'     => $reviewInfo['primary_action_label'],
                'follow_through'           => $followThrough,
                'autopsy_uid'              => $autopsy['autopsy_uid'] ?? null,
                'autopsy_version'          => $autopsy ? (int) $autopsy['version'] : 0,
            ];
        }

        // Sort with question-level authoritative attempts and newest dates cleanly ordered
        usort($eligibleTests, static function (array $a, array $b): int {
            if ($a['sort_ts'] !== $b['sort_ts']) {
                return $b['sort_ts'] <=> $a['sort_ts'];
            }
            if ($a['is_aggregate_only'] !== $b['is_aggregate_only']) {
                return $a['is_aggregate_only'] ? 1 : -1;
            }
            return strcmp((string) $b['attempt_key'], (string) $a['attempt_key']);
        });

        $reinforceRoute = $this->resolveEligibleReinforceRouteReadOnly($studentId);

        $counts = [
            'total_eligible' => count($eligibleTests),
            'not_started'    => 0,
            'draft'          => 0,
            'reviewed'       => 0,
        ];
        foreach ($eligibleTests as $et) {
            if ($et['review_status'] === 'reviewed') {
                $counts['reviewed']++;
            } elseif ($et['review_status'] === 'draft') {
                $counts['draft']++;
            } else {
                $counts['not_started']++;
            }
        }

        return [
            'status'          => 'ok',
            'can_edit'        => !$isParentViewer,
            'is_parent_view'  => $isParentViewer,
            'counts'          => $counts,
            'eligible_tests'  => $eligibleTests,
            'empty_state'     => [
                'heading'            => 'No completed tests ready for Mock Autopsy yet',
                'description'        => 'Complete an eligible REINFORCE practice assessment or course checkpoint first. Authoritative marking happens in REINFORCE; you return here to classify errors and plan targeted follow-through.',
                'reinforce_url'      => $reinforceRoute['url'],
                'reinforce_cta'      => $reinforceRoute['label'],
                'has_reinforce_access' => $reinforceRoute['has_reinforce_access'],
            ],
            'cause_taxonomy'  => $this->getCauseTaxonomyOptions(),
            'action_taxonomy' => self::CORRECTION_ACTION_TYPES,
            'today_date'      => (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d'),
        ];
    }

    /**
     * Resolve attempt reference parameters (`attempt_key`, `attempt_id`, `score_id`)
     * into `['source_type' => 'checkpoint_attempt'|'test_score', 'id' => int, 'attempt_key' => string]`.
     *
     * @param array<string, mixed> $params
     * @return array{source_type:string,id:int,attempt_key:string}
     */
    public function parseAttemptSelector(array $params): array
    {
        $rawKey = trim((string) ($params['attempt_key'] ?? ($params['attempt'] ?? '')));
        if ($rawKey !== '') {
            if (preg_match('/^chk_(\d+)$/', $rawKey, $m)) {
                $id = (int) $m[1];
                if ($id <= 0) {
                    throw new InvalidArgumentException('Invalid checkpoint attempt identifier.');
                }
                return [
                    'source_type' => 'checkpoint_attempt',
                    'id'          => $id,
                    'attempt_key' => 'chk_' . $id,
                ];
            }
            if (preg_match('/^score_(\d+)$/', $rawKey, $m)) {
                $id = (int) $m[1];
                if ($id <= 0) {
                    throw new InvalidArgumentException('Invalid test score identifier.');
                }
                return [
                    'source_type' => 'test_score',
                    'id'          => $id,
                    'attempt_key' => 'score_' . $id,
                ];
            }
            throw new InvalidArgumentException('Invalid attempt_key format. Expected chk_{id} or score_{id}.');
        }

        if (isset($params['attempt_id']) && $params['attempt_id'] !== '' && $params['attempt_id'] !== null) {
            if (!is_numeric($params['attempt_id']) || (int) $params['attempt_id'] <= 0) {
                throw new InvalidArgumentException('Invalid attempt_id.');
            }
            $id = (int) $params['attempt_id'];
            return [
                'source_type' => 'checkpoint_attempt',
                'id'          => $id,
                'attempt_key' => 'chk_' . $id,
            ];
        }

        if (isset($params['score_id']) && $params['score_id'] !== '' && $params['score_id'] !== null) {
            if (!is_numeric($params['score_id']) || (int) $params['score_id'] <= 0) {
                throw new InvalidArgumentException('Invalid score_id.');
            }
            $id = (int) $params['score_id'];
            return [
                'source_type' => 'test_score',
                'id'          => $id,
                'attempt_key' => 'score_' . $id,
            ];
        }

        throw new InvalidArgumentException('An attempt_key, attempt_id, or score_id is required.');
    }

    /**
     * Build the full 3-step Analysis Workspace & Saved Analysis Detail view model (Views B & C).
     * Strictly read-only on GET: zero DB writes.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getAttemptWorkspace(int $studentId, array $params, array $options = []): array
    {
        $isParentViewer = !empty($options['is_parent_viewer']);
        $isAdmin = !empty($options['is_admin']);
        $selector = $this->parseAttemptSelector($params);

        $plannerLookup = $this->loadPlannerTasksLookupReadOnly($studentId);
        $reassessLookup = $this->loadReassessmentsLookupReadOnly($studentId);
        $reviewQueueLookup = $this->loadReviewQueueLookupReadOnly($studentId);
        $rankRatings = $this->loadStudentRankSnapshotRatingsReadOnly($studentId);

        if ($selector['source_type'] === 'checkpoint_attempt') {
            $workspace = $this->buildCheckpointAttemptWorkspace(
                $studentId,
                $selector['id'],
                $isAdmin,
                $plannerLookup,
                $reassessLookup,
                $reviewQueueLookup,
                $rankRatings
            );
        } else {
            $workspace = $this->buildAggregateScoreWorkspace(
                $studentId,
                $selector['id'],
                $plannerLookup,
                $reassessLookup,
                $reviewQueueLookup,
                $rankRatings
            );
        }

        $workspace['can_edit'] = !$isParentViewer;
        $workspace['is_parent_view'] = $isParentViewer;
        $workspace['cause_taxonomy'] = $this->getCauseTaxonomyOptions();
        $workspace['action_taxonomy'] = self::CORRECTION_ACTION_TYPES;
        $workspace['today_date'] = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d');
        $workspace['daily_missions_url'] = $isParentViewer
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/daily-missions'))
            : site_url('/dashboard/refocus/daily-missions');
        $workspace['weekly_planner_url'] = $isParentViewer
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/weekly-planner'))
            : site_url('/dashboard/refocus/weekly-planner');
        $workspace['rank_snapshot_url'] = $isParentViewer
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/rank-snapshot'))
            : site_url('/dashboard/refocus/rank-snapshot');

        if ($isParentViewer) {
            $workspace = self::filterWorkspaceForParent($workspace);
        }

        return $workspace;
    }

    /**
     * Build workspace for an authoritative question-level REINFORCE / checkpoint attempt.
     *
     * @param array<string, mixed> $plannerLookup
     * @param array<string, mixed> $reassessLookup
     * @param array<string, mixed> $reviewQueueLookup
     * @param array<string, mixed> $rankRatings
     * @return array<string, mixed>
     */
    protected function buildCheckpointAttemptWorkspace(
        int $studentId,
        int $attemptId,
        bool $isAdmin,
        array $plannerLookup,
        array $reassessLookup,
        array $reviewQueueLookup,
        array $rankRatings
    ): array {
        $tAttempts = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        $tCheckpoints = $this->wpdb->prefix . 'cnm_checkpoints';
        $tLessons = $this->wpdb->prefix . 'cnm_course_lessons';
        $tCourses = $this->wpdb->prefix . 'cnm_courses';

        $row = $this->runCheckedDbRead('checkpoint_attempt_detail', function () use ($tAttempts, $tCheckpoints, $tLessons, $tCourses, $attemptId) {
            return $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT att.*,
                        chk.title AS checkpoint_title, chk.status AS checkpoint_status, chk.version AS live_chk_version,
                        les.title AS lesson_title, les.status AS lesson_status, les.course_id,
                        crs.title AS course_title, crs.product_code, crs.status AS course_status
                 FROM {$tAttempts} att
                 LEFT JOIN {$tCheckpoints} chk ON att.checkpoint_id = chk.id
                 LEFT JOIN {$tLessons} les ON att.lesson_id = les.id
                 LEFT JOIN {$tCourses} crs ON les.course_id = crs.id
                 WHERE att.id = %d
                 LIMIT 1",
                $attemptId
            ), ARRAY_A);
        }, 'Unable to read checkpoint attempt record');

        if (!$row) {
            throw new MockAutopsyConflictException('Assessment attempt not found.', 'attempt_not_found', [], 404);
        }

        if ((int) $row['student_id'] !== $studentId) {
            throw new MockAutopsyConflictException('Forbidden: you do not have access to this test attempt.', 'attempt_ownership_denied', [], 403);
        }

        if (($row['status'] ?? '') !== 'completed') {
            throw new InvalidArgumentException('Only completed test attempts can be analysed in Mock Autopsy.');
        }

        $checkpointId = (int) $row['checkpoint_id'];
        $lessonId = (int) $row['lesson_id'];
        $attemptNumber = (int) ($row['attempt_number'] ?? 1);
        $prodCode = strtolower(trim((string) ($row['product_code'] ?? '')));

        $hasCheckpoint = !empty($row['checkpoint_title']) && (($row['checkpoint_status'] ?? '') === 'published');
        $hasLesson = !empty($row['lesson_title']) && (($row['lesson_status'] ?? '') === 'published');
        $hasCourse = !empty($row['course_title']) && (($row['course_status'] ?? '') === 'published');
        $hasCourseEntitlement = $isAdmin || ($prodCode !== '' && $this->entitlementRepo->hasAccess($studentId, $prodCode));

        $sourceContentAvailable = ($hasCheckpoint && $hasLesson && $hasCourse && $hasCourseEntitlement);
        $contentRestricted = !$sourceContentAvailable;
        $restrictionReason = null;
        if (!$hasCheckpoint || !$hasLesson || !$hasCourse) {
            $restrictionReason = 'Source assessment or lesson content was unpublished or removed. Your recorded attempt results and saved reflections remain available.';
        } elseif (!$hasCourseEntitlement) {
            $restrictionReason = 'Active course entitlement is required to view question prompts and worked solutions. Your recorded attempt summary remains available.';
        }

        $snapshot = !empty($row['snapshot_data']) ? (json_decode((string) $row['snapshot_data'], true) ?: []) : [];
        $detailedResults = !empty($row['detailed_results']) ? (json_decode((string) $row['detailed_results'], true) ?: []) : [];
        $chkVersion = (int) ($snapshot['checkpoint_version'] ?? ($row['checkpoint_version'] ?? 1));

        $snapshotQuestionsById = [];
        foreach (($snapshot['questions'] ?? []) as $sq) {
            if (is_array($sq) && isset($sq['id'])) {
                $snapshotQuestionsById[(int) $sq['id']] = $sq;
            }
        }

        $scheme = $this->extractMarkingSchemeFromSnapshot(
            $snapshot,
            (int) $row['total_questions'],
            (float) $row['score_obtained']
        );

        // Engagement evidence from PracticeLoopRepository (`independent` / `assisted` / `solution_viewed`)
        $practiceSummary = $this->runCheckedDbRead('practice_events', function () use ($studentId, $checkpointId, $attemptNumber, $detailedResults) {
            return $this->practiceRepo->buildSummary($studentId, $checkpointId, $attemptNumber, $detailedResults);
        }, 'Unable to read practice attempt engagement events');
        $engagementPerQ = [];
        foreach (($practiceSummary['questions'] ?? []) as $pq) {
            if (is_array($pq) && !empty($pq['question_id'])) {
                $engagementPerQ[(int) $pq['question_id']] = $pq;
            }
        }

        // Linked concept / practice lessons for real correction destinations
        $lessonLinks = $this->resolveLinkedLessonsForLesson($studentId, $lessonId, $isAdmin);

        // Load saved autopsy & items for this checkpoint attempt
        $autopsy = $this->loadAutopsyForCheckpointAttemptReadOnly($studentId, $attemptId);
        $savedItemsByQuestionId = [];
        $savedItemsRaw = [];
        if ($autopsy !== null) {
            $savedItemsRaw = $this->loadAutopsyItemsByUidReadOnly($studentId, (string) $autopsy['autopsy_uid']);
            foreach ($savedItemsRaw as $it) {
                $qIdKey = (int) ($it['question_id'] ?? 0);
                if ($qIdKey > 0) {
                    $savedItemsByQuestionId[$qIdKey] = $it;
                }
            }
        }

        $questions = [];
        $filterSubjects = [];
        $filterDifficulties = [];
        $qIndex = 0;

        foreach ($detailedResults as $res) {
            if (!is_array($res)) {
                continue;
            }
            $qIndex++;
            $qId = (int) ($res['question_id'] ?? $qIndex);
            $sq = $snapshotQuestionsById[$qId] ?? [];
            $savedItem = $savedItemsByQuestionId[$qId] ?? null;

            $isUnattempted = !empty($res['is_unattempted']) || (($res['user_choice'] ?? null) === null || ($res['user_choice'] ?? '') === '');
            $isCorrect = !$isUnattempted && !empty($res['is_correct']);
            $outcome = $isUnattempted ? 'unattempted' : ($isCorrect ? 'correct' : 'incorrect');

            $pts = $this->computeQuestionMarks($outcome, $scheme);

            // Difficulty metadata: strictly honest ("Difficulty not tagged" when absent)
            $rawDiff = $sq['difficulty'] ?? ($res['difficulty'] ?? null);
            $diffNorm = is_string($rawDiff) ? strtolower(trim($rawDiff)) : '';
            if (in_array($diffNorm, ['easy', 'medium', 'hard'], true)) {
                $difficultyTagged = true;
                $difficultyKey = $diffNorm;
                $difficultyLabel = ucfirst($diffNorm);
            } else {
                $difficultyTagged = false;
                $difficultyKey = 'untagged';
                $difficultyLabel = 'Difficulty not tagged';
            }
            $filterDifficulties[$difficultyKey] = $difficultyLabel;

            // Topic mapping: strictly honest ("Topic not mapped" when unmapped)
            $subTopicId = !empty($sq['sub_topic_id']) ? (int) $sq['sub_topic_id'] : (!empty($res['sub_topic_id']) ? (int) $res['sub_topic_id'] : null);
            $topicId = !empty($sq['topic_id']) ? (int) $sq['topic_id'] : (!empty($res['topic_id']) ? (int) $res['topic_id'] : null);
            $subjectId = !empty($sq['subject_id']) ? (int) $sq['subject_id'] : (!empty($res['subject_id']) ? (int) $res['subject_id'] : null);

            $tax = ($subTopicId || $topicId || $subjectId)
                ? $this->courseRepo->resolveAcademicTaxonomy($subTopicId, $topicId, $subjectId)
                : [];
            $subjectName = !empty($tax['subject_name']) ? (string) $tax['subject_name'] : '';
            $topicName = !empty($tax['topic_name']) ? (string) $tax['topic_name'] : '';
            $subTopicName = !empty($tax['sub_topic_name']) ? (string) $tax['sub_topic_name'] : '';

            $topicMapped = ($topicName !== '' || $subTopicName !== '');
            $topicLabel = $subTopicName !== ''
                ? $subTopicName
                : ($topicName !== '' ? $topicName : 'Topic not mapped');
            $topicFilterKey = $topicMapped
                ? (($subjectName !== '' ? ($subjectName . ' · ') : '') . ($subTopicName !== '' ? $subTopicName : $topicName))
                : 'unmapped';
            $filterSubjects[$topicFilterKey] = $topicMapped ? $topicFilterKey : 'Topic not mapped';

            // Timing metadata: strictly honest ("Timing unavailable" when not recorded)
            $rawTime = $res['time_spent_seconds'] ?? ($sq['time_spent_seconds'] ?? null);
            $hasTiming = ($rawTime !== null && $rawTime !== '' && is_numeric($rawTime) && (int) $rawTime >= 0 && !empty($res['has_timing']));
            if (!$hasTiming && $rawTime !== null && is_numeric($rawTime) && (int) $rawTime > 0) {
                $hasTiming = true;
            }
            $timeSeconds = $hasTiming ? (int) $rawTime : null;
            $timingLabel = $hasTiming ? $this->formatSecondsLabel((int) $timeSeconds) : 'Timing unavailable';

            // Attempt engagement context (independent / assisted / solution_viewed)
            $engMode = isset($engagementPerQ[$qId]['mode']) ? (string) $engagementPerQ[$qId]['mode'] : 'not_recorded';
            if (!in_array($engMode, ['independent', 'assisted', 'solution_viewed'], true)) {
                $engMode = 'not_recorded';
            }
            $attemptContextLabel = match ($engMode) {
                'independent'     => 'Independent attempt',
                'assisted'        => 'Assisted (hint revealed before answer — not independent success)',
                'solution_viewed' => 'Solution viewed during practice (not independent success)',
                default           => 'Authored question',
            };
            $isIndependentSuccess = ($outcome === 'correct') && !in_array($engMode, ['assisted', 'solution_viewed'], true);

            // Permitted question content (redacted when restricted / removed / unentitled)
            $choicesRaw = $sq['choices'] ?? ($res['choices'] ?? []);
            if (is_string($choicesRaw)) {
                $choicesRaw = json_decode($choicesRaw, true) ?: [];
            }
            $userChoiceId = isset($res['user_choice']) && $res['user_choice'] !== null ? (string) $res['user_choice'] : '';
            $correctChoiceId = isset($sq['correct_choice_id']) ? (string) $sq['correct_choice_id'] : (string) ($res['correct_choice'] ?? '');

            $safeChoices = [];
            $userAnswerLabel = $isUnattempted ? 'Unanswered' : $userChoiceId;
            $correctAnswerLabel = $correctChoiceId;
            if (!$contentRestricted && is_array($choicesRaw)) {
                foreach ($choicesRaw as $ch) {
                    if (!is_array($ch)) {
                        continue;
                    }
                    $cid = (string) ($ch['id'] ?? '');
                    $ctxt = (string) ($ch['text'] ?? '');
                    $safeChoices[] = [
                        'id'   => $cid,
                        'text' => $ctxt,
                    ];
                    if (!$isUnattempted && $cid !== '' && $cid === $userChoiceId) {
                        $userAnswerLabel = $ctxt !== '' ? $ctxt : $cid;
                    }
                    if ($cid !== '' && $cid === $correctChoiceId) {
                        $correctAnswerLabel = $ctxt !== '' ? $ctxt : $cid;
                    }
                }
            }

            // Suggestion (clearly labelled as suggestion; NEVER treated as student's classification until confirmed)
            $suggestion = $this->deriveQuestionSuggestion($outcome, $engMode);

            $isConfirmed = $savedItem !== null && ((int) ($savedItem['is_classification_confirmed'] ?? 1) === 1);
            $savedCause = $isConfirmed ? (string) ($savedItem['primary_cause'] ?? '') : '';
            $savedContrib = ($isConfirmed && !empty($savedItem['contributing_causes']))
                ? array_values(array_filter(array_map('trim', explode(',', (string) $savedItem['contributing_causes']))))
                : [];
            $isFlagged = ($savedItem !== null && !empty($savedItem['is_flagged_for_review']))
                || ($outcome === 'correct' && in_array($engMode, ['assisted', 'solution_viewed'], true) && $savedItem === null ? false : ($savedItem !== null && !empty($savedItem['is_flagged_for_review'])));

            $proposedCorrection = ($savedItem !== null && !empty($savedItem['proposed_correction_json']))
                ? (json_decode((string) $savedItem['proposed_correction_json'], true) ?: [])
                : [];

            $rqUid = "rq_chk_{$studentId}_{$checkpointId}_q{$qId}_v{$chkVersion}";
            if (strlen($rqUid) > 64) {
                $rqUid = substr($rqUid, 0, 64);
            }
            $linkedReassess = $reassessLookup['by_chk_q'][$checkpointId . ':' . $qId] ?? null;
            $linkedReviewItem = $reviewQueueLookup[$rqUid] ?? null;

            $doubtUrl = (!$contentRestricted && $lessonId > 0)
                ? site_url("/dashboard/courses/lesson/{$lessonId}?tab=doubts&question_id={$qId}&return_to=mock_autopsy")
                : null;

            $questions[] = [
                'question_id'                 => $qId,
                'question_number'             => $qIndex,
                'question_ref'                => 'Q' . $qIndex,
                'entry_uid'                   => $savedItem['entry_uid'] ?? null,
                'outcome'                     => $outcome,
                'outcome_label'               => match ($outcome) {
                    'correct'     => 'Correct',
                    'unattempted' => 'Unanswered',
                    default       => 'Incorrect',
                },
                'points_awarded'              => $pts['awarded'],
                'max_points'                  => $pts['max'],
                'missed_positive_marks'       => $pts['missed_positive'],
                'negative_penalty_marks'      => $pts['negative_penalty'],
                'points_display'              => $pts['display'],
                'difficulty_tagged'           => $difficultyTagged,
                'difficulty_key'              => $difficultyKey,
                'difficulty_label'            => $difficultyLabel,
                'topic_mapped'                => $topicMapped,
                'subject_id'                  => $subjectId,
                'topic_id'                    => $topicId,
                'sub_topic_id'                => $subTopicId,
                'subject_name'                => $subjectName !== '' ? $subjectName : 'Subject not mapped',
                'topic_name'                  => $topicName,
                'sub_topic_name'              => $subTopicName,
                'topic_label'                 => $topicLabel,
                'topic_filter_key'            => $topicFilterKey,
                'timing_available'            => $hasTiming,
                'time_spent_seconds'          => $timeSeconds,
                'timing_label'                => $timingLabel,
                'attempt_context'             => $engMode,
                'attempt_context_label'       => $attemptContextLabel,
                'is_independent_success'      => $isIndependentSuccess,
                'content_restricted'          => $contentRestricted,
                'restriction_reason'          => $restrictionReason,
                'question_text'               => $contentRestricted ? null : (string) ($sq['question_text'] ?? ($res['question_text'] ?? '')),
                'choices'                     => $contentRestricted ? [] : $safeChoices,
                'user_choice_id'              => $contentRestricted ? null : ($isUnattempted ? null : $userChoiceId),
                'user_answer_label'           => $contentRestricted ? ($isUnattempted ? 'Unanswered' : 'Restricted') : $userAnswerLabel,
                'correct_choice_id'           => $contentRestricted ? null : $correctChoiceId,
                'correct_answer_label'        => $contentRestricted ? null : $correctAnswerLabel,
                'explanation'                 => $contentRestricted ? null : (string) ($sq['explanation'] ?? ($res['explanation'] ?? '')),
                'solution_released'           => !$contentRestricted,
                'review_status'               => $isConfirmed ? 'reviewed' : 'not_reviewed',
                'review_status_label'         => $isConfirmed ? 'Reviewed' : 'Not reviewed',
                'is_classification_confirmed' => $isConfirmed,
                'is_flagged_for_review'       => (bool) $isFlagged,
                'primary_cause'               => $savedCause,
                'primary_cause_label'         => $savedCause !== '' ? (self::CAUSE_LABELS[$savedCause] ?? $savedCause) : '',
                'contributing_causes'         => $savedContrib,
                'suggestion'                  => $suggestion,
                'note'                        => $savedItem !== null ? (string) ($savedItem['what_happened'] ?? '') : '',
                'proposed_correction_type'    => (string) ($proposedCorrection['action_type'] ?? ''),
                'proposed_correction_note'    => (string) ($proposedCorrection['custom_title'] ?? ($savedItem['corrective_action'] ?? '')),
                'doubt_url'                   => $doubtUrl,
                'review_item_uid'             => $linkedReviewItem ? $rqUid : ($savedItem['review_item_uid'] ?? null),
                'reassessment'                => $linkedReassess ? [
                    'id'              => (int) $linkedReassess['id'],
                    'status'          => (string) $linkedReassess['status'],
                    'due_date'        => (string) $linkedReassess['due_date'],
                    'attempts_count'  => (int) ($linkedReassess['attempts_count'] ?? 0),
                    'last_mode'       => (string) ($linkedReassess['last_mode'] ?? 'independent'),
                ] : null,
            ];
        }

        $totalQ = count($questions);
        $correctCount = (int) $row['correct_count'];
        $incorrectCount = (int) $row['incorrect_count'];
        $unattemptedCount = (int) $row['unattempted_count'];
        $attemptedCount = $correctCount + $incorrectCount;
        $attemptedAcc = $attemptedCount > 0 ? round(($correctCount / $attemptedCount) * 100, 1) : null;

        $chkTitle = trim((string) ($row['checkpoint_title'] ?? ''));
        $lesTitle = trim((string) ($row['lesson_title'] ?? ''));
        $testTitle = $chkTitle !== '' ? $chkTitle : ($lesTitle !== '' ? ($lesTitle . ' Assessment') : ('Assessment Attempt #' . $attemptId));
        if ($attemptNumber > 1) {
            $testTitle .= ' (Attempt #' . $attemptNumber . ')';
        }
        $dateRaw = !empty($row['submitted_at']) ? (string) $row['submitted_at'] : (string) ($row['created_at'] ?? '');

        $reviewInfo = $this->deriveReviewStatusAndAction($autopsy, $savedItemsRaw, $totalQ);

        $historicalGapCounts = $this->loadHistoricalTopicConceptGapsReadOnly($studentId, $autopsy['autopsy_uid'] ?? '');
        $insights = $this->buildInsightsAndPriorities(
            $studentId,
            $questions,
            $scheme,
            $correctCount,
            $incorrectCount,
            $unattemptedCount,
            $rankRatings,
            $historicalGapCounts,
            $lessonLinks
        );

        $corrections = $this->buildCorrectionProposalsForCheckpointAttempt(
            $studentId,
            $attemptId,
            $checkpointId,
            $chkVersion,
            $lessonId,
            $testTitle,
            $autopsy,
            $questions,
            $lessonLinks,
            $plannerLookup,
            $reviewQueueLookup,
            $reassessLookup
        );

        $followThrough = $this->computeFollowThroughSummary(
            $autopsy,
            $savedItemsRaw,
            $checkpointId,
            $attemptId,
            true,
            $plannerLookup,
            $reassessLookup,
            $corrections
        );

        return [
            'status'          => 'ok',
            'attempt'         => [
                'attempt_key'              => 'chk_' . $attemptId,
                'source_type'              => 'checkpoint_attempt',
                'checkpoint_attempt_id'    => $attemptId,
                'checkpoint_id'            => $checkpointId,
                'checkpoint_version'       => $chkVersion,
                'lesson_id'                => $lessonId,
                'score_id'                 => null,
                'is_aggregate_only'        => false,
                'is_self_reported'         => false,
                'source_content_available' => $sourceContentAvailable,
                'content_restricted'       => $contentRestricted,
                'restriction_reason'       => $restrictionReason,
                'source_badge'             => $prodCode === 'reinforce' ? 'REINFORCE assessment' : 'Authoritative checkpoint',
                'test_title'               => $testTitle,
                'course_title'             => (string) ($row['course_title'] ?? ''),
                'lesson_title'             => $lesTitle,
                'lesson_url'               => ($sourceContentAvailable && $lessonId > 0) ? site_url("/dashboard/courses/lesson/{$lessonId}") : null,
                'attempt_number'           => $attemptNumber,
                'attempt_date_iso'         => $dateRaw,
                'attempt_date_label'       => $this->formatDateLabel($dateRaw),
                'score_obtained'           => $scheme['score_obtained'],
                'max_marks'                => $scheme['max_marks'],
                'score_display'            => $this->formatNumber($scheme['score_obtained']) . ' / ' . $this->formatNumber($scheme['max_marks']),
                'score_percentage'         => round((float) $row['score_percentage'], 1),
                'total_questions'          => $totalQ,
                'correct_count'            => $correctCount,
                'incorrect_count'          => $incorrectCount,
                'unattempted_count'        => $unattemptedCount,
                'attempted_count'          => $attemptedCount,
                'attempted_accuracy_pct'   => $attemptedAcc,
                'attempted_accuracy_label' => $attemptedCount > 0
                    ? sprintf('%d / %d (%.1f%%)', $correctCount, $attemptedCount, $attemptedAcc)
                    : '0 / 0 (—)',
                'marking_scheme'           => $scheme,
                'marking_scheme_label'     => $scheme['label'],
                'practice_engagement'      => [
                    'independent_correct'     => (int) ($practiceSummary['counts']['independent_correct'] ?? 0),
                    'assisted_correct'        => (int) ($practiceSummary['counts']['assisted_correct'] ?? 0),
                    'solution_viewed_correct' => (int) ($practiceSummary['counts']['solution_viewed_correct'] ?? 0),
                ],
            ],
            'autopsy'         => [
                'autopsy_uid'              => $autopsy['autopsy_uid'] ?? null,
                'version'                  => $autopsy ? (int) $autopsy['version'] : 0,
                'review_status'            => $reviewInfo['review_status'],
                'review_status_label'      => $reviewInfo['review_status_label'],
                'current_step'             => $reviewInfo['current_step'],
                'reviewed_questions_count' => $reviewInfo['reviewed_questions_count'],
                'notes'                    => $autopsy !== null ? (string) ($autopsy['notes'] ?? '') : '',
                'reviewed_at'              => $autopsy['reviewed_at'] ?? null,
                'updated_at'               => $autopsy['updated_at'] ?? null,
            ],
            'filters_meta'    => [
                'counts' => [
                    'all'         => $totalQ,
                    'incorrect'   => $incorrectCount,
                    'unattempted' => $unattemptedCount,
                    'correct'     => $correctCount,
                    'flagged'     => count(array_filter($questions, static fn(array $q): bool => !empty($q['is_flagged_for_review']) || ($q['outcome'] === 'correct' && !$q['is_independent_success']))),
                ],
                'difficulties' => $filterDifficulties,
                'topics'       => $filterSubjects,
            ],
            'questions'       => $questions,
            'insights'        => $insights,
            'corrections'     => $corrections,
            'planner_context' => $plannerLookup['context'],
            'follow_through'  => $followThrough,
        ];
    }

    /**
     * Build honest limited reflection workspace for an aggregate-only / manual `wp_cnm_test_scores` record.
     * Strictly never fabricates per-question rows when authoritative question data does not exist.
     *
     * @param array<string, mixed> $plannerLookup
     * @param array<string, mixed> $reassessLookup
     * @param array<string, mixed> $reviewQueueLookup
     * @param array<string, mixed> $rankRatings
     * @return array<string, mixed>
     */
    protected function buildAggregateScoreWorkspace(
        int $studentId,
        int $scoreId,
        array $plannerLookup,
        array $reassessLookup,
        array $reviewQueueLookup,
        array $rankRatings
    ): array {
        $tScores = $this->wpdb->prefix . 'cnm_test_scores';
        $tRecords = $this->wpdb->prefix . 'cnm_test_records';
        $tSubjects = $this->wpdb->prefix . 'cnm_academic_subjects';
        $tTopics = $this->wpdb->prefix . 'cnm_academic_topics';
        $tSubTopics = $this->wpdb->prefix . 'cnm_academic_sub_topics';

        $sRow = $this->runCheckedDbRead('test_score_detail', function () use ($tScores, $tRecords, $tSubjects, $tTopics, $tSubTopics, $scoreId) {
            return $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT s.*,
                        r.test_name AS record_test_name, r.total_questions AS record_total_questions,
                        r.total_score AS record_total_score,
                        subj.subject_name, top.topic_name, sub.sub_topic_name
                 FROM {$tScores} s
                 LEFT JOIN {$tRecords} r ON s.test_id = r.test_id
                 LEFT JOIN {$tSubjects} subj ON COALESCE(NULLIF(s.subject_id, 0), r.subject_id) = subj.subject_id
                 LEFT JOIN {$tTopics} top ON COALESCE(NULLIF(s.topic_id, 0), r.topic_id) = top.topic_id
                 LEFT JOIN {$tSubTopics} sub ON COALESCE(NULLIF(s.sub_topic_id, 0), r.sub_topic_id) = sub.sub_topic_id
                 WHERE s.score_id = %d
                 LIMIT 1",
                $scoreId
            ), ARRAY_A);
        }, 'Unable to read test score record');

        if (!$sRow) {
            throw new MockAutopsyConflictException('Test score record not found.', 'attempt_not_found', [], 404);
        }

        if ((int) $sRow['student_id'] !== $studentId) {
            throw new MockAutopsyConflictException('Forbidden: you do not have access to this test record.', 'attempt_ownership_denied', [], 403);
        }

        $isManual = ((int) ($sRow['is_manual'] ?? 0) === 1)
            || in_array(strtolower(trim((string) ($sRow['test_source'] ?? ''))), ['manual', 'custom', 'self_reported'], true);

        $rawTitle = trim((string) ($sRow['record_test_name'] ?? ''));
        if ($rawTitle === '') {
            $rawTitle = trim((string) ($sRow['test_name_custom'] ?? ''));
        }
        if ($rawTitle === '') {
            $rawTitle = 'Test Attempt #' . $scoreId;
        }

        $scoreObt = (float) ($sRow['score_obtained'] ?? 0.0);
        $maxMarks = ($sRow['max_marks'] !== null && (float) $sRow['max_marks'] > 0)
            ? (float) $sRow['max_marks']
            : (($sRow['record_total_score'] !== null && (float) $sRow['record_total_score'] > 0) ? (float) $sRow['record_total_score'] : null);

        $correctCount = (int) ($sRow['correct_count'] ?? 0);
        $incorrectCount = (int) ($sRow['incorrect_count'] ?? 0);
        $unattemptedCount = (int) ($sRow['unattempted_count'] ?? 0);
        $attemptedCount = $correctCount + $incorrectCount;
        $attemptedAcc = $attemptedCount > 0 ? round(($correctCount / $attemptedCount) * 100, 1) : null;
        $dateRaw = !empty($sRow['attempt_date']) ? (string) $sRow['attempt_date'] : (string) ($sRow['submitted_at'] ?? '');

        $autopsy = $this->loadAutopsyForScoreIdReadOnly($studentId, $scoreId);
        $savedItemsRaw = $autopsy !== null
            ? $this->loadAutopsyItemsByUidReadOnly($studentId, (string) $autopsy['autopsy_uid'])
            : [];

        $reviewInfo = $this->deriveReviewStatusAndAction($autopsy, $savedItemsRaw, 0, true);

        // Preserve any student-authored reflection entries already logged against this aggregate score without fabricating questions
        $selfReportedEntries = [];
        $causeCounts = [];
        $classifiedCount = 0;
        $unclassifiedCount = 0;
        foreach ($savedItemsRaw as $it) {
            $cause = (string) ($it['primary_cause'] ?? '');
            $isConfirmed = ((int) ($it['is_classification_confirmed'] ?? 1) === 1);
            if ($isConfirmed && $cause !== '' && $cause !== 'Not sure') {
                $classifiedCount++;
                $causeCounts[$cause] = ($causeCounts[$cause] ?? 0) + 1;
            } else {
                $unclassifiedCount++;
            }
            $selfReportedEntries[] = [
                'entry_uid'           => (string) $it['entry_uid'],
                'question_ref'        => (string) ($it['question_ref'] ?? 'Reflection'),
                'subject_name'        => (string) ($it['subject'] ?? 'General'),
                'topic_label'         => !empty($it['chapter_link']) ? (string) $it['chapter_link'] : 'Topic not mapped',
                'outcome'             => (string) ($it['outcome'] ?? 'incorrect'),
                'primary_cause'       => $cause,
                'primary_cause_label' => $cause !== '' ? (self::CAUSE_LABELS[$cause] ?? $cause) : 'Unsure / not classified',
                'note'                => (string) ($it['what_happened'] ?? ''),
                'corrective_action'   => (string) ($it['corrective_action'] ?? ''),
                'is_self_reported'    => true,
            ];
        }

        arsort($causeCounts);
        $causeBreakdown = [];
        foreach ($causeCounts as $cCode => $cnt) {
            $causeBreakdown[] = [
                'cause'       => $cCode,
                'cause_label' => self::CAUSE_LABELS[$cCode] ?? $cCode,
                'count'       => $cnt,
                'denominator' => $classifiedCount,
                'ratio_label' => sprintf('%d of %d classified self-reported entries', $cnt, $classifiedCount),
            ];
        }

        $topicLabel = !empty($sRow['sub_topic_name'])
            ? (string) $sRow['sub_topic_name']
            : (!empty($sRow['topic_name']) ? (string) $sRow['topic_name'] : 'Topic not mapped');
        $subjectLabel = !empty($sRow['subject_name']) ? (string) $sRow['subject_name'] : 'General';

        $corrections = $this->buildCorrectionProposalsForAggregateScore(
            $studentId,
            $scoreId,
            $rawTitle,
            $subjectLabel,
            $topicLabel,
            $autopsy,
            $savedItemsRaw,
            $plannerLookup,
            $reviewQueueLookup
        );

        $followThrough = $this->computeFollowThroughSummary(
            $autopsy,
            $savedItemsRaw,
            0,
            0,
            false,
            $plannerLookup,
            $reassessLookup,
            $corrections
        );

        return [
            'status'          => 'ok',
            'attempt'         => [
                'attempt_key'              => 'score_' . $scoreId,
                'source_type'              => 'test_score',
                'checkpoint_attempt_id'    => null,
                'checkpoint_id'            => null,
                'checkpoint_version'       => null,
                'lesson_id'                => null,
                'score_id'                 => $scoreId,
                'is_aggregate_only'        => true,
                'is_self_reported'         => $isManual,
                'source_content_available' => true,
                'content_restricted'       => false,
                'restriction_reason'       => null,
                'data_limitation_notice'   => $isManual
                    ? 'Self-reported manual test log: question-level attempt records were not captured by REINFORCE. Question-by-question answers, difficulty tags, and per-question timing are unavailable; use limited reflection and student-defined correction actions below.'
                    : 'Aggregate-only test record: per-question responses were not recorded for this test. Limited reflection and correction planning are available without fabricated question rows.',
                'source_badge'             => $isManual ? 'Self-reported manual test log · Aggregate only' : 'Aggregate test record',
                'test_title'               => $rawTitle,
                'course_title'             => '',
                'lesson_title'             => '',
                'lesson_url'               => null,
                'attempt_number'           => 1,
                'attempt_date_iso'         => $dateRaw,
                'attempt_date_label'       => $this->formatDateLabel($dateRaw),
                'score_obtained'           => $scoreObt,
                'max_marks'                => $maxMarks,
                'score_display'            => $maxMarks !== null
                    ? ($this->formatNumber($scoreObt) . ' / ' . $this->formatNumber($maxMarks))
                    : $this->formatNumber($scoreObt),
                'score_percentage'         => round((float) ($sRow['score_percentage'] ?? 0.0), 1),
                'total_questions'          => ($correctCount + $incorrectCount + $unattemptedCount) > 0 ? ($correctCount + $incorrectCount + $unattemptedCount) : null,
                'correct_count'            => $correctCount,
                'incorrect_count'          => $incorrectCount,
                'unattempted_count'        => $unattemptedCount,
                'attempted_count'          => $attemptedCount,
                'attempted_accuracy_pct'   => $attemptedAcc,
                'attempted_accuracy_label' => $attemptedCount > 0
                    ? sprintf('%d / %d (%.1f%%)', $correctCount, $attemptedCount, $attemptedAcc)
                    : 'Unavailable',
                'marking_scheme'           => [
                    'available' => false,
                    'label'     => 'Marking scheme unavailable',
                ],
                'marking_scheme_label'     => 'Marking scheme unavailable',
                'timing_label'             => ((int) ($sRow['time_taken_seconds'] ?? 0) > 0)
                    ? ('Total test time: ' . $this->formatSecondsLabel((int) $sRow['time_taken_seconds']) . ' · Per-question timing unavailable')
                    : 'Timing unavailable',
            ],
            'autopsy'         => [
                'autopsy_uid'              => $autopsy['autopsy_uid'] ?? null,
                'version'                  => $autopsy ? (int) $autopsy['version'] : 0,
                'review_status'            => $reviewInfo['review_status'],
                'review_status_label'      => $reviewInfo['review_status_label'],
                'current_step'             => $reviewInfo['current_step'],
                'reviewed_questions_count' => count($selfReportedEntries),
                'notes'                    => $autopsy !== null ? (string) ($autopsy['notes'] ?? '') : '',
                'reviewed_at'              => $autopsy['reviewed_at'] ?? null,
                'updated_at'               => $autopsy['updated_at'] ?? null,
            ],
            'filters_meta'    => [
                'counts'       => ['all' => 0, 'incorrect' => 0, 'unattempted' => 0, 'correct' => 0, 'flagged' => 0],
                'difficulties' => [],
                'topics'       => [],
            ],
            'questions'             => [],
            'self_reported_entries' => $selfReportedEntries,
            'insights'              => [
                'is_aggregate_only'            => true,
                'classified_errors_count'      => $classifiedCount,
                'total_error_questions_count'  => $incorrectCount + $unattemptedCount,
                'unclassified_questions_count' => max(0, ($incorrectCount + $unattemptedCount) - $classifiedCount) + $unclassifiedCount,
                'classified_summary_label'     => $classifiedCount > 0
                    ? sprintf('%d of %d self-reported entries classified', $classifiedCount, count($selfReportedEntries))
                    : 'No question-level classifications available on aggregate-only test records',
                'unclassified_summary_label'   => ($incorrectCount + $unattemptedCount) > 0
                    ? sprintf('%d aggregate incorrect/unanswered items have no question-level record', $incorrectCount + $unattemptedCount)
                    : 'Per-question breakdown unavailable',
                'marks_loss_breakdown'         => [
                    'available' => false,
                    'label'     => 'Per-question positive marks missed vs negative penalties unavailable on aggregate record.',
                ],
                'cause_breakdown'              => $causeBreakdown,
                'topics_needing_followup'      => $topicLabel !== 'Topic not mapped' ? [[
                    'topic_label'                  => $topicLabel,
                    'subject_name'                 => $subjectLabel,
                    'topic_mapped'                 => true,
                    'error_questions_count'        => $incorrectCount + $unattemptedCount,
                    'denominator_questions_count'  => max(1, $correctCount + $incorrectCount + $unattemptedCount),
                    'ratio_label'                  => sprintf('%d missed/unanswered across aggregate test', $incorrectCount + $unattemptedCount),
                    'rank_snapshot_rating'         => $this->lookupRankRatingForTopic($rankRatings, $subjectLabel, $topicLabel, null, null),
                    'priority_tier'                => 'FOLLOW_UP',
                    'priority_reason'              => 'Self-reported test record mapped to ' . $topicLabel . '.',
                    'reconsider_rank_snapshot_url' => site_url('/dashboard/refocus/rank-snapshot'),
                ]] : [],
                'exceptions'                   => [],
            ],
            'corrections'     => $corrections,
            'planner_context' => $plannerLookup['context'],
            'follow_through'  => $followThrough,
        ];
    }

    /**
     * Build Step 2 Insights & Priority summary with strict explicit denominators,
     * zero double-counting of contributing causes, zero opaque "Autopsy score",
     * and prerequisite/schedule-aware topic ordering (`N/A` not automatically weaker than `C`).
     *
     * @param array<int, array<string, mixed>> $questions
     * @param array<string, mixed>             $scheme
     * @param array<string, mixed>             $rankRatings
     * @param array<string, int>               $historicalGapCounts
     * @param array<string, mixed>             $lessonLinks
     * @return array<string, mixed>
     */
    protected function buildInsightsAndPriorities(
        int $studentId,
        array $questions,
        array $scheme,
        int $correctCount,
        int $incorrectCount,
        int $unattemptedCount,
        array $rankRatings,
        array $historicalGapCounts,
        array $lessonLinks
    ): array {
        $totalQuestions = count($questions);
        $errorOrFlaggedPool = [];
        $classifiedErrors = [];
        $unclassifiedQuestions = [];
        $unsureConfirmedQuestions = [];

        $primaryCauseCounts = [];
        $contributingMentionCounts = [];

        $missedPositiveTotal = 0.0;
        $negativePenaltyTotal = 0.0;

        $topicsAcc = [];
        $assistedCorrectQuestions = [];

        foreach ($questions as $q) {
            $outcome = (string) $q['outcome'];
            $isNonCorrect = ($outcome !== 'correct');
            $isFlaggedCorrect = ($outcome === 'correct' && !empty($q['is_flagged_for_review']));
            $isAssistedCorrect = ($outcome === 'correct' && empty($q['is_independent_success']));

            if ($isAssistedCorrect) {
                $assistedCorrectQuestions[] = $q['question_ref'];
            }

            if ($isNonCorrect) {
                $missedPositiveTotal += (float) ($q['missed_positive_marks'] ?? 0.0);
                $negativePenaltyTotal += (float) ($q['negative_penalty_marks'] ?? 0.0);
            }

            if (!$isNonCorrect && !$isFlaggedCorrect) {
                continue;
            }

            $errorOrFlaggedPool[] = $q;
            $isConfirmed = !empty($q['is_classification_confirmed']);
            $primaryCause = $isConfirmed ? trim((string) ($q['primary_cause'] ?? '')) : '';

            if ($isConfirmed && $primaryCause !== '' && $primaryCause !== 'Not sure') {
                $classifiedErrors[] = $q;
                // Strictly count each question ONCE by primary_cause (never double-count contributing_causes)
                $primaryCauseCounts[$primaryCause] = ($primaryCauseCounts[$primaryCause] ?? 0) + 1;
                foreach (($q['contributing_causes'] ?? []) as $cc) {
                    $ccStr = trim((string) $cc);
                    if ($ccStr !== '' && $ccStr !== $primaryCause && isset(self::CAUSE_LABELS[$ccStr])) {
                        $contributingMentionCounts[$ccStr] = ($contributingMentionCounts[$ccStr] ?? 0) + 1;
                    }
                }
            } elseif ($isConfirmed && $primaryCause === 'Not sure') {
                $unsureConfirmedQuestions[] = $q;
                $unclassifiedQuestions[] = $q;
            } else {
                $unclassifiedQuestions[] = $q;
            }

            $tKey = (string) ($q['topic_filter_key'] ?? 'unmapped');
            if (!isset($topicsAcc[$tKey])) {
                $topicsAcc[$tKey] = [
                    'topic_filter_key'     => $tKey,
                    'topic_mapped'         => !empty($q['topic_mapped']),
                    'topic_label'          => (string) ($q['topic_label'] ?? 'Topic not mapped'),
                    'topic_name'           => (string) ($q['topic_name'] ?? ''),
                    'sub_topic_name'       => (string) ($q['sub_topic_name'] ?? ''),
                    'subject_name'         => (string) ($q['subject_name'] ?? 'Subject not mapped'),
                    'topic_id'             => $q['topic_id'] ?? null,
                    'sub_topic_id'         => $q['sub_topic_id'] ?? null,
                    'question_refs'        => [],
                    'incorrect_count'      => 0,
                    'unattempted_count'    => 0,
                    'flagged_correct_count'=> 0,
                    'concept_gap_count'    => 0,
                    'not_studied_count'    => 0,
                    'causes'               => [],
                    'total_in_test'        => 0,
                ];
            }
            $topicsAcc[$tKey]['question_refs'][] = (string) $q['question_ref'];
            if ($outcome === 'incorrect') {
                $topicsAcc[$tKey]['incorrect_count']++;
            } elseif ($outcome === 'unattempted') {
                $topicsAcc[$tKey]['unattempted_count']++;
            } else {
                $topicsAcc[$tKey]['flagged_correct_count']++;
            }
            if ($isConfirmed && $primaryCause === 'Concept gap') {
                $topicsAcc[$tKey]['concept_gap_count']++;
            }
            if ($isConfirmed && $primaryCause === 'Not studied yet') {
                $topicsAcc[$tKey]['not_studied_count']++;
            }
            if ($isConfirmed && $primaryCause !== '' && $primaryCause !== 'Not sure') {
                $topicsAcc[$tKey]['causes'][$primaryCause] = ($topicsAcc[$tKey]['causes'][$primaryCause] ?? 0) + 1;
            }
        }

        // Compute per-topic total questions in this test for clear denominators
        $topicTotalsInTest = [];
        foreach ($questions as $q) {
            $tk = (string) ($q['topic_filter_key'] ?? 'unmapped');
            $topicTotalsInTest[$tk] = ($topicTotalsInTest[$tk] ?? 0) + 1;
        }

        $classifiedDenom = count($classifiedErrors);
        $poolCount = count($errorOrFlaggedPool);
        $unclassifiedCount = count($unclassifiedQuestions);

        arsort($primaryCauseCounts);
        $causeBreakdown = [];
        foreach ($primaryCauseCounts as $causeCode => $cnt) {
            $causeBreakdown[] = [
                'cause'                => $causeCode,
                'cause_label'          => self::CAUSE_LABELS[$causeCode] ?? $causeCode,
                'count'                => $cnt,
                'denominator'          => $classifiedDenom,
                'ratio_label'          => sprintf('%d of %d classified %s', $cnt, $classifiedDenom, $classifiedDenom === 1 ? 'error' : 'errors'),
                'contributing_mentions'=> (int) ($contributingMentionCounts[$causeCode] ?? 0),
            ];
        }

        // Build topic follow-up list & evidence-backed exceptions
        $topicsFollowup = [];
        $exceptions = [];

        foreach ($topicsAcc as $tk => $tInfo) {
            $denomInTest = (int) ($topicTotalsInTest[$tk] ?? count($tInfo['question_refs']));
            $affectedCount = count($tInfo['question_refs']);
            $topicNorm = strtolower(trim((string) ($tInfo['topic_name'] !== '' ? $tInfo['topic_name'] : $tInfo['topic_label'])));
            $priorGaps = $tInfo['topic_mapped'] ? (int) ($historicalGapCounts[$topicNorm] ?? 0) : 0;

            $rating = $tInfo['topic_mapped']
                ? ($this->lookupRankRatingForTopic(
                    $rankRatings,
                    $tInfo['subject_name'],
                    $tInfo['topic_label'],
                    $tInfo['topic_id'] ? (int) $tInfo['topic_id'] : null,
                    $tInfo['sub_topic_id'] ? (int) $tInfo['sub_topic_id'] : null
                ) ?? ($tInfo['topic_name'] !== '' ? $this->lookupRankRatingForTopic(
                    $rankRatings,
                    $tInfo['subject_name'],
                    $tInfo['topic_name'],
                    $tInfo['topic_id'] ? (int) $tInfo['topic_id'] : null,
                    null
                ) : null))
                : null;

            $upcomingScheduled = $tInfo['topic_mapped'] && !empty($rankRatings['upcoming_topics'][$topicNorm]);
            $hasPrereqLesson = !empty($lessonLinks['concept_lesson']);

            // Accepted prerequisite- and schedule-aware policy:
            // Studied C gaps with demonstrated errors rank ahead of untouched N/A ("Not started yet"),
            // so N/A is NEVER automatically treated as weaker than C.
            $priorityWeight = ($tInfo['incorrect_count'] * 1.2) + ($tInfo['concept_gap_count'] * 1.5) + ($priorGaps * 1.1);
            $priorityTier = 'FOLLOW_UP';
            $reasons = [];

            if (!$tInfo['topic_mapped']) {
                $priorityTier = 'UNMAPPED';
                $priorityWeight = 0.2;
                $reasons[] = 'Topic not mapped in curriculum metadata';
            } else {
                if ($rating === 'C') {
                    $priorityWeight += 3.0; // Studied concept gap (0.50 policy tier)
                    $priorityTier = 'HIGH';
                    $reasons[] = 'Self-rated C (concept gap on studied topic)';
                } elseif ($rating === 'N/A') {
                    $priorityWeight += 1.9; // Untouched / not yet taught (0.38 policy tier — distinct from C)
                    $priorityTier = 'FOUNDATIONAL_SCHEDULE';
                    $reasons[] = 'Marked N/A in Rank Snapshot (not started yet — schedule foundational study per teaching order rather than treating as failed revision)';
                } elseif ($rating === 'B') {
                    $priorityWeight += 1.5;
                    $reasons[] = 'Self-rated B (application practice gap)';
                } elseif ($rating === 'A') {
                    $priorityWeight += 1.4;
                    $reasons[] = 'Self-rated A in Rank Snapshot, but errors/uncertainty occurred in this test';
                }

                if ($tInfo['concept_gap_count'] >= 2 || ($tInfo['concept_gap_count'] >= 1 && $priorGaps >= 1)) {
                    $priorityWeight += 2.0;
                    $priorityTier = 'HIGH';
                    $totalCGaps = $tInfo['concept_gap_count'] + $priorGaps;
                    $reasons[] = sprintf('Repeated concept gap (%d demonstrated occurrences)', $totalCGaps);
                    $exceptions[] = [
                        'type'        => 'repeated_concept_gap',
                        'title'       => 'Repeated concept gap: ' . $tInfo['topic_label'],
                        'detail'      => $priorGaps > 0
                            ? sprintf('%d concept-gap question(s) in this test plus %d in earlier reviewed tests (%s).', $tInfo['concept_gap_count'], $priorGaps, implode(', ', $tInfo['question_refs']))
                            : sprintf('%d of %d questions in %s were classified as Concept gap (%s).', $tInfo['concept_gap_count'], $denomInTest, $tInfo['topic_label'], implode(', ', $tInfo['question_refs'])),
                        'action_url'  => null,
                        'action_label'=> null,
                    ];
                }

                if ($upcomingScheduled) {
                    $priorityWeight += 1.5;
                    $reasons[] = 'Scheduled in your active upcoming study plan';
                }
                if ($hasPrereqLesson && $tInfo['concept_gap_count'] > 0) {
                    $priorityWeight += 0.5;
                    $reasons[] = 'Prerequisite concept lesson available (' . (string) $lessonLinks['concept_lesson']['title'] . ')';
                }

                // Exception: unanswered or missed high-confidence topic (self-rated A or B)
                if (in_array($rating, ['A', 'B'], true) && ($tInfo['incorrect_count'] > 0 || $tInfo['unattempted_count'] > 0)) {
                    $exceptions[] = [
                        'type'         => 'high_confidence_mismatch',
                        'title'        => sprintf('High-confidence topic %s (rated %s) had %d missed/unanswered %s', $tInfo['topic_label'], $rating, $tInfo['incorrect_count'] + $tInfo['unattempted_count'], ($tInfo['incorrect_count'] + $tInfo['unattempted_count']) === 1 ? 'question' : 'questions'),
                        'detail'       => sprintf('Affected: %s (%d of %d questions in this topic). Your Rank Snapshot rating remains yours—review whether %s still reflects your readiness.', implode(', ', $tInfo['question_refs']), $tInfo['incorrect_count'] + $tInfo['unattempted_count'], $denomInTest, $rating),
                        'action_url'   => site_url('/dashboard/refocus/rank-snapshot'),
                        'action_label' => 'Reconsider rating in Rank Snapshot',
                    ];
                }
            }

            if (empty($reasons)) {
                $reasons[] = sprintf('%d of %d questions in this topic needed review (%s)', $affectedCount, $denomInTest, implode(', ', $tInfo['question_refs']));
            }

            $topicsFollowup[] = [
                'topic_label'                  => $tInfo['topic_label'],
                'subject_name'                 => $tInfo['subject_name'],
                'topic_mapped'                 => $tInfo['topic_mapped'],
                'topic_id'                     => $tInfo['topic_id'],
                'sub_topic_id'                 => $tInfo['sub_topic_id'],
                'question_refs'                => $tInfo['question_refs'],
                'error_questions_count'        => $affectedCount,
                'denominator_questions_count'  => $denomInTest,
                'ratio_label'                  => sprintf('%d of %d %s in test (%s)', $affectedCount, $denomInTest, $denomInTest === 1 ? 'question' : 'questions', implode(', ', $tInfo['question_refs'])),
                'rank_snapshot_rating'         => $rating,
                'rank_snapshot_rating_label'   => $rating !== null ? ('Rated ' . $rating) : 'Unrated in Rank Snapshot',
                'priority_tier'                => $priorityTier,
                'priority_weight'              => round($priorityWeight, 2),
                'priority_reason'              => implode(' · ', $reasons),
                'reconsider_rank_snapshot_url' => $tInfo['topic_mapped'] ? site_url('/dashboard/refocus/rank-snapshot') : null,
            ];
        }

        usort($topicsFollowup, static function (array $a, array $b): int {
            if ($a['topic_mapped'] !== $b['topic_mapped']) {
                return $a['topic_mapped'] ? -1 : 1;
            }
            return ($b['priority_weight'] <=> $a['priority_weight']);
        });

        if (!empty($assistedCorrectQuestions)) {
            $exceptions[] = [
                'type'         => 'assisted_answers',
                'title'        => sprintf('%d of %d correct %s used hints or viewed solutions', count($assistedCorrectQuestions), max(1, $correctCount), $correctCount === 1 ? 'answer' : 'answers'),
                'detail'       => sprintf('Questions %s were not independent successes. Consider reworking them independently without hints.', implode(', ', $assistedCorrectQuestions)),
                'action_url'   => null,
                'action_label' => null,
            ];
        }

        $reviewedTotalCount = count(array_filter($questions, static fn(array $q): bool => $q['review_status'] === 'reviewed'));

        return [
            'is_aggregate_only'            => false,
            'reviewed_questions_count'     => $reviewedTotalCount,
            'total_questions_count'        => $totalQuestions,
            'reviewed_ratio_label'         => sprintf('%d of %d questions reviewed', $reviewedTotalCount, $totalQuestions),
            'classified_errors_count'      => $classifiedDenom,
            'total_error_questions_count'  => $poolCount,
            'unclassified_questions_count' => $unclassifiedCount,
            'unsure_confirmed_count'       => count($unsureConfirmedQuestions),
            'classified_summary_label'     => sprintf('%d of %d error/flagged %s classified with a specific cause', $classifiedDenom, $poolCount, $poolCount === 1 ? 'question' : 'questions'),
            'unclassified_summary_label'   => $unclassifiedCount > 0
                ? sprintf('%d of %d error/flagged %s still unclassified or marked unsure', $unclassifiedCount, $poolCount, $poolCount === 1 ? 'question' : 'questions')
                : sprintf('0 of %d error/flagged questions unclassified', $poolCount),
            'marks_loss_breakdown'         => [
                'available'              => !empty($scheme['available']),
                'missed_positive_marks'  => round($missedPositiveTotal, 2),
                'negative_penalty_marks' => round($negativePenaltyTotal, 2),
                'label'                  => !empty($scheme['available'])
                    ? sprintf(
                        '%s positive marks missed across %d incorrect/unanswered %s · %s negative penalty marks from %d incorrect %s (from actual %s marking scheme)',
                        $this->formatNumber($missedPositiveTotal),
                        $incorrectCount + $unattemptedCount,
                        ($incorrectCount + $unattemptedCount) === 1 ? 'question' : 'questions',
                        $this->formatNumber($negativePenaltyTotal),
                        $incorrectCount,
                        $incorrectCount === 1 ? 'answer' : 'answers',
                        (string) $scheme['label']
                    )
                    : 'Marking breakdown unavailable.',
            ],
            'cause_breakdown'              => $causeBreakdown,
            'topics_needing_followup'      => $topicsFollowup,
            'exceptions'                   => $exceptions,
        ];
    }

    /**
     * Build Step 3 editable correction proposals for a question-level REINFORCE checkpoint attempt,
     * merging saved draft edits (`selected_corrections_json`) and live canonical `power_planner` linkage.
     *
     * @param array<string, mixed>|null        $autopsy
     * @param array<int, array<string, mixed>> $questions
     * @param array<string, mixed>             $lessonLinks
     * @param array<string, mixed>             $plannerLookup
     * @param array<string, mixed>             $reviewQueueLookup
     * @param array<string, mixed>             $reassessLookup
     * @return array<int, array<string, mixed>>
     */
    protected function buildCorrectionProposalsForCheckpointAttempt(
        int $studentId,
        int $attemptId,
        int $checkpointId,
        int $chkVersion,
        int $lessonId,
        string $testTitle,
        ?array $autopsy,
        array $questions,
        array $lessonLinks,
        array $plannerLookup,
        array $reviewQueueLookup,
        array $reassessLookup
    ): array {
        $savedDraftMap = [];
        $customSavedList = [];
        if ($autopsy !== null && !empty($autopsy['selected_corrections_json'])) {
            $decoded = json_decode((string) $autopsy['selected_corrections_json'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $dItem) {
                    if (!is_array($dItem) || empty($dItem['correction_uid'])) {
                        continue;
                    }
                    $uid = (string) $dItem['correction_uid'];
                    $savedDraftMap[$uid] = $dItem;
                    if (!empty($dItem['is_custom'])) {
                        $customSavedList[$uid] = $dItem;
                    }
                }
            }
        }

        $todayStr = (new DateTimeImmutable('now', $this->timezone))->modify('+1 day')->format('Y-m-d');
        $proposals = [];

        foreach ($questions as $q) {
            $outcome = (string) $q['outcome'];
            $isFlagged = !empty($q['is_flagged_for_review']);
            $isAssisted = ($outcome === 'correct' && empty($q['is_independent_success']));
            if ($outcome === 'correct' && !$isFlagged && !$isAssisted) {
                continue;
            }

            $qId = (int) $q['question_id'];
            $qRef = (string) $q['question_ref'];
            $cause = !empty($q['is_classification_confirmed']) ? (string) ($q['primary_cause'] ?? '') : '';
            $causeLabel = $cause !== '' ? (self::CAUSE_LABELS[$cause] ?? $cause) : 'Unclassified mistake';
            $topicLabel = !empty($q['topic_mapped']) ? (string) $q['topic_label'] : 'Topic not mapped';
            $subjectName = ($q['subject_name'] ?? '') !== 'Subject not mapped' ? (string) $q['subject_name'] : 'General';

            // Choose primary suggested action type from student's proposed_correction_type or confirmed cause
            $preferredType = trim((string) ($q['proposed_correction_type'] ?? ''));
            if ($preferredType === '' || !isset(self::CORRECTION_ACTION_TYPES[$preferredType])) {
                $preferredType = match ($cause) {
                    'Concept gap', 'Not studied yet', 'Recall gap' => 'revisit_concept_lesson',
                    'Method or application'                        => 'targeted_independent_practice',
                    'Calculation or algebra', 'Misread question'   => 'calculation_or_reading_drill',
                    'Time allocation', 'Guessing or selection'     => 'rework_without_solution',
                    default                                        => ($isAssisted ? 'rework_without_solution' : 'rework_without_solution'),
                };
            }

            $correctionUid = sprintf('cor_chk_%d_q%d_%s', $attemptId, $qId, $preferredType);
            $resourceInfo = $this->resolveCorrectionResource($preferredType, $lessonId, $qId, $topicLabel, $lessonLinks, !empty($q['content_restricted']));
            $meta = self::CORRECTION_ACTION_TYPES[$preferredType];

            $defaultTitle = $this->buildDefaultCorrectionTitle($preferredType, $topicLabel, $qRef, $testTitle, $resourceInfo);
            if (!empty($q['proposed_correction_note'])) {
                $defaultTitle = (string) $q['proposed_correction_note'];
            }

            $whySuggested = $cause !== ''
                ? sprintf('%s (%s) classified as "%s".', $qRef, $topicLabel, $causeLabel)
                : sprintf('%s (%s) was %s%s.', $qRef, $topicLabel, strtolower((string) $q['outcome_label']), $isAssisted ? ' with assistance' : '');

            $proposals[$correctionUid] = $this->hydrateCorrectionProposal(
                $correctionUid,
                $preferredType,
                $defaultTitle,
                $whySuggested,
                sprintf('%s · %s · %s', $testTitle, $qRef, $topicLabel),
                $subjectName,
                $topicLabel !== 'Topic not mapped' ? $topicLabel : $testTitle,
                $q['topic_id'] ? (int) $q['topic_id'] : null,
                $q['sub_topic_id'] ? (int) $q['sub_topic_id'] : null,
                $qId,
                $qRef,
                $outcome !== 'correct',
                (int) $meta['default_minutes'],
                $todayStr,
                $resourceInfo,
                $savedDraftMap[$correctionUid] ?? null,
                $plannerLookup,
                $reviewQueueLookup,
                $reassessLookup,
                $studentId,
                $checkpointId,
                $chkVersion
            );
        }

        // Add optional reassessment / contextual doubt proposals if saved in draft or custom-added by student
        foreach ($savedDraftMap as $uid => $dItem) {
            if (isset($proposals[$uid])) {
                continue;
            }
            $aType = (string) ($dItem['action_type'] ?? 'rework_without_solution');
            if (!isset(self::CORRECTION_ACTION_TYPES[$aType])) {
                $aType = 'rework_without_solution';
            }
            $qId = !empty($dItem['question_id']) ? (int) $dItem['question_id'] : 0;
            $qRef = !empty($dItem['question_ref']) ? (string) $dItem['question_ref'] : ($qId > 0 ? ('Q' . $qId) : 'Custom');
            $topicLbl = !empty($dItem['topic_label']) ? (string) $dItem['topic_label'] : 'Student-defined focus';
            $subjName = !empty($dItem['subject_name']) ? (string) $dItem['subject_name'] : 'General';
            $resInfo = $this->resolveCorrectionResource($aType, $lessonId, $qId, $topicLbl, $lessonLinks, false);

            $proposals[$uid] = $this->hydrateCorrectionProposal(
                $uid,
                $aType,
                (string) ($dItem['title'] ?? self::CORRECTION_ACTION_TYPES[$aType]['label']),
                (string) ($dItem['why_suggested'] ?? 'Added by student during Mock Autopsy review.'),
                sprintf('%s · %s · %s', $testTitle, $qRef, $topicLbl),
                $subjName,
                $topicLbl !== 'Topic not mapped' ? $topicLbl : $testTitle,
                !empty($dItem['topic_id']) ? (int) $dItem['topic_id'] : null,
                !empty($dItem['sub_topic_id']) ? (int) $dItem['sub_topic_id'] : null,
                $qId > 0 ? $qId : null,
                $qRef,
                $qId > 0,
                (int) (self::CORRECTION_ACTION_TYPES[$aType]['default_minutes'] ?? 25),
                $todayStr,
                $resInfo,
                $dItem,
                $plannerLookup,
                $reviewQueueLookup,
                $reassessLookup,
                $studentId,
                $checkpointId,
                $chkVersion
            );
        }

        // Also surface any previously linked planner tasks for this attempt whose correction_uid wasn't in current proposals
        $prefix = 'cor_chk_' . $attemptId . '_';
        foreach ($plannerLookup['by_autopsy_uid'] as $aUid => $linkedTask) {
            if (str_starts_with((string) $aUid, $prefix) && !isset($proposals[$aUid])) {
                $proposals[$aUid] = $this->hydrateCorrectionProposal(
                    (string) $aUid,
                    'rework_without_solution',
                    (string) ($linkedTask['title'] ?? 'Planned correction task'),
                    'Previously added to your canonical study plan from this test analysis.',
                    $testTitle,
                    (string) ($linkedTask['subject'] ?? 'General'),
                    (string) ($linkedTask['chapter'] ?? $testTitle),
                    $linkedTask['topic_id'] ?? null,
                    $linkedTask['sub_topic_id'] ?? null,
                    null,
                    'Linked',
                    false,
                    (int) ($linkedTask['duration'] ?? 25),
                    $todayStr,
                    [
                        'is_mapped'        => !empty($linkedTask['source_url']),
                        'resource_label'   => !empty($linkedTask['source_url']) ? 'Mapped course lesson' : 'Student-defined correction task',
                        'destination_url'  => $linkedTask['source_url'] ?? null,
                        'lesson_id'        => $linkedTask['source_id'] ?? null,
                    ],
                    null,
                    $plannerLookup,
                    $reviewQueueLookup,
                    $reassessLookup,
                    $studentId,
                    $checkpointId,
                    $chkVersion
                );
            }
        }

        return array_values($proposals);
    }

    /**
     * Build Step 3 student-defined correction proposals for an aggregate-only / manual `wp_cnm_test_scores` record.
     *
     * @param array<string, mixed>|null        $autopsy
     * @param array<int, array<string, mixed>> $savedItemsRaw
     * @param array<string, mixed>             $plannerLookup
     * @param array<string, mixed>             $reviewQueueLookup
     * @return array<int, array<string, mixed>>
     */
    protected function buildCorrectionProposalsForAggregateScore(
        int $studentId,
        int $scoreId,
        string $testTitle,
        string $subjectLabel,
        string $topicLabel,
        ?array $autopsy,
        array $savedItemsRaw,
        array $plannerLookup,
        array $reviewQueueLookup
    ): array {
        $savedDraftMap = [];
        if ($autopsy !== null && !empty($autopsy['selected_corrections_json'])) {
            $decoded = json_decode((string) $autopsy['selected_corrections_json'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $dItem) {
                    if (is_array($dItem) && !empty($dItem['correction_uid'])) {
                        $savedDraftMap[(string) $dItem['correction_uid']] = $dItem;
                    }
                }
            }
        }

        $tomorrowStr = (new DateTimeImmutable('now', $this->timezone))->modify('+1 day')->format('Y-m-d');
        $proposals = [];

        foreach ($savedItemsRaw as $it) {
            $entryUid = (string) $it['entry_uid'];
            $cUid = 'cor_score_' . $scoreId . '_' . $entryUid;
            $qRef = (string) ($it['question_ref'] ?? 'Entry');
            $tLbl = !empty($it['chapter_link']) ? (string) $it['chapter_link'] : $topicLabel;
            $subj = !empty($it['subject']) ? (string) $it['subject'] : $subjectLabel;
            $cause = (string) ($it['primary_cause'] ?? 'Concept gap');
            $defaultTitle = !empty($it['corrective_action'])
                ? (string) $it['corrective_action']
                : sprintf('Follow-up revision: %s (%s)', $tLbl !== 'Topic not mapped' ? $tLbl : $testTitle, $qRef);

            // Check legacy planner_task_id linkage as well as autopsy_entry_uid linkage
            $legacyLinked = null;
            if (!empty($it['planner_task_id']) && isset($plannerLookup['by_task_id'][(string) $it['planner_task_id']])) {
                $legacyLinked = $plannerLookup['by_task_id'][(string) $it['planner_task_id']];
            } elseif (isset($plannerLookup['by_autopsy_uid'][$entryUid])) {
                $legacyLinked = $plannerLookup['by_autopsy_uid'][$entryUid];
            }
            if ($legacyLinked !== null && !isset($plannerLookup['by_autopsy_uid'][$cUid])) {
                $plannerLookup['by_autopsy_uid'][$cUid] = $legacyLinked;
            }

            $proposals[$cUid] = $this->hydrateCorrectionProposal(
                $cUid,
                'revisit_concept_lesson',
                $defaultTitle,
                sprintf('Self-reported %s entry classified as "%s".', $qRef, self::CAUSE_LABELS[$cause] ?? $cause),
                sprintf('%s · %s · %s', $testTitle, $qRef, $tLbl),
                $subj,
                $tLbl !== 'Topic not mapped' ? $tLbl : $testTitle,
                null,
                null,
                null,
                $qRef,
                false,
                30,
                $tomorrowStr,
                [
                    'is_mapped'       => false,
                    'resource_label'  => 'Student-defined action (no mapped course lesson on manual test log)',
                    'destination_url' => null,
                    'lesson_id'       => null,
                ],
                $savedDraftMap[$cUid] ?? null,
                $plannerLookup,
                $reviewQueueLookup,
                ['by_chk_q' => []],
                $studentId,
                0,
                1
            );
        }

        if (empty($proposals)) {
            $cUid = 'cor_score_' . $scoreId . '_general';
            $proposals[$cUid] = $this->hydrateCorrectionProposal(
                $cUid,
                'targeted_independent_practice',
                sprintf('Targeted follow-up practice for %s', $topicLabel !== 'Topic not mapped' ? $topicLabel : $testTitle),
                'Student-defined follow-up for aggregate test reflection.',
                sprintf('%s · %s', $testTitle, $topicLabel),
                $subjectLabel,
                $topicLabel !== 'Topic not mapped' ? $topicLabel : $testTitle,
                null,
                null,
                null,
                'Test',
                false,
                35,
                $tomorrowStr,
                [
                    'is_mapped'       => false,
                    'resource_label'  => 'Student-defined action (aggregate test record has no mapped lesson)',
                    'destination_url' => null,
                    'lesson_id'       => null,
                ],
                $savedDraftMap[$cUid] ?? null,
                $plannerLookup,
                $reviewQueueLookup,
                ['by_chk_q' => []],
                $studentId,
                0,
                1
            );
        }

        foreach ($savedDraftMap as $uid => $dItem) {
            if (isset($proposals[$uid])) {
                continue;
            }
            $aType = isset(self::CORRECTION_ACTION_TYPES[$dItem['action_type'] ?? '']) ? (string) $dItem['action_type'] : 'targeted_independent_practice';
            $proposals[$uid] = $this->hydrateCorrectionProposal(
                $uid,
                $aType,
                (string) ($dItem['title'] ?? 'Student-defined correction'),
                'Student-defined correction added during reflection.',
                $testTitle,
                (string) ($dItem['subject_name'] ?? $subjectLabel),
                (string) ($dItem['topic_label'] ?? ($topicLabel !== 'Topic not mapped' ? $topicLabel : $testTitle)),
                null,
                null,
                null,
                'Custom',
                false,
                30,
                $tomorrowStr,
                [
                    'is_mapped'       => false,
                    'resource_label'  => 'Student-defined action',
                    'destination_url' => null,
                    'lesson_id'       => null,
                ],
                $dItem,
                $plannerLookup,
                $reviewQueueLookup,
                ['by_chk_q' => []],
                $studentId,
                0,
                1
            );
        }

        return array_values($proposals);
    }

    /**
     * Save or update a single question's error classification, note, review flag, and proposed correction.
     * Enforces ownership, authoritative attempt immutability, enum/length validation,
     * `action_id` + `payload_hash` lost-response replay / modified-draft 409, and `expected_version` concurrency.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function saveQuestionReview(int $studentId, array $payload): array
    {
        $actionId = $this->requireValidActionId($payload);
        $selector = $this->parseAttemptSelector($payload);
        $expectedVersion = $this->requireExpectedVersion($payload);

        $isFlagged = !empty($payload['is_flagged_for_review']);
        $rawCause = trim((string) ($payload['primary_cause'] ?? ''));

        if (strtolower($rawCause) === 'silly mistake' || strtolower($rawCause) === 'silly_mistake') {
            throw new InvalidArgumentException('Avoid "silly mistake" as the only explanation. Choose the specific failure (such as Calculation or algebra error, or Misread question / missed condition).');
        }
        if ($rawCause !== '' && !isset(self::CAUSE_LABELS[$rawCause])) {
            throw new InvalidArgumentException('Invalid error classification code.');
        }

        $contributing = [];
        if (isset($payload['contributing_causes']) && is_array($payload['contributing_causes'])) {
            foreach ($payload['contributing_causes'] as $cc) {
                $ccTrim = trim((string) $cc);
                if ($ccTrim === '' || $ccTrim === $rawCause) {
                    continue;
                }
                if (!isset(self::CAUSE_LABELS[$ccTrim])) {
                    throw new InvalidArgumentException('Invalid contributing cause code: ' . $ccTrim);
                }
                $contributing[$ccTrim] = $ccTrim;
            }
        }
        $contributingList = array_values($contributing);
        sort($contributingList);

        $rawNote = isset($payload['note']) ? trim(sanitize_textarea_field((string) $payload['note'])) : '';
        if (mb_strlen($rawNote) > 500) {
            throw new InvalidArgumentException('Question note must be 500 characters or fewer.');
        }

        $propActionType = trim((string) ($payload['proposed_correction_type'] ?? ''));
        if ($propActionType !== '' && !isset(self::CORRECTION_ACTION_TYPES[$propActionType])) {
            throw new InvalidArgumentException('Invalid proposed_correction_type.');
        }
        $propCustomTitle = isset($payload['proposed_correction_note'])
            ? trim(sanitize_text_field((string) $payload['proposed_correction_note']))
            : '';
        if (mb_strlen($propCustomTitle) > 220) {
            throw new InvalidArgumentException('Proposed correction description must be 220 characters or fewer.');
        }

        $questionId = isset($payload['question_id']) && $payload['question_id'] !== '' && $payload['question_id'] !== null
            ? (int) $payload['question_id']
            : 0;
        $questionRefInput = trim(sanitize_text_field((string) ($payload['question_ref'] ?? '')));

        if ($selector['source_type'] === 'checkpoint_attempt' && $questionId <= 0) {
            throw new InvalidArgumentException('question_id is required for question-level assessment review.');
        }

        $hashData = [
            'op'                       => 'save_question',
            'attempt_key'              => $selector['attempt_key'],
            'question_id'              => $questionId,
            'question_ref'             => $questionRefInput,
            'primary_cause'            => $rawCause,
            'contributing_causes'      => $contributingList,
            'is_flagged_for_review'    => $isFlagged ? 1 : 0,
            'note'                     => $rawNote,
            'proposed_correction_type' => $propActionType,
            'proposed_correction_note' => $propCustomTitle,
        ];
        $payloadHash = hash('sha256', (string) wp_json_encode($hashData));

        return $this->withStudentAutopsyLock($studentId, function () use (
            $studentId,
            $actionId,
            $payloadHash,
            $selector,
            $expectedVersion,
            $questionId,
            $questionRefInput,
            $rawCause,
            $contributingList,
            $isFlagged,
            $rawNote,
            $propActionType,
            $propCustomTitle
        ): array {
            if (isset($this->simulatedFailures['write'])) {
                throw new RuntimeException($this->simulatedFailures['write']);
            }

            // Verify attempt ownership & eligibility first
            $attemptCtx = $this->verifyAndLoadAttemptQuestionContext($studentId, $selector, $questionId, $questionRefInput);

            if ($attemptCtx['outcome'] !== 'correct' && $rawCause === '') {
                throw new InvalidArgumentException('Select an error classification (or "Unsure / not classified") before saving.');
            }
            if ($attemptCtx['outcome'] === 'correct' && $rawCause === '' && !$isFlagged && $rawNote === '') {
                throw new InvalidArgumentException('Flag this correct answer for review or choose a cause/note before saving.');
            }
            $effectiveCause = $rawCause !== '' ? $rawCause : 'Not sure';

            $autopsy = $selector['source_type'] === 'checkpoint_attempt'
                ? $this->loadAutopsyForCheckpointAttemptReadOnly($studentId, $selector['id'])
                : $this->loadAutopsyForScoreIdReadOnly($studentId, $selector['id']);

            // 1. Check idempotent action_ledger_json BEFORE expected_version check so lost-response retries succeed cleanly
            $replay = $this->checkAutopsyActionLedger($studentId, $autopsy, $actionId, $payloadHash, $selector);
            if ($replay !== null) {
                return $replay;
            }

            // 2. Enforce expected_version concurrency guard
            $currentVersion = $autopsy !== null ? (int) $autopsy['version'] : 0;
            if ($expectedVersion !== $currentVersion) {
                throw new MockAutopsyConflictException(
                    'This analysis was updated in another tab or session. Latest saved state loaded.',
                    'version_conflict',
                    [
                        'current_version' => $currentVersion,
                        'workspace'       => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key']]),
                    ],
                    409
                );
            }

            $isFixture = !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true)) ? 1 : 0;
            $now = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
            $tAutopsies = $this->wpdb->prefix . 'cnm_mock_autopsies';
            $tItems = $this->wpdb->prefix . 'cnm_mock_autopsy_items';

            $this->wpdb->query('START TRANSACTION');
            try {
                if ($autopsy === null) {
                    $autopsyUid = 'aut_' . wp_generate_uuid4();
                    $nextVersion = 1;
                    $ledger = [
                        $actionId => [
                            'op'                => 'save_question',
                            'payload_hash'      => $payloadHash,
                            'version'           => $nextVersion,
                            'committed_at'      => $now,
                            'committed_summary' => [
                                'question_id'   => $questionId,
                                'question_ref'  => $attemptCtx['question_ref'],
                                'primary_cause' => $effectiveCause,
                                'note'          => $rawNote,
                            ],
                        ],
                    ];

                    $ins = $this->wpdb->insert($tAutopsies, [
                        'autopsy_uid'           => $autopsyUid,
                        'student_id'            => $studentId,
                        'score_id'              => $selector['source_type'] === 'test_score' ? $selector['id'] : null,
                        'source_type'           => $selector['source_type'],
                        'checkpoint_attempt_id' => $selector['source_type'] === 'checkpoint_attempt' ? $selector['id'] : null,
                        'status'                => 'in_progress',
                        'current_step'          => 1,
                        'notes'                 => '',
                        'action_ledger_json'    => wp_json_encode($ledger),
                        'version'               => $nextVersion,
                        'is_test_fixture'       => $isFixture,
                        'created_at'            => $now,
                        'updated_at'            => $now,
                    ]);
                    if ($ins === false) {
                        throw new RuntimeException('Failed to create Mock Autopsy draft record: ' . $this->wpdb->last_error);
                    }
                } else {
                    $autopsyUid = (string) $autopsy['autopsy_uid'];
                    $nextVersion = $currentVersion + 1;
                    $ledger = $this->decodeActionLedger($autopsy);
                    $ledger[$actionId] = [
                        'op'                => 'save_question',
                        'payload_hash'      => $payloadHash,
                        'version'           => $nextVersion,
                        'committed_at'      => $now,
                        'committed_summary' => [
                            'question_id'   => $questionId,
                            'question_ref'  => $attemptCtx['question_ref'],
                            'primary_cause' => $effectiveCause,
                            'note'          => $rawNote,
                        ],
                    ];
                    if (count($ledger) > 120) {
                        $ledger = array_slice($ledger, -120, 120, true);
                    }

                    $upd = $this->wpdb->update(
                        $tAutopsies,
                        [
                            'action_ledger_json' => wp_json_encode($ledger),
                            'version'            => $nextVersion,
                            'updated_at'         => $now,
                        ],
                        [
                            'id'      => (int) $autopsy['id'],
                            'version' => $currentVersion,
                        ]
                    );
                    if ($upd === false || $upd === 0) {
                        throw new RuntimeException('Concurrent edit detected while saving question review.');
                    }
                }

                // Upsert wp_cnm_mock_autopsy_items
                $existingItem = null;
                if ($selector['source_type'] === 'checkpoint_attempt') {
                    $existingItem = $this->wpdb->get_row($this->wpdb->prepare(
                        "SELECT * FROM {$tItems} WHERE autopsy_uid = %s AND question_id = %d LIMIT 1",
                        $autopsyUid,
                        $questionId
                    ), ARRAY_A);
                } elseif (!empty($attemptCtx['question_ref'])) {
                    $existingItem = $this->wpdb->get_row($this->wpdb->prepare(
                        "SELECT * FROM {$tItems} WHERE autopsy_uid = %s AND question_ref = %s LIMIT 1",
                        $autopsyUid,
                        $attemptCtx['question_ref']
                    ), ARRAY_A);
                }

                $propJson = ($propActionType !== '' || $propCustomTitle !== '')
                    ? wp_json_encode([
                        'action_type'  => $propActionType,
                        'custom_title' => $propCustomTitle,
                    ])
                    : null;

                $itemFields = [
                    'subject'                     => $attemptCtx['subject_name'],
                    'chapter_link'                => $attemptCtx['topic_mapped'] ? $attemptCtx['topic_label'] : null,
                    'outcome'                     => $attemptCtx['outcome'],
                    'primary_cause'               => $effectiveCause,
                    'contributing_causes'         => !empty($contributingList) ? implode(',', $contributingList) : '',
                    'what_happened'               => $rawNote,
                    'corrective_action'           => $propCustomTitle,
                    'corrective_action_type'      => $propActionType !== '' ? (self::CORRECTION_ACTION_TYPES[$propActionType]['task_type'] ?? 'Revision') : 'Revision',
                    'has_marking_data'            => $attemptCtx['has_marking_data'] ? 1 : 0,
                    'max_marks'                   => $attemptCtx['max_marks'],
                    'awarded_marks'               => $attemptCtx['awarded_marks'],
                    'marks_unearned'              => $attemptCtx['missed_positive_marks'],
                    'marks_penalty'               => $attemptCtx['negative_penalty_marks'],
                    'marks_difference'            => $attemptCtx['missed_positive_marks'] + $attemptCtx['negative_penalty_marks'],
                    'is_flagged_for_review'       => $isFlagged ? 1 : 0,
                    'is_classification_confirmed' => 1,
                    'proposed_correction_json'    => $propJson,
                    'updated_at'                  => $now,
                ];

                if ($existingItem !== null) {
                    $okItem = $this->wpdb->update($tItems, $itemFields, ['id' => (int) $existingItem['id']]);
                    if ($okItem === false) {
                        throw new RuntimeException('Failed to update question classification: ' . $this->wpdb->last_error);
                    }
                    $entryUid = (string) $existingItem['entry_uid'];
                } else {
                    $entryUid = 'ent_' . wp_generate_uuid4();
                    $insertFields = array_merge($itemFields, [
                        'entry_uid'             => $entryUid,
                        'autopsy_uid'           => $autopsyUid,
                        'student_id'            => $studentId,
                        'score_id'              => $selector['source_type'] === 'test_score' ? $selector['id'] : null,
                        'checkpoint_attempt_id' => $selector['source_type'] === 'checkpoint_attempt' ? $selector['id'] : null,
                        'question_id'           => $selector['source_type'] === 'checkpoint_attempt' ? $questionId : null,
                        'question_ref'          => $attemptCtx['question_ref'],
                        'question_type'         => 'MCQ Single',
                        'time_spent_seconds'    => (int) ($attemptCtx['time_spent_seconds'] ?? 0),
                        'action_task_published' => 0,
                        'is_test_fixture'       => $isFixture,
                        'created_at'            => $now,
                    ]);
                    $okItem = $this->wpdb->insert($tItems, $insertFields);
                    if ($okItem === false) {
                        throw new RuntimeException('Failed to save question classification: ' . $this->wpdb->last_error);
                    }
                }

                $this->wpdb->query('COMMIT');
            } catch (\Throwable $txErr) {
                $this->wpdb->query('ROLLBACK');
                throw $txErr;
            }

            return [
                'status'            => 'ok',
                'idempotent_replay' => false,
                'action_id'         => $actionId,
                'entry_uid'         => $entryUid,
                'version'           => $nextVersion,
                'workspace'         => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key']]),
            ];
        });
    }

    /**
     * Save analysis draft step, general reflection notes, and draft correction edits.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function saveDraftState(int $studentId, array $payload): array
    {
        $actionId = $this->requireValidActionId($payload);
        $selector = $this->parseAttemptSelector($payload);
        $expectedVersion = $this->requireExpectedVersion($payload);

        $step = isset($payload['current_step']) ? (int) $payload['current_step'] : 1;
        if ($step < 1 || $step > 3) {
            throw new InvalidArgumentException('current_step must be 1, 2, or 3.');
        }

        $notes = null;
        if (array_key_exists('notes', $payload) && $payload['notes'] !== null) {
            $notes = trim(sanitize_textarea_field((string) $payload['notes']));
            if (mb_strlen($notes) > 2000) {
                throw new InvalidArgumentException('Reflection notes must be 2000 characters or fewer.');
            }
        }

        $sanitizedCorrections = null;
        if (array_key_exists('corrections', $payload) && is_array($payload['corrections'])) {
            $sanitizedCorrections = $this->validateAndNormalizeCorrectionsInput($payload['corrections'], false);
        }

        $hashData = [
            'op'           => 'save_draft',
            'attempt_key'  => $selector['attempt_key'],
            'current_step' => $step,
            'notes'        => $notes,
            'corrections'  => $sanitizedCorrections,
        ];
        $payloadHash = hash('sha256', (string) wp_json_encode($hashData));

        return $this->withStudentAutopsyLock($studentId, function () use (
            $studentId,
            $actionId,
            $payloadHash,
            $selector,
            $expectedVersion,
            $step,
            $notes,
            $sanitizedCorrections
        ): array {
            if (isset($this->simulatedFailures['write'])) {
                throw new RuntimeException($this->simulatedFailures['write']);
            }

            // Ensure attempt exists, belongs to student, and is completed
            $this->verifyAttemptOwnershipAndCompletion($studentId, $selector);

            $autopsy = $selector['source_type'] === 'checkpoint_attempt'
                ? $this->loadAutopsyForCheckpointAttemptReadOnly($studentId, $selector['id'])
                : $this->loadAutopsyForScoreIdReadOnly($studentId, $selector['id']);

            $replay = $this->checkAutopsyActionLedger($studentId, $autopsy, $actionId, $payloadHash, $selector);
            if ($replay !== null) {
                return $replay;
            }

            $currentVersion = $autopsy !== null ? (int) $autopsy['version'] : 0;
            if ($expectedVersion !== $currentVersion) {
                throw new MockAutopsyConflictException(
                    'This analysis draft changed in another tab or window. Latest saved state loaded.',
                    'version_conflict',
                    [
                        'current_version' => $currentVersion,
                        'workspace'       => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key']]),
                    ],
                    409
                );
            }

            $isFixture = !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true)) ? 1 : 0;
            $now = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
            $tAutopsies = $this->wpdb->prefix . 'cnm_mock_autopsies';

            if ($autopsy === null) {
                $autopsyUid = 'aut_' . wp_generate_uuid4();
                $nextVersion = 1;
                $ledger = [
                    $actionId => [
                        'op'                => 'save_draft',
                        'payload_hash'      => $payloadHash,
                        'version'           => $nextVersion,
                        'committed_at'      => $now,
                        'committed_summary' => ['current_step' => $step, 'notes' => $notes ?? ''],
                    ],
                ];
                $ins = $this->wpdb->insert($tAutopsies, [
                    'autopsy_uid'               => $autopsyUid,
                    'student_id'                => $studentId,
                    'score_id'                  => $selector['source_type'] === 'test_score' ? $selector['id'] : null,
                    'source_type'               => $selector['source_type'],
                    'checkpoint_attempt_id'     => $selector['source_type'] === 'checkpoint_attempt' ? $selector['id'] : null,
                    'status'                    => 'in_progress',
                    'current_step'              => $step,
                    'notes'                     => $notes ?? '',
                    'selected_corrections_json' => $sanitizedCorrections !== null ? wp_json_encode($sanitizedCorrections) : null,
                    'action_ledger_json'        => wp_json_encode($ledger),
                    'version'                   => $nextVersion,
                    'is_test_fixture'           => $isFixture,
                    'created_at'                => $now,
                    'updated_at'                => $now,
                ]);
                if ($ins === false) {
                    throw new RuntimeException('Failed to create Mock Autopsy draft: ' . $this->wpdb->last_error);
                }
            } else {
                $nextVersion = $currentVersion + 1;
                $ledger = $this->decodeActionLedger($autopsy);
                $ledger[$actionId] = [
                    'op'                => 'save_draft',
                    'payload_hash'      => $payloadHash,
                    'version'           => $nextVersion,
                    'committed_at'      => $now,
                    'committed_summary' => [
                        'current_step' => $step,
                        'notes'        => $notes !== null ? $notes : (string) ($autopsy['notes'] ?? ''),
                    ],
                ];
                if (count($ledger) > 120) {
                    $ledger = array_slice($ledger, -120, 120, true);
                }

                $updateFields = [
                    'current_step'       => $step,
                    'action_ledger_json' => wp_json_encode($ledger),
                    'version'            => $nextVersion,
                    'updated_at'         => $now,
                ];
                if ($notes !== null) {
                    $updateFields['notes'] = $notes;
                }
                if ($sanitizedCorrections !== null) {
                    $updateFields['selected_corrections_json'] = wp_json_encode($sanitizedCorrections);
                }

                $upd = $this->wpdb->update(
                    $tAutopsies,
                    $updateFields,
                    [
                        'id'      => (int) $autopsy['id'],
                        'version' => $currentVersion,
                    ]
                );
                if ($upd === false || $upd === 0) {
                    throw new RuntimeException('Concurrent edit detected while saving draft.');
                }
            }

            return [
                'status'            => 'ok',
                'idempotent_replay' => false,
                'action_id'         => $actionId,
                'version'           => $nextVersion,
                'workspace'         => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key']]),
            ];
        });
    }

    /**
     * Step 3: Publish selected corrections idempotently into canonical `power_planner`
     * (dated or unscheduled, timed or untimed), optionally link student-confirmed items
     * to Revision Queue / Reassessment, and complete the analysis (including when 0 tasks are selected).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function applyCorrectionsAndComplete(int $studentId, array $payload): array
    {
        $actionId = $this->requireValidActionId($payload);
        $selector = $this->parseAttemptSelector($payload);
        $expectedVersion = $this->requireExpectedVersion($payload);
        $completeAnalysis = !array_key_exists('complete_analysis', $payload) || !empty($payload['complete_analysis']);

        $rawCorrections = isset($payload['corrections']) && is_array($payload['corrections']) ? $payload['corrections'] : [];
        $normalizedCorrections = $this->validateAndNormalizeCorrectionsInput($rawCorrections, true);

        $notes = null;
        if (array_key_exists('notes', $payload) && $payload['notes'] !== null) {
            $notes = trim(sanitize_textarea_field((string) $payload['notes']));
            if (mb_strlen($notes) > 2000) {
                throw new InvalidArgumentException('Reflection notes must be 2000 characters or fewer.');
            }
        }

        $expectedPlannerRevision = null;
        if (array_key_exists('expected_planner_revision', $payload) && $payload['expected_planner_revision'] !== null && $payload['expected_planner_revision'] !== '') {
            if (!is_numeric($payload['expected_planner_revision']) || (int) $payload['expected_planner_revision'] < 0) {
                throw new InvalidArgumentException('Invalid expected_planner_revision.');
            }
            $expectedPlannerRevision = (int) $payload['expected_planner_revision'];
        }

        $hashData = [
            'op'                => 'apply_corrections',
            'attempt_key'       => $selector['attempt_key'],
            'complete_analysis' => $completeAnalysis ? 1 : 0,
            'notes'             => $notes,
            'corrections'       => $normalizedCorrections,
        ];
        $payloadHash = hash('sha256', (string) wp_json_encode($hashData));

        return $this->withStudentAutopsyLock($studentId, function () use (
            $studentId,
            $actionId,
            $payloadHash,
            $selector,
            $expectedVersion,
            $expectedPlannerRevision,
            $completeAnalysis,
            $notes,
            $normalizedCorrections
        ): array {
            if (isset($this->simulatedFailures['write'])) {
                throw new RuntimeException($this->simulatedFailures['write']);
            }

            $attemptMeta = $this->verifyAttemptOwnershipAndCompletion($studentId, $selector);

            $autopsy = $selector['source_type'] === 'checkpoint_attempt'
                ? $this->loadAutopsyForCheckpointAttemptReadOnly($studentId, $selector['id'])
                : $this->loadAutopsyForScoreIdReadOnly($studentId, $selector['id']);

            // 1. Check idempotent action_ledger_json BEFORE version / planner revision checks
            $replay = $this->checkAutopsyActionLedger($studentId, $autopsy, $actionId, $payloadHash, $selector);
            if ($replay !== null) {
                return $replay;
            }

            // 2. Enforce autopsy expected_version concurrency guard
            $currentVersion = $autopsy !== null ? (int) $autopsy['version'] : 0;
            if ($expectedVersion !== $currentVersion) {
                throw new MockAutopsyConflictException(
                    'This analysis was modified in another tab. Review the latest saved state before applying corrections.',
                    'version_conflict',
                    [
                        'current_version' => $currentVersion,
                        'workspace'       => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key']]),
                    ],
                    409
                );
            }

            // 3. Determine which corrections need canonical planner task creation vs already linked vs skipped
            $plannerLookup = $this->loadPlannerTasksLookupReadOnly($studentId);
            $currentPlannerRevision = (int) $plannerLookup['revision'];

            $toPublishToPlanner = [];
            $alreadyLinkedList = [];
            $skippedCount = 0;

            foreach ($normalizedCorrections as $cor) {
                if ($cor['schedule_choice'] === 'skip') {
                    $skippedCount++;
                    continue;
                }
                $cUid = $cor['correction_uid'];
                if (isset($plannerLookup['by_autopsy_uid'][$cUid])) {
                    $alreadyLinkedList[] = [
                        'correction_uid' => $cUid,
                        'task_id'        => $plannerLookup['by_autopsy_uid'][$cUid]['id'],
                        'status'         => $plannerLookup['by_autopsy_uid'][$cUid]['status'],
                    ];
                    continue;
                }
                $toPublishToPlanner[] = $cor;
            }

            // 4. If adding >= 1 new task to canonical power_planner, enforce expected_planner_revision check first!
            if (!empty($toPublishToPlanner)) {
                if ($expectedPlannerRevision === null) {
                    throw new InvalidArgumentException('expected_planner_revision is required when adding corrections to your study plan.');
                }
                if ($expectedPlannerRevision !== $currentPlannerRevision) {
                    throw new MockAutopsyConflictException(
                        'Your study plan was updated in another tab or tool. Review the refreshed plan comparison below before adding these corrections.',
                        'planner_revision_conflict',
                        [
                            'current_planner_revision'  => $currentPlannerRevision,
                            'expected_planner_revision' => $expectedPlannerRevision,
                            'planner_context'           => $plannerLookup['context'],
                            'workspace'                 => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key']]),
                        ],
                        409
                    );
                }
            }

            // 5. Publish selected tasks idempotently to canonical power_planner via PlanJourneyService::createTask
            $createdTasks = [];
            $runningPlannerRevision = $currentPlannerRevision;
            foreach ($toPublishToPlanner as $cor) {
                $cUid = $cor['correction_uid'];
                $taskActionId = 'ma_plan_' . substr(hash('sha256', $studentId . ':' . $actionId . ':' . $cUid), 0, 28);
                $isUnscheduled = ($cor['schedule_choice'] === 'unscheduled');

                $taskPayload = [
                    'title'                => $cor['title'],
                    'subject'              => $cor['subject_name'] !== '' ? $cor['subject_name'] : 'General',
                    'chapter'              => $cor['topic_label'] !== '' && $cor['topic_label'] !== 'Topic not mapped'
                        ? $cor['topic_label']
                        : $attemptMeta['test_title'],
                    'topic_id'             => $cor['topic_id'],
                    'sub_topic_id'         => $cor['sub_topic_id'],
                    'task_type'            => self::CORRECTION_ACTION_TYPES[$cor['action_type']]['task_type'] ?? 'Revision',
                    'is_unscheduled'       => $isUnscheduled,
                    'schedule_mode'        => $isUnscheduled ? 'unscheduled' : 'scheduled',
                    'date'                 => $isUnscheduled ? null : $cor['scheduled_date'],
                    'is_untimed'           => $cor['is_untimed'],
                    'duration'             => $cor['is_untimed'] ? null : $cor['estimated_minutes'],
                    'priority'             => 'High',
                    'priority_reason'      => 'Mock Autopsy follow-up from ' . $attemptMeta['test_title'],
                    'objective'            => $cor['why_suggested'],
                    'completion_criterion' => 'Complete follow-up independently without relying on worked solutions.',
                    'origin'               => 'mock_autopsy',
                    'source'               => (!empty($cor['lesson_id']) && (int) $cor['lesson_id'] > 0) ? 'lesson' : 'mock_autopsy',
                    'source_id'            => (!empty($cor['lesson_id']) && (int) $cor['lesson_id'] > 0) ? (int) $cor['lesson_id'] : null,
                    'source_url'           => $cor['destination_url'],
                    'source_title'         => $attemptMeta['test_title'],
                    'autopsy_entry_uid'    => $cUid,
                    'is_autopsy_task'      => true,
                    'action_id'            => $taskActionId,
                    'expected_revision'    => $runningPlannerRevision,
                ];

                try {
                    $taskRes = $this->planService->createTask($studentId, $taskPayload);
                    $runningPlannerRevision = (int) ($taskRes['revision'] ?? $runningPlannerRevision);
                    $createdTasks[] = [
                        'correction_uid'  => $cUid,
                        'task_id'         => $taskRes['task']['id'] ?? null,
                        'scheduled_date'  => $taskRes['task']['scheduled_date'] ?? null,
                        'is_unscheduled'  => !empty($taskRes['task']['is_unscheduled']),
                        'already_existed' => !empty($taskRes['already_existed']),
                    ];
                } catch (StalePlannerConflictException $pEx) {
                    $freshPlanner = $this->loadPlannerTasksLookupReadOnly($studentId);
                    throw new MockAutopsyConflictException(
                        'Your study plan changed while saving. Review the refreshed plan comparison and retry.',
                        'planner_revision_conflict',
                        [
                            'current_planner_revision' => (int) $freshPlanner['revision'],
                            'planner_context'          => $freshPlanner['context'],
                            'workspace'                => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key']]),
                        ],
                        409
                    );
                }
            }

            // 6. Link student-confirmed revision / reassessment items where requested & eligible
            $revisionLinked = [];
            foreach ($normalizedCorrections as $cor) {
                if ($cor['schedule_choice'] === 'skip') {
                    continue;
                }
                $wantsRevision = !empty($cor['enqueue_revision']) || ($cor['action_type'] === 'schedule_reassessment');
                if (!$wantsRevision) {
                    continue;
                }
                if ($selector['source_type'] === 'checkpoint_attempt' && !empty($cor['question_id'])) {
                    $revRes = $this->enqueueCheckpointQuestionToRevisionAndReassessment(
                        $studentId,
                        $selector['id'],
                        (int) $cor['question_id'],
                        $cor['scheduled_date'] ?: null
                    );
                    if ($revRes !== null) {
                        $revisionLinked[] = $revRes;
                    }
                }
            }

            // 7. Persist autopsy completion / draft state + action_ledger_json
            $isFixture = !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true)) ? 1 : 0;
            $now = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
            $tAutopsies = $this->wpdb->prefix . 'cnm_mock_autopsies';
            $nextVersion = $currentVersion + 1;
            $targetStatus = $completeAnalysis ? 'completed' : ($autopsy['status'] ?? 'in_progress');
            $reviewedAt = $completeAnalysis ? ($autopsy['reviewed_at'] ?? $now) : ($autopsy['reviewed_at'] ?? null);

            $committedSummary = [
                'created_tasks'         => $createdTasks,
                'tasks_created_count'   => count($createdTasks),
                'already_linked'        => $alreadyLinkedList,
                'already_linked_count'  => count($alreadyLinkedList),
                'revision_linked'       => $revisionLinked,
                'revision_linked_count' => count($revisionLinked),
                'skipped_count'         => $skippedCount,
                'completed_analysis'    => $completeAnalysis,
                'planner_revision'      => $runningPlannerRevision,
            ];

            if ($autopsy === null) {
                $autopsyUid = 'aut_' . wp_generate_uuid4();
                $ledger = [
                    $actionId => [
                        'op'                => 'apply_corrections',
                        'payload_hash'      => $payloadHash,
                        'version'           => $nextVersion,
                        'committed_at'      => $now,
                        'committed_summary' => $committedSummary,
                    ],
                ];
                $ins = $this->wpdb->insert($tAutopsies, [
                    'autopsy_uid'               => $autopsyUid,
                    'student_id'                => $studentId,
                    'score_id'                  => $selector['source_type'] === 'test_score' ? $selector['id'] : null,
                    'source_type'               => $selector['source_type'],
                    'checkpoint_attempt_id'     => $selector['source_type'] === 'checkpoint_attempt' ? $selector['id'] : null,
                    'status'                    => $targetStatus,
                    'current_step'              => 3,
                    'notes'                     => $notes ?? '',
                    'selected_corrections_json' => wp_json_encode($normalizedCorrections),
                    'action_ledger_json'        => wp_json_encode($ledger),
                    'reviewed_at'               => $reviewedAt,
                    'version'                   => $nextVersion,
                    'is_test_fixture'           => $isFixture,
                    'created_at'                => $now,
                    'updated_at'                => $now,
                ]);
                if ($ins === false) {
                    throw new RuntimeException('Failed to persist Mock Autopsy completion: ' . $this->wpdb->last_error);
                }
            } else {
                $ledger = $this->decodeActionLedger($autopsy);
                $ledger[$actionId] = [
                    'op'                => 'apply_corrections',
                    'payload_hash'      => $payloadHash,
                    'version'           => $nextVersion,
                    'committed_at'      => $now,
                    'committed_summary' => $committedSummary,
                ];
                if (count($ledger) > 120) {
                    $ledger = array_slice($ledger, -120, 120, true);
                }

                $updFields = [
                    'status'                    => $targetStatus,
                    'current_step'              => 3,
                    'selected_corrections_json' => wp_json_encode($normalizedCorrections),
                    'action_ledger_json'        => wp_json_encode($ledger),
                    'reviewed_at'               => $reviewedAt,
                    'version'                   => $nextVersion,
                    'updated_at'                => $now,
                ];
                if ($notes !== null) {
                    $updFields['notes'] = $notes;
                }
                $upd = $this->wpdb->update(
                    $tAutopsies,
                    $updFields,
                    [
                        'id'      => (int) $autopsy['id'],
                        'version' => $currentVersion,
                    ]
                );
                if ($upd === false) {
                    throw new RuntimeException('Failed to update Mock Autopsy record: ' . $this->wpdb->last_error);
                }
            }

            // Link planner_task_id back onto wp_cnm_mock_autopsy_items for provenance convenience
            if ($autopsy !== null && !empty($createdTasks)) {
                $tItems = $this->wpdb->prefix . 'cnm_mock_autopsy_items';
                foreach ($createdTasks as $ct) {
                    if (!empty($ct['task_id']) && preg_match('/_q(\d+)_/', (string) $ct['correction_uid'], $qm)) {
                        $this->wpdb->update(
                            $tItems,
                            [
                                'action_task_published' => 1,
                                'planner_task_id'       => (string) $ct['task_id'],
                                'updated_at'            => $now,
                            ],
                            [
                                'autopsy_uid' => (string) $autopsy['autopsy_uid'],
                                'question_id' => (int) $qm[1],
                            ]
                        );
                    }
                }
            }

            return [
                'status'            => 'ok',
                'idempotent_replay' => false,
                'action_id'         => $actionId,
                'version'           => $nextVersion,
                'summary'           => $committedSummary,
                'workspace'         => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key']]),
            ];
        });
    }

    /**
     * Strip private student reflections, personal notes, doubt links, and internal ledger metadata
     * for read-only parent views (Section 11).
     *
     * @param array<string, mixed> $workspace
     * @return array<string, mixed>
     */
    public static function filterWorkspaceForParent(array $workspace): array
    {
        $workspace['can_edit'] = false;
        $workspace['is_parent_view'] = true;

        if (isset($workspace['autopsy']) && is_array($workspace['autopsy'])) {
            $workspace['autopsy']['notes'] = '';
            $workspace['autopsy']['notes_redacted_for_parent'] = true;
        }

        if (isset($workspace['questions']) && is_array($workspace['questions'])) {
            foreach ($workspace['questions'] as &$q) {
                if (!is_array($q)) {
                    continue;
                }
                $q['note'] = '';
                $q['proposed_correction_note'] = '';
                $q['doubt_url'] = null;
            }
            unset($q);
        }

        if (isset($workspace['self_reported_entries']) && is_array($workspace['self_reported_entries'])) {
            foreach ($workspace['self_reported_entries'] as &$sre) {
                if (!is_array($sre)) {
                    continue;
                }
                $sre['note'] = '';
            }
            unset($sre);
        }

        return $workspace;
    }

    /**
     * @return array<int, array{code:string,label:string}>
     */
    public function getCauseTaxonomyOptions(): array
    {
        $out = [];
        foreach (self::CAUSE_LABELS as $code => $label) {
            $out[] = [
                'code'  => $code,
                'label' => $label,
            ];
        }
        return $out;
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
     * @template T
     * @param callable():T $fn
     * @return T
     */
    protected function withStudentAutopsyLock(int $studentId, callable $fn): mixed
    {
        $lockName = 'cnm_mock_autopsy_lock_' . $studentId;
        $got = (int) $this->wpdb->get_var($this->wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lockName));
        if ($got !== 1) {
            throw new MockAutopsyConflictException('Mock Autopsy is busy processing an earlier save. Please retry.', 'autopsy_lock_timeout', [], 409);
        }
        try {
            return $fn();
        } finally {
            $this->wpdb->query($this->wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lockName));
        }
    }

    /**
     * @param array<string, mixed>|null                 $autopsy
     * @param array{source_type:string,id:int,attempt_key:string} $selector
     * @return array<string, mixed>|null
     */
    protected function checkAutopsyActionLedger(
        int $studentId,
        ?array $autopsy,
        string $actionId,
        string $payloadHash,
        array $selector
    ): ?array {
        if ($autopsy === null) {
            return null;
        }
        $ledger = $this->decodeActionLedger($autopsy);
        if (!isset($ledger[$actionId]) || !is_array($ledger[$actionId])) {
            return null;
        }

        $stored = $ledger[$actionId];
        $storedHash = (string) ($stored['payload_hash'] ?? '');
        if ($storedHash !== '' && hash_equals($storedHash, $payloadHash)) {
            return [
                'status'            => 'ok',
                'idempotent_replay' => true,
                'action_id'         => $actionId,
                'version'           => (int) $autopsy['version'],
                'summary'           => $stored['committed_summary'] ?? null,
                'workspace'         => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key']]),
            ];
        }

        throw new MockAutopsyConflictException(
            'Your previous save already succeeded on the server, and your draft has since been edited. Review the committed record before saving new changes as a fresh action.',
            'action_already_committed_modified_draft',
            [
                'action_id'        => $actionId,
                'current_version'  => (int) $autopsy['version'],
                'committed_record' => $stored['committed_summary'] ?? null,
                'workspace'        => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key']]),
            ],
            409
        );
    }

    /**
     * @param array<string, mixed>|null $autopsy
     * @return array<string, array<string, mixed>>
     */
    protected function decodeActionLedger(?array $autopsy): array
    {
        if ($autopsy === null || empty($autopsy['action_ledger_json'])) {
            return [];
        }
        $decoded = json_decode((string) $autopsy['action_ledger_json'], true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array{source_type:string,id:int,attempt_key:string} $selector
     * @return array<string, mixed>
     */
    protected function verifyAttemptOwnershipAndCompletion(int $studentId, array $selector): array
    {
        if ($selector['source_type'] === 'checkpoint_attempt') {
            $tAttempts = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
            $tCheckpoints = $this->wpdb->prefix . 'cnm_checkpoints';
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT att.id, att.student_id, att.status, att.checkpoint_id, att.lesson_id, chk.title AS checkpoint_title
                 FROM {$tAttempts} att
                 LEFT JOIN {$tCheckpoints} chk ON att.checkpoint_id = chk.id
                 WHERE att.id = %d LIMIT 1",
                $selector['id']
            ), ARRAY_A);
            if (!$row) {
                throw new MockAutopsyConflictException('Assessment attempt not found.', 'attempt_not_found', [], 404);
            }
            if ((int) $row['student_id'] !== $studentId) {
                throw new MockAutopsyConflictException('Forbidden: you cannot modify another student\'s test analysis.', 'attempt_ownership_denied', [], 403);
            }
            if (($row['status'] ?? '') !== 'completed') {
                throw new InvalidArgumentException('Only completed test attempts can be analysed in Mock Autopsy.');
            }
            return [
                'test_title' => trim((string) ($row['checkpoint_title'] ?? '')) ?: ('Assessment Attempt #' . $selector['id']),
                'lesson_id'  => (int) ($row['lesson_id'] ?? 0),
            ];
        }

        $tScores = $this->wpdb->prefix . 'cnm_test_scores';
        $tRecords = $this->wpdb->prefix . 'cnm_test_records';
        $sRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT s.score_id, s.student_id, s.test_name_custom, r.test_name
             FROM {$tScores} s
             LEFT JOIN {$tRecords} r ON s.test_id = r.test_id
             WHERE s.score_id = %d LIMIT 1",
            $selector['id']
        ), ARRAY_A);
        if (!$sRow) {
            throw new MockAutopsyConflictException('Test score record not found.', 'attempt_not_found', [], 404);
        }
        if ((int) $sRow['student_id'] !== $studentId) {
            throw new MockAutopsyConflictException('Forbidden: you cannot modify another student\'s test analysis.', 'attempt_ownership_denied', [], 403);
        }
        $title = trim((string) ($sRow['test_name'] ?? '')) ?: (trim((string) ($sRow['test_name_custom'] ?? '')) ?: ('Test Attempt #' . $selector['id']));
        return [
            'test_title' => $title,
            'lesson_id'  => 0,
        ];
    }

    /**
     * @param array{source_type:string,id:int,attempt_key:string} $selector
     * @return array<string, mixed>
     */
    protected function verifyAndLoadAttemptQuestionContext(
        int $studentId,
        array $selector,
        int $questionId,
        string $questionRefInput
    ): array {
        if ($selector['source_type'] === 'checkpoint_attempt') {
            $tAttempts = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$tAttempts} WHERE id = %d LIMIT 1",
                $selector['id']
            ), ARRAY_A);
            if (!$row) {
                throw new MockAutopsyConflictException('Assessment attempt not found.', 'attempt_not_found', [], 404);
            }
            if ((int) $row['student_id'] !== $studentId) {
                throw new MockAutopsyConflictException('Forbidden: attempt belongs to another student.', 'attempt_ownership_denied', [], 403);
            }
            if (($row['status'] ?? '') !== 'completed') {
                throw new InvalidArgumentException('Only completed test attempts can be analysed in Mock Autopsy.');
            }

            $snapshot = !empty($row['snapshot_data']) ? (json_decode((string) $row['snapshot_data'], true) ?: []) : [];
            $results = !empty($row['detailed_results']) ? (json_decode((string) $row['detailed_results'], true) ?: []) : [];
            $scheme = $this->extractMarkingSchemeFromSnapshot($snapshot, (int) $row['total_questions'], (float) $row['score_obtained']);

            $qIdx = 0;
            $matchedRes = null;
            $matchedRef = '';
            foreach ($results as $res) {
                if (!is_array($res)) {
                    continue;
                }
                $qIdx++;
                if ((int) ($res['question_id'] ?? 0) === $questionId) {
                    $matchedRes = $res;
                    $matchedRef = 'Q' . $qIdx;
                    break;
                }
            }
            if ($matchedRes === null) {
                throw new InvalidArgumentException('Question #' . $questionId . ' does not belong to this assessment attempt.');
            }

            $isUnattempted = !empty($matchedRes['is_unattempted']) || (($matchedRes['user_choice'] ?? null) === null || ($matchedRes['user_choice'] ?? '') === '');
            $isCorrect = !$isUnattempted && !empty($matchedRes['is_correct']);
            $outcome = $isUnattempted ? 'unattempted' : ($isCorrect ? 'correct' : 'incorrect');
            $pts = $this->computeQuestionMarks($outcome, $scheme);

            $subTopicId = !empty($matchedRes['sub_topic_id']) ? (int) $matchedRes['sub_topic_id'] : null;
            $topicId = !empty($matchedRes['topic_id']) ? (int) $matchedRes['topic_id'] : null;
            $subjectId = !empty($matchedRes['subject_id']) ? (int) $matchedRes['subject_id'] : null;
            $tax = ($subTopicId || $topicId || $subjectId)
                ? $this->courseRepo->resolveAcademicTaxonomy($subTopicId, $topicId, $subjectId)
                : [];
            $subjName = !empty($tax['subject_name']) ? (string) $tax['subject_name'] : 'General';
            $topLbl = !empty($tax['sub_topic_name']) ? (string) $tax['sub_topic_name'] : (!empty($tax['topic_name']) ? (string) $tax['topic_name'] : '');

            return [
                'question_ref'           => $matchedRef,
                'outcome'                => $outcome,
                'subject_name'           => $subjName,
                'topic_mapped'           => $topLbl !== '',
                'topic_label'            => $topLbl !== '' ? $topLbl : 'Topic not mapped',
                'has_marking_data'       => !empty($scheme['available']),
                'max_marks'              => $pts['max'],
                'awarded_marks'          => $pts['awarded'],
                'missed_positive_marks'  => $pts['missed_positive'],
                'negative_penalty_marks' => $pts['negative_penalty'],
                'time_spent_seconds'     => isset($matchedRes['time_spent_seconds']) && is_numeric($matchedRes['time_spent_seconds']) ? (int) $matchedRes['time_spent_seconds'] : 0,
            ];
        }

        // Aggregate score self-reported reflection entry
        $this->verifyAttemptOwnershipAndCompletion($studentId, $selector);
        $qRef = $questionRefInput !== '' ? substr($questionRefInput, 0, 32) : 'Reflection';
        return [
            'question_ref'           => $qRef,
            'outcome'                => 'incorrect',
            'subject_name'           => 'General',
            'topic_mapped'           => false,
            'topic_label'            => 'Topic not mapped',
            'has_marking_data'       => false,
            'max_marks'              => 0.0,
            'awarded_marks'          => 0.0,
            'missed_positive_marks'  => 0.0,
            'negative_penalty_marks' => 0.0,
            'time_spent_seconds'     => 0,
        ];
    }

    /**
     * @param array<int, mixed> $rawList
     * @return array<int, array<string, mixed>>
     */
    protected function validateAndNormalizeCorrectionsInput(array $rawList, bool $strictDates): array
    {
        if (count($rawList) > 60) {
            throw new InvalidArgumentException('Too many correction items in a single submission.');
        }

        $out = [];
        $seenUids = [];
        foreach ($rawList as $idx => $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Invalid correction entry at index ' . $idx . '.');
            }
            $cUid = trim(sanitize_text_field((string) ($item['correction_uid'] ?? '')));
            if ($cUid === '' || strlen($cUid) > 96 || !preg_match('/^[A-Za-z0-9_\-:.]+$/', $cUid)) {
                throw new InvalidArgumentException('Valid correction_uid is required for every correction item.');
            }
            if (isset($seenUids[$cUid])) {
                continue;
            }
            $seenUids[$cUid] = true;

            $actionType = trim((string) ($item['action_type'] ?? 'rework_without_solution'));
            if (!isset(self::CORRECTION_ACTION_TYPES[$actionType])) {
                throw new InvalidArgumentException('Invalid correction action_type: ' . $actionType);
            }

            $scheduleChoice = strtolower(trim((string) ($item['schedule_choice'] ?? 'skip')));
            if (!in_array($scheduleChoice, ['dated', 'unscheduled', 'skip'], true)) {
                throw new InvalidArgumentException('Invalid schedule_choice. Expected dated, unscheduled, or skip.');
            }

            $title = trim(sanitize_text_field((string) ($item['title'] ?? '')));
            if ($title === '' && $scheduleChoice !== 'skip') {
                throw new InvalidArgumentException('Correction title is required.');
            }
            if ($title === '') {
                $title = self::CORRECTION_ACTION_TYPES[$actionType]['label'];
            }
            if (mb_strlen($title) > 220) {
                throw new InvalidArgumentException('Correction title must be 220 characters or fewer.');
            }

            $isUntimed = !empty($item['is_untimed'])
                || (!array_key_exists('estimated_minutes', $item))
                || $item['estimated_minutes'] === null
                || $item['estimated_minutes'] === ''
                || (is_numeric($item['estimated_minutes']) && (int) $item['estimated_minutes'] === 0);

            $minutes = null;
            if (!$isUntimed) {
                if (!is_numeric($item['estimated_minutes'])) {
                    throw new InvalidArgumentException('estimated_minutes must be numeric.');
                }
                $minutes = (int) $item['estimated_minutes'];
                if ($minutes < 5 || $minutes > 480) {
                    throw new InvalidArgumentException('Estimated effort must be between 5 and 480 minutes, or marked untimed.');
                }
            }

            $scheduledDate = null;
            if ($scheduleChoice === 'dated') {
                $rawDate = trim((string) ($item['scheduled_date'] ?? ''));
                if ($rawDate === '' && !$strictDates) {
                    $scheduledDate = (new DateTimeImmutable('now', $this->timezone))->modify('+1 day')->format('Y-m-d');
                } else {
                    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawDate, $dm)
                        || !checkdate((int) $dm[2], (int) $dm[3], (int) $dm[1])) {
                        throw new InvalidArgumentException('Valid YYYY-MM-DD scheduled_date is required when choosing a date.');
                    }
                    $scheduledDate = $rawDate;
                }
            }

            $out[] = [
                'correction_uid'    => $cUid,
                'action_type'       => $actionType,
                'title'             => $title,
                'why_suggested'     => trim(sanitize_textarea_field((string) ($item['why_suggested'] ?? ''))),
                'subject_name'      => trim(sanitize_text_field((string) ($item['subject_name'] ?? 'General'))),
                'topic_label'       => trim(sanitize_text_field((string) ($item['topic_label'] ?? ''))),
                'topic_id'          => (!empty($item['topic_id']) && is_numeric($item['topic_id'])) ? (int) $item['topic_id'] : null,
                'sub_topic_id'      => (!empty($item['sub_topic_id']) && is_numeric($item['sub_topic_id'])) ? (int) $item['sub_topic_id'] : null,
                'question_id'       => (!empty($item['question_id']) && is_numeric($item['question_id'])) ? (int) $item['question_id'] : null,
                'question_ref'      => trim(sanitize_text_field((string) ($item['question_ref'] ?? ''))),
                'lesson_id'         => (!empty($item['lesson_id']) && is_numeric($item['lesson_id'])) ? (int) $item['lesson_id'] : null,
                'destination_url'   => !empty($item['destination_url']) ? esc_url_raw((string) $item['destination_url']) : null,
                'is_untimed'        => $isUntimed,
                'estimated_minutes' => $minutes,
                'schedule_choice'   => $scheduleChoice,
                'scheduled_date'    => $scheduledDate,
                'enqueue_revision'  => !empty($item['enqueue_revision']),
                'is_custom'         => !empty($item['is_custom']),
            ];
        }

        return $out;
    }

    /**
     * Enqueue an eligible missed checkpoint question into `wp_cnm_review_items` and
     * `wp_cnm_practice_reassessments` idempotently using the exact canonical REINFORCE UID
     * (`rq_chk_{student}_{checkpoint}_q{qid}_v{ver}`).
     *
     * @return array<string, mixed>|null
     */
    protected function enqueueCheckpointQuestionToRevisionAndReassessment(
        int $studentId,
        int $attemptId,
        int $questionId,
        ?string $dueDate
    ): ?array {
        $tAttempts = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        $tCheckpoints = $this->wpdb->prefix . 'cnm_checkpoints';
        $attempt = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT att.*, chk.title AS checkpoint_title, chk.version AS chk_ver
             FROM {$tAttempts} att
             LEFT JOIN {$tCheckpoints} chk ON att.checkpoint_id = chk.id
             WHERE att.id = %d AND att.student_id = %d AND att.status = 'completed'
             LIMIT 1",
            $attemptId,
            $studentId
        ), ARRAY_A);
        if (!$attempt) {
            return null;
        }

        $checkpointId = (int) $attempt['checkpoint_id'];
        $lessonId = (int) $attempt['lesson_id'];
        $snapshot = !empty($attempt['snapshot_data']) ? (json_decode((string) $attempt['snapshot_data'], true) ?: []) : [];
        $results = !empty($attempt['detailed_results']) ? (json_decode((string) $attempt['detailed_results'], true) ?: []) : [];
        $version = (int) ($snapshot['checkpoint_version'] ?? ($attempt['checkpoint_version'] ?? ($attempt['chk_ver'] ?? 1)));

        $matchedRes = null;
        foreach ($results as $r) {
            if (is_array($r) && (int) ($r['question_id'] ?? 0) === $questionId) {
                $matchedRes = $r;
                break;
            }
        }
        if ($matchedRes === null) {
            return null;
        }

        $snapshotQuestion = [];
        foreach (($snapshot['questions'] ?? []) as $sq) {
            if (is_array($sq) && (int) ($sq['id'] ?? 0) === $questionId) {
                $snapshotQuestion = $sq;
                break;
            }
        }
        if (!empty($snapshotQuestion) && empty($snapshotQuestion['correct_choice_id'])) {
            if (!empty($matchedRes['correct_choice'])) {
                $snapshotQuestion['correct_choice_id'] = (string) $matchedRes['correct_choice'];
            } else {
                foreach (($snapshotQuestion['choices'] ?? []) as $chItem) {
                    if (is_array($chItem) && !empty($chItem['is_correct']) && !empty($chItem['id'])) {
                        $snapshotQuestion['correct_choice_id'] = (string) $chItem['id'];
                        break;
                    }
                }
            }
        }

        $itemUid = "rq_chk_{$studentId}_{$checkpointId}_q{$questionId}_v{$version}";
        if (strlen($itemUid) > 64) {
            $itemUid = substr($itemUid, 0, 64);
        }

        $subTopicId = !empty($snapshotQuestion['sub_topic_id']) ? (int) $snapshotQuestion['sub_topic_id'] : (!empty($matchedRes['sub_topic_id']) ? (int) $matchedRes['sub_topic_id'] : null);
        $topicId = !empty($snapshotQuestion['topic_id']) ? (int) $snapshotQuestion['topic_id'] : (!empty($matchedRes['topic_id']) ? (int) $matchedRes['topic_id'] : null);
        $subjectId = !empty($snapshotQuestion['subject_id']) ? (int) $snapshotQuestion['subject_id'] : (!empty($matchedRes['subject_id']) ? (int) $matchedRes['subject_id'] : null);
        $tax = ($subTopicId || $topicId || $subjectId)
            ? $this->courseRepo->resolveAcademicTaxonomy($subTopicId, $topicId, $subjectId)
            : [];

        $conceptTitle = $tax['topic_name'] ?? ($tax['sub_topic_name'] ?? (((string) ($attempt['checkpoint_title'] ?? 'Assessment')) . ' - Question #' . $questionId));
        $subjectName = $tax['subject_name'] ?? 'Physics';
        $resolvedTopicId = $tax['topic_id'] ?? $topicId;
        $prompt = trim((string) ($snapshotQuestion['question_text'] ?? ($matchedRes['question_text'] ?? $conceptTitle)));

        $existingReview = $this->reviewRepo->getItemByUid($itemUid, $studentId);
        $alreadyInReview = ($existingReview !== null);
        if (!$alreadyInReview) {
            $this->reviewRepo->createItem($studentId, [
                'item_uid'            => $itemUid,
                'concept_title'       => $conceptTitle,
                'subject'             => $subjectName,
                'curriculum_topic_id' => $resolvedTopicId,
                'chapter_link'        => $lessonId > 0 ? site_url("/dashboard/courses/lesson/{$lessonId}") : '',
                'recall_prompt'       => $prompt !== '' ? $prompt : $conceptTitle,
                'short_note'          => 'Linked from REFOCUS Mock Autopsy: ' . ((string) ($attempt['checkpoint_title'] ?? 'Assessment')),
            ]);
        } elseif (!empty($existingReview['is_archived'])) {
            $this->reviewRepo->archiveItem($itemUid, $studentId, false);
        }

        $effectiveDue = ($dueDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate))
            ? $dueDate
            : (new DateTimeImmutable('now', $this->timezone))->modify('+2 days')->format('Y-m-d');

        $reassessResult = null;
        if (!empty($snapshotQuestion)) {
            $reassessResult = $this->practiceRepo->ensureReassessment(
                $studentId,
                $checkpointId,
                $lessonId,
                $questionId,
                $version,
                $attemptId,
                $itemUid,
                $snapshotQuestion,
                $effectiveDue
            );
        }

        return [
            'question_id'         => $questionId,
            'review_item_uid'     => $itemUid,
            'already_in_revision' => $alreadyInReview,
            'reassessment_id'     => $reassessResult ? (int) ($reassessResult['reassessment']['id'] ?? 0) : null,
            'reassessment_status' => $reassessResult ? (string) ($reassessResult['reassessment']['status'] ?? 'pending') : 'unavailable',
        ];
    }

    /**
     * @param array<string, mixed>      $resourceInfo
     * @param array<string, mixed>|null $savedDraft
     * @param array<string, mixed>      $plannerLookup
     * @param array<string, mixed>      $reviewQueueLookup
     * @param array<string, mixed>      $reassessLookup
     * @return array<string, mixed>
     */
    protected function hydrateCorrectionProposal(
        string $correctionUid,
        string $actionType,
        string $defaultTitle,
        string $whySuggested,
        string $sourceContext,
        string $subjectName,
        string $topicLabel,
        ?int $topicId,
        ?int $subTopicId,
        ?int $questionId,
        string $questionRef,
        bool $reassessmentEligible,
        int $defaultMinutes,
        string $defaultDate,
        array $resourceInfo,
        ?array $savedDraft,
        array $plannerLookup,
        array $reviewQueueLookup,
        array $reassessLookup,
        int $studentId,
        int $checkpointId,
        int $chkVersion
    ): array {
        $linkedTask = $plannerLookup['by_autopsy_uid'][$correctionUid] ?? null;
        $alreadyAdded = ($linkedTask !== null);

        $rqUid = ($checkpointId > 0 && $questionId !== null && $questionId > 0)
            ? substr("rq_chk_{$studentId}_{$checkpointId}_q{$questionId}_v{$chkVersion}", 0, 64)
            : null;
        $inReviewQueue = ($rqUid !== null && isset($reviewQueueLookup[$rqUid]));
        $reassessRow = ($checkpointId > 0 && $questionId !== null && $questionId > 0)
            ? ($reassessLookup['by_chk_q'][$checkpointId . ':' . $questionId] ?? null)
            : null;

        $isUntimed = $savedDraft !== null ? !empty($savedDraft['is_untimed']) : false;
        $estMins = $isUntimed
            ? null
            : ($savedDraft !== null && isset($savedDraft['estimated_minutes']) && is_numeric($savedDraft['estimated_minutes'])
                ? (int) $savedDraft['estimated_minutes']
                : $defaultMinutes);

        $schedChoice = $savedDraft !== null && in_array(($savedDraft['schedule_choice'] ?? ''), ['dated', 'unscheduled', 'skip'], true)
            ? (string) $savedDraft['schedule_choice']
            : ($alreadyAdded ? (!empty($linkedTask['is_unscheduled']) ? 'unscheduled' : 'dated') : 'dated');
        $schedDate = $savedDraft !== null && !empty($savedDraft['scheduled_date'])
            ? (string) $savedDraft['scheduled_date']
            : ($alreadyAdded && !empty($linkedTask['scheduled_date']) ? (string) $linkedTask['scheduled_date'] : $defaultDate);

        $linkedDestUrl = null;
        $linkedDestLabel = null;
        if ($alreadyAdded) {
            if (!empty($linkedTask['scheduled_date'])) {
                $linkedDestUrl = add_query_arg('date', (string) $linkedTask['scheduled_date'], site_url('/dashboard/refocus/daily-missions'));
                $linkedDestLabel = 'Open in Daily Missions (' . (string) $linkedTask['scheduled_date'] . ')';
            } else {
                $linkedDestUrl = site_url('/dashboard/refocus/weekly-planner');
                $linkedDestLabel = 'Open in Weekly Planner (Unscheduled)';
            }
        }

        return [
            'correction_uid'        => $correctionUid,
            'action_type'           => $actionType,
            'action_type_label'     => self::CORRECTION_ACTION_TYPES[$actionType]['label'] ?? 'Follow-up correction',
            'title'                 => ($savedDraft !== null && !empty($savedDraft['title'])) ? (string) $savedDraft['title'] : $defaultTitle,
            'why_suggested'         => $whySuggested,
            'source_context'        => $sourceContext,
            'subject_name'          => $subjectName,
            'topic_label'           => $topicLabel,
            'topic_id'              => $topicId,
            'sub_topic_id'          => $subTopicId,
            'question_id'           => $questionId,
            'question_ref'          => $questionRef,
            'is_untimed'            => $isUntimed,
            'estimated_minutes'     => $estMins,
            'schedule_choice'       => $schedChoice,
            'scheduled_date'        => $schedChoice === 'dated' ? $schedDate : null,
            'is_resource_mapped'    => !empty($resourceInfo['is_mapped']),
            'resource_label'        => (string) ($resourceInfo['resource_label'] ?? 'Student-defined action'),
            'destination_url'       => $resourceInfo['destination_url'] ?? null,
            'lesson_id'             => $resourceInfo['lesson_id'] ?? null,
            'reassessment_eligible' => $reassessmentEligible,
            'enqueue_revision'      => $savedDraft !== null ? !empty($savedDraft['enqueue_revision']) : false,
            'already_in_revision'   => $inReviewQueue,
            'reassessment_status'   => $reassessRow ? (string) $reassessRow['status'] : ($reassessmentEligible ? 'not_scheduled' : 'unavailable'),
            'already_added'         => $alreadyAdded,
            'linked_task'           => $alreadyAdded ? [
                'task_id'           => (string) $linkedTask['id'],
                'title'             => (string) $linkedTask['title'],
                'status'            => (string) $linkedTask['status'],
                'is_completed'      => !empty($linkedTask['is_completed']),
                'is_unscheduled'    => !empty($linkedTask['is_unscheduled']),
                'scheduled_date'    => $linkedTask['scheduled_date'] ?? null,
                'duration_label'    => !empty($linkedTask['is_untimed']) ? 'Untimed' : (((int) ($linkedTask['duration'] ?? 0)) . ' min'),
                'destination_url'   => $linkedDestUrl,
                'destination_label' => $linkedDestLabel,
            ] : null,
            'is_custom'             => !empty($savedDraft['is_custom']),
        ];
    }

    /**
     * Compute the 5 strictly separate follow-through states (Section 9):
     * 1. Analysis reviewed
     * 2. Correction planned
     * 3. Correction task completed
     * 4. Reassessment pending
     * 5. Reassessment recorded (preserving independent vs assisted distinction)
     *
     * @param array<string, mixed>|null             $autopsy
     * @param array<int, array<string, mixed>>      $savedItems
     * @param array<string, mixed>                  $plannerLookup
     * @param array<string, mixed>                  $reassessLookup
     * @param array<int, array<string, mixed>>|null $corrections
     * @return array<string, mixed>
     */
    protected function computeFollowThroughSummary(
        ?array $autopsy,
        array $savedItems,
        int $checkpointId,
        int $checkpointAttemptId,
        bool $supportsMappedReassessment,
        array $plannerLookup,
        array $reassessLookup,
        ?array $corrections = null
    ): array {
        $analysisReviewed = ($autopsy !== null && in_array(($autopsy['status'] ?? ''), ['completed', 'reviewed'], true));

        // Collect all planner tasks linked to this attempt
        $linkedTasksMap = [];
        if ($corrections !== null) {
            foreach ($corrections as $c) {
                if (!empty($c['already_added']) && !empty($c['linked_task']['task_id'])) {
                    $tid = (string) $c['linked_task']['task_id'];
                    if (isset($plannerLookup['by_task_id'][$tid])) {
                        $linkedTasksMap[$tid] = $plannerLookup['by_task_id'][$tid];
                    }
                }
            }
        }
        $prefix = $checkpointAttemptId > 0
            ? ('cor_chk_' . $checkpointAttemptId . '_')
            : ($autopsy !== null && !empty($autopsy['score_id']) ? ('cor_score_' . (int) $autopsy['score_id'] . '_') : '');
        if ($prefix !== '') {
            foreach ($plannerLookup['by_autopsy_uid'] as $uid => $tsk) {
                if (str_starts_with((string) $uid, $prefix)) {
                    $linkedTasksMap[(string) $tsk['id']] = $tsk;
                }
            }
        }
        foreach ($savedItems as $it) {
            if (!empty($it['planner_task_id']) && isset($plannerLookup['by_task_id'][(string) $it['planner_task_id']])) {
                $t = $plannerLookup['by_task_id'][(string) $it['planner_task_id']];
                $linkedTasksMap[(string) $t['id']] = $t;
            }
            if (!empty($it['entry_uid']) && isset($plannerLookup['by_autopsy_uid'][(string) $it['entry_uid']])) {
                $t = $plannerLookup['by_autopsy_uid'][(string) $it['entry_uid']];
                $linkedTasksMap[(string) $t['id']] = $t;
            }
        }

        $plannedCount = count($linkedTasksMap);
        $completedTaskCount = 0;
        foreach ($linkedTasksMap as $lt) {
            if (!empty($lt['is_completed'])) {
                $completedTaskCount++;
            }
        }

        // Collect reassessments linked to this checkpoint / attempt
        $reassessPending = 0;
        $reassessRecorded = 0;
        $reassessIndependentPassed = 0;
        $reassessAssisted = 0;
        $reassessFailed = 0;

        if ($supportsMappedReassessment && $checkpointId > 0) {
            $rows = $reassessLookup['by_checkpoint'][$checkpointId] ?? [];
            foreach ($rows as $rRow) {
                $srcAtt = (int) ($rRow['source_attempt_id'] ?? 0);
                if ($srcAtt > 0 && $checkpointAttemptId > 0 && $srcAtt !== $checkpointAttemptId) {
                    continue;
                }
                $st = (string) ($rRow['status'] ?? 'pending');
                $attCnt = (int) ($rRow['attempts_count'] ?? 0);
                $mode = (string) ($rRow['last_mode'] ?? 'independent');
                if ($attCnt > 0 || in_array($st, ['passed', 'failed'], true)) {
                    $reassessRecorded++;
                    if ($mode !== 'independent') {
                        $reassessAssisted++;
                    } elseif ($st === 'passed') {
                        $reassessIndependentPassed++;
                    } else {
                        $reassessFailed++;
                    }
                    if ($st !== 'passed') {
                        $reassessPending++;
                    }
                } else {
                    $reassessPending++;
                }
            }
        }

        if ($plannedCount === 0 && $reassessPending === 0 && $reassessRecorded === 0) {
            $summaryLabel = $supportsMappedReassessment
                ? 'No corrections planned yet'
                : 'No corrections planned · Reassessment unavailable on aggregate record';
        } else {
            $parts = [];
            $parts[] = sprintf('%d %s planned', $plannedCount, $plannedCount === 1 ? 'correction' : 'corrections');
            if ($plannedCount > 0) {
                $parts[] = sprintf('%d of %d %s completed', $completedTaskCount, $plannedCount, $plannedCount === 1 ? 'task' : 'tasks');
            }
            if (!$supportsMappedReassessment) {
                $parts[] = 'Reassessment unavailable';
            } elseif ($reassessRecorded > 0) {
                $parts[] = sprintf(
                    'Reassessment recorded (%d independent passed%s)',
                    $reassessIndependentPassed,
                    $reassessAssisted > 0 ? (", {$reassessAssisted} assisted") : ($reassessFailed > 0 ? (", {$reassessFailed} still pending") : '')
                );
            } elseif ($reassessPending > 0) {
                $parts[] = sprintf('Reassessment pending (%d)', $reassessPending);
            }
            $summaryLabel = implode(' · ', $parts);
        }

        return [
            'analysis_reviewed'             => $analysisReviewed,
            'analysis_state_label'          => $analysisReviewed ? 'Analysis reviewed' : ($autopsy !== null ? 'Analysis in draft' : 'Analysis not started'),
            'correction_planned_count'      => $plannedCount,
            'correction_planned_label'      => $plannedCount > 0
                ? sprintf('%d %s planned in study plan', $plannedCount, $plannedCount === 1 ? 'correction' : 'corrections')
                : 'No corrections added to plan',
            'correction_completed_count'    => $completedTaskCount,
            'correction_completed_label'    => $plannedCount > 0
                ? sprintf('%d of %d planned %s completed (activity logged, not mastery)', $completedTaskCount, $plannedCount, $plannedCount === 1 ? 'task' : 'tasks')
                : 'No planned correction tasks yet',
            'reassessment_available'        => $supportsMappedReassessment,
            'reassessment_pending_count'    => $reassessPending,
            'reassessment_pending_label'    => !$supportsMappedReassessment
                ? 'Reassessment unavailable (no question-level mapping)'
                : ($reassessPending > 0 ? sprintf('%d question %s pending', $reassessPending, $reassessPending === 1 ? 'reassessment' : 'reassessments') : 'No pending reassessments queued'),
            'reassessment_recorded_count'   => $reassessRecorded,
            'reassessment_independent_passed_count' => $reassessIndependentPassed,
            'reassessment_assisted_count'   => $reassessAssisted,
            'reassessment_failed_count'     => $reassessFailed,
            'reassessment_recorded_label'   => !$supportsMappedReassessment
                ? 'Unavailable on aggregate record'
                : ($reassessRecorded > 0
                    ? sprintf('%d recorded (%d independent pass, %d assisted, %d needs retry)', $reassessRecorded, $reassessIndependentPassed, $reassessAssisted, $reassessFailed)
                    : 'No reassessment recorded yet'),
            'summary_label'                 => $summaryLabel,
        ];
    }

    /**
     * @param array<string, mixed>|null        $autopsy
     * @param array<int, array<string, mixed>> $items
     * @return array<string, mixed>
     */
    protected function deriveReviewStatusAndAction(?array $autopsy, array $items, int $totalQuestions, bool $isAggregate = false): array
    {
        $confirmedCount = 0;
        foreach ($items as $it) {
            if ((int) ($it['is_classification_confirmed'] ?? 1) === 1) {
                $confirmedCount++;
            }
        }

        if ($autopsy === null) {
            return [
                'review_status'            => 'not_started',
                'review_status_label'      => 'Not started',
                'reviewed_questions_count' => 0,
                'current_step'             => 1,
                'primary_action_key'       => 'start',
                'primary_action_label'     => 'Start analysis',
            ];
        }

        $st = strtolower(trim((string) ($autopsy['status'] ?? 'in_progress')));
        $step = max(1, min(3, (int) ($autopsy['current_step'] ?? 1)));

        if (in_array($st, ['completed', 'reviewed'], true)) {
            return [
                'review_status'            => 'reviewed',
                'review_status_label'      => 'Reviewed',
                'reviewed_questions_count' => $confirmedCount,
                'current_step'             => 3,
                'primary_action_key'       => 'view',
                'primary_action_label'     => 'View analysis',
            ];
        }

        $hasAnyDraftWork = ($confirmedCount > 0)
            || (trim((string) ($autopsy['notes'] ?? '')) !== '')
            || (!empty($autopsy['selected_corrections_json']))
            || ($step > 1);

        if (!$hasAnyDraftWork) {
            return [
                'review_status'            => 'not_started',
                'review_status_label'      => 'Not started',
                'reviewed_questions_count' => 0,
                'current_step'             => 1,
                'primary_action_key'       => 'start',
                'primary_action_label'     => 'Start analysis',
            ];
        }

        return [
            'review_status'            => 'draft',
            'review_status_label'      => 'Draft',
            'reviewed_questions_count' => $confirmedCount,
            'current_step'             => $step,
            'primary_action_key'       => 'continue',
            'primary_action_label'     => 'Continue analysis',
        ];
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return array<string, mixed>
     */
    protected function extractMarkingSchemeFromSnapshot(array $snapshot, int $totalQuestions, float $recordedScoreObtained): array
    {
        if (isset($snapshot['marking_scheme']) && is_array($snapshot['marking_scheme'])) {
            $ms = $snapshot['marking_scheme'];
            $pos = isset($ms['correct']) && is_numeric($ms['correct']) ? (float) $ms['correct'] : 4.0;
            $neg = isset($ms['incorrect']) && is_numeric($ms['incorrect']) ? (float) $ms['incorrect'] : -1.0;
            $un = isset($ms['unattempted']) && is_numeric($ms['unattempted']) ? (float) $ms['unattempted'] : 0.0;
            $maxMarks = isset($ms['max_marks']) && is_numeric($ms['max_marks']) ? (float) $ms['max_marks'] : ($totalQuestions * $pos);
            $negLabel = $neg < 0 ? ('−' . $this->formatNumber(abs($neg))) : ($neg > 0 ? ('+' . $this->formatNumber($neg)) : '0');
            return [
                'available'       => true,
                'correct_marks'   => $pos,
                'incorrect_marks' => $neg,
                'unattempted_marks' => $un,
                'max_marks'       => $maxMarks,
                'score_obtained'  => isset($ms['score_obtained']) && is_numeric($ms['score_obtained']) ? (float) $ms['score_obtained'] : $recordedScoreObtained,
                'label'           => '+' . $this->formatNumber($pos) . ' / ' . $negLabel,
            ];
        }

        // Standard checkpoint grading in CheckpointRepository::submitAttempt: +1 per correct answer, 0 penalty
        return [
            'available'         => true,
            'correct_marks'     => 1.0,
            'incorrect_marks'   => 0.0,
            'unattempted_marks' => 0.0,
            'max_marks'         => (float) $totalQuestions,
            'score_obtained'    => $recordedScoreObtained,
            'label'             => '+1 / 0',
        ];
    }

    /**
     * @param array<string, mixed> $scheme
     * @return array{awarded:float,max:float,missed_positive:float,negative_penalty:float,display:string}
     */
    protected function computeQuestionMarks(string $outcome, array $scheme): array
    {
        $pos = (float) ($scheme['correct_marks'] ?? 1.0);
        $neg = (float) ($scheme['incorrect_marks'] ?? 0.0);
        $un = (float) ($scheme['unattempted_marks'] ?? 0.0);

        if ($outcome === 'correct') {
            $awarded = $pos;
            $missedPos = 0.0;
            $penalty = 0.0;
        } elseif ($outcome === 'unattempted') {
            $awarded = $un;
            $missedPos = $pos;
            $penalty = 0.0;
        } else {
            $awarded = $neg;
            $missedPos = $pos;
            $penalty = $neg < 0 ? abs($neg) : 0.0;
        }

        $disp = $awarded > 0
            ? ('+' . $this->formatNumber($awarded))
            : ($awarded < 0 ? ('−' . $this->formatNumber(abs($awarded))) : '0');

        return [
            'awarded'          => $awarded,
            'max'              => $pos,
            'missed_positive'  => $missedPos,
            'negative_penalty' => $penalty,
            'display'          => $disp,
        ];
    }

    /**
     * @return array{cause:string,cause_label:string,reason:string}|null
     */
    protected function deriveQuestionSuggestion(string $outcome, string $engMode): ?array
    {
        if ($outcome === 'unattempted') {
            return [
                'cause'       => 'Not studied yet',
                'cause_label' => self::CAUSE_LABELS['Not studied yet'],
                'reason'      => 'Suggestion (unanswered question) — confirm only if you had not studied this topic yet, or choose Time management / another cause.',
            ];
        }
        if ($engMode === 'solution_viewed' || $engMode === 'assisted') {
            return [
                'cause'       => 'Method or application',
                'cause_label' => self::CAUSE_LABELS['Method or application'],
                'reason'      => 'Suggestion (assistance was used during practice) — confirm or edit before saving.',
            ];
        }
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveLinkedLessonsForLesson(int $studentId, int $lessonId, bool $isAdmin): array
    {
        $result = [
            'current_lesson'  => null,
            'concept_lesson'  => null,
            'practice_lesson' => null,
        ];
        if ($lessonId <= 0) {
            return $result;
        }

        $curLesson = $this->courseRepo->getLessonById($lessonId);
        if ($curLesson && ($curLesson->status ?? '') === 'published') {
            $curCourse = $this->courseRepo->getCourseById((int) $curLesson->course_id);
            $prod = $curCourse ? strtolower((string) $curCourse->product_code) : '';
            if ($curCourse && ($curCourse->status ?? '') === 'published' && ($isAdmin || ($prod !== '' && $this->entitlementRepo->hasAccess($studentId, $prod)))) {
                $entry = [
                    'lesson_id'    => (int) $curLesson->id,
                    'title'        => (string) $curLesson->title,
                    'product_code' => $prod,
                    'url'          => site_url('/dashboard/courses/lesson/' . (int) $curLesson->id . '?return_to=mock_autopsy'),
                ];
                $result['current_lesson'] = $entry;
                if ($prod === 'reconnect') {
                    $result['concept_lesson'] = $entry;
                } elseif ($prod === 'reinforce') {
                    $result['practice_lesson'] = $entry;
                }
            }
        }

        $meta = $this->courseRepo->getLessonMeta($lessonId);
        $conceptId = !empty($meta['linked_concept_lesson_id']) ? (int) $meta['linked_concept_lesson_id'] : 0;
        if ($conceptId > 0) {
            $cLes = $this->courseRepo->getLessonById($conceptId);
            $cCrs = $cLes ? $this->courseRepo->getCourseById((int) $cLes->course_id) : null;
            if ($cLes && $cCrs && ($cLes->status ?? '') === 'published' && ($cCrs->status ?? '') === 'published') {
                $pCode = strtolower((string) $cCrs->product_code);
                if ($isAdmin || $this->entitlementRepo->hasAccess($studentId, $pCode)) {
                    $result['concept_lesson'] = [
                        'lesson_id'    => $conceptId,
                        'title'        => (string) $cLes->title,
                        'product_code' => $pCode,
                        'url'          => site_url('/dashboard/courses/lesson/' . $conceptId . '?return_to=mock_autopsy'),
                    ];
                }
            }
        }

        $practiceId = !empty($meta['linked_practice_lesson_id']) ? (int) $meta['linked_practice_lesson_id'] : 0;
        if ($practiceId > 0) {
            $pLes = $this->courseRepo->getLessonById($practiceId);
            $pCrs = $pLes ? $this->courseRepo->getCourseById((int) $pLes->course_id) : null;
            if ($pLes && $pCrs && ($pLes->status ?? '') === 'published' && ($pCrs->status ?? '') === 'published') {
                $pCode = strtolower((string) $pCrs->product_code);
                if ($isAdmin || $this->entitlementRepo->hasAccess($studentId, $pCode)) {
                    $result['practice_lesson'] = [
                        'lesson_id'    => $practiceId,
                        'title'        => (string) $pLes->title,
                        'product_code' => $pCode,
                        'url'          => site_url('/dashboard/courses/lesson/' . $practiceId . '?return_to=mock_autopsy'),
                    ];
                }
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $lessonLinks
     * @return array{is_mapped:bool,resource_label:string,destination_url:?string,lesson_id:?int}
     */
    protected function resolveCorrectionResource(
        string $actionType,
        int $lessonId,
        int $questionId,
        string $topicLabel,
        array $lessonLinks,
        bool $contentRestricted
    ): array {
        if ($contentRestricted) {
            return [
                'is_mapped'       => false,
                'resource_label'  => 'Student-defined action (source assessment content unavailable)',
                'destination_url' => null,
                'lesson_id'       => null,
            ];
        }

        if ($actionType === 'revisit_concept_lesson') {
            if (!empty($lessonLinks['concept_lesson'])) {
                $cl = $lessonLinks['concept_lesson'];
                return [
                    'is_mapped'       => true,
                    'resource_label'  => 'Concept lesson: ' . $cl['title'],
                    'destination_url' => $cl['url'],
                    'lesson_id'       => (int) $cl['lesson_id'],
                ];
            }
            return [
                'is_mapped'       => false,
                'resource_label'  => 'Student-defined concept review (no mapped concept lesson published yet)',
                'destination_url' => null,
                'lesson_id'       => null,
            ];
        }

        if ($actionType === 'targeted_independent_practice') {
            if (!empty($lessonLinks['practice_lesson'])) {
                $pl = $lessonLinks['practice_lesson'];
                return [
                    'is_mapped'       => true,
                    'resource_label'  => 'REINFORCE practice: ' . $pl['title'],
                    'destination_url' => $pl['url'],
                    'lesson_id'       => (int) $pl['lesson_id'],
                ];
            }
            if (!empty($lessonLinks['current_lesson'])) {
                $cl = $lessonLinks['current_lesson'];
                return [
                    'is_mapped'       => true,
                    'resource_label'  => 'Lesson practice: ' . $cl['title'],
                    'destination_url' => $cl['url'],
                    'lesson_id'       => (int) $cl['lesson_id'],
                ];
            }
            return [
                'is_mapped'       => false,
                'resource_label'  => 'Student-defined practice block (no mapped practice lesson)',
                'destination_url' => null,
                'lesson_id'       => null,
            ];
        }

        if ($actionType === 'ask_contextual_doubt') {
            if (!empty($lessonLinks['current_lesson']) && $lessonId > 0) {
                $qQuery = $questionId > 0 ? ('&question_id=' . $questionId) : '';
                return [
                    'is_mapped'       => true,
                    'resource_label'  => 'Lesson doubts thread (' . $lessonLinks['current_lesson']['title'] . ')',
                    'destination_url' => site_url("/dashboard/courses/lesson/{$lessonId}?tab=doubts{$qQuery}&return_to=mock_autopsy"),
                    'lesson_id'       => $lessonId,
                ];
            }
            return [
                'is_mapped'       => false,
                'resource_label'  => 'Student-defined doubt note (no mapped lesson thread)',
                'destination_url' => null,
                'lesson_id'       => null,
            ];
        }

        if (!empty($lessonLinks['current_lesson']) && $lessonId > 0) {
            return [
                'is_mapped'       => true,
                'resource_label'  => 'Source assessment lesson: ' . $lessonLinks['current_lesson']['title'],
                'destination_url' => site_url("/dashboard/courses/lesson/{$lessonId}?tab=checkpoint&return_to=mock_autopsy"),
                'lesson_id'       => $lessonId,
            ];
        }

        return [
            'is_mapped'       => false,
            'resource_label'  => 'Student-defined action' . ($topicLabel !== 'Topic not mapped' ? (' · ' . $topicLabel) : ''),
            'destination_url' => null,
            'lesson_id'       => null,
        ];
    }

    /**
     * @param array<string, mixed> $resourceInfo
     */
    protected function buildDefaultCorrectionTitle(
        string $actionType,
        string $topicLabel,
        string $questionRef,
        string $testTitle,
        array $resourceInfo
    ): string {
        $target = $topicLabel !== 'Topic not mapped' ? $topicLabel : $testTitle;
        return match ($actionType) {
            'revisit_concept_lesson'        => !empty($resourceInfo['is_mapped'])
                ? sprintf('Revisit concept lesson for %s (%s)', $target, $questionRef)
                : sprintf('Concept review notes: %s (%s)', $target, $questionRef),
            'targeted_independent_practice' => sprintf('Independent practice on %s (%s follow-up)', $target, $questionRef),
            'rework_without_solution'       => sprintf('Rework %s (%s) independently without solution', $questionRef, $target),
            'calculation_or_reading_drill'  => sprintf('Careful reading & algebra drill: %s (%s)', $target, $questionRef),
            'schedule_reassessment'         => sprintf('Later independent reassessment: %s (%s)', $target, $questionRef),
            'ask_contextual_doubt'          => sprintf('Clarify doubt on %s (%s)', $questionRef, $target),
            default                         => sprintf('Follow-up correction: %s (%s)', $target, $questionRef),
        };
    }

    /**
     * Load canonical `power_planner` state read-only and index active tasks by `autopsy_entry_uid` and `id`,
     * plus build a 14-day schedule preview for Step 3 conflict & workload comparison.
     *
     * @return array<string, mixed>
     */
    protected function loadPlannerTasksLookupReadOnly(int $studentId): array
    {
        $stateRow = $this->runCheckedDbRead('power_planner', function () use ($studentId) {
            return $this->toolRepo->getCurrentState($studentId, 'power_planner', 'default');
        }, 'Unable to read canonical study planner state');

        $rawData = ($stateRow && isset($stateRow->data_decoded) && is_array($stateRow->data_decoded))
            ? $stateRow->data_decoded
            : [];
        $revision = isset($rawData['revision']) ? (int) $rawData['revision'] : ($stateRow ? 1 : 0);

        $byAutopsyUid = [];
        $byTaskId = [];
        $daySummaries = [];

        $plannerDays = is_array($rawData['planner'] ?? null) ? $rawData['planner'] : [];
        foreach ($plannerDays as $dateStr => $dayObj) {
            $blocks = is_array($dayObj['blocks'] ?? null) ? $dayObj['blocks'] : [];
            $dayTaskCount = 0;
            $dayMinutes = 0;
            $dayTitles = [];
            foreach ($blocks as $blk) {
                if (!is_array($blk)) {
                    continue;
                }
                $st = strtolower(trim((string) ($blk['status'] ?? '')));
                if ($st === 'cancelled') {
                    continue;
                }
                $isDone = !empty($blk['is_completed']) || in_array($st, ['completed', 'done', 'complete'], true);
                $isUntimed = !empty($blk['is_untimed']) || !isset($blk['duration']) || $blk['duration'] === null || $blk['duration'] === '' || (int) $blk['duration'] <= 0;
                $dur = $isUntimed ? 0 : (int) $blk['duration'];

                $dayTaskCount++;
                $dayMinutes += $dur;
                if (count($dayTitles) < 3 && !empty($blk['title'])) {
                    $dayTitles[] = (string) $blk['title'];
                }

                $normTask = [
                    'id'             => (string) ($blk['id'] ?? ''),
                    'title'          => (string) ($blk['title'] ?? 'Study block'),
                    'subject'        => (string) ($blk['subject'] ?? 'General'),
                    'chapter'        => (string) ($blk['chapter'] ?? ''),
                    'topic_id'       => !empty($blk['topic_id']) ? (int) $blk['topic_id'] : null,
                    'sub_topic_id'   => !empty($blk['sub_topic_id']) ? (int) $blk['sub_topic_id'] : null,
                    'status'         => $isDone ? 'Completed' : ((string) ($blk['status'] ?? 'Not Started')),
                    'is_completed'   => $isDone,
                    'is_unscheduled' => false,
                    'is_untimed'     => $isUntimed,
                    'duration'       => $isUntimed ? null : $dur,
                    'scheduled_date' => (string) $dateStr,
                    'source_id'      => !empty($blk['source_id']) ? (int) $blk['source_id'] : null,
                    'source_url'     => $blk['source_url'] ?? null,
                ];
                if ($normTask['id'] !== '') {
                    $byTaskId[$normTask['id']] = $normTask;
                }
                if (!empty($blk['autopsy_entry_uid'])) {
                    $byAutopsyUid[(string) $blk['autopsy_entry_uid']] = $normTask;
                }
            }
            if ($dayTaskCount > 0) {
                $daySummaries[(string) $dateStr] = [
                    'date'            => (string) $dateStr,
                    'tasks_count'     => $dayTaskCount,
                    'planned_minutes' => $dayMinutes,
                    'sample_titles'   => $dayTitles,
                ];
            }
        }

        $unscheduledList = is_array($rawData['unscheduled'] ?? null) ? $rawData['unscheduled'] : [];
        $unscheduledActiveCount = 0;
        foreach ($unscheduledList as $uBlk) {
            if (!is_array($uBlk)) {
                continue;
            }
            $st = strtolower(trim((string) ($uBlk['status'] ?? '')));
            if ($st === 'cancelled') {
                continue;
            }
            $unscheduledActiveCount++;
            $isDone = !empty($uBlk['is_completed']) || in_array($st, ['completed', 'done', 'complete'], true);
            $isUntimed = !empty($uBlk['is_untimed']) || !isset($uBlk['duration']) || $uBlk['duration'] === null || $uBlk['duration'] === '' || (int) $uBlk['duration'] <= 0;
            $normTask = [
                'id'             => (string) ($uBlk['id'] ?? ''),
                'title'          => (string) ($uBlk['title'] ?? 'Study block'),
                'subject'        => (string) ($uBlk['subject'] ?? 'General'),
                'chapter'        => (string) ($uBlk['chapter'] ?? ''),
                'topic_id'       => !empty($uBlk['topic_id']) ? (int) $uBlk['topic_id'] : null,
                'sub_topic_id'   => !empty($uBlk['sub_topic_id']) ? (int) $uBlk['sub_topic_id'] : null,
                'status'         => $isDone ? 'Completed' : ((string) ($uBlk['status'] ?? 'Not Started')),
                'is_completed'   => $isDone,
                'is_unscheduled' => true,
                'is_untimed'     => $isUntimed,
                'duration'       => $isUntimed ? null : (int) $uBlk['duration'],
                'scheduled_date' => null,
                'source_id'      => !empty($uBlk['source_id']) ? (int) $uBlk['source_id'] : null,
                'source_url'     => $uBlk['source_url'] ?? null,
            ];
            if ($normTask['id'] !== '') {
                $byTaskId[$normTask['id']] = $normTask;
            }
            if (!empty($uBlk['autopsy_entry_uid'])) {
                $byAutopsyUid[(string) $uBlk['autopsy_entry_uid']] = $normTask;
            }
        }

        // Build next 14 days preview
        $previewDates = [];
        $cursor = new DateTimeImmutable('now', $this->timezone);
        for ($i = 0; $i < 14; $i++) {
            $dStr = $cursor->format('Y-m-d');
            $existing = $daySummaries[$dStr] ?? ['tasks_count' => 0, 'planned_minutes' => 0, 'sample_titles' => []];
            $previewDates[$dStr] = [
                'date'            => $dStr,
                'label'           => $i === 0 ? ('Today · ' . $cursor->format('D, j M')) : ($i === 1 ? ('Tomorrow · ' . $cursor->format('D, j M')) : $cursor->format('D, j M')),
                'tasks_count'     => $existing['tasks_count'],
                'planned_minutes' => $existing['planned_minutes'],
                'sample_titles'   => $existing['sample_titles'],
            ];
            $cursor = $cursor->modify('+1 day');
        }

        return [
            'revision'       => $revision,
            'by_autopsy_uid' => $byAutopsyUid,
            'by_task_id'     => $byTaskId,
            'context'        => [
                'planner_revision'  => $revision,
                'unscheduled_count' => $unscheduledActiveCount,
                'upcoming_days'     => $previewDates,
            ],
        ];
    }

    /**
     * Load student reassessments and latest attempt mode (`independent` vs `assisted`) read-only.
     * Standalone reassessment submissions in `wp_cnm_practice_reassessment_attempts` are always `independent`
     * (no hints offered by PracticeLoopRepository::submitReassessment); if a student re-attempts the checkpoint
     * later with hints or solution viewed (`wp_cnm_practice_events`), that later attempt is recorded as `assisted`
     * rather than an independent pass.
     *
     * @return array<string, mixed>
     */
    protected function loadReassessmentsLookupReadOnly(int $studentId): array
    {
        $tReassess = $this->wpdb->prefix . 'cnm_practice_reassessments';
        $tReAtt = $this->wpdb->prefix . 'cnm_practice_reassessment_attempts';
        $tAttempts = $this->wpdb->prefix . 'cnm_checkpoint_attempts';

        $rows = $this->runCheckedDbRead('reassessments', function () use ($tReassess, $tReAtt, $studentId) {
            return $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT r.*,
                        (SELECT COUNT(*) FROM {$tReAtt} ra WHERE ra.reassessment_id = r.id) AS attempts_count
                 FROM {$tReassess} r
                 WHERE r.student_id = %d
                 ORDER BY r.id DESC",
                $studentId
            ), ARRAY_A);
        }, 'Unable to read practice reassessment status');

        // Check later completed checkpoint attempts for any pending reassessment questions (preserving assisted vs independent)
        $laterCheckpointOutcomes = [];
        if (!empty($rows)) {
            $laterAtts = $this->runCheckedDbRead('reassessment_later_attempts', function () use ($tAttempts, $studentId) {
                return $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT id, checkpoint_id, attempt_number, detailed_results
                     FROM {$tAttempts}
                     WHERE student_id = %d AND status = 'completed'
                     ORDER BY id ASC",
                    $studentId
                ), ARRAY_A);
            }, 'Unable to read later checkpoint attempts for reassessment evidence');

            foreach (($laterAtts ?: []) as $la) {
                $lAttId = (int) ($la['id'] ?? 0);
                $lChkId = (int) ($la['checkpoint_id'] ?? 0);
                $lAttNum = (int) ($la['attempt_number'] ?? 1);
                $lRes = !empty($la['detailed_results']) ? (json_decode((string) $la['detailed_results'], true) ?: []) : [];
                if (empty($lRes)) {
                    continue;
                }
                $lSummary = $this->practiceRepo->buildSummary($studentId, $lChkId, $lAttNum, $lRes);
                foreach (($lSummary['questions'] ?? []) as $qEv) {
                    if (!is_array($qEv) || empty($qEv['question_id']) || ($qEv['mode'] ?? '') === 'unanswered') {
                        continue;
                    }
                    $laterCheckpointOutcomes[$lChkId . ':' . (int) $qEv['question_id']][] = [
                        'attempt_id' => $lAttId,
                        'mode'       => (string) $qEv['mode'],
                        'is_correct' => !empty($qEv['is_correct']),
                    ];
                }
            }
        }

        $byChkQ = [];
        $byCheckpoint = [];
        foreach (($rows ?: []) as $r) {
            $chkId = (int) ($r['checkpoint_id'] ?? 0);
            $qId = (int) ($r['question_id'] ?? 0);
            $srcAttId = (int) ($r['source_attempt_id'] ?? 0);
            $key = $chkId . ':' . $qId;

            $standaloneAttempts = max((int) ($r['attempt_count'] ?? 0), (int) ($r['attempts_count'] ?? 0));
            $r['attempts_count'] = $standaloneAttempts;
            $r['last_mode'] = 'independent';

            if ($standaloneAttempts === 0 && ($r['status'] ?? 'pending') === 'pending' && !empty($laterCheckpointOutcomes[$key])) {
                foreach ($laterCheckpointOutcomes[$key] as $laterEv) {
                    if ($srcAttId > 0 && $laterEv['attempt_id'] <= $srcAttId) {
                        continue;
                    }
                    $r['attempts_count'] = 1;
                    if ($laterEv['is_correct'] && $laterEv['mode'] === 'independent') {
                        $r['last_mode'] = 'independent';
                        $r['status'] = 'passed';
                    } elseif ($laterEv['is_correct']) {
                        // Assisted or solution-viewed correct answer: NEVER counts as independent reassessment pass!
                        $r['last_mode'] = 'assisted';
                        $r['status'] = 'assisted';
                    } else {
                        $r['last_mode'] = $laterEv['mode'] === 'independent' ? 'independent' : 'assisted';
                        $r['status'] = 'failed';
                    }
                }
            }

            if (!isset($byChkQ[$key])) {
                $byChkQ[$key] = $r;
            }
            $byCheckpoint[$chkId][] = $r;
        }

        return [
            'by_chk_q'      => $byChkQ,
            'by_checkpoint' => $byCheckpoint,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function loadReviewQueueLookupReadOnly(int $studentId): array
    {
        $tItems = $this->wpdb->prefix . 'cnm_review_items';
        $rows = $this->runCheckedDbRead('review_queue', function () use ($tItems, $studentId) {
            return $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT item_uid, concept_title, subject, next_review_date, latest_recall_result, is_archived
                 FROM {$tItems}
                 WHERE student_id = %d",
                $studentId
            ), ARRAY_A);
        }, 'Unable to read revision queue items');

        $map = [];
        foreach (($rows ?: []) as $r) {
            if (empty($r['is_archived']) && !empty($r['item_uid'])) {
                $map[(string) $r['item_uid']] = $r;
            }
        }
        return $map;
    }

    /**
     * @return array<string, mixed>
     */
    protected function loadStudentAutopsiesReadOnly(int $studentId): array
    {
        $tAutopsies = $this->wpdb->prefix . 'cnm_mock_autopsies';
        $tItems = $this->wpdb->prefix . 'cnm_mock_autopsy_items';

        $aRows = $this->runCheckedDbRead('mock_autopsies', function () use ($tAutopsies, $studentId) {
            return $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$tAutopsies} WHERE student_id = %d ORDER BY id DESC",
                $studentId
            ), ARRAY_A);
        }, 'Unable to read saved Mock Autopsy records');

        $iRows = $this->runCheckedDbRead('mock_autopsy_items', function () use ($tItems, $studentId) {
            return $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$tItems} WHERE student_id = %d ORDER BY id ASC",
                $studentId
            ), ARRAY_A);
        }, 'Unable to read saved Mock Autopsy question classifications');

        $byChk = [];
        $byScore = [];
        foreach (($aRows ?: []) as $a) {
            if (!empty($a['checkpoint_attempt_id'])) {
                $byChk[(int) $a['checkpoint_attempt_id']] = $a;
            } elseif (!empty($a['score_id'])) {
                $byScore[(int) $a['score_id']] = $a;
            }
        }

        $itemsByAutopsy = [];
        foreach (($iRows ?: []) as $it) {
            $uid = (string) ($it['autopsy_uid'] ?? '');
            if ($uid !== '') {
                $itemsByAutopsy[$uid][] = $it;
            }
        }

        return [
            'by_chk'           => $byChk,
            'by_score'         => $byScore,
            'items_by_autopsy' => $itemsByAutopsy,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function loadAutopsyForCheckpointAttemptReadOnly(int $studentId, int $attemptId): ?array
    {
        $tAutopsies = $this->wpdb->prefix . 'cnm_mock_autopsies';
        $row = $this->runCheckedDbRead('autopsy_chk', function () use ($tAutopsies, $studentId, $attemptId) {
            return $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$tAutopsies} WHERE student_id = %d AND checkpoint_attempt_id = %d LIMIT 1",
                $studentId,
                $attemptId
            ), ARRAY_A);
        }, 'Unable to read Mock Autopsy state');
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function loadAutopsyForScoreIdReadOnly(int $studentId, int $scoreId): ?array
    {
        $tAutopsies = $this->wpdb->prefix . 'cnm_mock_autopsies';
        $row = $this->runCheckedDbRead('autopsy_score', function () use ($tAutopsies, $studentId, $scoreId) {
            return $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$tAutopsies} WHERE student_id = %d AND score_id = %d LIMIT 1",
                $studentId,
                $scoreId
            ), ARRAY_A);
        }, 'Unable to read Mock Autopsy state');
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function loadAutopsyItemsByUidReadOnly(int $studentId, string $autopsyUid): array
    {
        if ($autopsyUid === '') {
            return [];
        }
        $tItems = $this->wpdb->prefix . 'cnm_mock_autopsy_items';
        $rows = $this->runCheckedDbRead('autopsy_items_detail', function () use ($tItems, $studentId, $autopsyUid) {
            return $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$tItems} WHERE student_id = %d AND autopsy_uid = %s ORDER BY id ASC",
                $studentId,
                $autopsyUid
            ), ARRAY_A);
        }, 'Unable to read Mock Autopsy question items');
        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<string, int>
     */
    protected function loadHistoricalTopicConceptGapsReadOnly(int $studentId, string $excludeAutopsyUid): array
    {
        $tItems = $this->wpdb->prefix . 'cnm_mock_autopsy_items';
        $rows = $this->runCheckedDbRead('historical_gaps', function () use ($tItems, $studentId, $excludeAutopsyUid) {
            if ($excludeAutopsyUid !== '') {
                return $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT chapter_link FROM {$tItems}
                     WHERE student_id = %d AND autopsy_uid <> %s AND primary_cause = 'Concept gap' AND chapter_link IS NOT NULL AND chapter_link <> ''",
                    $studentId,
                    $excludeAutopsyUid
                ), ARRAY_A);
            }
            return $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT chapter_link FROM {$tItems}
                 WHERE student_id = %d AND primary_cause = 'Concept gap' AND chapter_link IS NOT NULL AND chapter_link <> ''",
                $studentId
            ), ARRAY_A);
        }, 'Unable to read historical concept gap records');

        $counts = [];
        foreach (($rows ?: []) as $r) {
            $k = strtolower(trim((string) ($r['chapter_link'] ?? '')));
            if ($k !== '') {
                $counts[$k] = ($counts[$k] ?? 0) + 1;
            }
        }
        return $counts;
    }

    /**
     * Read student-owned Rank Snapshot ratings & active planned topics strictly read-only.
     *
     * @return array<string, mixed>
     */
    protected function loadStudentRankSnapshotRatingsReadOnly(int $studentId): array
    {
        $state = $this->runCheckedDbRead('rank_snapshot', function () use ($studentId) {
            return $this->toolRepo->getCurrentState($studentId, 'rank_snapshot', 'default');
        }, 'Unable to read Rank Snapshot ratings');

        $data = ($state && isset($state->data_decoded) && is_array($state->data_decoded)) ? $state->data_decoded : [];
        $bySubtopicId = [];
        $byNameNorm = [];

        if (isset($data['subtopic_ratings']) && is_array($data['subtopic_ratings'])) {
            foreach ($data['subtopic_ratings'] as $sid => $entry) {
                $r = is_array($entry) ? ($entry['rating'] ?? null) : $entry;
                $norm = $this->normalizeRankGrade($r);
                if ($norm !== null && is_numeric($sid)) {
                    $bySubtopicId[(int) $sid] = $norm;
                }
            }
        }
        if (isset($data['subtopic_grades']) && is_array($data['subtopic_grades'])) {
            foreach ($data['subtopic_grades'] as $sid => $val) {
                if (is_numeric($sid) && !isset($bySubtopicId[(int) $sid])) {
                    $norm = $this->normalizeRankGrade($val);
                    if ($norm !== null) {
                        $bySubtopicId[(int) $sid] = $norm;
                    }
                }
            }
        }
        if (isset($data['grades']) && is_array($data['grades'])) {
            foreach ($data['grades'] as $k => $val) {
                $norm = $this->normalizeRankGrade($val);
                if ($norm !== null) {
                    $clean = strtolower(trim((string) preg_replace('/^\d+\s+/', '', (string) $k)));
                    if ($clean !== '') {
                        $byNameNorm[$clean] = $norm;
                    }
                }
            }
        }
        if (isset($data['chapters']) && is_array($data['chapters'])) {
            foreach ($data['chapters'] as $k => $cEntry) {
                if (!is_array($cEntry)) {
                    continue;
                }
                $norm = $this->normalizeRankGrade($cEntry['rating'] ?? ($cEntry['grade'] ?? null));
                $title = strtolower(trim((string) preg_replace('/^\d+\s+/', '', (string) ($cEntry['chapter_title'] ?? $k))));
                if ($norm !== null && $title !== '') {
                    $byNameNorm[$title] = $norm;
                }
            }
        }

        // Upcoming scheduled topics from canonical power_planner
        $upcomingTopics = [];
        $planState = $this->toolRepo->getCurrentState($studentId, 'power_planner', 'default');
        $planData = ($planState && isset($planState->data_decoded) && is_array($planState->data_decoded)) ? $planState->data_decoded : [];
        $todayStr = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d');
        foreach (($planData['planner'] ?? []) as $dStr => $dObj) {
            if ((string) $dStr >= $todayStr && is_array($dObj['blocks'] ?? null)) {
                foreach ($dObj['blocks'] as $b) {
                    if (is_array($b) && strtolower((string) ($b['status'] ?? '')) !== 'cancelled' && empty($b['is_completed'])) {
                        $ch = strtolower(trim((string) ($b['chapter'] ?? '')));
                        if ($ch !== '') {
                            $upcomingTopics[$ch] = true;
                        }
                    }
                }
            }
        }

        return [
            'by_subtopic_id'  => $bySubtopicId,
            'by_name_norm'    => $byNameNorm,
            'upcoming_topics' => $upcomingTopics,
        ];
    }

    /**
     * @param array<string, mixed> $rankRatings
     */
    protected function lookupRankRatingForTopic(
        array $rankRatings,
        string $subjectName,
        string $topicLabel,
        ?int $topicId,
        ?int $subTopicId
    ): ?string {
        if ($subTopicId !== null && $subTopicId > 0 && isset($rankRatings['by_subtopic_id'][$subTopicId])) {
            return (string) $rankRatings['by_subtopic_id'][$subTopicId];
        }
        $norm = strtolower(trim((string) preg_replace('/^\d+\s+/', '', $topicLabel)));
        if ($norm !== '' && isset($rankRatings['by_name_norm'][$norm])) {
            return (string) $rankRatings['by_name_norm'][$norm];
        }
        $normChap = strtolower(ChapterWeightageData::normalizeChapterName($topicLabel));
        if ($normChap !== '' && isset($rankRatings['by_name_norm'][$normChap])) {
            return (string) $rankRatings['by_name_norm'][$normChap];
        }
        return null;
    }

    protected function normalizeRankGrade(mixed $raw): ?string
    {
        if (is_array($raw)) {
            $raw = $raw['rating'] ?? ($raw['grade'] ?? null);
        }
        if (!is_string($raw) && !is_numeric($raw)) {
            return null;
        }
        $g = strtoupper(trim((string) $raw));
        if ($g === 'NA') {
            $g = 'N/A';
        }
        return in_array($g, ['A', 'B', 'C', 'N/A'], true) ? $g : null;
    }

    /**
     * @return array{url:string,label:string,has_reinforce_access:bool}
     */
    protected function resolveEligibleReinforceRouteReadOnly(int $studentId): array
    {
        $hasReinforce = $this->entitlementRepo->hasAccess($studentId, 'reinforce');
        $tCourses = $this->wpdb->prefix . 'cnm_courses';
        $reinforceCourseId = (int) $this->wpdb->get_var(
            "SELECT id FROM {$tCourses} WHERE LOWER(product_code) = 'reinforce' AND status = 'published' ORDER BY id ASC LIMIT 1"
        );

        if ($hasReinforce && $reinforceCourseId > 0) {
            return [
                'url'                  => site_url('/dashboard/courses/' . $reinforceCourseId),
                'label'                => 'Go to REINFORCE assessments',
                'has_reinforce_access' => true,
            ];
        }

        return [
            'url'                  => site_url('/dashboard/courses'),
            'label'                => 'Browse eligible courses & assessments',
            'has_reinforce_access' => $hasReinforce,
        ];
    }

    protected function formatDateLabel(string $rawDate): string
    {
        if (trim($rawDate) === '') {
            return 'Date unavailable';
        }
        try {
            $dt = new DateTimeImmutable($rawDate, $this->timezone);
            return $dt->format('j M Y');
        } catch (\Throwable $e) {
            return $rawDate;
        }
    }

    protected function formatSecondsLabel(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . 's';
        }
        $mins = intdiv($seconds, 60);
        $rem = $seconds % 60;
        if ($mins < 60) {
            return $rem > 0 ? "{$mins}m {$rem}s" : "{$mins}m";
        }
        $hrs = intdiv($mins, 60);
        $remM = $mins % 60;
        return $remM > 0 ? "{$hrs}h {$remM}m" : "{$hrs}h";
    }

    protected function formatNumber(float $val): string
    {
        if (abs($val - round($val)) < 0.001) {
            return (string) (int) round($val);
        }
        return rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');
    }
}
