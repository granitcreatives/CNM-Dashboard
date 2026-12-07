<?php
namespace CNM\Dashboard\Modules\ReadinessEngine\Database;

use CNM\Dashboard\Database\BaseRepository;

/**
 * Repository for reading and writing readiness states and history logs.
 */
class ReadinessRepository extends BaseRepository {
    protected string $tableName = 'cnm_readiness_states';

    protected function getPrimaryKey(): string {
        return 'student_id';
    }

    /**
     * Find a student's readiness state.
     *
     * @param int $studentId
     * @return object|null
     */
    public function getReadinessState(int $studentId): ?object {
        $table = $this->getTableName();
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        );
        return $this->db->get_row($query) ?: null;
    }

    /**
     * Save (insert or update) the student's readiness state.
     *
     * @param array $data
     * @return bool
     */
    public function saveReadinessState(array $data): bool {
        $table = $this->getTableName();
        $studentId = (int) $data['student_id'];
        
        $validColumns = [
            'student_id',
            'readiness_score',
            'readiness_state',
            'driving_factors',
            'test_score_component',
            'mission_component',
            'weakness_component',
            'focus_component',
            'consistency_component',
            'rise_habits_component',
            'confidence_score',
            'confidence_status',
            'is_unlocked',
            'stress_level',
            'last_calculated_at'
        ];
        
        $nonNullIntColumns = [
            'readiness_score',
            'test_score_component',
            'mission_component',
            'weakness_component',
            'focus_component',
            'consistency_component',
        ];

        $dbData = [];
        foreach ($validColumns as $col) {
            if (array_key_exists($col, $data)) {
                $val = $data[$col];
                if (in_array($col, $nonNullIntColumns, true)) {
                    $val = ($val === null) ? 0 : (int) $val;
                }
                $dbData[$col] = $val;
            }
        }

        $exists = $this->getReadinessState($studentId);

        if ($exists) {
            return $this->db->update(
                $table,
                $dbData,
                ['student_id' => $studentId]
            ) !== false;
        } else {
            return $this->db->insert($table, $dbData) !== false;
        }
    }

    /**
     * Append a record to the readiness history logs.
     *
     * @param array $data
     * @return bool
     */
    public function appendReadinessHistory(array $data): bool {
        $table = $this->db->prefix . 'cnm_readiness_history';
        return (bool) $this->db->insert($table, $data);
    }

    /**
     * Get recent test scores for the student in the last X days.
     *
     * @param int $studentId
     * @param int $days
     * @return array
     */
    public function getRecentTestScores(int $studentId, int $days = 7): array {
        $table = $this->db->prefix . 'cnm_test_scores';
        $query = $this->db->prepare(
            "SELECT score_percentage, submitted_at 
             FROM {$table} 
             WHERE student_id = %d AND submitted_at >= DATE_SUB(NOW(), INTERVAL %d DAY)
             ORDER BY submitted_at DESC",
            $studentId,
            $days
        );
        return (array) $this->db->get_results($query);
    }

    /**
     * Fallback to retrieve the last X test attempts for the student overall.
     *
     * @param int $studentId
     * @param int $limit
     * @return array
     */
    public function getLastTestAttempts(int $studentId, int $limit = 5): array {
        $table = $this->db->prefix . 'cnm_test_scores';
        $query = $this->db->prepare(
            "SELECT score_percentage, submitted_at 
             FROM {$table} 
             WHERE student_id = %d 
             ORDER BY submitted_at DESC 
             LIMIT %d",
            $studentId,
            $limit
        );
        return (array) $this->db->get_results($query);
    }

    /**
     * Get focus sessions in the last X days.
     *
     * @param int $studentId
     * @param int $days
     * @return array
     */
    public function getRecentFocusSessions(int $studentId, int $days = 7): array {
        $table = $this->db->prefix . 'cnm_focus_sessions';
        $query = $this->db->prepare(
            "SELECT duration_seconds, focus_ratio, completed_at 
             FROM {$table} 
             WHERE student_id = %d AND completed_at >= DATE_SUB(NOW(), INTERVAL %d DAY)
             ORDER BY completed_at DESC",
            $studentId,
            $days
        );
        return (array) $this->db->get_results($query);
    }

    /**
     * Get daily missions assigned in the last X days.
     *
     * @param int $studentId
     * @param int $days
     * @return array
     */
    public function getRecentMissions(int $studentId, int $days = 7): array {
        $table = $this->db->prefix . 'cnm_daily_missions';
        $query = $this->db->prepare(
            "SELECT is_completed, mission_status, assigned_date 
             FROM {$table} 
             WHERE student_id = %d AND assigned_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)",
            $studentId,
            $days
        );
        return (array) $this->db->get_results($query);
    }

    /**
     * Get active weakness nodes with sub-topic names for the student.
     *
     * @param int $studentId
     * @return array
     */
    public function getActiveWeaknesses(int $studentId): array {
        $table = $this->db->prefix . 'cnm_weakness_nodes';
        $table_sub = $this->db->prefix . 'cnm_academic_sub_topics';
        $query = $this->db->prepare(
            "SELECT w.node_id, w.gravity, w.severity, s.sub_topic_name 
             FROM {$table} w
             LEFT JOIN {$table_sub} s ON w.sub_topic_id = s.sub_topic_id
             WHERE w.student_id = %d AND w.node_status = 'Active'
             ORDER BY w.gravity DESC",
            $studentId
        );
        return (array) $this->db->get_results($query);
    }

    /**
     * Get the latest stress level from brain dump aggregates.
     *
     * @param int $studentId
     * @return string
     */
    public function getLatestStressLevel(int $studentId): string {
        // Primary Source: check direct brain dump logs
        $table_logs = $this->db->prefix . 'cnm_brain_dump_logs';
        $query_logs = $this->db->prepare(
            "SELECT stress_level 
             FROM {$table_logs} 
             WHERE student_id = %d 
             ORDER BY logged_at DESC 
             LIMIT 1",
            $studentId
        );
        $result_logs = $this->db->get_row($query_logs);
        if ($result_logs && !empty($result_logs->stress_level)) {
            return (string) $result_logs->stress_level;
        }

        // Secondary Source: check brain dump aggregates
        $table = $this->db->prefix . 'cnm_brain_dump_aggregates';
        $query = $this->db->prepare(
            "SELECT stress_level 
             FROM {$table} 
             WHERE student_id = %d 
             ORDER BY analyzed_at DESC 
             LIMIT 1",
            $studentId
        );
        $result = $this->db->get_row($query);
        if ($result && !empty($result->stress_level)) {
            return (string) $result->stress_level;
        }

        // Fallback: check cnm_rewire_logs
        $table_rewire = $this->db->prefix . 'cnm_rewire_logs';
        $rewireQuery = $this->db->prepare(
            "SELECT stress_after FROM {$table_rewire} 
             WHERE student_id = %d 
             ORDER BY logged_at DESC LIMIT 1",
            $studentId
        );
        $stressVal = $this->db->get_var($rewireQuery);
        if ($stressVal !== null) {
            $val = (int) $stressVal;
            if ($val <= 3) {
                return 'Low';
            } elseif ($val <= 7) {
                return 'Medium';
            } else {
                return 'Elevated';
            }
        }

        return 'Low';
    }
}
