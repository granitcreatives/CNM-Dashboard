<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\XPPolicyInterface;

/**
 * XP Policy for the Bug Tracker behavioral correction tool.
 */
class BugTrackerXPPolicy implements XPPolicyInterface {
    protected int $baseXp = 15;
    protected int $dailyLimit = 1;
    protected int $repeatBugPenalty = 5;
    protected int $consistencyBonus = 5;

    /**
     * Constructor with configurability.
     */
    public function __construct(array $config = []) {
        if (isset($config['base_xp'])) $this->baseXp = (int) $config['base_xp'];
        if (isset($config['daily_limit'])) $this->dailyLimit = (int) $config['daily_limit'];
        if (isset($config['repeat_bug_penalty'])) $this->repeatBugPenalty = (int) $config['repeat_bug_penalty'];
        if (isset($config['consistency_bonus'])) $this->consistencyBonus = (int) $config['consistency_bonus'];
    }

    /**
     * Calculate XP for Bug Tracker.
     *
     * @param array $data
     * @return int
     */
    public function calculateXP(array $data): int {
        $xp = $this->baseXp;

        // Apply repeat bug penalty
        $isRepeat = (bool) ($data['is_repeat'] ?? false);
        if ($isRepeat) {
            $xp = max(0, $xp - $this->repeatBugPenalty);
        }

        // Apply consistency bonus if logged consecutively
        $consecutiveLogs = (int) ($data['consecutive_logs'] ?? 0);
        if ($consecutiveLogs > 0) {
            $xp += $this->consistencyBonus;
        }

        return $xp;
    }
}
