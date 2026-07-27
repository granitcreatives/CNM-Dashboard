<?php
namespace CNM\Dashboard\Services\Temp;

use CNM\Dashboard\Contracts\MissionServiceInterface;
use CNM\Dashboard\DTOs\MissionsSummaryDTO;
use CNM\Dashboard\DTOs\StreakDTO;

/**
 * Temporary implementation for Mission Service.
 */
class TempMissionService implements MissionServiceInterface {
    public function getMissionsSummary(int $userId): MissionsSummaryDTO {
        $exam = get_user_meta($userId, 'cnm_target_exam', true) ?: 'JEE';
        $specialMission = ($exam === 'NEET') 
            ? ['id' => 104, 'title' => 'Biology Active Recall Drills', 'type' => 'study_timer', 'status' => 'pending']
            : ['id' => 104, 'title' => 'Mathematics Active Recall Drills', 'type' => 'study_timer', 'status' => 'pending'];

        $missionsList = [
            ['id' => 101, 'title' => 'Daily Brain Dump', 'type' => 'habit', 'status' => 'completed'],
            ['id' => 102, 'title' => 'Solve 20 Chemistry Practice Questions', 'type' => 'study_timer', 'status' => 'completed'],
            ['id' => 103, 'title' => 'Physics Formula Review', 'type' => 'review', 'status' => 'pending'],
            $specialMission,
            ['id' => 105, 'title' => 'Submit Weekly Revision Logs', 'type' => 'habit', 'status' => 'pending']
        ];
        return new MissionsSummaryDTO(2, 5, $missionsList);
    }

    public function getStreakSummary(int $userId): StreakDTO {
        return new StreakDTO(12, false, 2, date('Y-m-d H:i:s', strtotime('-1 day')));
    }
}
