<?php
declare(strict_types=1);

namespace CNM\Dashboard\Commerce;

use CNM\Dashboard\Database\CommerceOrderRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\App\Container;
use CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService;
use CNM\Dashboard\Services\OnboardingJourneySeeder;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Commercial Admission Service
 *
 * Coordinates verified payment transitions, entitlement provisioning with finite UTC expiry,
 * transactional outbox events, and durable post-processing status.
 *
 * Crucial invariants:
 * - Duplicate and out-of-order callbacks/webhooks are strictly idempotent.
 * - Verified admission is immutable.
 * - Failed post-processing (WhatsApp/onboarding) CANNOT reverse verified admission.
 * - Admin recovery is atomic and reuses original source, reference, and dates (no duplicate grant, no expiry reset).
 * - Payment does not complete student onboarding prematurely.
 * - Notifications use admission_confirmed, never course_completed.
 */
class AdmissionService {
    protected CommerceOrderRepository $orderRepo;
    protected EntitlementRepository $entitlementRepo;

    public function __construct(
        CommerceOrderRepository $orderRepo,
        EntitlementRepository $entitlementRepo
    ) {
        $this->orderRepo = $orderRepo;
        $this->entitlementRepo = $entitlementRepo;
    }

    /**
     * Process a verified payment event for an order and admit student.
     *
     * @param int         $orderId
     * @param string      $gatewayPaymentId
     * @param string|null $signature
     * @return array
     */
    public function processVerifiedAdmission(int $orderId, string $gatewayPaymentId, ?string $signature = null): array {
        if ($orderId <= 0) {
            throw new InvalidArgumentException("Order ID must be positive.");
        }
        if (empty($gatewayPaymentId)) {
            throw new InvalidArgumentException("Gateway payment ID is required.");
        }

        return $this->orderRepo->withLock($orderId, function() use ($orderId, $gatewayPaymentId, $signature) {
            $order = $this->orderRepo->findById($orderId);
            if (!$order) {
                throw new RuntimeException("Order not found: {$orderId}");
            }

            // 1. Idempotency Check: If already admitted, return successfully without duplicate side-effects
            if ($order['admission_status'] === 'admitted') {
                $meta = !empty($order['metadata_json']) ? json_decode((string)$order['metadata_json'], true) : [];
                $snapshot = $meta['offer_snapshot'] ?? [];
                return [
                    'success'           => true,
                    'already_processed' => true,
                    'order_id'          => $orderId,
                    'order_number'      => $order['order_number'],
                    'student_id'        => (int) $order['student_id'],
                    'product_code'      => $order['product_code'],
                    'admission_status'  => 'admitted',
                    'starts_at'         => $snapshot['starts_at_utc'] ?? null,
                    'expires_at'        => $snapshot['expires_at_utc'] ?? null,
                ];
            }

            $studentId = (int) $order['student_id'];
            $productCode = $order['product_code'];
            $orderNumber = $order['order_number'];

            // Extract snapshotted offer terms or resolve from catalog
            $metadata = !empty($order['metadata_json']) ? json_decode((string)$order['metadata_json'], true) : [];
            $snapshot = $metadata['offer_snapshot'] ?? [];
            $durationDays = isset($snapshot['duration_days']) ? (int)$snapshot['duration_days'] : 365;

            // Finite UTC expiry calculation - preserve in snapshot for recovery reuse
            $nowUtc = gmdate('Y-m-d H:i:s');
            $expiresAtUtc = gmdate('Y-m-d H:i:s', strtotime("+{$durationDays} days"));

            if (empty($snapshot['starts_at_utc'])) {
                $snapshot['starts_at_utc'] = $nowUtc;
                $snapshot['expires_at_utc'] = $expiresAtUtc;
                $metadata['offer_snapshot'] = $snapshot;
            } else {
                $nowUtc = $snapshot['starts_at_utc'];
                $expiresAtUtc = $snapshot['expires_at_utc'];
            }

            global $wpdb;

            // 2. Core Admission Transaction Boundary
            // Guarantees payment status, entitlement, and outbox event are atomically committed.
            $this->entitlementRepo->beginTransaction();
            try {
                // A. Update order payment status to captured
                $this->orderRepo->updatePaymentStatus($orderId, 'captured', $gatewayPaymentId, $signature);

                // B. Grant product entitlement with strictly finite UTC expiry reusing order_purchase
                $this->entitlementRepo->grantEntitlement($studentId, $productCode, [
                    'source'       => 'order_purchase',
                    'reference_id' => $orderNumber,
                    'is_unlimited' => false,
                    'starts_at'    => $nowUtc,
                    'expires_at'   => $expiresAtUtc,
                    'notes'        => 'Commercial admission grant with finite UTC term',
                ]);

                // C. Insert Transactional Outbox Event for reliable downstream asynchronous dispatch
                $outboxActionId = 'adm_' . $orderNumber;
                $outboxPayload = [
                    'order_id'     => $orderId,
                    'order_number' => $orderNumber,
                    'student_id'   => $studentId,
                    'product_code' => $productCode,
                    'amount'       => (int) $order['amount'],
                    'currency'     => $order['currency'],
                    'payment_id'   => $gatewayPaymentId,
                    'starts_at'    => $nowUtc,
                    'expires_at'   => $expiresAtUtc,
                    'admitted_at'  => $nowUtc,
                ];
                $outboxJson = wp_json_encode($outboxPayload);
                $outboxHash = hash('sha256', $outboxJson);

                $inserted = $wpdb->insert("{$wpdb->prefix}cnm_outbox_events", [
                    'event_uuid'   => wp_generate_uuid4(),
                    'action_id'    => $outboxActionId,
                    'student_id'   => $studentId,
                    'tool_type'    => 'commerce',
                    'tool_key'     => 'order',
                    'event_type'   => 'admission_completed',
                    'payload'      => $outboxJson,
                    'payload_hash' => $outboxHash,
                    'status'       => 'pending',
                    'attempts'     => 0,
                    'max_attempts' => 5,
                    'created_at'   => current_time('mysql'),
                    'updated_at'   => current_time('mysql'),
                ]);

                if ($inserted === false) {
                    throw new RuntimeException("Failed to insert admission outbox event: " . $wpdb->last_error);
                }

                // D. Mark order admission status as admitted and persist snapshot
                $this->orderRepo->updateAdmissionStatus($orderId, 'admitted', null);
                $this->orderRepo->updateMetadata($orderId, $metadata);

                $this->entitlementRepo->commitTransaction();

                // Non-blocking trial conversion tracking
                try {
                    if (class_exists(\CNM\Dashboard\Services\Commerce\StudentTrialService::class)) {
                        \CNM\Dashboard\Services\Commerce\StudentTrialService::markTrialConverted($studentId, $orderNumber, $productCode);
                    }
                } catch (\Throwable $te) {
                    // Non-fatal
                }

                // Non-blocking idempotent GST Tax Invoice issuance (SAC 999293)
                $gstInvoiceNumber = null;
                try {
                    $gstService = new GstInvoiceService($this->orderRepo);
                    if ($gstService->isTableInstalled()) {
                        $invoice = $gstService->issueInvoiceForOrder($orderId);
                        $gstInvoiceNumber = $invoice['invoice_number'] ?? null;
                        if ($gstInvoiceNumber !== null) {
                            $metadata['gst_invoice_number'] = $gstInvoiceNumber;
                        }
                    }
                } catch (\Throwable $ge) {
                    error_log('CNM Admission GST Invoice Notice [Order ' . $orderId . ']: ' . $ge->getMessage());
                }
            } catch (Throwable $e) {
                $this->entitlementRepo->rollbackTransaction();
                $this->orderRepo->updateAdmissionStatus($orderId, 'failed', $e->getMessage());
                throw new RuntimeException("Core admission transaction failed: " . $e->getMessage(), (int)$e->getCode(), $e);
            }

            // 3. Post-Admission Delegated Exclusively to Durable Outbox Worker
            // Durable outbox consumers have sole ownership of admission post-processing.
            // Duplicate synchronous execution removed; worker updates order post-processing status.
            $metadata['post_processing'] = [
                'status'     => 'pending',
                'error'      => null,
                'started_at' => current_time('mysql'),
            ];
            $this->orderRepo->updateMetadata($orderId, $metadata);

            return [
                'success'                   => true,
                'already_processed'         => false,
                'order_id'                  => $orderId,
                'order_number'              => $orderNumber,
                'student_id'                => $studentId,
                'product_code'              => $productCode,
                'admission_status'          => 'admitted',
                'starts_at'                 => $nowUtc,
                'expires_at'                => $expiresAtUtc,
                'post_processing_status'    => 'pending',
                'gst_invoice_number'        => $gstInvoiceNumber,
            ];
        });
    }

    /**
     * Atomically revoke student entitlements, transition order status, record audit trail,
     * and issue an Indian GST Credit Note upon refund.processed, payment.dispute.created,
     * or admin-initiated refund.
     */
    public function revokeEntitlementForRefundOrDispute(
        int $orderId,
        string $eventType,
        int $refundPaise = 0,
        string $reason = '',
        int $actorId = 0,
        ?string $refundReference = null
    ): array {
        if ($orderId <= 0) {
            throw new InvalidArgumentException("Order ID must be positive.");
        }

        $cleanEvent = strtolower(trim($eventType));
        $isDispute = str_contains($cleanEvent, 'dispute');
        $targetPaymentStatus = $isDispute ? 'disputed' : 'refunded';
        $cleanReason = sanitize_textarea_field($reason) ?: ($isDispute ? 'Payment dispute received from gateway' : 'Refund processed');

        return $this->orderRepo->withLock($orderId, function () use (
            $orderId,
            $cleanEvent,
            $isDispute,
            $targetPaymentStatus,
            $refundPaise,
            $cleanReason,
            $actorId,
            $refundReference
        ): array {
            $order = $this->orderRepo->findById($orderId);
            if (!$order) {
                throw new RuntimeException("Order not found: {$orderId}");
            }

            $studentId = (int) $order['student_id'];
            $productCode = (string) $order['product_code'];
            $orderNumber = (string) $order['order_number'];
            $effectiveRefundPaise = ($refundPaise > 0) ? min($refundPaise, (int) $order['amount']) : (int) $order['amount'];

            $metadata = !empty($order['metadata_json']) ? json_decode((string) $order['metadata_json'], true) : [];
            if (!is_array($metadata)) {
                $metadata = [];
            }

            // Idempotency guard for replayed refund/dispute events
            $history = is_array($metadata['refund_dispute_history'] ?? null) ? $metadata['refund_dispute_history'] : [];
            if (
                $order['admission_status'] === 'revoked'
                && $order['payment_status'] === $targetPaymentStatus
                && ($refundReference === null || in_array($refundReference, array_column($history, 'refund_reference'), true))
            ) {
                return [
                    'success'             => true,
                    'already_processed'   => true,
                    'order_id'            => $orderId,
                    'order_number'        => $orderNumber,
                    'student_id'          => $studentId,
                    'product_code'        => $productCode,
                    'payment_status'      => $order['payment_status'],
                    'admission_status'    => $order['admission_status'],
                    'entitlement_revoked' => true,
                    'credit_note_number'  => $metadata['last_credit_note_number'] ?? null,
                ];
            }

            $nowUtc = gmdate('Y-m-d H:i:s');
            $revoked = false;
            $priorRefundedPaise = (int) ($metadata['total_refunded_paise'] ?? 0);
            if ($priorRefundedPaise === 0 && !empty($history)) {
                foreach ($history as $hItem) {
                    $priorRefundedPaise += (int) ($hItem['refund_paise'] ?? 0);
                }
            }
            $orderTotalPaise = max(1, (int) $order['amount']);
            $cumulativeRefundedPaise = min($orderTotalPaise, $priorRefundedPaise + $effectiveRefundPaise);
            $isFullRefundOrDispute = $isDispute || ($cumulativeRefundedPaise >= $orderTotalPaise);

            $this->entitlementRepo->beginTransaction();
            try {
                if ($isFullRefundOrDispute) {
                    // Full refund or payment dispute: revoke student entitlement atomically
                    $revoked = $this->entitlementRepo->revokeEntitlement(
                        $studentId,
                        $productCode,
                        $actorId,
                        sprintf('[%s] Order %s: %s', strtoupper($cleanEvent ?: $targetPaymentStatus), $orderNumber, $cleanReason),
                        [
                            'source'       => 'order_purchase',
                            'reference_id' => $orderNumber,
                        ]
                    );

                    $this->orderRepo->updatePaymentStatus($orderId, $targetPaymentStatus);
                    $this->orderRepo->updateAdmissionStatus($orderId, 'revoked', $cleanReason);
                    $metadata['revoked_at_utc'] = $nowUtc;
                } else {
                    // Partial refund: preserve active entitlement and mark payment_status as partially_refunded
                    $this->orderRepo->updatePaymentStatus($orderId, 'partially_refunded');
                }

                $history[] = [
                    'event_type'          => $cleanEvent ?: $targetPaymentStatus,
                    'refund_paise'        => $effectiveRefundPaise,
                    'is_partial'          => !$isFullRefundOrDispute,
                    'refund_reference'    => $refundReference,
                    'reason'              => $cleanReason,
                    'actor_id'            => $actorId,
                    'entitlement_revoked' => $revoked,
                    'revoked_at_utc'      => $nowUtc,
                ];
                $metadata['refund_dispute_history'] = $history;
                $metadata['total_refunded_paise'] = $cumulativeRefundedPaise;
                $this->orderRepo->updateMetadata($orderId, $metadata);

                $this->entitlementRepo->commitTransaction();
            } catch (Throwable $e) {
                $this->entitlementRepo->rollbackTransaction();
                throw new RuntimeException("Refund/dispute revocation transaction failed: " . $e->getMessage(), (int) $e->getCode(), $e);
            }

            // Issue Indian GST Credit Note linked to original Tax Invoice
            $creditNote = null;
            try {
                $gstService = new GstInvoiceService($this->orderRepo);
                if ($gstService->isTableInstalled()) {
                    $creditNote = $gstService->issueCreditNoteForRefund(
                        $orderId,
                        $effectiveRefundPaise,
                        $cleanReason,
                        $refundReference ?: ($cleanEvent . '_' . $orderNumber)
                    );
                    if (!empty($creditNote['invoice_number'])) {
                        $metadata['last_credit_note_number'] = $creditNote['invoice_number'];
                        $this->orderRepo->updateMetadata($orderId, $metadata);
                    }
                }
            } catch (Throwable $ge) {
                error_log('CNM Credit Note Issuance Notice [Order ' . $orderId . ']: ' . $ge->getMessage());
            }

            return [
                'success'                  => true,
                'already_processed'        => false,
                'order_id'                 => $orderId,
                'order_number'             => $orderNumber,
                'student_id'               => $studentId,
                'product_code'             => $productCode,
                'payment_status'           => $isFullRefundOrDispute ? $targetPaymentStatus : 'partially_refunded',
                'admission_status'         => $isFullRefundOrDispute ? 'revoked' : (string) $order['admission_status'],
                'refund_paise'             => $effectiveRefundPaise,
                'total_refunded_paise'     => $cumulativeRefundedPaise,
                'is_partial_refund'        => !$isFullRefundOrDispute,
                'entitlement_revoked'      => $revoked,
                'credit_note'              => $creditNote,
                'credit_note_number'       => $creditNote['invoice_number'] ?? null,
            ];
        });
    }

    /**
     * Record an admin-verified offline admission (UPI / NEFT / IMPS / Cash / Bank Transfer),
     * atomically grant finite 365-day entitlement, and issue a sequential GST Tax Invoice.
     */
    public function recordOfflineAdmission(
        int $studentId,
        string $offerCode,
        string $paymentMode,
        string $paymentReference,
        array $billing = [],
        int $actorId = 0,
        ?int $payerUserId = null
    ): array {
        if ($studentId <= 0 || !get_userdata($studentId)) {
            throw new InvalidArgumentException("Valid beneficiary student ID is required.");
        }

        $offer = OfferCatalog::getOffer($offerCode);
        if (!$offer || empty($offer['is_active'])) {
            throw new InvalidArgumentException("Invalid or inactive offer code: '{$offerCode}'.");
        }

        $allowedModes = ['upi', 'neft', 'imps', 'rtgs', 'cash', 'cheque', 'bank_transfer'];
        $cleanMode = strtolower(trim($paymentMode));
        if (!in_array($cleanMode, $allowedModes, true)) {
            throw new InvalidArgumentException("Unsupported offline payment mode: '{$paymentMode}'.");
        }

        $cleanRef = sanitize_text_field(trim($paymentReference));
        if ($cleanRef === '' || strlen($cleanRef) < 3) {
            throw new InvalidArgumentException("A valid payment reference / UTR / receipt number is required.");
        }

        $resolvedPayerId = ($payerUserId !== null && $payerUserId > 0) ? $payerUserId : $studentId;
        $buyerState = GstInvoiceService::normalizeState((string) ($billing['buyer_state'] ?? GstInvoiceService::getSupplierState()));
        $rawGstin = strtoupper(trim((string) ($billing['buyer_gstin'] ?? '')));
        if ($rawGstin !== '' && !GstInvoiceService::isValidGstin($rawGstin)) {
            throw new InvalidArgumentException("Invalid 15-character Indian GSTIN format.");
        }

        $payerUser = get_userdata($resolvedPayerId);
        $buyerName = sanitize_text_field((string) ($billing['buyer_name'] ?? ($payerUser ? $payerUser->display_name : 'Student #' . $studentId)));
        $durationDays = (int) ($offer['access_terms']['duration_days'] ?? 365);
        $nowUtc = gmdate('Y-m-d H:i:s');

        $actionId = 'offline_' . $studentId . '_' . substr(hash('sha256', $cleanMode . '|' . $cleanRef . '|' . $offer['offer_code']), 0, 20);
        $existing = $this->orderRepo->findByCheckoutActionId($studentId, $actionId);
        if ($existing && $existing['admission_status'] === 'admitted') {
            $gstService = new GstInvoiceService($this->orderRepo);
            $inv = $gstService->isTableInstalled() ? $gstService->findByOrderNumber((string) $existing['order_number'], 'tax_invoice') : null;
            return [
                'success'           => true,
                'already_processed' => true,
                'order_id'          => (int) $existing['id'],
                'order_number'      => (string) $existing['order_number'],
                'student_id'        => $studentId,
                'payer_user_id'     => $resolvedPayerId,
                'product_code'      => (string) $existing['product_code'],
                'admission_status'  => 'admitted',
                'gst_invoice'       => $inv,
            ];
        }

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

        $metadata = [
            'offer_snapshot'         => $offerSnapshot,
            'checkout_action_id'     => $actionId,
            'payer_user_id'          => $resolvedPayerId,
            'beneficiary_student_id' => $studentId,
            'is_parent_purchase'     => ($resolvedPayerId !== $studentId),
            'billing'                => [
                'buyer_name'  => $buyerName,
                'buyer_state' => $buyerState,
                'buyer_gstin' => $rawGstin !== '' ? $rawGstin : null,
            ],
            'offline_admission'      => [
                'payment_mode'       => $cleanMode,
                'payment_reference'  => $cleanRef,
                'notes'              => sanitize_textarea_field((string) ($billing['notes'] ?? '')),
                'recorded_by_admin'  => $actorId ?: get_current_user_id(),
                'recorded_at_utc'    => $nowUtc,
            ],
            'post_processing'        => ['status' => 'pending', 'error' => null],
        ];

        $order = $this->orderRepo->createOrder(
            $studentId,
            $offer['offer_code'],
            $offer['product_code'],
            (int) $offer['amount'],
            $offer['currency'],
            'offline_' . $cleanMode,
            'OFFLINE-' . strtoupper($cleanMode) . '-' . $cleanRef,
            $metadata,
            $actionId
        );

        $admission = $this->processVerifiedAdmission(
            (int) $order['id'],
            'OFFPAY-' . $cleanRef,
            'offline_admin_verified'
        );

        $gstInvoice = null;
        try {
            $gstService = new GstInvoiceService($this->orderRepo);
            if ($gstService->isTableInstalled()) {
                $gstInvoice = $gstService->issueInvoiceForOrder((int) $order['id']);
            }
        } catch (Throwable $ge) {
            error_log('CNM Offline Admission GST Invoice Notice: ' . $ge->getMessage());
        }

        return [
            'success'           => true,
            'already_processed' => false,
            'order_id'          => (int) $order['id'],
            'order_number'      => (string) $order['order_number'],
            'student_id'        => $studentId,
            'payer_user_id'     => $resolvedPayerId,
            'product_code'      => (string) $order['product_code'],
            'amount'            => (int) $order['amount'],
            'payment_mode'      => $cleanMode,
            'payment_reference' => $cleanRef,
            'admission'         => $admission,
            'gst_invoice'       => $gstInvoice,
            'invoice_number'    => $gstInvoice['invoice_number'] ?? null,
        ];
    }

    /**
     * Admin action to retry failed admission processing without duplicating access.
     * Keeps entitlement, order state, and outbox write strictly atomic during recovery.
     * Reuses original order_purchase source, reference ID, and original access dates.
     *
     * @param int $orderId
     * @return array
     */
    public function retryAdmission(int $orderId): array {
        if ($orderId <= 0) {
            throw new InvalidArgumentException("Order ID must be positive.");
        }

        return $this->orderRepo->withLock($orderId, function() use ($orderId) {
            $order = $this->orderRepo->findById($orderId);
            if (!$order) {
                throw new RuntimeException("Order not found: {$orderId}");
            }

            // If order was never captured, cannot admit
            if ($order['payment_status'] !== 'captured') {
                throw new RuntimeException("Cannot admit unpaid order (current status: {$order['payment_status']}).");
            }

            $studentId = (int) $order['student_id'];
            $productCode = $order['product_code'];
            $orderNumber = $order['order_number'];

            $metadata = !empty($order['metadata_json']) ? json_decode((string)$order['metadata_json'], true) : [];
            $snapshot = $metadata['offer_snapshot'] ?? [];
            $durationDays = isset($snapshot['duration_days']) ? (int)$snapshot['duration_days'] : 365;

            // REUSE original access dates; recovery MUST NOT create a second grant or restart expiry
            $nowUtc = $snapshot['starts_at_utc'] ?? gmdate('Y-m-d H:i:s');
            $expiresAtUtc = $snapshot['expires_at_utc'] ?? gmdate('Y-m-d H:i:s', strtotime("+{$durationDays} days"));

            global $wpdb;

            // ATOMIC RECOVERY TRANSACTION BOUNDARY
            $this->entitlementRepo->beginTransaction();
            try {
                // 1. Safely guarantee entitlement exists using original source 'order_purchase' and original dates
                $tblEnt = $this->entitlementRepo->getTableEntitlements();
                $existingEntitlement = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$tblEnt} WHERE student_id = %d AND product_code = %s AND source = 'order_purchase' AND reference_id = %s AND revoked_at IS NULL LIMIT 1",
                    $studentId, $productCode, $orderNumber
                ));
                if (!$existingEntitlement) {
                    $this->entitlementRepo->grantEntitlement($studentId, $productCode, [
                        'source'       => 'order_purchase', // Reuses original grant key
                        'reference_id' => $orderNumber,
                        'is_unlimited' => false,
                        'starts_at'    => $nowUtc,
                        'expires_at'   => $expiresAtUtc,
                        'notes'        => 'Commercial admission grant (recovered)',
                    ]);
                }

                // 2. Ensure outbox event is queued atomically if not already present
                $outboxActionId = 'adm_' . $orderNumber;
                $existingOutbox = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s LIMIT 1",
                    $outboxActionId
                ));

                if (!$existingOutbox) {
                    $outboxPayload = [
                        'order_id'     => $orderId,
                        'order_number' => $orderNumber,
                        'student_id'   => $studentId,
                        'product_code' => $productCode,
                        'amount'       => (int) $order['amount'],
                        'currency'     => $order['currency'],
                        'payment_id'   => $order['gateway_payment_id'],
                        'starts_at'    => $nowUtc,
                        'expires_at'   => $expiresAtUtc,
                        'admitted_at'  => $nowUtc,
                    ];
                    $outboxJson = wp_json_encode($outboxPayload);
                    $outboxHash = hash('sha256', $outboxJson);

                    $inserted = $wpdb->insert("{$wpdb->prefix}cnm_outbox_events", [
                        'event_uuid'   => wp_generate_uuid4(),
                        'action_id'    => $outboxActionId,
                        'student_id'   => $studentId,
                        'tool_type'    => 'commerce',
                        'tool_key'     => 'order',
                        'event_type'   => 'admission_completed',
                        'payload'      => $outboxJson,
                        'payload_hash' => $outboxHash,
                        'status'       => 'pending',
                        'attempts'     => 0,
                        'max_attempts' => 5,
                        'created_at'   => current_time('mysql'),
                        'updated_at'   => current_time('mysql'),
                    ]);

                    if ($inserted === false) {
                        throw new RuntimeException("Failed to insert recovery outbox event: " . $wpdb->last_error);
                    }
                }

                // 3. Update order to admitted and clear admission error
                $this->orderRepo->updateAdmissionStatus($orderId, 'admitted', null);

                $this->entitlementRepo->commitTransaction();
            } catch (Throwable $e) {
                $this->entitlementRepo->rollbackTransaction();
                $this->orderRepo->updateAdmissionStatus($orderId, 'failed', $e->getMessage());
                throw new RuntimeException("Recovery transaction failed: " . $e->getMessage(), (int)$e->getCode(), $e);
            }

            // 4. Retry failed post-processing via durable outbox without active-worker races
            $workerStatus = $this->safelyRetryOutboxJob($orderNumber, $orderId, $metadata);

            return [
                'success'          => true,
                'order_id'         => $orderId,
                'admission_status' => 'admitted',
                'message'          => 'Admission recovery completed.',
                'worker_status'    => $workerStatus,
            ];
        });
    }

    /**
     * Admin action to retry failed post-processing on an already admitted order.
     * Preserves successful consumer receipts and avoids active-worker races.
     *
     * @param int $orderId
     * @return array
     */
    public function retryPostProcessing(int $orderId): array {
        if ($orderId <= 0) {
            throw new InvalidArgumentException("Order ID must be positive.");
        }

        return $this->orderRepo->withLock($orderId, function() use ($orderId) {
            $order = $this->orderRepo->findById($orderId);
            if (!$order) {
                throw new RuntimeException("Order not found: {$orderId}");
            }

            if ($order['admission_status'] !== 'admitted') {
                throw new RuntimeException("Cannot retry post-processing on non-admitted order (status: {$order['admission_status']}). Use retry-admission instead.");
            }

            $metadata = !empty($order['metadata_json']) ? json_decode((string)$order['metadata_json'], true) : [];
            $workerStatus = $this->safelyRetryOutboxJob($order['order_number'], $orderId, $metadata);

            return [
                'success'       => true,
                'order_id'      => $orderId,
                'worker_status' => $workerStatus,
                'message'       => 'Post-processing retry scheduled safely.',
            ];
        });
    }

    /**
     * Safely retry existing outbox job for an order, preserving successful consumer receipts
     * and coordinating atomically with worker claims.
     * Uses transactional row lock (SELECT ... FOR UPDATE) and atomic conditional UPDATE
     * checking affected rows and SQL errors so a worker claiming between inspection
     * and retry retains its claim.
     *
     * @param string $orderNumber
     * @param int $orderId
     * @param array $metadata
     * @return string
     */
    protected function safelyRetryOutboxJob(string $orderNumber, int $orderId, array &$metadata): string {
        global $wpdb;
        $outboxActionId = 'adm_' . $orderNumber;

        // Transactional coordination with OutboxWorkerService claim transactions
        $this->entitlementRepo->beginTransaction();

        try {
            $job = $wpdb->get_row($wpdb->prepare(
                "SELECT id, status, claim_token, lease_expires_at, consumer_receipts, attempts
                 FROM {$wpdb->prefix}cnm_outbox_events
                 WHERE action_id = %s
                 LIMIT 1
                 FOR UPDATE",
                $outboxActionId
            ));

            if (!$job) {
                $this->entitlementRepo->commitTransaction();
                return 'no_outbox_job_found';
            }

            $now = current_time('mysql');

            // 1. If currently claimed with an active, unexpired lease:
            // The worker claiming between inspection and retry must retain its claim!
            if ($job->status === 'claimed' && !empty($job->lease_expires_at) && $job->lease_expires_at > $now) {
                $this->entitlementRepo->commitTransaction();
                return 'active_worker_in_progress';
            }

            // 2. If job already completed and order post_processing was completed
            if ($job->status === 'completed' && ($metadata['post_processing']['status'] ?? '') === 'completed') {
                $this->entitlementRepo->commitTransaction();
                return 'already_completed';
            }

            // 3. Atomic conditional transition:
            // Update ONLY if status is still eligible for retry (pending, failed, retryable,
            // or claimed with an expired lease).
            // Preserves successful consumer receipts (consumer_receipts is untouched!).
            $updateSql = $wpdb->prepare(
                "UPDATE {$wpdb->prefix}cnm_outbox_events
                 SET status = 'pending',
                     scheduled_at = %s,
                     lease_expires_at = NULL,
                     claim_token = NULL,
                     last_error = NULL,
                     updated_at = %s
                 WHERE id = %d
                   AND (
                       status IN ('pending', 'failed', 'retryable')
                       OR (status = 'claimed' AND (lease_expires_at IS NULL OR lease_expires_at <= %s))
                   )",
                $now, $now, (int)$job->id, $now
            );

            $affected = $wpdb->query($updateSql);
            if ($affected === false) {
                throw new RuntimeException("SQL error executing outbox retry update: " . ($wpdb->last_error ?: 'Unknown DB error'));
            }

            // If zero rows affected, state changed or active claim was retained
            if ($affected === 0) {
                $this->entitlementRepo->commitTransaction();
                return 'active_worker_in_progress';
            }

            $metadata['post_processing'] = [
                'status'     => 'pending',
                'error'      => null,
                'retried_at' => $now,
            ];
            $this->orderRepo->updateMetadata($orderId, $metadata);

            $this->entitlementRepo->commitTransaction();
            return 'requeued_for_worker';
        } catch (Throwable $e) {
            $this->entitlementRepo->rollbackTransaction();
            throw $e;
        }
    }
}
