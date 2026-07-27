<?php
namespace CNM\Dashboard\Database;

/**
 * Repository class handling daily RISE preparation and performance logs.
 */
class RiseRepository extends BaseRepository {
    protected string $tableName = 'cnm_rise_logs';

    /**
     * Get primary key column name.
     *
     * @return string
     */
    protected function getPrimaryKey(): string {
        return 'log_id';
    }

    /**
     * Find a RISE record by date.
     *
     * @param int    $studentId
     * @param string $date
     * @return array|null
     */
    public function findByDate(int $studentId, string $date): ?array {
        $table = $this->getTableName();
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d AND logged_date = %s LIMIT 1",
            $studentId,
            $date
        );
        $row = $this->db->get_row($query, ARRAY_A) ?: null;
        if ($row) {
            $deleted = get_user_meta($studentId, '_cnm_deleted_rise_logs', true) ?: [];
            if (in_array((int) $row['log_id'], $deleted, true)) {
                return null;
            }
        }
        return $row;
    }

    /**
     * Retrieve the last 7 days of RISE prep logs.
     *
     * @param int $studentId
     * @return array
     */
    public function getWeeklyRiseHistory(int $studentId): array {
        $table = $this->getTableName();
        $query = $this->db->prepare(
            "SELECT * FROM {$table} 
             WHERE student_id = %d 
             AND logged_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
             ORDER BY logged_date ASC",
            $studentId
        );
        $results = $this->db->get_results($query, ARRAY_A) ?: [];
        $deleted = get_user_meta($studentId, '_cnm_deleted_rise_logs', true) ?: [];
        $filtered = [];
        foreach ($results as $row) {
            if (!in_array((int) $row['log_id'], $deleted, true)) {
                $filtered[] = $row;
            }
        }
        return $filtered;
    }
}
