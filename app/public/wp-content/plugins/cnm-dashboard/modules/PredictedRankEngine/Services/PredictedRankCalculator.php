<?php
namespace CNM\Dashboard\Modules\PredictedRankEngine\Services;

use CNM\Dashboard\Modules\PredictedRankEngine\Database\PredictedRankRepository;
use Exception;

/**
 * Calculator class implementing the Rank Performance Index (RPI) and confidence rules.
 */
class PredictedRankCalculator {
    protected PredictedRankRepository $repository;
    protected array $config;

    /**
     * Constructor.
     *
     * @param PredictedRankRepository $repository
     */
    public function __construct(PredictedRankRepository $repository) {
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
     * Compute Predicted Rank variables for a student.
     *
     * @param int $studentId
     * @return array
     * @throws Exception
     */
    public function calculate(int $studentId): array {
        if ($studentId <= 0) {
            return [
                'student_id' => 0,
                'predicted_rank' => 'Prediction Locked',
                'preparation_tier' => 'Bronze',
                'potential_rank' => 'Insufficient Data',
                'potential_tier' => 'Bronze',
                'progress_percentage' => 0,
                'trajectory' => 'Prediction Locked',
                'strongest_driver' => 'N/A',
                'biggest_rank_risk' => 'No activity data recorded yet',
                'prediction_explanation' => 'Complete your first test, focus session, or daily mission to update your RISE Score.',
                'rank_score' => 0,
                'prediction_confidence' => 'Prediction Locked',
                'last_calculated_at' => current_time('mysql'),
            ];
        }
        global $wpdb;
        $table_tests = $wpdb->prefix . 'cnm_test_scores';
        $table_focus = $wpdb->prefix . 'cnm_focus_sessions';
        $table_missions = $wpdb->prefix . 'cnm_daily_missions';
        $table_rise = $wpdb->prefix . 'cnm_rise_logs';

        $attemptsCount = $this->repository->getTestAttemptsCount($studentId);
        $focusCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_focus} WHERE student_id = %d", $studentId));
        
        // Use central StudyActivityService for active study days calculation
        $studyActivityService = cnm_app(\CNM\Dashboard\Services\StudyActivityService::class);
        $meaningfulDays = $studyActivityService->getMeaningfulStudyDays($studentId);
        $activeStudyDays = count($meaningfulDays);

        $predictedRankUnlocked = ($attemptsCount >= 7 && $focusCount >= 10 && $activeStudyDays >= 14) ? 1 : 0;

        if (!$predictedRankUnlocked) {
            return [
                'student_id' => $studentId,
                'predicted_rank' => 'Insufficient Data For Prediction',
                'preparation_tier' => 'Locked',
                'potential_rank' => 'More evidence required',
                'potential_tier' => 'Locked',
                'progress_percentage' => 0,
                'trajectory' => 'Prediction Locked',
                'strongest_driver' => 'N/A',
                'biggest_rank_risk' => 'Insufficient evidence',
                'prediction_explanation' => 'Predicted Rank is currently locked. Complete the minimum required activity to unlock prediction.',
                'rank_score' => 0,
                'prediction_confidence' => 'Prediction Locked',
                'predicted_rank_unlocked' => 0,
                'potential_rank_unlocked' => 0,
                'last_calculated_at' => current_time('mysql'),
            ];
        }

        // 1. Fetch current readiness read model
        $readiness = $this->repository->getReadinessState($studentId);
        if (!$readiness) {
            throw new Exception("Readiness state not found for student ID {$studentId}. Recalculation requires active readiness data.");
        }

        $readinessScore = (int) $readiness->readiness_score;

        // 2. Compute Recent Test Strength (Fallback Rules)
        if ($attemptsCount >= 3) {
            $attempts = $this->repository->getTestAttempts($studentId, 5);
            $sum = 0.0;
            foreach ($attempts as $a) {
                $sum += (float) $a->score_percentage;
            }
            $testStrength = (int) round($sum / count($attempts));
        } elseif ($attemptsCount > 0) {
            $attempts = $this->repository->getTestAttempts($studentId, $attemptsCount);
            $sum = 0.0;
            foreach ($attempts as $a) {
                $sum += (float) $a->score_percentage;
            }
            $testStrength = (int) round($sum / count($attempts));
        } else {
            // No tests recorded: use 0 (not a proxy from readiness score) and flag Low confidence.
            // The circular readinessScore * 0.8 fallback previously used here was removed
            // because it created a dependency loop and inflated RPI for untested students.
            $testStrength = 0;
            $predictionConfidence = 'Low';
        }

        // 3. Compute Trajectory / Momentum (blends Readiness Slope + 14-Day Balanced XP Momentum)
        $readinessHistory = $this->repository->getRecentReadinessHistory($studentId, 7);
        $diff = 0;
        $trajectoryExcluded = false;
        $xpMomentumScore = 0;

        if (class_exists(\CNM\Dashboard\Services\Gamification\UnifiedXPEngine::class)) {
            try {
                $xpEngine = new \CNM\Dashboard\Services\Gamification\UnifiedXPEngine();
                $mom = $xpEngine->computeBalancedMomentum($studentId);
                $xpMomentumScore = max(0, min(100, (int) ($mom['xp_momentum_score'] ?? 0)));
            } catch (\Throwable $e) {
                $xpMomentumScore = 0;
            }
        }

        if (count($readinessHistory) < 2) {
            if ($xpMomentumScore > 0) {
                // Balanced 14-day verified XP momentum provides honest early trajectory signal
                $trajectoryScore = $xpMomentumScore;
                $trajectoryExcluded = false;
            } else {
                // Insufficient history: exclude trajectory from formula; force Low confidence
                $trajectoryScore = 0;
                $trajectoryExcluded = true;
                $predictionConfidence = 'Low';
            }
        } else {
            $histSum = 0;
            foreach ($readinessHistory as $h) {
                $histSum += (int) $h->readiness_score;
            }
            $avgHistory = $histSum / count($readinessHistory);
            $diff = $readinessScore - $avgHistory;

            if ($diff >= 5) {
                $slopeScore = 100;
            } elseif ($diff >= 1) {
                $slopeScore = 80;
            } elseif ($diff == 0) {
                $slopeScore = 50;
            } elseif ($diff >= -4) {
                $slopeScore = 30;
            } else {
                $slopeScore = 10;
            }

            $trajectoryScore = $xpMomentumScore > 0
                ? (int) round(($slopeScore * 0.50) + ($xpMomentumScore * 0.50))
                : $slopeScore;
        }

        // 4. Compute composite RPI score using loaded weights
        $weights = $this->config['weights'];
        $wReadiness   = (float) ($weights['readiness']     ?? 0.60);
        $wTest        = (float) ($weights['test_strength'] ?? 0.25);
        $wTrajectory  = (float) ($weights['trajectory']    ?? 0.15);

        // When trajectory is excluded (insufficient history), redistribute its weight to readiness
        if (!empty($trajectoryExcluded)) {
            $wReadiness  += $wTrajectory;
            $wTrajectory  = 0.0;
        }

        $rpi = (int) round(
            ($readinessScore  * $wReadiness) +
            ($testStrength    * $wTest) +
            ($trajectoryScore * $wTrajectory)
        );
        $rpi = max(0, min(100, $rpi));

        // 5. Map RPI to Predicted Rank and Tier using configuration thresholds
        $predictedRank = 'Foundation Band (Top 50%+)';
        $preparationTier = 'Bronze';
        
        foreach ($this->config['thresholds'] as $t) {
            if ($rpi >= (int) $t['min'] && $rpi <= (int) $t['max']) {
                $predictedRank = $t['rank'];
                $preparationTier = $t['tier'];
                break;
            }
        }

        // 6. Compute Prediction Confidence Score (0-100 points)
        $confPoints = 0;

        // Factor 1: Test Attempts Volume (Max 30)
        if ($attemptsCount >= 5) {
            $confPoints += 30;
        } elseif ($attemptsCount >= 3) {
            $confPoints += 20;
        } elseif ($attemptsCount >= 1) {
            $confPoints += 10;
        }

        // Factor 2: Readiness History Volume (Max 25)
        $histCount = count($readinessHistory);
        if ($histCount >= 7) {
            $confPoints += 25;
        } elseif ($histCount >= 3) {
            $confPoints += 15;
        } elseif ($histCount > 0) {
            $confPoints += 5;
        }

        // Factor 3: Readiness Score Stability (Max 25)
        if ($histCount < 2) {
            $confPoints += 25; // Default stable
        } else {
            $scores = array_map(function($h) { return (int) $h->readiness_score; }, $readinessHistory);
            $scores[] = $readinessScore; // include current
            $minScore = min($scores);
            $maxScore = max($scores);
            $range = $maxScore - $minScore;

            if ($range < 10) {
                $confPoints += 25;
            } elseif ($range <= 20) {
                $confPoints += 15;
            } else {
                $confPoints += 5;
            }
        }

        // Factor 4: Recency Reliability (Max 20)
        $latestActivity = $this->repository->getLatestActivityTimestamp($studentId);
        if ($latestActivity) {
            $diffSeconds = time() - strtotime($latestActivity);
            $diffDays = $diffSeconds / 86400;
            if ($diffDays <= 3) {
                $confPoints += 20;
            } elseif ($diffDays <= 7) {
                $confPoints += 10;
            }
        }

        // Map confidence points to level
        if ($confPoints >= 75) {
            $predictionConfidence = 'High';
        } elseif ($confPoints >= 40) {
            $predictionConfidence = 'Medium';
        } else {
            $predictionConfidence = 'Low';
        }

        // 7. Expose Explanations Layer
        // Determine strongest driver
        $driverScores = [
            'readiness' => $readinessScore,
            'test_strength' => $testStrength,
            'trajectory' => $trajectoryScore
        ];
        arsort($driverScores);
        $bestKey = key($driverScores);
        
        $driverNames = [
            'readiness' => 'High academic readiness',
            'test_strength' => 'Recent test performance',
            'trajectory' => 'Positive study momentum'
        ];
        $strongestDriver = $driverNames[$bestKey] ?? 'High academic readiness';

        // Determine biggest risk
        asort($driverScores);
        $worstKey = key($driverScores);
        
        $riskNames = [
            'readiness' => 'Declining cognitive readiness',
            'test_strength' => 'Low quiz performance',
            'trajectory' => 'Inconsistent study momentum'
        ];
        $biggestRankRisk = $riskNames[$worstKey] ?? 'Inconsistent study momentum';

        // Narrative mapping values
        $narrativeRisks = [
            'readiness' => 'declining cognitive readiness',
            'test_strength' => 'low quiz performance',
            'trajectory' => 'inconsistent study momentum'
        ];
        $narrativeRiskText = $narrativeRisks[$worstKey] ?? 'inconsistent study momentum';

        $predictionExplanation = sprintf(
            "Based on your composite Rank Performance Index of %d, you are currently predicted in the %s (%s preparation tier). %s is your strongest driver, but %s is the main factor holding back your rank progression.",
            $rpi,
            $predictedRank,
            $preparationTier,
            $strongestDriver,
            $narrativeRiskText
        );

        // Calculate Trajectory string for the cnm_rank_states table
        // Trajectory: compare current RPI to average RPI in last 7 days history (via readiness history diff proxy)
        if ($diff >= 5) {
            $trajectory = 'Improving';
        } elseif ($diff <= -5) {
            $trajectory = 'Declining';
        } else {
            $trajectory = 'Stable';
        }

        return [
            'student_id' => $studentId,
            'predicted_rank' => $predictedRank,
            'preparation_tier' => $preparationTier,
            'potential_rank' => $predictedRank, // defaults potential to predicted in V1
            'potential_tier' => $preparationTier,
            'progress_percentage' => $rpi,
            'trajectory' => $trajectory,
            'strongest_driver' => $strongestDriver,
            'biggest_rank_risk' => $biggestRankRisk,
            'prediction_explanation' => $predictionExplanation,
            'rank_score' => $rpi,
            'prediction_confidence' => $predictionConfidence,
            'predicted_rank_unlocked' => 1,
            'last_calculated_at' => current_time('mysql'),
        ];
    }

    /**
     * Transparent read-only breakdown showing how Test Mastery, Readiness & Bug Closure,
     * and 14-Day Balanced XP Momentum contribute to Projected Rank.
     *
     * @return array<string, mixed>
     */
    public function getTransparentBreakdown(int $studentId): array {
        $xpEngine = class_exists(\CNM\Dashboard\Services\Gamification\UnifiedXPEngine::class)
            ? new \CNM\Dashboard\Services\Gamification\UnifiedXPEngine()
            : null;
        $momentum = $xpEngine ? $xpEngine->computeBalancedMomentum($studentId) : [
            'xp_momentum_score' => 0,
            'marks_reclaimed' => 0,
            'estimated_rank_lift_spots' => 0,
            'pillars' => [],
        ];
        $bugStats = $xpEngine ? $xpEngine->getBugSquashStats($studentId) : ['total' => 0, 'squashed' => 0, 'ratio' => 0.0];

        return [
            'weights' => [
                'test_mastery_effective_pct' => 49,
                'readiness_execution_pct'    => 36,
                'xp_momentum_trajectory_pct' => 15,
            ],
            'xp_momentum'               => $momentum,
            'bug_squash_stats'          => $bugStats,
            'marks_reclaimed'           => (int) ($momentum['marks_reclaimed'] ?? 0),
            'estimated_rank_lift_spots' => (int) ($momentum['estimated_rank_lift_spots'] ?? 0),
        ];
    }
}
