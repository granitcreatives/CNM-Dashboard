<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Curriculum;

use CNM\Dashboard\App\Data\StarterHighYieldPyqPack;
use CNM\Dashboard\Database\Rise\CbtExamRepository;
use CNM\Dashboard\Services\CanonicalCourseCurriculumProvisioner;
use CNM\Dashboard\Services\ChapterWeightageData;
use RuntimeException;
use wpdb;

/**
 * Idempotent High-Yield JEE/NEET PYQ Starter Pack Seeder Service.
 *
 * Upserts the vetted 64-question starter pack (`StarterHighYieldPyqPack`) idempotently into:
 *  (a) `wp_cnm_cbt_questions` (keyed by unique `question_uid`: `pyq_phy_01`..`pyq_bio_16`)
 *      and attaches them to 2 rich starter DB-backed NTA mock blueprints in `wp_cnm_cbt_tests`
 *      & `wp_cnm_cbt_test_questions`:
 *        - `jee-main-2026-high-yield-pack` (36 Qs: 12 Phy + 12 Chem + 12 Math incl. Section B Numericals)
 *        - `neet-ug-2026-high-yield-pack`  (36 Qs: 10 Phy + 10 Chem + 16 Bio incl. Assertion-Reason)
 *      without touching the 3 existing starter CBT tests from Track B.
 *  (b) `wp_cnm_checkpoint_questions` across the matching High-Yield chapters of the 4 canonical
 *      RECONNECT subject courses (`#1907` Physics, `#1908` Chemistry, `#1909` Mathematics,
 *      `#1910` Biology), cleanly creating published checkpoints where absent and preventing
 *      duplicate questions on repeated executions.
 *
 * Safety invariants:
 *  - NEVER touches `wp_cnm_test_scores`, `wp_cnm_universal_tool_states`, or `wp_cnm_review_history`.
 *  - NEVER claims fake lecture videos exist (any newly created chapter lesson slot preserves
 *    honest `local_fixture` / `sample_lecture.mp4`).
 */
class StarterPyqSeederService
{
    public const CANONICAL_COURSE_IDS = [
        'Physics'     => 1907,
        'Chemistry'   => 1908,
        'Mathematics' => 1909,
        'Biology'     => 1910,
    ];

    protected wpdb $wpdb;
    protected ?CbtExamRepository $cbtRepo;

    public function __construct(?wpdb $wpdb = null, ?CbtExamRepository $cbtRepo = null)
    {
        $this->wpdb    = $wpdb ?? $GLOBALS['wpdb'];
        $this->cbtRepo = $cbtRepo ?? new CbtExamRepository($this->wpdb);
    }

    /**
     * Idempotently seed all 64 vetted PYQ questions into CBT question bank + 2 high-yield
     * NTA mock blueprints + canonical RECONNECT course chapter checkpoints (#1907-#1910).
     *
     * @param int $actorUserId Admin user ID recording checkpoint ownership when created.
     * @return array<string, mixed>
     */
    public function seedStarterPack(int $actorUserId = 0): array
    {
        $questions  = StarterHighYieldPyqPack::getAllQuestions();
        $blueprints = StarterHighYieldPyqPack::getMockBlueprints();
        $userId     = $actorUserId > 0 ? $actorUserId : (function_exists('get_current_user_id') ? (int) get_current_user_id() : 1);
        if ($userId <= 0) {
            $userId = 1;
        }
        $now = function_exists('current_time') ? (string) current_time('mysql') : gmdate('Y-m-d H:i:s');

        $cbtSummary = $this->seedCbtBankAndBlueprints($questions, $blueprints);
        $chkSummary = $this->seedCanonicalChapterCheckpoints($questions, $userId, $now);

        return [
            'success'      => true,
            'pack_version' => StarterHighYieldPyqPack::PACK_VERSION,
            'total_pack'   => count($questions),
            'cbt'          => $cbtSummary,
            'checkpoints'  => $chkSummary,
            'message'      => sprintf(
                'Starter PYQ pack synced (%d questions): CBT [%d inserted, %d updated, %d skipped; %d mock tests ready], Chapter Checkpoints [%d inserted, %d updated, %d skipped across %d chapters].',
                count($questions),
                $cbtSummary['questions_inserted'],
                $cbtSummary['questions_updated'],
                $cbtSummary['questions_skipped'],
                $cbtSummary['tests_total'],
                $chkSummary['questions_inserted'],
                $chkSummary['questions_updated'],
                $chkSummary['questions_skipped'],
                $chkSummary['chapters_covered']
            ),
        ];
    }

    /**
     * Part (a): Upsert all 64 questions into `wp_cnm_cbt_questions` and attach the 2 high-yield
     * mock blueprints (`jee-main-2026-high-yield-pack` & `neet-ug-2026-high-yield-pack`).
     *
     * @param array<int, array<string, mixed>> $questions
     * @param array<int, array<string, mixed>> $blueprints
     * @return array<string, mixed>
     */
    protected function seedCbtBankAndBlueprints(array $questions, array $blueprints): array
    {
        if (!$this->cbtRepo || !$this->cbtRepo->isSchemaInstalled()) {
            throw new RuntimeException('CBT schema (8.29.0) is not installed; cannot seed starter CBT bank.');
        }

        // Preserve & ensure Track B's 3 starter tests exist untouched
        $this->cbtRepo->ensureStarterBankSeeded();

        $tQuestions     = $this->wpdb->prefix . 'cnm_cbt_questions';
        $tTests         = $this->wpdb->prefix . 'cnm_cbt_tests';
        $tTestQuestions = $this->wpdb->prefix . 'cnm_cbt_test_questions';

        $qInserted = 0;
        $qUpdated  = 0;
        $qSkipped  = 0;
        $uidToId   = [];
        $metaByUid = [];

        foreach ($questions as $q) {
            $uid = (string) $q['question_uid'];
            $metaByUid[$uid] = $q;

            $optionsJson = $q['options'] !== null
                ? (string) wp_json_encode($q['options'], JSON_UNESCAPED_UNICODE)
                : null;
            $correctJson = (string) wp_json_encode($q['correct_answer'], JSON_UNESCAPED_UNICODE);

            $rowPayload = [
                'question_uid'        => $uid,
                'exam_stream'         => (string) $q['exam_stream'],
                'subject'             => (string) $q['subject'],
                'chapter_key'         => (string) $q['chapter_key'],
                'question_type'       => (string) $q['question_type'],
                'section_code'        => (string) $q['section_code'],
                'difficulty'          => (string) $q['difficulty'],
                'pyq_year'            => isset($q['pyq_year']) ? (int) $q['pyq_year'] : null,
                'stem_en'             => (string) $q['stem_en'],
                'stem_hi'             => (string) ($q['stem_hi'] ?? ''),
                'options_json'        => $optionsJson,
                'correct_answer_json' => $correctJson,
                'solution_en'         => (string) $q['solution_en'],
                'solution_hi'         => (string) ($q['solution_hi'] ?? ''),
                'diagram_url'         => $q['diagram_url'] ?? null,
                'marks_correct'       => (float) $q['marks_correct'],
                'marks_negative'      => (float) $q['marks_negative'],
                'partial_marking'     => (int) $q['partial_marking'],
                'is_published'        => 1,
            ];

            $existing = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT id, exam_stream, subject, chapter_key, question_type, section_code, difficulty, pyq_year, stem_en, stem_hi, options_json, correct_answer_json, solution_en, solution_hi, is_published
                 FROM {$tQuestions} WHERE question_uid = %s LIMIT 1",
                $uid
            ), ARRAY_A);

            if ($existing) {
                $qId = (int) $existing['id'];
                $uidToId[$uid] = $qId;

                $unchanged = (
                    (string) $existing['exam_stream'] === $rowPayload['exam_stream']
                    && (string) $existing['subject'] === $rowPayload['subject']
                    && (string) $existing['chapter_key'] === $rowPayload['chapter_key']
                    && (string) $existing['question_type'] === $rowPayload['question_type']
                    && (string) $existing['section_code'] === $rowPayload['section_code']
                    && (string) $existing['difficulty'] === $rowPayload['difficulty']
                    && (int) ($existing['pyq_year'] ?? 0) === (int) ($rowPayload['pyq_year'] ?? 0)
                    && (string) $existing['stem_en'] === $rowPayload['stem_en']
                    && (string) ($existing['stem_hi'] ?? '') === $rowPayload['stem_hi']
                    && (string) ($existing['options_json'] ?? '') === (string) ($rowPayload['options_json'] ?? '')
                    && (string) $existing['correct_answer_json'] === $rowPayload['correct_answer_json']
                    && (string) ($existing['solution_en'] ?? '') === $rowPayload['solution_en']
                    && (int) $existing['is_published'] === 1
                );

                if ($unchanged) {
                    $qSkipped++;
                } else {
                    $updatePayload = $rowPayload;
                    unset($updatePayload['question_uid']);
                    $this->wpdb->update($tQuestions, $updatePayload, ['id' => $qId]);
                    $qUpdated++;
                }
                continue;
            }

            $inserted = $this->wpdb->insert(
                $tQuestions,
                $rowPayload,
                [
                    '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d',
                    '%s', '%s', '%s', '%s', '%s', '%s', '%s',
                    '%f', '%f', '%d', '%d',
                ]
            );
            if ($inserted !== false) {
                $uidToId[$uid] = (int) $this->wpdb->insert_id;
                $qInserted++;
            }
        }

        $testsInserted    = 0;
        $testsUpdated     = 0;
        $testsSkipped     = 0;
        $mappingsInserted = 0;
        $mappingsUpdated  = 0;
        $mappingsSkipped  = 0;
        $blueprintSlugs   = [];

        foreach ($blueprints as $bp) {
            $slug = (string) $bp['test_slug'];
            $blueprintSlugs[] = $slug;
            $totalQs = count($bp['question_uids']);
            $subjectOrderJson = (string) wp_json_encode($bp['subject_order']);
            $markingJson      = (string) wp_json_encode($bp['marking_scheme']);

            $existingTest = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT id, title, exam_stream, blueprint_type, duration_minutes, total_questions, max_marks, subject_order_json, marking_scheme_json, is_published
                 FROM {$tTests} WHERE test_slug = %s LIMIT 1",
                $slug
            ), ARRAY_A);

            if ($existingTest) {
                $testId = (int) $existingTest['id'];
                $testUnchanged = (
                    (string) $existingTest['title'] === (string) $bp['title']
                    && (string) $existingTest['exam_stream'] === (string) $bp['exam_stream']
                    && (int) $existingTest['duration_minutes'] === (int) $bp['duration_minutes']
                    && (int) $existingTest['total_questions'] === $totalQs
                    && abs((float) $existingTest['max_marks'] - (float) $bp['max_marks']) < 0.01
                    && (int) $existingTest['is_published'] === 1
                );

                if ($testUnchanged) {
                    $testsSkipped++;
                } else {
                    $this->wpdb->update(
                        $tTests,
                        [
                            'title'               => (string) $bp['title'],
                            'exam_stream'         => (string) $bp['exam_stream'],
                            'blueprint_type'      => (string) $bp['blueprint_type'],
                            'duration_minutes'    => (int) $bp['duration_minutes'],
                            'total_questions'     => $totalQs,
                            'max_marks'           => (float) $bp['max_marks'],
                            'subject_order_json'  => $subjectOrderJson,
                            'marking_scheme_json' => $markingJson,
                            'is_published'        => 1,
                        ],
                        ['id' => $testId],
                        ['%s', '%s', '%s', '%d', '%d', '%f', '%s', '%s', '%d'],
                        ['%d']
                    );
                    $testsUpdated++;
                }
            } else {
                $ok = $this->wpdb->insert(
                    $tTests,
                    [
                        'test_slug'           => $slug,
                        'title'               => (string) $bp['title'],
                        'exam_stream'         => (string) $bp['exam_stream'],
                        'blueprint_type'      => (string) $bp['blueprint_type'],
                        'duration_minutes'    => (int) $bp['duration_minutes'],
                        'total_questions'     => $totalQs,
                        'max_marks'           => (float) $bp['max_marks'],
                        'subject_order_json'  => $subjectOrderJson,
                        'marking_scheme_json' => $markingJson,
                        'is_published'        => 1,
                    ],
                    ['%s', '%s', '%s', '%s', '%d', '%d', '%f', '%s', '%s', '%d']
                );
                if ($ok === false) {
                    continue;
                }
                $testId = (int) $this->wpdb->insert_id;
                $testsInserted++;
            }

            $order = 1;
            foreach ($bp['question_uids'] as $qUid) {
                $qId = (int) ($uidToId[$qUid] ?? 0);
                if ($qId <= 0) {
                    continue;
                }
                $meta = $metaByUid[$qUid];
                $sectionCode = ($bp['exam_stream'] === 'NEET') ? 'A' : (string) $meta['section_code'];

                $existingMap = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT id, question_id, subject, section_code FROM {$tTestQuestions} WHERE test_id = %d AND question_order = %d LIMIT 1",
                    $testId,
                    $order
                ), ARRAY_A);

                if ($existingMap) {
                    if (
                        (int) $existingMap['question_id'] === $qId
                        && (string) $existingMap['subject'] === (string) $meta['subject']
                        && (string) $existingMap['section_code'] === $sectionCode
                    ) {
                        $mappingsSkipped++;
                    } else {
                        $this->wpdb->update(
                            $tTestQuestions,
                            [
                                'question_id'  => $qId,
                                'subject'      => (string) $meta['subject'],
                                'section_code' => $sectionCode,
                            ],
                            ['id' => (int) $existingMap['id']],
                            ['%d', '%s', '%s'],
                            ['%d']
                        );
                        $mappingsUpdated++;
                    }
                } else {
                    $insMap = $this->wpdb->insert(
                        $tTestQuestions,
                        [
                            'test_id'        => $testId,
                            'question_id'    => $qId,
                            'subject'        => (string) $meta['subject'],
                            'section_code'   => $sectionCode,
                            'question_order' => $order,
                        ],
                        ['%d', '%d', '%s', '%s', '%d']
                    );
                    if ($insMap !== false) {
                        $mappingsInserted++;
                    }
                }
                $order++;
            }
        }

        return [
            'questions_inserted' => $qInserted,
            'questions_updated'  => $qUpdated,
            'questions_skipped'  => $qSkipped,
            'tests_inserted'     => $testsInserted,
            'tests_updated'      => $testsUpdated,
            'tests_skipped'      => $testsSkipped,
            'tests_total'        => count($blueprintSlugs),
            'blueprint_slugs'    => $blueprintSlugs,
            'mappings_inserted'  => $mappingsInserted,
            'mappings_updated'   => $mappingsUpdated,
            'mappings_skipped'   => $mappingsSkipped,
        ];
    }

    /**
     * Part (b): Idempotently seed all 64 questions into `wp_cnm_checkpoint_questions` across the
     * matching chapters of canonical RECONNECT courses (#1907-#1910).
     *
     * @param array<int, array<string, mixed>> $questions
     * @param int                              $userId
     * @param string                           $now
     * @return array<string, mixed>
     */
    protected function seedCanonicalChapterCheckpoints(array $questions, int $userId, string $now): array
    {
        $tCourses     = $this->wpdb->prefix . 'cnm_courses';
        $tSections    = $this->wpdb->prefix . 'cnm_course_sections';
        $tLessons     = $this->wpdb->prefix . 'cnm_course_lessons';
        $tCheckpoints = $this->wpdb->prefix . 'cnm_checkpoints';
        $tQuestions   = $this->wpdb->prefix . 'cnm_checkpoint_questions';

        // Resolve canonical course IDs per subject (#1907-#1910 preferred, slug fallback)
        $courseIdBySubject = [];
        foreach (self::CANONICAL_COURSE_IDS as $subject => $preferredId) {
            $foundId = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT id FROM {$tCourses} WHERE id = %d LIMIT 1",
                $preferredId
            ));
            if ($foundId <= 0) {
                $slug = CanonicalCourseCurriculumProvisioner::CANONICAL_SUBJECT_COURSES[$subject]['slug'] ?? '';
                if ($slug !== '') {
                    $foundId = (int) $this->wpdb->get_var($this->wpdb->prepare(
                        "SELECT id FROM {$tCourses} WHERE slug = %s LIMIT 1",
                        $slug
                    ));
                }
            }
            if ($foundId > 0) {
                $courseIdBySubject[$subject] = $foundId;
            }
        }

        // Preload sections for each canonical course
        $sectionsByCourse = [];
        foreach ($courseIdBySubject as $subject => $courseId) {
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT id, title, sort_order FROM {$tSections} WHERE course_id = %d ORDER BY sort_order ASC, id ASC",
                $courseId
            ), ARRAY_A);
            $sectionsByCourse[$courseId] = is_array($rows) ? $rows : [];
        }

        $qInserted          = 0;
        $qUpdated           = 0;
        $qSkipped           = 0;
        $checkpointsCreated = 0;
        $sectionsCreated    = 0;
        $lessonsCreated     = 0;
        $chaptersTouched    = [];
        $subjectsTouched    = [];
        $coursesTouched     = [];

        foreach ($questions as $q) {
            $subject    = (string) $q['subject'];
            $chapterKey = (string) $q['chapter_key'];
            $courseId   = (int) ($courseIdBySubject[$subject] ?? 0);
            if ($courseId <= 0) {
                continue;
            }

            $sectionId = $this->resolveSectionIdForChapter($courseId, $subject, $chapterKey, $sectionsByCourse[$courseId]);
            if ($sectionId <= 0) {
                $nextOrder = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT COALESCE(MAX(sort_order), 0) + 1 FROM {$tSections} WHERE course_id = %d",
                    $courseId
                ));
                $this->wpdb->insert(
                    $tSections,
                    [
                        'course_id'   => $courseId,
                        'title'       => $chapterKey,
                        'description' => sprintf('%s — %s', $subject, $chapterKey),
                        'sort_order'  => $nextOrder,
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ],
                    ['%d', '%s', '%s', '%d', '%s', '%s']
                );
                $sectionId = (int) $this->wpdb->insert_id;
                if ($sectionId <= 0) {
                    continue;
                }
                $sectionsCreated++;
                $sectionsByCourse[$courseId][] = [
                    'id'         => $sectionId,
                    'title'      => $chapterKey,
                    'sort_order' => $nextOrder,
                ];
            }

            // Resolve or create primary lesson slot in this chapter section (honest sample_lecture.mp4 placeholder)
            $lessonId = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT id FROM {$tLessons} WHERE section_id = %d ORDER BY sort_order ASC, id ASC LIMIT 1",
                $sectionId
            ));
            if ($lessonId <= 0) {
                $baseSlug = function_exists('sanitize_title') ? sanitize_title($chapterKey) : strtolower(preg_replace('/[^a-z0-9]+/i', '-', $chapterKey));
                $slug = 'ch-' . $sectionId . '-' . ($baseSlug ?: 'chapter');
                $this->wpdb->insert(
                    $tLessons,
                    [
                        'course_id'                => $courseId,
                        'section_id'               => $sectionId,
                        'slug'                     => $slug,
                        'title'                    => $chapterKey,
                        'description'              => sprintf('Core concept lecture, study notes, and high-yield chapter checkpoint for %s (%s).', $chapterKey, $subject),
                        'media_provider'           => 'local_fixture',
                        'media_reference'          => 'sample_lecture.mp4',
                        'duration_seconds'         => 900,
                        'sort_order'               => 1,
                        'status'                   => 'published',
                        'completion_threshold_pct' => 85,
                        'created_at'               => $now,
                        'updated_at'               => $now,
                    ],
                    ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%s']
                );
                $lessonId = (int) $this->wpdb->insert_id;
                if ($lessonId <= 0) {
                    continue;
                }
                $lessonsCreated++;
            }

            // Ensure a published checkpoint exists for this chapter's primary lesson
            $checkpointRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT id, status FROM {$tCheckpoints} WHERE lesson_id = %d ORDER BY id DESC LIMIT 1",
                $lessonId
            ), ARRAY_A);

            if ($checkpointRow && !empty($checkpointRow['id'])) {
                $checkpointId = (int) $checkpointRow['id'];
                if ((string) ($checkpointRow['status'] ?? '') !== 'published') {
                    $this->wpdb->update(
                        $tCheckpoints,
                        ['status' => 'published', 'updated_at' => $now],
                        ['id' => $checkpointId],
                        ['%s', '%s'],
                        ['%d']
                    );
                }
            } else {
                $this->wpdb->insert(
                    $tCheckpoints,
                    [
                        'lesson_id'          => $lessonId,
                        'title'              => 'Chapter Check: ' . $chapterKey,
                        'description'        => sprintf('High-Yield 2025/2026 PYQ checkpoint questions for %s (%s).', $chapterKey, $subject),
                        'status'             => 'published',
                        'passing_percentage' => 70.00,
                        'version'            => 1,
                        'created_by'         => $userId,
                        'created_at'         => $now,
                        'updated_at'         => $now,
                    ],
                    ['%d', '%s', '%s', '%s', '%f', '%d', '%d', '%s', '%s']
                );
                $checkpointId = (int) $this->wpdb->insert_id;
                if ($checkpointId <= 0) {
                    continue;
                }
                $checkpointsCreated++;
            }

            // Format choices & correct_choice_id matching wp_cnm_checkpoint_questions schema
            [$choicesJson, $correctChoiceId] = $this->formatCheckpointChoicesAndAnswer($q);

            $existingQ = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT id, choices, correct_choice_id, explanation FROM {$tQuestions} WHERE checkpoint_id = %d AND question_text = %s LIMIT 1",
                $checkpointId,
                (string) $q['stem_en']
            ), ARRAY_A);

            if ($existingQ && !empty($existingQ['id'])) {
                $questionId = (int) $existingQ['id'];
                if (
                    (string) $existingQ['choices'] === $choicesJson
                    && (string) $existingQ['correct_choice_id'] === $correctChoiceId
                    && (string) ($existingQ['explanation'] ?? '') === (string) $q['solution_en']
                ) {
                    $qSkipped++;
                } else {
                    $this->wpdb->update(
                        $tQuestions,
                        [
                            'choices'           => $choicesJson,
                            'correct_choice_id' => $correctChoiceId,
                            'explanation'       => (string) $q['solution_en'],
                            'updated_at'        => $now,
                        ],
                        ['id' => $questionId],
                        ['%s', '%s', '%s', '%s'],
                        ['%d']
                    );
                    $qUpdated++;
                }
            } else {
                $nextSort = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT COALESCE(MAX(sort_order), 0) + 1 FROM {$tQuestions} WHERE checkpoint_id = %d",
                    $checkpointId
                ));
                $this->wpdb->insert(
                    $tQuestions,
                    [
                        'checkpoint_id'     => $checkpointId,
                        'question_text'     => (string) $q['stem_en'],
                        'choices'           => $choicesJson,
                        'correct_choice_id' => $correctChoiceId,
                        'explanation'       => (string) $q['solution_en'],
                        'sort_order'        => $nextSort,
                        'created_at'        => $now,
                        'updated_at'        => $now,
                    ],
                    ['%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s']
                );
                $questionId = (int) $this->wpdb->insert_id;
                if ($questionId > 0) {
                    $qInserted++;
                }
            }

            if ($questionId > 0) {
                if (function_exists('update_option')) {
                    update_option("cnm_checkpoint_question_meta_{$questionId}", [
                        'question_uid'  => (string) $q['question_uid'],
                        'question_type' => (string) $q['question_type'],
                        'exam_stream'   => (string) $q['exam_stream'],
                        'subject'       => $subject,
                        'stem_hi'       => (string) ($q['stem_hi'] ?? ''),
                        'solution_hi'   => (string) ($q['solution_hi'] ?? ''),
                        'chapter_key'   => $chapterKey,
                        'pyq_year'      => isset($q['pyq_year']) ? (int) $q['pyq_year'] : null,
                        'difficulty'    => (string) $q['difficulty'],
                        'pack_version'  => StarterHighYieldPyqPack::PACK_VERSION,
                        'updated_at'    => $now,
                    ], false);
                }

                $chaptersTouched[$courseId . ':' . $sectionId] = $chapterKey;
                $subjectsTouched[$subject] = true;
                $coursesTouched[$courseId] = true;
            }
        }

        return [
            'questions_inserted'  => $qInserted,
            'questions_updated'   => $qUpdated,
            'questions_skipped'   => $qSkipped,
            'checkpoints_created' => $checkpointsCreated,
            'sections_created'    => $sectionsCreated,
            'lessons_created'     => $lessonsCreated,
            'chapters_covered'    => count($chaptersTouched),
            'subjects_covered'    => array_keys($subjectsTouched),
            'course_ids_covered'  => array_map('intval', array_keys($coursesTouched)),
        ];
    }

    /**
     * Match a canonical 2025/2026 `chapter_key` to an existing section in the subject's canonical
     * RECONNECT course using exact title, normalized punctuation-stripped title, and
     * `ChapterWeightageData` alias resolution (e.g., `Semiconductor Electronics` ->
     * `Semiconductor and Communication Systems`).
     *
     * @param int                              $courseId
     * @param string                           $subject
     * @param string                           $chapterKey
     * @param array<int, array<string, mixed>> $sections
     * @return int
     */
    protected function resolveSectionIdForChapter(int $courseId, string $subject, string $chapterKey, array $sections): int
    {
        $targetLower = strtolower(trim($chapterKey));
        $targetNorm  = ChapterWeightageData::normalizeChapterName($chapterKey);

        // 1. Exact case-insensitive title match (prefer highest sort_order if Class 12 duplicate e.g. Probability)
        $exactMatches = [];
        foreach ($sections as $sec) {
            $secTitle = trim((string) ($sec['title'] ?? ''));
            if (strtolower($secTitle) === $targetLower) {
                $exactMatches[] = (int) $sec['id'];
            }
        }
        if (!empty($exactMatches)) {
            return (int) end($exactMatches);
        }

        // 2. Normalized alphanumeric title match (handles "Organic Chemistry -Some Basic Principles...")
        foreach ($sections as $sec) {
            $secNorm = ChapterWeightageData::normalizeChapterName((string) ($sec['title'] ?? ''));
            if ($secNorm !== '' && $secNorm === $targetNorm) {
                return (int) $sec['id'];
            }
        }

        // 3. Alias resolution via ChapterWeightageData (handles "Semiconductor and Communication Systems" -> "Semiconductor Electronics")
        $exam = ($subject === 'Biology') ? 'NEET' : 'JEE_MAIN';
        foreach ($sections as $sec) {
            $secTitle = (string) ($sec['title'] ?? '');
            foreach (['Class 11', 'Class 12'] as $cls) {
                $w = ChapterWeightageData::getWeightage($exam, $cls, $subject, $secTitle);
                if (!empty($w['matched_chapter']) && strcasecmp((string) $w['matched_chapter'], $chapterKey) === 0) {
                    return (int) $sec['id'];
                }
            }
        }

        return 0;
    }

    /**
     * Format question choices and correct_choice_id for `wp_cnm_checkpoint_questions`.
     *
     * @param array<string, mixed> $q
     * @return array{0: string, 1: string}
     */
    protected function formatCheckpointChoicesAndAnswer(array $q): array
    {
        $qType = (string) $q['question_type'];
        $ans   = $q['correct_answer'];

        if ($qType === 'numerical') {
            $valStr = (string) ($ans['value'] ?? '');
            $unit   = isset($ans['unit']) && $ans['unit'] !== '' ? ' ' . (string) $ans['unit'] : '';
            $choices = [
                ['id' => 'NUM', 'text' => $valStr . $unit],
            ];
            return [(string) wp_json_encode($choices, JSON_UNESCAPED_UNICODE), substr($valStr, 0, 32)];
        }

        $choices = [];
        foreach ((array) ($q['options'] ?? []) as $optId => $optObj) {
            $item = [
                'id'   => strtoupper((string) $optId),
                'text' => is_array($optObj) ? (string) ($optObj['en'] ?? '') : (string) $optObj,
            ];
            if (is_array($optObj) && !empty($optObj['hi'])) {
                $item['text_hi'] = (string) $optObj['hi'];
            }
            $choices[] = $item;
        }

        if ($qType === 'multi_correct') {
            $correctId = implode(',', array_map('strtoupper', (array) ($ans['options'] ?? [])));
        } else {
            $correctId = strtoupper((string) ($ans['option'] ?? ''));
        }

        return [(string) wp_json_encode($choices, JSON_UNESCAPED_UNICODE), substr($correctId, 0, 32)];
    }
}
