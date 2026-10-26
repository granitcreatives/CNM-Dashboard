<?php
declare(strict_types=1);

namespace CNM\Dashboard\Commerce\Gateway;

use InvalidArgumentException;
use RuntimeException;

/**
 * Razorpay Test Gateway (Local Simulation Test Harness)
 *
 * Explicitly designated as a local simulated test harness for CI/CD and offline testing.
 * It inherits from RazorpayGateway with $isSimulated = true.
 *
 * Deterministic Payment Simulation:
 * - Verifies HMAC-SHA256 signatures strictly using fixture secrets (no magic prefixes).
 * - Requires explicitly configured payment fixtures bound to exact gateway order, payment ID,
 *   amount, currency, and captured status.
 * - Unknown payments fail closed; never infers captured payment from database orders.
 *
 * For live test-mode or production API communication with https://api.razorpay.com/v1,
 * use RazorpayGateway directly with valid merchant credentials.
 */
class RazorpayTestGateway extends RazorpayGateway {
    public const FIXTURE_KEY_ID = 'rzp_test_controlled_fixture';
    public const FIXTURE_KEY_SECRET = 'rzp_secret_controlled_fixture';
    public const FIXTURE_WEBHOOK_SECRET = 'whsec_test_controlled_fixture';
    public const FIXTURE_OPTION_KEY = 'cnm_commerce_simulated_payment_fixtures';

    public function __construct(
        ?string $keyId = null,
        ?string $keySecret = null,
        ?string $webhookSecret = null
    ) {
        parent::__construct(
            $keyId ?: self::FIXTURE_KEY_ID,
            $keySecret ?: self::FIXTURE_KEY_SECRET,
            $webhookSecret ?: self::FIXTURE_WEBHOOK_SECRET,
            true
        );
    }

    /**
     * Statically or dynamically configure a payment fixture bound to its exact gateway order,
     * payment ID, amount, currency, and status.
     * Persisted so cross-request REST calls (like verify-browser-callback) resolve the exact fixture.
     */
    public static function configureFixture(array $fixture): void {
        $paymentId = trim((string)($fixture['id'] ?? $fixture['payment_id'] ?? ''));
        if ($paymentId === '') {
            throw new InvalidArgumentException("Payment fixture must have an 'id'.");
        }
        $fixtures = get_option(self::FIXTURE_OPTION_KEY, []);
        if (!is_array($fixtures)) {
            $fixtures = [];
        }
        $fixtures[$paymentId] = [
            'id'       => $paymentId,
            'order_id' => (string)($fixture['order_id'] ?? $fixture['gateway_order_id'] ?? ''),
            'amount'   => (int)($fixture['amount'] ?? 0),
            'currency' => strtoupper((string)($fixture['currency'] ?? 'INR')),
            'status'   => (string)($fixture['status'] ?? 'captured'),
            'captured' => (bool)($fixture['captured'] ?? true),
        ];
        update_option(self::FIXTURE_OPTION_KEY, $fixtures, false);
    }

    /**
     * Clear all configured payment fixtures.
     */
    public static function clearFixtures(): void {
        delete_option(self::FIXTURE_OPTION_KEY);
    }

    /**
     * Register a simulated payment fixture in-memory and persistent storage.
     */
    public function registerSimulatedPayment(string $paymentId, array $details): void {
        parent::registerSimulatedPayment($paymentId, $details);
        self::configureFixture(array_merge($details, ['id' => $paymentId]));
    }

    /**
     * Override createOrder to bind an explicit deterministic payment fixture to the created gateway order.
     */
    public function createOrder(string $orderNumber, int $amount, string $currency, array $metadata = []): array {
        $result = parent::createOrder($orderNumber, $amount, $currency, $metadata);

        if ($this->isSimulated && !empty($result['gateway_order_id'])) {
            $gwOrderId = $result['gateway_order_id'];
            $paymentId = 'pay_sim_' . substr(hash('sha256', $gwOrderId), 0, 14);
            $fixture = [
                'id'       => $paymentId,
                'order_id' => $gwOrderId,
                'amount'   => $amount,
                'currency' => strtoupper($currency),
                'status'   => 'captured',
                'captured' => true,
            ];
            $this->registerSimulatedPayment($paymentId, $fixture);
            $result['simulated_payment_id'] = $paymentId;
            $result['simulated_signature'] = hash_hmac('sha256', $gwOrderId . '|' . $paymentId, $this->getKeySecret());
        }

        return $result;
    }

    /**
     * Verify payment signature using strict HMAC-SHA256 with fixture secrets.
     * No magic string or prefix shortcuts allowed.
     */
    public function verifyPaymentSignature(string $gatewayOrderId, string $paymentId, string $signature): bool {
        // Enforces exact HMAC verification via parent implementation using key secret
        return parent::verifyPaymentSignature($gatewayOrderId, $paymentId, $signature);
    }

    /**
     * Fetch payment details from explicitly configured payment fixtures.
     * Fails closed on unknown payments; never infers captured payment from database orders.
     *
     * @param string $paymentId
     * @return array
     * @throws RuntimeException If payment fixture is unknown / not configured
     */
    public function fetchPaymentDetails(string $paymentId): array {
        if ($this->isSimulated) {
            // 1. Check in-memory fixtures
            if (isset($this->simulatedPayments[$paymentId])) {
                return $this->simulatedPayments[$paymentId];
            }

            // 2. Check persistent configured fixtures
            $fixtures = get_option(self::FIXTURE_OPTION_KEY, []);
            if (is_array($fixtures) && isset($fixtures[$paymentId])) {
                return $fixtures[$paymentId];
            }

            // Fail closed: Unknown payments are strictly rejected; never infer from DB!
            throw new RuntimeException(
                "Payment verification failed: Unknown payment fixture '{$paymentId}'. Explicitly configured payment fixture is required."
            );
        }

        return parent::fetchPaymentDetails($paymentId);
    }
}
