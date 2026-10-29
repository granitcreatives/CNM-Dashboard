<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema to 8.18.0 (additive only):
 * REINFORCE academic loop - independent attempt vs assisted vs solution-viewed evidence,
 * and later reassessment of captured mistakes.
 *
 * - wp_cnm_checkpoint_questions.hint (nullable): optional hint shown only after an independent attempt.
 * - wp_cnm_practice_events: append-only engagement log (first_answer / hint_viewed / solution_viewed).
 * - wp_cnm_practice_reassessments: one frozen reassessment item per captured mistake.
 * - wp_cnm_practice_reassessment_attempts: idempotent reassessment answers (unique action_id).
 *
 * Not for routine rollback: revert application code and keep these tables and their records.
 */
class AddReinforcePracticeLoopMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.18.0';
    }

    protected array $requiredTables = [
        'cnm_practice_events',
        'cnm_practice_reassessments',
        'cnm_practice_reassessment_attempts',
    ];

    protected array $requiredColumns = [
        'cnm_checkpoint_questions' => ['hint'],
        'cnm_practice_events' => [
            'id', 'student_id', 'lesson_id', 'checkpoint_id', 'attempt_number', 'question_id',
            'event_type', 'choice_id', 'bypassed_attempt', 'action_id', 'created_at',
        ],
        'cnm_practice_reassessments' => [
            'id', 'student_id', 'checkpoint_id', 'lesson_id', 'question_id', 'question_version',
            'source_attempt_id', 'review_item_uid', 'question_snapshot', 'status', 'due_date',
            'attempt_count', 'passed_at', 'created_at', 'updated_at',
        ],
        'cnm_practice_reassessment_attempts' => [
            'id', 'reassessment_id', 'student_id', 'action_id', 'choice_id', 'is_correct', 'created_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_practice_events' => ['uq_practice_action', 'idx_practice_scope'],
        'cnm_practice_reassessments' => ['uq_reassess_identity', 'idx_reassess_student'],
        'cnm_practice_reassessment_attempts' => ['uq_reassess_attempt_action', 'idx_reassess_attempt'],
    ];

    public function up(): void {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();

        $this->addColumnIfNotExists('cnm_checkpoint_questions', 'hint', 'text NULL');

        $events = $this->prefix('cnm_practice_events');
        $this->executeDelta("CREATE TABLE {$events} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            student_id bigint(20) unsigned NOT NULL,
            lesson_id bigint(20) unsigned NOT NULL,
            checkpoint_id bigint(20) unsigned NOT NULL,
            attempt_number int(10) unsigned NOT NULL DEFAULT 1,
            question_id bigint(20) unsigned NOT NULL,
            event_type varchar(32) NOT NULL,
            choice_id varchar(64) NULL,
            bypassed_attempt tinyint(1) NOT NULL DEFAULT 0,
            action_id varchar(128) NOT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_practice_action (student_id, action_id),
            KEY idx_practice_scope (student_id, checkpoint_id, attempt_number, question_id)
        ) {$charset};");

        $reassess = $this->prefix('cnm_practice_reassessments');
        $this->executeDelta("CREATE TABLE {$reassess} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            student_id bigint(20) unsigned NOT NULL,
            checkpoint_id bigint(20) unsigned NOT NULL,
            lesson_id bigint(20) unsigned NOT NULL,
            question_id bigint(20) unsigned NOT NULL,
            question_version int(10) unsigned NOT NULL DEFAULT 1,
            source_attempt_id bigint(20) unsigned NOT NULL DEFAULT 0,
            review_item_uid varchar(64) NULL,
            question_snapshot longtext NOT NULL,
            status varchar(16) NOT NULL DEFAULT 'pending',
            due_date date NOT NULL,
            attempt_count int(10) unsigned NOT NULL DEFAULT 0,
            passed_at datetime NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_reassess_identity (student_id, checkpoint_id, question_id, question_version),
            KEY idx_reassess_student (student_id, lesson_id, status)
        ) {$charset};");

        $attempts = $this->prefix('cnm_practice_reassessment_attempts');
        $this->executeDelta("CREATE TABLE {$attempts} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            reassessment_id bigint(20) unsigned NOT NULL,
            student_id bigint(20) unsigned NOT NULL,
            action_id varchar(128) NOT NULL,
            choice_id varchar(64) NOT NULL,
            is_correct tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_reassess_attempt_action (student_id, action_id),
            KEY idx_reassess_attempt (reassessment_id)
        ) {$charset};");
    }

    public function down(): void {
        // Explicit, non-routine reversal only. Normal rollback retains these additive tables and records.
        foreach (['cnm_practice_reassessment_attempts', 'cnm_practice_reassessments', 'cnm_practice_events'] as $t) {
            $this->wpdb->query('DROP TABLE IF EXISTS `' . $this->prefix($t) . '`');
        }
        $this->dropColumnIfExists('cnm_checkpoint_questions', 'hint');
    }
}
