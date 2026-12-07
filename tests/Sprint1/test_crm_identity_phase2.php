<?php
declare(strict_types=1);

/**
 * CNM LMS Sprint 1: CRM Identity Integration Phase 2 Acceptance Test Suite
 *
 * Verifies verified admission -> unified identity -> operational status journey:
 * 1. Pre-Test Invariant Capture (Students 95 and 96 preserved 100%).
 * 2. Payment Admission -> Clean Identity Linkage -> CRM Operational Status.
 * 3. Duplicate Webhook & Idempotent Linkage (zero duplicate grants, orders, or identities).
 * 4. Existing Student Purchasing Additional Program (preserves identity & Unified ID; separate orders & entitlements).
 * 5. Ambiguous Lead Match on Admission (safety: never auto-merges; flags operational action; explicit admin resolution).
 * 6. Injected CRM Consumer Failure & Safe Outbox Recovery (CRM failure never undoes admission; retry recovers).
 * 7. Authoritative Precedence: Commerce authoritative for payments; Entitlements for access; spreadsheet notes cannot override.
 * 8. Identity Detail API & Admin Profile Structure (orders, entitlements, onboarding progress, operational actions).
 * 9. Post-Test Invariant Verification & Fixture Teardown.
 */

// Bootstrap WordPress
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\IdentityController;
use CNM\Dashboard\App\Controllers\CommerceController;
use CNM\Dashboard\App\Database\IdentityRepository;
use CNM\Dashboard\App\Services\CRM\CrmImportService;
use CNM\Dashboard\Commerce\AdmissionService;
use CNM\Dashboard\Database\CommerceOrderRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Services\OutboxWorkerService;

global $wpdb;
$assertionCount = 0;

function assertPhase2(bool $condition, string $description): void {
    global $assertionCount;
    $assertionCount++;
    if (!$condition) {
        echo "  X [FAIL] {$description}" . PHP_EOL;
        throw new RuntimeException("Assertion failed: {$description}");
    }
    echo "  [PASS] {$description}" . PHP_EOL;
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  CNM LMS: CRM INTEGRATION PHASE 2 ACCEPTANCE TEST SUITE" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

$identityRepo = new IdentityRepository($wpdb);
$orderRepo = new CommerceOrderRepository();
$entRepo = new EntitlementRepository();
$admissionService = new AdmissionService($orderRepo, $entRepo);
$worker = new OutboxWorkerService($wpdb);

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Test Invariant Capture
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 1: Pre-Test Invariant Capture ---" . PHP_EOL;

$preS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertPhase2(!empty($preS96Score), "Student 96 score row 167 exists before test");
assertPhase2((float)$preS96Score['score_obtained'] === 175.00, "Student 96 score row 167 is exactly 175.00");

$preS96ToolCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertPhase2($preS96ToolCount === 17, "Student 96 has exactly 17 universal tool state rows");

$preS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24 AND student_id = 95", ARRAY_A);
assertPhase2(!empty($preS95Row24), "Student 95 row 24 in wp_cnm_universal_tool_states exists before test");

// Create temporary test users container
$createdTestUsers = [];
$cleanupIdentities = [];
$cleanupOrders = [];
$cleanupOutboxActions = [];

// Helper to create WP student
$createTestStudent = function(string $prefix, string $email, string $phone, string $displayName) use (&$createdTestUsers): int {
    $existingUser = get_user_by('email', $email);
    if ($existingUser) {
        wp_delete_user($existingUser->ID);
    }
    $uniq = uniqid();
    $username = $prefix . '_' . $uniq;
    $uid = wp_create_user($username, 'Password123!', $email);
    if (is_wp_error($uid)) {
        throw new RuntimeException("Failed to create test user: " . $uid->get_error_message());
    }
    $u = new WP_User($uid);
    $u->set_role('student');
    wp_update_user([
        'ID'           => $uid,
        'display_name' => $displayName,
        'first_name'   => explode(' ', $displayName)[0],
        'last_name'    => explode(' ', $displayName)[1] ?? '',
    ]);
    update_user_meta($uid, 'cnm_mobile_number', $phone);
    update_user_meta($uid, 'billing_phone', $phone);
    $createdTestUsers[] = $uid;
    return $uid;
};

// -----------------------------------------------------------------------------
// SECTION 2: Payment Admission -> Clean Identity Linkage -> CRM Operational Status
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 2: Payment Admission -> Identity Linkage -> CRM Status ---" . PHP_EOL;

// Clean up any old leftover test identities from interrupted runs
$wpdb->query("DELETE FROM {$wpdb->prefix}cnm_identities WHERE email LIKE '%@example.com' OR lead_id LIKE 'CNM-LEAD-P2-%' OR lead_id LIKE 'CNM-LEAD-CONF-%'");

$sec2Suffix = uniqid();
$sec2Email = "aarav.p2.{$sec2Suffix}@example.com";
$sec2Phone = '987' . substr(str_shuffle('0123456789'), 0, 7);

// 1. Pre-existing Lead imported earlier in CRM (exactly 1 unique lead)
$lead1 = $identityRepo->createIdentity([
    'identity_type' => 'student',
    'status'        => 'lead',
    'first_name'    => 'Aarav',
    'last_name'     => 'Gupta',
    'display_name'  => 'Aarav Gupta',
    'email'         => $sec2Email,
    'phone'         => $sec2Phone,
    'lead_id'       => 'CNM-LEAD-P2-01',
    'source'        => 'crm_import',
]);
$cleanupIdentities[] = $lead1['id'];
assertPhase2(!empty($lead1['id']), "Lead identity created with ID #{$lead1['id']}");
assertPhase2($lead1['status'] === 'lead', "Lead identity has initial status 'lead'");
assertPhase2(empty($lead1['wp_user_id']), "Lead identity is initially unlinked to any WP account");

// 2. Student registers WP account matching the lead
$studentAId = $createTestStudent('stu_p2_a', $sec2Email, $sec2Phone, 'Aarav Gupta');

// 3. Student creates an order for RECONNECT
$orderA = $orderRepo->createOrder(
    $studentAId,
    'reconnect_full',
    'reconnect',
    499900,
    'INR',
    'razorpay',
    'order_p2_test_a',
    [
        'offer_snapshot' => [
            'offer_code'    => 'reconnect_full',
            'product_code'  => 'reconnect',
            'amount'        => 499900,
            'currency'      => 'INR',
            'duration_days' => 365,
            'is_unlimited'  => false,
        ],
        'checkout_action_id' => 'chk_p2_a_' . uniqid(),
    ]
);
$cleanupOrders[] = $orderA['id'];
$cleanupOutboxActions[] = 'adm_' . $orderA['order_number'];

assertPhase2(!$entRepo->hasAccess($studentAId, 'reconnect'), "Student A has no access prior to payment verification");

// 4. Verified payment occurs -> processVerifiedAdmission
$admissionResultA = $admissionService->processVerifiedAdmission((int)$orderA['id'], 'pay_p2_a_1', 'sig_p2_a_1');
assertPhase2($admissionResultA['success'] === true, "processVerifiedAdmission succeeded");
assertPhase2($admissionResultA['admission_status'] === 'admitted', "Order admission_status transitioned to admitted");
assertPhase2($entRepo->hasAccess($studentAId, 'reconnect'), "Student A granted reconnect access in wp_cnm_entitlements");

// 5. Durable outbox worker executes consumers
$batchResult = $worker->processBatch(10);
if ($batchResult['succeeded'] < 1) {
    echo "Batch result: " . print_r($batchResult, true) . PHP_EOL;
    $lastJob = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_outbox_events ORDER BY id DESC LIMIT 1", ARRAY_A);
    echo "Last job: " . print_r($lastJob, true) . PHP_EOL;
}
assertPhase2($batchResult['succeeded'] >= 1, "Outbox worker processed admission job successfully");

// 6. Verify Identity Linkage to Lead #1
$linkedIdentityA = $identityRepo->getIdentityByWpUserId($studentAId);
assertPhase2(!empty($linkedIdentityA), "Student A is linked to a permanent CNM identity");
assertPhase2((int)$linkedIdentityA['id'] === (int)$lead1['id'], "Student A was cleanly linked to existing Lead #{$lead1['id']}");
assertPhase2($linkedIdentityA['unified_id'] === $lead1['unified_id'], "Unified ID preserved from original Lead record ({$lead1['unified_id']})");
assertPhase2($linkedIdentityA['status'] === 'enrolled', "Identity status transitioned to 'enrolled'");
assertPhase2(($linkedIdentityA['metadata']['crm_operational_status'] ?? '') === 'active_enrolled', "CRM operational status is 'active_enrolled'");

// Check enrollment record in CRM metadata
$enrollmentsA = $linkedIdentityA['metadata']['enrollments'] ?? [];
assertPhase2(count($enrollmentsA) === 1, "Identity has exactly 1 enrollment record in metadata");
assertPhase2(($enrollmentsA[0]['order_number'] ?? '') === $orderA['order_number'], "Enrollment metadata references authoritative order number");
assertPhase2(($enrollmentsA[0]['product_code'] ?? '') === 'reconnect', "Enrollment metadata references product 'reconnect'");

// -----------------------------------------------------------------------------
// SECTION 3: Duplicate Webhook & Idempotent Linkage Safety
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 3: Duplicate Webhook & Idempotency ---" . PHP_EOL;

// Replay verified admission for the exact same order
$replayResultA = $admissionService->processVerifiedAdmission((int)$orderA['id'], 'pay_p2_a_1', 'sig_p2_a_1');
assertPhase2($replayResultA['success'] === true, "Duplicate payment webhook returns success");
assertPhase2($replayResultA['already_processed'] === true, "Duplicate payment recognizes already_processed = true");

// Verify outbox worker run after duplicate webhook produces zero new side effects
$worker->processBatch(10);

$recheckIdentityA = $identityRepo->getIdentityByWpUserId($studentAId);
$recheckEnrollmentsA = $recheckIdentityA['metadata']['enrollments'] ?? [];
assertPhase2(count($recheckEnrollmentsA) === 1, "Duplicate webhook does not create duplicate enrollment records");

$studentAEntitlements = $entRepo->getStudentEntitlements($studentAId);
assertPhase2(count($studentAEntitlements) === 1, "Duplicate webhook does not create duplicate entitlement grants");

// -----------------------------------------------------------------------------
// SECTION 4: Existing Student Purchasing Another Program
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 4: Existing Student Purchasing Another Program ---" . PHP_EOL;

// Student A already has RECONNECT. Now Student A purchases REINFORCE.
$orderA2 = $orderRepo->createOrder(
    $studentAId,
    'reinforce_full',
    'reinforce',
    399900,
    'INR',
    'razorpay',
    'order_p2_test_a2',
    [
        'offer_snapshot' => [
            'offer_code'    => 'reinforce_full',
            'product_code'  => 'reinforce',
            'amount'        => 399900,
            'currency'      => 'INR',
            'duration_days' => 365,
            'is_unlimited'  => false,
        ],
        'checkout_action_id' => 'chk_p2_a2_' . uniqid(),
    ]
);
$cleanupOrders[] = $orderA2['id'];
$cleanupOutboxActions[] = 'adm_' . $orderA2['order_number'];

// Verified admission for second program
$admissionResultA2 = $admissionService->processVerifiedAdmission((int)$orderA2['id'], 'pay_p2_a_2', 'sig_p2_a_2');
assertPhase2($admissionResultA2['success'] === true, "Second program admission succeeded");

// Run worker
$worker->processBatch(10);

// Verify identity preservation
$finalIdentityA = $identityRepo->getIdentityByWpUserId($studentAId);
assertPhase2((int)$finalIdentityA['id'] === (int)$lead1['id'], "Existing student identity preserved on second purchase");
assertPhase2($finalIdentityA['unified_id'] === $lead1['unified_id'], "Unified ID remains strictly identical on second purchase");

// Verify separate orders and separate entitlements
$allOrdersA = $orderRepo->listOrders(['student_id' => $studentAId], 10);
assertPhase2(count($allOrdersA) === 2, "Student has exactly 2 distinct order records in wp_cnm_orders");

$allEntitlementsA = $entRepo->getStudentEntitlements($studentAId);
assertPhase2(count($allEntitlementsA) === 2, "Student has exactly 2 distinct entitlement records in wp_cnm_entitlements");

assertPhase2($entRepo->hasAccess($studentAId, 'reconnect'), "Student retains access to RECONNECT");
assertPhase2($entRepo->hasAccess($studentAId, 'reinforce'), "Student now has active access to REINFORCE");

$multiEnrollments = $finalIdentityA['metadata']['enrollments'] ?? [];
assertPhase2(count($multiEnrollments) === 2, "Identity metadata records both distinct program enrollments");

// -----------------------------------------------------------------------------
// SECTION 4B: Concurrent Admissions & Simultaneous Purchases
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 4B: Concurrent Admissions & Simultaneous Purchases ---" . PHP_EOL;

$studentConcId = $createTestStudent('stu_conc', 'student.conc@example.com', '9899009988', 'Concurrent Student');
$identityConc = $identityRepo->ensureIdentityForWpUser($studentConcId);
$cleanupIdentities[] = $identityConc['id'];
$originalUnifiedId = $identityConc['unified_id'];

// Seed pending ambiguity on student
$metaWithAmbiguity = [
    'operational_actions' => [
        [
            'id'                 => 'act_ambig_conc_' . uniqid(),
            'type'               => 'ambiguous_lead_match',
            'status'             => 'pending_resolution',
            'candidate_lead_ids' => [99991, 99992],
            'reason'             => 'Candidate lead matched on phone/name alone without verified email',
            'created_at'         => current_time('mysql'),
        ]
    ],
    'crm_operational_status' => 'action_required_ambiguous_lead',
];
$identityRepo->updateIdentity((int)$identityConc['id'], [
    'metadata' => $metaWithAmbiguity,
]);

// Prepare synchronization barrier and result files
$scratchDir = dirname(__DIR__, 2) . '/scratch';
if (!is_dir($scratchDir)) {
    @mkdir($scratchDir, 0777, true);
}
$barrierFile = $scratchDir . '/barrier_admission_' . uniqid() . '.txt';
$resFile1 = $scratchDir . '/res_adm_1_' . uniqid() . '.json';
$resFile2 = $scratchDir . '/res_adm_2_' . uniqid() . '.json';

$phpCli = 'C:\\Users\\Preoator\\AppData\\Roaming\\Local\\lightning-services\\php-8.2.29+0\\bin\\win64\\php.exe';
$phpIni = 'C:\\Users\\Preoator\\AppData\\Roaming\\Local\\run\\uLJpiaxW1\\conf\\php\\php.ini';
$workerScript = __DIR__ . '/crm_admission_concurrency_worker.php';

$cmd1 = "\"{$phpCli}\" -c \"{$phpIni}\" \"{$workerScript}\" {$studentConcId} 9001 ORD-CONC-001 rewire 199900 \"{$barrierFile}\" \"{$resFile1}\"";
$cmd2 = "\"{$phpCli}\" -c \"{$phpIni}\" \"{$workerScript}\" {$studentConcId} 9002 ORD-CONC-002 refocus 299900 \"{$barrierFile}\" \"{$resFile2}\"";

$descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$proc1 = proc_open($cmd1, $descriptors, $pipes1);
$proc2 = proc_open($cmd2, $descriptors, $pipes2);

// Brief sleep for processes to initialize and wait on barrier
usleep(150000); // 150 ms
file_put_contents($barrierFile, 'START');

$stdout1 = stream_get_contents($pipes1[1]);
$stderr1 = stream_get_contents($pipes1[2]);
fclose($pipes1[0]); fclose($pipes1[1]); fclose($pipes1[2]);
$exit1 = proc_close($proc1);

$stdout2 = stream_get_contents($pipes2[1]);
$stderr2 = stream_get_contents($pipes2[2]);
fclose($pipes2[0]); fclose($pipes2[1]); fclose($pipes2[2]);
$exit2 = proc_close($proc2);

@unlink($barrierFile);
@unlink($resFile1);
@unlink($resFile2);

assertPhase2($exit1 === 0 && $exit2 === 0, "Both independent synchronized admission processes exited cleanly with code 0");

$finalConcIdentity = $identityRepo->getIdentityByWpUserId($studentConcId);
$concEnrollments = $finalConcIdentity['metadata']['enrollments'] ?? [];
assertPhase2(count($concEnrollments) === 2, "Both enrollments survive after independent concurrent processing (count: 2)");

$hasConcOrder1 = false;
$hasConcOrder2 = false;
foreach ($concEnrollments as $ce) {
    if (($ce['order_id'] ?? 0) === 9001) $hasConcOrder1 = true;
    if (($ce['order_id'] ?? 0) === 9002) $hasConcOrder2 = true;
}
assertPhase2($hasConcOrder1 && $hasConcOrder2, "Both distinct orders preserved by authoritative order identity");

// Assert Unified ID is unchanged
assertPhase2($finalConcIdentity['unified_id'] === $originalUnifiedId, "Unified ID is unchanged ({$originalUnifiedId})");

// Assert pending ambiguity remains visible
assertPhase2(($finalConcIdentity['metadata']['crm_operational_status'] ?? '') === 'action_required_ambiguous_lead', "Pending ambiguity remains visible: crm_operational_status is action_required_ambiguous_lead");
assertPhase2(!empty($finalConcIdentity['metadata']['operational_actions']), "Pending ambiguity remains visible: operational_actions intact");

// Deduplication check: replaying order 9001 does not create duplicate enrollment
$identityRepo->syncIdentityOnAdmission($studentConcId, [
    'order_id'     => 9001,
    'order_number' => 'ORD-CONC-001',
    'product_code' => 'rewire',
    'amount'       => 199900,
    'currency'     => 'INR',
]);
$recheckConcIdentity = $identityRepo->getIdentityByWpUserId($studentConcId);
assertPhase2(count($recheckConcIdentity['metadata']['enrollments'] ?? []) === 2, "Deduplication by authoritative order identity prevents duplicate enrollment entry");

// -----------------------------------------------------------------------------
// SECTION 5: Ambiguous Lead Match on Admission (Safety & Explicit Resolution)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 5: Ambiguous Lead Match & Explicit Admin Resolution ---" . PHP_EOL;

// Create 2 conflicting leads with same phone but different names
$leadConf1 = $identityRepo->createIdentity([
    'identity_type' => 'student',
    'status'        => 'lead',
    'display_name'  => 'Vikram Malhotra',
    'email'         => 'vikram.m@example.com',
    'phone'         => '9812300099',
    'lead_id'       => 'CNM-LEAD-CONF-01',
    'source'        => 'crm_import',
]);
$cleanupIdentities[] = $leadConf1['id'];

$leadConf2 = $identityRepo->createIdentity([
    'identity_type' => 'student',
    'status'        => 'lead',
    'display_name'  => 'Vikram Singh',
    'email'         => 'vikram.s@example.com',
    'phone'         => '9812300099',
    'lead_id'       => 'CNM-LEAD-CONF-02',
    'source'        => 'crm_import',
]);
$cleanupIdentities[] = $leadConf2['id'];

// Create student account with phone 9812300099 but name "Vikram Sharma"
$studentBId = $createTestStudent('stu_p2_b', 'vikram.sharma@example.com', '9812300099', 'Vikram Sharma');

// Student B purchases RISE
$orderB = $orderRepo->createOrder(
    $studentBId,
    'rise_full',
    'rise',
    599900,
    'INR',
    'razorpay',
    'order_p2_test_b',
    [
        'offer_snapshot' => [
            'offer_code'    => 'rise_full',
            'product_code'  => 'rise',
            'amount'        => 599900,
            'currency'      => 'INR',
            'duration_days' => 365,
            'is_unlimited'  => false,
        ],
        'checkout_action_id' => 'chk_p2_b_' . uniqid(),
    ]
);
$cleanupOrders[] = $orderB['id'];
$cleanupOutboxActions[] = 'adm_' . $orderB['order_number'];

// Verified payment occurs
$admissionService->processVerifiedAdmission((int)$orderB['id'], 'pay_p2_b_1', 'sig_p2_b_1');
$worker->processBatch(10);

// Verify SAFETY: Did NOT automatically merge with Lead 1 or Lead 2!
$identityB = $identityRepo->getIdentityByWpUserId($studentBId);
$cleanupIdentities[] = $identityB['id'];

assertPhase2(!empty($identityB), "Dedicated student identity created for Student B");
assertPhase2((int)$identityB['id'] !== (int)$leadConf1['id'] && (int)$identityB['id'] !== (int)$leadConf2['id'], "System did NOT auto-merge student with either ambiguous lead");

// Verify outstanding operational action flagged
$opActionsB = $identityB['metadata']['operational_actions'] ?? [];
assertPhase2(count($opActionsB) >= 1, "Outstanding operational action flagged on Student B identity");
assertPhase2(($opActionsB[0]['type'] ?? '') === 'ambiguous_lead_match', "Operational action type is 'ambiguous_lead_match'");
assertPhase2(($opActionsB[0]['status'] ?? '') === 'pending_resolution', "Action status is 'pending_resolution'");
assertPhase2(count($opActionsB[0]['candidate_lead_ids'] ?? []) === 2, "Action lists both conflicting candidate leads");
assertPhase2(($identityB['metadata']['crm_operational_status'] ?? '') === 'action_required_ambiguous_lead', "CRM status flagged as 'action_required_ambiguous_lead'");

// -----------------------------------------------------------------------------
// SECTION 5B: Phone-Only Match Stays Unresolved & Archived Leads Excluded
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 5B: Phone-Only Match & Archived Lead Exclusion ---" . PHP_EOL;

// Create active lead with phone only and no matching email
$phoneOnlyLead = $identityRepo->createIdentity([
    'identity_type' => 'student',
    'status'        => 'lead',
    'display_name'  => 'Sunil PhoneOnly',
    'email'         => '',
    'phone'         => '9888877777',
    'lead_id'       => 'CNM-LEAD-PHONE-01',
    'source'        => 'crm_import',
]);
$cleanupIdentities[] = $phoneOnlyLead['id'];

// Create archived lead with same phone
$archivedLead = $identityRepo->createIdentity([
    'identity_type' => 'student',
    'status'        => 'archived',
    'display_name'  => 'Old Archived Lead',
    'email'         => 'old.archived@example.com',
    'phone'         => '9888877777',
    'lead_id'       => 'CNM-LEAD-ARCH-01',
    'source'        => 'crm_import',
    'metadata'      => ['merged_into_identity_id' => 99999],
]);
$cleanupIdentities[] = $archivedLead['id'];

// Admit student matching phone 9888877777
$studentPhoneOnlyId = $createTestStudent('stu_po', 'student.po@example.com', '9888877777', 'Sunil PhoneOnly');
$syncPhoneOnly = $identityRepo->syncIdentityOnAdmission($studentPhoneOnlyId, [
    'order_id'     => 9101,
    'order_number' => 'ORD-PO-001',
    'product_code' => 'rewire',
]);
$cleanupIdentities[] = $syncPhoneOnly['identity_id'];

assertPhase2($syncPhoneOnly['linkage_type'] === 'ambiguous_lead_flagged', "Phone-only candidate match is flagged ambiguous (linkage_type: ambiguous_lead_flagged)");
assertPhase2((int)$syncPhoneOnly['identity_id'] !== (int)$phoneOnlyLead['id'], "Student not linked to lead: phone-only match stays unresolved");
assertPhase2(!in_array((int)$archivedLead['id'], $syncPhoneOnly['operational_actions'][0]['candidate_lead_ids'] ?? [], true), "Archived/merged leads excluded from candidate matching");

$recheckLead = $identityRepo->getIdentityById((int)$phoneOnlyLead['id']);
assertPhase2(empty($recheckLead['wp_user_id']), "Candidate lead remains unlinked in database");

// -----------------------------------------------------------------------------
// SECTION 5C: Additional Purchase Preserves Pending Ambiguity
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 5C: Additional Purchase Preserves Pending Ambiguity ---" . PHP_EOL;

// Student B still has pending resolution on ambiguous match.
// Student B now makes a second purchase.
$syncPreserveB = $identityRepo->syncIdentityOnAdmission($studentBId, [
    'order_id'     => 9202,
    'order_number' => 'ORD-B-SECOND',
    'product_code' => 'reconnect',
]);

assertPhase2($syncPreserveB['success'] === true, "Second purchase by Student B processed successfully");
$recheckIdentityB = $identityRepo->getIdentityByWpUserId($studentBId);
assertPhase2(($recheckIdentityB['metadata']['crm_operational_status'] ?? '') === 'action_required_ambiguous_lead', "Another purchase preserves pending ambiguity (crm_operational_status remains action_required_ambiguous_lead)");
assertPhase2(count($recheckIdentityB['metadata']['enrollments'] ?? []) === 2, "Second enrollment appended to metadata (count: 2)");

// -----------------------------------------------------------------------------
// SECTION 5D: Ambiguous Lead Resolution (Atomicity, Immutability & Parent Preservation)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 5D: Ambiguous Lead Resolution ---" . PHP_EOL;

// 1. Self-merge rejection
$selfMergeRejected = false;
try {
    $identityRepo->resolveAmbiguousLead(
        (int)$identityB['id'],
        $opActionsB[0]['id'],
        'link_to_lead',
        (int)$identityB['id'] // Self-merge!
    );
} catch (InvalidArgumentException $e) {
    if (strpos($e->getMessage(), 'Self-merge') !== false) {
        $selfMergeRejected = true;
    }
}
assertPhase2($selfMergeRejected, "Self-merge explicitly rejected with InvalidArgumentException");

// 2. Invalid candidate rejection
$invalidCandRejected = false;
try {
    $identityRepo->resolveAmbiguousLead(
        (int)$identityB['id'],
        $opActionsB[0]['id'],
        'link_to_lead',
        999999 // Not in candidates!
    );
} catch (InvalidArgumentException $e) {
    if (strpos($e->getMessage(), 'not a valid candidate') !== false || strpos($e->getMessage(), 'not found') !== false) {
        $invalidCandRejected = true;
    }
}
assertPhase2($invalidCandRejected, "Invalid non-candidate lead explicitly rejected with InvalidArgumentException");

// 3. Admin resolves Student B ambiguous match: confirms separate identity
$resolvedIdentityB = $identityRepo->resolveAmbiguousLead(
    (int)$identityB['id'],
    $opActionsB[0]['id'],
    'confirm_separate',
    null,
    'Verified via phone consultation that student is distinct from existing leads',
    1
);

$resolvedActionsB = $resolvedIdentityB['metadata']['operational_actions'] ?? [];
assertPhase2(($resolvedActionsB[0]['status'] ?? '') === 'resolved', "Operational action transitioned to 'resolved'");
assertPhase2(($resolvedActionsB[0]['decision'] ?? '') === 'confirm_separate', "Resolution decision recorded as 'confirm_separate'");
assertPhase2(($resolvedIdentityB['metadata']['crm_operational_status'] ?? '') === 'active_enrolled', "CRM operational status promoted to 'active_enrolled' after resolution");

// 4. Repeated identical resolution succeeds (is_replay = true)
$replayResolutionB = $identityRepo->resolveAmbiguousLead(
    (int)$identityB['id'],
    $opActionsB[0]['id'],
    'confirm_separate',
    null,
    'Repeated resolve attempt',
    1
);
assertPhase2(!empty($replayResolutionB['is_replay']), "Repeated identical resolution decision succeeds as replay (is_replay = true)");

// 5. Conflicting resolution returns HTTP 409
$conflictingResolutionRejected = false;
try {
    $identityRepo->resolveAmbiguousLead(
        (int)$identityB['id'],
        $opActionsB[0]['id'],
        'link_to_lead',
        (int)$leadConf1['id'] // Conflicting decision!
    );
} catch (RuntimeException $e) {
    if ($e->getCode() === 409) {
        $conflictingResolutionRejected = true;
    }
}
assertPhase2($conflictingResolutionRejected, "Conflicting resolution decision throws RuntimeException with code 409");

// 6. Test link_to_lead preserving parent relationships and historical identity references
$parentOfLead = $identityRepo->createIdentity([
    'identity_type' => 'parent',
    'display_name'  => 'Papa PhoneOnly',
    'phone'         => '9888877778',
    'source'        => 'test',
]);
$cleanupIdentities[] = $parentOfLead['id'];
$identityRepo->createRelationship((int)$parentOfLead['id'], (int)$phoneOnlyLead['id'], 'father');

$poActions = $syncPhoneOnly['operational_actions'];
$resolvedPhoneOnly = $identityRepo->resolveAmbiguousLead(
    (int)$syncPhoneOnly['identity_id'],
    $poActions[0]['id'],
    'link_to_lead',
    (int)$phoneOnlyLead['id'],
    'Confirmed merge with single candidate lead',
    1
);

assertPhase2(($resolvedPhoneOnly['metadata']['crm_operational_status'] ?? '') === 'active_enrolled', "CRM operational status active_enrolled after link_to_lead");
$migratedRels = $identityRepo->getRelationshipsForStudent((int)$syncPhoneOnly['identity_id']);
assertPhase2(count($migratedRels) >= 1 && (int)$migratedRels[0]['parent_identity_id'] === (int)$parentOfLead['id'], "Parent relationships preserved and migrated when archiving a lead");
$archivedLeadCheck = $identityRepo->getIdentityById((int)$phoneOnlyLead['id']);
assertPhase2($archivedLeadCheck['status'] === 'archived', "Target lead archived upon merge");
assertPhase2((int)($archivedLeadCheck['metadata']['merged_into_identity_id'] ?? 0) === (int)$syncPhoneOnly['identity_id'], "Target lead records historical reference to merged identity ID");

// 7. Test atomic rollback on persistence failure midway through lead resolution
echo "  [TEST] Rollback on injected persistence failure midway through lead resolution..." . PHP_EOL;

$studentRollbackId = $createTestStudent('stu_rb', 'stu.rb@example.com', '9877711122', 'Rollback Student');
$studentRbIdentity = $identityRepo->ensureIdentityForWpUser($studentRollbackId);
$cleanupIdentities[] = $studentRbIdentity['id'];

// Candidate lead to be merged
$candidateLeadRb = $identityRepo->createIdentity([
    'identity_type' => 'student',
    'status'        => 'lead',
    'display_name'  => 'Candidate Lead RB',
    'first_name'    => 'Candidate',
    'last_name'     => 'RB',
    'phone'         => '9877711122',
    'lead_id'       => 'CNM-LEAD-RB-99',
    'source'        => 'crm_test',
]);
$cleanupIdentities[] = $candidateLeadRb['id'];

// Parent of candidate lead
$parentOfCandidateRb = $identityRepo->createIdentity([
    'identity_type' => 'parent',
    'display_name'  => 'Maa Rollback',
    'phone'         => '9877711133',
    'source'        => 'crm_test',
]);
$cleanupIdentities[] = $parentOfCandidateRb['id'];
$identityRepo->createRelationship((int)$parentOfCandidateRb['id'], (int)$candidateLeadRb['id'], 'mother');

// Set pending ambiguity on studentRbIdentity with candidateLeadRb
$rbActionId = 'act_ambig_rb_' . uniqid();
$identityRepo->updateIdentity((int)$studentRbIdentity['id'], [
    'metadata' => [
        'operational_actions' => [
            [
                'id'                 => $rbActionId,
                'type'               => 'ambiguous_lead_match',
                'status'             => 'pending_resolution',
                'candidate_lead_ids' => [(int)$candidateLeadRb['id']],
                'reason'             => 'Candidate lead matched on phone/name alone',
                'created_at'         => current_time('mysql'),
            ]
        ],
        'crm_operational_status' => 'action_required_ambiguous_lead',
    ]
]);

// Subclass to inject failure midway: after earlier write (createRelationship) succeeds,
// but during updateIdentity on candidate lead archiving
$failingRepo = new class($wpdb) extends \CNM\Dashboard\App\Database\IdentityRepository {
    public bool $shouldFailMidway = true;
    public bool $earlierWriteSucceeded = false;

    public function createRelationship(int $parentId, int $studentId, string $relType = 'parent', array $metadata = []): array {
        $res = parent::createRelationship($parentId, $studentId, $relType, $metadata);
        $this->earlierWriteSucceeded = true;
        return $res;
    }

    public function updateIdentity(int $identityId, array $data): bool {
        if ($this->shouldFailMidway && ($data['status'] ?? '') === 'archived') {
            throw new \RuntimeException("Injected persistence failure midway through lead resolution archiving step");
        }
        return parent::updateIdentity($identityId, $data);
    }
};

$mergeFailedAsExpected = false;
try {
    $failingRepo->resolveAmbiguousLead(
        (int)$studentRbIdentity['id'],
        $rbActionId,
        'link_to_lead',
        (int)$candidateLeadRb['id'],
        'Attempted merge that should fail midway',
        1
    );
} catch (\RuntimeException $e) {
    if (strpos($e->getMessage(), 'Injected persistence failure') !== false) {
        $mergeFailedAsExpected = true;
    }
}

assertPhase2($mergeFailedAsExpected, "Injected persistence failure midway caught during lead resolution");
assertPhase2($failingRepo->earlierWriteSucceeded, "Earlier write (parent relationship creation) succeeded before failure injection");

// Now query MySQL directly to assert entire merge rolled back cleanly
$leadAfterRb = $wpdb->get_row($wpdb->prepare("SELECT status, metadata_json FROM {$wpdb->prefix}cnm_identities WHERE id = %d", (int)$candidateLeadRb['id']), ARRAY_A);
assertPhase2($leadAfterRb['status'] === 'lead', "Lead status rolled back and remains 'lead'");
$leadMetaAfter = json_decode((string)$leadAfterRb['metadata_json'], true) ?: [];
assertPhase2(empty($leadMetaAfter['merged_into_identity_id']), "Lead merged_into_identity_id remains empty after rollback");

$studentAfterRb = $wpdb->get_row($wpdb->prepare("SELECT lead_id, metadata_json FROM {$wpdb->prefix}cnm_identities WHERE id = %d", (int)$studentRbIdentity['id']), ARRAY_A);
$studentMetaAfter = json_decode((string)$studentAfterRb['metadata_json'], true) ?: [];
assertPhase2(empty($studentAfterRb['lead_id']), "Adopted Lead ID remains unchanged/null after rollback");
assertPhase2(empty($studentMetaAfter['merged_leads']), "Student metadata merged_leads remains empty after rollback");
assertPhase2(($studentMetaAfter['crm_operational_status'] ?? '') === 'action_required_ambiguous_lead', "Student CRM status remains action_required_ambiguous_lead after rollback");
assertPhase2(($studentMetaAfter['operational_actions'][0]['status'] ?? '') === 'pending_resolution', "Operational action remains in pending_resolution status after rollback");

$parentRelsCount = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_identity_relationships WHERE student_identity_id = %d", (int)$studentRbIdentity['id']));
assertPhase2($parentRelsCount === 0, "Parent relationships for student remain unchanged (count: 0) after rollback");

// -----------------------------------------------------------------------------
// SECTION 6: Injected CRM Consumer Failure & Safe Outbox Recovery
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 6: Injected CRM Consumer Failure & Safe Recovery ---" . PHP_EOL;

$studentCId = $createTestStudent('stu_p2_c', 'student.c@example.com', '9811199988', 'Rohit Verma');

$orderC = $orderRepo->createOrder(
    $studentCId,
    'refocus_full',
    'refocus',
    299900,
    'INR',
    'razorpay',
    'order_p2_test_c',
    [
        'offer_snapshot' => [
            'offer_code'    => 'refocus_full',
            'product_code'  => 'refocus',
            'amount'        => 299900,
            'currency'      => 'INR',
            'duration_days' => 365,
            'is_unlimited'  => false,
        ],
        'checkout_action_id' => 'chk_p2_c_' . uniqid(),
    ]
);
$cleanupOrders[] = $orderC['id'];
$cleanupOutboxActions[] = 'adm_' . $orderC['order_number'];

// 1. Process verified admission (order captured + entitlement granted)
$admissionResultC = $admissionService->processVerifiedAdmission((int)$orderC['id'], 'pay_p2_c_1', 'sig_p2_c_1');
assertPhase2($admissionResultC['admission_status'] === 'admitted', "Order C admitted");
assertPhase2($entRepo->hasAccess($studentCId, 'refocus'), "Student C has active access to refocus");

// 2. Inject transient CRM failure before worker execution
set_transient('cnm_test_force_crm_failure', 1, 60);

// Worker processes batch -> syncCrmIdentity fails
$worker->processBatch(10);

// Verify INVARIANT: CRM failure did NOT undo verified admission or revoke entitlement!
$recheckOrderC = $orderRepo->findById((int)$orderC['id']);
assertPhase2($recheckOrderC['payment_status'] === 'captured', "Order C payment remains captured despite CRM consumer failure");
assertPhase2($recheckOrderC['admission_status'] === 'admitted', "Order C admission_status remains admitted despite CRM consumer failure");
assertPhase2($entRepo->hasAccess($studentCId, 'refocus'), "Student C entitlement access strictly preserved during CRM failure");

$orderCMeta = json_decode((string)$recheckOrderC['metadata_json'], true);
assertPhase2(($orderCMeta['post_processing']['status'] ?? '') === 'failed', "Order post_processing status marked 'failed'");

// Check outbox job status
$jobC = $wpdb->get_row($wpdb->prepare(
    "SELECT id, status, consumer_receipts, last_error FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
    'adm_' . $orderC['order_number']
), ARRAY_A);
assertPhase2(in_array($jobC['status'], ['failed', 'retryable'], true), "Outbox job status is failed or retryable");
$receiptsC = json_decode((string)$jobC['consumer_receipts'], true) ?: [];
assertPhase2(in_array('stageAdmissionNotification', $receiptsC, true), "Prior consumer (stageAdmissionNotification) committed its receipt");
assertPhase2(!in_array('syncCrmIdentity', $receiptsC, true), "Failed consumer (syncCrmIdentity) did not commit a receipt");

// 3. Clear fault injection and execute safe retry via IdentityController / AdmissionService
delete_transient('cnm_test_force_crm_failure');

$templatesPath = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates';
$authAdmin = wp_set_current_user(1);
$identityController = new IdentityController($identityRepo, new CrmImportService($identityRepo), new \CNM\Dashboard\App\View($templatesPath));
$retryReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/admin/identities/crm/retry-sync');
$retryReq->set_param('job_id', (int)$jobC['id']);
$retryResp = $identityController->adminRetryCrmSync($retryReq);

assertPhase2($retryResp->get_status() === 200, "Admin retry endpoint returned HTTP 200");
$retryData = $retryResp->get_data();
assertPhase2(!empty($retryData['success']), "Admin retry returned success: true");

// Verify outbox job is now completed
$recoveredJobC = $wpdb->get_row($wpdb->prepare(
    "SELECT status, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE id = %d",
    (int)$jobC['id']
), ARRAY_A);
assertPhase2($recoveredJobC['status'] === 'completed', "Recovered outbox job transitioned to 'completed'");
$recoveredReceiptsC = json_decode((string)$recoveredJobC['consumer_receipts'], true) ?: [];
assertPhase2(in_array('syncCrmIdentity', $recoveredReceiptsC, true), "Consumer receipt for syncCrmIdentity recorded on recovery");

// Verify identity linkage completed on recovery
$identityC = $identityRepo->getIdentityByWpUserId($studentCId);
$cleanupIdentities[] = $identityC['id'];
assertPhase2(!empty($identityC), "Student C identity linked after safe recovery");
assertPhase2($identityC['status'] === 'enrolled', "Student C identity status is 'enrolled'");

// -----------------------------------------------------------------------------
// SECTION 6B: Safe CRM Retries (Active Leases & Unrelated Jobs Rejected)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 6B: Safe CRM Retries (Active Leases & Unrelated Jobs Rejected) ---" . PHP_EOL;

// 1. Rejection of active worker lease
$activeLeaseJobId = $wpdb->insert("{$wpdb->prefix}cnm_outbox_events", [
    'event_uuid'       => 'evt_test_lease_' . uniqid(),
    'action_id'        => 'adm_test_active_lease_' . uniqid(),
    'student_id'       => $studentCId,
    'event_type'       => 'admission_completed',
    'tool_type'        => 'commerce',
    'status'           => 'claimed',
    'claim_token'      => 'tok_active_worker',
    'lease_expires_at' => date('Y-m-d H:i:s', time() + 300),
    'created_at'       => current_time('mysql'),
    'updated_at'       => current_time('mysql'),
]);
$activeJobId = $wpdb->insert_id;

$retryActiveReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/admin/identities/crm/retry-sync');
$retryActiveReq->set_param('job_id', $activeJobId);
$retryActiveResp = $identityController->adminRetryCrmSync($retryActiveReq);

assertPhase2($retryActiveResp->get_status() === 409, "Retry on job with active worker lease rejected with HTTP 409 Conflict");
$activeData = $retryActiveResp->get_data();
assertPhase2(!empty($activeData['active_worker_lease']), "Response identifies active_worker_lease: true");
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['id' => $activeJobId]);

// 2. Rejection of unrelated job (non-admission event)
$unrelatedJobId = $wpdb->insert("{$wpdb->prefix}cnm_outbox_events", [
    'event_uuid' => 'evt_test_unrelated_' . uniqid(),
    'action_id'  => 'unrelated_doubt_event_' . uniqid(),
    'student_id' => $studentCId,
    'event_type' => 'doubt_submitted',
    'tool_type'  => 'doubts',
    'status'     => 'failed',
    'created_at' => current_time('mysql'),
    'updated_at' => current_time('mysql'),
]);
$unrelatedId = $wpdb->insert_id;

$retryUnrelatedReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/admin/identities/crm/retry-sync');
$retryUnrelatedReq->set_param('job_id', $unrelatedId);
$retryUnrelatedResp = $identityController->adminRetryCrmSync($retryUnrelatedReq);

assertPhase2($retryUnrelatedResp->get_status() === 400, "Retry on unrelated non-admission job rejected with HTTP 400");
$unrelatedData = $retryUnrelatedResp->get_data();
assertPhase2(!empty($unrelatedData['unrelated_job']), "Response identifies unrelated_job: true");
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['id' => $unrelatedId]);

// 3. Rejection of already-completed job
$retryCompletedReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/admin/identities/crm/retry-sync');
$retryCompletedReq->set_param('job_id', (int)$jobC['id']); // Already completed!
$retryCompletedResp = $identityController->adminRetryCrmSync($retryCompletedReq);
assertPhase2($retryCompletedResp->get_status() === 400, "Retry on already-completed job rejected with HTTP 400");
$completedData = $retryCompletedResp->get_data();
assertPhase2(!empty($completedData['already_completed']), "Response identifies already_completed: true");

// -----------------------------------------------------------------------------
// SECTION 7: Authoritative Precedence (Commerce & Entitlements vs Spreadsheet Notes)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 7: Authoritative Precedence Check ---" . PHP_EOL;

// Create a student who has NO purchases and NO entitlements
$studentDId = $createTestStudent('stu_p2_d', 'student.d@example.com', '9811100099', 'Fake Paid Student');

// Create an identity with deceptive spreadsheet notes claiming full payment and access
$deceptiveIdentity = $identityRepo->createIdentity([
    'identity_type' => 'student',
    'status'        => 'lead',
    'wp_user_id'    => $studentDId,
    'first_name'    => 'Fake',
    'last_name'     => 'Student',
    'display_name'  => 'Fake Paid Student',
    'email'         => 'student.d@example.com',
    'phone'         => '9811100099',
    'source'        => 'crm_import',
    'metadata'      => [
        'crm_payment_notes' => 'Paid INR 49,999 in Full (Imported from Legacy CRM)',
        'crm_access_notes'  => 'Full Lifetime Access Granted to RECONNECT, REWIRE, and REFOCUS',
        'gateway_status'    => 'settled_external',
        'is_paid'           => true,
    ],
]);
$cleanupIdentities[] = $deceptiveIdentity['id'];

// Test: Entitlements repository remains strictly authoritative for access
assertPhase2(!$entRepo->hasAccess($studentDId, 'reconnect'), "hasAccess('reconnect') returns FALSE despite spreadsheet access notes");
assertPhase2(!$entRepo->hasAccess($studentDId, 'rewire'), "hasAccess('rewire') returns FALSE despite spreadsheet access notes");
assertPhase2(!$entRepo->hasAccess($studentDId, 'refocus'), "hasAccess('refocus') returns FALSE despite spreadsheet access notes");

// Test: Commerce repository remains strictly authoritative for payments
$studentDOrders = $orderRepo->listOrders(['student_id' => $studentDId]);
assertPhase2(empty($studentDOrders), "listOrders returns 0 orders; spreadsheet payment notes create NO commerce payment status");

// -----------------------------------------------------------------------------
// SECTION 8: Identity Detail API & Admin Profile Structure
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 8: Identity Detail API & Admin Profile ---" . PHP_EOL;

// Call adminGetIdentity for Student A
$detailReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/admin/identities/' . $finalIdentityA['id']);
$detailReq->set_url_params(['id' => (int)$finalIdentityA['id']]);
$detailResp = $identityController->adminGetIdentity($detailReq);

assertPhase2($detailResp->get_status() === 200, "adminGetIdentity returned HTTP 200");
$detailData = $detailResp->get_data();

assertPhase2(!empty($detailData['identity']), "Response contains identity details");
assertPhase2($detailData['identity']['unified_id'] === $finalIdentityA['unified_id'], "Response returns authoritative permanent Unified ID");
assertPhase2(!empty($detailData['wp_user']), "Response contains linked WordPress user object");
assertPhase2(count($detailData['orders']) === 2, "Response contains authoritative commerce orders (count: 2)");
assertPhase2(count($detailData['entitlements']) === 2, "Response contains authoritative entitlements (count: 2)");
assertPhase2(isset($detailData['onboarding_status']), "Response contains onboarding progress structure");
assertPhase2(isset($detailData['crm_status']), "Response contains CRM operational status");

// -----------------------------------------------------------------------------
// SECTION 9: Final Academic & Commerce Invariant Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 9: Final Academic & Commerce Invariants ---" . PHP_EOL;

$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertPhase2(!empty($postS96Score), "FINAL: Student 96 score row 167 exists");
assertPhase2((float)$postS96Score['score_obtained'] === 175.00, "FINAL: Student 96 score row 167 remains exactly 175.00");

$postS96ToolCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertPhase2($postS96ToolCount === 17, "FINAL: Student 96 universal tool states count remains exactly 17");

$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24 AND student_id = 95", ARRAY_A);
assertPhase2(!empty($postS95Row24), "FINAL: Student 95 invariant row 24 intact");

// -----------------------------------------------------------------------------
// Teardown Test Fixtures
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Cleaning up test fixtures ---" . PHP_EOL;

foreach ($cleanupOrders as $oid) {
    $wpdb->delete("{$wpdb->prefix}cnm_orders", ['id' => $oid]);
}
foreach ($cleanupOutboxActions as $act) {
    $wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['action_id' => $act]);
}
foreach ($cleanupIdentities as $iid) {
    $wpdb->delete("{$wpdb->prefix}cnm_identities", ['id' => $iid]);
}
foreach ($createdTestUsers as $uid) {
    $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $uid]);
    $wpdb->delete("{$wpdb->prefix}cnm_entitlement_audit_log", ['student_id' => $uid]);
    wp_delete_user($uid);
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  CRM PHASE 2 ACCEPTANCE SUITE: {$assertionCount} / {$assertionCount} ASSERTIONS PASSED" . PHP_EOL;
echo "====================================================================" . PHP_EOL;
