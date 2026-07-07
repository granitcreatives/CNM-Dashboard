<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration ShiftSeedData: Shift seed data for student IDs < 1000 to the 999000+ range.
 * This prevents newly created student accounts from inheriting pre-seeded mock telemetry.
 */
class ShiftSeedDataMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '5.2.0';
    }

    /**
     * Run migration.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $tables = [
            'cnm_test_scores',
            'cnm_focus_sessions',
            'cnm_daily_missions',
            'cnm_daily_missions_history',
            'cnm_brain_dump_logs',
            'cnm_rewire_logs',
            'cnm_mission_completions',
            'cnm_readiness_states',
            'cnm_rank_states',
            'cnm_readiness_snapshots',
            'cnm_readiness_history',
            'cnm_rank_history',
            'cnm_streaks',
            'cnm_telemetry_logs',
            'cnm_weakness_nodes',
            'cnm_weakness_history',
            'cnm_goals',
            'cnm_notifications'
        ];

        foreach ($tables as $t) {
            $table = $wpdb->prefix . $t;
            // Check if table exists before running update
            if ($wpdb->get_var("SHOW TABLES LIKE '{$table}'") === $table) {
                $wpdb->query("UPDATE {$table} SET student_id = student_id + 999000 WHERE student_id < 1000");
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
        $tables = [
            'cnm_test_scores',
            'cnm_focus_sessions',
            'cnm_daily_missions',
            'cnm_daily_missions_history',
            'cnm_brain_dump_logs',
            'cnm_rewire_logs',
            'cnm_mission_completions',
            'cnm_readiness_states',
            'cnm_rank_states',
            'cnm_readiness_snapshots',
            'cnm_readiness_history',
            'cnm_rank_history',
            'cnm_streaks',
            'cnm_telemetry_logs',
            'cnm_weakness_nodes',
            'cnm_weakness_history',
            'cnm_goals',
            'cnm_notifications'
        ];

        foreach ($tables as $t) {
            $table = $wpdb->prefix . $t;
            if ($wpdb->get_var("SHOW TABLES LIKE '{$table}'") === $table) {
                $wpdb->query("UPDATE {$table} SET student_id = student_id - 999000 WHERE student_id >= 999000 AND student_id < 1000000");
            }
        }
    }
}
