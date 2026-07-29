<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\XPPolicyInterface;

/**
 * XP Policy for the Mission Launch commitment ritual.
 */
class MissionLaunchXPPolicy implements XPPolicyInterface {
    protected int $baseXp = 10;
    protected int $dailyLimit = 1;
    protected int $cooldown = 86400; // 24 hours
    protected int $streakBonus = 5;

    /**
     * Constructor with configurability.
     */
    public function __construct(array $config = []) {
        if (isset($config['base_xp'])) $this->baseXp = (int) $config['base_xp'];
        if (isset($config['daily_limit'])) $this->dailyLimit = (int) $config['daily_limit'];
        if (isset($config['cooldown'])) $this->cooldown = (int) $config['cooldown'];
        if (isset($config['streak_bonus'])) $this->streakBonus = (int) $config['streak_bonus'];
    }

    /**
     * Calculate XP for Mission Launch.
     *
     * @param array $data
     * @return int
     */
    public function calculateXP(array $data): int {
        $xp = $this->baseXp;

        // Apply streak bonus if positive streak is active
        $streak = (int) ($data['streak'] ?? 0);
        if ($streak > 0) {
            $xp += $this->streakBonus;
        }

        return $xp;
    }
}
