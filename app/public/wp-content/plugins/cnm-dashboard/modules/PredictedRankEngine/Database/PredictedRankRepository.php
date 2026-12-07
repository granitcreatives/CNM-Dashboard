<?php
namespace CNM\Dashboard\Modules\PredictedRankEngine\Database;

use CNM\Dashboard\Database\BaseRepository;

/**
 * Repository for Predicted Rank operations in wp_options or custom tables.
 */
class PredictedRankRepository extends BaseRepository {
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
     * Save the current rank state read model.
     *
     * @param array $data
     * @return bool
     */
    public function saveRankState(array $data): bool {
        $table = $this->getTableName();
        $studentId = (int) $data['student_id'];
        $exists = $this->getRankState($studentId);

        $validColumns = [
            'student_id',
            'predicted_rank',
            'preparation_tier',
            'potential_rank',
            'potential_tier',
            'potential_rank_unlocked',
            'progress_percentage',
            'trajectory',
            'predicted_rank_unlocked',
            'last_calculated_at',
            'strongest_driver',
            'biggest_rank_risk',
            'prediction_explanation',
            'rank_score',
            'prediction_confidence',
            'potential_rank_score',
            'biggest_unlock_factor',
            'potential_explanation',
        ];

        $varchar50Cols = [
            'predicted_rank',
            'preparation_tier',
            'potential_rank',
            'potential_tier',
            'trajectory',
            'prediction_confidence',
        ];

        $dbData = [];
        foreach ($validColumns as $col) {
            if (array_key_exists($col, $data)) {
                $val = $data[$col];
                if (in_array($col, $varchar50Cols, true) && is_string($val)) {
                    $val = mb_substr($val, 0, 50);
                }
                $dbData[$col] = $val;
            }
        }

        // Guarantee NOT NULL columns have safe defaults on initial insert
        if (!$exists) {
            $dbData['student_id']            = $studentId;
            $dbData['potential_rank_score']  = (int) ($dbData['potential_rank_score'] ?? ($dbData['rank_score'] ?? 0));
            $dbData['biggest_unlock_factor'] = (string) ($dbData['biggest_unlock_factor'] ?? ($dbData['biggest_rank_risk'] ?? 'Verified mock exam consistency'));
        }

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
     * Append record to history.
     *
     * @param array $data
     * @return bool
     */
    public function appendRankHistory(array $data): bool {
        $table = $this->db->prefix . 'cnm_rank_history';
        return (bool) $this->db->insert($table, $data);
    }

    /**
     * Fetch the student's current readiness state read model.
     *
     * @param int $studentId
     * @return object|null
     */
    public function getReadinessState(int $studentId): ?object {
        $table = $this->db->prefix . 'cnm_readiness_states';
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        );
        return $this->db->get_row($query) ?: null;
    }

    /**
     * Retrieve student's readiness history over the last X days.
     *
     * @param int $studentId
     * @param int $days
     * @return array
     */
    public function getRecentReadinessHistory(int $studentId, int $days = 7): array {
        $table = $this->db->prefix . 'cnm_readiness_history';
        $query = $this->db->prepare(
            "SELECT readiness_score, logged_at 
             FROM {$table} 
             WHERE student_id = %d AND logged_at >= DATE_SUB(NOW(), INTERVAL %d DAY)
             ORDER BY logged_at DESC",
            $studentId,
            $days
        );
        return (array) $this->db->get_results($query);
    }

    /**
     * Get recent rank history to check trajectory trends.
     *
     * @param int $studentId
     * @param int $days
     * @return array
     */
    public function getRecentRankHistory(int $studentId, int $days = 7): array {
        $table = $this->db->prefix . 'cnm_rank_history';
        $query = $this->db->prepare(
            "SELECT history_id, predicted_rank, preparation_tier, logged_at 
             FROM {$table} 
             WHERE student_id = %d AND logged_at >= DATE_SUB(NOW(), INTERVAL %d DAY)
             ORDER BY logged_at DESC",
            $studentId,
            $days
        );
        return (array) $this->db->get_results($query);
    }

    /**
     * Get the count of total test attempts in the system.
     *
     * @param int $studentId
     * @return int
     */
    public function getTestAttemptsCount(int $studentId): int {
        $table = $this->db->prefix . 'cnm_test_scores';
        $query = $this->db->prepare(
            "SELECT COUNT(score_id) FROM {$table} WHERE student_id = %d",
            $studentId
        );
        return (int) $this->db->get_var($query);
    }

    /**
     * Get the last X test attempts for recent strength.
     *
     * @param int $studentId
     * @param int $limit
     * @return array
     */
    public function getTestAttempts(int $studentId, int $limit = 5): array {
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
     * Get the most recent study activity timestamp for the student.
     *
     * @param int $studentId
     * @return string|null
     */
    public function getLatestActivityTimestamp(int $studentId): ?string {
        // Query recent test attempts, focus sessions, and completed missions
        $table_tests = $this->db->prefix . 'cnm_test_scores';
        $table_focus = $this->db->prefix . 'cnm_focus_sessions';
        $table_missions = $this->db->prefix . 'cnm_daily_missions';

        $q1 = $this->db->prepare("SELECT MAX(submitted_at) FROM {$table_tests} WHERE student_id = %d", $studentId);
        $q2 = $this->db->prepare("SELECT MAX(completed_at) FROM {$table_focus} WHERE student_id = %d", $studentId);
        $q3 = $this->db->prepare("SELECT MAX(assigned_date) FROM {$table_missions} WHERE student_id = %d AND (is_completed = 1 OR mission_status = 'Completed')", $studentId);

        $t1 = $this->db->get_var($q1);
        $t2 = $this->db->get_var($q2);
        $t3 = $this->db->get_var($q3);

        $dates = array_filter([$t1, $t2, $t3]);
        if (empty($dates)) {
            return null;
        }

        // Convert date/datetimes to unix timestamps to find maximum
        $maxTime = 0;
        $maxDate = null;
        foreach ($dates as $d) {
            $ts = strtotime($d);
            if ($ts > $maxTime) {
                $maxTime = $ts;
                $maxDate = $d;
            }
        }
        return $maxDate;
    }
}
