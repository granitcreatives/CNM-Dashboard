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

        // 2. Load from Dashboard Snapshot Table
        global $wpdb;
        $table_snapshot = $wpdb->prefix . 'cnm_dashboard_snapshot';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_snapshot} WHERE student_id = %d LIMIT 1", $studentId));

        if (!$row) {
            // Lazy load/compile snapshot via RuntimeEngine
            $runtime = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);
            if ($runtime) {
                $runtime->updateDashboardSnapshot($studentId);
                $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_snapshot} WHERE student_id = %d LIMIT 1", $studentId));
            }
        }

        if (!$row) {
            // Fallback to empty DTO if snapshot compile fails
            return new DashboardDTO(['student_id' => $studentId]);
        }

        // Parse JSON fields
        $dailyMissions = $row->todays_missions ? json_decode($row->todays_missions, true) : [];
        $activeFocus = $row->active_focus_session ? json_decode($row->active_focus_session, true) : null;
        $latestDump = $row->latest_brain_dump ? json_decode($row->latest_brain_dump, true) : null;
        $notifications = $row->notifications ? json_decode($row->notifications, true) : [];

        // Count totals
        $testsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId));
        $focusCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_focus_sessions WHERE student_id = %d", $studentId));
        $missionsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_daily_missions WHERE student_id = %d AND (is_completed = 1 OR mission_status = 'Completed')", $studentId));

        $studyActivityService = cnm_app(\CNM\Dashboard\Services\StudyActivityService::class);
        $meaningfulDays = $studyActivityService->getMeaningfulStudyDays($studentId);
        $activeStudyDays = count($meaningfulDays);

        // Fetch rank properties
        $predictedRankConfidence = 'Low';
        $predictedRankTrajectory = 'Stable';
        $biggestUnlockFactor = 'N/A';
        $predictedRankUnlocked = false;
        $potentialRankUnlocked = false;

        $rankRow = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_rank_states WHERE student_id = %d LIMIT 1", $studentId));
        if ($rankRow) {
            $predictedRankConfidence = $rankRow->prediction_confidence ?? 'Low';
            $predictedRankTrajectory = $rankRow->trajectory ?? 'Stable';
            $biggestUnlockFactor = $rankRow->biggest_unlock_factor ?? 'N/A';
            $predictedRankUnlocked = (bool) (!empty($rankRow->predicted_rank_unlocked));
            $potentialRankUnlocked = (bool) (!empty($rankRow->potential_rank_unlocked));
        }

        $readinessUnlocked = false;
        $confidenceScore = 0;
        $confidenceStatus = 'Collecting Data';

        $readinessRow = $wpdb->get_row($wpdb->prepare("SELECT is_unlocked, confidence_score, confidence_status FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d LIMIT 1", $studentId));
        if ($readinessRow) {
            $readinessUnlocked = (bool) (!empty($readinessRow->is_unlocked));
            $confidenceScore = (int) ($readinessRow->confidence_score ?? 0);
            $confidenceStatus = $readinessRow->confidence_status ?? 'Collecting Data';
        }

        // Active weaknesses
        $activeWeaknesses = $this->repository->getWeaknesses($studentId);

        // Histories & engagement (query only if snapshot has no metrics or as quick summary)
        $stressHistory = [];
        $weeklyMissionsHistory = [];
        $weeklyStudyEngagement = [];
        $weeklyActiveMinutes = 0;
        $consistencyRate = 0;
        $recentBrainDumps = $latestDump ? [[
            'reflection_text' => $latestDump['reflection_text'] ?? '',
            'stress_level' => $latestDump['stress_level'] ?? 'Medium',
            'logged_at' => $latestDump['logged_at'] ?? $row->updated_at
        ]] : [];

        // Aggregate history trend stats in a single fast execution
        try {
            $weeklyMissionsRows = $this->repository->getWeeklyMissionsHistory($studentId);
            foreach ($weeklyMissionsRows as $r) {
                $weeklyMissionsHistory[$r['comp_date']] = (int) $r['completed_count'];
            }
            $weeklyStudyEngagementRows = $this->repository->getWeeklyStudyEngagement($studentId);
            foreach ($weeklyStudyEngagementRows as $r) {
                $weeklyStudyEngagement[$r['comp_date']] = (int) $r['minutes'];
                $weeklyActiveMinutes += (int) $r['minutes'];
            }
            $missionHistoryStats = $this->repository->getMissionsHistoryCounts($studentId, 7);
            $consistencyRate = ($missionHistoryStats['assigned'] > 0) ? (int) round(($missionHistoryStats['completed'] / $missionHistoryStats['assigned']) * 100) : 0;
        } catch (Exception $e) {
            error_log("CNM Dashboard Aggregator Snapshot - Histories fetch warning: " . $e->getMessage());
        }

        $streakCount = (int) $row->streak;
        $freezeCardsLeft = (int) $wpdb->get_var($wpdb->prepare("SELECT freeze_tokens FROM {$wpdb->prefix}cnm_streaks WHERE student_id = %d LIMIT 1", $studentId));

        $dto = new DashboardDTO([
            'student_id' => $studentId,
            'total_xp' => (int) $row->xp_total,
            'telemetry_exists' => ($testsCount > 0 || $focusCount > 0 || $missionsCount > 0),
            'tests_count' => $testsCount,
            'focus_count' => $focusCount,
            'missions_count' => $missionsCount,
            'readiness_score' => (int) $row->readiness_score,
            'readiness_tier' => $row->readiness_state,
            'stress_level' => $latestDump['stress_level'] ?? 'Medium',
            'current_band' => $row->predicted_rank,
            'potential_band' => $row->potential_rank,
            'potential_upgrade' => $this->calculatePotentialUpgrade($row->predicted_rank, $row->potential_rank),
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
            'readiness_history' => [],
            'subject_readiness' => [],
            'subject_test_counts' => [],
            'test_score_component' => 0,
            'mission_component' => 0,
            'consistency_component' => 0,
            'focus_component' => 0,
            'weakness_component' => 0,
            'is_readiness_calculated' => ($testsCount > 0 || $focusCount > 0),
            'readiness_display_text' => null,
            'readiness_explanation' => null,
            'confidence_score' => $confidenceScore,
            'confidence_status' => $confidenceStatus,
            'readiness_unlocked' => $readinessUnlocked,
            'predicted_rank_unlocked' => $predictedRankUnlocked,
            'potential_rank_unlocked' => $potentialRankUnlocked,
            'active_study_days' => $activeStudyDays,
            
            // Intelligence properties
            'lastActivity' => $row->last_activity ?? null,
            'activeTool' => $row->active_tool ?? null,
            'dailyFocusTime' => (int) ($row->daily_focus_time ?? 0),
            'todayXp' => (int) ($row->today_xp ?? 0),
            'weeklyXp' => (int) ($row->weekly_xp ?? 0),
            'consistencyScore' => (int) ($row->consistency_score ?? 0),
            'nextRecommendedAction' => $row->next_recommended_action ?? null,
            'lastSync' => $row->last_sync ?? null,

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
