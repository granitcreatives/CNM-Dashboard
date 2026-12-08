<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Gamification;

/**
 * Cohort-Segmented Weekly League & Leaderboard Service.
 *
 * Fairness, Privacy & Performance Guarantees:
 * - Segmented by exam_track ('jee'|'neet') + league_tier + matched pods of up to 30 active peers.
 * - Monday 00:00 IST weekly reset so new joiners can win their pod in Week 1.
 * - Strictly read-only on GET (zero DB mutations when reading leaderboard or header summary).
 * - Zero PII exposure: outputs only privacy-safe Callsign (or Anonymous Scholar #N), SVG crest key,
 *   operator level, and weekly metric. Never returns real email, phone, full surname, or test scores.
 * - Excludes admins, parents, hidden/solo students, and test-fixture accounts from public pods.
 */
class LeaderboardService
{
    public const POD_SIZE = 30;
    public const MIN_COHORT_SIZE = 30;
    public const PROMOTION_TOP_N = 5;

    public const LEAGUES = [
        'bronze'   => ['label' => 'Bronze League',   'order' => 1, 'color' => '#CD7F32', 'promo_xp' => 150],
        'silver'   => ['label' => 'Silver League',   'order' => 2, 'color' => '#CBD5E1', 'promo_xp' => 200],
        'gold'     => ['label' => 'Gold League',     'order' => 3, 'color' => '#F2B84B', 'promo_xp' => 250],
        'platinum' => ['label' => 'Platinum League', 'order' => 4, 'color' => '#38BDF8', 'promo_xp' => 300],
        'diamond'  => ['label' => 'Diamond League',  'order' => 5, 'color' => '#A78BFA', 'promo_xp' => 350],
        'titan'    => ['label' => 'Titan League',    'order' => 6, 'color' => '#34D399', 'promo_xp' => 400],
    ];

    protected \wpdb $wpdb;

    public function __construct(?\wpdb $wpdb = null)
    {
        if ($wpdb === null) {
            global $wpdb;
        }
        $this->wpdb = $wpdb;
    }

    public static function getCurrentSeasonKey(): string
    {
        $tz = new \DateTimeZone('Asia/Kolkata');
        $now = new \DateTimeImmutable('now', $tz);
        return $now->format('o-\WW');
    }

    /**
     * Read-only header summary for topbar HUD and overview card (ZERO DB writes).
     *
     * @return array<string, mixed>
     */
    public function getStudentHeaderSummary(int $studentId): array
    {
        $track = $this->resolveExamTrack($studentId);
        $default = [
            'season_key'         => self::getCurrentSeasonKey(),
            'exam_track'         => $track,
            'league_tier'        => 'bronze',
            'league_label'       => 'Bronze League',
            'rank'               => 0,
            'weekly_xp'          => 0,
            'pod_size'           => 0,
            'active_cohort_size' => 0,
            'min_cohort_size'    => self::MIN_COHORT_SIZE,
            'cohort_unlocked'    => false,
            'threshold_notice'   => self::buildThresholdNotice($track, 0),
            'privacy_mode'       => $this->resolvePrivacyMode($studentId),
        ];

        if ($studentId <= 0 || !$this->tablesExist()) {
            return $default;
        }

        $p = $this->wpdb->prefix;
        $seasonKey = self::getCurrentSeasonKey();
        $seasonId = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM {$p}cnm_leaderboard_seasons WHERE season_key = %s LIMIT 1",
            $seasonKey
        ));
        if ($seasonId <= 0) {
            return $default;
        }

        $entry = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$p}cnm_leaderboard_entries WHERE season_id = %d AND student_id = %d LIMIT 1",
            $seasonId,
            $studentId
        ), ARRAY_A);

        if (!is_array($entry)) {
            $activeCohortSize = $this->countActiveCohortStudents($seasonId, $track);
            $cohortUnlocked = ($activeCohortSize >= self::MIN_COHORT_SIZE);
            $default['active_cohort_size'] = $activeCohortSize;
            $default['cohort_unlocked'] = $cohortUnlocked;
            $default['threshold_notice'] = $cohortUnlocked ? '' : self::buildThresholdNotice($track, $activeCohortSize);
            return $default;
        }

        $tier = isset(self::LEAGUES[$entry['league_tier'] ?? '']) ? (string) $entry['league_tier'] : 'bronze';
        $myXp = (int) ($entry['weekly_xp'] ?? 0);
        $rank = 1 + (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_leaderboard_entries
             WHERE season_id = %d AND exam_track = %s AND league_tier = %s AND pod_id = %d
               AND privacy_mode != 'hidden' AND weekly_xp > %d",
            $seasonId,
            (string) $entry['exam_track'],
            $tier,
            (int) $entry['pod_id'],
            $myXp
        ));
        $entryTrack = (string) $entry['exam_track'];
        $activeCohortSize = $this->countActiveCohortStudents($seasonId, $entryTrack);
        $cohortUnlocked = ($activeCohortSize >= self::MIN_COHORT_SIZE);

        $podCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_leaderboard_entries
             WHERE season_id = %d AND exam_track = %s AND league_tier = %s AND pod_id = %d
               AND privacy_mode != 'hidden'",
            $seasonId,
            $entryTrack,
            $tier,
            (int) $entry['pod_id']
        ));

        return [
            'season_key'         => $seasonKey,
            'exam_track'         => $entryTrack,
            'league_tier'        => $tier,
            'league_label'       => self::LEAGUES[$tier]['label'],
            'rank'               => (!$cohortUnlocked || $entry['privacy_mode'] === 'hidden') ? 0 : $rank,
            'weekly_xp'          => $myXp,
            'pod_size'           => $cohortUnlocked ? $podCount : 0,
            'active_cohort_size' => $activeCohortSize,
            'min_cohort_size'    => self::MIN_COHORT_SIZE,
            'cohort_unlocked'    => $cohortUnlocked,
            'threshold_notice'   => $cohortUnlocked ? '' : self::buildThresholdNotice($entryTrack, $activeCohortSize),
            'privacy_mode'       => (string) ($entry['privacy_mode'] ?? 'callsign'),
        ];
    }

    /**
     * Transactional activity update called ONLY during verified POST / XP award mutations.
     */
    public function recordActivity(int $studentId, int $xpDelta, int $focusMinutesDelta = 0, int $bugsDelta = 0, int $streakDays = 0): void
    {
        if ($studentId <= 0 || !$this->tablesExist() || $this->isExcludedFromLeaderboards($studentId)) {
            return;
        }

        $p = $this->wpdb->prefix;
        $seasonId = $this->ensureActiveSeason();
        if ($seasonId <= 0) {
            return;
        }

        $track = $this->resolveExamTrack($studentId);
        $privacy = $this->resolvePrivacyMode($studentId);
        $existing = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id, weekly_xp, focus_minutes, bugs_squashed, streak_days, league_tier, pod_id
             FROM {$p}cnm_leaderboard_entries WHERE season_id = %d AND student_id = %d LIMIT 1",
            $seasonId,
            $studentId
        ), ARRAY_A);

        $nowSql = current_time('mysql');

        if (is_array($existing)) {
            $newXp = max(0, ((int) $existing['weekly_xp']) + $xpDelta);
            $newFocus = max(0, ((int) $existing['focus_minutes']) + $focusMinutesDelta);
            $newBugs = max(0, ((int) $existing['bugs_squashed']) + $bugsDelta);
            $newStreak = max((int) $existing['streak_days'], $streakDays);
            $this->wpdb->update(
                $p . 'cnm_leaderboard_entries',
                [
                    'weekly_xp'     => $newXp,
                    'focus_minutes' => $newFocus,
                    'bugs_squashed' => $newBugs,
                    'streak_days'   => $newStreak,
                    'privacy_mode'  => $privacy,
                    'updated_at'    => $nowSql,
                ],
                ['id' => (int) $existing['id']]
            );
            return;
        }

        $tier = $this->resolveStudentLeagueTier($studentId);
        $podId = $this->assignPodId($seasonId, $track, $tier);

        $this->wpdb->insert($p . 'cnm_leaderboard_entries', [
            'season_id'     => $seasonId,
            'student_id'    => $studentId,
            'exam_track'    => $track,
            'league_tier'   => $tier,
            'pod_id'        => $podId,
            'weekly_xp'     => max(0, $xpDelta),
            'focus_minutes' => max(0, $focusMinutesDelta),
            'bugs_squashed' => max(0, $bugsDelta),
            'streak_days'   => max(0, $streakDays),
            'privacy_mode'  => $privacy,
            'updated_at'    => $nowSql,
        ]);
    }

    /**
     * Sync privacy_mode on existing current-season entry (POST only).
     */
    public function syncPrivacyMode(int $studentId, string $privacyMode): void
    {
        if ($studentId <= 0 || !$this->tablesExist()) {
            return;
        }
        $clean = in_array($privacyMode, ['callsign', 'anonymous', 'hidden'], true) ? $privacyMode : 'callsign';
        $p = $this->wpdb->prefix;
        $seasonKey = self::getCurrentSeasonKey();
        $seasonId = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM {$p}cnm_leaderboard_seasons WHERE season_key = %s LIMIT 1",
            $seasonKey
        ));
        if ($seasonId > 0) {
            $this->wpdb->update(
                $p . 'cnm_leaderboard_entries',
                ['privacy_mode' => $clean, 'updated_at' => current_time('mysql')],
                ['season_id' => $seasonId, 'student_id' => $studentId]
            );
        }
    }

    /**
     * Read-only Weekly Cohort Leaderboard query for a student's matched pod.
     * Supports 4 boards: weekly_xp | focus_minutes | bugs_squashed | streak_days.
     * Guaranteed ZERO DB writes and ZERO PII leaks.
     *
     * @return array<string, mixed>
     */
    public function getLeaderboard(int $viewerStudentId, string $board = 'weekly_xp'): array
    {
        $allowedBoards = ['weekly_xp', 'focus_minutes', 'bugs_squashed', 'streak_days'];
        $cleanBoard = in_array($board, $allowedBoards, true) ? $board : 'weekly_xp';

        $seasonKey = self::getCurrentSeasonKey();
        $track = $this->resolveExamTrack($viewerStudentId);
        $privacy = $this->resolvePrivacyMode($viewerStudentId);

        $tz = new \DateTimeZone('Asia/Kolkata');
        $now = new \DateTimeImmutable('now', $tz);
        $nextMon = $now->modify('monday next week 00:00:00');
        $secsLeft = max(0, $nextMon->getTimestamp() - $now->getTimestamp());
        $daysLeft = (int) floor($secsLeft / 86400);
        $hrsLeft = (int) floor(($secsLeft % 86400) / 3600);

        $basePayload = [
            'season_key'         => $seasonKey,
            'countdown_label'    => sprintf('%dd %dh left in week', $daysLeft, $hrsLeft),
            'board'              => $cleanBoard,
            'exam_track'         => $track,
            'exam_label'         => strtoupper($track),
            'league_tier'        => 'bronze',
            'league_label'       => 'Bronze League',
            'privacy_mode'       => $privacy,
            'promotion_top_n'    => self::PROMOTION_TOP_N,
            'my_rank'            => 0,
            'my_metric'          => 0,
            'rival_gap'          => null,
            'active_cohort_size' => 0,
            'min_cohort_size'    => self::MIN_COHORT_SIZE,
            'cohort_unlocked'    => false,
            'threshold_notice'   => self::buildThresholdNotice($track, 0),
            'entries'            => [],
        ];

        if ($viewerStudentId <= 0 || !$this->tablesExist()) {
            return $basePayload;
        }

        $p = $this->wpdb->prefix;
        $seasonId = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM {$p}cnm_leaderboard_seasons WHERE season_key = %s LIMIT 1",
            $seasonKey
        ));
        if ($seasonId <= 0) {
            return $basePayload;
        }

        $myRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$p}cnm_leaderboard_entries WHERE season_id = %d AND student_id = %d LIMIT 1",
            $seasonId,
            $viewerStudentId
        ), ARRAY_A);

        $leagueTier = (is_array($myRow) && isset(self::LEAGUES[$myRow['league_tier'] ?? '']))
            ? (string) $myRow['league_tier']
            : $this->resolveStudentLeagueTier($viewerStudentId);
        $podId = is_array($myRow) ? (int) ($myRow['pod_id'] ?? 1) : 1;
        $track = is_array($myRow) ? (string) ($myRow['exam_track'] ?? $track) : $track;

        $basePayload['league_tier'] = $leagueTier;
        $basePayload['league_label'] = self::LEAGUES[$leagueTier]['label'];
        $basePayload['exam_track'] = $track;
        $basePayload['exam_label'] = strtoupper($track);

        // Safe static order-by column (whitelisted above)
        $orderCol = match ($cleanBoard) {
            'focus_minutes' => 'focus_minutes',
            'bugs_squashed' => 'bugs_squashed',
            'streak_days'   => 'streak_days',
            default         => 'weekly_xp',
        };

        $myMetric = is_array($myRow) ? (int) ($myRow[$orderCol] ?? 0) : 0;
        $activeCohortSize = $this->countActiveCohortStudents($seasonId, $track);
        $cohortUnlocked = ($activeCohortSize >= self::MIN_COHORT_SIZE);
        $basePayload['active_cohort_size'] = $activeCohortSize;
        $basePayload['cohort_unlocked'] = $cohortUnlocked;
        $basePayload['threshold_notice'] = $cohortUnlocked ? '' : self::buildThresholdNotice($track, $activeCohortSize);
        $basePayload['my_metric'] = $myMetric;

        // Hide cohort rankings and peer comparisons whenever active cohort size < 30
        if (!$cohortUnlocked) {
            return $basePayload;
        }

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT student_id, weekly_xp, focus_minutes, bugs_squashed, streak_days, privacy_mode
             FROM {$p}cnm_leaderboard_entries
             WHERE season_id = %d
               AND exam_track = %s
               AND league_tier = %s
               AND pod_id = %d
               AND privacy_mode != 'hidden'
             ORDER BY {$orderCol} DESC, weekly_xp DESC, student_id ASC
             LIMIT %d",
            $seasonId,
            $track,
            $leagueTier,
            $podId,
            self::POD_SIZE
        ), ARRAY_A) ?: [];

        $entries = [];
        $rank = 0;
        $myRank = 0;

        foreach ($rows as $row) {
            $sid = (int) $row['student_id'];
            if ($this->isExcludedFromLeaderboards($sid)) {
                continue;
            }
            $rank++;
            $isMe = ($sid === $viewerStudentId);
            if ($isMe) {
                $myRank = $rank;
                $myMetric = (int) ($row[$orderCol] ?? 0);
            }

            $pMode = (string) ($row['privacy_mode'] ?? 'callsign');
            $displayHandle = ($pMode === 'anonymous' && !$isMe)
                ? ('Anonymous Scholar #' . $rank)
                : (function_exists('cnm_get_student_arena_callsign') ? cnm_get_student_arena_callsign($sid) : ('Scholar_' . $rank));

            $totalXp = max(0, (int) get_user_meta($sid, 'cnm_total_xp', true));
            $lvlProf = UnifiedXPEngine::computeLevelProfile($totalXp);
            $crest = (string) (get_user_meta($sid, 'cnm_arena_crest', true) ?: 'nova');

            $entries[] = [
                'rank'          => $rank,
                'is_me'         => $isMe,
                'callsign'      => $displayHandle,
                'crest'         => $crest,
                'level'         => (int) $lvlProf['level'],
                'rank_title'    => (string) $lvlProf['rank_title'],
                'weekly_xp'     => (int) ($row['weekly_xp'] ?? 0),
                'focus_minutes' => (int) ($row['focus_minutes'] ?? 0),
                'bugs_squashed' => (int) ($row['bugs_squashed'] ?? 0),
                'streak_days'   => (int) ($row['streak_days'] ?? 0),
                'metric_value'  => (int) ($row[$orderCol] ?? 0),
                'zone'          => $rank <= self::PROMOTION_TOP_N ? 'promotion' : 'safe',
            ];
        }

        // Compute encouraging Rival Gap to next rank above
        $rivalGap = null;
        if ($myRank > 1 && isset($entries[$myRank - 2])) {
            $above = $entries[$myRank - 2];
            $diff = max(1, ((int) $above['metric_value']) - $myMetric + 1);
            $rivalGap = [
                'target_rank'     => $myRank - 1,
                'target_callsign' => (string) $above['callsign'],
                'delta_needed'    => $diff,
            ];
        }

        $basePayload['my_rank'] = $myRank;
        $basePayload['my_metric'] = $myMetric;
        $basePayload['rival_gap'] = $rivalGap;
        $basePayload['entries'] = $entries;

        return $basePayload;
    }

    /**
     * Build an honest cohort threshold notice when active cohort < MIN_COHORT_SIZE.
     */
    public static function buildThresholdNotice(string $track, int $activeCount): string
    {
        return sprintf(
            'Cohort rankings unlock once %d active %s students participate this week (%d / %d active).',
            self::MIN_COHORT_SIZE,
            strtoupper($track),
            max(0, $activeCount),
            self::MIN_COHORT_SIZE
        );
    }

    /**
     * Count distinct non-excluded active students in the current season & exam track.
     */
    protected function countActiveCohortStudents(int $seasonId, string $track): int
    {
        if ($seasonId <= 0 || !$this->tablesExist()) {
            return 0;
        }
        $p = $this->wpdb->prefix;
        $ids = $this->wpdb->get_col($this->wpdb->prepare(
            "SELECT DISTINCT student_id
             FROM {$p}cnm_leaderboard_entries
             WHERE season_id = %d
               AND exam_track = %s
               AND privacy_mode != 'hidden'",
            $seasonId,
            $track
        )) ?: [];

        $count = 0;
        foreach ($ids as $rawId) {
            if (!$this->isExcludedFromLeaderboards((int) $rawId)) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Check whether an account must be excluded from public leaderboard pods.
     */
    public function isExcludedFromLeaderboards(int $studentId): bool
    {
        if ($studentId <= 0) {
            return true;
        }
        if (get_user_meta($studentId, 'cnm_is_test_account', true)) {
            return true;
        }
        $user = function_exists('get_userdata') ? get_userdata($studentId) : null;
        if (!$user) {
            return true;
        }
        $email = strtolower((string) ($user->user_email ?? ''));
        if (str_contains($email, '@cnm-local-test.internal')) {
            // Allow isolated leaderboard unit tests to opt-in explicitly via meta flag
            if (!get_user_meta($studentId, 'cnm_test_allow_leaderboard', true)) {
                return true;
            }
        }
        $roles = (array) ($user->roles ?? []);
        if (in_array('administrator', $roles, true) || in_array('parent', $roles, true) || in_array('cnm_parent', $roles, true)) {
            return true;
        }
        return false;
    }

    protected function resolveExamTrack(int $studentId): string
    {
        if ($studentId <= 0) {
            return 'jee';
        }
        $exam = strtoupper((string) get_user_meta($studentId, 'cnm_target_exam', true));
        return str_contains($exam, 'NEET') ? 'neet' : 'jee';
    }

    protected function resolvePrivacyMode(int $studentId): string
    {
        if ($studentId <= 0 || !function_exists('cnm_get_student_preferences')) {
            return 'callsign';
        }
        $prefs = cnm_get_student_preferences($studentId);
        $mode = (string) ($prefs['privacy']['leaderboard_mode'] ?? 'callsign');
        return in_array($mode, ['callsign', 'anonymous', 'hidden'], true) ? $mode : 'callsign';
    }

    protected function resolveStudentLeagueTier(int $studentId): string
    {
        $saved = strtolower((string) get_user_meta($studentId, 'cnm_arena_league_tier', true));
        return isset(self::LEAGUES[$saved]) ? $saved : 'bronze';
    }

    protected function ensureActiveSeason(): int
    {
        $p = $this->wpdb->prefix;
        $key = self::getCurrentSeasonKey();
        $id = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM {$p}cnm_leaderboard_seasons WHERE season_key = %s LIMIT 1",
            $key
        ));
        if ($id > 0) {
            return $id;
        }

        $tz = new \DateTimeZone('Asia/Kolkata');
        $now = new \DateTimeImmutable('now', $tz);
        $start = $now->modify('monday this week 00:00:00');
        $end = $start->modify('+6 days 23:59:59');

        $this->wpdb->insert($p . 'cnm_leaderboard_seasons', [
            'season_key' => $key,
            'starts_at'  => $start->format('Y-m-d H:i:s'),
            'ends_at'    => $end->format('Y-m-d H:i:s'),
            'status'     => 'active',
            'created_at' => current_time('mysql'),
        ]);

        return (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM {$p}cnm_leaderboard_seasons WHERE season_key = %s LIMIT 1",
            $key
        ));
    }

    protected function assignPodId(int $seasonId, string $track, string $tier): int
    {
        $p = $this->wpdb->prefix;
        $latestPod = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COALESCE(MAX(pod_id), 1) FROM {$p}cnm_leaderboard_entries
             WHERE season_id = %d AND exam_track = %s AND league_tier = %s",
            $seasonId,
            $track,
            $tier
        ));
        $countInPod = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_leaderboard_entries
             WHERE season_id = %d AND exam_track = %s AND league_tier = %s AND pod_id = %d",
            $seasonId,
            $track,
            $tier,
            $latestPod
        ));
        return ($countInPod >= self::POD_SIZE) ? ($latestPod + 1) : max(1, $latestPod);
    }

    protected function tablesExist(): bool
    {
        $p = $this->wpdb->prefix;
        return $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_leaderboard_entries')) === ($p . 'cnm_leaderboard_entries')
            && $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_leaderboard_seasons')) === ($p . 'cnm_leaderboard_seasons');
    }
}
