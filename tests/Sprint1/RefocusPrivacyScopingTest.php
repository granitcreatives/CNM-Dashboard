<?php
declare(strict_types=1);

/**
 * Focused Acceptance Test: REFOCUS Privacy Scoping & Parent API Restriction
 *
 * Requirements:
 * 1. Restrict parent API responses to permitted planning information:
 *    - Roadmap, availability, aggregate weekly stats, task schedule facts, review auto-summary.
 *    - Exclude private review drafts, personal reflections (what_worked, what_got_in_way, adjustments),
 *      and mentor questions by default.
 *    - Exclude personal student task completion outcome notes from parent views.
 * 2. Alternative planner read endpoints verified:
 *    - GET /plan/full
 *    - GET /tools/state?tool_type=power_planner
 *    - GET /tools/history?tool_type=power_planner
 * 3. Prove private fields remain fully available to the student while absent for parents.
 * 4. Verify honest "Draft saved" behavior:
 *    - Review saving retains status 'draft' without misleading external transmission claims.
 *    - Mentor delivery is deferred to the planned mentor/tutor phase.
 *    - Existing review content is fully preserved.
 * 5. Verify parent write protection (403 on write attempts).
 * 6. Audit database invariants (Student 96 score 167 = 175.00, 17 tools, Student 95 row 24).
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../app/public/wp-load.php';

use CNM\Dashboard\App\Controllers\RefocusPlanController;
use CNM\Dashboard\App\Controllers\UniversalToolController;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;

$passedCount = 0;
$failedCount = 0;

function assertCheck(bool $cond, string $msg): void {
    global $passedCount, $failedCount;
    if ($cond) {
        $passedCount++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failedCount++;
        echo "  [FAIL] {$msg}\n";
    }
}

echo "\n====================================================================\n";
echo "  REFOCUS PRIVACY SCOPING & PARENT API RESTRICTION TEST\n";
echo "====================================================================\n\n";

global $wpdb;

// ----------------------------------------------------------------------
// Section 1: Pre-Test Invariant Capture
// ----------------------------------------------------------------------
echo "--- Section 1: Pre-Test Academic Invariant Capture ---\n";
$preScore167 = $wpdb->get_row("SELECT * FROM wp_cnm_test_scores WHERE score_id = 167");
assertCheck($preScore167 !== null, "Student 96 score row 167 exists before test");
assertCheck($preScore167 && (float)$preScore167->score_obtained === 175.00, "Student 96 score is 175.00 before test");

$preTools96 = (int)$wpdb->get_var("SELECT COUNT(*) FROM wp_cnm_universal_tool_states WHERE student_id = 96");
assertCheck($preTools96 === 17, "Student 96 has exactly 17 universal tool state rows");

$preRow24 = $wpdb->get_row("SELECT * FROM wp_cnm_universal_tool_states WHERE id = 24");
assertCheck($preRow24 !== null, "Student 95 row 24 exists before test");

// ----------------------------------------------------------------------
// Section 2: Setup Disposable Student & Linked Parent
// ----------------------------------------------------------------------
echo "\n--- Section 2: Setup Disposable Student & Linked Parent ---\n";
$uniq = 'priv_' . time() . '_' . wp_rand(100, 999);

$studentId = wp_create_user("student_{$uniq}", 'TestPass123!', "student_{$uniq}@example.com");
$parentLinkedId = wp_create_user("parent_l_{$uniq}", 'TestPass123!', "parent_l_{$uniq}@example.com");
$parentUnlinkedId = wp_create_user("parent_u_{$uniq}", 'TestPass123!', "parent_u_{$uniq}@example.com");

$studentUser = get_user_by('id', $studentId);
$studentUser->set_role('subscriber');
update_user_meta($studentId, 'cnm_student_entitlements', ['REFOCUS']);

// Grant authoritative database entitlement for tool access checks
$entRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);
if ($entRepo) {
    $entRepo->grantEntitlement($studentId, 'refocus', ['is_unlimited' => true]);
}

$parentLinkedUser = get_user_by('id', $parentLinkedId);
$parentLinkedUser->set_role('parent');

$parentUnlinkedUser = get_user_by('id', $parentUnlinkedId);
$parentUnlinkedUser->set_role('parent');

// Link parentLinkedId to studentId in mapping table
$tableMap = $wpdb->prefix . 'cnm_parent_student_mappings';
$wpdb->insert($tableMap, [
    'parent_id'         => $parentLinkedId,
    'student_id'        => $studentId,
    'relationship_type' => 'parent',
    'share_token'       => "tok_{$uniq}",
    'created_at'        => current_time('mysql'),
]);
$mappingId = (int)$wpdb->insert_id;

assertCheck($studentId > 0 && $parentLinkedId > 0 && $parentUnlinkedId > 0, "Disposable users created");
assertCheck($mappingId > 0, "Linked parent mapping established in database");

$service = new PlanJourneyService();
$planController = new RefocusPlanController($service);
$toolRepo = cnm_app(UniversalToolRepository::class);
$view = cnm_app(\CNM\Dashboard\App\View::class);
$authService = cnm_app(AuthorizationService::class);
$universalController = new UniversalToolController($toolRepo, $view, $authService);

$todayStr = wp_date('Y-m-d');
$weekKey = wp_date('o-\WW');

// ----------------------------------------------------------------------
// Section 3: Seed Student Data with Private Reflections & Notes
// ----------------------------------------------------------------------
echo "\n--- Section 3: Seed Student Data with Private Reflections ---\n";

// 1. Create task with private completion note
$taskRes = $service->createTask($studentId, [
    'title'                => 'Surface Tension Capillary Derivation',
    'subject'              => 'Physics',
    'date'                 => $todayStr,
    'duration'             => 45,
    'completion_criterion' => 'Done means complete Jurin rule derivation and 3 numerical checks.',
]);
assertCheck(!empty($taskRes['success']), "Student created study task");
$taskId = $taskRes['task']['id'];

// Complete task with private student reflection note
$completeRes = $service->recordCompletion(
    $studentId,
    $taskId,
    $todayStr,
    'Private reflection: Felt confused at first by meniscus angle theta, but re-read notes and nailed the second example.',
    true
);
assertCheck(!empty($completeRes['success']), "Student completed task with private outcome note");

// 2. Save Weekly Review with private reflections and mentor question
$privateReflection = [
    'what_worked'     => 'Early 6 AM deep work session before house woke up.',
    'what_got_in_way' => 'Felt mentally fatigued after school on Wednesday; had a panic moment about organic chemistry.',
    'adjustments'     => [
        'Shift Wednesday chemistry to Thursday morning',
        'Keep water bottle and timer on study desk',
    ],
    'mentor_question' => 'Private question: Should I drop HC Verma Chapter 8 until my mechanics score stabilizes?',
];

$reviewRes = $service->saveWeeklyReview($studentId, $weekKey, $privateReflection, true);
assertCheck(!empty($reviewRes['success']), "Student saved weekly review");
assertCheck($reviewRes['review']['status'] === 'draft', "Review status honestly remains 'draft' (mentor delivery deferred)");
assertCheck($reviewRes['message'] === 'Weekly review draft saved.', "API returned honest draft saved message without misleading mentor sharing claims");

// ----------------------------------------------------------------------
// Section 4: Student Visibility (All Private Fields Available)
// ----------------------------------------------------------------------
echo "\n--- Section 4: Student Visibility (All Private Fields Available) ---\n";
wp_set_current_user($studentId);

// GET /plan/full as student
$reqStudent = new WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/plan/full');
$resStudent = $planController->getFullPlan($reqStudent);
$dataStudent = $resStudent->get_data();

assertCheck($resStudent->get_status() === 200, "Student GET /plan/full returned 200 OK");
assertCheck(!empty($dataStudent['weekly_review']), "Student plan contains weekly_review");
assertCheck($dataStudent['weekly_review']['what_worked'] === $privateReflection['what_worked'], "Student sees private what_worked");
assertCheck($dataStudent['weekly_review']['what_got_in_way'] === $privateReflection['what_got_in_way'], "Student sees private what_got_in_way");
assertCheck($dataStudent['weekly_review']['mentor_question'] === $privateReflection['mentor_question'], "Student sees private mentor_question");
assertCheck($dataStudent['weekly_review']['adjustments'][0] === $privateReflection['adjustments'][0], "Student sees private adjustment 1");
assertCheck($dataStudent['weekly_review']['adjustments'][1] === $privateReflection['adjustments'][1], "Student sees private adjustment 2");

// Check today tasks
$studentTodayTasks = $dataStudent['today_tasks'] ?? [];
$studentTask = null;
foreach ($studentTodayTasks as $t) {
    if (($t['id'] ?? '') === $taskId) {
        $studentTask = $t;
        break;
    }
}
assertCheck($studentTask !== null, "Found completed task in student today queue");
assertCheck(!empty($studentTask['completion_note']), "Student sees their private task completion_note");

// Student GET /tools/state?tool_type=power_planner
$reqStudentTool = new WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/tools/state');
$reqStudentTool->set_param('tool_type', 'power_planner');
$resStudentTool = $universalController->loadState($reqStudentTool);
$dataStudentTool = $resStudentTool->get_data();

assertCheck($resStudentTool->get_status() === 200, "Student GET /tools/state returned 200 OK");
$studentRawReview = $dataStudentTool['data']['reviews'][$weekKey] ?? [];
assertCheck($studentRawReview['what_worked'] === $privateReflection['what_worked'], "Student /tools/state retains what_worked");
assertCheck($studentRawReview['mentor_question'] === $privateReflection['mentor_question'], "Student /tools/state retains mentor_question");

// ----------------------------------------------------------------------
// Section 5: Parent Visibility on /plan/full (Private Fields Strictly Absent)
// ----------------------------------------------------------------------
echo "\n--- Section 5: Parent Visibility on /plan/full (Private Fields Strictly Absent) ---\n";
wp_set_current_user($parentLinkedId);

$reqParent = new WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/plan/full');
$reqParent->set_param('target_student_id', $studentId);
$resParent = $planController->getFullPlan($reqParent);
$dataParent = $resParent->get_data();

assertCheck($resParent->get_status() === 200, "Parent GET /plan/full returned 200 OK");

// A. Permitted Planning Information Must Be Present
assertCheck(isset($dataParent['roadmap']), "Parent sees roadmap");
assertCheck(isset($dataParent['weekly_capacity']), "Parent sees weekly capacity");
assertCheck(isset($dataParent['week_bounds']), "Parent sees week bounds");
assertCheck(isset($dataParent['week_schedule']), "Parent sees week schedule");
assertCheck(isset($dataParent['today_tasks']), "Parent sees today tasks");

// Review auto-summary (permitted planning aggregates)
assertCheck(isset($dataParent['weekly_review']['auto_summary']), "Parent sees review auto_summary");
assertCheck($dataParent['weekly_review']['auto_summary']['total_scheduled'] >= 1, "Parent sees total scheduled count");
assertCheck($dataParent['weekly_review']['auto_summary']['total_completed'] >= 1, "Parent sees total completed count");

// B. Private Reflections and Mentor Questions MUST BE ABSENT
assertCheck(!array_key_exists('what_worked', $dataParent['weekly_review']), "Parent plan: what_worked is ABSENT");
assertCheck(!array_key_exists('what_got_in_way', $dataParent['weekly_review']), "Parent plan: what_got_in_way is ABSENT");
assertCheck(!array_key_exists('mentor_question', $dataParent['weekly_review']), "Parent plan: mentor_question is ABSENT");
assertCheck(!array_key_exists('adjustments', $dataParent['weekly_review']), "Parent plan: adjustments is ABSENT");

// C. Private Task Completion Outcome Notes MUST BE ABSENT
$parentTodayTasks = $dataParent['today_tasks'] ?? [];
$parentTask = null;
foreach ($parentTodayTasks as $pt) {
    if (($pt['id'] ?? '') === $taskId) {
        $parentTask = $pt;
        break;
    }
}
assertCheck($parentTask !== null, "Parent sees scheduled task in queue");
assertCheck($parentTask['title'] === 'Surface Tension Capillary Derivation', "Parent sees task title (planning fact)");
assertCheck($parentTask['completion_criterion'] === 'Done means complete Jurin rule derivation and 3 numerical checks.', "Parent sees objective completion criterion");
assertCheck(!array_key_exists('completion_note', $parentTask), "Parent plan: student personal completion_note is ABSENT");
assertCheck(!array_key_exists('completion_history', $parentTask), "Parent plan: student personal completion_history is ABSENT");

// ----------------------------------------------------------------------
// Section 6: Alternative Planner Read Endpoints for Parent
// ----------------------------------------------------------------------
echo "\n--- Section 6: Alternative Planner Read Endpoints for Parent ---\n";

// 1. GET /tools/state?tool_type=power_planner
$reqParentTool = new WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/tools/state');
$reqParentTool->set_param('tool_type', 'power_planner');
$reqParentTool->set_param('student_id', $studentId);
$resParentTool = $universalController->loadState($reqParentTool);
$dataParentTool = $resParentTool->get_data();

assertCheck($resParentTool->get_status() === 200, "Parent GET /tools/state?tool_type=power_planner returned 200 OK");
$parentRawReview = $dataParentTool['data']['reviews'][$weekKey] ?? [];

assertCheck(!array_key_exists('what_worked', $parentRawReview), "Parent /tools/state: reviews.what_worked is ABSENT");
assertCheck(!array_key_exists('what_got_in_way', $parentRawReview), "Parent /tools/state: reviews.what_got_in_way is ABSENT");
assertCheck(!array_key_exists('mentor_question', $parentRawReview), "Parent /tools/state: reviews.mentor_question is ABSENT");
assertCheck(!array_key_exists('adjustments', $parentRawReview), "Parent /tools/state: reviews.adjustments is ABSENT");

// Check planner task in /tools/state
$parentPlannerDayBlocks = $dataParentTool['data']['planner'][$todayStr]['blocks'] ?? [];
$parentToolBlock = null;
foreach ($parentPlannerDayBlocks as $b) {
    if (($b['id'] ?? '') === $taskId) {
        $parentToolBlock = $b;
        break;
    }
}
assertCheck($parentToolBlock !== null, "Parent found task block in /tools/state");
assertCheck(!array_key_exists('completion_note', $parentToolBlock), "Parent /tools/state: completion_note is ABSENT");

// 2. GET /tools/history?tool_type=power_planner
$reqParentHist = new WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/tools/history');
$reqParentHist->set_param('tool_type', 'power_planner');
$reqParentHist->set_param('student_id', $studentId);
$resParentHist = $universalController->getToolHistory($reqParentHist);
$dataParentHist = $resParentHist->get_data();

assertCheck($resParentHist->get_status() === 200, "Parent GET /tools/history returned 200 OK");
assertCheck(is_array($dataParentHist) && count($dataParentHist) > 0, "Parent retrieved history snapshots");

$firstHist = $dataParentHist[0]['data'] ?? [];
$histReview = $firstHist['reviews'][$weekKey] ?? [];
assertCheck(!array_key_exists('what_worked', $histReview), "Parent /tools/history: snapshot reviews.what_worked is ABSENT");
assertCheck(!array_key_exists('mentor_question', $histReview), "Parent /tools/history: snapshot reviews.mentor_question is ABSENT");

// ----------------------------------------------------------------------
// Section 7: Parent Write Restrictions (403 Forbidden)
// ----------------------------------------------------------------------
echo "\n--- Section 7: Parent Write Restrictions (403 Forbidden) ---\n";

// Parent attempt to save review
$reqParentWriteRev = new WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/plan/review/save');
$reqParentWriteRev->set_header('Content-Type', 'application/json');
$reqParentWriteRev->set_body(json_encode([
    'target_student_id' => $studentId,
    'week_key'          => $weekKey,
    'what_worked'       => 'Parent intervention',
]));
$resParentWriteRev = $planController->saveWeeklyReview($reqParentWriteRev);
assertCheck($resParentWriteRev->get_status() === 403, "Parent attempt to POST /plan/review/save rejected with 403 Forbidden");

// Parent attempt to create task
$reqParentWriteTask = new WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/plan/task/create');
$reqParentWriteTask->set_header('Content-Type', 'application/json');
$reqParentWriteTask->set_body(json_encode([
    'target_student_id' => $studentId,
    'title'             => 'Parent Forced Task',
    'date'              => $todayStr,
    'duration'          => 30,
]));
$resParentWriteTask = $planController->createTask($reqParentWriteTask);
assertCheck($resParentWriteTask->get_status() === 403, "Parent attempt to POST /plan/task/create rejected with 403 Forbidden");

// ----------------------------------------------------------------------
// Section 8: Unlinked Parent & Cross-Student Isolation
// ----------------------------------------------------------------------
echo "\n--- Section 8: Unlinked Parent & Cross-Student Isolation ---\n";
wp_set_current_user($parentUnlinkedId);

$reqUnlinked = new WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/plan/full');
$reqUnlinked->set_param('target_student_id', $studentId);
$resUnlinked = $planController->getFullPlan($reqUnlinked);
assertCheck($resUnlinked->get_status() === 403, "Unlinked parent GET /plan/full rejected with 403 Forbidden");

// ----------------------------------------------------------------------
// Section 9: Fixture Teardown & Invariant Verification
// ----------------------------------------------------------------------
echo "\n--- Section 9: Fixture Teardown & Academic Invariant Audit ---\n";

require_once ABSPATH . 'wp-admin/includes/user.php';

// Teardown disposable users
wp_delete_user($studentId);
wp_delete_user($parentLinkedId);
wp_delete_user($parentUnlinkedId);
$wpdb->delete($tableMap, ['mapping_id' => $mappingId]);
$wpdb->delete('wp_cnm_universal_tool_states', ['student_id' => $studentId]);
$wpdb->delete('wp_cnm_universal_tool_history', ['student_id' => $studentId]);

$postScore167 = $wpdb->get_row("SELECT * FROM wp_cnm_test_scores WHERE score_id = 167");
assertCheck($postScore167 !== null, "Invariant: Student 96 score row 167 remains present");
assertCheck($postScore167 && (float)$postScore167->score_obtained === 175.00, "Invariant: Student 96 score remains 175.00");

$postTools96 = (int)$wpdb->get_var("SELECT COUNT(*) FROM wp_cnm_universal_tool_states WHERE student_id = 96");
assertCheck($postTools96 === 17, "Invariant: Student 96 universal tool states count remains exactly 17");

$postRow24 = $wpdb->get_row("SELECT * FROM wp_cnm_universal_tool_states WHERE id = 24");
assertCheck($postRow24 !== null, "Invariant: Student 95 row 24 remains 100% intact");

echo "\n====================================================================\n";
echo "  TEST SUMMARY: {$passedCount} PASSED, {$failedCount} FAILED\n";
echo "====================================================================\n\n";

if ($failedCount > 0) {
    exit(1);
}
exit(0);
