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
     * Retrieve the last 7 days of rewire logs.
     *
     * @param int $studentId
     * @return array
     */
    public function getWeeklyRewireHistory(int $studentId): array {
        $table = $this->getTableName();
        $query = $this->db->prepare(
            "SELECT * FROM {$table} 
             WHERE student_id = %d 
             AND logged_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY logged_at ASC",
            $studentId
        );
        return $this->db->get_results($query, ARRAY_A) ?: [];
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
            "SELECT * FROM {$table} WHERE student_id = %d ORDER BY logged_at DESC LIMIT %d",
            $studentId,
            $limit
        );
        return $this->db->get_results($query, ARRAY_A) ?: [];
    }
}
