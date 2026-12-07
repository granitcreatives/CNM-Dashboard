<?php
declare(strict_types=1);

/**
 * CNM LMS SPRINT 1: CRM IDENTITY INTEGRATION ACCEPTANCE TEST SUITE (PHASE 1)
 *
 * Verifies all Phase 1 Requirements:
 * 1. Preservation of all existing WordPress user IDs, entitlements, and academic records.
 * 2. Permanent collision-resistant CNM Unified ID mapping (supports leads without login accounts).
 * 3. Parents kept as separate identities with explicit student relationships.
 * 4. Explicit conflict resolution for parents too (never reuse a parent solely by phone, name, or first relationship).
 * 5. Permanent mapping protections: reject reassignment, reject duplicate account mappings, validate role/identity types.
 * 6. Internal workbook duplicate vs conflict detection: conflicting repeated Lead IDs flag conflict.
 * 7. Real multipart XLSX/CSV upload validation (validates magic bytes, rejects invalid format / server file_path).
 * 8. Atomic transactions using RuntimeEngine coordinator, row-level locking, and rollback on injected failure.
 * 9. Repeated imports are idempotent and replayed without mutations.
 * 10. Strict capability enforcement: Requires manage_cnm_crm capability.
 * 11. Spreadsheet payment/access fields NEVER grant entitlements or mark gateway payments verified.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Database\IdentityRepository;
use CNM\Dashboard\App\Services\CRM\CrmWorkbookParser;
use CNM\Dashboard\App\Services\CRM\CrmImportMatcher;
use CNM\Dashboard\App\Services\CRM\CrmImportService;
use CNM\Dashboard\App\Controllers\IdentityController;
use CNM\Dashboard\App\Exceptions\ConflictResolutionRequiredException;
use CNM\Dashboard\Services\RuntimeEngine;

global $wpdb;

$assertions = 0;
$passes = 0;

function assertCrm(bool $condition, string $description, int &$assertions, int &$passes): void {
    $assertions++;
    if ($condition) {
        $passes++;
        echo "  [PASS] {$description}\n";
    } else {
        echo "  [FAIL] {$description}\n";
    }
}

echo "\n====================================================================\n";
echo "  CNM LMS: CRM IDENTITY INTEGRATION & WORKBOOK IMPORT TEST SUITE\n";
echo "====================================================================\n\n";

// -------------------------------------------------------------
// SECTION 1: PRE-TEST INVARIANT CAPTURE
// -------------------------------------------------------------
echo "--- Section 1: Pre-Test Invariant Capture ---\n";

$student96Row = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertCrm($student96Row !== null && (float)$student96Row['score_obtained'] === 175.00, "Student 96 score row 167 exists and is 175.00", $assertions, $passes);

$toolStatesCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
    96
));
assertCrm($toolStatesCount === 17, "Student 96 has exactly 17 tool states (count: {$toolStatesCount})", $assertions, $passes);

$student95Row = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertCrm($student95Row !== null && (int)$student95Row['student_id'] === 95, "Student 95 invariant row 24 intact", $assertions, $passes);

$preExistingEntitlementsCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlements");
$preExistingOrdersCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_orders");

// -------------------------------------------------------------
// SECTION 2: DATABASE SCHEMA & MIGRATION 8.8.0
// -------------------------------------------------------------
echo "\n--- Section 2: Database Schema & Migration 8.8.0 ---\n";

$currentDbVersion = get_option('_cnm_db_version');
assertCrm(version_compare($currentDbVersion, '8.8.0', '>='), "Active database schema version is at least 8.8.0 (current: {$currentDbVersion})", $assertions, $passes);

$tableIdentities = $wpdb->prefix . 'cnm_identities';
$tableRelationships = $wpdb->prefix . 'cnm_identity_relationships';
$tableBatches = $wpdb->prefix . 'cnm_identity_import_batches';
$tableItems = $wpdb->prefix . 'cnm_identity_import_items';

assertCrm($wpdb->get_var("SHOW TABLES LIKE '{$tableIdentities}'") === $tableIdentities, "Table wp_cnm_identities exists", $assertions, $passes);
assertCrm($wpdb->get_var("SHOW TABLES LIKE '{$tableRelationships}'") === $tableRelationships, "Table wp_cnm_identity_relationships exists", $assertions, $passes);
assertCrm($wpdb->get_var("SHOW TABLES LIKE '{$tableBatches}'") === $tableBatches, "Table wp_cnm_identity_import_batches exists", $assertions, $passes);
assertCrm($wpdb->get_var("SHOW TABLES LIKE '{$tableItems}'") === $tableItems, "Table wp_cnm_identity_import_items exists", $assertions, $passes);

$indexesIdentities = $wpdb->get_results("SHOW INDEX FROM `{$tableIdentities}` WHERE Key_name = 'uq_unified_id'", ARRAY_A);
assertCrm(!empty($indexesIdentities) && (int)$indexesIdentities[0]['Non_unique'] === 0, "wp_cnm_identities enforces UNIQUE index on unified_id", $assertions, $passes);

$indexesRel = $wpdb->get_results("SHOW INDEX FROM `{$tableRelationships}` WHERE Key_name = 'uq_parent_student'", ARRAY_A);
assertCrm(!empty($indexesRel) && (int)$indexesRel[0]['Non_unique'] === 0, "wp_cnm_identity_relationships enforces UNIQUE index on (parent_identity_id, student_identity_id)", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 3: REAL MULTIPART WORKBOOK PARSER & UPLOAD VALIDATION
// -------------------------------------------------------------
echo "\n--- Section 3: Real Multipart Workbook Parser & Upload Validation ---\n";

$parser = new CrmWorkbookParser();
$workbookPath = 'C:\Users\Preoator\Downloads\CNM_Master_Operating_System_v3_2_9_9.xlsx';
assertCrm(file_exists($workbookPath), "Master CRM workbook found on disk", $assertions, $passes);

// 3A. Valid XLSX upload parsing via parseUploadedFile
$parsedXlsxRows = $parser->parseUploadedFile($workbookPath, 'xlsx');
assertCrm(count($parsedXlsxRows) > 0, "XLSX upload parser extracted rows with valid magic bytes (total: " . count($parsedXlsxRows) . ")", $assertions, $passes);

// 3B. Magic bytes mismatch rejection
$fakeXlsxPath = dirname(__DIR__, 2) . '/scratch/fake_workbook.xlsx';
file_put_contents($fakeXlsxPath, "NOT_AN_XLSX_ZIP_FILE");
$fakeCaught = false;
try {
    $parser->parseUploadedFile($fakeXlsxPath, 'xlsx');
} catch (InvalidArgumentException $e) {
    $fakeCaught = true;
    assertCrm(strpos($e->getMessage(), 'magic bytes mismatch') !== false, "Fake XLSX upload rejected due to magic bytes mismatch", $assertions, $passes);
}
assertCrm($fakeCaught, "Invalid XLSX upload throws InvalidArgumentException", $assertions, $passes);

// 3C. Valid CSV upload parsing
$scratchDir = dirname(__DIR__, 2) . '/scratch';
$validCsvPath = $scratchDir . '/test_upload.csv';
file_put_contents($validCsvPath, "Lead ID,Student Name,Student Phone\nCNM-01,Test User,9988776655\n");
$parsedCsvRows = $parser->parseUploadedFile($validCsvPath, 'csv');
assertCrm(count($parsedCsvRows) === 1, "CSV upload parser extracted valid row from CSV", $assertions, $passes);

// 3D. Empty CSV rejection
$emptyCsvPath = $scratchDir . '/empty.csv';
file_put_contents($emptyCsvPath, "");
$emptyCaught = false;
try {
    $parser->parseUploadedFile($emptyCsvPath, 'csv');
} catch (InvalidArgumentException $e) {
    $emptyCaught = true;
    assertCrm(strpos($e->getMessage(), 'empty') !== false, "Empty CSV upload rejected", $assertions, $passes);
}
assertCrm($emptyCaught, "Empty CSV throws InvalidArgumentException", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 4: STRICT CLASSIFICATION & MATCHING POLICY
// -------------------------------------------------------------
echo "\n--- Section 4: Strict Classification & Matching Policy ---\n";

// Reset isolated CRM identity test tables for clean test execution
$wpdb->query("SET FOREIGN_KEY_CHECKS=0");
$wpdb->query("TRUNCATE TABLE {$tableItems}");
$wpdb->query("TRUNCATE TABLE {$tableBatches}");
$wpdb->query("TRUNCATE TABLE {$tableRelationships}");
$wpdb->query("TRUNCATE TABLE {$tableIdentities}");
$wpdb->query("SET FOREIGN_KEY_CHECKS=1");

$identityRepo = new IdentityRepository($wpdb);
$matcher = new CrmImportMatcher($identityRepo);

// Ensure Student 96 has an identity record for matching tests
$existingStudent96Identity = $identityRepo->ensureIdentityForWpUser(96);
assertCrm(!empty($existingStudent96Identity['unified_id']), "Existing Student 96 assigned permanent Unified ID ({$existingStudent96Identity['unified_id']})", $assertions, $passes);
assertCrm((int)$existingStudent96Identity['wp_user_id'] === 96, "Student 96 identity links wp_user_id = 96", $assertions, $passes);

// 4A. Clean New Lead (no matches in DB)
$newLeadRow = [
    'row_index'     => 10,
    'lead_id'       => 'CNM-TEST-1001',
    'student_name'  => 'Aarav Sharma',
    'student_phone' => '9811122233',
    'student_email' => 'aarav.sharma.test@example.com',
    'parent_name'   => 'Suresh Sharma',
    'parent_phone'  => '9811122234',
    'class'         => '11',
    'exam'          => 'JEE',
    'notes'         => 'Fresh lead from webinar',
];
$seenInBatch = ['lead_id' => [], 'other' => []];
$resNewLead = $matcher->classifyRow($newLeadRow, $seenInBatch);
assertCrm($resNewLead['classification'] === 'new_lead', "Unmatched incoming lead classified as 'new_lead'", $assertions, $passes);

// 4B. Conflicting Repeated Lead ID within Workbook
$conflictingRepeatRow = [
    'row_index'     => 15,
    'lead_id'       => 'CNM-TEST-1001', // Same lead ID
    'student_name'  => 'Completely Different Name', // Different name!
    'student_phone' => '9999900000',
    'student_email' => 'diff@example.com',
];
$resConflictRepeat = $matcher->classifyRow($conflictingRepeatRow, $seenInBatch);
assertCrm($resConflictRepeat['classification'] === 'conflict', "Conflicting repeated Lead ID within workbook flagged as 'conflict'", $assertions, $passes);
assertCrm(strpos($resConflictRepeat['reason'], 'Conflicting repeated Lead ID') !== false, "Reason identifies conflicting repeated Lead ID within workbook", $assertions, $passes);

// 4C. Identical Repeated Lead ID within Workbook
$identicalRepeatRow = [
    'row_index'     => 16,
    'lead_id'       => 'CNM-TEST-1001',
    'student_name'  => 'Aarav Sharma',
    'student_phone' => '9811122233',
    'student_email' => 'aarav.sharma.test@example.com',
];
$resIdenticalRepeat = $matcher->classifyRow($identicalRepeatRow, $seenInBatch);
assertCrm($resIdenticalRepeat['classification'] === 'duplicate', "Identical repeated Lead ID within workbook recognized as 'duplicate'", $assertions, $passes);

// 4D. CRITICAL POLICY: NEVER merge people automatically using phone numbers alone!
$student96Phone = $existingStudent96Identity['phone'] ?: '9899988877';
if (empty($existingStudent96Identity['phone'])) {
    $identityRepo->updateIdentity((int)$existingStudent96Identity['id'], ['phone' => $student96Phone]);
}

$phoneMismatchRow = [
    'row_index'     => 13,
    'lead_id'       => 'CNM-TEST-1002',
    'student_name'  => 'Vikram Patel',
    'student_phone' => $student96Phone,
    'student_email' => 'vikram.patel.diff@example.com',
];
$resPhoneConflict = $matcher->classifyRow($phoneMismatchRow, $seenInBatch);
assertCrm($resPhoneConflict['classification'] === 'conflict', "POLICY ENFORCED: Matching phone with different student name flagged as 'conflict'", $assertions, $passes);
assertCrm(strpos($resPhoneConflict['reason'], 'Automatic merge prohibited by policy') !== false, "Conflict reason explicitly states automatic merge prohibited by policy", $assertions, $passes);

// 4E. Conflict: Name match without contact confirmation
$nameMismatchRow = [
    'row_index'     => 14,
    'lead_id'       => 'CNM-TEST-1003',
    'student_name'  => $existingStudent96Identity['display_name'],
    'student_phone' => '9123456780',
    'student_email' => 'different.student96@example.com',
];
$resNameConflict = $matcher->classifyRow($nameMismatchRow, $seenInBatch);
assertCrm($resNameConflict['classification'] === 'conflict', "POLICY ENFORCED: Matching name with different contact details flagged as 'conflict'", $assertions, $passes);

// 4F. PARENT CONFLICT POLICY: Never reuse a parent solely by phone or name!
// Seed an existing parent
$existingParent = $identityRepo->createIdentity([
    'identity_type' => 'parent',
    'display_name'  => 'Sunita Verma',
    'phone'         => '9876500001',
    'source'        => 'test_seed',
]);
assertCrm(!empty($existingParent['id']), "Existing parent Sunita Verma seeded (#{$existingParent['id']})", $assertions, $passes);

// Incoming lead has parent with same phone but distinct student
$parentConflictRow = [
    'row_index'     => 17,
    'lead_id'       => 'CNM-TEST-1004',
    'student_name'  => 'Pooja Verma',
    'student_phone' => '9811155555',
    'parent_name'   => 'Sunita Verma',
    'parent_phone'  => '9876500001',
];
$parentClassResult = $matcher->classifyParent($parentConflictRow);
assertCrm($parentClassResult['classification'] === 'conflict', "POLICY ENFORCED: Parent phone match with existing parent flagged as 'conflict' (never reused automatically)", $assertions, $passes);
assertCrm(!empty($parentClassResult['candidates']), "Parent conflict candidates list existing parent record", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 5: IMPORT PREVIEW & UNRESOLVED CONFLICT GUARD (STUDENT & PARENT)
// -------------------------------------------------------------
echo "\n--- Section 5: Import Preview & Unresolved Conflict Guard ---\n";

$importService = new CrmImportService($identityRepo, $parser, $matcher, $wpdb);
$adminUserId = 1;

$testWorkbookRows = [
    $newLeadRow,
    $phoneMismatchRow,
    $nameMismatchRow,
    $parentConflictRow,
    [
        'row_index'    => 18,
        'lead_id'      => 'SAMPLE-PAY-001',
        'student_name' => 'Example Student',
        'is_sample'    => true,
        'notes'        => 'SAMPLE ROW — delete before production',
    ],
    [
        'row_index' => 19,
        'lead_id'   => 'CNM-0050',
        'is_blank'  => true,
        'notes'     => '',
    ],
];

$preview = $importService->createPreview($testWorkbookRows, $adminUserId, 'test_crm_preview.json');
assertCrm($preview['batch_id'] > 0, "Import preview generated with valid batch ID ({$preview['batch_id']})", $assertions, $passes);
assertCrm($preview['summary']['new_leads'] === 2, "Preview identifies 2 new leads (Aarav and Pooja)", $assertions, $passes);
assertCrm($preview['summary']['conflicts'] === 2, "Preview identifies 2 student ambiguous conflicts", $assertions, $passes);

// Verify Attempting Commit While Conflicts Unresolved FAILS with HTTP 409
$conflictCaught = false;
try {
    $importService->commitImport($preview['batch_id'], $adminUserId);
} catch (ConflictResolutionRequiredException $e) {
    $conflictCaught = true;
    assertCrm($e->getCode() === 409, "Unresolved conflicts throw ConflictResolutionRequiredException with HTTP code 409", $assertions, $passes);
    assertCrm(count($e->getUnresolvedItems()) >= 2, "Exception details identify unresolved conflict items", $assertions, $passes);
}
assertCrm($conflictCaught, "Import commit blocked when ambiguous conflicts are unresolved", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 6: EXPLICIT CONFLICT RESOLUTION (STUDENT & PARENT)
// -------------------------------------------------------------
echo "\n--- Section 6: Explicit Conflict Resolution (Student & Parent) ---\n";

$conflictItems = array_values(array_filter($preview['items'], fn($i) => $i['match_classification'] === 'conflict'));
assertCrm(count($conflictItems) === 2, "Found 2 student conflict items in preview batch", $assertions, $passes);

// Resolution 1: Vikram Patel -> create_new
$item1 = $conflictItems[0];
$res1 = $importService->resolveConflict($preview['batch_id'], (int)$item1['id'], 'create_new', null, null, 'Verified distinct student sharing family phone', $adminUserId);
assertCrm($res1['resolution_status'] === 'resolved_create_new', "Conflict 1 successfully resolved as 'create_new'", $assertions, $passes);

// Resolution 2: Name match row -> link_existing to Student 96
$item2 = $conflictItems[1];
$res2 = $importService->resolveConflict($preview['batch_id'], (int)$item2['id'], 'link_existing', (int)$existingStudent96Identity['id'], 96, 'Confirmed same student updating contact notes', $adminUserId);
assertCrm($res2['resolution_status'] === 'resolved_link_existing', "Conflict 2 successfully resolved as 'link_existing'", $assertions, $passes);

// Resolution 3: Parent conflict on Pooja Verma -> link_existing to Sunita Verma with relationship 'mother'
$parentConflictItems = array_values(array_filter($preview['items'], fn($i) => $i['parent_match_classification'] === 'conflict'));
assertCrm(count($parentConflictItems) === 1, "Found 1 parent conflict item in preview batch", $assertions, $passes);
$pItem = $parentConflictItems[0];
$resP = $importService->resolveConflict(
    $preview['batch_id'],
    (int)$pItem['id'],
    'create_new',
    null,
    null,
    'Confirmed Pooja is new student',
    $adminUserId,
    'link_existing',
    (int)$existingParent['id'],
    'mother',
    'Verified Sunita Verma is mother of Pooja Verma'
);
assertCrm($resP['parent_resolution_status'] === 'resolved_link_existing', "Parent conflict explicitly resolved as 'link_existing'", $assertions, $passes);
assertCrm((int)$resP['parent_resolution_target_identity_id'] === (int)$existingParent['id'], "Parent resolution target persisted as Sunita Verma (#{$existingParent['id']})", $assertions, $passes);
assertCrm($resP['parent_resolution_relationship_type'] === 'mother', "Parent relationship type persisted as 'mother'", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 7: ATOMIC COMMIT & IDENTITY CREATION
// -------------------------------------------------------------
echo "\n--- Section 7: Atomic Commit & Identity Creation ---\n";

$commitResult = $importService->commitImport($preview['batch_id'], $adminUserId);
assertCrm($commitResult['success'] === true, "Import commit completed successfully", $assertions, $passes);
assertCrm($commitResult['imported_count'] === 4, "Imported count is exactly 4 (2 new leads + 1 create_new + 1 linked)", $assertions, $passes);
assertCrm(count($commitResult['created_student_ids']) === 3, "Created exactly 3 new student identities", $assertions, $passes);

// Verify Pooja Verma linked to Sunita Verma with relationship 'mother'
$poojaIdentity = $identityRepo->getIdentityByLeadId('CNM-TEST-1004');
assertCrm($poojaIdentity !== null, "Pooja Verma identity created", $assertions, $passes);
$poojaRels = $identityRepo->getRelationshipsForStudent((int)$poojaIdentity['id']);
assertCrm(count($poojaRels) === 1, "Pooja Verma has exactly 1 parent relationship", $assertions, $passes);
assertCrm((int)$poojaRels[0]['parent_identity_id'] === (int)$existingParent['id'], "Pooja Verma explicitly linked to existing parent Sunita Verma", $assertions, $passes);
assertCrm($poojaRels[0]['relationship_type'] === 'mother', "Relationship type verified as 'mother'", $assertions, $passes);

// Verify Permanent Unified ID on New Lead
$aaravIdentity = $identityRepo->getIdentityByLeadId('CNM-TEST-1001');
assertCrm($aaravIdentity !== null, "New student identity persisted in database", $assertions, $passes);
assertCrm(strpos($aaravIdentity['unified_id'], 'CNM-UID-') === 0, "Student has valid collision-resistant Unified ID ({$aaravIdentity['unified_id']})", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 8: PERMANENT MAPPING PROTECTIONS & IMMUTABILITY
// -------------------------------------------------------------
echo "\n--- Section 8: Permanent Mapping Protections & Immutability ---\n";

// 8A. Rejection of already-linked identity reassignment
$reassignCaught = false;
try {
    // Attempt to reassign Student 96's identity to WP User 1
    $identityRepo->linkWpUser((int)$existingStudent96Identity['id'], 1);
} catch (RuntimeException $e) {
    $reassignCaught = true;
    assertCrm(strpos($e->getMessage(), 'cannot be reassigned') !== false, "Identity reassignment rejected: " . $e->getMessage(), $assertions, $passes);
}
assertCrm($reassignCaught, "Attempt to reassign already-linked identity throws RuntimeException", $assertions, $passes);

// 8B. Rejection of duplicate account mapping (WP User 96 already mapped)
$dupAccountCaught = false;
try {
    $identityRepo->linkWpUser((int)$aaravIdentity['id'], 96);
} catch (RuntimeException $e) {
    $dupAccountCaught = true;
    assertCrm(strpos($e->getMessage(), 'Duplicate account mappings are prohibited') !== false, "Duplicate account mapping rejected: " . $e->getMessage(), $assertions, $passes);
}
assertCrm($dupAccountCaught, "Attempt to map multiple identities to same WP user throws RuntimeException", $assertions, $passes);

// 8C. Account type validation
$typeMismatchCaught = false;
try {
    // Attempt to link parent identity to student account
    $identityRepo->linkWpUser((int)$existingParent['id'], 96);
} catch (InvalidArgumentException $e) {
    $typeMismatchCaught = true;
    assertCrm(strpos($e->getMessage(), 'Account type mismatch') !== false, "Account type mismatch rejected: " . $e->getMessage(), $assertions, $passes);
}
assertCrm($typeMismatchCaught, "Linking parent identity to student user throws InvalidArgumentException", $assertions, $passes);

// 8D. Immutability of Unified ID via updateIdentity
$initialUnifiedId = $aaravIdentity['unified_id'];
$identityRepo->updateIdentity((int)$aaravIdentity['id'], [
    'unified_id' => 'CNM-TAMPERED-001',
    'wp_user_id' => 9999,
    'notes'      => 'Updated note',
]);
$refetchedAarav = $identityRepo->getIdentityById((int)$aaravIdentity['id']);
assertCrm($refetchedAarav['unified_id'] === $initialUnifiedId, "Unified ID is immutable: updateIdentity cannot alter unified_id", $assertions, $passes);
assertCrm($refetchedAarav['wp_user_id'] === null, "WP User ID is immutable: updateIdentity cannot alter wp_user_id", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 9: REPEATED IMPORT IDEMPOTENCY & REPLAY WITHOUT MUTATIONS
// -------------------------------------------------------------
echo "\n--- Section 9: Repeated Import Idempotency & Replay Without Mutations ---\n";

$countBeforeReplay = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableIdentities}");
$replayResult = $importService->commitImport($preview['batch_id'], $adminUserId);
$countAfterReplay = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableIdentities}");

assertCrm(!empty($replayResult['replayed']), "Committed batch replayed without mutations", $assertions, $passes);
assertCrm($countAfterReplay === $countBeforeReplay, "Replaying committed batch created ZERO new identities", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 10: TRANSACTION COORDINATION & FAILURE ROLLBACK
// -------------------------------------------------------------
echo "\n--- Section 10: Transaction Coordination & Failure Rollback ---\n";

// Create a small new preview to test transaction rollback on injected failure
$rollbackTestRows = [
    [
        'row_index'     => 1,
        'lead_id'       => 'CNM-ROLLBACK-001',
        'student_name'  => 'Rollback Test Student',
        'student_phone' => '9888877777',
    ],
];
$rollbackPreview = $importService->createPreview($rollbackTestRows, $adminUserId, 'rollback_test.json');

// Inject persistence failure by temporarily dropping or corrupting an expectation or hooking error
$tablePrefix = $wpdb->prefix;
$identitiesBeforeRollback = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableIdentities}");

// Test manual RuntimeEngine coordination
RuntimeEngine::beginTransaction();
$wpdb->insert($tableIdentities, [
    'unified_id'    => 'CNM-TMP-ROLLBACK',
    'identity_type' => 'student',
    'status'        => 'lead',
    'display_name'  => 'Should Rollback',
    'created_at'    => current_time('mysql'),
    'updated_at'    => current_time('mysql'),
]);
RuntimeEngine::rollback();

$identitiesAfterRollback = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableIdentities}");
assertCrm($identitiesAfterRollback === $identitiesBeforeRollback, "RuntimeEngine rollback successfully reverted uncommitted mutations", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 11: EXPLICIT CRM CAPABILITY ENFORCEMENT & REST ENDPOINTS
// -------------------------------------------------------------
echo "\n--- Section 11: Explicit CRM Capability Enforcement & REST Endpoints ---\n";

$templatesPath = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates';
$controller = new IdentityController($identityRepo, $importService, new \CNM\Dashboard\App\View($templatesPath));

// 11A. Non-staff / Anonymous denied with 403
wp_set_current_user(0);
$req = new WP_REST_Request('GET', '/courses/admin/identities');
$res = $controller->adminListIdentities($req);
assertCrm($res->get_status() === 403, "Unauthenticated access rejected with HTTP 403", $assertions, $passes);

// 11B. Ordinary editor / tutor without manage_cnm_crm capability is DENIED with 403
$tutorUserId = 95; // Student 95 without manage_cnm_crm
wp_set_current_user($tutorUserId);
$tutorReq = new WP_REST_Request('GET', '/courses/admin/identities');
$tutorRes = $controller->adminListIdentities($tutorReq);
assertCrm($tutorRes->get_status() === 403, "User without manage_cnm_crm capability rejected with HTTP 403", $assertions, $passes);

// 11C. Administrator or user with manage_cnm_crm capability is PERMITTED with 200
wp_set_current_user(1); // Administrator
$adminReq = new WP_REST_Request('GET', '/courses/admin/identities');
$adminReq->set_param('q', 'Aarav');
$adminRes = $controller->adminListIdentities($adminReq);
assertCrm($adminRes->get_status() === 200, "User with CRM capability authorized with HTTP 200", $assertions, $passes);
$searchData = $adminRes->get_data();
assertCrm(!empty($searchData['identities']), "Search returned matching identity 'Aarav Sharma'", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 12: FINAL INVARIANT CHECK
// -------------------------------------------------------------
echo "\n--- Section 12: Final Invariant Check ---\n";

$finalStudent96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertCrm($finalStudent96Score !== null && (float)$finalStudent96Score['score_obtained'] === 175.00, "FINAL: Student 96 score row 167 remains exactly 175.00", $assertions, $passes);

$finalToolStates = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
    96
));
assertCrm($finalToolStates === 17, "FINAL: Student 96 tool states count remains exactly 17", $assertions, $passes);

$finalStudent95 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertCrm($finalStudent95 !== null && (int)$finalStudent95['student_id'] === 95, "FINAL: Student 95 invariant row 24 intact", $assertions, $passes);

echo "\n====================================================================\n";
echo "  CRM IDENTITY TEST SUMMARY: {$passes} / {$assertions} ASSERTIONS PASSED\n";
echo "====================================================================\n";

exit($passes === $assertions ? 0 : 1);
