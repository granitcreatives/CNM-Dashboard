<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema to 8.19.0 (additive only):
 * Mentor / Tutor Workflows - immutable weekly review snapshots shared deliberately
 * by students with their assigned mentor, and mentor strategy feedback with concrete
 * suggested next actions that students can deliberately add to the canonical planner.
 *
 * - wp_cnm_mentor_shared_reviews: immutable shared review snapshots (isolated from private drafts & later draft edits).
 * - wp_cnm_mentor_review_feedback: assigned mentor feedback + concrete suggested next action + planner task linkage.
 *
 * Not for routine rollback: revert application code and keep these tables and their records.
 */
class AddMentorWorkflowTablesMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.19.0';
    }

    protected array $requiredTables = [
        'cnm_mentor_shared_reviews',
        'cnm_mentor_review_feedback',
    ];

    protected array $requiredColumns = [
        'cnm_mentor_shared_reviews' => [
            'id', 'student_id', 'mentor_id', 'week_key', 'share_version',
            'snapshot_json', 'action_id', 'payload_hash', 'is_test_fixture', 'shared_at',
        ],
        'cnm_mentor_review_feedback' => [
            'id', 'shared_review_id', 'student_id', 'mentor_id', 'week_key',
            'feedback_text', 'suggested_action_json', 'action_id', 'payload_hash',
            'added_task_id', 'added_action_id', 'added_at', 'is_test_fixture',
            'created_at', 'updated_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_mentor_shared_reviews' => ['uq_mentor_share_action', 'uq_mentor_share_ver', 'idx_mentor_share_scope'],
        'cnm_mentor_review_feedback' => ['uq_mentor_fb_action', 'idx_mentor_fb_review', 'idx_mentor_fb_student'],
    ];

    public function up(): void {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();

        $shares = $this->prefix('cnm_mentor_shared_reviews');
        $this->executeDelta("CREATE TABLE {$shares} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            student_id bigint(20) unsigned NOT NULL,
            mentor_id bigint(20) unsigned NOT NULL,
            week_key varchar(16) NOT NULL,
            share_version int(10) unsigned NOT NULL DEFAULT 1,
            snapshot_json longtext NOT NULL,
            action_id varchar(128) NOT NULL,
            payload_hash varchar(64) NOT NULL,
            is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
            shared_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_mentor_share_action (student_id, action_id),
            UNIQUE KEY uq_mentor_share_ver (student_id, week_key, share_version),
            KEY idx_mentor_share_scope (mentor_id, student_id, week_key)
        ) {$charset};");

        $feedback = $this->prefix('cnm_mentor_review_feedback');
        $this->executeDelta("CREATE TABLE {$feedback} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            shared_review_id bigint(20) unsigned NOT NULL,
            student_id bigint(20) unsigned NOT NULL,
            mentor_id bigint(20) unsigned NOT NULL,
            week_key varchar(16) NOT NULL,
            feedback_text text NOT NULL,
            suggested_action_json longtext NOT NULL,
            action_id varchar(128) NOT NULL,
            payload_hash varchar(64) NOT NULL,
            added_task_id varchar(64) NULL,
            added_action_id varchar(128) NULL,
            added_at datetime NULL,
            is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_mentor_fb_action (mentor_id, action_id),
            KEY idx_mentor_fb_review (shared_review_id),
            KEY idx_mentor_fb_student (student_id, week_key)
        ) {$charset};");
    }

    public function down(): void {
        // Explicit, non-routine reversal only. Normal rollback retains these additive tables and records.
        foreach (['cnm_mentor_review_feedback', 'cnm_mentor_shared_reviews'] as $t) {
            $this->wpdb->query('DROP TABLE IF EXISTS `' . $this->prefix($t) . '`');
        }
    }
}
