<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration V8: Add Phase 8 Refocus Timer fields (planned_duration_seconds, self_rating)
 */
class AddPhase8RefocusTimerFieldsMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '5.5.0';
    }

    /**
     * Run migration.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $table_focus = $wpdb->prefix . 'cnm_focus_sessions';

        $columns_to_add = [
            'planned_duration_seconds' => "INT(11) DEFAULT 0 NOT NULL",
            'self_rating'              => "INT(11) DEFAULT 5 NOT NULL"
        ];

        foreach ($columns_to_add as $colName => $colDef) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_focus} LIKE '{$colName}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table_focus} ADD COLUMN {$colName} {$colDef};");
            }
        }
    }

    /**
     * Reverse migration.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table_focus = $wpdb->prefix . 'cnm_focus_sessions';

        $columns_to_remove = ['planned_duration_seconds', 'self_rating'];

        foreach ($columns_to_remove as $colName) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_focus} LIKE '{$colName}'");
            if ($row) {
                $wpdb->query("ALTER TABLE {$table_focus} DROP COLUMN {$colName};");
            }
        }
    }
}
