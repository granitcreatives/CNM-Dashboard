<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Reinforce;

use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * REINFORCE Drill Repository (Slice 4: timed drills + mistake/reassessment queue)
 *
 * Persists server-timed sectional/speed drills in wp_cnm_reinforce_drills.
 * - Zero DDL: fails closed (HTTP 503) if the programme-spine table is missing.
 * - Server is the only clock: started_at (UTC) + duration_seconds decide remaining time and expiry.
 * - Idempotent writes: every mutation carries an action_id bound to a payload hash in action_ledger_json;
 *   replay is evaluated BEFORE any mutation (same hash => replay, different hash => 409).
 * - Immutable original attempt: results_json is written exactly once (conditional UPDATE on status).
 *   The assisted feedback view is a separate read that never touches results_json/score columns.
 * - Mistakes are scheduled into the canonical practice reassessment queue; no mission is ever auto-completed.
 */
class ReinforceDrillRepository {
    public const TYPE_SECTIONAL = 'sectional';
    public const TYPE_SPEED     = 'speed';

    public const MARK_CORRECT     = 4;
    public const MARK_INCORRECT   = -1;
    public const MARK_UNATTEMPTED = 0;

    protected wpdb $wpdb;
    protected string $table;
    protected CourseRepository $courseRepo;
    protected CheckpointRepository $checkpointRepo;
    protected PracticeLoopRepository $loopRepo;

    public function __construct(?wpdb $wpdb = null) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->table = $this->wpdb->prefix . 'cnm_reinforce_drills';
        $this->courseRepo = function_exists('cnm_app')
            ? cnm_app(CourseRepository::class)
            : new CourseRepository(new EntitlementRepository(), $this->wpdb);
        $this->checkpointRepo = function_exists('cnm_app')
            ? cnm_app(CheckpointRepository::class)
            : new CheckpointRepository($this->courseRepo, null, null, null, $this->wpdb);
        $this->loopRepo = function_exists('cnm_app')
            ? cnm_app(PracticeLoopRepository::class)
            : new PracticeLoopRepository($this->wpdb);
    }

    // ------------------------------------------------------------------
    // Infrastructure helpers
    // ------------------------------------------------------------------

    /** Fail closed when the schema is not installed (no constructor DDL). */
    public function assertSchema(): void {
        $found = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $this->table));
        if ($found !== $this->table) {
            throw new RuntimeException('REINFORCE drills are unavailable: schema is not installed.', 503);
        }
    }

    protected function withLock(string $key, callable $cb, int $timeout = 5) {
        $got = $this->wpdb->get_var($this->wpdb->prepare('SELECT GET_LOCK(%s, %d)', $key, $timeout));
        if ((int) $got !== 1) {
            throw new RuntimeException('Drill is busy. Please retry.', 409);
        }
        try {
            return $cb();
        } finally {
            $this->wpdb->query($this->wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
        }
    }

    protected function now(): int {
        return time();
    }

    protected function utc(int $ts): string {
        return gmdate('Y-m-d H:i:s', $ts);
    }

    protected function ts(?string $utc): int {
        if (empty($utc)) {
            return 0;
        }
        $t = strtotime($utc . ' UTC');
        return $t === false ? 0 : (int) $t;
    }

    public static function canonical($value) {
        if (is_array($value)) {
            $isList = array_keys($value) === range(0, count($value) - 1);
            if (!$isList) {
                ksort($value);
            }
            foreach ($value as $k => $v) {
                $value[$k] = self::canonical($v);
            }
        }
        return $value;
    }

    public static function payloadHash(string $op, array $payload): string {
        return hash('sha256', $op . '|' . wp_json_encode(self::canonical($payload)));
    }

    protected function ledger(array $row): array {
        $l = json_decode((string) ($row['action_ledger_json'] ?? ''), true);
        return is_array($l) ? $l : [];
    }

    /** @return array|null ledger entry for the action_id */
    protected function findLedger(array $row, string $actionId): ?array {
        foreach ($this->ledger($row) as $entry) {
            if (($entry['action_id'] ?? '') === $actionId) {
                return $entry;
            }
        }
        return null;
    }

    protected function validateActionId(string $actionId): string {
        $actionId = trim($actionId);
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }
        return $actionId;
    }

    public function durationFor(string $type, int $questionCount): int {
        if ($type === self::TYPE_SPEED) {
            return max(60, $questionCount * 45);
        }
        return min(3600, max(300, $questionCount * 120));
    }

    // ------------------------------------------------------------------
    // Reads
    // ------------------------------------------------------------------

    public function getRowByUid(string $uid, int $studentId): ?array {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE drill_uid = %s AND student_id = %d LIMIT 1",
            $uid,
            $studentId
        ), ARRAY_A);
        return $row ?: null;
    }

    public function listForStudent(int $studentId, int $limit = 20): array {
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE student_id = %d ORDER BY id DESC LIMIT %d",
            $studentId,
            $limit
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }

    public function findActiveForLesson(int $studentId, int $lessonId): ?array {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE student_id = %d AND lesson_id = %d AND status = 'in_progress' ORDER BY id DESC LIMIT 1",
            $studentId,
            $lessonId
        ), ARRAY_A);
        return $row ?: null;
    }

    public function remainingSeconds(array $row): int {
        if (($row['status'] ?? '') !== 'in_progress') {
            return 0;
        }
        $elapsed = max(0, $this->now() - $this->ts($row['started_at'] ?? null));
        return max(0, (int) $row['duration_seconds'] - $elapsed);
    }

    /**
     * Student-safe projection. Never contains correct_choice_id / explanation / ledger.
     * Parent viewers get a summary only (no question text, no answers, no action ids).
     */
    public function present(array $row, bool $isParentView = false): array {
        $status = (string) $row['status'];
        $summary = [
            'drill_uid'        => (string) $row['drill_uid'],
            'lesson_id'        => (int) $row['lesson_id'],
            'title'            => (string) $row['title'],
            'drill_type'       => (string) $row['drill_type'],
            'subject_key'      => (string) $row['subject_key'],
            'status'           => $status,
            'duration_seconds' => (int) $row['duration_seconds'],
            'remaining_seconds'=> $this->remainingSeconds($row),
            'elapsed_seconds'  => (int) $row['elapsed_seconds'],
            'version'          => (int) $row['version'],
            'started_at'       => $row['started_at'],
            'completed_at'     => $row['completed_at'],
            'marking_rules'    => json_decode((string) $row['marking_rules_json'], true) ?: [],
            'question_count'   => count(json_decode((string) $row['questions_snapshot_json'], true) ?: []),
        ];
        if ($status !== 'in_progress') {
            $summary['score_obtained']   = (float) $row['score_obtained'];
            $summary['max_score']        = (float) $row['max_score'];
            $summary['correct_count']    = (int) $row['correct_count'];
            $summary['incorrect_count']  = (int) $row['incorrect_count'];
            $summary['unanswered_count'] = (int) $row['unanswered_count'];
            $summary['timed_out']        = ($status === 'expired');
        }
        if ($isParentView) {
            $summary['read_only'] = true;
            return $summary;
        }

        $snapshot = json_decode((string) $row['questions_snapshot_json'], true) ?: [];
        $answers  = json_decode((string) $row['answers_json'], true) ?: [];
        $questions = [];
        foreach ($snapshot as $q) {
            $qid = (int) $q['id'];
            $questions[] = [
                'id'          => $qid,
                'question_text' => (string) $q['question_text'],
                'choices'     => array_map(fn($c) => ['id' => (string) $c['id'], 'text' => (string) $c['text']], (array) $q['choices']),
                'selected_choice_id' => isset($answers[(string) $qid]['choice_id']) ? (string) $answers[(string) $qid]['choice_id'] : null,
            ];
        }
        $summary['questions'] = $questions;
        if ($status !== 'in_progress') {
            $summary['original_results'] = json_decode((string) $row['results_json'], true) ?: [];
        }
        return $summary;
    }

    // ------------------------------------------------------------------
    // Writes
    // ------------------------------------------------------------------

    /**
     * Start (or resume) a drill. Replay-safe:
     *  - same action_id + same payload => returns the same drill (idempotent_replay)
     *  - same action_id + different payload => 409
     *  - another new action_id while an in-progress drill exists for the lesson => resumes it (no second clock)
     */
    public function start(int $studentId, int $lessonId, string $type, string $actionId, bool $fixture = false): array {
        $this->assertSchema();
        $actionId = $this->validateActionId($actionId);
        if (!in_array($type, [self::TYPE_SECTIONAL, self::TYPE_SPEED], true)) {
            throw new InvalidArgumentException('drill_type must be sectional or speed.');
        }
        $hash = self::payloadHash('start', ['lesson_id' => $lessonId, 'drill_type' => $type]);
        $uid  = 'drl_' . substr(hash('sha256', $studentId . '|' . $actionId), 0, 32);

        return $this->withLock('cnm_rf_drill_start_' . $studentId . '_' . $lessonId, function () use ($studentId, $lessonId, $type, $actionId, $hash, $uid, $fixture) {
            // 1. Replay check BEFORE any mutation
            $byUid = $this->getRowByUid($uid, $studentId);
            if ($byUid) {
                $entry = $this->findLedger($byUid, $actionId);
                if ($entry && ($entry['hash'] ?? '') !== $hash) {
                    throw new RuntimeException('Replay conflict: action_id was already used for a different drill start.', 409);
                }
                $byUid = $this->settleLocked($byUid);
                return ['drill' => $byUid, 'created' => false, 'resumed' => false, 'idempotent_replay' => true];
            }

            // 2. Resume an existing active drill for this lesson (single server clock)
            $active = $this->findActiveForLesson($studentId, $lessonId);
            if ($active) {
                $active = $this->settleLocked($active);
                if ($active['status'] === 'in_progress') {
                    return ['drill' => $active, 'created' => false, 'resumed' => true, 'idempotent_replay' => false];
                }
            }

            // 3. Snapshot published questions (frozen for the drill lifetime)
            $checkpoint = $this->checkpointRepo->getCheckpointByLesson($lessonId, true);
            if (!$checkpoint) {
                throw new RuntimeException('No published practice checkpoint exists for this lesson.', 404);
            }
            $checkpointId = (int) $checkpoint['id'];
            $questions = $this->checkpointRepo->getQuestions($checkpointId, (int) ($checkpoint['version'] ?? 1));
            if (empty($questions)) {
                throw new RuntimeException('This practice set has no questions.', 404);
            }
            $snapshot = [];
            foreach ($questions as $q) {
                $choices = $q['choices'] ?? [];
                if (is_string($choices)) {
                    $choices = json_decode($choices, true) ?: [];
                }
                $snapshot[] = [
                    'id'                => (int) $q['id'],
                    'question_version'  => (int) ($q['question_version'] ?? 1),
                    'question_text'     => (string) $q['question_text'],
                    'choices'           => array_values(array_map(fn($c) => ['id' => (string) $c['id'], 'text' => (string) $c['text']], (array) $choices)),
                    'correct_choice_id' => (string) $q['correct_choice_id'],
                    'explanation'       => (string) ($q['explanation'] ?? ''),
                ];
            }

            $lesson = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT l.id, l.course_id, l.title, c.product_code FROM {$this->wpdb->prefix}cnm_course_lessons l
                 INNER JOIN {$this->wpdb->prefix}cnm_courses c ON c.id = l.course_id
                 WHERE l.id = %d AND l.status = 'published' AND c.status = 'published'" . \CNM\Dashboard\Database\CourseRepository::studentVisibleCourseSqlFilter('c') . " LIMIT 1",
                $lessonId
            ), ARRAY_A);
            if (!$lesson || strtolower((string) $lesson['product_code']) !== 'reinforce') {
                throw new RuntimeException('Drills are only available for published REINFORCE practice sets.', 404);
            }

            $meta = $this->courseRepo->getLessonMeta($lessonId);
            $topicId = !empty($meta['topic_id']) ? (int) $meta['topic_id'] : null;
            $subId   = !empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : null;
            $tax = $this->courseRepo->resolveAcademicTaxonomy($subId, $topicId, !empty($meta['subject_id']) ? (int) $meta['subject_id'] : null);
            $subjectKey = !empty($tax['subject_name']) ? sanitize_key((string) $tax['subject_name']) : '';

            $duration = $this->durationFor($type, count($snapshot));
            $now = $this->now();
            $rules = ['correct' => self::MARK_CORRECT, 'incorrect' => self::MARK_INCORRECT, 'unattempted' => self::MARK_UNATTEMPTED];
            $ledger = [['action_id' => $actionId, 'type' => 'start', 'hash' => $hash, 'at' => $this->utc($now)]];

            $ok = $this->wpdb->insert($this->table, [
                'drill_uid'               => $uid,
                'student_id'              => $studentId,
                'course_id'               => (int) $lesson['course_id'],
                'lesson_id'               => $lessonId,
                'checkpoint_id'           => $checkpointId,
                'drill_type'              => $type,
                'title'                   => (string) $lesson['title'],
                'subject_key'             => $subjectKey,
                'topic_id'                => $topicId,
                'sub_topic_id'            => $subId,
                'duration_seconds'        => $duration,
                'elapsed_seconds'         => 0,
                'status'                  => 'in_progress',
                'marking_rules_json'      => wp_json_encode($rules),
                'questions_snapshot_json' => wp_json_encode($snapshot),
                'answers_json'            => wp_json_encode(new \stdClass()),
                'max_score'               => count($snapshot) * self::MARK_CORRECT,
                'version'                 => 1,
                'action_id'               => $actionId,
                'action_ledger_json'      => wp_json_encode($ledger),
                'started_at'              => $this->utc($now),
                'is_test_fixture'         => $fixture ? 1 : 0,
            ]);
            if ($ok === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to start drill.', 500);
            }
            return ['drill' => $this->getRowByUid($uid, $studentId), 'created' => true, 'resumed' => false, 'idempotent_replay' => false];
        });
    }

    /** Load + auto-finalize on timeout (callable from reads). */
    public function load(string $uid, int $studentId): ?array {
        $this->assertSchema();
        $row = $this->getRowByUid($uid, $studentId);
        if (!$row) {
            return null;
        }
        if ($row['status'] === 'in_progress' && $this->remainingSeconds($row) <= 0) {
            return $this->withLock('cnm_rf_drill_' . md5($uid), function () use ($uid, $studentId) {
                $fresh = $this->getRowByUid($uid, $studentId);
                return $fresh ? $this->settleLocked($fresh) : null;
            });
        }
        return $row;
    }

    /** Must be called inside the drill lock. Finalizes expired in-progress drills. */
    protected function settleLocked(array $row): array {
        if ($row['status'] === 'in_progress' && $this->remainingSeconds($row) <= 0) {
            return $this->finalize($row, 'expired', 'system_timeout_' . $row['drill_uid']);
        }
        return $row;
    }

    public function saveAnswer(string $uid, int $studentId, int $questionId, string $choiceId, string $actionId, ?int $expectedVersion): array {
        $this->assertSchema();
        $actionId = $this->validateActionId($actionId);
        $choiceId = trim($choiceId);
        if ($questionId <= 0 || $choiceId === '') {
            throw new InvalidArgumentException('question_id and choice_id are required.');
        }
        $hash = self::payloadHash('answer', ['uid' => $uid, 'question_id' => $questionId, 'choice_id' => $choiceId]);

        return $this->withLock('cnm_rf_drill_' . md5($uid), function () use ($uid, $studentId, $questionId, $choiceId, $actionId, $hash, $expectedVersion) {
            $row = $this->getRowByUid($uid, $studentId);
            if (!$row) {
                throw new RuntimeException('Drill not found.', 404);
            }
            // Replay before mutation
            $entry = $this->findLedger($row, $actionId);
            if ($entry) {
                if (($entry['hash'] ?? '') !== $hash) {
                    throw new RuntimeException('Replay conflict: action_id was already used for a different drill answer.', 409);
                }
                return ['drill' => $this->settleLocked($row), 'idempotent_replay' => true];
            }
            $row = $this->settleLocked($row);
            if ($row['status'] !== 'in_progress') {
                throw new RuntimeException('Drill time is over; answers are locked.', 409);
            }
            if ($expectedVersion !== null && $expectedVersion !== (int) $row['version']) {
                throw new RuntimeException('stale_drill: this drill changed in another tab. Reload to continue.', 409);
            }
            $snapshot = json_decode((string) $row['questions_snapshot_json'], true) ?: [];
            $valid = null;
            foreach ($snapshot as $q) {
                if ((int) $q['id'] === $questionId) {
                    $valid = array_map(fn($c) => (string) $c['id'], $q['choices']);
                    break;
                }
            }
            if ($valid === null) {
                throw new RuntimeException('Question is not part of this drill.', 404);
            }
            if (!in_array($choiceId, $valid, true)) {
                throw new InvalidArgumentException('Choice is not part of this question.');
            }
            $answers = json_decode((string) $row['answers_json'], true);
            $answers = is_array($answers) ? $answers : [];
            $answers[(string) $questionId] = ['choice_id' => $choiceId, 'at' => $this->utc($this->now())];
            $ledger = $this->ledger($row);
            $ledger[] = ['action_id' => $actionId, 'type' => 'answer', 'hash' => $hash, 'at' => $this->utc($this->now())];
            $elapsed = min((int) $row['duration_seconds'], max(0, $this->now() - $this->ts($row['started_at'])));

            $affected = $this->wpdb->query($this->wpdb->prepare(
                "UPDATE {$this->table} SET answers_json = %s, action_ledger_json = %s, elapsed_seconds = %d, version = version + 1
                 WHERE id = %d AND status = 'in_progress' AND version = %d",
                wp_json_encode($answers),
                wp_json_encode($ledger),
                $elapsed,
                (int) $row['id'],
                (int) $row['version']
            ));
            if ($affected !== 1) {
                throw new RuntimeException('stale_drill: this drill changed in another tab. Reload to continue.', 409);
            }
            return ['drill' => $this->getRowByUid($uid, $studentId), 'idempotent_replay' => false];
        });
    }

    public function submit(string $uid, int $studentId, string $actionId): array {
        $this->assertSchema();
        $actionId = $this->validateActionId($actionId);
        $hash = self::payloadHash('submit', ['uid' => $uid]);

        return $this->withLock('cnm_rf_drill_' . md5($uid), function () use ($uid, $studentId, $actionId, $hash) {
            $row = $this->getRowByUid($uid, $studentId);
            if (!$row) {
                throw new RuntimeException('Drill not found.', 404);
            }
            $entry = $this->findLedger($row, $actionId);
            if ($entry) {
                if (($entry['hash'] ?? '') !== $hash) {
                    throw new RuntimeException('Replay conflict: action_id was already used for a different drill action.', 409);
                }
                return ['drill' => $row, 'idempotent_replay' => true];
            }
            $row = $this->settleLocked($row);
            if ($row['status'] !== 'in_progress') {
                // Already finalized (manual or timeout): the original attempt is immutable.
                return ['drill' => $row, 'idempotent_replay' => true];
            }
            return ['drill' => $this->finalize($row, 'completed', $actionId, $hash), 'idempotent_replay' => false];
        });
    }

    /** Mark the drill once, freeze results, schedule mistakes. Caller holds the lock. */
    protected function finalize(array $row, string $finalStatus, string $actionId, ?string $hash = null): array {
        $snapshot = json_decode((string) $row['questions_snapshot_json'], true) ?: [];
        $answers  = json_decode((string) $row['answers_json'], true) ?: [];
        $results = [];
        $correct = $incorrect = $unanswered = 0;
        $score = 0;
        foreach ($snapshot as $q) {
            $qid = (int) $q['id'];
            $sel = isset($answers[(string) $qid]['choice_id']) ? (string) $answers[(string) $qid]['choice_id'] : null;
            if ($sel === null) {
                $status = 'unanswered';
                $marks = self::MARK_UNATTEMPTED;
                $unanswered++;
            } elseif ($sel === (string) $q['correct_choice_id']) {
                $status = 'correct';
                $marks = self::MARK_CORRECT;
                $correct++;
            } else {
                $status = 'incorrect';
                $marks = self::MARK_INCORRECT;
                $incorrect++;
            }
            $score += $marks;
            $results[] = [
                'question_id'        => $qid,
                'question_text'      => (string) $q['question_text'],
                'selected_choice_id' => $sel,
                'status'             => $status,
                'is_correct'         => $status === 'correct',
                'marks'              => $marks,
                'engagement_mode'    => 'independent_timed',
            ];
        }
        $now = $this->now();
        $elapsed = min((int) $row['duration_seconds'], max(0, $now - $this->ts($row['started_at'])));
        $ledger = $this->ledger($row);
        $ledger[] = ['action_id' => $actionId, 'type' => $finalStatus === 'expired' ? 'timeout' : 'submit', 'hash' => $hash ?? '', 'at' => $this->utc($now)];
        $frozen = [
            'original_attempt' => true,
            'timed_out'        => $finalStatus === 'expired',
            'questions'        => $results,
        ];

        $affected = $this->wpdb->query($this->wpdb->prepare(
            "UPDATE {$this->table}
             SET status = %s, results_json = %s, score_obtained = %f, correct_count = %d, incorrect_count = %d,
                 unanswered_count = %d, elapsed_seconds = %d, completed_at = %s, action_ledger_json = %s, version = version + 1
             WHERE id = %d AND status = 'in_progress'",
            $finalStatus,
            wp_json_encode($frozen),
            $score,
            $correct,
            $incorrect,
            $unanswered,
            $elapsed,
            $this->utc($now),
            wp_json_encode($ledger),
            (int) $row['id']
        ));
        if ($affected === false || !empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to finalize drill.', 500);
        }

        $fresh = $this->getRowByUid((string) $row['drill_uid'], (int) $row['student_id']) ?: $row;
        if ($affected === 1) {
            $this->scheduleMistakes($fresh, $snapshot, $results);
        }
        return $fresh;
    }

    /** Wire mistakes into the canonical reassessment queue. Never touches missions. */
    protected function scheduleMistakes(array $row, array $snapshot, array $results): array {
        $bySnap = [];
        foreach ($snapshot as $q) {
            $bySnap[(int) $q['id']] = $q;
        }
        $due = wp_date('Y-m-d', current_time('timestamp') + DAY_IN_SECONDS);
        $out = [];
        foreach ($results as $r) {
            if ($r['status'] !== 'incorrect') {
                continue;
            }
            $q = $bySnap[(int) $r['question_id']] ?? null;
            if (!$q) {
                continue;
            }
            try {
                $res = $this->loopRepo->ensureReassessment(
                    (int) $row['student_id'],
                    (int) $row['checkpoint_id'],
                    (int) $row['lesson_id'],
                    (int) $q['id'],
                    (int) ($q['question_version'] ?? 1),
                    0,
                    'drill:' . $row['drill_uid'],
                    $q,
                    $due
                );
                $out[] = ['question_id' => (int) $q['id'], 'reassessment_id' => (int) ($res['reassessment']['id'] ?? 0), 'created' => (bool) $res['created']];

                // Connected Learning Loop: auto-queue missed drill questions as active-recall flashcards
                try {
                    $rqRepo = function_exists('cnm_app')
                        ? cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class)
                        : new \CNM\Dashboard\Database\ReviewQueueRepository();
                    $qPrompt = trim(wp_strip_all_tags((string) ($q['question_text'] ?? ($q['stem'] ?? 'Drill Question #' . (int) $q['id']))));
                    $qSolution = trim(wp_strip_all_tags((string) ($q['explanation'] ?? ($q['solution_text'] ?? 'Review the drill solution and re-solve step by step.'))));
                    $rqRepo->autoQueueMistakeFlashcard((int) $row['student_id'], [
                        'concept_title'  => mb_substr($qPrompt !== '' ? $qPrompt : ('Drill Q#' . (int) $q['id']), 0, 120),
                        'subject'        => !empty($row['subject']) ? ucfirst((string) $row['subject']) : 'General',
                        'chapter_link'   => (string) ($row['chapter_title'] ?? ('lesson:' . (int) $row['lesson_id'])),
                        'recall_prompt'  => $qPrompt,
                        'short_note'     => $qSolution,
                        'source_key'     => 'drill:' . $row['drill_uid'] . ':q' . (int) $q['id'],
                        'card_type'      => 'mistake_flashcard',
                    ]);
                } catch (Throwable $flashEx) {
                    error_log('[REINFORCE Drill] flashcard auto-queue failed: ' . $flashEx->getMessage());
                }
            } catch (Throwable $e) {
                error_log('[REINFORCE Drill] reassessment scheduling failed: ' . $e->getMessage());
            }
        }
        return $out;
    }

    /** Reassessments created for a drill's mistakes (for the results view). */
    public function mistakesForDrill(array $row): array {
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id, question_id, status, due_date FROM {$this->wpdb->prefix}cnm_practice_reassessments
             WHERE student_id = %d AND review_item_uid = %s ORDER BY id ASC",
            (int) $row['student_id'],
            'drill:' . $row['drill_uid']
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }

    /**
     * Assisted feedback view: correct answers + explanations for a FINISHED drill.
     * Separate from the immutable original attempt; recorded once in the ledger, never alters results/score.
     */
    public function assistedFeedback(string $uid, int $studentId): array {
        $this->assertSchema();
        return $this->withLock('cnm_rf_drill_' . md5($uid), function () use ($uid, $studentId) {
            $row = $this->getRowByUid($uid, $studentId);
            if (!$row) {
                throw new RuntimeException('Drill not found.', 404);
            }
            $row = $this->settleLocked($row);
            if ($row['status'] === 'in_progress') {
                throw new RuntimeException('Feedback is available only after the drill is finished.', 409);
            }
            $snapshot = json_decode((string) $row['questions_snapshot_json'], true) ?: [];
            $original = json_decode((string) $row['results_json'], true) ?: [];
            $selected = [];
            foreach (($original['questions'] ?? []) as $r) {
                $selected[(int) $r['question_id']] = $r;
            }
            $items = [];
            foreach ($snapshot as $q) {
                $qid = (int) $q['id'];
                $items[] = [
                    'question_id'        => $qid,
                    'question_text'      => (string) $q['question_text'],
                    'choices'            => $q['choices'],
                    'selected_choice_id' => $selected[$qid]['selected_choice_id'] ?? null,
                    'original_status'    => $selected[$qid]['status'] ?? 'unanswered',
                    'correct_choice_id'  => (string) $q['correct_choice_id'],
                    'explanation'        => (string) $q['explanation'],
                ];
            }
            $ledger = $this->ledger($row);
            $seen = false;
            foreach ($ledger as $e) {
                if (($e['type'] ?? '') === 'review_viewed') {
                    $seen = true;
                    break;
                }
            }
            if (!$seen) {
                $ledger[] = ['action_id' => 'review_' . $row['drill_uid'], 'type' => 'review_viewed', 'hash' => '', 'at' => $this->utc($this->now())];
                // Only the ledger changes: results_json / score / counts stay untouched.
                $this->wpdb->query($this->wpdb->prepare(
                    "UPDATE {$this->table} SET action_ledger_json = %s WHERE id = %d AND status <> 'in_progress'",
                    wp_json_encode($ledger),
                    (int) $row['id']
                ));
            }
            return [
                'view_mode'               => 'assisted_feedback',
                'counts_as_independent'   => false,
                'original_attempt_locked' => true,
                'score_obtained'          => (float) $row['score_obtained'],
                'max_score'               => (float) $row['max_score'],
                'items'                   => $items,
            ];
        });
    }

    // ------------------------------------------------------------------
    // Mistake / reassessment queue (reads)
    // ------------------------------------------------------------------

    /**
     * Student queue. Student view: safe question text/choices only (never the key).
     * Parent view: aggregate counts and due dates only.
     */
    public function reassessmentQueue(int $studentId, bool $isParentView = false): array {
        $p = $this->wpdb->prefix;
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT r.*, l.title AS lesson_title
             FROM {$p}cnm_practice_reassessments r
             INNER JOIN {$p}cnm_course_lessons l ON l.id = r.lesson_id
             INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
             WHERE r.student_id = %d AND LOWER(c.product_code) = 'reinforce' AND COALESCE(c.is_test_fixture, 0) = 0
             ORDER BY r.due_date ASC, r.id ASC",
            $studentId
        ), ARRAY_A);
        $rows = is_array($rows) ? $rows : [];
        $today = wp_date('Y-m-d');
        $counts = ['pending' => 0, 'failed' => 0, 'passed' => 0, 'due_now' => 0];
        $items = [];
        foreach ($rows as $r) {
            $st = (string) $r['status'];
            if (isset($counts[$st])) {
                $counts[$st]++;
            }
            $isDue = ($st !== 'passed' && (string) $r['due_date'] <= $today);
            if ($isDue) {
                $counts['due_now']++;
            }
            if ($isParentView) {
                continue;
            }
            $snap = json_decode((string) $r['question_snapshot'], true) ?: [];
            $items[] = [
                'id'            => (int) $r['id'],
                'lesson_id'     => (int) $r['lesson_id'],
                'lesson_title'  => (string) $r['lesson_title'],
                'question_text' => (string) ($snap['question_text'] ?? ''),
                'choices'       => array_map(fn($c) => ['id' => (string) ($c['id'] ?? ''), 'text' => (string) ($c['text'] ?? '')], (array) ($snap['choices'] ?? [])),
                'status'        => $st,
                'due_date'      => (string) $r['due_date'],
                'is_due'        => $isDue,
                'attempt_count' => (int) $r['attempt_count'],
                'source'        => (strpos((string) $r['review_item_uid'], 'drill:') === 0) ? 'drill' : 'practice',
            ];
        }
        return [
            'counts'       => $counts,
            'items'        => $items,
            'read_only'    => $isParentView,
            'refocus_url'  => site_url('/dashboard/refocus'),
            'missions_auto_completed' => false,
            'refocus_note' => 'Passing a reassessment records evidence only. Daily missions are completed from REFOCUS, never automatically.',
        ];
    }

    public function answerReassessment(int $studentId, int $reassessmentId, string $choiceId, string $actionId, string $confidenceLevel = 'unspecified'): array {
        $res = $this->loopRepo->submitReassessment($studentId, $reassessmentId, $choiceId, $actionId, null, $confidenceLevel);
        return $res;
    }
}
