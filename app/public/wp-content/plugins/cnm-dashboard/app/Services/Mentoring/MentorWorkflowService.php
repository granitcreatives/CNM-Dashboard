<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Mentoring;

use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\Database\DoubtRepository;
use CNM\Dashboard\Database\MentorWorkflowRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\Onboarding\OnboardingJourneyService;
use InvalidArgumentException;
use RuntimeException;
use WP_User;
use wpdb;

/**
 * Connected Mentoring Workflow Service
 *
 * Reuses:
 *  - Authoritative student-to-mentor assignment (`cnm_assigned_mentor_id` + `OnboardingJourneyService::isEligibleMentor`)
 *  - Canonical planner & working draft store (`power_planner` via `PlanJourneyService` / `UniversalToolRepository`)
 *  - REINFORCE practice & reassessment evidence (`PracticeLoopRepository`, `wp_cnm_checkpoint_attempts`, `wp_cnm_practice_events`, `wp_cnm_practice_reassessments`, `wp_cnm_test_scores`)
 *  - Contextual lesson doubts (`DoubtRepository`, `wp_cnm_doubts`)
 */
class MentorWorkflowService {
    public const ERR_NO_MENTOR_ASSIGNED = 'NO_MENTOR_ASSIGNED';

    protected wpdb $wpdb;
    protected MentorWorkflowRepository $repo;
    protected ?PlanJourneyService $planService;
    protected ?PracticeLoopRepository $practiceRepo;
    protected ?DoubtRepository $doubtRepo;
    protected ?UniversalToolRepository $toolRepo;

    public function __construct(
        ?MentorWorkflowRepository $repo = null,
        ?PlanJourneyService $planService = null,
        ?PracticeLoopRepository $practiceRepo = null,
        ?DoubtRepository $doubtRepo = null,
        ?UniversalToolRepository $toolRepo = null,
        ?wpdb $wpdb = null
    ) {
        $this->wpdb         = $wpdb ?? $GLOBALS['wpdb'];
        $this->repo         = $repo ?? (function_exists('cnm_app') ? (cnm_app(MentorWorkflowRepository::class) ?: new MentorWorkflowRepository($this->wpdb)) : new MentorWorkflowRepository($this->wpdb));
        $this->planService  = $planService;
        $this->practiceRepo = $practiceRepo;
        $this->doubtRepo    = $doubtRepo;
        $this->toolRepo     = $toolRepo;
    }

    protected function getPlanService(): PlanJourneyService {
        if ($this->planService === null) {
            $this->planService = (function_exists('cnm_app') ? cnm_app(PlanJourneyService::class) : null) ?: new PlanJourneyService();
        }
        return $this->planService;
    }

    protected function getPracticeRepo(): PracticeLoopRepository {
        if ($this->practiceRepo === null) {
            $this->practiceRepo = (function_exists('cnm_app') ? cnm_app(PracticeLoopRepository::class) : null) ?: new PracticeLoopRepository($this->wpdb);
        }
        return $this->practiceRepo;
    }

    protected function getDoubtRepo(): DoubtRepository {
        if ($this->doubtRepo === null) {
            $this->doubtRepo = (function_exists('cnm_app') ? cnm_app(DoubtRepository::class) : null) ?: new DoubtRepository($this->wpdb);
        }
        return $this->doubtRepo;
    }

    protected function getToolRepo(): UniversalToolRepository {
        if ($this->toolRepo === null) {
            $this->toolRepo = (function_exists('cnm_app') ? cnm_app(UniversalToolRepository::class) : null) ?: new UniversalToolRepository();
        }
        return $this->toolRepo;
    }

    /**
     * Resolve the student's currently assigned eligible mentor from `cnm_assigned_mentor_id`.
     * Returns null when unassigned or when the referenced user no longer exists / lacks mentor eligibility.
     */
    public function getAssignedMentorForStudent(int $studentId): ?array {
        if ($studentId <= 0) {
            return null;
        }
        $mentorId = (int) get_user_meta($studentId, 'cnm_assigned_mentor_id', true);
        if ($mentorId <= 0) {
            return null;
        }
        $mentorUser = get_userdata($mentorId);
        if (!$mentorUser || !OnboardingJourneyService::isEligibleMentor($mentorUser)) {
            return null;
        }
        $assignedAt = get_user_meta($studentId, 'cnm_mentor_assigned_at', true);
        return [
            'mentor_id'    => (int) $mentorUser->ID,
            'mentor_name'  => (string) $mentorUser->display_name,
            'mentor_email' => (string) $mentorUser->user_email,
            'assigned_at'  => !empty($assignedAt) ? (string) $assignedAt : null,
        ];
    }

    /**
     * Verify caller holds an eligible mentor/tutor account.
     */
    public function assertEligibleMentor(int $mentorUserId): WP_User {
        if ($mentorUserId <= 0) {
            throw new RuntimeException('Login required.', 401);
        }
        $user = get_userdata($mentorUserId);
        if (!$user || !OnboardingJourneyService::isEligibleMentor($user)) {
            throw new RuntimeException('Access denied: mentor or tutor permissions required.', 403);
        }
        return $user;
    }

    /**
     * Enforce strict assignment-based access server-side.
     * Unassigned mentors/tutors, other students, and parents never receive private or shared review content.
     */
    public function assertMentorAssignedToStudent(int $mentorUserId, int $studentId): array {
        $this->assertEligibleMentor($mentorUserId);
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Invalid student_id.');
        }
        $assigned = $this->getAssignedMentorForStudent($studentId);
        if (!$assigned || (int) $assigned['mentor_id'] !== $mentorUserId) {
            throw new RuntimeException('Access denied: you are not assigned as the mentor for this student.', 403);
        }
        return $assigned;
    }

    /**
     * Normalize review fields consistently across draft comparison and shared snapshots.
     */
    public function normalizeReviewFields(array $input, array $fallback = []): array {
        $whatWorked = array_key_exists('what_worked', $input)
            ? trim(sanitize_textarea_field((string) $input['what_worked']))
            : trim((string) ($fallback['what_worked'] ?? ''));

        $whatGotInWay = array_key_exists('what_got_in_way', $input)
            ? trim(sanitize_textarea_field((string) $input['what_got_in_way']))
            : trim((string) ($fallback['what_got_in_way'] ?? ''));

        $mentorQuestion = array_key_exists('mentor_question', $input)
            ? trim(sanitize_textarea_field((string) $input['mentor_question']))
            : trim((string) ($fallback['mentor_question'] ?? ''));

        $rawAdjs = array_key_exists('adjustments', $input) && is_array($input['adjustments'])
            ? $input['adjustments']
            : (is_array($fallback['adjustments'] ?? null) ? $fallback['adjustments'] : []);

        $cleanAdjustments = [];
        foreach ($rawAdjs as $adj) {
            $clean = trim(sanitize_text_field((string) $adj));
            if ($clean !== '') {
                $cleanAdjustments[] = $clean;
            }
        }
        if (count($cleanAdjustments) > 3) {
            $cleanAdjustments = array_slice($cleanAdjustments, 0, 3);
        }

        return [
            'what_worked'     => $whatWorked,
            'what_got_in_way' => $whatGotInWay,
            'adjustments'     => $cleanAdjustments,
            'mentor_question' => $mentorQuestion,
        ];
    }

    protected function computeSharePayloadHash(string $weekKey, int $mentorId, array $fields): string {
        return hash('sha256', (string) wp_json_encode([
            'week_key'        => $weekKey,
            'mentor_id'       => $mentorId,
            'what_worked'     => $fields['what_worked'],
            'what_got_in_way' => $fields['what_got_in_way'],
            'adjustments'     => array_values($fields['adjustments']),
            'mentor_question' => $fields['mentor_question'],
        ]));
    }

    /**
     * Compare a student's current working draft against the latest immutable shared snapshot.
     */
    public function hasUnsharedDraftChanges(array $draftReview, ?array $latestShare): bool {
        if (!$latestShare || empty($latestShare['snapshot']) || !is_array($latestShare['snapshot'])) {
            return false;
        }
        $normDraft = $this->normalizeReviewFields($draftReview);
        $normSnap  = $this->normalizeReviewFields($latestShare['snapshot']);

        return $normDraft['what_worked'] !== $normSnap['what_worked']
            || $normDraft['what_got_in_way'] !== $normSnap['what_got_in_way']
            || $normDraft['mentor_question'] !== $normSnap['mentor_question']
            || $normDraft['adjustments'] !== $normSnap['adjustments'];
    }

    /**
     * Student deliberately shares a weekly review with their assigned mentor.
     *
     * Guarantees:
     *  - Rejects honestly (`409 no_mentor_assigned`) if no valid mentor is assigned.
     *  - Persists an immutable shared snapshot separate from private working drafts.
     *  - Confirms retrievability by the assigned mentor before returning `status = 'shared'`.
     */
    public function shareWeeklyReview(int $studentId, string $weekKey, array $reviewInput, string $actionId): array {
        if ($studentId <= 0) {
            throw new RuntimeException('Login required.', 401);
        }
        $weekKey = trim($weekKey);
        if (!preg_match('/^\d{4}-W\d{2}$/', $weekKey)) {
            throw new InvalidArgumentException('Invalid week_key. Expected format YYYY-Www.');
        }
        $actionId = trim($actionId);
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }

        $assignedMentor = $this->getAssignedMentorForStudent($studentId);
        if ($assignedMentor === null) {
            throw new RuntimeException(
                self::ERR_NO_MENTOR_ASSIGNED . ': No mentor is currently assigned to your account. Your weekly review stays saved privately as a draft in your workspace.',
                409
            );
        }

        $mentorId = (int) $assignedMentor['mentor_id'];

        // Fall back to existing working draft fields only when keys are omitted from request
        $rawState = $this->getToolRepo()->getCurrentState($studentId, 'power_planner', 'default');
        $rawData  = $rawState ? ($rawState->data_decoded ?? (json_decode($rawState->data ?? '', true) ?: [])) : [];
        $existingDraft = is_array($rawData['reviews'][$weekKey] ?? null) ? $rawData['reviews'][$weekKey] : [];

        $fields = $this->normalizeReviewFields($reviewInput, $existingDraft);
        $payloadHash = $this->computeSharePayloadHash($weekKey, $mentorId, $fields);

        // Fast-path replay check before mutating working draft
        $existingByAction = $this->repo->findShareByStudentAction($studentId, $actionId);
        if ($existingByAction) {
            if ($existingByAction['payload_hash'] !== $payloadHash
                || $existingByAction['week_key'] !== $weekKey
                || (int) $existingByAction['mentor_id'] !== $mentorId
            ) {
                throw new RuntimeException(
                    'Replay conflict: action_id was already used for a different weekly review share payload.',
                    409
                );
            }
            $retrieved = $this->repo->getShareForAssignedMentor((int) $existingByAction['id'], $mentorId, $studentId);
            if ($retrieved === null) {
                throw new RuntimeException('Shared review could not be verified as retrievable by your assigned mentor.', 500);
            }
            return [
                'success'               => true,
                'replayed'              => true,
                'status'                => 'shared',
                'retrievable_by_mentor' => true,
                'share_version'         => (int) $retrieved['share_version'],
                'assigned_mentor'       => $assignedMentor,
                'shared_review'         => $retrieved,
            ];
        }

        if ($fields['what_worked'] === ''
            && $fields['what_got_in_way'] === ''
            && empty($fields['adjustments'])
            && $fields['mentor_question'] === ''
        ) {
            throw new InvalidArgumentException(
                'Please enter at least one reflection, next-week adjustment, or mentor question before sharing.'
            );
        }

        // Sync working draft in student workspace (`status` remains `'draft'` in raw planner state)
        $this->getPlanService()->saveWeeklyReview($studentId, $weekKey, $fields, false);

        // Freeze authoritative weekly execution summary into the immutable snapshot
        $planView = $this->getPlanService()->getFullPlan($studentId, $weekKey, null, false);
        $autoSummary = $planView['weekly_review']['auto_summary'] ?? [];

        $snapshot = [
            'what_worked'     => $fields['what_worked'],
            'what_got_in_way' => $fields['what_got_in_way'],
            'adjustments'     => $fields['adjustments'],
            'mentor_question' => $fields['mentor_question'],
            'auto_summary'    => $autoSummary,
        ];

        $isTestFixture = (bool) get_user_meta($studentId, 'cnm_is_test_fixture', true);
        $created = $this->repo->createSharedSnapshot(
            $studentId,
            $mentorId,
            $weekKey,
            $snapshot,
            $actionId,
            $payloadHash,
            $isTestFixture
        );

        // Confirm persisted review is retrievable through the assigned-mentor query before claiming "Shared"
        $retrieved = $this->repo->getShareForAssignedMentor((int) $created['share']['id'], $mentorId, $studentId);
        if ($retrieved === null) {
            throw new RuntimeException(
                'Weekly review was saved, but retrievability by your assigned mentor could not be verified.',
                500
            );
        }

        // Dispatch live in-app + email notification to the assigned mentor on fresh share
        if (empty($created['replayed'])) {
            try {
                $studentUser = get_userdata($studentId);
                $studentLabel = $studentUser ? (string) $studentUser->display_name : "Student #{$studentId}";
                $dispatcher = new \CNM\Dashboard\Services\Notification\LiveNotificationDispatcher();
                $dispatcher->dispatch($mentorId, 'weekly_review_shared', [
                    'title'        => sprintf('Weekly Review Shared by %s (%s)', $studentLabel, $weekKey),
                    'message'      => sprintf('%s shared their REFOCUS weekly review for %s and is ready for your feedback.', $studentLabel, $weekKey),
                    'type'         => 'weekly_review_shared',
                    'action_url'   => function_exists('home_url') ? home_url('/admin/mentoring?student_id=' . $studentId) : ('/admin/mentoring?student_id=' . $studentId),
                    'action_label' => 'Review Submission',
                ], ['in_app', 'email']);
            } catch (\Throwable $e) {
                error_log('CNM MentorWorkflowService shareWeeklyReview notification error: ' . $e->getMessage());
            }
        }

        return [
            'success'               => true,
            'replayed'              => (bool) $created['replayed'],
            'status'                => 'shared',
            'retrievable_by_mentor' => true,
            'share_version'         => (int) $retrieved['share_version'],
            'assigned_mentor'       => $assignedMentor,
            'shared_review'         => $retrieved,
        ];
    }

    /**
     * Build mentoring state embedded in `PlanJourneyService::getFullPlan()` for the student workspace.
     * Note: Strictly stripped for parent callers via `PlanJourneyService::filterPlanForParent()`.
     */
    public function buildStudentPlanMentoringState(
        int $studentId,
        string $activeWeekKey,
        array $draftReview,
        array $allPlanner
    ): array {
        $assignedMentor = $this->getAssignedMentorForStudent($studentId);
        $latestShare    = $this->repo->getLatestShareForStudentWeek($studentId, $activeWeekKey);
        $feedbackRows   = $this->repo->listFeedbackForStudentWeek($studentId, $activeWeekKey);

        $enrichedFeedback = [];
        foreach ($feedbackRows as $fb) {
            $matchTask = $this->findScheduledMentorTaskInPlanner($allPlanner, (int) $fb['id'], $fb['added_task_id']);
            $fb['is_added_to_plan'] = ($matchTask !== null);
            $fb['added_to_planner'] = ($matchTask !== null);
            $fb['scheduled_task']   = $matchTask;
            $enrichedFeedback[]     = $fb;
        }

        $hasUnsharedChanges = $this->hasUnsharedDraftChanges($draftReview, $latestShare);

        // Verify current retrievability by the student's assigned mentor
        $isRetrievableByCurrentMentor = false;
        if ($latestShare && $assignedMentor) {
            $check = $this->repo->getShareForAssignedMentor(
                (int) $latestShare['id'],
                (int) $assignedMentor['mentor_id'],
                $studentId
            );
            $isRetrievableByCurrentMentor = ($check !== null);
        }

        return [
            'assigned_mentor'              => $assignedMentor,
            'has_assigned_mentor'          => ($assignedMentor !== null),
            'is_shared'                    => ($latestShare !== null && $isRetrievableByCurrentMentor),
            'has_unshared_draft_changes'   => $hasUnsharedChanges,
            'shared_review'                => ($latestShare !== null && $isRetrievableByCurrentMentor) ? [
                'id'            => (int) $latestShare['id'],
                'week_key'      => (string) $latestShare['week_key'],
                'share_version' => (int) $latestShare['share_version'],
                'mentor_id'     => (int) $latestShare['mentor_id'],
                'mentor_name'   => (string) $latestShare['mentor_name'],
                'shared_at'     => (string) $latestShare['shared_at'],
                'snapshot'      => $latestShare['snapshot'] ?? null,
            ] : null,
            'feedback_items'               => $enrichedFeedback,
            'latest_feedback'              => $enrichedFeedback[0] ?? null,
        ];
    }

    /**
     * List students explicitly assigned to `$mentorUserId` (`cnm_assigned_mentor_id === $mentorUserId`).
     * Never exposes private unshared drafts.
     */
    public function listAssignedStudentsForMentor(int $mentorUserId): array {
        $this->assertEligibleMentor($mentorUserId);

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT u.ID, u.display_name, u.user_email
             FROM {$this->wpdb->users} u
             INNER JOIN {$this->wpdb->usermeta} um
                ON um.user_id = u.ID
               AND um.meta_key = 'cnm_assigned_mentor_id'
             WHERE CAST(um.meta_value AS UNSIGNED) = %d
             ORDER BY u.display_name ASC, u.ID ASC",
            $mentorUserId
        ), ARRAY_A) ?: [];

        $doubtsTable = $this->wpdb->prefix . 'cnm_doubts';
        $students = [];

        foreach ($rows as $r) {
            $sid = (int) $r['ID'];
            // Authoritative meta check
            if ((int) get_user_meta($sid, 'cnm_assigned_mentor_id', true) !== $mentorUserId) {
                continue;
            }
            if (get_user_meta($sid, 'cnm_account_disabled', true)) {
                continue;
            }

            $shares = $this->repo->listSharesForStudent($sid, 1);
            $latestShare = $shares[0] ?? null;
            $needsFeedback = false;
            if ($latestShare) {
                $fbForLatest = $this->repo->listFeedbackForShare((int) $latestShare['id']);
                $needsFeedback = empty($fbForLatest);
            }

            $openDoubts = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$doubtsTable}
                 WHERE student_id = %d AND status IN ('open', 'reopened')",
                $sid
            ));

            $students[] = [
                'student_id'             => $sid,
                'display_name'           => (string) $r['display_name'],
                'email'                  => (string) $r['user_email'],
                'target_exam'            => get_user_meta($sid, 'cnm_target_exam', true) ?: null,
                'academic_class'         => get_user_meta($sid, 'cnm_academic_class', true) ?: (get_user_meta($sid, 'cnm_class', true) ?: null),
                'assigned_at'            => get_user_meta($sid, 'cnm_mentor_assigned_at', true) ?: null,
                'has_shared_review'      => ($latestShare !== null),
                'latest_shared_week_key' => $latestShare['week_key'] ?? null,
                'latest_share_version'   => $latestShare ? (int) $latestShare['share_version'] : 0,
                'latest_shared_at'       => $latestShare['shared_at'] ?? null,
                'needs_feedback'         => $needsFeedback,
                'open_doubts_count'      => $openDoubts,
            ];
        }

        return $students;
    }

    /**
     * Founder / Administrator Cohort Mentorship Overview (Read-Only Batched Telemetry).
     *
     * Never exposes private unshared weekly review drafts. Surfaces assigned mentor-scholar pairs,
     * shared review status, pending feedback queue, and unassigned real scholars count.
     *
     * @return array<string, mixed>
     */
    public function getCohortMentorshipOverview(): array {
        $sharesTable   = $this->wpdb->prefix . 'cnm_mentor_shared_reviews';
        $feedbackTable = $this->wpdb->prefix . 'cnm_mentor_feedback';
        $doubtsTable   = $this->wpdb->prefix . 'cnm_doubts';

        $assignedRows = $this->wpdb->get_results(
            "SELECT u.ID AS student_id, u.display_name AS student_name, u.user_login AS student_login, u.user_email AS student_email,
                    CAST(um.meta_value AS UNSIGNED) AS mentor_id,
                    m.display_name AS mentor_name, m.user_email AS mentor_email
             FROM {$this->wpdb->users} u
             INNER JOIN {$this->wpdb->usermeta} um
                ON um.user_id = u.ID
               AND um.meta_key = 'cnm_assigned_mentor_id'
               AND CAST(um.meta_value AS UNSIGNED) > 0
             LEFT JOIN {$this->wpdb->users} m
                ON m.ID = CAST(um.meta_value AS UNSIGNED)
             ORDER BY u.display_name ASC, u.ID ASC",
            ARRAY_A
        ) ?: [];

        // Batched latest share per student
        $latestShareByStudent = [];
        $totalSharedReviews = 0;
        $hasSharesTable = ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $sharesTable)) === $sharesTable);
        if ($hasSharesTable) {
            $totalSharedReviews = (int) $this->wpdb->get_var("SELECT COUNT(*) FROM {$sharesTable}");
            $shareRows = $this->wpdb->get_results(
                "SELECT id, student_id, week_key, share_version, shared_at
                 FROM {$sharesTable}
                 ORDER BY id DESC
                 LIMIT 500",
                ARRAY_A
            ) ?: [];
            foreach ($shareRows as $sr) {
                $sid = (int) ($sr['student_id'] ?? 0);
                if ($sid > 0 && !isset($latestShareByStudent[$sid])) {
                    $latestShareByStudent[$sid] = $sr;
                }
            }
        }

        // Batched feedback counts for latest shares
        $fbCountByShare = [];
        $hasFeedbackTable = ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $feedbackTable)) === $feedbackTable);
        if ($hasFeedbackTable && !empty($latestShareByStudent)) {
            $shareIds = array_values(array_map(static fn($s) => (int) $s['id'], $latestShareByStudent));
            $ph = implode(',', array_fill(0, count($shareIds), '%d'));
            $fbRows = $this->wpdb->get_results(
                $this->wpdb->prepare(
                    "SELECT shared_review_id, COUNT(*) AS cnt FROM {$feedbackTable} WHERE shared_review_id IN ({$ph}) GROUP BY shared_review_id",
                    $shareIds
                ),
                ARRAY_A
            ) ?: [];
            foreach ($fbRows as $fr) {
                $fbCountByShare[(int) $fr['shared_review_id']] = (int) $fr['cnt'];
            }
        }

        // Batched open doubts per assigned student
        $openDoubtsByStudent = [];
        $hasDoubtsTable = ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $doubtsTable)) === $doubtsTable);
        if ($hasDoubtsTable && !empty($assignedRows)) {
            $assignedIds = array_values(array_unique(array_map(static fn($r) => (int) $r['student_id'], $assignedRows)));
            $ph = implode(',', array_fill(0, count($assignedIds), '%d'));
            $doubtRows = $this->wpdb->get_results(
                $this->wpdb->prepare(
                    "SELECT student_id, COUNT(*) AS cnt FROM {$doubtsTable} WHERE student_id IN ({$ph}) AND status IN ('open', 'reopened') GROUP BY student_id",
                    $assignedIds
                ),
                ARRAY_A
            ) ?: [];
            foreach ($doubtRows as $dr) {
                $openDoubtsByStudent[(int) $dr['student_id']] = (int) $dr['cnt'];
            }
        }

        // Pre-warm WP user & meta caches in bulk (0 N+1 queries)
        $allStudentUsers = get_users(['role' => 'student', 'number' => 500]);
        $studentById = [];
        $allCacheIds = [];
        foreach ($allStudentUsers as $su) {
            if ($su instanceof WP_User && $su->ID > 0) {
                $studentById[(int) $su->ID] = $su;
                $allCacheIds[] = (int) $su->ID;
            }
        }
        foreach ($assignedRows as $ar) {
            $sid = (int) ($ar['student_id'] ?? 0);
            $mid = (int) ($ar['mentor_id'] ?? 0);
            if ($sid > 0) $allCacheIds[] = $sid;
            if ($mid > 0) $allCacheIds[] = $mid;
        }
        $allCacheIds = array_values(array_unique($allCacheIds));
        if (!empty($allCacheIds)) {
            cache_users($allCacheIds);
            update_meta_cache('user', $allCacheIds);
        }

        $isFixtureFn = static function (WP_User $uObj): bool {
            if (class_exists(\CNM\Dashboard\App\Controllers\AdminController::class)) {
                return \CNM\Dashboard\App\Controllers\AdminController::isFixtureStudent($uObj);
            }
            $l = strtolower((string) $uObj->user_login);
            $e = strtolower((string) $uObj->user_email);
            return str_starts_with($l, 'demo_') || str_starts_with($l, 'test_') || str_contains($e, '@example.com');
        };

        $cohortStudents = [];
        $assignedRealSet = [];
        $pendingFeedbackCount = 0;

        foreach ($assignedRows as $r) {
            $sid = (int) ($r['student_id'] ?? 0);
            $mid = (int) ($r['mentor_id'] ?? 0);
            if ($sid <= 0 || $mid <= 0) {
                continue;
            }
            if (get_user_meta($sid, 'cnm_account_disabled', true)) {
                continue;
            }
            $mentorObj = get_userdata($mid);
            if (!$mentorObj || !OnboardingJourneyService::isEligibleMentor($mentorObj)) {
                continue;
            }
            $studentObj = $studentById[$sid] ?? get_userdata($sid);
            $isFixture = ($studentObj instanceof WP_User) ? $isFixtureFn($studentObj) : false;
            if (!$isFixture) {
                $assignedRealSet[$sid] = true;
            }

            $latestShare = $latestShareByStudent[$sid] ?? null;
            $needsFeedback = false;
            if ($latestShare) {
                $needsFeedback = (($fbCountByShare[(int) $latestShare['id']] ?? 0) === 0);
                if ($needsFeedback) {
                    $pendingFeedbackCount++;
                }
            }

            $cohortStudents[] = [
                'student_id'             => $sid,
                'display_name'           => (string) ($r['student_name'] ?? ('Scholar #' . $sid)),
                'email'                  => (string) ($r['student_email'] ?? ''),
                'target_exam'            => get_user_meta($sid, 'cnm_target_exam', true) ?: (get_user_meta($sid, 'cnm_dream_target', true) ?: null),
                'academic_class'         => get_user_meta($sid, 'cnm_academic_class', true) ?: (get_user_meta($sid, 'cnm_class', true) ?: null),
                'assigned_at'            => get_user_meta($sid, 'cnm_mentor_assigned_at', true) ?: null,
                'mentor_id'              => $mid,
                'mentor_name'            => (string) ($mentorObj->display_name ?? ('Mentor #' . $mid)),
                'is_fixture'             => $isFixture,
                'has_shared_review'      => ($latestShare !== null),
                'latest_shared_week_key' => $latestShare['week_key'] ?? null,
                'latest_share_version'   => $latestShare ? (int) $latestShare['share_version'] : 0,
                'latest_shared_at'       => $latestShare['shared_at'] ?? null,
                'needs_feedback'         => $needsFeedback,
                'open_doubts_count'      => (int) ($openDoubtsByStudent[$sid] ?? 0),
            ];
        }

        // Count real scholars & unassigned real scholars
        $realStudentsCount = 0;
        $unassignedRealCount = 0;
        foreach ($studentById as $suId => $suObj) {
            if ($isFixtureFn($suObj)) {
                continue;
            }
            $realStudentsCount++;
            if (!isset($assignedRealSet[$suId])) {
                $unassignedRealCount++;
            }
        }

        return [
            'assigned_pairs_count'    => count($cohortStudents),
            'real_assigned_count'     => count($assignedRealSet),
            'real_students_count'     => $realStudentsCount,
            'unassigned_real_count'   => $unassignedRealCount,
            'total_shared_reviews'    => $totalSharedReviews,
            'pending_feedback_count'  => $pendingFeedbackCount,
            'cohort_students'         => $cohortStudents,
        ];
    }

    /**
     * Retrieve an assigned student's shared weekly review snapshot, feedback history,
     * clearly separated learning evidence, and connected contextual doubts.
     *
     * Private unshared review drafts are NEVER accessed or returned here.
     */
    public function getStudentWorkspaceForMentor(int $mentorUserId, int $studentId, ?string $weekKey = null, bool $allowAdminOversight = false): array {
        if ($allowAdminOversight) {
            $this->assertEligibleMentor($mentorUserId);
            if ($studentId <= 0) {
                throw new InvalidArgumentException('Invalid student_id.');
            }
            $assigned = $this->getAssignedMentorForStudent($studentId);
            if (!$assigned) {
                throw new RuntimeException('This scholar does not have an assigned mentor yet.', 404);
            }
            $isOversightReadOnly = ((int) $assigned['mentor_id'] !== $mentorUserId);
        } else {
            $assigned = $this->assertMentorAssignedToStudent($mentorUserId, $studentId);
            $isOversightReadOnly = false;
        }

        $studentUser = get_userdata($studentId);
        if (!$studentUser) {
            throw new RuntimeException('Assigned student record not found.', 404);
        }

        $allShares = $this->repo->listSharesForStudent($studentId, 20);
        if ($weekKey !== null && trim($weekKey) !== '') {
            $weekKey = trim($weekKey);
            if (!preg_match('/^\d{4}-W\d{2}$/', $weekKey)) {
                throw new InvalidArgumentException('Invalid week_key. Expected format YYYY-Www.');
            }
            $effectiveWeekKey = $weekKey;
        } elseif (!empty($allShares)) {
            $effectiveWeekKey = (string) $allShares[0]['week_key'];
        } else {
            $effectiveWeekKey = wp_date('o-\WW');
        }

        $activeShare = $this->repo->getLatestShareForStudentWeek($studentId, $effectiveWeekKey);
        $rawState    = $this->getToolRepo()->getCurrentState($studentId, 'power_planner', 'default');
        $rawData     = $rawState ? ($rawState->data_decoded ?? (json_decode($rawState->data ?? '', true) ?: [])) : [];
        $allPlanner  = is_array($rawData['planner'] ?? null) ? $rawData['planner'] : [];

        $feedbackList = [];
        if ($activeShare) {
            foreach ($this->repo->listFeedbackForShare((int) $activeShare['id']) as $fb) {
                $matchTask = $this->findScheduledMentorTaskInPlanner($allPlanner, (int) $fb['id'], $fb['added_task_id']);
                $fb['is_added_to_plan'] = ($matchTask !== null);
                $fb['scheduled_task']   = $matchTask ? [
                    'id'             => $matchTask['id'],
                    'title'          => $matchTask['title'],
                    'scheduled_date' => $matchTask['scheduled_date'],
                    'is_completed'   => $matchTask['is_completed'],
                ] : null;
                $feedbackList[] = $fb;
            }
        }

        // Summarize available shared weeks (latest version per week)
        $sharedWeeks = [];
        $seenWeeks = [];
        foreach ($allShares as $sh) {
            $wk = (string) $sh['week_key'];
            if (!isset($seenWeeks[$wk])) {
                $seenWeeks[$wk] = true;
                $sharedWeeks[] = [
                    'week_key'      => $wk,
                    'share_id'      => (int) $sh['id'],
                    'share_version' => (int) $sh['share_version'],
                    'shared_at'     => (string) $sh['shared_at'],
                ];
            }
        }

        $evidence = $this->buildSeparatedLearningEvidence($studentId, $effectiveWeekKey);
        $submittedSnapshot = null;
        $subsequentActivity = null;
        if ($activeShare !== null) {
            $submittedSnapshot = $this->filterSnapshotForMentor($activeShare);
            $activeShare['snapshot'] = $submittedSnapshot['snapshot'];
            $subsequentActivity = $this->buildSubsequentActivityAfterShare(
                $studentId,
                $effectiveWeekKey,
                (string) ($activeShare['shared_at'] ?? '')
            );
        }

        return [
            'success'               => true,
            'is_oversight_readonly' => $isOversightReadOnly,
            'assigned_mentor'       => $assigned,
            'student'             => [
                'student_id'     => $studentId,
                'display_name'   => (string) $studentUser->display_name,
                'email'          => (string) $studentUser->user_email,
                'target_exam'    => get_user_meta($studentId, 'cnm_target_exam', true) ?: null,
                'academic_class' => get_user_meta($studentId, 'cnm_academic_class', true) ?: (get_user_meta($studentId, 'cnm_class', true) ?: null),
            ],
            'active_week_key'     => $effectiveWeekKey,
            'shared_weeks'        => $sharedWeeks,
            'shared_review'       => $activeShare,
            'submitted_snapshot'  => $submittedSnapshot,
            'subsequent_activity' => $subsequentActivity,
            'feedback_history'    => $feedbackList,
            'learning_evidence'   => $evidence,
        ];
    }

    /**
     * Filter a shared review snapshot according to its recorded privacy flags so unshared private reflections
     * or distraction notes are never exposed to the mentor.
     *
     * @param array<string, mixed> $shareRow
     * @return array<string, mixed>
     */
    protected function filterSnapshotForMentor(array $shareRow): array {
        $snap = is_array($shareRow['snapshot'] ?? null) ? $shareRow['snapshot'] : [];
        $flags = is_array($shareRow['privacy_flags'] ?? null) ? $shareRow['privacy_flags'] : [];
        $includeReflections = array_key_exists('include_reflections', $flags)
            ? !empty($flags['include_reflections'])
            : true; // Legacy 8.19.0 shares without privacy_flags included the submitted fields
        $includeDistractionNotes = !empty($flags['include_distraction_notes']);

        if (!$includeReflections) {
            $snap['what_worked'] = '';
            $snap['what_got_in_way'] = '';
            $snap['what_will_change'] = '';
            $snap['blockers'] = [];
            $snap['reflections_included'] = false;
        } else {
            $snap['reflections_included'] = true;
        }

        if (!$includeDistractionNotes && isset($snap['step1_summary']['contextual_evidence']['focus_blocks'])
            && is_array($snap['step1_summary']['contextual_evidence']['focus_blocks'])
        ) {
            foreach ($snap['step1_summary']['contextual_evidence']['focus_blocks'] as &$fbItem) {
                if (is_array($fbItem)) {
                    unset($fbItem['distraction_notes'], $fbItem['quick_note']);
                }
            }
            unset($fbItem);
        }
        $snap['distraction_notes_included'] = $includeDistractionNotes;

        return [
            'share_id'                   => (int) ($shareRow['id'] ?? 0),
            'week_key'                   => (string) ($shareRow['week_key'] ?? ''),
            'share_version'              => (int) ($shareRow['share_version'] ?? 1),
            'shared_at'                  => (string) ($shareRow['shared_at'] ?? ''),
            'evidence_kind'              => 'submitted_snapshot',
            'label'                      => 'Submitted review snapshot (as of ' . (string) ($shareRow['shared_at'] ?? '') . ')',
            'reflections_included'       => $snap['reflections_included'],
            'distraction_notes_included' => $includeDistractionNotes,
            'snapshot'                   => $snap,
        ];
    }

    /**
     * Build live activity recorded AFTER `$sharedAt` so the mentor workspace explicitly distinguishes
     * submitted snapshot evidence from subsequent student activity.
     *
     * @return array<string, mixed>
     */
    protected function buildSubsequentActivityAfterShare(int $studentId, string $weekKey, string $sharedAt): array {
        $tasksAfter = [];
        $focusAfter = [];
        $attemptsAfter = [];

        if ($sharedAt !== '') {
            $rawState = $this->getToolRepo()->getCurrentState($studentId, 'power_planner', 'default');
            $rawData  = $rawState ? ($rawState->data_decoded ?? (json_decode($rawState->data ?? '', true) ?: [])) : [];
            $planner  = is_array($rawData['planner'] ?? null) ? $rawData['planner'] : [];
            foreach ($planner as $dateStr => $dayObj) {
                foreach (($dayObj['blocks'] ?? []) as $blk) {
                    if (!is_array($blk) || ($blk['status'] ?? '') === 'Cancelled') {
                        continue;
                    }
                    $completedAt = (string) ($blk['completed_at'] ?? ($blk['updated_at'] ?? ''));
                    if (!empty($blk['is_completed']) && $completedAt !== '' && strcmp($completedAt, $sharedAt) > 0) {
                        $tasksAfter[] = [
                            'id'             => (string) ($blk['id'] ?? ''),
                            'title'          => (string) ($blk['title'] ?? ''),
                            'subject'        => (string) ($blk['subject'] ?? 'General'),
                            'scheduled_date' => (string) $dateStr,
                            'completed_at'   => $completedAt,
                        ];
                    }
                }
            }

            $focusTable = $this->wpdb->prefix . 'cnm_focus_sessions';
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $focusTable)) === $focusTable) {
                $fRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT session_id, objective, subject_label AS subject, duration_seconds, completion_status, started_at, completed_at
                     FROM {$focusTable}
                     WHERE student_id = %d AND COALESCE(completed_at, started_at) > %s
                     ORDER BY started_at DESC LIMIT 10",
                    $studentId,
                    $sharedAt
                ), ARRAY_A) ?: [];
                foreach ($fRows as $fr) {
                    $focusAfter[] = [
                        'session_id'        => (int) $fr['session_id'],
                        'objective'         => (string) ($fr['objective'] ?? 'Focus Block'),
                        'subject'           => (string) ($fr['subject'] ?? 'General'),
                        'duration_minutes'  => (int) round(((int) ($fr['duration_seconds'] ?? 0)) / 60),
                        'completion_status' => (string) ($fr['completion_status'] ?? 'completed'),
                        'recorded_at'       => (string) ($fr['completed_at'] ?: $fr['started_at']),
                    ];
                }
            }

            $attemptsTable = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $attemptsTable)) === $attemptsTable) {
                $aRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT id, checkpoint_id, lesson_id, total_questions, correct_count, submitted_at
                     FROM {$attemptsTable}
                     WHERE student_id = %d AND status = 'completed' AND submitted_at > %s
                     ORDER BY submitted_at DESC LIMIT 10",
                    $studentId,
                    $sharedAt
                ), ARRAY_A) ?: [];
                foreach ($aRows as $ar) {
                    $attemptsAfter[] = [
                        'attempt_id'      => (int) $ar['id'],
                        'checkpoint_id'   => (int) $ar['checkpoint_id'],
                        'lesson_id'       => (int) $ar['lesson_id'],
                        'total_questions' => (int) $ar['total_questions'],
                        'correct_count'   => (int) $ar['correct_count'],
                        'submitted_at'    => (string) $ar['submitted_at'],
                    ];
                }
            }
        }

        return [
            'evidence_kind'                   => 'subsequent_activity',
            'shared_at_cutoff'                => $sharedAt,
            'label'                           => 'Subsequent activity after submission',
            'policy_note'                     => 'Activity recorded after the student submitted this review snapshot is shown separately from the submitted snapshot.',
            'has_subsequent_activity'         => (!empty($tasksAfter) || !empty($focusAfter) || !empty($attemptsAfter)),
            'tasks_completed_after_share'     => $tasksAfter,
            'focus_sessions_after_share'      => $focusAfter,
            'checkpoint_attempts_after_share' => $attemptsAfter,
        ];
    }

    /**
     * Build learning evidence strictly separating:
     *  1. Independent practice (server-assessed independent solves, spaced reassessments, verified test scores)
     *  2. Assisted activity (hint-assisted and solution-viewed practice — never counted as independent solves)
     *  3. Self-reported task completion (canonical planner blocks completed against "Done means..." criteria)
     *  4. Contextual lesson doubts (existing Chapter Workspace / Doubt Desk threads)
     */
    public function buildSeparatedLearningEvidence(int $studentId, string $weekKey): array {
        $attemptsTable   = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        $eventsTable     = $this->wpdb->prefix . 'cnm_practice_events';
        $reassessTable   = $this->wpdb->prefix . 'cnm_practice_reassessments';
        $scoresTable     = $this->wpdb->prefix . 'cnm_test_scores';
        $recordsTable    = $this->wpdb->prefix . 'cnm_test_records';
        $lessonsTable    = $this->wpdb->prefix . 'cnm_course_lessons';

        // 1 & 2. Assessed Independent Practice vs Assisted / Solution-Viewed Activity
        $completedAttempts = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT a.id, a.checkpoint_id, a.lesson_id, a.attempt_number, a.score_percentage,
                    a.total_questions, a.correct_count, a.detailed_results, a.submitted_at,
                    l.title AS lesson_title
             FROM {$attemptsTable} a
             LEFT JOIN {$lessonsTable} l ON l.id = a.lesson_id
             WHERE a.student_id = %d AND a.status = 'completed'
             ORDER BY a.submitted_at DESC, a.id DESC
             LIMIT 30",
            $studentId
        ), ARRAY_A) ?: [];

        $practiceRepo = $this->getPracticeRepo();
        $latestPerCheckpoint = [];
        foreach ($completedAttempts as $att) {
            $cid = (int) $att['checkpoint_id'];
            if (!isset($latestPerCheckpoint[$cid])) {
                $latestPerCheckpoint[$cid] = $att;
            }
        }

        $indSolvedTotal    = 0;
        $indCorrectTotal   = 0;
        $indIncorrectTotal = 0;
        $asstCorrectTotal  = 0;
        $asstIncorrectTotal= 0;
        $solCorrectTotal   = 0;
        $solIncorrectTotal = 0;
        $attemptSummaries  = [];
        $completedScopeKeys = [];

        foreach ($latestPerCheckpoint as $cid => $att) {
            $attNum = (int) $att['attempt_number'];
            $completedScopeKeys[$cid . ':' . $attNum] = true;
            $detailed = json_decode((string) ($att['detailed_results'] ?? '[]'), true);
            if (!is_array($detailed)) {
                $detailed = [];
            }

            $sum = $practiceRepo->buildSummary($studentId, $cid, $attNum, $detailed);
            $c   = $sum['counts'] ?? [];

            $indSolvedTotal     += (int) ($sum['independently_solved'] ?? 0);
            $indCorrectTotal    += (int) ($c['independent_correct'] ?? 0);
            $indIncorrectTotal  += (int) ($c['independent_incorrect'] ?? 0);
            $asstCorrectTotal   += (int) ($c['assisted_correct'] ?? 0);
            $asstIncorrectTotal += (int) ($c['assisted_incorrect'] ?? 0);
            $solCorrectTotal    += (int) ($c['solution_viewed_correct'] ?? 0);
            $solIncorrectTotal  += (int) ($c['solution_viewed_incorrect'] ?? 0);

            $attemptSummaries[] = [
                'checkpoint_id'        => $cid,
                'lesson_id'            => (int) $att['lesson_id'],
                'lesson_title'         => (string) ($att['lesson_title'] ?: ('Lesson #' . (int) $att['lesson_id'])),
                'attempt_number'       => $attNum,
                'total_questions'      => (int) ($sum['total_questions'] ?? $att['total_questions']),
                'independently_solved' => (int) ($sum['independently_solved'] ?? 0),
                'assisted_questions'   => (int) (($c['assisted_correct'] ?? 0) + ($c['assisted_incorrect'] ?? 0)),
                'solution_viewed'      => (int) (($c['solution_viewed_correct'] ?? 0) + ($c['solution_viewed_incorrect'] ?? 0)),
                'submitted_at'         => $att['submitted_at'] ?? null,
            ];
        }

        // Also capture any in-progress hint/solution engagement events not yet submitted
        $rawEvents = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT checkpoint_id, attempt_number, question_id, event_type, bypassed_attempt
             FROM {$eventsTable}
             WHERE student_id = %d",
            $studentId
        ), ARRAY_A) ?: [];

        $inProgressHintQuestions = [];
        $inProgressSolutionQuestions = [];
        $bypassedAttemptEvents = 0;

        foreach ($rawEvents as $ev) {
            if (!empty($ev['bypassed_attempt'])) {
                $bypassedAttemptEvents++;
            }
            $scopeKey = ((int) $ev['checkpoint_id']) . ':' . ((int) $ev['attempt_number']);
            if (isset($completedScopeKeys[$scopeKey])) {
                continue;
            }
            $qKey = $scopeKey . ':' . ((int) $ev['question_id']);
            if ($ev['event_type'] === PracticeLoopRepository::EVENT_SOLUTION) {
                $inProgressSolutionQuestions[$qKey] = true;
                unset($inProgressHintQuestions[$qKey]);
            } elseif ($ev['event_type'] === PracticeLoopRepository::EVENT_HINT && !isset($inProgressSolutionQuestions[$qKey])) {
                $inProgressHintQuestions[$qKey] = true;
            }
        }

        // Spaced reassessments (independent reassessment of captured mistakes)
        $reassessRows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id, lesson_id, question_id, status, due_date, attempt_count, passed_at
             FROM {$reassessTable}
             WHERE student_id = %d
             ORDER BY updated_at DESC, id DESC",
            $studentId
        ), ARRAY_A) ?: [];

        $reassessPassed = 0;
        $reassessPending = 0;
        foreach ($reassessRows as $rr) {
            if (($rr['status'] ?? '') === 'passed') {
                $reassessPassed++;
            } else {
                $reassessPending++;
            }
        }

        // Verified test scores (`wp_cnm_test_scores` uses PK `score_id`)
        $testScores = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT s.score_id, s.score_obtained, s.max_marks, s.score_percentage,
                    s.is_manual, s.submitted_at,
                    COALESCE(r.test_name, s.test_name_custom, 'Assessment') AS test_name
             FROM {$scoresTable} s
             LEFT JOIN {$recordsTable} r ON r.test_id = s.test_id
             WHERE s.student_id = %d
             ORDER BY s.submitted_at DESC, s.score_id DESC
             LIMIT 5",
            $studentId
        ), ARRAY_A) ?: [];

        $formattedScores = array_map(static function (array $sc): array {
            return [
                'score_id'         => (int) $sc['score_id'],
                'test_name'        => (string) $sc['test_name'],
                'score_obtained'   => isset($sc['score_obtained']) ? (float) $sc['score_obtained'] : null,
                'max_marks'        => isset($sc['max_marks']) ? (float) $sc['max_marks'] : null,
                'score_percentage' => isset($sc['score_percentage']) ? (float) $sc['score_percentage'] : null,
                'is_manual'        => !empty($sc['is_manual']),
                'submitted_at'     => $sc['submitted_at'] ?? null,
            ];
        }, $testScores);

        // 3. Self-Reported Task Completion (Canonical Planner — strictly excludes private review drafts & outcome notes)
        $planView = $this->getPlanService()->getFullPlan($studentId, $weekKey, null, false);
        $selfReportedTasks = [];
        foreach (($planView['week_schedule'] ?? []) as $day) {
            foreach (($day['blocks'] ?? []) as $blk) {
                if (($blk['status'] ?? '') === 'Cancelled') {
                    continue;
                }
                $selfReportedTasks[] = [
                    'id'                   => (string) $blk['id'],
                    'title'                => (string) $blk['title'],
                    'subject'              => (string) $blk['subject'],
                    'task_type'            => (string) $blk['task_type'],
                    'scheduled_date'       => (string) $blk['scheduled_date'],
                    'duration_minutes'     => (int) $blk['duration'],
                    'completion_criterion' => (string) ($blk['completion_criterion'] ?? ''),
                    'is_completed'         => !empty($blk['is_completed']),
                    'completed_at'         => $blk['completed_at'] ?? null,
                    'self_reported'        => true,
                    'evidence_category'    => 'self_reported_task_completion',
                ];
            }
        }
        $autoSum = $planView['weekly_review']['auto_summary'] ?? [];

        // 4. Connected Contextual Lesson Doubts (reusing canonical DoubtRepository — no second doubt inbox)
        $rawDoubts = $this->getDoubtRepo()->getDoubtsForStudent($studentId, [], 15, 0);
        $lessonTitleCache = [];
        $contextualDoubts = [];
        foreach ($rawDoubts as $dbt) {
            $lid = (int) ($dbt['lesson_id'] ?? 0);
            if ($lid > 0 && !array_key_exists($lid, $lessonTitleCache)) {
                $lessonTitleCache[$lid] = (string) ($this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT title FROM {$lessonsTable} WHERE id = %d LIMIT 1",
                    $lid
                )) ?: ('Lesson #' . $lid));
            }
            $refType = (string) ($dbt['reference_type'] ?? 'general');
            $refLabel = 'Lesson Concept';
            if ($refType === 'video_timestamp' && isset($dbt['video_timestamp_seconds']) && $dbt['video_timestamp_seconds'] !== null) {
                $sec = max(0, (int) $dbt['video_timestamp_seconds']);
                $refLabel = sprintf('Video %02d:%02d', intdiv($sec, 60), $sec % 60);
            } elseif ($refType === 'checkpoint_question' && !empty($dbt['question_id'])) {
                $refLabel = 'Question #' . (int) $dbt['question_id'];
            }

            $contextualDoubts[] = [
                'id'                      => (int) $dbt['id'],
                'doubt_uid'               => (string) ($dbt['doubt_uid'] ?? ''),
                'lesson_id'               => $lid,
                'lesson_title'            => $lessonTitleCache[$lid] ?? 'Lesson',
                'subject_name'            => (string) ($dbt['subject_name'] ?? 'General'),
                'topic_name'              => (string) ($dbt['topic_name'] ?? ''),
                'title'                   => (string) ($dbt['title'] ?? ''),
                'reference_type'          => $refType,
                'reference_label'         => $refLabel,
                'video_timestamp_seconds' => $dbt['video_timestamp_seconds'] ?? null,
                'status'                  => (string) ($dbt['status'] ?? 'open'),
                'replies_count'           => (int) ($dbt['replies_count'] ?? 0),
                'last_activity_at'        => $dbt['last_activity_at'] ?? null,
                'doubt_desk_url'          => home_url('/admin/doubts?search=' . rawurlencode((string) ($dbt['title'] ?? ''))),
            ];
        }

        $hintAssistedTotal = $asstCorrectTotal + $asstIncorrectTotal + count($inProgressHintQuestions);
        $solutionViewedTotal = $solCorrectTotal + $solIncorrectTotal + count($inProgressSolutionQuestions);

        return [
            'independent_practice' => [
                'evidence_type'                      => 'independent_practice',
                'label'                              => 'Independent Practice (Assessed)',
                'policy_note'                        => 'Counts only server-assessed questions answered without hints or viewing the worked solution, plus independent spaced reassessments and recorded test scores.',
                'independently_solved_questions'     => $indSolvedTotal,
                'independent_attempts_total'         => $indCorrectTotal + $indIncorrectTotal,
                'independent_correct'                => $indCorrectTotal,
                'independent_incorrect'              => $indIncorrectTotal,
                'completed_practice_sets'            => count($attemptSummaries),
                'reassessments_passed_independently' => $reassessPassed,
                'reassessments_pending_or_scheduled' => $reassessPending,
                'recent_practice_attempts'           => $attemptSummaries,
                'recent_test_scores'                 => $formattedScores,
            ],
            'assisted_activity' => [
                'evidence_type'                  => 'assisted_activity',
                'label'                          => 'Assisted & Solution-Viewed Activity',
                'policy_note'                    => 'Hint-assisted and solution-viewed questions are tracked separately and never count as independent solves.',
                'hint_assisted_questions'        => $hintAssistedTotal,
                'solution_viewed_questions'      => $solutionViewedTotal,
                'assisted_correct'               => $asstCorrectTotal,
                'assisted_incorrect'             => $asstIncorrectTotal,
                'solution_viewed_correct'        => $solCorrectTotal,
                'solution_viewed_incorrect'      => $solIncorrectTotal,
                'in_progress_hint_questions'     => count($inProgressHintQuestions),
                'in_progress_solution_questions' => count($inProgressSolutionQuestions),
                'bypassed_attempt_events'        => $bypassedAttemptEvents,
                'counts_as_independent_solve'    => false,
            ],
            'self_reported_execution' => [
                'evidence_type'                => 'self_reported_task_completion',
                'self_reported'                => true,
                'label'                        => 'Self-Reported Study Task Completion',
                'policy_note'                  => 'Student-confirmed planner tasks ("Done means..." criteria) for ' . $weekKey . '. Self-reported execution is separate from assessed practice scores.',
                'week_key'                     => $weekKey,
                'week_label'                   => (string) ($planView['week_bounds']['label'] ?? $weekKey),
                'scheduled_tasks'              => (int) ($autoSum['total_scheduled'] ?? 0),
                'self_reported_completed_tasks'=> (int) ($autoSum['total_completed'] ?? 0),
                'unfinished_tasks'             => (int) ($autoSum['total_unfinished'] ?? 0),
                'recorded_minutes'             => (int) ($autoSum['total_minutes'] ?? 0),
                'recorded_hours'               => (float) ($autoSum['total_hours'] ?? 0.0),
                'tasks'                        => $selfReportedTasks,
            ],
            'contextual_doubts' => [
                'label'          => 'Contextual Lesson Doubts (Doubt Desk)',
                'doubt_desk_url' => home_url('/admin/doubts'),
                'total_count'    => count($contextualDoubts),
                'open_count'     => count(array_filter($contextualDoubts, static fn($d) => in_array($d['status'], ['open', 'reopened'], true))),
                'items'          => $contextualDoubts,
            ],
        ];
    }

    /**
     * Assigned mentor submits strategy feedback and a concrete suggested next action for a shared review.
     */
    public function submitFeedback(int $mentorUserId, int $sharedReviewId, array $payload, string $actionId): array {
        $this->assertEligibleMentor($mentorUserId);

        if ($sharedReviewId <= 0) {
            throw new InvalidArgumentException('Invalid shared_review_id.');
        }
        $actionId = trim($actionId);
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }

        $share = $this->repo->getShareById($sharedReviewId);
        if (!$share) {
            throw new RuntimeException('Shared weekly review not found.', 404);
        }

        $studentId = (int) $share['student_id'];
        // Enforce assignment-based access server-side
        $this->assertMentorAssignedToStudent($mentorUserId, $studentId);

        $feedbackText = trim(sanitize_textarea_field((string) ($payload['feedback_text'] ?? '')));
        $clarificationQuestion = isset($payload['clarification_question'])
            ? trim(sanitize_textarea_field((string) $payload['clarification_question']))
            : '';

        if ($feedbackText === '' && $clarificationQuestion === '') {
            throw new InvalidArgumentException('Mentor feedback text is required.');
        }
        if ($feedbackText === '' && $clarificationQuestion !== '') {
            $feedbackText = $clarificationQuestion;
        }

        $rawProposals = is_array($payload['proposals'] ?? null) ? $payload['proposals'] : [];
        $rawAction = is_array($payload['suggested_action'] ?? null) ? $payload['suggested_action'] : [];
        if (empty($rawAction) && !empty($rawProposals) && is_array($rawProposals[0] ?? null)) {
            $rawAction = $rawProposals[0];
        }

        $title = trim(sanitize_text_field((string) ($rawAction['title'] ?? ($payload['action_title'] ?? ''))));
        if ($title === '') {
            throw new InvalidArgumentException('A concrete suggested next action title is required.');
        }

        $criterion = trim(sanitize_textarea_field((string) ($rawAction['completion_criterion'] ?? ($payload['completion_criterion'] ?? ''))));
        if ($criterion === '') {
            throw new InvalidArgumentException('Suggested next action requires an explicit "Done means..." completion criterion.');
        }

        $subject = trim(sanitize_text_field((string) ($rawAction['subject'] ?? 'General'))) ?: 'General';
        $taskType = trim(sanitize_text_field((string) ($rawAction['task_type'] ?? 'Practice'))) ?: 'Practice';
        $isUntimed = !empty($rawAction['is_untimed']);
        $duration = isset($rawAction['duration_minutes']) ? (int) $rawAction['duration_minutes'] : 30;
        if (!$isUntimed && ($duration < 5 || $duration > 480)) {
            throw new InvalidArgumentException('Suggested action duration must be between 5 and 480 minutes.');
        }

        $targetDate = null;
        if (!empty($rawAction['target_date'])) {
            $candidateDate = trim(sanitize_text_field((string) $rawAction['target_date']));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $candidateDate)) {
                throw new InvalidArgumentException('Suggested action target_date must use YYYY-MM-DD format.');
            }
            $parts = explode('-', $candidateDate);
            if (!checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
                throw new InvalidArgumentException('Suggested action target_date is not a valid calendar date.');
            }
            $targetDate = $candidateDate;
        }

        $lessonId = !empty($rawAction['lesson_id']) ? (int) $rawAction['lesson_id'] : null;
        if ($lessonId !== null && $lessonId <= 0) {
            $lessonId = null;
        }

        $suggestedAction = [
            'title'                => $title,
            'subject'              => $subject,
            'task_type'            => $taskType,
            'duration_minutes'     => $duration,
            'completion_criterion' => $criterion,
            'target_date'          => $targetDate,
            'lesson_id'            => $lessonId,
        ];

        $normalizedProposals = [];
        if (!empty($rawProposals)) {
            foreach (array_values($rawProposals) as $idx => $rp) {
                if (!is_array($rp)) {
                    continue;
                }
                $pTitle = trim(sanitize_text_field((string) ($rp['title'] ?? '')));
                if ($pTitle === '') {
                    continue;
                }
                $pCrit = trim(sanitize_textarea_field((string) ($rp['completion_criterion'] ?? $criterion)));
                $pUntimed = !empty($rp['is_untimed']);
                $pDur = isset($rp['duration_minutes']) ? (int) $rp['duration_minutes'] : $duration;
                if (!$pUntimed) {
                    $pDur = max(5, min(480, $pDur));
                }
                $pDate = null;
                if (!empty($rp['target_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $rp['target_date'])) {
                    $pDate = (string) $rp['target_date'];
                }
                $normalizedProposals[] = [
                    'proposal_id'          => trim(sanitize_text_field((string) ($rp['proposal_id'] ?? ('mp_' . $sharedReviewId . '_' . ($idx + 1))))),
                    'action_type'          => trim(sanitize_text_field((string) ($rp['action_type'] ?? 'add_practice'))),
                    'title'                => $pTitle,
                    'subject'              => trim(sanitize_text_field((string) ($rp['subject'] ?? $subject))) ?: 'General',
                    'task_type'            => trim(sanitize_text_field((string) ($rp['task_type'] ?? $taskType))) ?: 'Practice',
                    'duration_minutes'     => $pUntimed ? 0 : $pDur,
                    'is_untimed'           => $pUntimed,
                    'completion_criterion' => $pCrit !== '' ? $pCrit : $criterion,
                    'target_date'          => $pDate,
                    'lesson_id'            => !empty($rp['lesson_id']) ? (int) $rp['lesson_id'] : null,
                    'reason'               => trim(sanitize_textarea_field((string) ($rp['reason'] ?? 'Suggested by your assigned mentor.'))),
                ];
            }
        }
        if (empty($normalizedProposals)) {
            $normalizedProposals = [[
                'proposal_id'          => 'mp_' . $sharedReviewId . '_1',
                'action_type'          => 'add_practice',
                'title'                => $suggestedAction['title'],
                'subject'              => $suggestedAction['subject'],
                'task_type'            => $suggestedAction['task_type'],
                'duration_minutes'     => $suggestedAction['duration_minutes'],
                'is_untimed'           => false,
                'completion_criterion' => $suggestedAction['completion_criterion'],
                'target_date'          => $suggestedAction['target_date'],
                'lesson_id'            => $suggestedAction['lesson_id'],
                'reason'               => 'Suggested by your assigned mentor.',
            ]];
        }

        $hashInput = [
            'shared_review_id' => $sharedReviewId,
            'feedback_text'    => $feedbackText,
            'suggested_action' => $suggestedAction,
        ];
        if ($clarificationQuestion !== '') {
            $hashInput['clarification_question'] = $clarificationQuestion;
        }
        if (!empty($payload['proposals'])) {
            $hashInput['proposals'] = $normalizedProposals;
        }
        $payloadHash = hash('sha256', (string) wp_json_encode($hashInput));

        $isTestFixture = !empty($share['is_test_fixture']) || (bool) get_user_meta($studentId, 'cnm_is_test_fixture', true);

        $created = $this->repo->createFeedback(
            $sharedReviewId,
            $studentId,
            $mentorUserId,
            (string) $share['week_key'],
            $feedbackText,
            $suggestedAction,
            $actionId,
            $payloadHash,
            $isTestFixture,
            $clarificationQuestion !== '' ? $clarificationQuestion : null,
            $normalizedProposals
        );

        // Sync mentorship_status = 'feedback_available' on wp_cnm_weekly_reviews and wp_cnm_mentor_shared_reviews
        $closeDiscussion = !empty($payload['close_discussion']);
        $nextStatus = $closeDiscussion ? 'discussion_closed' : 'feedback_available';
        $thread = is_array($share['discussion_thread'] ?? null) ? $share['discussion_thread'] : [];
        if (!$created['replayed']) {
            $thread[] = [
                'message_id'  => 'msg_fb_' . (int) ($created['feedback']['id'] ?? 0),
                'sender_role' => 'mentor',
                'sender_id'   => $mentorUserId,
                'sender_name' => (string) ($created['feedback']['mentor_name'] ?? 'Assigned Mentor'),
                'message'     => $feedbackText,
                'question'    => $clarificationQuestion !== '' ? $clarificationQuestion : null,
                'created_at'  => current_time('mysql'),
            ];
            $this->repo->updateShareDiscussion($sharedReviewId, $nextStatus, $thread);
            $this->syncWeeklyReviewMentorshipStatus($studentId, (string) $share['week_key'], $nextStatus);

            // Dispatch live multi-channel notification (in-app + email + WhatsApp adapter) to student
            try {
                $mentorLabel = (string) ($created['feedback']['mentor_name'] ?? 'Your Mentor');
                $weekLabel = (string) ($share['week_key'] ?? '');
                $dispatcher = new \CNM\Dashboard\Services\Notification\LiveNotificationDispatcher();
                $dispatcher->dispatch($studentId, 'mentor_feedback_submitted', [
                    'title'        => sprintf('Mentor Feedback Ready (%s)', $weekLabel),
                    'message'      => sprintf('%s reviewed your weekly plan and suggested next step: "%s".', $mentorLabel, $title),
                    'type'         => 'mentor_feedback_submitted',
                    'action_url'   => function_exists('home_url') ? home_url('/dashboard/refocus/weekly-review') : '/dashboard/refocus/weekly-review',
                    'action_label' => 'View Mentor Feedback',
                ], ['in_app', 'email', 'whatsapp']);
            } catch (\Throwable $e) {
                error_log('CNM MentorWorkflowService submitFeedback notification error: ' . $e->getMessage());
            }
        }

        return [
            'success'  => true,
            'replayed' => (bool) $created['replayed'],
            'feedback' => $created['feedback'],
        ];
    }

    /**
     * Synchronize `mentorship_status` on `wp_cnm_weekly_reviews` when shared review or feedback changes.
     */
    public function syncWeeklyReviewMentorshipStatus(int $studentId, string $weekKey, string $mentorshipStatus): void {
        $table = $this->wpdb->prefix . 'cnm_weekly_reviews';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return;
        }
        $existingId = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM {$table} WHERE student_id = %d AND week_key = %s LIMIT 1",
            $studentId,
            $weekKey
        ));
        if ($existingId > 0) {
            $this->wpdb->update(
                $table,
                [
                    'mentorship_status' => $mentorshipStatus,
                    'updated_at'        => current_time('mysql'),
                ],
                ['id' => $existingId],
                ['%s', '%s'],
                ['%d']
            );
        }
    }

    /**
     * Mentor posts a follow-up discussion message or closes discussion on a shared review.
     */
    public function postMentorDiscussionMessage(int $mentorUserId, int $sharedReviewId, array $payload, string $actionId): array {
        $this->assertEligibleMentor($mentorUserId);
        if ($sharedReviewId <= 0) {
            throw new InvalidArgumentException('Invalid shared_review_id.');
        }
        $actionId = trim($actionId);
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }

        $share = $this->repo->getShareById($sharedReviewId);
        if (!$share) {
            throw new RuntimeException('Shared weekly review not found.', 404);
        }
        $studentId = (int) $share['student_id'];
        $assigned = $this->assertMentorAssignedToStudent($mentorUserId, $studentId);

        $message = trim(sanitize_textarea_field((string) ($payload['message'] ?? '')));
        $closeDiscussion = !empty($payload['close_discussion']);
        if ($message === '' && !$closeDiscussion) {
            throw new InvalidArgumentException('Please enter a message or choose to close the discussion.');
        }

        $thread = is_array($share['discussion_thread'] ?? null) ? $share['discussion_thread'] : [];
        foreach ($thread as $entry) {
            if (is_array($entry) && ($entry['action_id'] ?? '') === $actionId) {
                $sameMsg = (($entry['message'] ?? '') === $message) && (!empty($entry['closed_discussion']) === $closeDiscussion);
                if (!$sameMsg) {
                    throw new RuntimeException('Replay conflict: action_id was already used with a different discussion message.', 409);
                }
                return [
                    'success'           => true,
                    'replayed'          => true,
                    'discussion_status' => (string) $share['discussion_status'],
                    'discussion_thread' => $thread,
                ];
            }
        }

        $nextStatus = $closeDiscussion ? 'discussion_closed' : 'feedback_available';
        $thread[] = [
            'message_id'        => 'msg_m_' . substr(hash('sha256', $sharedReviewId . ':' . $actionId), 0, 16),
            'action_id'         => $actionId,
            'sender_role'       => 'mentor',
            'sender_id'         => $mentorUserId,
            'sender_name'       => (string) ($assigned['mentor_name'] ?? 'Assigned Mentor'),
            'message'           => $message !== '' ? $message : 'Marked review discussion as closed.',
            'closed_discussion' => $closeDiscussion,
            'created_at'        => current_time('mysql'),
        ];

        $this->repo->updateShareDiscussion($sharedReviewId, $nextStatus, $thread);
        $this->syncWeeklyReviewMentorshipStatus($studentId, (string) $share['week_key'], $nextStatus);

        return [
            'success'           => true,
            'replayed'          => false,
            'discussion_status' => $nextStatus,
            'discussion_thread' => $thread,
        ];
    }

    /**
     * Student deliberately adds a mentor's suggested next action into the canonical planner (`power_planner`)
     * without duplicate tasks across retries, double-clicks, reloads, or new action IDs.
     */
    public function addSuggestionToPlanner(
        int $studentId,
        int $feedbackId,
        string $actionId,
        ?string $targetDateOverride = null
    ): array {
        if ($studentId <= 0) {
            throw new RuntimeException('Login required.', 401);
        }
        if ($feedbackId <= 0) {
            throw new InvalidArgumentException('Invalid feedback_id.');
        }
        $actionId = trim($actionId);
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }

        $fb = $this->repo->getFeedbackById($feedbackId);
        if (!$fb) {
            throw new RuntimeException('Mentor suggestion not found.', 404);
        }
        if ((int) $fb['student_id'] !== $studentId) {
            throw new RuntimeException('Access denied: this mentor suggestion belongs to another student.', 403);
        }

        $explicitDate = ($targetDateOverride !== null && trim($targetDateOverride) !== '')
            ? trim(sanitize_text_field($targetDateOverride))
            : null;
        $effectiveDate = $explicitDate ?? ($fb['suggested_action']['target_date'] ?? null) ?? wp_date('Y-m-d');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveDate)) {
            throw new InvalidArgumentException('Invalid scheduled date. Expected YYYY-MM-DD.');
        }
        $parts = explode('-', $effectiveDate);
        if (!checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
            throw new InvalidArgumentException('Invalid calendar date.');
        }

        return $this->repo->withLock("cnm_mentor_addplan_{$studentId}", function () use (
            $studentId, $feedbackId, $actionId, $explicitDate, $effectiveDate
        ) {
            $lockedFb = $this->repo->getFeedbackById($feedbackId);
            if (!$lockedFb || (int) $lockedFb['student_id'] !== $studentId) {
                throw new RuntimeException('Mentor suggestion not found.', 404);
            }

            // Reject reuse of action_id across different mentor suggestions
            $usedElsewhere = $this->repo->findFeedbackByStudentAddedAction($studentId, $actionId);
            if ($usedElsewhere && (int) $usedElsewhere['id'] !== $feedbackId) {
                throw new RuntimeException(
                    'Replay conflict: action_id was already used to add a different mentor suggestion.',
                    409
                );
            }

            $rawState   = $this->getToolRepo()->getCurrentState($studentId, 'power_planner', 'default');
            $rawData    = $rawState ? ($rawState->data_decoded ?? (json_decode($rawState->data ?? '', true) ?: [])) : [];
            $allPlanner = is_array($rawData['planner'] ?? null) ? $rawData['planner'] : [];

            $existingTask = $this->findScheduledMentorTaskInPlanner(
                $allPlanner,
                $feedbackId,
                $lockedFb['added_task_id']
            );

            if ($existingTask !== null) {
                $sameAction = ($lockedFb['added_action_id'] === $actionId)
                    || (($existingTask['action_id'] ?? null) === $actionId);
                if ($sameAction && $explicitDate !== null && $existingTask['scheduled_date'] !== $explicitDate) {
                    throw new RuntimeException(
                        'Replay conflict: action_id was already used with a different scheduled date.',
                        409
                    );
                }
                if (empty($lockedFb['added_task_id'])) {
                    $this->repo->markFeedbackAddedToPlanner($feedbackId, (string) $existingTask['id'], $actionId);
                }
                return [
                    'success'         => true,
                    'already_existed' => true,
                    'replayed'        => $sameAction,
                    'task_id'         => (string) $existingTask['id'],
                    'task'            => $existingTask,
                    'message'         => 'Mentor suggested action is already in your planner.',
                ];
            }

            $suggested = $lockedFb['suggested_action'];
            $hasLesson = !empty($suggested['lesson_id']) && (int) $suggested['lesson_id'] > 0;

            $created = $this->getPlanService()->createTask($studentId, [
                'title'                => $suggested['title'],
                'subject'              => $suggested['subject'] ?: 'General',
                'task_type'            => $suggested['task_type'] ?: 'Practice',
                'duration'             => (int) ($suggested['duration_minutes'] ?: 30),
                'date'                 => $effectiveDate,
                'completion_criterion' => $suggested['completion_criterion'],
                'source'               => $hasLesson ? 'lesson' : 'mentor_suggestion',
                'source_id'            => $hasLesson ? (int) $suggested['lesson_id'] : $feedbackId,
                'source_title'         => 'Mentor Suggestion · ' . ($lockedFb['mentor_name'] ?? 'Assigned Mentor'),
                'mentor_feedback_id'   => $feedbackId,
                'mentor_id'            => (int) $lockedFb['mentor_id'],
                'action_id'            => $actionId,
            ]);

            $task = $created['task'];
            $this->repo->markFeedbackAddedToPlanner($feedbackId, (string) $task['id'], $actionId);

            return [
                'success'         => true,
                'already_existed' => !empty($created['already_existed']),
                'replayed'        => false,
                'task_id'         => (string) $task['id'],
                'task'            => $task,
                'message'         => 'Suggested next action added to your study plan.',
            ];
        });
    }

    /**
     * Locate an active (non-cancelled) task block in `power_planner` matching a mentor feedback suggestion.
     */
    public function findScheduledMentorTaskInPlanner(
        array $allPlanner,
        int $feedbackId,
        ?string $addedTaskId = null
    ): ?array {
        foreach ($allPlanner as $dateStr => $dayObj) {
            if (empty($dayObj['blocks']) || !is_array($dayObj['blocks'])) {
                continue;
            }
            foreach ($dayObj['blocks'] as $blk) {
                if (!is_array($blk)) {
                    continue;
                }
                if (strtolower((string) ($blk['status'] ?? '')) === 'cancelled') {
                    continue;
                }
                $matchesFeedback = !empty($blk['mentor_feedback_id']) && (int) $blk['mentor_feedback_id'] === $feedbackId;
                $matchesTaskId   = ($addedTaskId !== null && $addedTaskId !== '' && (($blk['id'] ?? '') === $addedTaskId));
                if ($matchesFeedback || $matchesTaskId) {
                    $isDone = in_array(strtolower((string) ($blk['status'] ?? '')), ['completed', 'done', 'complete'], true)
                        || !empty($blk['is_completed']);
                    return [
                        'id'                   => (string) ($blk['id'] ?? ''),
                        'title'                => (string) ($blk['title'] ?? ''),
                        'subject'              => (string) ($blk['subject'] ?? 'General'),
                        'task_type'            => (string) ($blk['task_type'] ?? 'Practice'),
                        'scheduled_date'       => (string) $dateStr,
                        'duration'             => (int) ($blk['duration'] ?? 30),
                        'completion_criterion' => (string) ($blk['completion_criterion'] ?? ''),
                        'status'               => $isDone ? 'Completed' : (string) ($blk['status'] ?? 'Not Started'),
                        'is_completed'         => $isDone,
                        'mentor_feedback_id'   => $feedbackId,
                        'action_id'            => $blk['action_id'] ?? null,
                    ];
                }
            }
        }
        return null;
    }
}
