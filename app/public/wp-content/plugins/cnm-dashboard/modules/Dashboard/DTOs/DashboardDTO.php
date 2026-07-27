<?php
namespace CNM\Dashboard\Modules\Dashboard\DTOs;

/**
 * Data Transfer Object containing view-ready Student Dashboard performance snapshot.
 */
class DashboardDTO {
    public int $studentId;
    public string $userName;
    public string $userRoleLabel;
    
    // Hero Section
    public int $readinessScore;
    public string $readinessTier;
    public string $stressLevel;
    public bool $isReadinessCalculated;
    public ?string $readinessDisplayText;
    public ?string $readinessExplanation;
    
    // Predicted Rank
    public string $currentBand;
    public string $predictedRankConfidence;
    public string $predictedRankTrajectory;
    
    // Potential Rank
    public string $potentialBand;
    public string $potentialUpgrade;
    public string $biggestUnlockFactor;
    
    // Daily Missions
    public array $dailyMissions;
    
    // Weakness Radar
    public array $activeWeaknesses;
    public array $weaknesses;

    // V3 Real Analytics
    public array $stressHistory;
    public array $weeklyMissionsHistory;
    public array $weeklyStudyEngagement;
    public int $weeklyActiveMinutes;
    public int $consistencyRate;
    public array $recentBrainDumps;
    public int $streakCount;
    public int $freezeCardsLeft;
    public array $readinessHistory;
    public array $subjectReadiness;
    public array $subjectTestCounts;
    public int $testScoreComponent;
    public int $missionComponent;
    public int $consistencyComponent;
    public int $focusComponent;
    public int $weaknessComponent;

    // Telemetry and Activity Indicators
    public bool $telemetryExists;
    public int $testsCount;
    public int $focusCount;
    public int $missionsCount;

    // Confidence and Unlock flags
    public int $confidenceScore;
    public string $confidenceStatus;
    public bool $readinessUnlocked;
    public bool $predictedRankUnlocked;
    public bool $potentialRankUnlocked;
    public int $activeStudyDays;
    public int $totalXp;
    public \CNM\Dashboard\DTOs\CalibrationStatusDTO $calibrationStatus;

    /**
     * Constructor.
     *
     * @param array $data Raw aggregated dataset.
     */
    public function __construct(array $data) {
        $this->studentId = (int) ($data['student_id'] ?? 0);
        $this->userName = (string) ($data['userName'] ?? 'Student');
        $this->userRoleLabel = (string) ($data['userRoleLabel'] ?? 'Student Member');
        
        $this->telemetryExists = (bool) ($data['telemetry_exists'] ?? false);
        $this->testsCount = (int) ($data['tests_count'] ?? 0);
        $this->focusCount = (int) ($data['focus_count'] ?? 0);
        $this->missionsCount = (int) ($data['missions_count'] ?? 0);
        
        $this->readinessScore = (int) ($data['readiness_score'] ?? 0);
        $this->readinessTier = (string) ($data['readiness_tier'] ?? 'Building');
        $this->stressLevel = (string) ($data['stress_level'] ?? 'Unknown');
        $this->isReadinessCalculated = (bool) ($data['is_readiness_calculated'] ?? true);
        $this->readinessDisplayText = $data['readiness_display_text'] ?? null;
        $this->readinessExplanation = $data['readiness_explanation'] ?? null;
        
        $this->currentBand = (string) ($data['current_band'] ?? 'Foundation Band (Top 50%+)');
        $this->predictedRankConfidence = (string) ($data['predicted_rank_confidence'] ?? 'Low');
        $this->predictedRankTrajectory = (string) ($data['predicted_rank_trajectory'] ?? 'Stable');
        
        $this->potentialBand = (string) ($data['potential_band'] ?? 'Foundation Band (Top 50%+)');
        $this->potentialUpgrade = (string) ($data['potential_upgrade'] ?? 'No Upgrade');
        $this->biggestUnlockFactor = (string) ($data['biggest_unlock_factor'] ?? 'N/A');
        
        $this->dailyMissions = (array) ($data['daily_missions'] ?? []);
        $this->activeWeaknesses = (array) ($data['active_weaknesses'] ?? []);
        $this->weaknesses = [];
        foreach ($this->activeWeaknesses as $w) {
            $this->weaknesses[] = [
                'topic_name'     => $w['sub_topic_name'] ?? ($w['topic_name'] ?? ''),
                'score'          => (int) ($w['accuracy'] ?? 0),
                'severity_level' => strtolower($w['severity'] ?? 'medium'),
                'gravity'        => (int) ($w['gravity'] ?? 0),
            ];
        }

        // V3 Real Analytics Mappings
        $this->stressHistory = (array) ($data['stress_history'] ?? []);
        $this->weeklyMissionsHistory = (array) ($data['weekly_missions_history'] ?? []);
        $this->weeklyStudyEngagement = (array) ($data['weekly_study_engagement'] ?? []);
        $this->weeklyActiveMinutes = (int) ($data['weekly_active_minutes'] ?? 0);
        $this->consistencyRate = (int) ($data['consistency_rate'] ?? 0);
        $this->recentBrainDumps = (array) ($data['recent_brain_dumps'] ?? []);
        $this->streakCount = (int) ($data['streak_count'] ?? 0);
        $this->freezeCardsLeft = (int) ($data['freeze_cards_left'] ?? 0);
        $this->readinessHistory = (array) ($data['readiness_history'] ?? []);
        $this->subjectReadiness = (array) ($data['subject_readiness'] ?? []);
        $this->subjectTestCounts = (array) ($data['subject_test_counts'] ?? []);
        $this->testScoreComponent = (int) ($data['test_score_component'] ?? 0);
        $this->missionComponent = (int) ($data['mission_component'] ?? 0);
        $this->consistencyComponent = (int) ($data['consistency_component'] ?? 0);
        $this->focusComponent = (int) ($data['focus_component'] ?? 0);
        $this->weaknessComponent = (int) ($data['weakness_component'] ?? 0);

        // Confidence and Unlocks
        $this->confidenceScore = (int) ($data['confidence_score'] ?? 0);
        $this->confidenceStatus = (string) ($data['confidence_status'] ?? 'Collecting Data');
        $this->readinessUnlocked = (bool) ($data['readiness_unlocked'] ?? false);
        $this->predictedRankUnlocked = (bool) ($data['predicted_rank_unlocked'] ?? false);
        $this->potentialRankUnlocked = (bool) ($data['potential_rank_unlocked'] ?? false);
        $this->activeStudyDays = (int) ($data['active_study_days'] ?? 0);
        $this->totalXp = (int) ($data['total_xp'] ?? 0);
        
        $this->calibrationStatus = $data['calibration_status'] ?? new \CNM\Dashboard\DTOs\CalibrationStatusDTO([
            'confidenceScore' => $this->confidenceScore,
            'confidenceStatus' => $this->confidenceStatus,
            'readinessUnlocked' => $this->readinessUnlocked,
            'predictedRankUnlocked' => $this->predictedRankUnlocked,
            'potentialRankUnlocked' => $this->potentialRankUnlocked,
            'activeStudyDays' => $this->activeStudyDays,
            'testsCompleted' => $this->testsCount,
            'focusSessionsCompleted' => $this->focusCount,
        ]);
    }

    /**
     * Convert DTO values to a simple array.
     *
     * @return array
     */
    public function toArray(): array {
        return [
            'student_id' => $this->studentId,
            'userName' => $this->userName,
            'userRoleLabel' => $this->userRoleLabel,
            'readiness_score' => $this->readinessScore,
            'readiness_tier' => $this->readinessTier,
            'stress_level' => $this->stressLevel,
            'current_band' => $this->currentBand,
            'predicted_rank_confidence' => $this->predictedRankConfidence,
            'predicted_rank_trajectory' => $this->predictedRankTrajectory,
            'potential_band' => $this->potentialBand,
            'potential_upgrade' => $this->potentialUpgrade,
            'biggest_unlock_factor' => $this->biggestUnlockFactor,
            'daily_missions' => $this->dailyMissions,
            'active_weaknesses' => $this->activeWeaknesses,
            'weaknesses' => $this->weaknesses,
            'stress_history' => $this->stressHistory,
            'weekly_missions_history' => $this->weeklyMissionsHistory,
            'weekly_study_engagement' => $this->weeklyStudyEngagement,
            'weekly_active_minutes' => $this->weeklyActiveMinutes,
            'consistency_rate' => $this->consistencyRate,
            'recent_brain_dumps' => $this->recentBrainDumps,
            'streak_count' => $this->streakCount,
            'freeze_cards_left' => $this->freezeCardsLeft,
            'readiness_history' => $this->readinessHistory,
            'subject_readiness' => $this->subjectReadiness,
            'subject_test_counts' => $this->subjectTestCounts,
            'test_score_component' => $this->testScoreComponent,
            'mission_component' => $this->missionComponent,
            'consistency_component' => $this->consistencyComponent,
            'focus_component' => $this->focusComponent,
            'weakness_component' => $this->weaknessComponent,
            'telemetry_exists' => $this->telemetryExists,
            'tests_count' => $this->testsCount,
            'focus_count' => $this->focusCount,
            'missions_count' => $this->missionsCount,
            'is_readiness_calculated' => $this->isReadinessCalculated,
            'readiness_display_text' => $this->readinessDisplayText,
            'readiness_explanation' => $this->readinessExplanation,
            'confidence_score' => $this->confidenceScore,
            'confidence_status' => $this->confidenceStatus,
            'readiness_unlocked' => $this->readinessUnlocked,
            'predicted_rank_unlocked' => $this->predictedRankUnlocked,
            'potential_rank_unlocked' => $this->potentialRankUnlocked,
            'active_study_days' => $this->activeStudyDays,
            'total_xp' => $this->totalXp,
            'calibration_status' => $this->calibrationStatus,
        ];
    }
}
