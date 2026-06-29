<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration adding description and status columns to cnm_daily_missions.
 */
class AddMissionFieldsMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '1.4.0';
    }

    /**
     * Run migrations.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $table_missions = $wpdb->prefix . 'cnm_daily_missions';
        
        $columns = [
            'description' => 'text DEFAULT NULL',
            'mission_status' => "varchar(50) DEFAULT 'Pending' NOT NULL"
        ];
        foreach ($columns as $col => $def) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_missions} LIKE '{$col}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table_missions} ADD COLUMN {$col} {$def};");
            }
        }
    }

    /**
     * Rollback migrations.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table_missions = $wpdb->prefix . 'cnm_daily_missions';
        
        $wpdb->query("ALTER TABLE {$table_missions} 
            DROP COLUMN IF EXISTS description,
            DROP COLUMN IF EXISTS mission_status;");
    }
}
