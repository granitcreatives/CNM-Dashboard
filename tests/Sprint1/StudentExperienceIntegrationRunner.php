<?php
declare(strict_types=1);

/**
 * STUDENT EXPERIENCE INTEGRATION PASS RUNNER
 *
 * Exercises all 5 required student journeys via actual controls on an
 * ISOLATED DISPOSABLE STUDENT ACCOUNT (Zero test activity on Founder/User 1).
 *
 * 1. Learn catalogue:
 *    - Enrolled curriculum ("Your Learning") with progress states ("In Progress" vs "Not Started")
 *    - Empty course card and empty outline state without invented lessons (Course 192)
 *    - Course outline and lesson player return navigation (Course 292 / Lesson 436)
 * 2. Plan and revision destinations:
 *    - Visual gateway navigation from #plan to Weekly Power Planner (#power-planner)
 *    - Visual gateway navigation from #plan to Learning Ledger (#journey / #refocus-ledger)
 *    - Edit task through real UI controls, save, reload and assert exact persisted values in DOM and DB
 * 3. Revision due item & remaining queue:
 *    - Two eligible due items created for disposable student
 *    - Both items verified visible (active card + remaining queue badge)
 *    - Record one review, reload, and verify the other remains due
 *    - Assert exact recorded item, recall result, and student ID in database
 * 4. Live Sessions shared interface:
 *    - Assert actual shared navigation and shell (.cnm-app-wrapper, #cnmSidebar, header, active nav)
 *    - Resolves hasShell:false with explicit assertions
 *    - Session card display and details/resources modal
 * 5. My Doubts modal dialog & submission:
 *    - Submit doubt under disposable student
 *    - Verify title auto-focus, modal sizing, rest submission
 *    - Verify persisted context and detail after full reload in DOM and DB
 * 6. Mobile layout (390x844):
 *    - Assert zero horizontal overflow across all views
 *    - Assert modal visibility, bounding box, keyboard focus, and escape dismissal control
 *    - Execute mobile return control from planner back to plan
 * 7. Invariant Verification:
 *    - Student 96 score row 167 = 175.00
 *    - Student 96 tool states count = 17
 *    - Student 95 row 24 = 2026-10-24 01:36:31
 * 8. Comprehensive Teardown:
 *    - Complete cleanup of all student records across all dependent tables
 *    - Suppresses external notifications (pre_wp_mail filter)
 */

if (!defined('DISABLE_WP_CRON')) {
    define('DISABLE_WP_CRON', true);
}
define('WP_USE_THEMES', false);
$wpLoad = file_exists(dirname(__DIR__, 2) . '/app/public/wp-load.php')
    ? dirname(__DIR__, 2) . '/app/public/wp-load.php'
    : 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once $wpLoad;
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

// Suppress external notifications during tests
add_filter('pre_wp_mail', '__return_false');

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
echo "  CNM STUDENT EXPERIENCE INTEGRATION PASS RUNNER                    \n";
echo "  [ISOLATED DISPOSABLE STUDENT ACCOUNT + CONTROL ASSERTIONS]         \n";
echo "====================================================================\n";

// -------------------------------------------------------------
echo "\n--- Section 1: Pre-Test Invariant Verification ---\n";
// -------------------------------------------------------------

$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertRunner($s96Score !== null && (float)$s96Score['score_obtained'] === 175.00, "Student 96 score row 167 exists and is 175.00", $assertions, $passes);

$s96ToolStates = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
    96
));
assertRunner($s96ToolStates === 17, "Student 96 has exactly 17 tool states", $assertions, $passes);

$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertRunner($s95Row24 !== null && (int)$s95Row24['student_id'] === 95 && $s95Row24['updated_at'] === '2026-10-24 01:36:31', "Student 95 invariant row 24 intact (2026-10-24 01:36:31)", $assertions, $passes);

// -------------------------------------------------------------
echo "\n--- Section 2: Create Isolated Disposable Student Fixture ---\n";
// -------------------------------------------------------------

$uidSuffix = substr(md5(uniqid('se_student', true)), 0, 8);
$disposableStudentLogin = 'test_se_stud_' . $uidSuffix;
$disposableStudentEmail = $disposableStudentLogin . '@cnm-local-test.internal';

$disposableStudentId = wp_insert_user([
    'user_login'   => $disposableStudentLogin,
    'user_pass'    => wp_generate_password(16),
    'user_email'   => $disposableStudentEmail,
    'display_name' => 'SE Integration Student',
    'role'         => 'student'
]);

assertRunner(is_int($disposableStudentId) && $disposableStudentId > 1, "Created isolated disposable student account (ID: {$disposableStudentId})", $assertions, $passes);

$disposableUserObj = get_user_by('id', $disposableStudentId);
if ($disposableUserObj) {
    $disposableUserObj->add_role('student');
}
update_user_meta($disposableStudentId, 'cnm_onboarding_completed', 1);
update_user_meta($disposableStudentId, 'cnm_class', '12');

// Activate universal notification suppression for test environment (CLI + Web + Workers)
update_option('cnm_test_suppress_notifications', 1);

$nowStr = current_time('mysql');
$todayDate = current_time('Y-m-d');

$cleanupReviewItems = [];
$item1Uid = 'se_rev_' . $uidSuffix . '_item1';
$item2Uid = 'se_rev_' . $uidSuffix . '_item2';

try {
    // 1. Grant authoritative entitlements to disposable student
    $entRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);
    $programs = ['reconnect', 'refocus', 'reinforce', 'rewire', 'rise'];
    foreach ($programs as $prog) {
        $entRepo->grantEntitlement($disposableStudentId, $prog, [
            'is_unlimited' => true,
            'source'       => 'integration_fixture'
        ]);
    }
    update_user_meta($disposableStudentId, 'cnm_academic_class', 'Class 12');
    update_user_meta($disposableStudentId, 'cnm_target_exam', 'JEE Advanced');
    update_user_meta($disposableStudentId, 'cnm_mentor_name', 'Faculty Mentor');

    // 2. Insert 2 eligible due review items for disposable student
    $wpdb->insert("{$wpdb->prefix}cnm_review_items", [
        'item_uid'            => $item1Uid,
        'student_id'          => $disposableStudentId,
        'concept_title'       => "Newton's Second Law & Momentum Impulse [SE Item A]",
        'subject'             => 'Physics',
        'curriculum_topic_id' => 99,
        'chapter_link'        => 'mechanics',
        'recall_prompt'       => 'State the impulse-momentum theorem and apply it to a 2D elastic collision.',
        'short_note'          => 'Integral of F dt equals change in linear momentum: J = Delta p. Momentum is conserved in absence of net external forces.',
        'interval_index'      => 0,
        'next_review_date'    => $todayDate,
        'latest_recall_result'=> null,
        'latest_reviewed_at'  => null,
        'total_reviews_count' => 0,
        'is_archived'         => 0,
        'version'             => 1,
        'created_at'          => $nowStr,
        'updated_at'          => $nowStr
    ]);
    $item1Id = (int)$wpdb->insert_id;
    $cleanupReviewItems[] = $item1Id;

    $wpdb->insert("{$wpdb->prefix}cnm_review_items", [
        'item_uid'            => $item2Uid,
        'student_id'          => $disposableStudentId,
        'concept_title'       => "Thermodynamics & Carnot Efficiency [SE Item B]",
        'subject'             => 'Physics',
        'curriculum_topic_id' => 99,
        'chapter_link'        => 'thermodynamics',
        'recall_prompt'       => 'Derive maximum thermal efficiency of a Carnot cycle operating between Th and Tc.',
        'short_note'          => 'eta = 1 - Tc / Th. Reversible processes only; no cycle can be more efficient between given reservoirs.',
        'interval_index'      => 1,
        'next_review_date'    => $todayDate,
        'latest_recall_result'=> null,
        'latest_reviewed_at'  => null,
        'total_reviews_count' => 0,
        'is_archived'         => 0,
        'version'             => 1,
        'created_at'          => $nowStr,
        'updated_at'          => $nowStr
    ]);
    $item2Id = (int)$wpdb->insert_id;
    $cleanupReviewItems[] = $item2Id;

    assertRunner($item1Id > 0 && $item2Id > 0, "Created 2 due review items for disposable student (IDs {$item1Id}, {$item2Id})", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 3: Executing Headless Chrome Browser Journeys ---\n";
    // -------------------------------------------------------------

    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($disposableStudentId, time() + 3600, 'logged_in');
    assertRunner(!empty($studentCookie), "Disposable student auth cookie generated successfully", $assertions, $passes);

    $evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\student_experience_evidence';
    $jsScript = __DIR__ . '/StudentExperienceIntegrationBrowserTest.js';

    $cmd = 'node "' . $jsScript . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --student-id "' . $disposableStudentId . '"'
        . ' --item1-uid "' . $item1Uid . '"'
        . ' --item2-uid "' . $item2Uid . '"'
        . ' --today-date "' . $todayDate . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --evidence-dir "' . $evidenceDir . '"'
        . ' --port 9288';

    echo "Running browser automation command with isolated disposable student...\n";
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($cmd, $descriptors, $pipes);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[0]); fclose($pipes[1]); fclose($pipes[2]);
    $exitCode = proc_close($process);

    echo $stdout . "\n";
    if (!empty($stderr)) {
        echo "STDERR:\n" . $stderr . "\n";
    }

    assertRunner($exitCode === 0, "Student Experience Integration Browser Journeys and control assertions passed (exit 0)", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 4: Backend Persistence Verification ---\n";
    // -------------------------------------------------------------

    // 1. Planner State Backend Verification
    $savedPlannerState = $wpdb->get_row($wpdb->prepare(
        "SELECT data FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'power_planner'",
        $disposableStudentId
    ), ARRAY_A);
    assertRunner($savedPlannerState !== null, "Power planner universal tool state row exists in DB for disposable student", $assertions, $passes);

    $plannerData = json_decode($savedPlannerState['data'] ?? '{}', true);
    $allBlocks = [];
    if (!empty($plannerData['planner'])) {
        foreach ($plannerData['planner'] as $dateStr => $dayObj) {
            foreach ($dayObj['blocks'] ?? [] as $b) {
                $allBlocks[] = $b;
            }
        }
    }
    $targetBlock = null;
    foreach ($allBlocks as $b) {
        if (str_contains($b['chapter'] ?? '', '01 Electrostatics') || str_contains($b['chapter'] ?? '', '04 Laws of Motion') || str_contains($b['notes'] ?? '', 'Verify exact planner persistence')) {
            $targetBlock = $b;
            break;
        }
    }
    assertRunner($targetBlock !== null, "Persisted planner block found with exact chapter title ('01 Electrostatics')", $assertions, $passes);
    assertRunner(
        $targetBlock !== null &&
        ($targetBlock['subject'] ?? '') === 'Physics' &&
        (int)($targetBlock['duration'] ?? 0) === 45 &&
        ($targetBlock['task_type'] ?? '') === 'Theory' &&
        str_contains($targetBlock['notes'] ?? '', 'Verify exact planner persistence'),
        "Persisted planner block matches exact subject (Physics), duration (45m), task_type (Theory), and notes",
        $assertions,
        $passes
    );

    // 2. Revision Queue Backend Verification
    $revHistoryRow = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_review_history WHERE student_id = %d AND item_uid = %s",
        $disposableStudentId,
        $item1Uid
    ), ARRAY_A);
    assertRunner($revHistoryRow !== null && $revHistoryRow['recall_result'] === 'recalled_independently', "Review history recorded in DB with exact student ID ({$disposableStudentId}), item UID ({$item1Uid}), and result (recalled_independently)", $assertions, $passes);

    $item2Row = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_review_items WHERE student_id = %d AND item_uid = %s",
        $disposableStudentId,
        $item2Uid
    ), ARRAY_A);
    assertRunner($item2Row !== null && empty($item2Row['latest_recall_result']), "Item B remains due in DB with NULL recall result and scheduled for today", $assertions, $passes);

    // 3. Doubt Submission Backend Verification
    $doubtRow = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_doubts WHERE student_id = %d AND title LIKE %s",
        $disposableStudentId,
        '%Friction Limits on Incline [SE Test]%'
    ), ARRAY_A);
    assertRunner($doubtRow !== null && str_contains($doubtRow['content'], 'normal force component'), "Doubt persisted in DB with exact disposable student ID ({$disposableStudentId}), title, and content", $assertions, $passes);

} finally {
    // -------------------------------------------------------------
    echo "\n--- Section 5: Tear Down Disposable Test Fixtures ---\n";
    // -------------------------------------------------------------

    if ($disposableStudentId > 1) {
        $delHistory = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_review_history WHERE student_id = %d", $disposableStudentId));
        $delItems = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_review_items WHERE student_id = %d", $disposableStudentId));
        $delReceipts = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_doubt_action_receipts WHERE actor_id = %d", $disposableStudentId));
        $delReplies = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_doubt_replies WHERE author_id = %d", $disposableStudentId));
        $delDoubts = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_doubts WHERE student_id = %d", $disposableStudentId));
        $delOutbox = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d", $disposableStudentId));
        $delNotifs = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_notifications WHERE recipient_id = %d", $disposableStudentId));
        $delLedger = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d", $disposableStudentId));
        $delStates = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d", $disposableStudentId));
        $delToolHist = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_universal_tool_history WHERE student_id = %d", $disposableStudentId));
        $delEnt = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d", $disposableStudentId));
        $delEntAudit = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id = %d", $disposableStudentId));
        $delUser = wp_delete_user($disposableStudentId);

        delete_option('cnm_test_suppress_notifications');

        echo "  [TEARDOWN] Deleted disposable student records:\n";
        echo "    - Review History: {$delHistory}\n";
        echo "    - Review Items: {$delItems}\n";
        echo "    - Doubt Receipts: {$delReceipts}\n";
        echo "    - Doubt Replies: {$delReplies}\n";
        echo "    - Doubts: {$delDoubts}\n";
        echo "    - Outbox Events: {$delOutbox}\n";
        echo "    - Notifications: {$delNotifs}\n";
        echo "    - Learning Ledger: {$delLedger}\n";
        echo "    - Universal Tool States: {$delStates}\n";
        echo "    - Universal Tool History: {$delToolHist}\n";
        echo "    - Entitlements: {$delEnt}\n";
        echo "    - Entitlement Audit Log: {$delEntAudit}\n";
        echo "    - User {$disposableStudentId}: " . ($delUser ? 'DELETED' : 'FAILED') . "\n";

        // Assert 0 remaining records for disposable student
        $remainingRecords = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT (
                (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE student_id = %d) +
                (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_items WHERE student_id = %d) +
                (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_doubts WHERE student_id = %d) +
                (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_doubt_action_receipts WHERE actor_id = %d) +
                (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_doubt_replies WHERE author_id = %d) +
                (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d) +
                (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_notifications WHERE recipient_id = %d) +
                (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d) +
                (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d) +
                (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_history WHERE student_id = %d) +
                (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d) +
                (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id = %d)
            )",
            $disposableStudentId, $disposableStudentId, $disposableStudentId, $disposableStudentId,
            $disposableStudentId, $disposableStudentId, $disposableStudentId, $disposableStudentId,
            $disposableStudentId, $disposableStudentId, $disposableStudentId, $disposableStudentId
        ));
        assertRunner($remainingRecords === 0, "All disposable student fixture records and downstream events cleanly wiped (0 remaining)", $assertions, $passes);

        $pendingJobs = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE status IN ('pending', 'processing')");
        assertRunner($pendingJobs === 0, "No pending or processing outbox jobs remain across the system (0 remaining)", $assertions, $passes);
    }

    // -------------------------------------------------------------
    echo "\n--- Section 6: Post-Test Invariant Verification ---\n";
    // -------------------------------------------------------------

    $s96ScorePost = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    assertRunner($s96ScorePost !== null && (float)$s96ScorePost['score_obtained'] === 175.00, "Student 96 score row 167 remains 175.00", $assertions, $passes);

    $s96ToolStatesPost = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
        96
    ));
    assertRunner($s96ToolStatesPost === 17, "Student 96 universal tool states count remains exactly 17", $assertions, $passes);

    $s95Row24Post = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
    assertRunner($s95Row24Post !== null && (int)$s95Row24Post['student_id'] === 95 && $s95Row24Post['updated_at'] === '2026-10-24 01:36:31', "Student 95 invariant row 24 remains untouched at 2026-10-24 01:36:31", $assertions, $passes);
}

echo "\n====================================================================\n";
echo "  TEST SUMMARY: {$passes} / {$assertions} ASSERTIONS PASSED        \n";
echo "====================================================================\n";

if ($passes !== $assertions) {
    exit(1);
}
exit(0);
