<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Commerce\AdmissionService;
use CNM\Dashboard\Commerce\CouponService;
use CNM\Dashboard\Commerce\FeeInstalmentService;
use CNM\Dashboard\Commerce\Gateway\PaymentGatewayInterface;
use CNM\Dashboard\Commerce\Gateway\RazorpayGateway;
use CNM\Dashboard\Commerce\GstInvoiceService;
use CNM\Dashboard\Commerce\GstReportService;
use CNM\Dashboard\Commerce\OfferCatalog;
use CNM\Dashboard\Commerce\PaymentVerificationService;
use CNM\Dashboard\Database\CommerceOrderRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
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
     * Granular admin/finance authorization check.
     */
    protected function canManageCommerceAdmin(): bool {
        if (method_exists(AuthorizationService::class, 'canManageCommerce')) {
            return AuthorizationService::canManageCommerce();
        }
        return current_user_can('manage_options') || current_user_can('manage_cnm_commerce');
    }

    /**
     * Verify strict parent-to-student relationship via AuthorizationService.
     */
    protected function isLinkedParentOf(int $parentId, int $studentId): bool {
        return \CNM\Dashboard\Services\Auth\AuthorizationService::checkParentMapping($parentId, $studentId);
    }

    /**
     * List all linked student accounts for a logged-in parent.
     */
    protected function getLinkedStudentsForParent(int $parentId): array {
        $ids = \CNM\Dashboard\Services\Auth\AuthorizationService::fetchLinkedStudentIdsForParent($parentId);
        $students = [];
        foreach ($ids as $sid) {
            $u = get_userdata((int) $sid);
            if ($u) {
                $students[] = [
                    'id'           => (int) $u->ID,
                    'display_name' => (string) $u->display_name,
                    'email'        => (string) $u->user_email,
                    'target_exam'  => (string) get_user_meta((int) $u->ID, 'cnm_target_exam', true),
                    'class'        => (string) get_user_meta((int) $u->ID, 'cnm_class', true),
                ];
            }
        }
        return $students;
    }

    /**
     * Check whether current user is authorized to inspect/verify an order (beneficiary, payer parent, or admin).
     */
    protected function canUserAccessOrder(int $currentUserId, array $order): bool {
        if ($currentUserId <= 0) {
            return false;
        }
        if (current_user_can('manage_options')) {
            return true;
        }
        if ($currentUserId === (int) ($order['student_id'] ?? 0)) {
            return true;
        }
        $meta = !empty($order['metadata_json']) ? json_decode((string) $order['metadata_json'], true) : [];
        $payerUserId = is_array($meta) ? (int) ($meta['payer_user_id'] ?? 0) : 0;
        if ($payerUserId > 0 && $payerUserId === $currentUserId) {
            return true;
        }
        return false;
    }

    /**
     * Locate order by gateway payment ID for refund/dispute webhooks that reference payment_id.
     */
    protected function findOrderByGatewayPaymentId(string $gatewayPaymentId): ?array {
        $clean = trim($gatewayPaymentId);
        if ($clean === '') {
            return null;
        }
        global $wpdb;
        $table = $this->orderRepo->getTable();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM `{$table}` WHERE gateway_payment_id = %s LIMIT 1",
            $clean
        ), ARRAY_A);
        return $row ?: null;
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

        // Require authenticated student/parent session before checkout
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'success'       => false,
                'require_login' => true,
                'error'         => 'Please sign in or create an account before completing checkout.',
                'login_url'     => wp_login_url('/checkout?offer=' . urlencode($offerCode)),
            ], 401);
        }

        $currentUser = wp_get_current_user();
        $roles = $currentUser ? (array) $currentUser->roles : [];
        $isAdmin = current_user_can('manage_options');
        $isParent = (function_exists('cnm_user_has_parent_role') ? cnm_user_has_parent_role($currentUser) : (in_array('parent', $roles, true) || in_array('cnm_parent', $roles, true))) && !$isAdmin;

        // Parent-Pays-for-Student beneficiary resolution with strict linkage verification
        $requestedBeneficiary = (int) ($request->get_param('beneficiary_student_id') ?: $request->get_param('student_id') ?: 0);
        $payerUserId = $currentUserId;
        $beneficiaryStudentId = $currentUserId;

        if ($requestedBeneficiary > 0 && $requestedBeneficiary !== $currentUserId) {
            if ($isAdmin) {
                if (!get_userdata($requestedBeneficiary)) {
                    return new WP_REST_Response(['success' => false, 'error' => 'Selected beneficiary student does not exist.'], 404);
                }
                $beneficiaryStudentId = $requestedBeneficiary;
            } elseif ($isParent) {
                if (!$this->isLinkedParentOf($currentUserId, $requestedBeneficiary)) {
                    return new WP_REST_Response([
                        'success' => false,
                        'error'   => 'Forbidden: You are not linked as an authorized parent for the selected student.',
                    ], 403);
                }
                $beneficiaryStudentId = $requestedBeneficiary;
            } else {
                return new WP_REST_Response([
                    'success' => false,
                    'error'   => 'Forbidden: Only linked parents or administrators can purchase on behalf of another student.',
                ], 403);
            }
        } elseif ($isParent) {
            $linked = $this->getLinkedStudentsForParent($currentUserId);
            if (count($linked) === 1) {
                $beneficiaryStudentId = (int) $linked[0]['id'];
            } elseif (count($linked) === 0) {
                return new WP_REST_Response([
                    'success' => false,
                    'error'   => 'Forbidden: Your parent account is not linked to any student yet. Please link your student account before enrolling.',
                ], 403);
            } else {
                return new WP_REST_Response([
                    'success' => false,
                    'error'   => 'Please select which linked student you are enrolling.',
                ], 400);
            }
        }

        // Validate optional Indian GST billing inputs (buyer state + optional 15-char GSTIN)
        $buyerState = GstInvoiceService::normalizeState((string) ($request->get_param('buyer_state') ?: GstInvoiceService::getSupplierState()));
        $rawGstin = strtoupper(trim(sanitize_text_field((string) ($request->get_param('buyer_gstin') ?: ''))));
        if ($rawGstin !== '' && !GstInvoiceService::isValidGstin($rawGstin)) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'Invalid Indian GSTIN format. Leave blank or enter a valid 15-character GSTIN (e.g., 27AABCU9603R1ZM).',
            ], 422);
        }
        $buyerName = sanitize_text_field((string) ($request->get_param('buyer_name') ?: ($currentUser ? $currentUser->display_name : 'Student #' . $beneficiaryStudentId)));

        $studentId = $beneficiaryStudentId;
        $offer = OfferCatalog::getOffer($offerCode);
        $gstBreakdown = GstInvoiceService::calculateGstBreakdown(
            (int) $offer['amount'],
            $buyerState,
            (bool) ($offer['tax_inclusive'] ?? true),
            (int) ($offer['gst_rate_bps'] ?? GstInvoiceService::DEFAULT_GST_RATE_BPS)
        );

        // Stable checkout action ID scoped to authenticated beneficiary student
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
            return $this->orderRepo->withCheckoutLock($studentId, $actionId, function() use (
                $request,
                $studentId,
                $payerUserId,
                $beneficiaryStudentId,
                $buyerName,
                $buyerState,
                $rawGstin,
                $gstBreakdown,
                $offer,
                $offerCode,
                $actionId
            ) {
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
                    'sac_code'           => $offer['sac_code'] ?? GstInvoiceService::DEFAULT_SAC_CODE,
                    'gst_rate_bps'       => $offer['gst_rate_bps'] ?? GstInvoiceService::DEFAULT_GST_RATE_BPS,
                    'duration_days'      => $durationDays,
                    'is_unlimited'       => false,
                    'snapshotted_at_utc' => $nowUtc,
                ];

                $order = null;
                try {
                    // 1. Persist internal order with server-authoritative pricing, terms snapshot, payer/beneficiary, GST billing & checkout action ID
                    $order = $this->orderRepo->createOrder(
                        $studentId,
                        $offer['offer_code'],
                        $offer['product_code'],
                        $offer['amount'],
                        $offer['currency'],
                        $this->gateway->getProviderName(),
                        null,
                        [
                            'offer_snapshot'         => $offerSnapshot,
                            'checkout_action_id'     => $actionId,
                            'payer_user_id'          => $payerUserId,
                            'beneficiary_student_id' => $beneficiaryStudentId,
                            'is_parent_purchase'     => ($payerUserId !== $beneficiaryStudentId),
                            'billing'                => [
                                'buyer_name'  => $buyerName,
                                'buyer_state' => $buyerState,
                                'buyer_gstin' => $rawGstin !== '' ? $rawGstin : null,
                            ],
                            'gst_breakdown'          => $gstBreakdown,
                            'post_processing'        => ['status' => 'pending', 'error' => null],
                        ],
                        $actionId
                    );

                    // 2. Initiate gateway order with server-authoritative terms
                    $gwOrder = $this->gateway->createOrder(
                        $order['order_number'],
                        (int) $order['amount'],
                        $order['currency'],
                        [
                            'student_id'             => $studentId,
                            'payer_user_id'          => $payerUserId,
                            'beneficiary_student_id' => $beneficiaryStudentId,
                            'offer_code'             => $offerCode,
                            'order_number'           => $order['order_number'],
                            'buyer_state'            => $buyerState,
                        ]
                    );

                    // 3. Update order with gateway reference
                    $this->orderRepo->updateGatewayOrderId((int)$order['id'], $gwOrder['gateway_order_id']);

                    return new WP_REST_Response([
                        'success'                => true,
                        'order_id'               => (int) $order['id'],
                        'order_number'           => $order['order_number'],
                        'amount'                 => (int) $order['amount'],
                        'currency'               => $order['currency'],
                        'gateway_order_id'       => $gwOrder['gateway_order_id'],
                        'key_id'                 => $gwOrder['key_id'],
                        'student_id'             => $studentId,
                        'payer_user_id'          => $payerUserId,
                        'beneficiary_student_id' => $beneficiaryStudentId,
                        'gst_breakdown'          => $gstBreakdown,
                        'checkout_action_id'     => $actionId,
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

                    return cnm_server_error_response($e, __METHOD__, [
                        'success'                 => false,
                        'reconciliation_required' => true,
                        'order_id'                => $order ? (int) $order['id'] : null,
                        'order_number'            => $order ? $order['order_number'] : null,
                        'error'                   => 'Order initialization failed due to a server error. Please try again.',
                    ]);
                }
            });
        } catch (Throwable $lockEx) {
            return cnm_server_error_response($lockEx, __METHOD__, [
                'success' => false,
                'error'   => 'Could not process checkout due to a server error. Please try again.',
            ]);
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

        // Ownership Check: Beneficiary student, payer parent, or administrator
        $currentUserId = get_current_user_id();
        if (!$this->canUserAccessOrder($currentUserId, $order)) {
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
            return cnm_server_error_response($e, __METHOD__, [
                'success' => false,
                'error'   => 'Admission processing failed due to a server error. Please try again.',
            ]);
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
        $event = trim((string)($payload['event'] ?? 'payment.captured'));
        if (!PaymentVerificationService::isSupportedWebhookEvent($event)) {
            return new WP_REST_Response([
                'success' => true,
                'ignored' => true,
                'event'   => $event,
                'message' => "Event '{$event}' acknowledged and ignored.",
            ], 200);
        }

        // Branch A: payment.failed — log telemetry without admitting or blocking subsequent capture retries
        if (PaymentVerificationService::isFailureWebhookEvent($event)) {
            $failGwOrderId = (string) ($payload['payload']['payment']['entity']['order_id'] ?? $payload['gateway_order_id'] ?? '');
            $failGwPayId = (string) ($payload['payload']['payment']['entity']['id'] ?? $payload['gateway_payment_id'] ?? '');
            $failOrder = $failGwOrderId !== '' ? $this->orderRepo->findByGatewayOrderId($failGwOrderId) : null;
            if ($failOrder && $failOrder['admission_status'] !== 'admitted') {
                $meta = !empty($failOrder['metadata_json']) ? json_decode((string) $failOrder['metadata_json'], true) : [];
                if (!is_array($meta)) {
                    $meta = [];
                }
                $meta['last_failed_payment'] = [
                    'payment_id'     => $failGwPayId,
                    'error_code'     => (string) ($payload['payload']['payment']['entity']['error_code'] ?? ''),
                    'error_reason'   => (string) ($payload['payload']['payment']['entity']['error_description'] ?? 'Payment attempt failed'),
                    'recorded_at_utc' => gmdate('Y-m-d H:i:s'),
                ];
                try {
                    $this->orderRepo->updateMetadata((int) $failOrder['id'], $meta);
                } catch (Throwable $ignore) {}
            }

            return new WP_REST_Response([
                'success'        => true,
                'ignored'        => true,
                'recorded'       => true,
                'payment_failed' => true,
                'event'          => $event,
                'order_number'   => $failOrder['order_number'] ?? null,
                'message'        => "Event 'payment.failed' recorded; admission skipped.",
            ], 200);
        }

        // Branch B: refund.processed & payment.dispute.created — revoke entitlements + issue GST Credit Note
        if (PaymentVerificationService::isRevocationWebhookEvent($event)) {
            $refundEntity = is_array($payload['payload']['refund']['entity'] ?? null) ? $payload['payload']['refund']['entity'] : [];
            $disputeEntity = is_array($payload['payload']['dispute']['entity'] ?? null) ? $payload['payload']['dispute']['entity'] : [];
            $paymentEntity = is_array($payload['payload']['payment']['entity'] ?? null) ? $payload['payload']['payment']['entity'] : [];

            $gwOrderId = (string) (
                $paymentEntity['order_id']
                ?? $refundEntity['order_id']
                ?? $payload['gateway_order_id']
                ?? ''
            );
            $gwPaymentId = (string) (
                $refundEntity['payment_id']
                ?? $disputeEntity['payment_id']
                ?? $paymentEntity['id']
                ?? $payload['gateway_payment_id']
                ?? ''
            );

            $order = null;
            if ($gwOrderId !== '') {
                $order = $this->orderRepo->findByGatewayOrderId($gwOrderId);
            }
            if (!$order && $gwPaymentId !== '') {
                $order = $this->findOrderByGatewayPaymentId($gwPaymentId);
            }
            if (!$order) {
                return new WP_REST_Response([
                    'error' => 'Order not found for refund/dispute webhook reference.',
                ], 404);
            }

            $refundPaise = (int) (
                $refundEntity['amount']
                ?? $disputeEntity['amount']
                ?? $order['amount']
            );
            $refundRef = (string) (
                $refundEntity['id']
                ?? $disputeEntity['id']
                ?? ($event . '_' . $gwPaymentId)
            );
            $reason = (string) (
                $disputeEntity['reason_code']
                ?? $refundEntity['notes']['reason']
                ?? ($event === 'payment.dispute.created' ? 'Gateway chargeback/dispute opened' : 'Gateway refund processed')
            );

            try {
                $revocation = $this->admissionService->revokeEntitlementForRefundOrDispute(
                    (int) $order['id'],
                    $event,
                    $refundPaise,
                    $reason,
                    0,
                    $refundRef
                );
                return new WP_REST_Response([
                    'success'            => true,
                    'event'              => $event,
                    'order_number'       => $order['order_number'],
                    'revoked'            => true,
                    'already_processed'  => (bool) ($revocation['already_processed'] ?? false),
                    'payment_status'     => $revocation['payment_status'] ?? null,
                    'admission_status'   => $revocation['admission_status'] ?? 'revoked',
                    'credit_note_number' => $revocation['credit_note_number'] ?? null,
                ], 200);
            } catch (Throwable $e) {
                return cnm_server_error_response($e, __METHOD__, [
                    'success' => false,
                    'error'   => 'Webhook revocation failed due to a server error.',
                ]);
            }
        }

        // Branch C: payment.captured & order.paid — extract gateway identifiers and admit student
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
            return cnm_server_error_response($e, __METHOD__, [
                'success' => false,
                'error'   => 'Webhook admission failed due to a server error.',
            ]);
        }
    }

    /**
     * GET /commerce/admin/orders
     * List orders for administrative review with SQL pagination & total count.
     */
    public function adminListOrders(WP_REST_Request $request): WP_REST_Response {
        if (!$this->canManageCommerceAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $studentId = (int) $request->get_param('student_id');
        $paymentStatus = sanitize_text_field((string) $request->get_param('payment_status'));
        $admissionStatus = sanitize_text_field((string) $request->get_param('admission_status'));
        $productCode = sanitize_text_field((string) $request->get_param('product_code'));
        $search = sanitize_text_field((string) $request->get_param('search'));
        $hideTest = !empty($request->get_param('hide_test'));

        $criteria = [];
        if ($studentId > 0) $criteria['student_id'] = $studentId;
        if (!empty($paymentStatus) && $paymentStatus !== 'all') $criteria['payment_status'] = $paymentStatus;
        if (!empty($admissionStatus) && $admissionStatus !== 'all') $criteria['admission_status'] = $admissionStatus;
        if (!empty($productCode) && $productCode !== 'all') $criteria['product_code'] = $productCode;
        if ($search !== '') $criteria['search'] = $search;
        if ($hideTest) $criteria['hide_test'] = true;

        $perPage = max(1, min(200, (int) ($request->get_param('per_page') ?: $request->get_param('limit') ?: 50)));
        $page = max(1, (int) ($request->get_param('page') ?: 1));
        $offset = $request->get_param('offset') !== null
            ? max(0, (int) $request->get_param('offset'))
            : (($page - 1) * $perPage);

        $total = $this->orderRepo->countOrders($criteria);
        $orders = $this->orderRepo->listOrdersEnriched($criteria, $perPage, $offset);
        $totalPages = max(1, (int) ceil($total / $perPage));

        return new WP_REST_Response([
            'success'     => true,
            'orders'      => $orders,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'offset'      => $offset,
            'total_pages' => $totalPages,
        ], 200);
    }

    /**
     * POST /commerce/admin/orders/{id}/retry-admission
     * Retry failed post-processing without duplicating access.
     */
    public function adminRetryAdmission(WP_REST_Request $request): WP_REST_Response {
        if (!$this->canManageCommerceAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $orderId = (int) $request->get_param('id');
        try {
            $result = $this->admissionService->retryAdmission($orderId);
            return new WP_REST_Response($result, 200);
        } catch (Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, [
                'success' => false,
                'error'   => 'An unexpected server error occurred. Please try again.',
            ]);
        }
    }

    /**
     * POST /commerce/admin/orders/{id}/retry-post-processing
     * Expose retry for admitted orders with failed post-processing.
     * Retries the existing job safely, preserving successful receipts and avoiding active-worker races.
     */
    public function adminRetryPostProcessing(WP_REST_Request $request): WP_REST_Response {
        if (!$this->canManageCommerceAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $orderId = (int) $request->get_param('id');
        try {
            $result = $this->admissionService->retryPostProcessing($orderId);
            return new WP_REST_Response($result, 200);
        } catch (Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, [
                'success' => false,
                'error'   => 'An unexpected server error occurred. Please try again.',
            ]);
        }
    }

    /**
     * POST /commerce/admin/orders/{id}/refund
     * Admin action: Issue full or partial refund, create GST Credit Note,
     * and revoke student entitlement on full refund.
     */
    public function adminRefundOrder(WP_REST_Request $request): WP_REST_Response {
        if (!$this->canManageCommerceAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $orderId = (int) $request->get_param('id');
        $order = $this->orderRepo->findById($orderId);
        if (!$order) {
            return new WP_REST_Response(['success' => false, 'error' => 'Order not found.'], 404);
        }

        if ($order['payment_status'] === 'refunded' && $order['admission_status'] === 'revoked') {
            return new WP_REST_Response(['success' => false, 'error' => 'Order has already been refunded and revoked.'], 409);
        }

        if (!in_array((string) $order['payment_status'], ['captured', 'partially_refunded', 'disputed'], true)) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => "Cannot refund order with payment status '{$order['payment_status']}'.",
            ], 400);
        }

        $meta = !empty($order['metadata_json']) ? json_decode((string) $order['metadata_json'], true) : [];
        $alreadyRefunded = is_array($meta) ? (int) ($meta['total_refunded_paise'] ?? 0) : 0;
        $remainingPaise = max(0, (int) $order['amount'] - $alreadyRefunded);
        if ($remainingPaise <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Order has no remaining refundable balance.'], 409);
        }

        $requestedAmount = (int) $request->get_param('amount_paise');
        $refundPaise = ($requestedAmount > 0)
            ? min($requestedAmount, $remainingPaise)
            : $remainingPaise;
        $reason = sanitize_textarea_field((string) ($request->get_param('reason') ?: 'Admin-initiated refund'));
        $isOffline = str_starts_with((string) $order['gateway_provider'], 'offline_');

        $gatewayRefund = null;
        $refundRef = 'admin_rfnd_' . $order['order_number'] . '_' . time() . '_' . substr(md5(uniqid('', true)), 0, 6);

        if (!$isOffline && !empty($order['gateway_payment_id']) && $this->gateway instanceof RazorpayGateway) {
            try {
                $gatewayRefund = $this->gateway->createRefund(
                    (string) $order['gateway_payment_id'],
                    $refundPaise,
                    [
                        'order_number' => (string) $order['order_number'],
                        'reason'       => $reason,
                        'admin_id'     => (string) get_current_user_id(),
                    ]
                );
                if (!empty($gatewayRefund['id'])) {
                    $refundRef = (string) $gatewayRefund['id'];
                }
            } catch (Throwable $e) {
                return new WP_REST_Response([
                    'success' => false,
                    'error'   => 'Gateway refund failed: ' . $e->getMessage(),
                ], 502);
            }
        }

        try {
            $result = $this->admissionService->revokeEntitlementForRefundOrDispute(
                $orderId,
                'admin.refund',
                $refundPaise,
                $reason,
                (int) get_current_user_id(),
                $refundRef
            );
            $result['gateway_refund'] = $gatewayRefund;

            if (function_exists('do_action')) {
                do_action('cnm_admin_audit', 'commerce_refund', [
                    'order_id'          => $orderId,
                    'order_number'      => (string) $order['order_number'],
                    'refund_paise'      => $refundPaise,
                    'is_partial_refund' => !empty($result['is_partial_refund']),
                    'actor_id'          => (int) get_current_user_id(),
                ]);
            }

            return new WP_REST_Response($result, 200);
        } catch (Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, [
                'success' => false,
                'error'   => 'An unexpected server error occurred. Please try again.',
            ]);
        }
    }

    /**
     * POST /commerce/admin/orders/offline-admit
     * Admin action: Record verified manual UPI / NEFT / Cash admission + issue GST Tax Invoice.
     */
    public function adminRecordOfflineAdmission(WP_REST_Request $request): WP_REST_Response {
        if (!$this->canManageCommerceAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $studentId = (int) $request->get_param('student_id');
        if ($studentId <= 0) {
            $studentEmail = sanitize_email((string) $request->get_param('student_email'));
            if ($studentEmail !== '') {
                $u = get_user_by('email', $studentEmail);
                if ($u) {
                    $studentId = (int) $u->ID;
                }
            }
        }
        if ($studentId <= 0 || !get_userdata($studentId)) {
            return new WP_REST_Response(['success' => false, 'error' => 'Valid student_id or registered student_email is required.'], 422);
        }

        $offerCode = sanitize_text_field((string) $request->get_param('offer_code'));
        $paymentMode = sanitize_key((string) ($request->get_param('payment_mode') ?: 'upi'));
        $paymentRef = sanitize_text_field((string) $request->get_param('payment_reference'));
        $payerUserId = (int) ($request->get_param('payer_user_id') ?: 0);

        $billing = [
            'buyer_name'  => sanitize_text_field((string) ($request->get_param('buyer_name') ?: '')),
            'buyer_state' => sanitize_text_field((string) ($request->get_param('buyer_state') ?: GstInvoiceService::getSupplierState())),
            'buyer_gstin' => sanitize_text_field((string) ($request->get_param('buyer_gstin') ?: '')),
            'notes'       => sanitize_textarea_field((string) ($request->get_param('notes') ?: '')),
        ];
        if ($billing['buyer_name'] === '') {
            unset($billing['buyer_name']);
        }

        try {
            $result = $this->admissionService->recordOfflineAdmission(
                $studentId,
                $offerCode,
                $paymentMode,
                $paymentRef,
                $billing,
                (int) get_current_user_id(),
                $payerUserId > 0 ? $payerUserId : null
            );
            return new WP_REST_Response($result, !empty($result['already_processed']) ? 200 : 201);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            return cnm_server_error_response($e, 'CommerceController::processOfflineAdmission', [
                'success' => false,
                'error'   => 'An unexpected server error occurred while processing admission. Please try again.',
            ]);
        }
    }

    /**
     * Web Page: Student / Parent Offer & Checkout Screen
     * Route: /checkout
     */
    public function showCheckoutWeb(array $params = []): void {
        $offerCode = sanitize_text_field((string)($_GET['offer'] ?? OfferCatalog::OFFER_RECONNECT_FULL));
        $offer = OfferCatalog::getOffer($offerCode) ?: OfferCatalog::getOffer(OfferCatalog::OFFER_RECONNECT_FULL);
        $currentUser = wp_get_current_user();
        $isLoggedIn = $currentUser->exists();
        $roles = $isLoggedIn ? (array) $currentUser->roles : [];
        $isParent = $isLoggedIn && (function_exists('cnm_user_has_parent_role') ? cnm_user_has_parent_role($currentUser) : (in_array('parent', $roles, true) || in_array('cnm_parent', $roles, true))) && !current_user_can('manage_options');
        $linkedStudents = $isParent ? $this->getLinkedStudentsForParent((int) $currentUser->ID) : [];

        $requestedStudentId = isset($_GET['student_id']) ? (int) $_GET['student_id'] : 0;
        $selectedStudentId = 0;
        if ($isParent && !empty($linkedStudents)) {
            $linkedIds = array_column($linkedStudents, 'id');
            if ($requestedStudentId > 0 && in_array($requestedStudentId, $linkedIds, true)) {
                $selectedStudentId = $requestedStudentId;
            } else {
                $selectedStudentId = (int) $linkedStudents[0]['id'];
            }
        }

        $isConfigured = $this->gateway->isConfigured() || $this->gateway->isSimulated();
        $gatewayKeyId = '';

        if ($isConfigured) {
            try {
                $gatewayKeyId = $this->gateway->getKeyId();
            } catch (Throwable $e) {
                $isConfigured = false;
            }
        }

        $supplierState = GstInvoiceService::getSupplierState();
        $gstBreakdown = GstInvoiceService::calculateGstBreakdown(
            (int) $offer['amount'],
            $supplierState,
            (bool) ($offer['tax_inclusive'] ?? true),
            (int) ($offer['gst_rate_bps'] ?? GstInvoiceService::DEFAULT_GST_RATE_BPS)
        );

        $viewData = [
            'offer'             => $offer,
            'currentUser'       => $currentUser,
            'isLoggedIn'        => $isLoggedIn,
            'isParent'          => $isParent,
            'linkedStudents'    => $linkedStudents,
            'selectedStudentId' => $selectedStudentId,
            'isConfigured'      => $isConfigured,
            'gatewayKeyId'      => $gatewayKeyId,
            'supplierState'     => $supplierState,
            'indianStates'      => array_keys(GstInvoiceService::INDIAN_STATES),
            'gstBreakdown'      => $gstBreakdown,
            'ordersRestUrl'     => rest_url('cnm-dashboard/v1/commerce/orders'),
            'restNonce'         => wp_create_nonce('wp_rest'),
            'loginUrl'          => wp_login_url('/checkout?offer=' . urlencode($offer['offer_code'])),
            'registerUrl'       => site_url('/register'),
        ];

        echo cnm_view('commerce/checkout', $viewData);
    }

    /**
     * Web Page: Order Admission Result Screen
     * Route: /checkout/result/{order_number}
     * Protected: Only the beneficiary student, payer parent, or admin can view order details.
     */
    public function showOrderResultWeb(array $params = []): void {
        $orderNumber = sanitize_text_field((string)($params['order_number'] ?? ''));
        $order = $this->orderRepo->findByOrderNumber($orderNumber);

        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_redirect(wp_login_url('/checkout/result/' . urlencode($orderNumber)));
            exit;
        }

        if ($order && !$this->canUserAccessOrder($currentUserId, $order)) {
            wp_die('Unauthorized: You do not have permission to view this order.', 'Forbidden', ['response' => 403]);
        }

        $gstInvoice = null;
        if ($order) {
            try {
                $gstService = new GstInvoiceService($this->orderRepo);
                if ($gstService->isTableInstalled()) {
                    $gstInvoice = $gstService->findByOrderNumber($orderNumber, 'tax_invoice');
                    if (!$gstInvoice && in_array((string) $order['payment_status'], ['captured', 'refunded', 'disputed'], true)) {
                        $gstInvoice = $gstService->issueInvoiceForOrder((int) $order['id']);
                    }
                }
            } catch (Throwable $ignore) {}
        }

        echo cnm_view('commerce/order-result', [
            'order'       => $order,
            'orderNumber' => $orderNumber,
            'gstInvoice'  => $gstInvoice,
            'invoiceUrl'  => $order ? home_url('/checkout/invoice/' . rawurlencode($orderNumber)) : '',
        ]);
    }

    /**
     * Web Page: Printable Indian GST Tax Invoice & Credit Notes
     * Route: /checkout/invoice/{order_number}
     * Protected: Beneficiary student, payer parent, or administrator only.
     */
    public function showGstInvoiceWeb(array $params = []): void {
        $orderNumber = sanitize_text_field((string) ($params['order_number'] ?? ''));
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_redirect(wp_login_url('/checkout/invoice/' . urlencode($orderNumber)));
            exit;
        }

        $order = $this->orderRepo->findByOrderNumber($orderNumber);
        if (!$order) {
            wp_die('Order not found.', 'Not Found', ['response' => 404]);
        }

        if (!$this->canUserAccessOrder($currentUserId, $order)) {
            wp_die('Unauthorized: You do not have permission to view this tax invoice.', 'Forbidden', ['response' => 403]);
        }

        $gstService = new GstInvoiceService($this->orderRepo);
        $taxInvoice = null;
        $creditNotes = [];
        try {
            if ($gstService->isTableInstalled()) {
                $taxInvoice = $gstService->findByOrderNumber($orderNumber, 'tax_invoice');
                if (!$taxInvoice && in_array((string) $order['payment_status'], ['captured', 'refunded', 'disputed'], true)) {
                    $taxInvoice = $gstService->issueInvoiceForOrder((int) $order['id']);
                }
                $allDocs = $gstService->findAllByOrderId((int) $order['id']);
                foreach ($allDocs as $doc) {
                    if (($doc['document_type'] ?? '') === 'credit_note') {
                        $creditNotes[] = $doc;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('CNM GST Invoice View Error: ' . $e->getMessage());
        }

        echo cnm_view('commerce/gst-invoice', [
            'order'       => $order,
            'taxInvoice'  => $taxInvoice,
            'creditNotes' => $creditNotes,
            'supplier'    => GstInvoiceService::getSupplierProfile(),
        ]);
    }

    /**
     * GET /commerce/admin/coupons
     */
    public function adminListCoupons(WP_REST_Request $request): WP_REST_Response {
        if (!$this->canManageCommerceAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        return new WP_REST_Response([
            'success' => true,
            'coupons' => (new CouponService())->listCoupons(),
        ], 200);
    }

    /**
     * POST /commerce/admin/coupons
     */
    public function adminSaveCoupon(WP_REST_Request $request): WP_REST_Response {
        if (!$this->canManageCommerceAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $params = $request->get_json_params() ?: $request->get_body_params();
        try {
            $coupon = (new CouponService())->saveCoupon((array) $params, (int) get_current_user_id());
            if (function_exists('do_action')) {
                do_action('cnm_admin_audit', 'coupon_saved', ['code' => $coupon['code'] ?? '', 'actor_id' => (int) get_current_user_id()]);
            }
            return new WP_REST_Response(['success' => true, 'coupon' => $coupon], 201);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * POST /commerce/admin/coupons/{id}/toggle
     */
    public function adminToggleCoupon(WP_REST_Request $request): WP_REST_Response {
        if (!$this->canManageCommerceAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $id = (int) $request->get_param('id');
        $params = $request->get_json_params() ?: $request->get_body_params();
        $active = !empty($params['is_active']);
        $coupon = (new CouponService())->toggleCoupon($id, $active);
        if (!$coupon) {
            return new WP_REST_Response(['success' => false, 'error' => 'Coupon not found.'], 404);
        }
        return new WP_REST_Response(['success' => true, 'coupon' => $coupon], 200);
    }

    /**
     * GET /commerce/admin/instalments
     */
    public function adminListInstalments(WP_REST_Request $request): WP_REST_Response {
        if (!$this->canManageCommerceAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $filters = [
            'student_id' => (int) $request->get_param('student_id'),
            'status'     => sanitize_key((string) $request->get_param('status')),
        ];
        $limit = max(1, min(200, (int) ($request->get_param('limit') ?: 50)));
        $offset = max(0, (int) ($request->get_param('offset') ?: 0));

        $res = (new FeeInstalmentService())->listInstalments($filters, $limit, $offset);
        return new WP_REST_Response(array_merge(['success' => true], $res), 200);
    }

    /**
     * POST /commerce/admin/instalments
     */
    public function adminCreateInstalmentPlan(WP_REST_Request $request): WP_REST_Response {
        if (!$this->canManageCommerceAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $params = $request->get_json_params() ?: $request->get_body_params();
        try {
            $created = (new FeeInstalmentService())->createInstalmentSchedule((array) $params, (int) get_current_user_id());
            return new WP_REST_Response(['success' => true, 'instalments' => $created], 201);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * POST /commerce/admin/instalments/{id}/mark-paid
     */
    public function adminMarkInstalmentPaid(WP_REST_Request $request): WP_REST_Response {
        if (!$this->canManageCommerceAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $id = (int) $request->get_param('id');
        $params = $request->get_json_params() ?: $request->get_body_params();
        $ref = sanitize_text_field((string) ($params['payment_reference'] ?? ''));
        $updated = (new FeeInstalmentService())->markInstalmentPaid($id, $ref, (int) get_current_user_id());
        if (!$updated) {
            return new WP_REST_Response(['success' => false, 'error' => 'Instalment not found.'], 404);
        }
        return new WP_REST_Response(['success' => true, 'instalment' => $updated], 200);
    }

    /**
     * GET /commerce/admin/gst-report
     * Returns GSTR-1/3B ready report in JSON or downloadable CSV format.
     */
    public function adminGstReport(WP_REST_Request $request): WP_REST_Response {
        if (!$this->canManageCommerceAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $from = sanitize_text_field((string) ($request->get_param('from') ?: ''));
        $to = sanitize_text_field((string) ($request->get_param('to') ?: ''));
        $format = strtolower(sanitize_key((string) ($request->get_param('format') ?: 'json')));

        $svc = new GstReportService();
        $report = $svc->generateReport($from, $to);

        if ($format === 'csv') {
            $csv = $svc->renderCsv($report);
            return new WP_REST_Response([
                'success'  => true,
                'format'   => 'csv',
                'filename' => 'cnm-gstr-report-' . gmdate('Y-m-d') . '.csv',
                'csv'      => $csv,
                'summary'  => $report['summary'],
            ], 200);
        }

        return new WP_REST_Response(array_merge(['success' => true], $report), 200);
    }

    /**
     * Web Page: Admin Orders Management
     * Route: /admin/orders
     */
    public function showAdminOrdersWeb(array $params = []): void {
        if (!$this->canManageCommerceAdmin()) {
            wp_die('Unauthorized: Administrator access required.', 'Forbidden', ['response' => 403]);
        }

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 50;
        $offset = ($page - 1) * $perPage;
        $totalOrdersCount = $this->orderRepo->countOrders([]);
        $orders = $this->orderRepo->listOrdersEnriched([], $perPage, $offset);
        $orderStats = $this->orderRepo->getAdminOrderSummaryStats();
        $coupons = (new CouponService())->listCoupons();
        $instalmentRes = (new FeeInstalmentService())->listInstalments([], 50, 0);

        echo cnm_view('admin/orders-manager', [
            'orders'             => $orders,
            'orderStats'         => $orderStats,
            'order_stats'        => $orderStats,
            'pagination'         => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $totalOrdersCount,
                'total_pages' => max(1, (int) ceil($totalOrdersCount / $perPage)),
            ],
            'coupons'            => $coupons,
            'instalments'        => $instalmentRes['instalments'],
            'instalmentSummary'  => $instalmentRes['summary'],
            'activeOffers'       => OfferCatalog::getActiveOffers(),
            'indianStates'       => array_keys(GstInvoiceService::INDIAN_STATES),
            'supplierState'      => GstInvoiceService::getSupplierState(),
            'restNonce'          => wp_create_nonce('wp_rest'),
            'adminOrderUrl'      => rest_url('cnm-dashboard/v1/commerce/admin/orders'),
        ]);
    }
}
