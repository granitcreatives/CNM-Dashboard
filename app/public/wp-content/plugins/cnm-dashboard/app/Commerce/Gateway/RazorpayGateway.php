<?php
declare(strict_types=1);

namespace CNM\Dashboard\Commerce\Gateway;

use CNM\Dashboard\Commerce\Exceptions\CommerceConfigurationException;
use InvalidArgumentException;
use RuntimeException;

/**
 * Razorpay Payment Gateway Integration
 *
 * Implements real Razorpay API integration with HTTP endpoints when credentials are provided,
 * and maintains an explicit local simulated test harness for automated offline testing.
 *
 * Explicitly separates:
 * - CNM_COMMERCE_KEY_ID: Public checkout key ID
 * - CNM_COMMERCE_KEY_SECRET: Private merchant key secret (API basic auth & browser callback HMAC)
 * - CNM_COMMERCE_WEBHOOK_SECRET: Dedicated webhook secret (raw payload HMAC verification)
 */
class RazorpayGateway implements PaymentGatewayInterface {
    public const PROVIDER_NAME = 'razorpay';
    public const API_BASE = 'https://api.razorpay.com/v1';

    protected ?string $keyId = null;
    protected ?string $keySecret = null;
    protected ?string $webhookSecret = null;
    protected bool $isSimulated = false;

    /**
     * In-memory simulated payment fixtures for offline test harness.
     */
    protected array $simulatedPayments = [];

    /**
     * In-memory simulated orders indexed by receipt for provider-supported order reconciliation.
     */
    protected array $simulatedOrdersByReceipt = [];

    public function __construct(
        ?string $keyId = null,
        ?string $keySecret = null,
        ?string $webhookSecret = null,
        bool $isSimulated = false
    ) {
        $this->keyId = $keyId;
        $this->keySecret = $keySecret;
        $this->webhookSecret = $webhookSecret;
        $this->isSimulated = $isSimulated;
    }

    public function getProviderName(): string {
        return self::PROVIDER_NAME;
    }

    public function isSimulated(): bool {
        return $this->isSimulated;
    }

    public function getMode(): string {
        return $this->isSimulated ? 'local_simulated_harness' : 'actual_api';
    }

    /**
     * Check if gateway credentials are fully configured.
     */
    public function isConfigured(): bool {
        try {
            $key = $this->getKeyId();
            $secret = $this->getKeySecret();
            return !empty($key) && !empty($secret);
        } catch (CommerceConfigurationException $e) {
            return false;
        }
    }

    /**
     * Resolve public Key ID. Fails closed if missing.
     */
    public function getKeyId(): string {
        if (!empty($this->keyId)) {
            return $this->keyId;
        }

        if (defined('CNM_COMMERCE_KEY_ID') && !empty(constant('CNM_COMMERCE_KEY_ID'))) {
            return (string) constant('CNM_COMMERCE_KEY_ID');
        }

        $env = getenv('CNM_COMMERCE_KEY_ID');
        if (!empty($env)) {
            return (string) $env;
        }

        throw new CommerceConfigurationException(
            "Razorpay Key ID is unconfigured. Define CNM_COMMERCE_KEY_ID in wp-config.php or environment."
        );
    }

    /**
     * Resolve private Key Secret. Fails closed if missing.
     */
    public function getKeySecret(): string {
        if (!empty($this->keySecret)) {
            return $this->keySecret;
        }

        if (defined('CNM_COMMERCE_KEY_SECRET') && !empty(constant('CNM_COMMERCE_KEY_SECRET'))) {
            return (string) constant('CNM_COMMERCE_KEY_SECRET');
        }

        // Backward compatibility fallback to CNM_COMMERCE_GATEWAY_SECRET
        if (defined('CNM_COMMERCE_GATEWAY_SECRET') && !empty(constant('CNM_COMMERCE_GATEWAY_SECRET'))) {
            return (string) constant('CNM_COMMERCE_GATEWAY_SECRET');
        }

        $env = getenv('CNM_COMMERCE_KEY_SECRET') ?: getenv('CNM_COMMERCE_GATEWAY_SECRET');
        if (!empty($env)) {
            return (string) $env;
        }

        throw new CommerceConfigurationException(
            "Razorpay Key Secret is unconfigured. Define CNM_COMMERCE_KEY_SECRET in wp-config.php or environment."
        );
    }

    /**
     * Resolve dedicated Webhook Secret. Fails closed if missing.
     */
    public function getWebhookSecret(): string {
        if (!empty($this->webhookSecret)) {
            return $this->webhookSecret;
        }

        if (defined('CNM_COMMERCE_WEBHOOK_SECRET') && !empty(constant('CNM_COMMERCE_WEBHOOK_SECRET'))) {
            return (string) constant('CNM_COMMERCE_WEBHOOK_SECRET');
        }

        $env = getenv('CNM_COMMERCE_WEBHOOK_SECRET');
        if (!empty($env)) {
            return (string) $env;
        }

        // In test simulation mode only, fallback to key secret if explicit webhook secret not set
        if ($this->isSimulated) {
            return $this->getKeySecret();
        }

        throw new CommerceConfigurationException(
            "Razorpay Webhook Secret is unconfigured. Define CNM_COMMERCE_WEBHOOK_SECRET in wp-config.php or environment."
        );
    }

    /**
     * Register a simulated payment response for local test harness.
     */
    public function registerSimulatedPayment(string $paymentId, array $details): void {
        $this->simulatedPayments[$paymentId] = $details;
    }

    /**
     * Register a simulated order fixture for provider-supported order reconciliation tests.
     */
    public function registerSimulatedOrder(string $orderNumber, array $details): void {
        $this->simulatedOrdersByReceipt[$orderNumber] = $details;
    }

    /**
     * Clear a registered simulated order fixture (e.g. to simulate order not found on gateway).
     */
    public function clearSimulatedOrder(string $orderNumber): void {
        unset($this->simulatedOrdersByReceipt[$orderNumber]);
    }

    /**
     * Create a server-initiated gateway order.
     */
    public function createOrder(string $orderNumber, int $amount, string $currency, array $metadata = []): array {
        if ($amount <= 0) {
            throw new InvalidArgumentException("Order amount must be positive.");
        }
        if (empty($currency)) {
            throw new InvalidArgumentException("Order currency must be provided.");
        }

        // In Local Simulation Mode: Generate deterministic traceable order reference without outbound network calls
        if ($this->isSimulated) {
            $orderDigest = substr(hash('sha256', $orderNumber . '_' . $amount . '_' . $currency), 0, 14);
            $gatewayOrderId = 'order_test_' . $orderDigest;

            $result = [
                'gateway_provider' => self::PROVIDER_NAME,
                'gateway_order_id' => $gatewayOrderId,
                'amount'           => $amount,
                'currency'         => strtoupper($currency),
                'key_id'           => $this->getKeyId(),
                'receipt'          => $orderNumber,
                'mode'             => 'local_simulated_harness',
            ];
            $this->simulatedOrdersByReceipt[$orderNumber] = $result;

            return $result;
        }

        // In Actual API Mode: Missing credentials must disable checkout, not silently simulate!
        if (!$this->isConfigured()) {
            throw new CommerceConfigurationException(
                "Payment gateway is not configured. Missing CNM_COMMERCE_KEY_ID or CNM_COMMERCE_KEY_SECRET."
            );
        }

        $url = self::API_BASE . '/orders';
        $body = [
            'amount'   => $amount,
            'currency' => strtoupper($currency),
            'receipt'  => $orderNumber,
            'notes'    => $metadata,
        ];

        $authHeader = 'Basic ' . base64_encode($this->getKeyId() . ':' . $this->getKeySecret());
        $response = wp_remote_post($url, [
            'timeout' => 15,
            'headers' => [
                'Authorization' => $authHeader,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode($body),
        ]);

        if (is_wp_error($response)) {
            throw new RuntimeException("Failed connecting to Razorpay API: " . $response->get_error_message());
        }

        $statusCode = wp_remote_retrieve_response_code($response);
        $resBody = json_decode(wp_remote_retrieve_body($response), true);

        if ($statusCode !== 200 || empty($resBody['id'])) {
            $err = $resBody['error']['description'] ?? 'Unknown Razorpay error';
            throw new RuntimeException("Razorpay API order creation failed [HTTP {$statusCode}]: {$err}");
        }

        return [
            'gateway_provider' => self::PROVIDER_NAME,
            'gateway_order_id' => $resBody['id'],
            'amount'           => (int) $resBody['amount'],
            'currency'         => $resBody['currency'],
            'key_id'           => $this->getKeyId(),
            'receipt'          => $resBody['receipt'] ?? $orderNumber,
            'mode'             => 'actual_api',
        ];
    }

    /**
     * Find order on the gateway by receipt / order number for provider-supported order reconciliation.
     * Paginates Razorpay `/orders` with `skip` across bounded pages (up to 10 pages × 50 orders = 500)
     * so busy days do not hit a count=20 cliff.
     *
     * @param string $orderNumber
     * @param int    $maxPages    Maximum pages to scan (default 10, bounded 1..20).
     * @param int    $pageSize    Orders per page (default 50, bounded 1..100).
     * @return array|null Gateway order entity array if found, null if not found
     */
    public function findOrderByReceipt(string $orderNumber, int $maxPages = 10, int $pageSize = 50): ?array {
        $cleanReceipt = trim($orderNumber);
        if (empty($cleanReceipt)) {
            return null;
        }

        // Local Simulation Mode: Check registered simulated orders by receipt
        if ($this->isSimulated) {
            if (isset($this->simulatedOrdersByReceipt[$cleanReceipt])) {
                $order = $this->simulatedOrdersByReceipt[$cleanReceipt];
                return [
                    'id'               => $order['gateway_order_id'] ?? ('order_test_' . substr(hash('sha256', $cleanReceipt), 0, 14)),
                    'gateway_order_id' => $order['gateway_order_id'] ?? ('order_test_' . substr(hash('sha256', $cleanReceipt), 0, 14)),
                    'amount'           => $order['amount'] ?? 499900,
                    'currency'         => $order['currency'] ?? 'INR',
                    'receipt'          => $cleanReceipt,
                    'status'           => 'created',
                    'key_id'           => $this->getKeyId(),
                    'mode'             => 'local_simulated_harness',
                ];
            }
            return null;
        }

        if (!$this->isConfigured()) {
            throw new CommerceConfigurationException("Cannot find order by receipt: Gateway credentials unconfigured.");
        }

        // Actual API Mode: Paginate Razorpay /orders endpoint with bounded skip window
        $boundedPages = max(1, min(20, $maxPages));
        $boundedCount = max(1, min(100, $pageSize));
        $authHeader = 'Basic ' . base64_encode($this->getKeyId() . ':' . $this->getKeySecret());

        for ($page = 0; $page < $boundedPages; $page++) {
            $skip = $page * $boundedCount;
            $url = add_query_arg([
                'count' => $boundedCount,
                'skip'  => $skip,
            ], self::API_BASE . '/orders');

            $response = wp_remote_get($url, [
                'timeout' => 15,
                'headers' => [
                    'Authorization' => $authHeader,
                ],
            ]);

            if (is_wp_error($response)) {
                throw new RuntimeException("Failed fetching orders from Razorpay: " . $response->get_error_message());
            }

            $statusCode = wp_remote_retrieve_response_code($response);
            $resBody = json_decode(wp_remote_retrieve_body($response), true);

            if ($statusCode !== 200 || !is_array($resBody) || !isset($resBody['items']) || !is_array($resBody['items'])) {
                $err = $resBody['error']['description'] ?? 'Orders fetch error';
                throw new RuntimeException("Razorpay order search failed [HTTP {$statusCode}]: {$err}");
            }

            foreach ($resBody['items'] as $item) {
                if (($item['receipt'] ?? '') === $cleanReceipt) {
                    return [
                        'id'               => $item['id'],
                        'gateway_order_id' => $item['id'],
                        'amount'           => (int) $item['amount'],
                        'currency'         => $item['currency'],
                        'receipt'          => $item['receipt'],
                        'status'           => $item['status'],
                        'key_id'           => $this->getKeyId(),
                        'mode'             => 'actual_api',
                    ];
                }
            }

            // Reached end of Razorpay order collection
            if (count($resBody['items']) < $boundedCount) {
                break;
            }
        }

        return null;
    }

    /**
     * Verify payment signature returned from browser callback.
     * Requires HMAC-SHA256(gateway_order_id + '|' + payment_id, key_secret) === signature.
     */
    public function verifyPaymentSignature(string $gatewayOrderId, string $paymentId, string $signature): bool {
        if (empty($gatewayOrderId) || empty($paymentId) || empty($signature)) {
            return false;
        }

        $secret = $this->getKeySecret();
        $payload = $gatewayOrderId . '|' . $paymentId;
        $expectedSignature = hash_hmac('sha256', $payload, $secret);

        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Verify webhook signature header over the raw request body using the dedicated webhook secret.
     */
    public function verifyWebhookSignature(string $rawPayload, string $signature): bool {
        if (empty($rawPayload) || empty($signature)) {
            return false;
        }

        $secret = $this->getWebhookSecret();
        $expectedSignature = hash_hmac('sha256', $rawPayload, $secret);

        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Fetch payment details from gateway to verify payment belongs to order, matches amount, currency and captured status.
     */
    public function fetchPaymentDetails(string $paymentId): array {
        if (empty($paymentId)) {
            throw new InvalidArgumentException("Payment ID must not be empty.");
        }

        // Local Simulation Mode: Check registered fixtures or return simulated captured payment
        if ($this->isSimulated) {
            if (isset($this->simulatedPayments[$paymentId])) {
                return $this->simulatedPayments[$paymentId];
            }
            return [
                'id'       => $paymentId,
                'status'   => 'captured',
                'captured' => true,
            ];
        }

        if (!$this->isConfigured()) {
            throw new CommerceConfigurationException("Cannot fetch payment details: Gateway credentials unconfigured.");
        }

        // Actual API Mode: Fetch from Razorpay API
        $url = self::API_BASE . '/payments/' . urlencode($paymentId);
        $authHeader = 'Basic ' . base64_encode($this->getKeyId() . ':' . $this->getKeySecret());

        $response = wp_remote_get($url, [
            'timeout' => 15,
            'headers' => [
                'Authorization' => $authHeader,
            ],
        ]);

        if (is_wp_error($response)) {
            throw new RuntimeException("Failed fetching payment from Razorpay: " . $response->get_error_message());
        }

        $statusCode = wp_remote_retrieve_response_code($response);
        $resBody = json_decode(wp_remote_retrieve_body($response), true);

        if ($statusCode !== 200 || !is_array($resBody)) {
            $err = $resBody['error']['description'] ?? 'Payment fetch error';
            throw new RuntimeException("Razorpay payment fetch failed [HTTP {$statusCode}]: {$err}");
        }

        return $resBody;
    }

    /**
     * Create a full or partial refund for a captured Razorpay payment.
     * Fails closed with CommerceConfigurationException when unconfigured in actual API mode.
     *
     * @param string $paymentId   Razorpay payment ID (e.g., pay_xxx).
     * @param int    $amountPaise Refund amount in paise (> 0).
     * @param array  $notes       Optional associative audit notes.
     * @return array Refund entity response.
     */
    public function createRefund(string $paymentId, int $amountPaise, array $notes = []): array {
        $cleanPaymentId = trim($paymentId);
        if ($cleanPaymentId === '') {
            throw new InvalidArgumentException("Payment ID is required to issue a refund.");
        }
        if ($amountPaise <= 0) {
            throw new InvalidArgumentException("Refund amount in paise must be positive.");
        }

        if ($this->isSimulated) {
            $refundDigest = substr(hash('sha256', $cleanPaymentId . '_' . $amountPaise), 0, 14);
            return [
                'id'         => 'rfnd_test_' . $refundDigest,
                'entity'     => 'refund',
                'payment_id' => $cleanPaymentId,
                'amount'     => $amountPaise,
                'currency'   => 'INR',
                'status'     => 'processed',
                'notes'      => $notes,
                'mode'       => 'local_simulated_harness',
            ];
        }

        if (!$this->isConfigured()) {
            throw new CommerceConfigurationException(
                "Cannot initiate refund: Razorpay gateway credentials are not configured."
            );
        }

        $url = self::API_BASE . '/payments/' . rawurlencode($cleanPaymentId) . '/refund';
        $authHeader = 'Basic ' . base64_encode($this->getKeyId() . ':' . $this->getKeySecret());
        $body = [
            'amount' => $amountPaise,
            'notes'  => $notes,
        ];

        $response = wp_remote_post($url, [
            'timeout' => 15,
            'headers' => [
                'Authorization' => $authHeader,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode($body),
        ]);

        if (is_wp_error($response)) {
            throw new RuntimeException("Failed connecting to Razorpay Refund API: " . $response->get_error_message());
        }

        $statusCode = wp_remote_retrieve_response_code($response);
        $resBody = json_decode(wp_remote_retrieve_body($response), true);

        if (($statusCode !== 200 && $statusCode !== 201) || !is_array($resBody) || empty($resBody['id'])) {
            $err = $resBody['error']['description'] ?? 'Unknown Razorpay refund error';
            throw new RuntimeException("Razorpay refund creation failed [HTTP {$statusCode}]: {$err}");
        }

        return [
            'id'         => (string) $resBody['id'],
            'entity'     => 'refund',
            'payment_id' => (string) ($resBody['payment_id'] ?? $cleanPaymentId),
            'amount'     => (int) ($resBody['amount'] ?? $amountPaise),
            'currency'   => (string) ($resBody['currency'] ?? 'INR'),
            'status'     => (string) ($resBody['status'] ?? 'processed'),
            'notes'      => $resBody['notes'] ?? $notes,
            'mode'       => 'actual_api',
        ];
    }
}
