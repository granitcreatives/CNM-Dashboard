<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use wpdb;
use InvalidArgumentException;
use RuntimeException;

/**
 * StaffTaskRepository
 *
 * Repository for managing staff operational tasks (Staff Action Queue) for student journeys:
 * onboarding followup, mentor assignment, diagnostic review, and first mission review.
 */
class StaffTaskRepository {
    protected wpdb $wpdb;
    protected string $tableName;

    public function __construct(?wpdb $wpdb = null) {
        global $wpdb;
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->tableName = $this->wpdb->prefix . 'cnm_staff_tasks';
    }

    public function getTableName(): string {
        return $this->tableName;
    }

    /**
     * Create a staff task if one does not already exist for the student and task type.
     * Idempotent: returns existing task ID if already present.
     *
     * @param array $data
     * @return int Task ID
     */
    public function createTask(array $data): int {
        $studentId = (int)($data['student_id'] ?? 0);
        $taskType = trim((string)($data['task_type'] ?? ''));

        if ($studentId <= 0) {
            throw new InvalidArgumentException("Valid student_id is required.");
        }
        if (empty($taskType)) {
            throw new InvalidArgumentException("Valid task_type is required.");
        }

        // Idempotency check: see if task already exists
        $existing = $this->findByStudentAndType($studentId, $taskType);
        if ($existing) {
            return (int)$existing['id'];
        }

        $now = current_time('mysql');
        // Preserve an explicitly supplied null due_date (unknown prerequisites produce null persisted deadlines)
        $dueDate = array_key_exists('due_date', $data) ? $data['due_date'] : gmdate('Y-m-d H:i:s', strtotime('+24 hours'));
        $ownerId = !empty($data['owner_id']) ? (int)$data['owner_id'] : null;
        $status = !empty($data['status']) ? (string)$data['status'] : 'pending';
        $evidenceJson = isset($data['evidence_json']) ? (is_string($data['evidence_json']) ? $data['evidence_json'] : wp_json_encode($data['evidence_json'])) : null;
        $notes = !empty($data['notes']) ? (string)$data['notes'] : null;

        $insertData = [
            'student_id'    => $studentId,
            'task_type'     => $taskType,
            'owner_id'      => $ownerId,
            'due_date'      => $dueDate,
            'status'        => $status,
            'evidence_json' => $evidenceJson,
            'completed_by'  => null,
            'completed_at'  => null,
            'notes'         => $notes,
            'created_at'    => $now,
            'updated_at'    => $now,
        ];

        $inserted = $this->wpdb->insert($this->tableName, $insertData);
        if ($inserted === false) {
            // Check if concurrent insert created it
            $existing = $this->findByStudentAndType($studentId, $taskType);
            if ($existing) {
                return (int)$existing['id'];
            }
            throw new RuntimeException("Failed to insert staff task: " . $this->wpdb->last_error);
        }

        return (int)$this->wpdb->insert_id;
    }

    /**
     * Find task by primary key ID.
     */
    public function findTask(int $taskId): ?array {
        if ($taskId <= 0) {
            return null;
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableName} WHERE id = %d LIMIT 1",
            $taskId
        ), ARRAY_A);

        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * Find task by student ID and task type.
     */
    public function findByStudentAndType(int $studentId, string $taskType): ?array {
        if ($studentId <= 0 || empty($taskType)) {
            return null;
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableName} WHERE student_id = %d AND task_type = %s LIMIT 1",
            $studentId,
            $taskType
        ), ARRAY_A);

        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * Get all tasks for a specific student.
     */
    public function getTasksForStudent(int $studentId): array {
        if ($studentId <= 0) {
            return [];
        }

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->tableName} WHERE student_id = %d ORDER BY id ASC",
            $studentId
        ), ARRAY_A);

        return array_map([$this, 'normalizeRow'], $rows ?: []);
    }

    /**
     * List tasks with optional filters.
     */
    public function listTasks(array $filter = [], int $limit = 50, int $offset = 0): array {
        $whereClauses = ['1=1'];
        $params = [];

        if (!empty($filter['student_id'])) {
            $whereClauses[] = 'student_id = %d';
            $params[] = (int)$filter['student_id'];
        }
        if (!empty($filter['status'])) {
            $whereClauses[] = 'status = %s';
            $params[] = (string)$filter['status'];
        }
        if (!empty($filter['task_type'])) {
            $whereClauses[] = 'task_type = %s';
            $params[] = (string)$filter['task_type'];
        }
        if (!empty($filter['owner_id'])) {
            $whereClauses[] = 'owner_id = %d';
            $params[] = (int)$filter['owner_id'];
        }

        $whereSql = implode(' AND ', $whereClauses);
        $limit = max(1, min($limit, 200));
        $offset = max(0, $offset);

        $params[] = $limit;
        $params[] = $offset;

        $sql = "SELECT * FROM {$this->tableName} WHERE {$whereSql} ORDER BY due_date ASC, id ASC LIMIT %d OFFSET %d";
        $prepared = $this->wpdb->prepare($sql, $params);
        $rows = $this->wpdb->get_results($prepared, ARRAY_A);

        return array_map([$this, 'normalizeRow'], $rows ?: []);
    }

    /**
     * Safely complete a staff task with evidence.
     * Supports explicit system attribution when $completedBy is 0 or null.
     */
    public function completeTask(int $taskId, ?int $completedBy = null, array $evidence = [], ?string $notes = null): bool {
        if ($taskId <= 0) {
            throw new InvalidArgumentException("Task ID must be positive.");
        }

        $task = $this->findTask($taskId);
        if (!$task) {
            throw new RuntimeException("Staff task #{$taskId} not found.");
        }

        // Idempotency: if already completed, return true
        if ($task['status'] === 'completed') {
            return true;
        }

        $isSystem = empty($completedBy);
        $now = current_time('mysql');
        $mergedEvidence = array_merge($task['evidence'] ?? [], $evidence);

        if ($isSystem) {
            $mergedEvidence['attribution'] = 'system';
            $mergedEvidence['system_resolution'] = true;
        } else {
            $mergedEvidence['attribution'] = 'staff';
            $mergedEvidence['staff_user_id'] = $completedBy;
        }

        $updateData = [
            'status'        => 'completed',
            'completed_by'  => $isSystem ? null : $completedBy,
            'completed_at'  => $now,
            'evidence_json' => wp_json_encode($mergedEvidence),
            'updated_at'    => $now,
        ];
        if ($notes !== null) {
            $updateData['notes'] = $notes;
        }

        $updated = $this->wpdb->update(
            $this->tableName,
            $updateData,
            ['id' => $taskId]
        );

        return $updated !== false;
    }

    /**
     * Assign a staff owner to a task.
     */
    public function assignOwner(int $taskId, int $ownerId): bool {
        if ($taskId <= 0 || $ownerId <= 0) {
            throw new InvalidArgumentException("Task ID and Owner ID must be positive.");
        }
        $task = $this->findTask($taskId);
        if (!$task) {
            throw new RuntimeException("Staff task #{$taskId} not found.");
        }
        $owner = get_userdata($ownerId);
        if (!$owner) {
            throw new RuntimeException("Owner user #{$ownerId} not found.");
        }
        return $this->updateTask($taskId, ['owner_id' => $ownerId]);
    }

    /**
     * Update generic task fields.
     */
    public function updateTask(int $taskId, array $data): bool {
        if ($taskId <= 0) {
            return false;
        }

        $data['updated_at'] = current_time('mysql');
        if (isset($data['evidence_json']) && is_array($data['evidence_json'])) {
            $data['evidence_json'] = wp_json_encode($data['evidence_json']);
        }

        $updated = $this->wpdb->update($this->tableName, $data, ['id' => $taskId]);
        return $updated !== false;
    }

    /**
     * Normalize DB row.
     */
    protected function normalizeRow(array $row): array {
        $evidence = [];
        if (!empty($row['evidence_json'])) {
            $decoded = json_decode((string)$row['evidence_json'], true);
            if (is_array($decoded)) {
                $evidence = $decoded;
            }
        }

        return [
            'id'            => (int)$row['id'],
            'student_id'    => (int)$row['student_id'],
            'task_type'     => (string)$row['task_type'],
            'owner_id'      => !empty($row['owner_id']) ? (int)$row['owner_id'] : null,
            'due_date'      => $row['due_date'],
            'status'        => (string)$row['status'],
            'evidence'      => $evidence,
            'completed_by'  => !empty($row['completed_by']) ? (int)$row['completed_by'] : null,
            'completed_at'  => $row['completed_at'],
            'notes'         => $row['notes'],
            'created_at'    => $row['created_at'],
            'updated_at'    => $row['updated_at'],
        ];
    }
}
