<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\Refocus;

use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\ChapterPriorityEngine;
use CNM\Dashboard\Services\MissionService;
use CNM\Dashboard\Services\StudyActivityService;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

/**
 * Authoritative Read-Model Service for REFOCUS Daily Missions v1.
 *
 * Operates strictly over the canonical `wp_cnm_universal_tool_states`
 * (`tool_type = 'power_planner'`, `tool_key = 'default'`) schedule store,
 * `wp_cnm_focus_sessions` (recorded Focus Block sessions), and `wp_cnm_win_vault`.
 *
 * Guarantees:
 * - Zero database mutations on GET / day navigation / reload.
 * - Student-configured timezone and selected calendar date (`YYYY-MM-DD`) throughout;
 *   opens on student's actual current date and NEVER defaults silently to Monday.
 * - Overdue unfinished work (`scheduled_date < today_date`) remains on its scheduled date
 *   and is surfaced distinctly without silently moving into today.
 * - Allocated time, actual recorded Focus Block session time, manually reported study time,
 *   and self-reported completion counts remain strictly separate.
 * - Availability is shown only when supplied by the student; otherwise `"Availability not set"`.
 * - Honest destination actions (`Open lesson`, `Open practice`, `Start test`, `Open revision`),
 *   suppressing unavailable lesson buttons with a clear missing-destination explanation while
 *   keeping Focus Block, Record outcome, and Edit/Move accessible.
 */
class DailyMissionsService
{
    protected PlanJourneyService $planService;
    protected UniversalToolRepository $toolRepo;
    protected ?AuthorizationService $auth;
    /** @var \wpdb */
    protected $wpdb;

    /** @var array<string, string> */
    protected array $simulatedFailures = [];

    public function __construct(
        ?PlanJourneyService $planService = null,
        ?UniversalToolRepository $toolRepo = null,
        ?AuthorizationService $auth = null,
        ?object $wpdb = null
    ) {
        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }
        $this->toolRepo = $toolRepo ?? (function_exists('cnm_app')
            ? cnm_app(UniversalToolRepository::class)
            : new UniversalToolRepository());
        $this->planService = $planService ?? new PlanJourneyService($this->toolRepo);
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
    }

    /**
     * Execute a database read while suppressing stdout HTML error dumps and checking `$wpdb->last_error`
     * (and `=== false`) immediately after the query. Throws `RuntimeException` on any DB failure.
     */
    protected function runCheckedDbCall(callable $queryFn, string $context): mixed
    {
        if (!is_object($this->wpdb)) {
            throw new RuntimeException("Database connection unavailable during {$context}.");
        }

        $adapters = [$this->wpdb];
        if (isset($GLOBALS['wpdb']) && is_object($GLOBALS['wpdb']) && $GLOBALS['wpdb'] !== $this->wpdb) {
            $adapters[] = $GLOBALS['wpdb'];
        }

        $prevSuppress = [];
        foreach ($adapters as $idx => $adapter) {
            if (method_exists($adapter, 'suppress_errors')) {
                $prevSuppress[$idx] = $adapter->suppress_errors(true);
            }
            if (property_exists($adapter, 'last_error') || isset($adapter->last_error)) {
                $adapter->last_error = '';
            }
        }

        try {
            $result = $queryFn($this->wpdb);
        } finally {
            foreach ($adapters as $idx => $adapter) {
                if (array_key_exists($idx, $prevSuppress) && method_exists($adapter, 'suppress_errors')) {
                    $adapter->suppress_errors($prevSuppress[$idx]);
                }
            }
        }

        $lastError = '';
        foreach ($adapters as $adapter) {
            if (property_exists($adapter, 'last_error') || isset($adapter->last_error)) {
                $err = trim((string) $adapter->last_error);
                if ($err !== '') {
                    $lastError = $err;
                    break;
                }
            }
        }

        if ($result === false || $lastError !== '') {
            throw new RuntimeException(sprintf(
                'Database query failed during %s%s',
                $context,
                $lastError !== '' ? (': ' . $lastError) : '.'
            ));
        }

        return $result;
    }

    /**
     * Check table existence via `SHOW TABLES LIKE %s` while verifying `$wpdb->last_error === ''` immediately,
     * so failed metadata queries throw instead of masquerading as missing/empty tables.
     */
    protected function tableExistsChecked(string $table, string $context): bool
    {
        if (!is_object($this->wpdb) || !method_exists($this->wpdb, 'suppress_errors')) {
            return true;
        }

        $found = $this->runCheckedDbCall(
            static fn($db) => $db->get_var($db->prepare('SHOW TABLES LIKE %s', $table)),
            "{$context} (table check: {$table})"
        );

        return is_string($found) && $found === $table;
    }

    public function getPlanJourneyService(): PlanJourneyService
    {
        return $this->planService;
    }

    public function setSimulatedFailure(string $operation, string $message = 'Simulated Daily Missions failure'): void
    {
        $this->simulatedFailures[$operation] = $message;
    }

    public function clearSimulatedFailures(): void
    {
        $this->simulatedFailures = [];
    }

    /**
     * Build the complete read-only Daily Missions v1 view model for a student and calendar date.
     * Performs ZERO database writes.
     *
     * @param array<string, mixed> $options {
     *   is_parent_viewer?: bool,
     *   selected_date?: string,
     *   highlight_task?: string
     * }
     * @return array<string, mixed>
     */
    public function getDailyMissionsViewModel(int $studentId, array $options = []): array
    {
        if (isset($this->simulatedFailures['read'])) {
            throw new RuntimeException($this->simulatedFailures['read']);
        }

        $isParentViewer = !empty($options['is_parent_viewer']);
        $requestedDate = isset($options['selected_date']) ? trim((string) $options['selected_date']) : '';
        $highlightTaskId = isset($options['highlight_task']) ? trim((string) $options['highlight_task']) : '';

        // 1. Resolve student timezone & actual current calendar date (NEVER defaulting to Monday)
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $nowDt = $this->planService->resolveStudentNow($studentId, $tz);
        $todayDate = $nowDt->format('Y-m-d');
        $nowHm = $nowDt->format('H:i');

        $selectedDate = $todayDate;
        if ($requestedDate !== '' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $requestedDate, $dm)) {
            if (checkdate((int) $dm[2], (int) $dm[3], (int) $dm[1])) {
                $selectedDate = $requestedDate;
            }
        }

        $selectedDt = new DateTimeImmutable($selectedDate . ' 00:00:00', $tz);
        $prevDate = $selectedDt->modify('-1 day')->format('Y-m-d');
        $nextDate = $selectedDt->modify('+1 day')->format('Y-m-d');
        $dayName = $selectedDt->format('l');
        $isToday = ($selectedDate === $todayDate);
        $isPast = ($selectedDate < $todayDate);
        $isFuture = ($selectedDate > $todayDate);
        $activeWeekKey = $selectedDt->modify('monday this week')->format('o-\WW');

        $yesterdayStr = (new DateTimeImmutable($todayDate . ' 00:00:00', $tz))->modify('-1 day')->format('Y-m-d');
        $tomorrowStr = (new DateTimeImmutable($todayDate . ' 00:00:00', $tz))->modify('+1 day')->format('Y-m-d');
        if ($isToday) {
            $relativeBadge = 'Today';
        } elseif ($selectedDate === $yesterdayStr) {
            $relativeBadge = 'Yesterday';
        } elseif ($selectedDate === $tomorrowStr) {
            $relativeBadge = 'Tomorrow';
        } elseif ($isPast) {
            $relativeBadge = 'Earlier day';
        } else {
            $relativeBadge = 'Upcoming day';
        }

        // 2. Read canonical `power_planner/default`, `blueprint/default`, and `rank_snapshot/default` strictly read-only
        //    Checking database errors immediately so failed canonical reads return 503 Unavailable instead of fake empty day
        [$rawPlannerData, $currentRevision] = $this->runCheckedDbCall(
            fn() => $this->planService->getRawPlannerState($studentId),
            'power_planner_state_read'
        );
        $rawBlueprintState = $this->runCheckedDbCall(
            fn() => $this->toolRepo->getCurrentState($studentId, 'blueprint', 'default'),
            'blueprint_state_read'
        );
        $rawBlueprintData = ($rawBlueprintState !== null && is_array($rawBlueprintState->data_decoded ?? null))
            ? $rawBlueprintState->data_decoded
            : [];
        $rawRankState = $this->runCheckedDbCall(
            fn() => $this->toolRepo->getCurrentState($studentId, 'rank_snapshot', 'default'),
            'rank_snapshot_state_read'
        );
        $rawRankData = ($rawRankState !== null && is_array($rawRankState->data_decoded ?? null))
            ? $rawRankState->data_decoded
            : [];

        // 3. Evaluate explicit student availability (never inventing budgets when unset)
        $availabilityConfig = $this->evaluateAvailability($rawPlannerData, $rawBlueprintData);

        // 4. Preload course/lesson catalog & Focus Block session metrics read-only
        //    Failed Focus Block reads return an explicit unavailable state and NEVER substitute 0m
        $catalogIndex = $this->loadLessonCatalogIndex($studentId);
        $focusSessionsUnavailable = false;
        $focusByMission = [];
        if (isset($this->simulatedFailures['focus_sessions'])) {
            $focusSessionsUnavailable = true;
            $recordedDayFocus = [
                'status'         => 'unavailable',
                'minutes'        => null,
                'formatted'      => 'Unavailable',
                'sessions_count' => null,
                'detail_label'   => 'Recorded Focus Block time temporarily unavailable',
            ];
        } else {
            try {
                $focusByMission = $this->queryFocusSessionsByMission($studentId);
                $recordedDayFocus = $this->queryRecordedFocusTimeForDate($studentId, $selectedDate, $tz);
                if (($recordedDayFocus['status'] ?? 'ok') === 'unavailable') {
                    $focusSessionsUnavailable = true;
                }
            } catch (Throwable $e) {
                $focusSessionsUnavailable = true;
                $focusByMission = [];
                $recordedDayFocus = [
                    'status'         => 'unavailable',
                    'minutes'        => null,
                    'formatted'      => 'Unavailable',
                    'sessions_count' => null,
                    'detail_label'   => 'Recorded Focus Block time temporarily unavailable',
                ];
            }
        }

        // 5. Inspect all canonical tasks across dated `planner` and `unscheduled`
        $plannerMap = is_array($rawPlannerData['planner'] ?? null) ? $rawPlannerData['planner'] : [];
        $rawUnscheduled = is_array($rawPlannerData['unscheduled'] ?? null) ? $rawPlannerData['unscheduled'] : [];

        $seenGlobalIds = [];
        $totalActiveDatedTasksAcrossPlan = 0;
        $allocatedMinutesByDate = [];
        $untimedCountByDate = [];
        $dayManualReportedMinutes = 0;

        $selectedDayScheduledAll = [];
        $overdueMissions = [];
        $recordedDayHistoryReceipts = [];

        // Sort planner dates ascending for deterministic overdue ordering
        $plannerDates = array_keys($plannerMap);
        sort($plannerDates);

        foreach ($plannerDates as $dKey) {
            $dStr = (string) $dKey;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dStr)) {
                continue;
            }
            $dayBlocks = is_array($plannerMap[$dStr]['blocks'] ?? null) ? $plannerMap[$dStr]['blocks'] : [];
            foreach ($dayBlocks as $rawBlk) {
                if (!is_array($rawBlk)) {
                    continue;
                }
                if (strtolower(trim((string) ($rawBlk['status'] ?? ''))) === 'cancelled') {
                    continue;
                }
                $norm = $this->planService->normalizeTaskBlock($rawBlk, $dStr);
                $tId = (string) ($norm['id'] ?? '');
                if ($tId === '' || isset($seenGlobalIds[$tId])) {
                    continue;
                }
                $seenGlobalIds[$tId] = true;
                $totalActiveDatedTasksAcrossPlan++;

                // Aggregate dated manual study minutes strictly by actual `study_date`, independent of current task placement
                $dayManualReportedMinutes += (int) ($norm['manual_minutes_by_date'][$selectedDate] ?? 0);

                if (!empty($norm['has_duration']) && $norm['duration'] !== null) {
                    $allocatedMinutesByDate[$dStr] = ($allocatedMinutesByDate[$dStr] ?? 0) + (int) $norm['duration'];
                } else {
                    $untimedCountByDate[$dStr] = ($untimedCountByDate[$dStr] ?? 0) + 1;
                }

                $enriched = $this->enrichMission(
                    $norm,
                    $selectedDate,
                    $todayDate,
                    $catalogIndex,
                    $focusByMission[$tId] ?? null,
                    $isParentViewer,
                    $focusSessionsUnavailable
                );

                if ($dStr === $selectedDate) {
                    $selectedDayScheduledAll[] = $enriched;
                } else {
                    // Check if an outcome (e.g. partial progress before rescheduling remaining work) was recorded on $selectedDate
                    $receipt = $this->extractOutcomeReceiptForDate($norm, $selectedDate, $dStr, $isParentViewer);
                    if ($receipt !== null) {
                        $recordedDayHistoryReceipts[] = $receipt;
                    }
                }

                // Overdue unfinished work: strictly earlier than student's actual today_date (`$dStr < $todayDate`),
                // never silently moved into today. Avoid duplicating when currently viewing that exact past date `$dStr`.
                if ($dStr < $todayDate && empty($enriched['is_completed']) && $dStr !== $selectedDate) {
                    $overdueMissions[] = $enriched;
                }
            }
        }

        // Unscheduled work (separate section; never counted in today's allocated time)
        $unscheduledMissions = [];
        foreach ($rawUnscheduled as $rawUBlk) {
            if (!is_array($rawUBlk)) {
                continue;
            }
            if (strtolower(trim((string) ($rawUBlk['status'] ?? ''))) === 'cancelled') {
                continue;
            }
            $normU = $this->planService->normalizeTaskBlock($rawUBlk, null);
            $uId = (string) ($normU['id'] ?? '');
            if ($uId === '' || isset($seenGlobalIds[$uId])) {
                continue;
            }
            $seenGlobalIds[$uId] = true;

            $dayManualReportedMinutes += (int) ($normU['manual_minutes_by_date'][$selectedDate] ?? 0);

            $receipt = $this->extractOutcomeReceiptForDate($normU, $selectedDate, null, $isParentViewer);
            if ($receipt !== null) {
                $recordedDayHistoryReceipts[] = $receipt;
            }

            $unscheduledMissions[] = $this->enrichMission(
                $normU,
                $selectedDate,
                $todayDate,
                $catalogIndex,
                $focusByMission[$uId] ?? null,
                $isParentViewer,
                $focusSessionsUnavailable
            );
        }

        // 6. Partition selected day's scheduled missions into incomplete vs completed & compute separate metrics
        $dayAllocatedMinutes = 0;
        $dayTimedDurationCount = 0;
        $dayUntimedCount = 0;
        $incompleteOnDay = [];
        $completedOnDay = [];

        foreach ($selectedDayScheduledAll as $m) {
            if (!empty($m['has_duration']) && $m['duration'] !== null) {
                $dayAllocatedMinutes += (int) $m['duration'];
                $dayTimedDurationCount++;
            } else {
                $dayUntimedCount++;
            }

            if (!empty($m['is_completed'])) {
                $completedOnDay[] = $m;
            } else {
                $incompleteOnDay[] = $m;
            }
        }

        // Sort incomplete missions on selected day for focused execution:
        // 1. Highlighted task (if returning from Lesson/Focus Block) or ready-to-execute (`null` / `partial`) before `blocked` / `could_not_start`
        // 2. Timed missions sorted by start_minutes ASC before flexible/untimed
        // 3. Priority High -> Medium -> Low
        usort($incompleteOnDay, static function (array $a, array $b) use ($highlightTaskId): int {
            $aDeferred = in_array($a['outcome_state'] ?? null, ['blocked', 'could_not_start'], true) ? 1 : 0;
            $bDeferred = in_array($b['outcome_state'] ?? null, ['blocked', 'could_not_start'], true) ? 1 : 0;
            if ($aDeferred !== $bDeferred) {
                return $aDeferred <=> $bDeferred;
            }

            if ($highlightTaskId !== '') {
                $aHi = ((string) ($a['id'] ?? '') === $highlightTaskId) ? 0 : 1;
                $bHi = ((string) ($b['id'] ?? '') === $highlightTaskId) ? 0 : 1;
                if ($aHi !== $bHi) {
                    return $aHi <=> $bHi;
                }
            }

            $aHasTime = ($a['start_minutes'] !== null) ? 0 : 1;
            $bHasTime = ($b['start_minutes'] !== null) ? 0 : 1;
            if ($aHasTime !== $bHasTime) {
                return $aHasTime <=> $bHasTime;
            }
            if ($a['start_minutes'] !== null && $b['start_minutes'] !== null && (int) $a['start_minutes'] !== (int) $b['start_minutes']) {
                return (int) $a['start_minutes'] <=> (int) $b['start_minutes'];
            }

            $prioRank = ['high' => 0, 'medium' => 1, 'low' => 2];
            $ap = $prioRank[strtolower((string) ($a['priority'] ?? 'medium'))] ?? 1;
            $bp = $prioRank[strtolower((string) ($b['priority'] ?? 'medium'))] ?? 1;
            if ($ap !== $bp) {
                return $ap <=> $bp;
            }

            return strcmp((string) ($a['id'] ?? ''), (string) ($b['id'] ?? ''));
        });

        $nextMission = $incompleteOnDay[0] ?? null;
        $remainingMissions = count($incompleteOnDay) > 1 ? array_slice($incompleteOnDay, 1) : [];

        $dayTotalCount = count($selectedDayScheduledAll);
        $dayCompletedCount = count($completedOnDay);
        $dayIncompleteCount = count($incompleteOnDay);
        $completionPct = $dayTotalCount > 0
            ? round(($dayCompletedCount / $dayTotalCount) * 100, 1)
            : 0.0;

        // 7. Build summary metrics keeping allocated, recorded Focus Block sessions, manual report, and completion separate
        if ($dayAllocatedMinutes > 0 && $dayUntimedCount > 0) {
            $allocatedFormatted = $this->formatMinutesCompact($dayAllocatedMinutes) . ' + ' . $dayUntimedCount . ' untimed';
            $allocatedDetail = sprintf(
                '%s across %d timed %s · %d untimed %s kept separate',
                $this->formatMinutesCompact($dayAllocatedMinutes),
                $dayTimedDurationCount,
                $dayTimedDurationCount === 1 ? 'mission' : 'missions',
                $dayUntimedCount,
                $dayUntimedCount === 1 ? 'mission' : 'missions'
            );
        } elseif ($dayAllocatedMinutes > 0) {
            $allocatedFormatted = $this->formatMinutesCompact($dayAllocatedMinutes);
            $allocatedDetail = sprintf(
                'Planned across %d scheduled %s',
                $dayTimedDurationCount,
                $dayTimedDurationCount === 1 ? 'mission' : 'missions'
            );
        } elseif ($dayUntimedCount > 0) {
            $allocatedFormatted = $dayUntimedCount . ' untimed';
            $allocatedDetail = sprintf(
                '%d untimed %s (no duration assumed)',
                $dayUntimedCount,
                $dayUntimedCount === 1 ? 'mission' : 'missions'
            );
        } else {
            $allocatedFormatted = '0m';
            $allocatedDetail = 'No timed missions scheduled on this day';
        }

        // Availability & Day Capacity
        $dayAvailableHours = null;
        $dayAvailableMinutes = null;
        $dayRemainingMinutes = null;
        $isOverCapacity = false;
        if ($availabilityConfig['is_set']) {
            $dailyMap = $availabilityConfig['daily_availability_hours'];
            $dayAvailableHours = isset($dailyMap[$dayName]) && is_numeric($dailyMap[$dayName])
                ? round((float) $dailyMap[$dayName], 2)
                : round(((float) $availabilityConfig['weekly_hours']) / 7, 2);
            $dayAvailableMinutes = (int) round($dayAvailableHours * 60);
            $dayRemainingMinutes = $dayAvailableMinutes - $dayAllocatedMinutes;
            $isOverCapacity = ($dayAllocatedMinutes > $dayAvailableMinutes);
            $availabilityLabel = $isOverCapacity
                ? sprintf(
                    '%s available · %s over daily budget',
                    $this->formatMinutesCompact($dayAvailableMinutes),
                    $this->formatMinutesCompact(abs($dayRemainingMinutes))
                )
                : sprintf(
                    '%s available · %s open capacity',
                    $this->formatMinutesCompact($dayAvailableMinutes),
                    $this->formatMinutesCompact(max(0, $dayRemainingMinutes))
                );
        } else {
            $availabilityLabel = 'Availability not set';
        }

        // 7-day capacity picker options for Move to today / Choose another day / Partial remaining work
        $dayCapacityOptions = $this->buildDayCapacityOptions(
            $todayDate,
            $selectedDate,
            $tz,
            $availabilityConfig,
            $allocatedMinutesByDate,
            $untimedCountByDate
        );

        // Read-only streak summary (0 DB writes; never substitutes 0 on DB failure)
        if (isset($this->simulatedFailures['streak'])) {
            $streakState = [
                'status'           => 'unavailable',
                'current_streak'   => null,
                'formatted'        => 'Unavailable',
                'last_active_date' => null,
                'detail_label'     => 'Streak temporarily unavailable',
            ];
        } else {
            try {
                $studySvc = new StudyActivityService($this->wpdb);
                $missionSvc = new MissionService($this->wpdb, $studySvc);
                $streakDto = $missionSvc->getStreakSummaryReadOnly($studentId);
                $streakDays = (int) ($streakDto->streakCount ?? ($streakDto->currentStreak ?? 0));
                $lastActiveDate = (string) ($streakDto->lastCompletedAt ?? ($streakDto->lastActiveDate ?? 'Never'));
                $streakState = [
                    'status'           => 'ok',
                    'current_streak'   => $streakDays,
                    'formatted'        => $streakDays === 1 ? '1 day' : "{$streakDays} days",
                    'last_active_date' => $lastActiveDate,
                    'detail_label'     => $streakDays > 0
                        ? sprintf('%d meaningful study %s in a row', $streakDays, $streakDays === 1 ? 'day' : 'days')
                        : 'No active study streak yet',
                ];
            } catch (Throwable $e) {
                $streakState = [
                    'status'           => 'unavailable',
                    'current_streak'   => null,
                    'formatted'        => 'Unavailable',
                    'last_active_date' => null,
                    'detail_label'     => 'Streak temporarily unavailable',
                ];
            }
        }

        // Read-only Win Vault state for selected date (0 DB writes; never substitutes 0 on DB failure)
        $recordedDayWinsState = $this->queryRecordedWinsStateForDay($studentId, $selectedDate, $tz, $completedOnDay);

        // 8. Build links (parent-scoped when applicable)
        $links = [
            'refocus_home_url'   => $isParentViewer
                ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus'))
                : site_url('/dashboard/refocus'),
            'weekly_planner_url' => $isParentViewer
                ? add_query_arg(['student_id' => $studentId, 'date' => $selectedDate], site_url('/dashboard/refocus/weekly-planner'))
                : add_query_arg('date', $selectedDate, site_url('/dashboard/refocus/weekly-planner')),
            'blueprint_url'      => $isParentViewer
                ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/blueprint'))
                : site_url('/dashboard/refocus/blueprint'),
            'rank_snapshot_url'  => $isParentViewer
                ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/rank-snapshot'))
                : site_url('/dashboard/refocus/rank-snapshot'),
            'focus_blocks_url'   => $isParentViewer
                ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/focus-blocks'))
                : site_url('/dashboard/refocus/focus-blocks'),
            'win_vault_url'      => $isParentViewer
                ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/progress-wins?tab=win-vault'))
                : site_url('/dashboard/refocus/progress-wins?tab=win-vault'),
        ];

        // 9. Determine Section 9 Empty / Incomplete / All-Completed / Active State honestly
        $hasAnyPlanTasks = ($totalActiveDatedTasksAcrossPlan + count($unscheduledMissions)) > 0;
        $screenState = $this->resolveScreenState(
            $studentId,
            $selectedDate,
            $isToday,
            $tz,
            $hasAnyPlanTasks,
            $dayTotalCount,
            $dayCompletedCount,
            $dayIncompleteCount,
            count($unscheduledMissions),
            count($overdueMissions),
            $availabilityConfig,
            $rawRankData,
            $rawBlueprintData,
            $links,
            $isParentViewer,
            $recordedDayWinsState
        );

        return [
            'revision'               => $currentRevision,
            'can_edit'               => !$isParentViewer,
            'is_parent_viewer'       => $isParentViewer,
            'highlight_task_id'      => $highlightTaskId !== '' ? $highlightTaskId : null,
            'clock'                  => [
                'timezone'   => $tz->getName(),
                'today_date' => $todayDate,
                'now_hm'     => $nowHm,
                'now_iso'    => $nowDt->format(DATE_ATOM),
            ],
            'selected_day'           => [
                'date'           => $selectedDate,
                'day_name'       => $dayName,
                'day_short'      => $selectedDt->format('D'),
                'date_heading'   => $selectedDt->format('l, j F Y'),
                'date_short'     => $selectedDt->format('D, j M Y'),
                'prev_date'      => $prevDate,
                'next_date'      => $nextDate,
                'today_date'     => $todayDate,
                'is_today'       => $isToday,
                'is_past'        => $isPast,
                'is_future'      => $isFuture,
                'week_key'       => $activeWeekKey,
                'relative_badge' => $relativeBadge,
            ],
            'summary'                => [
                'allocated_time'      => [
                    'minutes'       => $dayAllocatedMinutes,
                    'formatted'     => $allocatedFormatted,
                    'timed_count'   => $dayTimedDurationCount,
                    'untimed_count' => $dayUntimedCount,
                    'detail_label'  => $allocatedDetail,
                ],
                'recorded_study_time' => [
                    'status'                  => $recordedDayFocus['status'],
                    'minutes'                 => $recordedDayFocus['minutes'],
                    'formatted'               => $recordedDayFocus['formatted'],
                    'sessions_count'          => $recordedDayFocus['sessions_count'],
                    'detail_label'            => $recordedDayFocus['detail_label'],
                    'manual_reported_minutes' => $dayManualReportedMinutes,
                    'manual_detail_label'     => $dayManualReportedMinutes > 0
                        ? sprintf('Manually reported: %s (tracked separately from Focus Blocks)', $this->formatMinutesCompact($dayManualReportedMinutes))
                        : null,
                ],
                'completed_missions'  => [
                    'completed_count' => $dayCompletedCount,
                    'total_count'     => $dayTotalCount,
                    'remaining_count' => $dayIncompleteCount,
                    'completion_pct'  => $completionPct,
                    'label'           => sprintf('%d / %d', $dayCompletedCount, $dayTotalCount),
                    'detail_label'    => $dayTotalCount > 0
                        ? sprintf('%d of %d scheduled %s reported complete', $dayCompletedCount, $dayTotalCount, $dayTotalCount === 1 ? 'mission' : 'missions')
                        : 'No missions scheduled for this date',
                ],
                'availability'        => [
                    'is_set'                => $availabilityConfig['is_set'],
                    'source'                => $availabilityConfig['source'],
                    'weekly_hours'          => $availabilityConfig['weekly_hours'],
                    'buffer_minutes'        => $availabilityConfig['buffer_minutes'],
                    'day_available_hours'   => $dayAvailableHours,
                    'day_available_minutes' => $dayAvailableMinutes,
                    'day_remaining_minutes' => $dayRemainingMinutes,
                    'is_over_capacity'      => $isOverCapacity,
                    'label'                 => $availabilityLabel,
                    'setup_action_label'    => $availabilityConfig['is_set'] ? 'Adjust availability' : 'Set availability',
                ],
                'streak'              => $streakState,
                'wins'                => $recordedDayWinsState,
            ],
            'day_capacity_options'   => $dayCapacityOptions,
            'screen_state'           => $screenState,
            'overdue_missions'       => $overdueMissions,
            'next_mission'           => $nextMission,
            'remaining_missions'     => $remainingMissions,
            'unscheduled_missions'   => $unscheduledMissions,
            'completed_missions'     => $completedOnDay,
            'recorded_day_receipts'  => $recordedDayHistoryReceipts,
            'links'                  => $links,
        ];
    }

    /**
     * Evaluate saved weekly study availability without inventing fake defaults.
     *
     * @param array<string, mixed> $rawPlannerData
     * @param array<string, mixed> $rawBlueprintData
     * @return array<string, mixed>
     */
    protected function evaluateAvailability(array $rawPlannerData, array $rawBlueprintData): array
    {
        $pAssump = is_array($rawPlannerData['assumptions'] ?? null) ? $rawPlannerData['assumptions'] : [];
        $bpAssump = is_array($rawBlueprintData['assumptions'] ?? null) ? $rawBlueprintData['assumptions'] : [];

        $isSet = false;
        $source = null;
        $weeklyHours = null;

        if (
            array_key_exists('weekly_availability_hours', $pAssump)
            && $pAssump['weekly_availability_hours'] !== null
            && $pAssump['weekly_availability_hours'] !== ''
            && is_numeric($pAssump['weekly_availability_hours'])
            && (float) $pAssump['weekly_availability_hours'] > 0
        ) {
            $isSet = true;
            $source = 'power_planner';
            $weeklyHours = round((float) $pAssump['weekly_availability_hours'], 2);
        } elseif (
            !array_key_exists('weekly_availability_hours', $pAssump)
            && isset($bpAssump['weekly_hours'])
            && is_numeric($bpAssump['weekly_hours'])
            && (float) $bpAssump['weekly_hours'] > 0
        ) {
            $isSet = true;
            $source = 'blueprint';
            $weeklyHours = round((float) $bpAssump['weekly_hours'], 2);
        }

        $dailyLimits = [];
        if ($isSet && $weeklyHours !== null) {
            $rawDaily = is_array($pAssump['daily_availability_hours'] ?? null) ? $pAssump['daily_availability_hours'] : [];
            foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $d) {
                $dailyLimits[$d] = isset($rawDaily[$d]) && is_numeric($rawDaily[$d])
                    ? round((float) $rawDaily[$d], 2)
                    : round($weeklyHours / 7, 2);
            }
        }

        return [
            'is_set'                   => $isSet,
            'source'                   => $source,
            'weekly_hours'             => $weeklyHours,
            'buffer_minutes'           => isset($pAssump['buffer_minutes']) && is_numeric($pAssump['buffer_minutes'])
                ? max(0, (int) $pAssump['buffer_minutes'])
                : 0,
            'daily_availability_hours' => $dailyLimits,
        ];
    }

    /**
     * Build 7-day capacity options (from student Today) for rescheduling overdue/partial/unscheduled work.
     *
     * @param array<string, mixed> $availabilityConfig
     * @param array<string, int>   $allocatedMinutesByDate
     * @param array<string, int>   $untimedCountByDate
     * @return array<int, array<string, mixed>>
     */
    protected function buildDayCapacityOptions(
        string $todayDate,
        string $selectedDate,
        DateTimeZone $tz,
        array $availabilityConfig,
        array $allocatedMinutesByDate,
        array $untimedCountByDate
    ): array {
        $dates = [];
        $baseDt = new DateTimeImmutable($todayDate . ' 00:00:00', $tz);
        for ($i = 0; $i < 7; $i++) {
            $dates[] = $baseDt->modify("+{$i} days")->format('Y-m-d');
        }
        if (!in_array($selectedDate, $dates, true) && $selectedDate >= $todayDate) {
            $dates[] = $selectedDate;
            sort($dates);
        }

        $options = [];
        foreach ($dates as $dStr) {
            $dt = new DateTimeImmutable($dStr . ' 00:00:00', $tz);
            $dName = $dt->format('l');
            $allocMin = (int) ($allocatedMinutesByDate[$dStr] ?? 0);
            $untimedCnt = (int) ($untimedCountByDate[$dStr] ?? 0);
            $isTod = ($dStr === $todayDate);
            $isTom = ($dStr === $baseDt->modify('+1 day')->format('Y-m-d'));

            $prefix = $isTod ? 'Today · ' : ($isTom ? 'Tomorrow · ' : '');
            $dayLabel = $prefix . $dt->format('D, j M');

            $availMin = null;
            $remMin = null;
            if (!empty($availabilityConfig['is_set'])) {
                $dHours = (float) ($availabilityConfig['daily_availability_hours'][$dName] ?? (((float) $availabilityConfig['weekly_hours']) / 7));
                $availMin = (int) round($dHours * 60);
                $remMin = $availMin - $allocMin;
                $capLabel = $remMin >= 0
                    ? sprintf('%s free of %s', $this->formatMinutesCompact($remMin), $this->formatMinutesCompact($availMin))
                    : sprintf('%s over budget', $this->formatMinutesCompact(abs($remMin)));
            } else {
                $capLabel = $allocMin > 0
                    ? sprintf('%s planned · availability not set', $this->formatMinutesCompact($allocMin))
                    : '0m planned · availability not set';
            }

            if ($untimedCnt > 0) {
                $capLabel .= sprintf(' (+%d untimed)', $untimedCnt);
            }

            $options[] = [
                'date'              => $dStr,
                'day_name'          => $dName,
                'label'             => $dayLabel,
                'is_today'          => $isTod,
                'allocated_minutes' => $allocMin,
                'available_minutes' => $availMin,
                'remaining_minutes' => $remMin,
                'untimed_count'     => $untimedCnt,
                'capacity_label'    => $capLabel,
            ];
        }

        return $options;
    }

    /**
     * Load course & lesson catalog index (including unpublished/unentitled diagnosis) so linked lessons
     * are either opened directly OR explained honestly without showing a dead `Open lesson` button.
     *
     * @return array{all_by_id:array<int,array<string,mixed>>,entitled_by_chapter:array<string,array<string,mixed>>}
     */
    protected function loadLessonCatalogIndex(int $studentId): array
    {
        $index = ['all_by_id' => [], 'entitled_by_chapter' => []];
        $coursesTable = $this->wpdb->prefix . 'cnm_courses';
        $lessonsTable = $this->wpdb->prefix . 'cnm_course_lessons';

        if (
            !$this->tableExistsChecked($coursesTable, 'lesson_catalog_courses')
            || !$this->tableExistsChecked($lessonsTable, 'lesson_catalog_lessons')
        ) {
            return $index;
        }

        $isFixture = !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true));
        $hasCourseFixtureCol = (bool) $this->runCheckedDbCall(
            static fn($db) => $db->get_var("SHOW COLUMNS FROM {$coursesTable} LIKE 'is_test_fixture'"),
            'lesson_catalog_fixture_column_check'
        );
        $fixtureFilter = (!$isFixture && $hasCourseFixtureCol)
            ? 'WHERE COALESCE(c.is_test_fixture, 0) = 0'
            : '';

        $rows = $this->runCheckedDbCall(
            static fn($db) => $db->get_results(
                "SELECT l.id, l.course_id, l.title, l.status AS lesson_status,
                        c.title AS course_title, c.product_code, c.status AS course_status
                 FROM {$lessonsTable} l
                 LEFT JOIN {$coursesTable} c ON c.id = l.course_id
                 {$fixtureFilter}
                 ORDER BY l.id ASC
                 LIMIT 500",
                ARRAY_A
            ),
            'lesson_catalog_select'
        ) ?: [];

        $entitledCache = [];
        $lessonMetaMap = \CNM\Dashboard\Database\EntityMetaRepository::getMany(
            'lesson',
            array_map(static fn(array $r): int => (int) ($r['id'] ?? 0), $rows)
        );
        foreach ($rows as $r) {
            $lid = (int) ($r['id'] ?? 0);
            if ($lid <= 0) {
                continue;
            }
            $prod = strtolower(trim((string) ($r['product_code'] ?? '')));
            if ($prod !== '' && !array_key_exists($prod, $entitledCache)) {
                $entitledCache[$prod] = $this->auth !== null
                    ? $this->auth->hasStudentProductAccess($studentId, $prod)
                    : true;
            }
            $hasEntitlement = ($prod !== '') ? !empty($entitledCache[$prod]) : false;
            $lessonPublished = strtolower((string) ($r['lesson_status'] ?? '')) === 'published';
            $coursePublished = strtolower((string) ($r['course_status'] ?? '')) === 'published';
            $isAccessible = ($lessonPublished && $coursePublished && $hasEntitlement);

            $missingReason = null;
            if (!$coursePublished || !$lessonPublished) {
                $missingReason = 'This linked lesson is not published yet. You can still study this mission in a Focus Block or record your outcome.';
            } elseif (!$hasEntitlement) {
                $prodUpper = $prod !== '' ? strtoupper($prod) : 'Course';
                $missingReason = "Your account does not include {$prodUpper} course access for this lesson. You can still study in a Focus Block or record your outcome.";
            }

            $entry = [
                'id'             => $lid,
                'title'          => (string) ($r['title'] ?? 'Course lesson'),
                'course_title'   => (string) ($r['course_title'] ?? ''),
                'product_code'   => strtoupper($prod),
                'accessible'     => $isAccessible,
                'missing_reason' => $missingReason,
            ];
            $index['all_by_id'][$lid] = $entry;

            if ($isAccessible) {
                $normCourse = ChapterPriorityEngine::normalizeChapterName((string) ($r['course_title'] ?? ''));
                if ($normCourse !== '' && !isset($index['entitled_by_chapter'][$normCourse])) {
                    $index['entitled_by_chapter'][$normCourse] = $entry;
                }
                $normLesson = ChapterPriorityEngine::normalizeChapterName((string) ($r['title'] ?? ''));
                if ($normLesson !== '' && !isset($index['entitled_by_chapter'][$normLesson])) {
                    $index['entitled_by_chapter'][$normLesson] = $entry;
                }
                $lMeta = $lessonMetaMap[$lid] ?? [];
                if (is_array($lMeta) && !empty($lMeta['chapter'])) {
                    $normMetaChap = ChapterPriorityEngine::normalizeChapterName((string) $lMeta['chapter']);
                    if ($normMetaChap !== '' && !isset($index['entitled_by_chapter'][$normMetaChap])) {
                        $index['entitled_by_chapter'][$normMetaChap] = $entry;
                    }
                }
            }
        }

        return $index;
    }

    /**
     * Query deduplicated Focus Block sessions grouped by `mission_id` for a student.
     *
     * @return array<string, array{completed_count:int,recorded_seconds:int,recorded_minutes:int,has_active_session:bool,last_completed_at:?string}>
     */
    protected function queryFocusSessionsByMission(int $studentId): array
    {
        if (isset($this->simulatedFailures['focus_sessions'])) {
            throw new RuntimeException($this->simulatedFailures['focus_sessions']);
        }

        $table = $this->wpdb->prefix . 'cnm_focus_sessions';
        if (!$this->tableExistsChecked($table, 'focus_sessions_by_mission')) {
            return [];
        }

        $rows = $this->runCheckedDbCall(
            static fn($db) => $db->get_results($db->prepare(
                "SELECT session_id, session_uuid, mission_id, duration_seconds, completion_status, started_at, completed_at
                 FROM {$table}
                 WHERE student_id = %d
                   AND mission_id IS NOT NULL
                   AND mission_id != ''
                 ORDER BY session_id ASC",
                $studentId
            ), ARRAY_A),
            'focus_sessions_by_mission_select'
        ) ?: [];

        $seenKeys = [];
        $grouped = [];
        foreach ($rows as $row) {
            $dedupKey = !empty($row['session_uuid']) ? ('uuid:' . (string) $row['session_uuid']) : ('id:' . (string) ($row['session_id'] ?? ''));
            if (isset($seenKeys[$dedupKey])) {
                continue;
            }
            $seenKeys[$dedupKey] = true;

            $mId = trim((string) ($row['mission_id'] ?? ''));
            if ($mId === '') {
                continue;
            }
            if (!isset($grouped[$mId])) {
                $grouped[$mId] = [
                    'completed_count'    => 0,
                    'recorded_seconds'   => 0,
                    'recorded_minutes'   => 0,
                    'has_active_session' => false,
                    'last_completed_at'  => null,
                ];
            }

            $status = strtolower(trim((string) ($row['completion_status'] ?? '')));
            if (in_array($status, ['completed', 'finished_early'], true)) {
                $secs = max(0, (int) ($row['duration_seconds'] ?? 0));
                $grouped[$mId]['completed_count']++;
                $grouped[$mId]['recorded_seconds'] += $secs;
                $compAt = !empty($row['completed_at']) && $row['completed_at'] !== '0000-00-00 00:00:00'
                    ? (string) $row['completed_at']
                    : (string) ($row['started_at'] ?? '');
                if ($compAt !== '') {
                    $grouped[$mId]['last_completed_at'] = $compAt;
                }
            } elseif (in_array($status, ['in_progress', 'paused', 'active', 'ended_unsaved'], true)) {
                $grouped[$mId]['has_active_session'] = true;
            }
        }

        $activeTable = $this->wpdb->prefix . 'cnm_focus_sessions_active';
        if ($this->tableExistsChecked($activeTable, 'focus_sessions_active_by_mission')) {
            $activeRow = $this->runCheckedDbCall(
                static fn($db) => $db->get_row($db->prepare(
                    "SELECT mission_id, session_state FROM {$activeTable} WHERE student_id = %d AND mission_id IS NOT NULL AND mission_id != '' LIMIT 1",
                    $studentId
                ), ARRAY_A),
                'focus_sessions_active_by_mission_select'
            );
            if (is_array($activeRow) && !empty($activeRow['mission_id'])) {
                $amId = trim((string) $activeRow['mission_id']);
                if ($amId !== '') {
                    if (!isset($grouped[$amId])) {
                        $grouped[$amId] = [
                            'completed_count'    => 0,
                            'recorded_seconds'   => 0,
                            'recorded_minutes'   => 0,
                            'has_active_session' => true,
                            'last_completed_at'  => null,
                        ];
                    } else {
                        $grouped[$amId]['has_active_session'] = true;
                    }
                }
            }
        }

        foreach ($grouped as $mId => &$g) {
            $g['recorded_minutes'] = (int) round($g['recorded_seconds'] / 60);
        }
        unset($g);

        return $grouped;
    }

    /**
     * Query actual recorded Focus Block study time on `$selectedDate` in the student's timezone,
     * deduplicated by `uuid` / `session_id` so sessions are never double-counted.
     * Checks database errors immediately (including `SHOW TABLES`) and returns `unavailable` (`null` minutes) on failure.
     *
     * @return array<string, mixed>
     */
    protected function queryRecordedFocusTimeForDate(int $studentId, string $selectedDate, DateTimeZone $tz): array
    {
        if (isset($this->simulatedFailures['focus_sessions'])) {
            return [
                'status'         => 'unavailable',
                'minutes'        => null,
                'formatted'      => 'Unavailable',
                'sessions_count' => null,
                'detail_label'   => 'Recorded Focus Block time temporarily unavailable',
            ];
        }

        try {
            $table = $this->wpdb->prefix . 'cnm_focus_sessions';
            if (!$this->tableExistsChecked($table, 'focus_sessions_for_date')) {
                return [
                    'status'         => 'ok',
                    'minutes'        => 0,
                    'formatted'      => '0m',
                    'sessions_count' => 0,
                    'detail_label'   => 'No Focus Block sessions recorded on this date',
                ];
            }

            $rows = $this->runCheckedDbCall(
                static fn($db) => $db->get_results($db->prepare(
                    "SELECT *
                     FROM {$table}
                     WHERE student_id = %d
                       AND completion_status IN ('completed', 'finished_early')
                     ORDER BY session_id ASC",
                    $studentId
                ), ARRAY_A),
                'focus_sessions_for_date_select'
            ) ?: [];
        } catch (Throwable $e) {
            return [
                'status'         => 'unavailable',
                'minutes'        => null,
                'formatted'      => 'Unavailable',
                'sessions_count' => null,
                'detail_label'   => 'Recorded Focus Block time temporarily unavailable',
            ];
        }

        $seenKeys = [];
        $totalSecs = 0;
        $sessionsCount = 0;
        foreach ($rows as $r) {
            $dedupKey = !empty($r['session_uuid']) ? ('uuid:' . (string) $r['session_uuid']) : ('id:' . (string) ($r['session_id'] ?? ''));
            if (isset($seenKeys[$dedupKey])) {
                continue;
            }
            $seenKeys[$dedupKey] = true;

            if (!empty($r['daily_attribution_json'])) {
                $decodedAttr = json_decode((string) $r['daily_attribution_json'], true);
                if (is_array($decodedAttr)) {
                    $attributedSecs = max(0, (int) ($decodedAttr[$selectedDate] ?? 0));
                    if ($attributedSecs > 0) {
                        $sessionsCount++;
                        $totalSecs += $attributedSecs;
                    }
                    continue;
                }
            }

            $rowDate = '';
            if (!empty($r['completed_at_utc']) && $r['completed_at_utc'] !== '0000-00-00 00:00:00') {
                try {
                    $rowDate = (new DateTimeImmutable((string) $r['completed_at_utc'], new DateTimeZone('UTC')))
                        ->setTimezone($tz)
                        ->format('Y-m-d');
                } catch (Throwable $e) {
                    $rowDate = '';
                }
            }
            if ($rowDate === '') {
                $localTs = (!empty($r['completed_at']) && $r['completed_at'] !== '0000-00-00 00:00:00')
                    ? (string) $r['completed_at']
                    : (string) ($r['started_at'] ?? '');
                $rowDate = $localTs !== '' ? substr($localTs, 0, 10) : '';
            }

            if ($rowDate === $selectedDate) {
                $sessionsCount++;
                $totalSecs += max(0, (int) ($r['duration_seconds'] ?? 0));
            }
        }

        $mins = (int) round($totalSecs / 60);
        return [
            'status'         => 'ok',
            'minutes'        => $mins,
            'formatted'      => $this->formatMinutesCompact($mins),
            'sessions_count' => $sessionsCount,
            'detail_label'   => $sessionsCount > 0
                ? sprintf('%d completed Focus %s', $sessionsCount, $sessionsCount === 1 ? 'Block' : 'Blocks')
                : 'From actual recorded Focus Blocks only',
        ];
    }

    /**
     * Enrich a normalized canonical task block with destination diagnosis, primary/secondary actions,
     * Focus Block handoff URL, recorded Focus Block metrics, overdue context, and parent privacy filtering.
     *
     * @param array<string, mixed>      $task
     * @param array<string, mixed>      $catalogIndex
     * @param array<string, mixed>|null $missionFocusStats
     * @return array<string, mixed>
     */
    protected function enrichMission(
        array $task,
        string $selectedDate,
        string $todayDate,
        array $catalogIndex,
        ?array $missionFocusStats,
        bool $isParentViewer,
        bool $focusSessionsUnavailable = false
    ): array {
        $taskId = (string) ($task['id'] ?? '');
        $source = strtolower(trim((string) ($task['source'] ?? 'planner')));
        $sourceId = !empty($task['source_id']) ? (int) $task['source_id'] : 0;
        $rawSourceUrl = !empty($task['source_url']) ? trim((string) $task['source_url']) : '';
        $taskType = trim((string) ($task['task_type'] ?? 'Study'));
        $taskTypeLower = strtolower($taskType);

        // Extract lesson ID if source_url points to /dashboard/courses/lesson/{id}
        $urlLessonId = 0;
        if ($rawSourceUrl !== '' && preg_match('#/courses/lesson/(\d+)#', $rawSourceUrl, $lm)) {
            $urlLessonId = (int) $lm[1];
        }
        $effectiveLessonId = $sourceId > 0 && ($source === 'lesson' || $urlLessonId > 0)
            ? $sourceId
            : $urlLessonId;

        // Suggested Focus Block duration (clamped 15..300m for Focus Block timer; 45m suggested when mission is untimed)
        $hasExplicitDur = !empty($task['has_duration']) && $task['duration'] !== null && (int) $task['duration'] > 0;
        $suggestedFocusMinutes = $hasExplicitDur
            ? max(15, min(300, (int) $task['duration']))
            : 45;

        $effectiveObjective = trim((string) ($task['objective'] ?? '')) !== ''
            ? trim((string) $task['objective'])
            : (string) ($task['title'] ?? 'Study mission');

        // Resolve linked activity destination honestly (Section 5)
        $destination = [
            'kind'           => 'self_study',
            'available'      => false,
            'action_label'   => null,
            'activity_title' => null,
            'url'            => null,
            'missing_reason' => null,
        ];

        $isLessonIntent = ($source === 'lesson' || $effectiveLessonId > 0);
        if ($isLessonIntent) {
            if ($effectiveLessonId > 0 && isset($catalogIndex['all_by_id'][$effectiveLessonId])) {
                $lessonEntry = $catalogIndex['all_by_id'][$effectiveLessonId];
                if (!empty($lessonEntry['accessible'])) {
                    $lessonUrl = add_query_arg(
                        [
                            'return_to'   => 'daily_missions',
                            'return_date' => $selectedDate,
                            'task_id'     => $taskId,
                        ],
                        site_url('/dashboard/courses/lesson/' . $effectiveLessonId)
                    );
                    $destination = [
                        'kind'           => 'lesson',
                        'available'      => true,
                        'action_label'   => 'Open lesson',
                        'activity_title' => $lessonEntry['title'],
                        'url'            => $lessonUrl,
                        'missing_reason' => null,
                    ];
                } else {
                    $destination = [
                        'kind'           => 'lesson_unavailable',
                        'available'      => false,
                        'action_label'   => null,
                        'activity_title' => $lessonEntry['title'],
                        'url'            => null,
                        'missing_reason' => $lessonEntry['missing_reason']
                            ?: 'This linked lesson is currently unavailable. Study in a Focus Block or record your outcome.',
                    ];
                }
            } else {
                $destination = [
                    'kind'           => 'lesson_unavailable',
                    'available'      => false,
                    'action_label'   => null,
                    'activity_title' => null,
                    'url'            => null,
                    'missing_reason' => $effectiveLessonId > 0
                        ? 'The linked lesson could not be found in the course catalog. You can still study in a Focus Block or record your outcome.'
                        : 'No published lesson is linked to this mission yet. You can study in a Focus Block or edit the mission.',
                ];
            }
        } elseif ($source === 'review_queue' || !empty($task['review_item_uid']) || str_contains($taskTypeLower, 'revision') || str_contains($taskTypeLower, 'review') || str_contains($rawSourceUrl, '#revision')) {
            $revBase = ($rawSourceUrl !== '' && !str_contains($rawSourceUrl, '/courses/lesson/'))
                ? (str_starts_with($rawSourceUrl, 'http') ? $rawSourceUrl : site_url($rawSourceUrl))
                : (site_url('/dashboard') . '#revision');
            $revParts = explode('#', $revBase, 2);
            $revUrl = add_query_arg(
                [
                    'return_to'   => 'daily_missions',
                    'return_date' => $selectedDate,
                    'task_id'     => $taskId,
                ],
                $revParts[0]
            ) . (isset($revParts[1]) ? ('#' . $revParts[1]) : '#revision');

            $destination = [
                'kind'           => 'revision',
                'available'      => true,
                'action_label'   => 'Open revision',
                'activity_title' => !empty($task['source_title']) ? (string) $task['source_title'] : 'Spaced Revision Queue',
                'url'            => $revUrl,
                'missing_reason' => null,
            ];
        } elseif ($source === 'test' || in_array($taskTypeLower, ['test', 'mock test', 'sectional test', 'quiz'], true) || str_contains($rawSourceUrl, '#tests')) {
            if ($source === 'test' && $rawSourceUrl === '' && $sourceId <= 0 && !empty($task['destination_unavailable'])) {
                $destination = [
                    'kind'           => 'test_unavailable',
                    'available'      => false,
                    'action_label'   => null,
                    'activity_title' => null,
                    'url'            => null,
                    'missing_reason' => 'No online test is linked to this mission yet. Study in a Focus Block or record your outcome.',
                ];
            } else {
                $testBase = $rawSourceUrl !== ''
                    ? (str_starts_with($rawSourceUrl, 'http') ? $rawSourceUrl : site_url($rawSourceUrl))
                    : (site_url('/dashboard') . '#tests');
                $tParts = explode('#', $testBase, 2);
                $testUrl = add_query_arg(
                    [
                        'return_to'   => 'daily_missions',
                        'return_date' => $selectedDate,
                        'task_id'     => $taskId,
                    ],
                    $tParts[0]
                ) . (isset($tParts[1]) ? ('#' . $tParts[1]) : '');

                $destination = [
                    'kind'           => 'test',
                    'available'      => true,
                    'action_label'   => 'Start test',
                    'activity_title' => !empty($task['source_title']) ? (string) $task['source_title'] : 'Assessment / Mock Test',
                    'url'            => $testUrl,
                    'missing_reason' => null,
                ];
            }
        } elseif ($source === 'practice' || ($rawSourceUrl !== '' && in_array($taskTypeLower, ['practice', 'problem solving', 'pyq', 'drill', 'numericals'], true))) {
            if ($sourceId > 0 && $rawSourceUrl === '') {
                // Linked to a course practice lesson ID
                if (isset($catalogIndex['all_by_id'][$sourceId]) && !empty($catalogIndex['all_by_id'][$sourceId]['accessible'])) {
                    $pLesson = $catalogIndex['all_by_id'][$sourceId];
                    $pUrl = add_query_arg(
                        [
                            'return_to'   => 'daily_missions',
                            'return_date' => $selectedDate,
                            'task_id'     => $taskId,
                        ],
                        site_url('/dashboard/courses/lesson/' . $sourceId)
                    );
                    $destination = [
                        'kind'           => 'practice',
                        'available'      => true,
                        'action_label'   => 'Open practice',
                        'activity_title' => $pLesson['title'],
                        'url'            => $pUrl,
                        'missing_reason' => null,
                    ];
                } else {
                    $missingMsg = isset($catalogIndex['all_by_id'][$sourceId])
                        ? ($catalogIndex['all_by_id'][$sourceId]['missing_reason'] ?: 'Linked practice set is unavailable.')
                        : 'Linked practice set could not be found. You can still study in a Focus Block or record your outcome.';
                    $destination = [
                        'kind'           => 'practice_unavailable',
                        'available'      => false,
                        'action_label'   => null,
                        'activity_title' => null,
                        'url'            => null,
                        'missing_reason' => $missingMsg,
                    ];
                }
            } elseif ($rawSourceUrl !== '') {
                $pBase = str_starts_with($rawSourceUrl, 'http') ? $rawSourceUrl : site_url($rawSourceUrl);
                $pParts = explode('#', $pBase, 2);
                $pUrl = add_query_arg(
                    [
                        'return_to'   => 'daily_missions',
                        'return_date' => $selectedDate,
                        'task_id'     => $taskId,
                    ],
                    $pParts[0]
                ) . (isset($pParts[1]) ? ('#' . $pParts[1]) : '');

                $destination = [
                    'kind'           => 'practice',
                    'available'      => true,
                    'action_label'   => 'Open practice',
                    'activity_title' => !empty($task['source_title']) ? (string) $task['source_title'] : 'Practice activity',
                    'url'            => $pUrl,
                    'missing_reason' => null,
                ];
            } else {
                $destination = [
                    'kind'           => 'practice_unavailable',
                    'available'      => false,
                    'action_label'   => null,
                    'activity_title' => null,
                    'url'            => null,
                    'missing_reason' => 'No digital practice set is linked to this mission. Work through your problem set in a Focus Block and record your outcome.',
                ];
            }
        } elseif (!empty($task['is_autopsy_task']) || $source === 'mock_autopsy') {
            $autopsyUrl = add_query_arg(
                [
                    'return_to'   => 'daily_missions',
                    'return_date' => $selectedDate,
                    'task_id'     => $taskId,
                ],
                site_url('/dashboard')
            ) . '#refocus-autopsy';
            $destination = [
                'kind'           => 'revision',
                'available'      => true,
                'action_label'   => 'Open revision',
                'activity_title' => 'Mock Autopsy Review',
                'url'            => $autopsyUrl,
                'missing_reason' => null,
            ];
        } else {
            // Check if a theory/concept chapter matches an entitled published course lesson
            $chapNorm = ChapterPriorityEngine::normalizeChapterName((string) ($task['chapter'] ?? ''));
            if (
                in_array($taskTypeLower, ['theory', 'lesson', 'concept'], true)
                && $chapNorm !== ''
                && isset($catalogIndex['entitled_by_chapter'][$chapNorm])
            ) {
                $matchedLesson = $catalogIndex['entitled_by_chapter'][$chapNorm];
                $lessonUrl = add_query_arg(
                    [
                        'return_to'   => 'daily_missions',
                        'return_date' => $selectedDate,
                        'task_id'     => $taskId,
                    ],
                    site_url('/dashboard/courses/lesson/' . (int) $matchedLesson['id'])
                );
                $destination = [
                    'kind'           => 'lesson',
                    'available'      => true,
                    'action_label'   => 'Open lesson',
                    'activity_title' => $matchedLesson['title'],
                    'url'            => $lessonUrl,
                    'missing_reason' => null,
                ];
            }
        }

        // Build Focus Block handoff URL passing existing task ID, objective, linked activity, suggested duration & return connection
        $focusBlockUrl = null;
        if (!$isParentViewer && $taskId !== '') {
            $focusArgs = [
                'focus_task_id'      => $taskId,
                'focus_source'       => 'daily_missions',
                'return_to'          => 'daily_missions',
                'return_date'        => $selectedDate,
                'suggested_duration' => $suggestedFocusMinutes,
                'focus_objective'    => mb_substr($effectiveObjective, 0, 180),
            ];
            if (!empty($destination['available']) && !empty($destination['activity_title'])) {
                $focusArgs['linked_activity'] = mb_substr((string) $destination['activity_title'], 0, 140);
            }
            if (!empty($destination['available']) && !empty($destination['url'])) {
                $focusArgs['linked_activity_url'] = (string) $destination['url'];
            }
            $focusBlockUrl = site_url('/dashboard/refocus/focus-blocks') . '?' . http_build_query($focusArgs, '', '&', PHP_QUERY_RFC3986);
        }

        // Primary & Secondary mission actions (Section 5)
        $primaryAction = null;
        $secondaryAction = null;
        if (!$isParentViewer) {
            if (!empty($destination['available']) && !empty($destination['url']) && !empty($destination['action_label'])) {
                $primaryAction = [
                    'kind'  => $destination['kind'],
                    'label' => $destination['action_label'],
                    'url'   => $destination['url'],
                ];
                $secondaryAction = [
                    'kind'  => 'focus_block',
                    'label' => 'Study in a Focus Block',
                    'url'   => $focusBlockUrl,
                ];
            } else {
                $primaryAction = [
                    'kind'  => 'focus_block',
                    'label' => 'Study in a Focus Block',
                    'url'   => $focusBlockUrl,
                ];
                $secondaryAction = null;
            }
        }

        // Scheduled time & duration display labels (untimed work remains visibly untimed)
        $scheduledTimeLabel = null;
        if (!empty($task['start_time'])) {
            $scheduledTimeLabel = !empty($task['end_time'])
                ? ($task['start_time'] . ' – ' . $task['end_time'])
                : (string) $task['start_time'];
        }
        $durationLabel = $hasExplicitDur
            ? ((int) $task['duration'] . ' min')
            : 'Untimed';
        if (
            ($task['outcome_state'] ?? null) === 'partial'
            && !empty($task['original_duration'])
            && $hasExplicitDur
            && (int) $task['original_duration'] !== (int) $task['duration']
        ) {
            $durationLabel = sprintf('%d min remaining (of %d min)', (int) $task['duration'], (int) $task['original_duration']);
        }

        // Overdue metadata if scheduled before today
        $schedDate = $task['scheduled_date'] ?? null;
        $isOverdue = ($schedDate !== null && $schedDate < $todayDate && empty($task['is_completed']));
        $scheduledDateLabel = null;
        $daysOverdue = 0;
        if ($schedDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $schedDate)) {
            $sDt = new DateTimeImmutable((string) $schedDate);
            $tDt = new DateTimeImmutable($todayDate);
            $scheduledDateLabel = $sDt->format('D, j M');
            if ($isOverdue) {
                $daysOverdue = max(1, (int) $tDt->diff($sDt)->days);
                if ($daysOverdue === 1) {
                    $scheduledDateLabel = 'Yesterday · ' . $scheduledDateLabel;
                } else {
                    $scheduledDateLabel = $daysOverdue . ' days ago · ' . $scheduledDateLabel;
                }
            }
        }

        // Outcome status badge
        $outcomeState = $task['outcome_state'] ?? null;
        $outcomeBadge = match ($outcomeState) {
            'completed'       => ['key' => 'completed', 'label' => 'Completed'],
            'partial'         => ['key' => 'partial', 'label' => 'Partially completed'],
            'blocked'         => ['key' => 'blocked', 'label' => 'Blocked'],
            'could_not_start' => ['key' => 'could_not_start', 'label' => "Couldn't start"],
            default           => ['key' => 'not_started', 'label' => 'Not started'],
        };

        if ($focusSessionsUnavailable) {
            $focusSummary = [
                'status'             => 'unavailable',
                'completed_count'    => null,
                'recorded_minutes'   => null,
                'has_active_session' => false,
                'label'              => 'Focus Block time unavailable',
            ];
        } else {
            $focusSummary = [
                'status'             => 'ok',
                'completed_count'    => (int) ($missionFocusStats['completed_count'] ?? 0),
                'recorded_minutes'   => (int) ($missionFocusStats['recorded_minutes'] ?? 0),
                'has_active_session' => !empty($missionFocusStats['has_active_session']),
                'label'              => ((int) ($missionFocusStats['recorded_minutes'] ?? 0)) > 0
                    ? sprintf(
                        '%s recorded in %d Focus %s',
                        $this->formatMinutesCompact((int) $missionFocusStats['recorded_minutes']),
                        (int) $missionFocusStats['completed_count'],
                        ((int) $missionFocusStats['completed_count']) === 1 ? 'Block' : 'Blocks'
                    )
                    : null,
            ];
        }

        $dayManualMinsForTask = (int) ($task['manual_minutes_by_date'][$selectedDate] ?? 0);
        $task['day_manual_reported_minutes'] = $dayManualMinsForTask;
        $task['scheduled_time_label'] = $scheduledTimeLabel;
        $task['duration_label'] = $durationLabel;
        $task['is_overdue'] = $isOverdue;
        $task['days_overdue'] = $daysOverdue;
        $task['scheduled_date_label'] = $scheduledDateLabel;
        $task['outcome_badge'] = $outcomeBadge;
        $task['destination'] = $isParentViewer
            ? [
                'kind'           => $destination['kind'],
                'available'      => $destination['available'],
                'action_label'   => null,
                'activity_title' => $destination['activity_title'],
                'url'            => null,
                'missing_reason' => null,
            ]
            : $destination;
        $task['primary_action'] = $primaryAction;
        $task['secondary_action'] = $secondaryAction;
        $task['focus_block_url'] = $focusBlockUrl;
        $task['suggested_focus_minutes'] = $suggestedFocusMinutes;
        $task['focus_sessions'] = $focusSummary;

        // Parent privacy boundary (Section 10): strip private reflections, notes, blocker reasons, and mentor note details
        if ($isParentViewer) {
            unset(
                $task['completion_note'],
                $task['completion_history'],
                $task['notes'],
                $task['blocked_reason']
            );
            if (!empty($task['mentor_feedback_id']) && !empty($task['priority_reason'])) {
                $task['priority_reason'] = null;
            }
        }

        return $task;
    }

    /**
     * Extract a read-only outcome receipt when an outcome (e.g. partial progress) was recorded with
     * `study_date === $selectedDate` and the task's remaining work now lives on `$currentPlacementDate`
     * (another date or `null` unscheduled).
     *
     * @param array<string, mixed> $normTask
     * @return array<string, mixed>|null
     */
    protected function extractOutcomeReceiptForDate(
        array $normTask,
        string $selectedDate,
        ?string $currentPlacementDate,
        bool $isParentViewer
    ): ?array {
        $history = is_array($normTask['completion_history'] ?? null) ? $normTask['completion_history'] : [];
        if (empty($history)) {
            return null;
        }

        $matchedEntry = null;
        foreach (array_reverse($history) as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $recStudyDate = trim((string) ($entry['study_date'] ?? ($entry['recorded_on_date'] ?? '')));
            $act = (string) ($entry['action'] ?? '');
            if ($recStudyDate === $selectedDate && in_array($act, ['partial', 'blocked', 'could_not_start', 'completed'], true)) {
                $matchedEntry = $entry;
                break;
            }
        }

        if ($matchedEntry === null) {
            return null;
        }

        $act = (string) ($matchedEntry['action'] ?? 'partial');
        $actionLabel = match ($act) {
            'partial'         => 'Partially completed',
            'blocked'         => 'Blocked',
            'could_not_start' => "Couldn't start",
            default           => 'Completed',
        };

        $whereNow = $currentPlacementDate !== null
            ? ('Remaining work moved to ' . (new DateTimeImmutable($currentPlacementDate))->format('D, j M'))
            : 'Remaining work left unscheduled';

        $dayManualForReceipt = (int) ($normTask['manual_minutes_by_date'][$selectedDate] ?? 0);

        return [
            'task_id'                   => (string) ($normTask['id'] ?? ''),
            'title'                     => (string) ($normTask['title'] ?? 'Study mission'),
            'subject'                   => (string) ($normTask['subject'] ?? 'General'),
            'subject_key'               => (string) ($normTask['subject_key'] ?? 'general'),
            'action'                    => $act,
            'action_label'              => $actionLabel,
            'study_date'                => $selectedDate,
            'scheduled_date_at_record'  => isset($matchedEntry['scheduled_date']) ? $matchedEntry['scheduled_date'] : null,
            'recorded_at'               => isset($matchedEntry['recorded_at']) ? (string) $matchedEntry['recorded_at'] : null,
            'manual_reported_minutes'   => $dayManualForReceipt > 0 ? $dayManualForReceipt : null,
            'completed_effort_minutes'  => isset($matchedEntry['completed_effort_minutes']) && is_numeric($matchedEntry['completed_effort_minutes'])
                ? (int) $matchedEntry['completed_effort_minutes']
                : null,
            'remaining_effort_minutes'  => isset($matchedEntry['remaining_effort_minutes']) && is_numeric($matchedEntry['remaining_effort_minutes'])
                ? (int) $matchedEntry['remaining_effort_minutes']
                : null,
            'next_step'                 => (string) ($matchedEntry['next_step'] ?? ''),
            'where_now_label'           => $whereNow,
            'note'                      => $isParentViewer ? null : (string) ($matchedEntry['outcome'] ?? ''),
            'timestamp'                 => (string) ($matchedEntry['timestamp'] ?? ''),
        ];
    }

    /**
     * Resolve Section 9 Empty / Incomplete / All-Completed / Active day screen state without inventing data.
     *
     * @param array<string, mixed> $availabilityConfig
     * @param array<string, mixed> $rawRankData
     * @param array<string, mixed> $rawBlueprintData
     * @param array<string, string> $links
     * @param array<string, mixed> $recordedDayWinsState
     * @return array<string, mixed>
     */
    protected function resolveScreenState(
        int $studentId,
        string $selectedDate,
        bool $isToday,
        DateTimeZone $tz,
        bool $hasAnyPlanTasks,
        int $dayTotalCount,
        int $dayCompletedCount,
        int $dayIncompleteCount,
        int $unscheduledCount,
        int $overdueCount,
        array $availabilityConfig,
        array $rawRankData,
        array $rawBlueprintData,
        array $links,
        bool $isParentViewer,
        array $recordedDayWinsState = []
    ): array {
        $winsStatus = (string) ($recordedDayWinsState['status'] ?? 'ok');
        $winsCount = array_key_exists('count', $recordedDayWinsState) ? $recordedDayWinsState['count'] : 0;

        $ratingInspection = $this->inspectSavedRatings($studentId, $rawRankData);
        $hasBlueprintDraft = !empty($rawBlueprintData)
            && (!empty($rawBlueprintData['phase_plans']) || !empty($rawBlueprintData['status']) || !empty($rawBlueprintData['published_info']));
        $isBlueprintPublished = !empty($rawBlueprintData['published_info']);

        // When no missions exist anywhere in `power_planner/default` (neither scheduled nor unscheduled)
        if (!$hasAnyPlanTasks) {
            $totalRated = $ratingInspection['total_rated_items'];
            $hasPartialRatings = $ratingInspection['is_partial_progress'];
            $availSet = !empty($availabilityConfig['is_set']);

            // 9A: No ratings and no plan/setup started -> "Set your starting point" with subject-by-subject guidance
            if ($totalRated === 0 && !$availSet && !$hasBlueprintDraft) {
                return [
                    'mode'                 => 'no_ratings_no_plan',
                    'eyebrow'              => 'GETTING STARTED',
                    'heading'              => 'Set your starting point',
                    'description'          => 'Assess your topics subject by subject—rate one chapter at a time in Rank Snapshot so your 90-Day Blueprint and Weekly Plan reflect where you actually stand.',
                    'subjects_guidance'    => $ratingInspection['subjects'],
                    'setup_steps'          => [],
                    'recorded_wins_status' => $winsStatus,
                    'recorded_wins_count'  => $winsCount,
                    'recorded_wins'        => [],
                    'primary_action'       => !$isParentViewer ? [
                        'kind'  => 'link',
                        'label' => 'Start in Rank Snapshot',
                        'url'   => $links['rank_snapshot_url'],
                    ] : null,
                    'secondary_action'     => !$isParentViewer ? [
                        'kind'  => 'open_add_mission',
                        'label' => 'Add a mission manually',
                        'url'   => null,
                    ] : null,
                ];
            }

            // 9B: Partially completed setup -> continue from saved progress
            $isPartialSetup = $hasPartialRatings
                || ($totalRated === 0 && ($availSet || $hasBlueprintDraft))
                || ($hasBlueprintDraft && !$isBlueprintPublished);

            if ($isPartialSetup) {
                if ($totalRated === 0 || $hasPartialRatings) {
                    $resumeAction = [
                        'kind'  => 'link',
                        'label' => 'Continue topic ratings',
                        'url'   => $links['rank_snapshot_url'],
                    ];
                } elseif (!$availSet) {
                    $resumeAction = [
                        'kind'  => 'open_availability',
                        'label' => 'Set weekly availability',
                        'url'   => null,
                    ];
                } elseif ($hasBlueprintDraft && !$isBlueprintPublished) {
                    $resumeAction = [
                        'kind'  => 'link',
                        'label' => 'Continue 90-Day Blueprint',
                        'url'   => $links['blueprint_url'],
                    ];
                } else {
                    $resumeAction = [
                        'kind'  => 'link',
                        'label' => 'Open Weekly Planner',
                        'url'   => $links['weekly_planner_url'],
                    ];
                }

                return [
                    'mode'                 => 'partially_completed_setup',
                    'eyebrow'              => 'SAVED PROGRESS',
                    'heading'              => 'Continue from your saved progress',
                    'description'          => 'Your earlier setup work is saved. Pick up where you left off to turn your priorities into scheduled daily missions.',
                    'subjects_guidance'    => $ratingInspection['subjects'],
                    'setup_steps'          => [
                        [
                            'label'  => 'Topic ratings',
                            'status' => $totalRated > 0
                                ? ($hasPartialRatings ? sprintf('In progress (%d rated)', $totalRated) : sprintf('Saved (%d rated)', $totalRated))
                                : 'Not started',
                            'done'   => ($totalRated > 0 && !$hasPartialRatings),
                        ],
                        [
                            'label'  => 'Weekly availability',
                            'status' => $availSet
                                ? sprintf('%.1fh / week saved', (float) $availabilityConfig['weekly_hours'])
                                : 'Availability not set',
                            'done'   => $availSet,
                        ],
                        [
                            'label'  => 'Weekly plan',
                            'status' => $hasBlueprintDraft && !$isBlueprintPublished ? 'Blueprint draft saved' : 'No missions scheduled yet',
                            'done'   => false,
                        ],
                    ],
                    'recorded_wins_status' => $winsStatus,
                    'recorded_wins_count'  => $winsCount,
                    'recorded_wins'        => [],
                    'primary_action'       => !$isParentViewer ? $resumeAction : null,
                    'secondary_action'     => !$isParentViewer ? [
                        'kind'  => 'link',
                        'label' => 'Plan your week',
                        'url'   => $links['weekly_planner_url'],
                    ] : null,
                ];
            }

            // 9C: Ratings exist, no weekly plan -> "Plan your week."
            return [
                'mode'                 => 'ratings_no_plan',
                'eyebrow'              => 'READY TO SCHEDULE',
                'heading'              => 'Plan your week.',
                'description'          => sprintf(
                    'You have %d saved topic %s across %d %s, with no weekly plan scheduled yet. Schedule your focus chapters in Weekly Planner so today\'s missions are ready to execute.',
                    $totalRated,
                    $totalRated === 1 ? 'rating' : 'ratings',
                    $ratingInspection['rated_subjects_count'],
                    $ratingInspection['rated_subjects_count'] === 1 ? 'subject' : 'subjects'
                ),
                'subjects_guidance'    => $ratingInspection['subjects'],
                'setup_steps'          => [],
                'recorded_wins_status' => $winsStatus,
                'recorded_wins_count'  => $winsCount,
                'recorded_wins'        => [],
                'primary_action'       => !$isParentViewer ? [
                    'kind'  => 'link',
                    'label' => 'Open Weekly Planner',
                    'url'   => $links['weekly_planner_url'],
                ] : null,
                'secondary_action'     => !$isParentViewer ? [
                    'kind'  => 'open_add_mission',
                    'label' => 'Add a mission for this day',
                    'url'   => null,
                ] : null,
            ];
        }

        // 9D: Weekly plan exists, selected day empty -> offer selecting existing work or adding a mission
        if ($dayTotalCount === 0) {
            $hasPoolWork = ($unscheduledCount + $overdueCount) > 0;
            $descParts = [];
            if ($unscheduledCount > 0) {
                $descParts[] = sprintf('%d unscheduled %s available below', $unscheduledCount, $unscheduledCount === 1 ? 'item' : 'items');
            }
            if ($overdueCount > 0) {
                $descParts[] = sprintf('%d unfinished %s from earlier days', $overdueCount, $overdueCount === 1 ? 'mission' : 'missions');
            }
            $desc = !empty($descParts)
                ? ('No missions are scheduled on this date yet (' . implode(' · ', $descParts) . '). Pull existing work onto this day or add a new mission.')
                : 'Your weekly plan has work on other days, with nothing scheduled on this date. Select work from your weekly plan or add a mission.';

            return [
                'mode'                 => 'day_empty',
                'eyebrow'              => $isToday ? 'TODAY IS OPEN' : 'SELECTED DAY EMPTY',
                'heading'              => $isToday ? 'No missions scheduled for today' : 'No missions scheduled for this day',
                'description'          => $desc,
                'subjects_guidance'    => [],
                'setup_steps'          => [],
                'recorded_wins_status' => $winsStatus,
                'recorded_wins_count'  => $winsCount,
                'recorded_wins'        => [],
                'primary_action'       => !$isParentViewer ? ($hasPoolWork ? [
                    'kind'  => 'scroll_existing_work',
                    'label' => $unscheduledCount > 0 ? 'Select from unscheduled work' : 'Review earlier unfinished work',
                    'url'   => '#cnmDmExistingWorkAnchor',
                ] : [
                    'kind'  => 'link',
                    'label' => 'Select from Weekly Planner',
                    'url'   => $links['weekly_planner_url'],
                ]) : null,
                'secondary_action'     => !$isParentViewer ? [
                    'kind'  => 'open_add_mission',
                    'label' => 'Add a mission',
                    'url'   => null,
                ] : null,
            ];
        }

        // 9E: Everything scheduled on selected day is completed -> show recorded wins and optional next action without auto-adding work
        if ($dayTotalCount > 0 && $dayIncompleteCount === 0 && $dayCompletedCount === $dayTotalCount) {
            $recordedWins = ($winsStatus === 'ok' && is_array($recordedDayWinsState['items'] ?? null))
                ? $recordedDayWinsState['items']
                : [];
            return [
                'mode'                 => 'all_completed',
                'eyebrow'              => 'DAY COMPLETE',
                'heading'              => 'All scheduled missions completed',
                'description'          => sprintf(
                    'You completed all %d scheduled %s for this day. No extra work has been added automatically.',
                    $dayCompletedCount,
                    $dayCompletedCount === 1 ? 'mission' : 'missions'
                ),
                'subjects_guidance'    => [],
                'setup_steps'          => [],
                'recorded_wins_status' => $winsStatus,
                'recorded_wins_count'  => $winsCount,
                'recorded_wins'        => $recordedWins,
                'primary_action'       => !$isParentViewer ? ($unscheduledCount > 0 ? [
                    'kind'  => 'scroll_existing_work',
                    'label' => 'Optional: browse unscheduled work',
                    'url'   => '#cnmDmUnscheduledSection',
                ] : [
                    'kind'  => 'link',
                    'label' => 'View Win Vault',
                    'url'   => $links['win_vault_url'],
                ]) : null,
                'secondary_action'     => !$isParentViewer ? [
                    'kind'  => 'navigate_next_day',
                    'label' => 'Preview next day',
                    'url'   => null,
                ] : null,
            ];
        }

        // 9F: Active execution day
        return [
            'mode'                 => 'active_day',
            'eyebrow'              => 'DAILY EXECUTION',
            'heading'              => 'Focus on one mission at a time',
            'description'          => '',
            'subjects_guidance'    => [],
            'setup_steps'          => [],
            'recorded_wins_status' => $winsStatus,
            'recorded_wins_count'  => $winsCount,
            'recorded_wins'        => [],
            'primary_action'       => null,
            'secondary_action'     => null,
        ];
    }

    /**
     * Inspect saved Rank Snapshot ratings subject-by-subject without inventing ratings.
     *
     * @param array<string, mixed> $rawRankData
     * @return array{total_rated_items:int,rated_subjects_count:int,is_partial_progress:bool,subjects:array<int,array<string,mixed>>}
     */
    protected function inspectSavedRatings(int $studentId, array $rawRankData): array
    {
        $examRaw = strtoupper(trim((string) get_user_meta($studentId, 'cnm_target_exam', true)));
        if ($examRaw === '') {
            $examRaw = strtoupper(trim((string) ($rawRankData['exam'] ?? 'JEE')));
        }
        $subjectsList = str_contains($examRaw, 'NEET')
            ? ['Physics', 'Chemistry', 'Biology']
            : ['Physics', 'Chemistry', 'Mathematics'];

        $validRatings = ['A', 'B', 'C', 'N/A'];
        $rawGrades = is_array($rawRankData['grades'] ?? null) ? $rawRankData['grades'] : [];
        $rawSubtopicGrades = is_array($rawRankData['subtopic_grades'] ?? null) ? $rawRankData['subtopic_grades'] : [];
        $rawChapters = is_array($rawRankData['chapters'] ?? null) ? $rawRankData['chapters'] : [];

        // Guard against legacy untouched bulk N/A dumps with total_assessed === 0
        if (
            !empty($rawGrades)
            && empty($rawSubtopicGrades)
            && empty($rawChapters)
            && isset($rawRankData['total_assessed'])
            && (int) $rawRankData['total_assessed'] === 0
            && empty($rawRankData['explicit_na_confirmed'])
        ) {
            $nonNa = 0;
            foreach ($rawGrades as $gv) {
                $up = strtoupper(trim((string) $gv));
                if (in_array($up, ['A', 'B', 'C'], true)) {
                    $nonNa++;
                }
            }
            if ($nonNa === 0 && count($rawGrades) >= 30) {
                $rawGrades = [];
            }
        }

        $perSubjectCounts = [];
        foreach ($subjectsList as $s) {
            $perSubjectCounts[$s] = 0;
        }
        $unclassifiedRated = 0;
        $hasPartialChapter = false;

        foreach ($rawChapters as $cKey => $cObj) {
            if (!is_array($cObj)) {
                continue;
            }
            $cSubj = trim((string) ($cObj['subject'] ?? ''));
            $matchedSubj = $this->matchSubjectBucket($cSubj !== '' ? $cSubj : (string) $cKey, $subjectsList);

            if (!empty($cObj['subtopics']) && is_array($cObj['subtopics'])) {
                $ratedInChap = 0;
                $totalInChap = count($cObj['subtopics']);
                foreach ($cObj['subtopics'] as $stVal) {
                    $rVal = is_array($stVal) ? ($stVal['rating'] ?? ($stVal['grade'] ?? '')) : $stVal;
                    $rUp = strtoupper(trim((string) $rVal));
                    if (in_array($rUp, $validRatings, true)) {
                        $ratedInChap++;
                    }
                }
                if ($ratedInChap > 0) {
                    if ($matchedSubj !== null) {
                        $perSubjectCounts[$matchedSubj] += $ratedInChap;
                    } else {
                        $unclassifiedRated += $ratedInChap;
                    }
                    if ($ratedInChap < $totalInChap) {
                        $hasPartialChapter = true;
                    }
                }
            } elseif (isset($cObj['rating']) || isset($cObj['grade'])) {
                $rUp = strtoupper(trim((string) ($cObj['rating'] ?? ($cObj['grade'] ?? ''))));
                if (in_array($rUp, $validRatings, true)) {
                    if ($matchedSubj !== null) {
                        $perSubjectCounts[$matchedSubj]++;
                    } else {
                        $unclassifiedRated++;
                    }
                }
            }
        }

        foreach ($rawSubtopicGrades as $stKey => $stGrade) {
            $rUp = strtoupper(trim((string) $stGrade));
            if (!in_array($rUp, $validRatings, true)) {
                continue;
            }
            $matchedSubj = $this->matchSubjectBucket((string) $stKey, $subjectsList);
            if ($matchedSubj !== null) {
                $perSubjectCounts[$matchedSubj]++;
            } else {
                $unclassifiedRated++;
            }
        }

        foreach ($rawGrades as $gKey => $gVal) {
            $rUp = strtoupper(trim((string) $gVal));
            if (!in_array($rUp, $validRatings, true)) {
                continue;
            }
            $matchedSubj = $this->matchSubjectBucket((string) $gKey, $subjectsList);
            if ($matchedSubj !== null) {
                $perSubjectCounts[$matchedSubj]++;
            } else {
                $unclassifiedRated++;
            }
        }

        // Attribute unclassified rated items to the first subject if keys didn't carry a subject prefix
        if ($unclassifiedRated > 0 && array_sum($perSubjectCounts) === 0 && isset($subjectsList[0])) {
            $perSubjectCounts[$subjectsList[0]] += $unclassifiedRated;
        }

        $totalRated = array_sum($perSubjectCounts);
        $ratedSubjectsCount = 0;
        $subjectsGuidance = [];
        foreach ($subjectsList as $sName) {
            $cnt = $perSubjectCounts[$sName];
            if ($cnt > 0) {
                $ratedSubjectsCount++;
            }
            $subjectsGuidance[] = [
                'subject'     => $sName,
                'subject_key' => PlanJourneyService::resolveSubjectKey($sName),
                'rated_count' => $cnt,
                'guidance'    => $cnt > 0
                    ? sprintf('%d rated · continue or refine anytime', $cnt)
                    : 'Start with 2–3 recent chapters (rate A, B, C, or N/A)',
            ];
        }

        $explicitDraftFlag = strtolower(trim((string) ($rawRankData['setup_status'] ?? ($rawRankData['status'] ?? '')))) === 'in_progress';
        $isPartialProgress = ($totalRated > 0) && ($hasPartialChapter || $explicitDraftFlag);

        return [
            'total_rated_items'    => $totalRated,
            'rated_subjects_count' => $ratedSubjectsCount,
            'is_partial_progress'  => $isPartialProgress,
            'subjects'             => $subjectsGuidance,
        ];
    }

    /**
     * @param array<int, string> $subjectsList
     */
    protected function matchSubjectBucket(string $rawKey, array $subjectsList): ?string
    {
        $low = strtolower($rawKey);
        foreach ($subjectsList as $subj) {
            $sLow = strtolower($subj);
            if (str_contains($low, $sLow)) {
                return $subj;
            }
            if ($sLow === 'mathematics' && str_contains($low, 'math')) {
                return $subj;
            }
            if ($sLow === 'physics' && str_starts_with($low, 'phy')) {
                return $subj;
            }
            if ($sLow === 'chemistry' && str_starts_with($low, 'chem')) {
                return $subj;
            }
            if ($sLow === 'biology' && str_starts_with($low, 'bio')) {
                return $subj;
            }
        }
        return null;
    }

    /**
     * Query actual recorded wins state in `wp_cnm_win_vault` for `$selectedDate` (read-only; never invents wins).
     * Checks database errors immediately (including `SHOW TABLES`) and returns `unavailable` (`null` count) on failure.
     *
     * @param array<int, array<string, mixed>> $completedOnDay
     * @return array<string, mixed>
     */
    protected function queryRecordedWinsStateForDay(int $studentId, string $selectedDate, DateTimeZone $tz, array $completedOnDay = []): array
    {
        if (isset($this->simulatedFailures['win_vault']) || isset($this->simulatedFailures['wins'])) {
            return [
                'status'       => 'unavailable',
                'count'        => null,
                'formatted'    => 'Unavailable',
                'detail_label' => 'Recorded wins temporarily unavailable',
                'items'        => null,
            ];
        }

        try {
            $wins = $this->queryRecordedWinsForDay($studentId, $selectedDate, $tz, $completedOnDay);
            $cnt = count($wins);
            return [
                'status'       => 'ok',
                'count'        => $cnt,
                'formatted'    => $cnt === 1 ? '1 win' : "{$cnt} wins",
                'detail_label' => $cnt > 0
                    ? sprintf('%d recorded %s on this date', $cnt, $cnt === 1 ? 'win' : 'wins')
                    : 'No wins recorded on this date',
                'items'        => $wins,
            ];
        } catch (Throwable $e) {
            return [
                'status'       => 'unavailable',
                'count'        => null,
                'formatted'    => 'Unavailable',
                'detail_label' => 'Recorded wins temporarily unavailable',
                'items'        => null,
            ];
        }
    }

    /**
     * Query actual recorded wins in `wp_cnm_win_vault` for `$selectedDate` or matching `$completedOnDay` mission event keys
     * (read-only; checks DB errors immediately and throws `RuntimeException` on failure).
     *
     * @param array<int, array<string, mixed>> $completedOnDay
     * @return array<int, array<string, mixed>>
     */
    protected function queryRecordedWinsForDay(int $studentId, string $selectedDate, DateTimeZone $tz, array $completedOnDay = []): array
    {
        $table = $this->wpdb->prefix . 'cnm_win_vault';
        if (!$this->tableExistsChecked($table, 'win_vault_for_day')) {
            return [];
        }

        $startBound = (new DateTimeImmutable($selectedDate . ' 00:00:00', $tz))->format('Y-m-d H:i:s');
        $endBound = (new DateTimeImmutable($selectedDate . ' 23:59:59', $tz))->format('Y-m-d H:i:s');

        $eventKeys = [];
        foreach ($completedOnDay as $cMission) {
            if (!is_array($cMission)) {
                continue;
            }
            $tid = trim((string) ($cMission['id'] ?? ''));
            if ($tid === '') {
                continue;
            }
            $objVer = max(1, (int) ($cMission['objective_version'] ?? 1));
            $eventKeys[] = "mission_{$studentId}_{$tid}_v{$objVer}";
            if ($objVer === 1) {
                $eventKeys[] = "mission_{$studentId}_{$tid}";
            }
        }
        $eventKeys = array_values(array_unique($eventKeys));

        if (!empty($eventKeys)) {
            $placeholders = implode(', ', array_fill(0, count($eventKeys), '%s'));
            $queryArgs = array_merge([$studentId, $startBound, $endBound], $eventKeys);
            $rows = $this->runCheckedDbCall(
                static fn($db) => $db->get_results($db->prepare(
                    "SELECT win_id, source_tool, source_event, win_type, title, description, category, xp_earned, created_at
                     FROM {$table}
                     WHERE student_id = %d
                       AND ((created_at >= %s AND created_at <= %s) OR event_key IN ({$placeholders}))
                     ORDER BY win_id DESC
                     LIMIT 10",
                    ...$queryArgs
                ), ARRAY_A),
                'win_vault_for_day_select'
            ) ?: [];
        } else {
            $rows = $this->runCheckedDbCall(
                static fn($db) => $db->get_results($db->prepare(
                    "SELECT win_id, source_tool, source_event, win_type, title, description, category, xp_earned, created_at
                     FROM {$table}
                     WHERE student_id = %d
                       AND created_at >= %s
                       AND created_at <= %s
                     ORDER BY win_id DESC
                     LIMIT 10",
                    $studentId,
                    $startBound,
                    $endBound
                ), ARRAY_A),
                'win_vault_for_day_select'
            ) ?: [];
        }

        $wins = [];
        foreach ($rows as $r) {
            $sourceTool = strtolower((string) ($r['source_tool'] ?? ''));
            $evidenceLabel = match ($sourceTool) {
                'focus_block'    => 'Recorded Focus Block',
                'daily_missions' => 'Self-reported mission completion',
                'test', 'mock_test' => 'Verified assessment',
                default          => ucfirst(str_replace('_', ' ', $sourceTool ?: 'Recorded win')),
            };
            $wins[] = [
                'win_id'         => (int) ($r['win_id'] ?? 0),
                'title'          => (string) ($r['title'] ?? 'Recorded Win'),
                'description'    => (string) ($r['description'] ?? ''),
                'category'       => (string) ($r['category'] ?? 'EXECUTION'),
                'xp_earned'      => (int) ($r['xp_earned'] ?? 0),
                'source_tool'    => $sourceTool,
                'evidence_label' => $evidenceLabel,
            ];
        }

        return $wins;
    }

    protected function formatMinutesCompact(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0m';
        }
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        if ($h > 0 && $m > 0) {
            return "{$h}h {$m}m";
        }
        if ($h > 0) {
            return "{$h}h";
        }
        return "{$m}m";
    }
}
