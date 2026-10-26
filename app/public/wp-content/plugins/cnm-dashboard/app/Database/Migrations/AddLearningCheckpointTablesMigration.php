<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration creating Learning Checkpoint, Questions, and Student Attempt tables:
 * - wp_cnm_checkpoints: Lesson-linked learning checkpoints with versioning & publication status
 * - wp_cnm_checkpoint_questions: Multiple choice questions with shared taxonomy, choices, correct key, and explanation
 * - wp_cnm_checkpoint_attempts: Student attempts with save/resume state, server marking results, frozen version snapshots, and idempotent action identities
 */
class AddLearningCheckpointTablesMigration extends AbstractMigration {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '8.1.0';
    }

    /**
     * Required tables postcondition.
     */
    protected array $requiredTables = [
        'cnm_checkpoints',
        'cnm_checkpoint_questions',
        'cnm_checkpoint_attempts',
    ];

    /**
     * Required columns postcondition.
     */
    protected array $requiredColumns = [
        'cnm_checkpoints' => [
            'id',
            'lesson_id',
            'title',
            'description',
            'status',
            'passing_percentage',
            'version',
            'created_by',
            'created_at',
            'updated_at',
        ],
        'cnm_checkpoint_questions' => [
            'id',
            'checkpoint_id',
            'question_text',
            'choices',
            'correct_choice_id',
            'explanation',
            'sort_order',
            'subject_id',
            'topic_id',
            'sub_topic_id',
            'created_at',
            'updated_at',
        ],
        'cnm_checkpoint_attempts' => [
            'id',
            'attempt_uuid',
            'action_id',
            'checkpoint_id',
            'lesson_id',
            'student_id',
            'attempt_number',
            'status',
            'checkpoint_version',
            'saved_answers',
            'submitted_answers',
            'score_percentage',
            'score_obtained',
            'total_questions',
            'correct_count',
            'incorrect_count',
            'unattempted_count',
            'snapshot_data',
            'detailed_results',
            'created_at',
            'updated_at',
            'submitted_at',
        ],
    ];

    /**
     * Explicit column definitions postcondition covering type, nullability, and defaults.
     */
    protected array $requiredColumnDefinitions = [
        'cnm_checkpoints' => [
            'id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'lesson_id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'title' => ['type' => 'varchar(255)', 'nullable' => false],
            'description' => ['type' => 'text', 'nullable' => true],
            'status' => ['type' => 'varchar(20)', 'nullable' => false, 'default' => 'draft'],
            'passing_percentage' => ['type' => 'decimal(5,2)', 'nullable' => false, 'default' => '70.00'],
            'version' => ['type' => 'int unsigned', 'nullable' => false, 'default' => '1'],
            'created_by' => ['type' => 'bigint unsigned', 'nullable' => false, 'default' => '0'],
            'created_at' => ['type' => 'datetime', 'nullable' => false],
            'updated_at' => ['type' => 'datetime', 'nullable' => false],
        ],
        'cnm_checkpoint_questions' => [
            'id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'checkpoint_id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'question_text' => ['type' => 'text', 'nullable' => false],
            'choices' => ['type' => 'longtext', 'nullable' => false],
            'correct_choice_id' => ['type' => 'varchar(32)', 'nullable' => false],
            'explanation' => ['type' => 'text', 'nullable' => false],
            'sort_order' => ['type' => 'int', 'nullable' => false, 'default' => '1'],
            'subject_id' => ['type' => 'int unsigned', 'nullable' => true],
            'topic_id' => ['type' => 'int unsigned', 'nullable' => true],
            'sub_topic_id' => ['type' => 'int unsigned', 'nullable' => true],
            'created_at' => ['type' => 'datetime', 'nullable' => false],
            'updated_at' => ['type' => 'datetime', 'nullable' => false],
        ],
        'cnm_checkpoint_attempts' => [
            'id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'attempt_uuid' => ['type' => 'char(36)', 'nullable' => false],
            'action_id' => ['type' => 'varchar(100)', 'nullable' => false],
            'checkpoint_id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'lesson_id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'student_id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'attempt_number' => ['type' => 'int unsigned', 'nullable' => false, 'default' => '1'],
            'status' => ['type' => 'varchar(32)', 'nullable' => false, 'default' => 'in_progress'],
            'checkpoint_version' => ['type' => 'int unsigned', 'nullable' => false, 'default' => '1'],
            'saved_answers' => ['type' => 'longtext', 'nullable' => true],
            'submitted_answers' => ['type' => 'longtext', 'nullable' => true],
            'score_percentage' => ['type' => 'decimal(5,2)', 'nullable' => false, 'default' => '0.00'],
            'score_obtained' => ['type' => 'decimal(5,2)', 'nullable' => false, 'default' => '0.00'],
            'total_questions' => ['type' => 'int unsigned', 'nullable' => false, 'default' => '0'],
            'correct_count' => ['type' => 'int unsigned', 'nullable' => false, 'default' => '0'],
            'incorrect_count' => ['type' => 'int unsigned', 'nullable' => false, 'default' => '0'],
            'unattempted_count' => ['type' => 'int unsigned', 'nullable' => false, 'default' => '0'],
            'snapshot_data' => ['type' => 'longtext', 'nullable' => true],
            'detailed_results' => ['type' => 'longtext', 'nullable' => true],
            'created_at' => ['type' => 'datetime', 'nullable' => false],
            'updated_at' => ['type' => 'datetime', 'nullable' => false],
            'submitted_at' => ['type' => 'datetime', 'nullable' => true],
        ],
    ];

    /**
     * Required indices postcondition.
     */
    protected array $requiredIndices = [
        'cnm_checkpoints' => [
            'PRIMARY',
            'idx_lesson_status',
            'idx_status',
        ],
        'cnm_checkpoint_questions' => [
            'PRIMARY',
            'idx_checkpoint_sort',
            'idx_taxonomy',
        ],
        'cnm_checkpoint_attempts' => [
            'PRIMARY',
            'uq_attempt_uuid',
            'uq_action_id',
            'uq_student_checkpoint_attempt',
            'idx_student_lesson',
            'idx_status',
        ],
    ];

    /**
     * Explicit index definitions postcondition asserting uniqueness and ordered columns.
     */
    protected array $requiredIndexDefinitions = [
        'cnm_checkpoints' => [
            'PRIMARY' => [
                'unique' => true,
                'columns' => ['id'],
            ],
            'idx_lesson_status' => [
                'unique' => false,
                'columns' => ['lesson_id', 'status'],
            ],
            'idx_status' => [
                'unique' => false,
                'columns' => ['status'],
            ],
        ],
        'cnm_checkpoint_questions' => [
            'PRIMARY' => [
                'unique' => true,
                'columns' => ['id'],
            ],
            'idx_checkpoint_sort' => [
                'unique' => false,
                'columns' => ['checkpoint_id', 'sort_order'],
            ],
            'idx_taxonomy' => [
                'unique' => false,
                'columns' => ['subject_id', 'topic_id', 'sub_topic_id'],
            ],
        ],
        'cnm_checkpoint_attempts' => [
            'PRIMARY' => [
                'unique' => true,
                'columns' => ['id'],
            ],
            'uq_attempt_uuid' => [
                'unique' => true,
                'columns' => ['attempt_uuid'],
            ],
            'uq_action_id' => [
                'unique' => true,
                'columns' => ['action_id'],
            ],
            'uq_student_checkpoint_attempt' => [
                'unique' => true,
                'columns' => ['checkpoint_id', 'student_id', 'attempt_number'],
            ],
            'idx_student_lesson' => [
                'unique' => false,
                'columns' => ['student_id', 'lesson_id'],
            ],
            'idx_status' => [
                'unique' => false,
                'columns' => ['status'],
            ],
        ],
    ];

    /**
     * Execute migration via dbDelta.
     *
     * @return void
     */
    public function up(): void {
        $charset_collate = $this->wpdb->get_charset_collate();

        $table_checkpoints = $this->wpdb->prefix . 'cnm_checkpoints';
        $sql_checkpoints = "CREATE TABLE {$table_checkpoints} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            lesson_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            passing_percentage DECIMAL(5,2) NOT NULL DEFAULT 70.00,
            version INT UNSIGNED NOT NULL DEFAULT 1,
            created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_lesson_status (lesson_id, status),
            KEY idx_status (status)
        ) {$charset_collate};";
        $this->executeDelta($sql_checkpoints);

        $table_questions = $this->wpdb->prefix . 'cnm_checkpoint_questions';
        $sql_questions = "CREATE TABLE {$table_questions} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            checkpoint_id BIGINT UNSIGNED NOT NULL,
            question_text TEXT NOT NULL,
            choices LONGTEXT NOT NULL,
            correct_choice_id VARCHAR(32) NOT NULL,
            explanation TEXT NOT NULL,
            sort_order INT NOT NULL DEFAULT 1,
            subject_id INT UNSIGNED NULL,
            topic_id INT UNSIGNED NULL,
            sub_topic_id INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_checkpoint_sort (checkpoint_id, sort_order),
            KEY idx_taxonomy (subject_id, topic_id, sub_topic_id)
        ) {$charset_collate};";
        $this->executeDelta($sql_questions);

        $table_attempts = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        $sql_attempts = "CREATE TABLE {$table_attempts} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            attempt_uuid CHAR(36) NOT NULL,
            action_id VARCHAR(100) NOT NULL,
            checkpoint_id BIGINT UNSIGNED NOT NULL,
            lesson_id BIGINT UNSIGNED NOT NULL,
            student_id BIGINT UNSIGNED NOT NULL,
            attempt_number INT UNSIGNED NOT NULL DEFAULT 1,
            status VARCHAR(32) NOT NULL DEFAULT 'in_progress',
            checkpoint_version INT UNSIGNED NOT NULL DEFAULT 1,
            saved_answers LONGTEXT NULL,
            submitted_answers LONGTEXT NULL,
            score_percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            score_obtained DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            total_questions INT UNSIGNED NOT NULL DEFAULT 0,
            correct_count INT UNSIGNED NOT NULL DEFAULT 0,
            incorrect_count INT UNSIGNED NOT NULL DEFAULT 0,
            unattempted_count INT UNSIGNED NOT NULL DEFAULT 0,
            snapshot_data LONGTEXT NULL,
            detailed_results LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            submitted_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_attempt_uuid (attempt_uuid),
            UNIQUE KEY uq_action_id (action_id),
            UNIQUE KEY uq_student_checkpoint_attempt (checkpoint_id, student_id, attempt_number),
            KEY idx_student_lesson (student_id, lesson_id),
            KEY idx_status (status)
        ) {$charset_collate};";
        $this->executeDelta($sql_attempts);
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        $prefix = $this->wpdb->prefix;
        $this->executeSql("DROP TABLE IF EXISTS {$prefix}cnm_checkpoint_attempts;");
        $this->executeSql("DROP TABLE IF EXISTS {$prefix}cnm_checkpoint_questions;");
        $this->executeSql("DROP TABLE IF EXISTS {$prefix}cnm_checkpoints;");
    }
}
