<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\Refocus;

use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Exceptions\FocusSessionConflictException;
use CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController;
use CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService;
use CNM\Dashboard\Modules\Refocus\Database\FocusSessionRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\MissionService;
use CNM\Dashboard\Services\XPPolicy;
use CNM\Dashboard\Services\XPService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Authoritative Service for REFOCUS Focus Blocks v1.
 *
 * Reuses `wp_cnm_focus_sessions_active`, `wp_cnm_focus_sessions`, canonical `power_planner/default`
 * Daily Missions, `XPService` (`XPPolicy::FOCUS_SESSION`), `DashboardController::recordWinEvent`,
 * and `StudyActivityService` / `MissionService`.
 *
 * Reward-policy conflict note (flagged per specification Section 5):
 * Legacy `FocusBlockXPPolicy::calculateXP()` awards a +25 "perfect session" bonus requiring
 * `distraction_count === 0 && tab_switches === 0 && window_blurs === 0`, and legacy
 * `FocusSessionService::saveSession()` deducts `-5 XP` per logged distraction. Focus Blocks v1
 * deliberately leaves `FocusBlockXPPolicy` untouched for historical callers while awarding flat
 * `XPPolicy::FOCUS_SESSION` (100 XP) for qualifying (>= 1500s confirmed) saved blocks with zero
 * penalty for honest distraction reporting or opening linked lessons.
 */
class FocusBlocksService
{
    public const MEANINGFUL_STUDY_SECONDS = 1500; // Existing 25-minute threshold
    public const DEFAULT_DURATION_MINUTES = 90;
    public const MIN_DURATION_MINUTES = 1;
    public const MAX_DURATION_MINUTES = 300;
    public const UNCERTAIN_HEARTBEAT_GAP_SECONDS = 2700; // 45m unconfirmed server gap

    public const DISTRACTION_CATEGORIES = [
        'phone'              => 'Phone / social media',
        'interruption'       => 'Noise / interruption',
        'unrelated_browsing' => 'Unrelated browsing / wandering thoughts',
        'difficulty'         => 'Difficulty with the work',
        'tiredness'          => 'Tiredness',
        'other'              => 'Other',
    ];

    protected DailyMissionsService $missionsService;
    protected PlanJourneyService $planService;
    protected UniversalToolRepository $toolRepo;
    protected ?AuthorizationService $auth;
    /** @var \wpdb */
    protected $wpdb;

    public function __construct(
        ?DailyMissionsService $missionsService = null,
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
        $this->missionsService = $missionsService ?? new DailyMissionsService($this->planService, $this->toolRepo, $auth, $this->wpdb);
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
    }

    public function getPlanJourneyService(): PlanJourneyService
    {
        return $this->planService;
    }

    public function getDailyMissionsService(): DailyMissionsService
    {
        return $this->missionsService;
    }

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
        foreach ($adapters as $adapter) {
            $err = (string) ($adapter->last_error ?? '');
            if ($err !== '') {
                throw new RuntimeException("Database error during {$context}: {$err}");
            }
        }
        if ($result === false) {
            throw new RuntimeException("Database call returned false during {$context}.");
        }
        return $result;
    }

    protected function tableExistsChecked(string $fullTableName, string $context): bool
    {
        $found = $this->runCheckedDbCall(
            static fn($db) => $db->get_var($db->prepare('SHOW TABLES LIKE %s', $fullTableName)),
            $context . '_table_check'
        );
        return is_string($found) && $found === $fullTableName;
    }

    protected function acquireFocusLock(int $studentId): string
    {
        $lockName = "cnm_focus_lock_{$studentId}";
        $got = (int) $this->runCheckedDbCall(
            static fn($db) => $db->get_var($db->prepare('SELECT GET_LOCK(%s, 5)', $lockName)),
            'focus_lock_acquire'
        );
        if ($got !== 1) {
            throw new RuntimeException('Could not acquire Focus Block concurrency lock. Please retry.');
        }
        return $lockName;
    }

    protected function releaseFocusLock(string $lockName): void
    {
        try {
            $this->wpdb->get_var($this->wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lockName));
        } catch (Throwable $e) {
            // Safe best-effort release
        }
    }

    protected function resolveNowUtc(?string $overrideNowUtc = null): DateTimeImmutable
    {
        $utc = new DateTimeZone('UTC');
        if ($overrideNowUtc !== null && trim($overrideNowUtc) !== '') {
            try {
                return (new DateTimeImmutable(trim($overrideNowUtc), $utc))->setTimezone($utc);
            } catch (Throwable $e) {
                // Fall back to system UTC
            }
        }
        return new DateTimeImmutable('now', $utc);
    }

    /**
     * Authoritative read-only Focus Blocks view model (strictly zero DB writes on GET).
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getFocusBlocksViewModel(int $studentId, array $options = []): array
    {
        $isParentViewer = !empty($options['is_parent_viewer']);
        $requestedTaskId = trim((string) ($options['focus_task_id'] ?? ''));
        $requestedPreset = isset($options['preset']) && is_numeric($options['preset']) ? (int) $options['preset'] : 0;
        $requestedSuggestedMins = isset($options['suggested_duration']) && is_numeric($options['suggested_duration']) ? (int) $options['suggested_duration'] : 0;

        $explicitPreset = 0;
        if ($requestedPreset >= self::MIN_DURATION_MINUTES && $requestedPreset <= self::MAX_DURATION_MINUTES) {
            $explicitPreset = $requestedPreset;
        }

        $returnTo = trim((string) ($options['return_to'] ?? 'daily_missions'));
        $returnDate = trim((string) ($options['return_date'] ?? ''));
        $focusSource = trim((string) ($options['focus_source'] ?? ''));
        $tabId = trim((string) ($options['tab_id'] ?? ''));
        $nowUtc = $this->resolveNowUtc(isset($options['now_utc']) ? (string) $options['now_utc'] : null);

        $tz = $this->planService->resolveStudentTimezone($studentId);
        $studentNow = $nowUtc->setTimezone($tz);
        $todayDate = $studentNow->format('Y-m-d');
        $effectiveReturnDate = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $returnDate) === 1) ? $returnDate : $todayDate;

        // 1. Read canonical Daily Missions view model strictly read-only
        $dmView = $this->missionsService->getDailyMissionsViewModel($studentId, [
            'is_parent_viewer' => $isParentViewer,
            'selected_date'    => $todayDate,
        ]);

        // Also read full raw planner blocks so missions scheduled on other future/past dates are available
        [$rawPlannerData, $plannerRevision] = $this->runCheckedDbCall(
            fn() => $this->planService->getRawPlannerState($studentId),
            'focus_planner_state_read'
        );

        $catalog = $this->buildMissionCatalog($studentId, $dmView, $rawPlannerData, $todayDate, $isParentViewer);

        // 2. Resolve selected mission & duration suggestion (zero writes)
        $selectedMission = null;
        $missingMissionNotice = null;
        if ($requestedTaskId !== '') {
            if (isset($catalog['by_id'][$requestedTaskId])) {
                $selectedMission = $catalog['by_id'][$requestedTaskId];
            } else {
                $missingMissionNotice = 'The linked mission is no longer in your plan. Choose another mission or start a standalone Focus Block.';
            }
        }
        if ($selectedMission === null && $missingMissionNotice === null && !empty($catalog['default_mission_id'])) {
            $defId = $catalog['default_mission_id'];
            $selectedMission = $catalog['by_id'][$defId] ?? null;
        }

        $missionDuration = (int) ($selectedMission['duration_minutes'] ?? 0);
        if ($missionDuration <= 0 && $requestedSuggestedMins > 0) {
            $missionDuration = $requestedSuggestedMins;
        }
        if ($explicitPreset > 0) {
            $suggestedMinutes = $explicitPreset;
            $isMissionSuggestion = false;
            $suggestionLabel = "{$explicitPreset} min preset selected";
        } elseif ($missionDuration > 0) {
            $suggestedMinutes = max(self::MIN_DURATION_MINUTES, min(self::MAX_DURATION_MINUTES, $missionDuration));
            $isMissionSuggestion = true;
            $suggestionLabel = "{$suggestedMinutes} min suggested from your mission.";
        } else {
            $suggestedMinutes = self::DEFAULT_DURATION_MINUTES;
            $isMissionSuggestion = false;
            $suggestionLabel = '90 min default · Adjust anytime.';
        }

        // 3. Read active / paused / ended_unsaved session strictly read-only
        $activeTable = $this->wpdb->prefix . 'cnm_focus_sessions_active';
        $activeRow = null;
        if ($this->tableExistsChecked($activeTable, 'focus_active')) {
            $activeRow = $this->runCheckedDbCall(
                static fn($db) => $db->get_row($db->prepare(
                    "SELECT * FROM {$activeTable} WHERE student_id = %d LIMIT 1",
                    $studentId
                ), ARRAY_A),
                'focus_active_row_select'
            );
        }

        $activeSession = is_array($activeRow)
            ? $this->resolveActiveSessionView($activeRow, $catalog['by_id'], $plannerRevision, $tz, $nowUtc, $tabId)
            : null;

        // 4. Read recorded today, 7-day average, and compact recent history (checked DB calls)
        $historyAndSummary = $this->queryFocusHistoryAndSummaries($studentId, $catalog['by_id'], $tz, $todayDate);

        $dailyMissionsUrl = $isParentViewer
            ? add_query_arg(['student_id' => $studentId, 'date' => $effectiveReturnDate], site_url('/dashboard/refocus/daily-missions'))
            : add_query_arg(['date' => $effectiveReturnDate], site_url('/dashboard/refocus/daily-missions'));
        $weeklyPlannerUrl = $isParentViewer
            ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/weekly-planner'))
            : site_url('/dashboard/refocus/weekly-planner');

        $vm = [
            'student_id'              => $studentId,
            'is_parent_viewer'        => $isParentViewer,
            'can_edit'                => !$isParentViewer,
            'student_timezone'        => $tz->getName(),
            'today_date'              => $todayDate,
            'server_now_utc'          => $nowUtc->format('Y-m-d\TH:i:s\Z'),
            'planner_revision'        => $plannerRevision,
            'return_context'          => [
                'return_to'          => $returnTo !== '' ? $returnTo : 'daily_missions',
                'return_date'        => $effectiveReturnDate,
                'focus_source'       => $focusSource,
                'daily_missions_url' => $dailyMissionsUrl,
                'weekly_planner_url' => $weeklyPlannerUrl,
            ],
            'ready' => [
                'selected_mission'           => $selectedMission,
                'missing_mission_notice'     => $missingMissionNotice,
                'has_any_missions'           => !empty($catalog['by_id']),
                'scheduled_today'            => $catalog['scheduled_today'],
                'scheduled_other_days'       => $catalog['scheduled_other_days'],
                'unscheduled'                => $catalog['unscheduled'],
                'suggested_duration_minutes' => $suggestedMinutes,
                'default_duration_minutes'   => self::DEFAULT_DURATION_MINUTES,
                'is_mission_suggestion'      => $isMissionSuggestion,
                'duration_suggestion_label'  => $suggestionLabel,
                'requested_preset_minutes'   => $explicitPreset > 0 ? $explicitPreset : null,
                'duration_presets'           => [25, 45, 50, 60, 90],
                'subjects'                   => ['Physics', 'Chemistry', 'Mathematics', 'Biology', 'General'],
            ],
            'active_session'          => $activeSession,
            'distraction_categories'  => self::DISTRACTION_CATEGORIES,
            'capacity_days'           => $dmView['day_capacity_options'] ?? ($dmView['capacity_days'] ?? []),
            'summary'                 => $historyAndSummary['summary'],
            'recent_sessions'         => $historyAndSummary['recent_sessions'],
            'reward_policy'           => [
                'meaningful_study_minutes'   => 25,
                'meaningful_study_seconds'   => self::MEANINGFUL_STUDY_SECONDS,
                'focus_session_xp'           => XPPolicy::FOCUS_SESSION,
                'distraction_penalty_xp'     => 0,
                'legacy_conflict_flagged'    => 'Legacy FocusBlockXPPolicy (+25 zero-distraction/zero-tab-switch bonus) and FocusSessionService (-5 XP/distraction) are bypassed in Focus Blocks v1 so honest distraction logging and lesson navigation are never penalised.',
            ],
            'links' => [
                'focus_blocks_url'   => $isParentViewer
                    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/focus-blocks'))
                    : site_url('/dashboard/refocus/focus-blocks'),
                'daily_missions_url' => $dailyMissionsUrl,
                'weekly_planner_url' => $weeklyPlannerUrl,
                'win_vault_url'      => $isParentViewer
                    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/progress-wins?tab=win-vault'))
                    : site_url('/dashboard/refocus/progress-wins?tab=win-vault'),
            ],
        ];

        return $isParentViewer ? $this->filterViewModelForParent($vm) : $vm;
    }

    /**
     * Strip private distraction notes, reflections, and write affordances for verified parent viewers.
     *
     * @param array<string, mixed> $vm
     * @return array<string, mixed>
     */
    public function filterViewModelForParent(array $vm): array
    {
        $vm['is_parent_viewer'] = true;
        $vm['can_edit'] = false;

        if (is_array($vm['active_session'] ?? null)) {
            unset(
                $vm['active_session']['distraction_log'],
                $vm['active_session']['draft_reflection'],
                $vm['active_session']['controller_tab_id'],
                $vm['active_session']['action_ledger']
            );
            $vm['active_session']['is_controlling_tab'] = false;
        }

        if (is_array($vm['recent_sessions'] ?? null)) {
            foreach ($vm['recent_sessions'] as &$rec) {
                if (is_array($rec)) {
                    unset(
                        $rec['reflection'],
                        $rec['notes'],
                        $rec['distraction_log'],
                        $rec['finalize_action_id'],
                        $rec['self_rating'],
                        $rec['is_rated']
                    );
                }
            }
            unset($rec);
        }

        return $vm;
    }

    /**
     * Build mission catalog clearly distinguishing scheduled today, other scheduled days, and unscheduled tasks.
     *
     * @param array<string, mixed> $dmView
     * @param array<string, mixed> $rawPlannerData
     * @return array<string, mixed>
     */
    protected function buildMissionCatalog(
        int $studentId,
        array $dmView,
        array $rawPlannerData,
        string $todayDate,
        bool $isParentViewer
    ): array {
        $byId = [];
        $scheduledToday = [];
        $scheduledOtherDays = [];
        $unscheduled = [];

        $todayItems = [];
        if (is_array($dmView['next_mission'] ?? null)) {
            $todayItems[] = $dmView['next_mission'];
        }
        foreach ((array) ($dmView['remaining_missions'] ?? []) as $m) {
            if (is_array($m)) {
                $todayItems[] = $m;
            }
        }
        foreach ((array) ($dmView['completed_missions'] ?? []) as $m) {
            if (is_array($m)) {
                $todayItems[] = $m;
            }
        }

        foreach ($todayItems as $m) {
            $norm = $this->normalizeMissionEntry($m, 'scheduled_today', $todayDate, $isParentViewer);
            if ($norm !== null && !isset($byId[$norm['id']])) {
                $byId[$norm['id']] = $norm;
                $scheduledToday[] = $norm;
            }
        }

        foreach ((array) ($dmView['overdue_missions'] ?? []) as $m) {
            if (!is_array($m)) {
                continue;
            }
            $norm = $this->normalizeMissionEntry($m, 'scheduled_other', $todayDate, $isParentViewer);
            if ($norm !== null && !isset($byId[$norm['id']])) {
                $byId[$norm['id']] = $norm;
                $scheduledOtherDays[] = $norm;
            }
        }

        foreach ((array) ($dmView['unscheduled_missions'] ?? []) as $m) {
            if (!is_array($m)) {
                continue;
            }
            $norm = $this->normalizeMissionEntry($m, 'unscheduled', $todayDate, $isParentViewer);
            if ($norm !== null && !isset($byId[$norm['id']])) {
                $byId[$norm['id']] = $norm;
                $unscheduled[] = $norm;
            }
        }

        // Include future scheduled planner tasks from canonical power_planner so linked Weekly Planner handoffs always resolve
        foreach ((array) ($rawPlannerData['planner'] ?? []) as $dKey => $dayBucketOrBlock) {
            if (!is_array($dayBucketOrBlock)) {
                continue;
            }
            $dStr = is_string($dKey) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dKey) ? $dKey : '';
            $candidateBlocks = is_array($dayBucketOrBlock['blocks'] ?? null)
                ? $dayBucketOrBlock['blocks']
                : [$dayBucketOrBlock];
            foreach ($candidateBlocks as $rawBlock) {
                if (!is_array($rawBlock)) {
                    continue;
                }
                $tid = trim((string) ($rawBlock['id'] ?? ''));
                $st = strtolower(trim((string) ($rawBlock['status'] ?? 'planned')));
                if ($tid === '' || isset($byId[$tid]) || in_array($st, ['cancelled', 'deleted', 'removed'], true)) {
                    continue;
                }
                $bDate = trim((string) ($rawBlock['date'] ?? ($rawBlock['scheduled_date'] ?? $dStr)));
                if ($bDate !== '' && empty($rawBlock['date'])) {
                    $rawBlock['date'] = $bDate;
                }
                $norm = $this->normalizeRawBlockEntry($rawBlock, $bDate === $todayDate ? 'scheduled_today' : 'scheduled_other', $todayDate, $isParentViewer);
                if ($norm !== null) {
                    $byId[$tid] = $norm;
                    if ($bDate === $todayDate) {
                        $scheduledToday[] = $norm;
                    } else {
                        $scheduledOtherDays[] = $norm;
                    }
                }
            }
        }

        // Also include completed unscheduled tasks from canonical power_planner so post-commit recovery resolves authoritatively
        foreach ((array) ($rawPlannerData['unscheduled'] ?? []) as $rawUnsched) {
            if (!is_array($rawUnsched)) {
                continue;
            }
            $tid = trim((string) ($rawUnsched['id'] ?? ''));
            $st = strtolower(trim((string) ($rawUnsched['status'] ?? 'planned')));
            if ($tid === '' || isset($byId[$tid]) || in_array($st, ['cancelled', 'deleted', 'removed'], true)) {
                continue;
            }
            $norm = $this->normalizeRawBlockEntry($rawUnsched, 'unscheduled', $todayDate, $isParentViewer);
            if ($norm !== null) {
                $byId[$tid] = $norm;
                $unscheduled[] = $norm;
            }
        }

        $defaultId = null;
        if (is_array($dmView['next_mission'] ?? null) && !empty($dmView['next_mission']['id'])) {
            $defaultId = (string) $dmView['next_mission']['id'];
        } elseif (!empty($scheduledToday)) {
            foreach ($scheduledToday as $stItem) {
                if (empty($stItem['completed'])) {
                    $defaultId = (string) $stItem['id'];
                    break;
                }
            }
        }

        return [
            'by_id'                => $byId,
            'scheduled_today'      => $scheduledToday,
            'scheduled_other_days' => $scheduledOtherDays,
            'unscheduled'          => $unscheduled,
            'default_mission_id'   => $defaultId,
        ];
    }

    /**
     * @param array<string, mixed> $m
     * @return ?array<string, mixed>
     */
    protected function normalizeMissionEntry(array $m, string $placementGroup, string $todayDate, bool $isParentViewer): ?array
    {
        $id = trim((string) ($m['id'] ?? ($m['task_id'] ?? '')));
        if ($id === '') {
            return null;
        }
        $title = trim((string) ($m['title'] ?? 'Study mission'));
        $subject = trim((string) ($m['subject'] ?? 'General')) ?: 'General';
        $chapter = trim((string) ($m['chapter'] ?? ($m['topic'] ?? '')));
        $objective = trim((string) ($m['objective'] ?? ''));
        $criterion = trim((string) ($m['completion_criterion'] ?? ''));
        if ($objective === '') {
            $objective = $criterion !== '' ? $criterion : $title;
        }
        $durationMins = max(0, (int) ($m['duration_minutes'] ?? ($m['duration'] ?? 0)));
        $scheduledDate = trim((string) ($m['scheduled_date'] ?? ($m['date'] ?? '')));
        $objVersion = max(1, (int) ($m['objective_version'] ?? 1));
        $completed = !empty($m['completed']) || strtolower((string) ($m['status'] ?? '')) === 'completed';

        $dest = is_array($m['destination'] ?? null) ? $m['destination'] : [];
        $linkedActivity = null;
        if (!$isParentViewer && !empty($dest['available']) && !empty($dest['url'])) {
            $rawUrl = (string) $dest['url'];
            $focusLinkedUrl = add_query_arg([
                'return_to'     => 'focus_blocks',
                'focus_task_id' => $id,
                'return_date'   => $todayDate,
            ], $rawUrl);
            $linkedActivity = [
                'available'      => true,
                'kind'           => (string) ($dest['kind'] ?? 'lesson'),
                'action_label'   => (string) ($dest['action_label'] ?? 'Open learning activity'),
                'activity_title' => (string) ($dest['activity_title'] ?? $title),
                'url'            => $focusLinkedUrl,
            ];
        } elseif (!empty($dest['missing_reason'])) {
            $linkedActivity = [
                'available'      => false,
                'kind'           => (string) ($dest['kind'] ?? 'lesson'),
                'action_label'   => null,
                'activity_title' => null,
                'url'            => null,
                'missing_reason' => (string) $dest['missing_reason'],
            ];
        }

        $placementLabel = match ($placementGroup) {
            'scheduled_today' => !empty($m['scheduled_time_label'])
                ? ('Scheduled today · ' . (string) $m['scheduled_time_label'])
                : 'Scheduled today',
            'unscheduled'     => 'Unscheduled work',
            default           => $scheduledDate !== '' ? ("Scheduled · {$scheduledDate}") : 'Scheduled (other day)',
        };

        return [
            'id'                   => $id,
            'title'                => $title,
            'subject'              => $subject,
            'chapter'              => $chapter,
            'objective'            => $objective,
            'completion_criterion' => $criterion,
            'objective_version'    => $objVersion,
            'duration_minutes'     => $durationMins,
            'is_timed_duration'    => $durationMins > 0,
            'scheduled_date'       => $scheduledDate !== '' ? $scheduledDate : null,
            'placement_group'      => $placementGroup,
            'placement_label'      => $placementLabel,
            'completed'            => $completed,
            'status'               => (string) ($m['status'] ?? ($completed ? 'completed' : 'planned')),
            'source_label'         => 'From Daily Missions',
            'linked_activity'      => $linkedActivity,
            'recorded_focus_mins'  => (int) round(max(0, (int) ($m['focus_evidence']['recorded_seconds'] ?? 0)) / 60),
            'next_step'            => trim((string) ($m['next_step'] ?? '')),
            'blocked_reason'       => !$isParentViewer ? trim((string) ($m['blocked_reason'] ?? '')) : '',
        ];
    }

    /**
     * @param array<string, mixed> $rawBlock
     * @return ?array<string, mixed>
     */
    protected function normalizeRawBlockEntry(array $rawBlock, string $placementGroup, string $todayDate, bool $isParentViewer = false): ?array
    {
        $id = trim((string) ($rawBlock['id'] ?? ''));
        if ($id === '') {
            return null;
        }
        $title = trim((string) ($rawBlock['title'] ?? ($rawBlock['topic'] ?? 'Study mission')));
        $criterion = trim((string) ($rawBlock['completion_criterion'] ?? ''));
        $objective = trim((string) ($rawBlock['objective'] ?? '')) ?: ($criterion !== '' ? $criterion : $title);
        $isUntimed = !empty($rawBlock['is_untimed']);
        $dur = $isUntimed ? 0 : max(0, (int) ($rawBlock['duration_minutes'] ?? ($rawBlock['duration'] ?? 0)));
        $sDate = trim((string) ($rawBlock['date'] ?? ($rawBlock['scheduled_date'] ?? '')));
        $completed = !empty($rawBlock['is_completed']) || !empty($rawBlock['completed']) || strtolower((string) ($rawBlock['status'] ?? '')) === 'completed';

        return [
            'id'                   => $id,
            'title'                => $title,
            'subject'              => trim((string) ($rawBlock['subject'] ?? 'General')) ?: 'General',
            'chapter'              => trim((string) ($rawBlock['chapter'] ?? ($rawBlock['topic'] ?? ''))),
            'objective'            => $objective,
            'completion_criterion' => $criterion,
            'objective_version'    => max(1, (int) ($rawBlock['objective_version'] ?? 1)),
            'duration_minutes'     => $dur,
            'is_timed_duration'    => !$isUntimed && $dur > 0,
            'scheduled_date'       => $sDate !== '' ? $sDate : null,
            'placement_group'      => $placementGroup,
            'placement_label'      => $placementGroup === 'scheduled_today' ? 'Scheduled today' : ($sDate !== '' ? "Scheduled · {$sDate}" : 'Unscheduled work'),
            'completed'            => $completed,
            'status'               => (string) ($rawBlock['status'] ?? ($completed ? 'completed' : 'planned')),
            'source_label'         => 'From Daily Missions',
            'linked_activity'      => null,
            'recorded_focus_mins'  => 0,
            'next_step'            => trim((string) ($rawBlock['next_step'] ?? '')),
            'blocked_reason'       => !$isParentViewer ? trim((string) ($rawBlock['blocked_reason'] ?? '')) : '',
        ];
    }

    /**
     * Resolve active / paused / ended_unsaved session view strictly from timestamped intervals.
     *
     * @param array<string, mixed> $row
     * @param array<string, array<string, mixed>> $missionsById
     * @return array<string, mixed>
     */
    protected function resolveActiveSessionView(
        array $row,
        array $missionsById,
        int $plannerRevision,
        DateTimeZone $tz,
        DateTimeImmutable $nowUtc,
        string $tabId
    ): array {
        $sessionUuid = trim((string) ($row['session_uuid'] ?? ($row['active_session_token'] ?? '')));
        $missionId = trim((string) ($row['mission_id'] ?? ''));
        $rawState = strtolower(trim((string) ($row['session_state'] ?? 'active')));
        $plannedSecs = max(60, (int) ($row['planned_duration_seconds'] ?? ($row['target_duration'] ?? 5400)));
        $reportedAdjSecs = max(0, (int) ($row['reported_adjustment_seconds'] ?? 0));
        $uncertainExcludedSecs = max(0, (int) ($row['uncertain_excluded_seconds'] ?? 0));
        $revision = max(1, (int) ($row['revision'] ?? 1));
        $controllerTabId = trim((string) ($row['controller_tab_id'] ?? ''));
        $isControllingTab = ($tabId === '' || $controllerTabId === '' || $tabId === $controllerTabId);

        $snapshot = !empty($row['mission_snapshot_json'])
            ? (json_decode((string) $row['mission_snapshot_json'], true) ?: [])
            : [];
        $intervals = !empty($row['intervals_json'])
            ? (json_decode((string) $row['intervals_json'], true) ?: [])
            : [];
        $uncertainInterval = !empty($row['uncertain_interval_json'])
            ? (json_decode((string) $row['uncertain_interval_json'], true) ?: null)
            : null;
        $distractionLog = !empty($row['distraction_log_json'])
            ? (json_decode((string) $row['distraction_log_json'], true) ?: [])
            : [];

        // Read-only detection of long unconfirmed server gap (without mutating DB on GET)
        if ($uncertainInterval === null && $rawState === 'active' && !empty($row['last_heartbeat_utc'])) {
            try {
                $lastHb = new DateTimeImmutable((string) $row['last_heartbeat_utc'], new DateTimeZone('UTC'));
                $gapSecs = max(0, $nowUtc->getTimestamp() - $lastHb->getTimestamp());
                if ($gapSecs >= self::UNCERTAIN_HEARTBEAT_GAP_SECONDS) {
                    $preMetrics = $this->computeIntervalMetrics($intervals, $plannedSecs, $lastHb, false);
                    if ($preMetrics['confirmed_seconds'] < $plannedSecs) {
                        $uncertainInterval = [
                            'id'                       => 'unc_auto_' . $lastHb->getTimestamp(),
                            'reason'                   => 'device_sleep',
                            'reason_label'             => 'Device sleep or long disconnect interrupted reliable timing.',
                            'started_at_utc'           => $lastHb->format('Y-m-d H:i:s'),
                            'detected_at_utc'          => $nowUtc->format('Y-m-d H:i:s'),
                            'uncertain_seconds'        => min($gapSecs, max(60, $plannedSecs - $preMetrics['confirmed_seconds'])),
                            'confirmed_seconds_before' => $preMetrics['confirmed_seconds'],
                        ];
                    }
                }
            } catch (Throwable $e) {
                // Keep normal interval calculation
            }
        }

        $effectiveEvalNow = $nowUtc;
        if (is_array($uncertainInterval) && !empty($uncertainInterval['started_at_utc'])) {
            try {
                $effectiveEvalNow = new DateTimeImmutable((string) $uncertainInterval['started_at_utc'], new DateTimeZone('UTC'));
            } catch (Throwable $e) {
                $effectiveEvalNow = $nowUtc;
            }
        }

        $metrics = $this->computeIntervalMetrics(
            $intervals,
            $plannedSecs,
            $effectiveEvalNow,
            $rawState === 'ended_unsaved' || $rawState === 'paused',
            (int) ($row['elapsed_active_seconds'] ?? 0)
        );

        $confirmedSecs = $metrics['confirmed_seconds'];
        $remainingSecs = max(0, $plannedSecs - $confirmedSecs);

        $pausedSecs = max(0, (int) ($row['paused_seconds'] ?? 0));
        if ($rawState === 'paused' && !empty($row['last_paused_at'])) {
            try {
                $lpUtc = new DateTimeImmutable((string) $row['last_paused_at'], new DateTimeZone('UTC'));
                $pausedSecs += max(0, $nowUtc->getTimestamp() - $lpUtc->getTimestamp());
            } catch (Throwable $e) {
                // Keep stored paused_seconds
            }
        }

        $endReason = trim((string) ($row['end_reason'] ?? ''));
        if ($rawState === 'ended_unsaved') {
            $uiState = $endReason === 'finished_early' ? 'finished_early' : 'timer_ended';
        } elseif ($rawState === 'paused') {
            $uiState = 'paused';
        } elseif ($remainingSecs <= 0) {
            $uiState = 'timer_ended';
            $endReason = 'timer_ended';
        } else {
            $uiState = 'active';
        }

        $distractionCountsByCat = [];
        foreach ($distractionLog as $dItem) {
            if (!is_array($dItem)) {
                continue;
            }
            $cat = (string) ($dItem['category'] ?? 'other');
            $lbl = self::DISTRACTION_CATEGORIES[$cat] ?? 'Other';
            $distractionCountsByCat[$lbl] = ($distractionCountsByCat[$lbl] ?? 0) + 1;
        }

        $alignment = $this->evaluateMissionAlignment($missionId, (int) ($row['mission_objective_version'] ?? 0), $snapshot, $missionsById);

        $subjectLabel = trim((string) ($row['subject_label'] ?? ($snapshot['subject'] ?? 'General'))) ?: 'General';
        $chapterLabel = trim((string) ($row['chapter_label'] ?? ($snapshot['chapter'] ?? '')));
        $titleLabel = trim((string) ($snapshot['title'] ?? ($row['objective'] ?? 'Standalone Focus Block')));
        $workingObjective = trim((string) ($row['objective'] ?? ($snapshot['objective'] ?? $titleLabel)));

        return [
            'session_uuid'                => $sessionUuid,
            'active_session_token'        => (string) ($row['active_session_token'] ?? $sessionUuid),
            'mode'                        => $missionId !== '' ? 'mission' : 'standalone',
            'mission_id'                  => $missionId !== '' ? $missionId : null,
            'mission_objective_version'   => (int) ($row['mission_objective_version'] ?? 0),
            'mission_snapshot'            => $snapshot,
            'mission_alignment'           => $alignment,
            'planner_revision'            => $plannerRevision,
            'title'                       => $titleLabel,
            'subject'                     => $subjectLabel,
            'chapter'                     => $chapterLabel,
            'objective'                   => $workingObjective,
            'original_objective'          => (string) ($snapshot['objective'] ?? $workingObjective),
            'completion_criterion'        => (string) ($snapshot['completion_criterion'] ?? ''),
            'linked_activity'             => $snapshot['linked_activity'] ?? null,
            'session_state'               => $rawState,
            'ui_state'                    => $uiState,
            'end_reason'                  => $endReason !== '' ? $endReason : null,
            'planned_duration_seconds'    => $plannedSecs,
            'planned_duration_minutes'    => (int) round($plannedSecs / 60),
            'confirmed_duration_seconds'  => $confirmedSecs,
            'confirmed_duration_minutes'  => (int) floor($confirmedSecs / 60),
            'confirmed_formatted'         => $this->formatSecondsCompact($confirmedSecs),
            'remaining_seconds'           => $remainingSecs,
            'paused_seconds'              => $pausedSecs,
            'pause_count'                 => max(0, (int) ($row['pause_count'] ?? 0)),
            'reported_adjustment_seconds' => $reportedAdjSecs,
            'reported_adjustment_minutes' => (int) round($reportedAdjSecs / 60),
            'uncertain_excluded_seconds'  => $uncertainExcludedSecs,
            'uncertain_interval'          => $uncertainInterval,
            'qualifies_for_rewards'       => $confirmedSecs >= self::MEANINGFUL_STUDY_SECONDS,
            'distraction_count'           => max(count($distractionLog), (int) ($row['distraction_count'] ?? 0)),
            'distraction_summary'         => $distractionCountsByCat,
            'distraction_log'             => $distractionLog,
            'draft_reflection'            => (string) ($row['draft_reflection'] ?? ''),
            'intervals'                   => $intervals,
            'started_at_utc'              => !empty($row['started_at_utc']) ? (string) $row['started_at_utc'] : null,
            'ended_at_utc'                => !empty($row['ended_at_utc']) ? (string) $row['ended_at_utc'] : null,
            'last_heartbeat_utc'          => !empty($row['last_heartbeat_utc']) ? (string) $row['last_heartbeat_utc'] : null,
            'controller_tab_id'           => $controllerTabId,
            'is_controlling_tab'          => $isControllingTab,
            'revision'                    => $revision,
        ];
    }

    /**
     * Derive confirmed elapsed seconds strictly from UTC timestamped intervals (never browser tick counts).
     *
     * @param array<int, mixed> $intervals
     * @return array{confirmed_seconds:int,has_open_interval:bool,open_started_at_utc:?string}
     */
    public function computeIntervalMetrics(
        array $intervals,
        int $plannedDurationSeconds,
        DateTimeImmutable $evalNowUtc,
        bool $ignoreOpenTail = false,
        int $legacyFallbackSeconds = 0
    ): array {
        if (empty($intervals)) {
            $clamped = max(0, min($plannedDurationSeconds, $legacyFallbackSeconds));
            return [
                'confirmed_seconds'   => $clamped,
                'has_open_interval'   => false,
                'open_started_at_utc' => null,
            ];
        }

        $utc = new DateTimeZone('UTC');
        $total = 0;
        $hasOpen = false;
        $openStartStr = null;

        foreach ($intervals as $iv) {
            if (!is_array($iv) || empty($iv['start_utc'])) {
                continue;
            }
            try {
                $sDt = new DateTimeImmutable((string) $iv['start_utc'], $utc);
                if (!empty($iv['end_utc'])) {
                    $eDt = new DateTimeImmutable((string) $iv['end_utc'], $utc);
                    $total += max(0, $eDt->getTimestamp() - $sDt->getTimestamp());
                } else {
                    $hasOpen = true;
                    $openStartStr = $sDt->format('Y-m-d H:i:s');
                    if (!$ignoreOpenTail) {
                        $total += max(0, $evalNowUtc->getTimestamp() - $sDt->getTimestamp());
                    }
                }
            } catch (Throwable $e) {
                continue;
            }
        }

        // Cap open timer-run accumulation at planned duration until explicitly extended
        $confirmed = max(0, min($plannedDurationSeconds, $total));
        return [
            'confirmed_seconds'   => $confirmed,
            'has_open_interval'   => $hasOpen,
            'open_started_at_utc' => $openStartStr,
        ];
    }

    /**
     * Compare session's immutable mission snapshot against live planner state to detect mid-session edits or removal.
     *
     * @param array<string, mixed> $snapshot
     * @param array<string, array<string, mixed>> $missionsById
     * @return array<string, mixed>
     */
    protected function evaluateMissionAlignment(
        string $missionId,
        int $snapshotVersion,
        array $snapshot,
        array $missionsById
    ): array {
        if ($missionId === '') {
            return [
                'state'          => 'standalone',
                'requires_review' => false,
                'explanation'    => 'Standalone Focus Block (no planner task created).',
                'live_mission'   => null,
            ];
        }

        if (!isset($missionsById[$missionId])) {
            return [
                'state'           => 'missing',
                'requires_review' => false,
                'explanation'     => 'The linked mission was removed from Daily Missions. Your recorded session time is preserved.',
                'live_mission'    => null,
            ];
        }

        $live = $missionsById[$missionId];
        $liveVer = max(1, (int) ($live['objective_version'] ?? 1));
        $snapObj = trim((string) ($snapshot['objective'] ?? ''));
        $snapCrit = trim((string) ($snapshot['completion_criterion'] ?? ''));
        $liveObj = trim((string) ($live['objective'] ?? ''));
        $liveCrit = trim((string) ($live['completion_criterion'] ?? ''));

        $versionChanged = ($snapshotVersion > 0 && $liveVer !== $snapshotVersion);
        $textChanged = ($snapObj !== '' && $liveObj !== '' && $snapObj !== $liveObj)
            || ($snapCrit !== '' && $liveCrit !== $snapCrit);

        if ($versionChanged || $textChanged) {
            return [
                'state'             => 'objective_changed',
                'requires_review'   => true,
                'explanation'       => 'This Focus Block was recorded against an earlier objective for this mission. Review the updated mission objective before recording a mission outcome.',
                'snapshot_version'  => $snapshotVersion > 0 ? $snapshotVersion : 1,
                'live_version'      => $liveVer,
                'snapshot_objective' => $snapObj,
                'live_objective'    => $liveObj,
                'live_mission'      => $live,
            ];
        }

        return [
            'state'           => 'matched',
            'requires_review' => false,
            'explanation'     => null,
            'live_mission'    => $live,
        ];
    }

    /**
     * Query recorded study time today, transparent 7-day average, and compact recent session history.
     *
     * @param array<string, array<string, mixed>> $missionsById
     * @return array{summary:array<string,mixed>,recent_sessions:array<int,array<string,mixed>>}
     */
    protected function queryFocusHistoryAndSummaries(
        int $studentId,
        array $missionsById,
        DateTimeZone $tz,
        string $todayDate
    ): array {
        $table = $this->wpdb->prefix . 'cnm_focus_sessions';
        if (!$this->tableExistsChecked($table, 'focus_history')) {
            throw new RuntimeException('Focus sessions table is unavailable.');
        }

        $rows = $this->runCheckedDbCall(
            static fn($db) => $db->get_results($db->prepare(
                "SELECT *
                 FROM {$table}
                 WHERE student_id = %d
                   AND completion_status IN ('completed', 'finished_early')
                 ORDER BY session_id DESC",
                $studentId
            ), ARRAY_A),
            'focus_history_rows_select'
        ) ?: [];

        $todayDt = new DateTimeImmutable($todayDate . ' 00:00:00', $tz);
        $windowStartDate = $todayDt->modify('-6 days')->format('Y-m-d'); // Inclusive 7-day window [today-6d .. today]

        $seen = [];
        $todaySeconds = 0;
        $todayCount = 0;
        $sevenDaySeconds = 0;
        $sevenDaySessions = 0;
        $recent = [];

        foreach ($rows as $r) {
            $sid = (int) ($r['session_id'] ?? 0);
            $suuid = trim((string) ($r['session_uuid'] ?? ''));
            $dedup = $suuid !== '' ? "uuid:{$suuid}" : "id:{$sid}";
            if (isset($seen[$dedup])) {
                continue;
            }
            $seen[$dedup] = true;

            $confirmedSecs = isset($r['confirmed_duration_seconds']) && (int) $r['confirmed_duration_seconds'] > 0
                ? (int) $r['confirmed_duration_seconds']
                : max(0, (int) ($r['duration_seconds'] ?? 0));
            $reportedAdjSecs = max(0, (int) ($r['reported_adjustment_seconds'] ?? 0));

            $dailyAttr = [];
            if (!empty($r['daily_attribution_json'])) {
                $dec = json_decode((string) $r['daily_attribution_json'], true);
                if (is_array($dec)) {
                    $dailyAttr = $dec;
                }
            }

            $sessionPrimaryDate = '';
            if (!empty($r['completed_at_utc']) && $r['completed_at_utc'] !== '0000-00-00 00:00:00') {
                try {
                    $sessionPrimaryDate = (new DateTimeImmutable((string) $r['completed_at_utc'], new DateTimeZone('UTC')))
                        ->setTimezone($tz)
                        ->format('Y-m-d');
                } catch (Throwable $e) {
                    $sessionPrimaryDate = '';
                }
            }
            if ($sessionPrimaryDate === '') {
                $localTs = (!empty($r['completed_at']) && $r['completed_at'] !== '0000-00-00 00:00:00')
                    ? (string) $r['completed_at']
                    : (string) ($r['started_at'] ?? '');
                $sessionPrimaryDate = $localTs !== '' ? substr($localTs, 0, 10) : $todayDate;
            }

            if (!empty($dailyAttr)) {
                $tSecs = max(0, (int) ($dailyAttr[$todayDate] ?? 0));
                if ($tSecs > 0) {
                    $todaySeconds += $tSecs;
                    $todayCount++;
                }
                $wSecs = 0;
                foreach ($dailyAttr as $dKey => $dSecs) {
                    $dStr = (string) $dKey;
                    if ($dStr >= $windowStartDate && $dStr <= $todayDate) {
                        $wSecs += max(0, (int) $dSecs);
                    }
                }
                if ($wSecs > 0) {
                    $sevenDaySeconds += $wSecs;
                    $sevenDaySessions++;
                }
            } else {
                if ($sessionPrimaryDate === $todayDate) {
                    $todaySeconds += $confirmedSecs;
                    $todayCount++;
                }
                if ($sessionPrimaryDate >= $windowStartDate && $sessionPrimaryDate <= $todayDate) {
                    $sevenDaySeconds += $confirmedSecs;
                    $sevenDaySessions++;
                }
            }

            if (count($recent) < 12) {
                $mId = trim((string) ($r['mission_id'] ?? ''));
                $snap = !empty($r['mission_snapshot_json'])
                    ? (json_decode((string) $r['mission_snapshot_json'], true) ?: [])
                    : [];
                $liveMission = ($mId !== '' && isset($missionsById[$mId])) ? $missionsById[$mId] : null;
                $cStatus = strtolower(trim((string) ($r['completion_status'] ?? 'completed')));
                $objText = trim((string) ($r['objective'] ?? ($snap['objective'] ?? 'Focus Block')));
                $objText = preg_replace('/^\[TaskID:[^\]]+\]\s*/i', '', $objText) ?: $objText;
                $subjText = trim((string) ($r['subject_label'] ?? ($snap['subject'] ?? ($liveMission['subject'] ?? 'General')))) ?: 'General';

                $storedRating = $this->readStoredSelfRating($r);

                $recent[] = [
                    'session_id'                  => $sid,
                    'session_uuid'                => $suuid !== '' ? $suuid : null,
                    'date'                        => $sessionPrimaryDate,
                    'objective'                   => $objText,
                    'title'                       => (string) ($snap['title'] ?? $objText),
                    'subject'                     => $subjText,
                    'chapter'                     => (string) ($r['chapter_label'] ?? ($snap['chapter'] ?? '')),
                    'planned_duration_minutes'    => (int) round(max(0, (int) ($r['planned_duration_seconds'] ?? $confirmedSecs)) / 60),
                    'confirmed_duration_seconds'  => $confirmedSecs,
                    'confirmed_duration_minutes'  => (int) round($confirmedSecs / 60),
                    'confirmed_formatted'         => $this->formatSecondsCompact($confirmedSecs),
                    'reported_adjustment_seconds' => $reportedAdjSecs,
                    'reported_adjustment_label'   => $reportedAdjSecs > 0
                        ? ('+' . $this->formatSecondsCompact($reportedAdjSecs) . ' self-reported')
                        : null,
                    'completion_status'           => $cStatus,
                    'outcome_label'               => $cStatus === 'finished_early' ? 'Finished early' : 'Completed',
                    'qualifies_for_rewards'       => $confirmedSecs >= self::MEANINGFUL_STUDY_SECONDS,
                    'xp_earned'                   => max(0, (int) ($r['xp_earned'] ?? 0)),
                    'distraction_count'           => max(0, (int) ($r['distraction_count'] ?? 0)),
                    'reflection'                  => (string) ($r['notes'] ?? ''),
                    'self_rating'                 => $storedRating,
                    'is_rated'                    => $storedRating !== null,
                    'mission_id'                  => $mId !== '' ? $mId : null,
                    'mission_exists_in_plan'      => $mId === '' ? null : ($liveMission !== null),
                    'mission_link_label'          => $mId === ''
                        ? 'Standalone block'
                        : ($liveMission !== null ? 'Linked to Daily Missions' : 'Mission no longer in plan'),
                    'mission_url'                 => ($mId !== '' && $liveMission !== null)
                        ? add_query_arg(['date' => $liveMission['scheduled_date'] ?? $todayDate, 'highlight_task' => $mId], site_url('/dashboard/refocus/daily-missions'))
                        : null,
                    'daily_attribution'           => !empty($dailyAttr) ? $dailyAttr : [$sessionPrimaryDate => $confirmedSecs],
                ];
            }
        }

        $todayMins = (int) round($todaySeconds / 60);
        $avgDailySeconds = (int) round($sevenDaySeconds / 7);
        $avgDailyMins = (int) round($avgDailySeconds / 60);

        return [
            'summary' => [
                'recorded_today' => [
                    'status'         => 'ok',
                    'seconds'        => $todaySeconds,
                    'minutes'        => $todayMins,
                    'formatted'      => $this->formatSecondsCompact($todaySeconds),
                    'sessions_count' => $todayCount,
                    'detail_label'   => 'Timer-recorded time · Pauses excluded',
                ],
                'seven_day_average' => [
                    'status'                => 'ok',
                    'period_days'           => 7,
                    'window_start_date'     => $windowStartDate,
                    'window_end_date'       => $todayDate,
                    'total_period_seconds'  => $sevenDaySeconds,
                    'total_period_minutes'  => (int) round($sevenDaySeconds / 60),
                    'average_daily_seconds' => $avgDailySeconds,
                    'average_daily_minutes' => $avgDailyMins,
                    'formatted'             => $this->formatSecondsCompact($avgDailySeconds) . ' / day',
                    'period_label'          => "7-day average ({$windowStartDate} to {$todayDate}, timer-recorded)",
                    'sessions_count'        => $sevenDaySessions,
                ],
            ],
            'recent_sessions' => $recent,
        ];
    }

    public function formatSecondsCompact(int $seconds): string
    {
        $seconds = max(0, $seconds);
        if ($seconds === 0) {
            return '0 min';
        }
        if ($seconds < 60) {
            return "{$seconds}s";
        }
        $totalMins = (int) floor($seconds / 60);
        $remSecs = $seconds % 60;
        if ($totalMins < 60) {
            return $remSecs > 0 && $totalMins < 10 ? "{$totalMins}m {$remSecs}s" : "{$totalMins} min";
        }
        $hrs = intdiv($totalMins, 60);
        $mins = $totalMins % 60;
        return $mins > 0 ? "{$hrs}h {$mins}m" : "{$hrs}h";
    }

    /**
     * Start a new Focus Block (mission-linked or standalone "Study something else").
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function startSession(int $studentId, array $payload): array
    {
        $actionId = $this->requireNonEmptyGuardField($payload, 'action_id', 'start');
        $tabId = substr($this->requireNonEmptyGuardField($payload, 'tab_id', 'start'), 0, 80);

        $mode = strtolower(trim((string) ($payload['mode'] ?? 'mission')));
        if (!in_array($mode, ['mission', 'standalone'], true)) {
            throw new InvalidArgumentException('Invalid Focus Block mode.');
        }

        $durationMins = (int) ($payload['duration_minutes'] ?? self::DEFAULT_DURATION_MINUTES);
        if ($durationMins < self::MIN_DURATION_MINUTES || $durationMins > self::MAX_DURATION_MINUTES) {
            throw new InvalidArgumentException(
                sprintf('Focus duration must be between %d and %d minutes.', self::MIN_DURATION_MINUTES, self::MAX_DURATION_MINUTES)
            );
        }
        $plannedSecs = $durationMins * 60;
        $nowUtc = $this->resolveNowUtc(isset($payload['now_utc']) ? (string) $payload['now_utc'] : null);
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $nowLocalStr = $nowUtc->setTimezone($tz)->format('Y-m-d H:i:s');
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');

        $lock = $this->acquireFocusLock($studentId);
        try {
            $activeTable = $this->wpdb->prefix . 'cnm_focus_sessions_active';
            $existing = $this->runCheckedDbCall(
                static fn($db) => $db->get_row($db->prepare(
                    "SELECT * FROM {$activeTable} WHERE student_id = %d LIMIT 1",
                    $studentId
                ), ARRAY_A),
                'focus_start_check_existing'
            );

            if (is_array($existing)) {
                $ledger = !empty($existing['action_ledger_json'])
                    ? (json_decode((string) $existing['action_ledger_json'], true) ?: [])
                    : [];
                if (isset($ledger[$actionId]) && ($ledger[$actionId]['op'] ?? '') === 'start') {
                    return [
                        'idempotent_replay' => true,
                        'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
                    ];
                }
                $exState = strtolower((string) ($existing['session_state'] ?? 'active'));
                $code = $exState === 'ended_unsaved' ? 'unsaved_session_exists' : 'active_session_exists';
                $msg = $exState === 'ended_unsaved'
                    ? 'You have a finished Focus Block waiting to be saved. Save it before starting a new session.'
                    : 'A Focus Block is already in progress. Resume or finish it before starting another.';
                throw new FocusSessionConflictException($msg, $code, [], 409);
            }

            $todayDate = $nowUtc->setTimezone($tz)->format('Y-m-d');
            $dmView = $this->missionsService->getDailyMissionsViewModel($studentId, ['selected_date' => $todayDate]);
            [$rawPlannerData] = $this->runCheckedDbCall(
                fn() => $this->planService->getRawPlannerState($studentId),
                'focus_start_planner_read'
            );
            $catalog = $this->buildMissionCatalog($studentId, $dmView, $rawPlannerData, $todayDate, false);

            $missionId = '';
            $missionObjVersion = 0;
            $snapshot = [];
            $subjectLabel = 'General';
            $chapterLabel = '';
            $objective = '';

            if ($mode === 'mission') {
                $missionId = trim((string) ($payload['mission_id'] ?? ($payload['task_id'] ?? '')));
                if ($missionId === '' || !isset($catalog['by_id'][$missionId])) {
                    throw new InvalidArgumentException('Selected mission is no longer in your plan. Choose an existing mission or start a standalone block.');
                }
                $m = $catalog['by_id'][$missionId];
                $missionObjVersion = max(1, (int) ($m['objective_version'] ?? 1));
                $customObj = trim((string) ($payload['objective'] ?? ''));
                $objective = mb_substr($customObj !== '' ? $customObj : (string) $m['objective'], 0, 250);
                $subjectLabel = (string) ($m['subject'] ?? 'General');
                $chapterLabel = (string) ($m['chapter'] ?? '');
                $snapshot = [
                    'captured_at_utc'      => $nowUtcStr,
                    'mission_id'           => $missionId,
                    'objective_version'    => $missionObjVersion,
                    'title'                => (string) ($m['title'] ?? ''),
                    'subject'              => $subjectLabel,
                    'chapter'              => $chapterLabel,
                    'objective'            => (string) ($m['objective'] ?? $objective),
                    'working_objective'    => $objective,
                    'completion_criterion' => (string) ($m['completion_criterion'] ?? ''),
                    'duration_minutes'     => (int) ($m['duration_minutes'] ?? 0),
                    'scheduled_date'       => $m['scheduled_date'] ?? null,
                    'linked_activity'      => $m['linked_activity'] ?? null,
                ];
            } else {
                $objective = mb_substr(trim((string) ($payload['objective'] ?? '')), 0, 250);
                if ($objective === '') {
                    throw new InvalidArgumentException('Enter a study objective for your standalone Focus Block.');
                }
                $subjectLabel = trim((string) ($payload['subject'] ?? 'General')) ?: 'General';
                $chapterLabel = mb_substr(trim((string) ($payload['chapter'] ?? '')), 0, 180);
                $snapshot = [
                    'captured_at_utc'      => $nowUtcStr,
                    'mission_id'           => null,
                    'objective_version'    => 0,
                    'title'                => $objective,
                    'subject'              => $subjectLabel,
                    'chapter'              => $chapterLabel,
                    'objective'            => $objective,
                    'working_objective'    => $objective,
                    'completion_criterion' => '',
                    'duration_minutes'     => $durationMins,
                    'scheduled_date'       => null,
                    'linked_activity'      => null,
                ];
            }

            $sessionUuid = function_exists('wp_generate_uuid4')
                ? wp_generate_uuid4()
                : ('fb_' . bin2hex(random_bytes(12)));
            $intervals = [['start_utc' => $nowUtcStr, 'end_utc' => null]];
            $ledger = [
                $actionId => [
                    'op'       => 'start',
                    'at_utc'   => $nowUtcStr,
                    'revision' => 1,
                    'tab_id'   => $tabId,
                ],
            ];

            $insertData = [
                'student_id'                  => $studentId,
                'active_session_token'        => $sessionUuid,
                'session_uuid'                => $sessionUuid,
                'mission_id'                  => $missionId !== '' ? $missionId : null,
                'subject_id'                  => 0,
                'topic_id'                    => 0,
                'sub_topic_id'                => 0,
                'subject_label'               => $subjectLabel,
                'chapter_label'               => $chapterLabel !== '' ? $chapterLabel : null,
                'planned_duration_seconds'    => $plannedSecs,
                'elapsed_active_seconds'      => 0,
                'paused_seconds'              => 0,
                'pause_count'                 => 0,
                'distraction_count'           => 0,
                'distraction_log_json'        => json_encode([]),
                'session_state'               => 'active',
                'objective'                   => $objective,
                'mission_objective_version'   => $missionObjVersion,
                'mission_snapshot_json'       => json_encode($snapshot),
                'intervals_json'              => json_encode($intervals),
                'uncertain_interval_json'     => null,
                'reported_adjustment_seconds' => 0,
                'uncertain_excluded_seconds'  => 0,
                'controller_tab_id'           => $tabId !== '' ? $tabId : null,
                'ended_at'                    => null,
                'ended_at_utc'                => null,
                'end_reason'                  => null,
                'draft_reflection'            => null,
                'action_ledger_json'          => json_encode($ledger),
                'started_at'                  => $nowLocalStr,
                'started_at_utc'              => $nowUtcStr,
                'last_paused_at'              => null,
                'last_heartbeat_utc'          => $nowUtcStr,
                'last_sync_at'                => $nowLocalStr,
                'student_timezone'            => $tz->getName(),
                'revision'                    => 1,
            ];
            $activeCols = $this->runCheckedDbCall(
                static fn($db) => $db->get_col("SHOW COLUMNS FROM {$activeTable}", 0),
                'focus_active_cols_inspect'
            ) ?: [];
            if (in_array('target_duration', $activeCols, true)) {
                $insertData['target_duration'] = $plannedSecs;
            }
            if (in_array('remaining_seconds', $activeCols, true)) {
                $insertData['remaining_seconds'] = $plannedSecs;
            }
            if (in_array('actual_duration', $activeCols, true)) {
                $insertData['actual_duration'] = 0;
            }

            $this->runCheckedDbCall(
                static fn($db) => $db->insert($activeTable, $insertData),
                'focus_active_insert'
            );

            return [
                'idempotent_replay' => false,
                'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
            ];
        } finally {
            $this->releaseFocusLock($lock);
        }
    }

    /**
     * Require a non-empty scalar string guard field on a Focus Blocks mutation payload.
     *
     * @param array<string, mixed> $payload
     */
    protected function requireNonEmptyGuardField(array $payload, string $key, string $operation): string
    {
        if (!array_key_exists($key, $payload) || !is_scalar($payload[$key]) || is_bool($payload[$key])) {
            throw new InvalidArgumentException("{$key} is required for {$operation}.");
        }
        $val = trim((string) $payload[$key]);
        if ($val === '') {
            throw new InvalidArgumentException("{$key} is required for {$operation}.");
        }
        return $val;
    }

    /**
     * Require a positive integer `expected_revision` guard field on a Focus Blocks mutation payload.
     *
     * @param array<string, mixed> $payload
     */
    protected function requireExpectedRevisionGuard(array $payload, string $operation): int
    {
        if (!array_key_exists('expected_revision', $payload)) {
            throw new InvalidArgumentException("expected_revision is required for {$operation}.");
        }
        $raw = $payload['expected_revision'];
        if ($raw === null || $raw === '' || is_bool($raw) || !is_scalar($raw)) {
            throw new InvalidArgumentException("expected_revision is required for {$operation}.");
        }
        $trimmed = trim((string) $raw);
        if ($trimmed === '' || !is_numeric($trimmed) || (string) (int) $trimmed !== $trimmed) {
            throw new InvalidArgumentException("expected_revision must be a positive integer for {$operation}.");
        }
        $rev = (int) $trimmed;
        if ($rev < 1) {
            throw new InvalidArgumentException("expected_revision must be a positive integer for {$operation}.");
        }
        return $rev;
    }

    /**
     * Load active row under lock and strictly enforce required mutation guards (`session_uuid`, `tab_id`,
     * `expected_revision`, and `action_id` where applicable), two-tab controller check, and action replay.
     *
     * Missing or blank guard fields never bypass protection.
     *
     * @param array<string, mixed> $payload
     * @return array{row:array<string,mixed>,replay:bool,ledger:array<string,mixed>}
     */
    protected function loadAndGuardActiveSession(
        int $studentId,
        array $payload,
        string $operation,
        bool $requireControllerTab = true,
        bool $enforceExpectedRevision = true,
        bool $requireActionId = true
    ): array {
        $actionId = $requireActionId
            ? $this->requireNonEmptyGuardField($payload, 'action_id', $operation)
            : trim((string) ($payload['action_id'] ?? ''));
        $reqUuid = $this->requireNonEmptyGuardField($payload, 'session_uuid', $operation);
        $tabId = substr($this->requireNonEmptyGuardField($payload, 'tab_id', $operation), 0, 80);
        $expRev = $enforceExpectedRevision
            ? $this->requireExpectedRevisionGuard($payload, $operation)
            : 0;

        $activeTable = $this->wpdb->prefix . 'cnm_focus_sessions_active';
        $row = $this->runCheckedDbCall(
            static fn($db) => $db->get_row($db->prepare(
                "SELECT * FROM {$activeTable} WHERE student_id = %d LIMIT 1",
                $studentId
            ), ARRAY_A),
            "focus_{$operation}_load_active"
        );

        if (!is_array($row)) {
            throw new FocusSessionConflictException(
                'No active Focus Block found for this account.',
                'no_active_session',
                [],
                409
            );
        }

        $curUuid = trim((string) ($row['session_uuid'] ?? ($row['active_session_token'] ?? '')));
        if ($curUuid === '' || $reqUuid !== $curUuid) {
            throw new FocusSessionConflictException(
                'This Focus Block token no longer matches the current active session.',
                'session_uuid_mismatch',
                [],
                409
            );
        }

        $ctrlTab = trim((string) ($row['controller_tab_id'] ?? ''));
        if ($requireControllerTab && ($ctrlTab === '' || $tabId !== $ctrlTab)) {
            throw new FocusSessionConflictException(
                'This Focus Block is currently controlled in another open tab. Take control in this tab or refresh state.',
                'controlled_by_other_tab',
                ['controller_tab_id' => $ctrlTab],
                409
            );
        }

        $ledger = !empty($row['action_ledger_json'])
            ? (json_decode((string) $row['action_ledger_json'], true) ?: [])
            : [];
        if (
            $actionId !== ''
            && isset($ledger[$actionId])
            && ($ledger[$actionId]['op'] ?? '') === $operation
            && (empty($ledger[$actionId]['tab_id']) || $ledger[$actionId]['tab_id'] === $tabId)
        ) {
            return ['row' => $row, 'replay' => true, 'ledger' => $ledger];
        }

        if ($enforceExpectedRevision) {
            $curRev = max(1, (int) ($row['revision'] ?? 1));
            if ($expRev !== $curRev) {
                throw new FocusSessionConflictException(
                    'Focus Block state was updated in another request or tab. Refreshed latest session state.',
                    'stale_session_revision',
                    ['expected_revision' => $expRev, 'current_revision' => $curRev],
                    409
                );
            }
        }

        return ['row' => $row, 'replay' => false, 'ledger' => $ledger];
    }

    /**
     * Explicit two-tab takeover: transfers `controller_tab_id` to this tab and increments `revision`.
     * Requires valid `action_id`, `session_uuid`, `tab_id`, and current `expected_revision`.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function claimSessionControl(int $studentId, array $payload): array
    {
        $actionId = $this->requireNonEmptyGuardField($payload, 'action_id', 'claim_control');
        $this->requireNonEmptyGuardField($payload, 'session_uuid', 'claim_control');
        $tabId = substr($this->requireNonEmptyGuardField($payload, 'tab_id', 'claim_control'), 0, 80);
        $this->requireExpectedRevisionGuard($payload, 'claim_control');

        $nowUtc = $this->resolveNowUtc(isset($payload['now_utc']) ? (string) $payload['now_utc'] : null);
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $nowLocalStr = $nowUtc->setTimezone($tz)->format('Y-m-d H:i:s');

        $lock = $this->acquireFocusLock($studentId);
        try {
            $guard = $this->loadAndGuardActiveSession($studentId, $payload, 'claim_control', false, true, true);
            if ($guard['replay']) {
                return [
                    'idempotent_replay' => true,
                    'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
                ];
            }
            $row = $guard['row'];
            $ledger = $guard['ledger'];
            $newRev = max(1, (int) ($row['revision'] ?? 1)) + 1;
            $ledger[$actionId] = ['op' => 'claim_control', 'at_utc' => $nowUtcStr, 'revision' => $newRev, 'tab_id' => $tabId];

            $activeTable = $this->wpdb->prefix . 'cnm_focus_sessions_active';
            $this->runCheckedDbCall(
                static fn($db) => $db->update(
                    $activeTable,
                    [
                        'controller_tab_id'  => $tabId,
                        'last_heartbeat_utc' => $nowUtcStr,
                        'last_sync_at'       => $nowLocalStr,
                        'action_ledger_json' => json_encode($ledger),
                        'revision'           => $newRev,
                    ],
                    ['student_id' => $studentId]
                ),
                'focus_claim_control_update'
            );

            return [
                'idempotent_replay' => false,
                'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
            ];
        } finally {
            $this->releaseFocusLock($lock);
        }
    }

    /**
     * Heartbeat sync: updates `last_heartbeat_utc`, saves optional `draft_reflection`,
     * and records uncertain intervals (device sleep / clock change) without auto-adding uncertain time.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function heartbeatSession(int $studentId, array $payload): array
    {
        $this->requireNonEmptyGuardField($payload, 'session_uuid', 'heartbeat');
        $tabId = substr($this->requireNonEmptyGuardField($payload, 'tab_id', 'heartbeat'), 0, 80);
        $this->requireExpectedRevisionGuard($payload, 'heartbeat');

        $nowUtc = $this->resolveNowUtc(isset($payload['now_utc']) ? (string) $payload['now_utc'] : null);
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $nowLocalStr = $nowUtc->setTimezone($tz)->format('Y-m-d H:i:s');

        $lock = $this->acquireFocusLock($studentId);
        try {
            // Heartbeat strictly checks session_uuid, controller tab, and expected_revision
            $guard = $this->loadAndGuardActiveSession($studentId, $payload, 'heartbeat', true, true, false);
            $row = $guard['row'];
            $activeTable = $this->wpdb->prefix . 'cnm_focus_sessions_active';

            $rawState = strtolower((string) ($row['session_state'] ?? 'active'));
            $plannedSecs = max(60, (int) ($row['planned_duration_seconds'] ?? 5400));
            $intervals = !empty($row['intervals_json'])
                ? (json_decode((string) $row['intervals_json'], true) ?: [])
                : [];
            $uncertain = !empty($row['uncertain_interval_json'])
                ? (json_decode((string) $row['uncertain_interval_json'], true) ?: null)
                : null;

            $clientGapSecs = max(0, (int) ($payload['uncertain_gap_seconds'] ?? 0));
            $clientGapReason = trim((string) ($payload['uncertain_gap_reason'] ?? ''));

            if ($uncertain === null && $rawState === 'active') {
                $detectedGap = 0;
                $gapReason = 'device_sleep';
                $gapStartDt = null;

                if ($clientGapSecs >= 60) {
                    $detectedGap = $clientGapSecs;
                    $gapReason = in_array($clientGapReason, ['device_sleep', 'clock_change', 'unconfirmed_gap'], true)
                        ? $clientGapReason
                        : 'device_sleep';
                    $gapStartDt = $nowUtc->modify("-{$detectedGap} seconds");
                } elseif (!empty($row['last_heartbeat_utc'])) {
                    try {
                        $lastHb = new DateTimeImmutable((string) $row['last_heartbeat_utc'], new DateTimeZone('UTC'));
                        $srvGap = max(0, $nowUtc->getTimestamp() - $lastHb->getTimestamp());
                        if ($srvGap >= self::UNCERTAIN_HEARTBEAT_GAP_SECONDS) {
                            $detectedGap = $srvGap;
                            $gapReason = 'device_sleep';
                            $gapStartDt = $lastHb;
                        }
                    } catch (Throwable $e) {
                        $detectedGap = 0;
                    }
                }

                if ($detectedGap >= 60 && $gapStartDt instanceof DateTimeImmutable) {
                    $intervals = $this->closeOpenIntervalsAt($intervals, $gapStartDt);
                    $preMetrics = $this->computeIntervalMetrics($intervals, $plannedSecs, $gapStartDt, true);
                    if ($preMetrics['confirmed_seconds'] < $plannedSecs) {
                        $reasonLabel = $gapReason === 'clock_change'
                            ? 'System clock change interrupted reliable timing.'
                            : 'Device sleep interrupted reliable timing.';
                        $uncertain = [
                            'id'                       => 'unc_' . bin2hex(random_bytes(6)),
                            'reason'                   => $gapReason,
                            'reason_label'             => $reasonLabel,
                            'started_at_utc'           => $gapStartDt->format('Y-m-d H:i:s'),
                            'detected_at_utc'          => $nowUtcStr,
                            'uncertain_seconds'        => $detectedGap,
                            'confirmed_seconds_before' => $preMetrics['confirmed_seconds'],
                        ];
                        $rawState = 'paused';
                    }
                }
            }

            $metrics = $this->computeIntervalMetrics($intervals, $plannedSecs, $nowUtc, $rawState !== 'active');
            $updates = [
                'session_state'           => $rawState,
                'intervals_json'          => json_encode($intervals),
                'uncertain_interval_json' => $uncertain !== null ? json_encode($uncertain) : null,
                'elapsed_active_seconds'  => $metrics['confirmed_seconds'],
                'last_heartbeat_utc'      => $nowUtcStr,
                'last_sync_at'            => $nowLocalStr,
            ];
            if ($rawState === 'paused' && empty($row['last_paused_at']) && $uncertain !== null) {
                $updates['last_paused_at'] = $nowUtcStr;
            }
            if (array_key_exists('draft_reflection', $payload)) {
                $updates['draft_reflection'] = mb_substr(trim((string) $payload['draft_reflection']), 0, 2000);
            }

            $this->runCheckedDbCall(
                static fn($db) => $db->update($activeTable, $updates, ['student_id' => $studentId]),
                'focus_heartbeat_update'
            );

            return [
                'idempotent_replay' => false,
                'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
            ];
        } finally {
            $this->releaseFocusLock($lock);
        }
    }

    /**
     * Pause active Focus Block (closes current timestamped interval so paused time never accrues).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function pauseSession(int $studentId, array $payload): array
    {
        $actionId = trim((string) ($payload['action_id'] ?? ''));
        if ($actionId === '') {
            throw new InvalidArgumentException('action_id is required to pause a Focus Block.');
        }
        $tabId = substr(trim((string) ($payload['tab_id'] ?? '')), 0, 80);
        $nowUtc = $this->resolveNowUtc(isset($payload['now_utc']) ? (string) $payload['now_utc'] : null);
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $nowLocalStr = $nowUtc->setTimezone($tz)->format('Y-m-d H:i:s');

        $lock = $this->acquireFocusLock($studentId);
        try {
            $guard = $this->loadAndGuardActiveSession($studentId, $payload, 'pause');
            if ($guard['replay']) {
                return [
                    'idempotent_replay' => true,
                    'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
                ];
            }
            $row = $guard['row'];
            $ledger = $guard['ledger'];
            $curState = strtolower((string) ($row['session_state'] ?? 'active'));
            if ($curState === 'ended_unsaved') {
                throw new FocusSessionConflictException('This Focus Block has already ended and is awaiting save.', 'session_already_ended', [], 409);
            }

            $plannedSecs = max(60, (int) ($row['planned_duration_seconds'] ?? 5400));
            $intervals = !empty($row['intervals_json']) ? (json_decode((string) $row['intervals_json'], true) ?: []) : [];
            $intervals = $this->closeOpenIntervalsAt($intervals, $nowUtc, $plannedSecs);
            $metrics = $this->computeIntervalMetrics($intervals, $plannedSecs, $nowUtc, true);

            $newPauseCount = max(0, (int) ($row['pause_count'] ?? 0)) + ($curState === 'active' ? 1 : 0);
            $newRev = max(1, (int) ($row['revision'] ?? 1)) + 1;
            $ledger[$actionId] = ['op' => 'pause', 'at_utc' => $nowUtcStr, 'revision' => $newRev, 'tab_id' => $tabId];

            $activeTable = $this->wpdb->prefix . 'cnm_focus_sessions_active';
            $this->runCheckedDbCall(
                static fn($db) => $db->update(
                    $activeTable,
                    [
                        'session_state'          => 'paused',
                        'intervals_json'         => json_encode($intervals),
                        'elapsed_active_seconds' => $metrics['confirmed_seconds'],
                        'pause_count'            => $newPauseCount,
                        'last_paused_at'         => $curState === 'paused' && !empty($row['last_paused_at']) ? $row['last_paused_at'] : $nowUtcStr,
                        'last_heartbeat_utc'     => $nowUtcStr,
                        'last_sync_at'           => $nowLocalStr,
                        'action_ledger_json'     => json_encode($ledger),
                        'revision'               => $newRev,
                    ],
                    ['student_id' => $studentId]
                ),
                'focus_pause_update'
            );

            return [
                'idempotent_replay' => false,
                'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
            ];
        } finally {
            $this->releaseFocusLock($lock);
        }
    }

    /**
     * Resume paused Focus Block (opens a fresh UTC interval and records accumulated pause duration).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function resumeSession(int $studentId, array $payload): array
    {
        $actionId = trim((string) ($payload['action_id'] ?? ''));
        if ($actionId === '') {
            throw new InvalidArgumentException('action_id is required to resume a Focus Block.');
        }
        $tabId = substr(trim((string) ($payload['tab_id'] ?? '')), 0, 80);
        $nowUtc = $this->resolveNowUtc(isset($payload['now_utc']) ? (string) $payload['now_utc'] : null);
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $nowLocalStr = $nowUtc->setTimezone($tz)->format('Y-m-d H:i:s');

        $lock = $this->acquireFocusLock($studentId);
        try {
            $guard = $this->loadAndGuardActiveSession($studentId, $payload, 'resume');
            if ($guard['replay']) {
                return [
                    'idempotent_replay' => true,
                    'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
                ];
            }
            $row = $guard['row'];
            $ledger = $guard['ledger'];
            $curState = strtolower((string) ($row['session_state'] ?? 'active'));
            if ($curState === 'ended_unsaved') {
                throw new FocusSessionConflictException('This Focus Block has already ended and is awaiting save.', 'session_already_ended', [], 409);
            }
            if (!empty($row['uncertain_interval_json'])) {
                throw new FocusSessionConflictException(
                    'Review the uncertain timing interval before resuming your Focus Block.',
                    'uncertain_interval_pending',
                    [],
                    409
                );
            }

            $pausedSecs = max(0, (int) ($row['paused_seconds'] ?? 0));
            if ($curState === 'paused' && !empty($row['last_paused_at'])) {
                try {
                    $lp = new DateTimeImmutable((string) $row['last_paused_at'], new DateTimeZone('UTC'));
                    $pausedSecs += max(0, $nowUtc->getTimestamp() - $lp->getTimestamp());
                } catch (Throwable $e) {
                    // Preserve paused_seconds
                }
            }

            $intervals = !empty($row['intervals_json']) ? (json_decode((string) $row['intervals_json'], true) ?: []) : [];
            $hasOpen = false;
            foreach ($intervals as $iv) {
                if (is_array($iv) && empty($iv['end_utc'])) {
                    $hasOpen = true;
                    break;
                }
            }
            if (!$hasOpen) {
                $intervals[] = ['start_utc' => $nowUtcStr, 'end_utc' => null];
            }

            $newRev = max(1, (int) ($row['revision'] ?? 1)) + 1;
            $ledger[$actionId] = ['op' => 'resume', 'at_utc' => $nowUtcStr, 'revision' => $newRev, 'tab_id' => $tabId];

            $activeTable = $this->wpdb->prefix . 'cnm_focus_sessions_active';
            $this->runCheckedDbCall(
                static fn($db) => $db->update(
                    $activeTable,
                    [
                        'session_state'      => 'active',
                        'intervals_json'     => json_encode($intervals),
                        'paused_seconds'     => $pausedSecs,
                        'last_paused_at'     => null,
                        'last_heartbeat_utc' => $nowUtcStr,
                        'last_sync_at'       => $nowLocalStr,
                        'action_ledger_json' => json_encode($ledger),
                        'revision'           => $newRev,
                    ],
                    ['student_id' => $studentId]
                ),
                'focus_resume_update'
            );

            return [
                'idempotent_replay' => false,
                'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
            ];
        } finally {
            $this->releaseFocusLock($lock);
        }
    }

    /**
     * Log a distraction (category + optional private note <= 200 chars) WITHOUT pausing the timer.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function logDistraction(int $studentId, array $payload): array
    {
        $actionId = trim((string) ($payload['action_id'] ?? ''));
        if ($actionId === '') {
            throw new InvalidArgumentException('action_id is required to log a distraction.');
        }
        $category = strtolower(trim((string) ($payload['category'] ?? '')));
        if (!isset(self::DISTRACTION_CATEGORIES[$category])) {
            throw new InvalidArgumentException('Select a valid distraction category.');
        }
        $note = mb_substr(trim((string) ($payload['note'] ?? '')), 0, 200);
        $tabId = substr(trim((string) ($payload['tab_id'] ?? '')), 0, 80);
        $nowUtc = $this->resolveNowUtc(isset($payload['now_utc']) ? (string) $payload['now_utc'] : null);
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $nowLocalStr = $nowUtc->setTimezone($tz)->format('Y-m-d H:i:s');

        $lock = $this->acquireFocusLock($studentId);
        try {
            $guard = $this->loadAndGuardActiveSession($studentId, $payload, 'distraction');
            if ($guard['replay']) {
                return [
                    'idempotent_replay' => true,
                    'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
                ];
            }
            $row = $guard['row'];
            $ledger = $guard['ledger'];
            $plannedSecs = max(60, (int) ($row['planned_duration_seconds'] ?? 5400));
            $intervals = !empty($row['intervals_json']) ? (json_decode((string) $row['intervals_json'], true) ?: []) : [];
            $metrics = $this->computeIntervalMetrics($intervals, $plannedSecs, $nowUtc, strtolower((string) ($row['session_state'] ?? 'active')) !== 'active');

            $log = !empty($row['distraction_log_json']) ? (json_decode((string) $row['distraction_log_json'], true) ?: []) : [];
            $log[] = [
                'id'                      => 'dist_' . bin2hex(random_bytes(5)),
                'category'                => $category,
                'label'                   => self::DISTRACTION_CATEGORIES[$category],
                'note'                    => $note,
                'logged_at_utc'           => $nowUtcStr,
                'elapsed_seconds_at_log'  => $metrics['confirmed_seconds'],
            ];

            $newRev = max(1, (int) ($row['revision'] ?? 1)) + 1;
            $ledger[$actionId] = ['op' => 'distraction', 'at_utc' => $nowUtcStr, 'revision' => $newRev, 'tab_id' => $tabId];

            $activeTable = $this->wpdb->prefix . 'cnm_focus_sessions_active';
            $this->runCheckedDbCall(
                static fn($db) => $db->update(
                    $activeTable,
                    [
                        'distraction_count'    => count($log),
                        'distraction_log_json' => json_encode($log),
                        'last_heartbeat_utc'   => $nowUtcStr,
                        'last_sync_at'         => $nowLocalStr,
                        'action_ledger_json'   => json_encode($ledger),
                        'revision'             => $newRev,
                    ],
                    ['student_id' => $studentId]
                ),
                'focus_distraction_update'
            );

            return [
                'idempotent_replay' => false,
                'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
            ];
        } finally {
            $this->releaseFocusLock($lock);
        }
    }

    /**
     * Edit working session objective during an active Focus Block while preserving immutable `mission_snapshot_json`.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateSessionObjective(int $studentId, array $payload): array
    {
        $actionId = $this->requireNonEmptyGuardField($payload, 'action_id', 'objective');
        $objective = mb_substr(trim((string) ($payload['objective'] ?? '')), 0, 250);
        if ($objective === '') {
            throw new InvalidArgumentException('Session objective cannot be empty.');
        }
        $tabId = substr($this->requireNonEmptyGuardField($payload, 'tab_id', 'objective'), 0, 80);
        $nowUtc = $this->resolveNowUtc(isset($payload['now_utc']) ? (string) $payload['now_utc'] : null);
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $nowLocalStr = $nowUtc->setTimezone($tz)->format('Y-m-d H:i:s');

        $lock = $this->acquireFocusLock($studentId);
        try {
            $guard = $this->loadAndGuardActiveSession($studentId, $payload, 'objective');
            if ($guard['replay']) {
                return [
                    'idempotent_replay' => true,
                    'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
                ];
            }
            $row = $guard['row'];
            $ledger = $guard['ledger'];
            $newRev = max(1, (int) ($row['revision'] ?? 1)) + 1;
            $ledger[$actionId] = ['op' => 'objective', 'at_utc' => $nowUtcStr, 'revision' => $newRev, 'tab_id' => $tabId];

            $activeTable = $this->wpdb->prefix . 'cnm_focus_sessions_active';
            $this->runCheckedDbCall(
                static fn($db) => $db->update(
                    $activeTable,
                    [
                        'objective'          => $objective,
                        'last_heartbeat_utc' => $nowUtcStr,
                        'last_sync_at'       => $nowLocalStr,
                        'action_ledger_json' => json_encode($ledger),
                        'revision'           => $newRev,
                    ],
                    ['student_id' => $studentId]
                ),
                'focus_objective_update'
            );

            return [
                'idempotent_replay' => false,
                'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
            ];
        } finally {
            $this->releaseFocusLock($lock);
        }
    }

    /**
     * Resolve an uncertain interval (device sleep / clock change):
     * - `exclude`: discards uncertain seconds (never counted)
     * - `confirm_adjusted`: stores student-reported minutes in `reported_adjustment_seconds`
     *   strictly separate from `confirmed_duration_seconds`.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function resolveUncertainInterval(int $studentId, array $payload): array
    {
        $actionId = trim((string) ($payload['action_id'] ?? ''));
        if ($actionId === '') {
            throw new InvalidArgumentException('action_id is required to resolve an uncertain interval.');
        }
        $decision = strtolower(trim((string) ($payload['decision'] ?? '')));
        if (!in_array($decision, ['exclude', 'confirm_adjusted'], true)) {
            throw new InvalidArgumentException('Decision must be exclude or confirm_adjusted.');
        }
        $resumeAfter = !empty($payload['resume_after']);
        $tabId = substr(trim((string) ($payload['tab_id'] ?? '')), 0, 80);
        $nowUtc = $this->resolveNowUtc(isset($payload['now_utc']) ? (string) $payload['now_utc'] : null);
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $nowLocalStr = $nowUtc->setTimezone($tz)->format('Y-m-d H:i:s');

        $lock = $this->acquireFocusLock($studentId);
        try {
            $guard = $this->loadAndGuardActiveSession($studentId, $payload, 'resolve_uncertain');
            if ($guard['replay']) {
                return [
                    'idempotent_replay' => true,
                    'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
                ];
            }
            $row = $guard['row'];
            $ledger = $guard['ledger'];
            $uncertain = !empty($row['uncertain_interval_json'])
                ? (json_decode((string) $row['uncertain_interval_json'], true) ?: null)
                : null;

            $plannedSecs = max(60, (int) ($row['planned_duration_seconds'] ?? 5400));
            $intervals = !empty($row['intervals_json']) ? (json_decode((string) $row['intervals_json'], true) ?: []) : [];

            $uncSecs = is_array($uncertain) ? max(0, (int) ($uncertain['uncertain_seconds'] ?? 0)) : 0;
            if ($uncSecs <= 0 && !empty($row['last_heartbeat_utc'])) {
                try {
                    $lastHb = new DateTimeImmutable((string) $row['last_heartbeat_utc'], new DateTimeZone('UTC'));
                    $uncSecs = max(0, $nowUtc->getTimestamp() - $lastHb->getTimestamp());
                    $intervals = $this->closeOpenIntervalsAt($intervals, $lastHb, $plannedSecs);
                } catch (Throwable $e) {
                    $uncSecs = 0;
                }
            }

            $reportedAdjSecs = max(0, (int) ($row['reported_adjustment_seconds'] ?? 0));
            $excludedSecs = max(0, (int) ($row['uncertain_excluded_seconds'] ?? 0));

            if ($decision === 'exclude') {
                $excludedSecs += $uncSecs;
            } else {
                $maxMins = max(1, (int) ceil($uncSecs / 60));
                $repMins = (int) ($payload['reported_minutes'] ?? 0);
                if ($repMins < 0 || $repMins > $maxMins) {
                    throw new InvalidArgumentException("Reported manual time must be between 0 and {$maxMins} minutes.");
                }
                $addRepSecs = $repMins * 60;
                $reportedAdjSecs += $addRepSecs;
                $excludedSecs += max(0, $uncSecs - $addRepSecs);
            }

            $nextState = 'paused';
            $lastPausedAt = $row['last_paused_at'] ?: $nowUtcStr;
            if ($resumeAfter && strtolower((string) ($row['session_state'] ?? 'paused')) !== 'ended_unsaved') {
                $intervals = $this->closeOpenIntervalsAt($intervals, $nowUtc, $plannedSecs);
                $intervals[] = ['start_utc' => $nowUtcStr, 'end_utc' => null];
                $nextState = 'active';
                $lastPausedAt = null;
            }

            $newRev = max(1, (int) ($row['revision'] ?? 1)) + 1;
            $ledger[$actionId] = ['op' => 'resolve_uncertain', 'at_utc' => $nowUtcStr, 'revision' => $newRev, 'tab_id' => $tabId];

            $activeTable = $this->wpdb->prefix . 'cnm_focus_sessions_active';
            $this->runCheckedDbCall(
                static fn($db) => $db->update(
                    $activeTable,
                    [
                        'session_state'               => $nextState,
                        'intervals_json'              => json_encode($intervals),
                        'uncertain_interval_json'     => null,
                        'reported_adjustment_seconds' => $reportedAdjSecs,
                        'uncertain_excluded_seconds'  => $excludedSecs,
                        'last_paused_at'              => $lastPausedAt,
                        'last_heartbeat_utc'          => $nowUtcStr,
                        'last_sync_at'                => $nowLocalStr,
                        'action_ledger_json'          => json_encode($ledger),
                        'revision'                    => $newRev,
                    ],
                    ['student_id' => $studentId]
                ),
                'focus_resolve_uncertain_update'
            );

            return [
                'idempotent_replay' => false,
                'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
            ];
        } finally {
            $this->releaseFocusLock($lock);
        }
    }

    /**
     * Extend planned duration (`Continue studying +15 min / +30 min / Custom`) and resume active interval.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function extendSession(int $studentId, array $payload): array
    {
        $actionId = trim((string) ($payload['action_id'] ?? ''));
        if ($actionId === '') {
            throw new InvalidArgumentException('action_id is required to extend a Focus Block.');
        }
        $extraMins = (int) ($payload['extra_minutes'] ?? 15);
        if ($extraMins < 1 || $extraMins > 180) {
            throw new InvalidArgumentException('Extension must be between 1 and 180 minutes.');
        }
        $tabId = substr(trim((string) ($payload['tab_id'] ?? '')), 0, 80);
        $nowUtc = $this->resolveNowUtc(isset($payload['now_utc']) ? (string) $payload['now_utc'] : null);
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $nowLocalStr = $nowUtc->setTimezone($tz)->format('Y-m-d H:i:s');

        $lock = $this->acquireFocusLock($studentId);
        try {
            $guard = $this->loadAndGuardActiveSession($studentId, $payload, 'extend');
            if ($guard['replay']) {
                return [
                    'idempotent_replay' => true,
                    'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
                ];
            }
            $row = $guard['row'];
            $ledger = $guard['ledger'];
            $oldPlanned = max(60, (int) ($row['planned_duration_seconds'] ?? 5400));
            $newPlanned = min(self::MAX_DURATION_MINUTES * 60, $oldPlanned + ($extraMins * 60));

            $intervals = !empty($row['intervals_json']) ? (json_decode((string) $row['intervals_json'], true) ?: []) : [];
            $intervals = $this->closeOpenIntervalsAt($intervals, $nowUtc, $oldPlanned);
            $intervals[] = ['start_utc' => $nowUtcStr, 'end_utc' => null];

            $newRev = max(1, (int) ($row['revision'] ?? 1)) + 1;
            $ledger[$actionId] = ['op' => 'extend', 'at_utc' => $nowUtcStr, 'revision' => $newRev, 'tab_id' => $tabId];

            $activeTable = $this->wpdb->prefix . 'cnm_focus_sessions_active';
            $this->runCheckedDbCall(
                static fn($db) => $db->update(
                    $activeTable,
                    [
                        'planned_duration_seconds' => $newPlanned,
                        'session_state'            => 'active',
                        'ended_at'                 => null,
                        'ended_at_utc'             => null,
                        'end_reason'               => null,
                        'intervals_json'           => json_encode($intervals),
                        'last_paused_at'           => null,
                        'last_heartbeat_utc'       => $nowUtcStr,
                        'last_sync_at'             => $nowLocalStr,
                        'action_ledger_json'       => json_encode($ledger),
                        'revision'                 => $newRev,
                    ],
                    ['student_id' => $studentId]
                ),
                'focus_extend_update'
            );

            return [
                'idempotent_replay' => false,
                'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
            ];
        } finally {
            $this->releaseFocusLock($lock);
        }
    }

    /**
     * Finish active/paused Focus Block (`timer_ended` or `finished_early`) into `ended_unsaved`,
     * freezing confirmed study duration permanently before final save.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function finishSession(int $studentId, array $payload): array
    {
        $actionId = trim((string) ($payload['action_id'] ?? ''));
        if ($actionId === '') {
            throw new InvalidArgumentException('action_id is required to finish a Focus Block.');
        }
        $reqReason = strtolower(trim((string) ($payload['reason'] ?? '')));
        $tabId = substr(trim((string) ($payload['tab_id'] ?? '')), 0, 80);
        $nowUtc = $this->resolveNowUtc(isset($payload['now_utc']) ? (string) $payload['now_utc'] : null);
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $nowLocalStr = $nowUtc->setTimezone($tz)->format('Y-m-d H:i:s');

        $lock = $this->acquireFocusLock($studentId);
        try {
            $guard = $this->loadAndGuardActiveSession($studentId, $payload, 'finish');
            if ($guard['replay']) {
                return [
                    'idempotent_replay' => true,
                    'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
                ];
            }
            $row = $guard['row'];
            $ledger = $guard['ledger'];
            $curState = strtolower((string) ($row['session_state'] ?? 'active'));

            if ($curState === 'ended_unsaved') {
                return [
                    'idempotent_replay' => true,
                    'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
                ];
            }

            $plannedSecs = max(60, (int) ($row['planned_duration_seconds'] ?? 5400));
            $intervals = !empty($row['intervals_json']) ? (json_decode((string) $row['intervals_json'], true) ?: []) : [];

            // If an uncertain interval was pending when student clicked Finish, freeze at uncertain start (never auto-adding uncertain gap)
            $closeAt = $nowUtc;
            if (!empty($row['uncertain_interval_json'])) {
                $unc = json_decode((string) $row['uncertain_interval_json'], true);
                if (is_array($unc) && !empty($unc['started_at_utc'])) {
                    try {
                        $closeAt = new DateTimeImmutable((string) $unc['started_at_utc'], new DateTimeZone('UTC'));
                    } catch (Throwable $e) {
                        $closeAt = $nowUtc;
                    }
                }
            }
            if ($curState !== 'paused') {
                $intervals = $this->closeOpenIntervalsAt($intervals, $closeAt, $plannedSecs);
            } else {
                $intervals = $this->closeOpenIntervalsAt($intervals, $closeAt, $plannedSecs);
            }

            $metrics = $this->computeIntervalMetrics($intervals, $plannedSecs, $closeAt, true);
            $confirmedSecs = $metrics['confirmed_seconds'];

            $pausedSecs = max(0, (int) ($row['paused_seconds'] ?? 0));
            if ($curState === 'paused' && !empty($row['last_paused_at'])) {
                try {
                    $lp = new DateTimeImmutable((string) $row['last_paused_at'], new DateTimeZone('UTC'));
                    $pausedSecs += max(0, $nowUtc->getTimestamp() - $lp->getTimestamp());
                } catch (Throwable $e) {
                    // Keep paused_seconds
                }
            }

            $endReason = ($confirmedSecs >= $plannedSecs || $reqReason === 'timer_ended')
                ? ($confirmedSecs >= $plannedSecs ? 'timer_ended' : 'finished_early')
                : 'finished_early';

            $newRev = max(1, (int) ($row['revision'] ?? 1)) + 1;
            $ledger[$actionId] = ['op' => 'finish', 'at_utc' => $nowUtcStr, 'revision' => $newRev, 'tab_id' => $tabId];

            $updates = [
                'session_state'          => 'ended_unsaved',
                'end_reason'             => $endReason,
                'ended_at'               => $nowLocalStr,
                'ended_at_utc'           => $nowUtcStr,
                'intervals_json'         => json_encode($intervals),
                'elapsed_active_seconds' => $confirmedSecs,
                'paused_seconds'         => $pausedSecs,
                'last_paused_at'         => null,
                'last_heartbeat_utc'     => $nowUtcStr,
                'last_sync_at'           => $nowLocalStr,
                'action_ledger_json'     => json_encode($ledger),
                'revision'               => $newRev,
            ];
            if (array_key_exists('draft_reflection', $payload)) {
                $updates['draft_reflection'] = mb_substr(trim((string) $payload['draft_reflection']), 0, 2000);
            }

            $activeTable = $this->wpdb->prefix . 'cnm_focus_sessions_active';
            $this->runCheckedDbCall(
                static fn($db) => $db->update($activeTable, $updates, ['student_id' => $studentId]),
                'focus_finish_update'
            );

            return [
                'idempotent_replay' => false,
                'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
            ];
        } finally {
            $this->releaseFocusLock($lock);
        }
    }

    /**
     * Save final session record to `wp_cnm_focus_sessions`, clear active row, and apply exact-once
     * XP / Win Vault / Streak side-effects (without auto-completing the linked mission).
     *
     * Handles lost-response retries:
     * - Unchanged retry with same `action_id` / `session_uuid`: returns HTTP 200 `idempotent_replay = true`
     * - Modified draft retry after commit: throws HTTP 409 `final_save_already_committed_modified_draft`
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function saveSession(int $studentId, array $payload): array
    {
        $actionId = $this->requireNonEmptyGuardField($payload, 'action_id', 'save');
        $reqUuid = $this->requireNonEmptyGuardField($payload, 'session_uuid', 'save');
        $tabId = substr($this->requireNonEmptyGuardField($payload, 'tab_id', 'save'), 0, 80);
        $this->requireExpectedRevisionGuard($payload, 'save');
        $selfRating = $this->normalizeOptionalSelfRating($payload);

        $reflection = mb_substr(trim((string) ($payload['reflection'] ?? ($payload['notes'] ?? ''))), 0, 2000);
        $nowUtc = $this->resolveNowUtc(isset($payload['now_utc']) ? (string) $payload['now_utc'] : null);
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');
        $tz = $this->planService->resolveStudentTimezone($studentId);
        $nowLocalStr = $nowUtc->setTimezone($tz)->format('Y-m-d H:i:s');

        FocusSessionRepository::ensureFocusSessionTablesSchema($this->wpdb);
        $sessionsTable = $this->wpdb->prefix . 'cnm_focus_sessions';
        $activeTable = $this->wpdb->prefix . 'cnm_focus_sessions_active';

        $committedRow = null;
        $idempotentReplay = false;

        $lock = $this->acquireFocusLock($studentId);
        try {
            // 1. Check whether this final save already committed (lost-response retry check)
            $existingCommitted = $this->runCheckedDbCall(
                static fn($db) => $db->get_row($db->prepare(
                    "SELECT * FROM {$sessionsTable}
                     WHERE student_id = %d
                       AND (finalize_action_id = %s OR session_uuid = %s)
                     ORDER BY session_id DESC
                     LIMIT 1",
                    $studentId,
                    $actionId,
                    $reqUuid
                ), ARRAY_A),
                'focus_save_check_committed'
            );

            if (is_array($existingCommitted)) {
                $commUuid = trim((string) ($existingCommitted['session_uuid'] ?? ''));
                if ($commUuid !== '' && $commUuid !== $reqUuid) {
                    throw new FocusSessionConflictException(
                        'This Focus Block token does not match the committed session record.',
                        'session_uuid_mismatch',
                        [],
                        409
                    );
                }
                if ($commUuid === '') {
                    $commUuid = $reqUuid;
                }
                $candidateHash = $this->computeFinalizePayloadHash($commUuid, $reflection);
                $storedHash = trim((string) ($existingCommitted['finalize_payload_hash'] ?? ''));

                if ($storedHash !== '' && $storedHash !== $candidateHash) {
                    $receipt = $this->buildSavedSessionReceipt($studentId, $existingCommitted, $tz, $nowUtc);
                    throw new FocusSessionConflictException(
                        'Your Focus Block was already saved before the connection dropped, and your reflection draft changed afterwards. Confirm to update your saved reflection without duplicating study time or rewards.',
                        'final_save_already_committed_modified_draft',
                        ['committed_session' => $receipt],
                        409
                    );
                }

                // Clean up lingering active row if identical session_uuid remained
                if ($commUuid !== '') {
                    $this->runCheckedDbCall(
                        static fn($db) => $db->query($db->prepare(
                            "DELETE FROM {$activeTable} WHERE student_id = %d AND (session_uuid = %s OR active_session_token = %s)",
                            $studentId,
                            $commUuid,
                            $commUuid
                        )),
                        'focus_save_cleanup_lingering_active'
                    );
                }
                $committedRow = $existingCommitted;
                $idempotentReplay = true;
            } else {
                // 2. Load active session and enforce two-tab controller & expected_revision guards
                $guard = $this->loadAndGuardActiveSession($studentId, $payload, 'save');
                $row = $guard['row'];

                $sessionUuid = trim((string) ($row['session_uuid'] ?? ($row['active_session_token'] ?? '')));
                if ($sessionUuid === '') {
                    $sessionUuid = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : ('fb_' . bin2hex(random_bytes(12)));
                }

                $curState = strtolower((string) ($row['session_state'] ?? 'active'));
                $plannedSecs = max(60, (int) ($row['planned_duration_seconds'] ?? 5400));
                $intervals = !empty($row['intervals_json']) ? (json_decode((string) $row['intervals_json'], true) ?: []) : [];

                $closeAt = $nowUtc;
                if ($curState === 'ended_unsaved' && !empty($row['ended_at_utc'])) {
                    try {
                        $closeAt = new DateTimeImmutable((string) $row['ended_at_utc'], new DateTimeZone('UTC'));
                    } catch (Throwable $e) {
                        $closeAt = $nowUtc;
                    }
                } elseif (!empty($row['uncertain_interval_json'])) {
                    $unc = json_decode((string) $row['uncertain_interval_json'], true);
                    if (is_array($unc) && !empty($unc['started_at_utc'])) {
                        try {
                            $closeAt = new DateTimeImmutable((string) $unc['started_at_utc'], new DateTimeZone('UTC'));
                        } catch (Throwable $e) {
                            $closeAt = $nowUtc;
                        }
                    }
                }

                $intervals = $this->closeOpenIntervalsAt($intervals, $closeAt, $plannedSecs);
                $metrics = $this->computeIntervalMetrics($intervals, $plannedSecs, $closeAt, true, (int) ($row['elapsed_active_seconds'] ?? 0));
                $confirmedSecs = $metrics['confirmed_seconds'];

                $pausedSecs = max(0, (int) ($row['paused_seconds'] ?? 0));
                if ($curState === 'paused' && !empty($row['last_paused_at'])) {
                    try {
                        $lp = new DateTimeImmutable((string) $row['last_paused_at'], new DateTimeZone('UTC'));
                        $pausedSecs += max(0, $closeAt->getTimestamp() - $lp->getTimestamp());
                    } catch (Throwable $e) {
                        // Keep paused_seconds
                    }
                }

                $endReason = trim((string) ($row['end_reason'] ?? ''));
                if ($endReason === '') {
                    $endReason = $confirmedSecs >= $plannedSecs ? 'timer_ended' : 'finished_early';
                }
                $completionStatus = ($endReason === 'finished_early' && $confirmedSecs < $plannedSecs)
                    ? 'finished_early'
                    : 'completed';
                $completionLevel = $completionStatus === 'completed' ? 'fully' : 'partially';

                if ($reflection === '' && !empty($row['draft_reflection'])) {
                    $reflection = mb_substr(trim((string) $row['draft_reflection']), 0, 2000);
                }

                $dailyAttribution = $this->computeDailyAttribution($intervals, $confirmedSecs, $tz, $closeAt);
                $qualifies = $confirmedSecs >= self::MEANINGFUL_STUDY_SECONDS;
                $xpAmount = $qualifies ? XPPolicy::FOCUS_SESSION : 0;
                $totalWallSecs = max(1, $confirmedSecs + $pausedSecs);
                $focusRatio = round(min(1.0, $confirmedSecs / $totalWallSecs), 2);
                $payloadHash = $this->computeFinalizePayloadHash($sessionUuid, $reflection);

                $completedUtcStr = $closeAt->format('Y-m-d H:i:s');
                $completedLocalStr = $closeAt->setTimezone($tz)->format('Y-m-d H:i:s');
                $startedUtcStr = !empty($row['started_at_utc']) ? (string) $row['started_at_utc'] : $nowUtcStr;
                $startedLocalStr = !empty($row['started_at']) ? (string) $row['started_at'] : $nowLocalStr;

                $insertSession = [
                    'session_uuid'                => $sessionUuid,
                    'student_id'                  => $studentId,
                    'mission_id'                  => !empty($row['mission_id']) ? (string) $row['mission_id'] : null,
                    'subject_id'                  => (int) ($row['subject_id'] ?? 0),
                    'topic_id'                    => (int) ($row['topic_id'] ?? 0),
                    'sub_topic_id'                => (int) ($row['sub_topic_id'] ?? 0),
                    'subject_label'               => !empty($row['subject_label']) ? (string) $row['subject_label'] : 'General',
                    'chapter_label'               => !empty($row['chapter_label']) ? (string) $row['chapter_label'] : null,
                    'planned_duration_seconds'    => $plannedSecs,
                    'duration_seconds'            => $confirmedSecs,
                    'confirmed_duration_seconds'  => $confirmedSecs,
                    'reported_adjustment_seconds' => max(0, (int) ($row['reported_adjustment_seconds'] ?? 0)),
                    'uncertain_excluded_seconds'  => max(0, (int) ($row['uncertain_excluded_seconds'] ?? 0)),
                    'paused_seconds'              => $pausedSecs,
                    'pause_count'                 => max(0, (int) ($row['pause_count'] ?? 0)),
                    'distraction_count'           => max(0, (int) ($row['distraction_count'] ?? 0)),
                    'distraction_log_json'        => $row['distraction_log_json'] ?? json_encode([]),
                    'completion_status'           => $completionStatus,
                    'completion_level'            => $completionLevel,
                    'objective'                   => !empty($row['objective']) ? (string) $row['objective'] : 'Focus Block',
                    'mission_objective_version'   => max(0, (int) ($row['mission_objective_version'] ?? 0)),
                    'mission_snapshot_json'       => $row['mission_snapshot_json'] ?? null,
                    'intervals_json'              => json_encode($intervals),
                    'daily_attribution_json'      => json_encode($dailyAttribution),
                    'finalize_action_id'          => $actionId,
                    'finalize_payload_hash'       => $payloadHash,
                    'questions_attempted'         => 0,
                    'questions_solved'            => 0,
                    'notes'                       => $reflection,
                    'xp_earned'                   => $xpAmount,
                    'started_at'                  => $startedLocalStr,
                    'started_at_utc'              => $startedUtcStr,
                    'completed_at'                => $completedLocalStr,
                    'completed_at_utc'            => $completedUtcStr,
                    'student_timezone'            => $tz->getName(),
                ];
                if ($selfRating !== null) {
                    $insertSession['self_rating'] = $selfRating;
                }
                $sessCols = $this->runCheckedDbCall(
                    static fn($db) => $db->get_col("SHOW COLUMNS FROM {$sessionsTable}", 0),
                    'focus_sessions_cols_inspect'
                ) ?: [];
                if (in_array('focus_ratio', $sessCols, true)) {
                    $insertSession['focus_ratio'] = $focusRatio;
                }

                $this->runCheckedDbCall(
                    static fn($db) => $db->insert($sessionsTable, $insertSession),
                    'focus_sessions_insert'
                );
                $newSessionId = (int) $this->wpdb->insert_id;

                $this->runCheckedDbCall(
                    static fn($db) => $db->delete($activeTable, ['student_id' => $studentId]),
                    'focus_active_delete_on_save'
                );

                $committedRow = $this->runCheckedDbCall(
                    static fn($db) => $db->get_row($db->prepare(
                        "SELECT * FROM {$sessionsTable} WHERE session_id = %d LIMIT 1",
                        $newSessionId
                    ), ARRAY_A),
                    'focus_sessions_reload_saved'
                );
            }
        } finally {
            // Release focus lock BEFORE XPService::awardXP so MySQL advisory locks never nest
            $this->releaseFocusLock($lock);
        }

        if (!is_array($committedRow)) {
            throw new RuntimeException('Failed to read committed Focus Block session after save.');
        }

        $effects = $this->applySavedSessionSideEffects($studentId, $committedRow);
        $receipt = $this->buildSavedSessionReceipt($studentId, $committedRow, $tz, $nowUtc, $effects);

        return [
            'idempotent_replay' => $idempotentReplay,
            'saved_session'     => $receipt,
            'focus_view'        => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
        ];
    }

    /**
     * Explicit reconciliation when a student modified their reflection after a lost final-save response (409).
     * Updates ONLY reflection (`notes`) and `finalize_payload_hash` on the committed session without
     * re-awarding minutes, XP, or Win Vault entries.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function reconcileSavedSessionDraft(int $studentId, array $payload): array
    {
        $this->requireNonEmptyGuardField($payload, 'action_id', 'reconcile_draft');
        $sessionUuid = $this->requireNonEmptyGuardField($payload, 'session_uuid', 'reconcile_draft');
        $tabId = substr($this->requireNonEmptyGuardField($payload, 'tab_id', 'reconcile_draft'), 0, 80);
        $sessionId = (int) ($payload['session_id'] ?? 0);

        $reflection = mb_substr(trim((string) ($payload['reflection'] ?? '')), 0, 2000);
        $nowUtc = $this->resolveNowUtc(isset($payload['now_utc']) ? (string) $payload['now_utc'] : null);
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');
        $tz = $this->planService->resolveStudentTimezone($studentId);

        $sessionsTable = $this->wpdb->prefix . 'cnm_focus_sessions';
        $lock = $this->acquireFocusLock($studentId);
        try {
            $row = $this->runCheckedDbCall(
                static fn($db) => $db->get_row($db->prepare(
                    "SELECT * FROM {$sessionsTable} WHERE student_id = %d AND session_uuid = %s ORDER BY session_id DESC LIMIT 1",
                    $studentId,
                    $sessionUuid
                ), ARRAY_A),
                'focus_reconcile_load_committed'
            );

            if (!is_array($row)) {
                throw new FocusSessionConflictException('Saved Focus Block record was not found.', 'saved_session_not_found', [], 409);
            }
            if ($sessionId > 0 && (int) ($row['session_id'] ?? 0) !== $sessionId) {
                throw new FocusSessionConflictException(
                    'This Focus Block token does not match the committed session record.',
                    'session_uuid_mismatch',
                    [],
                    409
                );
            }

            $commUuid = (string) ($row['session_uuid'] ?? $sessionUuid);
            $newHash = $this->computeFinalizePayloadHash($commUuid, $reflection);

            $this->runCheckedDbCall(
                static fn($db) => $db->update(
                    $sessionsTable,
                    [
                        'notes'                 => $reflection,
                        'finalize_payload_hash' => $newHash,
                    ],
                    ['session_id' => (int) $row['session_id'], 'student_id' => $studentId]
                ),
                'focus_reconcile_update_notes'
            );
        } finally {
            $this->releaseFocusLock($lock);
        }

        $row['notes'] = $reflection;
        $row['finalize_payload_hash'] = $newHash;
        $receipt = $this->buildSavedSessionReceipt($studentId, $row, $tz, $nowUtc);

        return [
            'reconciled'    => true,
            'saved_session' => $receipt,
            'focus_view'    => $this->getFocusBlocksViewModel($studentId, ['tab_id' => $tabId, 'now_utc' => $nowUtcStr]),
        ];
    }

    /**
     * Apply exact-once XP, Win Vault, and Streak side-effects for a saved session (`>= 1500s` confirmed).
     *
     * @param array<string, mixed> $committedRow
     * @return array<string, mixed>
     */
    protected function applySavedSessionSideEffects(int $studentId, array $committedRow): array
    {
        $sessionId = (int) ($committedRow['session_id'] ?? 0);
        $sessionUuid = trim((string) ($committedRow['session_uuid'] ?? ''));
        $confirmedSecs = isset($committedRow['confirmed_duration_seconds'])
            ? (int) $committedRow['confirmed_duration_seconds']
            : (int) ($committedRow['duration_seconds'] ?? 0);
        $qualifies = ($sessionId > 0 && $confirmedSecs >= self::MEANINGFUL_STUDY_SECONDS);

        $xpAwardedNow = false;
        $winRecordedNow = false;

        if ($qualifies) {
            $xpSvc = new XPService();
            $xpAwardedNow = $xpSvc->awardXP(
                $studentId,
                XPPolicy::FOCUS_SESSION,
                'focus_block',
                'focus_session_' . $sessionId
            );

            $durMins = max(25, (int) round($confirmedSecs / 60));
            $objLabel = trim((string) ($committedRow['objective'] ?? 'Focused deep work session'));
            $winRes = DashboardController::recordWinEvent($studentId, [
                'source_tool'        => 'focus_block',
                'source_event'       => 'focus_block_completed',
                'event_key'          => "focus_block_session_{$studentId}_{$sessionId}",
                'legacy_keys'        => array_values(array_filter([
                    "focus_block_session_{$sessionId}",
                    "focus_block_{$sessionId}",
                    $sessionUuid !== '' ? "focus_block_{$studentId}_{$sessionUuid}" : null,
                ])),
                'win_type'           => 'deep_work',
                'title'              => "{$durMins}-Minute Focus Block Saved",
                'description'        => $objLabel,
                'category'           => 'FOCUS',
                'metric_value'       => "{$durMins}m",
                'xp_earned'          => XPPolicy::FOCUS_SESSION,
                'evidence_reference' => "focus_session:{$sessionId}:{$sessionUuid}",
                'metadata'           => [
                    'session_id'                 => $sessionId,
                    'session_uuid'               => $sessionUuid,
                    'mission_id'                 => $committedRow['mission_id'] ?? null,
                    'confirmed_duration_seconds' => $confirmedSecs,
                    'completion_status'          => $committedRow['completion_status'] ?? 'completed',
                ],
                'created_at'         => $committedRow['completed_at'] ?? null,
            ]);
            $winRecordedNow = !empty($winRes['success']) && empty($winRes['duplicate']);
        }

        try {
            $missionSvc = new MissionService($this->wpdb);
            $missionSvc->getStreakSummary($studentId, true);
        } catch (Throwable $e) {
            // Non-fatal streak cache sync; read path evaluates checked streak state directly
        }

        if (class_exists(DashboardAggregatorService::class) && method_exists(DashboardAggregatorService::class, 'invalidateStudentSnapshot')) {
            try {
                DashboardAggregatorService::invalidateStudentSnapshot($studentId);
            } catch (Throwable $e) {
                // Non-fatal cache invalidation
            }
        }

        return [
            'qualifies_for_rewards' => $qualifies,
            'xp_amount'             => $qualifies ? XPPolicy::FOCUS_SESSION : 0,
            'xp_awarded_now'        => $xpAwardedNow,
            'win_recorded_now'      => $winRecordedNow,
        ];
    }

    /**
     * Build post-save receipt including live mission alignment (`matched`, `objective_changed`, `missing`, `standalone`).
     *
     * @param array<string, mixed> $committedRow
     * @param array<string, mixed> $effects
     * @return array<string, mixed>
     */
    protected function buildSavedSessionReceipt(
        int $studentId,
        array $committedRow,
        DateTimeZone $tz,
        DateTimeImmutable $nowUtc,
        array $effects = []
    ): array {
        $todayDate = $nowUtc->setTimezone($tz)->format('Y-m-d');
        $dmView = $this->missionsService->getDailyMissionsViewModel($studentId, ['selected_date' => $todayDate]);
        [$rawPlannerData, $plannerRevision] = $this->runCheckedDbCall(
            fn() => $this->planService->getRawPlannerState($studentId),
            'focus_receipt_planner_read'
        );
        $catalog = $this->buildMissionCatalog($studentId, $dmView, $rawPlannerData, $todayDate, false);

        $missionId = trim((string) ($committedRow['mission_id'] ?? ''));
        $snapVer = (int) ($committedRow['mission_objective_version'] ?? 0);
        $snapshot = !empty($committedRow['mission_snapshot_json'])
            ? (json_decode((string) $committedRow['mission_snapshot_json'], true) ?: [])
            : [];
        $alignment = $this->evaluateMissionAlignment($missionId, $snapVer, $snapshot, $catalog['by_id']);

        $confirmedSecs = isset($committedRow['confirmed_duration_seconds'])
            ? (int) $committedRow['confirmed_duration_seconds']
            : (int) ($committedRow['duration_seconds'] ?? 0);
        $reportedAdjSecs = max(0, (int) ($committedRow['reported_adjustment_seconds'] ?? 0));
        $plannedSecs = max(60, (int) ($committedRow['planned_duration_seconds'] ?? $confirmedSecs));
        $qualifies = $confirmedSecs >= self::MEANINGFUL_STUDY_SECONDS;
        $dailyAttr = !empty($committedRow['daily_attribution_json'])
            ? (json_decode((string) $committedRow['daily_attribution_json'], true) ?: [])
            : [];
        $storedRating = $this->readStoredSelfRating($committedRow);

        return [
            'session_id'                  => (int) ($committedRow['session_id'] ?? 0),
            'session_uuid'                => (string) ($committedRow['session_uuid'] ?? ''),
            'mission_id'                  => $missionId !== '' ? $missionId : null,
            'mission_objective_version'   => $snapVer,
            'mission_alignment'           => $alignment,
            'planner_revision'            => $plannerRevision,
            'capacity_days'               => $dmView['day_capacity_options'] ?? ($dmView['capacity_days'] ?? []),
            'title'                       => (string) ($snapshot['title'] ?? ($committedRow['objective'] ?? 'Focus Block')),
            'objective'                   => (string) ($committedRow['objective'] ?? ''),
            'subject'                     => (string) ($committedRow['subject_label'] ?? ($snapshot['subject'] ?? 'General')),
            'chapter'                     => (string) ($committedRow['chapter_label'] ?? ($snapshot['chapter'] ?? '')),
            'completion_status'           => (string) ($committedRow['completion_status'] ?? 'completed'),
            'outcome_label'               => (($committedRow['completion_status'] ?? '') === 'finished_early') ? 'Finished early' : 'Saved session',
            'planned_duration_seconds'    => $plannedSecs,
            'planned_duration_minutes'    => (int) round($plannedSecs / 60),
            'confirmed_duration_seconds'  => $confirmedSecs,
            'confirmed_duration_minutes'  => (int) round($confirmedSecs / 60),
            'confirmed_formatted'         => $this->formatSecondsCompact($confirmedSecs),
            'reported_adjustment_seconds' => $reportedAdjSecs,
            'reported_adjustment_label'   => $reportedAdjSecs > 0
                ? ('+' . $this->formatSecondsCompact($reportedAdjSecs) . ' self-reported (kept separate from timer-recorded study)')
                : null,
            'distraction_count'           => max(0, (int) ($committedRow['distraction_count'] ?? 0)),
            'reflection'                  => (string) ($committedRow['notes'] ?? ''),
            'self_rating'                 => $storedRating,
            'is_rated'                    => $storedRating !== null,
            'qualifies_for_rewards'       => $qualifies,
            'xp_earned'                   => $qualifies ? XPPolicy::FOCUS_SESSION : 0,
            'daily_attribution'           => $dailyAttr,
            'study_date'                  => $todayDate,
            'effects'                     => $effects,
        ];
    }

    /**
     * Close any open interval in `$intervals` at `$closeUtc`, optionally clamping total confirmed duration at `$maxPlannedSeconds`.
     *
     * @param array<int, mixed> $intervals
     * @return array<int, array{start_utc:string,end_utc:string}>
     */
    protected function closeOpenIntervalsAt(array $intervals, DateTimeImmutable $closeUtc, ?int $maxPlannedSeconds = null): array
    {
        $utc = new DateTimeZone('UTC');
        $closed = [];
        $runningTotal = 0;

        foreach ($intervals as $iv) {
            if (!is_array($iv) || empty($iv['start_utc'])) {
                continue;
            }
            try {
                $sDt = new DateTimeImmutable((string) $iv['start_utc'], $utc);
                $eDt = !empty($iv['end_utc'])
                    ? new DateTimeImmutable((string) $iv['end_utc'], $utc)
                    : $closeUtc;
                if ($eDt < $sDt) {
                    $eDt = $sDt;
                }
                $dur = $eDt->getTimestamp() - $sDt->getTimestamp();
                if ($maxPlannedSeconds !== null && ($runningTotal + $dur) > $maxPlannedSeconds) {
                    $allowed = max(0, $maxPlannedSeconds - $runningTotal);
                    $eDt = $sDt->modify("+{$allowed} seconds");
                    $dur = $allowed;
                }
                $runningTotal += $dur;
                $closed[] = [
                    'start_utc' => $sDt->format('Y-m-d H:i:s'),
                    'end_utc'   => $eDt->format('Y-m-d H:i:s'),
                ];
            } catch (Throwable $e) {
                continue;
            }
        }

        return $closed;
    }

    /**
     * Split confirmed UTC intervals accurately across student-timezone midnight boundaries (`{"YYYY-MM-DD": seconds}`).
     *
     * @param array<int, mixed> $closedIntervals
     * @return array<string, int>
     */
    public function computeDailyAttribution(
        array $closedIntervals,
        int $confirmedDurationSeconds,
        DateTimeZone $studentTz,
        DateTimeImmutable $fallbackEndUtc
    ): array {
        $utc = new DateTimeZone('UTC');
        $byDate = [];
        $attributedSum = 0;

        foreach ($closedIntervals as $iv) {
            if (!is_array($iv) || empty($iv['start_utc']) || empty($iv['end_utc'])) {
                continue;
            }
            try {
                $cursor = (new DateTimeImmutable((string) $iv['start_utc'], $utc))->setTimezone($studentTz);
                $endLocal = (new DateTimeImmutable((string) $iv['end_utc'], $utc))->setTimezone($studentTz);
                while ($cursor < $endLocal && $attributedSum < $confirmedDurationSeconds) {
                    $dayKey = $cursor->format('Y-m-d');
                    $nextMidnight = (new DateTimeImmutable($dayKey . ' 00:00:00', $studentTz))->modify('+1 day');
                    $segEnd = ($endLocal < $nextMidnight) ? $endLocal : $nextMidnight;
                    $segSecs = max(0, $segEnd->getTimestamp() - $cursor->getTimestamp());
                    $segSecs = min($segSecs, $confirmedDurationSeconds - $attributedSum);
                    if ($segSecs > 0) {
                        $byDate[$dayKey] = ($byDate[$dayKey] ?? 0) + $segSecs;
                        $attributedSum += $segSecs;
                    }
                    if ($segEnd <= $cursor) {
                        break;
                    }
                    $cursor = $segEnd;
                }
            } catch (Throwable $e) {
                continue;
            }
        }

        if (empty($byDate) && $confirmedDurationSeconds > 0) {
            $fallbackDay = $fallbackEndUtc->setTimezone($studentTz)->format('Y-m-d');
            $byDate[$fallbackDay] = $confirmedDurationSeconds;
        }

        ksort($byDate);
        return $byDate;
    }

    /**
     * Validate optional `self_rating` on Focus Block save:
     * - Omitted / null / empty string -> `null` (explicitly unrated)
     * - Integer `1..5` -> `(int)`
     * - `0`, out-of-range, boolean, or non-integer -> throws `InvalidArgumentException` (HTTP 400)
     *
     * @param array<string, mixed> $payload
     */
    protected function normalizeOptionalSelfRating(array $payload): ?int
    {
        if (!array_key_exists('self_rating', $payload)) {
            return null;
        }
        $raw = $payload['self_rating'];
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_bool($raw) || !is_scalar($raw)) {
            throw new InvalidArgumentException('self_rating must be an integer between 1 and 5, or null when unrated.');
        }
        $trimmed = trim((string) $raw);
        if ($trimmed === '' || !is_numeric($trimmed) || (string) (int) $trimmed !== $trimmed) {
            throw new InvalidArgumentException('self_rating must be an integer between 1 and 5, or null when unrated.');
        }
        $rating = (int) $trimmed;
        if ($rating < 1 || $rating > 5) {
            throw new InvalidArgumentException('self_rating must be between 1 and 5, or null when unrated (0 is not a valid rating).');
        }
        return $rating;
    }

    /**
     * Read stored `self_rating` from a DB row as `?int` (`1..5` when rated, `null` when unrated).
     * Never substitutes `0` or fabricates `5`.
     *
     * @param array<string, mixed> $row
     */
    protected function readStoredSelfRating(array $row): ?int
    {
        if (!array_key_exists('self_rating', $row)) {
            return null;
        }
        $raw = $row['self_rating'];
        if ($raw === null || $raw === '') {
            return null;
        }
        $rating = (int) $raw;
        return ($rating >= 1 && $rating <= 5) ? $rating : null;
    }

    protected function computeFinalizePayloadHash(string $sessionUuid, string $reflection): string
    {
        $normalized = json_encode([
            'session_uuid' => trim($sessionUuid),
            'reflection'   => preg_replace('/\r\n?/', "\n", trim($reflection)),
        ]);
        return hash('sha256', (string) $normalized);
    }
}
