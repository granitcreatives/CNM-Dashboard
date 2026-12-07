<?php
declare(strict_types=1);

/**
 * REINFORCE Slice 3 Backend Integration Suite — Problem-Solving & DPP Workspace
 *
 * Verifies:
 * 1. Pre-run & post-run protected historical database invariants:
 *    - Student 96 score row 167 = 175.00 in wp_cnm_test_scores
 *    - Student 96 universal tool states count = 17
 *    - Student 95 row 24 untouched
 *    - Founder review history 336/337 untouched
 * 2. RBAC & Access Control:
 *    - Anonymous 401 on REST workspace endpoints
 *    - Unentitled student returns 403 reinforce_entitlement_required
 *    - Mentor self-access denied with 403
 *    - Cross-student access forbidden (403)
 *    - Parent accounts strictly blocked from write actions (403 parent_write_forbidden)
 *    - Parent read access to linked student returns 200 with is_parent_view: true
 * 3. Problem-Solving Workspace Data Assembly (GET /reinforce/workspace/{id}):
 *    - Strategy, setup overview, key principles, system boundary
 *    - Given / To-Find variables with SI units and diagram SVG
 *    - Stepwise walkthrough (3-4 steps with title, latex, takeaway)
 *    - Traps with avoidance guidance
 *    - Alternative method and dimensional/limiting sanity checks
 *    - DPP set overview with marking rules (+4 / -1 / 0) and time guidance
 *    - Questions list sanitization: strictly zero is_correct leakage during in-progress attempt
 * 4. Progressive Disclosure & Engagement Modes:
 *    - POST /reinforce/workspace/{id}/hint unlocks hint_text and flags engagement_mode as assisted
 *    - POST /reinforce/workspace/{id}/solution unlocks solution_text and flags engagement_mode as solution_viewed
 *    - Idempotent action_id replay verification
 * 5. Working Answer Recording & Attempt Submission:
 *    - POST /reinforce/workspace/{id}/answer records first_answer in PracticeLoopRepository
 *    - POST /reinforce/workspace/{id}/submit marks attempt against frozen snapshot
 *    - Schedules incorrect questions in cnm_practice_reassessments
 *    - Returns breakdown of independent vs assisted vs solution-viewed questions
 * 6. Web View Controller Rendering (GET /dashboard/reinforce/workspace/{id}):
 *    - Renders workspace template with layout without PHP errors
 * 7. Clean teardown and invariant verification.
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\Reinforce\ReinforceWorkspaceController;
use CNM\Dashboard\Services\Reinforce\ReinforceWorkspaceService;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\EntitlementRepository;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertSlice3(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

function rf3Rq(string $method, string $route, array $params = []): WP_REST_Request {
    $req = new WP_REST_Request($method, '/cnm-dashboard/v1' . $route);
    foreach ($params as $k => $v) {
        $req->set_param($k, $v);
    }
    return $req;
}

echo "\n====================================================================\n";
echo "  REINFORCE SLICE 3 (PROBLEM-SOLVING WORKSPACE) BACKEND SUITE\n";
echo "====================================================================\n\n";

// -----------------------------------------------------------------------------
// 0. Pre-Purge Any Orphaned rf3 Fixtures Left by Previous Runs
// -----------------------------------------------------------------------------
$courseRepo = Container::getInstance()->make(CourseRepository::class);
$chkRepo    = Container::getInstance()->make(CheckpointRepository::class);

$orphanCourses = $wpdb->get_col("SELECT id FROM {$p}cnm_courses WHERE slug LIKE 'rf3-%'");
foreach ($orphanCourses as $ocId) {
    $ocId = (int) $ocId;
    $chkIds = $wpdb->get_col($wpdb->prepare(
        "SELECT chk.id FROM {$p}cnm_checkpoints chk
         INNER JOIN {$p}cnm_course_lessons l ON l.id = chk.lesson_id
         WHERE l.course_id = %d",
        $ocId
    ));
    foreach ($chkIds as $chkId) {
        $chkId = (int) $chkId;
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_practice_events WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_practice_reassessments WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_attempts WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoints WHERE id = %d", $chkId));
    }
    $courseRepo->deleteCourse($ocId);
}

$orphanUsers = $wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'rf3_%'");
foreach ($orphanUsers as $ouId) {
    $ouId = (int) $ouId;
    $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id = %d OR student_id = %d", $ouId, $ouId));
    $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlements WHERE student_id = %d", $ouId));
    $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlement_audit_log WHERE student_id = %d OR actor_id = %d", $ouId, $ouId));
    wp_delete_user($ouId);
}

// -----------------------------------------------------------------------------
// 1. Pre-Run Database Invariants Check
// -----------------------------------------------------------------------------
echo "--- 1. Pre-Run Database Invariants ---\n";

$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95ToolBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
$revRecordsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

assertSlice3($s96ScoreBefore !== null && (float)$s96ScoreBefore['score_obtained'] === 175.00, 'Student 96 score row 167 is 175.00 before tests');
assertSlice3($s96ToolsBefore === 17, 'Student 96 universal tool states count is 17 before tests');
assertSlice3($s95ToolBefore !== null && $s95ToolBefore['tool_type'] === 'power_planner', 'Student 95 row 24 is intact before tests');
assertSlice3($revRecordsBefore === 2, 'Founder review records 336 and 337 exist before tests');

// -----------------------------------------------------------------------------
// 2. Set Up Disposable Test Fixtures
// -----------------------------------------------------------------------------
echo "\n--- 2. Setting Up Disposable Fixtures ---\n";

$suffix = substr(md5(uniqid('rf3_', true)), 0, 8);
$disposableUserIds = [];
$disposableCourseIds = [];
$disposableLessonIds = [];
$disposableCheckpointIds = [];

function makeUser3(string $prefix, string $role, string $suffix, array &$bucket): int {
    $uid = wp_create_user("{$prefix}_{$suffix}", 'TestPass123!', "{$prefix}_{$suffix}@test.local");
    (new WP_User($uid))->set_role($role);
    update_user_meta($uid, 'cnm_onboarding_completed', 1);
    update_user_meta($uid, 'cnm_target_exam', 'JEE');
    $bucket[] = $uid;
    return $uid;
}

try {
    $adminId    = makeUser3('rf3_adm', 'administrator', $suffix, $disposableUserIds);
    $student1Id = makeUser3('rf3_stu1', 'student', $suffix, $disposableUserIds);
    $student2Id = makeUser3('rf3_stu2', 'student', $suffix, $disposableUserIds);
    $unentId    = makeUser3('rf3_unent', 'student', $suffix, $disposableUserIds);
    $parentId   = makeUser3('rf3_par', 'parent', $suffix, $disposableUserIds);
    $mentorId   = makeUser3('rf3_men', 'mentor', $suffix, $disposableUserIds);

    // Entitlements
    $entRepo = Container::getInstance()->make(EntitlementRepository::class);
    $entRepo->grantEntitlement($student1Id, 'reinforce', ['source' => 'test_rf3', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($student2Id, 'reinforce', ['source' => 'test_rf3', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($unentId, 'reconnect', ['source' => 'test_rf3', 'is_unlimited' => true]);

    // Parent-student mapping
    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'         => $parentId,
        'student_id'        => $student1Id,
        'relationship_type' => 'parent',
        'created_at'        => current_time('mysql'),
    ]);

    // REINFORCE Course
    $rfCourseId = $courseRepo->createCourse([
        'title'        => 'RF3 Physics Problems ' . $suffix,
        'slug'         => 'rf3-physics-problems-' . $suffix,
        'product_code' => 'reinforce',
        'status'       => 'published',
        'created_by'   => $adminId,
    ]);
    $disposableCourseIds[] = $rfCourseId;

    $rfSecId = $courseRepo->createSection([
        'course_id'  => $rfCourseId,
        'title'      => 'Projectile Motion Section',
        'sort_order' => 1,
    ]);

    $rfLessonId = $courseRepo->createLesson([
        'course_id'        => $rfCourseId,
        'section_id'       => $rfSecId,
        'title'            => 'Projectile Motion: Angle & Velocity Drill',
        'media_reference'  => 'sample_solve.mp4',
        'duration_seconds' => 900,
        'status'           => 'published',
        'sort_order'       => 1,
    ]);
    $disposableLessonIds[] = $rfLessonId;

    $courseRepo->saveLessonMeta($rfLessonId, [
        'subject_id'   => 2,
        'topic_id'     => 2,
        'sub_topic_id' => 3,
        'exam_track'   => 'jee',
        'skill_tag'    => 'core',
    ]);

    // Create Checkpoint with 2 Questions
    $chkData = $chkRepo->createOrUpdateCheckpoint($rfLessonId, [
        'title'              => 'Projectile Motion Problem Set 1',
        'description'        => 'DPP Drill on 2D Trajectory',
        'passing_percentage' => 50.00,
        'questions'          => [
            [
                'question_text'     => 'A ball is projected at 30 degrees with v0 = 20 m/s. Find flight time (g=10 m/s^2).',
                'choices'           => [
                    ['id' => 'A', 'text' => '1.0 s'],
                    ['id' => 'B', 'text' => '2.0 s'],
                    ['id' => 'C', 'text' => '3.0 s'],
                    ['id' => 'D', 'text' => '4.0 s'],
                ],
                'correct_choice_id' => 'B',
                'explanation'       => 'T = 2 * v0 * sin(30) / g = 2 * 20 * 0.5 / 10 = 2.0 s.',
                'hint'              => 'Use T = 2 * v0 * sin(theta) / g.',
                'sort_order'        => 1,
            ],
            [
                'question_text'     => 'Calculate the maximum height H_max reached by the ball.',
                'choices'           => [
                    ['id' => 'A', 'text' => '5.0 m'],
                    ['id' => 'B', 'text' => '10.0 m'],
                    ['id' => 'C', 'text' => '15.0 m'],
                    ['id' => 'D', 'text' => '20.0 m'],
                ],
                'correct_choice_id' => 'A',
                'explanation'       => 'H = (v0 * sin(30))^2 / (2g) = 10^2 / 20 = 5.0 m.',
                'hint'              => 'At apex, vertical velocity vy = 0.',
                'sort_order'        => 2,
            ],
        ],
    ], $adminId);

    $chkId = (int) $chkData['id'];
    $disposableCheckpointIds[] = $chkId;
    $chkRepo->publishCheckpoint($chkId);

    assertSlice3($chkId > 0, 'Disposable practice course, lesson, and checkpoint created successfully');

    $controller = new ReinforceWorkspaceController();
    $service = new ReinforceWorkspaceService();

    // -------------------------------------------------------------------------
    // 3. RBAC & Access Control Checks
    // -------------------------------------------------------------------------
    echo "\n--- 3. RBAC & Access Control Checks ---\n";

    // Anonymous 401
    wp_set_current_user(0);
    $reqAnon = rf3Rq('GET', "/reinforce/workspace/{$rfLessonId}", ['id' => $rfLessonId]);
    $resAnon = $controller->getWorkspaceData($reqAnon);
    assertSlice3($resAnon->get_status() === 401, 'Anonymous GET /reinforce/workspace/{id} returns HTTP 401');

    $reqAnonHint = rf3Rq('POST', "/reinforce/workspace/{$rfLessonId}/hint", ['id' => $rfLessonId, 'question_id' => 1, 'action_id' => 'act_anon']);
    $resAnonHint = $controller->revealHint($reqAnonHint);
    assertSlice3($resAnonHint->get_status() === 401, 'Anonymous POST /reinforce/workspace/{id}/hint returns HTTP 401');

    // Unentitled Student 403
    wp_set_current_user($unentId);
    $reqUnent = rf3Rq('GET', "/reinforce/workspace/{$rfLessonId}", ['id' => $rfLessonId]);
    $resUnent = $controller->getWorkspaceData($reqUnent);
    assertSlice3($resUnent->get_status() === 403, 'Unentitled student GET /reinforce/workspace/{id} returns HTTP 403');
    assertSlice3($resUnent->get_data()['error_code'] === 'reinforce_entitlement_required', 'Unentitled response code is reinforce_entitlement_required');

    $reqUnentHint = rf3Rq('POST', "/reinforce/workspace/{$rfLessonId}/hint", ['id' => $rfLessonId, 'question_id' => 1, 'action_id' => 'act_unent']);
    $resUnentHint = $controller->revealHint($reqUnentHint);
    assertSlice3($resUnentHint->get_status() === 403, 'Unentitled student POST /reinforce/workspace/{id}/hint returns HTTP 403');

    // Mentor Self-Access 403
    wp_set_current_user($mentorId);
    $reqMentor = rf3Rq('GET', "/reinforce/workspace/{$rfLessonId}", ['id' => $rfLessonId]);
    $resMentor = $controller->getWorkspaceData($reqMentor);
    assertSlice3($resMentor->get_status() === 403, 'Mentor self-access to workspace returns HTTP 403');

    // Cross-Student Access 403
    wp_set_current_user($student2Id);
    $reqCross = rf3Rq('GET', "/reinforce/workspace/{$rfLessonId}", ['id' => $rfLessonId, 'student_id' => $student1Id]);
    $resCross = $controller->getWorkspaceData($reqCross);
    assertSlice3($resCross->get_status() === 403, 'Cross-student GET /reinforce/workspace returns HTTP 403');

    // Parent Read-Only Allowed
    wp_set_current_user($parentId);
    $reqParentGet = rf3Rq('GET', "/reinforce/workspace/{$rfLessonId}", ['id' => $rfLessonId, 'student_id' => $student1Id]);
    $resParentGet = $controller->getWorkspaceData($reqParentGet);
    assertSlice3($resParentGet->get_status() === 200, 'Parent viewing linked student returns HTTP 200');
    assertSlice3(!empty($resParentGet->get_data()['is_parent_view']), 'Parent response payload flags is_parent_view as true');

    // Parent Write Forbidden (403)
    $reqParentHint = rf3Rq('POST', "/reinforce/workspace/{$rfLessonId}/hint", ['id' => $rfLessonId, 'student_id' => $student1Id, 'question_id' => 1, 'action_id' => 'act_par_hint']);
    $resParentHint = $controller->revealHint($reqParentHint);
    assertSlice3($resParentHint->get_status() === 403, 'Parent POST /hint returns HTTP 403');
    assertSlice3($resParentHint->get_data()['error_code'] === 'parent_write_forbidden', 'Parent error code is parent_write_forbidden');

    $reqParentAns = rf3Rq('POST', "/reinforce/workspace/{$rfLessonId}/answer", ['id' => $rfLessonId, 'student_id' => $student1Id, 'question_id' => 1, 'choice_id' => 'B', 'action_id' => 'act_par_ans']);
    $resParentAns = $controller->recordAnswer($reqParentAns);
    assertSlice3($resParentAns->get_status() === 403, 'Parent POST /answer returns HTTP 403 parent_write_forbidden');

    $reqParentSub = rf3Rq('POST', "/reinforce/workspace/{$rfLessonId}/submit", ['id' => $rfLessonId, 'student_id' => $student1Id, 'action_id' => 'act_par_sub']);
    $resParentSub = $controller->submitPracticeSet($reqParentSub);
    assertSlice3($resParentSub->get_status() === 403, 'Parent POST /submit returns HTTP 403 parent_write_forbidden');

    // -------------------------------------------------------------------------
    // 4. Problem-Solving Workspace Data Assembly (GET /reinforce/workspace/{id})
    // -------------------------------------------------------------------------
    echo "\n--- 4. Problem-Solving Workspace Data Assembly ---\n";

    wp_set_current_user($student1Id);
    $reqWs = rf3Rq('GET', "/reinforce/workspace/{$rfLessonId}", ['id' => $rfLessonId, 'return_to' => 'daily_missions']);
    $resWs = $controller->getWorkspaceData($reqWs);
    assertSlice3($resWs->get_status() === 200, 'Entitled student GET /reinforce/workspace/{id} returns HTTP 200');

    $data = $resWs->get_data();
    assertSlice3(!empty($data['has_access']), 'Workspace has_access is true');
    assertSlice3(!empty($data['strategy']['strategy_title']), 'Workspace contains strategy setup title');
    assertSlice3(!empty($data['strategy']['system_boundary']), 'Workspace contains system boundary description');
    assertSlice3(is_array($data['strategy']['key_principles']) && count($data['strategy']['key_principles']) >= 3, 'Workspace contains >= 3 key principles');

    // Givens & To-Find
    assertSlice3(is_array($data['given_to_find']['givens']) && count($data['given_to_find']['givens']) >= 2, 'Workspace contains givens with symbols & units');
    assertSlice3(is_array($data['given_to_find']['to_find']) && count($data['given_to_find']['to_find']) >= 2, 'Workspace contains to_find variables');
    assertSlice3(!empty($data['given_to_find']['diagram']['svg']), 'Workspace contains trajectory diagram SVG');

    // Walkthrough steps
    assertSlice3(is_array($data['walkthrough_steps']) && count($data['walkthrough_steps']) >= 3, 'Workspace contains 3-4 stepwise walkthrough steps');
    $step1 = $data['walkthrough_steps'][0];
    assertSlice3(!empty($step1['title']) && !empty($step1['takeaway']) && !empty($step1['formula_latex']), 'Walkthrough step has title, formula_latex, and takeaway');

    // Traps
    assertSlice3(is_array($data['traps']) && count($data['traps']) >= 2, 'Workspace contains >= 2 common traps');
    assertSlice3(!empty($data['traps'][0]['how_to_avoid']), 'Trap contains how_to_avoid guidance');

    // Alternative method & Final checks
    assertSlice3(!empty($data['alternative_method']['name']), 'Workspace contains alternative method name');
    assertSlice3(!empty($data['final_checks']['dimensional_check']), 'Workspace contains dimensional check');
    assertSlice3(!empty($data['final_checks']['limiting_cases']), 'Workspace contains limiting cases check');

    // DPP Overview & Marking Rules
    assertSlice3($data['exercise_overview']['question_count'] === 2, 'Exercise overview reports correct question count (2)');
    assertSlice3($data['marking_rules']['correct'] === 4 && $data['marking_rules']['incorrect'] === -1, 'Marking rules specify +4 correct and -1 incorrect');
    assertSlice3(!empty($data['resume_policy']), 'Workspace reports resume policy');

    // Return context
    assertSlice3($data['return_to'] === 'daily_missions', 'Workspace preserves return_to context');
    assertSlice3($data['return_to_label'] === 'Daily Missions', 'Workspace returns label Daily Missions');

    // Questions List Sanitization Invariants (In-Progress Attempt)
    $qList = $data['questions'];
    assertSlice3(count($qList) === 2, 'Questions list contains 2 questions');
    $q1 = $qList[0];
    assertSlice3(!isset($q1['is_correct']), 'CRITICAL: In-progress question does NOT leak is_correct');
    assertSlice3(!isset($q1['correct_choice_id']), 'CRITICAL: In-progress question does NOT leak correct_choice_id');
    assertSlice3($q1['has_hint'] === true, 'Question 1 reports has_hint is true');
    assertSlice3($q1['has_solution'] === true, 'Question 1 reports has_solution is true');
    assertSlice3($q1['is_hint_revealed'] === false, 'Question 1 reports is_hint_revealed is false initially');
    assertSlice3($q1['hint_text'] === null, 'Question 1 hint_text is null before reveal');
    assertSlice3($q1['is_solution_revealed'] === false, 'Question 1 reports is_solution_revealed is false initially');
    assertSlice3($q1['solution_text'] === null, 'Question 1 solution_text is null before reveal');
    assertSlice3($q1['engagement_mode'] === 'unanswered', 'Question 1 initial engagement_mode is unanswered');

    $q1Id = (int) $q1['id'];
    $q2Id = (int) $qList[1]['id'];

    // -------------------------------------------------------------------------
    // 5. Hint Disclosure (POST /reinforce/workspace/{id}/hint)
    // -------------------------------------------------------------------------
    echo "\n--- 5. Hint Disclosure ---\n";

    $hintActionId = 'act_hint_' . uniqid('', true);
    $reqHint = rf3Rq('POST', "/reinforce/workspace/{$rfLessonId}/hint", [
        'id'          => $rfLessonId,
        'question_id' => $q1Id,
        'action_id'   => $hintActionId,
    ]);
    $resHint = $controller->revealHint($reqHint);
    assertSlice3($resHint->get_status() === 200, 'POST /hint returns HTTP 200');

    $hintData = $resHint->get_data();
    assertSlice3(!empty($hintData['success']), 'Hint disclosure success is true');
    assertSlice3(!empty($hintData['hint_text']), 'Hint disclosure returns non-empty hint_text');
    assertSlice3($hintData['engagement_mode'] === 'assisted', 'Hint disclosure sets engagement_mode to assisted');
    assertSlice3(!empty($hintData['disclaimer']), 'Hint disclosure returns assisted disclaimer');
    assertSlice3($hintData['replayed'] === false, 'First hint disclosure is not replayed');

    // Idempotent Hint Replay
    $resHintReplay = $controller->revealHint($reqHint);
    assertSlice3($resHintReplay->get_status() === 200, 'Replaying POST /hint with same action_id returns HTTP 200');
    assertSlice3($resHintReplay->get_data()['replayed'] === true, 'Replayed hint reports replayed is true');

    // Verify workspace reflects revealed hint
    $resWsAfterHint = $controller->getWorkspaceData($reqWs);
    $q1AfterHint = $resWsAfterHint->get_data()['questions'][0];
    assertSlice3($q1AfterHint['is_hint_revealed'] === true, 'Workspace now reflects is_hint_revealed is true for question 1');
    assertSlice3(!empty($q1AfterHint['hint_text']), 'Workspace now populates hint_text for revealed question 1');
    assertSlice3($q1AfterHint['is_solution_revealed'] === false, 'Solution remains unrevealed after hint');
    assertSlice3($q1AfterHint['solution_text'] === null, 'Solution text remains null after hint');

    // -------------------------------------------------------------------------
    // 6. Solution Disclosure (POST /reinforce/workspace/{id}/solution)
    // -------------------------------------------------------------------------
    echo "\n--- 6. Solution Disclosure ---\n";

    $solActionId = 'act_sol_' . uniqid('', true);
    $reqSol = rf3Rq('POST', "/reinforce/workspace/{$rfLessonId}/solution", [
        'id'          => $rfLessonId,
        'question_id' => $q1Id,
        'action_id'   => $solActionId,
    ]);
    $resSol = $controller->revealSolution($reqSol);
    assertSlice3($resSol->get_status() === 200, 'POST /solution returns HTTP 200');

    $solData = $resSol->get_data();
    assertSlice3(!empty($solData['success']), 'Solution disclosure success is true');
    assertSlice3(!empty($solData['solution_text']), 'Solution disclosure returns worked solution text');
    assertSlice3($solData['engagement_mode'] === 'solution_viewed', 'Solution disclosure sets engagement_mode to solution_viewed');
    assertSlice3(!empty($solData['disclaimer']), 'Solution disclosure returns non-independent disclaimer');

    // Idempotent Solution Replay
    $resSolReplay = $controller->revealSolution($reqSol);
    assertSlice3($resSolReplay->get_status() === 200, 'Replaying POST /solution returns HTTP 200');
    assertSlice3($resSolReplay->get_data()['replayed'] === true, 'Replayed solution reports replayed is true');

    // Verify workspace reflects revealed solution
    $resWsAfterSol = $controller->getWorkspaceData($reqWs);
    $q1AfterSol = $resWsAfterSol->get_data()['questions'][0];
    assertSlice3($q1AfterSol['is_solution_revealed'] === true, 'Workspace reflects is_solution_revealed is true');
    assertSlice3(!empty($q1AfterSol['solution_text']), 'Workspace populates solution_text');

    // -------------------------------------------------------------------------
    // 7. Answer Recording (POST /reinforce/workspace/{id}/answer)
    // -------------------------------------------------------------------------
    echo "\n--- 7. Answer Recording ---\n";

    // Answer Q1 with 'B' (correct choice)
    $ansActionId1 = 'act_ans1_' . uniqid('', true);
    $reqAns1 = rf3Rq('POST', "/reinforce/workspace/{$rfLessonId}/answer", [
        'id'          => $rfLessonId,
        'question_id' => $q1Id,
        'choice_id'   => 'B',
        'action_id'   => $ansActionId1,
    ]);
    $resAns1 = $controller->recordAnswer($reqAns1);
    assertSlice3($resAns1->get_status() === 200, 'POST /answer for Q1 returns HTTP 200');
    assertSlice3($resAns1->get_data()['choice_id'] === 'B', 'Recorded choice_id is B');
    assertSlice3($resAns1->get_data()['replayed'] === false, 'First answer recording is not replayed');

    // Idempotent replay of Q1 answer
    $resAns1Replay = $controller->recordAnswer($reqAns1);
    assertSlice3($resAns1Replay->get_status() === 200, 'Replaying POST /answer returns HTTP 200');
    assertSlice3($resAns1Replay->get_data()['replayed'] === true, 'Replaying answer reports replayed is true');

    // Answer Q2 with 'C' (incorrect choice, correct is 'A')
    $ansActionId2 = 'act_ans2_' . uniqid('', true);
    $reqAns2 = rf3Rq('POST', "/reinforce/workspace/{$rfLessonId}/answer", [
        'id'          => $rfLessonId,
        'question_id' => $q2Id,
        'choice_id'   => 'C',
        'action_id'   => $ansActionId2,
    ]);
    $resAns2 = $controller->recordAnswer($reqAns2);
    assertSlice3($resAns2->get_status() === 200, 'POST /answer for Q2 returns HTTP 200');
    assertSlice3($resAns2->get_data()['choice_id'] === 'C', 'Recorded choice_id for Q2 is C');

    // Verify workspace reflects working answers
    $resWsAfterAns = $controller->getWorkspaceData($reqWs);
    $questionsAfterAns = $resWsAfterAns->get_data()['questions'];
    assertSlice3($questionsAfterAns[0]['is_answered'] === true && $questionsAfterAns[0]['selected_choice'] === 'B', 'Workspace records Q1 selected_choice as B');
    assertSlice3($questionsAfterAns[1]['is_answered'] === true && $questionsAfterAns[1]['selected_choice'] === 'C', 'Workspace records Q2 selected_choice as C');
    assertSlice3(!isset($questionsAfterAns[0]['is_correct']), 'Workspace still does NOT leak is_correct before submission');

    // -------------------------------------------------------------------------
    // 8. Attempt Submission & Mistake Capture (POST /reinforce/workspace/{id}/submit)
    // -------------------------------------------------------------------------
    echo "\n--- 8. Practice Set Submission & Mistake Capture ---\n";

    $subActionId = 'act_sub_' . uniqid('', true);
    $reqSubmit = rf3Rq('POST', "/reinforce/workspace/{$rfLessonId}/submit", [
        'id'        => $rfLessonId,
        'action_id' => $subActionId,
    ]);
    $resSubmit = $controller->submitPracticeSet($reqSubmit);
    assertSlice3($resSubmit->get_status() === 200, 'POST /submit returns HTTP 200');

    $subData = $resSubmit->get_data();
    assertSlice3(!empty($subData['success']), 'Submission success is true');
    assertSlice3($subData['total_questions'] === 2, 'Submitted attempt has 2 total questions');
    assertSlice3($subData['correct_count'] === 1, 'Submitted attempt has 1 correct answer (Q1)');
    assertSlice3($subData['incorrect_count'] === 1, 'Submitted attempt has 1 incorrect answer (Q2)');

    // Graded score: +4 for Q1, -1 for Q2 -> marks = 3 / 8
    assertSlice3($subData['marks_obtained'] === 3, 'Marks obtained is 3 (+4 - 1)');
    assertSlice3($subData['max_marks'] === 8, 'Max marks is 8 (2 * 4)');

    // Breakdown: Q1 was solution_viewed, Q2 was independent
    $breakdown = $subData['breakdown'];
    assertSlice3($breakdown['solution_viewed_count'] === 1, 'Breakdown counts 1 solution_viewed question');
    assertSlice3($breakdown['independent_count'] === 1, 'Breakdown counts 1 independent question');

    // Mistake Reassessment Scheduling
    $reassessments = $subData['reassessments_scheduled'];
    assertSlice3(count($reassessments) === 1, 'Exactly 1 reassessment scheduled for the incorrect question');
    assertSlice3($reassessments[0]['question_id'] === $q2Id, 'Reassessment is scheduled for question 2');
    assertSlice3(!empty($reassessments[0]['due_date']), 'Reassessment has valid due_date');

    // Verify database record in cnm_practice_reassessments
    $reassessRow = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$p}cnm_practice_reassessments WHERE student_id = %d AND checkpoint_id = %d AND question_id = %d",
        $student1Id,
        $chkId,
        $q2Id
    ), ARRAY_A);
    assertSlice3($reassessRow !== null, 'Reassessment record exists in cnm_practice_reassessments table');
    assertSlice3($reassessRow['status'] === 'pending', 'Reassessment record status is pending');

    // Post-completion fetch reveals full feedback
    $resWsCompleted = $controller->getWorkspaceData($reqWs);
    $dataCompleted = $resWsCompleted->get_data();
    assertSlice3($dataCompleted['attempt']['status'] === 'completed', 'Workspace attempt status is completed');
    $q1Comp = $dataCompleted['questions'][0];
    $q2Comp = $dataCompleted['questions'][1];
    assertSlice3($q1Comp['is_correct'] === true, 'Post-completion Q1 reports is_correct is true');
    assertSlice3($q1Comp['correct_choice_id'] === 'B', 'Post-completion Q1 exposes correct_choice_id B');
    assertSlice3($q2Comp['is_correct'] === false, 'Post-completion Q2 reports is_correct is false');
    assertSlice3($q2Comp['correct_choice_id'] === 'A', 'Post-completion Q2 exposes correct_choice_id A');
    assertSlice3(!empty($q2Comp['explanation']), 'Post-completion Q2 exposes explanation');

    // -------------------------------------------------------------------------
    // 9. Web View Controller Rendering (showWorkspaceWeb)
    // -------------------------------------------------------------------------
    echo "\n--- 9. Web Controller Rendering Checks ---\n";

    ob_start();
    $controller->showWorkspaceWeb(['id' => $rfLessonId]);
    $htmlOutput = ob_get_clean();

    assertSlice3(strpos($htmlOutput, 'cnmReinforceWorkspace') !== false, 'showWorkspaceWeb renders HTML with cnmReinforceWorkspace container');
    assertSlice3(strpos($htmlOutput, 'Step-by-Step Problem Solving Protocol') !== false, 'showWorkspaceWeb renders pedagogical protocol heading');
    assertSlice3(strpos($htmlOutput, 'Daily Practice Problem Set') !== false, 'showWorkspaceWeb renders DPP practice heading');
    assertSlice3(strpos($htmlOutput, 'Q1') !== false && strpos($htmlOutput, 'Q2') !== false, 'showWorkspaceWeb renders practice questions');

} finally {
    // -------------------------------------------------------------------------
    // 10. Cleaning Up Disposable Fixtures
    // -------------------------------------------------------------------------
    echo "\n--- 10. Cleaning Up Disposable Fixtures ---\n";

    foreach ($disposableCheckpointIds as $chkId) {
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_practice_events WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_practice_reassessments WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_attempts WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoints WHERE id = %d", $chkId));
    }

    foreach ($disposableCourseIds as $cId) {
        $courseRepo->deleteCourse($cId);
    }

    foreach ($disposableUserIds as $uId) {
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id = %d OR student_id = %d", $uId, $uId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlements WHERE student_id = %d", $uId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlement_audit_log WHERE student_id = %d OR actor_id = %d", $uId, $uId));
        wp_delete_user($uId);
    }

    $leftoverUsers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'rf3_%'");
    $leftoverCourses = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_courses WHERE slug LIKE 'rf3-%'");

    assertSlice3($leftoverUsers === 0, 'Zero leftover rf3_* users after teardown');
    assertSlice3($leftoverCourses === 0, 'Zero leftover rf3-* courses after teardown');
}

// -----------------------------------------------------------------------------
// 11. Post-Run Database Invariants Check
// -----------------------------------------------------------------------------
echo "\n--- 11. Post-Run Database Invariants ---\n";

$s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95ToolAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
$revRecordsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

assertSlice3($s96ScoreAfter !== null && (float)$s96ScoreAfter['score_obtained'] === 175.00, 'Student 96 score row 167 remains 175.00 post-run');
assertSlice3($s96ToolsAfter === 17, 'Student 96 universal tool states count remains exactly 17 post-run');
assertSlice3($s95ToolAfter !== null && $s95ToolAfter['tool_type'] === 'power_planner', 'Student 95 row 24 remains intact post-run');
assertSlice3($revRecordsAfter === 2, 'Founder review records 336 and 337 remain intact post-run');
assertSlice3(empty($wpdb->last_error), 'Zero database errors logged during suite execution');

echo "\n====================================================================\n";
echo "  SUMMARY: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
