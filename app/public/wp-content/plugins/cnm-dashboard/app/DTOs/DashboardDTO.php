<?php
namespace CNM\Dashboard\DTOs;

/**
 * View Model mapping compiled and formatted values directly for presentation templates.
 */
class DashboardDTO {
    public int $studentId = 0;
    public ?array $courseProgress = [];
    public string $userName;
    public string $userRoleLabel;
    public string $greeting;
    public string $nextMissionTitle;
    public bool $hasActiveSession;
    public int $readinessScore;
    public string $readinessStatus;
    public int $streakCount;
    public bool $streakFrozen;
    public int $freezeCardsLeft;
    public int $totalMissions;
    public int $completedMissions;
    public array $missionsList;
    public array $weaknesses;
    public int $unreadNotifications;
    public array $notificationsList;
    public array $readinessHistory;
    public array $weeklyStudyEngagement;
    public int $weeklyActiveMinutes;
    public array $weeklyMissionsHistory;
    public int $totalXp;
    public ?string $lastActivity;
    public ?string $activeTool;
    public int $dailyFocusTime;
    public int $todayXp;
    public int $weeklyXp;
    public int $consistencyScore;
    public ?string $nextRecommendedAction;
    public ?string $lastSync;

    // Telemetry and Activity Indicators
    public bool $telemetryExists;
    public int $testsCount;
    public int $focusCount;
    public int $missionsCount;
    public bool $isReadinessCalculated;
    public ?string $readinessDisplayText;
    public ?string $readinessExplanation;

    // Confidence and Unlock states
    public int $confidenceScore;
    public string $confidenceStatus;
    public bool $readinessUnlocked;
    public bool $predictedRankUnlocked;
    public bool $potentialRankUnlocked;
    public int $activeStudyDays;
    public ?string $targetExam = null;
    public CalibrationStatusDTO $calibrationStatus;

    public function __construct(array $data) {
        $this->studentId = (int) ($data['studentId'] ?? $data['userId'] ?? get_current_user_id());
        $this->courseProgress = $data['courseProgress'] ?? [];
        $this->userName = $data['userName'] ?? '';
        $this->userRoleLabel = $data['userRoleLabel'] ?? '';
        $this->greeting = $data['greeting'] ?? '';
        $this->nextMissionTitle = $data['nextMissionTitle'] ?? 'No upcoming missions';
        $this->hasActiveSession = $data['hasActiveSession'] ?? false;
        $this->readinessScore = $data['readinessScore'] ?? 0;
        $this->readinessStatus = $data['readinessStatus'] ?? 'normal';
        $this->streakCount = $data['streakCount'] ?? 0;
        $this->streakFrozen = $data['streakFrozen'] ?? false;
        $this->freezeCardsLeft = $data['freezeCardsLeft'] ?? 0;
        $this->totalMissions = $data['totalMissions'] ?? 0;
        $this->completedMissions = $data['completedMissions'] ?? 0;
        $this->missionsList = $data['missionsList'] ?? [];
        $this->weaknesses = $data['weaknesses'] ?? [];
        $this->unreadNotifications = $data['unreadNotifications'] ?? 0;
        $this->notificationsList = $data['notificationsList'] ?? [];
        $this->readinessHistory = $data['readinessHistory'] ?? [];
        $this->weeklyStudyEngagement = $data['weeklyStudyEngagement'] ?? [];
        $this->weeklyActiveMinutes = $data['weeklyActiveMinutes'] ?? 0;
        $this->weeklyMissionsHistory = $data['weeklyMissionsHistory'] ?? [];
        $this->telemetryExists = $data['telemetryExists'] ?? false;
        $this->testsCount = $data['testsCount'] ?? 0;
        $this->focusCount = $data['focusCount'] ?? 0;
        $this->missionsCount = $data['missionsCount'] ?? 0;
        $this->isReadinessCalculated = (bool) ($data['isReadinessCalculated'] ?? true);
        $this->readinessDisplayText = $data['readinessDisplayText'] ?? null;
        $this->readinessExplanation = $data['readinessExplanation'] ?? null;
        $this->totalXp = (int) ($data['totalXp'] ?? 0);

        // Intelligence fields
        $this->lastActivity = $data['lastActivity'] ?? null;
        $this->activeTool = $data['activeTool'] ?? null;
        $this->dailyFocusTime = (int) ($data['dailyFocusTime'] ?? 0);
        $this->todayXp = (int) ($data['todayXp'] ?? 0);
        $this->weeklyXp = (int) ($data['weeklyXp'] ?? 0);
        $this->consistencyScore = (int) ($data['consistencyScore'] ?? 0);
        $this->nextRecommendedAction = $data['nextRecommendedAction'] ?? null;
        $this->lastSync = $data['lastSync'] ?? null;

        // Confidence and Unlocks
        $this->confidenceScore = (int) ($data['confidenceScore'] ?? 0);
        $this->confidenceStatus = (string) ($data['confidenceStatus'] ?? 'Collecting Data');
        $this->readinessUnlocked = (bool) ($data['readinessUnlocked'] ?? false);
        $this->predictedRankUnlocked = (bool) ($data['predictedRankUnlocked'] ?? false);
        $this->potentialRankUnlocked = (bool) ($data['potentialRankUnlocked'] ?? false);
        $this->activeStudyDays = (int) ($data['activeStudyDays'] ?? 0);
        $this->targetExam = isset($data['targetExam']) ? (string) $data['targetExam'] : ($data['target_exam'] ?? null);

        $this->calibrationStatus = $data['calibrationStatus'] ?? new CalibrationStatusDTO([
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
     * Helper to retrieve all data in array format for template extractions.
     */
    public function toArray(): array {
        return [
            'userName' => $this->userName,
            'userRoleLabel' => $this->userRoleLabel,
            'greeting' => $this->greeting,
            'nextMissionTitle' => $this->nextMissionTitle,
            'hasActiveSession' => $this->hasActiveSession,
            'readinessScore' => $this->readinessScore,
            'readinessStatus' => $this->readinessStatus,
            'streakCount' => $this->streakCount,
            'streakFrozen' => $this->streakFrozen,
            'freezeCardsLeft' => $this->freezeCardsLeft,
            'totalMissions' => $this->totalMissions,
            'completedMissions' => $this->completedMissions,
            'missionsList' => $this->missionsList,
            'weaknesses' => $this->weaknesses,
            'unreadNotifications' => $this->unreadNotifications,
            'notificationsList' => $this->notificationsList,
            'readinessHistory' => $this->readinessHistory,
            'weeklyStudyEngagement' => $this->weeklyStudyEngagement,
            'weeklyActiveMinutes' => $this->weeklyActiveMinutes,
            'weeklyMissionsHistory' => $this->weeklyMissionsHistory,
            'telemetryExists' => $this->telemetryExists,
            'testsCount' => $this->testsCount,
            'focusCount' => $this->focusCount,
            'missionsCount' => $this->missionsCount,
            'isReadinessCalculated' => $this->isReadinessCalculated,
            'readinessDisplayText' => $this->readinessDisplayText,
            'readinessExplanation' => $this->readinessExplanation,
            'confidenceScore' => $this->confidenceScore,
            'confidenceStatus' => $this->confidenceStatus,
            'readinessUnlocked' => $this->readinessUnlocked,
            'predictedRankUnlocked' => $this->predictedRankUnlocked,
            'potentialRankUnlocked' => $this->potentialRankUnlocked,
            'activeStudyDays' => $this->activeStudyDays,
            'targetExam' => $this->targetExam,
            'calibrationStatus' => $this->calibrationStatus,
            'totalXp' => $this->totalXp,
            'lastActivity' => $this->lastActivity,
            'activeTool' => $this->activeTool,
            'dailyFocusTime' => $this->dailyFocusTime,
            'todayXp' => $this->todayXp,
            'weeklyXp' => $this->weeklyXp,
            'consistencyScore' => $this->consistencyScore,
            'nextRecommendedAction' => $this->nextRecommendedAction,
            'lastSync' => $this->lastSync,
        ];
    }
}
