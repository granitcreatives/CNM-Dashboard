<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration V6: Phase 6A Student Data Entry Foundation
 * Adds fields for manual test scores, REWIRE cognitive workout logging,
 * and RISE exam readiness tracking.
 */
class AddPhase6AManualDataEntryMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '5.0.0';
    }

    /**
     * Run migration.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // 1. Expand cnm_test_scores with manual entry fields
        $table_scores = $wpdb->prefix . 'cnm_test_scores';
        
        $columns_to_add = [
            'is_manual' => "TINYINT(1) DEFAULT 0 NOT NULL",
            'test_name_custom' => "VARCHAR(255) DEFAULT NULL",
            'test_type' => "VARCHAR(50) DEFAULT NULL",
            'subject_stream' => "VARCHAR(20) DEFAULT NULL",
            'physics_marks' => "DECIMAL(5,2) DEFAULT NULL",
            'chemistry_marks' => "DECIMAL(5,2) DEFAULT NULL",
            'math_bio_marks' => "DECIMAL(5,2) DEFAULT NULL",
            'max_marks' => "DECIMAL(5,2) DEFAULT NULL"
        ];

        foreach ($columns_to_add as $colName => $colDef) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_scores} LIKE '{$colName}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table_scores} ADD COLUMN {$colName} {$colDef};");
            }
        }

        // Add index on is_manual if not exists
        $index_row = $wpdb->get_row("SHOW INDEX FROM {$table_scores} WHERE Key_name = 'idx_is_manual'");
        if (!$index_row) {
            $wpdb->query("ALTER TABLE {$table_scores} ADD KEY idx_is_manual (is_manual);");
        }

        // 2. Expand cnm_focus_sessions with manual flag
        $table_focus = $wpdb->prefix . 'cnm_focus_sessions';
        $row_focus = $wpdb->get_row("SHOW COLUMNS FROM {$table_focus} LIKE 'is_manual'");
        if (!$row_focus) {
            $wpdb->query("ALTER TABLE {$table_focus} ADD COLUMN is_manual TINYINT(1) DEFAULT 0 NOT NULL;");
        }

        // 3. Expand cnm_brain_dump_logs with mood and energy indicators
        $table_dumps = $wpdb->prefix . 'cnm_brain_dump_logs';
        $columns_dumps = [
            'energy_level' => "TINYINT DEFAULT 3 NOT NULL",
            'mood_level' => "TINYINT DEFAULT 3 NOT NULL"
        ];

        foreach ($columns_dumps as $colName => $colDef) {
            $row = $wpdb->get_row("SHOW COLUMNS FROM {$table_dumps} LIKE '{$colName}'");
            if (!$row) {
                $wpdb->query("ALTER TABLE {$table_dumps} ADD COLUMN {$colName} {$colDef};");
            }
        }

        // 4. Create cnm_rewire_logs table
        $table_rewire = $wpdb->prefix . 'cnm_rewire_logs';
        $sql_rewire = "CREATE TABLE {$table_rewire} (
            log_id int(11) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            challenge_category varchar(100) NOT NULL,
            challenge_text_encrypted text NOT NULL,
            fixed_thought_encrypted text NOT NULL,
            growth_reframe_encrypted text NOT NULL,
            action_plan_encrypted text NOT NULL,
            mood_before tinyint(4) NOT NULL,
            mood_after tinyint(4) NOT NULL,
            stress_before tinyint(4) NOT NULL,
            stress_after tinyint(4) NOT NULL,
            energy_before tinyint(4) NOT NULL,
            energy_after tinyint(4) NOT NULL,
            logged_at datetime NOT NULL,
            PRIMARY KEY  (log_id),
            KEY idx_student_logged (student_id, logged_at)
        ) {$charset_collate};";

        // 5. Create cnm_rise_logs table
        $table_rise = $wpdb->prefix . 'cnm_rise_logs';
        $sql_rise = "CREATE TABLE {$table_rise} (
            log_id int(11) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            confidence_score tinyint(4) NOT NULL,
            self_reported_readiness tinyint(4) NOT NULL,
            exam_state varchar(50) NOT NULL,
            study_performance_rating tinyint(4) NOT NULL,
            focus_hours_manual decimal(4,2) NOT NULL,
            morning_routine_completed tinyint(1) NOT NULL,
            study_routine_completed tinyint(1) NOT NULL,
            evening_routine_completed tinyint(1) NOT NULL,
            logged_date date NOT NULL,
            PRIMARY KEY  (log_id),
            UNIQUE KEY uq_student_date (student_id, logged_date),
            KEY idx_student_date (student_id, logged_date)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql_rewire);
        dbDelta($sql_rise);
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        global $wpdb;

        $table_scores = $wpdb->prefix . 'cnm_test_scores';
        $wpdb->query("ALTER TABLE {$table_scores} DROP INDEX IF EXISTS idx_is_manual;");
        $wpdb->query("ALTER TABLE {$table_scores} 
            DROP COLUMN IF EXISTS is_manual,
            DROP COLUMN IF EXISTS test_name_custom,
            DROP COLUMN IF EXISTS test_type,
            DROP COLUMN IF EXISTS subject_stream,
            DROP COLUMN IF EXISTS physics_marks,
            DROP COLUMN IF EXISTS chemistry_marks,
            DROP COLUMN IF EXISTS math_bio_marks,
            DROP COLUMN IF EXISTS max_marks;");

        $table_focus = $wpdb->prefix . 'cnm_focus_sessions';
        $wpdb->query("ALTER TABLE {$table_focus} DROP COLUMN IF EXISTS is_manual;");

        $table_dumps = $wpdb->prefix . 'cnm_brain_dump_logs';
        $wpdb->query("ALTER TABLE {$table_dumps} 
            DROP COLUMN IF EXISTS energy_level,
            DROP COLUMN IF EXISTS mood_level;");

        $table_rewire = $wpdb->prefix . 'cnm_rewire_logs';
        $table_rise = $wpdb->prefix . 'cnm_rise_logs';

        $wpdb->query("DROP TABLE IF EXISTS {$table_rewire};");
        $wpdb->query("DROP TABLE IF EXISTS {$table_rise};");
    }
}
