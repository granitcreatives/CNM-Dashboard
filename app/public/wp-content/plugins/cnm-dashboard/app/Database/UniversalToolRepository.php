<?php
namespace CNM\Dashboard\Database;

/**
 * Repository for handling Universal Tool data states and historical snapshots.
 */
class UniversalToolRepository extends BaseRepository {
    protected string $tableName = 'cnm_universal_tool_states';

    /**
     * Get active current state of a student's tool.
     * Excludes deleted states for students by default, but supports admin queries.
     *
     * @param int    $studentId
     * @param string $toolType
     * @param string $toolKey
     * @param bool   $includeDeleted
     * @return object|null
     */
    public function getCurrentState(int $studentId, string $toolType, string $toolKey, bool $includeDeleted = false): ?object {
        $table = $this->getTableName();
        
        if ($includeDeleted) {
            $query = $this->db->prepare(
                "SELECT * FROM {$table} WHERE student_id = %d AND tool_type = %s AND tool_key = %s LIMIT 1",
                $studentId,
                $toolType,
                $toolKey
            );
        } else {
            $query = $this->db->prepare(
                "SELECT * FROM {$table} WHERE student_id = %d AND tool_type = %s AND tool_key = %s AND status != 'deleted' LIMIT 1",
                $studentId,
                $toolType,
                $toolKey
            );
        }

        $row = $this->db->get_row($query);
        if ($row && isset($row->data)) {
            $row->data_decoded = json_decode($row->data, true);
        }
        return $row ?: null;
    }

    /**
     * Save active current state AND append a historical snapshot.
     * Every save creates both the Current State and an append-only Historical Snapshot.
     *
     * @param int    $studentId
     * @param string $toolType
     * @param string $toolKey
     * @param array  $data
     * @param string $status
     * @param float  $progress
     * @return int State ID
     */
    public function saveState(int $studentId, string $toolType, string $toolKey, array $data, string $status = 'active', float $progress = 0.0): int {
        $table_states = $this->getTableName();
        $table_history = $this->db->prefix . 'cnm_universal_tool_history';
        $now = current_time('mysql');

        // Check if current state already exists (including soft deleted)
        $existing = $this->getCurrentState($studentId, $toolType, $toolKey, true);
        
        // Ensure entry_uuid is populated for unique instance identification
        if (!isset($data['entry_uuid'])) {
            $data['entry_uuid'] = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000, mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff));
        }

        $json_data = json_encode($data);

        if ($existing) {
            // Update current state
            $this->db->update(
                $table_states,
                [
                    'status'     => $status,
                    'progress'   => $progress,
                    'data'       => $json_data,
                    'updated_at' => $now
                ],
                ['id' => $existing->id],
                ['%s', '%f', '%s', '%s'],
                ['%d']
            );
            $stateId = (int) $existing->id;
        } else {
            // Insert current state
            $this->db->insert(
                $table_states,
                [
                    'student_id' => $studentId,
                    'tool_type'  => $toolType,
                    'tool_key'   => $toolKey,
                    'status'     => $status,
                    'progress'   => $progress,
                    'data'       => $json_data,
                    'created_at' => $now,
                    'updated_at' => $now
                ],
                ['%d', '%s', '%s', '%s', '%f', '%s', '%s', '%s']
            );
            $stateId = (int) $this->db->insert_id;
        }

        // Always append to history snapshot (permanently preserved, never deleted)
        $this->db->insert(
            $table_history,
            [
                'state_id'   => $stateId,
                'student_id' => $studentId,
                'tool_type'  => $toolType,
                'tool_key'   => $toolKey,
                'status'     => $status,
                'progress'   => $progress,
                'data'       => $json_data,
                'created_at' => $now
            ],
            ['%d', '%d', '%s', '%s', '%s', '%f', '%s', '%s']
        );

        return $stateId;
    }

    /**
     * Soft delete active current state (marks status as deleted, appends history).
     * No hard deletion ensures admin recovery is possible.
     *
     * @param int    $studentId
     * @param string $toolType
     * @param string $toolKey
     * @return bool
     */
    public function softDeleteState(int $studentId, string $toolType, string $toolKey): bool {
        $existing = $this->getCurrentState($studentId, $toolType, $toolKey, true);
        if (!$existing) {
            return false;
        }

        $table_states = $this->getTableName();
        $table_history = $this->db->prefix . 'cnm_universal_tool_history';
        $now = current_time('mysql');

        // Mark current state as deleted
        $this->db->update(
            $table_states,
            [
                'status'     => 'deleted',
                'updated_at' => $now
            ],
            ['id' => $existing->id],
            ['%s', '%s'],
            ['%d']
        );

        // Append historical deletion action
        $this->db->insert(
            $table_history,
            [
                'state_id'   => $existing->id,
                'student_id' => $studentId,
                'tool_type'  => $toolType,
                'tool_key'   => $toolKey,
                'status'     => 'deleted',
                'progress'   => $existing->progress,
                'data'       => $existing->data,
                'created_at' => $now
            ],
            ['%d', '%d', '%s', '%s', '%s', '%f', '%s', '%s']
        );

        return true;
    }

    /**
     * Recover a soft-deleted current state back to active.
     *
     * @param int    $studentId
     * @param string $toolType
     * @param string $toolKey
     * @param string $restoreStatus
     * @return bool
     */
    public function recoverState(int $studentId, string $toolType, string $toolKey, string $restoreStatus = 'active'): bool {
        $existing = $this->getCurrentState($studentId, $toolType, $toolKey, true);
        if (!$existing || $existing->status !== 'deleted') {
            return false;
        }

        $table_states = $this->getTableName();
        $table_history = $this->db->prefix . 'cnm_universal_tool_history';
        $now = current_time('mysql');

        // Restore status
        $this->db->update(
            $table_states,
            [
                'status'     => $restoreStatus,
                'updated_at' => $now
            ],
            ['id' => $existing->id],
            ['%s', '%s'],
            ['%d']
        );

        // Log recovery in history
        $this->db->insert(
            $table_history,
            [
                'state_id'   => $existing->id,
                'student_id' => $studentId,
                'tool_type'  => $toolType,
                'tool_key'   => $toolKey,
                'status'     => $restoreStatus,
                'progress'   => $existing->progress,
                'data'       => $existing->data,
                'created_at' => $now
            ],
            ['%d', '%d', '%s', '%s', '%s', '%f', '%s', '%s']
        );

        return true;
    }

    /**
     * Get permanent history snapshots log for a student's tool.
     *
     * @param int         $studentId
     * @param string      $toolType
     * @param string|null $toolKey
     * @param int         $limit
     * @return array
     */
    public function getToolHistory(int $studentId, string $toolType, string $toolKey = null, int $limit = 100): array {
        $table_history = $this->db->prefix . 'cnm_universal_tool_history';
        
        if ($toolKey) {
            $query = $this->db->prepare(
                "SELECT * FROM {$table_history} 
                 WHERE student_id = %d AND tool_type = %s AND tool_key = %s 
                 ORDER BY created_at DESC LIMIT %d",
                $studentId,
                $toolType,
                $toolKey,
                $limit
            );
        } else {
            $query = $this->db->prepare(
                "SELECT * FROM {$table_history} 
                 WHERE student_id = %d AND tool_type = %s 
                 ORDER BY created_at DESC LIMIT %d",
                $studentId,
                $toolType,
                $limit
            );
        }

        $rows = $this->db->get_results($query) ?: [];
        foreach ($rows as $row) {
            if (isset($row->data)) {
                $row->data_decoded = json_decode($row->data, true);
            }
        }
        return $rows;
    }
}
