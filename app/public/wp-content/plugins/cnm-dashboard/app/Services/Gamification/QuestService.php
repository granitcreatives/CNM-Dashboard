<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Gamification;

use CNM\Dashboard\Services\XPService;

/**
 * Daily & Weekly Quest Engine for Gamified Rank Arena.
 * Zero DB writes on GET; atomic idempotent reward claiming on POST.
 */
class QuestService
{
    public const DAILY_TEMPLATES = [
        'daily_focus_1' => [
            'title'       => 'Complete 1 Focus Reactor Block',
            'simple_text' => 'Finish 1 focused study timer session',
            'action_key'  => 'focus_block',
            'target'      => 1,
            'reward_xp'   => 60,
        ],
        'daily_bug_1' => [
            'title'       => 'Log or Squash 1 Mistake Bug',
            'simple_text' => 'Log or revise 1 item in your Mistake Log',
            'action_key'  => 'bug_any',
            'target'      => 1,
            'reward_xp'   => 50,
        ],
        'daily_learn_1' => [
            'title'       => 'Clear 1 Concept Lesson or Practice Drill',
            'simple_text' => 'Finish 1 lesson or practice set',
            'action_key'  => 'learn_or_practice',
            'target'      => 1,
            'reward_xp'   => 70,
        ],
    ];

    public const WEEKLY_TEMPLATES = [
        'weekly_focus_5' => [
            'title'      => 'Deep Focus Monk: Complete 5 Focus Blocks',
            'action_key' => 'focus_block',
            'target'     => 5,
            'reward_xp'  => 200,
        ],
        'weekly_bugs_3' => [
            'title'      => 'Bug Exterminator: Squash 3 Bugs in Bug Tracker',
            'action_key' => 'bug_squashed',
            'target'     => 3,
            'reward_xp'  => 250,
        ],
        'weekly_boss_1' => [
            'title'      => 'Boss Challenger: Complete 1 Timed Mock Paper',
            'action_key' => 'mock_exam_full',
            'target'     => 1,
            'reward_xp'  => 300,
        ],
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
     * Read-only list of today's daily quests and this week's weekly mega-quests (ZERO DB writes).
     *
     * @return array{daily: array<int, array<string, mixed>>, weekly: array<int, array<string, mixed>>}
     */
    public function getStudentQuests(int $studentId): array
    {
        $today = current_time('Y-m-d');
        $weekKey = LeaderboardService::getCurrentSeasonKey();
        $saved = $this->fetchSavedQuests($studentId, $today, $weekKey);

        $daily = [];
        foreach (self::DAILY_TEMPLATES as $qKey => $tpl) {
            $row = $saved['daily:' . $qKey] ?? null;
            $cur = $row ? (int) $row['current_count'] : 0;
            $target = (int) $tpl['target'];
            $status = $row ? (string) $row['status'] : 'active';
            $daily[] = [
                'scope'         => 'daily',
                'period_key'    => $today,
                'quest_key'     => $qKey,
                'title'         => $tpl['title'],
                'current_count' => min($target, $cur),
                'target_count'  => $target,
                'reward_xp'     => (int) $tpl['reward_xp'],
                'status'        => $status,
                'claimable'     => ($status !== 'claimed' && $cur >= $target),
            ];
        }

        $weekly = [];
        foreach (self::WEEKLY_TEMPLATES as $qKey => $tpl) {
            $row = $saved['weekly:' . $qKey] ?? null;
            $cur = $row ? (int) $row['current_count'] : 0;
            $target = (int) $tpl['target'];
            $status = $row ? (string) $row['status'] : 'active';
            $weekly[] = [
                'scope'         => 'weekly',
                'period_key'    => $weekKey,
                'quest_key'     => $qKey,
                'title'         => $tpl['title'],
                'current_count' => min($target, $cur),
                'target_count'  => $target,
                'reward_xp'     => (int) $tpl['reward_xp'],
                'status'        => $status,
                'claimable'     => ($status !== 'claimed' && $cur >= $target),
            ];
        }

        return ['daily' => $daily, 'weekly' => $weekly];
    }

    /**
     * Increment matching quest progress rows when a verified action occurs (POST-only).
     */
    public function recordActionProgress(int $studentId, string $actionKey): void
    {
        if ($studentId <= 0 || !$this->tableExists()) {
            return;
        }
        $today = current_time('Y-m-d');
        $weekKey = LeaderboardService::getCurrentSeasonKey();

        foreach (self::DAILY_TEMPLATES as $qKey => $tpl) {
            if ($this->actionMatches($actionKey, (string) $tpl['action_key'])) {
                $this->upsertProgress($studentId, 'daily', $today, $qKey, (int) $tpl['target'], (int) $tpl['reward_xp']);
            }
        }
        foreach (self::WEEKLY_TEMPLATES as $qKey => $tpl) {
            if ($this->actionMatches($actionKey, (string) $tpl['action_key'])) {
                $this->upsertProgress($studentId, 'weekly', $weekKey, $qKey, (int) $tpl['target'], (int) $tpl['reward_xp']);
            }
        }
    }

    /**
     * Idempotently claim a completed quest reward (POST-only).
     *
     * @return array<string, mixed>
     */
    public function claimQuest(int $studentId, string $scope, string $questKey): array
    {
        if ($studentId <= 0 || !$this->tableExists()) {
            return ['claimed' => false, 'reason' => 'unavailable'];
        }
        $cleanScope = ($scope === 'weekly') ? 'weekly' : 'daily';
        $periodKey = ($cleanScope === 'weekly') ? LeaderboardService::getCurrentSeasonKey() : current_time('Y-m-d');
        $templates = ($cleanScope === 'weekly') ? self::WEEKLY_TEMPLATES : self::DAILY_TEMPLATES;

        if (!isset($templates[$questKey])) {
            return ['claimed' => false, 'reason' => 'invalid_quest'];
        }
        $tpl = $templates[$questKey];
        $table = $this->wpdb->prefix . 'cnm_quests';

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d AND quest_scope = %s AND period_key = %s AND quest_key = %s LIMIT 1",
            $studentId,
            $cleanScope,
            $periodKey,
            $questKey
        ), ARRAY_A);

        if (!is_array($row) || (int) $row['current_count'] < (int) $tpl['target']) {
            return ['claimed' => false, 'reason' => 'not_completed'];
        }
        if (($row['status'] ?? '') === 'claimed') {
            return ['claimed' => false, 'already_claimed' => true, 'xp_awarded' => 0];
        }

        $rewardXp = (int) $tpl['reward_xp'];
        $xpSvc = new XPService();
        $sourceId = "quest_{$cleanScope}_{$periodKey}_{$questKey}";
        $awarded = $xpSvc->awardXP($studentId, $rewardXp, 'quest_claim', $sourceId);

        $this->wpdb->update(
            $table,
            ['status' => 'claimed', 'completed_at' => current_time('mysql')],
            ['id' => (int) $row['id']]
        );

        if ($awarded && class_exists(LeaderboardService::class)) {
            (new LeaderboardService($this->wpdb))->recordActivity($studentId, $rewardXp, 0, 0, 0);
        }

        return [
            'claimed'    => true,
            'xp_awarded' => $awarded ? $rewardXp : 0,
            'total_xp'   => $xpSvc->getTotalXP($studentId),
            'sfx_cue'    => 'quest_clear',
        ];
    }

    protected function actionMatches(string $actual, string $matcher): bool
    {
        if ($actual === $matcher) {
            return true;
        }
        if ($matcher === 'bug_any' && in_array($actual, ['bug_opened', 'bug_squashed'], true)) {
            return true;
        }
        if ($matcher === 'learn_or_practice' && in_array($actual, ['lesson_complete', 'practice_drill', 'redemption_duel'], true)) {
            return true;
        }
        return false;
    }

    protected function upsertProgress(int $studentId, string $scope, string $periodKey, string $questKey, int $target, int $rewardXp): void
    {
        $table = $this->wpdb->prefix . 'cnm_quests';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id, current_count, status FROM {$table}
             WHERE student_id = %d AND quest_scope = %s AND period_key = %s AND quest_key = %s LIMIT 1",
            $studentId,
            $scope,
            $periodKey,
            $questKey
        ), ARRAY_A);

        if (is_array($row)) {
            if (($row['status'] ?? '') === 'claimed') {
                return;
            }
            $nextCount = min($target, ((int) $row['current_count']) + 1);
            $this->wpdb->update(
                $table,
                ['current_count' => $nextCount],
                ['id' => (int) $row['id']]
            );
            return;
        }

        $this->wpdb->insert($table, [
            'student_id'    => $studentId,
            'quest_scope'   => $scope,
            'period_key'    => $periodKey,
            'quest_key'     => $questKey,
            'target_count'  => $target,
            'current_count' => 1,
            'reward_xp'     => $rewardXp,
            'status'        => 'active',
        ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function fetchSavedQuests(int $studentId, string $today, string $weekKey): array
    {
        if ($studentId <= 0 || !$this->tableExists()) {
            return [];
        }
        $table = $this->wpdb->prefix . 'cnm_quests';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$table}
             WHERE student_id = %d
               AND ((quest_scope = 'daily' AND period_key = %s) OR (quest_scope = 'weekly' AND period_key = %s))",
            $studentId,
            $today,
            $weekKey
        ), ARRAY_A) ?: [];

        $map = [];
        foreach ($rows as $r) {
            $map[$r['quest_scope'] . ':' . $r['quest_key']] = $r;
        }
        return $map;
    }

    protected function tableExists(): bool
    {
        $table = $this->wpdb->prefix . 'cnm_quests';
        return $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }
}
