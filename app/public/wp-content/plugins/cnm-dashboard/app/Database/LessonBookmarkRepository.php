<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use wpdb;
use InvalidArgumentException;

/**
 * Lesson Bookmark Repository
 *
 * Provides server-backed, student-owned saved moments / bookmarks for course lessons.
 * Guarantees idempotency via action_id and uniqueness on (student_id, lesson_id, timestamp_seconds).
 */
class LessonBookmarkRepository {
    protected wpdb $wpdb;
    protected string $tableName;

    public function __construct(?wpdb $wpdb = null) {
        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }
        $this->tableName = $this->wpdb->prefix . 'cnm_lesson_bookmarks';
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

        $title = trim(sanitize_text_field($title));
        if ($title === '') {
            $mins = (int) floor($timestampSeconds / 60);
            $secs = $timestampSeconds % 60;
            $title = sprintf('Moment at %02d:%02d', $mins, $secs);
        }
        $note = $note !== null ? sanitize_textarea_field($note) : null;
        $actionId = $actionId !== null ? sanitize_text_field($actionId) : null;

        // 1. Check idempotency by action_id if provided
        if ($actionId !== null && $actionId !== '') {
            $existing = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableName} WHERE student_id = %d AND action_id = %s LIMIT 1",
                $studentId,
                $actionId
            ), ARRAY_A);

            if ($existing) {
                $existing['already_saved'] = true;
                return $existing;
            }
        }

        // 2. Check duplicate at same timestamp for this student and lesson
        $existingTs = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableName} WHERE student_id = %d AND lesson_id = %d AND timestamp_seconds = %d LIMIT 1",
            $studentId,
            $lessonId,
            $timestampSeconds
        ), ARRAY_A);

        if ($existingTs) {
            $existingTs['already_saved'] = true;
            return $existingTs;
        }

        // 3. Insert new bookmark
        $now = current_time('mysql');
        $inserted = $this->wpdb->insert(
            $this->tableName,
            [
                'student_id'        => $studentId,
                'lesson_id'         => $lessonId,
                'course_id'         => $courseId,
                'timestamp_seconds' => $timestampSeconds,
                'title'             => $title,
                'note'              => $note,
                'action_id'         => $actionId,
                'created_at'        => $now,
                'updated_at'        => $now,
            ],
            ['%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s']
        );

        if (!$inserted) {
            // Concurrent race check: re-query in case unique constraint caught it
            if ($actionId !== null && $actionId !== '') {
                $raceAction = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$this->tableName} WHERE student_id = %d AND action_id = %s LIMIT 1",
                    $studentId,
                    $actionId
                ), ARRAY_A);

                if ($raceAction) {
                    $raceAction['already_saved'] = true;
                    return $raceAction;
                }
            }

            $raceRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableName} WHERE student_id = %d AND lesson_id = %d AND timestamp_seconds = %d LIMIT 1",
                $studentId,
                $lessonId,
                $timestampSeconds
            ), ARRAY_A);

            if ($raceRow) {
                $raceRow['already_saved'] = true;
                return $raceRow;
            }

            error_log("CNM LessonBookmarkRepository Error: Failed to insert bookmark for student {$studentId}, lesson {$lessonId}: " . $this->wpdb->last_error);
            throw new \RuntimeException('Failed to save bookmark.');
        }

        $id = (int) $this->wpdb->insert_id;
        $saved = $this->getBookmark($studentId, $id);
        if (!$saved) {
            $saved = [
                'id'                => $id,
                'student_id'        => $studentId,
                'lesson_id'         => $lessonId,
                'course_id'         => $courseId,
                'timestamp_seconds' => $timestampSeconds,
                'title'             => $title,
                'note'              => $note,
                'action_id'         => $actionId,
                'created_at'        => $now,
                'updated_at'        => $now,
            ];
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
     */
    public function getBookmarksForLesson(int $studentId, int $lessonId): array {
        if ($studentId <= 0 || $lessonId <= 0) {
            return [];
        }

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->tableName} WHERE student_id = %d AND lesson_id = %d ORDER BY timestamp_seconds ASC, id ASC",
            $studentId,
            $lessonId
        ), ARRAY_A);

        return $rows ?: [];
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

        return $row ?: null;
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
