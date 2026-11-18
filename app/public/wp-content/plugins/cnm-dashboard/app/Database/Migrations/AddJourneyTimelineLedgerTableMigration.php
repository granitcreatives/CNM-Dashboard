<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration creating Journey Timeline (Learning Ledger) table.
 */
class AddJourneyTimelineLedgerTableMigration extends AbstractMigration {
    protected array $requiredTables = [
        'cnm_learning_ledger'
    ];

    public function getVersion(): string {
        return '6.0.0';
    }

    public function up(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table_name = $this->prefix('cnm_learning_ledger');

        $correlationIdType = 'CHAR(36)';
        if ($this->hasTable('cnm_learning_ledger')) {
            $colCheck = $this->wpdb->get_results(
                $this->wpdb->prepare("SHOW COLUMNS FROM `{$table_name}` LIKE %s", 'correlation_id'),
                ARRAY_A
            );
            if (!empty($colCheck[0]['Type']) && strtolower((string) $colCheck[0]['Type']) === 'varchar(64)') {
                $correlationIdType = 'VARCHAR(64)';
            }
        }

        $sql = "CREATE TABLE {$table_name} (
            event_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT UNSIGNED NOT NULL,
            event_type VARCHAR(64) NOT NULL,
            event_version SMALLINT UNSIGNED DEFAULT 1,
            correlation_id {$correlationIdType} NULL,
            category VARCHAR(32) NOT NULL,
            importance VARCHAR(16) NOT NULL DEFAULT 'low',
            title VARCHAR(255) NULL,
            subtitle VARCHAR(255) NULL,
            score DECIMAL(5,2) DEFAULT 0.00,
            xp_earned INT DEFAULT 0,
            visibility TINYINT UNSIGNED NOT NULL DEFAULT 31,
            payload_json TEXT NOT NULL,
            metadata_json TEXT NULL,
            ai_summary TEXT NULL,
            ai_tags TEXT NULL,
            ai_sentiment VARCHAR(32) NULL,
            ai_confidence DECIMAL(4,3) NULL,
            occurred_at DATETIME NOT NULL,
            is_deleted TINYINT DEFAULT 0,
            PRIMARY KEY  (event_id, occurred_at),
            KEY idx_student_journey (student_id, importance, occurred_at),
            KEY idx_lookup_category (student_id, category, occurred_at),
            KEY idx_correlation (correlation_id),
            KEY idx_event_type (event_type),
            KEY idx_importance (importance),
            KEY idx_visibility (visibility)
        ) {$charset_collate};";

        $this->executeDelta($sql);
    }

    public function down(): void {
        $table_name = $this->prefix('cnm_learning_ledger');
        if ($this->hasTable('cnm_learning_ledger')) {
            $rowCount = (int) $this->wpdb->get_var("SELECT COUNT(*) FROM `{$table_name}`");
            if ($rowCount > 0) {
                throw new \RuntimeException(
                    "Refusing to execute destructive migration down() on {$table_name}: "
                    . "table contains {$rowCount} student record(s). Never run migration down() against live student records."
                );
            }
        }
        $this->executeSql("DROP TABLE IF EXISTS {$table_name};");
    }
}
