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

// Create dedicated disposable review item for Journey Student
$itemUid = 'rq_disp_' . $uidSuffix;
$reviewRepo->createItem($journeyStudentId, [
    'item_uid' => $itemUid,
    'concept_title' => "Newton's Laws Applied Problem Solving: Friction Limits",
    'subject' => 'Physics',
    'recall_prompt' => "What is the condition for a block to remain static on an inclined plane with friction coefficient mu?",
    'short_note' => "Remember f_s(max) = mu * N. If tan(theta) <= mu, block stays stationary.",
    'next_review_date' => date('Y-m-d'),
]);

// Set created_at to yesterday so Today view accurately evaluates and displays "yesterday"
$wpdb->update(
    $wpdb->prefix . 'cnm_review_items',
    ['created_at' => date('Y-m-d H:i:s', strtotime('-1 day'))],
    ['item_uid' => $itemUid]
);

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
echo "         - Journey Student: #{$journeyStudentId} ({$jrnUname}) with item {$itemUid}" . PHP_EOL;
echo "         - First-Use Student: #{$firstUseStudentId} ({$fuUname})" . PHP_EOL;
echo "         - Restricted Student: #{$restrictedStudentId} ({$resUname})" . PHP_EOL;
echo "         - Foreign Student: #{$foreignStudentId} ({$frnUname})" . PHP_EOL;

// 3. Generate Auth Cookies
$journeyCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($journeyStudentId, time() + 3600, 'logged_in');
$firstUseCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($firstUseStudentId, time() + 3600, 'logged_in');
$restrictedCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($restrictedStudentId, time() + 3600, 'logged_in');
$foreignCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($foreignStudentId, time() + 3600, 'logged_in');

// 4. Launch Browser Test via Node.js
$jsScript = __DIR__ . '/Phase1SharedShellTodayTest.js';
$evidenceDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/phase1_evidence';

$cmd = sprintf(
    'node %s --journey-cookie %s --firstuse-cookie %s --restricted-cookie %s --foreign-cookie %s --journey-student-id %d --firstuse-student-id %d --restricted-student-id %d --foreign-student-id %d --item-uid %s --evidence-dir %s --port 9270',
    escapeshellarg($jsScript),
    escapeshellarg($journeyCookie),
    escapeshellarg($firstUseCookie),
    escapeshellarg($restrictedCookie),
    escapeshellarg($foreignCookie),
    $journeyStudentId,
    $firstUseStudentId,
    $restrictedStudentId,
    $foreignStudentId,
    escapeshellarg($itemUid),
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
$wpdb->delete($wpdb->prefix . 'cnm_review_history', ['item_uid' => $itemUid]);
$wpdb->delete($wpdb->prefix . 'cnm_review_items', ['item_uid' => $itemUid]);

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
