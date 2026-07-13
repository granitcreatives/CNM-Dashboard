<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration V7: Add Phase 7 Manual Test Fields.
 * Appends subject_id, topic_id, sub_topic_id, test_scope, and test_source to cnm_test_scores.
 */
class AddPhase7ManualTestFieldsMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '5.4.0';
    }

    /**
     * Run migration.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $table_scores = $wpdb->prefix . 'cnm_test_scores';

        $columns_to_add = [
            'subject_id'   => "INT DEFAULT NULL",
            'topic_id'     => "INT DEFAULT NULL",
            'sub_topic_id' => "INT DEFAULT NULL",
            'test_scope'   => "VARCHAR(30) DEFAULT NULL",
            'test_source'  => "VARCHAR(50) DEFAULT NULL"
        ];

        foreach ($columns_to_add as $colName => $colDef) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_scores} LIKE '{$colName}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table_scores} ADD COLUMN {$colName} {$colDef};");
            }
        }
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table_scores = $wpdb->prefix . 'cnm_test_scores';

        $wpdb->query("ALTER TABLE {$table_scores} 
            DROP COLUMN IF EXISTS subject_id,
            DROP COLUMN IF EXISTS topic_id,
            DROP COLUMN IF EXISTS sub_topic_id,
            DROP COLUMN IF EXISTS test_scope,
            DROP COLUMN IF EXISTS test_source;");
    }
}
