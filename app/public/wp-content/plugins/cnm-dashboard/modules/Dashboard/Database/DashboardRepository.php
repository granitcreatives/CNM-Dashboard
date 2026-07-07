<?php
namespace CNM\Dashboard\Modules\Dashboard\Database;

use CNM\Dashboard\Database\BaseRepository;

/**
 * Optimized standalone Repository query aggregation layer for the unified Student Dashboard.
 * Interacts directly with database tables using $wpdb without other repository dependencies.
 */
class DashboardRepository extends BaseRepository {
    protected string $tableName = 'cnm_readiness_states';

    /**
     * Get primary key column name.
     *
     * @return string
     */
    protected function getPrimaryKey(): string {
        return 'student_id';
    }

    /**
     * Retrieve the readiness state row directly from cnm_readiness_states.
     *
     * @param int $studentId
     * @return object|null
     */
    public function getReadinessRow(int $studentId): ?object {
        $table = $this->db->prefix . 'cnm_readiness_states';
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        );
        return $this->db->get_row($query) ?: null;
    }

    /**
     * Retrieve the rank state row (predicted and potential) directly from cnm_rank_states.
     *
     * @param int $studentId
     * @return object|null
     */
    public function getRankRow(int $studentId): ?object {
        $table = $this->db->prefix . 'cnm_rank_states';
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        );
        return $this->db->get_row($query) ?: null;
    }

    /**
     * Retrieve daily missions directly from cnm_daily_missions (limited to 3).
     *
     * @param int    $studentId
     * @param string $date
     * @return array
     */
    public function getMissions(int $studentId, string $date): array {
        $table = $this->db->prefix . 'cnm_daily_missions';
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d AND assigned_date = %s ORDER BY mission_slot ASC LIMIT 3",
            $studentId,
            $date
        );
        return $this->db->get_results($query, ARRAY_A) ?: [];
    }

    /**
     * Retrieve the 3 highest-priority active weaknesses ordered by severity/gravity.
     *
     * @param int $studentId
     * @return array
     */
    public function getWeaknesses(int $studentId): array {
        $table_nodes = $this->db->prefix . 'cnm_weakness_nodes';
        $table_sub = $this->db->prefix . 'cnm_academic_sub_topics';
        $table_topics = $this->db->prefix . 'cnm_academic_topics';
        $table_subjects = $this->db->prefix . 'cnm_academic_subjects';

        $query = $this->db->prepare(
            "SELECT n.*, s.sub_topic_name, t.topic_name, sub.subject_name
             FROM {$table_nodes} n
             JOIN {$table_sub} s ON n.sub_topic_id = s.sub_topic_id
             JOIN {$table_topics} t ON s.topic_id = t.topic_id
             JOIN {$table_subjects} sub ON t.subject_id = sub.subject_id
             WHERE n.student_id = %d AND n.node_status = %s
             ORDER BY n.gravity DESC, n.last_incorrect_at DESC
             LIMIT 3",
            $studentId,
            'Active'
        );
        return $this->db->get_results($query, ARRAY_A) ?: [];
    }

    /**
     * Retrieve daily mission completions count over the last 7 days.
     *
     * @param int $studentId
     * @return array
     */
    public function getWeeklyMissionsHistory(int $studentId): array {
        $table = $this->db->prefix . 'cnm_mission_completions';
        $query = $this->db->prepare(
            "SELECT DATE(completed_at) as comp_date, COUNT(*) as completed_count 
             FROM {$table} 
             WHERE student_id = %d 
             AND completed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             GROUP BY DATE(completed_at)
             ORDER BY comp_date ASC",
            $studentId
        );
        return $this->db->get_results($query, ARRAY_A) ?: [];
    }

    /**
     * Retrieve focus session study minutes sum over the last 7 days.
     *
     * @param int $studentId
     * @return array
     */
    public function getWeeklyStudyEngagement(int $studentId): array {
        $table = $this->db->prefix . 'cnm_focus_session_tracking';
        $query = $this->db->prepare(
            "SELECT DATE(completed_at) as comp_date, SUM(duration_minutes) as minutes 
             FROM {$table} 
             WHERE student_id = %d 
             AND completed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             GROUP BY DATE(completed_at)
             ORDER BY comp_date ASC",
            $studentId
        );
        return $this->db->get_results($query, ARRAY_A) ?: [];
    }

    /**
     * Store today's readiness snapshot.
     *
     * @param int $studentId
     * @param int $readinessScore
     * @return void
     */
    public function storeReadinessSnapshot(int $studentId, int $readinessScore): void {
        $table = $this->db->prefix . 'cnm_readiness_snapshots';
        $today = date('Y-m-d');
        $this->db->query($this->db->prepare(
            "INSERT INTO {$table} (student_id, readiness_score, snapshot_date) 
             VALUES (%d, %d, %s)
             ON DUPLICATE KEY UPDATE readiness_score = VALUES(readiness_score)",
            $studentId,
            $readinessScore,
            $today
        ));
    }

    /**
     * Retrieve readiness score snapshots over the last 7 days.
     *
     * @param int $studentId
     * @return array
     */
    public function getReadinessSnapshots(int $studentId): array {
        $table = $this->db->prefix . 'cnm_readiness_snapshots';
        $query = $this->db->prepare(
            "SELECT snapshot_date, readiness_score 
             FROM {$table} 
             WHERE student_id = %d 
             AND snapshot_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY snapshot_date ASC",
            $studentId
        );
        return $this->db->get_results($query, ARRAY_A) ?: [];
    }

    /**
     * Retrieve streaks records for the student.
     *
     * @param int $studentId
     * @return object|null
     */
    public function getStreakRow(int $studentId): ?object {
        $table = $this->db->prefix . 'cnm_streaks';
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        );
        return $this->db->get_row($query) ?: null;
    }

    /**
     * Returns array with 'assigned' and 'completed' daily missions counts.
     *
     * @param int $studentId
     * @param int $days
     * @return array
     */
    public function getMissionsHistoryCounts(int $studentId, int $days = 7): array {
        $table = $this->db->prefix . 'cnm_daily_missions';
        
        $qAssigned = $this->db->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND assigned_date >= DATE_SUB(NOW(), INTERVAL %d DAY)",
            $studentId,
            $days
        );
        $qCompleted = $this->db->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND assigned_date >= DATE_SUB(NOW(), INTERVAL %d DAY) AND (is_completed = 1 OR mission_status = 'Completed')",
            $studentId,
            $days
        );

        return [
            'assigned' => (int) $this->db->get_var($qAssigned),
            'completed' => (int) $this->db->get_var($qCompleted),
        ];
    }
}
