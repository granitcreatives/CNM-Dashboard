<?php
namespace CNM\Dashboard\Modules\Dashboard\Services;

use CNM\Dashboard\Modules\Dashboard\Database\DashboardRepository;
use CNM\Dashboard\Contracts\CacheInterface;
use CNM\Dashboard\Modules\Dashboard\DTOs\DashboardDTO;
use Exception;

/**
 * Aggregator Service that collects read-model database snapshots and packages them into the DashboardDTO.
 * Enforces caching constraints and contains pure formatting/translation logic (no updates, no side-effects).
 */
class DashboardAggregatorService {
    protected DashboardRepository $repository;
    protected CacheInterface $cache;
    protected \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository;
    protected \CNM\Dashboard\Modules\TestManagement\Database\TestRepository $testRepository;

    protected \CNM\Dashboard\Modules\MissionEngine\Services\MissionService $missionService;

    /**
     * Constructor.
     *
     * @param DashboardRepository $repository
     * @param CacheInterface      $cache
     * @param \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository
     * @param \CNM\Dashboard\Modules\TestManagement\Database\TestRepository $testRepository
     * @param \CNM\Dashboard\Modules\MissionEngine\Services\MissionService $missionService
     */
    public function __construct(
        DashboardRepository $repository,
        CacheInterface $cache,
        \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository,
        \CNM\Dashboard\Modules\TestManagement\Database\TestRepository $testRepository,
        \CNM\Dashboard\Modules\MissionEngine\Services\MissionService $missionService
    ) {
        $this->repository = $repository;
        $this->cache = $cache;
        $this->brainDumpRepository = $brainDumpRepository;
        $this->testRepository = $testRepository;
        $this->missionService = $missionService;
    }

    /**
     * Retrieve aggregated student dashboard performance DTO, checking cache first.
     *
     * @param int $studentId
     * @return DashboardDTO
     */
    public function getDashboardData(int $studentId, ?int $callerUserId = null): DashboardDTO {
        if ($studentId <= 0) {
            return new DashboardDTO([
                'student_id' => 0,
                'telemetry_exists' => false,
                'tests_count' => 0,
                'focus_count' => 0,
                'missions_count' => 0,
                'readiness_score' => null,
                'cognitive_bugs_count' => null,
                'panic_score' => null,
                'fear_count' => null,
                'availability' => [
                    'readiness_score' => 'unavailable',
                    'cognitive_bugs'  => 'unavailable',
                    'panic_score'     => 'unavailable',
                    'fear_count'      => 'unavailable',
                ],
                'readiness_tier' => 'Getting Started',
                'stress_level' => 'N/A',
                'current_band' => 'Prediction Locked',
                'potential_band' => 'Insufficient Data',
                'potential_upgrade' => 'Insufficient Data',
                'predicted_rank_confidence' => 'Prediction Locked',
                'predicted_rank_trajectory' => 'Prediction Locked',
                'biggest_unlock_factor' => 'Continue building your academic profile.',
                'daily_missions' => [],
                'active_weaknesses' => [],
                'stress_history' => [],
                'weekly_missions_history' => [],
                'weekly_study_engagement' => [],
                'weekly_active_minutes' => 0,
                'consistency_rate' => 0,
                'recent_brain_dumps' => [],
                'streak_count' => 0,
                'freeze_cards_left' => 0,
                'readiness_history' => [],
                'subject_readiness' => [],
                'subject_test_counts' => [],
                'test_score_component' => 0,
                'mission_component' => 0,
                'consistency_component' => 0,
                'focus_component' => 0,
                'weakness_component' => 0,
            ]);
        }

        if ($callerUserId === null) {
            $callerUserId = get_current_user_id();
        }

        $authz = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
        $isAdmin = false;
        $isParentCaller = false;
        $isSelf = ($callerUserId === $studentId);

        if ($callerUserId > 0) {
            if (user_can($callerUserId, 'manage_options') || current_user_can('manage_options')) {
                $isAdmin = true;
            } elseif (!$isSelf && $authz && method_exists($authz, 'isParentOf')) {
                $isParentCaller = $authz->isParentOf($callerUserId, $studentId);
            }
        }

        $hasRise = $isAdmin || ($authz ? $authz->hasStudentProductAccess($studentId, 'rise') : false);
        $hasRewire = $isAdmin || ($authz ? $authz->hasStudentProductAccess($studentId, 'rewire') : false);
        $hasRefocus = $isAdmin || ($authz ? $authz->hasStudentProductAccess($studentId, 'refocus') : false);

        $roleKey = $isAdmin ? 'admin' : ($isParentCaller ? 'parent' : ($isSelf ? 'self' : 'other'));
        $accessHash = ($hasRise ? '1' : '0') . ($hasRewire ? '1' : '0') . ($hasRefocus ? '1' : '0');
        $cacheKey = "dashboard:{$studentId}:{$callerUserId}:{$roleKey}:{$accessHash}";

        $cached = $this->cache->get($cacheKey);
        if ($cached instanceof DashboardDTO) {
            return $cached;
        }

        // 2. Load from Dashboard Snapshot Table
        global $wpdb;
        $table_snapshot = $wpdb->prefix . 'cnm_dashboard_snapshot';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_snapshot} WHERE student_id = %d LIMIT 1", $studentId));

        if (!$row) {
            // Lazy load/compile snapshot via RuntimeEngine
            $runtime = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);
            if ($runtime) {
                $runtime->updateDashboardSnapshot($studentId);
                $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_snapshot} WHERE student_id = %d LIMIT 1", $studentId));
            }
        }

        if (!$row) {
            // Fallback to empty DTO if snapshot compile fails
            return new DashboardDTO(['student_id' => $studentId]);
        }

        // Load real planned missions for today from Universal Tool State (power_planner) & cnm_daily_missions
        $todayStr = function_exists('current_time') ? current_time('Y-m-d') : date('Y-m-d');
        $dailyMissions = [];

        if ($hasRefocus) {
            // 1. Check UniversalToolRepository ('power_planner', 'default')
            $universalRepo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
            if ($universalRepo) {
                $plannerState = $universalRepo->getCurrentState($studentId, 'power_planner', 'default');
                $plannerData = ($plannerState && isset($plannerState->data_decoded)) ? $plannerState->data_decoded : [];
                $allPlannerMap = $plannerData['planner'] ?? [];
                $todayDateObj = $allPlannerMap[$todayStr] ?? [];
                $todayBlocks = $todayDateObj['blocks'] ?? [];

                if (!empty($todayBlocks)) {
                    foreach ($todayBlocks as $block) {
                        $status = $block['status'] ?? 'Not Started';
                        $isDone = ($status === 'Completed' || !empty($block['is_completed']));
                        $title = !empty($block['chapter']) ? $block['chapter'] : (!empty($block['subject']) ? $block['subject'] . ' Task' : 'Planned Study Mission');
                        $cat = !empty($block['task_type']) ? $block['task_type'] : ($block['subject'] ?? 'General');
                        $dur = (int) ($block['duration'] ?? 60);

                        $dailyMissions[] = [
                            'id'             => $block['id'] ?? uniqid('m_'),
                            'mission_slot'   => $block['slot'] ?? '1',
                            'mission_title'  => $title,
                            'subject'        => $block['subject'] ?? '',
                            'mission_category'=> $cat,
                            'xp_reward'      => 50,
                            'is_completed'   => $isDone ? 1 : 0,
                            'mission_status' => $status,
                            'description'    => ($block['subject'] ?? '') . (!empty($dur) ? ' • ' . $dur . ' mins' : '')
                        ];
                    }
                }
            }

            // 2. If empty from UniversalToolRepository, query cnm_daily_missions table
            if (empty($dailyMissions)) {
                $dailyMissions = $this->repository->getMissions($studentId, $todayStr);
            }
        }

        $activeFocus = $row->active_focus_session ? json_decode($row->active_focus_session, true) : null;
        $notifications = $row->notifications ? json_decode($row->notifications, true) : [];

        // Fetch live recent Brain Dumps directly from authoritative repository
        // Strictly exclude private reflections if caller is parent or student lacks RISE entitlement
        if ($isParentCaller || !$hasRise) {
            $recentBrainDumps = [];
            $latestDump = null;
        } else {
            $recentBrainDumps = $this->brainDumpRepository->getRecentDumps($studentId, 5);
            $latestDump = !empty($recentBrainDumps) ? $recentBrainDumps[0] : ($row->latest_brain_dump ? json_decode($row->latest_brain_dump, true) : null);
        }

        // Count totals
        $testsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId));
        $focusCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_focus_sessions WHERE student_id = %d", $studentId));
        $missionsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_daily_missions WHERE student_id = %d AND (is_completed = 1 OR mission_status = 'Completed')", $studentId));

        $studyActivityService = cnm_app(\CNM\Dashboard\Services\StudyActivityService::class);
        $meaningfulDays = $studyActivityService->getMeaningfulStudyDays($studentId);
        $activeStudyDays = count($meaningfulDays);

        // Fetch rank properties
        $predictedRankConfidence = 'Low';
        $predictedRankTrajectory = 'Stable';
        $biggestUnlockFactor = 'N/A';
        $predictedRankUnlocked = false;
        $potentialRankUnlocked = false;

        if ($hasRefocus) {
            $rankRow = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_rank_states WHERE student_id = %d LIMIT 1", $studentId));
            if ($rankRow) {
                $predictedRankConfidence = $rankRow->prediction_confidence ?? 'Low';
                $predictedRankTrajectory = $rankRow->rank_trajectory ?? 'Stable';
                $biggestUnlockFactor = $rankRow->biggest_unlock_factor ?? 'N/A';
                $predictedRankUnlocked = (bool) ($rankRow->predicted_rank_unlocked ?? false);
                $potentialRankUnlocked = (bool) ($rankRow->potential_rank_unlocked ?? false);
            }

            // Additional unlock heuristics
            if (!$predictedRankUnlocked && ($testsCount >= 7 || $focusCount >= 10 || $activeStudyDays >= 14)) {
                $predictedRankUnlocked = true;
            }
            if (!$potentialRankUnlocked && ($testsCount >= 10 || $focusCount >= 20 || $activeStudyDays >= 21)) {
                $potentialRankUnlocked = true;
            }
        } else {
            $predictedRankConfidence = 'Unavailable';
            $predictedRankTrajectory = 'Unavailable';
            $biggestUnlockFactor = 'Unavailable';
            $predictedRankUnlocked = false;
            $potentialRankUnlocked = false;
        }

        $readinessUnlocked = false;
        $confidenceScore = 0;
        $confidenceStatus = 'Collecting Data';

        if ($hasRise) {
            $readinessRow = $wpdb->get_row($wpdb->prepare("SELECT is_unlocked, confidence_score, confidence_status FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d LIMIT 1", $studentId));
            if ($readinessRow) {
                $readinessUnlocked = (bool) (!empty($readinessRow->is_unlocked));
                $confidenceScore = (int) ($readinessRow->confidence_score ?? 0);
                $confidenceStatus = $readinessRow->confidence_status ?? 'Collecting Data';
            }
            $activeWeaknesses = $this->repository->getWeaknesses($studentId);
        } else {
            $readinessUnlocked = false;
            $confidenceScore = 0;
            $confidenceStatus = 'Unavailable';
            $activeWeaknesses = [];
        }

        // Histories & engagement (query only if snapshot has no metrics or as quick summary)
        $stressHistory = [];
        $weeklyMissionsHistory = [];
        $weeklyStudyEngagement = [];
        $weeklyActiveMinutes = 0;
        $consistencyRate = 0;
        // Preserved live recent Brain Dumps array from repository
        if (!$isParentCaller && $hasRise && empty($recentBrainDumps) && $latestDump) {
            $recentBrainDumps = [[
                'reflection_text' => $latestDump['reflection_text'] ?? ($latestDump['reflection'] ?? ''),
                'stress_level' => $latestDump['stress_level'] ?? 'Medium',
                'logged_at' => $latestDump['logged_at'] ?? ($latestDump['created_at'] ?? $row->updated_at)
            ]];
        }

        // Aggregate history trend stats in a single fast execution
        try {
            $weeklyMissionsRows = $this->repository->getWeeklyMissionsHistory($studentId);
            foreach ($weeklyMissionsRows as $r) {
                $weeklyMissionsHistory[$r['comp_date']] = (int) $r['completed_count'];
            }
            $weeklyStudyEngagementRows = $this->repository->getWeeklyStudyEngagement($studentId);
            foreach ($weeklyStudyEngagementRows as $r) {
                $weeklyStudyEngagement[$r['comp_date']] = (int) $r['minutes'];
                $weeklyActiveMinutes += (int) $r['minutes'];
            }
            $missionHistoryStats = $this->repository->getMissionsHistoryCounts($studentId, 7);
            $consistencyRate = ($missionHistoryStats['assigned'] > 0) ? (int) round(($missionHistoryStats['completed'] / $missionHistoryStats['assigned']) * 100) : 0;
        } catch (Exception $e) {
            error_log("CNM Dashboard Aggregator Snapshot - Histories fetch warning: " . $e->getMessage());
        }

        // 1. Dynamic Active Study Streak Calculation
        $actDates = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT DATE(completed_at) FROM {$wpdb->prefix}cnm_focus_sessions WHERE student_id = %d AND (completion_status IN ('completed', 'finished_early') OR completion_status IS NULL) AND duration_seconds >= 1500
             UNION
             SELECT DISTINCT DATE(logged_at) FROM {$wpdb->prefix}cnm_cognitive_bugs WHERE student_id = %d
             UNION
             SELECT DISTINCT DATE(logged_at) FROM {$wpdb->prefix}cnm_brain_dumps WHERE student_id = %d
             ORDER BY 1 DESC",
            $studentId, $studentId, $studentId
        ));

        $dynamicStreak = 0;
        if (!empty($actDates)) {
            $todayStr = date('Y-m-d');
            $yesterdayStr = date('Y-m-d', strtotime('-1 day'));
            $checkDate = in_array($todayStr, $actDates, true) ? $todayStr : (in_array($yesterdayStr, $actDates, true) ? $yesterdayStr : null);
            if ($checkDate) {
                $curr = new \DateTime($checkDate);
                foreach ($actDates as $dStr) {
                    $d = new \DateTime($dStr);
                    $diff = $curr->diff($d)->days;
                    if ($diff === 0) {
                        $dynamicStreak++;
                    } elseif ($diff === 1) {
                        $dynamicStreak++;
                        $curr = $d;
                    } else {
                        break;
                    }
                }
            }
        }
        $streakCount = ($dynamicStreak > 0) ? $dynamicStreak : ((int) $row->streak);
        $freezeCardsLeft = (int) $wpdb->get_var($wpdb->prepare("SELECT freeze_tokens FROM {$wpdb->prefix}cnm_streaks WHERE student_id = %d LIMIT 1", $studentId));

        // 2. Profile-Aware Subject Readiness Breakdown (JEE vs NEET)
        $strongestSubject = null;
        $weakestSubject = null;
        $subjectBreakdown = [];

        if ($hasRise) {
            $targetExam = get_user_meta($studentId, 'cnm_target_exam', true) ?: (get_user_meta($studentId, 'target_exam', true) ?: 'JEE');
            $targetExam = strtoupper(trim($targetExam));
            $allowedSubjects = ($targetExam === 'NEET') ? ['Physics', 'Chemistry', 'Biology'] : ['Physics', 'Chemistry', 'Mathematics'];

            $subjectReadinessRows = $wpdb->get_results($wpdb->prepare(
                "SELECT subject, AVG(readiness_score) as avg_readiness, AVG(syllabus_completion) as avg_syllabus, AVG(accuracy) as avg_accuracy 
                 FROM {$wpdb->prefix}cnm_exam_readiness 
                 WHERE student_id = %d 
                 GROUP BY subject",
                $studentId
            ), ARRAY_A) ?: [];

            $maxSubScore = -1;
            $minSubScore = 999;

            foreach ($allowedSubjects as $subName) {
                $subjectBreakdown[$subName] = [
                    'readiness'      => 0,
                    'syllabus'       => 0,
                    'accuracy'       => 0,
                    'focus_sessions' => 0,
                    'focus_minutes'  => 0,
                ];
            }

            foreach ($subjectReadinessRows as $r) {
                $subName = $r['subject'];
                if ($subName === 'Maths') $subName = 'Mathematics';
                if (!in_array($subName, $allowedSubjects, true)) {
                    continue; // Strictly exclude non-allowed subjects (e.g. Biology for JEE)
                }
                $score = (int)round($r['avg_readiness']);
                $subjectBreakdown[$subName]['readiness'] = $score;
                $subjectBreakdown[$subName]['syllabus']  = (int)round($r['avg_syllabus']);
                $subjectBreakdown[$subName]['accuracy']  = (int)round($r['avg_accuracy']);

                if ($score > $maxSubScore) {
                    $maxSubScore = $score;
                    $strongestSubject = $subName;
                }
                if ($score < $minSubScore) {
                    $minSubScore = $score;
                    $weakestSubject = $subName;
                }
            }

            // Query subject-level focus session activity
            $focusSubjectRows = $wpdb->get_results($wpdb->prepare(
                "SELECT 
                    CASE 
                        WHEN objective LIKE 'Physics%' OR subject_id = 1 THEN 'Physics'
                        WHEN objective LIKE 'Chemistry%' OR subject_id = 2 THEN 'Chemistry'
                        WHEN objective LIKE 'Mathematics%' OR objective LIKE 'Math%' OR subject_id = 3 THEN 'Mathematics'
                        WHEN objective LIKE 'Biology%' OR subject_id = 4 THEN 'Biology'
                        ELSE 'General'
                    END as subject_name,
                    COUNT(*) as session_count,
                    SUM(duration_seconds) as total_seconds
                 FROM {$wpdb->prefix}cnm_focus_sessions
                 WHERE student_id = %d
                 GROUP BY subject_name",
                $studentId
            ), ARRAY_A) ?: [];

            foreach ($focusSubjectRows as $fRow) {
                $sName = $fRow['subject_name'];
                if (!in_array($sName, $allowedSubjects, true)) {
                    continue;
                }
                $subjectBreakdown[$sName]['focus_sessions'] = (int)$fRow['session_count'];
                $subjectBreakdown[$sName]['focus_minutes']  = (int)round($fRow['total_seconds'] / 60);
            }
        }

        // 3. Cognitive Bugs & REWIRE Data
        $availability = [];
        if ($isParentCaller) {
            $cognitiveBugsCount = null;
            $latestIdentityStatement = null;
            $availability['cognitive_bugs'] = 'redacted';
            $availability['identity_statement'] = 'redacted';
        } elseif (!$hasRewire) {
            $cognitiveBugsCount = null;
            $latestIdentityStatement = null;
            $availability['cognitive_bugs'] = 'unavailable';
            $availability['identity_statement'] = 'unavailable';
        } else {
            $cognitiveBugsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_cognitive_bugs WHERE student_id = %d", $studentId));
            $latestIdentityStatement = $wpdb->get_var($wpdb->prepare("SELECT identity_statement FROM {$wpdb->prefix}cnm_identity_audits WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId));
            $availability['cognitive_bugs'] = 'available';
            $availability['identity_statement'] = 'available';
        }

        // 3b. Today Mission Telemetry (Requirement 5)
        $todayMissionsAssigned = count($dailyMissions);
        $todayMissionsCompleted = count(array_filter($dailyMissions, function($m) {
            return !empty($m['is_completed']) || strtolower($m['mission_status'] ?? '') === 'completed';
        }));

        // 3c. System Recommended Actions (Requirements 7, 8, 9)
        $todayFocusCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_focus_sessions WHERE student_id = %d AND DATE(completed_at) = %s AND completion_status IN ('completed', 'finished_early')", $studentId, $todayStr));
        $todayBugsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_cognitive_bugs WHERE student_id = %d AND DATE(logged_at) = %s", $studentId, $todayStr));

        $rawActions = [
            [
                'id'           => 'action_plan_today',
                'title'        => "Plan Today's Missions",
                'description'  => "Build your daily execution queue in Weekly Power Planner",
                'cta_label'    => "PLAN TODAY",
                'cta_url'      => home_url('/refocus/power-planner'),
                'is_completed' => ($todayMissionsAssigned > 0),
                'type'         => 'link'
            ],
            [
                'id'           => 'action_log_test',
                'title'        => "Log Real Test Result",
                'description'  => "Log your full-length mock or chapter test scores to build your Exam Readiness baseline",
                'cta_label'    => "LOG TEST RESULT",
                'cta_url'      => home_url('/dashboard#add-test'),
                'is_completed' => ($testsCount > 0),
                'type'         => 'link'
            ],
            [
                'id'           => 'action_focus_session',
                'title'        => "Do a Focus Study Session",
                'description'  => "Complete an uninterrupted focus block to protect your study streak",
                'cta_label'    => "START SESSION",
                'cta_url'      => '#study-modal',
                'is_completed' => ($todayFocusCount > 0),
                'type'         => 'modal'
            ],
            [
                'id'           => 'action_bug_tracker',
                'title'        => "Review / Log Cognitive Bugs",
                'description'  => "Identify and eliminate cognitive friction points in Bug Tracker",
                'cta_label'    => "OPEN BUG TRACKER",
                'cta_url'      => home_url('/rewire/bug-tracker'),
                'is_completed' => ($todayBugsCount > 0),
                'type'         => 'link'
            ]
        ];

        $systemActions = [];
        foreach ($rawActions as $act) {
            if ($act['id'] === 'action_bug_tracker' && ($isParentCaller || !$hasRewire)) {
                continue;
            }
            if ($act['id'] === 'action_focus_session' && ($isParentCaller || !$hasRefocus)) {
                continue;
            }
            if ($act['id'] === 'action_plan_today' && !$hasRefocus) {
                continue;
            }
            if ($act['id'] === 'action_log_test' && !$hasRise) {
                continue;
            }
            $systemActions[] = $act;
        }

        // 4. Panic Detector & RISE Data
        if ($isParentCaller) {
            $panicScore = null;
            $panicPrimaryTrigger = null;
            $fearCount = null;
            $availability['panic_score'] = 'redacted';
            $availability['fear_count'] = 'redacted';
        } elseif (!$hasRise) {
            $panicScore = null;
            $panicPrimaryTrigger = null;
            $fearCount = null;
            $availability['panic_score'] = 'unavailable';
            $availability['fear_count'] = 'unavailable';
        } else {
            $panicRow = $wpdb->get_row($wpdb->prepare("SELECT panic_score, primary_trigger FROM {$wpdb->prefix}cnm_panic_trigger_detector WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId));
            $panicScore = $panicRow ? (int)$panicRow->panic_score : 0;
            $panicPrimaryTrigger = $panicRow ? $panicRow->primary_trigger : null;
            $fearCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_fear_deconstructor WHERE student_id = %d", $studentId));
            $availability['panic_score'] = 'available';
            $availability['fear_count'] = 'available';
        }

        // 5. Win Vault Summaries
        if ($isParentCaller || !$hasRefocus) {
            $totalWins = 0;
            $totalXp = 0;
            $recentWinsRows = [];
        } else {
            $totalWins = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d", $studentId));
            $totalXp = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(xp_earned), 0) FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d", $studentId));
            $table_win_vault = $wpdb->prefix . 'cnm_win_vault';
            $recentWinsRows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$table_win_vault} WHERE student_id = %d ORDER BY created_at DESC LIMIT 5",
                $studentId
            ), ARRAY_A) ?: [];
        }

        // 6. Next Best Recommended Action (Algorithmically Priority-Ranked & Permission-Safe)
        $nextBestAction = null;

        if ($isParentCaller) {
            // Parent view: Strictly academic and parent-safe recommendations
            if ($hasRefocus && $todayMissionsAssigned === 0) {
                $nextBestAction = [
                    'action_title'     => "Plan Today's Missions",
                    'reason'           => 'Encourage your student to build their daily execution queue in Weekly Power Planner.',
                    'supporting_signal'=> '0 Missions Assigned Today',
                    'action_label'     => 'View Weekly Power Planner',
                    'action_url'       => home_url('/refocus/power-planner'),
                    'evidence_tool'    => 'refocus'
                ];
            } elseif ($hasRise && $testsCount === 0) {
                $nextBestAction = [
                    'action_title'     => 'Log Test Result',
                    'reason'           => 'Encourage your student to log test results to build their Exam Readiness baseline.',
                    'supporting_signal'=> '0 Test Results Logged',
                    'action_label'     => 'View Readiness Status',
                    'action_url'       => home_url('/dashboard'),
                    'evidence_tool'    => 'rise'
                ];
            } else {
                $nextBestAction = [
                    'action_title'     => 'Review Academic Progress',
                    'reason'           => 'Monitor study milestones and syllabus completion across active subjects.',
                    'supporting_signal'=> 'Active Study Progress',
                    'action_label'     => 'View Dashboard',
                    'action_url'       => home_url('/dashboard'),
                    'evidence_tool'    => 'refocus'
                ];
            }
        } elseif (!$isParentCaller && $hasRise && $hasRewire && !empty($latestDump['stress_level']) && in_array($latestDump['stress_level'], ['High', 'Critical'])) {
            $nextBestAction = [
                'action_title'     => 'Deploy Reset Engine',
                'reason'           => 'High stress level detected in your recent reflection.',
                'supporting_signal'=> 'Stress Level: ' . $latestDump['stress_level'],
                'action_label'     => 'Launch Reset Engine',
                'action_url'       => home_url('/rewire/reset-engine'),
                'evidence_tool'    => 'rewire'
            ];
        } elseif ($hasRefocus && $todayMissionsAssigned === 0) {
            $nextBestAction = [
                'action_title'     => "Plan Today's Missions",
                'reason'           => 'Build your daily execution queue in Weekly Power Planner to structure today’s study session.',
                'supporting_signal'=> '0 Missions Assigned Today',
                'action_label'     => 'Open Weekly Power Planner',
                'action_url'       => home_url('/refocus/power-planner'),
                'evidence_tool'    => 'refocus'
            ];
        } elseif ($hasRefocus && $todayFocusCount === 0) {
            $nextBestAction = [
                'action_title'     => 'Complete a Focus Study Session',
                'reason'           => 'Execute an uninterrupted focus block to protect your study streak and record progress.',
                'supporting_signal'=> '0 Focus Sessions Logged Today',
                'action_label'     => 'Log Study Session',
                'action_url'       => '#study-modal',
                'evidence_tool'    => 'refocus'
            ];
        } elseif ($hasRewire && $todayBugsCount === 0) {
            $nextBestAction = [
                'action_title'     => 'Review / Log Cognitive Bugs',
                'reason'           => 'Identify and eliminate cognitive friction points in Bug Tracker to prevent repeated test errors.',
                'supporting_signal'=> '0 Bugs Logged Today',
                'action_label'     => 'Open Bug Tracker',
                'action_url'       => home_url('/rewire/bug-tracker'),
                'evidence_tool'    => 'rewire'
            ];
        } else {
            $nextBestAction = [
                'action_title'     => 'Daily Targets Accomplished!',
                'reason'           => 'All core daily study actions completed. Continue executing planned missions to build your streak.',
                'supporting_signal'=> 'All Core Actions Completed',
                'action_label'     => 'View Telemetry',
                'action_url'       => home_url('/dashboard'),
                'evidence_tool'    => $hasRefocus ? 'refocus' : 'overview'
            ];
        }

        // Stress level derivation
        if ($isParentCaller || !$hasRise) {
            $stressLevel = 'Unavailable';
        } else {
            $stressLevel = $latestDump['stress_level'] ?? 'Medium';
        }

        // Dynamic System Status Derivation (Rule #4)
        $systemStatus = 'DATA COLLECTION';
        if ($testsCount > 0 || $focusCount > 0 || $missionsCount > 0) {
            $latestStress = ($hasRise && !$isParentCaller) ? ($latestDump['stress_level'] ?? 'Low') : 'Low';
            if ($latestStress === 'High' || $latestStress === 'Critical') {
                $systemStatus = 'RECOVERY REQUIRED';
            } elseif (count($activeWeaknesses) >= 3 || $confidenceScore < 40) {
                $systemStatus = 'ATTENTION REQUIRED';
            } elseif ($activeStudyDays >= 2) {
                $systemStatus = 'ON TRACK';
            } else {
                $systemStatus = 'DATA COLLECTION';
            }
        }

        // System Health Diagnostics Status (Rule #5)
        $systemHealthStatus = 'NO ACTIVE SIGNAL';
        if ($testsCount > 0 || $focusCount > 0 || (!empty($latestDump) && $hasRise && !$isParentCaller)) {
            $latestStress = ($hasRise && !$isParentCaller) ? ($latestDump['stress_level'] ?? 'Low') : 'Low';
            if (in_array($latestStress, ['High', 'Critical'])) {
                $systemHealthStatus = 'RECOVERY RECOMMENDED';
            } elseif (count($activeWeaknesses) > 2) {
                $systemHealthStatus = 'ELEVATED FRICTION';
            } else {
                $systemHealthStatus = 'STABLE';
            }
        }

        $availability['readiness_score'] = $hasRise ? 'available' : 'unavailable';

        $dto = new DashboardDTO([
            'student_id' => $studentId,
            'total_xp' => (int) $row->xp_total,
            'telemetry_exists' => ($testsCount > 0 || $focusCount > 0 || $missionsCount > 0),
            'tests_count' => $hasRise ? $testsCount : 0,
            'focus_count' => $hasRefocus ? $focusCount : 0,
            'missions_count' => $hasRefocus ? $missionsCount : 0,
            'readiness_score' => $hasRise ? (int) $row->readiness_score : null,
            'readiness_tier' => $hasRise ? $row->readiness_state : 'Unavailable',
            'stress_level' => $stressLevel,
            'availability' => $availability,
            'current_band' => $hasRefocus ? $row->predicted_rank : 'Unavailable',
            'potential_band' => $hasRefocus ? $row->potential_rank : 'Unavailable',
            'potential_upgrade' => $hasRefocus ? $this->calculatePotentialUpgrade($row->predicted_rank, $row->potential_rank) : 'Unavailable',
            'predicted_rank_confidence' => $predictedRankConfidence,
            'predicted_rank_trajectory' => $predictedRankTrajectory,
            'biggest_unlock_factor' => $biggestUnlockFactor,
            'daily_missions' => $dailyMissions,
            'active_weaknesses' => $activeWeaknesses,
            'stress_history' => $stressHistory,
            'weekly_missions_history' => $hasRefocus ? $weeklyMissionsHistory : [],
            'weekly_study_engagement' => $hasRefocus ? $weeklyStudyEngagement : [],
            'weekly_active_minutes' => $hasRefocus ? $weeklyActiveMinutes : 0,
            'consistency_rate' => $hasRefocus ? $consistencyRate : 0,
            'recent_brain_dumps' => $recentBrainDumps,
            'recent_wins' => $recentWinsRows,
            'system_status' => $systemStatus,
            'next_best_action' => $nextBestAction,
            'system_health_status' => $systemHealthStatus,
            'streak_count' => $hasRefocus ? $streakCount : 0,
            'freeze_cards_left' => $hasRefocus ? $freezeCardsLeft : 0,
            'subject_breakdown' => $subjectBreakdown,
            'strongest_subject' => $strongestSubject,
            'weakest_subject' => $weakestSubject,
            'cognitive_bugs_count' => $cognitiveBugsCount,
            'identity_statement' => $latestIdentityStatement,
            'panic_score' => $panicScore,
            'panic_primary_trigger' => $panicPrimaryTrigger,
            'fear_count' => $fearCount,
            'total_wins_count' => $totalWins,
            'total_xp_sum' => $totalXp,
            'today_missions_assigned' => $todayMissionsAssigned,
            'today_missions_completed' => $todayMissionsCompleted,
            'system_actions' => $systemActions,
            'readiness_history' => [],
            'subject_readiness' => [],
            'subject_test_counts' => [],
            'test_score_component' => 0,
            'mission_component' => 0,
            'consistency_component' => 0,
            'focus_component' => 0,
            'weakness_component' => 0,
            'is_readiness_calculated' => $hasRise && ($testsCount > 0 || $focusCount > 0),
            'readiness_display_text' => null,
            'readiness_explanation' => null,
            'confidence_score' => $confidenceScore,
            'confidence_status' => $confidenceStatus,
            'readiness_unlocked' => $readinessUnlocked,
            'predicted_rank_unlocked' => $predictedRankUnlocked,
            'potential_rank_unlocked' => $potentialRankUnlocked,
            'active_study_days' => $hasRefocus ? $activeStudyDays : 0,
            
            // Intelligence properties
            'lastActivity' => $row->last_activity ?? null,
            'activeTool' => $row->active_tool ?? null,
            'dailyFocusTime' => $hasRefocus ? (int) ($row->daily_focus_time ?? 0) : 0,
            'todayXp' => (int) ($row->today_xp ?? 0),
            'weeklyXp' => (int) ($row->weekly_xp ?? 0),
            'consistencyScore' => $hasRefocus ? (int) ($row->consistency_score ?? 0) : 0,
            'nextRecommendedAction' => $row->next_recommended_action ?? null,
            'lastSync' => $row->last_sync ?? null,
            'course_progress' => (class_exists(\CNM\Dashboard\Database\LectureProgressRepository::class) && \CNM\Dashboard\App\Container::getInstance()->has(\CNM\Dashboard\Database\LectureProgressRepository::class)) ? cnm_app(\CNM\Dashboard\Database\LectureProgressRepository::class)->getStudentSummary($studentId) : [],

            'calibration_status' => new \CNM\Dashboard\DTOs\CalibrationStatusDTO([
                'confidenceScore' => $confidenceScore,
                'confidenceStatus' => $confidenceStatus,
                'readinessUnlocked' => $readinessUnlocked,
                'predictedRankUnlocked' => $predictedRankUnlocked,
                'potentialRankUnlocked' => $potentialRankUnlocked,
                'activeStudyDays' => $hasRefocus ? $activeStudyDays : 0,
                'testsCompleted' => $hasRise ? $testsCount : 0,
                'focusSessionsCompleted' => $hasRefocus ? $focusCount : 0,
            ]),
        ]);

        $this->cache->set($cacheKey, $dto, 60);

        return $dto;
    }

    /**
     * Map current and potential band names to index hierarchy and return standard upgrade message.
     *
     * @param string $currentBand
     * @param string $potentialBand
     * @return string
     */
    protected function calculatePotentialUpgrade(string $currentBand, string $potentialBand): string {
        $bandsOrder = [
            'Foundation Band (Top 50%+)' => 0,
            'Building Band (Top 50%)' => 1,
            'Developing Band (Top 35%)' => 2,
            'Progressing Band (Top 20%)' => 3,
            'Competitive Band (Top 10%)' => 4,
            'Strong Band (Top 5%)' => 5,
            'Advanced Band (Top 3%)' => 6,
            'Elite Band (Top 1%)' => 7,
        ];

        $currentIndex = $bandsOrder[$currentBand] ?? 0;
        $potentialIndex = $bandsOrder[$potentialBand] ?? 0;

        $delta = $potentialIndex - $currentIndex;

        if ($delta <= 0) {
            return 'No Upgrade';
        }

        return $delta === 1 ? '1 Band Higher' : "{$delta} Bands Higher";
    }
}
