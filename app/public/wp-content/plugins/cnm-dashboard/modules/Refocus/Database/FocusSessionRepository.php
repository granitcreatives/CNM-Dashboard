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
}
