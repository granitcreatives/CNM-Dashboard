<?php
declare(strict_types=1);

/**
 * RISE Slice 2 Backend Integration Suite — Performance Debrief, Pacing Strategy, Calm & Tactical Exam Plan
 * (Queue ID: RISE-SLICE-2-DEBRIEF-AND-EXAM-PLAN)
 *
 * Verifies:
 * 1. Pre-test database invariants.
 * 2. RBAC & Security Isolation (401 unauth, 403 unentitled, 403 cross-student, 403 parent write, parent read-only).
 * 3. Parent Privacy Redaction (student calm reflections, recall flashcards, and debrief notes redacted in parent view).
 * 4. Debrief Analytics with Explicit Denominators (accuracy display, score display, time allocation, pacing, pressure markers).
 * 5. Official Logistics Checklist (NTA/official verified items, action_id replay ledger, expected_revision 409).
 * 6. Section Strategy & Pacing Rehearsal (time budgets, skip threshold seconds, execution rules).
 * 7. Non-Clinical Calm Protocols & Box Breathing (pause/exit support, non-clinical grounding).
 * 8. Authored Active Recall Checkpoints (prompt, solution reveal, syllabus items).
 * 9. REFOCUS Planner Handoff (seamless task scheduling into REFOCUS study planner).
 * 10. Fixture Teardown in finally blocks and post-test DB invariant preservation.
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\Rise\RiseExamPlanController;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Rise\RiseExamPlanRepository;
use CNM\Dashboard\Database\Rise\RiseRehearsalRepository;
use CNM\Dashboard\Services\Rise\RiseExamPlanService;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertRise2(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

function riseRq2(string $method, string $route, array $params = [], array $headers = []): WP_REST_Request {
    $req = new WP_REST_Request($method, '/cnm-dashboard/v1' . $route);
    foreach ($params as $k => $v) {
        $req->set_param($k, $v);
    }
    foreach ($headers as $k => $v) {
        $req->set_header($k, $v);
    }
    return $req;
}

function riseJson2(WP_REST_Response $r): string {
    return (string) wp_json_encode($r->get_data());
}

function purgeRise2Users(array $userIds): void {
    global $wpdb, $p;
    foreach ($userIds as $uid) {
        $uid = (int) $uid;
        if ($uid <= 0) {
            continue;
        }
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_rise_exam_plans WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_rise_rehearsal_attempts WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id = %d OR student_id = %d", $uid, $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlements WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlement_audit_log WHERE student_id = %d OR actor_id = %d", $uid, $uid));
        wp_delete_user($uid);
    }
}

echo "\n====================================================================\n";
echo "  RISE SLICE 2 (DEBRIEF & EXAM PLAN) BACKEND INTEGRATION SUITE\n";
echo "====================================================================\n\n";

// -----------------------------------------------------------------------------
// Section 1: Pre-Run Database Invariants Check
// -----------------------------------------------------------------------------
echo "--- Section 1: Pre-Run Database Invariants ---\n";
$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$s4657Before    = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 4657");
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

if (
    !$s96ScoreBefore
    || abs((float) $s96ScoreBefore['score_obtained'] - 175.00) >= 0.01
    || $s96ToolsBefore !== 17
    || empty($s95Row24Before)
    || $rev336Before !== 2
) {
    fwrite(STDERR, "FATAL: Pre-test database invariant check failed. Aborting.\n");
    exit(1);
}
assertRise2(true, "Pre-run protected historical DB invariants verified intact");

// Pre-purge orphan fixtures from earlier interrupted runs
$orphanUsers = $wpdb->get_col("SELECT ID FROM {$p}users WHERE user_login LIKE 'rise2_%'");
purgeRise2Users($orphanUsers);

$suffix = substr(md5(uniqid('rise2_test_', true)), 0, 8);
$createdUserIds = [];

$entRepo       = new EntitlementRepository();
$planRepo      = new RiseExamPlanRepository();
$rehearsalRepo = new RiseRehearsalRepository();
$service       = new RiseExamPlanService($planRepo, $rehearsalRepo, null, $entRepo);
$ctl           = new RiseExamPlanController($service);

try {
    // -------------------------------------------------------------------------
    // Section 2: Seeding Disposable Test Users
    // -------------------------------------------------------------------------
    echo "\n--- Section 2: Seeding Disposable Test Users ---\n";

    // Student A: Entitled
    $stuA = wp_create_user("rise2_stu_a_{$suffix}", 'TestPass123!@#', "rise2_stu_a_{$suffix}@test.local");
    (new WP_User($stuA))->set_role('student');
    $entRepo->grantEntitlement($stuA, 'rise', ['source' => 'rise2_backend_test', 'is_unlimited' => true]);
    $createdUserIds[] = $stuA;

    // Student B: Entitled (Cross-student check)
    $stuB = wp_create_user("rise2_stu_b_{$suffix}", 'TestPass123!@#', "rise2_stu_b_{$suffix}@test.local");
    (new WP_User($stuB))->set_role('student');
    $entRepo->grantEntitlement($stuB, 'rise', ['source' => 'rise2_backend_test', 'is_unlimited' => true]);
    $createdUserIds[] = $stuB;

    // Student C: Unentitled
    $stuC = wp_create_user("rise2_stu_c_{$suffix}", 'TestPass123!@#', "rise2_stu_c_{$suffix}@test.local");
    (new WP_User($stuC))->set_role('student');
    $createdUserIds[] = $stuC;

    // Parent mapped to Student A
    $parentA = wp_create_user("rise2_par_a_{$suffix}", 'TestPass123!@#', "rise2_par_a_{$suffix}@test.local");
    (new WP_User($parentA))->set_role('parent');
    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'  => $parentA,
        'student_id' => $stuA,
        'created_at' => current_time('mysql'),
    ]);
    $createdUserIds[] = $parentA;

    assertRise2($stuA > 0 && $stuB > 0 && $stuC > 0 && $parentA > 0, "Seeded disposable test users (Students A, B, C and Parent A)");

    // -------------------------------------------------------------------------
    // Section 3: RBAC & Security Privacy Isolation
    // -------------------------------------------------------------------------
    echo "\n--- Section 3: RBAC & Security Privacy Isolation ---\n";

    // 3.1 Unauthenticated access fails (401)
    wp_set_current_user(0);
    $resUnauthAnalytics = $ctl->getAnalytics(riseRq2('GET', '/rise/analytics'));
    assertRise2($resUnauthAnalytics->get_status() === 401, "Unauthenticated GET /rise/analytics returns HTTP 401");

    $resUnauthPlan = $ctl->getExamPlan(riseRq2('GET', '/rise/exam-plan'));
    assertRise2($resUnauthPlan->get_status() === 401, "Unauthenticated GET /rise/exam-plan returns HTTP 401");

    $resUnauthWrite = $ctl->saveLogistics(riseRq2('POST', '/rise/exam-plan/logistics', ['checklist' => []]));
    assertRise2($resUnauthWrite->get_status() === 401, "Unauthenticated POST /rise/exam-plan/logistics returns HTTP 401");

    // 3.2 Unentitled student fails (403 rise_entitlement_required)
    wp_set_current_user($stuC);
    $resUnent = $ctl->getExamPlan(riseRq2('GET', '/rise/exam-plan'));
    assertRise2($resUnent->get_status() === 403, "Unentitled student GET /rise/exam-plan returns HTTP 403");
    assertRise2($resUnent->get_data()['error_code'] === 'rise_entitlement_required', "Unentitled student error_code is rise_entitlement_required");

    // 3.3 Cross-student access forbidden (403 access_denied)
    wp_set_current_user($stuB);
    $resCross = $ctl->getExamPlan(riseRq2('GET', '/rise/exam-plan', ['target_student_id' => $stuA]));
    assertRise2($resCross->get_status() === 403, "Cross-student GET /rise/exam-plan returns HTTP 403");
    assertRise2($resCross->get_data()['error_code'] === 'access_denied', "Cross-student error_code is access_denied");

    // 3.4 Parent write actions strictly forbidden (403 parent_write_forbidden)
    wp_set_current_user($parentA);
    $resParLogistics = $ctl->saveLogistics(riseRq2('POST', '/rise/exam-plan/logistics', [
        'target_student_id' => $stuA,
        'checklist'         => [['id' => 'kit_pens', 'label' => 'Pens', 'checked' => true]],
        'action_id'         => 'act_par_log_' . $suffix,
    ]));
    assertRise2($resParLogistics->get_status() === 403, "Parent POST /rise/exam-plan/logistics returns HTTP 403");
    assertRise2($resParLogistics->get_data()['error_code'] === 'parent_write_forbidden', "Parent write error_code is parent_write_forbidden");

    $resParHandoff = $ctl->handoffToPlanner(riseRq2('POST', '/rise/exam-plan/planner-handoff', [
        'target_student_id' => $stuA,
        'task'              => ['title' => 'Parent task'],
        'action_id'         => 'act_par_tsk_' . $suffix,
    ]));
    assertRise2($resParHandoff->get_status() === 403, "Parent POST /rise/exam-plan/planner-handoff returns HTTP 403");

    // 3.5 Parent read-only access permitted for mapped student
    $resParRead = $ctl->getExamPlan(riseRq2('GET', '/rise/exam-plan', ['target_student_id' => $stuA]));
    assertRise2($resParRead->get_status() === 200, "Parent GET /rise/exam-plan for mapped student returns HTTP 200");
    $parPlanData = $resParRead->get_data()['data']['plan'];
    assertRise2($parPlanData['is_parent_view'] === true, "Parent view payload has is_parent_view=true");
    assertRise2($parPlanData['read_only'] === true, "Parent view payload has read_only=true");

    // -------------------------------------------------------------------------
    // Section 4: Parent Privacy Redaction
    // -------------------------------------------------------------------------
    echo "\n--- Section 4: Parent Privacy Redaction ---\n";

    // In Parent view, student-only calm reflections and recall notes must be redacted
    $calmRedacted = $parPlanData['calm_protocol'];
    assertRise2(
        isset($calmRedacted['steps']) && in_array('[Private to student]', $calmRedacted['steps'], true),
        "Privacy protection: parent view redacts calm protocol steps with [Private to student]"
    );
    assertRise2(empty($parPlanData['recall_exercises']), "Privacy protection: parent view redacts recall exercises completely");

    // -------------------------------------------------------------------------
    // Section 5: Student Exam Plan Lifecycle & Default Blueprints
    // -------------------------------------------------------------------------
    echo "\n--- Section 5: Student Exam Plan Lifecycle & Default Blueprints ---\n";

    // Switch to Student A
    wp_set_current_user($stuA);

    $resPlanA = $ctl->getExamPlan(riseRq2('GET', '/rise/exam-plan', ['exam_type' => 'JEE']));
    assertRise2($resPlanA->get_status() === 200, "Student A GET /rise/exam-plan returns HTTP 200");
    $planDataA = $resPlanA->get_data()['data']['plan'];

    // Verify Default Logistics Checklist (NTA/Official items)
    $logList = $planDataA['logistics_checklist'];
    assertRise2(count($logList) >= 6, "Default logistics checklist contains >= 6 official requirements");
    $admitCardFound = false;
    $idFound = false;
    $arrivalFound = false;
    foreach ($logList as $it) {
        if ($it['id'] === 'doc_admit_card') $admitCardFound = true;
        if ($it['id'] === 'doc_photo_id')   $idFound = true;
        if ($it['id'] === 'travel_route')   $arrivalFound = true;
    }
    assertRise2($admitCardFound && $idFound && $arrivalFound, "Logistics checklist includes admit card, valid photo ID, and arrival buffer");

    // Verify Default Section Strategy
    $strat = $planDataA['section_strategy'];
    assertRise2(!empty($strat['section_order']), "Section strategy defines explicit subject order");
    assertRise2(!empty($strat['time_budgets']), "Section strategy defines sectional time budgets");
    assertRise2((int)($strat['skip_threshold_seconds'] ?? 0) === 90, "JEE strategy specifies 90-second skip/flag threshold");

    // Verify Calm Protocol accessible to student
    $calmStudent = $planDataA['calm_protocol'];
    assertRise2(!empty($calmStudent['box_breathing']), "Student view has full 4-4-4-4 box breathing sequence");
    assertRise2(!empty($calmStudent['sensory_grounding']), "Student view has 5-4-3-2-1 sensory grounding protocol");

    // Verify Recall Exercises accessible to student
    $recallStudent = $planDataA['recall_exercises'];
    assertRise2(count($recallStudent) >= 3, "Student view has >= 3 authored active recall exercises");
    assertRise2(!empty($recallStudent[0]['prompt']) && !empty($recallStudent[0]['solution']), "Recall exercises include prompt and formula solution");

    // -------------------------------------------------------------------------
    // Section 6: Logistics Checklist Mutations, Idempotency & Revision Locking
    // -------------------------------------------------------------------------
    echo "\n--- Section 6: Logistics Mutations, Idempotency & Revision Locking ---\n";

    $initialRev = (int)$planDataA['version'];
    $actLog1 = 'act_log1_' . $suffix;

    // Mutate checklist (toggle item)
    $updatedLogList = $logList;
    $updatedLogList[0]['checked'] = true;
    $updatedLogList[1]['checked'] = true;

    $resSaveLog = $ctl->saveLogistics(riseRq2('POST', '/rise/exam-plan/logistics', [
        'checklist'         => $updatedLogList,
        'action_id'         => $actLog1,
        'expected_revision' => $initialRev,
    ]));
    assertRise2($resSaveLog->get_status() === 200, "POST /rise/exam-plan/logistics returns HTTP 200");
    $savedLogPlan = $resSaveLog->get_data()['data']['plan'];
    assertRise2((int)$savedLogPlan['version'] === $initialRev + 1, "Logistics mutation increments version to " . ($initialRev + 1));
    assertRise2($resSaveLog->get_data()['idempotent_replay'] === false, "First mutation is not an idempotent replay");

    // Idempotent Replay of same action_id and payload
    $resReplayLog = $ctl->saveLogistics(riseRq2('POST', '/rise/exam-plan/logistics', [
        'checklist'         => $updatedLogList,
        'action_id'         => $actLog1,
        'expected_revision' => (int)$savedLogPlan['version'],
    ]));
    assertRise2($resReplayLog->get_status() === 200, "Replay POST /rise/exam-plan/logistics returns HTTP 200");
    assertRise2($resReplayLog->get_data()['idempotent_replay'] === true, "Repeated submission marked idempotent_replay=true");

    // Replay Conflict: same action_id with altered payload returns 409
    $conflictLogList = $updatedLogList;
    $conflictLogList[0]['checked'] = false;
    $resConflictLog = $ctl->saveLogistics(riseRq2('POST', '/rise/exam-plan/logistics', [
        'checklist'         => $conflictLogList,
        'action_id'         => $actLog1,
        'expected_revision' => (int)$savedLogPlan['version'],
    ]));
    assertRise2($resConflictLog->get_status() === 409, "Altered payload with existing action_id returns HTTP 409 replay conflict");

    // Stale Revision: mismatched expected_revision returns 409
    $resStale = $ctl->saveLogistics(riseRq2('POST', '/rise/exam-plan/logistics', [
        'checklist'         => $updatedLogList,
        'action_id'         => 'act_stale_' . $suffix,
        'expected_revision' => 9999,
    ]));
    assertRise2($resStale->get_status() === 409, "Mismatched expected_revision returns HTTP 409 stale write");

    // -------------------------------------------------------------------------
    // Section 7: Section Strategy & Pacing Mutation
    // -------------------------------------------------------------------------
    echo "\n--- Section 7: Section Strategy & Pacing Mutation ---\n";

    $currRev = (int)$savedLogPlan['version'];
    $actStrat = 'act_strat_' . $suffix;
    $customStrategy = [
        'section_order'   => ['Chemistry', 'Mathematics', 'Physics'],
        'time_budgets'    => [
            'Chemistry'   => 40,
            'Mathematics' => 65,
            'Physics'     => 55,
            'Buffer'      => 20,
        ],
        'skip_threshold_seconds' => 75,
        'rules' => [
            'Complete all organic reaction chemistry first',
            'Move to coordinate geometry before calculus',
            'Leave 20 minutes strict buffer for difficult physics kinematics',
        ],
    ];

    $resStrat = $ctl->saveSectionStrategy(riseRq2('POST', '/rise/exam-plan/strategy', [
        'strategy'          => $customStrategy,
        'action_id'         => $actStrat,
        'expected_revision' => $currRev,
    ]));
    assertRise2($resStrat->get_status() === 200, "POST /rise/exam-plan/strategy returns HTTP 200");
    $stratPlan = $resStrat->get_data()['data']['plan'];
    $savedStrat = json_decode((string)$stratPlan['section_strategy_json'], true);
    assertRise2($savedStrat['skip_threshold_seconds'] === 75, "Custom skip threshold 75s saved successfully");
    assertRise2($savedStrat['section_order'][1] === 'Mathematics', "Custom section order updated in persistence");

    // -------------------------------------------------------------------------
    // Section 8: REFOCUS Planner Handoff
    // -------------------------------------------------------------------------
    echo "\n--- Section 8: REFOCUS Planner Handoff ---\n";

    $currRev2 = (int)$stratPlan['version'];
    $actHandoff = 'act_handoff_' . $suffix;
    $taskPayload = [
        'title'       => 'Master Rotational Mechanics Moment of Inertia',
        'focus_area'  => 'Physics Speed Sprint',
        'target_date' => date('Y-m-d', strtotime('+2 days')),
    ];

    $resHandoff = $ctl->handoffToPlanner(riseRq2('POST', '/rise/exam-plan/planner-handoff', [
        'task'              => $taskPayload,
        'action_id'         => $actHandoff,
        'expected_revision' => $currRev2,
    ]));
    assertRise2($resHandoff->get_status() === 201, "POST /rise/exam-plan/planner-handoff returns HTTP 201 Created");
    
    $handoffData = $resHandoff->get_data()['data'];
    $createdTask = $handoffData['task'];
    assertRise2(!empty($createdTask['task_id']), "Planner handoff generates unique task_id: " . ($createdTask['task_id'] ?? ''));
    assertRise2($createdTask['title'] === 'Master Rotational Mechanics Moment of Inertia', "Planner task title matches submitted payload");

    // Verify task is included in student exam plan read
    $resPlanUpdated = $ctl->getExamPlan(riseRq2('GET', '/rise/exam-plan'));
    $tasksInPlan = $resPlanUpdated->get_data()['data']['plan']['linked_planner_tasks'];
    assertRise2(count($tasksInPlan) >= 1, "Student plan reflects newly linked planner task");
    assertRise2($tasksInPlan[0]['task_id'] === $createdTask['task_id'], "Linked task verified in GET /rise/exam-plan");

    // -------------------------------------------------------------------------
    // Section 9: Debrief Analytics with Explicit Denominators
    // -------------------------------------------------------------------------
    echo "\n--- Section 9: Debrief Analytics with Explicit Denominators ---\n";

    // Seed 1 completed rehearsal for Student A
    $attemptUid = 'reh_slice2_' . $suffix;
    $wpdb->insert("{$p}cnm_rise_rehearsal_attempts", [
        'attempt_uid'             => $attemptUid,
        'student_id'              => $stuA,
        'rehearsal_id'            => 101,
        'title'                   => 'JEE Physics Rehearsal Mock A',
        'exam_type'               => 'JEE',
        'rehearsal_type'          => 'sectional',
        'marking_rules_json'      => wp_json_encode(['correct' => 4, 'incorrect' => -1, 'unattempted' => 0]),
        'duration_seconds'        => 1800,
        'elapsed_seconds'         => 940,
        'status'                  => 'submitted',
        'score_obtained'          => 11.00,
        'max_score'               => 16.00,
        'score_summary_json'      => wp_json_encode([
            'correct_count'     => 3,
            'incorrect_count'   => 1,
            'unattempted_count' => 0,
            'attempted_count'   => 4,
            'accuracy_pct'      => 75.0,
            'percentage'        => 68.8,
        ]),
        'questions_snapshot_json' => wp_json_encode([
            ['id' => 'q1'], ['id' => 'q2'], ['id' => 'q3'], ['id' => 'q4']
        ]),
        'debrief_reflection_json' => wp_json_encode([
            'pressure_rating'   => 3,
            'focus_rating'      => 4,
            'pacing_reflection' => 'balanced',
            'worked_notes'      => 'Energy conservation method was quick and clean.',
            'blocker_notes'     => 'Struggled with tension vector components on question 3.',
        ]),
        'version'                 => 10,
        'action_id'               => 'act_seed_' . $suffix,
        'action_ledger_json'      => wp_json_encode([]),
        'is_test_fixture'         => 1,
        'started_at'              => current_time('mysql'),
        'submitted_at'            => current_time('mysql'),
    ]);

    // Student reads debrief analytics
    $resAnalytics = $ctl->getAnalytics(riseRq2('GET', '/rise/analytics'));
    assertRise2($resAnalytics->get_status() === 200, "GET /rise/analytics returns HTTP 200");
    $analyticsData = $resAnalytics->get_data()['data']['analytics'];

    // Verify explicit denominator fields
    assertRise2((int)$analyticsData['total_completed_rehearsals'] >= 1, "total_completed_rehearsals >= 1");
    assertRise2((int)$analyticsData['total_correct'] === 3, "total_correct = 3");
    assertRise2((int)$analyticsData['total_incorrect'] === 1, "total_incorrect = 1");
    assertRise2((int)$analyticsData['total_questions_attempted'] === 4, "total_questions_attempted = 4");
    assertRise2(strpos((string)$analyticsData['accuracy_display'], '3 of 4 attempted correct') !== false, "accuracy_display includes explicit denominator: '3 of 4 attempted correct'");
    assertRise2(strpos((string)$analyticsData['score_display'], '11.00 / 16.00') !== false, "score_display includes explicit denominator: '11.00 / 16.00 total points'");

    // Verify time allocation and pacing
    $timeAlloc = $analyticsData['time_allocation'];
    assertRise2((int)$timeAlloc['total_seconds'] === 940, "Time allocation total_seconds = 940");
    assertRise2((int)$timeAlloc['avg_seconds_per_q'] === 235, "Avg seconds per question = 235s (940 / 4)");
    assertRise2((int)$analyticsData['pacing_distribution']['balanced'] >= 1, "Pacing distribution records 1 balanced rehearsal");

    // Verify pressure & focus markers
    $pressure = $analyticsData['pressure_markers'];
    assertRise2((float)$pressure['avg_pressure_rating'] === 3.0, "avg_pressure_rating = 3.0");
    assertRise2((float)$pressure['avg_focus_rating'] === 4.0, "avg_focus_rating = 4.0");

    // Parent reads debrief analytics (verify student reflection redaction)
    wp_set_current_user($parentA);
    $resParAnalytics = $ctl->getAnalytics(riseRq2('GET', '/rise/analytics', ['target_student_id' => $stuA]));
    assertRise2($resParAnalytics->get_status() === 200, "Parent GET /rise/analytics returns HTTP 200");
    $parAnalyticsData = $resParAnalytics->get_data()['data']['analytics'];
    $parRecent = $parAnalyticsData['recent_debriefs'][0]['debrief'];
    assertRise2(
        $parRecent['worked_notes'] === '[Private to student]' && $parRecent['blocker_notes'] === '[Private to student]',
        "Parent privacy check: student debrief reflection notes redacted as [Private to student]"
    );

    // Verify truth in advertising: zero unsupported readiness claims
    assertRise2(strpos(riseJson2($resAnalytics), '98% ready') === false, "Truth in advertising: zero unsupported diagnostic claims");

} catch (Throwable $e) {
    echo "  [ERROR] Uncaught exception: " . $e->getMessage() . "\n";
    $failed++;
} finally {
    // -------------------------------------------------------------------------
    // Section 10: Fixture Teardown & Post-Run Invariants Check
    // -------------------------------------------------------------------------
    echo "\n--- Section 10: Teardown & Post-Run Invariants Check ---\n";

    purgeRise2Users($createdUserIds);
    $remainingUsers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}users WHERE user_login LIKE 'rise2_%'");
    assertRise2($remainingUsers === 0, "Teardown: zero leftover rise2_% test users in wp_users");

    $remainingPlans = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_rise_exam_plans WHERE is_test_fixture = 1");
    assertRise2($remainingPlans === 0, "Teardown: zero leftover test fixtures in wp_cnm_rise_exam_plans");

    $remainingAttempts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_rise_rehearsal_attempts WHERE is_test_fixture = 1");
    assertRise2($remainingAttempts === 0, "Teardown: zero leftover test fixtures in wp_cnm_rise_rehearsal_attempts");

    // Verify DB Invariants
    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $s4657After    = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 4657");
    $rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    assertRise2($s96ScoreAfter && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01, "Post-check: Student 96 score row 167 = 175.00");
    assertRise2($s96ToolsAfter === 17, "Post-check: Student 96 universal tool states count = 17");
    assertRise2(!empty($s95Row24After) && ($s95Row24After['updated_at'] ?? '') === '2026-10-24 01:36:31', "Post-check: Student 95 row 24 intact");
    assertRise2($s4657After === $s4657Before, "Post-check: Historical student 4657 rows unchanged");
    assertRise2($rev336After === 2, "Post-check: Founder review rows 336 and 337 intact");
}

echo "\n====================================================================\n";
echo "  RISE SLICE 2 BACKEND SUITE SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
echo "====================================================================\n\n";

exit($failed > 0 ? 1 : 0);
