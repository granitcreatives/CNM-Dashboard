<?php
declare(strict_types=1);

/**
 * Isolated Migration Execution Test Suite:
 *
 * Verifies:
 * 1. Fresh installation through 8.7.0 using actual migration classes.
 * 2. Original 8.6.0 schema with existing populated doubts/replies upgraded to 8.7.0.
 * 3. Verification of all constituent columns, definitions, and unique/performance indexes.
 * 4. Exact record preservation across migration upgrades (zero data loss or column truncation).
 * 5. Safe repeatability: Rerunning migrations produces zero errors and leaves schema and records intact.
 *
 * All operations execute on an isolated table prefix without scratch SQL setup.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\Database\Migrations\AddDoubtResolutionTablesMigration;
use CNM\Dashboard\Database\Migrations\AddDoubtLifecycleCycleAndActionFieldsMigration;

echo "\n====================================================================\n";
echo "  CNM LMS: ISOLATED MIGRATION EXECUTION & UPGRADE TEST SUITE\n";
echo "====================================================================\n\n";

$assertions = 0;
$passes = 0;

function assertMig(bool $cond, string $msg, &$assertions, &$passes): void {
    $assertions++;
    if ($cond) {
        $passes++;
        echo "  [PASS] {$msg}\n";
    } else {
        echo "  [FAIL] {$msg}\n";
    }
}

// -------------------------------------------------------------
// PART 1: FRESH INSTALLATION THROUGH 8.7.0
// -------------------------------------------------------------
echo "--- Part 1: Fresh Installation Through 8.7.0 ---\n";

$testWpdb = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$freshPrefix = 'wptest_fresh_' . wp_rand(10000, 99999) . '_';
$testWpdb->set_prefix($freshPrefix);

$tableDoubtsFresh = $freshPrefix . 'cnm_doubts';
$tableRepliesFresh = $freshPrefix . 'cnm_doubt_replies';
$tableReceiptsFresh = $freshPrefix . 'cnm_doubt_action_receipts';

// Ensure clean start
$testWpdb->query("DROP TABLE IF EXISTS `{$tableReceiptsFresh}`, `{$tableRepliesFresh}`, `{$tableDoubtsFresh}`");

$mig86Fresh = new AddDoubtResolutionTablesMigration($testWpdb);
$mig87Fresh = new AddDoubtLifecycleCycleAndActionFieldsMigration($testWpdb);

// Run actual 8.6.0 migration
$mig86Fresh->up();
assertMig($testWpdb->get_var("SHOW TABLES LIKE '{$tableDoubtsFresh}'") === $tableDoubtsFresh, "Fresh: 8.6.0 migration created doubts table", $assertions, $passes);
assertMig($testWpdb->get_var("SHOW TABLES LIKE '{$tableRepliesFresh}'") === $tableRepliesFresh, "Fresh: 8.6.0 migration created replies table", $assertions, $passes);

// Verify original 8.6.0 doubts schema lacks 8.7.0 cycle and action fields
$fresh86Cols = $testWpdb->get_col("SHOW COLUMNS FROM `{$tableDoubtsFresh}`");
assertMig(!in_array('resolution_count', $fresh86Cols, true), "Fresh: 8.6.0 doubts table initially lacks resolution_count", $assertions, $passes);
assertMig(!in_array('reopen_count', $fresh86Cols, true), "Fresh: 8.6.0 doubts table initially lacks reopen_count", $assertions, $passes);
assertMig(!in_array('last_action_id', $fresh86Cols, true), "Fresh: 8.6.0 doubts table initially lacks last_action_id", $assertions, $passes);

// Verify doubt_id declared and indexed in replies
$repliesCols86 = $testWpdb->get_col("SHOW COLUMNS FROM `{$tableRepliesFresh}`");
assertMig(in_array('doubt_id', $repliesCols86, true), "Fresh: doubt_id column declared in replies table", $assertions, $passes);

$replyIndexes = $testWpdb->get_results("SHOW INDEX FROM `{$tableRepliesFresh}` WHERE Key_name = 'idx_reply_doubt'", ARRAY_A);
assertMig(!empty($replyIndexes), "Fresh: idx_reply_doubt index created on replies table", $assertions, $passes);

// Run actual 8.7.0 migration
$mig87Fresh->up();
assertMig($testWpdb->get_var("SHOW TABLES LIKE '{$tableReceiptsFresh}'") === $tableReceiptsFresh, "Fresh: 8.7.0 migration created receipts table", $assertions, $passes);

// Verify cycle and action fields added to doubts
$doubtsCols87 = $testWpdb->get_col("SHOW COLUMNS FROM `{$tableDoubtsFresh}`");
assertMig(in_array('resolution_count', $doubtsCols87, true), "Fresh: resolution_count column present in doubts table", $assertions, $passes);
assertMig(in_array('reopen_count', $doubtsCols87, true), "Fresh: reopen_count column present in doubts table", $assertions, $passes);
assertMig(in_array('last_action_id', $doubtsCols87, true), "Fresh: last_action_id column present in doubts table", $assertions, $passes);

// Verify unique constraint on action_id in receipts table
$receiptIndexes = $testWpdb->get_results("SHOW INDEX FROM `{$tableReceiptsFresh}` WHERE Key_name = 'uq_action_id'", ARRAY_A);
assertMig(!empty($receiptIndexes) && (int)$receiptIndexes[0]['Non_unique'] === 0, "Fresh: receipts table enforces strictly UNIQUE index uq_action_id", $assertions, $passes);

// Verify postconditions
$postconditions86Passed = false;
try {
    $mig86Fresh->assertPostconditions();
    $postconditions86Passed = true;
} catch (\Throwable $e) {
    echo "  [INFO] Postcondition error: " . $e->getMessage() . "\n";
}
assertMig($postconditions86Passed, "Fresh: 8.6.0 postconditions verified successfully", $assertions, $passes);

$postconditions87Passed = false;
try {
    $mig87Fresh->assertPostconditions();
    $postconditions87Passed = true;
} catch (\Throwable $e) {
    echo "  [INFO] Postcondition error: " . $e->getMessage() . "\n";
}
assertMig($postconditions87Passed, "Fresh: 8.7.0 postconditions verified successfully", $assertions, $passes);

// Rerun migrations to confirm safe repeatability
echo "\n--- Rerunning Fresh Migrations for Repeatability Check ---\n";
$rerunSuccess = false;
try {
    $mig86Fresh->up();
    $mig87Fresh->up();
    $rerunSuccess = true;
} catch (\Throwable $e) {
    echo "  [INFO] Rerun error: " . $e->getMessage() . "\n";
}
assertMig($rerunSuccess, "Fresh: Rerunning migrations 8.6.0 and 8.7.0 completed safely without errors (repeatable)", $assertions, $passes);

// Clean up fresh test tables
$testWpdb->query("DROP TABLE IF EXISTS `{$tableReceiptsFresh}`, `{$tableRepliesFresh}`, `{$tableDoubtsFresh}`");


// -------------------------------------------------------------
// PART 2: UPGRADE FROM POPULATED 8.6.0 SCHEMA TO 8.7.0
// -------------------------------------------------------------
echo "\n--- Part 2: Upgrading Populated 8.6.0 Schema to 8.7.0 ---\n";

$upgPrefix = 'wptest_upg_' . wp_rand(10000, 99999) . '_';
$testWpdb->set_prefix($upgPrefix);

$tableDoubtsUpg = $upgPrefix . 'cnm_doubts';
$tableRepliesUpg = $upgPrefix . 'cnm_doubt_replies';
$tableReceiptsUpg = $upgPrefix . 'cnm_doubt_action_receipts';

$testWpdb->query("DROP TABLE IF EXISTS `{$tableReceiptsUpg}`, `{$tableRepliesUpg}`, `{$tableDoubtsUpg}`");

$mig86Upg = new AddDoubtResolutionTablesMigration($testWpdb);
$mig87Upg = new AddDoubtLifecycleCycleAndActionFieldsMigration($testWpdb);

// Step 1: Establish baseline 8.6.0 schema
$mig86Upg->up();
assertMig($testWpdb->get_var("SHOW TABLES LIKE '{$tableDoubtsUpg}'") === $tableDoubtsUpg, "Upgrade: Baseline 8.6.0 doubts table established", $assertions, $passes);
assertMig($testWpdb->get_var("SHOW TABLES LIKE '{$tableRepliesUpg}'") === $tableRepliesUpg, "Upgrade: Baseline 8.6.0 replies table established", $assertions, $passes);

// Verify baseline 8.6.0 schema has no 8.7.0 cycle or action fields
$baseline86Cols = $testWpdb->get_col("SHOW COLUMNS FROM `{$tableDoubtsUpg}`");
assertMig(!in_array('resolution_count', $baseline86Cols, true), "Upgrade: Baseline 8.6.0 doubts table lacks resolution_count", $assertions, $passes);
assertMig(!in_array('reopen_count', $baseline86Cols, true), "Upgrade: Baseline 8.6.0 doubts table lacks reopen_count", $assertions, $passes);
assertMig(!in_array('last_action_id', $baseline86Cols, true), "Upgrade: Baseline 8.6.0 doubts table lacks last_action_id", $assertions, $passes);

// Step 2: Populate representative pre-existing doubts and replies (legacy data before 8.7.0)
$now = current_time('mysql');

$testWpdb->insert($tableDoubtsUpg, [
    'doubt_uid'               => 'dbt_pre_860_alpha',
    'action_id'               => 'act_pre_860_alpha',
    'student_id'              => 96,
    'course_id'               => 101,
    'lesson_id'               => 202,
    'subject_name'            => 'Physics',
    'topic_name'              => 'Rotational Dynamics',
    'reference_type'          => 'video_timestamp',
    'video_timestamp_seconds' => 75,
    'title'                   => 'Why does angular momentum remain conserved here?',
    'content'                 => 'Torque is zero about the center of mass. Please verify external forces.',
    'status'                  => 'open',
    'replies_count'           => 0,
    'last_activity_at'        => $now,
    'created_at'              => $now,
    'updated_at'              => $now,
]);
$doubt1Id = (int) $testWpdb->insert_id;

$testWpdb->insert($tableDoubtsUpg, [
    'doubt_uid'               => 'dbt_pre_860_beta',
    'action_id'               => 'act_pre_860_beta',
    'student_id'              => 96,
    'course_id'               => 101,
    'lesson_id'               => 203,
    'subject_name'            => 'Chemistry',
    'topic_name'              => 'Thermodynamics',
    'reference_type'          => 'general',
    'title'                   => 'Entropy change in reversible adiabatic process',
    'content'                 => 'Since dQ = 0 and process is reversible, is dS strictly zero?',
    'status'                  => 'answered',
    'assigned_tutor_id'       => 1,
    'replies_count'           => 1,
    'last_activity_at'        => $now,
    'created_at'              => $now,
    'updated_at'              => $now,
]);
$doubt2Id = (int) $testWpdb->insert_id;

$testWpdb->insert($tableRepliesUpg, [
    'reply_uid'   => 'rpl_pre_860_beta',
    'action_id'   => 'act_rpl_860_beta',
    'doubt_id'    => $doubt2Id,
    'author_id'   => 1,
    'author_role' => 'tutor',
    'content'     => 'Yes, for a reversible process dS = dQ_rev / T. Since dQ = 0, dS is identically zero (isentropic).',
    'created_at'  => $now,
    'updated_at'  => $now,
]);
$reply1Id = (int) $testWpdb->insert_id;

// Capture snapshots before upgrade
$preDoubt1 = $testWpdb->get_row("SELECT * FROM `{$tableDoubtsUpg}` WHERE id = {$doubt1Id}", ARRAY_A);
$preDoubt2 = $testWpdb->get_row("SELECT * FROM `{$tableDoubtsUpg}` WHERE id = {$doubt2Id}", ARRAY_A);
$preReply1 = $testWpdb->get_row("SELECT * FROM `{$tableRepliesUpg}` WHERE id = {$reply1Id}", ARRAY_A);

assertMig($preDoubt1 !== null && $preDoubt2 !== null && $preReply1 !== null, "Upgrade: 8.6.0 pre-migration fixtures populated successfully", $assertions, $passes);

// Step 3: Run forward migration 8.7.0 on populated tables
echo "\n--- Applying 8.7.0 Forward Migration to Populated 8.6.0 Database ---\n";
$mig87Upg->up();

// Verify tables and schema after upgrade
assertMig($testWpdb->get_var("SHOW TABLES LIKE '{$tableReceiptsUpg}'") === $tableReceiptsUpg, "Upgrade: receipts table created during upgrade", $assertions, $passes);

$upgDoubtsCols = $testWpdb->get_col("SHOW COLUMNS FROM `{$tableDoubtsUpg}`");
assertMig(in_array('resolution_count', $upgDoubtsCols, true), "Upgrade: resolution_count added to existing doubts table", $assertions, $passes);
assertMig(in_array('reopen_count', $upgDoubtsCols, true), "Upgrade: reopen_count added to existing doubts table", $assertions, $passes);
assertMig(in_array('last_action_id', $upgDoubtsCols, true), "Upgrade: last_action_id added to existing doubts table", $assertions, $passes);

// Step 4: Verify EXACT Record Preservation
echo "\n--- Verifying Exact Record Preservation ---\n";

$postDoubt1 = $testWpdb->get_row("SELECT * FROM `{$tableDoubtsUpg}` WHERE id = {$doubt1Id}", ARRAY_A);
$postDoubt2 = $testWpdb->get_row("SELECT * FROM `{$tableDoubtsUpg}` WHERE id = {$doubt2Id}", ARRAY_A);
$postReply1 = $testWpdb->get_row("SELECT * FROM `{$tableRepliesUpg}` WHERE id = {$reply1Id}", ARRAY_A);

// Verify Doubt 1 preservation
assertMig((int)$postDoubt1['id'] === (int)$preDoubt1['id'], "Preservation: Doubt 1 ID preserved", $assertions, $passes);
assertMig($postDoubt1['doubt_uid'] === $preDoubt1['doubt_uid'], "Preservation: Doubt 1 UID preserved", $assertions, $passes);
assertMig((int)$postDoubt1['student_id'] === 96, "Preservation: Doubt 1 student_id preserved (96)", $assertions, $passes);
assertMig($postDoubt1['title'] === $preDoubt1['title'], "Preservation: Doubt 1 title preserved verbatim", $assertions, $passes);
assertMig($postDoubt1['content'] === $preDoubt1['content'], "Preservation: Doubt 1 content preserved verbatim", $assertions, $passes);
assertMig((int)$postDoubt1['video_timestamp_seconds'] === 75, "Preservation: Doubt 1 video timestamp preserved (75s)", $assertions, $passes);
assertMig((int)$postDoubt1['resolution_count'] === 0, "Preservation: Doubt 1 resolution_count initialized to default 0", $assertions, $passes);
assertMig((int)$postDoubt1['reopen_count'] === 0, "Preservation: Doubt 1 reopen_count initialized to default 0", $assertions, $passes);
assertMig($postDoubt1['last_action_id'] === null, "Preservation: Doubt 1 last_action_id initialized to NULL", $assertions, $passes);

// Verify Doubt 2 preservation
assertMig((int)$postDoubt2['id'] === (int)$preDoubt2['id'], "Preservation: Doubt 2 ID preserved", $assertions, $passes);
assertMig($postDoubt2['status'] === 'answered', "Preservation: Doubt 2 status preserved ('answered')", $assertions, $passes);
assertMig((int)$postDoubt2['replies_count'] === 1, "Preservation: Doubt 2 replies_count preserved (1)", $assertions, $passes);

// Verify Reply 1 preservation
assertMig((int)$postReply1['id'] === (int)$preReply1['id'], "Preservation: Reply 1 ID preserved", $assertions, $passes);
assertMig((int)$postReply1['doubt_id'] === $doubt2Id, "Preservation: Reply 1 doubt_id preserved ({$doubt2Id})", $assertions, $passes);
assertMig($postReply1['content'] === $preReply1['content'], "Preservation: Reply 1 content preserved verbatim", $assertions, $passes);

// Step 5: Verify Repeatability on Populated Upgraded Database
echo "\n--- Verifying Repeatability on Populated Upgraded Database ---\n";
$upgRerunSuccess = false;
try {
    $mig87Upg->up();
    $upgRerunSuccess = true;
} catch (\Throwable $e) {
    echo "  [INFO] Repeatability error: " . $e->getMessage() . "\n";
}
assertMig($upgRerunSuccess, "Upgrade: Rerunning 8.7.0 migration on populated database completed safely without error", $assertions, $passes);

$afterRerunCount = (int) $testWpdb->get_var("SELECT COUNT(*) FROM `{$tableDoubtsUpg}`");
assertMig($afterRerunCount === 2, "Upgrade: Table record count remains exactly 2 after rerun", $assertions, $passes);

// Clean up upgrade test tables
$testWpdb->query("DROP TABLE IF EXISTS `{$tableReceiptsUpg}`, `{$tableRepliesUpg}`, `{$tableDoubtsUpg}`");

echo "\n====================================================================\n";
echo "  ISOLATED MIGRATION TEST SUMMARY: {$passes} / {$assertions} ASSERTIONS PASSED\n";
echo "====================================================================\n";

if ($passes !== $assertions) {
    exit(1);
}
exit(0);
