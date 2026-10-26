<?php
declare(strict_types=1);

namespace CNM\Dashboard\Commerce\Gateway;

/**
 * Payment Gateway Contract
 *
 * Enforces cryptographic verification of signatures, isolated gateway interaction,
 * explicit configuration status, and distinction between real Razorpay API calls
 * and local simulated test harnesses.
 * Secrets remain strictly server-side and outside browser payloads or source packages.
 */
interface PaymentGatewayInterface {
    /**
     * Get the unique provider identifier (e.g. 'razorpay').
     */
    public function getProviderName(): string;

    /**
     * Get the public key ID for frontend checkout initialization (never the secret).
     */
    public function getKeyId(): string;

    /**
     * Return operating mode: 'actual_api' or 'local_simulated_harness'.
     */
    public function getMode(): string;

    /**
     * Check if gateway is operating in local simulation mode.
     */
    public function isSimulated(): bool;

    /**
     * Check if gateway credentials are fully configured.
     */
    public function isConfigured(): bool;

    /**
     * Create a server-initiated gateway order.
     */
    public function createOrder(string $orderNumber, int $amount, string $currency, array $metadata = []): array;

    /**
     * Find order on the gateway by receipt / order number for provider-supported order reconciliation.
     * Returns gateway order entity array if found, null if not found.
     *
     * @param string $orderNumber
     * @return array|null
     */
    public function findOrderByReceipt(string $orderNumber): ?array;

    /**
     * Verify payment signature returned from browser callback.
     */
    public function verifyPaymentSignature(string $gatewayOrderId, string $paymentId, string $signature): bool;

    /**
     * Verify webhook signature header over the raw request body.
     */
    public function verifyWebhookSignature(string $rawPayload, string $signature): bool;

    /**
     * Fetch payment entity details from gateway to verify amount, currency, order_id, and captured status.
     */
    public function fetchPaymentDetails(string $paymentId): array;
}
