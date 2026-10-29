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

        $status = (isset($data['status']) && in_array($data['status'], ['draft', 'published', 'archived'], true))
            ? (string) $data['status']
            : 'draft';

        $sortOrder = isset($data['sort_order']) ? (int) $data['sort_order'] : 0;
        $completionThreshold = isset($data['completion_threshold_pct'])
            ? max(1, min(100, (int) $data['completion_threshold_pct']))
            : 85;

        $createdBy = isset($data['created_by']) ? (int) $data['created_by'] : get_current_user_id();
        $now = current_time('mysql');

        // Explicit catalogue provenance flag (no username/email sniffing)
        $isTestFixture = !empty($data['is_test_fixture']) ? 1 : 0;

        $inserted = $this->wpdb->insert($this->tableCourses, [
            'slug'                     => $slug,
            'title'                    => $title,
            'description'              => !empty($data['description']) ? wp_kses_post($data['description']) : null,
            'product_code'             => $productCode,
            'status'                   => $status,
            'is_test_fixture'          => $isTestFixture,
            'sort_order'               => $sortOrder,
            'completion_threshold_pct' => $completionThreshold,
            'created_by'               => $createdBy,
            'created_at'               => $now,
            'updated_at'               => $now,
        ], ['%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s']);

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
        if (isset($data['is_test_fixture'])) {
            $fields['is_test_fixture'] = !empty($data['is_test_fixture']) ? 1 : 0;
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

        $course = $this->getCourseById($courseId);
        if (!$course) {
            throw new InvalidArgumentException("Course #{$courseId} does not exist.");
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

        if (isset($data['course_id'])) {
            $courseId = (int) $data['course_id'];
            $course = $this->getCourseById($courseId);
            if (!$course) {
                throw new InvalidArgumentException("Course #{$courseId} does not exist.");
            }
            $fields['course_id'] = $courseId;
            $formats[] = '%d';
        }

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

        $course = $this->getCourseById($courseId);
        if (!$course) {
            throw new InvalidArgumentException("Course #{$courseId} does not exist.");
        }
        $courseProduct = strtolower($course->product_code ?? '');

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
        if ($sectionId > 0) {
            $sec = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT id, course_id FROM {$this->tableSections} WHERE id = %d LIMIT 1",
                $sectionId
            ));
            if (!$sec) {
                throw new InvalidArgumentException("Section #{$sectionId} does not exist.");
            }
            if ((int) $sec->course_id !== $courseId) {
                throw new InvalidArgumentException("Section #{$sectionId} belongs to course #{$sec->course_id}, not course #{$courseId}.");
            }
        }

        $mediaProvider = sanitize_text_field($data['media_provider'] ?? 'local_fixture');
        $mediaReference = sanitize_text_field($data['media_reference'] ?? '');
        if ($mediaReference === '') {
            throw new InvalidArgumentException("Lesson requires a valid media reference identifier.");
        }

        $durationSeconds = isset($data['duration_seconds']) ? max(0, (int) $data['duration_seconds']) : 0;
        $sortOrder = isset($data['sort_order']) ? (int) $data['sort_order'] : 0;
        $status = (isset($data['status']) && in_array($data['status'], ['draft', 'published', 'archived'], true))
            ? (string) $data['status']
            : 'draft';
        $completionThreshold = isset($data['completion_threshold_pct'])
            ? max(0, min(100, (int) $data['completion_threshold_pct']))
            : 0;

        $subTopicId = isset($data['sub_topic_id']) ? (int) $data['sub_topic_id'] : null;
        $topicId    = isset($data['topic_id']) ? (int) $data['topic_id'] : null;
        $subjectId  = isset($data['subject_id']) ? (int) $data['subject_id'] : null;

        if ($subTopicId || $topicId || $subjectId) {
            if (!$this->validateAcademicTaxonomy($subjectId, $topicId, $subTopicId)) {
                throw new \InvalidArgumentException("Invalid academic taxonomy hierarchy selected.");
            }
        }

        // Validate linked concept / practice program compatibility on create
        $linkedPracticeId = !empty($data['linked_practice_lesson_id']) ? (int) $data['linked_practice_lesson_id'] : null;
        if ($linkedPracticeId) {
            $targetLesson = $this->getLessonById($linkedPracticeId);
            if (!$targetLesson) {
                throw new InvalidArgumentException("Linked practice lesson #{$linkedPracticeId} does not exist.");
            }
            $targetCourse = $this->getCourseById((int) $targetLesson->course_id);
            $targetProduct = strtolower($targetCourse->product_code ?? '');
            if ($courseProduct === 'reconnect' && $targetProduct !== 'reinforce') {
                throw new InvalidArgumentException("RECONNECT concept lesson can only link to a REINFORCE practice lesson. Target #{$linkedPracticeId} belongs to '{$targetProduct}'.");
            }
        }

        $linkedConceptId = !empty($data['linked_concept_lesson_id']) ? (int) $data['linked_concept_lesson_id'] : null;
        if ($linkedConceptId) {
            $targetLesson = $this->getLessonById($linkedConceptId);
            if (!$targetLesson) {
                throw new InvalidArgumentException("Linked concept lesson #{$linkedConceptId} does not exist.");
            }
            $targetCourse = $this->getCourseById((int) $targetLesson->course_id);
            $targetProduct = strtolower($targetCourse->product_code ?? '');
            if ($courseProduct === 'reinforce' && $targetProduct !== 'reconnect') {
                throw new InvalidArgumentException("REINFORCE practice lesson can only link to a RECONNECT concept lesson. Target #{$linkedConceptId} belongs to '{$targetProduct}'.");
            }
        }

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
        if ($subjectId) $meta['subject_id'] = $subjectId;
        if ($topicId) $meta['topic_id'] = $topicId;
        if ($subTopicId) $meta['sub_topic_id'] = $subTopicId;
        if ($linkedPracticeId) $meta['linked_practice_lesson_id'] = $linkedPracticeId;
        if ($linkedConceptId) $meta['linked_concept_lesson_id'] = $linkedConceptId;
        if (isset($data['resource_title'])) $meta['resource_title'] = sanitize_text_field($data['resource_title']);
        if (isset($data['resource_filename'])) $meta['resource_filename'] = sanitize_file_name($data['resource_filename']);
        if (isset($data['resource_original_name'])) $meta['resource_original_name'] = sanitize_text_field($data['resource_original_name']);
        if (isset($data['resource_filesize'])) $meta['resource_filesize'] = (int) $data['resource_filesize'];
        if (isset($data['resource_mime'])) $meta['resource_mime'] = sanitize_text_field($data['resource_mime']);
        if (!empty($meta)) {
            $this->saveLessonMeta($lessonId, $meta);
        }

        return $lessonId;
    }

    public function updateLesson(int $id, array $data): bool {
        if ($id <= 0) {
            return false;
        }

        $currentLesson = $this->getLessonById($id);
        if (!$currentLesson) {
            return false;
        }

        $targetCourseId = isset($data['course_id']) ? (int) $data['course_id'] : (int) $currentLesson->course_id;
        $targetCourse = $this->getCourseById($targetCourseId);
        if (!$targetCourse) {
            throw new InvalidArgumentException("Course #{$targetCourseId} does not exist.");
        }
        $courseProduct = strtolower($targetCourse->product_code ?? '');

        $fields = [];
        $formats = [];

        if (isset($data['course_id'])) {
            $fields['course_id'] = $targetCourseId;
            $formats[] = '%d';
        }

        if (isset($data['title'])) {
            $fields['title'] = sanitize_text_field($data['title']);
            $formats[] = '%s';
        }
        if (isset($data['slug'])) {
            $fields['slug'] = sanitize_title($data['slug']);
            $formats[] = '%s';
        }
        if (array_key_exists('section_id', $data)) {
            $newSectionId = (int) $data['section_id'];
            if ($newSectionId > 0) {
                $sec = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT id, course_id FROM {$this->tableSections} WHERE id = %d LIMIT 1",
                    $newSectionId
                ));
                if (!$sec) {
                    throw new InvalidArgumentException("Section #{$newSectionId} does not exist.");
                }
                if ((int) $sec->course_id !== $targetCourseId) {
                    throw new InvalidArgumentException("Section #{$newSectionId} belongs to course #{$sec->course_id}, not course #{$targetCourseId}.");
                }
            }
            $fields['section_id'] = $newSectionId;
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

        if (isset($data['subject_id']) || isset($data['topic_id']) || isset($data['sub_topic_id'])) {
            $existingForTax = $this->getLessonMeta($id);
            $subId  = isset($data['sub_topic_id']) ? (int) $data['sub_topic_id'] : ($existingForTax['sub_topic_id'] ?? null);
            $topId  = isset($data['topic_id']) ? (int) $data['topic_id'] : ($existingForTax['topic_id'] ?? null);
            $subJId = isset($data['subject_id']) ? (int) $data['subject_id'] : ($existingForTax['subject_id'] ?? null);
            if (!$this->validateAcademicTaxonomy($subJId, $topId, $subId)) {
                throw new \InvalidArgumentException("Invalid academic taxonomy hierarchy selected.");
            }
        }

        // Validate linked concept / practice program compatibility on update
        if (array_key_exists('linked_practice_lesson_id', $data)) {
            $targetPracticeId = !empty($data['linked_practice_lesson_id']) ? (int) $data['linked_practice_lesson_id'] : null;
            if ($targetPracticeId) {
                if ($targetPracticeId === $id) {
                    throw new InvalidArgumentException("A lesson cannot link to itself.");
                }
                $targetLesson = $this->getLessonById($targetPracticeId);
                if (!$targetLesson) {
                    throw new InvalidArgumentException("Linked practice lesson #{$targetPracticeId} does not exist.");
                }
                $targetCourse = $this->getCourseById((int) $targetLesson->course_id);
                $targetProduct = strtolower($targetCourse->product_code ?? '');
                if ($courseProduct === 'reconnect' && $targetProduct !== 'reinforce') {
                    throw new InvalidArgumentException("RECONNECT concept lesson can only link to a REINFORCE practice lesson. Target #{$targetPracticeId} belongs to '{$targetProduct}'.");
                }
            }
        }

        if (array_key_exists('linked_concept_lesson_id', $data)) {
            $targetConceptId = !empty($data['linked_concept_lesson_id']) ? (int) $data['linked_concept_lesson_id'] : null;
            if ($targetConceptId) {
                if ($targetConceptId === $id) {
                    throw new InvalidArgumentException("A lesson cannot link to itself.");
                }
                $targetLesson = $this->getLessonById($targetConceptId);
                if (!$targetLesson) {
                    throw new InvalidArgumentException("Linked concept lesson #{$targetConceptId} does not exist.");
                }
                $targetCourse = $this->getCourseById((int) $targetLesson->course_id);
                $targetProduct = strtolower($targetCourse->product_code ?? '');
                if ($courseProduct === 'reinforce' && $targetProduct !== 'reconnect') {
                    throw new InvalidArgumentException("REINFORCE practice lesson can only link to a RECONNECT concept lesson. Target #{$targetConceptId} belongs to '{$targetProduct}'.");
                }
            }
        }

        $meta = [];
        if (isset($data['subject_id'])) $meta['subject_id'] = (int) $data['subject_id'];
        if (isset($data['topic_id'])) $meta['topic_id'] = (int) $data['topic_id'];
        if (isset($data['sub_topic_id'])) $meta['sub_topic_id'] = (int) $data['sub_topic_id'];

        $existing = $this->getLessonMeta($id);
        if (array_key_exists('linked_practice_lesson_id', $data)) {
            if (!empty($data['linked_practice_lesson_id'])) {
                $meta['linked_practice_lesson_id'] = (int) $data['linked_practice_lesson_id'];
            } else {
                unset($existing['linked_practice_lesson_id']);
            }
        }
        if (array_key_exists('linked_concept_lesson_id', $data)) {
            if (!empty($data['linked_concept_lesson_id'])) {
                $meta['linked_concept_lesson_id'] = (int) $data['linked_concept_lesson_id'];
            } else {
                unset($existing['linked_concept_lesson_id']);
            }
        }

        if (isset($data['resource_title'])) $meta['resource_title'] = sanitize_text_field($data['resource_title']);
        if (isset($data['resource_filename'])) $meta['resource_filename'] = sanitize_file_name($data['resource_filename']);
        if (isset($data['resource_original_name'])) $meta['resource_original_name'] = sanitize_text_field($data['resource_original_name']);
        if (isset($data['resource_filesize'])) $meta['resource_filesize'] = (int) $data['resource_filesize'];
        if (isset($data['resource_mime'])) $meta['resource_mime'] = sanitize_text_field($data['resource_mime']);

        if (!empty($meta) || array_key_exists('linked_practice_lesson_id', $data) || array_key_exists('linked_concept_lesson_id', $data)) {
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
        // Clean up any attached protected resource files
        $this->deleteLessonResource($id);

        $existingMeta = $this->getLessonMeta($id);
        if (!empty($existingMeta['sub_topic_id'])) {
            $this->removeLessonFromTaxonomyMap($id, (int) $existingMeta['sub_topic_id']);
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

        foreach ($courses as &$course) {
            $courseId = (int) $course['id'];
            $tree = $this->getCourseTreeForAdmin($courseId);
            $course['sections'] = $tree ? $tree['sections'] : [];
            $course['unsectioned_lessons'] = $tree ? $tree['unsectioned_lessons'] : [];
        }
        unset($course);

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
            $meta = $this->getLessonMeta((int) $l->id);
            $lArr['meta'] = $meta;
            $lArr['subject_id'] = $meta['subject_id'] ?? null;
            $lArr['topic_id'] = $meta['topic_id'] ?? null;
            $lArr['sub_topic_id'] = $meta['sub_topic_id'] ?? null;
            $lArr['linked_practice_lesson_id'] = $meta['linked_practice_lesson_id'] ?? null;
            $lArr['linked_concept_lesson_id'] = $meta['linked_concept_lesson_id'] ?? null;
            $lArr['resource_title'] = $meta['resource_title'] ?? null;
            $lArr['resource_filename'] = $meta['resource_filename'] ?? null;
            $lArr['resource_original_name'] = $meta['resource_original_name'] ?? null;
            $lArr['resource_filesize'] = $meta['resource_filesize'] ?? null;
            $lArr['has_resource'] = !empty($meta['resource_filename']);
            $tax = $this->resolveAcademicTaxonomy(
                isset($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : null,
                isset($meta['topic_id']) ? (int) $meta['topic_id'] : null,
                isset($meta['subject_id']) ? (int) $meta['subject_id'] : null
            );
            $lArr['subject_name'] = $tax['subject_name'] ?? null;
            $lArr['topic_name'] = $tax['topic_name'] ?? null;
            $lArr['sub_topic_name'] = $tax['sub_topic_name'] ?? null;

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
    public function getAccessibleCourses(int $studentId, bool $includeFixtures = false): array {
        if ($studentId <= 0) {
            return [];
        }

        $fixtureClause = $includeFixtures ? "" : " AND (is_test_fixture = 0 OR is_test_fixture IS NULL)";
        $publishedCourses = $this->wpdb->get_results(
            "SELECT * FROM {$this->tableCourses} WHERE status = 'published'{$fixtureClause} ORDER BY sort_order ASC, id ASC"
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

            $meta = $this->getLessonMeta((int) $l->id);
            $lArr['has_resource'] = !empty($meta['resource_filename']);
            $lArr['resource_title'] = $meta['resource_title'] ?? null;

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
        // Program identity comes from the course (RECONNECT / REINFORCE ...), so the workspace labels itself truthfully.
        $res['product_code'] = (string) $course->product_code;
        $res['effective_completion_threshold_pct'] = $effectiveThreshold;
        $res['previous_lesson'] = $prevLesson;
        $res['next_lesson'] = $nextLesson;
        $progWatchedSec = $prog ? (float) ($prog->watched_seconds ?? 0) : 0.0;
        $progDur = $prog ? (int) $prog->duration_seconds : (int) $lesson->duration_seconds;
        $coveragePct = ($progDur > 0) ? min(100.0, round(($progWatchedSec / $progDur) * 100, 2)) : 0.0;
        $hasLegacyCol = ($prog && isset($prog->legacy_progress_percent) && $prog->legacy_progress_percent !== null);
        $completionOrigin = !empty($prog->completion_origin) ? $prog->completion_origin : null;
        $isComp = $prog ? (bool) $prog->is_completed : false;
        $dbProgPct = $prog ? (float) ($prog->progress_percent ?? 0.0) : 0.0;

        if ($isComp) {
            if ($completionOrigin === 'legacy') {
                $origin = 'legacy';
                $provenance = 'legacy_completed';
            } elseif ($completionOrigin === 'server_validated') {
                $origin = 'server_validated';
                $provenance = 'validated_completed';
            } else {
                $origin = 'unknown';
                $provenance = 'unknown';
            }
            $legacyPct = $hasLegacyCol ? (float) $prog->legacy_progress_percent : null;
        } else {
            $origin = null;
            if ($hasLegacyCol && (float) $prog->legacy_progress_percent > 0) {
                $legacyPct = (float) $prog->legacy_progress_percent;
                $provenance = ($progWatchedSec > 0) ? 'migrated_validated' : 'legacy_unvalidated';
            } elseif (!$hasLegacyCol && $dbProgPct > $coveragePct) {
                // Historical baseline cannot be recovered: progress_percent exceeds coverage but no legacy baseline recorded
                $legacyPct = 'unknown';
                $provenance = 'unknown';
            } elseif ($progWatchedSec > 0) {
                $legacyPct = null;
                $provenance = 'server_validated';
            } else {
                $legacyPct = null;
                $provenance = 'not_started';
            }
        }

        $res['progress'] = [
            'last_position_seconds'     => $prog ? (int) $prog->last_position_seconds : 0,
            'furthest_position_seconds' => $prog ? (int) $prog->furthest_position_seconds : 0,
            'duration_seconds'          => $progDur,
            'watched_seconds'           => $progWatchedSec,
            'coverage_percent'          => $coveragePct,
            'legacy_progress_percent'   => $legacyPct,
            'completion_origin'         => $origin,
            'progress_percent'          => $coveragePct,
            'provenance'                => $provenance,
            'is_completed'              => $isComp,
            'completed_at'              => $prog ? $prog->completed_at : null,
            'completion_action_id'      => $prog ? ($prog->completion_action_id ?? null) : null,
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
            $res['linked_practice_lesson'] = $this->getLessonSummaryForStudent((int) $res['linked_practice_lesson_id'], $studentId);
        }
        if (!empty($res['linked_concept_lesson_id'])) {
            $res['linked_concept_lesson'] = $this->getLessonSummaryForStudent((int) $res['linked_concept_lesson_id'], $studentId);
        }

        $res['resource_filename']     = $meta['resource_filename'] ?? null;
        $res['resource_title']        = $meta['resource_title'] ?? null;
        $res['resource_original_name']= $meta['resource_original_name'] ?? null;
        $res['resource_filesize']     = $meta['resource_filesize'] ?? null;
        $res['resource_url']          = !empty($meta['resource_filename']) ? site_url('/dashboard/courses/lesson/' . $lessonId . '/resource') : null;
        $res['resource_download_url'] = !empty($meta['resource_filename']) ? site_url('/dashboard/courses/lesson/' . $lessonId . '/resource?download=1') : null;

        return $res;
    }

    /* -------------------------------------------------------------------------
     * Shared Academic Taxonomy & Cross-Linking Capabilities
     * ---------------------------------------------------------------------- */

    public function saveLessonMeta(int $lessonId, array $meta): bool {
        if ($lessonId <= 0) {
            return false;
        }

        $oldMeta = $this->getLessonMeta($lessonId);
        $oldSubTopicId = !empty($oldMeta['sub_topic_id']) ? (int) $oldMeta['sub_topic_id'] : null;
        $newSubTopicId = !empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : null;

        if ($oldSubTopicId && $oldSubTopicId !== $newSubTopicId) {
            $this->removeLessonFromTaxonomyMap($lessonId, $oldSubTopicId);
        }

        update_option("cnm_lesson_meta_{$lessonId}", $meta, false);

        // Verify metadata persistence
        $persisted = get_option("cnm_lesson_meta_{$lessonId}");
        if ($persisted !== $meta) {
            return false;
        }

        // Update taxonomy-to-lesson lookup map
        if ($newSubTopicId) {
            $map = get_option('cnm_taxonomy_subtopic_lessons', []);
            if (!is_array($map)) {
                $map = [];
            }
            if (!isset($map[$newSubTopicId]) || !is_array($map[$newSubTopicId])) {
                $map[$newSubTopicId] = [];
            }
            if (!in_array($lessonId, $map[$newSubTopicId], true)) {
                $map[$newSubTopicId][] = $lessonId;
                update_option('cnm_taxonomy_subtopic_lessons', $map, false);
            }
        }

        return true;
    }

    public function removeLessonFromTaxonomyMap(int $lessonId, int $subTopicId): void {
        $map = get_option('cnm_taxonomy_subtopic_lessons', []);
        if (is_array($map) && isset($map[$subTopicId]) && is_array($map[$subTopicId])) {
            $map[$subTopicId] = array_values(array_filter($map[$subTopicId], fn($id) => (int)$id !== $lessonId));
            if (empty($map[$subTopicId])) {
                unset($map[$subTopicId]);
            }
            update_option('cnm_taxonomy_subtopic_lessons', $map, false);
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

    public function getLessonSummaryForStudent(int $lessonId, int $studentId): ?array {
        if ($lessonId <= 0 || $studentId <= 0) {
            return null;
        }
        $l = $this->getLessonById($lessonId);
        if (!$l || $l->status !== 'published') {
            return null;
        }
        $course = $this->getCourseById((int) $l->course_id);
        if (!$course || $course->status !== 'published') {
            return null;
        }
        $hasAccess = $this->entitlementRepo->hasAccess($studentId, $course->product_code);
        return [
            'id'           => (int) $l->id,
            'title'        => (string) $l->title,
            'slug'         => (string) $l->slug,
            'course_id'    => (int) $l->course_id,
            'course_title' => (string) $course->title,
            'product_code' => (string) $course->product_code,
            'is_accessible'=> $hasAccess,
        ];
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

    /**
     * Get all academic taxonomy entities (subjects, topics, subtopics).
     */
    public function getAllAcademicTaxonomy(bool $includeFixtures = false): array {
        $subjects = $this->wpdb->get_results("SELECT subject_id, subject_name FROM {$this->wpdb->prefix}cnm_academic_subjects ORDER BY subject_name ASC", ARRAY_A) ?: [];
        $hasTopicFixtureCol = (bool) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'is_test_fixture'",
            $this->wpdb->prefix . 'cnm_academic_topics'
        ));
        $topicWhere = (!$includeFixtures && $hasTopicFixtureCol) ? 'WHERE COALESCE(is_test_fixture, 0) = 0' : '';
        $subWhere = (!$includeFixtures && $hasTopicFixtureCol) ? 'WHERE COALESCE(is_test_fixture, 0) = 0' : '';
        $topicSelect = $hasTopicFixtureCol
            ? 'topic_id, subject_id, topic_name, chapter_key, class_level, exam_scope, sort_order, is_test_fixture'
            : 'topic_id, subject_id, topic_name';
        $subSelect = $hasTopicFixtureCol
            ? 'sub_topic_id, topic_id, sub_topic_name, is_required, sort_order, is_test_fixture'
            : 'sub_topic_id, topic_id, sub_topic_name';
        $topics = $this->wpdb->get_results("SELECT {$topicSelect} FROM {$this->wpdb->prefix}cnm_academic_topics {$topicWhere} ORDER BY topic_name ASC", ARRAY_A) ?: [];
        $subtopics = $this->wpdb->get_results("SELECT {$subSelect} FROM {$this->wpdb->prefix}cnm_academic_sub_topics {$subWhere} ORDER BY topic_id ASC, sub_topic_id ASC", ARRAY_A) ?: [];
        return [
            'subjects'  => $subjects,
            'topics'    => $topics,
            'subtopics' => $subtopics,
        ];
    }

    /**
     * Author or update canonical chapter topic and required subtopics in wp_cnm_academic_topics / wp_cnm_academic_sub_topics.
     * Uses stable server-side identifiers (subject_id, chapter_key, topic_id, sub_topic_id).
     *
     * @param int                                          $subjectId
     * @param string                                       $chapterKey     Canonical 32-char MD5 chapter identifier
     * @param string                                       $topicName      Chapter/topic display title
     * @param array<int, array<string, mixed>|string>      $subtopics      List of subtopics ([['sub_topic_id' => ?, 'name' => '...', 'is_required' => true, 'sort_order' => 1], ...])
     * @param string|null                                  $classLevel     e.g. 'Class 11' | 'Class 12'
     * @param string|null                                  $examScope      e.g. 'JEE' | 'NEET' | 'BOTH'
     * @param bool                                         $isTestFixture  Mark authored records as disposable verification fixtures
     * @return array<string, mixed>
     */
    public function upsertChapterSubtopics(
        int $subjectId,
        string $chapterKey,
        string $topicName,
        array $subtopics,
        ?string $classLevel = null,
        ?string $examScope = null,
        bool $isTestFixture = false
    ): array {
        if ($subjectId <= 0) {
            throw new \InvalidArgumentException('Valid subject_id is required.');
        }
        $chapterKey = trim($chapterKey);
        $topicName = trim($topicName);
        if ($chapterKey === '' || $topicName === '') {
            throw new \InvalidArgumentException('Both chapter_key and topic_name are required.');
        }
        if (!$this->validateAcademicTaxonomy($subjectId, null, null)) {
            throw new \InvalidArgumentException('Referenced academic subject does not exist.');
        }

        $topicsTable = $this->wpdb->prefix . 'cnm_academic_topics';
        $subsTable = $this->wpdb->prefix . 'cnm_academic_sub_topics';
        $fixtureFlag = $isTestFixture ? 1 : 0;

        $existingTopic = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$topicsTable} WHERE subject_id = %d AND chapter_key = %s AND COALESCE(is_test_fixture, 0) = %d ORDER BY topic_id ASC LIMIT 1",
            $subjectId,
            $chapterKey,
            $fixtureFlag
        ), ARRAY_A);

        if ($existingTopic) {
            $topicId = (int) $existingTopic['topic_id'];
            $this->wpdb->update(
                $topicsTable,
                [
                    'topic_name'  => $topicName,
                    'class_level' => $classLevel,
                    'exam_scope'  => $examScope,
                ],
                ['topic_id' => $topicId],
                ['%s', '%s', '%s'],
                ['%d']
            );
        } else {
            $inserted = $this->wpdb->insert(
                $topicsTable,
                [
                    'subject_id'      => $subjectId,
                    'topic_name'      => $topicName,
                    'chapter_key'     => $chapterKey,
                    'class_level'     => $classLevel,
                    'exam_scope'      => $examScope,
                    'sort_order'      => 0,
                    'is_test_fixture' => $fixtureFlag,
                ],
                ['%d', '%s', '%s', '%s', '%s', '%d', '%d']
            );
            if ($inserted === false) {
                throw new \RuntimeException('Failed to create chapter topic record: ' . $this->wpdb->last_error);
            }
            $topicId = (int) $this->wpdb->insert_id;
        }

        $authoredSubtopics = [];
        foreach (array_values($subtopics) as $idx => $item) {
            $subId = is_array($item) && !empty($item['sub_topic_id']) ? (int) $item['sub_topic_id'] : 0;
            $subName = is_array($item)
                ? trim((string) ($item['sub_topic_name'] ?? $item['name'] ?? ''))
                : trim((string) $item);
            if ($subName === '') {
                continue;
            }
            $isRequired = is_array($item) && array_key_exists('is_required', $item) ? (!empty($item['is_required']) ? 1 : 0) : 1;
            $sortOrder = is_array($item) && isset($item['sort_order']) ? (int) $item['sort_order'] : ($idx + 1);

            if ($subId > 0) {
                $owned = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$subsTable} WHERE sub_topic_id = %d AND topic_id = %d LIMIT 1",
                    $subId,
                    $topicId
                ), ARRAY_A);
                if ($owned) {
                    $this->wpdb->update(
                        $subsTable,
                        [
                            'sub_topic_name' => $subName,
                            'is_required'    => $isRequired,
                            'sort_order'     => $sortOrder,
                        ],
                        ['sub_topic_id' => $subId],
                        ['%s', '%d', '%d'],
                        ['%d']
                    );
                    $authoredSubtopics[] = [
                        'sub_topic_id'    => $subId,
                        'topic_id'        => $topicId,
                        'sub_topic_name'  => $subName,
                        'is_required'     => (bool) $isRequired,
                        'sort_order'      => $sortOrder,
                        'is_test_fixture' => (bool) $fixtureFlag,
                    ];
                    continue;
                }
            }

            $existingSub = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$subsTable} WHERE topic_id = %d AND LOWER(sub_topic_name) = LOWER(%s) AND COALESCE(is_test_fixture, 0) = %d ORDER BY sub_topic_id ASC LIMIT 1",
                $topicId,
                $subName,
                $fixtureFlag
            ), ARRAY_A);

            if ($existingSub) {
                $resolvedSubId = (int) $existingSub['sub_topic_id'];
                $this->wpdb->update(
                    $subsTable,
                    [
                        'sub_topic_name' => $subName,
                        'is_required'    => $isRequired,
                        'sort_order'     => $sortOrder,
                    ],
                    ['sub_topic_id' => $resolvedSubId],
                    ['%s', '%d', '%d'],
                    ['%d']
                );
            } else {
                $insSub = $this->wpdb->insert(
                    $subsTable,
                    [
                        'topic_id'        => $topicId,
                        'sub_topic_name'  => $subName,
                        'is_required'     => $isRequired,
                        'sort_order'      => $sortOrder,
                        'is_test_fixture' => $fixtureFlag,
                    ],
                    ['%d', '%s', '%d', '%d', '%d']
                );
                if ($insSub === false) {
                    throw new \RuntimeException('Failed to create subtopic record: ' . $this->wpdb->last_error);
                }
                $resolvedSubId = (int) $this->wpdb->insert_id;
            }

            $authoredSubtopics[] = [
                'sub_topic_id'    => $resolvedSubId,
                'topic_id'        => $topicId,
                'sub_topic_name'  => $subName,
                'is_required'     => (bool) $isRequired,
                'sort_order'      => $sortOrder,
                'is_test_fixture' => (bool) $fixtureFlag,
            ];
        }

        return [
            'topic_id'        => $topicId,
            'subject_id'      => $subjectId,
            'chapter_key'     => $chapterKey,
            'topic_name'      => $topicName,
            'class_level'     => $classLevel,
            'exam_scope'      => $examScope,
            'is_test_fixture' => (bool) $fixtureFlag,
            'subtopics'       => $authoredSubtopics,
        ];
    }

    /**
     * Validate an academic taxonomy combination.
     * Ensures subtopic belongs to topic, and topic belongs to subject.
     */
    public function validateAcademicTaxonomy(?int $subjectId, ?int $topicId, ?int $subTopicId): bool {
        if (!$subTopicId && !$topicId && !$subjectId) {
            return true;
        }

        if ($subTopicId && $subTopicId > 0) {
            $tax = $this->resolveAcademicTaxonomy($subTopicId);
            if (empty($tax['subject_id'])) {
                return false;
            }
            if ($topicId && (int)$tax['topic_id'] !== $topicId) {
                return false;
            }
            if ($subjectId && (int)$tax['subject_id'] !== $subjectId) {
                return false;
            }
            return true;
        }

        if ($topicId && $topicId > 0) {
            $tax = $this->resolveAcademicTaxonomy(null, $topicId);
            if (empty($tax['subject_id'])) {
                return false;
            }
            if ($subjectId && (int)$tax['subject_id'] !== $subjectId) {
                return false;
            }
            return true;
        }

        if ($subjectId && $subjectId > 0) {
            $tax = $this->resolveAcademicTaxonomy(null, null, $subjectId);
            return !empty($tax['subject_id']);
        }

        return true;
    }

    /**
     * Attach a protected resource (e.g. PDF) to a lesson.
     */
    public function attachLessonResource(int $lessonId, array $resourceData): bool {
        if ($lessonId <= 0 || empty($resourceData['filename'])) {
            return false;
        }

        $lesson = $this->getLessonById($lessonId);
        if (!$lesson) {
            return false;
        }

        $existing = $this->getLessonMeta($lessonId);
        $existing['resource_title']         = sanitize_text_field($resourceData['title'] ?? basename($resourceData['filename']));
        $existing['resource_filename']      = sanitize_file_name($resourceData['filename']);
        $existing['resource_original_name'] = sanitize_text_field($resourceData['original_name'] ?? $resourceData['filename']);
        $existing['resource_filesize']      = (int) ($resourceData['filesize'] ?? 0);
        $existing['resource_mime']          = 'application/pdf';
        $existing['resource_uploaded_at']   = current_time('mysql');

        $saved = $this->saveLessonMeta($lessonId, $existing);
        if (!$saved) {
            return false;
        }

        // Verify metadata persistence outcome
        $check = $this->getLessonMeta($lessonId);
        return !empty($check['resource_filename']) && $check['resource_filename'] === $existing['resource_filename'];
    }

    /**
     * Delete an attached protected resource from a lesson.
     * Never reports success if filesystem or metadata deletion fails.
     */
    public function deleteLessonResource(int $lessonId): bool {
        if ($lessonId <= 0) {
            return false;
        }
        $existing = $this->getLessonMeta($lessonId);
        if (empty($existing['resource_filename'])) {
            return false;
        }

        $filename = $existing['resource_filename'];
        $storageDir = defined('ABSPATH')
            ? dirname(untrailingslashit(ABSPATH)) . '/protected_resources'
            : dirname(dirname(dirname(dirname(dirname(__DIR__))))) . '/app/protected_resources';
        $fullPath = $storageDir . '/' . basename($filename);

        if (file_exists($fullPath)) {
            $unlinked = @unlink($fullPath);
            if (!$unlinked && file_exists($fullPath)) {
                // Filesystem deletion failed; NEVER report deletion success!
                return false;
            }
        }

        unset(
            $existing['resource_title'],
            $existing['resource_filename'],
            $existing['resource_original_name'],
            $existing['resource_filesize'],
            $existing['resource_mime'],
            $existing['resource_uploaded_at']
        );

        $saved = $this->saveLessonMeta($lessonId, $existing);
        if (!$saved) {
            return false;
        }

        // Verify metadata removal outcome
        $after = $this->getLessonMeta($lessonId);
        if (!empty($after['resource_filename'])) {
            return false;
        }

        return true;
    }

    /**
     * Fetch all published lessons across courses for cross-program link selection.
     */
    public function getAllPublishedLessonsForSelect(?string $excludeProductCode = null): array {
        $sql = "SELECT l.id, l.title, l.course_id, c.product_code, c.title as course_title
                FROM {$this->tableLessons} l
                JOIN {$this->tableCourses} c ON l.course_id = c.id
                WHERE l.status = 'published' AND c.status = 'published'";
        if ($excludeProductCode) {
            $sql .= $this->wpdb->prepare(" AND LOWER(c.product_code) != %s", strtolower($excludeProductCode));
        }
        $sql .= " ORDER BY c.product_code ASC, c.title ASC, l.sort_order ASC, l.id ASC";
        return $this->wpdb->get_results($sql, ARRAY_A) ?: [];
    }
}
