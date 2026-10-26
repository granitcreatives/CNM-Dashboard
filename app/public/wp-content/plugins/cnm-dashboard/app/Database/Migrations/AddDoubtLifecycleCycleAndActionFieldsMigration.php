<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;

/**
 * Migration upgrading schema to 8.7.0:
 * Introduces cycle counters (resolution_count, reopen_count) and last_action_id to wp_cnm_doubts,
 * and creates wp_cnm_doubt_action_receipts table for immutable lifecycle action persistence.
 */
class AddDoubtLifecycleCycleAndActionFieldsMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.7.0';
    }

    protected array $requiredTables = [
        'cnm_doubts',
        'cnm_doubt_replies',
        'cnm_doubt_action_receipts',
    ];

    protected array $requiredColumns = [
        'cnm_doubts' => [
            'resolution_count',
            'reopen_count',
            'last_action_id',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_doubt_action_receipts' => [
            'PRIMARY',
            'uq_action_id',
            'idx_receipt_doubt_actor',
            'idx_receipt_operation',
        ],
    ];

    public function up(): void {
        $tableDoubts = $this->prefix('cnm_doubts');
        $tableReceipts = $this->prefix('cnm_doubt_action_receipts');
        $charsetCollate = $this->wpdb->get_charset_collate();

        // 1. Add resolution_count to cnm_doubts if not exists
        $col1 = $this->wpdb->get_results($this->wpdb->prepare("SHOW COLUMNS FROM `{$tableDoubts}` LIKE %s", 'resolution_count'));
        if ($col1 === null && !empty($this->wpdb->last_error)) {
            throw new MigrationSqlException("Database error checking resolution_count on {$tableDoubts}: " . $this->wpdb->last_error);
        }
        if (empty($col1)) {
            $res = $this->executeSql("ALTER TABLE `{$tableDoubts}` ADD COLUMN `resolution_count` int(10) unsigned NOT NULL DEFAULT 0 AFTER `replies_count`");
            if ($res === false) {
                throw new MigrationSqlException("Failed to add resolution_count to {$tableDoubts}: " . $this->wpdb->last_error);
            }
        }

        // 2. Add reopen_count to cnm_doubts if not exists
        $col2 = $this->wpdb->get_results($this->wpdb->prepare("SHOW COLUMNS FROM `{$tableDoubts}` LIKE %s", 'reopen_count'));
        if ($col2 === null && !empty($this->wpdb->last_error)) {
            throw new MigrationSqlException("Database error checking reopen_count on {$tableDoubts}: " . $this->wpdb->last_error);
        }
        if (empty($col2)) {
            $res = $this->executeSql("ALTER TABLE `{$tableDoubts}` ADD COLUMN `reopen_count` int(10) unsigned NOT NULL DEFAULT 0 AFTER `resolution_count`");
            if ($res === false) {
                throw new MigrationSqlException("Failed to add reopen_count to {$tableDoubts}: " . $this->wpdb->last_error);
            }
        }

        // 3. Add last_action_id to cnm_doubts if not exists
        $col3 = $this->wpdb->get_results($this->wpdb->prepare("SHOW COLUMNS FROM `{$tableDoubts}` LIKE %s", 'last_action_id'));
        if ($col3 === null && !empty($this->wpdb->last_error)) {
            throw new MigrationSqlException("Database error checking last_action_id on {$tableDoubts}: " . $this->wpdb->last_error);
        }
        if (empty($col3)) {
            $res = $this->executeSql("ALTER TABLE `{$tableDoubts}` ADD COLUMN `last_action_id` varchar(64) DEFAULT NULL AFTER `action_id`");
            if ($res === false) {
                throw new MigrationSqlException("Failed to add last_action_id to {$tableDoubts}: " . $this->wpdb->last_error);
            }
        }

        // 4. Create cnm_doubt_action_receipts table
        $sqlReceipts = "CREATE TABLE IF NOT EXISTS `{$tableReceipts}` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `action_id` varchar(64) NOT NULL,
            `actor_id` bigint(20) unsigned NOT NULL,
            `doubt_id` bigint(20) unsigned NOT NULL,
            `operation` varchar(32) NOT NULL,
            `payload_json` longtext NOT NULL,
            `created_at` datetime NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_action_id` (`action_id`),
            KEY `idx_receipt_doubt_actor` (`doubt_id`, `actor_id`),
            KEY `idx_receipt_operation` (`operation`)
        ) {$charsetCollate};";

        $resReceipts = $this->executeSql($sqlReceipts);
        if ($resReceipts === false) {
            throw new MigrationSqlException("Failed to create `{$tableReceipts}`: " . $this->wpdb->last_error);
        }

        $this->flushWpdbColMeta($tableDoubts);
        $this->flushWpdbColMeta($tableReceipts);
    }

    public function down(): void {
        $tableDoubts = $this->prefix('cnm_doubts');
        $tableReceipts = $this->prefix('cnm_doubt_action_receipts');

        $this->executeSql("DROP TABLE IF EXISTS `{$tableReceipts}`");

        $col1 = $this->wpdb->get_results($this->wpdb->prepare("SHOW COLUMNS FROM `{$tableDoubts}` LIKE %s", 'resolution_count'));
        if (!empty($col1)) {
            $this->executeSql("ALTER TABLE `{$tableDoubts}` DROP COLUMN `resolution_count`");
        }
        $col2 = $this->wpdb->get_results($this->wpdb->prepare("SHOW COLUMNS FROM `{$tableDoubts}` LIKE %s", 'reopen_count'));
        if (!empty($col2)) {
            $this->executeSql("ALTER TABLE `{$tableDoubts}` DROP COLUMN `reopen_count`");
        }
        $col3 = $this->wpdb->get_results($this->wpdb->prepare("SHOW COLUMNS FROM `{$tableDoubts}` LIKE %s", 'last_action_id'));
        if (!empty($col3)) {
            $this->executeSql("ALTER TABLE `{$tableDoubts}` DROP COLUMN `last_action_id`");
        }

        $this->flushWpdbColMeta($tableDoubts);
        $this->flushWpdbColMeta($tableReceipts);
    }

    protected function flushWpdbColMeta(string $table): void {
        try {
            $ref = new \ReflectionProperty($this->wpdb, 'col_meta');
            $ref->setAccessible(true);
            $colMeta = $ref->getValue($this->wpdb);
            if (is_array($colMeta) && isset($colMeta[$table])) {
                unset($colMeta[$table]);
                $ref->setValue($this->wpdb, $colMeta);
            }
        } catch (\Throwable $e) {
            // Ignore reflection issues
        }
    }
}
