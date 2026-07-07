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

        return new DashboardDTO([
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
        ]);
    }
}
