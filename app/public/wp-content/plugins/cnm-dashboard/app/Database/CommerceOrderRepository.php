<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use InvalidArgumentException;
use RuntimeException;

/**
 * Commerce Order Repository
 *
 * Manages database persistence, retrieval, status transitions, and named locking
 * for server-authoritative commerce orders.
 * Strictly verifies every database write and throws RuntimeException on failure.
 */
class CommerceOrderRepository {
    protected string $table;

    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'cnm_orders';
    }

    public function getTable(): string {
        return $this->table;
    }

    /**
     * Acquire a named MySQL transaction lock on a specific order.
     */
    public function withLock(int $orderId, callable $callback) {
        if ($orderId <= 0) {
            throw new InvalidArgumentException("Order ID must be positive for locking.");
        }

        global $wpdb;
        $lockName = "cnm_order_lock_{$orderId}";
        $acquired = (int) $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 10)", $lockName));

        if ($acquired !== 1) {
            throw new RuntimeException("Could not acquire lock for order {$orderId} within timeout.");
        }

        try {
            return $callback();
        } finally {
            $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
        }
    }

    /**
     * Acquire a named mutex lock on checkout action identity to serialize order initialization
     * and prevent concurrent duplicate internal or gateway orders.
     */
    public function withCheckoutLock(int $studentId, string $actionId, callable $callback) {
        $cleanActionId = trim($actionId);
        if ($studentId <= 0 || empty($cleanActionId)) {
            throw new InvalidArgumentException("Valid student ID and action ID are required for checkout locking.");
        }

        global $wpdb;
        $lockName = "cnm_chk_" . $studentId . "_" . substr(hash('sha256', $cleanActionId), 0, 32);
        $acquired = (int) $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 10)", $lockName));

        if ($acquired !== 1) {
            throw new RuntimeException("Could not acquire checkout serialization lock for action '{$cleanActionId}' within timeout.");
        }

        try {
            return $callback();
        } finally {
            $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
        }
    }

    /**
     * Create a new server-side order. Throws on failure.
     */
    public function createOrder(
        int $studentId,
        string $offerCode,
        string $productCode,
        int $amount,
        string $currency,
        string $gatewayProvider,
        ?string $gatewayOrderId = null,
        array $metadata = [],
        ?string $checkoutActionId = null
    ): array {
        if ($studentId <= 0) {
            throw new InvalidArgumentException("Invalid student ID.");
        }
        if (empty($offerCode) || empty($productCode)) {
            throw new InvalidArgumentException("Offer code and product code are required.");
        }
        if ($amount <= 0) {
            throw new InvalidArgumentException("Order amount must be greater than zero.");
        }

        global $wpdb;
        $now = current_time('mysql');
        $orderNumber = 'CNM-ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));

        $data = [
            'order_number'       => $orderNumber,
            'student_id'         => $studentId,
            'checkout_action_id' => !empty($checkoutActionId) ? trim($checkoutActionId) : null,
            'offer_code'         => $offerCode,
            'product_code'       => $productCode,
            'amount'             => $amount,
            'currency'           => strtoupper($currency),
            'gateway_provider'   => $gatewayProvider,
            'gateway_order_id'   => $gatewayOrderId,
            'payment_status'     => 'created',
            'admission_status'   => 'pending',
            'admission_error'    => null,
            'metadata_json'      => !empty($metadata) ? wp_json_encode($metadata) : null,
            'created_at'         => $now,
            'updated_at'         => $now,
        ];

        $inserted = $wpdb->insert($this->table, $data);
        if ($inserted === false) {
            throw new RuntimeException("Failed to persist order: " . $wpdb->last_error);
        }

        $orderId = (int) $wpdb->insert_id;
        $order = $this->findById($orderId);
        if (!$order) {
            throw new RuntimeException("Order created but could not be retrieved [ID {$orderId}].");
        }
        return $order;
    }

    /**
     * Find order by primary ID.
     */
    public function findById(int $id): ?array {
        if ($id <= 0) {
            return null;
        }

        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$this->table}` WHERE id = %d LIMIT 1", $id), ARRAY_A);
        return $row ?: null;
    }

    /**
     * Find order by unique order number.
     */
    public function findByOrderNumber(string $orderNumber): ?array {
        $clean = trim($orderNumber);
        if (empty($clean)) {
            return null;
        }

        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$this->table}` WHERE order_number = %s LIMIT 1", $clean), ARRAY_A);
        return $row ?: null;
    }

    /**
     * Find order by gateway order ID.
     */
    public function findByGatewayOrderId(string $gatewayOrderId): ?array {
        $clean = trim($gatewayOrderId);
        if (empty($clean)) {
            return null;
        }

        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$this->table}` WHERE gateway_order_id = %s LIMIT 1", $clean), ARRAY_A);
        return $row ?: null;
    }

    /**
     * Update order payment status and associated payment identifiers. Throws on DB failure.
     */
    public function updatePaymentStatus(
        int $id,
        string $status,
        ?string $gatewayPaymentId = null,
        ?string $signature = null
    ): bool {
        global $wpdb;
        $updates = [
            'payment_status' => $status,
            'updated_at'     => current_time('mysql'),
        ];
        if ($gatewayPaymentId !== null) {
            $updates['gateway_payment_id'] = $gatewayPaymentId;
        }
        if ($signature !== null) {
            $updates['gateway_signature'] = $signature;
        }

        $res = $wpdb->update($this->table, $updates, ['id' => $id]);
        if ($res === false) {
            throw new RuntimeException("Failed updating payment status for order {$id}: " . $wpdb->last_error);
        }
        return true;
    }

    /**
     * Update admission status and optional error notes. Throws on DB failure.
     */
    public function updateAdmissionStatus(int $id, string $status, ?string $error = null): bool {
        global $wpdb;
        $updates = [
            'admission_status' => $status,
            'admission_error'  => $error,
            'updated_at'       => current_time('mysql'),
        ];

        $res = $wpdb->update($this->table, $updates, ['id' => $id]);
        if ($res === false) {
            throw new RuntimeException("Failed updating admission status for order {$id}: " . $wpdb->last_error);
        }
        return true;
    }

    /**
     * Update gateway order ID. Throws on DB failure.
     */
    public function updateGatewayOrderId(int $id, string $gatewayOrderId): bool {
        global $wpdb;
        $res = $wpdb->update(
            $this->table,
            [
                'gateway_order_id' => $gatewayOrderId,
                'updated_at'       => current_time('mysql'),
            ],
            ['id' => $id]
        );
        if ($res === false) {
            throw new RuntimeException("Failed updating gateway order ID for order {$id}: " . $wpdb->last_error);
        }
        return true;
    }

    /**
     * Update order metadata JSON. Throws on DB failure.
     */
    public function updateMetadata(int $id, array $metadata): bool {
        global $wpdb;
        $res = $wpdb->update(
            $this->table,
            [
                'metadata_json' => wp_json_encode($metadata),
                'updated_at'    => current_time('mysql'),
            ],
            ['id' => $id]
        );
        if ($res === false) {
            throw new RuntimeException("Failed updating metadata for order {$id}: " . $wpdb->last_error);
        }
        return true;
    }

    /**
     * Find order by student ID and checkout action ID using direct indexed lookup.
     * Database-enforced uniqueness guarantees at most one matching record.
     *
     * @param int $studentId
     * @param string $actionId
     * @return array|null
     */
    public function findByCheckoutActionId(int $studentId, string $actionId): ?array {
        $cleanActionId = trim($actionId);
        if ($studentId <= 0 || empty($cleanActionId)) {
            return null;
        }

        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM `{$this->table}` WHERE student_id = %d AND checkout_action_id = %s LIMIT 1",
            $studentId,
            $cleanActionId
        ), ARRAY_A);

        return $row ?: null;
    }

    /**
     * List orders filtered by criteria.
     */
    public function listOrders(array $criteria = [], int $limit = 50, int $offset = 0): array {
        global $wpdb;
        $where = ['1=1'];
        $params = [];

        if (!empty($criteria['student_id'])) {
            $where[] = 'student_id = %d';
            $params[] = (int) $criteria['student_id'];
        }
        if (!empty($criteria['payment_status'])) {
            $where[] = 'payment_status = %s';
            $params[] = sanitize_text_field($criteria['payment_status']);
        }
        if (!empty($criteria['admission_status'])) {
            $where[] = 'admission_status = %s';
            $params[] = sanitize_text_field($criteria['admission_status']);
        }

        $whereClause = implode(' AND ', $where);
        $sql = "SELECT * FROM `{$this->table}` WHERE {$whereClause} ORDER BY created_at DESC LIMIT %d OFFSET %d";
        $params[] = $limit;
        $params[] = $offset;

        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A);
        return $rows ?: [];
    }
}
