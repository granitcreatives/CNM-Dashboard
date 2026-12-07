<?php
declare(strict_types=1);

/**
 * CNM LMS: Doubt Resolution End-to-End Real Browser Journey Test Runner
 *
 * Exercises real application controls in headless Chrome:
 * 1. Student opens lesson player, enters doubt and submits.
 * 2. Staff views doubt in staff inbox, assigns tutor, and posts reply.
 * 3. Student views reply in lesson player and resolves doubt.
 * 4. Outbox worker processes lifecycle events to Learning Ledger.
 * 5. Student views dashboard, seeing academic evidence with private details redacted.
 * 6. Linked parent views student progress with private details redacted.
 * 7. Unlinked parent receives denial.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

echo "====================================================================" . PHP_EOL;
echo "  DOUBT RESOLUTION REAL BROWSER APPLICATION CONTROLS JOURNEY        " . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// 1. Verify Pre-Test Invariants
// -----------------------------------------------------------------------------
$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

$invariantPreOk = (
    !empty($s96Score) && (float)$s96Score['score_obtained'] === 175.00 &&
    $s96ToolStates === 17 &&
    !empty($s95Row24)
);

if (!$invariantPreOk) {
    die("X [FAIL] Pre-test Invariant check failed! Aborting." . PHP_EOL);
}
echo "  [PASS] Pre-test Invariants verified (Student 96 score 167 at 175.00, 17 tool states; Student 95 row 24 intact)" . PHP_EOL;

$container = \CNM\Dashboard\App\Container::getInstance();
$entRepo = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$outboxWorker = $container->make(\CNM\Dashboard\Services\OutboxWorkerService::class);

$uidSuffix = substr(md5(uniqid('dbt_brw', true)), 0, 8);

// Admin User
$adminUname = 'adm_dbt_' . $uidSuffix;
$adminId = wp_create_user($adminUname, 'Password#123!', $adminUname . '@example.local');
$adminUser = get_user_by('id', $adminId);
$adminUser->set_role('administrator');
$adminUser->add_cap('manage_cnm_doubts');

// Student User
$studentUname = 'stu_dbt_' . $uidSuffix;
$studentId = wp_create_user($studentUname, 'Password#123!', $studentUname . '@example.local');
$studentUser = get_user_by('id', $studentId);
$studentUser->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);

// Grant Course Entitlement to Student (RECONNECT)
$entRepo->grantEntitlement($studentId, 'reconnect', [
    'source'       => 'browser_test',
    'is_unlimited' => true,
]);

// Linked Parent User
$parentUname = 'par_dbt_' . $uidSuffix;
$parentId = wp_create_user($parentUname, 'Password#123!', $parentUname . '@example.local');
$parentUser = get_user_by('id', $parentId);
$parentUser->set_role('parent');

$shareToken = 'shr_tok_' . $uidSuffix;
$wpdb->insert($wpdb->prefix . 'cnm_parent_student_mappings', [
    'parent_id'         => $parentId,
    'student_id'        => $studentId,
    'share_token'       => $shareToken,
    'relationship_type' => 'Parent',
    'created_at'        => current_time('mysql'),
]);

// Unlinked Parent User
$unparUname = 'unp_dbt_' . $uidSuffix;
$unparId = wp_create_user($unparUname, 'Password#123!', $unparUname . '@example.local');
$unparUser = get_user_by('id', $unparId);
$unparUser->set_role('parent');

echo "  [PASS] Created test actors: Admin #{$adminId}, Student #{$studentId}, Parent #{$parentId}, Unlinked Parent #{$unparId}" . PHP_EOL;

// Target Lesson ID (Newton's Laws)
$lessonId = 372;

// -----------------------------------------------------------------------------
// 3. Generate Auth Cookies
// -----------------------------------------------------------------------------
$adminCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($adminId, time() + 3600, 'logged_in');
$studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
$parentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');
$unparCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($unparId, time() + 3600, 'logged_in');

$jsScript = __DIR__ . '/DoubtResolutionBrowserJourneyTest.js';

// -----------------------------------------------------------------------------
// 4. Execute Browser Journey Stage 1: Student Submit -> Staff Reply -> Student Resolve
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Executing Headless Chrome Browser Journey (Stage 1: Doubt Lifecycle Controls) ---" . PHP_EOL;

$cmd1 = 'node "' . $jsScript . '"'
    . ' --stage 1'
    . ' --admin-cookie "' . $adminCookie . '"'
    . ' --student-cookie "' . $studentCookie . '"'
    . ' --parent-cookie "' . $parentCookie . '"'
    . ' --unlinked-parent-cookie "' . $unparCookie . '"'
    . ' --parent-share-token "' . $shareToken . '"'
    . ' --lesson-id "' . $lessonId . '"'
    . ' --port 9232';

$descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$p1 = proc_open($cmd1, $descriptors, $pipes1);
$out1 = stream_get_contents($pipes1[1]);
$err1 = stream_get_contents($pipes1[2]);
fclose($pipes1[0]); fclose($pipes1[1]); fclose($pipes1[2]);
$code1 = proc_close($p1);

echo $out1 . PHP_EOL;
if (!empty($err1)) {
    echo "STDERR (Stage 1): " . $err1 . PHP_EOL;
}
if ($code1 !== 0) {
    die("X [FAIL] Stage 1 failed with exit code {$code1}" . PHP_EOL);
}
echo "  [PASS] Browser Journey Stage 1 passed with exit code 0." . PHP_EOL;

// -----------------------------------------------------------------------------
// 5. Runner Intermediate Action: Process Outbox Worker Jobs
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Processing Downstream Outbox Jobs to Learning Ledger ---" . PHP_EOL;
$batchResult = $outboxWorker->processBatch(20, 300);
echo "  [PASS] Outbox worker processed downstream jobs (succeeded: " . ($batchResult['succeeded'] ?? 0) . ")." . PHP_EOL;

// -----------------------------------------------------------------------------
// 6. Execute Browser Journey Stage 2: Student Dashboard -> Parent View -> Unlinked Denial
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Executing Headless Chrome Browser Journey (Stage 2: Dashboard & Parent Verification) ---" . PHP_EOL;

$cmd2 = 'node "' . $jsScript . '"'
    . ' --stage 2'
    . ' --admin-cookie "' . $adminCookie . '"'
    . ' --student-cookie "' . $studentCookie . '"'
    . ' --parent-cookie "' . $parentCookie . '"'
    . ' --unlinked-parent-cookie "' . $unparCookie . '"'
    . ' --parent-share-token "' . $shareToken . '"'
    . ' --lesson-id "' . $lessonId . '"'
    . ' --port 9232';

$p2 = proc_open($cmd2, $descriptors, $pipes2);
$out2 = stream_get_contents($pipes2[1]);
$err2 = stream_get_contents($pipes2[2]);
fclose($pipes2[0]); fclose($pipes2[1]); fclose($pipes2[2]);
$code2 = proc_close($p2);

echo $out2 . PHP_EOL;
if (!empty($err2)) {
    echo "STDERR (Stage 2): " . $err2 . PHP_EOL;
}
if ($code2 !== 0) {
    die("X [FAIL] Stage 2 failed with exit code {$code2}" . PHP_EOL);
}
echo "  [PASS] Browser Journey Stage 2 passed with exit code 0." . PHP_EOL;

// -----------------------------------------------------------------------------
// 7. Cleanup Test Fixtures & Final Invariants
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Post-Journey Cleanup & Final Invariant Check ---" . PHP_EOL;

$wpdb->delete($wpdb->prefix . 'cnm_parent_student_mappings', ['parent_id' => $parentId]);
$wpdb->delete($wpdb->prefix . 'cnm_entitlements', ['student_id' => $studentId]);
wp_delete_user($adminId);
wp_delete_user($studentId);
wp_delete_user($parentId);
wp_delete_user($unparId);

$s96ScorePost = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStatesPost = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Post = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

$invariantPostOk = (
    !empty($s96ScorePost) && (float)$s96ScorePost['score_obtained'] === 175.00 &&
    $s96ToolStatesPost === 17 &&
    !empty($s95Row24Post)
);

if ($invariantPostOk) {
    echo "  [PASS] Post-journey Invariants 100% verified (Student 96 score 167 at 175.00, 17 tool states; Student 95 row 24 intact)" . PHP_EOL;
} else {
    echo "  [FAIL] Post-journey Invariant violation detected!" . PHP_EOL;
    $code2 = 1;
}

if ($code2 === 0) {
    echo PHP_EOL . ">>> ALL BROWSER JOURNEY CONTROLS VERIFIED SUCCESSFULLY (EXIT CODE 0) <<<" . PHP_EOL;
    exit(0);
} else {
    echo PHP_EOL . ">>> BROWSER JOURNEY FAILED (EXIT CODE {$code2}) <<<" . PHP_EOL;
    exit($code2);
}
