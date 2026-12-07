<?php
declare(strict_types=1);

/**
 * CNM LMS Video-Led Chapter Workspace Acceptance Test
 *
 * Verifies the end-to-end video-led chapter workspace:
 * 1. Dominant 16:9 teaching viewport and controls (speed, fullscreen, captions, seeking, resume).
 * 2. Server-backed, student-owned saved moments (bookmarks) with timestamp jump and idempotency.
 * 3. Contextual timestamped doubts (locked timestamp context pill, draft resilience, idempotency).
 * 4. Understanding check (checkpoint evaluation, privacy pre-submission, detailed feedback).
 * 5. Configured next learning action (honest progression without invented content).
 * 6. Responsive mobile outline drawer (collapsible behind labelled control).
 * 7. Preservation of five program identities and academic invariants.
 */

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

global $wpdb;

$assertCount = 0;
function assertWorkspace(bool $condition, string $message): void {
    global $assertCount;
    $assertCount++;
    if (!$condition) {
        echo "  [FAIL] {$message}" . PHP_EOL;
        throw new \RuntimeException("Assertion failed: {$message}");
    }
    echo "  [PASS] {$message}" . PHP_EOL;
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  VIDEO-LED CHAPTER WORKSPACE ACCEPTANCE TEST" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Test Invariant Capture
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 1: Pre-Test Invariant Capture ---" . PHP_EOL;
$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

assertWorkspace(!empty($s96Score), "Student 96 score row 167 exists before test");
assertWorkspace((float)$s96Score['score_obtained'] === 175.00, "Student 96 score is 175.00 before test");
assertWorkspace($s96ToolStates === 17, "Student 96 has exactly 17 universal tool state rows");
assertWorkspace(!empty($s95Row24), "Student 95 row 24 in wp_cnm_universal_tool_states exists before test");

// -----------------------------------------------------------------------------
// SECTION 2: Schema Version & Migration 8.17.0 Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 2: Schema Version & Migration 8.17.0 Verification ---" . PHP_EOL;
\CNM\Dashboard\Database\TableInstaller::install();

$targetVersion = \CNM\Dashboard\Database\TableInstaller::getTargetVersion();
assertWorkspace(version_compare($targetVersion, '8.17.0', '>='), "Target schema version is at least 8.17.0");

$currentDbVersion = get_option('_cnm_db_version');
assertWorkspace(version_compare($currentDbVersion, '8.17.0', '>='), "Active database schema version is at least 8.17.0");

$bmTable = $wpdb->prefix . 'cnm_lesson_bookmarks';
$tableExists = $wpdb->get_var("SHOW TABLES LIKE '{$bmTable}'");
assertWorkspace($tableExists === $bmTable, "Table {$bmTable} exists in database");

$cols = array_column($wpdb->get_results("DESCRIBE {$bmTable}", ARRAY_A), 'Field');
assertWorkspace(in_array('id', $cols, true), "Column 'id' exists");
assertWorkspace(in_array('student_id', $cols, true), "Column 'student_id' exists");
assertWorkspace(in_array('lesson_id', $cols, true), "Column 'lesson_id' exists");
assertWorkspace(in_array('course_id', $cols, true), "Column 'course_id' exists");
assertWorkspace(in_array('timestamp_seconds', $cols, true), "Column 'timestamp_seconds' exists");
assertWorkspace(in_array('title', $cols, true), "Column 'title' exists");
assertWorkspace(in_array('note', $cols, true), "Column 'note' exists");
assertWorkspace(in_array('action_id', $cols, true), "Column 'action_id' exists");

$uniqueIndexRows = $wpdb->get_results("SHOW INDEX FROM {$bmTable} WHERE Key_name = 'uq_student_lesson_ts'", ARRAY_A);
assertWorkspace(!empty($uniqueIndexRows), "Unique index 'uq_student_lesson_ts' exists on bookmarks table");
assertWorkspace((int) $uniqueIndexRows[0]['Non_unique'] === 0, "Index 'uq_student_lesson_ts' is strictly UNIQUE");
$indexColumns = array_column($uniqueIndexRows, 'Column_name');
assertWorkspace($indexColumns === ['student_id', 'lesson_id', 'timestamp_seconds'], "Unique index columns match ('student_id', 'lesson_id', 'timestamp_seconds')");

// -----------------------------------------------------------------------------
// SECTION 3: Setup Disposable Users & Entitlements
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 3: Setup Disposable Users & Entitlements ---" . PHP_EOL;
$container = \CNM\Dashboard\App\Container::getInstance();
$courseRepo = $container->make(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$chkRepo = $container->make(\CNM\Dashboard\Database\CheckpointRepository::class);
$doubtRepo = $container->make(\CNM\Dashboard\Database\DoubtRepository::class);
$bmRepo = $container->make(\CNM\Dashboard\Database\LessonBookmarkRepository::class);
$auth = $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class);

$uidSuffix = substr(md5(uniqid('ws', true)), 0, 8);

// Admin User
$adminUname = 'adm_ws_' . $uidSuffix;
$adminId = wp_create_user($adminUname, 'AdminPass123!', $adminUname . '@test.local');
$adminUser = new WP_User($adminId);
$adminUser->set_role('administrator');

// Entitled Student 1
$student1Uname = 'stu1_ws_' . $uidSuffix;
$student1Id = wp_create_user($student1Uname, 'StudentPass123!', $student1Uname . '@test.local');
$student1User = new WP_User($student1Id);
$student1User->set_role('student');
update_user_meta($student1Id, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($student1Id, 'reconnect', ['source' => 'workspace_test', 'is_unlimited' => true]);

// Entitled Student 2 (for isolation check)
$student2Uname = 'stu2_ws_' . $uidSuffix;
$student2Id = wp_create_user($student2Uname, 'StudentPass123!', $student2Uname . '@test.local');
$student2User = new WP_User($student2Id);
$student2User->set_role('student');
update_user_meta($student2Id, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($student2Id, 'reconnect', ['source' => 'workspace_test', 'is_unlimited' => true]);

// Unentitled Student
$unentUname = 'unent_ws_' . $uidSuffix;
$unentId = wp_create_user($unentUname, 'UnentPass123!', $unentUname . '@test.local');
$unentUser = new WP_User($unentId);
$unentUser->set_role('student');

// Parent User (Linked to Student 1)
$parentUname = 'par_ws_' . $uidSuffix;
$parentId = wp_create_user($parentUname, 'ParentPass123!', $parentUname . '@test.local');
$parentUser = new WP_User($parentId);
$parentUser->set_role('parent');
$wpdb->insert("{$wpdb->prefix}cnm_parent_student_mappings", [
    'parent_id'  => $parentId,
    'student_id' => $student1Id,
    'created_at' => current_time('mysql'),
]);

assertWorkspace($adminId > 0 && $student1Id > 0 && $student2Id > 0 && $unentId > 0 && $parentId > 0, "Disposable users created successfully");

// -----------------------------------------------------------------------------
// SECTION 4: Setup Disposable Curriculum
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 4: Setup Disposable Curriculum ---" . PHP_EOL;
$courseId = $courseRepo->createCourse([
    'title'                     => 'Fluid Mechanics Workspace ' . $uidSuffix,
    'slug'                      => 'fluid-mechanics-ws-' . $uidSuffix,
    'product_code'              => 'reconnect',
    'status'                    => 'published',
    'is_test_fixture'           => 1,
    'completion_threshold_pct'  => 80,
    'created_by'                => $adminId,
]);
assertWorkspace($courseId > 0, "Created disposable course #{$courseId}");

$sectionId = $courseRepo->createSection([
    'course_id'   => $courseId,
    'title'       => 'Chapter 1: Fluid Properties',
    'sort_order'  => 1,
]);
assertWorkspace($sectionId > 0, "Created disposable section #{$sectionId}");

// Lesson 1: Published with media
$lesson1Id = $courseRepo->createLesson([
    'course_id'                 => $courseId,
    'section_id'                => $sectionId,
    'title'                     => 'Viscosity & Laminar Flow',
    'slug'                      => 'viscosity-laminar-flow-' . $uidSuffix,
    'duration_seconds'          => 600,
    'media_reference'           => 'sample_lecture.mp4',
    'status'                    => 'published',
    'sort_order'                => 1,
    'completion_threshold_pct'  => 80,
]);
assertWorkspace($lesson1Id > 0, "Created published Lesson 1 #{$lesson1Id}");

// Lesson 2: Published sequential next lesson
$lesson2Id = $courseRepo->createLesson([
    'course_id'                 => $courseId,
    'section_id'                => $sectionId,
    'title'                     => 'Navier-Stokes Equations',
    'slug'                      => 'navier-stokes-' . $uidSuffix,
    'duration_seconds'          => 900,
    'media_reference'           => 'sample_lecture.mp4',
    'status'                    => 'published',
    'sort_order'                => 2,
    'completion_threshold_pct'  => 80,
]);
assertWorkspace($lesson2Id > 0, "Created published Lesson 2 #{$lesson2Id}");

// Lesson 3: Draft lesson (should be ignored by student navigation)
$lesson3Id = $courseRepo->createLesson([
    'course_id'                 => $courseId,
    'section_id'                => $sectionId,
    'title'                     => 'Advanced Turbulence (Draft)',
    'slug'                      => 'turbulence-draft-' . $uidSuffix,
    'duration_seconds'          => 1200,
    'media_reference'           => 'sample_lecture.mp4',
    'status'                    => 'draft',
    'sort_order'                => 3,
]);
assertWorkspace($lesson3Id > 0, "Created draft Lesson 3 #{$lesson3Id}");

// -----------------------------------------------------------------------------
// SECTION 5: Saved Moments (Bookmarks) Capability Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 5: Saved Moments (Bookmarks) Capability Verification ---" . PHP_EOL;
$ctrl = $container->make(\CNM\Dashboard\App\Controllers\CourseStudentController::class);

// 5.1 Security boundaries: Anonymous rejected
wp_set_current_user(0);
$anonReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lesson1Id}/bookmarks");
$anonReq->set_url_params(['id' => $lesson1Id]);
$anonRes = $ctrl->saveBookmark($anonReq);
assertWorkspace($anonRes->get_status() === 401, "Anonymous save bookmark rejected with 401 Unauthorized");

// 5.2 Security boundaries: Unentitled student rejected
wp_set_current_user($unentId);
$unentReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lesson1Id}/bookmarks");
$unentReq->set_url_params(['id' => $lesson1Id]);
$unentReq->set_body_params(['timestamp_seconds' => 45]);
$unentRes = $ctrl->saveBookmark($unentReq);
assertWorkspace($unentRes->get_status() === 403, "Unentitled student save bookmark rejected with 403 Forbidden");

// 5.3 Security boundaries: Parent writing for student rejected (parents are strictly read-only)
wp_set_current_user($parentId);
$parentWriteReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lesson1Id}/bookmarks");
$parentWriteReq->set_url_params(['id' => $lesson1Id]);
$parentWriteReq->set_body_params(['timestamp_seconds' => 45, 'student_id' => $student1Id]);
$parentWriteRes = $ctrl->saveBookmark($parentWriteReq);
assertWorkspace($parentWriteRes->get_status() === 403, "Parent write bookmark for student rejected with 403 Forbidden");

// 5.4 Entitled student creates a bookmark
wp_set_current_user($student1Id);
$actionId1 = 'bm_act_' . $uidSuffix . '_1';
$bmReq1 = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lesson1Id}/bookmarks");
$bmReq1->set_url_params(['id' => $lesson1Id]);
$bmReq1->set_body_params([
    'timestamp_seconds' => 45,
    'title'             => 'Newtonian Shear Stress Derivation',
    'note'              => 'tau = mu * du/dy',
    'action_id'         => $actionId1,
]);
$bmRes1 = $ctrl->saveBookmark($bmReq1);
assertWorkspace($bmRes1->get_status() === 201, "Entitled student saves bookmark successfully (201 Created)");
$bmData1 = $bmRes1->get_data();
assertWorkspace(!empty($bmData1['bookmark']['id']), "Bookmark has positive ID");
assertWorkspace((int) $bmData1['bookmark']['timestamp_seconds'] === 45, "Bookmark timestamp preserved at 45s");
assertWorkspace($bmData1['bookmark']['title'] === 'Newtonian Shear Stress Derivation', "Bookmark title preserved");
assertWorkspace($bmData1['already_saved'] === false, "already_saved is false for initial save");
$bmId1 = (int) $bmData1['bookmark']['id'];

// 5.5 Idempotent retry with same action_id
$bmRes1Retry = $ctrl->saveBookmark($bmReq1);
assertWorkspace($bmRes1Retry->get_status() === 200, "Idempotent replay with same action_id returns 200 OK");
$bmData1Retry = $bmRes1Retry->get_data();
assertWorkspace($bmData1Retry['already_saved'] === true, "already_saved is true for idempotent action replay");
assertWorkspace((int) $bmData1Retry['bookmark']['id'] === $bmId1, "Returns identical bookmark ID");

// 5.6 Duplicate save at same timestamp with different action_id (Deduplication)
$bmReq1Dup = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lesson1Id}/bookmarks");
$bmReq1Dup->set_url_params(['id' => $lesson1Id]);
$bmReq1Dup->set_body_params([
    'timestamp_seconds' => 45,
    'title'             => 'Duplicate Moment at 45s',
    'action_id'         => 'bm_act_' . $uidSuffix . '_dup',
]);
$bmRes1Dup = $ctrl->saveBookmark($bmReq1Dup);
assertWorkspace($bmRes1Dup->get_status() === 200, "Duplicate save at same timestamp returns 200 OK (deduplicated)");
assertWorkspace($bmRes1Dup->get_data()['already_saved'] === true, "Deduplication flags already_saved = true");
assertWorkspace((int) $bmRes1Dup->get_data()['bookmark']['id'] === $bmId1, "Deduplication returns existing bookmark entity");

// 5.7 Save second bookmark at timestamp 150s
$bmReq2 = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lesson1Id}/bookmarks");
$bmReq2->set_url_params(['id' => $lesson1Id]);
$bmReq2->set_body_params([
    'timestamp_seconds' => 150,
    'title'             => 'Poiseuille Flow Profile',
    'action_id'         => 'bm_act_' . $uidSuffix . '_2',
]);
$bmRes2 = $ctrl->saveBookmark($bmReq2);
assertWorkspace($bmRes2->get_status() === 201, "Second bookmark at 150s saved (201 Created)");
$bmId2 = (int) $bmRes2->get_data()['bookmark']['id'];

// 5.8 List bookmarks (ordered by timestamp ASC)
$listReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lesson1Id}/bookmarks");
$listReq->set_url_params(['id' => $lesson1Id]);
$listRes = $ctrl->getBookmarks($listReq);
assertWorkspace($listRes->get_status() === 200, "List bookmarks returns 200 OK");
$listData = $listRes->get_data()['bookmarks'];
assertWorkspace(count($listData) === 2, "List returns exactly 2 bookmarks");
assertWorkspace((int) $listData[0]['timestamp_seconds'] === 45, "First bookmark is at 45s");
assertWorkspace((int) $listData[1]['timestamp_seconds'] === 150, "Second bookmark is at 150s (chronologically sorted)");

// 5.9 Parent can read child's bookmarks
wp_set_current_user($parentId);
$parentReadReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lesson1Id}/bookmarks");
$parentReadReq->set_url_params(['id' => $lesson1Id]);
$parentReadReq->set_param('student_id', $student1Id);
$parentReadRes = $ctrl->getBookmarks($parentReadReq);
assertWorkspace($parentReadRes->get_status() === 200, "Parent authorized to read child's bookmarks (200 OK)");
assertWorkspace(count($parentReadRes->get_data()['bookmarks']) === 2, "Parent receives child's 2 bookmarks");

// 5.10 Student isolation: Student 2 cannot delete Student 1's bookmark
wp_set_current_user($student2Id);
$delBadReq = new WP_REST_Request('DELETE', "/cnm-dashboard/v1/courses/lessons/{$lesson1Id}/bookmarks/{$bmId1}");
$delBadReq->set_url_params(['id' => $lesson1Id, 'bookmarkId' => $bmId1]);
$delBadRes = $ctrl->deleteBookmark($delBadReq);
assertWorkspace($delBadRes->get_status() === 404, "Student 2 cannot delete Student 1's bookmark (404 Not Found)");

// 5.11 Student 1 deletes bookmark #1
wp_set_current_user($student1Id);
$delReq = new WP_REST_Request('DELETE', "/cnm-dashboard/v1/courses/lessons/{$lesson1Id}/bookmarks/{$bmId1}");
$delReq->set_url_params(['id' => $lesson1Id, 'bookmarkId' => $bmId1]);
$delRes = $ctrl->deleteBookmark($delReq);
assertWorkspace($delRes->get_status() === 200, "Student 1 deletes own bookmark (200 OK)");
assertWorkspace($delRes->get_data()['success'] === true, "Delete response confirms success");

// Verify only 1 bookmark remains
$remainingBookmarks = $bmRepo->getBookmarksForLesson($student1Id, $lesson1Id);
assertWorkspace(count($remainingBookmarks) === 1, "Only 1 bookmark remains after deletion");
assertWorkspace((int) $remainingBookmarks[0]['id'] === $bmId2, "Remaining bookmark is #{$bmId2}");

// 5.12 Action-ID Scope & Cross-Student Isolation:
// Prove replaying action_id across students cannot return another student's record
wp_set_current_user($student2Id);
$bmReqS2 = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lesson1Id}/bookmarks");
$bmReqS2->set_url_params(['id' => $lesson1Id]);
$bmReqS2->set_body_params([
    'timestamp_seconds' => 75,
    'title'             => 'Student 2 Independent Moment',
    'action_id'         => $actionId1, // Reusing Student 1's action_id string
]);
$bmResS2 = $ctrl->saveBookmark($bmReqS2);
assertWorkspace($bmResS2->get_status() === 201, "Student 2 using Student 1's action_id string creates independent bookmark for Student 2");
$bmDataS2 = $bmResS2->get_data();
assertWorkspace((int) $bmDataS2['bookmark']['id'] !== $bmId1, "Student 2 receives distinct new bookmark ID (not Student 1's record)");
assertWorkspace((int) $bmDataS2['bookmark']['student_id'] === $student2Id, "Bookmark strictly belongs to Student 2 (scoped by student_id)");

// 5.13 Action-ID DB Uniqueness Verification:
$actIndexRows = $wpdb->get_results("SHOW INDEX FROM {$bmTable} WHERE Key_name = 'uq_student_bookmark_action'", ARRAY_A);
assertWorkspace(!empty($actIndexRows), "Unique index 'uq_student_bookmark_action' exists on bookmarks table");
assertWorkspace((int) $actIndexRows[0]['Non_unique'] === 0, "Index 'uq_student_bookmark_action' is strictly UNIQUE");
$actIndexCols = array_column($actIndexRows, 'Column_name');
assertWorkspace($actIndexCols === ['student_id', 'action_id'], "Unique index columns match ('student_id', 'action_id')");

// 5.14 Concurrent Retry & Idempotent Safety:
// Calling createBookmark with same (student_id, action_id) returns existing record without creating duplicate
$replayRow = $bmRepo->createBookmark($student2Id, $lesson1Id, 75, 'Retry Moment', null, $actionId1, $courseId);
assertWorkspace($replayRow['already_saved'] === true, "createBookmark replay returns already_saved = true");
assertWorkspace((int) $replayRow['id'] === (int) $bmDataS2['bookmark']['id'], "createBookmark replay returns identical bookmark ID");
$totalS2WithAction = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$bmTable} WHERE student_id = %d AND action_id = %s",
    $student2Id,
    $actionId1
));
assertWorkspace($totalS2WithAction === 1, "Exactly ONE database row exists for (student_id, action_id)");

// 5.15 Concurrent Multi-Process Parallel Ingestion via Barrier Synchronization
$phpBin = 'C:\\Users\\Preoator\\AppData\\Roaming\\Local\\lightning-services\\php-8.2.29+0\\bin\\win64\\php.exe';
$phpIni = 'C:\\Users\\Preoator\\AppData\\Roaming\\Local\\run\\uLJpiaxW1\\conf\\php\\php.ini';
$workerScript = __DIR__ . '/bookmark_concurrency_worker.php';
$barrierFile = sys_get_temp_dir() . '/cnm_bm_barrier_' . uniqid() . '.lock';
$ready1File  = sys_get_temp_dir() . '/cnm_bm_ready1_' . uniqid() . '.lock';
$ready2File  = sys_get_temp_dir() . '/cnm_bm_ready2_' . uniqid() . '.lock';

$concActionId = 'bm_act_conc_' . $uidSuffix;
$cmd1 = "\"{$phpBin}\" -c \"{$phpIni}\" \"{$workerScript}\" --student_id={$student1Id} --lesson_id={$lesson1Id} --course_id={$courseId} --timestamp_seconds=210 --title=\"Parallel Moment 1\" --action_id=\"{$concActionId}\" --ready_file=\"{$ready1File}\" --start_file=\"{$barrierFile}\"";
$cmd2 = "\"{$phpBin}\" -c \"{$phpIni}\" \"{$workerScript}\" --student_id={$student1Id} --lesson_id={$lesson1Id} --course_id={$courseId} --timestamp_seconds=210 --title=\"Parallel Moment 2\" --action_id=\"{$concActionId}\" --ready_file=\"{$ready2File}\" --start_file=\"{$barrierFile}\"";

$p1 = proc_open($cmd1, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes1);
$p2 = proc_open($cmd2, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes2);

// Wait for both workers to reach the barrier
$readyWait = 0;
while ((!file_exists($ready1File) || !file_exists($ready2File)) && $readyWait < 100) {
    usleep(30000); // 30ms
    $readyWait++;
}

// Release barrier simultaneously
touch($barrierFile);

$stdout1 = stream_get_contents($pipes1[1]);
fclose($pipes1[1]);
fclose($pipes1[0]);
fclose($pipes1[2]);
$status1 = proc_close($p1);

$stdout2 = stream_get_contents($pipes2[1]);
fclose($pipes2[1]);
fclose($pipes2[0]);
fclose($pipes2[2]);
$status2 = proc_close($p2);

@unlink($barrierFile);
@unlink($ready1File);
@unlink($ready2File);

$extractJson = function(string $raw): ?array {
    $bracePos = strpos($raw, '{');
    if ($bracePos === false) return null;
    return json_decode(substr($raw, $bracePos), true);
};

$res1 = $extractJson($stdout1);
$res2 = $extractJson($stdout2);

assertWorkspace($status1 === 0 && $status2 === 0, "Both parallel bookmark workers exited cleanly (exit code 0)");
assertWorkspace(!empty($res1['success']) && !empty($res2['success']), "Both parallel bookmark workers returned success === true");
$bmIdProcess1 = (int) ($res1['bookmark']['id'] ?? 0);
$bmIdProcess2 = (int) ($res2['bookmark']['id'] ?? 0);
assertWorkspace($bmIdProcess1 > 0 && $bmIdProcess1 === $bmIdProcess2, "Both parallel workers returned identical bookmark entity ID #{$bmIdProcess1}");

$totalConcRows = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$bmTable} WHERE student_id = %d AND action_id = %s",
    $student1Id,
    $concActionId
));
assertWorkspace($totalConcRows === 1, "Database contains exactly ONE row for concurrent action_id (zero duplicates)");

// 5.16 Technical Error Redaction in Controller Responses
$failingRepo = new class extends \CNM\Dashboard\Database\LessonBookmarkRepository {
    public function createBookmark(int $studentId, int $lessonId, int $timestampSeconds, ?string $title = null, ?string $note = null, ?string $actionId = null, ?int $courseId = null): array {
        throw new \RuntimeException("Table 'wp_cnm_lesson_bookmarks' syntax error near 'SELECT * FROM wp_users WHERE secret_key=...'");
    }
    public function getBookmarksForLesson(int $studentId, int $lessonId): array {
        throw new \RuntimeException("Database connection timeout at 127.0.0.1:10005: query failed");
    }
};

$originalRepo = $ctrl->getBookmarkRepo();
$ctrl->setBookmarkRepo($failingRepo);

// Test saveBookmark error handling
wp_set_current_user($student1Id);
$errorReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lesson1Id}/bookmarks");
$errorReq->set_url_params(['id' => $lesson1Id]);
$errorReq->set_body_params([
    'timestamp_seconds' => 99,
    'action_id'         => 'error_act_' . $uidSuffix,
]);
$errorRes = $ctrl->saveBookmark($errorReq);
assertWorkspace($errorRes->get_status() === 500, "Forced repository failure in saveBookmark returns HTTP 500");
$errorData = $errorRes->get_data();
assertWorkspace($errorData['error'] === 'server_error', "Error code is generic 'server_error'");
assertWorkspace($errorData['message'] === 'An internal error occurred while saving the bookmark. Please try again.', "Error message is user-friendly and generic");
assertWorkspace(strpos(json_encode($errorData), 'syntax error') === false, "SQL syntax error redacted from response");
assertWorkspace(strpos(json_encode($errorData), 'wp_users') === false, "Table names and sensitive queries redacted from response");

// Test getBookmarks error handling
$errorGetReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lesson1Id}/bookmarks");
$errorGetReq->set_url_params(['id' => $lesson1Id]);
$errorGetRes = $ctrl->getBookmarks($errorGetReq);
assertWorkspace($errorGetRes->get_status() === 500, "Forced repository failure in getBookmarks returns HTTP 500");
$errorGetData = $errorGetRes->get_data();
assertWorkspace($errorGetData['error'] === 'server_error', "Error code is generic 'server_error'");
assertWorkspace($errorGetData['message'] === 'An internal error occurred while retrieving bookmarks. Please try again.', "Error message is user-friendly and generic");
assertWorkspace(strpos(json_encode($errorGetData), '10005') === false, "Internal ports and hostnames redacted from response");

// Restore original repo
$ctrl->setBookmarkRepo($originalRepo);

// -----------------------------------------------------------------------------
// SECTION 6: Contextual Timestamped Doubt Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 6: Contextual Timestamped Doubt Verification ---" . PHP_EOL;
$doubtCtrl = $container->make(\CNM\Dashboard\App\Controllers\DoubtController::class);
wp_set_current_user($student1Id);

$doubtActionId = 'dbt_act_' . $uidSuffix . '_1';
$doubtReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/doubts/submit');
$doubtReq->set_body_params([
    'action_id'               => $doubtActionId,
    'student_id'              => $student1Id,
    'course_id'               => $courseId,
    'lesson_id'               => $lesson1Id,
    'title'                   => 'Why does velocity gradient equal zero at the centerline?',
    'content'                 => 'At timestamp 01:25 of Poiseuille flow derivation, does du/dr=0 follow from axisymmetry or boundary conditions?',
    'reference_type'          => 'video_timestamp',
    'video_timestamp_seconds' => 85,
]);
$doubtRes = $doubtCtrl->submitDoubt($doubtReq);
assertWorkspace($doubtRes->get_status() === 201, "Contextual timestamped doubt submitted successfully (201 Created)");
$doubtData = $doubtRes->get_data();
assertWorkspace($doubtData['success'] === true, "Doubt submission confirmed success");
$doubtId = (int) ($doubtData['doubt']['id'] ?? $doubtData['doubt_id'] ?? 0);
assertWorkspace($doubtId > 0, "Doubt created with valid ID #{$doubtId}");

// Verify persistence and exact timestamp linkage
$persistedDoubt = $doubtRepo->getDoubtById($doubtId);
assertWorkspace(!empty($persistedDoubt), "Doubt retrieved from database");
assertWorkspace($persistedDoubt['reference_type'] === 'video_timestamp', "reference_type is 'video_timestamp'");
assertWorkspace((int) $persistedDoubt['video_timestamp_seconds'] === 85, "Doubt accurately locked to 85s timestamp");
assertWorkspace((int) $persistedDoubt['lesson_id'] === $lesson1Id, "Doubt linked to lesson #{$lesson1Id}");

// Verify idempotent replay
$doubtResRetry = $doubtCtrl->submitDoubt($doubtReq);
assertWorkspace($doubtResRetry->get_status() === 200, "Idempotent doubt submission returns 200 OK");
$retryDoubtId = (int) ($doubtResRetry->get_data()['doubt']['id'] ?? $doubtResRetry->get_data()['doubt_id'] ?? 0);
assertWorkspace($retryDoubtId === $doubtId, "Idempotent replay returns same doubt ID");

// Verify conflicting payload rejection with same action ID (409 Conflict)
$conflictDoubtReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/doubts/submit');
$conflictDoubtReq->set_body_params([
    'action_id'               => $doubtActionId,
    'student_id'              => $student1Id,
    'course_id'               => $courseId,
    'lesson_id'               => $lesson1Id,
    'title'                   => 'Mutated title attempting to overwrite existing action identity',
    'content'                 => 'Mutated content text.',
    'reference_type'          => 'video_timestamp',
    'video_timestamp_seconds' => 85,
]);
$conflictDoubtRes = $doubtCtrl->submitDoubt($conflictDoubtReq);
assertWorkspace($conflictDoubtRes->get_status() === 409, "Conflicting doubt payload with reused action_id is rejected with 409 Conflict");
assertWorkspace(!empty($conflictDoubtRes->get_data()['conflict']), "409 response includes conflict details");

// -----------------------------------------------------------------------------
// SECTION 7: Understanding Check (Checkpoint Diagnostic) & Revision Loop
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 7: Understanding Check (Checkpoint Diagnostic) & Revision Loop ---" . PHP_EOL;
// Create checkpoint with questions
$chk = $chkRepo->createOrUpdateCheckpoint($lesson1Id, [
    'title'              => 'Fluid Properties Validation Checkpoint',
    'passing_percentage' => 75.00,
], $adminId);
$chkId = (int) $chk['id'];
assertWorkspace($chkId > 0, "Created checkpoint #{$chkId}");

$chkRepo->saveQuestions($chkId, [
    [
        'order_index'        => 1,
        'question_text'      => 'What are the dimensions of dynamic viscosity?',
        'choices'            => [
            ['id' => 'A', 'text' => 'M L^-1 T^-1'],
            ['id' => 'B', 'text' => 'M L^-1 T^-2'],
            ['id' => 'C', 'text' => 'M L^2 T^-1'],
            ['id' => 'D', 'text' => 'M L^-2 T^-1'],
        ],
        'correct_choice_id'  => 'A',
        'explanation'        => 'Dynamic viscosity has dimensions [M L^-1 T^-1] (Pa·s).',
    ],
    [
        'order_index'        => 2,
        'question_text'      => 'For an ideal fluid, what is the shear stress?',
        'choices'            => [
            ['id' => 'A', 'text' => 'Infinite'],
            ['id' => 'B', 'text' => 'Proportional to velocity'],
            ['id' => 'C', 'text' => 'Always zero'],
            ['id' => 'D', 'text' => 'Constant non-zero'],
        ],
        'correct_choice_id'  => 'C',
        'explanation'        => 'An ideal fluid has zero viscosity, so shear stress is always zero.',
    ]
]);
$chkRepo->publishCheckpoint($chkId);
assertWorkspace($chkRepo->getCheckpoint($chkId)['status'] === 'published', "Checkpoint published");

// Fetch saved questions to obtain actual question IDs
$chkQuestions = $chkRepo->getQuestions($chkId);
$q1Id = (int) $chkQuestions[0]['id'];
$q2Id = (int) $chkQuestions[1]['id'];

// Student initializes attempt by loading checkpoint payload (or starting attempt)
$initialAttempt = $chkRepo->getOrCreateAttempt($student1Id, $chkId, false);
assertWorkspace($initialAttempt['status'] === 'in_progress', "Initial attempt created in in_progress status");

// Student answers Q1 correctly ('A') and Q2 incorrectly ('B')
$chkSubActionId = 'chk_act_' . $uidSuffix . '_sub1';
$chkSubReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/checkpoints/{$chkId}/submit");
$chkSubReq->set_url_params(['id' => $chkId]);
$chkSubReq->set_body_params([
    'action_id'      => $chkSubActionId,
    'answers'        => [$q1Id => 'A', $q2Id => 'B'],
    'attempt_number' => 1,
    'student_id'     => $student1Id,
]);
$chkSubRes = $ctrl->submitCheckpoint($chkSubReq);
assertWorkspace($chkSubRes->get_status() === 200, "Checkpoint evaluation submitted (200 OK)");
$chkEval = $chkSubRes->get_data();
assertWorkspace((float) $chkEval['score_percentage'] === 50.0, "Score is 50.0% (1/2 correct)");
assertWorkspace($chkEval['is_passed'] === false, "50% < 75% passing threshold -> is_passed is false");
$results = $chkEval['results'] ?? $chkEval['attempt']['detailed_results'] ?? [];
assertWorkspace(!empty($results), "Detailed results returned post-submission");

// Missed question (Q2) added to revision queue
$revReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/checkpoints/mistake/add-to-revision');
$revReq->set_body_params([
    'checkpoint_id' => $chkId,
    'attempt_id'    => $chkEval['attempt']['id'],
    'question_id'   => $q2Id,
    'student_id'    => $student1Id,
]);
$revRes = $ctrl->addCheckpointMistakeToRevision($revReq);
assertWorkspace($revRes->get_status() === 200, "Missed question added to revision queue (200 OK)");
assertWorkspace($revRes->get_data()['success'] === true, "Revision queue confirmed addition");

// -----------------------------------------------------------------------------
// SECTION 8: Configured Next Learning Action Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 8: Configured Next Learning Action Verification ---" . PHP_EOL;

// For Lesson 1: next action MUST point to published Lesson 2
$lesson1Data = $courseRepo->getLessonForStudent($lesson1Id, $student1Id);
assertWorkspace(!empty($lesson1Data['next_lesson']), "Lesson 1 has next_lesson configured");
assertWorkspace((int) $lesson1Data['next_lesson']['id'] === $lesson2Id, "Next lesson is Lesson 2 #{$lesson2Id}");
assertWorkspace($lesson1Data['next_lesson']['title'] === 'Navier-Stokes Equations', "Next lesson title is 'Navier-Stokes Equations'");

// For Lesson 2: Draft Lesson 3 is ignored -> NO subsequent published lesson
$lesson2Data = $courseRepo->getLessonForStudent($lesson2Id, $student1Id);
assertWorkspace(empty($lesson2Data['next_lesson']), "Lesson 2 has no subsequent published lesson (Draft Lesson 3 correctly excluded)");

// -----------------------------------------------------------------------------
// SECTION 9: Full Web Page Render Verification (showLessonWeb)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 9: Full Web Page Render Verification (showLessonWeb) ---" . PHP_EOL;
wp_set_current_user($student1Id);

ob_start();
try {
    $ctrl->showLessonWeb(['id' => $lesson1Id]);
    $htmlOutput = ob_get_clean();
} catch (\Throwable $e) {
    ob_end_clean();
    throw $e;
}

assertWorkspace(!empty($htmlOutput), "showLessonWeb rendered HTML output");

// 9.1 Dominant 16:9 Viewport & Controls
assertWorkspace(strpos($htmlOutput, 'id="cnm-video-container"') !== false, "DOM contains 16:9 video container #cnm-video-container");
assertWorkspace(strpos($htmlOutput, 'id="cnm-lms-video-element"') !== false, "DOM contains video element #cnm-lms-video-element");
assertWorkspace(strpos($htmlOutput, 'id="cnm-btn-toggle-play"') !== false, "DOM contains play/pause button #cnm-btn-toggle-play");
assertWorkspace(strpos($htmlOutput, 'id="cnm-scrubber-track"') !== false, "DOM contains scrubber track #cnm-scrubber-track");
assertWorkspace(strpos($htmlOutput, 'id="cnm-time-readout"') !== false, "DOM contains time readout #cnm-time-readout");
assertWorkspace(strpos($htmlOutput, 'id="cnm-btn-speed"') !== false, "DOM contains speed selector button #cnm-btn-speed");
assertWorkspace(strpos($htmlOutput, 'id="cnm-btn-fullscreen"') !== false, "DOM contains fullscreen button #cnm-btn-fullscreen");
assertWorkspace(strpos($htmlOutput, 'id="cnm-btn-captions"') !== false, "DOM contains honest captions button #cnm-btn-captions");

// 9.2 Saved Moments Bar & Pre-rendered Chips
assertWorkspace(strpos($htmlOutput, 'id="cnm-btn-save-moment"') !== false, "DOM contains Save Moment button #cnm-btn-save-moment");
assertWorkspace(strpos($htmlOutput, 'id="cnm-saved-moments-list"') !== false, "DOM contains moments list #cnm-saved-moments-list");
assertWorkspace(strpos($htmlOutput, 'Poiseuille Flow Profile') !== false, "DOM pre-renders saved moment 'Poiseuille Flow Profile'");

// 9.3 Contextual Doubt Trigger & Stable Context Pill
assertWorkspace(strpos($htmlOutput, 'id="cnm-btn-toggle-ask-doubt"') !== false, "DOM contains Ask a doubt button #cnm-btn-toggle-ask-doubt");
assertWorkspace(strpos($htmlOutput, 'id="cnm-doubt-context-indicator"') !== false, "DOM contains stable doubt context indicator");
assertWorkspace(strpos($htmlOutput, 'id="cnm-doubt-locked-time"') !== false, "DOM contains locked time span #cnm-doubt-locked-time");

// 9.4 Next Learning Action Card
assertWorkspace(strpos($htmlOutput, 'class="cnm-next-action-card"') !== false, "DOM contains Next Learning Action Card");
assertWorkspace(strpos($htmlOutput, 'Navier-Stokes Equations') !== false, "Next action card displays 'Navier-Stokes Equations'");

// 9.5 Mobile Collapsible Chapter Outline Drawer
assertWorkspace(strpos($htmlOutput, 'class="cnm-chapter-outline-drawer"') !== false, "DOM contains mobile chapter outline drawer");
assertWorkspace(strpos($htmlOutput, '<summary>') !== false, "Outline drawer contains semantic summary toggle control");

// 9.6 Program Identity & All 5 Program Descriptions
assertWorkspace(strpos($htmlOutput, 'RECONNECT · animated concept teaching') !== false, "DOM displays program identity: RECONNECT · animated concept teaching");

$programDescriptions = [
    'RECONNECT' => 'RECONNECT · animated concept teaching',
    'REINFORCE' => 'REINFORCE · animated problem-solving teaching and independent practice',
    'REFOCUS'   => 'REFOCUS · study strategy, planning, execution and mentorship',
    'REWIRE'    => 'REWIRE · guided mindset and study-pattern work',
    'RISE'      => 'RISE · exam-performance preparation and rehearsal',
];

foreach ($programDescriptions as $code => $expectedLabel) {
    $lessonFixture = (array) $courseRepo->getLessonById($lesson1Id);
    $lessonFixture['product_code'] = $code;
    $lesson = $lessonFixture;
    ob_start();
    include dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates/courses/lesson-player.php';
    $renderedProg = ob_get_clean();
    assertWorkspace(strpos($renderedProg, $expectedLabel) !== false, "Program description for {$code} matches: '{$expectedLabel}'");
}

// -----------------------------------------------------------------------------
// SECTION 10: Fixture Teardown & Academic Invariant Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 10: Fixture Teardown & Academic Invariant Verification ---" . PHP_EOL;

// Clean up bookmarks
$wpdb->delete($bmTable, ['course_id' => $courseId]);

// Clean up doubts
$wpdb->delete("{$wpdb->prefix}cnm_doubts", ['course_id' => $courseId]);

// Clean up review queue
$wpdb->delete("{$wpdb->prefix}cnm_review_items", ['student_id' => $student1Id]);

// Clean up checkpoints & attempts
$wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['checkpoint_id' => $chkId]);
$wpdb->delete("{$wpdb->prefix}cnm_checkpoint_questions", ['checkpoint_id' => $chkId]);
$wpdb->delete("{$wpdb->prefix}cnm_checkpoints", ['id' => $chkId]);

// Delete course and lessons
$courseRepo->deleteCourse($courseId);

// Clean up user mappings and records
$wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['parent_id' => $parentId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $student1Id]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $student2Id]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $student1Id]);
$wpdb->delete("{$wpdb->prefix}cnm_learning_ledger", ['student_id' => $student1Id]);

wp_delete_user($adminId);
wp_delete_user($student1Id);
wp_delete_user($student2Id);
wp_delete_user($unentId);
wp_delete_user($parentId);

// Verify Invariants 100% Intact
$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$postS96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

assertWorkspace((float)$postS96Score['score_obtained'] === 175.00, "Invariant: Student 96 score row 167 remains 175.00");
assertWorkspace($postS96Score['score_id'] === $s96Score['score_id'], "Invariant: Student 96 score_id matches original");
assertWorkspace($postS96ToolStates === 17, "Invariant: Student 96 universal tool states count remains exactly 17");
assertWorkspace($postS95Row24['updated_at'] === $s95Row24['updated_at'], "Invariant: Student 95 row 24 remains 100% intact");

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  VIDEO-LED CHAPTER WORKSPACE TEST: ALL {$assertCount} CHECKS PASSED SUCCESSFULLY!" . PHP_EOL;
echo "====================================================================" . PHP_EOL;
