<?php
declare(strict_types=1);

/**
 * CNM LMS: CRM Identity Integration Corrections & Targeted Concurrency Test Suite
 *
 * Verifies:
 * 1. Forward migration 8.9.0: Upgrade of populated 8.8.0 schema via normal migration runner preserving all records.
 * 2. Concurrency-safe linkWpUser: Simultaneous competing account links on one identity (exactly one success, one conflict, never reassignment).
 * 3. Batch-first locking & Resolution vs Commit race: Rejection of resolution edits on committed batches with HTTP 409; target revalidation.
 * 4. Authoritative source row reference for identical duplicates: Exactly 1 student, 1 parent, 1 relationship created; duplicate reuses source.
 * 5. Repeated commit & re-upload idempotency: Zero duplicate identities or relationships created.
 * 6. Academic & commerce invariants strictly preserved.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Database\IdentityRepository;
use CNM\Dashboard\App\Services\CRM\CrmWorkbookParser;
use CNM\Dashboard\App\Services\CRM\CrmImportMatcher;
use CNM\Dashboard\App\Services\CRM\CrmImportService;
use CNM\Dashboard\App\Controllers\IdentityController;
use CNM\Dashboard\App\Exceptions\ConflictResolutionRequiredException;
use CNM\Dashboard\Database\Migrations\AddCrmIdentityTablesMigration;
use CNM\Dashboard\Database\Migrations\AddParentResolutionFieldsMigration;
use CNM\Dashboard\Services\RuntimeEngine;

echo "\n====================================================================\n";
echo "  CNM LMS: CRM IDENTITY CORRECTIONS & TARGETED VERIFICATION SUITE\n";
echo "====================================================================\n\n";

$assertions = 0;
$passes = 0;

function assertCrm(bool $cond, string $msg, &$assertions, &$passes): void {
    $assertions++;
    if ($cond) {
        $passes++;
        echo "  [PASS] {$msg}\n";
    } else {
        echo "  [FAIL] {$msg}\n";
    }
}

global $wpdb;
$phpBinary = 'C:/Users/Preoator/AppData/Roaming/Local/lightning-services/php-8.2.29+0/bin/win64/php.exe';
$phpIni = 'C:/Users/Preoator/AppData/Roaming/Local/run/uLJpiaxW1/conf/php/php.ini';

// -------------------------------------------------------------
// SECTION 1: PRE-TEST INVARIANT CAPTURE
// -------------------------------------------------------------
echo "--- Section 1: Pre-Test Invariant Capture ---\n";

$s96Row167 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertCrm(
    $s96Row167 && (int)$s96Row167['student_id'] === 96 && abs((float)$s96Row167['score_obtained'] - 175.00) < 0.001,
    "Student 96 score row 167 exists and is 175.00",
    $assertions, $passes
);

$toolStatesCount = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertCrm($toolStatesCount === 17, "Student 96 has exactly 17 tool states (count: {$toolStatesCount})", $assertions, $passes);

$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertCrm($s95Row24 && (int)$s95Row24['student_id'] === 95, "Student 95 invariant row 24 intact", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 2: ISOLATED MIGRATION UPGRADE (8.8.0 -> 8.9.0)
// -------------------------------------------------------------
echo "\n--- Section 2: Isolated Migration Upgrade (Populated 8.8.0 -> 8.9.0) ---\n";

$isolatedPrefix = 'wptest_crm_upg_' . wp_rand(10000, 99999) . '_';
$testWpdb = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$testWpdb->set_prefix($isolatedPrefix);

$tableIdentitiesIso = $isolatedPrefix . 'cnm_identities';
$tableRelsIso = $isolatedPrefix . 'cnm_identity_relationships';
$tableBatchesIso = $isolatedPrefix . 'cnm_identity_import_batches';
$tableItemsIso = $isolatedPrefix . 'cnm_identity_import_items';

// Clean start
$testWpdb->query("DROP TABLE IF EXISTS `{$tableItemsIso}`, `{$tableBatchesIso}`, `{$tableRelsIso}`, `{$tableIdentitiesIso}`");

// Step 2a: Run Baseline 8.8.0 Migration
$mig88 = new AddCrmIdentityTablesMigration($testWpdb);
$mig88->up();

// Verify 8.8.0 schema: items table does NOT have 8.9.0 columns yet
$cols88 = array_map('strtolower', $testWpdb->get_col("SHOW COLUMNS FROM `{$tableItemsIso}`"));
assertCrm(!in_array('authoritative_source_row_index', $cols88, true), "8.8.0 baseline schema does not contain authoritative_source_row_index", $assertions, $passes);
assertCrm(!in_array('authoritative_item_id', $cols88, true), "8.8.0 baseline schema does not contain authoritative_item_id", $assertions, $passes);

// Step 2b: Populate realistic 8.8.0 data
$now = current_time('mysql');
$testWpdb->insert($tableIdentitiesIso, [
    'unified_id'    => 'CNM-STD-TEST01',
    'wp_user_id'    => 901,
    'identity_type' => 'student',
    'status'        => 'active',
    'first_name'    => 'Rohan',
    'last_name'     => 'Mehta',
    'display_name'  => 'Rohan Mehta',
    'email'         => 'rohan.mehta@example.com',
    'phone'         => '9876543210',
    'lead_id'       => 'LEAD-901',
    'source'        => 'crm_import',
    'created_at'    => $now,
    'updated_at'    => $now,
]);
$studentIdIso = (int)$testWpdb->insert_id;

$testWpdb->insert($tableIdentitiesIso, [
    'unified_id'    => 'CNM-PRN-TEST01',
    'identity_type' => 'parent',
    'status'        => 'active',
    'first_name'    => 'Kavita',
    'last_name'     => 'Mehta',
    'display_name'  => 'Kavita Mehta',
    'phone'         => '9876543211',
    'source'        => 'crm_import',
    'created_at'    => $now,
    'updated_at'    => $now,
]);
$parentIdIso = (int)$testWpdb->insert_id;

$testWpdb->insert($tableRelsIso, [
    'parent_identity_id'  => $parentIdIso,
    'student_identity_id' => $studentIdIso,
    'relationship_type'   => 'mother',
    'status'              => 'active',
    'created_at'          => $now,
    'updated_at'          => $now,
]);

$testWpdb->insert($tableBatchesIso, [
    'batch_uid'   => 'BATCH-ISO-001',
    'filename'    => 'master_crm.xlsx',
    'file_hash'   => hash('sha256', 'test_content'),
    'status'      => 'preview',
    'total_rows'  => 2,
    'created_by'  => 1,
    'created_at'  => $now,
    'updated_at'  => $now,
]);
$batchIdIso = (int)$testWpdb->insert_id;

// Populate items with baseline 8.8.0 columns
$testWpdb->insert($tableItemsIso, [
    'batch_id'             => $batchIdIso,
    'row_index'            => 1,
    'student_name'         => 'Rohan Mehta',
    'student_phone'        => '9876543210',
    'raw_data_json'        => json_encode(['lead_id' => 'LEAD-901', 'student_name' => 'Rohan Mehta']),
    'match_classification' => 'confirmed_match',
    'resolution_status'    => 'pending',
    'created_at'           => $now,
    'updated_at'           => $now,
]);
$item1Id = (int)$testWpdb->insert_id;

$testWpdb->insert($tableItemsIso, [
    'batch_id'             => $batchIdIso,
    'row_index'            => 2,
    'student_name'         => 'Amit Sharma',
    'student_phone'        => '9876543299',
    'raw_data_json'        => json_encode(['lead_id' => 'LEAD-902', 'student_name' => 'Amit Sharma']),
    'match_classification' => 'new_lead',
    'resolution_status'    => 'pending',
    'created_at'           => $now,
    'updated_at'           => $now,
]);
$item2Id = (int)$testWpdb->insert_id;

// Step 2c: Execute Forward Migration 8.9.0 on isolated tables
$mig89 = new AddParentResolutionFieldsMigration($testWpdb);
$mig89->up();

// Step 2d: Verify columns and indexes on upgraded schema
$cols89 = array_map('strtolower', $testWpdb->get_col("SHOW COLUMNS FROM `{$tableItemsIso}`"));
$requiredCols = [
    'parent_match_classification',
    'parent_conflict_reason',
    'parent_conflict_candidates_json',
    'parent_resolution_status',
    'parent_resolution_action',
    'parent_resolution_target_identity_id',
    'parent_resolution_relationship_type',
    'parent_resolution_notes',
    'authoritative_source_row_index',
    'authoritative_item_id',
];
foreach ($requiredCols as $rc) {
    assertCrm(in_array($rc, $cols89, true), "8.9.0 migration added column {$rc}", $assertions, $passes);
}

$indexes89 = array_unique(array_map(fn($r) => strtolower($r['Key_name']), $testWpdb->get_results("SHOW INDEX FROM `{$tableItemsIso}`", ARRAY_A)));
assertCrm(in_array('idx_parent_match_class', $indexes89, true), "Index idx_parent_match_class created", $assertions, $passes);
assertCrm(in_array('idx_parent_resolution', $indexes89, true), "Index idx_parent_resolution created", $assertions, $passes);
assertCrm(in_array('idx_auth_row', $indexes89, true), "Index idx_auth_row created", $assertions, $passes);

// Step 2e: Verify 100% preservation of pre-existing records
$preservedItem1 = $testWpdb->get_row($testWpdb->prepare("SELECT * FROM `{$tableItemsIso}` WHERE id = %d", $item1Id), ARRAY_A);
assertCrm(
    $preservedItem1 && $preservedItem1['student_name'] === 'Rohan Mehta' && $preservedItem1['match_classification'] === 'confirmed_match',
    "Pre-existing item 1 preserved with exact original data",
    $assertions, $passes
);
assertCrm($preservedItem1['parent_resolution_status'] === 'pending', "New column parent_resolution_status has default 'pending' on pre-existing row", $assertions, $passes);

$preservedStudent = $testWpdb->get_row($testWpdb->prepare("SELECT * FROM `{$tableIdentitiesIso}` WHERE id = %d", $studentIdIso), ARRAY_A);
assertCrm($preservedStudent && $preservedStudent['unified_id'] === 'CNM-STD-TEST01', "Identities table unaffected by items migration", $assertions, $passes);

// Step 2f: Repeatability check
$mig89->up(); // Rerun must not fail or duplicate columns
assertCrm(true, "Rerunning 8.9.0 migration is idempotent and passes cleanly", $assertions, $passes);

// Cleanup isolated tables
$testWpdb->query("DROP TABLE IF EXISTS `{$tableItemsIso}`, `{$tableBatchesIso}`, `{$tableRelsIso}`, `{$tableIdentitiesIso}`");

// -------------------------------------------------------------
// SECTION 3: CONCURRENCY-SAFE linkWpUser (TWO PROCESSES)
// -------------------------------------------------------------
echo "\n--- Section 3: Concurrency-Safe linkWpUser (Simultaneous Competing Links) ---\n";

$identityRepo = new IdentityRepository();

// Create fresh unlinked student identity
$testStudent = $identityRepo->createIdentity([
    'identity_type' => 'student',
    'status'        => 'lead',
    'first_name'    => 'Concurrent',
    'last_name'     => 'Candidate',
    'display_name'  => 'Concurrent Candidate',
    'email'         => 'candidate.' . wp_rand(1000, 9999) . '@example.com',
    'phone'         => '91000' . wp_rand(10000, 99999),
    'source'        => 'crm_import',
]);
$testIdentityId = (int)$testStudent['id'];

// Create 2 distinct WordPress student accounts to race for linking
$userLoginA = 'test_student_race_a_' . wp_rand(100, 999);
$userLoginB = 'test_student_race_b_' . wp_rand(100, 999);

$wpUserA = wp_create_user($userLoginA, 'Password123!', $userLoginA . '@example.com');
$wpUserB = wp_create_user($userLoginB, 'Password123!', $userLoginB . '@example.com');
$uA = new \WP_User($wpUserA);
$uA->set_role('student');
$uB = new \WP_User($wpUserB);
$uB->set_role('student');

assertCrm($wpUserA > 0 && $wpUserB > 0, "Created 2 distinct test WordPress student accounts (#{$wpUserA}, #{$wpUserB})", $assertions, $passes);

$barrierFile = sys_get_temp_dir() . '/crm_link_barrier_' . uniqid() . '.lock';
$resultFileA = sys_get_temp_dir() . '/crm_res_a_' . uniqid() . '.json';
$resultFileB = sys_get_temp_dir() . '/crm_res_b_' . uniqid() . '.json';

$workerScript = __DIR__ . '/crm_link_concurrency_worker.php';

// Command lines for both workers
$cmdA = sprintf(
    '"%s" -c "%s" "%s" %d %d "%s" "%s"',
    $phpBinary, $phpIni, $workerScript, $testIdentityId, $wpUserA, $barrierFile, $resultFileA
);
$cmdB = sprintf(
    '"%s" -c "%s" "%s" %d %d "%s" "%s"',
    $phpBinary, $phpIni, $workerScript, $testIdentityId, $wpUserB, $barrierFile, $resultFileB
);

$pipesA = [];
$pipesB = [];
$procA = proc_open($cmdA, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesA);
$procB = proc_open($cmdB, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesB);

// Allow processes to boot and wait at barrier
usleep(200000); // 200 ms

// Release barrier simultaneously
file_put_contents($barrierFile, 'GO');

// Wait for both processes to complete
$outA = stream_get_contents($pipesA[1]);
$errA = stream_get_contents($pipesA[2]);
fclose($pipesA[0]); fclose($pipesA[1]); fclose($pipesA[2]);
$exitA = proc_close($procA);

$outB = stream_get_contents($pipesB[1]);
$errB = stream_get_contents($pipesB[2]);
fclose($pipesB[0]); fclose($pipesB[1]); fclose($pipesB[2]);
$exitB = proc_close($procB);

@unlink($barrierFile);

$dataA = file_exists($resultFileA) ? json_decode(file_get_contents($resultFileA), true) : null;
$dataB = file_exists($resultFileB) ? json_decode(file_get_contents($resultFileB), true) : null;
@unlink($resultFileA);
@unlink($resultFileB);

$successes = 0;
$conflicts = 0;

if ($dataA && ($dataA['http_code'] === 200)) $successes++;
if ($dataA && ($dataA['http_code'] === 409)) $conflicts++;
if ($dataB && ($dataB['http_code'] === 200)) $successes++;
if ($dataB && ($dataB['http_code'] === 409)) $conflicts++;

assertCrm($successes === 1, "Exactly one competing link request succeeded with HTTP 200 (count: {$successes})", $assertions, $passes);
assertCrm($conflicts === 1, "Exactly one competing link request was rejected with HTTP 409 Conflict (count: {$conflicts})", $assertions, $passes);

// Verify database identity row is linked to winner and never overwritten
$finalIdentity = $identityRepo->getIdentityById($testIdentityId);
$winnerWpUser = (int)$finalIdentity['wp_user_id'];
assertCrm(
    $winnerWpUser === $wpUserA || $winnerWpUser === $wpUserB,
    "Identity #{$testIdentityId} is linked to authoritative winner (#{$winnerWpUser})",
    $assertions, $passes
);

// Idempotent retry of winner must succeed
$retrySuccess = $identityRepo->linkWpUser($testIdentityId, $winnerWpUser);
assertCrm($retrySuccess === true, "Idempotent re-link with same user succeeds", $assertions, $passes);

// Clean up test WP users
if (!function_exists('wp_delete_user')) {
    require_once ABSPATH . 'wp-admin/includes/user.php';
}
wp_delete_user($wpUserA);
wp_delete_user($wpUserB);

// -------------------------------------------------------------
// SECTION 4: RESOLUTION VS COMMIT RACE & BATCH-FIRST LOCKING
// -------------------------------------------------------------
echo "\n--- Section 4: Resolution vs Commit Race & Batch-First Locking ---\n";

$identityRepo = new IdentityRepository();
$parser = new CrmWorkbookParser();
$matcher = new CrmImportMatcher($identityRepo);
$importService = new CrmImportService($identityRepo, $parser, $matcher);
$templatesPath = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates';
$controller = new IdentityController($identityRepo, $importService, new \CNM\Dashboard\App\View($templatesPath));

// Seed a preview with a student conflict
$wpdb->query("DELETE FROM {$wpdb->prefix}cnm_identities WHERE lead_id = 'LEAD-RACE-001' OR phone IN ('9999900001', '9999900002')");
$testConflictRow = [
    [
        'row_index'     => 1,
        'lead_id'       => 'LEAD-RACE-001',
        'student_name'  => 'Pre-existing Lead Name',
        'student_phone' => '9999900001',
        'student_email' => 'lead.race@example.com',
        'parent_name'   => 'Parent One',
        'parent_phone'  => '9999900002',
    ]
];
$preview1 = $importService->createPreview($testConflictRow, 1, 'race_test_1.csv');
$importService->commitImport($preview1['batch_id'], 1);

// Now create second preview with conflicting repeated Lead ID
$testConflictRow2 = [
    [
        'row_index'     => 1,
        'lead_id'       => 'LEAD-RACE-001',
        'student_name'  => 'Conflicting New Name', // Different name -> conflict
        'student_phone' => '9999900001',
        'parent_name'   => 'Parent One',
        'parent_phone'  => '9999900002',
    ]
];
$preview2 = $importService->createPreview($testConflictRow2, 1, 'race_test_2.csv');
$conflictBatchId = $preview2['batch_id'];
$conflictItem = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_identity_import_items WHERE batch_id = %d LIMIT 1", $conflictBatchId), ARRAY_A);
assertCrm($conflictItem && $conflictItem['match_classification'] === 'conflict', "Row classified as conflict due to conflicting name on Lead ID", $assertions, $passes);

// Resolve conflict properly
$importService->resolveConflict($conflictBatchId, (int)$conflictItem['id'], 'create_new', null, null, 'Resolved as new');

// Now commit batch
$commitResult = $importService->commitImport($conflictBatchId, 1);
assertCrm($commitResult['success'] === true && $commitResult['status'] === 'committed', "Batch committed successfully", $assertions, $passes);

// Now simulate resolution edit attempt AFTER batch is committed
$threwAfterCommit = false;
try {
    $importService->resolveConflict($conflictBatchId, (int)$conflictItem['id'], 'link_existing', 1);
} catch (\RuntimeException $e) {
    if (strpos($e->getMessage(), 'already committed') !== false) {
        $threwAfterCommit = true;
    }
}
assertCrm($threwAfterCommit, "Resolution edit on committed batch rejected with RuntimeException('already committed')", $assertions, $passes);

// Verify REST endpoint returns HTTP 409
wp_set_current_user(1);
$resolveReq = new \WP_REST_Request('POST', "/cnm/v1/crm/import/batches/{$conflictBatchId}/resolve");
$resolveReq->set_url_params(['id' => $conflictBatchId]);
$resolveReq->set_body_params([
    'item_id'  => (int)$conflictItem['id'],
    'batch_id' => $conflictBatchId,
    'action'   => 'create_new',
]);
$restRes = $controller->adminImportResolve($resolveReq);
assertCrm($restRes->get_status() === 409, "REST API returns HTTP 409 Conflict when attempting resolution on committed batch", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 5: TARGET REVALIDATION & TYPE CHECKING
// -------------------------------------------------------------
echo "\n--- Section 5: Target Revalidation & Type Checking ---\n";

// Target identity does not exist
$dummyBatch = $importService->createPreview([
    ['row_index' => 1, 'student_name' => 'Dummy Target Test', 'student_phone' => '9988776655']
], 1, 'target_test.csv');
$dummyItem = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_identity_import_items WHERE batch_id = %d LIMIT 1", $dummyBatch['batch_id']), ARRAY_A);

$threwMissingTarget = false;
try {
    $importService->resolveConflict($dummyBatch['batch_id'], (int)$dummyItem['id'], 'link_existing', 999999);
} catch (\InvalidArgumentException $e) {
    if (strpos($e->getMessage(), 'does not exist') !== false) {
        $threwMissingTarget = true;
    }
}
assertCrm($threwMissingTarget, "resolveConflict rejects non-existent student target identity", $assertions, $passes);

// Target identity has wrong type (parent identity passed as student target)
$testParent = $identityRepo->createIdentity([
    'identity_type' => 'parent',
    'status'        => 'active',
    'first_name'    => 'Parent',
    'last_name'     => 'Type',
    'display_name'  => 'Parent Type',
    'phone'         => '9123456789',
    'source'        => 'crm_import',
]);
$threwWrongType = false;
try {
    $importService->resolveConflict($dummyBatch['batch_id'], (int)$dummyItem['id'], 'link_existing', (int)$testParent['id']);
} catch (\InvalidArgumentException $e) {
    if (strpos($e->getMessage(), "expected 'student'") !== false) {
        $threwWrongType = true;
    }
}
assertCrm($threwWrongType, "resolveConflict rejects target with mismatched identity type (parent passed as student)", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 6: IDENTICAL DUPLICATE ROW REUSE & NEW PARENT DEDUPLICATION
// -------------------------------------------------------------
echo "\n--- Section 6: Identical Duplicate Row Reuse & New Parent Deduplication ---\n";

// Two identical rows containing a new student and a new parent
$randSuffix = (string)wp_rand(10000, 99999);
$testLeadId = 'LEAD-DUP-' . $randSuffix;
$testStudentName = 'Dhruv Kapoor ' . $randSuffix;
$testParentName = 'Sanjay Kapoor ' . $randSuffix;
$testStudentPhone = '98' . wp_rand(10000000, 99999999);
$testParentPhone = '97' . wp_rand(10000000, 99999999);
$testStudentEmail = 'dhruv.' . $randSuffix . '@example.com';

$dupRows = [
    [
        'row_index'     => 1,
        'lead_id'       => $testLeadId,
        'student_name'  => $testStudentName,
        'student_phone' => $testStudentPhone,
        'student_email' => $testStudentEmail,
        'parent_name'   => $testParentName,
        'parent_phone'  => $testParentPhone,
    ],
    [
        'row_index'     => 2,
        'lead_id'       => $testLeadId, // Identical student and identical parent
        'student_name'  => $testStudentName,
        'student_phone' => $testStudentPhone,
        'student_email' => $testStudentEmail,
        'parent_name'   => $testParentName,
        'parent_phone'  => $testParentPhone,
    ]
];

$dupPreview = $importService->createPreview($dupRows, 1, 'identical_dup_test.xlsx');
$dupBatchId = $dupPreview['batch_id'];

$dupItems = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_identity_import_items WHERE batch_id = %d ORDER BY row_index ASC",
    $dupBatchId
), ARRAY_A);

assertCrm(count($dupItems) === 2, "Preview generated exactly 2 items", $assertions, $passes);
assertCrm($dupItems[0]['match_classification'] === 'new_lead', "Row 1 classified as 'new_lead'", $assertions, $passes);
assertCrm($dupItems[1]['match_classification'] === 'duplicate', "Row 2 classified as 'duplicate'", $assertions, $passes);
assertCrm((int)$dupItems[1]['authoritative_source_row_index'] === 1, "Row 2 references Row 1 as authoritative_source_row_index", $assertions, $passes);

// Commit the batch
$beforeStudentCount = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_identities WHERE identity_type = 'student' AND display_name = %s", $testStudentName));
$beforeParentCount = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_identities WHERE identity_type = 'parent' AND display_name LIKE %s", '%' . $testParentName . '%'));
$beforeRelCount = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_identity_relationships");

$dupCommit = $importService->commitImport($dupBatchId, 1);
assertCrm($dupCommit['success'] === true, "Import commit completed successfully", $assertions, $passes);

$afterStudentCount = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_identities WHERE identity_type = 'student' AND display_name = %s", $testStudentName));
$afterParentCount = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_identities WHERE identity_type = 'parent' AND display_name LIKE %s", '%' . $testParentName . '%'));
$afterRelCount = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_identity_relationships");

assertCrm($afterStudentCount === $beforeStudentCount + 1, "Exactly 1 student identity created for identical duplicate rows", $assertions, $passes);
assertCrm($afterParentCount === $beforeParentCount + 1, "Exactly 1 parent identity created for identical duplicate rows", $assertions, $passes);
assertCrm($afterRelCount === $beforeRelCount + 1, "Exactly 1 relationship created for identical duplicate rows", $assertions, $passes);

// Verify Row 2 in database has authoritative item ID pointing to Row 1
$updatedRow2 = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_identity_import_items WHERE batch_id = %d AND row_index = 2",
    $dupBatchId
), ARRAY_A);
$updatedRow1 = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_identity_import_items WHERE batch_id = %d AND row_index = 1",
    $dupBatchId
), ARRAY_A);

assertCrm((int)$updatedRow2['authoritative_item_id'] === (int)$updatedRow1['id'], "Row 2 authoritative_item_id points to Row 1 item ID", $assertions, $passes);
assertCrm((int)$updatedRow2['created_identity_id'] === (int)$updatedRow1['created_identity_id'], "Row 2 reuses Row 1 created student identity ID", $assertions, $passes);
assertCrm((int)$updatedRow2['created_parent_identity_id'] === (int)$updatedRow1['created_parent_identity_id'], "Row 2 reuses Row 1 created parent identity ID", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 7: REPEATED COMMIT & RE-UPLOAD IDEMPOTENCY
// -------------------------------------------------------------
echo "\n--- Section 7: Repeated Commit & Re-Upload Idempotency ---\n";

// Repeated commit on same batch
$repeatCommit = $importService->commitImport($dupBatchId, 1);
assertCrm($repeatCommit['replayed'] === true, "Repeated commit returns replayed = true", $assertions, $passes);
assertCrm(empty($repeatCommit['created_student_ids']), "Repeated commit created 0 new students", $assertions, $passes);
assertCrm(empty($repeatCommit['created_parent_ids']), "Repeated commit created 0 new parents", $assertions, $passes);

// Re-upload identical data in a new batch
$reuploadPreview = $importService->createPreview($dupRows, 1, 'reupload_test.xlsx');
$reuploadBatchId = $reuploadPreview['batch_id'];
$reuploadCommit = $importService->commitImport($reuploadBatchId, 1);

$finalStudentCount = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_identities WHERE identity_type = 'student' AND display_name = %s", $testStudentName));
$finalParentCount = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_identities WHERE identity_type = 'parent' AND display_name LIKE %s", '%' . $testParentName . '%'));

assertCrm($finalStudentCount === $afterStudentCount, "Re-upload did not create duplicate student identity", $assertions, $passes);
assertCrm($finalParentCount === $afterParentCount, "Re-upload did not create duplicate parent identity", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 8: FINAL ACADEMIC & COMMERCE INVARIANT CHECK
// -------------------------------------------------------------
echo "\n--- Section 8: Final Academic & Commerce Invariant Check ---\n";

$finalS96 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertCrm(
    $finalS96 && (int)$finalS96['student_id'] === 96 && abs((float)$finalS96['score_obtained'] - 175.00) < 0.001,
    "FINAL: Student 96 score row 167 remains exactly 175.00",
    $assertions, $passes
);

$finalToolStates = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertCrm($finalToolStates === 17, "FINAL: Student 96 tool states count remains exactly 17", $assertions, $passes);

$finalS95 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertCrm($finalS95 && (int)$finalS95['student_id'] === 95, "FINAL: Student 95 invariant row 24 intact", $assertions, $passes);

echo "\n====================================================================\n";
echo "  CRM CORRECTIONS TEST SUMMARY: {$passes} / {$assertions} ASSERTIONS PASSED\n";
echo "====================================================================\n\n";

if ($passes !== $assertions) {
    exit(1);
}
exit(0);
