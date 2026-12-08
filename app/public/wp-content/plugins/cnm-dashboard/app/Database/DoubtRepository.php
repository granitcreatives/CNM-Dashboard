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
    /** @var array<string, int> Re-entrant per-(student, lesson) advisory lock counters */
    protected array $heldDraftLocks = [];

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

    public function getToolStatesTableName(): string {
        return $this->wpdb->prefix . 'cnm_universal_tool_states';
    }

    /**
     * Recursively normalize canonical payload values for deterministic comparison.
     */
    public static function normalizeCanonicalValue(mixed $val): mixed {
        if (is_array($val)) {
            if (!array_is_list($val)) {
                ksort($val);
            }
            $out = [];
            foreach ($val as $k => $v) {
                $out[$k] = self::normalizeCanonicalValue($v);
            }
            return $out;
        }
        if (is_string($val)) {
            return trim($val);
        }
        if (is_int($val) || is_float($val)) {
            return (string) $val;
        }
        if (is_bool($val)) {
            return $val ? '1' : '0';
        }
        return $val;
    }

    /**
     * Compare a requested canonical payload against a stored receipt or legacy payload.
     * Supports full v2 submission snapshots while maintaining backward compatibility
     * with v1 receipts and legacy rows without rewriting historical receipts.
     */
    protected function payloadsMatchForOperation(
        string $operation,
        array $requestedPayload,
        array $storedPayload,
        int $doubtId = 0,
        int $actorId = 0
    ): bool {
        if ($operation !== 'create') {
            return self::normalizeCanonicalValue($requestedPayload) === self::normalizeCanonicalValue($storedPayload);
        }

        // V2 schema includes the full submission snapshot
        if (isset($storedPayload['receipt_schema_version']) && (int) $storedPayload['receipt_schema_version'] >= 2) {
            return self::normalizeCanonicalValue($requestedPayload) === self::normalizeCanonicalValue($storedPayload);
        }

        // V1 receipt or legacy row compatibility: compare all keys stored in the v1 payload
        foreach ($storedPayload as $k => $storedVal) {
            $reqVal = $requestedPayload[$k] ?? null;
            if (self::normalizeCanonicalValue($reqVal) !== self::normalizeCanonicalValue($storedVal)) {
                return false;
            }
        }

        // Also validate extended Slice 3 fields against stored source metadata if available
        if ($doubtId > 0 && $actorId > 0) {
            $meta = $this->getDoubtSourceMeta($actorId, $doubtId);
            if (!empty($meta)) {
                $extFields = ['source_id', 'source_title', 'source_context', 'context_note', 'draft_uid'];
                foreach ($extFields as $field) {
                    if (!array_key_exists($field, $storedPayload)) {
                        $storedMetaVal = $meta[$field] ?? ($field === 'source_context' ? [] : null);
                        $reqVal = $requestedPayload[$field] ?? ($field === 'source_context' ? [] : null);
                        if (self::normalizeCanonicalValue($reqVal) !== self::normalizeCanonicalValue($storedMetaVal)) {
                            return false;
                        }
                    }
                }
            } else {
                $scalarExtFields = ['source_id', 'source_title', 'context_note', 'draft_uid'];
                foreach ($scalarExtFields as $field) {
                    if (!array_key_exists($field, $storedPayload) && !empty($requestedPayload[$field])) {
                        return false;
                    }
                }
                if (!array_key_exists('source_context', $storedPayload) && !empty($requestedPayload['source_context'])) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Get immutable action receipt by action identity.
     * Supports concurrency-safe current reads via LOCK IN SHARE MODE.
     */
    public function getActionReceipt(string $actionId, bool $lock = false): ?array {
        $table = $this->getReceiptsTableName();
        $sql = "SELECT * FROM {$table} WHERE action_id = %s LIMIT 1" . ($lock ? " LOCK IN SHARE MODE" : "");
        $row = $this->wpdb->get_row($this->wpdb->prepare($sql, $actionId), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException("Failed to query action receipt: " . $this->wpdb->last_error);
        }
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
            if (!$this->payloadsMatchForOperation($operation, $canonicalPayload, $legacy['canonical_payload'], (int) $legacy['doubt_id'], $actorId)) {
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

        if (!$this->payloadsMatchForOperation($operation, $canonicalPayload, $storedPayload, (int) ($receipt['doubt_id'] ?? 0), $actorId)) {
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
     * complete canonical submission snapshot comparison, durable metadata persistence,
     * and HTTP 409 conflict detection.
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

        $allowedRefTypes = [
            'general',
            'video_timestamp',
            'checkpoint_question',
            'video_moment',
            'concept_visual',
            'formula_resource',
            'handbook_section',
            'mentor_chat',
        ];
        $referenceType = in_array($data['reference_type'] ?? '', $allowedRefTypes, true)
            ? (string) $data['reference_type']
            : 'general';
        $isMentorChat = ($referenceType === 'mentor_chat');

        if ($studentId <= 0 || (!$isMentorChat && ($courseId <= 0 || $lessonId <= 0))) {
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
        $videoTimestamp = isset($data['video_timestamp_seconds']) && $data['video_timestamp_seconds'] !== null
            ? max(0, (int) $data['video_timestamp_seconds'])
            : null;
        $questionId = !empty($data['question_id']) ? (int) $data['question_id'] : null;
        $sourceId = isset($data['source_id']) && trim((string) $data['source_id']) !== ''
            ? sanitize_text_field(trim((string) $data['source_id']))
            : null;
        $sourceTitle = isset($data['source_title']) && trim((string) $data['source_title']) !== ''
            ? sanitize_text_field(trim((string) $data['source_title']))
            : null;
        $contextNote = isset($data['context_note']) && trim((string) $data['context_note']) !== ''
            ? sanitize_textarea_field(trim((string) $data['context_note']))
            : null;
        $draftUid = isset($data['draft_uid']) && trim((string) $data['draft_uid']) !== ''
            ? sanitize_text_field(trim((string) $data['draft_uid']))
            : null;
        $rawSrcCtx = $data['source_context'] ?? [];
        if (is_array($rawSrcCtx)) {
            $sourceContext = LessonBookmarkRepository::sanitizeSourceContext($rawSrcCtx);
        } elseif (is_string($rawSrcCtx) && trim($rawSrcCtx) !== '') {
            $sourceContext = ['summary' => sanitize_text_field(trim($rawSrcCtx))];
        } else {
            $sourceContext = [];
        }

        $table = $this->getTableName();

        // Complete v2 canonical submission snapshot
        $canonicalPayload = [
            'receipt_schema_version'  => 2,
            'student_id'              => $studentId,
            'course_id'               => $courseId,
            'lesson_id'               => $lessonId,
            'title'                   => $title,
            'content'                 => $content,
            'reference_type'          => $referenceType,
            'video_timestamp_seconds' => $videoTimestamp,
            'question_id'             => $questionId,
            'source_id'               => $sourceId,
            'source_title'            => $sourceTitle,
            'source_context'          => self::normalizeCanonicalValue($sourceContext),
            'context_note'            => $contextNote,
            'draft_uid'               => $draftUid,
        ];

        $this->acquireLessonDraftLock($studentId, $lessonId);
        $txRepo = new EntitlementRepository($this->wpdb);
        $txRepo->beginTransaction();

        try {
            // 1. Strict validation of action identity across receipts and legacy rows before insertion
            $existingAction = $this->findAndValidateAction($actionId, $studentId, 0, 'create', $canonicalPayload, true);
            if ($existingAction) {
                $doubtId = (int) $existingAction['doubt_id'];
                $existing = $this->getDoubtById($doubtId);
                if ($existing) {
                    $txRepo->commitTransaction();
                    $existing['is_replay'] = true;
                    return $existing;
                }
            }

            // 1b. If draft_uid is provided, reconcile against any previously committed submission for this draft
            if ($draftUid !== null) {
                $submittedRec = $this->getSubmittedDraftRecord($studentId, $lessonId, $draftUid);
                if ($submittedRec && !empty($submittedRec['doubt_id'])) {
                    $committedDoubt = $this->getDoubtById((int) $submittedRec['doubt_id']);
                    if ($committedDoubt) {
                        $prevPayload = is_array($submittedRec['canonical_payload'] ?? null) ? $submittedRec['canonical_payload'] : [];
                        if ($this->payloadsMatchForOperation('create', $canonicalPayload, $prevPayload, (int) $committedDoubt['id'], $studentId)) {
                            $txRepo->commitTransaction();
                            $committedDoubt['is_replay'] = true;
                            return $committedDoubt;
                        }
                        throw new ActionConflictException(
                            "This private draft has already been submitted and cannot be overwritten with edited content.",
                            $actionId,
                            [
                                'conflict_type'     => 'draft_already_submitted',
                                'draft_uid'         => $draftUid,
                                'existing_doubt_id' => (int) $committedDoubt['id'],
                                'existing_doubt'    => $committedDoubt,
                            ],
                            409
                        );
                    }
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
                            $txRepo->commitTransaction();
                            $existing['is_replay'] = true;
                            return $existing;
                        }
                    }
                }
                throw new RuntimeException("Failed to insert doubt: " . ($this->wpdb->last_error ?: 'Unknown database error'));
            }

            $id = (int) $this->wpdb->insert_id;
            // Persist immutable action receipt with complete canonical submission snapshot
            $this->recordActionReceipt($actionId, $studentId, $id, 'create', $canonicalPayload);

            // Persist durable Slice 3 source context metadata & mark private draft submitted atomically
            $metaToSave = [
                'source_id'      => $sourceId,
                'source_title'   => $sourceTitle,
                'source_context' => $sourceContext,
                'context_note'   => $contextNote,
                'draft_uid'      => $draftUid,
            ];
            if (!empty($data['doubt_type'])) {
                $metaToSave['doubt_type'] = sanitize_text_field((string) $data['doubt_type']);
            }
            if (!empty($data['programme'])) {
                $metaToSave['programme'] = sanitize_text_field((string) $data['programme']);
            }
            $this->saveDoubtSourceMeta($studentId, $id, $metaToSave);
            if ($draftUid !== null) {
                $this->markDraftSubmitted($studentId, $lessonId, $draftUid, $id, $actionId, $canonicalPayload);
            }

            $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                throw new RuntimeException("Failed to read created doubt: " . $this->wpdb->last_error);
            }
            $formatted = $this->formatDoubtRow($row ?: array_merge($insertData, ['id' => $id]));
            $formatted['is_replay'] = false;

            $txRepo->commitTransaction();
            return $formatted;
        } catch (\Throwable $e) {
            $txRepo->rollbackTransaction();
            throw $e;
        } finally {
            $this->releaseLessonDraftLock($studentId, $lessonId);
        }
    }

    /**
     * Get doubt by primary ID.
     */
    public function getDoubtById(int $id): ?array {
        $table = $this->getTableName();
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException("Failed to query doubt by ID: " . $this->wpdb->last_error);
        }
        return $row ? $this->formatDoubtRow($row) : null;
    }

    /**
     * Get doubt by public unique UID.
     */
    public function getDoubtByUid(string $uid): ?array {
        $table = $this->getTableName();
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$table} WHERE doubt_uid = %s LIMIT 1", $uid), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException("Failed to query doubt by UID: " . $this->wpdb->last_error);
        }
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
        if (!empty($filters['reference_type'])) {
            $where[] = "reference_type = %s";
            $params[] = sanitize_key((string) $filters['reference_type']);
        }

        $whereClause = implode(" AND ", $where);
        $fetchLimit = !empty($filters['doubt_type']) ? max(200, $limit * 4) : $limit;
        $fetchOffset = !empty($filters['doubt_type']) ? 0 : $offset;

        $sql = "SELECT * FROM {$table} WHERE {$whereClause} ORDER BY last_activity_at DESC, id DESC LIMIT %d OFFSET %d";
        $params[] = $fetchLimit;
        $params[] = $fetchOffset;

        $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, $params), ARRAY_A);
        $formatted = array_map([$this, 'formatDoubtRow'], $rows ?: []);

        if (!empty($filters['doubt_type'])) {
            $targetType = strtolower((string) $filters['doubt_type']);
            $formatted = array_values(array_filter($formatted, function($d) use ($targetType) {
                return strtolower((string) ($d['doubt_type'] ?? 'conceptual')) === $targetType;
            }));
            if ($offset > 0 || count($formatted) > $limit) {
                $formatted = array_slice($formatted, $offset, $limit);
            }
        }

        return $formatted;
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
     * Build shared inbox WHERE clause and parameters.
     *
     * @return array{where: array<int,string>, params: array<int,mixed>}
     */
    protected function buildInboxWhereClause(array $filters = []): array {
        $where = ["1=1"];
        $params = [];

        if (!empty($filters['status']) && in_array($filters['status'], ['open', 'answered', 'resolved', 'reopened'], true)) {
            $where[] = "status = %s";
            $params[] = $filters['status'];
        }
        if (!empty($filters['reference_type'])) {
            $where[] = "reference_type = %s";
            $params[] = sanitize_key((string) $filters['reference_type']);
        }
        if (!empty($filters['assigned_tutor_id'])) {
            $where[] = "assigned_tutor_id = %d";
            $params[] = (int) $filters['assigned_tutor_id'];
        }
        if (!empty($filters['subject_name'])) {
            $where[] = "subject_name = %s";
            $params[] = sanitize_text_field((string) $filters['subject_name']);
        }
        if (!empty($filters['priority']) && in_array(strtolower((string) $filters['priority']), ['urgent', 'high', 'normal', 'low'], true)) {
            $where[] = "priority = %s";
            $params[] = strtolower((string) $filters['priority']);
        }
        if (isset($filters['sla_breached']) && $filters['sla_breached'] !== '' && $filters['sla_breached'] !== null) {
            $where[] = "sla_breached = %d";
            $params[] = !empty($filters['sla_breached']) ? 1 : 0;
        }
        if (!empty($filters['ageing'])) {
            $now = current_time('mysql');
            if ($filters['ageing'] === 'lt_4h') {
                $where[] = "TIMESTAMPDIFF(HOUR, created_at, %s) < 4";
                $params[] = $now;
            } elseif ($filters['ageing'] === 'lt_24h') {
                $where[] = "TIMESTAMPDIFF(HOUR, created_at, %s) >= 4 AND TIMESTAMPDIFF(HOUR, created_at, %s) < 24";
                $params[] = $now;
                $params[] = $now;
            } elseif ($filters['ageing'] === 'overdue_24h') {
                $where[] = "TIMESTAMPDIFF(HOUR, created_at, %s) >= 24";
                $params[] = $now;
            }
        }
        if (!empty($filters['search'])) {
            $search = '%' . $this->wpdb->esc_like(trim((string) $filters['search'])) . '%';
            $where[] = "(title LIKE %s OR content LIKE %s OR topic_name LIKE %s)";
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        return ['where' => $where, 'params' => $params];
    }

    /**
     * Count total doubts matching inbox filters.
     */
    public function countDoubtsInbox(array $filters = []): int {
        $table = $this->getTableName();
        $built = $this->buildInboxWhereClause($filters);
        $whereClause = implode(" AND ", $built['where']);
        $sql = "SELECT COUNT(*) FROM {$table} WHERE {$whereClause}";
        if (empty($built['params'])) {
            return (int) $this->wpdb->get_var($sql);
        }
        return (int) $this->wpdb->get_var($this->wpdb->prepare($sql, $built['params']));
    }

    /**
     * Get inbox for staff/tutors with filtering.
     */
    public function getDoubtsInbox(array $filters = [], int $limit = 50, int $offset = 0): array {
        $table = $this->getTableName();
        $built = $this->buildInboxWhereClause($filters);
        $whereClause = implode(" AND ", $built['where']);
        $params = $built['params'];

        $fetchLimit = !empty($filters['doubt_type']) ? max(200, $limit * 4) : $limit;
        $fetchOffset = !empty($filters['doubt_type']) ? 0 : $offset;

        $sql = "SELECT * FROM {$table} WHERE {$whereClause} ORDER BY last_activity_at DESC, id DESC LIMIT %d OFFSET %d";
        $params[] = $fetchLimit;
        $params[] = $fetchOffset;

        $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, $params), ARRAY_A);
        $formatted = array_map([$this, 'formatDoubtRow'], $rows ?: []);

        if (!empty($filters['doubt_type'])) {
            $targetType = strtolower((string) $filters['doubt_type']);
            $formatted = array_values(array_filter($formatted, function($d) use ($targetType) {
                return strtolower((string) ($d['doubt_type'] ?? 'conceptual')) === $targetType;
            }));
            if ($offset > 0 || count($formatted) > $limit) {
                $formatted = array_slice($formatted, $offset, $limit);
            }
        }

        return $formatted;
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
        $productCode = null;
        if (!empty($row['course_id'])) {
            $courseRow = $this->wpdb->get_row($this->wpdb->prepare("SELECT title, product_code FROM {$this->wpdb->prefix}cnm_courses WHERE id = %d", (int)$row['course_id']), ARRAY_A);
            if ($courseRow) {
                $courseTitle = $courseRow['title'] ?? null;
                $productCode = $courseRow['product_code'] ?? null;
            }
        }
        if (!empty($row['lesson_id'])) {
            $lessonTitle = $this->wpdb->get_var($this->wpdb->prepare("SELECT title FROM {$this->wpdb->prefix}cnm_course_lessons WHERE id = %d", (int)$row['lesson_id']));
        }

        $doubtId = (int) ($row['id'] ?? 0);
        $studentId = (int) ($row['student_id'] ?? 0);
        $sourceMeta = ($doubtId > 0 && $studentId > 0) ? $this->getDoubtSourceMeta($studentId, $doubtId) : [];

        $metaDoubtType = (string) ($sourceMeta['doubt_type'] ?? '');
        $metaProgramme = (string) ($sourceMeta['programme'] ?? '');
        $ctxProgramme  = (string) ($sourceMeta['source_context']['programme'] ?? '');
        $subjectName   = (string) ($row['subject_name'] ?? '');

        if ($metaDoubtType === 'execution' || $metaProgramme === 'reinforce' || $ctxProgramme === 'reinforce' || $productCode === 'reinforce') {
            $doubtType = 'execution';
        } elseif ($productCode === 'refocus' || $subjectName === 'REFOCUS Strategy') {
            $doubtType = 'strategy';
        } else {
            $doubtType = 'conceptual';
        }

        $refType = (string) ($row['reference_type'] ?? 'general');
        $videoTs = isset($row['video_timestamp_seconds']) && $row['video_timestamp_seconds'] !== null
            ? (int) $row['video_timestamp_seconds']
            : null;
        $sourceId = !empty($sourceMeta['source_id'])
            ? (string) $sourceMeta['source_id']
            : (($refType === 'video_timestamp' || $refType === 'video_moment') && $videoTs !== null ? ('video_' . $videoTs) : null);
        $sourceTitle = !empty($sourceMeta['source_title'])
            ? (string) $sourceMeta['source_title']
            : (($refType === 'video_timestamp' || $refType === 'video_moment') && $videoTs !== null
                ? sprintf('Video moment at %02d:%02d', (int) floor($videoTs / 60), $videoTs % 60)
                : null);

        $status = strtolower((string) ($row['status'] ?? 'open'));
        $displayStatusLabel = 'Submitted · Awaiting reply';
        if ($status === 'answered') {
            $displayStatusLabel = 'Reply available';
        } elseif ($status === 'resolved') {
            $displayStatusLabel = 'Resolved by student';
        } elseif ($status === 'reopened') {
            $displayStatusLabel = 'Submitted · Follow-up open';
        }

        $replies = $doubtId > 0 ? $this->getRepliesForDoubt($doubtId) : [];

        return [
            'id'                      => $doubtId,
            'doubt_uid'               => (string) $row['doubt_uid'],
            'action_id'               => $row['action_id'] ?? null,
            'last_action_id'          => $row['last_action_id'] ?? null,
            'student_id'              => $studentId,
            'course_id'               => (int) $row['course_id'],
            'lesson_id'               => (int) $row['lesson_id'],
            'course_title'            => (string) ($courseTitle ?: ('Course #' . $row['course_id'])),
            'lesson_title'            => (string) ($lessonTitle ?: ('Lesson #' . $row['lesson_id'])),
            'subject_id'              => !empty($row['subject_id']) ? (int) $row['subject_id'] : null,
            'topic_id'                => !empty($row['topic_id']) ? (int) $row['topic_id'] : null,
            'sub_topic_id'            => !empty($row['sub_topic_id']) ? (int) $row['sub_topic_id'] : null,
            'subject_name'            => (string) $row['subject_name'],
            'topic_name'              => (string) $row['topic_name'],
            'reference_type'          => $refType,
            'video_timestamp_seconds' => $videoTs,
            'timestamp_seconds'       => $videoTs ?? 0,
            'checkpoint_id'           => !empty($row['checkpoint_id']) ? (int) $row['checkpoint_id'] : null,
            'question_id'             => !empty($row['question_id']) ? (int) $row['question_id'] : null,
            'source_id'               => $sourceId,
            'source_title'            => $sourceTitle,
            'source_context'          => isset($sourceMeta['source_context']) && is_array($sourceMeta['source_context']) ? $sourceMeta['source_context'] : [],
            'context_note'            => isset($sourceMeta['context_note']) && is_string($sourceMeta['context_note']) ? $sourceMeta['context_note'] : null,
            'draft_uid'               => isset($sourceMeta['draft_uid']) && is_string($sourceMeta['draft_uid']) ? $sourceMeta['draft_uid'] : null,
            'recipient_role'          => 'Authorized Academic Support / Subject Faculty',
            'title'                   => (string) $row['title'],
            'content'                 => (string) $row['content'],
            'status'                  => (string) $row['status'],
            'display_status_label'    => $displayStatusLabel,
            'assigned_tutor_id'       => !empty($row['assigned_tutor_id']) ? (int) $row['assigned_tutor_id'] : null,
            'replies_count'           => (int) $row['replies_count'],
            'replies'                 => $replies,
            'resolution_count'        => (int) ($row['resolution_count'] ?? 0),
            'reopen_count'            => (int) ($row['reopen_count'] ?? 0),
            'resolved_at'             => $row['resolved_at'] ?? null,
            'resolved_by'             => !empty($row['resolved_by']) ? (int) $row['resolved_by'] : null,
            'reopened_at'             => $row['reopened_at'] ?? null,
            'reopened_by'             => !empty($row['reopened_by']) ? (int) $row['reopened_by'] : null,
            'product_code'            => $productCode,
            'doubt_type'              => $doubtType,
            'priority'                => (string) ($row['priority'] ?? 'normal'),
            'sla_target_hours'        => isset($row['sla_target_hours']) ? (int) $row['sla_target_hours'] : 24,
            'sla_due_at'              => $row['sla_due_at'] ?? null,
            'sla_breached'            => !empty($row['sla_breached']),
            'escalated_at'            => $row['escalated_at'] ?? null,
            'escalation_level'        => (int) ($row['escalation_level'] ?? 0),
            'assigned_by'             => isset($row['assigned_by']) ? (int) $row['assigned_by'] : null,
            'assigned_at'             => $row['assigned_at'] ?? null,
            'first_response_at'       => $row['first_response_at'] ?? null,
            'age_hours'               => max(0, (int) floor((time() - (strtotime((string) $row['created_at']) ?: time())) / 3600)),
            'age_bucket'              => (static function (string $createdAt): string {
                $hrs = max(0, (time() - (strtotime($createdAt) ?: time())) / 3600);
                if ($hrs < 4) return 'lt_4h';
                if ($hrs < 24) return 'lt_24h';
                return 'overdue_24h';
            })((string) $row['created_at']),
            'last_activity_at'        => (string) $row['last_activity_at'],
            'created_at'              => (string) $row['created_at'],
            'updated_at'              => (string) $row['updated_at'],
        ];
    }

    /**
     * Format reply record.
     */
    protected function formatReplyRow(array $row): array {
        $role = (string) $row['author_role'];
        return [
            'id'                  => (int) $row['id'],
            'reply_uid'           => (string) $row['reply_uid'],
            'action_id'           => $row['action_id'] ?? null,
            'doubt_id'            => (int) $row['doubt_id'],
            'author_id'           => (int) $row['author_id'],
            'author_role'         => $role,
            'is_instructor_reply' => ($role !== 'student'),
            'content'             => (string) $row['content'],
            'created_at'          => (string) $row['created_at'],
            'updated_at'          => (string) $row['updated_at'],
        ];
    }

    /**
     * Compare two canonical payloads after deterministic recursive normalization.
     */
    protected function payloadsMatch(array $a, array $b): bool {
        return self::normalizeCanonicalValue($a) === self::normalizeCanonicalValue($b);
    }

    /**
     * Acquire re-entrant per-(student, lesson) MySQL advisory lock to serialize
     * concurrent draft map and submitted-draft map mutations across connections.
     */
    protected function acquireLessonDraftLock(int $studentId, int $lessonId): void {
        if ($studentId <= 0 || $lessonId <= 0) {
            return;
        }
        $lockKey = sprintf('cnm_s3_drf_%d_%d', $studentId, $lessonId);
        if (($this->heldDraftLocks[$lockKey] ?? 0) > 0) {
            $this->heldDraftLocks[$lockKey]++;
            return;
        }
        $acquired = $this->wpdb->get_var($this->wpdb->prepare("SELECT GET_LOCK(%s, 10)", $lockKey));
        if (!empty($this->wpdb->last_error) || (int) $acquired !== 1) {
            throw new RuntimeException('Could not acquire lesson draft serialization lock: ' . ($this->wpdb->last_error ?: 'Lock timeout'));
        }
        $this->heldDraftLocks[$lockKey] = 1;
    }

    /**
     * Release re-entrant per-(student, lesson) MySQL advisory lock.
     */
    protected function releaseLessonDraftLock(int $studentId, int $lessonId): void {
        if ($studentId <= 0 || $lessonId <= 0) {
            return;
        }
        $lockKey = sprintf('cnm_s3_drf_%d_%d', $studentId, $lessonId);
        if (!isset($this->heldDraftLocks[$lockKey]) || $this->heldDraftLocks[$lockKey] <= 0) {
            return;
        }
        $this->heldDraftLocks[$lockKey]--;
        if ($this->heldDraftLocks[$lockKey] === 0) {
            unset($this->heldDraftLocks[$lockKey]);
            $this->wpdb->get_var($this->wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockKey));
        }
    }

    /**
     * Read the durable lesson draft & submitted-draft map state from wp_cnm_universal_tool_states.
     * Supports locking reads (FOR UPDATE) and read-only legacy usermeta fallback for pre-upgrade state.
     *
     * @return array{row: ?array, drafts: array, submitted_map: array}
     * @throws RuntimeException
     */
    protected function readLessonDraftState(int $studentId, int $lessonId, bool $forUpdate = false): array {
        $table = $this->getToolStatesTableName();
        $toolType = 'reconnect_doubt_drafts';
        $toolKey = 'lesson_' . $lessonId;
        $lockClause = $forUpdate ? ' FOR UPDATE' : '';

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id, student_id, tool_type, tool_key, status, progress, data FROM {$table} WHERE student_id = %d AND tool_type = %s AND tool_key = %s LIMIT 1{$lockClause}",
            $studentId,
            $toolType,
            $toolKey
        ), ARRAY_A);

        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to read lesson draft state: ' . $this->wpdb->last_error);
        }

        if (is_array($row)) {
            $decoded = json_decode((string) ($row['data'] ?? ''), true);
            if (!is_array($decoded)) {
                throw new RuntimeException('Corrupted lesson draft state payload in durable storage.');
            }
            $drafts = isset($decoded['drafts']) && is_array($decoded['drafts']) ? $decoded['drafts'] : [];
            $submittedMap = isset($decoded['submitted_map']) && is_array($decoded['submitted_map']) ? $decoded['submitted_map'] : [];
            return [
                'row'           => $row,
                'drafts'        => $drafts,
                'submitted_map' => $submittedMap,
            ];
        }

        // Legacy read fallback for any pre-upgrade usermeta records
        $legacyDrafts = get_user_meta($studentId, 'cnm_reconnect_doubt_drafts_' . $lessonId, true);
        $legacySubmitted = get_user_meta($studentId, 'cnm_reconnect_submitted_draft_map_' . $lessonId, true);

        return [
            'row'           => null,
            'drafts'        => is_array($legacyDrafts) ? $legacyDrafts : [],
            'submitted_map' => is_array($legacySubmitted) ? $legacySubmitted : [],
        ];
    }

    /**
     * Persist and immediately verify the lesson draft & submitted-draft map state in wp_cnm_universal_tool_states.
     *
     * @throws RuntimeException
     */
    protected function writeLessonDraftState(
        int $studentId,
        int $lessonId,
        array $drafts,
        array $submittedMap,
        ?array $existingRow
    ): void {
        $table = $this->getToolStatesTableName();
        $toolType = 'reconnect_doubt_drafts';
        $toolKey = 'lesson_' . $lessonId;
        $now = current_time('mysql');

        if ($existingRow !== null && !empty($existingRow['id'])) {
            $existingDecoded = json_decode((string) ($existingRow['data'] ?? ''), true);
            $existingVersion = is_array($existingDecoded) ? (int) ($existingDecoded['version'] ?? 1) : 1;
            $isNoOp = is_array($existingDecoded)
                && self::normalizeCanonicalValue($existingDecoded['drafts'] ?? []) === self::normalizeCanonicalValue($drafts)
                && self::normalizeCanonicalValue($existingDecoded['submitted_map'] ?? []) === self::normalizeCanonicalValue($submittedMap);

            $nextVersion = $isNoOp ? $existingVersion : ($existingVersion + 1);
            $payload = [
                'schema_version' => 2,
                'version'        => $nextVersion,
                'student_id'     => $studentId,
                'lesson_id'      => $lessonId,
                'drafts'         => $drafts,
                'submitted_map'  => $submittedMap,
            ];
            $json = wp_json_encode($payload);
            if (!is_string($json) || $json === '') {
                throw new RuntimeException('Failed to encode lesson draft state for persistence.');
            }

            $updateCols = ['data' => $json];
            $updateFormats = ['%s'];
            if (!$isNoOp) {
                $updateCols['updated_at'] = $now;
                $updateFormats[] = '%s';
            }

            $updated = $this->wpdb->update(
                $table,
                $updateCols,
                [
                    'id'         => (int) $existingRow['id'],
                    'student_id' => $studentId,
                ],
                $updateFormats,
                ['%d', '%d']
            );
            if ($updated === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to update lesson draft state: ' . ($this->wpdb->last_error ?: 'Database update failed.'));
            }
            if (!$isNoOp && (int) $updated === 0) {
                throw new RuntimeException('Lesson draft state update affected 0 rows for modified state.');
            }
        } else {
            $nextVersion = 1;
            $payload = [
                'schema_version' => 2,
                'version'        => $nextVersion,
                'student_id'     => $studentId,
                'lesson_id'      => $lessonId,
                'drafts'         => $drafts,
                'submitted_map'  => $submittedMap,
            ];
            $json = wp_json_encode($payload);
            if (!is_string($json) || $json === '') {
                throw new RuntimeException('Failed to encode lesson draft state for persistence.');
            }

            $inserted = $this->wpdb->insert(
                $table,
                [
                    'student_id' => $studentId,
                    'tool_type'  => $toolType,
                    'tool_key'   => $toolKey,
                    'status'     => 'active',
                    'progress'   => 0.0,
                    'data'       => $json,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                ['%d', '%s', '%s', '%s', '%f', '%s', '%s', '%s']
            );
            if ($inserted === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to insert lesson draft state: ' . ($this->wpdb->last_error ?: 'Database insert failed.'));
            }
        }

        // Immediate read-back verification before acknowledging success
        $verifyRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id, data FROM {$table} WHERE student_id = %d AND tool_type = %s AND tool_key = %s LIMIT 1",
            $studentId,
            $toolType,
            $toolKey
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error) || !is_array($verifyRow)) {
            throw new RuntimeException('Failed to verify persisted lesson draft state: ' . ($this->wpdb->last_error ?: 'Persisted state row missing on read-back.'));
        }
        $verifiedDecoded = json_decode((string) ($verifyRow['data'] ?? ''), true);
        if (!is_array($verifiedDecoded) || (int) ($verifiedDecoded['version'] ?? 0) !== $nextVersion) {
            throw new RuntimeException('Persisted lesson draft state version verification failed.');
        }
        if (
            self::normalizeCanonicalValue($verifiedDecoded['drafts'] ?? []) !== self::normalizeCanonicalValue($drafts) ||
            self::normalizeCanonicalValue($verifiedDecoded['submitted_map'] ?? []) !== self::normalizeCanonicalValue($submittedMap)
        ) {
            throw new RuntimeException('Persisted lesson draft state content verification failed.');
        }
    }

    /**
     * Save durable source context metadata for a submitted doubt in wp_cnm_universal_tool_states
     * with explicit error checking and read-back verification.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function saveDoubtSourceMeta(int $studentId, int $doubtId, array $meta): void {
        if ($studentId <= 0 || $doubtId <= 0) {
            throw new InvalidArgumentException('Valid student ID and doubt ID are required for doubt source metadata.');
        }

        $table = $this->getToolStatesTableName();
        $toolType = 'reconnect_doubt_source_meta';
        $toolKey = 'doubt_' . $doubtId;
        $now = current_time('mysql');

        $cleanMeta = [
            'schema_version' => 2,
            'student_id'     => $studentId,
            'doubt_id'       => $doubtId,
            'source_id'      => isset($meta['source_id']) && is_string($meta['source_id']) && trim($meta['source_id']) !== '' ? sanitize_text_field(trim($meta['source_id'])) : null,
            'source_title'   => isset($meta['source_title']) && is_string($meta['source_title']) && trim($meta['source_title']) !== '' ? sanitize_text_field(trim($meta['source_title'])) : null,
            'source_context' => isset($meta['source_context']) && is_array($meta['source_context']) ? LessonBookmarkRepository::sanitizeSourceContext($meta['source_context']) : [],
            'context_note'   => isset($meta['context_note']) && is_string($meta['context_note']) && trim($meta['context_note']) !== '' ? sanitize_textarea_field(trim($meta['context_note'])) : null,
            'draft_uid'      => isset($meta['draft_uid']) && is_string($meta['draft_uid']) && trim($meta['draft_uid']) !== '' ? sanitize_text_field(trim($meta['draft_uid'])) : null,
        ];

        $existingRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id, data FROM {$table} WHERE student_id = %d AND tool_type = %s AND tool_key = %s LIMIT 1 FOR UPDATE",
            $studentId,
            $toolType,
            $toolKey
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to query existing doubt source metadata: ' . $this->wpdb->last_error);
        }

        if (is_array($existingRow) && !empty($existingRow['id'])) {
            $existingDecoded = json_decode((string) ($existingRow['data'] ?? ''), true);
            $existingVersion = is_array($existingDecoded) ? (int) ($existingDecoded['version'] ?? 1) : 1;
            $existingWithoutVersion = is_array($existingDecoded) ? $existingDecoded : [];
            unset($existingWithoutVersion['version']);

            $isNoOp = is_array($existingDecoded)
                && self::normalizeCanonicalValue($existingWithoutVersion) === self::normalizeCanonicalValue($cleanMeta);

            $nextVersion = $isNoOp ? $existingVersion : ($existingVersion + 1);
            $cleanMeta['version'] = $nextVersion;
            $json = wp_json_encode($cleanMeta);
            if (!is_string($json) || $json === '') {
                throw new RuntimeException('Failed to encode doubt source metadata.');
            }

            $updateCols = ['data' => $json];
            $updateFormats = ['%s'];
            if (!$isNoOp) {
                $updateCols['updated_at'] = $now;
                $updateFormats[] = '%s';
            }

            $updated = $this->wpdb->update(
                $table,
                $updateCols,
                [
                    'id'         => (int) $existingRow['id'],
                    'student_id' => $studentId,
                ],
                $updateFormats,
                ['%d', '%d']
            );
            if ($updated === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to update doubt source metadata: ' . ($this->wpdb->last_error ?: 'Database update failed.'));
            }
            if (!$isNoOp && (int) $updated === 0) {
                throw new RuntimeException('Doubt source metadata update affected 0 rows for modified state.');
            }
        } else {
            $nextVersion = 1;
            $cleanMeta['version'] = $nextVersion;
            $json = wp_json_encode($cleanMeta);
            if (!is_string($json) || $json === '') {
                throw new RuntimeException('Failed to encode doubt source metadata.');
            }

            $inserted = $this->wpdb->insert(
                $table,
                [
                    'student_id' => $studentId,
                    'tool_type'  => $toolType,
                    'tool_key'   => $toolKey,
                    'status'     => 'active',
                    'progress'   => 0.0,
                    'data'       => $json,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                ['%d', '%s', '%s', '%s', '%f', '%s', '%s', '%s']
            );
            if ($inserted === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to insert doubt source metadata: ' . ($this->wpdb->last_error ?: 'Database insert failed.'));
            }
        }

        // Immediate read-back verification before acknowledging success
        $verifyRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id, data FROM {$table} WHERE student_id = %d AND tool_type = %s AND tool_key = %s LIMIT 1",
            $studentId,
            $toolType,
            $toolKey
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error) || !is_array($verifyRow)) {
            throw new RuntimeException('Failed to verify persisted doubt source metadata: ' . ($this->wpdb->last_error ?: 'Metadata row missing on read-back.'));
        }
        $verifiedDecoded = json_decode((string) ($verifyRow['data'] ?? ''), true);
        if (
            !is_array($verifiedDecoded) ||
            (int) ($verifiedDecoded['version'] ?? 0) !== $nextVersion ||
            self::normalizeCanonicalValue($verifiedDecoded) !== self::normalizeCanonicalValue($cleanMeta)
        ) {
            throw new RuntimeException('Persisted doubt source metadata verification failed.');
        }
    }

    /**
     * Get source context metadata for a submitted doubt from durable storage
     * (with legacy usermeta read-only fallback).
     *
     * @throws RuntimeException
     */
    public function getDoubtSourceMeta(int $studentId, int $doubtId): array {
        if ($studentId <= 0 || $doubtId <= 0) {
            return [];
        }

        $table = $this->getToolStatesTableName();
        $toolType = 'reconnect_doubt_source_meta';
        $toolKey = 'doubt_' . $doubtId;

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT data FROM {$table} WHERE student_id = %d AND tool_type = %s AND tool_key = %s LIMIT 1",
            $studentId,
            $toolType,
            $toolKey
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to read doubt source metadata: ' . $this->wpdb->last_error);
        }

        if (is_array($row) && !empty($row['data'])) {
            $decoded = json_decode((string) $row['data'], true);
            if (is_array($decoded)) {
                return [
                    'source_id'      => $decoded['source_id'] ?? null,
                    'source_title'   => $decoded['source_title'] ?? null,
                    'source_context' => isset($decoded['source_context']) && is_array($decoded['source_context']) ? $decoded['source_context'] : [],
                    'context_note'   => $decoded['context_note'] ?? null,
                    'draft_uid'      => $decoded['draft_uid'] ?? null,
                ];
            }
        }

        // Legacy read-only fallback for pre-upgrade usermeta records
        $allMeta = get_user_meta($studentId, 'cnm_reconnect_doubt_context_meta', true);
        if (is_array($allMeta) && isset($allMeta[(string) $doubtId]) && is_array($allMeta[(string) $doubtId])) {
            return $allMeta[(string) $doubtId];
        }

        return [];
    }

    /**
     * Get all unsubmitted private doubt drafts for a student and lesson.
     * Strictly scoped to the owning student; never returned to staff inbox, mentors, or parents.
     */
    public function getDraftsForLesson(int $lessonId, int $studentId): array {
        if ($lessonId <= 0 || $studentId <= 0) {
            return [];
        }
        $state = $this->readLessonDraftState($studentId, $lessonId, false);
        $raw = $state['drafts'];
        $submittedMap = $state['submitted_map'];
        $list = [];
        foreach ($raw as $draftUid => $draft) {
            if (!is_array($draft) || isset($submittedMap[(string) $draftUid])) {
                continue;
            }
            if ((int) ($draft['student_id'] ?? 0) !== $studentId || (int) ($draft['lesson_id'] ?? 0) !== $lessonId) {
                continue;
            }
            $draft['status'] = 'draft';
            $draft['display_status_label'] = 'Private draft';
            $list[] = $draft;
        }
        usort($list, function (array $a, array $b): int {
            return strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));
        });
        return $list;
    }

    /**
     * Get a single unsubmitted private doubt draft by draft_uid for a student and lesson.
     */
    public function getDraftByUid(int $lessonId, int $studentId, string $draftUid): ?array {
        $cleanUid = trim(sanitize_text_field($draftUid));
        if ($lessonId <= 0 || $studentId <= 0 || $cleanUid === '') {
            return null;
        }
        $state = $this->readLessonDraftState($studentId, $lessonId, false);
        $raw = $state['drafts'];
        $submittedMap = $state['submitted_map'];
        if (isset($submittedMap[$cleanUid]) || !isset($raw[$cleanUid]) || !is_array($raw[$cleanUid])) {
            return null;
        }
        $draft = $raw[$cleanUid];
        if ((int) ($draft['student_id'] ?? 0) !== $studentId || (int) ($draft['lesson_id'] ?? 0) !== $lessonId) {
            return null;
        }
        $draft['status'] = 'draft';
        $draft['display_status_label'] = 'Private draft';
        return $draft;
    }

    /**
     * Save or update a private doubt draft for a student and lesson in durable storage.
     * Enforces:
     * - Already-submitted draft_uid cannot be silently overwritten via private-draft editor (409 Conflict).
     * - Captured source context (timestamp/resource/section) is locked when the draft opens unless explicitly creating a new draft.
     * - Action ID idempotency and conflict detection.
     * - Concurrency-safe whole-map serialization and immediate read-back verification.
     */
    public function saveDraft(int $studentId, int $lessonId, array $data): array {
        if ($studentId <= 0 || $lessonId <= 0) {
            throw new InvalidArgumentException('Valid student ID and lesson ID are required.');
        }

        $courseId = (int) ($data['course_id'] ?? 0);
        $draftUid = !empty($data['draft_uid']) ? sanitize_text_field(trim((string) $data['draft_uid'])) : ('drf_' . wp_generate_uuid4());
        $actionId = !empty($data['action_id']) ? sanitize_text_field(trim((string) $data['action_id'])) : null;

        $title = trim(sanitize_text_field((string) ($data['title'] ?? '')));
        $content = trim(wp_kses_post((string) ($data['content'] ?? '')));
        $contextNote = isset($data['context_note']) ? trim(sanitize_textarea_field((string) $data['context_note'])) : '';

        if ($title === '' && $content === '' && $contextNote === '') {
            throw new InvalidArgumentException('Please enter a question or context note before saving a private draft.');
        }

        $allowedRefTypes = [
            'general',
            'video_timestamp',
            'checkpoint_question',
            'video_moment',
            'concept_visual',
            'formula_resource',
            'handbook_section',
        ];
        $incomingRefType = in_array($data['reference_type'] ?? '', $allowedRefTypes, true)
            ? (string) $data['reference_type']
            : 'video_timestamp';
        $rawTsVal = $data['video_timestamp_seconds'] ?? $data['timestamp_seconds'] ?? null;
        $incomingTs = ($rawTsVal !== null && $rawTsVal !== '')
            ? max(0, (int) $rawTsVal)
            : 0;
        $incomingSourceId = isset($data['source_id']) && trim((string) $data['source_id']) !== ''
            ? sanitize_text_field(trim((string) $data['source_id']))
            : (($incomingRefType === 'video_timestamp' || $incomingRefType === 'video_moment') ? ('video_' . $incomingTs) : '');
        $incomingSourceTitle = isset($data['source_title']) && trim((string) $data['source_title']) !== ''
            ? sanitize_text_field(trim((string) $data['source_title']))
            : '';
        $rawDraftSrcCtx = $data['source_context'] ?? [];
        if (is_array($rawDraftSrcCtx)) {
            $incomingSourceCtx = LessonBookmarkRepository::sanitizeSourceContext($rawDraftSrcCtx);
        } elseif (is_string($rawDraftSrcCtx) && trim($rawDraftSrcCtx) !== '') {
            $incomingSourceCtx = ['summary' => sanitize_text_field(trim($rawDraftSrcCtx))];
        } else {
            $incomingSourceCtx = [];
        }

        $this->acquireLessonDraftLock($studentId, $lessonId);
        $txRepo = new EntitlementRepository($this->wpdb);
        $txRepo->beginTransaction();

        try {
            $state = $this->readLessonDraftState($studentId, $lessonId, true);
            $allDrafts = $state['drafts'];
            $submittedMap = $state['submitted_map'];

            // Prevent silently editing an already-submitted question through the private-draft editor
            $submittedRec = isset($submittedMap[$draftUid]) && is_array($submittedMap[$draftUid]) ? $submittedMap[$draftUid] : null;
            if ($submittedRec && !empty($submittedRec['doubt_id'])) {
                throw new ActionConflictException(
                    'This question has already been submitted and cannot be edited through the private-draft editor. Post a follow-up in the reply thread or start a new draft.',
                    $actionId ?: $draftUid,
                    [
                        'conflict_type'     => 'draft_already_submitted',
                        'draft_uid'         => $draftUid,
                        'existing_doubt_id' => (int) $submittedRec['doubt_id'],
                    ],
                    409
                );
            }

            $existing = isset($allDrafts[$draftUid]) && is_array($allDrafts[$draftUid]) ? $allDrafts[$draftUid] : null;
            $now = current_time('mysql');

            if ($existing) {
                $contentUnchanged = (
                    trim((string) ($existing['title'] ?? '')) === $title &&
                    trim((string) ($existing['content'] ?? '')) === $content &&
                    trim((string) ($existing['context_note'] ?? '')) === $contextNote
                );
                if ($actionId !== null && !empty($existing['last_action_id']) && $existing['last_action_id'] === $actionId) {
                    if ($contentUnchanged) {
                        $this->writeLessonDraftState($studentId, $lessonId, $allDrafts, $submittedMap, $state['row']);
                        $txRepo->commitTransaction();
                        $existing['is_replay'] = true;
                        return $existing;
                    }
                    throw new ActionConflictException(
                        "Conflicting draft payload for action identity '{$actionId}'.",
                        $actionId,
                        ['conflict_type' => 'payload_mismatch'],
                        409
                    );
                }
                if ($contentUnchanged && ($actionId === null || $actionId === ($existing['last_action_id'] ?? null))) {
                    $this->writeLessonDraftState($studentId, $lessonId, $allDrafts, $submittedMap, $state['row']);
                    $txRepo->commitTransaction();
                    $existing['is_replay'] = true;
                    return $existing;
                }
                // Preserve the source context captured when the draft was originally opened
                $refType = (string) ($existing['reference_type'] ?? $incomingRefType);
                $capturedTs = isset($existing['video_timestamp_seconds']) ? (int) $existing['video_timestamp_seconds'] : $incomingTs;
                $sourceId = (string) ($existing['source_id'] ?? $incomingSourceId);
                $sourceTitle = (string) ($existing['source_title'] ?? $incomingSourceTitle);
                $sourceCtx = is_array($existing['source_context'] ?? null) && !empty($existing['source_context'])
                    ? $existing['source_context']
                    : $incomingSourceCtx;
                $version = ((int) ($existing['version'] ?? 1)) + 1;
                $createdAt = (string) ($existing['created_at'] ?? $now);
            } else {
                $refType = $incomingRefType;
                $capturedTs = $incomingTs;
                $sourceId = $incomingSourceId;
                $sourceTitle = $incomingSourceTitle;
                $sourceCtx = $incomingSourceCtx;
                $version = 1;
                $createdAt = $now;
            }

            $record = [
                'draft_uid'               => $draftUid,
                'student_id'              => $studentId,
                'course_id'               => $courseId,
                'lesson_id'               => $lessonId,
                'reference_type'          => $refType,
                'video_timestamp_seconds' => $capturedTs,
                'timestamp_seconds'       => $capturedTs,
                'source_id'               => $sourceId,
                'source_title'            => $sourceTitle,
                'source_context'          => $sourceCtx,
                'title'                   => $title,
                'content'                 => $content,
                'context_note'            => $contextNote,
                'status'                  => 'draft',
                'display_status_label'    => 'Private draft',
                'recipient_role'          => 'Authorized Academic Support / Subject Faculty',
                'version'                 => $version,
                'last_action_id'          => $actionId,
                'created_at'              => $createdAt,
                'updated_at'              => $now,
            ];

            $allDrafts[$draftUid] = $record;
            $this->writeLessonDraftState($studentId, $lessonId, $allDrafts, $submittedMap, $state['row']);

            $txRepo->commitTransaction();
            $record['is_replay'] = false;
            return $record;
        } catch (\Throwable $e) {
            $txRepo->rollbackTransaction();
            throw $e;
        } finally {
            $this->releaseLessonDraftLock($studentId, $lessonId);
        }
    }

    /**
     * Delete an unsubmitted private doubt draft owned by the student from durable storage.
     */
    public function deleteDraft(int $lessonId, int $studentId, string $draftUid): bool {
        $cleanUid = trim(sanitize_text_field($draftUid));
        if ($lessonId <= 0 || $studentId <= 0 || $cleanUid === '') {
            return false;
        }

        $this->acquireLessonDraftLock($studentId, $lessonId);
        $txRepo = new EntitlementRepository($this->wpdb);
        $txRepo->beginTransaction();

        try {
            $state = $this->readLessonDraftState($studentId, $lessonId, true);
            $allDrafts = $state['drafts'];
            $submittedMap = $state['submitted_map'];

            if (!is_array($allDrafts) || !isset($allDrafts[$cleanUid])) {
                $txRepo->commitTransaction();
                return false;
            }
            unset($allDrafts[$cleanUid]);
            $this->writeLessonDraftState($studentId, $lessonId, $allDrafts, $submittedMap, $state['row']);

            $txRepo->commitTransaction();
            return true;
        } catch (\Throwable $e) {
            $txRepo->rollbackTransaction();
            throw $e;
        } finally {
            $this->releaseLessonDraftLock($studentId, $lessonId);
        }
    }

    /**
     * Mark a private draft as submitted and remove it from active unsubmitted drafts
     * atomically in durable storage with read-back verification.
     */
    public function markDraftSubmitted(
        int $studentId,
        int $lessonId,
        string $draftUid,
        int $doubtId,
        string $actionId,
        array $canonicalPayload
    ): void {
        $cleanUid = trim(sanitize_text_field($draftUid));
        if ($studentId <= 0 || $lessonId <= 0 || $cleanUid === '') {
            throw new InvalidArgumentException('Valid student, lesson, and draft UID are required to mark a draft submitted.');
        }

        $this->acquireLessonDraftLock($studentId, $lessonId);
        $txRepo = new EntitlementRepository($this->wpdb);
        $txRepo->beginTransaction();

        try {
            $state = $this->readLessonDraftState($studentId, $lessonId, true);
            $allDrafts = $state['drafts'];
            $submittedMap = $state['submitted_map'];

            $submittedMap[$cleanUid] = [
                'draft_uid'         => $cleanUid,
                'doubt_id'          => $doubtId,
                'action_id'         => $actionId,
                'canonical_payload' => $canonicalPayload,
                'submitted_at'      => current_time('mysql'),
            ];
            if (isset($allDrafts[$cleanUid])) {
                unset($allDrafts[$cleanUid]);
            }

            $this->writeLessonDraftState($studentId, $lessonId, $allDrafts, $submittedMap, $state['row']);
            $txRepo->commitTransaction();
        } catch (\Throwable $e) {
            $txRepo->rollbackTransaction();
            throw $e;
        } finally {
            $this->releaseLessonDraftLock($studentId, $lessonId);
        }
    }

    /**
     * Get the map of submitted draft records for a student and lesson.
     */
    public function getSubmittedDraftMap(int $studentId, int $lessonId): array {
        if ($studentId <= 0 || $lessonId <= 0) {
            return [];
        }
        $state = $this->readLessonDraftState($studentId, $lessonId, false);
        return $state['submitted_map'];
    }

    /**
     * Get a single submitted draft record by draft_uid.
     */
    public function getSubmittedDraftRecord(int $studentId, int $lessonId, string $draftUid): ?array {
        $map = $this->getSubmittedDraftMap($studentId, $lessonId);
        $cleanUid = trim(sanitize_text_field($draftUid));
        if ($cleanUid === '' || !isset($map[$cleanUid]) || !is_array($map[$cleanUid])) {
            return null;
        }
        return $map[$cleanUid];
    }

    /**
     * Authoritatively reconcile whether an uncertain submission (by action_id and/or draft_uid)
     * was committed on the server for the requested lesson.
     *
     * @throws ActionConflictException
     * @throws RuntimeException
     */
    public function reconcileSubmissionStatus(
        int $studentId,
        int $lessonId,
        ?string $actionId = null,
        ?string $draftUid = null
    ): array {
        $cleanAction = $actionId !== null ? trim(sanitize_text_field($actionId)) : '';
        $cleanDraft = $draftUid !== null ? trim(sanitize_text_field($draftUid)) : '';

        if ($cleanAction !== '') {
            $receipt = $this->getActionReceipt($cleanAction, false);
            if ($receipt) {
                if ((int) $receipt['actor_id'] !== $studentId) {
                    throw new ActionConflictException(
                        "Action identity '{$cleanAction}' belongs to a different actor.",
                        $cleanAction,
                        ['conflict_type' => 'actor_mismatch'],
                        409
                    );
                }
                if ((string) $receipt['operation'] !== 'create') {
                    throw new ActionConflictException(
                        "Action identity '{$cleanAction}' was used for a non-submission operation.",
                        $cleanAction,
                        [
                            'conflict_type'      => 'operation_mismatch',
                            'existing_operation' => (string) $receipt['operation'],
                        ],
                        409
                    );
                }
                $doubt = $this->getDoubtById((int) $receipt['doubt_id']);
                if ($doubt && (int) $doubt['student_id'] === $studentId) {
                    if ($lessonId > 0 && (int) $doubt['lesson_id'] !== $lessonId) {
                        throw new ActionConflictException(
                            "Action identity '{$cleanAction}' belongs to a different lesson.",
                            $cleanAction,
                            [
                                'conflict_type'    => 'lesson_mismatch',
                                'requested_lesson' => $lessonId,
                                'existing_lesson'  => (int) $doubt['lesson_id'],
                            ],
                            409
                        );
                    }
                    return [
                        'committed'  => true,
                        'matched_by' => 'action_id',
                        'action_id'  => $cleanAction,
                        'draft_uid'  => $cleanDraft ?: ($doubt['draft_uid'] ?? null),
                        'doubt'      => $doubt,
                    ];
                }
            }

            $doubtsTable = $this->getTableName();
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$doubtsTable} WHERE student_id = %d AND action_id = %s LIMIT 1",
                $studentId,
                $cleanAction
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to query doubt during reconciliation: ' . $this->wpdb->last_error);
            }
            if ($row) {
                if ($lessonId > 0 && (int) $row['lesson_id'] !== $lessonId) {
                    throw new ActionConflictException(
                        "Action identity '{$cleanAction}' belongs to a different lesson.",
                        $cleanAction,
                        [
                            'conflict_type'    => 'lesson_mismatch',
                            'requested_lesson' => $lessonId,
                            'existing_lesson'  => (int) $row['lesson_id'],
                        ],
                        409
                    );
                }
                $doubt = $this->formatDoubtRow($row);
                return [
                    'committed'  => true,
                    'matched_by' => 'action_id',
                    'action_id'  => $cleanAction,
                    'draft_uid'  => $cleanDraft ?: ($doubt['draft_uid'] ?? null),
                    'doubt'      => $doubt,
                ];
            }
        }

        if ($cleanDraft !== '' && $lessonId > 0) {
            $subRec = $this->getSubmittedDraftRecord($studentId, $lessonId, $cleanDraft);
            if ($subRec && !empty($subRec['doubt_id'])) {
                $doubt = $this->getDoubtById((int) $subRec['doubt_id']);
                if ($doubt && (int) $doubt['student_id'] === $studentId) {
                    if ((int) $doubt['lesson_id'] !== $lessonId) {
                        throw new ActionConflictException(
                            "Submitted draft '{$cleanDraft}' belongs to a different lesson.",
                            $cleanAction ?: $cleanDraft,
                            [
                                'conflict_type'    => 'lesson_mismatch',
                                'requested_lesson' => $lessonId,
                                'existing_lesson'  => (int) $doubt['lesson_id'],
                            ],
                            409
                        );
                    }
                    return [
                        'committed'  => true,
                        'matched_by' => 'draft_uid',
                        'action_id'  => (string) ($subRec['action_id'] ?? $cleanAction),
                        'draft_uid'  => $cleanDraft,
                        'doubt'      => $doubt,
                    ];
                }
            }
        }

        return [
            'committed'  => false,
            'matched_by' => null,
            'action_id'  => $cleanAction ?: null,
            'draft_uid'  => $cleanDraft ?: null,
            'doubt'      => null,
        ];
    }

    /**
     * Return a parent-safe aggregate summary for a student (strictly aggregate counts only;
     * never exposes private doubt drafts, question text, context notes, or reply threads).
     */
    public function getParentSafeSummaryForStudent(int $studentId): array {
        if ($studentId <= 0) {
            return [
                'student_id'            => 0,
                'total_submitted_count' => 0,
                'open_count'            => 0,
                'answered_count'        => 0,
                'resolved_count'        => 0,
            ];
        }
        $table = $this->getTableName();
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT status, COUNT(*) AS cnt FROM {$table} WHERE student_id = %d GROUP BY status",
            $studentId
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to query parent-safe summary: ' . $this->wpdb->last_error);
        }
        $total = 0;
        $open = 0;
        $answered = 0;
        $resolved = 0;
        foreach ($rows ?: [] as $r) {
            $st = strtolower((string) ($r['status'] ?? ''));
            $cnt = (int) ($r['cnt'] ?? 0);
            $total += $cnt;
            if ($st === 'resolved') {
                $resolved += $cnt;
            } elseif ($st === 'answered') {
                $answered += $cnt;
            } else {
                $open += $cnt;
            }
        }
        return [
            'student_id'            => $studentId,
            'total_submitted_count' => $total,
            'open_count'            => $open,
            'answered_count'        => $answered,
            'resolved_count'        => $resolved,
        ];
    }

    /**
     * Fetch student <-> mentor direct chat threads (`reference_type = 'mentor_chat'`) with hydrated messages.
     */
    public function getMentorChatThreadsForStudent(int $studentId, int $limit = 30): array {
        if ($studentId <= 0) {
            return [];
        }
        $threads = $this->getDoubtsForStudent($studentId, ['reference_type' => 'mentor_chat'], $limit, 0);
        foreach ($threads as &$thread) {
            $tid = (int) ($thread['id'] ?? 0);
            $replies = $tid > 0 ? $this->getRepliesForDoubt($tid) : [];
            $messages = [
                [
                    'id'          => 0,
                    'author_id'   => (int) ($thread['student_id'] ?? 0),
                    'author_role' => 'student',
                    'content'     => (string) ($thread['content'] ?? ''),
                    'created_at'  => (string) ($thread['created_at'] ?? ''),
                ],
            ];
            foreach ($replies as $rep) {
                $messages[] = [
                    'id'          => (int) ($rep['id'] ?? 0),
                    'author_id'   => (int) ($rep['author_id'] ?? 0),
                    'author_role' => (string) ($rep['author_role'] ?? 'tutor'),
                    'content'     => (string) ($rep['content'] ?? ''),
                    'created_at'  => (string) ($rep['created_at'] ?? ''),
                ];
            }
            $thread['messages'] = $messages;
        }
        unset($thread);
        return $threads;
    }
}
