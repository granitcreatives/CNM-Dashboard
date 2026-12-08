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
    protected EntityMetaRepository $entityMetaRepo;

    protected string $tableCourses;
    protected string $tableSections;
    protected string $tableLessons;
    protected string $tableProgress;

    public function __construct(
        ?EntitlementRepository $entitlementRepo = null,
        ?wpdb $wpdb = null,
        ?EntityMetaRepository $entityMetaRepo = null
    ) {
        $this->entitlementRepo = $entitlementRepo ?? new EntitlementRepository();

        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }

        $this->entityMetaRepo = $entityMetaRepo ?? new EntityMetaRepository($this->wpdb);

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

        $courseId = (int) $this->wpdb->insert_id;

        $courseMeta = [];
        if (isset($data['exam_stream']) && trim((string) $data['exam_stream']) !== '') {
            $courseMeta['exam_stream'] = sanitize_text_field((string) $data['exam_stream']);
        }
        if (isset($data['class_level']) && trim((string) $data['class_level']) !== '') {
            $courseMeta['class_level'] = sanitize_text_field((string) $data['class_level']);
        }
        if (!empty($data['subject_id'])) {
            $courseMeta['subject_id'] = (int) $data['subject_id'];
        }
        if (isset($data['subject_name']) && trim((string) $data['subject_name']) !== '') {
            $courseMeta['subject_name'] = sanitize_text_field((string) $data['subject_name']);
        }
        if (!empty($courseMeta)) {
            $this->saveCourseMeta($courseId, $courseMeta);
        }

        return $courseId;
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

        $existingMeta = $this->getCourseMeta($id);
        $metaChanged = false;
        if (array_key_exists('exam_stream', $data)) {
            $val = sanitize_text_field((string) ($data['exam_stream'] ?? ''));
            if ($val !== '') {
                $existingMeta['exam_stream'] = $val;
            } else {
                unset($existingMeta['exam_stream']);
            }
            $metaChanged = true;
        }
        if (array_key_exists('class_level', $data)) {
            $val = sanitize_text_field((string) ($data['class_level'] ?? ''));
            if ($val !== '') {
                $existingMeta['class_level'] = $val;
            } else {
                unset($existingMeta['class_level']);
            }
            $metaChanged = true;
        }
        if (array_key_exists('subject_id', $data)) {
            $subId = (int) ($data['subject_id'] ?? 0);
            if ($subId > 0) {
                $existingMeta['subject_id'] = $subId;
            } else {
                unset($existingMeta['subject_id']);
            }
            $metaChanged = true;
        }
        if ($metaChanged) {
            $this->saveCourseMeta($id, $existingMeta);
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
        $this->entityMetaRepo->delete('course', $id);
        $sections = $this->getSectionsForCourse($id);
        foreach ($sections as $s) {
            $this->entityMetaRepo->delete('section', (int) $s->id);
        }
        $lessons = $this->getLessonsForCourse($id, false);
        foreach ($lessons as $l) {
            $this->deleteLesson((int) $l->id);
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
        $this->wpdb->last_error = '';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableCourses} WHERE id = %d LIMIT 1",
            $id
        ));
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error reading course.');
        }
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

        $sectionId = (int) $this->wpdb->insert_id;

        $secMeta = [];
        if (isset($data['exam_stream']) && trim((string) $data['exam_stream']) !== '') {
            $secMeta['exam_stream'] = sanitize_text_field((string) $data['exam_stream']);
        }
        if (isset($data['class_level']) && trim((string) $data['class_level']) !== '') {
            $secMeta['class_level'] = sanitize_text_field((string) $data['class_level']);
        }
        if (!empty($data['subject_id'])) {
            $secMeta['subject_id'] = (int) $data['subject_id'];
        }
        if (!empty($data['topic_id'])) {
            $secMeta['topic_id'] = (int) $data['topic_id'];
        }
        if (!empty($data['sub_topic_id'])) {
            $secMeta['sub_topic_id'] = (int) $data['sub_topic_id'];
        }
        if (!empty($data['prerequisite_lesson_id'])) {
            $secMeta['prerequisite_lesson_id'] = (int) $data['prerequisite_lesson_id'];
        }
        if (!empty($data['prerequisite_note'])) {
            $secMeta['prerequisite_note'] = sanitize_text_field((string) $data['prerequisite_note']);
        }
        if (!empty($data['chapter_check_lesson_id'])) {
            $secMeta['chapter_check_lesson_id'] = (int) $data['chapter_check_lesson_id'];
        }
        if (!empty($data['chapter_checkpoint_id'])) {
            $secMeta['chapter_checkpoint_id'] = (int) $data['chapter_checkpoint_id'];
        }
        if (!empty($secMeta)) {
            $this->saveSectionMeta($sectionId, $secMeta);
        }

        return $sectionId;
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

        $existingMeta = $this->getSectionMeta($id);
        $metaChanged = false;
        foreach (['exam_stream', 'class_level', 'prerequisite_note'] as $strKey) {
            if (array_key_exists($strKey, $data)) {
                $val = sanitize_text_field((string) ($data[$strKey] ?? ''));
                if ($val !== '') {
                    $existingMeta[$strKey] = $val;
                } else {
                    unset($existingMeta[$strKey]);
                }
                $metaChanged = true;
            }
        }
        foreach (['subject_id', 'topic_id', 'sub_topic_id', 'prerequisite_lesson_id', 'chapter_check_lesson_id', 'chapter_checkpoint_id'] as $intKey) {
            if (array_key_exists($intKey, $data)) {
                $val = (int) ($data[$intKey] ?? 0);
                if ($val > 0) {
                    $existingMeta[$intKey] = $val;
                } else {
                    unset($existingMeta[$intKey]);
                }
                $metaChanged = true;
            }
        }
        if ($metaChanged) {
            $this->saveSectionMeta($id, $existingMeta);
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
        $this->entityMetaRepo->delete('section', $id);
        // Set section_id = 0 for attached lessons before deleting section
        $this->wpdb->update($this->tableLessons, ['section_id' => 0], ['section_id' => $id], ['%d'], ['%d']);
        $deleted = $this->wpdb->delete($this->tableSections, ['id' => $id], ['%d']);
        return $deleted !== false;
    }

    public function getSectionById(int $id): ?object {
        if ($id <= 0) {
            return null;
        }
        $this->wpdb->last_error = '';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableSections} WHERE id = %d LIMIT 1",
            $id
        ));
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error reading course section.');
        }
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

        $status = (isset($data['status']) && in_array($data['status'], ['draft', 'published', 'archived'], true))
            ? (string) $data['status']
            : 'draft';

        $mediaProvider = sanitize_text_field($data['media_provider'] ?? 'local_fixture');
        $mediaReference = sanitize_text_field($data['media_reference'] ?? '');
        $allowEmptyMediaDraft = !empty($data['allow_empty_media_draft']) && $status === 'draft';
        if ($mediaReference === '' && !$allowEmptyMediaDraft) {
            throw new InvalidArgumentException("Lesson requires a valid media reference identifier.");
        }

        $durationSeconds = isset($data['duration_seconds']) ? max(0, (int) $data['duration_seconds']) : 0;
        $sortOrder = isset($data['sort_order']) ? (int) $data['sort_order'] : 0;
        $completionThreshold = isset($data['completion_threshold_pct'])
            ? max(0, min(100, (int) $data['completion_threshold_pct']))
            : 0;

        $subTopicId = !empty($data['sub_topic_id']) ? (int) $data['sub_topic_id'] : null;
        $topicId    = !empty($data['topic_id']) ? (int) $data['topic_id'] : null;
        $subjectId  = !empty($data['subject_id']) ? (int) $data['subject_id'] : null;

        if ($subTopicId || $topicId || $subjectId) {
            if (!$this->validateAcademicTaxonomy($subjectId, $topicId, $subTopicId)) {
                throw new \InvalidArgumentException("Invalid academic taxonomy hierarchy selected.");
            }
        }

        if (!empty($data['enforce_publication_requirements']) && $status === 'published') {
            if ($mediaReference === '' || !$this->checkMediaFileExists($mediaReference)) {
                throw new InvalidArgumentException("Cannot publish lesson: an uploaded or attached lecture video is required before publishing.");
            }
            if ($durationSeconds <= 0) {
                throw new InvalidArgumentException("Cannot publish lesson: a positive lecture duration (seconds) is required before publishing.");
            }
            if (!$subjectId || !$topicId) {
                throw new InvalidArgumentException("Cannot publish lesson while taxonomy is Mapping pending. Please map Subject and Chapter/Topic before publishing.");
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
            'description'              => !empty($data['description']) ? wp_kses_post($data['description']) : (!empty($data['content_notes']) ? wp_kses_post($data['content_notes']) : null),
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
        if (!empty($data['exam_stream'])) $meta['exam_stream'] = sanitize_text_field((string) $data['exam_stream']);
        if (!empty($data['class_level'])) $meta['class_level'] = sanitize_text_field((string) $data['class_level']);
        if (!empty($data['prerequisite_lesson_id'])) $meta['prerequisite_lesson_id'] = (int) $data['prerequisite_lesson_id'];
        if (!empty($data['prerequisite_note'])) $meta['prerequisite_note'] = sanitize_text_field((string) $data['prerequisite_note']);
        if (isset($data['lesson_outline']) && is_array($data['lesson_outline'])) {
            $meta['lesson_outline'] = $this->sanitizeLessonOutline($data['lesson_outline']);
        }
        if (isset($data['resource_title'])) $meta['resource_title'] = sanitize_text_field($data['resource_title']);
        if (isset($data['resource_filename'])) $meta['resource_filename'] = sanitize_file_name($data['resource_filename']);
        if (isset($data['resource_original_name'])) $meta['resource_original_name'] = sanitize_text_field($data['resource_original_name']);
        if (isset($data['resource_filesize'])) $meta['resource_filesize'] = (int) $data['resource_filesize'];
        if (isset($data['resource_mime'])) $meta['resource_mime'] = sanitize_text_field($data['resource_mime']);
        if (!empty($data['is_chapter_check'])) {
            $meta['is_chapter_check'] = 1;
        }
        if (isset($data['exploration']) && is_array($data['exploration'])) {
            $meta['exploration'] = $this->sanitizeExplorationConfig($data['exploration']);
        }
        if (!empty($meta)) {
            $this->saveLessonMeta($lessonId, $meta);
        }

        if (!empty($data['is_chapter_check']) && $sectionId > 0) {
            $secMeta = $this->getSectionMeta($sectionId);
            $secMeta['chapter_check_lesson_id'] = $lessonId;
            $this->saveSectionMeta($sectionId, $secMeta);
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

        if (array_key_exists('subject_id', $data) || array_key_exists('topic_id', $data) || array_key_exists('sub_topic_id', $data)) {
            $existingForTax = $this->getLessonMeta($id);
            $subId  = array_key_exists('sub_topic_id', $data) ? (!empty($data['sub_topic_id']) ? (int) $data['sub_topic_id'] : null) : ($existingForTax['sub_topic_id'] ?? null);
            $topId  = array_key_exists('topic_id', $data) ? (!empty($data['topic_id']) ? (int) $data['topic_id'] : null) : ($existingForTax['topic_id'] ?? null);
            $subJId = array_key_exists('subject_id', $data) ? (!empty($data['subject_id']) ? (int) $data['subject_id'] : null) : ($existingForTax['subject_id'] ?? null);
            if ($subId || $topId || $subJId) {
                if (!$this->validateAcademicTaxonomy($subJId, $topId, $subId)) {
                    throw new \InvalidArgumentException("Invalid academic taxonomy hierarchy selected.");
                }
            }
        }

        $targetStatus = $fields['status'] ?? (string) $currentLesson->status;
        if (!empty($data['enforce_publication_requirements']) && $targetStatus === 'published') {
            $validation = $this->validateLessonForPublication($id, true, $data);
            if (!$validation['valid']) {
                throw new InvalidArgumentException("Cannot publish lesson: " . implode(' ', $validation['errors']));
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

        $existing = $this->getLessonMeta($id);
        $metaChanged = false;

        foreach (['subject_id', 'topic_id', 'sub_topic_id', 'prerequisite_lesson_id'] as $intKey) {
            if (array_key_exists($intKey, $data)) {
                $val = (int) ($data[$intKey] ?? 0);
                if ($val > 0) {
                    $existing[$intKey] = $val;
                } else {
                    unset($existing[$intKey]);
                }
                $metaChanged = true;
            }
        }

        foreach (['exam_stream', 'class_level', 'prerequisite_note'] as $strKey) {
            if (array_key_exists($strKey, $data)) {
                $val = sanitize_text_field((string) ($data[$strKey] ?? ''));
                if ($val !== '') {
                    $existing[$strKey] = $val;
                } else {
                    unset($existing[$strKey]);
                }
                $metaChanged = true;
            }
        }

        if (array_key_exists('lesson_outline', $data) && is_array($data['lesson_outline'])) {
            $existing['lesson_outline'] = $this->sanitizeLessonOutline($data['lesson_outline']);
            $metaChanged = true;
        }

        if (array_key_exists('linked_practice_lesson_id', $data)) {
            if (!empty($data['linked_practice_lesson_id'])) {
                $existing['linked_practice_lesson_id'] = (int) $data['linked_practice_lesson_id'];
            } else {
                unset($existing['linked_practice_lesson_id']);
            }
            $metaChanged = true;
        }
        if (array_key_exists('linked_concept_lesson_id', $data)) {
            if (!empty($data['linked_concept_lesson_id'])) {
                $existing['linked_concept_lesson_id'] = (int) $data['linked_concept_lesson_id'];
            } else {
                unset($existing['linked_concept_lesson_id']);
            }
            $metaChanged = true;
        }

        if (isset($data['resource_title'])) { $existing['resource_title'] = sanitize_text_field($data['resource_title']); $metaChanged = true; }
        if (isset($data['resource_filename'])) { $existing['resource_filename'] = sanitize_file_name($data['resource_filename']); $metaChanged = true; }
        if (isset($data['resource_original_name'])) { $existing['resource_original_name'] = sanitize_text_field($data['resource_original_name']); $metaChanged = true; }
        if (isset($data['resource_filesize'])) { $existing['resource_filesize'] = (int) $data['resource_filesize']; $metaChanged = true; }
        if (isset($data['resource_mime'])) { $existing['resource_mime'] = sanitize_text_field($data['resource_mime']); $metaChanged = true; }
        if (array_key_exists('is_chapter_check', $data)) {
            if (!empty($data['is_chapter_check'])) {
                $existing['is_chapter_check'] = 1;
            } else {
                unset($existing['is_chapter_check']);
            }
            $metaChanged = true;
        }
        if (array_key_exists('exploration', $data)) {
            if (is_array($data['exploration']) && !empty($data['exploration'])) {
                $existing['exploration'] = $this->sanitizeExplorationConfig($data['exploration']);
            } else {
                unset($existing['exploration']);
            }
            $metaChanged = true;
        }

        if ($metaChanged) {
            $this->saveLessonMeta($id, $existing);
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
        $this->deleteLessonCaptions($id);

        $existingMeta = $this->getLessonMeta($id);
        if (!empty($existingMeta['visuals']) && is_array($existingMeta['visuals'])) {
            foreach ($existingMeta['visuals'] as $vis) {
                if (!empty($vis['id'])) {
                    $this->deleteLessonVisual($id, (string) $vis['id']);
                }
            }
        }
        if (!empty($existingMeta['video_filename'])) {
            $videoPath = $this->getProtectedResourcesBaseDir() . '/videos/' . basename((string) $existingMeta['video_filename']);
            if (file_exists($videoPath)) {
                @unlink($videoPath);
            }
        }
        if (!empty($existingMeta['sub_topic_id'])) {
            $this->removeLessonFromTaxonomyMap($id, (int) $existingMeta['sub_topic_id']);
        }
        $this->entityMetaRepo->delete('lesson', $id);
        $this->wpdb->delete($this->tableProgress, ['lesson_id' => $id], ['%d']);
        $deleted = $this->wpdb->delete($this->tableLessons, ['id' => $id], ['%d']);
        return $deleted !== false;
    }

    public function getLessonById(int $id): ?object {
        if ($id <= 0) {
            return null;
        }
        $this->wpdb->last_error = '';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableLessons} WHERE id = %d LIMIT 1",
            $id
        ));
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error reading lesson.');
        }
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

    /**
     * Authoritative real-vs-fixture course classification shared across Admin OS v2 consoles.
     *
     * @param array<string, mixed> $row
     * @return bool
     */
    public static function isFixtureLikeCourseRow(array $row): bool {
        if (!empty($row['is_test_fixture'])) {
            return true;
        }
        $hay = trim((string) ($row['title'] ?? '')) . ' ' . trim((string) ($row['slug'] ?? ''));
        return (bool) preg_match(
            '/^(?:rf\d+[a-z]?|qa\d*|test[-_\s]*\d*|phase\s+[a-z])\b|\b(?:debug\s+course|vertical\s+slice|test\s+fixture|isolated\s+course|adv-thermo-\d+|real\s+gas\s+foundations\s+[0-9a-f]{6,}|founder\s+demo|demo\/qa\/test)\b|\[(?:founder\s+demo|demo)\]|\((?:founder\s+demo|demo|qa|test)[^)]*\)|-demo\b|\brf4dbg/i',
            $hay
        );
    }

    /**
     * SQL AND-predicate excluding test fixtures and Founder Demo / QA / Debug courses
     * from student-facing queries.
     */
    public static function studentVisibleCourseSqlFilter(string $alias = ''): string {
        $p = $alias !== '' ? rtrim($alias, '.') . '.' : '';
        // Avoid '%' LIKE wildcards because callers embed this clause inside $wpdb->prepare().
        return " AND ({$p}is_test_fixture = 0 OR {$p}is_test_fixture IS NULL)"
             . " AND LOCATE('[founder " . "demo]', LOWER({$p}title)) = 0"
             . " AND LOCATE('(founder demo)', LOWER({$p}title)) = 0"
             . " AND LOCATE('(demo', LOWER({$p}title)) = 0"
             . " AND LOCATE('[demo]', LOWER({$p}title)) = 0"
             . " AND LOCATE('(qa', LOWER({$p}title)) = 0"
             . " AND LOCATE('(test', LOWER({$p}title)) = 0"
             . " AND LOCATE('debug course', LOWER({$p}title)) = 0"
             . " AND RIGHT(LOWER({$p}slug), 5) <> '-demo'"
             . " AND LEFT(LOWER({$p}slug), 6) <> 'rf4dbg'";
    }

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

        $chkTable = $this->wpdb->prefix . 'cnm_checkpoints';
        $qTable   = $this->wpdb->prefix . 'cnm_checkpoint_questions';
        $hasChkTable = $this->tableExists($chkTable);
        $hasQTable   = $hasChkTable && $this->tableExists($qTable);

        $allLessonIds = [];
        $allLessonIndex = [];

        foreach ($courses as &$course) {
            $courseId = (int) $course['id'];
            $tree = $this->getCourseTreeForAdmin($courseId);
            $course['meta'] = $tree ? ($tree['meta'] ?? []) : [];
            $course['course_meta'] = $course['meta'];
            $course['exam_stream'] = $tree['exam_stream'] ?? null;
            $course['class_level'] = $tree['class_level'] ?? null;
            $course['subject_id'] = $tree['subject_id'] ?? null;
            $course['subject_name'] = $tree['subject_name'] ?? null;
            $course['taxonomy_status'] = $tree['taxonomy_status'] ?? (!empty($course['subject_name']) ? 'mapped' : 'mapping_pending');
            $course['sections'] = $tree ? $tree['sections'] : [];
            $course['unsectioned_lessons'] = $tree ? $tree['unsectioned_lessons'] : [];
            $course['is_fixture_like'] = self::isFixtureLikeCourseRow($course);

            $prodLower = strtolower(trim((string) ($course['product_code'] ?? '')));
            foreach ($course['sections'] as $sec) {
                foreach ($sec['lessons'] ?? [] as $les) {
                    $lId = (int) ($les['id'] ?? 0);
                    if ($lId > 0) {
                        $allLessonIds[] = $lId;
                        $allLessonIndex[$lId] = [
                            'status'       => strtolower(trim((string) ($les['status'] ?? 'draft'))),
                            'product_code' => $prodLower,
                        ];
                    }
                }
            }
            foreach ($course['unsectioned_lessons'] as $uLes) {
                $lId = (int) ($uLes['id'] ?? 0);
                if ($lId > 0) {
                    $allLessonIds[] = $lId;
                    $allLessonIndex[$lId] = [
                        'status'       => strtolower(trim((string) ($uLes['status'] ?? 'draft'))),
                        'product_code' => $prodLower,
                    ];
                }
            }
        }
        unset($course);

        // Single batch checkpoint & question count query across all lessons (zero N+1)
        $chkByLesson = [];
        $allLessonIds = array_values(array_unique(array_filter($allLessonIds)));
        if ($hasChkTable && !empty($allLessonIds)) {
            $idList = implode(',', array_map('intval', $allLessonIds));
            if ($hasQTable) {
                $chkRows = $this->wpdb->get_results(
                    "SELECT c.id, c.lesson_id, c.status, COUNT(q.id) AS q_cnt
                     FROM {$chkTable} c
                     LEFT JOIN {$qTable} q ON q.checkpoint_id = c.id
                     WHERE c.lesson_id IN ({$idList})
                     GROUP BY c.id, c.lesson_id, c.status",
                    ARRAY_A
                ) ?: [];
            } else {
                $chkRows = $this->wpdb->get_results(
                    "SELECT c.id, c.lesson_id, c.status, 0 AS q_cnt
                     FROM {$chkTable} c
                     WHERE c.lesson_id IN ({$idList})",
                    ARRAY_A
                ) ?: [];
            }
            foreach ($chkRows as $cr) {
                $lid = (int) ($cr['lesson_id'] ?? 0);
                if ($lid <= 0) {
                    continue;
                }
                if (!isset($chkByLesson[$lid])) {
                    $chkByLesson[$lid] = [
                        'count'          => 0,
                        'questions'      => 0,
                        'has_published'  => false,
                    ];
                }
                $qCnt = (int) ($cr['q_cnt'] ?? 0);
                $chkByLesson[$lid]['count']++;
                $chkByLesson[$lid]['questions'] += $qCnt;
                if (strtolower(trim((string) ($cr['status'] ?? 'draft'))) === 'published' && $qCnt >= 1) {
                    $chkByLesson[$lid]['has_published'] = true;
                }
            }
        }

        $annotateLesson = function (array &$les, string $prodLower) use ($chkByLesson, $allLessonIndex): array {
            $lId = (int) ($les['id'] ?? 0);
            $meta = is_array($les['meta'] ?? null) ? $les['meta'] : [];
            $hasMedia = !empty($les['media_exists']) || (!empty($les['media_reference']) && $this->checkMediaFileExists((string) $les['media_reference']));
            $isTaxMapped = ($les['taxonomy_status'] ?? '') === 'mapped';
            $duration = (int) ($les['duration_seconds'] ?? ($meta['video_duration_seconds'] ?? 0));
            $pubValid = !empty($les['publication_check']['valid']);
            $isPublished = strtolower(trim((string) ($les['status'] ?? 'draft'))) === 'published';

            $chkInfo = $chkByLesson[$lId] ?? ['count' => 0, 'questions' => 0, 'has_published' => false];
            $les['has_published_checkpoint'] = (bool) $chkInfo['has_published'];
            $les['is_live_degraded'] = $isPublished && (!$hasMedia || !$isTaxMapped || $duration <= 0);

            if ($prodLower === 'reconnect') {
                $missingGates = [];
                $gatesPassed = 0;

                // Gate 1: Video & Duration
                $videoRef = trim((string) ($les['media_reference'] ?? ($meta['video_url'] ?? '')));
                if ($videoRef !== '' && $duration > 0) {
                    $gatesPassed++;
                } else {
                    $missingGates[] = 'Video & Duration';
                }

                // Gate 2: Captions or Outline
                $captionsUrl = trim((string) ($meta['captions_url'] ?? ($meta['captions_filename'] ?? '')));
                $hasOutline = !empty($meta['lesson_outline']) && is_array($meta['lesson_outline']);
                if ($captionsUrl !== '' || !empty($les['has_captions']) || $hasOutline) {
                    $gatesPassed++;
                } else {
                    $missingGates[] = 'Captions or Outline';
                }

                // Gate 3: Visuals or Formula Cards (with explicit validity conditions)
                $visArr = !empty($les['visuals']) && is_array($les['visuals']) ? $les['visuals'] : [];
                $fcArr = !empty($meta['formula_cards']) && is_array($meta['formula_cards']) ? $meta['formula_cards'] : [];
                if (empty($fcArr) && !empty($meta['formula_chart']['formulas']) && is_array($meta['formula_chart']['formulas'])) {
                    $fcArr = $meta['formula_chart']['formulas'];
                }
                if (empty($fcArr) && !empty($meta['formula_chart']['entries']) && is_array($meta['formula_chart']['entries'])) {
                    $fcArr = $meta['formula_chart']['entries'];
                }
                $fcCondOk = true;
                foreach ($fcArr as $fc) {
                    if (empty($fc['conditions']) || trim((string) $fc['conditions']) === '') {
                        $fcCondOk = false;
                        break;
                    }
                }
                if ((!empty($visArr) || !empty($fcArr)) && $fcCondOk) {
                    $gatesPassed++;
                } else {
                    $missingGates[] = (!empty($fcArr) && !$fcCondOk) ? 'Formula Conditions' : 'Visuals or Formula';
                }

                // Gate 4: Concept Check Questions
                if ((int) $chkInfo['questions'] >= 1) {
                    $gatesPassed++;
                } else {
                    $missingGates[] = 'Checkpoint';
                }

                // Gate 5: Canonical Syllabus Subtopic
                if (!empty($meta['sub_topic_id']) && !empty($les['sub_topic_name'])) {
                    $gatesPassed++;
                } else {
                    $missingGates[] = 'Subtopic';
                }

                // Gate 6: Published Linked REINFORCE Practice Lesson
                $lpId = !empty($meta['linked_practice_lesson_id']) ? (int) $meta['linked_practice_lesson_id'] : 0;
                $lpOk = $lpId > 0
                    && isset($allLessonIndex[$lpId])
                    && $allLessonIndex[$lpId]['product_code'] === 'reinforce'
                    && $allLessonIndex[$lpId]['status'] === 'published';
                if ($lpOk) {
                    $gatesPassed++;
                } else {
                    $missingGates[] = 'REINFORCE Link';
                }

                $les['gates_passed'] = $gatesPassed;
                $les['gates_total'] = 6;
                $les['missing_gates'] = $missingGates;
            }

            return [
                'has_media'     => $hasMedia,
                'is_tax_mapped' => $isTaxMapped,
                'is_ready'      => ($pubValid || ($hasMedia && $isTaxMapped && $duration > 0)),
                'is_degraded'   => $les['is_live_degraded'],
                'chk_count'     => (int) $chkInfo['count'],
            ];
        };

        foreach ($courses as &$course) {
            $prodLower = strtolower(trim((string) ($course['product_code'] ?? '')));
            $readyLessonsCount = 0;
            $videoPendingCount = 0;
            $mappingPendingLessonsCount = 0;
            $publishedDegradedLessonsCount = 0;
            $checkpointsCount = 0;
            $unsectionedCount = count($course['unsectioned_lessons']);

            foreach ($course['sections'] as &$sec) {
                if (!empty($sec['lessons']) && is_array($sec['lessons'])) {
                    foreach ($sec['lessons'] as &$les) {
                        $res = $annotateLesson($les, $prodLower);
                        if (!$res['has_media']) $videoPendingCount++;
                        if (!$res['is_tax_mapped']) $mappingPendingLessonsCount++;
                        if ($res['is_ready']) $readyLessonsCount++;
                        if ($res['is_degraded']) $publishedDegradedLessonsCount++;
                        $checkpointsCount += $res['chk_count'];
                    }
                    unset($les);
                }
            }
            unset($sec);

            foreach ($course['unsectioned_lessons'] as &$uLes) {
                $res = $annotateLesson($uLes, $prodLower);
                if (!$res['has_media']) $videoPendingCount++;
                if (!$res['is_tax_mapped']) $mappingPendingLessonsCount++;
                if ($res['is_ready']) $readyLessonsCount++;
                if ($res['is_degraded']) $publishedDegradedLessonsCount++;
                $checkpointsCount += $res['chk_count'];
            }
            unset($uLes);

            $isCoursePublished = strtolower(trim((string) ($course['status'] ?? 'draft'))) === 'published';
            $pubLessonsCount = (int) ($course['published_lessons'] ?? 0);

            $course['ready_lessons_count'] = $readyLessonsCount;
            $course['video_pending_count'] = $videoPendingCount;
            $course['mapping_pending_lessons_count'] = $mappingPendingLessonsCount;
            $course['published_degraded_lessons_count'] = $publishedDegradedLessonsCount;
            $course['is_live_degraded'] = $isCoursePublished && ($pubLessonsCount === 0 || $publishedDegradedLessonsCount > 0);
            $course['checkpoints_count'] = $checkpointsCount;
            $course['unsectioned_count'] = $unsectionedCount;
        }
        unset($course);

        return $courses;
    }

    public function getCourseTreeForAdmin(int $courseId): ?array {
        $course = $this->getCourseById($courseId);
        if (!$course) {
            return null;
        }

        $courseMeta = $this->getCourseMeta($courseId);
        $courseTax = $this->resolveAcademicTaxonomy(
            null,
            null,
            !empty($courseMeta['subject_id']) ? (int) $courseMeta['subject_id'] : null
        );

        $sections = $this->getSectionsForCourse($courseId);
        $lessons = $this->getLessonsForCourse($courseId, false);

        $sectionMetaMap = $this->getSectionMetaMany(array_map(static fn($s) => (int) $s->id, $sections));
        $lessonMetaMap  = $this->getLessonMetaMany(array_map(static fn($l) => (int) $l->id, $lessons));

        $sectionsMap = [];
        foreach ($sections as $s) {
            $sArr = (array) $s;
            $sMeta = $sectionMetaMap[(int) $s->id] ?? [];
            $sTax = $this->resolveAcademicTaxonomy(
                !empty($sMeta['sub_topic_id']) ? (int) $sMeta['sub_topic_id'] : null,
                !empty($sMeta['topic_id']) ? (int) $sMeta['topic_id'] : null,
                !empty($sMeta['subject_id']) ? (int) $sMeta['subject_id'] : (!empty($courseMeta['subject_id']) ? (int) $courseMeta['subject_id'] : null)
            );
            $sArr['meta'] = $sMeta;
            $sArr['section_meta'] = $sMeta;
            $sArr['exam_stream'] = $sMeta['exam_stream'] ?? ($courseMeta['exam_stream'] ?? ($sTax['exam_scope'] ?? null));
            $sArr['class_level'] = $sMeta['class_level'] ?? ($courseMeta['class_level'] ?? ($sTax['class_level'] ?? null));
            $sArr['subject_id'] = $sTax['subject_id'] ?? ($sMeta['subject_id'] ?? ($courseMeta['subject_id'] ?? null));
            $sArr['subject_name'] = $sTax['subject_name'] ?? ($courseTax['subject_name'] ?? null);
            $sArr['topic_id'] = $sTax['topic_id'] ?? ($sMeta['topic_id'] ?? null);
            $sArr['topic_name'] = $sTax['topic_name'] ?? null;
            $sArr['sub_topic_id'] = $sTax['sub_topic_id'] ?? ($sMeta['sub_topic_id'] ?? null);
            $sArr['sub_topic_name'] = $sTax['sub_topic_name'] ?? null;
            $sArr['chapter_key'] = $sTax['chapter_key'] ?? ($sMeta['chapter_key'] ?? null);
            $sArr['taxonomy_status'] = (!empty($sArr['subject_id']) && !empty($sArr['topic_id'])) ? 'mapped' : 'mapping_pending';
            $sArr['prerequisite_lesson_id'] = $sMeta['prerequisite_lesson_id'] ?? null;
            $sArr['prerequisite_note'] = $sMeta['prerequisite_note'] ?? null;
            $sArr['lessons'] = [];
            $sectionsMap[$s->id] = $sArr;
        }

        $unsectionedLessons = [];
        foreach ($lessons as $l) {
            $lArr = (array) $l;
            $meta = $lessonMetaMap[(int) $l->id] ?? [];
            $secMeta = ($l->section_id > 0 && isset($sectionsMap[$l->section_id])) ? ($sectionsMap[$l->section_id]['meta'] ?? []) : [];

            $effSubTopicId = !empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : (!empty($secMeta['sub_topic_id']) ? (int) $secMeta['sub_topic_id'] : null);
            $effTopicId    = !empty($meta['topic_id']) ? (int) $meta['topic_id'] : (!empty($secMeta['topic_id']) ? (int) $secMeta['topic_id'] : null);
            $effSubjectId  = !empty($meta['subject_id']) ? (int) $meta['subject_id'] : (!empty($secMeta['subject_id']) ? (int) $secMeta['subject_id'] : (!empty($courseMeta['subject_id']) ? (int) $courseMeta['subject_id'] : null));

            $tax = $this->resolveAcademicTaxonomy($effSubTopicId, $effTopicId, $effSubjectId);

            $lArr['meta'] = $meta;
            $lArr['exam_stream'] = $meta['exam_stream'] ?? ($secMeta['exam_stream'] ?? ($courseMeta['exam_stream'] ?? ($tax['exam_scope'] ?? null)));
            $lArr['class_level'] = $meta['class_level'] ?? ($secMeta['class_level'] ?? ($courseMeta['class_level'] ?? ($tax['class_level'] ?? null)));
            $lArr['subject_id'] = $tax['subject_id'] ?? $effSubjectId;
            $lArr['topic_id'] = $tax['topic_id'] ?? $effTopicId;
            $lArr['sub_topic_id'] = $tax['sub_topic_id'] ?? $effSubTopicId;
            $lArr['subject_name'] = $tax['subject_name'] ?? null;
            $lArr['topic_name'] = $tax['topic_name'] ?? null;
            $lArr['sub_topic_name'] = $tax['sub_topic_name'] ?? null;
            $lArr['chapter_key'] = $tax['chapter_key'] ?? null;
            $lArr['taxonomy_status'] = (!empty($lArr['subject_id']) && !empty($lArr['topic_id'])) ? 'mapped' : 'mapping_pending';
            $lArr['linked_practice_lesson_id'] = $meta['linked_practice_lesson_id'] ?? null;
            $lArr['linked_concept_lesson_id'] = $meta['linked_concept_lesson_id'] ?? null;
            $lArr['prerequisite_lesson_id'] = $meta['prerequisite_lesson_id'] ?? ($secMeta['prerequisite_lesson_id'] ?? null);
            $lArr['prerequisite_note'] = $meta['prerequisite_note'] ?? ($secMeta['prerequisite_note'] ?? null);
            $lArr['resource_title'] = $meta['resource_title'] ?? null;
            $lArr['resource_filename'] = $meta['resource_filename'] ?? null;
            $lArr['resource_original_name'] = $meta['resource_original_name'] ?? null;
            $lArr['resource_filesize'] = $meta['resource_filesize'] ?? null;
            $lArr['has_resource'] = !empty($meta['resource_filename']) && $this->checkProtectedResourceExists((string) $meta['resource_filename']);
            $lArr['has_captions'] = !empty($meta['captions_filename']) && $this->checkProtectedSubdirFileExists('captions', (string) $meta['captions_filename']);
            $lArr['captions_filename'] = $meta['captions_filename'] ?? null;
            $lArr['captions_original_name'] = $meta['captions_original_name'] ?? null;
            $lArr['captions_label'] = $meta['captions_label'] ?? 'English';
            $lArr['visuals'] = $this->getValidatedLessonVisuals((int) $l->id, $meta);
            $lArr['visuals_count'] = count($lArr['visuals']);
            $lArr['has_visuals'] = $lArr['visuals_count'] > 0;
            $lArr['formula_chart'] = $meta['formula_chart'] ?? null;
            $lArr['has_formula_chart'] = !empty($lArr['formula_chart']) || !empty($meta['formula_cards']);
            $lArr['handbook'] = $meta['handbook'] ?? null;
            $lArr['has_handbook'] = !empty($lArr['handbook']) || !empty($lArr['has_resource']);
            $lArr['lesson_outline'] = $meta['lesson_outline'] ?? [];
            $lArr['media_exists'] = $this->checkMediaFileExists((string) $l->media_reference);
            $lArr['publication_check'] = $this->validateLessonForPublication((int) $l->id);

            if ($l->section_id > 0 && isset($sectionsMap[$l->section_id])) {
                $sectionsMap[$l->section_id]['lessons'][] = $lArr;
            } else {
                $unsectionedLessons[] = $lArr;
            }
        }

        $courseTaxStatus = !empty($courseTax['subject_name']) ? 'mapped' : 'mapping_pending';
        $effectiveSubjectName = $courseTax['subject_name'] ?? null;

        if ($courseTaxStatus === 'mapping_pending' && !empty($sectionsMap)) {
            $mappedSectionSubjects = [];
            $allSectionsMapped = true;
            foreach ($sectionsMap as $sec) {
                if (($sec['taxonomy_status'] ?? '') !== 'mapped' || empty($sec['subject_name'])) {
                    $allSectionsMapped = false;
                    break;
                }
                $mappedSectionSubjects[$sec['subject_name']] = true;
            }
            if ($allSectionsMapped && count($mappedSectionSubjects) === 1) {
                $effectiveSubjectName = array_key_first($mappedSectionSubjects);
                $courseTaxStatus = 'mapped';
            }
        }

        $res = (array) $course;
        $res['meta'] = $courseMeta;
        $res['course_meta'] = $courseMeta;
        $res['exam_stream'] = $courseMeta['exam_stream'] ?? null;
        $res['class_level'] = $courseMeta['class_level'] ?? null;
        $res['subject_id'] = $courseTax['subject_id'] ?? ($courseMeta['subject_id'] ?? null);
        $res['subject_name'] = $effectiveSubjectName;
        $res['taxonomy_status'] = $courseTaxStatus;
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

        $fixtureClause = $includeFixtures ? "" : self::studentVisibleCourseSqlFilter();
        $this->wpdb->last_error = '';
        $publishedCourses = $this->wpdb->get_results(
            "SELECT * FROM {$this->tableCourses} WHERE status = 'published'{$fixtureClause} ORDER BY sort_order ASC, id ASC"
        ) ?: [];
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error loading published courses: ' . $this->wpdb->last_error);
        }
        if (!$includeFixtures) {
            $publishedCourses = array_values(array_filter(
                $publishedCourses,
                static fn($c) => !self::isFixtureLikeCourseRow((array) $c)
            ));
        }

        $courseMetaMap = $this->getCourseMetaMany(array_map(static fn($c) => (int) $c->id, $publishedCourses));

        $accessible = [];
        foreach ($publishedCourses as $c) {
            // Strictly check active entitlement on product_code
            if (!$this->entitlementRepo->hasAccess($studentId, $c->product_code)) {
                $isTrialActive = function_exists('cnm_evaluate_subtool_access')
                    && cnm_evaluate_subtool_access($studentId, 'reconnect', 'reconnect_starter', false)['allowed'];
                if (!$isTrialActive) {
                    continue; // Unentitled: excluded completely
                }
            }

            // Calculate student progress across published lessons
            $totalPublished = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->tableLessons} WHERE course_id = %d AND status = 'published'",
                $c->id
            ));
            if (!empty($this->wpdb->last_error)) {
                throw new \RuntimeException('Database error counting published lessons: ' . $this->wpdb->last_error);
            }

            $completedCount = 0;
            $viewedCount = 0;
            $lastAccessedLessonId = null;
            $lastAccessedLessonData = null;

            if ($totalPublished > 0) {
                $completedCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT COUNT(*) FROM {$this->tableProgress} p
                     JOIN {$this->tableLessons} l ON p.lesson_id = l.id
                     WHERE p.student_id = %d AND p.course_id = %d AND p.is_completed = 1 AND l.status = 'published'",
                    $studentId,
                    $c->id
                ));
                if (!empty($this->wpdb->last_error)) {
                    throw new \RuntimeException('Database error counting completed lessons: ' . $this->wpdb->last_error);
                }

                $viewedCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT COUNT(*) FROM {$this->tableProgress} p
                     JOIN {$this->tableLessons} l ON p.lesson_id = l.id
                     WHERE p.student_id = %d AND p.course_id = %d AND (p.watched_seconds > 0 OR p.is_completed = 1 OR p.last_position_seconds > 0) AND l.status = 'published'",
                    $studentId,
                    $c->id
                ));
                if (!empty($this->wpdb->last_error)) {
                    throw new \RuntimeException('Database error counting viewed lessons: ' . $this->wpdb->last_error);
                }

                $lastProgRow = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT p.lesson_id, p.last_position_seconds, p.watched_seconds, p.is_completed, p.last_played_at,
                            l.title as lesson_title, l.duration_seconds, l.section_id
                     FROM {$this->tableProgress} p
                     JOIN {$this->tableLessons} l ON p.lesson_id = l.id
                     WHERE p.student_id = %d AND p.course_id = %d AND l.status = 'published'
                     ORDER BY p.last_played_at DESC LIMIT 1",
                    $studentId,
                    $c->id
                ), ARRAY_A);
                if (!empty($this->wpdb->last_error)) {
                    throw new \RuntimeException('Database error fetching last progress row: ' . $this->wpdb->last_error);
                }

                if ($lastProgRow) {
                    $lastAccessedLessonId = (int) $lastProgRow['lesson_id'];
                    $secTitle = null;
                    if (!empty($lastProgRow['section_id'])) {
                        $secObj = $this->getSectionById((int) $lastProgRow['section_id']);
                        $secTitle = $secObj ? (string) $secObj->title : null;
                    }
                    $lastAccessedLessonData = [
                        'id'                      => (int) $lastProgRow['lesson_id'],
                        'title'                   => (string) $lastProgRow['lesson_title'],
                        'section_id'              => (int) ($lastProgRow['section_id'] ?? 0),
                        'section_title'           => $secTitle,
                        'last_position_seconds'   => (int) ($lastProgRow['last_position_seconds'] ?? 0),
                        'resume_position_seconds' => (int) ($lastProgRow['last_position_seconds'] ?? 0),
                        'duration_seconds'        => (int) ($lastProgRow['duration_seconds'] ?? 0),
                        'watched_seconds'         => (float) ($lastProgRow['watched_seconds'] ?? 0),
                        'is_completed'            => !empty($lastProgRow['is_completed']),
                        'last_played_at'          => $lastProgRow['last_played_at'] ?? null,
                    ];
                }
            }

            $progressPct = ($totalPublished > 0) ? round(($completedCount / $totalPublished) * 100, 1) : 0.0;

            $courseMeta = $courseMetaMap[(int) $c->id] ?? [];
            $courseTax = $this->resolveAcademicTaxonomy(
                null,
                null,
                !empty($courseMeta['subject_id']) ? (int) $courseMeta['subject_id'] : null
            );

            $cArr = (array) $c;
            $cArr['total_lessons'] = $totalPublished;
            $cArr['completed_lessons'] = $completedCount;
            $cArr['viewed_lessons'] = $viewedCount;
            $cArr['progress_percent'] = $progressPct;
            $cArr['last_accessed_lesson_id'] = $lastAccessedLessonId;
            $cArr['last_accessed_lesson'] = $lastAccessedLessonData;
            $cArr['exam_stream'] = $courseMeta['exam_stream'] ?? null;
            $cArr['class_level'] = $courseMeta['class_level'] ?? null;
            $cArr['subject_id'] = $courseTax['subject_id'] ?? ($courseMeta['subject_id'] ?? null);
            $cArr['subject_name'] = $courseTax['subject_name'] ?? null;
            $cArr['taxonomy_status'] = !empty($courseTax['subject_name']) ? 'mapped' : 'mapping_pending';

            $accessible[] = $cArr;
        }

        return $accessible;
    }

    /**
     * Get published course outline for an entitled student (or draft preview for an admin).
     * Draft lessons and unentitled courses return null unless $allowAdminPreview is true.
     */
    public function getCourseForStudent(int $courseId, int $studentId, bool $allowAdminPreview = false): ?array {
        if ($courseId <= 0 || ($studentId <= 0 && !$allowAdminPreview)) {
            return null;
        }

        $course = $this->getCourseById($courseId);
        if (!$course || ($course->status !== 'published' && !$allowAdminPreview)) {
            return null; // Non-existent or draft
        }

        if (!$allowAdminPreview && !$this->entitlementRepo->hasAccess($studentId, $course->product_code)) {
            return null; // Unentitled: fails closed
        }

        $courseMeta = $this->getCourseMeta($courseId);
        $courseTax = $this->resolveAcademicTaxonomy(
            null,
            null,
            !empty($courseMeta['subject_id']) ? (int) $courseMeta['subject_id'] : null
        );

        $sections = $this->getSectionsForCourse($courseId);
        $lessons = $this->getLessonsForCourse($courseId, !$allowAdminPreview); // Published only unless admin preview!
        $lessonMetaMapInitial = $this->getLessonMetaMany(array_map(static fn($l) => (int) $l->id, $lessons));

        $totalCanonicalLessons = count($lessons);
        $hiddenPlaceholderCount = 0;
        $realHdVideosCount = 0;
        $isPlaceholderFn = static function ($lessonObj) use ($lessonMetaMapInitial): bool {
            $lMeta = $lessonMetaMapInitial[(int) ($lessonObj->id ?? 0)] ?? [];
            $resPath = trim((string) ($lMeta['resource_path'] ?? ($lessonObj->resource_path ?? '')));
            $mediaRef = trim((string) ($lessonObj->media_reference ?? ''));
            $isPlaceholderMedia = ($mediaRef === '')
                || stripos($mediaRef, 'sample_lecture.mp4') !== false
                || stripos($mediaRef, 'local_fixture') !== false;
            return ($resPath === '' && $isPlaceholderMedia);
        };
        $readyCount = 0;
        foreach ($lessons as $lCheck) {
            if (!$isPlaceholderFn($lCheck)) {
                $readyCount++;
            }
            $mRef = trim((string) ($lCheck->media_reference ?? ''));
            if ($mRef !== '' && stripos($mRef, 'sample_lecture.mp4') === false && stripos($mRef, 'local_fixture') === false) {
                $realHdVideosCount++;
            }
        }
        $isCanonicalPilotCourse = in_array($courseId, [1907, 1908, 1909, 1910], true);
        if (!$allowAdminPreview && ($isCanonicalPilotCourse || $readyCount > 0)) {
            $filteredLessons = [];
            foreach ($lessons as $lCand) {
                if ($isPlaceholderFn($lCand)) {
                    $hiddenPlaceholderCount++;
                    continue;
                }
                $filteredLessons[] = $lCand;
            }
            $lessons = $filteredLessons;
        }

        // Fetch student's progress on these lessons with immediate query error detection
        $this->wpdb->last_error = '';
        $progressRows = [];
        $progressStatus = 'ok';
        if ($studentId > 0) {
            $progResults = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT lesson_id, last_position_seconds, watched_seconds, duration_seconds, progress_percent, is_completed, completed_at
                 FROM {$this->tableProgress} WHERE student_id = %d AND course_id = %d",
                $studentId,
                $courseId
            ), OBJECT_K);
            if (!empty($this->wpdb->last_error)) {
                $progressStatus = 'unavailable';
                $progressRows = [];
            } else {
                $progressRows = $progResults ?: [];
            }
        }

        // Fetch student's self-ratings from rank_snapshot universal tool state if available
        $studentRatings = $this->getStudentRankSnapshotRatings($studentId);

        $sectionMetaMap = $this->getSectionMetaMany(array_map(static fn($s) => (int) $s->id, $sections));
        $lessonMetaMap  = $this->getLessonMetaMany(array_map(static fn($l) => (int) $l->id, $lessons));

        $sectionsMap = [];
        foreach ($sections as $s) {
            $sMeta = $sectionMetaMap[(int) $s->id] ?? [];
            $sTax = $this->resolveAcademicTaxonomy(
                !empty($sMeta['sub_topic_id']) ? (int) $sMeta['sub_topic_id'] : null,
                !empty($sMeta['topic_id']) ? (int) $sMeta['topic_id'] : null,
                !empty($sMeta['subject_id']) ? (int) $sMeta['subject_id'] : (!empty($courseMeta['subject_id']) ? (int) $courseMeta['subject_id'] : null)
            );
            $sArr = (array) $s;
            $sArr['exam_stream'] = $sMeta['exam_stream'] ?? ($courseMeta['exam_stream'] ?? ($sTax['exam_scope'] ?? null));
            $sArr['class_level'] = $sMeta['class_level'] ?? ($courseMeta['class_level'] ?? ($sTax['class_level'] ?? null));
            $sArr['subject_id'] = $sTax['subject_id'] ?? ($sMeta['subject_id'] ?? ($courseMeta['subject_id'] ?? null));
            $sArr['subject_name'] = $sTax['subject_name'] ?? ($courseTax['subject_name'] ?? null);
            $sArr['topic_id'] = $sTax['topic_id'] ?? ($sMeta['topic_id'] ?? null);
            $sArr['topic_name'] = $sTax['topic_name'] ?? null;
            $sArr['sub_topic_id'] = $sTax['sub_topic_id'] ?? ($sMeta['sub_topic_id'] ?? null);
            $sArr['sub_topic_name'] = $sTax['sub_topic_name'] ?? null;
            $sArr['chapter_key'] = $sTax['chapter_key'] ?? ($sMeta['chapter_key'] ?? null);
            $sArr['taxonomy_status'] = (!empty($sArr['subject_id']) && !empty($sArr['topic_id'])) ? 'mapped' : 'mapping_pending';
            $sArr['prerequisite_lesson_id'] = $sMeta['prerequisite_lesson_id'] ?? null;
            $sArr['prerequisite_note'] = $sMeta['prerequisite_note'] ?? null;
            $sArr['prerequisite_lesson'] = !empty($sMeta['prerequisite_lesson_id'])
                ? $this->getLessonSummaryForStudent((int) $sMeta['prerequisite_lesson_id'], $studentId, $allowAdminPreview)
                : null;
            $sArr['self_rating'] = $this->resolveChapterSelfRating($studentRatings, $sArr['chapter_key'] ?? null, $sArr['topic_name'] ?? (string) $s->title);
            $sArr['lessons'] = [];
            $sectionsMap[$s->id] = $sArr;
        }

        $unsectionedLessons = [];
        $totalPublished = count($lessons);
        $completedLessons = 0;
        $viewedLessons = 0;

        foreach ($lessons as $l) {
            $lArr = (array) $l;
            // Hide internal media references if not requesting playback session
            unset($lArr['media_reference']);

            $prog = $progressRows[$l->id] ?? null;
            $watchedSec = $prog ? (float) ($prog->watched_seconds ?? 0.0) : 0.0;
            $lastPosSec = $prog ? (int) $prog->last_position_seconds : 0;
            $isComp = $prog ? (bool) $prog->is_completed : false;
            // A seek position alone is not viewed coverage; viewing requires genuine watched time or confirmed completion
            $isViewed = ($isComp || $watchedSec > 0);

            $lArr['is_completed'] = $isComp;
            $lArr['is_viewed'] = $isViewed;
            $lArr['watched_seconds'] = $watchedSec;
            $lArr['last_position_seconds'] = $lastPosSec;
            $lArr['resume_position_seconds'] = $lastPosSec;
            $lArr['progress_percent'] = $prog ? (float) $prog->progress_percent : 0.00;

            $meta = $lessonMetaMap[(int) $l->id] ?? [];
            $lArr['has_resource'] = !empty($meta['resource_filename']) && $this->checkProtectedResourceExists((string) $meta['resource_filename']);
            $lArr['resource_title'] = $meta['resource_title'] ?? null;
            $lArr['has_visuals'] = !empty($this->getValidatedLessonVisuals((int) $l->id, $meta));
            $lArr['has_formula_chart'] = !empty($meta['formula_chart']);
            $lArr['has_handbook'] = !empty($meta['handbook']) || $lArr['has_resource'];
            $lArr['has_exploration'] = ($this->getValidatedLessonExplorationConfig((int) $l->id, $meta, $allowAdminPreview) !== null);
            $lArr['is_chapter_check'] = !empty($meta['is_chapter_check']);
            $lArr['prerequisite_lesson_id'] = $meta['prerequisite_lesson_id'] ?? null;
            $lArr['prerequisite_note'] = $meta['prerequisite_note'] ?? null;
            if (!empty($lArr['prerequisite_lesson_id'])) {
                $lArr['prerequisite_lesson'] = $this->getLessonSummaryForStudent((int) $lArr['prerequisite_lesson_id'], $studentId, $allowAdminPreview);
            }

            $firstAttemptCheck = $this->getLessonFirstAttemptSummary((int) $l->id, $studentId, $allowAdminPreview);
            $lArr['first_attempt_check'] = $firstAttemptCheck;

            if ($isComp) {
                $completedLessons++;
            }
            if ($isViewed) {
                $viewedLessons++;
            }

            if ($l->section_id > 0 && isset($sectionsMap[$l->section_id])) {
                $sectionsMap[$l->section_id]['lessons'][] = $lArr;
            } else {
                $unsectionedLessons[] = $lArr;
            }
        }

        // Compute per-section viewing, lesson first-attempt check rollups, and separate chapter check summary
        foreach ($sectionsMap as &$secData) {
            $secLessons = $secData['lessons'] ?? [];
            $secViewed = 0;
            $secCheckCorrect = 0;
            $secCheckTotal = 0;
            $secCheckAttempted = 0;
            $secCheckpointsCount = 0;
            $secChecksUnavailable = false;
            foreach ($secLessons as $sl) {
                if (!empty($sl['is_viewed'])) {
                    $secViewed++;
                }
                $fac = $sl['first_attempt_check'] ?? null;
                if ($fac) {
                    if (($fac['status'] ?? 'ok') === 'unavailable') {
                        $secChecksUnavailable = true;
                    } elseif (!empty($fac['has_checkpoint'])) {
                        $secCheckpointsCount++;
                        if (!empty($fac['attempted'])) {
                            $secCheckAttempted++;
                            $secCheckCorrect += (int) ($fac['correct_count'] ?? 0);
                            $secCheckTotal += (int) ($fac['total_questions'] ?? 0);
                        }
                    }
                }
            }
            $secData['total_lessons'] = count($secLessons);
            $secData['viewed_lessons_count'] = $secViewed;
            $secData['progress_status'] = $progressStatus;
            $secData['first_attempt_checks'] = [
                'status'            => $secChecksUnavailable ? 'unavailable' : 'ok',
                'checkpoints_count' => $secCheckpointsCount,
                'attempted_count'   => $secCheckAttempted,
                'attempted'         => $secCheckAttempted,
                'correct_questions' => $secCheckCorrect,
                'correct'           => $secCheckCorrect,
                'total_questions'   => $secCheckTotal,
            ];
            $secMetaForCheck = $sectionMetaMap[(int) $secData['id']] ?? $this->getSectionMeta((int) $secData['id']);
            $secData['chapter_check'] = $this->getSectionChapterCheckSummary(
                (int) $secData['id'],
                $secMetaForCheck,
                $secLessons,
                $studentId,
                $allowAdminPreview
            );
        }
        unset($secData);

        $filteredSections = array_values($sectionsMap);
        if ($hiddenPlaceholderCount > 0) {
            $filteredSections = array_values(array_filter($filteredSections, static function ($sec) {
                return !empty($sec['lessons']);
            }));
        }

        $res = (array) $course;
        $res['is_admin_preview'] = $allowAdminPreview;
        $res['exam_stream'] = $courseMeta['exam_stream'] ?? null;
        $res['class_level'] = $courseMeta['class_level'] ?? null;
        $res['subject_id'] = $courseTax['subject_id'] ?? ($courseMeta['subject_id'] ?? null);
        $res['subject_name'] = $courseTax['subject_name'] ?? null;
        $res['taxonomy_status'] = !empty($courseTax['subject_name']) ? 'mapped' : 'mapping_pending';
        $res['sections'] = $filteredSections;
        $res['unsectioned_lessons'] = $unsectionedLessons;
        $res['total_lessons'] = $totalPublished;
        $res['completed_lessons'] = $completedLessons;
        $res['viewed_lessons'] = $viewedLessons;
        $res['progress_status'] = $progressStatus;
        $res['overall_progress_percent'] = ($totalPublished > 0) ? round(($completedLessons / $totalPublished) * 100, 1) : 0.0;
        $res['hidden_placeholder_count'] = $hiddenPlaceholderCount;
        $res['ready_lessons_count'] = $totalPublished;
        $res['total_canonical_lessons'] = $totalCanonicalLessons;
        $res['real_hd_videos_count'] = $realHdVideosCount;

        return $res;
    }

    /**
     * Get published lesson for an entitled student with sequential navigation (or draft preview for an admin).
     * Draft lessons or unentitled courses return null unless $allowAdminPreview is true.
     */
    public function getLessonForStudent(int $lessonId, int $studentId, bool $allowAdminPreview = false): ?array {
        if ($lessonId <= 0 || ($studentId <= 0 && !$allowAdminPreview)) {
            return null;
        }

        $lesson = $this->getLessonById($lessonId);
        if (!$lesson || ($lesson->status !== 'published' && !$allowAdminPreview)) {
            return null; // Draft or non-existent
        }

        $course = $this->getCourseById((int) $lesson->course_id);
        if (!$course || ($course->status !== 'published' && !$allowAdminPreview)) {
            return null; // Course not published
        }

        if (!$allowAdminPreview && !$this->entitlementRepo->hasAccess($studentId, $course->product_code)) {
            $isStarterTrial = function_exists('cnm_evaluate_subtool_access')
                && cnm_evaluate_subtool_access($studentId, 'reconnect', 'reconnect_starter', false)['allowed']
                && \CNM\Dashboard\Services\Commerce\StudentTrialService::isStarterReconnectLesson((int) $course->id, $lessonId);
            if (!$isStarterTrial) {
                return null; // Entitlement denied
            }
        }

        // Fetch ordered lessons in this course to compute previous/next navigation and chapter outline
        $statusClause = $allowAdminPreview ? "" : " AND status = 'published'";
        $this->wpdb->last_error = '';
        $allLessons = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id, section_id, title, slug, duration_seconds, sort_order, status FROM {$this->tableLessons}
             WHERE course_id = %d{$statusClause}
             ORDER BY sort_order ASC, id ASC",
            $lesson->course_id
        )) ?: [];
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error reading course lessons.');
        }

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
        $this->wpdb->last_error = '';
        $prog = ($studentId > 0) ? $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableProgress} WHERE student_id = %d AND lesson_id = %d LIMIT 1",
            $studentId,
            $lessonId
        )) : null;
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error reading lesson progress.');
        }

        // Fetch progress for all lessons in course for the chapter outline
        $this->wpdb->last_error = '';
        $courseProgMap = ($studentId > 0) ? ($this->wpdb->get_results($this->wpdb->prepare(
            "SELECT lesson_id, last_position_seconds, watched_seconds, is_completed FROM {$this->tableProgress} WHERE student_id = %d AND course_id = %d",
            $studentId,
            $lesson->course_id
        ), OBJECT_K) ?: []) : [];
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error reading course progress.');
        }

        // Section / Chapter details
        $sectionId = (int) ($lesson->section_id ?? 0);
        $sectionObj = $sectionId > 0 ? $this->getSectionById($sectionId) : null;
        $sectionMeta = $sectionId > 0 ? $this->getSectionMeta($sectionId) : [];
        $courseMeta = $this->getCourseMeta((int) $course->id);

        $sectionLessons = [];
        foreach ($allLessons as $al) {
            if ($sectionId > 0 && (int) $al->section_id !== $sectionId) {
                continue;
            }
            $alProg = $courseProgMap[$al->id] ?? null;
            $alWatched = $alProg ? (float) ($alProg->watched_seconds ?? 0.0) : 0.0;
            $alLastPos = $alProg ? (int) ($alProg->last_position_seconds ?? 0) : 0;
            $alComp = $alProg ? (bool) $alProg->is_completed : false;
            $sectionLessons[] = [
                'id'                    => (int) $al->id,
                'title'                 => (string) $al->title,
                'slug'                  => (string) $al->slug,
                'duration_seconds'      => (int) $al->duration_seconds,
                'status'                => (string) $al->status,
                'is_current'            => ((int) $al->id === (int) $lesson->id),
                'is_completed'          => $alComp,
                'is_viewed'             => ($alComp || $alWatched > 0 || $alLastPos > 0),
                'last_position_seconds' => $alLastPos,
                'watched_seconds'       => $alWatched,
            ];
        }

        // Determine effective completion threshold percentage
        $effectiveThreshold = ($lesson->completion_threshold_pct > 0)
            ? (int) $lesson->completion_threshold_pct
            : (int) $course->completion_threshold_pct;

        $res = (array) $lesson;
        $rawMediaRef = (string) ($lesson->media_reference ?? '');
        $mediaAvailable = $this->checkMediaFileExists($rawMediaRef)
            || str_contains($rawMediaRef, '://');
        $res['is_sample_placeholder_video'] = (
            $rawMediaRef !== ''
            && (basename($rawMediaRef) === 'sample_lecture.mp4' || str_contains(strtolower($rawMediaRef), 'sample_lecture'))
        );
        // Do not expose raw media reference directly in metadata payload
        unset($res['media_reference']);

        $res['is_admin_preview'] = $allowAdminPreview;
        $res['media_available'] = $mediaAvailable;
        $res['course_title'] = $course->title;
        $res['course_slug'] = $course->slug;
        $res['section_id'] = $sectionId;
        $res['section_title'] = $sectionObj ? (string) $sectionObj->title : (string) $course->title;
        $res['section_description'] = $sectionObj ? (string) ($sectionObj->description ?? '') : (string) ($course->description ?? '');
        $res['section_lessons'] = $sectionLessons;
        // Program identity comes from the course (RECONNECT / REINFORCE ...), so the workspace labels itself truthfully.
        $res['product_code'] = (string) $course->product_code;
        $res['effective_completion_threshold_pct'] = $effectiveThreshold;
        $res['previous_lesson'] = $prevLesson;
        $res['next_lesson'] = $nextLesson;
        $durInfo = $this->resolveAuthoritativeLessonDuration($lesson);
        $configuredDur = (int) ($durInfo['configured_duration'] ?? (int) $lesson->duration_seconds);
        $authDur = (int) ($durInfo['effective_duration'] ?? 0);

        $progWatchedSec = $prog ? (float) ($prog->watched_seconds ?? 0) : 0.0;
        $progDur = $authDur;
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

        $clampCeiling = ($progDur > 0) ? $progDur : $configuredDur;
        $rawLastPos = $prog ? max(0, (int) $prog->last_position_seconds) : 0;
        $clampedLastPos = ($clampCeiling > 0) ? min($rawLastPos, $clampCeiling) : $rawLastPos;
        $rawFurthestPos = $prog ? max(0, (int) $prog->furthest_position_seconds) : 0;
        $clampedFurthestPos = ($clampCeiling > 0) ? min($rawFurthestPos, $clampCeiling) : $rawFurthestPos;
        $watchedIntervals = $prog ? $this->decodeProgressIntervals($prog->watched_intervals ?? null) : [];

        $res['progress'] = [
            'last_position_seconds'     => $clampedLastPos,
            'resume_position_seconds'   => $clampedLastPos,
            'furthest_position_seconds' => $clampedFurthestPos,
            'duration_seconds'          => $progDur,
            'watched_seconds'           => $progWatchedSec,
            'watched_intervals'         => $watchedIntervals,
            'coverage_percent'          => $coveragePct,
            'duration_discrepancy'      => $durInfo['discrepancy'],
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
        $res['last_position_seconds']          = $clampedLastPos;
        $res['resume_position_seconds']        = $clampedLastPos;
        $res['furthest_position_seconds']      = $clampedFurthestPos;
        $res['configured_duration_seconds']    = $configuredDur;
        $res['authoritative_duration_seconds'] = $progDur;
        $res['duration_discrepancy']           = $durInfo['discrepancy'];
        $res['duration_seconds']               = ($progDur > 0) ? $progDur : $configuredDur;

        // Academic taxonomy and cross-program navigation metadata
        $meta = $this->getLessonMeta($lessonId);
        $effSubTopicId = !empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : (!empty($sectionMeta['sub_topic_id']) ? (int) $sectionMeta['sub_topic_id'] : null);
        $effTopicId    = !empty($meta['topic_id']) ? (int) $meta['topic_id'] : (!empty($sectionMeta['topic_id']) ? (int) $sectionMeta['topic_id'] : null);
        $effSubjectId  = !empty($meta['subject_id']) ? (int) $meta['subject_id'] : (!empty($sectionMeta['subject_id']) ? (int) $sectionMeta['subject_id'] : (!empty($courseMeta['subject_id']) ? (int) $courseMeta['subject_id'] : null));

        $tax = $this->resolveAcademicTaxonomy($effSubTopicId, $effTopicId, $effSubjectId);

        $res['subject_id'] = $tax['subject_id'] ?? $effSubjectId;
        $res['subject_name'] = $tax['subject_name'] ?? null;
        $res['taxonomy_status'] = !empty($tax['subject_name']) ? 'mapped' : 'mapping_pending';
        $res['topic_id'] = $tax['topic_id'] ?? $effTopicId;
        $res['topic_name'] = $tax['topic_name'] ?? ($sectionObj ? (string) $sectionObj->title : null);
        $res['sub_topic_id'] = $tax['sub_topic_id'] ?? $effSubTopicId;
        $res['sub_topic_name'] = $tax['sub_topic_name'] ?? null;
        $res['chapter_key'] = $tax['chapter_key'] ?? null;
        $res['exam_stream'] = $meta['exam_stream'] ?? ($sectionMeta['exam_stream'] ?? ($courseMeta['exam_stream'] ?? ($tax['exam_scope'] ?? null)));
        $res['class_level'] = $meta['class_level'] ?? ($sectionMeta['class_level'] ?? ($courseMeta['class_level'] ?? ($tax['class_level'] ?? null)));
        $res['taxonomy_status'] = (!empty($res['subject_id']) && !empty($res['topic_id'])) ? 'mapped' : 'mapping_pending';
        $res['mapping_pending'] = ($res['taxonomy_status'] === 'mapping_pending');

        $res['linked_practice_lesson_id'] = $meta['linked_practice_lesson_id'] ?? null;
        $res['linked_concept_lesson_id']  = $meta['linked_concept_lesson_id'] ?? null;

        $productCodeLower = strtolower((string) ($course->product_code ?? ''));
        if ($productCodeLower === 'reconnect') {
            $handoff = $this->resolveCanonicalLinkedPracticeForStudent($lessonId, $studentId, $allowAdminPreview);
            $res['practice_handoff'] = $handoff;
            $res['linked_practice_lesson'] = $handoff['lesson'];
            $res['linked_concept_lesson'] = null;
        } elseif ($productCodeLower === 'reinforce') {
            $res['practice_handoff'] = [
                'status'       => 'not_applicable',
                'reason'       => 'reinforce_lesson',
                'link_source'  => 'none',
                'is_entitled'  => false,
                'is_published' => false,
                'lesson'       => null,
            ];
            $res['linked_practice_lesson'] = null;

            $linkedConcept = null;
            if (!empty($res['linked_concept_lesson_id'])) {
                $linkedConcept = $this->getLessonSummaryForStudent((int) $res['linked_concept_lesson_id'], $studentId, $allowAdminPreview);
            } elseif ($effSubTopicId > 0) {
                $subLessons = $this->getLessonsBySubTopic($effSubTopicId);
                foreach ($subLessons as $candRow) {
                    $candId = (int) ($candRow['id'] ?? 0);
                    if ($candId <= 0 || $candId === $lessonId) continue;
                    $candCourse = $this->getCourseById((int) $candRow['course_id']);
                    if (!$candCourse || ($candCourse->status !== 'published' && !$allowAdminPreview)) continue;
                    if (strtolower((string) $candCourse->product_code) === 'reconnect') {
                        $linkedConcept = $this->getLessonSummaryForStudent($candId, $studentId, $allowAdminPreview);
                        break;
                    }
                }
            }
            $res['linked_concept_lesson'] = ($linkedConcept && !empty($linkedConcept['is_accessible'])) ? $linkedConcept : null;
        } else {
            $res['practice_handoff'] = null;
            if (!empty($res['linked_practice_lesson_id'])) {
                $res['linked_practice_lesson'] = $this->getLessonSummaryForStudent((int) $res['linked_practice_lesson_id'], $studentId, $allowAdminPreview);
            }
            if (!empty($res['linked_concept_lesson_id'])) {
                $res['linked_concept_lesson'] = $this->getLessonSummaryForStudent((int) $res['linked_concept_lesson_id'], $studentId, $allowAdminPreview);
            }
        }

        // Named prerequisite (lesson-level or chapter-level)
        $prereqLessonId = !empty($meta['prerequisite_lesson_id'])
            ? (int) $meta['prerequisite_lesson_id']
            : (!empty($sectionMeta['prerequisite_lesson_id']) ? (int) $sectionMeta['prerequisite_lesson_id'] : 0);
        $res['prerequisite_note'] = $meta['prerequisite_note'] ?? ($sectionMeta['prerequisite_note'] ?? null);
        $res['prerequisite_lesson'] = ($prereqLessonId > 0)
            ? $this->getLessonSummaryForStudent($prereqLessonId, $studentId, $allowAdminPreview)
            : null;

        // Protected PDF resource (verified on disk with real filesize)
        $hasPdfMeta = !empty($meta['resource_filename']);
        $hasValidPdf = $hasPdfMeta && $this->checkProtectedResourceExists((string) $meta['resource_filename']);
        $previewQuery = $allowAdminPreview ? '?preview=1' : '';
        $downloadQuery = $allowAdminPreview ? '?download=1&preview=1' : '?download=1';
        $res['resource_filename']      = $hasValidPdf ? $meta['resource_filename'] : null;
        $res['resource_title']         = $hasValidPdf ? ($meta['resource_title'] ?? null) : null;
        $res['resource_original_name'] = $hasValidPdf ? ($meta['resource_original_name'] ?? null) : null;
        $res['resource_filesize']      = $hasValidPdf ? (int) ($meta['resource_filesize'] ?? 0) : null;
        $res['resource_url']           = $hasValidPdf ? site_url('/dashboard/courses/lesson/' . $lessonId . '/resource' . $previewQuery) : null;
        $res['resource_download_url']  = $hasValidPdf ? site_url('/dashboard/courses/lesson/' . $lessonId . '/resource' . $downloadQuery) : null;
        $res['pdf_status']             = !$hasPdfMeta ? 'none' : ($hasValidPdf ? 'ok' : 'unavailable');
        $res['pdf_expected_title']     = $hasPdfMeta ? ($meta['resource_title'] ?? 'Supplement PDF') : null;

        // WebVTT Captions (verified on disk)
        $hasCaptionsMeta = !empty($meta['captions_filename']);
        $hasValidCaptions = $hasCaptionsMeta && $this->checkProtectedSubdirFileExists('captions', (string) $meta['captions_filename']);
        $res['captions_url']     = $hasValidCaptions ? site_url('/dashboard/courses/lesson/' . $lessonId . '/captions.vtt' . $previewQuery) : null;
        $res['captions_label']   = $hasValidCaptions ? ($meta['captions_label'] ?? 'English') : null;
        $res['captions_srclang'] = $hasValidCaptions ? ($meta['captions_srclang'] ?? 'en') : null;
        $res['captions_status']  = !$hasCaptionsMeta ? 'none' : ($hasValidCaptions ? 'ok' : 'unavailable');

        // Supplement views: Lesson Outline, Concept Visuals, Formula Chart, and Handbook
        $rawOutline = !empty($meta['lesson_outline']) && is_array($meta['lesson_outline']) ? $meta['lesson_outline'] : [];
        $res['lesson_outline']       = $this->sanitizeLessonOutline($rawOutline, (int) $lesson->duration_seconds);
        $rawVisuals                  = isset($meta['visuals']) && is_array($meta['visuals']) ? $meta['visuals'] : [];
        $res['visuals']              = $this->getValidatedLessonVisuals($lessonId, $meta, $allowAdminPreview);
        $res['unavailable_visuals']  = $this->getUnavailableLessonVisuals($lessonId, $meta);
        $res['visuals_status']       = empty($rawVisuals) ? 'none' : (!empty($res['visuals']) ? 'ok' : 'unavailable');
        $rawFormulaChart             = isset($meta['formula_chart']) && is_array($meta['formula_chart']) ? $meta['formula_chart'] : null;
        $fcFormulas                  = $rawFormulaChart ? ($rawFormulaChart['formulas'] ?? ($rawFormulaChart['entries'] ?? [])) : [];
        $res['formula_chart']        = ($rawFormulaChart && !empty($fcFormulas) && empty($rawFormulaChart['unavailable'])) ? $rawFormulaChart : null;
        $res['formula_chart_status'] = !$rawFormulaChart ? 'none' : (!empty($res['formula_chart']) ? 'ok' : 'unavailable');
        $res['handbook']             = $this->buildLessonHandbookPayload($lessonId, $meta, $hasValidPdf, $allowAdminPreview);
        $rawHandbook                 = isset($meta['handbook']) && is_array($meta['handbook']) ? $meta['handbook'] : null;
        $hbSections                  = ($rawHandbook && !empty($rawHandbook['sections']) && is_array($rawHandbook['sections'])) ? $rawHandbook['sections'] : [];
        $res['handbook_status']      = (!empty($hbSections) || $hasValidPdf) ? 'ok' : (($rawHandbook !== null || $hasPdfMeta) ? 'unavailable' : 'none');
        $res['exploration_config']   = $this->getValidatedLessonExplorationConfig($lessonId, $meta, $allowAdminPreview);
        $res['exploration']          = $res['exploration_config'];
        $res['has_exploration']      = ($res['exploration_config'] !== null);
        $res['is_chapter_check']     = !empty($meta['is_chapter_check']);
        $res['actual_media_duration_seconds'] = $this->probeLocalMediaDurationSeconds((string) ($lesson->media_reference ?? ''));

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

        $saved = $this->entityMetaRepo->set('lesson', $lessonId, $meta);
        if (!$saved) {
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
        return $this->entityMetaRepo->get('lesson', $lessonId, []);
    }

    /**
     * Batch-fetch lesson metadata for multiple lesson IDs in a single query.
     *
     * @param array<int|string> $lessonIds
     * @return array<int, array<string, mixed>>
     */
    public function getLessonMetaMany(array $lessonIds): array {
        return $this->entityMetaRepo->getMany('lesson', $lessonIds);
    }

    public function getCourseMeta(int $courseId): array {
        if ($courseId <= 0) {
            return [];
        }
        return $this->entityMetaRepo->get('course', $courseId, []);
    }

    /**
     * Batch-fetch course metadata for multiple course IDs in a single query.
     *
     * @param array<int|string> $courseIds
     * @return array<int, array<string, mixed>>
     */
    public function getCourseMetaMany(array $courseIds): array {
        return $this->entityMetaRepo->getMany('course', $courseIds);
    }

    public function saveCourseMeta(int $courseId, array $meta): bool {
        if ($courseId <= 0) {
            return false;
        }
        return $this->entityMetaRepo->set('course', $courseId, $meta);
    }

    public function getSectionMeta(int $sectionId): array {
        if ($sectionId <= 0) {
            return [];
        }
        return $this->entityMetaRepo->get('section', $sectionId, []);
    }

    /**
     * Batch-fetch section metadata for multiple section IDs in a single query.
     *
     * @param array<int|string> $sectionIds
     * @return array<int, array<string, mixed>>
     */
    public function getSectionMetaMany(array $sectionIds): array {
        return $this->entityMetaRepo->getMany('section', $sectionIds);
    }

    public function saveSectionMeta(int $sectionId, array $meta): bool {
        if ($sectionId <= 0) {
            return false;
        }
        return $this->entityMetaRepo->set('section', $sectionId, $meta);
    }

    public function getCheckpointMeta(int $checkpointId): array {
        if ($checkpointId <= 0) {
            return [];
        }
        return $this->entityMetaRepo->get('checkpoint', $checkpointId, []);
    }

    /**
     * Batch-fetch checkpoint metadata for multiple checkpoint IDs in a single query.
     *
     * @param array<int|string> $checkpointIds
     * @return array<int, array<string, mixed>>
     */
    public function getCheckpointMetaMany(array $checkpointIds): array {
        return $this->entityMetaRepo->getMany('checkpoint', $checkpointIds);
    }

    public function saveCheckpointMeta(int $checkpointId, array $meta): bool {
        if ($checkpointId <= 0) {
            return false;
        }
        return $this->entityMetaRepo->set('checkpoint', $checkpointId, $meta);
    }

    public function deleteCheckpointMeta(int $checkpointId): bool {
        if ($checkpointId <= 0) {
            return false;
        }
        return $this->entityMetaRepo->delete('checkpoint', $checkpointId);
    }

    public function resolveAcademicTaxonomy(?int $subTopicId = null, ?int $topicId = null, ?int $subjectId = null): array {
        if ($subTopicId && $subTopicId > 0) {
            $this->wpdb->last_error = '';
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT s.sub_topic_id, s.sub_topic_name, t.*, sub.subject_id, sub.subject_name
                 FROM {$this->wpdb->prefix}cnm_academic_sub_topics s
                 JOIN {$this->wpdb->prefix}cnm_academic_topics t ON s.topic_id = t.topic_id
                 JOIN {$this->wpdb->prefix}cnm_academic_subjects sub ON t.subject_id = sub.subject_id
                 WHERE s.sub_topic_id = %d LIMIT 1",
                $subTopicId
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                throw new \RuntimeException('Database error resolving subtopic taxonomy: ' . $this->wpdb->last_error);
            }
            if ($row) {
                return $row;
            }
        }

        if ($topicId && $topicId > 0) {
            $this->wpdb->last_error = '';
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT t.*, sub.subject_id, sub.subject_name
                 FROM {$this->wpdb->prefix}cnm_academic_topics t
                 JOIN {$this->wpdb->prefix}cnm_academic_subjects sub ON t.subject_id = sub.subject_id
                 WHERE t.topic_id = %d LIMIT 1",
                $topicId
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                throw new \RuntimeException('Database error resolving topic taxonomy: ' . $this->wpdb->last_error);
            }
            if ($row) {
                return $row;
            }
        }

        if ($subjectId && $subjectId > 0) {
            $this->wpdb->last_error = '';
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT subject_id, subject_name
                 FROM {$this->wpdb->prefix}cnm_academic_subjects
                 WHERE subject_id = %d LIMIT 1",
                $subjectId
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                throw new \RuntimeException('Database error resolving subject taxonomy: ' . $this->wpdb->last_error);
            }
            if ($row) {
                return $row;
            }
        }

        return [];
    }

    public function getLessonSummaryForStudent(int $lessonId, int $studentId, bool $allowAdminPreview = false): ?array {
        if ($lessonId <= 0 || ($studentId <= 0 && !$allowAdminPreview)) {
            return null;
        }
        $l = $this->getLessonById($lessonId);
        if (!$l || ($l->status !== 'published' && !$allowAdminPreview)) {
            return null;
        }
        $course = $this->getCourseById((int) $l->course_id);
        if (!$course || ($course->status !== 'published' && !$allowAdminPreview)) {
            return null;
        }
        $hasAccess = $allowAdminPreview || $this->entitlementRepo->hasAccess($studentId, $course->product_code);
        return [
            'id'            => (int) $l->id,
            'title'         => (string) $l->title,
            'slug'          => (string) $l->slug,
            'course_id'     => (int) $l->course_id,
            'course_title'  => (string) $course->title,
            'product_code'  => (string) $course->product_code,
            'is_accessible' => $hasAccess,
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
        $mappedIds = is_array($map[$subTopicId] ?? null) ? array_map('intval', $map[$subTopicId]) : [];

        $allPublished = $this->wpdb->get_results(
            "SELECT id, section_id, course_id, sort_order FROM {$this->tableLessons} WHERE status = 'published'",
            ARRAY_A
        ) ?: [];

        $matchingIds = [];
        foreach ($mappedIds as $mId) {
            if ($mId > 0) {
                $matchingIds[$mId] = true;
            }
        }

        $unmatchedLessonIds = [];
        $unmatchedSectionIds = [];
        foreach ($allPublished as $row) {
            $lId = (int) $row['id'];
            if (!isset($matchingIds[$lId])) {
                $unmatchedLessonIds[] = $lId;
                if (!empty($row['section_id'])) {
                    $unmatchedSectionIds[] = (int) $row['section_id'];
                }
            }
        }
        $lessonMetaMap  = !empty($unmatchedLessonIds) ? $this->getLessonMetaMany($unmatchedLessonIds) : [];
        $sectionMetaMap = !empty($unmatchedSectionIds) ? $this->getSectionMetaMany($unmatchedSectionIds) : [];

        foreach ($allPublished as $row) {
            $lId = (int) $row['id'];
            if (isset($matchingIds[$lId])) {
                continue;
            }
            $lMeta = $lessonMetaMap[$lId] ?? [];
            $metaSub = !empty($lMeta['sub_topic_id']) ? (int) $lMeta['sub_topic_id'] : 0;
            if ($metaSub === $subTopicId) {
                $matchingIds[$lId] = true;
                continue;
            }
            if (!empty($row['section_id'])) {
                $sMeta = $sectionMetaMap[(int) $row['section_id']] ?? [];
                $secSub = !empty($sMeta['sub_topic_id']) ? (int) $sMeta['sub_topic_id'] : 0;
                if ($secSub === $subTopicId) {
                    $matchingIds[$lId] = true;
                }
            }
        }

        if (empty($matchingIds)) {
            return [];
        }

        $ids = array_keys($matchingIds);
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        return $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->tableLessons} WHERE id IN ($placeholders) AND status = 'published' ORDER BY course_id ASC, sort_order ASC, id ASC",
            ...$ids
        ), ARRAY_A) ?: [];
    }

    /**
     * Resolves the canonical related REINFORCE practice lesson for a student on a RECONNECT concept lesson.
     * Enforces strict entitlement & publication gates.
     * Priority 1: explicit linked_practice_lesson_id
     * Priority 2: canonical shared sub_topic_id
     * Strictly forbids any title-based matching or text heuristics.
     */
    public function resolveCanonicalLinkedPracticeForStudent(int $lessonId, int $studentId, bool $allowAdminPreview = false): array {
        $defaultResult = [
            'status'       => 'not_published',
            'reason'       => 'lesson_not_found',
            'link_source'  => 'none',
            'is_entitled'  => false,
            'is_published' => false,
            'lesson'       => null,
        ];

        if ($lessonId <= 0) {
            return $defaultResult;
        }

        $lesson = $this->getLessonById($lessonId);
        if (!$lesson) {
            return $defaultResult;
        }

        $meta = $this->getLessonMeta($lessonId);
        $sectionMeta = !empty($lesson->section_id) ? $this->getSectionMeta((int) $lesson->section_id) : [];
        $effSubTopicId = !empty($meta['sub_topic_id'])
            ? (int) $meta['sub_topic_id']
            : (!empty($sectionMeta['sub_topic_id']) ? (int) $sectionMeta['sub_topic_id'] : 0);

        $explicitTargetId = !empty($meta['linked_practice_lesson_id']) ? (int) $meta['linked_practice_lesson_id'] : 0;

        // Priority 1: Explicit linked_practice_lesson_id
        if ($explicitTargetId > 0) {
            $linkSource = 'linked_practice_lesson_id';
            if ($explicitTargetId === $lessonId) {
                return [
                    'status'       => 'not_published',
                    'reason'       => 'target_self_reference',
                    'link_source'  => $linkSource,
                    'is_entitled'  => false,
                    'is_published' => false,
                    'lesson'       => null,
                ];
            }

            $targetLesson = $this->getLessonById($explicitTargetId);
            if (!$targetLesson || ($targetLesson->status !== 'published' && !$allowAdminPreview)) {
                return [
                    'status'       => 'not_published',
                    'reason'       => 'target_unpublished',
                    'link_source'  => $linkSource,
                    'is_entitled'  => false,
                    'is_published' => false,
                    'lesson'       => null,
                ];
            }

            $targetCourse = $this->getCourseById((int) $targetLesson->course_id);
            if (!$targetCourse || ($targetCourse->status !== 'published' && !$allowAdminPreview) || strtolower((string) $targetCourse->product_code) !== 'reinforce') {
                return [
                    'status'       => 'not_published',
                    'reason'       => 'target_course_unpublished_or_not_reinforce',
                    'link_source'  => $linkSource,
                    'is_entitled'  => false,
                    'is_published' => false,
                    'lesson'       => null,
                ];
            }

            $isEntitled = $allowAdminPreview || ($studentId > 0 && $this->entitlementRepo->hasAccess($studentId, 'reinforce'));
            if (!$isEntitled) {
                return [
                    'status'       => 'unentitled',
                    'reason'       => 'reinforce_entitlement_required',
                    'link_source'  => $linkSource,
                    'is_entitled'  => false,
                    'is_published' => true,
                    'lesson'       => null,
                ];
            }

            return [
                'status'       => 'available',
                'reason'       => null,
                'link_source'  => $linkSource,
                'is_entitled'  => true,
                'is_published' => true,
                'lesson'       => [
                    'id'            => (int) $targetLesson->id,
                    'title'         => (string) $targetLesson->title,
                    'slug'          => (string) $targetLesson->slug,
                    'course_id'     => (int) $targetLesson->course_id,
                    'course_title'  => (string) $targetCourse->title,
                    'product_code'  => 'reinforce',
                    'is_accessible' => true,
                    'sub_topic_id'  => $effSubTopicId,
                ],
            ];
        }

        // Priority 2: Shared sub_topic_id (only when explicit link is empty)
        if ($effSubTopicId > 0) {
            $linkSource = 'shared_sub_topic_id';
            $subLessons = $this->getLessonsBySubTopic($effSubTopicId);
            $candidateLesson = null;
            $candidateCourse = null;

            foreach ($subLessons as $row) {
                $candId = (int) ($row['id'] ?? 0);
                if ($candId <= 0 || $candId === $lessonId) {
                    continue;
                }
                if (($row['status'] ?? '') !== 'published' && !$allowAdminPreview) {
                    continue;
                }
                $course = $this->getCourseById((int) $row['course_id']);
                if (!$course || ($course->status !== 'published' && !$allowAdminPreview)) {
                    continue;
                }
                if (strtolower((string) $course->product_code) !== 'reinforce') {
                    continue;
                }
                $candidateLesson = $row;
                $candidateCourse = $course;
                break;
            }

            if (!$candidateLesson || !$candidateCourse) {
                return [
                    'status'       => 'not_published',
                    'reason'       => 'no_reinforce_lesson_for_subtopic',
                    'link_source'  => $linkSource,
                    'is_entitled'  => false,
                    'is_published' => false,
                    'lesson'       => null,
                ];
            }

            $isEntitled = $allowAdminPreview || ($studentId > 0 && $this->entitlementRepo->hasAccess($studentId, 'reinforce'));
            if (!$isEntitled) {
                return [
                    'status'       => 'unentitled',
                    'reason'       => 'reinforce_entitlement_required',
                    'link_source'  => $linkSource,
                    'is_entitled'  => false,
                    'is_published' => true,
                    'lesson'       => null,
                ];
            }

            return [
                'status'       => 'available',
                'reason'       => null,
                'link_source'  => $linkSource,
                'is_entitled'  => true,
                'is_published' => true,
                'lesson'       => [
                    'id'            => (int) $candidateLesson['id'],
                    'title'         => (string) $candidateLesson['title'],
                    'slug'          => (string) $candidateLesson['slug'],
                    'course_id'     => (int) $candidateLesson['course_id'],
                    'course_title'  => (string) $candidateCourse->title,
                    'product_code'  => 'reinforce',
                    'is_accessible' => true,
                    'sub_topic_id'  => $effSubTopicId,
                ],
            ];
        }

        // No canonical link (explicit or subtopic)
        return [
            'status'       => 'not_published',
            'reason'       => 'no_canonical_link',
            'link_source'  => 'none',
            'is_entitled'  => false,
            'is_published' => false,
            'lesson'       => null,
        ];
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
        $topicOrder = $hasTopicFixtureCol ? 'ORDER BY sort_order ASC, topic_id ASC' : 'ORDER BY topic_name ASC';
        $subOrder = $hasTopicFixtureCol ? 'ORDER BY topic_id ASC, sort_order ASC, sub_topic_id ASC' : 'ORDER BY topic_id ASC, sub_topic_id ASC';
        $topics = $this->wpdb->get_results("SELECT {$topicSelect} FROM {$this->wpdb->prefix}cnm_academic_topics {$topicWhere} {$topicOrder}", ARRAY_A) ?: [];
        $subtopics = $this->wpdb->get_results("SELECT {$subSelect} FROM {$this->wpdb->prefix}cnm_academic_sub_topics {$subWhere} {$subOrder}", ARRAY_A) ?: [];

        // Enrich subtopics in-memory with authoritative chapter weightage & Pareto yield tier (0 extra DB queries)
        $subjById = [];
        foreach ($subjects as $sRow) {
            $subjById[(int) ($sRow['subject_id'] ?? 0)] = (string) ($sRow['subject_name'] ?? '');
        }
        $topMetaById = [];
        foreach ($topics as $tRow) {
            $tid = (int) ($tRow['topic_id'] ?? 0);
            $sid = (int) ($tRow['subject_id'] ?? 0);
            $topMetaById[$tid] = [
                'subject_name' => $subjById[$sid] ?? '',
                'class_level'  => (string) ($tRow['class_level'] ?? ''),
                'exam_scope'   => (string) ($tRow['exam_scope'] ?? ''),
            ];
        }
        if (class_exists(\CNM\Dashboard\Services\ChapterWeightageData::class)) {
            foreach ($subtopics as &$subRow) {
                $tid = (int) ($subRow['topic_id'] ?? 0);
                $tMeta = $topMetaById[$tid] ?? null;
                $sName = (string) ($tMeta['subject_name'] ?? '');
                $cLevel = (string) ($tMeta['class_level'] ?? '');
                $eScope = (string) ($tMeta['exam_scope'] ?? 'ALL');
                $subTitle = (string) ($subRow['sub_topic_name'] ?? '');
                if ($sName !== '' && $subTitle !== '') {
                    $wInfo = ($cLevel !== '')
                        ? \CNM\Dashboard\Services\ChapterWeightageData::getWeightage($eScope, $cLevel, $sName, $subTitle)
                        : \CNM\Dashboard\Services\ChapterWeightageData::getWeightageAcrossClasses($eScope, $sName, $subTitle);
                    $subRow['weightage_available'] = !empty($wInfo['weightage_available']);
                    $subRow['weightage_label']     = !empty($wInfo['weightage_available']) ? (string) ($wInfo['weightage_label'] ?? '') : '';
                    $subRow['yield_tier']          = (string) ($wInfo['yield_tier'] ?? 'UNAVAILABLE');
                    $subRow['yield_short']         = (string) ($wInfo['yield_short'] ?? '');
                }
            }
            unset($subRow);
        }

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
                WHERE l.status = 'published' AND c.status = 'published'" . self::studentVisibleCourseSqlFilter('c');
        if ($excludeProductCode) {
            $sql .= $this->wpdb->prepare(" AND LOWER(c.product_code) != %s", strtolower($excludeProductCode));
        }
        $sql .= " ORDER BY c.product_code ASC, c.title ASC, l.sort_order ASC, l.id ASC";
        return $this->wpdb->get_results($sql, ARRAY_A) ?: [];
    }

    /* -------------------------------------------------------------------------
     * RECONNECT v1 Supplements, Publication Validation & Student Read Helpers
     * ---------------------------------------------------------------------- */

    public function getProtectedResourcesBaseDir(): string {
        return defined('ABSPATH')
            ? dirname(untrailingslashit(ABSPATH)) . '/protected_resources'
            : dirname(dirname(dirname(dirname(dirname(__DIR__))))) . '/app/protected_resources';
    }

    public function getProtectedFixturesBaseDir(): string {
        return defined('ABSPATH')
            ? dirname(untrailingslashit(ABSPATH)) . '/protected_fixtures'
            : dirname(dirname(dirname(dirname(dirname(__DIR__))))) . '/app/protected_fixtures';
    }

    public function resolveMediaFilePath(string $mediaReference): ?string {
        $cleanRef = preg_replace('/[^a-zA-Z0-9_\-\.]/', '', basename($mediaReference));
        if (empty($cleanRef)) {
            return null;
        }
        if (strtolower(pathinfo($cleanRef, PATHINFO_EXTENSION)) !== 'mp4') {
            $cleanRef .= '.mp4';
        }
        $uploadedPath = $this->getProtectedResourcesBaseDir() . '/videos/' . $cleanRef;
        if (file_exists($uploadedPath) && is_readable($uploadedPath) && filesize($uploadedPath) > 0) {
            return $uploadedPath;
        }
        $fixturePath = $this->getProtectedFixturesBaseDir() . '/' . $cleanRef;
        if (file_exists($fixturePath) && is_readable($fixturePath) && filesize($fixturePath) > 0) {
            return $fixturePath;
        }
        return null;
    }

    public function checkMediaFileExists(string $mediaReference): bool {
        return $this->resolveMediaFilePath($mediaReference) !== null;
    }

    /**
     * Probe the actual MP4 mvhd duration (in seconds) of a local media file on disk.
     * Returns null if the file does not exist or has no parseable mvhd box.
     */
    public function probeLocalMediaDurationSeconds(string $mediaReference): ?float {
        $filePath = $this->resolveMediaFilePath($mediaReference);
        if ($filePath === null) {
            return null;
        }
        $fileSize = @filesize($filePath);
        if (!$fileSize || $fileSize < 32) {
            return null;
        }
        $fh = @fopen($filePath, 'rb');
        if (!$fh) {
            return null;
        }
        try {
            $offset = 0;
            while ($offset + 8 <= $fileSize) {
                if (@fseek($fh, $offset) !== 0) {
                    break;
                }
                $hdr = @fread($fh, 8);
                if ($hdr === false || strlen($hdr) < 8) {
                    break;
                }
                $unpacked = unpack('Nsize/a4type', $hdr);
                $boxSize = (int) ($unpacked['size'] ?? 0);
                $boxType = (string) ($unpacked['type'] ?? '');
                $headerLen = 8;
                if ($boxSize === 1) {
                    $ext = @fread($fh, 8);
                    if ($ext === false || strlen($ext) < 8) {
                        break;
                    }
                    $hiLo = unpack('Nhi/Nlo', $ext);
                    $boxSize = ((int) $hiLo['hi'] << 32) | (int) $hiLo['lo'];
                    $headerLen = 16;
                } elseif ($boxSize === 0) {
                    $boxSize = $fileSize - $offset;
                }
                if ($boxSize < $headerLen || $offset + $boxSize > $fileSize) {
                    break;
                }
                if ($boxType === 'moov') {
                    $moovEnd = $offset + $boxSize;
                    $subOffset = $offset + $headerLen;
                    while ($subOffset + 8 <= $moovEnd) {
                        if (@fseek($fh, $subOffset) !== 0) {
                            break;
                        }
                        $subHdr = @fread($fh, 8);
                        if ($subHdr === false || strlen($subHdr) < 8) {
                            break;
                        }
                        $subUnp = unpack('Nsize/a4type', $subHdr);
                        $subSize = (int) ($subUnp['size'] ?? 0);
                        $subType = (string) ($subUnp['type'] ?? '');
                        if ($subSize < 8 || $subOffset + $subSize > $moovEnd) {
                            break;
                        }
                        if ($subType === 'mvhd') {
                            $mvhdBody = @fread($fh, min(32, $subSize - 8));
                            if ($mvhdBody !== false && strlen($mvhdBody) >= 20) {
                                $version = ord($mvhdBody[0]);
                                if ($version === 1 && strlen($mvhdBody) >= 28) {
                                    $tsData = unpack('Ntimescale/Nhi/Nlo', substr($mvhdBody, 20, 12));
                                    $timescale = (int) ($tsData['timescale'] ?? 0);
                                    $durTicks = ((int) ($tsData['hi'] ?? 0) << 32) | (int) ($tsData['lo'] ?? 0);
                                } else {
                                    $tsData = unpack('Ntimescale/Nduration', substr($mvhdBody, 12, 8));
                                    $timescale = (int) ($tsData['timescale'] ?? 0);
                                    $durTicks = (int) ($tsData['duration'] ?? 0);
                                }
                                if ($timescale > 0 && $durTicks > 0) {
                                    return round($durTicks / $timescale, 2);
                                }
                            }
                            break;
                        }
                        $subOffset += $subSize;
                    }
                    break;
                }
                $offset += $boxSize;
            }
        } finally {
            @fclose($fh);
        }
        return null;
    }

    /**
     * Resolve authoritative server-side media duration for a lesson using one consistent policy:
     * - Client telemetry never chooses the duration policy.
     * - Only local_fixture / local / uploaded providers with a positive configured duration
     *   and a readable on-disk MP4 container (`moov -> mvhd` atom) yield a verified duration.
     * - Fractional MP4 duration (`actual_media_seconds = round(durTicks / timescale, 2)`) is
     *   rounded to integer seconds via standard half-up rounding (`PHP_ROUND_HALF_UP`, minimum 1s)
     *   so `87.52s -> 88s` is identical across heartbeat clamping, interval coverage,
     *   read/reload views, and completion eligibility.
     * - If authoritative duration cannot be verified from trusted server state, returns
     *   `effective_duration => 0` (fail closed for coverage and completion).
     */
    public function resolveAuthoritativeLessonDuration(object $lesson): array {
        $configuredDur = (int) ($lesson->duration_seconds ?? 0);
        $provider = strtolower(trim((string) ($lesson->media_provider ?? 'local_fixture')));
        $mediaRef = trim((string) ($lesson->media_reference ?? ''));

        $result = [
            'configured_duration'     => $configuredDur,
            'verified_media_duration' => null,
            'actual_media_seconds'    => null,
            'effective_duration'      => 0,
            'discrepancy'             => null,
            'reason'                  => null,
        ];

        if ($configuredDur <= 0) {
            $result['reason'] = 'invalid_configured_duration';
            return $result;
        }

        if (!in_array($provider, ['', 'local_fixture', 'local', 'uploaded'], true) || $mediaRef === '') {
            $result['reason'] = 'unverifiable_media_provider';
            return $result;
        }

        $probed = $this->probeLocalMediaDurationSeconds($mediaRef);
        if ($probed === null || $probed <= 0) {
            $result['reason'] = 'unverifiable_media_duration';
            return $result;
        }

        $verifiedMediaDur = max(1, (int) round($probed, 0, PHP_ROUND_HALF_UP));
        $result['verified_media_duration'] = $verifiedMediaDur;
        $result['actual_media_seconds'] = round($probed, 2);
        $result['effective_duration'] = $verifiedMediaDur;

        if (abs($configuredDur - $verifiedMediaDur) >= 2) {
            $result['discrepancy'] = [
                'detected'                        => true,
                'configured_duration_seconds'     => $configuredDur,
                'verified_media_duration_seconds' => $verifiedMediaDur,
                'actual_media_seconds'            => round($probed, 2),
            ];
        }

        return $result;
    }

    /**
     * Decode persisted watched_intervals JSON safely for read payloads.
     */
    private function decodeProgressIntervals(?string $json): array {
        if (empty($json)) {
            return [];
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }
        $clean = [];
        foreach ($decoded as $iv) {
            if (is_array($iv) && count($iv) >= 2 && is_numeric($iv[0]) && is_numeric($iv[1])) {
                $s = round((float) $iv[0], 2);
                $e = round((float) $iv[1], 2);
                if ($e > $s) {
                    $clean[] = [$s, $e];
                }
            }
        }
        return $clean;
    }

    public function checkProtectedResourceExists(string $filename): bool {
        $clean = basename($filename);
        if ($clean === '') {
            return false;
        }
        $fullPath = $this->getProtectedResourcesBaseDir() . '/' . $clean;
        return file_exists($fullPath) && is_readable($fullPath) && filesize($fullPath) > 0;
    }

    public function checkProtectedSubdirFileExists(string $subdir, string $filename): bool {
        $cleanSub = preg_replace('/[^a-zA-Z0-9_\-]/', '', $subdir);
        $cleanFile = basename($filename);
        if ($cleanSub === '' || $cleanFile === '') {
            return false;
        }
        $fullPath = $this->getProtectedResourcesBaseDir() . '/' . $cleanSub . '/' . $cleanFile;
        return file_exists($fullPath) && is_readable($fullPath) && filesize($fullPath) > 0;
    }

    /**
     * Validate whether a lesson meets all requirements for publication.
     * Drafts may save with "Mapping pending" or missing video, but publication requires:
     * 1. Non-empty title
     * 2. Attached media_reference that resolves to an existing readable .mp4 file
     * 3. Positive duration_seconds
     * 4. Mapped subject_id and topic_id (either on the lesson or inherited from its section/course)
     */
    public function validateLessonForPublication(int $lessonId, bool $requireTaxonomy = true, array $overrides = []): array {
        $lesson = $this->getLessonById($lessonId);
        if (!$lesson) {
            return [
                'valid'           => false,
                'errors'          => ['Lesson does not exist.'],
                'taxonomy_status' => 'mapping_pending',
                'media_exists'    => false,
            ];
        }

        $meta = $this->getLessonMeta($lessonId);
        $sectionId = array_key_exists('section_id', $overrides) ? (int) $overrides['section_id'] : (int) ($lesson->section_id ?? 0);
        $courseId  = array_key_exists('course_id', $overrides) ? (int) $overrides['course_id'] : (int) ($lesson->course_id ?? 0);
        $secMeta   = $sectionId > 0 ? $this->getSectionMeta($sectionId) : [];
        $courseMeta= $courseId > 0 ? $this->getCourseMeta($courseId) : [];

        $title = isset($overrides['title']) ? trim((string) $overrides['title']) : trim((string) $lesson->title);
        $mediaRef = isset($overrides['media_reference']) ? trim((string) $overrides['media_reference']) : trim((string) $lesson->media_reference);
        $duration = isset($overrides['duration_seconds']) ? (int) $overrides['duration_seconds'] : (int) $lesson->duration_seconds;

        $effSubTopicId = array_key_exists('sub_topic_id', $overrides)
            ? (!empty($overrides['sub_topic_id']) ? (int) $overrides['sub_topic_id'] : null)
            : (!empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : (!empty($secMeta['sub_topic_id']) ? (int) $secMeta['sub_topic_id'] : null));
        $effTopicId = array_key_exists('topic_id', $overrides)
            ? (!empty($overrides['topic_id']) ? (int) $overrides['topic_id'] : null)
            : (!empty($meta['topic_id']) ? (int) $meta['topic_id'] : (!empty($secMeta['topic_id']) ? (int) $secMeta['topic_id'] : null));
        $effSubjectId = array_key_exists('subject_id', $overrides)
            ? (!empty($overrides['subject_id']) ? (int) $overrides['subject_id'] : null)
            : (!empty($meta['subject_id']) ? (int) $meta['subject_id'] : (!empty($secMeta['subject_id']) ? (int) $secMeta['subject_id'] : (!empty($courseMeta['subject_id']) ? (int) $courseMeta['subject_id'] : null)));

        $tax = $this->resolveAcademicTaxonomy($effSubTopicId, $effTopicId, $effSubjectId);
        $resolvedSubjectId = !empty($tax['subject_id']) ? (int) $tax['subject_id'] : 0;
        $resolvedTopicId   = !empty($tax['topic_id']) ? (int) $tax['topic_id'] : 0;
        $taxonomyStatus    = ($resolvedSubjectId > 0 && $resolvedTopicId > 0) ? 'mapped' : 'mapping_pending';

        $errors = [];
        if ($title === '') {
            $errors[] = 'Lesson title is required.';
        }
        $mediaExists = ($mediaRef !== '') && $this->checkMediaFileExists($mediaRef);
        if ($mediaRef === '' || !$mediaExists) {
            $errors[] = 'An uploaded or attached lecture video (.mp4) is required before publishing.';
        }
        if ($duration <= 0) {
            $errors[] = 'A positive lecture duration (in seconds) is required before publishing.';
        }
        if ($requireTaxonomy && $taxonomyStatus !== 'mapped') {
            $errors[] = 'Taxonomy mapping is still Mapping pending. Map Subject and Chapter/Topic before publishing.';
        }

        return [
            'valid'           => empty($errors),
            'errors'          => $errors,
            'taxonomy_status' => $taxonomyStatus,
            'media_exists'    => $mediaExists,
        ];
    }

    /**
     * Attach an uploaded lecture video (.mp4) to a lesson.
     */
    public function attachLessonVideo(int $lessonId, array $videoData): bool {
        if ($lessonId <= 0 || empty($videoData['media_reference'])) {
            return false;
        }
        $lesson = $this->getLessonById($lessonId);
        if (!$lesson) {
            return false;
        }

        $mediaRef = sanitize_text_field((string) $videoData['media_reference']);
        $duration = isset($videoData['duration_seconds']) ? max(0, (int) $videoData['duration_seconds']) : (int) $lesson->duration_seconds;

        $updateFields = [
            'media_provider'  => 'local_fixture',
            'media_reference' => $mediaRef,
            'updated_at'      => current_time('mysql'),
        ];
        $formats = ['%s', '%s', '%s'];
        if ($duration > 0) {
            $updateFields['duration_seconds'] = $duration;
            $formats[] = '%d';
        }

        $updated = $this->wpdb->update($this->tableLessons, $updateFields, ['id' => $lessonId], $formats, ['%d']);
        if ($updated === false) {
            return false;
        }

        $existing = $this->getLessonMeta($lessonId);
        $existing['video_filename']      = sanitize_file_name((string) ($videoData['filename'] ?? ($mediaRef . '.mp4')));
        $existing['video_original_name'] = sanitize_text_field((string) ($videoData['original_name'] ?? $existing['video_filename']));
        $existing['video_filesize']      = (int) ($videoData['filesize'] ?? 0);
        $existing['video_mime']          = 'video/mp4';
        $existing['video_uploaded_at']   = current_time('mysql');
        $existing['is_test_fixture']     = 0;

        return $this->saveLessonMeta($lessonId, $existing);
    }

    /**
     * Attach WebVTT captions (.vtt) to a lesson.
     */
    public function attachLessonCaptions(int $lessonId, array $captionsData): bool {
        if ($lessonId <= 0 || empty($captionsData['filename'])) {
            return false;
        }
        $lesson = $this->getLessonById($lessonId);
        if (!$lesson) {
            return false;
        }

        $existing = $this->getLessonMeta($lessonId);
        if (!empty($existing['captions_filename']) && $existing['captions_filename'] !== $captionsData['filename']) {
            $oldPath = $this->getProtectedResourcesBaseDir() . '/captions/' . basename((string) $existing['captions_filename']);
            if (file_exists($oldPath)) {
                @unlink($oldPath);
            }
        }

        $existing['captions_filename']      = sanitize_file_name((string) $captionsData['filename']);
        $existing['captions_original_name'] = sanitize_text_field((string) ($captionsData['original_name'] ?? $captionsData['filename']));
        $existing['captions_filesize']      = (int) ($captionsData['filesize'] ?? 0);
        $existing['captions_label']         = sanitize_text_field((string) ($captionsData['label'] ?? 'English'));
        $existing['captions_srclang']       = sanitize_text_field((string) ($captionsData['srclang'] ?? 'en'));
        $existing['captions_uploaded_at']   = current_time('mysql');

        return $this->saveLessonMeta($lessonId, $existing);
    }

    public function deleteLessonCaptions(int $lessonId): bool {
        if ($lessonId <= 0) {
            return false;
        }
        $existing = $this->getLessonMeta($lessonId);
        if (empty($existing['captions_filename'])) {
            return false;
        }
        $fullPath = $this->getProtectedResourcesBaseDir() . '/captions/' . basename((string) $existing['captions_filename']);
        if (file_exists($fullPath)) {
            $unlinked = @unlink($fullPath);
            if (!$unlinked && file_exists($fullPath)) {
                return false;
            }
        }
        unset(
            $existing['captions_filename'],
            $existing['captions_original_name'],
            $existing['captions_filesize'],
            $existing['captions_label'],
            $existing['captions_srclang'],
            $existing['captions_uploaded_at']
        );
        return $this->saveLessonMeta($lessonId, $existing);
    }

    /**
     * Add a concept visual/diagram (SVG/PNG/JPG/WebP) to a lesson.
     */
    public function addLessonVisual(int $lessonId, array $visualData): array {
        if ($lessonId <= 0 || empty($visualData['filename'])) {
            throw new InvalidArgumentException("Valid lesson ID and visual filename are required.");
        }
        $lesson = $this->getLessonById($lessonId);
        if (!$lesson) {
            throw new InvalidArgumentException("Lesson #{$lessonId} does not exist.");
        }

        $existing = $this->getLessonMeta($lessonId);
        $visuals = isset($existing['visuals']) && is_array($existing['visuals']) ? $existing['visuals'] : [];

        $visualId = !empty($visualData['id']) ? sanitize_key((string) $visualData['id']) : ('vis_' . wp_generate_password(8, false, false));
        $labels = [];
        if (!empty($visualData['labels']) && is_array($visualData['labels'])) {
            foreach ($visualData['labels'] as $lbl) {
                $t = sanitize_text_field((string) ($lbl['term'] ?? $lbl['label'] ?? ''));
                $d = sanitize_text_field((string) ($lbl['detail'] ?? $lbl['description'] ?? ''));
                if ($t !== '') {
                    $labels[] = ['term' => $t, 'detail' => $d];
                }
            }
        }

        $entry = [
            'id'            => $visualId,
            'title'         => sanitize_text_field((string) ($visualData['title'] ?? 'Concept Diagram')),
            'caption'       => sanitize_textarea_field((string) ($visualData['caption'] ?? '')),
            'alt_text'      => sanitize_text_field((string) ($visualData['alt_text'] ?? ($visualData['title'] ?? 'Concept diagram'))),
            'labels'        => $labels,
            'filename'      => sanitize_file_name((string) $visualData['filename']),
            'original_name' => sanitize_text_field((string) ($visualData['original_name'] ?? $visualData['filename'])),
            'filesize'      => (int) ($visualData['filesize'] ?? 0),
            'mime'          => sanitize_text_field((string) ($visualData['mime'] ?? 'image/svg+xml')),
            'uploaded_at'   => current_time('mysql'),
        ];

        $visuals[] = $entry;
        $existing['visuals'] = array_values($visuals);
        $this->saveLessonMeta($lessonId, $existing);

        return $entry;
    }

    public function deleteLessonVisual(int $lessonId, string $visualId): bool {
        if ($lessonId <= 0 || trim($visualId) === '') {
            return false;
        }
        $existing = $this->getLessonMeta($lessonId);
        $visuals = isset($existing['visuals']) && is_array($existing['visuals']) ? $existing['visuals'] : [];
        $found = false;
        $remaining = [];

        foreach ($visuals as $vis) {
            if (($vis['id'] ?? '') === $visualId) {
                $found = true;
                if (!empty($vis['filename'])) {
                    $fullPath = $this->getProtectedResourcesBaseDir() . '/visuals/' . basename((string) $vis['filename']);
                    if (file_exists($fullPath)) {
                        @unlink($fullPath);
                    }
                }
                continue;
            }
            $remaining[] = $vis;
        }

        if (!$found) {
            return false;
        }

        $existing['visuals'] = array_values($remaining);
        return $this->saveLessonMeta($lessonId, $existing);
    }

    /**
     * Validate and sanitize an SVG payload using a restricted XML parser (DOMDocument).
     *
     * Security guarantees:
     * - Rejects all <!DOCTYPE and <!ENTITY declarations, non-XML processing instructions, and malformed XML.
     * - Requires root <svg> element and permits only approved SVG/XLink/XML namespaces.
     * - Permits only an explicit allowlist of non-interactive SVG structural/drawing elements.
     * - Rejects all inline event attributes (on*), animation/active attributes, @import, and executable schemes.
     * - Permits only local fragment references (#id) on href, xlink:href, src, data, and url(...) values,
     *   blocking external URLs, protocol-relative URLs, root-relative paths, relative file paths, and encoded bypasses.
     *
     * @param string $rawSvg
     * @return string|null Canonical XML-serialized <svg> string or null if unsafe/malformed
     */
    public function sanitizeAndValidateSvg(string $rawSvg): ?string {
        $svg = trim($rawSvg);
        if ($svg === '' || stripos($svg, '<svg') === false) {
            return null;
        }

        // 1. Explicitly reject any DOCTYPE or ENTITY declaration or non-XML processing instruction before parsing
        if (preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $svg)) {
            return null;
        }
        if (preg_match('/<\?(?!xml\b)/i', $svg)) {
            return null;
        }

        // 2. Reject any unapproved namespace declarations in raw markup
        $approvedNamespaces = [
            'http://www.w3.org/2000/svg',
            'http://www.w3.org/1999/xlink',
            'http://www.w3.org/XML/1998/namespace',
            'http://www.w3.org/2000/xmlns/',
        ];
        if (preg_match_all('/\bxmlns(?::[A-Za-z0-9_\-\.]+)?\s*=\s*(["\'])(.*?)\1/is', $svg, $nsMatches)) {
            foreach ($nsMatches[2] as $declaredNs) {
                $trimmedNs = trim($declaredNs);
                if (!in_array($trimmedNs, $approvedNamespaces, true)) {
                    return null;
                }
            }
        }

        // 3. Parse with restricted DOMDocument (no network, no entity substitution)
        $prevInternalErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $dom = new \DOMDocument();
        $dom->resolveExternals = false;
        $dom->substituteEntities = false;

        $loaded = $dom->loadXML($svg, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xmlErrors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($prevInternalErrors);

        if (!$loaded || !empty($xmlErrors) || $dom->doctype !== null || !$dom->documentElement) {
            return null;
        }

        // Reject top-level processing instructions or unexpected document children
        foreach ($dom->childNodes as $topNode) {
            if ($topNode->nodeType === XML_PI_NODE || $topNode->nodeType === XML_DOCUMENT_TYPE_NODE || $topNode->nodeType === XML_ENTITY_DECL_NODE) {
                return null;
            }
        }

        $root = $dom->documentElement;
        if (strtolower((string) $root->localName) !== 'svg' || (string) $root->prefix !== '') {
            return null;
        }
        $rootNs = (string) $root->namespaceURI;
        if ($rootNs !== '' && $rootNs !== 'http://www.w3.org/2000/svg') {
            return null;
        }

        $allowedElements = [
            'svg'            => true,
            'g'              => true,
            'path'           => true,
            'circle'         => true,
            'ellipse'        => true,
            'line'           => true,
            'polyline'       => true,
            'polygon'        => true,
            'rect'           => true,
            'text'           => true,
            'tspan'          => true,
            'defs'           => true,
            'lineargradient' => true,
            'radialgradient' => true,
            'stop'           => true,
            'marker'         => true,
            'clippath'       => true,
            'mask'           => true,
            'pattern'        => true,
            'symbol'         => true,
            'use'            => true,
            'title'          => true,
            'desc'           => true,
            'metadata'       => true,
            'style'          => true,
            'switch'         => true,
        ];

        $blockedAttributes = [
            'formaction'    => true,
            'action'        => true,
            'srcdoc'        => true,
            'attributename' => true,
            'attributetype' => true,
            'values'        => true,
            'from'          => true,
            'to'            => true,
            'by'            => true,
            'begin'         => true,
            'end'           => true,
            'dur'           => true,
            'repeatcount'   => true,
            'repeatdur'     => true,
            'keytimes'      => true,
            'keysplines'    => true,
            'calcmode'      => true,
        ];

        $decodeFully = static function (string $val): string {
            $cur = $val;
            for ($i = 0; $i < 4; $i++) {
                $next = html_entity_decode($cur, ENT_QUOTES | ENT_XML1, 'UTF-8');
                $next = rawurldecode($next);
                if ($next === $cur) {
                    break;
                }
                $cur = $next;
            }
            return $cur;
        };

        $isValidLocalFragment = static function (string $rawRef) use ($decodeFully): bool {
            $trimmedRaw = trim($rawRef);
            $trimmedDecoded = trim($decodeFully($rawRef));
            if ($trimmedRaw === '' || $trimmedRaw !== $trimmedDecoded) {
                return false;
            }
            return (bool) preg_match('/^#[A-Za-z_][A-Za-z0-9_\-\.:]*$/', $trimmedRaw);
        };

        $validateCssOrUrlBearingValue = static function (string $rawVal) use ($decodeFully, $isValidLocalFragment): bool {
            if (strpos($rawVal, '\\') !== false) {
                return false;
            }
            $decoded = $decodeFully($rawVal);
            $compact = preg_replace('/[\x00-\x20]+/', '', $decoded);
            if (preg_match('/(?:@import|expression\s*\(|-moz-binding|behavior\s*:|(?:javascript|vbscript|data|file|https?|ftp)\s*:|\/\/)/i', $compact)) {
                return false;
            }
            foreach ([$rawVal, $decoded] as $candidate) {
                if (stripos($candidate, 'url') !== false) {
                    if (!preg_match_all('/url\s*\(([^)]*)\)/i', $candidate, $urlMatches)) {
                        return false;
                    }
                    foreach ($urlMatches[1] as $innerUrl) {
                        $unquoted = trim($innerUrl);
                        if ((str_starts_with($unquoted, '"') && str_ends_with($unquoted, '"')) ||
                            (str_starts_with($unquoted, "'") && str_ends_with($unquoted, "'"))) {
                            $unquoted = substr($unquoted, 1, -1);
                        }
                        if (!$isValidLocalFragment($unquoted)) {
                            return false;
                        }
                    }
                }
            }
            return true;
        };

        $xpath = new \DOMXPath($dom);
        $stack = [$root];

        while (!empty($stack)) {
            /** @var \DOMNode $node */
            $node = array_pop($stack);

            if ($node->nodeType === XML_PI_NODE ||
                $node->nodeType === XML_ENTITY_REF_NODE ||
                $node->nodeType === XML_ENTITY_NODE ||
                $node->nodeType === XML_DOCUMENT_TYPE_NODE) {
                return null;
            }

            if ($node->nodeType === XML_ELEMENT_NODE) {
                /** @var \DOMElement $el */
                $el = $node;
                $localName = strtolower((string) $el->localName);
                $prefix = (string) $el->prefix;
                $nsUri = (string) $el->namespaceURI;

                if ($prefix !== '' || !isset($allowedElements[$localName])) {
                    return null;
                }
                if ($nsUri !== '' && $nsUri !== 'http://www.w3.org/2000/svg') {
                    return null;
                }

                // Verify in-scope namespaces on this element
                $nsNodes = $xpath->query('namespace::*', $el);
                if ($nsNodes !== false) {
                    foreach ($nsNodes as $nsNode) {
                        $uri = (string) $nsNode->nodeValue;
                        if ($uri !== '' && !in_array($uri, $approvedNamespaces, true)) {
                            return null;
                        }
                    }
                }

                if ($localName === 'style') {
                    $styleText = (string) $el->textContent;
                    if (!$validateCssOrUrlBearingValue($styleText)) {
                        return null;
                    }
                }

                if ($el->hasAttributes()) {
                    foreach ($el->attributes as $attr) {
                        /** @var \DOMAttr $attr */
                        $attrName  = strtolower((string) $attr->nodeName);
                        $attrLocal = strtolower((string) $attr->localName);
                        $attrNs    = (string) $attr->namespaceURI;
                        $attrVal   = (string) $attr->value;

                        if ($attrNs !== '' && !in_array($attrNs, $approvedNamespaces, true)) {
                            return null;
                        }
                        if (str_starts_with($attrName, 'on') || str_starts_with($attrLocal, 'on')) {
                            return null;
                        }
                        if (isset($blockedAttributes[$attrName]) || isset($blockedAttributes[$attrLocal])) {
                            return null;
                        }

                        if (in_array($attrName, ['href', 'xlink:href', 'src', 'data'], true) ||
                            in_array($attrLocal, ['href', 'src', 'data'], true)) {
                            if (!$isValidLocalFragment($attrVal)) {
                                return null;
                            }
                            continue;
                        }

                        if (!$validateCssOrUrlBearingValue($attrVal)) {
                            return null;
                        }
                    }
                }
            }

            if ($node->hasChildNodes()) {
                for ($i = $node->childNodes->length - 1; $i >= 0; $i--) {
                    $stack[] = $node->childNodes->item($i);
                }
            }
        }

        if (!$root->hasAttribute('xmlns')) {
            $root->setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        }

        $serialized = $dom->saveXML($root);
        return is_string($serialized) && $serialized !== '' ? $serialized : null;
    }

    public function isProtectedVisualFileValid(string $filename): bool {
        $cleanFile = basename($filename);
        if ($cleanFile === '' || !$this->checkProtectedSubdirFileExists('visuals', $cleanFile)) {
            return false;
        }
        $ext = strtolower((string) pathinfo($cleanFile, PATHINFO_EXTENSION));
        if ($ext === 'svg') {
            $fullPath = $this->getProtectedResourcesBaseDir() . '/visuals/' . $cleanFile;
            $raw = @file_get_contents($fullPath);
            if (!is_string($raw) || $this->sanitizeAndValidateSvg($raw) === null) {
                return false;
            }
        }
        return true;
    }

    public function getValidatedLessonVisuals(int $lessonId, ?array $meta = null, bool $allowAdminPreview = false): array {
        if ($meta === null) {
            $meta = $this->getLessonMeta($lessonId);
        }
        $visuals = isset($meta['visuals']) && is_array($meta['visuals']) ? $meta['visuals'] : [];
        $previewQuery = $allowAdminPreview ? '?preview=1' : '';
        $valid = [];
        foreach ($visuals as $vis) {
            $fname = (string) ($vis['filename'] ?? '');
            if ($fname === '' || !$this->isProtectedVisualFileValid($fname)) {
                continue;
            }
            $visId = (string) ($vis['id'] ?? '');
            $vis['url'] = site_url('/dashboard/courses/lesson/' . $lessonId . '/visual/' . rawurlencode($visId) . $previewQuery);
            $vis['status'] = 'ok';
            $valid[] = $vis;
        }
        return $valid;
    }

    public function getUnavailableLessonVisuals(int $lessonId, ?array $meta = null): array {
        if ($meta === null) {
            $meta = $this->getLessonMeta($lessonId);
        }
        $visuals = isset($meta['visuals']) && is_array($meta['visuals']) ? $meta['visuals'] : [];
        $unavailable = [];
        foreach ($visuals as $vis) {
            $fname = (string) ($vis['filename'] ?? '');
            if ($fname === '' || !$this->isProtectedVisualFileValid($fname)) {
                $unavailable[] = [
                    'id'       => (string) ($vis['id'] ?? ''),
                    'title'    => (string) ($vis['title'] ?? 'Concept Diagram'),
                    'caption'  => (string) ($vis['caption'] ?? ''),
                    'alt_text' => (string) ($vis['alt_text'] ?? ''),
                    'status'   => 'unavailable',
                ];
            }
        }
        return $unavailable;
    }

    /**
     * Save structured Formula Chart for a lesson.
     */
    public function saveLessonFormulaChart(int $lessonId, array $chartData): array {
        if ($lessonId <= 0) {
            throw new InvalidArgumentException("Invalid lesson ID.");
        }
        $lesson = $this->getLessonById($lessonId);
        if (!$lesson) {
            throw new InvalidArgumentException("Lesson #{$lessonId} does not exist.");
        }

        $rawFormulas = !empty($chartData['formulas']) && is_array($chartData['formulas'])
            ? $chartData['formulas']
            : (!empty($chartData['entries']) && is_array($chartData['entries']) ? $chartData['entries'] : []);
        $formulas = [];
        foreach ($rawFormulas as $f) {
            $label = sanitize_text_field((string) ($f['label'] ?? $f['name'] ?? ''));
            $expr  = sanitize_text_field((string) ($f['expression'] ?? ''));
            if ($label === '' && $expr === '') {
                continue;
            }
            $symbols = [];
            if (!empty($f['symbols']) && is_array($f['symbols'])) {
                foreach ($f['symbols'] as $sym) {
                    $s = sanitize_text_field((string) ($sym['symbol'] ?? ''));
                    $m = sanitize_text_field((string) ($sym['meaning'] ?? ''));
                    $u = sanitize_text_field((string) ($sym['unit'] ?? ''));
                    if ($s !== '' || $m !== '') {
                        $symbols[] = ['symbol' => $s, 'meaning' => $m, 'unit' => $u];
                    }
                }
            }
            $formulas[] = [
                'label'      => $label,
                'name'       => $label,
                'expression' => $expr,
                'units'      => sanitize_text_field((string) ($f['units'] ?? '')),
                'conditions' => sanitize_textarea_field((string) ($f['conditions'] ?? '')),
                'symbols'    => $symbols,
            ];
        }

        $summaryVal = sanitize_textarea_field((string) ($chartData['summary'] ?? $chartData['overview'] ?? ''));
        $chart = [
            'title'             => sanitize_text_field((string) ($chartData['title'] ?? ($lesson->title . ' — Formula Chart'))),
            'summary'           => $summaryVal,
            'overview'          => $summaryVal,
            'axis_note'         => sanitize_textarea_field((string) ($chartData['axis_note'] ?? '')),
            'diagram_visual_id' => sanitize_key((string) ($chartData['diagram_visual_id'] ?? '')),
            'formulas'          => $formulas,
            'entries'           => $formulas,
            'updated_at'        => current_time('mysql'),
        ];

        $existing = $this->getLessonMeta($lessonId);
        $existing['formula_chart'] = $chart;
        $this->saveLessonMeta($lessonId, $existing);

        return $chart;
    }

    public function deleteLessonFormulaChart(int $lessonId): bool {
        if ($lessonId <= 0) {
            return false;
        }
        $existing = $this->getLessonMeta($lessonId);
        unset($existing['formula_chart']);
        return $this->saveLessonMeta($lessonId, $existing);
    }

    /**
     * Sanitize structured Handbook section HTML while preserving safe structural tags and validated inline SVGs.
     */
    public function sanitizeHandbookSectionHtml(string $rawContent): string {
        if (trim($rawContent) === '') {
            return '';
        }

        // Extract and validate any inline <svg>...</svg> blocks first
        $safeSvgs = [];
        $contentWithPlaceholders = (string) preg_replace_callback(
            '/<svg\b[^>]*>.*?<\/svg>/is',
            function (array $m) use (&$safeSvgs): string {
                $validated = $this->sanitizeAndValidateSvg($m[0]);
                if ($validated === null) {
                    return '';
                }
                $idx = count($safeSvgs);
                $safeSvgs[$idx] = $validated;
                return "<!--CNM_SAFE_SVG_{$idx}-->";
            },
            $rawContent
        );

        // Strip any active tags and their inner text
        $contentWithPlaceholders = (string) preg_replace('/<\s*(script|style|iframe|object|embed|applet|form)\b[^>]*>.*?<\s*\/\s*\1\s*>/is', '', $contentWithPlaceholders);

        $commonAttrs = [
            'class'      => true,
            'id'         => true,
            'role'       => true,
            'aria-label' => true,
            'title'      => true,
        ];
        $allowedTags = [
            'p'          => $commonAttrs,
            'br'         => [],
            'hr'         => $commonAttrs,
            'h3'         => $commonAttrs,
            'h4'         => $commonAttrs,
            'h5'         => $commonAttrs,
            'h6'         => $commonAttrs,
            'ul'         => $commonAttrs,
            'ol'         => array_merge($commonAttrs, ['start' => true, 'type' => true]),
            'li'         => $commonAttrs,
            'dl'         => $commonAttrs,
            'dt'         => $commonAttrs,
            'dd'         => $commonAttrs,
            'strong'     => $commonAttrs,
            'b'          => $commonAttrs,
            'em'         => $commonAttrs,
            'i'          => $commonAttrs,
            'u'          => $commonAttrs,
            'sub'        => $commonAttrs,
            'sup'        => $commonAttrs,
            'code'       => $commonAttrs,
            'pre'        => $commonAttrs,
            'blockquote' => $commonAttrs,
            'figure'     => $commonAttrs,
            'figcaption' => $commonAttrs,
            'div'        => $commonAttrs,
            'span'       => $commonAttrs,
            'mark'       => $commonAttrs,
            'table'      => $commonAttrs,
            'thead'      => $commonAttrs,
            'tbody'      => $commonAttrs,
            'tr'         => $commonAttrs,
            'th'         => array_merge($commonAttrs, ['colspan' => true, 'rowspan' => true, 'scope' => true]),
            'td'         => array_merge($commonAttrs, ['colspan' => true, 'rowspan' => true]),
        ];

        $cleaned = wp_kses($contentWithPlaceholders, $allowedTags);

        foreach ($safeSvgs as $idx => $svgMarkup) {
            $cleaned = str_replace("<!--CNM_SAFE_SVG_{$idx}-->", '<div class="cnm-hb-inline-diagram">' . $svgMarkup . '</div>', $cleaned);
        }

        return trim($cleaned);
    }

    /**
     * Render structured Handbook HTML safely for student display without double-escaping HTML tags into literal text.
     */
    public function renderSafeHandbookHtml(string $content): string {
        $sanitized = $this->sanitizeHandbookSectionHtml($content);
        if ($sanitized === '') {
            return '';
        }

        // If the content contains no block-level HTML tags, wrap paragraphs/linebreaks cleanly
        if (!preg_match('/<\s*(?:p|h[3-6]|ul|ol|dl|table|figure|blockquote|pre|div)\b/i', $sanitized)) {
            $paragraphs = preg_split('/\R{2,}/', $sanitized) ?: [$sanitized];
            $out = [];
            foreach ($paragraphs as $para) {
                $para = trim($para);
                if ($para !== '') {
                    $out[] = '<p>' . nl2br($para) . '</p>';
                }
            }
            return implode("\n", $out);
        }

        return $sanitized;
    }

    /**
     * Save structured Handbook sections for a lesson.
     */
    public function saveLessonHandbook(int $lessonId, array $handbookData): array {
        if ($lessonId <= 0) {
            throw new InvalidArgumentException("Invalid lesson ID.");
        }
        $lesson = $this->getLessonById($lessonId);
        if (!$lesson) {
            throw new InvalidArgumentException("Lesson #{$lessonId} does not exist.");
        }

        $sections = [];
        $seenIds = [];
        if (!empty($handbookData['sections']) && is_array($handbookData['sections'])) {
            foreach (array_values($handbookData['sections']) as $idx => $sec) {
                $heading = sanitize_text_field((string) ($sec['heading'] ?? $sec['title'] ?? ''));
                $rawBody = (string) ($sec['body'] ?? $sec['content'] ?? '');
                $body    = $this->sanitizeHandbookSectionHtml($rawBody);
                if ($heading === '' && trim(wp_strip_all_tags($body)) === '' && stripos($body, '<svg') === false) {
                    continue;
                }
                $secId = !empty($sec['id']) ? sanitize_key((string) $sec['id']) : ('sec-' . ($idx + 1));
                if ($secId === '' || isset($seenIds[$secId])) {
                    $secId = 'sec-' . ($idx + 1);
                    while (isset($seenIds[$secId])) {
                        $secId .= '-x';
                    }
                }
                $seenIds[$secId] = true;
                $resolvedHeading = $heading !== '' ? $heading : ('Section ' . ($idx + 1));
                $sections[] = [
                    'id'           => $secId,
                    'heading'      => $resolvedHeading,
                    'title'        => $resolvedHeading,
                    'body'         => $body,
                    'content'      => $body,
                    'key_takeaway' => sanitize_textarea_field((string) ($sec['key_takeaway'] ?? '')),
                    'formula_note' => sanitize_text_field((string) ($sec['formula_note'] ?? '')),
                ];
            }
        }

        $subtitleVal = sanitize_text_field((string) ($handbookData['subtitle'] ?? $handbookData['summary'] ?? ''));
        $handbook = [
            'title'      => sanitize_text_field((string) ($handbookData['title'] ?? ($lesson->title . ' — Concept Handbook'))),
            'subtitle'   => $subtitleVal,
            'summary'    => $subtitleVal,
            'sections'   => $sections,
            'updated_at' => current_time('mysql'),
        ];

        $existing = $this->getLessonMeta($lessonId);
        $existing['handbook'] = $handbook;
        $this->saveLessonMeta($lessonId, $existing);

        return $handbook;
    }

    public function deleteLessonHandbook(int $lessonId): bool {
        if ($lessonId <= 0) {
            return false;
        }
        $existing = $this->getLessonMeta($lessonId);
        unset($existing['handbook']);
        return $this->saveLessonMeta($lessonId, $existing);
    }

    public function buildLessonHandbookPayload(int $lessonId, array $meta, bool $hasValidPdf, bool $allowAdminPreview = false): ?array {
        $rawHandbook = isset($meta['handbook']) && is_array($meta['handbook']) ? $meta['handbook'] : null;
        if (!$rawHandbook && !$hasValidPdf) {
            return null;
        }

        $previewQuery  = $allowAdminPreview ? '?preview=1' : '';
        $downloadQuery = $allowAdminPreview ? '?download=1&preview=1' : '?download=1';
        $hasPdfMeta    = !empty($meta['resource_filename']);

        $rawSections = ($rawHandbook && !empty($rawHandbook['sections']) && is_array($rawHandbook['sections']))
            ? $rawHandbook['sections']
            : [];
        $sections = [];
        $seenIds = [];
        foreach (array_values($rawSections) as $idx => $sec) {
            if (!is_array($sec)) {
                continue;
            }
            $secId = !empty($sec['id']) ? sanitize_key((string) $sec['id']) : ('sec-' . ($idx + 1));
            if ($secId === '' || isset($seenIds[$secId])) {
                $secId = 'sec-' . ($idx + 1);
                while (isset($seenIds[$secId])) {
                    $secId .= '-x';
                }
            }
            $seenIds[$secId] = true;
            $rawBody = (string) ($sec['content'] ?? $sec['body'] ?? '');
            $sec['id'] = $secId;
            $sec['heading'] = (string) ($sec['heading'] ?? $sec['title'] ?? ('Section ' . ($idx + 1)));
            $sec['title'] = $sec['heading'];
            $sec['rendered_html'] = $this->renderSafeHandbookHtml($rawBody);
            $sections[] = $sec;
        }

        return [
            'title'              => $rawHandbook['title'] ?? ($meta['resource_title'] ?? 'Concept Handbook'),
            'subtitle'           => $rawHandbook['subtitle'] ?? ($rawHandbook['summary'] ?? ''),
            'summary'            => $rawHandbook['summary'] ?? ($rawHandbook['subtitle'] ?? ''),
            'sections'           => $sections,
            'updated_at'         => $rawHandbook['updated_at'] ?? ($meta['resource_uploaded_at'] ?? null),
            'pdf_available'      => $hasValidPdf,
            'has_pdf'            => $hasValidPdf,
            'pdf_status'         => !$hasPdfMeta ? 'none' : ($hasValidPdf ? 'ok' : 'unavailable'),
            'pdf_expected_title' => $hasPdfMeta ? ($meta['resource_title'] ?? 'Supplement PDF') : null,
            'pdf_title'          => $hasValidPdf ? ($meta['resource_title'] ?? 'Supplement PDF') : null,
            'pdf_original_name'  => $hasValidPdf ? ($meta['resource_original_name'] ?? $meta['resource_filename']) : null,
            'pdf_filesize'       => $hasValidPdf ? (int) ($meta['resource_filesize'] ?? 0) : 0,
            'pdf_url'            => $hasValidPdf ? site_url('/dashboard/courses/lesson/' . $lessonId . '/resource' . $previewQuery) : null,
            'pdf_download_url'   => $hasValidPdf ? site_url('/dashboard/courses/lesson/' . $lessonId . '/resource' . $downloadQuery) : null,
        ];
    }

    /**
     * Save structured timestamped lesson outline items.
     */
    public function saveLessonOutline(int $lessonId, array $outlineItems): array {
        if ($lessonId <= 0) {
            throw new InvalidArgumentException("Invalid lesson ID.");
        }
        $lesson = $this->getLessonById($lessonId);
        if (!$lesson) {
            throw new InvalidArgumentException("Lesson #{$lessonId} does not exist.");
        }

        $sanitized = $this->sanitizeLessonOutline($outlineItems, (int) ($lesson->duration_seconds ?? 0));
        $existing = $this->getLessonMeta($lessonId);
        $existing['lesson_outline'] = $sanitized;
        $this->saveLessonMeta($lessonId, $existing);

        return $sanitized;
    }

    public function sanitizeLessonOutline(array $items, int $maxDuration = 0): array {
        $result = [];
        $seenIds = [];
        foreach (array_values($items) as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $title = sanitize_text_field((string) ($item['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $sec = max(0, (int) ($item['time_seconds'] ?? $item['timestamp_seconds'] ?? 0));
            if ($maxDuration > 0 && $sec > $maxDuration) {
                $sec = $maxDuration;
            }
            $rawId = !empty($item['id']) ? sanitize_key((string) $item['id']) : '';
            if ($rawId === '' || isset($seenIds[$rawId])) {
                $rawId = 'out_' . ($idx + 1) . '_' . $sec;
                while (isset($seenIds[$rawId])) {
                    $rawId .= '_x';
                }
            }
            $seenIds[$rawId] = true;
            $mins = (int) floor($sec / 60);
            $rem  = $sec % 60;
            $result[] = [
                'id'                => $rawId,
                'time_seconds'      => $sec,
                'timestamp_seconds' => $sec,
                'time_label'        => sprintf('%02d:%02d', $mins, $rem),
                'title'             => $title,
                'summary'           => sanitize_text_field((string) ($item['summary'] ?? $item['description'] ?? '')),
            ];
        }
        usort($result, fn($a, $b) => $a['time_seconds'] <=> $b['time_seconds']);
        return array_values($result);
    }

    /**
     * Save or update a lesson's interactive exploration binding in lesson metadata.
     */
    public function saveLessonExploration(int $lessonId, array $config): array {
        if ($lessonId <= 0) {
            throw new InvalidArgumentException("Invalid lesson ID.");
        }
        $lesson = $this->getLessonById($lessonId);
        if (!$lesson) {
            throw new InvalidArgumentException("Lesson #{$lessonId} does not exist.");
        }
        $sanitized = $this->sanitizeExplorationConfig($config);
        $existing = $this->getLessonMeta($lessonId);
        $existing['exploration'] = $sanitized;
        $this->saveLessonMeta($lessonId, $existing);
        return $sanitized;
    }

    public function deleteLessonExploration(int $lessonId): bool {
        if ($lessonId <= 0) {
            return false;
        }
        $existing = $this->getLessonMeta($lessonId);
        unset($existing['exploration']);
        return $this->saveLessonMeta($lessonId, $existing);
    }

    public function getLessonExplorationConfig(int $lessonId, ?array $meta = null): ?array {
        if ($lessonId <= 0) {
            return null;
        }
        if ($meta === null) {
            $meta = $this->getLessonMeta($lessonId);
        }
        $raw = $meta['exploration'] ?? null;
        if (!is_array($raw) || empty($raw)) {
            return null;
        }
        return $this->sanitizeExplorationConfig($raw);
    }

    public function getValidatedLessonExplorationConfig(int $lessonId, ?array $meta = null, bool $allowAdminPreview = false): ?array {
        $config = $this->getLessonExplorationConfig($lessonId, $meta);
        if (!$config) {
            return null;
        }
        $status = (string) ($config['status'] ?? 'draft');
        if ($status !== 'published' && !$allowAdminPreview) {
            return null;
        }
        if ($status === 'archived') {
            return null;
        }
        return $config;
    }

    public function sanitizeExplorationConfig(array $config): array {
        $status = isset($config['status']) && in_array($config['status'], ['draft', 'published', 'archived'], true)
            ? (string) $config['status']
            : 'published';
        $templateKey = sanitize_key((string) ($config['template_key'] ?? $config['id'] ?? 'moment_of_inertia'));
        if ($templateKey === '') {
            $templateKey = 'moment_of_inertia';
        }
        $sanitized = [
            'id'           => $templateKey,
            'template_key' => $templateKey,
            'status'       => $status,
            'updated_at'   => current_time('mysql'),
        ];
        foreach (['title', 'subtitle', 'predict_prompt', 'explore_prompt', 'explain_prompt', 'return_timestamp_label'] as $strKey) {
            if (isset($config[$strKey]) && is_string($config[$strKey]) && trim($config[$strKey]) !== '') {
                $sanitized[$strKey] = sanitize_text_field($config[$strKey]);
            }
        }
        if (isset($config['return_timestamp_seconds']) && is_numeric($config['return_timestamp_seconds'])) {
            $sanitized['return_timestamp_seconds'] = max(0, (int) $config['return_timestamp_seconds']);
        }
        if (isset($config['authored_key_points']) && is_array($config['authored_key_points'])) {
            $pts = [];
            foreach ($config['authored_key_points'] as $pt) {
                $cleanPt = sanitize_text_field((string) $pt);
                if ($cleanPt !== '') {
                    $pts[] = $cleanPt;
                }
            }
            if (!empty($pts)) {
                $sanitized['authored_key_points'] = $pts;
            }
        }
        return $sanitized;
    }

    /**
     * Explicitly bind a chapter check to a section.
     */
    public function saveSectionChapterCheck(int $sectionId, int $lessonId, ?int $checkpointId = null): bool {
        if ($sectionId <= 0 || $lessonId <= 0) {
            return false;
        }
        $secMeta = $this->getSectionMeta($sectionId);
        $secMeta['chapter_check_lesson_id'] = $lessonId;
        if ($checkpointId !== null && $checkpointId > 0) {
            $secMeta['chapter_checkpoint_id'] = $checkpointId;
            $this->saveCheckpointMeta($checkpointId, [
                'scope'      => 'chapter',
                'section_id' => $sectionId,
                'lesson_id'  => $lessonId,
            ]);
        }
        return $this->saveSectionMeta($sectionId, $secMeta);
    }

    protected function isCheckpointChapterScoped(int $checkpointId, int $lessonId): bool {
        if ($checkpointId <= 0) {
            return false;
        }
        $chkMeta = $this->getCheckpointMeta($checkpointId);
        if (is_array($chkMeta) && (($chkMeta['scope'] ?? '') === 'chapter')) {
            return true;
        }
        $lessonMeta = $this->getLessonMeta($lessonId);
        if (!empty($lessonMeta['is_chapter_check'])) {
            return true;
        }
        $lesson = $this->getLessonById($lessonId);
        if ($lesson && (int) ($lesson->section_id ?? 0) > 0) {
            $secMeta = $this->getSectionMeta((int) $lesson->section_id);
            if (!empty($secMeta['chapter_checkpoint_id']) && (int) $secMeta['chapter_checkpoint_id'] === $checkpointId) {
                return true;
            }
            if (empty($secMeta['chapter_checkpoint_id']) && !empty($secMeta['chapter_check_lesson_id']) && (int) $secMeta['chapter_check_lesson_id'] === $lessonId) {
                return true;
            }
        }
        return false;
    }

    protected function getLessonFirstAttemptSummary(int $lessonId, int $studentId, bool $allowAdminPreview = false): array {
        $chkTable = $this->wpdb->prefix . 'cnm_checkpoints';
        $attTable = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        $qTable   = $this->wpdb->prefix . 'cnm_checkpoint_questions';

        // If the lesson itself is a dedicated chapter check lesson, its checkpoint is chapter-scoped, not a lesson check
        $lessonMeta = $this->getLessonMeta($lessonId);
        if (!empty($lessonMeta['is_chapter_check'])) {
            return [
                'status'          => 'ok',
                'has_checkpoint'  => false,
                'attempted'       => false,
                'correct_count'   => 0,
                'total_questions' => 0,
            ];
        }

        $statusWhere = $allowAdminPreview ? "" : " AND status = 'published'";
        $this->wpdb->last_error = '';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id, status, passing_percentage FROM {$chkTable} WHERE lesson_id = %d{$statusWhere} ORDER BY id ASC",
            $lessonId
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            return [
                'status'          => 'unavailable',
                'has_checkpoint'  => false,
                'attempted'       => false,
                'correct_count'   => 0,
                'total_questions' => 0,
            ];
        }

        $chk = null;
        foreach (($rows ?: []) as $candidate) {
            if (!$this->isCheckpointChapterScoped((int) $candidate['id'], $lessonId)) {
                $chk = $candidate;
                break;
            }
        }

        if (!$chk) {
            return [
                'status'          => 'ok',
                'has_checkpoint'  => false,
                'attempted'       => false,
                'correct_count'   => 0,
                'total_questions' => 0,
            ];
        }

        $chkId = (int) $chk['id'];
        $this->wpdb->last_error = '';
        $qCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$qTable} WHERE checkpoint_id = %d",
            $chkId
        ));
        if (!empty($this->wpdb->last_error)) {
            return [
                'status'          => 'unavailable',
                'has_checkpoint'  => true,
                'attempted'       => false,
                'correct_count'   => 0,
                'total_questions' => 0,
            ];
        }

        if ($studentId <= 0) {
            return [
                'status'          => 'ok',
                'has_checkpoint'  => true,
                'attempted'       => false,
                'correct_count'   => 0,
                'total_questions' => $qCount,
            ];
        }

        $this->wpdb->last_error = '';
        $firstAtt = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT correct_count, total_questions, score_percentage
             FROM {$attTable}
             WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = 1 AND status = 'completed'
             LIMIT 1",
            $studentId,
            $chkId
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            return [
                'status'          => 'unavailable',
                'has_checkpoint'  => true,
                'attempted'       => false,
                'correct_count'   => 0,
                'total_questions' => $qCount,
            ];
        }

        if (!$firstAtt) {
            return [
                'status'          => 'ok',
                'has_checkpoint'  => true,
                'attempted'       => false,
                'correct_count'   => 0,
                'total_questions' => $qCount,
            ];
        }

        return [
            'status'           => 'ok',
            'has_checkpoint'   => true,
            'attempted'        => true,
            'correct_count'    => (int) $firstAtt['correct_count'],
            'total_questions'  => (int) $firstAtt['total_questions'],
            'score_percentage' => (float) $firstAtt['score_percentage'],
        ];
    }

    /**
     * Resolve an explicitly authored, published chapter assessment for a section
     * through the canonical checkpoint path, keeping chapter results separate from lesson results.
     */
    protected function getSectionChapterCheckSummary(
        int $sectionId,
        array $sectionMeta,
        array $sectionLessons,
        int $studentId,
        bool $allowAdminPreview = false
    ): array {
        $chkTable = $this->wpdb->prefix . 'cnm_checkpoints';
        $attTable = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        $qTable   = $this->wpdb->prefix . 'cnm_checkpoint_questions';

        $inPrep = [
            'status'           => 'in_preparation',
            'has_checkpoint'   => false,
            'checkpoint_id'    => null,
            'lesson_id'        => null,
            'title'            => null,
            'description'      => null,
            'attempted'        => false,
            'correct_count'    => 0,
            'total_questions'  => 0,
            'score_percentage' => null,
            'url'              => null,
        ];

        if ($sectionId <= 0 || empty($sectionLessons)) {
            return $inPrep;
        }

        $sectionLessonIds = [];
        foreach ($sectionLessons as $sl) {
            $lid = (int) ($sl['id'] ?? 0);
            if ($lid > 0) {
                $sectionLessonIds[$lid] = $sl;
            }
        }
        if (empty($sectionLessonIds)) {
            return $inPrep;
        }

        $targetChkId = !empty($sectionMeta['chapter_checkpoint_id']) ? (int) $sectionMeta['chapter_checkpoint_id'] : 0;
        $targetLessonId = !empty($sectionMeta['chapter_check_lesson_id']) ? (int) $sectionMeta['chapter_check_lesson_id'] : 0;

        if ($targetLessonId <= 0) {
            foreach ($sectionLessons as $sl) {
                if (!empty($sl['is_chapter_check'])) {
                    $targetLessonId = (int) $sl['id'];
                    break;
                }
            }
        }

        $chk = null;
        $statusWhere = $allowAdminPreview ? "" : " AND status = 'published'";

        if ($targetChkId > 0) {
            $this->wpdb->last_error = '';
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT id, lesson_id, title, description, status, passing_percentage
                 FROM {$chkTable}
                 WHERE id = %d{$statusWhere}
                 LIMIT 1",
                $targetChkId
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                return array_merge($inPrep, ['status' => 'unavailable']);
            }
            if ($row && isset($sectionLessonIds[(int) $row['lesson_id']])) {
                $chk = $row;
            }
        } elseif ($targetLessonId > 0 && isset($sectionLessonIds[$targetLessonId])) {
            $this->wpdb->last_error = '';
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT id, lesson_id, title, description, status, passing_percentage
                 FROM {$chkTable}
                 WHERE lesson_id = %d{$statusWhere}
                 ORDER BY id DESC",
                $targetLessonId
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                return array_merge($inPrep, ['status' => 'unavailable']);
            }
            foreach (($rows ?: []) as $candidate) {
                if ($this->isCheckpointChapterScoped((int) $candidate['id'], $targetLessonId)) {
                    $chk = $candidate;
                    break;
                }
            }
            if (!$chk && !empty($rows)) {
                $chk = $rows[0];
            }
        } else {
            // Check if any checkpoint on any lesson in this section was explicitly authored with scope = 'chapter'
            $inIds = implode(',', array_keys($sectionLessonIds));
            $this->wpdb->last_error = '';
            $rows = $this->wpdb->get_results(
                "SELECT id, lesson_id, title, description, status, passing_percentage
                 FROM {$chkTable}
                 WHERE lesson_id IN ({$inIds}){$statusWhere}
                 ORDER BY id DESC",
                ARRAY_A
            );
            if (!empty($this->wpdb->last_error)) {
                return array_merge($inPrep, ['status' => 'unavailable']);
            }
            $candidateMetaMap = $this->getCheckpointMetaMany(array_map(static fn($c) => (int) $c['id'], $rows ?: []));
            foreach (($rows ?: []) as $candidate) {
                $cMeta = $candidateMetaMap[(int) $candidate['id']] ?? [];
                if (is_array($cMeta) && (($cMeta['scope'] ?? '') === 'chapter')) {
                    $chk = $candidate;
                    break;
                }
            }
        }

        if (!$chk) {
            return $inPrep;
        }

        $chkId = (int) $chk['id'];
        $hostLessonId = (int) $chk['lesson_id'];
        $this->wpdb->last_error = '';
        $qCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$qTable} WHERE checkpoint_id = %d",
            $chkId
        ));
        if (!empty($this->wpdb->last_error)) {
            return array_merge($inPrep, ['status' => 'unavailable']);
        }
        if ($qCount <= 0) {
            return $inPrep;
        }

        $previewParam = $allowAdminPreview ? '&preview=1' : '';
        $url = site_url('/dashboard/courses/lesson/' . $hostLessonId . '?tab=checkpoint&scope=chapter' . $previewParam);

        $firstAtt = null;
        if ($studentId > 0) {
            $this->wpdb->last_error = '';
            $firstAtt = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT correct_count, total_questions, score_percentage
                 FROM {$attTable}
                 WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = 1 AND status = 'completed'
                 LIMIT 1",
                $studentId,
                $chkId
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                return array_merge($inPrep, ['status' => 'unavailable']);
            }
        }

        return [
            'status'           => 'ok',
            'has_checkpoint'   => true,
            'checkpoint_id'    => $chkId,
            'lesson_id'        => $hostLessonId,
            'title'            => (string) ($chk['title'] ?? 'Chapter Check'),
            'description'      => (string) ($chk['description'] ?? ''),
            'attempted'        => (bool) $firstAtt,
            'correct_count'    => $firstAtt ? (int) $firstAtt['correct_count'] : 0,
            'total_questions'  => $firstAtt ? (int) $firstAtt['total_questions'] : $qCount,
            'score_percentage' => $firstAtt ? (float) $firstAtt['score_percentage'] : null,
            'url'              => $url,
        ];
    }

    protected function getStudentRankSnapshotRatings(int $studentId): array {
        if ($studentId <= 0) {
            return ['status' => 'ok', 'data' => []];
        }
        $utsTable = $this->wpdb->prefix . 'cnm_universal_tool_states';
        $this->wpdb->last_error = '';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT data, updated_at FROM {$utsTable} WHERE student_id = %d AND (tool_key = 'rank_snapshot' OR tool_type = 'rank_snapshot') ORDER BY updated_at DESC LIMIT 1",
            $studentId
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            return [
                'status'     => 'unavailable',
                'data'       => [],
                'updated_at' => null,
            ];
        }
        if (!$row || empty($row['data'])) {
            return ['status' => 'ok', 'data' => []];
        }
        $decoded = json_decode((string) $row['data'], true);
        if (!is_array($decoded)) {
            return ['status' => 'ok', 'data' => []];
        }
        return [
            'status'     => 'ok',
            'data'       => $decoded,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }

    protected function resolveChapterSelfRating(array $studentRatings, ?string $chapterKey, string $fallbackTitle = ''): ?array {
        if (($studentRatings['status'] ?? 'ok') === 'unavailable') {
            return [
                'status' => 'unavailable',
                'rating' => null,
            ];
        }
        if (empty($studentRatings['data']) || empty($chapterKey)) {
            return null;
        }
        $data = $studentRatings['data'];
        $updatedAt = $studentRatings['updated_at'] ?? null;
        $updatedLabel = $updatedAt ? date('j M', strtotime((string) $updatedAt)) : null;

        $chapters = $data['chapters'] ?? ($data['ratings'] ?? []);
        if (!is_array($chapters)) {
            return null;
        }

        // Canonical chapter key (MD5 hash) matching only - no title-based guessing
        foreach ($chapters as $key => $entry) {
            $entryKey = is_array($entry) ? ($entry['chapter_key'] ?? (string) $key) : (string) $key;
            $rating = is_array($entry) ? ($entry['rating'] ?? ($entry['grade'] ?? null)) : (is_string($entry) ? $entry : null);

            if ($entryKey === $chapterKey && !empty($rating)) {
                $itemUpdatedAt = is_array($entry) && !empty($entry['updated_at']) ? $entry['updated_at'] : $updatedAt;
                $itemLabel = $itemUpdatedAt ? date('j M', strtotime((string) $itemUpdatedAt)) : $updatedLabel;
                return [
                    'rating'        => strtoupper((string) $rating),
                    'updated_label' => $itemLabel,
                    'updated_at'    => $itemUpdatedAt,
                ];
            }
        }

        return null;
    }

    /**
     * Get the single most recently accessed lesson across a set of accessible courses for Continue Learning.
     * Orders strictly by last_played_at DESC, preserving real activity timestamps and saved resume positions.
     */
    public function getMostRecentAccessedLessonForStudent(int $studentId, array $courseIds = []): ?array {
        if ($studentId <= 0 || empty($courseIds)) {
            return null;
        }
        $validIds = array_filter(array_map('intval', $courseIds), fn($id) => $id > 0);
        if (empty($validIds)) {
            return null;
        }
        $inCourses = implode(',', $validIds);

        $this->wpdb->last_error = '';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT p.lesson_id, p.course_id, p.last_position_seconds, p.watched_seconds, p.is_completed, p.last_played_at,
                    l.title as lesson_title, l.duration_seconds, l.section_id,
                    c.title as course_title, c.product_code
             FROM {$this->tableProgress} p
             JOIN {$this->tableLessons} l ON p.lesson_id = l.id
             JOIN {$this->tableCourses} c ON p.course_id = c.id
             WHERE p.student_id = %d
               AND p.course_id IN ({$inCourses})
               AND l.status = 'published'
               AND c.status = 'published'" . self::studentVisibleCourseSqlFilter('c') . "
               AND (p.last_position_seconds > 0 OR p.watched_seconds > 0 OR p.is_completed = 1)
             ORDER BY p.last_played_at DESC, p.updated_at DESC
             LIMIT 1",
            $studentId
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error fetching most recent accessed lesson: ' . $this->wpdb->last_error);
        }

        if (!$row) {
            return null;
        }

        $secTitle = '';
        if (!empty($row['section_id'])) {
            $secObj = $this->getSectionById((int) $row['section_id']);
            $secTitle = $secObj ? (string) $secObj->title : '';
        }

        $courseMeta = $this->getCourseMeta((int) $row['course_id']);
        $tax = $this->resolveAcademicTaxonomy(
            null,
            null,
            !empty($courseMeta['subject_id']) ? (int) $courseMeta['subject_id'] : null
        );

        return [
            'id'                      => (int) $row['lesson_id'],
            'title'                   => (string) $row['lesson_title'],
            'course_id'               => (int) $row['course_id'],
            'course_title'            => (string) $row['course_title'],
            'subject_name'            => $tax['subject_name'] ?? null,
            'section_id'              => (int) ($row['section_id'] ?? 0),
            'section_title'           => $secTitle !== '' ? $secTitle : ($row['course_title'] ?? 'Concepts'),
            'last_position_seconds'   => (int) ($row['last_position_seconds'] ?? 0),
            'resume_position_seconds' => (int) ($row['last_position_seconds'] ?? 0),
            'duration_seconds'        => (int) ($row['duration_seconds'] ?? 0),
            'watched_seconds'         => (float) ($row['watched_seconds'] ?? 0),
            'is_completed'            => !empty($row['is_completed']),
            'last_played_at'          => $row['last_played_at'] ?? null,
        ];
    }

    /**
     * Truthfully deduce if a student has any recorded activity across accessible courses:
     * progress, saved bookmarks, submitted doubts, or completed checks.
     */
    public function hasStudentActivity(int $studentId, array $courseIds = []): bool {
        if ($studentId <= 0) {
            return false;
        }
        $validIds = array_filter(array_map('intval', $courseIds), fn($id) => $id > 0);
        $inCourses = !empty($validIds) ? implode(',', $validIds) : '';

        // 1. Lecture progress
        $progressSql = "SELECT COUNT(*) FROM {$this->tableProgress} WHERE student_id = %d AND (last_position_seconds > 0 OR watched_seconds > 0 OR is_completed = 1)";
        if ($inCourses !== '') {
            $progressSql .= " AND course_id IN ({$inCourses})";
        }
        $this->wpdb->last_error = '';
        $progCount = (int) $this->wpdb->get_var($this->wpdb->prepare($progressSql, $studentId));
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error checking student progress: ' . $this->wpdb->last_error);
        }
        if ($progCount > 0) {
            return true;
        }

        // 2. Bookmarks
        $bmTable = $this->wpdb->prefix . 'cnm_lesson_bookmarks';
        if ($this->tableExists($bmTable)) {
            $this->wpdb->last_error = '';
            $bmCount = (int) $this->wpdb->get_var($this->wpdb->prepare("SELECT COUNT(*) FROM {$bmTable} WHERE student_id = %d", $studentId));
            if (!empty($this->wpdb->last_error)) {
                throw new \RuntimeException('Database error checking student bookmarks: ' . $this->wpdb->last_error);
            }
            if ($bmCount > 0) {
                return true;
            }
        }

        // 3. Doubts
        $doubtTable = $this->wpdb->prefix . 'cnm_doubts';
        if ($this->tableExists($doubtTable)) {
            $this->wpdb->last_error = '';
            $dCount = (int) $this->wpdb->get_var($this->wpdb->prepare("SELECT COUNT(*) FROM {$doubtTable} WHERE student_id = %d", $studentId));
            if (!empty($this->wpdb->last_error)) {
                throw new \RuntimeException('Database error checking student doubts: ' . $this->wpdb->last_error);
            }
            if ($dCount > 0) {
                return true;
            }
        }

        // 4. Completed checkpoint attempts
        $attTable = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        if ($this->tableExists($attTable)) {
            $this->wpdb->last_error = '';
            $attCount = (int) $this->wpdb->get_var($this->wpdb->prepare("SELECT COUNT(*) FROM {$attTable} WHERE student_id = %d AND status = 'completed'", $studentId));
            if (!empty($this->wpdb->last_error)) {
                throw new \RuntimeException('Database error checking student checkpoint attempts: ' . $this->wpdb->last_error);
            }
            if ($attCount > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Build the RECONNECT Slice 5A Concept Library payload for an entitled student.
     *
     * Returns only published resources (Concept Visuals, Formula Charts, and Handbook Sections)
     * from published, entitled RECONNECT courses and lessons. Separates available resources from
     * configured-but-unavailable resources so the UI can distinguish loading, no matches,
     * unavailable resources, and query failures honestly.
     *
     * @param int   $studentId
     * @param array $filters          Optional filters: ['subject' => string, 'chapter' => string, 'type' => string, 'q' => string]
     * @param bool  $allowAdminPreview
     * @param bool  $includeFixtures
     * @return array
     */
    public function getConceptLibraryForStudent(
        int $studentId,
        array $filters = [],
        bool $allowAdminPreview = false,
        bool $includeFixtures = false
    ): array {
        if ($studentId <= 0 && !$allowAdminPreview) {
            return [
                'status'                => 'ok',
                'resources'             => [],
                'unavailable_resources' => [],
                'facets'                => [
                    'subjects' => [],
                    'chapters' => [],
                    'types'    => [
                        'all'           => 0,
                        'visual'        => 0,
                        'formula_chart' => 0,
                        'handbook'      => 0,
                    ],
                ],
                'active_filters'        => [
                    'subject' => 'all',
                    'chapter' => 'all',
                    'type'    => 'all',
                    'q'       => '',
                ],
                'total_unfiltered'      => 0,
                'total_matched'         => 0,
                'total_unavailable'     => 0,
            ];
        }

        $fixtureClause = $includeFixtures ? "" : self::studentVisibleCourseSqlFilter();
        $courseStatusClause = $allowAdminPreview ? "" : "status = 'published'";
        $whereSql = $courseStatusClause !== '' ? "WHERE {$courseStatusClause}{$fixtureClause}" : ("WHERE 1=1{$fixtureClause}");

        $this->wpdb->last_error = '';
        $courses = $this->wpdb->get_results(
            "SELECT * FROM {$this->tableCourses} {$whereSql} ORDER BY sort_order ASC, id ASC"
        ) ?: [];
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database error loading courses for Concept Library: ' . $this->wpdb->last_error);
        }

        // Normalize requested filters
        $rawSubj = isset($filters['subject']) && is_string($filters['subject']) ? trim(sanitize_text_field($filters['subject'])) : 'all';
        $activeSubj = ($rawSubj === '' || strtolower($rawSubj) === 'all') ? 'all' : strtolower($rawSubj);

        $rawChap = isset($filters['chapter']) && is_string($filters['chapter']) ? trim(sanitize_text_field($filters['chapter'])) : 'all';
        $activeChap = ($rawChap === '' || strtolower($rawChap) === 'all') ? 'all' : strtolower($rawChap);

        $rawType = isset($filters['type']) && is_string($filters['type']) ? strtolower(trim(sanitize_text_field($filters['type']))) : 'all';
        if (in_array($rawType, ['concept_visual', 'visual', 'visuals'], true)) {
            $activeType = 'visual';
        } elseif (in_array($rawType, ['formula_resource', 'formula_chart', 'formula', 'formulas', 'formula-chart'], true)) {
            $activeType = 'formula_chart';
        } elseif (in_array($rawType, ['handbook_section', 'handbook', 'handbooks'], true)) {
            $activeType = 'handbook';
        } else {
            $activeType = 'all';
        }

        $rawQ = isset($filters['q']) && is_string($filters['q']) ? trim(sanitize_text_field($filters['q'])) : '';
        if (mb_strlen($rawQ) > 100) {
            $rawQ = mb_substr($rawQ, 0, 100);
        }
        $qLower = strtolower($rawQ);

        $allResources = [];
        $allUnavailable = [];
        $subjectsFacetMap = [];
        $chaptersFacetMap = [];

        $courseMetaMap = $this->getCourseMetaMany(array_map(static fn($c) => (int) $c->id, $courses));

        foreach ($courses as $course) {
            $productCode = strtolower(trim((string) ($course->product_code ?? 'reconnect')));
            // Concept Library belongs strictly to RECONNECT concept courses
            if ($productCode !== 'reconnect') {
                continue;
            }
            if (!$allowAdminPreview && !$this->entitlementRepo->hasAccess($studentId, (string) $course->product_code)) {
                continue;
            }

            $courseId = (int) $course->id;
            $courseMeta = $courseMetaMap[$courseId] ?? [];
            $courseTax = $this->resolveAcademicTaxonomy(
                null,
                null,
                !empty($courseMeta['subject_id']) ? (int) $courseMeta['subject_id'] : null
            );

            $sections = $this->getSectionsForCourse($courseId);
            $sectionMetaMap = $this->getSectionMetaMany(array_map(static fn($sec) => (int) $sec->id, $sections));
            $sectionsById = [];
            foreach ($sections as $sec) {
                $sId = (int) $sec->id;
                $sMeta = $sectionMetaMap[$sId] ?? [];
                $sTax = $this->resolveAcademicTaxonomy(
                    !empty($sMeta['sub_topic_id']) ? (int) $sMeta['sub_topic_id'] : null,
                    !empty($sMeta['topic_id']) ? (int) $sMeta['topic_id'] : null,
                    !empty($sMeta['subject_id']) ? (int) $sMeta['subject_id'] : (!empty($courseMeta['subject_id']) ? (int) $courseMeta['subject_id'] : null)
                );
                $sectionsById[$sId] = [
                    'id'           => $sId,
                    'title'        => (string) $sec->title,
                    'subject_name' => $sTax['subject_name'] ?? ($courseTax['subject_name'] ?? null),
                    'topic_name'   => $sTax['topic_name'] ?? (string) $sec->title,
                ];
            }

            $lessons = $this->getLessonsForCourse($courseId, !$allowAdminPreview);
            $lessonMetaMap = $this->getLessonMetaMany(array_map(static fn($lesson) => (int) $lesson->id, $lessons));
            foreach ($lessons as $lesson) {
                if (!$allowAdminPreview && (string) ($lesson->status ?? '') !== 'published') {
                    continue;
                }
                $lessonId = (int) $lesson->id;
                $lessonTitle = (string) ($lesson->title ?? ('Lesson #' . $lessonId));
                $secId = (int) ($lesson->section_id ?? 0);
                $secInfo = ($secId > 0 && isset($sectionsById[$secId])) ? $sectionsById[$secId] : null;

                $meta = $lessonMetaMap[$lessonId] ?? [];
                $effSubTopicId = !empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : null;
                $effTopicId    = !empty($meta['topic_id']) ? (int) $meta['topic_id'] : null;
                $effSubjectId  = !empty($meta['subject_id']) ? (int) $meta['subject_id'] : (!empty($courseMeta['subject_id']) ? (int) $courseMeta['subject_id'] : null);
                $lessonTax     = $this->resolveAcademicTaxonomy($effSubTopicId, $effTopicId, $effSubjectId);

                $subjectName = trim((string) (
                    $lessonTax['subject_name']
                    ?? ($secInfo['subject_name'] ?? null)
                    ?? ($courseTax['subject_name'] ?? null)
                    ?? ($meta['subject_name'] ?? ($courseMeta['subject_name'] ?? ''))
                ));
                if ($subjectName === '' && $effSubjectId !== null) {
                    $subjectIdMap = [
                        1 => 'Mathematics',
                        2 => 'Physics',
                        3 => 'Chemistry',
                        4 => 'Biology',
                    ];
                    if (isset($subjectIdMap[$effSubjectId])) {
                        $subjectName = $subjectIdMap[$effSubjectId];
                    }
                }
                if (strcasecmp($subjectName, 'Math') === 0) {
                    $subjectName = 'Mathematics';
                }
                if ($subjectName === '') {
                    $titleForSubj = (string) ($course->title ?? '');
                    if (stripos($titleForSubj, 'Physics') !== false) {
                        $subjectName = 'Physics';
                    } elseif (stripos($titleForSubj, 'Chemistry') !== false) {
                        $subjectName = 'Chemistry';
                    } elseif (stripos($titleForSubj, 'Mathematics') !== false || stripos($titleForSubj, 'Maths') !== false) {
                        $subjectName = 'Mathematics';
                    } elseif (stripos($titleForSubj, 'Biology') !== false) {
                        $subjectName = 'Biology';
                    } else {
                        $subjectName = 'General';
                    }
                }
                $subjectKey = strtolower(sanitize_title($subjectName));

                $chapterTitle = trim((string) (
                    $secInfo['title']
                    ?? ($lessonTax['topic_name'] ?? null)
                    ?? ($course->title ?? 'Chapter')
                ));
                if ($chapterTitle === '') {
                    $chapterTitle = (string) ($course->title ?? 'Chapter');
                }
                $chapterKey = ($secId > 0)
                    ? ('section_' . $secId)
                    : ('course_' . $courseId . '_' . strtolower(sanitize_title($chapterTitle)));

                if (!isset($subjectsFacetMap[$subjectKey])) {
                    $subjectsFacetMap[$subjectKey] = [
                        'key'               => $subjectKey,
                        'name'              => $subjectName,
                        'count'             => 0,
                        'unavailable_count' => 0,
                    ];
                }
                if (!isset($chaptersFacetMap[$chapterKey])) {
                    $chaptersFacetMap[$chapterKey] = [
                        'key'               => $chapterKey,
                        'section_id'        => $secId,
                        'course_id'         => $courseId,
                        'title'             => $chapterTitle,
                        'subject_key'       => $subjectKey,
                        'subject_name'      => $subjectName,
                        'count'             => 0,
                        'unavailable_count' => 0,
                    ];
                }

                // 1. Concept Visuals
                $validVisuals = $this->getValidatedLessonVisuals($lessonId, $meta, $allowAdminPreview);
                $unavailVisuals = $this->getUnavailableLessonVisuals($lessonId, $meta);

                foreach ($validVisuals as $vIdx => $vis) {
                    $visId = trim((string) ($vis['id'] ?? ('vis_' . $vIdx)));
                    if ($visId === '') {
                        $visId = 'vis_' . $vIdx;
                    }
                    $visTitle = trim((string) ($vis['title'] ?? ('Concept Diagram #' . ($vIdx + 1))));
                    $visCaption = trim((string) ($vis['caption'] ?? ''));
                    $visAlt = trim((string) ($vis['alt_text'] ?? $visTitle));
                    $labelTerms = [];
                    foreach (($vis['labels'] ?? []) as $lbl) {
                        if (!empty($lbl['term'])) {
                            $labelTerms[] = (string) $lbl['term'] . (!empty($lbl['detail']) ? (' (' . $lbl['detail'] . ')') : '');
                        }
                    }
                    $resourceKey = \CNM\Dashboard\Database\LessonBookmarkRepository::buildCanonicalResourceKey('concept_visual', $visId, 0);
                    $itemKey = 'l' . $lessonId . '_visual_' . sanitize_key($visId);
                    $searchBlob = strtolower(implode(' ', [
                        $visTitle,
                        $visCaption,
                        $visAlt,
                        implode(' ', $labelTerms),
                        $lessonTitle,
                        $chapterTitle,
                        $subjectName,
                        'concept visual diagram figure',
                    ]));

                    $allResources[] = [
                        'item_key'        => $itemKey,
                        'lesson_id'       => $lessonId,
                        'lesson_title'    => $lessonTitle,
                        'course_id'       => $courseId,
                        'course_title'    => (string) $course->title,
                        'section_id'      => $secId,
                        'chapter_key'     => $chapterKey,
                        'chapter_title'   => $chapterTitle,
                        'subject_key'     => $subjectKey,
                        'subject_name'    => $subjectName,
                        'type'            => 'visual',
                        'type_label'      => 'Concept Visual',
                        'reference_type'  => \CNM\Dashboard\Database\LessonBookmarkRepository::REF_CONCEPT_VISUAL,
                        'source_id'       => $visId,
                        'source_title'    => $visTitle,
                        'resource_key'    => $resourceKey,
                        'bookmark_lookup' => $lessonId . ':' . $resourceKey,
                        'title'           => $visTitle,
                        'summary'         => $visCaption !== '' ? $visCaption : $visAlt,
                        'badge_label'     => !empty($vis['label']) ? (string) $vis['label'] : 'Concept Diagram',
                        'preview_url'     => (string) ($vis['url'] ?? ''),
                        'labels'          => array_slice($labelTerms, 0, 4),
                        'status'          => 'available',
                        'open_tab'        => 'visuals',
                        'open_param_key'  => 'visual_id',
                        'open_param_val'  => $visId,
                        'open_params'     => [
                            'tab'       => 'visuals',
                            'visual_id' => $visId,
                        ],
                        'search_text'     => $searchBlob,
                    ];
                    $subjectsFacetMap[$subjectKey]['count']++;
                    $chaptersFacetMap[$chapterKey]['count']++;
                }

                foreach ($unavailVisuals as $uvIdx => $uVis) {
                    $uVisId = trim((string) ($uVis['id'] ?? ('vis_unavail_' . $uvIdx)));
                    if ($uVisId === '') {
                        $uVisId = 'vis_unavail_' . $uvIdx;
                    }
                    $uVisTitle = trim((string) ($uVis['title'] ?? 'Concept Diagram'));
                    $uVisCap = trim((string) ($uVis['caption'] ?? ''));
                    $searchBlob = strtolower(implode(' ', [
                        $uVisTitle,
                        $uVisCap,
                        $lessonTitle,
                        $chapterTitle,
                        $subjectName,
                        'concept visual diagram',
                    ]));
                    $allUnavailable[] = [
                        'item_key'       => 'l' . $lessonId . '_visual_unavail_' . sanitize_key($uVisId),
                        'lesson_id'      => $lessonId,
                        'lesson_title'   => $lessonTitle,
                        'course_id'      => $courseId,
                        'course_title'   => (string) $course->title,
                        'section_id'     => $secId,
                        'chapter_key'    => $chapterKey,
                        'chapter_title'  => $chapterTitle,
                        'subject_key'    => $subjectKey,
                        'subject_name'   => $subjectName,
                        'type'           => 'visual',
                        'type_label'     => 'Concept Visual',
                        'reference_type' => \CNM\Dashboard\Database\LessonBookmarkRepository::REF_CONCEPT_VISUAL,
                        'source_id'      => $uVisId,
                        'title'          => $uVisTitle,
                        'summary'        => $uVisCap !== '' ? $uVisCap : 'Registered concept visual is currently unavailable on disk or failed validation.',
                        'status'         => 'unavailable',
                        'reason'         => 'This concept visual is registered for this lesson, but its diagram file is currently unavailable.',
                        'status_message' => 'This concept visual is registered for this lesson, but its diagram file is currently unavailable.',
                        'open_tab'       => 'visuals',
                        'open_params'    => [
                            'tab'       => 'visuals',
                            'visual_id' => $uVisId,
                        ],
                        'search_text'    => $searchBlob,
                    ];
                    $subjectsFacetMap[$subjectKey]['unavailable_count']++;
                    $chaptersFacetMap[$chapterKey]['unavailable_count']++;
                }

                // 2. Formula Chart
                $rawFormulaChart = isset($meta['formula_chart']) && is_array($meta['formula_chart']) ? $meta['formula_chart'] : null;
                if ($rawFormulaChart !== null) {
                    $fcFormulas = $rawFormulaChart['formulas'] ?? ($rawFormulaChart['entries'] ?? []);
                    $isFcValid = !empty($fcFormulas) && is_array($fcFormulas) && empty($rawFormulaChart['unavailable']);
                    $fcTitle = trim((string) ($rawFormulaChart['title'] ?? ($lessonTitle . ' — Formula Chart')));
                    $fcSummary = trim((string) ($rawFormulaChart['summary'] ?? ($rawFormulaChart['overview'] ?? ($rawFormulaChart['axis_note'] ?? ''))));

                    if ($isFcValid) {
                        $formulaPreviews = [];
                        $formulaSearchParts = [];
                        foreach ($fcFormulas as $fIdx => $fEntry) {
                            $fLabel = trim((string) ($fEntry['label'] ?? ($fEntry['name'] ?? ('Formula ' . ($fIdx + 1)))));
                            $fExpr = trim((string) ($fEntry['expression'] ?? ''));
                            $fUnits = trim((string) ($fEntry['units'] ?? ''));
                            $fCond = trim((string) ($fEntry['conditions'] ?? ''));
                            $formulaPreviews[] = [
                                'id'         => !empty($fEntry['id']) ? (string) $fEntry['id'] : ('formula_' . $fIdx),
                                'label'      => $fLabel,
                                'expression' => $fExpr,
                                'units'      => $fUnits,
                            ];
                            $formulaSearchParts[] = $fLabel . ' ' . $fExpr . ' ' . $fUnits . ' ' . $fCond;
                        }
                        $firstFormula = $formulaPreviews[0] ?? null;
                        $primaryExpr = $firstFormula ? ($firstFormula['label'] . ': ' . $firstFormula['expression']) : '';
                        $resourceKey = \CNM\Dashboard\Database\LessonBookmarkRepository::buildCanonicalResourceKey('formula_resource', 'formula_chart', 0);
                        $itemKey = 'l' . $lessonId . '_formula_chart';
                        $searchBlob = strtolower(implode(' ', [
                            $fcTitle,
                            $fcSummary,
                            implode(' ', $formulaSearchParts),
                            $lessonTitle,
                            $chapterTitle,
                            $subjectName,
                            'formula chart equation relation units',
                        ]));

                        $allResources[] = [
                            'item_key'         => $itemKey,
                            'lesson_id'        => $lessonId,
                            'lesson_title'     => $lessonTitle,
                            'course_id'        => $courseId,
                            'course_title'     => (string) $course->title,
                            'section_id'       => $secId,
                            'chapter_key'      => $chapterKey,
                            'chapter_title'    => $chapterTitle,
                            'subject_key'      => $subjectKey,
                            'subject_name'     => $subjectName,
                            'type'             => 'formula_chart',
                            'type_label'       => 'Formula Chart',
                            'reference_type'   => \CNM\Dashboard\Database\LessonBookmarkRepository::REF_FORMULA_RESOURCE,
                            'source_id'        => 'formula_chart',
                            'source_title'     => $fcTitle,
                            'resource_key'     => $resourceKey,
                            'bookmark_lookup'  => $lessonId . ':' . $resourceKey,
                            'title'            => $fcTitle,
                            'summary'          => $fcSummary !== '' ? $fcSummary : $primaryExpr,
                            'formula_previews' => array_slice($formulaPreviews, 0, 3),
                            'formulas_preview' => array_slice($formulaPreviews, 0, 3),
                            'formula_count'    => count($formulaPreviews),
                            'status'           => 'available',
                            'open_tab'         => 'formula-chart',
                            'open_param_key'   => 'formula_id',
                            'open_param_val'   => 'formula_chart',
                            'open_params'      => [
                                'tab'        => 'formula-chart',
                                'formula_id' => 'formula_chart',
                            ],
                            'search_text'      => $searchBlob,
                        ];
                        $subjectsFacetMap[$subjectKey]['count']++;
                        $chaptersFacetMap[$chapterKey]['count']++;
                    } else {
                        $searchBlob = strtolower(implode(' ', [
                            $fcTitle,
                            $fcSummary,
                            $lessonTitle,
                            $chapterTitle,
                            $subjectName,
                            'formula chart',
                        ]));
                        $allUnavailable[] = [
                            'item_key'       => 'l' . $lessonId . '_formula_chart_unavail',
                            'lesson_id'      => $lessonId,
                            'lesson_title'   => $lessonTitle,
                            'course_id'      => $courseId,
                            'course_title'   => (string) $course->title,
                            'section_id'     => $secId,
                            'chapter_key'    => $chapterKey,
                            'chapter_title'  => $chapterTitle,
                            'subject_key'    => $subjectKey,
                            'subject_name'   => $subjectName,
                            'type'           => 'formula_chart',
                            'type_label'     => 'Formula Chart',
                            'reference_type' => \CNM\Dashboard\Database\LessonBookmarkRepository::REF_FORMULA_RESOURCE,
                            'source_id'      => 'formula_chart',
                            'title'          => $fcTitle,
                            'summary'        => 'This formula chart is registered for this lesson, but its structured entries are currently unavailable.',
                            'status'         => 'unavailable',
                            'reason'         => 'This formula chart is registered for this lesson, but its content is currently unavailable.',
                            'status_message' => 'This formula chart is registered for this lesson, but its content is currently unavailable.',
                            'open_tab'       => 'formula-chart',
                            'open_params'    => [
                                'tab'        => 'formula-chart',
                                'formula_id' => 'formula_chart',
                            ],
                            'search_text'    => $searchBlob,
                        ];
                        $subjectsFacetMap[$subjectKey]['unavailable_count']++;
                        $chaptersFacetMap[$chapterKey]['unavailable_count']++;
                    }
                }

                // 3. Handbook Sections
                $hasPdfMeta = !empty($meta['resource_filename']);
                $hasValidPdf = $hasPdfMeta && $this->checkProtectedResourceExists((string) $meta['resource_filename']);
                $hbPayload = $this->buildLessonHandbookPayload($lessonId, $meta, $hasValidPdf, $allowAdminPreview);
                $rawHandbook = isset($meta['handbook']) && is_array($meta['handbook']) ? $meta['handbook'] : null;
                $hbSections = ($hbPayload && !empty($hbPayload['sections']) && is_array($hbPayload['sections']))
                    ? $hbPayload['sections']
                    : [];

                if (!empty($hbSections)) {
                    $hbMainTitle = trim((string) ($hbPayload['title'] ?? ($lessonTitle . ' Handbook')));
                    foreach ($hbSections as $sIdx => $hbSec) {
                        $secItemId = trim((string) ($hbSec['id'] ?? ('sec-' . ($sIdx + 1))));
                        if ($secItemId === '') {
                            $secItemId = 'sec-' . ($sIdx + 1);
                        }
                        $secHeading = trim((string) ($hbSec['heading'] ?? ($hbSec['title'] ?? ('Section ' . ($sIdx + 1)))));
                        $plainBody = trim(wp_strip_all_tags((string) ($hbSec['content'] ?? ($hbSec['body'] ?? ''))));
                        $takeaway = trim((string) ($hbSec['key_takeaway'] ?? ''));
                        $formulaNote = trim((string) ($hbSec['formula_note'] ?? ''));
                        $excerpt = $takeaway !== ''
                            ? $takeaway
                            : ($plainBody !== '' ? mb_strimwidth($plainBody, 0, 160, '...') : $hbMainTitle);

                        $resourceKey = \CNM\Dashboard\Database\LessonBookmarkRepository::buildCanonicalResourceKey('handbook_section', $secItemId, 0);
                        $itemKey = 'l' . $lessonId . '_hb_' . sanitize_key($secItemId);
                        $searchBlob = strtolower(implode(' ', [
                            $secHeading,
                            $hbMainTitle,
                            $plainBody,
                            $takeaway,
                            $formulaNote,
                            $lessonTitle,
                            $chapterTitle,
                            $subjectName,
                            'handbook section note takeaway',
                        ]));

                        $allResources[] = [
                            'item_key'        => $itemKey,
                            'lesson_id'       => $lessonId,
                            'lesson_title'    => $lessonTitle,
                            'course_id'       => $courseId,
                            'course_title'    => (string) $course->title,
                            'section_id'      => $secId,
                            'chapter_key'     => $chapterKey,
                            'chapter_title'   => $chapterTitle,
                            'subject_key'     => $subjectKey,
                            'subject_name'    => $subjectName,
                            'type'            => 'handbook',
                            'type_label'      => 'Handbook',
                            'reference_type'  => \CNM\Dashboard\Database\LessonBookmarkRepository::REF_HANDBOOK_SECTION,
                            'source_id'       => $secItemId,
                            'source_title'    => $secHeading,
                            'resource_key'    => $resourceKey,
                            'bookmark_lookup' => $lessonId . ':' . $resourceKey,
                            'title'           => $secHeading,
                            'handbook_title'  => $hbMainTitle,
                            'summary'         => $excerpt,
                            'badge_label'     => 'Handbook Section ' . ($sIdx + 1),
                            'formula_note'    => $formulaNote,
                            'key_takeaway'    => $takeaway,
                            'has_pdf'         => $hasValidPdf,
                            'status'          => 'available',
                            'open_tab'        => 'handbook',
                            'open_param_key'  => 'section_id',
                            'open_param_val'  => $secItemId,
                            'open_params'     => [
                                'tab'        => 'handbook',
                                'section_id' => $secItemId,
                            ],
                            'search_text'     => $searchBlob,
                        ];
                        $subjectsFacetMap[$subjectKey]['count']++;
                        $chaptersFacetMap[$chapterKey]['count']++;
                    }
                } elseif ($rawHandbook !== null || $hasPdfMeta) {
                    $unavailHbTitle = trim((string) ($rawHandbook['title'] ?? ($meta['resource_title'] ?? ($lessonTitle . ' Handbook'))));
                    if ($hasValidPdf && empty($hbSections)) {
                        // Valid printable PDF only without structured sections
                        $resourceKey = \CNM\Dashboard\Database\LessonBookmarkRepository::buildCanonicalResourceKey('handbook_section', 'handbook_pdf', 0);
                        $itemKey = 'l' . $lessonId . '_hb_pdf';
                        $searchBlob = strtolower(implode(' ', [
                            $unavailHbTitle,
                            $lessonTitle,
                            $chapterTitle,
                            $subjectName,
                            'handbook pdf',
                        ]));
                        $allResources[] = [
                            'item_key'        => $itemKey,
                            'lesson_id'       => $lessonId,
                            'lesson_title'    => $lessonTitle,
                            'course_id'       => $courseId,
                            'course_title'    => (string) $course->title,
                            'section_id'      => $secId,
                            'chapter_key'     => $chapterKey,
                            'chapter_title'   => $chapterTitle,
                            'subject_key'     => $subjectKey,
                            'subject_name'    => $subjectName,
                            'type'            => 'handbook',
                            'type_label'      => 'Handbook',
                            'reference_type'  => \CNM\Dashboard\Database\LessonBookmarkRepository::REF_HANDBOOK_SECTION,
                            'source_id'       => 'handbook_pdf',
                            'resource_key'    => $resourceKey,
                            'bookmark_lookup' => $lessonId . ':' . $resourceKey,
                            'title'           => $unavailHbTitle,
                            'handbook_title'  => $unavailHbTitle,
                            'summary'         => 'Printable concept handbook PDF supplement.',
                            'formula_note'    => '',
                            'key_takeaway'    => '',
                            'has_pdf'         => true,
                            'status'          => 'available',
                            'open_tab'        => 'handbook',
                            'open_params'     => [
                                'tab' => 'handbook',
                            ],
                            'search_text'     => $searchBlob,
                        ];
                        $subjectsFacetMap[$subjectKey]['count']++;
                        $chaptersFacetMap[$chapterKey]['count']++;
                    } else {
                        $searchBlob = strtolower(implode(' ', [
                            $unavailHbTitle,
                            $lessonTitle,
                            $chapterTitle,
                            $subjectName,
                            'handbook',
                        ]));
                        $allUnavailable[] = [
                            'item_key'       => 'l' . $lessonId . '_hb_unavail',
                            'lesson_id'      => $lessonId,
                            'lesson_title'   => $lessonTitle,
                            'course_id'      => $courseId,
                            'course_title'   => (string) $course->title,
                            'section_id'     => $secId,
                            'chapter_key'    => $chapterKey,
                            'chapter_title'  => $chapterTitle,
                            'subject_key'    => $subjectKey,
                            'subject_name'   => $subjectName,
                            'type'           => 'handbook',
                            'type_label'     => 'Handbook',
                            'reference_type' => \CNM\Dashboard\Database\LessonBookmarkRepository::REF_HANDBOOK_SECTION,
                            'source_id'      => 'sec-1',
                            'title'          => $unavailHbTitle,
                            'summary'        => 'This Concept Handbook is registered for this lesson, but its content or file is currently unavailable.',
                            'status'         => 'unavailable',
                            'reason'         => 'This Concept Handbook is registered for this lesson, but its file or sections could not be loaded.',
                            'status_message' => 'This Concept Handbook is registered for this lesson, but its file or sections could not be loaded.',
                            'open_tab'       => 'handbook',
                            'open_params'    => [
                                'tab' => 'handbook',
                            ],
                            'search_text'    => $searchBlob,
                        ];
                        $subjectsFacetMap[$subjectKey]['unavailable_count']++;
                        $chaptersFacetMap[$chapterKey]['unavailable_count']++;
                    }
                }
            }
        }

        // Compute type counts and filter matched resources
        $typeCounts = [
            'all'           => 0,
            'visual'        => 0,
            'formula_chart' => 0,
            'handbook'      => 0,
        ];

        $matchedResources = [];
        foreach ($allResources as $resItem) {
            $matchSubj = ($activeSubj === 'all')
                || ($resItem['subject_key'] === $activeSubj)
                || (strtolower($resItem['subject_name']) === $activeSubj);
            $matchChap = ($activeChap === 'all')
                || (strtolower($resItem['chapter_key']) === $activeChap)
                || (strtolower($resItem['chapter_title']) === $activeChap)
                || ((string) $resItem['section_id'] === $activeChap)
                || ('section_' . (string) $resItem['section_id'] === $activeChap)
                || ('sec_' . (string) $resItem['section_id'] === $activeChap);
            $matchQ = ($qLower === '') || (strpos($resItem['search_text'], $qLower) !== false);

            if ($matchSubj && $matchChap && $matchQ) {
                $typeCounts['all']++;
                if (isset($typeCounts[$resItem['type']])) {
                    $typeCounts[$resItem['type']]++;
                }
            }

            $matchType = ($activeType === 'all') || ($resItem['type'] === $activeType);
            if ($matchSubj && $matchChap && $matchType && $matchQ) {
                $resCopy = $resItem;
                unset($resCopy['search_text']);
                $matchedResources[] = $resCopy;
            }
        }

        $matchedUnavailable = [];
        foreach ($allUnavailable as $unavailItem) {
            $matchSubj = ($activeSubj === 'all')
                || ($unavailItem['subject_key'] === $activeSubj)
                || (strtolower($unavailItem['subject_name']) === $activeSubj);
            $matchChap = ($activeChap === 'all')
                || (strtolower($unavailItem['chapter_key']) === $activeChap)
                || (strtolower($unavailItem['chapter_title']) === $activeChap)
                || ((string) $unavailItem['section_id'] === $activeChap)
                || ('section_' . (string) $unavailItem['section_id'] === $activeChap)
                || ('sec_' . (string) $unavailItem['section_id'] === $activeChap);
            $matchType = ($activeType === 'all') || ($unavailItem['type'] === $activeType);
            $matchQ = ($qLower === '') || (strpos($unavailItem['search_text'], $qLower) !== false);

            if ($matchSubj && $matchChap && $matchType && $matchQ) {
                $uCopy = $unavailItem;
                unset($uCopy['search_text']);
                $matchedUnavailable[] = $uCopy;
            }
        }

        // Filter chapters facet to chapters that have available or unavailable resources and belong to the selected subject
        $chaptersFacet = [];
        foreach ($chaptersFacetMap as $cFacet) {
            if ($cFacet['count'] <= 0 && empty($cFacet['unavailable_count'])) {
                continue;
            }
            if ($activeSubj !== 'all' && $cFacet['subject_key'] !== $activeSubj && strtolower($cFacet['subject_name']) !== $activeSubj) {
                continue;
            }
            $chaptersFacet[] = $cFacet;
        }

        $subjectsFacet = array_values(array_filter($subjectsFacetMap, static function (array $s): bool {
            return $s['count'] > 0 || !empty($s['unavailable_count']);
        }));

        $allCleanResources = [];
        foreach ($allResources as $ar) {
            $arCopy = $ar;
            unset($arCopy['search_text']);
            $allCleanResources[] = $arCopy;
        }

        return [
            'status'                => 'ok',
            'resources'             => $matchedResources,
            'all_resources'         => $allCleanResources,
            'unavailable_resources' => $matchedUnavailable,
            'subjects'              => $subjectsFacet,
            'chapters'              => $chaptersFacet,
            'type_counts'           => $typeCounts,
            'facets'                => [
                'subjects' => $subjectsFacet,
                'chapters' => $chaptersFacet,
                'types'    => $typeCounts,
            ],
            'active_filters'        => [
                'subject' => $activeSubj,
                'chapter' => $activeChap,
                'type'    => $activeType,
                'q'       => $rawQ,
            ],
            'has_active_filters'    => ($activeSubj !== 'all' || $activeChap !== 'all' || $activeType !== 'all'),
            'has_search_query'      => ($rawQ !== ''),
            'total_published'       => count($allResources),
            'filtered_count'        => count($matchedResources),
            'unavailable_count'     => count($matchedUnavailable),
            'total_unfiltered'      => count($allResources),
            'total_matched'         => count($matchedResources),
            'total_unavailable'     => count($matchedUnavailable),
        ];
    }

    /**
     * Check if a database table exists safely.
     */
    protected function tableExists(string $tableName): bool {
        $this->wpdb->last_error = '';
        $found = $this->wpdb->get_var($this->wpdb->prepare("SHOW TABLES LIKE %s", $tableName));
        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException("Database error inspecting table {$tableName}: " . $this->wpdb->last_error);
        }
        return is_string($found) && strcasecmp($found, $tableName) === 0;
    }
}
