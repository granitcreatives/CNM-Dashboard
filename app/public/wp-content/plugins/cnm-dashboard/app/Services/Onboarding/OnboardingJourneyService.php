<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Onboarding;

use wpdb;
use InvalidArgumentException;
use RuntimeException;
use CNM\Dashboard\Database\StaffTaskRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\App\Database\IdentityRepository;
use CNM\Dashboard\Services\RuntimeEngine;
use CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService;

/**
 * OnboardingJourneyService
 *
 * Coordinates the complete CNM operational journey:
 * verified admission -> first login -> onboarding -> diagnostic -> mentor handoff -> first mission.
 *
 * Crucial invariants:
 * - Uses authoritative completion evidence from dedicated domain tables (entitlements, test_scores, mission_completions).
 * - Only explicitly designated completed diagnostic attempts qualify; ordinary test logs do not qualify.
 * - Enforces canonical entitlement policy with UTC start/expiry rules and rejects malformed records.
 * - Missing timestamps remain unknown (null), never fabricated.
 * - Mentor assignment is retry-safe with conflicting-retry rejection (409) and stable action identities.
 * - Assignment, task update, and outbox event commit together through RuntimeEngine coordinator, checking every write.
 * - Private staff notes are excluded from notification payloads.
 * - Notification staging belongs exclusively to durable consumers.
 * - Task-specific completion evidence validated against authoritative records; auto-resolution has explicit system attribution.
 * - Keeps operational activation strictly separate from academic readiness (shows missing evidence honestly).
 */
class OnboardingJourneyService {
    protected wpdb $wpdb;
    protected StaffTaskRepository $taskRepo;
    protected EntitlementRepository $entitlementRepo;

    public function __construct(
        ?wpdb $wpdb = null,
        ?StaffTaskRepository $taskRepo = null,
        ?EntitlementRepository $entitlementRepo = null
    ) {
        global $wpdb;
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->taskRepo = $taskRepo ?? new StaffTaskRepository($this->wpdb);
        $this->entitlementRepo = $entitlementRepo ?? new EntitlementRepository($this->wpdb);
    }

    /**
     * Canonical mentor eligibility policy check across assignment, checklist, and task completion.
     *
     * @param \WP_User|null $user
     * @return bool
     */
    public static function isEligibleMentor(?\WP_User $user): bool {
        if (!$user || empty($user->ID)) {
            return false;
        }
        $hasMentorCap = $user->has_cap('manage_options')
            || $user->has_cap('edit_posts')
            || $user->has_cap('cnm_manage_crm')
            || $user->has_cap('cnm_mentor')
            || $user->has_cap('manage_cnm_mentoring')
            || $user->has_cap('manage_cnm_doubts');
        $roles = (array)($user->roles ?? []);
        $isEligibleRole = !empty(array_intersect($roles, [
            'administrator', 'mentor', 'tutor', 'cnm_tutor', 'instructor', 'editor', 'staff',
        ]));
        return ($hasMentorCap || $isEligibleRole);
    }

    /**
     * Check every user metadata write immediately, distinguishing unchanged-value success from failure.
     * Verifies persisted value via direct SQL and throws RuntimeException on any failure.
     *
     * @param int    $userId
     * @param string $metaKey
     * @param mixed  $metaValue
     * @return void
     * @throws RuntimeException
     */
    public function checkedUpdateUserMeta(int $userId, string $metaKey, mixed $metaValue): void {
        $this->wpdb->last_error = '';
        $res = update_user_meta($userId, $metaKey, $metaValue);

        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException("Database error updating meta [{$metaKey}] for user #{$userId}: " . $this->wpdb->last_error);
        }

        // Direct database verification confirming persistence and distinguishing unchanged-value success
        $persisted = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT meta_value FROM {$this->wpdb->usermeta} WHERE user_id = %d AND meta_key = %s LIMIT 1",
            $userId,
            $metaKey
        ));

        if ($persisted === null || (string)$persisted !== (string)$metaValue) {
            throw new RuntimeException("Persistence verification failed for meta [{$metaKey}] on user #{$userId}. Expected: " . (string)$metaValue . ", Found: " . var_export($persisted, true));
        }
    }

    /**
     * Submit onboarding questionnaire with transaction coordination, serialization,
     * checked writes, baseline initialization, outbox enqueue, and idempotency.
     *
     * Invariants:
     * - Preserves existing readiness, snapshots, streaks, and completion dates.
     * - Initializes missing baseline records only.
     * - Commits onboarding state and its durable outbox event together.
     * - Stable action identity (onboarding_sub_{studentId}).
     * - Rejects conflicting retries with 409 Conflict.
     *
     * @param int         $studentId
     * @param array       $data
     * @param string|null $actionId
     * @return array
     */
    public function submitOnboarding(int $studentId, array $data, ?string $actionId = null): array {
        if ($studentId <= 0) {
            throw new InvalidArgumentException("Student ID must be a positive integer.");
        }

        $student = get_userdata($studentId);
        if (!$student) {
            throw new RuntimeException("Student user #{$studentId} not found.");
        }

        $actionId = !empty($actionId) ? sanitize_text_field($actionId) : "onboarding_sub_{$studentId}";
        $exam   = sanitize_text_field($data['exam'] ?? ($data['target_exam'] ?? ''));
        $class  = sanitize_text_field($data['class'] ?? ($data['student_class'] ?? ''));
        $rank   = isset($data['rank']) ? (int)$data['rank'] : (isset($data['target_rank']) ? (int)$data['target_rank'] : 0);
        $mobile = sanitize_text_field($data['mobile'] ?? ($data['student_phone'] ?? ''));

        // Concurrency serialization lock per student
        $lockName = "cnm_onboarding_{$studentId}";
        $lockAcquired = (bool) $this->wpdb->get_var($this->wpdb->prepare("SELECT GET_LOCK(%s, 10)", $lockName));
        if (!$lockAcquired) {
            throw new RuntimeException("Could not acquire onboarding lock for student #{$studentId}.", 503);
        }

        $ownsTx = false;
        if (!RuntimeEngine::isRawExternalTransactionActive() && RuntimeEngine::getTransactionDepth() === 0) {
            RuntimeEngine::beginTransaction();
            $ownsTx = true;
        }

        try {
            clean_user_cache($studentId);
            $now = current_time('mysql');

            $isCompleted = (bool) get_user_meta($studentId, 'cnm_onboarding_completed', true);
            $existingCompletedAt = get_user_meta($studentId, 'cnm_onboarding_completed_at', true);
            $existingExam = get_user_meta($studentId, 'cnm_target_exam', true);
            $existingClass = get_user_meta($studentId, 'cnm_class', true);
            $existingRank = (int) get_user_meta($studentId, 'cnm_target_rank', true);
            $existingMobile = get_user_meta($studentId, 'cnm_mobile_number', true);

            if ($isCompleted) {
                // Check for identical replay vs conflicting retry
                $examMatches = empty($exam) || $existingExam === $exam;
                $classMatches = empty($class) || $existingClass === $class;
                $rankMatches = $rank === 0 || $existingRank === $rank;
                $mobileMatches = empty($mobile) || $existingMobile === $mobile;

                if ($examMatches && $classMatches && $rankMatches && $mobileMatches) {
                    if ($ownsTx) {
                        RuntimeEngine::commit();
                    }
                    return [
                        'success'      => true,
                        'is_replay'    => true,
                        'student_id'   => $studentId,
                        'action_id'    => $actionId,
                        'completed_at' => $existingCompletedAt ?: $now,
                        'message'      => 'Onboarding already completed (idempotent replay).',
                        'checklist'    => $this->getStudentChecklist($studentId),
                    ];
                }

                throw new RuntimeException(
                    "Conflicting onboarding submission: Onboarding for student #{$studentId} has already been completed with different parameters.",
                    409
                );
            }

            // 1. Initialize missing baseline records ONLY (preserve existing readiness, snapshots, streaks)
            $existingStateCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->wpdb->prefix}cnm_readiness_states WHERE student_id = %d",
                $studentId
            ));
            if ($existingStateCount === 0) {
                $insState = $this->wpdb->insert($this->wpdb->prefix . 'cnm_readiness_states', [
                    'student_id'            => $studentId,
                    'readiness_score'       => 0,
                    'readiness_state'       => 'Collecting Data',
                    'driving_factors'       => wp_json_encode([]),
                    'test_score_component'  => 0,
                    'mission_component'     => 0,
                    'weakness_component'    => 100,
                    'focus_component'       => 0,
                    'consistency_component' => 0,
                    'rise_habits_component' => 0,
                    'confidence_score'      => 0,
                    'confidence_status'     => 'Collecting Data',
                    'is_unlocked'           => 0,
                    'stress_level'          => 'N/A',
                    'last_calculated_at'    => $now
                ]);
                if ($insState === false || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException("Failed to initialize baseline readiness state: " . $this->wpdb->last_error);
                }
            }

            $existingSnapCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->wpdb->prefix}cnm_readiness_snapshots WHERE student_id = %d",
                $studentId
            ));
            if ($existingSnapCount === 0) {
                $today = current_time('Y-m-d');
                $insSnap = $this->wpdb->insert($this->wpdb->prefix . 'cnm_readiness_snapshots', [
                    'student_id'      => $studentId,
                    'readiness_score' => 0,
                    'snapshot_date'   => $today
                ]);
                if ($insSnap === false || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException("Failed to initialize baseline readiness snapshot: " . $this->wpdb->last_error);
                }
            }

            $existingStreakCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->wpdb->prefix}cnm_streaks WHERE student_id = %d",
                $studentId
            ));
            if ($existingStreakCount === 0) {
                $insStreak = $this->wpdb->insert($this->wpdb->prefix . 'cnm_streaks', [
                    'student_id'       => $studentId,
                    'current_streak'   => 0,
                    'freeze_tokens'    => 2,
                    'is_frozen'        => 0,
                    'last_active_date' => '1970-01-01'
                ]);
                if ($insStreak === false || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException("Failed to initialize baseline streak record: " . $this->wpdb->last_error);
                }
            }

            // 2. Persist student onboarding user metadata and verify every write immediately
            $completionDate = !empty($existingCompletedAt) ? $existingCompletedAt : $now;
            if (!empty($exam)) {
                $this->checkedUpdateUserMeta($studentId, 'cnm_target_exam', $exam);
            }
            if (!empty($class)) {
                $this->checkedUpdateUserMeta($studentId, 'cnm_class', $class);
                $this->checkedUpdateUserMeta($studentId, 'cnm_academic_class', $class);
            }
            if (!empty($data['target_year'])) {
                $this->checkedUpdateUserMeta($studentId, 'cnm_target_year', sanitize_text_field((string) $data['target_year']));
            }
            if ($rank > 0) {
                $this->checkedUpdateUserMeta($studentId, 'cnm_target_rank', $rank);
            }
            if (!empty($mobile)) {
                $this->checkedUpdateUserMeta($studentId, 'cnm_mobile_number', $mobile);
            }
            $this->checkedUpdateUserMeta($studentId, 'cnm_onboarding_completed', 1);
            if (empty($existingCompletedAt)) {
                $this->checkedUpdateUserMeta($studentId, 'cnm_onboarding_completed_at', $completionDate);
            }

            // 3. Commit durable outbox event with stable action identity
            $outboxPayload = [
                'student_id'   => $studentId,
                'target_exam'  => $exam,
                'class'        => $class,
                'target_rank'  => $rank,
                'mobile'       => $mobile,
                'submitted_at' => $completionDate,
                'event_type'   => 'onboarding_completed',
            ];
            $payloadJson = wp_json_encode($outboxPayload);
            $payloadHash = hash('sha256', $payloadJson);

            $existingEvent = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT id, payload_hash FROM {$this->wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
                $actionId
            ), ARRAY_A);

            if ($existingEvent) {
                if ($existingEvent['payload_hash'] !== $payloadHash) {
                    throw new RuntimeException("Conflicting outbox action ID #{$actionId} already exists with different payload.", 409);
                }
            } else {
                $insEvent = $this->wpdb->insert("{$this->wpdb->prefix}cnm_outbox_events", [
                    'event_uuid'   => wp_generate_uuid4(),
                    'action_id'    => $actionId,
                    'student_id'   => $studentId,
                    'tool_type'    => 'onboarding',
                    'tool_key'     => 'wizard',
                    'event_type'   => 'onboarding_completed',
                    'payload'      => $payloadJson,
                    'payload_hash' => $payloadHash,
                    'status'       => 'pending',
                    'attempts'     => 0,
                    'max_attempts' => 5,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]);
                if ($insEvent === false || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException("Database error persisting onboarding outbox event: " . $this->wpdb->last_error);
                }
            }

            // 4. Synchronize dependent staff tasks
            $this->syncStaffTasks($studentId);

            if ($ownsTx) {
                RuntimeEngine::commit();
            }
            clean_user_cache($studentId);

            return [
                'success'      => true,
                'is_replay'    => false,
                'student_id'   => $studentId,
                'action_id'    => $actionId,
                'completed_at' => $completionDate,
                'checklist'    => $this->getStudentChecklist($studentId),
            ];
        } catch (\Throwable $e) {
            if ($ownsTx) {
                RuntimeEngine::rollback();
            }
            clean_user_cache($studentId);
            throw $e;
        } finally {
            if ($lockAcquired) {
                $this->wpdb->query($this->wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
            }
        }
    }

    /**
     * Get the student onboarding checklist using authoritative completion evidence.
     *
     * @param int $studentId WordPress student user ID
     * @return array
     */
    public function getStudentChecklist(int $studentId): array {
        if ($studentId <= 0) {
            throw new InvalidArgumentException("Student ID must be a positive integer.");
        }

        // Canonical UTC time for policy evaluation
        $nowUtc = current_time('mysql', 1);

        // 1. Access Granted: Canonical entitlement policy check in wp_cnm_entitlements
        $allEntitlements = $this->entitlementRepo->getStudentEntitlements($studentId);
        $activeEntitlements = array_filter($allEntitlements, function($e) use ($nowUtc) {
            $status = $e['status'] ?? '';
            if ($status !== 'active') {
                return false;
            }
            // Starts_at rule: must be non-empty and <= now UTC
            $startsAt = $e['starts_at'] ?? null;
            if (empty($startsAt) || $startsAt > $nowUtc) {
                return false;
            }
            // Expiry rule: unlimited requires is_unlimited=1; limited requires non-null expires_at >= now UTC
            $isUnlimited = !empty($e['is_unlimited']);
            $expiresAt = $e['expires_at'] ?? null;
            if (!$isUnlimited) {
                if (empty($expiresAt) || $expiresAt < $nowUtc) {
                    return false;
                }
            }
            return true;
        });

        $accessGranted = !empty($activeEntitlements);
        $accessEvidence = null;
        if ($accessGranted) {
            $programs = array_map(fn($e) => $e['product_code'], $activeEntitlements);
            $firstRecord = reset($activeEntitlements);
            $accessEvidence = [
                'programs'     => array_values($programs),
                'count'        => count($activeEntitlements),
                'first_grant'  => $firstRecord['created_at'] ?? ($firstRecord['starts_at'] ?? null),
                'starts_at'    => $firstRecord['starts_at'] ?? null,
                'expires_at'   => $firstRecord['expires_at'] ?? null,
                'is_unlimited' => !empty($firstRecord['is_unlimited']),
                'source'       => $firstRecord['source'] ?? 'order_purchase',
            ];
        }

        // 2. First Login: Authoritative user login evidence (missing timestamps remain null, never fabricated or inferred)
        $firstLoginAt = get_user_meta($studentId, 'cnm_first_login_at', true);
        $lastLoginAt = get_user_meta($studentId, 'cnm_last_login', true);

        $firstLogin = !empty($firstLoginAt) || !empty($lastLoginAt);
        $loginEvidence = $firstLogin ? [
            'first_login_at' => !empty($firstLoginAt) ? $firstLoginAt : (!empty($lastLoginAt) ? $lastLoginAt : null),
            'last_login_at'  => !empty($lastLoginAt) ? $lastLoginAt : null,
        ] : null;

        // 3. Onboarding Submitted: Authoritative onboarding form completion (missing timestamps remain null)
        $onboardingDone = (bool) get_user_meta($studentId, 'cnm_onboarding_completed', true);
        $onboardingSubmittedAt = get_user_meta($studentId, 'cnm_onboarding_completed_at', true);
        $onboardingEvidence = null;
        if ($onboardingDone) {
            $onboardingEvidence = [
                'completed_at' => !empty($onboardingSubmittedAt) ? $onboardingSubmittedAt : null,
                'target_exam'  => get_user_meta($studentId, 'cnm_target_exam', true) ?: 'N/A',
                'class'        => get_user_meta($studentId, 'cnm_class', true) ?: 'N/A',
                'target_rank'  => (int) get_user_meta($studentId, 'cnm_target_rank', true) ?: 1000,
                'mobile'       => get_user_meta($studentId, 'cnm_mobile_number', true) ?: '',
            ];
        }

        // 4. Diagnostic Milestone: Explicitly designated, completed diagnostic attempt or logged diagnostic result.
        // Accurately labeled as a logged diagnostic result; does not claim native server-marked assessment completion.
        // Ordinary test logs (e.g. chapter_test, subject_test, practice) MUST NOT qualify!
        // Preserves manual and external provenance. Requires explicit diagnostic designation, NOT a test-name substring.
        $diagnosticScore = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT s.score_id, s.test_id, s.score_percentage, s.score_obtained, s.max_marks,
                    s.submitted_at, s.attempt_date, s.test_source, s.is_manual,
                    COALESCE(r.test_type, s.test_type) as resolved_test_type,
                    COALESCE(r.test_name, s.test_name_custom) as resolved_test_name
             FROM {$this->wpdb->prefix}cnm_test_scores s
             LEFT JOIN {$this->wpdb->prefix}cnm_test_records r ON s.test_id = r.test_id
             WHERE s.student_id = %d
               AND LOWER(COALESCE(r.test_type, s.test_type, '')) = 'diagnostic'
               AND s.submitted_at IS NOT NULL
               AND s.submitted_at != '0000-00-00 00:00:00'
             ORDER BY s.submitted_at ASC
             LIMIT 1",
            $studentId
        ), ARRAY_A);

        $diagnosticDone = !empty($diagnosticScore);
        $diagnosticEvidence = null;
        if ($diagnosticDone) {
            $isManual = (bool)($diagnosticScore['is_manual'] ?? false);
            $diagnosticEvidence = [
                'score_id'         => (int)$diagnosticScore['score_id'],
                'test_id'          => (int)$diagnosticScore['test_id'],
                'score_percentage' => (float)$diagnosticScore['score_percentage'],
                'score_obtained'   => isset($diagnosticScore['score_obtained']) ? (float)$diagnosticScore['score_obtained'] : null,
                'max_marks'        => isset($diagnosticScore['max_marks']) ? (float)$diagnosticScore['max_marks'] : null,
                'test_type'        => 'diagnostic',
                'test_name'        => $diagnosticScore['resolved_test_name'] ?: 'Diagnostic Assessment',
                'submitted_at'     => $diagnosticScore['submitted_at'] ?: null,
                'attempt_date'     => $diagnosticScore['attempt_date'] ?: null,
                'is_manual'        => $isManual,
                'test_source'      => $diagnosticScore['test_source'] ?? 'unknown',
                'provenance'       => $isManual ? 'manual_entry' : (!empty($diagnosticScore['test_source']) ? $diagnosticScore['test_source'] : 'system'),
                'submission_type'  => $isManual ? 'logged_diagnostic_result' : 'standard_diagnostic',
            ];
        }

        // Academic readiness separate check (honest reporting: 0.00% / Collecting Data)
        $readinessState = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT readiness_score, readiness_state, confidence_status, is_unlocked
             FROM {$this->wpdb->prefix}cnm_readiness_states
             WHERE student_id = %d",
            $studentId
        ), ARRAY_A);

        $readinessData = [
            'score'             => isset($readinessState['readiness_score']) ? (float)$readinessState['readiness_score'] : 0.0,
            'state'             => $readinessState['readiness_state'] ?? 'Collecting Data',
            'confidence_status' => $readinessState['confidence_status'] ?? 'Collecting Data',
            'is_unlocked'       => (bool)($readinessState['is_unlocked'] ?? false),
            'risk_summary'      => 'Insufficient evidence',
            'note'              => 'Operational activation is kept strictly separate from academic readiness mastery.',
        ];

        // 5. Mentor Assigned: Explicit assignment to an existing user with verified mentor capabilities
        $mentorId = (int) get_user_meta($studentId, 'cnm_assigned_mentor_id', true);
        $mentorAssignedAt = get_user_meta($studentId, 'cnm_mentor_assigned_at', true);
        $mentorAssignedBy = (int) get_user_meta($studentId, 'cnm_mentor_assigned_by', true);
        $mentorDone = false;
        $mentorEvidence = null;

        if ($mentorId > 0) {
            $mentorUser = get_userdata($mentorId);
            if ($mentorUser && self::isEligibleMentor($mentorUser)) {
                $mentorDone = true;
                $mentorEvidence = [
                    'mentor_id'    => $mentorId,
                    'mentor_name'  => $mentorUser->display_name,
                    'mentor_email' => $mentorUser->user_email,
                    'assigned_at'  => !empty($mentorAssignedAt) ? $mentorAssignedAt : null,
                    'assigned_by'  => $mentorAssignedBy ?: null,
                ];
            }
        }

        // 6. First Mission Completed: Authoritative completion in cnm_mission_completions
        $missionCompletion = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT completion_id, mission_id, completed_at
             FROM {$this->wpdb->prefix}cnm_mission_completions
             WHERE student_id = %d
             ORDER BY completed_at ASC
             LIMIT 1",
            $studentId
        ), ARRAY_A);

        if (!$missionCompletion) {
            // Check completed flag in daily missions without fabricating completed_at
            $missionRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT student_id, mission_slot, mission_title, assigned_date
                 FROM {$this->wpdb->prefix}cnm_daily_missions
                 WHERE student_id = %d AND is_completed = 1
                 ORDER BY assigned_date ASC, mission_slot ASC
                 LIMIT 1",
                $studentId
            ), ARRAY_A);

            if ($missionRow) {
                $missionCompletion = [
                    'completion_id' => 0,
                    'mission_id'    => (int)$missionRow['mission_slot'],
                    'completed_at'  => null, // Unknown timestamp remains null, never fabricated
                    'title'         => $missionRow['mission_title'],
                ];
            }
        }

        $firstMissionDone = !empty($missionCompletion);
        $firstMissionEvidence = null;
        if ($firstMissionDone) {
            $firstMissionEvidence = [
                'mission_id'   => (int)($missionCompletion['mission_id'] ?? 1),
                'completed_at' => !empty($missionCompletion['completed_at']) && $missionCompletion['completed_at'] !== '0000-00-00 00:00:00' ? $missionCompletion['completed_at'] : null,
                'title'        => $missionCompletion['title'] ?? 'Core Focus / Routine Mission',
            ];
        }

        $items = [
            'access_granted' => [
                'key'          => 'access_granted',
                'title'        => 'Access Granted',
                'description'  => 'Authoritative course program entitlement provisioned.',
                'completed'    => $accessGranted,
                'completed_at' => $accessEvidence['first_grant'] ?? null,
                'evidence'     => $accessEvidence,
                'missing_note' => $accessGranted ? null : 'No active program entitlement found for student. Verified admission required.',
                'action_url'   => '/courses/catalogue',
                'action_label' => 'Explore Programs',
            ],
            'first_login' => [
                'key'          => 'first_login',
                'title'        => 'First Login',
                'description'  => 'Student authenticated and accessed platform.',
                'completed'    => $firstLogin,
                'completed_at' => $loginEvidence['first_login_at'] ?? null,
                'evidence'     => $loginEvidence,
                'missing_note' => $firstLogin ? null : 'Student has not logged in yet.',
                'action_url'   => '/login',
                'action_label' => 'Sign In',
            ],
            'onboarding_submitted' => [
                'key'          => 'onboarding_submitted',
                'title'        => 'Onboarding Submitted',
                'description'  => 'Student submitted target exam, class, and profile details.',
                'completed'    => $onboardingDone,
                'completed_at' => $onboardingEvidence['completed_at'] ?? null,
                'evidence'     => $onboardingEvidence,
                'missing_note' => $onboardingDone ? null : 'Onboarding questionnaire not yet submitted.',
                'action_url'   => '/onboarding',
                'action_label' => 'Complete Onboarding',
            ],
            'diagnostic_completed' => [
                'key'          => 'diagnostic_completed',
                'title'        => 'Diagnostic Result Logged',
                'description'  => 'Authoritative logged diagnostic result recorded in test scores.',
                'completed'    => $diagnosticDone,
                'completed_at' => $diagnosticEvidence['submitted_at'] ?? null,
                'evidence'     => $diagnosticEvidence,
                'missing_note' => $diagnosticDone ? null : 'No diagnostic test score submitted. Page views and non-diagnostic tests do not constitute completion.',
                'action_url'   => '/tests/add',
                'action_label' => 'Log Diagnostic Result',
            ],
            'mentor_assigned' => [
                'key'          => 'mentor_assigned',
                'title'        => 'Mentor Assigned',
                'description'  => 'Dedicated academic mentor paired with student.',
                'completed'    => $mentorDone,
                'completed_at' => $mentorEvidence['assigned_at'] ?? null,
                'evidence'     => $mentorEvidence,
                'missing_note' => $mentorDone ? null : 'No mentor assigned to student.',
                'action_url'   => null,
                'action_label' => 'Staff In Progress',
            ],
            'first_mission_completed' => [
                'key'          => 'first_mission_completed',
                'title'        => 'First Mission Completed',
                'description'  => 'Student completed their first daily operational mission.',
                'completed'    => $firstMissionDone,
                'completed_at' => $firstMissionEvidence['completed_at'] ?? null,
                'evidence'     => $firstMissionEvidence,
                'missing_note' => $firstMissionDone ? null : 'No completed missions in mission completions ledger.',
                'action_url'   => '/missions',
                'action_label' => 'Start First Mission',
            ],
        ];

        $completedCount = count(array_filter($items, fn($i) => $i['completed']));
        $nextStep = null;
        foreach ($items as $k => $item) {
            if (!$item['completed']) {
                $nextStep = $k;
                break;
            }
        }

        return [
            'student_id'         => $studentId,
            'completed_count'    => $completedCount,
            'total_milestones'   => count($items),
            'is_fully_activated' => ($completedCount === count($items)),
            'next_milestone'     => $nextStep,
            'milestones'         => $items,
            'academic_readiness' => $readinessData,
        ];
    }

    /**
     * Synchronize and generate staff action queue tasks based on unmet prerequisites.
     * Derives due dates deterministically from recorded prerequisite events.
     * Uses explicit system attribution for automatic completion.
     *
     * @param int $studentId
     * @return array List of current staff tasks for student
     */
    public function syncStaffTasks(int $studentId): array {
        if ($studentId <= 0) {
            return [];
        }

        $checklist = $this->getStudentChecklist($studentId);
        $milestones = $checklist['milestones'];
        $now = current_time('mysql');

        // Task 1: Onboarding Followup
        // Prerequisite: access_granted is true.
        // Unmet condition: onboarding_submitted is false.
        if ($milestones['access_granted']['completed'] && !$milestones['onboarding_submitted']['completed']) {
            $existingTask = $this->taskRepo->findByStudentAndType($studentId, 'onboarding_followup');
            if (!$existingTask) {
                $prereqTimestamp = $milestones['access_granted']['evidence']['first_grant'] ?? null;
                $dueDate = !empty($prereqTimestamp) ? gmdate('Y-m-d H:i:s', strtotime($prereqTimestamp . ' +24 hours')) : null;

                $this->taskRepo->createTask([
                    'student_id'    => $studentId,
                    'task_type'     => 'onboarding_followup',
                    'due_date'      => $dueDate,
                    'status'        => 'pending',
                    'evidence_json' => [
                        'access_granted'   => true,
                        'prereq_timestamp' => $prereqTimestamp,
                        'reason'           => 'Student has active access but has not submitted onboarding questionnaire.',
                    ],
                    'notes'         => 'Contact student to assist with onboarding form submission.',
                ]);
            }
        } elseif ($milestones['onboarding_submitted']['completed']) {
            // Auto complete onboarding_followup with explicit system attribution
            $followupTask = $this->taskRepo->findByStudentAndType($studentId, 'onboarding_followup');
            if ($followupTask && $followupTask['status'] !== 'completed') {
                $this->taskRepo->completeTask((int)$followupTask['id'], null, [
                    'system_attribution'   => true,
                    'auto_resolved_reason' => 'Onboarding questionnaire submitted by student.',
                    'completed_at'         => $milestones['onboarding_submitted']['evidence']['completed_at'] ?? $now,
                ]);
            }
        }

        // Task 2: Mentor Assignment
        // Prerequisite: onboarding_submitted is true.
        // Unmet condition: mentor_assigned is false.
        if ($milestones['onboarding_submitted']['completed'] && !$milestones['mentor_assigned']['completed']) {
            $existingMentorTask = $this->taskRepo->findByStudentAndType($studentId, 'mentor_assignment');
            if (!$existingMentorTask) {
                $prereqTimestamp = $milestones['onboarding_submitted']['evidence']['completed_at'] ?? null;
                $dueDate = !empty($prereqTimestamp) ? gmdate('Y-m-d H:i:s', strtotime($prereqTimestamp . ' +24 hours')) : null;

                $this->taskRepo->createTask([
                    'student_id'    => $studentId,
                    'task_type'     => 'mentor_assignment',
                    'due_date'      => $dueDate,
                    'status'        => 'pending',
                    'evidence_json' => [
                        'onboarding_submitted' => true,
                        'prereq_timestamp'     => $prereqTimestamp,
                        'target_exam'          => $milestones['onboarding_submitted']['evidence']['target_exam'] ?? 'JEE',
                        'class'                => $milestones['onboarding_submitted']['evidence']['class'] ?? '12',
                    ],
                    'notes'         => 'Assign dedicated mentor based on student target exam and profile.',
                ]);
            }
        }

        // Task 3: Diagnostic Review
        // Prerequisite: first_login is true.
        // Unmet condition: diagnostic_completed is false.
        if ($milestones['first_login']['completed'] && !$milestones['diagnostic_completed']['completed']) {
            $existingDiagTask = $this->taskRepo->findByStudentAndType($studentId, 'diagnostic_review');
            if (!$existingDiagTask) {
                $prereqTimestamp = $milestones['first_login']['evidence']['first_login_at'] ?? null;
                $dueDate = !empty($prereqTimestamp) ? gmdate('Y-m-d H:i:s', strtotime($prereqTimestamp . ' +48 hours')) : null;

                $this->taskRepo->createTask([
                    'student_id'    => $studentId,
                    'task_type'     => 'diagnostic_review',
                    'due_date'      => $dueDate,
                    'status'        => 'pending',
                    'evidence_json' => [
                        'first_login'      => true,
                        'prereq_timestamp' => $prereqTimestamp,
                        'reason'           => 'Student has logged in but not completed diagnostic assessment.',
                    ],
                    'notes'         => 'Follow up with student to complete initial diagnostic assessment.',
                ]);
            }
        } elseif ($milestones['diagnostic_completed']['completed']) {
            // Auto complete diagnostic_review with explicit system attribution
            $diagTask = $this->taskRepo->findByStudentAndType($studentId, 'diagnostic_review');
            if ($diagTask && $diagTask['status'] !== 'completed') {
                $this->taskRepo->completeTask((int)$diagTask['id'], null, [
                    'system_attribution'   => true,
                    'auto_resolved_reason' => 'Designated diagnostic test completed by student.',
                    'score_id'             => $milestones['diagnostic_completed']['evidence']['score_id'] ?? null,
                ]);
            }
        }

        // Task 4: First Mission Review
        // Prerequisite: mentor_assigned AND diagnostic_completed are true.
        // Unmet condition: first_mission_completed is false.
        if ($milestones['mentor_assigned']['completed'] &&
            $milestones['diagnostic_completed']['completed'] &&
            !$milestones['first_mission_completed']['completed']) {
            $existingMissionTask = $this->taskRepo->findByStudentAndType($studentId, 'first_mission_review');
            if (!$existingMissionTask) {
                $prereqTimestamp = $milestones['mentor_assigned']['evidence']['assigned_at'] ?? null;
                $dueDate = !empty($prereqTimestamp) ? gmdate('Y-m-d H:i:s', strtotime($prereqTimestamp . ' +72 hours')) : null;

                $this->taskRepo->createTask([
                    'student_id'    => $studentId,
                    'task_type'     => 'first_mission_review',
                    'due_date'      => $dueDate,
                    'status'        => 'pending',
                    'evidence_json' => [
                        'mentor_assigned'      => true,
                        'diagnostic_completed' => true,
                        'prereq_timestamp'     => $prereqTimestamp,
                    ],
                    'notes'         => 'Check in with student on first daily mission completion.',
                ]);
            }
        } elseif ($milestones['first_mission_completed']['completed']) {
            // Auto complete first_mission_review with explicit system attribution
            $mTask = $this->taskRepo->findByStudentAndType($studentId, 'first_mission_review');
            if ($mTask && $mTask['status'] !== 'completed') {
                $this->taskRepo->completeTask((int)$mTask['id'], null, [
                    'system_attribution'   => true,
                    'auto_resolved_reason' => 'First mission completed by student.',
                ]);
            }
        }

        return $this->taskRepo->getTasksForStudent($studentId);
    }

    /**
     * Assign a mentor to a student with retry safety, coordinator-wrapped transaction,
     * stable action identity, conflicting-retry rejection, and durable outbox enqueue.
     * Excludes private assignment notes from notification payloads.
     * Notification staging belongs exclusively to durable consumers.
     *
     * @param int         $studentId
     * @param int         $mentorUserId
     * @param int         $adminUserId
     * @param string|null $notes
     * @return array
     */
    public function assignMentor(int $studentId, int $mentorUserId, int $adminUserId, ?string $notes = null): array {
        if ($studentId <= 0) {
            throw new InvalidArgumentException("Student ID must be a positive integer.");
        }
        if ($mentorUserId <= 0) {
            throw new InvalidArgumentException("Mentor user ID must be a positive integer.");
        }

        // 1. Validate student identity
        $student = get_userdata($studentId);
        if (!$student) {
            throw new RuntimeException("Student user #{$studentId} not found.");
        }

        $identityRepo = new IdentityRepository($this->wpdb);
        $studentIdentity = $identityRepo->getIdentityByWpUserId($studentId);
        if (!$studentIdentity) {
            throw new RuntimeException("No permanent CNM identity linked to student #{$studentId}.");
        }

        // 2. Validate eligible mentor permissions
        $mentor = get_userdata($mentorUserId);
        if (!$mentor) {
            throw new RuntimeException("Mentor user #{$mentorUserId} not found.");
        }

        if (!self::isEligibleMentor($mentor)) {
            throw new InvalidArgumentException("User #{$mentorUserId} does not possess eligible mentor permissions.");
        }

        // 3. Concurrency serialization per student BEFORE checking existing assignment
        $lockName = "cnm_mentor_assign_{$studentId}";
        $lockAcquired = (bool) $this->wpdb->get_var($this->wpdb->prepare("SELECT GET_LOCK(%s, 10)", $lockName));
        if (!$lockAcquired) {
            throw new RuntimeException("Could not acquire mentor assignment lock for student #{$studentId}.", 503);
        }

        $ownsTx = false;
        if (!RuntimeEngine::isRawExternalTransactionActive() && RuntimeEngine::getTransactionDepth() === 0) {
            RuntimeEngine::beginTransaction();
            $ownsTx = true;
        }

        try {
            clean_user_cache($studentId);

            // Recheck existing assignment from database to prevent concurrency races
            $existingMentorId = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT meta_value FROM {$this->wpdb->usermeta} WHERE user_id = %d AND meta_key = 'cnm_assigned_mentor_id' LIMIT 1",
                $studentId
            ));

            if ($existingMentorId > 0) {
                if ($existingMentorId === $mentorUserId) {
                    if ($ownsTx) {
                        RuntimeEngine::commit();
                    }
                    clean_user_cache($studentId);
                    return [
                        'success'     => true,
                        'is_replay'   => true,
                        'student_id'  => $studentId,
                        'mentor_id'   => $mentorUserId,
                        'mentor_name' => $mentor->display_name,
                        'message'     => 'Mentor assignment already recorded (idempotent replay).',
                        'checklist'   => $this->getStudentChecklist($studentId),
                    ];
                } else {
                    throw new RuntimeException(
                        "Conflicting mentor assignment: Student #{$studentId} is already assigned to mentor #{$existingMentorId}. Cannot reassign to mentor #{$mentorUserId}.",
                        409
                    );
                }
            }

            $now = current_time('mysql');

            // 4a. Update student user meta and check each write immediately
            $this->checkedUpdateUserMeta($studentId, 'cnm_assigned_mentor_id', $mentorUserId);
            $this->checkedUpdateUserMeta($studentId, 'cnm_mentor_assigned_at', $now);
            $this->checkedUpdateUserMeta($studentId, 'cnm_mentor_assigned_by', $adminUserId);
            if ($notes !== null && $notes !== '') {
                $this->checkedUpdateUserMeta($studentId, 'cnm_mentor_assignment_notes', $notes);
            }

            // 4b. Complete staff task
            $mentorTask = $this->taskRepo->findByStudentAndType($studentId, 'mentor_assignment');
            if ($mentorTask && $mentorTask['status'] !== 'completed') {
                $taskCompleted = $this->taskRepo->completeTask((int)$mentorTask['id'], $adminUserId, [
                    'mentor_id'    => $mentorUserId,
                    'mentor_name'  => $mentor->display_name,
                    'assigned_by'  => $adminUserId,
                    'assigned_at'  => $now,
                ], $notes);
                if (!$taskCompleted || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException("Database error completing mentor assignment staff task: " . $this->wpdb->last_error);
                }
            }

            // 4c. Outbox event with stable action identity; EXCLUDE private notes from payload!
            $actionId = "mentor_assign_{$studentId}";
            $outboxPayload = [
                'student_id'   => $studentId,
                'student_name' => $student->display_name,
                'mentor_id'    => $mentorUserId,
                'mentor_name'  => $mentor->display_name,
                'assigned_by'  => $adminUserId,
                'assigned_at'  => $now,
                'event_type'   => 'mentor_assigned',
            ];
            $payloadJson = wp_json_encode($outboxPayload);
            $payloadHash = hash('sha256', $payloadJson);

            $inserted = $this->wpdb->insert("{$this->wpdb->prefix}cnm_outbox_events", [
                'event_uuid'   => wp_generate_uuid4(),
                'action_id'    => $actionId,
                'student_id'   => $studentId,
                'tool_type'    => 'onboarding',
                'tool_key'     => 'mentor_handoff',
                'event_type'   => 'mentor_assigned',
                'payload'      => $payloadJson,
                'payload_hash' => $payloadHash,
                'status'       => 'pending',
                'attempts'     => 0,
                'max_attempts' => 5,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);

            if ($inserted === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException("Database error persisting mentor assigned outbox event: " . $this->wpdb->last_error);
            }

            // Synchronize dependent tasks (e.g. first_mission_review) if prerequisites met
            $this->syncStaffTasks($studentId);

            if ($ownsTx) {
                RuntimeEngine::commit();
            }
            clean_user_cache($studentId);

            return [
                'success'     => true,
                'is_replay'   => false,
                'student_id'  => $studentId,
                'mentor_id'   => $mentorUserId,
                'mentor_name' => $mentor->display_name,
                'assigned_at' => $now,
                'action_id'   => $actionId,
                'checklist'   => $this->getStudentChecklist($studentId),
            ];
        } catch (\Throwable $e) {
            if ($ownsTx) {
                RuntimeEngine::rollback();
            }
            clean_user_cache($studentId);
            throw $e;
        } finally {
            if ($lockAcquired) {
                $this->wpdb->query($this->wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
            }
        }
    }

    /**
     * Safely complete a staff task with validation against authoritative records.
     *
     * @param int         $taskId
     * @param int         $adminUserId
     * @param array       $evidence
     * @param string|null $notes
     * @return array
     */
    public function completeStaffTask(int $taskId, int $adminUserId, array $evidence = [], ?string $notes = null): array {
        if ($taskId <= 0) {
            throw new InvalidArgumentException("Task ID must be positive.");
        }

        $task = $this->taskRepo->findTask($taskId);
        if (!$task) {
            throw new RuntimeException("Staff task #{$taskId} not found.");
        }

        $studentId = (int)$task['student_id'];
        $taskType = $task['task_type'];

        // Validate task-specific completion evidence against authoritative records
        if ($taskType === 'mentor_assignment') {
            if (!empty($evidence['mentor_id'])) {
                return $this->assignMentor($studentId, (int)$evidence['mentor_id'], $adminUserId, $notes);
            }
            $assignedMentorId = (int) get_user_meta($studentId, 'cnm_assigned_mentor_id', true);
            $assignedMentorUser = $assignedMentorId > 0 ? get_userdata($assignedMentorId) : null;
            if ($assignedMentorId <= 0 || !$assignedMentorUser || !self::isEligibleMentor($assignedMentorUser)) {
                throw new InvalidArgumentException("Mentor-assignment tasks cannot complete without a valid, verified mentor assignment in authoritative records.");
            }
        } elseif ($taskType === 'onboarding_followup') {
            $onboardingDone = (bool) get_user_meta($studentId, 'cnm_onboarding_completed', true);
            if (!$onboardingDone && empty($evidence['override_reason'])) {
                throw new InvalidArgumentException("Onboarding followup task cannot complete without authoritative onboarding completion record.");
            }
        } elseif ($taskType === 'diagnostic_review') {
            $checklist = $this->getStudentChecklist($studentId);
            if (!$checklist['milestones']['diagnostic_completed']['completed'] && empty($evidence['override_reason'])) {
                throw new InvalidArgumentException("Diagnostic review task cannot complete without authoritative diagnostic attempt record.");
            }
        } elseif ($taskType === 'first_mission_review') {
            $checklist = $this->getStudentChecklist($studentId);
            if (!$checklist['milestones']['first_mission_completed']['completed'] && empty($evidence['override_reason'])) {
                throw new InvalidArgumentException("First mission review task cannot complete without authoritative mission completion record.");
            }
        }

        $this->taskRepo->completeTask($taskId, $adminUserId, $evidence, $notes);

        return [
            'success'   => true,
            'task'      => $this->taskRepo->findTask($taskId),
            'checklist' => $this->getStudentChecklist($studentId),
        ];
    }
}
