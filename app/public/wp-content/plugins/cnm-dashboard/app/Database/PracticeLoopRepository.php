<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use InvalidArgumentException;
use RuntimeException;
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

    public function __construct(?wpdb $wpdb = null) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->tableEvents           = $this->wpdb->prefix . 'cnm_practice_events';
        $this->tableReassess         = $this->wpdb->prefix . 'cnm_practice_reassessments';
        $this->tableReassessAttempts = $this->wpdb->prefix . 'cnm_practice_reassessment_attempts';
    }

    protected function withLock(string $key, callable $callback, int $timeout = 5) {
        $acquired = $this->wpdb->get_var($this->wpdb->prepare('SELECT GET_LOCK(%s, %d)', $key, $timeout));
        if ((int) $acquired !== 1) {
            throw new RuntimeException('Practice loop is busy. Please retry.');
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
     * - Same action_id replayed: returns the original event (replayed = true).
     * - Same action_id reused for a different scope/type: rejected.
     * - first_answer / hint_viewed / solution_viewed are each recorded once per attempt+question;
     *   a repeat under a new action_id returns the existing event.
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

        return $this->withLock("cnm_practice_{$studentId}_{$checkpointId}", function () use (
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
                    && $byAction['event_type'] === $eventType;
                if (!$same) {
                    throw new RuntimeException('Replay conflict: action_id was already used for a different practice event.');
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
            if ($ok === false) {
                throw new RuntimeException('Failed to record practice event.');
            }
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableEvents} WHERE id = %d", (int) $this->wpdb->insert_id
            ), ARRAY_A);
            return ['replayed' => false, 'event' => $row];
        });
    }

    /** @return array<int,array> events grouped by question id, ordered by id */
    public function getEventsByQuestion(int $studentId, int $checkpointId, int $attemptNumber): array {
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->tableEvents}
             WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = %d ORDER BY id ASC",
            $studentId, $checkpointId, $attemptNumber
        ), ARRAY_A) ?: [];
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
            $answered = empty($res['is_unattempted']);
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
     * Submit a reassessment answer. Always an independent attempt: no hint is offered, the solution
     * is returned only after the answer. Idempotent by action_id (a lost response can be retried).
     *
     * @throws RuntimeException with code 409 for not-due, 404 for unknown
     */
    public function submitReassessment(int $studentId, int $reassessmentId, string $choiceId, string $actionId, ?string $today = null): array {
        $actionId = trim($actionId);
        $choiceId = trim($choiceId);
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }
        if ($choiceId === '') {
            throw new InvalidArgumentException('A choice is required.');
        }
        $today = $today ?: wp_date('Y-m-d');

        return $this->withLock("cnm_reassess_attempt_{$studentId}_{$reassessmentId}", function () use ($studentId, $reassessmentId, $choiceId, $actionId, $today) {
            $item = $this->getReassessment($reassessmentId, $studentId);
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
                return $this->formatReassessmentResult($item, (bool) $prior['is_correct'], $choiceId, true);
            }

            if ($item['status'] === 'passed') {
                throw new RuntimeException('This reassessment is already passed.', 409);
            }
            if ($item['due_date'] > $today) {
                throw new RuntimeException('Reassessment is not due until ' . $item['due_date'] . '.', 409);
            }

            $snap = json_decode((string) $item['question_snapshot'], true) ?: [];
            $validIds = array_map(fn($c) => (string) ($c['id'] ?? ''), (array) ($snap['choices'] ?? []));
            if (!in_array($choiceId, $validIds, true)) {
                throw new InvalidArgumentException('Choice is not part of this question.');
            }
            $isCorrect = ($choiceId === (string) ($snap['correct_choice_id'] ?? ''));

            $ok = $this->wpdb->insert($this->tableReassessAttempts, [
                'reassessment_id' => $reassessmentId,
                'student_id'      => $studentId,
                'action_id'       => $actionId,
                'choice_id'       => $choiceId,
                'is_correct'      => $isCorrect ? 1 : 0,
                'created_at'      => current_time('mysql'),
            ]);
            if ($ok === false) {
                throw new RuntimeException('Failed to record reassessment answer.');
            }

            $update = [
                'attempt_count' => (int) $item['attempt_count'] + 1,
                'status'        => $isCorrect ? 'passed' : 'failed',
            ];
            if ($isCorrect) {
                $update['passed_at'] = current_time('mysql');
            }
            $this->wpdb->update($this->tableReassess, $update, ['id' => $reassessmentId]);
            $item = $this->getReassessment($reassessmentId, $studentId);

            return $this->formatReassessmentResult($item, $isCorrect, $choiceId, false);
        });
    }

    protected function formatReassessmentResult(array $item, bool $isCorrect, string $choiceId, bool $replayed): array {
        $snap = json_decode((string) $item['question_snapshot'], true) ?: [];
        return [
            'success'           => true,
            'idempotent_replay' => $replayed,
            'reassessment_id'   => (int) $item['id'],
            'question_id'       => (int) $item['question_id'],
            'mode'              => self::MODE_INDEPENDENT,
            'is_correct'        => $isCorrect,
            'status'            => (string) $item['status'],
            'attempt_count'     => (int) $item['attempt_count'],
            'your_choice_id'    => $choiceId,
            // Feedback is revealed only after the answer is recorded.
            'correct_choice_id' => (string) ($snap['correct_choice_id'] ?? ''),
            'explanation'       => (string) ($snap['explanation'] ?? ''),
        ];
    }
}
