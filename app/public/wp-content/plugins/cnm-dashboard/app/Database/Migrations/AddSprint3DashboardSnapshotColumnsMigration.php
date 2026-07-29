<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration adding REWIRE Sprint 3.1 Operator Profile columns
 * to the dashboard snapshot table.
 */
class AddSprint3DashboardSnapshotColumnsMigration implements MigrationInterface {
    public function getVersion(): string {
        return '6.9.0';
    }

    public function up(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_dashboard_snapshot';

        $columns = [
            'operator_identity' => "VARCHAR(100) DEFAULT NULL",
            'primary_strength' => "TEXT DEFAULT NULL",
            'primary_limitation' => "TEXT DEFAULT NULL",
            'behaviour_summary' => "TEXT DEFAULT NULL",
            'current_behaviour_focus' => "TEXT DEFAULT NULL",
            'identity_confidence' => "INT DEFAULT 100 NOT NULL",
            'profile_last_updated' => "DATETIME DEFAULT NULL",
            'profile_version' => "INT DEFAULT 1 NOT NULL"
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
            'operator_identity',
            'primary_strength',
            'primary_limitation',
            'behaviour_summary',
            'current_behaviour_focus',
            'identity_confidence',
            'profile_last_updated',
            'profile_version'
        ];

        foreach ($columns as $name) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table} LIKE '{$name}'");
            if ($row) {
                $wpdb->query("ALTER TABLE {$table} DROP COLUMN {$name};");
            }
        }
    }
}
