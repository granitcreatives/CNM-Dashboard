<?php
namespace CNM\Dashboard\Modules\PotentialRankEngine\Database;

use CNM\Dashboard\Database\BaseRepository;

/**
 * Repository for Potential Rank operations, reading raw data sources directly.
 */
class PotentialRankRepository extends BaseRepository {
    protected string $tableName = 'cnm_rank_states';

    protected function getPrimaryKey(): string {
        return 'student_id';
    }

    /**
     * Retrieve the current rank state.
     *
     * @param int $studentId
     * @return object|null
     */
    public function getRankState(int $studentId): ?object {
        $table = $this->getTableName();
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        );
        return $this->db->get_row($query) ?: null;
    }

    /**
     * Save the potential rank columns to the read model cnm_rank_states.
     *
     * @param int   $studentId
     * @param array $data
     * @return bool
     */
    public function savePotentialRankState(int $studentId, array $data): bool {
        $table = $this->getTableName();
        
        // Ensure row exists
        $exists = $this->getRankState($studentId);
        if (!$exists) {
            $insertData = [
                'student_id' => $studentId,
                'predicted_rank' => 'Foundation Band (Top 50%+)',
                'preparation_tier' => 'Bronze',
                'trajectory' => 'Stable',
                'potential_rank' => $data['potential_rank'],
                'potential_tier' => $data['potential_tier'],
                'potential_rank_score' => $data['potential_rank_score'],
                'biggest_unlock_factor' => $data['biggest_unlock_factor'],
                'potential_explanation' => $data['potential_explanation'],
                'potential_rank_unlocked' => isset($data['potential_rank_unlocked']) ? (int) $data['potential_rank_unlocked'] : 0,
                'last_calculated_at' => current_time('mysql'),
            ];
            return (bool) $this->db->insert($table, $insertData);
        }

        $updateData = [
            'potential_rank' => $data['potential_rank'],
            'potential_tier' => $data['potential_tier'],
            'potential_rank_score' => $data['potential_rank_score'],
            'biggest_unlock_factor' => $data['biggest_unlock_factor'],
            'potential_explanation' => $data['potential_explanation'],
            'potential_rank_unlocked' => isset($data['potential_rank_unlocked']) ? (int) $data['potential_rank_unlocked'] : 0,
            'last_calculated_at' => current_time('mysql'),
        ];

        return (bool) $this->db->update(
            $table,
            $updateData,
            ['student_id' => $studentId]
        );
    }

    /**
     * Append record to the separate potential rank history table.
     *
     * @param array $data
     * @return bool
     */
    public function appendPotentialRankHistory(array $data): bool {
        $table = $this->db->prefix . 'cnm_potential_rank_history';
        return (bool) $this->db->insert($table, $data);
    }

    /**
     * Fetch active weaknesses for the student from cnm_weakness_nodes.
     *
     * @param int $studentId
     * @return array
     */
    public function getActiveWeaknesses(int $studentId): array {
        $table = $this->db->prefix . 'cnm_weakness_nodes';
        $query = $this->db->prepare(
            "SELECT gravity, confidence_score 
             FROM {$table} 
             WHERE student_id = %d AND node_status = 'Active'",
            $studentId
        );
        return (array) $this->db->get_results($query);
    }

    /**
     * Fetch daily mission counts for last X days.
     * Returns array with 'assigned' and 'completed' counts.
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

    /**
     * Fetch dates of focus sessions, test attempts, and completed missions over the last X days.
     *
     * @param int $studentId
     * @param int $days
     * @return array Unique date strings
     */
    public function getMeaningfulStudyDates(int $studentId, int $days = 7): array {
        $table_tests = $this->db->prefix . 'cnm_test_scores';
        $table_focus = $this->db->prefix . 'cnm_focus_sessions';
        $table_missions = $this->db->prefix . 'cnm_daily_missions';

        // 1. Focus sessions >= 25 mins (1500 seconds)
        $qFocus = $this->db->prepare(
            "SELECT DISTINCT DATE(completed_at) as date_val 
             FROM {$table_focus} 
             WHERE student_id = %d AND duration_seconds >= 1500 AND completed_at >= DATE_SUB(NOW(), INTERVAL %d DAY)",
            $studentId,
            $days
        );
        $focusDates = $this->db->get_col($qFocus) ?: [];

        // 2. Test attempts
        $qTests = $this->db->prepare(
            "SELECT DISTINCT DATE(submitted_at) as date_val 
             FROM {$table_tests} 
             WHERE student_id = %d AND submitted_at >= DATE_SUB(NOW(), INTERVAL %d DAY)",
            $studentId,
            $days
        );
        $testDates = $this->db->get_col($qTests) ?: [];

        // 3. Completed missions
        $qMissions = $this->db->prepare(
            "SELECT DISTINCT DATE(assigned_date) as date_val 
             FROM {$table_missions} 
             WHERE student_id = %d AND assigned_date >= DATE_SUB(NOW(), INTERVAL %d DAY) AND (is_completed = 1 OR mission_status = 'Completed')",
            $studentId,
            $days
        );
        $missionDates = $this->db->get_col($qMissions) ?: [];

        // Merge and unique
        $merged = array_unique(array_merge($focusDates, $testDates, $missionDates));
        return array_values($merged);
    }
}
