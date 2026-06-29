<?php
namespace CNM\Dashboard\Modules\Dashboard\Database;

use CNM\Dashboard\Database\BaseRepository;

/**
 * Repository class handling brain dump persistence and query aggregates.
 */
class BrainDumpRepository extends BaseRepository {
    protected string $tableName = 'cnm_brain_dump_logs';

    /**
     * Get primary key column name.
     *
     * @return string
     */
    protected function getPrimaryKey(): string {
        return 'dump_id';
    }

    /**
     * Retrieve the last 7 days of brain dump logs to construct the stress level trend.
     *
     * @param int $studentId
     * @return array
     */
    public function getWeeklyStressHistory(int $studentId): array {
        $table = $this->getTableName();
        $query = $this->db->prepare(
            "SELECT DATE(logged_at) as log_date, stress_level 
             FROM {$table} 
             WHERE student_id = %d 
             AND logged_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY logged_at ASC",
            $studentId
        );
        return $this->db->get_results($query, ARRAY_A) ?: [];
    }

    /**
     * Get recent brain dump logs for display.
     *
     * @param int $studentId
     * @param int $limit
     * @return array
     */
    public function getRecentDumps(int $studentId, int $limit = 5): array {
        $table = $this->getTableName();
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d ORDER BY logged_at DESC LIMIT %d",
            $studentId,
            $limit
        );
        return $this->db->get_results($query, ARRAY_A) ?: [];
    }
}
