<?php
declare(strict_types=1);

/**
 * CNM LMS SPRINT 1: CRM IDENTITY INTEGRATION BROWSER JOURNEY TEST RUNNER
 *
 * Exercises real application controls in headless Chrome:
 * 1. Admin navigates to /admin/identities.
 * 2. Previews Master XLSX workbook via native file upload: 501 blank formula rows parsed and ignored.
 * 3. Previews Test CRM workbook: flags student and parent ambiguous conflicts.
 * 4. Verifies commit is blocked when ambiguous conflicts are unresolved (HTTP 409).
 * 5. Explicitly resolves conflicts: student create_new, student link_existing, parent link_existing.
 * 6. Executes atomic commit: creates identities and explicit parent relationships.
 * 7. Searches identities in admin directory controls, confirming Unified IDs.
 * 8. Demonstrates repeated import idempotency without duplicate identity creation.
 * 9. Asserts all student records and score invariants remain completely untouched.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

global $wpdb;

$assertions = 0;
$passes = 0;

function assertBrw(bool $condition, string $description, int &$assertions, int &$passes): void {
    $assertions++;
    if ($condition) {
        $passes++;
        echo "  [PASS] {$description}\n";
    } else {
        echo "  [FAIL] {$description}\n";
    }
}

echo "\n====================================================================\n";
echo "  CNM LMS: CRM IDENTITY INTEGRATION REAL BROWSER CONTROLS JOURNEY   \n";
echo "====================================================================\n\n";

// -------------------------------------------------------------
// SECTION 1: PRE-TEST INVARIANT VERIFICATION
// -------------------------------------------------------------
echo "--- Section 1: Pre-Test Invariant Verification ---\n";

$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertBrw($s96Score !== null && (float)$s96Score['score_obtained'] === 175.00, "Student 96 score row 167 exists and is 175.00", $assertions, $passes);

$s96ToolStates = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
    96
));
assertBrw($s96ToolStates === 17, "Student 96 has exactly 17 tool states", $assertions, $passes);

$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertBrw($s95Row24 !== null && (int)$s95Row24['student_id'] === 95, "Student 95 invariant row 24 intact", $assertions, $passes);

$preExistingEntitlementsCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlements");
$preExistingOrdersCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_orders");

// -------------------------------------------------------------
// SECTION 2: FIXTURE SETUP
// -------------------------------------------------------------
echo "\n--- Section 2: Clean Fixture Setup ---\n";

$tableIdentities = $wpdb->prefix . 'cnm_identities';
$tableRelationships = $wpdb->prefix . 'cnm_identity_relationships';
$tableBatches = $wpdb->prefix . 'cnm_identity_import_batches';
$tableItems = $wpdb->prefix . 'cnm_identity_import_items';

$wpdb->query("SET FOREIGN_KEY_CHECKS=0");
$wpdb->query("TRUNCATE TABLE {$tableItems}");
$wpdb->query("TRUNCATE TABLE {$tableBatches}");
$wpdb->query("TRUNCATE TABLE {$tableRelationships}");
$wpdb->query("TRUNCATE TABLE {$tableIdentities}");
$wpdb->query("SET FOREIGN_KEY_CHECKS=1");

$identityRepo = new \CNM\Dashboard\App\Database\IdentityRepository($wpdb);
$s96Identity = $identityRepo->ensureIdentityForWpUser(96);
$identityRepo->updateIdentity((int)$s96Identity['id'], [
    'phone'        => '9899988877',
    'display_name' => 'test_student_isolated',
]);
assertBrw(!empty($s96Identity['unified_id']), "Student 96 seeded with Unified ID ({$s96Identity['unified_id']})", $assertions, $passes);

// Seed disposable student fixtures with a known pending ambiguity and retryable admission job
$dispCandLead = $identityRepo->createIdentity([
    'identity_type' => 'student',
    'status'        => 'lead',
    'display_name'  => 'Priya Mehra',
    'first_name'    => 'Priya',
    'last_name'     => 'Mehra',
    'phone'         => '9822233344',
    'email'         => 'priya.cand@example.com',
    'source'        => 'browser_seed',
]);

$dispUsername = 'disp_brw_' . uniqid();
$dispEmail = 'disp_' . uniqid() . '@example.com';
$dispUserId = wp_create_user($dispUsername, 'Password123!', $dispEmail);
$dispIdentity = $identityRepo->ensureIdentityForWpUser($dispUserId);

$dispActionId = 'act_ambig_disp_' . uniqid();
$dispMeta = [
    'operational_actions' => [
        [
            'id'                 => $dispActionId,
            'type'               => 'ambiguous_lead_match',
            'status'             => 'pending_resolution',
            'candidate_lead_ids' => [(int)$dispCandLead['id']],
            'candidates'         => [
                [
                    'id'           => (int)$dispCandLead['id'],
                    'unified_id'   => $dispCandLead['unified_id'],
                    'display_name' => $dispCandLead['display_name'],
                    'email'        => $dispCandLead['email'],
                    'phone'        => $dispCandLead['phone'],
                ]
            ],
            'reason'             => 'Candidate lead matched on phone/name alone without verified email. Explicit admin resolution required.',
            'created_at'         => current_time('mysql'),
        ]
    ],
    'crm_operational_status' => 'action_required_ambiguous_lead',
];
$identityRepo->updateIdentity((int)$dispIdentity['id'], [
    'phone'        => '9822233344',
    'display_name' => 'Disposable Priya Student',
    'metadata'     => $dispMeta,
]);

// Seed a retryable failed outbox event for disposable student
$dispActionOutboxId = 'adm_test_disp_' . uniqid();
$wpdb->insert("{$wpdb->prefix}cnm_outbox_events", [
    'event_uuid'  => 'evt_test_disp_' . uniqid(),
    'action_id'   => $dispActionOutboxId,
    'student_id'  => $dispUserId,
    'event_type'  => 'admission_completed',
    'tool_type'   => 'commerce',
    'status'      => 'failed',
    'last_error'  => 'Simulated transient connection timeout during admission sync',
    'attempts'    => 1,
    'created_at'  => current_time('mysql'),
    'updated_at'  => current_time('mysql'),
]);
$dispJobId = (int)$wpdb->insert_id;

assertBrw(!empty($dispIdentity['unified_id']), "Disposable student seeded with pending ambiguity ({$dispIdentity['unified_id']})", $assertions, $passes);
assertBrw($dispJobId > 0, "Disposable retryable admission job seeded (#{$dispJobId})", $assertions, $passes);

// Seed an existing parent to trigger explicit parent conflict resolution in browser
$seededParent = $identityRepo->createIdentity([
    'identity_type' => 'parent',
    'display_name'  => 'Sunita Verma',
    'first_name'    => 'Sunita',
    'last_name'     => 'Verma',
    'phone'         => '9876500001',
    'source'        => 'browser_seed',
]);
assertBrw(!empty($seededParent['id']), "Existing parent Sunita Verma seeded (#{$seededParent['id']})", $assertions, $passes);

// Prepare test CSV file
$scratchDir = dirname(__DIR__, 2) . '/scratch';
if (!is_dir($scratchDir)) {
    mkdir($scratchDir, 0755, true);
}
$testCsvPath = $scratchDir . '/browser_crm_test.csv';
$csvContent = implode("\n", [
    "Lead ID,Student Name,Student Phone,Student Email,Parent Name,Parent Phone,Class,Exam,Notes",
    "CNM-BRW-1001,Aarav Sharma,9811122233,aarav.brw@example.com,Suresh Sharma,9811122234,11,JEE,Fresh browser lead",
    "CNM-BRW-1002,Vikram Patel,9899988877,vikram.brw@example.com,,,,12,NEET,Shares phone with student 96",
    "CNM-BRW-1003,test_student_isolated,9123456789,test_isolated@example.com,,,,11,JEE,Shares name with student 96",
    "CNM-BRW-1004,Pooja Verma,9811155555,pooja.brw@example.com,Sunita Verma,9876500001,11,NEET,Parent shares phone with existing parent",
    "SAMPLE-001,Example Student,0000000000,,,,,,SAMPLE ROW — delete before production",
    ",,,,,,,,",
]);
file_put_contents($testCsvPath, $csvContent);
assertBrw(file_exists($testCsvPath), "Test CSV created at {$testCsvPath}", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 3: GENERATE ADMIN AUTH CREDENTIALS & CAPABILITY
// -------------------------------------------------------------
echo "\n--- Section 3: Admin Auth Credentials ---\n";

$adminUserId = 1; // Administrator
$adminUser = get_user_by('id', $adminUserId);
if ($adminUser && !$adminUser->has_cap(\CNM\Dashboard\App\Controllers\IdentityController::CRM_CAPABILITY)) {
    $adminUser->add_cap(\CNM\Dashboard\App\Controllers\IdentityController::CRM_CAPABILITY);
}
$adminCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($adminUserId, time() + 3600, 'logged_in');
assertBrw(!empty($adminCookie), "Admin auth cookie generated for user #{$adminUserId}", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 4: LAUNCH BROWSER JOURNEY TEST SCRIPT
// -------------------------------------------------------------
echo "\n--- Section 4: Executing Real Browser Journey in Headless Chrome ---\n";

$evidenceDir = dirname(__DIR__, 2) . '/app/public/scratch/browser_evidence';
$masterWorkbookPath = 'C:\\Users\\Preoator\\Downloads\\CNM_Master_Operating_System_v3_2_9_9.xlsx';
$jsScript = __DIR__ . '/CrmIdentityBrowserJourneyTest.js';

$cmd = 'node "' . $jsScript . '"'
    . ' --admin-cookie "' . $adminCookie . '"'
    . ' --site-url "http://cnm-student-dashboard.local"'
    . ' --master-workbook "' . $masterWorkbookPath . '"'
    . ' --test-csv "' . $testCsvPath . '"'
    . ' --evidence-dir "' . $evidenceDir . '"'
    . ' --port 9235'
    . ' --disp-unified-id "' . $dispIdentity['unified_id'] . '"';

$descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$process = proc_open($cmd, $descriptors, $pipes);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[0]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);

echo $stdout . "\n";
if (!empty($stderr)) {
    echo "STDERR:\n" . $stderr . "\n";
}

assertBrw($exitCode === 0, "Browser journey test script exited cleanly with code 0", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 5: DATABASE POST-TEST VERIFICATION
// -------------------------------------------------------------
echo "\n--- Section 5: Post-Test State & Invariant Verification ---\n";

// Verify disposable fixture was resolved and retried in database
$dispFinal = $identityRepo->getIdentityById((int)$dispIdentity['id']);
$dispFinalActions = $dispFinal['metadata']['operational_actions'] ?? [];
assertBrw(!empty($dispFinalActions) && ($dispFinalActions[0]['status'] ?? '') === 'resolved', "Disposable student ambiguity resolved in database", $assertions, $passes);

$dispJobFinal = $wpdb->get_row($wpdb->prepare("SELECT status FROM {$wpdb->prefix}cnm_outbox_events WHERE id = %d", $dispJobId), ARRAY_A);
$jobStatusFinal = $dispJobFinal['status'] ?? 'none';
assertBrw(!empty($dispJobFinal) && in_array($jobStatusFinal, ['pending', 'completed'], true), "Disposable outbox job transitioned to '{$jobStatusFinal}' after safe retry", $assertions, $passes);

// Clean up disposable fixtures
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['id' => $dispJobId]);
$wpdb->delete("{$wpdb->prefix}cnm_identities", ['id' => (int)$dispIdentity['id']]);
$wpdb->delete("{$wpdb->prefix}cnm_identities", ['id' => (int)$dispCandLead['id']]);
if (!function_exists('wp_delete_user')) {
    require_once ABSPATH . 'wp-admin/includes/user.php';
}
wp_delete_user($dispUserId);

// Verify Aarav Sharma identity was created with permanent Unified ID
$aarav = $identityRepo->getIdentityByLeadId('CNM-BRW-1001');
assertBrw($aarav !== null, "Aarav Sharma identity persisted in database", $assertions, $passes);
assertBrw($aarav !== null && strpos((string)($aarav['unified_id'] ?? ''), 'CNM-UID-') === 0, "Aarav Sharma has permanent Unified ID (" . ($aarav['unified_id'] ?? 'none') . ")", $assertions, $passes);

// Verify Suresh Sharma parent identity was created separately and linked
$rels = $aarav ? $identityRepo->getRelationshipsForStudent((int)$aarav['id']) : [];
assertBrw(count($rels) === 1, "Aarav has exactly 1 parent relationship", $assertions, $passes);
assertBrw(!empty($rels) && $rels[0]['parent_name'] === 'Suresh Sharma', "Parent is Suresh Sharma", $assertions, $passes);
assertBrw(!empty($rels) && strpos((string)($rels[0]['parent_unified_id'] ?? ''), 'CNM-PAR-') === 0, "Parent has separate Unified ID (" . ($rels[0]['parent_unified_id'] ?? 'none') . ")", $assertions, $passes);

// Verify Pooja Verma was linked to existing parent Sunita Verma with relationship 'mother'
$pooja = $identityRepo->getIdentityByLeadId('CNM-BRW-1004');
assertBrw($pooja !== null, "Pooja Verma created as new lead identity", $assertions, $passes);
$poojaRels = $pooja ? $identityRepo->getRelationshipsForStudent((int)$pooja['id']) : [];
assertBrw(count($poojaRels) === 1, "Pooja Verma has explicit parent relationship", $assertions, $passes);
assertBrw(!empty($poojaRels) && (int)$poojaRels[0]['parent_identity_id'] === (int)$seededParent['id'], "Pooja Verma linked to seeded Sunita Verma", $assertions, $passes);
assertBrw(!empty($poojaRels) && $poojaRels[0]['relationship_type'] === 'mother', "Relationship type explicitly resolved as 'mother'", $assertions, $passes);

// Verify Vikram Patel was created as a distinct student despite sharing phone
$vikram = $identityRepo->getIdentityByLeadId('CNM-BRW-1002');
assertBrw($vikram !== null && (int)$vikram['id'] !== (int)$s96Identity['id'], "Vikram Patel created as distinct student (not merged with Student 96)", $assertions, $passes);

// Verify Entitlements and Orders remained ZERO from spreadsheet import
$postEntitlementsCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlements");
assertBrw($postEntitlementsCount === $preExistingEntitlementsCount, "Spreadsheet import created ZERO new entitlements", $assertions, $passes);

$postOrdersCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_orders");
assertBrw($postOrdersCount === $preExistingOrdersCount, "Spreadsheet import created ZERO new orders", $assertions, $passes);

// Final academic invariant verification
$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertBrw((float)$postS96Score['score_obtained'] === 175.00, "FINAL: Student 96 score row 167 remains exactly 175.00", $assertions, $passes);

$postS96ToolStates = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
    96
));
assertBrw($postS96ToolStates === 17, "FINAL: Student 96 tool states count remains exactly 17", $assertions, $passes);

$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertBrw($postS95Row24 !== null && (int)$postS95Row24['student_id'] === 95, "FINAL: Student 95 invariant row 24 intact", $assertions, $passes);

echo "\n====================================================================\n";
echo "  BROWSER JOURNEY SUMMARY: {$passes} / {$assertions} ASSERTIONS PASSED\n";
echo "====================================================================\n";

exit($passes === $assertions ? 0 : 1);
