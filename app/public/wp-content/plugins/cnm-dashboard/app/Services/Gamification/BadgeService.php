<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Gamification;

/**
 * Trophy & SVG Badge Catalog + Idempotent Unlock Service.
 * Strictly zero raw OS emojis — each badge maps to a crisp geometric SVG emblem.
 */
class BadgeService
{
    public const CATALOG = [
        'first_spark'         => ['title' => 'First Spark',         'desc' => 'Earned your first verified XP in CNM.',              'tier' => 'bronze', 'icon' => 'spark'],
        'streak_7'            => ['title' => '7-Day Igniter',       'desc' => 'Maintained 7 consecutive active study days.',        'tier' => 'silver', 'icon' => 'flame'],
        'streak_30'           => ['title' => 'Iron Consistency',    'desc' => 'Reached a 30-day unbroken study rhythm.',            'tier' => 'gold',   'icon' => 'shield'],
        'bug_hunter_5'        => ['title' => 'Bug Hunter',          'desc' => 'Squashed 5 verified mistakes in Bug Tracker.',       'tier' => 'silver', 'icon' => 'bug'],
        'bug_exterminator_25' => ['title' => 'Bug Exterminator',    'desc' => 'Squashed 25 recurring mistakes for lasting marks.',  'tier' => 'gold',   'icon' => 'bug'],
        'focus_monk_10'       => ['title' => 'Focus Monk',          'desc' => 'Completed 10 verified Focus Reactor blocks.',        'tier' => 'silver', 'icon' => 'clock'],
        'boss_slayer'         => ['title' => 'Boss Arena Finisher', 'desc' => 'Completed a full timed mock rehearsal.',             'tier' => 'gold',   'icon' => 'trophy'],
        'level_5'             => ['title' => 'Challenger Rank',     'desc' => 'Ascended to Operator Level 5.',                      'tier' => 'bronze', 'icon' => 'star'],
        'level_10'            => ['title' => 'Contender Rank',      'desc' => 'Ascended to Operator Level 10.',                     'tier' => 'silver', 'icon' => 'star'],
        'level_20'            => ['title' => 'Tactician Elite',     'desc' => 'Ascended to Operator Level 20.',                     'tier' => 'gold',   'icon' => 'crown'],
    ];

    protected \wpdb $wpdb;

    public function __construct(?\wpdb $wpdb = null)
    {
        if ($wpdb === null) {
            global $wpdb;
        }
        $this->wpdb = $wpdb;
    }

    /**
     * Evaluate and grant newly earned badges (POST-only).
     *
     * @return array<int, array<string, mixed>>
     */
    public function evaluateForStudent(int $studentId, int $totalXp, int $streakDays): array
    {
        if ($studentId <= 0 || !$this->tableExists()) {
            return [];
        }
        $level = (int) UnifiedXPEngine::computeLevelProfile($totalXp)['level'];
        $p = $this->wpdb->prefix;

        $bugsSquashed = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d AND source_type = 'bug_squashed' AND (is_reversed IS NULL OR is_reversed = 0)",
            $studentId
        ));
        $focusBlocks = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d AND source_type IN ('focus_block', 'focus_session') AND (is_reversed IS NULL OR is_reversed = 0)",
            $studentId
        ));
        $mocksDone = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d AND source_type IN ('mock_exam_full', 'test') AND (is_reversed IS NULL OR is_reversed = 0)",
            $studentId
        ));

        $checks = [
            'first_spark'         => $totalXp > 0,
            'streak_7'            => $streakDays >= 7,
            'streak_30'           => $streakDays >= 30,
            'bug_hunter_5'        => $bugsSquashed >= 5,
            'bug_exterminator_25' => $bugsSquashed >= 25,
            'focus_monk_10'       => $focusBlocks >= 10,
            'boss_slayer'         => $mocksDone >= 1,
            'level_5'             => $level >= 5,
            'level_10'            => $level >= 10,
            'level_20'            => $level >= 20,
        ];

        $newlyUnlocked = [];
        foreach ($checks as $key => $passed) {
            if (!$passed || !isset(self::CATALOG[$key])) {
                continue;
            }
            if ($this->grantIfMissing($studentId, $key, self::CATALOG[$key]['tier'])) {
                $newlyUnlocked[] = array_merge(['badge_key' => $key], self::CATALOG[$key]);
            }
        }
        return $newlyUnlocked;
    }

    /**
     * Read-only showcase of all badges (unlocked + locked) for Trophy Vault & Arena.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getShowcase(int $studentId): array
    {
        $earnedMap = [];
        if ($studentId > 0 && $this->tableExists()) {
            $table = $this->wpdb->prefix . 'cnm_student_badges';
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT badge_key, earned_at FROM {$table} WHERE student_id = %d",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($rows as $r) {
                $earnedMap[(string) $r['badge_key']] = (string) $r['earned_at'];
            }
        }

        $out = [];
        foreach (self::CATALOG as $key => $meta) {
            $out[] = [
                'badge_key' => $key,
                'title'     => $meta['title'],
                'desc'      => $meta['desc'],
                'tier'      => $meta['tier'],
                'icon'      => $meta['icon'],
                'unlocked'  => isset($earnedMap[$key]),
                'earned_at' => $earnedMap[$key] ?? null,
            ];
        }
        return $out;
    }

    protected function grantIfMissing(int $studentId, string $badgeKey, string $tier): bool
    {
        $table = $this->wpdb->prefix . 'cnm_student_badges';
        $exists = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM {$table} WHERE student_id = %d AND badge_key = %s AND tier = %s LIMIT 1",
            $studentId,
            $badgeKey,
            $tier
        ));
        if ($exists) {
            return false;
        }
        $res = $this->wpdb->insert($table, [
            'student_id'       => $studentId,
            'badge_key'        => $badgeKey,
            'tier'             => $tier,
            'xp_bonus_awarded' => 0,
            'earned_at'        => current_time('mysql'),
        ]);
        return ($res !== false);
    }

    protected function tableExists(): bool
    {
        $table = $this->wpdb->prefix . 'cnm_student_badges';
        return $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }
}
