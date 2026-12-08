<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use CNM\Dashboard\Services\RuntimeEngine;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * Practice Loop Repository (REINFORCE academic loop)
 *
 * Records HOW a student engaged with a practice question, separately for:
 *   - independent : answered with no hint and no solution viewed
 *   - assisted    : viewed a hint before submitting
 *   - solution_viewed : viewed the worked solution before submitting
 * Watching or reading a solution never counts as an independent solve.
 *
 * Also owns the later reassessment of captured mistakes. Marking data always comes from the
 * frozen snapshot of the checkpoint attempt (or the frozen reassessment snapshot), never from live edits.
 */
class PracticeLoopRepository {
    public const EVENT_FIRST_ANSWER = 'first_answer';
    public const EVENT_HINT         = 'hint_viewed';
    public const EVENT_SOLUTION     = 'solution_viewed';

    public const MODE_INDEPENDENT     = 'independent';
    public const MODE_ASSISTED        = 'assisted';
    public const MODE_SOLUTION_VIEWED = 'solution_viewed';
    public const MODE_UNANSWERED      = 'unanswered';

    protected wpdb $wpdb;
    protected string $tableEvents;
    protected string $tableReassess;
    protected string $tableReassessAttempts;
    protected string $tableAttempts;

    public function __construct(?wpdb $wpdb = null) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->tableEvents           = $this->wpdb->prefix . 'cnm_practice_events';
        $this->tableReassess         = $this->wpdb->prefix . 'cnm_practice_reassessments';
        $this->tableReassessAttempts = $this->wpdb->prefix . 'cnm_practice_reassessment_attempts';
        $this->tableAttempts         = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
    }

    protected function withLock(string $key, callable $callback, int $timeout = 5) {
        $acquired = $this->wpdb->get_var($this->wpdb->prepare('SELECT GET_LOCK(%s, %d)', $key, $timeout));
        if ((int) $acquired !== 1) {
            throw new RuntimeException('Practice loop is busy. Please retry.', 409);
        }
        try {
            return $callback();
        } finally {
            $this->wpdb->query($this->wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
        }
    }

    // ------------------------------------------------------------------
    // Engagement events
    // ------------------------------------------------------------------

    /**
     * Record one engagement event idempotently.
     * - Same action_id replayed with identical payload: returns the original event (replayed = true).
     * - Same action_id reused for a different scope, type, or choice payload: rejected (409).
     * - first_answer / hint_viewed / solution_viewed are each recorded once per attempt+question;
     *   a repeat under a new action_id returns the existing authoritative event without mutating it.
     *
     * @return array{replayed:bool,event:array}
     */
    public function recordEvent(
        int $studentId,
        int $lessonId,
        int $checkpointId,
        int $attemptNumber,
        int $questionId,
        string $eventType,
        string $actionId,
        ?string $choiceId = null,
        bool $bypassedAttempt = false
    ): array {
        if (!in_array($eventType, [self::EVENT_FIRST_ANSWER, self::EVENT_HINT, self::EVENT_SOLUTION], true)) {
            throw new InvalidArgumentException('Unknown practice event type.');
        }
        $actionId = trim($actionId);
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }
        if ($choiceId !== null) {
            $choiceId = trim($choiceId);
        }

        // Coordinate under the canonical student+checkpoint lock shared with CheckpointRepository.
        return $this->withLock("cnm_chk_lock_{$studentId}_{$checkpointId}", function () use (
            $studentId, $lessonId, $checkpointId, $attemptNumber, $questionId, $eventType, $actionId, $choiceId, $bypassedAttempt
        ) {
            $byAction = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableEvents} WHERE student_id = %d AND action_id = %s LIMIT 1",
                $studentId, $actionId
            ), ARRAY_A);
            if ($byAction) {
                $same = (int) $byAction['checkpoint_id'] === $checkpointId
                    && (int) $byAction['attempt_number'] === $attemptNumber
                    && (int) $byAction['question_id'] === $questionId
                    && $byAction['event_type'] === $eventType
                    && ((string) ($byAction['choice_id'] ?? '')) === ((string) ($choiceId ?? ''));
                if (!$same) {
                    throw new RuntimeException('Replay conflict: action_id was already used for a different practice event or choice.', 409);
                }
                return ['replayed' => true, 'event' => $byAction];
            }

            $existing = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableEvents}
                 WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = %d AND question_id = %d AND event_type = %s
                 ORDER BY id ASC LIMIT 1",
                $studentId, $checkpointId, $attemptNumber, $questionId, $eventType
            ), ARRAY_A);
            if ($existing) {
                return ['replayed' => true, 'event' => $existing];
            }

            // Invariant: Cannot record events on an already completed attempt
            $targetAttempt = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT id, status FROM {$this->wpdb->prefix}cnm_checkpoint_attempts
                 WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = %d LIMIT 1",
                $studentId, $checkpointId, $attemptNumber
            ), ARRAY_A);
            if ($targetAttempt && ($targetAttempt['status'] ?? '') === 'completed') {
                throw new RuntimeException('Cannot record practice events on an already completed attempt.', 409);
            }

            $ok = $this->wpdb->insert($this->tableEvents, [
                'student_id'       => $studentId,
                'lesson_id'        => $lessonId,
                'checkpoint_id'    => $checkpointId,
                'attempt_number'   => $attemptNumber,
                'question_id'      => $questionId,
                'event_type'       => $eventType,
                'choice_id'        => $choiceId,
                'bypassed_attempt' => $bypassedAttempt ? 1 : 0,
                'action_id'        => $actionId,
                'created_at'       => current_time('mysql'),
            ]);
            if ($ok === false || (int) $this->wpdb->insert_id <= 0 || !empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to record practice event.', 500);
            }
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableEvents} WHERE id = %d", (int) $this->wpdb->insert_id
            ), ARRAY_A);
            return ['replayed' => false, 'event' => $row];
        });
    }

    /**
     * Atomically record a student's independent first answer AND merge it into current checkpoint saved_answers
     * under the shared student+checkpoint lock and a single database transaction.
     *
     * Rules:
     * - Same action_id with a changed choice/question/attempt conflicts (409) without altering saved state.
     * - Same action_id with identical choice replays idempotently without clobbering concurrent answers.
     * - A new action_id on an already-answered question returns the original authoritative first_answer choice
     *   without overwriting saved_answers.
     * - Any failure during event insert or progress save rolls back both writes atomically.
     *
     * @return array{replayed:bool,choice_id:string,event:array}
     */
    /** @var bool|null */
    private ?bool $hasTimeSpentCol = null;

    protected function hasTimeSpentColumn(): bool {
        if ($this->hasTimeSpentCol !== null) {
            return $this->hasTimeSpentCol;
        }
        $col = $this->wpdb->get_var("SHOW COLUMNS FROM `{$this->tableEvents}` LIKE 'time_spent_seconds'");
        $this->hasTimeSpentCol = !empty($col);
        return $this->hasTimeSpentCol;
    }

    public function recordFirstAnswer(
        int $studentId,
        int $lessonId,
        int $checkpointId,
        ?int $requestedAttemptNumber,
        int $questionId,
        string $choiceId,
        string $actionId,
        int $timeSpentSeconds = 0
    ): array {
        $actionId = trim($actionId);
        $choiceId = trim($choiceId);
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }
        if ($questionId <= 0 || $choiceId === '') {
            throw new InvalidArgumentException('question_id and choice_id are required.');
        }

        return $this->withLock("cnm_chk_lock_{$studentId}_{$checkpointId}", function () use (
            $studentId, $lessonId, $checkpointId, $requestedAttemptNumber, $questionId, $choiceId, $actionId, $timeSpentSeconds
        ) {
            RuntimeEngine::beginTransaction();
            try {
                $attempt = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$this->tableAttempts}
                     WHERE student_id = %d AND checkpoint_id = %d
                     ORDER BY attempt_number DESC, id DESC
                     LIMIT 1 FOR UPDATE",
                    $studentId,
                    $checkpointId
                ), ARRAY_A);

                if (!$attempt) {
                    throw new RuntimeException('No active practice attempt exists.', 409);
                }

                $attemptNumber = (int) $attempt['attempt_number'];
                if ($requestedAttemptNumber !== null && $requestedAttemptNumber !== $attemptNumber) {
                    throw new RuntimeException('Attempt number does not match your current attempt.', 409);
                }
                if (($attempt['status'] ?? '') !== 'in_progress') {
                    throw new RuntimeException('This attempt is already completed. Start a retake to practise again.', 409);
                }

                $snapshot = !empty($attempt['snapshot_data']) ? json_decode((string) $attempt['snapshot_data'], true) : [];
                $question = null;
                foreach (($snapshot['questions'] ?? []) as $q) {
                    if ((int) ($q['id'] ?? 0) === $questionId) {
                        $question = $q;
                        break;
                    }
                }
                if (!$question) {
                    throw new RuntimeException('Question is not part of your current attempt.', 404);
                }

                $validIds = array_map(fn($c) => (string) ($c['id'] ?? ''), (array) ($question['choices'] ?? []));
                if (!in_array($choiceId, $validIds, true)) {
                    throw new InvalidArgumentException('Choice is not part of this question.');
                }

                // 1. Check action_id replay (reject changed payload under same action_id)
                $byAction = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$this->tableEvents} WHERE student_id = %d AND action_id = %s LIMIT 1",
                    $studentId, $actionId
                ), ARRAY_A);
                if ($byAction) {
                    $same = (int) $byAction['checkpoint_id'] === $checkpointId
                        && (int) $byAction['attempt_number'] === $attemptNumber
                        && (int) $byAction['question_id'] === $questionId
                        && $byAction['event_type'] === self::EVENT_FIRST_ANSWER
                        && (string) ($byAction['choice_id'] ?? '') === $choiceId;
                    if (!$same) {
                        throw new RuntimeException('Replay conflict: action_id was already used for a different practice answer.', 409);
                    }
                    RuntimeEngine::commit();
                    return [
                        'replayed'  => true,
                        'choice_id' => (string) $byAction['choice_id'],
                        'event'     => $byAction,
                    ];
                }

                // 2. Check if first_answer already exists for this question in this attempt:
                // return the original authoritative answer without mutating saved_answers.
                $existing = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$this->tableEvents}
                     WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = %d AND question_id = %d AND event_type = %s
                     ORDER BY id ASC LIMIT 1",
                    $studentId, $checkpointId, $attemptNumber, $questionId, self::EVENT_FIRST_ANSWER
                ), ARRAY_A);
                if ($existing) {
                    RuntimeEngine::commit();
                    return [
                        'replayed'  => true,
                        'choice_id' => (string) $existing['choice_id'],
                        'event'     => $existing,
                    ];
                }

                // 3. Insert authoritative first_answer event
                $now = current_time('mysql');
                $eventInsert = [
                    'student_id'       => $studentId,
                    'lesson_id'        => $lessonId,
                    'checkpoint_id'    => $checkpointId,
                    'attempt_number'   => $attemptNumber,
                    'question_id'      => $questionId,
                    'event_type'       => self::EVENT_FIRST_ANSWER,
                    'choice_id'        => $choiceId,
                    'bypassed_attempt' => 0,
                    'action_id'        => $actionId,
                    'created_at'       => $now,
                ];
                if ($this->hasTimeSpentColumn()) {
                    $eventInsert['time_spent_seconds'] = max(0, min(3600, $timeSpentSeconds));
                }
                $ok = $this->wpdb->insert($this->tableEvents, $eventInsert);
                if ($ok === false || (int) $this->wpdb->insert_id <= 0 || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException('Failed to record practice event.', 500);
                }
                $eventId = (int) $this->wpdb->insert_id;

                // 4. Merge answer against freshly locked database state (preserving concurrent answers)
                $currentSaved = !empty($attempt['saved_answers']) ? json_decode((string) $attempt['saved_answers'], true) : [];
                if (!is_array($currentSaved)) {
                    $currentSaved = [];
                }
                $currentSaved[(string) $questionId] = $choiceId;

                $updated = $this->wpdb->update(
                    $this->tableAttempts,
                    [
                        'saved_answers' => wp_json_encode($currentSaved),
                        'updated_at'    => $now,
                    ],
                    [
                        'id'     => (int) $attempt['id'],
                        'status' => 'in_progress',
                    ]
                );
                if ($updated === false || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException('Failed to save working answer progress.', 500);
                }

                $row = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$this->tableEvents} WHERE id = %d", $eventId
                ), ARRAY_A);

                RuntimeEngine::commit();
                return [
                    'replayed'  => false,
                    'choice_id' => $choiceId,
                    'event'     => $row ?: [],
                ];
            } catch (Throwable $e) {
                RuntimeEngine::rollback();
                throw $e;
            }
        });
    }

    /** @return array<int,array> events grouped by question id, ordered by id */
    public function getEventsByQuestion(int $studentId, int $checkpointId, int $attemptNumber): array {
        $prevSuppress = $this->wpdb->suppress_errors(true);
        $this->wpdb->last_error = '';
        try {
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$this->tableEvents}
                 WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = %d ORDER BY id ASC",
                $studentId, $checkpointId, $attemptNumber
            ), ARRAY_A);
            $lastErr = (string) $this->wpdb->last_error;
        } finally {
            $this->wpdb->suppress_errors($prevSuppress);
        }

        if (!is_array($rows) || $lastErr !== '') {
            throw new RuntimeException(
                'Failed to query practice engagement events: ' . ($lastErr !== '' ? $lastErr : 'Database query failed.')
            );
        }

        $grouped = [];
        foreach ($rows as $r) {
            $grouped[(int) $r['question_id']][] = $r;
        }
        return $grouped;
    }

    /**
     * Derive the engagement mode for one question from its events.
     * solution_viewed outranks assisted outranks independent. A question never answered is "unanswered".
     */
    public static function deriveMode(array $events, bool $hasSubmittedAnswer): array {
        $types = array_column($events, 'event_type');
        $hasSolution = in_array(self::EVENT_SOLUTION, $types, true);
        $hasHint     = in_array(self::EVENT_HINT, $types, true);
        $firstAnswer = in_array(self::EVENT_FIRST_ANSWER, $types, true);
        $bypassed    = false;
        foreach ($events as $e) {
            if (!empty($e['bypassed_attempt'])) {
                $bypassed = true;
            }
        }

        if (!$hasSubmittedAnswer && !$firstAnswer) {
            $mode = self::MODE_UNANSWERED;
        } elseif ($hasSolution) {
            $mode = self::MODE_SOLUTION_VIEWED;
        } elseif ($hasHint) {
            $mode = self::MODE_ASSISTED;
        } else {
            $mode = self::MODE_INDEPENDENT;
        }

        return [
            'mode'             => $mode,
            'hint_viewed'      => $hasHint,
            'solution_viewed'  => $hasSolution,
            'attempted_first'  => $firstAnswer && !$bypassed,
            'bypassed_attempt' => $bypassed,
        ];
    }

    /** Live per-question state for an in-progress attempt (used to restore the UI after reload). */
    public function getEngagementState(int $studentId, int $checkpointId, int $attemptNumber): array {
        $grouped = $this->getEventsByQuestion($studentId, $checkpointId, $attemptNumber);
        $state = [];
        foreach ($grouped as $qid => $events) {
            $d = self::deriveMode($events, false);
            $firstChoice = null;
            foreach ($events as $e) {
                if ($e['event_type'] === self::EVENT_FIRST_ANSWER) {
                    $firstChoice = $e['choice_id'];
                    break;
                }
            }
            $state[$qid] = $d + ['first_choice_id' => $firstChoice, 'answer_locked' => $firstChoice !== null];
        }
        return $state;
    }

    /**
     * Evidence summary for a completed attempt.
     * Only "independent" + correct counts as independently solved.
     *
     * @param array $detailedResults  Server-marked results from the completed attempt
     */
    public function buildSummary(int $studentId, int $checkpointId, int $attemptNumber, array $detailedResults): array {
        $grouped = $this->getEventsByQuestion($studentId, $checkpointId, $attemptNumber);
        $perQuestion = [];
        $counts = [
            'independent_correct' => 0, 'independent_incorrect' => 0,
            'assisted_correct' => 0, 'assisted_incorrect' => 0,
            'solution_viewed_correct' => 0, 'solution_viewed_incorrect' => 0,
            'unanswered' => 0,
        ];

        foreach ($detailedResults as $res) {
            $qid = (int) ($res['question_id'] ?? 0);
            if ($qid <= 0) {
                continue;
            }
            $statusNorm = strtolower(trim((string) ($res['status'] ?? '')));
            $answered = empty($res['is_unattempted'])
                && empty($res['is_unanswered'])
                && !in_array($statusNorm, ['unattempted', 'unanswered', 'skipped'], true);
            $d = self::deriveMode($grouped[$qid] ?? [], $answered);
            $correct = !empty($res['is_correct']);

            if ($d['mode'] === self::MODE_UNANSWERED) {
                $counts['unanswered']++;
            } else {
                $counts[$d['mode'] . '_' . ($correct ? 'correct' : 'incorrect')]++;
            }
            $perQuestion[$qid] = [
                'question_id'        => $qid,
                'mode'               => $d['mode'],
                'is_correct'         => $correct,
                'counts_as_independent_solve' => ($d['mode'] === self::MODE_INDEPENDENT && $correct),
                'hint_viewed'        => $d['hint_viewed'],
                'solution_viewed'    => $d['solution_viewed'],
                'attempted_before_assist' => $d['attempted_first'],
            ];
        }

        return [
            'attempt_number'            => $attemptNumber,
            'total_questions'           => count($perQuestion),
            'independently_solved'      => $counts['independent_correct'],
            'counts'                    => $counts,
            'questions'                 => array_values($perQuestion),
            'evidence_note'             => 'Only questions answered correctly with no hint and no solution viewed count as independently solved.',
        ];
    }

    /**
     * Inspects attempt_number = 1 in wp_cnm_checkpoint_attempts (when status = 'completed')
     * and computes buildSummary for Attempt #1 to preserve independent solving evidence across retries.
     */
    public function getFirstIndependentAttemptSummary(int $studentId, int $checkpointId): ?array {
        if ($studentId <= 0 || $checkpointId <= 0) {
            return null;
        }
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->wpdb->prefix}cnm_checkpoint_attempts
             WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = 1 AND status = 'completed'
             LIMIT 1",
            $studentId, $checkpointId
        ), ARRAY_A);
        if (!$row) {
            return null;
        }
        $detailedResults = !empty($row['detailed_results']) ? json_decode($row['detailed_results'], true) : [];
        if (!is_array($detailedResults)) {
            $detailedResults = [];
        }
        $summary = $this->buildSummary($studentId, $checkpointId, 1, $detailedResults);
        $summary['score_percentage'] = (float) ($row['score_percentage'] ?? 0.0);
        $summary['correct_count'] = (int) ($row['correct_count'] ?? 0);
        $summary['total_questions'] = (int) ($row['total_questions'] ?? count($detailedResults));
        $summary['is_independent_first_attempt'] = true;
        $summary['attempted'] = true;
        return $summary;
    }

    // ------------------------------------------------------------------
    // Reassessment of captured mistakes
    // ------------------------------------------------------------------

    /**
     * Create (or keep) the reassessment for a captured mistake. Unique per
     * student + checkpoint + question + version, so retries and re-misses never duplicate it.
     * A previously passed reassessment is never silently reopened here.
     */
    public function ensureReassessment(
        int $studentId,
        int $checkpointId,
        int $lessonId,
        int $questionId,
        int $questionVersion,
        int $sourceAttemptId,
        ?string $reviewItemUid,
        array $questionSnapshot,
        string $dueDate
    ): array {
        return $this->withLock("cnm_reassess_{$studentId}_{$checkpointId}_{$questionId}", function () use (
            $studentId, $checkpointId, $lessonId, $questionId, $questionVersion, $sourceAttemptId, $reviewItemUid, $questionSnapshot, $dueDate
        ) {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableReassess}
                 WHERE student_id = %d AND checkpoint_id = %d AND question_id = %d AND question_version = %d LIMIT 1",
                $studentId, $checkpointId, $questionId, $questionVersion
            ), ARRAY_A);
            if ($row) {
                return ['created' => false, 'reassessment' => $row];
            }

            $frozen = [
                'question_id'       => $questionId,
                'question_text'     => (string) ($questionSnapshot['question_text'] ?? ''),
                'choices'           => $questionSnapshot['choices'] ?? [],
                'correct_choice_id' => (string) ($questionSnapshot['correct_choice_id'] ?? ''),
                'explanation'       => (string) ($questionSnapshot['explanation'] ?? ''),
            ];
            $ok = $this->wpdb->insert($this->tableReassess, [
                'student_id'        => $studentId,
                'checkpoint_id'     => $checkpointId,
                'lesson_id'         => $lessonId,
                'question_id'       => $questionId,
                'question_version'  => $questionVersion,
                'source_attempt_id' => $sourceAttemptId,
                'review_item_uid'   => $reviewItemUid,
                'question_snapshot' => wp_json_encode($frozen),
                'status'            => 'pending',
                'due_date'          => $dueDate,
                'attempt_count'     => 0,
                'created_at'        => current_time('mysql'),
            ]);
            if ($ok === false) {
                throw new RuntimeException('Failed to create reassessment item.');
            }
            $created = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableReassess} WHERE id = %d", (int) $this->wpdb->insert_id
            ), ARRAY_A);
            return ['created' => true, 'reassessment' => $created];
        });
    }

    public function getReassessment(int $id, int $studentId): ?array {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableReassess} WHERE id = %d AND student_id = %d LIMIT 1", $id, $studentId
        ), ARRAY_A);
        return $row ?: null;
    }

    /** Student-safe list: question text and choices only, never the key or solution before answering. */
    public function listReassessmentsForLesson(int $studentId, int $lessonId, ?string $today = null): array {
        $today = $today ?: wp_date('Y-m-d');
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->tableReassess} WHERE student_id = %d AND lesson_id = %d ORDER BY due_date ASC, id ASC",
            $studentId, $lessonId
        ), ARRAY_A) ?: [];

        $out = [];
        foreach ($rows as $r) {
            $snap = json_decode((string) $r['question_snapshot'], true) ?: [];
            $safeChoices = [];
            foreach ((array) ($snap['choices'] ?? []) as $c) {
                $safeChoices[] = ['id' => (string) ($c['id'] ?? ''), 'text' => (string) ($c['text'] ?? '')];
            }
            $out[] = [
                'id'            => (int) $r['id'],
                'question_id'   => (int) $r['question_id'],
                'question_text' => (string) ($snap['question_text'] ?? ''),
                'choices'       => $safeChoices,
                'status'        => (string) $r['status'],
                'due_date'      => (string) $r['due_date'],
                'is_due'        => ($r['due_date'] <= $today),
                'attempt_count' => (int) $r['attempt_count'],
                'passed_at'     => $r['passed_at'],
            ];
        }
        return $out;
    }

    /**
     * Submit a reassessment answer. Always an independent attempt: no hint is offered, and the solution
     * is returned only after the answer is recorded.
     *
     * Honest reassessment policy:
     *  - A wrong answer reveals feedback, preserves the failed attempt, and reschedules due_date forward
     *    using the existing revision reset interval (ReviewQueueRepository::INTERVALS[0] = 1 day), so an
     *    immediate follow-up answer after seeing feedback cannot pass independently (refused 409).
     *  - Attempt insertion and reassessment status/count/due_date update commit atomically inside one
     *    transaction with checked write results; any write failure rolls back cleanly.
     *  - Idempotent by action_id (a lost response can be retried with identical payload).
     *
     * @throws RuntimeException with code 409 for not-due/conflict, 404 for unknown, 500 for DB failure
     */
    public function submitReassessment(int $studentId, int $reassessmentId, string $choiceId, string $actionId, ?string $today = null, string $confidenceLevel = 'unspecified'): array {
        $actionId = trim($actionId);
        $choiceId = trim($choiceId);
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }
        if ($choiceId === '') {
            throw new InvalidArgumentException('A choice is required.');
        }
        if (!in_array($confidenceLevel, ['high', 'medium', 'low', 'unspecified'], true)) {
            $confidenceLevel = 'unspecified';
        }
        $today = $today ?: wp_date('Y-m-d');

        return $this->withLock("cnm_reassess_attempt_{$studentId}_{$reassessmentId}", function () use ($studentId, $reassessmentId, $choiceId, $actionId, $today, $confidenceLevel) {
            RuntimeEngine::beginTransaction();
            try {
                $item = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$this->tableReassess} WHERE id = %d AND student_id = %d LIMIT 1 FOR UPDATE",
                    $reassessmentId,
                    $studentId
                ), ARRAY_A);
                if (!$item) {
                    throw new RuntimeException('Reassessment not found.', 404);
                }

                // Idempotent replay by action_id
                $prior = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$this->tableReassessAttempts} WHERE student_id = %d AND action_id = %s LIMIT 1",
                    $studentId, $actionId
                ), ARRAY_A);
                if ($prior) {
                    if ((int) $prior['reassessment_id'] !== $reassessmentId || (string) $prior['choice_id'] !== $choiceId) {
                        throw new RuntimeException('Replay conflict: action_id was already used for a different reassessment answer.', 409);
                    }
                    RuntimeEngine::commit();
                    return $this->formatReassessmentResult($item, (bool) $prior['is_correct'], $choiceId, true, $today, $confidenceLevel);
                }

                if ($item['status'] === 'passed') {
                    throw new RuntimeException('This reassessment is already passed.', 409);
                }
                if ($item['due_date'] > $today) {
                    $msg = ($item['status'] === 'failed')
                        ? 'Feedback was already revealed for this reassessment. Next independent reassessment opens on ' . $item['due_date'] . ' after revision.'
                        : 'Reassessment is not due until ' . $item['due_date'] . '.';
                    throw new RuntimeException($msg, 409);
                }

                $snap = json_decode((string) $item['question_snapshot'], true) ?: [];
                $validIds = array_map(fn($c) => (string) ($c['id'] ?? ''), (array) ($snap['choices'] ?? []));
                if (!in_array($choiceId, $validIds, true)) {
                    throw new InvalidArgumentException('Choice is not part of this question.');
                }
                $isCorrect = ($choiceId === (string) ($snap['correct_choice_id'] ?? ''));

                $attemptData = [
                    'reassessment_id' => $reassessmentId,
                    'student_id'      => $studentId,
                    'action_id'       => $actionId,
                    'choice_id'       => $choiceId,
                    'is_correct'      => $isCorrect ? 1 : 0,
                    'created_at'      => current_time('mysql'),
                ];
                if ($this->columnExists($this->tableReassessAttempts, 'confidence_level')) {
                    $attemptData['confidence_level'] = $confidenceLevel;
                }
                $ok = $this->wpdb->insert($this->tableReassessAttempts, $attemptData);
                if ($ok === false || (int) $this->wpdb->insert_id <= 0 || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException('Failed to record reassessment answer.', 500);
                }

                $update = [
                    'attempt_count' => (int) $item['attempt_count'] + 1,
                    'status'        => $isCorrect ? 'passed' : 'failed',
                ];
                if ($isCorrect) {
                    $update['passed_at'] = current_time('mysql');
                } else {
                    $intervalDays = ReviewQueueRepository::INTERVALS[0] ?? 1;
                    $tz = new DateTimeZone('Asia/Kolkata');
                    $update['due_date'] = (new DateTimeImmutable($today, $tz))
                        ->modify("+{$intervalDays} days")
                        ->format('Y-m-d');
                }

                $updated = $this->wpdb->update($this->tableReassess, $update, [
                    'id'         => $reassessmentId,
                    'student_id' => $studentId,
                ]);
                if ($updated === false || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException('Failed to update reassessment status.', 500);
                }

                $freshItem = $this->getReassessment($reassessmentId, $studentId);
                if (!$freshItem) {
                    throw new RuntimeException('Failed to reload reassessment state after update.', 500);
                }

                RuntimeEngine::commit();
                if ($isCorrect && class_exists(\CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::class)) {
                    try {
                        $qVer = max(1, (int) ($freshItem['question_version'] ?? 1));
                        \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::recordWinEvent($studentId, [
                            'source_tool'        => 'reinforce',
                            'source_event'       => 'reassessment_passed',
                            'event_key'          => "reassessment_passed_{$studentId}_{$reassessmentId}_v{$qVer}",
                            'win_type'           => 'verification',
                            'category'           => 'ACCURACY',
                            'title'              => 'Passed Independent Reassessment (Question #' . (int) ($freshItem['question_id'] ?? $reassessmentId) . ')',
                            'description'        => 'Independently solved a previously missed checkpoint question on reassessment.',
                            'xp_earned'          => 0,
                            'created_at'         => (string) ($freshItem['passed_at'] ?? current_time('mysql')),
                            'evidence_reference' => 'Reassessment #' . $reassessmentId,
                            'metadata'           => [
                                'reassessment_id'   => $reassessmentId,
                                'checkpoint_id'     => (int) ($freshItem['checkpoint_id'] ?? 0),
                                'question_id'       => (int) ($freshItem['question_id'] ?? 0),
                                'question_version'  => $qVer,
                                'source_attempt_id' => (int) ($freshItem['source_attempt_id'] ?? 0),
                                'study_date'        => $today,
                            ],
                        ]);
                    } catch (\Throwable $winEx) {
                        // Non-fatal
                    }
                }
                return $this->formatReassessmentResult($freshItem, $isCorrect, $choiceId, false, $today, $confidenceLevel);
            } catch (Throwable $e) {
                RuntimeEngine::rollback();
                throw $e;
            }
        });
    }

    protected function columnExists(string $table, string $column): bool {
        static $cache = [];
        $key = "{$table}.{$column}";
        if (!isset($cache[$key])) {
            $col = $this->wpdb->get_var($this->wpdb->prepare("SHOW COLUMNS FROM `{$table}` LIKE %s", $column));
            $cache[$key] = !empty($col);
        }
        return $cache[$key];
    }

    protected function formatReassessmentResult(array $item, bool $isCorrect, string $choiceId, bool $replayed, ?string $today = null, string $confidenceLevel = 'unspecified'): array {
        $today = $today ?: wp_date('Y-m-d');
        $snap = json_decode((string) $item['question_snapshot'], true) ?: [];
        $dueDate = (string) ($item['due_date'] ?? '');
        return [
            'success'           => true,
            'idempotent_replay' => $replayed,
            'reassessment_id'   => (int) $item['id'],
            'question_id'       => (int) $item['question_id'],
            'mode'              => self::MODE_INDEPENDENT,
            'is_correct'        => $isCorrect,
            'confidence_level'  => $confidenceLevel,
            'status'            => (string) $item['status'],
            'due_date'          => $dueDate,
            'is_due'            => ($dueDate !== '' && $dueDate <= $today),
            'attempt_count'     => (int) $item['attempt_count'],
            'your_choice_id'    => $choiceId,
            // Feedback is revealed only after the answer is recorded.
            'correct_choice_id' => (string) ($snap['correct_choice_id'] ?? ''),
            'explanation'       => (string) ($snap['explanation'] ?? ''),
        ];
    }
}
