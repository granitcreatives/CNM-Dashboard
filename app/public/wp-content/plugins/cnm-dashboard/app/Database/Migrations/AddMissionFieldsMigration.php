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
        
        $wpdb->query("ALTER TABLE {$table_missions} 
            ADD COLUMN IF NOT EXISTS description text DEFAULT NULL,
            ADD COLUMN IF NOT EXISTS mission_status varchar(50) DEFAULT 'Pending' NOT NULL;");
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
