<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Reinforce;

use CNM\Dashboard\Database\Reinforce\ReinforcePracticeRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use InvalidArgumentException;
use RuntimeException;
use WP_User;
use wpdb;

/**
 * REINFORCE Workspace Service
 *
 * Coordinates data assembly and student interactions for:
 * 1. Problem-solving lesson workspace (pedagogical setup, givens, diagram, walkthrough steps, traps, alternative method, checks).
 * 2. Graded DPP / exercise set overview (marking rules, time guidance, resume policy).
 * 3. Independent attempt workspace with strict separation between independent and assisted/solution-viewed engagement.
 * 4. Progressive hint & solution disclosure with immutable audit logging.
 * 5. Attempt submission with mistake capture and scheduling in practice reassessments.
 */
class ReinforceWorkspaceService {
    protected ReinforcePracticeRepository $practiceRepo;
    protected CourseRepository $courseRepo;
    protected CheckpointRepository $checkpointRepo;
    protected PracticeLoopRepository $practiceLoopRepo;
    protected EntitlementRepository $entitlementRepo;
    protected wpdb $wpdb;

    public function __construct(
        ?ReinforcePracticeRepository $practiceRepo = null,
        ?CourseRepository $courseRepo = null,
        ?CheckpointRepository $checkpointRepo = null,
        ?PracticeLoopRepository $practiceLoopRepo = null,
        ?EntitlementRepository $entitlementRepo = null,
        ?wpdb $wpdb = null
    ) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->practiceRepo = $practiceRepo ?? (function_exists('cnm_app') ? cnm_app(ReinforcePracticeRepository::class) : new ReinforcePracticeRepository($this->wpdb));
        $this->courseRepo = $courseRepo ?? (function_exists('cnm_app') ? cnm_app(CourseRepository::class) : new CourseRepository(new EntitlementRepository($this->wpdb), $this->wpdb));
        $this->checkpointRepo = $checkpointRepo ?? (function_exists('cnm_app') ? cnm_app(CheckpointRepository::class) : new CheckpointRepository($this->courseRepo, null, null, null, $this->wpdb));
        $this->practiceLoopRepo = $practiceLoopRepo ?? (function_exists('cnm_app') ? cnm_app(PracticeLoopRepository::class) : new PracticeLoopRepository($this->wpdb));
        $this->entitlementRepo = $entitlementRepo ?? (function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository($this->wpdb));
    }

    /**
     * Check if a student has active entitlement to REINFORCE.
     */
    public function hasEntitlement(int $studentId): bool {
        if ($studentId <= 0) {
            return false;
        }

        // Administrators bypass entitlement restrictions
        if (function_exists('user_can') && user_can($studentId, 'manage_options')) {
            return true;
        }

        return $this->entitlementRepo->hasAccess($studentId, 'reinforce')
            || $this->entitlementRepo->hasAccess($studentId, 'full_cnm');
    }

    /**
     * Check if a student has access to a specific REINFORCE lesson workspace.
     * Enforces active trial access for starter practice set.
     *
     * @param int $studentId
     * @param int $lessonId
     * @param bool $isWrite
     * @return bool
     */
    public function hasWorkspaceAccess(int $studentId, int $lessonId, bool $isWrite = false): bool {
        if ($this->hasEntitlement($studentId)) {
            return true;
        }

        if (class_exists(\CNM\Dashboard\Services\Commerce\StudentTrialService::class)
            && \CNM\Dashboard\Services\Commerce\StudentTrialService::isStarterReinforceSet($lessonId)
            && function_exists('cnm_evaluate_subtool_access')
        ) {
            $access = cnm_evaluate_subtool_access($studentId, 'reinforce', 'reinforce_starter', $isWrite);
            return !empty($access['allowed']);
        }

        return false;
    }

    /**
     * Retrieve published lesson row and verify it belongs to a REINFORCE course.
     *
     * @param int $lessonId
     * @return array
     * @throws RuntimeException
     */
    public function getPublishedLesson(int $lessonId): array {
        if ($lessonId <= 0) {
            throw new RuntimeException('Invalid lesson ID.', 400);
        }

        $p = $this->wpdb->prefix;
        $sql = "SELECT l.*, c.product_code, c.title AS course_title, c.slug AS course_slug,
                       sec.title AS section_title
                FROM {$p}cnm_course_lessons l
                INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
                LEFT JOIN {$p}cnm_course_sections sec ON sec.id = l.section_id
                WHERE l.id = %d LIMIT 1";
        $row = $this->wpdb->get_row($this->wpdb->prepare($sql, $lessonId), ARRAY_A);

        if (!$row) {
            throw new RuntimeException('Lesson not found.', 404);
        }

        if (strtolower((string) $row['product_code']) !== 'reinforce') {
            throw new RuntimeException('Problem workspace is only available for REINFORCE lessons.', 403);
        }

        if ($row['status'] !== 'published') {
            throw new RuntimeException('Lesson is not published.', 404);
        }

        return $row;
    }

    /**
     * Build the complete data payload for the Problem-Solving & DPP Workspace.
     *
     * @param int $lessonId
     * @param int $studentId
     * @param string|null $returnTo
     * @param bool $isParentView
     * @return array
     */
    public function getWorkspaceData(
        int $lessonId,
        int $studentId,
        ?string $returnTo = null,
        bool $isParentView = false
    ): array {
        $lesson = $this->getPublishedLesson($lessonId);

        $user = get_userdata($studentId);
        $displayName = $user instanceof WP_User ? $user->display_name : 'Student';
        $targetExam = strtoupper(trim((string) get_user_meta($studentId, 'cnm_target_exam', true))) ?: 'JEE';

        // Check student entitlement
        if (!$this->hasWorkspaceAccess($studentId, $lessonId, false)) {
            return [
                'has_access'       => false,
                'lesson_id'        => $lessonId,
                'student_id'       => $studentId,
                'is_parent_view'   => $isParentView,
                'return_to'        => $returnTo,
                'message'          => 'Active REINFORCE entitlement required.',
            ];
        }

        // Resolve academic taxonomy
        $lessonMeta = $this->courseRepo->getLessonMeta($lessonId);
        $subTopicId = !empty($lessonMeta['sub_topic_id']) ? (int) $lessonMeta['sub_topic_id'] : null;
        $topicId    = !empty($lessonMeta['topic_id']) ? (int) $lessonMeta['topic_id'] : null;
        $subjectId  = !empty($lessonMeta['subject_id']) ? (int) $lessonMeta['subject_id'] : null;

        $taxonomy = $this->courseRepo->resolveAcademicTaxonomy($subTopicId, $topicId, $subjectId);
        $subjectName = !empty($taxonomy['subject_name']) ? (string) $taxonomy['subject_name'] : 'Physics';
        $subjectKey  = !empty($taxonomy['subject_key']) ? (string) $taxonomy['subject_key'] : sanitize_key($subjectName);
        $chapterName = !empty($taxonomy['topic_name']) ? (string) $taxonomy['topic_name'] : (!empty($lesson['section_title']) ? (string) $lesson['section_title'] : 'Core Problem Practice');

        // Resolve Return Context
        [$returnKey, $returnLabel, $returnUrl] = $this->resolveReturnContext($returnTo);

        // Problem-solving pedagogy data (meta override or tailored default)
        $pedagogy = $this->resolvePedagogy($lesson, $lessonMeta, $subjectKey, $chapterName);

        // Checkpoint & attempt retrieval
        $checkpoint = $this->checkpointRepo->getCheckpointByLesson($lessonId, true);
        $checkpointId = $checkpoint ? (int) $checkpoint['id'] : 0;

        $questions = [];
        $attempt = null;
        if ($checkpointId > 0) {
            $checkpointVersion = max(1, (int) ($checkpoint['version'] ?? 1));

            if ($isParentView) {
                $attempt = $this->checkpointRepo->getLatestAttempt($studentId, $checkpointId);
            } else {
                $attempt = $this->checkpointRepo->getOrCreateAttempt($studentId, $checkpointId);
            }

            // Always use frozen snapshot questions when available to maintain academic consistency
            $snapshot = $this->extractSnapshotData($attempt);
            if (!empty($snapshot['questions']) && is_array($snapshot['questions'])) {
                $questions = $snapshot['questions'];
            }

            if (empty($questions)) {
                $questions = $this->checkpointRepo->getQuestions($checkpointId, $checkpointVersion);
            }
        }

        $totalQuestions = count($questions);
        $isCompleted = ($attempt && ($attempt['status'] ?? '') === 'completed');
        $attemptNumber = $attempt ? (int) ($attempt['attempt_number'] ?? 1) : 1;
        $savedAnswers = $this->extractSavedAnswers($attempt);

        // Query practice engagement events for this attempt
        $eventsByQuestion = [];
        if ($studentId > 0 && $checkpointId > 0 && $attemptNumber > 0) {
            try {
                $eventsByQuestion = $this->practiceLoopRepo->getEventsByQuestion($studentId, $checkpointId, $attemptNumber);
            } catch (\Throwable $e) {
                $eventsByQuestion = [];
            }
        }

        // Sanitize question list: NEVER leak is_correct before completion
        $sanitizedQuestions = [];
        foreach ($questions as $q) {
            $qid = (int) $q['id'];
            $qEvents = $eventsByQuestion[$qid] ?? [];
            $eventTypes = array_column($qEvents, 'event_type');

            $hintRevealed = in_array(PracticeLoopRepository::EVENT_HINT, $eventTypes, true);
            $solutionRevealed = in_array(PracticeLoopRepository::EVENT_SOLUTION, $eventTypes, true);

            $rawHint = !empty($q['hint']) ? (string) $q['hint'] : (!empty($q['hint_text']) ? (string) $q['hint_text'] : null);
            $rawSolution = !empty($q['explanation']) ? (string) $q['explanation'] : (!empty($q['solution_text']) ? (string) $q['solution_text'] : null);

            $hasHint = ($rawHint !== null && trim($rawHint) !== '');
            $hasSolution = ($rawSolution !== null && trim($rawSolution) !== '');

            $userChoice = $savedAnswers[(string) $qid] ?? ($savedAnswers[$qid] ?? null);
            $isAnswered = ($userChoice !== null && $userChoice !== '');

            $derived = PracticeLoopRepository::deriveMode($qEvents, $isAnswered);
            $engagementMode = $derived['mode'] ?? 'unanswered';

            $sanitizedChoices = [];
            foreach (($q['choices'] ?? []) as $ch) {
                $sanitizedChoices[] = [
                    'id'   => (string) ($ch['id'] ?? ''),
                    'text' => (string) ($ch['text'] ?? ''),
                ];
            }

            $sanitizedItem = [
                'id'                   => $qid,
                'question_id'          => $qid,
                'question_text'        => (string) ($q['question_text'] ?? ''),
                'choices'              => $sanitizedChoices,
                'has_hint'             => $hasHint,
                'has_solution'         => $hasSolution,
                'is_answered'          => $isAnswered,
                'selected_choice'      => $userChoice,
                'is_hint_revealed'     => ($isCompleted || $hintRevealed),
                'is_solution_revealed' => ($isCompleted || $solutionRevealed),
                'hint_text'            => ($isCompleted || $hintRevealed) ? $rawHint : null,
                'solution_text'        => ($isCompleted || $solutionRevealed) ? $rawSolution : null,
                'engagement_mode'      => $engagementMode,
            ];

            // Post-completion authoritative marking data
            if ($isCompleted) {
                $correctChoice = (string) ($q['correct_choice_id'] ?? '');
                $sanitizedItem['correct_choice_id'] = $correctChoice;
                $sanitizedItem['is_correct'] = ($userChoice === $correctChoice);
                $sanitizedItem['explanation'] = $rawSolution;
            }

            if ($isParentView) {
                $sanitizedItem['selected_choice'] = null;
                $sanitizedItem['hint_text'] = null;
                $sanitizedItem['solution_text'] = null;
                $sanitizedItem['is_hint_revealed'] = false;
                $sanitizedItem['is_solution_revealed'] = false;
                unset($sanitizedItem['correct_choice_id'], $sanitizedItem['is_correct'], $sanitizedItem['explanation']);
            }

            $sanitizedQuestions[] = $sanitizedItem;
        }

        $durationMin = (int) ($lesson['duration_seconds'] ?? 0) > 0
            ? (int) ceil(((int) $lesson['duration_seconds']) / 60)
            : max(10, $totalQuestions * 2);

        $passingPct = $checkpoint ? (float) ($checkpoint['passing_percentage'] ?? 60.0) : 60.0;

        $serializedAttempt = [
            'id'               => $attempt ? (int) $attempt['id'] : 0,
            'status'           => $attempt ? ($attempt['status'] ?? 'not_started') : 'not_started',
            'attempt_number'   => $attemptNumber,
            'score_obtained'   => $attempt ? (float) ($attempt['score_obtained'] ?? $attempt['correct_count'] ?? 0.0) : 0.0,
            'total_questions'  => $totalQuestions,
            'score_percentage' => $attempt ? (float) ($attempt['score_percentage'] ?? 0.0) : 0.0,
            'is_passed'        => $attempt ? (bool) ($attempt['is_passed'] ?? false) : false,
            'saved_answers'    => $isParentView ? [] : $savedAnswers,
        ];

        return [
            'has_access'           => true,
            'lesson'               => [
                'id'               => $lessonId,
                'title'            => (string) $lesson['title'],
                'slug'             => (string) $lesson['slug'],
                'course_id'        => (int) $lesson['course_id'],
                'course_title'     => (string) $lesson['course_title'],
                'course_slug'      => (string) $lesson['course_slug'],
                'duration_seconds' => (int) ($lesson['duration_seconds'] ?? 0),
                'duration_minutes' => $durationMin,
            ],
            'student'              => [
                'id'               => $studentId,
                'name'             => $displayName,
                'target_exam'      => $targetExam,
            ],
            // Pedagogical walkthrough elements
            'strategy'             => $pedagogy['strategy'],
            'given_to_find'        => $pedagogy['given_to_find'],
            'walkthrough_steps'    => $pedagogy['walkthrough_steps'],
            'traps'                => $pedagogy['traps'],
            'alternative_method'   => $pedagogy['alternative_method'],
            'final_checks'         => $pedagogy['final_checks'],
            // Exercise & DPP Set overview
            'exercise_overview'    => [
                'checkpoint_id'         => $checkpointId,
                'title'                 => $checkpoint ? ($checkpoint['title'] ?: $lesson['title']) : $lesson['title'],
                'description'           => $checkpoint ? ($checkpoint['description'] ?: '') : '',
                'question_count'        => $totalQuestions,
                'marking_rules'         => ['correct' => 4, 'incorrect' => -1, 'unattempted' => 0],
                'time_guidance_minutes' => $durationMin,
                'resume_policy'         => 'Saved progress is preserved. You can pause and resume anytime before final submission.',
                'passing_percentage'    => $passingPct,
            ],
            // Convenience root keys for template compatibility
            'checkpoint_id'        => $checkpointId,
            'question_count'       => $totalQuestions,
            'marking_rules'        => ['correct' => 4, 'incorrect' => -1, 'unattempted' => 0],
            'time_guidance_minutes'=> $durationMin,
            'resume_policy'        => 'Saved progress is preserved. You can pause and resume anytime before final submission.',
            // Independent Attempt Workspace
            'attempt'              => $serializedAttempt,
            'questions'            => $sanitizedQuestions,
            // Taxonomy & Return Context
            'taxonomy'             => [
                'subject_id'   => $subjectId,
                'subject_name' => $subjectName,
                'subject_key'  => $subjectKey,
                'chapter_id'   => $topicId,
                'chapter_name' => $chapterName,
            ],
            'subject_name'         => $subjectName,
            'chapter_name'         => $chapterName,
            'return_to'            => $returnKey,
            'return_to_label'      => $returnLabel,
            'return_to_url'        => $returnUrl,
            'is_parent_view'       => $isParentView,
            'rough_pad'            => $isParentView ? null : $this->getRoughPadState($lessonId, $studentId),
        ];
    }

    /**
     * Reveal a hint for a specific question within an active attempt.
     * Records hint_viewed in PracticeLoopRepository under cnm_chk_lock_{studentId}_{checkpointId}.
     *
     * @param int $lessonId
     * @param int $studentId
     * @param int $questionId
     * @param string $actionId
     * @return array
     * @throws RuntimeException
     */
    public function revealHint(int $lessonId, int $studentId, int $questionId, string $actionId): array {
        if (!$this->hasWorkspaceAccess($studentId, $lessonId, true)) {
            throw new RuntimeException('Active REINFORCE entitlement required.', 403);
        }

        $checkpoint = $this->checkpointRepo->getCheckpointByLesson($lessonId, true);
        if (!$checkpoint) {
            throw new RuntimeException('No published practice checkpoint found for this lesson.', 404);
        }
        $checkpointId = (int) $checkpoint['id'];

        $attempt = $this->checkpointRepo->getLatestAttempt($studentId, $checkpointId);
        if (!$attempt) {
            throw new RuntimeException('No practice attempt exists. Start an attempt before requesting a hint.', 409);
        }
        if (($attempt['status'] ?? '') !== 'in_progress') {
            throw new RuntimeException('Attempt is already completed. Start a retake to practise again.', 409);
        }

        $attemptNumber = (int) $attempt['attempt_number'];

        // Find question in attempt snapshot or checkpoint questions
        $snapshot = $this->extractSnapshotData($attempt);
        $targetQ = null;
        foreach (($snapshot['questions'] ?? []) as $q) {
            if ((int) ($q['id'] ?? 0) === $questionId) {
                $targetQ = $q;
                break;
            }
        }

        if (!$targetQ) {
            $p = $this->wpdb->prefix;
            $targetQ = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$p}cnm_checkpoint_questions WHERE id = %d AND checkpoint_id = %d LIMIT 1",
                $questionId,
                $checkpointId
            ), ARRAY_A);
            if (!$targetQ) {
                throw new RuntimeException('Question not found in current practice set.', 404);
            }
        }

        $hintText = !empty($targetQ['hint'])
            ? (string) $targetQ['hint']
            : (!empty($targetQ['hint_text']) ? (string) $targetQ['hint_text'] : 'Identify the primary physical constraint and relate the given variables using the fundamental governing equations.');

        // Record hint_viewed engagement event under canonical student+checkpoint lock
        $res = $this->practiceLoopRepo->recordEvent(
            $studentId,
            $lessonId,
            $checkpointId,
            $attemptNumber,
            $questionId,
            PracticeLoopRepository::EVENT_HINT,
            $actionId
        );

        return [
            'success'         => true,
            'question_id'     => $questionId,
            'hint_text'       => $hintText,
            'engagement_mode' => PracticeLoopRepository::MODE_ASSISTED,
            'disclaimer'      => 'Hint viewed: This question is now marked as assisted practice and cannot count as an independent first solve.',
            'replayed'        => !empty($res['replayed']),
        ];
    }

    /**
     * Reveal worked solution for a specific question.
     * Records solution_viewed in PracticeLoopRepository.
     *
     * @param int $lessonId
     * @param int $studentId
     * @param int $questionId
     * @param string $actionId
     * @param bool $allowAutoRetryOnCompleted
     * @return array
     * @throws RuntimeException
     */
    public function revealSolution(
        int $lessonId,
        int $studentId,
        int $questionId,
        string $actionId,
        bool $allowAutoRetryOnCompleted = false
    ): array {
        if (!$this->hasWorkspaceAccess($studentId, $lessonId, true)) {
            throw new RuntimeException('Active REINFORCE entitlement required.', 403);
        }

        $checkpoint = $this->checkpointRepo->getCheckpointByLesson($lessonId, true);
        if (!$checkpoint) {
            throw new RuntimeException('No published practice checkpoint found for this lesson.', 404);
        }
        $checkpointId = (int) $checkpoint['id'];

        $attempt = $this->checkpointRepo->getLatestAttempt($studentId, $checkpointId);
        if (!$attempt) {
            throw new RuntimeException('No practice attempt exists.', 409);
        }

        if (($attempt['status'] ?? '') !== 'in_progress') {
            if (!$allowAutoRetryOnCompleted) {
                throw new RuntimeException('Attempt is already completed.', 409);
            }
        }

        $attemptNumber = (int) $attempt['attempt_number'];

        // Find question in snapshot or checkpoint table
        $snapshot = $this->extractSnapshotData($attempt);
        $targetQ = null;
        foreach (($snapshot['questions'] ?? []) as $q) {
            if ((int) ($q['id'] ?? 0) === $questionId) {
                $targetQ = $q;
                break;
            }
        }

        if (!$targetQ) {
            $p = $this->wpdb->prefix;
            $targetQ = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$p}cnm_checkpoint_questions WHERE id = %d AND checkpoint_id = %d LIMIT 1",
                $questionId,
                $checkpointId
            ), ARRAY_A);
            if (!$targetQ) {
                throw new RuntimeException('Question not found in current practice set.', 404);
            }
        }

        $solutionText = !empty($targetQ['explanation'])
            ? (string) $targetQ['explanation']
            : (!empty($targetQ['solution_text']) ? (string) $targetQ['solution_text'] : 'Step-by-step worked solution is available in the curriculum review notes.');

        // Record solution_viewed event
        $res = $this->practiceLoopRepo->recordEvent(
            $studentId,
            $lessonId,
            $checkpointId,
            $attemptNumber,
            $questionId,
            PracticeLoopRepository::EVENT_SOLUTION,
            $actionId
        );

        return [
            'success'         => true,
            'question_id'     => $questionId,
            'solution_text'   => $solutionText,
            'engagement_mode' => PracticeLoopRepository::MODE_SOLUTION_VIEWED,
            'disclaimer'      => 'Solution viewed: Full worked solution revealed. This question cannot count as an independent solve.',
            'replayed'        => !empty($res['replayed']),
        ];
    }

    /**
     * Atomically record a student answer choice for a question.
     * Enforces single first_answer persistence and merges into current attempt working state.
     *
     * @param int $lessonId
     * @param int $studentId
     * @param int $questionId
     * @param string $choiceId
     * @param string $actionId
     * @return array
     * @throws RuntimeException
     */
    public function recordAnswer(
        int $lessonId,
        int $studentId,
        int $questionId,
        string $choiceId,
        string $actionId
    ): array {
        if (!$this->hasWorkspaceAccess($studentId, $lessonId, true)) {
            throw new RuntimeException('Active REINFORCE entitlement required.', 403);
        }

        $checkpoint = $this->checkpointRepo->getCheckpointByLesson($lessonId, true);
        if (!$checkpoint) {
            throw new RuntimeException('No published practice checkpoint found for this lesson.', 404);
        }
        $checkpointId = (int) $checkpoint['id'];

        $attempt = $this->checkpointRepo->getLatestAttempt($studentId, $checkpointId);
        if (!$attempt || ($attempt['status'] ?? '') !== 'in_progress') {
            throw new RuntimeException('No active practice attempt exists.', 409);
        }
        $attemptNumber = (int) $attempt['attempt_number'];

        // Record first_answer in PracticeLoopRepository (handles locking, snapshot check, event write & saved_answers merge)
        $loopRes = $this->practiceLoopRepo->recordFirstAnswer(
            $studentId,
            $lessonId,
            $checkpointId,
            $attemptNumber,
            $questionId,
            $choiceId,
            $actionId
        );

        // Derive current engagement mode for this question
        $grouped = $this->practiceLoopRepo->getEventsByQuestion($studentId, $checkpointId, $attemptNumber);
        $qEvents = $grouped[$questionId] ?? [];
        $derived = PracticeLoopRepository::deriveMode($qEvents, true);

        return [
            'success'         => true,
            'question_id'     => $questionId,
            'choice_id'       => (string) $loopRes['choice_id'],
            'replayed'        => (bool) ($loopRes['replayed'] ?? false),
            'engagement_mode' => $derived['mode'] ?? PracticeLoopRepository::MODE_INDEPENDENT,
        ];
    }

    /**
     * Submit an entire practice set attempt.
     * Evaluates answers against frozen snapshot, schedules incorrect questions in cnm_practice_reassessments,
     * and returns detailed breakdown of independent vs assisted vs solution-viewed questions.
     *
     * @param int $lessonId
     * @param int $studentId
     * @param string $actionId
     * @param array $submittedAnswers
     * @return array
     * @throws RuntimeException
     */
    public function submitPracticeSet(
        int $lessonId,
        int $studentId,
        string $actionId,
        array $submittedAnswers = [],
        array $timingByQ = []
    ): array {
        if (!$this->hasWorkspaceAccess($studentId, $lessonId, true)) {
            throw new RuntimeException('Active REINFORCE entitlement required.', 403);
        }

        $checkpoint = $this->checkpointRepo->getCheckpointByLesson($lessonId, true);
        if (!$checkpoint) {
            throw new RuntimeException('No published practice checkpoint found for this lesson.', 404);
        }
        $checkpointId = (int) $checkpoint['id'];

        $attempt = $this->checkpointRepo->getLatestAttempt($studentId, $checkpointId);
        if (!$attempt) {
            throw new RuntimeException('No practice attempt exists.', 404);
        }

        $attemptNumber = (int) $attempt['attempt_number'];

        // Merge saved answers with incoming answers preserving numeric question ID keys
        $savedAnswers = $this->extractSavedAnswers($attempt);
        $finalAnswers = [];
        foreach ($savedAnswers as $k => $v) {
            $finalAnswers[(int) $k] = $v;
        }
        foreach ($submittedAnswers as $k => $v) {
            $finalAnswers[(int) $k] = $v;
        }

        // Submit attempt via canonical CheckpointRepository
        $sanitizedTiming = [];
        foreach ($timingByQ as $k => $v) {
            $sanitizedTiming[(int) $k] = max(0, (int) $v);
        }
        $telemetry = [];
        if (!empty($sanitizedTiming)) {
            $telemetry['timing_by_q'] = $sanitizedTiming;
        }

        $submission = $this->checkpointRepo->submitAttempt(
            $studentId,
            $checkpointId,
            $finalAnswers,
            $actionId,
            $attemptNumber,
            $telemetry
        );

        $detailedResults = $submission['results'] ?? [];

        // Schedule incorrect questions in cnm_practice_reassessments
        $snapshot = $this->extractSnapshotData($attempt);
        $snapshotQuestions = [];
        foreach (($snapshot['questions'] ?? []) as $sq) {
            $snapshotQuestions[(int) ($sq['id'] ?? 0)] = $sq;
        }

        $version = (int) ($snapshot['checkpoint_version'] ?? 1);
        $dueDate = wp_date('Y-m-d', current_time('timestamp') + DAY_IN_SECONDS);

        $scheduledReassessments = [];
        foreach ($detailedResults as $res) {
            if (!empty($res['is_correct'])) {
                continue;
            }
            $qid = (int) ($res['question_id'] ?? 0);
            if ($qid <= 0) {
                continue;
            }

            $qSnap = $snapshotQuestions[$qid] ?? [
                'question_id'       => $qid,
                'question_text'     => (string) ($res['question_text'] ?? ''),
                'choices'           => $res['choices'] ?? [],
                'correct_choice_id' => (string) ($res['correct_choice'] ?? ''),
                'explanation'       => (string) ($res['explanation'] ?? ''),
            ];

            try {
                $r = $this->practiceLoopRepo->ensureReassessment(
                    $studentId,
                    $checkpointId,
                    $lessonId,
                    $qid,
                    $version,
                    (int) $attempt['id'],
                    null,
                    $qSnap,
                    $dueDate
                );
                $scheduledReassessments[] = [
                    'question_id'     => $qid,
                    'reassessment_id' => (int) ($r['reassessment']['id'] ?? 0),
                    'created'         => (bool) ($r['created'] ?? false),
                    'due_date'        => (string) ($r['reassessment']['due_date'] ?? $dueDate),
                    'status'          => (string) ($r['reassessment']['status'] ?? 'pending'),
                ];
            } catch (\Throwable $e) {
                error_log("[REINFORCE Workspace] Reassessment scheduling failed for question {$qid}: " . $e->getMessage());
            }
        }

        // Calculate engagement mode breakdown
        $independentCount = 0;
        $assistedCount = 0;
        $solutionViewedCount = 0;
        $unansweredCount = 0;

        foreach ($detailedResults as $res) {
            $mode = $res['engagement_mode'] ?? 'unanswered';
            if ($mode === PracticeLoopRepository::MODE_INDEPENDENT) {
                $independentCount++;
            } elseif ($mode === PracticeLoopRepository::MODE_ASSISTED) {
                $assistedCount++;
            } elseif ($mode === PracticeLoopRepository::MODE_SOLUTION_VIEWED || $mode === 'practice_retry') {
                $solutionViewedCount++;
            } else {
                $unansweredCount++;
            }
        }

        $correctCount = (int) ($submission['correct_count'] ?? 0);
        $incorrectCount = (int) ($submission['incorrect_count'] ?? 0);
        $unattemptedCount = (int) ($submission['unattempted_count'] ?? 0);
        $totalQuestions = (int) ($submission['total_questions'] ?? count($detailedResults));

        // Graded score: +4 for correct, -1 for incorrect, 0 for unattempted
        $marksObtained = ($correctCount * 4) + ($incorrectCount * -1);
        $maxMarks = $totalQuestions * 4;

        return [
            'success'                 => true,
            'lesson_id'               => $lessonId,
            'student_id'              => $studentId,
            'checkpoint_id'           => $checkpointId,
            'attempt_number'          => $attemptNumber,
            'is_passed'               => (bool) ($submission['is_passed'] ?? false),
            'score_percentage'        => (float) ($submission['score_percentage'] ?? 0.0),
            'correct_count'           => $correctCount,
            'incorrect_count'         => $incorrectCount,
            'unattempted_count'       => $unattemptedCount,
            'total_questions'         => $totalQuestions,
            'marks_obtained'          => $marksObtained,
            'max_marks'               => $maxMarks,
            'marking_rules'           => ['correct' => 4, 'incorrect' => -1, 'unattempted' => 0],
            'breakdown'               => [
                'independent_count'     => $independentCount,
                'assisted_count'        => $assistedCount,
                'solution_viewed_count' => $solutionViewedCount,
                'unanswered_count'      => $unansweredCount,
            ],
            'results'                 => $detailedResults,
            'reassessments_scheduled' => $scheduledReassessments,
            'submitted_evidence'      => $submission['submitted_evidence'] ?? [],
            'idempotent_replay'       => !empty($submission['idempotent_replay']),
        ];
    }

    /**
     * Resolve problem-solving pedagogy, merging authored lesson meta with rich defaults.
     *
     * @param array $lesson
     * @param array $meta
     * @param string $subjectKey
     * @param string $chapterName
     * @return array
     */
    protected function resolvePedagogy(array $lesson, array $meta, string $subjectKey, string $chapterName): array {
        $lessonTitle = (string) $lesson['title'];

        // Strategy setup
        $strategy = !empty($meta['strategy']) && is_array($meta['strategy'])
            ? $meta['strategy']
            : [
                'strategy_title'  => 'Systematic Problem-Solving Protocol: ' . $lessonTitle,
                'title'           => 'Systematic Problem-Solving Protocol: ' . $lessonTitle,
                'setup_overview'  => 'Isolate the physical/chemical system boundary, identify all conserved invariant quantities, select coordinate axes aligned with constraints, and formulate governing relations before numerical evaluation.',
                'key_principles'  => [
                    'Decomposition into orthogonal independent coordinates',
                    'Conservation laws (Energy, Momentum, and Mass conservation)',
                    'Boundary condition satisfaction and dimensional consistency',
                ],
                'system_boundary' => 'Define the isolated system clearly; treat external contact forces, fields, and constraints as boundary conditions.',
            ];

        // Given & To-Find
        $givenToFind = !empty($meta['given_to_find']) && is_array($meta['given_to_find'])
            ? $meta['given_to_find']
            : [
                'givens'  => [
                    ['symbol' => 'v_0', 'name' => 'Initial Velocity', 'value' => '25', 'unit' => 'm/s'],
                    ['symbol' => '\\theta', 'name' => 'Projection Angle', 'value' => '30^\\circ', 'unit' => 'deg'],
                    ['symbol' => 'g', 'name' => 'Acceleration due to Gravity', 'value' => '9.8', 'unit' => 'm/s^2'],
                ],
                'to_find' => [
                    ['symbol' => 'H_{max}', 'name' => 'Maximum Height', 'unit' => 'm'],
                    ['symbol' => 'T', 'name' => 'Total Time of Flight', 'unit' => 's'],
                    ['symbol' => 'R', 'name' => 'Horizontal Range', 'unit' => 'm'],
                ],
                'diagram' => [
                    'type'    => 'vector_trajectory',
                    'caption' => 'Coordinate Framing & Kinematic Vector Decomposition',
                    'svg'     => '<svg viewBox="0 0 400 200" xmlns="http://www.w3.org/2000/svg" class="w-full h-auto"><line x1="40" y1="160" x2="360" y2="160" stroke="#94a3b8" stroke-width="2"/><line x1="40" y1="160" x2="40" y2="30" stroke="#94a3b8" stroke-width="2"/><path d="M 40 160 Q 200 40 360 160" fill="none" stroke="#2563eb" stroke-width="3" stroke-dasharray="6,4"/><circle cx="40" cy="160" r="5" fill="#2563eb"/><circle cx="200" cy="100" r="5" fill="#f59e0b"/><line x1="200" y1="100" x2="200" y2="160" stroke="#f59e0b" stroke-width="1.5" stroke-dasharray="3,3"/><text x="365" y="165" font-size="12" fill="#64748b">X</text><text x="35" y="25" font-size="12" fill="#64748b">Y</text><text x="210" y="135" font-size="12" fill="#f59e0b">H_max</text><text x="180" y="180" font-size="12" fill="#2563eb">Range R</text></svg>',
                ],
            ];

        // Walkthrough steps
        $walkthrough = !empty($meta['walkthrough_steps']) && is_array($meta['walkthrough_steps'])
            ? $meta['walkthrough_steps']
            : [
                [
                    'step_number'   => 1,
                    'title'         => 'Decompose Initial Conditions into Independent Components',
                    'description'   => 'Project initial velocity onto orthogonal axes: $v_{0x} = v_0 \\cos\\theta$ and $v_{0y} = v_0 \\sin\\theta$. Decouple uniform horizontal motion from uniformly accelerated vertical motion.',
                    'formula_latex' => 'v_{0x} = v_0 \\cos\\theta, \\quad v_{0y} = v_0 \\sin\\theta',
                    'takeaway'      => 'Independent coordinates reduce a 2D problem into two straightforward 1D calculations.',
                ],
                [
                    'step_number'   => 2,
                    'title'         => 'Apply Vertical Boundary Conditions to Find Flight Duration',
                    'description'   => 'At apex, $v_y = 0$, giving time to peak $t_p = \\frac{v_0 \\sin\\theta}{g}$. By vertical trajectory symmetry, total time of flight $T = 2 t_p$.',
                    'formula_latex' => 'T = \\frac{2 v_0 \\sin\\theta}{g}',
                    'takeaway'      => 'Vertical dynamics alone determine duration in constant-gravity fields.',
                ],
                [
                    'step_number'   => 3,
                    'title'         => 'Compute Maximum Range and Apex Elevation',
                    'description'   => 'Multiply horizontal velocity by total flight duration for range $R = v_{0x} T$. Use work-energy or $v_y^2 = v_{0y}^2 - 2gH$ to determine apex elevation.',
                    'formula_latex' => 'R = \\frac{v_0^2 \\sin(2\\theta)}{g}, \\quad H_{max} = \\frac{v_0^2 \\sin^2\\theta}{2g}',
                    'takeaway'      => 'Range is maximized at $\\theta = 45^\\circ$ under symmetric flat-ground boundaries.',
                ],
                [
                    'step_number'   => 4,
                    'title'         => 'Perform Asymptotic and Dimensional Validation',
                    'description'   => 'Verify SI units ($[R] = [m]$, $[T] = [s]$). Check extreme limits: at $\\theta = 0^\\circ$ (horizontal throw), range collapses to 0; at $\\theta = 90^\\circ$, range is 0 and $H_{max} = v_0^2/(2g)$.',
                    'formula_latex' => '[R] = \\frac{[m/s]^2}{[m/s^2]} = [m]',
                    'takeaway'      => 'Boundary testing catches algebraic sign errors before final answer commitment.',
                ],
            ];

        // Traps
        $traps = !empty($meta['traps']) && is_array($meta['traps'])
            ? $meta['traps']
            : [
                [
                    'trap_title'   => 'Conflating Total Velocity with Component Velocities',
                    'title'        => 'Conflating Total Velocity with Component Velocities',
                    'description'  => 'Using total speed $v_0$ directly in the 1D horizontal distance equation instead of $v_0 \\cos\\theta$.',
                    'how_to_avoid' => 'Write explicit column headers for X-axis and Y-axis variables before writing any algebraic steps.',
                ],
                [
                    'trap_title'   => 'Assuming Flat-Ground Symmetry on Inclines or Uneven Terrain',
                    'title'        => 'Assuming Flat-Ground Symmetry on Inclines or Uneven Terrain',
                    'description'  => 'Applying $T = 2v_{0y}/g$ blindly when the landing point is at a different elevation than the launch point.',
                    'how_to_avoid' => 'Set displacement $y(t) = y_{final} - y_{initial}$ and solve the quadratic trajectory equation directly.',
                ],
            ];

        // Alternative method
        $alternativeMethod = !empty($meta['alternative_method']) && is_array($meta['alternative_method'])
            ? $meta['alternative_method']
            : [
                'name'        => 'Work-Energy & First Integrals Approach',
                'description' => 'Instead of time-integrating kinematics, equate kinetic energy loss to potential energy gain between launch and apex: $\\frac{1}{2} m v_0^2 = \\frac{1}{2} m v_x^2 + m g H_{max}$. Since $v_x = v_0 \\cos\\theta$ is invariant, $H_{max}$ follows without calculating time.',
                'when_to_use' => 'Ideal when time of flight is neither given nor required, eliminating intermediate quadratic calculations.',
            ];

        // Final checks
        $finalChecks = !empty($meta['final_checks']) && is_array($meta['final_checks'])
            ? $meta['final_checks']
            : [
                'dimensional_check' => 'Range $[R] = m$, Height $[H] = m$, Time $[T] = s$. Both sides of every equation evaluate to consistent SI base dimensions.',
                'limiting_cases'    => 'As $\\theta \\to 0$, $R \\to 0$ and $H \\to 0$. As $\\theta \\to 90^\\circ$, $R \\to 0$ and $H \\to v_0^2/(2g)$.',
                'reality_check'     => 'Calculated trajectory parameters remain within realistic terrestrial orders of magnitude for JEE problem scenarios.',
            ];

        return [
            'strategy'           => $strategy,
            'given_to_find'      => $givenToFind,
            'walkthrough_steps'  => $walkthrough,
            'traps'              => $traps,
            'alternative_method' => $alternativeMethod,
            'final_checks'       => $finalChecks,
        ];
    }

    /**
     * Resolve return_to context into [returnKey, returnLabel, returnUrl].
     */
    public function resolveReturnContext(?string $returnTo): array {
        $clean = trim((string) $returnTo);
        if ($clean === '') {
            return ['', '', ''];
        }

        switch ($clean) {
            case 'reinforce_home':
                return ['reinforce_home', 'REINFORCE Home', site_url('/dashboard/reinforce')];
            case 'reinforce_map':
                return ['reinforce_map', 'Topic & Practice Map', site_url('/dashboard/reinforce/map')];
            case 'daily_missions':
                return ['daily_missions', 'Daily Missions', site_url('/dashboard#missions')];
            case 'weekly_planner':
                return ['weekly_planner', 'Weekly Planner', site_url('/dashboard/planner')];
            case 'refocus_home':
                return ['refocus_home', 'REFOCUS Home', site_url('/dashboard/refocus')];
            case 'plan':
                return ['plan', 'Study Plan', site_url('/dashboard/refocus/plan')];
            default:
                if (strpos($clean, '/dashboard') === 0 && strpos($clean, '://') === false && strpos($clean, '\\') === false) {
                    return [$clean, 'Back', site_url($clean)];
                }
                return ['', '', ''];
        }
    }

    /**
     * Safely extract snapshot data as array whether string or array.
     */
    public function extractSnapshotData(?array $attempt): array {
        if (!$attempt || empty($attempt['snapshot_data'])) {
            return [];
        }
        if (is_array($attempt['snapshot_data'])) {
            return $attempt['snapshot_data'];
        }
        if (is_string($attempt['snapshot_data'])) {
            $decoded = json_decode($attempt['snapshot_data'], true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    /**
     * Safely extract saved answers as array whether string or array.
     */
    public function extractSavedAnswers(?array $attempt): array {
        if (!$attempt || empty($attempt['saved_answers'])) {
            return [];
        }
        if (is_array($attempt['saved_answers'])) {
            return $attempt['saved_answers'];
        }
        if (is_string($attempt['saved_answers'])) {
            $decoded = json_decode($attempt['saved_answers'], true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    /**
     * Read persisted server-side Rough-Work Scratchpad state for a student and lesson.
     */
    public function getRoughPadState(int $lessonId, int $studentId): array {
        if ($lessonId <= 0 || $studentId <= 0) {
            return ['lesson_id' => $lessonId, 'strokes' => [], 'base_image' => '', 'updated_at' => null];
        }

        $table = $this->wpdb->prefix . 'cnm_universal_tool_states';
        $toolKey = 'lesson_' . $lessonId;
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT data, updated_at FROM `{$table}` WHERE student_id = %d AND tool_type = %s AND tool_key = %s LIMIT 1",
            $studentId,
            'reinforce_rough_pad',
            $toolKey
        ), ARRAY_A);

        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Unable to read rough pad state.', 503);
        }

        if (!$row || empty($row['data'])) {
            return ['lesson_id' => $lessonId, 'strokes' => [], 'base_image' => '', 'updated_at' => null];
        }

        $decoded = json_decode((string) $row['data'], true);
        if (!is_array($decoded)) {
            return ['lesson_id' => $lessonId, 'strokes' => [], 'base_image' => '', 'updated_at' => $row['updated_at'] ?? null];
        }

        return [
            'lesson_id'  => $lessonId,
            'strokes'    => $this->sanitizeRoughPadStrokes(is_array($decoded['strokes'] ?? null) ? $decoded['strokes'] : []),
            'base_image' => $this->sanitizeRoughPadBaseImage((string) ($decoded['base_image'] ?? '')),
            'updated_at' => (string) ($decoded['updated_at'] ?? ($row['updated_at'] ?? '')),
        ];
    }

    /**
     * Persist server-side Rough-Work Scratchpad strokes and optional baked base image.
     */
    public function saveRoughPadState(int $lessonId, int $studentId, array $rawStrokes, string $rawBaseImage = ''): array {
        $this->getPublishedLesson($lessonId);
        if (!$this->hasWorkspaceAccess($studentId, $lessonId, true)) {
            throw new RuntimeException('Active REINFORCE entitlement required.', 403);
        }

        $strokes = $this->sanitizeRoughPadStrokes($rawStrokes);
        $baseImage = $this->sanitizeRoughPadBaseImage($rawBaseImage);
        $nowIso = gmdate('c');
        $nowMysql = current_time('mysql');

        $payload = [
            'lesson_id'  => $lessonId,
            'strokes'    => $strokes,
            'base_image' => $baseImage,
            'updated_at' => $nowIso,
        ];
        $encoded = wp_json_encode($payload);
        if ($encoded === false) {
            throw new RuntimeException('Failed to encode rough pad data.', 500);
        }

        $table = $this->wpdb->prefix . 'cnm_universal_tool_states';
        $toolKey = 'lesson_' . $lessonId;
        $existingId = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM `{$table}` WHERE student_id = %d AND tool_type = %s AND tool_key = %s LIMIT 1",
            $studentId,
            'reinforce_rough_pad',
            $toolKey
        ));

        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Database error reading rough pad state.', 503);
        }

        if ($existingId) {
            $ok = $this->wpdb->update(
                $table,
                ['data' => $encoded, 'status' => 'active', 'updated_at' => $nowMysql],
                ['id' => (int) $existingId, 'student_id' => $studentId],
                ['%s', '%s', '%s'],
                ['%d', '%d']
            );
        } else {
            $ok = $this->wpdb->insert(
                $table,
                [
                    'student_id' => $studentId,
                    'tool_type'  => 'reinforce_rough_pad',
                    'tool_key'   => $toolKey,
                    'status'     => 'active',
                    'progress'   => 0.0,
                    'data'       => $encoded,
                    'created_at' => $nowMysql,
                    'updated_at' => $nowMysql,
                ],
                ['%d', '%s', '%s', '%s', '%f', '%s', '%s', '%s']
            );
        }

        if ($ok === false || !empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to persist rough pad state.', 503);
        }

        return array_merge(['success' => true], $payload);
    }

    /**
     * Clear server-persisted Rough-Work Scratchpad state for a student and lesson.
     */
    public function clearRoughPadState(int $lessonId, int $studentId): array {
        $this->getPublishedLesson($lessonId);
        if (!$this->hasWorkspaceAccess($studentId, $lessonId, true)) {
            throw new RuntimeException('Active REINFORCE entitlement required.', 403);
        }

        $table = $this->wpdb->prefix . 'cnm_universal_tool_states';
        $toolKey = 'lesson_' . $lessonId;
        $res = $this->wpdb->delete(
            $table,
            [
                'student_id' => $studentId,
                'tool_type'  => 'reinforce_rough_pad',
                'tool_key'   => $toolKey,
            ],
            ['%d', '%s', '%s']
        );

        if ($res === false || !empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to clear rough pad state.', 503);
        }

        return [
            'success'    => true,
            'lesson_id'  => $lessonId,
            'strokes'    => [],
            'base_image' => '',
            'updated_at' => null,
        ];
    }

    protected function sanitizeRoughPadStrokes(array $rawStrokes): array {
        $allowedColors = ['#F2B84B', '#38BDF8', '#F4F7FC'];
        $clean = [];
        $count = 0;

        foreach ($rawStrokes as $stroke) {
            if (!is_array($stroke)) {
                continue;
            }
            $ptsRaw = is_array($stroke['points'] ?? null) ? $stroke['points'] : [];
            $pts = [];
            foreach ($ptsRaw as $pt) {
                if (!is_array($pt) || !isset($pt['x'], $pt['y'])) {
                    continue;
                }
                $pts[] = [
                    'x' => round(max(0.0, min(1.0, (float) $pt['x'])), 4),
                    'y' => round(max(0.0, min(1.0, (float) $pt['y'])), 4),
                ];
                if (count($pts) >= 500) {
                    break;
                }
            }
            if (empty($pts)) {
                continue;
            }
            $color = strtoupper(trim((string) ($stroke['color'] ?? '#F2B84B')));
            if (!in_array($color, $allowedColors, true)) {
                $color = '#F2B84B';
            }
            $eraser = !empty($stroke['eraser']);
            $width = max(1.0, min(32.0, (float) ($stroke['width'] ?? ($eraser ? 18.0 : 2.6))));
            $clean[] = [
                'color'  => $color,
                'eraser' => $eraser,
                'width'  => round($width, 2),
                'points' => $pts,
            ];
            $count++;
            if ($count >= 150) {
                break;
            }
        }

        return $clean;
    }

    protected function sanitizeRoughPadBaseImage(string $rawBaseImage): string {
        $trimmed = trim($rawBaseImage);
        if ($trimmed === '' || strlen($trimmed) > 350000) {
            return '';
        }
        if (!preg_match('/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/', $trimmed)) {
            return '';
        }
        return $trimmed;
    }
}
