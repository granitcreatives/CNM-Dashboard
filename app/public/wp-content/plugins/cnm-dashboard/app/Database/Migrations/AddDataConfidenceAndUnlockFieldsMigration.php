<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration V6: Add Data Confidence and Unlock fields.
 */
class AddDataConfidenceAndUnlockFieldsMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '5.3.0';
    }

    /**
     * Run migration.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $table_readiness = $wpdb->prefix . 'cnm_readiness_states';
        $table_rank = $wpdb->prefix . 'cnm_rank_states';

        // Add columns to cnm_readiness_states
        $cols = [
            'rise_habits_component' => 'INT DEFAULT 0 AFTER consistency_component',
            'confidence_score'      => 'INT DEFAULT 0 AFTER rise_habits_component',
            'confidence_status'     => "VARCHAR(32) DEFAULT 'Collecting Data' AFTER confidence_score",
            'is_unlocked'            => 'TINYINT DEFAULT 0 AFTER confidence_status',
        ];
        foreach ($cols as $col => $definition) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_readiness} LIKE '{$col}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table_readiness} ADD COLUMN {$col} {$definition};");
            }
        }

        // Add columns to cnm_rank_states
        $rank_cols = [
            'predicted_rank_unlocked' => 'TINYINT DEFAULT 0 AFTER trajectory',
            'potential_rank_unlocked' => 'TINYINT DEFAULT 0 AFTER potential_tier',
        ];
        foreach ($rank_cols as $col => $definition) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_rank} LIKE '{$col}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table_rank} ADD COLUMN {$col} {$definition};");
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
        $table_readiness = $wpdb->prefix . 'cnm_readiness_states';
        $table_rank = $wpdb->prefix . 'cnm_rank_states';

        $cols = ['rise_habits_component', 'confidence_score', 'confidence_status', 'is_unlocked'];
        foreach ($cols as $col) {
            $wpdb->query("ALTER TABLE {$table_readiness} DROP COLUMN IF EXISTS {$col};");
        }

        $rank_cols = ['predicted_rank_unlocked', 'potential_rank_unlocked'];
        foreach ($rank_cols as $col) {
            $wpdb->query("ALTER TABLE {$table_rank} DROP COLUMN IF EXISTS {$col};");
        }
    }
}
