<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\MissionServiceInterface;
use CNM\Dashboard\DTOs\MissionsSummaryDTO;
use CNM\Dashboard\DTOs\StreakDTO;

/**
 * Real database-driven implementation for Mission and Streak Service.
 */
class MissionService implements MissionServiceInterface {
    /**
     * Retrieve the daily missions summary progress metrics.
     *
     * @param int $userId
     * @return MissionsSummaryDTO
     */
    public function getMissionsSummary(int $userId): MissionsSummaryDTO {
        $moduleService = cnm_app(\CNM\Dashboard\Modules\MissionEngine\Services\MissionService::class);
        $missions = $moduleService->getDailyMissions($userId, date('Y-m-d'));
        
        $completedCount = 0;
        $totalCount = count($missions);
        $missionsList = [];
        
        foreach ($missions as $m) {
            $isCompleted = (bool) $m->isCompleted;
            if ($isCompleted) {
                $completedCount++;
            }
            $missionsList[] = [
                'id' => $m->missionId,
                'title' => $m->missionTitle,
                'type' => $m->missionSlot === 1 ? 'habit' : 'study_timer',
                'status' => $isCompleted ? 'completed' : 'pending'
            ];
        }
        
        return new MissionsSummaryDTO($completedCount, $totalCount, $missionsList);
    }

    /**
     * Retrieve the student's study streak metrics.
     *
     * @param int $userId
     * @return StreakDTO
     */
    public function getStreakSummary(int $userId): StreakDTO {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_streaks';
        
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d LIMIT 1",
            $userId
        ));

        if ($row) {
            return new StreakDTO(
                (int) ($row->current_streak ?? 0),
                (bool) ($row->is_frozen ?? false),
                (int) ($row->freeze_tokens ?? 0),
                (string) ($row->last_active_date ?? 'Never')
            );
        }

        return new StreakDTO(0, false, 0, 'Never');
    }
}
