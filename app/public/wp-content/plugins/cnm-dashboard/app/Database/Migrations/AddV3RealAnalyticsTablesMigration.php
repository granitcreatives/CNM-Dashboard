<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration creating V3 real analytics tables and columns.
 */
class AddV3RealAnalyticsTablesMigration extends AbstractMigration {
    protected array $requiredTables = [
        'cnm_mission_completions',
        'cnm_focus_session_tracking',
        'cnm_readiness_snapshots'
    ];

    protected array $requiredColumns = [
        'cnm_brain_dump_logs' => [
            'stress_level'
        ]
    ];

    public function getVersion(): string {
        return '2.0.0';
    }

    public function up(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // 1. Add stress_level column to cnm_brain_dump_logs
        $this->addColumnIfNotExists('cnm_brain_dump_logs', 'stress_level', "varchar(50) DEFAULT 'Medium' NOT NULL");

        // 2. Create cnm_mission_completions table
        $table_mission_completions = $this->prefix('cnm_mission_completions');
        $sql_mission_completions = "CREATE TABLE {$table_mission_completions} (
            completion_id bigint(20) NOT NULL AUTO_INCREMENT,
            mission_id int(11) NOT NULL,
            student_id bigint(20) NOT NULL,
            completed_at datetime NOT NULL,
            PRIMARY KEY  (completion_id),
            KEY idx_student_completed_at (student_id, completed_at)
        ) {$charset_collate};";

        // 3. Create cnm_focus_session_tracking table
        $table_focus_tracking = $this->prefix('cnm_focus_session_tracking');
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
        $table_snapshots = $this->prefix('cnm_readiness_snapshots');
        $sql_snapshots = "CREATE TABLE {$table_snapshots} (
            snapshot_id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            readiness_score int(11) NOT NULL,
            snapshot_date date NOT NULL,
            PRIMARY KEY  (snapshot_id),
            UNIQUE KEY uq_student_snapshot_date (student_id, snapshot_date)
        ) {$charset_collate};";

        $this->executeDelta($sql_mission_completions);
        $this->executeDelta($sql_focus_tracking);
        $this->executeDelta($sql_snapshots);
    }

    public function down(): void {
        $this->dropColumnIfExists('cnm_brain_dump_logs', 'stress_level');

        $tables = [
            'cnm_mission_completions',
            'cnm_focus_session_tracking',
            'cnm_readiness_snapshots'
        ];
        foreach ($tables as $table) {
            $this->executeSql("DROP TABLE IF EXISTS {$this->prefix($table)};");
        }
    }
}
