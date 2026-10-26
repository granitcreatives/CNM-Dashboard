<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;

/**
 * Migration upgrading schema to 8.5.0:
 * Widens the learning ledger correlation_id column to VARCHAR(64).
 * 
 * Supports learning checkpoint correlation IDs (e.g. chk_att_*) and composite
 * UUID/action correlation tokens while strictly preserving all existing ledger rows.
 */
class AddWidenLearningLedgerCorrelationIdMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.5.0';
    }

    protected array $requiredTables = [
        'cnm_learning_ledger',
    ];

    protected array $requiredColumns = [
        'cnm_learning_ledger' => [
            'correlation_id',
        ],
    ];

    protected array $requiredColumnDefinitions = [
        'cnm_learning_ledger' => [
            'correlation_id' => [
                'type'     => 'varchar(64)',
                'nullable' => true,
            ],
        ],
    ];

    public function up(): void {
        $table = $this->prefix('cnm_learning_ledger');

        // 1. Capture pre-migration row count to ensure data preservation
        $rawCountBefore = $this->wpdb->get_var("SELECT COUNT(*) FROM `{$table}`");
        if ($rawCountBefore === null || !empty($this->wpdb->last_error)) {
            throw new MigrationSqlException("Database error counting rows on `{$table}` before migration: " . ($this->wpdb->last_error ?: 'Unknown query error'));
        }
        $countBefore = (int) $rawCountBefore;

        // 2. Inspect existing column definition
        $colCheck = $this->wpdb->get_results($this->wpdb->prepare(
            "SHOW COLUMNS FROM `{$table}` LIKE %s",
            'correlation_id'
        ), ARRAY_A);

        if ($colCheck === null && !empty($this->wpdb->last_error)) {
            throw new MigrationSqlException("Database error checking columns on `{$table}`: " . $this->wpdb->last_error);
        }

        if (empty($colCheck)) {
            // Column does not exist: add as VARCHAR(64) NULL
            $res = $this->executeSql("ALTER TABLE `{$table}` ADD COLUMN `correlation_id` VARCHAR(64) NULL AFTER `event_version`");
            if ($res === false) {
                throw new MigrationSqlException("Failed to add correlation_id column to `{$table}`: " . $this->wpdb->last_error);
            }
        } else {
            // Column exists: modify to VARCHAR(64) NULL if not already varchar(64)
            $currentType = strtolower($colCheck[0]['Type'] ?? '');
            if ($currentType !== 'varchar(64)') {
                $res = $this->executeSql("ALTER TABLE `{$table}` MODIFY COLUMN `correlation_id` VARCHAR(64) NULL");
                if ($res === false) {
                    throw new MigrationSqlException("Failed to widen correlation_id column to VARCHAR(64) on `{$table}`: " . $this->wpdb->last_error);
                }
            }
        }

        // 3. Clear WordPress internal wpdb column cache for this table
        $this->flushWpdbColMeta($table);

        // 4. Verify post-migration row preservation
        $rawCountAfter = $this->wpdb->get_var("SELECT COUNT(*) FROM `{$table}`");
        if ($rawCountAfter === null || !empty($this->wpdb->last_error)) {
            throw new MigrationSqlException("Database error verifying row count on `{$table}`: " . ($this->wpdb->last_error ?: 'Unknown query error'));
        }
        $countAfter = (int) $rawCountAfter;

        if ($countAfter !== $countBefore) {
            throw new MigrationSqlException(
                "Row count integrity failure on `{$table}`: Expected {$countBefore} rows, found {$countAfter} rows after migration."
            );
        }
    }

    /**
     * Evict WordPress $wpdb cached column metadata for a table to ensure
     * widened columns are immediately accepted by $wpdb->insert/update.
     */
    protected function flushWpdbColMeta(string $table): void {
        try {
            $ref = new \ReflectionProperty($this->wpdb, 'col_meta');
            $ref->setAccessible(true);
            $meta = $ref->getValue($this->wpdb);
            if (is_array($meta)) {
                unset($meta[strtolower($table)]);
                $ref->setValue($this->wpdb, $meta);
            }
        } catch (\Throwable $e) {
            // Best-effort cache eviction
        }
    }

    public function down(): void {
        $table = $this->prefix('cnm_learning_ledger');

        // Prevent data loss if any correlation_id exceeds 36 chars
        $rawLongCount = $this->wpdb->get_var("SELECT COUNT(*) FROM `{$table}` WHERE CHAR_LENGTH(correlation_id) > 36");
        if ($rawLongCount === null || !empty($this->wpdb->last_error)) {
            throw new MigrationSqlException(
                "Database error checking correlation_id length before rollback on `{$table}`: " . ($this->wpdb->last_error ?: 'Unknown query error')
            );
        }
        $longCount = (int) $rawLongCount;
        if ($longCount > 0) {
            throw new MigrationSqlException(
                "Cannot revert correlation_id widening on `{$table}`: {$longCount} rows contain correlation IDs longer than 36 characters."
            );
        }

        $this->executeSql("ALTER TABLE `{$table}` MODIFY COLUMN `correlation_id` CHAR(36) NULL");
    }
}
