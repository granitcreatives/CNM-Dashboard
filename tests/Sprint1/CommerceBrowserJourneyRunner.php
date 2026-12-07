<?php
declare(strict_types=1);

/**
 * Real Browser Journey Runner for Commerce & Orders Administration
 * Uses Headless Chrome CDP to verify:
 * 1. Student UI: /checkout?offer=reconnect_full opens, initiates order with stable checkout action ID in sessionStorage,
 *    handles modal dismissal, and reloads to resume the identical payable order.
 * 2. Admin UI: /admin/orders displays admitted orders with failed post-processing, and clicking
 *    "Retry Worker" triggers POST /commerce/admin/orders/{id}/retry-post-processing using valid nonce,
 *    updating the outbox event and metadata.
 * 3. Invariant checks maintained throughout.
 */

define('WP_USE_THEMES', false);
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\Commerce\Gateway\RazorpayTestGateway;
use CNM\Dashboard\Database\CommerceOrderRepository;
use CNM\Dashboard\Database\EntitlementRepository;

global $wpdb;

echo "====================================================================" . PHP_EOL;
echo "  CNM LMS SPRINT 1 COMMERCE: REAL BROWSER APPLICATION CONTROLS JOURNEY" . PHP_EOL;
echo "  [CONTROLLED GATEWAY FIXTURE: LOCAL SIMULATION HARNESS]              " . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// 1. Invariant Pre-check
$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

if (empty($s96Score) || (float)$s96Score['score_obtained'] !== 175.00 || $s96ToolStates !== 17 || empty($s95Row24)) {
    die("FATAL: Invariant pre-check failed. Aborting." . PHP_EOL);
}
echo "  [PASS] Pre-test Invariants verified (Student 96 score 167 at 175.00, 17 tool states; Student 95 row 24 intact)" . PHP_EOL;

// 2. Setup Disposable Users
$uidSuffix = substr(md5(uniqid('comm_brw', true)), 0, 8);

$adminUname = 'adm_brw_' . $uidSuffix;
$adminId = wp_create_user($adminUname, 'AdminPass123!', $adminUname . '@test.local');
$adminUser = new WP_User($adminId);
$adminUser->set_role('administrator');

$studUname = 'stu_brw_' . $uidSuffix;
$studentId = wp_create_user($studUname, 'StudentPass123!', $studUname . '@test.local');
$studentUser = new WP_User($studentId);
$studentUser->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);

echo "  [PASS] Created disposable users: Admin #{$adminId}, Student #{$studentId}" . PHP_EOL;

// 3. Setup Order Fixture for Admin Retry Test (Admitted Order with Failed Post-Processing)
$orderRepo = new CommerceOrderRepository();
$failedOrder = $orderRepo->createOrder(
    $studentId,
    'reconnect_full',
    'reconnect',
    499900,
    'INR',
    'razorpay',
    'order_test_failed_post_' . $uidSuffix,
    [
        'post_processing' => [
            'status' => 'failed',
            'error'  => 'Simulated WhatsApp notification timeout for testing',
        ]
    ]
);
$failedOrderId = (int) $failedOrder['id'];
$orderRepo->updatePaymentStatus($failedOrderId, 'captured', 'pay_test_' . $uidSuffix, 'sig_test_' . $uidSuffix);
$orderRepo->updateAdmissionStatus($failedOrderId, 'admitted', null);

// Insert corresponding failed outbox event
$outboxActionId = 'adm_' . $failedOrder['order_number'];
$wpdb->insert("{$wpdb->prefix}cnm_outbox_events", [
    'event_uuid'   => wp_generate_uuid4(),
    'action_id'    => $outboxActionId,
    'student_id'   => $studentId,
    'tool_type'    => 'commerce',
    'tool_key'     => 'order',
    'event_type'   => 'admission_completed',
    'payload'      => wp_json_encode(['order_number' => $failedOrder['order_number'], 'student_id' => $studentId]),
    'payload_hash' => hash('sha256', $outboxActionId),
    'status'       => 'failed',
    'last_error'   => 'Simulated WhatsApp notification timeout for testing',
    'attempts'     => 1,
    'max_attempts' => 5,
    'created_at'   => current_time('mysql'),
    'updated_at'   => current_time('mysql'),
]);

echo "  [PASS] Created admitted order #{$failedOrderId} with failed post-processing and outbox event '{$outboxActionId}'" . PHP_EOL;

// 4. Generate Auth Cookies
$adminCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($adminId, time() + 3600, 'logged_in');
$studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');

// 5. Execute CDP Real Browser Journey Test
echo PHP_EOL . "--- Executing Headless Chrome Commerce Real Browser Journey ---" . PHP_EOL;
$jsScript = __DIR__ . '/CommerceBrowserJourneyTest.js';
$cmd = 'node "' . $jsScript . '"'
    . ' --admin-cookie "' . $adminCookie . '"'
    . ' --student-cookie "' . $studentCookie . '"'
    . ' --failed-order-id "' . $failedOrderId . '"';

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];
$process = proc_open($cmd, $descriptors, $pipes);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[0]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);

echo $stdout . PHP_EOL;
if (!empty($stderr)) {
    echo "STDERR: " . $stderr . PHP_EOL;
}

if ($exitCode !== 0) {
    echo "X [FAIL] Headless Chrome Commerce journey test failed with exit code {$exitCode}" . PHP_EOL;
} else {
    echo "  [PASS] Headless Chrome Commerce journey test completed successfully (exit code 0)" . PHP_EOL;
}

// 6. Verify in DB that Retry Worker button transitioned outbox event to pending
$updatedOutboxStatus = $wpdb->get_var($wpdb->prepare(
    "SELECT status FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
    $outboxActionId
));
$updatedOrder = $orderRepo->findById($failedOrderId);
$updatedMeta = !empty($updatedOrder['metadata_json']) ? json_decode((string)$updatedOrder['metadata_json'], true) : [];
$postProcessingStatus = $updatedMeta['post_processing']['status'] ?? '';

echo "  Outbox event status in DB: {$updatedOutboxStatus}" . PHP_EOL;
echo "  Order post_processing status in DB: {$postProcessingStatus}" . PHP_EOL;

if ($updatedOutboxStatus !== 'pending' || $postProcessingStatus !== 'pending') {
    echo "X [FAIL] Retry worker did not transition job and metadata to pending!" . PHP_EOL;
    $exitCode = 1;
} else {
    echo "  [PASS] Verified: Retry Worker successfully transitioned outbox job and order metadata to 'pending'!" . PHP_EOL;
}

// 7. Cleanup Disposable Fixtures
echo PHP_EOL . "--- Cleaning Up Disposable Test Fixtures ---" . PHP_EOL;
$wpdb->delete("{$wpdb->prefix}cnm_orders", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlement_audit_log", ['student_id' => $studentId]);
wp_delete_user($adminId);
wp_delete_user($studentId);
echo "  [PASS] Cleaned up disposable users, orders, and outbox events." . PHP_EOL;

// 8. Verify Post-Test Invariants
$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$postS96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

if ((float)$postS96Score['score_obtained'] !== 175.00 || $postS96ToolStates !== 17 || $postS95Row24['updated_at'] !== $s95Row24['updated_at']) {
    die("FATAL: Invariant post-check failed!" . PHP_EOL);
}
echo "  [PASS] Post-test Invariants 100% verified intact." . PHP_EOL;

if ($exitCode !== 0) {
    exit(1);
}

echo "====================================================================" . PHP_EOL;
echo "  COMMERCE REAL BROWSER JOURNEY COMPLETE: ALL CHECKS PASSED!        " . PHP_EOL;
echo "====================================================================" . PHP_EOL;
exit(0);
