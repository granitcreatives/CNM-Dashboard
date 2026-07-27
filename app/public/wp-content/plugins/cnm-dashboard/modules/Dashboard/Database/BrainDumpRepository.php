<?php
namespace CNM\Dashboard\Modules\Dashboard\Database;

use CNM\Dashboard\Database\BaseRepository;
use CNM\Dashboard\Database\Encryption;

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
     * Overridden insert to handle automatic encryption.
     *
     * @param array $data
     * @return int|bool
     */
    public function insert(array $data): int|bool {
        if (isset($data['reflection_text'])) {
            $data['reflection_text'] = Encryption::encrypt($data['reflection_text']);
        }
        return parent::insert($data);
    }

    /**
     * Overridden find to handle decryption.
     *
     * @param int $id
     * @return object|null
     */
    public function find(int $id): ?object {
        $row = parent::find($id);
        if ($row && isset($row->reflection_text)) {
            $row->reflection_text = Encryption::decrypt($row->reflection_text);
        }
        return $row;
    }

    /**
     * Get weekly stress history for a student.
     *
     * @param int $studentId
     * @return array
     */
    public function getWeeklyStressHistory(int $studentId): array {
        $table = $this->getTableName();
        $query = $this->db->prepare(
            "SELECT dump_id, DATE(logged_at) as comp_date, stress_level 
             FROM {$table} 
             WHERE student_id = %d 
             AND logged_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY logged_at ASC",
            $studentId
        );
        $results = $this->db->get_results($query, ARRAY_A) ?: [];
        $deleted = get_user_meta($studentId, '_cnm_deleted_dumps', true) ?: [];
        $filtered = [];
        foreach ($results as $row) {
            if (!in_array((int) $row['dump_id'], $deleted, true)) {
                $filtered[] = $row;
            }
        }
        return $filtered;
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
            "SELECT * FROM {$table} WHERE student_id = %d ORDER BY logged_at DESC",
            $studentId
        );
        $results = $this->db->get_results($query, ARRAY_A) ?: [];
        $deleted = get_user_meta($studentId, '_cnm_deleted_dumps', true) ?: [];
        $filtered = [];
        foreach ($results as $row) {
            if (!in_array((int) $row['dump_id'], $deleted, true)) {
                if (isset($row['reflection_text'])) {
                    $row['reflection_text'] = Encryption::decrypt($row['reflection_text']);
                }
                $filtered[] = $row;
            }
        }
        return array_slice($filtered, 0, $limit);
    }
}
