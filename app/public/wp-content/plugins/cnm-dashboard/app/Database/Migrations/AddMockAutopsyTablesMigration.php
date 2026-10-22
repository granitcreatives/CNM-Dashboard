<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration creating Mock Autopsy V1 tables:
 * - wp_cnm_mock_autopsies: Main autopsy records linked to wp_cnm_test_scores(score_id)
 * - wp_cnm_mock_autopsy_items: Granular question reviews, marks accounting & mistake classification
 * - wp_cnm_mock_autopsy_followups: Follow-up practice logging decoupled from original test score
 */
class AddMockAutopsyTablesMigration extends AbstractMigration {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '7.3.0';
    }

    /**
     * Required tables postcondition.
     */
    protected array $requiredTables = [
        'cnm_mock_autopsies',
        'cnm_mock_autopsy_items',
        'cnm_mock_autopsy_followups',
    ];

    /**
     * Required columns postcondition.
     */
    protected array $requiredColumns = [
        'cnm_mock_autopsies' => [
            'id',
            'autopsy_uid',
            'student_id',
            'score_id',
            'status',
            'version',
            'created_at',
            'updated_at',
        ],
        'cnm_mock_autopsy_items' => [
            'id',
            'entry_uid',
            'autopsy_uid',
            'student_id',
            'score_id',
            'question_ref',
            'subject',
            'outcome',
            'primary_cause',
            'created_at',
            'updated_at',
        ],
        'cnm_mock_autopsy_followups' => [
            'id',
            'followup_uid',
            'entry_uid',
            'autopsy_uid',
            'student_id',
            'practice_date',
            'topic',
            'created_at',
        ],
    ];

    /**
     * Required indexes postcondition.
     */
    protected array $requiredIndexes = [
        'cnm_mock_autopsies' => [
            'PRIMARY',
            'uq_autopsy_uid',
            'uq_student_score',
            'idx_student_status',
        ],
        'cnm_mock_autopsy_items' => [
            'PRIMARY',
            'uq_entry_uid',
            'idx_autopsy_entry',
            'idx_student_score',
            'idx_student_outcome',
            'idx_student_cause',
        ],
        'cnm_mock_autopsy_followups' => [
            'PRIMARY',
            'uq_followup_uid',
            'idx_entry_followup',
            'idx_student_followup',
        ],
    ];

    /**
     * Explicit column definitions postcondition covering type, nullability, and defaults for repository writes.
     */
    protected array $requiredColumnDefinitions = [
        'cnm_mock_autopsies' => [
            'id'          => ['type' => 'bigint unsigned', 'nullable' => false],
            'autopsy_uid' => ['type' => 'varchar(64)', 'nullable' => false],
            'student_id'  => ['type' => 'bigint unsigned', 'nullable' => false],
            'score_id'    => ['type' => 'int', 'nullable' => false],
            'status'      => ['type' => 'varchar(32)', 'nullable' => false, 'default' => 'in_progress'],
            'version'     => ['type' => 'int', 'nullable' => false, 'default' => '1'],
            'created_at'  => ['type' => 'datetime', 'nullable' => false],
            'updated_at'  => ['type' => 'datetime', 'nullable' => false],
        ],
        'cnm_mock_autopsy_items' => [
            'id'                    => ['type' => 'bigint unsigned', 'nullable' => false],
            'entry_uid'             => ['type' => 'varchar(64)', 'nullable' => false],
            'autopsy_uid'           => ['type' => 'varchar(64)', 'nullable' => false],
            'student_id'            => ['type' => 'bigint unsigned', 'nullable' => false],
            'score_id'              => ['type' => 'int', 'nullable' => false],
            'question_ref'          => ['type' => 'varchar(32)', 'nullable' => false],
            'subject'               => ['type' => 'varchar(64)', 'nullable' => false],
            'question_type'         => ['type' => 'varchar(32)', 'nullable' => false, 'default' => 'MCQ Single'],
            'outcome'               => ['type' => 'varchar(32)', 'nullable' => false, 'default' => 'incorrect'],
            'primary_cause'         => ['type' => 'varchar(64)', 'nullable' => false],
            'time_spent_seconds'    => ['type' => 'int', 'nullable' => false, 'default' => '0'],
            'has_marking_data'      => ['type' => 'tinyint(1)', 'nullable' => false, 'default' => '1'],
            'max_marks'             => ['type' => 'decimal(5,2)', 'nullable' => false, 'default' => '4.00'],
            'awarded_marks'         => ['type' => 'decimal(5,2)', 'nullable' => false, 'default' => '-1.00'],
            'marks_unearned'        => ['type' => 'decimal(5,2)', 'nullable' => false, 'default' => '4.00'],
            'marks_penalty'         => ['type' => 'decimal(5,2)', 'nullable' => false, 'default' => '1.00'],
            'marks_difference'      => ['type' => 'decimal(5,2)', 'nullable' => false, 'default' => '5.00'],
            'action_task_published' => ['type' => 'tinyint(1)', 'nullable' => false, 'default' => '0'],
            'created_at'            => ['type' => 'datetime', 'nullable' => false],
            'updated_at'            => ['type' => 'datetime', 'nullable' => false],
        ],
        'cnm_mock_autopsy_followups' => [
            'id'                    => ['type' => 'bigint unsigned', 'nullable' => false],
            'followup_uid'          => ['type' => 'varchar(64)', 'nullable' => false],
            'entry_uid'             => ['type' => 'varchar(64)', 'nullable' => false],
            'autopsy_uid'           => ['type' => 'varchar(64)', 'nullable' => false],
            'student_id'            => ['type' => 'bigint unsigned', 'nullable' => false],
            'practice_date'         => ['type' => 'date', 'nullable' => false],
            'topic'                 => ['type' => 'varchar(255)', 'nullable' => false],
            'is_repeat_of_original' => ['type' => 'tinyint(1)', 'nullable' => false, 'default' => '1'],
            'questions_attempted'   => ['type' => 'int', 'nullable' => false, 'default' => '1'],
            'questions_correct'     => ['type' => 'int', 'nullable' => false, 'default' => '1'],
            'created_at'            => ['type' => 'datetime', 'nullable' => false],
        ],
    ];

    /**
     * Explicit index definitions postcondition asserting uniqueness and ordered column sequences.
     */
    protected array $requiredIndexDefinitions = [
        'cnm_mock_autopsies' => [
            'PRIMARY' => [
                'unique'  => true,
                'columns' => ['id'],
            ],
            'uq_autopsy_uid' => [
                'unique'  => true,
                'columns' => ['autopsy_uid'],
            ],
            'uq_student_score' => [
                'unique'  => true,
                'columns' => ['student_id', 'score_id'],
            ],
            'idx_student_status' => [
                'unique'  => false,
                'columns' => ['student_id', 'status'],
            ],
        ],
        'cnm_mock_autopsy_items' => [
            'PRIMARY' => [
                'unique'  => true,
                'columns' => ['id'],
            ],
            'uq_entry_uid' => [
                'unique'  => true,
                'columns' => ['entry_uid'],
            ],
            'idx_autopsy_entry' => [
                'unique'  => false,
                'columns' => ['autopsy_uid'],
            ],
            'idx_student_score' => [
                'unique'  => false,
                'columns' => ['student_id', 'score_id'],
            ],
            'idx_student_outcome' => [
                'unique'  => false,
                'columns' => ['student_id', 'outcome'],
            ],
            'idx_student_cause' => [
                'unique'  => false,
                'columns' => ['student_id', 'primary_cause'],
            ],
        ],
        'cnm_mock_autopsy_followups' => [
            'PRIMARY' => [
                'unique'  => true,
                'columns' => ['id'],
            ],
            'uq_followup_uid' => [
                'unique'  => true,
                'columns' => ['followup_uid'],
            ],
            'idx_entry_followup' => [
                'unique'  => false,
                'columns' => ['entry_uid'],
            ],
            'idx_student_followup' => [
                'unique'  => false,
                'columns' => ['student_id', 'practice_date'],
            ],
        ],
    ];

    /**
     * Run migration forward updates with checked execution.
     *
     * @return void
     */
    public function up(): void {
        $charset_collate = $this->wpdb->get_charset_collate();

        $table_autopsies = $this->wpdb->prefix . 'cnm_mock_autopsies';
        $sql_autopsies = "CREATE TABLE IF NOT EXISTS {$table_autopsies} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            autopsy_uid VARCHAR(64) NOT NULL,
            student_id BIGINT UNSIGNED NOT NULL,
            score_id INT NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'in_progress',
            notes TEXT NULL,
            version INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_autopsy_uid (autopsy_uid),
            UNIQUE KEY uq_student_score (student_id, score_id),
            KEY idx_student_status (student_id, status)
        ) {$charset_collate};";

        $table_items = $this->wpdb->prefix . 'cnm_mock_autopsy_items';
        $sql_items = "CREATE TABLE IF NOT EXISTS {$table_items} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            entry_uid VARCHAR(64) NOT NULL,
            autopsy_uid VARCHAR(64) NOT NULL,
            student_id BIGINT UNSIGNED NOT NULL,
            score_id INT NOT NULL,
            question_ref VARCHAR(32) NOT NULL,
            subject VARCHAR(64) NOT NULL,
            chapter_link VARCHAR(255) NULL,
            question_type VARCHAR(32) NOT NULL DEFAULT 'MCQ Single',
            outcome VARCHAR(32) NOT NULL DEFAULT 'incorrect',
            unattempted_reason VARCHAR(32) NULL,
            primary_cause VARCHAR(64) NOT NULL,
            contributing_causes TEXT NULL,
            what_happened TEXT NULL,
            corrective_action TEXT NULL,
            corrective_action_type VARCHAR(64) NULL DEFAULT 'Revision',
            time_spent_seconds INT NOT NULL DEFAULT 0,
            has_marking_data TINYINT(1) NOT NULL DEFAULT 1,
            max_marks DECIMAL(5,2) NOT NULL DEFAULT 4.00,
            awarded_marks DECIMAL(5,2) NOT NULL DEFAULT -1.00,
            marks_unearned DECIMAL(5,2) NOT NULL DEFAULT 4.00,
            marks_penalty DECIMAL(5,2) NOT NULL DEFAULT 1.00,
            marks_difference DECIMAL(5,2) NOT NULL DEFAULT 5.00,
            action_task_published TINYINT(1) NOT NULL DEFAULT 0,
            planner_task_id VARCHAR(64) NULL,
            review_item_uid VARCHAR(64) NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_entry_uid (entry_uid),
            KEY idx_autopsy_entry (autopsy_uid),
            KEY idx_student_score (student_id, score_id),
            KEY idx_student_outcome (student_id, outcome),
            KEY idx_student_cause (student_id, primary_cause)
        ) {$charset_collate};";

        $table_followups = $this->wpdb->prefix . 'cnm_mock_autopsy_followups';
        $sql_followups = "CREATE TABLE IF NOT EXISTS {$table_followups} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            followup_uid VARCHAR(64) NOT NULL,
            entry_uid VARCHAR(64) NOT NULL,
            autopsy_uid VARCHAR(64) NOT NULL,
            student_id BIGINT UNSIGNED NOT NULL,
            practice_date DATE NOT NULL,
            topic VARCHAR(255) NOT NULL,
            is_repeat_of_original TINYINT(1) NOT NULL DEFAULT 1,
            questions_attempted INT NOT NULL DEFAULT 1,
            questions_correct INT NOT NULL DEFAULT 1,
            notes TEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_followup_uid (followup_uid),
            KEY idx_entry_followup (entry_uid),
            KEY idx_student_followup (student_id, practice_date)
        ) {$charset_collate};";

        $this->executeDelta($sql_autopsies, $sql_items, $sql_followups);
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        $this->executeSql("DROP TABLE IF EXISTS {$this->wpdb->prefix}cnm_mock_autopsy_followups");
        $this->executeSql("DROP TABLE IF EXISTS {$this->wpdb->prefix}cnm_mock_autopsy_items");
        $this->executeSql("DROP TABLE IF EXISTS {$this->wpdb->prefix}cnm_mock_autopsies");
    }
}
