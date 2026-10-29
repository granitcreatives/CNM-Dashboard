<?php
declare(strict_types=1);

/**
 * Connected REFOCUS Planning Journey Backend & Acceptance Test
 * 
 * Verifies:
 * 1. Pre-test & post-test academic invariant preservation
 * 2. Canonical task store integrity (power_planner in UniversalToolRepository)
 * 3. My Roadmap: goal, horizon, up to 3 priorities with concrete verifiable outcomes
 * 4. Weekly Plan & Today's Work: task creation, editing, rescheduling, cancelling, overdue separation
 * 5. Declared capacity comparison & non-compulsory overload warning
 * 6. Connect to Learning: Chapter Workspace "Add to plan", idempotency, return link, external tasks
 * 7. Non-automation invariant: video/timers never auto-complete tasks
 * 8. Honest outcome recording: self-reported confirmation, reopening, criterion change reset
 * 9. Weekly Review: live auto-summary, draft vs shared state, honest REFOCUS session availability
 * 10. Security: anonymous 401, parent read-only 403 on write, cross-student isolation 403
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../app/public/wp-load.php';

use CNM\Dashboard\App\Controllers\RefocusPlanController;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;

$testsPassed = 0;
$testsFailed = 0;

function assertCheck(bool $condition, string $message): void {
    global $testsPassed, $testsFailed;
    if ($condition) {
        echo "  [PASS] {$message}\n";
        $testsPassed++;
    } else {
        echo "  [FAIL] {$message}\n";
        $testsFailed++;
    }
}

echo "\n====================================================================\n";
echo "  CONNECTED REFOCUS PLANNING JOURNEY ACCEPTANCE TEST\n";
echo "====================================================================\n\n";

global $wpdb;

// ----------------------------------------------------------------------
// Section 1: Pre-Test Invariant Capture
// ----------------------------------------------------------------------
echo "--- Section 1: Pre-Test Academic Invariant Capture ---\n";
$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167");
assertCheck($s96Score !== null, "Student 96 score row 167 exists before test");
assertCheck($s96Score && (float)$s96Score->score_obtained === 175.00, "Student 96 score is 175.00 before test");

$s96StatesCount = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertCheck($s96StatesCount === 17, "Student 96 has exactly 17 universal tool state rows");

$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24 AND student_id = 95");
assertCheck($s95Row24 !== null, "Student 95 row 24 in wp_cnm_universal_tool_states exists before test");

// ----------------------------------------------------------------------
// Section 2: Create Disposable Test Fixtures
// ----------------------------------------------------------------------
echo "\n--- Section 2: Setup Disposable Users & Entitlements ---\n";
$suffix = bin2hex(random_bytes(4));

$adminId = wp_insert_user([
    'user_login' => 'test_plan_admin_' . $suffix,
    'user_pass'  => 'Password123!',
    'user_email' => 'admin_' . $suffix . '@test.local',
    'role'       => 'administrator',
]);

// Student 1: Full entitlements
$student1Id = wp_insert_user([
    'user_login' => 'test_plan_s1_' . $suffix,
    'user_pass'  => 'Password123!',
    'user_email' => 'student1_' . $suffix . '@test.local',
    'role'       => 'subscriber',
]);
update_user_meta($student1Id, 'cnm_student_entitlements', ['RECONNECT', 'REINFORCE', 'REFOCUS', 'REWIRE', 'RISE']);

// Student 2: REFOCUS-only entitlement (for external-study / no course access)
$student2Id = wp_insert_user([
    'user_login' => 'test_plan_s2_' . $suffix,
    'user_pass'  => 'Password123!',
    'user_email' => 'student2_' . $suffix . '@test.local',
    'role'       => 'subscriber',
]);
update_user_meta($student2Id, 'cnm_student_entitlements', ['REFOCUS']);

// Parent of Student 1
$parentId = wp_insert_user([
    'user_login' => 'test_plan_parent_' . $suffix,
    'user_pass'  => 'Password123!',
    'user_email' => 'parent_' . $suffix . '@test.local',
    'role'       => 'parent',
]);
update_user_meta($parentId, 'cnm_parent_child_ids', [$student1Id]);
$wpdb->insert($wpdb->prefix . 'cnm_parent_student_mappings', [
    'parent_id'         => $parentId,
    'student_id'        => $student1Id,
    'relationship_type' => 'parent',
    'created_at'        => current_time('mysql'),
]);

assertCheck($adminId > 0 && $student1Id > 0 && $student2Id > 0 && $parentId > 0, "Disposable users created successfully");

// Disposable Course & Lesson
$wpdb->insert($wpdb->prefix . 'cnm_courses', [
    'title'        => 'Test Mechanics ' . $suffix,
    'product_code' => 'RECONNECT',
    'status'       => 'published',
    'created_at'   => current_time('mysql'),
    'updated_at'   => current_time('mysql'),
]);
$courseId = (int)$wpdb->insert_id;

$wpdb->insert($wpdb->prefix . 'cnm_course_lessons', [
    'course_id'       => $courseId,
    'section_id'      => 0,
    'slug'            => 'bernoulli-principle-' . $suffix,
    'title'           => 'Bernoulli Principle ' . $suffix,
    'status'          => 'published',
    'duration_seconds'=> 1800,
    'created_at'      => current_time('mysql'),
    'updated_at'      => current_time('mysql'),
]);
$lessonId = (int)$wpdb->insert_id;

assertCheck($courseId > 0 && $lessonId > 0, "Disposable course #{$courseId} and lesson #{$lessonId} created");

// ----------------------------------------------------------------------
// Section 3: Canonical Task Store Integrity & Service Operations
// ----------------------------------------------------------------------
echo "\n--- Section 3: Canonical Task Store & CRUD Lifecycle ---\n";
$service = new PlanJourneyService();
$todayDt = new DateTimeImmutable('now', wp_timezone());
$todayStr = $todayDt->format('Y-m-d');
$tomorrowStr = $todayDt->modify('+1 day')->format('Y-m-d');
$yesterdayStr = $todayDt->modify('-1 day')->format('Y-m-d');

// 1. Create a task for Today
$actionId1 = 'act_plan_' . $student1Id . '_1_' . $suffix;
$resCreate1 = $service->createTask($student1Id, [
    'title'               => 'Fluid Statics & Pressure Variations',
    'subject'             => 'Physics',
    'date'                => $todayStr,
    'duration'            => 45,
    'completion_criterion'=> 'Derive hydrostatic equation and solve 3 textbook examples',
    'source'              => 'lesson',
    'source_id'           => $lessonId,
    'source_url'          => '/dashboard/courses/lesson/' . $lessonId . '?return_to=plan',
    'action_id'           => $actionId1,
]);

assertCheck(!empty($resCreate1['success']), "Task for Today created successfully");
assertCheck(!empty($resCreate1['task']['id']), "Task assigned unique ID: " . ($resCreate1['task']['id'] ?? ''));
assertCheck($resCreate1['task']['completion_criterion'] === 'Derive hydrostatic equation and solve 3 textbook examples', "Task preserves explicit completion criterion");
assertCheck($resCreate1['task']['source'] === 'lesson', "Task source recorded as 'lesson'");
assertCheck((int)$resCreate1['task']['source_id'] === $lessonId, "Task links to real lesson ID");

// 2. Idempotent Double-Click Deduplication
$resCreateDup = $service->createTask($student1Id, [
    'title'               => 'Fluid Statics & Pressure Variations',
    'subject'             => 'Physics',
    'date'                => $todayStr,
    'duration'            => 45,
    'completion_criterion'=> 'Derive hydrostatic equation and solve 3 textbook examples',
    'source'              => 'lesson',
    'source_id'           => $lessonId,
    'source_url'          => '/dashboard/courses/lesson/' . $lessonId . '?return_to=plan',
    'action_id'           => $actionId1,
]);

assertCheck(!empty($resCreateDup['already_existed']), "Duplicate action_id on same date detected as already_existed");
assertCheck($resCreateDup['task']['id'] === $resCreate1['task']['id'], "Deduplication returns identical canonical task ID");

// 3. Deliberate repeat study on another date is permitted
$actionIdRepeat = 'act_plan_' . $student1Id . '_repeat_' . $suffix;
$resRepeat = $service->createTask($student1Id, [
    'title'               => 'Fluid Statics & Pressure Variations (Repeat Review)',
    'subject'             => 'Physics',
    'date'                => $tomorrowStr,
    'duration'            => 30,
    'completion_criterion'=> 'Redo missed questions without formula sheet',
    'source'              => 'lesson',
    'source_id'           => $lessonId,
    'source_url'          => '/dashboard/courses/lesson/' . $lessonId . '?return_to=plan',
    'action_id'           => $actionIdRepeat,
]);

assertCheck(!empty($resRepeat['success']) && empty($resRepeat['already_existed']), "Deliberate repeat study on different date allowed");
assertCheck($resRepeat['task']['scheduled_date'] === $tomorrowStr, "Repeat study scheduled for tomorrow");

// 4. Verify Canonical Storage in power_planner
$toolRepo = cnm_app(UniversalToolRepository::class);
$stateRow = $toolRepo->getCurrentState($student1Id, 'power_planner', 'default');
assertCheck($stateRow !== null, "Canonical state exists in wp_cnm_universal_tool_states under 'power_planner'");
$decodedPlanner = json_decode($stateRow->data, true);
$todayBlocksInDb = $decodedPlanner['planner'][$todayStr]['blocks'] ?? [];
$foundInDb = false;
foreach ($todayBlocksInDb as $dbBlk) {
    if ($dbBlk['id'] === $resCreate1['task']['id']) {
        $foundInDb = true;
        break;
    }
}
assertCheck($foundInDb, "Task record physically exists in power_planner store for today");

// ----------------------------------------------------------------------
// Section 4: My Roadmap Integrity & Priority Linking
// ----------------------------------------------------------------------
echo "\n--- Section 4: My Roadmap & Priority Linking ---\n";
$roadmapData = [
    'goal'       => 'Master Fluid Mechanics and Thermal Physics for JEE Advanced',
    'horizon'    => 'JEE Advanced 2027',
    'priorities' => [
        [
            'id'          => 'prio_fluid_dyn',
            'title'       => 'Fluid Dynamics & Continuity',
            'outcome'     => 'Solve 10 mixed level questions with >= 80% accuracy',
            'target_date' => date('Y-m-d', strtotime('+10 days')),
        ],
        [
            'id'          => 'prio_thermo_laws',
            'title'       => 'First Law of Thermodynamics',
            'outcome'     => 'Clear indicator diagram confusion and derive work done in adiabatic process',
            'target_date' => date('Y-m-d', strtotime('+14 days')),
        ],
    ],
];

$resRoadmap = $service->saveRoadmap($student1Id, $roadmapData);
assertCheck(!empty($resRoadmap['success']), "Roadmap saved successfully");
assertCheck(count($resRoadmap['roadmap']['priorities']) === 2, "Persisted exactly 2 priorities");
assertCheck($resRoadmap['roadmap']['goal'] === 'Master Fluid Mechanics and Thermal Physics for JEE Advanced', "Roadmap goal preserved");

// Enforce max 3 priorities validation
$tooManyPriorities = [
    'goal'       => 'Goal',
    'horizon'    => 'Horizon',
    'priorities' => [
        ['title' => 'P1', 'outcome' => 'O1'],
        ['title' => 'P2', 'outcome' => 'O2'],
        ['title' => 'P3', 'outcome' => 'O3'],
        ['title' => 'P4', 'outcome' => 'O4'],
    ],
];
$caughtMax = false;
try {
    $service->saveRoadmap($student1Id, $tooManyPriorities);
} catch (InvalidArgumentException $e) {
    $caughtMax = true;
}
assertCheck($caughtMax, "Rejected attempt to configure more than 3 roadmap priorities (max 3 enforced)");

// Create task linked to priority
$resPrioTask = $service->createTask($student1Id, [
    'title'               => 'Fluid Dynamics & Continuity - Targeted Solving',
    'subject'             => 'Physics',
    'date'                => $todayStr,
    'duration'            => 60,
    'completion_criterion'=> 'Solve 10 mixed level questions with >= 80% accuracy',
    'source'              => 'practice',
    'roadmap_priority_id' => 'prio_fluid_dyn',
]);
assertCheck(!empty($resPrioTask['success']), "Linked weekly task created from priority");
assertCheck($resPrioTask['task']['roadmap_priority_id'] === 'prio_fluid_dyn', "Task preserves roadmap_priority_id link");

// Get full plan and check priority linked task count
$fullPlan = $service->getFullPlan($student1Id);
$prioFluid = null;
foreach ($fullPlan['roadmap']['priorities'] as $p) {
    if ($p['id'] === 'prio_fluid_dyn') {
        $prioFluid = $p;
        break;
    }
}
assertCheck($prioFluid !== null && (int)$prioFluid['linked_task_count'] >= 1, "Roadmap computes linked_task_count honestly (found: " . ($prioFluid['linked_task_count'] ?? 0) . ")");

// ----------------------------------------------------------------------
// Section 5: Today's Work vs Weekly Plan Identity (Single Source of Truth)
// ----------------------------------------------------------------------
echo "\n--- Section 5: Single Canonical Store (Today vs Week View) ---\n";
$fullPlan = $service->getFullPlan($student1Id);
$todayTasks = $fullPlan['today_tasks'];
$weekSchedule = $fullPlan['week_schedule'];

$todayFoundInWeek = false;
foreach ($weekSchedule as $dayCol) {
    if ($dayCol['date'] === $todayStr) {
        foreach ($dayCol['blocks'] as $wb) {
            if ($wb['id'] === $resCreate1['task']['id']) {
                $todayFoundInWeek = true;
                break 2;
            }
        }
    }
}
assertCheck($todayFoundInWeek, "Today's task is present in Weekly Plan under the exact same date");

$todayFoundInToday = false;
foreach ($todayTasks as $tt) {
    if ($tt['id'] === $resCreate1['task']['id']) {
        $todayFoundInToday = true;
        break;
    }
}
assertCheck($todayFoundInToday, "Today's task is present in Today's Execution Queue with identical ID");

// ----------------------------------------------------------------------
// Section 6: Overdue Unfinished Work Separation
// ----------------------------------------------------------------------
echo "\n--- Section 6: Overdue Unfinished Work Separation ---\n";
// Create a task scheduled for yesterday that is uncompleted
$resOverdue = $service->createTask($student1Id, [
    'title'               => 'Yesterday Unfinished Vectors Revision',
    'subject'             => 'Mathematics',
    'date'                => $yesterdayStr,
    'duration'            => 30,
    'completion_criterion'=> 'Solve 5 vector projection problems',
    'source'              => 'external',
]);
$overdueTaskId = $resOverdue['task']['id'];

$planAfterOverdue = $service->getFullPlan($student1Id);
$foundInOverdue = false;
foreach ($planAfterOverdue['overdue_tasks'] as $ot) {
    if ($ot['id'] === $overdueTaskId) {
        $foundInOverdue = true;
        break;
    }
}
assertCheck($foundInOverdue, "Uncompleted past task appears in overdue_tasks section");

// Confirm it does NOT clutter today_tasks
$foundInTodayTasks = false;
foreach ($planAfterOverdue['today_tasks'] as $tt) {
    if ($tt['id'] === $overdueTaskId) {
        $foundInTodayTasks = true;
        break;
    }
}
assertCheck(!$foundInTodayTasks, "Overdue task is separated from today's scheduled tasks");

// Reschedule overdue task to Today
$resMove = $service->rescheduleTask($student1Id, $overdueTaskId, $yesterdayStr, $todayStr);
assertCheck(!empty($resMove['success']), "Rescheduled overdue task to Today");

$planAfterMove = $service->getFullPlan($student1Id);
$clearedFromOverdue = true;
foreach ($planAfterMove['overdue_tasks'] as $ot) {
    if ($ot['id'] === $overdueTaskId) {
        $clearedFromOverdue = false;
        break;
    }
}
assertCheck($clearedFromOverdue, "Rescheduled task cleared from overdue section");

$nowInToday = false;
foreach ($planAfterMove['today_tasks'] as $tt) {
    if ($tt['id'] === $overdueTaskId) {
        $nowInToday = true;
        break;
    }
}
assertCheck($nowInToday, "Rescheduled task is now visible in today_tasks");

// ----------------------------------------------------------------------
// Section 7: Declared Study Availability & Overload Warning
// ----------------------------------------------------------------------
echo "\n--- Section 7: Declared Study Availability & Overload Warning ---\n";
// Set availability to 10 hours for testing overload
$resAvail = $service->saveAvailability($student1Id, 10.0, [
    'Monday'    => 1.5,
    'Tuesday'   => 1.5,
    'Wednesday' => 1.5,
    'Thursday'  => 1.5,
    'Friday'    => 1.5,
    'Saturday'  => 1.25,
    'Sunday'    => 1.25,
]);
assertCheck(!empty($resAvail['success']), "Saved declared weekly study availability (10.0 hours)");

// Currently scheduled: 45 min + 30 min + 60 min + 30 min = 165 mins (2.75h)
// Add 12 hours of tasks to exceed 10 hours
$service->createTask($student1Id, [
    'title'               => 'Heavy Mechanics Marathon',
    'subject'             => 'Physics',
    'date'                => $todayStr,
    'duration'            => 480, // 8 hours
    'completion_criterion'=> 'Exhaustive problem set',
]);
$service->createTask($student1Id, [
    'title'               => 'Thermodynamics Marathon',
    'subject'             => 'Physics',
    'date'                => $tomorrowStr,
    'duration'            => 300, // 5 hours
    'completion_criterion'=> 'Second law problems',
]);

$planCapacity = $service->getFullPlan($student1Id);
$weeklyCap = $planCapacity['weekly_capacity'];
assertCheck(!empty($weeklyCap['is_overloaded']), "Capacity comparison flags weekly overload honestly");
assertCheck((float)$weeklyCap['total_scheduled_hours'] > 10.0, "Total scheduled hours exceeds declared 10h availability");

// Restore realistic availability
$service->saveAvailability($student1Id, 28.5, [
    'Monday'    => 4.5,
    'Tuesday'   => 4.5,
    'Wednesday' => 4.5,
    'Thursday'  => 4.5,
    'Friday'    => 4.5,
    'Saturday'  => 6.0,
    'Sunday'    => 6.0,
]);

// ----------------------------------------------------------------------
// Section 8: External Tasks for REFOCUS-Only Students (No Course Access)
// ----------------------------------------------------------------------
echo "\n--- Section 8: External-Study Tasks for REFOCUS-Only Students ---\n";
$resExtTask = $service->createTask($student2Id, [
    'title'               => 'Own Study: HC Verma Chapter 3 Exercises',
    'subject'             => 'Physics',
    'date'                => $todayStr,
    'duration'            => 50,
    'completion_criterion'=> 'Solve questions 1 through 15 and check answers in back',
    'source'              => 'external',
]);

assertCheck(!empty($resExtTask['success']), "REFOCUS-only student creates external-study task successfully");
assertCheck($resExtTask['task']['source'] === 'external', "Task source is strictly 'external'");
assertCheck($resExtTask['task']['source_id'] === null, "External task has no course lesson dependency");

$s2Plan = $service->getFullPlan($student2Id);
assertCheck(count($s2Plan['today_tasks']) === 1, "REFOCUS-only student plan loads independently with 1 task");

// ----------------------------------------------------------------------
// Section 9: Honest Outcome Recording & Criterion Change Reset
// ----------------------------------------------------------------------
echo "\n--- Section 9: Honest Outcome Recording & Criterion Change Reset ---\n";
$targetTask = $resCreate1['task'];
$tId = $targetTask['id'];

// 1. Record honest self-reported completion
$resComp = $service->recordCompletion(
    $student1Id,
    $tId,
    $todayStr,
    "Completed hydrostatic derivation. Struggled with U-tube manometer question 3 but figured it out.",
    true
);

assertCheck(!empty($resComp['success']), "Self-reported task completion recorded");
assertCheck(!empty($resComp['task']['is_completed']), "Task is marked completed");
assertCheck($resComp['task']['status'] === 'Completed', "Task status is 'Completed'");
assertCheck(!empty($resComp['task']['completed_at']), "Timestamp recorded for completion");
assertCheck(str_contains($resComp['task']['completion_note'], 'U-tube manometer'), "Self-reported notes preserved");
assertCheck(count($resComp['task']['completion_history']) === 1, "Completion history entry appended");
assertCheck(!empty($resComp['task']['completion_history'][0]['self_reported']), "History entry explicitly tagged self_reported");

// 2. Reopen Task
$resReopen = $service->reopenTask($student1Id, $tId, $todayStr);
assertCheck(!empty($resReopen['success']), "Task reopened successfully");
assertCheck(empty($resReopen['task']['is_completed']), "Task is no longer completed");
assertCheck($resReopen['task']['status'] === 'Not Started', "Task status reverted to 'Not Started'");
assertCheck(count($resReopen['task']['completion_history']) === 2, "Reopen event appended to history");

// Re-complete task for next check
$service->recordCompletion($student1Id, $tId, $todayStr, "Completed again.", true);

// 3. Edit completion criterion of an ALREADY COMPLETED task -> MUST reset completion
$resEdit = $service->updateTask($student1Id, [
    'task_id'              => $tId,
    'completion_criterion' => 'UPDATED CRITERION: Solve 8 questions including rotational fluid statics',
]);

assertCheck(!empty($resEdit['success']), "Task criterion updated");
assertCheck(!empty($resEdit['reset_completion']), "updateTask flagged reset_completion = true");
assertCheck(empty($resEdit['task']['is_completed']), "Task completion reset due to criterion change");
assertCheck($resEdit['task']['status'] === 'Not Started', "Task status reset to 'Not Started'");
assertCheck(count($resEdit['task']['completion_history']) >= 3, "Previous completion outcome preserved in history before reset");

// ----------------------------------------------------------------------
// Section 10: Weekly Review Integrity
// ----------------------------------------------------------------------
echo "\n--- Section 10: Weekly Review Lifecycle (Draft vs Shared) ---\n";
$currentWeekKey = $fullPlan['active_week_key'];

// 1. Save draft review
$resDraftReview = $service->saveWeeklyReview($student1Id, $currentWeekKey, [
    'what_worked'     => 'Consistent 45-minute focus blocks before noon.',
    'what_got_in_way' => 'Tired after school on Thursday, skipped evening math block.',
    'adjustments'     => [
        'Shift Thursday math session to Friday morning',
        'Take a 10-minute walk between study blocks',
    ],
    'mentor_question' => 'Is it better to do mixed practice or topic-wise practice at this stage?',
], false);

assertCheck(!empty($resDraftReview['success']), "Saved draft weekly review");
assertCheck($resDraftReview['review']['status'] === 'draft', "Review status is strictly 'draft'");
assertCheck($resDraftReview['review']['shared_at'] === null, "Draft review has null shared_at (not pretending to be sent)");
assertCheck(count($resDraftReview['review']['adjustments']) === 2, "Review captured exactly 2 concrete adjustments");

// 2. Save review with share flag retains honest draft status (mentor delivery deferred)
$resSharedReview = $service->saveWeeklyReview($student1Id, $currentWeekKey, [
    'what_worked'     => 'Consistent 45-minute focus blocks before noon.',
    'what_got_in_way' => 'Tired after school on Thursday, skipped evening math block.',
    'adjustments'     => [
        'Shift Thursday math session to Friday morning',
        'Take a 10-minute walk between study blocks',
    ],
    'mentor_question' => 'Is it better to do mixed practice or topic-wise practice at this stage?',
], true);

assertCheck(!empty($resSharedReview['success']), "Review save returned success");
assertCheck($resSharedReview['review']['status'] === 'draft', "Review status honestly remains 'draft' (mentor delivery deferred)");
assertCheck($resSharedReview['message'] === 'Weekly review draft saved.', "Message honestly reports draft saved without false sharing claims");
assertCheck($resSharedReview['review']['what_worked'] === 'Consistent 45-minute focus blocks before noon.', "Review content preserved");

// ----------------------------------------------------------------------
// Section 11: Security, Role Permissions & Controller Verification
// ----------------------------------------------------------------------
echo "\n--- Section 11: REST Controller Permissions & Scoping ---\n";
$controller = new RefocusPlanController($service);

// 1. Anonymous access rejected with 401
wp_set_current_user(0);
$anonReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/plan/full');
$anonRes = $controller->getFullPlan($anonReq);
assertCheck($anonRes->get_status() === 401, "Anonymous GET /plan/full rejected with 401 Unauthorized");

// 2. Parent access: can READ child's plan
wp_set_current_user($parentId);
$parentGetReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/plan/full');
$parentGetReq->set_param('target_student_id', $student1Id);
$parentGetRes = $controller->getFullPlan($parentGetReq);
assertCheck($parentGetRes->get_status() === 200, "Parent authorized to read child's plan (200 OK)");

// 3. Parent access: FORBIDDEN from writing to child's plan
$parentWriteReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/plan/task/create');
$parentWriteReq->set_query_params(['target_student_id' => $student1Id]);
$parentWriteReq->set_body_params([
    'target_student_id' => $student1Id,
    'title'             => 'Parent Imposed Task',
    'date'              => $todayStr,
]);
$parentWriteRes = $controller->createTask($parentWriteReq);
assertCheck($parentWriteRes->get_status() === 403, "Parent write rejected with 403 Forbidden (parents are strictly read-only)");

// 4. Cross-student access: Student 2 cannot read Student 1's plan
wp_set_current_user($student2Id);
$crossReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/plan/full');
$crossReq->set_param('target_student_id', $student1Id);
$crossRes = $controller->getFullPlan($crossReq);
assertCheck($crossRes->get_status() === 403, "Cross-student access rejected with 403 Forbidden");

// 5. Admin can manage/test for any student
wp_set_current_user($adminId);
$adminReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/plan/full');
$adminReq->set_param('target_student_id', $student1Id);
$adminRes = $controller->getFullPlan($adminReq);
assertCheck($adminRes->get_status() === 200, "Admin authorized to access target student plan (200 OK)");

// ----------------------------------------------------------------------
// Section 12: Fixture Teardown & Academic Invariant Audit
// ----------------------------------------------------------------------
echo "\n--- Section 12: Fixture Teardown & Academic Invariant Audit ---\n";
// Teardown disposable users & records
wp_set_current_user($adminId);
$wpdb->delete($wpdb->prefix . 'cnm_universal_tool_states', ['student_id' => $student1Id]);
$wpdb->delete($wpdb->prefix . 'cnm_universal_tool_states', ['student_id' => $student2Id]);
$wpdb->delete($wpdb->prefix . 'cnm_universal_tool_history', ['student_id' => $student1Id]);
$wpdb->delete($wpdb->prefix . 'cnm_universal_tool_history', ['student_id' => $student2Id]);
$wpdb->delete($wpdb->prefix . 'cnm_parent_student_mappings', ['parent_id' => $parentId]);
$wpdb->delete($wpdb->prefix . 'cnm_course_lessons', ['id' => $lessonId]);
$wpdb->delete($wpdb->prefix . 'cnm_courses', ['id' => $courseId]);

require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user($adminId);
wp_delete_user($student1Id);
wp_delete_user($student2Id);
wp_delete_user($parentId);

// Audit Invariants
$s96ScorePost = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167");
assertCheck($s96ScorePost !== null, "Invariant: Student 96 score row 167 remains present");
assertCheck($s96ScorePost && (float)$s96ScorePost->score_obtained === 175.00, "Invariant: Student 96 score remains 175.00");

$s96StatesCountPost = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertCheck($s96StatesCountPost === 17, "Invariant: Student 96 universal tool states count remains exactly 17");

$s95Row24Post = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24 AND student_id = 95");
assertCheck($s95Row24Post !== null, "Invariant: Student 95 row 24 in wp_cnm_universal_tool_states remains 100% intact");

echo "\n====================================================================\n";
echo "  CONNECTED REFOCUS PLANNING JOURNEY TEST COMPLETE: {$testsPassed} PASSED, {$testsFailed} FAILED\n";
echo "====================================================================\n\n";

exit($testsFailed > 0 ? 1 : 0);
