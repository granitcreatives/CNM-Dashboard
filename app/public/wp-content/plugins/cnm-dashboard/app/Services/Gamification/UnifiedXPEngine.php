<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Gamification;

use CNM\Dashboard\Services\XPService;

/**
 * Unified Server-Side XP Economy, Anti-Farming, Leveling & Balanced Momentum Engine.
 *
 * Architectural Guarantees:
 * - Zero client-trusted XP amounts; every reward is verified server-side.
 * - Preserves Video Playback Invariance (lesson XP requires >=75% watch AND submitted concept check).
 * - Atomic idempotent awards via XPService::awardXP() and clean undo via XPService::reverseTransaction().
 * - Healthy daily soft-cap curve (>1200 base XP = 50% taper; >1800 = 25% taper) prevents burnout/farming.
 * - 14-Day Balanced XP Momentum caps any single pillar at 35% of the 7,000 XP benchmark so Projected Rank
 *   rewards authentic balanced study across Learn, Practice, Focus/Plan, and Bug Resolution/Mocks.
 */
class UnifiedXPEngine
{
    public const MOMENTUM_BENCHMARK_14D = 7000;
    public const PILLAR_MAX_SHARE = 0.35; // Max 2,450 XP from any single pillar
    public const DAILY_SOFT_CAP_1 = 1200;
    public const DAILY_SOFT_CAP_2 = 1800;

    protected \wpdb $wpdb;
    protected XPService $xpService;

    /**
     * Authoritative action policy matrix.
     *
     * @var array<string, array<string, mixed>>
     */
    public const ACTION_POLICIES = [
        'lesson_complete'       => ['base' => 80,  'bonus_max' => 30,  'pillar' => 'learn',      'daily_cap' => 6,  'weekly_cap' => 42, 'reversible' => false, 'sfx' => 'quest_clear'],
        'chapter_mastered'      => ['base' => 150, 'bonus_max' => 0,   'pillar' => 'learn',      'daily_cap' => 10, 'weekly_cap' => 50, 'reversible' => false, 'sfx' => 'level_up'],
        'revisit_cleared'       => ['base' => 60,  'bonus_max' => 0,   'pillar' => 'learn',      'daily_cap' => 5,  'weekly_cap' => 35, 'reversible' => false, 'sfx' => 'xp_tick'],
        'focus_block'           => ['base' => 100, 'bonus_max' => 25,  'pillar' => 'focus_plan', 'daily_cap' => 6,  'weekly_cap' => 42, 'reversible' => false, 'sfx' => 'focus_complete'],
        'daily_mission'         => ['base' => 75,  'bonus_max' => 0,   'pillar' => 'focus_plan', 'daily_cap' => 3,  'weekly_cap' => 21, 'reversible' => true,  'sfx' => 'quest_clear'],
        'daily_missions_sweep'  => ['base' => 200, 'bonus_max' => 0,   'pillar' => 'focus_plan', 'daily_cap' => 1,  'weekly_cap' => 7,  'reversible' => true,  'sfx' => 'level_up'],
        'practice_drill'        => ['base' => 60,  'bonus_max' => 40,  'pillar' => 'practice',   'daily_cap' => 6,  'weekly_cap' => 42, 'reversible' => false, 'sfx' => 'xp_tick'],
        'redemption_duel'       => ['base' => 100, 'bonus_max' => 0,   'pillar' => 'practice',   'daily_cap' => 5,  'weekly_cap' => 35, 'reversible' => false, 'sfx' => 'bug_squash'],
        'bug_opened'            => ['base' => 20,  'bonus_max' => 0,   'pillar' => 'bugs_mocks', 'daily_cap' => 5,  'weekly_cap' => 35, 'reversible' => true,  'sfx' => 'xp_tick'],
        'bug_squashed'          => ['base' => 90,  'bonus_max' => 20,  'pillar' => 'bugs_mocks', 'daily_cap' => 5,  'weekly_cap' => 35, 'reversible' => true,  'sfx' => 'bug_squash'],
        'mock_exam_full'        => ['base' => 300, 'bonus_max' => 100, 'pillar' => 'bugs_mocks', 'daily_cap' => 1,  'weekly_cap' => 4,  'reversible' => false, 'sfx' => 'level_up'],
        'mock_autopsy'          => ['base' => 150, 'bonus_max' => 0,   'pillar' => 'bugs_mocks', 'daily_cap' => 2,  'weekly_cap' => 2,  'reversible' => false, 'sfx' => 'quest_clear'],
        'weekly_plan'           => ['base' => 120, 'bonus_max' => 0,   'pillar' => 'focus_plan', 'daily_cap' => 1,  'weekly_cap' => 1,  'reversible' => false, 'sfx' => 'quest_clear'],
        'weekly_review'         => ['base' => 120, 'bonus_max' => 0,   'pillar' => 'focus_plan', 'daily_cap' => 1,  'weekly_cap' => 1,  'reversible' => false, 'sfx' => 'quest_clear'],
        'strategy_session'      => ['base' => 150, 'bonus_max' => 0,   'pillar' => 'focus_plan', 'daily_cap' => 1,  'weekly_cap' => 2,  'reversible' => false, 'sfx' => 'quest_clear'],
        'mvd_shield'            => ['base' => 50,  'bonus_max' => 0,   'pillar' => 'focus_plan', 'daily_cap' => 1,  'weekly_cap' => 7,  'reversible' => true,  'sfx' => 'streak_shield'],
        'bio_reset'             => ['base' => 25,  'bonus_max' => 0,   'pillar' => 'focus_plan', 'daily_cap' => 2,  'weekly_cap' => 14, 'reversible' => false, 'sfx' => 'xp_tick'],
        'win_or_reframe'        => ['base' => 20,  'bonus_max' => 0,   'pillar' => 'bugs_mocks', 'daily_cap' => 4,  'weekly_cap' => 28, 'reversible' => true,  'sfx' => 'xp_tick'],
        'doubt_resolved'        => ['base' => 15,  'bonus_max' => 0,   'pillar' => 'learn',      'daily_cap' => 2,  'weekly_cap' => 14, 'reversible' => false, 'sfx' => 'xp_tick'],
        'streak_milestone'      => ['base' => 150, 'bonus_max' => 850, 'pillar' => 'focus_plan', 'daily_cap' => 1,  'weekly_cap' => 2,  'reversible' => false, 'sfx' => 'level_up'],
    ];

    public function __construct(?\wpdb $wpdb = null, ?XPService $xpService = null)
    {
        if ($wpdb === null) {
            global $wpdb;
        }
        $this->wpdb = $wpdb;
        $this->xpService = $xpService ?? new XPService();
    }

    /**
     * Progressive level breakdown: XP needed for Level L -> L+1 is 250 + (L - 1) * 50.
     *
     * @return array<string, mixed>
     */
    public static function computeLevelProfile(int $totalXp): array
    {
        $xp = max(0, $totalXp);
        $level = 1;
        $remaining = $xp;

        while (true) {
            $needed = 250 + (($level - 1) * 50);
            if ($remaining < $needed || $level >= 100) {
                $progressPct = $needed > 0 ? round(min(100, ($remaining / $needed) * 100), 1) : 100.0;
                return [
                    'total_xp'            => $xp,
                    'level'               => $level,
                    'current_level'       => $level,
                    'rank_title'          => self::getRankTitle($level),
                    'xp_in_level'         => $remaining,
                    'xp_needed_for_level' => $needed,
                    'xp_to_next_level'    => max(0, $needed - $remaining),
                    'level_progress_pct'  => $progressPct,
                ];
            }
            $remaining -= $needed;
            $level++;
        }
    }

    public static function getRankTitle(int $level): string
    {
        if ($level >= 40) return 'Grandmaster';
        if ($level >= 25) return 'AIR Architect';
        if ($level >= 15) return 'Tactician';
        if ($level >= 10) return 'Contender';
        if ($level >= 5)  return 'Challenger';
        return 'Cadet';
    }

    /**
     * Compute streak multiplier capped at 1.5x for league fairness.
     *
     * @return array{multiplier: float, label: string}
     */
    public static function getStreakMultiplier(int $streakDays): array
    {
        if ($streakDays >= 30) return ['multiplier' => 1.50, 'label' => '1.5x'];
        if ($streakDays >= 14) return ['multiplier' => 1.40, 'label' => '1.4x'];
        if ($streakDays >= 7)  return ['multiplier' => 1.25, 'label' => '1.25x'];
        if ($streakDays >= 3)  return ['multiplier' => 1.15, 'label' => '1.15x'];
        return ['multiplier' => 1.00, 'label' => '1.0x'];
    }

    /**
     * Record a verified study action and award XP idempotently.
     *
     * @param int                  $studentId
     * @param string               $actionType Key from ACTION_POLICIES
     * @param string               $sourceId   Deterministic idempotency token
     * @param array<string, mixed> $context    Server-verified evidence fields
     * @return array<string, mixed>
     */
    public function recordAction(int $studentId, string $actionType, string $sourceId, array $context = []): array
    {
        $actionKey = sanitize_key($actionType);
        $cleanSourceId = trim($sourceId);

        if ($studentId <= 0 || $cleanSourceId === '' || !isset(self::ACTION_POLICIES[$actionKey])) {
            return ['awarded' => false, 'xp_awarded' => 0, 'reason' => 'invalid_action'];
        }

        $policy = self::ACTION_POLICIES[$actionKey];

        // 1. Server-side anti-farming verification gate
        $gate = $this->verifyActionEvidence($actionKey, $context);
        if (!$gate['ok']) {
            return ['awarded' => false, 'xp_awarded' => 0, 'reason' => $gate['reason']];
        }

        // 2. Daily & Weekly cap checks
        if ($this->countRecentActions($studentId, $actionKey, 1) >= (int) $policy['daily_cap']) {
            return ['awarded' => false, 'xp_awarded' => 0, 'reason' => 'daily_cap_reached'];
        }
        if ($this->countRecentActions($studentId, $actionKey, 7) >= (int) $policy['weekly_cap']) {
            return ['awarded' => false, 'xp_awarded' => 0, 'reason' => 'weekly_cap_reached'];
        }

        // 3. Compute base + verified bonus
        $baseXp = (int) $policy['base'] + (int) ($gate['bonus'] ?? 0);
        if ($actionKey === 'streak_milestone' && isset($context['milestone_days'])) {
            $mDays = (int) $context['milestone_days'];
            $baseXp = match (true) {
                $mDays >= 100 => 1000,
                $mDays >= 60  => 600,
                $mDays >= 30  => 400,
                $mDays >= 14  => 250,
                $mDays >= 7   => 150,
                default       => 100,
            };
        }

        // 4. Streak multiplier (skip multiplying streak milestones themselves)
        $streakDays = $this->getStudentStreakDays($studentId);
        $multData = ($actionKey === 'streak_milestone')
            ? ['multiplier' => 1.0, 'label' => '1.0x']
            : self::getStreakMultiplier($streakDays);
        $rawAward = (int) round($baseXp * $multData['multiplier']);

        // 5. Healthy Anti-Burnout Daily Soft-Cap Curve
        $todayXp = $this->getTodayEarnedXp($studentId);
        $taperNote = '';
        if ($todayXp >= self::DAILY_SOFT_CAP_2) {
            $rawAward = max(5, (int) round($rawAward * 0.25));
            $taperNote = 'Great work today — protect your sleep for memory consolidation.';
        } elseif ($todayXp >= self::DAILY_SOFT_CAP_1) {
            $rawAward = max(10, (int) round($rawAward * 0.50));
            $taperNote = 'Strong effort today — consider winding down soon to lock in recall.';
        }

        $beforeTotal = $this->xpService->getTotalXP($studentId);
        $beforeProfile = self::computeLevelProfile($beforeTotal);

        // 6. Atomic idempotent award via XPService
        $awarded = $this->xpService->awardXP($studentId, $rawAward, $actionKey, $cleanSourceId);
        if (!$awarded) {
            return [
                'awarded'    => false,
                'xp_awarded' => 0,
                'reason'     => 'duplicate_source',
                'total_xp'   => $beforeTotal,
                'level'      => $beforeProfile['level'],
            ];
        }

        $afterTotal = $this->xpService->getTotalXP($studentId);
        $afterProfile = self::computeLevelProfile($afterTotal);
        $leveledUp = ($afterProfile['level'] > $beforeProfile['level']);

        // 7. Notify Leaderboard, Quests, and Badges safely (zero hard coupling failures)
        $focusMins = ($actionKey === 'focus_block')
            ? max(0, (int) round(((int) ($context['duration_seconds'] ?? 0)) / 60))
            : 0;
        $bugDelta = ($actionKey === 'bug_squashed') ? 1 : 0;

        if (class_exists(LeaderboardService::class)) {
            try {
                (new LeaderboardService($this->wpdb))->recordActivity($studentId, $rawAward, $focusMins, $bugDelta, $streakDays);
            } catch (\Throwable $e) {
                // Non-fatal to primary XP ledger
            }
        }
        if (class_exists(QuestService::class)) {
            try {
                (new QuestService($this->wpdb))->recordActionProgress($studentId, $actionKey);
            } catch (\Throwable $e) {
                // Non-fatal
            }
        }
        $newBadges = [];
        if (class_exists(BadgeService::class)) {
            try {
                $newBadges = (new BadgeService($this->wpdb))->evaluateForStudent($studentId, $afterTotal, $streakDays);
            } catch (\Throwable $e) {
                $newBadges = [];
            }
        }

        $momentum = $this->computeBalancedMomentum($studentId);

        return [
            'awarded'           => true,
            'action_type'       => $actionKey,
            'xp_awarded'        => $rawAward,
            'multiplier_label'  => $multData['label'],
            'total_xp'          => $afterTotal,
            'level'             => $afterProfile['level'],
            'rank_title'        => $afterProfile['rank_title'],
            'leveled_up'        => $leveledUp,
            'level_profile'     => $afterProfile,
            'xp_momentum_score' => $momentum['xp_momentum_score'],
            'marks_reclaimed'   => $momentum['marks_reclaimed'],
            'sfx_cue'           => $leveledUp ? 'level_up' : (string) $policy['sfx'],
            'new_badges'        => $newBadges,
            'taper_note'        => $taperNote,
        ];
    }

    /**
     * Cleanly reverse a reversible XP action when a student unchecks a task or reopens a squashed bug.
     *
     * @return array<string, mixed>
     */
    public function reverseAction(int $studentId, string $actionType, string $sourceId, string $reason = 'Action undone'): array
    {
        $actionKey = sanitize_key($actionType);
        if (!isset(self::ACTION_POLICIES[$actionKey]) || empty(self::ACTION_POLICIES[$actionKey]['reversible'])) {
            return ['reversed' => false, 'reason' => 'not_reversible'];
        }

        $res = $this->xpService->reverseTransaction($studentId, $actionKey, trim($sourceId), $reason);
        if (!empty($res['reversed']) && empty($res['already_reversed']) && class_exists(LeaderboardService::class)) {
            try {
                $deductXp = abs((int) ($res['reversed_amount'] ?? $res['xp_amount'] ?? 0));
                $bugDec = ($actionKey === 'bug_squashed') ? -1 : 0;
                (new LeaderboardService($this->wpdb))->recordActivity($studentId, -$deductXp, 0, $bugDec, $this->getStudentStreakDays($studentId));
            } catch (\Throwable $e) {
                // Non-fatal
            }
        }
        return $res;
    }

    /**
     * Enforce per-action anti-farming verification criteria.
     *
     * @return array{ok: bool, bonus?: int, reason?: string}
     */
    protected function verifyActionEvidence(string $actionKey, array $ctx): array
    {
        switch ($actionKey) {
            case 'lesson_complete':
                // Video Playback Invariance: require >=75% watched AND concept check submission
                $coverage = (float) ($ctx['watch_coverage_pct'] ?? 0);
                $checkSubmitted = !empty($ctx['concept_check_submitted']);
                if ($coverage < 75.0 || !$checkSubmitted) {
                    return ['ok' => false, 'reason' => 'requires_watch_and_concept_check'];
                }
                $bonus = (!empty($ctx['first_try_perfect'])) ? 30 : 0;
                return ['ok' => true, 'bonus' => $bonus];

            case 'focus_block':
                $dur = (int) ($ctx['duration_seconds'] ?? 0);
                $planned = (int) ($ctx['planned_duration_seconds'] ?? $dur);
                $pct = $planned > 0 ? (($dur / $planned) * 100.0) : 100.0;
                if ($dur < 1500 || $pct < 85.0) {
                    return ['ok' => false, 'reason' => 'focus_block_too_short'];
                }
                $perfect = ((int) ($ctx['distraction_count'] ?? 0) === 0
                    && (int) ($ctx['tab_switch_count'] ?? 0) === 0
                    && (int) ($ctx['window_blur_count'] ?? 0) === 0
                    && (int) ($ctx['pause_count'] ?? 0) <= 3);
                return ['ok' => true, 'bonus' => $perfect ? 25 : 0];

            case 'daily_mission':
                $title = trim((string) ($ctx['title'] ?? ''));
                if ($title !== '' && strlen($title) < 5) {
                    return ['ok' => false, 'reason' => 'mission_title_too_short'];
                }
                return ['ok' => true, 'bonus' => 0];

            case 'practice_drill':
                $qCount = (int) ($ctx['total_questions'] ?? 0);
                $acc = (float) ($ctx['accuracy_pct'] ?? 0);
                if ($qCount < 5 || $acc < 50.0) {
                    return ['ok' => false, 'reason' => 'drill_threshold_not_met'];
                }
                $bonus = 0;
                if (!empty($ctx['independent_solve'])) $bonus += 15;
                if (!empty($ctx['within_speed_benchmark'])) $bonus += 25;
                return ['ok' => true, 'bonus' => $bonus];

            case 'bug_opened':
                $notes = trim((string) ($ctx['notes'] ?? ''));
                $words = $notes === '' ? 0 : count(preg_split('/\s+/', $notes) ?: []);
                if ($words < 10) {
                    return ['ok' => false, 'reason' => 'bug_notes_too_brief'];
                }
                return ['ok' => true, 'bonus' => 0];

            case 'bug_squashed':
                $ageHours = (float) ($ctx['age_hours'] ?? 0);
                $reassessPass = !empty($ctx['linked_reassessment_passed']);
                if ($ageHours < 24.0 && !$reassessPass) {
                    return ['ok' => false, 'reason' => 'cooldown_or_reassessment_required'];
                }
                $bonus = !empty($ctx['zero_repeat_bonus']) ? 20 : 0;
                return ['ok' => true, 'bonus' => $bonus];

            case 'mock_exam_full':
                $attemptedPct = (float) ($ctx['attempted_pct'] ?? 100.0);
                if ($attemptedPct < 60.0) {
                    return ['ok' => false, 'reason' => 'mock_attempt_coverage_low'];
                }
                $bonus = !empty($ctx['within_time_limit']) ? 100 : 0;
                return ['ok' => true, 'bonus' => $bonus];

            case 'bio_reset':
                $elapsed = (int) ($ctx['elapsed_seconds'] ?? 0);
                if ($elapsed < 90) {
                    return ['ok' => false, 'reason' => 'reset_duration_under_90s'];
                }
                return ['ok' => true, 'bonus' => 0];

            case 'win_or_reframe':
                $text = trim((string) ($ctx['text'] ?? ''));
                $words = $text === '' ? 0 : count(preg_split('/\s+/', $text) ?: []);
                if ($words < 10) {
                    return ['ok' => false, 'reason' => 'entry_under_10_words'];
                }
                return ['ok' => true, 'bonus' => 0];

            case 'weekly_review':
                $text = trim((string) ($ctx['text'] ?? ''));
                $words = $text === '' ? 0 : count(preg_split('/\s+/', $text) ?: []);
                if ($words < 15) {
                    return ['ok' => false, 'reason' => 'review_under_15_words'];
                }
                return ['ok' => true, 'bonus' => 0];

            default:
                return ['ok' => true, 'bonus' => 0];
        }
    }

    /**
     * Compute 14-day Balanced XP Momentum (0..100) with 35% per-pillar diversity cap.
     * Strictly read-only.
     *
     * @return array<string, mixed>
     */
    public function computeBalancedMomentum(int $studentId): array
    {
        $pillars = [
            'learn'      => 0,
            'practice'   => 0,
            'focus_plan' => 0,
            'bugs_mocks' => 0,
        ];
        $bugsSquashed = 0;
        $redemptionsWon = 0;

        $table = $this->wpdb->prefix . 'cnm_xp_transactions';
        $exists = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table));

        if ($studentId > 0 && $exists === $table) {
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT source_type, SUM(xp_amount) AS xp_sum, COUNT(*) AS cnt
                 FROM {$table}
                 WHERE student_id = %d
                   AND earned_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
                   AND (is_reversed IS NULL OR is_reversed = 0)
                   AND xp_amount > 0
                 GROUP BY source_type",
                $studentId
            ), ARRAY_A) ?: [];

            foreach ($rows as $row) {
                $src = strtolower((string) ($row['source_type'] ?? ''));
                $xp = max(0, (int) ($row['xp_sum'] ?? 0));
                $cnt = max(0, (int) ($row['cnt'] ?? 0));

                if ($src === 'bug_squashed') {
                    $bugsSquashed += $cnt;
                } elseif ($src === 'redemption_duel') {
                    $redemptionsWon += $cnt;
                }

                $pillar = $this->mapSourceToPillar($src);
                if (isset($pillars[$pillar])) {
                    $pillars[$pillar] += $xp;
                }
            }
        }

        $maxPerPillar = (int) round(self::MOMENTUM_BENCHMARK_14D * self::PILLAR_MAX_SHARE);
        $cappedTotal = 0;
        $rawTotal = 0;
        $pillarPct = [];

        foreach ($pillars as $key => $val) {
            $rawTotal += $val;
            $capped = min($maxPerPillar, $val);
            $cappedTotal += $capped;
            $pillarPct[$key] = [
                'raw_xp'    => $val,
                'capped_xp' => $capped,
                'cap_limit' => $maxPerPillar,
                'fill_pct'  => $maxPerPillar > 0 ? min(100, (int) round(($capped / $maxPerPillar) * 100)) : 0,
            ];
        }

        $momentumScore = min(100, (int) round(($cappedTotal / self::MOMENTUM_BENCHMARK_14D) * 100));
        $marksReclaimed = min(120, ($bugsSquashed * 4) + ($redemptionsWon * 2));
        $estimatedSpotsLift = (int) round($momentumScore * 6.5);

        return [
            'xp_momentum_score'         => $momentumScore,
            'raw_14d_xp'                => $rawTotal,
            'capped_14d_xp'             => $cappedTotal,
            'benchmark_14d_xp'          => self::MOMENTUM_BENCHMARK_14D,
            'pillars'                   => $pillarPct,
            'bugs_squashed_14d'         => $bugsSquashed,
            'redemptions_won_14d'       => $redemptionsWon,
            'marks_reclaimed'           => $marksReclaimed,
            'estimated_rank_lift_spots' => $estimatedSpotsLift,
        ];
    }

    /**
     * Compute 0-99 Subject Power OVR cards (Physics, Chemistry, Mathematics/Biology).
     * Strictly read-only.
     *
     * @return array<int, array<string, mixed>>
     */
    public function computeSubjectPower(int $studentId, bool $isNeet = false): array
    {
        $subjects = $isNeet
            ? ['physics' => 'Physics', 'chemistry' => 'Chemistry', 'biology' => 'Biology']
            : ['physics' => 'Physics', 'chemistry' => 'Chemistry', 'mathematics' => 'Mathematics'];

        $momentum = $this->computeBalancedMomentum($studentId);
        $xpBoostIdx = (int) $momentum['xp_momentum_score'];
        $p = $this->wpdb->prefix;

        $testAvg = 0.0;
        $scoresTable = $p . 'cnm_test_scores';
        if ($studentId > 0 && $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $scoresTable)) === $scoresTable) {
            $val = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT AVG(score_percentage) FROM {$scoresTable} WHERE student_id = %d",
                $studentId
            ));
            if (is_numeric($val)) {
                $testAvg = max(0.0, min(100.0, (float) $val));
            }
        }

        $cards = [];
        $idx = 0;
        foreach ($subjects as $slug => $label) {
            // Pull subject focus minutes over trailing 30d if available
            $focusMins = 0;
            $focusTable = $p . 'cnm_focus_sessions';
            if ($studentId > 0 && $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $focusTable)) === $focusTable) {
                $fSec = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT COALESCE(SUM(duration_seconds), 0) FROM {$focusTable}
                     WHERE student_id = %d AND LOWER(COALESCE(subject_label, '')) LIKE %s
                       AND completed_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
                    $studentId,
                    '%' . $this->wpdb->esc_like(substr($slug, 0, 4)) . '%'
                ));
                $focusMins = (int) round($fSec / 60);
            }
            $focusIdx = min(100, (int) round(($focusMins / 600) * 100));
            $baseOvr = (int) round((0.45 * ($testAvg > 0 ? $testAvg : 40)) + (0.30 * $focusIdx) + (0.25 * $xpBoostIdx));
            $ovr = max(25, min(99, $baseOvr));
            $cards[] = [
                'slug'          => $slug,
                'name'          => $label,
                'ovr'           => $ovr,
                'focus_minutes' => $focusMins,
            ];
            $idx++;
        }

        return $cards;
    }

    /**
     * Build strictly read-only telemetry datasets for Gamified Mode SVG charts & graphs.
     *
     * Guaranteed ZERO database writes on GET. Uses exact canonical columns on
     * `wp_cnm_xp_transactions` and `wp_cnm_focus_sessions`.
     *
     * @param int  $studentId
     * @param bool $isNeet
     * @return array<string, mixed>
     */
    public function getVisualTelemetry(int $studentId, bool $isNeet = false): array
    {
        $momentum = $this->computeBalancedMomentum($studentId);
        $subjectPower = $this->computeSubjectPower($studentId, $isNeet);
        $pillars = is_array($momentum['pillars'] ?? null) ? $momentum['pillars'] : [];

        $todayYmd = function_exists('current_time') ? (string) current_time('Y-m-d') : gmdate('Y-m-d');
        $todayTs = strtotime($todayYmd . ' 12:00:00 UTC');
        if ($todayTs === false) {
            $todayTs = time();
        }
        $queryStartDate = gmdate('Y-m-d 00:00:00', $todayTs - (56 * 86400));

        $xpByDate = [];
        $focusMinsByDate = [];

        if ($studentId > 0) {
            $p = $this->wpdb->prefix;
            $xpTable = $p . 'cnm_xp_transactions';
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $xpTable)) === $xpTable) {
                $xpRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT DATE(earned_at) AS day_key, COALESCE(SUM(xp_amount), 0) AS xp_sum
                     FROM {$xpTable}
                     WHERE student_id = %d
                       AND earned_at >= %s
                       AND (is_reversed IS NULL OR is_reversed = 0)
                       AND xp_amount > 0
                     GROUP BY DATE(earned_at)",
                    $studentId,
                    $queryStartDate
                ), ARRAY_A) ?: [];

                foreach ($xpRows as $row) {
                    $dk = (string) ($row['day_key'] ?? '');
                    if ($dk !== '') {
                        $xpByDate[$dk] = max(0, (int) ($row['xp_sum'] ?? 0));
                    }
                }
            }

            $focusTable = $p . 'cnm_focus_sessions';
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $focusTable)) === $focusTable) {
                $focusRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT DATE(completed_at) AS day_key, COALESCE(SUM(duration_seconds), 0) AS sec_sum
                     FROM {$focusTable}
                     WHERE student_id = %d
                       AND completed_at IS NOT NULL
                       AND completed_at >= %s
                       AND duration_seconds > 0
                     GROUP BY DATE(completed_at)",
                    $studentId,
                    $queryStartDate
                ), ARRAY_A) ?: [];

                foreach ($focusRows as $row) {
                    $dk = (string) ($row['day_key'] ?? '');
                    if ($dk !== '') {
                        $focusMinsByDate[$dk] = max(0, (int) round(((int) ($row['sec_sum'] ?? 0)) / 60));
                    }
                }
            }
        }

        $dailyXp14d = [];
        $dailyXp7d = [];
        $dailyFocus7d = [];
        $heatmap56d = [];

        for ($i = 55; $i >= 0; $i--) {
            $ts = $todayTs - ($i * 86400);
            $dateKey = gmdate('Y-m-d', $ts);
            $xp = (int) ($xpByDate[$dateKey] ?? 0);
            $mins = (int) ($focusMinsByDate[$dateKey] ?? 0);

            $intensityScore = $xp + ($mins * 3);
            if ($xp <= 0 && $mins <= 0) {
                $level = 0;
            } elseif ($intensityScore >= 450 || $xp >= 400 || $mins >= 120) {
                $level = 4;
            } elseif ($intensityScore >= 240 || $xp >= 200 || $mins >= 60) {
                $level = 3;
            } elseif ($intensityScore >= 100 || $xp >= 80 || $mins >= 25) {
                $level = 2;
            } else {
                $level = 1;
            }

            $heatmap56d[] = [
                'date'  => $dateKey,
                'level' => $level,
                'xp'    => $xp,
                'mins'  => $mins,
            ];

            if ($i < 14) {
                $dailyXp14d[] = [
                    'label' => gmdate('M j', $ts),
                    'date'  => $dateKey,
                    'value' => $xp,
                ];
            }

            if ($i < 7) {
                $dayLabel = gmdate('D', $ts);
                $dailyXp7d[] = [
                    'label' => $dayLabel,
                    'date'  => $dateKey,
                    'value' => $xp,
                ];
                $dailyFocus7d[] = [
                    'label' => $dayLabel,
                    'date'  => $dateKey,
                    'value' => $mins,
                ];
            }
        }

        $learnFill = max(0, min(100, (int) ($pillars['learn']['fill_pct'] ?? 0)));
        $practiceFill = max(0, min(100, (int) ($pillars['practice']['fill_pct'] ?? 0)));
        $focusFill = max(0, min(100, (int) ($pillars['focus_plan']['fill_pct'] ?? 0)));
        $bugsFill = max(0, min(100, (int) ($pillars['bugs_mocks']['fill_pct'] ?? 0)));

        $pillarRadar = [
            ['label' => 'Learn',        'value' => $learnFill,    'target' => 85],
            ['label' => 'Practice',     'value' => $practiceFill, 'target' => 85],
            ['label' => 'Focus & Plan', 'value' => $focusFill,    'target' => 85],
            ['label' => 'Bugs & Mocks', 'value' => $bugsFill,     'target' => 85],
        ];

        $pillarDonut = [
            ['label' => 'Learn',        'value' => max(0, (int) ($pillars['learn']['raw_xp'] ?? 0)),      'color' => '#38BDF8'],
            ['label' => 'Practice',     'value' => max(0, (int) ($pillars['practice']['raw_xp'] ?? 0)),   'color' => '#34D399'],
            ['label' => 'Focus & Plan', 'value' => max(0, (int) ($pillars['focus_plan']['raw_xp'] ?? 0)), 'color' => '#F2B84B'],
            ['label' => 'Bugs & Mocks', 'value' => max(0, (int) ($pillars['bugs_mocks']['raw_xp'] ?? 0)), 'color' => '#A78BFA'],
        ];

        return [
            'daily_xp_14d'      => $dailyXp14d,
            'daily_focus_7d'    => $dailyFocus7d,
            'daily_xp_7d'       => $dailyXp7d,
            'pillar_radar'      => $pillarRadar,
            'pillar_donut'      => $pillarDonut,
            'pillar_scores'     => $pillars,
            'heatmap_56d'       => $heatmap56d,
            'subject_power'     => $subjectPower,
            'xp_momentum_score' => (int) ($momentum['xp_momentum_score'] ?? 0),
            'marks_reclaimed'   => (int) ($momentum['marks_reclaimed'] ?? 0),
            'total_14d_xp'      => (int) ($momentum['raw_14d_xp'] ?? 0),
        ];
    }

    /**
     * Read bug squash ratio from canonical REWIRE learning_ledger (read-only).
     *
     * @return array{total: int, squashed: int, ratio: float}
     */
    public function getBugSquashStats(int $studentId): array
    {
        if ($studentId <= 0) {
            return ['total' => 0, 'squashed' => 0, 'ratio' => 0.0];
        }
        $table = $this->wpdb->prefix . 'cnm_universal_tool_states';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return ['total' => 0, 'squashed' => 0, 'ratio' => 0.0];
        }
        $raw = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT data FROM {$table} WHERE student_id = %d AND tool_type IN ('rewire_logs', 'rewire_workspace') ORDER BY updated_at DESC LIMIT 1",
            $studentId
        ));
        if (!is_string($raw) || $raw === '') {
            return ['total' => 0, 'squashed' => 0, 'ratio' => 0.0];
        }
        $decoded = json_decode($raw, true);
        $ledger = is_array($decoded['learning_ledger'] ?? null) ? $decoded['learning_ledger'] : [];
        $total = count($ledger);
        $squashed = 0;
        foreach ($ledger as $entry) {
            if (is_array($entry) && (($entry['status'] ?? '') === 'reviewed' || ($entry['status'] ?? '') === 'squashed')) {
                $squashed++;
            }
        }
        return [
            'total'    => $total,
            'squashed' => $squashed,
            'ratio'    => $total > 0 ? round($squashed / $total, 3) : 0.0,
        ];
    }

    protected function mapSourceToPillar(string $sourceType): string
    {
        if (isset(self::ACTION_POLICIES[$sourceType]['pillar'])) {
            return (string) self::ACTION_POLICIES[$sourceType]['pillar'];
        }
        if (str_contains($sourceType, 'lesson') || str_contains($sourceType, 'concept') || str_contains($sourceType, 'reconnect')) {
            return 'learn';
        }
        if (str_contains($sourceType, 'drill') || str_contains($sourceType, 'reinforce') || str_contains($sourceType, 'practice')) {
            return 'practice';
        }
        if (str_contains($sourceType, 'bug') || str_contains($sourceType, 'test') || str_contains($sourceType, 'mock') || str_contains($sourceType, 'weakness')) {
            return 'bugs_mocks';
        }
        return 'focus_plan';
    }

    protected function countRecentActions(int $studentId, string $sourceType, int $days): int
    {
        $table = $this->wpdb->prefix . 'cnm_xp_transactions';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return 0;
        }
        $interval = max(1, $days);
        return (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$table}
             WHERE student_id = %d AND source_type = %s
               AND earned_at >= DATE_SUB(NOW(), INTERVAL %d DAY)
               AND (is_reversed IS NULL OR is_reversed = 0)
               AND xp_amount > 0",
            $studentId,
            $sourceType,
            $interval
        ));
    }

    protected function getTodayEarnedXp(int $studentId): int
    {
        $table = $this->wpdb->prefix . 'cnm_xp_transactions';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return 0;
        }
        $today = current_time('Y-m-d');
        return max(0, (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COALESCE(SUM(xp_amount), 0) FROM {$table}
             WHERE student_id = %d AND DATE(earned_at) = %s
               AND (is_reversed IS NULL OR is_reversed = 0)
               AND xp_amount > 0",
            $studentId,
            $today
        )));
    }

    protected function getStudentStreakDays(int $studentId): int
    {
        $table = $this->wpdb->prefix . 'cnm_streaks';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return 0;
        }
        return max(0, (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT current_streak FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        )));
    }
}
