<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema with Shared Programme Spine tables (additive & repeat-safe):
 * Registers canonical tables for REINFORCE, REWIRE, and RISE so Wave 1-3 swarm cells
 * never touch TableInstaller.php or DatabaseServiceProvider.php and never execute constructor DDL:
 * 1. `wp_cnm_reinforce_drills`: Timed sectional/speed drills, marking rules, frozen question snapshots, and results.
 * 2. `wp_cnm_reinforce_resources`: Published cheat sheets, concept diagrams, formula sheets, and strategy cards.
 * 3. `wp_cnm_rewire_entries`: Private reflective logs (Inner Critic, Learning Ledger, Win Log, MVD, Script, Audits).
 * 4. `wp_cnm_rewire_contracts`: 90-Minute Study Contracts, MVD commitments, and Reset protocols.
 * 5. `wp_cnm_rewire_mentor_snapshots`: Deliberate opt-in immutable mentor snapshots isolated from private drafts.
 * 6. `wp_cnm_rise_rehearsal_attempts`: Timed rehearsal attempts, setup checklists, authoritative timers, and debriefs.
 * 7. `wp_cnm_rise_exam_plans`: Exam-day logistics plans, pacing strategies, calm protocols, and recall exercises.
 */
class AddProgrammeSpineV1TablesMigration extends AbstractMigration
{
    public function getVersion(): string
    {
        return '8.25.5';
    }

    protected array $requiredTables = [
        'cnm_reinforce_drills',
        'cnm_reinforce_resources',
        'cnm_rewire_entries',
        'cnm_rewire_contracts',
        'cnm_rewire_mentor_snapshots',
        'cnm_rise_rehearsal_attempts',
        'cnm_rise_exam_plans',
    ];

    protected array $requiredColumns = [
        'cnm_reinforce_drills' => [
            'id',
            'drill_uid',
            'student_id',
            'course_id',
            'lesson_id',
            'checkpoint_id',
            'drill_type',
            'title',
            'subject_key',
            'topic_id',
            'sub_topic_id',
            'duration_seconds',
            'elapsed_seconds',
            'status',
            'marking_rules_json',
            'questions_snapshot_json',
            'answers_json',
            'results_json',
            'score_obtained',
            'max_score',
            'correct_count',
            'incorrect_count',
            'unanswered_count',
            'version',
            'action_id',
            'action_ledger_json',
            'started_at',
            'completed_at',
            'is_test_fixture',
            'created_at',
            'updated_at',
        ],
        'cnm_reinforce_resources' => [
            'id',
            'resource_uid',
            'course_id',
            'lesson_id',
            'sub_topic_id',
            'subject_key',
            'chapter_title',
            'resource_type',
            'title',
            'summary',
            'content_json',
            'file_url',
            'status',
            'sort_order',
            'is_test_fixture',
            'created_at',
            'updated_at',
        ],
        'cnm_rewire_entries' => [
            'id',
            'entry_uid',
            'student_id',
            'entry_type',
            'title',
            'status',
            'payload_json',
            'is_private',
            'version',
            'action_id',
            'occurred_date',
            'is_test_fixture',
            'created_at',
            'updated_at',
        ],
        'cnm_rewire_contracts' => [
            'id',
            'contract_uid',
            'student_id',
            'contract_type',
            'title',
            'duration_minutes',
            'status',
            'contract_json',
            'outcome_json',
            'linked_task_id',
            'version',
            'action_id',
            'action_ledger_json',
            'signed_at',
            'completed_at',
            'is_test_fixture',
            'created_at',
            'updated_at',
        ],
        'cnm_rewire_mentor_snapshots' => [
            'id',
            'snapshot_uid',
            'student_id',
            'mentor_id',
            'share_version',
            'included_sections_json',
            'snapshot_json',
            'student_note',
            'mentor_feedback_json',
            'status',
            'action_id',
            'payload_hash',
            'is_test_fixture',
            'shared_at',
            'updated_at',
        ],
        'cnm_rise_rehearsal_attempts' => [
            'id',
            'attempt_uid',
            'student_id',
            'rehearsal_id',
            'rehearsal_type',
            'title',
            'exam_type',
            'duration_seconds',
            'elapsed_seconds',
            'status',
            'setup_checklist_json',
            'marking_rules_json',
            'questions_snapshot_json',
            'responses_json',
            'flags_json',
            'timing_breakdown_json',
            'score_summary_json',
            'debrief_reflection_json',
            'score_obtained',
            'max_score',
            'version',
            'action_id',
            'action_ledger_json',
            'started_at',
            'submitted_at',
            'is_test_fixture',
            'created_at',
            'updated_at',
        ],
        'cnm_rise_exam_plans' => [
            'id',
            'plan_uid',
            'student_id',
            'exam_type',
            'logistics_checklist_json',
            'section_strategy_json',
            'calm_protocol_json',
            'recall_exercises_json',
            'linked_planner_tasks_json',
            'version',
            'action_id',
            'action_ledger_json',
            'is_test_fixture',
            'created_at',
            'updated_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_reinforce_drills' => [
            'uq_drill_uid',
            'idx_student_status',
            'idx_student_lesson',
        ],
        'cnm_reinforce_resources' => [
            'uq_resource_uid',
            'idx_status_subject',
            'idx_lesson_id',
        ],
        'cnm_rewire_entries' => [
            'uq_entry_uid',
            'idx_student_type',
        ],
        'cnm_rewire_contracts' => [
            'uq_contract_uid',
            'idx_student_status',
        ],
        'cnm_rewire_mentor_snapshots' => [
            'uq_snapshot_uid',
            'uq_student_share_action',
            'idx_student_mentor',
        ],
        'cnm_rise_rehearsal_attempts' => [
            'uq_attempt_uid',
            'idx_student_status',
        ],
        'cnm_rise_exam_plans' => [
            'uq_student_plan',
            'uq_plan_uid',
        ],
    ];

    /**
     * Check whether all spine tables already exist in the current database.
     */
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

        $charsetCollate = $this->wpdb->get_charset_collate();

        // 1. wp_cnm_reinforce_drills
        $tDrills = $this->prefix('cnm_reinforce_drills');
        $sqlDrills = "CREATE TABLE {$tDrills} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            drill_uid varchar(64) NOT NULL,
            student_id bigint(20) unsigned NOT NULL,
            course_id bigint(20) unsigned NOT NULL DEFAULT 0,
            lesson_id bigint(20) unsigned NOT NULL DEFAULT 0,
            checkpoint_id bigint(20) unsigned NOT NULL DEFAULT 0,
            drill_type varchar(32) NOT NULL DEFAULT 'sectional',
            title varchar(255) NOT NULL DEFAULT '',
            subject_key varchar(64) NOT NULL DEFAULT '',
            topic_id bigint(20) unsigned NULL DEFAULT NULL,
            sub_topic_id bigint(20) unsigned NULL DEFAULT NULL,
            duration_seconds int(10) unsigned NOT NULL DEFAULT 900,
            elapsed_seconds int(10) unsigned NOT NULL DEFAULT 0,
            status varchar(24) NOT NULL DEFAULT 'in_progress',
            marking_rules_json longtext NULL,
            questions_snapshot_json longtext NULL,
            answers_json longtext NULL,
            results_json longtext NULL,
            score_obtained decimal(8,2) NOT NULL DEFAULT 0.00,
            max_score decimal(8,2) NOT NULL DEFAULT 0.00,
            correct_count int(10) unsigned NOT NULL DEFAULT 0,
            incorrect_count int(10) unsigned NOT NULL DEFAULT 0,
            unanswered_count int(10) unsigned NOT NULL DEFAULT 0,
            version int(10) unsigned NOT NULL DEFAULT 1,
            action_id varchar(128) NOT NULL DEFAULT '',
            action_ledger_json longtext NULL,
            started_at datetime NULL DEFAULT NULL,
            completed_at datetime NULL DEFAULT NULL,
            is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_drill_uid (drill_uid),
            KEY idx_student_status (student_id, status),
            KEY idx_student_lesson (student_id, lesson_id)
        ) {$charsetCollate};";
        dbDelta($sqlDrills);
        if (!$this->schemaInspector->tableExists('cnm_reinforce_drills')) {
            $this->executeSql($sqlDrills);
        }

        // 2. wp_cnm_reinforce_resources
        $tResources = $this->prefix('cnm_reinforce_resources');
        $sqlResources = "CREATE TABLE {$tResources} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            resource_uid varchar(64) NOT NULL,
            course_id bigint(20) unsigned NOT NULL DEFAULT 0,
            lesson_id bigint(20) unsigned NOT NULL DEFAULT 0,
            sub_topic_id bigint(20) unsigned NULL DEFAULT NULL,
            subject_key varchar(64) NOT NULL DEFAULT '',
            chapter_title varchar(255) NOT NULL DEFAULT '',
            resource_type varchar(32) NOT NULL DEFAULT 'cheat_sheet',
            title varchar(255) NOT NULL,
            summary text NULL,
            content_json longtext NULL,
            file_url varchar(512) NULL DEFAULT NULL,
            status varchar(24) NOT NULL DEFAULT 'published',
            sort_order int(10) unsigned NOT NULL DEFAULT 1,
            is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_resource_uid (resource_uid),
            KEY idx_status_subject (status, subject_key),
            KEY idx_lesson_id (lesson_id)
        ) {$charsetCollate};";
        dbDelta($sqlResources);
        if (!$this->schemaInspector->tableExists('cnm_reinforce_resources')) {
            $this->executeSql($sqlResources);
        }

        // 3. wp_cnm_rewire_entries
        $tEntries = $this->prefix('cnm_rewire_entries');
        $sqlEntries = "CREATE TABLE {$tEntries} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            entry_uid varchar(64) NOT NULL,
            student_id bigint(20) unsigned NOT NULL,
            entry_type varchar(40) NOT NULL,
            title varchar(255) NOT NULL DEFAULT '',
            status varchar(24) NOT NULL DEFAULT 'active',
            payload_json longtext NOT NULL,
            is_private tinyint(1) NOT NULL DEFAULT 1,
            version int(10) unsigned NOT NULL DEFAULT 1,
            action_id varchar(128) NOT NULL DEFAULT '',
            occurred_date date NULL DEFAULT NULL,
            is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_entry_uid (entry_uid),
            KEY idx_student_type (student_id, entry_type)
        ) {$charsetCollate};";
        dbDelta($sqlEntries);
        if (!$this->schemaInspector->tableExists('cnm_rewire_entries')) {
            $this->executeSql($sqlEntries);
        }

        // 4. wp_cnm_rewire_contracts
        $tContracts = $this->prefix('cnm_rewire_contracts');
        $sqlContracts = "CREATE TABLE {$tContracts} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            contract_uid varchar(64) NOT NULL,
            student_id bigint(20) unsigned NOT NULL,
            contract_type varchar(40) NOT NULL DEFAULT 'study_block_contract',
            title varchar(255) NOT NULL DEFAULT '',
            duration_minutes int(10) unsigned NOT NULL DEFAULT 90,
            status varchar(24) NOT NULL DEFAULT 'active',
            contract_json longtext NOT NULL,
            outcome_json longtext NULL,
            linked_task_id varchar(64) NULL DEFAULT NULL,
            version int(10) unsigned NOT NULL DEFAULT 1,
            action_id varchar(128) NOT NULL DEFAULT '',
            action_ledger_json longtext NULL,
            signed_at datetime NULL DEFAULT NULL,
            completed_at datetime NULL DEFAULT NULL,
            is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_contract_uid (contract_uid),
            KEY idx_student_status (student_id, status)
        ) {$charsetCollate};";
        dbDelta($sqlContracts);
        if (!$this->schemaInspector->tableExists('cnm_rewire_contracts')) {
            $this->executeSql($sqlContracts);
        }

        // 5. wp_cnm_rewire_mentor_snapshots
        $tSnapshots = $this->prefix('cnm_rewire_mentor_snapshots');
        $sqlSnapshots = "CREATE TABLE {$tSnapshots} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            snapshot_uid varchar(64) NOT NULL,
            student_id bigint(20) unsigned NOT NULL,
            mentor_id bigint(20) unsigned NOT NULL DEFAULT 0,
            share_version int(10) unsigned NOT NULL DEFAULT 1,
            included_sections_json longtext NOT NULL,
            snapshot_json longtext NOT NULL,
            student_note text NULL,
            mentor_feedback_json longtext NULL,
            status varchar(32) NOT NULL DEFAULT 'shared',
            action_id varchar(128) NOT NULL,
            payload_hash varchar(64) NOT NULL DEFAULT '',
            is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
            shared_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_snapshot_uid (snapshot_uid),
            UNIQUE KEY uq_student_share_action (student_id, action_id),
            KEY idx_student_mentor (student_id, mentor_id)
        ) {$charsetCollate};";
        dbDelta($sqlSnapshots);
        if (!$this->schemaInspector->tableExists('cnm_rewire_mentor_snapshots')) {
            $this->executeSql($sqlSnapshots);
        }

        // 6. wp_cnm_rise_rehearsal_attempts
        $tRehearsals = $this->prefix('cnm_rise_rehearsal_attempts');
        $sqlRehearsals = "CREATE TABLE {$tRehearsals} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            attempt_uid varchar(64) NOT NULL,
            student_id bigint(20) unsigned NOT NULL,
            rehearsal_id bigint(20) unsigned NOT NULL DEFAULT 0,
            rehearsal_type varchar(32) NOT NULL DEFAULT 'sectional',
            title varchar(255) NOT NULL DEFAULT '',
            exam_type varchar(32) NOT NULL DEFAULT 'JEE',
            duration_seconds int(10) unsigned NOT NULL DEFAULT 3600,
            elapsed_seconds int(10) unsigned NOT NULL DEFAULT 0,
            status varchar(24) NOT NULL DEFAULT 'setup',
            setup_checklist_json longtext NULL,
            marking_rules_json longtext NULL,
            questions_snapshot_json longtext NULL,
            responses_json longtext NULL,
            flags_json longtext NULL,
            timing_breakdown_json longtext NULL,
            score_summary_json longtext NULL,
            debrief_reflection_json longtext NULL,
            score_obtained decimal(8,2) NOT NULL DEFAULT 0.00,
            max_score decimal(8,2) NOT NULL DEFAULT 0.00,
            version int(10) unsigned NOT NULL DEFAULT 1,
            action_id varchar(128) NOT NULL DEFAULT '',
            action_ledger_json longtext NULL,
            started_at datetime NULL DEFAULT NULL,
            submitted_at datetime NULL DEFAULT NULL,
            is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_attempt_uid (attempt_uid),
            KEY idx_student_status (student_id, status)
        ) {$charsetCollate};";
        dbDelta($sqlRehearsals);
        if (!$this->schemaInspector->tableExists('cnm_rise_rehearsal_attempts')) {
            $this->executeSql($sqlRehearsals);
        }

        // 7. wp_cnm_rise_exam_plans
        $tExamPlans = $this->prefix('cnm_rise_exam_plans');
        $sqlExamPlans = "CREATE TABLE {$tExamPlans} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            plan_uid varchar(64) NOT NULL,
            student_id bigint(20) unsigned NOT NULL,
            exam_type varchar(32) NOT NULL DEFAULT 'JEE',
            logistics_checklist_json longtext NULL,
            section_strategy_json longtext NULL,
            calm_protocol_json longtext NULL,
            recall_exercises_json longtext NULL,
            linked_planner_tasks_json longtext NULL,
            version int(10) unsigned NOT NULL DEFAULT 1,
            action_id varchar(128) NOT NULL DEFAULT '',
            action_ledger_json longtext NULL,
            is_test_fixture tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_student_plan (student_id, exam_type),
            UNIQUE KEY uq_plan_uid (plan_uid)
        ) {$charsetCollate};";
        dbDelta($sqlExamPlans);
        if (!$this->schemaInspector->tableExists('cnm_rise_exam_plans')) {
            $this->executeSql($sqlExamPlans);
        }
    }

    public function down(): void
    {
        foreach ($this->requiredTables as $t) {
            $this->wpdb->query('DROP TABLE IF EXISTS `' . $this->prefix($t) . '`');
        }
    }
}
