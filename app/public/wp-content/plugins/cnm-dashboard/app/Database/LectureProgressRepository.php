<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use CNM\Dashboard\Services\OutboxWorkerService;
use CNM\Dashboard\Services\RuntimeEngine;
use CNM\Dashboard\Database\LearningLedgerRepository;
use CNM\Dashboard\Journey\JourneyEventNormalizer;
use InvalidArgumentException;
use RuntimeException;
use wpdb;

/**
 * Lecture Progress Repository
 *
 * Manages authoritative student lecture playback progress, resume positions,
 * explicit completion threshold verification, replay idempotency via stable action IDs,
 * and downstream outbox event emission.
 */
class LectureProgressRepository {
    protected wpdb $wpdb;
    protected CourseRepository $courseRepo;
    protected OutboxWorkerService $outboxService;
    protected ?LearningLedgerRepository $ledgerRepo;

    protected string $tableProgress;
    protected string $tableLessons;
    protected string $tableCourses;

    public function __construct(
        CourseRepository $courseRepo,
        OutboxWorkerService $outboxService,
        ?wpdb $wpdb = null,
        ?LearningLedgerRepository $ledgerRepo = null
    ) {
        $this->courseRepo = $courseRepo;
        $this->outboxService = $outboxService;

        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }

        if ($ledgerRepo !== null) {
            $this->ledgerRepo = $ledgerRepo;
        } else {
            $this->ledgerRepo = function_exists('cnm_app') ? cnm_app(LearningLedgerRepository::class) : null;
        }

        $this->tableProgress = $this->wpdb->prefix . 'cnm_lecture_progress';
        $this->tableLessons  = $this->wpdb->prefix . 'cnm_course_lessons';
        $this->tableCourses  = $this->wpdb->prefix . 'cnm_courses';
    }

    /**
     * Get existing progress record for a student and lesson.
     */
    public function getProgress(int $studentId, int $lessonId): ?object {
        if ($studentId <= 0 || $lessonId <= 0) {
            return null;
        }

        $this->wpdb->last_error = '';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableProgress} WHERE student_id = %d AND lesson_id = %d LIMIT 1",
            $studentId,
            $lessonId
        ));
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Database error reading lecture progress.');
        }

        return $row ?: null;
    }

    /** Maximum playback rate credited by the coverage validator. Faster claimed advancement
     * than (server-elapsed time x rate + tolerance budget) is treated as a jump, not as watching.
     */
    public const MAX_CREDITED_PLAYBACK_RATE = 2.0;

    /** Bounded elapsed-time tolerance budget (seconds) allowed for network jitter/drift across a session. */
    public const MAX_TOLERANCE_BUDGET_SECONDS = 1.0;

    /** Longest single segment credited between two accepted heartbeats (seconds). */
    public const MAX_CREDITED_SEGMENT_SECONDS = 60.0;

    /** Events that can close (and therefore credit) a played segment. */
    protected const CREDIT_EVENTS = ['playback', 'pause', 'ended'];

    /** Optional injected clock (milliseconds) used by deterministic tests. */
    protected $clock = null;

    /**
     * Test seam: inject a millisecond clock. Pass null to restore the system clock.
     */
    public function setClockForTesting(?callable $clock): void {
        $this->clock = $clock;
    }

    protected function nowMs(): int {
        if ($this->clock !== null) {
            return (int) call_user_func($this->clock);
        }
        return (int) round(microtime(true) * 1000);
    }

    /**
     * Decode persisted watched intervals.
     *
     * @return array<int, array{0: float, 1: float}>
     */
    public function decodeIntervals(?string $json): array {
        if ($json === null || $json === '') {
            return [];
        }
        $raw = json_decode($json, true);
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $pair) {
            if (is_array($pair) && count($pair) === 2 && is_numeric($pair[0]) && is_numeric($pair[1])) {
                $s = (float) $pair[0];
                $e = (float) $pair[1];
                if ($e > $s) {
                    $out[] = [$s, $e];
                }
            }
        }
        return $this->mergeIntervals($out);
    }

    /**
     * Merge overlapping / touching intervals so repeated viewing is never double-counted.
     *
     * @param array<int, array{0: float, 1: float}> $intervals
     * @return array<int, array{0: float, 1: float}>
     */
    public function mergeIntervals(array $intervals): array {
        if (empty($intervals)) {
            return [];
        }
        usort($intervals, fn($a, $b) => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($intervals as [$s, $e]) {
            $last = count($merged) - 1;
            if ($last >= 0 && $s <= $merged[$last][1] + 0.01) {
                $merged[$last][1] = max($merged[$last][1], $e);
            } else {
                $merged[] = [$s, $e];
            }
        }
        return array_map(fn($p) => [round($p[0], 2), round($p[1], 2)], $merged);
    }

    public function sumIntervals(array $intervals): float {
        $total = 0.0;
        foreach ($intervals as [$s, $e]) {
            $total += max(0.0, $e - $s);
        }
        return round($total, 2);
    }

    /**
     * Evaluate one heartbeat against the persisted coverage anchor.
     *
     * A segment [anchor_position, position] is credited only when ALL of these hold:
     *  - the heartbeat closes a segment (event playback | pause | ended);
     *  - it belongs to the same client playback session as the anchor and has a newer sequence number;
     *  - media advanced forwards, by no more than MAX_CREDITED_SEGMENT_SECONDS;
     *  - the advance is explainable by server-observed elapsed time:
     *      advance <= elapsed * min(max(reported_rate, 1), MAX_RATE) + tolerance.
     * Seeks, play starts, new sessions and rejected heartbeats only move the anchor.
     * Paused time adds nothing because credit is based on media advance, not wall time.
     * The client's is_seeking/event flags can only withhold credit, never create it.
     */
    protected function evaluateCoverage(?object $existing, float $pos, int $authDur, ?array $telemetry, int $nowMs): array {
        $telemetry = is_array($telemetry) ? $telemetry : [];
        $event = strtolower(trim((string) ($telemetry['event'] ?? '')));
        if (!empty($telemetry['is_seeking'])) {
            $event = 'seek';
        }
        $sessionId = (string) ($telemetry['session_id'] ?? '');
        $sessionId = preg_match('/^[A-Za-z0-9_-]{8,64}$/', $sessionId) ? $sessionId : null;

        // Sequence number: strictly required positive integer for credit
        $rawSeq = $telemetry['seq'] ?? null;
        $hasValidIntegerSeq = ($rawSeq !== null)
            && (is_int($rawSeq) || (is_string($rawSeq) && ctype_digit($rawSeq) && (string)(int)$rawSeq === $rawSeq))
            && ((int) $rawSeq > 0);
        $seq = $hasValidIntegerSeq ? (int) $rawSeq : null;

        $reportedRate = (isset($telemetry['playback_rate']) && is_numeric($telemetry['playback_rate'])) ? (float) $telemetry['playback_rate'] : 1.0;
        $allowRate = min(self::MAX_CREDITED_PLAYBACK_RATE, max(1.0, $reportedRate));

        $intervals = $existing ? $this->decodeIntervals($existing->watched_intervals ?? null) : [];
        $sameSession = $existing && $sessionId !== null && (string) ($existing->coverage_session_id ?? '') === $sessionId;

        // Out-of-order or replayed heartbeat for the current session: change nothing.
        if ($sameSession && $seq !== null && $existing->coverage_seq !== null && $seq <= (int) $existing->coverage_seq) {
            return ['stale' => true, 'intervals' => $intervals, 'credited' => null, 'reason' => 'stale_sequence'];
        }

        // Jitter debt & cumulative rate tracking:
        // Tolerance is a finite jitter allowance (MAX_TOLERANCE_BUDGET_SECONDS = 1.0 s) for network latency.
        // It does NOT replenish per second to grant sustained credit above MAX_CREDITED_PLAYBACK_RATE.
        // Any advance exceeding (elapsed * allowRate) incurs jitter_debt.
        // Jitter debt carries over across requests and session resets, preventing rapid-request or session-reset exploits.
        $prevTelemetry = ($existing && !empty($existing->client_telemetry)) ? json_decode($existing->client_telemetry, true) : null;
        $prevEval = is_array($prevTelemetry) && isset($prevTelemetry['server_eval']) ? $prevTelemetry['server_eval'] : [];
        $prevSessionId = (string) ($existing->coverage_session_id ?? ($prevEval['session_id'] ?? ''));
        $prevJitterDebt = isset($prevEval['jitter_debt']) ? (float) $prevEval['jitter_debt'] : 0.0;
        $prevJitterDebt = max(0.0, min(self::MAX_TOLERANCE_BUDGET_SECONDS, $prevJitterDebt));

        $lastEvalAtMs = isset($prevEval['last_eval_at_ms'])
            ? (int) $prevEval['last_eval_at_ms']
            : ($existing && $existing->coverage_anchor_at_ms !== null ? (int) $existing->coverage_anchor_at_ms : $nowMs);

        $jitterDebt = $prevJitterDebt;
        $availableJitter = max(0.0, round(self::MAX_TOLERANCE_BUDGET_SECONDS - $jitterDebt, 4));

        $credited = null;
        $reason = null;

        if ($authDur <= 0) {
            $reason = 'authoritative_duration_unavailable';
        } elseif (in_array($event, self::CREDIT_EVENTS, true)) {
            $anchorPos = $existing && $existing->coverage_anchor_position !== null ? (float) $existing->coverage_anchor_position : null;
            $anchorAt  = $existing && $existing->coverage_anchor_at_ms !== null ? (int) $existing->coverage_anchor_at_ms : null;
            if ($sessionId === null) {
                $reason = 'missing_session';
            } elseif (!$hasValidIntegerSeq) {
                // Sequence number is strictly required for credit
                $reason = 'invalid_or_missing_sequence';
            } elseif (!$sameSession) {
                $reason = 'new_session_anchor';
            } elseif ($anchorPos === null || $anchorAt === null) {
                $reason = 'no_anchor';
            } else {
                $delta = $pos - $anchorPos;
                $elapsed = max(0.0, ($nowMs - $anchorAt) / 1000.0);
                $baseAllowed = $elapsed * $allowRate;
                if ($delta <= 0) {
                    $reason = 'no_forward_progress';
                } elseif ($delta > self::MAX_CREDITED_SEGMENT_SECONDS) {
                    $reason = 'segment_too_long';
                } else {
                    $excess = $delta - $baseAllowed;
                    if ($excess > $availableJitter + 0.001) {
                        $reason = 'advance_exceeds_elapsed_time';
                    } else {
                        if ($excess > 0) {
                            $jitterDebt = min(self::MAX_TOLERANCE_BUDGET_SECONDS, round($jitterDebt + $excess, 4));
                        } else {
                            // Surplus time (playing <= allowRate) repays jitter debt
                            $jitterDebt = max(0.0, round($jitterDebt - abs($excess), 4));
                        }
                        $availableJitter = max(0.0, round(self::MAX_TOLERANCE_BUDGET_SECONDS - $jitterDebt, 4));

                        $s = max(0.0, $anchorPos);
                        $e = min((float) $authDur, $pos);
                        if ($e > $s) {
                            $credited = [round($s, 2), round($e, 2)];
                            $intervals[] = $credited;
                            $intervals = $this->mergeIntervals($intervals);
                        } else {
                            $reason = 'outside_lesson_duration';
                        }
                    }
                }
            }
        } elseif ($event === 'seek') {
            $reason = 'seek_anchor';
        } elseif ($event === 'play') {
            $reason = 'play_anchor';
        } else {
            $reason = 'anchor_only_event';
        }

        return [
            'stale'            => false,
            'intervals'        => $intervals,
            'credited'         => $credited,
            'reason'           => $reason,
            'event'            => $event,
            'session_id'       => $sessionId,
            'seq'              => $seq,
            'jitter_debt'      => $jitterDebt,
            'available_jitter' => $availableJitter,
            'budget'           => $availableJitter,
        ];
    }

    /**
     * Resolve effective authoritative duration for a lesson strictly from trusted server state.
     * Client telemetry never selects the duration policy; delegates to CourseRepository::resolveAuthoritativeLessonDuration().
     */
    protected function resolveEffectiveMediaDuration(object $lesson, ?array $clientTelemetry = null): array {
        if (method_exists($this->courseRepo, 'resolveAuthoritativeLessonDuration')) {
            return $this->courseRepo->resolveAuthoritativeLessonDuration($lesson);
        }
        $configuredDur = (int) ($lesson->duration_seconds ?? 0);
        return [
            'effective_duration'      => $configuredDur > 0 ? $configuredDur : 0,
            'configured_duration'     => $configuredDur,
            'verified_media_duration' => null,
            'actual_media_seconds'    => null,
            'discrepancy'             => null,
            'reason'                  => $configuredDur > 0 ? null : 'invalid_configured_duration',
        ];
    }

    /**
     * Record playback heartbeat / resume position and server-validated watched coverage.
     *
     * Resume position (last_position_seconds) is always the reported position.
     * Coverage (watched_intervals / watched_seconds / progress_percent) only grows from
     * segments accepted by evaluateCoverage().
     *
     * @param int        $studentId
     * @param int        $lessonId
     * @param float      $positionSeconds
     * @param int        $durationSeconds Client duration (recorded only; authoritative duration is used)
     * @param array|null $clientTelemetry {event, session_id, seq, playback_rate}
     * @return array Updated progress data.
     */
    public function recordHeartbeat(
        int $studentId,
        int $lessonId,
        float $positionSeconds,
        int $durationSeconds,
        ?array $clientTelemetry = null,
        int $lockTimeout = 5
    ): array {
        if ($studentId <= 0 || $lessonId <= 0) {
            throw new InvalidArgumentException("Heartbeat requires positive student ID and lesson ID.");
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            throw new RuntimeException("Lesson {$lessonId} not found.");
        }

        $courseId = (int) $lesson->course_id;
        $durInfo = $this->resolveEffectiveMediaDuration($lesson, $clientTelemetry);
        $authDur = (int) $durInfo['effective_duration'];
        $durDiscrepancy = $durInfo['discrepancy'];
        $now = current_time('mysql');

        // Advisory lock per student-lesson to serialize concurrent heartbeats/playback tabs
        $lockKey = "cnm_prog_{$studentId}_{$lessonId}";
        $lockResult = $this->wpdb->get_var($this->wpdb->prepare("SELECT GET_LOCK(%s, %d)", $lockKey, max(1, $lockTimeout)));
        if ($lockResult === null || (int)$lockResult !== 1) {
            throw new RuntimeException("Could not acquire progress advisory lock for student {$studentId} lesson {$lessonId} (lock busy or DB error).");
        }

        try {
            $existing = $this->getProgress($studentId, $lessonId);
            $nowMs = $this->nowMs();

            // Authoritative database / verified media lesson duration enforcement:
            // Fail closed for coverage when authoritative duration is unavailable (<= 0).
            $pos = max(0.0, $positionSeconds);
            if ($authDur > 0) {
                $pos = min($pos, (float) $authDur);
            }
            $resumePos = (int) floor($pos);

            $eval = $this->evaluateCoverage($existing, $pos, $authDur, $clientTelemetry, $nowMs);

            if (!empty($eval['stale']) && $existing) {
                return $this->formatProgress($studentId, $courseId, $lessonId, $existing, [
                    'credited_segment' => null,
                    'rejected_reason'  => 'stale_sequence',
                    'stale'            => true,
                ]);
            }

            $intervals = $eval['intervals'];
            $watched = $this->sumIntervals($intervals);
            $coveragePct = $authDur > 0 ? min(100.0, round(($watched / $authDur) * 100, 2)) : 0.0;
            $furthestFromIntervals = empty($intervals) ? 0 : (int) floor(max(array_column($intervals, 1)));
            $furthest = max((int) ($existing->furthest_position_seconds ?? 0), $furthestFromIntervals);
            $isCompleted = $existing && (int) $existing->is_completed === 1;
            // Completed lessons never visually regress; otherwise progress preserves legacy progress or validated coverage.
            $legacyProgressPct = ($existing && isset($existing->legacy_progress_percent) && $existing->legacy_progress_percent !== null)
                ? (float) $existing->legacy_progress_percent
                : (float) ($existing->progress_percent ?? 0.0);
            $progressPct = max($legacyProgressPct, $coveragePct);

            $telemetryJson = json_encode([
                'type'        => 'client_reported_heartbeat',
                'reported_at' => $now,
                'client_data' => $clientTelemetry ?: [],
                'server_eval' => [
                    'credited_segment'     => $eval['credited'],
                    'rejected_reason'      => $eval['reason'],
                    'jitter_debt'          => $eval['jitter_debt'] ?? 0.0,
                    'available_jitter'     => $eval['available_jitter'] ?? self::MAX_TOLERANCE_BUDGET_SECONDS,
                    'budget_seconds'       => $eval['budget'] ?? self::MAX_TOLERANCE_BUDGET_SECONDS,
                    'last_eval_at_ms'      => $nowMs,
                    'duration_discrepancy' => $durDiscrepancy,
                ],
            ]);

            $coverageFields = [
                'watched_intervals'        => json_encode($intervals),
                'watched_seconds'          => $watched,
                'coverage_session_id'      => $eval['session_id'] ?? ($existing ? $existing->coverage_session_id : null),
                'coverage_seq'             => $eval['seq'] ?? ($existing ? $existing->coverage_seq : null),
                'coverage_anchor_position' => round($pos, 2),
                'coverage_anchor_at_ms'    => $nowMs,
            ];

            if (!$existing) {
                $writeRes = $this->wpdb->insert($this->tableProgress, array_merge([
                    'student_id'                => $studentId,
                    'course_id'                 => $courseId,
                    'lesson_id'                 => $lessonId,
                    'last_position_seconds'     => $resumePos,
                    'furthest_position_seconds' => $furthest,
                    'duration_seconds'          => max(0, $authDur),
                    'progress_percent'          => $progressPct,
                    'legacy_progress_percent'   => null,
                    'completion_origin'         => null,
                    'is_completed'              => 0,
                    'completed_at'              => null,
                    'completion_action_id'      => null,
                    'play_count'                => 1,
                    'last_played_at'            => $now,
                    'client_telemetry'          => $telemetryJson,
                    'created_at'                => $now,
                    'updated_at'                => $now,
                ], $coverageFields));
            } else {
                // Reopening / resuming: preserve existing completion status, completed_at, and immutable baseline fields
                $writeRes = $this->wpdb->update($this->tableProgress, array_merge([
                    'last_position_seconds'     => $resumePos,
                    'furthest_position_seconds' => $furthest,
                    'duration_seconds'          => max(0, $authDur),
                    'progress_percent'          => $progressPct,
                    'play_count'                => (int) $existing->play_count + 1,
                    'last_played_at'            => $now,
                    'client_telemetry'          => $telemetryJson,
                    'updated_at'                => $now,
                ], $coverageFields), ['id' => $existing->id]);
            }

            if ($writeRes === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException("Failed to save lecture progress: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
            }

            $updated = $this->getProgress($studentId, $lessonId);

            return $this->formatProgress($studentId, $courseId, $lessonId, $updated, [
                'credited_segment'     => $eval['credited'],
                'rejected_reason'      => $eval['reason'],
                'stale'                => false,
                'duration_discrepancy' => $durDiscrepancy,
            ]);
        } finally {
            $this->wpdb->query($this->wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockKey));
        }
    }

    /**
     * Shape a progress row for API consumers.
     */
    protected function formatProgress(int $studentId, int $courseId, int $lessonId, object $row, array $coverage): array {
        $watchedSec = (float) ($row->watched_seconds ?? 0);
        $durSec = (int) ($row->duration_seconds ?? 0);
        $coveragePct = ($durSec > 0) ? min(100.0, round(($watchedSec / $durSec) * 100, 2)) : 0.0;
        $hasLegacyCol = isset($row->legacy_progress_percent) && $row->legacy_progress_percent !== null;
        $completionOrigin = !empty($row->completion_origin) ? $row->completion_origin : null;
        $isCompleted = (bool) $row->is_completed;
        $dbProgPct = (float) ($row->progress_percent ?? 0.0);

        if ($isCompleted) {
            if ($completionOrigin === 'legacy') {
                $origin = 'legacy';
                $provenance = 'legacy_completed';
            } elseif ($completionOrigin === 'server_validated') {
                $origin = 'server_validated';
                $provenance = 'validated_completed';
            } else {
                $origin = 'unknown';
                $provenance = 'unknown';
            }
            $legacyProgPct = $hasLegacyCol ? (float) $row->legacy_progress_percent : null;
        } else {
            $origin = null;
            if ($hasLegacyCol && (float) $row->legacy_progress_percent > 0) {
                $legacyProgPct = (float) $row->legacy_progress_percent;
                $provenance = ($watchedSec > 0) ? 'migrated_validated' : 'legacy_unvalidated';
            } elseif (!$hasLegacyCol && $dbProgPct > $coveragePct) {
                // Historical baseline cannot be recovered: progress_percent exceeds coverage but no legacy baseline recorded
                $legacyProgPct = 'unknown';
                $provenance = 'unknown';
            } elseif ($watchedSec > 0) {
                $legacyProgPct = null;
                $provenance = 'server_validated';
            } else {
                $legacyProgPct = null;
                $provenance = 'not_started';
            }
        }

        return [
            'student_id'                => $studentId,
            'course_id'                 => $courseId,
            'lesson_id'                 => $lessonId,
            'last_position_seconds'     => (int) $row->last_position_seconds,
            'furthest_position_seconds' => (int) $row->furthest_position_seconds,
            'duration_seconds'          => $durSec,
            'watched_seconds'           => $watchedSec,
            'watched_intervals'         => $this->decodeIntervals($row->watched_intervals ?? null),
            'coverage_percent'          => $coveragePct,
            'legacy_progress_percent'   => $legacyProgPct,
            'completion_origin'         => $origin,
            'progress_percent'          => $coveragePct,
            'provenance'                => $provenance,
            'is_completed'              => $isCompleted,
            'completed_at'              => $row->completed_at,
            'completion_action_id'      => $row->completion_action_id ?? null,
            'last_played_at'            => $row->last_played_at,
            'coverage'                  => $coverage,
            'server_eval'               => $coverage,
        ];
    }

    /**
     * Record lesson completion with explicit threshold verification and stable action idempotency.
     * Replaying the same completion request or reopening an already completed lesson
     * will never duplicate completion effects or re-emit outbox events.
     *
     * @param int        $studentId
     * @param int        $lessonId
     * @param string     $actionId
     * @param int        $positionSeconds
     * @param int        $durationSeconds
     * @param array|null $clientTelemetry
     * @return array
     */
    public function recordCompletion(
        int $studentId,
        int $lessonId,
        string $actionId,
        float $positionSeconds,
        int $durationSeconds,
        ?array $clientTelemetry = null,
        int $lockTimeout = 5
    ): array {
        if ($studentId <= 0 || $lessonId <= 0) {
            throw new InvalidArgumentException("Completion requires positive student ID and lesson ID.");
        }

        $actionId = trim($actionId);
        if ($actionId === '') {
            throw new InvalidArgumentException("Completion requires a non-empty stable action ID.");
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            throw new RuntimeException("Lesson {$lessonId} not found.");
        }

        $course = $this->courseRepo->getCourseById((int) $lesson->course_id);
        if (!$course) {
            throw new RuntimeException("Course for lesson {$lessonId} not found.");
        }

        $courseId = (int) $lesson->course_id;
        $durInfo = $this->resolveEffectiveMediaDuration($lesson, $clientTelemetry);
        $authDur = (int) $durInfo['effective_duration'];
        $durDiscrepancy = $durInfo['discrepancy'];
        $now = current_time('mysql');

        // Advisory lock per student-lesson to serialize concurrent completions
        $lockKey = "cnm_prog_{$studentId}_{$lessonId}";
        $lockResult = $this->wpdb->get_var($this->wpdb->prepare("SELECT GET_LOCK(%s, %d)", $lockKey, max(1, $lockTimeout)));
        if ($lockResult === null || (int)$lockResult !== 1) {
            throw new RuntimeException("Could not acquire progress advisory lock for student {$studentId} lesson {$lessonId} (lock busy or DB error).");
        }

        try {
            // Resolve effective completion threshold percentage
            $effectiveThreshold = ($lesson->completion_threshold_pct > 0)
                ? (int) $lesson->completion_threshold_pct
                : (int) $course->completion_threshold_pct;

            $existing = $this->getProgress($studentId, $lessonId);

            // 1. Idempotency Check: Already completed
            if ($existing && (int) $existing->is_completed === 1) {
                // Already completed! Return existing record without re-emitting events or resetting completion state
                $effDur = $authDur > 0 ? $authDur : (int) ($existing->duration_seconds ?? 0);
                $watchedSec = (float) ($existing->watched_seconds ?? 0);
                $covPct = ($effDur > 0) ? min(100.0, round(($watchedSec / $effDur) * 100, 2)) : 0.0;
                $hasLegacyCol = isset($existing->legacy_progress_percent) && $existing->legacy_progress_percent !== null;
                $legacyProgPct = $hasLegacyCol ? (float) $existing->legacy_progress_percent : null;
                $clampedLastPos = ($effDur > 0)
                    ? min((int) $existing->last_position_seconds, $effDur)
                    : (int) $existing->last_position_seconds;

                if (!empty($existing->completion_origin)) {
                    $origin = $existing->completion_origin;
                    $provenance = ($origin === 'legacy') ? 'legacy_completed' : ($origin === 'server_validated' ? 'validated_completed' : 'unknown');
                } else {
                    $origin = 'unknown';
                    $provenance = 'unknown';
                }

                return [
                    'success'                   => true,
                    'idempotent'                => true,
                    'student_id'                => $studentId,
                    'course_id'                 => $courseId,
                    'lesson_id'                 => $lessonId,
                    'last_position_seconds'     => $clampedLastPos,
                    'duration_seconds'          => $effDur,
                    'watched_seconds'           => $watchedSec,
                    'progress_percent'          => max((float) $existing->progress_percent, $covPct),
                    'coverage_percent'          => $covPct,
                    'duration_discrepancy'      => $durDiscrepancy,
                    'legacy_progress_percent'   => $legacyProgPct,
                    'completion_origin'         => $origin,
                    'provenance'                => $provenance,
                    'is_completed'              => true,
                    'completed_at'              => $existing->completed_at,
                    'completion_action_id'      => $existing->completion_action_id,
                    'effective_threshold_pct'   => $effectiveThreshold,
                ];
            }

            // 2. Authoritative Database / Verified Media Lesson Duration Enforcement:
            // Fail closed for percentage-based completion when authoritative duration is unavailable (<= 0).
            // Do not fall back to unverified client duration or position.
            if ($authDur <= 0) {
                return [
                    'success'                 => false,
                    'error'                   => 'authoritative_duration_unavailable',
                    'message'                 => "Authoritative lesson duration is unavailable or unconfigured (<= 0). Percentage-based completion fails closed without client fallback.",
                    'duration_seconds'        => 0,
                    'progress_percent'        => 0.0,
                    'coverage_percent'        => 0.0,
                    'effective_threshold_pct' => $effectiveThreshold,
                ];
            }

            $pos = max(0, (int) floor($positionSeconds));
            if ($authDur > 0) {
                $pos = min($pos, $authDur);
            }
            $dur = $authDur;
            // 3. Threshold Check: eligibility uses ONLY persisted, server-validated watched coverage.
            // The client-reported position updates the resume point but never adds coverage here.
            $watchedSeconds = $existing ? (float) ($existing->watched_seconds ?? 0) : 0.0;
            $furthest = $existing ? (int) $existing->furthest_position_seconds : 0;
            $progressPct = min(100.0, round(($watchedSeconds / $dur) * 100, 2));

            if ($progressPct < $effectiveThreshold) {
                $hasLegacyCol = ($existing && isset($existing->legacy_progress_percent) && $existing->legacy_progress_percent !== null);
                $dbProgPct = $existing ? (float) ($existing->progress_percent ?? 0.0) : 0.0;
                if ($hasLegacyCol && (float) $existing->legacy_progress_percent > 0) {
                    $legacyProgPct = (float) $existing->legacy_progress_percent;
                    $provenance = ($watchedSeconds > 0 ? 'migrated_validated' : 'legacy_unvalidated');
                } elseif (!$hasLegacyCol && $existing && $dbProgPct > $progressPct) {
                    $legacyProgPct = 'unknown';
                    $provenance = 'unknown';
                } else {
                    $legacyProgPct = null;
                    $provenance = ($watchedSeconds > 0 ? 'server_validated' : 'not_started');
                }

                return [
                    'success'                   => false,
                    'error'                     => 'threshold_not_met',
                    'message'                   => "Watched coverage {$progressPct}% is below the {$effectiveThreshold}% completion threshold.",
                    'progress_percent'          => $progressPct,
                    'coverage_percent'          => $progressPct,
                    'legacy_progress_percent'   => $legacyProgPct,
                    'completion_origin'         => $existing ? ($existing->completion_origin ?? null) : null,
                    'provenance'                => $provenance,
                    'watched_seconds'           => $watchedSeconds,
                    'effective_threshold_pct'   => $effectiveThreshold,
                ];
            }

            // 4. Mark Completed Authoritatively within Coordinated Database Transaction
            $origin = ($existing && !empty($existing->completion_origin))
                ? $existing->completion_origin
                : 'server_validated';
            $legacyProgPct = ($existing && isset($existing->legacy_progress_percent) && $existing->legacy_progress_percent !== null)
                ? (float) $existing->legacy_progress_percent
                : null;

            RuntimeEngine::beginTransaction();
            try {
                $telemetryRecord = [
                    'type'        => 'client_reported_completion',
                    'action_id'   => $actionId,
                    'reported_at' => $now,
                    'client_data' => $clientTelemetry ?: [],
                ];
                $telemetryJson = json_encode($telemetryRecord);

                if (!$existing) {
                    $writeRes = $this->wpdb->insert($this->tableProgress, [
                        'student_id'                => $studentId,
                        'course_id'                 => $courseId,
                        'lesson_id'                 => $lessonId,
                        'last_position_seconds'     => $pos,
                        'furthest_position_seconds' => $furthest,
                        'duration_seconds'          => $dur,
                        'progress_percent'          => $progressPct,
                        'legacy_progress_percent'   => null,
                        'completion_origin'         => $origin,
                        'is_completed'              => 1,
                        'completed_at'              => $now,
                        'completion_action_id'      => $actionId,
                        'play_count'                => 1,
                        'last_played_at'            => $now,
                        'client_telemetry'          => $telemetryJson,
                        'created_at'                => $now,
                        'updated_at'                => $now,
                    ]);
                } else {
                    $writeRes = $this->wpdb->update($this->tableProgress, [
                        'last_position_seconds'     => $pos,
                        'furthest_position_seconds' => $furthest,
                        'duration_seconds'          => $dur,
                        'progress_percent'          => $progressPct,
                        'completion_origin'         => $origin,
                        'is_completed'              => 1,
                        'completed_at'              => $now,
                        'completion_action_id'      => $actionId,
                        'last_played_at'            => $now,
                        'client_telemetry'          => $telemetryJson,
                        'updated_at'                => $now,
                    ], ['id' => $existing->id]);
                }

                if ($writeRes === false || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException("Failed to save authoritative lesson completion: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
                }

                // 5. Emit Downstream Event via Transactional Outbox and Learning Ledger (same atomic transaction boundary)
                $lessonMeta = $this->courseRepo->getLessonMeta($lessonId);
                $tax = $this->courseRepo->resolveAcademicTaxonomy(
                    isset($lessonMeta['sub_topic_id']) ? (int) $lessonMeta['sub_topic_id'] : null,
                    isset($lessonMeta['topic_id']) ? (int) $lessonMeta['topic_id'] : null,
                    isset($lessonMeta['subject_id']) ? (int) $lessonMeta['subject_id'] : null
                );

                $outboxPayload = [
                    'correlation_id'   => $actionId,
                    'student_id'       => $studentId,
                    'course_id'        => $courseId,
                    'lesson_id'        => $lessonId,
                    'course_title'     => $course->title,
                    'lesson_title'     => $lesson->title,
                    'title'            => "Lecture: " . $lesson->title,
                    'subtitle'         => "Finished lecture in {$course->title}.",
                    'progress_percent' => $progressPct,
                    'score'            => $progressPct,
                    'position_seconds' => $pos,
                    'duration_seconds' => $dur,
                    'subject_id'       => $tax['subject_id'] ?? ($lessonMeta['subject_id'] ?? null),
                    'subject_name'     => $tax['subject_name'] ?? null,
                    'topic_id'         => $tax['topic_id'] ?? ($lessonMeta['topic_id'] ?? null),
                    'topic_name'       => $tax['topic_name'] ?? null,
                    'sub_topic_id'     => $tax['sub_topic_id'] ?? ($lessonMeta['sub_topic_id'] ?? null),
                    'sub_topic_name'   => $tax['sub_topic_name'] ?? null,
                    'completed_at'     => $now,
                ];
                if (isset($clientTelemetry['test_force_outbox_failure']) && $clientTelemetry['test_force_outbox_failure']) {
                    $outboxPayload['test_force_outbox_failure'] = true;
                }

                $toolKey = "course_{$courseId}_lesson_{$lessonId}";
                $this->outboxService->enqueue(
                    $studentId,
                    'course_lecture',
                    $toolKey,
                    $actionId,
                    'lecture_completed',
                    $outboxPayload
                );

                // Record into Learning Ledger atomically
                if ($this->ledgerRepo) {
                    $ledgerEvent = [
                        'student_id'     => $studentId,
                        'event_type'     => 'LECTURE_COMPLETED',
                        'event_version'  => 1,
                        'correlation_id' => $actionId,
                        'category'       => 'academic',
                        'importance'     => 'medium',
                        'title'          => "Lecture: " . $lesson->title,
                        'subtitle'       => "Finished lecture in {$course->title}.",
                        'score'          => $progressPct,
                        'xp_earned'      => 0,
                        'visibility'     => JourneyEventNormalizer::VIS_ALL,
                        'payload_json'   => json_encode($outboxPayload),
                        'occurred_at'    => $now,
                    ];
                    $this->ledgerRepo->recordEvent($ledgerEvent);
                }

                RuntimeEngine::commit();
            } catch (\Throwable $txEx) {
                RuntimeEngine::rollback();
                throw $txEx;
            }

            return [
                'success'                   => true,
                'idempotent'                => false,
                'student_id'                => $studentId,
                'course_id'                 => $courseId,
                'lesson_id'                 => $lessonId,
                'last_position_seconds'     => $pos,
                'duration_seconds'          => $dur,
                'watched_seconds'           => $watchedSeconds,
                'progress_percent'          => $progressPct,
                'coverage_percent'          => $progressPct,
                'duration_discrepancy'      => $durDiscrepancy,
                'legacy_progress_percent'   => $legacyProgPct !== null ? (float) $legacyProgPct : null,
                'completion_origin'         => $origin,
                'provenance'                => ($origin === 'legacy') ? 'legacy_completed' : 'validated_completed',
                'is_completed'              => true,
                'completed_at'              => $now,
                'completion_action_id'      => $actionId,
                'effective_threshold_pct'   => $effectiveThreshold,
            ];
        } finally {
            $this->wpdb->query($this->wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockKey));
        }
    }

    /**
     * Get aggregate course progress for a student.
     */
    public function getCourseProgress(int $studentId, int $courseId): array {
        if ($studentId <= 0 || $courseId <= 0) {
            return [
                'total_lessons'     => 0,
                'completed_lessons' => 0,
                'progress_percent'  => 0.0,
            ];
        }

        $totalPublished = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->tableLessons} WHERE course_id = %d AND status = 'published'",
            $courseId
        ));

        $completedCount = 0;
        if ($totalPublished > 0) {
            $completedCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->tableProgress} p
                 JOIN {$this->tableLessons} l ON p.lesson_id = l.id
                 WHERE p.student_id = %d AND p.course_id = %d AND p.is_completed = 1 AND l.status = 'published'",
                $studentId,
                $courseId
            ));
        }

        $pct = ($totalPublished > 0) ? round(($completedCount / $totalPublished) * 100, 1) : 0.0;

        return [
            'total_lessons'     => $totalPublished,
            'completed_lessons' => $completedCount,
            'progress_percent'  => $pct,
        ];
    }

    /**
     * Get student overall curriculum summary for dashboard read models.
     */
    public function getStudentSummary(int $studentId): array {
        if ($studentId <= 0) {
            return [
                'enrolled_courses_count'   => 0,
                'completed_lectures_count' => 0,
                'active_courses'           => [],
                'recent_lesson'            => null,
            ];
        }

        $accessibleCourses = $this->courseRepo->getAccessibleCourses($studentId);

        if (empty($accessibleCourses)) {
            return [
                'enrolled_courses_count'   => 0,
                'completed_lectures_count' => 0,
                'active_courses'           => [],
                'recent_lesson'            => null,
            ];
        }

        $accessibleCourseIds = array_map('intval', array_column($accessibleCourses, 'id'));
        $placeholders = implode(',', array_fill(0, count($accessibleCourseIds), '%d'));

        $completedLectures = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->tableProgress} p
             JOIN {$this->tableLessons} l ON p.lesson_id = l.id
             WHERE p.student_id = %d AND p.is_completed = 1 AND l.status = 'published'
               AND p.course_id IN ({$placeholders})",
            $studentId,
            ...$accessibleCourseIds
        ));

        $recentRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT p.lesson_id, p.course_id, p.last_position_seconds, p.progress_percent, p.last_played_at,
                    l.title as lesson_title, c.title as course_title
             FROM {$this->tableProgress} p
             JOIN {$this->tableLessons} l ON p.lesson_id = l.id
             JOIN {$this->tableCourses} c ON p.course_id = c.id
             WHERE p.student_id = %d AND l.status = 'published' AND c.status = 'published'
               AND p.course_id IN ({$placeholders})
             ORDER BY p.last_played_at DESC LIMIT 1",
            $studentId,
            ...$accessibleCourseIds
        ));

        $recentLesson = null;
        if ($recentRow) {
            $recentLesson = [
                'lesson_id'             => (int) $recentRow->lesson_id,
                'course_id'             => (int) $recentRow->course_id,
                'lesson_title'          => $recentRow->lesson_title,
                'course_title'          => $recentRow->course_title,
                'last_position_seconds' => (int) $recentRow->last_position_seconds,
                'progress_percent'      => (float) $recentRow->progress_percent,
                'last_played_at'        => $recentRow->last_played_at,
            ];
        }

        $checkpointSummary = [
            'total_attempts'        => 0,
            'completed_checkpoints' => 0,
            'average_score'         => 0.00,
            'recent_checkpoint'     => null,
        ];
        $tblAttempts = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        $tblCheckpoints = $this->wpdb->prefix . 'cnm_checkpoints';
        $chkExists = $this->wpdb->get_var("SHOW TABLES LIKE '{$tblAttempts}'");
        if ($chkExists) {
            $chkStats = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT COUNT(*) as total_attempts,
                        COUNT(DISTINCT checkpoint_id) as unique_checkpoints,
                        AVG(score_percentage) as avg_score
                 FROM {$tblAttempts}
                 WHERE student_id = %d AND status = 'completed'",
                $studentId
            ), ARRAY_A);

            $recentChk = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT a.checkpoint_id, a.lesson_id, a.score_percentage, a.submitted_at, a.snapshot_data, c.title as checkpoint_title, c.passing_percentage
                 FROM {$tblAttempts} a
                 JOIN {$tblCheckpoints} c ON a.checkpoint_id = c.id
                 WHERE a.student_id = %d AND a.status = 'completed'
                 ORDER BY a.submitted_at DESC, a.id DESC LIMIT 1",
                $studentId
            ), ARRAY_A);

            $recentPayload = null;
            if ($recentChk) {
                $snapData = !empty($recentChk['snapshot_data']) ? json_decode($recentChk['snapshot_data'], true) : [];
                $historicalThreshold = isset($snapData['passing_percentage']) ? (float) $snapData['passing_percentage'] : (float) $recentChk['passing_percentage'];
                $recentPayload = [
                    'checkpoint_id'    => (int) $recentChk['checkpoint_id'],
                    'lesson_id'        => (int) $recentChk['lesson_id'],
                    'checkpoint_title' => $recentChk['checkpoint_title'],
                    'score_percentage' => (float) $recentChk['score_percentage'],
                    'is_passed'        => (float) $recentChk['score_percentage'] >= $historicalThreshold,
                    'submitted_at'     => $recentChk['submitted_at'],
                ];
            }

            $checkpointSummary = [
                'total_attempts'        => (int) ($chkStats['total_attempts'] ?? 0),
                'completed_checkpoints' => (int) ($chkStats['unique_checkpoints'] ?? 0),
                'average_score'         => round((float) ($chkStats['avg_score'] ?? 0.00), 2),
                'recent_checkpoint'     => $recentPayload,
            ];
        }

        return [
            'enrolled_courses_count'   => count($accessibleCourses),
            'completed_lectures_count' => $completedLectures,
            'active_courses'           => array_slice($accessibleCourses, 0, 5),
            'recent_lesson'            => $recentLesson,
            'checkpoints'              => $checkpointSummary,
        ];
    }
}
