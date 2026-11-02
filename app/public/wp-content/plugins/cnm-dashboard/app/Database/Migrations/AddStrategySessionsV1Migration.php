<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema to 8.24.0 (additive & repeat-safe):
 * 1. Creates `wp_cnm_strategy_session_specs` to store authored REFOCUS Strategy Session
 *    metadata attached to canonical `wp_cnm_course_lessons` rows:
 *    - `session_version`, `category`, `learning_outcome`, `is_introductory`
 *    - `chapters_json`, `captions_json`, `materials_json`
 *    - `exercise_spec_json` (explicit prompt, supported_tool, application_mode)
 *    - `recommendation_rules_json` (deterministic evidence-based triggers)
 * 2. Creates `wp_cnm_strategy_applications` to store student exercise drafts,
 *    saved applications, confirmed planner task handoffs, student-reported trials,
 *    follow-up outcomes/notes, authorised evidence links, stopped reasons,
 *    optimistic concurrency (`version`), and durable action receipts (`action_ledger_json`).
 */
class AddStrategySessionsV1Migration extends AbstractMigration
{
    public function getVersion(): string
    {
        return '8.24.0';
    }

    protected array $requiredTables = [
        'cnm_strategy_session_specs',
        'cnm_strategy_applications',
    ];

    protected array $requiredColumns = [
        'cnm_strategy_session_specs' => [
            'id',
            'lesson_id',
            'course_id',
            'session_version',
            'category',
            'learning_outcome',
            'is_introductory',
            'chapters_json',
            'captions_json',
            'materials_json',
            'exercise_spec_json',
            'recommendation_rules_json',
            'is_test_fixture',
            'created_at',
            'updated_at',
        ],
        'cnm_strategy_applications' => [
            'id',
            'application_uid',
            'student_id',
            'course_id',
            'session_id',
            'lesson_id',
            'session_version',
            'content_version',
            'exercise_version',
            'method_title',
            'session_title_snapshot',
            'session_category_snapshot',
            'supported_tool',
            'application_mode',
            'exercise_status',
            'application_status',
            'feedback_outcome',
            'chosen_action_text',
            'linked_task_id',
            'linked_task_baseline_json',
            'linked_task_snapshot_json',
            'proposed_task_change_json',
            'confirmed_task_change_json',
            'planner_handoff_status',
            'applied_planner_revision',
            'target_date',
            'explicit_target_date',
            'tried_reported_at',
            'is_student_reported_trial',
            'follow_up_change_note',
            'follow_up_recorded_at',
            'follow_up_updated_at',
            'follow_up_history_json',
            'linked_evidence_json',
            'stopped_reason',
            'stopped_at',
            'last_action_id',
            'last_action_hash',
            'version',
            'action_ledger_json',
            'is_test_fixture',
            'created_at',
            'updated_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_strategy_session_specs' => [
            'uq_lesson_id',
            'idx_course_category',
        ],
        'cnm_strategy_applications' => [
            'uq_application_uid',
            'idx_student_lesson',
            'idx_student_session',
            'idx_student_status',
        ],
    ];

    public function up(): void
    {
        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $charsetCollate = $this->wpdb->get_charset_collate();
        $tSpecs = $this->prefix('cnm_strategy_session_specs');
        $tApps = $this->prefix('cnm_strategy_applications');

        $sqlSpecs = "CREATE TABLE {$tSpecs} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            lesson_id bigint(20) unsigned NOT NULL,
            course_id bigint(20) unsigned NOT NULL,
            session_version int(10) unsigned NOT NULL DEFAULT 1,
            category varchar(100) NOT NULL DEFAULT 'Planning',
            learning_outcome text NULL,
            is_introductory tinyint(1) NOT NULL DEFAULT 0,
            chapters_json longtext NULL,
            captions_json longtext NULL,
            materials_json longtext NULL,
            exercise_spec_json longtext NULL,
            recommendation_rules_json longtext NULL,
            is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_lesson_id (lesson_id),
            KEY idx_course_category (course_id, category)
        ) {$charsetCollate};";

        $sqlApps = "CREATE TABLE {$tApps} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            application_uid varchar(64) NOT NULL,
            student_id bigint(20) unsigned NOT NULL,
            course_id bigint(20) unsigned NOT NULL DEFAULT 0,
            session_id bigint(20) unsigned NOT NULL DEFAULT 0,
            lesson_id bigint(20) unsigned NOT NULL DEFAULT 0,
            session_version int(10) unsigned NOT NULL DEFAULT 1,
            content_version int(10) unsigned NOT NULL DEFAULT 1,
            exercise_version int(10) unsigned NOT NULL DEFAULT 1,
            method_title varchar(255) NOT NULL DEFAULT '',
            session_title_snapshot varchar(255) NOT NULL DEFAULT '',
            session_category_snapshot varchar(100) NULL DEFAULT NULL,
            supported_tool varchar(64) NOT NULL DEFAULT 'none',
            application_mode varchar(64) NOT NULL DEFAULT 'standalone_method',
            exercise_status varchar(24) NOT NULL DEFAULT 'draft',
            application_status varchar(32) NOT NULL DEFAULT 'chosen',
            feedback_outcome varchar(32) NULL DEFAULT NULL,
            chosen_action_text text NULL,
            linked_task_id varchar(64) NULL DEFAULT NULL,
            linked_task_baseline_json longtext NULL,
            linked_task_snapshot_json longtext NULL,
            proposed_task_change_json longtext NULL,
            confirmed_task_change_json longtext NULL,
            planner_handoff_status varchar(32) NOT NULL DEFAULT 'none',
            applied_planner_revision int(10) unsigned NULL DEFAULT NULL,
            target_date date NULL DEFAULT NULL,
            explicit_target_date date NULL DEFAULT NULL,
            tried_reported_at datetime NULL DEFAULT NULL,
            is_student_reported_trial tinyint(1) NOT NULL DEFAULT 0,
            follow_up_change_note text NULL,
            follow_up_recorded_at datetime NULL DEFAULT NULL,
            follow_up_updated_at datetime NULL DEFAULT NULL,
            follow_up_history_json longtext NULL,
            linked_evidence_json longtext NULL,
            stopped_reason text NULL,
            stopped_at datetime NULL DEFAULT NULL,
            last_action_id varchar(128) NULL DEFAULT NULL,
            last_action_hash varchar(64) NULL DEFAULT NULL,
            version int(10) unsigned NOT NULL DEFAULT 1,
            action_ledger_json longtext NULL,
            is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_application_uid (application_uid),
            KEY idx_student_lesson (student_id, lesson_id),
            KEY idx_student_session (student_id, session_id),
            KEY idx_student_status (student_id, application_status)
        ) {$charsetCollate};";

        dbDelta($sqlSpecs);
        dbDelta($sqlApps);

        if (!$this->schemaInspector->tableExists('cnm_strategy_session_specs')) {
            $this->executeSql($sqlSpecs);
        }
        if (!$this->schemaInspector->tableExists('cnm_strategy_applications')) {
            $this->executeSql($sqlApps);
        }

        // Ensure any columns added during iterative schema setup exist even if table was created earlier
        $this->addColumnIfNotExists('cnm_strategy_applications', 'session_id', 'bigint(20) unsigned NOT NULL DEFAULT 0 AFTER course_id');
        $this->addColumnIfNotExists('cnm_strategy_applications', 'lesson_id', 'bigint(20) unsigned NOT NULL DEFAULT 0 AFTER session_id');
        $this->addColumnIfNotExists('cnm_strategy_applications', 'content_version', 'int(10) unsigned NOT NULL DEFAULT 1 AFTER session_version');
        $this->addColumnIfNotExists('cnm_strategy_applications', 'exercise_version', 'int(10) unsigned NOT NULL DEFAULT 1 AFTER content_version');
        $this->addColumnIfNotExists('cnm_strategy_applications', 'linked_task_snapshot_json', 'longtext NULL AFTER linked_task_baseline_json');
        $this->addColumnIfNotExists('cnm_strategy_applications', 'planner_handoff_status', "varchar(32) NOT NULL DEFAULT 'none' AFTER confirmed_task_change_json");
        $this->addColumnIfNotExists('cnm_strategy_applications', 'applied_planner_revision', 'int(10) unsigned NULL DEFAULT NULL AFTER planner_handoff_status');
        $this->addColumnIfNotExists('cnm_strategy_applications', 'explicit_target_date', 'date NULL DEFAULT NULL AFTER target_date');
        $this->addColumnIfNotExists('cnm_strategy_applications', 'last_action_id', 'varchar(128) NULL DEFAULT NULL AFTER stopped_at');
        $this->addColumnIfNotExists('cnm_strategy_applications', 'last_action_hash', 'varchar(64) NULL DEFAULT NULL AFTER last_action_id');

        $this->addIndexIfNotExists('cnm_strategy_session_specs', 'uq_lesson_id', 'UNIQUE', '(lesson_id)');
        $this->addIndexIfNotExists('cnm_strategy_session_specs', 'idx_course_category', 'INDEX', '(course_id, category)');

        $this->addIndexIfNotExists('cnm_strategy_applications', 'uq_application_uid', 'UNIQUE', '(application_uid)');
        $this->addIndexIfNotExists('cnm_strategy_applications', 'idx_student_lesson', 'INDEX', '(student_id, lesson_id)');
        $this->addIndexIfNotExists('cnm_strategy_applications', 'idx_student_session', 'INDEX', '(student_id, session_id)');
        $this->addIndexIfNotExists('cnm_strategy_applications', 'idx_student_status', 'INDEX', '(student_id, application_status)');
    }

    public function down(): void
    {
        // Forward-only additive schema retained on rollback to preserve student strategy applications and history.
    }
}
