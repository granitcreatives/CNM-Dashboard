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
     * @return DashboardDTO
     */
    public function assemble(DashboardAggregatedData $data, string $userName, string $userRoleLabel): DashboardDTO {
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
        ]);
    }
}
