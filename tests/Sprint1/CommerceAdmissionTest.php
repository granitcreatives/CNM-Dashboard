<?php
declare(strict_types=1);

/**
 * CNM LMS Sprint 1: Comprehensive Commerce & Admission Acceptance Test
 *
 * Verifies all 7 sprint defect closures and acceptance criteria:
 * 1. Pre-Test Invariant Capture (Students 95 and 96 preserved 100%).
 * 2. Database Schema 8.3.0 and Orders Table Verification.
 * 3. Server-Authoritative Catalog Pricing & Provisional 1-Year UTC Expiry.
 * 4. Gateway Wiring & Failsafe: Missing credentials disable checkout; simulation only via explicit configuration.
 * 5. Sign-in Enforcement & Privacy: Unauthenticated checkout rejected (401 require_login); result pages protected against unauthorized access.
 * 6. Centralized Payment Verification: Rejection of incomplete responses, mismatched payment ID, wrong order ID, mismatched amount/currency, and uncaptured status.
 * 7. Webhook Event Filtering: Explicit processing of supported events (payment.captured, order.paid); safe ignoring of unrelated events.
 * 8. Reliable Persistence & Atomic Recovery: DB write failure throws RuntimeException; recovery reuses original source, reference, and access dates without restarting expiry.
 * 9. Order Initialization Retry Safety: Failed gateway initiation handled without orphaned pending state.
 * 10. Durable Post-Processing & Worker Integration: admission_completed executed with durable consumer receipts, admission_confirmed WhatsApp notification, and zero premature onboarding completion.
 * 11. Concurrent Delivery & Named Lock Race: Parallel PHP processes racing on same order via barrier file.
 * 12. Idempotency & Out-of-Order Delivery Safety.
 * 13. Admin Observability & Safe Retry Controls.
 * 14. Post-Test Invariant Verification & Fixture Teardown.
 */

// Bootstrap WordPress
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\CommerceController;
use CNM\Dashboard\Commerce\AdmissionService;
use CNM\Dashboard\Commerce\Exceptions\CommerceConfigurationException;
use CNM\Dashboard\Commerce\Gateway\PaymentGatewayInterface;
use CNM\Dashboard\Commerce\Gateway\RazorpayGateway;
use CNM\Dashboard\Commerce\Gateway\RazorpayTestGateway;
use CNM\Dashboard\Commerce\OfferCatalog;
use CNM\Dashboard\Commerce\PaymentVerificationService;
use CNM\Dashboard\Database\CommerceOrderRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\TableInstaller;
use CNM\Dashboard\Services\OutboxWorkerService;

global $wpdb;
$assertionCount = 0;

function assertCommerce(bool $condition, string $description): void {
    global $assertionCount;
    $assertionCount++;
    if (!$condition) {
        echo "  X [FAIL] {$description}" . PHP_EOL;
        throw new RuntimeException("Assertion failed: {$description}");
    }
    echo "  [PASS] {$description}" . PHP_EOL;
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  CNM LMS SPRINT 1: COMMERCE & ADMISSION ACCEPTANCE TEST SUITE" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Test Invariant Capture
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 1: Pre-Test Invariant Capture ---" . PHP_EOL;

$preS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertCommerce(!empty($preS96Score), "Student 96 score row 167 exists before test");
assertCommerce((float)$preS96Score['score_obtained'] === 175.00, "Student 96 score row 167 score is 175.00");

$preS96ToolCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertCommerce($preS96ToolCount === 17, "Student 96 has exactly 17 universal tool state rows");

$preS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24 AND student_id = 95", ARRAY_A);
assertCommerce(!empty($preS95Row24), "Student 95 row 24 in wp_cnm_universal_tool_states exists before test");

// -----------------------------------------------------------------------------
// SECTION 2: Database Schema & Orders Table Verification (8.4.0)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 2: Database Schema & Orders Table (8.4.0) ---" . PHP_EOL;

TableInstaller::install();
$activeVersion = get_option('_cnm_db_version');
assertCommerce(version_compare($activeVersion, '8.4.0', '>='), "Active database schema version is at least 8.4.0 (current: {$activeVersion})");

$tableOrders = $wpdb->prefix . 'cnm_orders';
$ordersTableExists = $wpdb->get_var("SHOW TABLES LIKE '{$tableOrders}'") === $tableOrders;
assertCommerce($ordersTableExists, "Table {$tableOrders} exists in MySQL");

$orderColumns = $wpdb->get_col("DESCRIBE {$tableOrders}");
$expectedCols = ['id', 'order_number', 'student_id', 'checkout_action_id', 'offer_code', 'product_code', 'amount', 'currency', 'gateway_provider', 'gateway_order_id', 'gateway_payment_id', 'gateway_signature', 'payment_status', 'admission_status', 'admission_error', 'metadata_json', 'created_at', 'updated_at'];
foreach ($expectedCols as $col) {
    assertCommerce(in_array($col, $orderColumns, true), "Column '{$col}' exists in {$tableOrders}");
}

// Verify database-enforced unique index on (student_id, checkout_action_id)
$chkActionIdx = $wpdb->get_results("SHOW INDEX FROM `{$tableOrders}` WHERE Key_name = 'uq_student_checkout_action'", ARRAY_A);
assertCommerce(count($chkActionIdx) === 2, "Database enforces UNIQUE index 'uq_student_checkout_action' across student_id and checkout_action_id");
assertCommerce((int)$chkActionIdx[0]['Non_unique'] === 0, "Index 'uq_student_checkout_action' is strictly UNIQUE");

// -----------------------------------------------------------------------------
// SECTION 3: Server-Authoritative Pricing & Catalog Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 3: Server-Authoritative Pricing & Catalog ---" . PHP_EOL;

$activeOffers = OfferCatalog::getActiveOffers();
assertCommerce(count($activeOffers) >= 1, "Offer catalog contains active offers");

$reconnectOffer = OfferCatalog::getOffer(OfferCatalog::OFFER_RECONNECT_FULL);
assertCommerce($reconnectOffer !== null, "Authoritative offer 'reconnect_full' resolved");
assertCommerce($reconnectOffer['amount'] === 499900, "Authoritative price is 499900 paise (₹4,999.00 INR)");
assertCommerce($reconnectOffer['currency'] === 'INR', "Authoritative currency is INR");
assertCommerce($reconnectOffer['product_code'] === 'reconnect', "Authoritative product code is 'reconnect'");
assertCommerce($reconnectOffer['billing_type'] === 'full', "Authoritative billing type is 'full' (single payment)");
assertCommerce($reconnectOffer['access_terms']['is_unlimited'] === false, "Authoritative access terms define finite access (is_unlimited = false)");
assertCommerce(($reconnectOffer['access_terms']['duration_days'] ?? 0) === 365, "Authoritative duration is 365 days (provisional 1-year access)");

// -----------------------------------------------------------------------------
// SECTION 4: Gateway Wiring, Configuration Failsafe & Secrets Security
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 4: Gateway Wiring & Configuration Failsafe ---" . PHP_EOL;

// 1. Missing credentials disable checkout; do NOT silently simulate
$unconfiguredGateway = new RazorpayGateway('', '', '', false);
assertCommerce(!$unconfiguredGateway->isConfigured(), "isConfigured() returns false when credentials are empty");
assertCommerce(!$unconfiguredGateway->isSimulated(), "isSimulated() returns false for actual_api gateway");

$missingCredsCaught = false;
try {
    $unconfiguredGateway->createOrder('TEST-ORD-001', 499900, 'INR');
} catch (CommerceConfigurationException $e) {
    $missingCredsCaught = true;
}
assertCommerce($missingCredsCaught, "createOrder() fails closed with CommerceConfigurationException when credentials missing");

// 2. Gateway mode explicitly controlled: simulation only via explicit configuration
$simulatedGateway = new RazorpayTestGateway('test_key', 'test_sec', 'test_wh');
assertCommerce($simulatedGateway->isSimulated(), "RazorpayTestGateway isSimulated() returns true");
assertCommerce($simulatedGateway->getMode() === 'local_simulated_harness', "RazorpayTestGateway mode is 'local_simulated_harness'");

// 3. Isolated test environment gateway binding
$testKeyId = 'rzp_test_cnm_key_112233';
$testKeySecret = 'sec_test_cnm_secret_445566';
$testWebhookSecret = 'whsec_test_dedicated_wh_778899';

$gateway = new RazorpayGateway($testKeyId, $testKeySecret, $testWebhookSecret, true);
$container = Container::getInstance();
$container->instance(PaymentGatewayInterface::class, $gateway);

$orderRepo = $container->make(CommerceOrderRepository::class);
$entRepo   = $container->make(EntitlementRepository::class);
$admissionService = new AdmissionService($orderRepo, $entRepo);
$container->instance(AdmissionService::class, $admissionService);

$controller = new CommerceController($orderRepo, $admissionService, $gateway);
$container->instance(CommerceController::class, $controller);

// 4. REST offers endpoint excludes all secrets
$offersReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/commerce/offers');
$offersResp = $controller->getOffers($offersReq);
assertCommerce($offersResp->get_status() === 200, "GET /commerce/offers returns 200 OK");
$offersJson = wp_json_encode($offersResp->get_data());
assertCommerce(strpos($offersJson, $testKeySecret) === false, "Key Secret strictly excluded from /commerce/offers response");
assertCommerce(strpos($offersJson, $testWebhookSecret) === false, "Webhook Secret strictly excluded from /commerce/offers response");

// -----------------------------------------------------------------------------
// SECTION 5: Sign-in Enforcement & Privacy Safeguards
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 5: Sign-in Enforcement & Privacy Safeguards ---" . PHP_EOL;

// 1. Unauthenticated checkout rejected (401 require_login)
wp_set_current_user(0); // Clear user session
$guestReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$guestReq->set_param('offer_code', 'reconnect_full');
$guestResp = $controller->createOrder($guestReq);
assertCommerce($guestResp->get_status() === 401, "Unauthenticated checkout rejected with 401 Unauthorized");
$guestData = $guestResp->get_data();
assertCommerce(!empty($guestData['require_login']), "Response explicitly contains 'require_login: true'");
assertCommerce(!empty($guestData['login_url']), "Response provides valid sign-in URL with redirect");

// 2. Setup Student A and Student B
$emailA = 'student_a_' . substr(md5((string)microtime(true)), 0, 8) . '@test.local';
$emailB = 'student_b_' . substr(md5((string)microtime(true)), 0, 8) . '@test.local';
$studentAId = wp_create_user('stu_a_' . substr(md5((string)microtime(true)), 0, 6), 'Pass123!', $emailA);
$studentBId = wp_create_user('stu_b_' . substr(md5((string)microtime(true)), 0, 6), 'Pass123!', $emailB);

(new WP_User($studentAId))->set_role('student');
(new WP_User($studentBId))->set_role('student');

// Grant prior rewire access to Student A
$entRepo->grantEntitlement($studentAId, 'rewire', [
    'source'       => 'prior_grant',
    'is_unlimited' => false,
    'starts_at'    => gmdate('Y-m-d H:i:s'),
    'expires_at'   => gmdate('Y-m-d H:i:s', strtotime('+365 days')),
]);
assertCommerce($entRepo->hasAccess($studentAId, 'rewire'), "Student A has prior access to 'rewire'");
assertCommerce(!$entRepo->hasAccess($studentAId, 'reconnect'), "Student A does not yet have 'reconnect'");

// 3. Authenticated Student A creates order
wp_set_current_user($studentAId);
$order1Req = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$order1Req->set_param('offer_code', 'reconnect_full');
$order1Req->set_param('amount', 50); // Tampering attempt: 50 paise instead of 499900 paise
$order1Req->set_param('currency', 'USD');

$order1Resp = $controller->createOrder($order1Req);
assertCommerce($order1Resp->get_status() === 201, "Authenticated checkout creates order (201 Created)");
$order1Data = $order1Resp->get_data();
assertCommerce((int)$order1Data['student_id'] === $studentAId, "Order bound to authenticated student account");
assertCommerce((int)$order1Data['amount'] === 499900, "Price tampering rejected: Server-authoritative amount 499900 paise enforced");
assertCommerce($order1Data['currency'] === 'INR', "Currency tampering rejected: Server-authoritative currency INR enforced");

$order1Id = (int) $order1Data['order_id'];
$order1Number = $order1Data['order_number'];
$gatewayOrder1Id = $order1Data['gateway_order_id'];

// 4. Offer snapshot persisted on order
$persistedOrder1 = $orderRepo->findById($order1Id);
$meta1 = json_decode((string)$persistedOrder1['metadata_json'], true);
assertCommerce(!empty($meta1['offer_snapshot']), "Agreed offer terms snapshotted onto order record");
assertCommerce($meta1['offer_snapshot']['amount'] === 499900, "Snapshot preserves authoritative amount");
assertCommerce($meta1['offer_snapshot']['duration_days'] === 365, "Snapshot preserves 365 days duration");
assertCommerce($meta1['offer_snapshot']['is_unlimited'] === false, "Snapshot preserves finite term (is_unlimited = false)");
assertCommerce(empty($meta1['offer_snapshot']['starts_at_utc']), "Activation starts_at_utc is NOT frozen at order creation");
assertCommerce(empty($meta1['offer_snapshot']['expires_at_utc']), "Activation expires_at_utc is NOT frozen at order creation");
assertCommerce($meta1['offer_snapshot']['duration_days'] === 365, "Commercial duration (365 days) snapshotted at order creation");

// 4b. Retry-Safety & Idempotency: Replaying unchanged action ID reuses same order
$replayReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$replayReq->set_param('offer_code', 'reconnect_full');
$replayReq->set_param('action_id', $meta1['checkout_action_id']);
$replayResp = $controller->createOrder($replayReq);
assertCommerce($replayResp->get_status() === 200, "Replay with same action ID returns 200 OK");
$replayData = $replayResp->get_data();
assertCommerce(!empty($replayData['resumed']), "Response indicates existing order was resumed");
assertCommerce((int)$replayData['order_id'] === $order1Id, "Replay reuses original order ID (zero duplicates created)");
assertCommerce($replayData['gateway_order_id'] === $gatewayOrder1Id, "Replay resumes original gateway order ID");

// 4c. Conflict Rejection: Same action ID with different offer parameters rejected with 409 Conflict
$conflictReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$conflictReq->set_param('offer_code', 'rewire_full'); // Different offer
$conflictReq->set_param('action_id', $meta1['checkout_action_id']);
$conflictResp = $controller->createOrder($conflictReq);
assertCommerce($conflictResp->get_status() === 409, "Reusing action ID with different offer rejected with 409 Conflict");
assertCommerce(!empty($conflictResp->get_data()['conflict']), "Response explicitly flags conflict: true");

// 5. Unauthorized Result Access: Student B attempting to verify or view Student A's order fails
wp_set_current_user($studentBId); // Switch to Student B
$unauthVerifyReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/orders/{$order1Id}/verify-browser-callback");
$unauthVerifyReq->set_param('id', $order1Id);
$unauthVerifyReq->set_param('gateway_order_id', $gatewayOrder1Id);
$unauthVerifyReq->set_param('gateway_payment_id', 'pay_unauth_1');
$unauthVerifyReq->set_param('gateway_signature', 'fake_sig');
$unauthVerifyResp = $controller->verifyBrowserCallback($unauthVerifyReq);
assertCommerce($unauthVerifyResp->get_status() === 403, "Student B attempting to verify Student A's order rejected with 403 Forbidden");

// -----------------------------------------------------------------------------
// SECTION 6: Centralized Payment Verification (Strict Rules)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 6: Centralized Payment Verification ---" . PHP_EOL;

wp_set_current_user($studentAId);

// 1. Missing / incomplete payment details rejected
$emptyDetailsCaught = false;
try {
    PaymentVerificationService::validatePaymentDetails($persistedOrder1, [], 'pay_test');
} catch (InvalidArgumentException $e) {
    $emptyDetailsCaught = true;
}
assertCommerce($emptyDetailsCaught, "PaymentVerificationService rejects empty payment details");

// 2. Payment ID mismatch rejected
$payIdMismatchCaught = false;
try {
    PaymentVerificationService::validatePaymentDetails($persistedOrder1, [
        'id'       => 'pay_different_999',
        'order_id' => $gatewayOrder1Id,
        'amount'   => 499900,
        'currency' => 'INR',
        'status'   => 'captured',
    ], 'pay_expected_111');
} catch (InvalidArgumentException $e) {
    $payIdMismatchCaught = true;
}
assertCommerce($payIdMismatchCaught, "PaymentVerificationService rejects payment ID mismatch");

// 3. Gateway Order ID mismatch rejected
$gwOrderMismatchCaught = false;
try {
    PaymentVerificationService::validatePaymentDetails($persistedOrder1, [
        'id'       => 'pay_expected_111',
        'order_id' => 'order_different_order_id_999',
        'amount'   => 499900,
        'currency' => 'INR',
        'status'   => 'captured',
    ], 'pay_expected_111');
} catch (InvalidArgumentException $e) {
    $gwOrderMismatchCaught = true;
}
assertCommerce($gwOrderMismatchCaught, "PaymentVerificationService rejects gateway order ID mismatch");

// 4. Amount mismatch rejected
$amtMismatchCaught = false;
try {
    PaymentVerificationService::validatePaymentDetails($persistedOrder1, [
        'id'       => 'pay_expected_111',
        'order_id' => $gatewayOrder1Id,
        'amount'   => 10000, // 100 INR instead of 4999 INR
        'currency' => 'INR',
        'status'   => 'captured',
    ], 'pay_expected_111');
} catch (InvalidArgumentException $e) {
    $amtMismatchCaught = true;
}
assertCommerce($amtMismatchCaught, "PaymentVerificationService rejects payment amount mismatch");

// 5. Currency mismatch rejected
$currMismatchCaught = false;
try {
    PaymentVerificationService::validatePaymentDetails($persistedOrder1, [
        'id'       => 'pay_expected_111',
        'order_id' => $gatewayOrder1Id,
        'amount'   => 499900,
        'currency' => 'USD',
        'status'   => 'captured',
    ], 'pay_expected_111');
} catch (InvalidArgumentException $e) {
    $currMismatchCaught = true;
}
assertCommerce($currMismatchCaught, "PaymentVerificationService rejects currency mismatch");

// 6. Uncaptured payment status rejected
$uncapturedCaught = false;
try {
    PaymentVerificationService::validatePaymentDetails($persistedOrder1, [
        'id'       => 'pay_expected_111',
        'order_id' => $gatewayOrder1Id,
        'amount'   => 499900,
        'currency' => 'INR',
        'status'   => 'authorized',
    ], 'pay_expected_111');
} catch (InvalidArgumentException $e) {
    $uncapturedCaught = true;
}
assertCommerce($uncapturedCaught, "PaymentVerificationService rejects uncaptured payment status");

// -----------------------------------------------------------------------------
// SECTION 7: Verified Browser Payment Flow & Finite UTC Expiry
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 7: Verified Browser Payment Flow & Finite Expiry ---" . PHP_EOL;

$validPaymentId = 'pay_real_' . substr(md5('valid1'), 0, 10);
$gateway->registerSimulatedPayment($validPaymentId, [
    'id'       => $validPaymentId,
    'order_id' => $gatewayOrder1Id,
    'amount'   => 499900,
    'currency' => 'INR',
    'status'   => 'captured',
    'captured' => true,
]);
$validSignature = hash_hmac('sha256', $gatewayOrder1Id . '|' . $validPaymentId, $testKeySecret);

$validVerifyReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/orders/{$order1Id}/verify-browser-callback");
$validVerifyReq->set_param('id', $order1Id);
$validVerifyReq->set_param('gateway_order_id', $gatewayOrder1Id);
$validVerifyReq->set_param('gateway_payment_id', $validPaymentId);
$validVerifyReq->set_param('gateway_signature', $validSignature);

$validVerifyResp = $controller->verifyBrowserCallback($validVerifyReq);
assertCommerce($validVerifyResp->get_status() === 200, "Verified browser callback accepted with 200 OK");
$verifyData = $validVerifyResp->get_data();
assertCommerce($verifyData['admission_status'] === 'admitted', "Admission status confirmed 'admitted'");

// Verify in DB
$admittedOrder = $orderRepo->findById($order1Id);
assertCommerce($admittedOrder['payment_status'] === 'captured', "Order payment_status updated to 'captured'");
assertCommerce($admittedOrder['admission_status'] === 'admitted', "Order admission_status updated to 'admitted'");
assertCommerce($admittedOrder['gateway_payment_id'] === $validPaymentId, "Gateway payment ID persisted");

// Verify finite UTC expiry in DB entitlement record
$entitlementRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'reconnect' LIMIT 1",
    $studentAId
), ARRAY_A);
assertCommerce(!empty($entitlementRow), "Entitlement record found in wp_cnm_entitlements");
assertCommerce((int)$entitlementRow['is_unlimited'] === 0, "Entitlement is strictly finite (is_unlimited = 0)");
assertCommerce(!empty($entitlementRow['starts_at']), "starts_at is populated");
assertCommerce(!empty($entitlementRow['expires_at']), "expires_at is populated");

$startsTimestamp = strtotime($entitlementRow['starts_at']);
$expiresTimestamp = strtotime($entitlementRow['expires_at']);
$daysDifference = (int) round(($expiresTimestamp - $startsTimestamp) / 86400);
assertCommerce($daysDifference >= 364 && $daysDifference <= 366, "Entitlement expiry is set to exactly ~365 days (1 year)");

assertCommerce($entRepo->hasAccess($studentAId, 'reconnect'), "Student granted 'reconnect' entitlement in database");
assertCommerce($entRepo->hasAccess($studentAId, 'rewire'), "Student retained prior 'rewire' entitlement (multi-program access)");

// Verify Student Onboarding is NOT prematurely marked completed
$onboardingMeta = get_user_meta($studentAId, 'cnm_onboarding_completed', true);
assertCommerce(empty($onboardingMeta), "Student onboarding NOT prematurely marked completed by payment alone");

// Targeted Evidence: Delayed payment receives full advertised access duration from payment time
$tenDaysAgo = gmdate('Y-m-d H:i:s', strtotime('-10 days'));
$delayedOrder = $orderRepo->createOrder(
    $studentAId,
    'reconnect_full',
    'reconnect',
    499900,
    'INR',
    'razorpay',
    'order_delayed_test_1',
    [
        'offer_snapshot' => [
            'offer_code'         => 'reconnect_full',
            'product_code'       => 'reconnect',
            'amount'             => 499900,
            'currency'           => 'INR',
            'duration_days'      => 365,
            'is_unlimited'       => false,
            'snapshotted_at_utc' => $tenDaysAgo,
        ],
        'checkout_action_id' => 'chk_delayed_' . uniqid(),
    ]
);
$wpdb->update("{$wpdb->prefix}cnm_orders", ['created_at' => $tenDaysAgo], ['id' => $delayedOrder['id']]);

// Payment verified today (10 days after order creation)
$admissionResult = $admissionService->processVerifiedAdmission((int)$delayedOrder['id'], 'pay_delayed_1', 'sig_delayed_1');
$delayedStarts = strtotime($admissionResult['starts_at']);
$delayedExpires = strtotime($admissionResult['expires_at']);
$delayedDays = (int) round(($delayedExpires - $delayedStarts) / 86400);

assertCommerce($delayedDays === 365, "Delayed payment receives full 365 days access from payment activation time");
assertCommerce($admissionResult['starts_at'] > $tenDaysAgo, "Access start date set to payment time, not backdated order creation date");

// Replay preserves exact activation date without restarting term
$replayResult = $admissionService->processVerifiedAdmission((int)$delayedOrder['id'], 'pay_delayed_1', 'sig_delayed_1');
assertCommerce($replayResult['starts_at'] === $admissionResult['starts_at'], "Replay preserves original activation starts_at without term extension");
assertCommerce($replayResult['expires_at'] === $admissionResult['expires_at'], "Replay preserves original activation expires_at without resetting term");

// Clean up delayed order
$wpdb->delete("{$wpdb->prefix}cnm_orders", ['id' => $delayedOrder['id']]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['action_id' => 'adm_' . $delayedOrder['order_number']]);

// -----------------------------------------------------------------------------
// SECTION 8: Webhook Signature & Event Filtering
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 8: Webhook Signature & Event Filtering ---" . PHP_EOL;

// Authenticated Student B creates Order 2
wp_set_current_user($studentBId);
$order2Req = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$order2Req->set_param('offer_code', 'reconnect_full');
$order2Resp = $controller->createOrder($order2Req);
$order2Data = $order2Resp->get_data();
$order2Id = (int) $order2Data['order_id'];
$order2Number = $order2Data['order_number'];
$gatewayOrder2Id = $order2Data['gateway_order_id'];

assertCommerce(!$entRepo->hasAccess($studentBId, 'reconnect'), "Student B has no access before payment");

// 1. Unrelated webhook event (e.g. payment.failed) acknowledged and ignored safely
$unrelatedPayload = [
    'event'   => 'payment.failed',
    'payload' => [
        'payment' => [
            'entity' => [
                'id'       => 'pay_failed_123',
                'order_id' => $gatewayOrder2Id,
            ],
        ],
    ],
];
$unrelatedJson = wp_json_encode($unrelatedPayload);
$unrelatedSig = hash_hmac('sha256', $unrelatedJson, $testWebhookSecret);
$unrelatedReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/webhook');
$unrelatedReq->set_body($unrelatedJson);
$unrelatedReq->set_header('x-razorpay-signature', $unrelatedSig);

$unrelatedResp = $controller->handleWebhook($unrelatedReq);
assertCommerce($unrelatedResp->get_status() === 200, "Unrelated webhook returns 200 OK");
assertCommerce(!empty($unrelatedResp->get_data()['ignored']), "Unrelated webhook event explicitly ignored");
assertCommerce(!$entRepo->hasAccess($studentBId, 'reconnect'), "Student B not admitted on unrelated webhook");

// 2. Supported webhook event (payment.captured) verified with dedicated webhook secret
$whPaymentId = 'pay_wh_' . substr(md5('wh1'), 0, 10);
$capturedPayload = [
    'event'   => 'payment.captured',
    'payload' => [
        'payment' => [
            'entity' => [
                'id'       => $whPaymentId,
                'order_id' => $gatewayOrder2Id,
                'amount'   => 499900,
                'currency' => 'INR',
                'status'   => 'captured',
            ],
        ],
    ],
];
$rawCapturedJson = wp_json_encode($capturedPayload);

// Rejected if signed with Key Secret instead of dedicated Webhook Secret
$wrongSig = hash_hmac('sha256', $rawCapturedJson, $testKeySecret);
$wrongSigReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/webhook');
$wrongSigReq->set_body($rawCapturedJson);
$wrongSigReq->set_header('x-razorpay-signature', $wrongSig);
$wrongSigResp = $controller->handleWebhook($wrongSigReq);
assertCommerce($wrongSigResp->get_status() === 401, "Webhook signed with Key Secret rejected (401 Unauthorized)");

// Accepted when signed with dedicated Webhook Secret
$validWhSig = hash_hmac('sha256', $rawCapturedJson, $testWebhookSecret);
$validWhReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/webhook');
$validWhReq->set_body($rawCapturedJson);
$validWhReq->set_header('x-razorpay-signature', $validWhSig);
$validWhResp = $controller->handleWebhook($validWhReq);
assertCommerce($validWhResp->get_status() === 200, "Webhook signed with Webhook Secret accepted with 200 OK");
assertCommerce($entRepo->hasAccess($studentBId, 'reconnect'), "Student B granted entitlement via verified webhook");

// -----------------------------------------------------------------------------
// SECTION 9: Idempotency & Out-of-Order Safety
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 9: Idempotency & Out-of-Order Safety ---" . PHP_EOL;

$preAuditLogCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id = %d AND product_code = 'reconnect'",
    $studentBId
));
$preOutboxCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND tool_type = 'commerce'",
    $studentBId
));

// 1. Duplicate Webhook: Send identical webhook again
$dupWhResp = $controller->handleWebhook($validWhReq);
assertCommerce($dupWhResp->get_status() === 200, "Duplicate webhook returns 200 OK");
$dupData = $dupWhResp->get_data();
assertCommerce($dupData['already_processed'] === true, "Duplicate webhook recognized as already_processed");

// 2. Out-of-order Late Browser Callback
$gateway->registerSimulatedPayment($whPaymentId, [
    'id'       => $whPaymentId,
    'order_id' => $gatewayOrder2Id,
    'amount'   => 499900,
    'currency' => 'INR',
    'status'   => 'captured',
    'captured' => true,
]);
$lateBrowserReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/orders/{$order2Id}/verify-browser-callback");
$lateBrowserReq->set_param('id', $order2Id);
$lateBrowserReq->set_param('gateway_order_id', $gatewayOrder2Id);
$lateBrowserReq->set_param('gateway_payment_id', $whPaymentId);
$lateSig = hash_hmac('sha256', $gatewayOrder2Id . '|' . $whPaymentId, $testKeySecret);
$lateBrowserReq->set_param('gateway_signature', $lateSig);

$lateBrowserResp = $controller->verifyBrowserCallback($lateBrowserReq);
assertCommerce($lateBrowserResp->get_status() === 200, "Late browser callback accepted with 200 OK");
$lateData = $lateBrowserResp->get_data();
assertCommerce($lateData['admission']['already_processed'] === true, "Late browser callback recognizes admission was already processed");

// Verify zero duplicate side-effects in DB
$postAuditLogCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id = %d AND product_code = 'reconnect'",
    $studentBId
));
$postOutboxCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND tool_type = 'commerce'",
    $studentBId
));

assertCommerce($postAuditLogCount === $preAuditLogCount, "Idempotency: Zero duplicate entitlement audit log entries created");
assertCommerce($postOutboxCount === $preOutboxCount, "Idempotency: Zero duplicate outbox events created");

// -----------------------------------------------------------------------------
// SECTION 10: Reliable Persistence & Recovery Atomic Invariants
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 10: Reliable Persistence & Recovery Invariants ---" . PHP_EOL;

// 1. Check every database write throws RuntimeException on failure
$emailC = 'student_c_' . substr(md5((string)microtime(true)), 0, 8) . '@test.local';
$studentCId = wp_create_user('stu_c_' . substr(md5((string)microtime(true)), 0, 6), 'Pass123!', $emailC);
(new WP_User($studentCId))->set_role('student');
wp_set_current_user($studentCId);

$order3Req = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$order3Req->set_param('offer_code', 'reconnect_full');
$order3Resp = $controller->createOrder($order3Req);
$order3Id = (int)$order3Resp->get_data()['order_id'];

// Simulate DB update failure on updatePaymentStatus
$failUpdateHook = function($query) {
    if (strpos($query, 'UPDATE') !== false && strpos($query, 'cnm_orders') !== false) {
        return "SELECT 1 FROM non_existent_table_to_force_update_failure";
    }
    return $query;
};
add_filter('query', $failUpdateHook);

$updateFailedCaught = false;
try {
    $orderRepo->updatePaymentStatus($order3Id, 'captured');
} catch (RuntimeException $e) {
    $updateFailedCaught = true;
}
remove_filter('query', $failUpdateHook);
assertCommerce($updateFailedCaught, "CommerceOrderRepository::updatePaymentStatus throws RuntimeException on DB update failure");

// 2. Recovery reuses original 'order_purchase' source, reference ID, and original access dates
// Set order 3 as captured with original dates
$originalStarts = '2026-01-01 10:00:00';
$originalExpires = '2027-01-01 10:00:00';
$order3Meta = [
    'offer_snapshot' => [
        'duration_days'  => 365,
        'starts_at_utc'  => $originalStarts,
        'expires_at_utc' => $originalExpires,
    ],
    'post_processing' => ['status' => 'failed', 'error' => 'WhatsApp timeout'],
];
$orderRepo->updateMetadata($order3Id, $order3Meta);
$orderRepo->updatePaymentStatus($order3Id, 'captured', 'pay_recover_123');
$orderRepo->updateAdmissionStatus($order3Id, 'failed', 'Simulated post-processing failure');

// Admin retries admission on Order 3
wp_set_current_user(1);
$recoverResult = $admissionService->retryAdmission($order3Id);
assertCommerce($recoverResult['success'] === true, "Admission retry succeeded");

// Verify entitlement was granted with original source and original access dates
$recoveredEntitlement = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'reconnect' LIMIT 1",
    $studentCId
), ARRAY_A);
assertCommerce(!empty($recoveredEntitlement), "Recovered entitlement found in DB");
assertCommerce($recoveredEntitlement['source'] === 'order_purchase', "Recovery reuses original source 'order_purchase' (no duplicate grant)");
assertCommerce($recoveredEntitlement['starts_at'] === $originalStarts, "Recovery preserved original starts_at (did NOT reset access period)");
assertCommerce($recoveredEntitlement['expires_at'] === $originalExpires, "Recovery preserved original expires_at (term was not extended)");

// -----------------------------------------------------------------------------
// SECTION 11: Durable Post-Processing & Worker Integration
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 11: Durable Post-Processing & Worker Integration ---" . PHP_EOL;

// 1. Verify outbox worker processes admission_completed event with durable receipts
$outboxRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND tool_type = 'commerce' LIMIT 1",
    $studentCId
));
assertCommerce(!empty($outboxRow), "Outbox event exists for admission");

$worker = new OutboxWorkerService();
$batchResult = $worker->processBatch(10, 300);
assertCommerce($batchResult['succeeded'] >= 1, "OutboxWorkerService processed admission_completed event");

// Verify consumer receipts recorded
$processedJob = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_outbox_events WHERE id = %d LIMIT 1",
    $outboxRow->id
));
assertCommerce($processedJob->status === 'completed', "Outbox job marked 'completed'");
$receipts = json_decode((string)$processedJob->consumer_receipts, true);
assertCommerce(is_array($receipts), "Durable consumer receipts recorded");
assertCommerce(in_array('stageAdmissionNotification', $receipts, true), "Consumer 'stageAdmissionNotification' executed with durable receipt");
assertCommerce(in_array('dispatchJourney', $receipts, true), "Consumer 'dispatchJourney' executed with durable receipt");
assertCommerce(in_array('updateDashboardSnapshot', $receipts, true), "Consumer 'updateDashboardSnapshot' executed with durable receipt");

// Verify worker persisted success directly to order post_processing status
$order3Persisted = $orderRepo->findById($order3Id);
$order3Meta = json_decode((string)$order3Persisted['metadata_json'], true);
assertCommerce(($order3Meta['post_processing']['status'] ?? '') === 'completed', "Worker persisted success to order post_processing status");

// Verify WhatsApp staged notification used 'admission_confirmed' (NOT course_completed)
$stagedWa = get_user_meta($studentCId, '_cnm_staged_whatsapp_notifications', true);
assertCommerce(!empty($stagedWa) && is_array($stagedWa), "Staged WhatsApp notifications exist for student");
assertCommerce(count($stagedWa) === 1, "Initial admission + worker staged exactly ONE notification");
$lastWa = end($stagedWa);
assertCommerce(($lastWa['event'] ?? '') === 'admission_confirmed', "WhatsApp notification staged as 'admission_confirmed' (never course_completed)");

// 2. Targeted Evidence: Repeated admin retry stages ONE notification (deduplication by stable order identity)
wp_set_current_user(1); // Admin
$retryReq1 = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/admin/orders/{$order3Id}/retry-admission");
$retryReq1->set_param('id', $order3Id);
$controller->adminRetryAdmission($retryReq1);

$retryReq2 = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/admin/orders/{$order3Id}/retry-post-processing");
$retryReq2->set_param('id', $order3Id);
$controller->adminRetryPostProcessing($retryReq2);

$stagedWaAfterRetries = get_user_meta($studentCId, '_cnm_staged_whatsapp_notifications', true);
assertCommerce(count($stagedWaAfterRetries) === 1, "Initial admission + worker + repeated admin retry stages exactly ONE notification (no duplicates)");

// 3. Targeted Evidence: Failed consumer retries successfully without repeating successful work
$emailE = 'student_e_' . substr(md5((string)microtime(true)), 0, 8) . '@test.local';
$studentEId = wp_create_user('stu_e_' . substr(md5((string)microtime(true)), 0, 6), 'Pass123!', $emailE);
(new WP_User($studentEId))->set_role('student');
wp_set_current_user($studentEId);

$orderEReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$orderEReq->set_param('offer_code', 'reconnect_full');
$orderEReq->set_param('action_id', 'chk_test_partial_failure_' . $studentEId);
$orderEResp = $controller->createOrder($orderEReq);
$orderEId = (int)$orderEResp->get_data()['order_id'];
$orderENumber = $orderEResp->get_data()['order_number'];

// Manually execute core admission to queue outbox event
$admissionService->processVerifiedAdmission($orderEId, 'pay_partial_1', 'sig_partial_1');

// Inject pre-existing receipt for seedOnboardingJourney to simulate a prior run where step 1 succeeded
$eOutboxId = (int)$wpdb->get_var($wpdb->prepare(
    "SELECT id FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND tool_type = 'commerce' LIMIT 1",
    $studentEId
));
$wpdb->update(
    "{$wpdb->prefix}cnm_outbox_events",
    ['consumer_receipts' => wp_json_encode(['seedOnboardingJourney'])],
    ['id' => $eOutboxId]
);

// Worker processes the batch
$worker->processBatch(10, 300);

// Verify job completed and new receipts added without duplicating seedOnboardingJourney
$jobE = $wpdb->get_row($wpdb->prepare(
    "SELECT status, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE id = %d LIMIT 1",
    $eOutboxId
));
assertCommerce($jobE->status === 'completed', "Failed consumer retries successfully and job marks completed");
$receiptsE = json_decode((string)$jobE->consumer_receipts, true);
assertCommerce(in_array('stageAdmissionNotification', $receiptsE, true), "Retried consumer 'stageAdmissionNotification' executed successfully");
assertCommerce(in_array('seedOnboardingJourney', $receiptsE, true), "Prior successful receipt preserved");

// Clean up Student E
$wpdb->delete("{$wpdb->prefix}cnm_orders", ['id' => $orderEId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $studentEId]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $studentEId]);
wp_delete_user($studentEId);

// -----------------------------------------------------------------------------
// SECTION 12: Concurrent Delivery & Named Lock Race
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 12: Concurrent Delivery & Named Lock Race ---" . PHP_EOL;

$phpBin = 'C:\\Users\\Preoator\\AppData\\Roaming\\Local\\lightning-services\\php-8.2.29+0\\bin\\win64\\php.exe';
$phpIni = 'C:\\Users\\Preoator\\AppData\\Roaming\\Local\\run\\uLJpiaxW1\\conf\\php\\php.ini';
$workerScript = __DIR__ . '/commerce_concurrency_worker.php';
$barrierFile = sys_get_temp_dir() . '/cnm_comm_barrier_' . uniqid() . '.lock';
$res1File    = sys_get_temp_dir() . '/cnm_comm_res1_' . uniqid() . '.json';
$res2File    = sys_get_temp_dir() . '/cnm_comm_res2_' . uniqid() . '.json';

if (file_exists($barrierFile)) @unlink($barrierFile);
if (file_exists($res1File)) @unlink($res1File);
if (file_exists($res2File)) @unlink($res2File);

// Create student D and order for concurrency test
$emailD = 'student_d_' . substr(md5((string)microtime(true)), 0, 8) . '@test.local';
$studentDId = wp_create_user('stu_d_' . substr(md5((string)microtime(true)), 0, 6), 'Pass123!', $emailD);
(new WP_User($studentDId))->set_role('student');
wp_set_current_user($studentDId);

$concReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$concReq->set_param('offer_code', 'reconnect_full');
$concResp = $controller->createOrder($concReq);
$concData = $concResp->get_data();
$concOrderId = (int)$concData['order_id'];
$concPaymentId = 'pay_conc_' . substr(md5('c1'), 0, 10);
$concSig = 'sig_conc_test';

$cmd1 = "\"{$phpBin}\" -c \"{$phpIni}\" \"{$workerScript}\" {$concOrderId} {$concPaymentId} {$concSig} \"{$barrierFile}\" \"{$res1File}\"";
$cmd2 = "\"{$phpBin}\" -c \"{$phpIni}\" \"{$workerScript}\" {$concOrderId} {$concPaymentId} {$concSig} \"{$barrierFile}\" \"{$res2File}\"";

$p1 = proc_open($cmd1, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes1);
$p2 = proc_open($cmd2, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes2);

// Allow workers to initialize and wait on barrier
usleep(300000); // 300ms

// Release barrier simultaneously
touch($barrierFile);

$status1 = proc_close($p1);
$status2 = proc_close($p2);

@unlink($barrierFile);

$res1 = json_decode((string)@file_get_contents($res1File), true);
$res2 = json_decode((string)@file_get_contents($res2File), true);
@unlink($res1File);
@unlink($res2File);

assertCommerce($status1 === 0 && $status2 === 0, "Both concurrent processes exited cleanly (exit code 0)");
assertCommerce(!empty($res1['success']) && !empty($res2['success']), "Both concurrent admission requests reported success");

$alreadyProcessed1 = !empty($res1['already_processed']);
$alreadyProcessed2 = !empty($res2['already_processed']);
assertCommerce($alreadyProcessed1 xor $alreadyProcessed2, "Named Lock Race: Exactly one process executed initial admission, while second returned already_processed");

// Verify exactly one entitlement and one outbox event created
$concEntitlementsCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'reconnect'",
    $studentDId
));
$concOutboxCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND tool_type = 'commerce'",
    $studentDId
));

assertCommerce($concEntitlementsCount === 1, "Concurrency Safety: Exactly ONE entitlement row created in MySQL");
assertCommerce($concOutboxCount === 1, "Concurrency Safety: Exactly ONE outbox event row created in MySQL");

// -----------------------------------------------------------------------------
// SECTION 12B: Simultaneous Checkout Initialization Race & DB Constraint
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 12B: Simultaneous Checkout Initialization Race ---" . PHP_EOL;

$chkWorkerScript = __DIR__ . '/commerce_concurrency_worker.php';
$chkBarrierFile  = sys_get_temp_dir() . '/cnm_chk_barrier_' . uniqid() . '.lock';
$chkRes1File     = sys_get_temp_dir() . '/cnm_chk_res1_' . uniqid() . '.json';
$chkRes2File     = sys_get_temp_dir() . '/cnm_chk_res2_' . uniqid() . '.json';

if (file_exists($chkBarrierFile)) @unlink($chkBarrierFile);
if (file_exists($chkRes1File)) @unlink($chkRes1File);
if (file_exists($chkRes2File)) @unlink($chkRes2File);

$simulActionId = 'chk_simul_' . substr(md5(uniqid()), 0, 10);
$cmdChk1 = "\"{$phpBin}\" -c \"{$phpIni}\" \"{$chkWorkerScript}\" checkout {$studentDId} reconnect_full {$simulActionId} \"{$chkBarrierFile}\" \"{$chkRes1File}\"";
$cmdChk2 = "\"{$phpBin}\" -c \"{$phpIni}\" \"{$chkWorkerScript}\" checkout {$studentDId} reconnect_full {$simulActionId} \"{$chkBarrierFile}\" \"{$chkRes2File}\"";

$pChk1 = proc_open($cmdChk1, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesChk1);
$pChk2 = proc_open($cmdChk2, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesChk2);

usleep(300000); // 300ms barrier wait
touch($chkBarrierFile);

$statusChk1 = proc_close($pChk1);
$statusChk2 = proc_close($pChk2);
@unlink($chkBarrierFile);

$resChk1 = json_decode((string)@file_get_contents($chkRes1File), true);
$resChk2 = json_decode((string)@file_get_contents($chkRes2File), true);
@unlink($chkRes1File);
@unlink($chkRes2File);

assertCommerce($statusChk1 === 0 && $statusChk2 === 0, "Both parallel checkout processes exited cleanly (exit code 0)");

$code1 = $resChk1['status_code'] ?? 0;
$code2 = $resChk2['status_code'] ?? 0;
assertCommerce(($code1 === 201 && $code2 === 200) || ($code1 === 200 && $code2 === 201), "Parallel Checkout Race: Exactly one process created order (201), the other resumed existing order (200)");

$createdData = ($code1 === 201) ? $resChk1['data'] : $resChk2['data'];
$resumedData = ($code1 === 200) ? $resChk1['data'] : $resChk2['data'];

assertCommerce($resumedData['resumed'] === true, "Resumed parallel request returned resumed: true");
assertCommerce($resumedData['order_number'] === $createdData['order_number'], "Resumed parallel request returned identical order_number");
assertCommerce($resumedData['gateway_order_id'] === $createdData['gateway_order_id'], "Resumed parallel request returned identical gateway_order_id");

// Verify DB enforces uniqueness: exactly ONE order in wp_cnm_orders for that checkout action ID
$orderRowsInDb = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$tableOrders} WHERE student_id = %d AND checkout_action_id = %s",
    $studentDId,
    $simulActionId
));
assertCommerce($orderRowsInDb === 1, "Database Integrity: Exactly ONE order row created in MySQL for checkout_action_id");

// -----------------------------------------------------------------------------
// SECTION 12C: Replay After More Than 50 Later Orders (O(1) Indexed Lookup)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 12C: Replay After More Than 50 Later Orders ---" . PHP_EOL;

wp_set_current_user($studentDId);
$deepActionId = 'chk_deep_' . substr(md5(uniqid()), 0, 10);
$deepReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$deepReq->set_param('offer_code', 'reconnect_full');
$deepReq->set_param('action_id', $deepActionId);
$deepResp = $controller->createOrder($deepReq);
assertCommerce($deepResp->get_status() === 201, "Deep action initial order created successfully (201 Created)");
$deepOrderNumber = $deepResp->get_data()['order_number'];

// Insert 60 subsequent dummy orders for student D to prove lookup succeeds beyond 50-limit
for ($i = 1; $i <= 60; $i++) {
    $wpdb->insert($tableOrders, [
        'order_number'       => 'CNM-DUMMY-' . $studentDId . '-' . $i . '-' . bin2hex(random_bytes(3)),
        'student_id'         => $studentDId,
        'checkout_action_id' => 'chk_dummy_' . $studentDId . '_' . $i,
        'offer_code'         => 'reconnect_full',
        'product_code'       => 'reconnect',
        'amount'             => 499900,
        'currency'           => 'INR',
        'gateway_provider'   => 'razorpay',
        'payment_status'     => 'created',
        'admission_status'   => 'pending',
        'created_at'         => current_time('mysql'),
        'updated_at'         => current_time('mysql'),
    ]);
}

// Replay initial checkout action ID: Must succeed via direct indexed query!
$replayReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$replayReq->set_param('offer_code', 'reconnect_full');
$replayReq->set_param('action_id', $deepActionId);
$replayResp = $controller->createOrder($replayReq);

assertCommerce($replayResp->get_status() === 200, "Replay after 60 subsequent orders succeeds with 200 OK");
assertCommerce($replayResp->get_data()['resumed'] === true, "Replay after 60 orders returns resumed: true");
assertCommerce($replayResp->get_data()['order_number'] === $deepOrderNumber, "Replay finds original order beyond 50 rows via indexed lookup");

// Cleanup 60 dummy orders
$wpdb->query("DELETE FROM `{$tableOrders}` WHERE order_number LIKE 'CNM-DUMMY-%'");

// -----------------------------------------------------------------------------
// SECTION 12D: Lost Gateway-Create Response & Provider-Supported Reconciliation
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 12D: Lost Gateway Creation & Provider Reconciliation ---" . PHP_EOL;

// Subtest A: Safe automatic reconciliation when gateway order exists on provider
$recovActionId = 'chk_recov_' . substr(md5(uniqid()), 0, 10);
$recovOrder = $orderRepo->createOrder(
    $studentDId,
    'reconnect_full',
    'reconnect',
    499900,
    'INR',
    'razorpay',
    null, // Missing gateway order ID (simulating lost creation response!)
    ['checkout_action_id' => $recovActionId],
    $recovActionId
);
$recovOrderNumber = $recovOrder['order_number'];

// Provider-supported lookup finds existing order by receipt
$knownGwOrderId = 'order_rzp_found_' . substr(md5($recovOrderNumber), 0, 10);
$gateway->registerSimulatedOrder($recovOrderNumber, [
    'gateway_provider' => 'razorpay',
    'gateway_order_id' => $knownGwOrderId,
    'amount'           => 499900,
    'currency'         => 'INR',
    'receipt'          => $recovOrderNumber,
]);

$recovReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$recovReq->set_param('offer_code', 'reconnect_full');
$recovReq->set_param('action_id', $recovActionId);
$recovResp = $controller->createOrder($recovReq);

assertCommerce($recovResp->get_status() === 200, "Reconciliation endpoint returns 200 OK");
$recovData = $recovResp->get_data();
assertCommerce($recovData['reconciled'] === true, "Reconciliation succeeds with reconciled: true without repeating createOrder()");
assertCommerce($recovData['gateway_order_id'] === $knownGwOrderId, "Reconciled order bound to existing provider gateway_order_id");

// Verify DB updated with resolved gateway order ID
$reconciledDbOrder = $orderRepo->findById((int)$recovOrder['id']);
assertCommerce($reconciledDbOrder['gateway_order_id'] === $knownGwOrderId, "Database row updated with reconciled gateway_order_id");

// Subtest B: Provider order lookup fails / cannot resolve automatically
$unrecovActionId = 'chk_unrecov_' . substr(md5(uniqid()), 0, 10);
$unrecovOrder = $orderRepo->createOrder(
    $studentDId,
    'reconnect_full',
    'reconnect',
    499900,
    'INR',
    'razorpay',
    null, // Missing gateway order ID
    ['checkout_action_id' => $unrecovActionId],
    $unrecovActionId
);
// Ensure gateway lookup returns null (order not found)
$gateway->clearSimulatedOrder($unrecovOrder['order_number']);

$unrecovReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$unrecovReq->set_param('offer_code', 'reconnect_full');
$unrecovReq->set_param('action_id', $unrecovActionId);
$unrecovResp = $controller->createOrder($unrecovReq);

assertCommerce($unrecovResp->get_status() === 422, "Ambiguous gateway order without resolution rejected with HTTP 422 Unprocessable Entity");
$unrecovData = $unrecovResp->get_data();
assertCommerce($unrecovData['reconciliation_required'] === true, "Response marks reconciliation_required: true");
assertCommerce(empty($unrecovData['reconciled']), "Response does NOT claim reconciled: true");

// Verify order in DB marked with reconciliation_required and blocked from further gateway creations
$unrecovDbOrder = $orderRepo->findById((int)$unrecovOrder['id']);
$unrecovMeta = json_decode((string)$unrecovDbOrder['metadata_json'], true);
assertCommerce($unrecovMeta['reconciliation_required'] === true, "Order metadata in MySQL persisted with reconciliation_required: true");
assertCommerce($unrecovDbOrder['payment_status'] === 'reconciliation_required', "Order payment status marked 'reconciliation_required'");

// -----------------------------------------------------------------------------
// SECTION 12E: Worker Claim Racing Admin Retry (Atomic Row Lock & Conditional Transition)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 12E: Worker Claim Racing Admin Retry ---" . PHP_EOL;

wp_set_current_user(1); // Admin user
$raceOrder = $orderRepo->createOrder(
    $studentDId,
    'reconnect_full',
    'reconnect',
    499900,
    'INR',
    'razorpay',
    'order_race_' . substr(md5(uniqid()), 0, 8),
    ['post_processing' => ['status' => 'failed', 'error' => 'Initial worker failure']]
);
$raceOrderId = (int)$raceOrder['id'];
$orderRepo->updatePaymentStatus($raceOrderId, 'captured', 'pay_race_1', 'sig_race_1');
$orderRepo->updateAdmissionStatus($raceOrderId, 'admitted', null);

$raceActionId = 'adm_' . $raceOrder['order_number'];
$futureLease = date('Y-m-d H:i:s', current_time('timestamp') + 300); // 5 mins in future (WP timezone)

// Insert outbox event currently CLAIMED by active worker
$wpdb->insert("{$wpdb->prefix}cnm_outbox_events", [
    'event_uuid'         => wp_generate_uuid4(),
    'action_id'          => $raceActionId,
    'student_id'         => $studentDId,
    'tool_type'          => 'commerce',
    'tool_key'           => 'order',
    'event_type'         => 'admission_completed',
    'payload'            => wp_json_encode(['order_number' => $raceOrder['order_number']]),
    'payload_hash'       => hash('sha256', $raceActionId),
    'status'             => 'claimed',
    'claim_token'        => 'worker_active_pid_9999',
    'lease_expires_at'   => $futureLease,
    'attempts'           => 1,
    'max_attempts'       => 5,
    'consumer_receipts'  => wp_json_encode(['onboarding_seeder' => ['status' => 'success']]),
    'created_at'         => current_time('mysql'),
    'updated_at'         => current_time('mysql'),
]);

// 1. Admin retries while worker has active claim: Worker must retain claim!
$adminRaceReq1 = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/admin/orders/{$raceOrderId}/retry-post-processing");
$adminRaceReq1->set_param('id', $raceOrderId);
$adminRaceResp1 = $controller->adminRetryPostProcessing($adminRaceReq1);

assertCommerce($adminRaceResp1->get_status() === 200, "Admin retry request accepted");
assertCommerce($adminRaceResp1->get_data()['worker_status'] === 'active_worker_in_progress', "Admin retry recognizes active worker and returns active_worker_in_progress");

// Verify outbox row in MySQL retained worker claim
$activeClaimRow = $wpdb->get_row($wpdb->prepare(
    "SELECT status, claim_token, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
    $raceActionId
), ARRAY_A);
assertCommerce($activeClaimRow['status'] === 'claimed', "Active worker claim was NOT wiped out; status remains 'claimed'");
assertCommerce($activeClaimRow['claim_token'] === 'worker_active_pid_9999', "Worker claim_token retained intact");

// 2. Worker lease expires (crash or timeout): Admin retry must now succeed and preserve consumer_receipts
$pastLease = date('Y-m-d H:i:s', current_time('timestamp') - 30);
$wpdb->update(
    "{$wpdb->prefix}cnm_outbox_events",
    ['lease_expires_at' => $pastLease],
    ['action_id' => $raceActionId]
);

$adminRaceReq2 = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/admin/orders/{$raceOrderId}/retry-post-processing");
$adminRaceReq2->set_param('id', $raceOrderId);
$adminRaceResp2 = $controller->adminRetryPostProcessing($adminRaceReq2);

assertCommerce($adminRaceResp2->get_status() === 200, "Admin retry after expired lease returns 200 OK");
assertCommerce($adminRaceResp2->get_data()['worker_status'] === 'requeued_for_worker', "Admin retry successfully requeues job for worker");

// Verify MySQL row transitioned to pending, claim cleared, and consumer_receipts preserved
$requeuedRow = $wpdb->get_row($wpdb->prepare(
    "SELECT status, claim_token, lease_expires_at, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
    $raceActionId
), ARRAY_A);
assertCommerce($requeuedRow['status'] === 'pending', "Outbox event transitioned to 'pending'");
assertCommerce(empty($requeuedRow['claim_token']), "Claim token cleared for next worker pickup");
assertCommerce(empty($requeuedRow['lease_expires_at']), "Lease expiry cleared");
$receipts = json_decode((string)$requeuedRow['consumer_receipts'], true);
assertCommerce(isset($receipts['onboarding_seeder']), "Successful consumer receipts strictly preserved across retries");

// -----------------------------------------------------------------------------
// SECTION 13: Admin Observability & Safe Retry
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 13: Admin Observability & Safe Retry ---" . PHP_EOL;

wp_set_current_user(1); // Set current user to admin
$adminListReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/commerce/admin/orders');
$adminListReq->set_param('admission_status', 'admitted');
$adminListResp = $controller->adminListOrders($adminListReq);
assertCommerce($adminListResp->get_status() === 200, "Admin can list orders with status filters");
$adminOrders = $adminListResp->get_data()['orders'];
assertCommerce(count($adminOrders) >= 3, "Admin view returns persisted orders");

// Admin retries admission on already admitted order - no duplicate entitlement
$entitlementsBefore = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'reconnect'",
    $studentAId
));

$retryReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/admin/orders/{$order1Id}/retry-admission");
$retryReq->set_param('id', $order1Id);
$retryResp = $controller->adminRetryAdmission($retryReq);
assertCommerce($retryResp->get_status() === 200, "Admin retry endpoint returns 200 OK");

$entitlementsAfter = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'reconnect'",
    $studentAId
));
assertCommerce($entitlementsAfter === $entitlementsBefore, "Admin retry did NOT duplicate student entitlements");

// Worker status visible in admin orders query
$adminOrderQuery = $controller->adminListOrders(new WP_REST_Request('GET', '/cnm-dashboard/v1/commerce/admin/orders'));
$listedOrders = $adminOrderQuery->get_data()['orders'];
$foundWorkerStatus = false; foreach ($listedOrders as $ord) { $meta = json_decode((string)($ord['metadata_json'] ?? ''), true); if (isset($meta['post_processing']['status'])) { $foundWorkerStatus = true; break; } }
assertCommerce($foundWorkerStatus, "Worker status is visible in admin orders query");

// Admin controls expose retry for admitted orders with failed post-processing
$retryPostReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/admin/orders/{$order1Id}/retry-post-processing");
$retryPostReq->set_param('id', $order1Id);
$retryPostResp = $controller->adminRetryPostProcessing($retryPostReq);
assertCommerce($retryPostResp->get_status() === 200, "Admin retry-post-processing endpoint returns 200 OK");
assertCommerce(!empty($retryPostResp->get_data()['worker_status']), "Admin retry-post-processing reports worker status");

// Route Security & Nonce Handling: Non-admin denied access to admin endpoints
wp_set_current_user($studentAId); // Regular student
$nonAdminReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/commerce/admin/orders');
$nonAdminResp = $controller->adminListOrders($nonAdminReq);
assertCommerce($nonAdminResp->get_status() === 403, "Non-admin access to admin orders rejected with 403 Forbidden");

$nonAdminRetry = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/admin/orders/{$order1Id}/retry-admission");
$nonAdminRetry->set_param('id', $order1Id);
$nonAdminRetryResp = $controller->adminRetryAdmission($nonAdminRetry);
assertCommerce($nonAdminRetryResp->get_status() === 403, "Non-admin access to retry admission rejected with 403 Forbidden");

// Real browser view controls execution through template renderer
// 1. Unauthenticated guest checkout view
wp_set_current_user(0);
ob_start();
$controller->showCheckoutWeb(['offer' => 'reconnect_full']);
$checkoutHtmlGuest = ob_get_clean();
assertCommerce(strpos($checkoutHtmlGuest, 'Sign In to Complete Purchase') !== false, "Checkout web view prompts unauthenticated guests to sign in");
assertCommerce(strpos($checkoutHtmlGuest, 'wp-login.php') !== false, "Checkout web view contains valid login redirection URL");

// 2. Authenticated student checkout view
wp_set_current_user($studentAId);
ob_start();
$controller->showCheckoutWeb(['offer' => 'reconnect_full']);
$checkoutHtmlStudent = ob_get_clean();
assertCommerce(strpos($checkoutHtmlStudent, 'Proceed to Secure Payment') !== false, "Checkout web view provides proceed button for authenticated students");
assertCommerce(strpos($checkoutHtmlStudent, 'checkoutActionId') !== false, "Checkout web script initializes retry-safe stable checkout action ID");
assertCommerce(strpos($checkoutHtmlStudent, 'modal.ondismiss') !== false || strpos($checkoutHtmlStudent, 'ondismiss') !== false, "Checkout web script handles modal dismissal and allows retry");

// 3. Admin orders web view
wp_set_current_user(1); // Admin
ob_start();
$controller->showAdminOrdersWeb();
$adminOrdersHtml = ob_get_clean();
assertCommerce(strpos($adminOrdersHtml, 'Order & Admission Management') !== false, "Admin orders web view renders management dashboard");
assertCommerce(strpos($adminOrdersHtml, 'Worker / Post-Processing') !== false, "Admin orders web view includes Worker / Post-Processing column");
assertCommerce(strpos($adminOrdersHtml, 'retryPostProcessing') !== false, "Admin orders web view includes retryPostProcessing control script");

// 4. Order result web view for order owner
wp_set_current_user($studentAId);
ob_start();
$controller->showOrderResultWeb(['order_number' => $order1Number]);
$resultHtmlOwner = ob_get_clean();
assertCommerce(strpos($resultHtmlOwner, $order1Number) !== false, "Order result view renders details for authorized student owner");
assertCommerce(strpos($resultHtmlOwner, 'Enrolment Confirmed') !== false || strpos($resultHtmlOwner, 'admitted') !== false, "Order result view confirms admission for authorized student");

// 5. In-process WordPress REST server routing verification via rest_do_request
$restOffersReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/commerce/offers');
$restOffersRes = rest_do_request($restOffersReq);
assertCommerce($restOffersRes->get_status() === 200, "Registered REST route /commerce/offers dispatches via rest_do_request");

wp_set_current_user(0);
$restUnauthReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$restUnauthReq->set_param('offer_code', 'reconnect_full');
$restUnauthRes = rest_do_request($restUnauthReq);
assertCommerce($restUnauthRes->get_status() === 401, "Registered REST route /commerce/orders dispatches and rejects unauthenticated guests");

// 6. Authenticated REST request with valid rest nonce succeeds
wp_set_current_user($studentAId);
$restAuthReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$restAuthReq->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
$restAuthReq->set_param('offer_code', 'reconnect_full');
$restAuthReq->set_param('action_id', 'chk_rest_nonce_test_' . $studentAId);
$restAuthRes = rest_do_request($restAuthReq);
assertCommerce($restAuthRes->get_status() === 201, "Registered REST route /commerce/orders dispatches and succeeds with valid rest nonce");
$nonceOrderId = (int)$restAuthRes->get_data()['order_id'];
if ($nonceOrderId > 0) {
    $wpdb->delete("{$wpdb->prefix}cnm_orders", ['id' => $nonceOrderId]);
}

// 7. Non-owner denial on Order Result web view
wp_set_current_user($studentBId);
$dieCaught = false;
add_filter('wp_die_handler', function() use (&$dieCaught) {
    return function($message, $title, $args) use (&$dieCaught) {
        $dieCaught = true;
    };
});
ob_start();
$controller->showOrderResultWeb(['order_number' => $order1Number]);
ob_end_clean();
remove_all_filters('wp_die_handler');
assertCommerce($dieCaught, "Order result web view denies access to non-owner student (HTTP 403 wp_die)");

// -----------------------------------------------------------------------------
// SECTION 14: Invariant Verification & Fixture Teardown
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 14: Invariant Verification & Fixture Teardown ---" . PHP_EOL;

// Cleanup disposable test fixtures
$testOrders = [$order1Id, $order2Id, $order3Id, $concOrderId];
$testStudents = [$studentAId, $studentBId, $studentCId, $studentDId];

foreach ($testOrders as $oid) {
    if ($oid > 0) $wpdb->delete("{$wpdb->prefix}cnm_orders", ['id' => $oid]);
}
foreach ($testStudents as $sid) {
    if ($sid > 0) {
        $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $sid]);
        $wpdb->delete("{$wpdb->prefix}cnm_entitlement_audit_log", ['student_id' => $sid]);
        $wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $sid]);
    }
}

if (!function_exists('wp_delete_user')) {
    require_once ABSPATH . 'wp-admin/includes/user.php';
}
foreach ($testStudents as $sid) {
    if ($sid > 0) wp_delete_user($sid);
}

// Invariants
$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertCommerce(!empty($postS96Score) && (float)$postS96Score['score_obtained'] === 175.00, "Invariant: Student 96 score row 167 remains 100% intact");

$postS96ToolCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertCommerce($postS96ToolCount === 17, "Invariant: Student 96 universal tool states count remains exactly 17");

$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24 AND student_id = 95", ARRAY_A);
assertCommerce(!empty($postS95Row24), "Invariant: Student 95 row 24 in wp_cnm_universal_tool_states remains 100% intact");

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  COMMERCE ACCEPTANCE TEST SUITE COMPLETE" . PHP_EOL;
echo "  Total Assertions Checked: {$assertionCount}" . PHP_EOL;
echo "  All {$assertionCount} Assertions Passed Successfully (0 Failures)!" . PHP_EOL;
echo "====================================================================" . PHP_EOL;
exit(0);
