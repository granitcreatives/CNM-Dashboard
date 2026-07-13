<?php
namespace CNM\Dashboard\Modules\PotentialRankEngine\Services;

use CNM\Dashboard\Modules\PotentialRankEngine\Database\PotentialRankRepository;
use Exception;

/**
 * Calculator class implementing the Potential Rank scoring model.
 */
class PotentialRankCalculator {
    protected PotentialRankRepository $repository;
    protected array $config;

    /**
     * Constructor.
     *
     * @param PotentialRankRepository $repository
     */
    public function __construct(PotentialRankRepository $repository) {
        $this->repository = $repository;

        // Load configuration
        $this->config = cnm_config('rank-thresholds') ?: [
            'weights' => [
                'readiness' => 0.60,
                'test_strength' => 0.25,
                'trajectory' => 0.15,
            ],
            'thresholds' => [
                ['min' => 95, 'max' => 100, 'rank' => 'Elite Band (Top 1%)', 'tier' => 'Diamond'],
                ['min' => 90, 'max' => 94, 'rank' => 'Advanced Band (Top 3%)', 'tier' => 'Platinum'],
                ['min' => 80, 'max' => 89, 'rank' => 'Strong Band (Top 5%)', 'tier' => 'Gold'],
                ['min' => 70, 'max' => 79, 'rank' => 'Competitive Band (Top 10%)', 'tier' => 'Gold'],
                ['min' => 60, 'max' => 69, 'rank' => 'Progressing Band (Top 20%)', 'tier' => 'Silver'],
                ['min' => 50, 'max' => 59, 'rank' => 'Developing Band (Top 35%)', 'tier' => 'Silver'],
                ['min' => 40, 'max' => 49, 'rank' => 'Building Band (Top 50%)', 'tier' => 'Bronze'],
                ['min' => 0, 'max' => 39, 'rank' => 'Foundation Band (Top 50%+)', 'tier' => 'Bronze'],
            ]
        ];
    }

    /**
     * Set explicit config (useful for testing config-driven thresholds).
     *
     * @param array $config
     * @return void
     */
    public function setConfig(array $config): void {
        $this->config = $config;
    }

    /**
     * Compute Potential Rank details for a student.
     *
     * @param int $studentId
     * @return array
     * @throws Exception
     */
    public function calculate(int $studentId): array {
        if ($studentId <= 0) {
            return [
                'student_id' => 0,
                'current_predicted_band' => 'Prediction Locked',
                'potential_band' => 'Insufficient Data',
                'potential_rank' => 'Insufficient Data',
                'potential_tier' => 'Bronze',
                'potential_rank_score' => 0,
                'improvement_gap' => 0,
                'biggest_unlock_factor' => 'N/A',
                'potential_explanation' => 'Complete your first test, focus session, or daily mission to update your RISE Score.',
                'last_calculated_at' => current_time('mysql'),
            ];
        }

        global $wpdb;
        $table_tests = $wpdb->prefix . 'cnm_test_scores';
        $table_focus = $wpdb->prefix . 'cnm_focus_sessions';
        $table_missions = $wpdb->prefix . 'cnm_daily_missions';
        $table_rise = $wpdb->prefix . 'cnm_rise_logs';

        $attemptsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_tests} WHERE student_id = %d", $studentId));
        $focusCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_focus} WHERE student_id = %d", $studentId));
        
        // Use central StudyActivityService for active study days calculation
        $studyActivityService = cnm_app(\CNM\Dashboard\Services\StudyActivityService::class);
        $meaningfulDays = $studyActivityService->getMeaningfulStudyDays($studentId);
        $activeStudyDays = count($meaningfulDays);

        $potentialRankUnlocked = ($attemptsCount >= 10 && $focusCount >= 20 && $activeStudyDays >= 21) ? 1 : 0;

        if (!$potentialRankUnlocked) {
            $rankState = $this->repository->getRankState($studentId);
            $currentPredictedBand = $rankState ? $rankState->predicted_rank : 'Foundation Band (Top 50%+)';
            
            return [
                'student_id' => $studentId,
                'current_predicted_band' => $currentPredictedBand,
                'potential_band' => 'More evidence required',
                'potential_rank' => 'More evidence required',
                'potential_tier' => 'Locked',
                'potential_rank_score' => 0,
                'improvement_gap' => 0,
                'biggest_unlock_factor' => 'N/A',
                'potential_explanation' => 'Potential Rank is currently locked. Complete the minimum required activity to unlock potential metrics.',
                'potential_rank_unlocked' => 0,
                'last_calculated_at' => current_time('mysql'),
            ];
        }

        // 1. Fetch current rank state to get current predicted band
        $rankState = $this->repository->getRankState($studentId);
        $currentPredictedBand = $rankState ? $rankState->predicted_rank : 'Foundation Band (Top 50%+)';
        $currentRpi = $rankState ? (int) $rankState->rank_score : 50;

        // 2. Fetch aggregate readiness score
        $readinessTable = $this->repository->getTableName(); // fallback to prefix queries
        global $wpdb;
        $readinessRow = $wpdb->get_row($wpdb->prepare(
            "SELECT readiness_score FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d LIMIT 1",
            $studentId
        ));
        $readinessScore = $readinessRow ? (int) $readinessRow->readiness_score : 50;

        // 3. Compute Weakness Unlock Gain (Delta weaknesses)
        $activeWeaknesses = $this->repository->getActiveWeaknesses($studentId);
        $weaknessGain = 0.0;
        foreach ($activeWeaknesses as $w) {
            $gravity = (float) ($w->gravity ?? 3.0);
            $confidence = (float) ($w->confidence_score ?? 0.0);
            $weaknessGain += $gravity * (1.0 - ($confidence / 100.0));
        }
        $weaknessGain = min(15.0, $weaknessGain);

        // 4. Compute Mission Unlock Gain (Delta missions)
        $missionCounts = $this->repository->getMissionsHistoryCounts($studentId, 7);
        $missionGain = 0.0;
        if ($missionCounts['assigned'] > 0) {
            $ratio = (float) $missionCounts['completed'] / (float) $missionCounts['assigned'];
            $missionGain = (float) round(20.0 * (1.0 - $ratio));
        }

        // 5. Compute Consistency Unlock Gain (Delta consistency)
        $studyDates = $this->repository->getMeaningfulStudyDates($studentId, 7);
        $daysStudied = count($studyDates);
        $consistencyRatio = (float) $daysStudied / 7.0;
        $consistencyGain = (float) round(20.0 * (1.0 - $consistencyRatio));

        // 6. Calculate Simulated Readiness Score (RS_sim)
        $rsSim = min(100, $readinessScore + (int) round($weaknessGain + $missionGain + $consistencyGain));

        // 7. Calculate Simulated Test Strength (TS_sim)
        // Fetch actual test strength attempts count
        $attemptsTable = $wpdb->prefix . 'cnm_test_scores';
        $attemptsCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(score_id) FROM {$attemptsTable} WHERE student_id = %d",
            $studentId
        ));

        if ($attemptsCount >= 3) {
            $attempts = $wpdb->get_results($wpdb->prepare(
                "SELECT score_percentage FROM {$attemptsTable} WHERE student_id = %d ORDER BY submitted_at DESC LIMIT 5",
                $studentId
            ));
            $sum = 0.0;
            foreach ($attempts as $a) {
                $sum += (float) $a->score_percentage;
            }
            $testStrengthActual = (int) round($sum / count($attempts));
        } elseif ($attemptsCount > 0) {
            $attempts = $wpdb->get_results($wpdb->prepare(
                "SELECT score_percentage FROM {$attemptsTable} WHERE student_id = %d ORDER BY submitted_at DESC LIMIT %d",
                $studentId,
                $attemptsCount
            ));
            $sum = 0.0;
            foreach ($attempts as $a) {
                $sum += (float) $a->score_percentage;
            }
            $testStrengthActual = (int) round($sum / count($attempts));
        } else {
            // No tests recorded: use 0 (eliminates the circular readinessScore * 0.8 proxy).
            $testStrengthActual = 0;
        }

        $tsSim = min(100, $testStrengthActual + (int) round($weaknessGain));

        // 8. Simulated Sustainable Momentum (M_sim)
        // Derived from actual streak count and weekly consistency ratio.
        // A student with a 7-day streak at 100% consistency earns a full M_sim of 85.
        // Formula: base 30 + streak bonus (up to 30) + consistency bonus (up to 25).
        $streakRow = $wpdb->get_row($wpdb->prepare(
            "SELECT current_streak FROM {$wpdb->prefix}cnm_streaks WHERE student_id = %d LIMIT 1",
            $studentId
        ));
        $currentStreak    = $streakRow ? (int) $streakRow->current_streak : 0;
        $streakBonus      = min(30, (int) round($currentStreak * (30.0 / 7.0)));
        $consistencyBonus = (int) round($consistencyRatio * 25.0);
        $mSim = min(85, 30 + $streakBonus + $consistencyBonus);

        // 9. Calculate Potential Performance Index (PPI)
        $weights = $this->config['weights'];
        $wReadiness = (float) ($weights['readiness'] ?? 0.60);
        $wTest = (float) ($weights['test_strength'] ?? 0.25);
        $wTrajectory = (float) ($weights['trajectory'] ?? 0.15);

        $ppi = (int) round(
            ($rsSim * $wReadiness) +
            ($tsSim * $wTest) +
            ($mSim * $wTrajectory)
        );
        $ppi = max(0, min(100, $ppi));

        // Ensure Potential Rank is never lower than current Predicted RPI
        $ppi = max($currentRpi, $ppi);

        // 10. Map PPI to Potential Rank and Tier
        $potentialRank = 'Foundation Band (Top 50%+)';
        $potentialTier = 'Bronze';

        foreach ($this->config['thresholds'] as $t) {
            if ($ppi >= (int) $t['min'] && $ppi <= (int) $t['max']) {
                $potentialRank = $t['rank'];
                $potentialTier = $t['tier'];
                break;
            }
        }

        // Apply fallback if fewer than 5 quiz scores or 10 focus sessions logged
        $table_focus = $wpdb->prefix . 'cnm_focus_sessions';
        $focusCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_focus} WHERE student_id = %d", $studentId));

        if ($attemptsCount < 5 || $focusCount < 10) {
            $bandsOrder = [
                'Foundation Band (Top 50%+)' => 0,
                'Building Band (Top 50%)' => 1,
                'Developing Band (Top 35%)' => 2,
                'Progressing Band (Top 20%)' => 3,
                'Competitive Band (Top 10%)' => 4,
                'Strong Band (Top 5%)' => 5,
                'Advanced Band (Top 3%)' => 6,
                'Elite Band (Top 1%)' => 7,
            ];
            $bandsList = array_keys($bandsOrder);
            $currentIndex = $bandsOrder[$currentPredictedBand] ?? 0;
            $targetIndex = min(7, $currentIndex + 2);
            $potentialRank = $bandsList[$targetIndex];
            
            $potentialTier = 'Bronze';
            $ppi = 0;
            foreach ($this->config['thresholds'] as $t) {
                if ($t['rank'] === $potentialRank) {
                    $potentialTier = $t['tier'];
                    $ppi = (int) $t['min'];
                    break;
                }
            }
            $ppi = max($currentRpi, $ppi);
        }

        $improvementGap = $ppi - $currentRpi;

        // 11. Expose Unlock Driver Layer
        $gains = [
            'weakness' => $weaknessGain,
            'mission' => $missionGain,
            'consistency' => $consistencyGain
        ];
        arsort($gains);
        $bestUnlockKey = key($gains);

        $unlockDrivers = [
            'weakness' => 'Resolving active weaknesses',
            'mission' => 'Completing daily missions',
            'consistency' => 'Stabilizing study consistency'
        ];
        $biggestUnlockFactor = $unlockDrivers[$bestUnlockKey] ?? 'Resolving active weaknesses';

        $narrativeKeys = [
            'weakness' => 'resolving active weaknesses',
            'mission' => 'completing daily daily missions',
            'consistency' => 'stabilizing study consistency'
        ];
        $narrativeUnlock = $narrativeKeys[$bestUnlockKey] ?? 'resolving active weaknesses';

        $potentialExplanation = sprintf(
            "Based on your current performance, you are in the %s. By addressing your biggest unlock factor—%s—you can elevate your potential to the %s (%s preparation tier).",
            $currentPredictedBand,
            $narrativeUnlock,
            $potentialRank,
            $potentialTier
        );

        return [
            'student_id' => $studentId,
            'current_predicted_band' => $currentPredictedBand,
            'potential_band' => $potentialRank,
            'potential_rank' => $potentialRank, // read-model mapping compatibility
            'potential_tier' => $potentialTier,
            'potential_rank_score' => $ppi,
            'improvement_gap' => $improvementGap,
            'biggest_unlock_factor' => $biggestUnlockFactor,
            'potential_explanation' => $potentialExplanation,
            'potential_rank_unlocked' => 1,
            'last_calculated_at' => current_time('mysql'),
        ];
    }
}
