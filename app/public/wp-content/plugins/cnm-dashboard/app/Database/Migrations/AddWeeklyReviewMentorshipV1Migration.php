<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema to 8.23.0 (additive & repeat-safe):
 * 1. Creates `wp_cnm_weekly_reviews` for REFOCUS Weekly Review & Mentorship v1:
 *    - Independent `review_status` (`not_started`, `draft`, `completed`) and
 *      `mentorship_status` (`not_shared`, `awaiting_feedback`, `feedback_available`, `discussion_closed`).
 *    - 3-step state (`current_step`, `reflection_json`, `proposals_draft_json`, `applied_adjustments_json`).
 *    - Frozen completed review snapshot (`evidence_snapshot_json`) and explicit dated amendments (`amendments_json`).
 *    - Durable operation ledger (`action_ledger_json`) and optimistic concurrency (`version`).
 * 2. Extends existing `wp_cnm_mentor_shared_reviews` and `wp_cnm_mentor_review_feedback`
 *    additively for privacy flags, clarification questions, multi-proposal actions,
 *    contextual discussion threads, and student proposal decisions while preserving
 *    all 8.19.0 mentoring contracts.
 */
class AddWeeklyReviewMentorshipV1Migration extends AbstractMigration
{
    public function getVersion(): string
    {
        return '8.23.0';
    }

    protected array $requiredTables = [
        'cnm_weekly_reviews',
        'cnm_mentor_shared_reviews',
        'cnm_mentor_review_feedback',
    ];

    protected array $requiredColumns = [
        'cnm_weekly_reviews' => [
            'id',
            'student_id',
            'week_key',
            'week_start_date',
            'week_end_date',
            'review_status',
            'mentorship_status',
            'current_step',
            'reflection_json',
            'proposals_draft_json',
            'applied_adjustments_json',
            'evidence_snapshot_json',
            'amendments_json',
            'action_ledger_json',
            'version',
            'completed_at',
            'is_test_fixture',
            'created_at',
            'updated_at',
        ],
        'cnm_mentor_shared_reviews' => [
            'id',
            'student_id',
            'mentor_id',
            'week_key',
            'share_version',
            'snapshot_json',
            'action_id',
            'payload_hash',
            'discussion_status',
            'privacy_flags_json',
            'discussion_thread_json',
            'is_test_fixture',
            'shared_at',
        ],
        'cnm_mentor_review_feedback' => [
            'id',
            'shared_review_id',
            'student_id',
            'mentor_id',
            'week_key',
            'feedback_text',
            'clarification_question',
            'suggested_action_json',
            'proposals_json',
            'student_decisions_json',
            'feedback_version',
            'action_id',
            'payload_hash',
            'added_task_id',
            'added_action_id',
            'added_at',
            'is_test_fixture',
            'created_at',
            'updated_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_weekly_reviews' => [
            'uq_student_week',
            'idx_student_status',
        ],
    ];

    public function up(): void
    {
        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $charsetCollate = $this->wpdb->get_charset_collate();
        $tWeeklyReviews = $this->prefix('cnm_weekly_reviews');

        $sql = "CREATE TABLE {$tWeeklyReviews} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            student_id bigint(20) unsigned NOT NULL,
            week_key varchar(16) NOT NULL,
            week_start_date date NOT NULL,
            week_end_date date NOT NULL,
            review_status varchar(24) NOT NULL DEFAULT 'not_started',
            mentorship_status varchar(32) NOT NULL DEFAULT 'not_shared',
            current_step tinyint(3) unsigned NOT NULL DEFAULT 1,
            reflection_json longtext NULL,
            proposals_draft_json longtext NULL,
            applied_adjustments_json longtext NULL,
            evidence_snapshot_json longtext NULL,
            amendments_json longtext NULL,
            action_ledger_json longtext NULL,
            version int(10) unsigned NOT NULL DEFAULT 1,
            completed_at datetime NULL DEFAULT NULL,
            is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_student_week (student_id, week_key),
            KEY idx_student_status (student_id, review_status)
        ) {$charsetCollate};";

        dbDelta($sql);

        if (!$this->schemaInspector->tableExists('cnm_weekly_reviews')) {
            $this->executeSql($sql);
        }

        $this->addIndexIfNotExists('cnm_weekly_reviews', 'uq_student_week', 'UNIQUE', '(student_id, week_key)');
        $this->addIndexIfNotExists('cnm_weekly_reviews', 'idx_student_status', 'INDEX', '(student_id, review_status)');

        if ($this->schemaInspector->tableExists('cnm_mentor_shared_reviews')) {
            $sharedCols = [
                'discussion_status'      => "varchar(32) NOT NULL DEFAULT 'awaiting_feedback'",
                'privacy_flags_json'     => 'longtext NULL',
                'discussion_thread_json' => 'longtext NULL',
            ];
            foreach ($sharedCols as $col => $def) {
                $this->addColumnIfNotExists('cnm_mentor_shared_reviews', $col, $def);
            }
        }

        if ($this->schemaInspector->tableExists('cnm_mentor_review_feedback')) {
            $feedbackCols = [
                'clarification_question' => 'text NULL',
                'proposals_json'         => 'longtext NULL',
                'student_decisions_json' => 'longtext NULL',
                'feedback_version'       => 'int(10) unsigned NOT NULL DEFAULT 1',
            ];
            foreach ($feedbackCols as $col => $def) {
                $this->addColumnIfNotExists('cnm_mentor_review_feedback', $col, $def);
            }
        }
    }

    public function down(): void
    {
        // Forward-only additive schema retained on rollback to preserve student weekly review history.
    }
}
