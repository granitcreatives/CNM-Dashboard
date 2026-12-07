<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration 8.29.0 — NTA CBT Question Bank, Mock Tests, Attempts & 5-State Responses.
 *
 * Strictly additive InnoDB / utf8mb4 schema creating:
 *  - wp_cnm_cbt_questions
 *  - wp_cnm_cbt_tests
 *  - wp_cnm_cbt_test_questions
 *  - wp_cnm_cbt_attempts
 *  - wp_cnm_cbt_responses
 */
class AddCbtQuestionBankAndTestsMigration extends AbstractMigration
{
    public function getVersion(): string
    {
        return '8.29.0';
    }

    public function getDescription(): string
    {
        return 'Create DB-backed NTA CBT question bank, mock test blueprints, test-question mappings, timed attempts, and 5-state NTA responses tables.';
    }

    protected array $requiredTables = [
        'cnm_cbt_questions',
        'cnm_cbt_tests',
        'cnm_cbt_test_questions',
        'cnm_cbt_attempts',
        'cnm_cbt_responses',
    ];

    protected array $requiredColumns = [
        'cnm_cbt_questions' => [
            'id',
            'question_uid',
            'exam_stream',
            'subject',
            'chapter_key',
            'question_type',
            'section_code',
            'difficulty',
            'pyq_year',
            'stem_en',
            'stem_hi',
            'options_json',
            'correct_answer_json',
            'solution_en',
            'solution_hi',
            'diagram_url',
            'marks_correct',
            'marks_negative',
            'partial_marking',
            'is_published',
            'created_at',
            'updated_at',
        ],
        'cnm_cbt_tests' => [
            'id',
            'test_slug',
            'title',
            'exam_stream',
            'blueprint_type',
            'duration_minutes',
            'total_questions',
            'max_marks',
            'subject_order_json',
            'marking_scheme_json',
            'is_published',
            'created_at',
            'updated_at',
        ],
        'cnm_cbt_test_questions' => [
            'id',
            'test_id',
            'question_id',
            'subject',
            'section_code',
            'question_order',
        ],
        'cnm_cbt_attempts' => [
            'id',
            'attempt_uid',
            'test_id',
            'student_id',
            'status',
            'started_at',
            'submitted_at',
            'elapsed_seconds',
            'total_marks',
            'max_marks',
            'accuracy_pct',
            'estimated_percentile',
            'subject_breakdown_json',
            'created_at',
            'updated_at',
        ],
        'cnm_cbt_responses' => [
            'id',
            'attempt_id',
            'question_id',
            'nta_state',
            'response_json',
            'time_spent_seconds',
            'is_correct',
            'marks_awarded',
            'updated_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_cbt_questions' => [
            'uq_question_uid',
            'idx_stream_subject',
            'idx_chapter_key',
        ],
        'cnm_cbt_tests' => [
            'uq_test_slug',
            'idx_stream_published',
        ],
        'cnm_cbt_test_questions' => [
            'uq_test_question_order',
            'idx_test_subject',
            'idx_question_id',
        ],
        'cnm_cbt_attempts' => [
            'uq_attempt_uid',
            'idx_student_status',
            'idx_test_status',
        ],
        'cnm_cbt_responses' => [
            'uq_attempt_question',
            'idx_attempt_state',
        ],
    ];

    public function isInstalled(): bool
    {
        foreach ($this->requiredTables as $table) {
            if (!$this->schemaInspector->tableExists($table)) {
                return false;
            }
        }
        return true;
    }

    public function up(): void
    {
        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $charsetCollate = trim((string) $this->wpdb->get_charset_collate());
        if ($charsetCollate === '') {
            $charsetCollate = 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        }
        $tableOptions = "ENGINE=InnoDB {$charsetCollate}";

        $tQuestions     = $this->prefix('cnm_cbt_questions');
        $tTests         = $this->prefix('cnm_cbt_tests');
        $tTestQuestions = $this->prefix('cnm_cbt_test_questions');
        $tAttempts      = $this->prefix('cnm_cbt_attempts');
        $tResponses     = $this->prefix('cnm_cbt_responses');

        $sqlQuestions = "CREATE TABLE {$tQuestions} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            question_uid varchar(64) NOT NULL,
            exam_stream varchar(24) NOT NULL DEFAULT 'JEE_MAIN',
            subject varchar(32) NOT NULL,
            chapter_key varchar(128) NOT NULL,
            question_type varchar(24) NOT NULL DEFAULT 'mcq_single',
            section_code varchar(8) NOT NULL DEFAULT 'A',
            difficulty varchar(16) NOT NULL DEFAULT 'medium',
            pyq_year smallint(5) unsigned NULL DEFAULT NULL,
            stem_en longtext NOT NULL,
            stem_hi longtext NULL,
            options_json longtext NULL,
            correct_answer_json text NOT NULL,
            solution_en longtext NULL,
            solution_hi longtext NULL,
            diagram_url varchar(512) NULL DEFAULT NULL,
            marks_correct decimal(5,2) NOT NULL DEFAULT 4.00,
            marks_negative decimal(5,2) NOT NULL DEFAULT -1.00,
            partial_marking tinyint(1) NOT NULL DEFAULT 0,
            is_published tinyint(1) NOT NULL DEFAULT 1,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_question_uid (question_uid),
            KEY idx_stream_subject (exam_stream, subject, is_published),
            KEY idx_chapter_key (chapter_key)
        ) {$tableOptions};";

        $sqlTests = "CREATE TABLE {$tTests} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            test_slug varchar(96) NOT NULL,
            title varchar(255) NOT NULL,
            exam_stream varchar(24) NOT NULL DEFAULT 'JEE_MAIN',
            blueprint_type varchar(24) NOT NULL DEFAULT 'full_180min',
            duration_minutes smallint(5) unsigned NOT NULL DEFAULT 180,
            total_questions smallint(5) unsigned NOT NULL DEFAULT 0,
            max_marks decimal(7,2) NOT NULL DEFAULT 300.00,
            subject_order_json text NULL,
            marking_scheme_json text NULL,
            is_published tinyint(1) NOT NULL DEFAULT 1,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_test_slug (test_slug),
            KEY idx_stream_published (exam_stream, is_published)
        ) {$tableOptions};";

        $sqlTestQuestions = "CREATE TABLE {$tTestQuestions} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            test_id bigint(20) unsigned NOT NULL,
            question_id bigint(20) unsigned NOT NULL,
            subject varchar(32) NOT NULL,
            section_code varchar(8) NOT NULL DEFAULT 'A',
            question_order smallint(5) unsigned NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_test_question_order (test_id, question_order),
            KEY idx_test_subject (test_id, subject, section_code),
            KEY idx_question_id (question_id)
        ) {$tableOptions};";

        $sqlAttempts = "CREATE TABLE {$tAttempts} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            attempt_uid varchar(64) NOT NULL,
            test_id bigint(20) unsigned NOT NULL,
            student_id bigint(20) unsigned NOT NULL,
            status varchar(24) NOT NULL DEFAULT 'in_progress',
            started_at datetime NOT NULL,
            submitted_at datetime NULL DEFAULT NULL,
            elapsed_seconds int(11) unsigned NOT NULL DEFAULT 0,
            total_marks decimal(7,2) NOT NULL DEFAULT 0.00,
            max_marks decimal(7,2) NOT NULL DEFAULT 0.00,
            accuracy_pct decimal(5,2) NOT NULL DEFAULT 0.00,
            estimated_percentile decimal(6,3) NULL DEFAULT NULL,
            subject_breakdown_json longtext NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_attempt_uid (attempt_uid),
            KEY idx_student_status (student_id, status),
            KEY idx_test_status (test_id, status)
        ) {$tableOptions};";

        $sqlResponses = "CREATE TABLE {$tResponses} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            attempt_id bigint(20) unsigned NOT NULL,
            question_id bigint(20) unsigned NOT NULL,
            nta_state varchar(24) NOT NULL DEFAULT 'not_visited',
            response_json text NULL,
            time_spent_seconds int(11) unsigned NOT NULL DEFAULT 0,
            is_correct tinyint(1) NULL DEFAULT NULL,
            marks_awarded decimal(5,2) NOT NULL DEFAULT 0.00,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_attempt_question (attempt_id, question_id),
            KEY idx_attempt_state (attempt_id, nta_state)
        ) {$tableOptions};";

        $statements = [
            'cnm_cbt_questions'      => $sqlQuestions,
            'cnm_cbt_tests'          => $sqlTests,
            'cnm_cbt_test_questions' => $sqlTestQuestions,
            'cnm_cbt_attempts'       => $sqlAttempts,
            'cnm_cbt_responses'      => $sqlResponses,
        ];

        foreach ($statements as $shortName => $sql) {
            dbDelta($sql);
            if (!$this->schemaInspector->tableExists($shortName)) {
                $this->executeSql($sql);
            }
        }

        // Explicitly guarantee every required index exists
        $this->addIndexIfNotExists('cnm_cbt_questions', 'uq_question_uid', 'UNIQUE', '(question_uid)');
        $this->addIndexIfNotExists('cnm_cbt_questions', 'idx_stream_subject', 'INDEX', '(exam_stream, subject, is_published)');
        $this->addIndexIfNotExists('cnm_cbt_questions', 'idx_chapter_key', 'INDEX', '(chapter_key)');

        $this->addIndexIfNotExists('cnm_cbt_tests', 'uq_test_slug', 'UNIQUE', '(test_slug)');
        $this->addIndexIfNotExists('cnm_cbt_tests', 'idx_stream_published', 'INDEX', '(exam_stream, is_published)');

        $this->addIndexIfNotExists('cnm_cbt_test_questions', 'uq_test_question_order', 'UNIQUE', '(test_id, question_order)');
        $this->addIndexIfNotExists('cnm_cbt_test_questions', 'idx_test_subject', 'INDEX', '(test_id, subject, section_code)');
        $this->addIndexIfNotExists('cnm_cbt_test_questions', 'idx_question_id', 'INDEX', '(question_id)');

        $this->addIndexIfNotExists('cnm_cbt_attempts', 'uq_attempt_uid', 'UNIQUE', '(attempt_uid)');
        $this->addIndexIfNotExists('cnm_cbt_attempts', 'idx_student_status', 'INDEX', '(student_id, status)');
        $this->addIndexIfNotExists('cnm_cbt_attempts', 'idx_test_status', 'INDEX', '(test_id, status)');

        $this->addIndexIfNotExists('cnm_cbt_responses', 'uq_attempt_question', 'UNIQUE', '(attempt_id, question_id)');
        $this->addIndexIfNotExists('cnm_cbt_responses', 'idx_attempt_state', 'INDEX', '(attempt_id, nta_state)');
    }

    public function down(): void
    {
        // Additive schema migration; preserve student CBT attempts and authored question bank on rollback.
    }
}
