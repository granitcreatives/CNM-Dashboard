<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Commerce\AdmissionService;
use CNM\Dashboard\Commerce\Gateway\PaymentGatewayInterface;
use CNM\Dashboard\Commerce\OfferCatalog;
use CNM\Dashboard\Commerce\PaymentVerificationService;
use CNM\Dashboard\Database\CommerceOrderRepository;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;
use Throwable;

/**
 * Commercial Controller
 *
 * Handles server-authoritative offers, order creation, signature-verified browser callbacks,
 * asynchronous gateway webhook processing, admin admission audit/retry endpoints,
 * and web template views for Checkout, Result, and Admin Orders Management.
 *
 * Security & Privacy Invariants:
 * - Requires authenticated student account before checkout; orders always attach to verified student.
 * - Result pages and callback responses are strictly protected by session ownership or admin role.
 * - Missing gateway credentials fail closed and disable checkout.
 * - Verification strictly rejects payment entity mismatches and ignores unsupported webhook events.
 */
class CommerceController {
    protected CommerceOrderRepository $orderRepo;
    protected AdmissionService $admissionService;
    protected PaymentGatewayInterface $gateway;

    public function __construct(
        CommerceOrderRepository $orderRepo,
        AdmissionService $admissionService,
        PaymentGatewayInterface $gateway
    ) {
        $this->orderRepo = $orderRepo;
        $this->admissionService = $admissionService;
        $this->gateway = $gateway;
    }

    /**
     * GET /commerce/offers
     * Returns server-authoritative active offers.
     */
    public function getOffers(WP_REST_Request $request): WP_REST_Response {
        return new WP_REST_Response([
            'success' => true,
            'offers'  => OfferCatalog::getActiveOffers(),
        ], 200);
    }

    /**
     * POST /commerce/orders
     * Server creates order with authoritative prices, snapshots agreed offer terms,
     * and initiates gateway order.
     *
     * Privacy & Identity: Requires sign-in before checkout so orders are always
     * attached to an authenticated, verified student account.
     */
    public function createOrder(WP_REST_Request $request): WP_REST_Response {
        $offerCode = sanitize_text_field((string)$request->get_param('offer_code'));
        if (!OfferCatalog::isValidOffer($offerCode)) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => "Invalid or inactive offer code: '{$offerCode}'.",
            ], 400);
        }

        // Fails closed if payment gateway is not configured
        if (!$this->gateway->isConfigured() && !$this->gateway->isSimulated()) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'Online checkout is currently unavailable: Payment gateway credentials are not configured.',
            ], 503);
        }

        // Require authenticated student session before checkout
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'success'       => false,
                'require_login' => true,
                'error'         => 'Please sign in or create an account before completing checkout.',
                'login_url'     => wp_login_url('/checkout?offer=' . urlencode($offerCode)),
            ], 401);
        }

        $studentId = $currentUserId;
        $offer = OfferCatalog::getOffer($offerCode);

        // Stable checkout action ID scoped to authenticated student
        $actionId = sanitize_text_field((string)$request->get_param('action_id'));
        if (empty($actionId)) {
            $actionId = sanitize_text_field((string)$request->get_param('checkout_action_id'));
        }
        if (empty($actionId)) {
            $actionId = 'chk_' . $studentId . '_' . bin2hex(random_bytes(8));
        }

        // Serialize initialization with mutex lock on student and action ID
        // Prevents concurrent identical requests from creating duplicate internal or gateway orders
        try {
            return $this->orderRepo->withCheckoutLock($studentId, $actionId, function() use ($request, $studentId, $offer, $offerCode, $actionId) {
                // Retry-safety & Idempotency: Look up existing order by student and action ID (direct indexed lookup)
                $existingOrder = $this->orderRepo->findByCheckoutActionId($studentId, $actionId);
                if ($existingOrder) {
                    // Conflict Check: Requesting a different offer with the same action ID is rejected
                    if ($existingOrder['offer_code'] !== $offerCode) {
                        return new WP_REST_Response([
                            'success'  => false,
                            'error'    => "Checkout action ID '{$actionId}' already bound to different offer '{$existingOrder['offer_code']}'.",
                            'conflict' => true,
                        ], 409);
                    }

                    // Already Admitted Replay
                    if ($existingOrder['payment_status'] === 'captured' && $existingOrder['admission_status'] === 'admitted') {
                        return new WP_REST_Response([
                            'success'            => true,
                            'already_admitted'   => true,
                            'order_id'           => (int) $existingOrder['id'],
                            'order_number'       => $existingOrder['order_number'],
                            'redirect_url'       => site_url('/checkout/result/' . $existingOrder['order_number']),
                            'checkout_action_id' => $actionId,
                        ], 200);
                    }

                    // Resume existing payable gateway order after dismissal or reload
                    if (!empty($existingOrder['gateway_order_id'])) {
                        return new WP_REST_Response([
                            'success'            => true,
                            'resumed'            => true,
                            'order_id'           => (int) $existingOrder['id'],
                            'order_number'       => $existingOrder['order_number'],
                            'amount'             => (int) $existingOrder['amount'],
                            'currency'           => $existingOrder['currency'],
                            'gateway_order_id'   => $existingOrder['gateway_order_id'],
                            'key_id'             => $this->gateway->getKeyId(),
                            'student_id'         => $studentId,
                            'checkout_action_id' => $actionId,
                        ], 200);
                    }

                    // Provider-supported lookup / reconciliation after ambiguous response:
                    // Repeating createOrder() is NOT reconciliation!
                    $foundGwOrder = null;
                    try {
                        $foundGwOrder = $this->gateway->findOrderByReceipt($existingOrder['order_number']);
                    } catch (Throwable $e) {
                        $foundGwOrder = null;
                    }

                    if ($foundGwOrder !== null && !empty($foundGwOrder['gateway_order_id'])) {
                        // Safe automatic resolution succeeded!
                        $this->orderRepo->updateGatewayOrderId((int)$existingOrder['id'], $foundGwOrder['gateway_order_id']);
                        $meta = !empty($existingOrder['metadata_json']) ? json_decode((string)$existingOrder['metadata_json'], true) : [];
                        $meta['reconciled'] = true;
                        $meta['reconciliation_required'] = false;
                        $meta['reconciled_at'] = current_time('mysql');
                        $this->orderRepo->updateMetadata((int)$existingOrder['id'], $meta);
                        $this->orderRepo->updatePaymentStatus((int)$existingOrder['id'], 'created');

                        return new WP_REST_Response([
                            'success'            => true,
                            'reconciled'         => true,
                            'order_id'           => (int) $existingOrder['id'],
                            'order_number'       => $existingOrder['order_number'],
                            'amount'             => (int) $existingOrder['amount'],
                            'currency'           => $existingOrder['currency'],
                            'gateway_order_id'   => $foundGwOrder['gateway_order_id'],
                            'key_id'             => $this->gateway->getKeyId(),
                            'student_id'         => $studentId,
                            'checkout_action_id' => $actionId,
                        ], 200);
                    }

                    // If safe automatic resolution is unavailable:
                    // Persist reconciliation_required and block another gateway creation until resolved.
                    // Never report reconciled=true merely because creation was retried.
                    $meta = !empty($existingOrder['metadata_json']) ? json_decode((string)$existingOrder['metadata_json'], true) : [];
                    $meta['reconciliation_required'] = true;
                    $meta['reconciled'] = false;
                    $this->orderRepo->updateMetadata((int)$existingOrder['id'], $meta);
                    $this->orderRepo->updatePaymentStatus((int)$existingOrder['id'], 'reconciliation_required');

                    return new WP_REST_Response([
                        'success'                 => false,
                        'reconciliation_required' => true,
                        'order_id'                => (int) $existingOrder['id'],
                        'order_number'            => $existingOrder['order_number'],
                        'error'                   => 'Gateway order outcome is ambiguous. Automated reconciliation could not find existing gateway order; manual reconciliation required before new gateway order can be created.',
                    ], 422);
                }

                // Snapshot commercial duration at order creation, but freeze access starts_at/expires_at ONLY on first verified admission!
                $nowUtc = gmdate('Y-m-d H:i:s');
                $durationDays = $offer['access_terms']['duration_days'] ?? 365;

                $offerSnapshot = [
                    'offer_code'         => $offer['offer_code'],
                    'product_code'       => $offer['product_code'],
                    'title'              => $offer['title'],
                    'amount'             => (int) $offer['amount'],
                    'currency'           => $offer['currency'],
                    'billing_type'       => $offer['billing_type'],
                    'duration_days'      => $durationDays,
                    'is_unlimited'       => false,
                    'snapshotted_at_utc' => $nowUtc,
                ];

                $order = null;
                try {
                    // 1. Persist internal order with server-authoritative pricing, terms snapshot, and checkout action ID
                    $order = $this->orderRepo->createOrder(
                        $studentId,
                        $offer['offer_code'],
                        $offer['product_code'],
                        $offer['amount'],
                        $offer['currency'],
                        $this->gateway->getProviderName(),
                        null,
                        [
                            'offer_snapshot'     => $offerSnapshot,
                            'checkout_action_id' => $actionId,
                            'post_processing'    => ['status' => 'pending', 'error' => null],
                        ],
                        $actionId
                    );

                    // 2. Initiate gateway order with server-authoritative terms
                    $gwOrder = $this->gateway->createOrder(
                        $order['order_number'],
                        (int) $order['amount'],
                        $order['currency'],
                        [
                            'student_id'   => $studentId,
                            'offer_code'   => $offerCode,
                            'order_number' => $order['order_number'],
                        ]
                    );

                    // 3. Update order with gateway reference
                    $this->orderRepo->updateGatewayOrderId((int)$order['id'], $gwOrder['gateway_order_id']);

                    return new WP_REST_Response([
                        'success'            => true,
                        'order_id'           => (int) $order['id'],
                        'order_number'       => $order['order_number'],
                        'amount'             => (int) $order['amount'],
                        'currency'           => $order['currency'],
                        'gateway_order_id'   => $gwOrder['gateway_order_id'],
                        'key_id'             => $gwOrder['key_id'],
                        'student_id'         => $studentId,
                        'checkout_action_id' => $actionId,
                    ], 201);
                } catch (Throwable $e) {
                    // If gateway initialization failed, persist ambiguous/reconciliation status
                    if ($order && !empty($order['id'])) {
                        try {
                            $meta = !empty($order['metadata_json']) ? json_decode((string)$order['metadata_json'], true) : [];
                            $meta['reconciliation_required'] = true;
                            $meta['ambiguous_error'] = $e->getMessage();
                            $this->orderRepo->updateMetadata((int)$order['id'], $meta);
                            $this->orderRepo->updatePaymentStatus((int)$order['id'], 'ambiguous');
                            $this->orderRepo->updateAdmissionStatus((int)$order['id'], 'failed', $e->getMessage());
                        } catch (Throwable $ignore) {}
                    }

                    return new WP_REST_Response([
                        'success'                 => false,
                        'reconciliation_required' => true,
                        'order_id'                => $order ? (int) $order['id'] : null,
                        'order_number'            => $order ? $order['order_number'] : null,
                        'error'                   => 'Order initialization failed: ' . $e->getMessage(),
                    ], 500);
                }
            });
        } catch (Throwable $lockEx) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'Could not process checkout: ' . $lockEx->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /commerce/orders/{id}/verify-browser-callback
     * Verifies cryptographic signature and centralized payment entity details before granting access.
     * Browser callbacks alone CANNOT grant access.
     */
    public function verifyBrowserCallback(WP_REST_Request $request): WP_REST_Response {
        $orderId = (int) $request->get_param('id');
        $order = $this->orderRepo->findById($orderId);
        if (!$order) {
            return new WP_REST_Response(['error' => 'Order not found.'], 404);
        }

        // Ownership Check: Current session must own the order or be an administrator
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0 || ($currentUserId !== (int)$order['student_id'] && !current_user_can('manage_options'))) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'Unauthorized: You do not have permission to verify this order.',
            ], 403);
        }

        $gatewayPaymentId = sanitize_text_field((string)$request->get_param('gateway_payment_id'));
        $gatewayOrderId   = sanitize_text_field((string)$request->get_param('gateway_order_id'));
        $signature        = sanitize_text_field((string)$request->get_param('gateway_signature'));

        if (empty($gatewayPaymentId) || empty($gatewayOrderId) || empty($signature)) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'Incomplete gateway signature payload.',
            ], 400);
        }

        // Authenticate browser verification against the stored order reference
        if (!empty($order['gateway_order_id']) && $gatewayOrderId !== $order['gateway_order_id']) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'Gateway order mismatch with stored order.',
            ], 400);
        }

        // Verify cryptographic HMAC signature
        $isValid = $this->gateway->verifyPaymentSignature($gatewayOrderId, $gatewayPaymentId, $signature);
        if (!$isValid) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'Gateway signature verification failed. Access denied.',
            ], 400);
        }

        // Confirm payment entity details with gateway using centralized validation
        try {
            $paymentDetails = $this->gateway->fetchPaymentDetails($gatewayPaymentId);
            PaymentVerificationService::validatePaymentDetails($order, $paymentDetails, $gatewayPaymentId);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'Payment verification failed: ' . $e->getMessage(),
            ], 400);
        }

        try {
            $admission = $this->admissionService->processVerifiedAdmission($orderId, $gatewayPaymentId, $signature);
            return new WP_REST_Response([
                'success'          => true,
                'admission_status' => 'admitted',
                'order_number'     => $order['order_number'],
                'redirect_url'     => site_url('/checkout/result/' . $order['order_number']),
                'admission'        => $admission,
            ], 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'Admission processing failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /commerce/webhook
     * Processes server-to-server gateway webhooks with raw payload signature validation.
     * Webhook signature verified over raw request body using separately configured webhook secret.
     * Explicitly processes supported events (payment.captured, order.paid) and ignores unrelated events.
     */
    public function handleWebhook(WP_REST_Request $request): WP_REST_Response {
        $rawPayload = $request->get_body();
        $signatureHeader = (string) (
            $request->get_header('x-razorpay-signature') 
            ?: $request->get_header('x-cnm-signature')
        );

        if (empty($rawPayload) || empty($signatureHeader)) {
            return new WP_REST_Response(['error' => 'Missing webhook payload or signature.'], 400);
        }

        $isValid = $this->gateway->verifyWebhookSignature($rawPayload, $signatureHeader);
        if (!$isValid) {
            return new WP_REST_Response(['error' => 'Webhook signature mismatch.'], 401);
        }

        $payload = json_decode($rawPayload, true);
        if (!is_array($payload)) {
            return new WP_REST_Response(['error' => 'Invalid JSON payload.'], 400);
        }

        // Explicitly check supported event type; ignore unrelated events safely
        $event = (string)($payload['event'] ?? 'payment.captured');
        if (!PaymentVerificationService::isSupportedWebhookEvent($event)) {
            return new WP_REST_Response([
                'success' => true,
                'ignored' => true,
                'event'   => $event,
                'message' => "Event '{$event}' acknowledged and ignored.",
            ], 200);
        }

        // Extract gateway identifiers
        $gatewayOrderId = $payload['payload']['payment']['entity']['order_id'] 
            ?? $payload['gateway_order_id'] 
            ?? null;
        $gatewayPaymentId = $payload['payload']['payment']['entity']['id'] 
            ?? $payload['gateway_payment_id'] 
            ?? null;

        if (empty($gatewayOrderId) || empty($gatewayPaymentId)) {
            return new WP_REST_Response(['error' => 'Missing gateway order or payment ID in webhook.'], 400);
        }

        $order = $this->orderRepo->findByGatewayOrderId($gatewayOrderId);
        if (!$order) {
            return new WP_REST_Response(['error' => "Order not found for gateway order: {$gatewayOrderId}"], 404);
        }

        // Centralized payment entity verification
        $entity = $payload['payload']['payment']['entity'] ?? null;
        try {
            if (!empty($entity) && is_array($entity)) {
                PaymentVerificationService::validatePaymentDetails($order, $entity, (string)$gatewayPaymentId);
            } else {
                $details = $this->gateway->fetchPaymentDetails((string)$gatewayPaymentId);
                PaymentVerificationService::validatePaymentDetails($order, $details, (string)$gatewayPaymentId);
            }
        } catch (Throwable $e) {
            return new WP_REST_Response(['error' => 'Webhook payment verification failed: ' . $e->getMessage()], 400);
        }

        try {
            $admission = $this->admissionService->processVerifiedAdmission((int)$order['id'], $gatewayPaymentId, $signatureHeader);
            return new WP_REST_Response([
                'success'           => true,
                'event'             => $event,
                'order_number'      => $order['order_number'],
                'already_processed' => $admission['already_processed'],
            ], 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'Webhook admission failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /commerce/admin/orders
     * List orders for administrative review.
     */
    public function adminListOrders(WP_REST_Request $request): WP_REST_Response {
        if (!current_user_can('manage_options')) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $studentId = (int) $request->get_param('student_id');
        $paymentStatus = sanitize_text_field((string)$request->get_param('payment_status'));
        $admissionStatus = sanitize_text_field((string)$request->get_param('admission_status'));

        $criteria = [];
        if ($studentId > 0) $criteria['student_id'] = $studentId;
        if (!empty($paymentStatus)) $criteria['payment_status'] = $paymentStatus;
        if (!empty($admissionStatus)) $criteria['admission_status'] = $admissionStatus;

        $orders = $this->orderRepo->listOrders($criteria);
        return new WP_REST_Response([
            'success' => true,
            'orders'  => $orders,
        ], 200);
    }

    /**
     * POST /commerce/admin/orders/{id}/retry-admission
     * Retry failed post-processing without duplicating access.
     */
    public function adminRetryAdmission(WP_REST_Request $request): WP_REST_Response {
        if (!current_user_can('manage_options')) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $orderId = (int) $request->get_param('id');
        try {
            $result = $this->admissionService->retryAdmission($orderId);
            return new WP_REST_Response($result, 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /commerce/admin/orders/{id}/retry-post-processing
     * Expose retry for admitted orders with failed post-processing.
     * Retries the existing job safely, preserving successful receipts and avoiding active-worker races.
     */
    public function adminRetryPostProcessing(WP_REST_Request $request): WP_REST_Response {
        if (!current_user_can('manage_options')) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $orderId = (int) $request->get_param('id');
        try {
            $result = $this->admissionService->retryPostProcessing($orderId);
            return new WP_REST_Response($result, 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Web Page: Student Offer & Checkout Screen
     * Route: /checkout
     */
    public function showCheckoutWeb(array $params = []): void {
        $offerCode = sanitize_text_field((string)($_GET['offer'] ?? OfferCatalog::OFFER_RECONNECT_FULL));
        $offer = OfferCatalog::getOffer($offerCode) ?: OfferCatalog::getOffer(OfferCatalog::OFFER_RECONNECT_FULL);
        $currentUser = wp_get_current_user();
        $isLoggedIn = $currentUser->exists();
        $isConfigured = $this->gateway->isConfigured() || $this->gateway->isSimulated();
        $gatewayKeyId = '';

        if ($isConfigured) {
            try {
                $gatewayKeyId = $this->gateway->getKeyId();
            } catch (Throwable $e) {
                $isConfigured = false;
            }
        }

        $viewData = [
            'offer'            => $offer,
            'currentUser'      => $currentUser,
            'isLoggedIn'       => $isLoggedIn,
            'isConfigured'     => $isConfigured,
            'gatewayKeyId'     => $gatewayKeyId,
            'ordersRestUrl'    => rest_url('cnm-dashboard/v1/commerce/orders'),
            'restNonce'        => wp_create_nonce('wp_rest'),
            'loginUrl'         => wp_login_url('/checkout?offer=' . urlencode($offer['offer_code'])),
            'registerUrl'      => site_url('/register'),
        ];

        echo cnm_view('commerce/checkout', $viewData);
    }

    /**
     * Web Page: Order Admission Result Screen
     * Route: /checkout/result/{order_number}
     * Protected: Only the order owner or admin can view order details.
     */
    public function showOrderResultWeb(array $params = []): void {
        $orderNumber = sanitize_text_field((string)($params['order_number'] ?? ''));
        $order = $this->orderRepo->findByOrderNumber($orderNumber);

        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_redirect(wp_login_url('/checkout/result/' . urlencode($orderNumber)));
            exit;
        }

        if ($order && (int)$order['student_id'] !== $currentUserId && !current_user_can('manage_options')) {
            wp_die('Unauthorized: You do not have permission to view this order.', 'Forbidden', ['response' => 403]);
        }

        echo cnm_view('commerce/order-result', [
            'order'       => $order,
            'orderNumber' => $orderNumber,
        ]);
    }

    /**
     * Web Page: Admin Orders Management
     * Route: /admin/orders
     */
    public function showAdminOrdersWeb(array $params = []): void {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized: Administrator access required.', 'Forbidden', ['response' => 403]);
        }

        $orders = $this->orderRepo->listOrdersEnriched([], 500);
        $orderStats = $this->orderRepo->getAdminOrderSummaryStats();
        echo cnm_view('admin/orders-manager', [
            'orders'        => $orders,
            'orderStats'    => $orderStats,
            'order_stats'   => $orderStats,
            'restNonce'     => wp_create_nonce('wp_rest'),
            'adminOrderUrl' => rest_url('cnm-dashboard/v1/commerce/admin/orders'),
        ]);
    }
}
