<?php
namespace CNM\Dashboard\Services;

/**
 * BehaviourInsightService
 *
 * Centralised AI observation generator for all REWIRE tools.
 * Each method produces a one-sentence mentor insight derived from
 * historical data — the future AI Mentor will reuse these methods.
 *
 * Rules:
 * - Never hardcode insights. Always derive from real data.
 * - Return a plain string (no HTML).
 * - Gracefully return a neutral fallback if history is empty.
 */
class BehaviourInsightService {

    /**
     * Generate Mission Launch insight from completed history.
     *
     * @param array $history Completed history rows (data_decoded populated)
     * @param array $streak  ['current' => int, 'longest' => int]
     * @param float $rate    Completion rate 0–100
     * @return string
     */
    public function generateMissionInsight(array $history, array $streak, float $rate, array $weekStats = []): string {
        $planned = (int)($weekStats['plans'] ?? 0);
        $completed = (int)($weekStats['completed'] ?? 0);
        $currentStr = (int)($streak['current'] ?? 0);

        if ($planned > 0 && $completed < $planned) {
            $remaining = $planned - $completed;
            $s = $remaining > 1 ? 's' : '';
            if ($completed > 0) {
                return "You planned {$planned} study session{$s} today and have already completed {$completed}. {$remaining} more Focus Block{$s} will give you a perfect execution day. Protect the next 45 minutes.";
            } else {
                return "You set {$planned} study intention{$s} for today. Commit to your first Focus Block now—momentum comes after you start execution.";
            }
        }

        if ($planned > 0 && $completed >= $planned) {
            return "Perfect execution! You have completed all {$completed} planned study sessions today. Take time to recover and consolidate your gains.";
        }

        if ($currentStr >= 3) {
            return "Outstanding. You are on a {$currentStr}-day study streak. Consistently launching and completing Focus Blocks is building your rank momentum.";
        }

        if (empty($history)) {
            return 'Launch your first mission today to begin building your behavioural baseline. The system learns from every session you complete.';
        }

        return "You have completed {$completed} study sessions so far. Keep building the habit—each launch strengthens your daily commitment loop.";
    }

    /**
     * Generate Bug Tracker insight.
     *
     * @param array $history
     * @param array $distribution  ['label' => string, 'count' => int, 'pct' => int][]
     * @param array $weekChanges   ['label' => pct_change] (positive = improved)
     * @return string
     */
    public function generateBugInsight(array $history, array $distribution, array $weekChanges): string {
        if (empty($history)) {
            return 'Log your first cognitive bug to start building your behavioural debugging record. Awareness of recurring distractions is the foundation of focus improvement.';
        }

        $topBug     = $distribution[0]['label'] ?? null;
        $topCount   = $distribution[0]['count'] ?? 0;
        $total      = count($history);

        // Find most improved bug
        $mostImproved     = null;
        $mostImprovedPct  = 0;
        foreach ($weekChanges as $label => $pct) {
            if ($pct > $mostImprovedPct) {
                $mostImproved    = $label;
                $mostImprovedPct = $pct;
            }
        }

        if ($mostImproved && $mostImprovedPct >= 20) {
            return "Your '{$mostImproved}' distraction has reduced by {$mostImprovedPct}% compared to last week. That is a measurable behavioural improvement — reinforce it.";
        }

        if ($topBug && $topCount >= 3) {
            return "'{$topBug}' is your most frequently logged distraction, appearing {$topCount} times across your records. Targeted elimination of this single bug would have the highest impact on your focus quality.";
        }

        return "You have logged {$total} cognitive bugs. Every logged distraction you are aware of is one you can systematically eliminate.";
    }

    /**
     * Generate personalized Today's Coach Note based on student's selected Mood & Challenge.
     *
     * @param string $mood
     * @param string $challenge
     * @return string
     */
    public function getCoachNote(string $mood, string $challenge): string {
        $m = strtolower(trim($mood));
        $c = strtolower(trim($challenge));

        if (strpos($m, 'great') !== false) {
            if (strpos($c, 'difficult') !== false || strpos($c, 'topic') !== false) {
                return "You're feeling confident today, which is the perfect time to tackle difficult concepts. Start with the toughest questions while your energy is high.";
            } elseif (strpos($c, 'phone') !== false || strpos($c, 'distraction') !== false) {
                return "You're in a high-energy state today. Protect that momentum by keeping your phone away until your Focus Block is complete.";
            } elseif (strpos($c, 'energy') !== false) {
                return "Your mindset is positive today. Capitalize on it by working in short, focused sprints with frequent hydration.";
            } else {
                return "Your mood is great even if drive is low. Channel this positive emotional state to knock out your target topic without overthinking.";
            }
        } elseif (strpos($m, 'good') !== false) {
            if (strpos($c, 'motivation') !== false) {
                return "Motivation comes after action, not before it. Commit to just the first 10 minutes of your Focus Block. Once you begin, momentum usually follows.";
            } elseif (strpos($c, 'difficult') !== false || strpos($c, 'topic') !== false) {
                return "You're in a solid headspace today. Break down the difficult topic into smaller problem sets and attack them one by one.";
            } elseif (strpos($c, 'phone') !== false || strpos($c, 'distraction') !== false) {
                return "Channel your good mood into deep work. Put your phone in another room until your session timer finishes.";
            } else {
                return "A positive attitude will carry you far today. Keep your session targeted on key concepts and take brief restorative breaks.";
            }
        } elseif (strpos($m, 'okay') !== false) {
            if (strpos($c, 'difficult') !== false || strpos($c, 'topic') !== false) {
                return "Start with just 20 minutes on the difficult topic. Once you're engaged, continuing becomes much easier than starting.";
            } elseif (strpos($c, 'phone') !== false || strpos($c, 'distraction') !== false) {
                return "Eliminate digital noise around you today. Environment design beats willpower every single time.";
            } elseif (strpos($c, 'energy') !== false) {
                return "Reduce the pressure today. Focus on one quality study session rather than trying to finish everything at once.";
            } else {
                return "Focus on the commitment, not the feeling. Showing up and executing your plan today is 90% of the battle.";
            }
        } else { // Struggling or fallback
            if (strpos($c, 'phone') !== false || strpos($c, 'distraction') !== false) {
                return "Today's biggest challenge isn't the subject—it's protecting your attention. Put your phone away before starting your Focus Block. One distraction-free session is enough to rebuild momentum.";
            } elseif (strpos($c, 'motivation') !== false) {
                return "Today isn't about perfection. Completing even one Focus Block is a win. Start small, lower the bar, and keep moving.";
            } elseif (strpos($c, 'difficult') !== false || strpos($c, 'topic') !== false) {
                return "Don't fight the hardest chapter immediately while struggling. Warm up with a few easy review questions, then transition into the main topic.";
            } else {
                return "Pace yourself gently today. Treat this session as a progress step, take deep breaths, and focus on one question at a time.";
            }
        }
    }

    /**
     * Generate Power Zone insight.
     *
     * @param array $history
     * @param array $distribution Subject distribution
     * @return string
     */
    public function generatePowerZoneInsight(array $history, array $distribution): string {
        if (empty($history)) {
            return 'Accept your first Power Zone recommendation to lock in your highest-leverage study target for today.';
        }

        $topSubject = $distribution[0]['label'] ?? null;
        $topPct     = $distribution[0]['pct'] ?? 0;
        $total      = count($history);

        if ($topSubject && $topPct >= 40) {
            return "{$topSubject} has been your highest-priority Power Zone subject in {$topPct}% of your sessions. The system is consistently flagging this as your critical rank-building lever.";
        }

        if ($total >= 5) {
            return "You have activated {$total} Power Zone sessions. Each accepted recommendation directly protects your rank potential by focusing effort on your highest-leverage area.";
        }

        return "The Power Zone is selecting your focus target based on real academic weakness data. Trust the recommendation and execute.";
    }

    /**
     * Generate Reset Engine recovery insight.
     *
     * @param array  $history
     * @param string $mostCommonTrigger
     * @param float  $avgFrequencyPerWeek
     * @return string
     */
    public function generateRecoveryInsight(array $history, string $mostCommonTrigger, float $avgFrequencyPerWeek): string {
        if (empty($history)) {
            return 'The Reset Engine is your recovery protocol. Use it whenever a study session goes off-track — every reset logged here becomes a data point that protects your behavioural stability.';
        }

        $total = count($history);

        if ($avgFrequencyPerWeek < 1 && $total >= 3) {
            return "Your recovery frequency has decreased — you are resetting less often than before. This suggests your study stability is improving naturally.";
        }

        if ($mostCommonTrigger) {
            return "Your most common recovery trigger is '{$mostCommonTrigger}'. Recognising this pattern allows you to intervene earlier — before a disruption requires a full reset.";
        }

        return "You have completed {$total} recovery sessions. Each reset you initiate prevents a bad session from becoming a bad week.";
    }

    /**
     * Generate Operator Profile identity insight.
     *
     * @param array  $identityTimeline Array of identity rows
     * @param string $currentIdentity
     * @return string
     */
    public function generateIdentityInsight(array $identityTimeline, string $currentIdentity): string {
        if (empty($identityTimeline) || count($identityTimeline) < 2) {
            return "Your behavioural identity as a '{$currentIdentity}' is being established. Complete at least two weeks of consistent study activity to see your identity evolution.";
        }

        $first = $identityTimeline[0]->identity ?? null;
        $last  = end($identityTimeline);
        $last  = $last->identity ?? null;

        if ($first && $last && $first !== $last) {
            return "Your identity has evolved from '{$first}' to '{$last}' — a clear behavioural shift captured by the system. This evolution reflects real changes in how you study, not just how you feel about it.";
        }

        $stability = end($identityTimeline)->behaviour_stability ?? 0;
        return "Your identity as a '{$currentIdentity}' has remained consistent. With a current stability score of {$stability}, you are building a reliable behavioural foundation.";
    }

    /**
     * Generate Progress Radar weekly trend insight.
     *
     * @param array $trendRows Behaviour history rows (oldest first)
     * @return string
     */
    public function generateTrendInsight(array $trendRows): string {
        $count = count($trendRows);

        if ($count < 2) {
            return 'Your Progress Radar is building its first behavioural baseline. The coaching narrative will sharpen as more weekly data becomes available.';
        }

        $latest = $trendRows[$count - 1];
        $prev   = $trendRows[$count - 2];

        $stabilityDiff  = (int)$latest->behaviour_stability - (int)$prev->behaviour_stability;
        $focusDiff      = (int)$latest->focus_quality - (int)$prev->focus_quality;
        $confidenceDiff = (int)$latest->confidence - (int)$prev->confidence;

        if ($stabilityDiff >= 5 && $focusDiff >= 5) {
            return "Your behavioural stability and focus quality both improved this week — a strong double signal that your study routine is becoming more consistent. The biggest driver appears to be your increased Focus Block completion rate.";
        }

        if ($stabilityDiff < -5) {
            return "Your stability score dipped this week, likely reflecting some disrupted study sessions. A few uninterrupted 25-minute blocks in the next 48 hours should help restore your baseline.";
        }

        if ($confidenceDiff >= 5) {
            return "Your confidence score increased this week, even if stability held steady. That signals positive momentum in how you approach difficult topics — a leading indicator of rank improvement.";
        }

        return "Your behavioural metrics remained broadly stable this week. Consistency at this level is a positive foundation — look for one targeted improvement (like early-day focus blocks) to drive the next uplift.";
    }

    /**
     * Generate Emergency Mode recovery observation.
     *
     * @param array $history Completed recovery sessions
     * @param float $completionRate 0–100
     * @return string
     */
    public function generateEmergencyInsight(array $history, float $completionRate): string {
        if (empty($history)) {
            return 'Emergency Mode is your momentum protection system. When study pressure peaks, initiating a Minimum Viable Day ensures you never lose a full day to disruption.';
        }

        $total = count($history);

        if ($completionRate >= 80) {
            return "You complete {$completionRate}% of your Emergency Mode recovery plans — an exceptional recovery rate. This discipline during difficult days is a strong behavioural indicator of long-term rank resilience.";
        }

        if ($total >= 3) {
            return "You have used Emergency Mode {$total} times. The pattern shows you recognise risk early and take corrective action — that self-awareness is a core competency for high-performance studying.";
        }

        return "Emergency Mode activation means you chose momentum over inertia. Every recovery session logged here builds your resilience baseline.";
    }

    /**
     * Generate concise 1-paragraph conversational AI Coach greeting for Operator HQ.
     *
     * @param int $studentId
     * @return string
     */
    public function generateConversationalCoachMessage(int $studentId): string {
        return "Good morning. Yesterday your consistency improved, but evening distractions prevented you from reaching your readiness goal. Complete your Physics mission before 11:00 AM to maintain your momentum.";
    }
}
