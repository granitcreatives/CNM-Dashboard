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
     * @param int    $setNumber Target mission set (1 or 2).
     * @param array  $existingMissions Existing missions generated for today.
     * @return array
     */
    public function generate(int $studentId, string $date, int $setNumber = 1, array $existingMissions = []): array {
        global $wpdb;
        $missions = [];

        // 1. Uniqueness Indexes
        $usedTitles = [];
        $usedSources = [];
        $usedReferenceIds = [];

        foreach ($existingMissions as $m) {
            if (is_array($m)) {
                $title = $m['mission_title'] ?? '';
                $source = $m['mission_source'] ?? '';
                $refId = $m['source_reference_id'] ?? '';
                $refType = $m['source_reference_type'] ?? '';
            } else {
                $title = $m->missionTitle ?? '';
                $source = $m->missionSource ?? '';
                $refId = $m->sourceReferenceId ?? '';
                $refType = $m->sourceReferenceType ?? '';
            }

            if ($title) {
                $usedTitles[] = strtolower(trim($title));
            }
            if ($source && $refId) {
                $usedSources[] = $source . ':' . $refId;
            }
            if ($refType && $refId) {
                $usedReferenceIds[$refType][] = $refId;
            }
        }

        // Helper to register a mission as used
        $registerUsed = function($mission) use (&$usedTitles, &$usedSources, &$usedReferenceIds) {
            $usedTitles[] = strtolower(trim($mission['mission_title']));
            if (isset($mission['mission_source']) && isset($mission['source_reference_id'])) {
                $usedSources[] = $mission['mission_source'] . ':' . $mission['source_reference_id'];
            }
            if (isset($mission['source_reference_type']) && isset($mission['source_reference_id'])) {
                $usedReferenceIds[$mission['source_reference_type']][] = $mission['source_reference_id'];
            }
        };

        // Fallback Rotation Pool (11 tasks)
        $fallbackPool = [
            [
                'title' => 'Complete a 25-minute Focus Session',
                'description' => 'Run a focused pomodoro study block on any academic sub-topic.',
                'category' => 'REMEDIATION',
                'source' => 'readiness_engine',
                'ref_type' => 'focus_component',
                'ref_id' => 'pomodoro'
            ],
            [
                'title' => 'Complete a Revision Sprint',
                'description' => 'Do a rapid 20-minute review of recent topics to improve retention.',
                'category' => 'REMEDIATION',
                'source' => 'readiness_engine',
                'ref_type' => 'consistency_component',
                'ref_id' => 'revision_sprint'
            ],
            [
                'title' => 'Complete a Brain Dump Session',
                'description' => 'Unburden your working memory by writing down open topics, thoughts, or worries.',
                'category' => 'HABIT',
                'source' => 'habit_tracker',
                'ref_type' => 'routine_compliance',
                'ref_id' => 'braindump'
            ],
            [
                'title' => 'Complete Formula Revision',
                'description' => 'Review and write down key formulas from Physics, Chemistry, or Math.',
                'category' => 'REMEDIATION',
                'source' => 'readiness_engine',
                'ref_type' => 'test_score_component',
                'ref_id' => 'formula_revision'
            ],
            [
                'title' => 'Complete Error Log Review',
                'description' => 'Go through past incorrect answers to ensure conceptual clarity.',
                'category' => 'REMEDIATION',
                'source' => 'weakness_radar',
                'ref_type' => 'sub_topic',
                'ref_id' => 'error_log'
            ],
            [
                'title' => 'Complete Concept Recall Drill',
                'description' => 'Test your understanding by recalling key definitions without reference material.',
                'category' => 'REMEDIATION',
                'source' => 'readiness_engine',
                'ref_type' => 'focus_component',
                'ref_id' => 'concept_recall'
            ],
            [
                'title' => 'Analyze Previous Test',
                'description' => 'Go through the errors in your last test attempt to prevent repetition.',
                'category' => 'PREPARATION',
                'source' => 'readiness_engine',
                'ref_type' => 'test_score_component',
                'ref_id' => 'test_analysis'
            ],
            [
                'title' => 'Create Flashcards',
                'description' => 'Write flashcards for key definitions or reactions to review later.',
                'category' => 'REMEDIATION',
                'source' => 'readiness_engine',
                'ref_type' => 'consistency_component',
                'ref_id' => 'flashcards'
            ],
            [
                'title' => 'Revise Weak Formula Sheet',
                'description' => 'Update and read your formula cheat sheet to reinforce retention.',
                'category' => 'PREPARATION',
                'source' => 'readiness_engine',
                'ref_type' => 'test_score_component',
                'ref_id' => 'weak_formula'
            ],
            [
                'title' => 'Active Recall Quiz',
                'description' => 'Run a quick self-quiz on your current study chapter.',
                'category' => 'REMEDIATION',
                'source' => 'readiness_engine',
                'ref_type' => 'focus_component',
                'ref_id' => 'recall_quiz'
            ],
            [
                'title' => 'Mistake Journal Update',
                'description' => 'Add notes to your mistake logs from this week\'s revisions.',
                'category' => 'HABIT',
                'source' => 'weakness_radar',
                'ref_type' => 'sub_topic',
                'ref_id' => 'mistake_journal'
            ]
        ];

        $weaknesses = $this->weaknessService->getStudentWeaknesses($studentId);
        $activeWeaknesses = [];
        foreach ($weaknesses as $w) {
            if ($w->nodeStatus === 'Active' || $w->nodeStatus === 'Improving') {
                $activeWeaknesses[] = $w;
            }
        }

        if ($setNumber === 2) {
            // --- SET 2 (Slots 4, 5, 6) ---
            
            // 4. Habit Checklist (Slot 4)
            $title4 = 'Complete a Brain Dump Session';
            if (!in_array(strtolower($title4), $usedTitles)) {
                $missions[4] = [
                    'student_id' => $studentId,
                    'mission_slot' => 4,
                    'mission_title' => $title4,
                    'description' => 'Unburden your working memory by writing down open topics, thoughts, or worries.',
                    'mission_category' => 'HABIT',
                    'xp_reward' => 0,
                    'is_completed' => 0,
                    'mission_status' => 'Pending',
                    'assigned_date' => $date,
                    'mission_source' => 'habit_tracker',
                    'source_reference_type' => 'routine_compliance',
                    'source_reference_id' => 'braindump',
                    'mission_set_number' => 2
                ];
                $registerUsed($missions[4]);
            } else {
                $fb = $this->resolveUniqueFallback($fallbackPool, $usedTitles, $usedSources, $usedReferenceIds);
                $missions[4] = [
                    'student_id' => $studentId,
                    'mission_slot' => 4,
                    'mission_title' => $fb['title'],
                    'description' => $fb['description'],
                    'mission_category' => $fb['category'],
                    'xp_reward' => 0,
                    'is_completed' => 0,
                    'mission_status' => 'Pending',
                    'assigned_date' => $date,
                    'mission_source' => $fb['source'],
                    'source_reference_type' => $fb['ref_type'],
                    'source_reference_id' => $fb['ref_id'],
                    'mission_set_number' => 2
                ];
            }

            // 5. Weakness Remediation (Slot 5)
            // Skip weaknesses already targeted today
            $selectedWeakness = null;
            foreach ($activeWeaknesses as $w) {
                if (!isset($usedReferenceIds['sub_topic']) || !in_array((string)$w->subTopicId, $usedReferenceIds['sub_topic'])) {
                    $selectedWeakness = $w;
                    break;
                }
            }

            if ($selectedWeakness) {
                $subTopic = $selectedWeakness->subTopicName;
                $missions[5] = [
                    'student_id' => $studentId,
                    'mission_slot' => 5,
                    'mission_title' => 'Complete ' . $subTopic . ' Weakness Repair Sprint',
                    'description' => 'Focus study efforts on ' . $subTopic . ' weakness remediation.',
                    'mission_category' => 'REMEDIATION',
                    'xp_reward' => 0,
                    'is_completed' => 0,
                    'mission_status' => 'Pending',
                    'assigned_date' => $date,
                    'mission_source' => 'weakness_radar',
                    'source_reference_type' => 'sub_topic',
                    'source_reference_id' => (string) $selectedWeakness->subTopicId,
                    'mission_set_number' => 2
                ];
                $registerUsed($missions[5]);
            } else {
                $fb = $this->resolveUniqueFallback($fallbackPool, $usedTitles, $usedSources, $usedReferenceIds);
                $missions[5] = [
                    'student_id' => $studentId,
                    'mission_slot' => 5,
                    'mission_title' => $fb['title'],
                    'description' => $fb['description'],
                    'mission_category' => $fb['category'],
                    'xp_reward' => 0,
                    'is_completed' => 0,
                    'mission_status' => 'Pending',
                    'assigned_date' => $date,
                    'mission_source' => $fb['source'],
                    'source_reference_type' => $fb['ref_type'],
                    'source_reference_id' => $fb['ref_id'],
                    'mission_set_number' => 2
                ];
            }

            // 6. Preparation/Readiness (Slot 6)
            $title6 = 'Complete evening study reflection';
            if (!in_array(strtolower($title6), $usedTitles)) {
                $missions[6] = [
                    'student_id' => $studentId,
                    'mission_slot' => 6,
                    'mission_title' => $title6,
                    'description' => 'Secure your routines and log your evening reflections for today.',
                    'mission_category' => 'PREPARATION',
                    'xp_reward' => 0,
                    'is_completed' => 0,
                    'mission_status' => 'Pending',
                    'assigned_date' => $date,
                    'mission_source' => 'readiness_engine',
                    'source_reference_type' => 'consistency_component',
                    'source_reference_id' => 'bonus_reflection',
                    'mission_set_number' => 2
                ];
                $registerUsed($missions[6]);
            } else {
                $fb = $this->resolveUniqueFallback($fallbackPool, $usedTitles, $usedSources, $usedReferenceIds);
                $missions[6] = [
                    'student_id' => $studentId,
                    'mission_slot' => 6,
                    'mission_title' => $fb['title'],
                    'description' => $fb['description'],
                    'mission_category' => $fb['category'],
                    'xp_reward' => 0,
                    'is_completed' => 0,
                    'mission_status' => 'Pending',
                    'assigned_date' => $date,
                    'mission_source' => $fb['source'],
                    'source_reference_type' => $fb['ref_type'],
                    'source_reference_id' => $fb['ref_id'],
                    'mission_set_number' => 2
                ];
            }

        } else {
            // --- SET 1 (Slots 1, 2, 3) ---

            // 1. Habit Checklist (Slot 1)
            $missions[1] = [
                'student_id' => $studentId,
                'mission_slot' => 1,
                'mission_title' => 'Complete morning REWIRE check-in',
                'description' => 'Log morning study focus goals to map today\'s learning track.',
                'mission_category' => 'HABIT',
                'xp_reward' => 0,
                'is_completed' => 0,
                'mission_status' => 'Pending',
                'assigned_date' => $date,
                'mission_source' => 'habit_tracker',
                'source_reference_type' => 'routine_compliance',
                'source_reference_id' => 'morning_checkin',
                'mission_set_number' => 1
            ];
            $registerUsed($missions[1]);

            // 2. Weakness Remediation (Slot 2)
            // Use the first weakness if available
            $firstWeakness = isset($activeWeaknesses[0]) ? $activeWeaknesses[0] : null;
            if ($firstWeakness) {
                $subTopic = $firstWeakness->subTopicName;
                $missions[2] = [
                    'student_id' => $studentId,
                    'mission_slot' => 2,
                    'mission_title' => 'Solve 15 ' . $subTopic . ' PYQs',
                    'description' => 'Review key performance gaps and solve practice questions for ' . $subTopic . '.',
                    'mission_category' => 'REMEDIATION',
                    'xp_reward' => 0,
                    'is_completed' => 0,
                    'mission_status' => 'Pending',
                    'assigned_date' => $date,
                    'mission_source' => 'weakness_radar',
                    'source_reference_type' => 'sub_topic',
                    'source_reference_id' => (string) $firstWeakness->subTopicId,
                    'mission_set_number' => 1
                ];
                $registerUsed($missions[2]);
            } else {
                $fb = $this->resolveUniqueFallback($fallbackPool, $usedTitles, $usedSources, $usedReferenceIds);
                $missions[2] = [
                    'student_id' => $studentId,
                    'mission_slot' => 2,
                    'mission_title' => $fb['title'],
                    'description' => $fb['description'],
                    'mission_category' => $fb['category'],
                    'xp_reward' => 0,
                    'is_completed' => 0,
                    'mission_status' => 'Pending',
                    'assigned_date' => $date,
                    'mission_source' => $fb['source'],
                    'source_reference_type' => $fb['ref_type'],
                    'source_reference_id' => $fb['ref_id'],
                    'mission_set_number' => 1
                ];
            }

            // 3. Preparation/Readiness (Slot 3)
            // Check goals first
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

            if ($upcomingGoal && !in_array('goal_engine:' . $upcomingGoal->goal_id, $usedSources)) {
                $missions[3] = [
                    'student_id' => $studentId,
                    'mission_slot' => 3,
                    'mission_title' => 'Attempt ' . $upcomingGoal->goal_title,
                    'description' => 'Focus study efforts towards the upcoming assessment target before ' . $upcomingGoal->deadline . '.',
                    'mission_category' => 'PREPARATION',
                    'xp_reward' => 0,
                    'is_completed' => 0,
                    'mission_status' => 'Pending',
                    'assigned_date' => $date,
                    'mission_source' => 'goal_engine',
                    'source_reference_type' => 'goal',
                    'source_reference_id' => (string) $upcomingGoal->goal_id,
                    'mission_set_number' => 1
                ];
                $registerUsed($missions[3]);
            } else {
                // Determine lowest readiness component and target it
                $lowestComp = 'consistency_component';
                $lowestScore = 100;
                $table_readiness = $wpdb->prefix . 'cnm_readiness_states';
                $readiness = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$table_readiness} WHERE student_id = %d LIMIT 1",
                    $studentId
                ));
                if ($readiness) {
                    $components = [
                        'focus_component' => (int)($readiness->focus_component ?? 0),
                        'test_score_component' => (int)($readiness->test_score_component ?? 0),
                        'weakness_component' => (int)($readiness->weakness_component ?? 0),
                        'consistency_component' => (int)($readiness->consistency_component ?? 0),
                    ];
                    foreach ($components as $comp => $score) {
                        if ($score < $lowestScore) {
                            $lowestScore = $score;
                            $lowestComp = $comp;
                        }
                    }
                }

                $selectedTarget = null;

                if ($lowestComp === 'focus_component' && $lowestScore < 80) {
                    $selectedTarget = [
                        'title' => 'Complete a 30-min Deep-Work Focus Session',
                        'description' => 'Focus on deep work blocks to improve focus consistency and count toward readiness.',
                        'category' => 'PREPARATION',
                        'source' => 'readiness_engine',
                        'ref_type' => 'focus_component',
                        'ref_id' => 'readiness_deficit'
                    ];
                } elseif ($lowestComp === 'test_score_component' && $lowestScore < 80) {
                    $selectedTarget = [
                        'title' => 'Attempt Mock Test',
                        'description' => 'Solve an practice mock test to lift your test score average.',
                        'category' => 'PREPARATION',
                        'source' => 'readiness_engine',
                        'ref_type' => 'test_score_component',
                        'ref_id' => 'readiness_deficit'
                    ];
                } elseif ($lowestComp === 'weakness_component' && $lowestScore < 80 && $firstWeakness && (!isset($usedReferenceIds['sub_topic']) || !in_array((string)$firstWeakness->subTopicId, $usedReferenceIds['sub_topic']))) {
                    $subTopic = $firstWeakness->subTopicName;
                    $selectedTarget = [
                        'title' => 'Revise notes for ' . $subTopic,
                        'description' => 'Do a focused revision sprint to clarify conceptual gaps in ' . $subTopic . '.',
                        'category' => 'PREPARATION',
                        'source' => 'readiness_engine',
                        'ref_type' => 'weakness_component',
                        'ref_id' => 'readiness_deficit'
                    ];
                }

                // If selected target is not null and is unique
                if ($selectedTarget && !in_array(strtolower($selectedTarget['title']), $usedTitles)) {
                    $missions[3] = [
                        'student_id' => $studentId,
                        'mission_slot' => 3,
                        'mission_title' => $selectedTarget['title'],
                        'description' => $selectedTarget['description'],
                        'mission_category' => $selectedTarget['category'],
                        'xp_reward' => 0,
                        'is_completed' => 0,
                        'mission_status' => 'Pending',
                        'assigned_date' => $date,
                        'mission_source' => $selectedTarget['source'],
                        'source_reference_type' => $selectedTarget['ref_type'],
                        'source_reference_id' => $selectedTarget['ref_id'],
                        'mission_set_number' => 1
                    ];
                    $registerUsed($missions[3]);
                } else {
                    // Default fallback: reflections or rotation fallback
                    $titleRef = 'Log evening study reflections';
                    if (!in_array(strtolower($titleRef), $usedTitles)) {
                        $missions[3] = [
                            'student_id' => $studentId,
                            'mission_slot' => 3,
                            'mission_title' => $titleRef,
                            'description' => 'Reflect on today\'s learning wins and record topics to review tomorrow.',
                            'mission_category' => 'PREPARATION',
                            'xp_reward' => 0,
                            'is_completed' => 0,
                            'mission_status' => 'Pending',
                            'assigned_date' => $date,
                            'mission_source' => 'readiness_engine',
                            'source_reference_type' => 'consistency_component',
                            'source_reference_id' => 'readiness_deficit',
                            'mission_set_number' => 1
                        ];
                        $registerUsed($missions[3]);
                    } else {
                        $fb = $this->resolveUniqueFallback($fallbackPool, $usedTitles, $usedSources, $usedReferenceIds);
                        $missions[3] = [
                            'student_id' => $studentId,
                            'mission_slot' => 3,
                            'mission_title' => $fb['title'],
                            'description' => $fb['description'],
                            'mission_category' => $fb['category'],
                            'xp_reward' => 0,
                            'is_completed' => 0,
                            'mission_status' => 'Pending',
                            'assigned_date' => $date,
                            'mission_source' => $fb['source'],
                            'source_reference_type' => $fb['ref_type'],
                            'source_reference_id' => $fb['ref_id'],
                            'mission_set_number' => 1
                        ];
                    }
                }
            }
        }

        return $missions;
    }

    /**
     * Helper to resolve a unique fallback mission from the rotation pool.
     */
    protected function resolveUniqueFallback(
        array $pool,
        array &$usedTitles,
        array &$usedSources,
        array &$usedReferenceIds
    ): array {
        foreach ($pool as $item) {
            $title = $item['title'];
            $refId = $item['ref_id'];
            $refType = $item['ref_type'];
            
            if (in_array(strtolower(trim($title)), $usedTitles)) {
                continue;
            }
            if (isset($usedReferenceIds[$refType]) && in_array($refId, $usedReferenceIds[$refType])) {
                continue;
            }

            // Mark as used
            $usedTitles[] = strtolower(trim($title));
            $usedSources[] = $item['source'] . ':' . $refId;
            $usedReferenceIds[$refType][] = $refId;

            return $item;
        }

        // Ultimate fallback if everything in pool is exhausted
        return $pool[0];
    }
}
