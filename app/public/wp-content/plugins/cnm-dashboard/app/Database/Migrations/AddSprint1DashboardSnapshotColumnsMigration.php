<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration adding REWIRE Sprint 1 dashboard snapshot intelligence columns
 * for tracking student intent, bugs, behavior stability, and recovery pathways.
 */
class AddSprint1DashboardSnapshotColumnsMigration implements MigrationInterface {
    public function getVersion(): string {
        return '6.7.0';
    }

    public function up(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_dashboard_snapshot';

        $columns = [
            'todays_intent' => "TEXT DEFAULT NULL",
            'current_mission' => "TEXT DEFAULT NULL",
            'current_challenge' => "TEXT DEFAULT NULL",
            'latest_bug' => "TEXT DEFAULT NULL",
            'risk_level' => "VARCHAR(50) DEFAULT 'Low' NOT NULL",
            'behaviour_trend' => "TEXT DEFAULT NULL",
            'suggested_recovery' => "TEXT DEFAULT NULL",
            'behaviour_stability' => "INT DEFAULT 100 NOT NULL"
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
            'todays_intent',
            'current_mission',
            'current_challenge',
            'latest_bug',
            'risk_level',
            'behaviour_trend',
            'suggested_recovery',
            'behaviour_stability'
        ];

        foreach ($columns as $name) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table} LIKE '{$name}'");
            if ($row) {
                $wpdb->query("ALTER TABLE {$table} DROP COLUMN {$name};");
            }
        }
    }
}
