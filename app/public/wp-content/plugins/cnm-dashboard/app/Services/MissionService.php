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

        $freezeCards = $row ? (int)$row->freeze_tokens : 0;
        $isFrozen = $row ? (bool)$row->is_frozen : false;
        
        // Calculate the streak dynamically from meaningful study days
        $studyService = cnm_app(StudyActivityService::class);
        $dates = $studyService->getMeaningfulStudyDays($userId);
        
        // Sort dates descending
        usort($dates, function($a, $b) {
            return strcmp($b, $a);
        });
        
        $currentStreak = 0;
        $lastActiveDate = 'Never';
        
        if (!empty($dates)) {
            $lastActiveDate = $dates[0];
            $today = date('Y-m-d');
            $yesterday = date('Y-m-d', strtotime('-1 day'));
            
            // Check if streak is active (completed today or yesterday, or is frozen)
            if ($dates[0] === $today || $dates[0] === $yesterday || $isFrozen) {
                $currentStreak = 1;
                for ($i = 0; $i < count($dates) - 1; $i++) {
                    $d1 = new \DateTime($dates[$i]);
                    $d2 = new \DateTime($dates[$i+1]);
                    $diff = $d1->diff($d2)->days;
                    if ($diff === 1) {
                        $currentStreak++;
                    } elseif ($diff === 0) {
                        continue;
                    } else {
                        break;
                    }
                }
            }
        }
        
        // Persist computed streak back to database row
        if ($row) {
            $wpdb->update(
                $table,
                [
                    'current_streak' => $currentStreak,
                    'last_active_date' => $lastActiveDate
                ],
                ['student_id' => $userId]
            );
        } else {
            $wpdb->insert(
                $table,
                [
                    'student_id' => $userId,
                    'current_streak' => $currentStreak,
                    'is_frozen' => $isFrozen ? 1 : 0,
                    'freeze_tokens' => $freezeCards,
                    'last_active_date' => $lastActiveDate
                ]
            );
        }

        return new StreakDTO($currentStreak, $isFrozen, $freezeCards, $lastActiveDate);
    }
}
