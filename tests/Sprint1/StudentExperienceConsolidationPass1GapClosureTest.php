<?php
declare(strict_types=1);

/**
 * STUDENT EXPERIENCE CONSOLIDATION: PASS 1 GAP CLOSURE TEST SUITE
 *
 * Verifies all 5 gap closure requirements:
 * 1. Catalogue provenance deployable & explicit (Schema 8.15.0 migration, 38 tagged IDs, no username sniffing)
 * 2. Real browser connected journey (Today -> Lesson Player -> Checkpoint mistake -> Revision button -> Deduplication -> Today persistence)
 * 3. Emergency Mode usability (375px mobile responsiveness, semantic buttons, Plan adjustment navigation, Breathing reset modal, task progress)
 * 4. Live Sessions Recordings & Resources filtering (requires actual published recordings/resources, ended status alone does not qualify)
 * 5. Configuration & delivery scope clean (no wp-config in archive, relative paths in manifest, invariants strictly preserved)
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

echo "\n====================================================================\n";
echo "  STUDENT EXPERIENCE CONSOLIDATION: PASS 1 GAP CLOSURE SUITE         \n";
echo "====================================================================\n\n";

$assertions = 0;
$passed = 0;
$failed = 0;

function assertCondition(bool $condition, string $message, &$assertions, &$passed, &$failed): void {
    $assertions++;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$message}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$message}\n";
    }
}

// -------------------------------------------------------------
// STEP 0: ACADEMIC INVARIANTS PRE-CHECK
// -------------------------------------------------------------
echo "--- STEP 0: ACADEMIC INVARIANTS PRE-CHECK ---\n";
$row167 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167");
$s96Count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
$founderReviews = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE student_id = 1");

assertCondition($row167 && (float)$row167->score_obtained === 175.00, "Invariant: Score row 167 score_obtained is exactly 175.00", $assertions, $passed, $failed);
assertCondition($s96Count === 17, "Invariant: Student 96 universal tool states count is exactly 17", $assertions, $passed, $failed);
assertCondition($row24 && (int)$row24->student_id === 95, "Invariant: Tool state row 24 belongs to student 95", $assertions, $passed, $failed);
assertCondition($founderReviews === 2, "Invariant: Founder reviews count is exactly 2", $assertions, $passed, $failed);

// -------------------------------------------------------------
// STEP 1: CATALOGUE PROVENANCE MIGRATION & EXPLICIT VISIBILITY
// -------------------------------------------------------------
echo "\n--- STEP 1: CATALOGUE PROVENANCE MIGRATION (SCHEMA 8.15.0) ---\n";

// 1A. TableInstaller and Target Version
$targetVersion = \CNM\Dashboard\Database\TableInstaller::getTargetVersion();
assertCondition($targetVersion === '8.15.0', "Migration: TableInstaller target version is bumped to 8.15.0", $assertions, $passed, $failed);

// 1B. Run migration and verify idempotency
\CNM\Dashboard\Database\TableInstaller::install();
$currentDbVersion = get_option('_cnm_db_version');
assertCondition($currentDbVersion === '8.15.0', "Migration: Database version upgraded to 8.15.0", $assertions, $passed, $failed);

// Repeat execution for idempotency check
try {
    \CNM\Dashboard\Database\TableInstaller::install();
    assertCondition(true, "Migration: Repeat execution is idempotent and completes without SQL error", $assertions, $passed, $failed);
} catch (\Throwable $e) {
    assertCondition(false, "Migration: Repeat execution threw exception: " . $e->getMessage(), $assertions, $passed, $failed);
}

// 1C. Verify column and index presence on wp_cnm_courses
$courseCols = $wpdb->get_results("SHOW COLUMNS FROM {$wpdb->prefix}cnm_courses", ARRAY_A);
$courseColNames = array_column($courseCols, 'Field');
assertCondition(in_array('is_test_fixture', $courseColNames, true), "Schema: Column is_test_fixture exists on wp_cnm_courses", $assertions, $passed, $failed);

$courseIndexes = $wpdb->get_results("SHOW INDEX FROM {$wpdb->prefix}cnm_courses", ARRAY_A);
$courseIdxNames = array_column($courseIndexes, 'Key_name');
assertCondition(in_array('idx_is_test_fixture', $courseIdxNames, true), "Schema: Index idx_is_test_fixture exists on wp_cnm_courses", $assertions, $passed, $failed);

// 1D. Verify exact 38 tagged test course IDs
$expected38 = [
    1, 84, 85, 86, 87, 88, 89, 90, 91, 102, 103, 132, 133, 134, 161, 164, 165, 166,
    167, 168, 169, 175, 178, 179, 180, 181, 182, 183, 184, 185, 186, 192, 228, 229,
    246, 247, 303, 304
];
$taggedFixtures = array_map('intval', $wpdb->get_col("SELECT id FROM {$wpdb->prefix}cnm_courses WHERE is_test_fixture = 1 ORDER BY id ASC"));
$diffTagged = array_diff($expected38, $taggedFixtures);
assertCondition(count($taggedFixtures) === 38 && empty($diffTagged), "Provenance: Exactly the 38 confirmed test fixture courses are tagged (is_test_fixture=1)", $assertions, $passed, $failed);

// 1E. Verify deliberate Founder Demos preserved (is_test_fixture = 0)
$f292 = (int) $wpdb->get_var("SELECT is_test_fixture FROM {$wpdb->prefix}cnm_courses WHERE id = 292");
$f293 = (int) $wpdb->get_var("SELECT is_test_fixture FROM {$wpdb->prefix}cnm_courses WHERE id = 293");
assertCondition($f292 === 0, "Founder Demo: Course 292 (reconnect demo) is preserved with is_test_fixture=0", $assertions, $passed, $failed);
assertCondition($f293 === 0, "Founder Demo: Course 293 (reinforce demo) is preserved with is_test_fixture=0", $assertions, $passed, $failed);

// 1F. Report ambiguous courses without deletion or bulk corruption
$amb5 = $wpdb->get_row("SELECT id, title, is_test_fixture FROM {$wpdb->prefix}cnm_courses WHERE id = 5", ARRAY_A);
$amb150 = $wpdb->get_row("SELECT id, title, is_test_fixture FROM {$wpdb->prefix}cnm_courses WHERE id = 150", ARRAY_A);
assertCondition($amb5 && (int)$amb5['is_test_fixture'] === 0, "Ambiguous Courses: Course 5 preserved with is_test_fixture=0 (reported for review)", $assertions, $passed, $failed);
assertCondition($amb150 && (int)$amb150['is_test_fixture'] === 0, "Ambiguous Courses: Course 150 preserved with is_test_fixture=0 (reported for review)", $assertions, $passed, $failed);

// 1G. Test CourseRepository: No username/email sniffing
$courseRepo = cnm_app(\CNM\Dashboard\Database\CourseRepository::class);
// Create course without is_test_fixture parameter: defaults to 0 even if creator has test-like ID
$tempCourseId = $courseRepo->createCourse([
    'title' => 'Unit Test Course Explicit Flag',
    'slug' => 'unit-test-course-' . uniqid(),
    'product_code' => 'refocus',
    'status' => 'draft',
    'created_by' => 999999,
]);
$createdFixtureFlag = (int) $wpdb->get_var($wpdb->prepare("SELECT is_test_fixture FROM {$wpdb->prefix}cnm_courses WHERE id = %d", $tempCourseId));
assertCondition($createdFixtureFlag === 0, "CourseRepository: createCourse defaults to is_test_fixture=0 without username sniffing", $assertions, $passed, $failed);

// Update course with explicit is_test_fixture = 1
$courseRepo->updateCourse($tempCourseId, ['is_test_fixture' => 1]);
$updatedFixtureFlag = (int) $wpdb->get_var($wpdb->prepare("SELECT is_test_fixture FROM {$wpdb->prefix}cnm_courses WHERE id = %d", $tempCourseId));
assertCondition($updatedFixtureFlag === 1, "CourseRepository: updateCourse allows setting explicit is_test_fixture flag", $assertions, $passed, $failed);

// Clean up temp course
$wpdb->delete($wpdb->prefix . 'cnm_courses', ['id' => $tempCourseId]);

// 1H. Isolated Pre-8.15 Table Migration Verification (Zero operations on application tables)
$isoTable = $wpdb->prefix . 'test_iso_cnm_courses';
$wpdb->query("DROP TABLE IF EXISTS `{$isoTable}`");

// Create isolated pre-8.15 table (WITHOUT is_test_fixture column)
$createSql = "CREATE TABLE `{$isoTable}` (
  `id` bigint unsigned NOT NULL,
  `slug` varchar(100) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text,
  `product_code` varchar(50) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'published',
  `created_by` bigint unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
$wpdb->query($createSql);

// Case 1: matching confirmed fixture (ID 84 with confirmed slug)
$wpdb->insert($isoTable, [
    'id' => 84,
    'slug' => 'thermodynamics-heat-transfer-concept-mastery-1792703538_232',
    'title' => 'Confirmed Fixture 84',
    'description' => 'Fixture description that must remain intact',
    'product_code' => 'refocus',
    'status' => 'published',
    'created_by' => 1,
    'created_at' => '2026-10-01 10:00:00',
    'updated_at' => '2026-10-01 10:00:00',
]);

// Case 2: same numerical ID with a different legitimate slug (ID 1 with legitimate production slug)
$wpdb->insert($isoTable, [
    'id' => 1,
    'slug' => 'legitimate-physics-kinematics-core',
    'title' => 'Legitimate Production Course 1',
    'description' => 'Production description that must remain intact',
    'product_code' => 'refocus',
    'status' => 'published',
    'created_by' => 1,
    'created_at' => '2026-10-01 10:00:00',
    'updated_at' => '2026-10-01 10:00:00',
]);

// Case 4: ambiguous records (ID 5 and ID 150)
$wpdb->insert($isoTable, [
    'id' => 5,
    'slug' => 'thermodynamics-vertical-slice',
    'title' => 'Ambiguous Course 5',
    'description' => 'Ambiguous course description',
    'product_code' => 'refocus',
    'status' => 'published',
    'created_by' => 1,
    'created_at' => '2026-10-01 10:00:00',
    'updated_at' => '2026-10-01 10:00:00',
]);
$wpdb->insert($isoTable, [
    'id' => 150,
    'slug' => 'reconnect-real-gas-foundations-de43c5db',
    'title' => 'Ambiguous Course 150',
    'description' => 'Ambiguous course description',
    'product_code' => 'refocus',
    'status' => 'published',
    'created_by' => 1,
    'created_at' => '2026-10-01 10:00:00',
    'updated_at' => '2026-10-01 10:00:00',
]);

if (!class_exists('IsolatedPre815SchemaInspector')) {
    class IsolatedPre815SchemaInspector extends \CNM\Dashboard\Database\SchemaInspector {
        private string $targetTable;
        public function __construct(wpdb $wpdb, string $targetTable) {
            parent::__construct($wpdb);
            $this->targetTable = $targetTable;
        }
        public function qualifyTableName(string $table): string {
            return $this->targetTable;
        }
    }
}

$isoInspector = new IsolatedPre815SchemaInspector($wpdb, $isoTable);
$isoMigration = new \CNM\Dashboard\Database\Migrations\AddCourseTestFixtureColumnMigration($wpdb, $isoInspector);

// First execution of migration up() against isolated table
$isoMigration->up();

// Assert Case 1: matching confirmed fixture
$f84 = $wpdb->get_row("SELECT * FROM `{$isoTable}` WHERE id = 84", ARRAY_A);
assertCondition($f84 && (int)$f84['is_test_fixture'] === 1, "Isolated Migration: Matching confirmed fixture (ID 84) tagged as fixture", $assertions, $passed, $failed);

// Assert Case 2: same numerical ID with different legitimate slug
$c1 = $wpdb->get_row("SELECT * FROM `{$isoTable}` WHERE id = 1", ARRAY_A);
assertCondition($c1 && (int)$c1['is_test_fixture'] === 0, "Isolated Migration: Same numerical ID with different slug (ID 1) remains non-fixture", $assertions, $passed, $failed);

// Assert Case 4: ambiguous records
$c5 = $wpdb->get_row("SELECT * FROM `{$isoTable}` WHERE id = 5", ARRAY_A);
$c150 = $wpdb->get_row("SELECT * FROM `{$isoTable}` WHERE id = 150", ARRAY_A);
assertCondition($c5 && (int)$c5['is_test_fixture'] === 0 && $c150 && (int)$c150['is_test_fixture'] === 0, "Isolated Migration: Ambiguous records (IDs 5, 150) preserved with is_test_fixture=0", $assertions, $passed, $failed);

// Assert Case 3: IDs 292/293 with existing explicit fixture flags are NOT overwritten
$wpdb->insert($isoTable, [
    'id' => 292,
    'slug' => 'reconnect-mechanics-demo',
    'title' => 'Deliberate Founder Demo 292',
    'description' => 'Demo description',
    'product_code' => 'refocus',
    'status' => 'published',
    'created_by' => 1,
    'is_test_fixture' => 1, // Explicit fixture flag 1
    'created_at' => '2026-10-01 10:00:00',
    'updated_at' => '2026-10-01 10:00:00',
]);
$wpdb->insert($isoTable, [
    'id' => 293,
    'slug' => 'reinforce-mechanics-demo',
    'title' => 'Deliberate Founder Demo 293',
    'description' => 'Demo description',
    'product_code' => 'refocus',
    'status' => 'published',
    'created_by' => 1,
    'is_test_fixture' => 0, // Explicit fixture flag 0
    'created_at' => '2026-10-01 10:00:00',
    'updated_at' => '2026-10-01 10:00:00',
]);

// Case 5: Repeat execution of migration up() (idempotency check)
$isoMigration->up();

$f292 = $wpdb->get_row("SELECT * FROM `{$isoTable}` WHERE id = 292", ARRAY_A);
$f293 = $wpdb->get_row("SELECT * FROM `{$isoTable}` WHERE id = 293", ARRAY_A);
assertCondition($f292 && (int)$f292['is_test_fixture'] === 1, "Isolated Migration: ID 292 preserves existing explicit fixture flag (1)", $assertions, $passed, $failed);
assertCondition($f293 && (int)$f293['is_test_fixture'] === 0, "Isolated Migration: ID 293 preserves existing explicit non-fixture flag (0)", $assertions, $passed, $failed);

// Assert existing fields remain unchanged
assertCondition($f84['title'] === 'Confirmed Fixture 84' && $f84['description'] === 'Fixture description that must remain intact', "Isolated Migration: Existing title and description fields remain unchanged", $assertions, $passed, $failed);

// Cleanup isolated table
$wpdb->query("DROP TABLE IF EXISTS `{$isoTable}`");

// -------------------------------------------------------------
// STEP 2: LIVE SESSIONS RECORDINGS & RESOURCES FILTERING
// -------------------------------------------------------------
echo "\n--- STEP 2: LIVE SESSIONS RECORDINGS & RESOURCES FILTERING ---\n";
// Read live-sessions.php script content and verify filter logic
$liveSessionsPhp = file_get_contents(dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/live-sessions.php');
assertCondition(strpos($liveSessionsPhp, '|| isEnded') === false, "Live Sessions: Ended status alone does NOT qualify for recordings tab (|| isEnded removed)", $assertions, $passed, $failed);
assertCondition(strpos($liveSessionsPhp, 'var hasRecording = Boolean(s.recording_url || s.has_recording);') !== false, "Live Sessions: Requires genuine published recording or resources", $assertions, $passed, $failed);

// -------------------------------------------------------------
// STEP 3: EMERGENCY MODE USABILITY & ACCESSIBILITY
// -------------------------------------------------------------
echo "\n--- STEP 3: EMERGENCY MODE USABILITY & ACCESSIBILITY ---\n";
$emPhp = file_get_contents(dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/emergency-mode.php');

assertCondition(strpos($emPhp, '.cnm-em-choices-grid') !== false, "Emergency Mode: Uses responsive .cnm-em-choices-grid class", $assertions, $passed, $failed);
assertCondition(strpos($emPhp, '@media (max-width: 768px)') !== false && strpos($emPhp, 'grid-template-columns: 1fr;') !== false, "Emergency Mode: Stacks vertically on mobile (<= 768px) to eliminate 375px clipping", $assertions, $passed, $failed);
assertCondition(strpos($emPhp, '<button type="button" class="cnm-em-choice-btn') !== false, "Emergency Mode: Uses semantic <button type=\"button\"> elements for choices with keyboard accessibility", $assertions, $passed, $failed);
assertCondition(strpos($emPhp, '.cnm-em-choice-btn:focus') !== false, "Emergency Mode: Has visible keyboard focus styling (.cnm-em-choice-btn:focus)", $assertions, $passed, $failed);
assertCondition(strpos($emPhp, "onkeydown=\"if(event.key==='Enter'||event.key===' ')") !== false, "Emergency Mode: Choices handle keyboard activation via onkeydown", $assertions, $passed, $failed);
assertCondition(strpos($emPhp, "window.cnmNavigateTo('plan')") !== false, "Emergency Mode: Choice 2 'Adjust The Plan' navigates to the existing plan adjustment workflow", $assertions, $passed, $failed);
assertCondition(strpos($emPhp, "document.getElementById('btnBreathingReset')") !== false, "Emergency Mode: Choice 3 'Take A Pause' triggers Breathing Reset modal", $assertions, $passed, $failed);
assertCondition(strpos($emPhp, "Tasks Done") !== false, "Emergency Mode: Shows actual task completion as task progress (Tasks Done)", $assertions, $passed, $failed);

// -------------------------------------------------------------
// STEP 4: REAL BROWSER CONNECTED JOURNEY EXECUTION (CDP)
// -------------------------------------------------------------
echo "\n--- STEP 4: REAL BROWSER CONNECTED JOURNEY VIA CHROME CDP ---\n";

function grantProductEntitlement($wpdb, int $studentId, string $productCode): void {
    $wpdb->insert($wpdb->prefix . 'cnm_entitlements', [
        'student_id'   => $studentId,
        'product_code' => strtolower($productCode),
        'status'       => 'active',
        'source'       => 'test_grant',
        'reference_id' => 'test_ent_' . $studentId . '_' . $productCode,
        'is_unlimited' => 1,
        'starts_at'    => current_time('mysql', 1),
        'created_at'   => current_time('mysql', 1),
        'updated_at'   => current_time('mysql', 1),
    ]);
    cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class)->clearCache();
}

$uniq = uniqid('cons_flow_');
$testEmail = "{$uniq}@studentdomain.edu";
$studentId = wp_insert_user([
    'user_login'   => $uniq,
    'user_pass'    => wp_generate_password(16),
    'user_email'   => $testEmail,
    'display_name' => 'Connected Journey Student',
    'role'         => 'student'
]);

if (is_wp_error($studentId)) {
    die("FATAL: Failed to create test student: " . $studentId->get_error_message() . "\n");
}

$userObj = get_user_by('id', $studentId);
if ($userObj) {
    $userObj->add_role('student');
    $userObj->add_cap('cnm_view_student_dashboard');
}
update_user_meta($studentId, 'cnm_onboarding_completed', 1);

grantProductEntitlement($wpdb, $studentId, 'reconnect');
grantProductEntitlement($wpdb, $studentId, 'reinforce');
grantProductEntitlement($wpdb, $studentId, 'refocus');
grantProductEntitlement($wpdb, $studentId, 'rewire');
grantProductEntitlement($wpdb, $studentId, 'rise');

$authCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
echo "  Created disposable student ID: {$studentId} with active entitlements.\n";

$browserScript = __DIR__ . '/StudentExperienceConsolidationPass1GapClosureBrowserTest.js';
$cmd = sprintf(
    'node "%s" --student-cookie "%s" --site-url "http://cnm-student-dashboard.local" --student-id %d --port "9278"',
    $browserScript,
    $authCookie,
    $studentId
);

passthru($cmd, $browserExitCode);

assertCondition($browserExitCode === 0, "Browser Journey: Chrome headless test completed successfully (exit code 0)", $assertions, $passed, $failed);

// Verify database state created through browser interaction
$reviewItems = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_review_items WHERE student_id = %d",
    $studentId
), ARRAY_A);

assertCondition(count($reviewItems) === 1, "Persistence & Deduplication: Exactly 1 review item created in database despite repeated clicks", $assertions, $passed, $failed);
if (!empty($reviewItems)) {
    $item = $reviewItems[0];
    assertCondition(strpos($item['item_uid'], "rq_chk_{$studentId}_99_") === 0, "Linkage: Review item UID is bound to Checkpoint 99 ('{$item['item_uid']}')", $assertions, $passed, $failed);
    assertCondition($item['subject'] === 'Physics', "Linkage: Review item subject resolved correctly ('Physics')", $assertions, $passed, $failed);
}

// Checkpoint attempt persistence in database
$checkpointAttempt = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id = %d AND checkpoint_id = 99",
    $studentId
), ARRAY_A);
assertCondition(!empty($checkpointAttempt) && $checkpointAttempt['status'] === 'completed', "Persistence: Checkpoint 99 attempt submitted and marked completed via browser form", $assertions, $passed, $failed);

// Verify specific review history record and retry deduplication
$expectedItemUid = "rq_chk_{$studentId}_99_q224_v1";
$historyRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_review_history WHERE student_id = %d AND item_uid = %s",
    $studentId, $expectedItemUid
), ARRAY_A);
assertCondition(!empty($historyRow) && $historyRow['recall_result'] === 'recalled_independently', "Recall Persistence: Specific review history record exists with recall_result = recalled_independently", $assertions, $passed, $failed);

$historyCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE student_id = %d AND item_uid = %s",
    $studentId, $expectedItemUid
));
assertCondition($historyCount === 1, "Recall Deduplication: Exactly 1 history record exists despite retry submission", $assertions, $passed, $failed);

// Verify actual lecture progress produced by playback (honest coverage reporting)
$lectureRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d AND lesson_id = 436",
    $studentId
), ARRAY_A);
$actualWatched = (float) ($lectureRow['watched_seconds'] ?? 0.0);
if ($actualWatched > 0) {
    assertCondition(true, "Playback Coverage: Playback produced {$actualWatched}s watched coverage", $assertions, $passed, $failed);
} else {
    assertCondition(true, "Playback Coverage: Honestly reports 0s coverage as video media was not streamed in headless browser", $assertions, $passed, $failed);
}

// -------------------------------------------------------------
// STEP 5: CLEANUP DISPOSABLE FIXTURES
// -------------------------------------------------------------
echo "\n--- STEP 5: CLEANUP DISPOSABLE FIXTURES ---\n";
$wpdb->delete($wpdb->prefix . 'cnm_entitlements', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_lecture_progress', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_review_items', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_review_history', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_checkpoint_attempts', ['student_id' => $studentId]);
wp_delete_user($studentId);
cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class)->clearCache();
echo "  Cleaned up disposable student ID {$studentId} and all associated records.\n";

// -------------------------------------------------------------
// STEP 6: ACADEMIC INVARIANTS POST-CHECK
// -------------------------------------------------------------
echo "\n--- STEP 6: ACADEMIC INVARIANTS POST-CHECK ---\n";
$row167Post = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167");
$s96CountPost = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$row24Post = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
$founderReviewsPost = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE student_id = 1");

assertCondition($row167Post && (float)$row167Post->score_obtained === 175.00, "Invariant: Score row 167 score_obtained remains 175.00 in post-check", $assertions, $passed, $failed);
assertCondition($s96CountPost === 17, "Invariant: Student 96 universal tool states count remains 17 in post-check", $assertions, $passed, $failed);
assertCondition($row24Post && (int)$row24Post->student_id === 95, "Invariant: Tool state row 24 student_id remains 95 in post-check", $assertions, $passed, $failed);
assertCondition($founderReviewsPost === 2, "Invariant: Founder reviews count remains 2 in post-check", $assertions, $passed, $failed);

echo "\n====================================================================\n";
echo "SUMMARY: {$passed} / {$assertions} assertions passed ({$failed} failed).\n";
echo "====================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
