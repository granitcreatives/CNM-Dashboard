<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\Refocus;

use CNM\Dashboard\Modules\Refocus\Database\FocusSessionRepository;
use CNM\Dashboard\Services\Gamification\LeaderboardService;
use CNM\Dashboard\Services\Gamification\UnifiedXPEngine;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use wpdb;

/**
 * Read-Only Data Service for REFOCUS Dashboard Widgets & Overview Hero.
 *
 * Centralizes all `$wpdb` queries previously embedded in:
 * - `templates/dashboard/refocus/focus-block.php`
 * - `templates/dashboard/refocus/streak-engine.php`
 * - `templates/dashboard/refocus/rank-xp.php`
 * - `templates/dashboard/partials/overview-today-hero.php`
 */
class RefocusWidgetReadService
{
    protected ?wpdb $wpdb;

    public function __construct(?wpdb $wpdb = null)
    {
        if ($wpdb instanceof wpdb) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb ?? null;
        }
    }

    /**
     * Load active session, today's mission, recent history, and execution summaries
     * for the legacy Focus Block launcher widget.
     *
     * @return array{
     *   dbActiveSession: array<string, mixed>|null,
     *   todayMission: array<string, mixed>|null,
     *   dbHistory: array<int, array<string, mixed>>,
     *   todaySummary: array<string, mixed>,
     *   weekSummary: array<string, mixed>
     * }
     */
    public function getFocusBlockWidgetData(int $studentId): array
    {
        $result = [
            'dbActiveSession' => null,
            'todayMission'    => null,
            'dbHistory'       => [],
            'todaySummary'    => ['completed_blocks' => 0, 'total_seconds' => 0, 'focused_minutes' => 0],
            'weekSummary'     => ['completed_blocks' => 0, 'total_seconds' => 0, 'focused_hours' => 0],
        ];

        if ($studentId <= 0 || empty($this->wpdb)) {
            return $result;
        }

        $oldSuppress = false;
        if (method_exists($this->wpdb, 'suppress_errors')) {
            $oldSuppress = $this->wpdb->suppress_errors(true);
        }

        try {
            $tableSessions = FocusSessionRepository::ensureFocusSessionTablesSchema($this->wpdb);
            $tableActive   = $this->wpdb->prefix . 'cnm_focus_sessions_active';
            $tableMissions = $this->wpdb->prefix . 'cnm_daily_missions';

            $dbActiveSession = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$tableActive} WHERE student_id = %d LIMIT 1",
                $studentId
            ), ARRAY_A);
            $result['dbActiveSession'] = is_array($dbActiveSession) ? $dbActiveSession : null;

            $todayMission = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$tableMissions} WHERE student_id = %d AND status != 'completed' ORDER BY priority DESC, id ASC LIMIT 1",
                $studentId
            ), ARRAY_A);
            $result['todayMission'] = is_array($todayMission) ? $todayMission : null;

            $dbHistory = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$tableSessions} WHERE student_id = %d ORDER BY session_id DESC LIMIT 10",
                $studentId
            ), ARRAY_A);
            $result['dbHistory'] = is_array($dbHistory) ? $dbHistory : [];

            $focusRepo = new FocusSessionRepository();
            $result['todaySummary'] = $focusRepo->getTodayExecutionSummary($studentId);
            $result['weekSummary']  = $focusRepo->getWeeklyExecutionSummary($studentId);
        } catch (Throwable $e) {
            // Keep safe empty defaults on widget read failure
        } finally {
            if (method_exists($this->wpdb, 'suppress_errors')) {
                $this->wpdb->suppress_errors($oldSuppress);
            }
        }

        return $result;
    }

    /**
     * Load streak protection and 14-day focus time breakdown for the Streak Engine widget.
     *
     * @return array{
     *   bestStreak: int,
     *   freezeTokens: int,
     *   streakBreaks: int,
     *   focusHoursByDate: array<string, float>,
     *   slotCounts: array<string, array<string, int>>,
     *   hasSlotData: bool,
     *   weekdaySeconds: array<string, int>,
     *   peakStudyHours: float,
     *   peakStudyWeekday: string|null
     * }
     */
    public function getStreakEngineWidgetData(int $studentId, int $currentStreak = 0): array
    {
        $bestStreak = max(0, $currentStreak);
        $freezeTokens = 0;
        $streakBreaks = 0;
        $focusHoursByDate = [];
        $slotCounts = [
            'Morning (06-12)'   => array_fill_keys(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 0),
            'Afternoon (12-17)' => array_fill_keys(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 0),
            'Evening (17-21)'   => array_fill_keys(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 0),
            'Night (21-00)'     => array_fill_keys(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 0),
        ];
        $hasSlotData = false;
        $weekdaySeconds = [];
        $peakStudyHours = 0.0;
        $peakStudyWeekday = null;

        if ($studentId > 0 && !empty($this->wpdb)) {
            $streaksTable = $this->wpdb->prefix . 'cnm_streaks';
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $streaksTable)) === $streaksTable) {
                $sRow = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT current_streak, longest_streak, freeze_tokens, total_breaks
                     FROM {$streaksTable} WHERE student_id = %d LIMIT 1",
                    $studentId
                ), ARRAY_A);
                if (is_array($sRow)) {
                    $bestStreak = max($bestStreak, (int) ($sRow['longest_streak'] ?? 0));
                    $freezeTokens = max(0, (int) ($sRow['freeze_tokens'] ?? 0));
                    $streakBreaks = max(0, (int) ($sRow['total_breaks'] ?? 0));
                }
            }

            $focusTable = $this->wpdb->prefix . 'cnm_focus_sessions';
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $focusTable)) === $focusTable) {
                $since14 = date('Y-m-d 00:00:00', strtotime('-14 days'));
                $fRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT completed_at, duration_seconds
                     FROM {$focusTable}
                     WHERE student_id = %d AND completed_at IS NOT NULL AND duration_seconds > 0 AND completed_at >= %s
                     ORDER BY completed_at DESC",
                    $studentId,
                    $since14
                ), ARRAY_A) ?: [];

                foreach ($fRows as $fr) {
                    $ts = strtotime((string) ($fr['completed_at'] ?? ''));
                    $secs = max(0, (int) ($fr['duration_seconds'] ?? 0));
                    if ($ts === false || $secs <= 0) {
                        continue;
                    }
                    $dKey = date('Y-m-d', $ts);
                    $focusHoursByDate[$dKey] = ($focusHoursByDate[$dKey] ?? 0.0) + ($secs / 3600.0);

                    $wDay = date('D', $ts);
                    $fullWDay = date('l', $ts);
                    $weekdaySeconds[$fullWDay] = ($weekdaySeconds[$fullWDay] ?? 0) + $secs;

                    $hr = (int) date('G', $ts);
                    $slotKey = ($hr >= 6 && $hr < 12) ? 'Morning (06-12)'
                        : (($hr >= 12 && $hr < 17) ? 'Afternoon (12-17)'
                        : (($hr >= 17 && $hr < 21) ? 'Evening (17-21)' : 'Night (21-00)'));
                    if (isset($slotCounts[$slotKey][$wDay])) {
                        $slotCounts[$slotKey][$wDay] += $secs;
                        $hasSlotData = true;
                    }
                }
            }
        }

        if (!empty($weekdaySeconds)) {
            arsort($weekdaySeconds);
            $peakStudyWeekday = (string) array_key_first($weekdaySeconds);
            $peakStudyHours = round(((int) reset($weekdaySeconds)) / 3600.0, 1);
        }

        return [
            'bestStreak'       => $bestStreak,
            'freezeTokens'     => $freezeTokens,
            'streakBreaks'     => $streakBreaks,
            'focusHoursByDate' => $focusHoursByDate,
            'slotCounts'       => $slotCounts,
            'hasSlotData'      => $hasSlotData,
            'weekdaySeconds'   => $weekdaySeconds,
            'peakStudyHours'   => $peakStudyHours,
            'peakStudyWeekday' => $peakStudyWeekday,
        ];
    }

    /**
     * Load XP category breakdown, recent activity, weekly XP series, and cohort leaderboard
     * for the Rank XP System widget.
     *
     * @return array{
     *   xpByCategory: array<string, int>,
     *   recentXpRows: array<int, array<string, mixed>>,
     *   weeklyXpByDay: array<string, int>,
     *   lbPayload: array<string, mixed>
     * }
     */
    public function getRankXpWidgetData(int $studentId): array
    {
        $xpByCategory = [
            'concepts' => 0,
            'practice' => 0,
            'mocks'    => 0,
            'missions' => 0,
            'focus'    => 0,
        ];
        $recentXpRows = [];
        $daysOrder = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $weeklyXpByDay = array_fill_keys($daysOrder, 0);
        $lbPayload = ['cohort_unlocked' => false, 'active_cohort_size' => 0, 'min_cohort_size' => 30, 'entries' => []];

        if ($studentId > 0 && !empty($this->wpdb)) {
            $xpTable = $this->wpdb->prefix . 'cnm_xp_transactions';
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $xpTable)) === $xpTable) {
                $catRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT source_type, COALESCE(SUM(xp_amount), 0) AS total_xp
                     FROM {$xpTable}
                     WHERE student_id = %d AND (is_reversed IS NULL OR is_reversed = 0) AND xp_amount > 0
                     GROUP BY source_type",
                    $studentId
                ), ARRAY_A) ?: [];
                foreach ($catRows as $cr) {
                    $st = strtolower((string) ($cr['source_type'] ?? ''));
                    $amt = max(0, (int) ($cr['total_xp'] ?? 0));
                    if (str_contains($st, 'concept') || str_contains($st, 'lesson') || str_contains($st, 'explore')) {
                        $xpByCategory['concepts'] += $amt;
                    } elseif (str_contains($st, 'practice') || str_contains($st, 'drill') || str_contains($st, 'reassess') || str_contains($st, 'checkpoint')) {
                        $xpByCategory['practice'] += $amt;
                    } elseif (str_contains($st, 'mock') || str_contains($st, 'cbt') || str_contains($st, 'rehearsal') || str_contains($st, 'autopsy')) {
                        $xpByCategory['mocks'] += $amt;
                    } elseif (str_contains($st, 'mission')) {
                        $xpByCategory['missions'] += $amt;
                    } else {
                        $xpByCategory['focus'] += $amt;
                    }
                }

                $recentXpRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT xp_amount, source_type, description, earned_at
                     FROM {$xpTable}
                     WHERE student_id = %d AND (is_reversed IS NULL OR is_reversed = 0) AND xp_amount > 0
                     ORDER BY earned_at DESC, id DESC
                     LIMIT 5",
                    $studentId
                ), ARRAY_A) ?: [];

                $tz = new DateTimeZone('Asia/Kolkata');
                $mondayStr = (new DateTimeImmutable('monday this week 00:00:00', $tz))->format('Y-m-d H:i:s');
                $dayRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT DATE(earned_at) AS d, COALESCE(SUM(xp_amount), 0) AS day_xp
                     FROM {$xpTable}
                     WHERE student_id = %d AND earned_at >= %s AND (is_reversed IS NULL OR is_reversed = 0) AND xp_amount > 0
                     GROUP BY DATE(earned_at)",
                    $studentId,
                    $mondayStr
                ), ARRAY_A) ?: [];
                foreach ($dayRows as $dr) {
                    $ts = strtotime((string) ($dr['d'] ?? ''));
                    if ($ts !== false) {
                        $dayLbl = date('D', $ts);
                        if (isset($weeklyXpByDay[$dayLbl])) {
                            $weeklyXpByDay[$dayLbl] += max(0, (int) ($dr['day_xp'] ?? 0));
                        }
                    }
                }
            }

            if (class_exists(LeaderboardService::class)) {
                try {
                    $lbSvc = new LeaderboardService($this->wpdb);
                    $lbPayload = $lbSvc->getLeaderboard($studentId, 'weekly_xp');
                } catch (Throwable $e) {
                    // Keep safe empty payload
                }
            }
        }

        return [
            'xpByCategory'  => $xpByCategory,
            'recentXpRows'  => $recentXpRows,
            'weeklyXpByDay' => $weeklyXpByDay,
            'lbPayload'     => $lbPayload,
        ];
    }

    /**
     * Load visual telemetry and balanced momentum fallback for the Overview Today Hero partial.
     *
     * @return array{
     *   visual_telemetry: array<string, mixed>,
     *   fallback_momentum: array<string, mixed>
     * }
     */
    public function getOverviewTodayHeroTelemetry(int $studentId, bool $isNeet): array
    {
        $visualTelemetry = [];
        $fallbackMomentum = [];

        if ($studentId <= 0 || empty($this->wpdb)) {
            return [
                'visual_telemetry'  => $visualTelemetry,
                'fallback_momentum' => $fallbackMomentum,
            ];
        }

        try {
            if (class_exists(UnifiedXPEngine::class)) {
                $xpEngine = new UnifiedXPEngine($this->wpdb);
                if (method_exists($xpEngine, 'getVisualTelemetry')) {
                    $visualTelemetry = (array) $xpEngine->getVisualTelemetry($studentId, $isNeet);
                } elseif (method_exists($xpEngine, 'computeBalancedMomentum')) {
                    $fallbackMomentum = (array) $xpEngine->computeBalancedMomentum($studentId);
                }
            }
        } catch (Throwable $e) {
            $visualTelemetry = [];
            $fallbackMomentum = [];
        }

        return [
            'visual_telemetry'  => $visualTelemetry,
            'fallback_momentum' => $fallbackMomentum,
        ];
    }
}
