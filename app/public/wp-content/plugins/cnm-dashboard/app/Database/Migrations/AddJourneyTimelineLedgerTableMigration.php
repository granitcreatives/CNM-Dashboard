<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration creating Journey Timeline (Learning Ledger) table.
 */
class AddJourneyTimelineLedgerTableMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '6.0.0';
    }

    /**
     * Run migration.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table_name = $wpdb->prefix . 'cnm_learning_ledger';

        $sql = "CREATE TABLE IF NOT EXISTS {$table_name} (
            event_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT UNSIGNED NOT NULL,
            event_type VARCHAR(64) NOT NULL,
            event_version SMALLINT UNSIGNED DEFAULT 1,
            correlation_id CHAR(36) NULL,
            category VARCHAR(32) NOT NULL,
            importance VARCHAR(16) NOT NULL DEFAULT 'low',
            title VARCHAR(255) NULL,
            subtitle VARCHAR(255) NULL,
            score DECIMAL(5, 2) DEFAULT 0.00,
            xp_earned INT DEFAULT 0,
            visibility TINYINT UNSIGNED NOT NULL DEFAULT 31,
            payload_json TEXT NOT NULL,
            metadata_json TEXT NULL,
            ai_summary TEXT NULL,
            ai_tags TEXT NULL,
            ai_sentiment VARCHAR(32) NULL,
            ai_confidence DECIMAL(4, 3) NULL,
            occurred_at DATETIME NOT NULL,
            is_deleted TINYINT DEFAULT 0,
            PRIMARY KEY (event_id, occurred_at),
            KEY idx_student_journey (student_id, importance, occurred_at),
            KEY idx_lookup_category (student_id, category, occurred_at),
            KEY idx_correlation (correlation_id),
            KEY idx_event_type (event_type),
            KEY idx_importance (importance),
            KEY idx_visibility (visibility)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table_name = $wpdb->prefix . 'cnm_learning_ledger';
        $wpdb->query("DROP TABLE IF EXISTS {$table_name}");
    }
}
