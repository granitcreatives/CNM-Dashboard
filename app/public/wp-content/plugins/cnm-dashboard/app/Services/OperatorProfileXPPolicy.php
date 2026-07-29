<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\XPPolicyInterface;

/**
 * OperatorProfileXPPolicy handles calculation of XP for Operator Profile actions.
 */
class OperatorProfileXPPolicy implements XPPolicyInterface {
    protected int $baseXp = 5;
    protected int $streakBonus = 5;
    protected int $completionBonus = 10;

    public function __construct(array $config = []) {
        if (isset($config['base_xp'])) $this->baseXp = (int) $config['base_xp'];
        if (isset($config['streak_bonus'])) $this->streakBonus = (int) $config['streak_bonus'];
        if (isset($config['completion_bonus'])) $this->completionBonus = (int) $config['completion_bonus'];
    }

    public function calculateXP(array $data): int {
        $xp = $this->baseXp;
        if (!empty($data['streak_active'])) {
            $xp += $this->streakBonus;
        }
        if (!empty($data['completed_fully'])) {
            $xp += $this->completionBonus;
        }
        return $xp;
    }
}
