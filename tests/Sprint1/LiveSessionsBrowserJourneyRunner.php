<?php
declare(strict_types=1);

/**
 * CNM LIVE SESSIONS & WEBINARS: REAL BROWSER JOURNEY RUNNER
 *
 * Automates real browser controls in headless Chrome:
 * 1. Admin schedules Live Session with external Google Meet link, capacity 2, program rewire.
 * 2. Unentitled student accesses /dashboard/live-sessions: blocked from registration (403 Forbidden).
 * 3. Entitled student views upcoming session with local timezone detection and spots badge.
 * 4. Entitled student registers via actual UI controls; card updates live.
 * 5. Competing student registers, filling capacity (2 / 2); overflow attempts blocked.
 * 6. Entitled student accesses active joining link within 15-minute window; attendance is NOT inferred.
 * 7. Admin opens staff roster and marks verified attendance (attended = 1, duration = 45 min, notes).
 * 8. Admin publishes recording URL and learning resources.
 * 9. Entitled student accesses protected recording and resources modal.
 * 10. Admin reschedules/cancels session; cancellation notifications staged and reminders suppressed.
 * 11. Preserves all academic invariants, Student 96 score row 167, and Student 95 row 24.
 */

if (!defined('DISABLE_WP_CRON')) {
    define('DISABLE_WP_CRON', true);
}
define('WP_USE_THEMES', false);
$wpLoad = file_exists(dirname(__DIR__, 2) . '/app/public/wp-load.php')
    ? dirname(__DIR__, 2) . '/app/public/wp-load.php'
    : 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once $wpLoad;

use CNM\Dashboard\Database\CommerceOrderRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Commerce\AdmissionService;
use CNM\Dashboard\Database\LiveSessionRepository;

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
echo "  CNM LMS: LIVE SESSIONS & WEBINARS REAL BROWSER JOURNEY RUNNER      \n";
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
$cleanupOutbox = [];
$cleanupSessions = [];

try {
    function createFixtureUser(string $login, string $role = 'student', array $meta = []): int {
        global $cleanupUsers;
        $email = "{$login}_" . time() . "_" . mt_rand(100, 999) . "@test-live-journey.internal";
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

    $staffAdminId = createFixtureUser('staff_live_admin', 'administrator');
    $tutorId = createFixtureUser('tutor_dr_sharma', 'administrator');

    $entitledStudentId = createFixtureUser('student_entitled_live', 'student', [
        'cnm_batch_id' => 'batch_rewire_2026',
        'cnm_mobile_number' => '98' . mt_rand(10000000, 99999999),
        'cnm_onboarding_completed' => 1
    ]);

    $competingStudentId = createFixtureUser('student_competing_live', 'student', [
        'cnm_batch_id' => 'batch_rewire_2026',
        'cnm_mobile_number' => '97' . mt_rand(10000000, 99999999),
        'cnm_onboarding_completed' => 1
    ]);

    $unentitledStudentId = createFixtureUser('student_unentitled_live', 'student', [
        'cnm_onboarding_completed' => 1
    ]);

    // Grant REWIRE Entitlement via Admission Service for Entitled & Competing students
    $orderRepo = new CommerceOrderRepository();
    $entRepo = new EntitlementRepository();
    $admissionService = new AdmissionService($orderRepo, $entRepo);

    // Entitled student admission
    $order1 = $orderRepo->createOrder($entitledStudentId, 'OFFER_REWIRE', 'rewire', 1499900, 'INR', 'razorpay');
    $cleanupOrders[] = (int)$order1['id'];
    $cleanupOutbox[] = 'adm_' . $order1['order_number'];
    $admissionService->processVerifiedAdmission((int)$order1['id'], 'pay_ent_' . time());

    // Competing student admission
    $order2 = $orderRepo->createOrder($competingStudentId, 'OFFER_REWIRE', 'rewire', 1499900, 'INR', 'razorpay');
    $cleanupOrders[] = (int)$order2['id'];
    $cleanupOutbox[] = 'adm_' . $order2['order_number'];
    $admissionService->processVerifiedAdmission((int)$order2['id'], 'pay_comp_' . time());

    assertRunner($entRepo->hasAccess($entitledStudentId, 'rewire'), "Entitled student #{$entitledStudentId} has active REWIRE entitlement", $assertions, $passes);
    assertRunner($entRepo->hasAccess($competingStudentId, 'rewire'), "Competing student #{$competingStudentId} has active REWIRE entitlement", $assertions, $passes);
    assertRunner(!$entRepo->hasAccess($unentitledStudentId, 'rewire'), "Unentitled student #{$unentitledStudentId} has NO REWIRE entitlement", $assertions, $passes);

    // Explicit report of fixture-prepopulated setup vs actions actually exercised
    echo "\n====================================================================\n";
    echo "  FIXTURE SETUP vs. ACTIONS EXERCISED REPORT                          \n";
    echo "====================================================================\n";
    echo "  [FIXTURE PREPOPULATED]:\n";
    echo "    - Staff Admin User #{$staffAdminId} and Tutor User #{$tutorId}\n";
    echo "    - Entitled Student #{$entitledStudentId} with verified admission order #{$order1['order_number']} (REWIRE, cohort: batch_rewire_2026)\n";
    echo "    - Competing Student #{$competingStudentId} with verified admission order #{$order2['order_number']} (REWIRE, cohort: batch_rewire_2026)\n";
    echo "    - Unentitled Student #{$unentitledStudentId} with no REWIRE entitlement\n";
    echo "  [EXERCISED IN REAL BROWSER CONTROLS]:\n";
    echo "    - Phase 1: Admin schedules live session via web console (Google Meet, capacity 2, program rewire)\n";
    echo "    - Phase 2: Unentitled student accesses /dashboard/live-sessions: register button withheld, REST 403 Forbidden\n";
    echo "    - Phase 3: Entitled student inspects upcoming session, local timezone detection, spots badge ('2 spots left')\n";
    echo "    - Phase 4: Entitled student registers via actual UI button; card updates live to 'Registered'\n";
    echo "    - Phase 5: Competing student registers, filling capacity (2 / 2); overflow registrations blocked with 409 Conflict\n";
    echo "    - Phase 6: Active joining link access during session window; attendance strictly NOT inferred\n";
    echo "    - Phase 7: Admin marks verified attendance in staff roster (attended = 1, duration = 45 min, notes)\n";
    echo "    - Phase 8: Admin publishes recording URL and learning resources\n";
    echo "    - Phase 9: Entitled student accesses protected recording and resources modal\n";
    echo "    - Phase 10: Admin cancels live session; cancellation notifications staged and reminders suppressed\n";
    echo "====================================================================\n\n";

    // -------------------------------------------------------------
    echo "--- Section 3: Generate Auth Cookies ---\n";

    $adminCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($staffAdminId, time() + 3600, 'logged_in');
    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($entitledStudentId, time() + 3600, 'logged_in');
    $competingCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($competingStudentId, time() + 3600, 'logged_in');
    $unentitledCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($unentitledStudentId, time() + 3600, 'logged_in');

    assertRunner(!empty($adminCookie), "Admin auth cookie generated for user #{$staffAdminId}", $assertions, $passes);
    assertRunner(!empty($studentCookie), "Entitled student auth cookie generated for user #{$entitledStudentId}", $assertions, $passes);
    assertRunner(!empty($competingCookie), "Competing student auth cookie generated for user #{$competingStudentId}", $assertions, $passes);
    assertRunner(!empty($unentitledCookie), "Unentitled student auth cookie generated for user #{$unentitledStudentId}", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 4: Executing Real Browser Journey in Headless Chrome ---\n";

    $evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\browser_evidence';
    $jsScript = __DIR__ . '/LiveSessionsBrowserJourneyTest.js';

    $cmd = 'node "' . $jsScript . '"'
        . ' --admin-cookie "' . $adminCookie . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --unentitled-cookie "' . $unentitledCookie . '"'
        . ' --competing-cookie "' . $competingCookie . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --evidence-dir "' . $evidenceDir . '"'
        . ' --port 9250'
        . ' --tutor-id "' . $tutorId . '"'
        . ' --entitled-student-id "' . $entitledStudentId . '"'
        . ' --competing-student-id "' . $competingStudentId . '"'
        . ' --unentitled-student-id "' . $unentitledStudentId . '"';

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

    // 1. Verify Live Session in DB
    $createdSession = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_live_sessions WHERE program_slug = 'rewire' AND title = %s ORDER BY id DESC LIMIT 1",
        'NEET 2026 High-Yield Biology Autopsy'
    ), ARRAY_A);

    assertRunner(!empty($createdSession), "Live session found in wp_cnm_live_sessions", $assertions, $passes);
    $createdSessionId = (int)$createdSession['id'];
    $cleanupSessions[] = $createdSessionId;

    assertRunner($createdSession['status'] === 'cancelled', "Session final status transitioned to 'cancelled' via admin modal", $assertions, $passes);
    assertRunner(str_contains($createdSession['cancellation_reason'] ?? '', 'faculty conflict'), "Cancellation reason accurately recorded", $assertions, $passes);
    assertRunner((int)$createdSession['capacity'] === 2, "Session capacity recorded as 2", $assertions, $passes);
    assertRunner($createdSession['meeting_provider'] === 'google_meet', "Meeting provider recorded as google_meet", $assertions, $passes);

    // 2. Verify Provider Metadata documents unavailable capabilities
    $providerMeta = json_decode($createdSession['provider_metadata'] ?? '{}', true);
    assertRunner(isset($providerMeta['unavailable_capabilities']), "Provider metadata explicitly documents unavailable capabilities", $assertions, $passes);
    assertRunner(isset($providerMeta['unavailable_capabilities']['native_in_browser_audio_video']), "Native WebRTC explicitly documented as unavailable", $assertions, $passes);
    assertRunner(isset($providerMeta['unavailable_capabilities']['automated_cloud_recording_sync']), "Cloud recording sync explicitly documented as unavailable", $assertions, $passes);
    assertRunner(isset($providerMeta['unavailable_capabilities']['automated_attendance_webhooks']), "Attendance webhooks explicitly documented as unavailable", $assertions, $passes);
    assertRunner(($providerMeta['requires_manual_attendance'] ?? false) === true, "Explicit requirement for manual attendance verified", $assertions, $passes);

    // 3. Verify Registrations in DB
    $regs = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_live_session_registrations WHERE session_id = %d",
        $createdSessionId
    ), ARRAY_A);
    assertRunner(count($regs) === 2, "Exactly 2 students registered in wp_cnm_live_session_registrations (capacity full)", $assertions, $passes);

    $studentIds = array_column($regs, 'student_id');
    assertRunner(in_array((string)$entitledStudentId, $studentIds, true), "Entitled student #{$entitledStudentId} is registered", $assertions, $passes);
    assertRunner(in_array((string)$competingStudentId, $studentIds, true), "Competing student #{$competingStudentId} is registered", $assertions, $passes);

    // 4. Verify Attendance Recorded Separately
    $attendanceRows = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_live_session_attendance WHERE session_id = %d",
        $createdSessionId
    ), ARRAY_A);
    assertRunner(count($attendanceRows) === 1, "Exactly 1 verified attendance record in wp_cnm_live_session_attendance (separate from registration)", $assertions, $passes);

    $attRecord = $attendanceRows[0];
    assertRunner((int)$attRecord['student_id'] === $entitledStudentId, "Attendance record is for entitled student #{$entitledStudentId}", $assertions, $passes);
    assertRunner((int)$attRecord['attended'] === 1, "Attendance marked attended = 1", $assertions, $passes);
    assertRunner((int)$attRecord['duration_minutes'] === 45, "Attendance duration accurately recorded as 45 minutes", $assertions, $passes);
    assertRunner(str_contains($attRecord['notes'] ?? '', 'Active participant'), "Staff notes accurately persisted on attendance record", $assertions, $passes);
    assertRunner((int)$attRecord['marked_by'] === $staffAdminId, "Explicit staff attribution preserved on attendance record (#{$staffAdminId})", $assertions, $passes);

    // 5. Verify Competing student attendance NOT marked
    $competingAtt = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_live_session_attendance WHERE session_id = %d AND student_id = %d",
        $createdSessionId,
        $competingStudentId
    ));
    assertRunner(empty($competingAtt), "Competing student has NO attendance record (attendance never inferred from registration)", $assertions, $passes);

    // 6. Verify Outbox Events
    $outboxEvents = $wpdb->get_col($wpdb->prepare(
        "SELECT event_type FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d",
        $entitledStudentId
    ));
    assertRunner(in_array('live_session_registered', $outboxEvents, true), "Transactional outbox event 'live_session_registered' was persisted", $assertions, $passes);
    assertRunner(in_array('live_session_reminder', $outboxEvents, true), "Transactional outbox event 'live_session_reminder' was persisted", $assertions, $passes);
    assertRunner(in_array('live_session_cancelled', $outboxEvents, true), "Transactional outbox event 'live_session_cancelled' was persisted", $assertions, $passes);

    // Process queued outbox events
    $worker = new \CNM\Dashboard\Services\OutboxWorkerService();
    $worker->processBatch(50);

    // 7. Verify Staged WhatsApp Contracts
    $stagedNotifications = get_user_meta($entitledStudentId, '_cnm_staged_whatsapp_notifications', true);
    assertRunner(!empty($stagedNotifications) && is_array($stagedNotifications), "Staged WhatsApp notifications found in student meta", $assertions, $passes);

    $templatesUsed = (!empty($stagedNotifications) && is_array($stagedNotifications))
        ? array_column($stagedNotifications, 'template_code')
        : [];
    assertRunner(in_array('CNM_LIVE_SESSION_REGISTRATION_V1', $templatesUsed, true), "WhatsApp contract staged using template CNM_LIVE_SESSION_REGISTRATION_V1", $assertions, $passes);

    // Verify reminder suppression upon session cancellation
    $reminderJob = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND event_type = 'live_session_reminder'",
        $entitledStudentId
    ), ARRAY_A);
    assertRunner(!empty($reminderJob) && $reminderJob['status'] === 'cancelled', "Pending reminder outbox job was cleanly suppressed (status = 'cancelled') upon session cancellation", $assertions, $passes);

    assertRunner(in_array('CNM_LIVE_SESSION_CANCELLED_V1', $templatesUsed, true), "WhatsApp contract staged using template CNM_LIVE_SESSION_CANCELLED_V1", $assertions, $passes);

    // 8. Verify Protected Recording & Resources in DB
    $recPasscode = $createdSession['recording_passcode'];
    assertRunner($recPasscode === 'RecPass2026', "Session recording passcode persisted accurately", $assertions, $passes);
    $resources = json_decode($createdSession['resources_json'] ?? '[]', true);
    assertRunner(count($resources) === 2, "Session learning resources count is exactly 2", $assertions, $passes);

    // 9. Final Invariant Checks
    $postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    assertRunner((float)$postS96Score['score_obtained'] === 175.00, "FINAL: Student 96 score row 167 remains exactly 175.00", $assertions, $passes);

    $postS96ToolStates = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
        96
    ));
    assertRunner($postS96ToolStates === 17, "FINAL: Student 96 tool states count remains exactly 17", $assertions, $passes);

    $postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
    assertRunner($postS95Row24 !== null && (int)$postS95Row24['student_id'] === 95, "FINAL: Student 95 invariant row 24 intact", $assertions, $passes);

} catch (Throwable $e) {
    echo "\n[ERROR]: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $assertions++;
} finally {
    // -------------------------------------------------------------
    echo "\n--- Section 6: Teardown & Clean Up Fixtures ---\n";

    foreach ($cleanupSessions as $sid) {
        $wpdb->delete("{$wpdb->prefix}cnm_live_session_attendance", ['session_id' => $sid]);
        $wpdb->delete("{$wpdb->prefix}cnm_live_session_registrations", ['session_id' => $sid]);
        $wpdb->delete("{$wpdb->prefix}cnm_live_sessions", ['id' => $sid]);
    }

    foreach ($cleanupOrders as $oid) {
        $wpdb->delete("{$wpdb->prefix}cnm_orders", ['id' => $oid]);
    }

    if (!function_exists('wp_delete_user')) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
    }

    foreach ($cleanupUsers as $uid) {
        $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $uid]);
        $wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $uid]);
        wp_delete_user($uid);
    }

    echo "  Cleaned up all temporary fixtures.\n";
}

echo "\n====================================================================\n";
echo "  TEST SUMMARY\n";
echo "  Total:  {$assertions}\n";
echo "  Passed: {$passes}\n";
echo "  Failed: " . ($assertions - $passes) . "\n";
echo "====================================================================\n\n";

exit(($assertions === $passes && $passes > 0) ? 0 : 1);
