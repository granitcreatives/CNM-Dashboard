<?php
declare(strict_types=1);

/**
 * Phase C Real Browser Journey Verification Runner
 * Uses Headless Chrome CDP to verify:
 * 1. Admin UI: opens checkpoint modal on lesson, defines questions, choices, explanations, saves and publishes.
 * 2. Student UI: opens lesson player, answers question, clicks Save Progress, reloads page, verifies saved answers resumed.
 * 3. Student UI: answers remaining question, clicks Submit Checkpoint, verifies results panel, 100% score, passed status, detailed explanations, and retake button.
 * 4. Student UI: clicks Retake button, verifies interactive form resets under attempt_number = 2.
 * 5. Security: Unentitled student and anonymous user access denied.
 * 6. Invariants: Student 96 score 167, 17 tool states; Student 95 row 24 intact throughout.
 */

define('WP_USE_THEMES', false);
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

echo "====================================================================" . PHP_EOL;
echo "  CNM LMS SPRINT 1 PHASE C: REAL BROWSER CHECKPOINT JOURNEY         " . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// 1. Invariant Pre-check
$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

if (empty($s96Score) || $s96ToolStates !== 17 || empty($s95Row24)) {
    die("FATAL: Invariant pre-check failed. Aborting." . PHP_EOL);
}
echo "  [PASS] Pre-test Invariants verified (Student 96 score 167, 17 tool states; Student 95 row 24)" . PHP_EOL;

// 2. Setup Disposable Users & Course/Lesson Fixtures
$container = \CNM\Dashboard\App\Container::getInstance();
$entRepo = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$courseRepo = $container->make(\CNM\Dashboard\Database\CourseRepository::class);

$uidSuffix = substr(md5(uniqid('phc_brw', true)), 0, 8);

// Admin User
$adminUname = 'adm_' . $uidSuffix;
$adminId = wp_create_user($adminUname, 'AdminPass123!', $adminUname . '@test.local');
$adminUser = new WP_User($adminId);
$adminUser->set_role('administrator');

// Entitled Student
$studUname = 'stu_' . $uidSuffix;
$studentId = wp_create_user($studUname, 'StudentPass123!', $studUname . '@test.local');
$studentUser = new WP_User($studentId);
$studentUser->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'admin_grant', 'is_unlimited' => true]);
$entRepo->grantEntitlement($studentId, 'reinforce', ['source' => 'admin_grant', 'is_unlimited' => true]);

// Unentitled Student
$unentUname = 'unent_' . $uidSuffix;
$unentId = wp_create_user($unentUname, 'StudentPass123!', $unentUname . '@test.local');
$unentUser = new WP_User($unentId);
$unentUser->set_role('student');
update_user_meta($unentId, 'cnm_onboarding_completed', 1);

echo "  [PASS] Created disposable users (Admin #{$adminId}, Entitled Student #{$studentId}, Unentitled Student #{$unentId})" . PHP_EOL;

// Create disposable course, section, and lesson
$courseId = $courseRepo->createCourse([
    'title'        => 'Real Gas Masterclass ' . $uidSuffix,
    'slug'         => 'real-gas-masterclass-' . $uidSuffix,
    'product_code' => 'reconnect',
    'status'       => 'published',
    'created_by'   => $adminId,
]);

$sectionId = $courseRepo->createSection([
    'course_id'   => $courseId,
    'title'       => 'Equation of State Foundations ' . $uidSuffix,
    'sort_order'  => 1,
]);

$lessonId = $courseRepo->createLesson([
    'course_id'        => $courseId,
    'section_id'       => $sectionId,
    'title'            => 'Van der Waals Constants & Critical Behavior ' . $uidSuffix,
    'slug'             => 'van-der-waals-critical-' . $uidSuffix,
    'media_reference'  => 'sample_lecture.mp4',
    'duration_seconds' => 300,
    'status'           => 'published',
    'sort_order'       => 1,
    'subject_id'       => 3,
    'topic_id'         => 3,
    'sub_topic_id'     => 5,
]);

echo "  [PASS] Created disposable course #{$courseId}, section #{$sectionId}, lesson #{$lessonId}" . PHP_EOL;

// 3. Generate Auth Cookies
$adminCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($adminId, time() + 3600, 'logged_in');
$studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
$unentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($unentId, time() + 3600, 'logged_in');

// 4. Execute CDP Real Browser Journey
echo PHP_EOL . "--- Executing Headless Chrome Phase C Admin & Student Checkpoint Journey ---" . PHP_EOL;
$jsScript = __DIR__ . '/PhaseCCheckpointBrowserJourneyTest.js';
$cmd = 'node "' . $jsScript . '"'
    . ' --admin-cookie "' . $adminCookie . '"'
    . ' --student-cookie "' . $studentCookie . '"'
    . ' --unentitled-cookie "' . $unentCookie . '"'
    . ' --course-id "' . $courseId . '"'
    . ' --lesson-id "' . $lessonId . '"';

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];
$process = proc_open($cmd, $descriptors, $pipes);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[0]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);

echo $stdout . PHP_EOL;
if ($stderr) {
    echo "STDERR: " . $stderr . PHP_EOL;
}

if ($exitCode !== 0) {
    echo "X [FAIL] Headless Chrome test failed with exit code {$exitCode}" . PHP_EOL;
} else {
    echo "  [PASS] Headless Chrome Phase C real browser checkpoint journey completed with exit code 0" . PHP_EOL;
}

// 5. Cleanup Disposable Fixtures
echo PHP_EOL . "--- Cleaning Up Disposable Test Fixtures ---" . PHP_EOL;

$chkId = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}cnm_checkpoints WHERE lesson_id = %d", $lessonId));
if ($chkId > 0) {
    $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['checkpoint_id' => $chkId]);
    $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_questions", ['checkpoint_id' => $chkId]);
    $wpdb->delete("{$wpdb->prefix}cnm_checkpoints", ['id' => $chkId]);
}
$courseRepo->deleteCourse((int) $courseId);

$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlement_audit_log", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_lecture_progress", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_learning_ledger", ['student_id' => $studentId]);
wp_delete_user($adminId);
wp_delete_user($studentId);
wp_delete_user($unentId);

echo "  [PASS] Cleaned up disposable users, checkpoints, attempts, and course." . PHP_EOL;

// 6. Verify Post-Test Invariants
$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$postS96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

if ($postS96Score['score_obtained'] !== $s96Score['score_obtained'] || $postS96ToolStates !== 17 || $postS95Row24['updated_at'] !== $s95Row24['updated_at']) {
    die("FATAL: Invariant post-check failed!" . PHP_EOL);
}

echo "  [PASS] Final Invariants 100% verified intact." . PHP_EOL;

if ($exitCode !== 0) {
    exit(1);
}

echo "====================================================================" . PHP_EOL;
echo "  PHASE C REAL BROWSER JOURNEY: ALL CHECKS PASSED!                  " . PHP_EOL;
echo "====================================================================" . PHP_EOL;
exit(0);
