<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration adding mission_source, source_reference_type, source_reference_id, and mission_set_number to daily missions tables.
 */
class AddMissionTraceabilityFieldsMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '5.6.0';
    }

    /**
     * Run migration.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $table_missions = $wpdb->prefix . 'cnm_daily_missions';
        $table_history = $wpdb->prefix . 'cnm_daily_missions_history';

        $columns = [
            'mission_source' => 'varchar(100) DEFAULT NULL',
            'source_reference_type' => 'varchar(100) DEFAULT NULL',
            'source_reference_id' => 'varchar(100) DEFAULT NULL',
            'mission_set_number' => 'tinyint(4) DEFAULT 1 NOT NULL'
        ];

        // Alter active daily missions table
        foreach ($columns as $col => $def) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_missions} LIKE '{$col}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table_missions} ADD COLUMN {$col} {$def};");
            }
        }

        // Alter historical daily missions archive table
        foreach ($columns as $col => $def) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_history} LIKE '{$col}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table_history} ADD COLUMN {$col} {$def};");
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
        $table_missions = $wpdb->prefix . 'cnm_daily_missions';
        $table_history = $wpdb->prefix . 'cnm_daily_missions_history';

        $wpdb->query("ALTER TABLE {$table_missions} 
            DROP COLUMN IF EXISTS mission_source,
            DROP COLUMN IF EXISTS source_reference_type,
            DROP COLUMN IF EXISTS source_reference_id,
            DROP COLUMN IF EXISTS mission_set_number;");

        $wpdb->query("ALTER TABLE {$table_history} 
            DROP COLUMN IF EXISTS mission_source,
            DROP COLUMN IF EXISTS source_reference_type,
            DROP COLUMN IF EXISTS source_reference_id,
            DROP COLUMN IF EXISTS mission_set_number;");
    }
}
