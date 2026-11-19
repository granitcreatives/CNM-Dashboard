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

    /** @var callable|null */
    protected $failureInjectionHook = null;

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

    public function setFailureInjectionHook(?callable $hook): void
    {
        $this->failureInjectionHook = $hook;
    }

    public function clearFailureInjectionHook(): void
    {
        $this->failureInjectionHook = null;
    }

    /**
     * Trigger deterministic mid-operation failure checkpoints for tests & disposable browser fixtures:
     * - `after_first_planner_task`
     * - `after_revision_creation`
     * - `before_final_ledger_save`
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
            throw new RuntimeException($msg);
        }

        if ($studentId > 0 && !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true))) {
            $transientKey = 'cnm_test_ma_fail_' . $studentId;
            $cfg = get_transient($transientKey);
            if (is_array($cfg) && (int) ($cfg['remaining'] ?? 0) > 0) {
                $armedOp = strtolower(trim((string) ($cfg['operation'] ?? '')));
                if ($armedOp === $checkpoint) {
                    $cfg['remaining'] = (int) $cfg['remaining'] - 1;
                    if ($cfg['remaining'] <= 0) {
                        delete_transient($transientKey);
                    } else {
                        set_transient($transientKey, $cfg, 300);
                    }
                    throw new RuntimeException((string) ($cfg['message'] ?? "Simulated Mock Autopsy failure at {$checkpoint}."));
                }
            }
        }
    }

    /**
     * Resolve saved checkpoint version strictly from the recorded attempt snapshot / row
     * (never from mutable live `wp_cnm_checkpoints.version`).
     *
     * @param array<string, mixed> $attemptRow
     * @param array<string, mixed> $snapshot
     */
    protected function resolveAttemptCheckpointVersion(array $attemptRow, array $snapshot): int
    {
        if (isset($snapshot['checkpoint_version']) && is_numeric($snapshot['checkpoint_version']) && (int) $snapshot['checkpoint_version'] > 0) {
            return (int) $snapshot['checkpoint_version'];
        }
        if (isset($attemptRow['checkpoint_version']) && is_numeric($attemptRow['checkpoint_version']) && (int) $attemptRow['checkpoint_version'] > 0) {
            return (int) $attemptRow['checkpoint_version'];
        }
        return 1;
    }

    /**
     * Resolve saved question/checkpoint version identity for reassessment keying & later-attempt matching.
     *
     * @param array<string, mixed>      $attemptRow
     * @param array<string, mixed>      $snapshot
     * @param array<string, mixed>|null $snapshotQuestion
     */
    protected function resolveAttemptQuestionVersion(array $attemptRow, array $snapshot, ?array $snapshotQuestion = null): int
    {
        if (is_array($snapshotQuestion)) {
            if (isset($snapshotQuestion['question_version']) && is_numeric($snapshotQuestion['question_version']) && (int) $snapshotQuestion['question_version'] > 0) {
                return (int) $snapshotQuestion['question_version'];
            }
            if (isset($snapshotQuestion['version']) && is_numeric($snapshotQuestion['version']) && (int) $snapshotQuestion['version'] > 0) {
                return (int) $snapshotQuestion['version'];
            }
        }
        return $this->resolveAttemptCheckpointVersion($attemptRow, $snapshot);
    }

    /**
     * Compute a canonical content signature over a saved question snapshot (`question_text`, `correct_choice_id`, `choices`)
     * so reassessment matching verifies saved snapshot identity when available.
     *
     * @param array<string, mixed>|null $snapshotQuestion
     */
    protected function computeQuestionSnapshotSignature(?array $snapshotQuestion): ?string
    {
        if (!is_array($snapshotQuestion) || empty($snapshotQuestion)) {
            return null;
        }
        $qText = trim((string) ($snapshotQuestion['question_text'] ?? ''));
        $correctId = trim((string) ($snapshotQuestion['correct_choice_id'] ?? ''));
        $choicesRaw = $snapshotQuestion['choices'] ?? [];
        if (is_string($choicesRaw)) {
            $choicesRaw = json_decode($choicesRaw, true) ?: [];
        }
        $normChoices = [];
        if (is_array($choicesRaw)) {
            foreach ($choicesRaw as $ch) {
                if (!is_array($ch)) {
                    continue;
                }
                $cid = trim((string) ($ch['id'] ?? ''));
                $ctxt = trim((string) ($ch['text'] ?? ''));
                if ($correctId === '' && !empty($ch['is_correct']) && $cid !== '') {
                    $correctId = $cid;
                }
                $normChoices[] = $cid . ':' . $ctxt;
            }
        }
        if ($qText === '' && empty($normChoices)) {
            return null;
        }
        sort($normChoices);
        return hash('sha256', $qText . '|' . $correctId . '|' . implode('||', $normChoices));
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
                "SELECT att.id, att.attempt_uuid, att.checkpoint_id, att.checkpoint_version, att.lesson_id, att.student_id,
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
            $chkVersion = $this->resolveAttemptCheckpointVersion($row, $snapshot);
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
                $chkVersion,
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
                'checkpoint_version'     => $chkVersion,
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

        // 3. Load completed / expired RISE rehearsal attempts from wp_cnm_rise_rehearsal_attempts
        $tRise = $this->wpdb->prefix . 'cnm_rise_rehearsal_attempts';
        $riseRows = [];
        try {
            $hasRiseTable = (bool) $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tRise));
            if ($hasRiseTable) {
                $riseRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT id, attempt_uid, student_id, rehearsal_type, title, exam_type,
                            duration_seconds, elapsed_seconds, status, score_obtained, max_score,
                            score_summary_json, questions_snapshot_json, responses_json,
                            submitted_at, created_at
                     FROM {$tRise}
                     WHERE student_id = %d AND status IN ('submitted', 'expired')
                     ORDER BY COALESCE(submitted_at, created_at) DESC, id DESC",
                    $studentId
                ), ARRAY_A) ?: [];
            }
        } catch (\Throwable $e) {
            $riseRows = [];
        }

        $hasRiseEntitlement = $isAdmin || ($this->entitlementRepo && $this->entitlementRepo->hasAccess($studentId, 'rise'));

        foreach (($riseRows ?: []) as $rRow) {
            $rUid = (string) $rRow['attempt_uid'];
            $attemptKey = 'rise_' . $rUid;
            $autopsy = $autopsiesData['by_rise'][$rUid] ?? null;
            $items = $autopsy ? ($autopsiesData['items_by_autopsy'][$autopsy['autopsy_uid']] ?? []) : [];

            $scoreSummary = !empty($rRow['score_summary_json']) ? (json_decode((string) $rRow['score_summary_json'], true) ?: []) : [];
            $totalQ = (int) ($scoreSummary['total_questions'] ?? 0);
            $correct = (int) ($scoreSummary['correct_count'] ?? 0);
            $incorrect = (int) ($scoreSummary['incorrect_count'] ?? 0);
            $unattempted = (int) ($scoreSummary['unattempted_count'] ?? max(0, $totalQ - $correct - $incorrect));
            $attempted = $correct + $incorrect;
            $attemptedAcc = $attempted > 0 ? round(($correct / $attempted) * 100, 1) : null;

            $maxScore = (float) $rRow['max_score'];
            $scoreObtained = (float) $rRow['score_obtained'];
            $scorePct = $maxScore > 0 ? round(($scoreObtained / $maxScore) * 100, 1) : 0.0;

            $title = trim((string) ($rRow['title'] ?? '')) ?: ('RISE ' . ucfirst((string) $rRow['rehearsal_type']) . ' Mock');
            $dateRaw = !empty($rRow['submitted_at']) ? (string) $rRow['submitted_at'] : (string) ($rRow['created_at'] ?? '');

            $reviewInfo = $this->deriveReviewStatusAndAction($autopsy, $items, $totalQ);

            $eligibleTests[] = [
                'attempt_key'              => $attemptKey,
                'source_type'              => 'rise_rehearsal',
                'checkpoint_attempt_id'    => null,
                'checkpoint_id'            => null,
                'checkpoint_version'       => null,
                'lesson_id'                => null,
                'score_id'                 => null,
                'rise_attempt_uid'         => $rUid,
                'is_aggregate_only'        => false,
                'is_self_reported'         => false,
                'source_content_available' => $hasRiseEntitlement,
                'restriction_reason'       => $hasRiseEntitlement ? null : 'Active RISE entitlement is required to view question-level rehearsal review.',
                'source_badge'             => 'RISE ' . strtoupper((string) ($rRow['exam_type'] ?? 'CBT')) . ' Rehearsal',
                'test_title'               => $title,
                'course_title'             => 'RISE CBT Exam-Hall',
                'lesson_title'             => $title,
                'attempt_number'           => 1,
                'attempt_date_iso'         => $dateRaw,
                'attempt_date_label'       => $this->formatDateLabel($dateRaw),
                'sort_ts'                  => $dateRaw !== '' ? (int) strtotime($dateRaw) : 0,
                'score_obtained'           => $scoreObtained,
                'max_marks'                => $maxScore,
                'score_display'            => $this->formatNumber($scoreObtained) . ' / ' . $this->formatNumber($maxScore),
                'score_percentage'         => $scorePct,
                'total_questions'          => $totalQ,
                'correct_count'            => $correct,
                'incorrect_count'          => $incorrect,
                'unattempted_count'        => $unattempted,
                'attempted_count'          => $attempted,
                'attempted_accuracy_pct'   => $attemptedAcc,
                'marking_scheme_label'     => '+4 / -1 JEE/NEET standard',
                'review_status'            => $reviewInfo['review_status'],
                'review_status_label'      => $reviewInfo['review_status_label'],
                'reviewed_questions_count' => $reviewInfo['reviewed_questions_count'],
                'current_step'             => $reviewInfo['current_step'],
                'primary_action_key'       => $reviewInfo['primary_action_key'],
                'primary_action_label'     => $reviewInfo['primary_action_label'],
                'follow_through'           => null,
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
            if (preg_match('/^rise_([a-zA-Z0-9_-]+)$/', $rawKey, $m)) {
                $uid = (string) $m[1];
                if ($uid === '') {
                    throw new InvalidArgumentException('Invalid RISE rehearsal attempt identifier.');
                }
                return [
                    'source_type' => 'rise_rehearsal',
                    'id'          => $uid,
                    'rise_uid'    => $uid,
                    'attempt_key' => 'rise_' . $uid,
                ];
            }
            throw new InvalidArgumentException('Invalid attempt_key format. Expected chk_{id}, score_{id}, or rise_{uid}.');
        }

        if (isset($params['rise_uid']) && $params['rise_uid'] !== '' && $params['rise_uid'] !== null) {
            $uid = sanitize_text_field((string)$params['rise_uid']);
            return [
                'source_type' => 'rise_rehearsal',
                'id'          => $uid,
                'rise_uid'    => $uid,
                'attempt_key' => 'rise_' . $uid,
            ];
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
        } elseif ($selector['source_type'] === 'rise_rehearsal') {
            $workspace = $this->buildRiseRehearsalWorkspace(
                $studentId,
                (string) $selector['id'],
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
     * Build workspace for a RISE Timed Rehearsal attempt (read-only from wp_cnm_rise_rehearsal_attempts).
     */
    protected function buildRiseRehearsalWorkspace(
        int $studentId,
        string $attemptUid,
        bool $isAdmin,
        array $plannerLookup,
        array $reassessLookup,
        array $reviewQueueLookup,
        array $rankRatings
    ): array {
        $tRise = $this->wpdb->prefix . 'cnm_rise_rehearsal_attempts';
        $row = $this->runCheckedDbRead('rise_rehearsal_attempt_detail', function () use ($tRise, $attemptUid) {
            return $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$tRise} WHERE attempt_uid = %s LIMIT 1",
                $attemptUid
            ), ARRAY_A);
        }, 'Unable to read RISE rehearsal attempt record');

        if (!$row) {
            throw new MockAutopsyConflictException('Rehearsal attempt not found.', 'attempt_not_found', [], 404);
        }

        if ((int) $row['student_id'] !== $studentId) {
            throw new MockAutopsyConflictException('Forbidden: you do not have access to this test attempt.', 'attempt_ownership_denied', [], 403);
        }

        if (!in_array((string) ($row['status'] ?? ''), ['submitted', 'expired', 'completed'], true)) {
            throw new InvalidArgumentException('Only submitted or completed test attempts can be analysed in Mock Autopsy.');
        }

        $hasRiseEntitlement = $isAdmin || ($this->entitlementRepo && $this->entitlementRepo->hasAccess($studentId, 'rise'));
        $sourceContentAvailable = $hasRiseEntitlement;
        $contentRestricted = !$sourceContentAvailable;
        $restrictionReason = $contentRestricted ? 'Active RISE program entitlement is required to view question prompts and worked solutions.' : null;

        $snapshotQuestions = !empty($row['questions_snapshot_json']) ? (json_decode((string) $row['questions_snapshot_json'], true) ?: []) : [];
        $answers = !empty($row['responses_json']) ? (json_decode((string) $row['responses_json'], true) ?: []) : (!empty($row['answers_json']) ? (json_decode((string) $row['answers_json'], true) ?: []) : []);
        $scoreSummary = !empty($row['score_summary_json']) ? (json_decode((string) $row['score_summary_json'], true) ?: []) : [];

        // Load saved autopsy if one exists
        $autopsiesData = $this->loadStudentAutopsiesReadOnly($studentId);
        $autopsy = $autopsiesData['by_rise'][$attemptUid] ?? null;
        if ($autopsy === null) {
            $autopsy = $this->loadAutopsyForRiseAttemptReadOnly($studentId, $attemptUid);
        }

        $savedItemsByQid = [];
        $savedItemsByRef = [];
        $savedItemsRaw = [];
        if ($autopsy !== null) {
            $savedItemsRaw = $this->loadAutopsyItemsByUidReadOnly($studentId, (string) $autopsy['autopsy_uid']);
            foreach ($savedItemsRaw as $it) {
                $qKey = (int) ($it['question_id'] ?? 0);
                if ($qKey > 0) {
                    $savedItemsByQid[$qKey] = $it;
                }
                $qRef = trim((string) ($it['question_ref'] ?? ''));
                if ($qRef !== '') {
                    $savedItemsByRef[strtoupper($qRef)] = $it;
                }
            }
        }

        $scheme = [
            'available'         => true,
            'label'             => 'Standard Marking (+4 / -1)',
            'correct_marks'     => 4.0,
            'incorrect_marks'   => -1.0,
            'unattempted_marks' => 0.0,
            'score_obtained'    => (float) $row['score_obtained'],
            'max_marks'         => (float) $row['max_score'],
        ];

        $questions = [];
        $filterSubjects = [];
        $filterDifficulties = [];
        $qIndex = 0;

        foreach ($snapshotQuestions as $sq) {
            $qIndex++;
            $qId = (int) ($sq['id'] ?? $qIndex);
            $userAns = $answers[$qId] ?? ($answers[(string) $qId] ?? ($answers[$qIndex - 1] ?? null));
            $userChoice = is_array($userAns)
                ? ($userAns['choice_id'] ?? ($userAns['selected_choice'] ?? ($userAns['user_choice'] ?? null)))
                : (is_string($userAns) ? $userAns : null);
            $correctChoice = (string) ($sq['correct_choice_id'] ?? '');

            $isUnattempted = ($userChoice === null || $userChoice === '' || (!empty($userAns['status']) && $userAns['status'] === 'unattempted'));
            $isCorrect = (!$isUnattempted && $userChoice === $correctChoice);
            $outcome = $isUnattempted ? 'unattempted' : ($isCorrect ? 'correct' : 'incorrect');

            $subj = trim((string) ($sq['subject'] ?? 'General'));
            $diff = 'medium';
            $difficultyKey = 'medium';
            $difficultyLabel = 'Medium';
            $topicLabel = $subj !== '' ? $subj : 'General';
            $topicFilterKey = sanitize_key($topicLabel);

            $filterDifficulties[$difficultyKey] = $difficultyLabel;
            $filterSubjects[$topicFilterKey] = $topicLabel;

            $savedItem = $savedItemsByQid[$qId] ?? ($savedItemsByRef['Q' . $qIndex] ?? null);

            $pts = $this->computeQuestionMarks($outcome, $scheme);
            $difficultyKey = 'medium';
            $difficultyLabel = 'Medium';
            $topicLabel = $subj;
            $topicFilterKey = sanitize_key($subj);
            $hasTiming = is_array($userAns) && isset($userAns['time_spent_seconds']);
            $timeSeconds = $hasTiming ? (int) $userAns['time_spent_seconds'] : null;
            $timingLabel = $hasTiming ? ($timeSeconds . 's') : 'Timing unavailable';
            $userAnswerLabel = $isUnattempted ? 'Unanswered' : ($userChoice ?? '—');
            $correctAnswerLabel = $sourceContentAvailable ? $correctChoice : 'Restricted';

            $isConfirmed = ($savedItem !== null && !empty($savedItem['is_classification_confirmed']));
            $savedCause = $savedItem !== null ? (string) ($savedItem['primary_cause'] ?? '') : '';
            $savedContrib = ($isConfirmed && !empty($savedItem['contributing_causes']))
                ? array_values(array_filter(array_map('trim', explode(',', (string) $savedItem['contributing_causes']))))
                : [];
            $isFlagged = ($savedItem !== null && !empty($savedItem['is_flagged_for_review']));
            $proposedCorrection = ($savedItem !== null && !empty($savedItem['proposed_correction_json']))
                ? (json_decode((string) $savedItem['proposed_correction_json'], true) ?: [])
                : [];

            $safeChoices = [];
            if ($sourceContentAvailable && !empty($sq['choices']) && is_array($sq['choices'])) {
                foreach ($sq['choices'] as $c) {
                    $safeChoices[] = [
                        'id'   => (string) ($c['id'] ?? ''),
                        'text' => (string) ($c['text'] ?? ''),
                    ];
                }
            }

            $questions[] = [
                'question_id'                 => $qId,
                'question_version'            => 1,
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
                'difficulty_tagged'           => true,
                'difficulty_key'              => $difficultyKey,
                'difficulty_label'            => $difficultyLabel,
                'topic_mapped'                => true,
                'subject_id'                  => null,
                'topic_id'                    => null,
                'sub_topic_id'                => null,
                'subject_name'                => $subj,
                'topic_name'                  => (string) ($sq['topic'] ?? ''),
                'sub_topic_name'              => '',
                'topic_label'                 => $topicLabel,
                'topic_filter_key'            => $topicFilterKey,
                'timing_available'            => $hasTiming,
                'time_spent_seconds'          => $timeSeconds,
                'timing_label'                => $timingLabel,
                'attempt_context'             => 'rehearsal',
                'attempt_context_label'       => 'Timed Rehearsal',
                'is_independent_success'      => $isCorrect,
                'content_restricted'          => $contentRestricted,
                'restriction_reason'          => $restrictionReason,
                'question_text'               => $sourceContentAvailable ? (string) ($sq['question_text'] ?? '') : '[Question text available with RISE entitlement]',
                'choices'                     => $safeChoices,
                'user_choice_id'              => $isUnattempted ? null : $userChoice,
                'user_answer_label'           => $userAnswerLabel,
                'correct_choice_id'           => $sourceContentAvailable ? $correctChoice : null,
                'correct_answer_label'        => $correctAnswerLabel,
                'explanation'                 => $sourceContentAvailable ? (string) ($sq['explanation'] ?? '') : '',
                'solution_released'           => $sourceContentAvailable,
                'review_status'               => $isConfirmed ? 'reviewed' : 'not_reviewed',
                'review_status_label'         => $isConfirmed ? 'Reviewed' : 'Not reviewed',
                'is_classification_confirmed' => $isConfirmed,
                'is_flagged_for_review'       => (bool) $isFlagged,
                'primary_cause'               => $savedCause,
                'primary_cause_label'         => $savedCause !== '' ? (self::CAUSE_LABELS[$savedCause] ?? $savedCause) : '',
                'contributing_causes'         => $savedContrib,
                'suggestion'                  => null,
                'note'                        => $savedItem !== null ? (string) ($savedItem['what_happened'] ?? '') : '',
                'proposed_correction_type'    => (string) ($proposedCorrection['action_type'] ?? ''),
                'proposed_correction_note'    => (string) ($proposedCorrection['custom_title'] ?? ($savedItem['corrective_action'] ?? '')),
                'doubt_url'                   => null,
                'review_item_uid'             => $savedItem['review_item_uid'] ?? null,
                'reassessment'                => null,
            ];
        }

        $maxScore = (float) $row['max_score'];
        $scoreObtained = (float) $row['score_obtained'];
        $scorePct = $maxScore > 0 ? round(($scoreObtained / $maxScore) * 100, 1) : 0.0;
        $totalQ = count($questions);
        $correctCount = (int) ($scoreSummary['correct_count'] ?? 0);
        $incorrectCount = (int) ($scoreSummary['incorrect_count'] ?? 0);
        $unattemptedCount = (int) ($scoreSummary['unattempted_count'] ?? max(0, $totalQ - $correctCount - $incorrectCount));
        $attemptedCount = $correctCount + $incorrectCount;
        $attemptedAcc = $attemptedCount > 0 ? round(($correctCount / $attemptedCount) * 100, 1) : null;

        $testTitle = trim((string) ($row['title'] ?? '')) ?: ('RISE ' . ucfirst((string) ($row['rehearsal_type'] ?? 'Mock')));
        $dateRaw = !empty($row['submitted_at']) ? (string) $row['submitted_at'] : (string) ($row['created_at'] ?? '');

        $reviewInfo = $this->deriveReviewStatusAndAction($autopsy, $savedItemsRaw, $totalQ);

        $historicalGapCounts = $this->loadHistoricalTopicConceptGapsReadOnly($studentId, (string) ($autopsy['autopsy_uid'] ?? ''));
        $lessonLinks = ['current_lesson' => null, 'concept_lesson' => null, 'practice_lesson' => null];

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

        $corrections = [];
        if ($autopsy !== null && !empty($autopsy['selected_corrections_json'])) {
            $dec = json_decode((string) $autopsy['selected_corrections_json'], true);
            if (is_array($dec)) {
                $corrections = $dec;
            }
        }

        $followThrough = $this->computeFollowThroughSummary(
            $autopsy,
            $savedItemsRaw,
            0,
            1,
            0,
            false,
            $plannerLookup,
            $reassessLookup,
            $corrections
        );

        return [
            'status'          => 'ok',
            'attempt'         => [
                'attempt_key'              => 'rise_' . $attemptUid,
                'source_type'              => 'rise_rehearsal',
                'rise_attempt_uid'         => $attemptUid,
                'checkpoint_attempt_id'    => null,
                'checkpoint_id'            => null,
                'checkpoint_version'       => 1,
                'lesson_id'                => null,
                'score_id'                 => null,
                'is_aggregate_only'        => false,
                'is_self_reported'         => false,
                'source_content_available' => $sourceContentAvailable,
                'content_restricted'       => $contentRestricted,
                'restriction_reason'       => $restrictionReason,
                'source_badge'             => 'RISE ' . strtoupper((string) ($row['exam_type'] ?? 'CBT')) . ' Rehearsal',
                'test_title'               => $testTitle,
                'course_title'             => 'RISE Timed Rehearsals',
                'lesson_title'             => $testTitle,
                'lesson_url'               => null,
                'attempt_number'           => 1,
                'attempt_date_iso'         => $dateRaw,
                'attempt_date_label'       => $this->formatDateLabel($dateRaw),
                'score_obtained'           => $scoreObtained,
                'max_marks'                => $maxScore,
                'score_display'            => $this->formatNumber($scoreObtained) . ' / ' . $this->formatNumber($maxScore),
                'score_percentage'         => $scorePct,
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
                    'independent_correct'     => $correctCount,
                    'assisted_correct'        => 0,
                    'solution_viewed_correct' => 0,
                ],
            ],
            'autopsy'         => [
                'autopsy_uid'              => $autopsy['autopsy_uid'] ?? null,
                'version'                  => $autopsy ? (int) ($autopsy['version'] ?? 1) : 0,
                'review_status'            => $reviewInfo['review_status'],
                'review_status_label'      => $reviewInfo['review_status_label'],
                'current_step'             => $reviewInfo['current_step'],
                'reviewed_questions_count' => $reviewInfo['reviewed_questions_count'],
                'notes'                    => (string) ($autopsy['notes'] ?? ''),
                'reviewed_at'              => $autopsy['reviewed_at'] ?? null,
                'updated_at'               => $autopsy['updated_at'] ?? null,
                'pending_operation'        => null,
            ],
            'filters_meta'    => [
                'counts' => [
                    'all'         => $totalQ,
                    'incorrect'   => $incorrectCount,
                    'unattempted' => $unattemptedCount,
                    'correct'     => $correctCount,
                    'flagged'     => count(array_filter($questions, static fn(array $q): bool => !empty($q['is_flagged_for_review']))),
                ],
                'difficulties' => $filterDifficulties,
                'topics'       => $filterSubjects,
            ],
            'questions'       => $questions,
            'insights'        => $insights,
            'corrections'     => $corrections,
            'planner_context' => $plannerLookup['context'] ?? ['active_week_key' => ''],
            'follow_through'  => $followThrough,
        ];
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
        $chkVersion = $this->resolveAttemptCheckpointVersion($row, $snapshot);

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

            $qVer = $this->resolveAttemptQuestionVersion($row, $snapshot, $sq);
            $rqUid = "rq_chk_{$studentId}_{$checkpointId}_q{$qId}_v{$qVer}";
            if (strlen($rqUid) > 64) {
                $rqUid = substr($rqUid, 0, 64);
            }
            $linkedReassess = $reassessLookup['by_chk_ver_q'][$checkpointId . ':' . $qVer . ':' . $qId] ?? null;
            $linkedReviewItem = $reviewQueueLookup[$rqUid] ?? null;

            $doubtUrl = (!$contentRestricted && $lessonId > 0)
                ? site_url("/dashboard/courses/lesson/{$lessonId}?tab=doubts&question_id={$qId}&return_to=mock_autopsy")
                : null;

            $questions[] = [
                'question_id'                 => $qId,
                'question_version'            => $qVer,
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
                    'id'               => (int) $linkedReassess['id'],
                    'question_version' => (int) ($linkedReassess['question_version'] ?? $qVer),
                    'status'           => (string) $linkedReassess['status'],
                    'due_date'         => (string) $linkedReassess['due_date'],
                    'attempts_count'   => (int) ($linkedReassess['attempts_count'] ?? 0),
                    'last_mode'        => (string) ($linkedReassess['last_mode'] ?? 'independent'),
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
        $pendingOpSummary = $this->buildPendingOperationSummary($autopsy, $plannerLookup, $reviewQueueLookup, $studentId, $checkpointId, $chkVersion);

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
            $reassessLookup,
            $contentRestricted
        );

        $followThrough = $this->computeFollowThroughSummary(
            $autopsy,
            $savedItemsRaw,
            $checkpointId,
            $chkVersion,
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
                'notes'                    => $pendingOpSummary !== null && $pendingOpSummary['requested_notes'] !== null
                    ? (string) $pendingOpSummary['requested_notes']
                    : ($autopsy !== null ? (string) ($autopsy['notes'] ?? '') : ''),
                'reviewed_at'              => $autopsy['reviewed_at'] ?? null,
                'updated_at'               => $autopsy['updated_at'] ?? null,
                'pending_operation'        => $pendingOpSummary,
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

        $pendingOpSummary = $this->buildPendingOperationSummary($autopsy, $plannerLookup, $reviewQueueLookup, $studentId, 0, 1);

        $followThrough = $this->computeFollowThroughSummary(
            $autopsy,
            $savedItemsRaw,
            0,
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
                'notes'                    => $pendingOpSummary !== null && $pendingOpSummary['requested_notes'] !== null
                    ? (string) $pendingOpSummary['requested_notes']
                    : ($autopsy !== null ? (string) ($autopsy['notes'] ?? '') : ''),
                'reviewed_at'              => $autopsy['reviewed_at'] ?? null,
                'updated_at'               => $autopsy['updated_at'] ?? null,
                'pending_operation'        => $pendingOpSummary,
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
        array $reassessLookup,
        bool $contentRestricted = false
    ): array {
        $savedDraftMap = [];
        $savedDraftByQuestionId = [];
        if ($autopsy !== null && !empty($autopsy['selected_corrections_json'])) {
            $decoded = json_decode((string) $autopsy['selected_corrections_json'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $dItem) {
                    if (!is_array($dItem) || empty($dItem['correction_uid'])) {
                        continue;
                    }
                    $uid = (string) $dItem['correction_uid'];
                    $savedDraftMap[$uid] = $dItem;
                    if (empty($dItem['is_custom']) && !empty($dItem['question_id'])) {
                        $savedDraftByQuestionId[(int) $dItem['question_id']] = $dItem;
                    }
                }
            }
        }

        $pendingOp = $this->findInProgressApplyOperation($autopsy);
        $pendingCreatedUids = [];
        if ($pendingOp !== null) {
            foreach (($pendingOp['entry']['progress']['created_tasks'] ?? []) as $pUid => $pMeta) {
                $pendingCreatedUids[(string) $pUid] = true;
            }
            foreach (($pendingOp['entry']['progress']['updated_tasks'] ?? []) as $pUid => $pMeta) {
                $pendingCreatedUids[(string) $pUid] = true;
            }
            foreach (($pendingOp['entry']['planned_task_uids'] ?? []) as $pUid) {
                if (isset($plannerLookup['by_autopsy_uid'][(string) $pUid])) {
                    $pendingCreatedUids[(string) $pUid] = true;
                }
            }
            foreach (($pendingOp['entry']['requested_corrections'] ?? []) as $reqCor) {
                if (is_array($reqCor) && !empty($reqCor['correction_uid'])) {
                    $uid = (string) $reqCor['correction_uid'];
                    $savedDraftMap[$uid] = $reqCor;
                    if (empty($reqCor['is_custom']) && !empty($reqCor['question_id'])) {
                        $savedDraftByQuestionId[(int) $reqCor['question_id']] = $reqCor;
                    }
                }
            }
        }

        $questionsById = [];
        foreach ($questions as $qRow) {
            $questionsById[(int) $qRow['question_id']] = $qRow;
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
            $qVer = (int) ($q['question_version'] ?? $chkVersion);
            $qRef = (string) $q['question_ref'];
            $qRestricted = $contentRestricted || !empty($q['content_restricted']);
            $cause = !empty($q['is_classification_confirmed']) ? (string) ($q['primary_cause'] ?? '') : '';
            $causeLabel = $cause !== '' ? (self::CAUSE_LABELS[$cause] ?? $cause) : 'Unclassified mistake';
            $topicLabel = !empty($q['topic_mapped']) ? (string) $q['topic_label'] : 'Topic not mapped';
            $subjectName = ($q['subject_name'] ?? '') !== 'Subject not mapped' ? (string) $q['subject_name'] : 'General';

            // Choose primary suggested action type from saved draft override, proposed_correction_type, or confirmed cause
            $preferredType = '';
            if (isset($savedDraftByQuestionId[$qId]['action_type']) && isset(self::CORRECTION_ACTION_TYPES[(string) $savedDraftByQuestionId[$qId]['action_type']])) {
                $preferredType = (string) $savedDraftByQuestionId[$qId]['action_type'];
            }
            if ($preferredType === '') {
                $preferredType = trim((string) ($q['proposed_correction_type'] ?? ''));
            }
            if ($preferredType === '' || !isset(self::CORRECTION_ACTION_TYPES[$preferredType])) {
                $preferredType = match ($cause) {
                    'Concept gap', 'Not studied yet', 'Recall gap' => 'revisit_concept_lesson',
                    'Method or application'                        => 'targeted_independent_practice',
                    'Calculation or algebra', 'Misread question'   => 'calculation_or_reading_drill',
                    'Time allocation', 'Guessing or selection'     => 'rework_without_solution',
                    default                                        => 'rework_without_solution',
                };
            }

            $correctionUid = sprintf('cor_chk_%d_q%d_%s', $attemptId, $qId, $preferredType);
            $resourceInfo = $this->resolveCorrectionResource($preferredType, $lessonId, $qId, $topicLabel, $lessonLinks, $qRestricted);
            $meta = self::CORRECTION_ACTION_TYPES[$preferredType];

            $defaultTitle = $this->buildDefaultCorrectionTitle($preferredType, $topicLabel, $qRef, $testTitle, $resourceInfo);
            if (!empty($q['proposed_correction_note'])) {
                $defaultTitle = (string) $q['proposed_correction_note'];
            }

            $whySuggested = $cause !== ''
                ? sprintf('%s (%s) classified as "%s".', $qRef, $topicLabel, $causeLabel)
                : sprintf('%s (%s) was %s%s.', $qRef, $topicLabel, strtolower((string) $q['outcome_label']), $isAssisted ? ' with assistance' : '');

            $hydrated = $this->hydrateCorrectionProposal(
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
                ($outcome !== 'correct') && !$qRestricted,
                (int) $meta['default_minutes'],
                $todayStr,
                $resourceInfo,
                $savedDraftMap[$correctionUid] ?? null,
                $plannerLookup,
                $reviewQueueLookup,
                $reassessLookup,
                $studentId,
                $checkpointId,
                $qVer
            );
            $hydrated['partially_committed'] = isset($pendingCreatedUids[$correctionUid]);
            $proposals[$correctionUid] = $hydrated;
        }

        // Add student-defined custom actions or additional authoritative question-linked proposals saved in draft
        $customPattern = '/^cor_chk_' . $attemptId . '_custom_[A-Za-z0-9_\-]{1,48}$/';
        foreach ($savedDraftMap as $uid => $dItem) {
            if (isset($proposals[$uid])) {
                continue;
            }
            $aType = (string) ($dItem['action_type'] ?? 'rework_without_solution');
            if (!isset(self::CORRECTION_ACTION_TYPES[$aType])) {
                $aType = 'rework_without_solution';
            }

            if (!empty($dItem['is_custom'])) {
                if (!preg_match($customPattern, (string) $uid)) {
                    continue;
                }
                $customDraft = $dItem;
                $customDraft['is_custom'] = true;
                $customDraft['enqueue_revision'] = false;
                $hydrated = $this->hydrateCorrectionProposal(
                    (string) $uid,
                    $aType,
                    (string) ($dItem['title'] ?? self::CORRECTION_ACTION_TYPES[$aType]['label']),
                    (string) ($dItem['why_suggested'] ?? 'Student-defined correction added during Mock Autopsy.'),
                    $testTitle . ' · Student-defined action',
                    'General',
                    'Student-defined action',
                    null,
                    null,
                    null,
                    'Custom',
                    false,
                    (int) (self::CORRECTION_ACTION_TYPES[$aType]['default_minutes'] ?? 25),
                    $todayStr,
                    [
                        'is_mapped'       => false,
                        'resource_label'  => 'Student-defined action',
                        'destination_url' => null,
                        'lesson_id'       => null,
                    ],
                    $customDraft,
                    $plannerLookup,
                    $reviewQueueLookup,
                    $reassessLookup,
                    $studentId,
                    0,
                    $chkVersion
                );
                $hydrated['partially_committed'] = isset($pendingCreatedUids[(string) $uid]);
                $proposals[(string) $uid] = $hydrated;
                continue;
            }

            // Question-linked saved draft item: strictly resolve from authoritative attempt snapshot questions
            $qId = !empty($dItem['question_id']) ? (int) $dItem['question_id'] : 0;
            if ($qId <= 0 || !isset($questionsById[$qId])) {
                continue;
            }
            $expectedUid = sprintf('cor_chk_%d_q%d_%s', $attemptId, $qId, $aType);
            if ((string) $uid !== $expectedUid) {
                continue;
            }
            $qAuth = $questionsById[$qId];
            $qVer = (int) ($qAuth['question_version'] ?? $chkVersion);
            $qRef = (string) $qAuth['question_ref'];
            $qRestricted = $contentRestricted || !empty($qAuth['content_restricted']);
            $topicLbl = !empty($qAuth['topic_mapped']) ? (string) $qAuth['topic_label'] : 'Topic not mapped';
            $subjName = ($qAuth['subject_name'] ?? '') !== 'Subject not mapped' ? (string) $qAuth['subject_name'] : 'General';
            $resInfo = $this->resolveCorrectionResource($aType, $lessonId, $qId, $topicLbl, $lessonLinks, $qRestricted);

            $hydrated = $this->hydrateCorrectionProposal(
                (string) $uid,
                $aType,
                (string) ($dItem['title'] ?? self::CORRECTION_ACTION_TYPES[$aType]['label']),
                (string) ($dItem['why_suggested'] ?? 'Added by student during Mock Autopsy review.'),
                sprintf('%s · %s · %s', $testTitle, $qRef, $topicLbl),
                $subjName,
                $topicLbl !== 'Topic not mapped' ? $topicLbl : $testTitle,
                $qAuth['topic_id'] ? (int) $qAuth['topic_id'] : null,
                $qAuth['sub_topic_id'] ? (int) $qAuth['sub_topic_id'] : null,
                $qId,
                $qRef,
                ((string) $qAuth['outcome'] !== 'correct') && !$qRestricted,
                (int) (self::CORRECTION_ACTION_TYPES[$aType]['default_minutes'] ?? 25),
                $todayStr,
                $resInfo,
                $dItem,
                $plannerLookup,
                $reviewQueueLookup,
                $reassessLookup,
                $studentId,
                $checkpointId,
                $qVer
            );
            $hydrated['partially_committed'] = isset($pendingCreatedUids[(string) $uid]);
            $proposals[(string) $uid] = $hydrated;
        }

        // Also surface any previously linked planner tasks for this attempt whose correction_uid wasn't in current proposals
        $prefix = 'cor_chk_' . $attemptId . '_';
        foreach ($plannerLookup['by_autopsy_uid'] as $aUid => $linkedTask) {
            if (str_starts_with((string) $aUid, $prefix) && !isset($proposals[$aUid])) {
                $isCustomUid = str_contains((string) $aUid, '_custom_');
                $hydrated = $this->hydrateCorrectionProposal(
                    (string) $aUid,
                    'rework_without_solution',
                    (string) ($linkedTask['title'] ?? 'Planned correction task'),
                    'Previously added to your canonical study plan from this test analysis.',
                    $isCustomUid ? ($testTitle . ' · Student-defined action') : $testTitle,
                    $isCustomUid ? 'General' : (string) ($linkedTask['subject'] ?? 'General'),
                    $isCustomUid ? 'Student-defined action' : (string) ($linkedTask['chapter'] ?? $testTitle),
                    $isCustomUid ? null : ($linkedTask['topic_id'] ?? null),
                    $isCustomUid ? null : ($linkedTask['sub_topic_id'] ?? null),
                    null,
                    $isCustomUid ? 'Custom' : 'Linked',
                    false,
                    (int) ($linkedTask['duration'] ?? 25),
                    $todayStr,
                    [
                        'is_mapped'        => !$isCustomUid && !$contentRestricted && !empty($linkedTask['source_url']),
                        'resource_label'   => (!$isCustomUid && !$contentRestricted && !empty($linkedTask['source_url'])) ? 'Mapped course lesson' : 'Student-defined action',
                        'destination_url'  => (!$isCustomUid && !$contentRestricted) ? ($linkedTask['source_url'] ?? null) : null,
                        'lesson_id'        => (!$isCustomUid && !$contentRestricted) ? ($linkedTask['source_id'] ?? null) : null,
                    ],
                    $isCustomUid ? ['is_custom' => true] : null,
                    $plannerLookup,
                    $reviewQueueLookup,
                    $reassessLookup,
                    $studentId,
                    $checkpointId,
                    $chkVersion
                );
                $hydrated['partially_committed'] = isset($pendingCreatedUids[(string) $aUid]);
                $proposals[$aUid] = $hydrated;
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

        $pendingOp = $this->findInProgressApplyOperation($autopsy);
        $pendingCreatedUids = [];
        if ($pendingOp !== null) {
            foreach (($pendingOp['entry']['progress']['created_tasks'] ?? []) as $pUid => $pMeta) {
                $pendingCreatedUids[(string) $pUid] = true;
            }
            foreach (($pendingOp['entry']['requested_corrections'] ?? []) as $reqCor) {
                if (is_array($reqCor) && !empty($reqCor['correction_uid'])) {
                    $savedDraftMap[(string) $reqCor['correction_uid']] = $reqCor;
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

            $hydrated = $this->hydrateCorrectionProposal(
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
                ['by_chk_ver_q' => []],
                $studentId,
                0,
                1
            );
            $hydrated['partially_committed'] = isset($pendingCreatedUids[$cUid]);
            $proposals[$cUid] = $hydrated;
        }

        if (empty($proposals)) {
            $cUid = 'cor_score_' . $scoreId . '_general';
            $hydrated = $this->hydrateCorrectionProposal(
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
                ['by_chk_ver_q' => []],
                $studentId,
                0,
                1
            );
            $hydrated['partially_committed'] = isset($pendingCreatedUids[$cUid]);
            $proposals[$cUid] = $hydrated;
        }

        $customPattern = '/^cor_score_' . $scoreId . '_custom_[A-Za-z0-9_\-]{1,48}$/';
        foreach ($savedDraftMap as $uid => $dItem) {
            if (isset($proposals[$uid])) {
                continue;
            }
            if (empty($dItem['is_custom']) || !preg_match($customPattern, (string) $uid)) {
                continue;
            }
            $aType = isset(self::CORRECTION_ACTION_TYPES[$dItem['action_type'] ?? '']) ? (string) $dItem['action_type'] : 'targeted_independent_practice';
            $customDraft = $dItem;
            $customDraft['is_custom'] = true;
            $customDraft['enqueue_revision'] = false;
            $hydrated = $this->hydrateCorrectionProposal(
                (string) $uid,
                $aType,
                (string) ($dItem['title'] ?? 'Student-defined correction'),
                'Student-defined correction added during reflection.',
                $testTitle . ' · Student-defined action',
                'General',
                'Student-defined action',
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
                $customDraft,
                $plannerLookup,
                $reviewQueueLookup,
                ['by_chk_ver_q' => []],
                $studentId,
                0,
                1
            );
            $hydrated['partially_committed'] = isset($pendingCreatedUids[(string) $uid]);
            $proposals[(string) $uid] = $hydrated;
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
                : ($selector['source_type'] === 'rise_rehearsal'
                    ? $this->loadAutopsyForRiseAttemptReadOnly($studentId, (string) ($selector['rise_uid'] ?? $selector['id']))
                    : $this->loadAutopsyForScoreIdReadOnly($studentId, $selector['id']));

            // 1. Check idempotent action_ledger_json BEFORE expected_version check so lost-response retries succeed cleanly
            $replay = $this->checkAutopsyActionLedger($studentId, $autopsy, $actionId, $payloadHash, $selector);
            if ($replay !== null) {
                return $replay;
            }

            $pendingApply = $this->findInProgressApplyOperation($autopsy);
            if ($pendingApply !== null) {
                throw new MockAutopsyConflictException(
                    'A previous correction save was interrupted mid-operation. Complete or reconcile that pending save before editing question classifications.',
                    'partial_commit_reconciliation_required',
                    [
                        'pending_action_id' => $pendingApply['action_id'],
                        'current_version'   => $autopsy !== null ? (int) $autopsy['version'] : 0,
                        'workspace'         => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key']]),
                    ],
                    409
                );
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

                    $rowData = [
                        'autopsy_uid'           => $autopsyUid,
                        'student_id'            => $studentId,
                        'score_id'              => $selector['source_type'] === 'test_score' ? $selector['id'] : null,
                        'source_type'           => $selector['source_type'],
                        'checkpoint_attempt_id' => $selector['source_type'] === 'checkpoint_attempt' ? $selector['id'] : null,
                        'status'                => 'in_progress',
                        'current_step'          => 1,
                        'notes'                 => $selector['source_type'] === 'rise_rehearsal' ? ('rise_' . ($selector['rise_uid'] ?? $selector['id'])) : '',
                        'action_ledger_json'    => wp_json_encode($ledger),
                        'version'               => $nextVersion,
                        'is_test_fixture'       => $isFixture,
                        'created_at'            => $now,
                        'updated_at'            => $now,
                    ];
                    if ($selector['source_type'] === 'rise_rehearsal' && $this->hasRiseAttemptUidColumn()) {
                        $rowData['rise_attempt_uid'] = (string) ($selector['rise_uid'] ?? $selector['id']);
                    }
                    $ins = $this->wpdb->insert($tAutopsies, $rowData);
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
                if (in_array($selector['source_type'], ['checkpoint_attempt', 'rise_rehearsal'], true)) {
                    $existingItem = $this->wpdb->get_row($this->wpdb->prepare(
                        "SELECT * FROM {$tItems} WHERE autopsy_uid = %s AND question_id = %d LIMIT 1",
                        $autopsyUid,
                        $questionId
                    ), ARRAY_A);
                }
                if ($existingItem === null && !empty($attemptCtx['question_ref'])) {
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
                        'question_id'           => in_array($selector['source_type'], ['checkpoint_attempt', 'rise_rehearsal'], true) ? $questionId : null,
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
    public function saveDraftState(int $studentId, array $payload, bool $isAdmin = false): array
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

        $rawNormalizedCorrections = null;
        if (array_key_exists('corrections', $payload) && is_array($payload['corrections'])) {
            $rawNormalizedCorrections = $this->validateAndNormalizeCorrectionsInput($payload['corrections'], false);
        }

        return $this->withStudentAutopsyLock($studentId, function () use (
            $studentId,
            $actionId,
            $selector,
            $expectedVersion,
            $step,
            $notes,
            $rawNormalizedCorrections,
            $isAdmin
        ): array {
            if (isset($this->simulatedFailures['write'])) {
                throw new RuntimeException($this->simulatedFailures['write']);
            }

            // Ensure attempt exists, belongs to student, is completed, and resolve authoritative provenance before any writes
            $attemptCtx = $this->loadAuthoritativeAttemptProvenanceContext($studentId, $selector, $isAdmin);
            $sanitizedCorrections = null;
            if ($rawNormalizedCorrections !== null) {
                $sanitizedCorrections = $this->resolveAndValidateCorrectionsProvenanceFromContext(
                    $studentId,
                    $selector,
                    $attemptCtx,
                    $rawNormalizedCorrections,
                    $isAdmin,
                    false
                );
            }

            $hashData = [
                'op'           => 'save_draft',
                'attempt_key'  => $selector['attempt_key'],
                'current_step' => $step,
                'notes'        => $notes,
                'corrections'  => $sanitizedCorrections,
            ];
            $payloadHash = hash('sha256', (string) wp_json_encode($hashData));

            $autopsy = $selector['source_type'] === 'checkpoint_attempt'
                ? $this->loadAutopsyForCheckpointAttemptReadOnly($studentId, $selector['id'])
                : ($selector['source_type'] === 'rise_rehearsal'
                    ? $this->loadAutopsyForRiseAttemptReadOnly($studentId, (string) ($selector['rise_uid'] ?? $selector['id']))
                    : $this->loadAutopsyForScoreIdReadOnly($studentId, $selector['id']));

            $replay = $this->checkAutopsyActionLedger($studentId, $autopsy, $actionId, $payloadHash, $selector, $isAdmin);
            if ($replay !== null) {
                return $replay;
            }

            $pendingApply = $this->findInProgressApplyOperation($autopsy);
            if ($pendingApply !== null) {
                $plannerLookupForErr = $this->loadPlannerTasksLookupReadOnly($studentId);
                throw new MockAutopsyConflictException(
                    'A previous correction save was interrupted mid-operation. Complete or reconcile that pending save before saving new draft changes.',
                    'partial_commit_reconciliation_required',
                    $this->buildPartialReconciliationContext($studentId, $selector, $autopsy, $pendingApply, $plannerLookupForErr, $attemptCtx, $isAdmin),
                    409
                );
            }

            $currentVersion = $autopsy !== null ? (int) $autopsy['version'] : 0;
            if ($expectedVersion !== $currentVersion) {
                throw new MockAutopsyConflictException(
                    'This analysis draft changed in another tab or window. Latest saved state loaded.',
                    'version_conflict',
                    [
                        'current_version' => $currentVersion,
                        'workspace'       => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key'], 'is_admin' => $isAdmin]),
                    ],
                    409
                );
            }

            // Never persist draft details claiming an already-linked planner task has edited fields that were not applied
            if ($sanitizedCorrections !== null) {
                $plannerLookup = $this->loadPlannerTasksLookupReadOnly($studentId);
                $sanitizedCorrections = $this->syncCorrectionsWithLivePlanner($sanitizedCorrections, $plannerLookup['by_autopsy_uid']);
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
                        'state'             => 'completed',
                        'payload_hash'      => $payloadHash,
                        'version'           => $nextVersion,
                        'committed_at'      => $now,
                        'committed_summary' => ['current_step' => $step, 'notes' => $notes ?? ''],
                    ],
                ];
                $rowData = [
                    'autopsy_uid'               => $autopsyUid,
                    'student_id'                => $studentId,
                    'score_id'                  => $selector['source_type'] === 'test_score' ? $selector['id'] : null,
                    'source_type'               => $selector['source_type'],
                    'checkpoint_attempt_id'     => $selector['source_type'] === 'checkpoint_attempt' ? $selector['id'] : null,
                    'status'                    => 'in_progress',
                    'current_step'              => $step,
                    'notes'                     => $notes !== null ? $notes : ($selector['source_type'] === 'rise_rehearsal' ? ('rise_' . ($selector['rise_uid'] ?? $selector['id'])) : ''),
                    'selected_corrections_json' => $sanitizedCorrections !== null ? wp_json_encode($sanitizedCorrections) : null,
                    'action_ledger_json'        => wp_json_encode($ledger),
                    'version'                   => $nextVersion,
                    'is_test_fixture'           => $isFixture,
                    'created_at'                => $now,
                    'updated_at'                => $now,
                ];
                if ($selector['source_type'] === 'rise_rehearsal' && $this->hasRiseAttemptUidColumn()) {
                    $rowData['rise_attempt_uid'] = (string) ($selector['rise_uid'] ?? $selector['id']);
                }
                $ins = $this->wpdb->insert($tAutopsies, $rowData);
                if ($ins === false) {
                    throw new RuntimeException('Failed to create Mock Autopsy draft: ' . $this->wpdb->last_error);
                }
            } else {
                $nextVersion = $currentVersion + 1;
                $ledger = $this->decodeActionLedger($autopsy);
                $ledger[$actionId] = [
                    'op'                => 'save_draft',
                    'state'             => 'completed',
                    'payload_hash'      => $payloadHash,
                    'version'           => $nextVersion,
                    'committed_at'      => $now,
                    'committed_summary' => [
                        'current_step' => $step,
                        'notes'        => $notes !== null ? $notes : (string) ($autopsy['notes'] ?? ''),
                    ],
                ];
                $ledger = $this->trimCompletedLedgerEntries($ledger);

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
                'workspace'         => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key'], 'is_admin' => $isAdmin]),
            ];
        });
    }

    /**
     * Step 3: Publish selected corrections idempotently into canonical `power_planner`
     * (dated or unscheduled, timed or untimed), optionally link student-confirmed items
     * to Revision Queue / Reassessment, and complete the analysis (including when 0 tasks are selected).
     *
     * Binds `action_id` to its immutable request via a durable `in_progress` operation record
     * before planner/revision side effects so interrupted partial commits are honestly represented,
     * safely resumable on identical retries, and explicitly reconcilable on edited retries without
     * wrapping transaction-owning services in nested SQL transactions.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function applyCorrectionsAndComplete(int $studentId, array $payload, bool $isAdmin = false): array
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

        $reconcileActionId = isset($payload['reconcile_action_id']) ? trim(sanitize_text_field((string) $payload['reconcile_action_id'])) : '';
        $reconcileResolution = isset($payload['reconcile_resolution']) ? strtolower(trim(sanitize_text_field((string) $payload['reconcile_resolution']))) : '';
        if ($reconcileResolution !== '' && !in_array($reconcileResolution, ['apply_edits', 'keep_committed'], true)) {
            throw new InvalidArgumentException('Invalid reconcile_resolution. Expected apply_edits or keep_committed.');
        }

        return $this->withStudentAutopsyLock($studentId, function () use (
            $studentId,
            $actionId,
            $selector,
            $expectedVersion,
            $expectedPlannerRevision,
            $completeAnalysis,
            $notes,
            $normalizedCorrections,
            $reconcileActionId,
            $reconcileResolution,
            $isAdmin
        ): array {
            if (isset($this->simulatedFailures['write'])) {
                throw new RuntimeException($this->simulatedFailures['write']);
            }

            // 1. Validate attempt ownership, completion, and server-side provenance BEFORE any writes
            $attemptCtx = $this->loadAuthoritativeAttemptProvenanceContext($studentId, $selector, $isAdmin);
            $resolvedCorrections = $this->resolveAndValidateCorrectionsProvenanceFromContext(
                $studentId,
                $selector,
                $attemptCtx,
                $normalizedCorrections,
                $isAdmin,
                true
            );

            $hashData = [
                'op'                => 'apply_corrections',
                'attempt_key'       => $selector['attempt_key'],
                'complete_analysis' => $completeAnalysis ? 1 : 0,
                'notes'             => $notes,
                'corrections'       => $resolvedCorrections,
            ];
            $payloadHash = hash('sha256', (string) wp_json_encode($hashData));

            $autopsy = $selector['source_type'] === 'checkpoint_attempt'
                ? $this->loadAutopsyForCheckpointAttemptReadOnly($studentId, $selector['id'])
                : ($selector['source_type'] === 'rise_rehearsal'
                    ? $this->loadAutopsyForRiseAttemptReadOnly($studentId, (string) ($selector['rise_uid'] ?? $selector['id']))
                    : $this->loadAutopsyForScoreIdReadOnly($studentId, $selector['id']));

            $currentVersion = $autopsy !== null ? (int) $autopsy['version'] : 0;
            $ledger = $this->decodeActionLedger($autopsy);
            $pendingOp = $this->findInProgressApplyOperation($autopsy);

            // 2. Check completed action_ledger_json entries first for idempotent replay or post-commit edit detection
            $replay = $this->checkAutopsyActionLedger($studentId, $autopsy, $actionId, $payloadHash, $selector, $isAdmin);
            if ($replay !== null) {
                return $replay;
            }

            $plannerLookup = $this->loadPlannerTasksLookupReadOnly($studentId);
            $currentPlannerRevision = (int) $plannerLookup['revision'];

            $isFixture = !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true)) ? 1 : 0;
            $now = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');

            $resumingInProgress = false;
            $allowLinkedTaskUpdates = ($reconcileResolution === 'apply_edits');
            $effectiveOpActionId = $actionId;
            $effectivePayloadHash = $payloadHash;
            $effectiveComplete = $completeAnalysis;
            $effectiveNotes = $notes;
            $effectiveCorrections = $resolvedCorrections;
            $supersededCreatedUids = [];
            $priorProgress = [
                'created_tasks'   => [],
                'updated_tasks'   => [],
                'deleted_tasks'   => [],
                'revision_linked' => [],
            ];

            // 3. Reconcile or resume if a durable in_progress operation exists
            if ($pendingOp !== null) {
                $pActId = (string) $pendingOp['action_id'];
                $pEntry = $pendingOp['entry'];
                $pHash = (string) ($pEntry['payload_hash'] ?? '');

                if ($actionId === $pActId) {
                    if ($pHash !== '' && hash_equals($pHash, $payloadHash) && $reconcileResolution === '') {
                        if ($expectedVersion !== $currentVersion) {
                            throw new MockAutopsyConflictException(
                                'This analysis version changed while recovering your pending save. Review the latest saved state before retrying.',
                                'version_conflict',
                                [
                                    'current_version' => $currentVersion,
                                    'workspace'       => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key'], 'is_admin' => $isAdmin]),
                                ],
                                409
                            );
                        }
                        $resumingInProgress = true;
                        $effectiveComplete = !empty($pEntry['requested_complete']);
                        $effectiveNotes = array_key_exists('requested_notes', $pEntry) ? $pEntry['requested_notes'] : $notes;
                        $effectiveCorrections = is_array($pEntry['requested_corrections'] ?? null)
                            ? $pEntry['requested_corrections']
                            : $resolvedCorrections;
                        $priorProgress = array_merge($priorProgress, is_array($pEntry['progress'] ?? null) ? $pEntry['progress'] : []);
                    } else {
                        if ($reconcileResolution === 'apply_edits') {
                            throw new InvalidArgumentException('A fresh action_id is required when reconciling a partial commit with edited content.');
                        }
                        throw new MockAutopsyConflictException(
                            'Your earlier correction commit made partial progress with different details. Explicitly reconcile whether to keep the committed details or apply your edited details.',
                            'partial_commit_reconciliation_required',
                            $this->buildPartialReconciliationContext($studentId, $selector, $autopsy, $pendingOp, $plannerLookup, $attemptCtx, $isAdmin),
                            409
                        );
                    }
                } else {
                    if ($reconcileActionId !== $pActId || !in_array($reconcileResolution, ['apply_edits', 'keep_committed'], true)) {
                        throw new MockAutopsyConflictException(
                            'An earlier correction commit was interrupted after partial progress. Explicitly reconcile whether to keep the committed details or apply your edited details.',
                            'partial_commit_reconciliation_required',
                            $this->buildPartialReconciliationContext($studentId, $selector, $autopsy, $pendingOp, $plannerLookup, $attemptCtx, $isAdmin),
                            409
                        );
                    }
                    if ($expectedVersion !== $currentVersion) {
                        throw new MockAutopsyConflictException(
                            'This analysis was updated in another tab. Review the latest saved state before reconciling.',
                            'version_conflict',
                            [
                                'current_version' => $currentVersion,
                                'workspace'       => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key'], 'is_admin' => $isAdmin]),
                            ],
                            409
                        );
                    }

                    if ($reconcileResolution === 'keep_committed') {
                        // Resume & finish the bound original operation without applying unconfirmed edits
                        $resumingInProgress = true;
                        $effectiveOpActionId = $pActId;
                        $effectivePayloadHash = $pHash;
                        $effectiveComplete = !empty($pEntry['requested_complete']);
                        $effectiveNotes = array_key_exists('requested_notes', $pEntry) ? $pEntry['requested_notes'] : null;
                        $effectiveCorrections = is_array($pEntry['requested_corrections'] ?? null)
                            ? $pEntry['requested_corrections']
                            : $resolvedCorrections;
                        $priorProgress = array_merge($priorProgress, is_array($pEntry['progress'] ?? null) ? $pEntry['progress'] : []);
                    } else {
                        // 'apply_edits': mark superseded operation and bind new action_id to the reconciled request
                        $ledger[$pActId]['state'] = 'reconciled_superseded';
                        $ledger[$pActId]['superseded_by'] = $actionId;
                        $ledger[$pActId]['reconciled_at'] = $now;
                        $createdByOld = is_array($pEntry['progress']['created_tasks'] ?? null)
                            ? array_keys($pEntry['progress']['created_tasks'])
                            : [];
                        $plannedByOld = is_array($pEntry['planned_task_uids'] ?? null)
                            ? $pEntry['planned_task_uids']
                            : [];
                        foreach (array_unique(array_merge($createdByOld, $plannedByOld)) as $oldUid) {
                            if (isset($plannerLookup['by_autopsy_uid'][(string) $oldUid])) {
                                $supersededCreatedUids[] = (string) $oldUid;
                            }
                        }
                        $allowLinkedTaskUpdates = true;
                    }
                }
            } else {
                // 4. Standard expected_version concurrency guard when no partial operation is pending
                if ($expectedVersion !== $currentVersion) {
                    throw new MockAutopsyConflictException(
                        'This analysis was modified in another tab. Review the latest saved state before applying corrections.',
                        'version_conflict',
                        [
                            'current_version' => $currentVersion,
                            'workspace'       => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key'], 'is_admin' => $isAdmin]),
                        ],
                        409
                    );
                }
            }

            // 5. Partition corrections against live canonical power_planner state
            $toPublishToPlanner = [];
            $toUpdateInPlanner = [];
            $toDeleteFromPlanner = [];
            $alreadyLinkedList = [];
            $skippedCount = 0;
            $activeUids = [];
            $plannedTaskUids = [];
            $plannedRevisionUids = [];

            foreach ($effectiveCorrections as $corIdx => $cor) {
                $cUid = (string) $cor['correction_uid'];
                if ($cor['schedule_choice'] === 'skip') {
                    $skippedCount++;
                    continue;
                }
                $activeUids[$cUid] = true;

                $wantsRev = !empty($cor['enqueue_revision']) || ($cor['action_type'] === 'schedule_reassessment');
                if ($wantsRev && $selector['source_type'] === 'checkpoint_attempt' && !empty($cor['question_id'])) {
                    $plannedRevisionUids[] = $cUid;
                }

                if (isset($plannerLookup['by_autopsy_uid'][$cUid])) {
                    $existingTask = $plannerLookup['by_autopsy_uid'][$cUid];

                    if ($resumingInProgress && isset($priorProgress['created_tasks'][$cUid])) {
                        $plannedTaskUids[] = $cUid;
                        continue;
                    }
                    if ($resumingInProgress && isset($priorProgress['updated_tasks'][$cUid])) {
                        $plannedTaskUids[] = $cUid;
                        continue;
                    }

                    if ($this->hasEditedLinkedTaskDetails($cor, $existingTask)) {
                        if ($reconcileResolution === 'keep_committed') {
                            $effectiveCorrections[$corIdx] = $this->copyLinkedTaskDetailsToCorrection($cor, $existingTask);
                            $alreadyLinkedList[] = [
                                'correction_uid' => $cUid,
                                'task_id'        => $existingTask['id'],
                                'status'         => $existingTask['status'],
                            ];
                            continue;
                        }
                        if ($allowLinkedTaskUpdates) {
                            $plannedTaskUids[] = $cUid;
                            $toUpdateInPlanner[] = [
                                'correction'    => $cor,
                                'existing_task' => $existingTask,
                            ];
                            continue;
                        }
                        throw new MockAutopsyConflictException(
                            'A correction task is already in your study plan with earlier details. Explicitly reconcile whether to update the linked task or keep its committed details.',
                            'linked_task_edit_requires_reconciliation',
                            [
                                'correction_uid'           => $cUid,
                                'linked_task'              => $existingTask,
                                'current_version'          => $currentVersion,
                                'current_planner_revision' => $currentPlannerRevision,
                                'workspace'                => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key'], 'is_admin' => $isAdmin]),
                            ],
                            409
                        );
                    }

                    $alreadyLinkedList[] = [
                        'correction_uid' => $cUid,
                        'task_id'        => $existingTask['id'],
                        'status'         => $existingTask['status'],
                    ];
                    continue;
                }

                $plannedTaskUids[] = $cUid;
                $toPublishToPlanner[] = $cor;
            }

            foreach ($supersededCreatedUids as $oldUid) {
                if (!isset($activeUids[$oldUid]) && isset($plannerLookup['by_autopsy_uid'][$oldUid])) {
                    $oldTask = $plannerLookup['by_autopsy_uid'][$oldUid];
                    if (empty($oldTask['is_completed'])) {
                        $toDeleteFromPlanner[] = [
                            'correction_uid' => $oldUid,
                            'existing_task'  => $oldTask,
                        ];
                    }
                }
            }

            // 6. Enforce expected_planner_revision whenever canonical power_planner writes remain
            $needsPlannerWrites = !empty($toPublishToPlanner) || !empty($toUpdateInPlanner) || !empty($toDeleteFromPlanner);
            if ($needsPlannerWrites) {
                if ($expectedPlannerRevision === null) {
                    throw new InvalidArgumentException('expected_planner_revision is required when adding or updating corrections in your study plan.');
                }
                if ($resumingInProgress && $pendingOp !== null) {
                    $boundPlanRev = (int) ($pendingOp['entry']['bound_planner_revision'] ?? $currentPlannerRevision);
                    $lastPlanRev = (int) ($pendingOp['entry']['last_planner_revision'] ?? $currentPlannerRevision);
                    $noExternalPlannerChange = ($currentPlannerRevision === $lastPlanRev);
                    $plannerRevValid = ($expectedPlannerRevision === $currentPlannerRevision)
                        || ($noExternalPlannerChange && $expectedPlannerRevision === $boundPlanRev);
                } else {
                    $plannerRevValid = ($expectedPlannerRevision === $currentPlannerRevision);
                }

                if (!$plannerRevValid) {
                    throw new MockAutopsyConflictException(
                        'Your study plan was updated in another tab or tool. Review the refreshed plan comparison below before adding these corrections.',
                        'planner_revision_conflict',
                        [
                            'current_planner_revision'  => $currentPlannerRevision,
                            'expected_planner_revision' => $expectedPlannerRevision,
                            'planner_context'           => $plannerLookup['context'],
                            'workspace'                 => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key'], 'is_admin' => $isAdmin]),
                        ],
                        409
                    );
                }
            }

            // 7. Bind action_id to its immutable request via durable in_progress record BEFORE any side effects
            $existingEntry = ($resumingInProgress && isset($ledger[$effectiveOpActionId]) && is_array($ledger[$effectiveOpActionId]))
                ? $ledger[$effectiveOpActionId]
                : [];

            $opRecord = [
                'op'                     => 'apply_corrections',
                'action_id'              => $effectiveOpActionId,
                'state'                  => 'in_progress',
                'payload_hash'           => $effectivePayloadHash,
                'bound_autopsy_version'  => $currentVersion,
                'bound_planner_revision' => isset($existingEntry['bound_planner_revision'])
                    ? (int) $existingEntry['bound_planner_revision']
                    : $currentPlannerRevision,
                'last_planner_revision'  => $currentPlannerRevision,
                'requested_complete'     => $effectiveComplete,
                'requested_notes'        => $effectiveNotes,
                'requested_corrections'  => $effectiveCorrections,
                'planned_task_uids'      => array_values(array_unique(array_merge(
                    is_array($existingEntry['planned_task_uids'] ?? null) ? $existingEntry['planned_task_uids'] : [],
                    $plannedTaskUids
                ))),
                'planned_revision_uids'  => array_values(array_unique(array_merge(
                    is_array($existingEntry['planned_revision_uids'] ?? null) ? $existingEntry['planned_revision_uids'] : [],
                    $plannedRevisionUids
                ))),
                'progress'               => $priorProgress,
                'started_at'             => (string) ($existingEntry['started_at'] ?? $now),
                'updated_at'             => $now,
            ];
            $ledger[$effectiveOpActionId] = $opRecord;

            $autopsy = $this->persistDurableOperationProgress(
                $studentId,
                $selector,
                $autopsy,
                $ledger,
                $currentVersion,
                $isFixture,
                $now
            );

            // 8. Execute canonical power_planner mutations sequentially with durable progress updates (no nested transactions)
            $runningPlannerRevision = $currentPlannerRevision;
            $plannerMutationStepsThisRun = 0;

            try {
                foreach ($toDeleteFromPlanner as $delSpec) {
                    $delUid = (string) $delSpec['correction_uid'];
                    $delTask = $delSpec['existing_task'];
                    $delRes = $this->planService->cancelOrDeleteTask(
                        $studentId,
                        (string) $delTask['id'],
                        (string) ($delTask['scheduled_date'] ?? ''),
                        'delete',
                        $runningPlannerRevision
                    );
                    $runningPlannerRevision = (int) ($delRes['revision'] ?? $runningPlannerRevision);
                    $opRecord['progress']['deleted_tasks'][$delUid] = [
                        'correction_uid' => $delUid,
                        'task_id'        => (string) $delTask['id'],
                    ];
                    $opRecord['last_planner_revision'] = $runningPlannerRevision;
                    $opRecord['updated_at'] = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
                    $ledger[$effectiveOpActionId] = $opRecord;
                    $autopsy = $this->persistDurableOperationProgress($studentId, $selector, $autopsy, $ledger, $currentVersion, $isFixture, $opRecord['updated_at']);
                }

                foreach ($toUpdateInPlanner as $updSpec) {
                    $cor = $updSpec['correction'];
                    $existingTask = $updSpec['existing_task'];
                    $cUid = (string) $cor['correction_uid'];
                    $isUnscheduled = ($cor['schedule_choice'] === 'unscheduled');

                    $updRes = $this->planService->updateTask($studentId, [
                        'task_id'             => (string) $existingTask['id'],
                        'current_date'        => (string) ($existingTask['scheduled_date'] ?? ''),
                        'title'               => $cor['title'],
                        'task_type'           => self::CORRECTION_ACTION_TYPES[$cor['action_type']]['task_type'] ?? 'Revision',
                        'is_untimed'          => $cor['is_untimed'],
                        'duration'            => $cor['is_untimed'] ? null : $cor['estimated_minutes'],
                        'move_to_unscheduled' => $isUnscheduled,
                        'new_date'            => $isUnscheduled ? '' : (string) $cor['scheduled_date'],
                        'expected_revision'   => $runningPlannerRevision,
                    ]);
                    $runningPlannerRevision = (int) ($updRes['revision'] ?? $runningPlannerRevision);
                    $opRecord['progress']['updated_tasks'][$cUid] = [
                        'correction_uid' => $cUid,
                        'task_id'        => $updRes['task']['id'] ?? $existingTask['id'],
                        'scheduled_date' => $updRes['task']['scheduled_date'] ?? null,
                        'is_unscheduled' => !empty($updRes['task']['is_unscheduled']),
                    ];
                    $opRecord['last_planner_revision'] = $runningPlannerRevision;
                    $opRecord['updated_at'] = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
                    $ledger[$effectiveOpActionId] = $opRecord;
                    $autopsy = $this->persistDurableOperationProgress($studentId, $selector, $autopsy, $ledger, $currentVersion, $isFixture, $opRecord['updated_at']);

                    $plannerMutationStepsThisRun++;
                    if ($plannerMutationStepsThisRun === 1) {
                        $this->triggerFailureCheckpointIfArmed($studentId, 'after_first_planner_task', [
                            'action_id'      => $effectiveOpActionId,
                            'correction_uid' => $cUid,
                        ]);
                    }
                }

                foreach ($toPublishToPlanner as $cor) {
                    $cUid = (string) $cor['correction_uid'];
                    $taskActionId = 'ma_plan_' . substr(hash('sha256', $studentId . ':' . $effectiveOpActionId . ':' . $cUid), 0, 28);
                    $isUnscheduled = ($cor['schedule_choice'] === 'unscheduled');
                    $isCustomItem = !empty($cor['is_custom']);

                    $taskPayload = [
                        'title'                => $cor['title'],
                        'subject'              => $isCustomItem ? 'General' : ($cor['subject_name'] !== '' ? $cor['subject_name'] : 'General'),
                        'chapter'              => $isCustomItem
                            ? 'Student-defined action'
                            : (($cor['topic_label'] !== '' && $cor['topic_label'] !== 'Topic not mapped')
                                ? $cor['topic_label']
                                : $attemptCtx['test_title']),
                        'topic_id'             => $isCustomItem ? null : $cor['topic_id'],
                        'sub_topic_id'         => $isCustomItem ? null : $cor['sub_topic_id'],
                        'task_type'            => self::CORRECTION_ACTION_TYPES[$cor['action_type']]['task_type'] ?? 'Revision',
                        'is_unscheduled'       => $isUnscheduled,
                        'schedule_mode'        => $isUnscheduled ? 'unscheduled' : 'scheduled',
                        'date'                 => $isUnscheduled ? null : $cor['scheduled_date'],
                        'is_untimed'           => $cor['is_untimed'],
                        'duration'             => $cor['is_untimed'] ? null : $cor['estimated_minutes'],
                        'priority'             => 'High',
                        'priority_reason'      => 'Mock Autopsy follow-up from ' . $attemptCtx['test_title'],
                        'objective'            => $cor['why_suggested'],
                        'completion_criterion' => 'Complete follow-up independently without relying on worked solutions.',
                        'origin'               => 'mock_autopsy',
                        'source'               => 'mock_autopsy',
                        'source_id'            => (!$isCustomItem && !empty($cor['lesson_id']) && (int) $cor['lesson_id'] > 0) ? (int) $cor['lesson_id'] : null,
                        'source_url'           => $isCustomItem ? null : $cor['destination_url'],
                        'source_title'         => $attemptCtx['test_title'],
                        'autopsy_entry_uid'    => $cUid,
                        'is_autopsy_task'      => true,
                        'action_id'            => $taskActionId,
                        'expected_revision'    => $runningPlannerRevision,
                    ];

                    $taskRes = $this->planService->createTask($studentId, $taskPayload);
                    $runningPlannerRevision = (int) ($taskRes['revision'] ?? $runningPlannerRevision);
                    $opRecord['progress']['created_tasks'][$cUid] = [
                        'correction_uid'  => $cUid,
                        'task_id'         => $taskRes['task']['id'] ?? null,
                        'scheduled_date'  => $taskRes['task']['scheduled_date'] ?? null,
                        'is_unscheduled'  => !empty($taskRes['task']['is_unscheduled']),
                        'already_existed' => !empty($taskRes['already_existed']),
                    ];
                    $opRecord['last_planner_revision'] = $runningPlannerRevision;
                    $opRecord['updated_at'] = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
                    $ledger[$effectiveOpActionId] = $opRecord;
                    $autopsy = $this->persistDurableOperationProgress($studentId, $selector, $autopsy, $ledger, $currentVersion, $isFixture, $opRecord['updated_at']);

                    $plannerMutationStepsThisRun++;
                    if ($plannerMutationStepsThisRun === 1) {
                        $this->triggerFailureCheckpointIfArmed($studentId, 'after_first_planner_task', [
                            'action_id'      => $effectiveOpActionId,
                            'correction_uid' => $cUid,
                        ]);
                    }
                }
            } catch (StalePlannerConflictException $pEx) {
                $freshPlanner = $this->loadPlannerTasksLookupReadOnly($studentId);
                throw new MockAutopsyConflictException(
                    'Your study plan changed while saving. Review the refreshed plan comparison and retry.',
                    'planner_revision_conflict',
                    [
                        'current_planner_revision' => (int) $freshPlanner['revision'],
                        'planner_context'          => $freshPlanner['context'],
                        'workspace'                => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key'], 'is_admin' => $isAdmin]),
                    ],
                    409
                );
            }

            // 9. Link student-confirmed revision / reassessment items where requested & eligible
            $revisionCreatedThisRun = false;
            foreach ($effectiveCorrections as $cor) {
                if ($cor['schedule_choice'] === 'skip') {
                    continue;
                }
                $cUid = (string) $cor['correction_uid'];
                $wantsRevision = !empty($cor['enqueue_revision']) || ($cor['action_type'] === 'schedule_reassessment');
                if (!$wantsRevision) {
                    continue;
                }
                if ($selector['source_type'] === 'checkpoint_attempt' && !empty($cor['question_id'])) {
                    if (isset($opRecord['progress']['revision_linked'][$cUid])) {
                        continue;
                    }
                    $revRes = $this->enqueueCheckpointQuestionToRevisionAndReassessment(
                        $studentId,
                        $selector['id'],
                        (int) $cor['question_id'],
                        $cor['scheduled_date'] ?: null,
                        $isAdmin
                    );
                    if ($revRes !== null) {
                        $opRecord['progress']['revision_linked'][$cUid] = $revRes;
                        $opRecord['updated_at'] = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
                        $ledger[$effectiveOpActionId] = $opRecord;
                        $autopsy = $this->persistDurableOperationProgress($studentId, $selector, $autopsy, $ledger, $currentVersion, $isFixture, $opRecord['updated_at']);
                        $revisionCreatedThisRun = true;
                    }
                }
            }

            if ($revisionCreatedThisRun) {
                $this->triggerFailureCheckpointIfArmed($studentId, 'after_revision_creation', [
                    'action_id' => $effectiveOpActionId,
                ]);
            }

            // 10. Failure injection point immediately before final analysis & ledger completion persistence
            $this->triggerFailureCheckpointIfArmed($studentId, 'before_final_ledger_save', [
                'action_id' => $effectiveOpActionId,
            ]);

            // 11. Sync saved corrections strictly with live canonical power_planner tasks so saved analysis never claims unapplied details
            $freshPlannerAfter = $this->loadPlannerTasksLookupReadOnly($studentId);
            $runningPlannerRevision = (int) $freshPlannerAfter['revision'];
            $syncedCorrections = $this->syncCorrectionsWithLivePlanner($effectiveCorrections, $freshPlannerAfter['by_autopsy_uid']);

            $createdTasks = array_values($opRecord['progress']['created_tasks']);
            $updatedTasks = array_values($opRecord['progress']['updated_tasks']);
            $revisionLinked = array_values($opRecord['progress']['revision_linked']);

            $finalNow = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
            $tAutopsies = $this->wpdb->prefix . 'cnm_mock_autopsies';
            $nextVersion = $currentVersion + 1;
            $targetStatus = $effectiveComplete ? 'completed' : 'in_progress';
            $reviewedAt = $effectiveComplete ? ($autopsy['reviewed_at'] ?? $finalNow) : ($autopsy['reviewed_at'] ?? null);

            $committedSummary = [
                'created_tasks'         => $createdTasks,
                'tasks_created_count'   => count($createdTasks),
                'updated_tasks'         => $updatedTasks,
                'tasks_updated_count'   => count($updatedTasks),
                'already_linked'        => $alreadyLinkedList,
                'already_linked_count'  => count($alreadyLinkedList),
                'revision_linked'       => $revisionLinked,
                'revision_linked_count' => count($revisionLinked),
                'skipped_count'         => $skippedCount,
                'completed_analysis'    => $effectiveComplete,
                'planner_revision'      => $runningPlannerRevision,
                'resumed_partial'       => $resumingInProgress,
                'reconcile_resolution'  => $reconcileResolution !== '' ? $reconcileResolution : null,
            ];

            $ledger[$effectiveOpActionId] = [
                'op'                => 'apply_corrections',
                'state'             => 'completed',
                'payload_hash'      => $effectivePayloadHash,
                'version'           => $nextVersion,
                'committed_at'      => $finalNow,
                'committed_summary' => $committedSummary,
            ];

            if ($actionId !== $effectiveOpActionId) {
                $ledger[$actionId] = [
                    'op'                   => 'apply_corrections_reconcile',
                    'state'                => 'completed',
                    'payload_hash'         => $payloadHash,
                    'reconciled_action_id' => $effectiveOpActionId,
                    'resolution'           => $reconcileResolution,
                    'version'              => $nextVersion,
                    'committed_at'         => $finalNow,
                    'committed_summary'    => $committedSummary,
                ];
            }
            $ledger = $this->trimCompletedLedgerEntries($ledger);

            $updFields = [
                'status'                    => $targetStatus,
                'current_step'              => 3,
                'selected_corrections_json' => wp_json_encode($syncedCorrections),
                'action_ledger_json'        => wp_json_encode($ledger),
                'reviewed_at'               => $reviewedAt,
                'version'                   => $nextVersion,
                'updated_at'                => $finalNow,
            ];
            if ($effectiveNotes !== null) {
                $updFields['notes'] = $effectiveNotes;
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

            // Link planner_task_id back onto wp_cnm_mock_autopsy_items for provenance convenience
            $allTouchedTasks = array_merge($createdTasks, $updatedTasks);
            if ($autopsy !== null && !empty($allTouchedTasks)) {
                $tItems = $this->wpdb->prefix . 'cnm_mock_autopsy_items';
                foreach ($allTouchedTasks as $ct) {
                    if (!empty($ct['task_id']) && preg_match('/_q(\d+)_/', (string) $ct['correction_uid'], $qm)) {
                        $this->wpdb->update(
                            $tItems,
                            [
                                'action_task_published' => 1,
                                'planner_task_id'       => (string) $ct['task_id'],
                                'updated_at'            => $finalNow,
                            ],
                            [
                                'autopsy_uid' => (string) $autopsy['autopsy_uid'],
                                'question_id' => (int) $qm[1],
                            ]
                        );
                    }
                }
            }

            $workspaceOut = $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key'], 'is_admin' => $isAdmin]);

            if ($effectiveComplete && class_exists(\CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::class)) {
                try {
                    $autopsyUidStr = (string) ($autopsy['autopsy_uid'] ?? $selector['attempt_key']);
                    \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::recordWinEvent($studentId, [
                        'source_tool'        => 'mock_autopsy',
                        'source_event'       => 'mock_autopsy_completed',
                        'event_key'          => "mock_autopsy_completed_{$studentId}_{$autopsyUidStr}",
                        'win_type'           => 'analysis',
                        'category'           => 'ACCURACY',
                        'title'              => 'Completed Mock Autopsy Analysis',
                        'description'        => sprintf(
                            'Classified assessment mistakes and scheduled %d corrective action%s.',
                            count($createdTasks) + count($updatedTasks),
                            (count($createdTasks) + count($updatedTasks)) === 1 ? '' : 's'
                        ),
                        'xp_earned'          => 0,
                        'created_at'         => $reviewedAt ?: $finalNow,
                        'evidence_reference' => 'Mock Autopsy ' . $selector['attempt_key'],
                        'metadata'           => [
                            'autopsy_uid'     => $autopsyUidStr,
                            'attempt_key'     => $selector['attempt_key'],
                            'autopsy_version' => $nextVersion,
                            'study_date'      => substr((string) ($reviewedAt ?: $finalNow), 0, 10),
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
                'workspace'         => $workspaceOut,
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
            $workspace['autopsy']['pending_operation'] = null;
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
     * Check completed action ledger entries for idempotent replay or post-commit modified draft conflict.
     * In-progress or superseded operation entries return null so applyCorrectionsAndComplete can resume or reconcile them.
     *
     * @param array<string, mixed>|null                           $autopsy
     * @param array{source_type:string,id:int,attempt_key:string} $selector
     * @return array<string, mixed>|null
     */
    protected function checkAutopsyActionLedger(
        int $studentId,
        ?array $autopsy,
        string $actionId,
        string $payloadHash,
        array $selector,
        bool $isAdmin = false
    ): ?array {
        if ($autopsy === null) {
            return null;
        }
        $ledger = $this->decodeActionLedger($autopsy);
        if (!isset($ledger[$actionId]) || !is_array($ledger[$actionId])) {
            return null;
        }

        $stored = $ledger[$actionId];
        $state = (string) ($stored['state'] ?? 'completed');
        if ($state !== 'completed') {
            return null;
        }

        $storedHash = (string) ($stored['payload_hash'] ?? '');
        if ($storedHash !== '' && hash_equals($storedHash, $payloadHash)) {
            return [
                'status'            => 'ok',
                'idempotent_replay' => true,
                'action_id'         => $actionId,
                'version'           => (int) $autopsy['version'],
                'summary'           => $stored['committed_summary'] ?? null,
                'workspace'         => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key'], 'is_admin' => $isAdmin]),
            ];
        }

        throw new MockAutopsyConflictException(
            'Your previous save already succeeded on the server, and your draft has since been edited. Review the committed record before saving new changes as a fresh action.',
            'action_already_committed_modified_draft',
            [
                'action_id'        => $actionId,
                'current_version'  => (int) $autopsy['version'],
                'committed_record' => $stored['committed_summary'] ?? null,
                'workspace'        => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key'], 'is_admin' => $isAdmin]),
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
     * Trim old completed entries when the ledger exceeds 120 items without ever evicting an in_progress operation.
     *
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
     * Locate any durable `in_progress` `apply_corrections` operation record in `action_ledger_json`.
     *
     * @param array<string, mixed>|null $autopsy
     * @return array{action_id:string,entry:array<string,mixed>}|null
     */
    protected function findInProgressApplyOperation(?array $autopsy): ?array
    {
        $ledger = $this->decodeActionLedger($autopsy);
        if (empty($ledger)) {
            return null;
        }
        $found = null;
        foreach ($ledger as $actId => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            if (($entry['op'] ?? '') === 'apply_corrections' && ($entry['state'] ?? '') === 'in_progress') {
                $found = [
                    'action_id' => (string) $actId,
                    'entry'     => $entry,
                ];
            }
        }
        return $found;
    }

    /**
     * Build a live, honest summary of an interrupted `in_progress` correction commit for UI & API recovery.
     *
     * @param array<string, mixed>|null $autopsy
     * @param array<string, mixed>      $plannerLookup
     * @param array<string, mixed>      $reviewQueueLookup
     * @return array<string, mixed>|null
     */
    protected function buildPendingOperationSummary(
        ?array $autopsy,
        array $plannerLookup,
        array $reviewQueueLookup,
        int $studentId,
        int $checkpointId,
        int $chkVersion
    ): ?array {
        $pending = $this->findInProgressApplyOperation($autopsy);
        if ($pending === null) {
            return null;
        }

        $entry = $pending['entry'];
        $plannedTaskUids = is_array($entry['planned_task_uids'] ?? null) ? array_values($entry['planned_task_uids']) : [];
        $plannedRevUids = is_array($entry['planned_revision_uids'] ?? null) ? array_values($entry['planned_revision_uids']) : [];

        $committedTaskUids = [];
        foreach (array_keys((array) ($entry['progress']['created_tasks'] ?? [])) as $u) {
            $committedTaskUids[(string) $u] = true;
        }
        foreach (array_keys((array) ($entry['progress']['updated_tasks'] ?? [])) as $u) {
            $committedTaskUids[(string) $u] = true;
        }
        foreach ($plannedTaskUids as $u) {
            if (isset($plannerLookup['by_autopsy_uid'][(string) $u])) {
                $committedTaskUids[(string) $u] = true;
            }
        }

        $committedRevUids = [];
        foreach (array_keys((array) ($entry['progress']['revision_linked'] ?? [])) as $u) {
            $committedRevUids[(string) $u] = true;
        }
        if ($checkpointId > 0) {
            foreach (($entry['requested_corrections'] ?? []) as $rc) {
                if (!is_array($rc) || empty($rc['correction_uid']) || empty($rc['question_id'])) {
                    continue;
                }
                $cUid = (string) $rc['correction_uid'];
                if (!in_array($cUid, $plannedRevUids, true)) {
                    continue;
                }
                $rqUid = substr("rq_chk_{$studentId}_{$checkpointId}_q" . (int) $rc['question_id'] . "_v{$chkVersion}", 0, 64);
                if (isset($reviewQueueLookup[$rqUid])) {
                    $committedRevUids[$cUid] = true;
                }
            }
        }

        return [
            'action_id'                 => $pending['action_id'],
            'state'                     => 'in_progress',
            'payload_hash'              => (string) ($entry['payload_hash'] ?? ''),
            'bound_autopsy_version'     => (int) ($entry['bound_autopsy_version'] ?? 0),
            'bound_planner_revision'    => (int) ($entry['bound_planner_revision'] ?? 0),
            'last_planner_revision'     => (int) ($entry['last_planner_revision'] ?? 0),
            'tasks_committed_count'     => count($committedTaskUids),
            'tasks_total_count'         => count($plannedTaskUids),
            'committed_task_uids'       => array_keys($committedTaskUids),
            'revisions_committed_count' => count($committedRevUids),
            'revisions_total_count'     => count($plannedRevUids),
            'committed_revision_uids'   => array_keys($committedRevUids),
            'requested_notes'           => $entry['requested_notes'] ?? null,
            'requested_complete'        => !empty($entry['requested_complete']),
            'requested_corrections'     => is_array($entry['requested_corrections'] ?? null) ? $entry['requested_corrections'] : [],
            'started_at'                => (string) ($entry['started_at'] ?? ''),
        ];
    }

    /**
     * Persist durable `in_progress` operation state without bumping `version` or marking the analysis `completed`.
     *
     * @param array{source_type:string,id:int,attempt_key:string} $selector
     * @param array<string, mixed>|null                           $autopsy
     * @param array<string, array<string, mixed>>                 $ledger
     * @return array<string, mixed>
     */
    protected function persistDurableOperationProgress(
        int $studentId,
        array $selector,
        ?array $autopsy,
        array $ledger,
        int $currentVersion,
        int $isFixture,
        string $nowSql
    ): array {
        $tAutopsies = $this->wpdb->prefix . 'cnm_mock_autopsies';

        if ($autopsy === null) {
            $autopsyUid = 'aut_' . wp_generate_uuid4();
            $rowData = [
                'autopsy_uid'               => $autopsyUid,
                'student_id'                => $studentId,
                'score_id'                  => $selector['source_type'] === 'test_score' ? $selector['id'] : null,
                'source_type'               => $selector['source_type'],
                'checkpoint_attempt_id'     => $selector['source_type'] === 'checkpoint_attempt' ? $selector['id'] : null,
                'status'                    => 'in_progress',
                'current_step'              => 3,
                'notes'                     => $selector['source_type'] === 'rise_rehearsal' ? ('rise_' . ($selector['rise_uid'] ?? $selector['id'])) : '',
                'selected_corrections_json' => null,
                'action_ledger_json'        => wp_json_encode($ledger),
                'reviewed_at'               => null,
                'version'                   => 0,
                'is_test_fixture'           => $isFixture,
                'created_at'                => $nowSql,
                'updated_at'                => $nowSql,
            ];
            if ($selector['source_type'] === 'rise_rehearsal' && $this->hasRiseAttemptUidColumn()) {
                $rowData['rise_attempt_uid'] = (string) ($selector['rise_uid'] ?? $selector['id']);
            }
            $ins = $this->wpdb->insert($tAutopsies, $rowData);
            if ($ins === false) {
                throw new RuntimeException('Failed to create durable Mock Autopsy operation record: ' . $this->wpdb->last_error);
            }
            $rowData['id'] = (int) $this->wpdb->insert_id;
            return $rowData;
        }

        $updFields = [
            'status'             => 'in_progress',
            'current_step'       => 3,
            'action_ledger_json' => wp_json_encode($ledger),
            'updated_at'         => $nowSql,
        ];
        $upd = $this->wpdb->update(
            $tAutopsies,
            $updFields,
            [
                'id'      => (int) $autopsy['id'],
                'version' => $currentVersion,
            ]
        );
        if ($upd === false) {
            throw new RuntimeException('Failed to persist Mock Autopsy operation progress: ' . $this->wpdb->last_error);
        }

        $autopsy['status'] = 'in_progress';
        $autopsy['current_step'] = 3;
        $autopsy['action_ledger_json'] = $updFields['action_ledger_json'];
        $autopsy['updated_at'] = $nowSql;
        return $autopsy;
    }

    /**
     * @param array{source_type:string,id:int,attempt_key:string} $selector
     * @param array<string, mixed>|null                           $autopsy
     * @param array{action_id:string,entry:array<string,mixed>}   $pendingOp
     * @param array<string, mixed>                                $plannerLookup
     * @param array<string, mixed>                                $attemptCtx
     * @return array<string, mixed>
     */
    protected function buildPartialReconciliationContext(
        int $studentId,
        array $selector,
        ?array $autopsy,
        array $pendingOp,
        array $plannerLookup,
        array $attemptCtx,
        bool $isAdmin
    ): array {
        $revLookup = $this->loadReviewQueueLookupReadOnly($studentId);
        return [
            'pending_action_id'        => $pendingOp['action_id'],
            'current_version'          => $autopsy !== null ? (int) $autopsy['version'] : 0,
            'current_planner_revision' => (int) ($plannerLookup['revision'] ?? 0),
            'pending_operation'        => $this->buildPendingOperationSummary(
                $autopsy,
                $plannerLookup,
                $revLookup,
                $studentId,
                (int) ($attemptCtx['checkpoint_id'] ?? 0),
                (int) ($attemptCtx['checkpoint_version'] ?? 1)
            ),
            'workspace'                => $this->getAttemptWorkspace($studentId, ['attempt_key' => $selector['attempt_key'], 'is_admin' => $isAdmin]),
        ];
    }

    /**
     * Return true if the submitted correction differs from the live canonical planner task's editable details.
     *
     * @param array<string, mixed> $cor
     * @param array<string, mixed> $linkedTask
     */
    protected function hasEditedLinkedTaskDetails(array $cor, array $linkedTask): bool
    {
        if (trim((string) ($cor['title'] ?? '')) !== trim((string) ($linkedTask['title'] ?? ''))) {
            return true;
        }
        $corUntimed = !empty($cor['is_untimed']);
        $taskUntimed = !empty($linkedTask['is_untimed']);
        if ($corUntimed !== $taskUntimed) {
            return true;
        }
        if (!$corUntimed && (int) ($cor['estimated_minutes'] ?? 0) !== (int) ($linkedTask['duration'] ?? 0)) {
            return true;
        }
        $corUnscheduled = (($cor['schedule_choice'] ?? 'dated') === 'unscheduled');
        $taskUnscheduled = !empty($linkedTask['is_unscheduled']);
        if ($corUnscheduled !== $taskUnscheduled) {
            return true;
        }
        if (!$corUnscheduled && (string) ($cor['scheduled_date'] ?? '') !== (string) ($linkedTask['scheduled_date'] ?? '')) {
            return true;
        }
        return false;
    }

    /**
     * Copy live canonical planner task fields onto a correction entry so saved analysis never claims unapplied edits.
     *
     * @param array<string, mixed> $cor
     * @param array<string, mixed> $linkedTask
     * @return array<string, mixed>
     */
    protected function copyLinkedTaskDetailsToCorrection(array $cor, array $linkedTask): array
    {
        $isUnscheduled = !empty($linkedTask['is_unscheduled']);
        $isUntimed = !empty($linkedTask['is_untimed']);
        $cor['title'] = (string) ($linkedTask['title'] ?? $cor['title']);
        $cor['is_untimed'] = $isUntimed;
        $cor['estimated_minutes'] = $isUntimed ? null : (int) ($linkedTask['duration'] ?? 25);
        $cor['schedule_choice'] = $isUnscheduled ? 'unscheduled' : 'dated';
        $cor['scheduled_date'] = $isUnscheduled ? null : (string) ($linkedTask['scheduled_date'] ?? '');
        return $cor;
    }

    /**
     * @param array<int, array<string, mixed>>     $corrections
     * @param array<string, array<string, mixed>>  $byAutopsyUid
     * @return array<int, array<string, mixed>>
     */
    protected function syncCorrectionsWithLivePlanner(array $corrections, array $byAutopsyUid): array
    {
        foreach ($corrections as $idx => $cor) {
            $uid = (string) ($cor['correction_uid'] ?? '');
            if ($uid !== '' && isset($byAutopsyUid[$uid])) {
                $corrections[$idx] = $this->copyLinkedTaskDetailsToCorrection($cor, $byAutopsyUid[$uid]);
            }
        }
        return $corrections;
    }

    /**
     * Load authoritative attempt snapshot, academic mappings, publication/entitlement boundary, and permitted lesson links
     * for server-side correction provenance resolution and validation.
     *
     * @param array{source_type:string,id:int,attempt_key:string} $selector
     * @return array<string, mixed>
     */
    protected function loadAuthoritativeAttemptProvenanceContext(int $studentId, array $selector, bool $isAdmin): array
    {
        if ($selector['source_type'] === 'checkpoint_attempt') {
            $tAttempts = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
            $tCheckpoints = $this->wpdb->prefix . 'cnm_checkpoints';
            $tLessons = $this->wpdb->prefix . 'cnm_course_lessons';
            $tCourses = $this->wpdb->prefix . 'cnm_courses';

            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT att.*,
                        chk.title AS checkpoint_title, chk.status AS checkpoint_status,
                        l.title AS lesson_title, l.status AS lesson_status,
                        c.title AS course_title, c.product_code, c.status AS course_status
                 FROM {$tAttempts} att
                 LEFT JOIN {$tCheckpoints} chk ON att.checkpoint_id = chk.id
                 LEFT JOIN {$tLessons} l ON att.lesson_id = l.id
                 LEFT JOIN {$tCourses} c ON l.course_id = c.id
                 WHERE att.id = %d
                 LIMIT 1",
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

            $checkpointId = (int) ($row['checkpoint_id'] ?? 0);
            $lessonId = (int) ($row['lesson_id'] ?? 0);
            $attemptNumber = (int) ($row['attempt_number'] ?? 1);
            $prodCode = strtolower(trim((string) ($row['product_code'] ?? '')));

            $hasCheckpoint = !empty($row['checkpoint_title']) && (($row['checkpoint_status'] ?? '') === 'published');
            $hasLesson = !empty($row['lesson_title']) && (($row['lesson_status'] ?? '') === 'published');
            $hasCourse = !empty($row['course_title']) && (($row['course_status'] ?? '') === 'published');
            $hasCourseEntitlement = $isAdmin || ($prodCode !== '' && $this->entitlementRepo->hasAccess($studentId, $prodCode));
            $sourceContentAvailable = ($hasCheckpoint && $hasLesson && $hasCourse && $hasCourseEntitlement);

            $snapshot = !empty($row['snapshot_data']) ? (json_decode((string) $row['snapshot_data'], true) ?: []) : [];
            $results = !empty($row['detailed_results']) ? (json_decode((string) $row['detailed_results'], true) ?: []) : [];
            $chkVersion = $this->resolveAttemptCheckpointVersion($row, $snapshot);

            $hasExplicitSnapshotQuestions = array_key_exists('questions', $snapshot) && is_array($snapshot['questions']);
            $snapshotQuestionsById = [];
            if ($hasExplicitSnapshotQuestions) {
                foreach ($snapshot['questions'] as $sq) {
                    if (is_array($sq) && isset($sq['id']) && is_numeric($sq['id'])) {
                        $snapshotQuestionsById[(int) $sq['id']] = $sq;
                    }
                }
            }

            $questionsById = [];
            $qIndex = 0;
            foreach ($results as $res) {
                if (!is_array($res)) {
                    continue;
                }
                $qIndex++;
                $qId = (int) ($res['question_id'] ?? 0);
                if ($qId <= 0) {
                    continue;
                }
                if ($hasExplicitSnapshotQuestions && !isset($snapshotQuestionsById[$qId])) {
                    continue;
                }
                $sq = $snapshotQuestionsById[$qId] ?? [];

                $isUnattempted = !empty($res['is_unattempted']) || (($res['user_choice'] ?? null) === null || ($res['user_choice'] ?? '') === '');
                $isCorrect = !$isUnattempted && !empty($res['is_correct']);
                $outcome = $isUnattempted ? 'unattempted' : ($isCorrect ? 'correct' : 'incorrect');

                $rawSubTopicId = !empty($sq['sub_topic_id']) ? (int) $sq['sub_topic_id'] : (!empty($res['sub_topic_id']) ? (int) $res['sub_topic_id'] : null);
                $rawTopicId = !empty($sq['topic_id']) ? (int) $sq['topic_id'] : (!empty($res['topic_id']) ? (int) $res['topic_id'] : null);
                $rawSubjectId = !empty($sq['subject_id']) ? (int) $sq['subject_id'] : (!empty($res['subject_id']) ? (int) $res['subject_id'] : null);

                $tax = ($rawSubTopicId || $rawTopicId || $rawSubjectId)
                    ? $this->courseRepo->resolveAcademicTaxonomy($rawSubTopicId, $rawTopicId, $rawSubjectId)
                    : [];

                $authSubjectName = !empty($tax['subject_name']) ? (string) $tax['subject_name'] : '';
                $authTopicName = !empty($tax['topic_name']) ? (string) $tax['topic_name'] : '';
                $authSubTopicName = !empty($tax['sub_topic_name']) ? (string) $tax['sub_topic_name'] : '';
                $topicMapped = ($authTopicName !== '' || $authSubTopicName !== '');
                $authTopicLabel = $authSubTopicName !== ''
                    ? $authSubTopicName
                    : ($authTopicName !== '' ? $authTopicName : 'Topic not mapped');

                $resolvedTopicId = !empty($tax['topic_id']) ? (int) $tax['topic_id'] : ($topicMapped ? $rawTopicId : null);
                $resolvedSubTopicId = !empty($tax['sub_topic_id']) ? (int) $tax['sub_topic_id'] : ($authSubTopicName !== '' ? $rawSubTopicId : null);

                $questionsById[$qId] = [
                    'question_id'      => $qId,
                    'question_version' => $this->resolveAttemptQuestionVersion($row, $snapshot, $sq),
                    'question_ref'     => 'Q' . $qIndex,
                    'outcome'          => $outcome,
                    'topic_mapped'     => $topicMapped,
                    'subject_name'     => $authSubjectName !== '' ? $authSubjectName : 'General',
                    'topic_name'       => $authTopicName,
                    'sub_topic_name'   => $authSubTopicName,
                    'topic_label'      => $authTopicLabel,
                    'topic_id'         => $resolvedTopicId,
                    'sub_topic_id'     => $resolvedSubTopicId,
                ];
            }

            $chkTitle = trim((string) ($row['checkpoint_title'] ?? ''));
            $lesTitle = trim((string) ($row['lesson_title'] ?? ''));
            $testTitle = $chkTitle !== '' ? $chkTitle : ($lesTitle !== '' ? ($lesTitle . ' Assessment') : ('Assessment Attempt #' . $selector['id']));
            if ($attemptNumber > 1) {
                $testTitle .= ' (Attempt #' . $attemptNumber . ')';
            }

            $lessonLinks = $sourceContentAvailable
                ? $this->resolveLinkedLessonsForLesson($studentId, $lessonId, $isAdmin)
                : ['current_lesson' => null, 'concept_lesson' => null, 'practice_lesson' => null];

            return [
                'source_type'              => 'checkpoint_attempt',
                'attempt_id'               => $selector['id'],
                'checkpoint_id'            => $checkpointId,
                'checkpoint_version'       => $chkVersion,
                'lesson_id'                => $lessonId,
                'test_title'               => $testTitle,
                'source_content_available' => $sourceContentAvailable,
                'questions_by_id'          => $questionsById,
                'lesson_links'             => $lessonLinks,
            ];
        }

        if ($selector['source_type'] === 'rise_rehearsal') {
            $tRiseAttempts = $this->wpdb->prefix . 'cnm_rise_rehearsal_attempts';
            $tRisePapers = $this->wpdb->prefix . 'cnm_rise_mock_papers';
            $attemptUid = (string) ($selector['rise_uid'] ?? $selector['id']);
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT att.*, p.title AS paper_title
                 FROM {$tRiseAttempts} att
                 LEFT JOIN {$tRisePapers} p ON att.paper_uid = p.paper_uid
                 WHERE att.attempt_uid = %s
                 LIMIT 1",
                $attemptUid
            ), ARRAY_A);

            if (!$row) {
                throw new MockAutopsyConflictException('Rehearsal attempt not found.', 'attempt_not_found', [], 404);
            }
            if ((int) $row['student_id'] !== $studentId) {
                throw new MockAutopsyConflictException('Forbidden: you cannot modify another student\'s test analysis.', 'attempt_ownership_denied', [], 403);
            }
            if (!in_array((string) ($row['status'] ?? ''), ['submitted', 'expired', 'completed'], true)) {
                throw new InvalidArgumentException('Only submitted or completed test attempts can be analysed in Mock Autopsy.');
            }

            $hasRiseEntitlement = $isAdmin || ($this->entitlementRepo && $this->entitlementRepo->hasAccess($studentId, 'rise'));
            $sourceContentAvailable = $hasRiseEntitlement;

            $snapshotQuestions = !empty($row['questions_snapshot_json']) ? (json_decode((string) $row['questions_snapshot_json'], true) ?: []) : [];

            $questionsById = [];
            $qIdx = 0;
            foreach ($snapshotQuestions as $sq) {
                $qIdx++;
                $qId = (int) ($sq['id'] ?? $qIdx);
                $questionsById[$qId] = [
                    'question_id'      => $qId,
                    'prompt'           => (string) ($sq['prompt'] ?? ''),
                    'subject_name'     => (string) ($sq['subject'] ?? 'General'),
                    'sub_topic_name'   => '',
                    'topic_label'      => (string) ($sq['subject'] ?? 'General'),
                    'topic_id'         => null,
                    'sub_topic_id'     => null,
                ];
            }

            $paperTitle = trim((string) ($row['paper_title'] ?? ''));
            $testTitle = $paperTitle !== '' ? $paperTitle : ('RISE Rehearsal ' . substr($attemptUid, 0, 8));

            return [
                'source_type'              => 'rise_rehearsal',
                'attempt_id'               => $attemptUid,
                'rise_uid'                 => $attemptUid,
                'test_title'               => $testTitle,
                'source_content_available' => $sourceContentAvailable,
                'questions_by_id'          => $questionsById,
                'lesson_links'             => ['current_lesson' => null, 'concept_lesson' => null, 'practice_lesson' => null],
            ];
        }

        // Aggregate test_score source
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

        $autopsy = $this->loadAutopsyForScoreIdReadOnly($studentId, $selector['id']);
        $ownedEntryUids = [];
        if ($autopsy !== null && !empty($autopsy['autopsy_uid'])) {
            foreach ($this->loadAutopsyItemsByUidReadOnly($studentId, (string) $autopsy['autopsy_uid']) as $it) {
                if (!empty($it['entry_uid'])) {
                    $ownedEntryUids[(string) $it['entry_uid']] = (string) ($it['question_ref'] ?? 'Reflection');
                }
            }
        }

        return [
            'source_type'              => 'test_score',
            'score_id'                 => $selector['id'],
            'checkpoint_id'            => 0,
            'checkpoint_version'       => 0,
            'lesson_id'                => 0,
            'test_title'               => $title,
            'source_content_available' => true,
            'questions_by_id'          => [],
            'owned_entry_uids'         => $ownedEntryUids,
            'lesson_links'             => ['current_lesson' => null, 'concept_lesson' => null, 'practice_lesson' => null],
        ];
    }

    /**
     * Validate and resolve all correction provenance relationships strictly from authoritative attempt records.
     * Rejects invalid question membership, forged correction/lesson/topic identities, custom items claiming
     * unsupported provenance, and restricted/unpublished/unentitled revision creation before any writes.
     *
     * @param array{source_type:string,id:int,attempt_key:string} $selector
     * @param array<string, mixed>                                $attemptCtx
     * @param array<int, array<string, mixed>>                    $normalizedCorrections
     * @return array<int, array<string, mixed>>
     */
    protected function resolveAndValidateCorrectionsProvenanceFromContext(
        int $studentId,
        array $selector,
        array $attemptCtx,
        array $normalizedCorrections,
        bool $isAdmin,
        bool $isApply
    ): array {
        $resolved = [];
        $testTitle = (string) ($attemptCtx['test_title'] ?? '');

        foreach ($normalizedCorrections as $cor) {
            $cUid = (string) $cor['correction_uid'];
            $actionType = (string) $cor['action_type'];
            $isCustom = !empty($cor['is_custom']);

            $rawSubjectSupplied = !empty($cor['raw_subject_supplied']);
            $rawSubjectName = (string) ($cor['raw_subject_name'] ?? '');
            $rawTopicSupplied = !empty($cor['raw_topic_supplied']);
            $rawTopicLabel = (string) ($cor['raw_topic_label'] ?? '');
            $rawTopicIdSupplied = !empty($cor['raw_topic_id_supplied']);
            $rawSubTopicIdSupplied = !empty($cor['raw_sub_topic_id_supplied']);
            $rawLessonIdSupplied = !empty($cor['raw_lesson_id_supplied']);
            $rawDestSupplied = !empty($cor['raw_dest_supplied']);
            $rawDestUrl = (string) ($cor['raw_dest_url'] ?? '');
            $rawIsResourceMapped = !empty($cor['raw_is_resource_mapped']);

            // Strip transient raw validation keys before returning canonical correction record
            unset(
                $cor['raw_subject_supplied'],
                $cor['raw_subject_name'],
                $cor['raw_topic_supplied'],
                $cor['raw_topic_label'],
                $cor['raw_topic_id_supplied'],
                $cor['raw_sub_topic_id_supplied'],
                $cor['raw_lesson_id_supplied'],
                $cor['raw_dest_supplied'],
                $cor['raw_dest_url'],
                $cor['raw_is_resource_mapped']
            );

            // A. Student-defined custom actions: permitted, strictly labelled student-defined, zero unsupported provenance
            if ($isCustom) {
                $expectedCustomPattern = '/^cor_' . preg_quote($selector['attempt_key'], '/') . '_custom_[A-Za-z0-9_\-:.]{1,56}$/';
                if (!preg_match($expectedCustomPattern, $cUid)) {
                    throw new InvalidArgumentException('Custom correction_uid does not match the selected attempt context.');
                }
                if ($cor['question_id'] !== null) {
                    throw new InvalidArgumentException('Student-defined custom actions cannot claim question_id provenance.');
                }
                if ($cor['question_ref'] !== '' && !in_array(strtolower($cor['question_ref']), ['custom', 'student-defined'], true)) {
                    throw new InvalidArgumentException('Student-defined custom actions cannot claim question reference provenance.');
                }
                if ($rawLessonIdSupplied || $cor['lesson_id'] !== null || $rawDestSupplied || $cor['destination_url'] !== null || $rawIsResourceMapped) {
                    throw new InvalidArgumentException('Student-defined custom actions cannot claim lesson or destination provenance.');
                }
                if ($rawTopicIdSupplied || $cor['topic_id'] !== null || $rawSubTopicIdSupplied || $cor['sub_topic_id'] !== null) {
                    throw new InvalidArgumentException('Student-defined custom actions cannot claim curriculum topic_id or sub_topic_id provenance.');
                }
                if ($rawSubjectSupplied && !in_array(strtolower($rawSubjectName), ['general', 'custom', 'student-defined', 'student-defined action'], true)) {
                    throw new InvalidArgumentException('Student-defined custom actions cannot claim curriculum subject provenance.');
                }
                $allowedCustomTopics = ['custom', 'student-defined', 'student-defined action', 'student-defined focus'];
                if ($testTitle !== '') {
                    $allowedCustomTopics[] = strtolower($testTitle);
                }
                if ($rawTopicSupplied && !in_array(strtolower($rawTopicLabel), $allowedCustomTopics, true)) {
                    throw new InvalidArgumentException('Student-defined custom actions cannot claim curriculum topic provenance.');
                }
                if (!empty($cor['enqueue_revision']) || ($actionType === 'schedule_reassessment' && $cor['schedule_choice'] !== 'skip')) {
                    throw new InvalidArgumentException('Student-defined custom actions cannot enqueue authoritative question revisions or reassessments.');
                }

                $cor['is_custom'] = true;
                $cor['question_id'] = null;
                $cor['question_ref'] = 'Custom';
                $cor['subject_name'] = 'General';
                $cor['topic_label'] = 'Student-defined action';
                $cor['topic_id'] = null;
                $cor['sub_topic_id'] = null;
                $cor['lesson_id'] = null;
                $cor['destination_url'] = null;
                $cor['is_resource_mapped'] = false;
                $cor['resource_label'] = 'Student-defined action';
                $cor['enqueue_revision'] = false;
                $resolved[] = $cor;
                continue;
            }

            // B. Question-linked corrections on an authoritative checkpoint_attempt
            if ($selector['source_type'] === 'checkpoint_attempt') {
                $qId = $cor['question_id'] !== null ? (int) $cor['question_id'] : 0;
                if ($qId <= 0 || !isset($attemptCtx['questions_by_id'][$qId])) {
                    throw new InvalidArgumentException('Correction question_id does not belong to the selected assessment attempt snapshot.');
                }
                $qAuth = $attemptCtx['questions_by_id'][$qId];

                $expectedUid = sprintf('cor_chk_%d_q%d_%s', (int) $selector['id'], $qId, $actionType);
                if ($cUid !== $expectedUid) {
                    throw new InvalidArgumentException('Invalid correction_uid for the selected attempt, question, and action context.');
                }

                if ($cor['question_ref'] !== '' && strcasecmp($cor['question_ref'], (string) $qAuth['question_ref']) !== 0) {
                    throw new InvalidArgumentException('Forged question_ref does not match the selected attempt snapshot.');
                }

                if ($rawTopicIdSupplied && $cor['topic_id'] !== $qAuth['topic_id']) {
                    throw new InvalidArgumentException('Forged topic_id does not match authoritative question curriculum mapping.');
                }
                if ($rawSubTopicIdSupplied && $cor['sub_topic_id'] !== $qAuth['sub_topic_id']) {
                    throw new InvalidArgumentException('Forged sub_topic_id does not match authoritative question curriculum mapping.');
                }

                if ($rawSubjectSupplied) {
                    $allowedSubjects = [strtolower((string) $qAuth['subject_name'])];
                    if (empty($qAuth['topic_mapped'])) {
                        $allowedSubjects[] = 'general';
                        $allowedSubjects[] = 'subject not mapped';
                    }
                    if (!in_array(strtolower($rawSubjectName), $allowedSubjects, true)) {
                        throw new InvalidArgumentException('Forged subject_name does not match authoritative question curriculum mapping.');
                    }
                }

                if ($rawTopicSupplied) {
                    $allowedTopics = [];
                    if (!empty($qAuth['topic_mapped'])) {
                        $allowedTopics[] = strtolower((string) $qAuth['topic_label']);
                        if (!empty($qAuth['topic_name'])) {
                            $allowedTopics[] = strtolower((string) $qAuth['topic_name']);
                        }
                        if (!empty($qAuth['sub_topic_name'])) {
                            $allowedTopics[] = strtolower((string) $qAuth['sub_topic_name']);
                        }
                    } else {
                        $allowedTopics[] = 'topic not mapped';
                        if ($testTitle !== '') {
                            $allowedTopics[] = strtolower($testTitle);
                        }
                    }
                    if (!in_array(strtolower($rawTopicLabel), $allowedTopics, true)) {
                        throw new InvalidArgumentException('Forged topic_label does not match authoritative question curriculum mapping.');
                    }
                }

                // Resolve lesson destination using current publication & entitlement checks
                $contentRestricted = empty($attemptCtx['source_content_available']);
                $authResource = $this->resolveCorrectionResource(
                    $actionType,
                    (int) ($attemptCtx['lesson_id'] ?? 0),
                    $qId,
                    (string) $qAuth['topic_label'],
                    $attemptCtx['lesson_links'],
                    $contentRestricted
                );

                if ($rawLessonIdSupplied && $cor['lesson_id'] !== $authResource['lesson_id']) {
                    throw new InvalidArgumentException('Forged or unauthorized lesson_id destination for this correction.');
                }
                if ($rawDestSupplied) {
                    if ($authResource['destination_url'] === null) {
                        throw new InvalidArgumentException('Forged or unauthorized destination_url for an unmapped or restricted lesson.');
                    }
                    if ($this->normalizeInternalUrlForComparison($rawDestUrl) !== $this->normalizeInternalUrlForComparison((string) $authResource['destination_url'])) {
                        throw new InvalidArgumentException('Forged destination_url does not match the permitted lesson destination.');
                    }
                }
                if ($rawIsResourceMapped && empty($authResource['is_mapped'])) {
                    throw new InvalidArgumentException('Correction cannot claim mapped lesson provenance when no published, entitled lesson is available.');
                }

                // Enforce identical publication & entitlement boundary on revision & reassessment creation as on analysis view
                $wantsRevision = !empty($cor['enqueue_revision']) || ($actionType === 'schedule_reassessment' && $cor['schedule_choice'] !== 'skip');
                if ($wantsRevision) {
                    if ($contentRestricted) {
                        throw new MockAutopsyConflictException(
                            'Source assessment content is unpublished or unentitled and cannot be copied into Revision Queue or Reassessment.',
                            'source_restricted_for_revision',
                            [],
                            403
                        );
                    }
                    if (($qAuth['outcome'] ?? '') === 'correct') {
                        throw new InvalidArgumentException('Only missed or unanswered questions can be added to Revision Queue and Reassessment.');
                    }
                }

                // Stamp all provenance strictly from authoritative server records
                $cor['is_custom'] = false;
                $cor['question_id'] = $qId;
                $cor['question_ref'] = (string) $qAuth['question_ref'];
                $cor['subject_name'] = (string) $qAuth['subject_name'];
                $cor['topic_label'] = !empty($qAuth['topic_mapped']) ? (string) $qAuth['topic_label'] : $testTitle;
                $cor['topic_id'] = $qAuth['topic_id'];
                $cor['sub_topic_id'] = $qAuth['sub_topic_id'];
                $cor['lesson_id'] = $authResource['lesson_id'];
                $cor['destination_url'] = $authResource['destination_url'];
                $cor['is_resource_mapped'] = !empty($authResource['is_mapped']);
                $cor['resource_label'] = (string) ($authResource['resource_label'] ?? 'Student-defined action');
                $resolved[] = $cor;
                continue;
            }

            // C. RISE rehearsal attempt corrections
            if ($selector['source_type'] === 'rise_rehearsal') {
                $qId = $cor['question_id'] !== null ? (int) $cor['question_id'] : 0;
                $riseUid = (string) ($selector['rise_uid'] ?? $selector['id']);
                $expectedUid = sprintf('cor_rise_%s_q%d_%s', $riseUid, $qId, $actionType);
                $generalUid = sprintf('cor_rise_%s_general', $riseUid);

                if ($cUid === $generalUid || $qId <= 0) {
                    $cor['is_custom'] = false;
                    $cor['question_id'] = null;
                    $cor['question_ref'] = 'Overall';
                    $cor['subject_name'] = 'General';
                    $cor['topic_label'] = 'General RISE Rehearsal Review';
                    $cor['topic_id'] = null;
                    $cor['sub_topic_id'] = null;
                    $cor['lesson_id'] = null;
                    $cor['destination_url'] = null;
                    $cor['is_resource_mapped'] = false;
                    $cor['resource_label'] = 'RISE Rehearsal Action';
                    $cor['enqueue_revision'] = false;
                    $resolved[] = $cor;
                    continue;
                }

                if (!isset($attemptCtx['questions_by_id'][$qId])) {
                    throw new InvalidArgumentException('Correction question_id does not belong to the selected rehearsal attempt.');
                }
                $qAuth = $attemptCtx['questions_by_id'][$qId];

                $cor['is_custom'] = false;
                $cor['question_id'] = $qId;
                $cor['question_ref'] = 'Q' . $qId;
                $cor['subject_name'] = (string) ($qAuth['subject_name'] ?? 'General');
                $cor['topic_label'] = (string) ($qAuth['topic_label'] ?? $testTitle);
                $cor['topic_id'] = null;
                $cor['sub_topic_id'] = null;
                $cor['lesson_id'] = null;
                $cor['destination_url'] = null;
                $cor['is_resource_mapped'] = false;
                $cor['resource_label'] = 'RISE Rehearsal Review';
                $cor['enqueue_revision'] = false;
                $resolved[] = $cor;
                continue;
            }

            // D. Aggregate score self-reported reflection corrections: never permitted to claim question, lesson, or revision provenance
            if ($cor['question_id'] !== null) {
                throw new InvalidArgumentException('Aggregate score corrections cannot claim question_id provenance.');
            }
            if ($rawLessonIdSupplied || $cor['lesson_id'] !== null || $rawDestSupplied || $cor['destination_url'] !== null || $rawIsResourceMapped) {
                throw new InvalidArgumentException('Aggregate score corrections cannot claim lesson destination provenance.');
            }
            if ($rawTopicIdSupplied || $cor['topic_id'] !== null || $rawSubTopicIdSupplied || $cor['sub_topic_id'] !== null) {
                throw new InvalidArgumentException('Aggregate score corrections cannot claim curriculum topic_id or sub_topic_id provenance.');
            }
            if (!empty($cor['enqueue_revision']) || ($actionType === 'schedule_reassessment' && $cor['schedule_choice'] !== 'skip')) {
                throw new InvalidArgumentException('Aggregate score records do not support question-level Revision Queue or Reassessment creation.');
            }

            $scoreId = (int) $selector['id'];
            $generalUid = "cor_score_{$scoreId}_general";
            $ownedEntryUids = is_array($attemptCtx['owned_entry_uids'] ?? null) ? $attemptCtx['owned_entry_uids'] : [];
            $matchedEntryRef = null;
            if ($cUid === $generalUid) {
                $matchedEntryRef = 'Overall';
            } elseif (str_starts_with($cUid, "cor_score_{$scoreId}_")) {
                $entryPart = substr($cUid, strlen("cor_score_{$scoreId}_"));
                if (isset($ownedEntryUids[$entryPart])) {
                    $matchedEntryRef = (string) $ownedEntryUids[$entryPart];
                }
            }
            if ($matchedEntryRef === null) {
                throw new InvalidArgumentException('Invalid correction_uid for this aggregate test record.');
            }

            $cor['is_custom'] = false;
            $cor['question_id'] = null;
            $cor['question_ref'] = $matchedEntryRef;
            $cor['subject_name'] = 'General';
            $cor['topic_label'] = 'Student-defined action';
            $cor['topic_id'] = null;
            $cor['sub_topic_id'] = null;
            $cor['lesson_id'] = null;
            $cor['destination_url'] = null;
            $cor['is_resource_mapped'] = false;
            $cor['resource_label'] = 'Student-defined action (aggregate test record)';
            $cor['enqueue_revision'] = false;
            $resolved[] = $cor;
        }

        return $resolved;
    }

    protected function normalizeInternalUrlForComparison(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return '';
        }
        $parts = wp_parse_url($trimmed);
        if (!is_array($parts)) {
            return $trimmed;
        }
        $siteHost = strtolower((string) wp_parse_url(site_url('/'), PHP_URL_HOST));
        $urlHost = isset($parts['host']) ? strtolower((string) $parts['host']) : $siteHost;
        $path = isset($parts['path']) ? rtrim((string) $parts['path'], '/') : '';
        $query = [];
        if (!empty($parts['query'])) {
            parse_str((string) $parts['query'], $query);
            if (($query['return_to'] ?? null) === 'mock_autopsy') {
                unset($query['return_to']);
            }
            ksort($query);
        }
        return $urlHost . strtolower($path) . (!empty($query) ? ('?' . http_build_query($query)) : '');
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

        if ($selector['source_type'] === 'rise_rehearsal') {
            $tRiseAttempts = $this->wpdb->prefix . 'cnm_rise_rehearsal_attempts';
            $tRisePapers = $this->wpdb->prefix . 'cnm_rise_mock_papers';
            $attemptUid = (string) ($selector['rise_uid'] ?? $selector['id']);
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT att.attempt_uid, att.student_id, att.status, p.title AS paper_title
                 FROM {$tRiseAttempts} att
                 LEFT JOIN {$tRisePapers} p ON att.paper_uid = p.paper_uid
                 WHERE att.attempt_uid = %s LIMIT 1",
                $attemptUid
            ), ARRAY_A);
            if (!$row) {
                throw new MockAutopsyConflictException('Rehearsal attempt not found.', 'attempt_not_found', [], 404);
            }
            if ((int) $row['student_id'] !== $studentId) {
                throw new MockAutopsyConflictException('Forbidden: you cannot modify another student\'s test analysis.', 'attempt_ownership_denied', [], 403);
            }
            if (!in_array((string) ($row['status'] ?? ''), ['submitted', 'expired', 'completed'], true)) {
                throw new InvalidArgumentException('Only submitted or completed test attempts can be analysed in Mock Autopsy.');
            }
            $paperTitle = trim((string) ($row['paper_title'] ?? ''));
            return [
                'test_title' => $paperTitle !== '' ? $paperTitle : ('RISE Rehearsal ' . substr($attemptUid, 0, 8)),
                'lesson_id'  => 0,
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

        if ($selector['source_type'] === 'rise_rehearsal') {
            $tRiseAttempts = $this->wpdb->prefix . 'cnm_rise_rehearsal_attempts';
            $attemptUid = (string) ($selector['rise_uid'] ?? $selector['id']);
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$tRiseAttempts} WHERE attempt_uid = %s LIMIT 1",
                $attemptUid
            ), ARRAY_A);
            if (!$row) {
                throw new MockAutopsyConflictException('Rehearsal attempt not found.', 'attempt_not_found', [], 404);
            }
            if ((int) $row['student_id'] !== $studentId) {
                throw new MockAutopsyConflictException('Forbidden: attempt belongs to another student.', 'attempt_ownership_denied', [], 403);
            }
            if (!in_array((string) ($row['status'] ?? ''), ['submitted', 'expired', 'completed'], true)) {
                throw new InvalidArgumentException('Only submitted or completed test attempts can be analysed in Mock Autopsy.');
            }

            $snapshotQuestions = !empty($row['questions_snapshot_json']) ? (json_decode((string) $row['questions_snapshot_json'], true) ?: []) : [];
            $answers = !empty($row['responses_json']) ? (json_decode((string) $row['responses_json'], true) ?: []) : (!empty($row['answers_json']) ? (json_decode((string) $row['answers_json'], true) ?: []) : []);

            $scheme = [
                'label'             => 'Standard Marking (+4 / -1)',
                'correct_marks'     => 4.0,
                'incorrect_marks'   => -1.0,
                'unattempted_marks' => 0.0,
                'score_obtained'    => (float) ($row['score_obtained'] ?? 0),
                'max_marks'         => (float) ($row['max_score'] ?? 0),
            ];

            $qIdx = 0;
            $matchedSq = null;
            $matchedQid = 0;
            foreach ($snapshotQuestions as $sq) {
                $qIdx++;
                $sqId = (int) ($sq['id'] ?? $qIdx);
                if ($sqId === $questionId || ($questionId === 0 && $questionRefInput === ('Q' . $qIdx))) {
                    $matchedSq = $sq;
                    $matchedQid = $sqId;
                    break;
                }
            }

            if ($matchedSq === null) {
                throw new InvalidArgumentException('Question #' . $questionId . ' does not belong to this rehearsal attempt.');
            }

            $userAns = $answers[$matchedQid] ?? ($answers[(string) $matchedQid] ?? ($answers[$qIdx - 1] ?? null));
            $userChoice = is_array($userAns)
                ? ($userAns['choice_id'] ?? ($userAns['selected_choice'] ?? ($userAns['user_choice'] ?? null)))
                : (is_string($userAns) ? $userAns : null);
            $correctChoice = (string) ($matchedSq['correct_choice_id'] ?? '');

            $isUnattempted = ($userChoice === null || $userChoice === '' || (!empty($userAns['status']) && $userAns['status'] === 'unattempted'));
            $isCorrect = (!$isUnattempted && $userChoice === $correctChoice);
            $outcome = $isUnattempted ? 'unattempted' : ($isCorrect ? 'correct' : 'incorrect');

            $pts = $this->computeQuestionMarks($outcome, $scheme);
            $subj = trim((string) ($matchedSq['subject'] ?? 'General'));
            $timeSpent = is_array($userAns) && isset($userAns['time_spent_seconds']) ? (int) $userAns['time_spent_seconds'] : 0;

            return [
                'question_ref'           => 'Q' . $qIdx,
                'outcome'                => $outcome,
                'subject_name'           => $subj !== '' ? $subj : 'General',
                'topic_mapped'           => true,
                'topic_label'            => $subj !== '' ? $subj : 'General',
                'has_marking_data'       => true,
                'max_marks'              => $pts['max'],
                'awarded_marks'          => $pts['awarded'],
                'missed_positive_marks'  => $pts['missed_positive'],
                'negative_penalty_marks' => $pts['negative_penalty'],
                'time_spent_seconds'     => $timeSpent,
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

            $parsedIds = [];
            $suppliedIdFlags = [];
            foreach (['topic_id', 'sub_topic_id', 'question_id', 'lesson_id'] as $idField) {
                $hasKey = array_key_exists($idField, $item) && $item[$idField] !== null && $item[$idField] !== '';
                $suppliedIdFlags[$idField] = $hasKey;
                if ($hasKey) {
                    if (!is_numeric($item[$idField]) || (int) $item[$idField] <= 0) {
                        throw new InvalidArgumentException('Invalid ' . $idField . '.');
                    }
                    $parsedIds[$idField] = (int) $item[$idField];
                } else {
                    $parsedIds[$idField] = null;
                }
            }

            $rawSubjectSupplied = array_key_exists('subject_name', $item) && $item['subject_name'] !== null && trim((string) $item['subject_name']) !== '';
            $rawSubjectName = $rawSubjectSupplied ? trim(sanitize_text_field((string) $item['subject_name'])) : '';

            $rawTopicSupplied = array_key_exists('topic_label', $item) && $item['topic_label'] !== null && trim((string) $item['topic_label']) !== '';
            $rawTopicLabel = $rawTopicSupplied ? trim(sanitize_text_field((string) $item['topic_label'])) : '';

            $rawDestSupplied = array_key_exists('destination_url', $item) && $item['destination_url'] !== null && trim((string) $item['destination_url']) !== '';
            $rawDestUrl = $rawDestSupplied ? trim((string) $item['destination_url']) : '';

            $out[] = [
                'correction_uid'          => $cUid,
                'action_type'             => $actionType,
                'title'                   => $title,
                'why_suggested'           => trim(sanitize_textarea_field((string) ($item['why_suggested'] ?? ''))),
                'subject_name'            => $rawSubjectSupplied ? $rawSubjectName : 'General',
                'topic_label'             => $rawTopicLabel,
                'topic_id'                => $parsedIds['topic_id'],
                'sub_topic_id'            => $parsedIds['sub_topic_id'],
                'question_id'             => $parsedIds['question_id'],
                'question_ref'            => trim(sanitize_text_field((string) ($item['question_ref'] ?? ''))),
                'lesson_id'               => $parsedIds['lesson_id'],
                'destination_url'         => $rawDestSupplied ? esc_url_raw($rawDestUrl) : null,
                'is_untimed'              => $isUntimed,
                'estimated_minutes'       => $minutes,
                'schedule_choice'         => $scheduleChoice,
                'scheduled_date'          => $scheduledDate,
                'enqueue_revision'        => !empty($item['enqueue_revision']),
                'is_custom'               => !empty($item['is_custom']),
                'raw_subject_supplied'    => $rawSubjectSupplied,
                'raw_subject_name'        => $rawSubjectName,
                'raw_topic_supplied'      => $rawTopicSupplied,
                'raw_topic_label'         => $rawTopicLabel,
                'raw_topic_id_supplied'   => $suppliedIdFlags['topic_id'],
                'raw_sub_topic_id_supplied' => $suppliedIdFlags['sub_topic_id'],
                'raw_lesson_id_supplied'  => $suppliedIdFlags['lesson_id'],
                'raw_dest_supplied'       => $rawDestSupplied,
                'raw_dest_url'            => $rawDestUrl,
                'raw_is_resource_mapped'  => !empty($item['is_resource_mapped']),
            ];
        }

        return $out;
    }

    /**
     * Enqueue an eligible missed checkpoint question into `wp_cnm_review_items` and
     * `wp_cnm_practice_reassessments` idempotently using the exact canonical REINFORCE UID
     * (`rq_chk_{student}_{checkpoint}_q{qid}_v{ver}`), enforcing the exact same publication
     * and entitlement boundary as the analysis view and preserving the saved snapshot version.
     *
     * @return array<string, mixed>|null
     */
    protected function enqueueCheckpointQuestionToRevisionAndReassessment(
        int $studentId,
        int $attemptId,
        int $questionId,
        ?string $dueDate,
        bool $isAdmin = false
    ): ?array {
        $tAttempts = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        $tCheckpoints = $this->wpdb->prefix . 'cnm_checkpoints';
        $tLessons = $this->wpdb->prefix . 'cnm_course_lessons';
        $tCourses = $this->wpdb->prefix . 'cnm_courses';

        $attempt = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT att.*,
                    chk.title AS checkpoint_title, chk.status AS checkpoint_status,
                    l.title AS lesson_title, l.status AS lesson_status,
                    c.title AS course_title, c.product_code, c.status AS course_status
             FROM {$tAttempts} att
             LEFT JOIN {$tCheckpoints} chk ON att.checkpoint_id = chk.id
             LEFT JOIN {$tLessons} l ON att.lesson_id = l.id
             LEFT JOIN {$tCourses} c ON l.course_id = c.id
             WHERE att.id = %d AND att.student_id = %d AND att.status = 'completed'
             LIMIT 1",
            $attemptId,
            $studentId
        ), ARRAY_A);
        if (!$attempt) {
            return null;
        }

        $prodCode = strtolower(trim((string) ($attempt['product_code'] ?? '')));
        $hasCheckpoint = !empty($attempt['checkpoint_title']) && (($attempt['checkpoint_status'] ?? '') === 'published');
        $hasLesson = !empty($attempt['lesson_title']) && (($attempt['lesson_status'] ?? '') === 'published');
        $hasCourse = !empty($attempt['course_title']) && (($attempt['course_status'] ?? '') === 'published');
        $hasCourseEntitlement = $isAdmin || ($prodCode !== '' && $this->entitlementRepo->hasAccess($studentId, $prodCode));

        if (!($hasCheckpoint && $hasLesson && $hasCourse && $hasCourseEntitlement)) {
            throw new MockAutopsyConflictException(
                'Source assessment content is unpublished or unentitled and cannot be copied into Revision Queue or Reassessment.',
                'source_restricted_for_revision',
                [],
                403
            );
        }

        $checkpointId = (int) $attempt['checkpoint_id'];
        $lessonId = (int) $attempt['lesson_id'];
        $snapshot = !empty($attempt['snapshot_data']) ? (json_decode((string) $attempt['snapshot_data'], true) ?: []) : [];
        $results = !empty($attempt['detailed_results']) ? (json_decode((string) $attempt['detailed_results'], true) ?: []) : [];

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

        $hasExplicitSnapshotQuestions = array_key_exists('questions', $snapshot) && is_array($snapshot['questions']);
        $snapshotQuestion = [];
        foreach (($snapshot['questions'] ?? []) as $sq) {
            if (is_array($sq) && (int) ($sq['id'] ?? 0) === $questionId) {
                $snapshotQuestion = $sq;
                break;
            }
        }
        if ($hasExplicitSnapshotQuestions && empty($snapshotQuestion)) {
            return null;
        }

        $version = $this->resolveAttemptQuestionVersion($attempt, $snapshot, $snapshotQuestion);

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
        $subjectName = $tax['subject_name'] ?? 'General';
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
            'question_version'    => $version,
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
            ? ($reassessLookup['by_chk_ver_q'][$checkpointId . ':' . $chkVersion . ':' . $questionId] ?? null)
            : null;

        // When linked to canonical power_planner, always reflect the live planner task's details
        // so saved analysis never claims unapplied edits.
        if ($alreadyAdded) {
            $isUntimed = !empty($linkedTask['is_untimed']);
            $estMins = $isUntimed ? null : (int) ($linkedTask['duration'] ?? $defaultMinutes);
            $schedChoice = !empty($linkedTask['is_unscheduled']) ? 'unscheduled' : 'dated';
            $schedDate = !empty($linkedTask['scheduled_date']) ? (string) $linkedTask['scheduled_date'] : $defaultDate;
            $resolvedTitle = (string) ($linkedTask['title'] ?? $defaultTitle);
        } else {
            $isUntimed = $savedDraft !== null ? !empty($savedDraft['is_untimed']) : false;
            $estMins = $isUntimed
                ? null
                : ($savedDraft !== null && isset($savedDraft['estimated_minutes']) && is_numeric($savedDraft['estimated_minutes'])
                    ? (int) $savedDraft['estimated_minutes']
                    : $defaultMinutes);
            $schedChoice = $savedDraft !== null && in_array(($savedDraft['schedule_choice'] ?? ''), ['dated', 'unscheduled', 'skip'], true)
                ? (string) $savedDraft['schedule_choice']
                : 'dated';
            $schedDate = $savedDraft !== null && !empty($savedDraft['scheduled_date'])
                ? (string) $savedDraft['scheduled_date']
                : $defaultDate;
            $resolvedTitle = ($savedDraft !== null && !empty($savedDraft['title'])) ? (string) $savedDraft['title'] : $defaultTitle;
        }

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

        $resolvedWhySuggested = ($savedDraft !== null && array_key_exists('why_suggested', $savedDraft))
            ? (string) $savedDraft['why_suggested']
            : $whySuggested;

        return [
            'correction_uid'        => $correctionUid,
            'action_type'           => $actionType,
            'action_type_label'     => self::CORRECTION_ACTION_TYPES[$actionType]['label'] ?? 'Follow-up correction',
            'title'                 => $resolvedTitle,
            'why_suggested'         => $resolvedWhySuggested,
            'source_context'        => $sourceContext,
            'subject_name'          => $subjectName,
            'topic_label'           => $topicLabel,
            'topic_id'              => $topicId,
            'sub_topic_id'          => $subTopicId,
            'question_id'           => $questionId,
            'question_version'      => ($checkpointId > 0 && $questionId !== null && $questionId > 0) ? $chkVersion : null,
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
                'is_untimed'        => !empty($linkedTask['is_untimed']),
                'duration'          => $linkedTask['duration'] ?? null,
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
     * 1. Analysis reviewed (honestly pending when an interrupted partial commit awaits recovery)
     * 2. Correction planned
     * 3. Correction task completed
     * 4. Reassessment pending (scoped to saved checkpoint/question version)
     * 5. Reassessment recorded (preserving independent vs assisted vs solution_viewed distinction)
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
        int $checkpointVersion,
        int $checkpointAttemptId,
        bool $supportsMappedReassessment,
        array $plannerLookup,
        array $reassessLookup,
        ?array $corrections = null
    ): array {
        $pendingOp = $this->findInProgressApplyOperation($autopsy);
        $hasPartialCommit = ($pendingOp !== null);
        $analysisReviewed = !$hasPartialCommit && ($autopsy !== null && in_array(($autopsy['status'] ?? ''), ['completed', 'reviewed'], true));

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

        // Collect reassessments linked to this exact (checkpoint_id, checkpoint_version) / source attempt
        $reassessPending = 0;
        $reassessRecorded = 0;
        $reassessIndependentPassed = 0;
        $reassessAssisted = 0;
        $reassessSolutionViewed = 0;
        $reassessFailed = 0;

        if ($supportsMappedReassessment && $checkpointId > 0) {
            $effVer = max(1, $checkpointVersion);
            $rows = $reassessLookup['by_checkpoint_version']["{$checkpointId}:{$effVer}"] ?? [];
            foreach ($rows as $rRow) {
                $srcAtt = (int) ($rRow['source_attempt_id'] ?? 0);
                if ($srcAtt > 0 && $checkpointAttemptId > 0 && $srcAtt !== $checkpointAttemptId) {
                    continue;
                }
                $st = (string) ($rRow['status'] ?? 'pending');
                $attCnt = (int) ($rRow['attempts_count'] ?? 0);
                $mode = (string) ($rRow['last_mode'] ?? 'independent');
                if ($attCnt > 0 || in_array($st, ['passed', 'failed', 'assisted', 'solution_viewed'], true)) {
                    $reassessRecorded++;
                    if ($mode === 'solution_viewed' || $st === 'solution_viewed') {
                        $reassessSolutionViewed++;
                    } elseif ($mode === 'assisted' || $st === 'assisted') {
                        $reassessAssisted++;
                    } elseif ($st === 'passed' && $mode === 'independent') {
                        $reassessIndependentPassed++;
                    } else {
                        $reassessFailed++;
                    }
                    if (!($st === 'passed' && $mode === 'independent')) {
                        $reassessPending++;
                    }
                } else {
                    $reassessPending++;
                }
            }
        }

        if ($plannedCount === 0 && $reassessPending === 0 && $reassessRecorded === 0 && !$hasPartialCommit) {
            $summaryLabel = $supportsMappedReassessment
                ? 'No corrections planned yet'
                : 'No corrections planned · Reassessment unavailable on aggregate record';
        } else {
            $parts = [];
            if ($hasPartialCommit) {
                $parts[] = 'Partial save (recovery needed)';
            }
            $parts[] = sprintf('%d %s planned', $plannedCount, $plannedCount === 1 ? 'correction' : 'corrections');
            if ($plannedCount > 0) {
                $parts[] = sprintf('%d of %d %s completed', $completedTaskCount, $plannedCount, $plannedCount === 1 ? 'task' : 'tasks');
            }
            if (!$supportsMappedReassessment) {
                $parts[] = 'Reassessment unavailable';
            } elseif ($reassessRecorded > 0) {
                $nonIndepNotes = [];
                if ($reassessAssisted > 0) {
                    $nonIndepNotes[] = "{$reassessAssisted} assisted";
                }
                if ($reassessSolutionViewed > 0) {
                    $nonIndepNotes[] = "{$reassessSolutionViewed} solution-viewed";
                }
                if ($reassessFailed > 0) {
                    $nonIndepNotes[] = "{$reassessFailed} still pending";
                }
                $parts[] = sprintf(
                    'Reassessment recorded (%d independent passed%s)',
                    $reassessIndependentPassed,
                    !empty($nonIndepNotes) ? (', ' . implode(', ', $nonIndepNotes)) : ''
                );
            } elseif ($reassessPending > 0) {
                $parts[] = sprintf('Reassessment pending (%d)', $reassessPending);
            }
            $summaryLabel = implode(' · ', $parts);
        }

        return [
            'has_partial_commit'                       => $hasPartialCommit,
            'analysis_reviewed'                        => $analysisReviewed,
            'analysis_state_label'                     => $hasPartialCommit
                ? 'Partial save — recovery needed'
                : ($analysisReviewed ? 'Analysis reviewed' : ($autopsy !== null ? 'Analysis in draft' : 'Analysis not started')),
            'correction_planned_count'                 => $plannedCount,
            'correction_planned_label'                 => $plannedCount > 0
                ? sprintf('%d %s planned in study plan', $plannedCount, $plannedCount === 1 ? 'correction' : 'corrections')
                : 'No corrections added to plan',
            'correction_completed_count'               => $completedTaskCount,
            'correction_completed_label'               => $plannedCount > 0
                ? sprintf('%d of %d planned %s completed (activity logged, not mastery)', $completedTaskCount, $plannedCount, $plannedCount === 1 ? 'task' : 'tasks')
                : 'No planned correction tasks yet',
            'reassessment_available'                   => $supportsMappedReassessment,
            'reassessment_pending_count'               => $reassessPending,
            'reassessment_pending_label'               => !$supportsMappedReassessment
                ? 'Reassessment unavailable (no question-level mapping)'
                : ($reassessPending > 0 ? sprintf('%d question %s pending', $reassessPending, $reassessPending === 1 ? 'reassessment' : 'reassessments') : 'No pending reassessments queued'),
            'reassessment_recorded_count'              => $reassessRecorded,
            'reassessment_independent_passed_count'    => $reassessIndependentPassed,
            'reassessment_assisted_count'              => $reassessAssisted,
            'reassessment_solution_viewed_count'       => $reassessSolutionViewed,
            'reassessment_failed_count'                => $reassessFailed,
            'reassessment_recorded_label'              => !$supportsMappedReassessment
                ? 'Unavailable on aggregate record'
                : ($reassessRecorded > 0
                    ? sprintf(
                        '%d recorded (%d independent pass, %d assisted, %d solution-viewed, %d needs retry)',
                        $reassessRecorded,
                        $reassessIndependentPassed,
                        $reassessAssisted,
                        $reassessSolutionViewed,
                        $reassessFailed
                    )
                    : 'No reassessment recorded yet'),
            'summary_label'                            => $summaryLabel,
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

        if ($this->findInProgressApplyOperation($autopsy) !== null) {
            return [
                'review_status'            => 'draft',
                'review_status_label'      => 'Partial save — recovery needed',
                'reviewed_questions_count' => $confirmedCount,
                'current_step'             => 3,
                'primary_action_key'       => 'continue',
                'primary_action_label'     => 'Recover partial save',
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
     * Load student reassessments scoped strictly by `(checkpoint_id, question_version, question_id)` read-only,
     * keeping `independent`, `assisted`, and `solution_viewed` evidence strictly separate and never counting
     * a later answer on a different checkpoint/question version as evidence for an older question version.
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

        // Check later completed checkpoint attempts strictly matching saved checkpoint/question version & snapshot identity
        $laterCheckpointOutcomes = [];
        if (!empty($rows)) {
            $laterAtts = $this->runCheckedDbRead('reassessment_later_attempts', function () use ($tAttempts, $studentId) {
                return $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT id, checkpoint_id, checkpoint_version, attempt_number, snapshot_data, detailed_results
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
                $lSnap = !empty($la['snapshot_data']) ? (json_decode((string) $la['snapshot_data'], true) ?: []) : [];
                $lRes = !empty($la['detailed_results']) ? (json_decode((string) $la['detailed_results'], true) ?: []) : [];
                if (empty($lRes)) {
                    continue;
                }

                $lSnapQuestionsById = [];
                foreach (($lSnap['questions'] ?? []) as $lSqItem) {
                    if (is_array($lSqItem) && isset($lSqItem['id']) && is_numeric($lSqItem['id'])) {
                        $lSnapQuestionsById[(int) $lSqItem['id']] = $lSqItem;
                    }
                }

                $lSummary = $this->practiceRepo->buildSummary($studentId, $lChkId, $lAttNum, $lRes);
                foreach (($lSummary['questions'] ?? []) as $qEv) {
                    if (!is_array($qEv) || empty($qEv['question_id']) || ($qEv['mode'] ?? '') === 'unanswered') {
                        continue;
                    }
                    $evQId = (int) $qEv['question_id'];
                    $evSq = $lSnapQuestionsById[$evQId] ?? [];
                    $evVer = $this->resolveAttemptQuestionVersion($la, $lSnap, $evSq);
                    $evSig = !empty($evSq) ? $this->computeQuestionSnapshotSignature($evSq) : '';

                    $laterCheckpointOutcomes["{$lChkId}:{$evVer}:{$evQId}"][] = [
                        'attempt_id'       => $lAttId,
                        'question_version' => $evVer,
                        'snapshot_sig'     => $evSig,
                        'mode'             => (string) $qEv['mode'],
                        'is_correct'       => !empty($qEv['is_correct']),
                    ];
                }
            }
        }

        $byChkVerQ = [];
        $byCheckpointVersion = [];
        foreach (($rows ?: []) as $r) {
            $chkId = (int) ($r['checkpoint_id'] ?? 0);
            $qId = (int) ($r['question_id'] ?? 0);
            $qVer = max(1, (int) ($r['question_version'] ?? 1));
            $srcAttId = (int) ($r['source_attempt_id'] ?? 0);
            $verKey = "{$chkId}:{$qVer}:{$qId}";
            $chkVerKey = "{$chkId}:{$qVer}";

            $rSnap = !empty($r['question_snapshot']) ? (json_decode((string) $r['question_snapshot'], true) ?: []) : [];
            $rSig = !empty($rSnap) ? $this->computeQuestionSnapshotSignature($rSnap) : '';

            $standaloneAttempts = max((int) ($r['attempt_count'] ?? 0), (int) ($r['attempts_count'] ?? 0));
            $r['question_version'] = $qVer;
            $r['attempts_count'] = $standaloneAttempts;
            $r['last_mode'] = 'independent';

            if ($standaloneAttempts === 0 && ($r['status'] ?? 'pending') === 'pending' && !empty($laterCheckpointOutcomes[$verKey])) {
                foreach ($laterCheckpointOutcomes[$verKey] as $laterEv) {
                    if ($srcAttId > 0 && $laterEv['attempt_id'] <= $srcAttId) {
                        continue;
                    }
                    if ($rSig !== '' && $laterEv['snapshot_sig'] !== '' && !hash_equals($rSig, $laterEv['snapshot_sig'])) {
                        continue;
                    }

                    $evMode = in_array($laterEv['mode'], ['independent', 'assisted', 'solution_viewed'], true)
                        ? (string) $laterEv['mode']
                        : 'independent';

                    $r['attempts_count'] = (int) $r['attempts_count'] + 1;
                    $r['last_mode'] = $evMode;

                    if ($laterEv['is_correct'] && $evMode === 'independent') {
                        $r['status'] = 'passed';
                        break;
                    }
                    if ($laterEv['is_correct'] && $evMode === 'solution_viewed') {
                        // Solution-viewed answer: kept strictly distinct from both independent pass and assisted answer
                        $r['status'] = 'solution_viewed';
                    } elseif ($laterEv['is_correct']) {
                        // Assisted answer: kept strictly distinct from both independent pass and solution_viewed
                        $r['status'] = 'assisted';
                    } else {
                        $r['status'] = 'failed';
                    }
                }
            }

            if (!isset($byChkVerQ[$verKey])) {
                $byChkVerQ[$verKey] = $r;
            }
            $byCheckpointVersion[$chkVerKey][] = $r;
        }

        return [
            'by_chk_ver_q'          => $byChkVerQ,
            'by_checkpoint_version' => $byCheckpointVersion,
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
        $byRise = [];
        foreach (($aRows ?: []) as $a) {
            if (!empty($a['checkpoint_attempt_id'])) {
                $byChk[(int) $a['checkpoint_attempt_id']] = $a;
            } elseif (!empty($a['score_id'])) {
                $byScore[(int) $a['score_id']] = $a;
            }
            if (!empty($a['rise_attempt_uid'])) {
                $byRise[(string) $a['rise_attempt_uid']] = $a;
            } elseif (!empty($a['source_type']) && $a['source_type'] === 'rise_rehearsal') {
                $rUid = (string) ($a['rise_attempt_uid'] ?? '');
                if ($rUid === '' && !empty($a['notes']) && preg_match('/rise_([a-zA-Z0-9_-]+)/', (string) $a['notes'], $rm)) {
                    $rUid = $rm[1];
                }
                if ($rUid !== '') {
                    $byRise[$rUid] = $a;
                }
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
            'by_rise'          => $byRise,
            'items_by_autopsy' => $itemsByAutopsy,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function loadAutopsyForRiseAttemptReadOnly(int $studentId, string $attemptUid): ?array
    {
        $tAutopsies = $this->wpdb->prefix . 'cnm_mock_autopsies';
        $hasCol = $this->hasRiseAttemptUidColumn($tAutopsies);
        if ($hasCol) {
            $row = $this->runCheckedDbRead('autopsy_rise', function () use ($tAutopsies, $studentId, $attemptUid) {
                return $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$tAutopsies} WHERE student_id = %d AND (rise_attempt_uid = %s OR notes LIKE %s) LIMIT 1",
                    $studentId,
                    $attemptUid,
                    '%rise_' . $this->wpdb->esc_like($attemptUid) . '%'
                ), ARRAY_A);
            }, 'Unable to read Mock Autopsy state for RISE attempt');
        } else {
            $row = $this->runCheckedDbRead('autopsy_rise', function () use ($tAutopsies, $studentId, $attemptUid) {
                return $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$tAutopsies} WHERE student_id = %d AND notes LIKE %s LIMIT 1",
                    $studentId,
                    '%rise_' . $this->wpdb->esc_like($attemptUid) . '%'
                ), ARRAY_A);
            }, 'Unable to read Mock Autopsy state for RISE attempt');
        }
        return is_array($row) ? $row : null;
    }

    protected function hasRiseAttemptUidColumn(?string $table = null): bool {
        static $cached = null;
        if ($cached === null) {
            $table = $table ?: ($this->wpdb->prefix . 'cnm_mock_autopsies');
            $col = $this->wpdb->get_var($this->wpdb->prepare("SHOW COLUMNS FROM `{$table}` LIKE %s", 'rise_attempt_uid'));
            $cached = !empty($col);
        }
        return $cached;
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
