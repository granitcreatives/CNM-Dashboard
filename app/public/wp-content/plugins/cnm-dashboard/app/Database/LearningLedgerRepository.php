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

        // Ensure visibility is stored as integer bitmask
        if (!isset($data['visibility'])) {
            $data['visibility'] = JourneyEventNormalizer::VIS_ALL;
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
     * Retrieve N most recent events for a student regardless of filters.
     *
     * @param int $studentId
     * @param int $limit
     * @return array
     */
    public function fetchRecentEvents(int $studentId, int $limit = 10): array {
        $table = $this->getTableName();
        $query = $this->db->prepare(
            "SELECT * FROM {$table}
             WHERE student_id = %d AND is_deleted = 0
             ORDER BY occurred_at DESC, event_id DESC
             LIMIT %d",
            $studentId,
            $limit
        );
        return $this->db->get_results($query, ARRAY_A) ?: [];
    }

    /**
     * Fetch all events belonging to a single correlation group.
     * Alias for getEventsByCorrelationId() — named per Milestone 2 spec.
     *
     * @param string $correlationId UUIDv4 correlation identifier.
     * @return array
     */
    public function fetchCorrelation(string $correlationId): array {
        return $this->getEventsByCorrelationId($correlationId);
    }

    /**
     * Fetch a lightweight summary of a student's Journey activity.
     * Returns counts per category and per event type (no payload data).
     *
     * @param int $studentId
     * @return array
     */
    public function fetchSummary(int $studentId): array {
        $table = $this->getTableName();

        $byCategoryQuery = $this->db->prepare(
            "SELECT category, COUNT(*) AS event_count, MAX(occurred_at) AS last_event
             FROM {$table}
             WHERE student_id = %d AND is_deleted = 0
             GROUP BY category
             ORDER BY last_event DESC",
            $studentId
        );

        $byTypeQuery = $this->db->prepare(
            "SELECT event_type, COUNT(*) AS event_count
             FROM {$table}
             WHERE student_id = %d AND is_deleted = 0
             GROUP BY event_type
             ORDER BY event_count DESC",
            $studentId
        );

        $totalQuery = $this->db->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND is_deleted = 0",
            $studentId
        );

        return [
            'total_events' => (int) $this->db->get_var($totalQuery),
            'by_category'  => $this->db->get_results($byCategoryQuery, ARRAY_A) ?: [],
            'by_type'      => $this->db->get_results($byTypeQuery, ARRAY_A) ?: [],
        ];
    }

    /**
     * Retrieve a filtered, paginated timeline for a target student.
     * Visibility filtering uses integer bitmask AND operator.
     *
     * @param int   $studentId Target user profile ID.
     * @param array $filters   Query parameters: category, importance, visibility_mask.
     * @param int   $limit     Max page size.
     * @param int   $offset    Offset index.
     * @return array List of matching event rows (ARRAY_A).
     */
    public function getTimelineForStudent(int $studentId, array $filters = [], int $limit = 20, int $offset = 0): array {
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
            $importance      = sanitize_text_field($filters['importance']);
            $importanceLevels = ['low', 'medium', 'high', 'critical'];
            $targetIndex      = array_search($importance, $importanceLevels, true);

            if ($targetIndex !== false) {
                $allowedLevels  = array_slice($importanceLevels, $targetIndex);
                $placeholders   = implode(', ', array_fill(0, count($allowedLevels), '%s'));
                $where[]        = "importance IN ({$placeholders})";
                $values         = array_merge($values, $allowedLevels);
            }
        }

        // Filter by Audience Visibility using integer bitmask (no FIND_IN_SET)
        if (!empty($filters['visibility_mask']) && is_int($filters['visibility_mask'])) {
            $mask    = (int) $filters['visibility_mask'];
            $where[] = '(visibility & %d) = %d';
            $values  = array_merge($values, [$mask, $mask]);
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
     * Get all related events grouped under a single correlation ID.
     *
     * @param string $correlationId UUID tag.
     * @return array
     */
    public function getEventsByCorrelationId(string $correlationId): array {
        $table = $this->getTableName();
        $query = $this->db->prepare(
            'SELECT * FROM ' . $table . ' WHERE correlation_id = %s AND is_deleted = 0 ORDER BY occurred_at ASC',
            sanitize_text_field($correlationId)
        );
        return $this->db->get_results($query, ARRAY_A) ?: [];
    }
}
