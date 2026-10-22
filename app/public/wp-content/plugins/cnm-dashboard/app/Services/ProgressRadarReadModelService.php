<?php
namespace CNM\Dashboard\Services;

use DateTimeImmutable;
use DateTimeZone;
use wpdb;

/**
 * ProgressRadarReadModelService
 *
 * Deterministic, evidence-based read model for Progress Radar V1.
 * Aggregates verified student records across complete Asia/Kolkata periods
 * (7-day and 14-day comparison windows, plus up to 8 weekly historical buckets),
 * separates timer from manual study, tracks subject allocations and verified assessments,
 * surfaces revision and bug signals without unrecorded metrics, and enforces the Radar Rule.
 */
class ProgressRadarReadModelService extends OperatorProfileReadModelService {

    /**
     * Map of simulated source failures for non-destructive testing.
     * key => error message
     *
     * @var array
     */
    protected array $simulatedFailures = [];

    /**
     * Set a simulated source failure for testing without modifying real database tables.
     *
     * @param string      $sourceKey e.g. 'focus_sessions', 'test_scores', 'universal_tool_states'
     * @param string|null $errorMessage
     * @return void
     */
    public function setSimulatedFailure(string $sourceKey, ?string $errorMessage = null): void {
        $this->simulatedFailures[$sourceKey] = $errorMessage ?: "Simulated database query timeout for {$sourceKey}";
    }

    /**
     * Clear all simulated source failures to restore normal queries.
     *
     * @return void
     */
    public function clearSimulatedFailures(): void {
        $this->simulatedFailures = [];
        $this->sourceStatus = [];
    }

    /**
     * Override safeQuery to intercept simulated source failures non-destructively.
     */
    protected function safeQuery(string $query, string $sourceKey, bool $isSingleRow = false) {
        if (isset($this->simulatedFailures[$sourceKey])) {
            $this->sourceStatus[$sourceKey] = [
                'status' => 'source_unavailable',
                'error'  => $this->simulatedFailures[$sourceKey],
            ];
            return $isSingleRow ? null : [];
        }

        return parent::safeQuery($query, $sourceKey, $isSingleRow);
    }

    /**
     * Override splitIntervalAcrossDays to guarantee strict mathematical conservation
     * of allocated seconds with zero rounding inflation/deflation.
     *
     * @param int $startTs
     * @param int $endTs
     * @param int $durationSeconds
     * @return array
     */
    public function splitIntervalAcrossDays(int $startTs, int $endTs, int $durationSeconds): array {
        $segments = parent::splitIntervalAcrossDays($startTs, $endTs, $durationSeconds);
        if (empty($segments)) {
            return [];
        }

        // Enforce strict conservation of allocated seconds (zero rounding inflation)
        $allocatedSum = 0;
        foreach ($segments as $seg) {
            $allocatedSum += (int) ($seg['study_seconds'] ?? 0);
        }

        $diff = $durationSeconds - $allocatedSum;
        if ($diff !== 0 && count($segments) > 0) {
            // Adjust segment with largest wall span to absorb discrepancy
            $largestIdx = 0;
            $largestSpan = -1;
            foreach ($segments as $idx => $seg) {
                $span = $seg['end_ts'] - $seg['start_ts'];
                if ($span > $largestSpan) {
                    $largestSpan = $span;
                    $largestIdx = $idx;
                }
            }
            $segments[$largestIdx]['study_seconds'] = max(0, $segments[$largestIdx]['study_seconds'] + $diff);
        }

        return $segments;
    }

    /**
     * Build the authoritative Progress Radar read model for a student.
     *
     * @param int    $studentId
     * @param string $period '7d' or '14d'
     * @return array
     */
    public function buildRadar(int $studentId, string $period = '7d'): array {
        $this->sourceStatus = [];
        $now = new DateTimeImmutable('now', $this->tz);
        $todayStr = $now->format('Y-m-d');
        $generatedAt = $now->format('Y-m-d H:i:s');

        $periodType = ($period === '14d') ? '14d' : '7d';
        $periodDays = ($periodType === '14d') ? 14 : 7;

        // Current period: complete days ending yesterday
        $currEndStr = $now->modify('-1 day')->format('Y-m-d');
        $currStartStr = $now->modify("-{$periodDays} days")->format('Y-m-d');

        // Prior period: equal duration immediately preceding current period
        $priorEndOffset = $periodDays + 1;
        $priorStartOffset = $periodDays * 2;
        $priorEndStr = $now->modify("-{$priorEndOffset} days")->format('Y-m-d');
        $priorStartStr = $now->modify("-{$priorStartOffset} days")->format('Y-m-d');

        // Up to 8 weekly buckets (56 complete days back from yesterday)
        $historyStartStr = $now->modify('-56 days')->format('Y-m-d');

        // Window boundary timestamps in Asia/Kolkata
        $historyStartTs = (new DateTimeImmutable($historyStartStr . ' 00:00:00', $this->tz))->getTimestamp();
        $currStartTs    = (new DateTimeImmutable($currStartStr . ' 00:00:00', $this->tz))->getTimestamp();
        $currEndTs      = (new DateTimeImmutable($currEndStr . ' 23:59:59', $this->tz))->getTimestamp();
        $priorStartTs   = (new DateTimeImmutable($priorStartStr . ' 00:00:00', $this->tz))->getTimestamp();
        $priorEndTs     = (new DateTimeImmutable($priorEndStr . ' 23:59:59', $this->tz))->getTimestamp();
        $todayStartTs   = (new DateTimeImmutable($todayStr . ' 00:00:00', $this->tz))->getTimestamp();
        $todayEndTs     = (new DateTimeImmutable($todayStr . ' 23:59:59', $this->tz))->getTimestamp();

        // Check student registration date to prevent inventing pre-registration history
        $studentRegDate = null;
        $userData = get_userdata($studentId);
        if ($userData && !empty($userData->user_registered)) {
            try {
                $studentRegDate = (new DateTimeImmutable($userData->user_registered, new DateTimeZone('UTC')))
                    ->setTimezone($this->tz)
                    ->format('Y-m-d');
            } catch (\Exception $e) {
                $studentRegDate = null;
            }
        }

        // Coverage assessment
        $currDaysCovered = 0;
        $priorDaysCovered = 0;
        for ($d = 1; $d <= $periodDays; $d++) {
            $dayDate = $now->modify("-{$d} days")->format('Y-m-d');
            if ($studentRegDate === null || $dayDate >= $studentRegDate) {
                $currDaysCovered++;
            }
        }
        for ($d = $priorEndOffset; $d <= $priorStartOffset; $d++) {
            $dayDate = $now->modify("-{$d} days")->format('Y-m-d');
            if ($studentRegDate === null || $dayDate >= $studentRegDate) {
                $priorDaysCovered++;
            }
        }
        $isPartialCoverage = ($currDaysCovered < $periodDays);
        $coverageLabel = $isPartialCoverage 
            ? "Partial coverage ({$currDaysCovered} / {$periodDays} days recorded since account creation)"
            : "Full coverage ({$periodDays} / {$periodDays} complete days)";

        // ═══════════════════════════════════════════════════════════
        // 1. FOCUS SESSIONS (Deduplication, Splitting & Interval Math)
        // ═══════════════════════════════════════════════════════════
        $rawSessions = $this->getFocusSessions($studentId, $historyStartStr, $todayStr);
        $sessions = $this->deduplicateSessionRows($rawSessions);

        $observedSessionsCount = 0;
        $reconstructedSessionsCount = 0;
        $invalidTimestampSessionsCount = 0;
        $excludedZeroDurationCount = 0;
        $pausedSessionsCount = 0;

        $allEvidenceRefs = [];

        // Daily buckets from historyStartStr to todayStr
        $dailyData = [];
        for ($i = 56; $i >= 0; $i--) {
            $dStr = $now->modify("-{$i} days")->format('Y-m-d');
            $dailyData[$dStr] = [
                'timer_segments'     => [],
                'manual_segments'    => [],
                'timer_session_ids'  => [],
                'manual_session_ids' => [],
                'subject_timer_secs' => [], // subject_id => secs
                'subject_manual_secs'=> [],
                'tests'              => [],
                'resets_count'       => 0,
            ];
        }

        foreach ($sessions as $s) {
            $dur = (int) ($s->duration_seconds ?? 0);
            if ($dur <= 0) {
                $excludedZeroDurationCount++;
                continue;
            }

            $isManual = (int) ($s->is_manual ?? 0) === 1;
            $subjId   = (int) ($s->subject_id ?? 0);

            $compRaw = trim($s->completed_at ?? '');
            if ($compRaw === '' || $compRaw === '0000-00-00 00:00:00') {
                $invalidTimestampSessionsCount++;
                continue;
            }

            try {
                $dtEnd = new DateTimeImmutable($compRaw, $this->tz);
            } catch (\Exception $e) {
                $invalidTimestampSessionsCount++;
                continue;
            }

            $startRaw = trim($s->started_at ?? '');
            $hasObservedStart = ($startRaw !== '' && $startRaw !== '0000-00-00 00:00:00');

            if ($hasObservedStart) {
                try {
                    $dtStart = new DateTimeImmutable($startRaw, $this->tz);
                } catch (\Exception $e) {
                    $invalidTimestampSessionsCount++;
                    continue;
                }
                if ($dtStart > $dtEnd) {
                    $invalidTimestampSessionsCount++;
                    continue;
                }
                $observedSessionsCount++;
            } else {
                $dtStart = $dtEnd->modify("-{$dur} seconds");
                $reconstructedSessionsCount++;
            }

            $startTs = $dtStart->getTimestamp();
            $endTs   = $dtEnd->getTimestamp();

            $wallSpan = max(1, $endTs - $startTs);
            if ($dur < $wallSpan || (int) ($s->pause_count ?? 0) > 0 || (int) ($s->paused_seconds ?? 0) > 0) {
                $pausedSessionsCount++;
            }

            if ($endTs < $historyStartTs || $startTs > $todayEndTs) {
                continue;
            }

            $sid = (int) $s->session_id;
            $subjName = $this->getSubjectNameById($subjId);
            $durMins = round($dur / 60);
            $typeStr = $isManual ? 'Manual' : 'Timer';
            $refStr = "focus_session:{$sid} ({$dtEnd->format('Y-m-d')}, {$durMins}m {$typeStr}, {$subjName})";
            $allEvidenceRefs[] = $refStr;

            $segments = $this->splitIntervalAcrossDays($startTs, $endTs, $dur);

            foreach ($segments as $seg) {
                $segDate = $seg['date'];
                if (isset($dailyData[$segDate])) {
                    if ($isManual) {
                        $dailyData[$segDate]['manual_segments'][] = $seg;
                        $dailyData[$segDate]['manual_session_ids'][] = $sid;
                        if (!isset($dailyData[$segDate]['subject_manual_secs'][$subjId])) {
                            $dailyData[$segDate]['subject_manual_secs'][$subjId] = 0;
                        }
                        $dailyData[$segDate]['subject_manual_secs'][$subjId] += (int) ($seg['study_seconds'] ?? 0);
                    } else {
                        $dailyData[$segDate]['timer_segments'][] = $seg;
                        $dailyData[$segDate]['timer_session_ids'][] = $sid;
                        if (!isset($dailyData[$segDate]['subject_timer_secs'][$subjId])) {
                            $dailyData[$segDate]['subject_timer_secs'][$subjId] = 0;
                        }
                        $dailyData[$segDate]['subject_timer_secs'][$subjId] += (int) ($seg['study_seconds'] ?? 0);
                    }
                }
            }
        }

        // ═══════════════════════════════════════════════════════════
        // 2. TEST SCORES (Academic Assessments & Subject Breakdown)
        // ═══════════════════════════════════════════════════════════
        $allTests = $this->getExtendedTests($studentId, $historyStartStr, $todayStr);
        $testsBySubject = [];

        foreach ($allTests as $t) {
            $attDate = $t->attempt_date;
            $scoreId = (int) $t->score_id;
            $testName = trim($t->test_name_custom ?? '') ?: 'Assessment';
            $pct = round((float) ($t->score_percentage ?? 0), 1);
            $allEvidenceRefs[] = "test_score:{$scoreId} ({$attDate}, {$pct}%, {$testName})";

            if (isset($dailyData[$attDate])) {
                $dailyData[$attDate]['tests'][] = $t;
            }

            // Map test to subjects
            $sId = (int) ($t->subject_id ?? 0);
            if ($sId > 0) {
                $testsBySubject[$sId][] = $t;
            }
        }

        // ═══════════════════════════════════════════════════════════
        // 3. RESETS (Tracked Separately; Excluded from Study-Day Qualifying)
        // ═══════════════════════════════════════════════════════════
        $resets = $this->getResets($studentId, $historyStartStr, $todayStr);
        foreach ($resets as $r) {
            $rDate = $r['date'];
            $allEvidenceRefs[] = "reset_engine:{$rDate}";
            if (isset($dailyData[$rDate])) {
                $dailyData[$rDate]['resets_count']++;
            }
        }

        // ═══════════════════════════════════════════════════════════
        // 4. POWER PLANNER TASKS & REVISION SIGNALS
        // ═══════════════════════════════════════════════════════════
        $plannerSnapshot = $this->getPlannerSnapshot($studentId, $todayStr);

        // ═══════════════════════════════════════════════════════════
        // 5. BUG TRACKER SIGNALS
        // ═══════════════════════════════════════════════════════════
        $bugSignals = $this->getBugTrackerSignals($studentId);

        // ═══════════════════════════════════════════════════════════
        // 6. PERIOD METRICS AGGREGATION (Current vs Prior Period)
        // ═══════════════════════════════════════════════════════════
        $currTimerSegments = [];
        $currManualSegments = [];
        $currTimerSessionIds = [];
        $currManualSessionIds = [];
        $currQualifyingDays = 0;
        $currTestsCount = 0;
        $currSubjectTimerSecs = [];
        $currSubjectManualSecs = [];

        $priorTimerSegments = [];
        $priorManualSegments = [];
        $priorTimerSessionIds = [];
        $priorManualSessionIds = [];
        $priorQualifyingDays = 0;
        $priorTestsCount = 0;

        $dailyTimeline = [];

        // Process daily metrics for current period
        for ($d = $periodDays; $d >= 1; $d--) {
            $dayDate = $now->modify("-{$d} days")->format('Y-m-d');
            $dayInfo = $dailyData[$dayDate] ?? [
                'timer_segments' => [], 'manual_segments' => [],
                'timer_session_ids' => [], 'manual_session_ids' => [],
                'subject_timer_secs' => [], 'subject_manual_secs' => [],
                'tests' => [], 'resets_count' => 0
            ];

            $dTimerSecs  = $this->calculateClusteredStudySeconds($dayInfo['timer_segments']);
            $dManualSecs = $this->calculateClusteredStudySeconds($dayInfo['manual_segments']);
            $dOverlap    = $this->calculateSegmentOverlap($dayInfo['timer_segments'], $dayInfo['manual_segments']);
            $dTestsCount = count($dayInfo['tests']);

            $isQualifying = false;
            $qualReason   = 'none';

            if ($dTestsCount > 0) {
                $isQualifying = true;
                $qualReason = 'test_completed';
            } elseif ($dTimerSecs >= 600) {
                $isQualifying = true;
                $qualReason = 'timer_threshold';
            } elseif ($dManualSecs >= 600) {
                $isQualifying = true;
                $qualReason = 'manual_threshold';
            } elseif ($dOverlap === 0 && ($dTimerSecs + $dManualSecs >= 600)) {
                $isQualifying = true;
                $qualReason = 'combined_threshold';
            }

            if ($isQualifying) {
                $currQualifyingDays++;
            }

            $currTestsCount += $dTestsCount;

            foreach ($dayInfo['timer_segments'] as $seg) { $currTimerSegments[] = $seg; }
            foreach ($dayInfo['manual_segments'] as $seg) { $currManualSegments[] = $seg; }
            foreach ($dayInfo['timer_session_ids'] as $sid) { $currTimerSessionIds[$sid] = true; }
            foreach ($dayInfo['manual_session_ids'] as $sid) { $currManualSessionIds[$sid] = true; }

            foreach ($dayInfo['subject_timer_secs'] as $subId => $sSecs) {
                if (!isset($currSubjectTimerSecs[$subId])) $currSubjectTimerSecs[$subId] = 0;
                $currSubjectTimerSecs[$subId] += $sSecs;
            }
            foreach ($dayInfo['subject_manual_secs'] as $subId => $sSecs) {
                if (!isset($currSubjectManualSecs[$subId])) $currSubjectManualSecs[$subId] = 0;
                $currSubjectManualSecs[$subId] += $sSecs;
            }

            $dayTestsFormatted = [];
            foreach ($dayInfo['tests'] as $dt) {
                $dayTestsFormatted[] = [
                    'score_id'         => (int) $dt->score_id,
                    'test_name'        => trim($dt->test_name_custom ?? '') ?: 'Assessment',
                    'score_percentage' => round((float) ($dt->score_percentage ?? 0), 1),
                    'max_marks'        => (float) ($dt->max_marks ?? 100),
                ];
            }

            $dtObj = new DateTimeImmutable($dayDate . ' 00:00:00', $this->tz);
            $dailyTimeline[] = [
                'date'              => $dayDate,
                'day_name'          => $dtObj->format('D'),
                'day_label'         => $dtObj->format('M d'),
                'timer_seconds'     => $dTimerSecs,
                'timer_minutes'     => round($dTimerSecs / 60),
                'manual_seconds'    => $dManualSecs,
                'manual_minutes'    => round($dManualSecs / 60),
                'is_qualifying'     => $isQualifying,
                'qualifying_reason' => $qualReason,
                'tests'             => $dayTestsFormatted,
                'resets_count'      => $dayInfo['resets_count'],
            ];
        }

        // Process daily metrics for prior period
        for ($d = $priorStartOffset; $d >= $priorEndOffset; $d--) {
            $dayDate = $now->modify("-{$d} days")->format('Y-m-d');
            $dayInfo = $dailyData[$dayDate] ?? [
                'timer_segments' => [], 'manual_segments' => [],
                'timer_session_ids' => [], 'manual_session_ids' => [],
                'tests' => [], 'resets_count' => 0
            ];

            $dTimerSecs  = $this->calculateClusteredStudySeconds($dayInfo['timer_segments']);
            $dManualSecs = $this->calculateClusteredStudySeconds($dayInfo['manual_segments']);
            $dOverlap    = $this->calculateSegmentOverlap($dayInfo['timer_segments'], $dayInfo['manual_segments']);
            $dTestsCount = count($dayInfo['tests']);

            $isQualifying = false;
            if ($dTestsCount > 0 || $dTimerSecs >= 600 || $dManualSecs >= 600 || ($dOverlap === 0 && ($dTimerSecs + $dManualSecs >= 600))) {
                $isQualifying = true;
                $priorQualifyingDays++;
            }

            $priorTestsCount += $dTestsCount;

            foreach ($dayInfo['timer_segments'] as $seg) { $priorTimerSegments[] = $seg; }
            foreach ($dayInfo['manual_segments'] as $seg) { $priorManualSegments[] = $seg; }
            foreach ($dayInfo['timer_session_ids'] as $sid) { $priorTimerSessionIds[$sid] = true; }
            foreach ($dayInfo['manual_session_ids'] as $sid) { $priorManualSessionIds[$sid] = true; }
        }

        // Total clustered study seconds
        $currTimerSecs  = $this->calculateClusteredStudySeconds($currTimerSegments);
        $currManualSecs = $this->calculateClusteredStudySeconds($currManualSegments);
        $currOverlap    = $this->calculateSegmentOverlap($currTimerSegments, $currManualSegments);

        $priorTimerSecs  = $this->calculateClusteredStudySeconds($priorTimerSegments);
        $priorManualSecs = $this->calculateClusteredStudySeconds($priorManualSegments);
        $priorOverlap    = $this->calculateSegmentOverlap($priorTimerSegments, $priorManualSegments);

        $currTimerHours  = round($currTimerSecs / 3600, 1);
        $currManualHours = round($currManualSecs / 3600, 1);
        $priorTimerHours = round($priorTimerSecs / 3600, 1);
        $priorManualHours= round($priorManualSecs / 3600, 1);

        // Absolute change versus prior period
        $timerSecsDiff = $currTimerSecs - $priorTimerSecs;
        $timerHoursDiff = round($timerSecsDiff / 3600, 1);

        if ($priorDaysCovered === 0) {
            $timerChangeLabel = 'No prior period baseline recorded';
            $qualChangeLabel = 'No prior period baseline recorded';
            $qualDaysDiff = null;
        } elseif ($priorTimerSecs === 0) {
            $timerChangeLabel = ($currTimerSecs > 0)
                ? sprintf('+%.1fh (prior period baseline: 0.0h)', $currTimerHours)
                : 'No change (0.0h in both periods)';
            $qualDaysDiff = $currQualifyingDays - $priorQualifyingDays;
            $qualChangeLabel = sprintf('%+d days vs prior period', $qualDaysDiff);
        } else {
            $timerChangeLabel = sprintf('%+.1fh vs prior %d days', $timerHoursDiff, $periodDays);
            $qualDaysDiff = $currQualifyingDays - $priorQualifyingDays;
            $qualChangeLabel = sprintf('%+d days vs prior period', $qualDaysDiff);
        }

        // Today's separated activity
        $todayInfo = $dailyData[$todayStr] ?? [
            'timer_segments' => [], 'manual_segments' => [],
            'timer_session_ids' => [], 'manual_session_ids' => [],
            'tests' => [], 'resets_count' => 0
        ];
        $todayTimerSecs  = $this->calculateClusteredStudySeconds($todayInfo['timer_segments']);
        $todayManualSecs = $this->calculateClusteredStudySeconds($todayInfo['manual_segments']);

        // ═══════════════════════════════════════════════════════════
        // 7. WEEKLY BUCKETS (Up to 8 complete weeks)
        // ═══════════════════════════════════════════════════════════
        $weeklyBuckets = [];
        for ($w = 1; $w <= 8; $w++) {
            $wEndDayOffset = (($w - 1) * 7) + 1;
            $wStartDayOffset = $w * 7;
            $wEndDate = $now->modify("-{$wEndDayOffset} days")->format('Y-m-d');
            $wStartDate = $now->modify("-{$wStartDayOffset} days")->format('Y-m-d');

            $wTimerSegments = [];
            $wManualSegments = [];
            $wQualDays = 0;
            $wTests = [];

            for ($offset = $wStartDayOffset; $offset >= $wEndDayOffset; $offset--) {
                $dKey = $now->modify("-{$offset} days")->format('Y-m-d');
                $dEntry = $dailyData[$dKey] ?? null;
                if ($dEntry) {
                    foreach ($dEntry['timer_segments'] as $seg) { $wTimerSegments[] = $seg; }
                    foreach ($dEntry['manual_segments'] as $seg) { $wManualSegments[] = $seg; }
                    foreach ($dEntry['tests'] as $tItem) { $wTests[] = $tItem; }

                    $tSec = $this->calculateClusteredStudySeconds($dEntry['timer_segments']);
                    $mSec = $this->calculateClusteredStudySeconds($dEntry['manual_segments']);
                    $ovl  = $this->calculateSegmentOverlap($dEntry['timer_segments'], $dEntry['manual_segments']);
                    if (count($dEntry['tests']) > 0 || $tSec >= 600 || $mSec >= 600 || ($ovl === 0 && ($tSec + $mSec >= 600))) {
                        $wQualDays++;
                    }
                }
            }

            $wTimerSecs = $this->calculateClusteredStudySeconds($wTimerSegments);
            $wManualSecs = $this->calculateClusteredStudySeconds($wManualSegments);

            $isWeekCovered = ($studentRegDate === null || $wEndDate >= $studentRegDate);

            // Compute comparable average score if tests present
            $wAvgScore = null;
            if (count($wTests) > 0) {
                $sumPct = 0;
                foreach ($wTests as $wt) { $sumPct += (float) ($wt->score_percentage ?? 0); }
                $wAvgScore = round($sumPct / count($wTests), 1);
            }

            $wStartObj = new DateTimeImmutable($wStartDate . ' 00:00:00', $this->tz);
            $wEndObj   = new DateTimeImmutable($wEndDate . ' 00:00:00', $this->tz);

            $weeklyBuckets[] = [
                'week_index'       => $w,
                'start_date'       => $wStartDate,
                'end_date'         => $wEndDate,
                'label'            => "W{$w} (" . $wStartObj->format('M d') . ' - ' . $wEndObj->format('M d') . ')',
                'timer_minutes'    => round($wTimerSecs / 60),
                'timer_hours'      => round($wTimerSecs / 3600, 1),
                'manual_minutes'   => round($wManualSecs / 60),
                'manual_hours'     => round($wManualSecs / 3600, 1),
                'qualifying_days'  => $wQualDays,
                'tests_count'      => count($wTests),
                'average_score_pct'=> $wAvgScore,
                'is_covered'       => $isWeekCovered,
            ];
        }

        // ═══════════════════════════════════════════════════════════
        // 8. SOURCE AVAILABILITY CHECKS
        // ═══════════════════════════════════════════════════════════
        $focusAvailable   = !isset($this->sourceStatus['focus_sessions']) || $this->sourceStatus['focus_sessions']['status'] === 'ok';
        $scoresAvailable  = !isset($this->sourceStatus['test_scores']) || $this->sourceStatus['test_scores']['status'] === 'ok';
        $plannerAvailable = !isset($this->sourceStatus['universal_tool_states']) || $this->sourceStatus['universal_tool_states']['status'] === 'ok';
        $hasUnavailableSources = (!$focusAvailable || !$scoresAvailable || !$plannerAvailable);

        // ═══════════════════════════════════════════════════════════
        // 9. LATEST RECORDED ASSESSMENT
        // ═══════════════════════════════════════════════════════════
        $latestAssessment = null;
        if (!$scoresAvailable) {
            $latestAssessment = [
                'is_available'             => false,
                'has_assessment'           => false,
                'score_id'                 => null,
                'score_percentage'         => 'Unavailable',
                'score_obtained'           => 'Unavailable',
                'max_marks'                => 'Unavailable',
                'attempt_date'             => 'Unavailable',
                'date'                     => 'Unavailable',
                'test_name'                => 'Unavailable',
                'scope'                    => 'Unavailable',
                'sample_count'             => 'Unavailable',
                'label'                    => 'Assessment data unavailable',
                'comparability_disclaimer' => 'Assessment database query failed or timed out.',
                'status_label'             => 'Source Unavailable',
            ];
        } elseif (!empty($allTests)) {
            $latestT = $allTests[0]; // ordered DESC
            $scopeStr = trim($latestT->test_scope ?? '') ?: (trim($latestT->test_type ?? '') ?: 'General Scope');
            $latestAssessment = [
                'is_available'             => true,
                'has_assessment'           => true,
                'score_id'                 => (int) $latestT->score_id,
                'test_name'                => trim($latestT->test_name_custom ?? '') ?: 'Assessment',
                'test_type'                => trim($latestT->test_type ?? '') ?: 'Standard',
                'scope'                    => $scopeStr,
                'attempt_date'             => $latestT->attempt_date,
                'date'                     => $latestT->attempt_date,
                'score_percentage'         => round((float) ($latestT->score_percentage ?? 0), 1),
                'score_obtained'           => (float) ($latestT->score_obtained ?? 0),
                'max_marks'                => (float) ($latestT->max_marks ?? 100),
                'subject_stream'           => trim($latestT->subject_stream ?? '') ?: 'General',
                'sample_count'             => $currTestsCount,
                'comparability_disclaimer' => 'Matching metadata supports descriptive comparisons across assessments; it does not guarantee identical question difficulty or normalization.',
                'status_label'             => 'Verified Assessment',
                'label'                    => sprintf('%.1f%% on %s (%s, %s)', 
                    (float) ($latestT->score_percentage ?? 0), 
                    trim($latestT->test_name_custom ?? '') ?: 'Assessment', 
                    $latestT->attempt_date,
                    $scopeStr
                ),
            ];
        } else {
            $latestAssessment = [
                'is_available'             => true,
                'has_assessment'           => false,
                'sample_count'             => 0,
                'scope'                    => 'None',
                'date'                     => null,
                'label'                    => 'No recorded assessments in window',
                'comparability_disclaimer' => 'Matching metadata supports descriptive comparisons across assessments; it does not guarantee identical question difficulty or normalization.',
                'status_label'             => 'No Assessments Recorded',
            ];
        }

        // ═══════════════════════════════════════════════════════════
        // 10. SUBJECT VIEW (Exam-Aware: JEE / NEET)
        // ═══════════════════════════════════════════════════════════
        $metaExam = get_user_meta($studentId, 'cnm_target_exam', true);
        $configuredExam = $metaExam ? strtoupper(trim($metaExam)) : 'JEE';

        $subjectNames = ($configuredExam === 'NEET')
            ? ['Physics', 'Chemistry', 'Biology']
            : ['Physics', 'Chemistry', 'Mathematics'];

        $subjectsView = [];
        $plannerSubjects = $plannerSnapshot['subjects_breakdown'] ?? [];

        foreach ($subjectNames as $sName) {
            $sId = $this->getSubjectIdByName($sName);
            $tSecs = $currSubjectTimerSecs[$sId] ?? 0;
            $mSecs = $currSubjectManualSecs[$sId] ?? 0;

            // Planner task stats for this subject
            $pData = $plannerSubjects[$sName] ?? ['total' => 0, 'completed' => 0];

            if (!$scoresAvailable) {
                $subjectsView[] = [
                    'subject_name'         => $sName,
                    'timer_study_seconds'  => $focusAvailable ? $tSecs : 'Unavailable',
                    'timer_study_minutes'  => $focusAvailable ? round($tSecs / 60) : 'Unavailable',
                    'timer_study_hours'    => $focusAvailable ? round($tSecs / 3600, 1) : 'Unavailable',
                    'manual_study_seconds' => $focusAvailable ? $mSecs : 'Unavailable',
                    'manual_study_minutes' => $focusAvailable ? round($mSecs / 60) : 'Unavailable',
                    'manual_study_hours'   => $focusAvailable ? round($mSecs / 3600, 1) : 'Unavailable',
                    'planner_total_tasks'  => $plannerAvailable ? ($pData['total'] ?? 0) : 'Unavailable',
                    'planner_completed'    => $plannerAvailable ? ($pData['completed'] ?? 0) : 'Unavailable',
                    'has_assessment_data'  => false,
                    'recent_scores'        => [],
                    'score_empty_state'    => 'Assessment data unavailable',
                ];
                continue;
            }

            // Academic scores for this subject
            $sScores = [];
            if ($sId > 0 && isset($testsBySubject[$sId])) {
                foreach ($testsBySubject[$sId] as $st) {
                    if ($st->attempt_date >= $currStartStr && $st->attempt_date <= $currEndStr) {
                        $sScope = trim($st->test_scope ?? '') ?: (trim($st->test_type ?? '') ?: 'Subject Assessment');
                        $sScores[] = [
                            'date'             => $st->attempt_date,
                            'test_name'        => trim($st->test_name_custom ?? '') ?: 'Subject Assessment',
                            'score_percentage' => round((float) ($st->score_percentage ?? 0), 1),
                            'marks_obtained'   => (float) ($st->score_obtained ?? 0),
                            'max_marks'        => (float) ($st->max_marks ?? 100),
                            'scope'            => $sScope,
                            'sample_count'     => 1,
                            'is_raw_sectional' => false,
                            'display_score'    => round((float) ($st->score_percentage ?? 0), 1) . '%',
                        ];
                    }
                }
            }

            // Also check multi-subject test columns if subject_id was 0 (JEE/NEET Grand Mocks)
            if (empty($sScores)) {
                foreach ($allTests as $st) {
                    if ($st->attempt_date >= $currStartStr && $st->attempt_date <= $currEndStr) {
                        $colMarks = null;
                        if ($sName === 'Physics' && isset($st->physics_marks) && $st->physics_marks !== null && $st->physics_marks !== '') {
                            $colMarks = (float) $st->physics_marks;
                        } elseif ($sName === 'Chemistry' && isset($st->chemistry_marks) && $st->chemistry_marks !== null && $st->chemistry_marks !== '') {
                            $colMarks = (float) $st->chemistry_marks;
                        } elseif (($sName === 'Mathematics' || $sName === 'Biology') && isset($st->math_bio_marks) && $st->math_bio_marks !== null && $st->math_bio_marks !== '') {
                            $colMarks = (float) $st->math_bio_marks;
                        }

                        if ($colMarks !== null) {
                            // Stop inferring subject percentages from raw sectional marks (max_marks / 3 assumption removed).
                            $compScope = trim($st->test_scope ?? '') ?: (trim($st->test_type ?? '') ?: 'Composite Mock');
                            $sScores[] = [
                                'date'             => $st->attempt_date,
                                'test_name'        => trim($st->test_name_custom ?? '') ?: 'Composite Mock Section',
                                'score_percentage' => null, // Not inferred without verified subject maximum marks
                                'marks_obtained'   => $colMarks,
                                'max_marks'        => null,
                                'scope'            => $compScope,
                                'sample_count'     => 1,
                                'is_raw_sectional' => true,
                                'display_score'    => sprintf('%g marks (raw score, unverified subject maximum)', $colMarks),
                            ];
                        }
                    }
                }
            }

            $hasScores = !empty($sScores);

            $subjectsView[] = [
                'subject_name'         => $sName,
                'timer_study_seconds'  => $focusAvailable ? $tSecs : 'Unavailable',
                'timer_study_minutes'  => $focusAvailable ? round($tSecs / 60) : 'Unavailable',
                'timer_study_hours'    => $focusAvailable ? round($tSecs / 3600, 1) : 'Unavailable',
                'manual_study_seconds' => $focusAvailable ? $mSecs : 'Unavailable',
                'manual_study_minutes' => $focusAvailable ? round($mSecs / 60) : 'Unavailable',
                'manual_study_hours'   => $focusAvailable ? round($mSecs / 3600, 1) : 'Unavailable',
                'planner_total_tasks'  => $plannerAvailable ? ($pData['total'] ?? 0) : 'Unavailable',
                'planner_completed'    => $plannerAvailable ? ($pData['completed'] ?? 0) : 'Unavailable',
                'has_assessment_data'  => $hasScores,
                'recent_scores'        => $sScores,
                'score_empty_state'    => $hasScores ? null : 'No assessment scores recorded for this subject in window',
            ];
        }

        // ═══════════════════════════════════════════════════════════
        // 11. RADAR RULE EVALUATION (Strict Non-Fabrication)
        // ═══════════════════════════════════════════════════════════
        $eligibleForRadar = false;
        $radarData = null;

        // Check if all configured subjects have comparable assessment score rates in current period
        $subjectsWithScores = 0;
        $radarPoints = [];
        if ($scoresAvailable) {
            foreach ($subjectsView as $sItem) {
                if ($sItem['has_assessment_data'] && !empty($sItem['recent_scores'])) {
                    $firstScore = $sItem['recent_scores'][0];
                    if ($firstScore['score_percentage'] !== null) {
                        $subjectsWithScores++;
                        $radarPoints[] = [
                            'subject' => $sItem['subject_name'],
                            'score'   => $firstScore['score_percentage'],
                        ];
                    }
                }
            }

            if ($subjectsWithScores >= 3) {
                $eligibleForRadar = true;
                $radarData = [
                    'points'     => $radarPoints,
                    'scale'      => '0-100%',
                    'data_source'=> 'Verified subject assessment score submissions',
                ];
            }
        }

        $radarIneligibilityReason = !$scoresAvailable
            ? 'Assessment score records are temporarily unavailable.'
            : 'More comparable assessment results are needed for a subject radar.';

        $radarRuleTechnicalStandard = 'Radar visualization requires at least 3 comparable academic assessment dimensions evaluated on an identical scoring scale. Combining dissimilar metrics (such as timer hours, task counts, and exam percentages) onto a single radial axis produces misleading impressions of progress. Your progress is instead accurately displayed below through dedicated subject rows and longitudinal trend streams.';

        // ═══════════════════════════════════════════════════════════
        // 12. EVIDENCE-BACKED INSIGHTS (Max 3 Observations + 1 Action)
        // ═══════════════════════════════════════════════════════════
        $observations = [];

        // Observation 1: Study time & volume trajectory
        $obs1Citations = array_slice($allEvidenceRefs, 0, 5);
        if (!$focusAvailable) {
            $observations[] = [
                'title'              => 'Study Time & Volume',
                'statement'          => 'Focus session records are temporarily unavailable from the database. Study hours and active day counts cannot be evaluated.',
                'period'             => "{$currStartStr} → {$currEndStr}",
                'sample_size'        => 'Unavailable',
                'evidence_citations' => [],
                'limitations'        => 'Focus session query failed or timed out.',
            ];
        } elseif ($currTimerSecs >= 3600) {
            $observations[] = [
                'title'              => 'Recorded Study Volume',
                'statement'          => sprintf('You logged %.1fh of timed focus study across %d complete days, compared to %.1fh in the prior period.', $currTimerHours, $periodDays, $priorTimerHours),
                'period'             => "{$currStartStr} → {$currEndStr}",
                'sample_size'        => count($currTimerSessionIds) . ' timer session(s)',
                'evidence_citations' => $obs1Citations,
                'limitations'        => 'Timer duration records active study intervals; it does not measure comprehension depth or retention.',
            ];
        } elseif ($currTimerSecs > 0) {
            $observations[] = [
                'title'              => 'Emerging Study Volume',
                'statement'          => sprintf('You recorded %dm of timed study in this period. Prior period recorded %.1fh.', round($currTimerSecs / 60), $priorTimerHours),
                'period'             => "{$currStartStr} → {$currEndStr}",
                'sample_size'        => count($currTimerSessionIds) . ' session(s)',
                'evidence_citations' => $obs1Citations,
                'limitations'        => 'Intervals reflect active sessions; small sample sizes preclude trend generalizations.',
            ];
        } else {
            $observations[] = [
                'title'              => 'No Qualifying Timer Study',
                'statement'          => sprintf('No timer-recorded study sessions were detected during the %d complete days of this period.', $periodDays),
                'period'             => "{$currStartStr} → {$currEndStr}",
                'sample_size'        => '0 sessions',
                'evidence_citations' => [],
                'limitations'        => 'Unrecorded off-platform study cannot be reflected in dashboard analytics.',
            ];
        }

        // Observation 2: Active Consistency
        if (!$focusAvailable || !$scoresAvailable) {
            $observations[] = [
                'title'              => 'Study Day Consistency',
                'statement'          => 'Consistency metrics cannot be evaluated because underlying activity sources are unavailable.',
                'period'             => "{$currStartStr} → {$currEndStr}",
                'sample_size'        => 'Unavailable',
                'evidence_citations' => [],
                'limitations'        => 'Requires functional focus session and test score data sources.',
            ];
        } else {
            $observations[] = [
                'title'              => 'Study Day Consistency',
                'statement'          => sprintf('%d of %d days met the qualifying study threshold (≥10m study or ≥1 assessment), vs %d in the prior period.', $currQualifyingDays, $periodDays, $priorQualifyingDays),
                'period'             => "{$currStartStr} → {$currEndStr}",
                'sample_size'        => "{$currQualifyingDays} / {$periodDays} days",
                'evidence_citations' => array_slice($allEvidenceRefs, 0, 6),
                'limitations'        => 'Resets and sub-10-minute fragments are excluded from study-day qualification.',
            ];
        }

        // Observation 3: Academic Assessment Coverage or Subject Balance
        if (!$scoresAvailable) {
            $observations[] = [
                'title'              => 'Academic Assessment Evidence',
                'statement'          => 'Assessment score records are temporarily unavailable from the database. Academic progress cannot be evaluated.',
                'period'             => "{$currStartStr} → {$currEndStr}",
                'sample_size'        => 'Unavailable',
                'evidence_citations' => [],
                'limitations'        => 'Assessment database query failed or timed out.',
            ];
        } elseif ($currTestsCount > 0 && $latestAssessment['has_assessment']) {
            $observations[] = [
                'title'              => 'Academic Assessment Evidence',
                'statement'          => sprintf('Recorded %d assessment(s) in window. Latest result: %s.', $currTestsCount, $latestAssessment['label']),
                'period'             => "{$currStartStr} → {$currEndStr}",
                'sample_size'        => "{$currTestsCount} test submission(s)",
                'evidence_citations' => ["test_score:{$latestAssessment['score_id']}"],
                'limitations'        => 'Score comparability across tests of varying syllabus scope or difficulty is descriptive, not standardized.',
            ];
        } else {
            $observations[] = [
                'title'              => 'Academic Assessment Evidence',
                'statement'          => 'No completed mock tests or assessment scores were recorded in this evaluation window.',
                'period'             => "{$currStartStr} → {$currEndStr}",
                'sample_size'        => '0 assessments',
                'evidence_citations' => [],
                'limitations'        => 'Academic progress cannot be verified without recorded test scores.',
            ];
        }

        // Suggested Next Action
        $suggestedAction = null;
        if (!$plannerAvailable) {
            $suggestedAction = [
                'title'        => 'Planner Data Unavailable',
                'description'  => 'Unable to retrieve today’s scheduled tasks. Please check planner connectivity.',
                'action_label' => 'Open Power Planner',
                'action_url'   => '#refocus-power-planner',
                'rationale'    => 'Current task status cannot be confirmed while planner source is unavailable.',
            ];
        } else {
            $todayPending = (int) ($plannerSnapshot['today_pending_tasks'] ?? 0);
            $totalPlanner = (int) ($plannerSnapshot['total_scheduled_tasks'] ?? 0);

            if ($todayPending > 0) {
                $suggestedAction = [
                    'title'        => 'Execute Today’s Scheduled Tasks',
                    'description'  => "You have {$todayPending} pending task(s) on today’s schedule. Complete them in a dedicated Focus Block.",
                    'action_label' => 'Start Focus Block',
                    'action_url'   => '#focus-block',
                    'rationale'    => "Focusing on today's pending planner tasks converts scheduled intent into verified execution.",
                ];
            } elseif ($totalPlanner === 0) {
                $suggestedAction = [
                    'title'        => 'Populate Your Power Planner',
                    'description'  => 'No tasks are currently scheduled. Build your daily missions to create traceable progress signals.',
                    'action_label' => 'Open Power Planner',
                    'action_url'   => '#refocus-power-planner',
                    'rationale'    => 'Structured daily planning provides the foundation for consistent longitudinal rhythm.',
                ];
            } elseif (!$latestAssessment['has_assessment']) {
                $suggestedAction = [
                    'title'        => 'Log Recent Assessment Score',
                    'description'  => 'Submit your latest mock test score to activate academic subject tracking.',
                    'action_label' => 'Record Test Score',
                    'action_url'   => '#refocus-rank-snapshot',
                    'rationale'    => 'Assessment submissions bridge behavioral consistency with academic performance signals.',
                ];
            } else {
                $suggestedAction = [
                    'title'        => 'Maintain Rhythm With a Focus Block',
                    'description'  => 'Your planner is on track. Lock in another 25-minute deep-work session to sustain compound momentum.',
                    'action_label' => 'Launch Focus Block',
                    'action_url'   => '#focus-block',
                    'rationale'    => 'Consistent daily focus execution drives durable learning gains over time.',
                ];
            }
        }

        // Summary cards with source availability checks
        $qualDaysAvailable = ($focusAvailable && $scoresAvailable);

        // ═══════════════════════════════════════════════════════════
        // 13. FINAL READ MODEL PAYLOAD
        // ═══════════════════════════════════════════════════════════
        return [
            'meta' => [
                'student_id'             => $studentId,
                'period_type'            => $periodType,
                'period_days'            => $periodDays,
                'generated_at'           => $generatedAt,
                'timezone'               => 'Asia/Kolkata',
                'calculation_version'    => '1.0.0',
                'has_unavailable_sources'=> $hasUnavailableSources,
                'current_period'         => [
                    'start_date' => $currStartStr,
                    'end_date'   => $currEndStr,
                    'label'      => "Last {$periodDays} complete days",
                ],
                'prior_period'           => [
                    'start_date' => $priorStartStr,
                    'end_date'   => $priorEndStr,
                    'label'      => "Previous {$periodDays} complete days",
                ],
                'today_date'             => $todayStr,
                'student_registered_date'=> $studentRegDate,
                'coverage'               => [
                    'current_days_covered' => $currDaysCovered,
                    'prior_days_covered'   => $priorDaysCovered,
                    'is_partial'           => $isPartialCoverage,
                    'label'                => $coverageLabel,
                ],
            ],
            'summary' => [
                'timer_study' => [
                    'is_available'            => $focusAvailable,
                    'current_seconds'         => $focusAvailable ? $currTimerSecs : null,
                    'current_hours'           => $focusAvailable ? $currTimerHours : 'Unavailable',
                    'prior_seconds'           => $focusAvailable ? $priorTimerSecs : null,
                    'prior_hours'             => $focusAvailable ? $priorTimerHours : 'Unavailable',
                    'absolute_change_seconds' => $focusAvailable ? $timerSecsDiff : null,
                    'absolute_change_hours'   => $focusAvailable ? $timerHoursDiff : 'Unavailable',
                    'change_label'            => $focusAvailable ? $timerChangeLabel : 'Unavailable',
                    'current_sessions_count'  => $focusAvailable ? count($currTimerSessionIds) : 'Unavailable',
                    'prior_sessions_count'    => $focusAvailable ? count($priorTimerSessionIds) : 'Unavailable',
                    'display_value'           => $focusAvailable ? number_format($currTimerHours, 1) . 'h' : 'Unavailable',
                ],
                'manual_study' => [
                    'is_available'             => $focusAvailable,
                    'current_seconds'          => $focusAvailable ? $currManualSecs : null,
                    'current_hours'            => $focusAvailable ? $currManualHours : 'Unavailable',
                    'prior_seconds'            => $focusAvailable ? $priorManualSecs : null,
                    'prior_hours'              => $focusAvailable ? $priorManualHours : 'Unavailable',
                    'current_sessions_count'   => $focusAvailable ? count($currManualSessionIds) : 'Unavailable',
                    'potential_overlap_seconds'=> $focusAvailable ? $currOverlap : null,
                    'overlap_disclosed'        => $focusAvailable ? ($currOverlap > 0) : false,
                    'overlap_note'             => $focusAvailable
                        ? (($currOverlap > 0) ? "{$currOverlap}s potential overlap with timer sessions" : 'No detected interval overlap')
                        : 'Focus session source unavailable',
                ],
                'qualifying_study_days' => [
                    'is_available'  => $qualDaysAvailable,
                    'current_count' => $qualDaysAvailable ? $currQualifyingDays : 'Unavailable',
                    'total_days'    => $periodDays,
                    'prior_count'   => $qualDaysAvailable ? $priorQualifyingDays : 'Unavailable',
                    'change_days'   => $qualDaysAvailable ? $qualDaysDiff : 'Unavailable',
                    'change_label'  => $qualDaysAvailable ? $qualChangeLabel : 'Unavailable',
                    'display_value' => $qualDaysAvailable ? "{$currQualifyingDays} / {$periodDays} days" : 'Unavailable',
                    'definition'    => 'Days with ≥10m timer or manual study, or ≥1 completed assessment (resets excluded)',
                ],
                'latest_assessment' => $latestAssessment,
                'today_planning' => [
                    'is_available'           => $plannerAvailable,
                    'today_pending_tasks'    => $plannerAvailable ? (int) ($plannerSnapshot['today_pending_tasks'] ?? 0) : 'Unavailable',
                    'today_completed_tasks'  => $plannerAvailable ? (int) ($plannerSnapshot['today_completed_tasks'] ?? 0) : 'Unavailable',
                    'today_total_tasks'      => $plannerAvailable ? (int) ($plannerSnapshot['today_total_tasks'] ?? 0) : 'Unavailable',
                    'today_timer_seconds'    => $focusAvailable ? $todayTimerSecs : 'Unavailable',
                    'today_manual_seconds'   => $focusAvailable ? $todayManualSecs : 'Unavailable',
                    'all_time_pending_tasks' => $plannerAvailable ? (int) ($plannerSnapshot['pending_tasks'] ?? 0) : 'Unavailable',
                    'all_time_total_tasks'   => $plannerAvailable ? (int) ($plannerSnapshot['total_scheduled_tasks'] ?? 0) : 'Unavailable',
                    'display_value'          => $plannerAvailable ? (int) ($plannerSnapshot['today_pending_tasks'] ?? 0) . ' pending' : 'Unavailable',
                    'note'                   => 'Today is tracked separately from complete historical periods.',
                ],
                'learning_disclaimer' => 'More logged study time does not automatically indicate better learning or retention.',
            ],
            'progress_over_time' => [
                'daily_timeline'    => $dailyTimeline,
                'weekly_buckets'    => $weeklyBuckets,
                'metrics_available' => [
                    'timer_study'       => ['unit' => 'mins', 'title' => 'Timer-Recorded Study Minutes'],
                    'qualifying_days'   => ['unit' => 'days', 'title' => 'Days with Recorded Activity'],
                    'assessment_scores' => ['unit' => '%', 'title' => 'Assessment Score History'],
                ],
            ],
            'subject_view' => [
                'configured_exam'     => $configuredExam,
                'subjects'            => $subjectsView,
                'separation_note'     => 'Study allocation is tracked from focus sessions and planner tasks; academic results reflect verified assessment score submissions.',
                'academic_disclaimer' => 'Matching metadata (exam, test type, scope) supports descriptive comparisons across assessments; it does not guarantee identical question difficulty or normalization.',
            ],
            'revision_and_mistakes' => [
                'revision_tasks' => [
                    'has_revision'    => $plannerAvailable && ((int) ($plannerSnapshot['revision_tasks_total'] ?? 0) > 0),
                    'total_scheduled' => $plannerAvailable ? (int) ($plannerSnapshot['revision_tasks_total'] ?? 0) : 'Unavailable',
                    'completed'       => $plannerAvailable ? (int) ($plannerSnapshot['revision_tasks_completed'] ?? 0) : 'Unavailable',
                    'pending'         => $plannerAvailable ? (int) ($plannerSnapshot['revision_tasks_pending'] ?? 0) : 'Unavailable',
                    'today_scheduled' => $plannerAvailable ? (int) ($plannerSnapshot['today_revision_total'] ?? 0) : 'Unavailable',
                    'today_completed' => $plannerAvailable ? (int) ($plannerSnapshot['today_revision_completed'] ?? 0) : 'Unavailable',
                    'today_pending'   => $plannerAvailable ? (int) ($plannerSnapshot['today_revision_pending'] ?? 0) : 'Unavailable',
                    'source'          => 'wp_cnm_universal_tool_states:power_planner',
                ],
                'recorded_bug_categories' => [
                    'has_bugs'   => !empty($bugSignals),
                    'categories' => $bugSignals,
                    'total_count'=> array_sum(array_column($bugSignals, 'count')),
                    'source'     => 'wp_cnm_universal_tool_states:bug_tracker / wp_cnm_cognitive_bugs',
                ],
                'disclaimers' => [
                    'Historical follow-through, recurrence rates, and correction speeds are not calculated because longitudinal correction timestamps are not persisted.',
                    'Behavioural bug labels reflect study habits, not academic mistake classifications.',
                ],
            ],
            'radar_evaluation' => [
                'eligible'             => $eligibleForRadar,
                'radar_data'           => $radarData,
                'ineligibility_reason' => $radarIneligibilityReason,
                'technical_standard'   => $radarRuleTechnicalStandard,
            ],
            'insights' => [
                'observations'     => $observations,
                'suggested_action' => $suggestedAction,
            ],
            'evidence_details' => [
                'source_status'            => $this->sourceStatus,
                'has_unavailable_sources'  => $hasUnavailableSources,
                'coverage_summary'         => $coverageLabel,
                'all_evidence_references'  => $allEvidenceRefs,
                'timing_audit' => [
                    'observed_timestamp_sessions'     => $observedSessionsCount,
                    'reconstructed_interval_sessions' => $reconstructedSessionsCount,
                    'invalid_timestamp_sessions'      => $invalidTimestampSessionsCount,
                    'excluded_zero_duration_sessions' => $excludedZeroDurationCount,
                    'paused_sessions_count'           => $pausedSessionsCount,
                    'manual_timer_overlap_seconds'    => $currOverlap,
                    'deduplication_mode'              => 'Clustered net duration with physical wall-span cap (estimated active allocation)',
                    'overlap_disclosure'              => 'Exact pause sub-intervals are not persisted. When multiple sessions overlap, net durations are summed and capped by the physical cluster wall span; individual sub-interval allocations represent estimates.',
                    'subject_attribution_rule'        => 'Subject totals record direct logged focus duration for each subject. Daily and period totals apply clustered deduplication capped by wall span to eliminate concurrent timer inflation.',
                ],
                'calculation_definitions' => [
                    'qualifying_study_day'    => 'Days with ≥10m timer or manual study, or ≥1 completed assessment. Resets are tracked separately and excluded.',
                    'clustered_deduplication' => 'Overlapping session intervals are merged onto a single timeline and capped by the cluster wall span to prevent double-counting simultaneous logs.',
                    'comparability_rule'      => 'Score-rate comparisons require matching examination, test type, and syllabus scope. Dissimilar tests are not extrapolated, and matching metadata supports descriptive comparisons rather than equal difficulty.',
                    'radar_rule'              => 'Radar visualization requires at least 3 comparable academic assessment dimensions evaluated on an identical scoring scale. Combining dissimilar metrics onto a single radial axis is disallowed.',
                ],
            ],
        ];
    }

    /**
     * Query test scores with all available metadata columns.
     *
     * @param int    $studentId
     * @param string $startStr
     * @param string $todayStr
     * @return array
     */
    protected function getExtendedTests(int $studentId, string $startStr, string $todayStr): array {
        $cols = $this->getTableColumns($this->db->prefix . 'cnm_test_scores');
        if (empty($cols)) {
            $this->sourceStatus['test_scores'] = [
                'status' => 'source_unavailable',
                'error'  => 'Table wp_cnm_test_scores missing or not readable',
            ];
            return [];
        }

        $hasTestType  = in_array('test_type', $cols, true) ? 'test_type' : "'' AS test_type";
        $hasTestScope = in_array('test_scope', $cols, true) ? 'test_scope' : "'' AS test_scope";
        $hasStream    = in_array('subject_stream', $cols, true) ? 'subject_stream' : "'' AS subject_stream";
        $hasMaxMarks  = in_array('max_marks', $cols, true) ? 'max_marks' : '100.0 AS max_marks';
        $hasName      = in_array('test_name_custom', $cols, true) ? 'test_name_custom' : "'' AS test_name_custom";
        $hasSubjId    = in_array('subject_id', $cols, true) ? 'subject_id' : '0 AS subject_id';
        $hasPhysics   = in_array('physics_marks', $cols, true) ? 'physics_marks' : 'NULL AS physics_marks';
        $hasChem      = in_array('chemistry_marks', $cols, true) ? 'chemistry_marks' : 'NULL AS chemistry_marks';
        $hasMathBio   = in_array('math_bio_marks', $cols, true) ? 'math_bio_marks' : 'NULL AS math_bio_marks';

        $query = $this->db->prepare(
            "SELECT score_id, {$hasName}, score_percentage, score_obtained, {$hasMaxMarks}, {$hasStream}, attempt_date, {$hasTestType}, {$hasTestScope}, {$hasSubjId}, {$hasPhysics}, {$hasChem}, {$hasMathBio}
             FROM {$this->db->prefix}cnm_test_scores 
             WHERE student_id = %d AND attempt_date >= %s AND attempt_date <= %s
             ORDER BY attempt_date DESC, score_id DESC",
            $studentId, $startStr, $todayStr
        );

        return $this->safeQuery($query, 'test_scores') ?: [];
    }

    /**
     * Retrieve bug tracker categories from cognitive bugs and tool state.
     *
     * @param int $studentId
     * @return array
     */
    protected function getBugTrackerSignals(int $studentId): array {
        $categoriesCount = [];

        // 1. From wp_cnm_cognitive_bugs if table exists
        $cols = $this->getTableColumns($this->db->prefix . 'cnm_cognitive_bugs');
        if (!empty($cols)) {
            $query = $this->db->prepare(
                "SELECT category, count(*) as count FROM {$this->db->prefix}cnm_cognitive_bugs WHERE student_id = %d GROUP BY category",
                $studentId
            );
            $rows = $this->safeQuery($query, 'cognitive_bugs') ?: [];
            foreach ($rows as $r) {
                $cat = trim($r->category ?? '');
                if ($cat !== '') {
                    $categoriesCount[$cat] = ($categoriesCount[$cat] ?? 0) + (int) $r->count;
                }
            }
        }

        // 2. From wp_cnm_universal_tool_states (bug_tracker)
        $query = $this->db->prepare(
            "SELECT data FROM {$this->db->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'bug_tracker'",
            $studentId
        );
        $rows = $this->safeQuery($query, 'universal_tool_states') ?: [];
        foreach ($rows as $r) {
            if (!empty($r->data)) {
                $bData = json_decode($r->data, true) ?: [];
                if (isset($bData['behaviors']) && is_array($bData['behaviors'])) {
                    foreach ($bData['behaviors'] as $beh) {
                        $behName = trim((string) $beh);
                        if ($behName !== '') {
                            $categoriesCount[$behName] = ($categoriesCount[$behName] ?? 0) + 1;
                        }
                    }
                }
                if (isset($bData['cause']) && is_string($bData['cause'])) {
                    $causeName = trim($bData['cause']);
                    if ($causeName !== '') {
                        $categoriesCount[$causeName] = ($categoriesCount[$causeName] ?? 0) + 1;
                    }
                }
            }
        }

        $res = [];
        foreach ($categoriesCount as $cat => $cnt) {
            $res[] = ['category' => $cat, 'count' => $cnt];
        }

        usort($res, function($a, $b) {
            return $b['count'] <=> $a['count'];
        });

        return $res;
    }

    /**
     * Map subject ID to human-readable name.
     *
     * @param int $subjectId
     * @return string
     */
    protected function getSubjectNameById(int $subjectId): string {
        switch ($subjectId) {
            case 1: return 'Mathematics';
            case 2: return 'Physics';
            case 3: return 'Chemistry';
            case 4: return 'Biology';
            default: return 'General Study';
        }
    }

    /**
     * Map subject name to database subject ID.
     *
     * @param string $subjectName
     * @return int
     */
    protected function getSubjectIdByName(string $subjectName): int {
        switch (strtolower(trim($subjectName))) {
            case 'mathematics':
            case 'math':
                return 1;
            case 'physics':
                return 2;
            case 'chemistry':
                return 3;
            case 'biology':
                return 4;
            default:
                return 0;
        }
    }
}
