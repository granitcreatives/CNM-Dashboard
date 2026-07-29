<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\XPPolicyInterface;

/**
 * FocusBlockXPPolicy handles dynamic calculations of XP earned in Focus sessions.
 */
class FocusBlockXPPolicy implements XPPolicyInterface {
    protected int $minDuration = 1500; // 25 minutes
    protected float $minCompletion = 85.0; // 85%
    protected int $baseXp = 100;
    protected int $perfectSessionBonus = 25;
    protected int $maxPauseCount = 3;
    protected int $maxPauseDuration = 300; // 5 minutes

    /**
     * Constructor allowing configurable rules override.
     */
    public function __construct(array $config = []) {
        if (isset($config['min_duration'])) $this->minDuration = (int) $config['min_duration'];
        if (isset($config['min_completion'])) $this->minCompletion = (float) $config['min_completion'];
        if (isset($config['base_xp'])) $this->baseXp = (int) $config['base_xp'];
        if (isset($config['perfect_bonus'])) $this->perfectSessionBonus = (int) $config['perfect_bonus'];
        if (isset($config['max_pauses'])) $this->maxPauseCount = (int) $config['max_pauses'];
        if (isset($config['max_pause_duration'])) $this->maxPauseDuration = (int) $config['max_pause_duration'];
    }

    /**
     * Compute session XP based on the policy rules.
     *
     * @param array $data
     * @return int
     */
    public function calculateXP(array $data): int {
        $duration = (int) ($data['duration_seconds'] ?? 0);
        $planned = (int) ($data['planned_duration_seconds'] ?? $duration);
        $completionPct = $planned > 0 ? ($duration / $planned) * 100.0 : 100.0;
        $pauseCount = (int) ($data['pause_count'] ?? 0);
        $totalPauseDuration = (int) ($data['total_pause_duration'] ?? 0);
        $distractionCount = (int) ($data['distraction_count'] ?? 0);
        $tabSwitches = (int) ($data['tab_switch_count'] ?? 0);
        $windowBlurs = (int) ($data['window_blur_count'] ?? 0);

        // Fail criteria: too short or incomplete
        if ($duration < $this->minDuration || $completionPct < $this->minCompletion) {
            return 0;
        }

        // Award base
        $xp = $this->baseXp;

        // Perfect session criteria
        if ($distractionCount === 0 && $tabSwitches === 0 && $windowBlurs === 0 && $pauseCount <= $this->maxPauseCount && $totalPauseDuration <= $this->maxPauseDuration) {
            $xp += $this->perfectSessionBonus;
        }

        return $xp;
    }
}
