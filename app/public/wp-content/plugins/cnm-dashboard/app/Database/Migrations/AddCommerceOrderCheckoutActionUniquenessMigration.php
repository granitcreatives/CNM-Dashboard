<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;

/**
 * Migration upgrading schema to 8.4.0:
 * Enforces database-level checkout action uniqueness on wp_cnm_orders:
 * Adds checkout_action_id column and UNIQUE KEY uq_student_checkout_action (student_id, checkout_action_id).
 *
 * Backfills existing checkout_action_id values from metadata_json and audits
 * for duplicates before applying the unique index, failing closed if conflicts exist.
 */
class AddCommerceOrderCheckoutActionUniquenessMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.4.0';
    }

    protected array $requiredTables = [
        'cnm_orders',
    ];

    protected array $requiredIndexes = [
        'cnm_orders' => [
            'uq_student_checkout_action',
        ],
    ];

    protected array $requiredIndexDefinitions = [
        'cnm_orders' => [
            'uq_student_checkout_action' => [
                'unique'  => true,
                'columns' => ['student_id', 'checkout_action_id'],
            ],
        ],
    ];

    public function up(): void {
        $table = $this->prefix('cnm_orders');

        // 1. Add checkout_action_id column if not exists
        $colCheck = $this->wpdb->get_results($this->wpdb->prepare(
            "SHOW COLUMNS FROM `{$table}` LIKE %s",
            'checkout_action_id'
        ));

        if ($colCheck === null && !empty($this->wpdb->last_error)) {
            throw new MigrationSqlException("Database error checking columns on {$table}: " . $this->wpdb->last_error);
        }

        if (empty($colCheck)) {
            $resCol = $this->wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `checkout_action_id` varchar(128) DEFAULT NULL AFTER `student_id`");
            if ($resCol === false) {
                throw new MigrationSqlException("Failed to add checkout_action_id column to {$table}: " . $this->wpdb->last_error);
            }
        }

        // 2. Backfill checkout_action_id from metadata_json for existing orders
        $rowsWithMeta = $this->wpdb->get_results(
            "SELECT id, metadata_json FROM `{$table}` WHERE checkout_action_id IS NULL AND metadata_json IS NOT NULL",
            ARRAY_A
        );

        if ($rowsWithMeta === null && !empty($this->wpdb->last_error)) {
            throw new MigrationSqlException("Database error reading metadata for backfill on {$table}: " . $this->wpdb->last_error);
        }

        if (!empty($rowsWithMeta)) {
            foreach ($rowsWithMeta as $row) {
                $meta = json_decode((string)$row['metadata_json'], true);
                if (!empty($meta['checkout_action_id'])) {
                    $updRes = $this->wpdb->update(
                        $table,
                        ['checkout_action_id' => sanitize_text_field((string)$meta['checkout_action_id'])],
                        ['id' => (int)$row['id']]
                    );
                    if ($updRes === false) {
                        throw new MigrationSqlException("Failed to backfill checkout_action_id for order #{$row['id']}: " . $this->wpdb->last_error);
                    }
                }
            }
        }

        // Verify existing metadata action IDs were successfully backfilled before completing migration
        $verifyQuery = "SELECT id, metadata_json, checkout_action_id FROM `{$table}` WHERE metadata_json IS NOT NULL";
        $allRowsWithMeta = $this->wpdb->get_results($verifyQuery, ARRAY_A);
        if ($allRowsWithMeta === null && !empty($this->wpdb->last_error)) {
            throw new MigrationSqlException("Database error verifying backfill on {$table}: " . $this->wpdb->last_error, $verifyQuery);
        }
        if (!empty($allRowsWithMeta)) {
            foreach ($allRowsWithMeta as $checkRow) {
                $m = json_decode((string)$checkRow['metadata_json'], true);
                if (!empty($m['checkout_action_id'])) {
                    $expectedAction = sanitize_text_field((string)$m['checkout_action_id']);
                    if ($checkRow['checkout_action_id'] !== $expectedAction) {
                        throw new MigrationSqlException(
                            "Incomplete backfill: Order #{$checkRow['id']} contains metadata checkout_action_id '{$expectedAction}' but column has '{$checkRow['checkout_action_id']}'.",
                            $verifyQuery
                        );
                    }
                }
            }
        }

        // 3. Detect any existing duplicates before applying unique constraint (fail closed)
        $dupQuery = "SELECT student_id, checkout_action_id, COUNT(*) as cnt, GROUP_CONCAT(id ORDER BY id ASC) as order_ids
                     FROM `{$table}`
                     WHERE checkout_action_id IS NOT NULL AND checkout_action_id != ''
                     GROUP BY student_id, checkout_action_id
                     HAVING cnt > 1";

        $duplicates = $this->wpdb->get_results($dupQuery, ARRAY_A);
        if ($duplicates === null && !empty($this->wpdb->last_error)) {
            throw new MigrationSqlException("Database error auditing duplicate action IDs on {$table}: " . $this->wpdb->last_error, $dupQuery);
        }
        if (!empty($duplicates)) {
            $details = [];
            foreach ($duplicates as $d) {
                $details[] = "Student #{$d['student_id']}, Action ID '{$d['checkout_action_id']}' ({$d['cnt']} rows: IDs {$d['order_ids']})";
            }
            throw new MigrationSqlException(
                "Cannot apply unique index 'uq_student_checkout_action' on `{$table}`: Found duplicate groups:\n" .
                implode("\n", $details) . "\nDuplicate orders must be audited explicitly before migration.",
                $dupQuery
            );
        }

        // 4. Add unique index if not already present
        $this->addIndexIfNotExists(
            'cnm_orders',
            'uq_student_checkout_action',
            'UNIQUE',
            '(`student_id`, `checkout_action_id`)'
        );
    }

    public function down(): void {
        $this->dropIndexIfExists('cnm_orders', 'uq_student_checkout_action');
    }
}
