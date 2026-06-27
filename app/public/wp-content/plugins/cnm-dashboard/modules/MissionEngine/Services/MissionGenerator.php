<?php
namespace CNM\Dashboard\Modules\MissionEngine\Services;

use CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService;
use Exception;

/**
 * Service mapping daily inputs and upcoming timelines to exactly 3 daily tasks.
 */
class MissionGenerator {
    protected WeaknessService $weaknessService;

    /**
     * Constructor.
     *
     * @param WeaknessService $weaknessService
     */
    public function __construct(WeaknessService $weaknessService) {
        $this->weaknessService = $weaknessService;
    }

    /**
     * Generate daily missions array payloads.
     *
     * @param int    $studentId
     * @param string $date
     * @return array
     */
    public function generate(int $studentId, string $date): array {
        global $wpdb;
        $missions = [];

        // 1. Habit Mission (Slot 1)
        $missions[1] = [
            'student_id' => $studentId,
            'mission_slot' => 1,
            'mission_title' => 'Complete morning REWIRE check-in',
            'description' => 'Log morning study focus goals to map today\'s learning track.',
            'mission_category' => 'HABIT',
            'xp_reward' => 0,
            'is_completed' => 0,
            'mission_status' => 'Pending',
            'assigned_date' => $date
        ];

        // 2. Weakness Remediation Mission (Slot 2)
        $weaknesses = $this->weaknessService->getStudentWeaknesses($studentId);
        $activeWeakness = null;
        foreach ($weaknesses as $w) {
            if ($w->nodeStatus === 'Active' || $w->nodeStatus === 'Improving') {
                $activeWeakness = $w;
                break;
            }
        }

        if ($activeWeakness) {
            $subTopic = $activeWeakness->subTopicName;
            $missions[2] = [
                'student_id' => $studentId,
                'mission_slot' => 2,
                'mission_title' => 'Solve 10 ' . $subTopic . ' PYQs',
                'description' => 'Review key performance gaps and solve practice questions for ' . $subTopic . '.',
                'mission_category' => 'REMEDIATION',
                'xp_reward' => 0,
                'is_completed' => 0,
                'mission_status' => 'Pending',
                'assigned_date' => $date
            ];
        } else {
            $missions[2] = [
                'student_id' => $studentId,
                'mission_slot' => 2,
                'mission_title' => 'Complete a 25-minute focus session',
                'description' => 'Run a focused pomodoro study block on any academic sub-topic.',
                'mission_category' => 'REMEDIATION',
                'xp_reward' => 0,
                'is_completed' => 0,
                'mission_status' => 'Pending',
                'assigned_date' => $date
            ];
        }

        // 3. Exam Preparation Mission (Slot 3)
        $table_goals = $wpdb->prefix . 'cnm_goals';
        $endDate = date('Y-m-d', strtotime($date . ' +3 days'));
        
        $upcomingGoal = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table_goals} 
             WHERE student_id = %d AND goal_status = 'Active' AND deadline BETWEEN %s AND %s 
             ORDER BY deadline ASC LIMIT 1",
            $studentId,
            $date,
            $endDate
        ));

        if ($upcomingGoal) {
            $missions[3] = [
                'student_id' => $studentId,
                'mission_slot' => 3,
                'mission_title' => 'Attempt ' . $upcomingGoal->goal_title,
                'description' => 'Focus study efforts towards the upcoming assessment target before ' . $upcomingGoal->deadline . '.',
                'mission_category' => 'PREPARATION',
                'xp_reward' => 0,
                'is_completed' => 0,
                'mission_status' => 'Pending',
                'assigned_date' => $date
            ];
        } else {
            $missions[3] = [
                'student_id' => $studentId,
                'mission_slot' => 3,
                'mission_title' => 'Log evening study reflections',
                'description' => 'Reflect on today\'s learning wins and record topics to review tomorrow.',
                'mission_category' => 'PREPARATION',
                'xp_reward' => 0,
                'is_completed' => 0,
                'mission_status' => 'Pending',
                'assigned_date' => $date
            ];
        }

        return $missions;
    }
}
