<?php
namespace CNM\Dashboard\Modules\Dashboard\Services;

use CNM\Dashboard\Modules\Dashboard\Database\DashboardRepository;
use CNM\Dashboard\Contracts\CacheInterface;
use CNM\Dashboard\Modules\Dashboard\DTOs\DashboardDTO;
use Exception;

/**
 * Aggregator Service that collects read-model database snapshots and packages them into the DashboardDTO.
 * Enforces caching constraints and contains pure formatting/translation logic (no updates, no side-effects).
 */
class DashboardAggregatorService {
    protected DashboardRepository $repository;
    protected CacheInterface $cache;
    protected \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository;
    protected \CNM\Dashboard\Modules\TestManagement\Database\TestRepository $testRepository;

    protected \CNM\Dashboard\Modules\MissionEngine\Services\MissionService $missionService;

    /**
     * Constructor.
     *
     * @param DashboardRepository $repository
     * @param CacheInterface      $cache
     * @param \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository
     * @param \CNM\Dashboard\Modules\TestManagement\Database\TestRepository $testRepository
     * @param \CNM\Dashboard\Modules\MissionEngine\Services\MissionService $missionService
     */
    public function __construct(
        DashboardRepository $repository,
        CacheInterface $cache,
        \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository,
        \CNM\Dashboard\Modules\TestManagement\Database\TestRepository $testRepository,
        \CNM\Dashboard\Modules\MissionEngine\Services\MissionService $missionService
    ) {
        $this->repository = $repository;
        $this->cache = $cache;
        $this->brainDumpRepository = $brainDumpRepository;
        $this->testRepository = $testRepository;
        $this->missionService = $missionService;
    }

    /**
     * Retrieve aggregated student dashboard performance DTO, checking cache first.
     *
     * @param int $studentId
     * @return DashboardDTO
     */
    public function getDashboardData(int $studentId): DashboardDTO {
        if ($studentId <= 0) {
            return new DashboardDTO([
                'student_id' => 0,
                'telemetry_exists' => false,
                'tests_count' => 0,
                'focus_count' => 0,
                'missions_count' => 0,
                'readiness_score' => 0,
                'readiness_tier' => 'Getting Started',
                'stress_level' => 'N/A',
                'current_band' => 'Prediction Locked',
                'potential_band' => 'Insufficient Data',
                'potential_upgrade' => 'Insufficient Data',
                'predicted_rank_confidence' => 'Prediction Locked',
                'predicted_rank_trajectory' => 'Prediction Locked',
                'biggest_unlock_factor' => 'Continue building your academic profile.',
                'daily_missions' => [],
                'active_weaknesses' => [],
                'stress_history' => [],
                'weekly_missions_history' => [],
                'weekly_study_engagement' => [],
                'weekly_active_minutes' => 0,
                'consistency_rate' => 0,
                'recent_brain_dumps' => [],
                'streak_count' => 0,
                'freeze_cards_left' => 0,
                'readiness_history' => [],
                'subject_readiness' => [],
                'subject_test_counts' => [],
                'test_score_component' => 0,
                'mission_component' => 0,
                'consistency_component' => 0,
                'focus_component' => 0,
                'weakness_component' => 0,
            ]);
        }

        $cacheKey = "dashboard:{$studentId}";
        
        // 1. Check Transient Cache
        $cached = $this->cache->get($cacheKey);
        if ($cached instanceof DashboardDTO) {
            return $cached;
        }

        // 2. Fetch raw data from read-only Repository
        global $wpdb;
        $table_tests = $wpdb->prefix . 'cnm_test_scores';
        $table_focus = $wpdb->prefix . 'cnm_focus_sessions';
        $table_missions = $wpdb->prefix . 'cnm_daily_missions';
        $table_dumps = $wpdb->prefix . 'cnm_brain_dump_logs';
        $table_rewire = $wpdb->prefix . 'cnm_rewire_logs';
        $table_weakness = $wpdb->prefix . 'cnm_weakness_nodes';

        $testsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_tests} WHERE student_id = %d", $studentId));
        $focusCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_focus} WHERE student_id = %d", $studentId));
        $missionsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_missions} WHERE student_id = %d AND (is_completed = 1 OR mission_status = 'Completed')", $studentId));
        $dumpsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_dumps} WHERE student_id = %d", $studentId));
        $rewiresCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_rewire} WHERE student_id = %d", $studentId));
        $weaknessesCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_weakness} WHERE student_id = %d", $studentId));

        $telemetryExists = ($testsCount > 0 || $focusCount > 0 || $missionsCount > 0 || $dumpsCount > 0 || $rewiresCount > 0 || $weaknessesCount > 0);

        $isReadinessCalculated = true;
        $readinessDisplayText = null;
        $readinessExplanation = null;

        $readinessScore = 0;
        $readinessTier = 'Building';
        $stressLevel = 'Unknown';
        $testScoreComponent = 0;
        $missionComponent = 0;
        $consistencyComponent = 0;
        $focusComponent = 0;
        $weaknessComponent = 100;

        $confidenceScore = 0;
        $confidenceStatus = 'Collecting Data';
        $readinessUnlocked = false;
        $predictedRankUnlocked = false;
        $potentialRankUnlocked = false;

        // Use central StudyActivityService for active study days calculation
        $studyActivityService = cnm_app(\CNM\Dashboard\Services\StudyActivityService::class);
        $meaningfulDays = $studyActivityService->getMeaningfulStudyDays($studentId);
        $activeStudyDays = count($meaningfulDays);

        try {
            $readinessRow = $this->repository->getReadinessRow($studentId);
            if ($readinessRow) {
                $readinessScore = (int) ($readinessRow->readiness_score ?? 0);
                $readinessTier = (string) ($readinessRow->readiness_state ?? 'Building');
                $stressLevel = (string) ($readinessRow->stress_level ?? 'Unknown');
                $testScoreComponent = (int) ($readinessRow->test_score_component ?? 0);
                $missionComponent = (int) ($readinessRow->mission_component ?? 0);
                $consistencyComponent = (int) ($readinessRow->consistency_component ?? 0);
                $focusComponent = (int) ($readinessRow->focus_component ?? 0);
                $weaknessComponent = (int) ($readinessRow->weakness_component ?? 100);

                // Fetch new confidence & unlock columns
                $confidenceScore = (int) ($readinessRow->confidence_score ?? 0);
                $confidenceStatus = (string) ($readinessRow->confidence_status ?? 'Collecting Data');
                $readinessUnlocked = (bool) (!empty($readinessRow->is_unlocked));
                
                // Store readiness snapshot for readiness trend history chart
                $this->repository->storeReadinessSnapshot($studentId, $readinessScore);
            }
        } catch (Exception $e) {
            error_log("CNM Dashboard Aggregator - Readiness query fail: " . $e->getMessage());
        }

        if (!$telemetryExists) {
            $isReadinessCalculated = false;
            $readinessDisplayText = 'Not Calculated Yet';
            $readinessExplanation = 'Complete your first study activity to activate your RISE Score.';
            $readinessTier = 'Getting Started';
        }

        $currentBand = 'Prediction Locked';
        $potentialBand = 'Insufficient Data';
        $predictedRankConfidence = 'Prediction Locked';
        $predictedRankTrajectory = 'Prediction Locked';
        $biggestUnlockFactor = 'Continue building your academic profile.';
        $potentialUpgrade = 'Insufficient Data';
        
        if ($studentId > 0) {
            try {
                $rankRow = $this->repository->getRankRow($studentId);
                if ($rankRow) {
                    $currentBand = (string) ($rankRow->predicted_rank ?? 'Prediction Locked');
                    $potentialBand = (string) ($rankRow->potential_rank ?? 'Insufficient Data');
                    $predictedRankConfidence = (string) ($rankRow->prediction_confidence ?? 'Prediction Locked');
                    $predictedRankTrajectory = (string) ($rankRow->trajectory ?? 'Prediction Locked');
                    $biggestUnlockFactor = (string) ($rankRow->biggest_unlock_factor ?? 'Continue building your academic profile.');
                    $predictedRankUnlocked = (bool) (!empty($rankRow->predicted_rank_unlocked));
                    $potentialRankUnlocked = (bool) (!empty($rankRow->potential_rank_unlocked));

                    // Determine upgrade gap band offset
                    $potentialUpgrade = $this->calculatePotentialUpgrade($currentBand, $potentialBand);
                }
            } catch (Exception $e) {
                error_log("CNM Dashboard Aggregator - Rank query fail: " . $e->getMessage());
            }
        }

        $dailyMissions = [];
        try {
            $missionDTOs = $this->missionService->getDailyMissions($studentId, date('Y-m-d'));
            $dailyMissions = array_map(fn($m) => $m->toArray(), $missionDTOs);
        } catch (Exception $e) {
            error_log("CNM Dashboard Aggregator - Missions query fail: " . $e->getMessage());
        }

        $activeWeaknesses = [];
        try {
            $activeWeaknesses = $this->repository->getWeaknesses($studentId);
        } catch (Exception $e) {
            error_log("CNM Dashboard Aggregator - Weaknesses query fail: " . $e->getMessage());
        }

        // Fetch Real Analytics History records
        $stressHistory = [];
        $weeklyMissionsHistory = [];
        $weeklyStudyEngagement = [];
        $weeklyActiveMinutes = 0;
        $consistencyRate = 0;
        $recentBrainDumps = [];

        try {
            // A. Stress level history
            $stressHistoryRows = $this->brainDumpRepository->getWeeklyStressHistory($studentId);
            foreach ($stressHistoryRows as $row) {
                $stressHistory[$row['comp_date']] = $row['stress_level'];
            }

            // B. Weekly completed missions metrics
            $weeklyMissionsRows = $this->repository->getWeeklyMissionsHistory($studentId);
            foreach ($weeklyMissionsRows as $row) {
                $weeklyMissionsHistory[$row['comp_date']] = (int) $row['completed_count'];
            }

            // C. Weekly high-focus study duration
            $weeklyStudyEngagementRows = $this->repository->getWeeklyStudyEngagement($studentId);
            foreach ($weeklyStudyEngagementRows as $row) {
                $weeklyStudyEngagement[$row['comp_date']] = (int) $row['minutes'];
                $weeklyActiveMinutes += (int) $row['minutes'];
            }

            // D. Consistency progression rate
            $missionHistoryStats = $this->repository->getMissionsHistoryCounts($studentId, 7);
            $completedCount = (int) $missionHistoryStats['completed'];
            $totalCount = (int) $missionHistoryStats['assigned'];
            $consistencyRate = ($totalCount > 0) ? (int) round(($completedCount / $totalCount) * 100) : 0;

            // E. Reflection brain dumps logs
            $recentBrainDumps = $this->brainDumpRepository->getRecentDumps($studentId, 5);

        } catch (Exception $e) {
            error_log("CNM Dashboard Aggregator - Real analytics fail: " . $e->getMessage());
        }

        // Fetch user streak values
        $streakCount = 0;
        $freezeCardsLeft = 0;
        try {
            $appMissionService = cnm_app(\CNM\Dashboard\Contracts\MissionServiceInterface::class);
            $streakSummary = $appMissionService->getStreakSummary($studentId);
            $streakCount = $streakSummary->streakCount;
            $freezeCardsLeft = $streakSummary->freezeCardsLeft;
        } catch (Exception $e) {
            error_log("CNM Dashboard Aggregator - Streaks query fail: " . $e->getMessage());
        }

        // Fetch historical readiness snapshots list
        $readinessHistory = [];
        try {
            $readinessHistoryRows = $this->repository->getReadinessSnapshots($studentId);
            foreach ($readinessHistoryRows as $row) {
                $readinessHistory[$row['snapshot_date']] = (int) $row['readiness_score'];
            }
        } catch (Exception $e) {
            error_log("CNM Dashboard Aggregator - Readiness snapshots fail: " . $e->getMessage());
        }

        // Fetch subject readiness averages
        $subjectReadiness = [];
        $subjectTestCounts = [];
        try {
            $subjectStats = $this->testRepository->getStatsSummary($studentId);
            $breakdown = $subjectStats['subject_breakdown'] ?? [];
            foreach ($breakdown as $item) {
                $subjectName = $item['subject_name'] ?? '';
                if ($subjectName) {
                    $key = strtolower(trim($subjectName));
                    $subjectReadiness[$key] = (int) ($item['avg_percentage'] ?? 0);
                    $subjectTestCounts[$key] = (int) ($item['test_count'] ?? 0);
                }
            }
        } catch (Exception $e) {
            error_log("CNM Dashboard Aggregator - Subject readiness fail: " . $e->getMessage());
        }

        // 3. Instantiate DTO
        $dto = new DashboardDTO([
            'student_id' => $studentId,
            'total_xp' => cnm_app(\CNM\Dashboard\Services\XPService::class)->getTotalXP($studentId),
            'telemetry_exists' => $telemetryExists,
            'tests_count' => $testsCount,
            'focus_count' => $focusCount,
            'missions_count' => $missionsCount,
            'readiness_score' => $readinessScore,
            'readiness_tier' => $readinessTier,
            'stress_level' => $stressLevel,
            'current_band' => $currentBand,
            'potential_band' => $potentialBand,
            'potential_upgrade' => $potentialUpgrade,
            'predicted_rank_confidence' => $predictedRankConfidence,
            'predicted_rank_trajectory' => $predictedRankTrajectory,
            'biggest_unlock_factor' => $biggestUnlockFactor,
            'daily_missions' => $dailyMissions,
            'active_weaknesses' => $activeWeaknesses,
            'stress_history' => $stressHistory,
            'weekly_missions_history' => $weeklyMissionsHistory,
            'weekly_study_engagement' => $weeklyStudyEngagement,
            'weekly_active_minutes' => $weeklyActiveMinutes,
            'consistency_rate' => $consistencyRate,
            'recent_brain_dumps' => $recentBrainDumps,
            'streak_count' => $streakCount,
            'freeze_cards_left' => $freezeCardsLeft,
            'readiness_history' => $readinessHistory,
            'subject_readiness' => $subjectReadiness,
            'subject_test_counts' => $subjectTestCounts,
            'test_score_component' => $testScoreComponent,
            'mission_component' => $missionComponent,
            'consistency_component' => $consistencyComponent,
            'focus_component' => $focusComponent,
            'weakness_component' => $weaknessComponent,
            'is_readiness_calculated' => $isReadinessCalculated,
            'readiness_display_text' => $readinessDisplayText,
            'readiness_explanation' => $readinessExplanation,
            'confidence_score' => $confidenceScore,
            'confidence_status' => $confidenceStatus,
            'readiness_unlocked' => $readinessUnlocked,
            'predicted_rank_unlocked' => $predictedRankUnlocked,
            'potential_rank_unlocked' => $potentialRankUnlocked,
            'active_study_days' => $activeStudyDays,
            'calibration_status' => new \CNM\Dashboard\DTOs\CalibrationStatusDTO([
                'confidenceScore' => $confidenceScore,
                'confidenceStatus' => $confidenceStatus,
                'readinessUnlocked' => $readinessUnlocked,
                'predictedRankUnlocked' => $predictedRankUnlocked,
                'potentialRankUnlocked' => $potentialRankUnlocked,
                'activeStudyDays' => $activeStudyDays,
                'testsCompleted' => $testsCount,
                'focusSessionsCompleted' => $focusCount,
            ]),
        ]);

        // 4. Cache DTO with 60s TTL
        $this->cache->set($cacheKey, $dto, 60);

        return $dto;
    }

    /**
     * Map current and potential band names to index hierarchy and return standard upgrade message.
     *
     * @param string $currentBand
     * @param string $potentialBand
     * @return string
     */
    protected function calculatePotentialUpgrade(string $currentBand, string $potentialBand): string {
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

        $currentIndex = $bandsOrder[$currentBand] ?? 0;
        $potentialIndex = $bandsOrder[$potentialBand] ?? 0;

        $delta = $potentialIndex - $currentIndex;

        if ($delta <= 0) {
            return 'No Upgrade';
        }

        return $delta === 1 ? '1 Band Higher' : "{$delta} Bands Higher";
    }
}
