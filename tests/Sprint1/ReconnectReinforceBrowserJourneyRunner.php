<?php
declare(strict_types=1);

/**
 * Reconnect -> Reinforce Real Browser Application Controls Journey Runner
 * 
 * Verifies the complete 5-step curriculum-to-practice progression via Headless Chrome CDP:
 * 1. Admin UI: publishes concept lesson, PDF, checkpoint, and practice crosslink.
 * 2. Student UI: plays fixture video, leaves to dashboard, resumes from saved position.
 * 3. Student UI: completes video crossing 80% threshold, answers and submits checkpoint (100% score).
 * 4. Student UI: clicks practice recommendation; verified protected (HTTP 403) without REINFORCE access.
 * 5. Entitled Student UI: practice link opens cleanly after authorized entitlement grant.
 * 6. Student Dashboard UI: displays resulting academic evidence and recent journey events.
 * 7. Linked Parent UI: displays permitted academic progress; sensitive reflections strictly redacted.
 * 8. Unlinked Parent UI: receives access denial (HTTP 403).
 * 9. Historical invariants 100% preserved throughout.
 */

define('WP_USE_THEMES', false);
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

echo "====================================================================" . PHP_EOL;
echo "  RECONNECT -> REINFORCE REAL BROWSER APPLICATION CONTROLS JOURNEY  " . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// 1. Invariant Pre-check
// -----------------------------------------------------------------------------
$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

if (empty($s96Score) || (float)$s96Score['score_obtained'] !== 175.00 || $s96ToolStates !== 17 || empty($s95Row24)) {
    die("FATAL: Invariant pre-check failed. Aborting." . PHP_EOL);
}
echo "  [PASS] Pre-test Invariants verified (Student 96 score 167 at 175.00, 17 tool states; Student 95 row 24 intact)" . PHP_EOL;

// -----------------------------------------------------------------------------
// 2. Setup Disposable Fixtures (Users, Courses, Lessons, PDF)
// -----------------------------------------------------------------------------
$container = \CNM\Dashboard\App\Container::getInstance();
$entRepo = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$courseRepo = $container->make(\CNM\Dashboard\Database\CourseRepository::class);
$outboxWorker = $container->make(\CNM\Dashboard\Services\OutboxWorkerService::class);

$uidSuffix = substr(md5(uniqid('rec_brw', true)), 0, 8);

// Admin User
$adminUname = 'adm_rec_' . $uidSuffix;
$adminId = wp_create_user($adminUname, 'AdminPass123!', $adminUname . '@test.local');
$adminUser = new WP_User($adminId);
$adminUser->set_role('administrator');

// Entitled Student (Initially has ONLY 'reconnect' entitlement, NOT 'reinforce')
$studUname = 'stu_rec_' . $uidSuffix;
$studentId = wp_create_user($studUname, 'StudentPass123!', $studUname . '@test.local');
$studentUser = new WP_User($studentId);
$studentUser->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'admin_grant', 'is_unlimited' => true]);
$entRepo->grantEntitlement($studentId, 'refocus', ['source' => 'admin_grant', 'is_unlimited' => true]);

// Parent User mapped to Student
$parentUname = 'par_rec_' . $uidSuffix;
$parentId = wp_create_user($parentUname, 'ParentPass123!', $parentUname . '@test.local');
$parentUser = new WP_User($parentId);
$parentUser->set_role('parent');

$shareToken = 'shr_tok_' . $uidSuffix;
$wpdb->insert("{$wpdb->prefix}cnm_parent_student_mappings", [
    'parent_id'         => $parentId,
    'student_id'        => $studentId,
    'relationship_type' => 'Parent',
    'share_token'       => $shareToken,
    'created_at'        => current_time('mysql'),
]);

// Unlinked Parent User
$unparUname = 'unpar_rec_' . $uidSuffix;
$unparId = wp_create_user($unparUname, 'ParentPass123!', $unparUname . '@test.local');
$unparUser = new WP_User($unparId);
$unparUser->set_role('parent');

echo "  [PASS] Created test users: Admin #{$adminId}, Student #{$studentId}, Parent #{$parentId}, Unlinked Parent #{$unparId}" . PHP_EOL;

// Setup Protected PDF File
$storageDir = dirname(ABSPATH) . '/protected_resources';
if (!is_dir($storageDir)) {
    mkdir($storageDir, 0755, true);
}
$pdfFilename = "res_rec_{$studentId}_{$uidSuffix}.pdf";
$pdfPath = $storageDir . '/' . $pdfFilename;
file_put_contents($pdfPath, "%PDF-1.4\n% Real Browser Journey Test Worksheet for Newton's Laws\n%%EOF");

// Create RECONNECT Concept Course, Section, and Lesson
$reconnectCourseId = $courseRepo->createCourse([
    'title'        => "Physics Foundations: Mechanics [RECONNECT {$uidSuffix}]",
    'slug'         => "reconnect-mechanics-{$uidSuffix}",
    'product_code' => 'reconnect',
    'status'       => 'published',
    'created_by'   => $adminId,
]);

$reconnectSecId = $courseRepo->createSection([
    'course_id'   => $reconnectCourseId,
    'title'       => 'Laws of Motion Core Theory',
    'sort_order'  => 1,
]);

$conceptLessonId = $courseRepo->createLesson([
    'course_id'        => $reconnectCourseId,
    'section_id'       => $reconnectSecId,
    'title'            => "Newton's Laws & Free Body Diagrams [{$uidSuffix}]",
    'slug'             => "newtons-laws-core-{$uidSuffix}",
    'media_reference'  => 'sample_lecture.mp4',
    'duration_seconds' => 87,
    'status'           => 'published',
    'sort_order'       => 1,
    'subject_id'       => 2, // Physics
    'topic_id'         => 2, // Mechanics
    'sub_topic_id'     => 3, // Kinematics
]);

// Attach PDF metadata to concept lesson
$courseRepo->saveLessonMeta($conceptLessonId, [
    'subject_id'        => 2,
    'topic_id'          => 2,
    'sub_topic_id'      => 3,
    'resource_filename' => $pdfFilename,
    'resource_title'    => "Newton's Laws Reference Worksheet",
    'resource_filesize' => filesize($pdfPath),
]);

// Create REINFORCE Practice Course, Section, and Lesson
$reinforceCourseId = $courseRepo->createCourse([
    'title'        => "Advanced Physics Problem Solving [REINFORCE {$uidSuffix}]",
    'slug'         => "reinforce-mechanics-{$uidSuffix}",
    'product_code' => 'reinforce',
    'status'       => 'published',
    'created_by'   => $adminId,
]);

$reinforceSecId = $courseRepo->createSection([
    'course_id'   => $reinforceCourseId,
    'title'       => 'Mechanics Worked Solutions & Practice',
    'sort_order'  => 1,
]);

$practiceLessonId = $courseRepo->createLesson([
    'course_id'        => $reinforceCourseId,
    'section_id'       => $reinforceSecId,
    'title'            => "Newton's Laws Practice Problems [{$uidSuffix}]",
    'slug'             => "newtons-laws-practice-{$uidSuffix}",
    'media_reference'  => 'sample_lecture.mp4',
    'duration_seconds' => 87,
    'status'           => 'published',
    'sort_order'       => 1,
    'subject_id'       => 2,
    'topic_id'         => 2,
    'sub_topic_id'     => 3,
]);

// Seed Private Student Reflection Journal for Parent Redaction Verification
$wpdb->insert("{$wpdb->prefix}cnm_brain_dumps", [
    'student_id'      => $studentId,
    'reflection'      => 'Confidential student journal: feeling severe exam anxiety about mechanics.',
    'reflection_text' => 'Confidential student journal: feeling severe exam anxiety about mechanics.',
    'stress_level'    => 'High',
    'logged_at'       => current_time('mysql'),
]);

echo "  [PASS] Created fixtures: RECONNECT Course #{$reconnectCourseId}, Lesson #{$conceptLessonId}; REINFORCE Course #{$reinforceCourseId}, Lesson #{$practiceLessonId}" . PHP_EOL;

// -----------------------------------------------------------------------------
// 3. Generate Auth Cookies
// -----------------------------------------------------------------------------
$adminCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($adminId, time() + 3600, 'logged_in');
$studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
$parentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');
$unparCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($unparId, time() + 3600, 'logged_in');

$jsScript = __DIR__ . '/ReconnectReinforceBrowserJourneyTest.js';

// -----------------------------------------------------------------------------
// 4. Execute Browser Journey Stage 1:
//    Admin Authoring -> Student Playback/Resume/Complete -> Checkpoint 100% -> Practice Click (Protected)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Executing Headless Chrome Browser Journey (Stage 1) ---" . PHP_EOL;

$cmd1 = 'node "' . $jsScript . '"'
    . ' --stage 1'
    . ' --admin-cookie "' . $adminCookie . '"'
    . ' --student-cookie "' . $studentCookie . '"'
    . ' --course-id "' . $reconnectCourseId . '"'
    . ' --concept-lesson-id "' . $conceptLessonId . '"'
    . ' --practice-course-id "' . $reinforceCourseId . '"'
    . ' --practice-lesson-id "' . $practiceLessonId . '"'
    . ' --port 9231';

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
// 5. Runner Intermediate Action:
//    Grant REINFORCE Entitlement to Student & Process Downstream Outbox Jobs
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Granting Authorized Test Entitlement & Processing Outbox ---" . PHP_EOL;

// Grant student the REINFORCE entitlement
$entRepo->grantEntitlement($studentId, 'reinforce', [
    'source'       => 'test_admission',
    'is_unlimited' => true,
]);
echo "  [PASS] Granted student #{$studentId} active REINFORCE entitlement." . PHP_EOL;

// Process outbox worker jobs to dispatch Journey ledger events
$batchResult = $outboxWorker->processBatch(10, 300);
echo "  [PASS] Outbox worker processed downstream jobs (succeeded: " . ($batchResult['succeeded'] ?? 0) . ")." . PHP_EOL;

// -----------------------------------------------------------------------------
// 6. Execute Browser Journey Stage 2:
//    Entitled Practice Open -> Student Dashboard Evidence -> Linked Parent View -> Unlinked Denial
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Executing Headless Chrome Browser Journey (Stage 2) ---" . PHP_EOL;

$cmd2 = 'node "' . $jsScript . '"'
    . ' --stage 2'
    . ' --student-cookie "' . $studentCookie . '"'
    . ' --parent-cookie "' . $parentCookie . '"'
    . ' --unlinked-parent-cookie "' . $unparCookie . '"'
    . ' --parent-share-token "' . $shareToken . '"'
    . ' --concept-lesson-id "' . $conceptLessonId . '"'
    . ' --practice-lesson-id "' . $practiceLessonId . '"'
    . ' --port 9231';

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
// 7. Cleanup Disposable Test Fixtures
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Cleaning Up Disposable Test Fixtures ---" . PHP_EOL;

$chkId = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}cnm_checkpoints WHERE lesson_id = %d", $conceptLessonId));
if ($chkId > 0) {
    $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['checkpoint_id' => $chkId]);
    $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_questions", ['checkpoint_id' => $chkId]);
    $wpdb->delete("{$wpdb->prefix}cnm_checkpoints", ['id' => $chkId]);
}

$courseRepo->deleteLesson($conceptLessonId);
delete_option("cnm_lesson_meta_{$conceptLessonId}");

$courseRepo->deleteLesson($practiceLessonId);
delete_option("cnm_lesson_meta_{$practiceLessonId}");

$courseRepo->deleteCourse($reconnectCourseId);
$courseRepo->deleteCourse($reinforceCourseId);

$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_lecture_progress", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_learning_ledger", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_brain_dumps", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['student_id' => $studentId]);

if (file_exists($pdfPath)) {
    unlink($pdfPath);
}

wp_delete_user($adminId);
wp_delete_user($studentId);
wp_delete_user($parentId);
wp_delete_user($unparId);

echo "  [PASS] Cleaned up disposable test users, courses, lessons, checkpoints, and files." . PHP_EOL;

// -----------------------------------------------------------------------------
// 8. Post-Invariant Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Post-Invariant Verification ---" . PHP_EOL;

$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$postS96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

if (empty($postS96Score) || (float)$postS96Score['score_obtained'] !== 175.00 || $postS96ToolStates !== 17 || empty($postS95Row24)) {
    die("FATAL: Post-test Invariant check failed!" . PHP_EOL);
}

echo "  [PASS] Student 96 score row 167 preserved at 175.00." . PHP_EOL;
echo "  [PASS] Student 96 tool states count preserved at exactly 17." . PHP_EOL;
echo "  [PASS] Student 95 tool state row 24 preserved intact." . PHP_EOL;

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  RECONNECT -> REINFORCE REAL BROWSER JOURNEY: ALL CHECKS PASSED!   " . PHP_EOL;
echo "====================================================================" . PHP_EOL;
exit(0);
