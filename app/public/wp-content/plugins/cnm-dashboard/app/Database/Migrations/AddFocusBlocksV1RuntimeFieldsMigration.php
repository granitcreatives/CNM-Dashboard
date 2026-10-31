<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Modules\Refocus\Database\FocusSessionRepository;

/**
 * Migration upgrading schema to 8.21.0 (additive & repeat-safe):
 * REFOCUS Focus Blocks v1 server-backed timestamped runtime, immutable mission snapshot,
 * two-tab controller concurrency, uncertain-interval separation, midnight daily attribution,
 * and finalize-action idempotency fields/indexes on `wp_cnm_focus_sessions` and
 * `wp_cnm_focus_sessions_active`.
 *
 * Not for routine rollback: revert application code and retain additive columns/indexes.
 */
class AddFocusBlocksV1RuntimeFieldsMigration extends AbstractMigration
{
    public function getVersion(): string
    {
        return '8.21.0';
    }

    protected array $requiredTables = [
        'cnm_focus_sessions',
        'cnm_focus_sessions_active',
    ];

    protected array $requiredColumns = [
        'cnm_focus_sessions' => [
            'session_id',
            'session_uuid',
            'student_id',
            'mission_id',
            'subject_label',
            'chapter_label',
            'planned_duration_seconds',
            'duration_seconds',
            'confirmed_duration_seconds',
            'reported_adjustment_seconds',
            'uncertain_excluded_seconds',
            'paused_seconds',
            'pause_count',
            'distraction_count',
            'distraction_log_json',
            'completion_status',
            'objective',
            'mission_objective_version',
            'mission_snapshot_json',
            'intervals_json',
            'daily_attribution_json',
            'finalize_action_id',
            'finalize_payload_hash',
            'notes',
            'xp_earned',
            'started_at',
            'started_at_utc',
            'completed_at',
            'completed_at_utc',
            'student_timezone',
        ],
        'cnm_focus_sessions_active' => [
            'student_id',
            'active_session_token',
            'session_uuid',
            'mission_id',
            'subject_label',
            'chapter_label',
            'planned_duration_seconds',
            'elapsed_active_seconds',
            'paused_seconds',
            'pause_count',
            'distraction_count',
            'distraction_log_json',
            'session_state',
            'objective',
            'mission_objective_version',
            'mission_snapshot_json',
            'intervals_json',
            'uncertain_interval_json',
            'reported_adjustment_seconds',
            'uncertain_excluded_seconds',
            'controller_tab_id',
            'ended_at',
            'ended_at_utc',
            'end_reason',
            'draft_reflection',
            'action_ledger_json',
            'started_at',
            'started_at_utc',
            'last_paused_at',
            'last_heartbeat_utc',
            'last_sync_at',
            'student_timezone',
            'revision',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_focus_sessions' => [
            'idx_focus_student_finalize_action',
            'idx_focus_student_uuid',
            'idx_focus_student_mission',
        ],
    ];

    public function up(): void
    {
        $charset = $this->wpdb->get_charset_collate();

        if (!$this->schemaInspector->tableExists('cnm_focus_sessions')) {
            $tableSessions = $this->prefix('cnm_focus_sessions');
            $this->executeSql("CREATE TABLE {$tableSessions} (
                session_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                session_uuid VARCHAR(64) NULL DEFAULT NULL,
                student_id BIGINT(20) UNSIGNED NOT NULL,
                mission_id VARCHAR(64) NULL DEFAULT NULL,
                subject_id INT(11) NOT NULL DEFAULT 0,
                topic_id INT(11) NOT NULL DEFAULT 0,
                sub_topic_id INT(11) NOT NULL DEFAULT 0,
                subject_label VARCHAR(80) NULL DEFAULT NULL,
                chapter_label VARCHAR(191) NULL DEFAULT NULL,
                planned_duration_seconds INT(11) NOT NULL DEFAULT 0,
                duration_seconds INT(11) NOT NULL DEFAULT 0,
                confirmed_duration_seconds INT(11) NOT NULL DEFAULT 0,
                reported_adjustment_seconds INT(11) NOT NULL DEFAULT 0,
                uncertain_excluded_seconds INT(11) NOT NULL DEFAULT 0,
                paused_seconds INT(11) NOT NULL DEFAULT 0,
                pause_count INT(11) NOT NULL DEFAULT 0,
                distraction_count INT(11) NOT NULL DEFAULT 0,
                distraction_log_json TEXT NULL,
                completion_status VARCHAR(20) NOT NULL DEFAULT 'completed',
                completion_level VARCHAR(20) NOT NULL DEFAULT 'fully',
                objective VARCHAR(255) NULL DEFAULT NULL,
                mission_objective_version INT(11) NOT NULL DEFAULT 0,
                mission_snapshot_json LONGTEXT NULL,
                intervals_json LONGTEXT NULL,
                daily_attribution_json TEXT NULL,
                finalize_action_id VARCHAR(80) NULL DEFAULT NULL,
                finalize_payload_hash VARCHAR(64) NULL DEFAULT NULL,
                questions_attempted INT(11) NOT NULL DEFAULT 0,
                questions_solved INT(11) NOT NULL DEFAULT 0,
                notes TEXT NULL,
                self_rating INT(11) NOT NULL DEFAULT 5,
                focus_ratio DECIMAL(5,2) NOT NULL DEFAULT 1.00,
                xp_earned INT(11) NOT NULL DEFAULT 0,
                started_at DATETIME NULL DEFAULT NULL,
                started_at_utc DATETIME NULL DEFAULT NULL,
                completed_at DATETIME NOT NULL,
                completed_at_utc DATETIME NULL DEFAULT NULL,
                student_timezone VARCHAR(64) NULL DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (session_id),
                KEY student_id (student_id),
                KEY completed_at (completed_at)
            ) {$charset}");
        }

        if (!$this->schemaInspector->tableExists('cnm_focus_sessions_active')) {
            $tableActive = $this->prefix('cnm_focus_sessions_active');
            $this->executeSql("CREATE TABLE {$tableActive} (
                student_id BIGINT(20) UNSIGNED NOT NULL,
                active_session_token VARCHAR(64) NOT NULL DEFAULT '',
                session_uuid VARCHAR(64) NULL DEFAULT NULL,
                mission_id VARCHAR(64) NULL DEFAULT NULL,
                subject_id INT(11) NOT NULL DEFAULT 0,
                topic_id INT(11) NOT NULL DEFAULT 0,
                sub_topic_id INT(11) NOT NULL DEFAULT 0,
                subject_label VARCHAR(80) NULL DEFAULT NULL,
                chapter_label VARCHAR(191) NULL DEFAULT NULL,
                target_duration INT(11) NOT NULL DEFAULT 0,
                remaining_seconds INT(11) NOT NULL DEFAULT 0,
                actual_duration INT(11) NOT NULL DEFAULT 0,
                planned_duration_seconds INT(11) NOT NULL DEFAULT 0,
                elapsed_active_seconds INT(11) NOT NULL DEFAULT 0,
                paused_seconds INT(11) NOT NULL DEFAULT 0,
                pause_count INT(11) NOT NULL DEFAULT 0,
                distraction_count INT(11) NOT NULL DEFAULT 0,
                distraction_log_json TEXT NULL,
                session_state VARCHAR(32) NOT NULL DEFAULT 'active',
                objective VARCHAR(255) NULL DEFAULT NULL,
                mission_objective_version INT(11) NOT NULL DEFAULT 0,
                mission_snapshot_json LONGTEXT NULL,
                intervals_json LONGTEXT NULL,
                uncertain_interval_json TEXT NULL,
                reported_adjustment_seconds INT(11) NOT NULL DEFAULT 0,
                uncertain_excluded_seconds INT(11) NOT NULL DEFAULT 0,
                controller_tab_id VARCHAR(80) NULL DEFAULT NULL,
                ended_at DATETIME NULL DEFAULT NULL,
                ended_at_utc DATETIME NULL DEFAULT NULL,
                end_reason VARCHAR(32) NULL DEFAULT NULL,
                draft_reflection TEXT NULL,
                action_ledger_json LONGTEXT NULL,
                started_at DATETIME NOT NULL,
                started_at_utc DATETIME NULL DEFAULT NULL,
                last_paused_at DATETIME NULL DEFAULT NULL,
                last_heartbeat_utc DATETIME NULL DEFAULT NULL,
                last_sync_at DATETIME NOT NULL,
                student_timezone VARCHAR(64) NULL DEFAULT NULL,
                revision INT(11) NOT NULL DEFAULT 1,
                PRIMARY KEY (student_id)
            ) {$charset}");
        }

        // 1. Repeat-safe additive columns on wp_cnm_focus_sessions
        $sessionColumns = [
            'session_uuid'                => 'varchar(64) NULL DEFAULT NULL',
            'mission_id'                  => 'varchar(64) NULL DEFAULT NULL',
            'subject_label'               => 'varchar(80) NULL DEFAULT NULL',
            'chapter_label'               => 'varchar(191) NULL DEFAULT NULL',
            'confirmed_duration_seconds'  => 'int(11) NOT NULL DEFAULT 0',
            'reported_adjustment_seconds' => 'int(11) NOT NULL DEFAULT 0',
            'uncertain_excluded_seconds'  => 'int(11) NOT NULL DEFAULT 0',
            'mission_objective_version'   => 'int(11) NOT NULL DEFAULT 0',
            'mission_snapshot_json'       => 'longtext NULL',
            'intervals_json'              => 'longtext NULL',
            'daily_attribution_json'      => 'text NULL',
            'finalize_action_id'          => 'varchar(80) NULL DEFAULT NULL',
            'finalize_payload_hash'       => 'varchar(64) NULL DEFAULT NULL',
            'started_at_utc'              => 'datetime NULL DEFAULT NULL',
            'completed_at_utc'            => 'datetime NULL DEFAULT NULL',
            'student_timezone'            => 'varchar(64) NULL DEFAULT NULL',
        ];
        foreach ($sessionColumns as $col => $def) {
            $this->addColumnIfNotExists('cnm_focus_sessions', $col, $def);
        }

        // 2. Repeat-safe additive indexes on wp_cnm_focus_sessions
        $this->addIndexIfNotExists('cnm_focus_sessions', 'idx_focus_student_finalize_action', 'INDEX', '(student_id, finalize_action_id)');
        $this->addIndexIfNotExists('cnm_focus_sessions', 'idx_focus_student_uuid', 'INDEX', '(student_id, session_uuid)');
        $this->addIndexIfNotExists('cnm_focus_sessions', 'idx_focus_student_mission', 'INDEX', '(student_id, mission_id)');

        // 3. Repeat-safe additive columns on wp_cnm_focus_sessions_active
        $activeColumns = [
            'session_uuid'                => 'varchar(64) NULL DEFAULT NULL',
            'mission_id'                  => 'varchar(64) NULL DEFAULT NULL',
            'subject_label'               => 'varchar(80) NULL DEFAULT NULL',
            'chapter_label'               => 'varchar(191) NULL DEFAULT NULL',
            'mission_objective_version'   => 'int(11) NOT NULL DEFAULT 0',
            'mission_snapshot_json'       => 'longtext NULL',
            'intervals_json'              => 'longtext NULL',
            'uncertain_interval_json'     => 'text NULL',
            'reported_adjustment_seconds' => 'int(11) NOT NULL DEFAULT 0',
            'uncertain_excluded_seconds'  => 'int(11) NOT NULL DEFAULT 0',
            'controller_tab_id'           => 'varchar(80) NULL DEFAULT NULL',
            'ended_at'                    => 'datetime NULL DEFAULT NULL',
            'ended_at_utc'                => 'datetime NULL DEFAULT NULL',
            'end_reason'                  => 'varchar(32) NULL DEFAULT NULL',
            'draft_reflection'            => 'text NULL',
            'action_ledger_json'          => 'longtext NULL',
            'started_at_utc'              => 'datetime NULL DEFAULT NULL',
            'last_heartbeat_utc'          => 'datetime NULL DEFAULT NULL',
            'student_timezone'            => 'varchar(64) NULL DEFAULT NULL',
        ];
        foreach ($activeColumns as $col => $def) {
            $this->addColumnIfNotExists('cnm_focus_sessions_active', $col, $def);
        }
    }

    public function down(): void
    {
        // Additive schema retained on rollback to preserve student focus history.
    }
}
