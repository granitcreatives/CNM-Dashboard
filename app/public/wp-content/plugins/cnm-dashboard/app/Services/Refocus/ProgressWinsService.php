<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\Refocus;

use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Exceptions\ProgressWinsConflictException;
use CNM\Dashboard\Services\MissionService;
use CNM\Dashboard\Services\StudyActivityService;
use CNM\Dashboard\Services\XPService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * REFOCUS Progress & Wins v1 — Connected Read-Model & Personal-Win/Annotation Service
 *
 * Answers:
 * 1. What does my recorded work show?
 * 2. What achievements can I revisit and build on?
 *
 * Connected authoritative sources:
 * - Win Vault: `wp_cnm_win_vault` (+ `wp_cnm_progress_wins_state` for student version & action ledger)
 * - Study Streak Engine: `StudyActivityService`, `MissionService`, `wp_cnm_streaks`
 * - Focus Blocks: `wp_cnm_focus_sessions` (`daily_attribution_json`, eligible `completed`/`finished_early`)
 * - Canonical Planner & Daily Missions: `wp_cnm_universal_tool_states` (`power_planner/default`)
 * - Practice & Reassessments: `wp_cnm_checkpoint_attempts`, `wp_cnm_practice_events`, `wp_cnm_practice_reassessments`, `wp_cnm_practice_reassessment_attempts`
 * - Mock Autopsy: `wp_cnm_mock_autopsies`, `wp_cnm_mock_autopsy_items`
 * - Weekly Review: `wp_cnm_weekly_reviews`
 * - Strategy Sessions: `wp_cnm_strategy_applications`
 * - Rank Snapshot: `wp_cnm_rank_snapshot_actions`, `wp_cnm_universal_tool_states` (`rank_snapshot/default`)
 * - Rewards Ledger: `wp_cnm_xp_transactions` (`XPService`)
 *
 * Strict invariants:
 * - All GET / read operations perform ZERO database writes.
 * - Never seeds or returns illustrative mockup numbers as real student activity.
 * - Recorded focus time and manually reported study time are never combined into a single total.
 * - Independent practice accuracy uses `independent_correct / (independent_correct + independent_incorrect)`.
 * - Personal wins, favourites, and private notes earn 0 XP, never alter streaks or academic results,
 *   and are stripped from parent/mentor views by default.
 */
class ProgressWinsService
{
    public const STATE_OK                     = 'ok';
    public const STATE_FIRST_VISIT            = 'first_visit';
    public const STATE_ACTIVITY_NO_WINS       = 'activity_no_wins';
    public const STATE_PARTIAL_UNAVAILABLE    = 'partial_unavailable';
    public const STATE_UNAVAILABLE            = 'unavailable';

    protected wpdb $wpdb;
    protected UniversalToolRepository $toolRepo;
    protected EntitlementRepository $entitlementRepo;
    protected PlanJourneyService $planService;
    protected StudyActivityService $studyActivityService;
    protected MissionService $missionService;
    protected XPService $xpService;

    public function __construct(
        ?wpdb $wpdb = null,
        ?UniversalToolRepository $toolRepo = null,
        ?EntitlementRepository $entitlementRepo = null,
        ?PlanJourneyService $planService = null,
        ?StudyActivityService $studyActivityService = null,
        ?MissionService $missionService = null,
        ?XPService $xpService = null
    ) {
        $this->wpdb                 = $wpdb ?? $GLOBALS['wpdb'];
        $this->toolRepo             = $toolRepo ?? new UniversalToolRepository($this->wpdb);
        $this->entitlementRepo      = $entitlementRepo ?? new EntitlementRepository($this->wpdb);
        $this->planService          = $planService ?? new PlanJourneyService($this->toolRepo);
        $this->studyActivityService = $studyActivityService ?? new StudyActivityService();
        $this->missionService       = $missionService ?? new MissionService();
        $this->xpService            = $xpService ?? new XPService();
    }

    /**
     * Resolve student timezone via canonical PlanJourneyService.
     */
    public function resolveStudentTimezone(int $studentId): DateTimeZone
    {
        return $this->planService->resolveStudentTimezone($studentId);
    }

    /**
     * Resolve current student-local DateTimeImmutable, supporting deterministic test overrides.
     */
    public function resolveStudentNow(int $studentId): DateTimeImmutable
    {
        $tz = $this->resolveStudentTimezone($studentId);
        if ($studentId > 0 && function_exists('get_user_meta')) {
            $override = get_user_meta($studentId, 'cnm_test_pw_now', true);
            if (is_string($override) && trim($override) !== '') {
                try {
                    return new DateTimeImmutable(trim($override), $tz);
                } catch (Throwable $e) {
                    // Fallback to planService
                }
            }
        }
        return $this->planService->resolveStudentNow($studentId);
    }

    /**
     * Check whether a table exists in the database, throwing on injected/actual DB error.
     */
    protected function tableExistsChecked(string $fullTable): bool
    {
        $this->wpdb->last_error = '';
        $found = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $fullTable));
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Database error checking table ' . $fullTable . ': ' . $this->wpdb->last_error);
        }
        return $found === $fullTable;
    }

    protected ?string $consumedCheckpointOptionKey = null;

    /**
     * Trigger deterministic failure checkpoint when armed for testing (`503` write/read failure).
     *
     * @param array<string, mixed> $context
     */
    protected function triggerFailureCheckpointIfArmed(int $studentId, string $checkpoint, array $context = []): void
    {
        if ($studentId <= 0 || !function_exists('get_option')) {
            return;
        }
        $optKey = 'cnm_pw_fail_checkpoint_' . $studentId;
        $armed = get_option($optKey, null);
        if (!is_array($armed)) {
            return;
        }
        $targetCp = (string) ($armed['checkpoint'] ?? '');
        $matchesCreateAlias = ($targetCp === 'create_personal_win' && $checkpoint === 'save_personal_win')
            || ($targetCp === 'save_personal_win' && $checkpoint === 'create_personal_win');
        if ($targetCp !== $checkpoint && !$matchesCreateAlias && $targetCp !== 'any') {
            return;
        }
        $consume = !array_key_exists('consume', $armed) || !empty($armed['consume']);
        if ($consume && function_exists('delete_option')) {
            $this->consumedCheckpointOptionKey = $optKey;
            delete_option($optKey);
        }
        throw new RuntimeException(
            (string) ($armed['message'] ?? "Simulated Progress & Wins database failure at checkpoint '{$checkpoint}'."),
            503
        );
    }

    /**
     * Execute a callback under a per-student MySQL advisory lock.
     *
     * @template T
     * @param callable():T $callback
     * @return T
     */
    protected function withStudentLock(int $studentId, callable $callback, int $timeoutSeconds = 10)
    {
        $lockName = "cnm_pw_mut_u{$studentId}";
        $this->wpdb->last_error = '';
        $acquired = $this->wpdb->get_var($this->wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lockName, $timeoutSeconds));
        if (!empty($this->wpdb->last_error) || (int) $acquired !== 1) {
            throw new RuntimeException('Could not acquire Progress & Wins save lock. Please retry.', 503);
        }
        try {
            return $callback();
        } finally {
            $this->wpdb->query($this->wpdb->prepare('DO RELEASE_LOCK(%s)', $lockName));
            if ($this->consumedCheckpointOptionKey !== null && function_exists('delete_option')) {
                delete_option($this->consumedCheckpointOptionKey);
                $this->consumedCheckpointOptionKey = null;
            }
        }
    }

    /**
     * Execute a callback inside an atomic database transaction, coordinating with existing transaction ownership.
     *
     * - Coordinates with EntitlementRepository when active.
     * - Uses SAVEPOINT when inside an external raw transaction.
     * - Uses START TRANSACTION / COMMIT / ROLLBACK when outermost.
     *
     * @template T
     * @param callable():T $callback
     * @return T
     */
    protected function withTransaction(callable $callback)
    {
        $entDepth = (class_exists(\CNM\Dashboard\Database\EntitlementRepository::class) && method_exists(\CNM\Dashboard\Database\EntitlementRepository::class, 'getTransactionDepth'))
            ? \CNM\Dashboard\Database\EntitlementRepository::getTransactionDepth()
            : 0;
        $isExternal = (class_exists(\CNM\Dashboard\Database\EntitlementRepository::class) && method_exists(\CNM\Dashboard\Database\EntitlementRepository::class, 'isExternalTransactionActive'))
            ? \CNM\Dashboard\Database\EntitlementRepository::isExternalTransactionActive()
            : false;

        if ($entDepth > 0) {
            $entRepo = (function_exists('cnm_app') && cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class))
                ? cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class)
                : new \CNM\Dashboard\Database\EntitlementRepository();
            $entRepo->beginTransaction();
            try {
                $res = $callback();
                $entRepo->commitTransaction();
                return $res;
            } catch (\Throwable $e) {
                $entRepo->rollbackTransaction();
                if ($this->consumedCheckpointOptionKey !== null && function_exists('delete_option')) {
                    delete_option($this->consumedCheckpointOptionKey);
                    $this->consumedCheckpointOptionKey = null;
                }
                throw $e;
            }
        }

        if ($isExternal) {
            $spName = 'cnm_pw_sp_' . wp_rand(10000, 99999);
            $this->wpdb->last_error = '';
            $spStart = $this->wpdb->query("SAVEPOINT {$spName}");
            if ($spStart === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to establish savepoint: ' . ($this->wpdb->last_error ?: 'Unknown DB error'), 503);
            }
            try {
                $res = $callback();
                $this->wpdb->query("RELEASE SAVEPOINT {$spName}");
                return $res;
            } catch (\Throwable $e) {
                $this->wpdb->query("ROLLBACK TO SAVEPOINT {$spName}");
                if ($this->consumedCheckpointOptionKey !== null && function_exists('delete_option')) {
                    delete_option($this->consumedCheckpointOptionKey);
                    $this->consumedCheckpointOptionKey = null;
                }
                throw $e;
            }
        }

        $this->wpdb->last_error = '';
        $start = $this->wpdb->query('START TRANSACTION');
        if ($start === false || !empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to start transaction: ' . ($this->wpdb->last_error ?: 'Unknown DB error'), 503);
        }
        try {
            $res = $callback();
            $this->wpdb->last_error = '';
            $commit = $this->wpdb->query('COMMIT');
            if ($commit === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to commit transaction: ' . ($this->wpdb->last_error ?: 'Unknown DB error'), 503);
            }
            return $res;
        } catch (\Throwable $e) {
            $this->wpdb->query('ROLLBACK');
            if ($this->consumedCheckpointOptionKey !== null && function_exists('delete_option')) {
                delete_option($this->consumedCheckpointOptionKey);
                $this->consumedCheckpointOptionKey = null;
            }
            throw $e;
        }
    }

    /**
     * Build shared REFOCUS navigation rail with ONLY `Progress & Wins` active.
     *
     * @return array<string, mixed>
     */
    public function buildNavigation(int $studentId, bool $isParentViewer): array
    {
        $isScopedParent = ($isParentViewer && $studentId > 0);
        $urlFor = static function (string $path) use ($isScopedParent, $studentId): string {
            $base = site_url($path);
            return $isScopedParent ? add_query_arg('student_id', $studentId, $base) : $base;
        };

        $workspaceUrl = $isScopedParent
            ? add_query_arg('student_id', $studentId, site_url('/parent'))
            : site_url('/dashboard#today');
        $workspaceLabel = $isScopedParent ? 'Parent portal' : 'My workspace';
        $footerLabel    = $isScopedParent ? 'Parent portal' : 'Student workspace';

        return [
            'back_to_workspace' => [
                'label' => $workspaceLabel,
                'url'   => $workspaceUrl,
            ],
            'overview' => [
                'key'        => 'overview',
                'label'      => 'Overview',
                'url'        => $urlFor('/dashboard/refocus'),
                'active'     => false,
                'accessible' => true,
            ],
            'groups' => [
                [
                    'heading' => 'ASSESS & PLAN',
                    'items'   => [
                        [
                            'key'        => 'rank_snapshot',
                            'label'      => 'Rank Snapshot',
                            'url'        => $urlFor('/dashboard/refocus/rank-snapshot'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                        [
                            'key'        => 'blueprint',
                            'label'      => '90-Day Blueprint',
                            'url'        => $urlFor('/dashboard/refocus/blueprint'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                        [
                            'key'        => 'weekly_planner',
                            'label'      => 'Weekly Planner',
                            'url'        => $urlFor('/dashboard/refocus/weekly-planner'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                    ],
                ],
                [
                    'heading' => 'EXECUTE',
                    'items'   => [
                        [
                            'key'        => 'daily_missions',
                            'label'      => 'Daily Missions',
                            'url'        => $urlFor('/dashboard/refocus/daily-missions'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                        [
                            'key'        => 'focus_blocks',
                            'label'      => 'Focus Blocks',
                            'url'        => $urlFor('/dashboard/refocus/focus-blocks'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                    ],
                ],
                [
                    'heading' => 'REVIEW & IMPROVE',
                    'items'   => [
                        [
                            'key'        => 'mock_autopsy',
                            'label'      => 'Mock Autopsy',
                            'url'        => $urlFor('/dashboard/refocus/mock-autopsy'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                        [
                            'key'        => 'weekly_review',
                            'label'      => 'Weekly Review',
                            'url'        => $urlFor('/dashboard/refocus/weekly-review'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                        [
                            'key'        => 'strategy_sessions',
                            'label'      => 'Strategy Sessions',
                            'url'        => $urlFor('/dashboard/refocus/strategy-sessions'),
                            'active'     => false,
                            'accessible' => true,
                        ],
                        [
                            'key'        => 'progress_wins',
                            'label'      => 'Progress & Wins',
                            'url'        => $urlFor('/dashboard/refocus/progress-wins'),
                            'active'     => true,
                            'accessible' => true,
                        ],
                    ],
                ],
            ],
            'footer_workspace' => [
                'label' => $footerLabel,
                'url'   => $workspaceUrl,
            ],
        ];
    }

    /**
     * Resolve and validate the requested Overview/Activity date range in the student's timezone.
     *
     * Supported presets:
     * - `this_week` (default): Monday..Sunday of student's current week (`is_week_so_far = true` when today < Sunday)
     * - `last_week`: Previous Monday..Sunday
     * - `custom`: Validated `start_date` and `end_date` (`YYYY-MM-DD`, `start_date <= end_date`, span <= 180 days)
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function resolveDateRange(int $studentId, array $query = []): array
    {
        $tz         = $this->resolveStudentTimezone($studentId);
        $studentNow = $this->resolveStudentNow($studentId);
        $todayStr   = $studentNow->format('Y-m-d');
        $todayDt    = new DateTimeImmutable($todayStr . ' 00:00:00', $tz);

        $dow          = (int) $todayDt->format('N'); // 1 (Mon) .. 7 (Sun)
        $thisMondayDt = $todayDt->modify('-' . ($dow - 1) . ' days');
        $thisSundayDt = $thisMondayDt->modify('+6 days');

        $rawPreset = strtolower(trim((string) ($query['range_preset'] ?? ($query['range'] ?? ''))));
        $rawStart  = trim((string) ($query['start_date'] ?? ($query['date_from'] ?? '')));
        $rawEnd    = trim((string) ($query['end_date'] ?? ($query['date_to'] ?? '')));

        if ($rawPreset === '' && ($rawStart !== '' || $rawEnd !== '')) {
            $rawPreset = 'custom';
        }
        if ($rawPreset === '') {
            $rawPreset = 'this_week';
        }
        if (!in_array($rawPreset, ['this_week', 'last_week', 'custom'], true)) {
            throw new InvalidArgumentException("Invalid range_preset '{$rawPreset}'. Expected this_week, last_week, or custom.");
        }

        if ($rawPreset === 'last_week') {
            $startDt = $thisMondayDt->modify('-7 days');
            $endDt   = $thisSundayDt->modify('-7 days');
            $preset  = 'last_week';
            $label   = 'Last week';
        } elseif ($rawPreset === 'custom') {
            if ($rawStart === '' || $rawEnd === '') {
                throw new InvalidArgumentException('Both start_date and end_date are required for a custom date range.');
            }
            $startDt = $this->parseStrictLocalDate($rawStart, $tz, 'start_date');
            $endDt   = $this->parseStrictLocalDate($rawEnd, $tz, 'end_date');
            if ($startDt > $endDt) {
                throw new InvalidArgumentException('start_date cannot be after end_date.');
            }
            $diffDays = (int) $startDt->diff($endDt)->format('%a') + 1;
            if ($diffDays > 180) {
                throw new InvalidArgumentException('Custom date range cannot exceed 180 days.');
            }
            $preset = 'custom';
            $label  = $startDt->format('j M Y') . ' – ' . $endDt->format('j M Y');
        } else {
            $startDt = $thisMondayDt;
            $endDt   = $thisSundayDt;
            $preset  = 'this_week';
            $label   = 'This week';
        }

        $startStr = $startDt->format('Y-m-d');
        $endStr   = $endDt->format('Y-m-d');

        $isCurrentWeek = ($startStr === $thisMondayDt->format('Y-m-d') && $endStr === $thisSundayDt->format('Y-m-d'));
        $isWeekSoFar   = $isCurrentWeek && ($todayStr < $endStr);
        $includesToday = ($todayStr >= $startStr && $todayStr <= $endStr);

        $dates = [];
        $cursor = $startDt;
        while ($cursor <= $endDt) {
            $dates[] = $cursor->format('Y-m-d');
            $cursor  = $cursor->modify('+1 day');
        }

        $elapsedDaysCount = 0;
        foreach ($dates as $d) {
            if ($d <= $todayStr) {
                $elapsedDaysCount++;
            }
        }

        return [
            'preset'             => $preset,
            'label'              => $label,
            'range_display'      => $startDt->format('j M') . ' – ' . $endDt->format('j M Y'),
            'start_date'         => $startStr,
            'end_date'           => $endStr,
            'today_date'         => $todayStr,
            'timezone'           => $tz->getName(),
            'is_current_week'    => $isCurrentWeek,
            'is_week_so_far'     => $isWeekSoFar,
            'week_so_far_badge'  => $isWeekSoFar ? 'Week so far' : null,
            'includes_today'     => $includesToday,
            'total_days'         => count($dates),
            'elapsed_days_count' => $elapsedDaysCount,
            'dates'              => $dates,
            'this_week_start'    => $thisMondayDt->format('Y-m-d'),
            'this_week_end'      => $thisSundayDt->format('Y-m-d'),
            'last_week_start'    => $thisMondayDt->modify('-7 days')->format('Y-m-d'),
            'last_week_end'      => $thisSundayDt->modify('-7 days')->format('Y-m-d'),
        ];
    }

    /**
     * Validate a strict `YYYY-MM-DD` date string in the student's timezone.
     */
    protected function parseStrictLocalDate(string $dateStr, DateTimeZone $tz, string $fieldName = 'date'): DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
            throw new InvalidArgumentException("Invalid {$fieldName} format. Expected YYYY-MM-DD.");
        }
        $parts = explode('-', $dateStr);
        $year  = (int) $parts[0];
        $month = (int) $parts[1];
        $day   = (int) $parts[2];
        if (!checkdate($month, $day, $year)) {
            throw new InvalidArgumentException("Invalid calendar date for {$fieldName} ('{$dateStr}').");
        }
        return new DateTimeImmutable($dateStr . ' 00:00:00', $tz);
    }

    /**
     * Read student-level Progress & Wins state (`version` & `action_ledger`) strictly read-only.
     *
     * @return array{version:int,action_ledger:array<string, mixed>,row_exists:bool}
     */
    public function getStudentStateReadOnly(int $studentId): array
    {
        $tState = $this->wpdb->prefix . 'cnm_progress_wins_state';
        if (!$this->tableExistsChecked($tState)) {
            return [
                'version'       => 1,
                'action_ledger' => [],
                'row_exists'    => false,
            ];
        }

        $this->wpdb->last_error = '';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT version, action_ledger_json FROM {$tState} WHERE student_id = %d LIMIT 1",
            $studentId
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to read Progress & Wins state: ' . $this->wpdb->last_error, 503);
        }

        if (!$row) {
            return [
                'version'       => 1,
                'action_ledger' => [],
                'row_exists'    => false,
            ];
        }

        $ledger = [];
        if (!empty($row['action_ledger_json']) && is_string($row['action_ledger_json'])) {
            $decoded = json_decode($row['action_ledger_json'], true);
            if (is_array($decoded)) {
                $ledger = $decoded;
            }
        }

        return [
            'version'       => max(1, (int) ($row['version'] ?? 1)),
            'action_ledger' => $ledger,
            'row_exists'    => true,
        ];
    }

    /**
     * Format duration in seconds into human-readable string (e.g. `1h 15m`, `45m`, `0m`).
     */
    public static function formatDurationSeconds(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0m';
        }
        $totalMins = (int) round($seconds / 60);
        if ($totalMins <= 0 && $seconds > 0) {
            $totalMins = 1;
        }
        $hours = intdiv($totalMins, 60);
        $mins  = $totalMins % 60;
        if ($hours > 0 && $mins > 0) {
            return "{$hours}h {$mins}m";
        }
        if ($hours > 0) {
            return "{$hours}h";
        }
        return "{$mins}m";
    }

    /**
     * Format duration in minutes into human-readable string (e.g. `1h 30m`, `25m`, `0m`).
     */
    public static function formatDurationMinutes(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0m';
        }
        $hours = intdiv($minutes, 60);
        $mins  = $minutes % 60;
        if ($hours > 0 && $mins > 0) {
            return "{$hours}h {$mins}m";
        }
        if ($hours > 0) {
            return "{$hours}h";
        }
        return "{$mins}m";
    }

    /**
     * Load Focus Block sessions for a student strictly read-only, deduplicating by `session_uuid` / `id`
     * and attributing seconds per student-local calendar date using `daily_attribution_json`.
     *
     * @param array<string, mixed> $rangeBounds
     * @return array<string, mixed>
     */
    protected function loadFocusBlocksEvidenceReadOnly(int $studentId, array $rangeBounds, DateTimeZone $tz): array
    {
        $tFocus = $this->wpdb->prefix . 'cnm_focus_sessions';
        if (!$this->tableExistsChecked($tFocus)) {
            return [
                'status'                      => 'unavailable',
                'error_message'               => 'Focus Blocks records are temporarily unavailable.',
                'eligible_focus_seconds'      => null,
                'eligible_focus_minutes'      => null,
                'eligible_focus_formatted'    => null,
                'eligible_session_count'      => null,
                'qualifying_25m_count'        => null,
                'finished_early_count'        => null,
                'abandoned_or_invalid_count'  => null,
                'average_block_seconds'       => null,
                'average_block_minutes'       => null,
                'average_block_formatted'     => null,
                'daily_average_focus_minutes' => null,
                'daily_average_denominator'   => max(1, (int) ($rangeBounds['elapsed_days_count'] ?? 1)),
                'seconds_by_date'             => [],
                'qualifying_dates'            => [],
                'other_activity_dates'        => [],
                'sessions_in_range'           => [],
                'all_eligible_sessions'       => [],
            ];
        }

        $this->wpdb->last_error = '';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$tFocus} WHERE student_id = %d ORDER BY COALESCE(completed_at, started_at) DESC, session_id DESC",
            $studentId
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to read Focus Block sessions: ' . $this->wpdb->last_error, 503);
        }

        $startStr = (string) $rangeBounds['start_date'];
        $endStr   = (string) $rangeBounds['end_date'];
        $elapsedDays = max(1, (int) ($rangeBounds['elapsed_days_count'] ?? 1));

        $seenKeys                 = [];
        $secondsByDate            = [];
        $qualifyingDatesMap       = [];
        $otherActivityDatesMap    = [];
        $eligibleSecondsInRange   = 0;
        $eligibleSessionIdsInRng  = [];
        $qualifying25mInRange     = 0;
        $finishedEarlyInRange     = 0;
        $abandonedInRange         = 0;
        $sessionsInRange          = [];
        $allEligibleSessions      = [];

        foreach ($rows ?: [] as $row) {
            $sid  = (int) ($row['id'] ?? ($row['session_id'] ?? 0));
            $uuid = trim((string) ($row['session_uuid'] ?? ''));
            $dedupKey = $uuid !== '' ? "uuid:{$uuid}" : "id:{$sid}";
            if (isset($seenKeys[$dedupKey])) {
                continue;
            }
            $seenKeys[$dedupKey] = true;

            $compStatus = strtolower(trim((string) ($row['completion_status'] ?? 'completed')));
            $confSecs   = isset($row['confirmed_duration_seconds']) && $row['confirmed_duration_seconds'] !== null
                ? (int) $row['confirmed_duration_seconds']
                : ((int) ($row['duration_seconds'] ?? 0) > 0
                    ? (int) $row['duration_seconds']
                    : ((int) ($row['duration_minutes'] ?? ($row['actual_duration'] ?? 0)) * 60));

            // Parse daily attribution in student timezone
            $attrMap = [];
            if (!empty($row['daily_attribution_json']) && is_string($row['daily_attribution_json'])) {
                $decodedAttr = json_decode($row['daily_attribution_json'], true);
                if (is_array($decodedAttr)) {
                    foreach ($decodedAttr as $dKey => $secVal) {
                        $dKeyStr = trim((string) $dKey);
                        $secInt  = (int) $secVal;
                        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dKeyStr) && $secInt > 0) {
                            $attrMap[$dKeyStr] = ($attrMap[$dKeyStr] ?? 0) + $secInt;
                        }
                    }
                }
            }

            $fallbackDate = '';
            if (!empty($row['completed_at_utc']) && is_string($row['completed_at_utc'])) {
                try {
                    $dtUtc = new DateTimeImmutable((string) $row['completed_at_utc'], new DateTimeZone('UTC'));
                    $fallbackDate = $dtUtc->setTimezone($tz)->format('Y-m-d');
                } catch (Throwable $e) {
                    $fallbackDate = '';
                }
            }
            if ($fallbackDate === '') {
                $rawTs = (string) ($row['completed_at'] ?? ($row['started_at'] ?? ($row['created_at'] ?? '')));
                if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $rawTs, $m)) {
                    $fallbackDate = $m[1];
                }
            }
            if (empty($attrMap) && $fallbackDate !== '' && $confSecs > 0) {
                $attrMap[$fallbackDate] = $confSecs;
            }

            $isEligible = in_array($compStatus, ['completed', 'finished_early'], true) && $confSecs > 0;
            if (!$isEligible) {
                if ($fallbackDate >= $startStr && $fallbackDate <= $endStr) {
                    $abandonedInRange++;
                }
                continue;
            }

            $attributedInRangeSecs = 0;
            $datesTouchedInRange   = [];
            $anySingleDateReached1500 = false;
            foreach ($attrMap as $attrDate => $attrSecs) {
                $secondsByDate[$attrDate] = ($secondsByDate[$attrDate] ?? 0) + $attrSecs;
                if ($attrSecs >= 1500) {
                    $qualifyingDatesMap[$attrDate] = true;
                    $anySingleDateReached1500 = true;
                } elseif ($attrSecs > 0) {
                    $otherActivityDatesMap[$attrDate] = true;
                }
                if ($attrDate >= $startStr && $attrDate <= $endStr) {
                    $attributedInRangeSecs += $attrSecs;
                    $datesTouchedInRange[] = $attrDate;
                }
            }

            // Cross-midnight rule matching StudyActivityService: if total session >= 1500s and no single date slice >= 1500s,
            // completion date qualifies
            if ($confSecs >= 1500 && !$anySingleDateReached1500 && $fallbackDate !== '') {
                $qualifyingDatesMap[$fallbackDate] = true;
            }

            $primaryStudyDate = !empty($datesTouchedInRange)
                ? max($datesTouchedInRange)
                : ($fallbackDate !== '' ? $fallbackDate : ( !empty($attrMap) ? (string) array_key_first($attrMap) : '' ));
            $recordedAt = (string) ($row['completed_at'] ?? ($row['updated_at'] ?? ($row['started_at'] ?? '')));

            $sessionSummary = [
                'session_id'                 => $sid,
                'session_uuid'               => $uuid,
                'dedup_key'                  => $dedupKey,
                'subject'                    => (string) ($row['subject_label'] ?? ($row['subject'] ?? 'General')),
                'chapter'                    => (string) ($row['chapter_label'] ?? ($row['chapter'] ?? '')),
                'objective'                  => (string) ($row['objective'] ?? 'Focus Block Session'),
                'linked_task_id'             => !empty($row['mission_id']) ? (string) $row['mission_id'] : (!empty($row['linked_task_id']) ? (string) $row['linked_task_id'] : null),
                'completion_status'          => $compStatus,
                'confirmed_duration_seconds' => $confSecs,
                'confirmed_duration_minutes' => (int) round($confSecs / 60),
                'duration_formatted'         => self::formatDurationSeconds($confSecs),
                'attributed_in_range_secs'   => $attributedInRangeSecs,
                'attributed_in_range_fmt'    => self::formatDurationSeconds($attributedInRangeSecs),
                'daily_attribution'          => $attrMap,
                'study_date'                 => $primaryStudyDate,
                'started_at'                 => (string) ($row['started_at'] ?? ''),
                'completed_at'               => $recordedAt,
                'recorded_at'                => $recordedAt,
                'dates_differ'               => ($primaryStudyDate !== '' && $recordedAt !== '' && substr($recordedAt, 0, 10) !== $primaryStudyDate),
                'qualifies_25m'              => ($confSecs >= 1500),
                'distraction_count'          => (int) ($row['distraction_count'] ?? 0),
                'evidence_key'               => 'focus:' . $sid,
            ];

            $allEligibleSessions[] = $sessionSummary;

            if ($attributedInRangeSecs > 0) {
                $eligibleSecondsInRange += $attributedInRangeSecs;
                $eligibleSessionIdsInRng[$dedupKey] = true;
                if ($confSecs >= 1500) {
                    $qualifying25mInRange++;
                }
                if ($compStatus === 'finished_early') {
                    $finishedEarlyInRange++;
                }
                $sessionsInRange[] = $sessionSummary;
            }
        }

        // Also check date-aggregated focus seconds >= 1500s across multiple shorter sessions on the same date
        foreach ($secondsByDate as $dKey => $totSecs) {
            if ($totSecs >= 1500) {
                $qualifyingDatesMap[$dKey] = true;
            } elseif ($totSecs > 0) {
                $otherActivityDatesMap[$dKey] = true;
            }
        }

        $eligibleSessionCount = count($eligibleSessionIdsInRng);
        $avgBlockSecs = $eligibleSessionCount > 0
            ? (int) round($eligibleSecondsInRange / $eligibleSessionCount)
            : null;
        $avgBlockMins = $avgBlockSecs !== null
            ? (int) round($avgBlockSecs / 60)
            : null;
        $eligibleFocusMins = (int) round($eligibleSecondsInRange / 60);
        if ($eligibleSecondsInRange > 0 && $eligibleFocusMins === 0) {
            $eligibleFocusMins = 1;
        }

        return [
            'status'                      => 'available',
            'eligible_focus_seconds'      => $eligibleSecondsInRange,
            'eligible_focus_minutes'      => $eligibleFocusMins,
            'eligible_focus_formatted'    => self::formatDurationSeconds($eligibleSecondsInRange),
            'eligible_session_count'      => $eligibleSessionCount,
            'qualifying_25m_count'        => $qualifying25mInRange,
            'finished_early_count'        => $finishedEarlyInRange,
            'abandoned_or_invalid_count'  => $abandonedInRange,
            'average_block_seconds'       => $avgBlockSecs,
            'average_block_minutes'       => $avgBlockMins,
            'average_block_formatted'     => $avgBlockSecs !== null ? self::formatDurationSeconds($avgBlockSecs) : null,
            'average_block_formula_note'  => 'Eligible recorded Focus Block duration divided by eligible session count (never average daily study time).',
            'daily_average_focus_minutes' => (int) round($eligibleFocusMins / $elapsedDays),
            'daily_average_denominator'   => $elapsedDays,
            'daily_average_label'         => sprintf('Across %d elapsed %s in selected range', $elapsedDays, $elapsedDays === 1 ? 'day' : 'days'),
            'distraction_policy_note'     => 'Zero logged distractions does not imply perfect focus. Private distraction notes are excluded from overview summaries.',
            'seconds_by_date'             => $secondsByDate,
            'qualifying_dates'            => array_keys($qualifyingDatesMap),
            'other_activity_dates'        => array_keys($otherActivityDatesMap),
            'sessions_in_range'           => $sessionsInRange,
            'all_eligible_sessions'       => $allEligibleSessions,
        ];
    }

    /**
     * Load canonical `power_planner/default` tasks, Daily Mission outcomes, original completion evidence,
     * and manually reported study time strictly read-only.
     *
     * @param array<string, mixed> $rangeBounds
     * @return array<string, mixed>
     */
    protected function loadPlannerAndMissionsReadOnly(int $studentId, array $rangeBounds): array
    {
        $this->wpdb->last_error = '';
        $stateRow = $this->toolRepo->getCurrentState($studentId, 'power_planner', 'default');
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to read canonical study plan: ' . $this->wpdb->last_error, 503);
        }

        $data = [];
        if ($stateRow !== null) {
            $decoded = $stateRow->data_decoded ?? json_decode((string) ($stateRow->data ?? ''), true);
            if ($stateRow->data !== null && $stateRow->data !== '' && !is_array($decoded)) {
                throw new RuntimeException('Canonical study plan state could not be decoded.', 503);
            }
            $data = is_array($decoded) ? $decoded : [];
        }

        $startStr = (string) $rangeBounds['start_date'];
        $endStr   = (string) $rangeBounds['end_date'];

        $tasksById                  = [];
        $manualMinutesByDate        = [];
        $plannedAllocatedMinsInRng  = 0;
        $completedByDateCount       = [];
        $completedInRangeMap        = [];
        $partialInRangeList         = [];
        $blockedInRangeList         = [];
        $couldNotStartInRangeList   = [];
        $unfinishedScheduledInRange = [];
        $otherActivityDatesMap      = [];
        $historyEvents              = [];
        $completionEvidenceIndex    = []; // key: "{$taskId}:v{$ver}" => array

        // Index action_ledger completion_evidence first
        if (isset($data['action_ledger']) && is_array($data['action_ledger'])) {
            foreach ($data['action_ledger'] as $actId => $entry) {
                if (!is_array($entry) || ($entry['kind'] ?? '') !== 'outcome') {
                    continue;
                }
                $tId  = (string) ($entry['task_id'] ?? '');
                $oVer = max(1, (int) ($entry['objective_version'] ?? 1));
                if ($tId !== '' && is_array($entry['completion_evidence'] ?? null)) {
                    $evKey = "{$tId}:v{$oVer}";
                    $completionEvidenceIndex[$evKey] = [
                        'action_id'           => (string) $actId,
                        'objective_version'   => $oVer,
                        'completion_valid'    => ($entry['completion_valid'] ?? true) !== false,
                        'retracted_reason'    => $entry['retracted_reason'] ?? null,
                        'completion_evidence' => $entry['completion_evidence'],
                        'study_date'          => (string) ($entry['study_date'] ?? ($entry['completion_evidence']['study_date'] ?? '')),
                        'recorded_at'         => (string) ($entry['recorded_at'] ?? ($entry['completion_evidence']['recorded_at'] ?? '')),
                    ];
                }
            }
        }

        $allBuckets = [];
        if (isset($data['planner']) && is_array($data['planner'])) {
            foreach ($data['planner'] as $dateKey => $dayBucket) {
                $blocks = is_array($dayBucket['blocks'] ?? null)
                    ? $dayBucket['blocks']
                    : (is_array($dayBucket) ? $dayBucket : []);
                foreach ($blocks as $b) {
                    if (is_array($b)) {
                        $allBuckets[] = ['scheduled_date' => (string) $dateKey, 'block' => $b];
                    }
                }
            }
        }
        if (isset($data['unscheduled']) && is_array($data['unscheduled'])) {
            foreach ($data['unscheduled'] as $b) {
                if (is_array($b)) {
                    $allBuckets[] = ['scheduled_date' => null, 'block' => $b];
                }
            }
        }

        foreach ($allBuckets as $item) {
            $schedDate = $item['scheduled_date'];
            $block     = $item['block'];
            $taskId    = trim((string) ($block['id'] ?? ''));
            if ($taskId === '' || isset($tasksById[$taskId])) {
                continue;
            }

            $statusStr = strtolower(trim((string) ($block['status'] ?? 'not started')));
            if ($statusStr === 'cancelled') {
                continue;
            }

            $normBlock = $this->planService->normalizeTaskBlock($block, $schedDate);
            $tasksById[$taskId] = $normBlock;

            // Planned/allocated duration in selected range (shown separately from recorded & manual time)
            if ($schedDate !== null && $schedDate >= $startStr && $schedDate <= $endStr) {
                if (empty($normBlock['is_untimed']) && (int) ($normBlock['duration'] ?? 0) > 0) {
                    $plannedAllocatedMinsInRng += (int) $normBlock['duration'];
                }
            }

            // Aggregate dated manual minutes strictly by study_date (never scheduled_date)
            $manualAgg = PlanJourneyService::aggregateDatedManualMinutesForBlock($block);
            foreach ($manualAgg['by_date'] as $mDate => $mMins) {
                if ($mMins > 0) {
                    $manualMinutesByDate[$mDate] = ($manualMinutesByDate[$mDate] ?? 0) + (int) $mMins;
                    $otherActivityDatesMap[$mDate] = true;
                }
            }

            // Inspect completion_history for immutable completion evidence & dated outcomes
            $history = is_array($block['completion_history'] ?? null) ? $block['completion_history'] : [];
            $hasValidCompletedHistory = false;
            foreach ($history as $hIdx => $hRow) {
                if (!is_array($hRow)) {
                    continue;
                }
                $hAction = strtolower(trim((string) ($hRow['action'] ?? '')));
                if (!in_array($hAction, ['completed', 'partial', 'blocked', 'could_not_start', 'reopened', 'criterion_modified_reopened'], true)) {
                    continue;
                }
                $oVer      = max(1, (int) ($hRow['objective_version'] ?? ($normBlock['objective_version'] ?? 1)));
                $studyDate = trim((string) ($hRow['study_date'] ?? ($hRow['recorded_on_date'] ?? '')));
                $recAt     = trim((string) ($hRow['recorded_at'] ?? ($hRow['timestamp'] ?? '')));
                if ($studyDate === '' && preg_match('/^(\d{4}-\d{2}-\d{2})/', $recAt, $m)) {
                    $studyDate = $m[1];
                }
                if ($studyDate === '' && $schedDate !== null) {
                    $studyDate = $schedDate;
                }
                $compValid = ($hRow['completion_valid'] ?? true) !== false;

                if ($hAction === 'completed') {
                    $evKey = "{$taskId}:v{$oVer}";
                    $boundEv = is_array($hRow['completion_evidence'] ?? null)
                        ? $hRow['completion_evidence']
                        : ($completionEvidenceIndex[$evKey]['completion_evidence'] ?? [
                            'id'                      => $taskId,
                            'task_id'                 => $taskId,
                            'objective_version'       => $oVer,
                            'title'                   => (string) ($normBlock['title'] ?? 'Study Mission'),
                            'subject'                 => (string) ($normBlock['subject'] ?? 'General'),
                            'chapter'                 => (string) ($normBlock['chapter'] ?? ''),
                            'subtopic'                => (string) ($normBlock['subtopic'] ?? ''),
                            'objective'               => (string) ($normBlock['objective'] ?? ''),
                            'completion_criterion'    => (string) ($hRow['criterion'] ?? ($normBlock['completion_criterion'] ?? '')),
                            'confirmed_condition'     => !empty($hRow['confirmed_condition']),
                            'completion_note'         => (string) ($hRow['outcome'] ?? ''),
                            'scheduled_date'          => $hRow['scheduled_date'] ?? $schedDate,
                            'study_date'              => $studyDate,
                            'completed_at'            => (string) ($hRow['timestamp'] ?? $recAt),
                            'recorded_at'             => $recAt,
                            'manual_reported_minutes' => isset($hRow['manual_reported_minutes']) ? (int) $hRow['manual_reported_minutes'] : null,
                        ]);

                    $completionEvidenceIndex[$evKey] = [
                        'action_id'           => (string) ($hRow['action_id'] ?? ($hRow['entry_id'] ?? '')),
                        'objective_version'   => $oVer,
                        'completion_valid'    => $compValid,
                        'retracted_reason'    => $hRow['retracted_reason'] ?? null,
                        'completion_evidence' => $boundEv,
                        'study_date'          => $studyDate,
                        'recorded_at'         => $recAt,
                    ];

                    if ($compValid && $studyDate !== '') {
                        $hasValidCompletedHistory = true;
                        $completedByDateCount[$studyDate][$evKey] = true;
                        $otherActivityDatesMap[$studyDate] = true;
                        if ($studyDate >= $startStr && $studyDate <= $endStr) {
                            $completedInRangeMap[$evKey] = [
                                'task_id'             => $taskId,
                                'objective_version'   => $oVer,
                                'title'               => (string) ($boundEv['title'] ?? $normBlock['title']),
                                'subject'             => (string) ($boundEv['subject'] ?? $normBlock['subject']),
                                'study_date'          => $studyDate,
                                'recorded_at'         => $recAt,
                                'completion_evidence' => $boundEv,
                                'live_task'           => $normBlock,
                                'evidence_key'        => "mission:{$taskId}:v{$oVer}",
                            ];
                        }
                    }
                } elseif (in_array($hAction, ['partial', 'blocked', 'could_not_start'], true) && $studyDate !== '') {
                    $otherActivityDatesMap[$studyDate] = true;
                }

                $historyEvents[] = [
                    'entry_id'          => (string) ($hRow['entry_id'] ?? "hist_{$taskId}_{$hIdx}"),
                    'task_id'           => $taskId,
                    'objective_version' => $oVer,
                    'action'            => $hAction,
                    'completion_valid'  => $compValid,
                    'retracted_reason'  => $hRow['retracted_reason'] ?? null,
                    'study_date'        => $studyDate,
                    'scheduled_date'    => $hRow['scheduled_date'] ?? $schedDate,
                    'recorded_at'       => $recAt,
                    'timestamp'         => (string) ($hRow['timestamp'] ?? $recAt),
                    'note'              => (string) ($hRow['outcome'] ?? ''),
                    'next_step'         => (string) ($hRow['next_step'] ?? ''),
                    'blocked_reason'    => (string) ($hRow['blocked_reason'] ?? ''),
                    'manual_minutes'    => isset($hRow['manual_reported_minutes']) && is_numeric($hRow['manual_reported_minutes'])
                        ? (int) $hRow['manual_reported_minutes']
                        : null,
                    'task_title'        => (string) ($hRow['completion_evidence']['title'] ?? $normBlock['title']),
                    'subject'           => (string) ($hRow['completion_evidence']['subject'] ?? $normBlock['subject']),
                    'evidence_key'      => "mission:{$taskId}:v{$oVer}",
                ];
            }

            // Fallback if task is marked completed on block without a completion_history row
            $isLiveCompleted = !empty($normBlock['is_completed']) || ($normBlock['outcome_state'] ?? '') === 'completed';
            if ($isLiveCompleted && !$hasValidCompletedHistory) {
                $oVer = max(1, (int) ($normBlock['objective_version'] ?? 1));
                $evKey = "{$taskId}:v{$oVer}";
                $studyDate = (string) ($normBlock['completed_study_date'] ?? ($schedDate ?? ''));
                $recAt     = (string) ($normBlock['recorded_at'] ?? ($normBlock['completed_at'] ?? ''));
                if ($studyDate === '' && preg_match('/^(\d{4}-\d{2}-\d{2})/', $recAt, $m)) {
                    $studyDate = $m[1];
                }
                if ($studyDate !== '') {
                    $completedByDateCount[$studyDate][$evKey] = true;
                    $otherActivityDatesMap[$studyDate] = true;
                    $boundEv = [
                        'id'                      => $taskId,
                        'task_id'                 => $taskId,
                        'objective_version'       => $oVer,
                        'title'                   => (string) ($normBlock['title'] ?? 'Study Mission'),
                        'subject'                 => (string) ($normBlock['subject'] ?? 'General'),
                        'chapter'                 => (string) ($normBlock['chapter'] ?? ''),
                        'subtopic'                => (string) ($normBlock['subtopic'] ?? ''),
                        'objective'               => (string) ($normBlock['objective'] ?? ''),
                        'completion_criterion'    => (string) ($normBlock['completion_criterion'] ?? ''),
                        'confirmed_condition'     => true,
                        'completion_note'         => (string) ($normBlock['completion_note'] ?? ''),
                        'scheduled_date'          => $schedDate,
                        'study_date'              => $studyDate,
                        'completed_at'            => (string) ($normBlock['completed_at'] ?? $recAt),
                        'recorded_at'             => $recAt,
                        'manual_reported_minutes' => isset($normBlock['manual_reported_minutes']) ? (int) $normBlock['manual_reported_minutes'] : null,
                    ];
                    $completionEvidenceIndex[$evKey] = [
                        'action_id'           => '',
                        'objective_version'   => $oVer,
                        'completion_valid'    => true,
                        'retracted_reason'    => null,
                        'completion_evidence' => $boundEv,
                        'study_date'          => $studyDate,
                        'recorded_at'         => $recAt,
                    ];
                    if ($studyDate >= $startStr && $studyDate <= $endStr) {
                        $completedInRangeMap[$evKey] = [
                            'task_id'             => $taskId,
                            'objective_version'   => $oVer,
                            'title'               => (string) $normBlock['title'],
                            'subject'             => (string) $normBlock['subject'],
                            'study_date'          => $studyDate,
                            'recorded_at'         => $recAt,
                            'completion_evidence' => $boundEv,
                            'live_task'           => $normBlock,
                            'evidence_key'        => "mission:{$taskId}:v{$oVer}",
                        ];
                    }
                }
            }

            // Classify current live task state within range for Daily Missions card
            $liveOutcome = (string) ($normBlock['outcome_state'] ?? '');
            $lastOutDate = (string) ($normBlock['last_outcome_date'] ?? ($schedDate ?? ''));
            $inRangeByOutcomeOrSched = ($lastOutDate !== '' && $lastOutDate >= $startStr && $lastOutDate <= $endStr)
                || ($schedDate !== null && $schedDate >= $startStr && $schedDate <= $endStr);

            if ($inRangeByOutcomeOrSched && !$isLiveCompleted) {
                $summaryItem = [
                    'task_id'        => $taskId,
                    'title'          => (string) ($normBlock['title'] ?? 'Study Mission'),
                    'subject'        => (string) ($normBlock['subject'] ?? 'General'),
                    'outcome_state'  => $liveOutcome !== '' ? $liveOutcome : 'not_started',
                    'status_label'   => (string) ($normBlock['status'] ?? 'Not Started'),
                    'scheduled_date' => $schedDate,
                    'study_date'     => $lastOutDate,
                    'blocked_reason' => (string) ($normBlock['blocked_reason'] ?? ''),
                    'next_step'      => (string) ($normBlock['next_step'] ?? ''),
                    'missions_url'   => $schedDate !== null
                        ? add_query_arg('date', $schedDate, site_url('/dashboard/refocus/daily-missions'))
                        : site_url('/dashboard/refocus/daily-missions'),
                    'evidence_key'   => 'mission:' . $taskId . ':v' . max(1, (int) ($normBlock['objective_version'] ?? 1)),
                ];
                if ($liveOutcome === 'partial') {
                    $partialInRangeList[] = $summaryItem;
                } elseif ($liveOutcome === 'blocked') {
                    $blockedInRangeList[] = $summaryItem;
                } elseif ($liveOutcome === 'could_not_start') {
                    $couldNotStartInRangeList[] = $summaryItem;
                } elseif ($schedDate !== null && $schedDate >= $startStr && $schedDate <= $endStr) {
                    $unfinishedScheduledInRange[] = $summaryItem;
                }
            }
        }

        $manualMinsInRange = 0;
        foreach ($manualMinutesByDate as $mDate => $mins) {
            if ($mDate >= $startStr && $mDate <= $endStr) {
                $manualMinsInRange += (int) $mins;
            }
        }

        $qualifyingMissionDates = [];
        foreach ($completedByDateCount as $dKey => $evSet) {
            if (count($evSet) >= 2) {
                $qualifyingMissionDates[] = $dKey;
            }
        }

        return [
            'status'                       => 'available',
            'tasks_by_id'                  => $tasksById,
            'completion_evidence_index'    => $completionEvidenceIndex,
            'completed_count'              => count($completedInRangeMap),
            'completed_items'              => array_values($completedInRangeMap),
            'partial_count'                => count($partialInRangeList),
            'partial_items'                => $partialInRangeList,
            'blocked_count'                => count($blockedInRangeList),
            'blocked_items'                => $blockedInRangeList,
            'could_not_start_count'        => count($couldNotStartInRangeList),
            'could_not_start_items'        => $couldNotStartInRangeList,
            'unfinished_scheduled_count'   => count($unfinishedScheduledInRange),
            'unfinished_scheduled_items'   => $unfinishedScheduledInRange,
            'supporting_outcomes_count'    => count($blockedInRangeList) + count($couldNotStartInRangeList) + count($unfinishedScheduledInRange),
            'manual_reported_minutes'      => $manualMinsInRange,
            'manual_reported_formatted'    => self::formatDurationMinutes($manualMinsInRange),
            'manual_minutes_by_date'       => $manualMinutesByDate,
            'planned_allocated_minutes'    => $plannedAllocatedMinsInRng,
            'planned_allocated_formatted'  => self::formatDurationMinutes($plannedAllocatedMinsInRng),
            'qualifying_mission_dates'     => $qualifyingMissionDates,
            'other_activity_dates'         => array_keys($otherActivityDatesMap),
            'history_events'               => $historyEvents,
            'daily_missions_url'           => add_query_arg(
                'date',
                ($rangeBounds['includes_today'] ?? false) ? $rangeBounds['today_date'] : $endStr,
                site_url('/dashboard/refocus/daily-missions')
            ),
        ];
    }

    /**
     * Compute Consistency & Streak summary strictly read-only from the authoritative StudyActivityService
     * and build the per-day consistency calendar for the selected range.
     *
     * @param array<string, mixed> $rangeBounds
     * @param array<string, string> $focusQualifyingDates
     * @param array<string, string> $missionQualifyingDates
     * @param array<string, bool>   $allOtherActivityDatesMap
     * @return array<string, mixed>
     */
    protected function buildConsistencySummaryReadOnly(
        int $studentId,
        array $rangeBounds,
        ?array $focusQualifyingDates,
        ?array $missionQualifyingDates,
        array $allOtherActivityDatesMap,
        DateTimeZone $tz
    ): array {
        $tStreaks = $this->wpdb->prefix . 'cnm_streaks';
        if (!$this->tableExistsChecked($tStreaks)) {
            return [
                'status'                => 'unavailable',
                'current_streak'        => null,
                'best_streak'           => null,
                'qualifying_days_total' => null,
                'endpoint_label'        => 'Consistency data temporarily unavailable',
                'no_record_disclaimer'  => 'No recorded activity is not proof of no study.',
                'calendar_days'         => [],
            ];
        }

        $isFrozen = false;
        $this->wpdb->last_error = '';
        $streakRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$tStreaks} WHERE student_id = %d LIMIT 1",
            $studentId
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to read streak status: ' . $this->wpdb->last_error, 503);
        }
        if (is_array($streakRow)) {
            $isFrozen = !empty($streakRow['is_frozen']);
        }

        $isPartial = ($focusQualifyingDates === null || $missionQualifyingDates === null);

        // Authoritative qualifying dates from StudyActivityService merged with timezone-aware focus/mission qualifying dates
        $engineDates = $this->studyActivityService->getMeaningfulStudyDays($studentId);
        $qualifyingMap = [];
        foreach ($engineDates as $d) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d)) {
                $qualifyingMap[(string) $d] = true;
            }
        }
        if ($focusQualifyingDates !== null) {
            foreach ($focusQualifyingDates as $d) {
                $qualifyingMap[(string) $d] = true;
            }
        }
        if ($missionQualifyingDates !== null) {
            foreach ($missionQualifyingDates as $d) {
                $qualifyingMap[(string) $d] = true;
            }
        }

        $qualifyingDates = array_keys($qualifyingMap);
        sort($qualifyingDates);

        $todayStr     = (string) $rangeBounds['today_date'];
        $todayDt      = new DateTimeImmutable($todayStr . ' 00:00:00', $tz);
        $yesterdayDt  = $todayDt->modify('-1 day');
        $yesterdayStr = $yesterdayDt->format('Y-m-d');

        // Filter qualifying dates up to student's today (future dates never count toward streak)
        $validQualifyingDates = array_values(array_filter(
            $qualifyingDates,
            static fn(string $d): bool => $d <= $todayStr
        ));

        $todayQualified     = isset($qualifyingMap[$todayStr]);
        $yesterdayQualified = isset($qualifyingMap[$yesterdayStr]);

        // Calculate current streak & best streak using authoritative consecutive-day logic
        // An unfinished `today` NEVER breaks an active streak from `yesterday`.
        $currentStreak  = 0;
        $bestStreak     = 0;
        $lastActiveDate = !empty($validQualifyingDates) ? end($validQualifyingDates) : null;

        if (!empty($validQualifyingDates)) {
            // Best streak across all historical qualifying dates
            $run = 1;
            $bestStreak = 1;
            for ($i = 1, $n = count($validQualifyingDates); $i < $n; $i++) {
                $prevDt = new DateTimeImmutable($validQualifyingDates[$i - 1] . ' 00:00:00', $tz);
                $currDt = new DateTimeImmutable($validQualifyingDates[$i] . ' 00:00:00', $tz);
                $diff   = (int) $prevDt->diff($currDt)->format('%a');
                if ($diff === 1) {
                    $run++;
                } elseif ($diff > 1) {
                    $run = 1;
                }
                if ($run > $bestStreak) {
                    $bestStreak = $run;
                }
            }

            // Current streak ending on today or yesterday
            if ($todayQualified || $yesterdayQualified) {
                $anchorStr = $todayQualified ? $todayStr : $yesterdayStr;
                $cursorDt  = new DateTimeImmutable($anchorStr . ' 00:00:00', $tz);
                while (isset($qualifyingMap[$cursorDt->format('Y-m-d')])) {
                    $currentStreak++;
                    $cursorDt = $cursorDt->modify('-1 day');
                }
            }
        }

        // Explicit endpoint description (Section 4A)
        $yesterdayFmt = $yesterdayDt->format('j M');
        $todayFmt     = $todayDt->format('j M');
        if ($isPartial) {
            $endpointLabel = 'Consistency records partial (some study sources temporarily unavailable)';
            $streakState   = 'partial_records';
        } elseif ($todayQualified) {
            $endpointLabel = "Through {$todayFmt} · Qualified today";
            $streakState   = 'qualified_today';
        } elseif ($currentStreak > 0) {
            $endpointLabel = "Through {$yesterdayFmt} · Today in progress";
            $streakState   = 'today_in_progress';
        } elseif (!empty($validQualifyingDates)) {
            $lastDt = new DateTimeImmutable((string) $lastActiveDate . ' 00:00:00', $tz);
            $endpointLabel = 'Last qualifying day ' . $lastDt->format('j M') . ' · Today in progress';
            $streakState   = 'interrupted';
        } else {
            $endpointLabel = "Through {$yesterdayFmt} · Today in progress";
            $streakState   = 'no_qualifying_days_yet';
        }

        // Build per-day calendar cells for the selected range
        $calendarDays = [];
        $qualifyingInRangeCount = 0;
        $otherActivityInRangeCount = 0;

        foreach ($rangeBounds['dates'] as $dateStr) {
            $dt = new DateTimeImmutable($dateStr . ' 00:00:00', $tz);
            $isQualifying    = isset($qualifyingMap[$dateStr]) && $dateStr <= $todayStr;
            $hasOtherAct     = !empty($allOtherActivityDatesMap[$dateStr]) && $dateStr <= $todayStr;

            if ($dateStr > $todayStr) {
                $dayState  = 'future';
                $dayLabel  = 'Upcoming';
                $shortText = '—';
                $detailTxt = 'Upcoming day (not marked as missed).';
            } elseif ($dateStr === $todayStr) {
                if ($isQualifying) {
                    $dayState  = 'qualifying';
                    $dayLabel  = 'Qualified';
                    $shortText = 'Qualified';
                    $detailTxt = 'Today meets the qualifying study day criterion.';
                    $qualifyingInRangeCount++;
                } elseif ($isPartial) {
                    $dayState  = 'data_unavailable';
                    $dayLabel  = 'Data unavailable';
                    $shortText = 'Unavailable';
                    $detailTxt = 'Today is in progress, but some study activity sources are temporarily unavailable.';
                } else {
                    $dayState  = 'today_in_progress';
                    $dayLabel  = 'In progress';
                    $shortText = 'In progress';
                    $detailTxt = $hasOtherAct
                        ? 'Today is still in progress (activity recorded; not yet at qualifying threshold).'
                        : 'Today is still in progress until midnight in your timezone.';
                    if ($hasOtherAct) {
                        $otherActivityInRangeCount++;
                    }
                }
            } else {
                if ($isQualifying) {
                    $dayState  = 'qualifying';
                    $dayLabel  = 'Qualified';
                    $shortText = 'Qualified';
                    $detailTxt = 'Met qualifying study day criterion.';
                    $qualifyingInRangeCount++;
                } elseif ($isPartial) {
                    $dayState  = 'data_unavailable';
                    $dayLabel  = 'Data unavailable';
                    $shortText = 'Unavailable';
                    $detailTxt = 'Study activity records are temporarily unavailable for this date.';
                } elseif ($hasOtherAct) {
                    $dayState  = 'other_activity';
                    $dayLabel  = 'Other activity';
                    $shortText = 'Activity';
                    $detailTxt = 'Recorded activity that did not reach the full qualifying day threshold.';
                    $otherActivityInRangeCount++;
                } else {
                    $dayState  = 'no_record';
                    $dayLabel  = 'No record';
                    $shortText = 'No record';
                    $detailTxt = 'No recorded activity on this date (not proof of no study).';
                }
            }

            $calendarDays[] = [
                'date'             => $dateStr,
                'day_short'        => $dt->format('D'),
                'day_num'          => $dt->format('j'),
                'month_short'      => $dt->format('M'),
                'formatted'        => $dt->format('D, j M'),
                'state'            => $dayState,
                'label'            => $dayLabel,
                'short_text'       => $shortText,
                'detail'           => $detailTxt,
                'is_today'         => ($dateStr === $todayStr),
                'is_future'        => ($dateStr > $todayStr),
                'is_qualifying'    => $isQualifying,
                'has_other_record' => $hasOtherAct,
            ];
        }

        return [
            'status'                     => $isPartial ? 'partial' : 'available',
            'current_streak'             => $currentStreak,
            'best_streak'                => $bestStreak,
            'qualifying_days_total'      => count($validQualifyingDates),
            'qualifying_days_in_range'   => $qualifyingInRangeCount,
            'other_activity_in_range'    => $otherActivityInRangeCount,
            'today_qualified'            => $todayQualified,
            'is_frozen'                  => $isFrozen,
            'last_active_date'           => $lastActiveDate,
            'streak_state'               => $streakState,
            'endpoint_label'             => $endpointLabel,
            'no_record_disclaimer'       => 'No recorded activity is not proof of no study.',
            'how_counted'                => [
                'title'   => 'How this is counted',
                'summary' => 'A calendar day in your timezone qualifies when at least one of the following is recorded:',
                'rules'   => [
                    'At least 25 minutes of completed or finished-early Focus Block time attributed to that date.',
                    'At least 2 Daily Missions marked completed for that study date.',
                    'At least 1 practice or mock test submitted on that date.',
                    'A completed daily RISE routine.',
                ],
                'notes'   => [
                    'An unfinished today never breaks your current streak.',
                    'Other recorded activity (such as a shorter Focus Block, 1 completed mission, or a partial/blocked outcome) is shown with a distinct neutral marker.',
                    'No recorded activity means nothing was logged in the workspace on that date—it is not proof that you did not study.',
                ],
            ],
            'calendar_legend'            => [
                ['state' => 'qualifying',        'label' => 'Qualifying day'],
                ['state' => 'other_activity',    'label' => 'Other recorded activity'],
                ['state' => 'today_in_progress', 'label' => 'Today · In progress'],
                ['state' => 'no_record',         'label' => 'No record'],
                ['state' => 'future',            'label' => 'Upcoming'],
            ],
            'calendar_days'              => $calendarDays,
        ];
    }

    /**
     * Load independent, assisted, and solution-viewed practice evidence + reassessments & Mock Autopsy
     * strictly read-only, enforcing canonical denominator rules (`independent_correct / independent_answered`).
     *
     * @param array<string, mixed> $rangeBounds
     * @return array<string, mixed>
     */
    protected function loadPracticeAndAssessmentEvidenceReadOnly(int $studentId, array $rangeBounds): array
    {
        $startStr = (string) $rangeBounds['start_date'];
        $endStr   = (string) $rangeBounds['end_date'];

        $tAttempts   = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        $tCheckpoints = $this->wpdb->prefix . 'cnm_learning_checkpoints';
        $tReassess   = $this->wpdb->prefix . 'cnm_practice_reassessments';
        $tReassAtt   = $this->wpdb->prefix . 'cnm_practice_reassessment_attempts';
        $tAutopsies  = $this->wpdb->prefix . 'cnm_mock_autopsies';

        if (!$this->tableExistsChecked($tAttempts) || !$this->tableExistsChecked($tAutopsies)) {
            return [
                'status'                       => 'unavailable',
                'error_message'                => 'Practice and assessment records are temporarily unavailable.',
                'independent_correct'          => null,
                'independent_denominator'      => null,
                'independent_summary_label'    => 'Practice records temporarily unavailable',
                'assisted_attempts_count'      => null,
                'assisted_summary_label'       => null,
                'solution_viewed_count'        => null,
                'solution_summary_label'       => null,
                'overlap_hint_and_solution'    => 0,
                'denominator_policy_note'      => '',
                'autopsies_completed_in_range' => null,
                'autopsies_in_progress_count'  => null,
                'reassessments_passed_in_rng'  => null,
                'reassessments_pending_count'  => null,
                'other_activity_dates'         => [],
                'attempt_summaries'            => [],
                'autopsy_summaries'            => [],
            ];
        }

        $independentCorrect   = 0;
        $independentIncorrect = 0;
        $assistedCount        = 0;
        $solutionViewedCount  = 0;
        $overlapHintAndSol    = 0;
        $unansweredCount      = 0;
        $completedAttemptsCnt = 0;
        $attemptSummaries     = [];
        $otherActivityDates   = [];
        $practiceRepo         = new PracticeLoopRepository($this->wpdb);

        if ($this->tableExistsChecked($tAttempts)) {
            $this->wpdb->last_error = '';
            $joinChk = $this->tableExistsChecked($tCheckpoints)
                ? "LEFT JOIN {$tCheckpoints} lc ON lc.id = ca.checkpoint_id"
                : '';
            $selTitle = $joinChk !== '' ? ', lc.title AS checkpoint_title, lc.lesson_id AS lc_lesson_id' : '';
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT ca.*{$selTitle}
                   FROM {$tAttempts} ca
                   {$joinChk}
                  WHERE ca.student_id = %d AND ca.status = 'completed'
                  ORDER BY COALESCE(ca.submitted_at, ca.updated_at, ca.created_at) DESC, ca.id DESC",
                $studentId
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to read checkpoint attempts: ' . $this->wpdb->last_error, 503);
            }

            foreach ($rows ?: [] as $row) {
                $attId = (int) ($row['id'] ?? 0);
                $chkId = (int) ($row['checkpoint_id'] ?? 0);
                $attNo = max(1, (int) ($row['attempt_number'] ?? 1));
                $subAt = (string) ($row['submitted_at'] ?? ($row['started_at'] ?? ''));
                $studyDate = substr($subAt, 0, 10);
                if ($studyDate !== '') {
                    $otherActivityDates[$studyDate] = true;
                }

                $detailed = [];
                if (!empty($row['detailed_results']) && is_string($row['detailed_results'])) {
                    $dec = json_decode($row['detailed_results'], true);
                    if (is_array($dec)) {
                        $detailed = $dec;
                    }
                }

                $summary = $practiceRepo->buildSummary($studentId, $chkId, $attNo, $detailed);
                $counts  = is_array($summary['counts'] ?? null) ? $summary['counts'] : [];
                $indCorr = (int) ($counts['independent_correct'] ?? ($summary['independent_correct'] ?? 0));
                $indInc  = (int) ($counts['independent_incorrect'] ?? ($summary['independent_incorrect'] ?? 0));
                $indDen  = $indCorr + $indInc;
                $unans   = (int) ($counts['unanswered'] ?? ($summary['unanswered_count'] ?? 0));

                // Count assisted (hint_viewed), solution_viewed, and overlap (both hint & solution viewed)
                $assCnt  = 0;
                $solCnt  = 0;
                $bothCnt = 0;
                $qList   = is_array($summary['questions'] ?? null) ? $summary['questions'] : [];
                if (!empty($qList)) {
                    foreach ($qList as $qRow) {
                        $h = !empty($qRow['hint_viewed']);
                        $s = !empty($qRow['solution_viewed']);
                        if ($h) {
                            $assCnt++;
                        }
                        if ($s) {
                            $solCnt++;
                        }
                        if ($h && $s) {
                            $bothCnt++;
                        }
                    }
                } else {
                    $assCnt = (int) ($counts['assisted_correct'] ?? 0) + (int) ($counts['assisted_incorrect'] ?? 0);
                    $solCnt = (int) ($counts['solution_viewed_correct'] ?? 0) + (int) ($counts['solution_viewed_incorrect'] ?? 0);
                }

                $attItem = [
                    'attempt_id'              => $attId,
                    'checkpoint_id'           => $chkId,
                    'attempt_number'          => $attNo,
                    'title'                   => !empty($row['checkpoint_title']) ? (string) $row['checkpoint_title'] : ('Checkpoint #' . $chkId),
                    'lesson_id'               => (int) ($row['lc_lesson_id'] ?? ($row['lesson_id'] ?? 0)),
                    'submitted_at'            => $subAt,
                    'study_date'              => $studyDate,
                    'independent_correct'     => $indCorr,
                    'independent_incorrect'   => $indInc,
                    'independent_denominator' => $indDen,
                    'assisted_count'          => $assCnt,
                    'solution_viewed_count'   => $solCnt,
                    'overlap_hint_solution'   => $bothCnt,
                    'unanswered_count'        => $unans,
                    'total_questions'         => (int) ($summary['total_questions'] ?? count($detailed)),
                    'evidence_key'            => 'checkpoint:' . $attId,
                    'autopsy_url'             => add_query_arg('attempt_key', 'chk_' . $attId, site_url('/dashboard/refocus/mock-autopsy')),
                ];

                $attemptSummaries[] = $attItem;

                if ($studyDate >= $startStr && $studyDate <= $endStr) {
                    $completedAttemptsCnt++;
                    $independentCorrect   += $indCorr;
                    $independentIncorrect += $indInc;
                    $assistedCount        += $assCnt;
                    $solutionViewedCount  += $solCnt;
                    $overlapHintAndSol    += $bothCnt;
                    $unansweredCount      += $unans;
                }
            }
        }

        // Reassessments
        $reassessPendingCount  = 0;
        $reassessPassedInRng   = 0;
        $reassessFailedInRng   = 0;
        $reassessmentItems     = [];
        $reassessAttemptEvents = [];

        if ($this->tableExistsChecked($tReassess)) {
            $this->wpdb->last_error = '';
            $rRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$tReassess} WHERE student_id = %d ORDER BY id DESC",
                $studentId
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to read practice reassessments: ' . $this->wpdb->last_error, 503);
            }
            foreach ($rRows ?: [] as $rRow) {
                $rStatus = (string) ($rRow['status'] ?? 'pending');
                $passedAt = (string) ($rRow['passed_at'] ?? '');
                $passedDate = substr($passedAt, 0, 10);
                if ($rStatus !== 'passed') {
                    $reassessPendingCount++;
                } elseif ($passedDate >= $startStr && $passedDate <= $endStr) {
                    $reassessPassedInRng++;
                    $otherActivityDates[$passedDate] = true;
                }
                $reassessmentItems[(int) $rRow['id']] = $rRow;
            }
        }

        if ($this->tableExistsChecked($tReassAtt)) {
            $this->wpdb->last_error = '';
            $raRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$tReassAtt} WHERE student_id = %d ORDER BY created_at DESC, id DESC",
                $studentId
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to read reassessment attempts: ' . $this->wpdb->last_error, 503);
            }
            foreach ($raRows ?: [] as $raRow) {
                $raDate = substr((string) ($raRow['created_at'] ?? ''), 0, 10);
                if ($raDate !== '') {
                    $otherActivityDates[$raDate] = true;
                }
                if ($raDate >= $startStr && $raDate <= $endStr && empty($raRow['is_correct'])) {
                    $reassessFailedInRng++;
                }
                $reassessAttemptEvents[] = $raRow;
            }
        }

        // Mock Autopsies
        $autopsiesCompletedInRange = 0;
        $autopsiesInProgressCount  = 0;
        $autopsySummaries          = [];
        if ($this->tableExistsChecked($tAutopsies)) {
            $this->wpdb->last_error = '';
            $aRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$tAutopsies} WHERE student_id = %d ORDER BY COALESCE(reviewed_at, updated_at, created_at) DESC, id DESC",
                $studentId
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to read Mock Autopsy records: ' . $this->wpdb->last_error, 503);
            }
            foreach ($aRows ?: [] as $aRow) {
                $aStatus = strtolower((string) ($aRow['status'] ?? 'in_progress'));
                $revAt   = (string) ($aRow['reviewed_at'] ?? ($aRow['updated_at'] ?? ($aRow['created_at'] ?? '')));
                $revDate = substr($revAt, 0, 10);
                if ($revDate !== '') {
                    $otherActivityDates[$revDate] = true;
                }
                if ($aStatus === 'completed') {
                    if ($revDate >= $startStr && $revDate <= $endStr) {
                        $autopsiesCompletedInRange++;
                    }
                } else {
                    $autopsiesInProgressCount++;
                }

                $attKey = !empty($aRow['checkpoint_attempt_id'])
                    ? ('chk_' . (int) $aRow['checkpoint_attempt_id'])
                    : (!empty($aRow['score_id']) ? ('score_' . (int) $aRow['score_id']) : '');
                $corrs = [];
                if (!empty($aRow['selected_corrections_json']) && is_string($aRow['selected_corrections_json'])) {
                    $dec = json_decode($aRow['selected_corrections_json'], true);
                    if (is_array($dec)) {
                        $corrs = $dec;
                    }
                }
                $autopsySummaries[] = [
                    'id'                    => (int) $aRow['id'],
                    'autopsy_uid'           => (string) ($aRow['autopsy_uid'] ?? ''),
                    'attempt_key'           => $attKey,
                    'status'                => $aStatus,
                    'reviewed_at'           => $revAt,
                    'study_date'            => $revDate,
                    'corrections_count'     => count($corrs),
                    'version'               => max(1, (int) ($aRow['version'] ?? 1)),
                    'evidence_key'          => 'autopsy:' . ($aRow['autopsy_uid'] ?: $aRow['id']),
                    'url'                   => $attKey !== ''
                        ? add_query_arg('attempt_key', $attKey, site_url('/dashboard/refocus/mock-autopsy'))
                        : site_url('/dashboard/refocus/mock-autopsy'),
                ];
            }
        }

        $independentDenominator = $independentCorrect + $independentIncorrect;

        return [
            'status'                       => 'available',
            'icon_type'                    => 'neutral_assessment',
            'completed_attempts_in_range'  => $completedAttemptsCnt,
            'independent_correct'          => $independentCorrect,
            'independent_incorrect'        => $independentIncorrect,
            'independent_denominator'      => $independentDenominator,
            'independent_summary_label'    => $independentDenominator > 0
                ? sprintf('%d / %d correct independently (%d %s)', $independentCorrect, $independentDenominator, $independentDenominator, $independentDenominator === 1 ? 'question' : 'questions')
                : 'No independent questions answered in selected range',
            'assisted_attempts_count'      => $assistedCount,
            'assisted_summary_label'       => sprintf('%d assisted %s (hint viewed before answering)', $assistedCount, $assistedCount === 1 ? 'attempt' : 'attempts'),
            'solution_viewed_count'        => $solutionViewedCount,
            'solution_summary_label'       => sprintf('%d solution %s before answering', $solutionViewedCount, $solutionViewedCount === 1 ? 'view' : 'views'),
            'overlap_hint_and_solution'    => $overlapHintAndSol,
            'unanswered_count'             => $unansweredCount,
            'denominator_policy_note'      => 'Independent accuracy counts only questions answered without hints or solution views. Assisted and solution-viewed questions are reported separately.',
            'reassessments_passed_in_rng'  => $reassessPassedInRng,
            'reassessments_failed_in_rng'  => $reassessFailedInRng,
            'reassessments_pending_count'  => $reassessPendingCount,
            'autopsies_completed_in_range' => $autopsiesCompletedInRange,
            'autopsies_in_progress_count'  => $autopsiesInProgressCount,
            'attempt_summaries'            => $attemptSummaries,
            'reassessment_items'           => $reassessmentItems,
            'reassessment_attempts'        => $reassessAttemptEvents,
            'autopsy_summaries'            => $autopsySummaries,
            'other_activity_dates'         => array_keys($otherActivityDates),
            'mock_autopsy_url'             => site_url('/dashboard/refocus/mock-autopsy'),
        ];
    }

    /**
     * Load Student-reported Topic Rating Changes (`rank_snapshot`), Strategy Session Trials/Follow-ups,
     * Weekly Reviews, and Blueprint Planning handoffs strictly read-only.
     *
     * @param array<string, mixed> $rangeBounds
     * @return array<string, mixed>
     */
    protected function loadStudentReportedAndReviewEvidenceReadOnly(int $studentId, array $rangeBounds, bool $isParentViewer = false): array
    {
        $startStr = (string) $rangeBounds['start_date'];
        $endStr   = (string) $rangeBounds['end_date'];
        $otherActivityDates = [];

        // 1. Rank Snapshot topic rating changes (always labelled Student-reported)
        $ratingChangesInRange = [];
        $allRatingChanges     = [];
        $rankStatus           = 'available';
        try {
            $this->wpdb->last_error = '';
            $rankState = $this->toolRepo->getCurrentState($studentId, 'rank_snapshot', 'default');
            if (!empty($this->wpdb->last_error)) {
                throw new RuntimeException($this->wpdb->last_error);
            }
            $rData = ($rankState !== null && is_array($rankState->data_decoded ?? null)) ? $rankState->data_decoded : [];

            $rawHistory = is_array($rData['rating_history'] ?? null) ? $rData['rating_history'] : [];
            foreach ($rawHistory as $idx => $rh) {
                if (!is_array($rh)) {
                    continue;
                }
                $ts = (string) ($rh['updated_at'] ?? ($rh['recorded_at'] ?? ''));
                $dStr = substr($ts, 0, 10);
                if ($dStr !== '') {
                    $otherActivityDates[$dStr] = true;
                }
                $tKey = (string) ($rh['topic_key'] ?? ($rh['item_id'] ?? ($rh['chapter'] ?? 'topic_' . $idx)));
                $changeItem = [
                    'change_id'      => 'rs_' . md5($tKey . '_' . $ts . '_' . $idx),
                    'topic_key'      => $tKey,
                    'title'          => (string) ($rh['title'] ?? ($rh['chapter'] ?? ucwords(str_replace(['_', '-'], ' ', $tKey)))),
                    'subject'        => (string) ($rh['subject'] ?? 'General'),
                    'previous_grade' => isset($rh['previous_grade']) && $rh['previous_grade'] !== '' ? (string) $rh['previous_grade'] : null,
                    'current_grade'  => (string) ($rh['current_grade'] ?? ($rh['grade'] ?? '')),
                    'recorded_at'    => $ts,
                    'study_date'     => $dStr,
                    'badge_label'    => 'Student-reported',
                    'evidence_key'   => 'rank_snapshot:' . rawurlencode($tKey),
                    'url'            => site_url('/dashboard/refocus/rank-snapshot'),
                ];
                $allRatingChanges[] = $changeItem;
                if ($dStr >= $startStr && $dStr <= $endStr) {
                    $ratingChangesInRange[] = $changeItem;
                }
            }

            if (empty($allRatingChanges) && isset($rData['chapters']) && is_array($rData['chapters'])) {
                foreach ($rData['chapters'] as $cKey => $cInfo) {
                    if (!is_array($cInfo)) {
                        continue;
                    }
                    $ts   = (string) ($cInfo['updated_at'] ?? '');
                    $dStr = substr($ts, 0, 10);
                    if ($dStr !== '') {
                        $otherActivityDates[$dStr] = true;
                    }
                    $changeItem = [
                        'change_id'      => 'rs_chap_' . md5((string) $cKey),
                        'topic_key'      => (string) $cKey,
                        'title'          => (string) ($cInfo['title'] ?? ucwords(str_replace(['_', '-'], ' ', (string) $cKey))),
                        'subject'        => (string) ($cInfo['subject'] ?? 'General'),
                        'previous_grade' => isset($cInfo['previous_grade']) ? (string) $cInfo['previous_grade'] : null,
                        'current_grade'  => (string) ($cInfo['grade'] ?? ($cInfo['current_grade'] ?? '')),
                        'recorded_at'    => $ts,
                        'study_date'     => $dStr,
                        'badge_label'    => 'Student-reported',
                        'evidence_key'   => 'rank_snapshot:' . rawurlencode((string) $cKey),
                        'url'            => site_url('/dashboard/refocus/rank-snapshot'),
                    ];
                    $allRatingChanges[] = $changeItem;
                    if ($dStr >= $startStr && $dStr <= $endStr) {
                        $ratingChangesInRange[] = $changeItem;
                    }
                }
            }
        } catch (Throwable $e) {
            $rankStatus = 'unavailable';
        }

        // 2. Strategy Sessions applications, trials & follow-ups (always labelled Student-reported)
        $tStratApps = $this->wpdb->prefix . 'cnm_strategy_applications';
        $strategyInRange = [];
        $allStrategyApps = [];
        $strategyStatus  = 'available';
        try {
            if ($this->tableExistsChecked($tStratApps)) {
                $this->wpdb->last_error = '';
                $sRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT * FROM {$tStratApps} WHERE student_id = %d AND exercise_status = 'saved' ORDER BY updated_at DESC, id DESC",
                    $studentId
                ), ARRAY_A);
                if (!empty($this->wpdb->last_error)) {
                    throw new RuntimeException($this->wpdb->last_error);
                }
                foreach ($sRows ?: [] as $sRow) {
                    $appUid   = (string) ($sRow['application_uid'] ?? '');
                    $recAt    = (string) ($sRow['follow_up_recorded_at'] ?? ($sRow['tried_reported_at'] ?? ($sRow['updated_at'] ?? ($sRow['created_at'] ?? ''))));
                    $actDate  = (string) ($sRow['explicit_target_date'] ?? ($sRow['target_date'] ?? substr($recAt, 0, 10)));
                    if ($actDate === '') {
                        $actDate = substr($recAt, 0, 10);
                    }
                    if ($actDate !== '') {
                        $otherActivityDates[$actDate] = true;
                    }
                    $sItem = [
                        'application_uid'          => $appUid,
                        'session_id'               => (int) ($sRow['session_id'] ?? 0),
                        'method_title'             => (string) ($sRow['method_title'] ?: ($sRow['session_title_snapshot'] ?: 'Strategy Method')),
                        'session_title'            => (string) ($sRow['session_title_snapshot'] ?? 'Strategy Session'),
                        'application_status'       => (string) ($sRow['application_status'] ?? 'chosen'),
                        'feedback_outcome'         => $sRow['feedback_outcome'] ?? null,
                        'is_student_reported_trial'=> !empty($sRow['is_student_reported_trial']),
                        'tried_reported_at'        => $sRow['tried_reported_at'] ?? null,
                        'follow_up_recorded_at'    => $sRow['follow_up_recorded_at'] ?? null,
                        'follow_up_change_note'    => $isParentViewer ? null : (string) ($sRow['follow_up_change_note'] ?? ''),
                        'chosen_action_text'       => $isParentViewer ? null : (string) ($sRow['chosen_action_text'] ?? ''),
                        'linked_task_id'           => $sRow['linked_task_id'] ?? null,
                        'study_date'               => $actDate,
                        'recorded_at'              => $recAt,
                        'badge_label'              => 'Student-reported',
                        'evidence_key'             => 'strategy:' . $appUid,
                        'url'                      => site_url('/dashboard/refocus/strategy-sessions'),
                    ];
                    $allStrategyApps[] = $sItem;
                    $recDate = substr($recAt, 0, 10);
                    if (($actDate >= $startStr && $actDate <= $endStr) || ($recDate >= $startStr && $recDate <= $endStr)) {
                        $strategyInRange[] = $sItem;
                    }
                }
            } else {
                $strategyStatus = 'not_configured';
            }
        } catch (Throwable $e) {
            $strategyStatus = 'unavailable';
        }

        // 3. Weekly Reviews completed
        $tReviews = $this->wpdb->prefix . 'cnm_weekly_reviews';
        $reviewsInRange = [];
        $allReviews     = [];
        $reviewsStatus  = 'available';
        try {
            if ($this->tableExistsChecked($tReviews)) {
                $this->wpdb->last_error = '';
                $wRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT * FROM {$tReviews} WHERE student_id = %d AND review_status = 'completed' ORDER BY COALESCE(completed_at, updated_at) DESC, id DESC",
                    $studentId
                ), ARRAY_A);
                if (!empty($this->wpdb->last_error)) {
                    throw new RuntimeException($this->wpdb->last_error);
                }
                foreach ($wRows ?: [] as $wRow) {
                    $wKey   = (string) ($wRow['week_key'] ?? '');
                    $compAt = (string) ($wRow['completed_at'] ?? ($wRow['updated_at'] ?? ''));
                    $cDate  = substr($compAt, 0, 10);
                    if ($cDate !== '') {
                        $otherActivityDates[$cDate] = true;
                    }
                    $applied = [];
                    if (!empty($wRow['applied_adjustments_json']) && is_string($wRow['applied_adjustments_json'])) {
                        $dec = json_decode($wRow['applied_adjustments_json'], true);
                        if (is_array($dec)) {
                            $applied = $dec;
                        }
                    }
                    $amendments = [];
                    if (!empty($wRow['amendments_json']) && is_string($wRow['amendments_json'])) {
                        $decA = json_decode($wRow['amendments_json'], true);
                        if (is_array($decA)) {
                            $amendments = $decA;
                        }
                    }
                    $wItem = [
                        'id'                => (int) $wRow['id'],
                        'week_key'          => $wKey,
                        'week_start_date'   => (string) ($wRow['week_start_date'] ?? ''),
                        'week_end_date'     => (string) ($wRow['week_end_date'] ?? ''),
                        'completed_at'      => $compAt,
                        'study_date'        => $cDate,
                        'applied_count'     => count($applied),
                        'amendments_count'  => count($amendments),
                        'version'           => max(1, (int) ($wRow['version'] ?? 1)),
                        'evidence_key'      => 'weekly_review:' . $wKey,
                        'url'               => add_query_arg('week_key', $wKey, site_url('/dashboard/refocus/weekly-review')),
                    ];
                    $allReviews[] = $wItem;
                    if ($cDate >= $startStr && $cDate <= $endStr) {
                        $reviewsInRange[] = $wItem;
                    }
                }
            } else {
                $reviewsStatus = 'not_configured';
            }
        } catch (Throwable $e) {
            $reviewsStatus = 'unavailable';
        }

        return [
            'topic_rating_changes' => [
                'status'       => $rankStatus,
                'badge_label'  => 'Student-reported',
                'in_range'     => $ratingChangesInRange,
                'all'          => $allRatingChanges,
                'count'        => count($ratingChangesInRange),
                'policy_note'  => 'Topic ratings are student self-assessments and are never treated as verified academic mastery.',
                'url'          => site_url('/dashboard/refocus/rank-snapshot'),
            ],
            'strategy_applications' => [
                'status'       => $strategyStatus,
                'badge_label'  => 'Student-reported',
                'in_range'     => $strategyInRange,
                'all'          => $allStrategyApps,
                'count'        => count($strategyInRange),
                'url'          => site_url('/dashboard/refocus/strategy-sessions'),
            ],
            'weekly_reviews' => [
                'status'       => $reviewsStatus,
                'in_range'     => $reviewsInRange,
                'all'          => $allReviews,
                'count'        => count($reviewsInRange),
                'url'          => site_url('/dashboard/refocus/weekly-review'),
            ],
            'blueprint_planning' => [
                'status'          => 'available',
                'limitation_note' => '90-Day Blueprint milestone criteria are evaluated dynamically against live tasks and checkpoints rather than stored as historical milestone-completion timestamps.',
                'url'             => site_url('/dashboard/refocus/blueprint'),
            ],
            'other_activity_dates' => array_keys($otherActivityDates),
        ];
    }

    /**
     * Load Rewards Earned and Reversals from the authoritative `wp_cnm_xp_transactions` ledger strictly read-only.
     *
     * @param array<string, mixed> $rangeBounds
     * @return array<string, mixed>
     */
    protected function loadRewardsLedgerReadOnly(int $studentId, array $rangeBounds): array
    {
        $tXp = $this->wpdb->prefix . 'cnm_xp_transactions';
        if (!$this->tableExistsChecked($tXp)) {
            return [
                'status'                => 'unavailable',
                'error_message'         => 'XP ledger is temporarily unavailable.',
                'lifetime_net_xp'       => null,
                'range_earned_xp'       => null,
                'range_reversed_xp'     => null,
                'range_net_xp'          => null,
                'reversed_count'        => null,
                'transactions'          => [],
                'by_source_key'         => [],
            ];
        }

        $this->wpdb->last_error = '';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$tXp} WHERE student_id = %d ORDER BY earned_at DESC, transaction_id DESC",
            $studentId
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to read XP transactions ledger: ' . $this->wpdb->last_error, 503);
        }

        $startStr = (string) $rangeBounds['start_date'];
        $endStr   = (string) $rangeBounds['end_date'];

        $lifetimeNetXp   = 0;
        $rangeEarnedXp   = 0;
        $rangeReversedXp = 0;
        $reversedCount   = 0;
        $transactions    = [];
        $bySourceKey     = []; // "{$sourceType}:{$sourceId}" => array

        // Index reversal rows by reverses_transaction_id and source_id
        $reversalsByOrigId = [];
        $reversalsBySource = [];
        foreach ($rows ?: [] as $r) {
            $amt   = (int) ($r['xp_amount'] ?? 0);
            $sType = (string) ($r['source_type'] ?? '');
            $sId   = (string) ($r['source_id'] ?? '');
            if ($amt < 0 || str_ends_with($sType, '_reversal')) {
                if (!empty($r['reverses_transaction_id'])) {
                    $reversalsByOrigId[(int) $r['reverses_transaction_id']] = $r;
                }
                $baseType = preg_replace('/_reversal$/', '', $sType);
                $reversalsBySource["{$baseType}:{$sId}"] = $r;
            }
        }

        foreach ($rows ?: [] as $row) {
            $txnId     = (int) ($row['transaction_id'] ?? 0);
            $sType     = (string) ($row['source_type'] ?? '');
            $sId       = (string) ($row['source_id'] ?? '');
            $amt       = (int) ($row['xp_amount'] ?? 0);
            $earnedAt  = (string) ($row['earned_at'] ?? '');
            $earnedDay = substr($earnedAt, 0, 10);

            $lifetimeNetXp += $amt;

            $isReversalEntry = ($amt < 0 || str_ends_with($sType, '_reversal'));
            $linkedRev       = $reversalsByOrigId[$txnId] ?? ($reversalsBySource["{$sType}:{$sId}"] ?? null);
            $isReversedOrig  = !$isReversalEntry && (!empty($row['is_reversed']) || $linkedRev !== null);

            if ($isReversedOrig) {
                $reversedCount++;
            }

            if ($earnedDay >= $startStr && $earnedDay <= $endStr) {
                if ($amt > 0) {
                    $rangeEarnedXp += $amt;
                } elseif ($amt < 0) {
                    $rangeReversedXp += abs($amt);
                }
            }

            $txnItem = [
                'transaction_id'          => $txnId,
                'source_type'             => $sType,
                'source_label'            => self::formatSourceToolLabel($sType),
                'source_id'               => $sId,
                'xp_amount'               => $amt,
                'xp_formatted'            => ($amt >= 0 ? '+' : '') . $amt . ' XP',
                'earned_at'               => $earnedAt,
                'study_date'              => $earnedDay,
                'is_reversal_entry'       => $isReversalEntry,
                'is_reversed_original'    => $isReversedOrig,
                'reversed_at'             => $row['reversed_at'] ?? ($linkedRev['earned_at'] ?? null),
                'reversal_reason'         => $row['reversal_reason'] ?? ($linkedRev['reversal_reason'] ?? null),
                'reverses_transaction_id' => !empty($row['reverses_transaction_id']) ? (int) $row['reverses_transaction_id'] : null,
                'linked_reversal_txn_id'  => $linkedRev !== null ? (int) $linkedRev['transaction_id'] : null,
                'evidence_key'            => 'xp_txn:' . $txnId,
            ];

            $transactions[] = $txnItem;
            if (!$isReversalEntry) {
                $bySourceKey["{$sType}:{$sId}"] = $txnItem;
            }
        }

        return [
            'status'             => 'available',
            'lifetime_net_xp'    => max(0, $lifetimeNetXp),
            'range_earned_xp'    => $rangeEarnedXp,
            'range_reversed_xp'  => $rangeReversedXp,
            'range_net_xp'       => $rangeEarnedXp - $rangeReversedXp,
            'reversed_count'     => $reversedCount,
            'transactions'       => array_slice($transactions, 0, 50),
            'all_transactions'   => $transactions,
            'by_source_key'      => $bySourceKey,
            'policy_note'        => 'Rewards reflect authoritative XP ledger transactions and reversals. Viewing, favouriting, or adding a personal win awards 0 XP.',
        ];
    }

    /**
     * Format canonical source_tool identifier into a clear UI label.
     */
    public static function formatSourceToolLabel(string $sourceTool): string
    {
        $norm = strtolower(trim(preg_replace('/_reversal$/', '', $sourceTool)));
        return match ($norm) {
            'focus_blocks', 'focus_block', 'focus_session' => 'Focus Blocks',
            'daily_missions', 'daily_mission', 'mission_completion' => 'Daily Missions',
            'reinforce', 'practice_mastery', 'learning_checkpoint', 'checkpoint' => 'REINFORCE Practice',
            'mock_autopsy' => 'Mock Autopsy',
            'weekly_review' => 'Weekly Review',
            'strategy_sessions', 'strategy_session' => 'Strategy Sessions',
            'rank_snapshot' => 'Rank Snapshot',
            'blueprint', '90_day_blueprint' => '90-Day Blueprint',
            'weekly_planner', 'power_planner', 'study_planner' => 'Weekly Planner',
            'personal', 'manual', 'personal_win' => 'Personal Win',
            default => ucwords(str_replace(['_', '-'], ' ', $norm ?: 'Workspace')),
        };
    }

    /**
     * Load and enrich Win Vault achievements (`wp_cnm_win_vault`) strictly read-only.
     *
     * Enforces:
     * - Deduplication across `event_key` and canonical source identity.
     * - Clear separation between `Recorded achievement` (same neutral blue badge everywhere)
     *   and `Student-reported` personal wins (`is_personal_win = 1` or `source_tool IN ('personal', 'manual')`).
     * - Original completion/version evidence preservation vs current live source validity/correction state
     *   (`valid`, `corrected`, `superseded`, `reward_reversed`, `evidence_unavailable`).
     * - Existing awarded reward shown ONLY where actually recorded (`xp_earned > 0` for reward-bearing
     *   achievements, verified against `wp_cnm_xp_transactions` when available; always `0` for personal wins).
     * - Parent view strips personal wins, `private_note`, and `why_it_mattered`.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $plannerData
     * @param array<string, mixed> $focusData
     * @param array<string, mixed> $rewardsData
     * @return array<string, mixed>
     */
    protected function loadWinVaultReadOnly(
        int $studentId,
        bool $isParentViewer,
        array $query,
        array $plannerData,
        array $focusData,
        array $rewardsData
    ): array {
        $tWins = $this->wpdb->prefix . 'cnm_win_vault';
        if (!$this->tableExistsChecked($tWins)) {
            return [
                'status'              => 'unavailable',
                'error_message'       => 'Win Vault records are temporarily unavailable.',
                'total_all_count'     => null,
                'recorded_count'      => null,
                'personal_count'      => null,
                'favourites_count'    => null,
                'filtered_count'      => null,
                'page'                => 1,
                'per_page'            => 12,
                'total_pages'         => 1,
                'items'               => [],
                'all_items'           => [],
                'suggested_win'       => null,
                'other_activity_dates'=> [],
                'filters'             => [
                    'search'          => '',
                    'source'          => 'all',
                    'date_from'       => '',
                    'date_to'         => '',
                    'favourites_only' => false,
                    'sort'            => 'recent',
                ],
            ];
        }

        $this->wpdb->last_error = '';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$tWins} WHERE student_id = %d AND deleted_at IS NULL ORDER BY win_id DESC",
            $studentId
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to read Win Vault records: ' . $this->wpdb->last_error, 503);
        }

        $tasksById      = is_array($plannerData['tasks_by_id'] ?? null) ? $plannerData['tasks_by_id'] : [];
        $compEvIndex    = is_array($plannerData['completion_evidence_index'] ?? null) ? $plannerData['completion_evidence_index'] : [];
        $xpBySourceKey  = is_array($rewardsData['by_source_key'] ?? null) ? $rewardsData['by_source_key'] : [];
        $focusById      = [];
        foreach ((array) ($focusData['all_eligible_sessions'] ?? []) as $fs) {
            if (!empty($fs['session_id'])) {
                $focusById[(int) $fs['session_id']] = $fs;
            }
        }

        $seenEventKeys      = [];
        $allItems           = [];
        $otherActivityDates = [];
        $recordedCount      = 0;
        $personalCount      = 0;
        $favouritesCount    = 0;

        foreach ($rows ?: [] as $row) {
            $winId      = (int) ($row['win_id'] ?? 0);
            $eventKey   = trim((string) ($row['event_key'] ?? ''));
            $dedupKey   = $eventKey !== '' ? $eventKey : ('win_id:' . $winId);
            if (isset($seenEventKeys[$dedupKey])) {
                continue;
            }
            $seenEventKeys[$dedupKey] = true;

            $sourceTool  = strtolower(trim((string) ($row['source_tool'] ?? 'general')));
            $sourceEvent = strtolower(trim((string) ($row['source_event'] ?? 'action_completed')));
            $isPersonal  = !empty($row['is_personal_win']) || in_array($sourceTool, ['personal', 'manual', 'personal_win'], true);

            // Parent view strictly excludes personal wins
            if ($isParentViewer && $isPersonal) {
                continue;
            }

            $meta = [];
            if (!empty($row['metadata_json']) && is_string($row['metadata_json'])) {
                $dec = json_decode($row['metadata_json'], true);
                if (is_array($dec)) {
                    $meta = $dec;
                }
            }

            $createdAt      = (string) ($row['created_at'] ?? '');
            $occurrenceDate = !empty($row['occurrence_date'])
                ? (string) $row['occurrence_date']
                : (!empty($meta['study_date'])
                    ? (string) $meta['study_date']
                    : substr($createdAt, 0, 10));
            if ($occurrenceDate !== '') {
                $otherActivityDates[$occurrenceDate] = true;
            }
            $recordedDate = substr($createdAt, 0, 10);
            $datesDiffer  = ($occurrenceDate !== '' && $recordedDate !== '' && $occurrenceDate !== $recordedDate);

            // Resolve validity/correction state and original completion/version reference
            $storedValidity = strtolower(trim((string) ($row['validity_status'] ?? 'valid')));
            $validityStatus = $storedValidity ?: 'valid';
            $validityLabel  = 'Valid';
            $statusNote     = (string) ($row['status_note'] ?? '');
            $origRefLabel   = (string) ($row['evidence_reference'] ?? '');
            $versionRef     = null;
            $sourceUrl      = site_url('/dashboard/refocus');
            $evidenceKey    = 'win:' . $winId;

            // Check reward status against XP ledger
            $xpAwarded      = $isPersonal ? 0 : max(0, (int) ($row['xp_earned'] ?? 0));
            $rewardReversed = false;
            $reversalReason = null;

            if ($sourceTool === 'daily_missions' || str_starts_with($eventKey, 'mission_')) {
                $taskId = (string) ($meta['task_id'] ?? '');
                $objVer = max(1, (int) ($meta['objective_version'] ?? 1));
                if ($taskId === '' && preg_match('/^mission_\d+_(.+)_v(\d+)$/', $eventKey, $m)) {
                    $taskId = $m[1];
                    $objVer = max(1, (int) $m[2]);
                }
                $versionRef = "Task {$taskId} · Objective v{$objVer}";
                $sourceUrl  = $occurrenceDate !== ''
                    ? add_query_arg('date', $occurrenceDate, site_url('/dashboard/refocus/daily-missions'))
                    : site_url('/dashboard/refocus/daily-missions');

                $xpKey = "daily_missions:mission_complete_{$taskId}_v{$objVer}";
                if (isset($xpBySourceKey[$xpKey])) {
                    $xpTxn = $xpBySourceKey[$xpKey];
                    $xpAwarded = (int) $xpTxn['xp_amount'];
                    if (!empty($xpTxn['is_reversed_original'])) {
                        $rewardReversed = true;
                        $reversalReason = $xpTxn['reversal_reason'] ?? 'Reward reversed in XP ledger.';
                    }
                } elseif (!empty($rewardsData['by_source_key'])) {
                    // Only display awarded XP when recorded or explicitly seeded on the win row
                    $xpAwarded = max(0, (int) ($row['xp_earned'] ?? 0));
                }

                if ($taskId !== '' && ($plannerData['status'] ?? 'available') === 'available') {
                    $evLookupKey = "{$taskId}:v{$objVer}";
                    $liveTask    = $tasksById[$taskId] ?? null;
                    $compEntry   = $compEvIndex[$evLookupKey] ?? null;

                    if ($liveTask === null) {
                        $validityStatus = 'evidence_unavailable';
                        $validityLabel  = 'Evidence unavailable';
                        $statusNote     = 'The source mission task is no longer in the study plan. Original recorded achievement details are preserved.';
                    } else {
                        $liveObjVer  = max(1, (int) ($liveTask['objective_version'] ?? 1));
                        $isRetracted = ($compEntry !== null && ($compEntry['completion_valid'] ?? true) === false);
                        $isReopened  = ($liveObjVer === $objVer && empty($liveTask['is_completed']) && ($liveTask['outcome_state'] ?? '') !== 'completed');
                        $titleEdited = ($compEntry !== null && !empty($compEntry['completion_evidence']['title'])
                            && (string) $compEntry['completion_evidence']['title'] !== (string) ($liveTask['title'] ?? ''));

                        if ($isRetracted || $isReopened) {
                            $validityStatus = 'corrected';
                            $validityLabel  = 'Corrected · Task reopened';
                            $statusNote     = 'This mission was reopened or updated after completion. Original completion evidence is preserved.';
                        } elseif ($liveObjVer > $objVer || $titleEdited) {
                            $validityStatus = 'superseded';
                            $validityLabel  = "Superseded · Task now at v{$liveObjVer}";
                            $statusNote     = "The mission objective or title was later edited (now Objective v{$liveObjVer}). This card preserves the original Objective v{$objVer} completion.";
                        }
                    }
                }
            } elseif ($sourceTool === 'focus_blocks' || str_starts_with($eventKey, 'focus_block_session_')) {
                $sessId = (int) ($meta['session_id'] ?? 0);
                if ($sessId <= 0 && preg_match('/^focus_block_session_\d+_(\d+)$/', $eventKey, $m)) {
                    $sessId = (int) $m[1];
                }
                $versionRef = $sessId > 0 ? "Focus Session #{$sessId}" : 'Focus Session';
                $sourceUrl  = site_url('/dashboard/refocus/focus-blocks');

                $xpKey1 = "focus_blocks:focus_session_{$sessId}";
                $xpKey2 = "focus_session:{$sessId}";
                $xpTxn  = $xpBySourceKey[$xpKey1] ?? ($xpBySourceKey[$xpKey2] ?? null);
                if ($xpTxn !== null) {
                    $xpAwarded = (int) $xpTxn['xp_amount'];
                    if (!empty($xpTxn['is_reversed_original'])) {
                        $rewardReversed = true;
                        $reversalReason = $xpTxn['reversal_reason'] ?? 'Reward reversed in XP ledger.';
                    }
                }
                if ($sessId > 0 && ($focusData['status'] ?? 'available') === 'available' && !isset($focusById[$sessId])) {
                    // Check if session exists at all in DB
                    $tFocus = $this->wpdb->prefix . 'cnm_focus_sessions';
                    $rawSess = $this->wpdb->get_row($this->wpdb->prepare("SELECT completion_status FROM {$tFocus} WHERE session_id = %d LIMIT 1", $sessId), ARRAY_A);
                    if (!$rawSess) {
                        $validityStatus = 'evidence_unavailable';
                        $validityLabel  = 'Evidence unavailable';
                        $statusNote     = 'The source Focus Block record is unavailable. Original achievement details are preserved.';
                    } elseif (strtolower((string) ($rawSess['completion_status'] ?? '')) === 'abandoned') {
                        $validityStatus = 'corrected';
                        $validityLabel  = 'Corrected · Session marked abandoned';
                        $statusNote     = 'The linked Focus Block session status was later corrected.';
                    }
                }
            } elseif ($sourceTool === 'weekly_review') {
                $wKey       = (string) ($meta['week_key'] ?? '');
                $versionRef = $wKey !== '' ? "Weekly Review · {$wKey}" : 'Weekly Review';
                $sourceUrl  = $wKey !== ''
                    ? add_query_arg('week_key', $wKey, site_url('/dashboard/refocus/weekly-review'))
                    : site_url('/dashboard/refocus/weekly-review');
                $xpAwarded  = 0;
            } elseif ($sourceTool === 'mock_autopsy') {
                $attKey     = (string) ($meta['attempt_key'] ?? '');
                $versionRef = !empty($meta['autopsy_uid']) ? ('Autopsy ' . $meta['autopsy_uid']) : 'Mock Autopsy';
                $sourceUrl  = $attKey !== ''
                    ? add_query_arg('attempt_key', $attKey, site_url('/dashboard/refocus/mock-autopsy'))
                    : site_url('/dashboard/refocus/mock-autopsy');
                $xpAwarded  = 0;
            } elseif ($sourceTool === 'reinforce' || $sourceTool === 'practice_mastery') {
                $reassId    = (int) ($meta['reassessment_id'] ?? 0);
                $qVer       = max(1, (int) ($meta['question_version'] ?? 1));
                $versionRef = $reassId > 0 ? "Reassessment #{$reassId} · Question v{$qVer}" : 'Assessment Record';
                $sourceUrl  = site_url('/dashboard/refocus/mock-autopsy');
            } elseif ($isPersonal) {
                $versionRef = 'Student-reported personal win · v' . max(1, (int) ($row['version'] ?? 1));
                $sourceUrl  = site_url('/dashboard/refocus/progress-wins?tab=win-vault');
                $xpAwarded  = 0;
            }

            if ($rewardReversed || $storedValidity === 'reward_reversed') {
                $rewardReversed = true;
                $validityStatus = 'reward_reversed';
                $validityLabel  = 'Reward reversed';
                if ($statusNote === '') {
                    $statusNote = $reversalReason ?: 'The XP reward originally associated with this achievement was reversed in the ledger.';
                }
            } elseif ($validityStatus === 'superseded') {
                $validityLabel = $validityLabel !== 'Valid' ? $validityLabel : 'Superseded';
            } elseif ($validityStatus === 'corrected') {
                $validityLabel = $validityLabel !== 'Valid' ? $validityLabel : 'Corrected';
            } elseif ($validityStatus === 'evidence_unavailable') {
                $validityLabel = 'Evidence unavailable';
            }

            $isFav = !$isParentViewer && !empty($row['is_favourite']);
            if ($isPersonal) {
                $personalCount++;
            } else {
                $recordedCount++;
            }
            if ($isFav) {
                $favouritesCount++;
            }

            // Badge styling contract (Section 3 & Section 7):
            // Recorded achievement uses the SAME neutral blue badge everywhere.
            // Personal wins use explicit Student-reported label.
            $badgeLabel   = $isPersonal ? 'Student-reported' : 'Recorded achievement';
            $badgeVariant = $isPersonal ? 'student_reported' : 'recorded_achievement';

            $winItem = [
                'win_id'              => $winId,
                'event_key'           => $eventKey,
                'source_tool'         => $isPersonal ? 'personal' : $sourceTool,
                'source_label'        => $isPersonal ? 'Personal Win' : self::formatSourceToolLabel($sourceTool),
                'source_event'        => $sourceEvent,
                'is_personal_win'     => $isPersonal,
                'badge_label'         => $badgeLabel,
                'badge_variant'       => $badgeVariant,
                'title'               => (string) ($row['title'] ?? 'Achievement'),
                'description'         => (string) ($row['description'] ?? ''),
                'why_it_mattered'     => $isParentViewer ? null : (string) ($row['why_it_mattered'] ?? ''),
                'private_note'        => $isParentViewer ? null : (string) ($row['private_note'] ?? ''),
                'is_favourite'        => $isFav,
                'occurrence_date'     => $occurrenceDate,
                'recorded_at'         => $createdAt,
                'updated_at'          => (string) ($row['updated_at'] ?? $createdAt),
                'dates_differ'        => $datesDiffer,
                'evidence_reference'  => $origRefLabel,
                'version_reference'   => $versionRef,
                'validity_status'     => $validityStatus,
                'validity_label'      => $validityLabel,
                'status_note'         => $statusNote,
                'xp_awarded'          => ($xpAwarded > 0 && !$rewardReversed) ? $xpAwarded : 0,
                'xp_original'         => $xpAwarded,
                'reward_reversed'     => $rewardReversed,
                'reward_label'        => $rewardReversed
                    ? sprintf('Reward reversed (%d XP)', $xpAwarded)
                    : ($xpAwarded > 0 ? "+{$xpAwarded} XP recorded" : null),
                'version'             => max(1, (int) ($row['version'] ?? 1)),
                'evidence_key'        => $evidenceKey,
                'source_url'          => $sourceUrl,
                'can_edit_personal'   => (!$isParentViewer && $isPersonal),
                'can_annotate'        => !$isParentViewer,
            ];

            $allItems[] = $winItem;
        }

        // Deterministic suggested win for Overview (Section 7):
        // Favours a student favourite (valid) or meaningful recent valid win. Never claims to detect low mood.
        $suggestedWin = $this->selectSuggestedWinDeterministically($allItems);

        // Apply Win Vault filters & sorting
        $search         = trim((string) ($query['win_search'] ?? ($query['search'] ?? '')));
        $sourceFilter   = strtolower(trim((string) ($query['win_source'] ?? ($query['source'] ?? 'all'))));
        $dateFromFilter = trim((string) ($query['win_date_from'] ?? ''));
        $dateToFilter   = trim((string) ($query['win_date_to'] ?? ''));
        $favOnly        = !empty($query['favourites_only']) && $query['favourites_only'] !== '0' && $query['favourites_only'] !== 'false';
        $sortOrder      = strtolower(trim((string) ($query['win_sort'] ?? ($query['sort'] ?? 'recent'))));
        if (!in_array($sortOrder, ['recent', 'oldest'], true)) {
            $sortOrder = 'recent';
        }

        $filtered = array_values(array_filter($allItems, static function (array $w) use ($search, $sourceFilter, $dateFromFilter, $dateToFilter, $favOnly): bool {
            if ($favOnly && empty($w['is_favourite'])) {
                return false;
            }
            if ($sourceFilter !== '' && $sourceFilter !== 'all') {
                if ($sourceFilter === 'personal' && empty($w['is_personal_win'])) {
                    return false;
                }
                if ($sourceFilter === 'recorded' && !empty($w['is_personal_win'])) {
                    return false;
                }
                if (!in_array($sourceFilter, ['personal', 'recorded'], true) && $w['source_tool'] !== $sourceFilter) {
                    return false;
                }
            }
            $occDate = (string) ($w['occurrence_date'] ?? '');
            if ($dateFromFilter !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFromFilter) && $occDate < $dateFromFilter) {
                return false;
            }
            if ($dateToFilter !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateToFilter) && $occDate > $dateToFilter) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) ($w['title'] ?? ''),
                    (string) ($w['description'] ?? ''),
                    (string) ($w['source_label'] ?? ''),
                    (string) ($w['evidence_reference'] ?? ''),
                    (string) ($w['why_it_mattered'] ?? ''),
                    (string) ($w['private_note'] ?? ''),
                ]));
                if (!str_contains($haystack, strtolower($search))) {
                    return false;
                }
            }
            return true;
        }));

        usort($filtered, static function (array $a, array $b) use ($sortOrder): int {
            $dA = (string) ($a['occurrence_date'] ?: substr((string) $a['recorded_at'], 0, 10));
            $dB = (string) ($b['occurrence_date'] ?: substr((string) $b['recorded_at'], 0, 10));
            if ($dA !== $dB) {
                return $sortOrder === 'oldest' ? strcmp($dA, $dB) : strcmp($dB, $dA);
            }
            $rA = (string) ($a['recorded_at'] ?? '');
            $rB = (string) ($b['recorded_at'] ?? '');
            if ($rA !== $rB) {
                return $sortOrder === 'oldest' ? strcmp($rA, $rB) : strcmp($rB, $rA);
            }
            return $sortOrder === 'oldest'
                ? ((int) $a['win_id'] <=> (int) $b['win_id'])
                : ((int) $b['win_id'] <=> (int) $a['win_id']);
        });

        $perPage       = max(1, min(50, (int) ($query['win_per_page'] ?? 12)));
        $filteredCount = count($filtered);
        $totalPages    = max(1, (int) ceil($filteredCount / $perPage));
        $page          = max(1, min($totalPages, (int) ($query['win_page'] ?? 1)));
        $offset        = ($page - 1) * $perPage;
        $pagedItems    = array_slice($filtered, $offset, $perPage);

        return [
            'status'               => 'available',
            'total_all_count'      => count($allItems),
            'recorded_count'       => $recordedCount,
            'personal_count'       => $personalCount,
            'favourites_count'     => $favouritesCount,
            'filtered_count'       => $filteredCount,
            'page'                 => $page,
            'per_page'             => $perPage,
            'total_pages'          => $totalPages,
            'items'                => $pagedItems,
            'all_items'            => $allItems,
            'suggested_win'        => $suggestedWin,
            'other_activity_dates' => array_keys($otherActivityDates),
            'filters'              => [
                'search'          => $search,
                'source'          => $sourceFilter ?: 'all',
                'date_from'       => $dateFromFilter,
                'date_to'         => $dateToFilter,
                'favourites_only' => $favOnly,
                'sort'            => $sortOrder,
            ],
        ];
    }

    /**
     * Deterministically select an eligible Win Vault record to highlight on Overview (Section 7).
     * Priority:
     * 1. Most recent valid student-favourited win (`is_favourite = true`).
     * 2. Most recent valid recorded achievement or personal win.
     * Never claims to detect low mood.
     *
     * @param array<int, array<string, mixed>> $allWins
     * @return array<string, mixed>|null
     */
    protected function selectSuggestedWinDeterministically(array $allWins): ?array
    {
        $eligible = array_values(array_filter(
            $allWins,
            static fn(array $w): bool => ($w['validity_status'] ?? 'valid') === 'valid'
        ));
        if (empty($eligible)) {
            return null;
        }

        foreach ($eligible as $w) {
            if (!empty($w['is_favourite'])) {
                $copy = $w;
                $copy['selection_reason'] = 'Selected from your favourited wins in Win Vault';
                return $copy;
            }
        }

        $first = $eligible[0];
        $first['selection_reason'] = 'Most recent recorded win in your Win Vault';
        return $first;
    }

    /**
     * Build the unified Activity History timeline (`Date | Activity | Source | Outcome | Action`)
     * across meaningful committed activities only (excluding incidental clicks, page views, and draft autosaves).
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $rangeBounds
     * @param array<string, mixed> $focusData
     * @param array<string, mixed> $plannerData
     * @param array<string, mixed> $practiceData
     * @param array<string, mixed> $studentReportedData
     * @param array<string, mixed> $winVaultData
     * @param array<string, mixed> $rewardsData
     * @return array<string, mixed>
     */
    protected function buildActivityHistoryReadOnly(
        bool $isParentViewer,
        array $query,
        array $rangeBounds,
        array $focusData,
        array $plannerData,
        array $practiceData,
        array $studentReportedData,
        array $winVaultData,
        array $rewardsData
    ): array {
        $coreUnavailable = (($focusData['status'] ?? 'available') === 'unavailable'
            || ($plannerData['status'] ?? 'available') === 'unavailable'
            || ($winVaultData['status'] ?? 'available') === 'unavailable'
            || ($rewardsData['status'] ?? 'available') === 'unavailable'
            || ($practiceData['status'] ?? 'available') === 'unavailable');
        if ($coreUnavailable) {
            return [
                'status'               => 'unavailable',
                'ordering_explanation' => 'Ordered by study/activity date (newest first), then recorded timestamp. When the recorded timestamp falls on a different date from the study date, both dates are shown.',
                'exclusion_note'       => 'Includes meaningful committed study, review, and assessment actions only. Incidental page views, clicks, and routine draft autosaves are excluded.',
                'total_all_count'      => null,
                'filtered_count'       => null,
                'page'                 => 1,
                'per_page'             => 15,
                'total_pages'          => 1,
                'items'                => [],
                'filters'              => [
                    'source'     => 'all',
                    'search'     => '',
                    'range_only' => false,
                ],
            ];
        }

        $rows = [];

        // 1. Focus Blocks sessions (eligible completed / finished_early)
        foreach ((array) ($focusData['all_eligible_sessions'] ?? []) as $fs) {
            $studyDate = (string) ($fs['study_date'] ?? '');
            $recAt     = (string) ($fs['recorded_at'] ?? '');
            $statusLbl = ($fs['completion_status'] ?? 'completed') === 'finished_early'
                ? 'Finished early (' . $fs['duration_formatted'] . ' recorded)'
                : 'Completed (' . $fs['duration_formatted'] . ' recorded)';
            $rows[] = [
                'row_id'             => 'act_focus_' . $fs['dedup_key'],
                'study_date'         => $studyDate,
                'recorded_at'        => $recAt,
                'dates_differ'       => !empty($fs['dates_differ']),
                'activity_title'     => (string) ($fs['objective'] ?: 'Focus Block Session'),
                'activity_subtitle'  => trim((string) ($fs['subject'] . ($fs['chapter'] !== '' ? ' · ' . $fs['chapter'] : ''))),
                'source_tool'        => 'focus_blocks',
                'source_label'       => 'Focus Blocks',
                'outcome_label'      => $statusLbl,
                'outcome_badge'      => !empty($fs['qualifies_25m']) ? 'Qualifying block (>=25m)' : 'Recorded timer session',
                'badge_variant'      => 'recorded_achievement',
                'evidence_key'       => (string) $fs['evidence_key'],
                'action_label'       => 'View evidence',
                'source_url'         => site_url('/dashboard/refocus/focus-blocks'),
            ];
        }

        // 2. Daily Missions committed outcome history
        foreach ((array) ($plannerData['history_events'] ?? []) as $he) {
            $act      = (string) ($he['action'] ?? '');
            $sDate    = (string) ($he['study_date'] ?? '');
            $recAt    = (string) ($he['recorded_at'] ?: ($he['timestamp'] ?? ''));
            $recDay   = substr($recAt, 0, 10);
            $manMins  = $he['manual_minutes'];
            $manSuffix = ($manMins !== null && $manMins > 0) ? " · {$manMins}m manually reported" : '';

            $outLabel = match ($act) {
                'completed' => (!empty($he['completion_valid'])
                    ? ('Completed' . $manSuffix)
                    : ('Completed (Later reopened/corrected)' . $manSuffix)),
                'partial' => 'Partly completed' . $manSuffix,
                'blocked' => 'Blocked' . (!$isParentViewer && !empty($he['blocked_reason']) ? ': ' . $he['blocked_reason'] : ''),
                'could_not_start' => "Couldn't start" . $manSuffix,
                'reopened', 'criterion_modified_reopened' => 'Task reopened for further work',
                default => ucfirst($act),
            };

            $rows[] = [
                'row_id'             => 'act_mission_' . $he['entry_id'],
                'study_date'         => $sDate,
                'recorded_at'        => $recAt,
                'dates_differ'       => ($sDate !== '' && $recDay !== '' && $sDate !== $recDay),
                'activity_title'     => (string) ($he['task_title'] ?: 'Study Mission'),
                'activity_subtitle'  => (string) ($he['subject'] ?: 'General') . ' · Objective v' . (int) ($he['objective_version'] ?? 1),
                'source_tool'        => 'daily_missions',
                'source_label'       => 'Daily Missions',
                'outcome_label'      => $outLabel,
                'outcome_badge'      => $act === 'completed' ? 'Self-reported completion' : 'Mission outcome',
                'badge_variant'      => 'neutral',
                'evidence_key'       => (string) $he['evidence_key'],
                'action_label'       => 'View evidence',
                'source_url'         => $sDate !== ''
                    ? add_query_arg('date', $sDate, site_url('/dashboard/refocus/daily-missions'))
                    : site_url('/dashboard/refocus/daily-missions'),
            ];
        }

        // 3. REINFORCE Practice checkpoint attempts (neutral assessment icon, never green tick)
        foreach ((array) ($practiceData['attempt_summaries'] ?? []) as $att) {
            $sDate  = (string) ($att['study_date'] ?? '');
            $recAt  = (string) ($att['submitted_at'] ?? '');
            $indDen = (int) ($att['independent_denominator'] ?? 0);
            $indCor = (int) ($att['independent_correct'] ?? 0);
            $assCnt = (int) ($att['assisted_count'] ?? 0);
            $solCnt = (int) ($att['solution_viewed_count'] ?? 0);

            $parts = [];
            $parts[] = "{$indCor}/{$indDen} independent";
            if ($assCnt > 0) {
                $parts[] = "{$assCnt} assisted";
            }
            if ($solCnt > 0) {
                $parts[] = "{$solCnt} solution viewed";
            }

            $rows[] = [
                'row_id'             => 'act_chk_' . (int) $att['attempt_id'],
                'study_date'         => $sDate,
                'recorded_at'        => $recAt,
                'dates_differ'       => false,
                'activity_title'     => (string) ($att['title'] ?: ('Checkpoint #' . (int) $att['checkpoint_id'])),
                'activity_subtitle'  => 'Attempt #' . (int) $att['attempt_number'] . ' · ' . (int) $att['total_questions'] . ' questions',
                'source_tool'        => 'reinforce',
                'source_label'       => 'REINFORCE Practice',
                'outcome_label'      => implode(' · ', $parts),
                'outcome_badge'      => 'Assessment result',
                'badge_variant'      => 'neutral_assessment',
                'icon_type'          => 'neutral_assessment',
                'evidence_key'       => (string) $att['evidence_key'],
                'action_label'       => 'View evidence',
                'source_url'         => (string) $att['autopsy_url'],
            ];
        }

        // 4. Mock Autopsy reviews
        foreach ((array) ($practiceData['autopsy_summaries'] ?? []) as $au) {
            $sDate = (string) ($au['study_date'] ?? '');
            $recAt = (string) ($au['reviewed_at'] ?? '');
            $rows[] = [
                'row_id'             => 'act_autopsy_' . (int) $au['id'],
                'study_date'         => $sDate,
                'recorded_at'        => $recAt,
                'dates_differ'       => false,
                'activity_title'     => 'Mock Autopsy Review (' . ($au['attempt_key'] ?: ('#' . (int) $au['id'])) . ')',
                'activity_subtitle'  => (int) $au['corrections_count'] . ' corrective action(s) linked',
                'source_tool'        => 'mock_autopsy',
                'source_label'       => 'Mock Autopsy',
                'outcome_label'      => $au['status'] === 'completed' ? 'Completed error analysis' : 'Analysis in progress',
                'outcome_badge'      => $au['status'] === 'completed' ? 'Recorded achievement' : 'In progress',
                'badge_variant'      => $au['status'] === 'completed' ? 'recorded_achievement' : 'neutral',
                'evidence_key'       => (string) $au['evidence_key'],
                'action_label'       => 'View evidence',
                'source_url'         => (string) $au['url'],
            ];
        }

        // 5. Weekly Reviews completed
        foreach ((array) ($studentReportedData['weekly_reviews']['all'] ?? []) as $wr) {
            $sDate = (string) ($wr['study_date'] ?? '');
            $recAt = (string) ($wr['completed_at'] ?? '');
            $rows[] = [
                'row_id'             => 'act_wr_' . (int) $wr['id'],
                'study_date'         => $sDate,
                'recorded_at'        => $recAt,
                'dates_differ'       => false,
                'activity_title'     => 'Weekly Review (' . $wr['week_key'] . ')',
                'activity_subtitle'  => $wr['week_start_date'] . ' – ' . $wr['week_end_date'],
                'source_tool'        => 'weekly_review',
                'source_label'       => 'Weekly Review',
                'outcome_label'      => sprintf('Completed · %d plan adjustment(s) applied', (int) $wr['applied_count']),
                'outcome_badge'      => 'Recorded achievement',
                'badge_variant'      => 'recorded_achievement',
                'evidence_key'       => (string) $wr['evidence_key'],
                'action_label'       => 'View evidence',
                'source_url'         => (string) $wr['url'],
            ];
        }

        // 6. Strategy Sessions applications & trials (Student-reported)
        foreach ((array) ($studentReportedData['strategy_applications']['all'] ?? []) as $sa) {
            $sDate  = (string) ($sa['study_date'] ?? '');
            $recAt  = (string) ($sa['recorded_at'] ?? '');
            $recDay = substr($recAt, 0, 10);
            $statusTxt = match ((string) ($sa['application_status'] ?? 'chosen')) {
                'tried'       => 'Tried method (Student-reported)',
                'followed_up' => 'Follow-up recorded: ' . ucwords(str_replace('_', ' ', (string) ($sa['feedback_outcome'] ?? 'reviewed'))),
                'stopped'     => 'Stopped method',
                'scheduled'   => 'Scheduled in study plan',
                default       => 'Method saved to try',
            };
            $rows[] = [
                'row_id'             => 'act_strat_' . $sa['application_uid'],
                'study_date'         => $sDate,
                'recorded_at'        => $recAt,
                'dates_differ'       => ($sDate !== '' && $recDay !== '' && $sDate !== $recDay),
                'activity_title'     => 'Strategy Method: ' . $sa['method_title'],
                'activity_subtitle'  => (string) $sa['session_title'],
                'source_tool'        => 'strategy_sessions',
                'source_label'       => 'Strategy Sessions',
                'outcome_label'      => $statusTxt,
                'outcome_badge'      => 'Student-reported',
                'badge_variant'      => 'student_reported',
                'evidence_key'       => (string) $sa['evidence_key'],
                'action_label'       => 'View evidence',
                'source_url'         => (string) $sa['url'],
            ];
        }

        // 7. Rank Snapshot topic rating changes (Student-reported)
        foreach ((array) ($studentReportedData['topic_rating_changes']['all'] ?? []) as $rc) {
            $sDate = (string) ($rc['study_date'] ?? '');
            $recAt = (string) ($rc['recorded_at'] ?? '');
            $prev  = $rc['previous_grade'] !== null ? ($rc['previous_grade'] . ' → ') : '';
            $rows[] = [
                'row_id'             => 'act_rs_' . $rc['change_id'],
                'study_date'         => $sDate,
                'recorded_at'        => $recAt,
                'dates_differ'       => false,
                'activity_title'     => 'Topic Rating: ' . $rc['title'],
                'activity_subtitle'  => (string) $rc['subject'],
                'source_tool'        => 'rank_snapshot',
                'source_label'       => 'Rank Snapshot',
                'outcome_label'      => "Self-rating {$prev}{$rc['current_grade']} (Student-reported)",
                'outcome_badge'      => 'Student-reported',
                'badge_variant'      => 'student_reported',
                'evidence_key'       => (string) $rc['evidence_key'],
                'action_label'       => 'View evidence',
                'source_url'         => (string) $rc['url'],
            ];
        }

        // 8. Personal wins (student view only)
        if (!$isParentViewer) {
            foreach ((array) ($winVaultData['all_items'] ?? []) as $w) {
                if (empty($w['is_personal_win'])) {
                    continue;
                }
                $rows[] = [
                    'row_id'             => 'act_pwin_' . (int) $w['win_id'],
                    'study_date'         => (string) $w['occurrence_date'],
                    'recorded_at'        => (string) $w['recorded_at'],
                    'dates_differ'       => !empty($w['dates_differ']),
                    'activity_title'     => (string) $w['title'],
                    'activity_subtitle'  => 'Personal win logged by student',
                    'source_tool'        => 'personal',
                    'source_label'       => 'Personal Win',
                    'outcome_label'      => 'Student-reported personal win (0 XP)',
                    'outcome_badge'      => 'Student-reported',
                    'badge_variant'      => 'student_reported',
                    'evidence_key'       => (string) $w['evidence_key'],
                    'action_label'       => 'View detail',
                    'source_url'         => site_url('/dashboard/refocus/progress-wins?tab=win-vault'),
                ];
            }
        }

        // 9. XP Reversals in ledger
        foreach ((array) ($rewardsData['all_transactions'] ?? []) as $txn) {
            if (empty($txn['is_reversal_entry'])) {
                continue;
            }
            $rows[] = [
                'row_id'             => 'act_xprev_' . (int) $txn['transaction_id'],
                'study_date'         => (string) $txn['study_date'],
                'recorded_at'        => (string) $txn['earned_at'],
                'dates_differ'       => false,
                'activity_title'     => 'Reward Reversal (' . $txn['source_label'] . ')',
                'activity_subtitle'  => (string) ($txn['reversal_reason'] ?: 'Source completion retracted or corrected'),
                'source_tool'        => 'rewards',
                'source_label'       => 'Rewards Ledger',
                'outcome_label'      => $txn['xp_formatted'] . ' (Reverses Transaction #' . (int) ($txn['reverses_transaction_id'] ?? 0) . ')',
                'outcome_badge'      => 'Reward reversed',
                'badge_variant'      => 'warning',
                'evidence_key'       => (string) $txn['evidence_key'],
                'action_label'       => 'View detail',
                'source_url'         => site_url('/dashboard/refocus/progress-wins?tab=overview'),
            ];
        }

        // Stable ordering: primary by study_date DESC, secondary by recorded_at DESC, tie-breaker by row_id DESC
        usort($rows, static function (array $a, array $b): int {
            $dA = (string) ($a['study_date'] ?: substr((string) $a['recorded_at'], 0, 10));
            $dB = (string) ($b['study_date'] ?: substr((string) $b['recorded_at'], 0, 10));
            if ($dA !== $dB) {
                return strcmp($dB, $dA);
            }
            $rA = (string) ($a['recorded_at'] ?? '');
            $rB = (string) ($b['recorded_at'] ?? '');
            if ($rA !== $rB) {
                return strcmp($rB, $rA);
            }
            return strcmp((string) $b['row_id'], (string) $a['row_id']);
        });

        $totalAllCount = count($rows);

        // Apply optional history filters (`history_source`, `history_search`, `history_range_only`)
        $histSource    = strtolower(trim((string) ($query['history_source'] ?? 'all')));
        $histSearch    = trim((string) ($query['history_search'] ?? ''));
        $histRangeOnly = !empty($query['history_range_only']) && $query['history_range_only'] !== '0' && $query['history_range_only'] !== 'false';
        $startStr      = (string) $rangeBounds['start_date'];
        $endStr        = (string) $rangeBounds['end_date'];

        $filtered = array_values(array_filter($rows, static function (array $r) use ($histSource, $histSearch, $histRangeOnly, $startStr, $endStr): bool {
            if ($histSource !== '' && $histSource !== 'all' && $r['source_tool'] !== $histSource) {
                return false;
            }
            if ($histRangeOnly) {
                $sd = (string) ($r['study_date'] ?? '');
                if ($sd < $startStr || $sd > $endStr) {
                    return false;
                }
            }
            if ($histSearch !== '') {
                $hay = strtolower(implode(' ', [
                    (string) ($r['activity_title'] ?? ''),
                    (string) ($r['activity_subtitle'] ?? ''),
                    (string) ($r['source_label'] ?? ''),
                    (string) ($r['outcome_label'] ?? ''),
                ]));
                if (!str_contains($hay, strtolower($histSearch))) {
                    return false;
                }
            }
            return true;
        }));

        $perPage       = max(1, min(50, (int) ($query['history_per_page'] ?? 15)));
        $filteredCount = count($filtered);
        $totalPages    = max(1, (int) ceil($filteredCount / $perPage));
        $page          = max(1, min($totalPages, (int) ($query['history_page'] ?? 1)));
        $offset        = ($page - 1) * $perPage;
        $pagedItems    = array_slice($filtered, $offset, $perPage);

        return [
            'status'               => 'available',
            'ordering_explanation' => 'Ordered by study/activity date (newest first), then recorded timestamp. When the recorded timestamp falls on a different date from the study date, both dates are shown.',
            'exclusion_note'       => 'Includes meaningful committed study, review, and assessment actions only. Incidental page views, clicks, and routine draft autosaves are excluded.',
            'total_all_count'      => $totalAllCount,
            'filtered_count'       => $filteredCount,
            'page'                 => $page,
            'per_page'             => $perPage,
            'total_pages'          => $totalPages,
            'items'                => $pagedItems,
            'filters'              => [
                'source'     => $histSource ?: 'all',
                'search'     => $histSearch,
                'range_only' => $histRangeOnly,
            ],
        ];
    }

    /**
     * Build the complete REFOCUS Progress & Wins v1 workspace view model strictly read-only (`0` DB writes).
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function getWorkspaceViewModel(int $studentId, array $query = [], bool $isParentViewer = false): array
    {
        $this->triggerFailureCheckpointIfArmed($studentId, 'read_workspace');

        $tz          = $this->resolveStudentTimezone($studentId);
        $rangeBounds = $this->resolveDateRange($studentId, $query);

        $rawTab    = strtolower(trim((string) ($query['tab'] ?? 'overview')));
        $activeTab = match ($rawTab) {
            'win-vault', 'win_vault', 'wins', 'vault' => 'win-vault',
            'activity-history', 'activity_history', 'history', 'activity' => 'activity-history',
            default => 'overview',
        };

        $studentUser = $studentId > 0 ? get_userdata($studentId) : null;
        $studentName = ($studentUser && !empty($studentUser->display_name))
            ? (string) $studentUser->display_name
            : 'Student';
        $parts = preg_split('/\s+/', trim($studentName)) ?: ['S'];
        $initials = strtoupper(substr((string) ($parts[0] ?? 'S'), 0, 1) . substr((string) ($parts[1] ?? ''), 0, 1));
        if ($initials === '') {
            $initials = 'ST';
        }

        $sourceStatus  = [];
        $failedSources = [];

        // 1. Student Progress & Wins state (version)
        try {
            $pwState = $this->getStudentStateReadOnly($studentId);
            $sourceStatus['progress_wins_state'] = 'available';
        } catch (Throwable $e) {
            $pwState = ['version' => 1, 'action_ledger' => [], 'row_exists' => false];
            $sourceStatus['progress_wins_state'] = 'unavailable';
            $failedSources['progress_wins_state'] = 'Progress & Wins state is temporarily unavailable.';
        }

        // 2. Focus Blocks
        try {
            $focusData = $this->loadFocusBlocksEvidenceReadOnly($studentId, $rangeBounds, $tz);
            $focusStatus = ($focusData['status'] ?? 'available') === 'available' ? 'available' : 'unavailable';
            $sourceStatus['focus_blocks'] = $focusStatus;
            $sourceStatus['focus_time']   = $focusStatus;
            if ($focusStatus === 'unavailable') {
                $failedSources['focus_blocks'] = 'Focus Block timer records could not be loaded.';
            }
        } catch (Throwable $e) {
            $focusData = ['status' => 'unavailable', 'qualifying_dates' => [], 'other_activity_dates' => [], 'all_eligible_sessions' => [], 'sessions_in_range' => []];
            $sourceStatus['focus_blocks'] = 'unavailable';
            $sourceStatus['focus_time']   = 'unavailable';
            $failedSources['focus_blocks'] = 'Focus Block timer records could not be loaded.';
        }

        // 3. Planner & Daily Missions
        try {
            $plannerData = $this->loadPlannerAndMissionsReadOnly($studentId, $rangeBounds);
            $plannerStatus = ($plannerData['status'] ?? 'available') === 'available' ? 'available' : 'unavailable';
            $sourceStatus['daily_missions'] = $plannerStatus;
            if ($plannerStatus === 'unavailable') {
                $failedSources['daily_missions'] = 'Daily Missions & study plan records could not be loaded.';
            }
        } catch (Throwable $e) {
            $plannerData = ['status' => 'unavailable', 'qualifying_mission_dates' => [], 'other_activity_dates' => [], 'tasks_by_id' => [], 'completion_evidence_index' => [], 'history_events' => []];
            $sourceStatus['daily_missions'] = 'unavailable';
            $failedSources['daily_missions'] = 'Daily Missions & study plan records could not be loaded.';
        }

        // 4. Practice & Assessments
        try {
            $practiceData = $this->loadPracticeAndAssessmentEvidenceReadOnly($studentId, $rangeBounds);
            $practiceStatus = ($practiceData['status'] ?? 'available') === 'available' ? 'available' : 'unavailable';
            $sourceStatus['practice_assessments'] = $practiceStatus;
            $sourceStatus['practice']             = $practiceStatus;
            if ($practiceStatus === 'unavailable') {
                $failedSources['practice_assessments'] = 'Practice checkpoint & Mock Autopsy evidence could not be loaded.';
            }
        } catch (Throwable $e) {
            $practiceData = ['status' => 'unavailable', 'other_activity_dates' => [], 'attempt_summaries' => [], 'autopsy_summaries' => []];
            $sourceStatus['practice_assessments'] = 'unavailable';
            $sourceStatus['practice']             = 'unavailable';
            $failedSources['practice_assessments'] = 'Practice checkpoint & Mock Autopsy evidence could not be loaded.';
        }

        // 5. Student-reported & Review sources
        $studentReportedData = $this->loadStudentReportedAndReviewEvidenceReadOnly($studentId, $rangeBounds, $isParentViewer);
        foreach (['topic_rating_changes', 'strategy_applications', 'weekly_reviews'] as $srKey) {
            $st = (string) ($studentReportedData[$srKey]['status'] ?? 'available');
            $sourceStatus[$srKey] = $st;
            if ($st !== 'available') {
                $failedSources[$srKey] = ucwords(str_replace('_', ' ', $srKey)) . ' could not be loaded.';
            }
        }

        // 6. Rewards Ledger
        try {
            $rewardsData = $this->loadRewardsLedgerReadOnly($studentId, $rangeBounds);
            $rewardsStatus = ($rewardsData['status'] ?? 'available') === 'available' ? 'available' : 'unavailable';
            $sourceStatus['rewards_ledger'] = $rewardsStatus;
            $sourceStatus['xp']             = $rewardsStatus;
            if ($rewardsStatus === 'unavailable') {
                $failedSources['rewards_ledger'] = 'XP rewards ledger is temporarily unavailable.';
            }
        } catch (Throwable $e) {
            $rewardsData = ['status' => 'unavailable', 'by_source_key' => [], 'all_transactions' => [], 'transactions' => []];
            $sourceStatus['rewards_ledger'] = 'unavailable';
            $sourceStatus['xp']             = 'unavailable';
            $failedSources['rewards_ledger'] = 'XP rewards ledger is temporarily unavailable.';
        }

        // 7. Win Vault
        try {
            $winVaultData = $this->loadWinVaultReadOnly(
                $studentId,
                $isParentViewer,
                $query,
                $plannerData,
                $focusData,
                $rewardsData
            );
            $winVaultStatus = ($winVaultData['status'] ?? 'available') === 'available' ? 'available' : 'unavailable';
            $sourceStatus['win_vault'] = $winVaultStatus;
            if ($winVaultStatus === 'unavailable') {
                $failedSources['win_vault'] = 'Win Vault achievements could not be loaded.';
            }
        } catch (Throwable $e) {
            $winVaultData = [
                'status'               => 'unavailable',
                'total_all_count'      => null,
                'recorded_count'       => null,
                'personal_count'       => null,
                'favourites_count'     => null,
                'filtered_count'       => null,
                'page'                 => 1,
                'per_page'             => 12,
                'total_pages'          => 1,
                'items'                => [],
                'all_items'            => [],
                'suggested_win'        => null,
                'other_activity_dates' => [],
                'filters'              => [
                    'search'          => '',
                    'source'          => 'all',
                    'date_from'       => '',
                    'date_to'         => '',
                    'favourites_only' => false,
                    'sort'            => 'recent',
                ],
            ];
            $sourceStatus['win_vault'] = 'unavailable';
            $failedSources['win_vault'] = 'Win Vault achievements could not be loaded.';
        }

        // Collect all other_activity_dates across available sources for Consistency Calendar
        $allOtherActivityDatesMap = [];
        foreach ([
            $focusData['other_activity_dates'] ?? [],
            $plannerData['other_activity_dates'] ?? [],
            $practiceData['other_activity_dates'] ?? [],
            $studentReportedData['other_activity_dates'] ?? [],
            $winVaultData['other_activity_dates'] ?? [],
        ] as $dateList) {
            foreach ($dateList as $dStr) {
                if (is_string($dStr) && $dStr !== '') {
                    $allOtherActivityDatesMap[$dStr] = true;
                }
            }
        }

        // 8. Consistency & Streak summary
        try {
            $focusDatesToPass   = ($focusStatus === 'available') ? (array) ($focusData['qualifying_dates'] ?? []) : null;
            $missionDatesToPass = ($plannerStatus === 'available') ? (array) ($plannerData['qualifying_mission_dates'] ?? []) : null;
            $consistencyData    = $this->buildConsistencySummaryReadOnly(
                $studentId,
                $rangeBounds,
                $focusDatesToPass,
                $missionDatesToPass,
                $allOtherActivityDatesMap,
                $tz
            );
            $consistencyStatus = $consistencyData['status'] ?? 'available';
            $sourceStatus['consistency'] = $consistencyStatus;
            if ($consistencyStatus === 'unavailable') {
                $failedSources['consistency'] = 'Study streak and consistency records could not be loaded.';
            }
        } catch (Throwable $e) {
            $consistencyData = [
                'status'               => 'unavailable',
                'current_streak'       => null,
                'best_streak'          => null,
                'qualifying_days_total'=> null,
                'endpoint_label'       => 'Consistency data temporarily unavailable',
                'no_record_disclaimer' => 'No recorded activity is not proof of no study.',
                'calendar_days'        => [],
            ];
            $sourceStatus['consistency'] = 'unavailable';
            $failedSources['consistency'] = 'Study streak and consistency records could not be loaded.';
        }

        // 9. Activity History
        $activityHistory = $this->buildActivityHistoryReadOnly(
            $isParentViewer,
            $query,
            $rangeBounds,
            $focusData,
            $plannerData,
            $practiceData,
            $studentReportedData,
            $winVaultData,
            $rewardsData
        );
        $activityStatus = ($activityHistory['status'] ?? 'available') === 'available' ? 'available' : 'unavailable';
        $sourceStatus['activity_history'] = $activityStatus;
        if ($activityStatus === 'unavailable') {
            $failedSources['activity_history'] = 'Activity history records could not be loaded.';
        }

        // 10. Optional requested evidence detail (deep link `?evidence=...`)
        $requestedEvidenceKey = trim((string) ($query['evidence'] ?? ($query['evidence_key'] ?? '')));
        $initialEvidenceDetail = null;
        if ($requestedEvidenceKey !== '') {
            try {
                $initialEvidenceDetail = $this->getEvidenceDetail($studentId, $requestedEvidenceKey, $isParentViewer);
            } catch (Throwable $evEx) {
                $initialEvidenceDetail = [
                    'status'        => 'unavailable',
                    'evidence_key'  => $requestedEvidenceKey,
                    'error_message' => $evEx->getMessage(),
                ];
            }
        }

        // 11. Determine overall workspace state (Section 14)
        $hasAnyActivity = ((int) ($activityHistory['total_all_count'] ?? 0) > 0)
            || ((int) ($consistencyData['qualifying_days_total'] ?? 0) > 0)
            || ((int) ($focusData['eligible_session_count'] ?? 0) > 0)
            || ((int) ($plannerData['completed_count'] ?? 0) > 0);
        $hasAnyWins = ((int) ($winVaultData['total_all_count'] ?? 0) > 0);

        $hasRequiredSourceFailure = ($sourceStatus['focus_blocks'] === 'unavailable'
            || $sourceStatus['daily_missions'] === 'unavailable'
            || $sourceStatus['win_vault'] === 'unavailable'
            || $sourceStatus['consistency'] === 'unavailable'
            || $sourceStatus['rewards_ledger'] === 'unavailable'
            || $sourceStatus['practice_assessments'] === 'unavailable');

        if ($hasRequiredSourceFailure) {
            $workspaceState = self::STATE_UNAVAILABLE;
        } elseif (!empty($failedSources)) {
            $workspaceState = self::STATE_PARTIAL_UNAVAILABLE;
        } elseif (!$hasAnyActivity && !$hasAnyWins) {
            $workspaceState = self::STATE_FIRST_VISIT;
        } elseif ($hasAnyActivity && !$hasAnyWins) {
            $workspaceState = self::STATE_ACTIVITY_NO_WINS;
        } else {
            $workspaceState = self::STATE_OK;
        }

        // Overview Work & Learning Evidence drill-down cards (Section 6)
        $workLearningEvidence = [
            'focus_blocks' => [
                'status'                   => $focusData['status'] ?? 'available',
                'title'                    => 'Focus Blocks & Actual Duration',
                'badge_label'              => 'Recorded timer',
                'badge_variant'            => 'recorded_achievement',
                'eligible_focus_formatted' => $focusData['eligible_focus_formatted'] ?? null,
                'eligible_session_count'   => $focusData['eligible_session_count'] ?? null,
                'average_block_formatted'  => $focusData['average_block_formatted'] ?? null,
                'finished_early_count'     => $focusData['finished_early_count'] ?? 0,
                'abandoned_count'          => $focusData['abandoned_or_invalid_count'] ?? 0,
                'url'                      => site_url('/dashboard/refocus/focus-blocks'),
            ],
            'mission_outcomes' => [
                'status'                    => $plannerData['status'] ?? 'available',
                'title'                     => 'Daily Mission Outcomes',
                'badge_label'               => 'Self-reported outcomes',
                'badge_variant'             => 'neutral',
                'completed_count'           => $plannerData['completed_count'] ?? null,
                'partial_count'             => $plannerData['partial_count'] ?? null,
                'blocked_count'             => $plannerData['blocked_count'] ?? null,
                'could_not_start_count'     => $plannerData['could_not_start_count'] ?? null,
                'unfinished_scheduled_count'=> $plannerData['unfinished_scheduled_count'] ?? null,
                'manual_reported_formatted' => $plannerData['manual_reported_formatted'] ?? null,
                'url'                       => $plannerData['daily_missions_url'] ?? site_url('/dashboard/refocus/daily-missions'),
            ],
            'independent_practice' => [
                'status'                    => $practiceData['status'] ?? 'available',
                'title'                     => 'Practice & Question Engagement',
                'icon_type'                 => 'neutral_assessment',
                'badge_label'               => 'Assessment evidence',
                'badge_variant'             => 'neutral_assessment',
                'independent_correct'       => $practiceData['independent_correct'] ?? null,
                'independent_denominator'   => $practiceData['independent_denominator'] ?? null,
                'independent_summary_label' => $practiceData['independent_summary_label'] ?? null,
                'assisted_attempts_count'   => $practiceData['assisted_attempts_count'] ?? null,
                'assisted_summary_label'    => $practiceData['assisted_summary_label'] ?? null,
                'solution_viewed_count'     => $practiceData['solution_viewed_count'] ?? null,
                'solution_summary_label'    => $practiceData['solution_summary_label'] ?? null,
                'overlap_hint_and_solution' => $practiceData['overlap_hint_and_solution'] ?? 0,
                'denominator_policy_note'   => $practiceData['denominator_policy_note'] ?? '',
                'url'                       => site_url('/dashboard/refocus/mock-autopsy'),
            ],
            'corrections_reassessments' => [
                'status'                       => $practiceData['status'] ?? 'available',
                'title'                        => 'Corrections & Reassessments',
                'icon_type'                    => 'neutral_assessment',
                'badge_label'                  => 'Verification & review',
                'badge_variant'                => 'neutral_assessment',
                'autopsies_completed_in_range' => $practiceData['autopsies_completed_in_range'] ?? null,
                'autopsies_in_progress_count'  => $practiceData['autopsies_in_progress_count'] ?? null,
                'reassessments_passed_in_rng'  => $practiceData['reassessments_passed_in_rng'] ?? null,
                'reassessments_pending_count'  => $practiceData['reassessments_pending_count'] ?? null,
                'url'                          => site_url('/dashboard/refocus/mock-autopsy'),
            ],
            'topic_rating_changes' => [
                'status'        => $studentReportedData['topic_rating_changes']['status'] ?? 'available',
                'title'         => 'Topic Rating Changes',
                'badge_label'   => 'Student-reported',
                'badge_variant' => 'student_reported',
                'count'         => $studentReportedData['topic_rating_changes']['count'] ?? null,
                'items'         => array_slice((array) ($studentReportedData['topic_rating_changes']['in_range'] ?? []), 0, 5),
                'policy_note'   => $studentReportedData['topic_rating_changes']['policy_note'] ?? '',
                'url'           => site_url('/dashboard/refocus/rank-snapshot'),
            ],
            'strategy_applications' => [
                'status'        => $studentReportedData['strategy_applications']['status'] ?? 'available',
                'title'         => 'Strategy Trials & Follow-ups',
                'badge_label'   => 'Student-reported',
                'badge_variant' => 'student_reported',
                'count'         => $studentReportedData['strategy_applications']['count'] ?? null,
                'items'         => array_slice((array) ($studentReportedData['strategy_applications']['in_range'] ?? []), 0, 5),
                'url'           => site_url('/dashboard/refocus/strategy-sessions'),
            ],
            'blueprint_planning' => $studentReportedData['blueprint_planning'],
        ];

        $vm = [
            'status'                  => $workspaceState === self::STATE_UNAVAILABLE ? 'unavailable' : 'ok',
            'workspace_state'         => $workspaceState,
            'active_tab'              => $activeTab,
            'can_edit'                => !$isParentViewer,
            'is_parent_view'          => $isParentViewer,
            'version'                 => (int) $pwState['version'],
            'student'                 => [
                'id'             => $studentId,
                'display_name'   => $studentName,
                'initials'       => $initials,
                'is_parent_view' => $isParentViewer,
                'timezone'       => $tz->getName(),
            ],
            'navigation'              => $this->buildNavigation($studentId, $isParentViewer),
            'date_range'              => $rangeBounds,
            'source_status'           => $sourceStatus,
            'failed_sources'          => $failedSources,
            'overview'                => [
                'consistency'         => $consistencyData,
                'recorded_focus_time' => [
                    'status'                      => $focusData['status'] ?? 'available',
                    'planner_status'              => $plannerData['status'] ?? 'available',
                    'eligible_focus_seconds'      => $focusData['status'] === 'available' ? $focusData['eligible_focus_seconds'] : null,
                    'eligible_focus_minutes'      => $focusData['status'] === 'available' ? $focusData['eligible_focus_minutes'] : null,
                    'eligible_focus_formatted'    => $focusData['status'] === 'available' ? $focusData['eligible_focus_formatted'] : null,
                    'eligible_session_count'      => $focusData['status'] === 'available' ? $focusData['eligible_session_count'] : null,
                    'qualifying_25m_count'        => $focusData['status'] === 'available' ? $focusData['qualifying_25m_count'] : null,
                    'average_block_seconds'       => $focusData['status'] === 'available' ? $focusData['average_block_seconds'] : null,
                    'average_block_minutes'       => $focusData['status'] === 'available' ? $focusData['average_block_minutes'] : null,
                    'average_block_formatted'     => $focusData['status'] === 'available' ? $focusData['average_block_formatted'] : null,
                    'average_block_formula_note'  => 'Average Focus Block duration = eligible recorded duration / eligible session count.',
                    'daily_average_focus_minutes' => $focusData['status'] === 'available' ? $focusData['daily_average_focus_minutes'] : null,
                    'daily_average_denominator'   => $focusData['status'] === 'available' ? $focusData['daily_average_denominator'] : null,
                    'daily_average_label'         => $focusData['status'] === 'available' ? $focusData['daily_average_label'] : null,
                    'manual_reported_minutes'     => $plannerData['status'] === 'available' ? $plannerData['manual_reported_minutes'] : null,
                    'manual_reported_formatted'   => $plannerData['status'] === 'available' ? $plannerData['manual_reported_formatted'] : null,
                    'manual_separation_note'      => 'Manually reported study time is shown separately from timer-recorded Focus Blocks because overlap cannot be reliably identified.',
                    'planned_allocated_minutes'   => $plannerData['status'] === 'available' ? $plannerData['planned_allocated_minutes'] : null,
                    'planned_allocated_formatted' => $plannerData['status'] === 'available' ? $plannerData['planned_allocated_formatted'] : null,
                    'distraction_policy_note'     => 'Zero logged distractions does not imply perfect focus.',
                    'has_only_manual_time'        => ($focusData['status'] === 'available' && $plannerData['status'] === 'available'
                        && (int) ($focusData['eligible_focus_seconds'] ?? 0) === 0
                        && (int) ($plannerData['manual_reported_minutes'] ?? 0) > 0),
                    'focus_blocks_url'            => site_url('/dashboard/refocus/focus-blocks'),
                ],
                'daily_missions'      => [
                    'status'                     => $plannerData['status'] ?? 'available',
                    'completed_count'            => $plannerData['status'] === 'available' ? $plannerData['completed_count'] : null,
                    'partial_count'              => $plannerData['status'] === 'available' ? $plannerData['partial_count'] : null,
                    'blocked_count'              => $plannerData['status'] === 'available' ? $plannerData['blocked_count'] : null,
                    'could_not_start_count'      => $plannerData['status'] === 'available' ? $plannerData['could_not_start_count'] : null,
                    'unfinished_scheduled_count' => $plannerData['status'] === 'available' ? $plannerData['unfinished_scheduled_count'] : null,
                    'supporting_outcomes_count'  => $plannerData['status'] === 'available' ? $plannerData['supporting_outcomes_count'] : null,
                    'blocked_items'              => $isParentViewer
                        ? array_map(static function (array $it): array {
                            $it['blocked_reason'] = '';
                            $it['next_step'] = '';
                            return $it;
                        }, (array) ($plannerData['blocked_items'] ?? []))
                        : ($plannerData['blocked_items'] ?? []),
                    'could_not_start_items'      => $plannerData['could_not_start_items'] ?? [],
                    'unfinished_scheduled_items' => $plannerData['unfinished_scheduled_items'] ?? [],
                    'daily_missions_url'         => $plannerData['daily_missions_url'] ?? site_url('/dashboard/refocus/daily-missions'),
                ],
                'suggested_win'          => $winVaultData['suggested_win'] ?? null,
                'work_learning_evidence' => $workLearningEvidence,
                'rewards_earned'         => [
                    'status'            => $rewardsData['status'] ?? 'available',
                    'lifetime_net_xp'   => $rewardsData['status'] === 'available' ? $rewardsData['lifetime_net_xp'] : null,
                    'range_earned_xp'   => $rewardsData['status'] === 'available' ? $rewardsData['range_earned_xp'] : null,
                    'range_reversed_xp' => $rewardsData['status'] === 'available' ? $rewardsData['range_reversed_xp'] : null,
                    'range_net_xp'      => $rewardsData['status'] === 'available' ? $rewardsData['range_net_xp'] : null,
                    'reversed_count'    => $rewardsData['status'] === 'available' ? $rewardsData['reversed_count'] : null,
                    'transactions'      => $rewardsData['status'] === 'available' ? array_slice((array) ($rewardsData['transactions'] ?? []), 0, 15) : [],
                    'policy_note'       => $rewardsData['policy_note'] ?? '',
                ],
            ],
            'win_vault'               => [
                'status'           => $winVaultData['status'] ?? 'available',
                'total_all_count'  => $winVaultData['total_all_count'],
                'recorded_count'   => $winVaultData['recorded_count'],
                'personal_count'   => $winVaultData['personal_count'],
                'favourites_count' => $winVaultData['favourites_count'],
                'filtered_count'   => $winVaultData['filtered_count'],
                'page'             => $winVaultData['page'],
                'per_page'         => $winVaultData['per_page'],
                'total_pages'      => $winVaultData['total_pages'],
                'items'            => $winVaultData['items'],
                'filters'          => $winVaultData['filters'],
            ],
            'activity_history'        => $activityHistory,
            'initial_evidence_detail' => $initialEvidenceDetail,
        ];

        if ($isParentViewer) {
            $vm = $this->projectParentSafeWorkspace($vm);
        }

        return $vm;
    }

    /**
     * Create an explicit parent-safe projection of the workspace view model.
     *
     * Invariants enforced:
     * - Strips ALL student-reported personal wins from win_vault items, recent_wins, suggested_win, and activity history.
     * - Counts (personal_count, favourites_count) reset to 0 / excluded; total_all_count and filtered_count adjusted.
     * - Strips all private notes (`private_note`) and private reflections (`why_it_mattered`) from recorded achievements.
     * - Strips private strategy fields: `follow_up_change_note`, `chosen_action_text`, `trial_note`, `reflection`.
     * - Strips Daily Mission private notes: `blocked_reason`, `reflection`, `next_step`.
     * - Strips Focus Block private distraction notes.
     * - Enforces can_edit = false, is_parent_view = true.
     *
     * @param array<string, mixed> $vm
     * @return array<string, mixed>
     */
    public function projectParentSafeWorkspace(array $vm): array
    {
        $vm['can_edit'] = false;
        $vm['is_parent_view'] = true;
        if (isset($vm['student']) && is_array($vm['student'])) {
            $vm['student']['is_parent_view'] = true;
        }

        // 1. Scrub Win Vault
        if (isset($vm['win_vault']) && is_array($vm['win_vault'])) {
            if (($vm['win_vault']['status'] ?? '') === 'unavailable') {
                $vm['win_vault']['items']            = [];
                $vm['win_vault']['personal_count']   = null;
                $vm['win_vault']['favourites_count'] = null;
                $vm['win_vault']['recorded_count']   = null;
                $vm['win_vault']['total_all_count']  = null;
                $vm['win_vault']['filtered_count']   = null;
                $vm['win_vault']['total_pages']      = null;
            } else {
                $cleanItems = [];
                foreach ((array) ($vm['win_vault']['items'] ?? []) as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $isPersonal = !empty($item['is_personal_win'])
                        || ($item['source_tool'] ?? '') === 'personal'
                        || ($item['badge_label'] ?? '') === 'Student-reported';
                    if ($isPersonal) {
                        continue;
                    }
                    $item['why_it_mattered']   = null;
                    $item['private_note']      = null;
                    $item['is_favourite']      = false;
                    $item['can_edit_personal'] = false;
                    $item['can_annotate']      = false;
                    $cleanItems[] = $item;
                }
                $vm['win_vault']['items']            = $cleanItems;
                $vm['win_vault']['personal_count']   = 0;
                $vm['win_vault']['favourites_count'] = 0;

                // Preserve authoritative parent-safe totals and pagination without clobbering with single-page count
                $parentTotal = isset($vm['win_vault']['recorded_count']) && $vm['win_vault']['recorded_count'] !== null
                    ? (int) $vm['win_vault']['recorded_count']
                    : (int) ($vm['win_vault']['total_all_count'] ?? count($cleanItems));
                $vm['win_vault']['recorded_count']  = $parentTotal;
                $vm['win_vault']['total_all_count'] = $parentTotal;

                if (!isset($vm['win_vault']['filtered_count']) || $vm['win_vault']['filtered_count'] === null) {
                    $vm['win_vault']['filtered_count'] = count($cleanItems);
                }
                $perPage = max(1, (int) ($vm['win_vault']['per_page'] ?? 12));
                $vm['win_vault']['total_pages'] = max(1, (int) ceil(((int) $vm['win_vault']['filtered_count']) / $perPage));
            }
        }

        // 2. Scrub Overview
        if (isset($vm['overview']) && is_array($vm['overview'])) {
            if (isset($vm['overview']['suggested_win']) && is_array($vm['overview']['suggested_win'])) {
                $sw = $vm['overview']['suggested_win'];
                $isPersonalSw = !empty($sw['is_personal_win'])
                    || ($sw['source_tool'] ?? '') === 'personal'
                    || ($sw['badge_label'] ?? '') === 'Student-reported';
                if ($isPersonalSw) {
                    $vm['overview']['suggested_win'] = null;
                } else {
                    $vm['overview']['suggested_win']['why_it_mattered'] = null;
                    $vm['overview']['suggested_win']['private_note']    = null;
                    $vm['overview']['suggested_win']['is_favourite']    = false;
                }
            }

            if (isset($vm['overview']['work_learning_evidence']['strategy_applications']['items']) && is_array($vm['overview']['work_learning_evidence']['strategy_applications']['items'])) {
                foreach ($vm['overview']['work_learning_evidence']['strategy_applications']['items'] as &$sItem) {
                    if (is_array($sItem)) {
                        $sItem['follow_up_change_note'] = null;
                        $sItem['chosen_action_text']    = null;
                    }
                }
                unset($sItem);
            }

            if (isset($vm['overview']['daily_missions']['blocked_items']) && is_array($vm['overview']['daily_missions']['blocked_items'])) {
                foreach ($vm['overview']['daily_missions']['blocked_items'] as &$bItem) {
                    if (is_array($bItem)) {
                        $bItem['blocked_reason'] = '';
                        $bItem['next_step']      = '';
                        $bItem['notes']          = '';
                        $bItem['reflection']     = '';
                    }
                }
                unset($bItem);
            }

            if (isset($vm['overview']['recorded_focus_time']['distraction_notes'])) {
                $vm['overview']['recorded_focus_time']['distraction_notes'] = [];
            }
        }

        // 3. Scrub Activity History
        if (isset($vm['activity_history']) && is_array($vm['activity_history'])) {
            if (($vm['activity_history']['status'] ?? '') === 'unavailable') {
                $vm['activity_history']['items']            = [];
                $vm['activity_history']['total_all_count']  = null;
                $vm['activity_history']['filtered_count']   = null;
                $vm['activity_history']['total_pages']      = null;
            } else {
                $cleanHistory = [];
                foreach ((array) ($vm['activity_history']['items'] ?? []) as $hItem) {
                    if (!is_array($hItem)) {
                        continue;
                    }
                    $isPersonalH = !empty($hItem['is_personal_win'])
                        || ($hItem['source_tool'] ?? '') === 'personal'
                        || ($hItem['source'] ?? '') === 'personal'
                        || ($hItem['evidence_type'] ?? '') === 'student_reported_win';
                    if ($isPersonalH) {
                        continue;
                    }
                    $hItem['why_it_mattered'] = null;
                    $hItem['private_note']    = null;
                    if (isset($hItem['follow_up_change_note'])) {
                        $hItem['follow_up_change_note'] = null;
                    }
                    if (isset($hItem['chosen_action_text'])) {
                        $hItem['chosen_action_text'] = null;
                    }
                    $cleanHistory[] = $hItem;
                }
                $vm['activity_history']['items'] = $cleanHistory;

                // Preserve authoritative parent-safe totals and pagination without clobbering with single-page count
                if (!isset($vm['activity_history']['total_all_count']) || $vm['activity_history']['total_all_count'] === null) {
                    $vm['activity_history']['total_all_count'] = count($cleanHistory);
                }
                if (!isset($vm['activity_history']['filtered_count']) || $vm['activity_history']['filtered_count'] === null) {
                    $vm['activity_history']['filtered_count'] = count($cleanHistory);
                }
                $histPerPage = max(1, (int) ($vm['activity_history']['per_page'] ?? 15));
                $vm['activity_history']['total_pages'] = max(1, (int) ceil(((int) $vm['activity_history']['filtered_count']) / $histPerPage));
            }
        }

        // 4. Scrub initial evidence detail if any
        if (isset($vm['initial_evidence_detail']) && is_array($vm['initial_evidence_detail'])) {
            try {
                $vm['initial_evidence_detail'] = $this->projectParentSafeEvidenceDetail($vm['initial_evidence_detail']);
            } catch (Throwable $e) {
                $vm['initial_evidence_detail'] = null;
            }
        }

        return $vm;
    }

    /**
     * Project parent-safe Evidence Detail.
     *
     * @param array<string, mixed> $detail
     * @return array<string, mixed>
     */
    public function projectParentSafeEvidenceDetail(array $detail): array
    {
        $sourceTool = strtolower(trim((string) ($detail['source_tool'] ?? '')));
        $isPersonal = !empty($detail['is_personal_win']) || in_array($sourceTool, ['personal', 'manual', 'personal_win'], true);
        if ($isPersonal) {
            throw new ProgressWinsConflictException('Personal wins are private to the student.', 'parent_private_restricted', 403);
        }
        $detail['private_note'] = null;
        $detail['is_favourite'] = false;
        if (isset($detail['original_evidence']) && is_array($detail['original_evidence'])) {
            $detail['original_evidence']['why_it_mattered'] = null;
            $detail['original_evidence']['private_note'] = null;
            if (isset($detail['original_evidence']['follow_up_change_note'])) {
                $detail['original_evidence']['follow_up_change_note'] = null;
            }
            if (isset($detail['original_evidence']['chosen_action_text'])) {
                $detail['original_evidence']['chosen_action_text'] = null;
            }
        }
        return $detail;
    }

    /**
     * Resolve authoritative Evidence Detail for a Win Vault achievement or Activity History row (`GET /refocus/progress-wins/evidence`).
     *
     * Strictly distinguishes:
     * 1. `original_evidence` (immutable completion/attempt snapshot at commit time)
     * 2. `current_source_state` (live source state or `Evidence unavailable`)
     * 3. `subsequent_changes` (traceable edits, reopenings, or reward reversals since original completion)
     *
     * Never presents current edited task title/objective as though it were immutable original completion evidence.
     *
     * @return array<string, mixed>
     */
    public function getEvidenceDetail(int $studentId, string $evidenceKey, bool $isParentViewer = false): array
    {
        $this->triggerFailureCheckpointIfArmed($studentId, 'read_evidence');

        $evidenceKey = trim($evidenceKey);
        if ($evidenceKey === '' || !str_contains($evidenceKey, ':')) {
            throw new InvalidArgumentException('Invalid evidence_key.');
        }

        [$kind, $rest] = explode(':', $evidenceKey, 2);
        $kind = strtolower(trim($kind));
        $tz   = $this->resolveStudentTimezone($studentId);
        $rangeBounds = $this->resolveDateRange($studentId, []);

        if ($kind === 'win') {
            $winId = (int) $rest;
            if ($winId <= 0) {
                throw new InvalidArgumentException('Invalid win_id in evidence_key.');
            }
            $tWins = $this->wpdb->prefix . 'cnm_win_vault';
            if (!$this->tableExistsChecked($tWins)) {
                throw new RuntimeException('Win Vault table is unavailable.', 503);
            }
            $this->wpdb->last_error = '';
            $winRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$tWins} WHERE win_id = %d LIMIT 1",
                $winId
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to read Win Vault evidence: ' . $this->wpdb->last_error, 503);
            }
            if (!$winRow || !empty($winRow['deleted_at'])) {
                return [
                    'status'               => 'evidence_unavailable',
                    'evidence_key'         => $evidenceKey,
                    'title'                => 'Evidence unavailable',
                    'source_label'         => 'Win Vault',
                    'validity_status'      => 'evidence_unavailable',
                    'validity_label'       => 'Evidence unavailable',
                    'original_evidence'    => null,
                    'current_source_state' => [
                        'status'  => 'unavailable',
                        'summary' => 'This Win Vault record was deleted or is no longer available.',
                    ],
                    'subsequent_changes'   => ['Record is no longer available.'],
                    'source_action'        => null,
                ];
            }
            if ((int) ($winRow['student_id'] ?? 0) !== $studentId) {
                throw new ProgressWinsConflictException('You do not have permission to view this achievement evidence.', 'forbidden_ownership', 403);
            }
            $sourceTool = strtolower(trim((string) ($winRow['source_tool'] ?? 'general')));
            $isPersonal = !empty($winRow['is_personal_win']) || in_array($sourceTool, ['personal', 'manual', 'personal_win'], true);
            if ($isParentViewer && $isPersonal) {
                throw new ProgressWinsConflictException('Personal wins are private to the student.', 'parent_private_restricted', 403);
            }

            $meta = [];
            if (!empty($winRow['metadata_json']) && is_string($winRow['metadata_json'])) {
                $dec = json_decode($winRow['metadata_json'], true);
                if (is_array($dec)) {
                    $meta = $dec;
                }
            }
            $eventKey = (string) ($winRow['event_key'] ?? '');

            // If this win is backed by a Daily Mission completion, delegate to mission evidence resolver with win context
            if ($sourceTool === 'daily_missions' || str_starts_with($eventKey, 'mission_')) {
                $taskId = (string) ($meta['task_id'] ?? '');
                $objVer = max(1, (int) ($meta['objective_version'] ?? 1));
                if ($taskId === '' && preg_match('/^mission_\d+_(.+)_v(\d+)$/', $eventKey, $m)) {
                    $taskId = $m[1];
                    $objVer = max(1, (int) $m[2]);
                }
                if ($taskId !== '') {
                    return $this->resolveMissionEvidenceDetail($studentId, $taskId, $objVer, $winRow, $isParentViewer, $rangeBounds);
                }
            }

            // If backed by a Focus Block session
            if ($sourceTool === 'focus_blocks' || str_starts_with($eventKey, 'focus_block_session_')) {
                $sessId = (int) ($meta['session_id'] ?? 0);
                if ($sessId <= 0 && preg_match('/^focus_block_session_\d+_(\d+)$/', $eventKey, $m)) {
                    $sessId = (int) $m[1];
                }
                if ($sessId > 0) {
                    return $this->resolveFocusEvidenceDetail($studentId, $sessId, $winRow, $isParentViewer, $rangeBounds, $tz);
                }
            }

            // Personal win or general recorded win
            $occDate = !empty($winRow['occurrence_date'])
                ? (string) $winRow['occurrence_date']
                : (!empty($meta['study_date']) ? (string) $meta['study_date'] : substr((string) ($winRow['created_at'] ?? ''), 0, 10));

            return [
                'status'               => 'ok',
                'evidence_key'         => $evidenceKey,
                'win_id'               => $winId,
                'title'                => (string) ($winRow['title'] ?? 'Achievement'),
                'source_tool'          => $isPersonal ? 'personal' : $sourceTool,
                'source_label'         => $isPersonal ? 'Personal Win' : self::formatSourceToolLabel($sourceTool),
                'badge_label'          => $isPersonal ? 'Student-reported' : 'Recorded achievement',
                'badge_variant'        => $isPersonal ? 'student_reported' : 'recorded_achievement',
                'validity_status'      => (string) ($winRow['validity_status'] ?? 'valid'),
                'validity_label'       => ucfirst(str_replace('_', ' ', (string) ($winRow['validity_status'] ?? 'valid'))),
                'original_evidence'    => [
                    'title'              => (string) ($winRow['title'] ?? ''),
                    'description'        => (string) ($winRow['description'] ?? ''),
                    'study_date'         => $occDate,
                    'recorded_at'        => (string) ($winRow['created_at'] ?? ''),
                    'evidence_reference' => (string) ($winRow['evidence_reference'] ?? ($isPersonal ? 'Student-reported personal win' : 'Recorded achievement')),
                    'why_it_mattered'    => $isParentViewer ? null : (string) ($winRow['why_it_mattered'] ?? ''),
                ],
                'current_source_state' => [
                    'status'  => 'available',
                    'summary' => $isPersonal
                        ? 'Active student-reported personal win (v' . max(1, (int) ($winRow['version'] ?? 1)) . ').'
                        : 'Recorded achievement in Win Vault.',
                ],
                'subsequent_changes'   => !empty($winRow['updated_at']) && $winRow['updated_at'] !== $winRow['created_at']
                    ? ['Updated at ' . $winRow['updated_at'] . ' (version v' . max(1, (int) ($winRow['version'] ?? 1)) . ').']
                    : [],
                'private_note'         => $isParentViewer ? null : (string) ($winRow['private_note'] ?? ''),
                'is_favourite'         => !$isParentViewer && !empty($winRow['is_favourite']),
                'source_action'        => [
                    'label' => $isPersonal ? 'Manage in Win Vault' : ('Open ' . self::formatSourceToolLabel($sourceTool)),
                    'url'   => site_url('/dashboard/refocus/progress-wins?tab=win-vault'),
                ],
            ];
        }

        if ($kind === 'mission') {
            $taskId = $rest;
            $objVer = 1;
            if (preg_match('/^(.+):v(\d+)$/', $rest, $m)) {
                $taskId = $m[1];
                $objVer = max(1, (int) $m[2]);
            }
            return $this->resolveMissionEvidenceDetail($studentId, $taskId, $objVer, null, $isParentViewer, $rangeBounds);
        }

        if ($kind === 'focus') {
            $sessId = (int) $rest;
            return $this->resolveFocusEvidenceDetail($studentId, $sessId, null, $isParentViewer, $rangeBounds, $tz);
        }

        if ($kind === 'checkpoint') {
            $attId = (int) $rest;
            return $this->resolveCheckpointEvidenceDetail($studentId, $attId);
        }

        if ($kind === 'autopsy') {
            return $this->resolveAutopsyEvidenceDetail($studentId, $rest);
        }

        if ($kind === 'weekly_review') {
            return $this->resolveWeeklyReviewEvidenceDetail($studentId, $rest);
        }

        if ($kind === 'strategy') {
            return $this->resolveStrategyEvidenceDetail($studentId, $rest, $isParentViewer);
        }

        if ($kind === 'rank_snapshot') {
            return $this->resolveRankSnapshotEvidenceDetail($studentId, rawurldecode($rest));
        }

        if ($kind === 'xp_txn') {
            return $this->resolveXpTransactionEvidenceDetail($studentId, (int) $rest);
        }

        throw new InvalidArgumentException("Unsupported evidence_key kind '{$kind}'.");
    }

    /**
     * Resolve Mission completion evidence detail, strictly separating immutable original completion evidence
     * from current live task state and subsequent edits/reopenings/reversals.
     *
     * @param array<string, mixed>|null $winRow
     * @param array<string, mixed>      $rangeBounds
     * @return array<string, mixed>
     */
    protected function resolveMissionEvidenceDetail(
        int $studentId,
        string $taskId,
        int $objectiveVersion,
        ?array $winRow,
        bool $isParentViewer,
        array $rangeBounds
    ): array {
        $plannerData = $this->loadPlannerAndMissionsReadOnly($studentId, $rangeBounds);
        $rewardsData = $this->loadRewardsLedgerReadOnly($studentId, $rangeBounds);

        $tasksById   = $plannerData['tasks_by_id'] ?? [];
        $compEvIndex = $plannerData['completion_evidence_index'] ?? [];
        $evLookupKey = "{$taskId}:v{$objectiveVersion}";
        $liveTask    = $tasksById[$taskId] ?? null;
        $compEntry   = $compEvIndex[$evLookupKey] ?? null;

        $winMeta = [];
        if ($winRow !== null && !empty($winRow['metadata_json']) && is_string($winRow['metadata_json'])) {
            $dec = json_decode($winRow['metadata_json'], true);
            if (is_array($dec)) {
                $winMeta = $dec;
            }
        }

        $boundEv = is_array($compEntry['completion_evidence'] ?? null) ? $compEntry['completion_evidence'] : null;

        // If task was deleted and no completion entry exists in planner
        if ($liveTask === null && $boundEv === null && $winRow === null) {
            return [
                'status'               => 'evidence_unavailable',
                'evidence_key'         => "mission:{$taskId}:v{$objectiveVersion}",
                'title'                => 'Evidence unavailable',
                'source_tool'          => 'daily_missions',
                'source_label'         => 'Daily Missions',
                'validity_status'      => 'evidence_unavailable',
                'validity_label'       => 'Evidence unavailable',
                'original_evidence'    => null,
                'current_source_state' => [
                    'status'  => 'unavailable',
                    'summary' => 'The source mission task was deleted or removed from the study plan.',
                ],
                'subsequent_changes'   => ['Source task deleted from canonical study plan.'],
                'source_action'        => [
                    'label' => 'Open Daily Missions',
                    'url'   => site_url('/dashboard/refocus/daily-missions'),
                ],
            ];
        }

        // Reconstruct immutable original completion evidence (NEVER substituting changed live task title/objective!)
        $origTitle     = $boundEv !== null
            ? (string) ($boundEv['title'] ?? '')
            : ($winRow !== null
                ? preg_replace('/^Mission Completed:\s*/i', '', (string) ($winRow['title'] ?? 'Study Mission'))
                : (string) ($liveTask['title'] ?? 'Study Mission'));
        $origSubject   = $boundEv !== null
            ? (string) ($boundEv['subject'] ?? 'General')
            : (string) ($winMeta['subject'] ?? ($liveTask['subject'] ?? 'General'));
        $origObjective = $boundEv !== null
            ? (string) ($boundEv['objective'] ?? '')
            : (string) ($winMeta['objective'] ?? ($liveTask['objective'] ?? ''));
        $origCriterion = $boundEv !== null
            ? (string) ($boundEv['completion_criterion'] ?? '')
            : ($winRow !== null
                ? preg_replace('/^Self-reported criterion met:\s*/i', '', (string) ($winRow['evidence_reference'] ?? ''))
                : (string) ($liveTask['completion_criterion'] ?? ''));
        $origStudyDate = $boundEv !== null
            ? (string) ($boundEv['study_date'] ?? '')
            : (string) ($winMeta['study_date'] ?? ($liveTask['completed_study_date'] ?? ($liveTask['scheduled_date'] ?? '')));
        $origRecordedAt = $boundEv !== null
            ? (string) ($boundEv['recorded_at'] ?: ($boundEv['completed_at'] ?? ''))
            : (string) ($winRow['created_at'] ?? ($liveTask['recorded_at'] ?? ''));
        $origManualMins = $boundEv !== null && isset($boundEv['manual_reported_minutes'])
            ? $boundEv['manual_reported_minutes']
            : null;

        // Check XP reward & reversal state
        $xpTxn = $rewardsData['by_source_key']["daily_missions:mission_complete_{$taskId}_v{$objectiveVersion}"]
            ?? ($rewardsData['by_source_key']["mission_complete:{$taskId}_v{$objectiveVersion}"]
                ?? ($rewardsData['by_source_key']["daily_missions:{$taskId}_v{$objectiveVersion}"]
                    ?? ($rewardsData['by_source_key']["mission_complete:{$taskId}"] ?? null)));
        $rewardReversed = !empty($xpTxn['is_reversed_original']);

        $subsequentChanges = [];
        $validityStatus    = 'valid';
        $validityLabel     = 'Valid completion evidence';

        if ($liveTask === null) {
            $validityStatus      = 'evidence_unavailable';
            $validityLabel       = 'Evidence unavailable';
            $currentStateSummary = [
                'status'  => 'unavailable',
                'summary' => 'The source mission task is no longer present in the study plan. Original completion evidence above is preserved.',
            ];
            $subsequentChanges[] = 'Source task was removed from the canonical study plan after completion.';
        } else {
            $liveObjVer    = max(1, (int) ($liveTask['objective_version'] ?? 1));
            $liveTitle     = (string) ($liveTask['title'] ?? '');
            $liveObjective = (string) ($liveTask['objective'] ?? '');
            $liveCriterion = (string) ($liveTask['completion_criterion'] ?? '');
            $liveStatus    = (string) ($liveTask['status'] ?? 'Not Started');
            $isRetracted   = ($compEntry !== null && ($compEntry['completion_valid'] ?? true) === false);

            if ($isRetracted) {
                $validityStatus = 'corrected';
                $validityLabel  = 'Corrected · Completion retracted/reopened';
                $reasonTxt      = (string) ($compEntry['retracted_reason'] ?? 'reopened');
                $subsequentChanges[] = "Completion for Objective v{$objectiveVersion} was retracted ({$reasonTxt}).";
            }
            if ($liveObjVer > $objectiveVersion) {
                $validityStatus = 'superseded';
                $validityLabel  = "Superseded · Task advanced to Objective v{$liveObjVer}";
                $subsequentChanges[] = "Task objective/criterion was later edited, advancing from Objective v{$objectiveVersion} to v{$liveObjVer}.";
            }
            if ($liveTitle !== '' && $origTitle !== '' && $liveTitle !== $origTitle) {
                if ($validityStatus === 'valid') {
                    $validityStatus = 'superseded';
                    $validityLabel  = 'Superseded · Task title edited';
                }
                $subsequentChanges[] = sprintf('Task title was later changed from "%s" to "%s".', $origTitle, $liveTitle);
            }
            if ($liveObjective !== $origObjective && ($liveObjective !== '' || $origObjective !== '')) {
                $subsequentChanges[] = sprintf('Task objective changed from "%s" to "%s".', $origObjective ?: '(none)', $liveObjective ?: '(none)');
            }
            if ($liveCriterion !== $origCriterion && ($liveCriterion !== '' || $origCriterion !== '')) {
                $subsequentChanges[] = sprintf('Completion criterion changed from "%s" to "%s".', $origCriterion ?: '(none)', $liveCriterion ?: '(none)');
            }

            $currentStateSummary = [
                'status'               => 'available',
                'task_id'              => $taskId,
                'current_title'        => $liveTitle,
                'current_subject'      => (string) ($liveTask['subject'] ?? 'General'),
                'current_objective'    => $liveObjective,
                'current_criterion'    => $liveCriterion,
                'current_version'      => $liveObjVer,
                'current_status'       => $liveStatus,
                'scheduled_date'       => $liveTask['scheduled_date'] ?? null,
                'summary'              => sprintf(
                    'Current task "%s" is at Objective v%d with status "%s".',
                    $liveTitle,
                    $liveObjVer,
                    $liveStatus
                ),
            ];
        }

        if ($rewardReversed) {
            $validityStatus = 'reward_reversed';
            $validityLabel  = 'Reward reversed';
            $subsequentChanges[] = sprintf(
                'XP reward (+%d XP, Transaction #%d) was reversed on %s (%s).',
                (int) ($xpTxn['xp_amount'] ?? 50),
                (int) ($xpTxn['transaction_id'] ?? 0),
                (string) ($xpTxn['reversed_at'] ?? 'later date'),
                (string) ($xpTxn['reversal_reason'] ?? 'source correction')
            );
        }

        $missionsUrl = $origStudyDate !== ''
            ? add_query_arg('date', $origStudyDate, site_url('/dashboard/refocus/daily-missions'))
            : site_url('/dashboard/refocus/daily-missions');

        return [
            'status'               => 'ok',
            'evidence_key'         => $winRow !== null ? ('win:' . (int) $winRow['win_id']) : "mission:{$taskId}:v{$objectiveVersion}",
            'win_id'               => $winRow !== null ? (int) $winRow['win_id'] : null,
            'title'                => 'Mission Evidence: ' . $origTitle,
            'source_tool'          => 'daily_missions',
            'source_label'         => 'Daily Missions',
            'badge_label'          => 'Recorded achievement',
            'badge_variant'        => 'recorded_achievement',
            'validity_status'      => $validityStatus,
            'validity_label'       => $validityLabel,
            'original_evidence'    => [
                'task_id'                 => $taskId,
                'objective_version'       => $objectiveVersion,
                'title'                   => $origTitle,
                'subject'                 => $origSubject,
                'objective'               => $origObjective,
                'completion_criterion'    => $origCriterion,
                'study_date'              => $origStudyDate,
                'recorded_at'             => $origRecordedAt,
                'manual_reported_minutes' => $origManualMins,
                'evidence_reference'      => "Task {$taskId} · Objective v{$objectiveVersion}",
            ],
            'current_source_state' => $currentStateSummary,
            'subsequent_changes'   => $subsequentChanges,
            'reward_reversed'      => $rewardReversed,
            'reward_detail'        => $xpTxn !== null ? [
                'original_xp'             => (int) $xpTxn['xp_amount'],
                'original_transaction_id' => (int) $xpTxn['transaction_id'],
                'earned_at'               => (string) $xpTxn['earned_at'],
                'is_reversed'             => $rewardReversed,
                'reversed_at'             => $xpTxn['reversed_at'] ?? null,
                'reversal_reason'         => $xpTxn['reversal_reason'] ?? null,
                'reversal_transaction_id' => $xpTxn['linked_reversal_txn_id'] ?? null,
            ] : null,
            'private_note'         => ($winRow !== null && !$isParentViewer) ? (string) ($winRow['private_note'] ?? '') : null,
            'is_favourite'         => ($winRow !== null && !$isParentViewer) && !empty($winRow['is_favourite']),
            'source_action'        => [
                'label' => 'Open in Daily Missions to make corrections',
                'url'   => $missionsUrl,
            ],
        ];
    }

    /**
     * Resolve Focus Block session evidence detail.
     *
     * @param array<string, mixed>|null $winRow
     * @param array<string, mixed>      $rangeBounds
     * @return array<string, mixed>
     */
    protected function resolveFocusEvidenceDetail(
        int $studentId,
        int $sessionId,
        ?array $winRow,
        bool $isParentViewer,
        array $rangeBounds,
        DateTimeZone $tz
    ): array {
        $tFocus = $this->wpdb->prefix . 'cnm_focus_sessions';
        if (!$this->tableExistsChecked($tFocus)) {
            throw new RuntimeException('Focus sessions table is unavailable.', 503);
        }
        $this->wpdb->last_error = '';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$tFocus} WHERE session_id = %d LIMIT 1",
            $sessionId
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to read Focus Block session: ' . $this->wpdb->last_error, 503);
        }
        if ($row && (int) ($row['student_id'] ?? 0) !== $studentId) {
            throw new ProgressWinsConflictException('You do not have permission to view this Focus Block evidence.', 'forbidden_ownership', 403);
        }

        if (!$row) {
            return [
                'status'               => 'evidence_unavailable',
                'evidence_key'         => $winRow !== null ? ('win:' . (int) $winRow['win_id']) : ('focus:' . $sessionId),
                'win_id'               => $winRow !== null ? (int) $winRow['win_id'] : null,
                'title'                => $winRow !== null ? (string) $winRow['title'] : 'Evidence unavailable',
                'source_tool'          => 'focus_blocks',
                'source_label'         => 'Focus Blocks',
                'validity_status'      => 'evidence_unavailable',
                'validity_label'       => 'Evidence unavailable',
                'original_evidence'    => $winRow !== null ? [
                    'title'              => (string) $winRow['title'],
                    'description'        => (string) $winRow['description'],
                    'recorded_at'        => (string) $winRow['created_at'],
                    'evidence_reference' => (string) $winRow['evidence_reference'],
                ] : null,
                'current_source_state' => [
                    'status'  => 'unavailable',
                    'summary' => 'The source Focus Block session record was deleted or is unavailable.',
                ],
                'subsequent_changes'   => ['Source Focus Block session record is no longer present.'],
                'source_action'        => [
                    'label' => 'Open Focus Blocks',
                    'url'   => site_url('/dashboard/refocus/focus-blocks'),
                ],
            ];
        }

        $confSecs = isset($row['confirmed_duration_seconds']) && $row['confirmed_duration_seconds'] !== null
            ? (int) $row['confirmed_duration_seconds']
            : ((int) ($row['duration_seconds'] ?? 0) > 0 ? (int) $row['duration_seconds'] : ((int) ($row['duration_minutes'] ?? 0) * 60));
        $compStatus = strtolower(trim((string) ($row['completion_status'] ?? 'completed')));
        $attrMap = [];
        if (!empty($row['daily_attribution_json']) && is_string($row['daily_attribution_json'])) {
            $dec = json_decode($row['daily_attribution_json'], true);
            if (is_array($dec)) {
                $attrMap = $dec;
            }
        }
        $recAt = (string) ($row['completed_at'] ?? ($row['started_at'] ?? ''));
        $studyDate = !empty($attrMap) ? (string) array_key_first($attrMap) : substr($recAt, 0, 10);

        $subsequentChanges = [];
        $validityStatus = 'valid';
        $validityLabel  = 'Valid timer record';
        if ($compStatus === 'abandoned') {
            $validityStatus = 'corrected';
            $validityLabel  = 'Corrected · Marked abandoned';
            $subsequentChanges[] = 'Session status was changed to abandoned.';
        }

        return [
            'status'               => 'ok',
            'evidence_key'         => $winRow !== null ? ('win:' . (int) $winRow['win_id']) : ('focus:' . $sessionId),
            'win_id'               => $winRow !== null ? (int) $winRow['win_id'] : null,
            'title'                => 'Focus Block: ' . (string) ($row['objective'] ?: 'Focus Session #' . $sessionId),
            'source_tool'          => 'focus_blocks',
            'source_label'         => 'Focus Blocks',
            'badge_label'          => 'Recorded achievement',
            'badge_variant'        => 'recorded_achievement',
            'validity_status'      => $validityStatus,
            'validity_label'       => $validityLabel,
            'original_evidence'    => [
                'session_id'          => $sessionId,
                'title'               => (string) ($row['objective'] ?: 'Focus Session'),
                'subject'             => (string) ($row['subject'] ?? 'General'),
                'chapter'             => (string) ($row['chapter'] ?? ''),
                'duration_seconds'    => $confSecs,
                'duration_formatted'  => self::formatDurationSeconds($confSecs),
                'completion_status'   => $compStatus,
                'daily_attribution'   => $attrMap,
                'study_date'          => $studyDate,
                'recorded_at'         => $recAt,
                'evidence_reference'  => "Focus Session #{$sessionId} (" . self::formatDurationSeconds($confSecs) . ")",
            ],
            'current_source_state' => [
                'status'  => 'available',
                'summary' => sprintf(
                    'Session #%d (%s) · %s · Status: %s.',
                    $sessionId,
                    (string) ($row['subject'] ?? 'General'),
                    self::formatDurationSeconds($confSecs),
                    ucwords(str_replace('_', ' ', $compStatus))
                ),
            ],
            'subsequent_changes'   => $subsequentChanges,
            'private_note'         => ($winRow !== null && !$isParentViewer) ? (string) ($winRow['private_note'] ?? '') : null,
            'is_favourite'         => ($winRow !== null && !$isParentViewer) && !empty($winRow['is_favourite']),
            'source_action'        => [
                'label' => 'Open Focus Blocks',
                'url'   => site_url('/dashboard/refocus/focus-blocks'),
            ],
        ];
    }

    /**
     * Resolve Checkpoint Attempt evidence detail.
     *
     * @return array<string, mixed>
     */
    protected function resolveCheckpointEvidenceDetail(int $studentId, int $attemptId): array
    {
        $tAttempts = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        if (!$this->tableExistsChecked($tAttempts)) {
            throw new RuntimeException('Checkpoint attempts table is unavailable.', 503);
        }
        $this->wpdb->last_error = '';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$tAttempts} WHERE id = %d LIMIT 1",
            $attemptId
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to read checkpoint attempt: ' . $this->wpdb->last_error, 503);
        }
        if ($row && (int) ($row['student_id'] ?? 0) !== $studentId) {
            throw new ProgressWinsConflictException('You do not have permission to view this checkpoint attempt.', 'forbidden_ownership', 403);
        }
        if (!$row) {
            return [
                'status'               => 'evidence_unavailable',
                'evidence_key'         => 'checkpoint:' . $attemptId,
                'title'                => 'Evidence unavailable',
                'source_tool'          => 'reinforce',
                'source_label'         => 'REINFORCE Practice',
                'validity_status'      => 'evidence_unavailable',
                'validity_label'       => 'Evidence unavailable',
                'original_evidence'    => null,
                'current_source_state' => ['status' => 'unavailable', 'summary' => 'Checkpoint attempt record is unavailable.'],
                'subsequent_changes'   => [],
                'source_action'        => ['label' => 'Open Mock Autopsy', 'url' => site_url('/dashboard/refocus/mock-autopsy')],
            ];
        }

        $chkId = (int) ($row['checkpoint_id'] ?? 0);
        $attNo = max(1, (int) ($row['attempt_number'] ?? 1));
        $detailed = json_decode((string) ($row['detailed_results'] ?? '[]'), true) ?: [];
        $practiceRepo = new PracticeLoopRepository($this->wpdb);
        $summary = $practiceRepo->buildSummary($studentId, $chkId, $attNo, is_array($detailed) ? $detailed : []);
        $counts = is_array($summary['counts'] ?? null) ? $summary['counts'] : [];
        $indCor = (int) ($counts['independent_correct'] ?? ($summary['independent_correct'] ?? 0));
        $indInc = (int) ($counts['independent_incorrect'] ?? ($summary['independent_incorrect'] ?? 0));
        $indDen = $indCor + $indInc;
        $assCnt = 0;
        $solCnt = 0;
        foreach ((array) ($summary['questions'] ?? []) as $qRow) {
            if (!empty($qRow['hint_viewed'])) {
                $assCnt++;
            }
            if (!empty($qRow['solution_viewed'])) {
                $solCnt++;
            }
        }

        return [
            'status'               => 'ok',
            'evidence_key'         => 'checkpoint:' . $attemptId,
            'title'                => "Checkpoint #{$chkId} · Attempt #{$attNo}",
            'source_tool'          => 'reinforce',
            'source_label'         => 'REINFORCE Practice',
            'badge_label'          => 'Assessment evidence',
            'badge_variant'        => 'neutral_assessment',
            'icon_type'            => 'neutral_assessment',
            'validity_status'      => 'valid',
            'validity_label'       => 'Immutable attempt snapshot',
            'original_evidence'    => [
                'title'                   => "Checkpoint #{$chkId} (Attempt #{$attNo})",
                'study_date'              => substr((string) ($row['submitted_at'] ?? ''), 0, 10),
                'recorded_at'             => (string) ($row['submitted_at'] ?? ''),
                'independent_summary'     => "{$indCor} / {$indDen} correct independently (sample size: {$indDen})",
                'assisted_count'          => $assCnt,
                'solution_viewed_count'   => $solCnt,
                'evidence_reference'      => "Attempt #{$attemptId} · Frozen question snapshot",
            ],
            'current_source_state' => [
                'status'  => 'available',
                'summary' => 'Authoritative checkpoint attempt snapshot is immutable.',
            ],
            'subsequent_changes'   => [],
            'source_action'        => [
                'label' => 'Review in Mock Autopsy',
                'url'   => add_query_arg('attempt_key', 'chk_' . $attemptId, site_url('/dashboard/refocus/mock-autopsy')),
            ],
        ];
    }

    /**
     * Resolve Mock Autopsy evidence detail.
     *
     * @return array<string, mixed>
     */
    protected function resolveAutopsyEvidenceDetail(int $studentId, string $autopsyRef): array
    {
        $tAutopsies = $this->wpdb->prefix . 'cnm_mock_autopsies';
        if (!$this->tableExistsChecked($tAutopsies)) {
            throw new RuntimeException('Mock Autopsy table is unavailable.', 503);
        }
        $this->wpdb->last_error = '';
        $row = is_numeric($autopsyRef)
            ? $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$tAutopsies} WHERE id = %d LIMIT 1", (int) $autopsyRef), ARRAY_A)
            : $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$tAutopsies} WHERE autopsy_uid = %s LIMIT 1", $autopsyRef), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to read Mock Autopsy record: ' . $this->wpdb->last_error, 503);
        }
        if ($row && (int) ($row['student_id'] ?? 0) !== $studentId) {
            throw new ProgressWinsConflictException('You do not have permission to view this Mock Autopsy record.', 'forbidden_ownership', 403);
        }
        if (!$row) {
            return [
                'status'               => 'evidence_unavailable',
                'evidence_key'         => 'autopsy:' . $autopsyRef,
                'title'                => 'Evidence unavailable',
                'source_tool'          => 'mock_autopsy',
                'source_label'         => 'Mock Autopsy',
                'validity_status'      => 'evidence_unavailable',
                'validity_label'       => 'Evidence unavailable',
                'original_evidence'    => null,
                'current_source_state' => ['status' => 'unavailable', 'summary' => 'Mock Autopsy record is unavailable.'],
                'subsequent_changes'   => [],
                'source_action'        => ['label' => 'Open Mock Autopsy', 'url' => site_url('/dashboard/refocus/mock-autopsy')],
            ];
        }

        $attKey = !empty($row['checkpoint_attempt_id'])
            ? ('chk_' . (int) $row['checkpoint_attempt_id'])
            : (!empty($row['score_id']) ? ('score_' . (int) $row['score_id']) : '');
        $corrs = json_decode((string) ($row['selected_corrections_json'] ?? '[]'), true) ?: [];

        return [
            'status'               => 'ok',
            'evidence_key'         => 'autopsy:' . ($row['autopsy_uid'] ?: $row['id']),
            'title'                => 'Mock Autopsy (' . ($attKey ?: $row['autopsy_uid']) . ')',
            'source_tool'          => 'mock_autopsy',
            'source_label'         => 'Mock Autopsy',
            'badge_label'          => 'Recorded achievement',
            'badge_variant'        => 'recorded_achievement',
            'validity_status'      => 'valid',
            'validity_label'       => ucfirst((string) ($row['status'] ?? 'in_progress')),
            'original_evidence'    => [
                'title'              => 'Mock Autopsy Analysis (' . ($attKey ?: $row['autopsy_uid']) . ')',
                'study_date'         => substr((string) ($row['reviewed_at'] ?? ($row['updated_at'] ?? '')), 0, 10),
                'recorded_at'        => (string) ($row['reviewed_at'] ?? ($row['updated_at'] ?? '')),
                'evidence_reference' => count($corrs) . ' corrective action(s) recorded · v' . max(1, (int) ($row['version'] ?? 1)),
            ],
            'current_source_state' => [
                'status'  => 'available',
                'summary' => sprintf('Autopsy status: %s (v%d).', (string) ($row['status'] ?? 'in_progress'), max(1, (int) ($row['version'] ?? 1))),
            ],
            'subsequent_changes'   => [],
            'source_action'        => [
                'label' => 'Open Mock Autopsy',
                'url'   => $attKey !== ''
                    ? add_query_arg('attempt_key', $attKey, site_url('/dashboard/refocus/mock-autopsy'))
                    : site_url('/dashboard/refocus/mock-autopsy'),
            ],
        ];
    }

    /**
     * Resolve Weekly Review evidence detail.
     *
     * @return array<string, mixed>
     */
    protected function resolveWeeklyReviewEvidenceDetail(int $studentId, string $weekKey): array
    {
        $tReviews = $this->wpdb->prefix . 'cnm_weekly_reviews';
        if (!$this->tableExistsChecked($tReviews)) {
            throw new RuntimeException('Weekly reviews table is unavailable.', 503);
        }
        $this->wpdb->last_error = '';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$tReviews} WHERE student_id = %d AND week_key = %s LIMIT 1",
            $studentId,
            $weekKey
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to read Weekly Review record: ' . $this->wpdb->last_error, 503);
        }
        if (!$row) {
            return [
                'status'               => 'evidence_unavailable',
                'evidence_key'         => 'weekly_review:' . $weekKey,
                'title'                => 'Evidence unavailable',
                'source_tool'          => 'weekly_review',
                'source_label'         => 'Weekly Review',
                'validity_status'      => 'evidence_unavailable',
                'validity_label'       => 'Evidence unavailable',
                'original_evidence'    => null,
                'current_source_state' => ['status' => 'unavailable', 'summary' => 'Weekly Review record is unavailable.'],
                'subsequent_changes'   => [],
                'source_action'        => ['label' => 'Open Weekly Review', 'url' => site_url('/dashboard/refocus/weekly-review')],
            ];
        }

        $applied    = json_decode((string) ($row['applied_adjustments_json'] ?? '[]'), true) ?: [];
        $amendments = json_decode((string) ($row['amendments_json'] ?? '[]'), true) ?: [];
        $changes    = [];
        foreach ((array) $amendments as $am) {
            if (is_array($am) && !empty($am['created_at'])) {
                $changes[] = 'Dated amendment added on ' . $am['created_at'] . '.';
            }
        }

        return [
            'status'               => 'ok',
            'evidence_key'         => 'weekly_review:' . $weekKey,
            'title'                => 'Weekly Review (' . $weekKey . ')',
            'source_tool'          => 'weekly_review',
            'source_label'         => 'Weekly Review',
            'badge_label'          => 'Recorded achievement',
            'badge_variant'        => 'recorded_achievement',
            'validity_status'      => !empty($changes) ? 'superseded' : 'valid',
            'validity_label'       => !empty($changes) ? 'Amended (' . count($changes) . ')' : 'Completed',
            'original_evidence'    => [
                'title'              => 'Weekly Review (' . $weekKey . ')',
                'study_date'         => substr((string) ($row['completed_at'] ?? ''), 0, 10),
                'recorded_at'        => (string) ($row['completed_at'] ?? ''),
                'evidence_reference' => count($applied) . ' plan adjustment(s) applied · Frozen Step 1 evidence snapshot preserved',
            ],
            'current_source_state' => [
                'status'  => 'available',
                'summary' => sprintf('Review status: %s (v%d).', (string) ($row['review_status'] ?? 'completed'), max(1, (int) ($row['version'] ?? 1))),
            ],
            'subsequent_changes'   => $changes,
            'source_action'        => [
                'label' => 'Open Weekly Review',
                'url'   => add_query_arg('week_key', $weekKey, site_url('/dashboard/refocus/weekly-review')),
            ],
        ];
    }

    /**
     * Resolve Strategy Application evidence detail.
     *
     * @return array<string, mixed>
     */
    protected function resolveStrategyEvidenceDetail(int $studentId, string $appUid, bool $isParentViewer = false): array
    {
        $tApps = $this->wpdb->prefix . 'cnm_strategy_applications';
        if (!$this->tableExistsChecked($tApps)) {
            throw new RuntimeException('Strategy applications table is unavailable.', 503);
        }
        $this->wpdb->last_error = '';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$tApps} WHERE application_uid = %s LIMIT 1",
            $appUid
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to read Strategy application: ' . $this->wpdb->last_error, 503);
        }
        if ($row && (int) ($row['student_id'] ?? 0) !== $studentId) {
            throw new ProgressWinsConflictException('You do not have permission to view this Strategy Session application.', 'forbidden_ownership', 403);
        }
        if (!$row) {
            return [
                'status'               => 'evidence_unavailable',
                'evidence_key'         => 'strategy:' . $appUid,
                'title'                => 'Evidence unavailable',
                'source_tool'          => 'strategy_sessions',
                'source_label'         => 'Strategy Sessions',
                'validity_status'      => 'evidence_unavailable',
                'validity_label'       => 'Evidence unavailable',
                'original_evidence'    => null,
                'current_source_state' => ['status' => 'unavailable', 'summary' => 'Strategy application record is unavailable.'],
                'subsequent_changes'   => [],
                'source_action'        => ['label' => 'Open Strategy Sessions', 'url' => site_url('/dashboard/refocus/strategy-sessions')],
            ];
        }

        $history = json_decode((string) ($row['follow_up_history_json'] ?? '[]'), true) ?: [];
        $changes = [];
        foreach ((array) $history as $h) {
            if (is_array($h) && !empty($h['recorded_at'])) {
                $changes[] = 'Follow-up (' . ($h['outcome'] ?? 'updated') . ') recorded at ' . $h['recorded_at'] . '.';
            }
        }

        return [
            'status'               => 'ok',
            'evidence_key'         => 'strategy:' . $appUid,
            'title'                => 'Strategy Method: ' . (string) ($row['method_title'] ?: $row['session_title_snapshot']),
            'source_tool'          => 'strategy_sessions',
            'source_label'         => 'Strategy Sessions',
            'badge_label'          => 'Student-reported',
            'badge_variant'        => 'student_reported',
            'validity_status'      => 'valid',
            'validity_label'       => 'Student-reported trial',
            'original_evidence'    => [
                'title'                 => (string) ($row['method_title'] ?: $row['session_title_snapshot']),
                'study_date'            => (string) ($row['explicit_target_date'] ?: ($row['target_date'] ?: substr((string) ($row['created_at'] ?? ''), 0, 10))),
                'recorded_at'           => (string) ($row['tried_reported_at'] ?: ($row['created_at'] ?? '')),
                'evidence_reference'    => "Application {$appUid} · Session v" . max(1, (int) ($row['session_version'] ?? 1)),
                'chosen_action_text'    => $isParentViewer ? null : (string) ($row['chosen_action_text'] ?? ''),
                'follow_up_change_note' => $isParentViewer ? null : (string) ($row['follow_up_change_note'] ?? ''),
            ],
            'current_source_state' => [
                'status'  => 'available',
                'summary' => sprintf(
                    'Current status: %s%s (v%d).',
                    (string) ($row['application_status'] ?? 'chosen'),
                    !empty($row['feedback_outcome']) ? (' · Outcome: ' . $row['feedback_outcome']) : '',
                    max(1, (int) ($row['version'] ?? 1))
                ),
            ],
            'subsequent_changes'   => $changes,
            'source_action'        => [
                'label' => 'Open Strategy Sessions',
                'url'   => site_url('/dashboard/refocus/strategy-sessions'),
            ],
        ];
    }

    /**
     * Resolve Rank Snapshot rating change evidence detail.
     *
     * @return array<string, mixed>
     */
    protected function resolveRankSnapshotEvidenceDetail(int $studentId, string $topicKey): array
    {
        $rankState = $this->toolRepo->getCurrentState($studentId, 'rank_snapshot', 'default');
        $rData     = ($rankState !== null && is_array($rankState->data_decoded ?? null)) ? $rankState->data_decoded : [];
        $chapInfo  = $rData['chapters'][$topicKey] ?? null;

        return [
            'status'               => 'ok',
            'evidence_key'         => 'rank_snapshot:' . rawurlencode($topicKey),
            'title'                => 'Topic Self-Rating: ' . ucwords(str_replace(['_', '-'], ' ', $topicKey)),
            'source_tool'          => 'rank_snapshot',
            'source_label'         => 'Rank Snapshot',
            'badge_label'          => 'Student-reported',
            'badge_variant'        => 'student_reported',
            'validity_status'      => 'valid',
            'validity_label'       => 'Student-reported self-rating',
            'original_evidence'    => [
                'title'              => ucwords(str_replace(['_', '-'], ' ', $topicKey)),
                'evidence_reference' => 'Student self-assessment in Rank Snapshot (not verified academic mastery)',
            ],
            'current_source_state' => [
                'status'  => 'available',
                'summary' => is_array($chapInfo) && !empty($chapInfo['grade'])
                    ? ('Current self-rating in Rank Snapshot: ' . $chapInfo['grade'])
                    : 'Topic rating recorded in Rank Snapshot.',
            ],
            'subsequent_changes'   => [],
            'source_action'        => [
                'label' => 'Open Rank Snapshot',
                'url'   => site_url('/dashboard/refocus/rank-snapshot'),
            ],
        ];
    }

    /**
     * Resolve XP Transaction / Reversal evidence detail.
     *
     * @return array<string, mixed>
     */
    protected function resolveXpTransactionEvidenceDetail(int $studentId, int $transactionId): array
    {
        $tXp = $this->wpdb->prefix . 'cnm_xp_transactions';
        if (!$this->tableExistsChecked($tXp)) {
            throw new RuntimeException('XP transactions table is unavailable.', 503);
        }
        $this->wpdb->last_error = '';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$tXp} WHERE transaction_id = %d LIMIT 1",
            $transactionId
        ), ARRAY_A);
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to read XP transaction: ' . $this->wpdb->last_error, 503);
        }
        if ($row && (int) ($row['student_id'] ?? 0) !== $studentId) {
            throw new ProgressWinsConflictException('You do not have permission to view this XP transaction.', 'forbidden_ownership', 403);
        }
        if (!$row) {
            return [
                'status'               => 'evidence_unavailable',
                'evidence_key'         => 'xp_txn:' . $transactionId,
                'title'                => 'Evidence unavailable',
                'source_tool'          => 'rewards',
                'source_label'         => 'Rewards Ledger',
                'validity_status'      => 'evidence_unavailable',
                'validity_label'       => 'Evidence unavailable',
                'original_evidence'    => null,
                'current_source_state' => ['status' => 'unavailable', 'summary' => 'XP transaction is unavailable.'],
                'subsequent_changes'   => [],
                'source_action'        => null,
            ];
        }

        $amt = (int) ($row['xp_amount'] ?? 0);
        $isRev = ($amt < 0 || str_ends_with((string) ($row['source_type'] ?? ''), '_reversal') || !empty($row['is_reversed']));

        return [
            'status'               => 'ok',
            'evidence_key'         => 'xp_txn:' . $transactionId,
            'title'                => 'XP Ledger Transaction #' . $transactionId,
            'source_tool'          => 'rewards',
            'source_label'         => 'Rewards Ledger',
            'badge_label'          => $isRev ? 'Reward reversed' : 'Recorded reward',
            'badge_variant'        => $isRev ? 'warning' : 'recorded_achievement',
            'validity_status'      => $isRev ? 'reward_reversed' : 'valid',
            'validity_label'       => $isRev ? 'Reward reversed' : 'Active ledger entry',
            'original_evidence'    => [
                'title'              => self::formatSourceToolLabel((string) ($row['source_type'] ?? '')) . ' (' . ($amt >= 0 ? '+' : '') . $amt . ' XP)',
                'study_date'         => substr((string) ($row['earned_at'] ?? ''), 0, 10),
                'recorded_at'        => (string) ($row['earned_at'] ?? ''),
                'evidence_reference' => 'Source ID: ' . (string) ($row['source_id'] ?? '') . ' · Transaction #' . $transactionId,
            ],
            'current_source_state' => [
                'status'  => 'available',
                'summary' => $isRev
                    ? ('Reversed (' . (string) ($row['reversal_reason'] ?: 'Source retracted') . ').')
                    : 'Active reward in authoritative XP ledger.',
            ],
            'subsequent_changes'   => !empty($row['reversed_at'])
                ? ['Reversed on ' . $row['reversed_at'] . ': ' . (string) ($row['reversal_reason'] ?? '')]
                : [],
            'source_action'        => null,
        ];
    }

    // =========================================================================
    // MUTATIONS: PERSONAL WINS, FAVOURITES & PRIVATE ANNOTATIONS (SECTIONS 8, 12, 13)
    // =========================================================================

    /**
     * Validate and return a non-empty client `action_id` for idempotent mutation tracking.
     *
     * @param array<string, mixed> $payload
     */
    protected function requireValidActionId(array $payload): string
    {
        $actionId = trim(sanitize_text_field((string) ($payload['action_id'] ?? '')));
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id (1-128 chars) is required.');
        }
        return $actionId;
    }

    /**
     * Compute a deterministic SHA-256 fingerprint for a normalized request payload.
     *
     * @param array<string, mixed> $normalized
     */
    public static function computePayloadHash(array $normalized): string
    {
        ksort($normalized);
        return hash('sha256', (string) wp_json_encode($normalized));
    }

    /**
     * Persist updated student-level `version` and `action_ledger_json` in `wp_cnm_progress_wins_state`.
     *
     * @param array<string, mixed> $ledger
     */
    protected function persistStudentStateAndLedger(
        int $studentId,
        int $currentVersion,
        bool $rowExists,
        array $ledger
    ): int {
        $this->triggerFailureCheckpointIfArmed($studentId, 'save_personal_win_receipt_failure');

        $tState = $this->wpdb->prefix . 'cnm_progress_wins_state';
        if (count($ledger) > 200) {
            $cancelledEntries = [];
            $committedEntries = [];
            foreach ($ledger as $actId => $entry) {
                if (is_array($entry) && ($entry['status'] ?? '') === 'cancelled') {
                    $cancelledEntries[$actId] = $entry;
                } else {
                    $committedEntries[$actId] = $entry;
                }
            }
            if (count($committedEntries) > 200) {
                $committedEntries = array_slice($committedEntries, -200, 200, true);
            }
            $ledger = $committedEntries + $cancelledEntries;
        }
        $now = function_exists('current_time') ? current_time('mysql') : date('Y-m-d H:i:s');
        $isFixture = ($studentId > 0 && (int) get_user_meta($studentId, 'cnm_is_test_fixture', true) === 1) ? 1 : 0;

        if (!$rowExists) {
            $nextVer = 2;
            $this->wpdb->last_error = '';
            $ins = $this->wpdb->insert($tState, [
                'student_id'         => $studentId,
                'version'            => $nextVer,
                'action_ledger_json' => wp_json_encode($ledger),
                'is_test_fixture'    => $isFixture,
                'created_at'         => $now,
                'updated_at'         => $now,
            ]);
            if ($ins === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException('Failed to initialize Progress & Wins state: ' . $this->wpdb->last_error, 503);
            }
            return $nextVer;
        }

        $nextVer = $currentVersion + 1;
        $this->wpdb->last_error = '';
        $upd = $this->wpdb->update(
            $tState,
            [
                'version'            => $nextVer,
                'action_ledger_json' => wp_json_encode($ledger),
                'updated_at'         => $now,
            ],
            [
                'student_id' => $studentId,
                'version'    => $currentVersion,
            ]
        );
        if ($upd === false || !empty($this->wpdb->last_error) || (int) $upd === 0) {
            throw new RuntimeException('Failed to update Progress & Wins state version: ' . $this->wpdb->last_error, 503);
        }
        return $nextVer;
    }

    /**
     * Resolve a previously committed `action_id` from the student's durable action ledger
     * BEFORE stale-version rejection (Section 13).
     *
     * - Identical `payload_hash` -> returns committed response with `idempotent_replay = true`.
     * - Changed `payload_hash` -> throws `ProgressWinsConflictException` (`409 action_payload_conflict`).
     *
     * @param array<string, mixed> $ledger
     * @param array<string, mixed> $query
     * @return array<string, mixed>|null
     */
    protected function resolveCommittedActionOrThrowConflict(
        int $studentId,
        array $ledger,
        string $actionId,
        string $expectedOp,
        string $payloadHash,
        int $currentStateVersion,
        array $query = []
    ): ?array {
        if (!isset($ledger[$actionId]) || !is_array($ledger[$actionId])) {
            return null;
        }
        $entry = $ledger[$actionId];
        $committedHash = (string) ($entry['payload_hash'] ?? '');
        $committedOp   = (string) ($entry['op'] ?? '');

        if (($entry['status'] ?? '') === 'cancelled') {
            throw new ProgressWinsConflictException(
                'Conflict: This operation was cancelled and cannot be committed.',
                'action_cancelled',
                409,
                [
                    'action_id'       => $actionId,
                    'status'          => 'cancelled',
                    'current_version' => $currentStateVersion,
                    'workspace'       => $this->getWorkspaceViewModel($studentId, $query, false),
                ]
            );
        }

        if ($committedOp !== $expectedOp || !hash_equals($committedHash, $payloadHash)) {
            throw new ProgressWinsConflictException(
                'Conflict: This action_id was already committed with different request details. Review the current saved state before applying new edits.',
                'action_payload_conflict',
                409,
                [
                    'action_id'         => $actionId,
                    'committed_op'      => $committedOp,
                    'current_version'   => $currentStateVersion,
                    'committed_summary' => $entry['summary'] ?? null,
                    'workspace'         => $this->getWorkspaceViewModel($studentId, $query, false),
                ]
            );
        }

        $summaryData = is_array($entry['summary'] ?? null) ? $entry['summary'] : [];
        return [
            'status'            => 'ok',
            'idempotent_replay' => true,
            'replayed'          => true,
            'action_id'         => $actionId,
            'version'           => $currentStateVersion,
            'win_id'            => isset($entry['win_id']) ? (int) $entry['win_id'] : null,
            'win_version'       => isset($entry['win_version']) ? (int) $entry['win_version'] : null,
            'summary'           => $summaryData,
            'personal_win'      => $summaryData,
            'win'               => $summaryData,
            'message'           => (string) ($entry['message'] ?? 'Operation already recorded (idempotent retry).'),
            'workspace'         => $this->getWorkspaceViewModel($studentId, $query, false),
        ];
    }

    /**
     * Authoritative lookup and reconciliation of an action_id's commit/cancellation status
     * in the student's durable action ledger. Serialized with the student mutation lock.
     *
     * @param int $studentId
     * @param string $actionId
     * @param array<string, mixed> $query
     * @param bool $cancel If true and operation is not already committed, records a durable cancellation tombstone
     * @return array<string, mixed>
     */
    public function checkActionStatus(int $studentId, string $actionId, array $query = [], bool $cancel = false): array
    {
        if ($cancel) {
            return $this->cancelAction($studentId, $actionId, $query);
        }

        return $this->withStudentLock($studentId, function () use ($studentId, $actionId, $query): array {
            $state  = $this->getStudentStateReadOnly($studentId);
            $ledger = (array) ($state['action_ledger'] ?? []);

            // 1. Check in-memory / state action ledger
            if (isset($ledger[$actionId]) && is_array($ledger[$actionId])) {
                $entry = $ledger[$actionId];
                if (($entry['status'] ?? '') === 'cancelled') {
                    return [
                        'status'       => 'cancelled',
                        'action_id'    => $actionId,
                        'committed'    => false,
                        'cancelled_at' => (string) ($entry['cancelled_at'] ?? ''),
                        'version'      => (int) ($state['version'] ?? 1),
                        'workspace'    => $this->getWorkspaceViewModel($studentId, $query, false),
                    ];
                }

                $summaryData = is_array($entry['summary'] ?? null) ? $entry['summary'] : [];
                return [
                    'status'       => 'committed',
                    'action_id'    => $actionId,
                    'op'           => (string) ($entry['op'] ?? ''),
                    'committed'    => true,
                    'summary'      => $summaryData,
                    'win_id'       => isset($entry['win_id']) ? (int) $entry['win_id'] : null,
                    'win_version'  => isset($entry['win_version']) ? (int) $entry['win_version'] : null,
                    'committed_at' => (string) ($entry['committed_at'] ?? ''),
                    'version'      => (int) ($state['version'] ?? 1),
                    'workspace'    => $this->getWorkspaceViewModel($studentId, $query, false),
                ];
            }

            // 2. Check Win Vault table directly (for receipts rotated beyond 200 entries)
            $eventKey   = 'personal_win_' . $studentId . '_' . substr(hash('sha256', $studentId . ':' . $actionId), 0, 24);
            $vaultMatch = $this->queryWinVaultForActionStatus($studentId, $actionId, $eventKey);

            if ($vaultMatch) {
                return [
                    'status'       => 'committed',
                    'action_id'    => $actionId,
                    'op'           => 'save_personal_win',
                    'committed'    => true,
                    'summary'      => [
                        'win_id'          => (int) $vaultMatch['win_id'],
                        'title'           => (string) $vaultMatch['title'],
                        'occurrence_date' => (string) $vaultMatch['occurrence_date'],
                        'version'         => (int) $vaultMatch['version'],
                    ],
                    'win_id'       => (int) $vaultMatch['win_id'],
                    'win_version'  => (int) $vaultMatch['version'],
                    'committed_at' => (string) $vaultMatch['created_at'],
                    'version'      => (int) ($state['version'] ?? 1),
                    'workspace'    => $this->getWorkspaceViewModel($studentId, $query, false),
                ];
            }

            // 3. Not found in ledger or DB: check if ledger has reached maximum capacity
            $committedCount = 0;
            foreach ($ledger as $entry) {
                if (!is_array($entry) || ($entry['status'] ?? '') !== 'cancelled') {
                    $committedCount++;
                }
            }
            if ($committedCount >= 200 || count($ledger) >= 200) {
                return [
                    'status'          => 'unknown',
                    'receipt_expired' => true,
                    'action_id'       => $actionId,
                    'committed'       => false,
                    'version'         => (int) ($state['version'] ?? 1),
                    'message'         => 'Action receipt has expired from server history. Cannot authoritatively verify commit.',
                ];
            }

            return [
                'status'    => 'not_found',
                'action_id' => $actionId,
                'committed' => false,
                'version'   => (int) ($state['version'] ?? 1),
            ];
        });
    }

    /**
     * Authoritative cancellation of an uncommitted action (`POST /refocus/progress-wins/action-cancel`).
     *
     * Cancellation is safe only when:
     * - The action is definitely not committed.
     * - The action is not already cancelled (if cancelled, returns existing tombstone).
     * - The action receipt has not expired (<= 200 committed entries, or tombstone present).
     * Never relabels an expired or ambiguous action as cancelled.
     *
     * @param int $studentId
     * @param string $actionId
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function cancelAction(int $studentId, string $actionId, array $query = []): array
    {
        return $this->withStudentLock($studentId, function () use ($studentId, $actionId, $query): array {
            $state  = $this->getStudentStateReadOnly($studentId);
            $ledger = (array) ($state['action_ledger'] ?? []);

            // 1. Check in-memory / state action ledger
            if (isset($ledger[$actionId]) && is_array($ledger[$actionId])) {
                $entry = $ledger[$actionId];
                if (($entry['status'] ?? '') === 'cancelled') {
                    return [
                        'status'       => 'cancelled',
                        'action_id'    => $actionId,
                        'committed'    => false,
                        'cancelled_at' => (string) ($entry['cancelled_at'] ?? ''),
                        'version'      => (int) ($state['version'] ?? 1),
                        'workspace'    => $this->getWorkspaceViewModel($studentId, $query, false),
                    ];
                }

                $summaryData = is_array($entry['summary'] ?? null) ? $entry['summary'] : [];
                return [
                    'status'       => 'committed',
                    'action_id'    => $actionId,
                    'op'           => (string) ($entry['op'] ?? ''),
                    'committed'    => true,
                    'summary'      => $summaryData,
                    'win_id'       => isset($entry['win_id']) ? (int) $entry['win_id'] : null,
                    'win_version'  => isset($entry['win_version']) ? (int) $entry['win_version'] : null,
                    'committed_at' => (string) ($entry['committed_at'] ?? ''),
                    'version'      => (int) ($state['version'] ?? 1),
                    'workspace'    => $this->getWorkspaceViewModel($studentId, $query, false),
                    'message'      => 'Action was already committed and cannot be cancelled.',
                ];
            }

            // 2. Check Win Vault table directly
            $eventKey   = 'personal_win_' . $studentId . '_' . substr(hash('sha256', $studentId . ':' . $actionId), 0, 24);
            $vaultMatch = $this->queryWinVaultForActionStatus($studentId, $actionId, $eventKey);

            if ($vaultMatch) {
                return [
                    'status'       => 'committed',
                    'action_id'    => $actionId,
                    'op'           => 'save_personal_win',
                    'committed'    => true,
                    'summary'      => [
                        'win_id'          => (int) $vaultMatch['win_id'],
                        'title'           => (string) $vaultMatch['title'],
                        'occurrence_date' => (string) $vaultMatch['occurrence_date'],
                        'version'         => (int) $vaultMatch['version'],
                    ],
                    'win_id'       => (int) $vaultMatch['win_id'],
                    'win_version'  => (int) $vaultMatch['version'],
                    'committed_at' => (string) $vaultMatch['created_at'],
                    'version'      => (int) ($state['version'] ?? 1),
                    'workspace'    => $this->getWorkspaceViewModel($studentId, $query, false),
                    'message'      => 'Action was already committed and cannot be cancelled.',
                ];
            }

            // 3. Check saturation / expiration
            $committedCount = 0;
            foreach ($ledger as $entry) {
                if (!is_array($entry) || ($entry['status'] ?? '') !== 'cancelled') {
                    $committedCount++;
                }
            }
            if ($committedCount >= 200 || count($ledger) >= 200) {
                return [
                    'status'          => 'unknown',
                    'receipt_expired' => true,
                    'action_id'       => $actionId,
                    'committed'       => false,
                    'version'         => (int) ($state['version'] ?? 1),
                    'message'         => 'Action receipt has expired from server history. Cannot cancel ambiguous action.',
                ];
            }

            // 4. Definitely not committed, not cancelled, and not expired: write durable cancellation tombstone
            $now = function_exists('current_time') ? current_time('mysql') : date('Y-m-d H:i:s');
            $ledger[$actionId] = [
                'op'           => 'cancel',
                'status'       => 'cancelled',
                'action_id'    => $actionId,
                'cancelled_at' => $now,
                'committed_at' => $now,
            ];
            $nextVer = $this->persistStudentStateAndLedger(
                $studentId,
                (int) ($state['version'] ?? 1),
                !empty($state['row_exists']),
                $ledger
            );

            return [
                'status'       => 'cancelled',
                'action_id'    => $actionId,
                'committed'    => false,
                'cancelled_at' => $now,
                'version'      => $nextVer,
                'workspace'    => $this->getWorkspaceViewModel($studentId, $query, false),
            ];
        });
    }

    /**
     * Authoritative lookup of a personal win in the win vault table by action ID / event key.
     * Audits $this->wpdb->last_error and throws RuntimeException on failure to prevent premature cancellation.
     *
     * @param int $studentId
     * @param string $actionId
     * @param string $eventKey
     * @return array<string, mixed>|null
     */
    protected function queryWinVaultForActionStatus(int $studentId, string $actionId, string $eventKey): ?array
    {
        $this->triggerFailureCheckpointIfArmed($studentId, 'win_vault_status_fallback');
        $tWins = $this->wpdb->prefix . 'cnm_win_vault';
        $this->wpdb->last_error = '';
        $vaultMatch = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT win_id, version, title, occurrence_date, why_it_mattered, description, created_at, deleted_at 
             FROM {$tWins} 
             WHERE student_id = %d AND (event_key = %s OR metadata_json LIKE %s) 
             LIMIT 1",
            $studentId,
            $eventKey,
            '%"created_by_action_id":"' . $this->wpdb->esc_like($actionId) . '"%'
        ), ARRAY_A);

        if (!empty($this->wpdb->last_error)) {
            throw new \RuntimeException('Database query failed during win vault status check: ' . $this->wpdb->last_error);
        }

        return $vaultMatch ?: null;
    }

    /**
     * Test helper to persist ledger state directly.
     *
     * @param int $studentId
     * @param int $currentVersion
     * @param bool $rowExists
     * @param array<string, mixed> $ledger
     * @return int
     */
    public function testPersistLedger(int $studentId, int $currentVersion, bool $rowExists, array $ledger): int
    {
        return $this->persistStudentStateAndLedger($studentId, $currentVersion, $rowExists, $ledger);
    }

    /**
     * Validate and normalize personal-win input fields:
     * - `what_did_you_do` (`title`): required, non-empty, <= 250 chars
     * - `why_it_mattered`: optional, private, <= 2000 chars
     * - `description`: optional additional context/notes, private, <= 2000 chars
     * - `occurrence_date`: valid student-local calendar date, rejecting invalid/future dates
     *
     * @param array<string, mixed> $payload
     * @return array{what_did_you_do:string,why_it_mattered:string,description:string,occurrence_date:string}
     */
    protected function validatePersonalWinFields(int $studentId, array $payload): array
    {
        $what = trim(sanitize_text_field((string) ($payload['what_did_you_do'] ?? ($payload['title'] ?? ''))));
        if ($what === '') {
            throw new InvalidArgumentException('Please enter what you did ("What did you do?").');
        }
        if (mb_strlen($what) > 250) {
            $what = mb_substr($what, 0, 250);
        }

        $why = trim(sanitize_textarea_field((string) ($payload['why_it_mattered'] ?? '')));
        if (mb_strlen($why) > 2000) {
            $why = mb_substr($why, 0, 2000);
        }

        $desc = trim(sanitize_textarea_field((string) ($payload['description'] ?? ($payload['context'] ?? ''))));
        if (mb_strlen($desc) > 2000) {
            $desc = mb_substr($desc, 0, 2000);
        }

        $rawDate = trim(sanitize_text_field((string) ($payload['occurrence_date'] ?? ($payload['when_did_it_happen'] ?? ''))));
        if ($rawDate === '') {
            throw new InvalidArgumentException('Please enter when this happened ("When did it happen?" in YYYY-MM-DD format).');
        }

        $tz        = $this->resolveStudentTimezone($studentId);
        $occDt     = $this->parseStrictLocalDate($rawDate, $tz, 'occurrence_date');
        $occStr    = $occDt->format('Y-m-d');
        $todayStr  = $this->resolveStudentNow($studentId)->format('Y-m-d');

        if ($occStr > $todayStr) {
            throw new InvalidArgumentException("Occurrence date ({$occStr}) cannot be in the future (today is {$todayStr} in your timezone).");
        }

        return [
            'what_did_you_do' => $what,
            'why_it_mattered' => $why,
            'description'     => $desc,
            'occurrence_date' => $occStr,
        ];
    }

    /**
     * Create a new student-owned Personal Win (`POST /refocus/progress-wins/personal-win/create`).
     *
     * - Explicit `Student-reported` label (`is_personal_win = 1`, `source_tool = 'personal'`)
     * - Separates `occurrence_date` from server `created_at` (`recorded_at`)
     * - Preserves both `description` (additional context) and `why_it_mattered` without silent discard
     * - Awards 0 XP, never modifies streaks or academic records
     * - Wrapped in atomic database transaction with durable idempotency receipt
     * - Resolves committed retries before stale-version rejection
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function createPersonalWin(int $studentId, array $payload, array $query = []): array
    {
        $actionId = $this->requireValidActionId($payload);
        $fields   = $this->validatePersonalWinFields($studentId, $payload);

        $payloadHash = self::computePayloadHash([
            'op'              => 'create_personal_win',
            'what_did_you_do' => $fields['what_did_you_do'],
            'why_it_mattered' => $fields['why_it_mattered'],
            'description'     => $fields['description'],
            'occurrence_date' => $fields['occurrence_date'],
        ]);

        return $this->withStudentLock($studentId, function () use ($studentId, $actionId, $fields, $payloadHash, $payload, $query) {
            return $this->withTransaction(function () use ($studentId, $actionId, $fields, $payloadHash, $payload, $query) {
                $state   = $this->getStudentStateReadOnly($studentId);
                $curVer  = (int) $state['version'];
                $ledger  = $state['action_ledger'];

                // 1. Check committed action ledger BEFORE stale-version check
                $replayed = $this->resolveCommittedActionOrThrowConflict(
                    $studentId,
                    $ledger,
                    $actionId,
                    'create_personal_win',
                    $payloadHash,
                    $curVer,
                    $query
                );
                if ($replayed !== null) {
                    return $replayed;
                }

                // 2. Check optional expected_version if supplied
                if (isset($payload['expected_version']) && $payload['expected_version'] !== '' && $payload['expected_version'] !== null) {
                    $expVer = (int) $payload['expected_version'];
                    if ($expVer !== $curVer) {
                        throw new ProgressWinsConflictException(
                            'Your Progress & Wins workspace was updated in another tab. Review the latest state before saving.',
                            'version_conflict',
                            409,
                            [
                                'expected_version' => $expVer,
                                'current_version'  => $curVer,
                                'workspace'        => $this->getWorkspaceViewModel($studentId, $query, false),
                            ]
                        );
                    }
                }

                // 3. Failure checkpoint before DB write
                $this->triggerFailureCheckpointIfArmed($studentId, 'save_personal_win');

                $tWins      = $this->wpdb->prefix . 'cnm_win_vault';
                $recordedAt = function_exists('current_time') ? current_time('mysql') : date('Y-m-d H:i:s');
                $eventKey   = 'personal_win_' . $studentId . '_' . substr(hash('sha256', $studentId . ':' . $actionId), 0, 24);
                $isFixture  = ($studentId > 0 && (int) get_user_meta($studentId, 'cnm_is_test_fixture', true) === 1) ? 1 : 0;

                $meta = [
                    'study_date'          => $fields['occurrence_date'],
                    'occurrence_date'     => $fields['occurrence_date'],
                    'recorded_at'         => $recordedAt,
                    'evidence_type'       => 'student_reported',
                    'created_by_action_id'=> $actionId,
                    'context'             => $fields['description'],
                ];

                $this->wpdb->last_error = '';
                $ins = $this->wpdb->insert($tWins, [
                    'student_id'         => $studentId,
                    'source_tool'        => 'personal',
                    'source_event'       => 'personal_win_logged',
                    'event_key'          => $eventKey,
                    'win_type'           => 'personal_win',
                    'title'              => $fields['what_did_you_do'],
                    'description'        => $fields['description'],
                    'category'           => 'PERSONAL',
                    'xp_earned'          => 0,
                    'evidence_reference' => 'Student-reported personal win',
                    'metadata_json'      => wp_json_encode($meta),
                    'is_personal_win'    => 1,
                    'occurrence_date'    => $fields['occurrence_date'],
                    'why_it_mattered'    => $fields['why_it_mattered'],
                    'private_note'       => null,
                    'is_favourite'       => 0,
                    'validity_status'    => 'valid',
                    'version'            => 1,
                    'is_test_fixture'    => $isFixture,
                    'created_at'         => $recordedAt,
                    'updated_at'         => $recordedAt,
                ]);
                if ($ins === false || !empty($this->wpdb->last_error) || (int) $this->wpdb->insert_id <= 0) {
                    throw new RuntimeException('Failed to save personal win to database: ' . $this->wpdb->last_error, 503);
                }

                $winId = (int) $this->wpdb->insert_id;

                // 4. Fault checkpoint AFTER win insert but BEFORE receipt persistence
                $this->triggerFailureCheckpointIfArmed($studentId, 'save_personal_win_after_win_mutation');

                $summary = [
                    'win_id'          => $winId,
                    'is_personal_win' => true,
                    'title'           => $fields['what_did_you_do'],
                    'why_it_mattered' => $fields['why_it_mattered'],
                    'description'     => $fields['description'],
                    'occurrence_date' => $fields['occurrence_date'],
                    'recorded_at'     => $recordedAt,
                    'xp_awarded'      => 0,
                    'badge_label'     => 'Student-reported',
                    'version'         => 1,
                    'win_version'     => 1,
                ];

                $ledger[$actionId] = [
                    'op'           => 'create_personal_win',
                    'payload_hash' => $payloadHash,
                    'win_id'       => $winId,
                    'win_version'  => 1,
                    'summary'      => $summary,
                    'message'      => 'Personal win saved.',
                    'committed_at' => $recordedAt,
                ];

                $nextStateVer = $this->persistStudentStateAndLedger($studentId, $curVer, $state['row_exists'], $ledger);

                return [
                    'status'            => 'ok',
                    'idempotent_replay' => false,
                    'replayed'          => false,
                    'action_id'         => $actionId,
                    'version'           => $nextStateVer,
                    'win_id'            => $winId,
                    'win_version'       => 1,
                    'summary'           => $summary,
                    'personal_win'      => $summary,
                    'win'               => $summary,
                    'message'           => 'Personal win saved.',
                    'workspace'         => $this->getWorkspaceViewModel($studentId, $query, false),
                ];
            });
        });
    }

    /**
     * Edit an existing student-owned Personal Win (`POST /refocus/progress-wins/personal-win/update`).
     *
     * - Students may edit ONLY their own personal wins (`is_personal_win = 1`).
     * - Recorded achievements cannot be edited through personal-win APIs (rejected with HTTP 403).
     * - Enforces `expected_win_version` (or `expected_version`) CAS check to prevent concurrent-tab overwrite.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function updatePersonalWin(int $studentId, array $payload, array $query = []): array
    {
        $actionId = $this->requireValidActionId($payload);
        $winId    = (int) ($payload['win_id'] ?? 0);
        if ($winId <= 0) {
            throw new InvalidArgumentException('A valid win_id is required.');
        }

        $fields = $this->validatePersonalWinFields($studentId, $payload);
        $payloadHash = self::computePayloadHash([
            'op'              => 'update_personal_win',
            'win_id'          => $winId,
            'what_did_you_do' => $fields['what_did_you_do'],
            'why_it_mattered' => $fields['why_it_mattered'],
            'description'     => $fields['description'],
            'occurrence_date' => $fields['occurrence_date'],
        ]);

        return $this->withStudentLock($studentId, function () use ($studentId, $actionId, $winId, $fields, $payloadHash, $payload, $query) {
            return $this->withTransaction(function () use ($studentId, $actionId, $winId, $fields, $payloadHash, $payload, $query) {
                $state  = $this->getStudentStateReadOnly($studentId);
                $curVer = (int) $state['version'];
                $ledger = $state['action_ledger'];

                // 1. Resolve committed retry BEFORE stale-version check
                $replayed = $this->resolveCommittedActionOrThrowConflict(
                    $studentId,
                    $ledger,
                    $actionId,
                    'update_personal_win',
                    $payloadHash,
                    $curVer,
                    $query
                );
                if ($replayed !== null) {
                    return $replayed;
                }

                $tWins = $this->wpdb->prefix . 'cnm_win_vault';
                $this->wpdb->last_error = '';
                $winRow = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$tWins} WHERE win_id = %d LIMIT 1",
                    $winId
                ), ARRAY_A);
                if (!empty($this->wpdb->last_error)) {
                    throw new RuntimeException('Failed to read personal win: ' . $this->wpdb->last_error, 503);
                }
                if (!$winRow || !empty($winRow['deleted_at'])) {
                    throw new ProgressWinsConflictException('This personal win no longer exists.', 'win_not_found', 404);
                }
                if ((int) ($winRow['student_id'] ?? 0) !== $studentId) {
                    throw new ProgressWinsConflictException('You can only edit your own personal wins.', 'forbidden_ownership', 403);
                }

                $sourceTool = strtolower(trim((string) ($winRow['source_tool'] ?? '')));
                $isPersonal = !empty($winRow['is_personal_win']) || in_array($sourceTool, ['personal', 'manual', 'personal_win'], true);
                if (!$isPersonal) {
                    throw new ProgressWinsConflictException(
                        'Recorded achievements cannot be edited through personal-win APIs. Make corrections in the source tool instead.',
                        'recorded_achievement_immutable',
                        403
                    );
                }

                $curWinVer = max(1, (int) ($winRow['version'] ?? 1));
                $expWinVer = isset($payload['expected_win_version']) && $payload['expected_win_version'] !== '' && $payload['expected_win_version'] !== null
                    ? (int) $payload['expected_win_version']
                    : (isset($payload['expected_version']) && $payload['expected_version'] !== '' && $payload['expected_version'] !== null
                        ? (int) $payload['expected_version']
                        : null);

                if ($expWinVer === null) {
                    throw new InvalidArgumentException('expected_win_version is required when updating a personal win.');
                }
                if ($expWinVer !== $curWinVer) {
                    throw new ProgressWinsConflictException(
                        'This personal win was updated in another tab or session. Choose whether to keep the server version or apply your changes.',
                        'version_conflict',
                        409,
                        [
                            'win_id'               => $winId,
                            'expected_win_version' => $expWinVer,
                            'current_win_version'  => $curWinVer,
                            'server_win'           => [
                                'win_id'          => $winId,
                                'title'           => (string) ($winRow['title'] ?? ''),
                                'why_it_mattered' => (string) ($winRow['why_it_mattered'] ?? ($winRow['description'] ?? '')),
                                'description'     => (string) ($winRow['description'] ?? ''),
                                'occurrence_date' => (string) ($winRow['occurrence_date'] ?? substr((string) ($winRow['created_at'] ?? ''), 0, 10)),
                                'version'         => $curWinVer,
                                'updated_at'      => (string) ($winRow['updated_at'] ?? ($winRow['created_at'] ?? '')),
                            ],
                            'client_draft'         => $fields,
                            'workspace'            => $this->getWorkspaceViewModel($studentId, $query, false),
                        ]
                    );
                }

                $this->triggerFailureCheckpointIfArmed($studentId, 'update_personal_win');

                $now        = function_exists('current_time') ? current_time('mysql') : date('Y-m-d H:i:s');
                $nextWinVer = $curWinVer + 1;
                $meta       = json_decode((string) ($winRow['metadata_json'] ?? '{}'), true) ?: [];
                $meta['study_date']      = $fields['occurrence_date'];
                $meta['occurrence_date'] = $fields['occurrence_date'];
                $meta['last_updated_at'] = $now;
                $meta['context']         = $fields['description'];

                $this->wpdb->last_error = '';
                $upd = $this->wpdb->update(
                    $tWins,
                    [
                        'title'           => $fields['what_did_you_do'],
                        'description'     => $fields['description'],
                        'why_it_mattered' => $fields['why_it_mattered'],
                        'occurrence_date' => $fields['occurrence_date'],
                        'metadata_json'   => wp_json_encode($meta),
                        'version'         => $nextWinVer,
                        'updated_at'      => $now,
                    ],
                    [
                        'win_id'  => $winId,
                        'version' => $curWinVer,
                    ]
                );
                if ($upd === false || !empty($this->wpdb->last_error) || (int) $upd === 0) {
                    throw new RuntimeException('Failed to update personal win in database: ' . $this->wpdb->last_error, 503);
                }

                // Fault checkpoint AFTER win update but BEFORE receipt persistence
                $this->triggerFailureCheckpointIfArmed($studentId, 'update_personal_win_after_win_mutation');

                $summary = [
                    'win_id'          => $winId,
                    'is_personal_win' => true,
                    'title'           => $fields['what_did_you_do'],
                    'why_it_mattered' => $fields['why_it_mattered'],
                    'description'     => $fields['description'],
                    'occurrence_date' => $fields['occurrence_date'],
                    'recorded_at'     => (string) ($winRow['created_at'] ?? $now),
                    'updated_at'      => $now,
                    'version'         => $nextWinVer,
                    'win_version'     => $nextWinVer,
                ];

                $ledger[$actionId] = [
                    'op'           => 'update_personal_win',
                    'payload_hash' => $payloadHash,
                    'win_id'       => $winId,
                    'win_version'  => $nextWinVer,
                    'summary'      => $summary,
                    'message'      => 'Personal win updated.',
                    'committed_at' => $now,
                ];

                $nextStateVer = $this->persistStudentStateAndLedger($studentId, $curVer, $state['row_exists'], $ledger);

                return [
                    'status'            => 'ok',
                    'idempotent_replay' => false,
                    'replayed'          => false,
                    'action_id'         => $actionId,
                    'version'           => $nextStateVer,
                    'win_id'            => $winId,
                    'win_version'       => $nextWinVer,
                    'summary'           => $summary,
                    'personal_win'      => $summary,
                    'win'               => $summary,
                    'message'           => 'Personal win updated.',
                    'workspace'         => $this->getWorkspaceViewModel($studentId, $query, false),
                ];
            });
        });
    }

    /**
     * Delete a student-owned Personal Win (`POST /refocus/progress-wins/personal-win/delete`).
     *
     * - Students may delete ONLY their own personal wins (`is_personal_win = 1`).
     * - Recorded achievements cannot be deleted through personal-win APIs (rejected with HTTP 403).
     * - Deleting a personal win NEVER deletes source activity or XP reward records.
     * - Safe idempotent retry if response was lost after deletion.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function deletePersonalWin(int $studentId, array $payload, array $query = []): array
    {
        $actionId = $this->requireValidActionId($payload);
        $winId    = (int) ($payload['win_id'] ?? 0);
        if ($winId <= 0) {
            throw new InvalidArgumentException('A valid win_id is required.');
        }

        $payloadHash = self::computePayloadHash([
            'op'     => 'delete_personal_win',
            'win_id' => $winId,
        ]);

        return $this->withStudentLock($studentId, function () use ($studentId, $actionId, $winId, $payloadHash, $query) {
            return $this->withTransaction(function () use ($studentId, $actionId, $winId, $payloadHash, $query) {
                $state  = $this->getStudentStateReadOnly($studentId);
                $curVer = (int) $state['version'];
                $ledger = $state['action_ledger'];

                // 1. Resolve committed retry BEFORE checking if win is already deleted
                $replayed = $this->resolveCommittedActionOrThrowConflict(
                    $studentId,
                    $ledger,
                    $actionId,
                    'delete_personal_win',
                    $payloadHash,
                    $curVer,
                    $query
                );
                if ($replayed !== null) {
                    return $replayed;
                }

                $tWins = $this->wpdb->prefix . 'cnm_win_vault';
                $this->wpdb->last_error = '';
                $winRow = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$tWins} WHERE win_id = %d LIMIT 1",
                    $winId
                ), ARRAY_A);
                if (!empty($this->wpdb->last_error)) {
                    throw new RuntimeException('Failed to read personal win: ' . $this->wpdb->last_error, 503);
                }
                if (!$winRow) {
                    throw new ProgressWinsConflictException('Personal win not found.', 'win_not_found', 404);
                }
                if ((int) ($winRow['student_id'] ?? 0) !== $studentId) {
                    throw new ProgressWinsConflictException('You can only delete your own personal wins.', 'forbidden_ownership', 403);
                }

                $sourceTool = strtolower(trim((string) ($winRow['source_tool'] ?? '')));
                $isPersonal = !empty($winRow['is_personal_win']) || in_array($sourceTool, ['personal', 'manual', 'personal_win'], true);
                if (!$isPersonal) {
                    throw new ProgressWinsConflictException(
                        'Recorded achievements cannot be deleted through personal-win APIs.',
                        'recorded_achievement_immutable',
                        403
                    );
                }

                $this->triggerFailureCheckpointIfArmed($studentId, 'delete_personal_win');

                $now = function_exists('current_time') ? current_time('mysql') : date('Y-m-d H:i:s');
                if (empty($winRow['deleted_at'])) {
                    $this->wpdb->last_error = '';
                    $upd = $this->wpdb->update(
                        $tWins,
                        [
                            'deleted_at'      => $now,
                            'validity_status' => 'deleted',
                            'updated_at'      => $now,
                            'version'         => max(1, (int) ($winRow['version'] ?? 1)) + 1,
                        ],
                        ['win_id' => $winId]
                    );
                    if ($upd === false || !empty($this->wpdb->last_error)) {
                        throw new RuntimeException('Failed to delete personal win: ' . $this->wpdb->last_error, 503);
                    }
                }

                // Fault checkpoint AFTER soft delete but BEFORE receipt persistence
                $this->triggerFailureCheckpointIfArmed($studentId, 'delete_personal_win_after_win_mutation');

                $summary = [
                    'win_id'  => $winId,
                    'deleted' => true,
                ];

                $ledger[$actionId] = [
                    'op'           => 'delete_personal_win',
                    'payload_hash' => $payloadHash,
                    'win_id'       => $winId,
                    'win_version'  => max(1, (int) ($winRow['version'] ?? 1)) + 1,
                    'summary'      => $summary,
                    'message'      => 'Personal win deleted.',
                    'committed_at' => $now,
                ];

                $nextStateVer = $this->persistStudentStateAndLedger($studentId, $curVer, $state['row_exists'], $ledger);

                return [
                    'status'            => 'ok',
                    'idempotent_replay' => false,
                    'replayed'          => false,
                    'action_id'         => $actionId,
                    'version'           => $nextStateVer,
                    'win_id'            => $winId,
                    'summary'           => $summary,
                    'personal_win'      => $summary,
                    'win'               => $summary,
                    'message'           => 'Personal win deleted.',
                    'workspace'         => $this->getWorkspaceViewModel($studentId, $query, false),
                ];
            });
        });
    }

    /**
     * Set explicit desired favourite state (`favourite = true|false`) on a student-owned win (`POST /refocus/progress-wins/favourite`).
     *
     * - Idempotent persistence (setting `favourite = true` twice never toggles back to `false`).
     * - Awards 0 XP and never modifies source achievement evidence.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function setFavourite(int $studentId, array $payload, array $query = []): array
    {
        $actionId = $this->requireValidActionId($payload);
        $winId    = (int) ($payload['win_id'] ?? 0);
        if ($winId <= 0) {
            throw new InvalidArgumentException('A valid win_id is required.');
        }
        if (!array_key_exists('favourite', $payload) && !array_key_exists('is_favourite', $payload)) {
            throw new InvalidArgumentException('Explicit favourite (true/false) state is required.');
        }
        $rawFav = $payload['favourite'] ?? $payload['is_favourite'];
        $desiredFav = filter_var($rawFav, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($desiredFav === null) {
            $desiredFav = !empty($rawFav);
        }

        $payloadHash = self::computePayloadHash([
            'op'        => 'set_favourite',
            'win_id'    => $winId,
            'favourite' => $desiredFav,
        ]);

        return $this->withStudentLock($studentId, function () use ($studentId, $actionId, $winId, $desiredFav, $payloadHash, $query) {
            $state  = $this->getStudentStateReadOnly($studentId);
            $curVer = (int) $state['version'];
            $ledger = $state['action_ledger'];

            $replayed = $this->resolveCommittedActionOrThrowConflict(
                $studentId,
                $ledger,
                $actionId,
                'set_favourite',
                $payloadHash,
                $curVer,
                $query
            );
            if ($replayed !== null) {
                return $replayed;
            }

            return $this->withTransaction(function () use ($studentId, $actionId, $winId, $desiredFav, $payloadHash, $query, $state, $curVer, &$ledger) {
                $tWins = $this->wpdb->prefix . 'cnm_win_vault';
                $this->wpdb->last_error = '';
                $winRow = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$tWins} WHERE win_id = %d LIMIT 1",
                    $winId
                ), ARRAY_A);
                if (!empty($this->wpdb->last_error)) {
                    throw new RuntimeException('Failed to read Win Vault record: ' . $this->wpdb->last_error, 503);
                }
                if (!$winRow || !empty($winRow['deleted_at'])) {
                    throw new ProgressWinsConflictException('Win Vault record not found.', 'win_not_found', 404);
                }
                if ((int) ($winRow['student_id'] ?? 0) !== $studentId) {
                    throw new ProgressWinsConflictException('You can only favourite your own wins.', 'forbidden_ownership', 403);
                }

                $this->triggerFailureCheckpointIfArmed($studentId, 'set_favourite');

                $now        = function_exists('current_time') ? current_time('mysql') : date('Y-m-d H:i:s');
                $curWinVer  = max(1, (int) ($winRow['version'] ?? 1));
                $curFavBool = !empty($winRow['is_favourite']);
                $nextWinVer = $curWinVer;

                if ($curFavBool !== $desiredFav) {
                    $nextWinVer = $curWinVer + 1;
                    $this->wpdb->last_error = '';
                    $upd = $this->wpdb->update(
                        $tWins,
                        [
                            'is_favourite' => $desiredFav ? 1 : 0,
                            'version'      => $nextWinVer,
                            'updated_at'   => $now,
                        ],
                        ['win_id' => $winId]
                    );
                    if ($upd === false || !empty($this->wpdb->last_error)) {
                        throw new RuntimeException('Failed to save favourite state: ' . $this->wpdb->last_error, 503);
                    }
                }

                // Fault checkpoint AFTER win favourite mutation but BEFORE receipt persistence
                $this->triggerFailureCheckpointIfArmed($studentId, 'set_favourite_after_win_mutation');

                $summary = [
                    'win_id'       => $winId,
                    'is_favourite' => $desiredFav,
                    'win_version'  => $nextWinVer,
                ];

                $ledger[$actionId] = [
                    'op'           => 'set_favourite',
                    'payload_hash' => $payloadHash,
                    'win_id'       => $winId,
                    'win_version'  => $nextWinVer,
                    'summary'      => $summary,
                    'message'      => $desiredFav ? 'Added to favourites.' : 'Removed from favourites.',
                    'committed_at' => $now,
                ];

                $nextStateVer = $this->persistStudentStateAndLedger($studentId, $curVer, $state['row_exists'], $ledger);

                return [
                    'status'            => 'ok',
                    'idempotent_replay' => false,
                    'replayed'          => false,
                    'action_id'         => $actionId,
                    'version'           => $nextStateVer,
                    'win_id'            => $winId,
                    'win_version'       => $nextWinVer,
                    'summary'           => $summary,
                    'win'               => $summary,
                    'message'           => $desiredFav ? 'Added to favourites.' : 'Removed from favourites.',
                    'workspace'         => $this->getWorkspaceViewModel($studentId, $query, false),
                ];
            });
        });
    }

    /**
     * Save or update `"Private note · Why this mattered to me"` on a student-owned win (`POST /refocus/progress-wins/private-note`).
     *
     * - Saved separately from source evidence (`private_note` column).
     * - Private by default (never shared with parents or mentors).
     * - Does not modify the source achievement title, description, or reward.
     * - Enforces `expected_win_version` CAS check to prevent concurrent-tab overwrite.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function savePrivateNote(int $studentId, array $payload, array $query = []): array
    {
        $actionId = $this->requireValidActionId($payload);
        $winId    = (int) ($payload['win_id'] ?? 0);
        if ($winId <= 0) {
            throw new InvalidArgumentException('A valid win_id is required.');
        }

        $note = trim(sanitize_textarea_field((string) ($payload['private_note'] ?? '')));
        if (mb_strlen($note) > 2000) {
            $note = mb_substr($note, 0, 2000);
        }

        $payloadHash = self::computePayloadHash([
            'op'           => 'save_private_note',
            'win_id'       => $winId,
            'private_note' => $note,
        ]);

        return $this->withStudentLock($studentId, function () use ($studentId, $actionId, $winId, $note, $payloadHash, $payload, $query) {
            $state  = $this->getStudentStateReadOnly($studentId);
            $curVer = (int) $state['version'];
            $ledger = $state['action_ledger'];

            // 1. Resolve committed retry BEFORE stale-version check
            $replayed = $this->resolveCommittedActionOrThrowConflict(
                $studentId,
                $ledger,
                $actionId,
                'save_private_note',
                $payloadHash,
                $curVer,
                $query
            );
            if ($replayed !== null) {
                return $replayed;
            }

            return $this->withTransaction(function () use ($studentId, $actionId, $winId, $note, $payloadHash, $payload, $query, $state, $curVer, &$ledger) {
                $tWins = $this->wpdb->prefix . 'cnm_win_vault';
                $this->wpdb->last_error = '';
                $winRow = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$tWins} WHERE win_id = %d LIMIT 1",
                    $winId
                ), ARRAY_A);
                if (!empty($this->wpdb->last_error)) {
                    throw new RuntimeException('Failed to read Win Vault record: ' . $this->wpdb->last_error, 503);
                }
                if (!$winRow || !empty($winRow['deleted_at'])) {
                    throw new ProgressWinsConflictException('Win Vault record not found.', 'win_not_found', 404);
                }
                if ((int) ($winRow['student_id'] ?? 0) !== $studentId) {
                    throw new ProgressWinsConflictException('You can only annotate your own wins.', 'forbidden_ownership', 403);
                }

                $curWinVer = max(1, (int) ($winRow['version'] ?? 1));
                $expWinVer = isset($payload['expected_win_version']) && $payload['expected_win_version'] !== '' && $payload['expected_win_version'] !== null
                    ? (int) $payload['expected_win_version']
                    : (isset($payload['expected_version']) && $payload['expected_version'] !== '' && $payload['expected_version'] !== null
                        ? (int) $payload['expected_version']
                        : null);

                if ($expWinVer !== null && $expWinVer !== $curWinVer) {
                    throw new ProgressWinsConflictException(
                        'This win note was updated in another tab or session. Choose whether to keep the server version or apply your changes.',
                        'version_conflict',
                        409,
                        [
                            'win_id'               => $winId,
                            'expected_win_version' => $expWinVer,
                            'current_win_version'  => $curWinVer,
                            'server_win'           => [
                                'win_id'       => $winId,
                                'title'        => (string) ($winRow['title'] ?? ''),
                                'private_note' => (string) ($winRow['private_note'] ?? ''),
                                'version'      => $curWinVer,
                                'updated_at'   => (string) ($winRow['updated_at'] ?? ($winRow['created_at'] ?? '')),
                            ],
                            'client_draft'         => ['private_note' => $note],
                            'workspace'            => $this->getWorkspaceViewModel($studentId, $query, false),
                        ]
                    );
                }

                $this->triggerFailureCheckpointIfArmed($studentId, 'save_private_note');

                $now        = function_exists('current_time') ? current_time('mysql') : date('Y-m-d H:i:s');
                $nextWinVer = $curWinVer + 1;

                $this->wpdb->last_error = '';
                $upd = $this->wpdb->update(
                    $tWins,
                    [
                        'private_note' => $note,
                        'version'      => $nextWinVer,
                        'updated_at'   => $now,
                    ],
                    [
                        'win_id'  => $winId,
                        'version' => $curWinVer,
                    ]
                );
                if ($upd === false || !empty($this->wpdb->last_error) || (int) $upd === 0) {
                    throw new RuntimeException('Failed to save private note: ' . $this->wpdb->last_error, 503);
                }

                // Fault checkpoint AFTER note mutation but BEFORE receipt persistence
                $this->triggerFailureCheckpointIfArmed($studentId, 'save_private_note_after_win_mutation');

                $summary = [
                    'win_id'       => $winId,
                    'private_note' => $note,
                    'win_version'  => $nextWinVer,
                    'updated_at'   => $now,
                ];

                $ledger[$actionId] = [
                    'op'           => 'save_private_note',
                    'payload_hash' => $payloadHash,
                    'win_id'       => $winId,
                    'win_version'  => $nextWinVer,
                    'summary'      => $summary,
                    'message'      => 'Private note saved.',
                    'committed_at' => $now,
                ];

                $nextStateVer = $this->persistStudentStateAndLedger($studentId, $curVer, $state['row_exists'], $ledger);

                return [
                    'status'            => 'ok',
                    'idempotent_replay' => false,
                    'replayed'          => false,
                    'action_id'         => $actionId,
                    'version'           => $nextStateVer,
                    'win_id'            => $winId,
                    'win_version'       => $nextWinVer,
                    'summary'           => $summary,
                    'win'               => $summary,
                    'message'           => 'Private note saved.',
                    'workspace'         => $this->getWorkspaceViewModel($studentId, $query, false),
                ];
            });
        });
    }
}
