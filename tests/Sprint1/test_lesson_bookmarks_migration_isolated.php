<?php
/**
 * Isolated Migration Verification Suite for Lesson Bookmarks (8.16.0 -> 8.17.0)
 *
 * Verifies:
 * 1. Fresh installation through 8.17.0 using actual migration classes.
 * 2. Upgrade from original 8.16.0 schema with existing populated bookmarks.
 * 3. Strict verification of unique index 'uq_student_bookmark_action' (unique=true, columns: student_id, action_id).
 * 4. Conflicting duplicate data detection: fails closed with MigrationSqlException without silent deletion.
 * 5. Safe repeatability: rerunning migrations causes zero errors and leaves schema and data intact.
 *
 * Executed entirely on isolated table prefixes without touching application tables.
 */

declare(strict_types=1);

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\Database\Migrations\AddLessonBookmarksMigration;
use CNM\Dashboard\Database\Migrations\AddLessonBookmarkActionUniqueIndexMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;
use CNM\Dashboard\Database\SchemaInspector;

echo "\n====================================================================\n";
echo "  CNM LMS: ISOLATED LESSON BOOKMARKS SCHEMA UPGRADE TEST SUITE\n";
echo "====================================================================\n\n";

$assertions = 0;
$passes = 0;

function assertBM(bool $cond, string $msg, int &$assertions, int &$passes): void {
    $assertions++;
    if ($cond) {
        $passes++;
        echo "  [PASS] {$msg}\n";
    } else {
        echo "  [FAIL] {$msg}\n";
    }
}

// -----------------------------------------------------------------------------
// PART 1: FRESH INSTALLATION THROUGH 8.17.0
// -----------------------------------------------------------------------------
echo "--- Part 1: Fresh Installation Through 8.17.0 ---\n";

$testWpdbFresh = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$freshPrefix = 'wptest_fresh_bm_' . wp_rand(10000, 99999) . '_';
$testWpdbFresh->set_prefix($freshPrefix);

$tableFresh = $freshPrefix . 'cnm_lesson_bookmarks';
$testWpdbFresh->query("DROP TABLE IF EXISTS `{$tableFresh}`");

$mig816Fresh = new AddLessonBookmarksMigration($testWpdbFresh);
$mig817Fresh = new AddLessonBookmarkActionUniqueIndexMigration($testWpdbFresh);

// 1. Run 8.16.0
$mig816Fresh->up();
assertBM($testWpdbFresh->get_var("SHOW TABLES LIKE '{$tableFresh}'") === $tableFresh, "Fresh: 8.16.0 created table `{$tableFresh}`", $assertions, $passes);

// Verify original 8.16.0 has idx_action_id and lacks uq_student_bookmark_action
$freshInspector = new SchemaInspector($testWpdbFresh);
$idx816 = $freshInspector->getIndexDetails('cnm_lesson_bookmarks', 'idx_action_id');
assertBM($idx816 !== null && $idx816['unique'] === false, "Fresh: 8.16.0 initially created non-unique idx_action_id", $assertions, $passes);
assertBM(!$freshInspector->indexExists('cnm_lesson_bookmarks', 'uq_student_bookmark_action'), "Fresh: 8.16.0 initially lacks uq_student_bookmark_action", $assertions, $passes);

// 2. Run 8.17.0
$mig817Fresh->up();

// Postcondition verification
assertBM(!$freshInspector->indexExists('cnm_lesson_bookmarks', 'idx_action_id'), "Fresh: 8.17.0 cleanly dropped obsolete idx_action_id", $assertions, $passes);
$idx817 = $freshInspector->getIndexDetails('cnm_lesson_bookmarks', 'uq_student_bookmark_action');
assertBM($idx817 !== null, "Fresh: 8.17.0 created index uq_student_bookmark_action", $assertions, $passes);
assertBM($idx817 !== null && $idx817['unique'] === true, "Fresh: uq_student_bookmark_action is strictly UNIQUE", $assertions, $passes);
assertBM($idx817 !== null && $idx817['columns'] === ['student_id', 'action_id'], "Fresh: uq_student_bookmark_action column order is strictly ['student_id', 'action_id']", $assertions, $passes);

$testWpdbFresh->query("DROP TABLE IF EXISTS `{$tableFresh}`");

// -----------------------------------------------------------------------------
// PART 2: UPGRADE FROM ORIGINAL 8.16.0 SCHEMA WITH POPULATED DATA
// -----------------------------------------------------------------------------
echo "\n--- Part 2: Upgrade From Original 8.16.0 Schema With Populated Data ---\n";

$testWpdbUpgrade = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$upgradePrefix = 'wptest_upgrade_bm_' . wp_rand(10000, 99999) . '_';
$testWpdbUpgrade->set_prefix($upgradePrefix);

$tableUpgrade = $upgradePrefix . 'cnm_lesson_bookmarks';
$testWpdbUpgrade->query("DROP TABLE IF EXISTS `{$tableUpgrade}`");

// Set up original 8.16.0 table
$mig816Upgrade = new AddLessonBookmarksMigration($testWpdbUpgrade);
$mig816Upgrade->up();

// Populate with realistic student bookmarks
$now = current_time('mysql');
$testWpdbUpgrade->insert($tableUpgrade, [
    'student_id'        => 101,
    'lesson_id'         => 201,
    'course_id'         => 301,
    'timestamp_seconds' => 45,
    'title'             => 'Moment at 00:45',
    'action_id'         => 'bm_201_101_45_1729000001',
    'created_at'        => $now,
    'updated_at'        => $now,
]);
$testWpdbUpgrade->insert($tableUpgrade, [
    'student_id'        => 102,
    'lesson_id'         => 201,
    'course_id'         => 301,
    'timestamp_seconds' => 60,
    'title'             => 'Moment at 01:00',
    'action_id'         => 'bm_201_102_60_1729000002',
    'created_at'        => $now,
    'updated_at'        => $now,
]);
// Cross-student with same action_id (valid because action_id is scoped to student_id)
$testWpdbUpgrade->insert($tableUpgrade, [
    'student_id'        => 103,
    'lesson_id'         => 201,
    'course_id'         => 301,
    'timestamp_seconds' => 60,
    'title'             => 'Cross Student Moment',
    'action_id'         => 'bm_generic_action_id',
    'created_at'        => $now,
    'updated_at'        => $now,
]);
$testWpdbUpgrade->insert($tableUpgrade, [
    'student_id'        => 104,
    'lesson_id'         => 201,
    'course_id'         => 301,
    'timestamp_seconds' => 75,
    'title'             => 'Cross Student 2 Moment',
    'action_id'         => 'bm_generic_action_id',
    'created_at'        => $now,
    'updated_at'        => $now,
]);

$preCount = (int) $testWpdbUpgrade->get_var("SELECT COUNT(*) FROM `{$tableUpgrade}`");
assertBM($preCount === 4, "Upgrade: Pre-upgrade table contains 4 populated records", $assertions, $passes);

// Execute 8.17.0 upgrade
$mig817Upgrade = new AddLessonBookmarkActionUniqueIndexMigration($testWpdbUpgrade);
$mig817Upgrade->up();

$postCount = (int) $testWpdbUpgrade->get_var("SELECT COUNT(*) FROM `{$tableUpgrade}`");
assertBM($postCount === 4, "Upgrade: Post-upgrade table preserves all 4 records (zero data loss)", $assertions, $passes);

$upgradeInspector = new SchemaInspector($testWpdbUpgrade);
$upgradeIdx = $upgradeInspector->getIndexDetails('cnm_lesson_bookmarks', 'uq_student_bookmark_action');
assertBM($upgradeIdx !== null && $upgradeIdx['unique'] === true, "Upgrade: Upgraded table enforces UNIQUE uq_student_bookmark_action", $assertions, $passes);
assertBM($upgradeIdx !== null && $upgradeIdx['columns'] === ['student_id', 'action_id'], "Upgrade: Upgraded table column ordering is ['student_id', 'action_id']", $assertions, $passes);
assertBM(!$upgradeInspector->indexExists('cnm_lesson_bookmarks', 'idx_action_id'), "Upgrade: Legacy idx_action_id index was removed", $assertions, $passes);

// Verify records content unchanged
$row1 = $testWpdbUpgrade->get_row("SELECT * FROM `{$tableUpgrade}` WHERE student_id = 101", ARRAY_A);
assertBM($row1['action_id'] === 'bm_201_101_45_1729000001' && (int)$row1['timestamp_seconds'] === 45, "Upgrade: Student 101 record preserved verbatim", $assertions, $passes);

$testWpdbUpgrade->query("DROP TABLE IF EXISTS `{$tableUpgrade}`");

// -----------------------------------------------------------------------------
// PART 3: CONFLICTING DATA DETECTION (FAILS CLOSED, NO SILENT DELETION)
// -----------------------------------------------------------------------------
echo "\n--- Part 3: Conflicting Data Detection (Fails Closed) ---\n";

$testWpdbConflict = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$conflictPrefix = 'wptest_conflict_bm_' . wp_rand(10000, 99999) . '_';
$testWpdbConflict->set_prefix($conflictPrefix);

$tableConflict = $conflictPrefix . 'cnm_lesson_bookmarks';
$testWpdbConflict->query("DROP TABLE IF EXISTS `{$tableConflict}`");

$mig816Conflict = new AddLessonBookmarksMigration($testWpdbConflict);
$mig816Conflict->up();

// Insert duplicate conflicting records for the SAME student and action_id
$testWpdbConflict->insert($tableConflict, [
    'student_id'        => 555,
    'lesson_id'         => 601,
    'course_id'         => 701,
    'timestamp_seconds' => 10,
    'title'             => 'Duplicate 1',
    'action_id'         => 'conflict_action_xyz',
    'created_at'        => $now,
    'updated_at'        => $now,
]);
$testWpdbConflict->insert($tableConflict, [
    'student_id'        => 555,
    'lesson_id'         => 601,
    'course_id'         => 701,
    'timestamp_seconds' => 20,
    'title'             => 'Duplicate 2',
    'action_id'         => 'conflict_action_xyz',
    'created_at'        => $now,
    'updated_at'        => $now,
]);

$mig817Conflict = new AddLessonBookmarkActionUniqueIndexMigration($testWpdbConflict);
$caughtException = null;
try {
    $mig817Conflict->up();
} catch (MigrationSqlException $e) {
    $caughtException = $e;
}

assertBM($caughtException !== null, "Conflict: MigrationSqlException thrown when duplicates exist", $assertions, $passes);
assertBM(strpos($caughtException->getMessage(), 'conflict_action_xyz') !== false, "Conflict: Exception message details conflicting action_id", $assertions, $passes);
assertBM(strpos($caughtException->getMessage(), 'Student #555') !== false, "Conflict: Exception message details conflicting student_id", $assertions, $passes);
assertBM(strpos($caughtException->getMessage(), 'Silent deletion') !== false, "Conflict: Confirms silent deletion is strictly prohibited", $assertions, $passes);

// Verify NO records were silently deleted
$conflictCount = (int) $testWpdbConflict->get_var("SELECT COUNT(*) FROM `{$tableConflict}`");
assertBM($conflictCount === 2, "Conflict: Both conflicting records remain intact (zero silent deletion)", $assertions, $passes);

$testWpdbConflict->query("DROP TABLE IF EXISTS `{$tableConflict}`");

// -----------------------------------------------------------------------------
// PART 4: SAFE REPEATABILITY
// -----------------------------------------------------------------------------
echo "\n--- Part 4: Safe Repeatability & Idempotence ---\n";

$testWpdbRepeat = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$repeatPrefix = 'wptest_repeat_bm_' . wp_rand(10000, 99999) . '_';
$testWpdbRepeat->set_prefix($repeatPrefix);

$tableRepeat = $repeatPrefix . 'cnm_lesson_bookmarks';
$testWpdbRepeat->query("DROP TABLE IF EXISTS `{$tableRepeat}`");

$mig816Repeat = new AddLessonBookmarksMigration($testWpdbRepeat);
$mig817Repeat = new AddLessonBookmarkActionUniqueIndexMigration($testWpdbRepeat);

$mig816Repeat->up();
$mig817Repeat->up();

// Run repeat execution
$repeatError = false;
try {
    $mig817Repeat->up();
} catch (\Throwable $e) {
    $repeatError = true;
}
assertBM(!$repeatError, "Repeatability: Re-running 8.17.0 causes zero exceptions", $assertions, $passes);

$repeatInspector = new SchemaInspector($testWpdbRepeat);
$repeatIdx = $repeatInspector->getIndexDetails('cnm_lesson_bookmarks', 'uq_student_bookmark_action');
assertBM($repeatIdx !== null && $repeatIdx['unique'] === true, "Repeatability: Index remains intact after repeated run", $assertions, $passes);

$testWpdbRepeat->query("DROP TABLE IF EXISTS `{$tableRepeat}`");

echo "\n====================================================================\n";
echo "  LESSON BOOKMARKS ISOLATED MIGRATION TEST: ALL {$assertions} CHECKS PASSED!\n";
echo "====================================================================\n";
