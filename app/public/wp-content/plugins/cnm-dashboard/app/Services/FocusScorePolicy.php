<?php
namespace CNM\Dashboard\Services;

/**
 * FocusScorePolicy — Server-side focus quality evaluation.
 *
 * Inputs : duration_seconds, planned_duration_seconds, pause_count,
 *          total_pause_duration, tab_switch_count, window_blur_count,
 *          fullscreen_exit_count, distraction_count
 *
 * Returns: ['focus_score' => int, 'rating' => string, 'xp' => int]
 *
 * XP is calculated by FocusBlockXPPolicy (injected). This class only produces
 * the human-readable focus score and quality rating.
 */
class FocusScorePolicy {

    // Penalties per event type (deducted from 100)
    protected int $tabSwitchPenalty      = 5;
    protected int $windowBlurPenalty     = 3;
    protected int $fullscreenExitPenalty = 4;
    protected int $pausePenalty          = 2;   // per pause beyond 1
    protected int $excessPausePenalty    = 8;   // per pause beyond 3

    /**
     * Evaluate a completed focus session and return score, rating, and XP.
     *
     * @param array $data Session data payload.
     * @param FocusBlockXPPolicy $xpPolicy
     * @return array { focus_score: int, rating: string, xp: int }
     */
    public function evaluate(array $data, FocusBlockXPPolicy $xpPolicy): array {
        $duration       = (int) ($data['duration_seconds']         ?? 0);
        $planned        = (int) ($data['planned_duration_seconds']  ?? $duration);
        $pauseCount     = (int) ($data['pause_count']               ?? 0);
        $pauseDuration  = (int) ($data['total_pause_duration']      ?? 0);
        $tabSwitches    = (int) ($data['tab_switch_count']          ?? 0);
        $windowBlurs    = (int) ($data['window_blur_count']         ?? 0);
        $fsExits        = (int) ($data['fullscreen_exit_count']     ?? 0);

        // ── Completion percentage ─────────────────────────────────────
        $completionPct = $planned > 0 ? min(1.0, $duration / $planned) : 1.0;

        // ── Start at 100, apply penalties ─────────────────────────────
        $score = 100;

        // Completion penalty: lose up to 30 points for incomplete sessions
        $score -= (int) round((1.0 - $completionPct) * 30);

        // Tab switch penalty
        $score -= min(25, $tabSwitches * $this->tabSwitchPenalty);

        // Window blur penalty
        $score -= min(15, $windowBlurs * $this->windowBlurPenalty);

        // Fullscreen exit penalty
        $score -= min(15, $fsExits * $this->fullscreenExitPenalty);

        // Pause penalty: first pause is free; subsequent penalised
        $extraPauses  = max(0, $pauseCount - 1);
        $heavyPauses  = max(0, $pauseCount - 3);
        $score -= min(10, $extraPauses * $this->pausePenalty);
        $score -= min(15, $heavyPauses * $this->excessPausePenalty);

        // Long pause duration penalty (> 5 minutes total penalised)
        if ($pauseDuration > 300) {
            $score -= min(10, (int) floor(($pauseDuration - 300) / 60));
        }

        $score = max(0, min(100, $score));

        // ── Rating label ──────────────────────────────────────────────
        $rating = match (true) {
            $score >= 95 => 'Perfect',
            $score >= 85 => 'Excellent',
            $score >= 70 => 'Good',
            $score >= 50 => 'Fair',
            default      => 'Needs Improvement',
        };

        // ── XP from existing policy ───────────────────────────────────
        $xp = $xpPolicy->calculateXP($data);

        return [
            'focus_score' => $score,
            'rating'      => $rating,
            'xp'          => $xp,
        ];
    }
}
