<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration creating XP progression and Focus Session Recovery tables, and backfilling historical metrics.
 */
class AddPhase9XpAndFocusRecoveryMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '5.10.0';
    }

    /**
     * Run migration.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $table_xp = $wpdb->prefix . 'cnm_xp_transactions';
        $table_active = $wpdb->prefix . 'cnm_focus_sessions_active';

        // 1. Create XP Transactions Table
        $sql_xp = "CREATE TABLE IF NOT EXISTS {$table_xp} (
            transaction_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            source_type VARCHAR(50) NOT NULL,
            source_id VARCHAR(100) NOT NULL,
            xp_amount INT(11) NOT NULL,
            earned_at DATETIME NOT NULL,
            PRIMARY KEY (transaction_id),
            KEY student_id (student_id),
            UNIQUE KEY unique_student_source (student_id, source_type, source_id)
        ) {$charset_collate};";

        // 2. Create Active Focus Session Recovery Table
        $sql_active = "CREATE TABLE IF NOT EXISTS {$table_active} (
            student_id BIGINT(20) UNSIGNED NOT NULL,
            subject_id INT(11) NOT NULL,
            topic_id INT(11) DEFAULT 0 NOT NULL,
            sub_topic_id INT(11) DEFAULT 0 NOT NULL,
            target_duration INT(11) NOT NULL,
            remaining_seconds INT(11) NOT NULL,
            actual_duration INT(11) NOT NULL,
            pause_count INT(11) NOT NULL,
            distraction_count INT(11) NOT NULL,
            session_state VARCHAR(50) NOT NULL,
            notes TEXT DEFAULT NULL,
            is_break_phase TINYINT(4) DEFAULT 0 NOT NULL,
            last_sync_at DATETIME NOT NULL,
            PRIMARY KEY (student_id)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql_xp);
        dbDelta($sql_active);

        // 3. Alter study planners to add reschedule_count if not exists
        $col_reschedule = $wpdb->get_row("SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$wpdb->prefix}cnm_study_planners' AND COLUMN_NAME = 'reschedule_count'");
        if (!$col_reschedule) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}cnm_study_planners ADD reschedule_count INT(11) DEFAULT 0 NOT NULL");
        }

        // 4. Alter weakness nodes to add resolved_awaiting_validation if not exists
        $col_validation = $wpdb->get_row("SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$wpdb->prefix}cnm_weakness_nodes' AND COLUMN_NAME = 'resolved_awaiting_validation'");
        if (!$col_validation) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}cnm_weakness_nodes ADD resolved_awaiting_validation TINYINT(4) DEFAULT 0 NOT NULL");
        }

        // 5. Backfill historical XP dynamically and safely (idempotent)
        $this->backfillHistoricalXP();
    }

    /**
     * Backfill XP transactions from existing tables.
     *
     * @return void
     */
    protected function backfillHistoricalXP(): void {
        global $wpdb;

        $table_xp = $wpdb->prefix . 'cnm_xp_transactions';
        $table_tests = $wpdb->prefix . 'cnm_test_scores';
        $table_focus = $wpdb->prefix . 'cnm_focus_sessions';
        $table_planners = $wpdb->prefix . 'cnm_study_planners';
        $table_missions = $wpdb->prefix . 'cnm_daily_missions';
        $table_completions = $wpdb->prefix . 'cnm_mission_completions';
        $table_rise = $wpdb->prefix . 'cnm_rise_logs';
        $table_weakness = $wpdb->prefix . 'cnm_weakness_history';

        // Get all unique student IDs from user table with subscriber role or mapped students
        $students = get_users(['role__in' => ['subscriber', 'student']]);
        $student_ids = array_map(function($u) { return (int) $u->ID; }, $students);

        foreach ($student_ids as $sid) {
            // A. Focus Sessions (>= 25 minutes/1500s) -> 100 XP
            $sessions = $wpdb->get_results($wpdb->prepare(
                "SELECT session_id, completed_at FROM {$table_focus} WHERE student_id = %d AND duration_seconds >= 1500",
                $sid
            ));
            foreach ($sessions as $s) {
                $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'focus_session', %s, 100, %s)",
                    $sid, (string)$s->session_id, $s->completed_at
                ));
            }

            // B. Manual or practice tests -> 150 XP
            $tests = $wpdb->get_results($wpdb->prepare(
                "SELECT score_id, submitted_at FROM {$table_tests} WHERE student_id = %d",
                $sid
            ));
            foreach ($tests as $t) {
                $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'test', %s, 150, %s)",
                    $sid, (string)$t->score_id, $t->submitted_at
                ));
            }

            // C. Completed daily planner tasks -> 50 XP
            $tasks = $wpdb->get_results($wpdb->prepare(
                "SELECT id, completed_at, updated_at FROM {$table_planners} WHERE student_id = %d AND status = 'completed'",
                $sid
            ));
            foreach ($tasks as $task) {
                $earned = $task->completed_at ?: $task->updated_at;
                $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'study_planner', %s, 50, %s)",
                    $sid, (string)$task->id, $earned
                ));
            }

            // D. Mission completions -> 150 XP each + 350 XP core bonus
            if ($wpdb->get_var("SHOW TABLES LIKE '{$table_completions}'")) {
                $completions = $wpdb->get_results($wpdb->prepare(
                    "SELECT mission_id, completed_at FROM {$table_completions} WHERE student_id = %d",
                    $sid
                ));
                $by_date = [];
                foreach ($completions as $c) {
                    $date = date('Y-m-d', strtotime($c->completed_at));
                    $slot = (int)$c->mission_id;
                    $by_date[$date][] = $slot;

                    $wpdb->query($wpdb->prepare(
                        "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'mission', %s, 150, %s)",
                        $sid, "{$date}_slot_{$slot}", $c->completed_at
                    ));
                }

                // Check for core completions set bonus
                foreach ($by_date as $date => $slots) {
                    $has_core = in_array(1, $slots) && in_array(2, $slots) && in_array(3, $slots);
                    if ($has_core) {
                        $wpdb->query($wpdb->prepare(
                            "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'mission_all_core', %s, 350, %s)",
                            $sid, "{$date}_all_core", "{$date} 23:59:59"
                        ));
                    }
                }
            }

            // E. RISE Routine logs -> 10 XP per checked routine
            $rise = $wpdb->get_results($wpdb->prepare(
                "SELECT logged_date, morning_routine_completed, study_routine_completed, evening_routine_completed FROM {$table_rise} WHERE student_id = %d",
                $sid
            ));
            foreach ($rise as $r) {
                if ($r->morning_routine_completed) {
                    $wpdb->query($wpdb->prepare(
                        "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'rise_morning', %s, 10, %s)",
                        $sid, "{$r->logged_date}_morning", "{$r->logged_date} 09:00:00"
                    ));
                }
                if ($r->study_routine_completed) {
                    $wpdb->query($wpdb->prepare(
                        "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'rise_study', %s, 10, %s)",
                        $sid, "{$r->logged_date}_study", "{$r->logged_date} 15:00:00"
                    ));
                }
                if ($r->evening_routine_completed) {
                    $wpdb->query($wpdb->prepare(
                        "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'rise_evening', %s, 10, %s)",
                        $sid, "{$r->logged_date}_evening", "{$r->logged_date} 21:00:00"
                    ));
                }
            }

            // F. Resolved weaknesses -> 200 XP
            if ($wpdb->get_var("SHOW TABLES LIKE '{$table_weakness}'")) {
                $weaknesses = $wpdb->get_results($wpdb->prepare(
                    "SELECT sub_topic_id, resolved_at FROM {$table_weakness} WHERE student_id = %d",
                    $sid
                ));
                foreach ($weaknesses as $w) {
                    $wpdb->query($wpdb->prepare(
                        "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'weakness_resolution', %s, 200, %s)",
                        $sid, (string)$w->sub_topic_id, $w->resolved_at
                    ));
                }
            }

            // G. Streak Milestones -> 300 XP (award for multiples of 7 on current streak)
            $streak_row = $wpdb->get_row($wpdb->prepare(
                "SELECT current_streak FROM {$wpdb->prefix}cnm_streaks WHERE student_id = %d LIMIT 1",
                $sid
            ));
            if ($streak_row) {
                $streak = (int)$streak_row->current_streak;
                for ($m = 7; $m <= $streak; $m += 7) {
                    $wpdb->query($wpdb->prepare(
                        "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'streak_milestone', %s, 300, %s)",
                        $sid, "milestone_{$m}", current_time('mysql')
                    ));
                }
            }

            // Update user meta cnm_total_xp based on historical calculations
            $total_xp = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT SUM(xp_amount) FROM {$table_xp} WHERE student_id = %d",
                $sid
            ));
            update_user_meta($sid, 'cnm_total_xp', $total_xp);
        }
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;
        $table_xp = $wpdb->prefix . 'cnm_xp_transactions';
        $table_active = $wpdb->prefix . 'cnm_focus_sessions_active';

        $wpdb->query("DROP TABLE IF EXISTS {$table_xp};");
        $wpdb->query("DROP TABLE IF EXISTS {$table_active};");
    }
}
