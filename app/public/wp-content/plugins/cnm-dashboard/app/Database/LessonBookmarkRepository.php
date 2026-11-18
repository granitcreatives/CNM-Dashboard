<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use wpdb;
use InvalidArgumentException;
use CNM\Dashboard\Exceptions\ActionConflictException;

/**
 * Lesson Bookmark Repository
 *
 * Provides server-backed, student-owned saved moments / bookmarks for course lessons.
 * Guarantees idempotency via action_id and collision-safe canonical uniqueness across:
 * - Video moments: (student_id, lesson_id, timestamp_seconds)
 * - Non-video resources: (student_id, lesson_id, reference_type, source_id)
 */
class LessonBookmarkRepository {
    public const REF_VIDEO_MOMENT     = 'video_moment';
    public const REF_CONCEPT_VISUAL   = 'concept_visual';
    public const REF_FORMULA_RESOURCE = 'formula_resource';
    public const REF_HANDBOOK_SECTION = 'handbook_section';

    public const SYNTHETIC_TS_BASE = 1000000000;

    protected wpdb $wpdb;
    protected string $tableName;
    protected SchemaInspector $schemaInspector;

    public function __construct(?wpdb $wpdb = null, ?SchemaInspector $schemaInspector = null) {
        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }
        $this->tableName = $this->wpdb->prefix . 'cnm_lesson_bookmarks';
        $this->schemaInspector = $schemaInspector ?? new SchemaInspector($this->wpdb);
    }

    /**
     * Read-only schema and unique-index postcondition check.
     * Verifies that the versioned migration (8.26.0) has been applied and all canonical
     * columns, nullability rules, and unique index definitions are active before permitting
     * writes that depend on database uniqueness guarantees.
     *
     * Never executes DDL or backfill mutations.
     *
     * @throws \RuntimeException If the bookmark schema or any required unique index is incomplete.
     */
    public function assertCanonicalWriteSchemaReady(): void {
        try {
            $this->schemaInspector->assertTableExists($this->tableName, '8.26.0', static::class);

            $requiredColumns = [
                'id',
                'student_id',
                'lesson_id',
                'course_id',
                'reference_type',
                'source_id',
                'timestamp_seconds',
                'captured_timestamp_seconds',
                'title',
                'note',
                'action_id',
                'created_at',
                'updated_at',
            ];
            foreach ($requiredColumns as $column) {
                $this->schemaInspector->assertColumnExists($this->tableName, $column, '8.26.0', static::class);
            }

            $this->schemaInspector->assertColumnDefinition(
                $this->tableName,
                'reference_type',
                ['type' => 'varchar(32)', 'nullable' => false, 'default' => 'video_moment'],
                '8.26.0',
                static::class
            );
            $this->schemaInspector->assertColumnDefinition(
                $this->tableName,
                'source_id',
                ['type' => 'varchar(191)', 'nullable' => false, 'default' => ''],
                '8.26.0',
                static::class
            );
            $this->schemaInspector->assertColumnDefinition(
                $this->tableName,
                'timestamp_seconds',
                ['type' => 'int(10) unsigned', 'nullable' => true, 'default' => null],
                '8.26.0',
                static::class
            );
            $this->schemaInspector->assertColumnDefinition(
                $this->tableName,
                'captured_timestamp_seconds',
                ['type' => 'int(10) unsigned', 'nullable' => false, 'default' => '0'],
                '8.26.0',
                static::class
            );

            $this->schemaInspector->assertIndexDefinition(
                $this->tableName,
                'uq_student_lesson_ts',
                ['unique' => true, 'columns' => ['student_id', 'lesson_id', 'timestamp_seconds']],
                '8.26.0',
                static::class
            );
            $this->schemaInspector->assertIndexDefinition(
                $this->tableName,
                'uq_student_bookmark_action',
                ['unique' => true, 'columns' => ['student_id', 'action_id']],
                '8.26.0',
                static::class
            );
            $this->schemaInspector->assertIndexDefinition(
                $this->tableName,
                'uq_student_lesson_resource',
                ['unique' => true, 'columns' => ['student_id', 'lesson_id', 'reference_type', 'source_id']],
                '8.26.0',
                static::class
            );
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                'Bookmark storage schema is incomplete; canonical uniqueness guarantees are not active: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }

    /**
     * Normalize reference_type into one of the four approved RECONNECT Slice 3 types.
     */
    public static function normalizeReferenceType(?string $type): string {
        $clean = strtolower(trim((string) $type));
        if ($clean === 'concept_visual' || $clean === 'visual' || $clean === 'visuals') {
            return self::REF_CONCEPT_VISUAL;
        }
        if ($clean === 'formula_resource' || $clean === 'formula_chart' || $clean === 'formula' || $clean === 'formulas') {
            return self::REF_FORMULA_RESOURCE;
        }
        if ($clean === 'handbook_section' || $clean === 'handbook') {
            return self::REF_HANDBOOK_SECTION;
        }
        return self::REF_VIDEO_MOMENT;
    }

    /**
     * Normalize canonical source_id for bookmark identity:
     * - Video moments are canonically keyed by 'video_{timestamp_seconds}'.
     * - Non-video resources are canonically keyed by their trimmed source_id.
     */
    public static function normalizeSourceId(string $referenceType, ?string $sourceId, int $capturedTimestamp = 0): string {
        $canonicalType = self::normalizeReferenceType($referenceType);
        $clean = sanitize_text_field(trim((string) $sourceId));
        if ($canonicalType === self::REF_VIDEO_MOMENT) {
            return $clean !== '' ? $clean : ('video_' . max(0, $capturedTimestamp));
        }
        return $clean;
    }

    /**
     * Build a deterministic human-readable canonical identity key for a bookmark reference.
     */
    public static function buildCanonicalResourceKey(string $referenceType, ?string $sourceId, int $capturedTimestamp = 0): string {
        $canonicalType = self::normalizeReferenceType($referenceType);
        $canonicalSource = self::normalizeSourceId($canonicalType, $sourceId, $capturedTimestamp);
        return $canonicalType . ':' . strtolower($canonicalSource);
    }

    /**
     * Sanitize an arbitrary source_context array recursively.
     */
    public static function sanitizeSourceContext(array $ctx): array {
        $clean = [];
        foreach ($ctx as $k => $v) {
            $cleanKey = sanitize_key((string) $k);
            if ($cleanKey === '') {
                continue;
            }
            if (is_scalar($v)) {
                $clean[$cleanKey] = sanitize_text_field((string) $v);
            }
        }
        return $clean;
    }

    /**
     * Encode structured reference metadata into the note column when saving a resource reference
     * or a video moment with rich source context.
     */
    public static function packReferenceNote(
        string $referenceType,
        string $sourceId,
        int $capturedTimestamp,
        ?string $personalNote = null,
        array $sourceContext = []
    ): ?string {
        $canonicalType = self::normalizeReferenceType($referenceType);
        $cleanSourceId = sanitize_text_field(trim($sourceId));
        $cleanContext = self::sanitizeSourceContext($sourceContext);
        $defaultVideoSourceId = 'video_' . max(0, $capturedTimestamp);
        if (
            $canonicalType === self::REF_VIDEO_MOMENT &&
            empty($cleanContext) &&
            ($cleanSourceId === '' || $cleanSourceId === $defaultVideoSourceId)
        ) {
            return $personalNote !== null ? sanitize_textarea_field($personalNote) : null;
        }
        $envelope = [
            '__cnm_ref_v1'               => true,
            'reference_type'             => $canonicalType,
            'source_id'                  => $cleanSourceId !== '' ? $cleanSourceId : $defaultVideoSourceId,
            'captured_timestamp_seconds' => max(0, $capturedTimestamp),
            'personal_note'              => $personalNote !== null ? sanitize_textarea_field($personalNote) : null,
            'source_context'             => $cleanContext,
        ];
        $encoded = wp_json_encode($envelope);
        return is_string($encoded) ? $encoded : ($personalNote !== null ? sanitize_textarea_field($personalNote) : null);
    }

    /**
     * Unpack a raw note column value into structured metadata + personal note.
     */
    public static function unpackReferenceNote(?string $rawNote, int $rawDbTimestamp): array {
        $isSynthetic = ($rawDbTimestamp >= self::SYNTHETIC_TS_BASE);
        $defaultTs = $isSynthetic ? 0 : max(0, $rawDbTimestamp);
        $defaultRef = [
            'is_packed'                  => false,
            'reference_type'             => self::REF_VIDEO_MOMENT,
            'source_id'                  => 'video_' . $defaultTs,
            'captured_timestamp_seconds' => $defaultTs,
            'personal_note'              => $rawNote,
            'source_context'             => [],
        ];

        if (!is_string($rawNote) || $rawNote === '' || $rawNote[0] !== '{') {
            return $defaultRef;
        }

        $decoded = json_decode($rawNote, true);
        if (!is_array($decoded) || empty($decoded['__cnm_ref_v1'])) {
            return $defaultRef;
        }

        $refType = self::normalizeReferenceType((string) ($decoded['reference_type'] ?? self::REF_VIDEO_MOMENT));
        $capturedTs = isset($decoded['captured_timestamp_seconds'])
            ? max(0, (int) $decoded['captured_timestamp_seconds'])
            : $defaultTs;
        $sourceId = trim((string) ($decoded['source_id'] ?? ''));
        if ($sourceId === '') {
            $sourceId = 'video_' . $capturedTs;
        }

        return [
            'is_packed'                  => true,
            'reference_type'             => $refType,
            'source_id'                  => $sourceId,
            'captured_timestamp_seconds' => $refType === self::REF_VIDEO_MOMENT ? $defaultTs : $capturedTs,
            'personal_note'              => isset($decoded['personal_note']) && is_string($decoded['personal_note'])
                ? $decoded['personal_note']
                : null,
            'source_context'             => isset($decoded['source_context']) && is_array($decoded['source_context'])
                ? $decoded['source_context']
                : [],
        ];
    }

    /**
     * Hydrate a raw database bookmark row with normalized reference_type, source_id,
     * source_context, clean personal note, and real timestamp_seconds.
     */
    public function hydrateBookmarkRow(array $row): array {
        $rawDbTs = isset($row['timestamp_seconds']) && $row['timestamp_seconds'] !== null
            ? (int) $row['timestamp_seconds']
            : 0;
        $rawCapTs = isset($row['captured_timestamp_seconds']) && $row['captured_timestamp_seconds'] !== null
            ? (int) $row['captured_timestamp_seconds']
            : $rawDbTs;
        $rawNote = isset($row['note']) && is_string($row['note']) ? $row['note'] : null;
        $unpacked = self::unpackReferenceNote($rawNote, $rawDbTs > 0 ? $rawDbTs : $rawCapTs);

        $colRefType = isset($row['reference_type']) && trim((string) $row['reference_type']) !== ''
            ? self::normalizeReferenceType((string) $row['reference_type'])
            : null;
        $colSourceId = isset($row['source_id']) && trim((string) $row['source_id']) !== ''
            ? trim((string) $row['source_id'])
            : null;

        $effectiveRefType = !empty($unpacked['is_packed'])
            ? (string) $unpacked['reference_type']
            : ($colRefType ?? self::REF_VIDEO_MOMENT);
        $effectiveCapTs = !empty($unpacked['is_packed'])
            ? (int) $unpacked['captured_timestamp_seconds']
            : (($effectiveRefType === self::REF_VIDEO_MOMENT && $rawDbTs < self::SYNTHETIC_TS_BASE) ? $rawDbTs : $rawCapTs);
        $effectiveSourceId = ($colSourceId !== null && $colSourceId !== '')
            ? $colSourceId
            : (!empty($unpacked['is_packed']) ? (string) $unpacked['source_id'] : ('video_' . max(0, $effectiveCapTs)));

        $srcCtx = (array) $unpacked['source_context'];
        $row['id'] = (int) ($row['id'] ?? 0);
        $row['student_id'] = (int) ($row['student_id'] ?? 0);
        $row['lesson_id'] = (int) ($row['lesson_id'] ?? 0);
        $row['course_id'] = (int) ($row['course_id'] ?? 0);
        $row['timestamp_seconds'] = max(0, $effectiveCapTs);
        $row['reference_type'] = $effectiveRefType;
        $row['source_id'] = $effectiveSourceId;
        $row['resource_key'] = self::buildCanonicalResourceKey($effectiveRefType, $effectiveSourceId, $effectiveCapTs);
        $row['source_title'] = (string) ($srcCtx['source_title'] ?? '');
        $row['source_context'] = $srcCtx;
        $row['note'] = $unpacked['personal_note'];
        $row['source_status'] = $row['source_status'] ?? 'available';
        $row['source_status_message'] = $row['source_status_message'] ?? '';

        return $row;
    }

    /**
     * Find an existing bookmark row by canonical identity:
     * - Video moments: (student_id, lesson_id, timestamp_seconds)
     * - Non-video resources: (student_id, lesson_id, reference_type, source_id)
     */
    protected function findBookmarkRowByCanonicalIdentity(
        int $studentId,
        int $lessonId,
        string $referenceType,
        string $canonicalSourceId,
        int $capturedTimestamp
    ): ?array {
        if ($referenceType === self::REF_VIDEO_MOMENT) {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableName}
                 WHERE student_id = %d
                   AND lesson_id = %d
                   AND ((reference_type = %s AND source_id = %s) OR timestamp_seconds = %d)
                 LIMIT 1",
                $studentId,
                $lessonId,
                self::REF_VIDEO_MOMENT,
                $canonicalSourceId,
                $capturedTimestamp
            ), ARRAY_A);
            return $row ?: null;
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableName}
             WHERE student_id = %d
               AND lesson_id = %d
               AND reference_type = %s
               AND source_id = %s
             LIMIT 1",
            $studentId,
            $lessonId,
            $referenceType,
            $canonicalSourceId
        ), ARRAY_A);
        return $row ?: null;
    }

    /**
     * Validate that an existing bookmark row matched by action_id belongs to the intended lesson
     * and matches the canonical bookmark payload. Throws ActionConflictException (HTTP 409) on mismatch.
     */
    protected function validateActionReplayRow(
        array $existingRow,
        string $actionId,
        int $lessonId,
        int $courseId,
        string $canonicalRefType,
        string $canonicalSourceId,
        int $capturedTimestamp,
        string $title,
        ?string $personalNote,
        array $sourceContext,
        bool $strictTitleValidation = true
    ): array {
        $hydrated = $this->hydrateBookmarkRow($existingRow);

        if ((int) ($hydrated['lesson_id'] ?? 0) !== $lessonId) {
            throw new ActionConflictException(
                "Bookmark action identity '{$actionId}' cannot be reused across different lessons.",
                $actionId,
                [
                    'conflict_type'       => 'lesson_mismatch',
                    'requested_lesson_id' => $lessonId,
                    'existing_lesson_id'  => (int) ($hydrated['lesson_id'] ?? 0),
                ],
                409
            );
        }

        if ($courseId > 0 && (int) ($hydrated['course_id'] ?? 0) > 0 && (int) $hydrated['course_id'] !== $courseId) {
            throw new ActionConflictException(
                "Bookmark action identity '{$actionId}' cannot be reused across different courses.",
                $actionId,
                [
                    'conflict_type'       => 'course_mismatch',
                    'requested_course_id' => $courseId,
                    'existing_course_id'  => (int) $hydrated['course_id'],
                ],
                409
            );
        }

        $existingRefType = self::normalizeReferenceType((string) ($hydrated['reference_type'] ?? self::REF_VIDEO_MOMENT));
        if ($existingRefType !== $canonicalRefType) {
            throw new ActionConflictException(
                "Bookmark action identity '{$actionId}' cannot be reused for a different reference_type.",
                $actionId,
                [
                    'conflict_type'            => 'reference_type_mismatch',
                    'requested_reference_type' => $canonicalRefType,
                    'existing_reference_type'  => $existingRefType,
                ],
                409
            );
        }

        if ($canonicalRefType === self::REF_VIDEO_MOMENT) {
            if ((int) ($hydrated['timestamp_seconds'] ?? 0) !== $capturedTimestamp) {
                throw new ActionConflictException(
                    "Bookmark action identity '{$actionId}' cannot be reused for a different video timestamp.",
                    $actionId,
                    [
                        'conflict_type'       => 'timestamp_mismatch',
                        'requested_timestamp' => $capturedTimestamp,
                        'existing_timestamp'  => (int) ($hydrated['timestamp_seconds'] ?? 0),
                    ],
                    409
                );
            }
        } else {
            $existingSrcId = strtolower(trim((string) ($hydrated['source_id'] ?? '')));
            if ($existingSrcId !== strtolower(trim($canonicalSourceId))) {
                throw new ActionConflictException(
                    "Bookmark action identity '{$actionId}' cannot be reused for a different resource source_id.",
                    $actionId,
                    [
                        'conflict_type'       => 'source_id_mismatch',
                        'requested_source_id' => $canonicalSourceId,
                        'existing_source_id'  => (string) ($hydrated['source_id'] ?? ''),
                    ],
                    409
                );
            }
        }

        $existingTitle = trim((string) ($hydrated['title'] ?? ''));
        $requestedTitle = trim($title);
        if ($strictTitleValidation && $requestedTitle !== '' && $existingTitle !== '' && $requestedTitle !== $existingTitle) {
            throw new ActionConflictException(
                "Conflicting bookmark title payload for action identity '{$actionId}'.",
                $actionId,
                [
                    'conflict_type'   => 'title_mismatch',
                    'requested_title' => $requestedTitle,
                    'existing_title'  => $existingTitle,
                ],
                409
            );
        }

        $existingNote = isset($hydrated['note']) && $hydrated['note'] !== null ? trim((string) $hydrated['note']) : null;
        $requestedNote = $personalNote !== null ? trim((string) $personalNote) : null;
        if ($requestedNote !== null && $existingNote !== null && $requestedNote !== $existingNote) {
            throw new ActionConflictException(
                "Conflicting bookmark note payload for action identity '{$actionId}'.",
                $actionId,
                [
                    'conflict_type'  => 'note_mismatch',
                    'requested_note' => $requestedNote,
                    'existing_note'  => $existingNote,
                ],
                409
            );
        }

        $existingCtx = is_array($hydrated['source_context'] ?? null) ? $hydrated['source_context'] : [];
        if (!empty($sourceContext) && !empty($existingCtx)) {
            $normReqCtx = self::sanitizeSourceContext($sourceContext);
            $normExCtx = self::sanitizeSourceContext($existingCtx);
            ksort($normReqCtx);
            ksort($normExCtx);
            if ($normReqCtx !== $normExCtx) {
                throw new ActionConflictException(
                    "Conflicting bookmark source_context payload for action identity '{$actionId}'.",
                    $actionId,
                    [
                        'conflict_type'            => 'source_context_mismatch',
                        'requested_source_context' => $normReqCtx,
                        'existing_source_context'  => $normExCtx,
                    ],
                    409
                );
            }
        }

        $hydrated['already_saved'] = true;
        return $hydrated;
    }

    /**
     * Create or retrieve an existing bookmark (idempotent / deduplicated).
     *
     * @param int         $studentId
     * @param int         $lessonId
     * @param int         $timestampSeconds
     * @param string      $title
     * @param string|null $note
     * @param string|null $actionId
     * @param int         $courseId
     * @return array
     */
    public function createBookmark(
        int $studentId,
        int $lessonId,
        int $timestampSeconds,
        string $title = '',
        ?string $note = null,
        ?string $actionId = null,
        int $courseId = 0
    ): array {
        if ($studentId <= 0 || $lessonId <= 0 || $timestampSeconds < 0) {
            throw new InvalidArgumentException('Valid student ID, lesson ID, and non-negative timestamp are required.');
        }

        $unpacked = self::unpackReferenceNote($note, $timestampSeconds);
        $canonicalRefType = self::REF_VIDEO_MOMENT;
        $capturedTs = ($timestampSeconds >= self::SYNTHETIC_TS_BASE && !empty($unpacked['is_packed']))
            ? max(0, (int) ($unpacked['captured_timestamp_seconds'] ?? 0))
            : max(0, $timestampSeconds);
        $personalNote = $note !== null ? sanitize_textarea_field($note) : null;
        $sourceContext = [];
        $rawSourceId = '';

        if (!empty($unpacked['is_packed'])) {
            $canonicalRefType = self::normalizeReferenceType((string) $unpacked['reference_type']);
            $rawSourceId = trim((string) ($unpacked['source_id'] ?? ''));
            $capturedTs = max(0, (int) ($unpacked['captured_timestamp_seconds'] ?? $capturedTs));
            $personalNote = isset($unpacked['personal_note']) && is_string($unpacked['personal_note'])
                ? sanitize_textarea_field($unpacked['personal_note'])
                : null;
            $sourceContext = is_array($unpacked['source_context'] ?? null)
                ? self::sanitizeSourceContext($unpacked['source_context'])
                : [];
        }

        $canonicalSourceId = self::normalizeSourceId($canonicalRefType, $rawSourceId, $capturedTs);
        if ($canonicalRefType !== self::REF_VIDEO_MOMENT && $canonicalSourceId === '') {
            throw new InvalidArgumentException('A non-empty source_id is required when saving a non-video lesson resource reference.');
        }

        if (!empty($unpacked['is_packed']) || $canonicalRefType !== self::REF_VIDEO_MOMENT || !empty($sourceContext)) {
            $note = self::packReferenceNote(
                $canonicalRefType,
                $canonicalSourceId,
                $capturedTs,
                $personalNote,
                $sourceContext
            );
        } else {
            $note = $personalNote;
        }

        $title = trim(sanitize_text_field($title));
        if ($title === '') {
            if ($canonicalRefType !== self::REF_VIDEO_MOMENT) {
                $srcTitle = (string) ($sourceContext['source_title'] ?? $canonicalSourceId);
                $title = $srcTitle !== '' ? $srcTitle : 'Saved Resource';
            } else {
                $mins = (int) floor($capturedTs / 60);
                $secs = $capturedTs % 60;
                $title = sprintf('Moment at %02d:%02d', $mins, $secs);
            }
        }
        $actionId = ($actionId !== null && trim($actionId) !== '') ? sanitize_text_field(trim($actionId)) : null;
        $strictTitleValidation = !empty($unpacked['is_packed']) || $canonicalRefType !== self::REF_VIDEO_MOMENT;

        // Verify canonical schema and unique index definitions are active before executing any write
        $this->assertCanonicalWriteSchemaReady();

        // 1. Check idempotency by action_id if provided, validating against lesson and payload
        if ($actionId !== null) {
            $existing = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableName} WHERE student_id = %d AND action_id = %s LIMIT 1",
                $studentId,
                $actionId
            ), ARRAY_A);

            if ($existing) {
                return $this->validateActionReplayRow(
                    $existing,
                    $actionId,
                    $lessonId,
                    $courseId,
                    $canonicalRefType,
                    $canonicalSourceId,
                    $capturedTs,
                    $title,
                    $personalNote,
                    $sourceContext,
                    $strictTitleValidation
                );
            }
        }

        // 2. Check duplicate for the same canonical reference (video moment timestamp OR non-video reference_type + source_id)
        $existingRef = $this->findBookmarkRowByCanonicalIdentity(
            $studentId,
            $lessonId,
            $canonicalRefType,
            $canonicalSourceId,
            $capturedTs
        );

        if ($existingRef) {
            $hydrated = $this->hydrateBookmarkRow($existingRef);
            $hydrated['already_saved'] = true;
            return $hydrated;
        }

        // 3. Insert new bookmark using collision-safe canonical identity columns
        $now = current_time('mysql');
        $dbTimestampSeconds = ($canonicalRefType === self::REF_VIDEO_MOMENT) ? $capturedTs : null;

        if ($dbTimestampSeconds !== null) {
            $inserted = $this->wpdb->insert(
                $this->tableName,
                [
                    'student_id'                 => $studentId,
                    'lesson_id'                  => $lessonId,
                    'course_id'                  => $courseId,
                    'reference_type'             => $canonicalRefType,
                    'source_id'                  => $canonicalSourceId,
                    'timestamp_seconds'          => $dbTimestampSeconds,
                    'captured_timestamp_seconds' => $capturedTs,
                    'title'                      => $title,
                    'note'                       => $note,
                    'action_id'                  => $actionId,
                    'created_at'                 => $now,
                    'updated_at'                 => $now,
                ],
                ['%d', '%d', '%d', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s']
            );
        } else {
            // Non-video resource: store NULL in timestamp_seconds so uq_student_lesson_ts never collides,
            // and enforce uniqueness via uq_student_lesson_resource (student_id, lesson_id, reference_type, source_id)
            $sql = "INSERT INTO `{$this->tableName}`
                (`student_id`, `lesson_id`, `course_id`, `reference_type`, `source_id`, `timestamp_seconds`, `captured_timestamp_seconds`, `title`, `note`, `action_id`, `created_at`, `updated_at`)
                VALUES (%d, %d, %d, %s, %s, NULL, %d, %s, "
                . ($note !== null ? '%s' : 'NULL') . ", "
                . ($actionId !== null ? '%s' : 'NULL') . ", %s, %s)";
            $bindArgs = [$studentId, $lessonId, $courseId, $canonicalRefType, $canonicalSourceId, $capturedTs, $title];
            if ($note !== null) {
                $bindArgs[] = $note;
            }
            if ($actionId !== null) {
                $bindArgs[] = $actionId;
            }
            $bindArgs[] = $now;
            $bindArgs[] = $now;
            $inserted = $this->wpdb->query($this->wpdb->prepare($sql, $bindArgs));
        }

        if (!$inserted || !empty($this->wpdb->last_error)) {
            // Concurrent race check: re-query in case unique constraint caught it
            if ($actionId !== null) {
                $raceAction = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$this->tableName} WHERE student_id = %d AND action_id = %s LIMIT 1",
                    $studentId,
                    $actionId
                ), ARRAY_A);

                if ($raceAction) {
                    return $this->validateActionReplayRow(
                        $raceAction,
                        $actionId,
                        $lessonId,
                        $courseId,
                        $canonicalRefType,
                        $canonicalSourceId,
                        $capturedTs,
                        $title,
                        $personalNote,
                        $sourceContext,
                        $strictTitleValidation
                    );
                }
            }

            $raceRow = $this->findBookmarkRowByCanonicalIdentity(
                $studentId,
                $lessonId,
                $canonicalRefType,
                $canonicalSourceId,
                $capturedTs
            );

            if ($raceRow) {
                $hydrated = $this->hydrateBookmarkRow($raceRow);
                $hydrated['already_saved'] = true;
                return $hydrated;
            }

            error_log("CNM LessonBookmarkRepository Error: Failed to insert bookmark for student {$studentId}, lesson {$lessonId}: " . $this->wpdb->last_error);
            throw new \RuntimeException('Failed to save bookmark.');
        }

        $id = (int) $this->wpdb->insert_id;
        $saved = $this->getBookmark($studentId, $id);
        if (!$saved) {
            $saved = $this->hydrateBookmarkRow([
                'id'                         => $id,
                'student_id'                 => $studentId,
                'lesson_id'                  => $lessonId,
                'course_id'                  => $courseId,
                'reference_type'             => $canonicalRefType,
                'source_id'                  => $canonicalSourceId,
                'timestamp_seconds'          => $dbTimestampSeconds,
                'captured_timestamp_seconds' => $capturedTs,
                'title'                      => $title,
                'note'                       => $note,
                'action_id'                  => $actionId,
                'created_at'                 => $now,
                'updated_at'                 => $now,
            ]);
        }
        $saved['already_saved'] = false;
        return $saved;
    }

    /**
     * Get all bookmarks for a student and lesson.
     *
     * @param int $studentId
     * @param int $lessonId
     * @return array
     * @throws \RuntimeException
     */
    public function getBookmarksForLesson(int $studentId, int $lessonId): array {
        if ($studentId <= 0 || $lessonId <= 0) {
            return [];
        }

        $this->wpdb->last_error = '';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->tableName}
             WHERE student_id = %d AND lesson_id = %d",
            $studentId,
            $lessonId
        ), ARRAY_A);

        if ($rows === null || !empty($this->wpdb->last_error)) {
            throw new \RuntimeException(
                'Database error retrieving lesson bookmarks: ' . ($this->wpdb->last_error ?: 'Query failed')
            );
        }

        if (!$rows) {
            return [];
        }

        $hydrated = array_map([$this, 'hydrateBookmarkRow'], $rows);
        usort($hydrated, function (array $a, array $b): int {
            $tsA = (int) ($a['timestamp_seconds'] ?? 0);
            $tsB = (int) ($b['timestamp_seconds'] ?? 0);
            if ($tsA !== $tsB) {
                return $tsA <=> $tsB;
            }
            return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
        });

        return $hydrated;
    }

    /**
     * Get a single bookmark owned by a student.
     *
     * @param int $studentId
     * @param int $bookmarkId
     * @return array|null
     */
    public function getBookmark(int $studentId, int $bookmarkId): ?array {
        if ($studentId <= 0 || $bookmarkId <= 0) {
            return null;
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableName} WHERE id = %d AND student_id = %d LIMIT 1",
            $bookmarkId,
            $studentId
        ), ARRAY_A);

        return $row ? $this->hydrateBookmarkRow($row) : null;
    }

    /**
     * Update a student-owned bookmark's personal label (title) or note.
     * Edits only the student's bookmark record; never modifies lesson titles or academic evidence.
     *
     * @param int         $studentId
     * @param int         $bookmarkId
     * @param string      $title
     * @param string|null $note
     * @return array|null
     */
    public function updateBookmark(
        int $studentId,
        int $bookmarkId,
        string $title,
        ?string $note = null
    ): ?array {
        if ($studentId <= 0 || $bookmarkId <= 0) {
            return null;
        }

        $rawExisting = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableName} WHERE id = %d AND student_id = %d LIMIT 1",
            $bookmarkId,
            $studentId
        ), ARRAY_A);
        if (!$rawExisting) {
            return null;
        }

        $cleanTitle = trim(sanitize_text_field($title));
        if ($cleanTitle === '') {
            throw new InvalidArgumentException('Bookmark label cannot be empty.');
        }

        $this->assertCanonicalWriteSchemaReady();

        $fields = [
            'title'      => $cleanTitle,
            'updated_at' => current_time('mysql'),
        ];
        $formats = ['%s', '%s'];

        if ($note !== null) {
            $unpacked = self::unpackReferenceNote(
                isset($rawExisting['note']) && is_string($rawExisting['note']) ? $rawExisting['note'] : null,
                (int) ($rawExisting['timestamp_seconds'] ?? 0)
            );
            if (!empty($unpacked['is_packed'])) {
                $fields['note'] = self::packReferenceNote(
                    (string) $unpacked['reference_type'],
                    (string) $unpacked['source_id'],
                    (int) $unpacked['captured_timestamp_seconds'],
                    $note,
                    (array) $unpacked['source_context']
                );
            } else {
                $fields['note'] = sanitize_textarea_field($note);
            }
            $formats[] = '%s';
        }

        $updated = $this->wpdb->update(
            $this->tableName,
            $fields,
            [
                'id'         => $bookmarkId,
                'student_id' => $studentId,
            ],
            $formats,
            ['%d', '%d']
        );

        if ($updated === false && !empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Failed to update bookmark label.');
        }

        return $this->getBookmark($studentId, $bookmarkId);
    }

    /**
     * Get recent bookmarks for a student across published lessons.
     *
     * @param int $studentId
     * @param int $limit
     * @return array
     */
    public function getBookmarksForStudent(int $studentId, int $limit = 20): array {
        if ($studentId <= 0) {
            return [];
        }

        $lessonsTable = $this->wpdb->prefix . 'cnm_course_lessons';
        $coursesTable = $this->wpdb->prefix . 'cnm_courses';

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT b.*, l.title AS lesson_title, c.title AS course_title, c.product_code
             FROM {$this->tableName} b
             JOIN {$lessonsTable} l ON b.lesson_id = l.id
             JOIN {$coursesTable} c ON l.course_id = c.id
             WHERE b.student_id = %d AND l.status = 'published' AND c.status = 'published'
             ORDER BY b.updated_at DESC, b.id DESC
             LIMIT %d",
            $studentId,
            max(1, min(100, $limit))
        ), ARRAY_A);

        if (!$rows) {
            return [];
        }

        return array_map([$this, 'hydrateBookmarkRow'], $rows);
    }

    /**
     * Get all bookmarks owned by a student across courses (including lessons or courses that were later unpublished),
     * so My Revisit List can keep saved references visible when their source becomes unavailable while the student
     * remains entitled to the course context.
     *
     * @param int $studentId
     * @return array
     * @throws \RuntimeException
     */
    public function getAllBookmarksForRevisitList(int $studentId): array {
        if ($studentId <= 0) {
            return [];
        }

        $lessonsTable  = $this->wpdb->prefix . 'cnm_course_lessons';
        $coursesTable  = $this->wpdb->prefix . 'cnm_courses';
        $sectionsTable = $this->wpdb->prefix . 'cnm_course_sections';

        $this->wpdb->last_error = '';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT b.*,
                    l.title AS lesson_title,
                    l.status AS lesson_status,
                    l.section_id AS lesson_section_id,
                    l.course_id AS lesson_course_id,
                    l.duration_seconds AS lesson_duration_seconds,
                    l.media_reference AS lesson_media_reference,
                    s.title AS section_title,
                    c.id AS joined_course_id,
                    c.title AS course_title,
                    c.status AS course_status,
                    c.product_code
             FROM {$this->tableName} b
             LEFT JOIN {$lessonsTable} l ON b.lesson_id = l.id
             LEFT JOIN {$sectionsTable} s ON l.section_id = s.id
             LEFT JOIN {$coursesTable} c ON COALESCE(l.course_id, b.course_id) = c.id
             WHERE b.student_id = %d
             ORDER BY b.updated_at DESC, b.id DESC",
            $studentId
        ), ARRAY_A);

        if ($rows === null || !empty($this->wpdb->last_error)) {
            throw new \RuntimeException(
                'Database error retrieving revisit bookmarks: ' . ($this->wpdb->last_error ?: 'Query failed')
            );
        }

        if (empty($rows)) {
            return [];
        }

        return array_map([$this, 'hydrateBookmarkRow'], $rows);
    }

    /**
     * Get canonical bookmarks for a specific set of displayed Concept Library resources
     * owned by a student, keyed by "{$lessonId}:{$resourceKey}" without any student-wide row cap.
     *
     * Throws RuntimeException if the database query fails so callers can treat lookup failure
     * honestly as 'unknown' rather than 'unsaved'.
     *
     * @param int   $studentId
     * @param array $resources List of resource arrays containing 'lesson_id' and 'resource_key' (or 'reference_type' + 'source_id')
     * @return array<string, array> Map of "{$lessonId}:{$resourceKey}" => hydrated bookmark row
     * @throws \RuntimeException
     */
    public function getBookmarksForResources(int $studentId, array $resources): array {
        if ($studentId <= 0 || empty($resources)) {
            return [];
        }

        $lessonIdsMap = [];
        $targetLookups = [];
        foreach ($resources as $res) {
            if (!is_array($res)) {
                continue;
            }
            $lessonId = (int) ($res['lesson_id'] ?? 0);
            if ($lessonId <= 0) {
                continue;
            }
            $resKey = isset($res['resource_key']) && is_string($res['resource_key']) && trim($res['resource_key']) !== ''
                ? strtolower(trim($res['resource_key']))
                : '';
            if ($resKey === '') {
                $refType = isset($res['reference_type']) ? (string) $res['reference_type'] : '';
                $srcId = isset($res['source_id']) ? (string) $res['source_id'] : '';
                if ($refType !== '' && $srcId !== '') {
                    $resKey = self::buildCanonicalResourceKey($refType, $srcId, 0);
                }
            }
            if ($resKey !== '') {
                $lessonIdsMap[$lessonId] = $lessonId;
                $targetLookups[$lessonId . ':' . $resKey] = true;
            }
        }

        if (empty($lessonIdsMap) || empty($targetLookups)) {
            return [];
        }

        $lessonIds = array_values($lessonIdsMap);
        $placeholders = implode(',', array_fill(0, count($lessonIds), '%d'));
        $queryArgs = array_merge([$studentId], $lessonIds);

        $this->wpdb->last_error = '';
        $sql = $this->wpdb->prepare(
            "SELECT * FROM {$this->tableName}
             WHERE student_id = %d
               AND lesson_id IN ({$placeholders})
             ORDER BY id DESC",
            ...$queryArgs
        );
        $rows = $this->wpdb->get_results($sql, ARRAY_A);

        if ($rows === null || !empty($this->wpdb->last_error)) {
            throw new \RuntimeException(
                'Database error looking up resource bookmarks: ' . ($this->wpdb->last_error ?: 'Query failed')
            );
        }

        if (empty($rows)) {
            return [];
        }

        $matchedByLookup = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $hydrated = $this->hydrateBookmarkRow($row);
            $bLessonId = (int) ($hydrated['lesson_id'] ?? 0);
            $bResKey = strtolower(trim((string) ($hydrated['resource_key'] ?? '')));
            if ($bLessonId <= 0 || $bResKey === '') {
                continue;
            }
            $lookup = $bLessonId . ':' . $bResKey;
            if (isset($targetLookups[$lookup]) && !isset($matchedByLookup[$lookup])) {
                $matchedByLookup[$lookup] = $hydrated;
            }
        }

        return $matchedByLookup;
    }

    /**
     * Delete a student-owned bookmark.
     *
     * @param int $studentId
     * @param int $bookmarkId
     * @return bool
     */
    public function deleteBookmark(int $studentId, int $bookmarkId): bool {
        if ($studentId <= 0 || $bookmarkId <= 0) {
            return false;
        }

        $this->assertCanonicalWriteSchemaReady();

        $deleted = $this->wpdb->delete(
            $this->tableName,
            [
                'id'         => $bookmarkId,
                'student_id' => $studentId,
            ],
            ['%d', '%d']
        );

        if ($deleted === false && !empty($this->wpdb->last_error)) {
            error_log("CNM LessonBookmarkRepository Error: Failed to delete bookmark {$bookmarkId} for student {$studentId}: " . $this->wpdb->last_error);
        }

        return $deleted !== false && $deleted > 0;
    }
}
