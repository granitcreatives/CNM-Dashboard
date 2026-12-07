<?php
declare(strict_types=1);

/**
 * CNM LMS Sprint 1: Learning Ledger Correlation ID Widening Migration (8.5.0) Verification Test
 *
 * Verifies:
 * 1. Pre-Test Invariant Capture (Students 95 and 96 preserved, existing ledger rows intact).
 * 2. Disposable Table Verification of Migration 8.5.0:
 *    - Starting with CHAR(36), migration up() widens correlation_id to VARCHAR(64).
 *    - All existing rows and correlation IDs are preserved without data corruption or truncation.
 *    - Checkpoint correlation IDs (> 36 characters up to 64 chars) insert and query successfully.
 * 3. Live Database Upgrade via TableInstaller:
 *    - Upgrades schema version from 8.4.0 to 8.5.0.
 *    - Raw DB persistence of _cnm_db_version is 8.5.0.
 *    - Existing 663 ledger rows preserved.
 *    - Postconditions pass: cnm_learning_ledger.correlation_id is varchar(64) nullable.
 * 4. Post-Test Invariant Verification (Students 95 and 96 preserved).
 */

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\Database\Migrator;
use CNM\Dashboard\Database\VersionManager;
use CNM\Dashboard\Database\SchemaInspector;
use CNM\Dashboard\Database\TableInstaller;
use CNM\Dashboard\Database\Migrations\AddWidenLearningLedgerCorrelationIdMigration;

global $wpdb;

$assertionCount = 0;
function assertMigration(bool $condition, string $description): void {
    global $assertionCount;
    $assertionCount++;
    if (!$condition) {
        echo "  X [FAIL] {$description}" . PHP_EOL;
        throw new RuntimeException("Assertion failed: {$description}");
    }
    echo "  [PASS] {$description}" . PHP_EOL;
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  CNM LMS: LEARNING LEDGER CORRELATION ID WIDENING (8.5.0) TEST" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Test Invariant Capture
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 1: Pre-Test Invariants ---" . PHP_EOL;

$preS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertMigration(!empty($preS96Score), "Student 96 score row 167 exists before test");
assertMigration((float)$preS96Score['score_obtained'] === 175.00, "Student 96 score row 167 score is 175.00");

$preS96ToolCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertMigration($preS96ToolCount === 17, "Student 96 has exactly 17 universal tool state rows");

$preS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24 AND student_id = 95", ARRAY_A);
assertMigration(!empty($preS95Row24), "Student 95 tool state invariant row 24 exists");

$preLedgerCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger");
assertMigration($preLedgerCount > 0, "Learning ledger has existing rows (count: {$preLedgerCount})");

$vm = new VersionManager('_cnm_db_version', $wpdb);
$currentVer = $vm->getCurrentVersion();
echo "  Current DB Schema Version: {$currentVer}" . PHP_EOL;
assertMigration(version_compare($currentVer, '8.4.0', '>='), "Current DB version is at least 8.4.0");

// -----------------------------------------------------------------------------
// SECTION 2: Disposable Table Test (Exercises Migration Logic in Isolation)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 2: Disposable Table Test ---" . PHP_EOL;

$disposableTable = $wpdb->prefix . 'test_disp_learning_ledger';
$wpdb->query("DROP TABLE IF EXISTS `{$disposableTable}`");

// Create table with CHAR(36) correlation_id to simulate pre-widened state
$charset = $wpdb->get_charset_collate();
$createSql = "CREATE TABLE `{$disposableTable}` (
    event_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id BIGINT UNSIGNED NOT NULL,
    event_type VARCHAR(64) NOT NULL,
    event_version SMALLINT UNSIGNED DEFAULT 1,
    correlation_id CHAR(36) NULL,
    category VARCHAR(32) NOT NULL,
    importance VARCHAR(16) NOT NULL DEFAULT 'low',
    title VARCHAR(255) NULL,
    subtitle VARCHAR(255) NULL,
    score DECIMAL(5, 2) DEFAULT 0.00,
    xp_earned INT DEFAULT 0,
    visibility TINYINT UNSIGNED NOT NULL DEFAULT 31,
    payload_json TEXT NOT NULL,
    metadata_json TEXT NULL,
    occurred_at DATETIME NOT NULL,
    PRIMARY KEY (event_id, occurred_at),
    KEY idx_correlation (correlation_id)
) {$charset};";

$wpdb->query($createSql);
assertMigration(empty($wpdb->last_error), "Created disposable table with CHAR(36) correlation_id");

// Verify starting column definition is CHAR(36)
$dispCol = $wpdb->get_row("SHOW COLUMNS FROM `{$disposableTable}` LIKE 'correlation_id'", ARRAY_A);
assertMigration(strtolower($dispCol['Type']) === 'char(36)', "Disposable table column is char(36)");

// Seed disposable table with existing rows (standard 36-char UUIDs, nulls)
$wpdb->insert($disposableTable, [
    'student_id'     => 95,
    'event_type'     => 'MISSION_GENERATED',
    'correlation_id' => '05cdd962-606b-452f-a6ed-4e9d5c099a3e',
    'category'       => 'academic',
    'payload_json'   => '{"test":"seed1"}',
    'occurred_at'    => '2026-10-24 01:00:00'
]);
$wpdb->insert($disposableTable, [
    'student_id'     => 96,
    'event_type'     => 'SYSTEM_RECOMMENDATION',
    'correlation_id' => null,
    'category'       => 'system',
    'payload_json'   => '{"test":"seed2"}',
    'occurred_at'    => '2026-10-24 01:05:00'
]);
$wpdb->insert($disposableTable, [
    'student_id'     => 95,
    'event_type'     => 'READINESS_CHANGED',
    'correlation_id' => 'eb18e64e-3db9-49fc-ae22-c38b7e1cb8ce',
    'category'       => 'metrics',
    'payload_json'   => '{"test":"seed3"}',
    'occurred_at'    => '2026-10-24 01:10:00'
]);

$dispCountBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$disposableTable}`");
assertMigration($dispCountBefore === 3, "Disposable table seeded with 3 rows");

// Create custom migration subclass pointing to the disposable table to test up()
$testMigration = new class($wpdb, $disposableTable) extends AddWidenLearningLedgerCorrelationIdMigration {
    private string $targetTable;
    public function __construct($wpdb, string $targetTable) {
        parent::__construct($wpdb);
        $this->targetTable = $targetTable;
    }
    public function prefix(string $table): string {
        return $this->targetTable;
    }
};

$testMigration->up();

// Verify column widened to varchar(64)
$dispColAfter = $wpdb->get_row("SHOW COLUMNS FROM `{$disposableTable}` LIKE 'correlation_id'", ARRAY_A);
assertMigration(strtolower($dispColAfter['Type']) === 'varchar(64)', "Disposable column successfully widened to varchar(64)");

// Verify row preservation
$dispCountAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$disposableTable}`");
assertMigration($dispCountAfter === 3, "Row count preserved in disposable table (3 rows)");

$row1 = $wpdb->get_row("SELECT * FROM `{$disposableTable}` WHERE student_id = 95 AND event_type = 'MISSION_GENERATED'", ARRAY_A);
assertMigration($row1['correlation_id'] === '05cdd962-606b-452f-a6ed-4e9d5c099a3e', "Existing 36-char correlation ID preserved intact");

// Test inserting a 64-character checkpoint correlation ID
$chkCorrelationId64 = 'chk_att_105_s3319_a1_abcdef0123456789abcdef0123456789abcdef01234567';
$chkCorrelationId64 = substr($chkCorrelationId64, 0, 64);
assertMigration(strlen($chkCorrelationId64) === 64, "Generated test checkpoint correlation ID is exactly 64 characters");

$wpdb->insert($disposableTable, [
    'student_id'     => 3319,
    'event_type'     => 'CHECKPOINT_SUBMITTED',
    'correlation_id' => $chkCorrelationId64,
    'category'       => 'assessment',
    'payload_json'   => '{"checkpoint_id":105,"score":100}',
    'occurred_at'    => '2026-10-24 01:15:00'
]);
if (!empty($wpdb->last_error)) {
    echo "  [ERROR on insert]: " . $wpdb->last_error . PHP_EOL;
}
assertMigration(empty($wpdb->last_error), "64-character correlation ID inserted into widened table without error");

$readBack = $wpdb->get_row($wpdb->prepare(
    "SELECT correlation_id FROM `{$disposableTable}` WHERE correlation_id = %s",
    $chkCorrelationId64
), ARRAY_A);
assertMigration(!empty($readBack) && $readBack['correlation_id'] === $chkCorrelationId64, "64-character correlation ID read back identically from database");

// Clean up disposable table
$wpdb->query("DROP TABLE IF EXISTS `{$disposableTable}`");

// -----------------------------------------------------------------------------
// SECTION 3: Live Application Upgrade via TableInstaller
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 3: Live TableInstaller Upgrade to 8.5.0 ---" . PHP_EOL;

// Run TableInstaller::install()
TableInstaller::install();

// Verify updated schema version
$liveVersion = $vm->getCurrentVersion();
echo "  Live DB Schema Version After Install: {$liveVersion}" . PHP_EOL;
assertMigration($liveVersion === '8.5.0', "Database schema version advanced to 8.5.0");

$rawVersion = $vm->getRawPersistedVersion();
assertMigration($rawVersion === '8.5.0', "Direct MySQL raw option query confirms 8.5.0 persisted");

// Verify live column definition on wp_cnm_learning_ledger
$liveLedgerTable = $wpdb->prefix . 'cnm_learning_ledger';
$liveCol = $wpdb->get_row("SHOW COLUMNS FROM `{$liveLedgerTable}` LIKE 'correlation_id'", ARRAY_A);
assertMigration(!empty($liveCol), "Column correlation_id exists on {$liveLedgerTable}");
assertMigration(strtolower($liveCol['Type']) === 'varchar(64)', "Column correlation_id is varchar(64) on {$liveLedgerTable}");
assertMigration(strtoupper($liveCol['Null']) === 'YES', "Column correlation_id is nullable on {$liveLedgerTable}");

// Verify postconditions via SchemaInspector
$inspector = new SchemaInspector($wpdb);
$realMigration = new AddWidenLearningLedgerCorrelationIdMigration($wpdb, $inspector);
$realMigration->assertPostconditions();
assertMigration(true, "All schema postconditions passed on live database");

// Verify row preservation on live table
$postLedgerCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$liveLedgerTable}`");
assertMigration($postLedgerCount === $preLedgerCount, "All pre-existing learning ledger rows preserved ({$postLedgerCount} rows)");

// Test inserting and querying a 64-char checkpoint correlation ID on live table
$liveTestCorrId = str_pad('chk_att_live_s96_a1_' . hash('sha256', 'live_test_seed'), 64, 'x');
$liveTestCorrId = substr($liveTestCorrId, 0, 64);
assertMigration(strlen($liveTestCorrId) === 64, "Live test checkpoint correlation ID is 64 characters");

$wpdb->insert($liveLedgerTable, [
    'student_id'     => 96,
    'event_type'     => 'CHECKPOINT_SUBMITTED',
    'event_version'  => 1,
    'correlation_id' => $liveTestCorrId,
    'category'       => 'checkpoint',
    'importance'     => 'medium',
    'title'          => 'Checkpoint Test Verification',
    'score'          => 100.00,
    'payload_json'   => json_encode(['verified' => true]),
    'occurred_at'    => current_time('mysql')
]);
assertMigration(empty($wpdb->last_error), "Successfully inserted 64-char checkpoint correlation ID into live ledger table");
$testInsertedId = $wpdb->insert_id;

$liveReadBack = $wpdb->get_row($wpdb->prepare(
    "SELECT event_id, correlation_id FROM `{$liveLedgerTable}` WHERE event_id = %d",
    $testInsertedId
), ARRAY_A);
assertMigration(!empty($liveReadBack) && $liveReadBack['correlation_id'] === $liveTestCorrId, "Live 64-char correlation ID retrieved identically");

// Clean up the temporary test event row to maintain exact ledger row state
$wpdb->delete($liveLedgerTable, ['event_id' => $testInsertedId]);
$finalLedgerCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$liveLedgerTable}`");
assertMigration($finalLedgerCount === $preLedgerCount, "Ledger row count restored to exact pre-test count ({$finalLedgerCount})");

// -----------------------------------------------------------------------------
// SECTION 4: Post-Test Invariants Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 4: Post-Test Invariants ---" . PHP_EOL;

$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertMigration(!empty($postS96Score), "Student 96 score row 167 exists after test");
assertMigration((float)$postS96Score['score_obtained'] === 175.00, "Student 96 score row 167 score is 175.00");

$postS96ToolCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertMigration($postS96ToolCount === 17, "Student 96 has exactly 17 universal tool state rows");

$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24 AND student_id = 95", ARRAY_A);
assertMigration(!empty($postS95Row24), "Student 95 tool state invariant row 24 exists");

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  [ALL PASSED] TOTAL ASSERTIONS: {$assertionCount}" . PHP_EOL;
echo "====================================================================" . PHP_EOL;
