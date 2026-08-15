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
    public function getDashboardData(int $studentId): DashboardDTO {
        if ($studentId <= 0) {
            return new DashboardDTO([
                'student_id' => 0,
                'telemetry_exists' => false,
                'tests_count' => 0,
                'focus_count' => 0,
                'missions_count' => 0,
                'readiness_score' => 0,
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

        $cacheKey = "dashboard:{$studentId}";
        
        // Always bypass transient cache for live student telemetry on request
        // $cached = $this->cache->get($cacheKey);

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

        $activeFocus = $row->active_focus_session ? json_decode($row->active_focus_session, true) : null;
        $notifications = $row->notifications ? json_decode($row->notifications, true) : [];

        // Fetch live recent Brain Dumps directly from authoritative repository
        $recentBrainDumps = $this->brainDumpRepository->getRecentDumps($studentId, 5);
        $latestDump = !empty($recentBrainDumps) ? $recentBrainDumps[0] : ($row->latest_brain_dump ? json_decode($row->latest_brain_dump, true) : null);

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

        $readinessUnlocked = false;
        $confidenceScore = 0;
        $confidenceStatus = 'Collecting Data';

        $readinessRow = $wpdb->get_row($wpdb->prepare("SELECT is_unlocked, confidence_score, confidence_status FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d LIMIT 1", $studentId));
        if ($readinessRow) {
            $readinessUnlocked = (bool) (!empty($readinessRow->is_unlocked));
            $confidenceScore = (int) ($readinessRow->confidence_score ?? 0);
            $confidenceStatus = $readinessRow->confidence_status ?? 'Collecting Data';
        }

        // Active weaknesses
        $activeWeaknesses = $this->repository->getWeaknesses($studentId);

        // Histories & engagement (query only if snapshot has no metrics or as quick summary)
        $stressHistory = [];
        $weeklyMissionsHistory = [];
        $weeklyStudyEngagement = [];
        $weeklyActiveMinutes = 0;
        $consistencyRate = 0;
        // Preserved live recent Brain Dumps array from repository
        if (empty($recentBrainDumps) && $latestDump) {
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
            "SELECT DISTINCT DATE(completed_at) FROM {$wpdb->prefix}cnm_focus_sessions WHERE student_id = %d AND (completion_status = 'completed' OR completion_status IS NULL)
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

        $strongestSubject = null;
        $weakestSubject = null;
        $maxSubScore = -1;
        $minSubScore = 999;

        $subjectBreakdown = [];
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
                continue; // Strictly exclude non-allowed subjects
            }
            $subjectBreakdown[$sName]['focus_sessions'] = (int)$fRow['session_count'];
            $subjectBreakdown[$sName]['focus_minutes']  = (int)round($fRow['total_seconds'] / 60);
        }

        // 3. Cognitive Bugs & REWIRE Data
        $cognitiveBugsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_cognitive_bugs WHERE student_id = %d", $studentId));
        $latestIdentityStatement = $wpdb->get_var($wpdb->prepare("SELECT identity_statement FROM {$wpdb->prefix}cnm_identity_audits WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId));

        // 3b. Today Mission Telemetry (Requirement 5)
        $todayStr = date('Y-m-d');
        $todayMissionsAssigned = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_daily_missions WHERE student_id = %d AND assigned_date = %s", $studentId, $todayStr));
        $todayMissionsCompleted = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_daily_missions WHERE student_id = %d AND assigned_date = %s AND (is_completed = 1 OR mission_status = 'Completed')", $studentId, $todayStr));

        // 3c. System Recommended Actions (Requirements 7, 8, 9)
        $todayFocusCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_focus_sessions WHERE student_id = %d AND DATE(completed_at) = %s AND completion_status = 'completed'", $studentId, $todayStr));
        $todayBugsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_cognitive_bugs WHERE student_id = %d AND DATE(logged_at) = %s", $studentId, $todayStr));

        $systemActions = [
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

        // 4. Panic Detector & RISE Data
        $panicRow = $wpdb->get_row($wpdb->prepare("SELECT panic_score, primary_trigger FROM {$wpdb->prefix}cnm_panic_trigger_detector WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId));
        $panicScore = $panicRow ? (int)$panicRow->panic_score : 0;
        $panicPrimaryTrigger = $panicRow ? $panicRow->primary_trigger : null;
        $fearCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_fear_deconstructor WHERE student_id = %d", $studentId));

        // 5. Win Vault Summaries
        $totalWins = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d", $studentId));
        $totalXp = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(xp_earned), 0) FROM {$wpdb->prefix}cnm_win_vault WHERE student_id = %d", $studentId));

        // 6. Next Best Recommended Action (Algorithmically Priority-Ranked)
        $nextBestAction = null;
        if ($todayMissionsAssigned === 0) {
            $nextBestAction = [
                'action_title'     => "Plan Today's Missions",
                'reason'           => 'Build your daily execution queue in Weekly Power Planner to structure today’s study session.',
                'supporting_signal'=> '0 Missions Assigned Today',
                'action_label'     => 'Open Weekly Power Planner',
                'action_url'       => home_url('/refocus/power-planner'),
                'evidence_tool'    => 'refocus'
            ];
        } elseif ($testsCount === 0) {
            $nextBestAction = [
                'action_title'     => 'Log Real Test Result',
                'reason'           => 'Log your full-length mock or chapter test scores in Performance to establish your Exam Readiness baseline.',
                'supporting_signal'=> '0 Test Results Logged',
                'action_label'     => 'Log Test Result',
                'action_url'       => home_url('/dashboard#add-test'),
                'evidence_tool'    => 'rise'
            ];
        }

        // Fetch recent wins directly from wp_cnm_win_vault
        $table_win_vault = $wpdb->prefix . 'cnm_win_vault';
        $recentWinsRows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table_win_vault} WHERE student_id = %d ORDER BY created_at DESC LIMIT 5",
            $studentId
        ), ARRAY_A) ?: [];

        // Dynamic System Status Derivation (Rule #4)
        $systemStatus = 'DATA COLLECTION';
        if ($testsCount > 0 || $focusCount > 0 || $missionsCount > 0) {
            $latestStress = $latestDump['stress_level'] ?? 'Low';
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

        // CNM Mentor / Next Best Action Decision Engine (Phase 18)
        if (!empty($latestDump['stress_level']) && in_array($latestDump['stress_level'], ['High', 'Critical'])) {
            $nextBestAction = [
                'action_title'     => 'Deploy Reset Engine',
                'reason'           => 'High stress level detected in your recent reflection.',
                'supporting_signal'=> 'Stress Level: ' . $latestDump['stress_level'],
                'action_label'     => 'Launch Reset Engine',
                'action_url'       => home_url('/rewire/reset-engine'),
                'evidence_tool'    => 'rewire'
            ];
        } elseif ($todayMissionsAssigned === 0) {
            $nextBestAction = [
                'action_title'     => "Plan Today's Missions",
                'reason'           => 'Build your daily execution queue in Weekly Power Planner to structure today’s study session.',
                'supporting_signal'=> '0 Missions Assigned Today',
                'action_label'     => 'Open Weekly Power Planner',
                'action_url'       => home_url('/refocus/power-planner'),
                'evidence_tool'    => 'refocus'
            ];
        } elseif ($todayFocusCount === 0) {
            $nextBestAction = [
                'action_title'     => 'Complete a Focus Study Session',
                'reason'           => 'Execute an uninterrupted focus block to protect your study streak and record progress.',
                'supporting_signal'=> '0 Focus Sessions Logged Today',
                'action_label'     => 'Log Study Session',
                'action_url'       => '#study-modal',
                'evidence_tool'    => 'refocus'
            ];
        } elseif ($todayBugsCount === 0) {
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
                'evidence_tool'    => 'refocus'
            ];
        }

        // System Health Diagnostics Status (Rule #5)
        $systemHealthStatus = 'NO ACTIVE SIGNAL';
        if ($testsCount > 0 || $focusCount > 0 || !empty($latestDump)) {
            $latestStress = $latestDump['stress_level'] ?? 'Low';
            if (in_array($latestStress, ['High', 'Critical'])) {
                $systemHealthStatus = 'RECOVERY RECOMMENDED';
            } elseif (count($activeWeaknesses) > 2) {
                $systemHealthStatus = 'ELEVATED FRICTION';
            } else {
                $systemHealthStatus = 'STABLE';
            }
        }

        $dto = new DashboardDTO([
            'student_id' => $studentId,
            'total_xp' => (int) $row->xp_total,
            'telemetry_exists' => ($testsCount > 0 || $focusCount > 0 || $missionsCount > 0),
            'tests_count' => $testsCount,
            'focus_count' => $focusCount,
            'missions_count' => $missionsCount,
            'readiness_score' => (int) $row->readiness_score,
            'readiness_tier' => $row->readiness_state,
            'stress_level' => $latestDump['stress_level'] ?? 'Medium',
            'current_band' => $row->predicted_rank,
            'potential_band' => $row->potential_rank,
            'potential_upgrade' => $this->calculatePotentialUpgrade($row->predicted_rank, $row->potential_rank),
            'predicted_rank_confidence' => $predictedRankConfidence,
            'predicted_rank_trajectory' => $predictedRankTrajectory,
            'biggest_unlock_factor' => $biggestUnlockFactor,
            'daily_missions' => $dailyMissions,
            'active_weaknesses' => $activeWeaknesses,
            'stress_history' => $stressHistory,
            'weekly_missions_history' => $weeklyMissionsHistory,
            'weekly_study_engagement' => $weeklyStudyEngagement,
            'weekly_active_minutes' => $weeklyActiveMinutes,
            'consistency_rate' => $consistencyRate,
            'recent_brain_dumps' => $recentBrainDumps,
            'recent_wins' => $recentWinsRows,
            'system_status' => $systemStatus,
            'next_best_action' => $nextBestAction,
            'system_health_status' => $systemHealthStatus,
            'streak_count' => $streakCount,
            'freeze_cards_left' => $freezeCardsLeft,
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
            'is_readiness_calculated' => ($testsCount > 0 || $focusCount > 0),
            'readiness_display_text' => null,
            'readiness_explanation' => null,
            'confidence_score' => $confidenceScore,
            'confidence_status' => $confidenceStatus,
            'readiness_unlocked' => $readinessUnlocked,
            'predicted_rank_unlocked' => $predictedRankUnlocked,
            'potential_rank_unlocked' => $potentialRankUnlocked,
            'active_study_days' => $activeStudyDays,
            
            // Intelligence properties
            'lastActivity' => $row->last_activity ?? null,
            'activeTool' => $row->active_tool ?? null,
            'dailyFocusTime' => (int) ($row->daily_focus_time ?? 0),
            'todayXp' => (int) ($row->today_xp ?? 0),
            'weeklyXp' => (int) ($row->weekly_xp ?? 0),
            'consistencyScore' => (int) ($row->consistency_score ?? 0),
            'nextRecommendedAction' => $row->next_recommended_action ?? null,
            'lastSync' => $row->last_sync ?? null,

            'calibration_status' => new \CNM\Dashboard\DTOs\CalibrationStatusDTO([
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
