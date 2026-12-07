<?php
declare(strict_types=1);

/**
 * CNM OPERATIONAL JOURNEY BROWSER RUNNER
 *
 * Automates real browser controls in headless Chrome:
 * 1. Admin logs in and opens /admin/identities.
 * 2. Opens student profile modal, verifying the 6-milestone onboarding checklist.
 * 3. Inspects honest readiness reporting (0.00% / Collecting Data).
 * 4. Executes safe mentor assignment via staff UI controls.
 * 5. Verifies modal updates live to Completed.
 * 6. Tests student portal access (/dashboard) with active program entitlement.
 * 7. Tests security / unauthorized access rejection when student tries to visit /admin/identities.
 * 8. Verifies database state and preserves all academic invariants.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\Database\CommerceOrderRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Commerce\AdmissionService;
use CNM\Dashboard\App\Database\IdentityRepository;
use CNM\Dashboard\Services\Onboarding\OnboardingJourneyService;
use CNM\Dashboard\Modules\TestManagement\Database\TestRepository;

global $wpdb;

$assertions = 0;
$passes = 0;

function assertRunner(bool $condition, string $description, int &$assertions, int &$passes): void {
    $assertions++;
    if ($condition) {
        $passes++;
        echo "  [PASS] {$description}\n";
    } else {
        echo "  [FAIL] {$description}\n";
    }
}

echo "\n====================================================================\n";
echo "  CNM LMS: ONBOARDING & OPERATIONAL JOURNEY REAL BROWSER RUNNER       \n";
echo "====================================================================\n\n";

// -------------------------------------------------------------
echo "--- Section 1: Pre-Test Invariant Verification ---\n";

$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertRunner($s96Score !== null && (float)$s96Score['score_obtained'] === 175.00, "Student 96 score row 167 exists and is 175.00", $assertions, $passes);

$s96ToolStates = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
    96
));
assertRunner($s96ToolStates === 17, "Student 96 has exactly 17 tool states", $assertions, $passes);

$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertRunner($s95Row24 !== null && (int)$s95Row24['student_id'] === 95, "Student 95 invariant row 24 intact", $assertions, $passes);

// -------------------------------------------------------------
echo "\n--- Section 2: Clean Disposable Fixture Setup ---\n";

$cleanupUsers = [];
$cleanupOrders = [];
$cleanupIdentities = [];
$cleanupOutbox = [];

try {
    function createFixtureUser(string $login, string $role = 'student', array $meta = []): int {
        global $cleanupUsers;
        $email = "{$login}_" . time() . "@test-browser-journey.internal";
        $userId = wp_insert_user([
            'user_login'   => $login . '_' . time() . '_' . mt_rand(100, 999),
            'user_email'   => $email,
            'user_pass'    => 'Password123!',
            'role'         => $role,
            'display_name' => ucwords(str_replace('_', ' ', $login)),
        ]);
        if (is_wp_error($userId)) {
            throw new RuntimeException("Failed to create fixture user: " . $userId->get_error_message());
        }
        $uObj = get_userdata($userId);
        if ($role === 'student' && $uObj) {
            $uObj->add_cap('cnm_view_student_dashboard');
        }
        foreach ($meta as $k => $v) {
            update_user_meta($userId, $k, $v);
        }
        $cleanupUsers[] = $userId;
        return $userId;
    }

    $staffAdminId = createFixtureUser('staff_admin_brw', 'administrator');
    $adminUser = get_userdata($staffAdminId);
    $adminUser->add_cap(\CNM\Dashboard\App\Controllers\IdentityController::CRM_CAPABILITY);

    $mentorUserId = createFixtureUser('mentor_deepak_brw', 'administrator');
    $unauthorizedMentorId = createFixtureUser('unauth_student_brw', 'student');
    $studentUserId = createFixtureUser('student_arjun_nair', 'student');
    $studentMobile = '98' . mt_rand(10000000, 99999999);

    // Link student to CNM Identity
    $identityRepo = new IdentityRepository($wpdb);
    $studentIdentity = $identityRepo->createIdentity([
        'identity_type' => 'student',
        'status'        => 'lead',
        'first_name'    => 'Arjun',
        'last_name'     => 'Nair',
        'display_name'  => 'Arjun Nair',
        'email'         => 'arjun.nair@test-browser-journey.internal',
        'phone'         => $studentMobile,
        'source'        => 'crm_import',
    ]);
    $cleanupIdentities[] = $studentIdentity['id'];
    $identityRepo->linkWpUser($studentIdentity['id'], $studentUserId, 'student');

    // 1. Grant Entitlement via verified admission (REWIRE)
    $orderRepo = new CommerceOrderRepository();
    $entRepo = new EntitlementRepository();
    $admissionService = new AdmissionService($orderRepo, $entRepo);

    $createdOrder = $orderRepo->createOrder(
        $studentUserId,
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

    $admissionService->processVerifiedAdmission($orderId, 'pay_brw_' . time());

    // 2. Existing student purchases another program (RISE) - testing multiple program access
    $secondOrder = $orderRepo->createOrder(
        $studentUserId,
        'OFFER_RISE',
        'rise',
        2499900,
        'INR',
        'razorpay'
    );
    $secondOrderId = (int)$secondOrder['id'];
    $cleanupOrders[] = $secondOrderId;
    $cleanupOutbox[] = 'adm_' . $secondOrder['order_number'];

    $admissionService->processVerifiedAdmission($secondOrderId, 'pay_rise_' . time());

    // 3. Record First Login (access_granted and first_login are the only prepopulated milestones)
    $now = current_time('mysql');
    update_user_meta($studentUserId, 'cnm_first_login_at', $now);
    update_user_meta($studentUserId, 'cnm_last_login', $now);

    // 4. Initialize staff action queue tasks (generates onboarding_followup & diagnostic_review)
    $journeyService = new OnboardingJourneyService($wpdb);
    $journeyService->syncStaffTasks($studentUserId);

    // Refresh identity to fetch generated Unified ID
    $studentIdentity = $identityRepo->getIdentityById($studentIdentity['id']);
    assertRunner(!empty($studentIdentity['unified_id']), "Student identity seeded with Unified ID ({$studentIdentity['unified_id']})", $assertions, $passes);

    // Explicit report of fixture-prepopulated setup vs actions actually exercised
    echo "\n====================================================================\n";
    echo "  FIXTURE SETUP vs. ACTIONS EXERCISED REPORT                          \n";
    echo "====================================================================\n";
    echo "  [FIXTURE PREPOPULATED]:\n";
    echo "    - Student User #{$studentUserId} with linked CNM Identity (Unified ID: {$studentIdentity['unified_id']})\n";
    echo "    - Verified admission order #{$orderNumber} granting active 'rewire' entitlement (Milestone 1: Access Granted)\n";
    echo "    - Initial student login timestamp at {$now} (Milestone 2: First Login)\n";
    echo "    - Staff action queue initialized with pending prerequisite tasks (onboarding_followup, diagnostic_review)\n";
    echo "  [EXERCISED IN REAL BROWSER CONTROLS]:\n";
    echo "    - Phase 1: Student inspects interrupted dashboard (Milestones 1-2 done, 3-6 pending, honest 0.00% readiness)\n";
    echo "    - Phase 2: Student fills and submits 5-step onboarding wizard web form (Milestone 3: Onboarding Submitted)\n";
    echo "    - Phase 3: Student logs diagnostic assessment result via actual controls (Milestone 4: Diagnostic Result Logged)\n";
    echo "    - Phase 4: Admin searches by Unified ID, attempts unauthorized student mentor (rejected with 422),\n";
    echo "               assigns eligible mentor #{$mentorUserId} (Milestone 5), and assigns staff queue task owner #{$staffAdminId}\n";
    echo "    - Phase 5: Student completes daily mission #1 (Milestone 6: First Mission Completed -> 6/6 100% Full Journey)\n";
    echo "    - Phase 6: Student attempts unauthorized admin access to /admin/identities (blocked with 403 / Access Denied)\n";
    echo "====================================================================\n\n";

    // -------------------------------------------------------------
    echo "\n--- Section 3: Generate Auth Cookies ---\n";

    $adminCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($staffAdminId, time() + 3600, 'logged_in');
    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentUserId, time() + 3600, 'logged_in');

    assertRunner(!empty($adminCookie), "Admin auth cookie generated for user #{$staffAdminId}", $assertions, $passes);
    assertRunner(!empty($studentCookie), "Student auth cookie generated for user #{$studentUserId}", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 4: Executing Real Browser Journey in Headless Chrome ---\n";

    $evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\browser_evidence';
    $jsScript = __DIR__ . '/OnboardingJourneyBrowserTest.js';

    $cmd = 'node "' . $jsScript . '"'
        . ' --admin-cookie "' . $adminCookie . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --evidence-dir "' . $evidenceDir . '"'
        . ' --port 9240'
        . ' --student-unified-id "' . $studentIdentity['unified_id'] . '"'
        . ' --mentor-id "' . $mentorUserId . '"'
        . ' --unauthorized-mentor-id "' . $unauthorizedMentorId . '"'
        . ' --staff-user-id "' . $staffAdminId . '"'
        . ' --student-wp-id "' . $studentUserId . '"'
        . ' --student-mobile "' . $studentMobile . '"';

    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($cmd, $descriptors, $pipes);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[0]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    echo $stdout . "\n";
    if (!empty($stderr)) {
        echo "STDERR:\n" . $stderr . "\n";
    }

    assertRunner($exitCode === 0, "Browser journey test script exited cleanly with code 0", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 5: Post-Test State & Invariant Verification ---\n";

    // 1. Verify Onboarding Form Submission Persisted
    $onboardCompleted = get_user_meta($studentUserId, 'cnm_onboarding_completed', true);
    $targetExam = get_user_meta($studentUserId, 'cnm_target_exam', true);
    $savedMobile = get_user_meta($studentUserId, 'cnm_mobile_number', true);
    assertRunner((int)$onboardCompleted === 1, "Student meta shows cnm_onboarding_completed = 1", $assertions, $passes);
    assertRunner($targetExam === 'NEET', "Student target exam correctly saved as 'NEET' from form wizard", $assertions, $passes);
    assertRunner($savedMobile === $studentMobile, "Student mobile saved correctly from form wizard ({$studentMobile})", $assertions, $passes);

    // 2. Verify Logged Diagnostic Result Saved with Authoritative Provenance
    $diagScoreRows = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d AND LOWER(test_type) = 'diagnostic'",
        $studentUserId
    ), ARRAY_A);
    assertRunner(!empty($diagScoreRows), "Logged diagnostic result found in cnm_test_scores", $assertions, $passes);
    assertRunner(count($diagScoreRows) === 1, "Exactly ONE diagnostic score record created after dropped response and retry", $assertions, $passes);

    $diagScore = $diagScoreRows[0];
    assertRunner((int)$diagScore['is_manual'] === 1 && !empty($diagScore['test_source']), "Logged diagnostic result preserves manual/external provenance (no native server marking claimed)", $assertions, $passes);
    assertRunner((float)$diagScore['score_obtained'] === 580.00, "Diagnostic score obtained matches original submitted payload (580.00)", $assertions, $passes);
    assertRunner((float)$diagScore['max_marks'] === 720.00, "Diagnostic max marks matches original submitted payload (720.00)", $assertions, $passes);
    assertRunner($diagScore['test_source'] === 'Allen', "Diagnostic source matches original submitted payload ('Allen')", $assertions, $passes);

    // 3. Verify Mentor Assignment & Permissions
    $assignedMentorId = (int) get_user_meta($studentUserId, 'cnm_assigned_mentor_id', true);
    assertRunner($assignedMentorId === $mentorUserId, "Student user meta has eligible mentor assigned (#{$mentorUserId})", $assertions, $passes);

    // 4. Verify Staff Tasks Transitions & Attribution
    $taskRepo = new \CNM\Dashboard\Database\StaffTaskRepository();
    $mentorTask = $taskRepo->findByStudentAndType($studentUserId, 'mentor_assignment');
    assertRunner(!empty($mentorTask) && $mentorTask['status'] === 'completed', "Staff task mentor_assignment transitioned to completed", $assertions, $passes);

    $followupTask = $taskRepo->findByStudentAndType($studentUserId, 'onboarding_followup');
    assertRunner(!empty($followupTask) && $followupTask['status'] === 'completed', "Staff task onboarding_followup auto-completed on form submission", $assertions, $passes);
    assertRunner(empty($followupTask['completed_by']), "Staff task onboarding_followup completed with explicit system attribution (completed_by = null)", $assertions, $passes);

    // Check task owner assignment from Phase 4
    $ownedTask = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_staff_tasks WHERE student_id = %d AND owner_id = %d",
        $studentUserId,
        $staffAdminId
    ), ARRAY_A);
    assertRunner(!empty($ownedTask), "Staff queue task owner assignment persisted (#{$staffAdminId})", $assertions, $passes);

    // 5. Verify Daily Mission Completion
    $missionCompletion = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_mission_completions WHERE student_id = %d",
        $studentUserId
    ), ARRAY_A);
    assertRunner(!empty($missionCompletion), "Daily mission completion recorded in cnm_mission_completions", $assertions, $passes);

    // 6. Verify Complete 6/6 Checklist Status
    $finalChecklist = $journeyService->getStudentChecklist($studentUserId);
    assertRunner($finalChecklist['completed_count'] === 6, "Student checklist reflects 6 / 6 milestones completed", $assertions, $passes);
    assertRunner($finalChecklist['is_fully_activated'] === true, "Student checklist shows is_fully_activated = true (100%)", $assertions, $passes);

    // 7. Verify Outbox Events
    $outboxTypes = $wpdb->get_col($wpdb->prepare(
        "SELECT event_type FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d",
        $studentUserId
    ));
    assertRunner(in_array('onboarding_completed', $outboxTypes, true), "Transactional outbox event 'onboarding_completed' was persisted", $assertions, $passes);
    assertRunner(in_array('mentor_assigned', $outboxTypes, true), "Transactional outbox event 'mentor_assigned' was persisted", $assertions, $passes);

    // 8. Final Invariant Checks
    $postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    assertRunner((float)$postS96Score['score_obtained'] === 175.00, "FINAL: Student 96 score row 167 remains exactly 175.00", $assertions, $passes);

    $postS96ToolStates = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
        96
    ));
    assertRunner($postS96ToolStates === 17, "FINAL: Student 96 tool states count remains exactly 17", $assertions, $passes);

    $postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
    assertRunner($postS95Row24 !== null && (int)$postS95Row24['student_id'] === 95, "FINAL: Student 95 invariant row 24 intact", $assertions, $passes);

} finally {
    // Clean up temporary fixtures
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
    echo "\n  Cleaned up all temporary fixtures.\n";
}

echo "\n====================================================================\n";
echo "  BROWSER RUNNER SUMMARY: {$passes} / {$assertions} ASSERTIONS PASSED\n";
echo "====================================================================\n";

exit($passes === $assertions ? 0 : 1);
