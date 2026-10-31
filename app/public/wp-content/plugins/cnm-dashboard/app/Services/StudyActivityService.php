<?php
namespace CNM\Dashboard\Services;

/**
 * Service orchestrating Meaningful Active Study Day evaluations.
 * Consolidates all qualifying criteria to prevent system gaming while keeping
 * independent qualifying sources decoupled and verifying database read integrity.
 */
class StudyActivityService {
    protected $wpdb;

    public function __construct(?object $wpdb = null) {
        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }
    }

    /**
     * Whether the injected database adapter is a full WordPress `$wpdb` instance
     * (as opposed to lightweight standalone CLI mocks such as `MockWpdb` in `verify_scenarios.php`).
     */
    protected function supportsTableMetadataChecks(): bool {
        return is_object($this->wpdb) && method_exists($this->wpdb, 'suppress_errors');
    }

    /**
     * Execute a database read and immediately check `$wpdb->last_error` and `=== false`.
     * Throws `\RuntimeException` on any database failure so callers never substitute a false `0`.
     */
    protected function runCheckedDbQuery(callable $queryFn, string $context): mixed {
        if (!is_object($this->wpdb)) {
            throw new \RuntimeException("Database adapter unavailable during {$context}.");
        }

        $prevSuppress = null;
        if (method_exists($this->wpdb, 'suppress_errors')) {
            $prevSuppress = $this->wpdb->suppress_errors(true);
        }
        if (property_exists($this->wpdb, 'last_error') || isset($this->wpdb->last_error)) {
            $this->wpdb->last_error = '';
        }

        try {
            $result = $queryFn($this->wpdb);
        } finally {
            if ($prevSuppress !== null && method_exists($this->wpdb, 'suppress_errors')) {
                $this->wpdb->suppress_errors($prevSuppress);
            }
        }

        $lastError = (property_exists($this->wpdb, 'last_error') || isset($this->wpdb->last_error))
            ? trim((string) $this->wpdb->last_error)
            : '';
        if ($result === false || $lastError !== '') {
            throw new \RuntimeException(sprintf(
                'Database query failed during %s%s',
                $context,
                $lastError !== '' ? (': ' . $lastError) : '.'
            ));
        }

        return $result;
    }

    /**
     * Check table existence via `SHOW TABLES LIKE %s` while immediately checking `$wpdb->last_error`
     * so failed metadata queries throw instead of silently masquerading as missing/empty tables.
     */
    protected function tableExistsChecked(string $table, string $context): bool {
        if (!$this->supportsTableMetadataChecks()) {
            return true;
        }

        $found = $this->runCheckedDbQuery(
            fn($db) => $db->get_var($db->prepare('SHOW TABLES LIKE %s', $table)),
            "{$context} (table check: {$table})"
        );

        return is_string($found) && $found === $table;
    }

    /**
     * Resolve student timezone and current student clock safely across full WordPress and standalone CLI tests.
     *
     * @return array{tz:\DateTimeZone,now:\DateTimeImmutable}
     */
    protected function resolveStudentClockContext(int $studentId): array {
        if (function_exists('get_user_meta') && class_exists(\CNM\Dashboard\App\Services\Refocus\PlanJourneyService::class)) {
            try {
                $planSvc = function_exists('cnm_app')
                    ? cnm_app(\CNM\Dashboard\App\Services\Refocus\PlanJourneyService::class)
                    : new \CNM\Dashboard\App\Services\Refocus\PlanJourneyService();
                $tz = $planSvc->resolveStudentTimezone($studentId);
                $now = $planSvc->resolveStudentNow($studentId, $tz);
                return ['tz' => $tz, 'now' => $now];
            } catch (\Throwable $e) {
                // Fall through to safe default below
            }
        }

        $fallbackTzName = date_default_timezone_get() ?: 'UTC';
        try {
            $tz = new \DateTimeZone($fallbackTzName);
        } catch (\Throwable $e) {
            $tz = new \DateTimeZone('UTC');
        }

        return [
            'tz'  => $tz,
            'now' => new \DateTimeImmutable('now', $tz),
        ];
    }

    /**
     * Parse an ISO-8601 or datetime timestamp into a `Y-m-d` calendar date in the student's timezone.
     */
    protected function parseTimestampToStudentDate(string $rawTs, \DateTimeZone $studentTz): ?string {
        $trimmed = trim($rawTs);
        if ($trimmed === '' || $trimmed === '0000-00-00 00:00:00') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return $trimmed;
        }
        try {
            if (preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i', $trimmed)) {
                return (new \DateTimeImmutable($trimmed))->setTimezone($studentTz)->format('Y-m-d');
            }
            return (new \DateTimeImmutable($trimmed, $studentTz))->setTimezone($studentTz)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Extract the actual completion `study_date` for a currently completed, non-cancelled canonical
     * `power_planner/default` task block, strictly independent of planner placement (`scheduled_date` / `$dKey`).
     *
     * @param array<string, mixed> $blk
     */
    protected function extractCanonicalMissionCompletionStudyDate(array $blk, \DateTimeZone $studentTz): ?string {
        $st = strtolower(trim((string) ($blk['status'] ?? '')));
        if ($st === 'cancelled') {
            return null;
        }

        $isDone = !empty($blk['is_completed']) || in_array($st, ['completed', 'done', 'complete'], true);
        if (!$isDone) {
            return null;
        }

        $explicitStudyDate = trim((string) ($blk['completed_study_date'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $explicitStudyDate)) {
            return $explicitStudyDate;
        }

        $history = is_array($blk['completion_history'] ?? null) ? $blk['completion_history'] : [];
        for ($i = count($history) - 1; $i >= 0; $i--) {
            $entry = $history[$i];
            if (!is_array($entry)) {
                continue;
            }
            $act = strtolower(trim((string) ($entry['action'] ?? '')));
            if (in_array($act, ['reopened', 'criterion_modified_reopened', 'partial', 'blocked', 'could_not_start'], true)) {
                break;
            }
            if ($act === 'completed') {
                $entryStudyDate = trim((string) ($entry['study_date'] ?? ''));
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $entryStudyDate)) {
                    return $entryStudyDate;
                }
                if (!empty($entry['recorded_at'])) {
                    $parsedIso = $this->parseTimestampToStudentDate((string) $entry['recorded_at'], $studentTz);
                    if ($parsedIso !== null) {
                        return $parsedIso;
                    }
                }
                $legacyRecordedDate = trim((string) ($entry['recorded_on_date'] ?? ''));
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $legacyRecordedDate)) {
                    return $legacyRecordedDate;
                }
                if (!empty($entry['timestamp'])) {
                    $parsedTs = $this->parseTimestampToStudentDate((string) $entry['timestamp'], $studentTz);
                    if ($parsedTs !== null) {
                        return $parsedTs;
                    }
                }
                break;
            }
        }

        if (!empty($blk['recorded_at'])) {
            $parsedTopIso = $this->parseTimestampToStudentDate((string) $blk['recorded_at'], $studentTz);
            if ($parsedTopIso !== null) {
                return $parsedTopIso;
            }
        }
        if (!empty($blk['completed_at'])) {
            $parsedCompletedAt = $this->parseTimestampToStudentDate((string) $blk['completed_at'], $studentTz);
            if ($parsedCompletedAt !== null) {
                return $parsedCompletedAt;
            }
        }
        $lastOutcomeDate = trim((string) ($blk['last_outcome_date'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $lastOutcomeDate)) {
            return $lastOutcomeDate;
        }

        // Never fall back to scheduled_date or planner placement key
        return null;
    }

    /**
     * Get all unique meaningful active study days (dates) for a student.
     * A day counts as an active study day if ANY of these independent qualifying sources holds on that date:
     * A) At least 1 Focus Session with duration >= 25 minutes (1500 seconds)
     * OR
     * B) At least 1 Test Submitted
     * OR
     * C) At least 2 Missions Completed on that actual study/completion date (independent of planner placement and RISE)
     * OR
     * D) Full RISE Routine Completed (morning, study, and evening routines all complete)
     *
     * @param int $studentId
     * @param int|null $days Limit search window to last X days
     * @return array Unique date strings (Y-m-d)
     */
    public function getMeaningfulStudyDays(int $studentId, ?int $days = null): array {
        if ($studentId <= 0) {
            return [];
        }

        $clock = $this->resolveStudentClockContext($studentId);
        $studentTz = $clock['tz'];
        $studentNow = $clock['now'];
        $cutoffDate = ($days !== null)
            ? $studentNow->modify("-{$days} days")->format('Y-m-d')
            : null;

        $table_tests = $this->wpdb->prefix . 'cnm_test_scores';
        $table_focus = $this->wpdb->prefix . 'cnm_focus_sessions';
        $table_missions = $this->wpdb->prefix . 'cnm_daily_missions';
        $table_tools = $this->wpdb->prefix . 'cnm_universal_tool_states';
        $table_rise = $this->wpdb->prefix . 'cnm_rise_logs';

        $meaningfulDays = [];

        // A) Focus sessions >= 25 minutes (1500 seconds), respecting student timezone, midnight attribution, and early-finished blocks
        if ($this->tableExistsChecked($table_focus, 'study_activity_focus_sessions')) {
            if (!$this->supportsTableMetadataChecks()) {
                $qFocus = "SELECT DISTINCT DATE(completed_at) as date_val FROM {$table_focus} WHERE student_id = %d AND duration_seconds >= 1500";
                if ($days !== null) {
                    $qFocus .= $this->wpdb->prepare(" AND completed_at >= DATE_SUB(CURDATE(), INTERVAL %d DAY)", $days);
                }
                $focusResults = $this->runCheckedDbQuery(
                    fn($db) => $db->get_results($db->prepare($qFocus, $studentId)),
                    'study_activity_focus_sessions_select'
                );
                if (!empty($focusResults)) {
                    foreach ($focusResults as $row) {
                        if (isset($row->completion_status) && strtolower((string) $row->completion_status) === 'abandoned') {
                            continue;
                        }
                        if (isset($row->duration_seconds) && (int) $row->duration_seconds < 1500) {
                            continue;
                        }
                        $date = $row->date_val ?? (isset($row->completed_at) ? date('Y-m-d', strtotime((string) $row->completed_at)) : null);
                        if ($date && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
                            $meaningfulDays[(string) $date] = true;
                        }
                    }
                }
            } else {
                $focusRows = $this->runCheckedDbQuery(
                    fn($db) => $db->get_results($db->prepare(
                        "SELECT * FROM {$table_focus} WHERE student_id = %d ORDER BY session_id ASC",
                        $studentId
                    )),
                    'study_activity_focus_sessions_select'
                );
                $seenSessionKeys = [];
                $dailyAttributedTotals = [];
                if (!empty($focusRows)) {
                    foreach ($focusRows as $row) {
                        $status = strtolower(trim((string) ($row->completion_status ?? 'completed')));
                        if (!in_array($status, ['completed', 'finished_early'], true)) {
                            continue;
                        }
                        $dedupKey = !empty($row->session_uuid)
                            ? ('uuid:' . (string) $row->session_uuid)
                            : ('id:' . (string) ($row->session_id ?? spl_object_id($row)));
                        if (isset($seenSessionKeys[$dedupKey])) {
                            continue;
                        }
                        $seenSessionKeys[$dedupKey] = true;

                        $confirmedSecs = isset($row->confirmed_duration_seconds) && (int) $row->confirmed_duration_seconds > 0
                            ? (int) $row->confirmed_duration_seconds
                            : (int) ($row->duration_seconds ?? 0);

                        $hasAttribution = false;
                        if (!empty($row->daily_attribution_json)) {
                            $attrMap = json_decode((string) $row->daily_attribution_json, true);
                            if (is_array($attrMap) && !empty($attrMap)) {
                                $hasAttribution = true;
                                $anySplitDayQualified = false;
                                foreach ($attrMap as $attrDate => $attrSecs) {
                                    $dStr = trim((string) $attrDate);
                                    $secs = max(0, (int) $attrSecs);
                                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dStr) || $secs <= 0) {
                                        continue;
                                    }
                                    $dailyAttributedTotals[$dStr] = ($dailyAttributedTotals[$dStr] ?? 0) + $secs;
                                    if ($secs >= 1500 && ($cutoffDate === null || $dStr >= $cutoffDate)) {
                                        $meaningfulDays[$dStr] = true;
                                        $anySplitDayQualified = true;
                                    }
                                }
                                if ($confirmedSecs >= 1500 && !$anySplitDayQualified) {
                                    $compDate = null;
                                    if (!empty($row->completed_at_utc) && $row->completed_at_utc !== '0000-00-00 00:00:00') {
                                        try {
                                            $compDate = (new \DateTimeImmutable((string) $row->completed_at_utc, new \DateTimeZone('UTC')))
                                                ->setTimezone($studentTz)
                                                ->format('Y-m-d');
                                        } catch (\Throwable $e) {
                                            $compDate = null;
                                        }
                                    }
                                    if ($compDate === null) {
                                        $compDate = $this->parseTimestampToStudentDate((string) ($row->completed_at ?? ''), $studentTz);
                                    }
                                    if ($compDate !== null && ($cutoffDate === null || $compDate >= $cutoffDate)) {
                                        $meaningfulDays[$compDate] = true;
                                    }
                                }
                            }
                        }

                        if (!$hasAttribution && $confirmedSecs >= 1500) {
                            $compDate = null;
                            if (!empty($row->completed_at_utc) && $row->completed_at_utc !== '0000-00-00 00:00:00') {
                                try {
                                    $compDate = (new \DateTimeImmutable((string) $row->completed_at_utc, new \DateTimeZone('UTC')))
                                        ->setTimezone($studentTz)
                                        ->format('Y-m-d');
                                } catch (\Throwable $e) {
                                    $compDate = null;
                                }
                            }
                            if ($compDate === null) {
                                $rawLocal = (string) ($row->completed_at ?? '');
                                $compDate = preg_match('/^\d{4}-\d{2}-\d{2}/', $rawLocal)
                                    ? substr($rawLocal, 0, 10)
                                    : $this->parseTimestampToStudentDate($rawLocal, $studentTz);
                            }
                            if ($compDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $compDate) && ($cutoffDate === null || $compDate >= $cutoffDate)) {
                                $meaningfulDays[$compDate] = true;
                            }
                        }
                    }
                }
            }
        }

        // B) Tests submitted
        if ($this->tableExistsChecked($table_tests, 'study_activity_test_scores')) {
            $qTests = "SELECT DISTINCT DATE(submitted_at) as date_val FROM {$table_tests} WHERE student_id = %d";
            if ($days !== null) {
                $qTests .= $this->wpdb->prepare(" AND submitted_at >= DATE_SUB(CURDATE(), INTERVAL %d DAY)", $days);
            }
            $testResults = $this->runCheckedDbQuery(
                fn($db) => $db->get_results($db->prepare($qTests, $studentId)),
                'study_activity_test_scores_select'
            );
            if (!empty($testResults)) {
                foreach ($testResults as $row) {
                    $date = $row->date_val ?? (isset($row->submitted_at) ? date('Y-m-d', strtotime((string) $row->submitted_at)) : null);
                    if ($date && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
                        $meaningfulDays[(string) $date] = true;
                    }
                }
            }
        }

        // C) At least 2 Missions Completed on actual study/completion date (independent of planner placement & independent of RISE)
        $completedMissionCountsByDate = [];

        if ($this->tableExistsChecked($table_missions, 'study_activity_legacy_missions')) {
            $qMissions = "SELECT DATE(assigned_date) as date_val, COUNT(*) as completed_cnt
                          FROM {$table_missions}
                          WHERE student_id = %d AND (is_completed = 1 OR mission_status = 'Completed')";
            if ($days !== null) {
                $qMissions .= $this->wpdb->prepare(" AND assigned_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)", $days);
            }
            $qMissions .= " GROUP BY DATE(assigned_date)";
            $legacyMissionRows = $this->runCheckedDbQuery(
                fn($db) => $db->get_results($db->prepare($qMissions, $studentId)),
                'study_activity_legacy_missions_select'
            );
            if (!empty($legacyMissionRows)) {
                foreach ($legacyMissionRows as $mRow) {
                    $dVal = isset($mRow->date_val)
                        ? (string) $mRow->date_val
                        : (isset($mRow->assigned_date) ? date('Y-m-d', strtotime((string) $mRow->assigned_date)) : '');
                    $cnt = isset($mRow->completed_cnt) ? (int) $mRow->completed_cnt : 1;
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dVal) && $cnt > 0) {
                        if ($cutoffDate === null || $dVal >= $cutoffDate) {
                            $completedMissionCountsByDate[$dVal] = ($completedMissionCountsByDate[$dVal] ?? 0) + $cnt;
                        }
                    }
                }
            }
        }

        if ($this->tableExistsChecked($table_tools, 'study_activity_power_planner')) {
            $plannerJson = $this->runCheckedDbQuery(
                fn($db) => $db->get_var($db->prepare(
                    "SELECT data FROM {$table_tools} WHERE student_id = %d AND tool_type = 'power_planner' AND tool_key = 'default' LIMIT 1",
                    $studentId
                )),
                'study_activity_power_planner_select'
            );
            if (is_string($plannerJson) && $plannerJson !== '') {
                $plannerDecoded = json_decode($plannerJson, true);
                if (is_array($plannerDecoded)) {
                    $seenTaskIds = [];
                    $allCanonicalBlocks = [];

                    if (is_array($plannerDecoded['planner'] ?? null)) {
                        foreach ($plannerDecoded['planner'] as $dObj) {
                            if (!is_array($dObj) || empty($dObj['blocks']) || !is_array($dObj['blocks'])) {
                                continue;
                            }
                            foreach ($dObj['blocks'] as $blk) {
                                if (is_array($blk)) {
                                    $allCanonicalBlocks[] = $blk;
                                }
                            }
                        }
                    }
                    if (is_array($plannerDecoded['unscheduled'] ?? null)) {
                        foreach ($plannerDecoded['unscheduled'] as $ublk) {
                            if (is_array($ublk)) {
                                $allCanonicalBlocks[] = $ublk;
                            }
                        }
                    }

                    foreach ($allCanonicalBlocks as $blk) {
                        $tId = trim((string) ($blk['id'] ?? ''));
                        if ($tId !== '') {
                            if (isset($seenTaskIds[$tId])) {
                                continue;
                            }
                            $seenTaskIds[$tId] = true;
                        }

                        $actualStudyDate = $this->extractCanonicalMissionCompletionStudyDate($blk, $studentTz);
                        if ($actualStudyDate === null) {
                            continue;
                        }
                        if ($cutoffDate !== null && $actualStudyDate < $cutoffDate) {
                            continue;
                        }

                        $completedMissionCountsByDate[$actualStudyDate] = ($completedMissionCountsByDate[$actualStudyDate] ?? 0) + 1;
                    }
                }
            }
        }

        foreach ($completedMissionCountsByDate as $studyDate => $completedCount) {
            if ($completedCount >= 2) {
                $meaningfulDays[$studyDate] = true;
            }
        }

        // D) Full RISE routines completed (Morning + Study + Evening all = 1)
        if ($this->tableExistsChecked($table_rise, 'study_activity_rise_logs')) {
            $qRise = "SELECT logged_date as date_val
                      FROM {$table_rise}
                      WHERE student_id = %d AND morning_routine_completed = 1 AND study_routine_completed = 1 AND evening_routine_completed = 1";
            if ($days !== null) {
                $qRise .= $this->wpdb->prepare(" AND logged_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)", $days);
            }
            $riseRows = $this->runCheckedDbQuery(
                fn($db) => $db->get_results($db->prepare($qRise, $studentId)),
                'study_activity_rise_logs_select'
            );
            if (!empty($riseRows)) {
                foreach ($riseRows as $rRow) {
                    $rDate = isset($rRow->date_val)
                        ? (string) $rRow->date_val
                        : (isset($rRow->logged_date) ? (string) $rRow->logged_date : '');
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rDate)) {
                        $meaningfulDays[$rDate] = true;
                    }
                }
            }
        }

        return array_keys($meaningfulDays);
    }

    /**
     * Check if a specific date is a meaningful study day.
     *
     * @param int $studentId
     * @param string $date (Y-m-d)
     * @return bool
     */
    public function isMeaningfulStudyDay(int $studentId, string $date): bool {
        $days = $this->getMeaningfulStudyDays($studentId);
        return in_array($date, $days, true);
    }
}
