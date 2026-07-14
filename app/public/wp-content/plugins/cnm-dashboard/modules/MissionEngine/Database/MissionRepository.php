<?php
namespace CNM\Dashboard\Modules\MissionEngine\Database;

use CNM\Dashboard\Database\BaseRepository;

/**
 * Repository interface mapping cnm_daily_missions composite records.
 */
class MissionRepository extends BaseRepository {
    protected string $tableName = 'cnm_daily_missions';

    protected function getPrimaryKey(): string {
        return 'student_id'; // Note: composite primary key, customized methods used below.
    }

    /**
     * Find all generated missions for a student on a specific date.
     *
     * @param int    $studentId
     * @param string $date (Y-m-d format)
     * @return array
     */
    public function getMissionsForDay(int $studentId, string $date): array {
        $table = $this->getTableName();
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d AND assigned_date = %s ORDER BY mission_slot ASC",
            $studentId,
            $date
        );
        return $this->db->get_results($query, ARRAY_A) ?: [];
    }

    /**
     * Find a specific mission slot on a target date.
     *
     * @param int    $studentId
     * @param int    $slot
     * @param string $date
     * @return array|null
     */
    public function findBySlot(int $studentId, int $slot, string $date): ?array {
        $table = $this->getTableName();
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d AND mission_slot = %d AND assigned_date = %s LIMIT 1",
            $studentId,
            $slot,
            $date
        );
        return $this->db->get_row($query, ARRAY_A) ?: null;
    }

    /**
     * Update status of a specific daily mission slot.
     *
     * @param int    $studentId
     * @param int    $slot
     * @param string $date
     * @param array  $data
     * @return bool
     */
    public function updateSlotStatus(int $studentId, int $slot, string $date, array $data): bool {
        $table = $this->getTableName();
        $where = [
            'student_id' => $studentId,
            'mission_slot' => $slot,
            'assigned_date' => $date
        ];
        
        $result = $this->db->update($table, $data, $where);
        return $result !== false;
    }

    /**
     * Archive expired missions for history tracking.
     *
     * @param array $archiveData
     * @return bool
     */
    public function archiveToHistory(array $archiveData): bool {
        $table = $this->db->prefix . 'cnm_daily_missions_history';
        $formats = [];
        foreach ($archiveData as $value) {
            if (is_int($value) || is_bool($value)) {
                $formats[] = '%d';
            } elseif (is_float($value)) {
                $formats[] = '%f';
            } else {
                $formats[] = '%s';
            }
        }
        $result = $this->db->insert($table, $archiveData, $formats);
        return $result !== false;
    }
}
