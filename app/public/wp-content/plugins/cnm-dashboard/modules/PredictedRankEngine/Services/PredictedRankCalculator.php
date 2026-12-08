<?php
namespace CNM\Dashboard\Modules\PredictedRankEngine\Services;

use CNM\Dashboard\Modules\PredictedRankEngine\Database\PredictedRankRepository;
use CNM\Dashboard\Services\Rise\CbtExamEngineService;
use Exception;

/**
 * Exam-Calibrated Predicted Rank Calculator.
 *
 * Key Scientific Guarantees:
 *  1. Replaces universal linear 0–100% rank bands with empirical exam-specific curves
 *     (`JEE_MAIN /300`, `JEE_ADVANCED /360`, `NEET /720`).
 *  2. Computes academic rank prediction STRICTLY from verified mock/CBT/rehearsal exam scores
 *     (`wp_cnm_test_scores`, `wp_cnm_cbt_attempts`, `wp_cnm_rise_rehearsal_attempts`).
 *  3. Exposes non-exam habit/readiness/XP momentum separately as `consistency_index` (never inflates academic rank!).
 *  4. Fixes `< 2` test stability bug (`0` stability points instead of `25/25` default stable).
 */
class PredictedRankCalculator {
    protected PredictedRankRepository $repository;
    protected array $config;

    public function __construct(PredictedRankRepository $repository) {
        $this->repository = $repository;
        $this->config = cnm_config('rank-thresholds') ?: [
            'weights' => [
                'readiness'     => 0.60,
                'test_strength' => 0.25,
                'trajectory'    => 0.15,
            ],
        ];
    }

    public function setConfig(array $config): void {
        $this->config = $config;
    }

    /**
     * Pure helper mapping a verified exam score percentage onto empirical exam-specific
     * NTA/IIT percentile & AIR rank bands (`JEE_MAIN /300`, `JEE_ADVANCED /360`, `NEET /720`).
     *
     * @return array{
     *   exam_stream:string,
     *   scaled_score:float,
     *   canonical_max_marks:float,
     *   estimated_percentile:float,
     *   estimated_air:int,
     *   estimated_air_band:string,
     *   predicted_rank:string,
     *   preparation_tier:string
     * }
     */
    public static function predictExamBandFromPercentage(string $examStream, float $scorePercentage): array {
        $pctRatio = max(-0.25, min(1.0, $scorePercentage / 100.0));
        $stream   = CbtExamEngineService::normalizeExamStream($examStream);
        $maxMarks = CbtExamEngineService::CANONICAL_MAX_MARKS[$stream] ?? 300.0;
        $marks    = round($pctRatio * $maxMarks, 2);

        $cal = CbtExamEngineService::estimateEmpiricalPercentile($stream, $marks, $maxMarks);
        $p   = (float) $cal['estimated_percentile'];

        $tier = self::mapPercentileToTier($p, $stream);
        $rankLabel = sprintf(
            '%s (%.2f %%ile · %s · Heuristic Estimate)',
            $cal['estimated_air_band'],
            $p,
            str_replace('_', ' ', $stream)
        );

        return [
            'exam_stream'          => $stream,
            'scaled_score'         => (float) $cal['scaled_score'],
            'canonical_max_marks'  => $maxMarks,
            'estimated_percentile' => $p,
            'estimated_air'        => (int) $cal['estimated_air'],
            'estimated_air_band'   => (string) $cal['estimated_air_band'],
            'heuristic_band'       => (string) $cal['estimated_air_band'],
            'predicted_rank'       => $rankLabel,
            'preparation_tier'     => $tier,
            'is_heuristic'         => true,
        ];
    }

    protected static function mapPercentileToTier(float $percentile, string $stream): string {
        if ($stream === 'JEE_ADVANCED') {
            if ($percentile >= 98.5) return 'Diamond';
            if ($percentile >= 95.0) return 'Platinum';
            if ($percentile >= 88.0) return 'Gold';
            if ($percentile >= 75.0) return 'Silver';
            return 'Bronze';
        }
        if ($stream === 'NEET') {
            if ($percentile >= 99.3) return 'Diamond';
            if ($percentile >= 97.5) return 'Platinum';
            if ($percentile >= 92.0) return 'Gold';
            if ($percentile >= 78.0) return 'Silver';
            return 'Bronze';
        }
        // JEE_MAIN
        if ($percentile >= 99.0) return 'Diamond';
        if ($percentile >= 97.0) return 'Platinum';
        if ($percentile >= 93.0) return 'Gold';
        if ($percentile >= 82.0) return 'Silver';
        return 'Bronze';
    }

    /**
     * Compute stability confidence points (0..25) strictly from verified test score variance.
     * Fixes the <2 test inflation bug: fewer than 2 tests ALWAYS yields 0 stability points.
     *
     * @param array<int, float> $verifiedPercentages
     */
    public static function computeTestStabilityPoints(array $verifiedPercentages): int {
        if (count($verifiedPercentages) < 2) {
            return 0;
        }
        $range = max($verifiedPercentages) - min($verifiedPercentages);
        if ($range < 10.0) {
            return 25;
        }
        if ($range <= 20.0) {
            return 15;
        }
        return 5;
    }

    /**
     * Resolve student's configured target exam stream (`JEE_MAIN`, `JEE_ADVANCED`, or `NEET`).
     */
    protected function resolveStudentExamStream(int $studentId): string {
        $raw = (string) (get_user_meta($studentId, 'cnm_target_exam', true) ?: '');
        if ($raw === '') {
            $raw = (string) (get_user_meta($studentId, 'target_exam', true) ?: 'JEE_MAIN');
        }
        return CbtExamEngineService::normalizeExamStream($raw);
    }

    /**
     * Collect all verified academic exam percentages across:
     *  - `wp_cnm_test_scores`
     *  - `wp_cnm_cbt_attempts` (submitted)
     *  - `wp_cnm_rise_rehearsal_attempts` (submitted / expired)
     *
     * @return array<int, array{pct:float, ts:int, source:string}>
     */
    protected function fetchVerifiedExamRecords(int $studentId, int $limit = 15): array {
        global $wpdb;
        $records = [];

        // 1. Canonical test scores via repository
        $legacyAttempts = $this->repository->getTestAttempts($studentId, $limit);
        foreach ($legacyAttempts as $a) {
            if (isset($a->score_percentage)) {
                $dt = (string) ($a->submitted_at ?? $a->attempt_date ?? '');
                $records[] = [
                    'pct'    => (float) $a->score_percentage,
                    'ts'     => $dt !== '' ? (strtotime($dt) ?: 0) : 0,
                    'source' => 'test_scores',
                ];
            }
        }

        // 2. Submitted NTA CBT attempts (`wp_cnm_cbt_attempts`)
        $cbtTable = $wpdb->prefix . 'cnm_cbt_attempts';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $cbtTable)) === $cbtTable) {
            $cbtRows = $wpdb->get_results($wpdb->prepare(
                "SELECT total_marks, max_marks, submitted_at
                 FROM {$cbtTable}
                 WHERE student_id = %d AND status = 'submitted' AND max_marks > 0
                 ORDER BY submitted_at DESC, id DESC
                 LIMIT %d",
                $studentId,
                $limit
            ), ARRAY_A) ?: [];
            foreach ($cbtRows as $r) {
                $pct = (((float) $r['total_marks']) / ((float) $r['max_marks'])) * 100.0;
                $records[] = [
                    'pct'    => round($pct, 2),
                    'ts'     => !empty($r['submitted_at']) ? (strtotime((string) $r['submitted_at']) ?: 0) : 0,
                    'source' => 'cbt',
                ];
            }
        }

        // 3. Submitted/Expired RISE Rehearsal attempts (`wp_cnm_rise_rehearsal_attempts`)
        $rehTable = $wpdb->prefix . 'cnm_rise_rehearsal_attempts';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rehTable)) === $rehTable) {
            $rehRows = $wpdb->get_results($wpdb->prepare(
                "SELECT score_obtained, max_score, submitted_at
                 FROM {$rehTable}
                 WHERE student_id = %d AND status IN ('submitted', 'expired') AND max_score > 0
                 ORDER BY submitted_at DESC, id DESC
                 LIMIT %d",
                $studentId,
                $limit
            ), ARRAY_A) ?: [];
            foreach ($rehRows as $r) {
                $pct = (((float) $r['score_obtained']) / ((float) $r['max_score'])) * 100.0;
                $records[] = [
                    'pct'    => round($pct, 2),
                    'ts'     => !empty($r['submitted_at']) ? (strtotime((string) $r['submitted_at']) ?: 0) : 0,
                    'source' => 'rise_rehearsal',
                ];
            }
        }

        usort($records, static fn($a, $b): int => $b['ts'] <=> $a['ts']);
        return array_slice($records, 0, $limit);
    }

    /**
     * Compute non-exam Consistency Index (0-100) from canonical `power_planner`,
     * focus sessions, meaningful study days, and 14-day XP momentum — STRICTLY SEPARATE from academic rank.
     */
    protected function computeConsistencyIndex(int $studentId, int $activeStudyDays, int $focusCount): int {
        global $wpdb;
        $plannerCompletionPct = 0.0;

        // Read canonical `power_planner` state from `wp_cnm_universal_tool_states`
        $utsTable = $wpdb->prefix . 'cnm_universal_tool_states';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $utsTable)) === $utsTable) {
            $rawJson = $wpdb->get_var($wpdb->prepare(
                "SELECT data FROM {$utsTable} WHERE student_id = %d AND tool_type = 'power_planner' ORDER BY updated_at DESC, id DESC LIMIT 1",
                $studentId
            ));
            if (is_string($rawJson) && $rawJson !== '') {
                $decoded = json_decode($rawJson, true);
                $planner = is_array($decoded['planner'] ?? null) ? $decoded['planner'] : [];
                $totalBlocks = 0;
                $doneBlocks  = 0;
                $cutoff = date('Y-m-d', strtotime('-14 days'));
                foreach ($planner as $dateKey => $dayData) {
                    if ((string) $dateKey < $cutoff) {
                        continue;
                    }
                    $blocks = is_array($dayData['blocks'] ?? null) ? $dayData['blocks'] : (is_array($dayData) ? $dayData : []);
                    foreach ($blocks as $b) {
                        if (!is_array($b)) continue;
                        $totalBlocks++;
                        $st = strtolower((string) ($b['status'] ?? ''));
                        if (!empty($b['completed']) || $st === 'completed' || $st === 'done') {
                            $doneBlocks++;
                        }
                    }
                }
                if ($totalBlocks > 0) {
                    $plannerCompletionPct = ($doneBlocks / $totalBlocks) * 100.0;
                }
            }
        }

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

        $studyDayScore = min(100.0, ($activeStudyDays / 14.0) * 100.0);
        $focusScore    = min(100.0, ($focusCount / 10.0) * 100.0);

        return max(0, min(100, (int) round(
            ($studyDayScore * 0.40) +
            ($plannerCompletionPct * 0.25) +
            ($focusScore * 0.20) +
            ($xpMomentumScore * 0.15)
        )));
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
                'student_id'              => 0,
                'exam_stream'             => 'JEE_MAIN',
                'predicted_rank'          => 'Prediction Locked',
                'preparation_tier'        => 'Bronze',
                'potential_rank'          => 'Insufficient Data',
                'potential_tier'          => 'Bronze',
                'progress_percentage'     => 0,
                'academic_score_pct'      => 0.0,
                'estimated_percentile'    => null,
                'estimated_air_band'      => 'Insufficient Data',
                'consistency_index'       => 0,
                'verified_exam_count'     => 0,
                'stability_points'        => 0,
                'trajectory'              => 'Prediction Locked',
                'strongest_driver'        => 'N/A',
                'biggest_rank_risk'       => 'No verified mock exam data recorded yet',
                'prediction_explanation'  => 'Complete verified CBT or mock tests to unlock your exam-calibrated rank projection.',
                'rank_score'              => 0,
                'prediction_confidence'   => 'Prediction Locked',
                'confidence_label'        => 'Locked (< 3 mocks)',
                'sample_size'             => 0,
                'sample_size_label'       => 'Estimate · based on 0 mocks',
                'heuristic_band'          => 'Insufficient Data',
                'is_heuristic'            => true,
                'last_calculated_at'      => current_time('mysql'),
            ];
        }

        global $wpdb;
        $table_focus = $wpdb->prefix . 'cnm_focus_sessions';

        $examStream      = $this->resolveStudentExamStream($studentId);
        $verifiedRecords = $this->fetchVerifiedExamRecords($studentId, 15);
        $attemptsCount   = count($verifiedRecords);
        $focusCount      = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_focus} WHERE student_id = %d", $studentId));

        $studyActivityService = cnm_app(\CNM\Dashboard\Services\StudyActivityService::class);
        $meaningfulDays  = $studyActivityService ? $studyActivityService->getMeaningfulStudyDays($studentId) : [];
        $activeStudyDays = count($meaningfulDays);

        // Separate non-exam habit/XP momentum metric
        $consistencyIndex = $this->computeConsistencyIndex($studentId, $activeStudyDays, $focusCount);

        $predictedRankUnlocked = ($attemptsCount >= 3) ? 1 : 0;

        if (!$predictedRankUnlocked) {
            return [
                'student_id'              => $studentId,
                'exam_stream'             => $examStream,
                'predicted_rank'          => 'Insufficient Data For Prediction',
                'preparation_tier'        => 'Locked',
                'potential_rank'          => 'More verified mock tests required',
                'potential_tier'          => 'Locked',
                'progress_percentage'     => 0,
                'academic_score_pct'      => $attemptsCount > 0 ? round(array_sum(array_column($verifiedRecords, 'pct')) / $attemptsCount, 1) : 0.0,
                'estimated_percentile'    => null,
                'estimated_air_band'      => 'Locked (<3 verified mocks)',
                'consistency_index'       => $consistencyIndex,
                'verified_exam_count'     => $attemptsCount,
                'stability_points'        => self::computeTestStabilityPoints(array_column($verifiedRecords, 'pct')),
                'trajectory'              => 'Prediction Locked',
                'strongest_driver'        => 'N/A',
                'biggest_rank_risk'       => 'Insufficient verified mock test evidence',
                'prediction_explanation'  => 'Predicted Rank requires at least 3 verified CBT/mock exam scores. Habit consistency is tracked separately as Consistency Index.',
                'rank_score'              => 0,
                'prediction_confidence'   => 'Prediction Locked',
                'confidence_label'        => 'Locked (< 3 mocks)',
                'sample_size'             => $attemptsCount,
                'sample_size_label'       => sprintf('Estimate · based on %d %s', $attemptsCount, $attemptsCount === 1 ? 'mock' : 'mocks'),
                'heuristic_band'          => 'Locked (< 3 verified mocks)',
                'is_heuristic'            => true,
                'predicted_rank_unlocked' => 0,
                'potential_rank_unlocked' => 0,
                'last_calculated_at'      => current_time('mysql'),
            ];
        }

        // 1. Academic Rank strictly from verified mock/CBT/rehearsal exam scores (recent 5 weighted cleanly)
        $recentSlice = array_slice($verifiedRecords, 0, 5);
        $recentPcts  = array_column($recentSlice, 'pct');
        $academicScorePct = round(array_sum($recentPcts) / count($recentPcts), 2);

        // 2. Calibrate academic percentage onto empirical exam-specific curve (`JEE_MAIN /300`, `JEE_ADVANCED /360`, `NEET /720`)
        $calibrated      = self::predictExamBandFromPercentage($examStream, $academicScorePct);
        $predictedRank   = $calibrated['predicted_rank'];
        $preparationTier = $calibrated['preparation_tier'];
        $estPercentile   = $calibrated['estimated_percentile'];

        // Potential band: realistic +10% academic improvement ceiling on same empirical curve
        $potentialCal    = self::predictExamBandFromPercentage($examStream, min(100.0, $academicScorePct + 10.0));

        // 3. Academic score trajectory from verified tests (newest vs older half)
        $diff = 0.0;
        if (count($recentPcts) >= 2) {
            $diff = $recentPcts[0] - $recentPcts[count($recentPcts) - 1];
        }
        if ($diff >= 5.0) {
            $trajectory = 'Improving';
        } elseif ($diff <= -5.0) {
            $trajectory = 'Declining';
        } else {
            $trajectory = 'Stable';
        }

        // 4. Honest Prediction Confidence (0-100): ZERO stability bonus if <2 verified exams!
        $confPoints = 0;
        if ($attemptsCount >= 7) {
            $confPoints += 35;
        } elseif ($attemptsCount >= 5) {
            $confPoints += 25;
        } elseif ($attemptsCount >= 3) {
            $confPoints += 15;
        }

        $stabilityPoints = self::computeTestStabilityPoints($recentPcts);
        $confPoints += $stabilityPoints;

        $readinessHistory = $this->repository->getRecentReadinessHistory($studentId, 7);
        $histCount = count($readinessHistory);
        if ($histCount >= 7) {
            $confPoints += 20;
        } elseif ($histCount >= 3) {
            $confPoints += 10;
        }

        $latestActivity = $this->repository->getLatestActivityTimestamp($studentId);
        if ($latestActivity) {
            $diffDays = (time() - strtotime($latestActivity)) / 86400;
            if ($diffDays <= 3) {
                $confPoints += 20;
            } elseif ($diffDays <= 7) {
                $confPoints += 10;
            }
        }

        if ($confPoints >= 75) {
            $predictionConfidence = 'High';
        } elseif ($confPoints >= 45) {
            $predictionConfidence = 'Medium';
        } else {
            $predictionConfidence = 'Low';
        }

        $strongestDriver = ($academicScorePct >= 65.0)
            ? 'Verified mock exam accuracy'
            : (($consistencyIndex >= 70) ? 'Consistent study routine (tracked separately)' : 'Building exam attempt baseline');

        $biggestRankRisk = ($academicScorePct < 55.0)
            ? 'Verified mock exam score gap'
            : (($stabilityPoints <= 5) ? 'High score volatility across recent mocks' : 'Sustain full-length mock cadence');

        $sampleSizeLabel = sprintf(
            'Estimate · based on %d %s',
            $attemptsCount,
            $attemptsCount === 1 ? 'mock' : 'mocks'
        );
        $confidenceLabel = $predictionConfidence . ' Confidence';
        $predictionExplanation = sprintf(
            '%s (%s): avg %.1f%%, calibrated to %.1f/%d on the heuristic %s curve -> %s. Non-exam habits and XP are tracked separately (Consistency Index: %d/100).',
            $sampleSizeLabel,
            $confidenceLabel,
            $academicScorePct,
            $calibrated['scaled_score'],
            (int) $calibrated['canonical_max_marks'],
            str_replace('_', ' ', $examStream),
            $predictedRank,
            $consistencyIndex
        );

        $rankScore = max(0, min(100, (int) round($estPercentile)));

        return [
            'student_id'              => $studentId,
            'exam_stream'             => $examStream,
            'predicted_rank'          => $predictedRank,
            'heuristic_band'          => $calibrated['estimated_air_band'],
            'preparation_tier'        => $preparationTier,
            'potential_rank'          => $potentialCal['predicted_rank'],
            'potential_tier'          => $potentialCal['preparation_tier'],
            'progress_percentage'     => $rankScore,
            'academic_score_pct'      => $academicScorePct,
            'estimated_percentile'    => $estPercentile,
            'estimated_air_band'      => $calibrated['estimated_air_band'],
            'consistency_index'       => $consistencyIndex,
            'verified_exam_count'     => $attemptsCount,
            'sample_size'             => $attemptsCount,
            'sample_size_label'       => $sampleSizeLabel,
            'stability_points'        => $stabilityPoints,
            'trajectory'              => $trajectory,
            'strongest_driver'        => $strongestDriver,
            'biggest_rank_risk'       => $biggestRankRisk,
            'prediction_explanation'  => $predictionExplanation,
            'rank_score'              => $rankScore,
            'prediction_confidence'   => $predictionConfidence,
            'confidence_label'        => $confidenceLabel,
            'is_heuristic'            => true,
            'predicted_rank_unlocked' => 1,
            'last_calculated_at'      => current_time('mysql'),
        ];
    }

    /**
     * Transparent read-only breakdown separating academic rank inputs from non-exam consistency momentum.
     *
     * @return array<string, mixed>
     */
    public function getTransparentBreakdown(int $studentId): array {
        $xpEngine = class_exists(\CNM\Dashboard\Services\Gamification\UnifiedXPEngine::class)
            ? new \CNM\Dashboard\Services\Gamification\UnifiedXPEngine()
            : null;
        $momentum = $xpEngine ? $xpEngine->computeBalancedMomentum($studentId) : [
            'xp_momentum_score'         => 0,
            'marks_reclaimed'           => 0,
            'estimated_rank_lift_spots' => 0,
            'pillars'                   => [],
        ];
        $bugStats = $xpEngine ? $xpEngine->getBugSquashStats($studentId) : ['total' => 0, 'squashed' => 0, 'ratio' => 0.0];

        return [
            'academic_rank_weights' => [
                'verified_mock_and_cbt_scores_pct' => 100,
                'non_exam_habit_or_xp_pct'         => 0,
            ],
            'consistency_index_note'    => 'Habits, planner completion, focus blocks, and XP are tracked separately as Consistency Index and never inflate academic percentile.',
            'xp_momentum'               => $momentum,
            'bug_squash_stats'          => $bugStats,
            'marks_reclaimed'           => (int) ($momentum['marks_reclaimed'] ?? 0),
            'estimated_rank_lift_spots' => (int) ($momentum['estimated_rank_lift_spots'] ?? 0),
        ];
    }
}
