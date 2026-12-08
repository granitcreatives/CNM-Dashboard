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

    public function getState(int $studentId, string $toolType, string $toolKey = 'default'): ?array {
        $state = $this->getCurrentState($studentId, $toolType, $toolKey);
        if (!$state) {
            return null;
        }
        return [
            'id'         => (int) $state->id,
            'student_id' => (int) $state->student_id,
            'tool_type'  => $state->tool_type,
            'tool_key'   => $state->tool_key,
            'status'     => $state->status,
            'progress'   => (float) $state->progress,
            'data'       => $state->data_decoded ?? (json_decode($state->data, true) ?: []),
            'created_at' => $state->created_at,
            'updated_at' => $state->updated_at,
        ];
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
    /**
     * Save/Edit current state and create a historical snapshot.
     * Enforces atomic stale-write protection for power_planner state:
     * - Requires explicitly supplied expected_revision for existing state
     * - Requires expected_revision === current database revision
     * - Comparison and write executed inside the same verified transaction
     * - First-time creation serialized with advisory locking
     *
     * @param int    $studentId
     * @param string $toolType
     * @param string $toolKey
     * @param array  $data
     * @param string $status
     * @param float  $progress
     * @param array  $options  ['expected_revision' => ?int, 'in_transaction' => ?bool]
     * @return int State ID
     * @throws \CNM\Dashboard\Exceptions\StalePlannerConflictException If expected revision does not match current revision
     * @throws \Exception If database write fails
     */
    public function saveState(int $studentId, string $toolType, string $toolKey, array $data, string $status = 'active', float $progress = 0.0, array $options = []): int {
        $table_states = $this->getTableName();
        $table_history = $this->db->prefix . 'cnm_universal_tool_history';
        $now = current_time('mysql');

        // Advisory lock serialization for power_planner to protect first-time creation and concurrent writes
        $lockName = ($toolType === 'power_planner') ? "cnm_planner_lock_{$studentId}" : null;
        $lockAcquired = false;
        $lockTimeout = isset($options['lock_timeout']) ? (int)$options['lock_timeout'] : 5;
        if ($lockName) {
            $lockRes = $this->db->get_var($this->db->prepare("SELECT GET_LOCK(%s, %d)", $lockName, $lockTimeout));
            if ((int)$lockRes !== 1) {
                // If GET_LOCK returns anything other than 1, stop before reading/writing state.
                // Return a recoverable busy/error response; preserve the client's edits.
                throw new \CNM\Dashboard\Exceptions\StalePlannerConflictException(
                    "Planner is currently busy processing another update. Please retry. (Lock acquisition timed out)",
                    409,
                    null,
                    isset($options['expected_revision']) ? (int)$options['expected_revision'] : (isset($data['expected_revision']) ? (int)$data['expected_revision'] : null),
                    [],
                    $data
                );
            }
            $lockAcquired = true;
        }

        try {
            $manageTransaction = empty($options['in_transaction']);
            if ($manageTransaction) {
                $resStart = $this->db->query('START TRANSACTION');
                if ($resStart === false || !empty($this->db->last_error)) {
                    throw new \Exception("UniversalToolRepository: Failed to start database transaction: " . ($this->db->last_error ?: 'Unknown DB error'));
                }
            }

            try {
                // Check if current state already exists (including soft deleted)
                // Inside transaction, lock row for update
                $existing = null;
                $row = $this->db->get_row($this->db->prepare(
                    "SELECT id, student_id, tool_type, tool_key, status, progress, data, created_at, updated_at FROM {$table_states} WHERE student_id = %d AND tool_type = %s AND tool_key = %s",
                    $studentId, $toolType, $toolKey
                ));

                if ($row) {
                    if (!empty($options['in_transaction'])) {
                        $rowLocked = $this->db->get_row($this->db->prepare(
                            "SELECT id, student_id, tool_type, tool_key, status, progress, data, created_at, updated_at FROM {$table_states} WHERE id = %d FOR UPDATE",
                            (int) $row->id
                        ));
                        if ($rowLocked) { $row = $rowLocked; }
                    }
                    $existing = $row;
                    $existing->data_decoded = json_decode($row->data, true) ?: [];
                } else {
                    $existing = $this->getCurrentState($studentId, $toolType, $toolKey, true);
                }
                
                // Ensure entry_uuid is populated for unique instance identification
                if (!isset($data['entry_uuid'])) {
                    $data['entry_uuid'] = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0x0fff) | 0x4000, random_int(0, 0x3fff) | 0x8000, random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff));
                }

                // ====================================================================
                // STALE-WRITE PROTECTION FOR POWER_PLANNER
                // ====================================================================
                if ($toolType === 'power_planner') {
                    $currentData = ($existing && isset($existing->data_decoded) && is_array($existing->data_decoded)) 
                        ? $existing->data_decoded 
                        : [];
                    $currentRevision = (int) ($currentData['revision'] ?? 0);

                    // Extract expected revision explicitly submitted by client
                    $expectedRevision = null;
                    if (isset($options['expected_revision']) && $options['expected_revision'] !== null && $options['expected_revision'] !== '') {
                        $expectedRevision = (int) $options['expected_revision'];
                    } elseif (isset($data['expected_revision']) && $data['expected_revision'] !== null && $data['expected_revision'] !== '') {
                        $expectedRevision = (int) $data['expected_revision'];
                    }

                    if ($existing) {
                        // For replacement writes to an existing power_planner state:
                        // 1. Require an explicitly supplied expected_revision.
                        if ($expectedRevision === null) {
                            throw new \CNM\Dashboard\Exceptions\StalePlannerConflictException(
                                "Validation Error: Missing required expected_revision for replacement write to existing power_planner state.",
                                409,
                                $currentRevision,
                                null,
                                $currentData,
                                $data
                            );
                        }

                        // 2. Reject older/stale revisions
                        if ($expectedRevision < $currentRevision) {
                            throw new \CNM\Dashboard\Exceptions\StalePlannerConflictException(
                                "Conflict: Stale planner revision. Client expected revision {$expectedRevision}, but current database revision is {$currentRevision}.",
                                409,
                                $currentRevision,
                                $expectedRevision,
                                $currentData,
                                $data
                            );
                        }

                        // 3. Reject future revisions
                        if ($expectedRevision > $currentRevision) {
                            throw new \CNM\Dashboard\Exceptions\StalePlannerConflictException(
                                "Conflict: Future planner revision. Client expected revision {$expectedRevision}, but current database revision is {$currentRevision}.",
                                409,
                                $currentRevision,
                                $expectedRevision,
                                $currentData,
                                $data
                            );
                        }

                        // 4. Exact match: expected_revision === currentRevision
                        // Monotonically increment revision for legitimate replacement write
                        if (empty($options['allow_key_deletion']) && array_key_exists('schemaVersion', $data)) {
                            foreach (['roadmap', 'reviews', 'assumptions', 'unscheduled'] as $preservedKey) {
                                if (array_key_exists($preservedKey, $currentData) && !array_key_exists($preservedKey, $data)) {
                                    $data[$preservedKey] = $currentData[$preservedKey];
                                }
                            }
                        }
                        $data['revision'] = $currentRevision + 1;
                    } else {
                        // First-time planner creation starts at revision 1
                        $data['revision'] = 1;
                    }
                } else {
                    // Monotonic revision counter for other tools
                    $currentRev = ($existing && isset($existing->data_decoded['revision'])) ? (int) $existing->data_decoded['revision'] : 0;
                    if (!isset($data['revision']) || (int)$data['revision'] <= $currentRev) {
                        $data['revision'] = $currentRev + 1;
                    }
                }

                $json_data = json_encode($data);

                if ($existing) {
                    // Update current state
                    $updRes = $this->db->update(
                        $table_states,
                        [
                            'status'     => $status,
                            'progress'   => $progress,
                            'data'       => $json_data,
                            'updated_at' => $now
                        ],
                        ['id' => (int) $existing->id],
                        ['%s', '%f', '%s', '%s'],
                        ['%d']
                    );
                    if ($updRes === false) {
                        throw new \Exception("UniversalToolRepository: Database update failed: " . ($this->db->last_error ?: 'Unknown DB error'));
                    }
                    $stateId = (int) $existing->id;
                } else {
                    // Insert current state
                    $insRes = $this->db->insert(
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
                    if ($insRes === false) {
                        throw new \Exception("UniversalToolRepository: Database insert failed: " . ($this->db->last_error ?: 'Unknown DB error'));
                    }
                    $stateId = (int) $this->db->insert_id;
                }

                // Always append to history snapshot (permanently preserved, never deleted)
                $histRes = $this->db->insert(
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
                if ($histRes === false) {
                    throw new \Exception("UniversalToolRepository: Database history snapshot insert failed: " . ($this->db->last_error ?: 'Unknown DB error'));
                }

                if ($manageTransaction) {
                    if (!empty($this->db->last_error)) {
                        throw new \Exception('Database error before commit: ' . $this->db->last_error);
                    }
                    $resCommit = $this->db->query('COMMIT');
                    if ($resCommit === false || !empty($this->db->last_error)) {
                        throw new \Exception("UniversalToolRepository: Failed to commit database transaction: " . ($this->db->last_error ?: 'Unknown DB error'));
                    }
                }

                return $stateId;
            } catch (\Throwable $e) {
                if ($manageTransaction) {
                    $this->db->query('ROLLBACK');
                }
                throw $e;
            }
        } finally {
            if ($lockAcquired && $lockName) {
                $this->db->get_var($this->db->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
            }
        }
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
