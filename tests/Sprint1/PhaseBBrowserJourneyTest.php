<?php
declare(strict_types=1);

/**
 * Phase B Real Browser Journey Verification Runner
 * Uses Headless Chrome CDP to verify:
 * 1. Admin Curriculum Management UI (Course -> Section -> Lesson -> Academic Taxonomy -> Protected PDF Upload -> Cross-link)
 * 2. Student Learning Journey (Catalogue -> Course Outline -> Lesson Player -> Protected PDF View & Download)
 * 3. Security Boundary Verification (Unentitled student 403, Anonymous 401/redirect)
 * 4. Pre & Post Invariant Preservation
 */

define('WP_USE_THEMES', false);
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

echo "====================================================================" . PHP_EOL;
echo "  CNM LMS SPRINT 1 PHASE B: REAL BROWSER ADMIN & STUDENT JOURNEY   " . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// 1. Invariant Pre-check
$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

if (empty($s96Score) || $s96ToolStates !== 17 || empty($s95Row24)) {
    die("FATAL: Invariant pre-check failed. Aborting." . PHP_EOL);
}
echo "  [PASS] Pre-test Invariants verified (Student 96 score 167, 17 tool states; Student 95 row 24)" . PHP_EOL;

// 2. Setup Disposable Users & Entitlements
$container = \CNM\Dashboard\App\Container::getInstance();
$entRepo = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$courseRepo = $container->make(\CNM\Dashboard\Database\CourseRepository::class);

$uidSuffix = substr(md5(uniqid('phb', true)), 0, 8);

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

// 3. Create Sample PDF Fixtures for Admin Upload & Replacement
$fixtureDir = __DIR__ . '/fixtures';
if (!is_dir($fixtureDir)) {
    mkdir($fixtureDir, 0777, true);
}
$samplePdfPath = $fixtureDir . '/sample_browser_notes_' . $uidSuffix . '.pdf';
$pdfContent = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /Resources <<>> /MediaBox [0 0 612 792] /Contents 4 0 R >>\nendobj\n4 0 obj\n<< /Length 55 >>\nstream\nBT /F1 12 Tf 72 712 Td (CNM Phase B Real Browser Test Notes) Tj ET\nendstream\nendobj\nxref\n0 5\n0000000000 65535 f \n0000000015 00000 n \n0000000068 00000 n \n0000000125 00000 n \n0000000228 00000 n \ntrailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n333\n%%EOF";
file_put_contents($samplePdfPath, $pdfContent);

$replacementPdfPath = $fixtureDir . '/sample_replacement_notes_' . $uidSuffix . '.pdf';
$replContent = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /Resources <<>> /MediaBox [0 0 612 792] /Contents 4 0 R >>\nendobj\n4 0 obj\n<< /Length 60 >>\nstream\nBT /F1 12 Tf 72 712 Td (CNM Phase B Replacement Notes V2) Tj ET\nendstream\nendobj\nxref\n0 5\n0000000000 65535 f \n0000000015 00000 n \n0000000068 00000 n \n0000000125 00000 n \n0000000228 00000 n \ntrailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n338\n%%EOF";
file_put_contents($replacementPdfPath, $replContent);

echo "  [PASS] Created sample and replacement PDF fixtures for admin upload" . PHP_EOL;

// 4. Generate Auth Cookies
$adminCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($adminId, time() + 3600, 'logged_in');
$studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
$unentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($unentId, time() + 3600, 'logged_in');

// 5. Execute CDP Real Browser Journey
echo PHP_EOL . "--- Executing Headless Chrome Phase B Admin & Student Journey ---" . PHP_EOL;
$jsScript = __DIR__ . '/PhaseBBrowserJourneyTest.js';
$cmd = 'node "' . $jsScript . '"'
    . ' --admin-cookie "' . $adminCookie . '"'
    . ' --student-cookie "' . $studentCookie . '"'
    . ' --unentitled-cookie "' . $unentCookie . '"'
    . ' --pdf-file "' . $samplePdfPath . '"'
    . ' --pdf-replacement "' . $replacementPdfPath . '"';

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
    // Perform cleanup even on failure
} else {
    echo "  [PASS] Headless Chrome Phase B real browser journey completed with exit code 0" . PHP_EOL;
}

// 6. Cleanup Disposable Fixtures
echo PHP_EOL . "--- Cleaning Up Disposable Test Fixtures ---" . PHP_EOL;

// Find and delete courses created during this test run
$testCourses = $wpdb->get_results(
    "SELECT id FROM {$wpdb->prefix}cnm_courses WHERE title LIKE '%Real Gas Thermodynamics Masterclass%' OR title LIKE '%Advanced Real Gas Problem Solving%'",
    ARRAY_A
);
foreach ($testCourses as $c) {
    $courseRepo->deleteCourse((int) $c['id']);
}

// Clean up sample PDF fixtures
if (file_exists($samplePdfPath)) {
    @unlink($samplePdfPath);
}
if (file_exists($replacementPdfPath)) {
    @unlink($replacementPdfPath);
}

// Clean up users & entitlements
$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlement_audit_log", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_lecture_progress", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $studentId]);
wp_delete_user($adminId);
wp_delete_user($studentId);
wp_delete_user($unentId);

echo "  [PASS] Cleaned up disposable users and courses." . PHP_EOL;

// 7. Verify Post-Test Invariants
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
echo "  PHASE B REAL BROWSER JOURNEY: ALL CHECKS PASSED!                  " . PHP_EOL;
echo "====================================================================" . PHP_EOL;
exit(0);
