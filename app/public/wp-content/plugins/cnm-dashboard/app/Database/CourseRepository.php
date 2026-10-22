<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use CNM\Dashboard\Services\Auth\AccessPolicy;
use InvalidArgumentException;
use wpdb;

/**
 * Course Repository
 *
 * Manages administrative curriculum management and student catalogue queries with strict
 * product entitlement gating, draft content isolation, and sequential ordering.
 */
class CourseRepository {
    protected wpdb $wpdb;
    protected EntitlementRepository $entitlementRepo;

    protected string $tableCourses;
    protected string $tableSections;
    protected string $tableLessons;
    protected string $tableProgress;

    public function __construct(EntitlementRepository $entitlementRepo, ?wpdb $wpdb = null) {
        $this->entitlementRepo = $entitlementRepo;

        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }

        $this->tableCourses  = $this->wpdb->prefix . 'cnm_courses';
        $this->tableSections = $this->wpdb->prefix . 'cnm_course_sections';
        $this->tableLessons  = $this->wpdb->prefix . 'cnm_course_lessons';
        $this->tableProgress = $this->wpdb->prefix . 'cnm_lecture_progress';
    }

    /* -------------------------------------------------------------------------
     * Admin Course Operations
     * ---------------------------------------------------------------------- */

    /**
     * Create a new course.
     *
     * @param array $data
     * @return int Course ID.
     * @throws InvalidArgumentException
     */
    public function createCourse(array $data): int {
        $title = sanitize_text_field($data['title'] ?? '');
        if ($title === '') {
            throw new InvalidArgumentException("Course title cannot be empty.");
        }

        $slug = sanitize_title($data['slug'] ?? $title);
        if ($slug === '') {
            $slug = 'course-' . time();
        }

        // Validate unique slug
        $existing = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM {$this->tableCourses} WHERE slug = %s LIMIT 1",
            $slug
        ));
        if ($existing) {
            $slug = $slug . '-' . wp_generate_password(4, false, false);
        }

        $productCode = strtolower(trim((string) ($data['product_code'] ?? '')));
        if (!in_array($productCode, AccessPolicy::ALL_PRODUCTS, true)) {
            throw new InvalidArgumentException("Invalid course product code: '{$productCode}'.");
        }

        $status = in_array($data['status'] ?? 'draft', ['draft', 'published', 'archived'], true)
            ? (string) $data['status']
            : 'draft';

        $sortOrder = isset($data['sort_order']) ? (int) $data['sort_order'] : 0;
        $completionThreshold = isset($data['completion_threshold_pct'])
            ? max(1, min(100, (int) $data['completion_threshold_pct']))
            : 85;

        $createdBy = isset($data['created_by']) ? (int) $data['created_by'] : get_current_user_id();
        $now = current_time('mysql');

        $inserted = $this->wpdb->insert($this->tableCourses, [
            'slug'                     => $slug,
            'title'                    => $title,
            'description'              => !empty($data['description']) ? wp_kses_post($data['description']) : null,
            'product_code'             => $productCode,
            'status'                   => $status,
            'sort_order'               => $sortOrder,
            'completion_threshold_pct' => $completionThreshold,
            'created_by'               => $createdBy,
            'created_at'               => $now,
            'updated_at'               => $now,
        ], ['%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s']);

        if (!$inserted) {
            throw new \RuntimeException("Failed to insert course: " . $this->wpdb->last_error);
        }

        return (int) $this->wpdb->insert_id;
    }

    /**
     * Update an existing course.
     */
    public function updateCourse(int $id, array $data): bool {
        if ($id <= 0) {
            return false;
        }

        $fields = [];
        $formats = [];

        if (isset($data['title'])) {
            $fields['title'] = sanitize_text_field($data['title']);
            $formats[] = '%s';
        }
        if (isset($data['slug'])) {
            $fields['slug'] = sanitize_title($data['slug']);
            $formats[] = '%s';
        }
        if (array_key_exists('description', $data)) {
            $fields['description'] = !empty($data['description']) ? wp_kses_post($data['description']) : null;
            $formats[] = '%s';
        }
        if (isset($data['product_code'])) {
            $productCode = strtolower(trim((string) $data['product_code']));
            if (!in_array($productCode, AccessPolicy::ALL_PRODUCTS, true)) {
                throw new InvalidArgumentException("Invalid course product code: '{$productCode}'.");
            }
            $fields['product_code'] = $productCode;
            $formats[] = '%s';
        }
        if (isset($data['status'])) {
            $status = in_array($data['status'], ['draft', 'published', 'archived'], true) ? $data['status'] : 'draft';
            $fields['status'] = $status;
            $formats[] = '%s';
        }
        if (isset($data['sort_order'])) {
            $fields['sort_order'] = (int) $data['sort_order'];
            $formats[] = '%d';
        }
        if (isset($data['completion_threshold_pct'])) {
            $fields['completion_threshold_pct'] = max(1, min(100, (int) $data['completion_threshold_pct']));
            $formats[] = '%d';
        }

        if (empty($fields)) {
            return true;
        }

        $fields['updated_at'] = current_time('mysql');
        $formats[] = '%s';

        $updated = $this->wpdb->update($this->tableCourses, $fields, ['id' => $id], $formats, ['%d']);
        return $updated !== false;
    }

    /**
     * Delete a course and its dependent sections, lessons, and progress.
     */
    public function deleteCourse(int $id): bool {
        if ($id <= 0) {
            return false;
        }
        $this->wpdb->delete($this->tableProgress, ['course_id' => $id], ['%d']);
        $this->wpdb->delete($this->tableLessons, ['course_id' => $id], ['%d']);
        $this->wpdb->delete($this->tableSections, ['course_id' => $id], ['%d']);
        $deleted = $this->wpdb->delete($this->tableCourses, ['id' => $id], ['%d']);
        return $deleted !== false;
    }

    public function getCourseById(int $id): ?object {
        if ($id <= 0) {
            return null;
        }
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableCourses} WHERE id = %d LIMIT 1",
            $id
        ));
        return $row ?: null;
    }

    public function getCourseBySlug(string $slug): ?object {
        if (empty($slug)) {
            return null;
        }
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableCourses} WHERE slug = %s LIMIT 1",
            $slug
        ));
        return $row ?: null;
    }

    /* -------------------------------------------------------------------------
     * Admin Section Operations
     * ---------------------------------------------------------------------- */

    public function createSection(array $data): int {
        $courseId = (int) ($data['course_id'] ?? 0);
        if ($courseId <= 0) {
            throw new InvalidArgumentException("Section requires a valid course ID.");
        }

        $title = sanitize_text_field($data['title'] ?? '');
        if ($title === '') {
            throw new InvalidArgumentException("Section title cannot be empty.");
        }

        $sortOrder = isset($data['sort_order']) ? (int) $data['sort_order'] : 0;
        $now = current_time('mysql');

        $inserted = $this->wpdb->insert($this->tableSections, [
            'course_id'   => $courseId,
            'title'       => $title,
            'description' => !empty($data['description']) ? wp_kses_post($data['description']) : null,
            'sort_order'  => $sortOrder,
            'created_at'  => $now,
            'updated_at'  => $now,
        ], ['%d', '%s', '%s', '%d', '%s', '%s']);

        if (!$inserted) {
            throw new \RuntimeException("Failed to insert course section: " . $this->wpdb->last_error);
        }

        return (int) $this->wpdb->insert_id;
    }

    public function updateSection(int $id, array $data): bool {
        if ($id <= 0) {
            return false;
        }

        $fields = [];
        $formats = [];

        if (isset($data['title'])) {
            $fields['title'] = sanitize_text_field($data['title']);
            $formats[] = '%s';
        }
        if (array_key_exists('description', $data)) {
            $fields['description'] = !empty($data['description']) ? wp_kses_post($data['description']) : null;
            $formats[] = '%s';
        }
        if (isset($data['sort_order'])) {
            $fields['sort_order'] = (int) $data['sort_order'];
            $formats[] = '%d';
        }

        if (empty($fields)) {
            return true;
        }

        $fields['updated_at'] = current_time('mysql');
        $formats[] = '%s';

        $updated = $this->wpdb->update($this->tableSections, $fields, ['id' => $id], $formats, ['%d']);
        return $updated !== false;
    }

    public function deleteSection(int $id): bool {
        if ($id <= 0) {
            return false;
        }
        // Set section_id = 0 for attached lessons before deleting section
        $this->wpdb->update($this->tableLessons, ['section_id' => 0], ['section_id' => $id], ['%d'], ['%d']);
        $deleted = $this->wpdb->delete($this->tableSections, ['id' => $id], ['%d']);
        return $deleted !== false;
    }

    public function getSectionById(int $id): ?object {
        if ($id <= 0) {
            return null;
        }
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableSections} WHERE id = %d LIMIT 1",
            $id
        ));
        return $row ?: null;
    }

    public function getSectionsForCourse(int $courseId): array {
        if ($courseId <= 0) {
            return [];
        }
        return $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->tableSections} WHERE course_id = %d ORDER BY sort_order ASC, id ASC",
            $courseId
        )) ?: [];
    }

    /* -------------------------------------------------------------------------
     * Admin Lesson Operations
     * ---------------------------------------------------------------------- */

    public function createLesson(array $data): int {
        $courseId = (int) ($data['course_id'] ?? 0);
        if ($courseId <= 0) {
            throw new InvalidArgumentException("Lesson requires a valid course ID.");
        }

        $title = sanitize_text_field($data['title'] ?? '');
        if ($title === '') {
            throw new InvalidArgumentException("Lesson title cannot be empty.");
        }

        $slug = sanitize_title($data['slug'] ?? $title);
        if ($slug === '') {
            $slug = 'lesson-' . time();
        }

        // Validate unique slug within course
        $existing = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM {$this->tableLessons} WHERE course_id = %d AND slug = %s LIMIT 1",
            $courseId,
            $slug
        ));
        if ($existing) {
            $slug = $slug . '-' . wp_generate_password(4, false, false);
        }

        $sectionId = isset($data['section_id']) ? (int) $data['section_id'] : 0;
        $mediaProvider = sanitize_text_field($data['media_provider'] ?? 'local_fixture');
        $mediaReference = sanitize_text_field($data['media_reference'] ?? '');
        if ($mediaReference === '') {
            throw new InvalidArgumentException("Lesson requires a valid media reference identifier.");
        }

        $durationSeconds = isset($data['duration_seconds']) ? max(0, (int) $data['duration_seconds']) : 0;
        $sortOrder = isset($data['sort_order']) ? (int) $data['sort_order'] : 0;
        $status = in_array($data['status'] ?? 'draft', ['draft', 'published', 'archived'], true)
            ? (string) $data['status']
            : 'draft';
        $completionThreshold = isset($data['completion_threshold_pct'])
            ? max(0, min(100, (int) $data['completion_threshold_pct']))
            : 0;

        $now = current_time('mysql');

        $inserted = $this->wpdb->insert($this->tableLessons, [
            'course_id'                => $courseId,
            'section_id'               => $sectionId,
            'slug'                     => $slug,
            'title'                    => $title,
            'description'              => !empty($data['description']) ? wp_kses_post($data['description']) : null,
            'media_provider'           => $mediaProvider,
            'media_reference'          => $mediaReference,
            'duration_seconds'         => $durationSeconds,
            'sort_order'               => $sortOrder,
            'status'                   => $status,
            'completion_threshold_pct' => $completionThreshold,
            'created_at'               => $now,
            'updated_at'               => $now,
        ], ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%s']);

        if (!$inserted) {
            throw new \RuntimeException("Failed to insert course lesson: " . $this->wpdb->last_error);
        }

        $lessonId = (int) $this->wpdb->insert_id;
        $meta = [];
        if (isset($data['subject_id'])) $meta['subject_id'] = (int) $data['subject_id'];
        if (isset($data['topic_id'])) $meta['topic_id'] = (int) $data['topic_id'];
        if (isset($data['sub_topic_id'])) $meta['sub_topic_id'] = (int) $data['sub_topic_id'];
        if (isset($data['linked_practice_lesson_id'])) $meta['linked_practice_lesson_id'] = (int) $data['linked_practice_lesson_id'];
        if (isset($data['linked_concept_lesson_id'])) $meta['linked_concept_lesson_id'] = (int) $data['linked_concept_lesson_id'];
        if (!empty($meta)) {
            $this->saveLessonMeta($lessonId, $meta);
        }

        return $lessonId;
    }

    public function updateLesson(int $id, array $data): bool {
        if ($id <= 0) {
            return false;
        }

        $fields = [];
        $formats = [];

        if (isset($data['title'])) {
            $fields['title'] = sanitize_text_field($data['title']);
            $formats[] = '%s';
        }
        if (isset($data['slug'])) {
            $fields['slug'] = sanitize_title($data['slug']);
            $formats[] = '%s';
        }
        if (array_key_exists('section_id', $data)) {
            $fields['section_id'] = (int) $data['section_id'];
            $formats[] = '%d';
        }
        if (array_key_exists('description', $data)) {
            $fields['description'] = !empty($data['description']) ? wp_kses_post($data['description']) : null;
            $formats[] = '%s';
        }
        if (isset($data['media_provider'])) {
            $fields['media_provider'] = sanitize_text_field($data['media_provider']);
            $formats[] = '%s';
        }
        if (isset($data['media_reference'])) {
            $fields['media_reference'] = sanitize_text_field($data['media_reference']);
            $formats[] = '%s';
        }
        if (isset($data['duration_seconds'])) {
            $fields['duration_seconds'] = max(0, (int) $data['duration_seconds']);
            $formats[] = '%d';
        }
        if (isset($data['sort_order'])) {
            $fields['sort_order'] = (int) $data['sort_order'];
            $formats[] = '%d';
        }
        if (isset($data['status'])) {
            $status = in_array($data['status'], ['draft', 'published', 'archived'], true) ? $data['status'] : 'draft';
            $fields['status'] = $status;
            $formats[] = '%s';
        }
        if (isset($data['completion_threshold_pct'])) {
            $fields['completion_threshold_pct'] = max(0, min(100, (int) $data['completion_threshold_pct']));
            $formats[] = '%d';
        }

        $meta = [];
        if (isset($data['subject_id'])) $meta['subject_id'] = (int) $data['subject_id'];
        if (isset($data['topic_id'])) $meta['topic_id'] = (int) $data['topic_id'];
        if (isset($data['sub_topic_id'])) $meta['sub_topic_id'] = (int) $data['sub_topic_id'];
        if (isset($data['linked_practice_lesson_id'])) $meta['linked_practice_lesson_id'] = (int) $data['linked_practice_lesson_id'];
        if (isset($data['linked_concept_lesson_id'])) $meta['linked_concept_lesson_id'] = (int) $data['linked_concept_lesson_id'];
        if (!empty($meta)) {
            $existing = $this->getLessonMeta($id);
            $this->saveLessonMeta($id, array_merge($existing, $meta));
        }

        if (empty($fields)) {
            return true;
        }

        $fields['updated_at'] = current_time('mysql');
        $formats[] = '%s';

        $updated = $this->wpdb->update($this->tableLessons, $fields, ['id' => $id], $formats, ['%d']);
        return $updated !== false;
    }

    public function deleteLesson(int $id): bool {
        if ($id <= 0) {
            return false;
        }
        delete_option("cnm_lesson_meta_{$id}");
        $this->wpdb->delete($this->tableProgress, ['lesson_id' => $id], ['%d']);
        $deleted = $this->wpdb->delete($this->tableLessons, ['id' => $id], ['%d']);
        return $deleted !== false;
    }

    public function getLessonById(int $id): ?object {
        if ($id <= 0) {
            return null;
        }
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableLessons} WHERE id = %d LIMIT 1",
            $id
        ));
        return $row ?: null;
    }

    public function getLessonsForCourse(int $courseId, bool $publishedOnly = false): array {
        if ($courseId <= 0) {
            return [];
        }

        if ($publishedOnly) {
            return $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$this->tableLessons} WHERE course_id = %d AND status = 'published' ORDER BY sort_order ASC, id ASC",
                $courseId
            )) ?: [];
        }

        return $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->tableLessons} WHERE course_id = %d ORDER BY sort_order ASC, id ASC",
            $courseId
        )) ?: [];
    }

    /* -------------------------------------------------------------------------
     * Admin Comprehensive Tree View
     * ---------------------------------------------------------------------- */

    public function getAllCoursesForAdmin(): array {
        $courses = $this->wpdb->get_results(
            "SELECT c.*, 
                    (SELECT COUNT(*) FROM {$this->tableLessons} l WHERE l.course_id = c.id) as total_lessons,
                    (SELECT COUNT(*) FROM {$this->tableLessons} l WHERE l.course_id = c.id AND l.status = 'published') as published_lessons,
                    (SELECT COUNT(*) FROM {$this->tableSections} s WHERE s.course_id = c.id) as total_sections
             FROM {$this->tableCourses} c 
             ORDER BY c.sort_order ASC, c.id DESC",
            ARRAY_A
        ) ?: [];

        return $courses;
    }

    public function getCourseTreeForAdmin(int $courseId): ?array {
        $course = $this->getCourseById($courseId);
        if (!$course) {
            return null;
        }

        $sections = $this->getSectionsForCourse($courseId);
        $lessons = $this->getLessonsForCourse($courseId, false);

        $sectionsMap = [];
        foreach ($sections as $s) {
            $sectionsMap[$s->id] = (array) $s;
            $sectionsMap[$s->id]['lessons'] = [];
        }

        $unsectionedLessons = [];
        foreach ($lessons as $l) {
            $lArr = (array) $l;
            if ($l->section_id > 0 && isset($sectionsMap[$l->section_id])) {
                $sectionsMap[$l->section_id]['lessons'][] = $lArr;
            } else {
                $unsectionedLessons[] = $lArr;
            }
        }

        $res = (array) $course;
        $res['sections'] = array_values($sectionsMap);
        $res['unsectioned_lessons'] = $unsectionedLessons;

        return $res;
    }

    /* -------------------------------------------------------------------------
     * Student Operations (Strict Entitlement Gating & Draft Isolation)
     * ---------------------------------------------------------------------- */

    /**
     * Get accessible published courses for a student.
     * Enforces active product entitlement checks per course product_code.
     *
     * @param int $studentId
     * @return array List of entitled courses with progress summaries.
     */
    public function getAccessibleCourses(int $studentId): array {
        if ($studentId <= 0) {
            return [];
        }

        $publishedCourses = $this->wpdb->get_results(
            "SELECT * FROM {$this->tableCourses} WHERE status = 'published' ORDER BY sort_order ASC, id ASC"
        ) ?: [];

        $accessible = [];
        foreach ($publishedCourses as $c) {
            // Strictly check active entitlement on product_code
            if (!$this->entitlementRepo->hasAccess($studentId, $c->product_code)) {
                continue; // Unentitled: excluded completely
            }

            // Calculate student progress across published lessons
            $totalPublished = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->tableLessons} WHERE course_id = %d AND status = 'published'",
                $c->id
            ));

            $completedCount = 0;
            $lastAccessedLessonId = null;

            if ($totalPublished > 0) {
                $completedCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT COUNT(*) FROM {$this->tableProgress} p
                     JOIN {$this->tableLessons} l ON p.lesson_id = l.id
                     WHERE p.student_id = %d AND p.course_id = %d AND p.is_completed = 1 AND l.status = 'published'",
                    $studentId,
                    $c->id
                ));

                $lastAccessedLessonId = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT p.lesson_id FROM {$this->tableProgress} p
                     JOIN {$this->tableLessons} l ON p.lesson_id = l.id
                     WHERE p.student_id = %d AND p.course_id = %d AND l.status = 'published'
                     ORDER BY p.last_played_at DESC LIMIT 1",
                    $studentId,
                    $c->id
                )) ?: null;
            }

            $progressPct = ($totalPublished > 0) ? round(($completedCount / $totalPublished) * 100, 1) : 0.0;

            $cArr = (array) $c;
            $cArr['total_lessons'] = $totalPublished;
            $cArr['completed_lessons'] = $completedCount;
            $cArr['progress_percent'] = $progressPct;
            $cArr['last_accessed_lesson_id'] = $lastAccessedLessonId;

            $accessible[] = $cArr;
        }

        return $accessible;
    }

    /**
     * Get published course outline for an entitled student.
     * Draft lessons and unentitled courses return null.
     */
    public function getCourseForStudent(int $courseId, int $studentId): ?array {
        if ($courseId <= 0 || $studentId <= 0) {
            return null;
        }

        $course = $this->getCourseById($courseId);
        if (!$course || $course->status !== 'published') {
            return null; // Non-existent or draft
        }

        if (!$this->entitlementRepo->hasAccess($studentId, $course->product_code)) {
            return null; // Unentitled: fails closed
        }

        $sections = $this->getSectionsForCourse($courseId);
        $lessons = $this->getLessonsForCourse($courseId, true); // Published only!

        // Fetch student's progress on these published lessons
        $progressRows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT lesson_id, last_position_seconds, duration_seconds, progress_percent, is_completed, completed_at
             FROM {$this->tableProgress} WHERE student_id = %d AND course_id = %d",
            $studentId,
            $courseId
        ), OBJECT_K) ?: [];

        $sectionsMap = [];
        foreach ($sections as $s) {
            $sectionsMap[$s->id] = (array) $s;
            $sectionsMap[$s->id]['lessons'] = [];
        }

        $unsectionedLessons = [];
        $totalPublished = count($lessons);
        $completedLessons = 0;

        foreach ($lessons as $l) {
            $lArr = (array) $l;
            // Hide internal media references if not requesting playback session
            unset($lArr['media_reference']);

            $prog = $progressRows[$l->id] ?? null;
            $lArr['is_completed'] = $prog ? (bool) $prog->is_completed : false;
            $lArr['last_position_seconds'] = $prog ? (int) $prog->last_position_seconds : 0;
            $lArr['progress_percent'] = $prog ? (float) $prog->progress_percent : 0.00;

            if ($lArr['is_completed']) {
                $completedLessons++;
            }

            if ($l->section_id > 0 && isset($sectionsMap[$l->section_id])) {
                $sectionsMap[$l->section_id]['lessons'][] = $lArr;
            } else {
                $unsectionedLessons[] = $lArr;
            }
        }

        $res = (array) $course;
        $res['sections'] = array_values($sectionsMap);
        $res['unsectioned_lessons'] = $unsectionedLessons;
        $res['total_lessons'] = $totalPublished;
        $res['completed_lessons'] = $completedLessons;
        $res['overall_progress_percent'] = ($totalPublished > 0) ? round(($completedLessons / $totalPublished) * 100, 1) : 0.0;

        return $res;
    }

    /**
     * Get published lesson for an entitled student with sequential navigation.
     * Draft lessons or unentitled courses return null.
     */
    public function getLessonForStudent(int $lessonId, int $studentId): ?array {
        if ($lessonId <= 0 || $studentId <= 0) {
            return null;
        }

        $lesson = $this->getLessonById($lessonId);
        if (!$lesson || $lesson->status !== 'published') {
            return null; // Draft or non-existent
        }

        $course = $this->getCourseById((int) $lesson->course_id);
        if (!$course || $course->status !== 'published') {
            return null; // Course not published
        }

        if (!$this->entitlementRepo->hasAccess($studentId, $course->product_code)) {
            return null; // Entitlement denied
        }

        // Fetch ordered published lessons in this course to compute previous/next navigation
        $allLessons = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id, title, slug, sort_order FROM {$this->tableLessons}
             WHERE course_id = %d AND status = 'published'
             ORDER BY sort_order ASC, id ASC",
            $lesson->course_id
        )) ?: [];

        $prevLesson = null;
        $nextLesson = null;
        $currentIndex = null;

        foreach ($allLessons as $idx => $l) {
            if ((int) $l->id === (int) $lesson->id) {
                $currentIndex = $idx;
                break;
            }
        }

        if ($currentIndex !== null) {
            if ($currentIndex > 0) {
                $prevLesson = [
                    'id'    => (int) $allLessons[$currentIndex - 1]->id,
                    'title' => $allLessons[$currentIndex - 1]->title,
                    'slug'  => $allLessons[$currentIndex - 1]->slug,
                ];
            }
            if ($currentIndex < count($allLessons) - 1) {
                $nextLesson = [
                    'id'    => (int) $allLessons[$currentIndex + 1]->id,
                    'title' => $allLessons[$currentIndex + 1]->title,
                    'slug'  => $allLessons[$currentIndex + 1]->slug,
                ];
            }
        }

        // Fetch student's progress record
        $prog = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableProgress} WHERE student_id = %d AND lesson_id = %d LIMIT 1",
            $studentId,
            $lessonId
        ));

        // Determine effective completion threshold percentage
        $effectiveThreshold = ($lesson->completion_threshold_pct > 0)
            ? (int) $lesson->completion_threshold_pct
            : (int) $course->completion_threshold_pct;

        $res = (array) $lesson;
        // Do not expose raw media reference directly in metadata payload
        unset($res['media_reference']);

        $res['course_title'] = $course->title;
        $res['course_slug'] = $course->slug;
        $res['effective_completion_threshold_pct'] = $effectiveThreshold;
        $res['previous_lesson'] = $prevLesson;
        $res['next_lesson'] = $nextLesson;
        $res['progress'] = [
            'last_position_seconds'     => $prog ? (int) $prog->last_position_seconds : 0,
            'furthest_position_seconds' => $prog ? (int) $prog->furthest_position_seconds : 0,
            'duration_seconds'          => $prog ? (int) $prog->duration_seconds : (int) $lesson->duration_seconds,
            'progress_percent'          => $prog ? (float) $prog->progress_percent : 0.00,
            'is_completed'              => $prog ? (bool) $prog->is_completed : false,
            'completed_at'              => $prog ? $prog->completed_at : null,
            'play_count'                => $prog ? (int) $prog->play_count : 0,
            'last_played_at'            => $prog ? $prog->last_played_at : null,
        ];

        // Academic taxonomy and cross-program navigation metadata
        $meta = $this->getLessonMeta($lessonId);
        $tax = $this->resolveAcademicTaxonomy(
            isset($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : null,
            isset($meta['topic_id']) ? (int) $meta['topic_id'] : null,
            isset($meta['subject_id']) ? (int) $meta['subject_id'] : null
        );

        $res['subject_id'] = $tax['subject_id'] ?? ($meta['subject_id'] ?? null);
        $res['subject_name'] = $tax['subject_name'] ?? null;
        $res['topic_id'] = $tax['topic_id'] ?? ($meta['topic_id'] ?? null);
        $res['topic_name'] = $tax['topic_name'] ?? null;
        $res['sub_topic_id'] = $tax['sub_topic_id'] ?? ($meta['sub_topic_id'] ?? null);
        $res['sub_topic_name'] = $tax['sub_topic_name'] ?? null;

        $res['linked_practice_lesson_id'] = $meta['linked_practice_lesson_id'] ?? null;
        $res['linked_concept_lesson_id']  = $meta['linked_concept_lesson_id'] ?? null;

        if (!empty($res['linked_practice_lesson_id'])) {
            $res['linked_practice_lesson'] = $this->getLessonSummaryById((int) $res['linked_practice_lesson_id']);
        }
        if (!empty($res['linked_concept_lesson_id'])) {
            $res['linked_concept_lesson'] = $this->getLessonSummaryById((int) $res['linked_concept_lesson_id']);
        }

        return $res;
    }

    /* -------------------------------------------------------------------------
     * Shared Academic Taxonomy & Cross-Linking Capabilities
     * ---------------------------------------------------------------------- */

    public function saveLessonMeta(int $lessonId, array $meta): void {
        if ($lessonId <= 0) {
            return;
        }
        update_option("cnm_lesson_meta_{$lessonId}", $meta, false);

        // Update taxonomy-to-lesson lookup map
        if (!empty($meta['sub_topic_id'])) {
            $subId = (int) $meta['sub_topic_id'];
            $map = get_option('cnm_taxonomy_subtopic_lessons', []);
            if (!is_array($map)) {
                $map = [];
            }
            if (!isset($map[$subId]) || !is_array($map[$subId])) {
                $map[$subId] = [];
            }
            if (!in_array($lessonId, $map[$subId], true)) {
                $map[$subId][] = $lessonId;
                update_option('cnm_taxonomy_subtopic_lessons', $map, false);
            }
        }
    }

    public function getLessonMeta(int $lessonId): array {
        if ($lessonId <= 0) {
            return [];
        }
        $meta = get_option("cnm_lesson_meta_{$lessonId}", []);
        return is_array($meta) ? $meta : [];
    }

    public function resolveAcademicTaxonomy(?int $subTopicId = null, ?int $topicId = null, ?int $subjectId = null): array {
        if ($subTopicId && $subTopicId > 0) {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT s.sub_topic_id, s.sub_topic_name, t.topic_id, t.topic_name, sub.subject_id, sub.subject_name
                 FROM {$this->wpdb->prefix}cnm_academic_sub_topics s
                 JOIN {$this->wpdb->prefix}cnm_academic_topics t ON s.topic_id = t.topic_id
                 JOIN {$this->wpdb->prefix}cnm_academic_subjects sub ON t.subject_id = sub.subject_id
                 WHERE s.sub_topic_id = %d LIMIT 1",
                $subTopicId
            ), ARRAY_A);
            if ($row) {
                return $row;
            }
        }

        if ($topicId && $topicId > 0) {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT t.topic_id, t.topic_name, sub.subject_id, sub.subject_name
                 FROM {$this->wpdb->prefix}cnm_academic_topics t
                 JOIN {$this->wpdb->prefix}cnm_academic_subjects sub ON t.subject_id = sub.subject_id
                 WHERE t.topic_id = %d LIMIT 1",
                $topicId
            ), ARRAY_A);
            if ($row) {
                return $row;
            }
        }

        if ($subjectId && $subjectId > 0) {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT subject_id, subject_name
                 FROM {$this->wpdb->prefix}cnm_academic_subjects
                 WHERE subject_id = %d LIMIT 1",
                $subjectId
            ), ARRAY_A);
            if ($row) {
                return $row;
            }
        }

        return [];
    }

    public function getLessonSummaryById(int $lessonId): ?array {
        if ($lessonId <= 0) {
            return null;
        }
        $l = $this->getLessonById($lessonId);
        if (!$l) {
            return null;
        }
        return [
            'id'        => (int) $l->id,
            'title'     => (string) $l->title,
            'slug'      => (string) $l->slug,
            'course_id' => (int) $l->course_id,
        ];
    }

    public function getLessonsBySubTopic(int $subTopicId): array {
        if ($subTopicId <= 0) {
            return [];
        }
        $map = get_option('cnm_taxonomy_subtopic_lessons', []);
        $lessonIds = $map[$subTopicId] ?? [];
        if (empty($lessonIds) || !is_array($lessonIds)) {
            return [];
        }
        $ids = array_map('intval', $lessonIds);
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        return $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->tableLessons} WHERE id IN ($placeholders) AND status = 'published'",
            ...$ids
        ), ARRAY_A) ?: [];
    }
}
