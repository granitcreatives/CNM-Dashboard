<?php
namespace CNM\Dashboard\Database;

use CNM\Dashboard\Journey\JourneyEventNormalizer;

/**
 * Repository class handling database transactions for the Journey Timeline (Learning Ledger).
 *
 * Responsibilities: persistence only.
 * - All queries use prepared statements exclusively.
 * - Visibility is stored as an integer bitmask (see JourneyEventNormalizer).
 * - Soft-delete aware — is_deleted = 1 rows are excluded from all read queries.
 */
class LearningLedgerRepository extends BaseRepository {
    protected string $tableName = 'cnm_learning_ledger';

    /**
     * Get primary key column name.
     *
     * @return string
     */
    protected function getPrimaryKey(): string {
        return 'event_id';
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Write Operations
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Persist a normalized Journey event.
     * Alias for saveEvent() — named per Milestone 2 spec requirement.
     *
     * @param array $data Normalized event array from JourneyEventNormalizer.
     * @return int|bool The event ID on success, false on failure.
     */
    public function recordEvent(array $data): int|bool {
        return $this->saveEvent($data);
    }

    /**
     * Save a Journey Event to the database.
     *
     * @param array $data Event attributes to persist.
     * @return int|bool The event ID on success, false on failure.
     */
    public function saveEvent(array $data): int|bool {
        // Durably idempotent by event identity (correlation_id)
        if (!empty($data['student_id']) && !empty($data['correlation_id'])) {
            $existing = $this->db->get_var($this->db->prepare(
                "SELECT event_id FROM {$this->getTableName()} WHERE student_id = %d AND correlation_id = %s LIMIT 1",
                (int) $data['student_id'],
                (string) $data['correlation_id']
            ));
            if ($existing) {
                return (int) $existing;
            }
        }

        if (!isset($data['occurred_at'])) {
            $data['occurred_at'] = current_time('mysql');
        }

        // Decode and sanitize payload_json; fail closed to '{}' on missing or malformed JSON
        $rawPayload = [];
        $malformedPayload = false;
        if (isset($data['payload_json'])) {
            if (is_array($data['payload_json'])) {
                $rawPayload = $data['payload_json'];
            } elseif (is_string($data['payload_json'])) {
                $trimmed = trim($data['payload_json']);
                if ($trimmed !== '') {
                    $decoded = json_decode($trimmed, true);
                    if (is_array($decoded) && json_last_error() === JSON_ERROR_NONE) {
                        $rawPayload = $decoded;
                    } else {
                        $malformedPayload = true;
                    }
                }
            } else {
                $malformedPayload = true;
            }
        }

        $rawEventType  = (string) ($data['event_type'] ?? 'UNKNOWN');
        $canonicalType = JourneyEventNormalizer::resolveCanonicalEventType($rawEventType, $rawPayload);
        $data['event_type'] = $canonicalType;

        $normalizer = new JourneyEventNormalizer();
        $sanitizedPayload = $normalizer->sanitizePayload($rawPayload);
        $data['payload_json'] = empty($sanitizedPayload)
            ? '{}'
            : (function_exists('wp_json_encode') ? wp_json_encode($sanitizedPayload) : json_encode($sanitizedPayload));

        // Ensure visibility is stored as integer bitmask and clamped by canonical event/tool visibility
        $canonicalVis = $malformedPayload
            ? JourneyEventNormalizer::VIS_STUDENT_AI_ONLY
            : JourneyEventNormalizer::getVisibilityForEventType($canonicalType, $rawPayload);

        if (!isset($data['visibility']) || !is_numeric($data['visibility']) || (int) $data['visibility'] <= 0) {
            $data['visibility'] = $canonicalVis;
        } else {
            $clampedVis = ((int) $data['visibility']) & $canonicalVis;
            $data['visibility'] = $clampedVis > 0 ? $clampedVis : JourneyEventNormalizer::VIS_STUDENT_AI_ONLY;
        }

        if ((int) $data['visibility'] === JourneyEventNormalizer::VIS_STUDENT_AI_ONLY) {
            $data['title']    = null;
            $data['subtitle'] = null;
        }

        return $this->insert($data);
    }

    /**
     * Soft-delete a Journey Event by ID.
     *
     * @param int $eventId
     * @return bool
     */
    public function softDeleteEvent(int $eventId): bool {
        return $this->update($eventId, ['is_deleted' => 1]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Read Operations
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Resolve and validate an audience visibility bitmask for read queries.
     * Returns 0 if the mask is invalid or non-positive.
     *
     * @param int      $studentId
     * @param int|null $visibilityMask
     * @return int
     */
    protected function resolveValidReadMask(int $studentId, ?int $visibilityMask = null): int {
        $mask = $visibilityMask !== null
            ? $visibilityMask
            : JourneyEventNormalizer::resolveCallerVisibilityMask($studentId);
        if ($mask <= 0 || ($mask & ~JourneyEventNormalizer::VIS_ALL) !== 0) {
            return 0;
        }
        return $mask;
    }

    /**
     * Retrieve a filtered, paginated Journey Timeline for a student.
     * Alias for getTimelineForStudent() — named per Milestone 2 spec requirement.
     *
     * @param int   $studentId
     * @param array $filters   Optional: category, importance, visibility_mask.
     * @param int   $limit
     * @param int   $offset
     * @return array
     */
    public function fetchJourney(int $studentId, array $filters = [], int $limit = 20, int $offset = 0): array {
        return $this->getTimelineForStudent($studentId, $filters, $limit, $offset);
    }

    /**
     * Retrieve N most recent events for a student scoped by audience visibility bitmask.
     *
     * @param int      $studentId
     * @param int      $limit
     * @param int|null $visibilityMask
     * @return array
     */
    public function fetchRecentEvents(int $studentId, int $limit = 10, ?int $visibilityMask = null): array {
        if ($studentId <= 0) {
            return [];
        }
        $mask = $this->resolveValidReadMask($studentId, $visibilityMask);
        if ($mask <= 0) {
            return [];
        }

        $table = $this->getTableName();
        $privateGuard = (($mask & JourneyEventNormalizer::VIS_STUDENT) === 0)
            ? " AND event_type NOT IN ('BRAIN_DUMP_WRITTEN','REWIRE_SESSION_LOGGED','STATE_SAVED','IDENTITY_AUDIT_SAVED','FEAR_DECONSTRUCTOR_LOGGED','PANIC_DETECTOR_LOGGED','RESET_ENGINE_LOGGED','BUG_TRACKER_LOGGED','OPERATOR_PROFILE_SAVED')"
            : '';

        $query = $this->db->prepare(
            "SELECT * FROM {$table}
             WHERE student_id = %d AND is_deleted = 0 AND (visibility & %d) = %d{$privateGuard}
             ORDER BY occurred_at DESC, event_id DESC
             LIMIT %d",
            $studentId,
            $mask,
            $mask,
            $limit
        );
        return $this->db->get_results($query, ARRAY_A) ?: [];
    }

    /**
     * Fetch all events belonging to a single correlation group scoped by student and visibility bitmask.
     * Alias for getEventsByCorrelationId() — named per Milestone 2 spec.
     *
     * @param string   $correlationId  UUIDv4 correlation identifier.
     * @param int|null $studentId      Authorized student ID filter (mandatory positive int).
     * @param int|null $visibilityMask Audience visibility bitmask.
     * @return array
     */
    public function fetchCorrelation(string $correlationId, ?int $studentId = null, ?int $visibilityMask = null): array {
        return $this->getEventsByCorrelationId($correlationId, $studentId, $visibilityMask);
    }

    /**
     * Fetch a lightweight summary of a student's Journey activity scoped by audience visibility.
     * Returns counts per category and per event type (no payload data, no private reflection counts leaked).
     *
     * @param int      $studentId
     * @param int|null $visibilityMask
     * @return array
     */
    public function fetchSummary(int $studentId, ?int $visibilityMask = null): array {
        if ($studentId <= 0) {
            return ['total_events' => 0, 'by_category' => [], 'by_type' => []];
        }
        $mask = $this->resolveValidReadMask($studentId, $visibilityMask);
        if ($mask <= 0) {
            return ['total_events' => 0, 'by_category' => [], 'by_type' => []];
        }

        $table = $this->getTableName();
        $privateGuard = (($mask & JourneyEventNormalizer::VIS_STUDENT) === 0)
            ? " AND event_type NOT IN ('BRAIN_DUMP_WRITTEN','REWIRE_SESSION_LOGGED','STATE_SAVED','IDENTITY_AUDIT_SAVED','FEAR_DECONSTRUCTOR_LOGGED','PANIC_DETECTOR_LOGGED','RESET_ENGINE_LOGGED','BUG_TRACKER_LOGGED','OPERATOR_PROFILE_SAVED')"
            : '';

        $byCategoryQuery = $this->db->prepare(
            "SELECT category, COUNT(*) AS event_count, MAX(occurred_at) AS last_event
             FROM {$table}
             WHERE student_id = %d AND is_deleted = 0 AND (visibility & %d) = %d{$privateGuard}
             GROUP BY category
             ORDER BY last_event DESC",
            $studentId,
            $mask,
            $mask
        );

        $byTypeQuery = $this->db->prepare(
            "SELECT event_type, COUNT(*) AS event_count
             FROM {$table}
             WHERE student_id = %d AND is_deleted = 0 AND (visibility & %d) = %d{$privateGuard}
             GROUP BY event_type
             ORDER BY event_count DESC",
            $studentId,
            $mask,
            $mask
        );

        $totalQuery = $this->db->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND is_deleted = 0 AND (visibility & %d) = %d{$privateGuard}",
            $studentId,
            $mask,
            $mask
        );

        return [
            'total_events' => (int) $this->db->get_var($totalQuery),
            'by_category'  => $this->db->get_results($byCategoryQuery, ARRAY_A) ?: [],
            'by_type'      => $this->db->get_results($byTypeQuery, ARRAY_A) ?: [],
        ];
    }

    /**
     * Retrieve a filtered, paginated timeline for a target student.
     * Visibility filtering uses integer bitmask AND operator (always enforced; fails closed on invalid mask).
     *
     * @param int   $studentId Target user profile ID.
     * @param array $filters   Query parameters: category, importance, visibility_mask.
     * @param int   $limit     Max page size.
     * @param int   $offset    Offset index.
     * @return array List of matching event rows (ARRAY_A).
     */
    public function getTimelineForStudent(int $studentId, array $filters = [], int $limit = 20, int $offset = 0): array {
        if ($studentId <= 0) {
            return [];
        }

        $rawMask = array_key_exists('visibility_mask', $filters) && $filters['visibility_mask'] !== null
            ? (int) $filters['visibility_mask']
            : null;
        $mask = $this->resolveValidReadMask($studentId, $rawMask);
        if ($mask <= 0) {
            return [];
        }

        $table  = $this->getTableName();
        $where  = ['student_id = %d', 'is_deleted = 0'];
        $values = [$studentId];

        // Filter by Journey Category
        if (!empty($filters['category']) && $filters['category'] !== 'all') {
            $where[]  = 'category = %s';
            $values[] = sanitize_text_field($filters['category']);
        }

        // Filter by Importance (show this level and above)
        if (!empty($filters['importance'])) {
            $importance       = sanitize_text_field($filters['importance']);
            $importanceLevels = ['low', 'medium', 'high', 'critical'];
            $targetIndex      = array_search($importance, $importanceLevels, true);

            if ($targetIndex !== false) {
                $allowedLevels = array_slice($importanceLevels, $targetIndex);
                $placeholders  = implode(', ', array_fill(0, count($allowedLevels), '%s'));
                $where[]       = "importance IN ({$placeholders})";
                $values        = array_merge($values, $allowedLevels);
            }
        }

        // Always enforce Audience Visibility using integer bitmask
        $where[] = '(visibility & %d) = %d';
        $values  = array_merge($values, [$mask, $mask]);

        if (($mask & JourneyEventNormalizer::VIS_STUDENT) === 0) {
            $where[] = "event_type NOT IN ('BRAIN_DUMP_WRITTEN','REWIRE_SESSION_LOGGED','STATE_SAVED','IDENTITY_AUDIT_SAVED','FEAR_DECONSTRUCTOR_LOGGED','PANIC_DETECTOR_LOGGED','RESET_ENGINE_LOGGED','BUG_TRACKER_LOGGED','OPERATOR_PROFILE_SAVED')";
        }

        $whereClause = implode(' AND ', $where);

        $query = $this->db->prepare(
            "SELECT * FROM {$table}
             WHERE {$whereClause}
             ORDER BY occurred_at DESC, event_id DESC
             LIMIT %d OFFSET %d",
            ...array_merge($values, [$limit, $offset])
        );

        return $this->db->get_results($query, ARRAY_A) ?: [];
    }

    /**
     * Get all related events grouped under a single correlation ID scoped by student and visibility bitmask.
     * Fails closed (`return []`) if `$studentId` is null or non-positive so cross-student correlation
     * rows can never be returned.
     *
     * @param string   $correlationId  UUID tag.
     * @param int|null $studentId      Authorized student ID filter (mandatory positive integer).
     * @param int|null $visibilityMask Audience visibility bitmask.
     * @return array
     */
    public function getEventsByCorrelationId(string $correlationId, ?int $studentId = null, ?int $visibilityMask = null): array {
        $cleanCid = sanitize_text_field($correlationId);
        if ($cleanCid === '' || $studentId === null || $studentId <= 0) {
            return [];
        }
        $mask = $this->resolveValidReadMask($studentId, $visibilityMask);
        if ($mask <= 0) {
            return [];
        }

        $table = $this->getTableName();
        $privateGuard = (($mask & JourneyEventNormalizer::VIS_STUDENT) === 0)
            ? " AND event_type NOT IN ('BRAIN_DUMP_WRITTEN','REWIRE_SESSION_LOGGED','STATE_SAVED','IDENTITY_AUDIT_SAVED','FEAR_DECONSTRUCTOR_LOGGED','PANIC_DETECTOR_LOGGED','RESET_ENGINE_LOGGED','BUG_TRACKER_LOGGED','OPERATOR_PROFILE_SAVED')"
            : '';

        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE correlation_id = %s AND student_id = %d AND is_deleted = 0 AND (visibility & %d) = %d{$privateGuard} ORDER BY occurred_at ASC",
            $cleanCid,
            $studentId,
            $mask,
            $mask
        );
        return $this->db->get_results($query, ARRAY_A) ?: [];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Historical Privacy Remediation (Non-Destructive & Idempotent)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Count all sensitive keys present anywhere inside a decoded JSON payload tree.
     *
     * @param array $payload
     * @return int
     */
    protected function countSensitiveKeysRecursive(array $payload): int {
        $count = 0;
        if (array_is_list($payload)) {
            foreach ($payload as $item) {
                if (is_array($item)) {
                    $count += $this->countSensitiveKeysRecursive($item);
                }
            }
            return $count;
        }
        foreach ($payload as $k => $v) {
            if (JourneyEventNormalizer::isSensitivePayloadKey((string) $k)) {
                $count++;
            } elseif (is_array($v)) {
                $count += $this->countSensitiveKeysRecursive($v);
            }
        }
        return $count;
    }

    /**
     * Remediate historical private-event records and sensitive JSON keys in `cnm_learning_ledger`.
     *
     * Invariants enforced:
     * 1. Legacy private events or private tool events (`PRIVATE_EVENT_TYPES` and `PRIVATE_TOOL_TYPES`)
     *    stored with `visibility = 31` (or any non-17 value) are clamped to `VIS_STUDENT_AI_ONLY` (17).
     * 2. Existing private records already at `visibility = 17` have any unredacted `title`, `subtitle`,
     *    or sensitive JSON keys scrubbed without altering legitimate metadata.
     * 3. All 55 sensitive keys in `JourneyEventNormalizer::SENSITIVE_PAYLOAD_KEYS` (including camelCase
     *    and hyphenated variants) are recursively stripped from top-level objects, nested objects, and
     *    arrays of objects across all rows.
     * 4. Missing (`NULL` / `""`) or malformed JSON payloads are safely repaired to `'{}'`; if a row had
     *    non-empty malformed JSON or is a private/unknown event type, its visibility is clamped to `17`
     *    and `title`/`subtitle` are cleared to `NULL`.
     * 5. Never deletes student records (`is_deleted` is never set to 1) and never restores `visibility = 31`
     *    on any row that is already `visibility = 17`.
     * 6. Completely idempotent when executed repeatedly or alongside concurrent new writes.
     *
     * @return array<string, int> Remediation telemetry summary.
     */
    public function remediateHistoricalPrivatePayloads(): array {
        $table = $this->getTableName();
        $rows  = $this->db->get_results(
            "SELECT event_id, student_id, event_type, category, title, subtitle, visibility, payload_json FROM {$table} ORDER BY event_id ASC",
            ARRAY_A
        ) ?: [];

        $normalizer = new JourneyEventNormalizer();
        $telemetry = [
            'rows_scanned'                     => 0,
            'rows_updated'                     => 0,
            'legacy_vis31_clamped_to_17'       => 0,
            'existing_vis17_scrubbed'          => 0,
            'malformed_or_missing_json_repaired' => 0,
            'sensitive_keys_removed_count'     => 0,
        ];

        foreach ($rows as $row) {
            $telemetry['rows_scanned']++;
            $eventId      = (int) ($row['event_id'] ?? 0);
            $rawEventType = (string) ($row['event_type'] ?? 'UNKNOWN');
            $rawCategory  = (string) ($row['category'] ?? 'growth');
            $rawTitle     = $row['title'] ?? null;
            $rawSubtitle  = $row['subtitle'] ?? null;
            $currentVis   = isset($row['visibility']) && is_numeric($row['visibility'])
                ? (int) $row['visibility']
                : JourneyEventNormalizer::VIS_STUDENT_AI_ONLY;
            $rawPayloadJson = $row['payload_json'] ?? null;

            $decodedPayload       = [];
            $wasMissingOrMalformed = false;
            $wasMalformedNonEmpty  = false;

            if ($rawPayloadJson === null || !is_string($rawPayloadJson) || trim($rawPayloadJson) === '') {
                $wasMissingOrMalformed = true;
            } else {
                $trimmed = trim($rawPayloadJson);
                $decoded = json_decode($trimmed, true);
                if (!is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
                    $wasMissingOrMalformed = true;
                    $wasMalformedNonEmpty  = true;
                } else {
                    $decodedPayload = $decoded;
                }
            }

            $canonicalType = JourneyEventNormalizer::resolveCanonicalEventType($rawEventType, $decodedPayload);
            $canonicalVis  = $wasMalformedNonEmpty
                ? JourneyEventNormalizer::VIS_STUDENT_AI_ONLY
                : JourneyEventNormalizer::getVisibilityForEventType($canonicalType, $decodedPayload);

            // Never increase visibility; if already 17 or canonical is 17, clamp to 17
            if ($currentVis === JourneyEventNormalizer::VIS_STUDENT_AI_ONLY || $canonicalVis === JourneyEventNormalizer::VIS_STUDENT_AI_ONLY) {
                $targetVis = JourneyEventNormalizer::VIS_STUDENT_AI_ONLY;
            } elseif ($currentVis <= 0) {
                $targetVis = JourneyEventNormalizer::VIS_STUDENT_AI_ONLY;
            } else {
                $clamped = $currentVis & $canonicalVis;
                $targetVis = $clamped > 0 ? $clamped : JourneyEventNormalizer::VIS_STUDENT_AI_ONLY;
            }

            $isPrivateRow = ($targetVis === JourneyEventNormalizer::VIS_STUDENT_AI_ONLY)
                || in_array($canonicalType, JourneyEventNormalizer::PRIVATE_EVENT_TYPES, true);

            $sensitiveRemoved = $this->countSensitiveKeysRecursive($decodedPayload);
            $sanitizedPayload = $normalizer->sanitizePayload($decodedPayload);
            $targetJson = empty($sanitizedPayload)
                ? '{}'
                : (function_exists('wp_json_encode') ? wp_json_encode($sanitizedPayload) : json_encode($sanitizedPayload));

            $targetTitle    = $isPrivateRow ? null : $rawTitle;
            $targetSubtitle = $isPrivateRow ? null : $rawSubtitle;
            $targetCategory = $rawCategory;
            if (in_array($canonicalType, ['BRAIN_DUMP_WRITTEN', 'REWIRE_SESSION_LOGGED', 'IDENTITY_AUDIT_SAVED', 'FEAR_DECONSTRUCTOR_LOGGED', 'PANIC_DETECTOR_LOGGED', 'RESET_ENGINE_LOGGED', 'BUG_TRACKER_LOGGED', 'OPERATOR_PROFILE_SAVED'], true)) {
                $targetCategory = 'reflection';
            }

            // Determine whether any column requires an UPDATE
            $jsonChanged = false;
            if ($wasMissingOrMalformed) {
                $jsonChanged = true;
            } elseif ($sensitiveRemoved > 0) {
                $jsonChanged = true;
            } else {
                $currentDecoded = json_decode((string) $rawPayloadJson, true);
                $targetDecoded  = json_decode((string) $targetJson, true);
                if ($currentDecoded !== $targetDecoded) {
                    $jsonChanged = true;
                }
            }

            $needsUpdate = ($canonicalType !== $rawEventType)
                || ($targetCategory !== $rawCategory)
                || ($targetTitle !== $rawTitle)
                || ($targetSubtitle !== $rawSubtitle)
                || ($targetVis !== $currentVis)
                || $jsonChanged;

            if ($needsUpdate && $eventId > 0) {
                $this->db->query($this->db->prepare(
                    "UPDATE {$table}
                     SET event_type = %s,
                         category = %s,
                         title = " . ($targetTitle === null ? 'NULL' : '%s') . ",
                         subtitle = " . ($targetSubtitle === null ? 'NULL' : '%s') . ",
                         visibility = %d,
                         payload_json = %s
                     WHERE event_id = %d",
                    ...array_values(array_filter([
                        $canonicalType,
                        $targetCategory,
                        $targetTitle,
                        $targetSubtitle,
                        $targetVis,
                        $targetJson,
                        $eventId,
                    ], static fn($v) => $v !== null))
                ));

                $telemetry['rows_updated']++;
                $telemetry['sensitive_keys_removed_count'] += $sensitiveRemoved;
                if ($wasMissingOrMalformed) {
                    $telemetry['malformed_or_missing_json_repaired']++;
                }
                if ($currentVis !== JourneyEventNormalizer::VIS_STUDENT_AI_ONLY && $targetVis === JourneyEventNormalizer::VIS_STUDENT_AI_ONLY) {
                    $telemetry['legacy_vis31_clamped_to_17']++;
                } elseif ($currentVis === JourneyEventNormalizer::VIS_STUDENT_AI_ONLY) {
                    $telemetry['existing_vis17_scrubbed']++;
                }
            }
        }

        return $telemetry;
    }
}
