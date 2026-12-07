<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Reconnect;

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\CheckpointRepository;
use wpdb;
use InvalidArgumentException;
use RuntimeException;

/**
 * RECONNECT Authoring Pipeline Service
 *
 * Authoritative service managing RECONNECT concept lesson authoring, metadata,
 * publishing readiness gates, and student preview simulation.
 *
 * Uses canonical CNM tables:
 * - wp_cnm_courses
 * - wp_cnm_course_sections
 * - wp_cnm_course_lessons
 * - Lesson metadata via CourseRepository::getLessonMeta / saveLessonMeta
 */
class ReconnectAuthoringService {
    protected CourseRepository $courseRepo;
    protected CheckpointRepository $checkpointRepo;
    protected wpdb $wpdb;

    protected string $tableCourses;
    protected string $tableSections;
    protected string $tableLessons;

    public function __construct(
        CourseRepository $courseRepo,
        CheckpointRepository $checkpointRepo,
        ?wpdb $wpdb = null
    ) {
        global $wpdb;
        $this->courseRepo     = $courseRepo;
        $this->checkpointRepo = $checkpointRepo;
        $this->wpdb           = $wpdb ?? $GLOBALS['wpdb'];

        $this->tableCourses  = $this->wpdb->prefix . 'cnm_courses';
        $this->tableSections = $this->wpdb->prefix . 'cnm_course_sections';
        $this->tableLessons  = $this->wpdb->prefix . 'cnm_course_lessons';
    }

    /**
     * Helper: Verify that a lesson belongs to a RECONNECT course.
     *
     * @param int $lessonId
     * @return array<string, mixed>|null Lesson row with course data, or null if invalid
     */
    public function getReconnectLessonRow(int $lessonId): ?array {
        if ($lessonId <= 0) return null;

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT l.*, s.course_id, s.title as section_title, c.title as course_title, c.product_code
             FROM {$this->tableLessons} l
             JOIN {$this->tableSections} s ON l.section_id = s.id
             JOIN {$this->tableCourses} c ON l.course_id = c.id
             WHERE l.id = %d AND LOWER(c.product_code) = 'reconnect'",
            $lessonId
        ), ARRAY_A);

        return $row ?: null;
    }

    /**
     * Get all RECONNECT courses, sections, and lessons with pipeline status.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAuthoringTree(): array {
        $courses = $this->wpdb->get_results(
            "SELECT id, title, slug, description, status, product_code, is_test_fixture, created_at, updated_at
             FROM {$this->tableCourses}
             WHERE LOWER(product_code) = 'reconnect'
             ORDER BY title ASC",
            ARRAY_A
        ) ?: [];

        usort($courses, static function (array $a, array $b): int {
            $fixA = CourseRepository::isFixtureLikeCourseRow($a) ? 1 : 0;
            $fixB = CourseRepository::isFixtureLikeCourseRow($b) ? 1 : 0;
            if ($fixA !== $fixB) {
                return $fixA <=> $fixB;
            }
            return strcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
        });

        $result = [];
        foreach ($courses as $c) {
            $courseId = (int) $c['id'];
            $isFixture = CourseRepository::isFixtureLikeCourseRow($c);
            $sections = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT id, course_id, title, sort_order
                 FROM {$this->tableSections}
                 WHERE course_id = %d
                 ORDER BY sort_order ASC, id ASC",
                $courseId
            ), ARRAY_A) ?: [];

            $sectionsTree = [];
            foreach ($sections as $s) {
                $secId = (int) $s['id'];
                $lessons = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT l.id, l.course_id, l.section_id, l.title, l.slug, l.status, l.sort_order, l.created_at, l.updated_at
                     FROM {$this->tableLessons} l
                     WHERE l.section_id = %d
                     ORDER BY l.sort_order ASC, l.id ASC",
                    $secId
                ), ARRAY_A) ?: [];

                $lessonSummaries = [];
                foreach ($lessons as $l) {
                    $lId = (int) $l['id'];
                    $validation = $this->validateLesson($lId);
                    $gatesPassed = 0;
                    foreach ((array) ($validation['gates'] ?? []) as $g) {
                        if (!empty($g['passed'])) {
                            $gatesPassed++;
                        }
                    }
                    $lessonSummaries[] = [
                        'id'              => $lId,
                        'title'           => (string) $l['title'],
                        'slug'            => (string) $l['slug'],
                        'status'          => (string) $l['status'],
                        'sort_order'      => (int) $l['sort_order'],
                        'can_publish'     => $validation['can_publish'],
                        'gates_passed'    => $gatesPassed,
                        'gates_total'     => 6,
                        'error_count'     => count($validation['errors']),
                        'warning_count'   => count($validation['warnings']),
                        'is_fixture_like' => $isFixture,
                    ];
                }

                $sectionsTree[] = [
                    'id'         => $secId,
                    'title'      => (string) $s['title'],
                    'sort_order' => (int) $s['sort_order'],
                    'lessons'    => $lessonSummaries,
                ];
            }

            $result[] = [
                'id'              => $courseId,
                'title'           => (string) $c['title'],
                'slug'            => (string) $c['slug'],
                'status'          => (string) $c['status'],
                'product_code'    => (string) $c['product_code'],
                'is_fixture_like' => $isFixture,
                'sections'        => $sectionsTree,
            ];
        }

        return $result;
    }

    /**
     * Get complete authoring details for a RECONNECT lesson.
     *
     * @param int $lessonId
     * @return array<string, mixed>|null
     */
    public function getLessonAuthoringData(int $lessonId): ?array {
        $lesson = $this->getReconnectLessonRow($lessonId);
        if (!$lesson) {
            return null;
        }

        // Canonical lesson meta from CourseRepository
        $meta = $this->courseRepo->getLessonMeta($lessonId);

        // Subtopic taxonomy mapping
        $subTopicId = !empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : 0;
        $taxonomyMapping = null;
        if ($subTopicId > 0) {
            $p = $this->wpdb->prefix;
            $taxRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT st.sub_topic_id, st.sub_topic_name, t.topic_id, t.topic_name, subj.subject_id, subj.subject_name
                 FROM {$p}cnm_academic_sub_topics st
                 LEFT JOIN {$p}cnm_academic_topics t ON st.topic_id = t.topic_id
                 LEFT JOIN {$p}cnm_academic_subjects subj ON t.subject_id = subj.subject_id
                 WHERE st.sub_topic_id = %d",
                $subTopicId
            ), ARRAY_A);
            if ($taxRow) {
                $taxonomyMapping = $taxRow;
            }
        }

        // Canonical linked practice lesson
        $linkedPracticeId = !empty($meta['linked_practice_lesson_id']) ? (int) $meta['linked_practice_lesson_id'] : 0;
        $linkedPractice = null;
        if ($linkedPracticeId > 0) {
            $lpRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT l.id, l.title, l.status, c.title as course_title, c.product_code
                 FROM {$this->tableLessons} l
                 JOIN {$this->tableSections} s ON l.section_id = s.id
                 JOIN {$this->tableCourses} c ON l.course_id = c.id
                 WHERE l.id = %d",
                $linkedPracticeId
            ), ARRAY_A);
            if ($lpRow) {
                $linkedPractice = [
                    'id'           => (int) $lpRow['id'],
                    'title'        => (string) $lpRow['title'],
                    'status'       => (string) $lpRow['status'],
                    'course_title' => (string) $lpRow['course_title'],
                    'product_code' => (string) $lpRow['product_code'],
                ];
            }
        }

        // Concept Visuals
        $visuals = !empty($meta['visuals']) && is_array($meta['visuals']) ? $meta['visuals'] : [];

        // Formula Cards (with conditions)
        $formulaCards = !empty($meta['formula_cards']) && is_array($meta['formula_cards']) ? $meta['formula_cards'] : [];
        if (empty($formulaCards) && !empty($meta['formula_chart']['formulas'])) {
            $formulaCards = $meta['formula_chart']['formulas'];
        }

        // Handbook Sections
        $handbook = !empty($meta['handbook']['sections']) && is_array($meta['handbook']['sections'])
            ? $meta['handbook']['sections']
            : (!empty($meta['handbook']) && is_array($meta['handbook']) ? $meta['handbook'] : []);

        // Predict-Explore-Explain (PEE) Specification
        $peeSpec = !empty($meta['pee_spec']) && is_array($meta['pee_spec']) ? $meta['pee_spec'] : [
            'prompt'                 => '',
            'variable_sliders'       => [],
            'expected_observations'  => '',
            'conceptual_explanation' => '',
        ];

        // Checkpoint Concept Check
        $checkpoint = $this->checkpointRepo->getCheckpointByLesson($lessonId, false);
        $questions = [];
        if ($checkpoint && !empty($checkpoint['id'])) {
            $chkId = (int) $checkpoint['id'];
            $p = $this->wpdb->prefix;
            $qRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d ORDER BY sort_order ASC, id ASC",
                $chkId
            ), ARRAY_A) ?: [];

            foreach ($qRows as $qr) {
                $qChoices = !empty($qr['choices']) ? json_decode((string) $qr['choices'], true) : [];
                if (!is_array($qChoices)) {
                    $qMeta = !empty($qr['metadata']) ? json_decode((string) $qr['metadata'], true) : [];
                    $qChoices = !empty($qMeta['choices']) && is_array($qMeta['choices']) ? $qMeta['choices'] : [];
                }
                $questions[] = [
                    'id'                => (int) $qr['id'],
                    'question_text'     => (string) ($qr['question_text'] ?? ''),
                    'explanation'       => (string) ($qr['explanation'] ?? ''),
                    'hint'              => (string) ($qr['hint'] ?? ''),
                    'choices'           => is_array($qChoices) ? $qChoices : [],
                    'correct_choice_id' => (string) ($qr['correct_choice_id'] ?? ''),
                    'sort_order'        => (int) ($qr['sort_order'] ?? 0),
                ];
            }
        }

        $validation = $this->validateLesson($lessonId);

        $videoUrl = (string) ($lesson['media_reference'] ?? ($meta['video_url'] ?? ''));
        $durationSeconds = (int) ($lesson['duration_seconds'] ?? ($meta['video_duration_seconds'] ?? 0));
        $captionsUrl = (string) ($meta['captions_url'] ?? '');

        return [
            'id'                        => (int) $lesson['id'],
            'section_id'                => (int) $lesson['section_id'],
            'course_id'                 => (int) $lesson['course_id'],
            'course_title'              => (string) $lesson['course_title'],
            'section_title'             => (string) $lesson['section_title'],
            'title'                     => (string) $lesson['title'],
            'slug'                      => (string) $lesson['slug'],
            'content'                   => (string) ($lesson['description'] ?? ''),
            'status'                    => (string) $lesson['status'],
            'sort_order'                => (int) $lesson['sort_order'],
            'video_url'                 => $videoUrl,
            'video_duration_seconds'    => $durationSeconds,
            'captions_url'              => $captionsUrl,
            'sub_topic_id'              => $subTopicId,
            'taxonomy_mapping'          => $taxonomyMapping,
            'linked_practice_lesson_id' => $linkedPracticeId,
            'linked_practice'           => $linkedPractice,
            'visuals'                   => $visuals,
            'formula_cards'             => $formulaCards,
            'handbook'                  => $handbook,
            'pee_spec'                  => $peeSpec,
            'checkpoint'                => [
                'id'        => $checkpoint ? (int) $checkpoint['id'] : null,
                'title'     => $checkpoint ? (string) ($checkpoint['title'] ?? '') : 'Concept Check',
                'questions' => $questions,
            ],
            'validation'                => $validation,
        ];
    }

    /**
     * Comprehensive validation gate for publishing a RECONNECT concept lesson.
     * Enforces all 6 publishing readiness gates strictly:
     * Gate 1: Video presence & positive duration
     * Gate 2: Captions URL or structured outline
     * Gate 3: Concept visuals or formula cards with non-empty validity conditions
     * Gate 4: Concept Check checkpoint (at least 1 question)
     * Gate 5: Canonical syllabus sub_topic_id (must exist in academic taxonomy)
     * Gate 6: Canonical Linked REINFORCE Practice (must reference a published REINFORCE lesson)
     *
     * @param int $lessonId
     * @return array<string, mixed>
     */
    public function validateLesson(int $lessonId): array {
        $lesson = $this->getReconnectLessonRow($lessonId);
        if (!$lesson) {
            return [
                'can_publish' => false,
                'errors'      => ['Lesson does not exist or does not belong to a RECONNECT course.'],
                'warnings'    => [],
                'gates'       => [],
            ];
        }

        $meta = $this->courseRepo->getLessonMeta($lessonId);
        $errors = [];
        $warnings = [];
        $gates = [];

        // Gate 1: Video Presence & Positive Duration
        $videoUrl = trim((string) ($lesson['media_reference'] ?? ($meta['video_url'] ?? '')));
        $duration = (int) ($lesson['duration_seconds'] ?? ($meta['video_duration_seconds'] ?? 0));
        $hasVideo = ($videoUrl !== '' && $duration > 0);
        $gates['video'] = [
            'name'   => 'Video & Duration',
            'passed' => $hasVideo,
            'detail' => $hasVideo ? "Video configured ({$duration}s)" : 'Missing video reference/URL or duration is 0',
        ];
        if (!$hasVideo) {
            $errors[] = 'A valid concept video URL and positive duration are required before publishing.';
        }

        // Gate 2: Captions or Structured Outline
        $captionsUrl = trim((string) ($meta['captions_url'] ?? ($meta['captions_filename'] ?? '')));
        $outline = !empty($meta['lesson_outline']) && is_array($meta['lesson_outline']);
        $hasCaptionsOrOutline = ($captionsUrl !== '' || $outline);
        $gates['captions_outline'] = [
            'name'   => 'Captions or Outline',
            'passed' => $hasCaptionsOrOutline,
            'detail' => $hasCaptionsOrOutline ? 'Captions or outline present' : 'Neither captions URL nor chapter outline provided',
        ];
        if (!$hasCaptionsOrOutline) {
            $errors[] = 'Captions URL or structured chapter outline is required for learning accessibility before publishing.';
        }

        // Gate 3: Concept Support (Visual or Formula Cards with conditions)
        $visuals = !empty($meta['visuals']) && is_array($meta['visuals']) ? $meta['visuals'] : [];
        $formulaCards = !empty($meta['formula_cards']) && is_array($meta['formula_cards']) ? $meta['formula_cards'] : [];
        if (empty($formulaCards) && !empty($meta['formula_chart']['formulas'])) {
            $formulaCards = $meta['formula_chart']['formulas'];
        }

        $hasConceptSupport = (!empty($visuals) || !empty($formulaCards));
        $formulaConditionsValid = true;
        if (!empty($formulaCards)) {
            foreach ($formulaCards as $fc) {
                if (empty($fc['conditions']) || trim((string) $fc['conditions']) === '') {
                    $formulaConditionsValid = false;
                    break;
                }
            }
        }

        $conceptSupportPassed = $hasConceptSupport && $formulaConditionsValid;
        $gates['concept_support'] = [
            'name'   => 'Concept Visuals or Formula Cards',
            'passed' => $conceptSupportPassed,
            'detail' => $conceptSupportPassed
                ? count($visuals) . ' visual(s), ' . count($formulaCards) . ' formula card(s)'
                : (!$hasConceptSupport
                    ? 'No concept visuals or formula cards attached'
                    : 'Formula cards must include explicit validity conditions'),
        ];
        if (!$hasConceptSupport) {
            $errors[] = 'RECONNECT lessons require at least one concept visual diagram or formula card with validity conditions.';
        } elseif (!$formulaConditionsValid) {
            $errors[] = 'Every formula card must include explicit validity conditions (e.g. uniform gravity, no air drag).';
        }

        // Gate 4: Concept Check Checkpoint
        $p = $this->wpdb->prefix;
        $checkpoint = $this->checkpointRepo->getCheckpointByLesson($lessonId, false);
        $checkpointQuestionCount = 0;
        if ($checkpoint && !empty($checkpoint['id'])) {
            $checkpointQuestionCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d",
                (int) $checkpoint['id']
            ));
        }
        $hasCheckpoint = ($checkpointQuestionCount >= 1);
        $gates['checkpoint'] = [
            'name'   => 'Concept Check Questions',
            'passed' => $hasCheckpoint,
            'detail' => $hasCheckpoint ? "{$checkpointQuestionCount} concept check question(s)" : 'No concept check questions authored',
        ];
        if (!$hasCheckpoint) {
            $errors[] = 'At least one concept check question is required to verify student understanding.';
        }

        // Gate 5: Syllabus Subtopic ID Mapping (Canonical Academic Taxonomy)
        $subTopicId = !empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : 0;
        $subTopicExists = false;
        if ($subTopicId > 0) {
            $subTopicExists = (bool) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}cnm_academic_sub_topics WHERE sub_topic_id = %d",
                $subTopicId
            ));
        }
        $hasSubtopic = ($subTopicId > 0 && $subTopicExists);
        $gates['subtopic'] = [
            'name'   => 'Syllabus Subtopic ID',
            'passed' => $hasSubtopic,
            'detail' => $hasSubtopic
                ? "Mapped to verified subtopic ID {$subTopicId}"
                : ($subTopicId > 0 ? "Subtopic ID {$subTopicId} not found in academic taxonomy" : 'Unmapped subtopic ID'),
        ];
        if ($subTopicId <= 0) {
            $errors[] = 'A valid canonical syllabus sub_topic_id must be selected.';
        } elseif (!$subTopicExists) {
            $errors[] = "Syllabus sub_topic_id {$subTopicId} does not exist in academic taxonomy.";
        }

        // Gate 6: Canonical Linked REINFORCE Practice (Must reference a published REINFORCE lesson)
        $linkedPracticeId = !empty($meta['linked_practice_lesson_id']) ? (int) $meta['linked_practice_lesson_id'] : 0;
        $linkedPracticeValid = false;
        $linkedPracticeDetail = 'No explicit linked practice';

        if ($linkedPracticeId <= 0) {
            $errors[] = 'A published canonical REINFORCE practice lesson must be linked before publishing.';
            $linkedPracticeDetail = 'No linked REINFORCE practice lesson configured';
        } else {
            $targetPrac = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT l.id, l.title, l.status, c.product_code, c.title as course_title
                 FROM {$this->tableLessons} l
                 JOIN {$this->tableSections} s ON l.section_id = s.id
                 JOIN {$this->tableCourses} c ON l.course_id = c.id
                 WHERE l.id = %d",
                $linkedPracticeId
            ), ARRAY_A);

            if (!$targetPrac) {
                $errors[] = "Linked practice lesson ID {$linkedPracticeId} does not exist.";
                $linkedPracticeDetail = "Target lesson ID {$linkedPracticeId} does not exist";
            } elseif (strtolower($targetPrac['product_code'] ?? '') !== 'reinforce') {
                $errors[] = "Linked practice lesson ID {$linkedPracticeId} does not belong to a REINFORCE course.";
                $linkedPracticeDetail = "Target lesson belongs to '{$targetPrac['product_code']}', not reinforce";
            } elseif (($targetPrac['status'] ?? '') !== 'published') {
                $errors[] = "Linked REINFORCE practice lesson ID {$linkedPracticeId} must be published before publishing this concept lesson.";
                $linkedPracticeDetail = "Target REINFORCE lesson is currently {$targetPrac['status']} (must be published)";
            } else {
                $linkedPracticeValid = true;
                $linkedPracticeDetail = "Linked to published REINFORCE lesson {$linkedPracticeId} ('{$targetPrac['title']}')";
            }
        }

        $gates['linked_practice'] = [
            'name'   => 'Canonical REINFORCE Link',
            'passed' => $linkedPracticeValid,
            'detail' => $linkedPracticeDetail,
        ];

        $canPublish = empty($errors);

        return [
            'can_publish' => $canPublish,
            'errors'      => $errors,
            'warnings'    => $warnings,
            'gates'       => $gates,
        ];
    }

    /**
     * Create a new RECONNECT lesson under a section.
     * Enforces that section belongs to a RECONNECT course.
     *
     * @param array<string, mixed> $data
     * @return int Created lesson ID
     */
    public function createLesson(array $data): int {
        $sectionId = (int) ($data['section_id'] ?? 0);
        $title     = trim((string) ($data['title'] ?? ''));
        if ($sectionId <= 0 || $title === '') {
            throw new InvalidArgumentException('section_id and title are required to create a lesson.');
        }

        // Verify section belongs to RECONNECT course
        $sec = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT s.id, s.course_id, c.product_code
             FROM {$this->tableSections} s
             JOIN {$this->tableCourses} c ON s.course_id = c.id
             WHERE s.id = %d AND LOWER(c.product_code) = 'reconnect'",
            $sectionId
        ), ARRAY_A);

        if (!$sec) {
            throw new InvalidArgumentException("Section #{$sectionId} does not belong to a RECONNECT course.");
        }

        $courseId = (int) $sec['course_id'];
        $slug = !empty($data['slug']) ? sanitize_title((string) $data['slug']) : sanitize_title($title);
        $status = 'draft';
        $sortOrder = (int) ($data['sort_order'] ?? 10);
        $now = current_time('mysql');

        $inserted = $this->wpdb->insert($this->tableLessons, [
            'course_id'                => $courseId,
            'section_id'               => $sectionId,
            'slug'                     => $slug,
            'title'                    => $title,
            'description'              => (string) ($data['content'] ?? ($data['description'] ?? '')),
            'media_provider'           => 'custom',
            'media_reference'          => (string) ($data['video_url'] ?? ''),
            'duration_seconds'         => (int) ($data['duration'] ?? 0),
            'sort_order'               => $sortOrder,
            'status'                   => $status,
            'completion_threshold_pct' => 80,
            'created_at'               => $now,
            'updated_at'               => $now,
        ], ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%s']);

        if (!$inserted) {
            throw new RuntimeException('Could not create lesson record in database: ' . $this->wpdb->last_error);
        }

        $lessonId = (int) $this->wpdb->insert_id;

        // Initialize metadata via CourseRepository
        $meta = [
            'product_code'              => 'reconnect',
            'sub_topic_id'              => !empty($data['sub_topic_id']) ? (int) $data['sub_topic_id'] : null,
            'linked_practice_lesson_id' => !empty($data['linked_practice_lesson_id']) ? (int) $data['linked_practice_lesson_id'] : null,
            'video_url'                 => (string) ($data['video_url'] ?? ''),
            'video_duration_seconds'    => (int) ($data['duration'] ?? 0),
            'captions_url'              => (string) ($data['captions_url'] ?? ''),
            'visuals'                   => [],
            'formula_cards'             => [],
            'handbook'                  => [],
            'pee_spec'                  => [
                'prompt'                 => (string) ($data['pee_prompt'] ?? ''),
                'variable_sliders'       => [],
                'expected_observations'  => '',
                'conceptual_explanation' => '',
            ],
            'exploration'               => [
                'prompt'      => (string) ($data['pee_prompt'] ?? ''),
                'variables'   => [],
                'explanation' => '',
            ],
        ];

        $this->courseRepo->saveLessonMeta($lessonId, $meta);

        // Auto-initialize default concept check checkpoint
        $this->checkpointRepo->createOrUpdateCheckpoint($lessonId, [
            'title'           => "{$title} — Concept Check",
            'type'            => 'lesson_quiz',
            'pass_percentage' => 80,
            'questions'       => [],
        ], get_current_user_id());

        return $lessonId;
    }

    /**
     * Update lesson core fields, taxonomy, and linked practice.
     * Preserves durable section_id and enforces RECONNECT ownership.
     *
     * @param int $lessonId
     * @param array<string, mixed> $data
     * @return bool
     */
    public function updateLesson(int $lessonId, array $data): bool {
        $existing = $this->getReconnectLessonRow($lessonId);
        if (!$existing) {
            throw new InvalidArgumentException("Lesson #{$lessonId} does not exist or does not belong to a RECONNECT course.");
        }

        $updateFields = ['updated_at' => current_time('mysql')];
        $fieldFormats = ['%s'];

        if (isset($data['title'])) {
            $updateFields['title'] = trim((string) $data['title']);
            $fieldFormats[] = '%s';
        }
        if (isset($data['slug'])) {
            $updateFields['slug'] = sanitize_title((string) $data['slug']);
            $fieldFormats[] = '%s';
        }
        if (isset($data['content']) || isset($data['description'])) {
            $updateFields['description'] = (string) ($data['content'] ?? $data['description']);
            $fieldFormats[] = '%s';
        }
        if (isset($data['sort_order'])) {
            $updateFields['sort_order'] = (int) $data['sort_order'];
            $fieldFormats[] = '%d';
        }
        if (isset($data['video_url'])) {
            $updateFields['media_reference'] = trim((string) $data['video_url']);
            $fieldFormats[] = '%s';
        }
        if (isset($data['duration'])) {
            $updateFields['duration_seconds'] = (int) $data['duration'];
            $fieldFormats[] = '%d';
        }

        // Durable section_id: only change if explicitly passed and belongs to RECONNECT
        if (isset($data['section_id']) && (int) $data['section_id'] > 0) {
            $newSecId = (int) $data['section_id'];
            $secOk = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->tableSections} s
                 JOIN {$this->tableCourses} c ON s.course_id = c.id
                 WHERE s.id = %d AND LOWER(c.product_code) = 'reconnect'",
                $newSecId
            ));
            if (!$secOk) {
                throw new InvalidArgumentException("Target section #{$newSecId} is not part of a RECONNECT course.");
            }
            $updateFields['section_id'] = $newSecId;
            $fieldFormats[] = '%d';
        }

        // Update metadata
        $meta = $this->courseRepo->getLessonMeta($lessonId);

        if (isset($data['video_url'])) {
            $meta['video_url'] = trim((string) $data['video_url']);
        }
        if (isset($data['duration'])) {
            $meta['video_duration_seconds'] = (int) $data['duration'];
        }
        if (isset($data['captions_url'])) {
            $meta['captions_url'] = trim((string) $data['captions_url']);
            $meta['captions_filename'] = basename($meta['captions_url']);
        }

        if (array_key_exists('sub_topic_id', $data)) {
            $meta['sub_topic_id'] = !empty($data['sub_topic_id']) ? (int) $data['sub_topic_id'] : null;
        }
        if (array_key_exists('linked_practice_lesson_id', $data)) {
            $meta['linked_practice_lesson_id'] = !empty($data['linked_practice_lesson_id']) ? (int) $data['linked_practice_lesson_id'] : null;
        }

        $this->courseRepo->saveLessonMeta($lessonId, $meta);

        return $this->wpdb->update($this->tableLessons, $updateFields, ['id' => $lessonId]) !== false;
    }

    /**
     * Save concept visual with durable visual_id preserved across title/content edits.
     * Enforces RECONNECT ownership.
     *
     * @param int $lessonId
     * @param array<string, mixed> $visualData
     * @return array<string, mixed>
     */
    public function saveVisual(int $lessonId, array $visualData): array {
        $lesson = $this->getReconnectLessonRow($lessonId);
        if (!$lesson) {
            throw new InvalidArgumentException("Lesson #{$lessonId} not found in RECONNECT.");
        }

        $meta = $this->courseRepo->getLessonMeta($lessonId);
        $visuals = isset($meta['visuals']) && is_array($meta['visuals']) ? $meta['visuals'] : [];

        // Durable visual_id: if passed, keep it; if exists, update in place
        $rawId = !empty($visualData['id']) ? (string) $visualData['id'] : (!empty($visualData['visual_id']) ? (string) $visualData['visual_id'] : '');
        $visualId = $rawId !== '' ? sanitize_key($rawId) : ('vis_' . wp_generate_password(8, false, false));

        $labels = [];
        if (!empty($visualData['labels']) && is_array($visualData['labels'])) {
            foreach ($visualData['labels'] as $lbl) {
                if (is_array($lbl)) {
                    $t = sanitize_text_field((string) ($lbl['term'] ?? $lbl['label'] ?? ''));
                    $d = sanitize_text_field((string) ($lbl['detail'] ?? $lbl['description'] ?? ''));
                    if ($t !== '') {
                        $labels[] = ['term' => $t, 'detail' => $d];
                    }
                } elseif (is_string($lbl) && trim($lbl) !== '') {
                    $labels[] = ['term' => trim($lbl), 'detail' => ''];
                }
            }
        }

        $title = trim((string) ($visualData['title'] ?? 'Concept Visual'));
        $entry = [
            'id'       => $visualId,
            'title'    => $title ?: 'Concept Visual',
            'caption'  => sanitize_textarea_field((string) ($visualData['caption'] ?? '')),
            'alt_text' => sanitize_text_field((string) ($visualData['alt_text'] ?? $title)),
            'url'      => esc_url_raw((string) ($visualData['url'] ?? '')),
            'labels'   => $labels,
        ];

        // Durable ID preservation: check if visual with this ID already exists
        $found = false;
        foreach ($visuals as $idx => $v) {
            if (isset($v['id']) && $v['id'] === $visualId) {
                $visuals[$idx] = array_merge($v, $entry);
                $entry = $visuals[$idx];
                $found = true;
                break;
            }
        }

        if (!$found) {
            $visuals[] = $entry;
        }

        $meta['visuals'] = array_values($visuals);
        $this->courseRepo->saveLessonMeta($lessonId, $meta);

        return $entry;
    }

    /**
     * Delete concept visual by durable visual_id.
     *
     * @param int $lessonId
     * @param string $visualId
     * @return bool
     */
    public function deleteVisual(int $lessonId, string $visualId): bool {
        $lesson = $this->getReconnectLessonRow($lessonId);
        if (!$lesson || trim($visualId) === '') {
            return false;
        }

        $meta = $this->courseRepo->getLessonMeta($lessonId);
        if (empty($meta['visuals']) || !is_array($meta['visuals'])) {
            return false;
        }

        $beforeCount = count($meta['visuals']);
        $meta['visuals'] = array_values(array_filter(
            $meta['visuals'],
            fn($v) => !isset($v['id']) || $v['id'] !== $visualId
        ));

        if (count($meta['visuals']) === $beforeCount) {
            return false;
        }

        return $this->courseRepo->saveLessonMeta($lessonId, $meta);
    }

    /**
     * Save formula cards with validity conditions and edge-case caveats.
     * Preserves durable formula_id across renames/edits.
     * Syncs with canonical formula_chart for RECONNECT player compatibility.
     *
     * @param int $lessonId
     * @param array<int, array<string, mixed>> $cards
     * @return array
     */
    public function saveFormulaCards(int $lessonId, array $cards): array {
        $lesson = $this->getReconnectLessonRow($lessonId);
        if (!$lesson) {
            throw new InvalidArgumentException("Lesson #{$lessonId} not found in RECONNECT.");
        }

        $meta = $this->courseRepo->getLessonMeta($lessonId);
        $sanitizedCards = [];

        foreach ($cards as $idx => $card) {
            $formula = trim((string) ($card['formula'] ?? ''));
            if ($formula === '') continue;

            // Durable formula_id: preserve existing id/formula_id across renames
            $existingId = !empty($card['id']) ? (string) $card['id'] : (!empty($card['formula_id']) ? (string) $card['formula_id'] : '');
            $cardId = $existingId !== '' ? sanitize_key($existingId) : 'fc_' . ($idx + 1);

            $cardTitle = trim((string) ($card['title'] ?? ("Formula " . ($idx + 1))));
            $sanitizedCards[] = [
                'id'              => $cardId,
                'title'           => $cardTitle,
                'label'           => $cardTitle,       // Alias for CourseRepository Concept Library
                'formula'         => $formula,
                'expression'      => $formula,         // Alias for CourseRepository Concept Library
                'conditions'      => trim((string) ($card['conditions'] ?? '')),
                'validity_bounds' => trim((string) ($card['validity_bounds'] ?? '')),
                'caveats'         => trim((string) ($card['caveats'] ?? '')),
                'units'           => trim((string) ($card['units'] ?? '')),
            ];
        }

        $meta['formula_cards'] = $sanitizedCards;
        // Sync canonical formula_chart structure for student player
        $meta['formula_chart'] = [
            'title'    => 'Formula Chart',
            'formulas' => $sanitizedCards,
        ];

        $this->courseRepo->saveLessonMeta($lessonId, $meta);

        return $sanitizedCards;
    }

    /**
     * Helper to save media settings on a lesson.
     */
    public function saveMedia(int $lessonId, array $data): bool {
        return $this->updateLesson($lessonId, $data);
    }

    /**
     * Helper to save captions on a lesson.
     */
    public function saveCaptions(int $lessonId, array $data): bool {
        return $this->updateLesson($lessonId, $data);
    }

    /**
     * Save concept handbook sections with durable section_id preserved.
     * Syncs with canonical handbook for RECONNECT player compatibility.
     *
     * @param int $lessonId
     * @param array<string, mixed> $data
     * @return array
     */
    public function saveHandbook(int $lessonId, array $data): array {
        $lesson = $this->getReconnectLessonRow($lessonId);
        if (!$lesson) {
            throw new InvalidArgumentException("Lesson #{$lessonId} not found in RECONNECT.");
        }

        $meta = $this->courseRepo->getLessonMeta($lessonId);

        $rawSections = is_array($data['sections'] ?? null) ? $data['sections'] : (is_array($data) ? $data : []);
        $sections = [];
        foreach ($rawSections as $idx => $sec) {
            if (!is_array($sec)) continue;
            $rawSecId = !empty($sec['id']) ? (string) $sec['id'] : (!empty($sec['section_id']) ? (string) $sec['section_id'] : '');
            $secId = $rawSecId !== '' ? sanitize_key($rawSecId) : 'hsec_' . ($idx + 1);
            $content = sanitize_textarea_field((string) ($sec['content'] ?? ($sec['body'] ?? '')));
            $sections[] = [
                'id'      => $secId,
                'title'   => sanitize_text_field((string) ($sec['title'] ?? 'Section ' . ($idx + 1))),
                'content' => $content,
                'body'    => $content,                 // Alias for CourseRepository Concept Library / Player
            ];
        }

        $handbook = [
            'title'    => sanitize_text_field((string) ($data['title'] ?? 'Concept Handbook')),
            'sections' => $sections,
        ];

        $meta['handbook'] = $handbook;
        $this->courseRepo->saveLessonMeta($lessonId, $meta);

        return $handbook;
    }

    /**
     * Save Predict-Explore-Explain (PEE) specification for a lesson.
     * Syncs canonical exploration config for RECONNECT student player.
     *
     * @param int $lessonId
     * @param array<string, mixed> $spec
     * @return array
     */
    public function savePeeSpec(int $lessonId, array $spec): array {
        $lesson = $this->getReconnectLessonRow($lessonId);
        if (!$lesson) {
            throw new InvalidArgumentException("Lesson #{$lessonId} not found in RECONNECT.");
        }

        $meta = $this->courseRepo->getLessonMeta($lessonId);

        $sliders = [];
        if (!empty($spec['variable_sliders']) && is_array($spec['variable_sliders'])) {
            foreach ($spec['variable_sliders'] as $s) {
                if (!is_array($s)) continue;
                $sliders[] = [
                    'name'    => sanitize_text_field((string) ($s['name'] ?? 'variable')),
                    'min'     => (float) ($s['min'] ?? 0),
                    'max'     => (float) ($s['max'] ?? 100),
                    'default' => (float) ($s['default'] ?? 0),
                    'step'    => (float) ($s['step'] ?? 1),
                    'unit'    => sanitize_text_field((string) ($s['unit'] ?? '')),
                ];
            }
        }

        $sanitizedSpec = [
            'prompt'                 => trim((string) ($spec['prompt'] ?? '')),
            'variable_sliders'       => $sliders,
            'expected_observations'  => trim((string) ($spec['expected_observations'] ?? '')),
            'conceptual_explanation' => trim((string) ($spec['conceptual_explanation'] ?? '')),
            'updated_at'             => current_time('mysql'),
        ];

        $meta['pee_spec'] = $sanitizedSpec;

        // Sync canonical exploration format
        $meta['exploration'] = [
            'prompt'      => $sanitizedSpec['prompt'],
            'variables'   => $sliders,
            'explanation' => $sanitizedSpec['conceptual_explanation'],
        ];

        $this->courseRepo->saveLessonMeta($lessonId, $meta);

        return $sanitizedSpec;
    }

    /**
     * Publish lesson with mandatory 6 validation gates.
     * NO force bypass — strictly hard-blocks with 422 if gates are incomplete.
     * Also publishes the lesson's Concept Check checkpoint.
     *
     * @param int $lessonId
     * @return array
     */
    public function publishLesson(int $lessonId): array {
        $lesson = $this->getReconnectLessonRow($lessonId);
        if (!$lesson) {
            return [
                'success'     => false,
                'can_publish' => false,
                'errors'      => ['Lesson does not exist or does not belong to a RECONNECT course.'],
                'message'     => 'Lesson not found.',
            ];
        }

        $validation = $this->validateLesson($lessonId);
        if (!$validation['can_publish']) {
            return [
                'success'     => false,
                'can_publish' => false,
                'errors'      => $validation['errors'],
                'gates'       => $validation['gates'],
                'message'     => 'Lesson cannot be published: 6 publishing readiness validation requirements not met.',
            ];
        }

        $this->wpdb->update(
            $this->tableLessons,
            [
                'status'     => 'published',
                'updated_at' => current_time('mysql'),
            ],
            ['id' => $lessonId]
        );

        // Also publish the Concept Check checkpoint so students can access it
        $checkpoint = $this->checkpointRepo->getCheckpointByLesson($lessonId, false);
        if ($checkpoint && !empty($checkpoint['id'])) {
            $this->checkpointRepo->publishCheckpoint((int) $checkpoint['id']);
        }

        return [
            'success'     => true,
            'can_publish' => true,
            'status'      => 'published',
            'message'     => 'Lesson successfully published.',
        ];
    }

    /**
     * Unpublish lesson back to draft status.
     *
     * @param int $lessonId
     * @return array
     */
    public function unpublishLesson(int $lessonId): array {
        $lesson = $this->getReconnectLessonRow($lessonId);
        if (!$lesson) {
            return [
                'success' => false,
                'message' => 'Lesson does not belong to RECONNECT.',
            ];
        }

        $this->wpdb->update(
            $this->tableLessons,
            [
                'status'     => 'draft',
                'updated_at' => current_time('mysql'),
            ],
            ['id' => $lessonId]
        );

        return [
            'success' => true,
            'status'  => 'draft',
            'message' => 'Lesson returned to draft.',
        ];
    }

    /**
     * List candidate published REINFORCE lessons for canonical practice linking.
     *
     * @param int|null $subTopicId Optional filter by syllabus subtopic
     * @return array<int, array<string, mixed>>
     */
    public function listPublishedPracticeCandidates(?int $subTopicId = null): array {
        $sql = "SELECT l.id, l.title, l.slug, l.status, c.id as course_id, c.title as course_title, c.product_code
                FROM {$this->tableLessons} l
                JOIN {$this->tableSections} s ON l.section_id = s.id
                JOIN {$this->tableCourses} c ON l.course_id = c.id
                WHERE LOWER(c.product_code) = 'reinforce'
                  AND l.status = 'published'
                ORDER BY l.title ASC";

        $rows = $this->wpdb->get_results($sql, ARRAY_A) ?: [];
        $candidates = [];
        $lessonMetaMap = \CNM\Dashboard\Database\EntityMetaRepository::getMany(
            'lesson',
            array_map(static fn(array $r): int => (int) ($r['id'] ?? 0), $rows)
        );

        foreach ($rows as $r) {
            $lId = (int) $r['id'];
            $meta = $lessonMetaMap[$lId] ?? [];
            $lessonSubTopicId = !empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : null;

            if ($subTopicId !== null && $subTopicId > 0 && $lessonSubTopicId !== null && $lessonSubTopicId !== $subTopicId) {
                continue;
            }

            $candidates[] = [
                'id'           => $lId,
                'title'        => (string) $r['title'],
                'slug'         => (string) $r['slug'],
                'status'       => (string) $r['status'],
                'course_id'    => (int) $r['course_id'],
                'course_title' => (string) $r['course_title'],
                'product_code' => (string) $r['product_code'],
                'sub_topic_id' => $lessonSubTopicId,
            ];
        }

        return $candidates;
    }

    /**
     * Retrieve academic taxonomy tree using CourseRepository::getAllAcademicTaxonomy.
     *
     * @return array
     */
    public function getAcademicTaxonomyTree(): array {
        $raw = $this->courseRepo->getAllAcademicTaxonomy(false);
        $subjects  = $raw['subjects'] ?? [];
        $topics    = $raw['topics'] ?? [];
        $subtopics = $raw['subtopics'] ?? [];

        $subsByTopic = [];
        foreach ($subtopics as $sub) {
            $tId = (int) ($sub['topic_id'] ?? 0);
            $subsByTopic[$tId][] = $sub;
        }

        $topicsBySubject = [];
        foreach ($topics as $top) {
            $sId = (int) ($top['subject_id'] ?? 0);
            $topId = (int) ($top['topic_id'] ?? 0);
            $top['subtopics'] = $subsByTopic[$topId] ?? [];
            $topicsBySubject[$sId][] = $top;
        }

        $tree = [];
        foreach ($subjects as $subj) {
            $sId = (int) ($subj['subject_id'] ?? 0);
            $tree[] = [
                'id'     => $sId,
                'name'   => (string) ($subj['subject_name'] ?? ''),
                'topics' => $topicsBySubject[$sId] ?? [],
            ];
        }

        return $tree;
    }

    /**
     * Generate student preview payload simulating player experience.
     * Accurately reflects entitlement status without mutating state.
     *
     * @param int $lessonId
     * @param int $previewStudentId
     * @param bool $simulateEntitled
     * @return array
     */
    public function getStudentPreviewPayload(int $lessonId, int $previewStudentId, bool $simulateEntitled = true): array {
        $authoring = $this->getLessonAuthoringData($lessonId);
        if (!$authoring) {
            throw new InvalidArgumentException('Lesson not found or does not belong to RECONNECT.');
        }

        if (!$simulateEntitled) {
            return [
                'lesson_id'       => $lessonId,
                'title'           => $authoring['title'],
                'status'          => $authoring['status'],
                'has_access'      => false,
                'lock_reason'     => 'not_entitled',
                'cta_title'       => 'Enroll in RECONNECT to unlock this lesson',
                'cta_description' => 'Master physics, chemistry and math concepts through intuition and first-principles proofs.',
            ];
        }

        return [
            'lesson_id'                 => $lessonId,
            'title'                     => $authoring['title'],
            'course_title'              => $authoring['course_title'],
            'status'                    => $authoring['status'],
            'has_access'                => true,
            'video_url'                 => $authoring['video_url'],
            'duration'                  => $authoring['video_duration_seconds'],
            'captions_url'              => $authoring['captions_url'],
            'sub_topic_id'              => $authoring['sub_topic_id'],
            'linked_practice_lesson_id' => $authoring['linked_practice_lesson_id'],
            'visuals'                   => $authoring['visuals'],
            'formula_cards'             => $authoring['formula_cards'],
            'handbook'                  => $authoring['handbook'],
            'pee_spec'                  => $authoring['pee_spec'],
            'checkpoint'                => $authoring['checkpoint'],
            'can_attempt_checkpoint'    => count($authoring['checkpoint']['questions'] ?? []) > 0,
        ];
    }
}
