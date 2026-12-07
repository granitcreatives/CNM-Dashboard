<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\Refocus;

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\LiveSessionRepository;
use CNM\Dashboard\Database\MentorWorkflowRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\ChapterPriorityEngine;
use CNM\Dashboard\Services\ChapterWeightageData;
use CNM\Dashboard\Services\LiveSession\LiveSessionService;
use CNM\Dashboard\Services\Mentoring\MentorWorkflowService;
use CNM\Dashboard\Services\StudyActivityService;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use wpdb;

/**
 * Authoritative Read-Only Domain Service for REFOCUS Home (Overview).
 *
 * Guarantees:
 * - Zero database mutations on read (no tasks created, no work completed,
 *   no rewards/wins/streaks written, no ratings altered).
 * - Strict separation between student A/B/C/N/A self-ratings, recorded
 *   practice/test evidence, self-reported planner task completion,
 *   recorded focus-session time, and rewards/consistency.
 * - Distinct unavailable/error state so missing or failing data sources
 *   never masquerade as "No plan yet", "0 study days", or a new student.
 */
class RefocusHomeService
{
    public const STATE_A_TODAY_ACTIVE = 'state_a_today_active';
    public const STATE_B_FIRST_VISIT = 'state_b_first_visit';
    public const STATE_C_SETUP_IN_PROGRESS = 'state_c_setup_in_progress';
    public const STATE_D_NO_MISSION_TODAY = 'state_d_no_mission_today';
    public const STATE_E_TODAY_COMPLETED = 'state_e_today_completed';
    public const STATE_UNAVAILABLE = 'state_unavailable';

    protected wpdb $wpdb;
    protected UniversalToolRepository $toolRepo;
    protected EntitlementRepository $entitlementRepo;
    protected CourseRepository $courseRepo;
    protected ?AuthorizationService $authService;
    protected StudyActivityService $studyActivityService;
    protected MentorWorkflowService $mentorService;
    protected MentorWorkflowRepository $mentorRepo;
    protected LiveSessionService $liveSessionService;
    protected LiveSessionRepository $liveSessionRepo;
    protected DateTimeZone $timezone;

    /**
     * Non-destructive simulated source failures for bounded verification tests.
     *
     * @var array<string, string>
     */
    protected array $simulatedFailures = [];

    public function __construct(
        ?UniversalToolRepository $toolRepo = null,
        ?EntitlementRepository $entitlementRepo = null,
        ?CourseRepository $courseRepo = null,
        ?AuthorizationService $authService = null,
        ?StudyActivityService $studyActivityService = null,
        ?MentorWorkflowService $mentorService = null,
        ?MentorWorkflowRepository $mentorRepo = null,
        ?LiveSessionService $liveSessionService = null,
        ?LiveSessionRepository $liveSessionRepo = null,
        ?wpdb $wpdb = null
    ) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->toolRepo = $toolRepo ?? (function_exists('cnm_app') ? (cnm_app(UniversalToolRepository::class) ?: new UniversalToolRepository()) : new UniversalToolRepository());
        $this->entitlementRepo = $entitlementRepo ?? (function_exists('cnm_app') ? (cnm_app(EntitlementRepository::class) ?: new EntitlementRepository()) : new EntitlementRepository());
        $this->courseRepo = $courseRepo ?? (function_exists('cnm_app') ? (cnm_app(CourseRepository::class) ?: new CourseRepository($this->entitlementRepo, $this->wpdb)) : new CourseRepository($this->entitlementRepo, $this->wpdb));
        $this->authService = $authService ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->studyActivityService = $studyActivityService ?? (function_exists('cnm_app') ? (cnm_app(StudyActivityService::class) ?: new StudyActivityService()) : new StudyActivityService());
        $this->mentorRepo = $mentorRepo ?? (function_exists('cnm_app') ? (cnm_app(MentorWorkflowRepository::class) ?: new MentorWorkflowRepository($this->wpdb)) : new MentorWorkflowRepository($this->wpdb));
        $this->mentorService = $mentorService ?? (function_exists('cnm_app') ? (cnm_app(MentorWorkflowService::class) ?: new MentorWorkflowService($this->mentorRepo, null, null, null, $this->toolRepo, $this->wpdb)) : new MentorWorkflowService($this->mentorRepo, null, null, null, $this->toolRepo, $this->wpdb));
        $this->liveSessionRepo = $liveSessionRepo ?? new LiveSessionRepository();
        $this->liveSessionService = $liveSessionService ?? new LiveSessionService($this->liveSessionRepo, $this->entitlementRepo);
        $this->timezone = new DateTimeZone('Asia/Kolkata');
    }

    public function setSimulatedFailure(string $sourceKey, string $errorMessage): void
    {
        $this->simulatedFailures[$sourceKey] = $errorMessage;
    }

    public function clearSimulatedFailures(): void
    {
        $this->simulatedFailures = [];
    }

    /**
     * Build the complete server-authoritative read model for REFOCUS Home.
     *
     * @param int         $studentId
     * @param array       $options   ['is_parent_viewer' => bool, 'reference_date' => ?string]
     * @return array<string, mixed>
     */
    public function getHomeViewModel(int $studentId, array $options = []): array
    {
        $isParentViewer = !empty($options['is_parent_viewer']);
        $nowDt = new DateTimeImmutable('now', $this->timezone);
        $todayStr = !empty($options['reference_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $options['reference_date'])
            ? (string) $options['reference_date']
            : wp_date('Y-m-d');

        $refDt = new DateTimeImmutable($todayStr, $this->timezone);
        $isoYear = (int) $refDt->format('o');
        $isoWeek = (int) $refDt->format('W');
        $mondayDt = $refDt->setISODate($isoYear, $isoWeek, 1);
        $sundayDt = $mondayDt->modify('+6 days');
        $mondayStr = $mondayDt->format('Y-m-d');
        $sundayStr = $sundayDt->format('Y-m-d');
        $activeWeekKey = sprintf('%04d-W%02d', $isoYear, $isoWeek);

        $studentUser = get_userdata($studentId);
        $studentName = $studentUser && !empty($studentUser->display_name)
            ? (string) $studentUser->display_name
            : 'Student';
        $initials = $this->computeInitials($studentName);

        $rawExam = (string) (get_user_meta($studentId, 'cnm_target_exam', true) ?: '');
        $targetExamNorm = $this->normalizeExam($rawExam);
        $rawClass = (string) (
            get_user_meta($studentId, 'cnm_academic_class', true)
            ?: (get_user_meta($studentId, 'cnm_class', true) ?: (get_user_meta($studentId, 'student_class', true) ?: ''))
        );

        $navigation = $this->buildProgramNavigation($studentId, $isParentViewer);
        $assignedMentor = !$isParentViewer ? $this->mentorService->getAssignedMentorForStudent($studentId) : null;

        $sourceStatus = [
            'power_planner'  => ['status' => 'available', 'error' => null],
            'rank_snapshot'  => ['status' => 'available', 'error' => null],
            'blueprint'      => ['status' => 'available', 'error' => null],
            'guidance'       => ['status' => 'available', 'error' => null],
            'momentum'       => ['status' => 'available', 'error' => null],
        ];

        foreach ($this->simulatedFailures as $sourceKey => $errMsg) {
            if (isset($sourceStatus[$sourceKey])) {
                $sourceStatus[$sourceKey] = [
                    'status' => 'unavailable',
                    'error'  => $errMsg,
                ];
            } elseif ($sourceKey === 'all' || $sourceKey === 'home') {
                $sourceStatus['power_planner'] = [
                    'status' => 'unavailable',
                    'error'  => $errMsg,
                ];
            }
        }

        // 1. Read canonical planner (`power_planner`), `rank_snapshot`, and `blueprint` strictly read-only
        $rawPlannerState = null;
        $rawPlannerData = [];
        if ($sourceStatus['power_planner']['status'] === 'available') {
            try {
                $this->wpdb->last_error = '';
                $rawPlannerState = $this->toolRepo->getCurrentState($studentId, 'power_planner', 'default');
                if (!empty($this->wpdb->last_error)) {
                    throw new \RuntimeException($this->wpdb->last_error);
                }
                if ($rawPlannerState !== null) {
                    $decoded = $rawPlannerState->data_decoded ?? json_decode((string) ($rawPlannerState->data ?? ''), true);
                    if ($rawPlannerState->data !== null && $rawPlannerState->data !== '' && !is_array($decoded)) {
                        throw new \RuntimeException('Stored planner state could not be decoded.');
                    }
                    $rawPlannerData = is_array($decoded) ? $decoded : [];
                }
            } catch (Throwable $e) {
                $sourceStatus['power_planner'] = [
                    'status' => 'unavailable',
                    'error'  => 'Planner state is temporarily unavailable.',
                ];
            }
        }

        $rawRankState = null;
        $rawRankData = [];
        if ($sourceStatus['rank_snapshot']['status'] === 'available') {
            try {
                $this->wpdb->last_error = '';
                $rawRankState = $this->toolRepo->getCurrentState($studentId, 'rank_snapshot', 'default');
                if (!empty($this->wpdb->last_error)) {
                    throw new \RuntimeException($this->wpdb->last_error);
                }
                if ($rawRankState !== null) {
                    $decoded = $rawRankState->data_decoded ?? json_decode((string) ($rawRankState->data ?? ''), true);
                    if ($rawRankState->data !== null && $rawRankState->data !== '' && !is_array($decoded)) {
                        throw new \RuntimeException('Stored Rank Snapshot state could not be decoded.');
                    }
                    $rawRankData = is_array($decoded) ? $decoded : [];
                } else {
                    $metaGrades = get_user_meta($studentId, 'cnm_chapter_grades_data', true);
                    if (is_array($metaGrades)) {
                        $rawRankData = $metaGrades;
                    }
                }
            } catch (Throwable $e) {
                $sourceStatus['rank_snapshot'] = [
                    'status' => 'unavailable',
                    'error'  => 'Topic rating data is temporarily unavailable.',
                ];
            }
        }

        $rawBlueprintState = null;
        $rawBlueprintData = [];
        if ($sourceStatus['blueprint']['status'] === 'available') {
            try {
                $this->wpdb->last_error = '';
                $rawBlueprintState = $this->toolRepo->getCurrentState($studentId, 'blueprint', 'default');
                if (!empty($this->wpdb->last_error)) {
                    throw new \RuntimeException($this->wpdb->last_error);
                }
                if ($rawBlueprintState !== null) {
                    $decoded = $rawBlueprintState->data_decoded ?? json_decode((string) ($rawBlueprintState->data ?? ''), true);
                    $rawBlueprintData = is_array($decoded) ? $decoded : [];
                }
            } catch (Throwable $e) {
                $sourceStatus['blueprint'] = [
                    'status' => 'unavailable',
                    'error'  => 'Blueprint data is temporarily unavailable.',
                ];
            }
        }

        // Core planning or topic-rating failure MUST return an explicit unavailable state,
        // NEVER presenting as "You have not started", "No plan yet", or "0 study days".
        $failedCoreSources = [];
        foreach (['power_planner', 'rank_snapshot'] as $coreKey) {
            if ($sourceStatus[$coreKey]['status'] !== 'available') {
                $failedCoreSources[$coreKey] = $sourceStatus[$coreKey]['error'] ?: 'Data source unavailable.';
            }
        }

        if (!empty($failedCoreSources)) {
            return [
                'status'              => 'unavailable',
                'home_state'          => self::STATE_UNAVAILABLE,
                'retryable'           => true,
                'error_code'          => 'source_unavailable',
                'error_message'       => 'We could not load your current REFOCUS plan right now. Your saved plan and ratings are untouched.',
                'failed_sources'      => $failedCoreSources,
                'source_status'       => $sourceStatus,
                'student'             => [
                    'id'              => $studentId,
                    'display_name'    => $studentName,
                    'initials'        => $initials,
                    'target_exam'     => $rawExam ?: null,
                    'academic_class'  => $rawClass ?: null,
                    'is_parent_view'  => $isParentViewer,
                ],
                'mentor_header'       => $this->buildMentorHeader($assignedMentor, $isParentViewer),
                'navigation'          => $navigation,
                'hero'                => [
                    'eyebrow'  => 'REFOCUS · OVERVIEW',
                    'heading'  => 'REFOCUS Overview',
                    'subtitle' => 'Your study workspace is temporarily unable to reach your saved planning records.',
                ],
                'today_date'          => $todayStr,
                'active_week_key'     => $activeWeekKey,
                'generated_at'        => $nowDt->format('Y-m-d H:i:s'),
            ];
        }

        // 2. Evaluate Setup & Topic Assessment Progress (strictly separating fully rated, partially rated, N/A, unrated)
        try {
            $assessmentProgress = $this->evaluateAssessmentProgress($studentId, $targetExamNorm, $rawClass, $rawRankData);
        } catch (Throwable $e) {
            error_log('[RefocusHomeService] Academic taxonomy query failure for student ' . $studentId . ': ' . $e->getMessage());
            $sourceStatus['rank_snapshot'] = [
                'status'     => 'unavailable',
                'error'      => 'Academic taxonomy is temporarily unavailable.',
                'error_code' => 'taxonomy_unavailable',
            ];
            return [
                'status'              => 'unavailable',
                'home_state'          => self::STATE_UNAVAILABLE,
                'retryable'           => true,
                'error_code'          => 'source_unavailable',
                'error_message'       => 'We could not load your current REFOCUS plan right now. Your saved plan and ratings are untouched.',
                'failed_sources'      => ['rank_snapshot' => 'Academic taxonomy is temporarily unavailable.'],
                'source_status'       => $sourceStatus,
                'student'             => [
                    'id'              => $studentId,
                    'display_name'    => $studentName,
                    'initials'        => $initials,
                    'target_exam'     => $rawExam ?: null,
                    'academic_class'  => $rawClass ?: null,
                    'is_parent_view'  => $isParentViewer,
                ],
                'mentor_header'       => $this->buildMentorHeader($assignedMentor, $isParentViewer),
                'navigation'          => $navigation,
                'hero'                => [
                    'eyebrow'  => 'REFOCUS · OVERVIEW',
                    'heading'  => 'REFOCUS Overview',
                    'subtitle' => 'Your study workspace is temporarily unable to reach your saved planning records.',
                ],
                'today_date'          => $todayStr,
                'active_week_key'     => $activeWeekKey,
                'generated_at'        => $nowDt->format('Y-m-d H:i:s'),
            ];
        }

        // 3. Evaluate Weekly Availability & Canonical Planner State independently
        $availabilityInfo = $this->evaluateAvailability($rawPlannerData, $rawBlueprintData);
        $plannerEvaluation = $this->evaluateCanonicalPlanner(
            $studentId,
            $rawPlannerData,
            $rawBlueprintData,
            $todayStr,
            $mondayStr,
            $sundayStr,
            $isParentViewer
        );

        $hasPlan = $plannerEvaluation['has_plan'];
        $planSetupStatus = $plannerEvaluation['plan_setup_status'];

        // 4. Determine Authoritative Home State (Section 6)
        $homeState = self::STATE_B_FIRST_VISIT;
        $nextMission = null;
        $priorityExplanation = null;
        $stateCard = null;
        $hero = [
            'eyebrow'  => 'REFOCUS · OVERVIEW',
            'heading'  => 'Make today count.',
            'subtitle' => 'One clear priority. A realistic plan. Your next step.',
        ];

        if ($hasPlan) {
            // Existing useful plans remain usable even if topic assessment is partial.
            $todayActiveTasks = $plannerEvaluation['today_active_tasks'];
            $todayIncompleteTasks = $plannerEvaluation['today_incomplete_tasks'];
            $todayCompletedTasks = $plannerEvaluation['today_completed_tasks'];

            if (count($todayIncompleteTasks) > 0) {
                $homeState = self::STATE_A_TODAY_ACTIVE;
                $selectedBlock = $this->selectNextMissionBlock($studentId, $todayIncompleteTasks);
                $nextMission = $this->buildNextMissionModel($studentId, $selectedBlock, count($todayActiveTasks), count($todayIncompleteTasks));
                $priorityExplanation = $this->buildPriorityExplanation(
                    $studentId,
                    $selectedBlock,
                    $nextMission,
                    $targetExamNorm,
                    $rawClass,
                    $assessmentProgress,
                    count($todayIncompleteTasks)
                );
            } elseif (count($todayActiveTasks) > 0 && count($todayCompletedTasks) === count($todayActiveTasks)) {
                $homeState = self::STATE_E_TODAY_COMPLETED;
                $dueRevisionCount = $this->countDueRevisionItemsReadOnly($studentId, $todayStr);
                $stateCard = $this->buildTodayCompletedCard(
                    count($todayCompletedTasks),
                    $plannerEvaluation['today_planned_minutes'],
                    $dueRevisionCount
                );
            } else {
                $homeState = self::STATE_D_NO_MISSION_TODAY;
                $stateCard = $this->buildNoMissionTodayCard(
                    $plannerEvaluation['overdue_count'],
                    $plannerEvaluation['week_scheduled_count']
                );
            }
        } else {
            $hasAnyAssessment = ($assessmentProgress['total_fully_rated_chapters'] > 0)
                || ($assessmentProgress['total_partially_rated_chapters'] > 0)
                || ($assessmentProgress['total_explicit_ratings'] > 0);
            $hasStartedSetup = $hasAnyAssessment
                || $availabilityInfo['is_set']
                || ($planSetupStatus === 'draft');

            if ($hasStartedSetup) {
                $homeState = self::STATE_C_SETUP_IN_PROGRESS;
                $hero = [
                    'eyebrow'  => 'REFOCUS · OVERVIEW',
                    'heading'  => 'Welcome back to REFOCUS.',
                    'subtitle' => 'Continue setting up your plan.',
                ];
                $stateCard = $this->buildSetupInProgressCard($assessmentProgress, $availabilityInfo, $planSetupStatus);
            } else {
                $homeState = self::STATE_B_FIRST_VISIT;
                $hero = [
                    'eyebrow'  => 'REFOCUS · OVERVIEW',
                    'heading'  => 'Welcome to REFOCUS.',
                    'subtitle' => 'Build your plan from your real starting point.',
                ];
                $stateCard = $this->buildFirstVisitCard();
            }
        }

        // 5. Build Weekly Summary ("Your week at a glance" / "Time allocated")
        $weeklySummary = $this->buildWeeklySummary(
            $homeState,
            $hasPlan,
            $availabilityInfo,
            $plannerEvaluation,
            $mondayStr,
            $sundayStr
        );

        // 6. Build Guidance Card (one published REFOCUS strategy session or authorised mentor feedback item)
        $guidance = $this->buildGuidanceCard(
            $studentId,
            $activeWeekKey,
            $assignedMentor,
            $rawPlannerData,
            $isParentViewer,
            $sourceStatus
        );

        // 7. Build Momentum Strip (read-only meaningful study days streak + read-only recent Win Vault record)
        $momentum = $this->buildMomentumStrip($studentId, $todayStr, $sourceStatus);

        return [
            'status'               => 'ok',
            'home_state'           => $homeState,
            'retryable'            => false,
            'source_status'        => $sourceStatus,
            'student'              => [
                'id'               => $studentId,
                'display_name'     => $studentName,
                'initials'         => $initials,
                'target_exam'      => $rawExam ?: null,
                'target_exam_norm' => $targetExamNorm,
                'academic_class'   => $rawClass ?: null,
                'is_parent_view'   => $isParentViewer,
            ],
            'mentor_header'        => $this->buildMentorHeader($assignedMentor, $isParentViewer),
            'navigation'           => $navigation,
            'hero'                 => $hero,
            'next_mission'         => $nextMission,
            'state_card'           => $stateCard,
            'priority_explanation' => $priorityExplanation,
            'weekly_summary'       => $weeklySummary,
            'guidance'             => $guidance,
            'momentum'             => $momentum,
            'assessment_progress'  => $assessmentProgress,
            'today_date'           => $todayStr,
            'active_week_key'      => $activeWeekKey,
            'generated_at'         => $nowDt->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Program navigation strictly mapped to real existing destinations (Section 3).
     *
     * @return array<string, mixed>
     */
    public function buildProgramNavigation(int $studentId, bool $isParentViewer, string $activeKey = 'overview'): array
    {
        $hasRefocus = $this->hasProductEntitlement($studentId, 'refocus');
        $trialState = 'eligible';
        if (!$hasRefocus && !$isParentViewer && $studentId > 0 && function_exists('cnm_get_student_trial_status')) {
            $trialStatus = cnm_get_student_trial_status($studentId);
            $trialState = (string) ($trialStatus['state'] ?? 'eligible');
        }
        $hasTrialOrExpiredNav = $hasRefocus || (!$isParentViewer && in_array($trialState, ['active', 'expired', 'pro_full'], true));
        $isScopedParent = ($isParentViewer && $studentId > 0);
        $strategySessionsUrl = $isScopedParent
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/strategy-sessions'))
            : site_url('/dashboard/refocus/strategy-sessions');

        if (!$hasTrialOrExpiredNav || $isParentViewer) {
            $strategyNavItem = [
                'key'                => 'strategy_sessions',
                'label'              => 'Strategy Sessions',
                'url'                => $strategySessionsUrl,
                'active'             => ($activeKey === 'strategy_sessions'),
                'accessible'         => false,
                'unavailable_badge'  => 'Unavailable',
                'unavailable_reason' => $isParentViewer ? 'Strategy sessions are student-only' : 'Active REFOCUS entitlement required',
            ];
        } else {
            $strategyNavItem = [
                'key'        => 'strategy_sessions',
                'label'      => 'Strategy Sessions',
                'url'        => $strategySessionsUrl,
                'active'     => ($activeKey === 'strategy_sessions'),
                'accessible' => true,
            ];
        }

        $mockAutopsyUrl = $isScopedParent
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/mock-autopsy'))
            : site_url('/dashboard/refocus/mock-autopsy');
        $weeklyReviewUrl = $isScopedParent
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/weekly-review'))
            : site_url('/dashboard/refocus/weekly-review');

        $reviewImproveItems = [
            [
                'key'        => 'mock_autopsy',
                'label'      => 'Mock Autopsy',
                'url'        => $mockAutopsyUrl,
                'active'     => ($activeKey === 'mock_autopsy'),
                'accessible' => $hasTrialOrExpiredNav,
            ],
            [
                'key'        => 'weekly_review',
                'label'      => 'Weekly Review',
                'url'        => $weeklyReviewUrl,
                'active'     => ($activeKey === 'weekly_review'),
                'accessible' => $hasTrialOrExpiredNav,
            ],
            $strategyNavItem,
        ];
        $progressWinsUrl = $isScopedParent
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/progress-wins'))
            : site_url('/dashboard/refocus/progress-wins');
        $reviewImproveItems[] = [
            'key'        => 'progress_wins',
            'label'      => 'Progress & Wins',
            'url'        => $progressWinsUrl,
            'active'     => ($activeKey === 'progress_wins'),
            'accessible' => $hasTrialOrExpiredNav,
        ];

        $overviewUrl = $isScopedParent
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus'))
            : site_url('/dashboard/refocus');
        $rankSnapshotUrl = $isScopedParent
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/rank-snapshot'))
            : site_url('/dashboard/refocus/rank-snapshot');
        $blueprintUrl = $isScopedParent
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/blueprint'))
            : site_url('/dashboard/refocus/blueprint');
        $weeklyPlannerUrl = $isScopedParent
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/weekly-planner'))
            : site_url('/dashboard/refocus/weekly-planner');
        $dailyMissionsUrl = $isScopedParent
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/daily-missions'))
            : site_url('/dashboard/refocus/daily-missions');
        $focusBlocksUrl = $isScopedParent
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/focus-blocks'))
            : site_url('/dashboard/refocus/focus-blocks');
        $workspaceUrl = $isScopedParent
            ? add_query_arg('student_id', $studentId, site_url('/parent'))
            : site_url('/dashboard#today');
        $workspaceLabel = $isScopedParent ? 'Parent portal' : 'My workspace';
        $footerLabel = $isScopedParent ? 'Parent portal' : 'Student workspace';

        return [
            'back_to_workspace' => [
                'label' => $workspaceLabel,
                'url'   => $workspaceUrl,
            ],
            'overview' => [
                'key'        => 'overview',
                'label'      => 'Overview',
                'url'        => $overviewUrl,
                'active'     => ($activeKey === 'overview'),
                'accessible' => $hasTrialOrExpiredNav,
            ],
            'groups' => [
                [
                    'heading' => 'ASSESS & PLAN',
                    'items'   => [
                        [
                            'key'        => 'rank_snapshot',
                            'label'      => 'Rank Snapshot',
                            'url'        => $rankSnapshotUrl,
                            'active'     => ($activeKey === 'rank_snapshot'),
                            'accessible' => $hasTrialOrExpiredNav,
                        ],
                        [
                            'key'        => 'blueprint',
                            'label'      => '90-Day Blueprint',
                            'url'        => $blueprintUrl,
                            'active'     => ($activeKey === 'blueprint'),
                            'accessible' => $hasTrialOrExpiredNav,
                        ],
                        [
                            'key'        => 'weekly_planner',
                            'label'      => 'Weekly Planner',
                            'url'        => $weeklyPlannerUrl,
                            'active'     => ($activeKey === 'weekly_planner'),
                            'accessible' => $hasTrialOrExpiredNav,
                        ],
                    ],
                ],
                [
                    'heading' => 'EXECUTE',
                    'items'   => [
                        [
                            'key'        => 'daily_missions',
                            'label'      => 'Daily Missions',
                            'url'        => $dailyMissionsUrl,
                            'active'     => ($activeKey === 'daily_missions'),
                            'accessible' => $hasTrialOrExpiredNav,
                        ],
                        [
                            'key'        => 'focus_blocks',
                            'label'      => 'Focus Blocks',
                            'url'        => $focusBlocksUrl,
                            'active'     => ($activeKey === 'focus_blocks'),
                            'accessible' => $hasTrialOrExpiredNav,
                        ],
                    ],
                ],
                [
                    'heading' => 'REVIEW & IMPROVE',
                    'items'   => $reviewImproveItems,
                ],
            ],
            'footer_workspace' => [
                'label' => $footerLabel,
                'url'   => $workspaceUrl,
            ],
        ];
    }

    /**
     * Build top-bar mentor link following the existing mentor-access pattern.
     *
     * @param array<string, mixed>|null $assignedMentor
     * @return array<string, mixed>|null
     */
    protected function buildMentorHeader(?array $assignedMentor, bool $isParentViewer): ?array
    {
        if ($isParentViewer) {
            return null;
        }
        if ($assignedMentor !== null) {
            return [
                'assigned'    => true,
                'label'       => 'My mentor',
                'mentor_name' => (string) $assignedMentor['mentor_name'],
                'url'         => site_url('/dashboard/refocus/weekly-review'),
            ];
        }
        return [
            'assigned'    => false,
            'label'       => 'My mentor',
            'mentor_name' => null,
            'url'         => site_url('/dashboard/refocus/weekly-review'),
        ];
    }

    /**
     * Evaluate saved topic & chapter ratings from `rank_snapshot` without inventing ratings
     * or inferring `N/A` from missing keys.
     *
     * Rules enforced:
     * - Valid explicit ratings are strictly `'A'`, `'B'`, `'C'`, `'N/A'`.
     * - Missing, empty, null, or unknown values remain unrated/unassessed.
     * - A chapter with required subtopics is counted as fully rated ONLY when every required
     *   subtopic has an explicit rating; if >= 1 but < all required subtopics are rated, it is
     *   counted separately in `partially_rated_chapters`.
     * - `N/A` counts as an explicit rating (`rated_na_count`), never as learned/mastered.
     *
     * @param array<string, mixed> $rawRankData
     * @return array<string, mixed>
     */
    protected function evaluateAssessmentProgress(
        int $studentId,
        string $examNorm,
        string $rawClass,
        array $rawRankData
    ): array {
        $classesToEvaluate = $this->resolveClassesToEvaluate($rawClass);
        $activeSubjects = ($examNorm === 'NEET')
            ? ['Physics', 'Chemistry', 'Biology']
            : ['Physics', 'Chemistry', 'Mathematics'];

        $rawGrades = is_array($rawRankData['grades'] ?? null) ? $rawRankData['grades'] : [];
        $rawSubtopicGrades = is_array($rawRankData['subtopic_grades'] ?? null) ? $rawRankData['subtopic_grades'] : [];
        $rawChaptersStruct = is_array($rawRankData['chapters'] ?? null) ? $rawRankData['chapters'] : [];
        $rawRequiredSubtopics = is_array($rawRankData['required_subtopics'] ?? null) ? $rawRankData['required_subtopics'] : [];

        // Guard against legacy untouched Rank Snapshot payloads where all chapters were bulk-dumped as 'N/A'
        // with total_assessed === 0 and no explicit user selection marker.
        if (
            !empty($rawGrades)
            && empty($rawSubtopicGrades)
            && empty($rawChaptersStruct)
            && isset($rawRankData['total_assessed'])
            && (int) $rawRankData['total_assessed'] === 0
            && empty($rawRankData['explicit_na_confirmed'])
        ) {
            $nonNaCount = 0;
            foreach ($rawGrades as $gVal) {
                $norm = $this->normalizeExplicitRating($gVal);
                if ($norm !== null && $norm !== 'N/A') {
                    $nonNaCount++;
                }
            }
            // If every single syllabus chapter was dumped at once (>= 30 keys, all 'N/A', total_assessed = 0),
            // treat untouched bulk initialization as unassessed rather than inferring all topics are N/A.
            if ($nonNaCount === 0 && count($rawGrades) >= 30) {
                $rawGrades = [];
            }
        }

        // Load academic taxonomy topics & subtopics from DB read-only
        $taxonomyBySubjAndTopicNorm = $this->loadAcademicTaxonomySubtopics($studentId);
        $taxonomyByChapterKey = $this->loadAcademicTaxonomyByChapterKey($studentId);

        $masterChapters = $this->getSyllabusChaptersList();
        $chapterLookupRatings = [];
        $chapterLookupCoverage = [];

        $subjectsSummary = [];
        foreach ($activeSubjects as $subj) {
            $subjectsSummary[$subj] = [
                'subject'                       => $subj,
                'total_chapters'                => 0,
                'fully_rated_chapters'          => 0,
                'subtopic_fully_rated_chapters' => 0,
                'legacy_chapter_rated_chapters' => 0,
                'rated_subtopics_count'         => 0,
                'partially_rated_chapters'      => 0,
                'unrated_chapters'              => 0,
                'learned_familiar_a'            => 0,
                'needs_work_bc'                 => 0,
                'explicit_na_chapters'          => 0,
            ];
        }

        $totalChapters = 0;
        $totalFullyRated = 0;
        $totalSubtopicFullyRated = 0;
        $totalLegacyChapterRated = 0;
        $totalRatedSubtopics = 0;
        $totalPartiallyRated = 0;
        $totalUnrated = 0;
        $totalExplicitRatings = 0;
        $totalExplicitNa = 0;
        $totalLearnedFamiliarA = 0;
        $totalNeedsWorkBC = 0;

        $matchedTaxonomyTopicIds = [];

        foreach ($classesToEvaluate as $classNorm) {
            foreach ($activeSubjects as $subject) {
                $chapList = $masterChapters[$classNorm][$subject] ?? [];
                foreach ($chapList as $chapName) {
                    $totalChapters++;
                    $subjectsSummary[$subject]['total_chapters']++;

                    $chapId = md5($classNorm . '_' . $subject . '_' . $chapName);
                    $normChap = ChapterWeightageData::normalizeChapterName($chapName);
                    $subjNormKey = $this->canonicalSubjectName($subject);

                    // Resolve required subtopics for this chapter (explicit schema or DB academic taxonomy)
                    $requiredSubtopics = [];
                    $customReq = $rawRequiredSubtopics[$chapId]
                        ?? ($rawRequiredSubtopics[$chapName]
                            ?? ($rawChaptersStruct[$chapId]['required_subtopics']
                                ?? ($rawChaptersStruct[$chapName]['required_subtopics'] ?? null)));
                    if (is_array($customReq) && !empty($customReq)) {
                        foreach ($customReq as $idx => $sItem) {
                            if (is_array($sItem)) {
                                $requiredSubtopics[] = [
                                    'id'   => (string) ($sItem['id'] ?? $sItem['sub_topic_id'] ?? $idx),
                                    'name' => (string) ($sItem['name'] ?? $sItem['sub_topic_name'] ?? ('Subtopic ' . ($idx + 1))),
                                ];
                            } else {
                                $requiredSubtopics[] = [
                                    'id'   => (string) $sItem,
                                    'name' => (string) $sItem,
                                ];
                            }
                        }
                    }
                    $taxTopic = $taxonomyByChapterKey[$chapId]
                        ?? ($taxonomyBySubjAndTopicNorm[$subjNormKey][$normChap] ?? null);
                    if (is_array($taxTopic)) {
                        $matchedTaxonomyTopicIds[(int) $taxTopic['topic_id']] = true;
                        if (empty($requiredSubtopics)) {
                            $requiredSubtopics = $taxTopic['subtopics'];
                        }
                    }

                    // Direct chapter-level explicit rating (if saved)
                    $chapterDirectRating = $this->resolveDirectChapterRating(
                        $chapId,
                        $chapName,
                        $normChap,
                        $rawGrades,
                        $rawChaptersStruct
                    );

                    if (!empty($requiredSubtopics)) {
                        $reqCount = count($requiredSubtopics);
                        $ratedSubCount = 0;
                        $subRatings = [];

                        foreach ($requiredSubtopics as $sub) {
                            $subRating = $this->resolveSubtopicRating(
                                $chapId,
                                $chapName,
                                (string) $sub['id'],
                                (string) $sub['name'],
                                $rawSubtopicGrades,
                                $rawGrades,
                                $rawChaptersStruct
                            );
                            if ($subRating !== null) {
                                $ratedSubCount++;
                                $subRatings[] = $subRating;
                                $totalRatedSubtopics++;
                                $subjectsSummary[$subject]['rated_subtopics_count']++;
                                $totalExplicitRatings++;
                                if ($subRating === 'N/A') {
                                    $totalExplicitNa++;
                                }
                            }
                        }

                        if ($ratedSubCount === $reqCount && $reqCount > 0) {
                            $totalFullyRated++;
                            $totalSubtopicFullyRated++;
                            $subjectsSummary[$subject]['fully_rated_chapters']++;
                            $subjectsSummary[$subject]['subtopic_fully_rated_chapters']++;
                            $effectiveChapGrade = $this->summarizeSubtopicGrades($subRatings);
                            $chapterLookupRatings[$normChap] = $effectiveChapGrade;
                            $chapterLookupCoverage[$normChap] = 'fully_rated';
                            $this->accumulateChapterMasteryBucket($effectiveChapGrade, $subjectsSummary[$subject], $totalLearnedFamiliarA, $totalNeedsWorkBC);
                        } elseif ($ratedSubCount > 0 || $chapterDirectRating !== null) {
                            // Chapter has required subtopics, and not all required subtopics have an explicit rating.
                            // Legacy chapter-only ratings ($ratedSubCount === 0 && $chapterDirectRating !== null) are
                            // recognised as chapter-level assessed (partially_rated_chapters + legacy_chapter_rated_chapters)
                            // without calling the student unassessed or claiming subtopics were rated.
                            $totalPartiallyRated++;
                            $subjectsSummary[$subject]['partially_rated_chapters']++;
                            $chapterLookupCoverage[$normChap] = 'partially_rated';
                            if ($ratedSubCount === 0 && $chapterDirectRating !== null) {
                                $totalLegacyChapterRated++;
                                $subjectsSummary[$subject]['legacy_chapter_rated_chapters']++;
                                $totalExplicitRatings++;
                                if ($chapterDirectRating === 'N/A') {
                                    $totalExplicitNa++;
                                }
                                $chapterLookupRatings[$normChap] = $chapterDirectRating;
                            } elseif (!empty($subRatings)) {
                                $chapterLookupRatings[$normChap] = $this->summarizeSubtopicGrades($subRatings);
                            }
                        } else {
                            $totalUnrated++;
                            $subjectsSummary[$subject]['unrated_chapters']++;
                        }
                    } else {
                        // Chapter has no child required subtopics defined: check explicit chapter rating
                        // Also check if ad-hoc subtopics were saved under rawChaptersStruct[$chapId]['subtopics']
                        $adHocSubs = $rawChaptersStruct[$chapId]['subtopics']
                            ?? ($rawChaptersStruct[$chapName]['subtopics'] ?? null);

                        if (is_array($adHocSubs) && count($adHocSubs) > 0) {
                            $reqCount = count($adHocSubs);
                            $ratedSubCount = 0;
                            $subRatings = [];
                            foreach ($adHocSubs as $sVal) {
                                $r = is_array($sVal) ? $this->normalizeExplicitRating($sVal['rating'] ?? $sVal['grade'] ?? null) : $this->normalizeExplicitRating($sVal);
                                if ($r !== null) {
                                    $ratedSubCount++;
                                    $subRatings[] = $r;
                                    $totalRatedSubtopics++;
                                    $subjectsSummary[$subject]['rated_subtopics_count']++;
                                    $totalExplicitRatings++;
                                    if ($r === 'N/A') {
                                        $totalExplicitNa++;
                                    }
                                }
                            }
                            if ($ratedSubCount === $reqCount) {
                                $totalFullyRated++;
                                $totalSubtopicFullyRated++;
                                $subjectsSummary[$subject]['fully_rated_chapters']++;
                                $subjectsSummary[$subject]['subtopic_fully_rated_chapters']++;
                                $effectiveChapGrade = $this->summarizeSubtopicGrades($subRatings);
                                $chapterLookupRatings[$normChap] = $effectiveChapGrade;
                                $this->accumulateChapterMasteryBucket($effectiveChapGrade, $subjectsSummary[$subject], $totalLearnedFamiliarA, $totalNeedsWorkBC);
                            } elseif ($ratedSubCount > 0 || $chapterDirectRating !== null) {
                                $totalPartiallyRated++;
                                $subjectsSummary[$subject]['partially_rated_chapters']++;
                                if ($ratedSubCount === 0 && $chapterDirectRating !== null) {
                                    $totalLegacyChapterRated++;
                                    $subjectsSummary[$subject]['legacy_chapter_rated_chapters']++;
                                }
                            } else {
                                $totalUnrated++;
                                $subjectsSummary[$subject]['unrated_chapters']++;
                            }
                        } elseif ($chapterDirectRating !== null) {
                            // Legacy chapter-level rating when no required subtopics are defined on the chapter:
                            // Recognised as chapter-assessed without calling the student unassessed or claiming subtopics were rated.
                            $totalFullyRated++;
                            $totalLegacyChapterRated++;
                            $totalExplicitRatings++;
                            $subjectsSummary[$subject]['fully_rated_chapters']++;
                            $subjectsSummary[$subject]['legacy_chapter_rated_chapters']++;
                            $chapterLookupRatings[$normChap] = $chapterDirectRating;
                            if ($chapterDirectRating === 'N/A') {
                                $totalExplicitNa++;
                            }
                            $this->accumulateChapterMasteryBucket($chapterDirectRating, $subjectsSummary[$subject], $totalLearnedFamiliarA, $totalNeedsWorkBC);
                        } else {
                            $totalUnrated++;
                            $subjectsSummary[$subject]['unrated_chapters']++;
                        }
                    }
                }
            }
        }

        // Also evaluate any DB academic taxonomy topics (e.g. Mechanics, Algebra, Physical Chemistry)
        // that have required subtopics and explicit subtopic ratings saved in rank_snapshot, if they
        // did not already match one of the syllabus chapter titles above.
        foreach ($taxonomyBySubjAndTopicNorm as $subjNorm => $topicsMap) {
            if (!isset($subjectsSummary[$subjNorm])) {
                continue;
            }
            foreach ($topicsMap as $normTop => $taxTopic) {
                $topicId = (int) $taxTopic['topic_id'];
                if (isset($matchedTaxonomyTopicIds[$topicId]) || empty($taxTopic['subtopics'])) {
                    continue;
                }
                $topicName = (string) $taxTopic['topic_name'];
                $topicKey = 'topic_' . $topicId;

                $reqCount = count($taxTopic['subtopics']);
                $ratedSubCount = 0;
                $subRatings = [];
                foreach ($taxTopic['subtopics'] as $sub) {
                    $subRating = $this->resolveSubtopicRating(
                        $topicKey,
                        $topicName,
                        (string) $sub['id'],
                        (string) $sub['name'],
                        $rawSubtopicGrades,
                        $rawGrades,
                        $rawChaptersStruct
                    );
                    if ($subRating !== null) {
                        $ratedSubCount++;
                        $subRatings[] = $subRating;
                    }
                }
                $directTopicRating = $this->resolveDirectChapterRating($topicKey, $topicName, $normTop, $rawGrades, $rawChaptersStruct);

                // Only include additional taxonomy topic units when the student/fixture has interacted with them
                if ($ratedSubCount > 0 || $directTopicRating !== null) {
                    $totalChapters++;
                    $subjectsSummary[$subjNorm]['total_chapters']++;
                    $totalRatedSubtopics += $ratedSubCount;
                    $subjectsSummary[$subjNorm]['rated_subtopics_count'] += $ratedSubCount;
                    $totalExplicitRatings += $ratedSubCount > 0 ? $ratedSubCount : 1;

                    foreach ($subRatings as $sr) {
                        if ($sr === 'N/A') {
                            $totalExplicitNa++;
                        }
                    }

                    if ($ratedSubCount === $reqCount) {
                        $totalFullyRated++;
                        $totalSubtopicFullyRated++;
                        $subjectsSummary[$subjNorm]['fully_rated_chapters']++;
                        $subjectsSummary[$subjNorm]['subtopic_fully_rated_chapters']++;
                        $eff = $this->summarizeSubtopicGrades($subRatings);
                        $chapterLookupRatings[$normTop] = $eff;
                        $this->accumulateChapterMasteryBucket($eff, $subjectsSummary[$subjNorm], $totalLearnedFamiliarA, $totalNeedsWorkBC);
                    } else {
                        $totalPartiallyRated++;
                        $subjectsSummary[$subjNorm]['partially_rated_chapters']++;
                        if ($ratedSubCount === 0 && $directTopicRating !== null) {
                            $totalLegacyChapterRated++;
                            $subjectsSummary[$subjNorm]['legacy_chapter_rated_chapters']++;
                            if ($directTopicRating === 'N/A') {
                                $totalExplicitNa++;
                            }
                        }
                        if (!empty($subRatings)) {
                            $chapterLookupRatings[$normTop] = $this->summarizeSubtopicGrades($subRatings);
                        } elseif ($directTopicRating !== null) {
                            $chapterLookupRatings[$normTop] = $directTopicRating;
                        }
                    }
                }
            }
        }

        // Determine focus subject to display/resume in State C (prefer subject currently in progress)
        $focusSubject = $activeSubjects[0] ?? 'Physics';
        foreach ($activeSubjects as $subj) {
            $sInfo = $subjectsSummary[$subj];
            $started = ($sInfo['fully_rated_chapters'] > 0 || $sInfo['partially_rated_chapters'] > 0);
            $incomplete = ($sInfo['fully_rated_chapters'] < $sInfo['total_chapters']);
            if ($started && $incomplete) {
                $focusSubject = $subj;
                break;
            }
        }
        if (
            $subjectsSummary[$focusSubject]['fully_rated_chapters'] === 0
            && $subjectsSummary[$focusSubject]['partially_rated_chapters'] === 0
        ) {
            foreach ($activeSubjects as $subj) {
                if ($subjectsSummary[$subj]['fully_rated_chapters'] > 0 || $subjectsSummary[$subj]['partially_rated_chapters'] > 0) {
                    $focusSubject = $subj;
                    break;
                }
            }
        }

        $topicStepStatus = 'not_started';
        if ($totalChapters > 0 && $totalFullyRated === $totalChapters && $totalPartiallyRated === 0) {
            $topicStepStatus = 'completed';
        } elseif ($totalFullyRated > 0 || $totalPartiallyRated > 0) {
            $topicStepStatus = 'in_progress';
        }

        $assessmentGranularity = 'none';
        if ($totalRatedSubtopics > 0 && $totalLegacyChapterRated > 0) {
            $assessmentGranularity = 'mixed';
        } elseif ($totalRatedSubtopics > 0) {
            $assessmentGranularity = 'subtopic';
        } elseif ($totalLegacyChapterRated > 0) {
            $assessmentGranularity = 'chapter_legacy';
        }

        return [
            'active_subjects'                => $activeSubjects,
            'classes_evaluated'              => $classesToEvaluate,
            'assessment_granularity'         => $assessmentGranularity,
            'total_chapters'                 => $totalChapters,
            'total_fully_rated_chapters'     => $totalFullyRated,
            'subtopic_fully_rated_chapters'  => $totalSubtopicFullyRated,
            'legacy_chapter_rated_chapters'  => $totalLegacyChapterRated,
            'rated_subtopics_count'          => $totalRatedSubtopics,
            'total_partially_rated_chapters' => $totalPartiallyRated,
            'total_unrated_chapters'         => $totalUnrated,
            'total_explicit_ratings'         => $totalExplicitRatings,
            'total_explicit_na_ratings'      => $totalExplicitNa,
            'learned_familiar_a_chapters'    => $totalLearnedFamiliarA,
            'needs_work_bc_chapters'         => $totalNeedsWorkBC,
            'topic_step_status'              => $topicStepStatus,
            'focus_subject'                  => $focusSubject,
            'subjects'                       => $subjectsSummary,
            'chapter_lookup_ratings'         => $chapterLookupRatings,
            'chapter_lookup_coverage'        => $chapterLookupCoverage,
        ];
    }

    /**
     * Evaluate saved weekly study availability without injecting in-memory defaults.
     *
     * @param array<string, mixed> $rawPlannerData
     * @param array<string, mixed> $rawBlueprintData
     * @return array<string, mixed>
     */
    protected function evaluateAvailability(array $rawPlannerData, array $rawBlueprintData): array
    {
        $plannerAssumptions = is_array($rawPlannerData['assumptions'] ?? null) ? $rawPlannerData['assumptions'] : [];
        $blueprintAssumptions = is_array($rawBlueprintData['assumptions'] ?? null) ? $rawBlueprintData['assumptions'] : [];

        $hasExplicitPlannerAvail = array_key_exists('weekly_availability_hours', $plannerAssumptions)
            && $plannerAssumptions['weekly_availability_hours'] !== null
            && $plannerAssumptions['weekly_availability_hours'] !== ''
            && is_numeric($plannerAssumptions['weekly_availability_hours']);

        $hasExplicitBlueprintAvail = false;
        $blueprintWeeklyHours = 0.0;
        if (
            array_key_exists('weekly_availability_hours', $blueprintAssumptions)
            && $blueprintAssumptions['weekly_availability_hours'] !== null
            && $blueprintAssumptions['weekly_availability_hours'] !== ''
        ) {
            if (is_numeric($blueprintAssumptions['weekly_availability_hours'])) {
                $hasExplicitBlueprintAvail = true;
                $blueprintWeeklyHours = max(0.0, round((float) $blueprintAssumptions['weekly_availability_hours'], 2));
            } elseif (is_array($blueprintAssumptions['weekly_availability_hours'])) {
                $sum = 0.0;
                $hasAnyNumericDay = false;
                foreach ($blueprintAssumptions['weekly_availability_hours'] as $dayVal) {
                    if ($dayVal !== null && $dayVal !== '' && is_numeric($dayVal)) {
                        $sum += max(0.0, (float) $dayVal);
                        $hasAnyNumericDay = true;
                    }
                }
                if ($hasAnyNumericDay) {
                    $hasExplicitBlueprintAvail = true;
                    $blueprintWeeklyHours = round($sum, 2);
                }
            }
        } elseif (
            array_key_exists('weekly_availability_total_hours', $blueprintAssumptions)
            && $blueprintAssumptions['weekly_availability_total_hours'] !== null
            && $blueprintAssumptions['weekly_availability_total_hours'] !== ''
            && is_numeric($blueprintAssumptions['weekly_availability_total_hours'])
        ) {
            $hasExplicitBlueprintAvail = true;
            $blueprintWeeklyHours = max(0.0, round((float) $blueprintAssumptions['weekly_availability_total_hours'], 2));
        }

        if ($hasExplicitPlannerAvail) {
            $hours = max(0.0, round((float) $plannerAssumptions['weekly_availability_hours'], 2));
            return [
                'is_set'            => true,
                'source'            => 'power_planner',
                'weekly_hours'      => $hours,
                'available_minutes' => (int) round($hours * 60),
                'is_zero'           => ($hours <= 0.0),
            ];
        }

        if ($hasExplicitBlueprintAvail) {
            $hours = $blueprintWeeklyHours;
            return [
                'is_set'            => true,
                'source'            => 'blueprint',
                'weekly_hours'      => $hours,
                'available_minutes' => (int) round($hours * 60),
                'is_zero'           => ($hours <= 0.0),
            ];
        }

        return [
            'is_set'            => false,
            'source'            => null,
            'weekly_hours'      => null,
            'available_minutes' => null,
            'is_zero'           => false,
        ];
    }

    /**
     * Evaluate canonical `power_planner` state for Today, Current Week (Mon-Sun), Overdue, and Plan existence.
     *
     * Deduplicates by canonical task ID so no task is ever double-counted across daily and weekly views.
     * Never fabricates missing task durations.
     *
     * @param array<string, mixed> $rawPlannerData
     * @param array<string, mixed> $rawBlueprintData
     * @return array<string, mixed>
     */
    protected function evaluateCanonicalPlanner(
        int $studentId,
        array $rawPlannerData,
        array $rawBlueprintData,
        string $todayStr,
        string $mondayStr,
        string $sundayStr,
        bool $isParentViewer
    ): array {
        $plannerMap = is_array($rawPlannerData['planner'] ?? null) ? $rawPlannerData['planner'] : [];

        $totalNonCancelledAllDates = 0;
        $overdueCount = 0;

        $todayActiveTasks = [];
        $todayIncompleteTasks = [];
        $todayCompletedTasks = [];
        $todayPlannedMinutes = 0;
        $todayMissingDurationCount = 0;
        $seenTodayTaskIds = [];

        $weekPlannedMinutes = 0;
        $weekScheduledCount = 0;
        $weekMissingDurationCount = 0;
        $seenWeekTaskIds = [];

        foreach ($plannerMap as $dateKey => $dayObj) {
            if (!is_string($dateKey) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateKey)) {
                continue;
            }
            $blocks = is_array($dayObj['blocks'] ?? null) ? $dayObj['blocks'] : [];
            foreach ($blocks as $idx => $blk) {
                if (!is_array($blk)) {
                    continue;
                }
                $statusRaw = strtolower(trim((string) ($blk['status'] ?? '')));
                if ($statusRaw === 'cancelled') {
                    continue;
                }

                $taskId = !empty($blk['id']) ? (string) $blk['id'] : ('legacy_' . $dateKey . '_' . $idx);
                $isDone = in_array($statusRaw, ['completed', 'done', 'complete'], true) || !empty($blk['is_completed']);

                $hasExplicitDuration = isset($blk['duration'])
                    && $blk['duration'] !== ''
                    && is_numeric($blk['duration'])
                    && (int) $blk['duration'] > 0;
                $durationMinutes = $hasExplicitDuration ? (int) $blk['duration'] : null;

                $normalized = $this->normalizeRawTaskBlock($blk, $taskId, $dateKey, $isDone, $durationMinutes, $isParentViewer);

                $totalNonCancelledAllDates++;

                if ($dateKey < $todayStr && !$isDone) {
                    $overdueCount++;
                }

                if ($dateKey >= $mondayStr && $dateKey <= $sundayStr) {
                    if (!isset($seenWeekTaskIds[$taskId])) {
                        $seenWeekTaskIds[$taskId] = true;
                        $weekScheduledCount++;
                        if ($durationMinutes !== null) {
                            $weekPlannedMinutes += $durationMinutes;
                        } else {
                            $weekMissingDurationCount++;
                        }
                    }
                }

                if ($dateKey === $todayStr) {
                    if (!isset($seenTodayTaskIds[$taskId])) {
                        $seenTodayTaskIds[$taskId] = true;
                        $todayActiveTasks[] = $normalized;
                        if ($durationMinutes !== null) {
                            $todayPlannedMinutes += $durationMinutes;
                        } else {
                            $todayMissingDurationCount++;
                        }
                        if ($isDone) {
                            $todayCompletedTasks[] = $normalized;
                        } else {
                            $todayIncompleteTasks[] = $normalized;
                        }
                    }
                }
            }
        }

        $hasRoadmapPriorities = !empty($rawPlannerData['roadmap']['priorities'])
            && is_array($rawPlannerData['roadmap']['priorities']);
        $hasPublishedBlueprint = !empty($rawBlueprintData['published_info']['published_at']);
        $hasBlueprintDraft = !empty($rawBlueprintData['proposed_tasks_next_7_days'])
            && is_array($rawBlueprintData['proposed_tasks_next_7_days']);

        $hasPlan = ($totalNonCancelledAllDates > 0) || $hasRoadmapPriorities || $hasPublishedBlueprint;

        $planSetupStatus = 'not_created';
        if ($hasPlan) {
            $planSetupStatus = 'created';
        } elseif ($hasBlueprintDraft) {
            $planSetupStatus = 'draft';
        }

        return [
            'has_plan'                     => $hasPlan,
            'plan_setup_status'            => $planSetupStatus,
            'total_scheduled_all_dates'    => $totalNonCancelledAllDates,
            'overdue_count'                => $overdueCount,
            'today_active_tasks'           => $todayActiveTasks,
            'today_incomplete_tasks'       => $todayIncompleteTasks,
            'today_completed_tasks'        => $todayCompletedTasks,
            'today_total_count'            => count($todayActiveTasks),
            'today_completed_count'        => count($todayCompletedTasks),
            'today_incomplete_count'       => count($todayIncompleteTasks),
            'today_planned_minutes'        => $todayPlannedMinutes,
            'today_missing_duration_count' => $todayMissingDurationCount,
            'week_scheduled_count'         => $weekScheduledCount,
            'week_planned_minutes'         => $weekPlannedMinutes,
            'week_missing_duration_count'  => $weekMissingDurationCount,
        ];
    }

    /**
     * Select the student's next incomplete mission from today's canonical queue.
     *
     * Respects existing student ordering/priority and access restrictions without
     * introducing a new ranking algorithm inside Home.
     *
     * @param array<int, array<string, mixed>> $todayIncompleteTasks
     * @return array<string, mixed>
     */
    protected function selectNextMissionBlock(int $studentId, array $todayIncompleteTasks): array
    {
        // 1. If the student already marked an accessible task "In Progress", keep it first.
        foreach ($todayIncompleteTasks as $task) {
            if (strtolower((string) ($task['status'] ?? '')) === 'in progress') {
                if ($this->isMissionDestinationAccessible($studentId, $task)) {
                    return $task;
                }
            }
        }

        // 2. Otherwise preserve the student's canonical queue order for accessible tasks.
        foreach ($todayIncompleteTasks as $task) {
            if ($this->isMissionDestinationAccessible($studentId, $task)) {
                return $task;
            }
        }

        // 3. Fallback if every scheduled task today points to an inaccessible lesson:
        // return the first task in queue with its restricted lesson action honestly disabled.
        return $todayIncompleteTasks[0];
    }

    /**
     * Build the Next Mission view model with honest, context-appropriate actions (Section 7).
     *
     * @param array<string, mixed> $block
     * @return array<string, mixed>
     */
    protected function buildNextMissionModel(
        int $studentId,
        array $block,
        int $todayTotalCount,
        int $todayRemainingCount
    ): array {
        $taskId = (string) $block['id'];
        $source = (string) ($block['source'] ?? 'planner');
        $sourceId = !empty($block['source_id']) ? (int) $block['source_id'] : 0;
        $subject = (string) ($block['subject'] ?? 'General');
        $taskType = (string) ($block['task_type'] ?? 'Study');
        $title = (string) ($block['title'] ?? 'Study mission');
        $durationMinutes = $block['duration']; // int|null (never fabricated)
        $criterion = trim((string) ($block['completion_criterion'] ?? ''));

        $focusBlockUrl = add_query_arg(
            [
                'focus_task_id' => $taskId,
                'focus_source'  => $source,
            ],
            site_url('/dashboard')
        ) . '#focus-block';

        $dailyMissionsUrl = site_url('/dashboard/refocus/daily-missions');
        $todayPlanUrl = site_url('/dashboard#plan');

        $programLabel = 'REFOCUS';
        $sourceDescriptor = $subject !== 'General' ? ($subject . ' · ' . $taskType) : $taskType;
        $primaryAction = null;
        $secondaryAction = null;
        $accessNotice = null;
        $lessonContext = null;

        if ($source === 'lesson' && $sourceId > 0) {
            $lessonCheck = $this->inspectLessonAccessibility($studentId, $sourceId);
            $lessonContext = $lessonCheck;

            if ($lessonCheck['accessible']) {
                $title = $block['raw_has_title'] ? $title : $lessonCheck['lesson_title'];
                $programLabel = strtoupper($lessonCheck['product_code']);
                if ($programLabel === 'RECONNECT') {
                    $sourceDescriptor = $lessonCheck['has_published_checkpoint']
                        ? 'Concept lesson + understanding check'
                        : 'Concept lesson';
                } elseif ($programLabel === 'REINFORCE') {
                    $sourceDescriptor = 'Guided practice lesson';
                } else {
                    $sourceDescriptor = $lessonCheck['course_title'] ?: 'Course lesson';
                }

                $lessonUrl = add_query_arg(
                    [
                        'return_to' => 'refocus_home',
                        'task_id'   => $taskId,
                    ],
                    site_url('/dashboard/courses/lesson/' . $sourceId)
                );

                $primaryAction = [
                    'label' => 'Open lesson',
                    'url'   => $lessonUrl,
                    'kind'  => 'open_lesson',
                ];
                $secondaryAction = [
                    'label' => 'Study in a Focus Block',
                    'url'   => $focusBlockUrl,
                    'kind'  => 'focus_block',
                ];
            } else {
                // Do not label inaccessible/unentitled tasks "Open lesson" or invent course access.
                $programLabel = !empty($lessonCheck['product_code']) ? strtoupper((string) $lessonCheck['product_code']) : 'COURSE';
                $sourceDescriptor = 'Lesson access unavailable';
                $accessNotice = $lessonCheck['reason'] ?: 'This lesson is not currently accessible under your active program entitlements.';
                $primaryAction = [
                    'label' => 'Study in a Focus Block',
                    'url'   => $focusBlockUrl,
                    'kind'  => 'focus_block',
                ];
                $secondaryAction = [
                    'label' => 'Adjust in today\'s plan',
                    'url'   => $todayPlanUrl,
                    'kind'  => 'open_plan',
                ];
            }
        } elseif ($source === 'review_queue' || !empty($block['review_item_uid']) || stripos($taskType, 'revision') !== false) {
            $programLabel = 'REFOCUS';
            $sourceDescriptor = ($subject !== 'General' ? $subject . ' · ' : '') . 'Spaced revision';
            $primaryAction = [
                'label' => 'Open revision queue',
                'url'   => site_url('/dashboard#revision'),
                'kind'  => 'open_revision',
            ];
            $secondaryAction = [
                'label' => 'Study in a Focus Block',
                'url'   => $focusBlockUrl,
                'kind'  => 'focus_block',
            ];
        } elseif (!empty($block['is_autopsy_task']) || !empty($block['autopsy_entry_uid']) || $source === 'mock_autopsy') {
            $programLabel = 'REFOCUS';
            $sourceDescriptor = ($subject !== 'General' ? $subject . ' · ' : '') . 'Mock Autopsy follow-up';
            $primaryAction = [
                'label' => 'Open Mock Autopsy',
                'url'   => !empty($block['source_url']) ? (string) $block['source_url'] : site_url('/dashboard/refocus/mock-autopsy'),
                'kind'  => 'open_autopsy',
            ];
            $secondaryAction = [
                'label' => 'Study in a Focus Block',
                'url'   => $focusBlockUrl,
                'kind'  => 'focus_block',
            ];
        } elseif (in_array(strtolower($taskType), ['practice', 'problem solving', 'pyq', 'drill', 'mock test', 'test'], true)) {
            $programLabel = 'REFOCUS';
            $sourceDescriptor = ($subject !== 'General' ? $subject . ' · ' : '') . $taskType;
            $primaryAction = [
                'label' => 'Open daily missions',
                'url'   => $dailyMissionsUrl,
                'kind'  => 'open_daily_missions',
            ];
            $secondaryAction = [
                'label' => 'Study in a Focus Block',
                'url'   => $focusBlockUrl,
                'kind'  => 'focus_block',
            ];
        } else {
            if (!empty($block['mentor_feedback_id'])) {
                $programLabel = 'MENTOR GUIDANCE';
                $sourceDescriptor = ($subject !== 'General' ? $subject . ' · ' : '') . $taskType;
            } else {
                $programLabel = 'REFOCUS';
                $sourceDescriptor = ($subject !== 'General' ? $subject . ' · ' : '') . ($source === 'external' ? 'External study' : $taskType);
            }
            $primaryAction = [
                'label' => 'Study in a Focus Block',
                'url'   => $focusBlockUrl,
                'kind'  => 'focus_block',
            ];
            $secondaryAction = [
                'label' => 'Open in today\'s plan',
                'url'   => $todayPlanUrl,
                'kind'  => 'open_plan',
            ];
        }

        $effectiveSubject = $subject;
        if (($effectiveSubject === '' || $effectiveSubject === 'General') && !empty($lessonContext['subject_name'])) {
            $effectiveSubject = (string) $lessonContext['subject_name'];
        }
        $subjectKey = $this->resolveSubjectAccentKey($effectiveSubject);

        return [
            'task_id'                => $taskId,
            'title'                  => $title,
            'subject'                => $effectiveSubject,
            'subject_key'            => $subjectKey,
            'chapter'                => (string) ($block['chapter'] ?? ''),
            'task_type'              => $taskType,
            'source'                 => $source,
            'source_id'              => $sourceId > 0 ? $sourceId : null,
            'program_label'          => $programLabel,
            'source_descriptor'      => $sourceDescriptor,
            'program_line'           => $programLabel . ' · ' . $sourceDescriptor,
            'has_duration'           => ($durationMinutes !== null),
            'duration_minutes'       => $durationMinutes,
            'duration_label'         => ($durationMinutes !== null) ? ($durationMinutes . ' min planned') : null,
            'has_completion_cond'    => ($criterion !== ''),
            'completion_criterion'   => $criterion,
            'primary_action'         => $primaryAction,
            'secondary_action'       => $secondaryAction,
            'access_notice'          => $accessNotice,
            'view_today_missions'    => [
                'label'           => 'View today\'s missions',
                'url'             => $dailyMissionsUrl,
                'total_today'     => $todayTotalCount,
                'remaining_today' => $todayRemainingCount,
            ],
            'lesson_context'         => $lessonContext,
        ];
    }

    /**
     * Resolve canonical subject accent key for small labels/icons when subject is known.
     */
    protected function resolveSubjectAccentKey(?string $subject): ?string
    {
        $norm = strtolower(trim((string) $subject));
        if ($norm === '' || $norm === 'general') {
            return null;
        }
        if (str_contains($norm, 'physic')) {
            return 'physics';
        }
        if (str_contains($norm, 'chem')) {
            return 'chemistry';
        }
        if (str_contains($norm, 'math')) {
            return 'mathematics';
        }
        if (str_contains($norm, 'bio')) {
            return 'biology';
        }
        return null;
    }

    /**
     * Build a brief Priority Explanation ("Why this comes first") ONLY when supported
     * by real stored data (Section 8). Returns null to omit the card when unsupported.
     *
     * Rules enforced:
     * - Keep one clear reason (`headline`) and at most one brief supporting sentence (`supporting_lines`).
     * - Never infer prerequisites from lesson titles; use only stored links/metadata.
     * - Never silently overwrite student's A/B/C/N/A rating using test scores; flag disagreements separately.
     * - Keep unsupported numeric weightage out of the Home summary; expose internal planning/model
     *   assumptions honestly inside the accessible detail disclosure.
     * - State manual selection/ordering plainly when applicable.
     *
     * @param array<string, mixed> $block
     * @param array<string, mixed> $nextMission
     * @param array<string, mixed> $assessmentProgress
     * @return array<string, mixed>|null
     */
    protected function buildPriorityExplanation(
        int $studentId,
        array $block,
        array $nextMission,
        string $examNorm,
        string $rawClass,
        array $assessmentProgress,
        int $todayIncompleteCount
    ): ?array {
        $chapterRaw = trim((string) ($block['raw_chapter'] ?? ''));
        $lessonCtx = is_array($nextMission['lesson_context'] ?? null) ? $nextMission['lesson_context'] : null;
        if ($chapterRaw === '' && !empty($lessonCtx['topic_name'])) {
            $chapterRaw = (string) $lessonCtx['topic_name'];
        }
        $normChap = $chapterRaw !== '' ? ChapterWeightageData::normalizeChapterName($chapterRaw) : '';
        $subject = (string) ($block['subject'] ?? ($lessonCtx['subject_name'] ?? 'General'));

        $ratingMap = $assessmentProgress['chapter_lookup_ratings'] ?? [];
        $coverageMap = $assessmentProgress['chapter_lookup_coverage'] ?? [];
        $studentRating = ($normChap !== '' && isset($ratingMap[$normChap])) ? (string) $ratingMap[$normChap] : null;
        $chapterCoverage = ($normChap !== '' && isset($coverageMap[$normChap])) ? (string) $coverageMap[$normChap] : 'fully_rated';

        $tag = null;
        $headline = null;
        $supportingSentence = null;
        $disagreementLine = null;
        $weightageDisclosure = null;
        $disclosureItems = [];

        // 1. Student self-rating (never overwritten by test scores, never inventing B from partial A or A+N/A)
        if ($studentRating !== null) {
            if ($studentRating === 'C') {
                $headline = 'Concept needs work · Your rating: C';
                $tag = 'Topic rating';
                $disclosureItems[] = [
                    'tone' => 'neutral',
                    'text' => 'Rating source: Saved Rank Snapshot rating C (core concept understanding needs work).',
                ];
            } elseif ($studentRating === 'B') {
                $headline = 'Advanced practice needed · Your rating: B';
                $tag = 'Topic rating';
                $disclosureItems[] = [
                    'tone' => 'neutral',
                    'text' => 'Rating source: Saved Rank Snapshot rating B (concepts understood, while advanced problem application needs work).',
                ];
            } elseif ($studentRating === 'A') {
                if ($chapterCoverage === 'partially_rated') {
                    $headline = 'Rated A on assessed subtopics · Finish chapter assessment';
                    $tag = 'Partial assessment';
                    $disclosureItems[] = [
                        'tone' => 'neutral',
                        'text' => 'Rating source: Saved Rank Snapshot rating A on assessed subtopics; remaining subtopics in this chapter are still unrated.',
                    ];
                } else {
                    $headline = 'Maintenance review · Your rating: A';
                    $tag = 'Topic rating';
                    $disclosureItems[] = [
                        'tone' => 'neutral',
                        'text' => 'Rating source: Saved Rank Snapshot rating A (scheduled to maintain sharpness).',
                    ];
                }
            } elseif ($studentRating === 'N/A') {
                $headline = 'Not yet started · Your rating: N/A';
                $tag = 'Topic rating';
                $disclosureItems[] = [
                    'tone' => 'neutral',
                    'text' => 'Rating source: Saved Rank Snapshot rating N/A (untouched content marked not taught or started yet).',
                ];
            }

            // Check separate recorded test/weakness evidence for disagreements without altering studentRating
            $disagreementLine = $this->findTestRatingDisagreement(
                $studentId,
                $studentRating,
                $subject,
                $chapterRaw,
                $lessonCtx['topic_id'] ?? null,
                $lessonCtx['sub_topic_id'] ?? null
            );
            if ($disagreementLine !== null) {
                $disclosureItems[] = [
                    'tone' => 'attention',
                    'text' => $disagreementLine,
                ];
            }
        }

        // 2. Stored prerequisite relationship, linked concept/practice lesson, or stored recommendation reason
        $storedPrereq = trim((string) ($block['prerequisite_note'] ?? ''));
        $storedRecReason = trim((string) ($block['priority_reason'] ?? ($block['recommendation_reason'] ?? '')));

        if ($storedPrereq !== '') {
            $supportingSentence = $storedPrereq;
            $tag = 'Prerequisite';
        } elseif (!empty($lessonCtx['linked_practice_lesson_title'])) {
            $supportingSentence = 'Linked concept foundation for: ' . $lessonCtx['linked_practice_lesson_title'] . '.';
            $tag = 'Prerequisite';
        } elseif (!empty($lessonCtx['linked_concept_lesson_title'])) {
            $supportingSentence = 'Applies concepts from: ' . $lessonCtx['linked_concept_lesson_title'] . '.';
            $tag = $tag ?? 'Linked lesson';
        } elseif ($storedRecReason !== '') {
            $supportingSentence = $storedRecReason;
            $tag = $tag ?? 'Recommended';
        } elseif (!empty($block['mentor_feedback_id'])) {
            $supportingSentence = 'Suggested by your assigned mentor from your shared weekly review.';
            $tag = $tag ?? 'Mentor guidance';
        } elseif (($block['source'] ?? '') === 'review_queue' || !empty($block['review_item_uid'])) {
            $supportingSentence = 'Due in your spaced revision queue.';
            $tag = $tag ?? 'Spaced revision';
        } elseif (!empty($block['is_autopsy_task']) || !empty($block['autopsy_entry_uid'])) {
            $supportingSentence = 'Scheduled from a recorded Mock Autopsy gap.';
            $tag = $tag ?? 'Mock Autopsy';
        }

        // 3. Plain manual selection / ordering statement (only when explicitly manually selected/ordered)
        $isExplicitManual = !empty($block['manual_selection'])
            || !empty($block['manually_ordered'])
            || (($block['source'] ?? '') === 'manual')
            || (!empty($block['action_id']) && in_array((string) ($block['source'] ?? ''), ['external', 'planner'], true))
            || (strtoupper((string) ($block['raw_priority'] ?? '')) === 'HIGH' && in_array((string) ($block['source'] ?? ''), ['external', 'planner'], true));

        if ($headline === null && $supportingSentence === null && $disagreementLine === null && $isExplicitManual) {
            $tag = 'Your selection';
            if (strtoupper((string) ($block['raw_priority'] ?? '')) === 'HIGH') {
                $headline = 'Marked High priority in your today\'s plan.';
            } elseif ($todayIncompleteCount > 1) {
                $headline = 'Placed first in your today\'s plan in the order you set.';
            } else {
                $headline = 'Manually scheduled by you for today.';
            }
        }

        // Do not manufacture a Priority card from unsupported internal weightage alone.
        if ($headline === null && $supportingSentence === null && $disagreementLine === null) {
            return null;
        }

        if ($headline === null && $supportingSentence !== null) {
            $headline = $supportingSentence;
            $supportingSentence = null;
        }

        // If no linked lesson / prerequisite took the single supporting-sentence slot:
        if ($supportingSentence === null) {
            if ($disagreementLine !== null) {
                $supportingSentence = 'Recorded test evidence differs from your self-rating.';
            } elseif ($studentRating === 'B') {
                $supportingSentence = 'Concepts understood; focus on advanced problem application.';
            }
        }

        // 4. Honest Weightage Handling (Section 5):
        //    ChapterWeightageData v2025.1 is an internal planning model assumption (IS_VERIFIED_EXAM_FACT = false)
        //    with no cited archival exam-paper source or covered year range. Keep unsupported numeric weightage
        //    strictly out of the visible Home summary and label it explicitly as a planning assumption in disclosure.
        if ($chapterRaw !== '' && $subject !== '' && $subject !== 'General') {
            $weightageInfo = $this->lookupChapterWeightage($examNorm, $rawClass, $subject, $chapterRaw);
            if (!empty($weightageInfo['weightage_available'])) {
                $wLabel = (string) $weightageInfo['weightage_label'];
                $matchedChapter = (string) $weightageInfo['matched_chapter'];
                $datasetVersion = (string) ($weightageInfo['dataset_version'] ?? ChapterWeightageData::DATASET_VERSION);
                $planningAssumptionText = sprintf(
                    'Planning model assumption: ~%s weightage heuristic for %s (%s internal syllabus model %s). Used for planning order only — not measured historical exam weightage; no archival exam source or covered year range is cited.',
                    $wLabel,
                    $matchedChapter,
                    $examNorm,
                    $datasetVersion
                );

                $weightageDisclosure = [
                    'summary_label'          => ($disagreementLine !== null)
                        ? 'Evidence & planning model details'
                        : 'Source & planning model details',
                    'exam'                   => $examNorm,
                    'matched_chapter'        => $matchedChapter,
                    'weightage_label'        => $wLabel,
                    'dataset_version'        => $datasetVersion,
                    'is_planning_assumption' => true,
                    'is_historical_fact'     => false,
                    'historical_source'      => null,
                    'covered_years'          => null,
                    'citation'               => $planningAssumptionText,
                ];
                $disclosureItems[] = [
                    'tone' => 'neutral',
                    'text' => $planningAssumptionText,
                ];
            }
        }

        $supportingLines = $supportingSentence !== null ? [$supportingSentence] : [];
        $hasAttention = ($disagreementLine !== null);
        $disclosure = !empty($disclosureItems) ? [
            'summary_label' => $hasAttention
                ? 'Evidence & source details · Test score differs'
                : 'Source & planning model details',
            'has_attention' => $hasAttention,
            'items'         => $disclosureItems,
        ] : null;

        return [
            'heading'              => 'Why this comes first',
            'tag'                  => $tag,
            'headline'             => $headline,
            'student_rating'       => $studentRating,
            'supporting_lines'     => $supportingLines,
            'disagreement_notice'  => $disagreementLine,
            'weightage_disclosure' => $weightageDisclosure,
            'disclosure'           => $disclosure,
        ];
    }

    /**
     * Build State B (First visit) card using exact Section 6 specification copy.
     *
     * @return array<string, mixed>
     */
    protected function buildFirstVisitCard(): array
    {
        return [
            'state'          => self::STATE_B_FIRST_VISIT,
            'heading'        => 'Set your starting point.',
            'copy'           => 'Start with one subject. Rate a chapter at a time—you do not need to assess the whole syllabus now.',
            'steps'          => [
                ['number' => 1, 'label' => 'Rate your topics.', 'status_label' => null, 'state' => 'pending'],
                ['number' => 2, 'label' => 'Set weekly availability.', 'status_label' => null, 'state' => 'pending'],
                ['number' => 3, 'label' => 'Review your suggested plan.', 'status_label' => null, 'state' => 'pending'],
            ],
            'primary_action' => [
                'label' => 'Choose your first subject',
                'url'   => site_url('/dashboard/refocus/rank-snapshot'),
            ],
            'secondary_action' => null,
            'secondary_copy'   => 'Save and return whenever you need.',
        ];
    }

    /**
     * Build State C (Setup in progress) card showing actual saved counts, separate partially rated chapters,
     * independent availability & plan setup status, and resuming the relevant unfinished step (Section 6).
     *
     * @param array<string, mixed> $assessment
     * @param array<string, mixed> $availability
     * @return array<string, mixed>
     */
    protected function buildSetupInProgressCard(
        array $assessment,
        array $availability,
        string $planSetupStatus
    ): array {
        $focusSubj = (string) ($assessment['focus_subject'] ?? 'Physics');
        $subjData = $assessment['subjects'][$focusSubj] ?? [
            'subject'                  => $focusSubj,
            'total_chapters'           => 0,
            'fully_rated_chapters'     => 0,
            'partially_rated_chapters' => 0,
            'unrated_chapters'         => 0,
            'explicit_na_chapters'     => 0,
        ];

        $fullyRated = (int) $subjData['fully_rated_chapters'];
        $partiallyRated = (int) $subjData['partially_rated_chapters'];
        $totalSubjChaps = (int) $subjData['total_chapters'];
        $barPct = $totalSubjChaps > 0 ? min(100, round(($fullyRated / $totalSubjChaps) * 100, 1)) : 0.0;

        $topicStep = (string) $assessment['topic_step_status'];
        $topicBadge = match ($topicStep) {
            'completed'   => 'Completed',
            'in_progress' => 'In progress',
            default       => 'Not started',
        };
        $topicState = match ($topicStep) {
            'completed'   => 'done',
            'in_progress' => 'active',
            default       => 'pending',
        };

        $availSet = !empty($availability['is_set']);
        $availBadge = $availSet
            ? ($this->formatHoursCompact((float) $availability['weekly_hours']) . ' / wk')
            : 'Not set';
        $availState = $availSet ? 'done' : ($topicStep !== 'not_started' ? 'active' : 'pending');

        $planBadge = match ($planSetupStatus) {
            'created' => 'Created',
            'draft'   => 'Draft saved',
            default   => 'Not created',
        };
        $planState = ($planSetupStatus === 'created') ? 'done' : ($planSetupStatus === 'draft' ? 'active' : 'pending');

        $rankSnapshotUrl = site_url('/dashboard/refocus/rank-snapshot');
        $setAvailUrl = site_url('/dashboard/refocus/weekly-planner?open_availability=1');
        $reviewPlanUrl = site_url('/dashboard/refocus/blueprint');

        // Primary action resumes the relevant unfinished step
        if ($topicStep === 'not_started') {
            $primaryAction = [
                'label' => 'Choose your first subject',
                'url'   => $rankSnapshotUrl,
            ];
            $secondaryAction = !$availSet ? [
                'label' => 'Set weekly availability',
                'url'   => $setAvailUrl,
            ] : [
                'label' => 'Review your suggested plan',
                'url'   => $reviewPlanUrl,
            ];
        } elseif ($topicStep === 'in_progress' && !$availSet) {
            $primaryAction = [
                'label' => 'Continue ' . $focusSubj . ' ratings',
                'url'   => $rankSnapshotUrl,
            ];
            $secondaryAction = [
                'label' => 'Set weekly availability',
                'url'   => $setAvailUrl,
            ];
        } elseif (!$availSet) {
            $primaryAction = [
                'label' => 'Set weekly availability',
                'url'   => $setAvailUrl,
            ];
            $secondaryAction = [
                'label' => 'Review topic ratings',
                'url'   => $rankSnapshotUrl,
            ];
        } else {
            // Availability is set and ratings are started/completed -> resume Step 3 (Review suggested plan)
            $primaryAction = [
                'label' => 'Review your suggested plan',
                'url'   => $reviewPlanUrl,
            ];
            $secondaryAction = ($topicStep === 'in_progress') ? [
                'label' => 'Continue ' . $focusSubj . ' ratings',
                'url'   => $rankSnapshotUrl,
            ] : [
                'label' => 'Open weekly planner',
                'url'   => site_url('/dashboard/refocus/weekly-planner'),
            ];
        }

        $subjectBreakdowns = [];
        foreach ($assessment['subjects'] as $sName => $sInfo) {
            $subjectBreakdowns[] = [
                'subject'                       => $sName,
                'subject_key'                   => $this->resolveSubjectAccentKey((string) $sName),
                'fully_rated_chapters'          => (int) $sInfo['fully_rated_chapters'],
                'subtopic_fully_rated_chapters' => (int) ($sInfo['subtopic_fully_rated_chapters'] ?? 0),
                'legacy_chapter_rated_chapters' => (int) ($sInfo['legacy_chapter_rated_chapters'] ?? 0),
                'rated_subtopics_count'         => (int) ($sInfo['rated_subtopics_count'] ?? 0),
                'partially_rated_chapters'      => (int) $sInfo['partially_rated_chapters'],
                'total_chapters'                => (int) $sInfo['total_chapters'],
                'unrated_chapters'              => (int) $sInfo['unrated_chapters'],
            ];
        }

        $totalRatedSubtopics = (int) ($assessment['rated_subtopics_count'] ?? 0);
        $totalLegacyChapRated = (int) ($assessment['legacy_chapter_rated_chapters'] ?? 0);
        $totalSubtopicChapRated = (int) ($assessment['subtopic_fully_rated_chapters'] ?? 0);
        $totalExplicitNa = (int) $assessment['total_explicit_na_ratings'];
        $granularity = (string) ($assessment['assessment_granularity'] ?? 'none');

        $isLegacyOnlyFocus = ($granularity === 'chapter_legacy' && $fullyRated > 0);
        $focusSubjectLabel = $isLegacyOnlyFocus
            ? ($focusSubj . ' chapters rated (chapter-level)')
            : ($focusSubj . ' chapters fully rated');

        $coverageSummaryText = $isLegacyOnlyFocus
            ? sprintf('%d of %d chapters rated (chapter-level)', $fullyRated, $totalSubjChaps)
            : sprintf('%d of %d chapters fully rated', $fullyRated, $totalSubjChaps);

        $partialSummaryText = $partiallyRated > 0
            ? sprintf('%d %s partially rated', $partiallyRated, $partiallyRated === 1 ? 'chapter' : 'chapters')
            : null;

        $legacyChapterNote = null;
        if ($granularity === 'chapter_legacy' && $totalLegacyChapRated > 0) {
            $legacyChapterNote = sprintf(
                'Saved at chapter level (%d %s rated; 0 subtopics rated).',
                $totalLegacyChapRated,
                $totalLegacyChapRated === 1 ? 'chapter' : 'chapters'
            );
        }

        $ratingRules = [
            'Coverage tracks rated topics, never mastery. Unrated chapters and subtopics remain unassessed.',
            'A chapter counts as fully rated when every required subtopic has an explicit rating (A, B, C, or N/A). Chapters with some unrated subtopics appear separately as partially rated.',
            sprintf(
                'N/A means not taught or started yet—it counts toward rating coverage, never as learned or mastered.%s',
                $totalExplicitNa > 0
                    ? sprintf(' (%d explicit N/A %s saved.)', $totalExplicitNa, $totalExplicitNa === 1 ? 'rating' : 'ratings')
                    : ''
            ),
        ];
        if ($totalLegacyChapRated > 0) {
            if ($granularity === 'chapter_legacy') {
                $ratingRules[] = sprintf(
                    'Saved at chapter level (%d %s rated; 0 subtopics rated). Subtopic ratings will refine this coverage as you assess individual subtopics.',
                    $totalLegacyChapRated,
                    $totalLegacyChapRated === 1 ? 'chapter' : 'chapters'
                );
            } else {
                $ratingRules[] = sprintf(
                    'Includes %d legacy chapter-level %s alongside %d subtopic-rated %s (%d subtopics rated).',
                    $totalLegacyChapRated,
                    $totalLegacyChapRated === 1 ? 'chapter' : 'chapters',
                    $totalSubtopicChapRated,
                    $totalSubtopicChapRated === 1 ? 'chapter' : 'chapters',
                    $totalRatedSubtopics
                );
            }
        }

        return [
            'state'                         => self::STATE_C_SETUP_IN_PROGRESS,
            'heading'                       => 'Continue your starting point',
            'saved_badge'                   => 'Saved to your workspace.',
            'assessment_granularity'        => $granularity,
            'focus_subject'                 => $focusSubj,
            'focus_subject_key'             => $this->resolveSubjectAccentKey($focusSubj),
            'focus_subject_label'           => $focusSubjectLabel,
            'coverage_summary_text'         => $coverageSummaryText,
            'partial_summary_text'          => $partialSummaryText,
            'focus_fully_rated'             => $fullyRated,
            'focus_partially_rated'         => $partiallyRated,
            'focus_total_chapters'          => $totalSubjChaps,
            'focus_progress_pct'            => $barPct,
            'total_fully_rated_chapters'    => (int) $assessment['total_fully_rated_chapters'],
            'subtopic_fully_rated_chapters' => $totalSubtopicChapRated,
            'legacy_chapter_rated_chapters' => $totalLegacyChapRated,
            'rated_subtopics_count'         => $totalRatedSubtopics,
            'legacy_chapter_note'           => $legacyChapterNote,
            'total_partially_rated'         => (int) $assessment['total_partially_rated_chapters'],
            'total_explicit_na_ratings'     => $totalExplicitNa,
            'learned_familiar_a_chapters'   => (int) $assessment['learned_familiar_a_chapters'],
            'needs_work_bc_chapters'        => (int) $assessment['needs_work_bc_chapters'],
            'subject_breakdowns'            => $subjectBreakdowns,
            'steps'                         => [
                ['number' => 1, 'label' => 'Topic ratings', 'status_label' => $topicBadge, 'state' => $topicState],
                ['number' => 2, 'label' => 'Weekly availability', 'status_label' => $availBadge, 'state' => $availState],
                ['number' => 3, 'label' => 'Suggested plan', 'status_label' => $planBadge, 'state' => $planState],
            ],
            'primary_action'                => $primaryAction,
            'secondary_action'              => $secondaryAction,
            'helper_note'                   => 'Rate a chapter at a time. Continue whenever you\'re ready.',
            'rating_disclosure'             => [
                'summary_label' => 'How ratings are counted',
                'items'         => $ratingRules,
            ],
        ];
    }

    /**
     * Build State D (Plan exists, nothing scheduled today) card without manufacturing
     * a mission or auto-moving overdue tasks (Section 6).
     *
     * @return array<string, mixed>
     */
    protected function buildNoMissionTodayCard(int $overdueCount, int $weekScheduledCount): array
    {
        $note = $weekScheduledCount > 0
            ? sprintf('You have %d %s scheduled across other days this week.', $weekScheduledCount, $weekScheduledCount === 1 ? 'mission' : 'missions')
            : 'Use your weekly planner to schedule what fits realistically into today.';

        $overdueNotice = $overdueCount > 0
            ? sprintf('%d unfinished %s from earlier dates remain in your planner so you can reschedule or dismiss them deliberately.', $overdueCount, $overdueCount === 1 ? 'task' : 'tasks')
            : null;

        return [
            'state'            => self::STATE_D_NO_MISSION_TODAY,
            'eyebrow'          => 'TODAY\'S SCHEDULE',
            'heading'          => 'No missions scheduled for today.',
            'copy'             => $note,
            'overdue_notice'   => $overdueNotice,
            'overdue_count'    => $overdueCount,
            'primary_action'   => [
                'label' => 'Open weekly planner',
                'url'   => site_url('/dashboard/refocus/weekly-planner'),
            ],
            'secondary_action' => [
                'label' => 'Schedule a mission for today',
                'url'   => site_url('/dashboard#plan'),
            ],
        ];
    }

    /**
     * Build State E (Today's missions completed) card acknowledging self-reported completion
     * without automatically adding more work (Section 6).
     *
     * @return array<string, mixed>
     */
    protected function buildTodayCompletedCard(
        int $completedCount,
        int $todayPlannedMinutes,
        int $dueRevisionCount
    ): array {
        $summary = sprintf(
            'You marked all %d scheduled %s complete for today%s.',
            $completedCount,
            $completedCount === 1 ? 'mission' : 'missions',
            $todayPlannedMinutes > 0 ? (' (' . $todayPlannedMinutes . ' min planned)') : ''
        );

        $primaryAction = $dueRevisionCount > 0
            ? [
                'label' => sprintf('Open revision queue (%d due)', $dueRevisionCount),
                'url'   => site_url('/dashboard#revision'),
            ]
            : [
                'label' => 'Open weekly review',
                'url'   => site_url('/dashboard/refocus/weekly-review'),
            ];

        $secondaryAction = [
            'label' => 'Review weekly planner',
            'url'   => site_url('/dashboard/refocus/weekly-planner'),
        ];

        return [
            'state'              => self::STATE_E_TODAY_COMPLETED,
            'eyebrow'            => 'TODAY\'S SCHEDULE · COMPLETE',
            'heading'            => 'Today\'s planned missions are complete.',
            'copy'               => $summary . ' No extra tasks have been added automatically.',
            'self_reported_note' => 'Recorded from your self-reported mission completions.',
            'due_revision_count' => $dueRevisionCount,
            'primary_action'     => $primaryAction,
            'secondary_action'   => $secondaryAction,
        ];
    }

    /**
     * Build Weekly Summary ("Your week at a glance" / "Time allocated", Section 9).
     *
     * @param array<string, mixed> $availability
     * @param array<string, mixed> $plannerEval
     * @return array<string, mixed>
     */
    protected function buildWeeklySummary(
        string $homeState,
        bool $hasPlan,
        array $availability,
        array $plannerEval,
        string $mondayStr,
        string $sundayStr
    ): array {
        $weekPlannedMins = (int) $plannerEval['week_planned_minutes'];
        $weekScheduledCount = (int) $plannerEval['week_scheduled_count'];
        $weekMissingDurCount = (int) $plannerEval['week_missing_duration_count'];
        $todayCount = (int) $plannerEval['today_total_count'];
        $todayMins = (int) $plannerEval['today_planned_minutes'];
        $todayMissingDurCount = (int) $plannerEval['today_missing_duration_count'];

        $plannerUrl = site_url('/dashboard/refocus/weekly-planner');
        $setAvailUrl = site_url('/dashboard/refocus/weekly-planner?open_availability=1');
        $weekRangeLabel = date('j M', strtotime($mondayStr)) . ' – ' . date('j M', strtotime($sundayStr));

        if (!$hasPlan && $weekScheduledCount === 0 && empty($availability['is_set'])) {
            return [
                'mode'                       => 'no_plan',
                'heading'                    => 'Your week at a glance',
                'bar_label'                  => 'Time allocated',
                'status_headline'            => 'No plan yet.',
                'status_subcopy'             => ($homeState === self::STATE_B_FIRST_VISIT)
                    ? 'Your schedule will appear after you set your starting point.'
                    : 'Your schedule appears after you review your plan.',
                'week_range_label'           => $weekRangeLabel,
                'planned_minutes'            => 0,
                'available_minutes'          => null,
                'is_overloaded'              => false,
                'excess_minutes'             => 0,
                'missing_duration_tasks'     => 0,
                'today_missions_count'       => 0,
                'today_planned_minutes'      => 0,
                'today_missing_durations'    => 0,
                'today_line'                 => null,
                'primary_link'               => ($homeState === self::STATE_B_FIRST_VISIT) ? null : [
                    'label' => 'Open weekly planner',
                    'url'   => $plannerUrl,
                ],
                'availability_action'        => null,
            ];
        }

        $plannedLabel = $this->formatDurationHoursMinutes($weekPlannedMins) . ' planned';
        $todayLine = sprintf(
            'Today: %d %s · %d min%s',
            $todayCount,
            $todayCount === 1 ? 'mission' : 'missions',
            $todayMins,
            $todayMissingDurCount > 0 ? sprintf(' (+%d untimed)', $todayMissingDurCount) : ''
        );

        $missingDurationNote = $weekMissingDurCount > 0
            ? sprintf(
                '%d scheduled %s no duration set and %s excluded from allocated minutes.',
                $weekMissingDurCount,
                $weekMissingDurCount === 1 ? 'task has' : 'tasks have',
                $weekMissingDurCount === 1 ? 'is' : 'are'
            )
            : null;

        // Case 1: Availability not set
        if (empty($availability['is_set'])) {
            return [
                'mode'                       => 'availability_not_set',
                'heading'                    => 'Your week at a glance',
                'bar_label'                  => 'Time allocated',
                'week_range_label'           => $weekRangeLabel,
                'planned_minutes'            => $weekPlannedMins,
                'planned_label'              => $plannedLabel,
                'available_minutes'          => null,
                'available_label'            => 'availability not set',
                'allocation_pct'             => null,
                'within_capacity_bar_pct'    => 0.0,
                'overflow_bar_pct'           => 0.0,
                'is_overloaded'              => false,
                'excess_minutes'             => 0,
                'status_subcopy'             => 'Set your weekly availability so REFOCUS can check whether this plan fits your week.',
                'missing_duration_tasks'     => $weekMissingDurCount,
                'missing_duration_note'      => $missingDurationNote,
                'today_missions_count'       => $todayCount,
                'today_planned_minutes'      => $todayMins,
                'today_missing_durations'    => $todayMissingDurCount,
                'today_line'                 => $todayLine,
                'primary_link'               => [
                    'label' => 'Open weekly planner',
                    'url'   => $plannerUrl,
                ],
                'availability_action'        => [
                    'label' => 'Set weekly availability',
                    'url'   => $setAvailUrl,
                ],
            ];
        }

        $availMins = (int) $availability['available_minutes'];
        $availLabel = $this->formatDurationHoursMinutes($availMins) . ' available';

        // Case 2: Zero available time
        if ($availMins <= 0) {
            $isOverloaded = ($weekPlannedMins > 0);
            $subcopy = $isOverloaded
                ? sprintf(
                    'Overloaded by %s — your weekly availability is currently set to 0h.',
                    $this->formatDurationHoursMinutes($weekPlannedMins)
                )
                : 'Your weekly availability is set to 0h for this week.';

            return [
                'mode'                       => $isOverloaded ? 'overloaded' : 'zero_availability',
                'heading'                    => 'Your week at a glance',
                'bar_label'                  => 'Time allocated',
                'week_range_label'           => $weekRangeLabel,
                'planned_minutes'            => $weekPlannedMins,
                'planned_label'              => $plannedLabel,
                'available_minutes'          => 0,
                'available_label'            => '0h available',
                'allocation_pct'             => $isOverloaded ? 100.0 : 0.0,
                'within_capacity_bar_pct'    => 0.0,
                'overflow_bar_pct'           => $isOverloaded ? 100.0 : 0.0,
                'is_overloaded'              => $isOverloaded,
                'excess_minutes'             => $weekPlannedMins,
                'excess_label'               => $isOverloaded ? ('+' . $this->formatDurationHoursMinutes($weekPlannedMins) . ' over 0h availability') : null,
                'status_subcopy'             => $subcopy,
                'missing_duration_tasks'     => $weekMissingDurCount,
                'missing_duration_note'      => $missingDurationNote,
                'today_missions_count'       => $todayCount,
                'today_planned_minutes'      => $todayMins,
                'today_missing_durations'    => $todayMissingDurCount,
                'today_line'                 => $todayLine,
                'primary_link'               => [
                    'label' => 'Open weekly planner',
                    'url'   => $plannerUrl,
                ],
                'availability_action'        => [
                    'label' => 'Update availability',
                    'url'   => $setAvailUrl,
                ],
            ];
        }

        // Case 3: Overloaded week (show excess clearly rather than silently capping at 100%)
        if ($weekPlannedMins > $availMins) {
            $excessMins = $weekPlannedMins - $availMins;
            $rawPct = round(($weekPlannedMins / $availMins) * 100, 1);
            // Proportional split bar: base capacity vs excess segment so the excess is visually distinct
            $withinShare = round(($availMins / $weekPlannedMins) * 100, 1);
            $overflowShare = max(8.0, round(100.0 - $withinShare, 1));
            $withinShare = round(100.0 - $overflowShare, 1);

            $excessFormatted = $this->formatDurationHoursMinutes($excessMins);
            return [
                'mode'                       => 'overloaded',
                'heading'                    => 'Your week at a glance',
                'bar_label'                  => 'Time allocated',
                'week_range_label'           => $weekRangeLabel,
                'planned_minutes'            => $weekPlannedMins,
                'planned_label'              => $plannedLabel,
                'available_minutes'          => $availMins,
                'available_label'            => $availLabel,
                'allocation_pct'             => $rawPct,
                'within_capacity_bar_pct'    => $withinShare,
                'overflow_bar_pct'           => $overflowShare,
                'is_overloaded'              => true,
                'excess_minutes'             => $excessMins,
                'excess_label'               => '+' . $excessFormatted . ' over weekly availability (' . round($rawPct) . '%)',
                'status_subcopy'             => sprintf(
                    'Overallocated by %s beyond your %s. Consider rescheduling or shortening blocks.',
                    $excessFormatted,
                    $availLabel
                ),
                'missing_duration_tasks'     => $weekMissingDurCount,
                'missing_duration_note'      => $missingDurationNote,
                'today_missions_count'       => $todayCount,
                'today_planned_minutes'      => $todayMins,
                'today_missing_durations'    => $todayMissingDurCount,
                'today_line'                 => $todayLine,
                'primary_link'               => [
                    'label' => 'Open weekly planner',
                    'url'   => $plannerUrl,
                ],
                'availability_action'        => null,
            ];
        }

        // Case 4: Within weekly availability
        $remainingMins = max(0, $availMins - $weekPlannedMins);
        $fillPct = round(($weekPlannedMins / $availMins) * 100, 1);
        $subcopy = $remainingMins > 0
            ? ($this->formatDurationHoursMinutes($remainingMins) . ' available for catch-up and rest')
            : 'Full weekly study availability allocated.';

        return [
            'mode'                       => 'normal',
            'heading'                    => 'Your week at a glance',
            'bar_label'                  => 'Time allocated',
            'week_range_label'           => $weekRangeLabel,
            'planned_minutes'            => $weekPlannedMins,
            'planned_label'              => $plannedLabel,
            'available_minutes'          => $availMins,
            'available_label'            => $availLabel,
            'allocation_pct'             => $fillPct,
            'within_capacity_bar_pct'    => $fillPct,
            'overflow_bar_pct'           => 0.0,
            'is_overloaded'              => false,
            'excess_minutes'             => 0,
            'excess_label'               => null,
            'status_subcopy'             => $subcopy,
            'missing_duration_tasks'     => $weekMissingDurCount,
            'missing_duration_note'      => $missingDurationNote,
            'today_missions_count'       => $todayCount,
            'today_planned_minutes'      => $todayMins,
            'today_missing_durations'    => $todayMissingDurCount,
            'today_line'                 => $todayLine,
            'primary_link'               => [
                'label' => 'Open weekly planner',
                'url'   => $plannerUrl,
            ],
            'availability_action'        => null,
        ];
    }

    /**
     * Build Guidance card (Section 10):
     * - Either ONE authorised mentor feedback item (strictly respecting mentor assignment and parent privacy)
     * - Or ONE relevant published REFOCUS strategy session
     * - Never invents a mentor quote, session title, or lesson duration.
     *
     * @param array<string, mixed>|null $assignedMentor
     * @param array<string, mixed>      $rawPlannerData
     * @param array<string, mixed>      $sourceStatus
     * @return array<string, mixed>
     */
    protected function buildGuidanceCard(
        int $studentId,
        string $activeWeekKey,
        ?array $assignedMentor,
        array $rawPlannerData,
        bool $isParentViewer,
        array &$sourceStatus
    ): array {
        if (($sourceStatus['guidance']['status'] ?? 'available') !== 'available') {
            return [
                'kind'               => 'unavailable',
                'eyebrow'            => 'STRATEGY GUIDANCE',
                'title'              => 'Guidance temporarily unavailable',
                'meta_line'          => null,
                'description'        => 'Strategy sessions and mentor feedback could not be loaded right now.',
                'has_media'          => false,
                'has_playable_media' => false,
                'action'             => null,
            ];
        }

        try {
            // 1. Authorised Mentor Feedback (strictly excluded for parent viewers)
            if (!$isParentViewer && $assignedMentor !== null) {
                $latestFeedback = $this->findLatestAuthorisedMentorFeedback(
                    $studentId,
                    (int) $assignedMentor['mentor_id']
                );
                if ($latestFeedback !== null) {
                    $suggestedTitle = trim((string) ($latestFeedback['suggested_action']['title'] ?? ''));
                    $feedbackText = trim((string) ($latestFeedback['feedback_text'] ?? ''));
                    $excerpt = mb_strlen($feedbackText) > 160
                        ? (mb_substr($feedbackText, 0, 157) . '...')
                        : $feedbackText;

                    return [
                        'kind'               => 'mentor_feedback',
                        'content_type'       => 'mentor_feedback',
                        'eyebrow'            => 'MENTOR GUIDANCE',
                        'title'              => $suggestedTitle !== '' ? $suggestedTitle : 'Mentor review feedback',
                        'meta_line'          => sprintf(
                            'From %s · %s',
                            (string) $assignedMentor['mentor_name'],
                            (string) $latestFeedback['week_key']
                        ),
                        'description'        => $excerpt,
                        'thumbnail_url'      => null,
                        'has_media'          => false,
                        'has_playable_media' => false,
                        'action'             => [
                            'label' => 'Read mentor feedback',
                            'url'   => site_url('/dashboard/refocus/weekly-review'),
                        ],
                    ];
                }
            }

            // 2. Published REFOCUS Strategy Session (LiveSessionService / wp_cnm_live_sessions or published non-fixture REFOCUS lesson)
            if (!$isParentViewer) {
                $strategySession = $this->findPublishedRefocusStrategySession($studentId);
                if ($strategySession !== null) {
                    return $strategySession;
                }
            }
        } catch (Throwable $e) {
            error_log('[RefocusHomeService] Strategy guidance query failure for student ' . $studentId . ': ' . $e->getMessage());
            $sourceStatus['guidance'] = [
                'status'     => 'unavailable',
                'error'      => 'Guidance source unavailable.',
                'error_code' => 'guidance_unavailable',
            ];
            return [
                'kind'               => 'unavailable',
                'eyebrow'            => 'STRATEGY GUIDANCE',
                'title'              => 'Guidance temporarily unavailable',
                'meta_line'          => null,
                'description'        => 'Strategy sessions and mentor feedback could not be loaded right now.',
                'has_media'          => false,
                'has_playable_media' => false,
                'action'             => null,
            ];
        }

        // 3. Honest neutral guidance fallback (no fabricated lesson title, mentor quote, or fake duration;
        //    never presents a meeting listing as a recorded strategy-lesson catalogue)
        if (!$isParentViewer && $assignedMentor !== null) {
            return [
                'kind'               => 'mentor_available',
                'content_type'       => 'mentor_prompt',
                'eyebrow'            => 'GUIDANCE',
                'title'              => 'Share your weekly review with ' . (string) $assignedMentor['mentor_name'],
                'meta_line'          => 'Connected mentor guidance',
                'duration_minutes'   => null,
                'description'        => 'When you share a weekly review, your mentor\'s feedback and suggested next action appear here.',
                'thumbnail_url'      => null,
                'has_media'          => false,
                'has_playable_media' => false,
                'action'             => [
                    'label' => 'Open weekly review',
                    'url'   => site_url('/dashboard/refocus/weekly-review'),
                ],
            ];
        }

        return [
            'kind'               => 'strategy_unavailable',
            'content_type'       => 'unavailable',
            'eyebrow'            => 'STRATEGY GUIDANCE',
            'title'              => 'Strategy guidance isn\'t available yet.',
            'meta_line'          => null,
            'duration_minutes'   => null,
            'description'        => 'No published REFOCUS lessons or upcoming live sessions are available.',
            'thumbnail_url'      => null,
            'has_media'          => false,
            'has_playable_media' => false,
            'action'             => null,
        ];
    }

    /**
     * Build Momentum strip reusing the exact `StudyActivityService` meaningful-study-day
     * streak policy read-only + existing Win Vault records read-only (Section 10).
     *
     * Never writes to `wp_cnm_streaks` or `wp_cnm_win_vault` on page load.
     *
     * @param array<string, mixed> $sourceStatus
     * @return array<string, mixed>
     */
    protected function buildMomentumStrip(int $studentId, string $todayStr, array &$sourceStatus): array
    {
        if (($sourceStatus['momentum']['status'] ?? 'available') !== 'available') {
            return [
                'status'       => 'unavailable',
                'has_evidence' => false,
                'empty_copy'   => 'Consistency and win history are temporarily unavailable.',
                'streak_days'  => null,
                'streak_label' => null,
                'recent_win'   => null,
                'wins_link'    => null,
            ];
        }

        try {
            $streakInfo = $this->computeReadOnlyStreak($studentId, $todayStr);
            $recentWin = $this->fetchLatestWinReadOnly($studentId);
        } catch (Throwable $e) {
            error_log('[RefocusHomeService] Momentum and streak query failure for student ' . $studentId . ': ' . $e->getMessage());
            $sourceStatus['momentum'] = [
                'status'     => 'unavailable',
                'error'      => 'Momentum records unavailable.',
                'error_code' => 'momentum_unavailable',
            ];
            return [
                'status'       => 'unavailable',
                'has_evidence' => false,
                'empty_copy'   => 'Consistency and win history are temporarily unavailable.',
                'streak_days'  => null,
                'streak_label' => null,
                'recent_win'   => null,
                'wins_link'    => null,
            ];
        }

        $currentStreak = (int) $streakInfo['current_streak'];
        $totalMeaningfulDays = (int) $streakInfo['total_meaningful_days'];
        $hasEvidence = ($currentStreak > 0) || ($totalMeaningfulDays > 0) || ($recentWin !== null);

        $streakLabel = null;
        if ($currentStreak > 0) {
            $streakLabel = sprintf(
                '%d meaningful study %s in a row',
                $currentStreak,
                $currentStreak === 1 ? 'day' : 'days'
            );
        } elseif ($totalMeaningfulDays > 0) {
            $streakLabel = sprintf(
                '%d meaningful study %s recorded',
                $totalMeaningfulDays,
                $totalMeaningfulDays === 1 ? 'day' : 'days'
            );
        }

        return [
            'status'                => 'ok',
            'has_evidence'          => $hasEvidence,
            'streak_days'           => $currentStreak,
            'total_meaningful_days' => $totalMeaningfulDays,
            'streak_label'          => $streakLabel,
            'recent_win'            => $recentWin,
            'empty_copy'            => $hasEvidence ? null : 'Your wins and consistency will appear as you begin.',
            'wins_link'             => $hasEvidence ? [
                'label' => 'View wins',
                'url'   => site_url('/dashboard/refocus/progress-wins?tab=win-vault'),
            ] : null,
        ];
    }

    /**
     * Compute streak strictly read-only using the exact `MissionService::getStreakSummary()`
     * consecutive meaningful-study-day formula without mutating `wp_cnm_streaks`.
     *
     * @return array{current_streak:int,total_meaningful_days:int,is_frozen:bool,last_active_date:?string}
     */
    protected function computeReadOnlyStreak(int $studentId, string $todayStr): array
    {
        $streaksTable = $this->wpdb->prefix . 'cnm_streaks';
        $isFrozen = false;
        if ($this->tableExists($streaksTable)) {
            $this->wpdb->last_error = '';
            $frozenVal = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT is_frozen FROM {$streaksTable} WHERE student_id = %d LIMIT 1",
                $studentId
            ));
            if (!empty($this->wpdb->last_error)) {
                throw new \RuntimeException('Database error reading streak status: ' . $this->wpdb->last_error);
            }
            $isFrozen = !empty($frozenVal);
        }

        $this->wpdb->last_error = '';
        $dates = $this->studyActivityService->getMeaningfulStudyDays($studentId);
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error computing meaningful study days: ' . $this->wpdb->last_error);
        }
        $dates = array_values(array_unique(array_filter($dates, static fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d))));
        usort($dates, static fn(string $a, string $b): int => strcmp($b, $a));

        $currentStreak = 0;
        $lastActiveDate = $dates[0] ?? null;
        if ($lastActiveDate !== null) {
            $yesterdayStr = (new DateTimeImmutable($todayStr, $this->timezone))->modify('-1 day')->format('Y-m-d');
            if ($lastActiveDate === $todayStr || $lastActiveDate === $yesterdayStr || $isFrozen) {
                $currentStreak = 1;
                $count = count($dates);
                for ($i = 0; $i < $count - 1; $i++) {
                    $d1 = new DateTimeImmutable($dates[$i], $this->timezone);
                    $d2 = new DateTimeImmutable($dates[$i + 1], $this->timezone);
                    $diff = (int) $d1->diff($d2)->days;
                    if ($diff === 1) {
                        $currentStreak++;
                    } elseif ($diff === 0) {
                        continue;
                    } else {
                        break;
                    }
                }
            }
        }

        return [
            'current_streak'        => $currentStreak,
            'total_meaningful_days' => count($dates),
            'is_frozen'             => $isFrozen,
            'last_active_date'      => $lastActiveDate,
        ];
    }

    /**
     * Read latest existing Win Vault record strictly read-only (never calls `reconcileHistoricalWinVault`
     * or `recordWinEvent`), tagging self-reported vs assessed vs recorded-session provenance.
     *
     * @return array<string, mixed>|null
     */
    protected function fetchLatestWinReadOnly(int $studentId): ?array
    {
        $table = $this->wpdb->prefix . 'cnm_win_vault';
        if ($this->tableExists($table)) {
            $this->wpdb->last_error = '';
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT win_id, source_tool, source_event, win_type, title, description, category, metric_value, created_at
                 FROM {$table}
                 WHERE student_id = %d
                 ORDER BY created_at DESC, win_id DESC
                 LIMIT 1",
                $studentId
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                throw new \RuntimeException('Database error reading latest win: ' . $this->wpdb->last_error);
            }

            if (is_array($row) && !empty($row['title'])) {
                $classification = $this->classifyWinEvidence((string) ($row['source_tool'] ?? ''), (string) ($row['win_type'] ?? ''));
                return [
                    'win_id'         => (int) $row['win_id'],
                    'title'          => (string) $row['title'],
                    'source_tool'    => (string) ($row['source_tool'] ?? ''),
                    'evidence_kind'  => $classification['kind'],
                    'evidence_label' => $classification['label'],
                    'created_at'     => (string) ($row['created_at'] ?? ''),
                ];
            }
        }

        // Also check read-only universal tool state `win_vault` if student logged manual wins there
        $this->wpdb->last_error = '';
        $toolState = $this->toolRepo->getCurrentState($studentId, 'win_vault', 'default');
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error reading win_vault tool state: ' . $this->wpdb->last_error);
        }
        if ($toolState !== null) {
            $decoded = $toolState->data_decoded ?? json_decode((string) ($toolState->data ?? ''), true);
            $entries = is_array($decoded['wins'] ?? null)
                ? $decoded['wins']
                : (is_array($decoded['entries'] ?? null) ? $decoded['entries'] : []);
            if (!empty($entries)) {
                $latest = reset($entries);
                if (is_array($latest) && !empty($latest['title'])) {
                    return [
                        'win_id'         => null,
                        'title'          => (string) $latest['title'],
                        'source_tool'    => 'win_vault',
                        'evidence_kind'  => 'self_reported',
                        'evidence_label' => 'Self-reported',
                        'created_at'     => (string) ($latest['created_at'] ?? ($toolState->updated_at ?? '')),
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Classify Win Vault provenance into Assessed vs Recorded session vs Self-reported.
     *
     * @return array{kind:string,label:string}
     */
    protected function classifyWinEvidence(string $sourceTool, string $winType): array
    {
        $tool = strtolower(trim($sourceTool));
        $type = strtolower(trim($winType));

        if (
            in_array($tool, ['mock_exam', 'mock_test', 'test_scores', 'practice_loop', 'practice_mastery', 'checkpoint', 'exam_readiness', 'reassessment'], true)
            || $type === 'accuracy'
            || str_contains($type, 'checkpoint')
            || str_contains($type, 'mastery')
        ) {
            return ['kind' => 'assessed', 'label' => 'Assessed'];
        }

        if ($tool === 'focus_block') {
            return ['kind' => 'recorded_session', 'label' => 'Recorded focus session'];
        }

        return ['kind' => 'self_reported', 'label' => 'Self-reported'];
    }

    /**
     * Find latest mentor feedback submitted by the student's currently assigned mentor.
     *
     * @return array<string, mixed>|null
     */
    protected function findLatestAuthorisedMentorFeedback(int $studentId, int $assignedMentorId): ?array
    {
        $feedbackTable = $this->mentorRepo->getFeedbackTable();
        if (!$this->tableExists($feedbackTable)) {
            return null;
        }

        $this->wpdb->last_error = '';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id FROM {$feedbackTable}
             WHERE student_id = %d AND mentor_id = %d
             ORDER BY created_at DESC, id DESC
             LIMIT 1",
            $studentId,
            $assignedMentorId
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error reading mentor feedback: ' . $this->wpdb->last_error);
        }

        if (!$row || empty($row['id'])) {
            return null;
        }

        return $this->mentorRepo->getFeedbackById((int) $row['id']);
    }

    /**
     * Inspect both taught REFOCUS strategy lessons (`wp_cnm_courses` / `wp_cnm_course_lessons` with
     * `product_code = 'refocus'`) and active/recorded REFOCUS live webinars (`wp_cnm_live_sessions`
     * with `program_slug = 'refocus'`) so navigation and guidance label and route them accurately
     * without conflating a meeting listing with a recorded strategy-lesson catalogue.
     *
     * @return array{
     *   taught_lessons_count:int,
     *   taught_course_id:?int,
     *   first_taught_lesson:?array<string,mixed>,
     *   live_sessions_count:int,
     *   first_live_session:?array<string,mixed>
     * }
     */
    protected function inspectRefocusStrategyDestinations(int $studentId): array
    {
        $result = [
            'taught_lessons_count' => 0,
            'taught_course_id'     => null,
            'first_taught_lesson'  => null,
            'live_sessions_count'  => 0,
            'first_live_session'   => null,
        ];

        if ($studentId <= 0 || !$this->hasProductEntitlement($studentId, 'refocus')) {
            return $result;
        }

        // 1. Taught REFOCUS strategy lessons in wp_cnm_courses / wp_cnm_course_lessons
        $coursesTable = $this->wpdb->prefix . 'cnm_courses';
        $lessonsTable = $this->wpdb->prefix . 'cnm_course_lessons';
        if ($this->tableExists($coursesTable) && $this->tableExists($lessonsTable)) {
            $isFixtureStudent = !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true));
            $allowedFixtureCourseId = $isFixtureStudent ? (int) get_user_meta($studentId, 'cnm_test_refocus_course_id', true) : 0;
            $fixtureClause = $allowedFixtureCourseId > 0
                ? $this->wpdb->prepare('AND (c.is_test_fixture = 0 OR c.id = %d)', $allowedFixtureCourseId)
                : 'AND c.is_test_fixture = 0';

            $this->wpdb->last_error = '';
            $taughtCount = (int) $this->wpdb->get_var(
                "SELECT COUNT(*)
                 FROM {$lessonsTable} l
                 INNER JOIN {$coursesTable} c ON c.id = l.course_id
                 WHERE c.product_code = 'refocus'
                   AND c.status = 'published'
                   AND l.status = 'published'
                   {$fixtureClause}"
            );
            if (!empty($this->wpdb->last_error)) {
                throw new \RuntimeException('Database error inspecting taught strategy lessons: ' . $this->wpdb->last_error);
            }

            if ($taughtCount > 0) {
                $this->wpdb->last_error = '';
                $lessonRow = $this->wpdb->get_row(
                    "SELECT l.id, l.course_id, l.title, l.description, l.duration_seconds, l.media_reference, c.title AS course_title
                     FROM {$lessonsTable} l
                     INNER JOIN {$coursesTable} c ON c.id = l.course_id
                     WHERE c.product_code = 'refocus'
                       AND c.status = 'published'
                       AND l.status = 'published'
                       {$fixtureClause}
                     ORDER BY c.sort_order ASC, l.sort_order ASC, l.id ASC
                     LIMIT 1",
                    ARRAY_A
                );
                if (!empty($this->wpdb->last_error)) {
                    throw new \RuntimeException('Database error reading first taught strategy lesson: ' . $this->wpdb->last_error);
                }
                if (is_array($lessonRow) && !empty($lessonRow['id'])) {
                    $result['taught_lessons_count'] = $taughtCount;
                    $result['taught_course_id'] = (int) $lessonRow['course_id'];
                    $result['first_taught_lesson'] = $lessonRow;
                }
            }
        }

        // 2. Scheduled / Live / Recorded REFOCUS live webinars in wp_cnm_live_sessions
        $sessionsTable = $this->wpdb->prefix . 'cnm_live_sessions';
        if ($this->tableExists($sessionsTable)) {
            $this->wpdb->last_error = '';
            $sessions = $this->liveSessionRepo->listSessions([
                'program_slug' => 'refocus',
                'status'       => ['live', 'scheduled', 'completed'],
            ]);
            if (!empty($this->wpdb->last_error)) {
                throw new \RuntimeException('Database error inspecting live sessions: ' . $this->wpdb->last_error);
            }

            $studentBatch = (string) (get_user_meta($studentId, 'cnm_batch_id', true) ?: '');
            $nowUtc = time();

            foreach ($sessions as $sess) {
                if (strtolower((string) ($sess['program_slug'] ?? '')) !== 'refocus') {
                    continue;
                }
                if (!empty($sess['batch_id']) && (string) $sess['batch_id'] !== $studentBatch) {
                    continue;
                }

                $status = strtolower((string) ($sess['status'] ?? 'scheduled'));
                $hasRecording = !empty($sess['recording_url']);
                $endTs = !empty($sess['end_time']) ? strtotime((string) $sess['end_time'] . ' UTC') : false;
                $isPastEnd = ($endTs !== false && $endTs <= $nowUtc);

                // Exclude ended/completed sessions that have no recording_url so stale unrecorded meetings never appear
                $isUsableLive = ($status === 'live') || ($status === 'scheduled' && !$isPastEnd);
                if (!$isUsableLive && !$hasRecording) {
                    continue;
                }

                $result['live_sessions_count']++;
                if ($result['first_live_session'] === null) {
                    $result['first_live_session'] = $sess;
                }
            }
        }

        return $result;
    }

    /**
     * Find one relevant published REFOCUS taught strategy lesson or scheduled/recorded live webinar
     * accessible to the student. Labels and routes taught lessons vs live webinars explicitly,
     * never leaks raw meeting links/passcodes, and never fabricates lessons or durations.
     *
     * @return array<string, mixed>|null
     */
    protected function findPublishedRefocusStrategySession(int $studentId): ?array
    {
        $dest = $this->inspectRefocusStrategyDestinations($studentId);

        // 1. Prefer published taught REFOCUS strategy lessons when available
        if (is_array($dest['first_taught_lesson']) && !empty($dest['first_taught_lesson']['id'])) {
            $lessonRow = $dest['first_taught_lesson'];
            $durSec = (int) ($lessonRow['duration_seconds'] ?? 0);
            $durMins = $durSec > 0 ? max(1, (int) round($durSec / 60)) : null;
            $metaParts = ['Taught REFOCUS strategy lesson'];
            if ($durMins !== null) {
                $metaParts[] = $durMins . ' min';
            }

            $hasPlayableLessonMedia = trim((string) ($lessonRow['media_reference'] ?? '')) !== '';
            return [
                'kind'               => 'strategy_lesson',
                'content_type'       => 'taught_lesson',
                'lesson_id'          => (int) $lessonRow['id'],
                'course_id'          => (int) $lessonRow['course_id'],
                'eyebrow'            => 'STRATEGY LESSON',
                'title'              => (string) $lessonRow['title'],
                'meta_line'          => implode(' · ', $metaParts),
                'duration_minutes'   => $durMins,
                'description'        => !empty($lessonRow['description']) ? wp_strip_all_tags((string) $lessonRow['description']) : null,
                'thumbnail_url'      => null,
                'has_media'          => false,
                'has_playable_media' => $hasPlayableLessonMedia,
                'action'             => [
                    'label' => 'Open strategy lesson',
                    'url'   => add_query_arg(['return_to' => 'refocus_home'], site_url('/dashboard/courses/lesson/' . (int) $lessonRow['id'])),
                ],
            ];
        }

        // 2. Scheduled, live, or recorded REFOCUS live webinar (never presented as a recorded lesson catalogue)
        if (is_array($dest['first_live_session']) && !empty($dest['first_live_session']['id'])) {
            $sess = $dest['first_live_session'];
            $status = strtolower((string) ($sess['status'] ?? 'scheduled'));
            $hasRecording = !empty($sess['recording_url']);
            $endTs = !empty($sess['end_time']) ? strtotime((string) $sess['end_time'] . ' UTC') : false;
            $isPastEnd = ($endTs !== false && $endTs <= time());

            $scheduledWindowMins = null;
            if (!empty($sess['start_time']) && !empty($sess['end_time'])) {
                $startTs = strtotime((string) $sess['start_time'] . ' UTC');
                if ($startTs !== false && $endTs !== false && $endTs > $startTs) {
                    $scheduledWindowMins = (int) round(($endTs - $startTs) / 60);
                }
            }

            $thumbnailUrl = null;
            $recordedDurationMins = null;
            if (!empty($sess['provider_metadata'])) {
                $meta = is_array($sess['provider_metadata'])
                    ? $sess['provider_metadata']
                    : json_decode((string) $sess['provider_metadata'], true);
                if (is_array($meta)) {
                    if (!empty($meta['thumbnail_url'])) {
                        $thumbnailUrl = esc_url_raw((string) $meta['thumbnail_url']);
                    }
                    if (!empty($meta['recording_duration_minutes']) && (int) $meta['recording_duration_minutes'] > 0) {
                        $recordedDurationMins = (int) $meta['recording_duration_minutes'];
                    }
                }
            }

            if ($hasRecording && ($status === 'completed' || $isPastEnd)) {
                $metaParts = ['Recorded REFOCUS live webinar'];
                if ($recordedDurationMins !== null) {
                    $metaParts[] = $recordedDurationMins . ' min';
                }
                return [
                    'kind'               => 'recorded_live_session',
                    'content_type'       => 'recorded_live_session',
                    'session_id'         => (int) $sess['id'],
                    'eyebrow'            => 'RECORDED LIVE WEBINAR',
                    'title'              => (string) $sess['title'],
                    'meta_line'          => implode(' · ', $metaParts),
                    'duration_minutes'   => $recordedDurationMins,
                    'description'        => !empty($sess['description']) ? wp_strip_all_tags((string) $sess['description']) : null,
                    'thumbnail_url'      => $thumbnailUrl,
                    'has_media'          => ($thumbnailUrl !== null),
                    'has_playable_media' => true,
                    'action'             => [
                        'label' => 'Open webinar recording',
                        'url'   => site_url('/dashboard/live-sessions'),
                    ],
                ];
            }

            $metaParts = [$status === 'live' ? 'Live REFOCUS webinar now' : 'Scheduled live webinar'];
            if ($scheduledWindowMins !== null && $scheduledWindowMins > 0) {
                $metaParts[] = $scheduledWindowMins . ' min scheduled';
            }

            return [
                'kind'               => 'live_strategy_session',
                'content_type'       => 'scheduled_live_session',
                'session_id'         => (int) $sess['id'],
                'eyebrow'            => 'LIVE STRATEGY WEBINAR',
                'title'              => (string) $sess['title'],
                'meta_line'          => implode(' · ', $metaParts),
                'duration_minutes'   => $scheduledWindowMins,
                'description'        => !empty($sess['description']) ? wp_strip_all_tags((string) $sess['description']) : null,
                'thumbnail_url'      => $thumbnailUrl,
                'has_media'          => ($thumbnailUrl !== null),
                'has_playable_media' => false,
                'action'             => [
                    'label' => $status === 'live' ? 'Join live webinar' : 'View live webinar schedule',
                    'url'   => site_url('/dashboard/live-sessions'),
                ],
            ];
        }

        return null;
    }

    /**
     * Inspect whether a lesson-backed task's target lesson exists, is published,
     * matches fixture provenance, and is accessible under the student's active entitlements.
     *
     * @return array<string, mixed>
     */
    protected function inspectLessonAccessibility(int $studentId, int $lessonId): array
    {
        $lessonsTable = $this->wpdb->prefix . 'cnm_course_lessons';
        $coursesTable = $this->wpdb->prefix . 'cnm_courses';

        if (!$this->tableExists($lessonsTable) || !$this->tableExists($coursesTable)) {
            return ['accessible' => false, 'reason' => 'Course catalogue is unavailable.'];
        }

        $lesson = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id, course_id, title, status, duration_seconds FROM {$lessonsTable} WHERE id = %d LIMIT 1",
            $lessonId
        ), ARRAY_A);

        if (!$lesson) {
            return ['accessible' => false, 'reason' => 'The linked lesson could not be found.'];
        }

        $course = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id, title, product_code, status, is_test_fixture FROM {$coursesTable} WHERE id = %d LIMIT 1",
            (int) $lesson['course_id']
        ), ARRAY_A);

        if (!$course) {
            return ['accessible' => false, 'reason' => 'The course for this lesson could not be found.'];
        }

        $productCode = strtolower(trim((string) ($course['product_code'] ?? '')));

        if (($lesson['status'] ?? '') !== 'published' || ($course['status'] ?? '') !== 'published') {
            return [
                'accessible'   => false,
                'product_code' => $productCode,
                'reason'       => 'This lesson is not currently published.',
            ];
        }

        $isAdmin = user_can($studentId, 'manage_options');
        $isFixtureStudent = !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true));
        if (!$isAdmin && !$isFixtureStudent && !empty($course['is_test_fixture'])) {
            return [
                'accessible'   => false,
                'product_code' => $productCode,
                'reason'       => 'This lesson is unavailable in your student workspace.',
            ];
        }

        if (!$this->hasProductEntitlement($studentId, $productCode)) {
            return [
                'accessible'   => false,
                'product_code' => $productCode,
                'reason'       => sprintf('Requires active %s program access.', strtoupper($productCode)),
            ];
        }

        $meta = $this->courseRepo->getLessonMeta($lessonId);
        $topicId = !empty($meta['topic_id']) ? (int) $meta['topic_id'] : null;
        $subTopicId = !empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : null;
        $subjectId = !empty($meta['subject_id']) ? (int) $meta['subject_id'] : null;

        $topicName = null;
        if ($topicId && $this->tableExists($this->wpdb->prefix . 'cnm_academic_topics')) {
            $topicName = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT topic_name FROM {$this->wpdb->prefix}cnm_academic_topics WHERE topic_id = %d LIMIT 1",
                $topicId
            )) ?: null;
        }

        $subjectName = null;
        if ($subjectId && $this->tableExists($this->wpdb->prefix . 'cnm_academic_subjects')) {
            $rawSubj = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT subject_name FROM {$this->wpdb->prefix}cnm_academic_subjects WHERE subject_id = %d LIMIT 1",
                $subjectId
            ));
            if ($rawSubj) {
                $subjectName = $this->canonicalSubjectName((string) $rawSubj);
            }
        }

        $linkedPracticeTitle = null;
        if (!empty($meta['linked_practice_lesson_id'])) {
            $lp = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT title, status FROM {$lessonsTable} WHERE id = %d LIMIT 1",
                (int) $meta['linked_practice_lesson_id']
            ), ARRAY_A);
            if ($lp && ($lp['status'] ?? '') === 'published') {
                $linkedPracticeTitle = (string) $lp['title'];
            }
        }

        $linkedConceptTitle = null;
        if (!empty($meta['linked_concept_lesson_id'])) {
            $lc = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT title, status FROM {$lessonsTable} WHERE id = %d LIMIT 1",
                (int) $meta['linked_concept_lesson_id']
            ), ARRAY_A);
            if ($lc && ($lc['status'] ?? '') === 'published') {
                $linkedConceptTitle = (string) $lc['title'];
            }
        }

        $hasPublishedCheckpoint = false;
        $checkpointsTable = $this->wpdb->prefix . 'cnm_lesson_checkpoints';
        if ($this->tableExists($checkpointsTable)) {
            $cpId = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT id FROM {$checkpointsTable} WHERE lesson_id = %d AND status = 'published' LIMIT 1",
                $lessonId
            ));
            $hasPublishedCheckpoint = !empty($cpId);
        }

        return [
            'accessible'                   => true,
            'lesson_id'                    => $lessonId,
            'lesson_title'                 => (string) $lesson['title'],
            'course_id'                    => (int) $course['id'],
            'course_title'                 => (string) $course['title'],
            'product_code'                 => $productCode,
            'has_published_checkpoint'     => $hasPublishedCheckpoint,
            'topic_id'                     => $topicId,
            'sub_topic_id'                 => $subTopicId,
            'topic_name'                   => $topicName,
            'subject_name'                 => $subjectName,
            'linked_practice_lesson_title' => $linkedPracticeTitle,
            'linked_concept_lesson_title'  => $linkedConceptTitle,
        ];
    }

    /**
     * Check whether a mission's primary destination is accessible to the student.
     *
     * @param array<string, mixed> $task
     */
    protected function isMissionDestinationAccessible(int $studentId, array $task): bool
    {
        if (($task['source'] ?? '') === 'lesson' && !empty($task['source_id'])) {
            $check = $this->inspectLessonAccessibility($studentId, (int) $task['source_id']);
            return !empty($check['accessible']);
        }
        return true;
    }

    /**
     * Check for disagreement between student's A/B/C self-rating and recorded test evidence
     * without overwriting the student's rating (Section 8).
     */
    protected function findTestRatingDisagreement(
        int $studentId,
        string $studentRating,
        string $subject,
        string $chapterRaw,
        ?int $topicId,
        ?int $subTopicId
    ): ?string {
        if (!in_array($studentRating, ['A', 'C'], true)) {
            return null;
        }

        $scoresTable = $this->wpdb->prefix . 'cnm_test_scores';
        if (!$this->tableExists($scoresTable)) {
            return null;
        }

        $row = null;
        if ($subTopicId !== null && $subTopicId > 0) {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT test_name_custom, score_percentage, score_obtained, max_marks, attempt_date
                 FROM {$scoresTable}
                 WHERE student_id = %d AND sub_topic_id = %d
                 ORDER BY attempt_date DESC, score_id DESC
                 LIMIT 1",
                $studentId,
                $subTopicId
            ), ARRAY_A);
        }
        if (!$row && $topicId !== null && $topicId > 0) {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT test_name_custom, score_percentage, score_obtained, max_marks, attempt_date
                 FROM {$scoresTable}
                 WHERE student_id = %d AND topic_id = %d
                 ORDER BY attempt_date DESC, score_id DESC
                 LIMIT 1",
                $studentId,
                $topicId
            ), ARRAY_A);
        }
        if (!$row && $chapterRaw !== '') {
            $normTarget = ChapterWeightageData::normalizeChapterName($chapterRaw);
            $recentRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT test_name_custom, test_scope, score_percentage, score_obtained, max_marks, attempt_date
                 FROM {$scoresTable}
                 WHERE student_id = %d
                 ORDER BY attempt_date DESC, score_id DESC
                 LIMIT 15",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($recentRows as $cand) {
                $scopeNorm = ChapterWeightageData::normalizeChapterName((string) ($cand['test_scope'] ?? ''));
                $nameNorm = ChapterWeightageData::normalizeChapterName((string) ($cand['test_name_custom'] ?? ''));
                if ($normTarget !== '' && (
                    ($scopeNorm !== '' && str_contains($scopeNorm, $normTarget))
                    || ($nameNorm !== '' && str_contains($nameNorm, $normTarget))
                )) {
                    $row = $cand;
                    break;
                }
            }
        }

        if (!is_array($row)) {
            return null;
        }

        $pct = null;
        if ($row['score_percentage'] !== null && $row['score_percentage'] !== '' && is_numeric($row['score_percentage'])) {
            $pct = round((float) $row['score_percentage'], 1);
        } elseif (!empty($row['max_marks']) && (float) $row['max_marks'] > 0 && is_numeric($row['score_obtained'])) {
            $pct = round(((float) $row['score_obtained'] / (float) $row['max_marks']) * 100, 1);
        }

        if ($pct === null) {
            return null;
        }

        $testLabel = !empty($row['test_name_custom']) ? (string) $row['test_name_custom'] : 'Recorded test';

        if ($studentRating === 'A' && $pct < 55.0) {
            return sprintf(
                'Separate test evidence: %s recorded %s%%, which differs from your self-rating of A.',
                $testLabel,
                rtrim(rtrim(number_format($pct, 1, '.', ''), '0'), '.')
            );
        }

        if ($studentRating === 'C' && $pct >= 80.0) {
            return sprintf(
                'Separate test evidence: %s recorded %s%%, higher than your self-rating of C.',
                $testLabel,
                rtrim(rtrim(number_format($pct, 1, '.', ''), '0'), '.')
            );
        }

        return null;
    }

    /**
     * Count due spaced-revision queue items read-only for State E suggestions.
     */
    protected function countDueRevisionItemsReadOnly(int $studentId, string $todayStr): int
    {
        $rqState = $this->toolRepo->getCurrentState($studentId, 'review_queue', 'default');
        if ($rqState === null) {
            return 0;
        }
        $decoded = $rqState->data_decoded ?? json_decode((string) ($rqState->data ?? ''), true);
        $items = is_array($decoded['items'] ?? null) ? $decoded['items'] : [];
        $due = 0;
        foreach ($items as $item) {
            if (!is_array($item) || !empty($item['archived'])) {
                continue;
            }
            $nextDate = (string) ($item['next_review_date'] ?? ($item['due_date'] ?? ''));
            if ($nextDate !== '' && $nextDate <= $todayStr) {
                $due++;
            }
        }
        return $due;
    }

    /**
     * Lookup historical exam weightage across student's class (or Class 11/12 syllabus).
     *
     * @return array<string, mixed>
     */
    protected function lookupChapterWeightage(string $examNorm, string $rawClass, string $subject, string $chapterRaw): array
    {
        $classes = $this->resolveClassesToEvaluate($rawClass);
        foreach ($classes as $cls) {
            $res = ChapterWeightageData::getWeightage($examNorm, $cls, $subject, $chapterRaw);
            if (!empty($res['weightage_available'])) {
                return $res;
            }
        }
        foreach (['Class 11', 'Class 12'] as $cls) {
            if (!in_array($cls, $classes, true)) {
                $res = ChapterWeightageData::getWeightage($examNorm, $cls, $subject, $chapterRaw);
                if (!empty($res['weightage_available'])) {
                    return $res;
                }
            }
        }
        return ['weightage_available' => false];
    }

    /**
     * Normalize a raw task block from `power_planner` without injecting fake duration defaults.
     *
     * @param array<string, mixed> $blk
     * @return array<string, mixed>
     */
    protected function normalizeRawTaskBlock(
        array $blk,
        string $taskId,
        string $scheduledDate,
        bool $isDone,
        ?int $durationMinutes,
        bool $isParentViewer
    ): array {
        $rawTitle = trim((string) ($blk['title'] ?? ''));
        $rawChapter = trim((string) ($blk['chapter'] ?? ''));
        $title = $rawTitle !== '' ? $rawTitle : ($rawChapter !== '' ? $rawChapter : 'Study mission');

        $status = (string) ($blk['status'] ?? ($isDone ? 'Completed' : 'Not Started'));
        if ($isDone) {
            $status = 'Completed';
        }

        return [
            'id'                    => $taskId,
            'title'                 => $title,
            'raw_has_title'         => ($rawTitle !== ''),
            'subject'               => !empty($blk['subject']) ? (string) $blk['subject'] : 'General',
            'chapter'               => $rawChapter !== '' ? $rawChapter : $title,
            'raw_chapter'           => $rawChapter,
            'task_type'             => !empty($blk['task_type']) ? (string) $blk['task_type'] : 'Study',
            'scheduled_date'        => $scheduledDate,
            'duration'              => $durationMinutes,
            'priority'              => !empty($blk['priority']) ? (string) $blk['priority'] : 'Medium',
            'raw_priority'          => $blk['priority'] ?? null,
            'status'                => $status,
            'is_completed'          => $isDone,
            'completion_criterion'  => (string) ($blk['completion_criterion'] ?? ''),
            'completion_note'       => $isParentViewer ? null : (string) ($blk['completion_note'] ?? ''),
            'source'                => !empty($blk['source']) ? (string) $blk['source'] : 'planner',
            'source_id'             => !empty($blk['source_id']) ? (int) $blk['source_id'] : null,
            'source_url'            => !empty($blk['source_url']) ? (string) $blk['source_url'] : null,
            'review_item_uid'       => $blk['review_item_uid'] ?? null,
            'autopsy_entry_uid'     => $blk['autopsy_entry_uid'] ?? null,
            'is_autopsy_task'       => !empty($blk['is_autopsy_task']) || !empty($blk['autopsy_entry_uid']),
            'mentor_feedback_id'    => !empty($blk['mentor_feedback_id']) ? (int) $blk['mentor_feedback_id'] : null,
            'action_id'             => $blk['action_id'] ?? null,
            'prerequisite_note'     => $blk['prerequisite_note'] ?? null,
            'priority_reason'       => $blk['priority_reason'] ?? null,
            'recommendation_reason' => $blk['recommendation_reason'] ?? null,
            'manual_selection'      => !empty($blk['manual_selection']),
            'manually_ordered'      => !empty($blk['manually_ordered']),
        ];
    }

    /**
     * Load required subtopics per subject & normalized topic name from DB academic taxonomy tables.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    protected function loadAcademicTaxonomySubtopics(int $studentId = 0): array
    {
        $tSubj = $this->wpdb->prefix . 'cnm_academic_subjects';
        $tTop = $this->wpdb->prefix . 'cnm_academic_topics';
        $tSub = $this->wpdb->prefix . 'cnm_academic_sub_topics';

        if (!$this->tableExists($tSubj) || !$this->tableExists($tTop) || !$this->tableExists($tSub)) {
            return [];
        }

        $allowFixture = $studentId > 0 && !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true));
        $this->wpdb->last_error = '';
        $hasChapKeyCol = (bool) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'chapter_key'",
            $tTop
        ));
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error checking chapter_key column: ' . $this->wpdb->last_error);
        }

        $this->wpdb->last_error = '';
        if ($hasChapKeyCol) {
            $whereSql = $allowFixture
                ? 'WHERE COALESCE(st.is_required, 1) = 1'
                : 'WHERE COALESCE(t.is_test_fixture, 0) = 0 AND COALESCE(st.is_test_fixture, 0) = 0 AND COALESCE(st.is_required, 1) = 1';
            $rows = $this->wpdb->get_results(
                "SELECT s.subject_name, t.topic_id, t.topic_name, st.sub_topic_id, st.sub_topic_name
                 FROM {$tTop} t
                 INNER JOIN {$tSubj} s ON s.subject_id = t.subject_id
                 INNER JOIN {$tSub} st ON st.topic_id = t.topic_id
                 {$whereSql}
                 ORDER BY t.topic_id ASC, st.sort_order ASC, st.sub_topic_id ASC",
                ARRAY_A
            );
        } else {
            $rows = $this->wpdb->get_results(
                "SELECT s.subject_name, t.topic_id, t.topic_name, st.sub_topic_id, st.sub_topic_name
                 FROM {$tTop} t
                 INNER JOIN {$tSubj} s ON s.subject_id = t.subject_id
                 INNER JOIN {$tSub} st ON st.topic_id = t.topic_id
                 ORDER BY t.topic_id ASC, st.sub_topic_id ASC",
                ARRAY_A
            );
        }
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error loading academic taxonomy subtopics: ' . $this->wpdb->last_error);
        }
        $rows = $rows ?: [];

        $map = [];
        foreach ($rows as $r) {
            $subj = $this->canonicalSubjectName((string) $r['subject_name']);
            $normTop = ChapterWeightageData::normalizeChapterName((string) $r['topic_name']);
            if ($normTop === '') {
                continue;
            }
            if (!isset($map[$subj][$normTop])) {
                $map[$subj][$normTop] = [
                    'topic_id'   => (int) $r['topic_id'],
                    'topic_name' => (string) $r['topic_name'],
                    'subtopics'  => [],
                ];
            }
            $map[$subj][$normTop]['subtopics'][] = [
                'id'   => (string) $r['sub_topic_id'],
                'name' => (string) $r['sub_topic_name'],
            ];
        }

        return $map;
    }

    /**
     * Load required subtopics indexed directly by canonical `chapter_key` (`wp_cnm_academic_topics.chapter_key`).
     *
     * @return array<string, array<string, mixed>>
     */
    protected function loadAcademicTaxonomyByChapterKey(int $studentId = 0): array
    {
        $tSubj = $this->wpdb->prefix . 'cnm_academic_subjects';
        $tTop = $this->wpdb->prefix . 'cnm_academic_topics';
        $tSub = $this->wpdb->prefix . 'cnm_academic_sub_topics';

        if (!$this->tableExists($tSubj) || !$this->tableExists($tTop) || !$this->tableExists($tSub)) {
            return [];
        }

        $this->wpdb->last_error = '';
        $hasChapKeyCol = (bool) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'chapter_key'",
            $tTop
        ));
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error checking chapter_key column: ' . $this->wpdb->last_error);
        }
        if (!$hasChapKeyCol) {
            return [];
        }

        $allowFixture = $studentId > 0 && !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true));
        $whereSql = $allowFixture
            ? "WHERE t.chapter_key IS NOT NULL AND t.chapter_key != '' AND COALESCE(st.is_required, 1) = 1"
            : "WHERE t.chapter_key IS NOT NULL AND t.chapter_key != '' AND COALESCE(t.is_test_fixture, 0) = 0 AND COALESCE(st.is_test_fixture, 0) = 0 AND COALESCE(st.is_required, 1) = 1";

        $this->wpdb->last_error = '';
        $rows = $this->wpdb->get_results(
            "SELECT t.chapter_key, t.topic_id, t.topic_name, st.sub_topic_id, st.sub_topic_name
             FROM {$tTop} t
             INNER JOIN {$tSub} st ON st.topic_id = t.topic_id
             {$whereSql}
             ORDER BY t.topic_id ASC, st.sort_order ASC, st.sub_topic_id ASC",
            ARRAY_A
        );
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error loading academic taxonomy by chapter key: ' . $this->wpdb->last_error);
        }
        $rows = $rows ?: [];

        $map = [];
        foreach ($rows as $r) {
            $ck = trim((string) ($r['chapter_key'] ?? ''));
            if ($ck === '') {
                continue;
            }
            if (!isset($map[$ck])) {
                $map[$ck] = [
                    'topic_id'   => (int) $r['topic_id'],
                    'topic_name' => (string) $r['topic_name'],
                    'subtopics'  => [],
                ];
            }
            $map[$ck]['subtopics'][] = [
                'id'   => (string) $r['sub_topic_id'],
                'name' => (string) $r['sub_topic_name'],
            ];
        }

        return $map;
    }

    /**
     * Resolve an explicit rating (`'A'|'B'|'C'|'N/A'`) or `null` if unrated.
     * Never infers `'N/A'` from empty/missing values.
     */
    protected function normalizeExplicitRating(mixed $raw): ?string
    {
        if (!is_string($raw) && !is_numeric($raw)) {
            return null;
        }
        $norm = strtoupper(trim((string) $raw));
        if ($norm === 'NA') {
            $norm = 'N/A';
        }
        if (in_array($norm, ['A', 'B', 'C', 'N/A'], true)) {
            return $norm;
        }
        return null;
    }

    /**
     * @param array<string, mixed> $rawGrades
     * @param array<string, mixed> $rawChaptersStruct
     */
    protected function resolveDirectChapterRating(
        string $chapId,
        string $chapName,
        string $normChap,
        array $rawGrades,
        array $rawChaptersStruct
    ): ?string {
        $candidates = [
            $rawGrades[$chapId] ?? null,
            $rawGrades[$chapName] ?? null,
            $rawGrades[$normChap] ?? null,
            $rawChaptersStruct[$chapId]['rating'] ?? ($rawChaptersStruct[$chapId]['grade'] ?? null),
            $rawChaptersStruct[$chapName]['rating'] ?? ($rawChaptersStruct[$chapName]['grade'] ?? null),
        ];
        foreach ($candidates as $cand) {
            $r = $this->normalizeExplicitRating($cand);
            if ($r !== null) {
                return $r;
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $rawSubtopicGrades
     * @param array<string, mixed> $rawGrades
     * @param array<string, mixed> $rawChaptersStruct
     */
    protected function resolveSubtopicRating(
        string $chapId,
        string $chapName,
        string $subId,
        string $subName,
        array $rawSubtopicGrades,
        array $rawGrades,
        array $rawChaptersStruct
    ): ?string {
        $normSub = ChapterWeightageData::normalizeChapterName($subName);
        $chapSubMapA = is_array($rawSubtopicGrades[$chapId] ?? null) ? $rawSubtopicGrades[$chapId] : [];
        $chapSubMapB = is_array($rawSubtopicGrades[$chapName] ?? null) ? $rawSubtopicGrades[$chapName] : [];
        $structSubsA = is_array($rawChaptersStruct[$chapId]['subtopics'] ?? null) ? $rawChaptersStruct[$chapId]['subtopics'] : [];
        $structSubsB = is_array($rawChaptersStruct[$chapName]['subtopics'] ?? null) ? $rawChaptersStruct[$chapName]['subtopics'] : [];

        $candidates = [
            $rawSubtopicGrades[$subId] ?? null,
            $rawSubtopicGrades['subtopic_' . $subId] ?? null,
            $rawSubtopicGrades[$subName] ?? null,
            $rawSubtopicGrades[$normSub] ?? null,
            $rawSubtopicGrades[$chapId . ':' . $subId] ?? null,
            $chapSubMapA[$subId] ?? ($chapSubMapA[$subName] ?? ($chapSubMapA[$normSub] ?? null)),
            $chapSubMapB[$subId] ?? ($chapSubMapB[$subName] ?? ($chapSubMapB[$normSub] ?? null)),
            $structSubsA[$subId] ?? ($structSubsA[$subName] ?? null),
            $structSubsB[$subId] ?? ($structSubsB[$subName] ?? null),
            $rawGrades['subtopic_' . $subId] ?? null,
            $rawGrades[$chapId . ':' . $subId] ?? null,
        ];

        foreach ($candidates as $cand) {
            if (is_array($cand)) {
                $cand = $cand['rating'] ?? ($cand['grade'] ?? null);
            }
            $r = $this->normalizeExplicitRating($cand);
            if ($r !== null) {
                return $r;
            }
        }

        return null;
    }

    /**
     * Honest summary of rated subtopic grades for a chapter without manufacturing Grade 'B'
     * from 'A' + 'N/A' combinations:
     * - If any subtopic is 'C', returns 'C';
     * - Else if any subtopic is 'B', returns 'B' (only when 'B' was actually reported);
     * - Else if any subtopic is explicit 'N/A' (including 'A' + 'N/A' or all 'N/A'), returns 'N/A'
     *   (retains untouched-content needs without inventing a 'B' diagnosis);
     * - Else returns 'A'.
     *
     * @param array<int, string> $subRatings
     */
    protected function summarizeSubtopicGrades(array $subRatings): string
    {
        $hasC = false;
        $hasB = false;
        $hasNa = false;
        foreach ($subRatings as $r) {
            if ($r === 'C') {
                $hasC = true;
            } elseif ($r === 'B') {
                $hasB = true;
            } elseif ($r === 'N/A') {
                $hasNa = true;
            }
        }
        if ($hasC) {
            return 'C';
        }
        if ($hasB) {
            return 'B';
        }
        if ($hasNa) {
            return 'N/A';
        }
        return 'A';
    }

    /**
     * Track mastery/familiarity buckets keeping `N/A` strictly separate from learned/mastered (`A`/`B`/`C`).
     *
     * @param array<string, mixed> $subjectEntry
     */
    protected function accumulateChapterMasteryBucket(
        string $effectiveGrade,
        array &$subjectEntry,
        int &$totalLearnedFamiliarA,
        int &$totalNeedsWorkBC
    ): void {
        if ($effectiveGrade === 'N/A') {
            $subjectEntry['explicit_na_chapters']++;
            return;
        }
        if ($effectiveGrade === 'A') {
            $subjectEntry['learned_familiar_a']++;
            $totalLearnedFamiliarA++;
            return;
        }
        $subjectEntry['needs_work_bc']++;
        $totalNeedsWorkBC++;
    }

    protected function hasProductEntitlement(int $studentId, string $productCode): bool
    {
        if ($studentId <= 0 || $productCode === '') {
            return false;
        }
        if (user_can($studentId, 'manage_options')) {
            return true;
        }
        if ($this->authService !== null) {
            return $this->authService->hasStudentProductAccess($studentId, $productCode);
        }
        return $this->entitlementRepo->hasAccess($studentId, $productCode);
    }

    /**
     * @return array<int, string>
     */
    protected function resolveClassesToEvaluate(string $rawClass): array
    {
        $clean = strtolower(trim($rawClass));
        if ($clean === '11' || str_contains($clean, 'class 11') || str_contains($clean, '11th')) {
            return ['Class 11'];
        }
        if ($clean === '12' || str_contains($clean, 'class 12') || str_contains($clean, '12th')) {
            return ['Class 12'];
        }
        return ['Class 11', 'Class 12'];
    }

    protected function normalizeExam(string $rawExam): string
    {
        $upper = strtoupper(trim($rawExam));
        if (str_contains($upper, 'NEET')) {
            return 'NEET';
        }
        return 'JEE';
    }

    protected function canonicalSubjectName(string $raw): string
    {
        $lower = strtolower(trim($raw));
        if ($lower === 'math' || $lower === 'maths' || str_contains($lower, 'mathemat')) {
            return 'Mathematics';
        }
        if (str_contains($lower, 'phys')) {
            return 'Physics';
        }
        if (str_contains($lower, 'chem')) {
            return 'Chemistry';
        }
        if (str_contains($lower, 'bio')) {
            return 'Biology';
        }
        return ucfirst($lower);
    }

    protected function computeInitials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        if (count($parts) >= 2) {
            return strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
        }
        return strtoupper(mb_substr(trim($name) ?: 'ST', 0, 2));
    }

    protected function formatHoursCompact(float $hours): string
    {
        $formatted = rtrim(rtrim(number_format($hours, 1, '.', ''), '0'), '.');
        return $formatted . 'h';
    }

    protected function formatDurationHoursMinutes(int $totalMinutes): string
    {
        $mins = max(0, $totalMinutes);
        if ($mins === 0) {
            return '0h';
        }
        $h = intdiv($mins, 60);
        $m = $mins % 60;
        if ($h > 0 && $m > 0) {
            return sprintf('%dh %dm', $h, $m);
        }
        if ($h > 0) {
            return sprintf('%dh', $h);
        }
        return sprintf('%dm', $m);
    }

    protected function tableExists(string $fullTableName): bool
    {
        $this->wpdb->last_error = '';
        $found = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $fullTableName));
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error inspecting table ' . $fullTableName . ': ' . $this->wpdb->last_error);
        }
        return $found === $fullTableName;
    }

    /**
     * Authoritative syllabus chapter map matching Rank Snapshot & `ChapterPriorityEngine`.
     *
     * @return array<string, array<string, array<int, string>>>
     */
    protected function getSyllabusChaptersList(): array
    {
        $ref = new \ReflectionMethod(ChapterPriorityEngine::class, 'getMasterChaptersList');
        $ref->setAccessible(true);
        /** @var array<string, array<string, array<int, string>>> $list */
        $list = $ref->invoke(null);
        return $list;
    }
}
