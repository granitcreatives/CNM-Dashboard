<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services;

use wpdb;

/**
 * CanonicalSyllabusSeeder
 *
 * Idempotently seeds the 8 Class-Subject Syllabus Units into `wp_cnm_academic_topics`
 * and all 116 Canonical IIT-JEE & NEET Curriculum Chapters into `wp_cnm_academic_sub_topics`
 * (26 Physics, 24 Chemistry, 28 JEE Mathematics, 38 NEET Biology).
 *
 * Design Invariants:
 * - Preserves existing legacy topic rows (1..3) and subtopic rows (1..5) untouched.
 * - Sets `chapter_key = NULL` on the 8 Class-Subject grouping topics and `is_required = 0`
 *   on the 116 chapter-level rows in `wp_cnm_academic_sub_topics` so that Rank Snapshot's
 *   per-chapter subtopic-breakdown check (`WHERE COALESCE(st.is_required, 1) = 1`) continues
 *   to distinguish chapter-level ratings (`subtopics_configured = false`) from admin-authored
 *   subtopic breakdowns (`is_required = 1`), while Admin Curriculum (`/admin/courses`),
 *   7-Tab Authoring Studio (`/admin/reconnect-authoring` Gate 5), Focus Block Timer,
 *   Test Management, and Study Planner have all 116 chapters available.
 */
class CanonicalSyllabusSeeder
{
    /**
     * Subject name -> canonical subject_id mapping in `wp_cnm_academic_subjects`.
     */
    private const SUBJECT_DEFINITIONS = [
        'Mathematics' => ['default_id' => 1, 'db_names' => ['Math', 'Mathematics']],
        'Physics'     => ['default_id' => 2, 'db_names' => ['Physics']],
        'Chemistry'   => ['default_id' => 3, 'db_names' => ['Chemistry']],
        'Biology'     => ['default_id' => 4, 'db_names' => ['Biology']],
    ];

    /**
     * Exam scope by canonical subject.
     */
    private const SUBJECT_EXAM_SCOPE = [
        'Physics'     => 'BOTH',
        'Chemistry'   => 'BOTH',
        'Mathematics' => 'JEE',
        'Biology'     => 'NEET',
    ];

    /**
     * Ensure all 4 subjects, 8 Class-Subject unit topics, and 116 canonical chapters exist in DB.
     *
     * @param wpdb|null $db
     * @return array{subjects_checked:int,topics_inserted:int,Topics_existing:int,chapters_inserted:int,chapters_existing:int}
     */
    public static function ensureSeeded(?wpdb $db = null): array
    {
        global $wpdb;
        $db = $db ?: $wpdb;
        if (!($db instanceof wpdb)) {
            return [
                'subjects_checked'  => 0,
                'topics_inserted'   => 0,
                'topics_existing'   => 0,
                'chapters_inserted' => 0,
                'chapters_existing' => 0,
            ];
        }

        $tSubjects  = $db->prefix . 'cnm_academic_subjects';
        $tTopics    = $db->prefix . 'cnm_academic_topics';
        $tSubTopics = $db->prefix . 'cnm_academic_sub_topics';

        // Verify tables exist
        if (
            $db->get_var($db->prepare('SHOW TABLES LIKE %s', $tSubjects)) !== $tSubjects
            || $db->get_var($db->prepare('SHOW TABLES LIKE %s', $tTopics)) !== $tTopics
            || $db->get_var($db->prepare('SHOW TABLES LIKE %s', $tSubTopics)) !== $tSubTopics
        ) {
            return [
                'subjects_checked'  => 0,
                'topics_inserted'   => 0,
                'topics_existing'   => 0,
                'chapters_inserted' => 0,
                'chapters_existing' => 0,
            ];
        }

        // Check if extended columns exist on cnm_academic_topics / cnm_academic_sub_topics
        $topicCols = $db->get_col("SHOW COLUMNS FROM {$tTopics}", 0) ?: [];
        $subCols   = $db->get_col("SHOW COLUMNS FROM {$tSubTopics}", 0) ?: [];
        $hasExtendedTopics = in_array('class_level', $topicCols, true) && in_array('exam_scope', $topicCols, true);
        $hasExtendedSubs   = in_array('is_required', $subCols, true) && in_array('sort_order', $subCols, true);

        // 1. Resolve or seed the 4 canonical subjects
        $subjectIds = [];
        $existingSubjects = $db->get_results("SELECT subject_id, subject_name FROM {$tSubjects}", ARRAY_A) ?: [];
        foreach (self::SUBJECT_DEFINITIONS as $canonicalSubj => $def) {
            $foundId = 0;
            foreach ($existingSubjects as $sRow) {
                $sName = trim((string) ($sRow['subject_name'] ?? ''));
                foreach ($def['db_names'] as $candidateName) {
                    if (strcasecmp($sName, $candidateName) === 0) {
                        $foundId = (int) $sRow['subject_id'];
                        break 2;
                    }
                }
            }
            if ($foundId <= 0) {
                $db->insert($tSubjects, [
                    'subject_name' => $def['db_names'][0],
                ], ['%s']);
                $foundId = (int) $db->insert_id;
            }
            $subjectIds[$canonicalSubj] = $foundId;
        }

        $master = ChapterPriorityEngine::getMasterChaptersList();
        $topicsInserted   = 0;
        $topicsExisting   = 0;
        $chaptersInserted = 0;
        $chaptersExisting = 0;

        foreach (['Class 11', 'Class 12'] as $classNorm) {
            $classOrder = ($classNorm === 'Class 11') ? 11 : 12;
            foreach (['Physics', 'Chemistry', 'Mathematics', 'Biology'] as $subjName) {
                $subjectId = $subjectIds[$subjName] ?? 0;
                if ($subjectId <= 0) {
                    continue;
                }
                $unitTopicName = "{$subjName} — {$classNorm}";
                $examScope = self::SUBJECT_EXAM_SCOPE[$subjName] ?? 'BOTH';

                // Check if unit topic already exists
                $topicId = (int) $db->get_var($db->prepare(
                    "SELECT topic_id FROM {$tTopics} WHERE subject_id = %d AND topic_name = %s LIMIT 1",
                    $subjectId,
                    $unitTopicName
                ));

                if ($topicId <= 0) {
                    if ($hasExtendedTopics) {
                        $db->insert($tTopics, [
                            'subject_id'      => $subjectId,
                            'topic_name'      => $unitTopicName,
                            'chapter_key'     => null,
                            'class_level'     => $classNorm,
                            'exam_scope'      => $examScope,
                            'sort_order'      => $classOrder,
                            'is_test_fixture' => 0,
                        ], ['%d', '%s', '%s', '%s', '%s', '%d', '%d']);
                    } else {
                        $db->insert($tTopics, [
                            'subject_id' => $subjectId,
                            'topic_name' => $unitTopicName,
                        ], ['%d', '%s']);
                    }
                    $topicId = (int) $db->insert_id;
                    $topicsInserted++;
                } else {
                    $topicsExisting++;
                }

                if ($topicId <= 0) {
                    continue;
                }

                // Seed canonical chapters under this Class-Subject topic with is_required = 0
                $chapters = $master[$classNorm][$subjName] ?? [];
                foreach ($chapters as $idx => $numberedChap) {
                    $sortOrder = $idx + 1;
                    $existingSubId = (int) $db->get_var($db->prepare(
                        "SELECT sub_topic_id FROM {$tSubTopics} WHERE topic_id = %d AND sub_topic_name = %s LIMIT 1",
                        $topicId,
                        $numberedChap
                    ));
                    if ($existingSubId <= 0) {
                        if ($hasExtendedSubs) {
                            $db->insert($tSubTopics, [
                                'topic_id'        => $topicId,
                                'sub_topic_name'  => $numberedChap,
                                'is_required'     => 0,
                                'sort_order'      => $sortOrder,
                                'is_test_fixture' => 0,
                            ], ['%d', '%s', '%d', '%d', '%d']);
                        } else {
                            $db->insert($tSubTopics, [
                                'topic_id'       => $topicId,
                                'sub_topic_name' => $numberedChap,
                            ], ['%d', '%s']);
                        }
                        $chaptersInserted++;
                    } else {
                        $chaptersExisting++;
                    }
                }
            }
        }

        return [
            'subjects_checked'  => count($subjectIds),
            'topics_inserted'   => $topicsInserted,
            'topics_existing'   => $topicsExisting,
            'chapters_inserted' => $chaptersInserted,
            'chapters_existing' => $chaptersExisting,
        ];
    }
}
