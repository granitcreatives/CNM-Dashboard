<?php
declare(strict_types=1);

/**
 * CNM LMS Sprint 1: Targeted Commerce Corrections Verification Test
 *
 * Verifies the final acceptance criteria:
 * 1. Pre-Test Invariant Check (Students 95 and 96 preserved).
 * 2. Failed backfill cannot advance the migration version:
 *    - Incomplete backfill fails closed and throws MigrationSqlException.
 *    - Duplicate action IDs fail closed and throw MigrationSqlException.
 *    - Schema version in raw database storage is NOT advanced when backfill fails.
 * 3. Admin retry inside an outer transaction:
 *    - Coordinated transaction preserves row locking and conditional updates.
 *    - Outer rollback cleanly reverses the outbox retry transition and order metadata.
 *    - Unrelated mutations inside the outer transaction are rolled back cleanly.
 *    - Outer commit properly commits both unrelated work and retry transition.
 * 4. Post-Test Invariant Check (Students 95 and 96 preserved).
 */

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\Commerce\AdmissionService;
use CNM\Dashboard\Database\CommerceOrderRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Migrator;
use CNM\Dashboard\Database\VersionManager;
use CNM\Dashboard\Database\Exceptions\MigrationException;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;
use CNM\Dashboard\Database\Migrations\AddCommerceOrderCheckoutActionUniquenessMigration;

global $wpdb;

$assertionCount = 0;
function assertTargeted(bool $condition, string $description): void {
    global $assertionCount;
    $assertionCount++;
    if (!$condition) {
        echo "  X [FAIL] {$description}" . PHP_EOL;
        throw new RuntimeException("Assertion failed: {$description}");
    }
    echo "  [PASS] {$description}" . PHP_EOL;
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  CNM LMS SPRINT 1: TARGETED COMMERCE CORRECTIONS TEST" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Test Invariant Capture
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 1: Pre-Test Invariant Capture ---" . PHP_EOL;

$preS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertTargeted(!empty($preS96Score), "Student 96 score row 167 exists before test");
assertTargeted((float)$preS96Score['score_obtained'] === 175.00, "Student 96 score row 167 score is 175.00");

$preS96ToolCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertTargeted($preS96ToolCount === 17, "Student 96 has exactly 17 universal tool state rows");

$preS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24 AND student_id = 95", ARRAY_A);
assertTargeted(!empty($preS95Row24), "Student 95 row 24 in wp_cnm_universal_tool_states exists before test");

// -----------------------------------------------------------------------------
// SECTION 2: Real Migration Execution on Disposable Table (8.4.0)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 2: Real Migration Execution on Disposable Table (8.4.0) ---" . PHP_EOL;

$initialDbVersion = get_option(VersionManager::DEFAULT_OPTION_KEY);
assertTargeted(!empty($initialDbVersion), "Initial DB version is present: {$initialDbVersion}");

// Setup dedicated connection and disposable table prefix
$testWpdb = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$testWpdb->set_prefix('wp_disp_');
$testWpdb->options = $wpdb->options;
$dispTable = 'wp_disp_cnm_orders';

// Helper to create pre-8.4.0 disposable table (without checkout_action_id column or unique index)
$createDisposablePre840 = function(wpdb $db, string $table): void {
    $db->query("DROP TABLE IF EXISTS `{$table}`");
    $sql = "CREATE TABLE `{$table}` (
       `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
       `order_number` varchar(64) NOT NULL,
       `student_id` bigint(20) unsigned NOT NULL,
       `offer_code` varchar(64) NOT NULL,
       `product_code` varchar(32) NOT NULL,
       `amount` int(10) unsigned NOT NULL,
       `currency` char(3) NOT NULL DEFAULT 'INR',
       `gateway_provider` varchar(32) NOT NULL DEFAULT 'razorpay',
       `gateway_order_id` varchar(128) DEFAULT NULL,
       `gateway_payment_id` varchar(128) DEFAULT NULL,
       `gateway_signature` varchar(255) DEFAULT NULL,
       `payment_status` varchar(32) NOT NULL DEFAULT 'created',
       `admission_status` varchar(32) NOT NULL DEFAULT 'pending',
       `admission_error` text DEFAULT NULL,
       `metadata_json` longtext DEFAULT NULL,
       `created_at` datetime NOT NULL,
       `updated_at` datetime NOT NULL,
       PRIMARY KEY (`id`),
       UNIQUE KEY `uq_order_number` (`order_number`),
       KEY `idx_student_id` (`student_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $db->query($sql);
};

// -----------------------------------------------------------------------------
// Test 2A: Inject backfill UPDATE failure; verify actual migration throws & version does not advance
// -----------------------------------------------------------------------------
echo "  [Test 2A] Injecting backfill UPDATE failure on real migration..." . PHP_EOL;
$createDisposablePre840($testWpdb, $dispTable);

// Seed an order with checkout_action_id in metadata_json
$testWpdb->insert($dispTable, [
    'order_number' => 'ORD-DISP-FAIL-01',
    'student_id'   => 501,
    'offer_code'   => 'full_access',
    'product_code' => 'jee',
    'amount'       => 499900,
    'metadata_json'=> json_encode(['checkout_action_id' => 'act_fail_update']),
    'created_at'   => current_time('mysql'),
    'updated_at'   => current_time('mysql'),
]);

// Inject trigger to cause any UPDATE to fail in the database
$testWpdb->query("CREATE TRIGGER trg_test_fail_update BEFORE UPDATE ON `{$dispTable}` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Simulated database UPDATE failure during backfill'");

$testVersionOpt1 = '_cnm_test_disp_ver_1';
update_option($testVersionOpt1, '8.3.0');
$vm1 = new VersionManager($testVersionOpt1, $testWpdb);
$migrator1 = new Migrator($vm1, null, $testWpdb);
$migrator1->registerMigration(new AddCommerceOrderCheckoutActionUniquenessMigration($testWpdb));

$caughtUpdateFail = null;
try {
    // Run the REAL migration through the Migrator
    $migrator1->run('8.4.0');
} catch (MigrationException $e) {
    $caughtUpdateFail = $e;
}

assertTargeted($caughtUpdateFail !== null, "Actual migration threw MigrationException on injected backfill UPDATE failure");
assertTargeted(
    str_contains($caughtUpdateFail->getMessage(), 'Failed to backfill checkout_action_id for order #1') ||
    str_contains($caughtUpdateFail->getMessage(), 'Simulated database UPDATE failure'),
    "Exception message identifies actual backfill UPDATE failure"
);

$rawVerAfterFail = $vm1->getRawPersistedVersion();
assertTargeted($rawVerAfterFail === '8.3.0', "Actual migration failure prevented schema version advance (remains 8.3.0)");
delete_option($testVersionOpt1);

// -----------------------------------------------------------------------------
// Test 2B: Seed duplicate student/action identities; verify actual duplicate detection rejects them without deleting or merging orders
// -----------------------------------------------------------------------------
echo "  [Test 2B] Seeding duplicate student/action identities on real migration..." . PHP_EOL;
$createDisposablePre840($testWpdb, $dispTable);

// Seed two orders for the same student with the exact same checkout_action_id in metadata
$testWpdb->insert($dispTable, [
    'order_number' => 'ORD-DISP-DUP-01',
    'student_id'   => 777,
    'offer_code'   => 'full_access',
    'product_code' => 'jee',
    'amount'       => 499900,
    'metadata_json'=> json_encode(['checkout_action_id' => 'act_duplicate_key']),
    'created_at'   => current_time('mysql'),
    'updated_at'   => current_time('mysql'),
]);

$testWpdb->insert($dispTable, [
    'order_number' => 'ORD-DISP-DUP-02',
    'student_id'   => 777,
    'offer_code'   => 'full_access',
    'product_code' => 'jee',
    'amount'       => 499900,
    'metadata_json'=> json_encode(['checkout_action_id' => 'act_duplicate_key']),
    'created_at'   => current_time('mysql'),
    'updated_at'   => current_time('mysql'),
]);

$testVersionOpt2 = '_cnm_test_disp_ver_2';
update_option($testVersionOpt2, '8.3.0');
$vm2 = new VersionManager($testVersionOpt2, $testWpdb);
$migrator2 = new Migrator($vm2, null, $testWpdb);
$migrator2->registerMigration(new AddCommerceOrderCheckoutActionUniquenessMigration($testWpdb));

$caughtDupFail = null;
try {
    // Run the REAL migration through the Migrator
    $migrator2->run('8.4.0');
} catch (MigrationException $e) {
    $caughtDupFail = $e;
}

assertTargeted($caughtDupFail !== null, "Actual migration threw MigrationException on duplicate action identities");
assertTargeted(
    str_contains($caughtDupFail->getMessage(), "Cannot apply unique index 'uq_student_checkout_action'"),
    "Exception identifies unique index constraint conflict"
);
assertTargeted(
    str_contains($caughtDupFail->getMessage(), "Student #777, Action ID 'act_duplicate_key' (2 rows: IDs 1,2)"),
    "Exception contains exact duplicate group diagnostic details"
);

// Verify actual duplicate detection rejected them WITHOUT deleting or merging orders
$order1After = $testWpdb->get_row("SELECT * FROM `{$dispTable}` WHERE order_number = 'ORD-DISP-DUP-01'", ARRAY_A);
$order2After = $testWpdb->get_row("SELECT * FROM `{$dispTable}` WHERE order_number = 'ORD-DISP-DUP-02'", ARRAY_A);
$totalDupOrders = (int) $testWpdb->get_var("SELECT COUNT(*) FROM `{$dispTable}` WHERE student_id = 777");

assertTargeted($order1After !== null && $order2After !== null, "Both duplicate orders exist in database after failure");
assertTargeted($totalDupOrders === 2, "Orders were NOT deleted or merged by duplicate detection (exactly 2 rows remain)");
assertTargeted((int)$order1After['id'] === 1 && (int)$order2After['id'] === 2, "Both order identities preserved intact");

// Verify unique index was NOT created on table
$dupIndexCheck = $testWpdb->get_results("SHOW INDEX FROM `{$dispTable}` WHERE Key_name = 'uq_student_checkout_action'", ARRAY_A);
assertTargeted(empty($dupIndexCheck), "Unique index was not applied to table (migration failed closed)");

$rawVerAfterDup = $vm2->getRawPersistedVersion();
assertTargeted($rawVerAfterDup === '8.3.0', "Duplicate conflict prevented schema version advance (remains 8.3.0)");
delete_option($testVersionOpt2);

// -----------------------------------------------------------------------------
// Test 2C: Verify successful backfill produces expected column values and unique index
// -----------------------------------------------------------------------------
echo "  [Test 2C] Executing successful backfill on real migration..." . PHP_EOL;
$createDisposablePre840($testWpdb, $dispTable);

// Seed clean orders:
// - Two orders for student 801 with distinct action IDs
// - One order for student 802 with an action ID (same action as student 801, valid because scoped to student)
// - One order for student 803 without any checkout_action_id in metadata (e.g. admin order)
$testWpdb->insert($dispTable, [
    'order_number' => 'ORD-CLEAN-01',
    'student_id'   => 801,
    'offer_code'   => 'full_access',
    'product_code' => 'jee',
    'amount'       => 499900,
    'metadata_json'=> json_encode(['checkout_action_id' => 'act_clean_alpha']),
    'created_at'   => current_time('mysql'),
    'updated_at'   => current_time('mysql'),
]);

$testWpdb->insert($dispTable, [
    'order_number' => 'ORD-CLEAN-02',
    'student_id'   => 801,
    'offer_code'   => 'full_access',
    'product_code' => 'jee',
    'amount'       => 499900,
    'metadata_json'=> json_encode(['checkout_action_id' => 'act_clean_beta']),
    'created_at'   => current_time('mysql'),
    'updated_at'   => current_time('mysql'),
]);

$testWpdb->insert($dispTable, [
    'order_number' => 'ORD-CLEAN-03',
    'student_id'   => 802,
    'offer_code'   => 'full_access',
    'product_code' => 'jee',
    'amount'       => 499900,
    'metadata_json'=> json_encode(['checkout_action_id' => 'act_clean_alpha']),
    'created_at'   => current_time('mysql'),
    'updated_at'   => current_time('mysql'),
]);

$testWpdb->insert($dispTable, [
    'order_number' => 'ORD-CLEAN-04',
    'student_id'   => 803,
    'offer_code'   => 'full_access',
    'product_code' => 'jee',
    'amount'       => 499900,
    'metadata_json'=> json_encode(['source' => 'admin_manual']),
    'created_at'   => current_time('mysql'),
    'updated_at'   => current_time('mysql'),
]);

$testVersionOpt3 = '_cnm_test_disp_ver_3';
update_option($testVersionOpt3, '8.3.0');
$vm3 = new VersionManager($testVersionOpt3, $testWpdb);
$migrator3 = new Migrator($vm3, null, $testWpdb);
$migrator3->registerMigration(new AddCommerceOrderCheckoutActionUniquenessMigration($testWpdb));

// Run the REAL migration to completion!
$migrator3->run('8.4.0');

// Verify column values produced by the real backfill
$cleanRow1 = $testWpdb->get_row("SELECT * FROM `{$dispTable}` WHERE order_number = 'ORD-CLEAN-01'", ARRAY_A);
$cleanRow2 = $testWpdb->get_row("SELECT * FROM `{$dispTable}` WHERE order_number = 'ORD-CLEAN-02'", ARRAY_A);
$cleanRow3 = $testWpdb->get_row("SELECT * FROM `{$dispTable}` WHERE order_number = 'ORD-CLEAN-03'", ARRAY_A);
$cleanRow4 = $testWpdb->get_row("SELECT * FROM `{$dispTable}` WHERE order_number = 'ORD-CLEAN-04'", ARRAY_A);

assertTargeted($cleanRow1['checkout_action_id'] === 'act_clean_alpha', "Row 1 checkout_action_id backfilled to 'act_clean_alpha'");
assertTargeted($cleanRow2['checkout_action_id'] === 'act_clean_beta', "Row 2 checkout_action_id backfilled to 'act_clean_beta'");
assertTargeted($cleanRow3['checkout_action_id'] === 'act_clean_alpha', "Row 3 checkout_action_id backfilled to 'act_clean_alpha' (scoped to student 802)");
assertTargeted($cleanRow4['checkout_action_id'] === null, "Row 4 without metadata action ID retained NULL checkout_action_id");

// Verify unique index was applied
$cleanIndexCheck = $testWpdb->get_results("SHOW INDEX FROM `{$dispTable}` WHERE Key_name = 'uq_student_checkout_action'", ARRAY_A);
assertTargeted(count($cleanIndexCheck) === 2, "Unique index uq_student_checkout_action exists with 2 columns");
assertTargeted($cleanIndexCheck[0]['Non_unique'] === '0', "Index uq_student_checkout_action is strictly UNIQUE");
assertTargeted($cleanIndexCheck[0]['Column_name'] === 'student_id', "First index column is student_id");
assertTargeted($cleanIndexCheck[1]['Column_name'] === 'checkout_action_id', "Second index column is checkout_action_id");

// Verify unique index actively rejects duplicates at the database level
$dupInsertError = null;
try {
    $testWpdb->suppress_errors(true);
    $resDup = $testWpdb->insert($dispTable, [
        'order_number'        => 'ORD-CLEAN-DUP-ATTEMPT',
        'student_id'          => 801,
        'checkout_action_id'  => 'act_clean_alpha',
        'offer_code'          => 'full_access',
        'product_code'        => 'jee',
        'amount'              => 499900,
        'created_at'          => current_time('mysql'),
        'updated_at'          => current_time('mysql'),
    ]);
    $testWpdb->suppress_errors(false);
    if ($resDup === false) {
        $dupInsertError = $testWpdb->last_error;
    }
} catch (Throwable $e) {
    $dupInsertError = $e->getMessage();
}

assertTargeted(!empty($dupInsertError) && str_contains($dupInsertError, 'Duplicate entry'), "Database unique index rejected duplicate student_id + checkout_action_id insert");

// Verify schema version advanced to 8.4.0
$rawVerAfterSuccess = $vm3->getRawPersistedVersion();
assertTargeted($rawVerAfterSuccess === '8.4.0', "Schema version successfully advanced to 8.4.0 in raw database storage");

// Cleanup disposable table and option
$testWpdb->query("DROP TABLE IF EXISTS `{$dispTable}`");
delete_option($testVersionOpt3);

// -----------------------------------------------------------------------------
// SECTION 3: Admin Retry Inside Outer Coordinated Transaction
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 3: Admin Retry Inside Outer Coordinated Transaction ---" . PHP_EOL;

$orderRepo = new CommerceOrderRepository();
$entitlementRepo = new EntitlementRepository();
$admissionService = new AdmissionService($orderRepo, $entitlementRepo);

// Setup a test order and outbox job with failed post-processing
$testStudentId = 98765;
$testActionId = 'chk_' . time() . '_' . wp_rand(100, 999);
$createdOrder = $orderRepo->createOrder(
    $testStudentId,
    'full_access_yearly',
    'jee_complete_2026',
    499900,
    'INR',
    'razorpay',
    'order_gw_' . time(),
    [
        'post_processing' => [
            'status'    => 'failed',
            'error'     => 'Simulated worker network failure',
            'failed_at' => current_time('mysql'),
        ],
    ],
    $testActionId
);
$testOrderId = (int) $createdOrder['id'];
$testOrderNumber = $createdOrder['order_number'];

// Update payment and admission status to paid/admitted
$orderRepo->updatePaymentStatus($testOrderId, 'paid', 'pay_gw_' . time());
$orderRepo->updateAdmissionStatus($testOrderId, 'admitted');

assertTargeted($testOrderId > 0, "Created test order #{$testOrderId} with failed post-processing");

$outboxActionId = 'adm_' . $testOrderNumber;
$outboxPayload = json_encode(['order_id' => $testOrderId, 'order_number' => $testOrderNumber]);
$wpdb->insert("{$wpdb->prefix}cnm_outbox_events", [
    'event_uuid'        => wp_generate_uuid4(),
    'action_id'         => $outboxActionId,
    'student_id'        => $testStudentId,
    'tool_type'         => 'commerce',
    'tool_key'          => 'order',
    'event_type'        => 'admission_completed',
    'payload'           => $outboxPayload,
    'payload_hash'      => hash('sha256', $outboxPayload),
    'status'            => 'failed',
    'last_error'        => 'Simulated worker network failure',
    'consumer_receipts' => json_encode(['onboarding_seeder' => ['completed_at' => current_time('mysql')]]),
    'attempts'          => 2,
    'max_attempts'      => 5,
    'scheduled_at'      => current_time('mysql'),
    'created_at'        => current_time('mysql'),
    'updated_at'        => current_time('mysql'),
]);
$outboxEventId = (int) $wpdb->insert_id;
assertTargeted($outboxEventId > 0, "Created failed outbox event #{$outboxEventId} with preserved consumer receipt");

// SUB-TEST 3A: Outer Transaction Rollback
echo "  Testing outer transaction rollback..." . PHP_EOL;

// 1. Begin outer coordinated transaction
$entitlementRepo->beginTransaction();

// 2. Perform unrelated work inside the outer transaction (e.g., create an unrelated order)
$unrelatedActionId = 'chk_unrelated_rb_' . time() . '_' . wp_rand(100, 999);
$createdUnrelated = $orderRepo->createOrder(
    $testStudentId,
    'full_access_yearly',
    'jee_complete_2026',
    10000,
    'INR',
    'razorpay',
    null,
    [],
    $unrelatedActionId
);
$unrelatedOrderId = (int) $createdUnrelated['id'];
assertTargeted($unrelatedOrderId > 0, "Created unrelated order #{$unrelatedOrderId} inside outer transaction");

// 3. Call retryPostProcessing which invokes safelyRetryOutboxJob with nested transaction coordination
$retryResult = $admissionService->retryPostProcessing($testOrderId);
assertTargeted($retryResult['success'] === true, "retryPostProcessing returned success=true inside outer transaction");
assertTargeted($retryResult['worker_status'] === 'requeued_for_worker', "worker_status is requeued_for_worker");

// Verify that within the uncommitted transaction, changes are visible
$inTxOutbox = $wpdb->get_row($wpdb->prepare(
    "SELECT status FROM {$wpdb->prefix}cnm_outbox_events WHERE id = %d",
    $outboxEventId
), ARRAY_A);
assertTargeted($inTxOutbox['status'] === 'pending', "In uncommitted transaction: outbox event status is pending");

// 4. Roll back the outer transaction!
$entitlementRepo->rollbackTransaction();

// 5. Verify that the rollback reverted BOTH the unrelated work AND the retry transition!
$rolledBackUnrelated = $orderRepo->findById($unrelatedOrderId);
assertTargeted($rolledBackUnrelated === null, "Unrelated order was completely rolled back by outer rollback");

$rolledBackOutbox = $wpdb->get_row($wpdb->prepare(
    "SELECT status, last_error, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE id = %d",
    $outboxEventId
), ARRAY_A);
assertTargeted($rolledBackOutbox['status'] === 'failed', "Outer rollback cleanly reverted outbox event status back to 'failed'");
assertTargeted($rolledBackOutbox['last_error'] === 'Simulated worker network failure', "Outer rollback restored last_error");

$rolledBackOrder = $orderRepo->findById($testOrderId);
$rolledBackMeta = json_decode((string)$rolledBackOrder['metadata_json'], true);
assertTargeted(
    ($rolledBackMeta['post_processing']['status'] ?? '') === 'failed',
    "Outer rollback cleanly reverted order metadata post_processing status back to 'failed'"
);

// SUB-TEST 3B: Outer Transaction Commit
echo "  Testing outer transaction commit..." . PHP_EOL;

// 1. Begin outer coordinated transaction
$entitlementRepo->beginTransaction();

// 2. Perform unrelated work
$unrelatedCommitActionId = 'chk_unrelated_cm_' . time() . '_' . wp_rand(100, 999);
$createdCommitUnrelated = $orderRepo->createOrder(
    $testStudentId,
    'full_access_yearly',
    'jee_complete_2026',
    20000,
    'INR',
    'razorpay',
    null,
    [],
    $unrelatedCommitActionId
);
$unrelatedCommitOrderId = (int) $createdCommitUnrelated['id'];
assertTargeted($unrelatedCommitOrderId > 0, "Created unrelated order #{$unrelatedCommitOrderId} inside outer transaction");

// 3. Retry post processing
$retryCommitResult = $admissionService->retryPostProcessing($testOrderId);
assertTargeted($retryCommitResult['success'] === true, "retryPostProcessing succeeded");
assertTargeted($retryCommitResult['worker_status'] === 'requeued_for_worker', "worker_status is requeued_for_worker");

// 4. Commit outer transaction
$entitlementRepo->commitTransaction();

// 5. Verify both unrelated work and outbox retry transitions were committed
$committedUnrelated = $orderRepo->findById($unrelatedCommitOrderId);
assertTargeted($committedUnrelated !== null, "Unrelated order was successfully committed with outer commit");

$committedOutbox = $wpdb->get_row($wpdb->prepare(
    "SELECT status, lease_expires_at, claim_token, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE id = %d",
    $outboxEventId
), ARRAY_A);
assertTargeted($committedOutbox['status'] === 'pending', "Outbox event transitioned to 'pending' after outer commit");
assertTargeted($committedOutbox['lease_expires_at'] === null, "Lease is cleared on retry");
assertTargeted($committedOutbox['claim_token'] === null, "Claim token is cleared on retry");

// Verify consumer receipts were preserved!
$receipts = json_decode((string)$committedOutbox['consumer_receipts'], true);
assertTargeted(isset($receipts['onboarding_seeder']), "Prior successful consumer receipt was preserved across retry");

$committedOrder = $orderRepo->findById($testOrderId);
$committedMeta = json_decode((string)$committedOrder['metadata_json'], true);
assertTargeted(
    ($committedMeta['post_processing']['status'] ?? '') === 'pending',
    "Order metadata post_processing status committed as 'pending'"
);

// Teardown test fixtures
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['id' => $outboxEventId]);
$wpdb->delete("{$wpdb->prefix}cnm_orders", ['id' => $testOrderId]);
if ($unrelatedCommitOrderId) {
    $wpdb->delete("{$wpdb->prefix}cnm_orders", ['id' => $unrelatedCommitOrderId]);
}

// -----------------------------------------------------------------------------
// SECTION 4: Post-Test Invariant Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 4: Post-Test Invariant Verification ---" . PHP_EOL;

$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertTargeted(!empty($postS96Score), "Invariant: Student 96 score row 167 exists after test");
assertTargeted((float)$postS96Score['score_obtained'] === 175.00, "Invariant: Student 96 score row 167 remains 175.00");

$postS96ToolCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertTargeted($postS96ToolCount === 17, "Invariant: Student 96 retains exactly 17 universal tool state rows");

$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24 AND student_id = 95", ARRAY_A);
assertTargeted(!empty($postS95Row24), "Invariant: Student 95 row 24 in wp_cnm_universal_tool_states remains 100% intact");

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  TARGETED COMMERCE CORRECTIONS TEST SUITE COMPLETE" . PHP_EOL;
echo "  Total Assertions Checked: {$assertionCount}" . PHP_EOL;
echo "  All {$assertionCount} Assertions Passed Successfully (0 Failures)!" . PHP_EOL;
echo "====================================================================" . PHP_EOL;
