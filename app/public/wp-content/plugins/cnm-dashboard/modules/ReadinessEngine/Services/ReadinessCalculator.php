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
        if ($studentId <= 0) {
            return [
                'student_id'            => 0,
                'readiness_score'       => 0,
                'readiness_state'       => 'Getting Started',
                'driving_factors'       => json_encode(['consistency' => 0]),
                'test_score_component'  => 0,
                'mission_component'     => 0,
                'weakness_component'    => null,
                'focus_component'       => 0,
                'consistency_component' => 0,
                'rise_habits_component' => 0,
                'confidence_score'      => 0,
                'confidence_status'     => 'Collecting Data',
                'is_unlocked'            => 0,
                'stress_level'          => 'N/A',
                'biggest_strength'      => '',
                'biggest_risk'          => 'No activity data recorded yet',
                'readiness_explanation' => 'Complete your first test, focus session, or daily mission to update your RISE Score.',
                'last_calculated_at'    => current_time('mysql'),
            ];
        }

        // 1. Fetch raw data from repository + canonical CBT / Rehearsal / power_planner stores
        $recentTests = $this->mergeCanonicalExamScores($studentId, $this->repository->getRecentTestScores($studentId, 7));
        $focusSessions = $this->repository->getRecentFocusSessions($studentId, 7);
        $recentMissions = $this->mergeCanonicalPowerPlannerMissions($studentId, $this->repository->getRecentMissions($studentId, 7));
        $activeWeaknesses = $this->repository->getActiveWeaknesses($studentId);
        $stressLevel = $this->repository->getLatestStressLevel($studentId);

        global $wpdb;
        $table_tests = $wpdb->prefix . 'cnm_test_scores';
        $table_focus = $wpdb->prefix . 'cnm_focus_sessions';
        $table_missions = $wpdb->prefix . 'cnm_daily_missions';
        $table_weakness = $wpdb->prefix . 'cnm_weakness_nodes';
        $table_rise = $wpdb->prefix . 'cnm_rise_logs';

        // Fetch weekly RISE prep logs for RISE habits component
        $riseLogs = $wpdb->get_results($wpdb->prepare(
            "SELECT morning_routine_completed, study_routine_completed, evening_routine_completed 
             FROM {$table_rise} 
             WHERE student_id = %d AND logged_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)",
            $studentId
        )) ?: [];

        // Raw counts for Data Confidence Engine (include CBT + RISE rehearsals)
        $testsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_tests} WHERE student_id = %d", $studentId));
        $cbtTable = $wpdb->prefix . 'cnm_cbt_attempts';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $cbtTable)) === $cbtTable) {
            $testsCount += (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$cbtTable} WHERE student_id = %d AND status = 'submitted' AND max_marks > 0",
                $studentId
            ));
        }
        $rehTable = $wpdb->prefix . 'cnm_rise_rehearsal_attempts';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rehTable)) === $rehTable) {
            $testsCount += (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$rehTable} WHERE student_id = %d AND status IN ('submitted', 'expired') AND max_score > 0",
                $studentId
            ));
        }
        $focusCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_focus} WHERE student_id = %d", $studentId));
        $riseCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_rise} WHERE student_id = %d", $studentId));
        $weaknessCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_weakness} WHERE student_id = %d", $studentId));

        $missionActiveDays = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT assigned_date) FROM {$table_missions} 
             WHERE student_id = %d AND (is_completed = 1 OR mission_status = 'Completed')", 
             $studentId
        ));

        // Use central StudyActivityService for active study days calculation
        $studyActivityService = cnm_app(\CNM\Dashboard\Services\StudyActivityService::class);
        $meaningfulDays = $studyActivityService->getMeaningfulStudyDays($studentId);
        $activeStudyDays = count($meaningfulDays);

        // Compute Data Confidence completeness
        $crTest = min(1.0, $testsCount / 5);
        $crFocus = min(1.0, $focusCount / 20);
        $crRise = min(1.0, $riseCount / 14);
        $crMission = min(1.0, $missionActiveDays / 14);
        $crWeakness = min(1.0, $weaknessCount / 10);

        $confidenceScore = (int) round(
            ($crTest * 30) +
            ($crFocus * 20) +
            ($crRise * 15) +
            ($crMission * 15) +
            ($crWeakness * 20)
        );

        if ($confidenceScore <= 25) {
            $confidenceStatus = 'Collecting Data';
        } elseif ($confidenceScore <= 50) {
            $confidenceStatus = 'Early Insights';
        } elseif ($confidenceScore <= 75) {
            $confidenceStatus = 'Reliable Analysis';
        } else {
            $confidenceStatus = 'High Confidence';
        }

        // Readiness lock check: 5 tests, 5 focus sessions, 7 active study days
        $isUnlocked = ($testsCount >= 5 && $focusCount >= 5 && $activeStudyDays >= 7) ? 1 : 0;

        // 2. Compute individual components
        $testScore = $this->calculateTestScoreComponent($recentTests);
        $missionScore = $this->calculateMissionComponent($recentMissions);
        $weaknessScore = $this->calculateWeaknessComponent($activeWeaknesses);
        $focusScore = $this->calculateFocusComponent($focusSessions);
        $riseHabitsScore = $this->calculateRiseHabitsComponent($riseLogs);
        $consistencyScore = $this->calculateConsistencyComponent($recentTests, $focusSessions, $recentMissions);

        // Verified Bug Squash & Balanced XP recovery boost (only when active weakness evidence exists)
        if ($weaknessScore !== null && class_exists(\CNM\Dashboard\Services\Gamification\UnifiedXPEngine::class)) {
            try {
                $xpEngine = new \CNM\Dashboard\Services\Gamification\UnifiedXPEngine();
                $bugStats = $xpEngine->getBugSquashStats($studentId);
                if ($bugStats['total'] > 0 && $bugStats['squashed'] > 0 && $weaknessScore < 100) {
                    $bugRecoveryBonus = (int) round(min(15, $bugStats['ratio'] * 15));
                    $weaknessScore = min(100, $weaknessScore + $bugRecoveryBonus);
                }
            } catch (\Throwable $e) {
                // Non-fatal fallback to baseline readiness
            }
        }

        // 3. Compute weighted average ignoring nulls with 100% total weights
        $components = [
            'test'        => ['score' => $testScore,        'weight' => 0.40],
            'focus'       => ['score' => $focusScore,       'weight' => 0.15],
            'weakness'    => ['score' => $weaknessScore,    'weight' => 0.15],
            'mission'     => ['score' => $missionScore,     'weight' => 0.10],
            'rise_habits' => ['score' => $riseHabitsScore,  'weight' => 0.10],
            'consistency' => ['score' => $consistencyScore, 'weight' => 0.10],
        ];

        $totalScore = 0;
        $totalWeight = 0;
        $activeCount = 0;

        foreach ($components as $c) {
            if ($c['score'] !== null) {
                $totalScore += ($c['score'] * $c['weight']);
                $totalWeight += $c['weight'];
                $activeCount++;
            }
        }

        $overallScore = ($totalWeight > 0) ? (int) round(($totalScore / $totalWeight)) : 0;
        $overallScore = max(0, min(100, $overallScore));

        if (!$isUnlocked) {
            $overallScore = 0;
            $state = 'Collecting Data';
            $factors = [];
            $biggestStrength = '';
            $biggestRisk = 'Insufficient evidence';
            $readinessExplanation = 'Your Readiness Score is locked. Complete the minimum required activity to unlock analysis.';
        } else {
            // 4. Determine state
            $state = ($activeCount === 0) ? 'Getting Started' : $this->determineReadinessState($overallScore);

            // 5. Compile driving factors (pass null for unassessed weakness rather than inflating to 100)
            $factors = $this->determineDrivingFactors($testScore ?? 0, $missionScore ?? 0, $weaknessScore, $focusScore ?? 0, $consistencyScore ?? 0);

            // 6. Generate explanation metrics
            $explanationMetrics = $this->generateExplanationMetrics($testScore ?? 0, $missionScore ?? 0, $weaknessScore, $focusScore ?? 0, $consistencyScore ?? 0, $activeWeaknesses);
            $biggestStrength = $explanationMetrics['biggest_strength'] ?? '';
            $biggestRisk = $explanationMetrics['biggest_risk'] ?? 'No activity data recorded yet';
            $readinessExplanation = $explanationMetrics['readiness_explanation'] ?? 'Complete your first test, focus session, or daily mission to generate your RISE Score.';
        }

        return [
            'student_id'            => $studentId,
            'readiness_score'       => $overallScore,
            'readiness_state'       => $state,
            'driving_factors'       => json_encode($factors),
            'test_score_component'  => $testScore        ?? 0,
            'mission_component'     => $missionScore     ?? 0,
            'weakness_component'    => $weaknessScore,
            'focus_component'       => $focusScore       ?? 0,
            'consistency_component' => $consistencyScore ?? 0,
            'rise_habits_component' => $riseHabitsScore  ?? 0,
            'confidence_score'      => $confidenceScore,
            'confidence_status'     => $confidenceStatus,
            'is_unlocked'            => $isUnlocked,
            'stress_level'          => $stressLevel,
            'biggest_strength'      => $biggestStrength,
            'biggest_risk'          => $biggestRisk,
            'readiness_explanation' => $readinessExplanation,
            'last_calculated_at'    => current_time('mysql'),
        ];
    }

    /**
     * Calculate test score component.
     *
     * @param array $recentTests
     * @return int|null
     */
    public function calculateTestScoreComponent(array $recentTests): ?int {
        if (empty($recentTests)) {
            return null;
        }

        $sum = 0.0;
        foreach ($recentTests as $t) {
            $sum += (float) $t->score_percentage;
        }
        return max(0, min(100, (int) round($sum / count($recentTests))));
    }

    /**
     * Calculate mission completion component.
     *
     * @param array $missions
     * @return int|null
     */
    public function calculateMissionComponent(array $missions): ?int {
        if (empty($missions)) {
            return null;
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
     * Honest rule: 0 logged weaknesses returns NULL (neutral/unassessed), NOT 100/100 inflation!
     *
     * @param array $weaknesses
     * @return int|null
     */
    public function calculateWeaknessComponent(array $weaknesses): ?int {
        if (empty($weaknesses)) {
            return null;
        }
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
     * @return int|null
     */
    public function calculateFocusComponent(array $sessions): ?int {
        if (empty($sessions)) {
            return null;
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
    public function determineDrivingFactors(int $test, int $mission, ?int $weakness, int $focus, int $consistency): array {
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

        // Weakness nodes (only evaluated when weakness evidence is present)
        if ($weakness !== null) {
            if ($weakness >= 90) {
                $factors[] = "+Minimal academic performance gaps";
            } elseif ($weakness < 60) {
                $factors[] = "-Multiple active weakness areas";
            }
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
     * @param int      $test
     * @param int      $mission
     * @param int|null $weakness
     * @param int      $focus
     * @param int      $consistency
     * @param array    $activeWeaknesses
     * @return array
     */
    public function generateExplanationMetrics(int $test, int $mission, ?int $weakness, int $focus, int $consistency, array $activeWeaknesses): array {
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
        if ($weakness !== null) {
            $components['weakness'] = [
                'score' => $weakness,
                'strength' => 'Minimal academic performance gaps',
                'risk' => 'Multiple active weakness areas',
                'narrative_strength' => 'having minimal academic gaps',
                'narrative_risk' => 'active academic weaknesses'
            ];
        }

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

    /**
     * Calculate RISE daily routine habits compliance.
     *
     * @param array $riseLogs
     * @return int|null
     */
    public function calculateRiseHabitsComponent(array $riseLogs): ?int {
        if (empty($riseLogs)) {
            return null;
        }
        $totalPossible = count($riseLogs) * 3;
        $totalCompleted = 0;
        foreach ($riseLogs as $log) {
            $totalCompleted += (int) ($log->morning_routine_completed ?? 0);
            $totalCompleted += (int) ($log->study_routine_completed ?? 0);
            $totalCompleted += (int) ($log->evening_routine_completed ?? 0);
        }
        return (int) round(($totalCompleted / $totalPossible) * 100);
    }

    /**
     * Merge submitted `wp_cnm_cbt_attempts` and `wp_cnm_rise_rehearsal_attempts` into recent exam scores.
     */
    protected function mergeCanonicalExamScores(int $studentId, array $legacyTests): array {
        global $wpdb;
        $merged = $legacyTests;
        $cutoff = date('Y-m-d H:i:s', strtotime('-7 days'));

        $cbtTable = $wpdb->prefix . 'cnm_cbt_attempts';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $cbtTable)) === $cbtTable) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT total_marks, max_marks, submitted_at
                 FROM {$cbtTable}
                 WHERE student_id = %d AND status = 'submitted' AND max_marks > 0 AND submitted_at >= %s
                 ORDER BY submitted_at DESC LIMIT 10",
                $studentId,
                $cutoff
            )) ?: [];
            foreach ($rows as $r) {
                $merged[] = (object) [
                    'score_percentage' => round((((float) $r->total_marks) / ((float) $r->max_marks)) * 100.0, 2),
                    'submitted_at'     => (string) $r->submitted_at,
                ];
            }
        }

        $rehTable = $wpdb->prefix . 'cnm_rise_rehearsal_attempts';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rehTable)) === $rehTable) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT score_obtained, max_score, submitted_at
                 FROM {$rehTable}
                 WHERE student_id = %d AND status IN ('submitted', 'expired') AND max_score > 0 AND submitted_at >= %s
                 ORDER BY submitted_at DESC LIMIT 10",
                $studentId,
                $cutoff
            )) ?: [];
            foreach ($rows as $r) {
                $merged[] = (object) [
                    'score_percentage' => round((((float) $r->score_obtained) / ((float) $r->max_score)) * 100.0, 2),
                    'submitted_at'     => (string) $r->submitted_at,
                ];
            }
        }

        return $merged;
    }

    /**
     * Merge canonical `power_planner` tasks from `wp_cnm_universal_tool_states` into recent missions.
     */
    protected function mergeCanonicalPowerPlannerMissions(int $studentId, array $legacyMissions): array {
        global $wpdb;
        $merged = $legacyMissions;
        $utsTable = $wpdb->prefix . 'cnm_universal_tool_states';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $utsTable)) !== $utsTable) {
            return $merged;
        }

        $rawJson = $wpdb->get_var($wpdb->prepare(
            "SELECT data FROM {$utsTable} WHERE student_id = %d AND tool_type = 'power_planner' ORDER BY updated_at DESC, id DESC LIMIT 1",
            $studentId
        ));
        if (!is_string($rawJson) || $rawJson === '') {
            return $merged;
        }

        $decoded = json_decode($rawJson, true);
        $planner = is_array($decoded['planner'] ?? null) ? $decoded['planner'] : [];
        $sevenDaysAgo = date('Y-m-d', strtotime('-6 days'));
        $today = date('Y-m-d');

        foreach ($planner as $dateKey => $dayData) {
            $d = (string) $dateKey;
            if ($d < $sevenDaysAgo || $d > $today) {
                continue;
            }
            $blocks = is_array($dayData['blocks'] ?? null) ? $dayData['blocks'] : (is_array($dayData) ? $dayData : []);
            foreach ($blocks as $b) {
                if (!is_array($b)) continue;
                $st = strtolower((string) ($b['status'] ?? ''));
                $isDone = (!empty($b['completed']) || $st === 'completed' || $st === 'done');
                $merged[] = (object) [
                    'is_completed'   => $isDone ? 1 : 0,
                    'mission_status' => $isDone ? 'Completed' : 'Pending',
                    'assigned_date'  => $d,
                ];
            }
        }

        return $merged;
    }
}
