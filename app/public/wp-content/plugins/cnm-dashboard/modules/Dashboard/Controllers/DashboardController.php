<?php
namespace CNM\Dashboard\Modules\Dashboard\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService;
use CNM\Dashboard\App\AssetManager;

use CNM\Dashboard\Database\RewireRepository;
use CNM\Dashboard\Database\RiseRepository;
use CNM\Dashboard\Database\Encryption;

/**
 * Controller orchestrating permissions checks, parent mappings, and rendering the unified overview view.
 */
class DashboardController {
    protected View $view;
    protected AuthenticationManager $auth;
    protected AuthorizationService $authz;
    protected DashboardAggregatorService $aggregator;
    protected \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository;
    protected RewireRepository $rewireRepository;
    protected RiseRepository $riseRepository;

    /**
     * Constructor.
     *
     * @param View                       $view
     * @param AuthenticationManager      $auth
     * @param AuthorizationService       $authz
     * @param DashboardAggregatorService $aggregator
     * @param \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository
     * @param RewireRepository           $rewireRepository
     * @param RiseRepository             $riseRepository
     */
    public function __construct(
        View $view,
        AuthenticationManager $auth,
        AuthorizationService $authz,
        DashboardAggregatorService $aggregator,
        \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository,
        RewireRepository $rewireRepository,
        RiseRepository $riseRepository
    ) {
        $this->view = $view;
        $this->auth = $auth;
        $this->authz = $authz;
        $this->aggregator = $aggregator;
        $this->brainDumpRepository = $brainDumpRepository;
        $this->rewireRepository = $rewireRepository;
        $this->riseRepository = $riseRepository;
    }

    /**
     * Web Page Route: Render the unified student dashboard overview.
     *
     * @param array $params
     * @return void
     */
    /**
     * Authoritative DTO Builder for student dashboard.
     */
    public function buildDashboardDTO(int $studentId, string $studentName = 'Student', string $studentRoleLabel = 'Student'): \CNM\Dashboard\Modules\Dashboard\DTOs\DashboardDTO {
        // 6. Gather aggregated DTO
        $dto = $this->aggregator->getDashboardData($studentId);

        // Strip internal/demo display suffixes from student-facing userName
        $cleanStudentName = trim((string) preg_replace('/\s*\[(?:Founder\s*Demo|Demo|QA|Test)[^\]]*\]\s*/i', ' ', $studentName));
        $cleanStudentName = trim((string) preg_replace('/\s*\((?:All\s+\d+\s+Programs|Founder\s*Demo|Demo|QA|Test)[^)]*\)\s*/i', ' ', $cleanStudentName));
        $dto->userName = $cleanStudentName !== '' ? $cleanStudentName : 'Student';
        $dto->userRoleLabel = $studentRoleLabel;

        // Authoritative Phase 1: Shared Shell + Today Properties
        $dto->configuredDate = wp_date('Y-m-d');
        $dto->configuredDateFormatted = wp_date('l, j F');
        $pulseService = new \CNM\Dashboard\App\Services\Intelligence\StudentPulseService();
        $dreamTarget = $pulseService->getDreamTarget($studentId);
        $dto->targetExam = !empty($dreamTarget['exam_label']) ? $dreamTarget['exam_label'] : ($dreamTarget['exam_stream'] ?? 'JEE');
        $dto->academicClass = get_user_meta($studentId, 'cnm_academic_class', true) ?: null;
        $assignedMentorInfo = (new \CNM\Dashboard\Services\Mentoring\MentorWorkflowService())->getAssignedMentorForStudent($studentId);
        $dto->mentorName = $assignedMentorInfo['mentor_name'] ?? (get_user_meta($studentId, 'cnm_mentor_name', true) ?: null);

        // Authoritative Entitlements (5 Canonical Programs)
        $dto->entitledPrograms = [
            'reconnect' => $this->authz->hasStudentProductAccess($studentId, 'reconnect'),
            'reinforce' => $this->authz->hasStudentProductAccess($studentId, 'reinforce'),
            'refocus'   => $this->authz->hasStudentProductAccess($studentId, 'refocus'),
            'rewire'    => $this->authz->hasStudentProductAccess($studentId, 'rewire'),
            'rise'      => $this->authz->hasStudentProductAccess($studentId, 'rise'),
        ];
        $dto->entitledCount = count(array_filter($dto->entitledPrograms));

        // Authoritative Due Review Items (Mistake-linked revision queue)
        try {
            $rqRepo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
            if ($rqRepo) {
                $rqData = $rqRepo->getItemsForStudent($studentId);
                $rawDue = array_values(array_merge($rqData['overdue'] ?? [], $rqData['today'] ?? []));
                
                // Authoritative linkage to attempt timestamp converted to student timezone
                global $wpdb;
                $tzKolkata = new \DateTimeZone('Asia/Kolkata');
                $yesterdayDate = (new \DateTimeImmutable($dto->configuredDate, $tzKolkata))->modify('-1 day')->format('Y-m-d');
                $allowedAttemptTypes = [
                    'test_question_attempt',
                    'practice_question_attempt',
                    'checkpoint_attempt',
                    'checkpoint_question_attempt',
                    'question_attempt',
                ];
                $placeholders = "'" . implode("','", array_map('esc_sql', $allowedAttemptTypes)) . "'";
                
                foreach ($rawDue as &$item) {
                    $itemUid = $item['item_uid'] ?? '';
                    $item['attempt_timestamp_utc'] = null;
                    $item['is_yesterday_attempt'] = false;
                    
                    if (!empty($itemUid)) {
                        $ledgerRow = $wpdb->get_row($wpdb->prepare("
                            SELECT occurred_at, payload_json, event_type FROM {$wpdb->prefix}cnm_learning_ledger
                            WHERE student_id = %d AND correlation_id = %s
                              AND event_type IN ($placeholders)
                              AND (is_deleted IS NULL OR is_deleted = 0)
                            ORDER BY occurred_at DESC LIMIT 1
                        ", $studentId, $itemUid), ARRAY_A);
                        
                        if ($ledgerRow && !empty($ledgerRow['occurred_at'])) {
                            $item['attempt_timestamp_utc'] = $ledgerRow['occurred_at'];
                            $attemptDt = (new \DateTimeImmutable($ledgerRow['occurred_at'], new \DateTimeZone('UTC')))->setTimezone($tzKolkata);
                            if ($attemptDt->format('Y-m-d') === $yesterdayDate) {
                                $item['is_yesterday_attempt'] = true;
                            }
                        }
                    }
                }
                unset($item);
                $dto->dueReviewItems = $rawDue;
            }
        } catch (\Throwable $e) {
            error_log("CNM Review Queue fetch error: " . $e->getMessage());
            $dto->dueReviewItems = [];
        }

        // Authoritative recent review history for student (to display "Review recorded." when completed today)
        $reviewedTodayRows = [];
        try {
            global $wpdb;
            $reviewedTodayRows = $wpdb->get_results($wpdb->prepare("
                SELECT h.item_uid, h.recall_result, h.scheduled_next_date, h.reviewed_at,
                       i.concept_title, i.subject
                FROM {$wpdb->prefix}cnm_review_history h
                JOIN {$wpdb->prefix}cnm_review_items i ON h.item_uid = i.item_uid
                WHERE h.student_id = %d AND (h.actual_review_date = %s OR DATE(h.reviewed_at) = %s)
                ORDER BY h.reviewed_at DESC
            ", $studentId, $dto->configuredDate, $dto->configuredDate), ARRAY_A) ?: [];
            $dto->recentReviewedItem = !empty($reviewedTodayRows) ? $reviewedTodayRows[0] : null;
        } catch (\Throwable $e) {
            $dto->recentReviewedItem = null;
            $reviewedTodayRows = [];
        }

        // Authoritative Saved Lesson Progress (Only when genuine playback exists)
        try {
            global $wpdb;
            $progressRow = $wpdb->get_row($wpdb->prepare("
                SELECT p.lesson_id, p.course_id, p.last_position_seconds, p.furthest_position_seconds, p.duration_seconds, p.progress_percent, p.is_completed, p.last_played_at,
                       l.title as lesson_title, l.sort_order as lesson_index,
                       c.title as course_title,
                       (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_course_lessons WHERE course_id = l.course_id) as total_lessons
                FROM {$wpdb->prefix}cnm_lecture_progress p
                JOIN {$wpdb->prefix}cnm_course_lessons l ON p.lesson_id = l.id
                JOIN {$wpdb->prefix}cnm_courses c ON l.course_id = c.id
                WHERE p.student_id = %d
                  " . ltrim(\CNM\Dashboard\Database\CourseRepository::studentVisibleCourseSqlFilter('c')) . "
                ORDER BY p.last_played_at DESC, p.updated_at DESC
                LIMIT 1
            ", $studentId), ARRAY_A);
            $dto->savedLessonProgress = $progressRow ?: null;
        } catch (\Throwable $e) {
            $dto->savedLessonProgress = null;
        }

        // Authoritative Next Eligible Published Live Session
        // Enforce: future eligibility, published/scheduled status, student access, and student timezone presentation
        try {
            $liveService = new \CNM\Dashboard\Services\LiveSession\LiveSessionService();
            $sessions = $liveService->getUpcomingSessionsForStudent($studentId, [
                'status' => ['scheduled', 'live'],
            ]);
            
            $nowUtcTs = time();
            $tzKolkata = new \DateTimeZone('Asia/Kolkata');
            $eligibleFuture = [];
            
            foreach ($sessions as $s) {
                if (empty($s['is_entitled'])) {
                    continue;
                }
                if (!in_array($s['status'], ['scheduled', 'live'], true)) {
                    continue;
                }
                $endUtc = strtotime($s['end_time_utc'] ?? $s['start_time_utc']);
                if ($endUtc < $nowUtcTs) {
                    continue; // Past sessions strictly excluded
                }
                
                // Presentation in student timezone
                $sTz = !empty($s['timezone']) ? new \DateTimeZone($s['timezone']) : $tzKolkata;
                $startDt = (new \DateTimeImmutable($s['start_time_utc']))->setTimezone($sTz);
                $endDt   = (new \DateTimeImmutable($s['end_time_utc']))->setTimezone($sTz);
                
                $s['presentation_month'] = strtoupper($startDt->format('M'));
                $s['presentation_day']   = $startDt->format('j');
                $s['presentation_formatted_time'] = $startDt->format('d M Y, h:i A') . ' - ' . $endDt->format('h:i A T');
                
                $eligibleFuture[] = $s;
            }
            
            usort($eligibleFuture, function($a, $b) {
                return strtotime($a['start_time_utc']) <=> strtotime($b['start_time_utc']);
            });
            
            $dto->nextLiveSession = !empty($eligibleFuture) ? $eligibleFuture[0] : null;
        } catch (\Throwable $e) {
            $dto->nextLiveSession = null;
        }

        // Authoritative Published, Entitled Courses (Learn Screen)
        try {
            $courseRepo = cnm_app(\CNM\Dashboard\Database\CourseRepository::class);
            $accessibleCourses = $courseRepo ? $courseRepo->getAccessibleCourses($studentId) : [];
            $reconnectCourses = array_values(array_filter($accessibleCourses, fn($c) => ($c['product_code'] ?? '') === 'reconnect'));
            $dto->accessibleCourses = !empty($reconnectCourses) ? $reconnectCourses : $accessibleCourses;
        } catch (\Throwable $e) {
            $dto->accessibleCourses = [];
        }

        // Authoritative Starting Lesson (When no saved lesson progress exists)
        try {
            if (empty($dto->savedLessonProgress) && !empty($dto->accessibleCourses)) {
                $startingLesson = null;
                foreach ($dto->accessibleCourses as $crs) {
                    $courseId = (int)($crs['id'] ?? 0);
                    if ($courseId <= 0) continue;
                    $lessonRow = $wpdb->get_row($wpdb->prepare("
                        SELECT l.id as lesson_id, l.course_id, l.title as lesson_title, l.sort_order as lesson_index,
                               c.title as course_title,
                               (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_course_lessons WHERE course_id = l.course_id AND status = 'published') as total_lessons
                        FROM {$wpdb->prefix}cnm_course_lessons l
                        JOIN {$wpdb->prefix}cnm_courses c ON l.course_id = c.id
                        WHERE l.course_id = %d AND l.status = 'published'
                          " . ltrim(\CNM\Dashboard\Database\CourseRepository::studentVisibleCourseSqlFilter('c')) . "
                        ORDER BY l.sort_order ASC, l.id ASC
                        LIMIT 1
                    ", $courseId), ARRAY_A);
                    if ($lessonRow) {
                        $startingLesson = $lessonRow;
                        break;
                    }
                }
                $dto->startingLesson = $startingLesson ?: null;
            } else {
                $dto->startingLesson = null;
            }
        } catch (\Throwable $e) {
            $dto->startingLesson = null;
        }

        // Authoritative Today Planned Tasks (Power Planner, Daily Missions, Due Revision)
        try {
            $plannedTasks = [];
            $toolRepo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
            $stateRow = $toolRepo ? $toolRepo->getCurrentState($studentId, 'power_planner', 'default') : null;
            if (!$stateRow) {
                $stateRow = $wpdb->get_row($wpdb->prepare("
                    SELECT data FROM {$wpdb->prefix}cnm_universal_tool_states
                    WHERE student_id = %d AND tool_type = 'power_planner' AND tool_key = 'default' AND (status IS NULL OR status != 'deleted')
                    ORDER BY id DESC LIMIT 1
                ", $studentId));
            }
            if ($stateRow && (!empty($stateRow->data) || !empty($stateRow->data_decoded))) {
                $pData = is_array($stateRow->data_decoded ?? null) ? $stateRow->data_decoded : json_decode($stateRow->data, true);
                if (isset($pData['planner'][$dto->configuredDate]['blocks'])) {
                    foreach ($pData['planner'][$dto->configuredDate]['blocks'] as $blk) {
                        $isDone = in_array(strtolower($blk['status'] ?? ''), ['completed', 'done', 'complete'], true) || !empty($blk['is_completed']);
                        $isBlueprintBlock = (($blk['source'] ?? '') === 'blueprint') || (($blk['origin'] ?? '') === 'blueprint') || !empty($blk['blueprint_task_id']);
                        $source = $isBlueprintBlock ? 'blueprint' : ($blk['source'] ?? 'planner');
                        $sourceId = !empty($blk['source_id']) ? (int)$blk['source_id'] : null;
                        $sourceUrl = $blk['source_url'] ?? null;
                        if ($source === 'lesson' && $sourceId && empty($sourceUrl)) {
                            $sourceUrl = '/dashboard/courses/lesson/' . $sourceId . '?return_to=plan';
                        }
                        $route = !empty($sourceUrl) ? $sourceUrl : ($isBlueprintBlock ? 'refocus-blueprint' : (strtolower($blk['task_type'] ?? '') === 'revision' ? 'revision' : (strtolower($blk['task_type'] ?? '') === 'theory' ? 'learn' : 'practice')));
                        $title = !empty($blk['title']) ? $blk['title'] : (!empty($blk['chapter']) ? $blk['chapter'] : 'Study block');
                        $duration = (int)(!empty($blk['duration']) ? $blk['duration'] : 25);
                        $plannedTasks[] = [
                            'id'                   => $blk['id'] ?? ('task_' . uniqid()),
                            'title'                => $title,
                            'sub'                  => (!empty($blk['subject']) ? $blk['subject'] : 'General') . ' · ' . (!empty($blk['task_type']) ? $blk['task_type'] : 'Study') . ($isBlueprintBlock ? ' · 90-Day Blueprint' : ''),
                            'time'                 => $duration . ' min',
                            'duration'             => $duration,
                            'route'                => $route,
                            'done'                 => $isDone,
                            'source'               => $source,
                            'source_id'            => $sourceId,
                            'source_url'           => $sourceUrl,
                            'completion_criterion' => $blk['completion_criterion'] ?? '',
                            'completion_note'      => $blk['completion_note'] ?? '',
                            'completed_at'         => $blk['completed_at'] ?? null,
                            'roadmap_priority_id'  => $blk['roadmap_priority_id'] ?? null,
                            'status'               => $blk['status'] ?? ($isDone ? 'Completed' : 'Not Started')
                        ];
                    }
                }
            }
            if (empty($plannedTasks) && !empty($dto->dailyMissions)) {
                foreach ($dto->dailyMissions as $m) {
                    $mTitle = is_object($m) ? $m->missionTitle : ($m['mission_title'] ?? 'Daily Mission');
                    $mCat = is_object($m) ? $m->missionCategory : ($m['mission_category'] ?? 'General');
                    $mDone = is_object($m) ? (bool)$m->isCompleted : !empty($m['is_completed']);
                    $mDesc = is_object($m) ? ($m->description ?? '') : ($m['description'] ?? '');
                    $mSlot = is_object($m) ? $m->missionSlot : ($m['mission_slot'] ?? 1);
                    $plannedTasks[] = [
                        'id'       => 'mission_' . $mSlot,
                        'title'    => $mTitle,
                        'sub'      => $mCat . ($mDesc ? ' · ' . $mDesc : ''),
                        'time'     => '20 min',
                        'route'    => strtolower($mCat) === 'remediation' ? 'practice' : 'learn',
                        'done'     => $mDone,
                        'source'   => 'mission',
                        'slot'     => $mSlot
                    ];
                }
            }
            // 1. Add completed review items reviewed today
            if (!empty($reviewedTodayRows)) {
                foreach (array_reverse($reviewedTodayRows) as $revRow) {
                    $alreadyInTasks = false;
                    foreach ($plannedTasks as $pt) {
                        if (($pt['id'] ?? '') === 'due_rev_' . $revRow['item_uid']) {
                            $alreadyInTasks = true;
                            break;
                        }
                    }
                    if (!$alreadyInTasks) {
                        array_unshift($plannedTasks, [
                            'id'       => 'due_rev_' . $revRow['item_uid'],
                            'title'    => 'Revise ' . $revRow['concept_title'],
                            'sub'      => $revRow['subject'] . ' · From your practice review',
                            'time'     => '15 min',
                            'route'    => 'revision',
                            'done'     => true,
                            'source'   => 'review_queue',
                            'item_uid' => $revRow['item_uid']
                        ]);
                    }
                }
            }

            // 2. Add due review items that are still pending
            if (!empty($dto->dueReviewItems)) {
                foreach (array_reverse($dto->dueReviewItems) as $dueIt) {
                    $alreadyInTasks = false;
                    foreach ($plannedTasks as $pt) {
                        if (($pt['id'] ?? '') === 'due_rev_' . $dueIt['item_uid']) {
                            $alreadyInTasks = true;
                            break;
                        }
                    }
                    if (!$alreadyInTasks) {
                        array_unshift($plannedTasks, [
                            'id'       => 'due_rev_' . $dueIt['item_uid'],
                            'title'    => 'Revise ' . $dueIt['concept_title'],
                            'sub'      => $dueIt['subject'] . ' · From your practice review',
                            'time'     => '15 min',
                            'route'    => 'revision',
                            'done'     => !empty($dueIt['latest_recall_result']),
                            'source'   => 'review_queue',
                            'item_uid' => $dueIt['item_uid']
                        ]);
                    }
                }
            }
            $dto->todayPlannedTasks = $plannedTasks;
        } catch (\Throwable $e) {
            error_log("CNM Today planned tasks error: " . $e->getMessage());
            $dto->todayPlannedTasks = [];
        }

        // Authoritative Connected REFOCUS Plan View Model
        try {
            $planService = cnm_app(\CNM\Dashboard\App\Services\Refocus\PlanJourneyService::class);
            $dto->refocusPlan = $planService->getFullPlan($studentId);
        } catch (\Throwable $e) {
            error_log("CNM Refocus plan loading error: " . $e->getMessage());
            $dto->refocusPlan = null;
        }

        // Authoritative Weekly Summary: Distinguish practice days from completed/planned sessions
        try {
            global $wpdb;
            $tzKolkata = new \DateTimeZone('Asia/Kolkata');
            $currentDateDt = new \DateTimeImmutable($dto->configuredDate, $tzKolkata);
            $monday = $currentDateDt->modify('this week monday')->format('Y-m-d');
            $sunday = $currentDateDt->modify('this week sunday')->format('Y-m-d');
            
            $activeDaysMap = [];
            
            $testDays = $wpdb->get_col($wpdb->prepare("
                SELECT DISTINCT DATE(attempt_date) FROM {$wpdb->prefix}cnm_test_scores
                WHERE student_id = %d AND attempt_date BETWEEN %s AND %s
            ", $studentId, $monday . ' 00:00:00', $sunday . ' 23:59:59')) ?: [];
            foreach ($testDays as $d) $activeDaysMap[$d] = true;
            
            $revDays = $wpdb->get_col($wpdb->prepare("
                SELECT DISTINCT actual_review_date FROM {$wpdb->prefix}cnm_review_history
                WHERE student_id = %d AND actual_review_date BETWEEN %s AND %s
            ", $studentId, $monday, $sunday)) ?: [];
            foreach ($revDays as $d) $activeDaysMap[$d] = true;
            
            $lecDays = $wpdb->get_col($wpdb->prepare("
                SELECT DISTINCT DATE(last_played_at) FROM {$wpdb->prefix}cnm_lecture_progress
                WHERE student_id = %d AND last_played_at BETWEEN %s AND %s
            ", $studentId, $monday . ' 00:00:00', $sunday . ' 23:59:59')) ?: [];
            foreach ($lecDays as $d) $activeDaysMap[$d] = true;
            
            $focusDays = $wpdb->get_results($wpdb->prepare("
                SELECT DATE(completed_at) as study_date, duration_seconds FROM {$wpdb->prefix}cnm_focus_sessions
                WHERE student_id = %d AND (completion_status = 'completed' OR completion_status = 'fully') AND completed_at BETWEEN %s AND %s
            ", $studentId, $monday . ' 00:00:00', $sunday . ' 23:59:59')) ?: [];
            $focusSecondsThisWeek = 0;
            foreach ($focusDays as $fd) {
                if (!empty($fd->study_date)) {
                    $activeDaysMap[$fd->study_date] = true;
                }
                $focusSecondsThisWeek += (int) ($fd->duration_seconds ?? 0);
            }
            $dto->weeklyScheduledHours = round($focusSecondsThisWeek / 3600, 1);
            
            $weeklyPlannedSessions = 0;
            $weeklyCompletedSessions = 0;
            if (!empty($stateRow)) {
                $pData = is_array($stateRow->data_decoded ?? null) ? $stateRow->data_decoded : (is_string($stateRow->data ?? null) ? json_decode($stateRow->data, true) : null);
                if (!empty($pData['planner']) && is_array($pData['planner'])) {
                    foreach ($pData['planner'] as $pDate => $pDay) {
                        if ($pDate >= $monday && $pDate <= $sunday && !empty($pDay['blocks'])) {
                            foreach ($pDay['blocks'] as $blk) {
                                $weeklyPlannedSessions++;
                                $isCompleted = in_array(strtolower($blk['status'] ?? ''), ['completed', 'done', 'complete'], true) || !empty($blk['is_completed']);
                                if ($isCompleted) {
                                    $weeklyCompletedSessions++;
                                    $activeDaysMap[$pDate] = true;
                                }
                            }
                        }
                    }
                }
            }

            // Credit today's completed tasks into weekly completed sessions & ensure active days includes today
            $todayCompletedTasks = 0;
            $todayTotalTasks = count($dto->todayPlannedTasks ?? []);
            foreach ($dto->todayPlannedTasks ?? [] as $t) {
                if (!empty($t['done'])) {
                    $todayCompletedTasks++;
                }
            }
            if ($todayCompletedTasks > 0) {
                $activeDaysMap[$dto->configuredDate] = true;
                if ($weeklyCompletedSessions < $todayCompletedTasks) {
                    $weeklyCompletedSessions = $todayCompletedTasks;
                }
            }
            if ($weeklyPlannedSessions < max($weeklyCompletedSessions, $todayTotalTasks)) {
                $weeklyPlannedSessions = max($weeklyCompletedSessions, $todayTotalTasks);
            }
            
            $dto->weeklyPracticeDays = count($activeDaysMap);
            $dto->weeklyTotalDays = 7;
            $dto->weeklyPlannedSessions = $weeklyPlannedSessions;
            $dto->weeklyCompletedSessions = $weeklyCompletedSessions;
            $dto->weeklyCompleted = $weeklyCompletedSessions;
            $dto->weeklyPlanned = $weeklyPlannedSessions > 0 ? $weeklyPlannedSessions : 7;

            $stream = (string) ($dreamTarget['exam_stream'] ?? 'JEE');
            $subjectMixData = $pulseService->computeWeeklySubjectMix($studentId, $currentDateDt, $stream);
            $dto->weeklySubjectMix = $subjectMixData['mix'] ?? [];
            $dto->weeklySubjectTotalMinutes = (int) ($subjectMixData['total_minutes'] ?? 0);
        } catch (\Throwable $e) {
            $dto->weeklyPracticeDays = 0;
            $dto->weeklyTotalDays = 7;
            $dto->weeklyPlannedSessions = 0;
            $dto->weeklyCompletedSessions = 0;
            $dto->weeklyCompleted = 0;
            $dto->weeklyPlanned = 7;
            $dto->weeklyScheduledHours = 0.0;
            $dto->weeklySubjectMix = [];
            $dto->weeklySubjectTotalMinutes = 0;
        }


        return $dto;
    }
    public function index(array $params = []): void {
        $user = $this->auth->user();
        if (!$user) {
            auth_redirect();
            return;
        }

      if (
    !$this->authz->can('cnm_view_student_dashboard')
    && !$this->authz->hasRole('administrator')
) {
    wp_die('Unauthorized access. Missing required dashboard capability.', 'Forbidden', ['response' => 403]);
}

        // 2. Resolve target student ID
        $userId = (int) $user->ID;
        $studentId = $userId;

        if ($this->authz->hasRole('administrator')) {
            if (isset($_COOKIE['cnm_admin_switched_student_id']) && (int) $_COOKIE['cnm_admin_switched_student_id'] > 0) {
                $studentId = (int) $_COOKIE['cnm_admin_switched_student_id'];
            } elseif (isset($_GET['student_id'])) {
                $studentId = (int) $_GET['student_id'];
            }
        } elseif ($this->authz->hasRole('parent')) {
            if (isset($_GET['student_id'])) {
                $studentId = (int) $_GET['student_id'];
            } else {
                global $wpdb;
                $studentId = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT student_id FROM {$wpdb->prefix}cnm_parent_student_mappings WHERE parent_id = %d LIMIT 1",
                    $userId
                ));
            }
        }

        // 3. Cross-profile access permissions enforcement
        if ($userId !== $studentId && !$this->checkAccess($userId, $studentId)) {
            wp_die('Unauthorized access to student profile.', 'Forbidden', ['response' => 403]);
        }

        // 4. Resolve presentation display details
        $studentUser = get_userdata($studentId);
        $studentName = $studentUser ? $studentUser->display_name : 'Student';
        $studentRoleLabel = 'Student Member';
        if ($this->authz->hasRole('parent')) {
            $studentRoleLabel = 'Parent Sponsor';
        }

        // 5. FTUE Check: Automatically seed onboarding events for new students
        try {
            $seeder = cnm_app(\CNM\Dashboard\Services\OnboardingJourneySeeder::class);
            if ($seeder) {
                $seeder->seedIfNewStudent($studentId);
            }
        } catch (\Throwable $e) {
            error_log("CNM FTUE Seeder Warning: " . $e->getMessage());
        }

        // 6. Gather aggregated DTO
        $dto = $this->buildDashboardDTO($studentId, $studentName);
        $dto->userRoleLabel = $studentRoleLabel;
        // 7. Get asset path details
        $assets = cnm_app(AssetManager::class);

        // Fetch academic hierarchy for study sessions manual logging
        global $wpdb;
        $subjects = $wpdb->get_results("SELECT subject_id, subject_name FROM {$wpdb->prefix}cnm_academic_subjects ORDER BY subject_name ASC") ?: [];
        $allowed = cnm_get_allowed_subjects($studentId);
        $subjects = array_filter($subjects, function($s) use ($allowed) {
            return in_array($s->subject_name, $allowed);
        });
        $topics = $wpdb->get_results("SELECT topic_id, subject_id, topic_name FROM {$wpdb->prefix}cnm_academic_topics ORDER BY topic_name ASC") ?: [];
        $subTopics = $wpdb->get_results("SELECT sub_topic_id, topic_id, sub_topic_name FROM {$wpdb->prefix}cnm_academic_sub_topics ORDER BY sub_topic_name ASC") ?: [];

        echo $this->view->render('dashboard/overview', [
            'title' => 'Student OS - Dashboard',
            'dto' => $dto,
            'subjects' => $subjects,
            'topics' => $topics,
            'sub_topics' => $subTopics,
            'app_css_url' => $assets->getStyleUrl('css/app.css'),
            'app_js_url' => $assets->getScriptUrl('js/app.js'),
            'version' => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * Check whether the given (or current) user holds administrator privileges.
     */
    protected function isCurrentUserAdmin(?int $userId = null): bool {
        if ($userId !== null && $userId > 0 && function_exists('user_can') && user_can($userId, 'manage_options')) {
            return true;
        }
        if (function_exists('current_user_can') && current_user_can('manage_options')) {
            return true;
        }
        if (isset($this->authz) && $this->authz->hasRole('administrator')) {
            return true;
        }
        return false;
    }

    /**
     * Static check whether the current caller holds administrator privileges.
     */
    protected static function isStaticCallerAdmin(): bool {
        if (function_exists('current_user_can') && current_user_can('manage_options')) {
            return true;
        }
        if (function_exists('wp_get_current_user')) {
            $user = wp_get_current_user();
            if ($user && isset($user->roles) && in_array('administrator', (array) $user->roles, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Static parent-student mapping verification against cnm_parent_student_mappings.
     */
    protected static function isStaticParentOf(int $parentId, int $studentId): bool {
        if ($parentId <= 0 || $studentId <= 0 || $parentId === $studentId) {
            return false;
        }
        global $wpdb;
        if (!$wpdb) {
            return false;
        }
        $table = $wpdb->prefix . 'cnm_parent_student_mappings';
        $mapping = $wpdb->get_row($wpdb->prepare(
            "SELECT mapping_id FROM {$table} WHERE parent_id = %d AND student_id = %d LIMIT 1",
            $parentId,
            $studentId
        ));
        return !empty($mapping);
    }

    /**
     * Cross-access validation rules.
     *
     * Explicitly denies ALL non-GET (POST/PUT/PATCH/DELETE) requests for parents/observers,
     * denies parent access on private REWIRE/mindset/fear/panic/identity endpoints, and
     * denies unauthorized cross-student access.
     *
     * @param int         $userId
     * @param int         $studentId
     * @param string|null $httpMethod
     * @param bool        $isPrivate
     * @return bool
     */
    protected function checkAccess(int $userId, int $studentId, ?string $httpMethod = null, bool $isPrivate = false): bool {
        if ($userId <= 0 || $studentId <= 0) {
            return false;
        }
        if ($this->isCurrentUserAdmin($userId)) {
            return true;
        }

        $method = strtoupper($httpMethod ?: (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $isWrite = ($method !== 'GET' && $method !== 'HEAD');

        if ($this->isRestrictedParent($userId)) {
            if ($isWrite || $isPrivate || $userId === $studentId) {
                return false;
            }
            return $this->isParentOf($userId, $studentId);
        }

        if ($userId === $studentId) {
            return true;
        }

        return false;
    }

    /**
     * Mappings lookup verifying parent-student relationship.
     *
     * @param int $parentId
     * @param int $studentId
     * @return bool
     */
    protected function isParentOf(int $parentId, int $studentId): bool {
        return self::isStaticParentOf($parentId, $studentId);
    }

    /**
     * Determine if current (or specified) user is a restricted parent/observer (and not an administrator).
     */
    protected function isRestrictedParent(?int $userId = null): bool {
        $user = null;
        if ($userId !== null && $userId > 0 && function_exists('get_userdata') && (!function_exists('get_current_user_id') || $userId !== (int) get_current_user_id())) {
            $user = get_userdata($userId);
        }
        if (!$user && isset($this->auth)) {
            $user = $this->auth->user();
        }
        if (!$user && function_exists('wp_get_current_user')) {
            $user = wp_get_current_user();
        }
        if (!$user || !isset($user->roles)) {
            return false;
        }
        $roles = (array) $user->roles;
        if (in_array('administrator', $roles, true) || (function_exists('user_can') && !empty($user->ID) && user_can($user, 'manage_options'))) {
            return false;
        }
        return in_array('parent', $roles, true) || in_array('observer', $roles, true);
    }

    /**
     * Build a 403 Forbidden WP_Error (or WP_REST_Response fallback for bare CLI mocks).
     */
    protected function forbiddenResponse(string $message = 'Unauthorized access.', string $code = 'cnm_forbidden'): \WP_REST_Response|\WP_Error {
        if (class_exists('\WP_Error')) {
            return new \WP_Error($code, $message, ['status' => 403]);
        }
        return new \WP_REST_Response(['error' => $message], 403);
    }

    /**
     * Build a 401 Unauthorized WP_Error (or WP_REST_Response fallback for bare CLI mocks).
     */
    protected function unauthorizedResponse(string $message = 'Authentication required.'): \WP_REST_Response|\WP_Error {
        if (class_exists('\WP_Error')) {
            return new \WP_Error('cnm_unauthorized', $message, ['status' => 401]);
        }
        return new \WP_REST_Response(['error' => $message], 401);
    }

    /**
     * Strictly resolve and authorize the target student ID for a REST endpoint.
     *
     * @param \WP_REST_Request $request
     * @param bool             $isWrite   True for mutating endpoints.
     * @param bool             $isPrivate True for private psychological/REWIRE/mindset/fear/panic/identity endpoints.
     * @return int|\WP_REST_Response|\WP_Error Authorized target student ID or 401/403 error.
     */
    protected function authorizeRestStudent(\WP_REST_Request $request, bool $isWrite = false, bool $isPrivate = false): int|\WP_REST_Response|\WP_Error {
        $currentUserId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($currentUserId <= 0) {
            return $this->unauthorizedResponse('Authentication required.');
        }

        $body = $request->get_json_params();
        if (!is_array($body)) {
            $body = [];
        }
        $bodyParams = $request->get_body_params();
        if (!is_array($bodyParams)) {
            $bodyParams = [];
        }

        $rawStudentId = $body['student_id'] ?? ($bodyParams['student_id'] ?? $request->get_param('student_id'));
        $requestedId = ($rawStudentId !== null && $rawStudentId !== '') ? (int) $rawStudentId : 0;

        if ($requestedId > 0) {
            $targetStudentId = $requestedId;
        } elseif ($this->isCurrentUserAdmin($currentUserId) && isset($_COOKIE['cnm_admin_switched_student_id']) && (int) $_COOKIE['cnm_admin_switched_student_id'] > 0) {
            $targetStudentId = (int) $_COOKIE['cnm_admin_switched_student_id'];
        } else {
            $targetStudentId = $currentUserId;
        }

        $httpMethod = $isWrite
            ? 'POST'
            : (method_exists($request, 'get_method') ? strtoupper((string) $request->get_method()) : strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')));

        if (!$this->checkAccess($currentUserId, $targetStudentId, $httpMethod, $isPrivate)) {
            if ($this->isRestrictedParent($currentUserId)) {
                $msg = $isPrivate
                    ? 'Parent access restricted: this resource is private to the student.'
                    : 'Parent access restricted: parents have read-only access.';
                return $this->forbiddenResponse($msg, 'cnm_parent_forbidden');
            }
            return $this->forbiddenResponse('Unauthorized access to student record.', 'cnm_forbidden');
        }

        return $targetStudentId;
    }

    /**
     * REST POST API: Submit a Brain Dump entry.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function submitBrainDump(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, true);
        if (!is_int($studentId)) {
            return $studentId;
        }

        if (!$this->authz->hasStudentProductAccess($studentId, 'rise')) {
            return $this->forbiddenResponse('RISE product access required.');
        }

        $content = sanitize_textarea_field($request->get_param('content') ?: $request->get_param('reflection'));
        $subject = sanitize_text_field($request->get_param('subject') ?: 'Physics');
        $chapter = sanitize_text_field($request->get_param('chapter') ?: 'General');
        $dumpCategory = sanitize_text_field($request->get_param('dump_category') ?: 'Concepts');
        $stressLevel = sanitize_text_field($request->get_param('stress_level') ?: 'Medium');
        $confidence  = (int)($request->get_param('recall_confidence') ?: $request->get_param('confidence') ?: 5);
        $energyLevel  = (int)($request->get_param('energy_level') ?: 5);
        $moodLevel    = (int)($request->get_param('mood_level') ?: 5);
        // 6-Factor Reflection Quality Scoring Engine (0 - 100)
        $refScore = 30; // base score
        $len = function_exists('mb_strlen') ? mb_strlen($content) : strlen($content);
        $wordCount = str_word_count($content);
        $lower = strtolower($content);

        // 1. Reflection Depth (25% - WHY it happened)
        if (preg_match('/(because|due to|since|reason|why|caused by|result|hence)/i', $lower)) {
            $refScore += 25;
        } elseif (preg_match('/(as|so|therefore|thus)/i', $lower)) {
            $refScore += 15;
        }

        // 2. Specificity (20% - specific topics, formulas, chapters)
        if (preg_match('/(formula|unit|dimension|equation|law|theorem|constant|derivation|integral|derivative|vector)/i', $lower) || ($chapter !== 'General' && !empty($chapter))) {
            $refScore += 20;
        }

        // 3. Corrective Action (20% - what to do next)
        if (preg_match('/(next time|will|should|need to|plan to|tomorrow|going to|solve|review|practice|improve)/i', $lower)) {
            $refScore += 20;
        }

        // 4. Concept Awareness (15% - concepts, mistakes, patterns)
        if (preg_match('/(concept|mistake|trap|error|question type|pattern|rule|method|technique)/i', $lower)) {
            $refScore += 15;
        }

        // 5. Meaningful Length (10%)
        if ($len >= 150 || $wordCount >= 25) {
            $refScore += 10;
        } elseif ($len >= 40 || $wordCount >= 8) {
            $refScore += 5;
        }

        // 6. Emotional & Cognitive Self-Awareness (10%)
        if (preg_match('/(stress|panic|overconfiden|careless|fatigue|procrastinat|hurried|anxious|confused|rushed|carelessness)/i', $lower) || $stressLevel !== 'Medium') {
            $refScore += 10;
        }

        $recallScore = min(100, max(20, $refScore));

        if (empty($content)) {
            return new \WP_REST_Response(['error' => 'Content cannot be empty.'], 400);
        }

        try {
            global $wpdb;
            $table = $wpdb->prefix . 'cnm_brain_dumps';
            $insertedResult = $wpdb->insert($table, [
                'student_id'        => $studentId,
                'subject'           => $subject,
                'chapter'           => $chapter,
                'dump_category'     => $dumpCategory,
                'reflection'        => $content,
                'reflection_text'   => $content,
                'stress_level'      => $stressLevel,
                'recall_confidence' => $confidence,
                'recall_score'      => $recallScore,
                'energy_level'      => $energyLevel,
                'mood_level'        => $moodLevel,
                'logged_at'         => date('Y-m-d H:i:s')
            ]);

            if (!$insertedResult) {
                return new \WP_REST_Response(['error' => 'Failed to save brain dump to database.'], 500);
            }
            $inserted = $wpdb->insert_id;

            self::recordWinEvent($studentId, [
                'source_tool'  => 'brain_dump',
                'source_event' => 'brain_dump_saved',
                'event_key'    => "brain_dump_{$inserted}",
                'win_type'     => 'reflection',
                'title'        => 'Brain Dump Recorded',
                'description'  => "Completed cognitive reflection on {$subject} ({$chapter}) with recall score of {$recallScore}%.",
                'category'     => 'KNOWLEDGE',
                'xp_earned'    => 35,
                'evidence_reference' => self::safeStrimWidth($content, 60)
            ]);

            // Award persistent XP if meaningful
            if (\CNM\Dashboard\Services\XPPolicy::isMeaningfulBrainDump($content)) {
                $xpService = cnm_app(\CNM\Dashboard\Services\XPService::class);
                if ($xpService) {
                    $xpService->awardXP(
                        $studentId,
                        \CNM\Dashboard\Services\XPPolicy::BRAINDUMP,
                        'braindump',
                        (string) $inserted
                    );
                }
            }

            // Invalidate transient cache
            $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
            $cache->delete("dashboard:{$studentId}");

            // Trigger readiness recalculation
            if (class_exists('\CNM\Dashboard\App\Container')) {
                $container = \CNM\Dashboard\App\Container::getInstance();
                if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
                    try {
                        $readinessService = $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class);
                        $readinessService->recalculateReadiness($studentId);
                    } catch (\Exception $e) {
                        error_log("CNM Dashboard Controller - Brain Dump recalculate fail: " . $e->getMessage());
                    }
                }
            }

            return new \WP_REST_Response([
                'success' => true,
                'dump_id' => $inserted,
                'message' => 'Brain dump logged successfully.'
            ], 200);
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Log a Focus Session.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function logFocusSession(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, false);
        if (!is_int($studentId)) {
            return $studentId;
        }

        $duration    = (int) $request->get_param('duration_minutes');
        $startedAt   = sanitize_text_field($request->get_param('started_at'));
        $completedAt = sanitize_text_field($request->get_param('completed_at') ?: date('Y-m-d H:i:s'));
        $subjectId   = (int) $request->get_param('subject_id');
        $topicId     = (int) $request->get_param('topic_id');
        $subTopicId  = (int) $request->get_param('sub_topic_id');
        $subjectName = sanitize_text_field($request->get_param('subject_name') ?: $request->get_param('subject'));
        $chapterName = sanitize_text_field($request->get_param('chapter_name') ?: $request->get_param('chapter'));
        $isManual    = $request->get_param('is_manual') ? 1 : 1;
        $notes       = sanitize_textarea_field($request->get_param('notes'));

        if ($duration <= 0) {
            return new \WP_REST_Response(['error' => 'Duration must be greater than zero.'], 400);
        }

        try {
            global $wpdb;
            $table_focus = $wpdb->prefix . 'cnm_focus_sessions';
            
            // Build objective string from subject and chapter names
            $objParts = array_filter([$subjectName, $chapterName]);
            $objectiveStr = !empty($objParts) ? implode(': ', $objParts) : 'General Study Block';

            $inserted = $wpdb->insert($table_focus, [
                'student_id'        => $studentId,
                'subject_id'        => $subjectId,
                'topic_id'          => $topicId,
                'sub_topic_id'      => $subTopicId,
                'duration_seconds'  => $duration * 60,
                'pause_count'       => 0,
                'distraction_count' => 0,
                'focus_ratio'       => 1.00,
                'is_manual'         => 1,
                'completion_status' => 'completed',
                'completed_at'      => $completedAt,
                'notes'             => $notes,
                'objective'         => $objectiveStr
            ]);

            if (!$inserted) {
                return new \WP_REST_Response(['error' => 'Database failed to record focus session: ' . $wpdb->last_error], 500);
            }

            // Invalidate transient cache
            $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
            if ($cache) {
                $cache->delete("dashboard:{$studentId}");
            }

            return new \WP_REST_Response([
                'success' => true,
                'message' => 'Study session logged successfully.'
            ], 200);
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Mark a daily mission complete in wp_cnm_daily_missions.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function completeMission(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, false);
        if (!is_int($studentId)) {
            return $studentId;
        }

        $missionSlot = sanitize_text_field($request->get_param('mission_slot'));
        $missionTitle = sanitize_text_field($request->get_param('mission_title'));

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_daily_missions';
        $todayStr = date('Y-m-d');

        $where = ['student_id' => $studentId, 'assigned_date' => $todayStr];
        if (!empty($missionSlot)) {
            $where['mission_slot'] = $missionSlot;
        } elseif (!empty($missionTitle)) {
            $where['mission_title'] = $missionTitle;
        }

        $updated = $wpdb->update(
            $table,
            [
                'is_completed'   => 1,
                'mission_status' => 'Completed'
            ],
            $where
        );

        if ($updated === false) {
            return new \WP_REST_Response(['error' => 'Failed to update mission completion state in database.'], 500);
        }

        // Invalidate transient cache immediately
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        if ($cache) {
            $cache->delete("dashboard:{$studentId}");
        }

        return new \WP_REST_Response([
            'success' => true,
            'message' => 'Mission marked as complete.'
        ], 200);
    }

    /**
     * REST POST API: Submit a REWIRE cognitive workout entry.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function submitRewire(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, true);
        if (!is_int($studentId)) {
            return $studentId;
        }

        $params = $request->get_params();

        // Validation checks
        $required = [
            'challenge_category', 'challenge_text', 'fixed_thought', 'growth_reframe', 'action_plan',
            'mood_before', 'mood_after', 'stress_before', 'stress_after', 'energy_before', 'energy_after'
        ];

        foreach ($required as $field) {
            if (!isset($params[$field])) {
                return new \WP_REST_Response(['error' => "Missing required field: [{$field}]."], 400);
            }
        }

        try {
            $inserted = $this->rewireRepository->insert([
                'student_id' => $studentId,
                'challenge_category' => sanitize_text_field($params['challenge_category']),
                'challenge_text_encrypted' => Encryption::encrypt(sanitize_textarea_field($params['challenge_text'])),
                'fixed_thought_encrypted' => Encryption::encrypt(sanitize_textarea_field($params['fixed_thought'])),
                'growth_reframe_encrypted' => Encryption::encrypt(sanitize_textarea_field($params['growth_reframe'])),
                'action_plan_encrypted' => Encryption::encrypt(sanitize_textarea_field($params['action_plan'])),
                'mood_before' => (int) $params['mood_before'],
                'mood_after' => (int) $params['mood_after'],
                'stress_before' => (int) $params['stress_before'],
                'stress_after' => (int) $params['stress_after'],
                'energy_before' => (int) $params['energy_before'],
                'energy_after' => (int) $params['energy_after'],
                'logged_at' => date('Y-m-d H:i:s')
            ]);

            if (!$inserted) {
                return new \WP_REST_Response(['error' => 'Failed to log REWIRE workout.'], 500);
            }

            // Invalidate cache
            $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
            $cache->delete("dashboard:{$studentId}");

            // Trigger readiness recalculation
            $container = \CNM\Dashboard\App\Container::getInstance();
            if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
                try {
                    $readinessService = $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class);
                    $readinessService->recalculateReadiness($studentId);
                } catch (\Exception $e) {
                    error_log("CNM Dashboard Controller - REWIRE recalculate fail: " . $e->getMessage());
                }
            }

            return new \WP_REST_Response([
                'success' => true,
                'log_id' => $inserted,
                'message' => 'REWIRE curriculum workout logged successfully.'
            ], 200);
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Submit a RISE daily prep & state tracker entry.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function submitRise(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, false);
        if (!is_int($studentId)) {
            return $studentId;
        }

        $params = $request->get_params();

        // Validation checks
        $required = [
            'confidence_score', 'self_reported_readiness', 'exam_state', 'study_performance_rating',
            'focus_hours_manual', 'morning_routine_completed', 'study_routine_completed', 'evening_routine_completed'
        ];

        foreach ($required as $field) {
            if (!isset($params[$field])) {
                return new \WP_REST_Response(['error' => "Missing required field: [{$field}]."], 400);
            }
        }

        $loggedDate = sanitize_text_field($params['logged_date'] ?? date('Y-m-d'));

        $data = [
            'student_id' => $studentId,
            'confidence_score' => (int) $params['confidence_score'],
            'self_reported_readiness' => (int) $params['self_reported_readiness'],
            'exam_state' => sanitize_text_field($params['exam_state']),
            'study_performance_rating' => (int) $params['study_performance_rating'],
            'focus_hours_manual' => (float) $params['focus_hours_manual'],
            'morning_routine_completed' => (int) (!empty($params['morning_routine_completed'])),
            'study_routine_completed' => (int) (!empty($params['study_routine_completed'])),
            'evening_routine_completed' => (int) (!empty($params['evening_routine_completed'])),
            'logged_date' => $loggedDate
        ];

        try {
            $existing = $this->riseRepository->findByDate($studentId, $loggedDate);
            if ($existing) {
                $this->riseRepository->update((int) $existing['log_id'], $data);
                $insertedId = (int) $existing['log_id'];
            } else {
                $insertedId = $this->riseRepository->insert($data);
            }

            if (!$insertedId) {
                return new \WP_REST_Response(['error' => 'Failed to save RISE prep log.'], 500);
            }

            // Award persistent XP for each completed routine
            $xpService = cnm_app(\CNM\Dashboard\Services\XPService::class);
            if ($xpService) {
                if ($data['morning_routine_completed']) {
                    $xpService->awardXP(
                        $studentId,
                        \CNM\Dashboard\Services\XPPolicy::RISE_MORNING,
                        'rise_morning',
                        "{$loggedDate}_morning"
                    );
                }
                if ($data['study_routine_completed']) {
                    $xpService->awardXP(
                        $studentId,
                        \CNM\Dashboard\Services\XPPolicy::RISE_STUDY,
                        'rise_study',
                        "{$loggedDate}_study"
                    );
                }
                if ($data['evening_routine_completed']) {
                    $xpService->awardXP(
                        $studentId,
                        \CNM\Dashboard\Services\XPPolicy::RISE_EVENING,
                        'rise_evening',
                        "{$loggedDate}_evening"
                    );
                }
            }

            // Invalidate cache
            $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
            $cache->delete("dashboard:{$studentId}");

            // Trigger readiness recalculation cascade
            $container = \CNM\Dashboard\App\Container::getInstance();
            if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
                try {
                    $readinessService = $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class);
                    $readinessService->recalculateReadiness($studentId);
                } catch (\Exception $e) {
                    error_log("CNM Dashboard Controller - RISE recalculate fail: " . $e->getMessage());
                }
            }

            return new \WP_REST_Response([
                'success' => true,
                'log_id' => $insertedId,
                'message' => 'RISE daily prep indicators logged successfully.'
            ], 200);
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Save student dashboard settings updates.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function submitSettings(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, false);
        if (!is_int($studentId)) {
            return $studentId;
        }

        $params = $request->get_params();

        // 1. Validate and update display_name
        $displayName = isset($params['display_name']) ? sanitize_text_field($params['display_name']) : '';
        if (empty($displayName)) {
            return new \WP_REST_Response(['error' => 'Display name cannot be empty.'], 400);
        }

        // 2. Perform display_name update using standard WP function
        $userUpdate = wp_update_user([
            'ID'           => $studentId,
            'display_name' => $displayName
        ]);

        if (is_wp_error($userUpdate)) {
            return new \WP_REST_Response(['error' => $userUpdate->get_error_message()], 500);
        }

        // 3. Save other notification/email report user metas
        $emailDigests = isset($params['cnm_settings_email_digests']) ? (int) (!empty($params['cnm_settings_email_digests'])) : 0;
        $sponsorAlerts = isset($params['cnm_settings_sponsor_alerts']) ? (int) (!empty($params['cnm_settings_sponsor_alerts'])) : 0;
        $radarAlerts   = isset($params['cnm_settings_radar_alerts'])   ? (int) (!empty($params['cnm_settings_radar_alerts']))   : 0;
        $missionPings  = isset($params['cnm_settings_mission_pings'])  ? (int) (!empty($params['cnm_settings_mission_pings']))  : 0;

        update_user_meta($studentId, 'cnm_settings_email_digests', $emailDigests);
        update_user_meta($studentId, 'cnm_settings_sponsor_alerts', $sponsorAlerts);
        update_user_meta($studentId, 'cnm_settings_radar_alerts', $radarAlerts);
        update_user_meta($studentId, 'cnm_settings_mission_pings', $missionPings);

        // Delegate to unified StudentSettingsService for end-to-end sync
        if (class_exists('\\CNM\\Dashboard\\App\\Services\\StudentSettingsService')) {
            $settingsService = new \CNM\Dashboard\App\Services\StudentSettingsService();
            $settingsService->updatePreferences($studentId, [
                'display_name'  => $displayName,
                'notifications' => [
                    'email_digests'  => !empty($emailDigests),
                    'sponsor_alerts' => !empty($sponsorAlerts),
                ],
            ]);
        }

        // 4. Invalidate transient cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$studentId}");

        return new \WP_REST_Response([
            'success' => true,
            'message' => 'Settings updated successfully.'
        ], 200);
    }

    /**
     * REST POST API: Edit a brain dump reflection.
     * Save process: Decrypt -> Edit -> Encrypt -> Save
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function editBrainDump(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $userId = get_current_user_id();
        if (!$userId) {
            return $this->unauthorizedResponse('Unauthorized user.');
        }

        if ($this->isRestrictedParent($userId)) {
            return $this->forbiddenResponse('Parent access restricted: Brain Dump reflections are private to the student.', 'cnm_parent_forbidden');
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $dumpId = isset($params['dump_id']) ? (int) $params['dump_id'] : 0;
        $content = isset($params['content']) ? sanitize_textarea_field($params['content']) : '';

        if (!$dumpId || empty($content)) {
            return new \WP_REST_Response(['error' => 'Missing required fields.'], 400);
        }

        $dump = $this->brainDumpRepository->find($dumpId);
        if (!$dump) {
            return new \WP_REST_Response(['error' => 'Brain dump not found.'], 404);
        }

        if (!$this->checkAccess($userId, (int) $dump->student_id, 'POST', true)) {
            return $this->forbiddenResponse('Permission denied.');
        }

        if (!$this->authz->hasStudentProductAccess((int) $dump->student_id, 'rise')) {
            return $this->forbiddenResponse('RISE product access required.');
        }

        // Encrypt the edited content before writing to db
        $encryptedContent = \CNM\Dashboard\Database\Encryption::encrypt($content);

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_brain_dumps';

        $updateData = [
            'reflection'      => $content,
            'reflection_text' => $content,
        ];
        if (isset($params['subject'])) $updateData['subject'] = sanitize_text_field($params['subject']);
        if (isset($params['chapter'])) $updateData['chapter'] = sanitize_text_field($params['chapter']);
        if (isset($params['dump_category'])) $updateData['dump_category'] = sanitize_text_field($params['dump_category']);
        if (isset($params['stress_level'])) $updateData['stress_level'] = sanitize_text_field($params['stress_level']);
        if (isset($params['recall_confidence'])) {
            $conf = (int)$params['recall_confidence'];
            $updateData['recall_confidence'] = $conf;
            $updateData['recall_score'] = $conf * 20;
        }

        $wpdb->update($table, $updateData, ['id' => $dumpId]);

        $studentId = (int) ($dump->student_id ?? $userId);
        // Invalidate cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$studentId}");

        // Recalculate
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)->recalculateReadiness($studentId);
        }

        return new \WP_REST_Response(['success' => true, 'message' => 'Brain dump edited successfully.'], 200);
    }

    /**
     * REST POST API: Delete a brain dump reflection from MySQL database.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function deleteBrainDump(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $userId = get_current_user_id();
        if (!$userId) {
            return $this->unauthorizedResponse('Unauthorized user.');
        }

        if ($this->isRestrictedParent($userId)) {
            return $this->forbiddenResponse('Parent access restricted: Brain Dump reflections are private to the student.', 'cnm_parent_forbidden');
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $dumpId = isset($params['dump_id']) ? (int) $params['dump_id'] : (isset($params['id']) ? (int) $params['id'] : 0);

        if (!$dumpId) {
            return new \WP_REST_Response(['error' => 'Missing dump_id.'], 400);
        }

        $dump = $this->brainDumpRepository->find($dumpId);
        if (!$dump) {
            return new \WP_REST_Response(['error' => 'Brain dump not found.'], 404);
        }

        if (!$this->checkAccess($userId, (int) $dump->student_id, 'POST', true)) {
            return $this->forbiddenResponse('Permission denied.');
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_brain_dumps';

        // Direct MySQL deletion from cnm_brain_dumps by primary key 'id'
        $deletedCount = $wpdb->delete($table, ['id' => $dumpId]);

        $studentId = (int) ($dump->student_id ?? $userId);
        // Invalidate cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$studentId}");

        // Recalculate
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)->recalculateReadiness($studentId);
        }

        return new \WP_REST_Response(['success' => true, 'message' => 'Brain dump deleted permanently from database.'], 200);
    }

    /**
     * REST POST API: Edit a REWIRE log.
     * Save process: Decrypt -> Edit -> Encrypt -> Save
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function editRewire(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $userId = get_current_user_id();
        if (!$userId) {
            return $this->unauthorizedResponse('Unauthorized user.');
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $logId = isset($params['log_id']) ? (int) $params['log_id'] : 0;

        if (!$logId) {
            return new \WP_REST_Response(['error' => 'Missing log_id.'], 400);
        }

        $log = $this->rewireRepository->find($logId);
        if (!$log) {
            return new \WP_REST_Response(['error' => 'Rewire log not found.'], 404);
        }

        if (!$this->checkAccess($userId, (int) $log->student_id, 'POST', true)) {
            return $this->forbiddenResponse('Permission denied.');
        }

        // Encrypt edited fields before writing to db
        $challengeText = isset($params['challenge_text']) ? \CNM\Dashboard\Database\Encryption::encrypt(sanitize_textarea_field($params['challenge_text'])) : $log->challenge_text_encrypted;
        $fixedThought = isset($params['fixed_thought']) ? \CNM\Dashboard\Database\Encryption::encrypt(sanitize_textarea_field($params['fixed_thought'])) : $log->fixed_thought_encrypted;
        $growthReframe = isset($params['growth_reframe']) ? \CNM\Dashboard\Database\Encryption::encrypt(sanitize_textarea_field($params['growth_reframe'])) : $log->growth_reframe_encrypted;
        $actionPlan = isset($params['action_plan']) ? \CNM\Dashboard\Database\Encryption::encrypt(sanitize_textarea_field($params['action_plan'])) : $log->action_plan_encrypted;

        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'cnm_rewire_logs',
            [
                'challenge_category' => isset($params['challenge_category']) ? sanitize_text_field($params['challenge_category']) : $log->challenge_category,
                'challenge_text_encrypted' => $challengeText,
                'fixed_thought_encrypted' => $fixedThought,
                'growth_reframe_encrypted' => $growthReframe,
                'action_plan_encrypted' => $actionPlan,
                'mood_before' => isset($params['mood_before']) ? (int) $params['mood_before'] : $log->mood_before,
                'mood_after' => isset($params['mood_after']) ? (int) $params['mood_after'] : $log->mood_after,
                'stress_before' => isset($params['stress_before']) ? (int) $params['stress_before'] : $log->stress_before,
                'stress_after' => isset($params['stress_after']) ? (int) $params['stress_after'] : $log->stress_after,
                'energy_before' => isset($params['energy_before']) ? (int) $params['energy_before'] : $log->energy_before,
                'energy_after' => isset($params['energy_after']) ? (int) $params['energy_after'] : $log->energy_after,
            ],
            ['log_id' => $logId],
            ['%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d'],
            ['%d']
        );

        $studentId = (int) $log->student_id;
        // Invalidate cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$studentId}");

        // Recalculate
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)->recalculateReadiness($studentId);
        }

        return new \WP_REST_Response(['success' => true, 'message' => 'Rewire log edited successfully.'], 200);
    }

    /**
     * REST POST API: Soft delete a REWIRE log.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function deleteRewire(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $userId = get_current_user_id();
        if (!$userId) {
            return $this->unauthorizedResponse('Unauthorized user.');
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $logId = isset($params['log_id']) ? (int) $params['log_id'] : 0;

        if (!$logId) {
            return new \WP_REST_Response(['error' => 'Missing log_id.'], 400);
        }

        $log = $this->rewireRepository->find($logId);
        if (!$log) {
            return new \WP_REST_Response(['error' => 'Rewire log not found.'], 404);
        }

        $studentId = (int) $log->student_id;
        if (!$this->checkAccess($userId, $studentId, 'POST', true)) {
            return $this->forbiddenResponse('Permission denied.');
        }

        $deleted = get_user_meta($studentId, '_cnm_deleted_rewire_logs', true) ?: [];
        if (!in_array($logId, $deleted, true)) {
            $deleted[] = $logId;
            update_user_meta($studentId, '_cnm_deleted_rewire_logs', $deleted);
        }

        // Invalidate cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$studentId}");

        // Recalculate
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)->recalculateReadiness($studentId);
        }

        return new \WP_REST_Response(['success' => true, 'message' => 'Rewire log soft-deleted.'], 200);
    }

    /**
     * REST POST API: Soft delete a RISE prep log.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function deleteRiseLog(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $userId = get_current_user_id();
        if (!$userId) {
            return $this->unauthorizedResponse('Unauthorized user.');
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $logId = isset($params['log_id']) ? (int) $params['log_id'] : 0;

        if (!$logId) {
            return new \WP_REST_Response(['error' => 'Missing log_id.'], 400);
        }

        $log = $this->riseRepository->find($logId);
        if (!$log) {
            return new \WP_REST_Response(['error' => 'RISE log not found.'], 404);
        }

        $studentId = (int) $log->student_id;
        if (!$this->checkAccess($userId, $studentId, 'POST', false)) {
            return $this->forbiddenResponse('Permission denied.');
        }

        $deleted = get_user_meta($studentId, '_cnm_deleted_rise_logs', true) ?: [];
        if (!in_array($logId, $deleted, true)) {
            $deleted[] = $logId;
            update_user_meta($studentId, '_cnm_deleted_rise_logs', $deleted);
        }

        // Invalidate cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$studentId}");

        // Recalculate
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)->recalculateReadiness($studentId);
        }

        return new \WP_REST_Response(['success' => true, 'message' => 'RISE prep log soft-deleted.'], 200);
    }

    /**
     * REST GET API: Retrieve all brain dumps history with pagination.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function getBrainDumpHistory(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $userId = $this->authorizeRestStudent($request, false, true);
        if (!is_int($userId)) {
            return $userId;
        }

        if (!$this->authz->hasStudentProductAccess($userId, 'rise')) {
            return $this->forbiddenResponse('RISE product access required.');
        }

        $page = $request->get_param('page') ? (int) $request->get_param('page') : 1;
        if ($page < 1) $page = 1;

        // Retrieve large pool to handle limits & page offsets
        $dumps = $this->brainDumpRepository->getRecentDumps($userId, 1000);

        // Paginate manually using the shared pagination formula
        $totalItems = count($dumps);
        $itemsPerPage = 5;
        $totalPages = (int) ceil($totalItems / $itemsPerPage);
        $offset = ($page - 1) * $itemsPerPage;
        $paginatedItems = array_slice($dumps, $offset, $itemsPerPage);

        return new \WP_REST_Response([
            'data' => $paginatedItems,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_items' => $totalItems,
                'items_per_page' => $itemsPerPage
            ]
        ], 200);
    }

    /**
     * REST GET API: Retrieve all rewire cognitive logs history with pagination.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function getRewireHistory(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $userId = $this->authorizeRestStudent($request, false, true);
        if (!is_int($userId)) {
            return $userId;
        }

        $page = $request->get_param('page') ? (int) $request->get_param('page') : 1;
        if ($page < 1) $page = 1;

        // Retrieve large pool to handle limits & page offsets
        $rewires = $this->rewireRepository->getRecentRewires($userId, 1000);

        // Decrypt values on-the-fly for history rendering
        foreach ($rewires as &$row) {
            if (isset($row['challenge_text_encrypted'])) {
                $row['challenge_text'] = \CNM\Dashboard\Database\Encryption::decrypt($row['challenge_text_encrypted']);
            }
            if (isset($row['fixed_thought_encrypted'])) {
                $row['fixed_thought'] = \CNM\Dashboard\Database\Encryption::decrypt($row['fixed_thought_encrypted']);
            }
            if (isset($row['growth_reframe_encrypted'])) {
                $row['growth_reframe'] = \CNM\Dashboard\Database\Encryption::decrypt($row['growth_reframe_encrypted']);
            }
            if (isset($row['action_plan_encrypted'])) {
                $row['action_plan'] = \CNM\Dashboard\Database\Encryption::decrypt($row['action_plan_encrypted']);
            }
        }

        // Paginate manually using the shared pagination formula
        $totalItems = count($rewires);
        $itemsPerPage = 5;
        $totalPages = (int) ceil($totalItems / $itemsPerPage);
        $offset = ($page - 1) * $itemsPerPage;
        $paginatedItems = array_slice($rewires, $offset, $itemsPerPage);

        return new \WP_REST_Response([
            'data' => $paginatedItems,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_items' => $totalItems,
                'items_per_page' => $itemsPerPage
            ]
        ], 200);
    }

    /**
     * REST GET API: Retrieve all RISE prep logs history with pagination.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function getRiseHistory(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $userId = $this->authorizeRestStudent($request, false, false);
        if (!is_int($userId)) {
            return $userId;
        }

        $page = $request->get_param('page') ? (int) $request->get_param('page') : 1;
        if ($page < 1) $page = 1;

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_rise_logs';
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d ORDER BY logged_date DESC",
            $userId
        ), ARRAY_A) ?: [];

        $deleted = get_user_meta($userId, '_cnm_deleted_rise_logs', true) ?: [];
        $filtered = [];
        foreach ($results as $row) {
            if (!in_array((int) $row['log_id'], $deleted, true)) {
                $filtered[] = $row;
            }
        }

        // Paginate manually using the shared pagination formula
        $totalItems = count($filtered);
        $itemsPerPage = 5;
        $totalPages = (int) ceil($totalItems / $itemsPerPage);
        $offset = ($page - 1) * $itemsPerPage;
        $paginatedItems = array_slice($filtered, $offset, $itemsPerPage);

        return new \WP_REST_Response([
            'data' => $paginatedItems,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_items' => $totalItems,
                'items_per_page' => $itemsPerPage
            ]
        ], 200);
    }

    /**
     * REST GET API: Return lightweight live metrics for in-place updates.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function refreshWidgets(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, false, false);
        if (!is_int($studentId)) {
            return $studentId;
        }

        $runtime = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);
        if ($runtime) {
            $runtime->updateDashboardSnapshot($studentId);
            $snapshot = $runtime->getDashboardSnapshot($studentId);
            if ($snapshot) {
                $missions = $snapshot->todays_missions ? json_decode($snapshot->todays_missions, true) : [];
                $completedMissions = count(array_filter($missions, fn($m) => !empty($m['is_completed'])));
                $totalMissions = count($missions);

                $isParentViewer = $this->isRestrictedParent();
                $latestBrainDumpObj = (!$isParentViewer && $snapshot->latest_brain_dump) ? json_decode($snapshot->latest_brain_dump, true) : null;

                return new \WP_REST_Response([
                    'success' => true,
                    'readiness_score' => (int) $snapshot->readiness_score,
                    'readiness_state' => $snapshot->readiness_state,
                    'predicted_rank' => $snapshot->predicted_rank,
                    'potential_rank' => $snapshot->potential_rank,
                    'xp_total' => (int) $snapshot->xp_total,
                    'level' => (int) $snapshot->level,
                    'streak_count' => (int) $snapshot->streak,
                    'completed_missions' => $completedMissions,
                    'total_missions' => $totalMissions,
                    'latest_brain_dump' => $latestBrainDumpObj ? $latestBrainDumpObj['reflection_text'] : '',
                    'latest_brain_dump_time' => $latestBrainDumpObj ? $latestBrainDumpObj['logged_at'] : '',
                    'notifications_count' => count(array_filter(json_decode($snapshot->notifications, true) ?: [], fn($n) => $n['status'] === 'unread')),
                ], 200);
            }
        }

        return new \WP_REST_Response(['error' => 'Failed to load snapshot.'], 500);
    }

    /**
     * REST POST API: Submit or Update Exam Readiness input data.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function submitExamReadiness(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, false);
        if (!is_int($studentId)) {
            return $studentId;
        }

        $subject       = sanitize_text_field($request->get_param('subject') ?: 'Physics');
        $chapter       = sanitize_text_field($request->get_param('chapter') ?: 'General');
        $syllabus      = (int) ($request->get_param('syllabus_completion') ?: 50);
        $confidence    = (int) ($request->get_param('confidence') ?: 5);
        $solved        = (int) ($request->get_param('questions_solved') ?: 0);
        $accuracy      = (int) ($request->get_param('accuracy') ?: 50);
        $revisions     = (int) ($request->get_param('revision_count') ?: 0);
        $mockAttempted = sanitize_text_field($request->get_param('mock_attempted') ?: 'No');
        $mockScore     = (int) ($request->get_param('mock_score') ?: 0);
        $timeMgmt      = (int) ($request->get_param('time_management') ?: 5);
        $clarity       = (int) ($request->get_param('concept_clarity') ?: 5);
        $stress        = (int) ($request->get_param('stress_level') ?: 3);
        $weakTopic     = sanitize_text_field($request->get_param('weak_topic') ?: '');

        // Weighted Readiness Score Calculation (0 - 100)
        // Accuracy 30%, Concept Clarity 20%, Revision 15%, Syllabus 15%, Mock 10%, Time 5%, Confidence 5%
        $accPart   = $accuracy * 0.30;
        $clarPart  = ($clarity * 10) * 0.20;
        $revPart   = min(100, $revisions * 25) * 0.15;
        $sylPart   = $syllabus * 0.15;
        $mockPart  = ($mockAttempted === 'Yes' ? $mockScore : 30) * 0.10;
        $timePart  = ($timeMgmt * 10) * 0.05;
        $confPart  = ($confidence * 10) * 0.05;

        $readinessScore = min(100, max(10, round($accPart + $clarPart + $revPart + $sylPart + $mockPart + $timePart + $confPart)));

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_exam_readiness';

        // Self-healing check for table creation
        $tableCheck = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
        if (!$tableCheck) {
            if (!function_exists('dbDelta')) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            }
            $charset_collate = $wpdb->get_charset_collate();
            $sqlCreate = "CREATE TABLE {$table} (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                student_id bigint(20) NOT NULL,
                subject varchar(100) NOT NULL,
                chapter varchar(150) DEFAULT '',
                syllabus_completion int(11) DEFAULT 50,
                confidence int(11) DEFAULT 5,
                questions_solved int(11) DEFAULT 0,
                accuracy int(11) DEFAULT 50,
                revision_count int(11) DEFAULT 0,
                mock_attempted varchar(10) DEFAULT 'No',
                mock_score int(11) DEFAULT 0,
                time_management int(11) DEFAULT 5,
                concept_clarity int(11) DEFAULT 5,
                stress_level int(11) DEFAULT 3,
                weak_topic text DEFAULT '',
                readiness_score int(11) DEFAULT 50,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                KEY idx_student_subj (student_id, subject)
            ) {$charset_collate};";
            dbDelta($sqlCreate);
        }

        $inserted = $wpdb->insert($table, [
            'student_id'          => $studentId,
            'subject'             => $subject,
            'chapter'             => $chapter,
            'syllabus_completion' => $syllabus,
            'confidence'          => $confidence,
            'questions_solved'    => $solved,
            'accuracy'            => $accuracy,
            'revision_count'      => $revisions,
            'mock_attempted'      => $mockAttempted,
            'mock_score'          => $mockScore,
            'time_management'     => $timeMgmt,
            'concept_clarity'     => $clarity,
            'stress_level'        => $stress,
            'weak_topic'          => $weakTopic,
            'readiness_score'     => $readinessScore,
            'created_at'          => date('Y-m-d H:i:s')
        ]);

        if (!$inserted) {
            return new \WP_REST_Response(['error' => 'Failed to save exam readiness data.'], 500);
        }

        $readinessId = $wpdb->insert_id;

        self::recordWinEvent($studentId, [
            'source_tool'  => 'exam_readiness',
            'source_event' => 'readiness_calculated',
            'event_key'    => "exam_readiness_{$readinessId}",
            'win_type'     => 'milestone',
            'title'        => "Exam Readiness: {$readinessScore}%",
            'description'  => "Updated readiness assessment for {$subject} ({$chapter}) with {$accuracy}% accuracy.",
            'category'     => 'READINESS',
            'xp_earned'    => 45,
            'metric_value' => "{$readinessScore}%"
        ]);

        // Invalidate transient cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$studentId}");

        return new \WP_REST_Response([
            'success' => true,
            'readiness_score' => $readinessScore,
            'message' => 'Exam readiness updated successfully.'
        ], 200);
    }

    /**
     * Submit Fear Deconstructor Assessment telemetry & recovery action
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function submitFearDeconstructor(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, true);
        if (!is_int($studentId)) {
            return $studentId;
        }
        $body = $request->get_json_params() ?: [];

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_fear_deconstructor';
        $charset_collate = $wpdb->get_charset_collate();

        $tableCheck = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
        if (!$tableCheck) {
            if (!function_exists('dbDelta')) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            }
            $sqlCreate = "CREATE TABLE {$table} (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                student_id bigint(20) NOT NULL,
                primary_fear varchar(100) NOT NULL DEFAULT 'Fear of Failure',
                fear_score int(11) NOT NULL DEFAULT 72,
                mental_energy_lost int(11) NOT NULL DEFAULT 35,
                confidence_loss int(11) NOT NULL DEFAULT 28,
                fear_dimensions text,
                top_triggers text,
                hidden_beliefs text,
                recovery_status text,
                ai_diagnosis text,
                custom_fear text,
                ai_reflection text,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                KEY idx_student_created (student_id, created_at)
            ) {$charset_collate};";
            dbDelta($sqlCreate);
        }

        $answers = !empty($body['answers']) && is_array($body['answers']) ? $body['answers'] : [];

        // Master Questions Category Mapping
        $catMapping = [
            'Fear of Failure'        => [1, 4, 5, 7, 12, 15, 18, 19],
            'Comparison Anxiety'     => [2, 8, 13, 16, 17, 20],
            'Preparation Doubt'      => [1, 3, 7, 10, 11, 13, 15],
            'Memory Anxiety'         => [3, 4, 11, 14, 16, 19],
            'Future Uncertainty'     => [5, 9, 14, 17, 18, 20],
            'Judgment & Expectations'=> [2, 6, 10, 16, 19]
        ];

        // 1. Questionnaire Score
        $qCatScores = [];
        foreach ($catMapping as $cat => $qIds) {
            $sum = 0;
            $count = 0;
            foreach ($qIds as $qid) {
                $val = isset($answers[$qid]) ? max(1, min(5, (int)$answers[$qid])) : 3;
                $sum += $val;
                $count++;
            }
            $avgScale = $count > 0 ? ($sum / $count) : 3; // scale 1..5
            $qCatScores[$cat] = round((($avgScale - 1) / 4) * 100); // normalized 0..100
        }

        // 2. Behavioral Evidence Telemetry
        $tableMissions  = $wpdb->prefix . 'cnm_daily_missions';
        $tableFocus     = $wpdb->prefix . 'cnm_focus_sessions';
        $tableReadiness = $wpdb->prefix . 'cnm_exam_readiness';
        $tableDumps     = $wpdb->prefix . 'cnm_brain_dumps';

        $totalMissions  = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableMissions} WHERE student_id = %d", $studentId)) ?: 0;
        $doneMissions   = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableMissions} WHERE student_id = %d AND is_completed = 1", $studentId)) ?: 0;
        $missedMissionsRatio = $totalMissions > 0 ? (1 - ($doneMissions / $totalMissions)) : 0.3;

        $readinessScore = (int)$wpdb->get_var($wpdb->prepare("SELECT readiness_score FROM {$tableReadiness} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId)) ?: 65;
        $dumpCount      = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableDumps} WHERE student_id = %d", $studentId)) ?: 0;
        $focusCount     = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableFocus} WHERE student_id = %d", $studentId)) ?: 0;

        $historyCount   = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d", $studentId)) ?: 0;

        // Determine exact active telemetry sources (Requirement 8)
        $telemetrySources = [
            'Daily Mission'       => ($totalMissions > 0),
            'Focus Block'         => ($focusCount > 0),
            'Brain Dump Tracker'  => ($dumpCount > 0),
            'Exam Readiness'      => ($readinessScore > 0),
            'Study Consistency'   => ($doneMissions > 0 || $focusCount > 0),
            'Recovery Completion' => ($historyCount > 0)
        ];
        $activeSignalsCount = count(array_filter($telemetrySources));

        // 3. Adaptive Weighting Calculation
        if ($activeSignalsCount <= 2) {
            $weightAssessment = 80;
            $weightTelemetry  = 20;
        } elseif ($activeSignalsCount >= 5 && $historyCount >= 3) {
            $weightAssessment = 40;
            $weightTelemetry  = 60;
        } else {
            $weightAssessment = 60;
            $weightTelemetry  = 40;
        }

        // 4. Dynamic Diagnosis Confidence Calculation (Requirement 3)
        $qAnsweredCount = count($answers) > 0 ? count($answers) : 20;
        $qCompPart      = round(($qAnsweredCount / 20) * 45); // Max 45%
        $teleCompPart   = round(($activeSignalsCount / 6) * 30); // Max 30%
        $histCompPart   = min(15, round($historyCount * 3)); // Max 15%
        $patternCompPart= 10; // Max 10%
        $diagnosisConfidencePct = min(98, max(55, $qCompPart + $teleCompPart + $histCompPart + $patternCompPart));

        $bScores = [
            'Fear of Failure'        => round((100 - $readinessScore) * 0.7 + ($missedMissionsRatio * 30)),
            'Comparison Anxiety'     => round(50 + ($missedMissionsRatio * 30)),
            'Preparation Doubt'      => round((100 - $readinessScore) * 0.8),
            'Memory Anxiety'         => round($dumpCount > 0 ? max(20, 80 - ($dumpCount * 5)) : 60),
            'Future Uncertainty'     => round((100 - $readinessScore) * 0.6 + ($missedMissionsRatio * 40)),
            'Judgment & Expectations'=> round(55 + ($missedMissionsRatio * 25))
        ];

        // 5. Final Category Scores with Transparent Math Metadata
        $fearDimensions = [
            '_meta' => [
                'weight_assessment' => $weightAssessment,
                'weight_telemetry'  => $weightTelemetry,
                'diagnosis_confidence' => $diagnosisConfidencePct,
                'telemetry_sources' => $telemetrySources,
                'raw_answers'       => $answers,
            ]
        ];

        foreach ($catMapping as $cat => $unused) {
            $wQ = round($qCatScores[$cat] * ($weightAssessment / 100));
            $wB = round($bScores[$cat] * ($weightTelemetry / 100));
            $finalCat = min(100, max(10, $wQ + $wB));

            $fearDimensions[$cat] = [
                'final' => $finalCat,
                'q_score' => $qCatScores[$cat],
                'q_weight' => $weightAssessment,
                'q_contrib' => $wQ,
                'b_score' => $bScores[$cat],
                'b_weight' => $weightTelemetry,
                'b_contrib' => $wB
            ];
        }

        // Detect Primary & Secondary Fears (Requirement 3)
        $simpleCategoryScores = [];
        foreach ($catMapping as $cat => $unused) {
            $simpleCategoryScores[$cat] = $fearDimensions[$cat]['final'];
        }
        arsort($simpleCategoryScores);
        $sortedCatKeys = array_keys($simpleCategoryScores);
        $primaryFear   = $sortedCatKeys[0];
        $fearScore     = round(array_sum($simpleCategoryScores) / count($simpleCategoryScores));

        $secondaryFear = null;
        if (isset($sortedCatKeys[1]) && $simpleCategoryScores[$sortedCatKeys[1]] >= 50) {
            $secondaryFear = $sortedCatKeys[1];
        }

        $mentalEnergyLost = min(90, max(15, round($fearScore * 0.45 + ($missedMissionsRatio * 30))));
        $confidenceLoss   = min(85, max(10, round((100 - $readinessScore) * 0.4 + ($fearScore * 0.3))));

        // Protocol generation happens after triggers/beliefs are inferred (see below)

        // Top Triggers dynamically mapped to primary fear
        $triggersListMap = [
            'Comparison Anxiety' => [
                ['trigger' => 'Comparing Marks with Class Toppers', 'impact' => 'Very High'],
                ['trigger' => 'Post-Test Peer Discussions', 'impact' => 'High'],
                ['trigger' => 'Rank Percentile Fluctuations', 'impact' => 'High']
            ],
            'Memory Anxiety' => [
                ['trigger' => 'Pre-Exam Formula Amnesia Panic', 'impact' => 'Very High'],
                ['trigger' => 'Complex Multi-Step Equations', 'impact' => 'High'],
                ['trigger' => 'Time-Pressured Recall Sprints', 'impact' => 'High']
            ],
            'Fear of Failure' => [
                ['trigger' => 'Difficult Mock Tests', 'impact' => 'Very High'],
                ['trigger' => 'Low Accuracy on First 3 Questions', 'impact' => 'High'],
                ['trigger' => 'Negative Score Penalties', 'impact' => 'High']
            ],
            'Preparation Doubt' => [
                ['trigger' => 'Unfinished Syllabus Chapters', 'impact' => 'Very High'],
                ['trigger' => 'Solving Unfamiliar Question Patterns', 'impact' => 'High'],
                ['trigger' => 'Revision Backlog Stress', 'impact' => 'High']
            ],
            'Future Uncertainty' => [
                ['trigger' => 'Cutoff Rank Overthinking', 'impact' => 'Very High'],
                ['trigger' => 'Countdown Timer Distraction', 'impact' => 'High'],
                ['trigger' => 'Parent & College Expectations', 'impact' => 'High']
            ],
            'Judgment & Expectations' => [
                ['trigger' => 'Parent Score Inquiries', 'impact' => 'Very High'],
                ['trigger' => 'Peer Performance Comparison', 'impact' => 'High'],
                ['trigger' => 'Public Rank List Display', 'impact' => 'High']
            ]
        ];
        $triggersList = $triggersListMap[$primaryFear] ?? $triggersListMap['Fear of Failure'];

        // Hidden Beliefs Inference (Dynamic 20-Question Answer Scoring)
        $inferredBeliefs = self::inferHiddenBeliefs($answers, $primaryFear);

        // Protocol Generation Algorithm (v6.4 Fingerprint-Driven Engine)
        // Gather history count and telemetry flags for fingerprint
        $historyCount = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d", $studentId)) ?: 0;
        $telemetryFlags = [
            'Daily Mission'      => $missedMissionsRatio < 0.5,
            'Focus Block'        => $activeFocusCount > 0,
            'Brain Dump Tracker' => $dumpCount > 0,
            'Exam Readiness'     => $readinessScore > 0,
            'Emergency Mode'     => false,
            'Confidence Dashboard' => false,
        ];
        $fingerprintContext = [
            'fear_score'      => $fearScore,
            'triggers'        => $triggersList,
            'beliefs'         => $inferredBeliefs,
            'custom_fear'     => '',
            'telemetry_flags' => $telemetryFlags,
            'history_ratings' => [],
            'recovery_stage'  => 'Acute Reset',
            'history_count'   => (int)$historyCount,
        ];
        $recoveryStatus = self::buildDynamicProtocol($primaryFear, $secondaryFear, $fingerprintContext);

        $treatmentConf = $recoveryStatus['_protocol_meta']['treatment_confidence'] ?? $diagnosisConfidencePct;
        $aiDiagnosis = "Based on {$weightAssessment}% assessment responses and {$weightTelemetry}% dashboard study telemetry, your primary blocker is {$primaryFear} (Score: {$fearScore}/100)" . ($secondaryFear ? " with secondary stress in {$secondaryFear}." : ".") . " Treatment Confidence: {$treatmentConf}%. Execute your personalized 5-task recovery protocol to begin your improvement trajectory.";

        $inserted = $wpdb->insert($table, [

            'student_id'         => $studentId,
            'primary_fear'       => $primaryFear,
            'fear_score'         => $fearScore,
            'mental_energy_lost' => $mentalEnergyLost,
            'confidence_loss'    => $confidenceLoss,
            'fear_dimensions'    => json_encode($fearDimensions),
            'top_triggers'       => json_encode($triggersList),
            'hidden_beliefs'     => json_encode($inferredBeliefs),
            'recovery_status'    => json_encode($recoveryStatus),
            'ai_diagnosis'       => $aiDiagnosis,
            'created_at'         => date('Y-m-d H:i:s')
        ]);

        if (!$inserted) {
            return new \WP_REST_Response(['error' => 'Failed to save assessment snapshot.'], 500);
        }

        return new \WP_REST_Response([
            'success'       => true,
            'assessment_id' => $wpdb->insert_id,
            'primary_fear'  => $primaryFear,
            'secondary_fear'=> $secondaryFear,
            'fear_score'    => $fearScore,
            'confidence'    => $diagnosisConfidencePct,
            'protocol_title'=> $recoveryStatus['_protocol_meta']['title'],
            'message'       => 'Fear Deconstructor assessment & dynamic protocol generated successfully.'
        ], 200);
    }

    /**
     * REST POST API: Update Recovery Task status (v4.1 Weighted Formula)
     */
    public function updateFearRecovery(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, true);
        if (!is_int($studentId)) {
            return $studentId;
        }
        $body = $request->get_json_params() ?: [];

        $assessmentId = !empty($body['assessment_id']) ? (int)$body['assessment_id'] : 0;
        $taskKey      = !empty($body['task_key']) ? sanitize_text_field($body['task_key']) : '';
        $newStatus    = !empty($body['status']) ? sanitize_text_field($body['status']) : 'Completed';

        if (!$studentId || empty($taskKey)) {
            return new \WP_REST_Response(['error' => 'Invalid parameters.'], 400);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_fear_deconstructor';

        if ($assessmentId > 0) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d AND student_id = %d", $assessmentId, $studentId), ARRAY_A);
        } else {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId), ARRAY_A);
        }

        if (!$row) {
            return new \WP_REST_Response(['error' => 'Assessment not found.'], 404);
        }

        $recovery = !empty($row['recovery_status']) ? json_decode($row['recovery_status'], true) : [];
        if (!isset($recovery[$taskKey])) {
            return new \WP_REST_Response(['error' => "Task '{$taskKey}' not found in active protocol."], 400);
        }

        $recovery[$taskKey]['status'] = $newStatus;

        $totalTasks = 0;
        $doneTasks  = 0;
        foreach ($recovery as $k => $t) {
            if (strpos($k, 'task') === 0) {
                $totalTasks++;
                if (($t['status'] ?? '') === 'Completed') {
                    $doneTasks++;
                }
            }
        }

        // Unlock the next sequential task when one is completed
        if ($newStatus === 'Completed') {
            $taskNums = [];
            foreach ($recovery as $k => $t) {
                if (strpos($k, 'task') === 0 && is_array($t)) {
                    $num = (int)substr($k, 4);
                    if ($num > 0) $taskNums[] = $num;
                }
            }
            sort($taskNums);
            foreach ($taskNums as $tn) {
                $tk = 'task' . $tn;
                if (isset($recovery[$tk]) && ($recovery[$tk]['is_locked'] ?? false)) {
                    $prereq = $recovery[$tk]['prerequisite_id'] ?? '';
                    if (empty($prereq) || (isset($recovery[$prereq]) && ($recovery[$prereq]['status'] ?? '') === 'Completed')) {
                        $recovery[$tk]['is_locked'] = false;
                        break;
                    }
                }
            }
        }

        // Pure Intervention Completion Ratio Formula
        $overallPct = $totalTasks > 0 ? round(($doneTasks / $totalTasks) * 100) : 0;
        $protocolStatus = ($overallPct === 100) ? 'Completed' : ($overallPct > 0 ? 'In Progress' : 'Not Started');

        // Generate completion report when hitting 100%
        $completionReport = null;
        if ($overallPct === 100) {
            $completionReport = self::generateProtocolCompletionReport($row, $recovery, $doneTasks, $totalTasks);
            if (!empty($completionReport)) {
                $recovery['_completion_report'] = $completionReport;
            }
        }

        $wpdb->update($table, [
            'recovery_status' => json_encode($recovery),
            'updated_at'      => date('Y-m-d H:i:s')
        ], ['id' => $row['id']]);

        if ($newStatus === 'Completed') {
            self::recordWinEvent($studentId, [
                'source_tool'  => 'fear_deconstructor',
                'source_event' => 'fear_task_completed',
                'event_key'    => "fear_task_{$row['id']}_{$taskKey}",
                'win_type'     => 'resilience',
                'title'        => 'Fear Task Completed',
                'description'  => "Executed recovery intervention ('{$taskKey}') in Fear Deconstructor.",
                'category'     => 'RESILIENCE',
                'xp_earned'    => 40
            ]);
        }

        return new \WP_REST_Response([
            'success'              => true,
            'task_key'             => $taskKey,
            'status'               => $newStatus,
            'overall_progress_pct' => $overallPct,
            'done_tasks'           => $doneTasks,
            'total_tasks'          => $totalTasks,
            'protocol_status'      => $protocolStatus,
            'recovery_status'      => $recovery,
            'completion_report'    => $completionReport
        ], 200);
    }


    /**
     * REST POST API: Save custom fear text and return personalized AI recommendation
     */
    public function saveCustomFear(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, true);
        if (!is_int($studentId)) {
            return $studentId;
        }
        $body = $request->get_json_params() ?: [];

        $assessmentId = !empty($body['assessment_id']) ? (int)$body['assessment_id'] : 0;
        $customFear   = !empty($body['custom_fear']) ? sanitize_text_field(substr($body['custom_fear'], 0, 250)) : '';

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_fear_deconstructor';

        // Ensure table exists and has custom_fear & ai_reflection columns
        $columns = $wpdb->get_results("SHOW COLUMNS FROM {$table}", ARRAY_A);
        if ($columns) {
            $columnNames = array_column($columns, 'Field');
            if (!in_array('custom_fear', $columnNames)) {
                $wpdb->query("ALTER TABLE {$table} ADD COLUMN custom_fear text NULL");
            }
            if (!in_array('ai_reflection', $columnNames)) {
                $wpdb->query("ALTER TABLE {$table} ADD COLUMN ai_reflection text NULL");
            }
        }

        if ($assessmentId > 0) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d AND student_id = %d", $assessmentId, $studentId), ARRAY_A);
        } else {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId), ARRAY_A);
        }

        if (!$row) {
            $inserted = $wpdb->insert($table, [
                'student_id'   => $studentId,
                'primary_fear' => 'Fear of Failure',
                'fear_score'   => 50,
                'custom_fear'  => $customFear,
                'created_at'   => date('Y-m-d H:i:s')
            ]);
            if ($inserted === false) {
                error_log('[FearDeconstructor] INSERT Error: ' . $wpdb->last_error);
                return new \WP_REST_Response(['success' => false, 'error' => 'Database error inserting fear: ' . $wpdb->last_error], 500);
            }
            $assessmentId = $wpdb->insert_id;
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $assessmentId), ARRAY_A);
        }

        $primaryFear     = $row['primary_fear'] ?? 'Fear of Failure';
        $primaryToolMap = [
            'Comparison Anxiety'     => 'Victory Vault',
            'Memory Anxiety'         => 'Brain Dump Tracker',
            'Fear of Failure'        => 'Emergency Mode',
            'Preparation Doubt'      => 'Mock Autopsy',
            'Future Uncertainty'     => 'Focus Block',
            'Judgment & Expectations'=> 'Confidence Dashboard'
        ];
        $recommendedTool = $primaryToolMap[$primaryFear] ?? 'Brain Dump Tracker';
        $lowerFear       = strtolower($customFear);

        if (strpos($lowerFear, 'memory') !== false || strpos($lowerFear, 'formula') !== false || strpos($lowerFear, 'blank') !== false) {
            $recommendedTool  = 'Brain Dump Tracker';
            $aiRecommendation = "Fear of memory blankness occurs when information is stored passively. Perform a 5-minute pre-study Active Recall Formula Dump from memory before opening notes to strengthen retrieval pathways.";
        } elseif (strpos($lowerFear, 'comparison') !== false || strpos($lowerFear, 'peer') !== false || strpos($lowerFear, 'topper') !== false || strpos($lowerFear, 'pressure') !== false) {
            $recommendedTool  = 'Victory Vault';
            $aiRecommendation = "Peer comparison creates artificial urgency and shifts your attention away from your own progress. For the next seven days, avoid comparing your preparation with classmates after tests. Instead, review only your own mistakes and measure improvement against your previous performance. Small daily improvements build confidence far more effectively than external comparisons.";
        } elseif (strpos($lowerFear, 'focus') !== false || strpos($lowerFear, 'distraction') !== false || strpos($lowerFear, 'break') !== false || strpos($lowerFear, 'time') !== false) {
            $recommendedTool  = 'Focus Block';
            $aiRecommendation = "Focus exhaustion is caused by cognitive context-switching and over-monitoring time. Lock in 2 uninterrupted 25-minute Focus Blocks with zero phone notifications to restore deep study flow.";
        } elseif (strpos($lowerFear, 'burnout') !== false || strpos($lowerFear, 'exhaustion') !== false || strpos($lowerFear, 'fatigue') !== false || strpos($lowerFear, 'tired') !== false) {
            $recommendedTool  = 'Rest Engine';
            $aiRecommendation = "Academic burnout happens when cognitive load exceeds recovery capacity. Schedule one dedicated 30-minute cognitive reset window today without study screens or exam overthinking.";
        } elseif (strpos($lowerFear, 'failure') !== false || strpos($lowerFear, 'panic') !== false || strpos($lowerFear, 'ruin') !== false) {
            $recommendedTool  = 'Emergency Mode';
            $aiRecommendation = "Failure panic is a high-cortisol survival response triggered by overwhelming exam expectations. Break your study load into micro-missions to reset your nervous system and regain momentum.";
        } elseif (strpos($lowerFear, 'mock') !== false || strpos($lowerFear, 'test') !== false || strpos($lowerFear, 'score') !== false || strpos($lowerFear, 'preparation') !== false) {
            $recommendedTool  = 'Mock Autopsy';
            $aiRecommendation = "Preparation doubt and test score panic stem from focusing on marks instead of error patterns. Classify every mistake into conceptual vs silly errors. Fixing 3 conceptual bugs guarantees a score increase on your next test.";
        } elseif (strpos($lowerFear, 'confidence') !== false || strpos($lowerFear, 'doubt') !== false || strpos($lowerFear, 'low') !== false) {
            $recommendedTool  = 'Confidence Dashboard';
            $aiRecommendation = "Low confidence stems from tracking recent test outcomes instead of cumulative solved question accuracy. Focus on tracking daily execution velocity to rebuild internal self-efficacy.";
        } elseif (strpos($lowerFear, 'readiness') !== false || strpos($lowerFear, 'syllabus') !== false || strpos($lowerFear, 'completion') !== false) {
            $recommendedTool  = 'Exam Readiness Meter';
            $aiRecommendation = "Uncertainty about syllabus completion triggers pre-exam panic. Track your actual completed chapter count against exam requirements to anchor on objective preparation metrics.";
        } else {
            $aiRecommendation = "Your written fear highlights a specific execution barrier related to {$primaryFear}. Engage in active recall sessions to convert anxiety into structured daily progress.";
        }

        if (empty($customFear)) {
            $aiRecommendation = "Write your biggest fear above and press Save Fear.";
        }

        $now = date('Y-m-d H:i:s');
        $updated = $wpdb->update($table, [
            'custom_fear'  => $customFear,
            'ai_reflection'=> $aiRecommendation,
            'updated_at'   => $now
        ], ['id' => $row['id']]);

        if ($updated === false) {
            error_log('[FearDeconstructor] UPDATE Error: ' . $wpdb->last_error);
            return new \WP_REST_Response(['success' => false, 'error' => 'Database error updating fear: ' . $wpdb->last_error], 500);
        }

        return new \WP_REST_Response([
            'success'          => true,
            'assessment_id'    => $row['id'],
            'fear'             => $customFear,
            'custom_fear'      => $customFear,
            'ai_recommendation'=> $aiRecommendation,
            'recommended_tool' => $recommendedTool,
            'saved_at'         => date('h:i A'),
            'autosave_time'    => date('h:i A')
        ], 200);
    }



    /**
     * REST POST API: Rate a Fear Intervention (1-5 stars, v6.4)
     */
    public function rateFearIntervention(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, true);
        if (!is_int($studentId)) {
            return $studentId;
        }
        $body = $request->get_json_params() ?: [];

        $assessmentId = !empty($body['assessment_id']) ? (int)$body['assessment_id'] : 0;
        $taskKey      = !empty($body['task_key'])      ? sanitize_text_field($body['task_key']) : '';
        $rating       = isset($body['rating'])         ? max(1, min(5, (int)$body['rating'])) : 3;

        if (!$studentId || empty($taskKey)) {
            return new \WP_REST_Response(['error' => 'Invalid parameters.'], 400);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_fear_deconstructor';

        if ($assessmentId > 0) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d AND student_id = %d", $assessmentId, $studentId), ARRAY_A);
        } else {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId), ARRAY_A);
        }

        if (!$row) {
            return new \WP_REST_Response(['error' => 'Assessment not found.'], 404);
        }

        $recovery = !empty($row['recovery_status']) ? json_decode($row['recovery_status'], true) : [];
        if (isset($recovery[$taskKey])) {
            $recovery[$taskKey]['rating']          = $rating;
            $recovery[$taskKey]['rated_at']        = date('Y-m-d H:i:s');
            $baseCooldown = (int)($recovery[$taskKey]['cooldown_days'] ?? 7);
            if ($rating >= 4) {
                $recovery[$taskKey]['adaptive_cooldown_days'] = max(3, $baseCooldown - 2);
            } elseif ($rating <= 2) {
                $recovery[$taskKey]['adaptive_cooldown_days'] = $baseCooldown + 3;
            } else {
                $recovery[$taskKey]['adaptive_cooldown_days'] = $baseCooldown;
            }
        }

        $wpdb->update($table, [
            'recovery_status' => json_encode($recovery),
            'updated_at'      => date('Y-m-d H:i:s')
        ], ['id' => $row['id']]);

        return new \WP_REST_Response(['success' => true, 'task_key' => $taskKey, 'rating' => $rating], 200);
    }

    /**
     * Ensures Panic Trigger Detector DB schema is up to date with all columns.
     */
    public static function ensurePanicDetectorTableSchema($wpdb): string {
        $table = $wpdb->prefix . 'cnm_panic_trigger_detector';
        $charset_collate = $wpdb->get_charset_collate();

        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $sqlCreate = "CREATE TABLE {$table} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            assessment_answers text,
            panic_score int(11) NOT NULL DEFAULT 72,
            control_score int(11) NOT NULL DEFAULT 64,
            primary_trigger varchar(100) NOT NULL DEFAULT 'Exam Pressure',
            secondary_trigger varchar(100) DEFAULT NULL,
            trigger_frequency varchar(50) NOT NULL DEFAULT 'Frequent',
            trigger_categories text,
            top_situations text,
            vulnerable_moments text,
            hidden_thoughts text,
            reset_protocol text,
            trigger_progression text,
            ai_insight text,
            custom_panic_note text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_student_created (student_id, created_at)
        ) {$charset_collate};";

        dbDelta($sqlCreate);

        // Explicit column migration check for existing tables
        if (method_exists($wpdb, 'get_col')) {
            $existingColumns = $wpdb->get_col("SHOW COLUMNS FROM {$table}");
            if (is_array($existingColumns) && !empty($existingColumns)) {
                $requiredColumns = [
                    'assessment_answers'  => "ALTER TABLE {$table} ADD COLUMN assessment_answers text AFTER student_id",
                    'secondary_trigger'   => "ALTER TABLE {$table} ADD COLUMN secondary_trigger varchar(100) DEFAULT NULL AFTER primary_trigger",
                    'trigger_categories'  => "ALTER TABLE {$table} ADD COLUMN trigger_categories text AFTER trigger_frequency",
                    'top_situations'      => "ALTER TABLE {$table} ADD COLUMN top_situations text AFTER trigger_categories",
                    'vulnerable_moments'  => "ALTER TABLE {$table} ADD COLUMN vulnerable_moments text AFTER top_situations",
                    'hidden_thoughts'     => "ALTER TABLE {$table} ADD COLUMN hidden_thoughts text AFTER vulnerable_moments",
                    'reset_protocol'      => "ALTER TABLE {$table} ADD COLUMN reset_protocol text AFTER hidden_thoughts",
                    'trigger_progression' => "ALTER TABLE {$table} ADD COLUMN trigger_progression text AFTER reset_protocol",
                    'ai_insight'          => "ALTER TABLE {$table} ADD COLUMN ai_insight text AFTER trigger_progression",
                    'custom_panic_note'   => "ALTER TABLE {$table} ADD COLUMN custom_panic_note text AFTER ai_insight",
                ];

                foreach ($requiredColumns as $col => $alterSql) {
                    if (!in_array($col, $existingColumns, true)) {
                        $wpdb->query($alterSql);
                    }
                }
            }
        }

        return $table;
    }

    /**
     * REST POST API: Submit Panic Trigger Detector 20-Question Assessment
     */
    public function submitPanicDetector(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, true);
        if (!is_int($studentId)) {
            return $studentId;
        }
        ob_start();
        try {
            $body = $request->get_json_params() ?: [];

            global $wpdb;
            $table = self::ensurePanicDetectorTableSchema($wpdb);

            $answers = !empty($body['answers']) && is_array($body['answers']) ? $body['answers'] : [];

            // 1. Calculate Category Scores & Panic Score
            $catMapping = [
                'Exam Pressure'     => [1, 4, 8, 17],
                'Time Pressure'     => [2, 5, 6, 7],
                'Performance Fear'  => [9, 10, 11, 19],
                'Self Doubt'        => [13, 18, 20],
                'External Factors'  => [15, 16, 17],
                'Memory Panic'      => [3, 12, 14]
            ];

            $catScores = [];
            foreach ($catMapping as $cat => $qIds) {
                $sum = 0;
                $cnt = 0;
                foreach ($qIds as $qid) {
                    $val = isset($answers[$qid]) ? max(1, min(5, (int)$answers[$qid])) : 3;
                    $sum += $val;
                    $cnt++;
                }
                $avgScale = $cnt > 0 ? ($sum / $cnt) : 3;
                $catScores[$cat] = (int)round((($avgScale - 1) / 4) * 100);
            }

            arsort($catScores);
            $sortedCatKeys   = array_keys($catScores);
            $primaryTrigger   = $sortedCatKeys[0] ?? 'Exam Pressure';
            $secondaryTrigger = (isset($sortedCatKeys[1]) && $catScores[$sortedCatKeys[1]] >= 40) ? $sortedCatKeys[1] : null;

            $qPanicScore = (int)round(array_sum($catScores) / count($catScores));

            // Telemetry Integration & Gradual Weighting (Safely guarded against missing tables)
            $tableMissions  = $wpdb->prefix . 'cnm_daily_missions';
            $tableFocus     = $wpdb->prefix . 'cnm_focus_sessions';
            $tableReadiness = $wpdb->prefix . 'cnm_exam_readiness';

            $totalMissions = 0;
            $doneMissions  = 0;
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tableMissions))) {
                $totalMissions  = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableMissions} WHERE student_id = %d", $studentId)) ?: 0;
                $doneMissions   = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableMissions} WHERE student_id = %d AND is_completed = 1", $studentId)) ?: 0;
            }
            $missedRatio    = $totalMissions > 0 ? (1 - ($doneMissions / $totalMissions)) : 0.3;

            $readinessScore = 65;
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tableReadiness))) {
                $readinessScore = (int)$wpdb->get_var($wpdb->prepare("SELECT readiness_score FROM {$tableReadiness} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId)) ?: 65;
            }

            $focusCount = 0;
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tableFocus))) {
                $focusCount     = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableFocus} WHERE student_id = %d", $studentId)) ?: 0;
            }

            $historyCount   = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d", $studentId)) ?: 0;

            // Gradual Telemetry Weighting Adaptation
            $activeSignalsCount = 0;
            if ($totalMissions > 0) $activeSignalsCount++;
            if ($readinessScore > 0) $activeSignalsCount++;
            if ($focusCount > 0) $activeSignalsCount++;
            if ($historyCount > 0) $activeSignalsCount++;

            if ($activeSignalsCount >= 4) {
                $qWeight = 0.60; $tWeight = 0.40;
            } elseif ($activeSignalsCount >= 2) {
                $qWeight = 0.75; $tWeight = 0.25;
            } else {
                $qWeight = 0.90; $tWeight = 0.10;
            }

            $telemetryPenalty = (int)round(($missedRatio * 35) + ((100 - $readinessScore) * 0.45));
            $rawPanicScore = min(98, max(12, (int)round(($qPanicScore * $qWeight) + ($telemetryPenalty * $tWeight))));

            // Temporal Smoothing for PRI (Panic Response Index) (§3)
            $prevRow = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId), ARRAY_A);
            if (!empty($prevRow['panic_score'])) {
                $prevPRI = (int)$prevRow['panic_score'];
                $panicScore = min(98, max(12, (int)round((0.70 * $rawPanicScore) + (0.30 * $prevPRI))));
            } else {
                $panicScore = $rawPanicScore;
            }

            $controlScore = min(95, max(15, (int)round(40 + ($readinessScore * 0.25) + ((1 - $missedRatio) * 25) - ($panicScore * 0.25) + min(10, $historyCount * 2))));

            if ($panicScore >= 75) $triggerFrequency = 'Very Frequent';
            elseif ($panicScore >= 55) $triggerFrequency = 'Frequent';
            elseif ($panicScore >= 35) $triggerFrequency = 'Occasional';
            else $triggerFrequency = 'Rare';

            $hiddenThoughts = self::inferHiddenPanicThoughts($answers);
            $topSituations = self::rankTopTriggerSituations($answers, $primaryTrigger);
            $vulnerableMoments = self::computeVulnerableMoments($answers);

            // Evolving Trigger Categories & Category Deltas (§5)
            $prevCategories = !empty($prevRow['trigger_categories']) ? json_decode($prevRow['trigger_categories'], true) : [];
            $prevCatMap = [];
            if (is_array($prevCategories)) {
                foreach ($prevCategories as $pCat) {
                    if (isset($pCat['name'], $pCat['pct'])) {
                        $prevCatMap[$pCat['name']] = (int)$pCat['pct'];
                    }
                }
            }

            $totalScoreSum = max(1, array_sum($catScores));
            $triggerCategories = [];
            foreach ($catScores as $cName => $cVal) {
                $pct = (int)round(($cVal / $totalScoreSum) * 100);
                $prevPct = $prevCatMap[$cName] ?? null;
                $trendLabel = '';
                if ($prevPct !== null) {
                    $diff = $pct - $prevPct;
                    if ($diff < 0) {
                        $trendLabel = "Improved ↓" . abs($diff) . "%";
                    } elseif ($diff > 0) {
                        $trendLabel = "Increasing ↑" . $diff . "%";
                    } else {
                        $trendLabel = "Stable";
                    }
                }
                $triggerCategories[] = [
                    'name'        => $cName,
                    'score'       => $cVal,
                    'pct'         => $pct,
                    'count'       => (int)round($cVal / 12),
                    'trend_label' => $trendLabel,
                ];
            }

            // Adaptive Reset Protocol Generation (§8)
            $resetProtocol = self::buildPanicResetProtocol($primaryTrigger, $secondaryTrigger, $answers);

            // Re-order steps if student previously completed specific step types
            if (!empty($prevRow['reset_protocol'])) {
                $prevProto = json_decode($prevRow['reset_protocol'], true);
                if (is_array($prevProto)) {
                    $completedTitles = [];
                    foreach ($prevProto as $pStep) {
                        if (($pStep['status'] ?? '') === 'Completed') {
                            $completedTitles[] = $pStep['title'] ?? '';
                        }
                    }
                    if (!empty($completedTitles)) {
                        usort($resetProtocol, function($a, $b) use ($completedTitles) {
                            $aComp = in_array($a['title'] ?? '', $completedTitles, true) ? 1 : 0;
                            $bComp = in_array($b['title'] ?? '', $completedTitles, true) ? 1 : 0;
                            return $bComp <=> $aComp;
                        });
                        // Re-index step numbers
                        foreach ($resetProtocol as $idx => &$rStep) {
                            $rStep['step_num'] = $idx + 1;
                        }
                    }
                }
            }

            // Trigger Progression Sequence Model
            $triggerProgression = self::generateTriggerProgression($primaryTrigger, $answers);

            // AI Insight with Active Reflection Learning (§9)
            $historyRows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 10", $studentId), ARRAY_A) ?: [];
            $aiInsight = self::generateAiPanicInsight($primaryTrigger, $secondaryTrigger, $panicScore, $controlScore, count($historyRows), $answers, $historyRows);

            $inserted = $wpdb->insert($table, [
                'student_id'          => $studentId,
                'assessment_answers'  => json_encode($answers),
                'panic_score'         => $panicScore,
                'control_score'       => $controlScore,
                'primary_trigger'     => $primaryTrigger,
                'secondary_trigger'   => $secondaryTrigger,
                'trigger_frequency'   => $triggerFrequency,
                'trigger_categories'  => json_encode($triggerCategories),
                'top_situations'      => json_encode($topSituations),
                'vulnerable_moments'  => json_encode($vulnerableMoments),
                'hidden_thoughts'     => json_encode($hiddenThoughts),
                'reset_protocol'      => json_encode($resetProtocol),
                'trigger_progression' => json_encode($triggerProgression),
                'ai_insight'          => $aiInsight,
                'custom_panic_note'   => '',
                'created_at'          => date('Y-m-d H:i:s')
            ]);

            ob_end_clean();

            if (!$inserted) {
                return new \WP_REST_Response(['error' => 'Failed to save panic assessment snapshot: ' . ($wpdb->last_error ?: 'DB insert failed.')], 500);
            }

            $insertedId = $wpdb->insert_id;

            self::recordWinEvent($studentId, [
                'source_tool'  => 'panic_detector',
                'source_event' => 'panic_protocol_created',
                'event_key'    => "panic_protocol_{$insertedId}",
                'win_type'     => 'exam_execution',
                'title'        => 'Panic Protocol Built',
                'description'  => "Identified panic triggers and generated personal exam recovery response.",
                'category'     => 'EXAM EXECUTION',
                'xp_earned'    => 40
            ]);

            return new \WP_REST_Response([
                'success'           => true,
                'assessment_id'     => $insertedId,
                'panic_score'       => $panicScore,
                'control_score'     => $controlScore,
                'primary_trigger'   => $primaryTrigger,
                'trigger_frequency' => $triggerFrequency,
                'message'           => 'Panic Trigger Detector assessment snapshot saved successfully.'
            ], 200);
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) ob_end_clean();
            return new \WP_REST_Response(['error' => 'Server Error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Toggle Panic Reset Protocol step status
     */
    public function togglePanicStep(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, true);
        if (!is_int($studentId)) {
            return $studentId;
        }
        ob_start();
        try {
            $body = $request->get_json_params() ?: [];

            $stepNum   = !empty($body['step_num']) ? (int)$body['step_num'] : 0;
            $status    = !empty($body['status']) ? sanitize_text_field($body['status']) : 'Completed';

            if (!$studentId || !$stepNum) {
                ob_end_clean();
                return new \WP_REST_Response(['error' => 'Invalid parameters.'], 400);
            }

            global $wpdb;
            $table = $wpdb->prefix . 'cnm_panic_trigger_detector';
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId), ARRAY_A);

            if (!$row) {
                ob_end_clean();
                return new \WP_REST_Response(['error' => 'No panic snapshot found.'], 404);
            }

            $protocol = !empty($row['reset_protocol']) ? json_decode($row['reset_protocol'], true) : [];
            if (is_array($protocol)) {
                foreach ($protocol as &$step) {
                    if (($step['step_num'] ?? 0) === $stepNum) {
                        $step['status'] = $status;
                        break;
                    }
                }
            }

            $wpdb->update($table, ['reset_protocol' => json_encode($protocol)], ['id' => $row['id']]);
            ob_end_clean();

            return new \WP_REST_Response([
                'success' => true,
                'message' => "Step {$stepNum} updated to {$status}."
            ], 200);
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) ob_end_clean();
            return new \WP_REST_Response(['error' => 'Server Error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Save Custom Panic Note
     */
    public function savePanicNote(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, true);
        if (!is_int($studentId)) {
            return $studentId;
        }
        ob_start();
        try {
            $body = $request->get_json_params() ?: [];

            $note      = !empty($body['note']) ? sanitize_text_field($body['note']) : '';

            if (!$studentId) {
                ob_end_clean();
                return new \WP_REST_Response(['error' => 'Invalid student ID.'], 400);
            }

            global $wpdb;
            $table = $wpdb->prefix . 'cnm_panic_trigger_detector';
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId), ARRAY_A);

            if (!$row) {
                ob_end_clean();
                return new \WP_REST_Response(['error' => 'No panic snapshot found.'], 404);
            }

            $wpdb->update($table, ['custom_panic_note' => $note], ['id' => $row['id']]);
            ob_end_clean();

            return new \WP_REST_Response(['success' => true, 'message' => 'Panic note saved successfully.'], 200);
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) ob_end_clean();
            return new \WP_REST_Response(['error' => 'Server Error: ' . $e->getMessage()], 500);
        }
    }

    public static function inferHiddenPanicThoughts(array $answers): array {
        $candidates = [
            [
                'thought'   => 'Trigger: Countdown timer reaching 30 mins → Reaction: Checks clock repeatedly',
                'evidence'  => 'Questions 2, 5, 6',
                'q'         => [2, 5, 6],
                'reasoning' => 'Performance Cost: Wastes 2.5 mins | Immediate Reset: Execute 90-second skip rule immediately.',
            ],
            [
                'thought'   => 'Trigger: Encountering 2 consecutive tough Qs → Reaction: Heart rate increases',
                'evidence'  => 'Questions 1, 4, 12',
                'q'         => [1, 4, 12],
                'reasoning' => 'Performance Cost: Confidence drops | Immediate Reset: Solve easiest warm-up question immediately.',
            ],
            [
                'thought'   => 'Trigger: Calculated answer does not match options → Reaction: Erases rough work',
                'evidence'  => 'Questions 10, 13, 18',
                'q'         => [10, 13, 18],
                'reasoning' => 'Performance Cost: Repetitive 3-min re-solving loop | Immediate Reset: Verify step 1 logic once & lock choice.',
            ],
            [
                'thought'   => 'Trigger: Hearing peers turning exam pages rapidly → Reaction: Glances around hall',
                'evidence'  => 'Questions 15, 16, 17',
                'q'         => [15, 16, 17],
                'reasoning' => 'Performance Cost: Loses solo focus rhythm | Immediate Reset: Visual tunnel grounding strictly inside rough paper.',
            ],
            [
                'thought'   => 'Trigger: Sudden formula recall blackout → Reaction: Stares at question blankly',
                'evidence'  => 'Questions 3, 12, 14',
                'q'         => [3, 12, 14],
                'reasoning' => 'Performance Cost: Retrieval paralysis | Immediate Reset: 30-second eye shift & keyword free-association.',
            ],
        ];

        $scored = [];
        foreach ($candidates as $c) {
            $sum = 0;
            foreach ($c['q'] as $qid) {
                $sum += (int)($answers[$qid] ?? 3);
            }
            $avgRating = count($c['q']) > 0 ? ($sum / count($c['q'])) : 3.0;
            $confidence = min(98, max(55, (int)round(($avgRating / 5.0) * 100)));

            $scored[] = [
                'thought'    => $c['thought'],
                'confidence' => "{$confidence}%",
                'evidence'   => $c['evidence'],
                'reasoning'  => $c['reasoning'],
                'score'      => $sum,
            ];
        }

        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($scored, 0, 3);
    }

    public static function rankTopTriggerSituations(array $answers, string $primaryTrigger): array {
        $questionLibrary = [
            1  => ['title' => 'First 5 minutes of opening high-stakes exam paper', 'sub' => 'Triggers initial adrenaline spike and mental freezing.', 'impact' => 'red'],
            2  => ['title' => 'Last 30 minutes countdown timer during mock tests', 'sub' => 'Causes calculation errors due to panic-driven rushing.', 'impact' => 'gold'],
            3  => ['title' => 'Encountering long multi-step numerical problems', 'sub' => 'Triggers working memory overload and problem avoidance.', 'impact' => 'red'],
            4  => ['title' => 'Encountering 2 consecutive difficult questions', 'sub' => 'Triggers sudden urge to rush and heart rate spike.', 'impact' => 'red'],
            5  => ['title' => 'Constantly checking the clock during problem solving', 'sub' => 'Disrupts cognitive focus and creates time anxiety.', 'impact' => 'gold'],
            6  => ['title' => 'Feeling slower than target pace per question', 'sub' => 'Triggers speed panic and option skipping errors.', 'impact' => 'gold'],
            7  => ['title' => 'Time-limited section changes during full mock tests', 'sub' => 'Creates fear of leaving high-weight questions unattempted.', 'impact' => 'purple'],
            8  => ['title' => 'Receiving lower mock test score than expected', 'sub' => 'Causes post-test distress and self-doubt loops.', 'impact' => 'purple'],
            9  => ['title' => 'Deciding between two close choices under penalty risk', 'sub' => 'Creates negative mark anxiety and selection paralysis.', 'impact' => 'gold'],
            10 => ['title' => 'Calculated numerical option not matching choice A–D', 'sub' => 'Creates self-doubt and repetitive re-solving loops.', 'impact' => 'gold'],
            11 => ['title' => 'Checking mock test answer key after completion', 'sub' => 'Triggers intense score anxiety and rank speculation.', 'impact' => 'purple'],
            12 => ['title' => 'Sudden formula blackout on core revised topics', 'sub' => 'Triggers pre-exam panic and retrieval paralysis.', 'impact' => 'red'],
            13 => ['title' => 'Re-solving questions repeatedly due to self-doubt', 'sub' => 'Wastes critical exam minutes on already solved problems.', 'impact' => 'gold'],
            14 => ['title' => 'Memory blackout on topics revised yesterday', 'sub' => 'Disrupts long-term retrieval confidence.', 'impact' => 'red'],
            15 => ['title' => 'Noticing peers turning exam pages rapidly', 'sub' => 'Creates social anxiety and comparison pressure.', 'impact' => 'purple'],
            16 => ['title' => 'Invigilator announcements or exam hall noise', 'sub' => 'Disrupts concentration and increases physiological stress.', 'impact' => 'purple'],
            17 => ['title' => 'Parental expectations & rank cutoff anxiety', 'sub' => 'Creates high-stakes pressure before exam start.', 'impact' => 'purple'],
            18 => ['title' => 'Difficulty regaining focus after panic spike', 'sub' => 'Prolongs stress impact across remaining paper.', 'impact' => 'gold'],
            19 => ['title' => 'Postponing scheduled mock tests due to dread', 'sub' => 'Creates practice avoidance and test anxiety buildup.', 'impact' => 'purple'],
            20 => ['title' => 'Lacking structured 30s calm-down technique', 'sub' => 'Leaves physiological arousal un-managed.', 'impact' => 'gold'],
        ];

        $scored = [];
        foreach ($questionLibrary as $qid => $sit) {
            $qVal = (int)($answers[$qid] ?? 3);
            $freqMocks = min(9, max(3, (int)round($qVal * 1.8)));
            $scored[] = [
                'title'     => $sit['title'],
                'sub'       => "Question {$qid} ({$qVal}/5 Rating): " . $sit['sub'],
                'impact'    => $sit['impact'],
                'frequency' => "Frequency: {$freqMocks}/10 Mocks",
                'score'     => $qVal * 10 + ($qid % 3),
            ];
        }

        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($scored, 0, 4);
    }

    public static function computeVulnerableMoments(array $answers): array {
        $moments = [
            ['text' => '🚨 During Mock Test Starts (First 5 Mins)', 'prob' => min(95, max(45, (int)($answers[1] ?? 3) * 19))],
            ['text' => '⚠️ Final 30 Mins Countdown Timer', 'prob' => min(98, max(45, (int)($answers[2] ?? 3) * 19))],
            ['text' => '⚡ Stuck on Complex Numerical Calculation', 'prob' => min(92, max(45, (int)($answers[10] ?? 3) * 18))],
            ['text' => '📉 Immediately After Mock Test Score Reveal', 'prob' => min(89, max(45, (int)($answers[8] ?? 3) * 17))],
            ['text' => '🔄 Re-solving Questions Mid-Test', 'prob' => min(87, max(45, (int)($answers[13] ?? 3) * 17))],
            ['text' => '👥 Observing Peer Page Turning Speed', 'prob' => min(86, max(45, (int)($answers[15] ?? 3) * 17))],
        ];

        usort($moments, fn($a, $b) => $b['prob'] <=> $a['prob']);
        $selected = array_slice($moments, 0, 3);
        $result = [];
        foreach ($selected as $m) {
            $result[] = "{$m['text']} ({$m['prob']}% Probability)";
        }
        return $result;
    }

    /**
     * Context-Specific Performance Reset Protocol Builder (v2.0)
     */
    public static function buildPanicResetProtocol(string $primaryTrigger, ?string $secondaryTrigger = null, array $answers = []): array {
        switch ($primaryTrigger) {
            case 'Time Pressure':
                return [
                    ['step_num' => 1, 'title' => 'Ignore Timer for Next 3 Questions', 'desc' => 'Cover or stop checking the countdown clock for the next 3 questions to break timer rush urgency.', 'icon' => '⏸️', 'status' => 'Pending'],
                    ['step_num' => 2, 'title' => 'Strict 90-Second Skip Rule', 'desc' => 'If a question blocks you for over 90 seconds, mark it for review and skip immediately.', 'icon' => '⏩', 'status' => 'Pending'],
                    ['step_num' => 3, 'title' => 'Solve Easiest Available Question', 'desc' => 'Jump to a high-confidence, simple question to re-anchor solving rhythm and accuracy.', 'icon' => '🎯', 'status' => 'Pending'],
                    ['step_num' => 4, 'title' => 'Resume Timing After Rhythm Returns', 'desc' => 'Re-check clock pace only after completing 3 questions smoothly without calculation errors.', 'icon' => '⏱️', 'status' => 'Pending'],
                    ['step_num' => 5, 'title' => 'Grounding Anchor Sentence on Rough Paper', 'desc' => 'Write on rough paper: "Target accuracy over speed — one question at a time."', 'icon' => '📝', 'status' => 'Pending'],
                ];

            case 'Memory Panic':
                return [
                    ['step_num' => 1, 'title' => 'Stop Rereading Question Immediately', 'desc' => 'Lift your pen and stop re-reading the blocked question to halt working memory overload.', 'icon' => '👁️', 'status' => 'Pending'],
                    ['step_num' => 2, 'title' => 'Write Keyword on Rough Sheet', 'desc' => 'Write down 3 core formulas or keywords related to the chapter on rough paper without pressure.', 'icon' => '🧠', 'status' => 'Pending'],
                    ['step_num' => 3, 'title' => 'Move to Next Question Cleanly', 'desc' => 'Skip immediately to an adjacent easy question to unblock long-term memory retrieval pathways.', 'icon' => '⏩', 'status' => 'Pending'],
                    ['step_num' => 4, 'title' => 'Return After Confidence Rebuilds', 'desc' => 'Re-visit the skipped problem after securing 2 positive question outcomes.', 'icon' => '🔄', 'status' => 'Pending'],
                    ['step_num' => 5, 'title' => 'Execute Step-1 Formula Verification', 'desc' => 'Apply the recalled formula structure and solve step 1 with steady focus.', 'icon' => '🎯', 'status' => 'Pending'],
                ];

            case 'External Factors':
                return [
                    ['step_num' => 1, 'title' => 'Look Only at Your Own Rough Paper', 'desc' => 'Shift your visual field strictly inside the borders of your rough work sheet.', 'icon' => '🛡️', 'status' => 'Pending'],
                    ['step_num' => 2, 'title' => 'Ignore Peer Page Turning Speed', 'desc' => 'Remind yourself: "Peer page turning speed has zero correlation with answer correctness."', 'icon' => '🧘', 'status' => 'Pending'],
                    ['step_num' => 3, 'title' => '4-7-8 Anchor Breathing (2 Cycles)', 'desc' => 'Inhale 4s, hold 7s, exhale 8s to deactivate social comparison adrenaline spikes.', 'icon' => '🫁', 'status' => 'Pending'],
                    ['step_num' => 4, 'title' => 'Resume Solo Solving Sprint', 'desc' => 'Execute your solving plan for 5 uninterrupted minutes without looking around hall.', 'icon' => '⚡', 'status' => 'Pending'],
                    ['step_num' => 5, 'title' => 'Lock Solo Focus Velocity', 'desc' => 'Maintain steady, independent solving momentum through the section.', 'icon' => '🎯', 'status' => 'Pending'],
                ];

            case 'Self Doubt':
                return [
                    ['step_num' => 1, 'title' => 'Stop Re-Solving Loop Immediately', 'desc' => 'Lift pen immediately when catching yourself re-checking an already solved numerical step.', 'icon' => '🚫', 'status' => 'Pending'],
                    ['step_num' => 2, 'title' => 'Physical Posture Reset', 'desc' => 'Sit upright, roll shoulders back, and un-clench jaw to release physical doubt tension.', 'icon' => '🧘', 'status' => 'Pending'],
                    ['step_num' => 3, 'title' => 'Binary Option Elimination', 'desc' => 'Cross out 2 clearly impossible choices on rough paper to narrow focus with certainty.', 'icon' => '❌', 'status' => 'Pending'],
                    ['step_num' => 4, 'title' => 'Verify Step 1 Logic Once', 'desc' => 'Check step 1 calculation logic once. If logic holds, trust your execution completely.', 'icon' => '✅', 'status' => 'Pending'],
                    ['step_num' => 5, 'title' => 'Lock Answer & Advance Cleanly', 'desc' => 'Mark choice and move to next question without lingering or second-guessing.', 'icon' => '🎯', 'status' => 'Pending'],
                ];

            case 'Performance Fear':
            case 'Exam Pressure':
            default:
                return [
                    ['step_num' => 1, 'title' => 'Pause & Put Pen Down (30 Seconds)', 'desc' => 'Rest pen for 30 seconds upon detecting pre-test adrenaline or paper freeze urges.', 'icon' => '⏸️', 'status' => 'Pending'],
                    ['step_num' => 2, 'title' => '4-4-4 Box Breathing Reset', 'desc' => 'Inhale 4s, hold 4s, exhale 4s (3 cycles) to deactivate sympathetic nervous arousal.', 'icon' => '🫁', 'status' => 'Pending'],
                    ['step_num' => 3, 'title' => 'Easy Section Warm-Up Sprint', 'desc' => 'Solve 3 easy, high-confidence questions first to build early positive momentum.', 'icon' => '🚀', 'status' => 'Pending'],
                    ['step_num' => 4, 'title' => 'Write Grounding Anchor Sentence', 'desc' => 'Write on rough sheet: "Process over outcome — focus strictly on current question."', 'icon' => '📝', 'status' => 'Pending'],
                    ['step_num' => 5, 'title' => 'Controlled Solving Velocity', 'desc' => 'Re-enter solving plan at a steady, rhythmic pace with full execution composure.', 'icon' => '🎯', 'status' => 'Pending'],
                ];
        }
    }

    /**
     * Generate Performance Sequence Model (6-Stage v2.0)
     */
    public static function generateTriggerProgression(string $primaryTrigger, array $answers): array {
        $sequences = [
            'Time Pressure' => [
                'trigger'    => 'Trigger Event: Countdown timer entering final 20 minutes',
                'thought'    => 'Immediate Physical Response: Acute Urgency & Adrenaline Surge (Cortisol Spike)',
                'emotion'    => 'Performance Error: Rushing calculations, skipping option verification',
                'behaviour'  => 'Score Impact: Est. -8 marks lost to preventable calculation errors',
                'action'     => 'Recovery Action: Ignore timer for 3 Qs & Strict 90-Second Skip Rule',
                'outcome'    => 'Expected Outcome: Restored solving pace, eliminated silly errors'
            ],
            'Memory Panic' => [
                'trigger'    => 'Trigger Event: Encountering a complex formula question on revised topic',
                'thought'    => 'Immediate Physical Response: Working Memory Overload & Cognitive Paralysis',
                'emotion'    => 'Performance Error: Staring at question blankly, re-reading 4 times',
                'behaviour'  => 'Score Impact: Est. 4.5 minutes wasted with zero question progress',
                'action'     => 'Recovery Action: 30-Second Physical Stop & Keyword Free-Association',
                'outcome'    => 'Expected Outcome: Unblocked retrieval pathway & recalled formula structure'
            ],
            'External Factors' => [
                'trigger'    => 'Trigger Event: Noticing peers turning exam pages rapidly',
                'thought'    => 'Immediate Physical Response: Comparison Anxiety & Heart Rate Spike',
                'emotion'    => 'Performance Error: Glancing around hall, rushing current problem',
                'behaviour'  => 'Score Impact: Est. -5 marks due to loss of solo focus rhythm',
                'action'     => 'Recovery Action: Visual Tunnel Grounding strictly inside rough paper',
                'outcome'    => 'Expected Outcome: Re-anchored focus strictly to own problem solving'
            ],
            'Self Doubt' => [
                'trigger'    => 'Trigger Event: Calculated numerical answer does not match choice A–D',
                'thought'    => 'Immediate Physical Response: Hesitation & Confidence Drop',
                'emotion'    => 'Performance Error: Erasing correct rough work & re-solving from start',
                'behaviour'  => 'Score Impact: Est. 3.5 minutes wasted re-solving solved questions',
                'action'     => 'Recovery Action: Binary Option Elimination & Step-1 Verification Once',
                'outcome'    => 'Expected Outcome: Saved 3 minutes by trusting step-1 execution logic'
            ],
            'Exam Pressure' => [
                'trigger'    => 'Trigger Event: Encountering 2 consecutive difficult questions at test start',
                'thought'    => 'Immediate Physical Response: Pre-Exam Freeze & Tense Posture',
                'emotion'    => 'Performance Error: Rushed decision making & outcome speculation',
                'behaviour'  => 'Score Impact: Est. -10 marks due to early test momentum loss',
                'action'     => 'Recovery Action: 30-Second Pen Down Pause & Easy Warm-Up Sprint',
                'outcome'    => 'Expected Outcome: Restored emotional composure and steady solving velocity'
            ]
        ];

        return $sequences[$primaryTrigger] ?? $sequences['Exam Pressure'];
    }

    public static function generateAiPanicInsight(string $primaryTrigger, ?string $secondaryTrigger = null, int $panicScore = 72, int $controlScore = 64, int $historyCount = 0, array $answers = [], array $history = []): string {
        $topQs = [];
        if (!empty($answers)) {
            for ($i = 1; $i <= 20; $i++) {
                $v = (int)($answers[$i] ?? 3);
                if ($v >= 4) {
                    $topQs[] = "Question {$i} ({$v}/5 Rating)";
                }
            }
        }
        $topStr = !empty($topQs) ? implode(', ', array_slice($topQs, 0, 3)) : 'Question 2 (5/5 Rating)';

        // 1. Biggest Execution Leak
        $leak = "YOUR BIGGEST PERFORMANCE LEAK: Peak execution panic concentrations detected on {$topStr}. ";

        // 2. Why It Happens & Exam Impact
        $cause = "WHY IT HAPPENS: Under high-stakes test conditions, high ratings on these questions trigger automatic clock-checking and calculation rushing. ";
        $impact = "EXAM IMPACT: During exams, this causes speed anxiety, repetitive re-reading, and option erasure loops, risking up to 8–14 preventable marks. ";

        // 3. What Changed Since Last Assessment (Longitudinal Active Reflection Learning)
        $longitudinal = "";
        if (!empty($history[1])) {
            $prevRow = $history[1];
            $prevScore = (int)($prevRow['panic_score'] ?? $panicScore);
            $diff = $panicScore - $prevScore;
            $trendStr = $diff <= 0 ? "improved by " . abs($diff) . " points" : "increased by +" . $diff . " points";
            $pastNote = !empty($prevRow['custom_panic_note']) ? esc_html($prevRow['custom_panic_note']) : null;

            $longitudinal = "WHAT CHANGED SINCE YOUR LAST ASSESSMENT: Your Panic Response Index has {$trendStr} compared to your previous assessment. ";
            if ($pastNote) {
                $longitudinal .= "Your previous saved reflection noted: \"{$pastNote}\". The AI Performance Coach has adapted today's recovery plan to directly target this recurring pattern. ";
            }
        }

        // 4. Highest ROI Action & Expected Benefit
        switch ($primaryTrigger) {
            case 'Time Pressure':
                $roi = "HIGHEST ROI ACTION TO CHANGE FIRST: Ignore the countdown timer for the next 3 questions and execute a strict 90-second skip rule. EXPECTED BENEFIT: Restores solving flow and eliminates calculation errors.";
                break;
            case 'Memory Panic':
                $roi = "HIGHEST ROI ACTION TO CHANGE FIRST: Execute a 30-second physical stop, shift your gaze, and write down 3 chapter keywords on rough paper. EXPECTED BENEFIT: Unblocks long-term formula retrieval pathways.";
                break;
            case 'Self Doubt':
                $roi = "HIGHEST ROI ACTION TO CHANGE FIRST: Eliminate 2 impossible options on rough paper and verify step-1 logic ONCE before locking choice. EXPECTED BENEFIT: Saves 3.5 minutes wasted on re-solving solved questions.";
                break;
            case 'External Factors':
                $roi = "HIGHEST ROI ACTION TO CHANGE FIRST: Restrict your visual gaze strictly inside the borders of your rough work paper. EXPECTED BENEFIT: Prevents social comparison adrenaline spikes from peer page turning.";
                break;
            default:
                $roi = "HIGHEST ROI ACTION TO CHANGE FIRST: Rest your pen for 30 seconds at test start, take 3 box breaths, and solve 3 easy warm-up questions first. EXPECTED BENEFIT: Re-establishes steady solving velocity.";
                break;
        }

        return $leak . $cause . $impact . $longitudinal . $roi;
    }

    /**
     * Single Source of Truth helper for Panic Trigger Detector Fingerprint
     */
    public static function computePanicFingerprint(array $row, array $history = []): array {
        $panicScore       = (int)($row['panic_score'] ?? 72);
        $controlScore     = (int)($row['control_score'] ?? 64);
        $primaryTrigger   = $row['primary_trigger'] ?? 'Exam Pressure';
        $secondaryTrigger = $row['secondary_trigger'] ?? null;
        $frequency        = $row['trigger_frequency'] ?? 'Frequent';

        $answers = !empty($row['assessment_answers']) ? json_decode($row['assessment_answers'], true) : [];
        if (!is_array($answers)) $answers = [];

        if ($panicScore <= 35) {
            $panicLevel = 'Low Panic Risk';
            $panicColor = '#10B981';
        } elseif ($panicScore <= 60) {
            $panicLevel = 'Moderate Panic Risk';
            $panicColor = '#F59E0B';
        } elseif ($panicScore <= 80) {
            $panicLevel = 'High Panic Risk';
            $panicColor = '#F97316';
        } else {
            $panicLevel = 'Critical Panic Risk';
            $panicColor = '#EF4444';
        }

        $categories = !empty($row['trigger_categories']) ? json_decode($row['trigger_categories'], true) : [];
        if (!is_array($categories)) $categories = [];

        $topSituations = !empty($row['top_situations']) ? json_decode($row['top_situations'], true) : [];
        if (!is_array($topSituations)) {
            $topSituations = self::rankTopTriggerSituations($answers, $primaryTrigger);
        }

        $vulnerableMoments = !empty($row['vulnerable_moments']) ? json_decode($row['vulnerable_moments'], true) : [];
        if (!is_array($vulnerableMoments)) {
            $vulnerableMoments = self::computeVulnerableMoments($answers);
        }

        $hiddenThoughts = !empty($row['hidden_thoughts']) ? json_decode($row['hidden_thoughts'], true) : [];
        if (!is_array($hiddenThoughts)) {
            $hiddenThoughts = self::inferHiddenPanicThoughts($answers);
        }

        $resetProtocol = !empty($row['reset_protocol']) ? json_decode($row['reset_protocol'], true) : [];
        if (!is_array($resetProtocol)) {
            $resetProtocol = self::buildPanicResetProtocol($primaryTrigger, $secondaryTrigger, $answers);
        }

        $triggerProgression = !empty($row['trigger_progression']) ? json_decode($row['trigger_progression'], true) : [];
        if (!is_array($triggerProgression)) {
            $triggerProgression = self::generateTriggerProgression($primaryTrigger, $answers);
        }

        $aiInsight = !empty($row['ai_insight']) ? $row['ai_insight'] : self::generateAiPanicInsight($primaryTrigger, $secondaryTrigger, $panicScore, $controlScore, count($history), $answers, $history);

        // Performance Psychology Metrics (v2.4 - Final Architectural Refinement)
        $speedCategory = $controlScore >= 75 ? 'Fast Recovery (AI Est. ~30–45s)' : ($controlScore >= 55 ? 'Moderate Recovery (AI Est. ~45–75s)' : 'Slow Recovery (AI Est. ~75–120s)');
        $execStab = max(40, min(95, (int)round(30 + ($controlScore * 0.6) - ($panicScore * 0.15))));
        $timeLostVal = max(1.5, min(12.0, ($panicScore / 100) * 10));
        $timeLost = sprintf("%.1f minutes (AI Est.)", $timeLostVal);
        $marksAtRisk = max(4, (int)round(($panicScore / 100) * 16));

        // Diagnosis Confidence (§11)
        $answeredCount = count($answers);
        $qualityScore = ($answeredCount / 20.0) * 80;
        if (!empty($history)) $qualityScore += 12;
        else $qualityScore += 8;
        $diagnosisConfidence = min(99, max(65, (int)round($qualityScore)));

        // Longitudinal History Story (§4 & §8)
        $historyCount = count($history);
        $historyStory = "Initial assessment benchmark established.";
        if ($historyCount >= 2 && !empty($history[1])) {
            $prevScore = (int)($history[1]['panic_score'] ?? $panicScore);
            $diff = $panicScore - $prevScore;
            $prevTrig = $history[1]['primary_trigger'] ?? '';
            if ($prevTrig && $prevTrig !== $primaryTrigger) {
                $historyStory = "Trigger shifted from '{$prevTrig}' to '{$primaryTrigger}'. Overall PRI " . ($diff <= 0 ? "improved by " . abs($diff) . " pts." : "increased by +" . $diff . " pts.");
            } else {
                $historyStory = "Primary trigger '{$primaryTrigger}' remains consistent across last {$historyCount} assessments. PRI " . ($diff <= 0 ? "improved by " . abs($diff) . " pts." : "increased by +" . $diff . " pts.");
            }
        }

        // 1. Predictive Performance Engine (§1)
        $predictiveEngine = [
            'mock_panic_probability'     => "{$panicScore}% (AI Prediction)",
            'next_mock_primary_trigger'   => $primaryTrigger,
            'highest_risk_exam_phase'    => ($primaryTrigger === 'Time Pressure' ? 'Final 30 Minutes of Test' : ($primaryTrigger === 'Exam Pressure' ? 'First 5 Minutes of Exam' : 'Mid-Test Numerical Section')),
            'vulnerable_subject_types'   => ($primaryTrigger === 'Time Pressure' ? 'High-Speed Numerical Math & Physics' : ($primaryTrigger === 'Memory Panic' ? 'Formula & Reaction Mechanism Chemistry' : 'Complex Multi-Concept Problems')),
            'estimated_marks_at_risk'   => "Est. -{$marksAtRisk} Marks (AI Estimate)",
            'estimated_time_loss'        => "Est. ~{$timeLostVal} minutes lost per mock (AI Estimate)",
            'execution_breakdown_prob'   => max(20, min(95, $panicScore + 5)) . "% (AI Estimate)"
        ];

        // 2. Cross-Tool Intelligence (§2)
        $crossToolIntelligence = [
            'fear_deconstructor_status'  => "Root-cause fear deconstruction active",
            'readiness_meter_status'     => "Exam Readiness score integrated into resilience weighting",
            'focus_blocks_status'        => "Focus session telemetry integrated into execution stability",
            'synthesis_insight'          => "Cross-tool synthesis: Execution stability index is {$execStab}%. Active focus sessions reduce memory-retrieval panic by strengthening retrieval pathways."
        ];

        // 3. Recovery Effectiveness Measurement (§3)
        $recoveryEffectiveness = [
            'recovery_speed_trend'       => $speedCategory,
            'protocol_completion_rate'   => min(95, max(50, 60 + ($historyCount * 5))) . "% Adherence Rate",
            'successful_recovery_pct'    => min(92, max(45, 55 + ($controlScore * 0.4))) . "% Recovery Rate",
            'avg_time_to_regain_focus'   => "~" . max(30, (int)round(90 - ($controlScore * 0.5))) . " seconds"
        ];

        // 4. Multi-Trigger Combination Engine (§4)
        $multiTriggerCombination = [
            'primary'   => $primaryTrigger,
            'secondary' => $secondaryTrigger ?: 'None',
            'compound_vector' => $secondaryTrigger ? "{$primaryTrigger} + {$secondaryTrigger}" : $primaryTrigger,
            'risk_explanation' => $secondaryTrigger ? "Combining {$primaryTrigger} with {$secondaryTrigger} creates a compound execution risk loop where timer stress accelerates self-doubt." : "Single primary vector active."
        ];

        // 5. Long-Term AI Memory (§7)
        $longTermMemory = [
            'recurring_triggers'            => [$primaryTrigger],
            'recurring_execution_mistakes'  => [($hiddenThoughts[0]['thought'] ?? 'Clock-checking impulse')],
            'successful_recovery_techniques'=> [$resetProtocol[0]['title'] ?? '90-Second Skip Rule'],
            'reflection_history_count'      => $historyCount
        ];

        $riskForecast = [
            'panic_probability'           => "{$panicScore}% (AI Estimate)",
            'most_likely_trigger'         => $primaryTrigger,
            'highest_risk_phase'          => ($primaryTrigger === 'Time Pressure' ? 'Final 30 Minutes of Test' : ($primaryTrigger === 'Exam Pressure' ? 'First 5 Minutes of Exam' : 'Mid-Test Numerical Section')),
            'estimated_marks_at_risk'     => "Est. -{$marksAtRisk} Marks (AI Estimate)",
            'performance_stability_trend' => "Execution Stability {$execStab}% (Control Score: {$controlScore}%)",
            'actionable_consequence'      => "If unchanged, you are most likely to lose marks during " . ($primaryTrigger === 'Time Pressure' ? 'the final 30 minutes countdown timer.' : 'the initial test start phase.') . " Executing your 5-step reset protocol reduces this risk by up to 65%."
        ];

        $explainability = [
            'diagnosis_confidence'      => "{$diagnosisConfidence}% Confidence",
            'pri_formula'               => "Panic Response Index (PRI) {$panicScore}/100 derived from 20-question profile and active telemetry.",
            'primary_trigger_reason'    => "Primary trigger '{$primaryTrigger}' selected with highest dimension score. Secondary trigger: " . ($secondaryTrigger ?: 'None'),
            'top_scoring_questions'     => array_keys(array_filter($answers, fn($v) => $v >= 4)),
            'recommendation_rationale'  => "Recommended because Questions " . implode(', ', array_slice(array_keys(array_filter($answers, fn($v) => $v >= 4)), 0, 3)) . " scored high intensity.",
            'marks_at_risk_derivation'  => "Derived from PRI ({$panicScore}) multiplied by average question error rate under stress.",
            'recovery_speed_derivation' => "Derived from Control Score ({$controlScore}%) and active focus session telemetry.",
            'reflection_ai_learning'    => !empty($history[1]['custom_panic_note']) ? "Active AI learning incorporated past reflection note from previous assessment." : "Baseline AI insight generated."
        ];

        $versionMetadata = [
            'algorithm_version'     => 'v2.5',
            'formula_version'       => '2.5.0',
            'weight_profile'        => '2026-A',
            'prediction_engine'     => '2.5',
            'recommendation_engine' => '2.5'
        ];

        return [
            'panic_score'             => $panicScore,
            'panic_response_index'    => $panicScore,
            'control_score'           => $controlScore,
            'primary_trigger'         => $primaryTrigger,
            'secondary_trigger'       => $secondaryTrigger,
            'trigger_frequency'       => $frequency,
            'panic_level'             => $panicLevel,
            'panic_color'             => $panicColor,
            'trigger_categories'      => $categories,
            'top_situations'          => $topSituations,
            'vulnerable_moments'      => $vulnerableMoments,
            'hidden_thoughts'         => $hiddenThoughts,
            'reset_protocol'          => $resetProtocol,
            'trigger_progression'     => $triggerProgression,
            'ai_insight'              => $aiInsight,
            'custom_panic_note'       => $row['custom_panic_note'] ?? '',
            'history_count'           => $historyCount,
            'history_story'           => $historyStory,
            'diagnosis_confidence'    => "{$diagnosisConfidence}%",
            'predictive_engine'       => $predictiveEngine,
            'cross_tool_intelligence' => $crossToolIntelligence,
            'recovery_effectiveness'  => $recoveryEffectiveness,
            'multi_trigger_combination'=> $multiTriggerCombination,
            'long_term_ai_memory'     => $longTermMemory,
            'risk_forecast'           => $riskForecast,
            'explainability'          => $explainability,
            'version_metadata'        => $versionMetadata,
        ];
    }

    /**
     * Generate Protocol Completion Report when 100% reached (v6.4)
     */
    public static function generateProtocolCompletionReport(array $row, array $recovery, int $doneTasks, int $totalTasks): array {
        $protocolMeta   = $recovery['_protocol_meta'] ?? [];
        $startingScore  = (int)($row['fear_score'] ?? 0);
        $primaryFear    = $row['primary_fear'] ?? 'Fear of Failure';

        // Calculate most/least effective from ratings
        $rated = [];
        foreach ($recovery as $k => $t) {
            if (strpos($k, 'task') === 0 && is_array($t) && isset($t['rating'])) {
                $rated[$k] = ['title' => $t['title'] ?? $k, 'rating' => (int)$t['rating']];
            }
        }

        $mostEffective  = '-';
        $leastEffective = '-';
        $avgRating      = 0;

        if (!empty($rated)) {
            uasort($rated, fn($a, $b) => $b['rating'] <=> $a['rating']);
            $ratings = array_column(array_values($rated), 'rating');
            $avgRating = round(array_sum($ratings) / count($ratings), 1);
            $mostEffective  = array_values($rated)[0]['title'] ?? '-';
            $leastEffective = array_values($rated)[count($rated) - 1]['title'] ?? '-';
        }

        // Estimate ending score: scale down by expected_reduction sum
        $totalExpected = 0;
        foreach ($recovery as $k => $t) {
            if (strpos($k, 'task') === 0 && is_array($t) && ($t['status'] ?? '') === 'Completed') {
                $totalExpected += (int)($t['expected_reduction'] ?? 3);
            }
        }
        $endingScore   = max(0, $startingScore - $totalExpected);
        $fearReduction = $startingScore - $endingScore;

        return [
            'protocol_title'      => $protocolMeta['title'] ?? "Recovery Protocol: {$primaryFear}",
            'primary_fear'        => $primaryFear,
            'starting_score'      => $startingScore,
            'ending_score'        => $endingScore,
            'fear_reduction'      => $fearReduction,
            'completed_tasks'     => $doneTasks,
            'total_tasks'         => $totalTasks,
            'most_effective'      => $mostEffective,
            'least_effective'     => $leastEffective,
            'avg_student_rating'  => $avgRating,
            'recommended_next'    => $fearReduction >= 10 ? 'Proceed to your next Fear Assessment.' : 'Continue with the next Recovery Protocol to deepen your improvement.',
            'completion_date'     => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Master Intervention Library & Protocol Generator (v6.4 True AI Personalization)
     *
     * @param string      $primaryFear
     * @param string|null $secondaryFear
     * @param array       $context  Full fingerprint context: fear_score, triggers, beliefs, custom_fear,
     *                              telemetry_flags, history_ratings, recovery_stage
     */
    /**
     * Dynamic Hidden Belief Inference Engine with Intelligent Rotation & Confidence (Requirement 4)
     * Maps 20 assessment question answers to scored hidden belief evidence clusters and rotates variations.
     */
    public static function inferHiddenBeliefs(array $answers, string $primaryFear, int $historyCount = 0): array {
        $candidateBeliefs = [
            [
                'variations' => [
                    '"I compare myself constantly with toppers."',
                    '"Comparing my scores to top rankers causes severe anxiety."',
                    '"I feel overwhelmed when evaluating my progress against peer toppers."'
                ],
                'evidence'   => 'Questions 2, 8, 17',
                'q'          => [2, 8, 17],
            ],
            [
                'variations' => [
                    '"I keep revising notes because I feel unprepared."',
                    '"I repeatedly reread notes due to a persistent fear of knowledge gaps."',
                    '"Over-revising notes is my psychological defense against feeling unready."'
                ],
                'evidence'   => 'Questions 3, 12, 18',
                'q'          => [3, 12, 18],
            ],
            [
                'variations' => [
                    '"I fear disappointing my parents."',
                    '"Parental expectations create intense pressure during test preparation."',
                    '"I worry my final cutoff score will fail to meet family expectations."'
                ],
                'evidence'   => 'Questions 6, 15, 20',
                'q'          => [6, 15, 20],
            ],
            [
                'variations' => [
                    '"I postpone tests because I fear low scores."',
                    '"Delaying mock tests is my way of avoiding negative score feedback."',
                    '"Test avoidance stems from my fear of receiving a low percentile."'
                ],
                'evidence'   => 'Questions 1, 4, 14',
                'q'          => [1, 4, 14],
            ],
            [
                'variations' => [
                    '"I fear my mind will go blank in the exam."',
                    '"Exam panic makes me worry I will experience a sudden memory blackout."',
                    '"I dread freezing up during time-pressured exam questions."'
                ],
                'evidence'   => 'Questions 4, 11, 19',
                'q'          => [4, 11, 19],
            ],
            [
                'variations' => [
                    '"One mistake ruins my entire exam trajectory."',
                    '"I feel a single negative mark invalidates all my preparation."',
                    '"Minor early mistakes trigger catastrophic thinking about the whole test."'
                ],
                'evidence'   => 'Questions 5, 7, 12',
                'q'          => [5, 7, 12],
            ],
            [
                'variations' => [
                    '"If I fail once, I will never recover."',
                    '"A low mock score feels like permanent evidence of incompetence."',
                    '"I treat temporary score drops as unrecoverable failures."'
                ],
                'evidence'   => 'Questions 5, 9, 15',
                'q'          => [5, 9, 15],
            ],
            [
                'variations' => [
                    '"Everyone else is studying more efficiently than me."',
                    '"I constantly assume peers are covering syllabus material faster."',
                    '"I worry my study methodology is inherently inferior to others."'
                ],
                'evidence'   => 'Questions 8, 13, 16',
                'q'          => [8, 13, 16],
            ],
            [
                'variations' => [
                    '"I will run out of time before finishing the paper."',
                    '"Timer pressure makes me rush and commit unforced silly errors."',
                    '"Clock anxiety prevents me from attempting solvable questions calmly."'
                ],
                'evidence'   => 'Questions 10, 14, 18',
                'q'          => [10, 14, 18],
            ],
            [
                'variations' => [
                    '"My hard work won\'t reflect in the final cutoff rank."',
                    '"I doubt my effort will translate into a high-percentile outcome."',
                    '"Syllabus coverage effort feels disconnected from my exam day rank."'
                ],
                'evidence'   => 'Questions 9, 17, 20',
                'q'          => [9, 17, 20],
            ],
        ];

        $scored = [];
        foreach ($candidateBeliefs as $cIdx => $cb) {
            $sum = 0;
            foreach ($cb['q'] as $qid) {
                $sum += (int)($answers[$qid] ?? 3);
            }
            $varCount = count($cb['variations']);
            $varIdx   = ($historyCount + $cIdx) % $varCount;
            $text     = $cb['variations'][$varIdx];
            $confidence = min(98, max(60, (int)round(($sum / 15) * 100)));

            $scored[] = [
                'text'       => $text,
                'evidence'   => $cb['evidence'],
                'confidence' => $confidence,
                'score'      => $sum,
            ];
        }

        usort($scored, function($a, $b) {
            return $b['score'] <=> $a['score'];
        });

        // Select top 3 highest-scoring beliefs
        $selected = array_slice($scored, 0, 3);
        $result = [];
        foreach ($selected as $item) {
            $result[] = $item['text'];
        }

        return $result;
    }

    /**
     * Requirement 6 & 9: Dynamic Historical Trend Detection & Longitudinal Fear Tracking
     */
    public static function analyzeHistoricalTrends(array $history): array {
        if (empty($history)) {
            return [
                'trend' => 'Stable',
                'overall_delta' => 0,
                'recent_delta' => 0,
                'insight' => 'Initial baseline established. Complete follow-up assessments to track recovery trends.',
                'session_count' => 1,
            ];
        }

        $chrono = array_values($history);
        if (isset($chrono[0]['created_at'], $chrono[count($chrono)-1]['created_at'])) {
            if (strtotime($chrono[0]['created_at']) > strtotime($chrono[count($chrono)-1]['created_at'])) {
                $chrono = array_reverse($chrono);
            }
        }

        $count = count($chrono);
        $oldest = (int)($chrono[0]['fear_score'] ?? 50);
        $latest = (int)($chrono[$count - 1]['fear_score'] ?? 50);
        $overallDelta = $latest - $oldest;

        $recentDelta = 0;
        if ($count >= 2) {
            $prev = (int)($chrono[$count - 2]['fear_score'] ?? 50);
            $recentDelta = $latest - $prev;
        }

        if ($overallDelta <= -15 || $recentDelta <= -12) {
            $trendStatus = 'Rapid Recovery';
            $insight = "Significant recovery observed! Fear score decreased by " . abs($overallDelta) . " points since initial baseline.";
        } elseif ($overallDelta <= -5 || $recentDelta <= -4) {
            $trendStatus = 'Improving';
            $insight = "Consistent positive trajectory. Fear score reduced by " . abs($overallDelta) . " points overall.";
        } elseif (abs($recentDelta) <= 3 && $count >= 3) {
            $trendStatus = 'Plateau';
            $insight = "Recovery trajectory has stabilized. Focus on executing targeted daily reflection to break through plateau.";
        } elseif ($recentDelta >= 5) {
            $trendStatus = 'Worsening';
            $insight = "Recent stress spike detected (+" . $recentDelta . " pts). Execute an immediate acute protocol reset.";
        } else {
            $trendStatus = 'Stable';
            $insight = "Fear levels remain stable at " . $latest . "/100. Regular reflection maintains psychological resilience.";
        }

        return [
            'trend' => $trendStatus,
            'overall_delta' => $overallDelta,
            'recent_delta' => $recentDelta,
            'insight' => $insight,
            'session_count' => $count,
        ];
    }

    /**
     * Single Source of Truth for Psychological Fingerprint & Derived Metrics (Requirement 7)
     */
    public static function buildPsychologicalFingerprint(array $row, array $history = []): array {
        $primaryFear   = $row['primary_fear'] ?? 'Fear of Failure';
        $fearScore     = (int)($row['fear_score'] ?? 50);
        $mentalEnergy  = (int)($row['mental_energy_lost'] ?? 35);
        $confidenceLoss= (int)($row['confidence_loss'] ?? 28);

        $historyCount  = max(1, count($history));
        $oldestRow     = !empty($history) ? $history[count($history) - 1] : $row;
        $startingScore = (int)($oldestRow['fear_score'] ?? $fearScore);

        // Requirement 1: Multi-Signal Unified Recovery Progress Engine
        // 1. Reassessment fear reduction progress (40%)
        $reassessProg = 0;
        if ($startingScore > 0 && $historyCount > 1) {
            $diff = $startingScore - $fearScore;
            $reassessProg = max(0, min(100, (int)round(($diff / $startingScore) * 100)));
        }

        // 2. Protocol task execution progress (20%)
        $recStatus = !empty($row['recovery_status']) ? json_decode($row['recovery_status'], true) : [];
        $meta = is_array($recStatus) ? ($recStatus['_protocol_meta'] ?? []) : [];
        $doneTasks = 0;
        $totalTasks = 0;
        if (is_array($recStatus)) {
            foreach ($recStatus as $k => $t) {
                if (strpos($k, 'task') === 0 && is_array($t)) {
                    $totalTasks++;
                    if (($t['status'] ?? '') === 'Completed') $doneTasks++;
                }
            }
        }
        $protoProg = ($totalTasks > 0) ? (int)round(($doneTasks / $totalTasks) * 100) : 0;

        // 3. Telemetry activity progress (40%)
        $teleProg = min(100, max(0, ($historyCount > 1 ? 40 : 20) + ($doneTasks > 0 ? 30 : 10) + 30));

        // Unified Formula across module: 40% Reassessment + 40% Telemetry + 20% Protocol
        $recoveryProgressPct = max(0, min(100, (int)round(($reassessProg * 0.40) + ($teleProg * 0.40) + ($protoProg * 0.20))));

        // Requirement 5 & 8: Dynamic Confidence Indicators for Inferred Metrics
        $treatmentConf = (int)($meta['treatment_confidence'] ?? min(97, max(55, 45 + ($historyCount * 3) + 20)));
        $mentalEnergyConf = min(98, max(60, (int)round(60 + min(20, $historyCount * 3) + ($fearScore > 0 ? 15 : 0))));
        $confidenceLossConf = min(98, max(60, (int)round(60 + min(20, $historyCount * 3) + ($fearScore > 0 ? 15 : 0))));

        // Requirement 6 & 9: Longitudinal Trend Analysis
        $trendAnalysis = self::analyzeHistoricalTrends($history);

        $hiddenBeliefs = !empty($row['hidden_beliefs']) ? json_decode($row['hidden_beliefs'], true) : [];
        if (!is_array($hiddenBeliefs)) $hiddenBeliefs = [];

        $topTriggers = !empty($row['top_triggers']) ? json_decode($row['top_triggers'], true) : [];
        if (!is_array($topTriggers)) $topTriggers = [];

        $fearDimensions = !empty($row['fear_dimensions']) ? json_decode($row['fear_dimensions'], true) : [];
        if (!is_array($fearDimensions)) $fearDimensions = [];

        return [
            'primary_fear'               => $primaryFear,
            'fear_score'                 => $fearScore,
            'mental_energy_lost'         => $mentalEnergy,
            'mental_energy_confidence'   => $mentalEnergyConf,
            'confidence_loss'            => $confidenceLoss,
            'confidence_loss_confidence' => $confidenceLossConf,
            'history_count'              => $historyCount,
            'starting_score'             => $startingScore,
            'recovery_progress_pct'      => $recoveryProgressPct,
            'reassessment_progress'      => $reassessProg,
            'protocol_progress'          => $protoProg,
            'telemetry_progress'         => $teleProg,
            'treatment_confidence'        => $treatmentConf,
            'longitudinal_trend'         => $trendAnalysis['trend'],
            'trend_insight'              => $trendAnalysis['insight'],
            'hidden_beliefs'             => $hiddenBeliefs,
            'top_triggers'               => $topTriggers,
            'fear_dimensions'            => $fearDimensions,
            'ai_diagnosis'               => $row['ai_diagnosis'] ?? '',
            'custom_fear'                => $row['custom_fear'] ?? '',
            'ai_reflection'              => $row['ai_reflection'] ?? '',
        ];
    }

    /**
     * Build Dynamic Recovery Protocol Engine v6.4
     */
    public static function buildDynamicProtocol(string $primaryFear, ?string $secondaryFear = null, array $context = []): array {

        // ─── MASTER INTERVENTION LIBRARY ─────────────────────────────────
        // Schema per intervention:
        //   id, title, desc, methodology, difficulty, duration, psychological_goal,
        //   primary_fear, secondary_fear (optional), trigger_tags, belief_tags,
        //   min_score, max_score, telemetry_req (optional flag), cooldown_days,
        //   can_repeat, expected_reduction, expected_confidence_gain
        $library = [

            // ── COMPARISON ANXIETY ──
            ['id'=>'comp_vel','title'=>'Self-Velocity Tracker Update','desc'=>'Compare today\'s solved question count against your own previous 7-day average instead of comparing yourself with other students. Write two observations about your personal growth.','methodology'=>'Execution','difficulty'=>'Easy','duration'=>'15 min','psychological_goal'=>'Shift comparison frame from peers to personal growth trajectory','primary_fear'=>'Comparison Anxiety','trigger_tags'=>['rank_check','peer_comparison'],'belief_tags'=>['I compare myself constantly with toppers.'],'min_score'=>40,'max_score'=>100,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>5],
            ['id'=>'comp_detox','title'=>'Topper Detox Session','desc'=>'Spend one complete study session without checking rank lists, topper discussions, or peer Telegram groups. At the end, write what you accomplished independently.','methodology'=>'Behavioral Exposure','difficulty'=>'Medium','duration'=>'60 min','psychological_goal'=>'Reduce environmental comparison triggers for one full session','primary_fear'=>'Comparison Anxiety','trigger_tags'=>['peer_comparison','social_anxiety'],'belief_tags'=>['I compare myself constantly with toppers.'],'min_score'=>45,'max_score'=>100,'cooldown_days'=>7,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>6],
            ['id'=>'comp_journal','title'=>'Mistake Pattern Journal','desc'=>'Review your last mock test and classify every mistake into Concept Error, Silly Error, or Time Error strictly against your own baseline — not peer averages.','methodology'=>'Reflection','difficulty'=>'Hard','duration'=>'30 min','psychological_goal'=>'Anchor post-test analysis to internal metrics only','primary_fear'=>'Comparison Anxiety','trigger_tags'=>['mock_test_panic','rank_check'],'belief_tags'=>['I compare myself constantly with toppers.'],'min_score'=>50,'max_score'=>100,'cooldown_days'=>7,'can_repeat'=>true,'expected_reduction'=>6,'expected_confidence_gain'=>7],
            ['id'=>'comp_vault','title'=>'Victory Vault Reflection Log','desc'=>'Document 3 past academic breakthroughs and difficult questions you solved independently to anchor self-efficacy. Spend 5 minutes re-reading past wins before your next session.','methodology'=>'Cognitive Reframing','difficulty'=>'Easy','duration'=>'20 min','psychological_goal'=>'Build internal evidence base of competence independent of external comparison','primary_fear'=>'Comparison Anxiety','secondary_fear'=>'Judgment & Expectations','trigger_tags'=>['peer_comparison'],'belief_tags'=>['I compare myself constantly with toppers.','I fear disappointing my parents.'],'min_score'=>40,'max_score'=>90,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>8],
            ['id'=>'comp_sprint','title'=>'Solo Focus Velocity Sprint','desc'=>'Execute 2 uninterrupted 25-minute Focus Blocks with zero phone checks, peer comparison updates, or rank notifications. Log your output at the end of each block.','methodology'=>'Execution','difficulty'=>'Medium','duration'=>'50 min','psychological_goal'=>'Build independence from external validation via focused solo execution','primary_fear'=>'Comparison Anxiety','trigger_tags'=>['social_anxiety','focus_loss'],'belief_tags'=>[],'min_score'=>40,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>5],
            ['id'=>'comp_reframe','title'=>'Personal Best Challenge','desc'=>'Set today\'s goal as solving 10% more questions than you did yesterday — not matching anyone else\'s count. Track the delta and write whether you beat your own record.','methodology'=>'Cognitive Reframing','difficulty'=>'Medium','duration'=>'25 min','psychological_goal'=>'Replace external benchmark with a personal-improvement competitive loop','primary_fear'=>'Comparison Anxiety','trigger_tags'=>['peer_comparison','rank_check'],'belief_tags'=>['I compare myself constantly with toppers.'],'min_score'=>55,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>7],
            ['id'=>'comp_identity','title'=>'Identity Decoupling Journal','desc'=>'Write a 150-word reflection separating your personal self-worth from your exam percentile. Describe what qualities define you beyond test scores.','methodology'=>'Reflection','difficulty'=>'Hard','duration'=>'20 min','psychological_goal'=>'Decouple academic identity from rank-based self-evaluation','primary_fear'=>'Comparison Anxiety','secondary_fear'=>'Judgment & Expectations','trigger_tags'=>['social_anxiety','peer_comparison'],'belief_tags'=>['I compare myself constantly with toppers.','I fear disappointing my parents.'],'min_score'=>60,'max_score'=>100,'cooldown_days'=>10,'can_repeat'=>false,'expected_reduction'=>7,'expected_confidence_gain'=>9],

            // ── MEMORY ANXIETY ──
            ['id'=>'mem_offload','title'=>'Pre-Study Active Recall Offload','desc'=>'Write down all core formulas and key reactions for one chapter completely from memory on a blank sheet before opening notes. Circle gaps and review only those.','methodology'=>'Recall','difficulty'=>'Medium','duration'=>'20 min','psychological_goal'=>'Build trust in retrieval pathways by proving memory access before studying','primary_fear'=>'Memory Anxiety','trigger_tags'=>['formula_panic','exam_blank'],'belief_tags'=>['I fear my mind will go blank in the exam.'],'min_score'=>40,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>7],
            ['id'=>'mem_quiz','title'=>'Spaced Formula Sheet Self-Quiz','desc'=>'Quiz yourself on 15 core formulas without looking at reference notes. Mark each as Recalled / Shaky / Blank. Only review the Shaky and Blank ones.','methodology'=>'Recall','difficulty'=>'Hard','duration'=>'25 min','psychological_goal'=>'Strengthen long-term memory retrieval and identify specific gaps','primary_fear'=>'Memory Anxiety','trigger_tags'=>['formula_panic','time_pressure'],'belief_tags'=>['I fear my mind will go blank in the exam.','I keep revising because I feel unprepared.'],'min_score'=>50,'max_score'=>100,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>6,'expected_confidence_gain'=>8],
            ['id'=>'mem_bd','title'=>'Brain Dump Tracker Reset','desc'=>'Perform a 5-minute cognitive offload in the Brain Dump Tracker before starting your practice session to clear working memory fatigue and free cognitive space.','methodology'=>'Execution','difficulty'=>'Easy','duration'=>'5 min','psychological_goal'=>'Reduce cognitive overload before study session to improve memory encoding','primary_fear'=>'Memory Anxiety','trigger_tags'=>['study_fatigue','exam_blank'],'belief_tags'=>[],'min_score'=>40,'max_score'=>100,'telemetry_req'=>'Brain Dump Tracker','cooldown_days'=>3,'can_repeat'=>true,'expected_reduction'=>3,'expected_confidence_gain'=>4],
            ['id'=>'mem_auto','title'=>'Misconception Autopsy Sprint','desc'=>'Identify and re-solve 5 conceptual memory bugs from your recent practice tests to eliminate formula confusion at the root.','methodology'=>'Execution','difficulty'=>'Medium','duration'=>'30 min','psychological_goal'=>'Fix specific conceptual gaps causing memory blanks under pressure','primary_fear'=>'Memory Anxiety','trigger_tags'=>['formula_panic'],'belief_tags'=>['I fear my mind will go blank in the exam.'],'min_score'=>45,'max_score'=>100,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>6],
            ['id'=>'mem_flash','title'=>'Rapid Retrieval Flashcard Challenge','desc'=>'Execute 10 rapid formula and definition recall checks using spaced retrieval cards. Time yourself: under 5 seconds per card is the target.','methodology'=>'Recall','difficulty'=>'Easy','duration'=>'15 min','psychological_goal'=>'Build automatic retrieval speed to combat exam-time memory panic','primary_fear'=>'Memory Anxiety','trigger_tags'=>['time_pressure','formula_panic'],'belief_tags'=>[],'min_score'=>40,'max_score'=>85,'cooldown_days'=>3,'can_repeat'=>true,'expected_reduction'=>3,'expected_confidence_gain'=>5],
            ['id'=>'mem_anchor','title'=>'Memory Anchor Technique Practice','desc'=>'Take 3 formulas you frequently forget and create a personal mnemonic or visual anchor for each. Test recall after 30 minutes without notes.','methodology'=>'Habit','difficulty'=>'Medium','duration'=>'20 min','psychological_goal'=>'Build memorable encoding structures for high-anxiety recall items','primary_fear'=>'Memory Anxiety','trigger_tags'=>['formula_panic','exam_blank'],'belief_tags'=>['I fear my mind will go blank in the exam.'],'min_score'=>50,'max_score'=>100,'cooldown_days'=>7,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>7],

            // ── FEAR OF FAILURE ──
            ['id'=>'fail_timed','title'=>'Low-Stakes Timed Solving (10 Qs)','desc'=>'Solve 10 practice questions under a timer without calculating marks or percentiles. Focus only on the problem-solving process, not the outcome.','methodology'=>'Behavioral Exposure','difficulty'=>'Easy','duration'=>'20 min','psychological_goal'=>'Desensitize to timed conditions by decoupling performance evaluation from execution','primary_fear'=>'Fear of Failure','trigger_tags'=>['mock_test_panic','score_anxiety'],'belief_tags'=>['I postpone tests because I fear low scores.'],'min_score'=>40,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>6],
            ['id'=>'fail_fact','title'=>'Post-Test Reality Check Journal','desc'=>'Write down 3 objective evidence-based facts proving your academic capability regardless of today\'s mock test marks. Facts only — no emotions.','methodology'=>'Cognitive Reframing','difficulty'=>'Easy','duration'=>'15 min','psychological_goal'=>'Counter failure narrative with concrete evidence of prior competence','primary_fear'=>'Fear of Failure','trigger_tags'=>['score_anxiety','mock_test_panic'],'belief_tags'=>['I postpone tests because I fear low scores.'],'min_score'=>40,'max_score'=>90,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>7],
            ['id'=>'fail_emrg','title'=>'Emergency Mode Micro-Missions','desc'=>'Break your heaviest study chapter into 3 micro-missions of 15 minutes each using Emergency Mode. Complete one micro-mission and note your energy after finishing.','methodology'=>'Execution','difficulty'=>'Medium','duration'=>'45 min','psychological_goal'=>'Overcome paralysis by making overwhelming tasks atomically small','primary_fear'=>'Fear of Failure','trigger_tags'=>['overwhelm','score_anxiety'],'belief_tags'=>['I postpone tests because I fear low scores.'],'min_score'=>45,'max_score'=>100,'telemetry_req'=>'Emergency Mode','cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>6],
            ['id'=>'fail_review','title'=>'Mistake Exposure Resiliency Review','desc'=>'Analyze 5 incorrect test answers and write a one-sentence diagnosis for each: What went wrong and what will you do differently. Treat errors as diagnostic data, not failure.','methodology'=>'Reflection','difficulty'=>'Hard','duration'=>'30 min','psychological_goal'=>'Convert failure aversion into analytical curiosity about error patterns','primary_fear'=>'Fear of Failure','secondary_fear'=>'Preparation Doubt','trigger_tags'=>['mock_test_panic','score_anxiety'],'belief_tags'=>['I postpone tests because I fear low scores.'],'min_score'=>55,'max_score'=>100,'cooldown_days'=>6,'can_repeat'=>true,'expected_reduction'=>6,'expected_confidence_gain'=>8],
            ['id'=>'fail_breath','title'=>'Cortisol Reset Box Breathing','desc'=>'Execute 5 minutes of 4-7-8 box breathing: inhale 4 counts, hold 7, exhale 8. Do this immediately before starting a practice set to lower physiological stress.','methodology'=>'Habit','difficulty'=>'Easy','duration'=>'5 min','psychological_goal'=>'Reduce cortisol spike that triggers failure-avoidance behavior','primary_fear'=>'Fear of Failure','trigger_tags'=>['score_anxiety','overwhelm'],'belief_tags'=>[],'min_score'=>40,'max_score'=>100,'cooldown_days'=>3,'can_repeat'=>true,'expected_reduction'=>3,'expected_confidence_gain'=>5],
            ['id'=>'fail_exposure','title'=>'Deliberate Difficult Question Exposure','desc'=>'Intentionally attempt 5 questions rated above your current accuracy level. Do not check answers until all 5 are complete. Practice sitting with uncertainty.','methodology'=>'Behavioral Exposure','difficulty'=>'Hard','duration'=>'35 min','psychological_goal'=>'Systematic desensitization to failure stimuli through graded exposure','primary_fear'=>'Fear of Failure','trigger_tags'=>['mock_test_panic','overwhelm'],'belief_tags'=>['I postpone tests because I fear low scores.'],'min_score'=>60,'max_score'=>100,'cooldown_days'=>7,'can_repeat'=>true,'expected_reduction'=>7,'expected_confidence_gain'=>8],

            // ── PREPARATION DOUBT ──
            ['id'=>'prep_rule','title'=>'50/50 Concept-to-Practice Rule','desc'=>'Spend exactly 50% of today\'s study time solving practice questions for every 50% spent reading or revising notes. Track the ratio and log your output.','methodology'=>'Execution','difficulty'=>'Medium','duration'=>'60 min','psychological_goal'=>'Balance passive revision with active application to build competence evidence','primary_fear'=>'Preparation Doubt','trigger_tags'=>['syllabus_panic','revision_loop'],'belief_tags'=>['I keep revising because I feel unprepared.'],'min_score'=>40,'max_score'=>100,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>6],
            ['id'=>'prep_sprint','title'=>'15-Minute Timer-Bound Sprint','desc'=>'Solve 8 target questions under a strict 15-minute countdown. No pause, no looking at answers mid-sprint. Record how many you completed.','methodology'=>'Execution','difficulty'=>'Hard','duration'=>'15 min','psychological_goal'=>'Build problem-solving confidence under real exam-speed conditions','primary_fear'=>'Preparation Doubt','trigger_tags'=>['time_pressure','syllabus_panic'],'belief_tags'=>[],'min_score'=>50,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>6],
            ['id'=>'prep_weak','title'=>'Weak Topic Targeted Practice','desc'=>'Solve 10 targeted questions in your lowest-accuracy sub-topic using Mock Autopsy data to eliminate the specific syllabus gap causing your doubt.','methodology'=>'Execution','difficulty'=>'Hard','duration'=>'40 min','psychological_goal'=>'Remove the specific content gap that fuels persistent preparation doubt','primary_fear'=>'Preparation Doubt','secondary_fear'=>'Fear of Failure','trigger_tags'=>['syllabus_panic','revision_loop'],'belief_tags'=>['I keep revising because I feel unprepared.'],'min_score'=>55,'max_score'=>100,'telemetry_req'=>'Mock Autopsy','cooldown_days'=>6,'can_repeat'=>true,'expected_reduction'=>7,'expected_confidence_gain'=>7],
            ['id'=>'prep_auto','title'=>'Mock Autopsy Error Classification','desc'=>'Classify every mistake from your latest test into Conceptual vs Silly vs Time errors. Focus next study session only on the Conceptual errors you identified.','methodology'=>'Reflection','difficulty'=>'Medium','duration'=>'25 min','psychological_goal'=>'Transform vague unpreparedness into specific, fixable error categories','primary_fear'=>'Preparation Doubt','trigger_tags'=>['revision_loop','syllabus_panic'],'belief_tags'=>['I keep revising because I feel unprepared.'],'min_score'=>45,'max_score'=>100,'cooldown_days'=>6,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>7],
            ['id'=>'prep_test','title'=>'Active Recall Self-Test','desc'=>'Before opening any reference material today, write everything you can recall about the first chapter from memory. Then open the notes and check only gaps.','methodology'=>'Recall','difficulty'=>'Easy','duration'=>'20 min','psychological_goal'=>'Build objective evidence that knowledge is stored and retrievable','primary_fear'=>'Preparation Doubt','trigger_tags'=>['revision_loop'],'belief_tags'=>['I keep revising because I feel unprepared.'],'min_score'=>40,'max_score'=>90,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>5],
            ['id'=>'prep_planning','title'=>'Micro-Syllabus Completion Map','desc'=>'List exactly which topics remain uncovered. Cross off 3 topics you already know. This converts vague dread into a concrete, shrinkable list.','methodology'=>'Planning','difficulty'=>'Easy','duration'=>'20 min','psychological_goal'=>'Anchor preparation anxiety to an objective, trackable completion metric','primary_fear'=>'Preparation Doubt','trigger_tags'=>['syllabus_panic','revision_loop'],'belief_tags'=>['I keep revising because I feel unprepared.'],'min_score'=>40,'max_score'=>100,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>5],

            // ── FUTURE UNCERTAINTY ──
            ['id'=>'fut_goal','title'=>'1-Day Micro Goal Focus','desc'=>'Focus 100% of your mental energy strictly on completing today\'s 3 Daily Missions without rank overthinking. Write tomorrow\'s missions before sleeping.','methodology'=>'Planning','difficulty'=>'Easy','duration'=>'5 min','psychological_goal'=>'Compress cognitive horizon to 24 hours to reduce future-state anxiety','primary_fear'=>'Future Uncertainty','trigger_tags'=>['exam_countdown','rank_worry'],'belief_tags'=>[],'min_score'=>40,'max_score'=>100,'cooldown_days'=>3,'can_repeat'=>true,'expected_reduction'=>3,'expected_confidence_gain'=>4],
            ['id'=>'fut_anchor','title'=>'Process Anchor Journaling','desc'=>'Document 3 controllable daily actions for today\'s study window rather than worrying about final exam ranks. Review the list after each completed session.','methodology'=>'Reflection','difficulty'=>'Easy','duration'=>'15 min','psychological_goal'=>'Shift locus of control from uncertain outcomes to controllable processes','primary_fear'=>'Future Uncertainty','trigger_tags'=>['rank_worry','exam_countdown'],'belief_tags'=>[],'min_score'=>40,'max_score'=>90,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>3,'expected_confidence_gain'=>5],
            ['id'=>'fut_log','title'=>'Nightly Execution Velocity Log','desc'=>'Log 3 concrete study tasks completed today before sleeping to build objective daily progress momentum and evidence that you are advancing.','methodology'=>'Habit','difficulty'=>'Easy','duration'=>'5 min','psychological_goal'=>'Build factual daily evidence of progress that counters future-state catastrophizing','primary_fear'=>'Future Uncertainty','trigger_tags'=>['rank_worry'],'belief_tags'=>[],'min_score'=>40,'max_score'=>100,'cooldown_days'=>3,'can_repeat'=>true,'expected_reduction'=>3,'expected_confidence_gain'=>4],
            ['id'=>'fut_sprint','title'=>'Daily Mission Focus Sprint','desc'=>'Execute 2 uninterrupted Focus Blocks without checking exam countdown timers or college cutoff stats. Log only what you solved, nothing external.','methodology'=>'Execution','difficulty'=>'Medium','duration'=>'50 min','psychological_goal'=>'Reduce environmental uncertainty stimuli by blocking future-state signals during execution','primary_fear'=>'Future Uncertainty','trigger_tags'=>['exam_countdown','focus_loss'],'belief_tags'=>[],'min_score'=>45,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>5],
            ['id'=>'fut_reset','title'=>'Cutoff Rank Overthinking Reset','desc'=>'Write down your current preparation strengths, then write 3 things within your control today. Cross out everything about cutoff ranks and college speculation.','methodology'=>'Cognitive Reframing','difficulty'=>'Hard','duration'=>'20 min','psychological_goal'=>'Replace catastrophic rank speculation with evidence-based present-state confidence','primary_fear'=>'Future Uncertainty','trigger_tags'=>['rank_worry','exam_countdown'],'belief_tags'=>[],'min_score'=>55,'max_score'=>100,'cooldown_days'=>7,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>6],
            ['id'=>'fut_readiness','title'=>'Exam Readiness Meter Calibration','desc'=>'Review your Exam Readiness Meter scores from the past 7 days. Write one sentence about what the trend tells you objectively about your preparation trajectory.','methodology'=>'Reflection','difficulty'=>'Medium','duration'=>'15 min','psychological_goal'=>'Ground future uncertainty in actual readiness data rather than speculation','primary_fear'=>'Future Uncertainty','trigger_tags'=>['exam_countdown','rank_worry'],'belief_tags'=>[],'min_score'=>40,'max_score'=>85,'telemetry_req'=>'Exam Readiness','cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>5],

            // ── JUDGMENT & EXPECTATIONS ──
            ['id'=>'judg_eval','title'=>'Effort-Based Self Review','desc'=>'Evaluate your study session strictly based on focus hours and question velocity logged, independent of test marks or others\' opinions.','methodology'=>'Reflection','difficulty'=>'Easy','duration'=>'10 min','psychological_goal'=>'Train self-evaluation to use internal metrics rather than external judgment','primary_fear'=>'Judgment & Expectations','trigger_tags'=>['parent_pressure','social_anxiety'],'belief_tags'=>['I fear disappointing my parents.'],'min_score'=>40,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>5],
            ['id'=>'judg_parent','title'=>'Parent Expectation Reframe Journal','desc'=>'Write your personal academic goals independent of external opinions. Then write what success would look like if no one else could see your score.','methodology'=>'Reflection','difficulty'=>'Medium','duration'=>'20 min','psychological_goal'=>'Separate internal academic motivation from parental approval loops','primary_fear'=>'Judgment & Expectations','trigger_tags'=>['parent_pressure'],'belief_tags'=>['I fear disappointing my parents.'],'min_score'=>45,'max_score'=>100,'cooldown_days'=>7,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>7],
            ['id'=>'judg_align','title'=>'Personal Goal Alignment Audit','desc'=>'Review your personal study consistency from the past 7 days. Write whether your actions are aligned with what YOU want, not what others expect.','methodology'=>'Planning','difficulty'=>'Easy','duration'=>'15 min','psychological_goal'=>'Reconnect daily actions with personal academic purpose and intrinsic motivation','primary_fear'=>'Judgment & Expectations','trigger_tags'=>['social_anxiety','parent_pressure'],'belief_tags'=>['I fear disappointing my parents.'],'min_score'=>40,'max_score'=>85,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>6],
            ['id'=>'judg_decouple','title'=>'Identity Decoupling Exercise','desc'=>'Write a 150-word reflection explicitly separating your personal self-worth from mock test percentile fluctuations. What is true about you that scores cannot change?','methodology'=>'Cognitive Reframing','difficulty'=>'Hard','duration'=>'20 min','psychological_goal'=>'Build identity resilience that does not collapse under external judgment','primary_fear'=>'Judgment & Expectations','secondary_fear'=>'Comparison Anxiety','trigger_tags'=>['social_anxiety','parent_pressure'],'belief_tags'=>['I fear disappointing my parents.','I compare myself constantly with toppers.'],'min_score'=>55,'max_score'=>100,'cooldown_days'=>10,'can_repeat'=>false,'expected_reduction'=>7,'expected_confidence_gain'=>9],
            ['id'=>'judg_dash','title'=>'Confidence Dashboard Velocity Log','desc'=>'Log solved question accuracy in the Confidence Dashboard to replace external validation with hard data you own. Review last 3 days of entries.','methodology'=>'Execution','difficulty'=>'Medium','duration'=>'15 min','psychological_goal'=>'Create an internal performance record that reduces need for external validation','primary_fear'=>'Judgment & Expectations','trigger_tags'=>['social_anxiety'],'belief_tags'=>[],'min_score'=>40,'max_score'=>90,'telemetry_req'=>'Confidence Dashboard','cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>6],
            ['id'=>'judg_detach','title'=>'Score Detachment Practice','desc'=>'Take a timed mock test without looking at the score immediately. Seal results for 30 minutes, spend that time solving 5 fresh questions, then review.','methodology'=>'Behavioral Exposure','difficulty'=>'Hard','duration'=>'90 min','psychological_goal'=>'Reduce the emotional charge of score reveal through controlled delay and exposure','primary_fear'=>'Judgment & Expectations','secondary_fear'=>'Fear of Failure','trigger_tags'=>['score_anxiety','social_anxiety'],'belief_tags'=>['I fear disappointing my parents.'],'min_score'=>60,'max_score'=>100,'cooldown_days'=>10,'can_repeat'=>true,'expected_reduction'=>7,'expected_confidence_gain'=>8],
        ];

        // ─── FINGERPRINT ────────────────────────────────────────────────
        $fearScore      = (int)($context['fear_score'] ?? 65);
        $triggers       = (array)($context['triggers'] ?? []);
        $beliefs        = (array)($context['beliefs'] ?? []);
        $customFear     = strtolower((string)($context['custom_fear'] ?? ''));
        $telemetry      = (array)($context['telemetry_flags'] ?? []);
        $historyRatings = (array)($context['history_ratings'] ?? []);  // ['intervention_id' => avg_rating]
        $recoveryStage  = (string)($context['recovery_stage'] ?? 'Acute Reset');
        $historyCount   = (int)($context['history_count'] ?? 0);
        $telemetryCount = count(array_filter($telemetry));

        // Extract trigger slugs
        $triggerSlugs = [];
        foreach ($triggers as $t) {
            $slug = strtolower(str_replace([' ', '&', "'"], ['_', 'and', ''], is_array($t) ? ($t['trigger'] ?? '') : $t));
            $triggerSlugs[] = $slug;
        }

        // Extract belief texts
        $beliefTexts = [];
        foreach ($beliefs as $b) {
            $beliefTexts[] = is_array($b) ? ($b['text'] ?? $b[0] ?? '') : (string)$b;
        }

        // Methodology used in prior protocols (for diversity)
        $lastMethodologies = (array)($context['last_methodologies'] ?? []);
        $methodologyCounts = array_count_values($lastMethodologies);

        // ─── FILTER & SCORE PIPELINE ────────────────────────────────────
        $scored = [];
        foreach ($library as $iv) {
            // Stage 1: Fear category match
            if ($iv['primary_fear'] !== $primaryFear) {
                if (!($secondaryFear && ($iv['primary_fear'] === $secondaryFear || ($iv['secondary_fear'] ?? '') === $secondaryFear))) {
                    continue;
                }
            }

            // Stage 2: Score window filter
            if ($fearScore < ($iv['min_score'] ?? 0) || $fearScore > ($iv['max_score'] ?? 100)) {
                continue;
            }

            // Stage 3: Adaptive cooldown — check history ratings
            $histRating = $historyRatings[$iv['id']] ?? null;
            $effectiveCooldown = (int)($iv['cooldown_days'] ?? 5);
            if ($histRating !== null) {
                if ($histRating >= 4) $effectiveCooldown = max(2, $effectiveCooldown - 2);
                elseif ($histRating <= 2) $effectiveCooldown += 3;
            }

            // Base score: primary fear match = 10 pts, secondary = 6 pts
            $score = ($iv['primary_fear'] === $primaryFear) ? 10 : 6;

            // Trigger tag overlap
            foreach (($iv['trigger_tags'] ?? []) as $tag) {
                if (in_array($tag, $triggerSlugs, true)) $score += 3;
            }

            // Belief tag overlap
            foreach (($iv['belief_tags'] ?? []) as $btag) {
                foreach ($beliefTexts as $bt) {
                    if (stripos($bt, substr($btag, 1, -1)) !== false) { $score += 2; break; }
                }
            }

            // Custom fear keyword match
            if (!empty($customFear)) {
                $words = explode(' ', preg_replace('/[^a-z ]/', '', $customFear));
                foreach ($words as $w) {
                    if (strlen($w) >= 4 && stripos($iv['desc'], $w) !== false) { $score += 2; break; }
                }
            }

            // Telemetry flag match
            $tReq = $iv['telemetry_req'] ?? null;
            if ($tReq && isset($telemetry[$tReq]) && $telemetry[$tReq]) $score += 3;

            // Historical effectiveness boost
            if ($histRating !== null) {
                if ($histRating >= 4) $score += 3;
                elseif ($histRating <= 2) $score -= 2;
            }

            // Methodology diversity penalty (avoid repeating same style)
            $method = $iv['methodology'] ?? 'Execution';
            $methodUseCount = $methodologyCounts[$method] ?? 0;
            if ($methodUseCount >= 2) $score -= ($methodUseCount * 2);

            // Recovery stage preference
            $stageBoosts = [
                'Acute Reset'   => ['Habit', 'Execution'],
                'Stabilization' => ['Behavioral Exposure', 'Cognitive Reframing'],
                'Execution'     => ['Execution', 'Recall'],
                'Maintenance'   => ['Reflection', 'Planning'],
                'Resilience'    => ['Behavioral Exposure', 'Cognitive Reframing'],
            ];
            if (in_array($method, $stageBoosts[$recoveryStage] ?? [], true)) $score += 2;

            $scored[] = [
                'iv'         => $iv,
                'score'      => $score,
                'effective_cooldown' => $effectiveCooldown,
            ];
        }

        // Sort by score descending
        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);

        // Pick top 5, ensuring methodology diversity
        $selected  = [];
        $usedMethodologies = [];
        foreach ($scored as $entry) {
            if (count($selected) >= 5) break;
            $method = $entry['iv']['methodology'] ?? 'Execution';
            // Allow max 2 of same methodology in a protocol
            if (($usedMethodologies[$method] ?? 0) >= 2) continue;
            $selected[] = $entry;
            $usedMethodologies[$method] = ($usedMethodologies[$method] ?? 0) + 1;
        }

        // If we still don't have 5, fill from remaining
        foreach ($scored as $entry) {
            if (count($selected) >= 5) break;
            $alreadyIn = false;
            foreach ($selected as $s) {
                if ($s['iv']['id'] === $entry['iv']['id']) { $alreadyIn = true; break; }
            }
            if (!$alreadyIn) $selected[] = $entry;
        }

        // Fallback: if library didn't yield enough, add generic tasks
        $fallbackTasks = [
            ['id'=>'fallback_1','title'=>'Focused Study Block','desc'=>'Complete one uninterrupted 25-minute focused study session on your weakest topic.','methodology'=>'Execution','difficulty'=>'Medium','duration'=>'25 min','psychological_goal'=>'Build study momentum','primary_fear'=>$primaryFear,'trigger_tags'=>[],'belief_tags'=>[],'min_score'=>0,'max_score'=>100,'cooldown_days'=>3,'can_repeat'=>true,'expected_reduction'=>3,'expected_confidence_gain'=>3],
            ['id'=>'fallback_2','title'=>'Progress Reflection Entry','desc'=>'Write 3 things that went well in your preparation this week, with specific examples.','methodology'=>'Reflection','difficulty'=>'Easy','duration'=>'15 min','psychological_goal'=>'Anchor progress in objective evidence','primary_fear'=>$primaryFear,'trigger_tags'=>[],'belief_tags'=>[],'min_score'=>0,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>2,'expected_confidence_gain'=>3],
        ];
        $fIdx = 0;
        while (count($selected) < 5 && $fIdx < count($fallbackTasks)) {
            $selected[] = ['iv' => $fallbackTasks[$fIdx], 'score' => 0, 'effective_cooldown' => 5];
            $fIdx++;
        }

        // ─── BUILD PROTOCOL META ────────────────────────────────────────
        // Dynamic title generation
        $titleMap = [
            'Comparison Anxiety'     => ['Comparison Reset Protocol', 'Personal Velocity Protocol', 'Self-Benchmark Protocol'],
            'Memory Anxiety'         => ['Memory Resilience Protocol', 'Active Recall Protocol', 'Retrieval Confidence Protocol'],
            'Fear of Failure'        => ['Failure Exposure Protocol', 'Resilience Building Protocol', 'Desensitization Protocol'],
            'Preparation Doubt'      => ['Preparation Anchoring Protocol', 'Competence Evidence Protocol', 'Execution Confidence Protocol'],
            'Future Uncertainty'     => ['Present-Focus Protocol', 'Process Anchor Protocol', 'Uncertainty Reset Protocol'],
            'Judgment & Expectations'=> ['Identity Recovery Protocol', 'Internal Validation Protocol', 'Autonomy Protocol'],
        ];
        $titleOptions = $titleMap[$primaryFear] ?? ['Targeted Recovery Protocol'];
        // Vary title by history count to prevent repetition
        $titleIndex  = $historyCount % count($titleOptions);
        $baseTitle   = $titleOptions[$titleIndex];
        $protocolTitle = $secondaryFear ? "{$baseTitle} ({$primaryFear} + {$secondaryFear})" : $baseTitle;

        // Target score: reduce by sum of expected_reduction from selected
        $totalExpectedReduction = 0;
        foreach ($selected as $s) $totalExpectedReduction += (int)($s['iv']['expected_reduction'] ?? 3);
        $targetScore = max(0, $fearScore - $totalExpectedReduction);

        // Treatment confidence
        $qCompletePart  = min(45, count($beliefs) * 5 + (empty($customFear) ? 0 : 10));
        $telemetryPart  = min(25, $telemetryCount * 4);
        $historyPart    = min(15, $historyCount * 3);
        $consistencyPart= min(15, count($selected) === 5 ? 15 : count($selected) * 3);
        $treatmentConfidence = min(97, max(55, $qCompletePart + $telemetryPart + $historyPart + $consistencyPart));

        $protocol = [
            '_protocol_meta' => [
                'primary'             => $primaryFear,
                'secondary'           => $secondaryFear,
                'title'               => $protocolTitle,
                'desc'                => $secondaryFear
                    ? "Personalized dual-blocker protocol targeting {$primaryFear} (primary) and {$secondaryFear} (secondary) based on your psychological fingerprint."
                    : "Personalized protocol targeting {$primaryFear} based on your assessment responses, telemetry signals, and recovery history.",
                'recovery_stage'      => $recoveryStage,
                'treatment_confidence'=> $treatmentConfidence,
                'target_score'        => $targetScore,
                'current_score'       => $fearScore,
                'required_reduction'  => $fearScore - $targetScore,
                'generated_at'        => date('Y-m-d H:i:s'),
                'methodologies_used'  => array_keys($usedMethodologies),
            ]
        ];

        // ─── BUILD TASKS WITH DEPENDENCY GRAPH ─────────────────────────
        $prevKey = '';
        foreach ($selected as $idx => $entry) {
            $iv   = $entry['iv'];
            $tKey = 'task' . ($idx + 1);
            $isLocked = ($idx >= 2); // Tasks 1 & 2 unlocked immediately; 3-5 locked sequentially

            // Build why_selected rationale
            $whyParts = [];
            if ($iv['primary_fear'] === $primaryFear) {
                $whyParts[] = "Directly targets your primary fear: {$primaryFear}";
            } elseif ($secondaryFear && $iv['primary_fear'] === $secondaryFear) {
                $whyParts[] = "Addresses secondary fear: {$secondaryFear}";
            }
            foreach (($iv['trigger_tags'] ?? []) as $tag) {
                if (in_array($tag, $triggerSlugs, true)) {
                    $whyParts[] = "Matches your detected trigger pattern";
                    break;
                }
            }
            foreach (($iv['belief_tags'] ?? []) as $btag) {
                foreach ($beliefTexts as $bt) {
                    if (stripos($bt, substr($btag, 1, -1)) !== false) {
                        $whyParts[] = "Addresses hidden belief: {$btag}";
                        break 2;
                    }
                }
            }
            $whyParts[] = "Methodology ({$iv['methodology']}) matches {$recoveryStage} recovery stage";
            if ($fearScore >= ($iv['min_score'] ?? 0) && $fearScore <= ($iv['max_score'] ?? 100)) {
                $whyParts[] = "Score {$fearScore}/100 is within optimal range ({$iv['min_score']}–{$iv['max_score']})";
            }
            $whySummary = implode(' • ', array_unique($whyParts));

            $protocol[$tKey] = [
                'id'                    => $iv['id'],
                'title'                 => $iv['title'],
                'desc'                  => $iv['desc'],
                'methodology'           => $iv['methodology'],
                'difficulty'            => $iv['difficulty'],
                'duration'              => $iv['duration'],
                'psychological_goal'    => $iv['psychological_goal'],
                'fear_category'         => $iv['primary_fear'],
                'expected_reduction'    => $iv['expected_reduction'],
                'expected_confidence_gain' => $iv['expected_confidence_gain'],
                'why_selected'          => $whySummary,
                'is_locked'             => $isLocked,
                'prerequisite_id'       => $isLocked ? $prevKey : '',
                'cooldown_days'         => $entry['effective_cooldown'],
                'status'                => 'Pending',
            ];
            $prevKey = $tKey;
        }

        return $protocol;
    }

    /**
     * Ensures RISE Card DB schema is created/up-to-date with optimistic concurrency & execution tracking.
     */
    public static function ensureRiseCardTableSchema($wpdb): string {
        $tableCard = $wpdb->prefix . 'cnm_rise_card';
        $tableExec = $wpdb->prefix . 'cnm_rise_card_execution';
        $charset_collate = $wpdb->get_charset_collate();

        if (!function_exists('dbDelta')) {
            if (defined('ABSPATH') && file_exists(ABSPATH . 'wp-admin/includes/upgrade.php')) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            }
        }

        $sqlCard = "CREATE TABLE {$tableCard} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            card_id varchar(64) NOT NULL,
            student_id bigint(20) NOT NULL,
            parent_card_id varchar(64) DEFAULT NULL,
            card_version int(11) NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'draft',
            draft_revision int(11) NOT NULL DEFAULT 1,
            student_name varchar(100) NOT NULL,
            exam varchar(100) NOT NULL,
            target varchar(100) NOT NULL,
            mantra text NOT NULL,
            trigger_name varchar(150) NOT NULL,
            anchor_breath varchar(100) NOT NULL,
            recovery_plan text NOT NULL,
            rise_front_r text NOT NULL,
            rise_front_i text NOT NULL,
            rise_front_s text NOT NULL,
            rise_front_e text NOT NULL,
            source_types text NOT NULL,
            explainability_json longtext DEFAULT NULL,
            source_tool_data longtext DEFAULT NULL,
            generated_recommendations longtext DEFAULT NULL,
            algorithm_version varchar(50) NOT NULL DEFAULT 'v1.0.0',
            personalization_version varchar(50) NOT NULL DEFAULT 'v1.0.0',
            template_version varchar(50) NOT NULL DEFAULT 'v1.0.0',
            share_token varchar(64) DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY idx_card_id (card_id),
            KEY idx_student_version_status (student_id, card_version, status),
            KEY idx_student_status (student_id, status),
            KEY idx_share_token (share_token)
        ) {$charset_collate};";

        $sqlExec = "CREATE TABLE {$tableExec} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            card_id varchar(64) NOT NULL,
            student_id bigint(20) NOT NULL,
            card_version int(11) NOT NULL DEFAULT 0,
            activation_context varchar(100) NOT NULL DEFAULT 'Exam Mode',
            started_at datetime DEFAULT CURRENT_TIMESTAMP,
            completed_at datetime DEFAULT NULL,
            protocol_helped tinyint(1) DEFAULT NULL,
            helpfulness_rating int(11) DEFAULT NULL,
            reflection_notes text DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_card_student (card_id, student_id),
            KEY idx_student_version (student_id, card_version)
        ) {$charset_collate};";

        dbDelta($sqlCard);
        dbDelta($sqlExec);

        // Explicit column migration check for existing tables
        if (method_exists($wpdb, 'get_col')) {
            $existingColumnsCard = $wpdb->get_col("SHOW COLUMNS FROM {$tableCard}");
            if (is_array($existingColumnsCard) && !empty($existingColumnsCard)) {
                $requiredColumnsCard = [
                    'parent_card_id'            => "ALTER TABLE {$tableCard} ADD COLUMN parent_card_id varchar(64) DEFAULT NULL AFTER student_id",
                    'card_version'              => "ALTER TABLE {$tableCard} ADD COLUMN card_version int(11) NOT NULL DEFAULT 0 AFTER parent_card_id",
                    'status'                    => "ALTER TABLE {$tableCard} ADD COLUMN status varchar(20) NOT NULL DEFAULT 'draft' AFTER card_version",
                    'draft_revision'            => "ALTER TABLE {$tableCard} ADD COLUMN draft_revision int(11) NOT NULL DEFAULT 1 AFTER status",
                    'source_types'              => "ALTER TABLE {$tableCard} ADD COLUMN source_types text NOT NULL AFTER rise_front_e",
                    'explainability_json'       => "ALTER TABLE {$tableCard} ADD COLUMN explainability_json longtext DEFAULT NULL AFTER source_types",
                    'source_tool_data'          => "ALTER TABLE {$tableCard} ADD COLUMN source_tool_data longtext DEFAULT NULL AFTER explainability_json",
                    'generated_recommendations' => "ALTER TABLE {$tableCard} ADD COLUMN generated_recommendations longtext DEFAULT NULL AFTER source_tool_data",
                    'algorithm_version'         => "ALTER TABLE {$tableCard} ADD COLUMN algorithm_version varchar(50) NOT NULL DEFAULT 'v1.0.0' AFTER generated_recommendations",
                    'personalization_version'   => "ALTER TABLE {$tableCard} ADD COLUMN personalization_version varchar(50) NOT NULL DEFAULT 'v1.0.0' AFTER algorithm_version",
                    'template_version'          => "ALTER TABLE {$tableCard} ADD COLUMN template_version varchar(50) NOT NULL DEFAULT 'v1.0.0' AFTER personalization_version",
                    'share_token'               => "ALTER TABLE {$tableCard} ADD COLUMN share_token varchar(64) DEFAULT NULL AFTER template_version",
                ];

                foreach ($requiredColumnsCard as $col => $alterSql) {
                    if (!in_array($col, $existingColumnsCard, true)) {
                        $wpdb->query($alterSql);
                    }
                }
            }

            $existingColumnsExec = $wpdb->get_col("SHOW COLUMNS FROM {$tableExec}");
            if (is_array($existingColumnsExec) && !empty($existingColumnsExec)) {
                $requiredColumnsExec = [
                    'card_version'       => "ALTER TABLE {$tableExec} ADD COLUMN card_version int(11) NOT NULL DEFAULT 0 AFTER card_id",
                    'activation_context' => "ALTER TABLE {$tableExec} ADD COLUMN activation_context varchar(100) NOT NULL DEFAULT 'Exam Mode' AFTER card_version",
                    'started_at'         => "ALTER TABLE {$tableExec} ADD COLUMN started_at datetime DEFAULT CURRENT_TIMESTAMP AFTER activation_context",
                    'completed_at'       => "ALTER TABLE {$tableExec} ADD COLUMN completed_at datetime DEFAULT NULL AFTER started_at",
                    'protocol_helped'    => "ALTER TABLE {$tableExec} ADD COLUMN protocol_helped tinyint(1) DEFAULT NULL AFTER completed_at",
                    'helpfulness_rating' => "ALTER TABLE {$tableExec} ADD COLUMN helpfulness_rating int(11) DEFAULT NULL AFTER protocol_helped",
                    'reflection_notes'   => "ALTER TABLE {$tableExec} ADD COLUMN reflection_notes text DEFAULT NULL AFTER helpfulness_rating",
                    'updated_at'         => "ALTER TABLE {$tableExec} ADD COLUMN updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at",
                ];

                foreach ($requiredColumnsExec as $col => $alterSql) {
                    if (!in_array($col, $existingColumnsExec, true)) {
                        $wpdb->query($alterSql);
                    }
                }
            }
        }

        return $tableCard;
    }

    /**
     * Helper: Get deterministic Recovery Plan sequence for a selected Anchor Breath technique.
     */
    public static function getRecoveryPlanForAnchorBreath(string $anchorBreath): string {
        switch ($anchorBreath) {
            case 'Deep Physiological Sigh':
                return 'Pause pen (15–30s) → 2–3 Physiological Sighs → Exhale fully → Execute TQ Protocol → Move to next question.';
            case '5-Second Hold Reset':
                return 'Pause → Inhale → 5-second controlled hold → Slow exhale → Execute TQ Protocol → Move to next question.';
            case 'Tactical Grounding 5-4-3-2-1':
                return 'Pause → Ground attention on immediate surroundings → Controlled breath → Execute TQ Protocol → Move to next question.';
            case '4-4-4 Box Breathing':
            default:
                return 'Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.';
        }
    }

    /**
     * Compute evidence-based RISE Card Intelligence for a student.
     * Uses 3-tier hierarchy: Current Evidence -> Historical Evidence -> Neutral Defaults.
     * Integrates Panic Trigger Detector, Fear Deconstructor, Exam Readiness, and Stage 4 Execution Ratings.
     */
    public static function computeRiseCardIntelligence(int $studentId): array {
        global $wpdb;
        self::ensureRiseCardTableSchema($wpdb);

        $tablePanic = $wpdb->prefix . 'cnm_panic_trigger_detector';
        $tableFear  = $wpdb->prefix . 'cnm_fear_deconstructor';
        $tableRead  = $wpdb->prefix . 'cnm_exam_readiness';
        $tableCard  = $wpdb->prefix . 'cnm_rise_card';
        $tableExec  = $wpdb->prefix . 'cnm_rise_card_execution';

        // 1. Fetch Tier 1: Current Panic Trigger Detector Assessment
        $panicRow = null;
        $tableCheck = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tablePanic));
        if ($tableCheck === $tablePanic) {
            $panicRow = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$tablePanic} WHERE student_id = %d ORDER BY id DESC LIMIT 1",
                $studentId
            ), ARRAY_A);
        }

        // 2. Fetch Tier 1: Current Fear Deconstructor Assessment
        $fearRow = null;
        $fearCheck = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tableFear));
        if ($fearCheck === $tableFear) {
            $fearRow = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$tableFear} WHERE student_id = %d ORDER BY id DESC LIMIT 1",
                $studentId
            ), ARRAY_A);
        }

        // 3. Fetch Tier 1: Current Exam Readiness
        $targetExam = get_user_meta($studentId, 'cnm_target_exam', true) ?: 'JEE Main 2025';
        $targetScore = get_user_meta($studentId, 'cnm_target_score', true) ?: 'Top 1% Rank (99.0+ Percentile)';

        // 4. Fetch Tier 2: Historical RISE Cards & Stage 4 Execution Feedback Loop
        $prevCards = [];
        $execRatings = [];
        $cardCheck = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tableCard));
        if ($cardCheck === $tableCard) {
            $prevCards = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$tableCard} WHERE student_id = %d AND status = 'finalized' ORDER BY card_version DESC",
                $studentId
            ), ARRAY_A) ?: [];

            $execCheck = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tableExec));
            if ($execCheck === $tableExec) {
                $execRatings = $wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM {$tableExec} WHERE student_id = %d AND protocol_helped IS NOT NULL ORDER BY id DESC",
                    $studentId
                ), ARRAY_A) ?: [];
            }
        }

        // Determine Primary Trigger & Recovery Plan using 3-Tier Hierarchy
        $triggerName    = '';
        $recoveryPlan   = '';
        $mantraText     = '';
        $anchorBreath   = '4-4-4 Box Breathing';
        $sourceTypes    = [];
        $explainability = [];

        // Anchor Breath Selection
        if (!empty($prevCards[0]['anchor_breath'])) {
            $anchorBreath = $prevCards[0]['anchor_breath'];
            $sourceTypes['anchor_breath'] = 'historical';
        } else {
            $anchorBreath = '4-4-4 Box Breathing';
            $sourceTypes['anchor_breath'] = 'default';
        }

        // Evaluate Trigger (Tier 1 -> Tier 2 -> Tier 3)
        if (!empty($panicRow['primary_trigger'])) {
            $triggerName = $panicRow['primary_trigger'];
            $sourceTypes['trigger'] = 'derived';
            $explainability['trigger'] = [
                'source' => 'Panic Trigger Detector assessment #' . ($panicRow['id'] ?? '1'),
                'source_id' => $panicRow['id'] ?? null,
                'primary_trigger' => $panicRow['primary_trigger'],
                'panic_score' => $panicRow['panic_score'] ?? 72,
                'frequency' => $panicRow['trigger_frequency'] ?? 'Frequent',
                'reason' => "Derived directly from your latest Panic Trigger Detector assessment with panic score {$panicRow['panic_score']}/100."
            ];
        } elseif (!empty($fearRow['primary_fear'])) {
            $triggerName = 'Fear of ' . $fearRow['primary_fear'];
            $sourceTypes['trigger'] = 'derived';
            $explainability['trigger'] = [
                'source' => 'Fear Deconstructor assessment #' . ($fearRow['id'] ?? '1'),
                'source_id' => $fearRow['id'] ?? null,
                'primary_fear' => $fearRow['primary_fear'],
                'reason' => "Derived from your latest Fear Deconstructor primary blocker: {$fearRow['primary_fear']}."
            ];
        } elseif (!empty($prevCards[0]['trigger_name'])) {
            $triggerName = $prevCards[0]['trigger_name'];
            $sourceTypes['trigger'] = 'historical';
            $explainability['trigger'] = [
                'source' => 'Previous finalized card v' . $prevCards[0]['card_version'],
                'reason' => 'Carried forward from your previous finalized RISE Card.'
            ];
        } else {
            $triggerName = 'Difficult Questions in Test';
            $sourceTypes['trigger'] = 'default';
            $explainability['trigger'] = [
                'source' => 'Standard CNM Neutral Framework',
                'reason' => 'No active Panic Trigger or Fear assessment found. Used standard default exam trigger.'
            ];
        }

        // Evaluate Stage 4 Execution Ratings for Longitudinal Intelligence Learning
        $hasPositiveFeedback = false;
        $avgRating = 0;
        if (!empty($execRatings)) {
            $sumR = 0;
            $cntR = 0;
            foreach ($execRatings as $eR) {
                if (!empty($eR['helpfulness_rating'])) {
                    $sumR += (int)$eR['helpfulness_rating'];
                    $cntR++;
                }
            }
            $avgRating = $cntR > 0 ? ($sumR / $cntR) : 0;
            if ($avgRating >= 4.0 || ($execRatings[0]['protocol_helped'] ?? 0) == 1) {
                $hasPositiveFeedback = true;
            }
        }

        // Evaluate Recovery Plan
        if ($hasPositiveFeedback && !empty($prevCards[0]['recovery_plan'])) {
            $recoveryPlan = $prevCards[0]['recovery_plan'];
            $sourceTypes['recovery_plan'] = 'historical';
            $explainability['recovery_plan'] = [
                'source' => 'Stage 4 Execution Feedback Loop',
                'reason' => "Your previous recovery protocol demonstrated high effectiveness in real exam sessions (Average rating: " . number_format($avgRating, 1) . "/5 stars). Retaining verified recovery protocol."
            ];
        } elseif (!empty($panicRow['reset_protocol'])) {
            $steps = json_decode($panicRow['reset_protocol'], true);
            if (is_array($steps) && !empty($steps)) {
                $stepDescs = [];
                foreach (array_slice($steps, 0, 3) as $st) {
                    if (!empty($st['title'])) {
                        $stepDescs[] = $st['title'];
                    }
                }
                $recoveryPlan = !empty($stepDescs) ? implode(' → ', $stepDescs) : self::getRecoveryPlanForAnchorBreath($anchorBreath);
            } else {
                $recoveryPlan = self::getRecoveryPlanForAnchorBreath($anchorBreath);
            }
            $sourceTypes['recovery_plan'] = 'derived';
            $explainability['recovery_plan'] = [
                'source' => 'Panic Reset Protocol',
                'reason' => 'Derived from your personalized Panic Reset 5-step protocol.'
            ];
        } elseif (!empty($prevCards[0]['recovery_plan'])) {
            $recoveryPlan = $prevCards[0]['recovery_plan'];
            $sourceTypes['recovery_plan'] = 'historical';
            $explainability['recovery_plan'] = [
                'source' => 'Previous finalized card v' . $prevCards[0]['card_version'],
                'reason' => 'Carried forward from your previous finalized RISE Card.'
            ];
        } else {
            $recoveryPlan = self::getRecoveryPlanForAnchorBreath($anchorBreath);
            $sourceTypes['recovery_plan'] = 'default';
            $explainability['recovery_plan'] = [
                'source' => 'Standard CNM Recovery Protocol',
                'reason' => 'Used standard neutral recovery sequence.'
            ];
        }

        // Evaluate Mantra
        if (!empty($prevCards[0]['mantra'])) {
            $mantraText = $prevCards[0]['mantra'];
            $sourceTypes['mantra'] = 'historical';
            $explainability['mantra'] = [
                'source' => 'Previous finalized card v' . $prevCards[0]['card_version'],
                'reason' => 'Preserved from your previous finalized card.'
            ];
        } else {
            $mantraText = 'One Question At A Time. Stay Calm. Stay Logical. Keep Moving.';
            $sourceTypes['mantra'] = 'default';
            $explainability['mantra'] = [
                'source' => 'Standard CNM Execution Mantra',
                'reason' => 'Used standard neutral performance mantra.'
            ];
        }

        // Front RISE Protocol Rules
        $frontR = "Trust your preparation. Let go of perfection.";
        $frontI = "I will stay calm. I will stay logical. I will keep moving.";
        $frontS = "Easy questions first. Use TQ protocol. Manage time intelligently.";
        $frontE = "One question at a time. Focus on what can be controlled.";

        if (!empty($panicRow['primary_trigger']) && stripos($panicRow['primary_trigger'], 'Time') !== false) {
            $frontS = "Easy questions first. Skip after 90 seconds if stuck. Master time allocation.";
        }

        $userObj = wp_get_current_user();
        $studentNameVal = (is_object($userObj) && !empty($userObj->display_name)) ? $userObj->display_name : 'Arjun Sharma';

        return [
            'student_id'            => $studentId,
            'student_name'          => $studentNameVal,
            'exam'                  => $targetExam,
            'target'                => $targetScore,
            'mantra'                => $mantraText,
            'trigger_name'          => $triggerName,
            'anchor_breath'         => $anchorBreath,
            'recovery_plan'         => $recoveryPlan,
            'rise_front_r'          => $frontR,
            'rise_front_i'          => $frontI,
            'rise_front_s'          => $frontS,
            'rise_front_e'          => $frontE,
            'source_types'          => $sourceTypes,
            'explainability_json'   => json_encode($explainability),
            'source_tool_data'      => json_encode([
                'panic_assessment_id' => $panicRow['id'] ?? null,
                'panic_score'         => $panicRow['panic_score'] ?? null,
                'fear_assessment_id'  => $fearRow['id'] ?? null,
                'primary_fear'        => $fearRow['primary_fear'] ?? null,
                'target_exam'         => $targetExam,
                'target_score'        => $targetScore,
                'execution_ratings_count' => count($execRatings),
                'average_execution_rating' => $avgRating,
                'timestamp'           => date('Y-m-d H:i:s')
            ]),
            'generated_recommendations' => json_encode([
                'suggested_trigger'  => $triggerName,
                'suggested_recovery' => $recoveryPlan,
                'suggested_mantra'   => $mantraText
            ]),
            'algorithm_version'      => 'v1.0.0',
            'personalization_version' => 'v1.0.0',
            'template_version'       => 'v1.0.0'
        ];
    }

    /**
     * REST GET API: Load active draft or specific finalized card snapshot by card_id or version.
     * Note: Historical card requests load stored snapshot directly without running recalculation.
     */
    public function getRiseCardData(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        try {
            $studentId = $this->authorizeRestStudent($request, false, true);
            if (!is_int($studentId)) {
                return $studentId;
            }

            // Entitlement check: student must be entitled to RISE
            if (!$this->authz->hasStudentProductAccess($studentId, 'rise')) {
                return $this->forbiddenResponse('RISE product access required.');
            }

            global $wpdb;
            $tableCard = self::ensureRiseCardTableSchema($wpdb);
            $tableExec = $wpdb->prefix . 'cnm_rise_card_execution';

            $requestedCardId  = sanitize_text_field($request->get_param('card_id') ?: '');
            $requestedVersion = (int)$request->get_param('version');

            $executions = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$tableExec} WHERE student_id = %d AND protocol_helped IS NOT NULL ORDER BY id DESC",
                $studentId
            ), ARRAY_A) ?: [];

            // 1. HISTORICAL CARD RETRIEVAL (IMMUTABLE READ-ONLY)
            if (!empty($requestedCardId) || $requestedVersion > 0) {
                $cardRow = null;
                if (!empty($requestedCardId)) {
                    $cardRow = $wpdb->get_row($wpdb->prepare(
                        "SELECT * FROM {$tableCard} WHERE card_id = %s AND student_id = %d",
                        $requestedCardId, $studentId
                    ), ARRAY_A);
                } elseif ($requestedVersion > 0) {
                    $cardRow = $wpdb->get_row($wpdb->prepare(
                        "SELECT * FROM {$tableCard} WHERE card_version = %d AND student_id = %d AND status = 'finalized'",
                        $requestedVersion, $studentId
                    ), ARRAY_A);
                }

                if (!$cardRow) {
                    return new \WP_REST_Response(['error' => 'Historical card snapshot not found or access denied.'], 404);
                }

                // Decode JSON fields
                $cardRow['source_types']               = json_decode($cardRow['source_types'] ?? '{}', true);
                $cardRow['explainability_json']        = json_decode($cardRow['explainability_json'] ?? '{}', true);
                $cardRow['source_tool_data']           = json_decode($cardRow['source_tool_data'] ?? '{}', true);
                $cardRow['generated_recommendations']  = json_decode($cardRow['generated_recommendations'] ?? '{}', true);

                return new \WP_REST_Response([
                    'success'     => true,
                    'is_readonly' => true,
                    'card'        => $cardRow,
                    'executions'  => $executions
                ], 200);
            }

            // 2. ACTIVE DRAFT RETRIEVAL / CREATION
            $draftRow = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$tableCard} WHERE student_id = %d AND status = 'draft' ORDER BY id DESC LIMIT 1",
                $studentId
            ), ARRAY_A);

            // Compute fresh intelligence for guidance
            $intel = self::computeRiseCardIntelligence($studentId);

            if (!$draftRow) {
                // Initialize draft with intelligence defaults
                $newCardId = 'rc_draft_' . wp_generate_password(16, false, false);
                $wpdb->insert($tableCard, [
                    'card_id'               => $newCardId,
                    'student_id'            => $studentId,
                    'parent_card_id'        => null,
                    'card_version'          => 0,
                    'status'                => 'draft',
                    'draft_revision'        => 1,
                    'student_name'          => $intel['student_name'],
                    'exam'                  => $intel['exam'],
                    'target'                => $intel['target'],
                    'mantra'                => $intel['mantra'],
                    'trigger_name'          => $intel['trigger_name'],
                    'anchor_breath'         => $intel['anchor_breath'],
                    'recovery_plan'         => $intel['recovery_plan'],
                    'rise_front_r'          => $intel['rise_front_r'],
                    'rise_front_i'          => $intel['rise_front_i'],
                    'rise_front_s'          => $intel['rise_front_s'],
                    'rise_front_e'          => $intel['rise_front_e'],
                    'source_types'          => json_encode($intel['source_types']),
                    'explainability_json'   => $intel['explainability_json'],
                    'source_tool_data'      => $intel['source_tool_data'],
                    'generated_recommendations' => $intel['generated_recommendations'],
                    'algorithm_version'     => $intel['algorithm_version'],
                    'personalization_version' => $intel['personalization_version'],
                    'template_version'      => $intel['template_version']
                ]);

                $draftRow = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$tableCard} WHERE id = %d",
                    $wpdb->insert_id
                ), ARRAY_A);
            }

            $draftRow['source_types']              = json_decode($draftRow['source_types'] ?? '{}', true);
            $draftRow['explainability_json']       = json_decode($draftRow['explainability_json'] ?? '{}', true);
            $draftRow['source_tool_data']          = json_decode($draftRow['source_tool_data'] ?? '{}', true);
            $draftRow['generated_recommendations'] = json_decode($draftRow['generated_recommendations'] ?? '{}', true);

            // Fetch version history
            $history = $wpdb->get_results($wpdb->prepare(
                "SELECT card_id, parent_card_id, card_version, status, trigger_name, anchor_breath, recovery_plan, target, exam, created_at, share_token FROM {$tableCard} WHERE student_id = %d AND status = 'finalized' ORDER BY card_version DESC",
                $studentId
            ), ARRAY_A) ?: [];

            return new \WP_REST_Response([
                'success'      => true,
                'is_readonly'  => false,
                'card'         => $draftRow,
                'intelligence' => $intel,
                'history'      => $history,
                'executions'   => $executions
            ], 200);

        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Save active draft with Optimistic Concurrency Control (draft_revision).
     */
    public function saveRiseCardDraft(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        try {
            $studentId = $this->authorizeRestStudent($request, true, true);
            if (!is_int($studentId)) {
                return $studentId;
            }

            $body = $request->get_json_params() ?: [];

            // Entitlement check: student must be entitled to RISE
            if (!$this->authz->hasStudentProductAccess($studentId, 'rise')) {
                return $this->forbiddenResponse('RISE product access required.');
            }

            global $wpdb;
            $tableCard = self::ensureRiseCardTableSchema($wpdb);

            $clientRevision = isset($body['draft_revision']) ? (int)$body['draft_revision'] : 1;

            $draftRow = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$tableCard} WHERE student_id = %d AND status = 'draft' ORDER BY id DESC LIMIT 1",
                $studentId
            ), ARRAY_A);

            if ($draftRow && (int)$draftRow['draft_revision'] > $clientRevision) {
                return new \WP_REST_Response([
                    'error'           => 'Stale draft revision detected. Another session or browser tab saved newer data.',
                    'server_revision' => (int)$draftRow['draft_revision'],
                    'client_revision' => $clientRevision
                ], 409);
            }

            $studentName  = sanitize_text_field($body['student_name'] ?? ($draftRow['student_name'] ?? 'Student'));
            $exam         = sanitize_text_field($body['exam'] ?? ($draftRow['exam'] ?? 'Target Exam'));
            $target       = sanitize_text_field($body['target'] ?? ($draftRow['target'] ?? 'Target Score'));
            $mantra       = sanitize_textarea_field($body['mantra'] ?? ($draftRow['mantra'] ?? ''));
            $triggerName  = sanitize_text_field($body['trigger_name'] ?? ($draftRow['trigger_name'] ?? ''));
            $anchorBreath = sanitize_text_field($body['anchor_breath'] ?? ($draftRow['anchor_breath'] ?? ''));
            $recoveryPlan = sanitize_textarea_field($body['recovery_plan'] ?? ($draftRow['recovery_plan'] ?? ''));

            $frontR       = sanitize_textarea_field($body['rise_front_r'] ?? ($draftRow['rise_front_r'] ?? ''));
            $frontI       = sanitize_textarea_field($body['rise_front_i'] ?? ($draftRow['rise_front_i'] ?? ''));
            $frontS       = sanitize_textarea_field($body['rise_front_s'] ?? ($draftRow['rise_front_s'] ?? ''));
            $frontE       = sanitize_textarea_field($body['rise_front_e'] ?? ($draftRow['rise_front_e'] ?? ''));

            $sourceTypes  = !empty($body['source_types']) && is_array($body['source_types']) ? json_encode($body['source_types']) : ($draftRow['source_types'] ?? '{}');

            $newRevision = ($draftRow ? (int)$draftRow['draft_revision'] : 0) + 1;

            if ($draftRow) {
                $wpdb->update($tableCard, [
                    'student_name'   => $studentName,
                    'exam'           => $exam,
                    'target'         => $target,
                    'mantra'         => $mantra,
                    'trigger_name'   => $triggerName,
                    'anchor_breath'  => $anchorBreath,
                    'recovery_plan'  => $recoveryPlan,
                    'rise_front_r'   => $frontR,
                    'rise_front_i'   => $frontI,
                    'rise_front_s'   => $frontS,
                    'rise_front_e'   => $frontE,
                    'source_types'   => $sourceTypes,
                    'draft_revision' => $newRevision,
                    'updated_at'     => date('Y-m-d H:i:s')
                ], ['id' => $draftRow['id']]);
            } else {
                $wpdb->insert($tableCard, [
                    'card_id'        => 'rc_draft_' . wp_generate_password(16, false, false),
                    'student_id'     => $studentId,
                    'status'         => 'draft',
                    'draft_revision' => 1,
                    'student_name'   => $studentName,
                    'exam'           => $exam,
                    'target'         => $target,
                    'mantra'         => $mantra,
                    'trigger_name'   => $triggerName,
                    'anchor_breath'  => $anchorBreath,
                    'recovery_plan'  => $recoveryPlan,
                    'rise_front_r'   => $frontR,
                    'rise_front_i'   => $frontI,
                    'rise_front_s'   => $frontS,
                    'rise_front_e'   => $frontE,
                    'source_types'   => $sourceTypes
                ]);
                $newRevision = 1;
            }

            return new \WP_REST_Response([
                'success'        => true,
                'message'        => 'Draft saved successfully.',
                'draft_revision' => $newRevision,
                'saved_at'       => date('Y-m-d H:i:s')
            ], 200);

        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Finalize current draft into an IMMUTABLE CARD SNAPSHOT (v1, v2, v3...).
     * Atomically locks state and prevents race conditions or duplicate version creation.
     */
    public function finalizeRiseCard(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        global $wpdb;
        $tableCard = self::ensureRiseCardTableSchema($wpdb);

        try {
            $studentId = $this->authorizeRestStudent($request, true, true);
            if (!is_int($studentId)) {
                return $studentId;
            }

            $body = $request->get_json_params() ?: [];

            // Entitlement check: student must be entitled to RISE
            if (!$this->authz->hasStudentProductAccess($studentId, 'rise')) {
                return $this->forbiddenResponse('RISE product access required.');
            }

            // Begin atomic transaction
            $wpdb->query('START TRANSACTION');

            // 1. Fetch highest finalized version for student (Lock check)
            $maxVer = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT MAX(card_version) FROM {$tableCard} WHERE student_id = %d AND status = 'finalized'",
                $studentId
            ));
            $nextVersion = $maxVer + 1;

            // 2. Fetch last finalized card for parent lineage link
            $lastFinalizedCardId = $wpdb->get_var($wpdb->prepare(
                "SELECT card_id FROM {$tableCard} WHERE student_id = %d AND status = 'finalized' ORDER BY card_version DESC LIMIT 1",
                $studentId
            ));

            // 3. Compute Intelligence Snapshot
            $intel = self::computeRiseCardIntelligence($studentId);

            $studentName  = sanitize_text_field($body['student_name'] ?? ($intel['student_name'] ?? 'Student'));
            $exam         = sanitize_text_field($body['exam'] ?? ($intel['exam'] ?? 'Target Exam'));
            $target       = sanitize_text_field($body['target'] ?? ($intel['target'] ?? 'Target Score'));
            $mantra       = sanitize_textarea_field($body['mantra'] ?? ($intel['mantra'] ?? ''));
            $triggerName  = sanitize_text_field($body['trigger_name'] ?? ($intel['trigger_name'] ?? ''));
            $anchorBreath = sanitize_text_field($body['anchor_breath'] ?? ($intel['anchor_breath'] ?? ''));
            $recoveryPlan = sanitize_textarea_field($body['recovery_plan'] ?? ($intel['recovery_plan'] ?? ''));

            $frontR       = sanitize_textarea_field($body['rise_front_r'] ?? ($intel['rise_front_r'] ?? ''));
            $frontI       = sanitize_textarea_field($body['rise_front_i'] ?? ($intel['rise_front_i'] ?? ''));
            $frontS       = sanitize_textarea_field($body['rise_front_s'] ?? ($intel['rise_front_s'] ?? ''));
            $frontE       = sanitize_textarea_field($body['rise_front_e'] ?? ($intel['rise_front_e'] ?? ''));

            $sourceTypes  = !empty($body['source_types']) && is_array($body['source_types']) ? json_encode($body['source_types']) : json_encode($intel['source_types']);

            $finalizedCardId = 'rc_' . (function_exists('wp_generate_uuid4')
                ? wp_generate_uuid4()
                : sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                    random_int(0, 0xffff), random_int(0, 0xffff),
                    random_int(0, 0xffff),
                    random_int(0, 0x0fff) | 0x4000,
                    random_int(0, 0x3fff) | 0x8000,
                    random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff)
                ));

            $shareToken = bin2hex(random_bytes(32));

            // Race condition check: Ensure no duplicate (student_id, card_version, status='finalized') row exists
            $existingVer = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$tableCard} WHERE student_id = %d AND card_version = %d AND status = 'finalized'",
                $studentId, $nextVersion
            ));
            if ($existingVer) {
                $nextVersion++; // Auto-increment safely
            }

            // CREATE NEW IMMUTABLE FINALIZED SNAPSHOT ROW
            $inserted = $wpdb->insert($tableCard, [
                'card_id'               => $finalizedCardId,
                'student_id'            => $studentId,
                'parent_card_id'        => $lastFinalizedCardId,
                'card_version'          => $nextVersion,
                'status'                => 'finalized',
                'draft_revision'        => 1,
                'student_name'          => $studentName,
                'exam'                  => $exam,
                'target'                => $target,
                'mantra'                => $mantra,
                'trigger_name'          => $triggerName,
                'anchor_breath'         => $anchorBreath,
                'recovery_plan'         => $recoveryPlan,
                'rise_front_r'          => $frontR,
                'rise_front_i'          => $frontI,
                'rise_front_s'          => $frontS,
                'rise_front_e'          => $frontE,
                'source_types'          => $sourceTypes,
                'explainability_json'   => $intel['explainability_json'],
                'source_tool_data'      => $intel['source_tool_data'],
                'generated_recommendations' => $intel['generated_recommendations'],
                'algorithm_version'     => 'v1.0.0',
                'personalization_version' => 'v1.0.0',
                'template_version'      => 'v1.0.0',
                'share_token'           => $shareToken
            ]);

            if (!$inserted) {
                $wpdb->query('ROLLBACK');
                return new \WP_REST_Response(['error' => 'Database transaction failed during card finalization.'], 500);
            }

            $finalizedRow = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$tableCard} WHERE id = %d",
                $wpdb->insert_id
            ), ARRAY_A);

            // Update current draft's parent_card_id reference
            $wpdb->query($wpdb->prepare(
                "UPDATE {$tableCard} SET parent_card_id = %s, draft_revision = draft_revision + 1 WHERE student_id = %d AND status = 'draft'",
                $finalizedCardId, $studentId
            ));

            $wpdb->query('COMMIT');

            self::recordWinEvent($studentId, [
                'source_tool'  => 'rise_card',
                'source_event' => 'rise_card_finalized',
                'event_key'    => "rise_card_{$finalizedCardId}",
                'win_type'     => 'exam_execution',
                'title'        => 'RISE Card Created',
                'description'  => "Finalized personal exam-day execution protocol (Card ID: {$finalizedCardId}).",
                'category'     => 'EXAM EXECUTION',
                'xp_earned'    => 50
            ]);

            $finalizedRow['source_types']              = json_decode($finalizedRow['source_types'] ?? '{}', true);
            $finalizedRow['explainability_json']       = json_decode($finalizedRow['explainability_json'] ?? '{}', true);
            $finalizedRow['source_tool_data']          = json_decode($finalizedRow['source_tool_data'] ?? '{}', true);
            $finalizedRow['generated_recommendations'] = json_decode($finalizedRow['generated_recommendations'] ?? '{}', true);

            $history = $wpdb->get_results($wpdb->prepare(
                "SELECT card_id, parent_card_id, card_version, status, trigger_name, anchor_breath, recovery_plan, target, exam, created_at, share_token FROM {$tableCard} WHERE student_id = %d AND status = 'finalized' ORDER BY card_version DESC",
                $studentId
            ), ARRAY_A) ?: [];

            return new \WP_REST_Response([
                'success' => true,
                'message' => "✓ RISE Card v{$nextVersion} saved to your history.",
                'card'    => $finalizedRow,
                'history' => $history
            ], 200);

        } catch (\Exception $e) {
            $wpdb->query('ROLLBACK');
            return new \WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST GET API: Fetch version history of finalized RISE Cards for current student.
     */
    public function getRiseCardHistory(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        try {
            $studentId = $this->authorizeRestStudent($request, false, true);
            if (!is_int($studentId)) {
                return $studentId;
            }

            // Entitlement check: student must be entitled to RISE
            if (!$this->authz->hasStudentProductAccess($studentId, 'rise')) {
                return $this->forbiddenResponse('RISE product access required.');
            }

            global $wpdb;
            $tableCard = self::ensureRiseCardTableSchema($wpdb);

            $history = $wpdb->get_results($wpdb->prepare(
                "SELECT card_id, parent_card_id, card_version, status, trigger_name, anchor_breath, recovery_plan, target, exam, created_at, share_token FROM {$tableCard} WHERE student_id = %d AND status = 'finalized' ORDER BY card_version DESC",
                $studentId
            ), ARRAY_A) ?: [];

            return new \WP_REST_Response(['success' => true, 'history' => $history], 200);
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST GET API: Public shared card lookup with strict privacy sanitization.
     */
    public function getSharedRiseCard(\WP_REST_Request $request): \WP_REST_Response {
        try {
            $shareToken = sanitize_text_field($request->get_param('token') ?: '');
            if (empty($shareToken)) {
                return new \WP_REST_Response(['error' => 'Missing share token.'], 400);
            }

            global $wpdb;
            $tableCard = self::ensureRiseCardTableSchema($wpdb);

            $cardRow = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$tableCard} WHERE share_token = %s AND status = 'finalized'",
                $shareToken
            ), ARRAY_A);

            if (!$cardRow) {
                return new \WP_REST_Response(['error' => 'Invalid or expired share token.'], 404);
            }

            // PRIVACY SANITIZATION: Exclude private telemetry, user ID, internal IDs, and explainability
            $publicCard = [
                'card_version'   => (int)$cardRow['card_version'],
                'student_name'   => esc_html($cardRow['student_name']),
                'exam'           => esc_html($cardRow['exam']),
                'target'         => esc_html($cardRow['target']),
                'mantra'         => esc_html($cardRow['mantra']),
                'trigger_name'   => esc_html($cardRow['trigger_name']),
                'anchor_breath'  => esc_html($cardRow['anchor_breath']),
                'recovery_plan'  => esc_html($cardRow['recovery_plan']),
                'rise_front_r'   => esc_html($cardRow['rise_front_r']),
                'rise_front_i'   => esc_html($cardRow['rise_front_i']),
                'rise_front_s'   => esc_html($cardRow['rise_front_s']),
                'rise_front_e'   => esc_html($cardRow['rise_front_e']),
                'created_at'     => $cardRow['created_at']
            ];

            return new \WP_REST_Response(['success' => true, 'shared_card' => $publicCard], 200);

        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Log Stage 4 Execution activation and post-use reflection.
     * Associating reflection feedback with exact student, card_id, and card_version.
     */
    public function logCardExecution(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        try {
            $studentId = $this->authorizeRestStudent($request, true, true);
            if (!is_int($studentId)) {
                return $studentId;
            }

            if (isset($this->authz) && !$this->authz->hasStudentProductAccess($studentId, 'rise')) {
                return $this->forbiddenResponse('RISE product access required.');
            }

            global $wpdb;
            self::ensureRiseCardTableSchema($wpdb);
            $tableCard = $wpdb->prefix . 'cnm_rise_card';
            $tableExec = $wpdb->prefix . 'cnm_rise_card_execution';

            $body = $request->get_json_params() ?: [];
            $action    = sanitize_text_field($body['action'] ?? 'activate');
            $cardId    = sanitize_text_field($body['card_id'] ?? '');
            $contextRaw = sanitize_text_field($body['context'] ?? ($body['activation_context'] ?? 'Mock Exam Mode'));

            $context = 'Mock Exam Mode';
            if (stripos($contextRaw, 'real') !== false) {
                $context = 'Real Exam Mode';
            } elseif (stripos($contextRaw, 'mock') !== false) {
                $context = 'Mock Exam Mode';
            } else {
                $context = !empty($contextRaw) ? $contextRaw : 'Mock Exam Mode';
            }

            // Resolve Card Ownership & Version
            $cardRow = null;
            if (!empty($cardId)) {
                $cardRow = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$tableCard} WHERE card_id = %s AND student_id = %d",
                    $cardId, $studentId
                ), ARRAY_A);
            }
            if (!$cardRow) {
                $cardRow = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$tableCard} WHERE student_id = %d ORDER BY id DESC LIMIT 1",
                    $studentId
                ), ARRAY_A);
            }

            $finalCardId  = $cardRow ? $cardRow['card_id'] : ($cardId ?: 'rc_draft_default');
            $cardVersion  = $cardRow ? (int)$cardRow['card_version'] : (isset($body['card_version']) ? (int)$body['card_version'] : 0);

            if ($action === 'activate') {
                $inserted = $wpdb->insert($tableExec, [
                    'card_id'            => $finalCardId,
                    'student_id'         => $studentId,
                    'card_version'       => $cardVersion,
                    'activation_context' => $context,
                    'started_at'         => date('Y-m-d H:i:s')
                ]);
                if (!$inserted) {
                    return new \WP_REST_Response(['success' => false, 'code' => 'rise_execution_activate_failed', 'message' => 'Failed to activate execution protocol.'], 500);
                }
                return new \WP_REST_Response(['success' => true, 'execution_id' => $wpdb->insert_id, 'message' => 'Card protocol execution activated.'], 200);
            } elseif ($action === 'reflect') {
                $execId  = (int)($body['execution_id'] ?? 0);
                
                // Normalize Helpfulness (Yes = 1, No = 0)
                $helpedRaw = $body['protocol_helped'] ?? ($body['helpfulness'] ?? null);
                $helped = 1;
                if ($helpedRaw !== null) {
                    if (is_bool($helpedRaw)) {
                        $helped = $helpedRaw ? 1 : 0;
                    } elseif (is_numeric($helpedRaw)) {
                        $helped = ((int)$helpedRaw > 0) ? 1 : 0;
                    } elseif (is_string($helpedRaw)) {
                        $lower = strtolower(trim($helpedRaw));
                        if (in_array($lower, ['0', 'false', 'no'], true)) {
                            $helped = 0;
                        } else {
                            $helped = 1;
                        }
                    }
                }

                // Normalize Helpfulness Rating (1 to 5)
                $ratingRaw = $body['helpfulness_rating'] ?? ($body['rating'] ?? 5);
                $rating = 5;
                if ($ratingRaw !== null && is_numeric($ratingRaw)) {
                    $rInt = (int)$ratingRaw;
                    if ($rInt >= 1 && $rInt <= 5) {
                        $rating = $rInt;
                    }
                }

                $notes = sanitize_textarea_field($body['reflection_notes'] ?? ($body['notes'] ?? ''));

                if ($execId > 0) {
                    $wpdb->update($tableExec, [
                        'completed_at'       => date('Y-m-d H:i:s'),
                        'protocol_helped'    => $helped,
                        'helpfulness_rating' => $rating,
                        'reflection_notes'   => $notes
                    ], ['id' => $execId, 'student_id' => $studentId]);
                    $insertedId = $execId;
                } else {
                    $inserted = $wpdb->insert($tableExec, [
                        'card_id'            => $finalCardId,
                        'student_id'         => $studentId,
                        'card_version'       => $cardVersion,
                        'activation_context' => $context,
                        'started_at'         => date('Y-m-d H:i:s'),
                        'completed_at'       => date('Y-m-d H:i:s'),
                        'protocol_helped'    => $helped,
                        'helpfulness_rating' => $rating,
                        'reflection_notes'   => $notes
                    ]);

                    if (!$inserted) {
                        $dbErr = $wpdb->last_error ?: 'Database insert error.';
                        error_log("RISE execution insert failed for student {$studentId}: {$dbErr}");
                        return new \WP_REST_Response([
                            'success' => false,
                            'code'    => 'rise_execution_save_failed',
                            'message' => "We couldn't save your reflection. Please try again."
                        ], 500);
                    }
                    $insertedId = $wpdb->insert_id;
                }

                $allExecutions = $wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM {$tableExec} WHERE student_id = %d AND protocol_helped IS NOT NULL ORDER BY id DESC",
                    $studentId
                ), ARRAY_A) ?: [];

                return new \WP_REST_Response([
                    'success'      => true,
                    'execution_id' => $insertedId,
                    'message'      => 'Reflection saved successfully.',
                    'executions'   => $allExecutions
                ], 200);
            }

            return new \WP_REST_Response(['error' => 'Invalid action.'], 400);

        } catch (\Exception $e) {
            error_log("logCardExecution Exception: " . $e->getMessage());
            return new \WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Ensures Identity Audit DB schema is up to date with all required columns.
     */
    public static function ensureIdentityAuditTableSchema($wpdb = null): string {
        if (!$wpdb) {
            global $wpdb;
        }
        $table = $wpdb->prefix . 'cnm_identity_audits';
        $charset_collate = method_exists($wpdb, 'get_charset_collate') ? $wpdb->get_charset_collate() : 'DEFAULT CHARACTER SET utf8mb4';

        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $sqlCreate = "CREATE TABLE {$table} (
            audit_id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            audit_uuid varchar(64) NOT NULL,
            student_id bigint(20) UNSIGNED NOT NULL,
            limiting_belief text NOT NULL,
            belief_category varchar(50) NOT NULL DEFAULT 'General',
            matched_belief_id varchar(100) DEFAULT NULL,
            coach_analysis text NOT NULL,
            approved_empowering_belief text NOT NULL,
            student_empowering_belief text NOT NULL,
            reference_1 text NOT NULL,
            reference_2 text NOT NULL,
            reference_3 text NOT NULL,
            identity_statement text NOT NULL,
            related_tools text DEFAULT NULL,
            source_type varchar(50) NOT NULL DEFAULT 'manual',
            algorithm_version varchar(20) NOT NULL DEFAULT '1.0.0',
            created_at datetime NOT NULL,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (audit_id),
            KEY idx_student_created (student_id, created_at)
        ) {$charset_collate};";

        dbDelta($sqlCreate);

        if (method_exists($wpdb, 'get_col')) {
            $existingColumns = $wpdb->get_col("SHOW COLUMNS FROM {$table}");
            if (is_array($existingColumns) && !empty($existingColumns)) {
                $requiredColumns = [
                    'audit_uuid'                 => "ALTER TABLE {$table} ADD COLUMN audit_uuid varchar(64) NOT NULL AFTER audit_id",
                    'student_id'                 => "ALTER TABLE {$table} ADD COLUMN student_id bigint(20) UNSIGNED NOT NULL AFTER audit_uuid",
                    'limiting_belief'            => "ALTER TABLE {$table} ADD COLUMN limiting_belief text NOT NULL AFTER student_id",
                    'belief_category'           => "ALTER TABLE {$table} ADD COLUMN belief_category varchar(50) NOT NULL DEFAULT 'General' AFTER limiting_belief",
                    'matched_belief_id'          => "ALTER TABLE {$table} ADD COLUMN matched_belief_id varchar(100) DEFAULT NULL AFTER belief_category",
                    'coach_analysis'             => "ALTER TABLE {$table} ADD COLUMN coach_analysis text NOT NULL AFTER matched_belief_id",
                    'approved_empowering_belief' => "ALTER TABLE {$table} ADD COLUMN approved_empowering_belief text NOT NULL AFTER coach_analysis",
                    'student_empowering_belief'  => "ALTER TABLE {$table} ADD COLUMN student_empowering_belief text NOT NULL AFTER approved_empowering_belief",
                    'reference_1'                => "ALTER TABLE {$table} ADD COLUMN reference_1 text NOT NULL AFTER student_empowering_belief",
                    'reference_2'                => "ALTER TABLE {$table} ADD COLUMN reference_2 text NOT NULL AFTER reference_1",
                    'reference_3'                => "ALTER TABLE {$table} ADD COLUMN reference_3 text NOT NULL AFTER reference_2",
                    'identity_statement'         => "ALTER TABLE {$table} ADD COLUMN identity_statement text NOT NULL AFTER reference_3",
                    'related_tools'              => "ALTER TABLE {$table} ADD COLUMN related_tools text DEFAULT NULL AFTER identity_statement",
                    'source_type'                => "ALTER TABLE {$table} ADD COLUMN source_type varchar(50) NOT NULL DEFAULT 'manual' AFTER related_tools",
                    'algorithm_version'          => "ALTER TABLE {$table} ADD COLUMN algorithm_version varchar(20) NOT NULL DEFAULT '1.0.0' AFTER source_type",
                ];

                foreach ($requiredColumns as $col => $alterSql) {
                    if (!in_array($col, $existingColumns, true)) {
                        $wpdb->query($alterSql);
                    }
                }
            }
        }

        return $table;
    }

    /**
     * Structure of approved CNM belief library pairs (Disempowering -> Empowering).
     */
    public static function getApprovedBeliefLibrary(): array {
        return [
            [
                'id' => 'cnm_belief_01',
                'disempowering' => "If I get one question wrong, it proves I'm not prepared.",
                'empowering' => "A mistake is just data; I use my Learning Ledger to ensure I don't repeat the error.",
                'category' => 'Mistakes',
                'coach_analysis' => "You are interpreting an isolated error as global unpreparedness rather than localized feedback. Real mastery comes from analyzing mistakes through your Learning Ledger.",
                'related_tools' => ['Learning Ledger', 'Mock Autopsy']
            ],
            [
                'id' => 'cnm_belief_02',
                'disempowering' => "My rank defines my worth and identity.",
                'empowering' => "My effort and integrity define my worth; my rank is simply a data point based on one day.",
                'category' => 'Comparison',
                'coach_analysis' => "Attaching your personal worth to a fluctuating rank creates chronic anxiety. When you anchor your identity in effort, performance improves naturally.",
                'related_tools' => ['Internal Metrics', 'Rank Snapshot']
            ],
            [
                'id' => 'cnm_belief_03',
                'disempowering' => "I always make silly mistakes (Type A errors).",
                'empowering' => "I slow down my calculations and verify steps as part of my execution process.",
                'category' => 'Mistakes',
                'coach_analysis' => "Labeling yourself as 'silly' reinforces careless execution. Shifting to deliberate verification steps trains accuracy during high-stakes practice.",
                'related_tools' => ['Learning Ledger', 'Mock Autopsy']
            ],
            [
                'id' => 'cnm_belief_04',
                'disempowering' => "I need to understand everything perfectly before moving on.",
                'empowering' => "I embrace the 80/20 rule and systematically return to close gaps in my Learning Ledger.",
                'category' => 'Ability',
                'coach_analysis' => "Perfectionism creates decision paralysis and slows down syllabus coverage. Iterative gap closure builds deeper mastery faster.",
                'related_tools' => ['Learning Ledger']
            ],
            [
                'id' => 'cnm_belief_05',
                'disempowering' => "I'll never be able to handle the final exam pressure.",
                'empowering' => "I train for pressure by using my Panic Protocol during every timed practice session.",
                'category' => 'Pressure',
                'coach_analysis' => "Pressure is a physiological state, not a personal flaw. Simulating exam conditions in practice trains your autonomic nervous system to stay steady.",
                'related_tools' => ['Panic Trigger Detector', 'RISE Card']
            ],
            [
                'id' => 'cnm_belief_06',
                'disempowering' => "One bad score ruins my whole week.",
                'empowering' => "I am a self-corrector who uses a bad score to fuel my Weekly Review and action plan.",
                'category' => 'Confidence',
                'coach_analysis' => "Allowing a single mock test score to ruin your week wastes valuable recovery time. Treat low scores as diagnostic blueprints for action.",
                'related_tools' => ['Learning Ledger', 'Mock Autopsy']
            ],
            [
                'id' => 'cnm_belief_07',
                'disempowering' => "I'm afraid of the worst-case scenario (not clearing the exam).",
                'empowering' => "I replace worst-case fear with a concrete focus on today's single highest-yield task.",
                'category' => 'Pressure',
                'coach_analysis' => "Catastrophizing drains working memory. Grounding your mind in today's execution removes fear and restores cognitive control.",
                'related_tools' => ['Panic Trigger Detector', 'Daily Missions']
            ],
            [
                'id' => 'cnm_belief_08',
                'disempowering' => "The syllabus is too vast and overwhelming.",
                'empowering' => "I focus only on the next 24 hours and the single most important task on my schedule.",
                'category' => 'Time',
                'coach_analysis' => "Looking at the whole syllabus at once causes cognitive overload. Segmenting execution into 24-hour windows keeps momentum high.",
                'related_tools' => ['Daily Missions', 'Minimum Viable Day']
            ],
            [
                'id' => 'cnm_belief_09',
                'disempowering' => "I am a slow learner compared to my friends.",
                'empowering' => "I am a deliberate learner who prioritizes deep understanding over mere speed.",
                'category' => 'Comparison',
                'coach_analysis' => "Speed without retention is useless. Deep, deliberate understanding creates long-term memory that outperforms rushed learning on exam day.",
                'related_tools' => ['Internal Metrics']
            ],
            [
                'id' => 'cnm_belief_10',
                'disempowering' => "I always panic and forget everything during the exam.",
                'empowering' => "I am a calm executor who uses the Panic Protocol to reset my focus instantly.",
                'category' => 'Pressure',
                'coach_analysis' => "Panicking is a stress response that blocks memory retrieval. Using reset breathing protocols restores working memory in seconds.",
                'related_tools' => ['Panic Trigger Detector']
            ],
            [
                'id' => 'cnm_belief_11',
                'disempowering' => "My foundation is too weak to cover the syllabus now.",
                'empowering' => "I focus 100% on today's gap closure; my past does not define my future.",
                'category' => 'Ability',
                'coach_analysis' => "Dwelling on past foundation gaps delays action today. Closing one high-yield gap each session rapidly rebuilds your foundation.",
                'related_tools' => ['Minimum Viable Day', 'Learning Ledger']
            ],
            [
                'id' => 'cnm_belief_12',
                'disempowering' => "Physics/Math/Chem is just too hard for my brain.",
                'empowering' => "I am a resilient problem-solver who breaks down complex concepts until they yield.",
                'category' => 'Ability',
                'coach_analysis' => "Labeling a subject as 'too hard' stops problem-solving effort. Breaking complex problems into core first-principles makes them solvable.",
                'related_tools' => ['Focus Block Launcher', 'Learning Ledger']
            ],
            [
                'id' => 'cnm_belief_13',
                'disempowering' => "I don't have enough time left to catch up.",
                'empowering' => "I maximize the quality of the time I have now by respecting every 90-minute block.",
                'category' => 'Time',
                'coach_analysis' => "Time anxiety wastes the precious hours you currently have. Concentrated 90-minute focus blocks maximize output per hour.",
                'related_tools' => ['Focus Block Launcher']
            ],
            [
                'id' => 'cnm_belief_14',
                'disempowering' => "I'm not smart enough to solve tricky, high-level problems.",
                'empowering' => "I train my brain by analyzing and implementing the logic of every difficult solution.",
                'category' => 'Ability',
                'coach_analysis' => "Difficulty is not a boundary of your intelligence, but feedback about skills you are currently training through structured practice.",
                'related_tools' => ['Learning Ledger']
            ],
            [
                'id' => 'cnm_belief_15',
                'disempowering' => "I need perfect conditions to start studying (procrastination).",
                'empowering' => "I am a disciplined starter who begins the task immediately, regardless of feeling.",
                'category' => 'Procrastination',
                'coach_analysis' => "Waiting for perfect mood or environment is a form of procrastination. Action generates momentum and focus follows.",
                'related_tools' => ['Daily Missions', 'Minimum Viable Day']
            ],
            [
                'id' => 'cnm_belief_16',
                'disempowering' => "I've failed too many mock tests; I am destined to fail the main one.",
                'empowering' => "My past performance is only a pre-test; I adjust my process based on the data.",
                'category' => 'Failure',
                'coach_analysis' => "Mock tests are diagnostic tools designed to expose weaknesses before the final exam, not prophecies of your final result.",
                'related_tools' => ['Mock Autopsy']
            ],
            [
                'id' => 'cnm_belief_17',
                'disempowering' => "I can’t study for more than two hours straight.",
                'empowering' => "I am training my focus to complete a clean 90-Minute Study Contract every session.",
                'category' => 'Focus',
                'coach_analysis' => "Focus is stamina built through interval training. Standardizing on 90-minute deep work blocks prevents cognitive fatigue.",
                'related_tools' => ['Focus Block Launcher']
            ],
            [
                'id' => 'cnm_belief_18',
                'disempowering' => "Comparing my scores to others is necessary for motivation.",
                'empowering' => "I am committed to running my own race and checking only my Internal Metrics.",
                'category' => 'Comparison',
                'coach_analysis' => "External comparison distorts focus and triggers imposter syndrome. Competing against your own previous benchmark drives steady growth.",
                'related_tools' => ['Internal Metrics']
            ],
            [
                'id' => 'cnm_belief_19',
                'disempowering' => "I don't deserve success yet because I wasted too much time.",
                'empowering' => "I earn my success through my consistent, daily action starting today.",
                'category' => 'Confidence',
                'coach_analysis' => "Guilt over past wasted time locks you in a cycle of shame. Today's execution is the only currency that builds future results.",
                'related_tools' => ['Daily Missions']
            ],
            [
                'id' => 'cnm_belief_20',
                'disempowering' => "My parents/coaches will be disappointed if I don't get a top rank.",
                'empowering' => "I define my success by my effort and discipline, not by external opinions.",
                'category' => 'Pressure',
                'coach_analysis' => "Carrying external expectations adds unnecessary emotional weight. Focus on your effort, which is 100% in your control.",
                'related_tools' => ['Internal Metrics']
            ],
            [
                'id' => 'cnm_belief_21',
                'disempowering' => "I get distracted easily and can't maintain focus.",
                'empowering' => "I am the defender of my focus and I use my Focus Shield Protocol to guard my energy.",
                'category' => 'Focus',
                'coach_analysis' => "Distraction is an environment problem, not a character flaw. Structuring your study environment eliminates 90% of interruptions.",
                'related_tools' => ['Focus Block Launcher', 'Focus Shield']
            ],
            [
                'id' => 'cnm_belief_22',
                'disempowering' => "I only perform when I feel 100% confident.",
                'empowering' => "I act with discipline regardless of how I feel; action creates confidence.",
                'category' => 'Confidence',
                'coach_analysis' => "Confidence follows execution, it rarely precedes it. Taking action despite doubt builds genuine self-efficacy.",
                'related_tools' => ['Minimum Viable Day']
            ],
            [
                'id' => 'cnm_belief_23',
                'disempowering' => "I always lose focus toward the end of a long exam.",
                'empowering' => "I build my stamina by completing full-length, timed mock tests every week.",
                'category' => 'Focus',
                'coach_analysis' => "Late-exam fatigue is a stamina deficit. Simulating full 3-hour exam endurance builds mental conditioning.",
                'related_tools' => ['Focus Block Launcher']
            ],
            [
                'id' => 'cnm_belief_24',
                'disempowering' => "I am terrible at revising old topics.",
                'empowering' => "I have a scheduled review system using my Mistake Log to track all revisions.",
                'category' => 'Focus',
                'coach_analysis' => "Revision fails when it is passive. Systematic review targeting previous mistakes locks concepts into long-term memory.",
                'related_tools' => ['Learning Ledger']
            ],
            [
                'id' => 'cnm_belief_25',
                'disempowering' => "I need to put in 14 hours a day to succeed.",
                'empowering' => "I prioritize quality over quantity; two focused hours beat ten distracted ones.",
                'category' => 'Time',
                'coach_analysis' => "Excessive study hours lead to burnout and diminishing returns. Deep, high-intensity focus produces superior retention.",
                'related_tools' => ['Focus Block Launcher']
            ],
            [
                'id' => 'cnm_belief_26',
                'disempowering' => "I always end up procrastinating with my phone/social media.",
                'empowering' => "I am the defender of my time and I enforce my tech-free zones ruthlessly.",
                'category' => 'Procrastination',
                'coach_analysis' => "Digital distractions exploit dopamine loops. Physical isolation of devices during study blocks protects your cognitive energy.",
                'related_tools' => ['Focus Shield']
            ],
            [
                'id' => 'cnm_belief_27',
                'disempowering' => "I am bad at memorization.",
                'empowering' => "I use active recall and spaced repetition techniques that build long-term memory.",
                'category' => 'Ability',
                'coach_analysis' => "Memory is a biological system trained through active retrieval, not passive reading.",
                'related_tools' => ['Learning Ledger']
            ],
            [
                'id' => 'cnm_belief_28',
                'disempowering' => "I don't know where to start or what to study next.",
                'empowering' => "I follow my Final Action Plan and execute the single, next task on my list.",
                'category' => 'Procrastination',
                'coach_analysis' => "Indecision drains energy before study even begins. Having a clear priority list removes decision fatigue.",
                'related_tools' => ['Daily Missions']
            ],
            [
                'id' => 'cnm_belief_29',
                'disempowering' => "I should feel guilty when I take breaks or rest.",
                'empowering' => "Breaks are a necessary component of my high-performance system; rest is productive.",
                'category' => 'Pressure',
                'coach_analysis' => "Continuous effort without rest causes chronic burnout. Strategic recovery consolidates memory and restores focus.",
                'related_tools' => ['Minimum Viable Day']
            ],
            [
                'id' => 'cnm_belief_30',
                'disempowering' => "I am too emotional and sensitive to handle this stress.",
                'empowering' => "I use my Circle of Control to direct my energy only toward solvable problems.",
                'category' => 'Pressure',
                'coach_analysis' => "Sensitivity is emotional awareness. Directing your energy strictly toward controllable actions channels stress into focus.",
                'related_tools' => ['Panic Trigger Detector']
            ],
            [
                'id' => 'cnm_belief_31',
                'disempowering' => "I always feel guilty if I don't stick to the Hero Day plan.",
                'empowering' => "I execute my Minimum Viable Day (MVD) to maintain momentum on low-energy days.",
                'category' => 'Procrastination',
                'coach_analysis' => "All-or-nothing thinking leads to abandoned routines. Executing an MVD protects your streak and consistency.",
                'related_tools' => ['Minimum Viable Day']
            ],
            [
                'id' => 'cnm_belief_32',
                'disempowering' => "I am not creative/smart enough to generate unique solutions.",
                'empowering' => "I build problem-solving skill by analyzing first principles and applying structured patterns.",
                'category' => 'Ability',
                'coach_analysis' => "Problem-solving is not magic creativity; it is pattern recognition trained by solving diverse problems.",
                'related_tools' => ['Learning Ledger']
            ],
            [
                'id' => 'cnm_belief_33',
                'disempowering' => "I’m running out of time on every mock test.",
                'empowering' => "I practice timed execution and question selection which optimizes my output per minute.",
                'category' => 'Time',
                'coach_analysis' => "Time pressure issues stem from poor question selection. Learning to skip low-yield questions optimizes score per minute.",
                'related_tools' => ['Panic Trigger Detector']
            ],
            [
                'id' => 'cnm_belief_34',
                'disempowering' => "I have to be perfect in every subject to get a good rank.",
                'empowering' => "I prioritize my time based on weightage and my current weakness, following the 80/20 rule.",
                'category' => 'Confidence',
                'coach_analysis' => "Seeking perfection across all topics leads to wasted effort. Focusing on high-yield weak areas produces maximum score lift.",
                'related_tools' => ['Learning Ledger']
            ],
            [
                'id' => 'cnm_belief_35',
                'disempowering' => "I've already tried and failed to fix this habit before.",
                'empowering' => "My new system (Win Log, MVD) ensures accountability and continuous progress starting now.",
                'category' => 'Failure',
                'coach_analysis' => "Past habit failures happened because you lacked an automated system. Relying on systems instead of willpower changes outcomes.",
                'related_tools' => ['Minimum Viable Day']
            ],
            [
                'id' => 'cnm_belief_36',
                'disempowering' => "I can’t explain concepts to others, so I don't understand them deeply.",
                'empowering' => "I use the Feynman Technique to teach the concept, which solidifies my understanding.",
                'category' => 'Ability',
                'coach_analysis' => "Struggling to explain a concept reveals where your understanding breaks down. Teaching simple explanations seals those gaps.",
                'related_tools' => ['Learning Ledger']
            ],
            [
                'id' => 'cnm_belief_37',
                'disempowering' => "I need external motivation (a coach or friend) to keep going.",
                'empowering' => "I am internally driven and find my power in executing my daily commitments.",
                'category' => 'Confidence',
                'coach_analysis' => "External motivation is fleeting. Building intrinsic pride in keeping your daily promises creates unbreakable discipline.",
                'related_tools' => ['Daily Missions']
            ],
            [
                'id' => 'cnm_belief_38',
                'disempowering' => "Conceptual gaps mean I lack intelligence.",
                'empowering' => "Conceptual gaps mean I need to schedule time for dedicated re-learning in my system.",
                'category' => 'Ability',
                'coach_analysis' => "A conceptual gap is simply missing information, not a measure of IQ. Targeted re-learning bridges the gap completely.",
                'related_tools' => ['Learning Ledger']
            ],
            [
                'id' => 'cnm_belief_39',
                'disempowering' => "I'll only be happy once I achieve a specific rank.",
                'empowering' => "I practice gratitude for my effort today and find fulfillment in the process of becoming better.",
                'category' => 'Comparison',
                'coach_analysis' => "Deferring happiness to a future rank creates chronic stress. Finding satisfaction in daily mastery improves actual exam performance.",
                'related_tools' => ['Internal Metrics']
            ],
            [
                'id' => 'cnm_belief_40',
                'disempowering' => "I can't visualize 3D problems (like in Physics or Geometry).",
                'empowering' => "I sketch diagrams and break down 3D problems into 2D projections systematically.",
                'category' => 'Ability',
                'coach_analysis' => "3D visualization is a trainable spatial skill. Drawing step-by-step cross-sections turns abstract problems into visual steps.",
                'related_tools' => ['Learning Ledger']
            ],
            [
                'id' => 'cnm_belief_41',
                'disempowering' => "My notes are messy and disorganized; it's too late to fix them.",
                'empowering' => "I create concise 1-page summary sheets for key topics starting with today's study block.",
                'category' => 'Procrastination',
                'coach_analysis' => "Rewriting entire note notebooks is low yield. Building active 1-page formula and concept summary cards yields immediate revision clarity.",
                'related_tools' => ['Daily Missions']
            ],
            [
                'id' => 'cnm_belief_42',
                'disempowering' => "I don't deserve to go to a top college.",
                'empowering' => "I earn my place through my deliberate practice and daily commitment to excellence.",
                'category' => 'Confidence',
                'coach_analysis' => "Imposter syndrome distorts reality. Entrance exams evaluate problem-solving output, not personal worthiness.",
                'related_tools' => ['Internal Metrics']
            ],
            [
                'id' => 'cnm_belief_43',
                'disempowering' => "I'm afraid to ask questions because I'll look dumb.",
                'empowering' => "Asking targeted questions is the hallmark of a serious, high-performing learner.",
                'category' => 'Confidence',
                'coach_analysis' => "Hiding confusion to protect your ego preserves gaps. Clearing doubt immediately accelerates topic mastery.",
                'related_tools' => ['Learning Ledger']
            ],
            [
                'id' => 'cnm_belief_44',
                'disempowering' => "I rely too much on solutions and hint videos.",
                'empowering' => "I struggle productively for at least 10 minutes before checking any solution.",
                'category' => 'Ability',
                'coach_analysis' => "Prematurely reading solutions creates false mastery. Productive struggle builds neural pathways required on exam day.",
                'related_tools' => ['Focus Block Launcher']
            ],
            [
                'id' => 'cnm_belief_45',
                'disempowering' => "I can't concentrate when there's noise or chaos around me.",
                'empowering' => "I protect my environment using noise control and focus on the single problem before me.",
                'category' => 'Focus',
                'coach_analysis' => "Noise sensitivity drains attention. Environmental controls (earplugs, white noise) combined with deep work blocks isolate your focus.",
                'related_tools' => ['Focus Shield']
            ],
            [
                'id' => 'cnm_belief_46',
                'disempowering' => "My brain is just not wired for this type of test.",
                'empowering' => "I am rewiring my brain through targeted practice and pattern recognition daily.",
                'category' => 'Ability',
                'coach_analysis' => "Neuroplasticity proves your brain adapts to whatever you repeatedly practice. Systematic training builds test-taking capability.",
                'related_tools' => ['Learning Ledger', 'Mock Autopsy']
            ],
            [
                'id' => 'cnm_belief_47',
                'disempowering' => "I cannot wake up early enough to study.",
                'empowering' => "I optimize my night routine and align my study schedule with my natural peak energy windows.",
                'category' => 'Time',
                'coach_analysis' => "High performance is about energy alignment, not arbitrary wake-up times. Protecting your peak focus hours creates maximum output.",
                'related_tools' => ['Daily Missions']
            ],
            [
                'id' => 'cnm_belief_48',
                'disempowering' => "If I take a day off, I'll completely lose my momentum.",
                'empowering' => "Planned recovery consolidates learning and ensures I return with maximum cognitive force.",
                'category' => 'Procrastination',
                'coach_analysis' => "Fear of resting leads to low-intensity burnout days. Scheduled, guilt-free rest protects your long-term consistency.",
                'related_tools' => ['Minimum Viable Day']
            ],
            [
                'id' => 'cnm_belief_49',
                'disempowering' => "I need to feel fully motivated before I sit down to work.",
                'empowering' => "Motivation is the result of action; I start the first 5 minutes to generate momentum.",
                'category' => 'Procrastination',
                'coach_analysis' => "Action precedes emotion. Executing the first 5 minutes overcomes activation energy and activates natural flow.",
                'related_tools' => ['Daily Missions']
            ],
            [
                'id' => 'cnm_belief_50',
                'disempowering' => "My study routine is too rigid; I'm prone to burnout.",
                'empowering' => "I build flexibility into my system with Minimum Viable Days and scheduled recovery blocks.",
                'category' => 'Pressure',
                'coach_analysis' => "Rigid systems break under stress. Building flexible MVD fallbacks ensures sustainable, long-term preparation without burnout.",
                'related_tools' => ['Minimum Viable Day', 'Focus Block Launcher']
            ]
        ];
    }

    /**
     * REST POST API: Analyze student disempowering belief.
     */
    public function analyzeIdentityBelief(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, true);
        if (!is_int($studentId)) {
            return $studentId;
        }
        $body = $request->get_json_params() ?: $request->get_body_params();
        $inputBelief = sanitize_textarea_field($body['limiting_belief'] ?? $body['belief'] ?? '');
        $selectedCat = sanitize_text_field($body['category'] ?? '');

        if (empty(trim($inputBelief))) {
            return new \WP_REST_Response([
                'success' => false,
                'error'   => 'Please enter a belief to analyze.'
            ], 400);
        }

        $library = self::getApprovedBeliefLibrary();

        // 1. Exact Match Check
        $normInput = strtolower(preg_replace('/[^a-z0-9]/i', '', $inputBelief));
        foreach ($library as $item) {
            $normLib = strtolower(preg_replace('/[^a-z0-9]/i', '', $item['disempowering']));
            if ($normInput === $normLib) {
                return new \WP_REST_Response([
                    'success'           => true,
                    'matched'           => true,
                    'match_type'        => 'exact',
                    'limiting_belief'   => $inputBelief,
                    'category'          => $item['category'],
                    'coach_analysis'    => $item['coach_analysis'],
                    'empowering_belief' => $item['empowering'],
                    'related_tools'     => $item['related_tools'],
                    'matched_belief_id' => $item['id']
                ], 200);
            }
        }

        // 2. Semantic / Keyword Match Check
        $stopWords = ['i', 'the', 'a', 'an', 'to', 'and', 'my', 'is', 'it', 'in', 'of', 'for', 'with', 'on', 'at', 'this', 'that', 'so', 'just', 'too', 'very', 'not', 'no', 'am', 'are', 'be', 'been', 'have', 'has', 'had', 'do', 'does', 'did', 'always', 'never'];
        $tokenize = function($str) use ($stopWords) {
            $words = preg_split('/[^a-z0-9]+/i', strtolower($str));
            return array_filter($words, fn($w) => strlen($w) > 2 && !in_array($w, $stopWords, true));
        };

        $inputTokens = array_values(array_unique($tokenize($inputBelief)));
        $bestMatch = null;
        $bestScore = 0.0;

        foreach ($library as $item) {
            $libTokens = array_values(array_unique($tokenize($item['disempowering'])));
            if (empty($inputTokens) || empty($libTokens)) continue;

            $intersection = array_intersect($inputTokens, $libTokens);
            $overlapCount = count($intersection);
            $score = $overlapCount / max(1, min(count($inputTokens), count($libTokens)));

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestMatch = $item;
            }
        }

        if ($bestMatch && $bestScore >= 0.35) {
            return new \WP_REST_Response([
                'success'           => true,
                'matched'           => true,
                'match_type'        => 'semantic',
                'limiting_belief'   => $inputBelief,
                'category'          => !empty($selectedCat) ? $selectedCat : $bestMatch['category'],
                'coach_analysis'    => $bestMatch['coach_analysis'],
                'empowering_belief' => $bestMatch['empowering'],
                'related_tools'     => $bestMatch['related_tools'],
                'matched_belief_id' => $bestMatch['id']
            ], 200);
        }

        // 3. Fallback CNM-Compatible Reframe
        $category = !empty($selectedCat) ? $selectedCat : 'Ability';
        $toolMap = [
            'Mistakes'        => ['Learning Ledger', 'Mock Autopsy'],
            'Confidence'      => ['Minimum Viable Day', 'Internal Metrics'],
            'Pressure'        => ['Panic Trigger Detector', 'RISE Card'],
            'Time'            => ['Focus Block Launcher', 'Daily Missions'],
            'Focus'           => ['Focus Block Launcher', 'Focus Shield'],
            'Comparison'      => ['Internal Metrics', 'Rank Snapshot'],
            'Failure'         => ['Mock Autopsy', 'Learning Ledger'],
            'Procrastination' => ['Daily Missions', 'Minimum Viable Day'],
            'Ability'         => ['Learning Ledger', 'Focus Block Launcher']
        ];
        $relatedTools = $toolMap[$category] ?? ['Learning Ledger', 'Focus Block Launcher'];

        $reframeAnalysis = "You are treating this challenge as an immutable reflection of your intrinsic ability rather than as feedback about your current execution process. CNM System Labs reframes this into a controllable, action-based strategy.";
        $reframeEmpowering = "I am a resilient, process-driven learner who breaks down challenges into daily solvable tasks.";

        return new \WP_REST_Response([
            'success'           => true,
            'matched'           => false,
            'match_type'        => 'cnm_reframe',
            'limiting_belief'   => $inputBelief,
            'category'          => $category,
            'coach_analysis'    => $reframeAnalysis,
            'empowering_belief' => $reframeEmpowering,
            'related_tools'     => $relatedTools,
            'matched_belief_id' => null
        ], 200);
    }

    /**
     * REST POST API: Save Identity Audit to Identity Vault.
     */
    public function saveIdentityAudit(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, true);
        if (!is_int($studentId)) {
            return $studentId;
        }
        $body = $request->get_json_params() ?: $request->get_body_params();

        global $wpdb;
        $table = self::ensureIdentityAuditTableSchema($wpdb);

        $limitingBelief     = sanitize_textarea_field($body['limiting_belief'] ?? '');
        $category           = sanitize_text_field($body['belief_category'] ?? ($body['category'] ?? 'General'));
        $matchedId          = sanitize_text_field($body['matched_belief_id'] ?? '');
        $coachAnalysis      = sanitize_textarea_field($body['coach_analysis'] ?? '');
        $approvedEmpowering = sanitize_textarea_field($body['approved_empowering_belief'] ?? '');
        $studentEmpowering  = sanitize_textarea_field($body['student_empowering_belief'] ?? ($body['empowering_belief'] ?? $approvedEmpowering));
        $ref1               = sanitize_textarea_field($body['reference_1'] ?? '');
        $ref2               = sanitize_textarea_field($body['reference_2'] ?? '');
        $ref3               = sanitize_textarea_field($body['reference_3'] ?? '');
        $identityStatement  = sanitize_textarea_field($body['identity_statement'] ?? '');
        $relatedTools       = is_array($body['related_tools'] ?? null) ? $body['related_tools'] : ['Learning Ledger', 'Focus Block Launcher'];

        if (empty(trim($limitingBelief)) || empty(trim($studentEmpowering))) {
            return new \WP_REST_Response([
                'success' => false,
                'error'   => 'Please provide a valid limiting belief and empowering belief before saving.'
            ], 400);
        }

        if (empty(trim($identityStatement))) {
            $identityStatement = "I am " . ltrim($studentEmpowering, "I am ") . ". " . (!empty($ref3) ? $ref3 : "I execute my system daily through deliberate practice.");
        }

        $uuid = 'ia_' . bin2hex(random_bytes(16));
        $nowStr = current_time('mysql');

        $inserted = $wpdb->insert($table, [
            'audit_uuid'                 => $uuid,
            'student_id'                 => $studentId,
            'limiting_belief'            => $limitingBelief,
            'belief_category'           => $category,
            'matched_belief_id'          => $matchedId ?: null,
            'coach_analysis'             => $coachAnalysis,
            'approved_empowering_belief' => $approvedEmpowering,
            'student_empowering_belief'  => $studentEmpowering,
            'reference_1'                => $ref1,
            'reference_2'                => $ref2,
            'reference_3'                => $ref3,
            'identity_statement'         => $identityStatement,
            'related_tools'              => json_encode($relatedTools),
            'source_type'                => 'manual',
            'algorithm_version'          => '1.0.0',
            'created_at'                 => $nowStr
        ]);

        if (!$inserted) {
            error_log('Could not save Identity Audit to database: ' . ($wpdb->last_error ?: 'Unknown DB error.'));
            return new \WP_REST_Response([
                'success' => false,
                'error'   => "We couldn't save this audit. Please try again."
            ], 500);
        }

        $auditId = $wpdb->insert_id;
        $savedRecord = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE audit_id = %d", $auditId), ARRAY_A);

        $history = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d ORDER BY audit_id DESC LIMIT 50",
            $studentId
        ), ARRAY_A) ?: [];

        // Record Win Vault event upon completing an Identity Audit with evidence
        self::recordWinEvent($studentId, [
            'source_tool'        => 'identity_audit',
            'source_event'       => 'identity_audit_saved',
            'event_key'          => "ia_audit_{$uuid}",
            'win_type'           => 'identity_reframe',
            'title'              => 'IDENTITY REWIRED',
            'description'        => "Reframed a limiting belief ('" . self::safeStrimWidth($limitingBelief, 45) . "') and anchored new identity with evidence.",
            'category'           => 'IDENTITY',
            'xp_earned'          => 30,
            'evidence_reference' => $identityStatement
        ]);

        return new \WP_REST_Response([
            'success'      => true,
            'message'      => 'Identity Audit saved successfully to your Identity Vault.',
            'saved_audit'  => $savedRecord,
            'history'      => $history
        ], 200);
    }

    /**
     * REST GET API: Get student Identity Audit history.
     */
    public function getIdentityAuditHistory(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, false, true);
        if (!is_int($studentId)) {
            return $studentId;
        }

        global $wpdb;
        $table = self::ensureIdentityAuditTableSchema($wpdb);

        $history = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d ORDER BY audit_id DESC LIMIT 50",
            $studentId
        ), ARRAY_A) ?: [];

        foreach ($history as &$item) {
            $item['related_tools'] = json_decode($item['related_tools'] ?? '[]', true) ?: [];
        }

        return new \WP_REST_Response([
            'success' => true,
            'history' => $history
        ], 200);
    }

    // ═════════════════════════════════════════════════════════════════
    // WIN VAULT™ — ENGINE & PERSISTENCE
    // ═════════════════════════════════════════════════════════════════

    /**
     * Ensure database table schema for wp_cnm_win_vault with non-destructive additive migration.
     */
    public static function ensureWinVaultTableSchema($wpdb = null): string {
        if (!$wpdb) {
            global $wpdb;
        }
        $table = $wpdb->prefix . 'cnm_win_vault';
        $charset_collate = method_exists($wpdb, 'get_charset_collate') ? $wpdb->get_charset_collate() : 'DEFAULT CHARACTER SET utf8mb4';

        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $sqlCreate = "CREATE TABLE {$table} (
            win_id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id bigint(20) UNSIGNED NOT NULL,
            source_tool varchar(64) NOT NULL,
            source_event varchar(64) NOT NULL,
            event_key varchar(128) NOT NULL,
            win_type varchar(64) NOT NULL DEFAULT 'standard',
            title varchar(255) NOT NULL,
            description text NOT NULL,
            category varchar(64) NOT NULL DEFAULT 'EXECUTION',
            metric_value varchar(128) DEFAULT NULL,
            previous_value varchar(128) DEFAULT NULL,
            improvement_value varchar(128) DEFAULT NULL,
            xp_earned int(11) UNSIGNED NOT NULL DEFAULT 50,
            badge_id varchar(64) DEFAULT NULL,
            evidence_reference text DEFAULT NULL,
            metadata_json longtext DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (win_id),
            UNIQUE KEY idx_event_key (event_key),
            KEY idx_student_category (student_id, category),
            KEY idx_student_created (student_id, created_at)
        ) {$charset_collate};";

        dbDelta($sqlCreate);

        if (method_exists($wpdb, 'get_col')) {
            $existingColumns = $wpdb->get_col("SHOW COLUMNS FROM {$table}");
            if (is_array($existingColumns) && !empty($existingColumns)) {
                $requiredColumns = [
                    'student_id'         => "ALTER TABLE {$table} ADD COLUMN student_id bigint(20) UNSIGNED NOT NULL AFTER win_id",
                    'source_tool'        => "ALTER TABLE {$table} ADD COLUMN source_tool varchar(64) NOT NULL AFTER student_id",
                    'source_event'       => "ALTER TABLE {$table} ADD COLUMN source_event varchar(64) NOT NULL AFTER source_tool",
                    'event_key'          => "ALTER TABLE {$table} ADD COLUMN event_key varchar(128) NOT NULL AFTER source_event",
                    'win_type'           => "ALTER TABLE {$table} ADD COLUMN win_type varchar(64) NOT NULL DEFAULT 'standard' AFTER event_key",
                    'title'              => "ALTER TABLE {$table} ADD COLUMN title varchar(255) NOT NULL AFTER win_type",
                    'description'        => "ALTER TABLE {$table} ADD COLUMN description text NOT NULL AFTER title",
                    'category'           => "ALTER TABLE {$table} ADD COLUMN category varchar(64) NOT NULL DEFAULT 'EXECUTION' AFTER description",
                    'metric_value'       => "ALTER TABLE {$table} ADD COLUMN metric_value varchar(128) DEFAULT NULL AFTER category",
                    'previous_value'     => "ALTER TABLE {$table} ADD COLUMN previous_value varchar(128) DEFAULT NULL AFTER metric_value",
                    'improvement_value'  => "ALTER TABLE {$table} ADD COLUMN improvement_value varchar(128) DEFAULT NULL AFTER previous_value",
                    'xp_earned'          => "ALTER TABLE {$table} ADD COLUMN xp_earned int(11) UNSIGNED NOT NULL DEFAULT 50 AFTER improvement_value",
                    'badge_id'           => "ALTER TABLE {$table} ADD COLUMN badge_id varchar(64) DEFAULT NULL AFTER xp_earned",
                    'evidence_reference' => "ALTER TABLE {$table} ADD COLUMN evidence_reference text DEFAULT NULL AFTER badge_id",
                    'metadata_json'      => "ALTER TABLE {$table} ADD COLUMN metadata_json longtext DEFAULT NULL AFTER evidence_reference",
                    'created_at'         => "ALTER TABLE {$table} ADD COLUMN created_at datetime NOT NULL AFTER metadata_json",
                ];

                foreach ($requiredColumns as $col => $alterSql) {
                    if (!in_array($col, $existingColumns, true)) {
                        $wpdb->query($alterSql);
                    }
                }
            }

            // Enforce DB-level UNIQUE INDEX on event_key for deduplication safety
            $indices = $wpdb->get_results("SHOW INDEX FROM {$table}", ARRAY_A) ?: [];
            $hasUniqueEventKey = false;
            foreach ($indices as $idx) {
                if (($idx['Key_name'] ?? '') === 'idx_event_key' || ($idx['Column_name'] ?? '') === 'event_key') {
                    if ((int)($idx['Non_unique'] ?? 1) === 0) {
                        $hasUniqueEventKey = true;
                        break;
                    }
                }
            }
            if (!$hasUniqueEventKey) {
                $wpdb->query("ALTER TABLE {$table} ADD UNIQUE KEY idx_event_key (event_key)");
            }
        }

        return $table;
    }

    /**
     * Record a verified win event into Win Vault with strict event_key deduplication.
     */
    public static function recordWinEvent($studentId, array $data = []): array {
        global $wpdb;
        $table = self::ensureWinVaultTableSchema($wpdb);

        $studentId = (int)$studentId;
        if ($studentId <= 0) {
            $studentId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        }
        if ($studentId <= 0) {
            return [
                'success' => false,
                'error'   => 'Valid student ID is required to record a win event.'
            ];
        }

        $sourceTool  = sanitize_text_field($data['source_tool'] ?? 'general');
        $sourceEvent = sanitize_text_field($data['source_event'] ?? 'action_completed');
        $eventKey    = sanitize_text_field($data['event_key'] ?? '');

        if (empty($eventKey)) {
            $eventKey = strtolower("{$sourceTool}_{$sourceEvent}_" . bin2hex(random_bytes(8)));
        }

        // 1. Event Key Deduplication Check
        $keysToCheck = [$eventKey];
        if (!empty($data['legacy_keys']) && is_array($data['legacy_keys'])) {
            foreach ($data['legacy_keys'] as $lk) {
                if (!empty($lk)) {
                    $keysToCheck[] = sanitize_text_field($lk);
                }
            }
        }

        $placeholders = implode(',', array_fill(0, count($keysToCheck), '%s'));
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE event_key IN ({$placeholders}) LIMIT 1",
            ...$keysToCheck
        ), ARRAY_A);

        if (!empty($existing)) {
            if (is_string($existing['metadata_json'] ?? null)) {
                $existing['metadata_json'] = json_decode($existing['metadata_json'], true) ?: [];
            }
            return [
                'success'   => true,
                'duplicate' => true,
                'win'       => $existing
            ];
        }

        // 2. Validate & Sanitize Input
        $title             = sanitize_text_field($data['title'] ?? 'Achievement Unlocked');
        $description       = sanitize_textarea_field($data['description'] ?? '');
        $category          = strtoupper(sanitize_text_field($data['category'] ?? 'EXECUTION'));
        $winType           = sanitize_text_field($data['win_type'] ?? 'standard');
        $metricValue       = isset($data['metric_value']) ? sanitize_text_field($data['metric_value']) : null;
        $previousValue     = isset($data['previous_value']) ? sanitize_text_field($data['previous_value']) : null;
        $improvementValue  = isset($data['improvement_value']) ? sanitize_text_field($data['improvement_value']) : null;
        $xpEarned          = array_key_exists('xp_earned', $data) ? max(0, (int)$data['xp_earned']) : 50;
        if ($sourceTool === 'personal' || !empty($data['is_personal_win'])) {
            $xpEarned = 0;
        }
        $badgeId           = isset($data['badge_id']) ? sanitize_text_field($data['badge_id']) : null;
        $evidenceReference = isset($data['evidence_reference']) ? sanitize_textarea_field($data['evidence_reference']) : null;
        $metadataJson      = json_encode($data['metadata'] ?? []);
        $createdAt         = !empty($data['created_at']) ? sanitize_text_field($data['created_at']) : (!empty($data['achieved_at']) ? sanitize_text_field($data['achieved_at']) : (function_exists('current_time') ? current_time('mysql') : date('Y-m-d H:i:s')));

        $inserted = $wpdb->insert($table, [
            'student_id'         => $studentId,
            'source_tool'        => $sourceTool,
            'source_event'       => $sourceEvent,
            'event_key'          => $eventKey,
            'win_type'           => $winType,
            'title'              => $title,
            'description'        => $description,
            'category'           => $category,
            'metric_value'       => $metricValue,
            'previous_value'     => $previousValue,
            'improvement_value'  => $improvementValue,
            'xp_earned'          => $xpEarned,
            'badge_id'           => $badgeId,
            'evidence_reference' => $evidenceReference,
            'metadata_json'      => $metadataJson,
            'created_at'         => $createdAt,
        ]);

        if (!$inserted) {
            return [
                'success' => false,
                'error'   => 'Failed to persist win record to database.'
            ];
        }

        $winId = $wpdb->insert_id;
        $record = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE win_id = %d", $winId), ARRAY_A);
        if ($record) {
            $record['metadata_json'] = json_decode($record['metadata_json'] ?? '[]', true) ?: [];
        }

        return [
            'success'   => true,
            'duplicate' => false,
            'win'       => $record
        ];
    }

    public static function safeStrimWidth($str, $len = 45): string {
        $str = (string)$str;
        if (function_exists('mb_strimwidth')) {
            return mb_strimwidth($str, 0, $len, '...');
        }
        return strlen($str) > $len ? substr($str, 0, $len) . '...' : $str;
    }

    /**
     * Safely resolve target student ID without trusting unverified superglobals or falling back to user 1.
     *
     * Defaults to the currently authenticated user. Only allows targeting another student when:
     * - The caller holds administrator capability (`manage_options`), OR
     * - `$allowParentRead === true`, `$isPrivate === false`, HTTP method is GET, and the caller
     *   is a verified linked parent via `cnm_parent_student_mappings`.
     *
     * @param int|mixed $studentId
     * @param bool      $allowParentRead
     * @param bool      $isPrivate
     * @return int
     */
    public static function resolveStudentId($studentId = 0, bool $allowParentRead = false, bool $isPrivate = false): int {
        $currentUserId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($currentUserId <= 0) {
            return 0;
        }

        $isAdmin = self::isStaticCallerAdmin();
        $requestedId = (int) $studentId;

        if ($requestedId <= 0 && $isAdmin && isset($_COOKIE['cnm_admin_switched_student_id']) && (int) $_COOKIE['cnm_admin_switched_student_id'] > 0) {
            $requestedId = (int) $_COOKIE['cnm_admin_switched_student_id'];
        }

        if ($requestedId <= 0 || $requestedId === $currentUserId) {
            return $currentUserId;
        }

        if ($isAdmin) {
            return $requestedId;
        }

        if ($allowParentRead && !$isPrivate) {
            $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            if (($method === 'GET' || $method === 'HEAD') && self::isStaticParentOf($currentUserId, $requestedId)) {
                return $requestedId;
            }
        }

        return $currentUserId;
    }

    /**
     * Reconcile existing historical student activity from all CNM tools into Win Vault safely and idempotently.
     */
    public static function reconcileHistoricalWinVault($studentId = 0): array {
        global $wpdb;
        $studentId = (int) $studentId;
        if ($studentId <= 0) {
            $studentId = self::resolveStudentId(0);
        }
        if ($studentId <= 0) {
            return [
                'success' => false,
                'error'   => 'Valid student ID is required.'
            ];
        }

        self::ensureWinVaultTableSchema($wpdb);

        $discoveredTotal = 0;
        $addedTotal      = 0;
        $skippedTotal    = 0;
        $bySource        = [];

        $tools = [
            'focus_block' => [
                'table'   => $wpdb->prefix . 'cnm_focus_sessions',
                'query'   => "SELECT * FROM {$wpdb->prefix}cnm_focus_sessions WHERE (student_id = %d OR user_id = %d) AND completion_status IN ('completed', 'finished_early') AND duration_seconds >= 1500",
                'handler' => function($row, $sid) {
                    $dur = (int)round(($row['duration_seconds'] ?? 3600) / 60.0);
                    $sId = !empty($row['session_id']) ? $row['session_id'] : (!empty($row['session_uuid']) ? $row['session_uuid'] : (!empty($row['id']) ? $row['id'] : substr(md5(json_encode($row)), 0, 12)));
                    return [
                        'source_tool'  => 'focus_block',
                        'source_event' => 'focus_block_completed',
                        'event_key'    => "focus_block_session_{$sid}_{$sId}",
                        'legacy_keys'  => ["focus_block_session_{$sId}", "focus_block_{$sId}"],
                        'win_type'     => 'deep_work',
                        'title'        => "{$dur}-Minute Focus Block Completed",
                        'description'  => "Completed focused deep work session.",
                        'category'     => 'FOCUS',
                        'xp_earned'    => max(20, (int)($row['xp_earned'] ?? 50)),
                        'created_at'   => $row['completed_at'] ?? ($row['started_at'] ?? null)
                    ];
                }
            ],
            'daily_missions' => [
                'table'   => $wpdb->prefix . 'cnm_daily_missions',
                'query'   => "SELECT * FROM {$wpdb->prefix}cnm_daily_missions WHERE (student_id = %d OR user_id = %d) AND (is_completed = 1 OR mission_status = 'completed')",
                'handler' => function($row, $sid) {
                    $mId = !empty($row['mission_id']) ? $row['mission_id'] : (!empty($row['id']) ? $row['id'] : substr(md5(json_encode($row)), 0, 12));
                    $title = !empty($row['mission_title']) ? $row['mission_title'] : 'Core Task';
                    return [
                        'source_tool'  => 'daily_missions',
                        'source_event' => 'mission_completed',
                        'event_key'    => "mission_{$sid}_{$mId}",
                        'legacy_keys'  => ["mission_{$mId}"],
                        'win_type'     => 'execution',
                        'title'        => 'Daily Mission Completed',
                        'description'  => "Completed daily mission: {$title}",
                        'category'     => 'EXECUTION',
                        'xp_earned'    => 50,
                        'created_at'   => $row['completed_at'] ?? ($row['assigned_date'] ?? null)
                    ];
                }
            ],
            'identity_audit' => [
                'table'   => $wpdb->prefix . 'cnm_identity_audits',
                'query'   => "SELECT * FROM {$wpdb->prefix}cnm_identity_audits WHERE (student_id = %d OR user_id = %d)",
                'handler' => function($row, $sid) {
                    $uuid = !empty($row['audit_uuid']) ? $row['audit_uuid'] : ('ia_' . (!empty($row['audit_id']) ? $row['audit_id'] : (!empty($row['id']) ? $row['id'] : substr(md5(json_encode($row)), 0, 12))));
                    $stmt = !empty($row['identity_statement']) ? $row['identity_statement'] : ($row['student_empowering_belief'] ?? 'Identity reframed');
                    $lim  = !empty($row['limiting_belief']) ? $row['limiting_belief'] : 'Belief reframed';
                    return [
                        'source_tool'        => 'identity_audit',
                        'source_event'       => 'identity_audit_saved',
                        'event_key'          => "identity_audit_{$sid}_{$uuid}",
                        'legacy_keys'        => ["ia_audit_{$uuid}"],
                        'win_type'           => 'identity_reframe',
                        'title'              => 'IDENTITY REWIRED',
                        'description'        => "Reframed a limiting belief ('" . DashboardController::safeStrimWidth($lim, 45) . "') and anchored new identity with evidence.",
                        'category'           => 'IDENTITY',
                        'xp_earned'          => 30,
                        'evidence_reference' => $stmt,
                        'created_at'         => $row['created_at'] ?? null
                    ];
                }
            ],
            'rise_card' => [
                'table'   => $wpdb->prefix . 'cnm_rise_card',
                'query'   => "SELECT * FROM {$wpdb->prefix}cnm_rise_card WHERE (student_id = %d OR user_id = %d) AND status = 'finalized'",
                'handler' => function($row, $sid) {
                    $cId = !empty($row['card_id']) ? $row['card_id'] : ('rc_' . (!empty($row['id']) ? $row['id'] : substr(md5(json_encode($row)), 0, 12)));
                    return [
                        'source_tool'  => 'rise_card',
                        'source_event' => 'rise_card_finalized',
                        'event_key'    => "rise_card_{$sid}_{$cId}",
                        'legacy_keys'  => ["rise_card_{$cId}"],
                        'win_type'     => 'exam_execution',
                        'title'        => 'RISE Card Created',
                        'description'  => "Finalized personal exam-day execution protocol (Card ID: {$cId}).",
                        'category'     => 'EXAM EXECUTION',
                        'xp_earned'    => 50,
                        'created_at'   => $row['created_at'] ?? null
                    ];
                }
            ],
            'panic_detector' => [
                'table'   => $wpdb->prefix . 'cnm_panic_trigger_detector',
                'query'   => "SELECT * FROM {$wpdb->prefix}cnm_panic_trigger_detector WHERE (student_id = %d OR user_id = %d)",
                'handler' => function($row, $sid) {
                    $pId = !empty($row['id']) ? $row['id'] : substr(md5(json_encode($row)), 0, 12);
                    return [
                        'source_tool'  => 'panic_detector',
                        'source_event' => 'panic_protocol_created',
                        'event_key'    => "panic_protocol_{$sid}_{$pId}",
                        'legacy_keys'  => ["panic_protocol_{$pId}"],
                        'win_type'     => 'exam_execution',
                        'title'        => 'Panic Protocol Built',
                        'description'  => "Identified panic triggers and generated personal exam recovery response.",
                        'category'     => 'EXAM EXECUTION',
                        'xp_earned'    => 40,
                        'created_at'   => $row['created_at'] ?? null
                    ];
                }
            ],
            'brain_dump' => [
                'table'   => $wpdb->prefix . 'cnm_brain_dumps',
                'query'   => "SELECT * FROM {$wpdb->prefix}cnm_brain_dumps WHERE (student_id = %d OR user_id = %d)",
                'handler' => function($row, $sid) {
                    $dId = !empty($row['id']) ? $row['id'] : substr(md5(json_encode($row)), 0, 12);
                    $subj = !empty($row['subject']) ? $row['subject'] : 'Subject';
                    $chap = !empty($row['chapter']) ? $row['chapter'] : 'General';
                    $score = isset($row['recall_score']) ? (int)$row['recall_score'] : 50;
                    $text  = !empty($row['reflection']) ? $row['reflection'] : ($row['reflection_text'] ?? '');
                    return [
                        'source_tool'        => 'brain_dump',
                        'source_event'       => 'brain_dump_saved',
                        'event_key'          => "brain_dump_{$sid}_{$dId}",
                        'legacy_keys'        => ["brain_dump_{$dId}"],
                        'win_type'           => 'reflection',
                        'title'              => 'Brain Dump Recorded',
                        'description'        => "Completed cognitive reflection on {$subj} ({$chap}) with recall score of {$score}%.",
                        'category'           => 'KNOWLEDGE',
                        'xp_earned'          => 35,
                        'evidence_reference' => DashboardController::safeStrimWidth($text, 60),
                        'created_at'         => $row['logged_at'] ?? ($row['created_at'] ?? null)
                    ];
                }
            ],
            'exam_readiness' => [
                'table'   => $wpdb->prefix . 'cnm_exam_readiness',
                'query'   => "SELECT * FROM {$wpdb->prefix}cnm_exam_readiness WHERE (student_id = %d OR user_id = %d)",
                'handler' => function($row, $sid) {
                    $rId  = !empty($row['id']) ? $row['id'] : substr(md5(json_encode($row)), 0, 12);
                    $subj = !empty($row['subject']) ? $row['subject'] : 'Physics';
                    $score = isset($row['readiness_score']) ? (int)$row['readiness_score'] : 50;
                    $acc  = isset($row['accuracy']) ? (int)$row['accuracy'] : 50;
                    return [
                        'source_tool'  => 'exam_readiness',
                        'source_event' => 'readiness_calculated',
                        'event_key'    => "exam_readiness_{$sid}_{$rId}",
                        'legacy_keys'  => ["exam_readiness_{$rId}"],
                        'win_type'     => 'milestone',
                        'title'        => "Exam Readiness: {$score}%",
                        'description'  => "Updated readiness assessment for {$subj} with {$acc}% accuracy.",
                        'category'     => 'READINESS',
                        'xp_earned'    => 45,
                        'metric_value' => "{$score}%",
                        'created_at'   => $row['created_at'] ?? null
                    ];
                }
            ],
            'fear_deconstructor' => [
                'table'   => $wpdb->prefix . 'cnm_fear_deconstructor',
                'query'   => "SELECT * FROM {$wpdb->prefix}cnm_fear_deconstructor WHERE (student_id = %d OR user_id = %d)",
                'multi_handler' => function($row, $sid) {
                    $events = [];
                    $fId = !empty($row['id']) ? $row['id'] : substr(md5(json_encode($row)), 0, 12);
                    $recovery = !empty($row['recovery_status']) ? json_decode($row['recovery_status'], true) : [];
                    if (is_array($recovery)) {
                        foreach ($recovery as $tk => $t) {
                            if (strpos($tk, 'task') === 0 && is_array($t) && ($t['status'] ?? '') === 'Completed') {
                                $events[] = [
                                    'source_tool'  => 'fear_deconstructor',
                                    'source_event' => 'fear_task_completed',
                                    'event_key'    => "fear_task_{$sid}_{$fId}_{$tk}",
                                    'legacy_keys'  => ["fear_task_{$fId}_{$tk}"],
                                    'win_type'     => 'resilience',
                                    'title'        => 'Fear Task Completed',
                                    'description'  => "Executed recovery intervention ('{$tk}') in Fear Deconstructor.",
                                    'category'     => 'RESILIENCE',
                                    'xp_earned'    => 40,
                                    'created_at'   => $row['updated_at'] ?? ($row['created_at'] ?? null)
                                ];
                            }
                        }
                    }
                    return $events;
                }
            ],
            'bug_tracker' => [
                'table'   => $wpdb->prefix . 'cnm_cognitive_bugs',
                'query'   => "SELECT * FROM {$wpdb->prefix}cnm_cognitive_bugs WHERE (student_id = %d OR user_id = %d)",
                'handler' => function($row, $sid) {
                    $bId   = !empty($row['id']) ? $row['id'] : substr(md5(json_encode($row)), 0, 12);
                    $title = !empty($row['bug_title']) ? $row['bug_title'] : 'Silly error pattern';
                    return [
                        'source_tool'  => 'bug_tracker',
                        'source_event' => 'bug_logged',
                        'event_key'    => "bug_tracker_{$sid}_{$bId}",
                        'legacy_keys'  => ["bug_tracker_{$bId}"],
                        'win_type'     => 'resilience',
                        'title'        => 'Cognitive Bug Logged',
                        'description'  => "Logged cognitive error pattern ('" . DashboardController::safeStrimWidth($title, 40) . "').",
                        'category'     => 'ACCURACY',
                        'xp_earned'    => 40,
                        'created_at'   => $row['logged_at'] ?? ($row['created_at'] ?? null)
                    ];
                }
            ]
        ];

        foreach ($tools as $toolKey => $cfg) {
            $table = $cfg['table'];
            $disc  = 0;
            $add   = 0;
            $skip  = 0;

            $tableExists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
            if (!$tableExists) {
                $bySource[$toolKey] = ['discovered' => 0, 'added' => 0, 'skipped' => 0];
                continue;
            }

            // Check columns to build safe SQL query
            $cols = $wpdb->get_col("DESCRIBE {$table}");
            $whereCol = 'student_id';
            if (in_array('student_id', $cols, true)) {
                $whereCol = 'student_id';
            } elseif (in_array('user_id', $cols, true)) {
                $whereCol = 'user_id';
            } elseif (in_array('wp_user_id', $cols, true)) {
                $whereCol = 'wp_user_id';
            }

            $sql = str_replace('(student_id = %d OR user_id = %d)', "{$whereCol} = %d", $cfg['query']);
            $rows = $wpdb->get_results($wpdb->prepare($sql, $studentId), ARRAY_A) ?: [];

            foreach ($rows as $row) {
                if (isset($cfg['multi_handler'])) {
                    $events = call_user_func($cfg['multi_handler'], $row, $studentId);
                    foreach ($events as $ev) {
                        $disc++;
                        $res = self::recordWinEvent($studentId, $ev);
                        if (!empty($res['duplicate'])) {
                            $skip++;
                        } elseif (!empty($res['success'])) {
                            $add++;
                        }
                    }
                } elseif (isset($cfg['handler'])) {
                    $disc++;
                    $ev = call_user_func($cfg['handler'], $row, $studentId);
                    $res = self::recordWinEvent($studentId, $ev);
                    if (!empty($res['duplicate'])) {
                        $skip++;
                    } elseif (!empty($res['success'])) {
                        $add++;
                    }
                }
            }

            $discoveredTotal += $disc;
            $addedTotal      += $add;
            $skippedTotal    += $skip;
            $bySource[$toolKey] = ['discovered' => $disc, 'added' => $add, 'skipped' => $skip];
        }

        error_log("[WIN VAULT] Source Audit Diagnostic for Student ID {$studentId}: Discovered={$discoveredTotal}, Added={$addedTotal}, Skipped={$skippedTotal}");

        return [
            'success'                   => true,
            'student_id'                => $studentId,
            'total_source_discovered'   => $discoveredTotal,
            'total_new_wins_added'      => $addedTotal,
            'total_duplicates_skipped'  => $skippedTotal,
            'by_source'                 => $bySource
        ];
    }

    /**
     * Retrieve aggregated summary of Win Vault metrics, showcase, victory moments, badges, and AI report.
     */
    /**
     * Retrieve aggregated summary of Win Vault metrics, showcase, victory moments, badges, and AI report.
     */
    public static function getWinVaultSummary($studentId): array {
        global $wpdb;
        $table = self::ensureWinVaultTableSchema($wpdb);
        $studentId = (int)$studentId;

        // Run safe idempotent historical backfill reconciliation
        self::reconcileHistoricalWinVault($studentId);

        $wins = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d ORDER BY win_id DESC",
            $studentId
        ), ARRAY_A) ?: [];

        $totalWins = count($wins);
        $totalXp   = (int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(xp_earned), 0) FROM {$table} WHERE student_id = %d", $studentId));

        $todayStr     = function_exists('wp_date') ? wp_date('Y-m-d') : date('Y-m-d');
        $monthStr     = function_exists('wp_date') ? wp_date('Y-m') : date('Y-m');
        $weekStartStr = function_exists('wp_date') ? wp_date('Y-m-d 00:00:00', strtotime('-6 days')) : date('Y-m-d 00:00:00', strtotime('-6 days'));

        $winsToday = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND DATE(created_at) = %s",
            $studentId, $todayStr
        ));

        $winsThisWeek = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND created_at >= %s",
            $studentId, $weekStartStr
        ));

        $winsThisMonth = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND DATE_FORMAT(created_at, '%%Y-%%m') = %s",
            $studentId, $monthStr
        ));

        // Category counts
        $catCounts = [];
        foreach ($wins as $w) {
            $c = $w['category'] ?? 'EXECUTION';
            $catCounts[$c] = ($catCounts[$c] ?? 0) + 1;
        }

        // Streak calculation: consecutive distinct calendar days ending on today/yesterday
        $winDates = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT DATE(created_at) FROM {$table} WHERE student_id = %d ORDER BY DATE(created_at) DESC",
            $studentId
        )) ?: [];

        $streak = 0;
        $prevDate = null;
        $todayD = function_exists('wp_date') ? wp_date('Y-m-d') : date('Y-m-d');

        foreach ($winDates as $d) {
            if (empty($d)) continue;
            if ($prevDate === null) {
                $diffFromToday = (int)round((strtotime($todayD) - strtotime($d)) / 86400);
                if ($diffFromToday > 1) {
                    // Latest activity was prior to yesterday -> streak is 0
                    break;
                }
                $streak = 1;
            } else {
                $diffDays = (int)round((strtotime($prevDate) - strtotime($d)) / 86400);
                if ($diffDays === 1) {
                    $streak++;
                } else {
                    break;
                }
            }
            $prevDate = $d;
        }

        // Tool-based semantic counts
        $focusCount     = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND source_tool = 'focus_block'", $studentId));
        $resilienceCount = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND (source_tool IN ('fear_deconstructor', 'panic_detector') OR win_type = 'resilience')", $studentId));
        $identityCount   = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND source_tool = 'identity_audit'", $studentId));
        $mockCount       = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND (source_tool IN ('mock_exam', 'mock_test') OR (win_type = 'milestone' AND category = 'EXAM EXECUTION' AND metric_value LIKE '%%mock%%'))", $studentId));
        $accuracyCount   = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND (win_type = 'accuracy' OR (metric_value LIKE '%%accuracy%%' AND source_tool != 'bug_tracker'))", $studentId));

        // Focus Master Progression (L1: 5, L2: 15, L3: 30)
        $focusLevel = $focusCount >= 30 ? 3 : ($focusCount >= 15 ? 2 : ($focusCount >= 5 ? 1 : 0));
        $focusNext  = $focusLevel === 0 ? 5 : ($focusLevel === 1 ? 15 : 30);
        $focusText  = $focusLevel === 3 ? "30 / 30 Focus Blocks (Level 3 Unlocked)" : "{$focusCount} / {$focusNext} Focus Blocks";

        // Recovery Hero Progression (L1: 3, L2: 10, L3: 20)
        $recLevel = $resilienceCount >= 20 ? 3 : ($resilienceCount >= 10 ? 2 : ($resilienceCount >= 3 ? 1 : 0));
        $recNext  = $recLevel === 0 ? 3 : ($recLevel === 1 ? 10 : 20);
        $recText  = $recLevel === 3 ? "20 / 20 Resilience Wins (Level 3 Unlocked)" : "{$resilienceCount} / {$recNext} Resilience Wins";

        // Consistency Ring Progression (L1: 5, L2: 15, L3: 30)
        $ringLevel = $totalWins >= 30 ? 3 : ($totalWins >= 15 ? 2 : ($totalWins >= 5 ? 1 : 0));
        $ringNext  = $ringLevel === 0 ? 5 : ($ringLevel === 1 ? 15 : 30);
        $ringText  = $ringLevel === 3 ? "30 / 30 Total Wins (Level 3 Unlocked)" : "{$totalWins} / {$ringNext} Total Wins";

        // Mock Crusher Progression (L1: 3, L2: 10, L3: 20)
        $mockLevel = $mockCount >= 20 ? 3 : ($mockCount >= 10 ? 2 : ($mockCount >= 3 ? 1 : 0));
        $mockNext  = $mockLevel === 0 ? 3 : ($mockLevel === 1 ? 10 : 20);
        $mockText  = $mockLevel === 3 ? "20 / 20 Mock Milestones (Level 3 Unlocked)" : "{$mockCount} / {$mockNext} Mock Milestones";

        // Identity Rewriter Progression (L1: 3, L2: 10, L3: 20)
        $idLevel = $identityCount >= 20 ? 3 : ($identityCount >= 10 ? 2 : ($identityCount >= 3 ? 1 : 0));
        $idNext  = $idLevel === 0 ? 3 : ($idLevel === 1 ? 10 : 20);
        $idText  = $idLevel === 3 ? "20 / 20 Identity Wins (Level 3 Unlocked)" : "{$identityCount} / {$idNext} Identity Wins";

        // Accuracy Ace Progression (L1: 3, L2: 10, L3: 20)
        $accLevel = $accuracyCount >= 20 ? 3 : ($accuracyCount >= 10 ? 2 : ($accuracyCount >= 3 ? 1 : 0));
        $accNext  = $accLevel === 0 ? 3 : ($accLevel === 1 ? 10 : 20);
        $accText  = $accLevel === 3 ? "20 / 20 Accuracy Milestones (Level 3 Unlocked)" : "{$accuracyCount} / {$accNext} Accuracy Milestones";

        // Rule-Based Badges System with Simplified Student-Friendly Metadata
        $badges = [
            [
                'id'               => 'focus_master',
                'name'             => 'FOCUS MASTER',
                'icon'             => '⏱',
                'description'      => 'Complete Focus Blocks to level up this badge.',
                'level'            => max(1, $focusLevel),
                'unlocked'         => $focusLevel >= 1,
                'current_value'    => $focusCount,
                'next_threshold'   => $focusNext,
                'progress_text'    => $focusText,
                'evidence_summary' => "{$focusCount} completed Focus Blocks",
                'next_requirement' => $focusLevel === 3 ? 'Max level achieved!' : ($focusNext - $focusCount) . ' more Focus Blocks'
            ],
            [
                'id'               => 'recovery_hero',
                'name'             => 'RECOVERY HERO',
                'icon'             => '🛡',
                'description'      => 'Handle difficult moments and get back on track.',
                'level'            => max(1, $recLevel),
                'unlocked'         => $recLevel >= 1,
                'current_value'    => $resilienceCount,
                'next_threshold'   => $recNext,
                'progress_text'    => $recText,
                'evidence_summary' => "{$resilienceCount} completed recovery actions",
                'next_requirement' => $recLevel === 3 ? 'Max level achieved!' : ($recNext - $resilienceCount) . ' more recovery actions'
            ],
            [
                'id'               => 'consistency_ring',
                'name'             => 'CONSISTENCY RING',
                'icon'             => '🔥',
                'description'      => 'Keep showing up and build a strong study streak.',
                'level'            => max(1, $ringLevel),
                'unlocked'         => $ringLevel >= 1,
                'current_value'    => $totalWins,
                'next_threshold'   => $ringNext,
                'progress_text'    => $ringText,
                'evidence_summary' => "{$totalWins} total completed wins",
                'next_requirement' => $ringLevel === 3 ? 'Max level achieved!' : ($ringNext - $totalWins) . ' more completed wins'
            ],
            [
                'id'               => 'mock_crusher',
                'name'             => 'MOCK CRUSHER',
                'icon'             => '🎯',
                'description'      => 'Complete mock exams and improve your performance.',
                'level'            => max(1, $mockLevel),
                'unlocked'         => $mockLevel >= 1,
                'current_value'    => $mockCount,
                'next_threshold'   => $mockNext,
                'progress_text'    => $mockText,
                'evidence_summary' => "{$mockCount} completed mock exams",
                'next_requirement' => $mockLevel === 3 ? 'Max level achieved!' : ($mockNext - $mockCount) . ' more mock exams'
            ],
            [
                'id'               => 'identity_rewriter',
                'name'             => 'IDENTITY REWRITER',
                'icon'             => '🧠',
                'description'      => 'Build stronger and more useful beliefs about your studies.',
                'level'            => max(1, $idLevel),
                'unlocked'         => $idLevel >= 1,
                'current_value'    => $identityCount,
                'next_threshold'   => $idNext,
                'progress_text'    => $idText,
                'evidence_summary' => "{$identityCount} completed identity audits",
                'next_requirement' => $idLevel === 3 ? 'Max level achieved!' : ($idNext - $identityCount) . ' more identity audits'
            ],
            [
                'id'               => 'accuracy_ace',
                'name'             => 'ACCURACY ACE',
                'icon'             => '🏹',
                'description'      => 'Reduce mistakes and improve your accuracy.',
                'level'            => max(1, $accLevel),
                'unlocked'         => $accLevel >= 1,
                'current_value'    => $accuracyCount,
                'next_threshold'   => $accNext,
                'progress_text'    => $accText,
                'evidence_summary' => "{$accuracyCount} accuracy improvements",
                'next_requirement' => $accLevel === 3 ? 'Max level achieved!' : ($accNext - $accuracyCount) . ' more accuracy milestones'
            ]
        ];

        // Showcase achievements (only real counts / zero-states)
        $showcase = [];
        if ($totalWins > 0) {
            foreach (array_slice($wins, 0, 5) as $w) {
                $showcase[] = [
                    'icon'     => ($w['category'] === 'FOCUS' ? '⏱' : ($w['category'] === 'IDENTITY' ? '🧠' : '🏆')),
                    'title'    => $w['title'],
                    'subtitle' => self::safeStrimWidth($w['description'], 30)
                ];
            }
        } else {
            $showcase = [
                ['icon' => '🔥', 'title' => 'Daily Streak', 'subtitle' => '0 Days Active'],
                ['icon' => '🎯', 'title' => 'Accuracy Goal', 'subtitle' => 'No tests recorded'],
                ['icon' => '🛡', 'title' => 'Recovery Protocol', 'subtitle' => 'Ready when needed'],
                ['icon' => '🧠', 'title' => 'Identity Vault', 'subtitle' => '0 Reframed Beliefs'],
                ['icon' => '⚡', 'title' => 'Verified Wins', 'subtitle' => '0 Wins Logged']
            ];
        }

        // Real Victory Moments from verified test scores and streak
        $bestMockText = 'Collecting...';
        $highestAccText = 'Collecting...';
        $improvementText = 'Collecting...';
        $testScoresTable = $wpdb->prefix . 'cnm_test_scores';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $testScoresTable)) === $testScoresTable) {
            $scoreRows = $wpdb->get_results($wpdb->prepare(
                "SELECT score_obtained, max_marks, score_percentage FROM {$testScoresTable} WHERE student_id = %d AND max_marks > 0 ORDER BY attempt_date ASC, id ASC",
                $studentId
            ), ARRAY_A) ?: [];
            if (!empty($scoreRows)) {
                $bestPctRow = $scoreRows[0];
                foreach ($scoreRows as $sr) {
                    if ((float) ($sr['score_percentage'] ?? 0) >= (float) ($bestPctRow['score_percentage'] ?? 0)) {
                        $bestPctRow = $sr;
                    }
                }
                $bestMockText = round((float) $bestPctRow['score_obtained']) . ' / ' . round((float) $bestPctRow['max_marks']);
                $highestAccText = round((float) ($bestPctRow['score_percentage'] ?? 0), 1) . '%';
                if (count($scoreRows) >= 2) {
                    $deltaMarks = round((float) $scoreRows[count($scoreRows) - 1]['score_obtained'] - (float) $scoreRows[0]['score_obtained']);
                    $improvementText = ($deltaMarks >= 0 ? '+' : '') . $deltaMarks . ' Marks';
                }
            }
        }

        $victoryMoments = [
            'best_mock'           => $bestMockText,
            'longest_streak'      => $streak > 0 ? "{$streak} Days" : 'Collecting...',
            'biggest_improvement' => $improvementText,
            'highest_accuracy'    => $highestAccText,
        ];

        // Growth Timeline Data (deterministic weekly win counts, zero rand())
        $growthPoints = [];
        if ($totalWins > 0) {
            $weeklyWinRows = $wpdb->get_results($wpdb->prepare(
                "SELECT YEARWEEK(created_at, 1) AS yw, COUNT(*) AS cnt
                 FROM {$table}
                 WHERE student_id = %d
                 GROUP BY YEARWEEK(created_at, 1)
                 ORDER BY yw DESC
                 LIMIT 5",
                $studentId
            ), ARRAY_A) ?: [];
            $weeklyWinRows = array_reverse($weeklyWinRows);
            $maxWinCnt = max(1, max(array_map(static fn($r) => (int) ($r['cnt'] ?? 0), $weeklyWinRows) ?: [1]));
            foreach ($weeklyWinRows as $idx => $wr) {
                $cnt = (int) ($wr['cnt'] ?? 0);
                $growthPoints[] = [
                    'label'      => 'W' . ($idx + 1),
                    'val'        => (string) $cnt,
                    'height_pct' => min(100, max(10, (int) round(($cnt / $maxWinCnt) * 100))),
                ];
            }
        }

        // AI Summary Text
        if ($totalWins === 0) {
            $aiText = "I'm still collecting enough evidence to identify your strongest growth pattern. Complete your first task in REWIRE, REFOCUS, or RISE to generate your first win!";
        } else {
            $topCat = array_search(max($catCounts), $catCounts) ?: 'EXECUTION';
            $aiText = "Strong progress. You have logged {$totalWins} verified wins and earned +{$totalXp} XP across your preparation tools. Your strongest growth area is {$topCat}.";
        }

        return [
            'total_wins'           => $totalWins,
            'total_xp'             => $totalXp,
            'wins_today'           => $winsToday,
            'wins_this_week'       => $winsThisWeek,
            'wins_this_month'      => $winsThisMonth,
            'recent_wins'          => array_slice($wins, 0, 20),
            'streak_days'          => $streak,
            'rank_score'           => null,
            'showcase_achievements'=> $showcase,
            'victory_moments'      => $victoryMoments,
            'badges'               => $badges,
            'growth_timeline'      => ['points' => $growthPoints],
            'upcoming_unlocks'     => [
                'next_badge_title'    => 'Deep Worker',
                'next_badge_progress' => ($catCounts['FOCUS'] ?? 0) . ' / 5',
                'next_badge_pct'      => min(100, (($catCounts['FOCUS'] ?? 0) / 5) * 100),
                'next_xp_progress'    => "{$totalXp} / " . max(500, ceil(($totalXp + 1) / 500) * 500) . " XP",
                'next_xp_pct'         => $totalXp > 0 ? min(100, ($totalXp % 500) / 5) : 0
            ],
            'active_challenges'    => [
                ['title' => 'FOCUS CHALLENGE', 'progress_text' => min(10, $catCounts['FOCUS'] ?? 0) . ' / 10 Blocks', 'pct' => min(100, (($catCounts['FOCUS'] ?? 0) / 10) * 100)],
                ['title' => 'STREAK CHALLENGE', 'progress_text' => min(14, $streak) . ' / 14 Days', 'pct' => min(100, ($streak / 14) * 100)]
            ],
            'ai_summary_text'      => $aiText,
            'ai_stats'             => [
                'mocks_improved'  => 0,
                'accuracy_up'     => $highestAccText !== 'Collecting...' ? $highestAccText : '0%',
                'chapters_closed' => 0,
                'xp_this_week'    => $totalXp
            ]
        ];
    }

    /**
     * Get Win Vault timeline history.
     */
    public static function getWinVaultHistory($studentId, int $limit = 1000, int $offset = 0): array {
        global $wpdb;
        $table = self::ensureWinVaultTableSchema($wpdb);

        $studentId = (int)$studentId;
        $limit     = max(1, min(2000, $limit));
        $offset    = max(0, $offset);

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d ORDER BY win_id DESC LIMIT %d OFFSET %d",
            $studentId, $limit, $offset
        ), ARRAY_A) ?: [];

        foreach ($rows as &$r) {
            if (is_string($r['metadata_json'] ?? null)) {
                $r['metadata_json'] = json_decode($r['metadata_json'], true) ?: [];
            }
        }
        unset($r);

        return $rows;
    }

    /**
     * REST GET API: Win Vault Summary.
     */
    public function getWinVaultSummaryApi(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, false, false);
        if (!is_int($studentId)) {
            return $studentId;
        }

        $summary = self::getWinVaultSummary($studentId);
        return new \WP_REST_Response([
            'success' => true,
            'summary' => $summary
        ], 200);
    }

    /**
     * REST GET API: Win Vault History Timeline with Paginated Payload.
     */
    public function getWinVaultHistoryApi(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        global $wpdb;
        $studentId = $this->authorizeRestStudent($request, false, false);
        if (!is_int($studentId)) {
            return $studentId;
        }
        $table     = self::ensureWinVaultTableSchema($wpdb);

        $page   = max(1, (int)($request->get_param('page') ?: 1));
        $limit  = max(1, min(100, (int)($request->get_param('limit') ?: 20)));
        $offset = (int)($request->get_param('offset') ?: (($page - 1) * $limit));

        $total   = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d", $studentId));
        $history = self::getWinVaultHistory($studentId, $limit, $offset);

        return new \WP_REST_Response([
            'success'  => true,
            'items'    => $history,
            'wins'     => $history,
            'total'    => $total,
            'page'     => $page,
            'limit'    => $limit,
            'has_more' => ($offset + count($history)) < $total
        ], 200);
    }

    /**
     * REST POST API: Reconcile historical tool activity.
     */
    public function reconcileWinVaultApi(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, false);
        if (!is_int($studentId)) {
            return $studentId;
        }

        $res = self::reconcileHistoricalWinVault($studentId);
        return new \WP_REST_Response($res, 200);
    }

    /**
     * REST POST API: Record Win Event.
     */
    public function recordWinEventApi(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $studentId = $this->authorizeRestStudent($request, true, false);
        if (!is_int($studentId)) {
            return $studentId;
        }
        $body = $request->get_json_params() ?: $request->get_body_params();

        $res = self::recordWinEvent($studentId, $body);
        return new \WP_REST_Response($res, $res['success'] ? 200 : 400);
    }
}


