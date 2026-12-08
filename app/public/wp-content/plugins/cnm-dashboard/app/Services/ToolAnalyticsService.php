<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Database\UniversalToolRepository;

/**
 * ToolAnalyticsService
 *
 * Centralised analytics layer for all REWIRE tools.
 * Responsibilities: streak calculation, completion rates,
 * weekly summaries, frequency distributions, sparkline data.
 *
 * Templates must never contain aggregation SQL.
 * This service is the only aggregation source.
 */
class ToolAnalyticsService {

    protected UniversalToolRepository $repo;

    public function __construct(UniversalToolRepository $repo) {
        $this->repo = $repo;
    }

    /**
     * Get completed history entries for a tool (most recent first).
     *
     * @param int    $studentId
     * @param string $toolType
     * @param int    $limit
     * @return array
     */
    public function getCompletedHistory(int $studentId, string $toolType, int $limit = 20): array {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_universal_tool_history';
        $rows  = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table}
             WHERE student_id = %d AND tool_type = %s AND status = 'completed'
             ORDER BY created_at DESC, id DESC LIMIT %d",
            $studentId, $toolType, $limit
        )) ?: [];

        foreach ($rows as $row) {
            if (isset($row->data)) {
                $row->data_decoded = json_decode($row->data, true) ?: [];
            } else {
                $row->data_decoded = [];
            }
        }
        return $rows;
    }

    /**
     * Get all history entries for a tool ordered by newest first.
     * Queries strictly by authenticated student_id.
     *
     * @param int    $studentId
     * @param string $toolType
     * @param int    $limit
     * @return array
     */
    public function getAllHistory(int $studentId, string $toolType, int $limit = 50): array {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_universal_tool_history';
        
        $query = $wpdb->prepare(
            "SELECT * FROM {$table}
             WHERE student_id = %d AND tool_type = %s
             ORDER BY created_at DESC LIMIT %d",
            $studentId, $toolType, $limit
        );

        $rows = $wpdb->get_results($query) ?: [];

        $filtered = [];
        $seenUuids = [];
        foreach ($rows as $row) {
            $data = json_decode($row->data ?? '{}', true) ?: [];
            $uuid = $data['entry_uuid'] ?? null;

            // Deduplicate by mission entry_uuid so each mission appears once with its latest status
            if ($uuid && in_array($uuid, $seenUuids, true)) {
                continue;
            }
            if ($uuid) {
                $seenUuids[] = $uuid;
            }

            $subj = trim($data['subject'] ?? ($data['subject_name'] ?? ''));
            $topic = trim($data['topic'] ?? '');
            if ($topic === '' && $subj === '') {
                continue; // Skip empty payloads
            }
            if (strtolower($topic) === 'default topic') {
                continue; // Skip legacy seed test entries
            }
            $row->data_decoded = $data;
            $filtered[] = $row;
        }
        return $filtered;
    }

    /**
     * Get today's saved study plan for Mission Launch if it exists.
     * Queries strictly by authenticated student_id.
     *
     * @param int $studentId
     * @return object|null
     */
    public function getTodayPlan(int $studentId): ?object {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_universal_tool_history';
        $today = date('Y-m-d');

        $query = $wpdb->prepare(
            "SELECT * FROM {$table}
             WHERE student_id = %d AND tool_type = 'mission_launch'
               AND (DATE(created_at) = DATE(NOW()) OR DATE(created_at) = %s)
             ORDER BY created_at DESC LIMIT 1",
            $studentId, $today
        );

        $row = $wpdb->get_row($query);
        if ($row) {
            $row->data_decoded = isset($row->data) ? (json_decode($row->data, true) ?: []) : [];
        }
        return $row ?: null;
    }

    /**
     * Calculate current streak and longest streak for a tool.
     * Streak = consecutive calendar days with at least one completed entry.
     *
     * @param int    $studentId
     * @param string $toolType
     * @return array ['current' => int, 'longest' => int]
     */
    public function getStreak(int $studentId, string $toolType): array {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_universal_tool_history';

        $dates = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT DATE(created_at) AS d
             FROM {$table}
             WHERE student_id = %d AND tool_type = %s AND status = 'completed'
             ORDER BY d DESC",
            $studentId, $toolType
        )) ?: [];

        if (empty($dates)) {
            return ['current' => 0, 'longest' => 0];
        }

        $current = 0;
        $longest = 0;
        $streak  = 0;

        $today = new \DateTime('today');
        $prev  = null;

        foreach ($dates as $i => $dateStr) {
            $date = new \DateTime($dateStr);

            if ($i === 0) {
                // Must be today or yesterday to have an active streak
                $diff = $today->diff($date)->days;
                if ($diff > 1) {
                    $current = 0;
                    $streak  = 1;
                    $prev    = $date;
                    continue;
                }
                $streak = 1;
                $prev   = $date;
                continue;
            }

            $diff = $prev->diff($date)->days;
            if ($diff === 1) {
                $streak++;
            } else {
                if ($current === 0) {
                    $current = $streak;
                }
                $longest = max($longest, $streak);
                $streak  = 1;
            }
            $prev = $date;
        }

        // Finalize last streak
        $longest = max($longest, $streak);
        if ($current === 0) {
            // Check if active streak includes today/yesterday
            $firstDate = new \DateTime($dates[0]);
            $diff      = $today->diff($firstDate)->days;
            $current   = ($diff <= 1) ? $streak : 0;
        }
        $longest = max($longest, $current);

        return ['current' => $current, 'longest' => $longest];
    }

    /**
     * Get overall completion rate for a tool (completed / total unique sessions).
     *
     * @param int    $studentId
     * @param string $toolType
     * @return float 0–100
     */
    public function getCompletionRate(int $studentId, string $toolType): float {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_universal_tool_history';

        $total = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT tool_key) FROM {$table}
             WHERE student_id = %d AND tool_type = %s",
            $studentId, $toolType
        ));

        if ($total === 0) {
            return 0.0;
        }

        $completed = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT tool_key) FROM {$table}
             WHERE student_id = %d AND tool_type = %s AND status = 'completed'",
            $studentId, $toolType
        ));

        return round(($completed / $total) * 100, 1);
    }

    /**
     * Aggregate frequency distribution of a JSON data key across completed history.
     * Returns an array sorted by count descending.
     *
     * Example: getFrequencyDistribution(1, 'bug_tracker', 'behaviors')
     * Returns: [['label' => 'Phone', 'count' => 5, 'pct' => 45.5], ...]
     *
     * @param int    $studentId
     * @param string $toolType
     * @param string $dataKey    Key inside data_decoded (string or array of strings)
     * @param int    $limit
     * @return array
     */
    public function getFrequencyDistribution(int $studentId, string $toolType, string $dataKey, int $limit = 8): array {
        $history = $this->getCompletedHistory($studentId, $toolType, 100);
        $counts  = [];

        foreach ($history as $row) {
            $val = $row->data_decoded[$dataKey] ?? null;
            if (!$val) continue;

            // Support both string values and array values
            $items = is_array($val) ? $val : [$val];
            foreach ($items as $item) {
                $item = (string) $item;
                if ($item === '') continue;
                $counts[$item] = ($counts[$item] ?? 0) + 1;
            }
        }

        arsort($counts);
        $counts  = array_slice($counts, 0, $limit, true);
        $total   = array_sum($counts);
        $result  = [];

        foreach ($counts as $label => $count) {
            $result[] = [
                'label' => $label,
                'count' => $count,
                'pct'   => $total > 0 ? round(($count / $total) * 100) : 0
            ];
        }

        return $result;
    }

    /**
     * Get daily completion counts for the last N days (sparkline data).
     *
     * Returns array of ['date' => 'Y-m-d', 'count' => int] for all days in range.
     *
     * @param int    $studentId
     * @param string $toolType
     * @param int    $days
     * @return array
     */
    public function getSparklineData(int $studentId, string $toolType, int $days = 7): array {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_universal_tool_history';

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE(created_at) AS d, COUNT(*) AS cnt
             FROM {$table}
             WHERE student_id = %d AND tool_type = %s AND status = 'completed'
               AND created_at >= DATE_SUB(NOW(), INTERVAL %d DAY)
             GROUP BY d ORDER BY d ASC",
            $studentId, $toolType, $days
        )) ?: [];

        // Build a dense date map (fill gaps with 0)
        $map = [];
        foreach ($rows as $row) {
            $map[$row->d] = (int) $row->cnt;
        }

        $result = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date     = date('Y-m-d', strtotime("-{$i} days"));
            $result[] = ['date' => $date, 'count' => $map[$date] ?? 0];
        }

        return $result;
    }

    /**
     * Get "This Week" summary stats for a tool.
     *
     * @param int    $studentId
     * @param string $toolType
     * @return array
     */
    public function getThisWeekStats(int $studentId, string $toolType): array {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_universal_tool_history';

        // Count study plans created this week
        $plans = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table}
             WHERE student_id = %d AND tool_type = %s AND status IN ('planned', 'in_progress', 'completed')
               AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            $studentId, $toolType
        ));

        // Count completed Focus Blocks/Missions this week
        $completed = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table}
             WHERE student_id = %d AND tool_type = %s AND status = 'completed'
               AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            $studentId, $toolType
        ));

        $streak = $this->getStreak($studentId, $toolType);

        return [
            'plans'           => $plans,
            'completed'       => $completed,
            'completion_rate' => $plans > 0 ? (int) round(($completed / $plans) * 100) : 0,
            'streak'          => $streak['current'],
            'best_streak'     => $streak['longest']
        ];
    }

    /**
     * Compare frequency distribution between this week and last week.
     * Returns improvement map: ['label' => pct_change].
     *
     * @param int    $studentId
     * @param string $toolType
     * @param string $dataKey
     * @return array
     */
    public function getWeekOverWeekChanges(int $studentId, string $toolType, string $dataKey): array {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_universal_tool_history';

        $thisWeek = $wpdb->get_results($wpdb->prepare(
            "SELECT data FROM {$table}
             WHERE student_id = %d AND tool_type = %s AND status = 'completed'
               AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            $studentId, $toolType
        )) ?: [];

        $lastWeek = $wpdb->get_results($wpdb->prepare(
            "SELECT data FROM {$table}
             WHERE student_id = %d AND tool_type = %s AND status = 'completed'
               AND created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND DATE_SUB(NOW(), INTERVAL 7 DAY)",
            $studentId, $toolType
        )) ?: [];

        $countRows = function(array $rows) use ($dataKey): array {
            $counts = [];
            foreach ($rows as $row) {
                $d = json_decode($row->data, true) ?: [];
                $val = $d[$dataKey] ?? null;
                if (!$val) continue;
                $items = is_array($val) ? $val : [$val];
                foreach ($items as $item) {
                    $item = (string) $item;
                    if ($item !== '') {
                        $counts[$item] = ($counts[$item] ?? 0) + 1;
                    }
                }
            }
            return $counts;
        };

        $thisCounts = $countRows($thisWeek);
        $lastCounts = $countRows($lastWeek);
        $changes    = [];

        foreach ($thisCounts as $label => $count) {
            $prev = $lastCounts[$label] ?? 0;
            if ($prev > 0) {
                $changes[$label] = round((($prev - $count) / $prev) * 100); // positive = improved (reduced)
            } else {
                $changes[$label] = 0;
            }
        }

        return $changes;
    }

    /**
     * Get the most recent unique identity values from behaviour history (for identity timeline).
     *
     * @param int $studentId
     * @param int $limit
     * @return array of ['identity' => string, 'week' => int, 'year' => int, 'stability' => int]
     */
    public function getIdentityTimeline(int $studentId, int $limit = 5): array {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_behaviour_history';

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT identity, week_number, year_number, behaviour_stability, generated_at
             FROM {$table}
             WHERE student_id = %d
             ORDER BY year_number ASC, week_number ASC
             LIMIT %d",
            $studentId, $limit
        )) ?: [];

        return $rows;
    }

    /**
     * Retrieve the weekly behaviour history rows for trend visualization.
     *
     * @param int $studentId
     * @param int $limit
     * @return array
     */
    public function getBehaviourTrend(int $studentId, int $limit = 8): array {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_behaviour_history';

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT week_number, year_number, behaviour_stability, focus_quality,
                    discipline_score, confidence, readiness, generated_at, identity
             FROM {$table}
             WHERE student_id = %d
             ORDER BY year_number ASC, week_number ASC
             LIMIT %d",
            $studentId, $limit
        )) ?: [];

        return $rows;
    }

    /**
     * Get Personal Best records for a given REWIRE tool.
     *
     * @param int    $studentId
     * @param string $toolType
     * @return array List of record metrics ['title' => string, 'value' => string]
     */
    public function getPersonalBests(int $studentId, string $toolType): array {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_universal_tool_history';

        switch ($toolType) {
            case 'mission_launch':
                $streak = $this->getStreak($studentId, 'mission_launch');
                $maxInDay = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) AS c FROM {$table}
                     WHERE student_id = %d AND tool_type = 'mission_launch' AND status = 'completed'
                     GROUP BY DATE(created_at) ORDER BY c DESC LIMIT 1",
                    $studentId
                ));
                $rate = $this->getCompletionRate($studentId, 'mission_launch');
                return [
                    ['title' => 'Longest Mission Streak', 'value' => ($streak['longest'] ?: $streak['current']) . ' Days'],
                    ['title' => 'Most Missions in One Day', 'value' => $maxInDay . ' Missions'],
                    ['title' => 'Mission Completion Rate', 'value' => round($rate) . '%'],
                ];

            case 'bug_tracker':
                $minInDay = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) AS c FROM {$table}
                     WHERE student_id = %d AND tool_type = 'bug_tracker' AND status = 'completed'
                     GROUP BY DATE(created_at) ORDER BY c ASC LIMIT 1",
                    $studentId
                ));
                $changes = $this->getWeekOverWeekChanges($studentId, 'bug_tracker', 'behaviors');
                $maxImp = !empty($changes) ? max($changes) : 0;
                $streak = $this->getStreak($studentId, 'bug_tracker');
                return [
                    ['title' => 'Lowest Bugs in One Day', 'value' => $minInDay . ' Bugs'],
                    ['title' => 'Biggest Weekly Improvement', 'value' => ($maxImp >= 0 ? '+' : '') . $maxImp . '%'],
                    ['title' => 'Longest Logging Streak', 'value' => ((int) $streak['longest']) . ' Days'],
                ];

            case 'power_zone':
                $totalSessions = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table}
                     WHERE student_id = %d AND tool_type = 'power_zone' AND status = 'completed'",
                    $studentId
                ));
                $rate = $this->getCompletionRate($studentId, 'power_zone');
                return [
                    ['title' => 'Completed Focus Sessions', 'value' => (string) $totalSessions],
                    ['title' => 'Focus Completion Rate', 'value' => round($rate) . '%'],
                ];

            case 'reset_engine':
                $history = $this->getCompletedHistory($studentId, 'reset_engine', 100);
                $streak = $this->getStreak($studentId, 'reset_engine');
                return [
                    ['title' => 'Completed Resets', 'value' => (string) count($history)],
                    ['title' => 'Longest Reset Streak', 'value' => ((int) $streak['longest']) . ' Days'],
                ];

            case 'operator_profile':
                $trend = $this->getBehaviourTrend($studentId, 1);
                $stability = isset($trend[0]->behaviour_stability) ? ((int) $trend[0]->behaviour_stability . '/100') : 'No Data Yet';
                return [
                    ['title' => 'Latest Behaviour Stability', 'value' => $stability],
                ];

            case 'progress_radar':
                $summary = $this->getWeeklySummary($studentId);
                return [
                    ['title' => 'Weekly Behaviour Score', 'value' => $summary['behaviour_score'] . '/100'],
                    ['title' => 'Weekly Consistency', 'value' => $summary['consistency'] . '%'],
                ];

            case 'emergency_mode':
            default:
                $history = $this->getCompletedHistory($studentId, 'emergency_mode', 100);
                $rate = $this->getCompletionRate($studentId, 'emergency_mode');
                return [
                    ['title' => 'Completed Recovery Days', 'value' => (string) count($history)],
                    ['title' => 'Recovery Completion Rate', 'value' => round($rate) . '%'],
                ];
        }
    }

    /**
     * Get unlocked achievement badges for student across REWIRE.
     *
     * @param int $studentId
     * @return array
     */
    public function getUnlockedBadges(int $studentId): array {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_universal_tool_history';

        $totalMissions = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND tool_type = 'mission_launch' AND status = 'completed'",
            $studentId
        ));
        $totalBugs = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND tool_type = 'bug_tracker' AND status = 'completed'",
            $studentId
        ));
        $totalFocus = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND tool_type = 'power_zone' AND status = 'completed'",
            $studentId
        ));
        $totalResets = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND tool_type = 'reset_engine' AND status = 'completed'",
            $studentId
        ));
        $missionStreak = $this->getStreak($studentId, 'mission_launch');

        return [
            [
                'id' => 'first_mission',
                'title' => 'First Mission',
                'description' => 'Launched & completed your first study mission',
                'icon' => '🚀',
                'unlocked' => $totalMissions >= 1
            ],
            [
                'id' => 'mission_master',
                'title' => 'Mission Master',
                'description' => 'Completed 10+ academic study missions',
                'icon' => '👑',
                'unlocked' => $totalMissions >= 10
            ],
            [
                'id' => '7_day_streak',
                'title' => '7 Day Streak',
                'description' => 'Maintained a 7-day study launch streak',
                'icon' => '🔥',
                'unlocked' => $missionStreak['longest'] >= 7 || $missionStreak['current'] >= 7
            ],
            [
                'id' => 'focus_warrior',
                'title' => 'Focus Warrior',
                'description' => 'Executed deep focus in Power Zone',
                'icon' => '⚡',
                'unlocked' => $totalFocus >= 1
            ],
            [
                'id' => 'bug_crusher',
                'title' => 'Bug Crusher',
                'description' => 'Logged & eliminated 5+ cognitive distractions',
                'icon' => '🐛',
                'unlocked' => $totalBugs >= 5
            ],
            [
                'id' => 'recovery_champion',
                'title' => 'Recovery Champion',
                'description' => 'Successfully executed a Reset Engine protocol',
                'icon' => '🛡️',
                'unlocked' => $totalResets >= 1
            ],
            [
                'id' => 'momentum_builder',
                'title' => 'Momentum Builder',
                'description' => 'Maintained a 3-day study launch streak',
                'icon' => '📈',
                'unlocked' => $missionStreak['longest'] >= 3 || $missionStreak['current'] >= 3
            ],
        ];
    }

    /**
     * Auto-generate student's Weekly Reflection diary from data history.
     *
     * @param int $studentId
     * @return array
     */
    public function getAutomatedWeeklyReflection(int $studentId): array {
        $missionStats = $this->getThisWeekStats($studentId, 'mission_launch');
        $bugDist      = $this->getFrequencyDistribution($studentId, 'bug_tracker', 'behaviors', 1);
        $topBug       = $bugDist[0]['label'] ?? null;
        $compRate     = (int) ($missionStats['completion_rate'] ?? 0);

        return [
            'biggest_win'        => $missionStats['completed'] > 0
                ? "Completed {$missionStats['completed']} study missions with a {$compRate}% completion rate."
                : 'No completed study missions recorded this week yet.',
            'biggest_struggle'   => $topBug
                ? "Most frequent friction logged: '{$topBug}'."
                : 'No friction patterns logged yet.',
            'behaviour_changed'  => $missionStats['completed'] > 0
                ? 'Active study missions logged this week.'
                : 'Start a daily mission to establish a behavioural baseline.',
            'focus_improved'     => 'Tracked via recorded Focus Blocks.',
            'recovery_improved'  => 'Tracked via completed Reset Engine sessions.',
            'next_week_priority' => 'Plan your next high-priority study block in Weekly Planner.'
        ];
    }

    /**
     * Calculate Progress Radar overall weekly summary metrics (zero fabricated floors).
     *
     * @param int $studentId
     * @return array
     */
    public function getWeeklySummary(int $studentId): array {
        $missionStats = $this->getThisWeekStats($studentId, 'mission_launch');
        $resetStats   = $this->getThisWeekStats($studentId, 'reset_engine');
        $compRate     = (int) ($missionStats['completion_rate'] ?? 0);

        $hasActivity = ($missionStats['plans'] > 0 || $missionStats['completed'] > 0 || $resetStats['completed'] > 0);
        if (!$hasActivity) {
            return [
                'behaviour_score' => 0,
                'momentum'        => 0,
                'recovery'        => 0,
                'discipline'      => 0,
                'consistency'     => 0,
            ];
        }

        $behaviourScore = min(100, ($missionStats['streak'] * 12) + (int) round($compRate * 0.4));
        $momentum       = min(100, $missionStats['completed'] * 15);
        $recovery       = min(100, $resetStats['completed'] * 25);
        $discipline     = min(100, $compRate);
        $consistency    = min(100, (int) round(($missionStats['streak'] / 7) * 100));

        return [
            'behaviour_score' => (int) $behaviourScore,
            'momentum'        => (int) $momentum,
            'recovery'        => (int) $recovery,
            'discipline'      => (int) $discipline,
            'consistency'     => (int) $consistency,
        ];
    }

    /**
     * Get compact System Status strip values for Operator HQ.
     *
     * @param int $studentId
     * @return array
     */
    public function getSystemStatus(int $studentId): array {
        $missionStats = $this->getThisWeekStats($studentId, 'mission_launch');
        $xpStats      = $this->getOperatorXPStats($studentId);
        $summary      = $this->getWeeklySummary($studentId);

        return [
            'readiness'      => $summary['behaviour_score'],
            'operator_level' => $xpStats['operator_level'],
            'behaviour'      => $missionStats['completed'] > 0 ? 'Active' : 'Collecting Data',
            'risk'           => $missionStats['completed'] > 0 ? 'Tracked' : 'No Data Yet',
            'momentum'       => $missionStats['streak'] >= 3 ? 'Rising' : ($missionStats['completed'] > 0 ? 'Building' : 'Not Started'),
        ];
    }

    /**
     * Get internal XP pools (Execution, Recovery, Reflection, Discipline) and Operator Level.
     *
     * @param int $studentId
     * @return array
     */
    public function getOperatorXPStats(int $studentId): array {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_universal_tool_history';

        $missions   = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND tool_type = 'mission_launch' AND status = 'completed'", $studentId));
        $bugs       = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND tool_type = 'bug_tracker' AND status = 'completed'", $studentId));
        $recoveries = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND tool_type = 'reset_engine' AND status = 'completed'", $studentId));
        $focus      = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND tool_type = 'power_zone' AND status = 'completed'", $studentId));

        $executionXP  = ($missions * 2) + ($focus * 6);
        $recoveryXP   = $recoveries * 3;
        $reflectionXP = $bugs * 1;
        $disciplineXP = $missions * 3;

        $totalXP       = $executionXP + $recoveryXP + $reflectionXP + $disciplineXP;
        $operatorLevel = (int) floor($totalXP / 50) + 1;
        $nextLevelXP   = 50 - ($totalXP % 50);

        return [
            'execution_xp'   => $executionXP,
            'recovery_xp'    => $recoveryXP,
            'reflection_xp'  => $reflectionXP,
            'discipline_xp'  => $disciplineXP,
            'total_xp'       => $totalXP,
            'operator_level' => $operatorLevel,
            'next_level_xp'  => $nextLevelXP,
        ];
    }

    /**
     * Get Unified Behaviour Timeline with explicit "Why" explanations (real DB rows only).
     *
     * @param int $studentId
     * @param int $limit
     * @return array
     */
    public function getUnifiedBehaviourTimeline(int $studentId, int $limit = 15): array {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_universal_tool_history';

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table}
             WHERE student_id = %d AND status = 'completed'
             ORDER BY created_at DESC LIMIT %d",
            $studentId, $limit
        )) ?: [];

        $timeline = [];
        foreach ($rows as $r) {
            $d = json_decode($r->data, true) ?: [];
            $tool = $r->tool_type;
            $timeStr = date('H:i', strtotime($r->created_at));

            switch ($tool) {
                case 'mission_launch':
                    $timeline[] = [
                        'time'     => $timeStr,
                        'title'    => 'Mission Started',
                        'detail'   => $d['topic'] ?? 'Study Mission',
                        'impact'   => '+2 Operator XP',
                        'reason'   => 'Mission completion increased execution consistency.',
                        'icon'     => '🚀',
                        'color'    => '#fbbf24'
                    ];
                    break;
                case 'bug_tracker':
                    $bugLabel = is_array($d['behaviors'] ?? null) ? implode(', ', $d['behaviors']) : ($d['behaviors'] ?? 'Distraction');
                    $timeline[] = [
                        'time'     => $timeStr,
                        'title'    => 'Bug Logged',
                        'detail'   => $bugLabel,
                        'impact'   => '+1 Reflection XP',
                        'reason'   => 'Identified friction node to patch tomorrow\'s focus routine.',
                        'icon'     => '🐛',
                        'color'    => '#f87171'
                    ];
                    break;
                case 'power_zone':
                    $timeline[] = [
                        'time'     => $timeStr,
                        'title'    => 'Focus Block Completed',
                        'detail'   => ($d['subject'] ?? 'Study') . ' Session',
                        'impact'   => '+6 Execution XP',
                        'reason'   => 'Deep work session directly strengthened topic practice.',
                        'icon'     => '⚡',
                        'color'    => '#fbbf24'
                    ];
                    break;
                case 'reset_engine':
                case 'emergency_mode':
                    $timeline[] = [
                        'time'     => $timeStr,
                        'title'    => 'Recovery Completed',
                        'detail'   => 'State Reset Executed',
                        'impact'   => '+3 Recovery XP',
                        'reason'   => 'Rapid reset prevented session derailment from becoming a lost day.',
                        'icon'     => '🛡️',
                        'color'    => '#10b981'
                    ];
                    break;
                default:
                    $timeline[] = [
                        'time'     => $timeStr,
                        'title'    => 'Tool Action Completed',
                        'detail'   => ucfirst(str_replace('_', ' ', $tool)),
                        'impact'   => '+2 Operator XP',
                        'reason'   => 'Regular behavioural system interaction logged.',
                        'icon'     => '📈',
                        'color'    => '#60a5fa'
                    ];
                    break;
            }
        }

        return $timeline;
    }

    /**
     * Get Daily Scorecard from real recorded tool activity (zero hardcoded scores).
     *
     * @param int $studentId
     * @return array
     */
    public function getDailyScorecard(int $studentId): array {
        $missionStats = $this->getThisWeekStats($studentId, 'mission_launch');
        $focusStats   = $this->getThisWeekStats($studentId, 'power_zone');
        $resetStats   = $this->getThisWeekStats($studentId, 'reset_engine');
        $bugStats     = $this->getThisWeekStats($studentId, 'bug_tracker');

        $missionDone = $missionStats['completed'] > 0;
        $focusDone   = $focusStats['completed'] > 0;
        $resetDone   = $resetStats['completed'] > 0;
        $score       = ($missionDone ? 40 : 0) + ($focusDone ? 40 : 0) + ($resetDone ? 20 : 0);

        return [
            'score'                 => $score,
            'mission_done'          => $missionDone,
            'focus_done'            => $focusDone,
            'recovery_done'         => $resetDone,
            'distractions_count'    => (int) $bugStats['completed'],
            'operator_xp_gained'    => ($missionStats['completed'] * 5) + ($focusStats['completed'] * 6) + ($resetStats['completed'] * 3),
            'readiness_before'      => 0,
            'readiness_after'       => $score,
            'tomorrow_first_action' => 'Schedule or start your next priority block in Daily Missions'
        ];
    }

    /**
     * Get Weekly Review Ceremony summary from real weekly stats (zero hardcoded grades).
     *
     * @param int $studentId
     * @return array
     */
    public function getWeeklyReviewCeremony(int $studentId): array {
        $missionStats = $this->getThisWeekStats($studentId, 'mission_launch');
        $summary      = $this->getWeeklySummary($studentId);
        $hasData      = $missionStats['completed'] > 0 || $summary['behaviour_score'] > 0;

        return [
            'week_title'         => date('o-\WW'),
            'theme'              => $hasData ? 'Active Execution' : 'No Data Yet',
            'grade'              => $hasData ? ($summary['discipline'] >= 80 ? 'A' : ($summary['discipline'] >= 60 ? 'B' : 'C')) : '—',
            'readiness_change'   => $hasData ? ($summary['behaviour_score'] . '/100') : 'No Data Yet',
            'biggest_improvement'=> $missionStats['completed'] > 0 ? ($missionStats['completed'] . ' Missions Completed') : 'No Data Yet',
            'biggest_problem'    => 'See Bug Tracker log',
            'recovery_status'    => $summary['recovery'] > 0 ? 'Active' : 'Standby',
            'operator_identity'  => 'Student Member',
            'next_week_goal'     => 'Complete planned blocks consistently',
            'coach_note'         => $hasData ? 'Keep logging verified missions and focus blocks each week.' : 'Complete missions and focus sessions to generate your weekly review summary.'
        ];
    }

    /**
     * Get non-intrusive persistent Coach Suggestions panel alerts (real data only).
     *
     * @param int $studentId
     * @return array
     */
    public function getCoachSuggestions(int $studentId): array {
        $missionStats = $this->getThisWeekStats($studentId, 'mission_launch');
        $suggestions = [];

        if ($missionStats['completed'] === 0) {
            $suggestions[] = [
                'type' => 'warning',
                'icon' => '⚠',
                'text' => 'You haven\'t launched today\'s mission yet.',
                'action_label' => 'Launch Now',
                'action_target' => 'mission_launch'
            ];
        }

        if ($missionStats['streak'] >= 3) {
            $suggestions[] = [
                'type' => 'streak',
                'icon' => '🔥',
                'text' => "Active {$missionStats['streak']}-day streak! Keep your daily rhythm steady.",
                'action_label' => 'Continue Mission',
                'action_target' => 'mission_launch'
            ];
        }

        return $suggestions;
    }
}
