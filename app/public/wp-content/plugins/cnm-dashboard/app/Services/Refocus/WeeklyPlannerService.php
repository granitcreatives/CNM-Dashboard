<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\Refocus;

use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\BlueprintReadModelService;
use CNM\Dashboard\Services\ChapterPriorityEngine;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * REFOCUS Weekly Planner v1 Read-Model & Orchestration Service.
 *
 * Operates strictly over the single canonical `wp_cnm_universal_tool_states`
 * (`tool_type = 'power_planner'`, `tool_key = 'default'`) schedule store via
 * `PlanJourneyService` and `UniversalToolRepository`.
 *
 * Enforces:
 * - Zero database mutations on GET / suggestion inspection / week navigation.
 * - Student timezone & current date defaults (never defaulting new work to Monday morning).
 * - Strict separation of:
 *   1) Available study time (declared weekly self-study budget)
 *   2) Time allocated (scheduled study tasks with explicit durations)
 *   3) Buffer (explicitly reserved capacity)
 *   4) Unallocated time (remaining capacity available for planning)
 *   5) Reported completed (self-reported task outcomes)
 *   6) Recorded study time (actual recorded Focus Block sessions)
 * - Open scheduling windows kept distinct from weekly study budget.
 * - Fixed commitments visibly blocking windows with explicit non-double-deduction accounting.
 * - Untimed tasks labeled "Duration needed" (never silently counted as zero workload or fake 25m).
 * - Unscheduled tasks excluded from allocated time.
 * - Mathematical calendar positioning on one consistent time scale + overlap & window conflict detection
 *   without ever silently shifting tasks.
 */
class WeeklyPlannerService
{
    public const PX_PER_MINUTE = 1.5; // 45px per 30-min slot = 90px per 60-min hour
    public const SLOT_MINUTES = 30;
    public const DEFAULT_GRID_START_MINUTES = 480;  // 08:00
    public const DEFAULT_GRID_END_MINUTES = 1260;   // 21:00
    public const FULL_DAY_START_MINUTES = 360;      // 06:00
    public const FULL_DAY_END_MINUTES = 1380;       // 23:00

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
        $wpdbInstance = null
    ) {
        global $wpdb;
        $this->wpdb = $wpdbInstance ?: $wpdb;
        $this->toolRepo = $toolRepo ?: (function_exists('cnm_app') ? cnm_app(UniversalToolRepository::class) : new UniversalToolRepository());
        $this->planService = $planService ?: new PlanJourneyService($this->toolRepo);
        $this->auth = $auth ?: (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
    }

    public function getPlanJourneyService(): PlanJourneyService
    {
        return $this->planService;
    }

    public function setSimulatedFailure(string $source, string $message): void
    {
        $this->simulatedFailures[$source] = $message;
    }

    public function clearSimulatedFailures(): void
    {
        $this->simulatedFailures = [];
    }

    protected function checkSimulatedFailure(string $source): void
    {
        if (isset($this->simulatedFailures['any'])) {
            throw new RuntimeException($this->simulatedFailures['any']);
        }
        if (isset($this->simulatedFailures[$source])) {
            throw new RuntimeException($this->simulatedFailures[$source]);
        }
    }

    /**
     * Build the authoritative, read-only Weekly Planner v1 view model.
     * Performs ZERO database writes.
     *
     * @param int                  $studentId
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getWeeklyPlannerViewModel(int $studentId, array $options = []): array
    {
        $this->checkSimulatedFailure('read');
        $this->checkSimulatedFailure('power_planner');

        $isParentViewer = !empty($options['is_parent_viewer']);
        $requestedWeekKey = isset($options['week_key']) && is_string($options['week_key']) ? trim($options['week_key']) : '';
        $requestedDate = isset($options['selected_date']) && is_string($options['selected_date']) ? trim($options['selected_date']) : '';
        $fullDayRange = !empty($options['full_day_range']);

        // Checked read of canonical power_planner state
        if (isset($this->wpdb->last_error)) {
            $this->wpdb->last_error = '';
        }
        $plannerRow = $this->toolRepo->getCurrentState($studentId, 'power_planner', 'default');
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Unable to read power_planner state: ' . $this->wpdb->last_error);
        }

        $rawPlannerData = ($plannerRow && is_array($plannerRow->data_decoded ?? null))
            ? $plannerRow->data_decoded
            : ($plannerRow && is_string($plannerRow->data ?? null) ? (json_decode($plannerRow->data, true) ?: []) : []);
        if (!is_array($rawPlannerData)) {
            $rawPlannerData = [];
        }
        $currentRevision = $plannerRow ? (int) ($rawPlannerData['revision'] ?? 0) : 0;

        // Read-only Blueprint state (never mutating)
        $bpRow = $this->toolRepo->getCurrentState($studentId, 'blueprint', 'default');
        $rawBlueprintData = ($bpRow && is_array($bpRow->data_decoded ?? null))
            ? $bpRow->data_decoded
            : ($bpRow && is_string($bpRow->data ?? null) ? (json_decode($bpRow->data, true) ?: []) : []);
        if (!is_array($rawBlueprintData)) {
            $rawBlueprintData = [];
        }

        // 1. Student Timezone & Current Date/Time
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $nowStudent = $this->planService->resolveStudentNow($studentId, $tz);
        $studentToday = $nowStudent->format('Y-m-d');
        $studentNowHm = $nowStudent->format('H:i');
        $studentWeekdayIndex = (int) $nowStudent->format('N') - 1; // 0 = Mon .. 6 = Sun

        $currentMondayDt = $nowStudent->modify('monday this week')->setTime(0, 0, 0);
        $currentWeekKey = $currentMondayDt->format('o-\WW');

        // 2. Resolve Target Week Bounds (Mon..Sun)
        $validRequestedDate = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate) === 1) && $this->isValidDate($requestedDate);
        if ($requestedWeekKey !== '' && preg_match('/^(\d{4})-W(\d{2})$/', $requestedWeekKey, $m)) {
            $mondayDt = $nowStudent->setISODate((int) $m[1], (int) $m[2], 1)->setTime(0, 0, 0);
        } elseif ($requestedWeekKey !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedWeekKey) === 1 && $this->isValidDate($requestedWeekKey)) {
            $mondayDt = (new DateTimeImmutable($requestedWeekKey, $tz))->modify('monday this week')->setTime(0, 0, 0);
        } elseif ($validRequestedDate) {
            $mondayDt = (new DateTimeImmutable($requestedDate, $tz))->modify('monday this week')->setTime(0, 0, 0);
        } else {
            $mondayDt = $currentMondayDt;
        }

        $sundayDt = $mondayDt->modify('+6 days');
        $mondayStr = $mondayDt->format('Y-m-d');
        $sundayStr = $sundayDt->format('Y-m-d');
        $activeWeekKey = $mondayDt->format('o-\WW');
        $isCurrentWeek = ($activeWeekKey === $currentWeekKey);
        $prevWeekKey = $mondayDt->modify('-7 days')->format('o-\WW');
        $nextWeekKey = $mondayDt->modify('+7 days')->format('o-\WW');

        // 3. Resolve Selected Day (NEVER defaulting to Monday morning unless today actually is Monday!)
        if ($validRequestedDate && $requestedDate >= $mondayStr && $requestedDate <= $sundayStr) {
            $selectedDate = $requestedDate;
        } elseif ($isCurrentWeek) {
            $selectedDate = $studentToday;
        } else {
            $selectedDate = $mondayDt->modify('+' . $studentWeekdayIndex . ' days')->format('Y-m-d');
        }

        // 4. Evaluate Availability, Buffer, Open Windows & Fixed Commitments
        $availabilityConfig = $this->evaluateAvailabilityAndCommitments($rawPlannerData, $rawBlueprintData);
        $openWindowsMap = $availabilityConfig['open_windows'];
        $hasAnyConfiguredWindows = $availabilityConfig['has_configured_windows'];
        $fixedCommitmentsConfig = $availabilityConfig['fixed_commitments'];
        $dailyLimitsHours = $availabilityConfig['daily_availability_hours'];

        // Preload entitled lessons lookup for study destination links
        $entitledLessonsIndex = $this->loadEntitledLessonsIndex($studentId);

        // 5. Evaluate Canonical Scheduled Tasks Across Week + Overdue + Unscheduled (Deduplicated)
        $plannerMap = is_array($rawPlannerData['planner'] ?? null) ? $rawPlannerData['planner'] : [];
        $rawUnscheduled = is_array($rawPlannerData['unscheduled'] ?? null) ? $rawPlannerData['unscheduled'] : [];

        $seenGlobalIds = [];
        $seenBlueprintIds = [];
        $scheduledChapterKeysThisWeek = [];

        // Build 7-day structures
        $weekDays = [];
        $weekAllocatedMinutes = 0;
        $weekScheduledCount = 0;
        $weekTimedCount = 0;
        $weekUntimedCount = 0;
        $weekCompletedCount = 0;
        $weekCompletedMinutes = 0;
        $weekFixedCommitmentMinutes = 0;
        $weekOpenWindowMinutes = 0;
        $weekOverlapConflictCount = 0;
        $weekWindowConflictCount = 0;

        $earliestActivityMin = 1440;
        $latestActivityMin = 0;
        $hasTimedOrWindowItems = false;

        for ($i = 0; $i < 7; $i++) {
            $dayDt = $mondayDt->modify("+{$i} days");
            $dStr = $dayDt->format('Y-m-d');
            $dayName = $dayDt->format('l');
            $dayShort = $dayDt->format('D');
            $dayNum = $dayDt->format('j');
            $monthShort = $dayDt->format('M');

            // Day open windows
            $dayWindows = is_array($openWindowsMap[$dayName] ?? null) ? $openWindowsMap[$dayName] : [];
            $normDayWindows = [];
            foreach ($dayWindows as $win) {
                $wSt = PlanJourneyService::normalizeTimeHm($win['start'] ?? null);
                $wEn = PlanJourneyService::normalizeTimeHm($win['end'] ?? null);
                if ($wSt === null || $wEn === null) {
                    continue;
                }
                $wStMin = PlanJourneyService::timeHmToMinutes($wSt);
                $wEnMin = PlanJourneyService::timeHmToMinutes($wEn);
                if ($wEnMin <= $wStMin) {
                    continue;
                }
                $normDayWindows[] = [
                    'start'         => $wSt,
                    'end'           => $wEn,
                    'start_minutes' => $wStMin,
                    'end_minutes'   => $wEnMin,
                    'duration'      => $wEnMin - $wStMin,
                ];
                $weekOpenWindowMinutes += ($wEnMin - $wStMin);
                $earliestActivityMin = min($earliestActivityMin, max(0, (int) floor($wStMin / 60) * 60 - 60));
                $latestActivityMin = max($latestActivityMin, min(1440, (int) ceil($wEnMin / 60) * 60 + 60));
                $hasTimedOrWindowItems = true;
            }

            // Day fixed commitments
            $dayFixed = $this->resolveDayFixedCommitments($fixedCommitmentsConfig, $dStr, $dayName);
            foreach ($dayFixed as $fcItem) {
                $weekFixedCommitmentMinutes += $fcItem['duration'];
                $earliestActivityMin = min($earliestActivityMin, max(0, (int) floor($fcItem['start_minutes'] / 60) * 60 - 60));
                $latestActivityMin = max($latestActivityMin, min(1440, (int) ceil($fcItem['end_minutes'] / 60) * 60 + 60));
                $hasTimedOrWindowItems = true;
            }

            // Day scheduled study tasks
            $rawDayBlocks = is_array($plannerMap[$dStr]['blocks'] ?? null) ? $plannerMap[$dStr]['blocks'] : [];
            $dayBlocks = [];
            $dayTimedBlocks = [];
            $dayFlexibleBlocks = [];
            $dayAllocatedMinutes = 0;
            $dayUntimedCount = 0;
            $dayCompletedCount = 0;

            foreach ($rawDayBlocks as $bIdx => $rawBlk) {
                if (!is_array($rawBlk)) {
                    continue;
                }
                if (strtolower(trim((string) ($rawBlk['status'] ?? ''))) === 'cancelled') {
                    continue;
                }

                $norm = $this->planService->normalizeTaskBlock($rawBlk, $dStr);
                $tId = (string) $norm['id'];
                if (isset($seenGlobalIds[$tId])) {
                    continue;
                }
                $bpTaskId = !empty($norm['blueprint_task_id']) ? (string) $norm['blueprint_task_id'] : '';
                if ($bpTaskId !== '' && isset($seenBlueprintIds[$bpTaskId])) {
                    continue;
                }

                $seenGlobalIds[$tId] = true;
                if ($bpTaskId !== '') {
                    $seenBlueprintIds[$bpTaskId] = true;
                }

                $normChapKey = ChapterPriorityEngine::normalizeChapterName((string) ($norm['chapter'] ?? ''));
                if ($normChapKey !== '') {
                    $scheduledChapterKeysThisWeek[$normChapKey] = true;
                }

                $norm = $this->enrichTaskWithDestinations($norm, $entitledLessonsIndex, $isParentViewer);
                if ($isParentViewer) {
                    $norm = $this->sanitizeTaskForParent($norm);
                }

                $weekScheduledCount++;
                if (!empty($norm['has_duration']) && $norm['duration'] !== null) {
                    $dur = (int) $norm['duration'];
                    $dayAllocatedMinutes += $dur;
                    $weekAllocatedMinutes += $dur;
                    if (!empty($norm['is_completed'])) {
                        $weekCompletedMinutes += $dur;
                    }
                } else {
                    $dayUntimedCount++;
                    $weekUntimedCount++;
                }

                if (!empty($norm['is_completed'])) {
                    $dayCompletedCount++;
                    $weekCompletedCount++;
                }

                if (!empty($norm['is_timed'])) {
                    $weekTimedCount++;
                    $earliestActivityMin = min($earliestActivityMin, max(0, (int) floor((int) $norm['start_minutes'] / 60) * 60 - 60));
                    $latestActivityMin = max($latestActivityMin, min(1440, (int) ceil((int) $norm['end_minutes'] / 60) * 60 + 60));
                    $hasTimedOrWindowItems = true;
                    $dayTimedBlocks[] = $norm;
                } else {
                    $dayFlexibleBlocks[] = $norm;
                }
            }

            // Evaluate Overlap & Open-Window Conflicts on Timed Blocks (without moving any block!)
            [$dayTimedBlocks, $dayFixed, $dayOverlapCount, $dayWindowConflicts] = $this->evaluateDayConflictsAndLanes(
                $dayTimedBlocks,
                $dayFixed,
                $normDayWindows,
                $hasAnyConfiguredWindows
            );
            $weekOverlapConflictCount += $dayOverlapCount;
            $weekWindowConflictCount += $dayWindowConflicts;

            // Merge chronological agenda list for mobile / list view
            $agendaItems = [];
            foreach ($dayTimedBlocks as $tb) {
                $agendaItems[] = array_merge($tb, ['item_kind' => 'study_task']);
            }
            foreach ($dayFixed as $fc) {
                $agendaItems[] = array_merge($fc, ['item_kind' => 'fixed_commitment']);
            }
            usort($agendaItems, static function (array $a, array $b): int {
                $sa = (int) ($a['start_minutes'] ?? 9999);
                $sb = (int) ($b['start_minutes'] ?? 9999);
                if ($sa !== $sb) {
                    return $sa <=> $sb;
                }
                return strcmp((string) ($a['id'] ?? ''), (string) ($b['id'] ?? ''));
            });
            foreach ($dayFlexibleBlocks as $fb) {
                $agendaItems[] = array_merge($fb, ['item_kind' => 'study_task']);
            }

            $dayBlocks = array_merge($dayTimedBlocks, $dayFlexibleBlocks);

            $dayLimitHours = isset($dailyLimitsHours[$dayName]) ? (float) $dailyLimitsHours[$dayName] : null;
            $dayLimitMinutes = ($availabilityConfig['is_set'] && $dayLimitHours !== null)
                ? (int) round($dayLimitHours * 60)
                : null;
            $hasDailyOverload = ($dayLimitMinutes !== null && $dayLimitMinutes > 0 && $dayAllocatedMinutes > $dayLimitMinutes);

            // Compute sensible default start time for quick-adding on this specific day (never Monday 08:00 default!)
            $suggestedStartTime = $this->computeDaySuggestedStartTime(
                $dStr,
                $studentToday,
                $studentNowHm,
                $normDayWindows,
                $dayTimedBlocks,
                $dayFixed
            );

            $weekDays[] = [
                'date'                 => $dStr,
                'day_name'             => $dayName,
                'day_short'            => $dayShort,
                'day_number'           => $dayNum,
                'month_short'          => $monthShort,
                'header_date_label'    => "{$dayNum} {$monthShort}",
                'full_day_label'       => "{$dayName}, {$dayNum} {$monthShort}",
                'is_today'             => ($dStr === $studentToday),
                'is_selected'          => ($dStr === $selectedDate),
                'is_past'              => ($dStr < $studentToday),
                'allocated_minutes'    => $dayAllocatedMinutes,
                'allocated_label'      => $this->formatMinutesCompact($dayAllocatedMinutes),
                'daily_limit_minutes'  => $dayLimitMinutes,
                'has_daily_overload'   => $hasDailyOverload,
                'untimed_count'        => $dayUntimedCount,
                'scheduled_count'      => count($dayBlocks),
                'completed_count'      => $dayCompletedCount,
                'overlap_count'        => $dayOverlapCount,
                'window_conflict_count'=> $dayWindowConflicts,
                'open_windows'         => $normDayWindows,
                'fixed_commitments'    => $dayFixed,
                'timed_blocks'         => $dayTimedBlocks,
                'flexible_blocks'      => $dayFlexibleBlocks,
                'blocks'               => $dayBlocks,
                'agenda_items'         => $agendaItems,
                'suggested_start_time' => $suggestedStartTime,
            ];
        }

        // Determine unified vertical grid bounds across all 7 days
        if ($fullDayRange) {
            $gridStartMinutes = min($earliestActivityMin, self::FULL_DAY_START_MINUTES);
            $gridEndMinutes = max($latestActivityMin, self::FULL_DAY_END_MINUTES);
        } elseif ($hasTimedOrWindowItems) {
            // Keep compact if all activity is afternoon/evening, while expanding seamlessly for earlier/later blocks
            $compactFloor = 900; // 15:00
            $compactCeil = 1260; // 21:00
            $gridStartMinutes = min($earliestActivityMin, $compactFloor);
            $gridEndMinutes = max($latestActivityMin, $compactCeil);
        } else {
            $gridStartMinutes = self::DEFAULT_GRID_START_MINUTES;
            $gridEndMinutes = self::DEFAULT_GRID_END_MINUTES;
        }
        $gridStartMinutes = max(0, (int) floor($gridStartMinutes / 60) * 60);
        $gridEndMinutes = min(1440, (int) ceil($gridEndMinutes / 60) * 60);
        if ($gridEndMinutes <= $gridStartMinutes) {
            $gridStartMinutes = self::DEFAULT_GRID_START_MINUTES;
            $gridEndMinutes = self::DEFAULT_GRID_END_MINUTES;
        }
        $gridTotalMinutes = $gridEndMinutes - $gridStartMinutes;
        $gridTotalHeightPx = round($gridTotalMinutes * self::PX_PER_MINUTE, 2);

        // Attach exact mathematical top_px and height_px to timed blocks, fixed commitments, and open/unavailable regions
        foreach ($weekDays as &$wDay) {
            foreach ($wDay['timed_blocks'] as &$tb) {
                $clampedStart = max($gridStartMinutes, min($gridEndMinutes, (int) $tb['start_minutes']));
                $clampedEnd = max($clampedStart, min($gridEndMinutes, (int) $tb['end_minutes']));
                $tb['top_px'] = round(($clampedStart - $gridStartMinutes) * self::PX_PER_MINUTE, 2);
                $tb['height_px'] = round(max(1, ($clampedEnd - $clampedStart)) * self::PX_PER_MINUTE, 2);
            }
            unset($tb);

            foreach ($wDay['fixed_commitments'] as &$fc) {
                $clampedStart = max($gridStartMinutes, min($gridEndMinutes, (int) $fc['start_minutes']));
                $clampedEnd = max($clampedStart, min($gridEndMinutes, (int) $fc['end_minutes']));
                $fc['top_px'] = round(($clampedStart - $gridStartMinutes) * self::PX_PER_MINUTE, 2);
                $fc['height_px'] = round(max(1, ($clampedEnd - $clampedStart)) * self::PX_PER_MINUTE, 2);
            }
            unset($fc);

            foreach ($wDay['open_windows'] as &$ow) {
                $clampedStart = max($gridStartMinutes, min($gridEndMinutes, (int) $ow['start_minutes']));
                $clampedEnd = max($clampedStart, min($gridEndMinutes, (int) $ow['end_minutes']));
                $ow['top_px'] = round(($clampedStart - $gridStartMinutes) * self::PX_PER_MINUTE, 2);
                $ow['height_px'] = round(max(0, ($clampedEnd - $clampedStart)) * self::PX_PER_MINUTE, 2);
            }
            unset($ow);

            $wDay['unavailable_segments'] = $this->computeUnavailableGridSegments(
                $wDay['open_windows'],
                $hasAnyConfiguredWindows,
                $gridStartMinutes,
                $gridEndMinutes
            );
        }
        unset($wDay);

        // Build half-hour grid ticks
        $gridTicks = [];
        for ($m = $gridStartMinutes; $m <= $gridEndMinutes; $m += self::SLOT_MINUTES) {
            $gridTicks[] = [
                'minutes' => $m,
                'label'   => PlanJourneyService::minutesToTimeHm($m),
                'is_hour' => (($m % 60) === 0),
                'top_px'  => round(($m - $gridStartMinutes) * self::PX_PER_MINUTE, 2),
            ];
        }

        // 6. Unscheduled Work (strictly excluded from allocated time)
        $unscheduledTasks = [];
        $unscheduledKnownMinutes = 0;
        $unscheduledUntimedCount = 0;
        foreach ($rawUnscheduled as $uBlk) {
            if (!is_array($uBlk) || strtolower(trim((string) ($uBlk['status'] ?? ''))) === 'cancelled') {
                continue;
            }
            $normU = $this->planService->normalizeTaskBlock($uBlk, null);
            $uId = (string) $normU['id'];
            if (isset($seenGlobalIds[$uId])) {
                continue;
            }
            $bpTaskId = !empty($normU['blueprint_task_id']) ? (string) $normU['blueprint_task_id'] : '';
            if ($bpTaskId !== '' && isset($seenBlueprintIds[$bpTaskId])) {
                continue;
            }
            $seenGlobalIds[$uId] = true;
            if ($bpTaskId !== '') {
                $seenBlueprintIds[$bpTaskId] = true;
            }

            if (!empty($normU['has_duration']) && $normU['duration'] !== null) {
                $unscheduledKnownMinutes += (int) $normU['duration'];
            } else {
                $unscheduledUntimedCount++;
            }

            $normU = $this->enrichTaskWithDestinations($normU, $entitledLessonsIndex, $isParentViewer);
            if ($isParentViewer) {
                $normU = $this->sanitizeTaskForParent($normU);
            }
            $unscheduledTasks[] = $normU;
        }

        // 7. Unfinished Work from Earlier Days (< studentToday, never auto-rolled!)
        $unfinishedEarlierTasks = [];
        foreach ($plannerMap as $dKey => $dayObj) {
            if (!is_string($dKey) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dKey) || $dKey >= $studentToday) {
                continue;
            }
            $blocks = is_array($dayObj['blocks'] ?? null) ? $dayObj['blocks'] : [];
            foreach ($blocks as $blk) {
                if (!is_array($blk)) {
                    continue;
                }
                $st = strtolower(trim((string) ($blk['status'] ?? '')));
                $done = in_array($st, ['completed', 'done', 'complete'], true) || !empty($blk['is_completed']);
                if ($done || $st === 'cancelled') {
                    continue;
                }
                $normO = $this->planService->normalizeTaskBlock($blk, $dKey);
                $normO = $this->enrichTaskWithDestinations($normO, $entitledLessonsIndex, $isParentViewer);
                if ($isParentViewer) {
                    $normO = $this->sanitizeTaskForParent($normO);
                }
                $unfinishedEarlierTasks[] = $normO;
            }
        }
        usort($unfinishedEarlierTasks, static fn(array $a, array $b): int => strcmp((string) ($b['scheduled_date'] ?? ''), (string) ($a['scheduled_date'] ?? '')));

        // 8. Recorded Study Time (actual Focus Block sessions in viewed week — kept strictly separate!)
        $recordedStudy = $this->queryRecordedFocusTimeForWeek($studentId, $mondayStr, $sundayStr, $tz);

        // 9. Honest Capacity Summary (6 Separate Measures)
        $isBudgetSet = $availabilityConfig['is_set'];
        $grossBudgetMinutes = $availabilityConfig['gross_minutes'];
        $commitmentsExcluded = $availabilityConfig['commitments_excluded_from_budget'];
        $bufferMinutes = $availabilityConfig['buffer_minutes'];

        $netBudgetMinutes = null;
        if ($isBudgetSet && $grossBudgetMinutes !== null) {
            $netBudgetMinutes = $commitmentsExcluded
                ? $grossBudgetMinutes
                : max(0, $grossBudgetMinutes - $weekFixedCommitmentMinutes);
        }

        $unallocatedMinutes = null;
        $overallocatedMinutes = 0;
        $allocationRatioPct = null;
        $allocationBarFillPct = 0.0;
        $bufferRatioPct = 0.0;

        if ($netBudgetMinutes !== null) {
            $usedPlusBuffer = $weekAllocatedMinutes + $bufferMinutes;
            if ($usedPlusBuffer > $netBudgetMinutes) {
                $unallocatedMinutes = 0;
                $overallocatedMinutes = $usedPlusBuffer - $netBudgetMinutes;
            } else {
                $unallocatedMinutes = $netBudgetMinutes - $usedPlusBuffer;
            }

            if ($netBudgetMinutes > 0) {
                $allocationRatioPct = round(($weekAllocatedMinutes / $netBudgetMinutes) * 100, 2);
                $allocationBarFillPct = min(100.0, max(0.0, $allocationRatioPct));
                $bufferRatioPct = min(max(0.0, 100.0 - $allocationBarFillPct), round(($bufferMinutes / $netBudgetMinutes) * 100, 2));
            } elseif ($weekAllocatedMinutes > 0) {
                $allocationRatioPct = 100.0;
                $allocationBarFillPct = 100.0;
            } else {
                $allocationRatioPct = 0.0;
                $allocationBarFillPct = 0.0;
            }
        }

        $commitmentDeductionStatement = $commitmentsExcluded
            ? 'Scheduling windows exclude fixed commitments. Your self-study budget already excludes fixed commitments (not deducted twice).'
            : sprintf(
                'Fixed commitments (%s this week) are deducted once from your %s gross availability to yield a %s self-study budget.',
                $this->formatMinutesCompact($weekFixedCommitmentMinutes),
                $this->formatMinutesCompact((int) ($grossBudgetMinutes ?? 0)),
                $this->formatMinutesCompact((int) ($netBudgetMinutes ?? 0))
            );

        $capacitySummary = [
            'available_study_time' => [
                'is_set'                           => $isBudgetSet,
                'source'                           => $availabilityConfig['source'],
                'weekly_hours'                     => $availabilityConfig['weekly_hours'],
                'gross_minutes'                    => $grossBudgetMinutes,
                'net_minutes'                      => $netBudgetMinutes,
                'label'                            => $netBudgetMinutes !== null ? $this->formatMinutesCompact($netBudgetMinutes) : 'Not set',
                'sublabel'                         => $isBudgetSet ? 'Your chosen weekly self-study budget' : 'Set your weekly self-study budget',
                'commitments_excluded_from_budget' => $commitmentsExcluded,
                'fixed_commitment_minutes'         => $weekFixedCommitmentMinutes,
                'fixed_commitment_statement'       => $commitmentDeductionStatement,
                'open_window_minutes'              => $weekOpenWindowMinutes,
                'open_window_statement'            => 'Open windows show when you can study—not hours you must fill.',
            ],
            'time_allocated' => [
                'bar_label'              => 'Time allocated',
                'minutes'                => $weekAllocatedMinutes,
                'label'                  => $this->formatMinutesCompact($weekAllocatedMinutes),
                'scheduled_blocks_count' => $weekScheduledCount,
                'timed_blocks_count'     => $weekTimedCount,
                'untimed_blocks_count'   => $weekUntimedCount,
                'untimed_note'           => $weekUntimedCount > 0
                    ? sprintf('%d scheduled %s "Duration needed" (not counted as zero workload).', $weekUntimedCount, $weekUntimedCount === 1 ? 'task needs' : 'tasks need')
                    : null,
                'ratio_pct'              => $allocationRatioPct,
                'bar_fill_pct'           => $allocationBarFillPct,
            ],
            'buffer' => [
                'minutes'   => $bufferMinutes,
                'label'     => $this->formatMinutesCompact($bufferMinutes),
                'ratio_pct' => $bufferRatioPct,
            ],
            'unallocated_time' => [
                'minutes'               => $unallocatedMinutes,
                'label'                 => $unallocatedMinutes !== null ? $this->formatMinutesCompact($unallocatedMinutes) : '—',
                'overallocated_minutes' => $overallocatedMinutes,
                'overallocated_label'   => $overallocatedMinutes > 0 ? $this->formatMinutesCompact($overallocatedMinutes) : null,
                'is_overallocated'      => ($overallocatedMinutes > 0),
            ],
            'reported_completed' => [
                'completed_blocks_count' => $weekCompletedCount,
                'total_blocks_count'     => $weekScheduledCount,
                'completed_minutes'      => $weekCompletedMinutes,
                'label'                  => sprintf('%d of %d %s', $weekCompletedCount, $weekScheduledCount, $weekScheduledCount === 1 ? 'block' : 'blocks'),
                'sublabel'               => 'Completion is separate from allocated time.',
            ],
            'recorded_study_time' => $recordedStudy,
            'unscheduled_work' => [
                'count'         => count($unscheduledTasks),
                'known_minutes' => $unscheduledKnownMinutes,
                'untimed_count' => $unscheduledUntimedCount,
                'note'          => 'Not included in allocated time',
            ],
            'conflicts' => [
                'overlap_count' => $weekOverlapConflictCount,
                'window_count'  => $weekWindowConflictCount,
            ],
        ];

        // 10. Read-Only Blueprint Context & Collapsible Priority Explanations
        $blueprintContext = $this->buildBlueprintContext($studentId, $rawBlueprintData, $isParentViewer);

        // 11. Read-Only Suggestions (never auto-scheduled!)
        $suggestions = $this->buildReadOnlySuggestions(
            $studentId,
            $studentToday,
            $activeWeekKey,
            $rawPlannerData,
            $scheduledChapterKeysThisWeek,
            $seenGlobalIds,
            $isParentViewer
        );

        $weekRangeLabel = $this->formatWeekRangeLabel($mondayDt, $sundayDt);

        return [
            'status'                  => 'ok',
            'student_id'              => $studentId,
            'revision'                => $currentRevision,
            'permissions'             => [
                'can_edit'           => !$isParentViewer,
                'is_parent_readonly' => $isParentViewer,
            ],
            'clock'                   => [
                'timezone'     => $tz->getName(),
                'today_date'   => $studentToday,
                'current_time' => $studentNowHm,
            ],
            'week'                    => [
                'active_week_key'   => $activeWeekKey,
                'this_week_key'     => $currentWeekKey,
                'prev_week_key'     => $prevWeekKey,
                'next_week_key'     => $nextWeekKey,
                'is_current_week'   => $isCurrentWeek,
                'monday'            => $mondayStr,
                'sunday'            => $sundayStr,
                'range_label'       => $weekRangeLabel,
                'selected_date'     => $selectedDate,
            ],
            'calendar_grid'           => [
                'px_per_minute'       => self::PX_PER_MINUTE,
                'slot_minutes'        => self::SLOT_MINUTES,
                'start_minutes'       => $gridStartMinutes,
                'end_minutes'         => $gridEndMinutes,
                'start_hm'            => PlanJourneyService::minutesToTimeHm($gridStartMinutes),
                'end_hm'              => PlanJourneyService::minutesToTimeHm($gridEndMinutes),
                'total_minutes'       => $gridTotalMinutes,
                'total_height_px'     => $gridTotalHeightPx,
                'is_full_day_range'   => $fullDayRange,
                'has_configured_windows' => $hasAnyConfiguredWindows,
                'ticks'               => $gridTicks,
            ],
            'capacity'                => $capacitySummary,
            'availability_settings'   => $availabilityConfig,
            'week_days'               => $weekDays,
            'unscheduled_tasks'       => $unscheduledTasks,
            'unfinished_earlier_tasks'=> $unfinishedEarlierTasks,
            'blueprint_context'       => $blueprintContext,
            'suggestions'             => $suggestions,
            'links'                   => [
                'blueprint_url'      => $isParentViewer
                    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/blueprint'))
                    : site_url('/dashboard/refocus/blueprint'),
                'rank_snapshot_url'  => $isParentViewer
                    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/rank-snapshot'))
                    : site_url('/dashboard/refocus/rank-snapshot'),
                'daily_missions_url' => $isParentViewer
                    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/daily-missions'))
                    : site_url('/dashboard/refocus/daily-missions'),
                'focus_blocks_url'   => site_url('/dashboard/refocus/focus-blocks'),
                'weekly_review_url'  => site_url('/dashboard/refocus/weekly-review'),
            ],
        ];
    }

    /**
     * Evaluate saved weekly study budget, buffer, open windows, and fixed commitments without inventing fake defaults.
     *
     * @param array<string, mixed> $rawPlannerData
     * @param array<string, mixed> $rawBlueprintData
     * @return array<string, mixed>
     */
    protected function evaluateAvailabilityAndCommitments(array $rawPlannerData, array $rawBlueprintData): array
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
        ) {
            $isSet = true;
            $source = 'power_planner';
            $weeklyHours = max(0.0, round((float) $pAssump['weekly_availability_hours'], 2));
        } elseif (
            array_key_exists('weekly_availability_hours', $bpAssump)
            && $bpAssump['weekly_availability_hours'] !== null
            && $bpAssump['weekly_availability_hours'] !== ''
        ) {
            if (is_numeric($bpAssump['weekly_availability_hours'])) {
                $isSet = true;
                $source = 'blueprint';
                $weeklyHours = max(0.0, round((float) $bpAssump['weekly_availability_hours'], 2));
            } elseif (is_array($bpAssump['weekly_availability_hours'])) {
                $sum = 0.0;
                $any = false;
                foreach ($bpAssump['weekly_availability_hours'] as $dv) {
                    if ($dv !== null && $dv !== '' && is_numeric($dv)) {
                        $sum += max(0.0, (float) $dv);
                        $any = true;
                    }
                }
                if ($any) {
                    $isSet = true;
                    $source = 'blueprint';
                    $weeklyHours = round($sum, 2);
                }
            }
        } elseif (
            array_key_exists('weekly_availability_total_hours', $bpAssump)
            && is_numeric($bpAssump['weekly_availability_total_hours'])
        ) {
            $isSet = true;
            $source = 'blueprint';
            $weeklyHours = max(0.0, round((float) $bpAssump['weekly_availability_total_hours'], 2));
        }

        $validDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $rawDaily = is_array($pAssump['daily_availability_hours'] ?? null)
            ? $pAssump['daily_availability_hours']
            : (is_array($bpAssump['weekly_availability_hours'] ?? null) ? $bpAssump['weekly_availability_hours'] : []);
        $dailyHours = [];
        foreach ($validDays as $d) {
            $shortKey = strtolower(substr($d, 0, 3));
            if (isset($rawDaily[$d]) && is_numeric($rawDaily[$d])) {
                $dailyHours[$d] = max(0.0, round((float) $rawDaily[$d], 2));
            } elseif (isset($rawDaily[$shortKey]) && is_numeric($rawDaily[$shortKey])) {
                $dailyHours[$d] = max(0.0, round((float) $rawDaily[$shortKey], 2));
            } elseif ($weeklyHours !== null) {
                $dailyHours[$d] = round($weeklyHours / 7, 2);
            } else {
                $dailyHours[$d] = null;
            }
        }

        $bufferMinutes = isset($pAssump['buffer_minutes']) && is_numeric($pAssump['buffer_minutes'])
            ? max(0, (int) $pAssump['buffer_minutes'])
            : 0;

        $hasConfiguredWindows = array_key_exists('open_windows', $pAssump) && is_array($pAssump['open_windows']);
        $openWindows = [];
        foreach ($validDays as $d) {
            $openWindows[$d] = ($hasConfiguredWindows && is_array($pAssump['open_windows'][$d] ?? null))
                ? $pAssump['open_windows'][$d]
                : [];
        }

        $fixedCommitments = is_array($pAssump['fixed_commitments'] ?? null) ? array_values($pAssump['fixed_commitments']) : [];
        $commitmentsExcluded = array_key_exists('commitments_excluded_from_budget', $pAssump)
            ? (bool) $pAssump['commitments_excluded_from_budget']
            : true;

        return [
            'is_set'                           => $isSet,
            'source'                           => $source,
            'weekly_hours'                     => $weeklyHours,
            'gross_minutes'                    => $weeklyHours !== null ? (int) round($weeklyHours * 60) : null,
            'daily_availability_hours'         => $dailyHours,
            'buffer_minutes'                   => $bufferMinutes,
            'has_configured_windows'           => $hasConfiguredWindows,
            'open_windows'                     => $openWindows,
            'fixed_commitments'                => $fixedCommitments,
            'commitments_excluded_from_budget' => $commitmentsExcluded,
        ];
    }

    /**
     * Resolve fixed commitments active on a specific calendar date and weekday.
     *
     * @param array<int, mixed> $fixedCommitmentsConfig
     * @return array<int, array<string, mixed>>
     */
    protected function resolveDayFixedCommitments(array $fixedCommitmentsConfig, string $dateStr, string $dayName): array
    {
        $items = [];
        foreach ($fixedCommitmentsConfig as $idx => $fc) {
            if (!is_array($fc)) {
                continue;
            }
            $title = trim((string) ($fc['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $st = PlanJourneyService::normalizeTimeHm(isset($fc['start_time']) ? (string) $fc['start_time'] : null);
            $en = PlanJourneyService::normalizeTimeHm(isset($fc['end_time']) ? (string) $fc['end_time'] : null);
            if ($st === null || $en === null) {
                continue;
            }
            $stMin = PlanJourneyService::timeHmToMinutes($st);
            $enMin = PlanJourneyService::timeHmToMinutes($en);
            if ($enMin <= $stMin) {
                continue;
            }

            $recurrence = (string) ($fc['recurrence'] ?? 'weekly');
            $matches = false;
            if ($recurrence === 'date') {
                $matches = ((string) ($fc['date'] ?? '') === $dateStr);
            } else {
                $days = is_array($fc['days'] ?? null) ? $fc['days'] : [];
                $matches = in_array($dayName, $days, true);
            }

            if ($matches) {
                $items[] = [
                    'id'            => !empty($fc['id']) ? (string) $fc['id'] : ('fc_' . $idx),
                    'title'         => $title,
                    'date'          => $dateStr,
                    'day_name'      => $dayName,
                    'start_time'    => $st,
                    'end_time'      => $en,
                    'start_minutes' => $stMin,
                    'end_minutes'   => $enMin,
                    'duration'      => $enMin - $stMin,
                    'is_fixed'      => true,
                ];
            }
        }

        usort($items, static fn(array $a, array $b): int => $a['start_minutes'] <=> $b['start_minutes']);
        return $items;
    }

    /**
     * Detect time overlaps (task-vs-task and task-vs-fixed-commitment) and open-window conflicts,
     * and compute deterministic non-overlapping side-by-side lanes so no task is ever hidden or silently shifted.
     *
     * @param array<int, array<string, mixed>> $timedBlocks
     * @param array<int, array<string, mixed>> $fixedCommitments
     * @param array<int, array<string, mixed>> $dayWindows
     * @return array{0:array<int,array<string,mixed>>,1:array<int,array<string,mixed>>,2:int,3:int}
     */
    protected function evaluateDayConflictsAndLanes(
        array $timedBlocks,
        array $fixedCommitments,
        array $dayWindows,
        bool $hasConfiguredWindows
    ): array {
        usort($timedBlocks, static function (array $a, array $b): int {
            $cmp = ((int) $a['start_minutes']) <=> ((int) $b['start_minutes']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $durCmp = ((int) $b['duration']) <=> ((int) $a['duration']);
            if ($durCmp !== 0) {
                return $durCmp;
            }
            return strcmp((string) $a['id'], (string) $b['id']);
        });

        $overlapConflictCount = 0;
        $windowConflictCount = 0;

        foreach ($timedBlocks as $i => &$blk) {
            $s1 = (int) $blk['start_minutes'];
            $e1 = (int) $blk['end_minutes'];
            $overlapReasons = [];

            foreach ($timedBlocks as $j => $other) {
                if ($i === $j) {
                    continue;
                }
                $s2 = (int) $other['start_minutes'];
                $e2 = (int) $other['end_minutes'];
                if ($s1 < $e2 && $s2 < $e1) {
                    $overlapReasons[] = sprintf('Overlaps "%s" (%s–%s)', $other['title'], $other['start_time'], $other['end_time']);
                }
            }

            foreach ($fixedCommitments as $fc) {
                $fs = (int) $fc['start_minutes'];
                $fe = (int) $fc['end_minutes'];
                if ($s1 < $fe && $fs < $e1) {
                    $overlapReasons[] = sprintf('Overlaps fixed commitment "%s" (%s–%s)', $fc['title'], $fc['start_time'], $fc['end_time']);
                }
            }

            $hasOverlap = !empty($overlapReasons);
            if ($hasOverlap) {
                $overlapConflictCount++;
            }

            // Open scheduling window check (only when the student has configured open windows)
            $hasWindowConflict = false;
            $windowReason = null;
            if ($hasConfiguredWindows) {
                $fitsInsideSomeWindow = false;
                foreach ($dayWindows as $win) {
                    if ($s1 >= (int) $win['start_minutes'] && $e1 <= (int) $win['end_minutes']) {
                        $fitsInsideSomeWindow = true;
                        break;
                    }
                }
                if (!$fitsInsideSomeWindow) {
                    $hasWindowConflict = true;
                    $windowConflictCount++;
                    $windowReason = empty($dayWindows)
                        ? 'No open study window configured on this day'
                        : 'Scheduled outside your open study window';
                }
            }

            $blk['has_overlap_conflict'] = $hasOverlap;
            $blk['overlap_reasons'] = $overlapReasons;
            $blk['has_window_conflict'] = $hasWindowConflict;
            $blk['window_conflict_reason'] = $windowReason;
        }
        unset($blk);

        // Assign side-by-side visual lanes across timedBlocks + fixedCommitments so overlapping blocks never cover each other
        $combined = [];
        foreach ($timedBlocks as $idx => $tb) {
            $combined[] = [
                'type'  => 'task',
                'index' => $idx,
                'start' => (int) $tb['start_minutes'],
                'end'   => (int) $tb['end_minutes'],
            ];
        }
        foreach ($fixedCommitments as $idx => $fc) {
            $combined[] = [
                'type'  => 'fixed',
                'index' => $idx,
                'start' => (int) $fc['start_minutes'],
                'end'   => (int) $fc['end_minutes'],
            ];
        }
        usort($combined, static function (array $a, array $b): int {
            if ($a['start'] !== $b['start']) {
                return $a['start'] <=> $b['start'];
            }
            return ($b['end'] - $b['start']) <=> ($a['end'] - $a['start']);
        });

        // Partition into connected overlap clusters
        $clusters = [];
        $currentCluster = [];
        $clusterMaxEnd = -1;

        foreach ($combined as $item) {
            if (empty($currentCluster) || $item['start'] < $clusterMaxEnd) {
                $currentCluster[] = $item;
                $clusterMaxEnd = max($clusterMaxEnd, $item['end']);
            } else {
                $clusters[] = $currentCluster;
                $currentCluster = [$item];
                $clusterMaxEnd = $item['end'];
            }
        }
        if (!empty($currentCluster)) {
            $clusters[] = $currentCluster;
        }

        foreach ($clusters as $cluster) {
            $laneEnds = [];
            $assignments = [];
            foreach ($cluster as $cIdx => $cItem) {
                $assignedLane = null;
                foreach ($laneEnds as $lIdx => $lEnd) {
                    if ($cItem['start'] >= $lEnd) {
                        $assignedLane = $lIdx;
                        $laneEnds[$lIdx] = $cItem['end'];
                        break;
                    }
                }
                if ($assignedLane === null) {
                    $assignedLane = count($laneEnds);
                    $laneEnds[] = $cItem['end'];
                }
                $assignments[$cIdx] = $assignedLane;
            }
            $totalLanes = max(1, count($laneEnds));
            foreach ($cluster as $cIdx => $cItem) {
                $laneIdx = $assignments[$cIdx];
                if ($cItem['type'] === 'task') {
                    $timedBlocks[$cItem['index']]['lane_index'] = $laneIdx;
                    $timedBlocks[$cItem['index']]['lane_count'] = $totalLanes;
                } else {
                    $fixedCommitments[$cItem['index']]['lane_index'] = $laneIdx;
                    $fixedCommitments[$cItem['index']]['lane_count'] = $totalLanes;
                }
            }
        }

        return [$timedBlocks, $fixedCommitments, $overlapConflictCount, $windowConflictCount];
    }

    /**
     * Compute hatched unavailable segments outside open scheduling windows within [gridStart..gridEnd].
     *
     * @param array<int, array<string, mixed>> $dayWindows
     * @return array<int, array<string, float|int>>
     */
    protected function computeUnavailableGridSegments(
        array $dayWindows,
        bool $hasConfiguredWindows,
        int $gridStart,
        int $gridEnd
    ): array {
        if (!$hasConfiguredWindows) {
            return [];
        }

        $segments = [];
        $cursor = $gridStart;

        foreach ($dayWindows as $win) {
            $ws = max($gridStart, min($gridEnd, (int) $win['start_minutes']));
            $we = max($ws, min($gridEnd, (int) $win['end_minutes']));
            if ($ws > $cursor) {
                $segments[] = [
                    'start_minutes' => $cursor,
                    'end_minutes'   => $ws,
                    'top_px'        => round(($cursor - $gridStart) * self::PX_PER_MINUTE, 2),
                    'height_px'     => round(($ws - $cursor) * self::PX_PER_MINUTE, 2),
                ];
            }
            $cursor = max($cursor, $we);
        }

        if ($cursor < $gridEnd) {
            $segments[] = [
                'start_minutes' => $cursor,
                'end_minutes'   => $gridEnd,
                'top_px'        => round(($cursor - $gridStart) * self::PX_PER_MINUTE, 2),
                'height_px'     => round(($gridEnd - $cursor) * self::PX_PER_MINUTE, 2),
            ];
        }

        return $segments;
    }

    /**
     * Suggest a non-conflicting start time on a specific day (preferring open windows and >= current time if today).
     * Never defaults to Monday morning.
     */
    protected function computeDaySuggestedStartTime(
        string $dateStr,
        string $studentToday,
        string $studentNowHm,
        array $dayWindows,
        array $timedBlocks,
        array $dayFixed
    ): string {
        $minStart = 960; // 16:00 sensible afternoon study default when no open window is set
        if (!empty($dayWindows)) {
            $minStart = (int) $dayWindows[0]['start_minutes'];
        }
        if ($dateStr === $studentToday) {
            $nowMin = PlanJourneyService::timeHmToMinutes($studentNowHm);
            $nextSlot = (int) ceil(($nowMin + 5) / 30) * 30;
            if ($nextSlot > $minStart && $nextSlot <= 1320) {
                $minStart = $nextSlot;
            }
        }

        $occupied = [];
        foreach ($timedBlocks as $tb) {
            $occupied[] = [(int) $tb['start_minutes'], (int) $tb['end_minutes']];
        }
        foreach ($dayFixed as $fc) {
            $occupied[] = [(int) $fc['start_minutes'], (int) $fc['end_minutes']];
        }

        // Try 30-min steps inside dayWindows first, then after minStart
        $candidates = [];
        if (!empty($dayWindows)) {
            foreach ($dayWindows as $win) {
                $ws = max((int) $win['start_minutes'], ($dateStr === $studentToday ? min((int) $win['end_minutes'], $minStart) : (int) $win['start_minutes']));
                for ($t = $ws; $t + 60 <= (int) $win['end_minutes']; $t += 30) {
                    $candidates[] = $t;
                }
            }
        }
        for ($t = $minStart; $t <= 1260; $t += 30) {
            $candidates[] = $t;
        }

        foreach ($candidates as $cand) {
            $candEnd = $cand + 60;
            $clash = false;
            foreach ($occupied as [$os, $oe]) {
                if ($cand < $oe && $os < $candEnd) {
                    $clash = true;
                    break;
                }
            }
            if (!$clash) {
                return PlanJourneyService::minutesToTimeHm($cand);
            }
        }

        return PlanJourneyService::minutesToTimeHm(min(1320, max(0, $minStart)));
    }

    /**
     * Query actual recorded Focus Block sessions for [monday 00:00:00 .. sunday 23:59:59] in student timezone.
     * Kept strictly separate from planned/allocated time and self-reported task completions.
     *
     * @return array<string, mixed>
     */
    protected function queryRecordedFocusTimeForWeek(int $studentId, string $mondayStr, string $sundayStr, DateTimeZone $tz): array
    {
        if (isset($this->simulatedFailures['focus_sessions'])) {
            return [
                'status'         => 'unavailable',
                'minutes'        => null,
                'sessions_count' => null,
                'label'          => 'Recorded session time unavailable',
            ];
        }

        $table = $this->wpdb->prefix . 'cnm_focus_sessions';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return [
                'status'         => 'ok',
                'minutes'        => 0,
                'sessions_count' => 0,
                'label'          => '0m recorded',
            ];
        }

        if (isset($this->wpdb->last_error)) {
            $this->wpdb->last_error = '';
        }
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT *
             FROM {$table}
             WHERE student_id = %d
               AND completion_status IN ('completed', 'finished_early')
             ORDER BY session_id ASC",
            $studentId
        ), ARRAY_A);

        if (!empty($this->wpdb->last_error) || !is_array($rows)) {
            return [
                'status'         => 'unavailable',
                'minutes'        => null,
                'sessions_count' => null,
                'label'          => 'Recorded session time unavailable',
            ];
        }

        $seenKeys = [];
        $sessionsCount = 0;
        $totalSecs = 0;
        foreach ($rows as $r) {
            $dedupKey = !empty($r['session_uuid']) ? ('uuid:' . (string) $r['session_uuid']) : ('id:' . (string) ($r['session_id'] ?? ''));
            if (isset($seenKeys[$dedupKey])) {
                continue;
            }
            $seenKeys[$dedupKey] = true;

            if (!empty($r['daily_attribution_json'])) {
                $decodedAttr = json_decode((string) $r['daily_attribution_json'], true);
                if (is_array($decodedAttr)) {
                    $weekSecsForSession = 0;
                    foreach ($decodedAttr as $attrDate => $attrSecs) {
                        $dStr = (string) $attrDate;
                        if ($dStr >= $mondayStr && $dStr <= $sundayStr) {
                            $weekSecsForSession += max(0, (int) $attrSecs);
                        }
                    }
                    if ($weekSecsForSession > 0) {
                        $sessionsCount++;
                        $totalSecs += $weekSecsForSession;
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

            if ($rowDate >= $mondayStr && $rowDate <= $sundayStr) {
                $sessionsCount++;
                $totalSecs += max(0, (int) ($r['duration_seconds'] ?? 0));
            }
        }

        $mins = (int) round($totalSecs / 60);

        return [
            'status'         => 'ok',
            'minutes'        => $mins,
            'sessions_count' => $sessionsCount,
            'label'          => $mins > 0
                ? sprintf('%s across %d focus %s', $this->formatMinutesCompact($mins), $sessionsCount, $sessionsCount === 1 ? 'session' : 'sessions')
                : '0m recorded',
        ];
    }

    /**
     * Preload published lessons for programs the student is entitled to so tasks can link directly to lessons.
     *
     * @return array{by_id:array<int,array<string,mixed>>,by_chapter:array<string,array<string,mixed>>}
     */
    protected function loadEntitledLessonsIndex(int $studentId): array
    {
        $index = ['by_id' => [], 'by_chapter' => []];
        $coursesTable = $this->wpdb->prefix . 'cnm_courses';
        $lessonsTable = $this->wpdb->prefix . 'cnm_course_lessons';

        if (
            $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $coursesTable)) !== $coursesTable
            || $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $lessonsTable)) !== $lessonsTable
        ) {
            return $index;
        }

        $isFixture = !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true));
        $fixtureFilter = $isFixture ? '' : 'AND COALESCE(c.is_test_fixture, 0) = 0';

        $rows = $this->wpdb->get_results(
            "SELECT l.id, l.course_id, l.title, c.title AS course_title, c.product_code
             FROM {$lessonsTable} l
             INNER JOIN {$coursesTable} c ON c.id = l.course_id
             WHERE c.status = 'published' AND l.status = 'published' {$fixtureFilter}
             ORDER BY l.id ASC
             LIMIT 400",
            ARRAY_A
        ) ?: [];

        $entitledProductsCache = [];
        $lessonMetaMap = \CNM\Dashboard\Database\EntityMetaRepository::getMany(
            'lesson',
            array_map(static fn(array $r): int => (int) ($r['id'] ?? 0), $rows)
        );
        foreach ($rows as $r) {
            $prod = strtolower(trim((string) ($r['product_code'] ?? '')));
            if ($prod === '') {
                continue;
            }
            if (!array_key_exists($prod, $entitledProductsCache)) {
                $entitledProductsCache[$prod] = $this->auth !== null
                    ? $this->auth->hasStudentProductAccess($studentId, $prod)
                    : true;
            }
            if (!$entitledProductsCache[$prod]) {
                continue;
            }

            $lid = (int) $r['id'];
            $entry = [
                'id'           => $lid,
                'title'        => (string) $r['title'],
                'course_title' => (string) ($r['course_title'] ?? ''),
                'product_code' => strtoupper($prod),
            ];
            $index['by_id'][$lid] = $entry;

            $normCourse = ChapterPriorityEngine::normalizeChapterName((string) ($r['course_title'] ?? ''));
            if ($normCourse !== '' && !isset($index['by_chapter'][$normCourse])) {
                $index['by_chapter'][$normCourse] = $entry;
            }
            $normLesson = ChapterPriorityEngine::normalizeChapterName((string) ($r['title'] ?? ''));
            if ($normLesson !== '' && !isset($index['by_chapter'][$normLesson])) {
                $index['by_chapter'][$normLesson] = $entry;
            }
            $lMeta = $lessonMetaMap[$lid] ?? [];
            if (is_array($lMeta) && !empty($lMeta['chapter'])) {
                $normMetaChap = ChapterPriorityEngine::normalizeChapterName((string) $lMeta['chapter']);
                if ($normMetaChap !== '' && !isset($index['by_chapter'][$normMetaChap])) {
                    $index['by_chapter'][$normMetaChap] = $entry;
                }
            }
        }

        return $index;
    }

    /**
     * Attach real study destination links (Lesson / Revision / Autopsy / Focus Block handoff) to a normalized task.
     *
     * @param array<string, mixed> $task
     * @param array<string, mixed> $lessonsIndex
     * @return array<string, mixed>
     */
    protected function enrichTaskWithDestinations(array $task, array $lessonsIndex, bool $isParentViewer): array
    {
        $taskId = (string) ($task['id'] ?? '');
        $destinations = [];

        // 1. Linked course lesson (explicit source_id or matched entitled chapter lesson)
        $matchedLesson = null;
        $sourceId = !empty($task['source_id']) ? (int) $task['source_id'] : 0;
        if ($sourceId > 0 && isset($lessonsIndex['by_id'][$sourceId])) {
            $matchedLesson = $lessonsIndex['by_id'][$sourceId];
        } else {
            $chapNorm = ChapterPriorityEngine::normalizeChapterName((string) ($task['chapter'] ?? ''));
            if ($chapNorm !== '' && isset($lessonsIndex['by_chapter'][$chapNorm])) {
                $matchedLesson = $lessonsIndex['by_chapter'][$chapNorm];
            }
        }

        if ($matchedLesson !== null && !$isParentViewer) {
            $lessonUrl = add_query_arg(
                [
                    'return_to' => 'weekly_planner',
                    'task_id'   => $taskId,
                ],
                site_url('/dashboard/courses/lesson/' . (int) $matchedLesson['id'])
            );
            $destinations[] = [
                'kind'  => 'lesson',
                'label' => 'Open lesson: ' . $matchedLesson['title'],
                'short' => 'Open lesson →',
                'url'   => $lessonUrl,
            ];
        } elseif (!empty($task['source_url']) && !$isParentViewer) {
            $rawUrl = (string) $task['source_url'];
            $fullUrl = str_starts_with($rawUrl, 'http') ? $rawUrl : site_url($rawUrl);
            $fullUrl = add_query_arg('return_to', 'weekly_planner', $fullUrl);
            $destinations[] = [
                'kind'  => 'resource',
                'label' => 'Open linked study resource',
                'short' => 'Open resource →',
                'url'   => $fullUrl,
            ];
        }

        // 2. Spaced Revision / Mock Autopsy / Blueprint source destination
        if (!empty($task['review_item_uid']) && !$isParentViewer) {
            $destinations[] = [
                'kind'  => 'revision',
                'label' => 'Open Review Queue',
                'short' => 'Review Queue →',
                'url'   => site_url('/dashboard#revision'),
            ];
        } elseif (!empty($task['is_autopsy_task']) && !$isParentViewer) {
            $destinations[] = [
                'kind'  => 'autopsy',
                'label' => 'Open Mock Autopsy',
                'short' => 'Mock Autopsy →',
                'url'   => site_url('/dashboard#refocus-autopsy'),
            ];
        }

        // 3. Focus Block handoff (retains task_id & objective without auto-starting timer!)
        $focusBlockUrl = null;
        if (!$isParentViewer && $taskId !== '') {
            $focusBlockUrl = add_query_arg(
                [
                    'focus_task_id' => $taskId,
                    'focus_source'  => 'weekly_planner',
                    'return_to'     => 'weekly_planner',
                ],
                site_url('/dashboard')
            ) . '#focus-block';

            $destinations[] = [
                'kind'  => 'focus_block',
                'label' => 'Open in Focus Block (timer stays ready until you start)',
                'short' => 'Focus Block →',
                'url'   => $focusBlockUrl,
            ];
        }

        $task['study_destinations'] = $destinations;
        $task['focus_block_url'] = $focusBlockUrl;
        $task['primary_study_url'] = $destinations[0]['url'] ?? $focusBlockUrl;
        $task['primary_study_label'] = $destinations[0]['short'] ?? ($focusBlockUrl ? 'Focus Block →' : null);

        return $task;
    }

    /**
     * Strip private student reflections/notes from a task block for parent read-only views.
     *
     * @param array<string, mixed> $task
     * @return array<string, mixed>
     */
    protected function sanitizeTaskForParent(array $task): array
    {
        unset(
            $task['completion_note'],
            $task['completion_history'],
            $task['notes'],
            $task['focus_block_url']
        );
        $task['study_destinations'] = [];
        $task['primary_study_url'] = null;
        $task['primary_study_label'] = null;
        return $task;
    }

    /**
     * Build read-only 90-Day Blueprint context card & collapsible priority explanations.
     * Never writes to Blueprint or Power Planner.
     *
     * @param array<string, mixed> $rawBlueprintData
     * @return array<string, mixed>
     */
    protected function buildBlueprintContext(int $studentId, array $rawBlueprintData, bool $isParentViewer): array
    {
        $blueprintUrl = $isParentViewer
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/blueprint'))
            : site_url('/dashboard/refocus/blueprint');

        $hasSavedBlueprint = !empty($rawBlueprintData)
            && (!empty($rawBlueprintData['phase_plans']) || !empty($rawBlueprintData['status']) || !empty($rawBlueprintData['published_info']));

        if (!$hasSavedBlueprint) {
            return [
                'has_blueprint'    => false,
                'eyebrow'          => '90-DAY BLUEPRINT',
                'milestone_title'  => 'No active Blueprint milestone yet',
                'target_label'     => 'Set your 90-day direction to connect phase milestones to your weekly plan.',
                'phase_label'      => null,
                'priorities'       => [],
                'blueprint_url'    => $blueprintUrl,
            ];
        }

        try {
            $bpSvc = function_exists('cnm_app')
                ? (cnm_app(BlueprintReadModelService::class) ?: new BlueprintReadModelService())
                : new BlueprintReadModelService();
            $built = $bpSvc->buildBlueprint($studentId, [
                'is_parent_viewer' => $isParentViewer,
            ]);
            $phasePlans = is_array($built['phase_plans'] ?? null) ? $built['phase_plans'] : [];
            $activePhase = $phasePlans[0] ?? null;
            foreach ($phasePlans as $pp) {
                if (!empty($pp['is_current_phase'])) {
                    $activePhase = $pp;
                    break;
                }
            }

            if (is_array($activePhase)) {
                $milestone = is_array($activePhase['milestone'] ?? null) ? $activePhase['milestone'] : [];
                $rawPrios = is_array($activePhase['priorities'] ?? null) ? $activePhase['priorities'] : [];
                $prios = [];
                foreach (array_slice($rawPrios, 0, 5) as $pr) {
                    if (!is_array($pr)) {
                        continue;
                    }
                    $prios[] = [
                        'subject'     => (string) ($pr['subject'] ?? 'General'),
                        'subject_key' => PlanJourneyService::resolveSubjectKey((string) ($pr['subject'] ?? 'General')),
                        'chapter'     => (string) ($pr['chapter'] ?? ($pr['title'] ?? 'Topic')),
                        'reason'      => (string) ($pr['reason'] ?? ($pr['why_line'] ?? 'Selected in current Blueprint phase.')),
                    ];
                }

                $rawTargetLbl = trim((string) ($milestone['target_date_label'] ?? ''));
                $formattedTargetLbl = $rawTargetLbl !== ''
                    ? (stripos($rawTargetLbl, 'target') === 0 ? $rawTargetLbl : ('Target: ' . $rawTargetLbl))
                    : ((string) ($activePhase['date_range_short'] ?? ''));

                return [
                    'has_blueprint'   => true,
                    'eyebrow'         => "THIS PHASE'S MILESTONE",
                    'phase_label'     => sprintf('Phase %d · %s', (int) ($activePhase['phase_num'] ?? 1), (string) ($activePhase['title'] ?? 'Current phase')),
                    'milestone_title' => (string) ($milestone['title'] ?? ($activePhase['title'] ?? 'Current phase milestone')),
                    'target_label'    => $formattedTargetLbl,
                    'priorities'      => $prios,
                    'blueprint_url'   => $blueprintUrl,
                ];
            }
        } catch (Throwable $e) {
            // Fall back safely to raw saved blueprint metadata
        }

        return [
            'has_blueprint'   => true,
            'eyebrow'         => "THIS PHASE'S MILESTONE",
            'phase_label'     => 'Active 90-Day Blueprint',
            'milestone_title' => 'Review current phase milestone',
            'target_label'    => '',
            'priorities'      => [],
            'blueprint_url'   => $blueprintUrl,
        ];
    }

    /**
     * Aggregate read-only suggestions from Mock Autopsy, Due Revision, Rank Snapshot, and Mentor feedback.
     * Viewing suggestions NEVER schedules work or mutates commitments.
     *
     * @param array<string, mixed> $rawPlannerData
     * @param array<string, bool>  $scheduledChapterKeysThisWeek
     * @param array<string, bool>  $seenGlobalIds
     * @return array<int, array<string, mixed>>
     */
    protected function buildReadOnlySuggestions(
        int $studentId,
        string $studentToday,
        string $activeWeekKey,
        array $rawPlannerData,
        array $scheduledChapterKeysThisWeek,
        array $seenGlobalIds,
        bool $isParentViewer
    ): array {
        $suggestions = [];
        $seenSuggestionKeys = [];

        // Track already-scheduled autopsy_entry_uid, review_item_uid, mentor_feedback_id across all planner + unscheduled
        $scheduledAutopsyUids = [];
        $scheduledReviewUids = [];
        $scheduledMentorFeedbackIds = [];

        $scanBlocks = function (array $blocks) use (&$scheduledAutopsyUids, &$scheduledReviewUids, &$scheduledMentorFeedbackIds): void {
            foreach ($blocks as $b) {
                if (!is_array($b) || strtolower(trim((string) ($b['status'] ?? ''))) === 'cancelled') {
                    continue;
                }
                if (!empty($b['autopsy_entry_uid'])) {
                    $scheduledAutopsyUids[(string) $b['autopsy_entry_uid']] = true;
                }
                if (!empty($b['review_item_uid'])) {
                    $scheduledReviewUids[(string) $b['review_item_uid']] = true;
                }
                if (!empty($b['mentor_feedback_id'])) {
                    $scheduledMentorFeedbackIds[(int) $b['mentor_feedback_id']] = true;
                }
            }
        };

        foreach (($rawPlannerData['planner'] ?? []) as $dObj) {
            if (is_array($dObj['blocks'] ?? null)) {
                $scanBlocks($dObj['blocks']);
            }
        }
        if (is_array($rawPlannerData['unscheduled'] ?? null)) {
            $scanBlocks($rawPlannerData['unscheduled']);
        }

        // 1. Mock Autopsy corrective follow-ups
        $autopsyItemsTable = $this->wpdb->prefix . 'cnm_mock_autopsy_items';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $autopsyItemsTable)) === $autopsyItemsTable) {
            $aRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT entry_uid, subject, chapter_link, primary_cause, corrective_action, corrective_action_type
                 FROM {$autopsyItemsTable}
                 WHERE student_id = %d
                   AND outcome IN ('incorrect', 'unattempted', 'partially_correct')
                   AND corrective_action != ''
                   AND COALESCE(action_task_published, 0) = 0
                 ORDER BY id DESC
                 LIMIT 3",
                $studentId
            ), ARRAY_A) ?: [];

            foreach ($aRows as $ar) {
                $eUid = (string) ($ar['entry_uid'] ?? '');
                if ($eUid === '' || isset($scheduledAutopsyUids[$eUid])) {
                    continue;
                }
                $subj = !empty($ar['subject']) ? (string) $ar['subject'] : 'General';
                $chap = !empty($ar['chapter_link']) ? (string) $ar['chapter_link'] : $subj;
                $actionText = trim((string) ($ar['corrective_action'] ?? ''));
                $cause = trim((string) ($ar['primary_cause'] ?? 'Mistake analysis'));
                $suggestions[] = [
                    'suggestion_id'        => 'sug_aut_' . $eUid,
                    'title'                => mb_strlen($actionText) > 64 ? (mb_substr($actionText, 0, 61) . '…') : $actionText,
                    'subject'              => $subj,
                    'subject_key'          => PlanJourneyService::resolveSubjectKey($subj),
                    'chapter'              => $chap,
                    'task_type'            => (string) ($ar['corrective_action_type'] ?? 'Practice'),
                    'suggested_duration'   => 45,
                    'objective'            => $actionText,
                    'completion_criterion' => 'Complete corrective action and re-attempt 3 similar problems without hints.',
                    'source'               => 'mock_autopsy',
                    'source_badge'         => 'From Mock Autopsy',
                    'priority_reason'      => "Recorded Mock Autopsy cause: {$cause}.",
                    'autopsy_entry_uid'    => $eUid,
                    'review_item_uid'      => null,
                    'mentor_feedback_id'   => null,
                ];
            }
        }

        // 2. Due Spaced-Revision items
        $reviewItemsTable = $this->wpdb->prefix . 'cnm_review_items';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $reviewItemsTable)) === $reviewItemsTable) {
            $rRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT item_uid, subject, chapter_link, concept_title, recall_prompt, next_review_date
                 FROM {$reviewItemsTable}
                 WHERE student_id = %d
                   AND COALESCE(is_archived, 0) = 0
                   AND next_review_date <= %s
                 ORDER BY next_review_date ASC, id ASC
                 LIMIT 3",
                $studentId,
                $studentToday
            ), ARRAY_A) ?: [];

            foreach ($rRows as $rr) {
                $rUid = (string) ($rr['item_uid'] ?? '');
                if ($rUid === '' || isset($scheduledReviewUids[$rUid])) {
                    continue;
                }
                $subj = !empty($rr['subject']) ? (string) $rr['subject'] : 'General';
                $chap = !empty($rr['chapter_link']) ? (string) $rr['chapter_link'] : 'Revision';
                $cTitle = !empty($rr['concept_title']) ? (string) $rr['concept_title'] : $chap;
                $suggestions[] = [
                    'suggestion_id'        => 'sug_rev_' . $rUid,
                    'title'                => 'Reassess ' . $cTitle,
                    'subject'              => $subj,
                    'subject_key'          => PlanJourneyService::resolveSubjectKey($subj),
                    'chapter'              => $chap,
                    'task_type'            => 'Revision',
                    'suggested_duration'   => 30,
                    'objective'            => !empty($rr['recall_prompt']) ? (string) $rr['recall_prompt'] : "Active recall check on {$cTitle}.",
                    'completion_criterion' => 'Attempt active recall without notes, then record recall outcome in Review Queue.',
                    'source'               => 'review_queue',
                    'source_badge'         => 'Due revision',
                    'priority_reason'      => sprintf('Due in your spaced revision queue (%s).', (string) ($rr['next_review_date'] ?? $studentToday)),
                    'autopsy_entry_uid'    => null,
                    'review_item_uid'      => $rUid,
                    'mentor_feedback_id'   => null,
                ];
            }
        }

        // 3. Rank Snapshot priority topics (read-only; never replaces existing commitments)
        $rsRow = $this->toolRepo->getCurrentState($studentId, 'rank_snapshot', 'default');
        $rsData = ($rsRow && is_array($rsRow->data_decoded ?? null))
            ? $rsRow->data_decoded
            : ($rsRow && is_string($rsRow->data ?? null) ? (json_decode($rsRow->data, true) ?: []) : []);
        if (is_array($rsData) && !empty($rsData)) {
            try {
                $targetExam = (string) (get_user_meta($studentId, 'cnm_target_exam', true) ?: ($rsData['exam'] ?? 'JEE'));
                $chapterProfiles = ChapterPriorityEngine::extractChapterAssessmentProfiles($rsData, $studentId);
                $savedGrades = ChapterPriorityEngine::extractEffectiveChapterGrades($rsData, $studentId);

                if (!empty($savedGrades) || !empty($chapterProfiles)) {
                    $priorities = ChapterPriorityEngine::calculateAllPriorities($studentId, $targetExam, 'all', $savedGrades, $chapterProfiles);
                    $eligibleRsItems = [];
                    foreach ($priorities as $pItem) {
                        $grade = strtoupper(trim((string) ($pItem['grade'] ?? 'UNRATED')));
                        if (!in_array($grade, ['C', 'B', 'N/A'], true)) {
                            continue;
                        }
                        $chapName = trim((string) ($pItem['chapter_name'] ?? ($pItem['chapter'] ?? '')));
                        if ($chapName === '') {
                            continue;
                        }
                        $normChap = ChapterPriorityEngine::normalizeChapterName($chapName);
                        if ($normChap === '' || isset($scheduledChapterKeysThisWeek[$normChap]) || isset($seenSuggestionKeys[$normChap])) {
                            continue;
                        }
                        $eligibleRsItems[] = $pItem;
                    }

                    // 3-Subject Pillar Balance: guarantee representation of each active subject with an eligible gap before doubling up
                    $balancedRsItems = [];
                    $pickedRsKeys = [];
                    $pickedRsSubjects = [];
                    foreach ($eligibleRsItems as $pItem) {
                        if (count($balancedRsItems) >= 4) {
                            break;
                        }
                        $subj = (string) ($pItem['subject'] ?? 'Physics');
                        $cKey = (string) ($pItem['chap_id'] ?? $pItem['chapter']);
                        if (!isset($pickedRsSubjects[$subj])) {
                            $pickedRsSubjects[$subj] = true;
                            $pickedRsKeys[$cKey] = true;
                            $balancedRsItems[] = $pItem;
                        }
                    }
                    foreach ($eligibleRsItems as $pItem) {
                        if (count($balancedRsItems) >= 4) {
                            break;
                        }
                        $cKey = (string) ($pItem['chap_id'] ?? $pItem['chapter']);
                        if (isset($pickedRsKeys[$cKey])) {
                            continue;
                        }
                        $pickedRsKeys[$cKey] = true;
                        $balancedRsItems[] = $pItem;
                    }
                    usort($balancedRsItems, static function (array $a, array $b): int {
                        return ($b['priority_score'] ?? 0) <=> ($a['priority_score'] ?? 0);
                    });

                    foreach ($balancedRsItems as $pItem) {
                        $grade = strtoupper(trim((string) ($pItem['grade'] ?? 'UNRATED')));
                        $chapName = trim((string) ($pItem['chapter_name'] ?? ($pItem['chapter'] ?? '')));
                        $normChap = ChapterPriorityEngine::normalizeChapterName($chapName);
                        $seenSuggestionKeys[$normChap] = true;

                        $subj = (string) ($pItem['subject'] ?? 'Physics');
                        $cleanChap = (string) preg_replace('/^\d+\s+/', '', $chapName);
                        $wTag = (!empty($pItem['weightage_available']) && !empty($pItem['weightage_label']))
                            ? sprintf(' (~%s planning weightage assumption%s; model v2025.1)', (string) $pItem['weightage_label'], !empty($pItem['yield_short']) ? ' · ' . (string) $pItem['yield_short'] : '')
                            : ' (Ordering uses internal syllabus planning model v2025.1)';
                        if ($grade === 'C') {
                            $actionPrefix = 'Concept repair: ';
                            $taskType = 'Theory';
                            $dur = 60;
                            $reason = 'Your Rank Snapshot rating: C (core concept understanding needs work).' . $wTag . '.';
                            $criterion = 'Review core concept derivation and solve 4 foundational checkpoint problems without hints.';
                        } elseif ($grade === 'B') {
                            $actionPrefix = 'Application practice: ';
                            $taskType = 'Problem Solving';
                            $dur = 60;
                            $reason = 'Your Rank Snapshot rating: B (concepts understood; problem application needs practice).' . $wTag . '.';
                            $criterion = 'Solve 8 mixed application problems independently within target time.';
                        } else {
                            $actionPrefix = 'Start foundation: ';
                            $taskType = 'Theory';
                            $dur = 60;
                            $reason = 'Your Rank Snapshot rating: N/A (topic marked not started yet).' . $wTag . '.';
                            $criterion = 'Complete introductory concept overview and summarize key formulas.';
                        }

                        $suggestions[] = [
                            'suggestion_id'        => 'sug_rs_' . substr(md5($subj . '|' . $normChap), 0, 10),
                            'title'                => $actionPrefix . $cleanChap,
                            'subject'              => $subj,
                            'subject_key'          => PlanJourneyService::resolveSubjectKey($subj),
                            'chapter'              => $chapName,
                            'task_type'            => $taskType,
                            'suggested_duration'   => $dur,
                            'objective'            => "{$taskType} focus on {$cleanChap} informed by Rank Snapshot rating {$grade}.",
                            'completion_criterion' => $criterion,
                            'source'               => 'rank_snapshot',
                            'source_badge'         => 'From Rank Snapshot',
                            'priority_reason'      => $reason,
                            'weightage_label'      => (string) ($pItem['weightage_label'] ?? ''),
                            'yield_tier'           => (string) ($pItem['yield_tier'] ?? ''),
                            'yield_short'          => (string) ($pItem['yield_short'] ?? ''),
                            'autopsy_entry_uid'    => null,
                            'review_item_uid'      => null,
                            'mentor_feedback_id'   => null,
                        ];
                    }
                }
            } catch (Throwable $e) {
                // Keep planner working even if priority engine has no curriculum rows
            }
        }

        // 4. Mentor suggested next actions (student-only; excluded from parent view per privacy scoping)
        if (!$isParentViewer && class_exists(\CNM\Dashboard\Services\Mentoring\MentorWorkflowService::class)) {
            try {
                $mentorSvc = (function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Services\Mentoring\MentorWorkflowService::class) : null)
                    ?: new \CNM\Dashboard\Services\Mentoring\MentorWorkflowService(null, $this->planService);
                $mState = $mentorSvc->buildStudentPlanMentoringState(
                    $studentId,
                    $activeWeekKey,
                    $rawPlannerData['reviews'][$activeWeekKey] ?? [],
                    $rawPlannerData['planner'] ?? []
                );
                $fbItems = is_array($mState['feedback_items'] ?? null) ? $mState['feedback_items'] : [];
                foreach (array_slice($fbItems, 0, 2) as $fb) {
                    $fbId = (int) ($fb['id'] ?? 0);
                    $nextAction = trim((string) ($fb['suggested_next_action'] ?? ''));
                    if ($fbId <= 0 || $nextAction === '' || !empty($fb['already_in_plan']) || isset($scheduledMentorFeedbackIds[$fbId])) {
                        continue;
                    }
                    $suggestions[] = [
                        'suggestion_id'        => 'sug_men_' . $fbId,
                        'title'                => $nextAction,
                        'subject'              => 'General',
                        'subject_key'          => 'general',
                        'chapter'              => $nextAction,
                        'task_type'            => 'Study',
                        'suggested_duration'   => 45,
                        'objective'            => $nextAction,
                        'completion_criterion' => 'Complete mentor-suggested action and note outcome.',
                        'source'               => 'mentor',
                        'source_badge'         => 'Mentor guidance',
                        'priority_reason'      => 'Suggested by your assigned mentor from your shared weekly review.',
                        'autopsy_entry_uid'    => null,
                        'review_item_uid'      => null,
                        'mentor_feedback_id'   => $fbId,
                    ];
                }
            } catch (Throwable $e) {
                // Non-fatal
            }
        }

        return array_slice($suggestions, 0, 8);
    }

    protected function isValidDate(string $ymd): bool
    {
        $parts = explode('-', $ymd);
        if (count($parts) !== 3) {
            return false;
        }
        return checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0]);
    }

    protected function formatWeekRangeLabel(DateTimeImmutable $monday, DateTimeImmutable $sunday): string
    {
        if ($monday->format('Y') !== $sunday->format('Y')) {
            return $monday->format('j M Y') . ' – ' . $sunday->format('j M Y');
        }
        return $monday->format('j M') . ' – ' . $sunday->format('j M Y');
    }

    public function formatMinutesCompact(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0h';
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
