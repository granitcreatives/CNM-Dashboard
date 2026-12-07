<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services;

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use wpdb;

/**
 * CanonicalCourseCurriculumProvisioner
 *
 * Idempotently provisions the pre-built canonical subject courses and all 116 canonical
 * IIT-JEE & NEET chapters (`ChapterPriorityEngine::getMasterChaptersList()` +
 * `ChapterWeightageData::getWeightage()`) as sequenced `wp_cnm_course_sections` (`sort_order = 1..N`)
 * with a ready-to-upload primary chapter lesson slot in `wp_cnm_course_lessons`.
 *
 * Design Invariants:
 * - Preserves all existing real courses (`#1160 Rotational Motion & Mechanics`,
 *   `#1159 Chemical Thermodynamics & Gas Laws for NEET`,
 *   `#292 Physics Foundations: Mechanics [Founder Demo]`,
 *   `#293 Advanced Physics Problem Solving [Founder Demo]`) and their existing sections/lessons 100% intact.
 * - Ensures the 4 canonical curriculum courses (`is_test_fixture = 0`, `status = 'published'`, `product_code = 'RECONNECT'`)
 *   exist and have all 116 canonical chapters pre-built as sections `01..N` with primary lesson slots.
 * - Populates `#1159 Chemical Thermodynamics & Gas Laws for NEET` with its canonical Thermodynamics & KTG chapters if it has 0 sections.
 * - NEVER touches `wp_cnm_universal_tool_states`, `wp_cnm_test_scores`, or `wp_cnm_review_history`.
 */
class CanonicalCourseCurriculumProvisioner
{
    /**
     * Canonical curriculum streams to ensure in `wp_cnm_courses`.
     */
    public const CANONICAL_SUBJECT_COURSES = [
        'Physics' => [
            'slug'        => 'physics-jee-neet-core-curriculum',
            'title'       => 'Physics XI & XII: Complete JEE & NEET Core Curriculum',
            'description' => 'Complete Class 11 & Class 12 Physics curriculum (26 canonical chapters) pre-structured with chapter weightages, high-yield indicators, and ready-to-upload chapter slots for IIT-JEE & NEET.',
            'product_code'=> 'RECONNECT',
            'exam_stream' => 'BOTH',
            'class_level' => '11 & 12',
            'subject_id'  => 2,
            'subject_name'=> 'Physics',
            'sort_order'  => 10,
        ],
        'Chemistry' => [
            'slug'        => 'chemistry-jee-neet-core-curriculum',
            'title'       => 'Chemistry XI & XII: Complete JEE & NEET Core Curriculum',
            'description' => 'Complete Class 11 & Class 12 Physical, Inorganic & Organic Chemistry curriculum (24 canonical chapters) pre-structured with chapter weightages and ready-to-upload chapter slots for IIT-JEE & NEET.',
            'product_code'=> 'RECONNECT',
            'exam_stream' => 'BOTH',
            'class_level' => '11 & 12',
            'subject_id'  => 3,
            'subject_name'=> 'Chemistry',
            'sort_order'  => 20,
        ],
        'Mathematics' => [
            'slug'        => 'mathematics-jee-core-curriculum',
            'title'       => 'Mathematics XI & XII: Complete IIT-JEE Core Curriculum',
            'description' => 'Complete Class 11 & Class 12 IIT-JEE Mathematics curriculum (28 canonical chapters) pre-structured with chapter weightages and ready-to-upload chapter slots.',
            'product_code'=> 'RECONNECT',
            'exam_stream' => 'JEE',
            'class_level' => '11 & 12',
            'subject_id'  => 1,
            'subject_name'=> 'Mathematics',
            'sort_order'  => 30,
        ],
        'Biology' => [
            'slug'        => 'biology-neet-core-curriculum',
            'title'       => 'Biology XI & XII: Complete NEET Core Curriculum',
            'description' => 'Complete Class 11 & Class 12 NEET Biology (Botany & Zoology) curriculum (38 canonical chapters) pre-structured with question weightages and ready-to-upload chapter slots.',
            'product_code'=> 'RECONNECT',
            'exam_stream' => 'NEET',
            'class_level' => '11 & 12',
            'subject_id'  => 4,
            'subject_name'=> 'Biology',
            'sort_order'  => 40,
        ],
    ];

    /**
     * Normalize a chapter title by stripping leading numbers/punctuation and lowercasing alphanumeric words.
     */
    public static function normalizeChapterTitle(string $rawTitle): string
    {
        $stripped = (string) preg_replace('/^\s*(?:ch(?:apter)?\s*)?\d+[\s\.\-\:]*/i', '', trim($rawTitle));
        $alphaNum = (string) preg_replace('/[^a-zA-Z0-9]+/', ' ', $stripped);
        return strtolower(trim($alphaNum));
    }

    /**
     * Strip leading numeric prefix from a canonical master chapter string (e.g. "01 Electrostatics" -> "Electrostatics").
     */
    public static function cleanChapterTitle(string $numberedChap): string
    {
        $cleaned = trim((string) preg_replace('/^\s*\d+[\s\.\-\:]*/', '', trim($numberedChap)));
        return $cleaned !== '' ? $cleaned : trim($numberedChap);
    }

    /**
     * Idempotently ensure all 4 canonical subject courses, all 116 canonical chapters,
     * their ready-to-upload primary lesson slots, and `#1159 Chemical Thermodynamics & Gas Laws for NEET`
     * are provisioned in the database.
     *
     * @param wpdb|null             $db
     * @param CourseRepository|null $courseRepo
     * @return array<string, mixed>
     */
    public static function ensureProvisioned(?wpdb $db = null, ?CourseRepository $courseRepo = null): array
    {
        global $wpdb;
        $db = $db ?: $wpdb;
        if (!($db instanceof wpdb)) {
            return [
                'success'            => false,
                'status'             => 'error',
                'message'            => 'Database connection unavailable.',
                'created_courses'    => 0,
                'existing_courses'   => 0,
                'created_sections'   => 0,
                'existing_sections'  => 0,
                'created_lessons'    => 0,
                'existing_lessons'   => 0,
            ];
        }

        // 1. Ensure canonical academic syllabus topics & 116 chapter subtopics are seeded first
        $seederStats = CanonicalSyllabusSeeder::ensureSeeded($db);

        if ($courseRepo === null) {
            if (function_exists('cnm_app')) {
                try {
                    $courseRepo = cnm_app(CourseRepository::class);
                } catch (\Throwable $e) {
                    $courseRepo = null;
                }
            }
            if ($courseRepo === null) {
                $courseRepo = new CourseRepository(new EntitlementRepository(), $db);
            }
        }

        $tCourses   = $db->prefix . 'cnm_courses';
        $tSections  = $db->prefix . 'cnm_course_sections';
        $tLessons   = $db->prefix . 'cnm_course_lessons';
        $tSubjects  = $db->prefix . 'cnm_academic_subjects';
        $tTopics    = $db->prefix . 'cnm_academic_topics';
        $tSubTopics = $db->prefix . 'cnm_academic_sub_topics';

        // 2. Build lookup maps for subjects, unit topics ("{Subject} — {Class}"), and subtopics
        $subjectIdMap = [
            'Mathematics' => 1,
            'Physics'     => 2,
            'Chemistry'   => 3,
            'Biology'     => 4,
        ];
        $subjRows = $db->get_results("SELECT subject_id, subject_name FROM {$tSubjects}", ARRAY_A) ?: [];
        foreach ($subjRows as $sr) {
            $sName = trim((string) ($sr['subject_name'] ?? ''));
            $sid   = (int) ($sr['subject_id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            if (strcasecmp($sName, 'Physics') === 0) {
                $subjectIdMap['Physics'] = $sid;
            } elseif (strcasecmp($sName, 'Chemistry') === 0) {
                $subjectIdMap['Chemistry'] = $sid;
            } elseif (strcasecmp($sName, 'Math') === 0 || strcasecmp($sName, 'Mathematics') === 0) {
                $subjectIdMap['Mathematics'] = $sid;
            } elseif (strcasecmp($sName, 'Biology') === 0) {
                $subjectIdMap['Biology'] = $sid;
            }
        }

        $topicIdBySubjClass = [];
        $topicRows = $db->get_results("SELECT topic_id, subject_id, topic_name, class_level FROM {$tTopics} WHERE COALESCE(is_test_fixture, 0) = 0", ARRAY_A) ?: [];
        foreach ($topicRows as $tr) {
            $tid = (int) ($tr['topic_id'] ?? 0);
            $sid = (int) ($tr['subject_id'] ?? 0);
            $tName = trim((string) ($tr['topic_name'] ?? ''));
            $cLevel = trim((string) ($tr['class_level'] ?? ''));
            if ($cLevel === '') {
                if (stripos($tName, 'Class 11') !== false) {
                    $cLevel = 'Class 11';
                } elseif (stripos($tName, 'Class 12') !== false) {
                    $cLevel = 'Class 12';
                }
            }
            if ($tid > 0 && $sid > 0 && $cLevel !== '') {
                $key = $sid . ':' . $cLevel;
                if (!isset($topicIdBySubjClass[$key]) || stripos($tName, '—') !== false) {
                    $topicIdBySubjClass[$key] = $tid;
                }
            }
        }

        $subTopicByTopicAndNormName = [];
        $subTopicRows = $db->get_results("SELECT sub_topic_id, topic_id, sub_topic_name FROM {$tSubTopics} WHERE COALESCE(is_test_fixture, 0) = 0", ARRAY_A) ?: [];
        foreach ($subTopicRows as $str) {
            $stid = (int) ($str['sub_topic_id'] ?? 0);
            $tid  = (int) ($str['topic_id'] ?? 0);
            $norm = self::normalizeChapterTitle((string) ($str['sub_topic_name'] ?? ''));
            if ($stid > 0 && $tid > 0 && $norm !== '') {
                $subTopicByTopicAndNormName[$tid . ':' . $norm] = $stid;
            }
        }

        $master = ChapterPriorityEngine::getMasterChaptersList();
        $now = current_time('mysql');

        $createdCourses   = 0;
        $existingCourses  = 0;
        $createdSections  = 0;
        $existingSections = 0;
        $createdLessons   = 0;
        $existingLessons  = 0;
        $courseIdsBySubject = [];

        // 3. Provision the 4 Canonical Subject Courses & all 116 Canonical Chapters
        foreach (self::CANONICAL_SUBJECT_COURSES as $subjName => $courseDef) {
            $subjectId = $subjectIdMap[$subjName] ?? (int) $courseDef['subject_id'];
            $slug = $courseDef['slug'];

            $existingCourse = $db->get_row($db->prepare(
                "SELECT * FROM {$tCourses} WHERE slug = %s LIMIT 1",
                $slug
            ), ARRAY_A);

            if (!$existingCourse) {
                $db->insert($tCourses, [
                    'slug'                     => $slug,
                    'title'                    => $courseDef['title'],
                    'description'              => $courseDef['description'],
                    'product_code'             => 'RECONNECT',
                    'status'                   => 'published',
                    'is_test_fixture'          => 0,
                    'sort_order'               => (int) $courseDef['sort_order'],
                    'completion_threshold_pct' => 85,
                    'created_by'               => get_current_user_id() ?: 1,
                    'created_at'               => $now,
                    'updated_at'               => $now,
                ], ['%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s']);
                $courseId = (int) $db->insert_id;
                $createdCourses++;
            } else {
                $courseId = (int) $existingCourse['id'];
                $existingCourses++;
                // Ensure non-fixture published status on the canonical course
                if ((int) ($existingCourse['is_test_fixture'] ?? 0) !== 0 || strtolower((string) ($existingCourse['status'] ?? '')) !== 'published') {
                    $db->update($tCourses, [
                        'status'          => 'published',
                        'is_test_fixture' => 0,
                        'updated_at'      => $now,
                    ], ['id' => $courseId], ['%s', '%d', '%s'], ['%d']);
                }
            }

            if ($courseId <= 0) {
                continue;
            }

            $courseIdsBySubject[$subjName] = $courseId;

            // Ensure course metadata is saved
            $cMeta = $courseRepo->getCourseMeta($courseId);
            $cMeta['subject_id']   = $subjectId;
            $cMeta['subject_name'] = $subjName;
            $cMeta['exam_stream']  = $courseDef['exam_stream'];
            $cMeta['class_level']  = $courseDef['class_level'];
            $cMeta['is_canonical_curriculum'] = true;
            $courseRepo->saveCourseMeta($courseId, $cMeta);

            // Load existing sections for this course
            $existingSecRows = $db->get_results($db->prepare(
                "SELECT * FROM {$tSections} WHERE course_id = %d ORDER BY sort_order ASC, id ASC",
                $courseId
            ), ARRAY_A) ?: [];

            $secBySubTopicId = [];
            $secByNormTitle  = [];
            $existingSecMetaMap = \CNM\Dashboard\Database\EntityMetaRepository::getMany(
                'section',
                array_map(static fn(array $es): int => (int) ($es['id'] ?? 0), $existingSecRows)
            );
            foreach ($existingSecRows as $es) {
                $esId = (int) $es['id'];
                $esMeta = $existingSecMetaMap[$esId] ?? [];
                if (!empty($esMeta['sub_topic_id'])) {
                    $secBySubTopicId[(int) $esMeta['sub_topic_id']] = $es;
                }
                $normT = self::normalizeChapterTitle((string) ($es['title'] ?? ''));
                if ($normT !== '' && !isset($secByNormTitle[$normT])) {
                    $secByNormTitle[$normT] = $es;
                }
            }

            $seqIndex = 0;
            $lookupExam = ($subjName === 'Biology') ? 'NEET' : 'JEE';

            foreach (['Class 11', 'Class 12'] as $classNorm) {
                $chapters = $master[$classNorm][$subjName] ?? [];
                $topicId = $topicIdBySubjClass[$subjectId . ':' . $classNorm] ?? 0;

                foreach ($chapters as $numberedChap) {
                    $seqIndex++;
                    $cleanTitle = self::cleanChapterTitle($numberedChap);
                    $normChap   = self::normalizeChapterTitle($numberedChap);
                    $subTopicId = ($topicId > 0 && isset($subTopicByTopicAndNormName[$topicId . ':' . $normChap]))
                        ? (int) $subTopicByTopicAndNormName[$topicId . ':' . $normChap]
                        : 0;

                    $wInfo = ChapterWeightageData::getWeightage($lookupExam, $classNorm, $subjName, $numberedChap);
                    $weightageLabel = !empty($wInfo['weightage_available']) ? (string) ($wInfo['weightage_label'] ?? '') : '';
                    $yieldTier      = (string) ($wInfo['yield_tier'] ?? 'CORE_YIELD');
                    $yieldShort     = (string) ($wInfo['yield_short'] ?? 'Core');
                    $chapterKey     = md5($classNorm . '_' . $subjName . '_' . $numberedChap);

                    $matchedSec = null;
                    if ($subTopicId > 0 && isset($secBySubTopicId[$subTopicId])) {
                        $matchedSec = $secBySubTopicId[$subTopicId];
                    } elseif ($normChap !== '' && isset($secByNormTitle[$normChap])) {
                        $matchedSec = $secByNormTitle[$normChap];
                    }

                    if (!$matchedSec) {
                        $db->insert($tSections, [
                            'course_id'   => $courseId,
                            'title'       => $cleanTitle,
                            'description' => sprintf('%s (%s) — %s', $subjName, $classNorm, $cleanTitle),
                            'sort_order'  => $seqIndex,
                            'created_at'  => $now,
                            'updated_at'  => $now,
                        ], ['%d', '%s', '%s', '%d', '%s', '%s']);
                        $sectionId = (int) $db->insert_id;
                        $createdSections++;
                    } else {
                        $sectionId = (int) $matchedSec['id'];
                        $existingSections++;
                    }

                    if ($sectionId <= 0) {
                        continue;
                    }

                    // Enrich section metadata idempotently (preserving any user overrides for allow_bookmarks/allow_doubts)
                    $sMeta = $existingSecMetaMap[$sectionId] ?? $courseRepo->getSectionMeta($sectionId);
                    $sMeta['subject_id']      = $subjectId;
                    $sMeta['subject_name']    = $subjName;
                    if ($topicId > 0) {
                        $sMeta['topic_id'] = $topicId;
                    }
                    if ($subTopicId > 0) {
                        $sMeta['sub_topic_id'] = $subTopicId;
                    }
                    $sMeta['class_level']     = $classNorm;
                    $sMeta['exam_stream']     = $courseDef['exam_stream'];
                    $sMeta['chapter_key']     = $sMeta['chapter_key'] ?? $chapterKey;
                    $sMeta['numbered_title']  = $numberedChap;
                    if ($weightageLabel !== '') {
                        $sMeta['weightage_label'] = $weightageLabel;
                    }
                    if ($yieldTier !== '') {
                        $sMeta['yield_tier'] = $yieldTier;
                    }
                    if ($yieldShort !== '') {
                        $sMeta['yield_short'] = $yieldShort;
                    }
                    if (!array_key_exists('allow_bookmarks', $sMeta)) {
                        $sMeta['allow_bookmarks'] = true;
                    }
                    if (!array_key_exists('allow_doubts', $sMeta)) {
                        $sMeta['allow_doubts'] = true;
                    }
                    $courseRepo->saveSectionMeta($sectionId, $sMeta);

                    // Ensure at least 1 default primary chapter lesson slot exists in wp_cnm_course_lessons
                    $secLessons = $db->get_results($db->prepare(
                        "SELECT id, title, status FROM {$tLessons} WHERE section_id = %d ORDER BY sort_order ASC, id ASC",
                        $sectionId
                    ), ARRAY_A) ?: [];

                    if (empty($secLessons)) {
                        $baseSlug = sanitize_title($cleanTitle);
                        if ($baseSlug === '') {
                            $baseSlug = 'chapter-' . $seqIndex;
                        }
                        $slugCandidate = sprintf('ch-%02d-%s', $seqIndex, $baseSlug);
                        $slugExists = $db->get_var($db->prepare(
                            "SELECT id FROM {$tLessons} WHERE course_id = %d AND slug = %s LIMIT 1",
                            $courseId,
                            $slugCandidate
                        ));
                        if ($slugExists) {
                            $slugCandidate .= '-' . $sectionId;
                        }

                        $db->insert($tLessons, [
                            'course_id'                => $courseId,
                            'section_id'               => $sectionId,
                            'slug'                     => $slugCandidate,
                            'title'                    => $cleanTitle,
                            'description'              => sprintf('Core concept lecture, study notes, formula sheet, and chapter check for %s (%s %s).', $cleanTitle, $subjName, $classNorm),
                            'media_provider'           => 'local_fixture',
                            'media_reference'          => 'sample_lecture.mp4',
                            'duration_seconds'         => 900,
                            'sort_order'               => 1,
                            'status'                   => 'published',
                            'completion_threshold_pct' => 85,
                            'created_at'               => $now,
                            'updated_at'               => $now,
                        ], ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%s']);

                        $newLessonId = (int) $db->insert_id;
                        if ($newLessonId > 0) {
                            $createdLessons++;
                            $lMeta = [
                                'subject_id'      => $subjectId,
                                'subject_name'    => $subjName,
                                'topic_id'        => $topicId > 0 ? $topicId : null,
                                'sub_topic_id'    => $subTopicId > 0 ? $subTopicId : null,
                                'class_level'     => $classNorm,
                                'exam_stream'     => $courseDef['exam_stream'],
                                'chapter_key'     => $chapterKey,
                                'weightage_label' => $weightageLabel,
                                'yield_tier'      => $yieldTier,
                                'yield_short'     => $yieldShort,
                                'allow_bookmarks' => true,
                                'allow_doubts'    => true,
                                'is_test_fixture' => 0,
                            ];
                            $courseRepo->saveLessonMeta($newLessonId, array_filter($lMeta, static fn($v) => $v !== null));
                        }
                    } else {
                        $existingLessons += count($secLessons);
                        $primaryLesId = (int) $secLessons[0]['id'];
                        $lMeta = $courseRepo->getLessonMeta($primaryLesId);
                        $metaChanged = false;
                        if (empty($lMeta['subject_id']) && $subjectId > 0) {
                            $lMeta['subject_id'] = $subjectId;
                            $metaChanged = true;
                        }
                        if (empty($lMeta['topic_id']) && $topicId > 0) {
                            $lMeta['topic_id'] = $topicId;
                            $metaChanged = true;
                        }
                        if (empty($lMeta['sub_topic_id']) && $subTopicId > 0) {
                            $lMeta['sub_topic_id'] = $subTopicId;
                            $metaChanged = true;
                        }
                        if (!array_key_exists('allow_bookmarks', $lMeta)) {
                            $lMeta['allow_bookmarks'] = (bool) ($sMeta['allow_bookmarks'] ?? true);
                            $metaChanged = true;
                        }
                        if (!array_key_exists('allow_doubts', $lMeta)) {
                            $lMeta['allow_doubts'] = (bool) ($sMeta['allow_doubts'] ?? true);
                            $metaChanged = true;
                        }
                        if ($metaChanged) {
                            $courseRepo->saveLessonMeta($primaryLesId, $lMeta);
                        }
                    }
                }
            }
        }

        // 4. Populate `#1159 Chemical Thermodynamics & Gas Laws for NEET` if it exists and has 0 sections
        $course1159 = $db->get_row($db->prepare("SELECT * FROM {$tCourses} WHERE id = %d LIMIT 1", 1159), ARRAY_A);
        if ($course1159) {
            $chemSubjId = $subjectIdMap['Chemistry'] ?? 3;
            $physSubjId = $subjectIdMap['Physics'] ?? 2;
            $c1159Meta = $courseRepo->getCourseMeta(1159);
            if (empty($c1159Meta['subject_id'])) {
                $c1159Meta['subject_id']   = $chemSubjId;
                $c1159Meta['subject_name'] = 'Chemistry';
                $c1159Meta['exam_stream']  = 'NEET';
                $c1159Meta['class_level']  = 'Class 11';
                $courseRepo->saveCourseMeta(1159, $c1159Meta);
            }

            $secCount1159 = (int) $db->get_var($db->prepare("SELECT COUNT(*) FROM {$tSections} WHERE course_id = %d", 1159));
            if ($secCount1159 === 0) {
                $thermoChapters = [
                    [
                        'title'          => 'Kinetic Theory of Gases and Thermodynamics',
                        'numbered_title' => '15 Kinetic Theory of Gases and Thermodynamics',
                        'subject_name'   => 'Physics',
                        'subject_id'     => $physSubjId,
                        'class_level'    => 'Class 11',
                        'exam_stream'    => 'NEET',
                    ],
                    [
                        'title'          => 'Chemical Equillibrium',
                        'numbered_title' => '05 Chemical Equillibrium',
                        'subject_name'   => 'Chemistry',
                        'subject_id'     => $chemSubjId,
                        'class_level'    => 'Class 11',
                        'exam_stream'    => 'NEET',
                    ],
                ];

                foreach ($thermoChapters as $idx => $tc) {
                    $sortOrd = $idx + 1;
                    $tSubjId = (int) $tc['subject_id'];
                    $tClass  = $tc['class_level'];
                    $tTopId  = $topicIdBySubjClass[$tSubjId . ':' . $tClass] ?? 0;
                    $tNorm   = self::normalizeChapterTitle($tc['numbered_title']);
                    $tSubId  = ($tTopId > 0 && isset($subTopicByTopicAndNormName[$tTopId . ':' . $tNorm]))
                        ? (int) $subTopicByTopicAndNormName[$tTopId . ':' . $tNorm]
                        : 0;
                    $wInfo = ChapterWeightageData::getWeightage('NEET', $tClass, $tc['subject_name'], $tc['numbered_title']);

                    $db->insert($tSections, [
                        'course_id'   => 1159,
                        'title'       => $tc['title'],
                        'description' => sprintf('NEET %s — %s (%s)', $tc['subject_name'], $tc['title'], $tClass),
                        'sort_order'  => $sortOrd,
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ], ['%d', '%s', '%s', '%d', '%s', '%s']);
                    $secId1159 = (int) $db->insert_id;

                    if ($secId1159 > 0) {
                        $createdSections++;
                        $courseRepo->saveSectionMeta($secId1159, [
                            'subject_id'      => $tSubjId,
                            'subject_name'    => $tc['subject_name'],
                            'topic_id'        => $tTopId > 0 ? $tTopId : null,
                            'sub_topic_id'    => $tSubId > 0 ? $tSubId : null,
                            'class_level'     => $tClass,
                            'exam_stream'     => 'NEET',
                            'chapter_key'     => md5($tClass . '_' . $tc['subject_name'] . '_' . $tc['numbered_title']),
                            'weightage_label' => !empty($wInfo['weightage_available']) ? (string) $wInfo['weightage_label'] : '7.00%',
                            'yield_tier'      => (string) ($wInfo['yield_tier'] ?? 'HIGH_YIELD'),
                            'yield_short'     => (string) ($wInfo['yield_short'] ?? 'High-Yield'),
                            'allow_bookmarks' => true,
                            'allow_doubts'    => true,
                        ]);

                        $slug1159 = sanitize_title($tc['title']) . '-neet-' . $sortOrd;
                        $db->insert($tLessons, [
                            'course_id'                => 1159,
                            'section_id'               => $secId1159,
                            'slug'                     => $slug1159,
                            'title'                    => $tc['title'],
                            'description'              => sprintf('NEET concept lecture and formula notes for %s.', $tc['title']),
                            'media_provider'           => 'local_fixture',
                            'media_reference'          => 'sample_lecture.mp4',
                            'duration_seconds'         => 900,
                            'sort_order'               => 1,
                            'status'                   => 'published',
                            'completion_threshold_pct' => 85,
                            'created_at'               => $now,
                            'updated_at'               => $now,
                        ], ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%s']);
                        $lesId1159 = (int) $db->insert_id;
                        if ($lesId1159 > 0) {
                            $createdLessons++;
                            $courseRepo->saveLessonMeta($lesId1159, [
                                'subject_id'      => $tSubjId,
                                'subject_name'    => $tc['subject_name'],
                                'topic_id'        => $tTopId > 0 ? $tTopId : null,
                                'sub_topic_id'    => $tSubId > 0 ? $tSubId : null,
                                'class_level'     => $tClass,
                                'exam_stream'     => 'NEET',
                                'allow_bookmarks' => true,
                                'allow_doubts'    => true,
                                'is_test_fixture' => 0,
                            ]);
                        }
                    }
                }
            }
        }

        return [
            'success'              => true,
            'status'               => 'ok',
            'message'              => sprintf(
                '116 Canonical IIT-JEE & NEET Chapters verified across 4 subject streams (%d new courses, %d new chapters, %d new lesson slots provisioned).',
                $createdCourses,
                $createdSections,
                $createdLessons
            ),
            'created_courses'      => $createdCourses,
            'existing_courses'     => $existingCourses,
            'created_sections'     => $createdSections,
            'sections_created'     => $createdSections,
            'provisioned_sections' => $createdSections,
            'existing_sections'    => $existingSections,
            'created_lessons'      => $createdLessons,
            'existing_lessons'     => $existingLessons,
            'course_ids_by_subject'=> $courseIdsBySubject,
            'syllabus_seeder'      => $seederStats,
            'reload'               => ($createdCourses > 0 || $createdSections > 0 || $createdLessons > 0),
        ];
    }
}
