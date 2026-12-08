<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Reinforce;

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use wpdb;

/**
 * REINFORCE Practice Repository
 *
 * Dedicated repository for REINFORCE practice sets, DPPs, topic map,
 * continue practice, and student practice progress metrics.
 */
class ReinforcePracticeRepository {
    protected wpdb $wpdb;
    protected CourseRepository $courseRepo;
    protected CheckpointRepository $checkpointRepo;

    public function __construct(?wpdb $wpdb = null) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->courseRepo = function_exists('cnm_app')
            ? cnm_app(CourseRepository::class)
            : new CourseRepository(new EntitlementRepository(), $this->wpdb);
        $this->checkpointRepo = function_exists('cnm_app')
            ? cnm_app(CheckpointRepository::class)
            : new CheckpointRepository($this->courseRepo, null, null, null, $this->wpdb);
    }

    /**
     * Build URL with optional return_to and parent student_id scoping.
     */
    public function buildUrl(string $path, ?string $returnTo = null, bool $isParentView = false, ?int $studentId = null): string {
        $params = [];
        if (!empty($returnTo)) {
            $params['return_to'] = $returnTo;
        }
        if ($isParentView && $studentId && $studentId > 0) {
            $params['student_id'] = $studentId;
        }
        $url = site_url($path);
        if (!empty($params)) {
            $query = http_build_query($params);
            $url .= (strpos($url, '?') !== false ? '&' : '?') . $query;
        }
        return $url;
    }

    /**
     * Get published REINFORCE courses.
     *
     * @return array
     */
    public function getPublishedReinforceCourses(): array {
        $p = $this->wpdb->prefix;
        $sql = "SELECT id, title, slug, product_code, status, description, created_at
                FROM {$p}cnm_courses
                WHERE LOWER(product_code) = 'reinforce'
                  AND status = 'published'" . \CNM\Dashboard\Database\CourseRepository::studentVisibleCourseSqlFilter() . "
                ORDER BY sort_order ASC, id ASC";
        $results = $this->wpdb->get_results($sql, ARRAY_A);
        return is_array($results) ? $results : [];
    }

    /**
     * Get all published practice sets / lessons with checkpoint and student progress details.
     *
     * @param int|null $studentId
     * @param array $filters (exam, subject, chapter, skill, status, search)
     * @param string|null $returnTo
     * @param bool $isParentView
     * @return array
     */
    public function getPublishedPracticeSets(?int $studentId = null, array $filters = [], ?string $returnTo = null, bool $isParentView = false): array {
        $p = $this->wpdb->prefix;

        $sql = "SELECT l.id AS lesson_id, l.course_id, l.section_id, l.title AS lesson_title,
                       l.slug AS lesson_slug, l.duration_seconds, l.sort_order AS lesson_sort_order,
                       l.created_at AS lesson_created_at,
                       sec.title AS section_title,
                       c.id AS course_id, c.title AS course_title, c.slug AS course_slug,
                       chk.id AS checkpoint_id, chk.title AS checkpoint_title,
                       chk.description AS checkpoint_description,
                       chk.passing_percentage, chk.status AS checkpoint_status,
                       (SELECT COUNT(*) FROM {$p}cnm_checkpoint_questions cq 
                        WHERE cq.checkpoint_id = chk.id) AS question_count
                FROM {$p}cnm_course_lessons l
                INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
                LEFT JOIN {$p}cnm_course_sections sec ON sec.id = l.section_id
                LEFT JOIN {$p}cnm_checkpoints chk ON chk.lesson_id = l.id AND chk.status = 'published'
                WHERE LOWER(c.product_code) = 'reinforce'
                  AND c.status = 'published'" . \CNM\Dashboard\Database\CourseRepository::studentVisibleCourseSqlFilter('c') . "
                  AND l.status = 'published'
                ORDER BY c.sort_order ASC, l.sort_order ASC, l.id ASC";

        $rows = $this->wpdb->get_results($sql, ARRAY_A);
        if (!is_array($rows)) {
            return [];
        }

        $sets = [];
        foreach ($rows as $row) {
            $lessonId = (int) $row['lesson_id'];
            $chkId = !empty($row['checkpoint_id']) ? (int) $row['checkpoint_id'] : 0;
            $qCount = (int) ($row['question_count'] ?? 0);

            // Read lesson metadata
            $lessonMeta = $this->courseRepo->getLessonMeta($lessonId);
            $subTopicId = !empty($lessonMeta['sub_topic_id']) ? (int) $lessonMeta['sub_topic_id'] : null;
            $topicId    = !empty($lessonMeta['topic_id']) ? (int) $lessonMeta['topic_id'] : null;
            $subjectId  = !empty($lessonMeta['subject_id']) ? (int) $lessonMeta['subject_id'] : null;
            $linkedConceptId = !empty($lessonMeta['linked_concept_lesson_id']) ? (int) $lessonMeta['linked_concept_lesson_id'] : null;

            // Course metadata for exam track fallback
            $courseMeta = $this->courseRepo->getCourseMeta((int) $row['course_id']);
            $examTrack  = !empty($lessonMeta['exam_track']) ? (string) $lessonMeta['exam_track'] : (!empty($courseMeta['exam_track']) ? (string) $courseMeta['exam_track'] : 'jee');

            // Resolve academic taxonomy
            $taxonomy = $this->courseRepo->resolveAcademicTaxonomy($subTopicId, $topicId, $subjectId);
            $subjectName = !empty($taxonomy['subject_name']) ? (string) $taxonomy['subject_name'] : 'Mapping pending';
            $subjectKey  = !empty($taxonomy['subject_key']) ? (string) $taxonomy['subject_key'] : sanitize_key($subjectName);
            $chapterName = !empty($taxonomy['topic_name']) ? (string) $taxonomy['topic_name'] : (!empty($row['section_title']) ? (string) $row['section_title'] : 'Mapping pending');
            $skillTag    = $this->inferSkillTag($lessonMeta);

            // Resolve linked concept status
            $conceptStatus = $this->resolveLinkedConceptStatus(
                $studentId,
                $linkedConceptId,
                $subTopicId,
                $returnTo,
                $isParentView
            );

            // Student attempt details
            $attemptInfo = [
                'status'         => 'not_started',
                'attempt_number' => 0,
                'score'          => 0.0,
                'total_questions'=> $qCount,
                'is_passed'      => false,
                'completed_at'   => null,
                'last_activity'  => null,
            ];

            if ($studentId > 0 && $chkId > 0) {
                $attempt = $this->getLatestAttemptForStudent($studentId, $chkId);
                if ($attempt) {
                    $attemptInfo['status'] = $attempt['status']; // 'in_progress' or 'completed'
                    $attemptInfo['attempt_number'] = (int) $attempt['attempt_number'];
                    $attemptInfo['score'] = (float) ($attempt['score_obtained'] ?? $attempt['correct_count'] ?? 0.0);
                    $attemptInfo['total_questions'] = (int) ($attempt['total_questions'] ?? $qCount);
                    $passing = (float) ($row['passing_percentage'] ?? 60.0);
                    $pct = (float) ($attempt['score_percentage'] ?? (($attemptInfo['score'] / max(1, $attemptInfo['total_questions'])) * 100.0));
                    $attemptInfo['is_passed'] = ($attempt['status'] === 'completed' && $pct >= $passing);
                    $attemptInfo['completed_at'] = $attempt['submitted_at'] ?? $attempt['updated_at'];
                    $attemptInfo['last_activity'] = $attempt['updated_at'] ?? $attempt['created_at'];
                }
            }

            // Estimate practice time: ~2 minutes per question or duration_seconds
            $durationMin = (int) ($row['duration_seconds'] ?? 0) > 0
                ? (int) ceil(((int) $row['duration_seconds']) / 60)
                : max(10, $qCount * 2);

            $setItem = [
                'id'                   => $lessonId,
                'lesson_id'            => $lessonId,
                'course_id'            => (int) $row['course_id'],
                'course_title'         => $row['course_title'],
                'title'                => $row['lesson_title'],
                'slug'                 => $row['lesson_slug'],
                'checkpoint_id'        => $chkId,
                'checkpoint_title'     => $row['checkpoint_title'] ?: $row['lesson_title'],
                'description'          => $row['checkpoint_description'] ?: '',
                'question_count'       => $qCount,
                'duration_minutes'     => $durationMin,
                'passing_percentage'   => (float) ($row['passing_percentage'] ?? 60.0),
                'exam_track'           => strtolower($examTrack),
                'subject_id'           => $subjectId,
                'subject_name'         => $subjectName,
                'subject_key'          => $subjectKey,
                'chapter_id'           => $topicId,
                'chapter_name'         => $chapterName,
                'skill_tag'            => $skillTag,
                'linked_concept'       => $conceptStatus,
                'attempt'              => $attemptInfo,
                'url'                  => $this->buildUrl('/dashboard/reinforce/workspace/' . $lessonId, $returnTo, $isParentView, $studentId),
                'player_url'           => $this->buildUrl('/dashboard/courses/lesson/' . $lessonId, $returnTo, $isParentView, $studentId),
            ];

            // Apply filters if provided
            if (!$this->matchesFilters($setItem, $filters)) {
                continue;
            }

            $sets[] = $setItem;
        }

        return $sets;
    }

    /**
     * Check if a set matches filter criteria.
     */
    protected function matchesFilters(array $item, array $filters): bool {
        if (!empty($filters['exam'])) {
            $exam = strtolower(trim((string) $filters['exam']));
            if ($exam !== 'all' && strtolower((string)($item['exam_track'] ?? '')) !== $exam) {
                return false;
            }
        }

        if (!empty($filters['subject'])) {
            $subj = strtolower(trim((string) $filters['subject']));
            if ($subj !== 'all' && strtolower((string)($item['subject_key'] ?? '')) !== $subj && strtolower((string)($item['subject_name'] ?? '')) !== $subj) {
                return false;
            }
        }

        if (!empty($filters['chapter'])) {
            $chap = trim((string) $filters['chapter']);
            if ($chap !== 'all' && (string)($item['chapter_id'] ?? '') !== $chap && strcasecmp((string)($item['chapter_name'] ?? ''), $chap) !== 0) {
                return false;
            }
        }

        if (!empty($filters['skill'])) {
            $skill = strtolower(trim((string) $filters['skill']));
            if ($skill !== 'all' && strtolower((string)($item['skill_tag'] ?? '')) !== $skill) {
                return false;
            }
        }

        if (!empty($filters['status'])) {
            $st = strtolower(trim((string) $filters['status']));
            if ($st !== 'all') {
                $itemSt = $item['attempt']['status'];
                if ($st === 'completed' && $itemSt !== 'completed') {
                    return false;
                }
                if ($st === 'in_progress' && $itemSt !== 'in_progress') {
                    return false;
                }
                if ($st === 'not_started' && $itemSt !== 'not_started') {
                    return false;
                }
            }
        }

        if (!empty($filters['search'])) {
            $q = strtolower(trim((string) $filters['search']));
            $haystack = strtolower(($item['title'] ?? '') . ' ' . ($item['chapter_name'] ?? '') . ' ' . ($item['subject_name'] ?? '') . ' ' . ($item['description'] ?? ''));
            if (strpos($haystack, $q) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Resolve honest status of the linked RECONNECT concept lesson.
     */
    protected function resolveLinkedConceptStatus(?int $studentId, ?int $conceptLessonId, ?int $subTopicId, ?string $returnTo = null, bool $isParentView = false): array {
        $p = $this->wpdb->prefix;

        $targetConceptId = $conceptLessonId;
        if ((!$targetConceptId || $targetConceptId <= 0) && $subTopicId && $subTopicId > 0) {
            $subTopicMap = get_option('cnm_taxonomy_subtopic_lessons', []);
            if (is_array($subTopicMap) && !empty($subTopicMap[$subTopicId])) {
                foreach ($subTopicMap[$subTopicId] as $candidateLessonId) {
                    $cRow = $this->wpdb->get_row($this->wpdb->prepare(
                        "SELECT l.id FROM {$p}cnm_course_lessons l
                         INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
                         WHERE l.id = %d AND LOWER(c.product_code) = 'reconnect'
                           AND c.status = 'published' AND COALESCE(c.is_test_fixture, 0) = 0
                           AND l.status = 'published' LIMIT 1",
                        $candidateLessonId
                    ), ARRAY_A);
                    if ($cRow) {
                        $targetConceptId = (int) $cRow['id'];
                        break;
                    }
                }
            }
        }

        if (!$targetConceptId || $targetConceptId <= 0) {
            return [
                'has_concept'  => false,
                'concept_id'   => null,
                'concept_title'=> null,
                'status'       => 'none',
                'url'          => null,
                'is_ready'     => true, // No blocking prerequisite
            ];
        }

        $conceptLesson = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT l.id, l.title, l.duration_seconds 
             FROM {$p}cnm_course_lessons l
             INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
             WHERE l.id = %d AND c.status = 'published' AND COALESCE(c.is_test_fixture, 0) = 0
               AND l.status = 'published'",
            $targetConceptId
        ), ARRAY_A);

        if (!$conceptLesson) {
            return [
                'has_concept'  => false,
                'concept_id'   => null,
                'concept_title'=> null,
                'status'       => 'none',
                'url'          => null,
                'is_ready'     => true,
            ];
        }

        $conceptStatus = 'not_started';
        $watchedPercent = 0.0;
        if ($studentId && $studentId > 0) {
            $prog = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT watched_seconds, is_completed 
                 FROM {$p}cnm_lecture_progress 
                 WHERE student_id = %d AND lesson_id = %d",
                $studentId,
                $targetConceptId
            ), ARRAY_A);

            if ($prog) {
                $dur = max(1, (int) ($conceptLesson['duration_seconds'] ?? 600));
                $watched = (int) ($prog['watched_seconds'] ?? 0);
                $watchedPercent = min(100.0, ($watched / $dur) * 100.0);
                if (!empty($prog['is_completed']) || $watchedPercent >= 80.0) {
                    $conceptStatus = 'completed';
                } elseif ($watched > 0) {
                    $conceptStatus = 'in_progress';
                }
            }
        }

        $conceptUrlParams = ['return_to' => 'reinforce_map'];
        if (!empty($returnTo)) {
            $conceptUrlParams['parent_return_to'] = $returnTo;
        }
        if ($isParentView && $studentId && $studentId > 0) {
            $conceptUrlParams['student_id'] = $studentId;
        }
        $conceptUrl = site_url('/dashboard/courses/lesson/' . (int) $conceptLesson['id']) . '?' . http_build_query($conceptUrlParams);

        return [
            'has_concept'     => true,
            'concept_id'      => (int) $conceptLesson['id'],
            'concept_title'   => $conceptLesson['title'],
            'status'          => $conceptStatus,
            'watched_percent' => round($watchedPercent, 1),
            'url'             => $conceptUrl,
            'is_ready'        => ($conceptStatus === 'completed'),
        ];
    }

    /**
     * Get student's latest attempt on a checkpoint.
     */
    protected function getLatestAttemptForStudent(int $studentId, int $checkpointId): ?array {
        $p = $this->wpdb->prefix;
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id, attempt_uuid, checkpoint_id, student_id, attempt_number, status, 
                    score_obtained, score_percentage, total_questions, correct_count, incorrect_count,
                    created_at, submitted_at, updated_at
             FROM {$p}cnm_checkpoint_attempts
             WHERE student_id = %d AND checkpoint_id = %d
             ORDER BY attempt_number DESC, id DESC LIMIT 1",
            $studentId,
            $checkpointId
        ), ARRAY_A);
        return is_array($row) ? $row : null;
    }

    /**
     * Aggregate student's overall practice statistics.
     */
    public function getStudentPracticeStats(int $studentId): array {
        $p = $this->wpdb->prefix;

        // Total published REINFORCE sets
        $totalSets = (int) $this->wpdb->get_var(
            "SELECT COUNT(DISTINCT l.id)
             FROM {$p}cnm_course_lessons l
             INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
             WHERE LOWER(c.product_code) = 'reinforce'
               AND c.status = 'published' AND COALESCE(c.is_test_fixture, 0) = 0
               AND l.status = 'published'"
        );

        // Sets attempted across all attempts
        $setsAttempted = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(DISTINCT a.checkpoint_id)
             FROM {$p}cnm_checkpoint_attempts a
             INNER JOIN {$p}cnm_checkpoints chk ON chk.id = a.checkpoint_id
             INNER JOIN {$p}cnm_course_lessons l ON l.id = chk.lesson_id
             INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
             WHERE a.student_id = %d
               AND LOWER(c.product_code) = 'reinforce'
               AND c.status = 'published' AND COALESCE(c.is_test_fixture, 0) = 0",
            $studentId
        ));

        // Sets completed across all attempts
        $setsCompleted = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(DISTINCT a.checkpoint_id)
             FROM {$p}cnm_checkpoint_attempts a
             INNER JOIN {$p}cnm_checkpoints chk ON chk.id = a.checkpoint_id
             INNER JOIN {$p}cnm_course_lessons l ON l.id = chk.lesson_id
             INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
             WHERE a.student_id = %d
               AND a.status = 'completed'
               AND LOWER(c.product_code) = 'reinforce'
               AND c.status = 'published' AND COALESCE(c.is_test_fixture, 0) = 0",
            $studentId
        ));

        // First attempt accuracy across completed attempt_number = 1 rows
        $accRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT SUM(a.correct_count) AS total_correct,
                    SUM(a.total_questions) AS total_questions
             FROM {$p}cnm_checkpoint_attempts a
             INNER JOIN {$p}cnm_checkpoints chk ON chk.id = a.checkpoint_id
             INNER JOIN {$p}cnm_course_lessons l ON l.id = chk.lesson_id
             INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
             WHERE a.student_id = %d
               AND a.attempt_number = 1
               AND a.status = 'completed'
               AND LOWER(c.product_code) = 'reinforce'
               AND c.status = 'published' AND COALESCE(c.is_test_fixture, 0) = 0",
            $studentId
        ), ARRAY_A);

        $correct = (int) ($accRow['total_correct'] ?? 0);
        $totalQ  = (int) ($accRow['total_questions'] ?? 0);
        $accuracy = $totalQ > 0 ? round(($correct / $totalQ) * 100, 1) : 0.0;

        // Questions attempted and correct from practice events
        $firstAnswerCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(DISTINCT question_id) 
             FROM {$p}cnm_practice_events
             WHERE student_id = %d AND event_type = %s",
            $studentId,
            PracticeLoopRepository::EVENT_FIRST_ANSWER
        ));

        // Pending mistake reassessments
        $reassessmentsPending = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) 
             FROM {$p}cnm_practice_reassessments
             WHERE student_id = %d AND status = 'pending'",
            $studentId
        ));

        return [
            'total_sets_available'   => $totalSets,
            'sets_attempted'         => $setsAttempted,
            'sets_completed'         => $setsCompleted,
            'questions_attempted'    => max($firstAnswerCount, $totalQ),
            'questions_correct'      => $correct,
            'accuracy_percentage'    => $accuracy,
            'reassessments_pending'  => $reassessmentsPending,
        ];
    }

    /**
     * Get continue practice sets (in-progress or recently active).
     */
    public function getContinuePracticeSets(int $studentId, int $limit = 5, ?string $returnTo = null, bool $isParentView = false): array {
        $p = $this->wpdb->prefix;

        $sql = "SELECT a.checkpoint_id, a.attempt_number, a.status AS attempt_status,
                       a.score_obtained, a.correct_count, a.total_questions, a.created_at, a.updated_at,
                       l.id AS lesson_id, l.title AS lesson_title, l.duration_seconds, l.section_id,
                       sec.title AS section_title,
                       c.id AS course_id, c.title AS course_title
                FROM {$p}cnm_checkpoint_attempts a
                INNER JOIN {$p}cnm_checkpoints chk ON chk.id = a.checkpoint_id
                INNER JOIN {$p}cnm_course_lessons l ON l.id = chk.lesson_id
                LEFT JOIN {$p}cnm_course_sections sec ON sec.id = l.section_id
                INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
                WHERE a.student_id = %d
                  AND LOWER(c.product_code) = 'reinforce'
                  AND c.status = 'published' AND COALESCE(c.is_test_fixture, 0) = 0
                  AND l.status = 'published'
                  AND a.status = 'in_progress'
                ORDER BY a.updated_at DESC, a.id DESC
                LIMIT %d";

        $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, $studentId, $limit), ARRAY_A);
        if (!is_array($rows)) {
            return [];
        }

        $results = [];
        foreach ($rows as $r) {
            $lessonMeta = $this->courseRepo->getLessonMeta((int) $r['lesson_id']);
            $subTopicId = !empty($lessonMeta['sub_topic_id']) ? (int) $lessonMeta['sub_topic_id'] : null;
            $topicId    = !empty($lessonMeta['topic_id']) ? (int) $lessonMeta['topic_id'] : null;
            $subjectId  = !empty($lessonMeta['subject_id']) ? (int) $lessonMeta['subject_id'] : null;

            $tax = $this->courseRepo->resolveAcademicTaxonomy($subTopicId, $topicId, $subjectId);
            $subjectName = !empty($tax['subject_name']) ? (string) $tax['subject_name'] : 'Mapping pending';
            $chapterName = !empty($tax['topic_name']) ? (string) $tax['topic_name'] : (!empty($r['section_title']) ? (string) $r['section_title'] : 'Mapping pending');

            $results[] = [
                'lesson_id'       => (int) $r['lesson_id'],
                'checkpoint_id'   => (int) $r['checkpoint_id'],
                'title'           => $r['lesson_title'],
                'course_title'    => $r['course_title'],
                'subject_name'    => $subjectName,
                'chapter_name'    => $chapterName,
                'attempt_number'  => (int) $r['attempt_number'],
                'total_questions' => (int) $r['total_questions'],
                'score'           => (float) ($r['score_obtained'] ?? $r['correct_count'] ?? 0.0),
                'last_activity'   => $r['updated_at'] ?? $r['created_at'],
                'url'             => $this->buildUrl('/dashboard/reinforce/workspace/' . (int) $r['lesson_id'], $returnTo, $isParentView, $studentId),
            ];
        }

        return $results;
    }

    /**
     * Determine source-backed suggested next practice action for student.
     */
    public function getSuggestedNextAction(int $studentId, ?string $returnTo = null, bool $isParentView = false): ?array {
        $p = $this->wpdb->prefix;

        // 1. In-progress set (continue where left off)
        $inProgress = $this->getContinuePracticeSets($studentId, 1, $returnTo, $isParentView);
        if (!empty($inProgress)) {
            $item = $inProgress[0];
            return [
                'type'             => 'continue_in_progress',
                'reason'           => 'Continue where you left off',
                'reason_badge'     => 'In Progress',
                'lesson_id'        => $item['lesson_id'],
                'checkpoint_id'    => $item['checkpoint_id'],
                'title'            => $item['title'],
                'chapter_name'     => $item['chapter_name'],
                'subject_name'     => $item['subject_name'],
                'total_questions'  => $item['total_questions'],
                'cta_label'        => 'Resume Practice Set',
                'url'              => $this->buildUrl('/dashboard/reinforce/workspace/' . $item['lesson_id'], $returnTo, $isParentView, $studentId),
            ];
        }

        // 2. Practice set linked to recently completed RECONNECT concept
        $recentConceptSql = "SELECT lp.lesson_id, l.title AS concept_title
                             FROM {$p}cnm_lecture_progress lp
                             INNER JOIN {$p}cnm_course_lessons l ON l.id = lp.lesson_id
                             INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
                             WHERE lp.student_id = %d
                               AND LOWER(c.product_code) = 'reconnect'
                               AND c.status = 'published' AND COALESCE(c.is_test_fixture, 0) = 0
                               AND (lp.is_completed = 1 OR lp.watched_seconds >= 600)
                             ORDER BY lp.last_played_at DESC LIMIT 5";
        $concepts = $this->wpdb->get_results($this->wpdb->prepare($recentConceptSql, $studentId), ARRAY_A);

        if (is_array($concepts)) {
            foreach ($concepts as $conc) {
                $concId = (int) $conc['lesson_id'];
                $concMeta = $this->courseRepo->getLessonMeta($concId);
                $concSubId = !empty($concMeta['sub_topic_id']) ? (int) $concMeta['sub_topic_id'] : 0;

                // Find published REINFORCE lessons linked to this concept
                $candSql = "SELECT l.id AS lesson_id, l.title AS lesson_title, l.section_id,
                                   sec.title AS section_title,
                                   chk.id AS checkpoint_id,
                                   (SELECT COUNT(*) FROM {$p}cnm_checkpoint_questions cq 
                                    WHERE cq.checkpoint_id = chk.id) AS question_count
                            FROM {$p}cnm_course_lessons l
                            INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
                            LEFT JOIN {$p}cnm_course_sections sec ON sec.id = l.section_id
                            INNER JOIN {$p}cnm_checkpoints chk ON chk.lesson_id = l.id AND chk.status = 'published'
                            WHERE LOWER(c.product_code) = 'reinforce'
                              AND c.status = 'published' AND COALESCE(c.is_test_fixture, 0) = 0
                              AND l.status = 'published'
                              AND chk.id NOT IN (
                                  SELECT checkpoint_id FROM {$p}cnm_checkpoint_attempts 
                                  WHERE student_id = %d AND status = 'completed'
                              )
                            ORDER BY c.sort_order ASC, l.sort_order ASC, l.id ASC";

                $candidates = $this->wpdb->get_results($this->wpdb->prepare($candSql, $studentId), ARRAY_A);
                if (is_array($candidates)) {
                    foreach ($candidates as $candidate) {
                        $cLessonId = (int) $candidate['lesson_id'];
                        $cMeta = $this->courseRepo->getLessonMeta($cLessonId);
                        $cLinkedId = !empty($cMeta['linked_concept_lesson_id']) ? (int) $cMeta['linked_concept_lesson_id'] : 0;
                        $cSubId = !empty($cMeta['sub_topic_id']) ? (int) $cMeta['sub_topic_id'] : 0;

                        if ($cLinkedId === $concId || ($concSubId > 0 && $cSubId === $concSubId)) {
                            $tax = $this->courseRepo->resolveAcademicTaxonomy(
                                $cSubId ?: null,
                                !empty($cMeta['topic_id']) ? (int) $cMeta['topic_id'] : null,
                                !empty($cMeta['subject_id']) ? (int) $cMeta['subject_id'] : null
                            );
                            $subjectName = !empty($tax['subject_name']) ? (string) $tax['subject_name'] : 'Mapping pending';
                            $chapterName = !empty($tax['topic_name']) ? (string) $tax['topic_name'] : (!empty($candidate['section_title']) ? (string) $candidate['section_title'] : 'Mapping pending');

                            return [
                                'type'            => 'linked_concept_followup',
                                'reason'          => 'Practice concepts from: ' . $conc['concept_title'],
                                'reason_badge'    => 'Concept Ready',
                                'lesson_id'       => $cLessonId,
                                'checkpoint_id'   => (int) $candidate['checkpoint_id'],
                                'title'           => $candidate['lesson_title'],
                                'chapter_name'    => $chapterName,
                                'subject_name'    => $subjectName,
                                'total_questions' => (int) $candidate['question_count'],
                                'cta_label'       => 'Start Practice Set',
                                'url'             => $this->buildUrl('/dashboard/reinforce/workspace/' . $cLessonId, $returnTo, $isParentView, $studentId),
                            ];
                        }
                    }
                }
            }
        }

        // 3. Next unattempted published practice set in curriculum order
        $nextUnattempted = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT l.id AS lesson_id, l.title AS lesson_title, l.section_id,
                    sec.title AS section_title,
                    chk.id AS checkpoint_id,
                    (SELECT COUNT(*) FROM {$p}cnm_checkpoint_questions cq 
                     WHERE cq.checkpoint_id = chk.id) AS question_count
             FROM {$p}cnm_course_lessons l
             INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
             LEFT JOIN {$p}cnm_course_sections sec ON sec.id = l.section_id
             LEFT JOIN {$p}cnm_checkpoints chk ON chk.lesson_id = l.id AND chk.status = 'published'
             WHERE LOWER(c.product_code) = 'reinforce'
               AND c.status = 'published' AND COALESCE(c.is_test_fixture, 0) = 0
               AND l.status = 'published'
               AND (chk.id IS NULL OR chk.id NOT IN (
                   SELECT checkpoint_id FROM {$p}cnm_checkpoint_attempts 
                   WHERE student_id = %d AND status = 'completed'
               ))
             ORDER BY c.sort_order ASC, l.sort_order ASC, l.id ASC LIMIT 1",
            $studentId
        ), ARRAY_A);

        if ($nextUnattempted) {
            $lId = (int) $nextUnattempted['lesson_id'];
            $meta = $this->courseRepo->getLessonMeta($lId);
            $tax = $this->courseRepo->resolveAcademicTaxonomy(
                !empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : null,
                !empty($meta['topic_id']) ? (int) $meta['topic_id'] : null,
                !empty($meta['subject_id']) ? (int) $meta['subject_id'] : null
            );
            $subjectName = !empty($tax['subject_name']) ? (string) $tax['subject_name'] : 'Mapping pending';
            $chapterName = !empty($tax['topic_name']) ? (string) $tax['topic_name'] : (!empty($nextUnattempted['section_title']) ? (string) $nextUnattempted['section_title'] : 'Mapping pending');

            return [
                'type'            => 'next_in_syllabus',
                'reason'          => 'Next recommended set in your curriculum',
                'reason_badge'    => 'Recommended',
                'lesson_id'       => $lId,
                'checkpoint_id'   => !empty($nextUnattempted['checkpoint_id']) ? (int) $nextUnattempted['checkpoint_id'] : 0,
                'title'           => $nextUnattempted['lesson_title'],
                'chapter_name'    => $chapterName,
                'subject_name'    => $subjectName,
                'total_questions' => (int) ($nextUnattempted['question_count'] ?? 0),
                'cta_label'       => 'Start Practice Set',
                'url'             => $this->buildUrl('/dashboard/reinforce/workspace/' . $lId, $returnTo, $isParentView, $studentId),
            ];
        }

        return null;
    }

    /**
     * Get Topic Map structure organized by Subject -> Chapter -> Sets.
     */
    public function getTopicMapData(int $studentId, array $filters = [], ?string $returnTo = null, bool $isParentView = false): array {
        $sets = $this->getPublishedPracticeSets($studentId, $filters, $returnTo, $isParentView);

        $tree = [];
        $subjectCounters = [];

        foreach ($sets as $set) {
            $sKey = $set['subject_key'] ?: 'general';
            $sName = $set['subject_name'] ?: 'Mapping pending';
            $cName = $set['chapter_name'] ?: 'Mapping pending';

            if (!isset($tree[$sKey])) {
                $tree[$sKey] = [
                    'key'           => $sKey,
                    'name'          => $sName,
                    'total_sets'    => 0,
                    'completed_sets'=> 0,
                    'chapters'      => [],
                ];
                $subjectCounters[$sKey] = ['total' => 0, 'completed' => 0];
            }

            if (!isset($tree[$sKey]['chapters'][$cName])) {
                $tree[$sKey]['chapters'][$cName] = [
                    'name'          => $cName,
                    'chapter_id'    => $set['chapter_id'],
                    'sets'          => [],
                    'total_sets'    => 0,
                    'completed_sets'=> 0,
                ];
            }

            $isCompleted = ($set['attempt']['status'] === 'completed');
            $tree[$sKey]['total_sets']++;
            $tree[$sKey]['chapters'][$cName]['total_sets']++;
            if ($isCompleted) {
                $tree[$sKey]['completed_sets']++;
                $tree[$sKey]['chapters'][$cName]['completed_sets']++;
            }

            $tree[$sKey]['chapters'][$cName]['sets'][] = $set;
        }

        // Convert associative arrays to indexed lists
        $result = [];
        foreach ($tree as $sKey => $sData) {
            $chapList = array_values($sData['chapters']);
            $sData['chapters'] = $chapList;
            $result[] = $sData;
        }

        return [
            'subjects'   => $result,
            'total_sets' => count($sets),
        ];
    }

    /**
     * Get distinct filter options for the Topic Map.
     */
    public function getFilterOptions(): array {
        $exams = [
            ['key' => 'all', 'name' => 'All Exams'],
            ['key' => 'jee', 'name' => 'JEE'],
            ['key' => 'neet', 'name' => 'NEET'],
        ];

        $subjects = [
            ['key' => 'all', 'name' => 'All Subjects'],
            ['key' => 'physics', 'name' => 'Physics'],
            ['key' => 'chemistry', 'name' => 'Chemistry'],
            ['key' => 'mathematics', 'name' => 'Mathematics'],
            ['key' => 'biology', 'name' => 'Biology'],
        ];

        $skills = [
            ['key' => 'all', 'name' => 'All Skills'],
            ['key' => 'fundamental', 'name' => 'Fundamental'],
            ['key' => 'core', 'name' => 'Core Practice'],
            ['key' => 'advanced', 'name' => 'Advanced Problem Solving'],
            ['key' => 'pyq', 'name' => 'PYQ Drill'],
        ];

        $statuses = [
            ['key' => 'all', 'name' => 'All Statuses'],
            ['key' => 'not_started', 'name' => 'Not Started'],
            ['key' => 'in_progress', 'name' => 'In Progress'],
            ['key' => 'completed', 'name' => 'Completed'],
        ];

        // Collect distinct chapters from published sets
        $allSets = $this->getPublishedPracticeSets(null, []);
        $chapters = [['key' => 'all', 'name' => 'All Chapters']];
        $seenChapters = [];
        foreach ($allSets as $set) {
            $cName = $set['chapter_name'];
            if (!empty($cName) && $cName !== 'Mapping pending' && !isset($seenChapters[$cName])) {
                $seenChapters[$cName] = true;
                $chapters[] = [
                    'key'  => $set['chapter_id'] ? (string) $set['chapter_id'] : $cName,
                    'name' => $cName,
                ];
            }
        }

        return [
            'exams'    => $exams,
            'subjects' => $subjects,
            'chapters' => $chapters,
            'skills'   => $skills,
            'statuses' => $statuses,
        ];
    }

    /**
     * Infer skill tag from explicit lesson metadata with fallback to 'core'.
     */
    protected function inferSkillTag(?array $lessonMeta = null): string {
        if (!empty($lessonMeta['skill_tag'])) {
            return strtolower(trim((string) $lessonMeta['skill_tag']));
        }
        if (!empty($lessonMeta['practice_type'])) {
            return strtolower(trim((string) $lessonMeta['practice_type']));
        }
        return 'core';
    }
}
