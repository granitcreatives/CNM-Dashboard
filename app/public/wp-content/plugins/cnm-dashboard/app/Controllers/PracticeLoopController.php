<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Database\PracticeLoopRepository;
use WP_REST_Request;
use WP_REST_Response;
use Throwable;

/**
 * REINFORCE academic loop REST endpoints.
 *
 * Extends the Chapter Workspace course controller so it reuses exactly the same authorisation,
 * course/lesson publication checks and product entitlement rules as checkpoints.
 *
 * Evidence rules:
 *  - An independent attempt is recorded server-side BEFORE hints or the worked solution can be revealed.
 *  - Revealing early is allowed only with an explicit skip, and is recorded as assisted/solution_viewed.
 *  - Hints and solutions are read from the attempt's frozen snapshot, never live edits.
 */
class PracticeLoopController extends CourseStudentController {
    protected ?PracticeLoopRepository $practiceRepo = null;

    public function getPracticeRepo(): PracticeLoopRepository {
        if ($this->practiceRepo === null) {
            $this->practiceRepo = function_exists('cnm_app')
                ? cnm_app(PracticeLoopRepository::class)
                : new PracticeLoopRepository();
        }
        return $this->practiceRepo;
    }

    public function setPracticeRepo(PracticeLoopRepository $repo): void {
        $this->practiceRepo = $repo;
    }

    protected function fail(string $code, string $message, int $status): WP_REST_Response {
        return new WP_REST_Response(['error' => $code, 'message' => $message], $status);
    }

    protected function mapRuntimeException(\RuntimeException $ex, string $serverErrorMsg): WP_REST_Response {
        $code = (int) $ex->getCode();
        if ($code === 404) {
            return $this->fail('not_found', $ex->getMessage(), 404);
        }
        if ($code === 403) {
            return $this->fail('forbidden', $ex->getMessage(), 403);
        }
        if ($code >= 500) {
            return $this->fail('server_error', $serverErrorMsg, 500);
        }
        return $this->fail('conflict', $ex->getMessage(), 409);
    }

    /**
     * Shared gate for every practice endpoint.
     *
     * When authoritative $authoritativeCheckpointId / $authoritativeLessonId are supplied (e.g. from a stored
     * reassessment record), scope is derived strictly from those stored identifiers — never overridden by
     * request parameters — and any conflicting client-supplied identifier is rejected.
     *
     * @return array{0:?array,1:?WP_REST_Response}  [context, error]
     */
    protected function practiceContext(
        WP_REST_Request $request,
        ?int $authoritativeCheckpointId = null,
        ?int $authoritativeLessonId = null
    ): array {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return [null, $this->fail('unauthorized', 'Login required.', 401)];
        }

        $params = $this->extractParams($request);
        $hasAuthoritativeScope = ($authoritativeCheckpointId !== null || $authoritativeLessonId !== null);

        $checkpointId = $hasAuthoritativeScope
            ? (int) ($authoritativeCheckpointId ?? 0)
            : (int) ($params['checkpoint_id'] ?? 0);
        $lessonId = $hasAuthoritativeScope
            ? (int) ($authoritativeLessonId ?? 0)
            : (int) ($params['lesson_id'] ?? 0);

        $checkpoint = null;
        if ($checkpointId > 0) {
            $checkpoint = $this->getCheckpointRepo()->getCheckpoint($checkpointId);
            if (!$checkpoint) {
                return [null, $this->fail('not_found', 'Practice set not found or not published.', 404)];
            }
            if (!$hasAuthoritativeScope && $checkpoint['status'] !== 'published') {
                return [null, $this->fail('not_found', 'Practice set not found or not published.', 404)];
            }
            if ($lessonId > 0 && (int) $checkpoint['lesson_id'] !== $lessonId) {
                return [null, $this->fail('conflicting_scope', 'Checkpoint scope does not match lesson scope.', 400)];
            }
            $lessonId = (int) $checkpoint['lesson_id'];
        }
        if ($lessonId <= 0) {
            return [null, $this->fail('validation_error', 'lesson_id or checkpoint_id is required.', 400)];
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return [null, $this->fail('not_found', 'Lesson not found.', 404)];
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        // Practice evidence is the student's own: parents and other students are always refused.
        if (!$this->authorizeCaller($userId, $targetStudentId, 'write')) {
            return [null, $this->fail('forbidden', 'Not authorised to act for this student.', 403)];
        }

        $isAdmin = user_can($userId, 'manage_options') || current_user_can('manage_options');
        if (!$isAdmin) {
            if (
                $lesson->status !== 'published' ||
                $course->status !== 'published' ||
                ($checkpoint && $checkpoint['status'] !== 'published')
            ) {
                return [null, $this->fail('forbidden', 'Practice content is not published.', 403)];
            }
            if (!$this->entitlementRepo->hasAccess($targetStudentId, $course->product_code)) {
                return [null, $this->fail('forbidden', 'Active REINFORCE entitlement required.', 403)];
            }
        }

        if (strtolower((string) $course->product_code) !== 'reinforce') {
            return [null, $this->fail('not_a_reinforce_lesson', 'The practice loop applies to REINFORCE lessons only.', 400)];
        }

        // Reject conflicting client-supplied identifiers against the resolved authoritative scope.
        if (
            isset($params['checkpoint_id']) && $params['checkpoint_id'] !== '' && $params['checkpoint_id'] !== null &&
            $checkpoint && (int) $params['checkpoint_id'] !== (int) $checkpoint['id']
        ) {
            return [null, $this->fail('conflicting_scope', 'Client checkpoint_id conflicts with stored practice scope.', 400)];
        }
        if (
            isset($params['lesson_id']) && $params['lesson_id'] !== '' && $params['lesson_id'] !== null &&
            (int) $params['lesson_id'] !== (int) $lesson->id
        ) {
            return [null, $this->fail('conflicting_scope', 'Client lesson_id conflicts with stored practice scope.', 400)];
        }
        if (
            isset($params['course_id']) && $params['course_id'] !== '' && $params['course_id'] !== null &&
            (int) $params['course_id'] !== (int) $course->id
        ) {
            return [null, $this->fail('conflicting_scope', 'Client course_id conflicts with stored practice scope.', 400)];
        }

        return [[
            'user_id'    => $userId,
            'student_id' => $targetStudentId,
            'lesson'     => $lesson,
            'course'     => $course,
            'checkpoint' => $checkpoint,
            'params'     => $params,
        ], null];
    }

    /** Resolve the in-progress attempt and its frozen question, validating the client-supplied attempt number. */
    protected function activeAttemptQuestion(array $ctx, int $questionId, bool $allowAutoRetryOnCompleted = false): array {
        $checkpointId = (int) $ctx['checkpoint']['id'];
        $latest = $this->getCheckpointRepo()->getLatestAttempt($ctx['student_id'], $checkpointId);
        if (!$latest) {
            // Opening the practice set creates the attempt; do the same here so first interaction cannot fail.
            $latest = $this->getCheckpointRepo()->getOrCreateAttempt($ctx['student_id'], $checkpointId, false);
        }
        if (($latest['status'] ?? '') === 'completed') {
            if ($allowAutoRetryOnCompleted) {
                // Allocate a retake attempt so earlier completed attempt remains strictly immutable
                $latest = $this->getCheckpointRepo()->getOrCreateAttempt($ctx['student_id'], $checkpointId, true);
            } else {
                return [null, null, $this->fail('conflict', 'This attempt is already completed. Start a retake to practise again.', 409)];
            }
        }
        $requested = isset($ctx['params']['attempt_number']) ? (int) $ctx['params']['attempt_number'] : (int) $latest['attempt_number'];
        if ($requested !== (int) $latest['attempt_number']) {
            if (!$allowAutoRetryOnCompleted) {
                return [null, null, $this->fail('conflict', 'Attempt number does not match your current attempt.', 409)];
            }
        }
        if (($latest['status'] ?? '') !== 'in_progress') {
            return [null, null, $this->fail('conflict', 'This attempt is already completed. Start a retake to practise again.', 409)];
        }
        $snapshot = $latest['snapshot_data'] ?? [];
        foreach (($snapshot['questions'] ?? []) as $q) {
            if ((int) $q['id'] === $questionId) {
                return [$latest, $q, null];
            }
        }
        return [null, null, $this->fail('not_found', 'Question is not part of your current attempt.', 404)];
    }

    /**
     * POST /practice/answer — commit the student's independent first answer for one question.
     * The first answer wins as attempt evidence and merges atomically into saved_answers under
     * the shared checkpoint lock + database transaction.
     */
    public function recordAnswer(WP_REST_Request $request): WP_REST_Response {
        [$ctx, $err] = $this->practiceContext($request);
        if ($err) return $err;
        if (!$ctx['checkpoint']) {
            return $this->fail('validation_error', 'checkpoint_id is required.', 400);
        }

        $p = $ctx['params'];
        $questionId = (int) ($p['question_id'] ?? 0);
        $choiceId   = trim((string) ($p['choice_id'] ?? ''));
        $actionId   = trim((string) ($p['action_id'] ?? ''));
        if ($questionId <= 0 || $choiceId === '' || $actionId === '') {
            return $this->fail('validation_error', 'question_id, choice_id and action_id are required.', 400);
        }

        try {
            $checkpointId = (int) $ctx['checkpoint']['id'];
            $latest = $this->getCheckpointRepo()->getLatestAttempt($ctx['student_id'], $checkpointId);
            if (!$latest) {
                $this->getCheckpointRepo()->getOrCreateAttempt($ctx['student_id'], $checkpointId, false);
            }

            $requestedAttemptNumber = isset($p['attempt_number']) ? (int) $p['attempt_number'] : null;
            $timeSpentSeconds = max(0, min(3600, (int) ($p['time_spent_seconds'] ?? 0)));
            $res = $this->getPracticeRepo()->recordFirstAnswer(
                $ctx['student_id'],
                (int) $ctx['lesson']->id,
                $checkpointId,
                $requestedAttemptNumber,
                $questionId,
                $choiceId,
                $actionId,
                $timeSpentSeconds
            );

            return new WP_REST_Response([
                'success'         => true,
                'replayed'        => $res['replayed'],
                'question_id'     => $questionId,
                'choice_id'       => $res['choice_id'],
                'first_choice_id' => $res['choice_id'],
                'answer_locked'   => true,
                'message'         => 'Your independent attempt is recorded. Hints and the worked solution are now available.',
            ], 200);
        } catch (\InvalidArgumentException $ex) {
            return $this->fail('validation_error', $ex->getMessage(), 400);
        } catch (\RuntimeException $ex) {
            return $this->mapRuntimeException($ex, 'Could not record your attempt. Please retry.');
        } catch (Throwable $ex) {
            return $this->fail('server_error', 'Could not record your attempt. Please retry.', 500);
        }
    }

    /**
     * POST /practice/reveal — reveal the hint or the worked solution for one question.
     * Gated on a prior independent attempt unless skip_attempt is explicitly true.
     */
    public function reveal(WP_REST_Request $request): WP_REST_Response {
        [$ctx, $err] = $this->practiceContext($request);
        if ($err) return $err;
        if (!$ctx['checkpoint']) {
            return $this->fail('validation_error', 'checkpoint_id is required.', 400);
        }

        $p = $ctx['params'];
        $questionId = (int) ($p['question_id'] ?? 0);
        $kind       = (string) ($p['kind'] ?? '');
        $actionId   = trim((string) ($p['action_id'] ?? ''));
        $skip       = filter_var($p['skip_attempt'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($questionId <= 0 || !in_array($kind, ['hint', 'solution'], true) || $actionId === '') {
            return $this->fail('validation_error', 'question_id, kind (hint|solution) and action_id are required.', 400);
        }

        try {
            $allowAutoRetry = ($kind === 'solution' && ($skip || !empty($p['allow_post_completion_solution_view']) || !empty($p['allocate_retry_on_completed'])));
            [$attempt, $question, $e] = $this->activeAttemptQuestion($ctx, $questionId, $allowAutoRetry);
            if ($e) return $e;

            if ($kind === 'hint' && trim((string) ($question['hint'] ?? '')) === '') {
                return $this->fail('no_hint', 'No hint has been authored for this question.', 404);
            }

            $repo = $this->getPracticeRepo();
            $attemptNumber = (int) $attempt['attempt_number'];
            $checkpointId  = (int) $ctx['checkpoint']['id'];

            $events = $repo->getEventsByQuestion($ctx['student_id'], $checkpointId, $attemptNumber)[$questionId] ?? [];
            $hasFirstAnswer = in_array(PracticeLoopRepository::EVENT_FIRST_ANSWER, array_column($events, 'event_type'), true);
            if (!$hasFirstAnswer && !$skip) {
                return $this->fail(
                    'attempt_first',
                    'Try this question yourself first. Pick your answer, then hints and the solution unlock. You may reveal now, but it will be recorded as assisted.',
                    409
                );
            }

            $type = $kind === 'hint' ? PracticeLoopRepository::EVENT_HINT : PracticeLoopRepository::EVENT_SOLUTION;
            $rec = $repo->recordEvent(
                $ctx['student_id'], (int) $ctx['lesson']->id, $checkpointId, $attemptNumber, $questionId,
                $type, $actionId, null, !$hasFirstAnswer
            );

            $firstAttSummary = $repo->getFirstIndependentAttemptSummary($ctx['student_id'], $checkpointId);
            $hasPreservedFirstAttempt = ($firstAttSummary !== null && (int) $attempt['attempt_number'] > 1);

            $payload = [
                'success'               => true,
                'replayed'              => $rec['replayed'],
                'question_id'           => $questionId,
                'kind'                  => $kind,
                'mode'                  => $kind === 'hint' ? PracticeLoopRepository::MODE_ASSISTED : PracticeLoopRepository::MODE_SOLUTION_VIEWED,
                'counts_as_independent' => false,
                'attempt_number'        => $attemptNumber,
                'preserved_first_attempt_independent' => $hasPreservedFirstAttempt,
                'notice'                => $kind === 'hint'
                    ? 'Hint viewed. This question will be recorded as assisted.'
                    : 'Solution viewed. This question will not count as independently solved, even if you answer it correctly now.',
            ];
            if ($kind === 'hint') {
                $payload['hint'] = (string) $question['hint'];
            } else {
                // The worked solution only. The answer key itself is never sent before submission.
                $payload['solution'] = (string) $question['explanation'];
            }
            return new WP_REST_Response($payload, 200);
        } catch (\InvalidArgumentException $ex) {
            return $this->fail('validation_error', $ex->getMessage(), 400);
        } catch (\RuntimeException $ex) {
            return $this->mapRuntimeException($ex, 'Could not record the reveal. Please retry.');
        } catch (Throwable $ex) {
            return $this->fail('server_error', 'Could not record the reveal. Please retry.', 500);
        }
    }

    /**
     * GET /practice/state?lesson_id= — everything needed to restore the practice UI after reload.
     */
    public function state(WP_REST_Request $request): WP_REST_Response {
        [$ctx, $err] = $this->practiceContext($request);
        if ($err) return $err;
        return new WP_REST_Response($this->buildState($ctx['student_id'], (int) $ctx['lesson']->id), 200);
    }

    /** Server-side state builder, reused by the lesson page render. */
    public function buildState(int $studentId, int $lessonId): array {
        $checkpoint = $this->getCheckpointRepo()->getCheckpointByLesson($lessonId, true);
        $out = [
            'engagement'            => [],
            'revealed'              => [],
            'reassessments'         => [],
            'attempt_number'        => null,
            'completed'             => false,
            'summary'               => null,
            'first_attempt_summary' => null,
            'active_attempt_status' => null,
            'capture_pending'       => 0,
        ];
        if ($checkpoint) {
            $chkId = (int) $checkpoint['id'];
            $latest = $this->getCheckpointRepo()->getLatestAttempt($studentId, $chkId);
            $out['active_attempt_status'] = $latest ? ($latest['status'] ?? null) : null;
            $out['first_attempt_summary'] = $this->getPracticeRepo()->getFirstIndependentAttemptSummary($studentId, $chkId);

            if ($latest && ($latest['status'] ?? '') === 'completed') {
                $n = (int) $latest['attempt_number'];
                $out['attempt_number'] = $n;
                $out['completed'] = true;
                $results = is_array($latest['detailed_results'] ?? null) ? $latest['detailed_results'] : [];
                $out['summary'] = $this->getPracticeRepo()->buildSummary($studentId, $chkId, $n, $results);
                // Missed questions that have no reassessment yet (e.g. the capture call failed): client heals it idempotently.
                $have = [];
                foreach ($this->getPracticeRepo()->listReassessmentsForLesson($studentId, $lessonId) as $ra) {
                    $have[(int) $ra['question_id']] = true;
                }
                foreach ($results as $res) {
                    if (empty($res['is_correct']) && empty($have[(int) ($res['question_id'] ?? 0)])) {
                        $out['capture_pending']++;
                    }
                }
            }
            if ($latest && ($latest['status'] ?? '') === 'in_progress') {
                $n = (int) $latest['attempt_number'];
                $out['attempt_number'] = $n;
                $out['engagement'] = $this->getPracticeRepo()->getEngagementState($studentId, $chkId, $n);
                $snapQs = [];
                foreach (($latest['snapshot_data']['questions'] ?? []) as $q) {
                    $snapQs[(int) $q['id']] = $q;
                }
                foreach ($out['engagement'] as $qid => $st) {
                    $q = $snapQs[$qid] ?? null;
                    if (!$q) continue;
                    $r = [];
                    if (!empty($st['hint_viewed'])) $r['hint'] = (string) ($q['hint'] ?? '');
                    if (!empty($st['solution_viewed'])) $r['solution'] = (string) ($q['explanation'] ?? '');
                    if ($r) $out['revealed'][$qid] = $r;
                }
            }
        }
        $out['reassessments'] = $this->getPracticeRepo()->listReassessmentsForLesson($studentId, $lessonId);
        return $out;
    }

    /** GET /practice/reassessments?lesson_id= */
    public function reassessments(WP_REST_Request $request): WP_REST_Response {
        [$ctx, $err] = $this->practiceContext($request);
        if ($err) return $err;
        return new WP_REST_Response([
            'success'       => true,
            'reassessments' => $this->getPracticeRepo()->listReassessmentsForLesson($ctx['student_id'], (int) $ctx['lesson']->id),
        ], 200);
    }

    /** POST /practice/reassess — independent, assessed reassessment of a captured mistake. */
    public function reassess(WP_REST_Request $request): WP_REST_Response {
        $params = $this->extractParams($request);
        $reassessmentId = (int) ($params['reassessment_id'] ?? 0);
        if ($reassessmentId <= 0) {
            return $this->fail('validation_error', 'reassessment_id is required.', 400);
        }
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return $this->fail('unauthorized', 'Login required.', 401);
        }
        $studentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $studentId, 'write')) {
            return $this->fail('forbidden', 'Not authorised to act for this student.', 403);
        }

        $item = $this->getPracticeRepo()->getReassessment($reassessmentId, $studentId);
        if (!$item) {
            // Unknown or belonging to another student: indistinguishable on purpose.
            return $this->fail('not_found', 'Reassessment not found.', 404);
        }
        // Derive reassessment lesson AND checkpoint scope strictly from the stored item;
        // verify publication + active entitlement on stored scope and reject conflicting client identifiers.
        [$ctx, $err] = $this->practiceContext($request, (int) $item['checkpoint_id'], (int) $item['lesson_id']);
        if ($err) return $err;

        try {
            $result = $this->getPracticeRepo()->submitReassessment(
                $studentId, $reassessmentId, (string) ($params['choice_id'] ?? ''), (string) ($params['action_id'] ?? '')
            );
            return new WP_REST_Response($result, 200);
        } catch (\InvalidArgumentException $ex) {
            return $this->fail('validation_error', $ex->getMessage(), 400);
        } catch (\RuntimeException $ex) {
            return $this->mapRuntimeException($ex, 'Could not record your answer. Please retry.');
        } catch (Throwable $ex) {
            return $this->fail('server_error', 'Could not record your answer. Please retry.', 500);
        }
    }

    /** POST /practice/capture — idempotently (re)run mistake capture for a completed attempt (failed-save recovery). */
    public function capture(WP_REST_Request $request): WP_REST_Response {
        [$ctx, $err] = $this->practiceContext($request);
        if ($err) return $err;
        if (!$ctx['checkpoint']) {
            return $this->fail('validation_error', 'checkpoint_id is required.', 400);
        }
        $n = isset($ctx['params']['attempt_number']) ? (int) $ctx['params']['attempt_number'] : 0;
        $attempt = $n > 0
            ? $this->findAttempt($ctx['student_id'], (int) $ctx['checkpoint']['id'], $n)
            : $this->getCheckpointRepo()->getLatestAttempt($ctx['student_id'], (int) $ctx['checkpoint']['id']);
        if (!$attempt || ($attempt['status'] ?? '') !== 'completed') {
            return $this->fail('conflict', 'Only a completed attempt can have mistakes captured.', 409);
        }
        return new WP_REST_Response(['success' => true, 'practice' => $this->afterPracticeAttempt($attempt, (int) $ctx['student_id'])], 200);
    }
}
