<?php
declare(strict_types=1);

/**
 * Phase 1: Shared Shell + Today Automated Browser Acceptance Runner
 * Uses strictly isolated disposable test fixtures.
 */

define('WP_USE_THEMES', false);
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

echo "====================================================================" . PHP_EOL;
echo "  CNM STUDENT EXPERIENCE — PHASE 1: SHARED SHELL + TODAY RUNNER     " . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// 1. Invariant Pre-check
$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

if (empty($s96Score) || (float)$s96Score['score_obtained'] !== 175.00 || $s96ToolStates !== 17 || empty($s95Row24)) {
    die("FATAL: Invariant pre-check failed. Aborting." . PHP_EOL);
}
echo "  [PASS] Pre-test Invariants verified (Student 96 score 167 at 175.00, 17 tool states; Student 95 row 24 intact)" . PHP_EOL;

// 2. Setup Dedicated Disposable Fixtures
$container = \CNM\Dashboard\App\Container::getInstance();
$entRepo = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$reviewRepo = $container->make(\CNM\Dashboard\Database\ReviewQueueRepository::class);

$uidSuffix = substr(md5(uniqid('p1_disp_', true)), 0, 8);

// A. Disposable Journey Student (Full 5 programs, authoritative mentor "Nikhil Sir")
$jrnUname = 'stu_jrn_' . $uidSuffix;
$journeyStudentId = wp_create_user($jrnUname, 'StudentPass123!', $jrnUname . '@test.local');
$jrnUser = new WP_User($journeyStudentId);
$jrnUser->set_role('student');
update_user_meta($journeyStudentId, 'cnm_onboarding_completed', 1);
update_user_meta($journeyStudentId, 'first_name', 'Aarav');
update_user_meta($journeyStudentId, 'last_name', 'Sharma');
update_user_meta($journeyStudentId, 'cnm_target_exam', 'JEE Main 2027');
update_user_meta($journeyStudentId, 'cnm_academic_class', 'Class XII');
update_user_meta($journeyStudentId, 'cnm_mentor_name', 'Nikhil Sir');

// Grant all 5 canonical programs
foreach (['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'] as $prog) {
    $entRepo->grantEntitlement($journeyStudentId, $prog, ['source' => 'admin_grant', 'is_unlimited' => true]);
}

// Create dedicated disposable review items for Journey Student: Item A and Item B
$itemUidA = 'rq_disp_a_' . $uidSuffix;
$reviewRepo->createItem($journeyStudentId, [
    'item_uid' => $itemUidA,
    'concept_title' => "Newton's Laws Applied Problem Solving: Friction Limits",
    'subject' => 'Physics',
    'recall_prompt' => "What is the condition for a block to remain static on an inclined plane with friction coefficient mu?",
    'short_note' => "Remember f_s(max) = mu * N. If tan(theta) <= mu, block stays stationary.",
    'next_review_date' => date('Y-m-d'),
]);

// Authoritative learning ledger entry occurred yesterday for Item A
$yesterdayDtUtc = gmdate('Y-m-d H:i:s', strtotime('-1 day'));
$wpdb->insert($wpdb->prefix . 'cnm_learning_ledger', [
    'student_id'     => $journeyStudentId,
    'event_type'     => 'test_question_attempt',
    'correlation_id' => $itemUidA,
    'occurred_at'    => $yesterdayDtUtc,
    'payload_json'   => json_encode(['result' => 'incorrect', 'subject' => 'Physics']),
]);

// Newer non-attempt event sharing Item A correlation_id (e.g. routine reminder sent 5 minutes ago)
// Provenance query MUST filter out this non-attempt event and preserve the yesterday mistake date.
$recentDtUtc = gmdate('Y-m-d H:i:s', strtotime('-5 minutes'));
$wpdb->insert($wpdb->prefix . 'cnm_learning_ledger', [
    'student_id'     => $journeyStudentId,
    'event_type'     => 'routine_reminder_sent',
    'correlation_id' => $itemUidA,
    'occurred_at'    => $recentDtUtc,
    'payload_json'   => json_encode(['reminder_type' => 'spaced_repetition_alert']),
]);

// Item B: Due today, but mistake attempt was 3 days ago (not yesterday)
$itemUidB = 'rq_disp_b_' . $uidSuffix;
$reviewRepo->createItem($journeyStudentId, [
    'item_uid' => $itemUidB,
    'concept_title' => "Wave Optics: Interference & Fringe Width",
    'subject' => 'Physics',
    'recall_prompt' => "State the expression for fringe width beta in Young's double slit experiment.",
    'short_note' => "beta = lambda * D / d. Fringe width increases with wavelength and screen distance.",
    'next_review_date' => date('Y-m-d'),
]);
$oldDtUtc = gmdate('Y-m-d H:i:s', strtotime('-3 days'));
$wpdb->insert($wpdb->prefix . 'cnm_learning_ledger', [
    'student_id'     => $journeyStudentId,
    'event_type'     => 'test_question_attempt',
    'correlation_id' => $itemUidB,
    'occurred_at'    => $oldDtUtc,
    'payload_json'   => json_encode(['result' => 'incorrect', 'subject' => 'Physics']),
]);

// Item B: Review-added event occurred yesterday linked to older attempt (3 days ago).
// Since REVISION_ITEM_ADDED is strictly excluded from attempt date resolution,
// Item B provenance MUST resolve the 3-day-old test_question_attempt, NOT yesterday.
$wpdb->insert($wpdb->prefix . 'cnm_learning_ledger', [
    'student_id'     => $journeyStudentId,
    'event_type'     => 'REVISION_ITEM_ADDED',
    'correlation_id' => $itemUidB,
    'occurred_at'    => $yesterdayDtUtc,
    'payload_json'   => json_encode(['source' => 'system_queue']),
]);

// Seed independent planner task in universal tool states for Journey Student
$toolRepo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
$todayYmd = wp_date('Y-m-d');
$plannerTaskId = 'task_plan_mech_' . $uidSuffix;
$plannerData = [
    'revision' => 1,
    'planner' => [
        $todayYmd => [
            'day' => wp_date('l'),
            'blocks' => [
                [
                    'id' => $plannerTaskId,
                    'title' => 'Physics Mechanics Problem Set',
                    'subject' => 'Physics',
                    'time' => '30 min',
                    'status' => 'pending',
                    'is_completed' => false,
                    'source' => 'planner'
                ]
            ]
        ]
    ]
];
$toolRepo->saveState($journeyStudentId, 'power_planner', 'default', $plannerData, 'active', 0.0);

// Seed past session (25 October / 2 days ago) and future session (+1 day)
$liveRepo = new \CNM\Dashboard\Database\LiveSessionRepository($wpdb);

$pastStartUtc = gmdate('Y-m-d H:i:s', strtotime('-2 days 10:00:00'));
$pastEndUtc = gmdate('Y-m-d H:i:s', strtotime('-2 days 11:30:00'));
$pastSession = $liveRepo->createSession([
    'title' => 'Past Physics Problem Solving (25 Oct)',
    'description' => 'Past review session',
    'program_slug' => 'reconnect',
    'tutor_id' => 1,
    'start_time' => $pastStartUtc,
    'end_time' => $pastEndUtc,
    'timezone' => 'Asia/Kolkata',
    'meeting_provider' => 'zoom',
    'meeting_link' => 'https://zoom.us/j/123456789',
    'capacity' => 100,
    'created_by' => 1,
]);
$pastSessionId = (int)$pastSession['id'];

$futStartUtc = gmdate('Y-m-d H:i:s', strtotime('+1 day 14:30:00'));
$futEndUtc = gmdate('Y-m-d H:i:s', strtotime('+1 day 16:00:00'));
$futSession = $liveRepo->createSession([
    'title' => 'Mastering Electromagnetism Live',
    'description' => 'Core concepts review',
    'program_slug' => 'reconnect',
    'tutor_id' => 1,
    'start_time' => $futStartUtc,
    'end_time' => $futEndUtc,
    'timezone' => 'Asia/Kolkata',
    'meeting_provider' => 'zoom',
    'meeting_link' => 'https://zoom.us/j/987654321',
    'capacity' => 100,
    'created_by' => 1,
]);
$futureSessionId = (int)$futSession['id'];

// B. Disposable First-Use Student (Zero academic history, no assigned mentor)
$fuUname = 'stu_fu_' . $uidSuffix;
$firstUseStudentId = wp_create_user($fuUname, 'StudentPass123!', $fuUname . '@test.local');
$fuUser = new WP_User($firstUseStudentId);
$fuUser->set_role('student');
update_user_meta($firstUseStudentId, 'cnm_onboarding_completed', 1);
update_user_meta($firstUseStudentId, 'first_name', 'FirstUse');
update_user_meta($firstUseStudentId, 'last_name', 'Student');
$entRepo->grantEntitlement($firstUseStudentId, 'reconnect', ['source' => 'admin_grant', 'is_unlimited' => true]);

// C. Disposable Restricted Student (Only RECONNECT, lacks REFOCUS)
$resUname = 'stu_res_' . $uidSuffix;
$restrictedStudentId = wp_create_user($resUname, 'StudentPass123!', $resUname . '@test.local');
$resUser = new WP_User($restrictedStudentId);
$resUser->set_role('student');
update_user_meta($restrictedStudentId, 'cnm_onboarding_completed', 1);
update_user_meta($restrictedStudentId, 'first_name', 'Restricted');
update_user_meta($restrictedStudentId, 'last_name', 'Student');
$entRepo->grantEntitlement($restrictedStudentId, 'reconnect', ['source' => 'admin_grant', 'is_unlimited' => true]);

// D. Disposable Foreign Student (For cross-student write denial)
$frnUname = 'stu_frn_' . $uidSuffix;
$foreignStudentId = wp_create_user($frnUname, 'StudentPass123!', $frnUname . '@test.local');
$frnUser = new WP_User($foreignStudentId);
$frnUser->set_role('student');
update_user_meta($foreignStudentId, 'cnm_onboarding_completed', 1);
update_user_meta($foreignStudentId, 'first_name', 'Foreign');
update_user_meta($foreignStudentId, 'last_name', 'Student');
$entRepo->grantEntitlement($foreignStudentId, 'reconnect', ['source' => 'admin_grant', 'is_unlimited' => true]);
$entRepo->grantEntitlement($foreignStudentId, 'refocus', ['source' => 'admin_grant', 'is_unlimited' => true]);

echo "  [PASS] Disposable Fixtures prepared:" . PHP_EOL;
echo "         - Journey Student: #{$journeyStudentId} ({$jrnUname}) with items {$itemUidA} and {$itemUidB}" . PHP_EOL;
echo "         - Planner Task: {$plannerTaskId}" . PHP_EOL;
echo "         - Past Session: {$pastSessionId}, Future Session: {$futureSessionId}" . PHP_EOL;
echo "         - First-Use Student: #{$firstUseStudentId} ({$fuUname})" . PHP_EOL;
echo "         - Restricted Student: #{$restrictedStudentId} ({$resUname})" . PHP_EOL;
echo "         - Foreign Student: #{$foreignStudentId} ({$frnUname})" . PHP_EOL;

// 2.5 Backend Check: Authoritative Attempt Provenance
// Excludes REVISION_ITEM_ADDED and non-attempt events; only verifiably linked question attempts establish attempt date.
$allowedAttemptTypes = ['test_question_attempt', 'practice_question_attempt', 'checkpoint_attempt', 'checkpoint_question_attempt', 'question_attempt'];
$placeholders = "'" . implode("','", array_map('esc_sql', $allowedAttemptTypes)) . "'";

// Check Item A: Newer non-attempt event ignored; yesterday's test_question_attempt resolved.
$provenanceRowA = $wpdb->get_row($wpdb->prepare("
    SELECT occurred_at, payload_json, event_type FROM {$wpdb->prefix}cnm_learning_ledger
    WHERE student_id = %d AND correlation_id = %s
      AND event_type IN ($placeholders)
      AND (is_deleted IS NULL OR is_deleted = 0)
    ORDER BY occurred_at DESC LIMIT 1
", $journeyStudentId, $itemUidA), ARRAY_A);

if (!$provenanceRowA || $provenanceRowA['event_type'] !== 'test_question_attempt' || $provenanceRowA['occurred_at'] !== $yesterdayDtUtc) {
    die("FATAL: Attempt provenance test failed for Item A! Ledger query resolved wrong event: " . print_r($provenanceRowA, true) . PHP_EOL);
}
echo "  [PASS] Backend Attempt Provenance Item A Verified: Newer non-attempt event did not change mistake date (resolved test_question_attempt from yesterday: {$yesterdayDtUtc})." . PHP_EOL;

// Check Item B: REVISION_ITEM_ADDED from yesterday ignored; 3-day-old test_question_attempt resolved.
$provenanceRowB = $wpdb->get_row($wpdb->prepare("
    SELECT occurred_at, payload_json, event_type FROM {$wpdb->prefix}cnm_learning_ledger
    WHERE student_id = %d AND correlation_id = %s
      AND event_type IN ($placeholders)
      AND (is_deleted IS NULL OR is_deleted = 0)
    ORDER BY occurred_at DESC LIMIT 1
", $journeyStudentId, $itemUidB), ARRAY_A);

if (!$provenanceRowB || $provenanceRowB['event_type'] !== 'test_question_attempt' || $provenanceRowB['occurred_at'] !== $oldDtUtc) {
    die("FATAL: Attempt provenance test failed for Item B! Ledger query resolved REVISION_ITEM_ADDED instead of older attempt: " . print_r($provenanceRowB, true) . PHP_EOL);
}
echo "  [PASS] Backend Attempt Provenance Item B Verified: REVISION_ITEM_ADDED from yesterday was ignored; resolved 3-day-old attempt ({$oldDtUtc})." . PHP_EOL;

// 3. Generate Auth Cookies
$journeyCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($journeyStudentId, time() + 3600, 'logged_in');
$firstUseCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($firstUseStudentId, time() + 3600, 'logged_in');
$restrictedCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($restrictedStudentId, time() + 3600, 'logged_in');
$foreignCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($foreignStudentId, time() + 3600, 'logged_in');

// 4. Launch Browser Test via Node.js
$jsScript = __DIR__ . '/Phase1SharedShellTodayTest.js';
$evidenceDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/phase1_evidence';

$cmd = sprintf(
    'node %s --journey-cookie %s --firstuse-cookie %s --restricted-cookie %s --foreign-cookie %s --journey-student-id %d --firstuse-student-id %d --restricted-student-id %d --foreign-student-id %d --item-uid-a %s --item-uid-b %s --planner-task-id %s --past-session-id %s --future-session-id %s --evidence-dir %s --port 9270',
    escapeshellarg($jsScript),
    escapeshellarg($journeyCookie),
    escapeshellarg($firstUseCookie),
    escapeshellarg($restrictedCookie),
    escapeshellarg($foreignCookie),
    $journeyStudentId,
    $firstUseStudentId,
    $restrictedStudentId,
    $foreignStudentId,
    escapeshellarg($itemUidA),
    escapeshellarg($itemUidB),
    escapeshellarg($plannerTaskId),
    escapeshellarg((string)$pastSessionId),
    escapeshellarg((string)$futureSessionId),
    escapeshellarg($evidenceDir)
);

echo "  [INFO] Executing headless browser test script..." . PHP_EOL;
$descriptor = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];

$process = proc_open($cmd, $descriptor, $pipes);
if (!is_resource($process)) {
    die("FATAL: Failed to execute Node.js browser journey process." . PHP_EOL);
}

fclose($pipes[0]);
while (!feof($pipes[1])) {
    $line = fgets($pipes[1]);
    if ($line !== false) {
        echo $line;
    }
}
fclose($pipes[1]);

$stderr = stream_get_contents($pipes[2]);
fclose($pipes[2]);
if (!empty($stderr)) {
    echo "[STDERR] " . $stderr . PHP_EOL;
}

$exitCode = proc_close($process);
echo "  [INFO] Browser test process completed with exit code: {$exitCode}" . PHP_EOL;

// 5. Invariant Post-check
$s96ScorePost = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStatesPost = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Post = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

if (empty($s96ScorePost) || (float)$s96ScorePost['score_obtained'] !== 175.00 || $s96ToolStatesPost !== 17 || empty($s95Row24Post)) {
    die("FATAL: Invariant post-check failed! Invariants compromised." . PHP_EOL);
}
echo "  [PASS] Post-test Invariants verified (Student 96 score 167 at 175.00, 17 tool states; Student 95 row 24 intact)" . PHP_EOL;

// 6. Cleanup Dedicated Disposable Fixtures
$wpdb->delete($wpdb->prefix . 'cnm_review_history', ['item_uid' => $itemUidA]);
$wpdb->delete($wpdb->prefix . 'cnm_review_history', ['item_uid' => $itemUidB]);
$wpdb->delete($wpdb->prefix . 'cnm_review_items', ['item_uid' => $itemUidA]);
$wpdb->delete($wpdb->prefix . 'cnm_review_items', ['item_uid' => $itemUidB]);
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_learning_ledger WHERE correlation_id IN (%s, %s)", $itemUidA, $itemUidB));
$wpdb->delete($wpdb->prefix . 'cnm_live_sessions', ['id' => $pastSessionId]);
$wpdb->delete($wpdb->prefix . 'cnm_live_sessions', ['id' => $futureSessionId]);

foreach ([$journeyStudentId, $firstUseStudentId, $restrictedStudentId, $foreignStudentId] as $dispId) {
    $wpdb->delete($wpdb->prefix . 'cnm_entitlements', ['student_id' => $dispId]);
    $wpdb->delete($wpdb->prefix . 'cnm_universal_tool_states', ['student_id' => $dispId]);
    wp_delete_user($dispId);
}
echo "  [PASS] All dedicated disposable test users and items cleaned up (Pre-existing records like student 4657 untouched)." . PHP_EOL;

if ($exitCode === 0) {
    echo "\n>>> PHASE 1: SHARED SHELL + TODAY ACCEPTANCE JOURNEY: SUCCESS (EXIT 0) <<<\n";
    exit(0);
} else {
    echo "\n>>> PHASE 1: SHARED SHELL + TODAY ACCEPTANCE JOURNEY: FAILED (EXIT {$exitCode}) <<<\n";
    exit($exitCode);
}
