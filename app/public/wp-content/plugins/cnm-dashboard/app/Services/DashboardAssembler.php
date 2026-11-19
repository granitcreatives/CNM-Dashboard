<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\DTOs\DashboardAggregatedData;
use CNM\Dashboard\DTOs\DashboardDTO;

/**
 * Assembler layer mapping aggregated domain data into UI-ready presentation DTOs.
 */
class DashboardAssembler {
    /**
     * Map aggregated data and format parameters for layouts.
     *
     * @param DashboardAggregatedData $data
     * @param string                  $userName
     * @param string                  $userRoleLabel
     * @param int                     $userId
     * @return DashboardDTO
     */
    public function assemble(DashboardAggregatedData $data, string $userName, string $userRoleLabel, int $userId): DashboardDTO {
        // Dynamic time-based greetings
        $hour = (int) date('H');
        if ($hour < 12) {
            $greeting = "Good morning, {$userName}. Ready to dominate today?";
        } elseif ($hour < 18) {
            $greeting = "Good afternoon, {$userName}. Keep your momentum going!";
        } else {
            $greeting = "Good evening, {$userName}. Review your progress logs.";
        }

        // Find the next incomplete mission
        $nextMissionTitle = 'All daily objectives completed!';
        foreach ($data->missions->missionsList as $mission) {
            if ($mission['status'] === 'pending') {
                $nextMissionTitle = $mission['title'];
                break;
            }
        }

        // Fetch real readiness snapshots history for the parent chart
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_readiness_snapshots';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT snapshot_date, readiness_score 
             FROM {$table} 
             WHERE student_id = %d AND snapshot_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY snapshot_date ASC",
            $userId
        ));
        $readinessHistory = [];
        foreach ($rows as $row) {
            $readinessHistory[$row->snapshot_date] = (int) $row->readiness_score;
        }

        // Fetch real study minutes engagement over the last 7 days
        $table_focus = $wpdb->prefix . 'cnm_focus_session_tracking';
        $focusRows = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE(completed_at) as comp_date, SUM(duration_minutes) as minutes 
             FROM {$table_focus} 
             WHERE student_id = %d AND completed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             GROUP BY DATE(completed_at)
             ORDER BY comp_date ASC",
            $userId
        ));
        $weeklyStudyEngagement = [];
        $weeklyActiveMinutes = 0;
        foreach ($focusRows as $row) {
            $weeklyStudyEngagement[$row->comp_date] = (int) $row->minutes;
            $weeklyActiveMinutes += (int) $row->minutes;
        }

        // Fetch real weekly missions history over the last 7 days
        $table_mc = $wpdb->prefix . 'cnm_mission_completions';
        $mcRows = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE(completed_at) as comp_date, COUNT(*) as count 
             FROM {$table_mc} 
             WHERE student_id = %d AND completed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             GROUP BY DATE(completed_at)
             ORDER BY comp_date ASC",
            $userId
        ));
        $weeklyMissionsHistory = [];
        foreach ($mcRows as $row) {
            $weeklyMissionsHistory[$row->comp_date] = (int) $row->count;
        }

        // Fetch calibration status fields from database read models
        $readinessRow = $wpdb->get_row($wpdb->prepare(
            "SELECT is_unlocked, confidence_score, confidence_status FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d LIMIT 1",
            $userId
        ));
        $readinessUnlocked = $readinessRow ? (bool) $readinessRow->is_unlocked : false;
        $confidenceScore = $readinessRow ? (int) $readinessRow->confidence_score : 0;
        $confidenceStatus = $readinessRow ? (string) $readinessRow->confidence_status : 'Collecting Data';

        $rankRow = $wpdb->get_row($wpdb->prepare(
            "SELECT predicted_rank_unlocked, potential_rank_unlocked FROM {$wpdb->prefix}cnm_rank_states WHERE student_id = %d LIMIT 1",
            $userId
        ));
        $predictedRankUnlocked = $rankRow ? (bool) $rankRow->predicted_rank_unlocked : false;
        $potentialRankUnlocked = $rankRow ? (bool) $rankRow->potential_rank_unlocked : false;

        $testsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $userId));
        $focusCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_focus_sessions WHERE student_id = %d", $userId));

        $studyActivityService = cnm_app(\CNM\Dashboard\Services\StudyActivityService::class);
        $meaningfulDays = $studyActivityService->getMeaningfulStudyDays($userId);
        $activeStudyDays = count($meaningfulDays);

        $pulseService = new \CNM\Dashboard\App\Services\Intelligence\StudentPulseService();
        $dreamTarget = $pulseService->getDreamTarget($userId);
        $targetExam = !empty($dreamTarget['exam_label']) ? $dreamTarget['exam_label'] : ($dreamTarget['exam_stream'] ?? 'JEE');

        return new DashboardDTO([
            'targetExam' => $targetExam,
            'userName' => $userName,
            'userRoleLabel' => $userRoleLabel,
            'greeting' => $greeting,
            'nextMissionTitle' => $nextMissionTitle,
            'hasActiveSession' => false,
            'readinessScore' => $data->readiness->score,
            'readinessStatus' => $data->readiness->status,
            'streakCount' => $data->streak->streakCount,
            'streakFrozen' => $data->streak->isFrozen,
            'freezeCardsLeft' => $data->streak->freezeCardsLeft,
            'totalMissions' => $data->missions->totalCount,
            'completedMissions' => $data->missions->completedCount,
            'missionsList' => $data->missions->missionsList,
            'weaknesses' => $data->weaknesses->weaknesses,
            'unreadNotifications' => $data->notifications->unreadCount,
            'notificationsList' => $data->notifications->notificationsList,
            'readinessHistory' => $readinessHistory,
            'weeklyStudyEngagement' => $weeklyStudyEngagement,
            'weeklyActiveMinutes' => $weeklyActiveMinutes,
            'weeklyMissionsHistory' => $weeklyMissionsHistory,
            'isReadinessCalculated' => $data->readiness->isCalculated,
            'readinessDisplayText' => $data->readiness->displayText,
            'readinessExplanation' => $data->readiness->explanation,
            'testsCount' => $testsCount,
            'focusCount' => $focusCount,
            'confidenceScore' => $confidenceScore,
            'confidenceStatus' => $confidenceStatus,
            'readinessUnlocked' => $readinessUnlocked,
            'predictedRankUnlocked' => $predictedRankUnlocked,
            'potentialRankUnlocked' => $potentialRankUnlocked,
            'activeStudyDays' => $activeStudyDays,
            'calibrationStatus' => new \CNM\Dashboard\DTOs\CalibrationStatusDTO([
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
    }
}
