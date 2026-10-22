<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration creating XP progression and Focus Session Recovery tables, and backfilling historical metrics.
 */
class AddPhase9XpAndFocusRecoveryMigration extends AbstractMigration {
    protected array $requiredTables = [
        'cnm_xp_transactions',
        'cnm_focus_sessions_active'
    ];

    protected array $requiredColumns = [
        'cnm_study_planners' => [
            'reschedule_count'
        ],
        'cnm_weakness_nodes' => [
            'resolved_awaiting_validation'
        ]
    ];

    public function getVersion(): string {
        return '5.10.0';
    }

    public function up(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $table_xp = $this->prefix('cnm_xp_transactions');
        $table_active = $this->prefix('cnm_focus_sessions_active');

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

        $this->executeDelta($sql_xp);
        $this->executeDelta($sql_active);

        // 3. Alter study planners to add reschedule_count if not exists
        $this->addColumnIfNotExists('cnm_study_planners', 'reschedule_count', 'INT(11) DEFAULT 0 NOT NULL');

        // 4. Alter weakness nodes to add resolved_awaiting_validation if not exists
        $this->addColumnIfNotExists('cnm_weakness_nodes', 'resolved_awaiting_validation', 'TINYINT(4) DEFAULT 0 NOT NULL');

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

        $table_xp = $this->prefix('cnm_xp_transactions');
        $table_tests = $this->prefix('cnm_test_scores');
        $table_focus = $this->prefix('cnm_focus_sessions');
        $table_planners = $this->prefix('cnm_study_planners');
        $table_completions = $this->prefix('cnm_mission_completions');
        $table_weakness = $this->prefix('cnm_weakness_history');

        // Get all unique student IDs from user table with subscriber role or mapped students
        $students = get_users(['role__in' => ['subscriber', 'student']]);
        $student_ids = array_map(function($u) { return (int) $u->ID; }, $students);

        foreach ($student_ids as $sid) {
            // A. Focus Sessions (>= 25 minutes/1500s) -> 100 XP
            if ($this->inspector->tableExists($table_focus)) {
                $sessions = $wpdb->get_results($wpdb->prepare(
                    "SELECT session_id, completed_at FROM {$table_focus} WHERE student_id = %d AND duration_seconds >= 1500",
                    $sid
                ));
                if ($sessions) {
                    foreach ($sessions as $s) {
                        $this->executeSql($wpdb->prepare(
                            "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'focus_session', %s, 100, %s)",
                            $sid, (string)$s->session_id, $s->completed_at
                        ));
                    }
                }
            }

            // B. Manual or practice tests -> 150 XP
            if ($this->inspector->tableExists($table_tests)) {
                $tests = $wpdb->get_results($wpdb->prepare(
                    "SELECT score_id, submitted_at FROM {$table_tests} WHERE student_id = %d",
                    $sid
                ));
                if ($tests) {
                    foreach ($tests as $t) {
                        $this->executeSql($wpdb->prepare(
                            "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'test', %s, 150, %s)",
                            $sid, (string)$t->score_id, $t->submitted_at
                        ));
                    }
                }
            }

            // C. Completed daily planner tasks -> 50 XP
            if ($this->inspector->tableExists($table_planners)) {
                $tasks = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, completed_at, updated_at FROM {$table_planners} WHERE student_id = %d AND status = 'completed'",
                    $sid
                ));
                if ($tasks) {
                    foreach ($tasks as $task) {
                        $earned = $task->completed_at ?: $task->updated_at;
                        $this->executeSql($wpdb->prepare(
                            "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'study_planner', %s, 50, %s)",
                            $sid, (string)$task->id, $earned
                        ));
                    }
                }
            }

            // D. Mission completions -> 150 XP each + 350 XP core bonus
            if ($this->inspector->tableExists($table_completions)) {
                $completions = $wpdb->get_results($wpdb->prepare(
                    "SELECT mission_id, completed_at FROM {$table_completions} WHERE student_id = %d",
                    $sid
                ));
                if ($completions) {
                    $by_date = [];
                    foreach ($completions as $c) {
                        $date = date('Y-m-d', strtotime($c->completed_at));
                        $slot = (int)$c->mission_id;
                        $by_date[$date][] = $slot;

                        $this->executeSql($wpdb->prepare(
                            "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'mission', %s, 150, %s)",
                            $sid, "{$date}_slot_{$slot}", $c->completed_at
                        ));
                    }

                    // Check for core completions set bonus
                    foreach ($by_date as $date => $slots) {
                        if (in_array(1, $slots) && in_array(2, $slots) && in_array(3, $slots)) {
                            $this->executeSql($wpdb->prepare(
                                "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'mission_core_bonus', %s, 350, %s)",
                                $sid, "core_bonus_{$date}", "{$date} 23:59:59"
                            ));
                        }
                    }
                }
            }

            // E. Weakness Resolutions -> 200 XP
            if ($this->inspector->tableExists($table_weakness)) {
                $weaknesses = $wpdb->get_results($wpdb->prepare(
                    "SELECT sub_topic_id, resolved_at FROM {$table_weakness} WHERE student_id = %d",
                    $sid
                ));
                if ($weaknesses) {
                    foreach ($weaknesses as $w) {
                        $this->executeSql($wpdb->prepare(
                            "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'weakness_resolution', %s, 200, %s)",
                            $sid, (string)$w->sub_topic_id, $w->resolved_at
                        ));
                    }
                }
            }

            // F. Streak Milestones -> 300 XP (award for multiples of 7 on current streak)
            $streaksTable = $this->prefix('cnm_streaks');
            if ($this->inspector->tableExists($streaksTable)) {
                $streak_row = $wpdb->get_row($wpdb->prepare(
                    "SELECT current_streak FROM {$streaksTable} WHERE student_id = %d LIMIT 1",
                    $sid
                ));
                if ($streak_row) {
                    $streak = (int)$streak_row->current_streak;
                    for ($m = 7; $m <= $streak; $m += 7) {
                        $this->executeSql($wpdb->prepare(
                            "INSERT IGNORE INTO {$table_xp} (student_id, source_type, source_id, xp_amount, earned_at) VALUES (%d, 'streak_milestone', %s, 300, %s)",
                            $sid, "milestone_{$m}", current_time('mysql')
                        ));
                    }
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

    public function down(): void {
        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_xp_transactions')};");
        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_focus_sessions_active')};");
    }
}
