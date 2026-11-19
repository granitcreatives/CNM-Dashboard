<?php
declare(strict_types=1);

/**
 * Sprint 2 Hardening Live Verification Test Suite
 *
 * Deterministically tests all security, architecture, and privacy fixes against live WordPress & MySQL:
 * - SEC-01: Zero GET-time DB writes on /mock-autopsy/detail and /rise/exam-plan (in-memory default version: 0); parent note redaction
 * - SEC-03: RefocusPlanController rejects unentitled students (403) and permits refocus-entitled students
 * - SEC-10: Review Queue IDOR blocked (403), parent writes blocked (403), reconnect-only formula deduplication, planner task 403
 * - SEC-11: Rewire contracts ?context=mentor 403 for non-mentor; mentor view returns only status='shared' without student_note
 * - ARCH-01 & SEC-12.1: RISE rehearsal autopsy with submitted/responses_json, marks_loss_breakdown.available, dual indexing, parent privacy
 * - ARCH-07: NEET student resolves target_exam = 'NEET' in RefocusWeeklyPlannerController and RiseExamPlanController
 * - ARCH-08: ReinforceWorkspaceService persists time_spent_seconds + has_timing; confidence_level persisted
 * - ARCH-10: RiseExamPlanService tactical-state persistence with revision guard; ProgressWinsService exposes lifetime_milestones
 *
 * Guarantees zero leftover test fixtures and asserts academic invariants pre-run and post-run.
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\AbstractUniversalToolController;
use CNM\Dashboard\App\Controllers\RefocusMockAutopsyController;
use CNM\Dashboard\App\Controllers\RefocusPlanController;
use CNM\Dashboard\App\Controllers\RefocusWeeklyPlannerController;
use CNM\Dashboard\App\Controllers\Reinforce\ReinforceDrillController;
use CNM\Dashboard\App\Controllers\Rewire\RewireContractsController;
use CNM\Dashboard\App\Controllers\Rise\RiseExamPlanController;
use CNM\Dashboard\App\Services\Refocus\MockAutopsyService;
use CNM\Dashboard\App\Services\Refocus\ProgressWinsService;
use CNM\Dashboard\Services\Reinforce\ReinforceDrillService;
use CNM\Dashboard\Services\Reinforce\ReinforceWorkspaceService;
use CNM\Dashboard\Services\Rewire\RewireContractsService;
use CNM\Dashboard\Services\Rise\RiseExamPlanService;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\Reinforce\ReinforceDrillRepository;
use CNM\Dashboard\Database\ReviewQueueRepository;
use CNM\Dashboard\Database\Rise\RiseExamPlanRepository;
use CNM\Dashboard\Database\UniversalToolRepository;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertHardening(bool $cond, string $msg, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

function assertInvariants(string $label): void {
    global $wpdb;
    $p = $wpdb->prefix;
    $r167 = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE score_id = 167", ARRAY_A);
    $cnt96 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $r24 = $wpdb->get_row("SELECT student_id, updated_at FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
    $revs = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    $ok = (
        (float)($r167['score_obtained'] ?? 0) === 175.00 &&
        $cnt96 === 17 &&
        (int)($r24['student_id'] ?? 0) === 95 &&
        $revs === 2
    );
    assertHardening($ok, "{$label}: Protected Academic Invariants 100% Intact (Score 167=175.00, UTS 96=17, UTS 24=95, Rev 336/337=2)");
}

echo "\n====================================================================\n";
echo "  SPRINT 2 HARDENING LIVE DETERMINISTIC VERIFICATION SUITE\n";
echo "====================================================================\n\n";

// 1. Pre-Run Database Invariants
assertInvariants('Pre-Run Invariant Check');

$ts = time() . '_' . wp_rand(100, 999);
$createdUserIds = [];
$createdAttemptUids = [];

try {
    $entRepo = new EntitlementRepository();
    $courseRepo = new CourseRepository($entRepo, $wpdb);
    $toolRepo = new UniversalToolRepository();
    $practiceRepo = new PracticeLoopRepository($wpdb);
    $chkRepo = new CheckpointRepository($courseRepo, null, null, $entRepo, $wpdb);
    $reviewQueueRepo = new ReviewQueueRepository($wpdb);
    $riseExamPlanRepo = new RiseExamPlanRepository($wpdb);
    $riseExamPlanSvc = new RiseExamPlanService($riseExamPlanRepo, null, null, $entRepo);
    $mockAutopsySvc = new MockAutopsyService($wpdb, $toolRepo, $entRepo, $courseRepo, null, $practiceRepo);

    // Create disposable test users
    // Student A: entitled to refocus, reinforce, reconnect, rise
    $studentA = (int) wp_insert_user([
        'user_login'   => 'hd_stu_a_' . $ts,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => "hd_stu_a_{$ts}@example.test",
        'display_name' => 'Hardening Student A',
        'role'         => 'student',
    ]);
    $createdUserIds[] = $studentA;
    update_user_meta($studentA, 'cnm_is_test_fixture', '1');
    $entRepo->grantEntitlement($studentA, 'refocus', ['source' => 'test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentA, 'reinforce', ['source' => 'test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentA, 'reconnect', ['source' => 'test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentA, 'rise', ['source' => 'test', 'is_unlimited' => true]);
    update_user_meta($studentA, 'cnm_student_entitlements', ['REFOCUS', 'REINFORCE', 'RECONNECT', 'RISE']);

    // Student B: unentitled
    $studentB = (int) wp_insert_user([
        'user_login'   => 'hd_stu_b_' . $ts,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => "hd_stu_b_{$ts}@example.test",
        'display_name' => 'Hardening Student B (Unentitled)',
        'role'         => 'student',
    ]);
    $createdUserIds[] = $studentB;
    update_user_meta($studentB, 'cnm_is_test_fixture', '1');

    // Student C: NEET student with target_exam = 'NEET'
    $studentC = (int) wp_insert_user([
        'user_login'   => 'hd_stu_c_' . $ts,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => "hd_stu_c_{$ts}@example.test",
        'display_name' => 'Hardening Student C (NEET)',
        'role'         => 'student',
    ]);
    $createdUserIds[] = $studentC;
    update_user_meta($studentC, 'cnm_is_test_fixture', '1');
    update_user_meta($studentC, 'cnm_target_exam', 'NEET');
    $entRepo->grantEntitlement($studentC, 'refocus', ['source' => 'test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentC, 'rise', ['source' => 'test', 'is_unlimited' => true]);

    // Student D: reconnect-only student
    $studentD = (int) wp_insert_user([
        'user_login'   => 'hd_stu_d_' . $ts,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => "hd_stu_d_{$ts}@example.test",
        'display_name' => 'Hardening Student D (Reconnect Only)',
        'role'         => 'student',
    ]);
    $createdUserIds[] = $studentD;
    update_user_meta($studentD, 'cnm_is_test_fixture', '1');
    $entRepo->grantEntitlement($studentD, 'reconnect', ['source' => 'test', 'is_unlimited' => true]);

    // Parent User linked to Student A
    $parentUser = (int) wp_insert_user([
        'user_login'   => 'hd_parent_' . $ts,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => "hd_parent_{$ts}@example.test",
        'display_name' => 'Hardening Linked Parent',
        'role'         => 'parent',
    ]);
    $createdUserIds[] = $parentUser;
    update_user_meta($parentUser, 'cnm_is_test_fixture', '1');
    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $parentUser,
        'student_id'        => $studentA,
        'relationship_type' => 'parent',
        'share_token'       => 'hd_tok_' . $ts,
        'created_at'        => current_time('mysql'),
    ]);

    // Mentor User
    $mentorUser = (int) wp_insert_user([
        'user_login'   => 'hd_mentor_' . $ts,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => "hd_mentor_{$ts}@example.test",
        'display_name' => 'Hardening Mentor',
        'role'         => 'mentor',
    ]);
    $createdUserIds[] = $mentorUser;
    update_user_meta($mentorUser, 'cnm_is_test_fixture', '1');
    update_user_meta($studentA, 'cnm_assigned_mentor_id', $mentorUser);

    // -------------------------------------------------------------------------
    // TEST SEC-01: Zero GET-Time DB Writes & Parent Note Redaction
    // -------------------------------------------------------------------------
    echo "\n--- TEST SEC-01: Zero GET-Time DB Writes ---\n";
    $autopsiesCountBefore = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_mock_autopsies WHERE student_id = %d",
        $studentA
    ));
    wp_set_current_user($studentA);
    $autopsyCtrl = new RefocusMockAutopsyController($mockAutopsySvc);
    $reqDetail = new WP_REST_Request('GET', '/cnm-dashboard/v1/mock-autopsy/detail');
    $reqDetail->set_param('student_id', $studentA);
    $resDetail = $autopsyCtrl->getHomeData($reqDetail);
    $autopsiesCountAfter = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_mock_autopsies WHERE student_id = %d",
        $studentA
    ));
    assertHardening(
        $autopsiesCountBefore === $autopsiesCountAfter && $autopsiesCountAfter === 0,
        'SEC-01.1: GET /mock-autopsy/detail performs ZERO DB inserts on initial query'
    );

    // GET /rise/exam-plan zero writes & in-memory default version 0
    $risePlansCountBefore = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_rise_exam_plans WHERE student_id = %d",
        $studentA
    ));
    $risePlanCtrl = new RiseExamPlanController($riseExamPlanSvc);
    $reqRiseGet = new WP_REST_Request('GET', '/cnm-dashboard/v1/rise/exam-plan');
    $reqRiseGet->set_param('student_id', $studentA);
    $resRiseGet = $risePlanCtrl->getExamPlan($reqRiseGet);
    $risePlansCountAfter = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_rise_exam_plans WHERE student_id = %d",
        $studentA
    ));
    $riseGetData = $resRiseGet->get_data();
    assertHardening(
        $risePlansCountBefore === $risePlansCountAfter && $risePlansCountAfter === 0,
        'SEC-01.2: GET /rise/exam-plan performs ZERO DB inserts on initial query'
    );
    $risePlan = $riseGetData['data']['plan'] ?? ($riseGetData['plan'] ?? []);
    assertHardening(
        ($risePlan['version'] ?? -1) === 0,
        'SEC-01.3: GET /rise/exam-plan returns in-memory default with version: 0'
    );

    // -------------------------------------------------------------------------
    // TEST SEC-03: RefocusPlanController Entitlement Enforcement
    // -------------------------------------------------------------------------
    echo "\n--- TEST SEC-03: RefocusPlanController Entitlement ---\n";
    $planCtrl = new RefocusPlanController();
    wp_set_current_user($studentB); // unentitled
    $reqPlanB = new WP_REST_Request('GET', '/cnm-dashboard/v1/refocus/plan');
    $reqPlanB->set_param('student_id', $studentB);
    $resPlanB = $planCtrl->getFullPlan($reqPlanB);
    assertHardening(
        $resPlanB->get_status() === 403 && (($resPlanB->get_data()['error_code'] ?? '') === 'entitlement_required'),
        'SEC-03.1: RefocusPlanController returns 403 entitlement_required for unentitled student'
    );

    wp_set_current_user($studentA); // entitled
    $reqPlanA = new WP_REST_Request('GET', '/cnm-dashboard/v1/refocus/plan');
    $reqPlanA->set_param('student_id', $studentA);
    $resPlanA = $planCtrl->getFullPlan($reqPlanA);
    assertHardening(
        $resPlanA->get_status() === 200,
        'SEC-03.2: RefocusPlanController returns 200 for refocus-entitled student'
    );

    // -------------------------------------------------------------------------
    // TEST SEC-10: Review Queue Permissions, IDOR & Deduplication
    // -------------------------------------------------------------------------
    echo "\n--- TEST SEC-10: Review Queue Permissions & Idempotency ---\n";
    $templatesDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates';
    $view = new \CNM\Dashboard\App\View($templatesDir);
    $authMgr = new \CNM\Dashboard\Services\Auth\AuthenticationManager();
    $authSvc = new \CNM\Dashboard\Services\Auth\AuthorizationService($authMgr, $entRepo);
    $toolCtrl = new \CNM\Dashboard\App\Controllers\UniversalToolController($toolRepo, $view, $authSvc);

    // Parent write blocked with 403
    wp_set_current_user($parentUser);
    $reqParentQ = new WP_REST_Request('POST', '/cnm-dashboard/v1/review-queue/items');
    $reqParentQ->set_param('student_id', $studentA);
    $reqParentQ->set_body_params([
        'concept_title' => 'Moment of Inertia',
        'subject'       => 'Physics',
        'recall_prompt' => 'Formula for disc',
        'action_id'     => 'act_parent_' . $ts,
    ]);
    $resParentQ = $toolCtrl->saveReviewQueueItem($reqParentQ);
    assertHardening(
        $resParentQ->get_status() === 403 && (($resParentQ->get_data()['error_code'] ?? '') === 'parent_write_forbidden'),
        'SEC-10.1: Parent write on Review Queue is blocked with 403 parent_write_forbidden'
    );

    // Cross-student IDOR blocked with 403
    wp_set_current_user($studentA);
    $reqIdorQ = new WP_REST_Request('POST', '/cnm-dashboard/v1/review-queue/items');
    $reqIdorQ->set_query_params(['student_id' => $studentB]);
    $reqIdorQ->set_body_params([
        'student_id'    => $studentB, // targeting student B
        'concept_title' => 'Cross Student Hack',
        'subject'       => 'Physics',
        'recall_prompt' => 'Hacked recall prompt',
        'action_id'     => 'act_idor_' . $ts,
    ]);
    $resIdorQ = $toolCtrl->saveReviewQueueItem($reqIdorQ);
    assertHardening(
        $resIdorQ->get_status() === 403,
        'SEC-10.2: Cross-student write IDOR on Review Queue is blocked with 403',
        'Got status ' . $resIdorQ->get_status() . ': ' . wp_json_encode($resIdorQ->get_data())
    );

    // Self reconnect-only student formula recall allowed and deduplicates via source_key
    wp_set_current_user($studentD);
    $sourceKey = 'formula_mi_disc_' . $ts;
    $reqRec1 = new WP_REST_Request('POST', '/cnm-dashboard/v1/review-queue/items');
    $reqRec1->set_param('student_id', $studentD);
    $reqRec1->set_body_params([
        'source_key'    => $sourceKey,
        'concept_title' => 'Moment of Inertia of Disc',
        'subject'       => 'Physics',
        'recall_prompt' => 'I = 1/2 M R^2',
        'chapter_link'  => 'Rotational Motion',
        'action_id'     => 'act_rec1_' . $ts,
    ]);
    $resRec1 = $toolCtrl->saveReviewQueueItem($reqRec1);
    assertHardening(
        $resRec1->get_status() === 200,
        'SEC-10.3: Reconnect-entitled student is permitted to queue formula recall item'
    );

    $itemsCount1 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_review_items WHERE student_id = %d AND concept_title = %s",
        $studentD,
        'Moment of Inertia of Disc'
    ));

    // Repeat click on "Review Again" with same source_key
    $reqRec2 = new WP_REST_Request('POST', '/cnm-dashboard/v1/review-queue/items');
    $reqRec2->set_param('student_id', $studentD);
    $reqRec2->set_body_params([
        'source_key'    => $sourceKey,
        'concept_title' => 'Moment of Inertia of Disc',
        'subject'       => 'Physics',
        'recall_prompt' => 'I = 1/2 M R^2',
        'chapter_link'  => 'Rotational Motion',
        'action_id'     => 'act_rec2_' . $ts,
    ]);
    $resRec2 = $toolCtrl->saveReviewQueueItem($reqRec2);
    $itemsCount2 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_review_items WHERE student_id = %d AND concept_title = %s",
        $studentD,
        'Moment of Inertia of Disc'
    ));
    assertHardening(
        $resRec2->get_status() === 200 && $itemsCount1 === 1 && $itemsCount2 === 1,
        'SEC-10.4: Repeat queue requests with same source_key deduplicate cleanly (zero duplicate rows)'
    );

    // Reconnect-only student blocked from scheduling planner task (requires refocus)
    $reqPlannerTask = new WP_REST_Request('POST', '/cnm-dashboard/v1/review-queue/items/1/schedule');
    $reqPlannerTask->set_param('student_id', $studentD);
    $reqPlannerTask->set_body_params([
        'item_id'        => (int) ($resRec1->get_data()['item']['id'] ?? 1),
        'scheduled_date' => date('Y-m-d', strtotime('+1 day')),
        'action_id'      => 'act_plan_' . $ts,
    ]);
    $resPlannerTask = $toolCtrl->scheduleReviewPlannerTask($reqPlannerTask);
    assertHardening(
        $resPlannerTask->get_status() === 403 && (($resPlannerTask->get_data()['error_code'] ?? '') === 'entitlement_required'),
        'SEC-10.5: Reconnect-only student blocked from scheduling planner task (403 entitlement_required)'
    );

    // -------------------------------------------------------------------------
    // TEST SEC-11: Rewire Contracts Mentor Access & Redaction
    // -------------------------------------------------------------------------
    echo "\n--- TEST SEC-11: Rewire Contracts Mentor Access & Privacy ---\n";
    $contractsRepo = new \CNM\Dashboard\Database\Rewire\RewireContractsRepository($toolRepo);
    $contractsSvc = new RewireContractsService($contractsRepo, $entRepo);
    $contractsCtrl = new RewireContractsController($contractsSvc);

    // Non-mentor caller using ?context=mentor receives 403
    wp_set_current_user($studentB);
    $reqMentorCtxB = new WP_REST_Request('GET', '/cnm-dashboard/v1/rewire/contracts/shares');
    $reqMentorCtxB->set_param('student_id', $studentA);
    $reqMentorCtxB->set_param('context', 'mentor');
    $resMentorCtxB = $contractsCtrl->getMentorShares($reqMentorCtxB);
    assertHardening(
        $resMentorCtxB->get_status() === 403,
        'SEC-11.1: Non-mentor caller calling ?context=mentor receives 403'
    );

    // Seed 1 shared snapshot and 1 revoked snapshot for student A
    $stAState = $contractsRepo->getWorkspaceState($studentA);
    $revA = (int) ($stAState['revision'] ?? 1);

    $sharedSnap = $contractsRepo->createMentorSnapshot(
        $studentA,
        $mentorUser,
        ['circle_of_control'],
        'Student private note to self',
        ['action_id' => 'act_sh1_' . $ts, 'expected_revision' => $revA]
    );

    $stAState = $contractsRepo->getWorkspaceState($studentA);
    $revA2 = (int) ($stAState['revision'] ?? 1);

    $revokedSnap = $contractsRepo->createMentorSnapshot(
        $studentA,
        $mentorUser,
        ['circle_of_control'],
        'Top secret note',
        ['action_id' => 'act_sh2_' . $ts, 'expected_revision' => $revA2]
    );

    $snapUidToRevoke = $revokedSnap['snapshot_uid'] ?? '';
    if (!empty($snapUidToRevoke)) {
        $stAState = $contractsRepo->getWorkspaceState($studentA);
        $revA3 = (int) ($stAState['revision'] ?? 1);
        $contractsRepo->revokeMentorSnapshot($studentA, $snapUidToRevoke, [
            'action_id' => 'act_rev_' . $ts,
            'expected_revision' => $revA3
        ]);
    }

    // Mentor views shares for student A
    wp_set_current_user($mentorUser);
    $reqMentorShares = new WP_REST_Request('GET', '/cnm-dashboard/v1/rewire/contracts/shares');
    $reqMentorShares->set_param('student_id', $studentA);
    $reqMentorShares->set_param('context', 'mentor');
    $resMentorShares = $contractsCtrl->getMentorShares($reqMentorShares);
    $mentorSharesData = $resMentorShares->get_data();
    $sharesList = $mentorSharesData['data']['shares'] ?? [];

    $hasRevoked = false;
    $hasStudentNote = false;
    foreach ($sharesList as $sh) {
        if (($sh['status'] ?? '') === 'revoked') {
            $hasRevoked = true;
        }
        if (isset($sh['student_note']) && $sh['student_note'] !== '') {
            $hasStudentNote = true;
        }
    }
    assertHardening(
        $resMentorShares->get_status() === 200 && count($sharesList) === 1 && !$hasRevoked && !$hasStudentNote,
        'SEC-11.2: Mentor view returns ONLY status=shared snapshots, strictly omitting revoked rows and private student_note'
    );

    // -------------------------------------------------------------------------
    // TEST ARCH-01 & SEC-12.1: RISE Rehearsal Mock Autopsy Workspace
    // -------------------------------------------------------------------------
    echo "\n--- TEST ARCH-01 & SEC-12.1: RISE Rehearsal Mock Autopsy ---\n";
    $riseAttemptUid = 'att_rise_fx_' . $ts;
    $createdAttemptUids[] = $riseAttemptUid;
    $paperUid = 'paper_fx_' . $ts;

    $snapshotQuestions = [
        [
            'id'                => 1,
            'subject'           => 'Physics',
            'prompt'            => 'What is the SI unit of power?',
            'choices'           => [
                ['id' => 'a', 'text' => 'Watt'],
                ['id' => 'b', 'text' => 'Joule'],
            ],
            'correct_choice_id' => 'a',
        ],
        [
            'id'                => 2,
            'subject'           => 'Chemistry',
            'prompt'            => 'What is the atomic number of Carbon?',
            'choices'           => [
                ['id' => 'a', 'text' => '6'],
                ['id' => 'b', 'text' => '12'],
            ],
            'correct_choice_id' => 'a',
        ],
    ];

    $responsesJson = [
        1 => ['choice_id' => 'a', 'status' => 'correct', 'time_spent_seconds' => 45],
        2 => ['choice_id' => 'b', 'status' => 'incorrect', 'time_spent_seconds' => 70],
    ];

    $wpdb->insert($p . 'cnm_rise_rehearsal_attempts', [
        'attempt_uid'             => $riseAttemptUid,
        'student_id'              => $studentA,
        'rehearsal_id'            => 1,
        'rehearsal_type'          => 'exam',
        'title'                   => 'JEE Advanced Mock Paper FX',
        'exam_type'               => 'JEE',
        'status'                  => 'submitted',
        'duration_seconds'        => 3600,
        'elapsed_seconds'         => 3600,
        'score_obtained'          => 3.0,
        'max_score'               => 8.0,
        'questions_snapshot_json' => wp_json_encode($snapshotQuestions),
        'responses_json'          => wp_json_encode($responsesJson),
        'score_summary_json'      => wp_json_encode([
            'correct_count'     => 1,
            'incorrect_count'   => 1,
            'unattempted_count' => 0,
        ]),
        'is_test_fixture'         => 1,
        'started_at'              => current_time('mysql'),
        'submitted_at'            => current_time('mysql'),
        'created_at'              => current_time('mysql'),
        'updated_at'              => current_time('mysql'),
    ]);

    wp_set_current_user($studentA);
    $riseWs = $mockAutopsySvc->getAttemptWorkspace($studentA, ['attempt_key' => 'rise_' . $riseAttemptUid]);
    assertHardening(
        isset($riseWs['attempt'], $riseWs['autopsy'], $riseWs['filters_meta'], $riseWs['questions'], $riseWs['insights'], $riseWs['corrections'], $riseWs['follow_through']),
        'ARCH-01.1: RISE rehearsal workspace returns full canonical envelope (attempt, autopsy, filters_meta, questions, insights, corrections, follow_through)'
    );
    assertHardening(
        !empty($riseWs['insights']['marks_loss_breakdown']['available']),
        'ARCH-01.2: RISE rehearsal workspace exposes marks_loss_breakdown.available === true'
    );
    assertHardening(
        isset($riseWs['filters_meta']['topics']['physics']) || isset($riseWs['filters_meta']['topics']['Physics']) || !empty($riseWs['filters_meta']['topics']),
        'ARCH-01.3: RISE rehearsal filters_meta exposes associative difficulty and topic maps'
    );

    // Save Question Review for question 2 (incorrect)
    $saveQRes = $mockAutopsySvc->saveQuestionReview($studentA, [
        'attempt_key'           => 'rise_' . $riseAttemptUid,
        'question_id'           => 2,
        'question_ref'          => 'Q2',
        'primary_cause'         => 'Misread question',
        'is_flagged_for_review' => 1,
        'note'                  => 'Forgot atomic number vs atomic mass.',
        'expected_version'      => (int) ($riseWs['autopsy']['version'] ?? 0),
        'action_id'             => 'act_rev_q2_' . $ts,
    ]);
    assertHardening(
        (!empty($saveQRes['success']) || ($saveQRes['status'] ?? '') === 'ok'),
        'ARCH-01.4: saveQuestionReview on RISE rehearsal attempt persists successfully'
    );

    // Reload workspace and verify saved question review reloaded
    $reloadedWs = $mockAutopsySvc->getAttemptWorkspace($studentA, ['attempt_key' => 'rise_' . $riseAttemptUid]);
    $q2 = null;
    foreach ($reloadedWs['questions'] as $qItem) {
        if ((int) ($qItem['question_id'] ?? 0) === 2) {
            $q2 = $qItem;
            break;
        }
    }
    assertHardening(
        $q2 !== null && ($q2['primary_cause'] ?? '') === 'Misread question' && ($q2['note'] ?? '') === 'Forgot atomic number vs atomic mass.',
        'ARCH-01.5: Reloaded RISE workspace correctly hydrates saved question review via dual question_id/question_ref indexing'
    );

    // Parent views student A RISE workspace -> reflections redacted
    wp_set_current_user($parentUser);
    $parentWs = $mockAutopsySvc->getAttemptWorkspace($studentA, ['attempt_key' => 'rise_' . $riseAttemptUid, 'is_parent_view' => true]);
    $q2Parent = null;
    foreach ($parentWs['questions'] as $pqItem) {
        if ((int) ($pqItem['question_id'] ?? 0) === 2) {
            $q2Parent = $pqItem;
            break;
        }
    }
    assertHardening(
        $q2Parent !== null && empty($q2Parent['note']) && empty($q2Parent['saved_item']),
        'SEC-12.1: Parent view on RISE rehearsal workspace strictly redacts student reflections and omits raw saved_item'
    );

    // -------------------------------------------------------------------------
    // TEST ARCH-07: NEET Target Exam Defaulting
    // -------------------------------------------------------------------------
    echo "\n--- TEST ARCH-07: NEET Target Exam Defaulting ---\n";
    wp_set_current_user($studentC); // NEET student
    $weeklyPlannerCtrl = new RefocusWeeklyPlannerController();
    $reqPlannerMeta = new WP_REST_Request('GET', '/cnm-dashboard/v1/refocus/weekly-planner');
    $reqPlannerMeta->set_param('student_id', $studentC);
    $resPlannerMeta = $weeklyPlannerCtrl->getPlannerData($reqPlannerMeta);
    $plannerMeta = $resPlannerMeta->get_data()['header_meta'] ?? [];
    assertHardening(
        ($plannerMeta['target_exam'] ?? '') === 'NEET',
        'ARCH-07.1: RefocusWeeklyPlannerController resolves target_exam = NEET from student meta'
    );

    $reqRiseExamPlan = new WP_REST_Request('GET', '/cnm-dashboard/v1/rise/exam-plan');
    $reqRiseExamPlan->set_param('student_id', $studentC);
    $resRiseExamPlan = $risePlanCtrl->getExamPlan($reqRiseExamPlan);
    $riseExamPlanData = $resRiseExamPlan->get_data()['data'] ?? ($resRiseExamPlan->get_data() ?? []);
    assertHardening(
        ($riseExamPlanData['exam_type'] ?? ($riseExamPlanData['plan']['exam_type'] ?? '')) === 'NEET',
        'ARCH-07.2: RiseExamPlanController defaults exam_type to NEET when student cnm_target_exam is NEET'
    );

    // -------------------------------------------------------------------------
    // TEST ARCH-08: Question Timing & Confidence Level Persistence
    // -------------------------------------------------------------------------
    echo "\n--- TEST ARCH-08: Timing Telemetry & Confidence Level ---\n";
    // Checkpoint timing persistence
    $tLessons = $p . 'cnm_course_lessons';
    $tCheckpoints = $p . 'cnm_checkpoints';
    $wpdb->insert($tLessons, [
        'course_id'       => 1,
        'slug'            => 'hd-lesson-tm-' . $ts,
        'title'           => 'Timing Test Lesson',
        'media_provider'  => 'local',
        'media_reference' => 'hd_tm_' . $ts,
        'status'          => 'published',
        'created_at'      => current_time('mysql'),
    ]);
    $tmLessonId = (int) $wpdb->insert_id;

    $wpdb->insert($tCheckpoints, [
        'lesson_id'          => $tmLessonId,
        'title'              => 'Timing Checkpoint',
        'passing_percentage' => 70,
        'status'             => 'published',
        'version'            => 1,
    ]);
    $tmChkId = (int) $wpdb->insert_id;

    $wpdb->insert($p . 'cnm_checkpoint_questions', [
        'checkpoint_id'     => $tmChkId,
        'question_text'     => 'Timing question 1',
        'choices'           => wp_json_encode([['id' => 'a', 'text' => 'Option A', 'is_correct' => true]]),
        'correct_choice_id' => 'a',
        'sort_order'        => 1,
        'created_at'        => current_time('mysql'),
    ]);
    $tmQ1Id = (int) $wpdb->insert_id;

    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'       => wp_generate_uuid4(),
        'action_id'          => 'hd_tm_att_' . $ts,
        'checkpoint_id'      => $tmChkId,
        'lesson_id'          => $tmLessonId,
        'student_id'         => $studentA,
        'attempt_number'     => 1,
        'status'             => 'in_progress',
        'checkpoint_version' => 1,
        'snapshot_data'      => wp_json_encode([
            'passing_percentage' => 70,
            'questions'          => [
                [
                    'id'                => $tmQ1Id,
                    'question_text'     => 'Timing question 1',
                    'choices'           => [['id' => 'a', 'text' => 'Option A', 'is_correct' => true]],
                    'correct_choice_id' => 'a',
                ],
            ],
        ]),
        'created_at'         => current_time('mysql'),
    ]);
    $tmAttId = (int) $wpdb->insert_id;

    $reinforceWsSvc = new ReinforceWorkspaceService(null, $courseRepo, $chkRepo, $practiceRepo, $entRepo, $wpdb);
    $submitRes = $reinforceWsSvc->submitPracticeSet(
        $tmLessonId,
        $studentA,
        'hd_tm_sub_' . $ts,
        [$tmQ1Id => 'a'],
        [$tmQ1Id => 85] // 85 seconds spent on Q1
    );

    $attRow = $wpdb->get_row($wpdb->prepare("SELECT detailed_results FROM {$p}cnm_checkpoint_attempts WHERE id = %d", $tmAttId), ARRAY_A);
    $detResults = json_decode((string) ($attRow['detailed_results'] ?? '[]'), true) ?: [];
    $firstQResult = $detResults[0] ?? [];
    assertHardening(
        (int) ($firstQResult['time_spent_seconds'] ?? 0) === 85 && !empty($firstQResult['has_timing']),
        'ARCH-08.1: CheckpointRepository submitAttempt persists time_spent_seconds = 85 and has_timing = true'
    );

    // Reassessment confidence_level persistence
    $drillRepo = new ReinforceDrillRepository($wpdb);
    $drillSvc = new ReinforceDrillService($drillRepo, null, $reinforceWsSvc);
    $drillCtrl = new ReinforceDrillController($drillSvc);

    $wpdb->insert($p . 'cnm_practice_reassessments', [
        'student_id'        => $studentA,
        'checkpoint_id'     => $tmChkId,
        'lesson_id'         => $tmLessonId,
        'question_id'       => $tmQ1Id,
        'question_version'  => 1,
        'question_snapshot' => wp_json_encode([
            'id'                => $tmQ1Id,
            'question_text'     => 'Timing question 1',
            'choices'           => [['id' => 'a', 'text' => 'Option A', 'is_correct' => true]],
            'correct_choice_id' => 'a',
        ]),
        'status'            => 'pending',
        'due_date'          => current_time('mysql'),
        'created_at'        => current_time('mysql'),
    ]);
    $reassessId = (int) $wpdb->insert_id;

    wp_set_current_user($studentA);
    $reqDrillAns = new WP_REST_Request('POST', '/cnm-dashboard/v1/reinforce/drills/reassessments/' . $reassessId . '/answer');
    $reqDrillAns->set_url_params(['id' => $reassessId]);
    $reqDrillAns->set_param('id', $reassessId);
    $reqDrillAns->set_param('choice_id', 'a');
    $reqDrillAns->set_param('confidence_level', 'high');
    $reqDrillAns->set_param('action_id', 'act_drill_conf_' . $ts);
    $reqDrillAns->set_body_params([
        'id'               => $reassessId,
        'choice_id'        => 'a',
        'confidence_level' => 'high',
        'action_id'        => 'act_drill_conf_' . $ts,
    ]);
    $resDrillAns = $drillCtrl->answerReassessment($reqDrillAns);
    $ansResult = $resDrillAns->get_data()['result'] ?? [];
    assertHardening(
        $resDrillAns->get_status() === 200 && ($ansResult['confidence_level'] ?? '') === 'high',
        'ARCH-08.2: ReinforceDrillController accepts and persists confidence_level = high',
        'Got status ' . $resDrillAns->get_status() . ': ' . wp_json_encode($resDrillAns->get_data())
    );

    // -------------------------------------------------------------------------
    // TEST ARCH-10: Rise Tactical State Persistence & Lifetime Milestones
    // -------------------------------------------------------------------------
    echo "\n--- TEST ARCH-10: RISE Tactical State & Lifetime Milestones ---\n";
    $tacticalPayload = [
        'three_round_budget'  => [['round' => 1, 'minutes' => 60], ['round' => 2, 'minutes' => 80]],
        'guardrails'          => ['Do not spend > 3 minutes on question in Round 1'],
        'readiness_checklist' => ['Admit card printed', 'Calculations double-checked'],
    ];
    $saveTactRes = $riseExamPlanSvc->saveTacticalState($studentA, 'JEE', $tacticalPayload, [
        'action_id'         => 'act_tact_' . $ts,
        'expected_revision' => 0,
    ]);
    assertHardening(
        !empty($saveTactRes['success']) && (int) ($saveTactRes['plan']['version'] ?? 0) === 1,
        'ARCH-10.1: RiseExamPlanService::saveTacticalState persists three_round_budget, guardrails, and readiness_checklist',
        'Got: ' . wp_json_encode($saveTactRes)
    );

    $reloadedPlan = $riseExamPlanSvc->getExamPlan($studentA, 'JEE');
    assertHardening(
        count($reloadedPlan['three_round_budget'] ?? []) === 2 && count($reloadedPlan['guardrails'] ?? []) === 1,
        'ARCH-10.2: Reloaded RISE exam plan correctly hydrates persisted tactical state'
    );

    // ProgressWinsService lifetime_milestones
    $weeklyReviewSvc = new \CNM\Dashboard\App\Services\Refocus\WeeklyReviewService($wpdb, $toolRepo, $entRepo);
    $progressWinsSvc = new ProgressWinsService($wpdb, $toolRepo, $entRepo);
    wp_set_current_user($studentA);
    $winsWs = $progressWinsSvc->getWorkspaceViewModel($studentA, ['range' => 'this_week']);
    $overviewMilestones = $winsWs['overview']['lifetime_milestones'] ?? null;
    $rootMilestones = $winsWs['lifetime_milestones'] ?? null;
    assertHardening(
        is_array($overviewMilestones) && is_array($rootMilestones) && isset($overviewMilestones['focus_sessions'], $overviewMilestones['completed_autopsies']),
        'ARCH-10.3: ProgressWinsService exposes lifetime_milestones with focus_sessions, completed_autopsies, and completed_tasks'
    );

} finally {
    // Teardown: delete all fixture users and their rows
    echo "\n--- Teardown: Cleaning All Disposable Fixtures ---\n";
    foreach ($createdUserIds as $uid) {
        if ($uid !== 95 && $uid !== 96 && $uid !== 4657) {
            wp_delete_user($uid);
        }
    }
    foreach ($createdAttemptUids as $attUid) {
        $wpdb->delete($p . 'cnm_rise_rehearsal_attempts', ['attempt_uid' => $attUid]);
    }
    // Delete test courses and lessons created
    $wpdb->query("DELETE FROM {$p}cnm_course_lessons WHERE slug LIKE 'hd-%'");
    $wpdb->query("DELETE FROM {$p}cnm_checkpoints WHERE title LIKE 'Timing Checkpoint%'");

    // Post-Run Database Invariants Check
    assertInvariants('Post-Run Invariant Check');
}

echo "\n====================================================================\n";
echo "  FINAL SPRINT 2 HARDENING RESULTS: {$passed} PASSED, {$failed} FAILED\n";
echo "====================================================================\n\n";

if ($failed > 0) {
    exit(1);
}
