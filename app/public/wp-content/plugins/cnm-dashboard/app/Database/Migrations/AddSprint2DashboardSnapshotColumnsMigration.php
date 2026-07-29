<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration adding REWIRE Sprint 2 dashboard snapshot columns
 * for tracking power zone focus recommendations and recovery reset metrics.
 */
class AddSprint2DashboardSnapshotColumnsMigration implements MigrationInterface {
    public function getVersion(): string {
        return '6.8.0';
    }

    public function up(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_dashboard_snapshot';

        $columns = [
            'active_study_recommendation' => "TEXT DEFAULT NULL",
            'todays_priority' => "VARCHAR(255) DEFAULT NULL",
            'recovery_status' => "VARCHAR(100) DEFAULT 'Normal' NOT NULL",
            'emergency_recovery_score' => "INT DEFAULT 100 NOT NULL"
        ];

        foreach ($columns as $name => $definition) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table} LIKE '{$name}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table} ADD COLUMN {$name} {$definition};");
            }
        }
    }

    public function down(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_dashboard_snapshot';

        $columns = [
            'active_study_recommendation',
            'todays_priority',
            'recovery_status',
            'emergency_recovery_score'
        ];

        foreach ($columns as $name) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table} LIKE '{$name}'");
            if ($row) {
                $wpdb->query("ALTER TABLE {$table} DROP COLUMN {$name};");
            }
        }
    }
}
