<?php
namespace CNM\Dashboard\Modules\Refocus\Database;

use CNM\Dashboard\Database\BaseRepository;

/**
 * Repository for reading and writing cnm_focus_sessions records.
 */
class FocusSessionRepository extends BaseRepository {
    protected string $tableName = 'cnm_focus_sessions';

    protected function getPrimaryKey(): string {
        return 'session_id';
    }

    /**
     * Get recent focus sessions with taxonomy metadata.
     *
     * @param int $studentId
     * @param int $limit
     * @return array
     */
    public function getHistory(int $studentId, int $limit = 20): array {
        $table = $this->getTableName();
        $table_sub = $this->db->prefix . 'cnm_academic_sub_topics';
        $table_topics = $this->db->prefix . 'cnm_academic_topics';
        $table_subjects = $this->db->prefix . 'cnm_academic_subjects';

        $query = $this->db->prepare(
            "SELECT s.*, sub.sub_topic_name, t.topic_name, subj.subject_name
             FROM {$table} s
             LEFT JOIN {$table_sub} sub ON s.sub_topic_id = sub.sub_topic_id
             LEFT JOIN {$table_topics} t ON s.topic_id = t.topic_id
             LEFT JOIN {$table_subjects} subj ON s.subject_id = subj.subject_id
             WHERE s.student_id = %d
             ORDER BY s.completed_at DESC
             LIMIT %d",
            $studentId,
            $limit
        );

        return $this->db->get_results($query) ?: [];
    }

    /**
     * Get a single focus session by ID with taxonomy metadata.
     *
     * @param int $sessionId
     * @return object|null
     */
    public function findWithMetadata(int $sessionId): ?object {
        $table = $this->getTableName();
        $table_sub = $this->db->prefix . 'cnm_academic_sub_topics';
        $table_topics = $this->db->prefix . 'cnm_academic_topics';
        $table_subjects = $this->db->prefix . 'cnm_academic_subjects';

        $query = $this->db->prepare(
            "SELECT s.*, sub.sub_topic_name, t.topic_name, subj.subject_name
             FROM {$table} s
             LEFT JOIN {$table_sub} sub ON s.sub_topic_id = sub.sub_topic_id
             LEFT JOIN {$table_topics} t ON s.topic_id = t.topic_id
             LEFT JOIN {$table_subjects} subj ON s.subject_id = subj.subject_id
             WHERE s.session_id = %d LIMIT 1",
            $sessionId
        );

        return $this->db->get_row($query) ?: null;
    }

    /**
     * Get all focus sessions for a student with taxonomy metadata.
     *
     * @param int $studentId
     * @return array
     */
    public function getAllWithMetadata(int $studentId): array {
        $table = $this->getTableName();
        $table_sub = $this->db->prefix . 'cnm_academic_sub_topics';
        $table_topics = $this->db->prefix . 'cnm_academic_topics';
        $table_subjects = $this->db->prefix . 'cnm_academic_subjects';

        $query = $this->db->prepare(
            "SELECT s.*, sub.sub_topic_name, t.topic_name, subj.subject_name
             FROM {$table} s
             LEFT JOIN {$table_sub} sub ON s.sub_topic_id = sub.sub_topic_id
             LEFT JOIN {$table_topics} t ON s.topic_id = t.topic_id
             LEFT JOIN {$table_subjects} subj ON s.subject_id = subj.subject_id
             WHERE s.student_id = %d
             ORDER BY s.completed_at DESC",
            $studentId
        );

        return $this->db->get_results($query) ?: [];
    }
    /**
     * Save/upsert active recovery state for a student.
     *
     * @param int   $studentId
     * @param array $state
     * @return bool
     */
    public function saveActiveState(int $studentId, array $state): bool {
        $table = $this->db->prefix . 'cnm_focus_sessions_active';
        $exists = $this->getActiveState($studentId);

        $state['student_id'] = $studentId;
        $state['last_sync_at'] = current_time('mysql');

        if ($exists) {
            return $this->db->update($table, $state, ['student_id' => $studentId]) !== false;
        }

        return $this->db->insert($table, $state) !== false;
    }

    /**
     * Get active recovery state for a student.
     *
     * @param int $studentId
     * @return object|null
     */
    public function getActiveState(int $studentId): ?object {
        $table = $this->db->prefix . 'cnm_focus_sessions_active';
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        );
        return $this->db->get_row($query) ?: null;
    }

    /**
     * Delete active recovery state for a student.
     *
     * @param int $studentId
     * @return bool
     */
    public function deleteActiveState(int $studentId): bool {
        $table = $this->db->prefix . 'cnm_focus_sessions_active';
        return $this->db->delete($table, ['student_id' => $studentId]) !== false;
    }

    /**
     * Get today's execution summary for a student.
     *
     * @param int $studentId
     * @return array
     */
    public function getTodayExecutionSummary(int $studentId): array {
        $table = $this->getTableName();
        
        $tz = function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone(date_default_timezone_get() ?: 'UTC');
        $now = new \DateTimeImmutable('now', $tz);
        $todayStart = $now->setTime(0, 0, 0)->format('Y-m-d H:i:s');
        $todayEnd   = $now->setTime(23, 59, 59)->format('Y-m-d H:i:s');

        $query = $this->db->prepare(
            "SELECT 
                COUNT(*) as completed_blocks,
                COALESCE(SUM(duration_seconds), 0) as total_seconds
             FROM {$table}
             WHERE student_id = %d
               AND completion_status IN ('completed', 'finished_early')
               AND COALESCE(NULLIF(completed_at, '0000-00-00 00:00:00'), started_at) >= %s
               AND COALESCE(NULLIF(completed_at, '0000-00-00 00:00:00'), started_at) <= %s",
            $studentId,
            $todayStart,
            $todayEnd
        );

        $row = $this->db->get_row($query);

        $blocks = (int)($row->completed_blocks ?? 0);
        $totalSecs = (int)($row->total_seconds ?? 0);
        $focusedMins = round($totalSecs / 60, 1);
        if ($focusedMins == (int)$focusedMins) {
            $focusedMins = (int)$focusedMins;
        }

        return [
            'completed_blocks' => $blocks,
            'focused_minutes'  => $focusedMins,
            'total_seconds'    => $totalSecs
        ];
    }

    /**
     * Get weekly execution summary for a student (Monday 00:00:00 through Sunday 23:59:59 in local timezone).
     *
     * @param int $studentId
     * @return array
     */
    public function getWeeklyExecutionSummary(int $studentId): array {
        $table = $this->getTableName();
        
        $tz = function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone(date_default_timezone_get() ?: 'UTC');
        $now = new \DateTimeImmutable('now', $tz);

        $daysFromMonday = (int)$now->format('N') - 1;
        $mondayStart = $now->sub(new \DateInterval("P{$daysFromMonday}D"))->setTime(0, 0, 0)->format('Y-m-d H:i:s');
        $sundayEnd   = $now->sub(new \DateInterval("P{$daysFromMonday}D"))->add(new \DateInterval("P6D"))->setTime(23, 59, 59)->format('Y-m-d H:i:s');

        $query = $this->db->prepare(
            "SELECT 
                COUNT(*) as completed_blocks,
                COALESCE(SUM(duration_seconds), 0) as total_seconds
             FROM {$table}
             WHERE student_id = %d
               AND completion_status IN ('completed', 'finished_early')
               AND COALESCE(NULLIF(completed_at, '0000-00-00 00:00:00'), started_at) >= %s
               AND COALESCE(NULLIF(completed_at, '0000-00-00 00:00:00'), started_at) <= %s",
            $studentId,
            $mondayStart,
            $sundayEnd
        );

        $row = $this->db->get_row($query);

        $blocks = (int)($row->completed_blocks ?? 0);
        $totalSecs = (int)($row->total_seconds ?? 0);
        $focusedMins = round($totalSecs / 60, 1);
        if ($focusedMins == (int)$focusedMins) {
            $focusedMins = (int)$focusedMins;
        }
        $focusedHours = round($totalSecs / 3600, 1);

        return [
            'completed_blocks' => $blocks,
            'focused_minutes'  => $focusedMins,
            'focused_hours'    => $focusedHours,
            'total_seconds'    => $totalSecs
        ];
    }

    /**
     * Ensure database tables for Focus Block Launcher exist with additive non-destructive column migrations.
     *
     * @param object|null $wpdb
     * @return string Main table name.
     */
    public static function ensureFocusSessionTablesSchema($wpdb = null): string {
        if (!$wpdb) {
            global $wpdb;
        }

        $tableSessions = $wpdb->prefix . 'cnm_focus_sessions';
        $tableActive   = $wpdb->prefix . 'cnm_focus_sessions_active';
        $charsetCollate = method_exists($wpdb, 'get_charset_collate') ? $wpdb->get_charset_collate() : 'DEFAULT CHARACTER SET utf8mb4';

        $oldSuppress = false;
        if (method_exists($wpdb, 'suppress_errors')) {
            $oldSuppress = $wpdb->suppress_errors(true);
        }

        // 1. Create main focus sessions table if not exists
        $sqlSessions = "CREATE TABLE IF NOT EXISTS {$tableSessions} (
            session_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            session_uuid VARCHAR(64) NULL,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            mission_id VARCHAR(64) NULL,
            subject_id INT(11) DEFAULT 0 NOT NULL,
            topic_id INT(11) DEFAULT 0 NOT NULL,
            sub_topic_id INT(11) DEFAULT 0 NOT NULL,
            planned_duration_seconds INT(11) NOT NULL,
            duration_seconds INT(11) NOT NULL,
            paused_seconds INT(11) DEFAULT 0 NOT NULL,
            pause_count INT(11) DEFAULT 0 NOT NULL,
            distraction_count INT(11) DEFAULT 0 NOT NULL,
            distraction_log_json TEXT NULL,
            completion_status VARCHAR(20) DEFAULT 'completed' NOT NULL,
            completion_level VARCHAR(20) DEFAULT 'fully' NOT NULL,
            objective VARCHAR(255) NULL,
            questions_attempted INT(11) DEFAULT 0 NOT NULL,
            questions_solved INT(11) DEFAULT 0 NOT NULL,
            notes TEXT NULL,
            self_rating INT(11) NULL DEFAULT NULL,
            xp_earned INT(11) DEFAULT 0 NOT NULL,
            started_at DATETIME NULL,
            completed_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY (session_id),
            KEY student_id (student_id),
            KEY completed_at (completed_at)
        ) {$charsetCollate};";

        // 2. Create active session singleton recovery table if not exists
        $sqlActive = "CREATE TABLE IF NOT EXISTS {$tableActive} (
            student_id BIGINT(20) UNSIGNED NOT NULL,
            active_session_token VARCHAR(64) NOT NULL,
            mission_id VARCHAR(64) NULL,
            subject_id INT(11) DEFAULT 0 NOT NULL,
            topic_id INT(11) DEFAULT 0 NOT NULL,
            sub_topic_id INT(11) DEFAULT 0 NOT NULL,
            planned_duration_seconds INT(11) NOT NULL,
            elapsed_active_seconds INT(11) DEFAULT 0 NOT NULL,
            paused_seconds INT(11) DEFAULT 0 NOT NULL,
            pause_count INT(11) DEFAULT 0 NOT NULL,
            distraction_count INT(11) DEFAULT 0 NOT NULL,
            distraction_log_json TEXT NULL,
            session_state VARCHAR(20) DEFAULT 'active' NOT NULL,
            objective VARCHAR(255) NULL,
            started_at DATETIME NOT NULL,
            last_paused_at DATETIME NULL,
            last_sync_at DATETIME NOT NULL,
            revision INT(11) DEFAULT 1 NOT NULL,
            PRIMARY KEY (student_id)
        ) {$charsetCollate};";

        $wpdb->query($sqlSessions);
        $wpdb->query($sqlActive);

        // Additive columns check for cnm_focus_sessions
        $colsSessions = [
            'session_uuid'                => "VARCHAR(64) NULL",
            'mission_id'                  => "VARCHAR(64) NULL",
            'subject_id'                  => "INT(11) DEFAULT 0 NOT NULL",
            'topic_id'                    => "INT(11) DEFAULT 0 NOT NULL",
            'sub_topic_id'                => "INT(11) DEFAULT 0 NOT NULL",
            'subject_label'               => "VARCHAR(80) NULL",
            'chapter_label'               => "VARCHAR(191) NULL",
            'planned_duration_seconds'    => "INT(11) NOT NULL DEFAULT 0",
            'duration_seconds'            => "INT(11) NOT NULL DEFAULT 0",
            'confirmed_duration_seconds'  => "INT(11) DEFAULT 0 NOT NULL",
            'reported_adjustment_seconds' => "INT(11) DEFAULT 0 NOT NULL",
            'uncertain_excluded_seconds'  => "INT(11) DEFAULT 0 NOT NULL",
            'paused_seconds'              => "INT(11) DEFAULT 0 NOT NULL",
            'pause_count'                 => "INT(11) DEFAULT 0 NOT NULL",
            'distraction_count'           => "INT(11) DEFAULT 0 NOT NULL",
            'distraction_log_json'        => "TEXT NULL",
            'completion_status'           => "VARCHAR(20) DEFAULT 'completed' NOT NULL",
            'completion_level'            => "VARCHAR(20) DEFAULT 'fully' NOT NULL",
            'objective'                   => "VARCHAR(255) NULL",
            'mission_objective_version'   => "INT(11) DEFAULT 0 NOT NULL",
            'mission_snapshot_json'       => "LONGTEXT NULL",
            'intervals_json'              => "LONGTEXT NULL",
            'daily_attribution_json'      => "TEXT NULL",
            'finalize_action_id'          => "VARCHAR(80) NULL",
            'finalize_payload_hash'       => "VARCHAR(64) NULL",
            'questions_attempted'         => "INT(11) DEFAULT 0 NOT NULL",
            'questions_solved'            => "INT(11) DEFAULT 0 NOT NULL",
            'notes'                       => "TEXT NULL",
            'self_rating'                 => "INT(11) NULL DEFAULT NULL",
            'xp_earned'                   => "INT(11) DEFAULT 0 NOT NULL",
            'started_at'                  => "DATETIME NULL",
            'started_at_utc'              => "DATETIME NULL",
            'completed_at_utc'            => "DATETIME NULL",
            'student_timezone'            => "VARCHAR(64) NULL"
        ];
        foreach ($colsSessions as $col => $def) {
            $check = $wpdb->get_row("SHOW COLUMNS FROM {$tableSessions} LIKE '{$col}'");
            if (!$check) {
                $wpdb->query("ALTER TABLE {$tableSessions} ADD COLUMN {$col} {$def}");
            }
        }

        // Ensure self_rating permits explicit NULL (unrated) without altering historical row values
        $selfRatingCol = $wpdb->get_row("SHOW COLUMNS FROM {$tableSessions} LIKE 'self_rating'");
        if ($selfRatingCol && (strtoupper((string) ($selfRatingCol->Null ?? '')) !== 'YES' || ($selfRatingCol->Default ?? null) !== null)) {
            $wpdb->query("ALTER TABLE {$tableSessions} MODIFY COLUMN self_rating INT(11) NULL DEFAULT NULL");
        }

        // Repeat-safe additive indexes on cnm_focus_sessions
        $indexesSessions = [
            'idx_focus_student_finalize_action' => '(student_id, finalize_action_id)',
            'idx_focus_student_uuid'            => '(student_id, session_uuid)',
            'idx_focus_student_mission'         => '(student_id, mission_id)',
        ];
        foreach ($indexesSessions as $idxName => $idxCols) {
            $idxExists = $wpdb->get_row("SHOW INDEX FROM {$tableSessions} WHERE Key_name = '{$idxName}'");
            if (!$idxExists) {
                $wpdb->query("ALTER TABLE {$tableSessions} ADD INDEX {$idxName} {$idxCols}");
            }
        }

        // Additive columns check for cnm_focus_sessions_active
        $colsActive = [
            'active_session_token'        => "VARCHAR(64) NOT NULL DEFAULT ''",
            'session_uuid'                => "VARCHAR(64) NULL",
            'mission_id'                  => "VARCHAR(64) NULL",
            'subject_id'                  => "INT(11) DEFAULT 0 NOT NULL",
            'topic_id'                    => "INT(11) DEFAULT 0 NOT NULL",
            'sub_topic_id'                => "INT(11) DEFAULT 0 NOT NULL",
            'subject_label'               => "VARCHAR(80) NULL",
            'chapter_label'               => "VARCHAR(191) NULL",
            'planned_duration_seconds'    => "INT(11) NOT NULL DEFAULT 0",
            'elapsed_active_seconds'      => "INT(11) DEFAULT 0 NOT NULL",
            'paused_seconds'              => "INT(11) DEFAULT 0 NOT NULL",
            'pause_count'                 => "INT(11) DEFAULT 0 NOT NULL",
            'distraction_count'           => "INT(11) DEFAULT 0 NOT NULL",
            'distraction_log_json'        => "TEXT NULL",
            'session_state'               => "VARCHAR(32) DEFAULT 'active' NOT NULL",
            'objective'                   => "VARCHAR(255) NULL",
            'mission_objective_version'   => "INT(11) DEFAULT 0 NOT NULL",
            'mission_snapshot_json'       => "LONGTEXT NULL",
            'intervals_json'              => "LONGTEXT NULL",
            'uncertain_interval_json'     => "TEXT NULL",
            'reported_adjustment_seconds' => "INT(11) DEFAULT 0 NOT NULL",
            'uncertain_excluded_seconds'  => "INT(11) DEFAULT 0 NOT NULL",
            'controller_tab_id'           => "VARCHAR(80) NULL",
            'ended_at'                    => "DATETIME NULL",
            'ended_at_utc'                => "DATETIME NULL",
            'end_reason'                  => "VARCHAR(32) NULL",
            'draft_reflection'            => "TEXT NULL",
            'action_ledger_json'          => "LONGTEXT NULL",
            'started_at'                  => "DATETIME NULL",
            'started_at_utc'              => "DATETIME NULL",
            'last_paused_at'              => "DATETIME NULL",
            'last_heartbeat_utc'          => "DATETIME NULL",
            'last_sync_at'                => "DATETIME NULL",
            'student_timezone'            => "VARCHAR(64) NULL",
            'revision'                    => "INT(11) DEFAULT 1 NOT NULL"
        ];
        foreach ($colsActive as $col => $def) {
            $check = $wpdb->get_row("SHOW COLUMNS FROM {$tableActive} LIKE '{$col}'");
            if (!$check) {
                $wpdb->query("ALTER TABLE {$tableActive} ADD COLUMN {$col} {$def}");
            }
        }

        if (method_exists($wpdb, 'suppress_errors')) {
            $wpdb->suppress_errors($oldSuppress);
        }

        return $tableSessions;
    }
}
