<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use CNM\Dashboard\Exceptions\ActionConflictException;
use InvalidArgumentException;
use RuntimeException;

/**
 * Repository class handling persistence, concurrency serialization,
 * replay detection, and lifecycle for academic doubts and replies.
 */
class DoubtRepository extends BaseRepository {
    protected string $tableName = 'cnm_doubts';
    protected \wpdb $wpdb;

    public function __construct(?\wpdb $wpdb = null) {
        parent::__construct();
        global $wpdb;
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
    }

    protected function getPrimaryKey(): string {
        return 'id';
    }

    public function getRepliesTableName(): string {
        return $this->wpdb->prefix . 'cnm_doubt_replies';
    }

    public function getReceiptsTableName(): string {
        return $this->wpdb->prefix . 'cnm_doubt_action_receipts';
    }

    /**
     * Get immutable action receipt by action identity.
     * Supports concurrency-safe current reads via LOCK IN SHARE MODE.
     */
    public function getActionReceipt(string $actionId, bool $lock = false): ?array {
        $table = $this->getReceiptsTableName();
        $sql = "SELECT * FROM {$table} WHERE action_id = %s LIMIT 1" . ($lock ? " LOCK IN SHARE MODE" : "");
        $row = $this->wpdb->get_row($this->wpdb->prepare($sql, $actionId), ARRAY_A);
        return $row ?: null;
    }

    /**
     * Persist immutable action receipt for lifecycle transitions,
     * scoped to actor, doubt, operation and canonical payload.
     */
    public function recordActionReceipt(string $actionId, int $actorId, int $doubtId, string $operation, array $canonicalPayload): array {
        $table = $this->getReceiptsTableName();
        $now = current_time('mysql');
        $payloadJson = wp_json_encode($canonicalPayload);

        $inserted = $this->wpdb->insert($table, [
            'action_id'    => $actionId,
            'actor_id'     => $actorId,
            'doubt_id'     => $doubtId,
            'operation'    => $operation,
            'payload_json' => $payloadJson,
            'created_at'   => $now,
        ]);

        if ($inserted === false || !empty($this->wpdb->last_error)) {
            if (strpos($this->wpdb->last_error, 'uq_action_id') !== false) {
                $existing = $this->getActionReceipt($actionId, true);
                if ($existing) {
                    $this->validateActionReceipt($existing, $actorId, $doubtId, $operation, $canonicalPayload);
                    return $existing;
                }
            }
            throw new RuntimeException("Failed to persist action receipt: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
        }

        return [
            'id'           => (int) $this->wpdb->insert_id,
            'action_id'    => $actionId,
            'actor_id'     => $actorId,
            'doubt_id'     => $doubtId,
            'operation'    => $operation,
            'payload_json' => $payloadJson,
            'created_at'   => $now,
        ];
    }

    /**
     * Find legacy action record across doubts and replies tables for backward compatibility.
     * Uses concurrency-safe current reads (LOCK IN SHARE MODE) when lock=true.
     */
    public function findLegacyActionRecord(string $actionId, bool $lock = false): ?array {
        $doubtsTable = $this->getTableName();
        $repliesTable = $this->getRepliesTableName();
        $lockSql = $lock ? " LOCK IN SHARE MODE" : "";

        // 1. Check doubts creation by action_id
        $sqlDoubt = "SELECT * FROM {$doubtsTable} WHERE action_id = %s LIMIT 1" . $lockSql;
        $doubtRow = $this->wpdb->get_row($this->wpdb->prepare($sqlDoubt, $actionId), ARRAY_A);
        if ($doubtRow) {
            return [
                'source'            => 'legacy_doubt_creation',
                'actor_id'          => (int) $doubtRow['student_id'],
                'doubt_id'          => (int) $doubtRow['id'],
                'operation'         => 'create',
                'canonical_payload' => [
                    'student_id'              => (int) $doubtRow['student_id'],
                    'course_id'               => (int) $doubtRow['course_id'],
                    'lesson_id'               => (int) $doubtRow['lesson_id'],
                    'title'                   => trim((string) $doubtRow['title']),
                    'content'                 => trim((string) $doubtRow['content']),
                    'reference_type'          => (string) ($doubtRow['reference_type'] ?? 'general'),
                    'video_timestamp_seconds' => isset($doubtRow['video_timestamp_seconds']) && $doubtRow['video_timestamp_seconds'] !== null ? (int) $doubtRow['video_timestamp_seconds'] : null,
                    'question_id'             => !empty($doubtRow['question_id']) ? (int) $doubtRow['question_id'] : null,
                ],
                'record'            => $doubtRow,
            ];
        }

        // 2. Check replies by action_id
        $sqlReply = "SELECT * FROM {$repliesTable} WHERE action_id = %s LIMIT 1" . $lockSql;
        $replyRow = $this->wpdb->get_row($this->wpdb->prepare($sqlReply, $actionId), ARRAY_A);
        if ($replyRow) {
            return [
                'source'            => 'legacy_doubt_reply',
                'actor_id'          => (int) $replyRow['author_id'],
                'doubt_id'          => (int) $replyRow['doubt_id'],
                'operation'         => 'reply',
                'canonical_payload' => [
                    'doubt_id'    => (int) $replyRow['doubt_id'],
                    'author_id'   => (int) $replyRow['author_id'],
                    'author_role' => (string) $replyRow['author_role'],
                    'content'     => trim((string) $replyRow['content']),
                ],
                'record'            => $replyRow,
            ];
        }

        // 3. Check doubts status update by last_action_id
        $sqlStatus = "SELECT * FROM {$doubtsTable} WHERE last_action_id = %s LIMIT 1" . $lockSql;
        $statusRow = $this->wpdb->get_row($this->wpdb->prepare($sqlStatus, $actionId), ARRAY_A);
        if ($statusRow) {
            $status = (string) $statusRow['status'];
            $actorId = (int) ($status === 'resolved' ? ($statusRow['resolved_by'] ?? 0) : ($statusRow['reopened_by'] ?? 0));
            return [
                'source'            => 'legacy_doubt_status',
                'actor_id'          => $actorId,
                'doubt_id'          => (int) $statusRow['id'],
                'operation'         => $status,
                'canonical_payload' => [
                    'doubt_id'   => (int) $statusRow['id'],
                    'user_id'    => $actorId,
                    'new_status' => $status,
                ],
                'record'            => $statusRow,
            ];
        }

        return null;
    }

    /**
     * Concurrency-safe lookup and strict validation of an action identity across
     * immutable action receipts and legacy rows without receipts.
     *
     * Validates actor, doubt, operation, and canonical payload before ANY replay succeeds.
     * Throws ActionConflictException (HTTP 409) on any mismatch.
     *
     * @return array|null Returns metadata array ['type' => 'receipt'|'legacy', 'doubt_id' => int, 'record' => array] or null if action does not exist.
     * @throws ActionConflictException
     */
    public function findAndValidateAction(
        string $actionId,
        int $actorId,
        int $doubtId,
        string $operation,
        array $canonicalPayload,
        bool $lock = false
    ): ?array {
        // 1. Check immutable action receipts using current read/lock
        $receipt = $this->getActionReceipt($actionId, $lock);
        if ($receipt) {
            $this->validateActionReceipt($receipt, $actorId, $doubtId, $operation, $canonicalPayload);
            return [
                'type'     => 'receipt',
                'doubt_id' => (int) $receipt['doubt_id'],
                'receipt'  => $receipt,
            ];
        }

        // 2. Check legacy rows without receipts using current read/lock
        $legacy = $this->findLegacyActionRecord($actionId, $lock);
        if ($legacy) {
            // Validate operation
            if ((string) $legacy['operation'] !== $operation) {
                throw new ActionConflictException(
                    "Action identity '{$actionId}' cannot be reused for a different operation.",
                    $actionId,
                    [
                        'conflict_type'       => 'operation_mismatch',
                        'requested_operation' => $operation,
                        'existing_operation'  => (string) $legacy['operation'],
                    ],
                    409
                );
            }

            // Validate doubt (no cross-thread reuse!)
            if ($doubtId > 0 && (int) $legacy['doubt_id'] !== $doubtId) {
                throw new ActionConflictException(
                    "Action identity '{$actionId}' cannot be reused across different doubts.",
                    $actionId,
                    [
                        'conflict_type'   => 'doubt_mismatch',
                        'requested_doubt' => $doubtId,
                        'existing_doubt'  => (int) $legacy['doubt_id'],
                    ],
                    409
                );
            }

            // Validate actor
            if ($legacy['actor_id'] > 0 && (int) $legacy['actor_id'] !== $actorId) {
                throw new ActionConflictException(
                    "Action identity '{$actionId}' cannot be reused across different actors.",
                    $actionId,
                    [
                        'conflict_type'    => 'actor_mismatch',
                        'requested_actor'  => $actorId,
                        'existing_actor'   => (int) $legacy['actor_id'],
                    ],
                    409
                );
            }

            // Validate canonical payload
            $normalize = function(array $arr): array {
                ksort($arr);
                foreach ($arr as $k => $v) {
                    if (is_string($v)) {
                        $arr[$k] = trim($v);
                    } elseif (is_numeric($v)) {
                        $arr[$k] = (string) $v;
                    }
                }
                return $arr;
            };

            if ($normalize($canonicalPayload) !== $normalize($legacy['canonical_payload'])) {
                throw new ActionConflictException(
                    "Conflicting payload for previously completed action identity '{$actionId}'.",
                    $actionId,
                    [
                        'conflict_type'     => 'payload_mismatch',
                        'requested_payload' => $canonicalPayload,
                        'existing_payload'  => $legacy['canonical_payload'],
                    ],
                    409
                );
            }

            return [
                'type'     => 'legacy',
                'doubt_id' => (int) $legacy['doubt_id'],
                'legacy'   => $legacy,
            ];
        }

        return null;
    }

    /**
     * Validate action receipt against incoming actor, doubt, operation, and canonical payload.
     * Reused identically across normal and concurrent duplicate-recovery paths.
     *
     * @throws ActionConflictException
     */
    public function validateActionReceipt(array $receipt, int $actorId, int $doubtId, string $operation, array $canonicalPayload): void {
        $actionId = (string) $receipt['action_id'];

        // 1. Scoped to actor
        if ((int) $receipt['actor_id'] !== $actorId) {
            throw new ActionConflictException(
                "Action identity '{$actionId}' cannot be reused across different actors.",
                $actionId,
                [
                    'conflict_type'    => 'actor_mismatch',
                    'requested_actor'  => $actorId,
                    'existing_actor'   => (int) $receipt['actor_id'],
                ],
                409
            );
        }

        // 2. Scoped to doubt
        if ($doubtId > 0 && (int) $receipt['doubt_id'] !== $doubtId) {
            throw new ActionConflictException(
                "Action identity '{$actionId}' cannot be reused across different doubts.",
                $actionId,
                [
                    'conflict_type'    => 'doubt_mismatch',
                    'requested_doubt'  => $doubtId,
                    'existing_doubt'   => (int) $receipt['doubt_id'],
                ],
                409
            );
        }

        // 3. Scoped to operation
        if ((string) $receipt['operation'] !== $operation) {
            throw new ActionConflictException(
                "Action identity '{$actionId}' cannot be reused for a different operation.",
                $actionId,
                [
                    'conflict_type'        => 'operation_mismatch',
                    'requested_operation'  => $operation,
                    'existing_operation'   => (string) $receipt['operation'],
                ],
                409
            );
        }

        // 4. Scoped to canonical payload
        $storedPayload = json_decode((string) $receipt['payload_json'], true);
        if (!is_array($storedPayload)) {
            $storedPayload = [];
        }

        $normalize = function(array $arr): array {
            ksort($arr);
            foreach ($arr as $k => $v) {
                if (is_string($v)) {
                    $arr[$k] = trim($v);
                } elseif (is_numeric($v)) {
                    $arr[$k] = (string) $v;
                }
            }
            return $arr;
        };

        if ($normalize($canonicalPayload) !== $normalize($storedPayload)) {
            throw new ActionConflictException(
                "Conflicting payload for previously completed action identity '{$actionId}'.",
                $actionId,
                [
                    'conflict_type'     => 'payload_mismatch',
                    'requested_payload' => $canonicalPayload,
                    'existing_payload'  => $storedPayload,
                ],
                409
            );
        }
    }

    /**
     * Create a new doubt with database-enforced idempotency via (student_id, action_id),
     * canonical payload comparison, and HTTP 409 conflict detection.
     *
     * @param array $data
     * @return array
     * @throws InvalidArgumentException
     * @throws ActionConflictException
     * @throws RuntimeException
     */
    public function createDoubt(array $data): array {
        $studentId = (int) ($data['student_id'] ?? 0);
        $courseId = (int) ($data['course_id'] ?? 0);
        $lessonId = (int) ($data['lesson_id'] ?? 0);
        $title = trim(sanitize_text_field((string) ($data['title'] ?? '')));
        $content = trim(wp_kses_post((string) ($data['content'] ?? '')));
        $actionId = !empty($data['action_id']) ? sanitize_text_field((string) $data['action_id']) : null;

        if ($studentId <= 0 || $courseId <= 0 || $lessonId <= 0) {
            throw new InvalidArgumentException("Missing student, course, or lesson identity.");
        }
        if (empty($title)) {
            throw new InvalidArgumentException("Doubt title cannot be empty.");
        }
        if (empty($content)) {
            throw new InvalidArgumentException("Doubt description cannot be empty.");
        }
        if (empty($actionId)) {
            throw new InvalidArgumentException("Action ID is required for idempotent doubt creation.");
        }

        $referenceType = in_array($data['reference_type'] ?? '', ['general', 'video_timestamp', 'checkpoint_question'], true)
            ? $data['reference_type']
            : 'general';
        $videoTimestamp = isset($data['video_timestamp_seconds']) && $data['video_timestamp_seconds'] !== null
            ? max(0, (int) $data['video_timestamp_seconds'])
            : null;
        $questionId = !empty($data['question_id']) ? (int) $data['question_id'] : null;

        $table = $this->getTableName();

        $canonicalPayload = [
            'student_id'              => $studentId,
            'course_id'               => $courseId,
            'lesson_id'               => $lessonId,
            'title'                   => $title,
            'content'                 => $content,
            'reference_type'          => $referenceType,
            'video_timestamp_seconds' => $videoTimestamp,
            'question_id'             => $questionId,
        ];

        // 1. Strict validation of action identity across receipts and legacy rows before insertion
        $existingAction = $this->findAndValidateAction($actionId, $studentId, 0, 'create', $canonicalPayload, false);
        if ($existingAction) {
            $doubtId = (int) $existingAction['doubt_id'];
            $existing = $this->getDoubtById($doubtId);
            if ($existing) {
                $existing['is_replay'] = true;
                return $existing;
            }
        }

        // 2. Fresh insertion
        $now = current_time('mysql');
        $doubtUid = !empty($data['doubt_uid']) ? sanitize_text_field((string) $data['doubt_uid']) : ('dbt_' . wp_generate_uuid4());

        $insertData = [
            'doubt_uid'               => $doubtUid,
            'action_id'               => $actionId,
            'last_action_id'          => $actionId,
            'student_id'              => $studentId,
            'course_id'               => $courseId,
            'lesson_id'               => $lessonId,
            'subject_id'              => !empty($data['subject_id']) ? (int) $data['subject_id'] : null,
            'topic_id'                => !empty($data['topic_id']) ? (int) $data['topic_id'] : null,
            'sub_topic_id'            => !empty($data['sub_topic_id']) ? (int) $data['sub_topic_id'] : null,
            'subject_name'            => sanitize_text_field((string) ($data['subject_name'] ?? 'General')),
            'topic_name'              => sanitize_text_field((string) ($data['topic_name'] ?? 'General Concept')),
            'reference_type'          => $referenceType,
            'video_timestamp_seconds' => $videoTimestamp,
            'checkpoint_id'           => !empty($data['checkpoint_id']) ? (int) $data['checkpoint_id'] : null,
            'question_id'             => $questionId,
            'title'                   => $title,
            'content'                 => $content,
            'status'                  => 'open',
            'assigned_tutor_id'       => null,
            'replies_count'           => 0,
            'resolution_count'        => 0,
            'reopen_count'            => 0,
            'resolved_at'             => null,
            'resolved_by'             => null,
            'reopened_at'             => null,
            'reopened_by'             => null,
            'last_activity_at'        => $now,
            'created_at'              => $now,
            'updated_at'              => $now,
        ];

        $inserted = $this->wpdb->insert($table, $insertData);
        if ($inserted === false || !empty($this->wpdb->last_error)) {
            // Check concurrent insert on unique index
            if (strpos($this->wpdb->last_error, 'uq_student_doubt_action') !== false || strpos($this->wpdb->last_error, 'uq_doubt_uid') !== false) {
                // Concurrency-safe current read under lock with strict validation
                $concurrentAction = $this->findAndValidateAction($actionId, $studentId, 0, 'create', $canonicalPayload, true);
                if ($concurrentAction) {
                    $doubtId = (int) $concurrentAction['doubt_id'];
                    $existing = $this->getDoubtById($doubtId);
                    if ($existing) {
                        $existing['is_replay'] = true;
                        return $existing;
                    }
                }
            }
            throw new RuntimeException("Failed to insert doubt: " . ($this->wpdb->last_error ?: 'Unknown database error'));
        }

        $id = (int) $this->wpdb->insert_id;
        // Persist immutable action receipt
        $this->recordActionReceipt($actionId, $studentId, $id, 'create', $canonicalPayload);

        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id), ARRAY_A);
        $formatted = $this->formatDoubtRow($row ?: $insertData);
        $formatted['is_replay'] = false;
        return $formatted;
    }

    /**
     * Get doubt by primary ID.
     */
    public function getDoubtById(int $id): ?array {
        $table = $this->getTableName();
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id), ARRAY_A);
        return $row ? $this->formatDoubtRow($row) : null;
    }

    /**
     * Get doubt by public unique UID.
     */
    public function getDoubtByUid(string $uid): ?array {
        $table = $this->getTableName();
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$table} WHERE doubt_uid = %s LIMIT 1", $uid), ARRAY_A);
        return $row ? $this->formatDoubtRow($row) : null;
    }

    /**
     * Get doubts for a specific student.
     */
    public function getDoubtsForStudent(int $studentId, array $filters = [], int $limit = 50, int $offset = 0): array {
        $table = $this->getTableName();
        $where = ["student_id = %d"];
        $params = [$studentId];

        if (!empty($filters['lesson_id'])) {
            $where[] = "lesson_id = %d";
            $params[] = (int) $filters['lesson_id'];
        }
        if (!empty($filters['status']) && in_array($filters['status'], ['open', 'answered', 'resolved', 'reopened'], true)) {
            $where[] = "status = %s";
            $params[] = $filters['status'];
        }

        $whereClause = implode(" AND ", $where);
        $sql = "SELECT * FROM {$table} WHERE {$whereClause} ORDER BY last_activity_at DESC, id DESC LIMIT %d OFFSET %d";
        $params[] = $limit;
        $params[] = $offset;

        $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, $params), ARRAY_A);
        return array_map([$this, 'formatDoubtRow'], $rows ?: []);
    }

    /**
     * Get doubts for a lesson (can filter by student).
     */
    public function getDoubtsForLesson(int $lessonId, ?int $studentId = null): array {
        $table = $this->getTableName();
        if ($studentId !== null && $studentId > 0) {
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$table} WHERE lesson_id = %d AND student_id = %d ORDER BY last_activity_at DESC, id DESC",
                $lessonId,
                $studentId
            ), ARRAY_A);
        } else {
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$table} WHERE lesson_id = %d ORDER BY last_activity_at DESC, id DESC",
                $lessonId
            ), ARRAY_A);
        }

        return array_map([$this, 'formatDoubtRow'], $rows ?: []);
    }

    /**
     * Get inbox for staff/tutors with filtering.
     */
    public function getDoubtsInbox(array $filters = [], int $limit = 50, int $offset = 0): array {
        $table = $this->getTableName();
        $where = ["1=1"];
        $params = [];

        if (!empty($filters['status']) && in_array($filters['status'], ['open', 'answered', 'resolved', 'reopened'], true)) {
            $where[] = "status = %s";
            $params[] = $filters['status'];
        }
        if (!empty($filters['assigned_tutor_id'])) {
            $where[] = "assigned_tutor_id = %d";
            $params[] = (int) $filters['assigned_tutor_id'];
        }
        if (!empty($filters['subject_name'])) {
            $where[] = "subject_name = %s";
            $params[] = sanitize_text_field((string) $filters['subject_name']);
        }
        if (!empty($filters['search'])) {
            $search = '%' . $this->wpdb->esc_like(trim((string) $filters['search'])) . '%';
            $where[] = "(title LIKE %s OR content LIKE %s OR topic_name LIKE %s)";
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        $whereClause = implode(" AND ", $where);
        $sql = "SELECT * FROM {$table} WHERE {$whereClause} ORDER BY last_activity_at DESC, id DESC LIMIT %d OFFSET %d";
        $params[] = $limit;
        $params[] = $offset;

        $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, $params), ARRAY_A);
        return array_map([$this, 'formatDoubtRow'], $rows ?: []);
    }

    /**
     * Assign tutor to doubt.
     */
    public function assignTutor(int $doubtId, int $tutorId): bool {
        $table = $this->getTableName();
        $now = current_time('mysql');
        $updated = $this->wpdb->update($table, [
            'assigned_tutor_id' => $tutorId > 0 ? $tutorId : null,
            'updated_at'        => $now,
        ], ['id' => $doubtId]);

        return $updated !== false;
    }

    /**
     * Add reply to a doubt thread with concurrency serialization,
     * atomic counter increment, and actor/doubt-scoped replay validation.
     *
     * @param int    $doubtId
     * @param int    $authorId
     * @param string $authorRole
     * @param string $content
     * @param string $actionId
     * @return array
     * @throws InvalidArgumentException
     * @throws ActionConflictException
     * @throws RuntimeException
     */
    public function addReply(int $doubtId, int $authorId, string $authorRole, string $content, string $actionId): array {
        $content = trim(wp_kses_post($content));
        if (empty($content)) {
            throw new InvalidArgumentException("Reply content cannot be empty.");
        }
        if (empty($actionId)) {
            throw new InvalidArgumentException("Action ID is required for reply.");
        }

        $repliesTable = $this->getRepliesTableName();
        $doubtsTable = $this->getTableName();
        $now = current_time('mysql');

        $canonicalPayload = [
            'doubt_id'    => $doubtId,
            'author_id'   => $authorId,
            'author_role' => in_array($authorRole, ['student', 'tutor', 'admin'], true) ? $authorRole : 'student',
            'content'     => $content,
        ];

        // 1. Strict validation of action identity across receipts and legacy rows before reply insertion
        $existingAction = $this->findAndValidateAction($actionId, $authorId, $doubtId, 'reply', $canonicalPayload, false);
        if ($existingAction) {
            $sql = "SELECT * FROM {$repliesTable} WHERE action_id = %s LIMIT 1 LOCK IN SHARE MODE";
            $existing = $this->wpdb->get_row($this->wpdb->prepare($sql, $actionId), ARRAY_A);
            if ($existing) {
                $formatted = $this->formatReplyRow($existing);
                $formatted['is_replay'] = true;
                return $formatted;
            }
        }

        // 2. Lock doubt row under FOR UPDATE to serialize concurrent replies & transitions
        $doubt = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$doubtsTable} WHERE id = %d FOR UPDATE",
            $doubtId
        ), ARRAY_A);

        if (!$doubt) {
            throw new RuntimeException("Doubt not found" . (!empty($this->wpdb->last_error) ? ': ' . $this->wpdb->last_error : '.'));
        }

        $replyUid = 'rpl_' . wp_generate_uuid4();
        $insertData = [
            'reply_uid'   => $replyUid,
            'action_id'   => $actionId,
            'doubt_id'    => $doubtId,
            'author_id'   => $authorId,
            'author_role' => in_array($authorRole, ['student', 'tutor', 'admin'], true) ? $authorRole : 'student',
            'content'     => $content,
            'created_at'  => $now,
            'updated_at'  => $now,
        ];

        $inserted = $this->wpdb->insert($repliesTable, $insertData);
        if ($inserted === false || !empty($this->wpdb->last_error)) {
            if (strpos($this->wpdb->last_error, 'uq_author_reply_action') !== false) {
                // Concurrency-safe current read under lock with strict validation
                $concurrentAction = $this->findAndValidateAction($actionId, $authorId, $doubtId, 'reply', $canonicalPayload, true);
                if ($concurrentAction) {
                    $sql = "SELECT * FROM {$repliesTable} WHERE action_id = %s LIMIT 1 LOCK IN SHARE MODE";
                    $existing = $this->wpdb->get_row($this->wpdb->prepare($sql, $actionId), ARRAY_A);
                    if ($existing) {
                        $formatted = $this->formatReplyRow($existing);
                        $formatted['is_replay'] = true;
                        return $formatted;
                    }
                }
            }
            throw new RuntimeException("Failed to insert reply: " . ($this->wpdb->last_error ?: 'Unknown error'));
        }

        $replyId = (int) $this->wpdb->insert_id;

        // Persist immutable action receipt
        $this->recordActionReceipt($actionId, $authorId, $doubtId, 'reply', $canonicalPayload);

        // 3. Atomically update doubt: replies_count = replies_count + 1, last_activity, and transition
        $statusUpdateSql = "";
        $params = [$now, $now];
        if ($authorRole !== 'student' && in_array($doubt['status'], ['open', 'reopened'], true)) {
            $statusUpdateSql = ", status = 'answered', assigned_tutor_id = COALESCE(assigned_tutor_id, %d)";
            $params[] = $authorId;
        }
        $params[] = $doubtId;

        $updateQuery = "UPDATE {$doubtsTable} SET replies_count = replies_count + 1, last_activity_at = %s, updated_at = %s {$statusUpdateSql} WHERE id = %d";
        $updateRes = $this->wpdb->query($this->wpdb->prepare($updateQuery, $params));
        if ($updateRes === false || !empty($this->wpdb->last_error)) {
            throw new RuntimeException("Failed to update doubt counter: " . ($this->wpdb->last_error ?: 'Unknown error'));
        }

        $savedRow = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$repliesTable} WHERE id = %d LIMIT 1", $replyId), ARRAY_A);
        $formatted = $this->formatReplyRow($savedRow ?: $insertData);
        $formatted['is_replay'] = false;
        return $formatted;
    }

    /**
     * Transition doubt status with row-level locking (FOR UPDATE),
     * allowed state machine enforcement, cycle counting, and replay detection.
     *
     * @param int    $doubtId
     * @param string $newStatus ('open', 'answered', 'resolved', 'reopened')
     * @param int    $userId
     * @param string $actionId
     * @return array ['is_replay' => bool, 'doubt' => array]
     * @throws InvalidArgumentException
     * @throws ActionConflictException
     * @throws RuntimeException
     */
    public function updateStatus(int $doubtId, string $newStatus, int $userId, string $actionId): array {
        if (!in_array($newStatus, ['open', 'answered', 'resolved', 'reopened'], true)) {
            throw new InvalidArgumentException("Invalid doubt status: {$newStatus}");
        }
        if (empty($actionId)) {
            throw new InvalidArgumentException("Action ID is required for status transition.");
        }

        $doubtsTable = $this->getTableName();
        $now = current_time('mysql');

        $canonicalPayload = [
            'doubt_id'   => $doubtId,
            'user_id'    => $userId,
            'new_status' => $newStatus,
        ];

        // 1. Strict validation of action identity across receipts and legacy rows
        $existingAction = $this->findAndValidateAction($actionId, $userId, $doubtId, $newStatus, $canonicalPayload, false);
        if ($existingAction) {
            $currentDoubt = $this->getDoubtById($doubtId);
            return ['is_replay' => true, 'doubt' => $currentDoubt];
        }

        // 2. Lock doubt row under FOR UPDATE
        $doubt = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$doubtsTable} WHERE id = %d FOR UPDATE",
            $doubtId
        ), ARRAY_A);

        if (!$doubt) {
            throw new RuntimeException("Doubt not found" . (!empty($this->wpdb->last_error) ? ': ' . $this->wpdb->last_error : '.'));
        }

        // Re-check under lock (for concurrent transitions)
        $lockedAction = $this->findAndValidateAction($actionId, $userId, $doubtId, $newStatus, $canonicalPayload, true);
        if ($lockedAction) {
            return ['is_replay' => true, 'doubt' => $this->formatDoubtRow($doubt)];
        }

        // Cross-action reuse check against doubt creation action ID
        if (!empty($doubt['action_id']) && $doubt['action_id'] === $actionId) {
            throw new ActionConflictException(
                "Action identity '{$actionId}' was already used to create this doubt.",
                $actionId,
                ['conflict_type' => 'creation_action_reuse'],
                409
            );
        }

        // 3. Enforce allowed state transitions
        $currentStatus = $doubt['status'];
        if ($newStatus === 'resolved') {
            if ($currentStatus === 'resolved') {
                throw new InvalidArgumentException("Doubt is already resolved.");
            }
            if (!in_array($currentStatus, ['open', 'answered', 'reopened'], true)) {
                throw new InvalidArgumentException("Cannot transition doubt from status '{$currentStatus}' to 'resolved'.");
            }
        } elseif ($newStatus === 'reopened') {
            if ($currentStatus !== 'resolved') {
                throw new InvalidArgumentException("Cannot reopen doubt: Current status is '{$currentStatus}' (must be resolved).");
            }
        }

        // 4. Update status and cycle counter
        if ($newStatus === 'resolved') {
            $sql = "UPDATE {$doubtsTable} SET status = 'resolved', resolution_count = resolution_count + 1, last_action_id = %s, resolved_at = %s, resolved_by = %d, last_activity_at = %s, updated_at = %s WHERE id = %d";
            $res = $this->wpdb->query($this->wpdb->prepare($sql, $actionId, $now, $userId, $now, $now, $doubtId));
        } elseif ($newStatus === 'reopened') {
            $sql = "UPDATE {$doubtsTable} SET status = 'reopened', reopen_count = reopen_count + 1, last_action_id = %s, reopened_at = %s, reopened_by = %d, last_activity_at = %s, updated_at = %s WHERE id = %d";
            $res = $this->wpdb->query($this->wpdb->prepare($sql, $actionId, $now, $userId, $now, $now, $doubtId));
        } else {
            $sql = "UPDATE {$doubtsTable} SET status = %s, last_action_id = %s, last_activity_at = %s, updated_at = %s WHERE id = %d";
            $res = $this->wpdb->query($this->wpdb->prepare($sql, $newStatus, $actionId, $now, $now, $doubtId));
        }

        if ($res === false || !empty($this->wpdb->last_error)) {
            throw new RuntimeException("Failed to update doubt status: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
        }

        // 5. Persist immutable action receipt
        $this->recordActionReceipt($actionId, $userId, $doubtId, $newStatus, $canonicalPayload);

        $updated = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$doubtsTable} WHERE id = %d", $doubtId), ARRAY_A);
        return ['is_replay' => false, 'doubt' => $this->formatDoubtRow($updated)];
    }

    /**
     * Get replies for a doubt thread.
     */
    public function getRepliesForDoubt(int $doubtId): array {
        $table = $this->getRepliesTableName();
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$table} WHERE doubt_id = %d ORDER BY created_at ASC, id ASC",
            $doubtId
        ), ARRAY_A);

        return array_map([$this, 'formatReplyRow'], $rows ?: []);
    }

    /**
     * Format doubt record.
     */
    protected function formatDoubtRow(array $row): array {
        $courseTitle = null;
        $lessonTitle = null;
        if (!empty($row['course_id'])) {
            $courseTitle = $this->wpdb->get_var($this->wpdb->prepare("SELECT title FROM {$this->wpdb->prefix}cnm_courses WHERE id = %d", (int)$row['course_id']));
        }
        if (!empty($row['lesson_id'])) {
            $lessonTitle = $this->wpdb->get_var($this->wpdb->prepare("SELECT title FROM {$this->wpdb->prefix}cnm_course_lessons WHERE id = %d", (int)$row['lesson_id']));
        }

        return [
            'id'                      => (int) $row['id'],
            'doubt_uid'               => (string) $row['doubt_uid'],
            'action_id'               => $row['action_id'] ?? null,
            'last_action_id'          => $row['last_action_id'] ?? null,
            'student_id'              => (int) $row['student_id'],
            'course_id'               => (int) $row['course_id'],
            'lesson_id'               => (int) $row['lesson_id'],
            'course_title'            => (string) ($courseTitle ?: ('Course #' . $row['course_id'])),
            'lesson_title'            => (string) ($lessonTitle ?: ('Lesson #' . $row['lesson_id'])),
            'subject_id'              => !empty($row['subject_id']) ? (int) $row['subject_id'] : null,
            'topic_id'                => !empty($row['topic_id']) ? (int) $row['topic_id'] : null,
            'sub_topic_id'            => !empty($row['sub_topic_id']) ? (int) $row['sub_topic_id'] : null,
            'subject_name'            => (string) $row['subject_name'],
            'topic_name'              => (string) $row['topic_name'],
            'reference_type'          => (string) $row['reference_type'],
            'video_timestamp_seconds' => isset($row['video_timestamp_seconds']) && $row['video_timestamp_seconds'] !== null ? (int) $row['video_timestamp_seconds'] : null,
            'checkpoint_id'           => !empty($row['checkpoint_id']) ? (int) $row['checkpoint_id'] : null,
            'question_id'             => !empty($row['question_id']) ? (int) $row['question_id'] : null,
            'title'                   => (string) $row['title'],
            'content'                 => (string) $row['content'],
            'status'                  => (string) $row['status'],
            'assigned_tutor_id'       => !empty($row['assigned_tutor_id']) ? (int) $row['assigned_tutor_id'] : null,
            'replies_count'           => (int) $row['replies_count'],
            'resolution_count'        => (int) ($row['resolution_count'] ?? 0),
            'reopen_count'            => (int) ($row['reopen_count'] ?? 0),
            'resolved_at'             => $row['resolved_at'] ?? null,
            'resolved_by'             => !empty($row['resolved_by']) ? (int) $row['resolved_by'] : null,
            'reopened_at'             => $row['reopened_at'] ?? null,
            'reopened_by'             => !empty($row['reopened_by']) ? (int) $row['reopened_by'] : null,
            'last_activity_at'        => (string) $row['last_activity_at'],
            'created_at'              => (string) $row['created_at'],
            'updated_at'              => (string) $row['updated_at'],
        ];
    }

    /**
     * Format reply record.
     */
    protected function formatReplyRow(array $row): array {
        return [
            'id'          => (int) $row['id'],
            'reply_uid'   => (string) $row['reply_uid'],
            'action_id'   => $row['action_id'] ?? null,
            'doubt_id'    => (int) $row['doubt_id'],
            'author_id'   => (int) $row['author_id'],
            'author_role' => (string) $row['author_role'],
            'content'     => (string) $row['content'],
            'created_at'  => (string) $row['created_at'],
            'updated_at'  => (string) $row['updated_at'],
        ];
    }
}
