<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration creating V3 real analytics tables and columns.
 */
class AddV3RealAnalyticsTablesMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '2.0.0';
    }

    /**
     * Run migrations.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // 1. Add stress_level column to cnm_brain_dump_logs
        $table_dumps = $wpdb->prefix . 'cnm_brain_dump_logs';
        $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_dumps} LIKE 'stress_level'");
        if (!$row) {
            $wpdb->query("ALTER TABLE {$table_dumps} ADD COLUMN stress_level varchar(50) DEFAULT 'Medium' NOT NULL;");
        }

        // 2. Create cnm_mission_completions table
        $table_mission_completions = $wpdb->prefix . 'cnm_mission_completions';
        $sql_mission_completions = "CREATE TABLE {$table_mission_completions} (
            completion_id bigint(20) NOT NULL AUTO_INCREMENT,
            mission_id int(11) NOT NULL,
            student_id bigint(20) NOT NULL,
            completed_at datetime NOT NULL,
            PRIMARY KEY  (completion_id),
            KEY idx_student_completed_at (student_id, completed_at)
        ) {$charset_collate};";

        // 3. Create cnm_focus_session_tracking table
        $table_focus_tracking = $wpdb->prefix . 'cnm_focus_session_tracking';
        $sql_focus_tracking = "CREATE TABLE {$table_focus_tracking} (
            tracking_id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            duration_minutes int(11) NOT NULL,
            started_at datetime NOT NULL,
            completed_at datetime NOT NULL,
            PRIMARY KEY  (tracking_id),
            KEY idx_student_started_at (student_id, started_at)
        ) {$charset_collate};";

        // 4. Create cnm_readiness_snapshots table
        $table_snapshots = $wpdb->prefix . 'cnm_readiness_snapshots';
        $sql_snapshots = "CREATE TABLE {$table_snapshots} (
            snapshot_id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            readiness_score int(11) NOT NULL,
            snapshot_date date NOT NULL,
            PRIMARY KEY  (snapshot_id),
            UNIQUE KEY uq_student_snapshot_date (student_id, snapshot_date)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql_mission_completions);
        dbDelta($sql_focus_tracking);
        dbDelta($sql_snapshots);
    }

    /**
     * Rollback migrations.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table_dumps = $wpdb->prefix . 'cnm_brain_dump_logs';
        $wpdb->query("ALTER TABLE {$table_dumps} DROP COLUMN IF EXISTS stress_level;");

        $tables = [
            'cnm_mission_completions',
            'cnm_focus_session_tracking',
            'cnm_readiness_snapshots'
        ];
        foreach ($tables as $table) {
            $prefixed_table = $wpdb->prefix . $table;
            $wpdb->query("DROP TABLE IF EXISTS {$prefixed_table};");
        }
    }
}
