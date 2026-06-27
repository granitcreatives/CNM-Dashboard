<?php
namespace CNM\Dashboard\Modules\ReadinessEngine\Services;

use CNM\Dashboard\Modules\ReadinessEngine\Database\ReadinessRepository;

/**
 * Service to execute the mathematical calculations and explanations of readiness.
 */
class ReadinessCalculator {
    protected ReadinessRepository $repository;

    /**
     * Constructor.
     *
     * @param ReadinessRepository $repository
     */
    public function __construct(ReadinessRepository $repository) {
        $this->repository = $repository;
    }

    /**
     * Calculate all readiness components and compile into a raw array.
     *
     * @param int $studentId
     * @return array
     */
    public function calculate(int $studentId): array {
        // 1. Fetch raw data from repository
        $recentTests = $this->repository->getRecentTestScores($studentId, 7);
        $lastTestsFallback = [];
        if (empty($recentTests)) {
            $lastTestsFallback = $this->repository->getLastTestAttempts($studentId, 5);
        }

        $focusSessions = $this->repository->getRecentFocusSessions($studentId, 7);
        $recentMissions = $this->repository->getRecentMissions($studentId, 7);
        $activeWeaknesses = $this->repository->getActiveWeaknesses($studentId);
        $stressLevel = $this->repository->getLatestStressLevel($studentId);

        // 2. Compute individual components
        $testScore = $this->calculateTestScoreComponent($recentTests, $lastTestsFallback);
        $missionScore = $this->calculateMissionComponent($recentMissions);
        $weaknessScore = $this->calculateWeaknessComponent($activeWeaknesses);
        $focusScore = $this->calculateFocusComponent($focusSessions);
        $consistencyScore = $this->calculateConsistencyComponent($recentTests, $focusSessions, $recentMissions);

        // 3. Compute overall score
        // Formula: 25% Test + 20% Mission + 20% Weakness + 15% Focus + 20% Consistency
        $overallScore = (int) round(
            ($testScore * 0.25) +
            ($missionScore * 0.20) +
            ($weaknessScore * 0.20) +
            ($focusScore * 0.15) +
            ($consistencyScore * 0.20)
        );

        // Bound final score between 0 and 100
        $overallScore = max(0, min(100, $overallScore));

        // 4. Determine state
        $state = $this->determineReadinessState($overallScore);

        // 5. Compile driving factors
        $factors = $this->determineDrivingFactors($testScore, $missionScore, $weaknessScore, $focusScore, $consistencyScore);

        // 6. Generate explanation metrics
        $explanationMetrics = $this->generateExplanationMetrics($testScore, $missionScore, $weaknessScore, $focusScore, $consistencyScore, $activeWeaknesses);

        return [
            'student_id' => $studentId,
            'readiness_score' => $overallScore,
            'readiness_state' => $state,
            'driving_factors' => json_encode($factors),
            'test_score_component' => $testScore,
            'mission_component' => $missionScore,
            'weakness_component' => $weaknessScore,
            'focus_component' => $focusScore,
            'consistency_component' => $consistencyScore,
            'stress_level' => $stressLevel,
            'biggest_strength' => $explanationMetrics['biggest_strength'],
            'biggest_risk' => $explanationMetrics['biggest_risk'],
            'readiness_explanation' => $explanationMetrics['readiness_explanation'],
            'last_calculated_at' => current_time('mysql'),
        ];
    }

    /**
     * Calculate test score component.
     *
     * @param array $recentTests
     * @param array $fallbackTests
     * @return int
     */
    public function calculateTestScoreComponent(array $recentTests, array $fallbackTests): int {
        $tests = !empty($recentTests) ? $recentTests : $fallbackTests;
        if (empty($tests)) {
            return 50; // Neutral fallback
        }

        $sum = 0.0;
        foreach ($tests as $t) {
            $sum += (float) $t->score_percentage;
        }
        return (int) round($sum / count($tests));
    }

    /**
     * Calculate mission completion component.
     *
     * @param array $missions
     * @return int
     */
    public function calculateMissionComponent(array $missions): int {
        if (empty($missions)) {
            return 100; // Neutral perfect if no missions assigned
        }

        $completed = 0;
        foreach ($missions as $m) {
            if ((int) $m->is_completed === 1 || $m->mission_status === 'Completed') {
                $completed++;
            }
        }
        return (int) round(($completed / count($missions)) * 100);
    }

    /**
     * Calculate weakness component.
     *
     * @param array $weaknesses
     * @return int
     */
    public function calculateWeaknessComponent(array $weaknesses): int {
        $score = 100;
        foreach ($weaknesses as $w) {
            $severity = $w->severity ?? 'Low';
            if ($severity === 'High') {
                $score -= 15;
            } elseif ($severity === 'Medium') {
                $score -= 10;
            } else {
                $score -= 5;
            }
        }
        return max(0, min(100, $score));
    }

    /**
     * Calculate focus component.
     *
     * @param array $sessions
     * @return int
     */
    public function calculateFocusComponent(array $sessions): int {
        if (empty($sessions)) {
            return 50; // Neutral fallback
        }

        $sum = 0.0;
        foreach ($sessions as $s) {
            $sum += (float) $s->focus_ratio;
        }
        $avgRatio = $sum / count($sessions);
        return (int) round($avgRatio * 100);
    }

    /**
     * Calculate consistency component using Meaningful Study Days.
     *
     * @param array $tests
     * @param array $sessions
     * @param array $missions
     * @return int
     */
    public function calculateConsistencyComponent(array $tests, array $sessions, array $missions): int {
        $studyDates = [];
        $today = date('Y-m-d');
        $sevenDaysAgo = date('Y-m-d', strtotime('-6 days'));

        // 1. Mark test submission dates
        foreach ($tests as $t) {
            $date = date('Y-m-d', strtotime($t->submitted_at));
            if ($date >= $sevenDaysAgo && $date <= $today) {
                $studyDates[$date] = true;
            }
        }

        // 2. Mark focus session dates (only sessions >= 25 mins / 1500 secs)
        foreach ($sessions as $s) {
            if ((int) $s->duration_seconds >= 1500) {
                $date = date('Y-m-d', strtotime($s->completed_at));
                if ($date >= $sevenDaysAgo && $date <= $today) {
                    $studyDates[$date] = true;
                }
            }
        }

        // 3. Mark completed daily mission dates
        foreach ($missions as $m) {
            if ((int) $m->is_completed === 1 || $m->mission_status === 'Completed') {
                $date = $m->assigned_date;
                if ($date >= $sevenDaysAgo && $date <= $today) {
                    $studyDates[$date] = true;
                }
            }
        }

        $activeDaysCount = count($studyDates);
        return (int) round(($activeDaysCount / 7) * 100);
    }

    /**
     * Determine tier state from score.
     *
     * @param int $score
     * @return string
     */
    public function determineReadinessState(int $score): string {
        if ($score < 50) {
            return 'Critical';
        } elseif ($score < 70) {
            return 'Building';
        } elseif ($score < 85) {
            return 'Ready';
        } else {
            return 'Exam Ready';
        }
    }

    /**
     * Compile positive and negative driving factors.
     *
     * @param int $test
     * @param int $mission
     * @param int $weakness
     * @param int $focus
     * @param int $consistency
     * @return array
     */
    public function determineDrivingFactors(int $test, int $mission, int $weakness, int $focus, int $consistency): array {
        $factors = [];

        // Test Performance
        if ($test >= 85) {
            $factors[] = "+Excellent test performance";
        } elseif ($test < 60) {
            $factors[] = "-Declining test scores";
        }

        // Mission Completion
        if ($mission >= 80) {
            $factors[] = "+Consistent daily mission completion";
        } elseif ($mission < 50) {
            $factors[] = "-Unfinished daily missions";
        }

        // Weakness nodes
        if ($weakness >= 90) {
            $factors[] = "+Minimal academic performance gaps";
        } elseif ($weakness < 60) {
            $factors[] = "-Multiple active weakness areas";
        }

        // Focus Ratio
        if ($focus >= 80) {
            $factors[] = "+High focus and attention ratio";
        } elseif ($focus < 60) {
            $factors[] = "-Frequent study session distractions";
        }

        // Consistency
        if ($consistency >= 80) {
            $factors[] = "+Daily learning routine maintained";
        } elseif ($consistency < 40) {
            $factors[] = "-Irregular study consistency";
        }

        return $factors;
    }

    /**
     * Generate biggest strength, risk, and custom explanation paragraph.
     *
     * @param int   $test
     * @param int   $mission
     * @param int   $weakness
     * @param int   $focus
     * @param int   $consistency
     * @param array $activeWeaknesses
     * @return array
     */
    public function generateExplanationMetrics(int $test, int $mission, int $weakness, int $focus, int $consistency, array $activeWeaknesses): array {
        $components = [
            'test' => [
                'score' => $test,
                'strength' => 'High test performance',
                'risk' => 'Low test scores',
                'narrative_strength' => 'strong test scores',
                'narrative_risk' => 'low test scores'
            ],
            'mission' => [
                'score' => $mission,
                'strength' => 'Consistent daily mission completion',
                'risk' => 'Unfinished daily missions',
                'narrative_strength' => 'consistent mission completion',
                'narrative_risk' => 'incomplete daily tasks'
            ],
            'weakness' => [
                'score' => $weakness,
                'strength' => 'Minimal academic performance gaps',
                'risk' => 'Multiple active weakness areas',
                'narrative_strength' => 'having minimal academic gaps',
                'narrative_risk' => 'active academic weaknesses'
            ],
            'focus' => [
                'score' => $focus,
                'strength' => 'Excellent focus and attention',
                'risk' => 'Frequent study distractions',
                'narrative_strength' => 'highly focused study sessions',
                'narrative_risk' => 'study session distractions'
            ],
            'consistency' => [
                'score' => $consistency,
                'strength' => 'Regular study consistency',
                'risk' => 'Irregular study habits',
                'narrative_strength' => 'strong study consistency',
                'narrative_risk' => 'irregular study consistency'
            ]
        ];

        // 1. Identify biggest strength (highest score)
        $bestKey = 'test';
        $bestVal = -1;
        foreach ($components as $key => $c) {
            if ($c['score'] > $bestVal) {
                $bestVal = $c['score'];
                $bestKey = $key;
            }
        }
        $biggestStrength = $components[$bestKey]['strength'];

        // 2. Identify biggest risk (lowest score)
        $worstKey = 'test';
        $worstVal = 101;
        foreach ($components as $key => $c) {
            if ($c['score'] < $worstVal) {
                $worstVal = $c['score'];
                $worstKey = $key;
            }
        }

        $biggestRisk = $components[$worstKey]['risk'];
        $narrativeRisk = $components[$worstKey]['narrative_risk'];

        // Specific Active Weakness check for risk enhancement
        if ($worstKey === 'weakness' && !empty($activeWeaknesses)) {
            $highestGravity = $activeWeaknesses[0];
            $subTopicName = $highestGravity->sub_topic_name ?? 'Active Gaps';
            $biggestRisk = "Active weakness in " . $subTopicName;
            $narrativeRisk = "unresolved weaknesses in " . $subTopicName;
        }

        // 3. Construct readiness explanation paragraph
        if ($worstVal >= 85) {
            $explanation = "Your readiness is exceptional across all areas. You are fully consistent and academically prepared for upcoming exams.";
        } else {
            $explanation = "Your readiness is primarily driven by " . $components[$bestKey]['narrative_strength'] . 
                           ", but " . $narrativeRisk . " is limiting further improvement.";
        }

        return [
            'biggest_strength' => $biggestStrength,
            'biggest_risk' => $biggestRisk,
            'readiness_explanation' => $explanation
        ];
    }
}
