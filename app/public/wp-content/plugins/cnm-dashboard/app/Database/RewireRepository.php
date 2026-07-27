<?php
namespace CNM\Dashboard\Database;

/**
 * Repository class handling structured REWIRE logs.
 */
class RewireRepository extends BaseRepository {
    protected string $tableName = 'cnm_rewire_logs';

    /**
     * Get primary key column name.
     *
     * @return string
     */
    protected function getPrimaryKey(): string {
        return 'log_id';
    }

    /**
    public function getWeeklyRewireHistory(int $studentId): array {
        $table = $this->getTableName();
        $query = $this->db->prepare(
            "SELECT * FROM {$table} 
             WHERE student_id = %d 
             AND logged_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY logged_at ASC",
            $studentId
        );
        $results = $this->db->get_results($query, ARRAY_A) ?: [];
        $deleted = get_user_meta($studentId, '_cnm_deleted_rewire_logs', true) ?: [];
        $filtered = [];
        foreach ($results as $row) {
            if (!in_array((int) $row['log_id'], $deleted, true)) {
                $filtered[] = $row;
            }
        }
        return $filtered;
    }

    /**
     * Get recent rewire logs for display.
     *
     * @param int $studentId
     * @param int $limit
     * @return array
     */
    public function getRecentRewires(int $studentId, int $limit = 5): array {
        $table = $this->getTableName();
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d ORDER BY logged_at DESC",
            $studentId
        );
        $results = $this->db->get_results($query, ARRAY_A) ?: [];
        $deleted = get_user_meta($studentId, '_cnm_deleted_rewire_logs', true) ?: [];
        $filtered = [];
        foreach ($results as $row) {
            if (!in_array((int) $row['log_id'], $deleted, true)) {
                $filtered[] = $row;
            }
        }
        return array_slice($filtered, 0, $limit);
    }
}
