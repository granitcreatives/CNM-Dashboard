<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;

/**
 * Migration upgrading schema to 8.3.0:
 * Adds wp_cnm_orders table for server-authoritative commerce and admissions.
 */
class AddCommerceOrdersTablesMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.3.0';
    }

    protected array $requiredTables = [
        'cnm_orders',
    ];

    protected array $requiredIndexes = [
        'cnm_orders' => [
            'PRIMARY',
            'uq_order_number',
            'uq_student_checkout_action',
            'idx_student_id',
            'idx_gateway_order_id',
            'idx_payment_status',
            'idx_admission_status',
        ],
    ];

    public function up(): void {
        $tableOrders = $this->prefix('cnm_orders');
        $charsetCollate = $this->wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS `{$tableOrders}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `order_number` varchar(64) NOT NULL,
            `student_id` bigint(20) unsigned NOT NULL,
            `checkout_action_id` varchar(128) DEFAULT NULL,
            `offer_code` varchar(64) NOT NULL,
            `product_code` varchar(32) NOT NULL,
            `amount` int(10) unsigned NOT NULL,
            `currency` char(3) NOT NULL DEFAULT 'INR',
            `gateway_provider` varchar(32) NOT NULL DEFAULT 'razorpay',
            `gateway_order_id` varchar(128) DEFAULT NULL,
            `gateway_payment_id` varchar(128) DEFAULT NULL,
            `gateway_signature` varchar(255) DEFAULT NULL,
            `payment_status` varchar(32) NOT NULL DEFAULT 'created',
            `admission_status` varchar(32) NOT NULL DEFAULT 'pending',
            `admission_error` text DEFAULT NULL,
            `metadata_json` longtext DEFAULT NULL,
            `created_at` datetime NOT NULL,
            `updated_at` datetime NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_order_number` (`order_number`),
            UNIQUE KEY `uq_student_checkout_action` (`student_id`, `checkout_action_id`),
            KEY `idx_student_id` (`student_id`),
            KEY `idx_gateway_order_id` (`gateway_order_id`),
            KEY `idx_payment_status` (`payment_status`),
            KEY `idx_admission_status` (`admission_status`)
        ) {$charsetCollate};";

        $res = $this->wpdb->query($sql);
        if ($res === false) {
            throw new MigrationSqlException("Failed creating table {$tableOrders}: " . $this->wpdb->last_error);
        }
    }

    public function down(): void {
        $tableOrders = $this->prefix('cnm_orders');
        $this->wpdb->query("DROP TABLE IF EXISTS `{$tableOrders}`");
    }
}
