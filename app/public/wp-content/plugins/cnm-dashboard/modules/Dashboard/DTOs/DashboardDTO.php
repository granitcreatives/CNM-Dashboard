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
    public ?int $readinessScore = null;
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
    public ?array $latestBrainDump = null;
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

    // Command Center Intelligence & Cross-Module Telemetry Properties
    public array $recentWins = [];
    public string $systemStatus = 'DATA COLLECTION';
    public array $nextBestAction = [];
    public string $systemHealthStatus = 'NO ACTIVE SIGNAL';

    // Expanded REFOCUS / REWIRE / RISE Telemetry
    public array $subjectBreakdown = [];
    public ?string $strongestSubject = null;
    public ?string $weakestSubject = null;
    public ?int $cognitiveBugsCount = null;
    public ?string $identityStatement = null;
    public ?int $panicScore = null;
    public ?string $panicPrimaryTrigger = null;
    public ?int $fearCount = null;
    public int $totalWinsCount = 0;
    public int $totalXpSum = 0;
    public int $todayMissionsAssigned = 0;
    public int $todayMissionsCompleted = 0;
    public array $systemActions = [];
    public array $availability = [];

    // Confidence and Unlock flags
    public int $confidenceScore;
    public string $confidenceStatus;
    public bool $readinessUnlocked;
    public bool $predictedRankUnlocked;
    public bool $potentialRankUnlocked;
    public int $activeStudyDays;
    public int $totalXp;
    public \CNM\Dashboard\DTOs\CalibrationStatusDTO $calibrationStatus;
    public array $courseProgress = [];

    // Phase 1: Shared Shell + Today Authoritative Properties
    public array $entitledPrograms = [];
    public int $entitledCount = 0;
    public string $configuredDate = '';
    public string $configuredDateFormatted = '';
    public array $dueReviewItems = [];
    public ?array $savedLessonProgress = null;
    public ?array $startingLesson = null;
    public ?array $nextLiveSession = null;
    public array $todayPlannedTasks = [];
    public ?array $refocusPlan = null;
    public ?string $targetExam = null;
    public ?string $academicClass = null;
    public ?string $mentorName = null;
    public ?array $recentReviewedItem = null;
    public array $accessibleCourses = [];
    public int $weeklyPracticeDays = 0;
    public int $weeklyTotalDays = 7;
    public int $weeklyPlannedSessions = 0;
    public int $weeklyCompletedSessions = 0;
    public int $weeklyCompleted = 0;
    public int $weeklyPlanned = 7;
    public float $weeklyScheduledHours = 0.0;
    public ?array $weeklySubjectMix = null;
    public int $weeklySubjectTotalMinutes = 0;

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
        
        $this->recentWins = (array) ($data['recent_wins'] ?? []);
        $this->systemStatus = (string) ($data['system_status'] ?? 'DATA COLLECTION');
        $this->nextBestAction = (array) ($data['next_best_action'] ?? []);
        $this->systemHealthStatus = (string) ($data['system_health_status'] ?? 'NO ACTIVE SIGNAL');
        
        // Expanded Telemetry Mappings
        $this->subjectBreakdown = (array) ($data['subject_breakdown'] ?? []);
        $this->strongestSubject = $data['strongest_subject'] ?? null;
        $this->weakestSubject = $data['weakest_subject'] ?? null;
        $this->cognitiveBugsCount = array_key_exists('cognitive_bugs_count', $data) && $data['cognitive_bugs_count'] !== null ? (int)$data['cognitive_bugs_count'] : null;
        $this->identityStatement = $data['identity_statement'] ?? null;
        $this->panicScore = array_key_exists('panic_score', $data) && $data['panic_score'] !== null ? (int)$data['panic_score'] : null;
        $this->panicPrimaryTrigger = $data['panic_primary_trigger'] ?? null;
        $this->fearCount = array_key_exists('fear_count', $data) && $data['fear_count'] !== null ? (int)$data['fear_count'] : null;
        $this->totalWinsCount = (int) ($data['total_wins_count'] ?? 0);
        $this->totalXpSum = (int) ($data['total_xp_sum'] ?? 0);
        $this->todayMissionsAssigned = (int) ($data['today_missions_assigned'] ?? 0);
        $this->todayMissionsCompleted = (int) ($data['today_missions_completed'] ?? 0);
        $this->systemActions = (array) ($data['system_actions'] ?? []);
        $this->availability = (array) ($data['availability'] ?? []);
        
        $this->courseProgress = (array) ($data['course_progress'] ?? []);

        // Phase 1 Initializations
        $this->entitledPrograms = (array) ($data['entitled_programs'] ?? []);
        $this->entitledCount = (int) ($data['entitled_count'] ?? 0);
        $this->configuredDate = (string) ($data['configured_date'] ?? '');
        $this->configuredDateFormatted = (string) ($data['configured_date_formatted'] ?? '');
        $this->dueReviewItems = (array) ($data['due_review_items'] ?? []);
        $this->savedLessonProgress = $data['saved_lesson_progress'] ?? null;
        $this->nextLiveSession = $data['next_live_session'] ?? null;
        $this->todayPlannedTasks = (array) ($data['today_planned_tasks'] ?? []);
        $this->targetExam = $data['target_exam'] ?? null;
        $this->academicClass = isset($data['academic_class']) ? (string)$data['academic_class'] : null;
        $this->mentorName = isset($data['mentor_name']) ? (string)$data['mentor_name'] : null;
        $this->readinessScore = array_key_exists('readiness_score', $data) && $data['readiness_score'] !== null ? (int)$data['readiness_score'] : null;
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
        $this->latestBrainDump = !empty($this->recentBrainDumps) ? $this->recentBrainDumps[0] : (is_array($data['latest_brain_dump'] ?? null) ? $data['latest_brain_dump'] : null);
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
        $this->courseProgress = (array) ($data['course_progress'] ?? []);

        // Phase 1 Initializations
        $this->entitledPrograms = (array) ($data['entitled_programs'] ?? []);
        $this->entitledCount = (int) ($data['entitled_count'] ?? 0);
        $this->configuredDate = (string) ($data['configured_date'] ?? '');
        $this->configuredDateFormatted = (string) ($data['configured_date_formatted'] ?? '');
        $this->dueReviewItems = (array) ($data['due_review_items'] ?? []);
        $this->savedLessonProgress = $data['saved_lesson_progress'] ?? null;
        $this->nextLiveSession = $data['next_live_session'] ?? null;
        $this->todayPlannedTasks = (array) ($data['today_planned_tasks'] ?? []);
        $this->targetExam = $data['target_exam'] ?? null;
        $this->academicClass = isset($data['academic_class']) ? (string)$data['academic_class'] : null;
        $this->mentorName = isset($data['mentor_name']) ? (string)$data['mentor_name'] : null;
        $this->weeklyPracticeDays = (int) ($data['weekly_practice_days'] ?? 0);
        $this->weeklyTotalDays = (int) ($data['weekly_total_days'] ?? 7);
        $this->weeklyPlannedSessions = (int) ($data['weekly_planned_sessions'] ?? 0);
        $this->weeklyCompletedSessions = (int) ($data['weekly_completed_sessions'] ?? 0);
        $this->weeklyCompleted = (int) ($data['weekly_completed'] ?? 0);
        $this->weeklyPlanned = (int) ($data['weekly_planned'] ?? 7);
        $this->weeklyScheduledHours = (float) ($data['weekly_scheduled_hours'] ?? 0.0);
        $this->weeklySubjectMix = isset($data['weekly_subject_mix']) ? (array) $data['weekly_subject_mix'] : null;
        $this->weeklySubjectTotalMinutes = (int) ($data['weekly_subject_total_minutes'] ?? 0);
        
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
     * Magic getter to support snake_case to camelCase property resolution.
     * Guarantees 100% single canonical data access across all templates.
     */
    public function __get(string $name) {
        $camel = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $name))));
        if (property_exists($this, $camel)) {
            return $this->$camel;
        }
        if (property_exists($this, $name)) {
            return $this->$name;
        }
        if ($name === 'streak' || $name === 'streak_count') {
            return $this->streakCount;
        }
        return null;
    }

    /**
     * Magic isset to support snake_case property checks.
     */
    public function __isset(string $name): bool {
        $camel = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $name))));
        return property_exists($this, $camel) || property_exists($this, $name) || $name === 'streak' || $name === 'streak_count';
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
            'weekly_practice_days' => $this->weeklyPracticeDays,
            'weekly_total_days' => $this->weeklyTotalDays,
            'weekly_planned_sessions' => $this->weeklyPlannedSessions,
            'weekly_completed_sessions' => $this->weeklyCompletedSessions,
            'weekly_completed' => $this->weeklyCompleted,
            'weekly_planned' => $this->weeklyPlanned,
            'weekly_scheduled_hours' => $this->weeklyScheduledHours,
            'weekly_subject_mix' => $this->weeklySubjectMix,
            'weekly_subject_total_minutes' => $this->weeklySubjectTotalMinutes,
        ];
    }
}
