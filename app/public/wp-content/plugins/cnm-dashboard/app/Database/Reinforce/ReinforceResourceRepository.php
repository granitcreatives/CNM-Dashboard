<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Reinforce;

use CNM\Dashboard\Database\LessonBookmarkRepository;
use CNM\Dashboard\Database\DoubtRepository;
use InvalidArgumentException;
use RuntimeException;
use wpdb;

/**
 * REINFORCE Resource Repository (Slice 5)
 *
 * Dedicated repository for REINFORCE cheat sheets, concept diagrams,
 * formula sheets, problem-solving strategies, and contextual doubt / bookmark bindings.
 *
 * Enforces fail-closed schema check (zero constructor DDL).
 */
class ReinforceResourceRepository {
    protected wpdb $wpdb;
    protected string $tableName;
    protected ?LessonBookmarkRepository $bookmarkRepo = null;
    protected ?DoubtRepository $doubtRepo = null;

    public function __construct(
        ?wpdb $wpdb = null,
        ?LessonBookmarkRepository $bookmarkRepo = null,
        ?DoubtRepository $doubtRepo = null
    ) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->tableName = $this->wpdb->prefix . 'cnm_reinforce_resources';
        $this->bookmarkRepo = $bookmarkRepo;
        $this->doubtRepo = $doubtRepo;
    }

    /**
     * Fail-closed schema verification: ensures table wp_cnm_reinforce_resources exists.
     * Never performs DDL in constructor or runtime.
     *
     * @throws RuntimeException with 503 code if table is missing.
     */
    public function assertSchema(): void {
        $found = $this->wpdb->get_var(
            $this->wpdb->prepare("SHOW TABLES LIKE %s", $this->tableName)
        );
        if ($found !== $this->tableName) {
            throw new RuntimeException("Required table {$this->tableName} is missing.", 503);
        }
    }

    public function getBookmarkRepo(): LessonBookmarkRepository {
        if ($this->bookmarkRepo === null) {
            $this->bookmarkRepo = function_exists('cnm_app')
                ? cnm_app(LessonBookmarkRepository::class)
                : new LessonBookmarkRepository($this->wpdb);
        }
        return $this->bookmarkRepo;
    }

    public function getDoubtRepo(): DoubtRepository {
        if ($this->doubtRepo === null) {
            $this->doubtRepo = function_exists('cnm_app')
                ? cnm_app(DoubtRepository::class)
                : new DoubtRepository($this->wpdb);
        }
        return $this->doubtRepo;
    }

    /**
     * Create a resource record (useful for seeding and fixtures).
     *
     * @param array $data
     * @return array
     */
    public function createResource(array $data): array {
        $this->assertSchema();

        $uid = !empty($data['resource_uid']) ? sanitize_text_field((string) $data['resource_uid']) : ('res_' . bin2hex(random_bytes(8)));
        $courseId = (int) ($data['course_id'] ?? 0);
        $lessonId = (int) ($data['lesson_id'] ?? 0);
        $subTopicId = !empty($data['sub_topic_id']) ? (int) $data['sub_topic_id'] : null;
        $subjectKey = sanitize_key((string) ($data['subject_key'] ?? 'physics'));
        $chapterTitle = sanitize_text_field((string) ($data['chapter_title'] ?? 'General'));
        $resourceType = sanitize_key((string) ($data['resource_type'] ?? 'cheat_sheet'));
        $title = sanitize_text_field((string) ($data['title'] ?? 'Untitled Resource'));
        $summary = isset($data['summary']) ? sanitize_textarea_field((string) $data['summary']) : null;
        $contentJson = isset($data['content_json'])
            ? (is_string($data['content_json']) ? $data['content_json'] : wp_json_encode($data['content_json']))
            : null;
        $fileUrl = isset($data['file_url']) ? esc_url_raw((string) $data['file_url']) : null;
        $status = sanitize_key((string) ($data['status'] ?? 'published'));
        $sortOrder = (int) ($data['sort_order'] ?? 1);
        $isFixture = !empty($data['is_test_fixture']) ? 1 : 0;

        $insertData = [
            'resource_uid'    => $uid,
            'course_id'       => $courseId,
            'lesson_id'       => $lessonId,
            'sub_topic_id'    => $subTopicId,
            'subject_key'     => $subjectKey,
            'chapter_title'   => $chapterTitle,
            'resource_type'   => $resourceType,
            'title'           => $title,
            'summary'         => $summary,
            'content_json'    => $contentJson,
            'file_url'        => $fileUrl,
            'status'          => $status,
            'sort_order'      => $sortOrder,
            'is_test_fixture' => $isFixture,
            'created_at'      => current_time('mysql', true),
            'updated_at'      => current_time('mysql', true),
        ];

        $format = ['%s', '%d', '%d', $subTopicId !== null ? '%d' : null, '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s'];
        $format = array_filter($format, static fn($v) => $v !== null);

        $this->wpdb->insert($this->tableName, $insertData);

        return $this->getResourceByUid($uid) ?? array_merge($insertData, ['id' => $this->wpdb->insert_id]);
    }

    /**
     * Get a single resource by UID.
     *
     * @param string $uid
     * @return array|null
     */
    public function getResourceByUid(string $uid): ?array {
        $this->assertSchema();

        $sql = "SELECT * FROM {$this->tableName} WHERE resource_uid = %s LIMIT 1";
        $row = $this->wpdb->get_row($this->wpdb->prepare($sql, $uid), ARRAY_A);
        if (!$row) {
            return null;
        }

        return $this->formatResourceRow($row);
    }

    /**
     * Get resources matching filters.
     *
     * @param int $studentId
     * @param array $filters (subject, chapter, type, q, lesson_id)
     * @param bool $includeFixtures
     * @param bool $isParentView
     * @return array
     */
    public function getResources(
        int $studentId,
        array $filters = [],
        bool $includeFixtures = false,
        bool $isParentView = false
    ): array {
        $this->assertSchema();

        $where = ["status = 'published'"];
        $params = [];

        if (!$includeFixtures) {
            $where[] = "COALESCE(is_test_fixture, 0) = 0";
        }

        // Subject filter
        if (!empty($filters['subject']) && $filters['subject'] !== 'all') {
            $where[] = "subject_key = %s";
            $params[] = sanitize_key((string) $filters['subject']);
        }

        // Chapter filter
        if (!empty($filters['chapter']) && $filters['chapter'] !== 'all') {
            $where[] = "chapter_title = %s";
            $params[] = sanitize_text_field((string) $filters['chapter']);
        }

        // Resource type filter
        if (!empty($filters['type']) && $filters['type'] !== 'all') {
            $where[] = "resource_type = %s";
            $params[] = sanitize_key((string) $filters['type']);
        }

        // Lesson ID filter
        if (!empty($filters['lesson_id'])) {
            $where[] = "lesson_id = %d";
            $params[] = (int) $filters['lesson_id'];
        }

        // Search query filter
        if (!empty($filters['q'])) {
            $like = '%' . $this->wpdb->esc_like(trim((string) $filters['q'])) . '%';
            $where[] = "(title LIKE %s OR summary LIKE %s OR chapter_title LIKE %s)";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereClause = implode(' AND ', $where);
        $sql = "SELECT * FROM {$this->tableName} WHERE {$whereClause} ORDER BY sort_order ASC, id ASC";

        if (!empty($params)) {
            $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, ...$params), ARRAY_A);
        } else {
            $rows = $this->wpdb->get_results($sql, ARRAY_A);
        }

        if (!is_array($rows)) {
            return [];
        }

        // Collect student bookmark states if student ID is provided and not parent view
        $bookmarkedUids = [];
        if ($studentId > 0 && !$isParentView) {
            $bookmarkedUids = $this->getBookmarkedResourceUids($studentId);
        }

        $resources = [];
        foreach ($rows as $row) {
            $formatted = $this->formatResourceRow($row);
            $formatted['is_bookmarked'] = in_array($formatted['resource_uid'], $bookmarkedUids, true);
            $resources[] = $formatted;
        }

        return $resources;
    }

    /**
     * Get UIDs of resources bookmarked by the student.
     *
     * @param int $studentId
     * @return array<string>
     */
    public function getBookmarkedResourceUids(int $studentId): array {
        if ($studentId <= 0) {
            return [];
        }

        $p = $this->wpdb->prefix;
        $sql = "SELECT source_id FROM {$p}cnm_lesson_bookmarks 
                WHERE student_id = %d 
                  AND reference_type IN ('formula_resource', 'concept_visual', 'handbook_section')";
        $col = $this->wpdb->get_col($this->wpdb->prepare($sql, $studentId));
        return is_array($col) ? $col : [];
    }

    /**
     * Format a resource row from database to canonical structure.
     *
     * @param array $row
     * @return array
     */
    protected function formatResourceRow(array $row): array {
        $content = [];
        if (!empty($row['content_json'])) {
            $decoded = json_decode($row['content_json'], true);
            if (is_array($decoded)) {
                $content = $decoded;
            }
        }

        return [
            'id'              => (int) $row['id'],
            'resource_uid'    => (string) $row['resource_uid'],
            'course_id'       => (int) $row['course_id'],
            'lesson_id'       => (int) $row['lesson_id'],
            'sub_topic_id'    => !empty($row['sub_topic_id']) ? (int) $row['sub_topic_id'] : null,
            'subject_key'     => (string) $row['subject_key'],
            'subject_label'   => ucfirst((string) $row['subject_key']),
            'chapter_title'   => (string) $row['chapter_title'],
            'resource_type'   => (string) $row['resource_type'],
            'title'           => (string) $row['title'],
            'summary'         => (string) ($row['summary'] ?? ''),
            'content'         => $content,
            'file_url'        => !empty($row['file_url']) ? (string) $row['file_url'] : null,
            'status'          => (string) $row['status'],
            'sort_order'      => (int) $row['sort_order'],
            'is_test_fixture' => !empty($row['is_test_fixture']),
            'created_at'      => (string) $row['created_at'],
        ];
    }

    /**
     * Delete resource by UID.
     *
     * @param string $uid
     * @return bool
     */
    public function deleteResourceByUid(string $uid): bool {
        $this->assertSchema();
        $deleted = $this->wpdb->delete($this->tableName, ['resource_uid' => $uid], ['%s']);
        return $deleted !== false;
    }

    /**
     * Purge fixtures.
     */
    public function purgeFixtures(): void {
        $this->assertSchema();
        $this->wpdb->query("DELETE FROM {$this->tableName} WHERE is_test_fixture = 1");
    }
}
