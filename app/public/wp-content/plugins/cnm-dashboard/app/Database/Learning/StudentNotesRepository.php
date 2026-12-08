<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Database\Learning;

use InvalidArgumentException;
use wpdb;

/**
 * Persistence repository for student study notes & brain dumps (`wp_cnm_student_notes`).
 */
class StudentNotesRepository
{
    protected wpdb $db;

    public function __construct(?wpdb $db = null)
    {
        if ($db !== null) {
            $this->db = $db;
        } else {
            global $wpdb;
            $this->db = $wpdb;
        }
    }

    public function getTableName(): string
    {
        return $this->db->prefix . 'cnm_student_notes';
    }

    public function tableExists(): bool
    {
        $table = $this->getTableName();
        return $this->db->get_var($this->db->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }

    /**
     * List non-archived notes for a student, pinned first then recently updated.
     */
    public function getNotesForStudent(int $studentId, ?string $subject = null, string $search = '', int $limit = 100): array
    {
        if ($studentId <= 0 || !$this->tableExists()) {
            return [];
        }

        $table = $this->getTableName();
        $where = ['student_id = %d', 'is_archived = 0'];
        $params = [$studentId];

        if ($subject !== null && $subject !== '' && strtolower($subject) !== 'all') {
            $where[] = 'subject = %s';
            $params[] = trim(sanitize_text_field($subject));
        }

        $trimmedSearch = trim(sanitize_text_field($search));
        if ($trimmedSearch !== '') {
            $like = '%' . $this->db->esc_like($trimmedSearch) . '%';
            $where[] = '(topic LIKE %s OR content LIKE %s OR tags LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $safeLimit = max(1, min(200, $limit));
        $params[] = $safeLimit;

        $sql = 'SELECT * FROM `' . $table . '` WHERE ' . implode(' AND ', $where)
            . ' ORDER BY is_pinned DESC, updated_at DESC, id DESC LIMIT %d';

        $rows = $this->db->get_results($this->db->prepare($sql, ...$params), ARRAY_A);
        return is_array($rows) ? array_map([$this, 'normalizeRow'], $rows) : [];
    }

    public function getNoteByUid(string $noteUid, int $studentId): ?array
    {
        $uid = trim(sanitize_text_field($noteUid));
        if ($uid === '' || $studentId <= 0 || !$this->tableExists()) {
            return null;
        }

        $table = $this->getTableName();
        $row = $this->db->get_row($this->db->prepare(
            "SELECT * FROM `{$table}` WHERE note_uid = %s AND student_id = %d AND is_archived = 0 LIMIT 1",
            $uid,
            $studentId
        ), ARRAY_A);

        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * Create or update a student study note.
     */
    public function saveNote(int $studentId, array $data): array
    {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Valid student ID is required.');
        }
        if (!$this->tableExists()) {
            throw new \RuntimeException('Student notes storage is not initialized.');
        }

        $topic = trim(sanitize_text_field((string) ($data['topic'] ?? '')));
        $content = trim(sanitize_textarea_field((string) ($data['content'] ?? '')));
        if ($topic === '' || $content === '') {
            throw new InvalidArgumentException('Topic and note content are required.');
        }

        $subject = trim(sanitize_text_field((string) ($data['subject'] ?? 'General')));
        if ($subject === '') {
            $subject = 'General';
        }
        $tags = trim(sanitize_text_field((string) ($data['tags'] ?? '')));
        $courseId = !empty($data['course_id']) ? (int) $data['course_id'] : null;
        $lessonId = !empty($data['lesson_id']) ? (int) $data['lesson_id'] : null;
        $isPinned = !empty($data['is_pinned']) ? 1 : 0;
        $noteUid = trim(sanitize_text_field((string) ($data['note_uid'] ?? '')));
        $nowMysql = current_time('mysql');
        $table = $this->getTableName();

        if ($noteUid !== '') {
            $existing = $this->getNoteByUid($noteUid, $studentId);
            if (!$existing) {
                throw new InvalidArgumentException('Study note not found.');
            }
            $this->db->update(
                $table,
                [
                    'subject'    => $subject,
                    'topic'      => $topic,
                    'content'    => $content,
                    'course_id'  => $courseId,
                    'lesson_id'  => $lessonId,
                    'tags'       => $tags,
                    'is_pinned'  => $isPinned,
                    'updated_at' => $nowMysql,
                ],
                ['note_uid' => $noteUid, 'student_id' => $studentId],
                ['%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s'],
                ['%s', '%d']
            );
            $saved = $this->getNoteByUid($noteUid, $studentId);
            return $saved ?? $existing;
        }

        $newUid = 'cnm_note_' . wp_generate_uuid4();
        $res = $this->db->insert(
            $table,
            [
                'note_uid'    => $newUid,
                'student_id'  => $studentId,
                'subject'     => $subject,
                'topic'       => $topic,
                'content'     => $content,
                'course_id'   => $courseId,
                'lesson_id'   => $lessonId,
                'tags'        => $tags,
                'is_pinned'   => $isPinned,
                'is_archived' => 0,
                'created_at'  => $nowMysql,
                'updated_at'  => $nowMysql,
            ],
            ['%s', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%d', '%s', '%s']
        );

        if ($res === false) {
            throw new \RuntimeException('Failed to persist study note.');
        }

        $saved = $this->getNoteByUid($newUid, $studentId);
        if (!$saved) {
            throw new \RuntimeException('Failed to reload persisted study note.');
        }
        return $saved;
    }

    public function togglePin(int $studentId, string $noteUid): ?array
    {
        $existing = $this->getNoteByUid($noteUid, $studentId);
        if (!$existing) {
            return null;
        }
        $nextPin = !empty($existing['is_pinned']) ? 0 : 1;
        $table = $this->getTableName();
        $this->db->update(
            $table,
            ['is_pinned' => $nextPin, 'updated_at' => current_time('mysql')],
            ['note_uid' => $existing['note_uid'], 'student_id' => $studentId],
            ['%d', '%s'],
            ['%s', '%d']
        );
        return $this->getNoteByUid($existing['note_uid'], $studentId);
    }

    public function deleteNote(int $studentId, string $noteUid): bool
    {
        $existing = $this->getNoteByUid($noteUid, $studentId);
        if (!$existing) {
            return false;
        }
        $table = $this->getTableName();
        $updated = $this->db->update(
            $table,
            ['is_archived' => 1, 'updated_at' => current_time('mysql')],
            ['note_uid' => $existing['note_uid'], 'student_id' => $studentId],
            ['%d', '%s'],
            ['%s', '%d']
        );
        return $updated !== false;
    }

    public function countActiveNotes(int $studentId): int
    {
        if ($studentId <= 0 || !$this->tableExists()) {
            return 0;
        }
        $table = $this->getTableName();
        return (int) $this->db->get_var($this->db->prepare(
            "SELECT COUNT(*) FROM `{$table}` WHERE student_id = %d AND is_archived = 0",
            $studentId
        ));
    }

    protected function normalizeRow(array $row): array
    {
        return [
            'id'         => (int) ($row['id'] ?? 0),
            'note_uid'   => (string) ($row['note_uid'] ?? ''),
            'student_id' => (int) ($row['student_id'] ?? 0),
            'subject'    => (string) ($row['subject'] ?? 'General'),
            'topic'      => (string) ($row['topic'] ?? ''),
            'content'    => (string) ($row['content'] ?? ''),
            'course_id'  => !empty($row['course_id']) ? (int) $row['course_id'] : null,
            'lesson_id'  => !empty($row['lesson_id']) ? (int) $row['lesson_id'] : null,
            'tags'       => (string) ($row['tags'] ?? ''),
            'is_pinned'  => !empty($row['is_pinned']),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }
}
