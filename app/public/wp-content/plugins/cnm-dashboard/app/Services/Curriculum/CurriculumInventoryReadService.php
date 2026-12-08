<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Curriculum;

/**
 * Read-only curriculum inventory queries extracted from admin templates.
 */
class CurriculumInventoryReadService
{
    /** @var object|null */
    private ?object $wpdb;

    public function __construct(?object $wpdb = null)
    {
        $this->wpdb = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
    }

    /**
     * Batch-load checkpoint question counts keyed by lesson ID across a list of courses.
     *
     * @param array<int, array<string, mixed>> $courses
     * @return array<int, int>
     */
    public function getCheckpointQuestionCountsForCourses(array $courses): array
    {
        $lessonIds = [];
        foreach ($courses as $course) {
            foreach ((array) ($course['sections'] ?? []) as $section) {
                foreach ((array) ($section['lessons'] ?? []) as $lesson) {
                    if (!empty($lesson['id'])) {
                        $lessonIds[] = (int) $lesson['id'];
                    }
                }
            }
            foreach ((array) ($course['unsectioned_lessons'] ?? []) as $unsectioned) {
                if (!empty($unsectioned['id'])) {
                    $lessonIds[] = (int) $unsectioned['id'];
                }
            }
        }

        return $this->getCheckpointQuestionCountsByLessonIds($lessonIds);
    }

    /**
     * Batch-load checkpoint question counts keyed by lesson ID.
     *
     * @param array<int, int|string> $lessonIds
     * @return array<int, int>
     */
    public function getCheckpointQuestionCountsByLessonIds(array $lessonIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $lessonIds), static fn (int $id): bool => $id > 0)));
        if (empty($ids) || !is_object($this->wpdb)) {
            return [];
        }

        $prefix = (string) ($this->wpdb->prefix ?? 'wp_');
        $chkTbl = $prefix . 'cnm_checkpoints';
        $chkQTbl = $prefix . 'cnm_checkpoint_questions';
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));

        $sql = "SELECT c.lesson_id, COUNT(q.id) AS q_cnt
                FROM {$chkTbl} c
                LEFT JOIN {$chkQTbl} q ON q.checkpoint_id = c.id
                WHERE c.lesson_id IN ({$placeholders})
                GROUP BY c.lesson_id";

        if (method_exists($this->wpdb, 'prepare')) {
            $sql = $this->wpdb->prepare($sql, ...$ids);
        }

        $rows = @$this->wpdb->get_results($sql, ARRAY_A) ?: [];
        $counts = [];
        foreach ($rows as $row) {
            $lid = (int) ($row['lesson_id'] ?? 0);
            if ($lid > 0) {
                $counts[$lid] = (int) ($row['q_cnt'] ?? 0);
            }
        }

        return $counts;
    }
}
