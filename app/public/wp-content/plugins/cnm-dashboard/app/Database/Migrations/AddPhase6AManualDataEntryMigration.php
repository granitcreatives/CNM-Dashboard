<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration V6: Phase 6A Student Data Entry Foundation
 * Adds fields for manual test scores, REWIRE cognitive workout logging,
 * and RISE exam readiness tracking.
 */
class AddPhase6AManualDataEntryMigration extends AbstractMigration {
    protected array $requiredTables = [
        'cnm_rewire_logs',
        'cnm_rise_logs'
    ];

    protected array $requiredColumns = [
        'cnm_test_scores' => [
            'is_manual',
            'test_name_custom',
            'test_type',
            'subject_stream',
            'physics_marks',
            'chemistry_marks',
            'math_bio_marks',
            'max_marks'
        ],
        'cnm_focus_sessions' => [
            'is_manual'
        ],
        'cnm_brain_dump_logs' => [
            'energy_level',
            'mood_level'
        ]
    ];

    protected array $requiredIndexes = [
        'cnm_test_scores' => [
            'idx_is_manual'
        ]
    ];

    public function getVersion(): string {
        return '5.0.0';
    }

    public function up(): void {
        $charset_collate = $this->wpdb->get_charset_collate();

        // 1. Expand cnm_test_scores with manual entry fields
        $columns_to_add = [
            'is_manual'        => "TINYINT(1) DEFAULT 0 NOT NULL",
            'test_name_custom' => "VARCHAR(255) DEFAULT NULL",
            'test_type'        => "VARCHAR(50) DEFAULT NULL",
            'subject_stream'   => "VARCHAR(20) DEFAULT NULL",
            'physics_marks'    => "DECIMAL(5,2) DEFAULT NULL",
            'chemistry_marks'  => "DECIMAL(5,2) DEFAULT NULL",
            'math_bio_marks'   => "DECIMAL(5,2) DEFAULT NULL",
            'max_marks'        => "DECIMAL(5,2) DEFAULT NULL"
        ];
        foreach ($columns_to_add as $colName => $colDef) {
            $this->addColumnIfNotExists('cnm_test_scores', $colName, $colDef);
        }
        $this->addIndexIfNotExists('cnm_test_scores', 'idx_is_manual', 'INDEX', 'is_manual');

        // 2. Expand cnm_focus_sessions with manual flag
        $this->addColumnIfNotExists('cnm_focus_sessions', 'is_manual', 'TINYINT(1) DEFAULT 0 NOT NULL');

        // 3. Expand cnm_brain_dump_logs with mood and energy indicators
        $this->addColumnIfNotExists('cnm_brain_dump_logs', 'energy_level', 'TINYINT DEFAULT 3 NOT NULL');
        $this->addColumnIfNotExists('cnm_brain_dump_logs', 'mood_level', 'TINYINT DEFAULT 3 NOT NULL');

        // 4. Create cnm_rewire_logs table
        $table_rewire = $this->prefix('cnm_rewire_logs');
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
        $table_rise = $this->prefix('cnm_rise_logs');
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

        $this->executeDelta($sql_rewire);
        $this->executeDelta($sql_rise);
    }

    public function down(): void {
        $this->dropIndexIfExists('cnm_test_scores', 'idx_is_manual');

        $cols = ['is_manual', 'test_name_custom', 'test_type', 'subject_stream', 'physics_marks', 'chemistry_marks', 'math_bio_marks', 'max_marks'];
        foreach ($cols as $col) {
            $this->dropColumnIfExists('cnm_test_scores', $col);
        }

        $this->dropColumnIfExists('cnm_focus_sessions', 'is_manual');
        $this->dropColumnIfExists('cnm_brain_dump_logs', 'energy_level');
        $this->dropColumnIfExists('cnm_brain_dump_logs', 'mood_level');

        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_rewire_logs')};");
        $this->executeSql("DROP TABLE IF EXISTS {$this->prefix('cnm_rise_logs')};");
    }
}
