<?php
declare(strict_types=1);

namespace CNM\Dashboard\Commerce;

use InvalidArgumentException;

/**
 * Centralized Payment Verification Service
 *
 * Implements strict, shared validation rules across browser callbacks and gateway webhooks.
 * Fails closed if any identifier, amount, currency, order reference, or captured state is
 * missing, empty, or mismatched.
 */
class PaymentVerificationService {
    public const SUPPORTED_WEBHOOK_EVENTS = [
        'payment.captured',
        'order.paid',
        'refund.processed',
        'payment.failed',
        'payment.dispute.created',
    ];

    public const ADMISSION_WEBHOOK_EVENTS = [
        'payment.captured',
        'order.paid',
    ];

    public const REVOCATION_WEBHOOK_EVENTS = [
        'refund.processed',
        'payment.dispute.created',
    ];

    /**
     * Check if a gateway webhook event is supported.
     */
    public static function isSupportedWebhookEvent(string $event): bool {
        return in_array(trim($event), self::SUPPORTED_WEBHOOK_EVENTS, true);
    }

    /**
     * Check if event triggers verified admission.
     */
    public static function isAdmissionWebhookEvent(string $event): bool {
        return in_array(trim($event), self::ADMISSION_WEBHOOK_EVENTS, true);
    }

    /**
     * Check if event triggers entitlement revocation and GST credit note issuance.
     */
    public static function isRevocationWebhookEvent(string $event): bool {
        return in_array(trim($event), self::REVOCATION_WEBHOOK_EVENTS, true);
    }

    /**
     * Check if event represents a failed payment notification.
     */
    public static function isFailureWebhookEvent(string $event): bool {
        return trim($event) === 'payment.failed';
    }

    /**
     * Validate authoritative payment entity details against the stored order.
     *
     * @param array  $order         Persisted order row from wp_cnm_orders.
     * @param array  $paymentEntity Authoritative payment details from gateway API or webhook payload.
     * @param string $paymentId     Gateway payment identifier.
     * @throws InvalidArgumentException When validation fails.
     */
    public static function validatePaymentDetails(array $order, array $paymentEntity, string $paymentId): void {
        $paymentId = trim($paymentId);
        if ($paymentId === '') {
            throw new InvalidArgumentException("Payment ID must not be empty.");
        }

        $storedGwOrder = trim((string)($order['gateway_order_id'] ?? ''));
        if ($storedGwOrder === '') {
            throw new InvalidArgumentException("Stored order has no associated gateway order reference.");
        }

        if (empty($paymentEntity) || !is_array($paymentEntity)) {
            throw new InvalidArgumentException("Incomplete payment details received from gateway: empty payload.");
        }

        // 1. Verify Payment ID
        $entityPayId = trim((string)($paymentEntity['id'] ?? ''));
        if ($entityPayId === '' || $entityPayId !== $paymentId) {
            throw new InvalidArgumentException(
                "Payment ID mismatch: expected '{$paymentId}', received '{$entityPayId}'."
            );
        }

        // 2. Verify Gateway Order ID
        $entityOrderId = trim((string)($paymentEntity['order_id'] ?? ''));
        if ($entityOrderId === '' || $entityOrderId !== $storedGwOrder) {
            throw new InvalidArgumentException(
                "Gateway order ID mismatch: expected '{$storedGwOrder}', received '{$entityOrderId}'."
            );
        }

        // 3. Verify Amount
        if (!isset($paymentEntity['amount'])) {
            throw new InvalidArgumentException("Payment details missing required 'amount' field.");
        }
        $expectedAmount = (int) $order['amount'];
        $receivedAmount = (int) $paymentEntity['amount'];
        if ($receivedAmount !== $expectedAmount) {
            throw new InvalidArgumentException(
                "Payment amount mismatch: expected {$expectedAmount} paise, received {$receivedAmount} paise."
            );
        }

        // 4. Verify Currency
        $receivedCurrency = strtoupper(trim((string)($paymentEntity['currency'] ?? '')));
        $expectedCurrency = strtoupper(trim((string)($order['currency'] ?? '')));
        if ($receivedCurrency === '' || $receivedCurrency !== $expectedCurrency) {
            throw new InvalidArgumentException(
                "Payment currency mismatch: expected '{$expectedCurrency}', received '{$receivedCurrency}'."
            );
        }

        // 5. Verify Captured State
        $status = strtolower(trim((string)($paymentEntity['status'] ?? '')));
        $isCaptured = ($status === 'captured') || !empty($paymentEntity['captured']);
        if (!$isCaptured) {
            throw new InvalidArgumentException(
                "Payment status is not captured (current status: '{$status}'). Access denied."
            );
        }
    }
}
