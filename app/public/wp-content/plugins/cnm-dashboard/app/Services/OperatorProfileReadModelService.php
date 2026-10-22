<?php
namespace CNM\Dashboard\Services;

use DateTimeImmutable;
use DateTimeZone;
use wpdb;

/**
 * OperatorProfileReadModelService
 *
 * Deterministic, evidence-based read model for the Operator Profile V1.
 * Aggregates verified study activity over the previous 14 complete Asia/Kolkata days,
 * tracks today's in-progress activity separately, reflects current planner state,
 * and derives actionable observations with traceable citations.
 *
 * Design Constraints:
 * - No personality archetypes, fake confidence percentages, or peer comparisons.
 * - Strict interval deduplication for timer and manual sessions.
 * - Distinct handling of observed timestamps vs. reconstructed intervals.
 * - Explicit proportional slicing of intervals crossing midnight/window boundaries in Asia/Kolkata.
 * - Defensible comparability metadata required before any academic score trend claim.
 * - Score-rate differences expressed strictly in percentage points.
 * - Manual study time kept strictly separate with disclosed potential overlap.
 * - 100% deterministic local computation; zero paid AI dependencies.
 */
class OperatorProfileReadModelService {
    protected wpdb $db;
    protected DateTimeZone $tz;
    protected array $sourceStatus = [];
    protected array $tableColumnCache = [];

    public function __construct() {
        global $wpdb;
        $this->db = $wpdb;
        $this->tz = new DateTimeZone('Asia/Kolkata');
        $this->sourceStatus = [
            'identity_audits'       => ['status' => 'ok', 'error' => null],
            'focus_sessions'        => ['status' => 'ok', 'error' => null],
            'test_scores'           => ['status' => 'ok', 'error' => null],
            'universal_tool_states' => ['status' => 'ok', 'error' => null],
        ];
    }

    /**
     * Get the current source availability status.
     *
     * @return array
     */
    public function getSourceStatus(): array {
        return $this->sourceStatus;
    }

    /**
     * Inspect and cache column names for a database table.
     *
     * @param string $tableName
     * @return array
     */
    public function getTableColumns(string $tableName): array {
        if (isset($this->tableColumnCache[$tableName])) {
            return $this->tableColumnCache[$tableName];
        }

        $this->db->last_error = '';
        $cols = $this->db->get_col("DESCRIBE {$tableName}", 0);
        if (!empty($this->db->last_error) || empty($cols)) {
            $this->tableColumnCache[$tableName] = [];
            return [];
        }

        $this->tableColumnCache[$tableName] = array_map('strtolower', $cols);
        return $this->tableColumnCache[$tableName];
    }

    /**
     * Execute a database query with error capture and source status reporting.
     *
     * @param string $query
     * @param string $sourceKey
     * @param bool   $isSingleRow
     * @return mixed
     */
    protected function safeQuery(string $query, string $sourceKey, bool $isSingleRow = false) {
        $this->db->last_error = '';
        $result = $isSingleRow ? $this->db->get_row($query) : $this->db->get_results($query);

        if (!empty($this->db->last_error)) {
            $this->sourceStatus[$sourceKey] = [
                'status' => 'source_unavailable',
                'error'  => $this->db->last_error,
            ];
            return $isSingleRow ? null : [];
        }

        if (!isset($this->sourceStatus[$sourceKey]) || $this->sourceStatus[$sourceKey]['status'] !== 'source_unavailable') {
            $this->sourceStatus[$sourceKey] = [
                'status' => 'ok',
                'error'  => null,
            ];
        }

        return $result;
    }

    /**
     * Build the deterministic Operator Profile read model for a student.
     *
     * @param int $studentId
     * @return array
     */
    public function buildProfile(int $studentId): array {
        $now = new DateTimeImmutable('now', $this->tz);
        $todayStr = $now->format('Y-m-d');
        
        // Previous 14 complete days (yesterday backwards 14 days)
        $yesterday = $now->modify('-1 day');
        $histEndStr = $yesterday->format('Y-m-d');
        $histStart = $now->modify('-14 days');
        $histStartStr = $histStart->format('Y-m-d');

        // Preceding 14 complete days (prior to previous 14 days)
        $precedingEndStr = $now->modify('-15 days')->format('Y-m-d');
        $precedingStartStr = $now->modify('-28 days')->format('Y-m-d');

        // Window boundary timestamps for precise clipping in Asia/Kolkata
        $histStartTs  = (new DateTimeImmutable($histStartStr . ' 00:00:00', $this->tz))->getTimestamp();
        $histEndTs    = (new DateTimeImmutable($histEndStr . ' 23:59:59', $this->tz))->getTimestamp();
        $todayStartTs = (new DateTimeImmutable($todayStr . ' 00:00:00', $this->tz))->getTimestamp();
        $todayEndTs   = (new DateTimeImmutable($todayStr . ' 23:59:59', $this->tz))->getTimestamp();

        // 1. Student Identity Statement (Student-authored, separate from observations)
        $identity = $this->getStudentIdentity($studentId);

        // 2. Focus Sessions (Reconciled fields: session_id, duration_seconds, is_manual, completion_status)
        // Deduplicate session identifiers immediately on query
        $rawSessions = $this->getFocusSessions($studentId, $histStartStr, $todayStr);
        $sessions = $this->deduplicateSessionRows($rawSessions);

        $observedSessionsCount = 0;
        $reconstructedSessionsCount = 0;
        $invalidTimestampSessionsCount = 0;
        $excludedZeroDurationCount = 0;
        $pausedSessionsCount = 0;

        $histTimerSegments = [];
        $histManualSegments = [];
        $histTimerSessions = [];
        $histManualSessions = [];

        $todayTimerSegments = [];
        $todayManualSegments = [];
        $todayTimerSessions = [];
        $todayManualSessions = [];

        $allEvidenceRefs = [];

        // Daily breakdown map for 14 historical complete days
        $dailyBuckets = [];
        for ($i = 14; $i >= 1; $i--) {
            $dStr = $now->modify("-{$i} days")->format('Y-m-d');
            $dailyBuckets[$dStr] = [
                'timer_segments'     => [],
                'manual_segments'    => [],
                'timer_session_ids'  => [],
                'manual_session_ids' => [],
                'tests_count'        => 0,
                'test_ids'           => [],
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

            // Handle invalid/missing timestamps explicitly rather than silently inventing an observed interval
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

                // If started_at is after completed_at, timestamp is invalid
                if ($dtStart > $dtEnd) {
                    $invalidTimestampSessionsCount++;
                    continue;
                }

                $observedSessionsCount++;
            } else {
                // started_at is not recorded; explicitly reconstructed from completed_at - duration_seconds
                $dtStart = $dtEnd->modify("-{$dur} seconds");
                $reconstructedSessionsCount++;
            }

            $startTs = $dtStart->getTimestamp();
            $endTs = $dtEnd->getTimestamp();

            // Check if pauses occurred within the session
            $wallSpan = max(1, $endTs - $startTs);
            if ($dur < $wallSpan || (int) ($s->pause_count ?? 0) > 0 || (int) ($s->paused_seconds ?? 0) > 0) {
                $pausedSessionsCount++;
            }

            // Exclude sessions entirely outside our entire evaluation range
            if ($endTs < $histStartTs || $startTs > $todayEndTs) {
                continue;
            }

            $sid = (int) $s->session_id;
            $refId = "focus_session:{$sid}";
            $allEvidenceRefs[] = $refId;

            // Split session across midnight boundaries in Asia/Kolkata
            $segments = $this->splitIntervalAcrossDays($startTs, $endTs, $dur);

            foreach ($segments as $seg) {
                $segDate = $seg['date'];

                if ($segDate === $todayStr) {
                    if ($isManual) {
                        $todayManualSegments[] = $seg;
                        $todayManualSessions[] = $s;
                    } else {
                        $todayTimerSegments[] = $seg;
                        $todayTimerSessions[] = $s;
                    }
                } elseif (isset($dailyBuckets[$segDate])) {
                    if ($isManual) {
                        $histManualSegments[] = $seg;
                        $histManualSessions[] = $s;
                        $dailyBuckets[$segDate]['manual_segments'][] = $seg;
                        $dailyBuckets[$segDate]['manual_session_ids'][] = $sid;
                    } else {
                        $histTimerSegments[] = $seg;
                        $histTimerSessions[] = $s;
                        $dailyBuckets[$segDate]['timer_segments'][] = $seg;
                        $dailyBuckets[$segDate]['timer_session_ids'][] = $sid;
                    }
                }
            }
        }

        // Calculate clustered active study seconds honoring duration_seconds (estimated active allocation)
        $histTimerMergedSecs   = $this->calculateClusteredStudySeconds($histTimerSegments);
        $histManualMergedSecs  = $this->calculateClusteredStudySeconds($histManualSegments);
        $todayTimerMergedSecs  = $this->calculateClusteredStudySeconds($todayTimerSegments);
        $todayManualMergedSecs = $this->calculateClusteredStudySeconds($todayManualSegments);

        // Detect and disclose potential overlap between timer sessions and manual logs
        $manualTimerOverlapSecs = $this->calculateSegmentOverlap($histTimerSegments, $histManualSegments);

        // 3. Tests (Reconciled fields: score_id, score_percentage, attempt_date)
        // Previous 14 complete days vs preceding 14 complete days; keep today separate
        $allTests = $this->getTests($studentId, $precedingStartStr, $todayStr);
        $todayTests = [];
        $previous14Tests = [];
        $preceding14Tests = [];

        foreach ($allTests as $t) {
            $attDate = $t->attempt_date;
            $allEvidenceRefs[] = "test_score:{$t->score_id}";

            if ($attDate === $todayStr) {
                $todayTests[] = $t;
            } elseif ($attDate >= $histStartStr && $attDate <= $histEndStr) {
                $previous14Tests[] = $t;
                if (isset($dailyBuckets[$attDate])) {
                    $dailyBuckets[$attDate]['tests_count']++;
                    $dailyBuckets[$attDate]['test_ids'][] = (int) $t->score_id;
                }
            } elseif ($attDate >= $precedingStartStr && $attDate <= $precedingEndStr) {
                $preceding14Tests[] = $t;
            }
        }

        // 4. Resets (Tracked separately; removed from qualifying study-day eligibility)
        $resets = $this->getResets($studentId, $histStartStr, $todayStr);
        $totalResetsCount = 0;
        foreach ($resets as $r) {
            $allEvidenceRefs[] = "reset_engine:{$r['date']}";
            if (isset($dailyBuckets[$r['date']])) {
                $dailyBuckets[$r['date']]['resets_count']++;
                $totalResetsCount++;
            }
        }

        // 5. Daily Breakdown for 14 complete historical days
        $dailyBreakdown = [];
        $qualifyingDaysCount = 0;
        $qualifyingEvidenceRefs = [];

        foreach ($dailyBuckets as $dayDate => $dayData) {
            $dayTimerSecs   = $this->calculateClusteredStudySeconds($dayData['timer_segments']);
            $dayManualSecs  = $this->calculateClusteredStudySeconds($dayData['manual_segments']);
            $dayTests       = $dayData['tests_count'];
            $dayResets      = $dayData['resets_count'];
            $dayOverlapSecs = $this->calculateSegmentOverlap($dayData['timer_segments'], $dayData['manual_segments']);

            // Qualifying study day eligibility:
            // 1. Resets are EXCLUDED from qualifying study-day eligibility.
            // 2. Do not add timer and manual minutes to cross threshold when overlap makes sum uncertain.
            $isQualifying = false;
            $qualReason   = 'none';

            if ($dayTests > 0) {
                $isQualifying = true;
                $qualReason = 'test_completed';
            } elseif ($dayTimerSecs >= 600) {
                $isQualifying = true;
                $qualReason = 'timer_threshold';
            } elseif ($dayManualSecs >= 600) {
                $isQualifying = true;
                $qualReason = 'manual_threshold';
            } elseif ($dayOverlapSecs === 0 && ($dayTimerSecs + $dayManualSecs >= 600)) {
                // Confirmed zero overlap between timer and manual intervals guarantees >= 600s study
                $isQualifying = true;
                $qualReason = 'combined_disjoint';
            } else {
                // Below 600s or overlap makes the combined total uncertain
                $isQualifying = false;
                $qualReason = ($dayTimerSecs + $dayManualSecs >= 600) ? 'overlap_uncertain' : 'below_threshold';
            }

            if ($isQualifying) {
                $qualifyingDaysCount++;
                if ($dayTests > 0) {
                    foreach ($dayData['test_ids'] as $tid) {
                        $qualifyingEvidenceRefs[] = "test_score:{$tid}";
                    }
                }
                if ($dayTimerSecs >= 600 || ($dayOverlapSecs === 0 && $dayTimerSecs > 0)) {
                    foreach (array_unique($dayData['timer_session_ids']) as $sid) {
                        $qualifyingEvidenceRefs[] = "focus_session:{$sid}";
                    }
                }
                if ($dayManualSecs >= 600 || ($dayOverlapSecs === 0 && $dayManualSecs > 0)) {
                    foreach (array_unique($dayData['manual_session_ids']) as $sid) {
                        $qualifyingEvidenceRefs[] = "focus_session:{$sid}";
                    }
                }
            }

            $dailyBreakdown[] = [
                'date' => $dayDate,
                'is_qualifying' => $isQualifying,
                'qualification_reason' => $qualReason,
                'timer_seconds' => $dayTimerSecs,
                'timer_minutes' => (int) round($dayTimerSecs / 60),
                'manual_seconds' => $dayManualSecs,
                'manual_minutes' => (int) round($dayManualSecs / 60),
                'manual_timer_overlap_seconds' => $dayOverlapSecs,
                'tests_count' => $dayTests,
                'resets_count' => $dayResets, // kept separate!
            ];
        }
        $qualifyingEvidenceRefs = array_values(array_unique($qualifyingEvidenceRefs));

        // Deduplicate session object references for count reporting
        $uniqueHistTimerSessions   = $this->deduplicateSessionRows($histTimerSessions);
        $uniqueHistManualSessions  = $this->deduplicateSessionRows($histManualSessions);
        $uniqueTodayTimerSessions  = $this->deduplicateSessionRows($todayTimerSessions);
        $uniqueTodayManualSessions = $this->deduplicateSessionRows($todayManualSessions);

        // 6. Current Planner Snapshot (Clearly labelled as current state)
        $planner = $this->getPlannerSnapshot($studentId, $todayStr);
        foreach ($planner['evidence_task_ids'] as $tid) {
            $allEvidenceRefs[] = "planner_task:{$tid}";
        }

        // 7. Academic Assessment Evaluation (Strict comparability rule; previous 14d vs preceding 14d)
        $academic = $this->evaluateAcademicProgress($studentId, $previous14Tests, $preceding14Tests, $todayTests);

        // 8. One Evidence-Backed Observation & One Practical Next Action
        $observation = $this->generateObservation(
            $uniqueHistTimerSessions,
            $uniqueHistManualSessions,
            $histTimerMergedSecs,
            $histManualMergedSecs,
            $qualifyingDaysCount,
            $planner,
            $academic,
            $qualifyingEvidenceRefs
        );
        $nextAction = $this->generateNextAction($planner, $observation, $todayTimerMergedSecs + $todayManualMergedSecs);

        return [
            'meta' => [
                'calculation_version' => '1.0.0',
                'timezone' => 'Asia/Kolkata',
                'generated_at' => $now->format('c'),
                'observation_window' => [
                    'historical_start' => $histStartStr,
                    'historical_end' => $histEndStr,
                    'window_days' => 14,
                    'preceding_start' => $precedingStartStr,
                    'preceding_end' => $precedingEndStr,
                    'today' => $todayStr,
                ],
            ],
            'source_status' => $this->sourceStatus,
            'student_identity' => $identity,
            'recorded_study' => [
                'historical_14_days' => [
                    'timer_seconds' => $histTimerMergedSecs,
                    'timer_hours' => round($histTimerMergedSecs / 3600, 1),
                    'timer_sessions_count' => count($uniqueHistTimerSessions),
                    'manual_seconds' => $histManualMergedSecs,
                    'manual_hours' => round($histManualMergedSecs / 3600, 1),
                    'manual_sessions_count' => count($uniqueHistManualSessions),
                    'total_recorded_hours' => round(($histTimerMergedSecs + $histManualMergedSecs) / 3600, 1),
                    'qualifying_study_days_count' => $qualifyingDaysCount,
                    'qualifying_study_days' => $qualifyingDaysCount,
                    'qualifying_days_ratio' => "{$qualifyingDaysCount} / 14 days",
                    'daily_breakdown' => $dailyBreakdown,
                    'resets_count' => $totalResetsCount,
                ],
                'today' => [
                    'date' => $todayStr,
                    'timer_seconds' => $todayTimerMergedSecs,
                    'timer_hours' => round($todayTimerMergedSecs / 3600, 1),
                    'timer_sessions_count' => count($uniqueTodayTimerSessions),
                    'manual_seconds' => $todayManualMergedSecs,
                    'manual_hours' => round($todayManualMergedSecs / 3600, 1),
                    'manual_sessions_count' => count($uniqueTodayManualSessions),
                    'sessions_count' => count($uniqueTodayTimerSessions) + count($uniqueTodayManualSessions),
                    'total_study_seconds' => $todayTimerMergedSecs + $todayManualMergedSecs,
                    'total_recorded_hours' => round(($todayTimerMergedSecs + $todayManualMergedSecs) / 3600, 1),
                ],
            ],
            'timing_audit' => [
                'observed_timestamp_sessions' => $observedSessionsCount,
                'reconstructed_interval_sessions' => $reconstructedSessionsCount,
                'invalid_timestamp_sessions' => $invalidTimestampSessionsCount,
                'excluded_zero_duration_sessions' => $excludedZeroDurationCount,
                'paused_sessions_count' => $pausedSessionsCount,
                'manual_timer_overlap_seconds' => $manualTimerOverlapSecs,
                'allocation_method' => 'estimated_active_allocation',
                'has_persisted_active_intervals' => false,
                'pause_accounting_note' => 'duration_seconds captures net active focus. Because exact sub-interval pause timestamps are not persisted, interval deduplication represents estimated active allocation. Combined timer and manual totals carry unresolved overlap and are reported separately.',
                'resets_summary' => [
                    'total_resets_14d' => $totalResetsCount,
                    'resets_excluded_from_study_days' => true,
                ],
            ],
            'current_planning_snapshot' => [
                'label' => 'Current Planner State',
                'note' => 'Reflects current planner configuration. Task block timestamps are not historically tracked.',
                'today_date' => $planner['today_date'],
                'today_total_tasks' => $planner['today_total_tasks'],
                'today_completed_tasks' => $planner['today_completed_tasks'],
                'today_pending_tasks' => $planner['today_pending_tasks'],
                'today_revision_tasks_total' => $planner['today_revision_tasks_total'],
                'today_revision_tasks_completed' => $planner['today_revision_tasks_completed'],
                'today_revision_tasks_pending' => $planner['today_revision_tasks_pending'],
                'all_dates_total_tasks' => $planner['total_tasks'],
                'all_dates_completed_tasks' => $planner['completed_tasks'],
                'all_dates_pending_tasks' => $planner['pending_tasks'],
                'total_scheduled_tasks' => $planner['total_tasks'],
                'completed_tasks' => $planner['completed_tasks'],
                'pending_tasks' => $planner['pending_tasks'],
                'completion_rate_pct' => $planner['completion_rate_pct'],
                'revision_tasks_total' => $planner['revision_total'],
                'revision_tasks_completed' => $planner['revision_completed'],
                'revision_tasks_pending' => $planner['revision_pending'],
                'subjects_breakdown' => $planner['subjects'],
            ],
            'academic_assessments' => $academic,
            'evidence_observation' => $observation,
            'suggested_action' => $nextAction,
            'evidence_meta' => [
                'sample_sizes' => [
                    'timer_sessions_14d' => count($uniqueHistTimerSessions),
                    'manual_sessions_14d' => count($uniqueHistManualSessions),
                    'tests_14d' => count($previous14Tests),
                    'today_tests' => count($todayTests),
                    'planner_tasks_current' => $planner['total_tasks'],
                ],
                'coverage' => "14 complete days ({$histStartStr} to {$histEndStr} Asia/Kolkata) plus today ({$todayStr})",
                'all_evidence_references' => array_values(array_unique($allEvidenceRefs)),
                'qualifying_evidence_references' => $qualifyingEvidenceRefs,
                'limitations' => [
                    'Planner task blocks reflect current state only; completion timestamps and rescheduling dates are not persisted.',
                    'Manual study entries represent self-reported duration without timer verification or pause tracking.',
                    'Sub-interval pause timestamps are not persisted; clustered deduplication represents an estimated active allocation with unresolved overlap.',
                    'Timer and manual study hours are reported separately; their sum is not published as unique study time.',
                    'Resets are excluded from study-day qualification and tracked separately.',
                    'Sessions spanning midnight in Asia/Kolkata are split proportionally across days.',
                    'Academic assessments show score history and descriptive differences only; matching max_marks does not prove equivalent difficulty or marking schemes.',
                ],
            ],
        ];
    }

    /**
     * Retrieve student-written identity statement from wp_cnm_identity_audits.
     *
     * @param int $studentId
     * @return array|null
     */
    protected function getStudentIdentity(int $studentId): ?array {
        $cols = $this->getTableColumns($this->db->prefix . 'cnm_identity_audits');
        if (empty($cols)) {
            $this->sourceStatus['identity_audits'] = [
                'status' => 'source_unavailable',
                'error'  => 'Table wp_cnm_identity_audits missing or not readable',
            ];
            return null;
        }

        $orderCol = in_array('updated_at', $cols, true) ? 'updated_at' : (in_array('created_at', $cols, true) ? 'created_at' : 'audit_id');
        $query = $this->db->prepare(
            "SELECT identity_statement, belief_category, {$orderCol} AS updated_at 
             FROM {$this->db->prefix}cnm_identity_audits 
             WHERE student_id = %d AND identity_statement IS NOT NULL AND identity_statement != ''
             ORDER BY {$orderCol} DESC, audit_id DESC LIMIT 1",
            $studentId
        );

        $row = $this->safeQuery($query, 'identity_audits', true);
        if ($row && !empty(trim($row->identity_statement))) {
            return [
                'statement' => trim($row->identity_statement),
                'category' => $row->belief_category ?: 'General',
                'updated_at' => $row->updated_at,
                'source' => 'wp_cnm_identity_audits',
            ];
        }
        return null;
    }

    /**
     * Query completed/recorded focus sessions within window.
     *
     * @param int    $studentId
     * @param string $startStr
     * @param string $todayStr
     * @return array
     */
    protected function getFocusSessions(int $studentId, string $startStr, string $todayStr): array {
        $cols = $this->getTableColumns($this->db->prefix . 'cnm_focus_sessions');
        if (empty($cols)) {
            $this->sourceStatus['focus_sessions'] = [
                'status' => 'source_unavailable',
                'error'  => 'Table wp_cnm_focus_sessions missing or not readable',
            ];
            return [];
        }

        $hasPausedSecs = in_array('paused_seconds', $cols, true) ? 'paused_seconds' : '0 AS paused_seconds';
        $hasPauseCount = in_array('pause_count', $cols, true) ? 'pause_count' : '0 AS pause_count';
        $hasStartedAt  = in_array('started_at', $cols, true) ? 'started_at' : 'NULL AS started_at';

        $query = $this->db->prepare(
            "SELECT session_id, duration_seconds, planned_duration_seconds, {$hasStartedAt}, completed_at, is_manual, completion_status, {$hasPauseCount}, {$hasPausedSecs}
             FROM {$this->db->prefix}cnm_focus_sessions 
             WHERE student_id = %d AND completed_at >= %s AND completed_at <= %s
             ORDER BY completed_at ASC, session_id ASC",
            $studentId, $startStr . ' 00:00:00', $todayStr . ' 23:59:59'
        );

        return $this->safeQuery($query, 'focus_sessions') ?: [];
    }

    /**
     * Query test attempts in window with schema column verification.
     *
     * @param int    $studentId
     * @param string $startStr
     * @param string $todayStr
     * @return array
     */
    protected function getTests(int $studentId, string $startStr, string $todayStr): array {
        $cols = $this->getTableColumns($this->db->prefix . 'cnm_test_scores');
        if (empty($cols)) {
            $this->sourceStatus['test_scores'] = [
                'status' => 'source_unavailable',
                'error'  => 'Table wp_cnm_test_scores missing or not readable',
            ];
            return [];
        }

        $hasTestType  = in_array('test_type', $cols, true) ? 'test_type' : "'Standard' AS test_type";
        $hasTestScope = in_array('test_scope', $cols, true) ? 'test_scope' : "'General' AS test_scope";
        $hasStream    = in_array('subject_stream', $cols, true) ? 'subject_stream' : "'General' AS subject_stream";
        $hasMaxMarks  = in_array('max_marks', $cols, true) ? 'max_marks' : '100.0 AS max_marks';
        $hasName      = in_array('test_name_custom', $cols, true) ? 'test_name_custom' : "'' AS test_name_custom";
        $hasManual    = in_array('is_manual', $cols, true) ? 'is_manual' : '0 AS is_manual';

        $query = $this->db->prepare(
            "SELECT score_id, {$hasName}, score_percentage, score_obtained, {$hasMaxMarks}, {$hasStream}, attempt_date, {$hasManual}, {$hasTestType}, {$hasTestScope}
             FROM {$this->db->prefix}cnm_test_scores 
             WHERE student_id = %d AND attempt_date >= %s AND attempt_date <= %s
             ORDER BY attempt_date DESC, score_id DESC",
            $studentId, $startStr, $todayStr
        );

        return $this->safeQuery($query, 'test_scores') ?: [];
    }

    /**
     * Query completed resets in window.
     *
     * @param int    $studentId
     * @param string $startStr
     * @param string $todayStr
     * @return array
     */
    protected function getResets(int $studentId, string $startStr, string $todayStr): array {
        $query = $this->db->prepare(
            "SELECT data FROM {$this->db->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'reset_engine'",
            $studentId
        );
        $row = $this->safeQuery($query, 'universal_tool_states', true);
        $resets = [];
        if ($row && !empty($row->data)) {
            $d = json_decode($row->data, true);
            foreach ($d['history'] ?? [] as $h) {
                $date = $h['date'] ?? (!empty($h['completed_at']) ? substr($h['completed_at'], 0, 10) : null);
                if ($date && $date >= $startStr && $date <= $todayStr) {
                    $resets[] = [
                        'date' => $date,
                        'completed_at' => $h['completed_at'] ?? null,
                    ];
                }
            }
        }
        return $resets;
    }

    /**
     * Aggregate current planning snapshot from Universal Tool States.
     *
     * @param int         $studentId
     * @param string|null $todayDate
     * @return array
     */
    public function getPlannerSnapshot(int $studentId, ?string $todayDate = null): array {
        if ($todayDate === null) {
            $now = new DateTimeImmutable('now', $this->tz);
            $todayDate = $now->format('Y-m-d');
        }

        $query = $this->db->prepare(
            "SELECT data FROM {$this->db->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'power_planner'",
            $studentId
        );
        $row = $this->safeQuery($query, 'universal_tool_states', true);

        $data = [];
        if ($row && !empty($row->data)) {
            $data = json_decode($row->data, true) ?: [];
        }

        return $this->computePlannerMetrics($data, $todayDate);
    }

    /**
     * Compute planner metrics distinguishing today's schedule from all-date totals.
     *
     * @param array  $plannerData
     * @param string $todayDate
     * @return array
     */
    public function computePlannerMetrics(array $plannerData, string $todayDate): array {
        $total = 0;
        $completed = 0;
        $pending = 0;
        $revTotal = 0;
        $revCompleted = 0;
        $revPending = 0;
        $subjects = [];
        $evidenceTaskIds = [];

        $todayTotal = 0;
        $todayCompleted = 0;
        $todayPending = 0;
        $todayRevTotal = 0;
        $todayRevCompleted = 0;
        $todayRevPending = 0;

        $planner = $plannerData['planner'] ?? [];
        foreach ($planner as $date => $day) {
            $isToday = ($date === $todayDate);
            foreach ($day['blocks'] ?? [] as $b) {
                $total++;
                $id = $b['id'] ?? 'unknown';
                $evidenceTaskIds[] = $id;

                $status = strtolower(trim($b['status'] ?? ''));
                $isDone = ($status === 'completed');
                if ($isDone) {
                    $completed++;
                } else {
                    $pending++;
                }

                $type = strtolower(trim($b['task_type'] ?? ''));
                $isRev = ($type === 'revision');
                if ($isRev) {
                    $revTotal++;
                    if ($isDone) {
                        $revCompleted++;
                    } else {
                        $revPending++;
                    }
                }

                $subj = trim($b['subject'] ?? 'Other');
                if ($subj !== '') {
                    if (!isset($subjects[$subj])) {
                        $subjects[$subj] = ['total' => 0, 'completed' => 0];
                    }
                    $subjects[$subj]['total']++;
                    if ($isDone) {
                        $subjects[$subj]['completed']++;
                    }
                }

                if ($isToday) {
                    $todayTotal++;
                    if ($isDone) {
                        $todayCompleted++;
                    } else {
                        $todayPending++;
                    }
                    if ($isRev) {
                        $todayRevTotal++;
                        if ($isDone) {
                            $todayRevCompleted++;
                        } else {
                            $todayRevPending++;
                        }
                    }
                }
            }
        }

        $rate = $total > 0 ? round(($completed / $total) * 100, 1) : null;

        return [
            'today_date' => $todayDate,
            'today_total_tasks' => $todayTotal,
            'today_completed_tasks' => $todayCompleted,
            'today_pending_tasks' => $todayPending,
            'today_revision_tasks_total' => $todayRevTotal,
            'today_revision_tasks_completed' => $todayRevCompleted,
            'today_revision_tasks_pending' => $todayRevPending,
            'total_tasks' => $total,
            'completed_tasks' => $completed,
            'pending_tasks' => $pending,
            'completion_rate_pct' => $rate,
            'revision_total' => $revTotal,
            'revision_completed' => $revCompleted,
            'revision_pending' => $revPending,
            'subjects' => $subjects,
            'evidence_task_ids' => array_slice($evidenceTaskIds, 0, 10),
        ];
    }

    /**
     * Helper to format a test list for presentation.
     *
     * @param array $tests
     * @return array
     */
    protected function formatTestList(array $tests): array {
        $formatted = [];
        foreach ($tests as $t) {
            $formatted[] = [
                'score_id'   => $t->score_id,
                'name'       => !empty($t->test_name_custom) ? $t->test_name_custom : 'Assessment #' . $t->score_id,
                'date'       => $t->attempt_date,
                'score_pct'  => (float) $t->score_percentage,
                'stream'     => $t->subject_stream ?: 'General',
                'test_type'  => $t->test_type ?: 'Standard',
                'test_scope' => $t->test_scope ?: 'General',
                'max_marks'  => (float) $t->max_marks,
                'is_manual'  => (int) ($t->is_manual ?? 0) === 1,
            ];
        }
        return $formatted;
    }

    /**
     * Evaluate academic assessments: compares previous 14 complete days against preceding 14 complete days.
     * Keeps today's tests strictly separate.
     * Reports descriptive differences only; does not claim proven academic improvement.
     *
     * @param int        $studentId
     * @param array      $previous14Tests Tests from T-14d to T-1d
     * @param array      $preceding14Tests Tests from T-28d to T-15d
     * @param array|null $todayTests Tests from today (T)
     * @return array
     */
    public function evaluateAcademicProgress(int $studentId, array $previous14Tests, array $preceding14Tests, ?array $todayTests = null): array {
        $formattedPrevious  = $this->formatTestList($previous14Tests);
        $formattedPreceding = $this->formatTestList($preceding14Tests);
        $formattedToday     = $this->formatTestList($todayTests ?: []);

        // Group tests into cohorts: requires exam stream, test_type, test_scope, max_marks, and is_manual
        $recentCohorts = [];
        foreach ($previous14Tests as $t) {
            $stream = strtolower(trim($t->subject_stream ?? ''));
            $type   = strtolower(trim($t->test_type ?? ''));
            $scope  = strtolower(trim($t->test_scope ?? ''));
            $maxM   = (float) ($t->max_marks ?? 0);
            $isMan  = (int) ($t->is_manual ?? 0);

            if ($stream === '' || $type === '' || $scope === '' || $maxM <= 0) {
                continue;
            }

            $sig = sprintf('%s|%s|%s|%.2f|%d', $stream, $type, $scope, $maxM, $isMan);
            if (!isset($recentCohorts[$sig])) {
                $recentCohorts[$sig] = [
                    'scores' => [],
                    'meta'   => [
                        'exam'            => $t->subject_stream,
                        'assessment_type' => $t->test_type,
                        'subject_scope'   => $t->test_scope,
                        'max_marks'       => $maxM,
                        'is_manual'       => $isMan === 1,
                    ],
                ];
            }
            $recentCohorts[$sig]['scores'][] = (float) $t->score_percentage;
        }

        $priorCohorts = [];
        foreach ($preceding14Tests as $t) {
            $stream = strtolower(trim($t->subject_stream ?? ''));
            $type   = strtolower(trim($t->test_type ?? ''));
            $scope  = strtolower(trim($t->test_scope ?? ''));
            $maxM   = (float) ($t->max_marks ?? 0);
            $isMan  = (int) ($t->is_manual ?? 0);

            if ($stream === '' || $type === '' || $scope === '' || $maxM <= 0) {
                continue;
            }

            $sig = sprintf('%s|%s|%s|%.2f|%d', $stream, $type, $scope, $maxM, $isMan);
            if (!isset($priorCohorts[$sig])) {
                $priorCohorts[$sig] = [
                    'scores' => [],
                ];
            }
            $priorCohorts[$sig]['scores'][] = (float) $t->score_percentage;
        }

        // Cohort matching requires >= 2 comparable tests in BOTH windows
        $hasComparableCohort = false;
        $trendDir = 'unknown';
        $deltaPercentagePoints = null;
        $matchedCohortMeta = null;
        $note = 'Score history displayed without comparative trend claims. Establishing comparable trends requires verified matching exam stream, assessment type, subject scope, scoring scale, and difficulty parity across both 14-day evaluation windows.';

        foreach ($recentCohorts as $sig => $rData) {
            if (count($rData['scores']) >= 2 && isset($priorCohorts[$sig]) && count($priorCohorts[$sig]['scores']) >= 2) {
                $curAvg = array_sum($rData['scores']) / count($rData['scores']);
                $priorAvg = array_sum($priorCohorts[$sig]['scores']) / count($priorCohorts[$sig]['scores']);
                $deltaPercentagePoints = round($curAvg - $priorAvg, 1);

                $hasComparableCohort = true;
                $matchedCohortMeta = $rData['meta'];

                if ($deltaPercentagePoints >= 2.0) {
                    $trendDir = 'improving';
                } elseif ($deltaPercentagePoints <= -2.0) {
                    $trendDir = 'declining';
                } else {
                    $trendDir = 'stable';
                }

                $sign = $deltaPercentagePoints >= 0 ? '+' : '';
                $note = sprintf(
                    'Descriptive score rate difference of %s%.1f percentage points across comparable %s %s assessments (%s, max marks %.0f). Note: Differences are observational; matching max marks does not prove identical test difficulty or syllabus parity.',
                    $sign,
                    $deltaPercentagePoints,
                    $matchedCohortMeta['exam'],
                    $matchedCohortMeta['assessment_type'],
                    $matchedCohortMeta['subject_scope'],
                    $matchedCohortMeta['max_marks']
                );
                break;
            }
        }

        return [
            'recent_tests'            => $formattedPrevious,
            'today_tests'             => $formattedToday,
            'prior_tests'             => $formattedPreceding,
            'can_claim_trend'         => false, // Academic improvement is unproven; descriptive difference only
            'has_comparable_cohort'   => $hasComparableCohort,
            'claim_type'              => $hasComparableCohort ? 'descriptive_difference' : 'none',
            'trend_direction'         => $trendDir,
            'delta_percentage_points' => $deltaPercentagePoints,
            'comparability_metadata'  => $matchedCohortMeta,
            'note'                    => $note,
            'limitations'             => 'Identical max_marks does not prove equivalent test difficulty, syllabus coverage, or marking scheme across test dates.',
        ];
    }

    /**
     * Derive one single evidence-backed observation from real execution data.
     * Cites actual qualifying sessions and tests; keeps timer and manual study time strictly separate.
     *
     * @param array $timerSessions
     * @param array $manualSessions
     * @param int   $timerSecs
     * @param int   $manualSecs
     * @param int   $qualifyingDays
     * @param array $planner
     * @param array $academic
     * @param array $qualifyingEvidenceRefs
     * @return array
     */
    public function generateObservation(
        array $timerSessions,
        array $manualSessions,
        int $timerSecs,
        int $manualSecs,
        int $qualifyingDays,
        array $planner,
        array $academic,
        array $qualifyingEvidenceRefs = []
    ): array {
        $totalSessions = count($timerSessions) + count($manualSessions);

        if ($totalSessions === 0 && $qualifyingDays === 0) {
            return [
                'title'              => 'No Qualifying Activity Recorded',
                'statement'          => 'No qualifying study sessions or assessments have been recorded in the past 14 days. As you log focus sessions or complete assessments, your study pattern and pace will appear here.',
                'evidence_citations' => [],
                'sample_size'        => '0 qualifying sessions in 14-day window',
                'confidence'         => 'insufficient_data',
            ];
        }

        // Time of day concentration for timer sessions
        if (count($timerSessions) >= 3) {
            $morningCount = 0;
            $afternoonCount = 0;
            $eveningCount = 0;
            $morningCitations = [];

            foreach ($timerSessions as $s) {
                $dt = !empty($s->started_at) ? new DateTimeImmutable($s->started_at, $this->tz) : new DateTimeImmutable($s->completed_at, $this->tz);
                $hour = (int) $dt->format('H');
                if ($hour >= 5 && $hour < 12) {
                    $morningCount++;
                    $morningCitations[] = "focus_session:{$s->session_id}";
                } elseif ($hour >= 12 && $hour < 18) {
                    $afternoonCount++;
                } else {
                    $eveningCount++;
                }
            }

            if ($morningCount >= 2 && $morningCount >= ($afternoonCount + $eveningCount)) {
                $pct = round(($morningCount / count($timerSessions)) * 100);
                return [
                    'title'              => 'Morning Execution Concentration',
                    'statement'          => sprintf('%d of %d (%d%%) timer-recorded focus sessions were executed during morning hours (05:00–12:00), indicating morning is your primary study window.', $morningCount, count($timerSessions), $pct),
                    'evidence_citations' => array_slice(array_unique($morningCitations), 0, 5),
                    'sample_size'        => sprintf('%d timer sessions across 14 complete days', count($timerSessions)),
                    'confidence'         => 'supported_by_data',
                ];
            }
        }

        $timerHrs  = number_format(round($timerSecs / 3600, 1), 1);
        $manualHrs = number_format(round($manualSecs / 3600, 1), 1);
        $citations = !empty($qualifyingEvidenceRefs) ? array_slice($qualifyingEvidenceRefs, 0, 5) : [];

        // High consistency observation (>= 7 qualifying study days)
        if ($qualifyingDays >= 7) {
            return [
                'title'              => 'High Study Frequency',
                'statement'          => sprintf('Recorded qualifying study activity on %d of the last 14 days (%s hrs timer study, %s hrs manually reported).', $qualifyingDays, $timerHrs, $manualHrs),
                'evidence_citations' => $citations,
                'sample_size'        => sprintf('%d qualifying days out of 14', $qualifyingDays),
                'confidence'         => 'supported_by_data',
            ];
        }

        // Moderate / Sparse activity observation
        return [
            'title'              => 'Emerging Study Rhythm',
            'statement'          => sprintf('Recorded qualifying study activity on %d of the last 14 days (%s hrs timer study, %s hrs manually reported across %d session(s)).', $qualifyingDays, $timerHrs, $manualHrs, $totalSessions),
            'evidence_citations' => $citations,
            'sample_size'        => sprintf('%d qualifying days out of 14', $qualifyingDays),
            'confidence'         => 'supported_by_data',
        ];
    }

    /**
     * Generate one concrete, practical next action tied to execution reality.
     * Evaluates a 6-case matrix across today's scheduled tasks and recorded study.
     * Never states tasks are complete solely because pending == 0.
     *
     * @param array $planner
     * @param array $observation
     * @param int   $todayRecordedSecs
     * @return array
     */
    public function generateNextAction(array $planner, array $observation, int $todayRecordedSecs): array {
        $todayTotal   = (int) ($planner['today_total_tasks'] ?? 0);
        $todayPending = (int) ($planner['today_pending_tasks'] ?? 0);
        $hrs = round($todayRecordedSecs / 3600, 1);

        // Case A: Pending tasks scheduled today (today_pending > 0)
        if ($todayPending > 0) {
            if ($todayRecordedSecs === 0) {
                return [
                    'title'        => 'Launch Your Scheduled Study Task',
                    'description'  => sprintf('You have %d pending task(s) scheduled for today. Start a Focus Block session to build execution momentum.', $todayPending),
                    'action_label' => 'Start Focus Block',
                    'action_url'   => '#focus-block',
                ];
            } else {
                return [
                    'title'        => 'Continue Today\'s Study Queue',
                    'description'  => sprintf('You have logged %s hour(s) today with %d pending task(s) remaining for today. Start a Focus Block session to continue.', $hrs, $todayPending),
                    'action_label' => 'Start Focus Block',
                    'action_url'   => '#focus-block',
                ];
            }
        }

        // Case B: Tasks scheduled today, ALL completed (today_total > 0 && today_pending === 0)
        if ($todayTotal > 0 && $todayPending === 0) {
            if ($todayRecordedSecs === 0) {
                return [
                    'title'        => 'Today\'s Scheduled Tasks Marked Done',
                    'description'  => sprintf('All %d task(s) scheduled for today are marked completed, though no timer or study sessions were recorded today. Review your work or plan ahead in Power Planner.', $todayTotal),
                    'action_label' => 'Open Power Planner',
                    'action_url'   => '#refocus-planner',
                ];
            } else {
                return [
                    'title'        => 'Today\'s Scheduled Tasks Complete',
                    'description'  => sprintf('All %d task(s) scheduled for today are completed and you have logged %s hour(s) of study. Review your wins or plan ahead in Power Planner.', $todayTotal, $hrs),
                    'action_label' => 'Open Power Planner',
                    'action_url'   => '#refocus-planner',
                ];
            }
        }

        // Case C: No tasks scheduled today (today_total === 0)
        // (Never say tasks are complete solely because pending == 0!)
        if ($todayRecordedSecs === 0) {
            return [
                'title'        => 'Plan Today\'s Study Session',
                'description'  => 'No study tasks are currently scheduled for today. Add your priority topic in Power Planner to guide your study block.',
                'action_label' => 'Open Power Planner',
                'action_url'   => '#refocus-planner',
            ];
        } else {
            return [
                'title'        => 'Log or Plan Today\'s Study Topics',
                'description'  => sprintf('You have logged %s hour(s) of study today with no tasks scheduled in Power Planner. Add topics in Power Planner to organize your upcoming sessions.', $hrs),
                'action_label' => 'Open Power Planner',
                'action_url'   => '#refocus-planner',
            ];
        }
    }

    /**
     * Split a time interval across midnight calendar days in Asia/Kolkata and allocate study seconds proportionally.
     *
     * @param int $startTs
     * @param int $endTs
     * @param int $durationSeconds
     * @return array Array of segments: ['date' => 'YYYY-MM-DD', 'start_ts' => int, 'end_ts' => int, 'study_seconds' => int]
     */
    public function splitIntervalAcrossDays(int $startTs, int $endTs, int $durationSeconds): array {
        if ($endTs <= $startTs || $durationSeconds <= 0) {
            return [];
        }

        $dtS = (new DateTimeImmutable('@' . $startTs))->setTimezone($this->tz);
        $dtE = (new DateTimeImmutable('@' . $endTs))->setTimezone($this->tz);

        $curDay = $dtS->setTime(0, 0, 0);
        $endDay = $dtE->setTime(0, 0, 0);

        $totalWallSpan = max(1, $endTs - $startTs);
        $segments = [];

        while ($curDay <= $endDay) {
            $dayStartTs = $curDay->getTimestamp();
            $nextDay = $curDay->modify('+1 day');
            $dayEndTs = $nextDay->getTimestamp();

            $segStart = max($startTs, $dayStartTs);
            $segEnd   = min($endTs, $dayEndTs);

            if ($segEnd > $segStart) {
                $segWallSpan = $segEnd - $segStart;
                $segStudySecs = (int) round($durationSeconds * ($segWallSpan / $totalWallSpan));
                $segments[] = [
                    'date' => $curDay->format('Y-m-d'),
                    'start_ts' => $segStart,
                    'end_ts' => $segEnd,
                    'study_seconds' => $segStudySecs,
                ];
            }
            $curDay = $nextDay;
        }

        return $segments;
    }

    /**
     * Group overlapping or contiguous intervals into connected clusters and return net active study seconds,
     * ensuring active study time respects duration_seconds (accounting for pauses) and never double-counts overlapping sessions.
     *
     * @param array $segments Array of segments with 'start_ts', 'end_ts', and 'study_seconds'
     * @return int
     */
    public function calculateClusteredStudySeconds(array $segments): int {
        if (empty($segments)) {
            return 0;
        }

        $valid = [];
        foreach ($segments as $s) {
            $st  = (int) ($s['start_ts'] ?? 0);
            $et  = (int) ($s['end_ts'] ?? 0);
            $dur = (int) ($s['study_seconds'] ?? 0);
            if ($st <= 0 || $et <= $st || $dur <= 0) {
                continue;
            }
            $valid[] = ['start' => $st, 'end' => $et, 'dur' => $dur];
        }
        if (empty($valid)) {
            return 0;
        }

        // Sort by start timestamp ASC, then end timestamp ASC
        usort($valid, function($a, $b) {
            if ($a['start'] === $b['start']) {
                return $a['end'] <=> $b['end'];
            }
            return $a['start'] <=> $b['start'];
        });

        // Group into connected clusters
        $clusters = [];
        $curCluster = [
            'start' => $valid[0]['start'],
            'end'   => $valid[0]['end'],
            'total_dur' => $valid[0]['dur']
        ];

        for ($i = 1; $i < count($valid); $i++) {
            $v = $valid[$i];
            if ($v['start'] <= $curCluster['end']) {
                $curCluster['end'] = max($curCluster['end'], $v['end']);
                $curCluster['total_dur'] += $v['dur'];
            } else {
                $clusters[] = $curCluster;
                $curCluster = [
                    'start' => $v['start'],
                    'end'   => $v['end'],
                    'total_dur' => $v['dur']
                ];
            }
        }
        $clusters[] = $curCluster;

        $netSeconds = 0;
        foreach ($clusters as $c) {
            $wallSpan = $c['end'] - $c['start'];
            $netSeconds += min($c['total_dur'], $wallSpan);
        }
        return $netSeconds;
    }

    /**
     * Calculate overlapping duration in seconds between two sets of segments (e.g. timer vs manual).
     *
     * @param array $segmentsA
     * @param array $segmentsB
     * @return int
     */
    public function calculateSegmentOverlap(array $segmentsA, array $segmentsB): int {
        if (empty($segmentsA) || empty($segmentsB)) {
            return 0;
        }

        $overlapSeconds = 0;
        foreach ($segmentsA as $a) {
            $sA = (int) ($a['start_ts'] ?? 0);
            $eA = (int) ($a['end_ts'] ?? 0);
            if ($eA <= $sA) continue;

            foreach ($segmentsB as $b) {
                $sB = (int) ($b['start_ts'] ?? 0);
                $eB = (int) ($b['end_ts'] ?? 0);
                if ($eB <= $sB) continue;

                $overlapStart = max($sA, $sB);
                $overlapEnd   = min($eA, $eB);
                if ($overlapEnd > $overlapStart) {
                    $overlapSeconds += ($overlapEnd - $overlapStart);
                }
            }
        }
        return $overlapSeconds;
    }

    /**
     * Deduplicate an array of session rows by session_id (supports objects and associative arrays).
     *
     * @param array $rows
     * @return array
     */
    public function deduplicateSessionRows(array $rows): array {
        $unique = [];
        $seen = [];
        foreach ($rows as $r) {
            $id = is_object($r) ? ($r->session_id ?? null) : ($r['session_id'] ?? null);
            if ($id !== null && !isset($seen[$id])) {
                $seen[$id] = true;
                $unique[] = $r;
            }
        }
        return $unique;
    }
}
