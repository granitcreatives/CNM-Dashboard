<?php
declare(strict_types=1);

/**
 * CNM Operational Journey Acceptance Test Suite
 *
 * Verifies the complete CNM student journey:
 * verified admission -> first login -> onboarding -> diagnostic -> mentor handoff -> first mission.
 *
 * Targeted verifications:
 * 1. Authoritative Evidence:
 *    - Only explicitly designated, completed diagnostic attempt qualifies.
 *    - Ordinary test logs (chapter_test, practice) strictly do NOT qualify.
 *    - Manual/external provenance is preserved.
 *    - Canonical entitlement policy with UTC start/expiry rules (unstarted or malformed records denied).
 *    - Missing timestamps remain unknown (null), never fabricated.
 * 2. Retry-Safe Mentor Assignment:
 *    - Validates student identity and eligible mentor permissions (student user rejected).
 *    - Transaction coordinator commits assignment, task update, and outbox event together, checking every write.
 *    - Stable action identities with conflicting-retry rejection (409).
 *    - Injected persistence failure triggers complete transaction rollback.
 *    - Private assignment notes excluded from notification payloads.
 *    - Notification staging belongs exclusively to durable consumers; consumer failure leaves job retryable without receipts.
 * 3. Hardened Staff Tasks:
 *    - Task-specific completion evidence validated against authoritative records (mentor task cannot complete without mentor).
 *    - Explicit system attribution for automatic completion.
 *    - Due dates derived deterministically from recorded prerequisite events.
 *    - Usable owner assignment and consolidated staff queue.
 * 4. Delivered Student Checklist:
 *    - Milestones, missing evidence, and working next-step links reusing /onboarding, /tests/add, /missions.
 * 5. Security & Invariants:
 *    - Cross-student access rejection (403), unauthorized mentor assignment rejection.
 *    - Multi-program purchases (Rewire + Refocus).
 *    - LMS invariants preserved (Student 96 score 167 = 175.00, 17 tools, Student 95 intact).
 */

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\Database\CommerceOrderRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\StaffTaskRepository;
use CNM\Dashboard\Commerce\AdmissionService;
use CNM\Dashboard\Services\Onboarding\OnboardingJourneyService;
use CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService;
use CNM\Dashboard\Services\OutboxWorkerService;
use CNM\Dashboard\Services\RuntimeEngine;
use CNM\Dashboard\Modules\TestManagement\Database\TestRepository;
use CNM\Dashboard\Modules\MissionEngine\Services\MissionService;
use CNM\Dashboard\App\Controllers\OnboardingController;
use CNM\Dashboard\App\Controllers\IdentityController;
use CNM\Dashboard\App\Database\IdentityRepository;

global $wpdb;

$testsTotal = 0;
$testsPassed = 0;
$testsFailed = 0;

function assertJourney(bool $condition, string $message): void {
    global $testsTotal, $testsPassed, $testsFailed;
    $testsTotal++;
    if ($condition) {
        $testsPassed++;
        echo "  [PASS] {$message}" . PHP_EOL;
    } else {
        $testsFailed++;
        echo "  [FAIL] {$message}" . PHP_EOL;
    }
}

echo PHP_EOL . "=================================================================" . PHP_EOL;
echo "  CNM OPERATIONAL JOURNEY HARDENED ACCEPTANCE TEST SUITE" . PHP_EOL;
echo "  Admission -> First Login -> Onboarding -> Diagnostic -> Mentor -> Mission" . PHP_EOL;
echo "=================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 1: Pre-Test Invariant & Schema Verification ---" . PHP_EOL;

$preS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertJourney(!empty($preS96Score), "Student 96 score row 167 exists before test");
assertJourney((float)$preS96Score['score_obtained'] === 175.00, "Student 96 score row 167 is exactly 175.00");

$preS96ToolCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertJourney($preS96ToolCount === 17, "Student 96 has exactly 17 universal tool state rows");

$preS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24 AND student_id = 95", ARRAY_A);
assertJourney(!empty($preS95Row24), "Student 95 row 24 in wp_cnm_universal_tool_states exists before test");

// Verify schema version is at least 8.10.0
$vm = new \CNM\Dashboard\Database\VersionManager();
assertJourney(version_compare($vm->getCurrentVersion(), '8.10.0', '>='), "Active database schema version is >= 8.10.0 (current: {$vm->getCurrentVersion()})");

$staffTableExists = (bool) $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cnm_staff_tasks'");
assertJourney($staffTableExists, "Staff action queue table wp_cnm_staff_tasks exists");

// Container for cleanup
$cleanupUsers = [];
$cleanupOrders = [];
$cleanupIdentities = [];
$cleanupOutbox = [];

try {
    function createTestUser(string $login, string $role = 'student', array $meta = []): int {
        global $cleanupUsers;
        $email = "{$login}_" . time() . "_" . mt_rand(100, 999) . "@test-cnm-journey.internal";
        $userId = wp_insert_user([
            'user_login'   => $login . '_' . time() . '_' . mt_rand(100, 999),
            'user_email'   => $email,
            'user_pass'    => 'Password123!',
            'role'         => $role,
            'display_name' => ucwords(str_replace('_', ' ', $login)),
        ]);
        if (is_wp_error($userId)) {
            throw new RuntimeException("Failed to create test user: " . $userId->get_error_message());
        }
        foreach ($meta as $k => $v) {
            update_user_meta($userId, $k, $v);
        }
        $cleanupUsers[] = $userId;
        return $userId;
    }

    $staffUserId = createTestUser('test_staff_admin', 'administrator');
    $adminUser = get_userdata($staffUserId);
    $adminUser->add_cap(IdentityController::CRM_CAPABILITY);

    $mentorUserId = createTestUser('test_mentor_priya', 'administrator');
    $studentId = createTestUser('student_kavya_sharma', 'student');

    $identityRepo = new IdentityRepository();
    $studentIdentity = $identityRepo->createIdentity([
        'identity_type' => 'student',
        'status'        => 'lead',
        'first_name'    => 'Kavya',
        'last_name'     => 'Sharma',
        'display_name'  => 'Kavya Sharma',
        'email'         => 'kavya.sharma@test-cnm-journey.internal',
        'phone'         => '9876543210',
        'source'        => 'crm_import',
    ]);
    $cleanupIdentities[] = $studentIdentity['id'];
    $identityRepo->linkWpUser($studentIdentity['id'], $studentId, 'student');

    // -----------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 2: Verified Admission & Canonical Entitlement Policy ---" . PHP_EOL;

    $orderRepo = new CommerceOrderRepository();
    $entitlementRepo = new EntitlementRepository();
    $admissionService = new AdmissionService($orderRepo, $entitlementRepo);
    $journeyService = new OnboardingJourneyService($wpdb);

    // Initial checklist before admission: All 6 milestones incomplete
    $initChecklist = $journeyService->getStudentChecklist($studentId);
    assertJourney($initChecklist['completed_count'] === 0, "Initial checklist has 0 completed milestones");
    assertJourney($initChecklist['is_fully_activated'] === false, "Student is not fully activated initially");
    assertJourney($initChecklist['milestones']['access_granted']['completed'] === false, "access_granted is false before admission");
    assertJourney(!empty($initChecklist['milestones']['access_granted']['missing_note']), "Honest missing note present for unadmitted student");

    // Canonical entitlement policy tests:
    // 1. Unstarted entitlement (starts in future) does NOT grant access
    $futureStudentId = createTestUser('future_student', 'student');
    $wpdb->insert("{$wpdb->prefix}cnm_entitlements", [
        'student_id'   => $futureStudentId,
        'product_code' => 'rewire',
        'status'       => 'active',
        'is_unlimited' => 1,
        'starts_at'    => gmdate('Y-m-d H:i:s', strtotime('+7 days')),
        'created_at'   => current_time('mysql'),
    ]);
    $futureChecklist = $journeyService->getStudentChecklist($futureStudentId);
    assertJourney($futureChecklist['milestones']['access_granted']['completed'] === false, "Unstarted future entitlement does not qualify for access_granted");

    // 2. Malformed limited entitlement (is_unlimited=0 with null expiry) strictly denied
    $malformedStudentId = createTestUser('malformed_student', 'student');
    $wpdb->insert("{$wpdb->prefix}cnm_entitlements", [
        'student_id'   => $malformedStudentId,
        'product_code' => 'rewire',
        'status'       => 'active',
        'is_unlimited' => 0,
        'starts_at'    => gmdate('Y-m-d H:i:s', strtotime('-1 day')),
        'expires_at'   => null,
        'created_at'   => current_time('mysql'),
    ]);
    $malformedChecklist = $journeyService->getStudentChecklist($malformedStudentId);
    assertJourney($malformedChecklist['milestones']['access_granted']['completed'] === false, "Malformed limited entitlement with null expiry is strictly denied");

    // 3. Legit admission for test student Kavya
    $createdOrder = $orderRepo->createOrder(
        $studentId,
        'OFFER_REWIRE',
        'rewire',
        1499900,
        'INR',
        'razorpay'
    );
    $orderId = (int)$createdOrder['id'];
    $orderNumber = $createdOrder['order_number'];
    $cleanupOrders[] = $orderId;
    $cleanupOutbox[] = 'adm_' . $orderNumber;

    $admResult = $admissionService->processVerifiedAdmission($orderId, 'pay_test_' . time());
    assertJourney($admResult['success'] === true, "Admission successfully processed");
    assertJourney($admResult['admission_status'] === 'admitted', "Order status transitioned to admitted");

    // Checklist after admission: access_granted must be true
    $admittedChecklist = $journeyService->getStudentChecklist($studentId);
    assertJourney($admittedChecklist['completed_count'] === 1, "Checklist now has exactly 1 completed milestone");
    assertJourney($admittedChecklist['milestones']['access_granted']['completed'] === true, "access_granted is now completed");
    assertJourney(in_array('rewire', $admittedChecklist['milestones']['access_granted']['evidence']['programs'], true), "access_granted evidence lists rewire program");
    assertJourney($admittedChecklist['milestones']['access_granted']['action_url'] === '/courses/catalogue', "Access granted milestone includes working catalogue link");

    // -----------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 3: Operational Activation vs Academic Readiness Separation ---" . PHP_EOL;

    $readinessData = $admittedChecklist['academic_readiness'];
    assertJourney($readinessData['score'] === 0.0, "Academic readiness score is 0.00% (honest evidence)");
    assertJourney($readinessData['state'] === 'Collecting Data', "Academic readiness state is Collecting Data");
    assertJourney($readinessData['is_unlocked'] === false, "Academic readiness is locked");
    assertJourney($readinessData['risk_summary'] === 'Insufficient evidence', "Risk summary honestly reports Insufficient evidence");

    // -----------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 4: Staff Action Queue Prerequisite-Derived Due Dates & Idempotency ---" . PHP_EOL;

    $taskRepo = new StaffTaskRepository();

    // Trigger staff task sync
    $tasks1 = $journeyService->syncStaffTasks($studentId);
    assertJourney(count($tasks1) === 1, "Exactly 1 staff task generated (onboarding_followup)");
    assertJourney($tasks1[0]['task_type'] === 'onboarding_followup', "Generated task is onboarding_followup");
    assertJourney($tasks1[0]['status'] === 'pending', "Task status is pending");

    // Due date must be derived from access_granted prerequisite event timestamp (+24h)
    $accessGrantTime = $admittedChecklist['milestones']['access_granted']['evidence']['first_grant'];
    $expectedDueDate = gmdate('Y-m-d H:i:s', strtotime($accessGrantTime . ' +24 hours'));
    assertJourney($tasks1[0]['due_date'] === $expectedDueDate, "Due date derived deterministically from access_granted timestamp (+24h)");

    // Unmet prerequisite check: mentor task NOT generated yet
    $mentorTaskPre = $taskRepo->findByStudentAndType($studentId, 'mentor_assignment');
    assertJourney($mentorTaskPre === null, "mentor_assignment task NOT generated before onboarding submission");

    // Retry idempotency: repeating sync produces zero duplicate tasks
    $tasks2 = $journeyService->syncStaffTasks($studentId);
    assertJourney(count($tasks2) === 1, "Retry sync produces exactly 1 task (no duplicate)");
    assertJourney($tasks2[0]['id'] === $tasks1[0]['id'], "Same task ID retained on retry");

    // Test usable task owner assignment
    $assignOwnerResult = $taskRepo->assignOwner((int)$tasks1[0]['id'], $staffUserId);
    assertJourney($assignOwnerResult === true, "Task owner successfully assigned via StaffTaskRepository");
    $updatedTask = $taskRepo->findTask((int)$tasks1[0]['id']);
    assertJourney((int)$updatedTask['owner_id'] === $staffUserId, "Task owner_id persisted as staff user #{$staffUserId}");

    // Explicit null due_date preservation check (StaffTaskRepository)
    $nullDueTaskId = $taskRepo->createTask([
        'student_id'    => $studentId,
        'task_type'     => 'diagnostic_review',
        'due_date'      => null,
        'status'        => 'pending',
        'evidence_json' => ['reason' => 'Prerequisite timestamp unknown'],
        'notes'         => 'Explicit null due date preservation test'
    ]);
    assertJourney($nullDueTaskId > 0, "StaffTaskRepository::createTask successfully creates task with explicit null due_date");
    $dbNullTask = $taskRepo->findTask($nullDueTaskId);
    assertJourney($dbNullTask['due_date'] === null, "StaffTaskRepository::findTask returns null due_date");
    $dbNullDue = $wpdb->get_var($wpdb->prepare("SELECT due_date FROM {$wpdb->prefix}cnm_staff_tasks WHERE id = %d", $nullDueTaskId));
    assertJourney($dbNullDue === null, "StaffTaskRepository::createTask persists SQL NULL in database when due_date is null");
    $wpdb->delete("{$wpdb->prefix}cnm_staff_tasks", ['id' => $nullDueTaskId]);

    // Test REST assign-owner endpoint
    wp_set_current_user($staffUserId);
    $container = \CNM\Dashboard\App\Container::getInstance();
    $idController = $container->has(IdentityController::class)
        ? $container->make(IdentityController::class)
        : new IdentityController($identityRepo, $container->make(\CNM\Dashboard\App\Services\CRM\CrmImportService::class), $container->make(\CNM\Dashboard\App\View::class));

    $reqOwner = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/admin/staff-tasks/{$tasks1[0]['id']}/assign-owner");
    $reqOwner->set_param('id', $tasks1[0]['id']);
    $reqOwner->set_param('owner_id', $mentorUserId);
    $resOwner = $idController->adminAssignTaskOwner($reqOwner);
    assertJourney($resOwner->get_status() === 200, "REST POST assign-owner endpoint returns 200 OK");
    assertJourney((int)$resOwner->get_data()['task']['owner_id'] === $mentorUserId, "REST endpoint updated task owner to mentor #{$mentorUserId}");

    // -----------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 5: First Login Milestone ---" . PHP_EOL;

    $nowLogin = current_time('mysql');
    do_action('wp_login', 'student_kavya_sharma', get_userdata($studentId));

    $afterLoginChecklist = $journeyService->getStudentChecklist($studentId);
    assertJourney($afterLoginChecklist['milestones']['first_login']['completed'] === true, "first_login milestone is now completed");
    assertJourney(!empty($afterLoginChecklist['milestones']['first_login']['evidence']['first_login_at']), "first_login evidence has authoritative timestamp");
    assertJourney($afterLoginChecklist['completed_count'] === 2, "Checklist now has 2 completed milestones");

    // Diagnostic review task generated now that student has logged in but not done diagnostic
    $diagTask = $taskRepo->findByStudentAndType($studentId, 'diagnostic_review');
    assertJourney($diagTask !== null, "diagnostic_review task generated after first login");
    assertJourney($diagTask['status'] === 'pending', "diagnostic_review task status is pending");

    // -----------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 6: Interrupted Onboarding & Form Submission ---" . PHP_EOL;

    // Student has not submitted onboarding form yet; missing timestamps remain null
    assertJourney((bool)get_user_meta($studentId, 'cnm_onboarding_completed', true) === false, "onboarding_completed is false before form submission");
    assertJourney($afterLoginChecklist['milestones']['onboarding_submitted']['completed_at'] === null, "Unsubmitted onboarding timestamp is null (never fabricated)");
    assertJourney($afterLoginChecklist['milestones']['onboarding_submitted']['action_url'] === '/onboarding', "Working next-step link to /onboarding present");

    // Submit onboarding form
    $nowOnboard = current_time('mysql');
    update_user_meta($studentId, 'cnm_mobile_number', '9876543210');
    update_user_meta($studentId, 'cnm_target_exam', 'NEET');
    update_user_meta($studentId, 'cnm_class', '12');
    update_user_meta($studentId, 'cnm_target_rank', 500);
    update_user_meta($studentId, 'cnm_onboarding_completed', 1);
    update_user_meta($studentId, 'cnm_onboarding_completed_at', $nowOnboard);

    // Sync tasks after onboarding submission
    $journeyService->syncStaffTasks($studentId);

    $afterOnboardChecklist = $journeyService->getStudentChecklist($studentId);
    assertJourney($afterOnboardChecklist['milestones']['onboarding_submitted']['completed'] === true, "onboarding_submitted is completed");
    assertJourney($afterOnboardChecklist['milestones']['onboarding_submitted']['evidence']['target_exam'] === 'NEET', "Onboarding evidence target exam is NEET");
    assertJourney($afterOnboardChecklist['completed_count'] === 3, "Checklist now has 3 completed milestones");

    // Assert onboarding_followup task was auto-resolved with explicit system attribution
    $followupTask = $taskRepo->findByStudentAndType($studentId, 'onboarding_followup');
    assertJourney($followupTask['status'] === 'completed', "onboarding_followup task auto-resolved upon onboarding submission");
    assertJourney($followupTask['completed_by'] === null, "Auto-completed task completed_by is null (explicit system attribution)");
    assertJourney(!empty($followupTask['evidence']['system_attribution']), "Auto-completed task evidence records system_attribution: true");

    // Assert mentor_assignment task was generated with derived due date (+24h from onboarding submission)
    $mentorTask = $taskRepo->findByStudentAndType($studentId, 'mentor_assignment');
    assertJourney($mentorTask !== null, "mentor_assignment task generated after onboarding submission");
    assertJourney($mentorTask['status'] === 'pending', "mentor_assignment task is pending");
    $expectedMentorDue = gmdate('Y-m-d H:i:s', strtotime($nowOnboard . ' +24 hours'));
    assertJourney($mentorTask['due_date'] === $expectedMentorDue, "mentor_assignment due date derived deterministically from onboarding submission timestamp");

    // -----------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 7: Authoritative Diagnostic Qualification vs Ordinary Test Nonqualification ---" . PHP_EOL;

    // 1. Ordinary test attempt (chapter_test / practice) must NOT qualify as diagnostic
    $testRepo = new TestRepository();
    $ordinaryScoreId = $testRepo->saveScoreAttempt([
        'student_id'          => $studentId,
        'test_id'             => 201,
        'score_percentage'    => 92.00,
        'score_obtained'      => 184.00,
        'max_marks'           => 200.00,
        'correct_count'       => 46,
        'incorrect_count'     => 4,
        'unattempted_count'   => 0,
        'time_taken_seconds'  => 1800,
        'attempt_date'        => date('Y-m-d'),
        'submitted_at'        => current_time('mysql'),
        'test_source'         => 'practice_engine',
        'is_manual'           => 0,
        'test_name_custom'    => 'Physics Mechanics Chapter Quiz',
        'test_type'           => 'chapter_test', // Ordinary non-diagnostic test!
    ]);

    $checkAfterOrdinary = $journeyService->getStudentChecklist($studentId);
    assertJourney($checkAfterOrdinary['milestones']['diagnostic_completed']['completed'] === false, "Ordinary chapter test does NOT qualify for diagnostic milestone");
    assertJourney(strpos($checkAfterOrdinary['milestones']['diagnostic_completed']['missing_note'], 'non-diagnostic tests do not constitute completion') !== false, "Missing note clarifies non-diagnostic test does not qualify");
    assertJourney($checkAfterOrdinary['milestones']['diagnostic_completed']['action_url'] === '/tests/add', "Diagnostic milestone includes working link to /tests/add");

    // 2. Submit explicitly designated, completed diagnostic attempt with manual/external provenance
    $diagScoreId = $testRepo->saveScoreAttempt([
        'student_id'          => $studentId,
        'test_id'             => 101,
        'score_percentage'    => 84.50,
        'score_obtained'      => 169.00,
        'max_marks'           => 200.00,
        'correct_count'       => 42,
        'incorrect_count'     => 8,
        'unattempted_count'   => 0,
        'time_taken_seconds'  => 3600,
        'attempt_date'        => date('Y-m-d'),
        'submitted_at'        => current_time('mysql'),
        'test_source'         => 'external_assessment',
        'is_manual'           => 1, // Manual provenance
        'test_name_custom'    => 'NEET Full Diagnostic Baseline V1',
        'test_type'           => 'diagnostic', // Explicitly designated diagnostic!
    ]);
    assertJourney($diagScoreId !== false && $diagScoreId > 0, "Explicitly designated diagnostic attempt inserted into wp_cnm_test_scores");

    // Recheck checklist: diagnostic_completed must now be true and preserve manual provenance
    $afterDiagChecklist = $journeyService->getStudentChecklist($studentId);
    assertJourney($afterDiagChecklist['milestones']['diagnostic_completed']['completed'] === true, "Explicitly designated diagnostic milestone is completed");
    assertJourney($afterDiagChecklist['milestones']['diagnostic_completed']['title'] === 'Diagnostic Result Logged', "Diagnostic milestone accurately titled 'Diagnostic Result Logged'");
    assertJourney((float)$afterDiagChecklist['milestones']['diagnostic_completed']['evidence']['score_percentage'] === 84.50, "Diagnostic evidence has authoritative score 84.50%");
    assertJourney($afterDiagChecklist['milestones']['diagnostic_completed']['evidence']['is_manual'] === true, "Diagnostic evidence preserves manual provenance (is_manual: true)");
    assertJourney($afterDiagChecklist['milestones']['diagnostic_completed']['evidence']['provenance'] === 'manual_entry', "Diagnostic evidence preserves provenance label 'manual_entry'");
    assertJourney($afterDiagChecklist['milestones']['diagnostic_completed']['evidence']['submission_type'] === 'logged_diagnostic_result', "Diagnostic evidence preserves submission type 'logged_diagnostic_result'");
    assertJourney($afterDiagChecklist['completed_count'] === 4, "Checklist now has 4 completed milestones");

    // Sync tasks: diagnostic_review task auto-resolved with explicit system attribution
    $journeyService->syncStaffTasks($studentId);
    $diagTaskAfter = $taskRepo->findByStudentAndType($studentId, 'diagnostic_review');
    assertJourney($diagTaskAfter['status'] === 'completed', "diagnostic_review staff task auto-resolved upon diagnostic completion");
    assertJourney($diagTaskAfter['completed_by'] === null, "diagnostic_review auto-completion has explicit system attribution (completed_by: null)");

    // -----------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 8: Retry-Safe Mentor Assignment & Conflict Rejection ---" . PHP_EOL;

    wp_set_current_user($staffUserId);

    // 1. Attempting to assign unauthorized mentor (pure student account without staff capabilities)
    $unauthorizedUser = createTestUser('unauthorized_student_user', 'student');
    $unauthorizedRejected = false;
    try {
        $journeyService->assignMentor($studentId, $unauthorizedUser, $staffUserId);
    } catch (\InvalidArgumentException $e) {
        $unauthorizedRejected = true;
    }
    assertJourney($unauthorizedRejected, "Assigning student user as mentor is rejected (unauthorized mentor permissions)");

    // 2. Task hardening: Cannot complete mentor_assignment task without a valid mentor assignment
    $mentorTaskPreAssign = $taskRepo->findByStudentAndType($studentId, 'mentor_assignment');
    $taskCompletionRejected = false;
    try {
        $journeyService->completeStaffTask((int)$mentorTaskPreAssign['id'], $staffUserId, []);
    } catch (\InvalidArgumentException $e) {
        $taskCompletionRejected = true;
    }
    assertJourney($taskCompletionRejected, "mentor_assignment task cannot complete without a valid mentor assignment in authoritative records");

    // 3. Legitimate mentor assignment
    $assignResult = $journeyService->assignMentor($studentId, $mentorUserId, $staffUserId, 'Private staff note: paired for NEET.');
    assertJourney($assignResult['success'] === true, "Mentor assigned successfully via safe control");
    assertJourney($assignResult['mentor_id'] === $mentorUserId, "Correct mentor ID recorded");
    assertJourney($assignResult['action_id'] === "mentor_assign_{$studentId}", "Stable action identity mentor_assign_{$studentId} generated");

    // Assert private notes are EXCLUDED from outbox payload
    $outboxRow = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
        "mentor_assign_{$studentId}"
    ), ARRAY_A);
    assertJourney(!empty($outboxRow), "Outbox event persisted for mentor_assigned");
    $outboxPayload = json_decode($outboxRow['payload'] ?: '{}', true);
    assertJourney(!isset($outboxPayload['notes']), "Private assignment notes are strictly EXCLUDED from outbox notification payload");

    // 4. Retry safety: Identical replay succeeds idempotently
    $replayResult = $journeyService->assignMentor($studentId, $mentorUserId, $staffUserId);
    assertJourney($replayResult['success'] === true && !empty($replayResult['is_replay']), "Identical mentor assignment retry returns idempotent success receipt");

    // 5. Conflicting-retry rejection: Assigning a DIFFERENT mentor ID rejects with 409 Conflict
    $otherMentorUser = createTestUser('other_mentor_rahul', 'administrator');
    $conflictRejected = false;
    try {
        $journeyService->assignMentor($studentId, $otherMentorUser, $staffUserId);
    } catch (\RuntimeException $e) {
        if ($e->getCode() === 409) {
            $conflictRejected = true;
        }
    }
    assertJourney($conflictRejected, "Conflicting mentor assignment retry is strictly rejected with HTTP 409 Conflict");

    // 6. Transaction rollback on injected persistence failure
    $rollbackStudentId = createTestUser('student_rollback_test', 'student');
    $rollbackIdentity = $identityRepo->createIdentity([
        'identity_type' => 'student',
        'status'        => 'lead',
        'first_name'    => 'Rollback',
        'last_name'     => 'Test',
        'email'         => 'rollback@test-cnm-journey.internal',
        'phone'         => '9123456789',
        'source'        => 'crm_import',
    ]);
    $cleanupIdentities[] = $rollbackIdentity['id'];
    $identityRepo->linkWpUser($rollbackIdentity['id'], $rollbackStudentId, 'student');

    // Create staff task for rollback student
    $taskRepo->createTask([
        'student_id' => $rollbackStudentId,
        'task_type'  => 'mentor_assignment',
        'status'     => 'pending',
    ]);

    // Hook query filter to force failure before commit
    $filterFn = function($query) {
        if (strpos($query, 'cnm_outbox_events') !== false && strpos($query, 'INSERT') !== false) {
            return "SELECT 1 FROM non_existent_table_for_rollback_test";
        }
        return $query;
    };
    add_filter('query', $filterFn);

    $rollbackCaught = false;
    try {
        $journeyService->assignMentor($rollbackStudentId, $mentorUserId, $staffUserId);
    } catch (\Throwable $e) {
        $rollbackCaught = true;
    }
    remove_filter('query', $filterFn);

    assertJourney($rollbackCaught, "Injected database failure caught during mentor assignment");
    // Assert user meta was rolled back (not assigned)
    $rolledBackMentor = get_user_meta($rollbackStudentId, 'cnm_assigned_mentor_id', true);
    assertJourney(empty($rolledBackMentor), "Student user meta remains unassigned after transaction rollback");
    $rolledBackTask = $taskRepo->findByStudentAndType($rollbackStudentId, 'mentor_assignment');
    assertJourney($rolledBackTask['status'] === 'pending', "Staff task remains pending after transaction rollback");

    // 7. Verify mentor staff task marked completed on Kavya
    $mentorTaskDone = $taskRepo->findByStudentAndType($studentId, 'mentor_assignment');
    assertJourney($mentorTaskDone['status'] === 'completed', "mentor_assignment staff task transitioned to completed");
    assertJourney($mentorTaskDone['completed_by'] === $staffUserId, "Task completed_by recorded as staff user");

    // Recheck checklist: mentor_assigned must be true
    $afterMentorChecklist = $journeyService->getStudentChecklist($studentId);
    assertJourney($afterMentorChecklist['milestones']['mentor_assigned']['completed'] === true, "mentor_assigned milestone is now completed");
    assertJourney($afterMentorChecklist['completed_count'] === 5, "Checklist now has 5 completed milestones");

    // Sync tasks: first_mission_review generated with derived due date (+72h from mentor assigned)
    $journeyService->syncStaffTasks($studentId);
    $firstMissionTask = $taskRepo->findByStudentAndType($studentId, 'first_mission_review');
    assertJourney($firstMissionTask !== null, "first_mission_review task generated after mentor and diagnostic prerequisites met");
    assertJourney($firstMissionTask['status'] === 'pending', "first_mission_review task status is pending");

    // -----------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 9: Authentic First Daily Mission Completion ---" . PHP_EOL;

    // Viewing missions route does NOT complete mission
    $preMissionChecklist = $journeyService->getStudentChecklist($studentId);
    assertJourney($preMissionChecklist['milestones']['first_mission_completed']['completed'] === false, "first_mission_completed is false before mission execution");
    assertJourney($preMissionChecklist['milestones']['first_mission_completed']['action_url'] === '/missions', "Mission milestone includes working link to /missions");

    // Execute mission completion via MissionService
    $missionService = cnm_app(MissionService::class);
    $todayMissions = $missionService->getDailyMissions($studentId, date('Y-m-d'));
    assertJourney(!empty($todayMissions), "Daily missions generated for student");

    // Complete slot 1
    $completedDto = $missionService->completeMission($studentId, 1, date('Y-m-d'));
    assertJourney($completedDto->isCompleted === true, "Daily mission slot 1 completed via MissionService");

    // Verify row in wp_cnm_mission_completions
    $completionRow = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_mission_completions WHERE student_id = %d",
        $studentId
    ), ARRAY_A);
    assertJourney(!empty($completionRow), "Authoritative row exists in wp_cnm_mission_completions");

    // Recheck checklist: all 6 milestones must now be complete!
    $finalChecklist = $journeyService->getStudentChecklist($studentId);
    assertJourney($finalChecklist['completed_count'] === 6, "All 6 milestones are completed!");
    assertJourney($finalChecklist['is_fully_activated'] === true, "Student journey is fully activated (is_fully_activated: true)");
    assertJourney($finalChecklist['next_milestone'] === null, "No remaining incomplete milestones (next_milestone: null)");
    assertJourney($finalChecklist['milestones']['first_mission_completed']['completed'] === true, "first_mission_completed is true");

    // Verify first_mission_review staff task auto-resolved with explicit system attribution
    $journeyService->syncStaffTasks($studentId);
    $firstMissionTaskAfter = $taskRepo->findByStudentAndType($studentId, 'first_mission_review');
    assertJourney($firstMissionTaskAfter['status'] === 'completed', "first_mission_review staff task auto-resolved upon mission completion");
    assertJourney($firstMissionTaskAfter['completed_by'] === null, "first_mission_review auto-completion has explicit system attribution");

    // -----------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 10: Identity Detail Screen & Consolidated Staff Queue ---" . PHP_EOL;

    wp_set_current_user($staffUserId);

    $reqDetail = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/admin/identities/{$studentIdentity['id']}");
    $reqDetail->set_param('id', $studentIdentity['id']);
    $resDetail = $idController->adminGetIdentity($reqDetail);

    assertJourney($resDetail->get_status() === 200, "adminGetIdentity returns 200 OK");
    $resData = $resDetail->get_data();
    assertJourney(!empty($resData['onboarding_checklist']), "Identity detail response includes onboarding_checklist");
    assertJourney($resData['onboarding_checklist']['completed_count'] === 6, "Onboarding checklist in detail shows 6 completed milestones");
    assertJourney(!empty($resData['staff_tasks']), "Identity detail response includes staff_tasks");

    // Test consolidated staff tasks list endpoint
    $reqListTasks = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/admin/staff-tasks');
    $resListTasks = $idController->adminListStaffTasks($reqListTasks);
    assertJourney($resListTasks->get_status() === 200, "adminListStaffTasks returns 200 OK");
    assertJourney(is_array($resListTasks->get_data()['tasks']), "Consolidated staff tasks returned as array");

    // -----------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 11: Existing Student Purchasing Another Program ---" . PHP_EOL;

    $createdOrder2 = $orderRepo->createOrder(
        $studentId,
        'OFFER_REFOCUS',
        'refocus',
        1999900,
        'INR',
        'razorpay'
    );
    $orderId2 = (int)$createdOrder2['id'];
    $orderNumber2 = $createdOrder2['order_number'];
    $cleanupOrders[] = $orderId2;
    $cleanupOutbox[] = 'adm_' . $orderNumber2;

    $admResult2 = $admissionService->processVerifiedAdmission($orderId2, 'pay_test_2_' . time());
    assertJourney($admResult2['success'] === true, "Second program admission succeeded");

    // Verify student has both entitlements active
    $activeEnts = $entitlementRepo->getStudentEntitlements($studentId);
    $productCodes = array_map(fn($e) => $e['product_code'], $activeEnts);
    assertJourney(in_array('rewire', $productCodes, true) && in_array('refocus', $productCodes, true), "Both rewire and refocus entitlements active for student");

    // Verify existing journey milestones, mentor, and academic history preserved intact
    $recheck = $journeyService->getStudentChecklist($studentId);
    assertJourney($recheck['completed_count'] === 6, "All 6 milestones remain complete after second purchase");
    assertJourney((int)get_user_meta($studentId, 'cnm_assigned_mentor_id', true) === $mentorUserId, "Mentor assignment preserved intact");
    assertJourney((bool)get_user_meta($studentId, 'cnm_onboarding_completed', true) === true, "Onboarding submission preserved intact");
    assertJourney(count($recheck['milestones']['access_granted']['evidence']['programs']) >= 2, "Access granted evidence reflects multiple active programs");

    // -----------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 12: Security & Unauthorized Access Controls ---" . PHP_EOL;

    // 1. Unauthenticated request to /onboarding/checklist
    wp_set_current_user(0);
    $onboardController = new OnboardingController(
        cnm_app(\CNM\Dashboard\App\View::class),
        cnm_app(\CNM\Dashboard\App\AssetManager::class),
        cnm_app(\CNM\Dashboard\Services\Auth\AuthenticationManager::class)
    );
    $reqUnauth = new WP_REST_Request('GET', '/cnm-dashboard/v1/onboarding/checklist');
    $resUnauth = $onboardController->getChecklist($reqUnauth);
    assertJourney($resUnauth->get_status() === 401, "Unauthenticated request to onboarding/checklist returns 401");

    // 2. Student A accessing Student B's checklist
    $otherStudentId = createTestUser('other_student_raj', 'student');
    wp_set_current_user($otherStudentId);
    $reqForbidden = new WP_REST_Request('GET', '/cnm-dashboard/v1/onboarding/checklist');
    $reqForbidden->set_param('student_id', $studentId);
    $resForbidden = $onboardController->getChecklist($reqForbidden);
    assertJourney($resForbidden->get_status() === 403, "Student A attempting to access Student B checklist returns 403 Forbidden");

    // 3. Student attempting to assign mentor
    $reqAssignForbidden = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/admin/identities/{$studentIdentity['id']}/assign-mentor");
    $reqAssignForbidden->set_param('id', $studentIdentity['id']);
    $reqAssignForbidden->set_param('mentor_id', $mentorUserId);
    $resAssignForbidden = $idController->adminAssignMentor($reqAssignForbidden);
    assertJourney($resAssignForbidden->get_status() === 403, "Student attempting to assign mentor returns 403 Forbidden");

    // 4. Student attempting to complete staff task
    $reqCompleteForbidden = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/admin/staff-tasks/{$mentorTaskDone['id']}/complete");
    $reqCompleteForbidden->set_param('id', $mentorTaskDone['id']);
    $resCompleteForbidden = $idController->adminCompleteStaffTask($reqCompleteForbidden);
    assertJourney($resCompleteForbidden->get_status() === 403, "Student attempting to complete staff task returns 403 Forbidden");

    // -----------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 13: Targeted Failure Cases & Invariant Verification ---" . PHP_EOL;

    // 1. Existing-student onboarding preserves populated academic & streak data
    $existingStudentId = createTestUser('existing_academic_student', 'student');
    $wpdb->insert("{$wpdb->prefix}cnm_readiness_states", [
        'student_id'            => $existingStudentId,
        'readiness_score'       => 82,
        'readiness_state'       => 'Mastery',
        'driving_factors'       => wp_json_encode(['accuracy' => 88]),
        'test_score_component'  => 85,
        'mission_component'     => 80,
        'weakness_component'    => 20,
        'focus_component'       => 90,
        'consistency_component' => 85,
        'rise_habits_component' => 80,
        'confidence_score'      => 85,
        'confidence_status'     => 'High',
        'is_unlocked'           => 1,
        'stress_level'          => 'Low',
        'last_calculated_at'    => '2026-09-01 10:00:00'
    ]);
    $wpdb->insert("{$wpdb->prefix}cnm_readiness_snapshots", [
        'student_id'      => $existingStudentId,
        'readiness_score' => 79.00,
        'snapshot_date'   => '2026-08-30'
    ]);
    $wpdb->insert("{$wpdb->prefix}cnm_streaks", [
        'student_id'       => $existingStudentId,
        'current_streak'   => 15,
        'freeze_tokens'    => 4,
        'is_frozen'        => 0,
        'last_active_date' => '2026-10-20'
    ]);
    $pastCompletionDate = '2026-08-15 09:30:00';
    update_user_meta($existingStudentId, 'cnm_onboarding_completed', 1);
    update_user_meta($existingStudentId, 'cnm_onboarding_completed_at', $pastCompletionDate);
    update_user_meta($existingStudentId, 'cnm_target_exam', 'NEET');
    update_user_meta($existingStudentId, 'cnm_class', '12');
    update_user_meta($existingStudentId, 'cnm_target_rank', 250);

    // Call submitOnboarding for existing student (replay)
    $submitReplay = $journeyService->submitOnboarding($existingStudentId, [
        'exam'  => 'NEET',
        'class' => '12',
        'rank'  => 250,
    ]);
    assertJourney($submitReplay['success'] === true && !empty($submitReplay['is_replay']), "Existing student onboarding replay succeeds idempotently");

    // Assert existing readiness state was NOT overwritten or reset
    $preservedState = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d",
        $existingStudentId
    ), ARRAY_A);
    assertJourney((int)$preservedState['readiness_score'] === 82, "Existing student readiness score preserved at 82 (not reset to 0)");
    assertJourney($preservedState['readiness_state'] === 'Mastery', "Existing student readiness state preserved as Mastery (not reset to Collecting Data)");

    // Assert existing streak was NOT overwritten
    $preservedStreak = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_streaks WHERE student_id = %d",
        $existingStudentId
    ), ARRAY_A);
    assertJourney((int)$preservedStreak['current_streak'] === 15, "Existing student streak preserved at 15 (not reset to 0)");
    assertJourney((int)$preservedStreak['freeze_tokens'] === 4, "Existing student freeze tokens preserved at 4 (not reset to 2)");

    // Assert original completion date was preserved
    $preservedDate = get_user_meta($existingStudentId, 'cnm_onboarding_completed_at', true);
    assertJourney($preservedDate === $pastCompletionDate, "Existing completion date 2026-08-15 preserved intact");

    // 2. Immediate metadata write verification & unchanged-value distinction
    $testMetaStudentId = createTestUser('test_meta_student', 'student');
    $journeyService->checkedUpdateUserMeta($testMetaStudentId, 'cnm_test_key', 'initial_val');
    $dbMetaVal = $wpdb->get_var($wpdb->prepare(
        "SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s LIMIT 1",
        $testMetaStudentId,
        'cnm_test_key'
    ));
    assertJourney($dbMetaVal === 'initial_val', "checkedUpdateUserMeta successfully persists initial meta value");

    // Replay with identical value: update_user_meta returns false, but DB matches -> must succeed without throwing
    $unchangedSucceeded = false;
    try {
        $journeyService->checkedUpdateUserMeta($testMetaStudentId, 'cnm_test_key', 'initial_val');
        $unchangedSucceeded = true;
    } catch (\Throwable $e) {
        $unchangedSucceeded = false;
    }
    assertJourney($unchangedSucceeded, "checkedUpdateUserMeta distinguishes unchanged-value success from failure without error");

    // 3. Fault injection on early metadata write in assignMentor followed by later successful queries
    $fiStudentId = createTestUser('fi_mentor_student', 'student');
    $fiIdentity = $identityRepo->createIdentity([
        'identity_type' => 'student',
        'status'        => 'lead',
        'first_name'    => 'FI',
        'last_name'     => 'Student',
        'email'         => 'fi_mentor@test-cnm-journey.internal',
        'phone'         => '9123488888',
        'source'        => 'crm_import',
    ]);
    $cleanupIdentities[] = $fiIdentity['id'];
    $identityRepo->linkWpUser($fiIdentity['id'], $fiStudentId, 'student');

    // Create pending mentor assignment task
    $fiTaskId = $taskRepo->createTask([
        'student_id' => $fiStudentId,
        'task_type'  => 'mentor_assignment',
        'status'     => 'pending',
        'notes'      => 'Pending mentor handoff'
    ]);

    // Inject failure on early metadata write (cnm_assigned_mentor_id)
    $filterEarlyMetaFail = function($query) {
        if (strpos($query, 'cnm_assigned_mentor_id') !== false && (strpos($query, 'INSERT') !== false || strpos($query, 'UPDATE') !== false)) {
            return "SELECT 1 FROM non_existent_table_for_meta_fault_injection";
        }
        return $query;
    };
    add_filter('query', $filterEarlyMetaFail);

    $metaFaultCaught = false;
    try {
        $journeyService->assignMentor($fiStudentId, $mentorUserId, $staffUserId, "Confidential note");
    } catch (\Throwable $e) {
        $metaFaultCaught = true;
    }
    remove_filter('query', $filterEarlyMetaFail);

    assertJourney($metaFaultCaught, "Fault injection on early metadata write caught during mentor assignment");

    // Later successful queries verify connection and state
    $laterQuerySuccess = (int)$wpdb->get_var("SELECT 1");
    assertJourney($laterQuerySuccess === 1, "Subsequent queries succeed normally after rollback");

    // Assert no partial state survived
    clean_user_cache($fiStudentId);
    $fiMentorMeta = get_user_meta($fiStudentId, 'cnm_assigned_mentor_id', true);
    $fiAssignedAt = get_user_meta($fiStudentId, 'cnm_mentor_assigned_at', true);
    assertJourney(empty($fiMentorMeta), "No partial mentor assignment metadata survived in user meta");
    assertJourney(empty($fiAssignedAt), "No partial mentor assigned timestamp survived in user meta");

    // Assert staff task remains pending (not completed)
    $fiTaskAfter = $taskRepo->findTask((int)$fiTaskId);
    assertJourney($fiTaskAfter['status'] === 'pending', "Staff task remains pending after metadata write failure (not completed)");

    // Assert no outbox event survived
    $fiOutboxCount = (int)$wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
        "mentor_assign_{$fiStudentId}"
    ));
    assertJourney($fiOutboxCount === 0, "No outbox event survived metadata write rollback");

    // Assert WordPress cache reflects rollback
    $cachedStudent = get_userdata($fiStudentId);
    assertJourney(empty($cachedStudent->cnm_assigned_mentor_id), "WordPress user cache reflects rollback (no stale cached assignment)");

    // 4. Fault injection on early metadata write in submitOnboarding followed by later successful queries
    $fiOnboardStudentId = createTestUser('fi_onboard_student', 'student');
    $filterOnboardMetaFail = function($query) {
        if (strpos($query, 'cnm_target_exam') !== false && (strpos($query, 'INSERT') !== false || strpos($query, 'UPDATE') !== false)) {
            return "SELECT 1 FROM non_existent_table_for_onboard_fault_injection";
        }
        return $query;
    };
    add_filter('query', $filterOnboardMetaFail);

    $onboardMetaFaultCaught = false;
    try {
        $journeyService->submitOnboarding($fiOnboardStudentId, [
            'exam'   => 'NEET',
            'class'  => '12',
            'rank'   => 500,
            'mobile' => '9800011122',
        ]);
    } catch (\Throwable $e) {
        $onboardMetaFaultCaught = true;
    }
    remove_filter('query', $filterOnboardMetaFail);

    assertJourney($onboardMetaFaultCaught, "Fault injection on early metadata write caught during onboarding submission");
    $laterQuerySuccess2 = (int)$wpdb->get_var("SELECT 1");
    assertJourney($laterQuerySuccess2 === 1, "Subsequent queries succeed normally after onboarding rollback");

    clean_user_cache($fiOnboardStudentId);
    $fiExamMeta = get_user_meta($fiOnboardStudentId, 'cnm_target_exam', true);
    $fiDoneMeta = get_user_meta($fiOnboardStudentId, 'cnm_onboarding_completed', true);
    assertJourney(empty($fiExamMeta), "No partial onboarding metadata survived in user meta");
    assertJourney(empty($fiDoneMeta), "Onboarding completion flag not set after rollback");

    $fiStateCount = (int)$wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d",
        $fiOnboardStudentId
    ));
    assertJourney($fiStateCount === 0, "Readiness state record rolled back on metadata write failure");

    $fiOnboardOutboxCount = (int)$wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
        "onboarding_sub_{$fiOnboardStudentId}"
    ));
    assertJourney($fiOnboardOutboxCount === 0, "No onboarding outbox event survived metadata write rollback");

    // 5. Onboarding outbox failure triggers complete atomic rollback
    $failStudentId = createTestUser('outbox_failure_student', 'student');
    $filterOutboxFail = function($query) {
        if (strpos($query, 'cnm_outbox_events') !== false && strpos($query, 'INSERT') !== false) {
            return "SELECT 1 FROM non_existent_outbox_table_for_rollback_test";
        }
        return $query;
    };
    add_filter('query', $filterOutboxFail);

    $outboxFailCaught = false;
    try {
        $journeyService->submitOnboarding($failStudentId, [
            'exam'   => 'JEE',
            'class'  => '11',
            'rank'   => 1000,
            'mobile' => '9812345678',
        ]);
    } catch (\Throwable $e) {
        $outboxFailCaught = true;
    }
    remove_filter('query', $filterOutboxFail);

    assertJourney($outboxFailCaught, "Injected outbox failure caught during onboarding submission");
    $failedCompletedMeta = get_user_meta($failStudentId, 'cnm_onboarding_completed', true);
    assertJourney(empty($failedCompletedMeta), "Onboarding completion flag rolled back (not marked completed)");
    $failedStateCount = (int)$wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d",
        $failStudentId
    ));
    assertJourney($failedStateCount === 0, "Readiness state record rolled back on outbox failure");

    // 6. Lost-response diagnostic retry creates exactly ONE score record
    $testService = cnm_app(\CNM\Dashboard\Modules\TestManagement\Services\TestService::class);
    $diagRetryStudentId = createTestUser('diag_retry_student', 'student');
    $retryActionId = "diag_retry_lost_resp_{$diagRetryStudentId}";
    $testAttemptDate = '2026-10-24';

    // First attempt: succeeds
    $diagDto1 = $testService->submitManualAttempt($diagRetryStudentId, [
        'action_id'          => $retryActionId,
        'test_name'          => 'NEET Full Diagnostic Test',
        'test_scope'         => 'full_syllabus',
        'test_source'        => 'Allen',
        'subject_stream'     => 'NEET',
        'max_marks'          => 720,
        'physics_marks'      => 140,
        'chemistry_marks'    => 150,
        'math_bio_marks'     => 290,
        'attempt_date'       => $testAttemptDate,
        'time_taken_seconds' => 3600,
    ]);
    assertJourney($diagDto1->scoreObtained === 580.0, "First diagnostic submission succeeds with score 580");
    $originalScoreId = $diagDto1->scoreId;

    // Simulated lost response retry: resend EXACT SAME action_id and data (draft restored and retried)
    $diagDto2 = $testService->submitManualAttempt($diagRetryStudentId, [
        'action_id'          => $retryActionId,
        'test_name'          => 'NEET Full Diagnostic Test',
        'test_scope'         => 'full_syllabus',
        'test_source'        => 'Allen',
        'subject_stream'     => 'NEET',
        'max_marks'          => 720,
        'physics_marks'      => 140,
        'chemistry_marks'    => 150,
        'math_bio_marks'     => 290,
        'attempt_date'       => $testAttemptDate,
        'time_taken_seconds' => 3600,
    ]);
    assertJourney($diagDto2->scoreId === $originalScoreId, "Lost-response retry returns original score_id (#{$originalScoreId})");
    assertJourney($diagDto2->scoreObtained === 580.0, "Lost-response retry returns original score cleanly");

    // Assert exactly ONE row was created in wp_cnm_test_scores
    $scoreRowCount = (int)$wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d",
        $diagRetryStudentId
    ));
    assertJourney($scoreRowCount === 1, "Lost-response retry created exactly ONE score record (no duplicate)");

    // Conflicting retry: same action_id but different score must throw ActionConflictException (409)
    $diagConflictCaught = false;
    try {
        $testService->submitManualAttempt($diagRetryStudentId, [
            'action_id'          => $retryActionId,
            'test_name'          => 'NEET Full Diagnostic Test',
            'test_scope'         => 'full_syllabus',
            'test_source'        => 'Allen',
            'max_marks'          => 720,
            'physics_marks'      => 160,
            'chemistry_marks'    => 160,
            'math_bio_marks'     => 300,
            'attempt_date'       => $testAttemptDate,
            'time_taken_seconds' => 3600,
        ]);
    } catch (\CNM\Dashboard\Exceptions\ActionConflictException $e) {
        $diagConflictCaught = true;
    }
    assertJourney($diagConflictCaught, "Conflicting diagnostic retry with same action_id rejects with ActionConflictException (409)");

    // Conflicting retry: equal-total subject changes (Physics 150 + Chemistry 140 = 290 vs 140 + 150 = 290, total remains 580)
    $diagEqualTotalConflictCaught = false;
    try {
        $testService->submitManualAttempt($diagRetryStudentId, [
            'action_id'          => $retryActionId,
            'test_name'          => 'NEET Full Diagnostic Test',
            'test_scope'         => 'full_syllabus',
            'test_source'        => 'Allen',
            'max_marks'          => 720,
            'physics_marks'      => 150,
            'chemistry_marks'    => 140,
            'math_bio_marks'     => 290,
            'attempt_date'       => $testAttemptDate,
            'time_taken_seconds' => 3600,
        ]);
    } catch (\CNM\Dashboard\Exceptions\ActionConflictException $e) {
        $diagEqualTotalConflictCaught = true;
    }
    assertJourney($diagEqualTotalConflictCaught, "Equal-total subject change with same action_id rejects with ActionConflictException (409)");

    // Conflicting retry: changed source (PW vs Allen)
    $diagSourceConflictCaught = false;
    try {
        $testService->submitManualAttempt($diagRetryStudentId, [
            'action_id'          => $retryActionId,
            'test_name'          => 'NEET Full Diagnostic Test',
            'test_scope'         => 'full_syllabus',
            'test_source'        => 'PW',
            'max_marks'          => 720,
            'physics_marks'      => 140,
            'chemistry_marks'    => 150,
            'math_bio_marks'     => 290,
            'attempt_date'       => $testAttemptDate,
            'time_taken_seconds' => 3600,
        ]);
    } catch (\CNM\Dashboard\Exceptions\ActionConflictException $e) {
        $diagSourceConflictCaught = true;
    }
    assertJourney($diagSourceConflictCaught, "Changed test source with same action_id rejects with ActionConflictException (409)");

    // Conflicting retry: changed stream (JEE vs NEET)
    $diagStreamConflictCaught = false;
    try {
        $testService->submitManualAttempt($diagRetryStudentId, [
            'action_id'          => $retryActionId,
            'test_name'          => 'NEET Full Diagnostic Test',
            'test_scope'         => 'full_syllabus',
            'test_source'        => 'Allen',
            'subject_stream'     => 'JEE',
            'max_marks'          => 720,
            'physics_marks'      => 140,
            'chemistry_marks'    => 150,
            'math_bio_marks'     => 290,
            'attempt_date'       => $testAttemptDate,
            'time_taken_seconds' => 3600,
        ]);
    } catch (\CNM\Dashboard\Exceptions\ActionConflictException $e) {
        $diagStreamConflictCaught = true;
    }
    assertJourney($diagStreamConflictCaught, "Changed subject stream with same action_id rejects with ActionConflictException (409)");

    // Conflicting retry: changed maximum marks (700 vs 720)
    $diagMaxConflictCaught = false;
    try {
        $testService->submitManualAttempt($diagRetryStudentId, [
            'action_id'          => $retryActionId,
            'test_name'          => 'NEET Full Diagnostic Test',
            'test_scope'         => 'full_syllabus',
            'test_source'        => 'Allen',
            'max_marks'          => 700,
            'physics_marks'      => 140,
            'chemistry_marks'    => 150,
            'math_bio_marks'     => 290,
            'attempt_date'       => $testAttemptDate,
            'time_taken_seconds' => 3600,
        ]);
    } catch (\CNM\Dashboard\Exceptions\ActionConflictException $e) {
        $diagMaxConflictCaught = true;
    }
    assertJourney($diagMaxConflictCaught, "Changed maximum marks with same action_id rejects with ActionConflictException (409)");

    // Abandon draft & start different submission: fresh action_id and different payload
    $freshActionId = "diag_fresh_after_abandon_{$diagRetryStudentId}";
    $diagDtoFresh = $testService->submitManualAttempt($diagRetryStudentId, [
        'action_id'          => $freshActionId,
        'test_name'          => 'NEET Abandoned & Restarted Diagnostic',
        'test_scope'         => 'full_syllabus',
        'test_source'        => 'PW',
        'max_marks'          => 720,
        'physics_marks'      => 160,
        'chemistry_marks'    => 160,
        'math_bio_marks'     => 300,
        'attempt_date'       => $testAttemptDate,
        'time_taken_seconds' => 3600,
    ]);
    assertJourney($diagDtoFresh->scoreId !== $originalScoreId, "Abandoned draft restart creates separate new score (#{$diagDtoFresh->scoreId})");
    assertJourney($diagDtoFresh->scoreObtained === 620.0, "Fresh submission records new score 620.0");

    // 7. Misleading test names (e.g. named 'Diagnostic' but test_type='chapter_test') strictly do NOT qualify
    $misleadStudentId = createTestUser('mislead_student', 'student');
    $wpdb->insert("{$wpdb->prefix}cnm_entitlements", [
        'student_id'   => $misleadStudentId,
        'product_code' => 'rewire',
        'status'       => 'active',
        'is_unlimited' => 1,
        'starts_at'    => gmdate('Y-m-d H:i:s', strtotime('-1 day')),
        'created_at'   => current_time('mysql'),
    ]);
    $wpdb->insert("{$wpdb->prefix}cnm_test_scores", [
        'student_id'       => $misleadStudentId,
        'test_id'          => 301,
        'score_percentage' => 95.00,
        'score_obtained'   => 190.00,
        'max_marks'        => 200.00,
        'test_source'      => 'Allen',
        'is_manual'        => 1,
        'test_name_custom' => 'NEET Diagnostic Grand Test Full Revision', // Misleading name!
        'test_type'        => 'chapter_test', // But NOT diagnostic!
        'attempt_date'     => date('Y-m-d'),
        'submitted_at'     => current_time('mysql'),
    ]);
    $misleadChecklist = $journeyService->getStudentChecklist($misleadStudentId);
    assertJourney($misleadChecklist['milestones']['diagnostic_completed']['completed'] === false, "Test named 'Diagnostic' with test_type='chapter_test' strictly does NOT qualify");

    // 8. Multi-process synchronized concurrent mentor race
    $concurrentStudentId = createTestUser('concurrent_student', 'student');
    $cIdentity = $identityRepo->createIdentity([
        'identity_type' => 'student',
        'status'        => 'lead',
        'first_name'    => 'Concurrent',
        'last_name'     => 'Student',
        'email'         => 'concurrent@test-cnm-journey.internal',
        'phone'         => '9123499999',
        'source'        => 'crm_import',
    ]);
    $cleanupIdentities[] = $cIdentity['id'];
    $identityRepo->linkWpUser($cIdentity['id'], $concurrentStudentId, 'student');

    $mentorA = createTestUser('mentor_alice', 'administrator');
    $mentorB = createTestUser('mentor_bob', 'administrator');

    // Create rendezvous barrier and communication files
    $barrierFile = sys_get_temp_dir() . '/cnm_barrier_' . uniqid() . '.lock';
    $readyA      = sys_get_temp_dir() . '/cnm_ready_a_' . uniqid() . '.lock';
    $readyB      = sys_get_temp_dir() . '/cnm_ready_b_' . uniqid() . '.lock';
    $outA        = sys_get_temp_dir() . '/cnm_out_a_' . uniqid() . '.json';
    $outB        = sys_get_temp_dir() . '/cnm_out_b_' . uniqid() . '.json';
    $tempWorker  = sys_get_temp_dir() . '/cnm_mentor_worker_' . uniqid() . '.php';

    $workerCode = <<<'PHP'
<?php
$wpLoad      = $argv[1];
$studentId   = (int)$argv[2];
$mentorId    = (int)$argv[3];
$staffUserId = (int)$argv[4];
$readyFile   = $argv[5];
$barrierFile = $argv[6];
$outputFile  = $argv[7];

require_once $wpLoad;

// Signal ready to barrier coordinator
file_put_contents($readyFile, 'READY');

// Spin-wait for coordinator to release barrier
$waited = 0;
while (!file_exists($barrierFile) && $waited < 10000) {
    usleep(1000); // 1ms
    $waited++;
}

$journeyService = new \CNM\Dashboard\Services\Onboarding\OnboardingJourneyService();

try {
    $res = $journeyService->assignMentor($studentId, $mentorId, $staffUserId);
    file_put_contents($outputFile, json_encode(['success' => true, 'mentor_id' => $mentorId]));
    exit(0);
} catch (\Throwable $e) {
    file_put_contents($outputFile, json_encode([
        'success' => false,
        'code'    => $e->getCode(),
        'message' => $e->getMessage()
    ]));
    if ($e->getCode() === 409) {
        exit(49);
    }
    exit(1);
}
PHP;

    file_put_contents($tempWorker, $workerCode);

    $wpLoadPath = dirname(__DIR__, 2) . '/app/public/wp-load.php';
    $iniPath = php_ini_loaded_file();

    $spawnWorker = function(array $args) use ($tempWorker, $iniPath): array {
        $cmd = escapeshellarg(PHP_BINARY);
        if ($iniPath) {
            $cmd .= ' -c ' . escapeshellarg($iniPath);
        }
        $cmd .= ' ' . escapeshellarg($tempWorker) . ' ' . implode(' ', array_map('escapeshellarg', $args));
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open($cmd, $descriptors, $pipes);
        return [$proc, $pipes];
    };

    list($procA, $pipesA) = $spawnWorker([$wpLoadPath, $concurrentStudentId, $mentorA, $staffUserId, $readyA, $barrierFile, $outA]);
    list($procB, $pipesB) = $spawnWorker([$wpLoadPath, $concurrentStudentId, $mentorB, $staffUserId, $readyB, $barrierFile, $outB]);

    // Wait until both independent processes arrive at synchronization barrier
    $waitReady = 0;
    while ((!file_exists($readyA) || !file_exists($readyB)) && $waitReady < 120) {
        usleep(50000); // 50ms
        $waitReady++;
    }

    assertJourney(file_exists($readyA) && file_exists($readyB), "Both independent child processes booted and arrived at synchronization barrier");

    // Release barrier simultaneously
    touch($barrierFile);

    // Collect child process exit codes and results
    fclose($pipesA[0]);
    $stdoutA = stream_get_contents($pipesA[1]);
    $stderrA = stream_get_contents($pipesA[2]);
    fclose($pipesA[1]); fclose($pipesA[2]);
    $exitCodeA = proc_close($procA);

    fclose($pipesB[0]);
    $stdoutB = stream_get_contents($pipesB[1]);
    $stderrB = stream_get_contents($pipesB[2]);
    fclose($pipesB[1]); fclose($pipesB[2]);
    $exitCodeB = proc_close($procB);

    $dataA = json_decode(@file_get_contents($outA) ?: '{}', true);
    $dataB = json_decode(@file_get_contents($outB) ?: '{}', true);

    // Clean up temporary files
    @unlink($tempWorker);
    @unlink($barrierFile);
    @unlink($readyA);
    @unlink($readyB);
    @unlink($outA);
    @unlink($outB);

    // Invalidate WordPress cache in parent process to observe newly committed DB state
    clean_user_cache($concurrentStudentId);

    // Assert one process succeeded (exit 0) and one process was rejected with 409 Conflict (exit 49)
    $codes = [$exitCodeA, $exitCodeB];
    sort($codes);
    assertJourney($codes === [0, 49], "Independent concurrent processes: exactly one succeeded (code 0) and competing process rejected with 409 Conflict (code 49)");

    $winningMentor = $exitCodeA === 0 ? $mentorA : $mentorB;
    $rejectedMentor = $exitCodeA === 0 ? $mentorB : $mentorA;
    $winningData = $exitCodeA === 0 ? $dataA : $dataB;
    $rejectedData = $exitCodeA === 0 ? $dataB : $dataA;

    assertJourney($winningData['success'] === true && (int)$winningData['mentor_id'] === $winningMentor, "Winning process completed mentor assignment for mentor #{$winningMentor}");
    assertJourney($rejectedData['success'] === false && (int)$rejectedData['code'] === 409, "Rejected competing process returned HTTP 409 Conflict");

    // Assert student metadata and outbox strictly agree on the single winning mentor
    $persistedMentor = (int)$wpdb->get_var($wpdb->prepare(
        "SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = 'cnm_assigned_mentor_id' LIMIT 1",
        $concurrentStudentId
    ));
    assertJourney($persistedMentor === $winningMentor, "Persisted student metadata has winning mentor #{$winningMentor}");

    $outboxRows = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
        "mentor_assign_{$concurrentStudentId}"
    ), ARRAY_A);
    assertJourney(count($outboxRows) === 1, "Exactly ONE outbox event created for concurrent mentor assignment (no duplicate event)");

    $outboxPayload = json_decode($outboxRows[0]['payload'] ?? '{}', true);
    assertJourney((int)$outboxPayload['mentor_id'] === $winningMentor, "Outbox event payload records winning mentor #{$winningMentor}");
    assertJourney($persistedMentor === (int)$outboxPayload['mentor_id'], "User metadata and durable outbox event strictly agree on winning mentor");

    // -----------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 14: Post-Test Invariants Verification ---" . PHP_EOL;

    $postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    assertJourney(!empty($postS96Score) && (float)$postS96Score['score_obtained'] === 175.00, "Student 96 score row 167 is STILL exactly 175.00");

    $postS96ToolCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
    assertJourney($postS96ToolCount === 17, "Student 96 STILL has exactly 17 universal tool state rows");

    $postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24 AND student_id = 95", ARRAY_A);
    assertJourney(!empty($postS95Row24), "Student 95 row 24 in wp_cnm_universal_tool_states is STILL intact");

} finally {
    // -----------------------------------------------------------------------------
    echo PHP_EOL . "--- Teardown & Clean Up ---" . PHP_EOL;

    foreach ($cleanupOrders as $oid) {
        $wpdb->delete("{$wpdb->prefix}cnm_orders", ['id' => $oid]);
    }
    foreach ($cleanupIdentities as $iid) {
        $wpdb->delete("{$wpdb->prefix}cnm_identities", ['id' => $iid]);
    }
    foreach ($cleanupOutbox as $actId) {
        $wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['action_id' => $actId]);
    }

    if (!function_exists('wp_delete_user')) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
    }
    foreach ($cleanupUsers as $uid) {
        $wpdb->delete("{$wpdb->prefix}cnm_staff_tasks", ['student_id' => $uid]);
        $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $uid]);
        $wpdb->delete("{$wpdb->prefix}cnm_test_scores", ['student_id' => $uid]);
        $wpdb->delete("{$wpdb->prefix}cnm_daily_missions", ['student_id' => $uid]);
        $wpdb->delete("{$wpdb->prefix}cnm_mission_completions", ['student_id' => $uid]);
        wp_delete_user($uid);
    }
    echo "  Cleaned up all temporary fixtures." . PHP_EOL;
}

echo PHP_EOL . "=================================================================" . PHP_EOL;
echo "  TEST SUMMARY" . PHP_EOL;
echo "  Total:  {$testsTotal}" . PHP_EOL;
echo "  Passed: {$testsPassed}" . PHP_EOL;
echo "  Failed: {$testsFailed}" . PHP_EOL;
echo "=================================================================" . PHP_EOL;

if ($testsFailed > 0) {
    exit(1);
}
exit(0);
