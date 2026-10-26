<?php
declare(strict_types=1);

/**
 * Sprint 1 / Phase 2: RECONNECT Learning Journey Browser Runner
 *
 * Drives real Headless Chrome CDP automation to execute the end-to-end user journey:
 * Learn catalogue -> Course outline -> Lesson player -> Checkpoint -> Updated Today hero card.
 * Captures 7 high-fidelity desktop and mobile screenshots into phase2_evidence.
 */

define('WP_USE_THEMES', false);
require_once dirname(dirname(__DIR__)) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;

global $wpdb;

echo "====================================================================" . PHP_EOL;
echo "  CNM STUDENT EXPERIENCE - PHASE 2: BROWSER JOURNEY RUNNER           " . PHP_EOL;
echo "====================================================================" . PHP_EOL . PHP_EOL;

// 1. Pre-Test Invariant Verification
echo "--- Section 1: Pre-Test Academic Invariant Verification ---" . PHP_EOL;
$tableScores = $wpdb->prefix . 'cnm_test_scores';
$s96Row167 = $wpdb->get_row("SELECT * FROM {$tableScores} WHERE score_id = 167 AND student_id = 96 LIMIT 1");
$tableTools = $wpdb->prefix . 'cnm_universal_tool_states';
$s96ToolsCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableTools} WHERE student_id = 96");

if (!$s96Row167 || (float)$s96Row167->score_obtained !== 175.00 || $s96ToolsCount !== 17) {
    die("FATAL: Invariant pre-check failed. Aborting." . PHP_EOL);
}
echo "  [PASS] Pre-test invariants verified (Student 96 score 167 at 175.00, 17 tool states intact)." . PHP_EOL;

// 2. Setup Disposable Entitled Student Fixture
echo PHP_EOL . "--- Section 2: Disposable Fixture Setup ---" . PHP_EOL;
$testTs = time();
$username = 'p2_browser_stu_' . $testTs . '_' . wp_rand(100, 999);
$studentId = wp_create_user($username, 'Password123!', $username . '@cnm-journey.test');

if (!$studentId || is_wp_error($studentId)) {
    die("FATAL: Failed to create disposable student. Aborting." . PHP_EOL);
}
$user = new WP_User($studentId);
$user->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);
update_user_meta($studentId, 'first_name', 'Aarav');

// Grant RECONNECT entitlement
$entRepo = cnm_app(EntitlementRepository::class);
$entRepo->grantEntitlement($studentId, 'reconnect', [
    'is_unlimited' => true,
    'source'       => 'founder_demo_phase2_browser',
    'actor_id'     => 1,
    'reason'       => 'Phase 2 automated browser testing',
]);

echo "  [PASS] Created disposable student ID: {$studentId} with active 'reconnect' entitlement." . PHP_EOL;

// Generate auth cookie
$authCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');

// Register shutdown cleanup
register_shutdown_function(function() use ($studentId, $tableScores, $tableTools) {
    global $wpdb;
    echo PHP_EOL . "--- Section 4: Teardown & Post-Test Invariant Verification ---" . PHP_EOL;
    $wpdb->delete($wpdb->prefix . 'cnm_lecture_progress', ['student_id' => $studentId]);
    $wpdb->delete($wpdb->prefix . 'cnm_checkpoint_attempts', ['student_id' => $studentId]);
    $wpdb->delete($wpdb->prefix . 'cnm_doubts', ['student_id' => $studentId]);
    delete_user_meta($studentId, 'cnm_lesson_note_436');
    wp_delete_user($studentId);

    $postS96Row = $wpdb->get_row("SELECT * FROM {$tableScores} WHERE score_id = 167 AND student_id = 96 LIMIT 1");
    $postS96Score = (float)($postS96Row->score_obtained ?? 0);
    $postS96ToolsCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableTools} WHERE student_id = 96");

    if ($postS96Score === 175.00 && $postS96ToolsCount === 17) {
        echo "  [PASS] Post-test invariants verified (Student 96 score 167 = 175.00, 17 tool states intact)." . PHP_EOL;
    } else {
        echo "X [FAIL] Post-test invariant violation! Score: {$postS96Score}, Tools: {$postS96ToolsCount}" . PHP_EOL;
    }
});

// 3. Launch Node Browser Test Script
echo PHP_EOL . "--- Section 3: Executing Chrome CDP Browser Journey ---" . PHP_EOL;
$evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\phase2_evidence';
$jsScript = __DIR__ . '/Phase2ReconnectJourneyBrowserTest.js';
$port = '9274';

$cmd = sprintf(
    'node %s --student-cookie %s --student-id %d --course-id 292 --lesson-id 436 --checkpoint-id 99 --site-url %s --evidence-dir %s --port %s',
    escapeshellarg($jsScript),
    escapeshellarg($authCookie),
    $studentId,
    escapeshellarg('http://cnm-student-dashboard.local'),
    escapeshellarg($evidenceDir),
    escapeshellarg($port)
);

$descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$proc = proc_open($cmd, $descriptors, $pipes);

if (!is_resource($proc)) {
    die("FATAL: Failed to execute node browser script." . PHP_EOL);
}

$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[0]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($proc);

echo $stdout . PHP_EOL;
if (!empty($stderr)) {
    echo "STDERR: " . $stderr . PHP_EOL;
}

if ($exitCode === 0) {
    echo "  [PASS] Browser Journey executed successfully with exit code 0." . PHP_EOL;
    
    // Copy screenshots to root artifact directory as well
    $rootDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9';
    $files = glob($evidenceDir . '/*.png');
    foreach ($files as $file) {
        $dest = $rootDir . '/' . basename($file);
        copy($file, $dest);
    }
    echo "  [PASS] Mirrored all " . count($files) . " screenshots to root artifact directory." . PHP_EOL;
} else {
    echo "X [FAIL] Browser Journey exited with error code {$exitCode}." . PHP_EOL;
    exit($exitCode);
}
