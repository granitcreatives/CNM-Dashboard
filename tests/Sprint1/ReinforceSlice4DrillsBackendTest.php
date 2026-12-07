<?php
declare(strict_types=1);

/**
 * REINFORCE Slice 4 Backend Integration Suite — Timed Drills & Mistake/Reassessment Queue
 * (Queue ID: REINFORCE-SLICE-3-DRILLS-AND-REASSESSMENT)
 *
 * Verifies RBAC (401/403/parent read-only/redaction), server-timed drills (start/resume/replay/409,
 * answers locked after timeout, reload recovery), immutable original attempt vs assisted feedback,
 * mistake scheduling into the canonical reassessment queue (REFOCUS-linked, no mission auto-completion),
 * fail-closed schema handling, web rendering, fixture teardown (try/finally) and DB invariants.
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\Reinforce\ReinforceDrillController;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Reinforce\ReinforceDrillRepository;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertS4(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

function s4Rq(string $method, string $route, array $params = []): WP_REST_Request {
    $req = new WP_REST_Request($method, '/cnm-dashboard/v1' . $route);
    foreach ($params as $k => $v) {
        $req->set_param($k, $v);
    }
    return $req;
}

function s4Json(WP_REST_Response $r): string {
    return (string) wp_json_encode($r->get_data());
}

function purgeS4Users(array $userIds): void {
    global $wpdb, $p;
    foreach ($userIds as $uid) {
        $uid = (int) $uid;
        if ($uid <= 0) {
            continue;
        }
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_reinforce_drills WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_practice_reassessment_attempts WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_practice_reassessments WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_practice_events WHERE student_id = %d", $uid));
        if ($wpdb->get_var("SHOW TABLES LIKE '{$p}cnm_win_vault'") === "{$p}cnm_win_vault") {
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_win_vault WHERE student_id = %d", $uid));
        }
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id = %d OR student_id = %d", $uid, $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlements WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlement_audit_log WHERE student_id = %d OR actor_id = %d", $uid, $uid));
        wp_delete_user($uid);
    }
}

echo "\n====================================================================\n";
echo "  REINFORCE SLICE 4 (DRILLS & REASSESSMENT) BACKEND SUITE\n";
echo "====================================================================\n\n";

$container  = Container::getInstance();
$courseRepo = $container->make(CourseRepository::class);
$chkRepo    = $container->make(CheckpointRepository::class);

// -----------------------------------------------------------------------------
// 0. Pre-purge orphans from earlier crashed runs
// -----------------------------------------------------------------------------
foreach ($wpdb->get_col("SELECT id FROM {$p}cnm_courses WHERE slug LIKE 'rf4-%'") as $ocId) {
    foreach ($wpdb->get_col($wpdb->prepare(
        "SELECT chk.id FROM {$p}cnm_checkpoints chk INNER JOIN {$p}cnm_course_lessons l ON l.id = chk.lesson_id WHERE l.course_id = %d",
        (int) $ocId
    )) as $chkId) {
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d", (int) $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_attempts WHERE checkpoint_id = %d", (int) $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoints WHERE id = %d", (int) $chkId));
    }
    $courseRepo->deleteCourse((int) $ocId);
}
purgeS4Users($wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'rf4_%'"));

// -----------------------------------------------------------------------------
// 1. Pre-run invariants
// -----------------------------------------------------------------------------
echo "--- 1. Pre-Run Database Invariants ---\n";
$s96ScoreBefore   = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95ToolBefore    = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
$revRecordsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
assertS4($s96ScoreBefore !== null && (float) $s96ScoreBefore['score_obtained'] === 175.00, 'Student 96 score row 167 is 175.00 before tests');
assertS4($s96ToolsBefore === 17, 'Student 96 universal tool states count is 17 before tests');
assertS4($s95ToolBefore !== null && $s95ToolBefore['tool_type'] === 'power_planner', 'Student 95 row 24 is intact before tests');
assertS4($revRecordsBefore === 2, 'Founder review records 336 and 337 exist before tests');

// -----------------------------------------------------------------------------
// 2. Fixtures (cleaned in finally)
// -----------------------------------------------------------------------------
echo "\n--- 2. Setting Up Disposable Fixtures ---\n";
$suffix = substr(md5(uniqid('rf4_', true)), 0, 8);
$userIds = [];
$courseIds = [];
$lessonIds = [];
$checkpointIds = [];

function s4User(string $prefix, string $role, string $suffix, array &$bucket): int {
    $uid = wp_create_user("{$prefix}_{$suffix}", 'TestPass123!', "{$prefix}_{$suffix}@test.local");
    (new WP_User($uid))->set_role($role);
    update_user_meta($uid, 'cnm_onboarding_completed', 1);
    update_user_meta($uid, 'cnm_target_exam', 'JEE');
    $bucket[] = $uid;
    return $uid;
}

function s4Question(string $text, string $correct, string $secret): array {
    return [
        'question_text'     => $text,
        'choices'           => [
            ['id' => 'A', 'text' => 'Option A'],
            ['id' => 'B', 'text' => 'Option B'],
            ['id' => 'C', 'text' => 'Option C'],
        ],
        'correct_choice_id' => $correct,
        'explanation'       => $secret,
    ];
}

try {
    $adminId    = s4User('rf4_adm', 'administrator', $suffix, $userIds);
    $student1Id = s4User('rf4_stu1', 'student', $suffix, $userIds);
    $student2Id = s4User('rf4_stu2', 'student', $suffix, $userIds);
    $unentId    = s4User('rf4_unent', 'student', $suffix, $userIds);
    $parentId   = s4User('rf4_par', 'parent', $suffix, $userIds);
    $mentorId   = s4User('rf4_men', 'mentor', $suffix, $userIds);

    $entRepo = $container->make(EntitlementRepository::class);
    $entRepo->grantEntitlement($student1Id, 'reinforce', ['source' => 'test_rf4', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($student2Id, 'reinforce', ['source' => 'test_rf4', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($unentId, 'reconnect', ['source' => 'test_rf4', 'is_unlimited' => true]);

    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'         => $parentId,
        'student_id'        => $student1Id,
        'relationship_type' => 'parent',
        'created_at'        => current_time('mysql'),
    ]);

    $courseId = $courseRepo->createCourse([
        'title' => 'RF4 Drill Course ' . $suffix, 'slug' => 'rf4-drills-' . $suffix,
        'product_code' => 'reinforce', 'status' => 'published', 'created_by' => $adminId,
    ]);
    $courseIds[] = $courseId;
    $secId = $courseRepo->createSection(['course_id' => $courseId, 'title' => 'Drill Section', 'sort_order' => 1]);

    $lessonA = $courseRepo->createLesson([
        'course_id' => $courseId, 'section_id' => $secId, 'title' => 'RF4 Lesson A Manual Submit',
        'media_reference' => 'a.mp4', 'duration_seconds' => 600, 'status' => 'published', 'sort_order' => 1,
    ]);
    $lessonB = $courseRepo->createLesson([
        'course_id' => $courseId, 'section_id' => $secId, 'title' => 'RF4 Lesson B Timeout',
        'media_reference' => 'b.mp4', 'duration_seconds' => 600, 'status' => 'published', 'sort_order' => 2,
    ]);
    $lessonIds = [$lessonA, $lessonB];
    foreach ($lessonIds as $lid) {
        $courseRepo->saveLessonMeta($lid, ['subject_id' => 2, 'topic_id' => 2, 'sub_topic_id' => 3, 'exam_track' => 'jee']);
    }

    $chkA = $chkRepo->createOrUpdateCheckpoint($lessonA, [
        'title' => 'RF4 Set A', 'description' => 'A', 'passing_percentage' => 60.00,
        'questions' => [
            s4Question('RF4 A question one', 'A', 'RF4SECRET explanation one'),
            s4Question('RF4 A question two', 'B', 'RF4SECRET explanation two'),
            s4Question('RF4 A question three', 'C', 'RF4SECRET explanation three'),
        ],
    ], $adminId);
    $chkAId = (int) $chkA['id'];
    $checkpointIds[] = $chkAId;
    $chkRepo->publishCheckpoint($chkAId);

    $chkB = $chkRepo->createOrUpdateCheckpoint($lessonB, [
        'title' => 'RF4 Set B', 'description' => 'B', 'passing_percentage' => 60.00,
        'questions' => [
            s4Question('RF4 B question one', 'A', 'RF4SECRET b one'),
            s4Question('RF4 B question two', 'B', 'RF4SECRET b two'),
        ],
    ], $adminId);
    $chkBId = (int) $chkB['id'];
    $checkpointIds[] = $chkBId;
    $chkRepo->publishCheckpoint($chkBId);

    $qA = array_map(fn($q) => (int) $q['id'], $chkRepo->getQuestions($chkAId));
    $qB = array_map(fn($q) => (int) $q['id'], $chkRepo->getQuestions($chkBId));
    assertS4(count($qA) === 3 && count($qB) === 2, 'Created disposable course, 2 lessons, 2 published checkpoints (3 + 2 questions)');

    $ctrl = $container->make(ReinforceDrillController::class);
    $A = 'a' . $suffix; // action id namespace

    // -------------------------------------------------------------------------
    // 3. RBAC
    // -------------------------------------------------------------------------
    echo "\n--- 3. RBAC & Entitlement ---\n";
    wp_set_current_user(0);
    assertS4($ctrl->listDrills(s4Rq('GET', '/reinforce/drills'))->get_status() === 401, 'Anonymous GET /reinforce/drills returns 401');
    assertS4($ctrl->startDrill(s4Rq('POST', '/reinforce/drills/start', ['lesson_id' => $lessonA, 'action_id' => "{$A}_anon"]))->get_status() === 401, 'Anonymous start returns 401');
    assertS4($ctrl->getQueue(s4Rq('GET', '/reinforce/reassessments'))->get_status() === 401, 'Anonymous GET /reinforce/reassessments returns 401');

    wp_set_current_user($unentId);
    $r = $ctrl->listDrills(s4Rq('GET', '/reinforce/drills'));
    assertS4($r->get_status() === 403 && ($r->get_data()['error_code'] ?? '') === 'reinforce_entitlement_required', 'Unentitled student GET drills returns 403 reinforce_entitlement_required');
    assertS4($ctrl->startDrill(s4Rq('POST', '/reinforce/drills/start', ['lesson_id' => $lessonA, 'action_id' => "{$A}_un"]))->get_status() === 403, 'Unentitled student cannot start a drill');
    assertS4($ctrl->getQueue(s4Rq('GET', '/reinforce/reassessments'))->get_status() === 403, 'Unentitled student cannot read the mistake queue');

    wp_set_current_user($mentorId);
    assertS4($ctrl->listDrills(s4Rq('GET', '/reinforce/drills'))->get_status() === 403, 'Mentor self-access to drills returns 403');

    wp_set_current_user($parentId);
    $r = $ctrl->startDrill(s4Rq('POST', '/reinforce/drills/start', ['lesson_id' => $lessonA, 'action_id' => "{$A}_par", 'target_student_id' => $student1Id]));
    assertS4($r->get_status() === 403 && ($r->get_data()['error_code'] ?? '') === 'parent_write_forbidden', 'Parent start returns 403 parent_write_forbidden');
    $r = $ctrl->listDrills(s4Rq('GET', '/reinforce/drills', ['target_student_id' => $student2Id]));
    assertS4($r->get_status() === 403, 'Parent viewing unlinked student returns 403');

    // -------------------------------------------------------------------------
    // 4. Start / resume / replay
    // -------------------------------------------------------------------------
    echo "\n--- 4. Server-Timed Start, Resume & Replay ---\n";
    wp_set_current_user($student1Id);
    $r = $ctrl->startDrill(s4Rq('POST', '/reinforce/drills/start', ['lesson_id' => $lessonA, 'drill_type' => 'sectional']));
    assertS4($r->get_status() === 400, 'Start without action_id returns 400');
    $r = $ctrl->startDrill(s4Rq('POST', '/reinforce/drills/start', ['lesson_id' => $lessonA, 'drill_type' => 'bogus', 'action_id' => "{$A}_bad"]));
    assertS4($r->get_status() === 400, 'Start with invalid drill_type returns 400');
    $r = $ctrl->startDrill(s4Rq('POST', '/reinforce/drills/start', ['lesson_id' => 99999999, 'drill_type' => 'sectional', 'action_id' => "{$A}_nolesson"]));
    assertS4($r->get_status() === 404, 'Start on unknown lesson returns 404');

    $r = $ctrl->startDrill(s4Rq('POST', '/reinforce/drills/start', ['lesson_id' => $lessonA, 'drill_type' => 'sectional', 'action_id' => "{$A}_startA"]));
    $d = $r->get_data()['drill'] ?? [];
    $uidA = (string) ($d['drill_uid'] ?? '');
    assertS4($r->get_status() === 200 && $uidA !== '' && $d['status'] === 'in_progress', 'Student starts sectional drill (in_progress)');
    assertS4((int) $d['duration_seconds'] === 360 && $d['remaining_seconds'] > 300 && $d['remaining_seconds'] <= 360, 'Server computes duration (360s) and remaining time');
    $json = s4Json($r);
    assertS4(strpos($json, 'correct_choice_id') === false && strpos($json, 'RF4SECRET') === false, 'Start payload never leaks correct_choice_id or explanation');
    assertS4(count($d['questions']) === 3 && !isset($d['action_ledger_json']) && !isset($d['original_results']), 'Start payload has 3 safe questions, no ledger, no results');

    $r2 = $ctrl->startDrill(s4Rq('POST', '/reinforce/drills/start', ['lesson_id' => $lessonA, 'drill_type' => 'sectional', 'action_id' => "{$A}_startA"]));
    $d2 = $r2->get_data()['drill'] ?? [];
    assertS4($d2['drill_uid'] === $uidA && !empty($d2['idempotent_replay']), 'Replay with same action_id + payload returns the same drill');
    $r3 = $ctrl->startDrill(s4Rq('POST', '/reinforce/drills/start', ['lesson_id' => $lessonA, 'drill_type' => 'speed', 'action_id' => "{$A}_startA"]));
    assertS4($r3->get_status() === 409, 'Same action_id with changed payload returns 409');
    $r4 = $ctrl->startDrill(s4Rq('POST', '/reinforce/drills/start', ['lesson_id' => $lessonA, 'drill_type' => 'sectional', 'action_id' => "{$A}_startA2"]));
    $d4 = $r4->get_data()['drill'] ?? [];
    assertS4($d4['drill_uid'] === $uidA && !empty($d4['resumed']), 'New action_id while active resumes the same drill (single server clock)');
    $activeCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_reinforce_drills WHERE student_id = %d AND lesson_id = %d", $student1Id, $lessonA));
    assertS4($activeCount === 1, 'Exactly one drill row exists for the lesson');

    // -------------------------------------------------------------------------
    // 5. Answers, recovery, stale tab, ownership
    // -------------------------------------------------------------------------
    echo "\n--- 5. Answers, Reload/Cross-Tab Recovery & Ownership ---\n";
    $ver = (int) $d['version'];
    $ans = fn(int $qid, string $choice, string $aid, ?int $ev) => $ctrl->answerDrill(s4Rq('POST', "/reinforce/drills/{$uidA}/answer", array_filter([
        'uid' => $uidA, 'question_id' => $qid, 'choice_id' => $choice, 'action_id' => $aid, 'expected_version' => $ev,
    ], fn($v) => $v !== null)));

    $r = $ans($qA[0], 'A', "{$A}_ans1", $ver);
    $da = $r->get_data()['drill'] ?? [];
    assertS4($r->get_status() === 200 && (int) $da['version'] === $ver + 1, 'Answer Q1 saved and version increments');
    $r = $ans($qA[0], 'A', "{$A}_ans1", $ver);
    assertS4($r->get_status() === 200 && !empty($r->get_data()['drill']['idempotent_replay']), 'Answer replay (same action_id + payload) is idempotent');
    $r = $ans($qA[0], 'B', "{$A}_ans1", null);
    assertS4($r->get_status() === 409, 'Answer replay with different choice under same action_id returns 409');
    $r = $ans($qA[1], 'A', "{$A}_ans2_stale", $ver); // stale: version already moved on
    assertS4($r->get_status() === 409 && ($r->get_data()['error_code'] ?? '') === 'stale_drill', 'Stale-tab answer returns 409 stale_drill');
    $ver = (int) $da['version'];
    $r = $ans($qA[1], 'A', "{$A}_ans2", $ver); // wrong answer (correct is B)
    assertS4($r->get_status() === 200, 'Answer Q2 (incorrect choice) saved');
    $ver = (int) $r->get_data()['drill']['version'];
    assertS4($ans($qA[1], 'Z', "{$A}_ansbad", $ver)->get_status() === 400, 'Invalid choice returns 400');
    assertS4($ans($qB[0], 'A', "{$A}_ansforeign", $ver)->get_status() === 404, 'Question outside the drill returns 404');

    $r = $ctrl->getDrillState(s4Rq('GET', "/reinforce/drills/{$uidA}", ['uid' => $uidA]));
    $dr = $r->get_data()['drill'] ?? [];
    $sel = [];
    foreach ($dr['questions'] as $q) {
        $sel[$q['id']] = $q['selected_choice_id'];
    }
    assertS4($r->get_status() === 200 && $sel[$qA[0]] === 'A' && $sel[$qA[1]] === 'A' && $sel[$qA[2]] === null, 'Reload recovers saved answers from the server');
    assertS4((int) $dr['version'] === $ver && $dr['remaining_seconds'] > 0, 'Reload recovers version and server remaining time');

    wp_set_current_user($student2Id);
    $r = $ctrl->getDrillState(s4Rq('GET', "/reinforce/drills/{$uidA}", ['uid' => $uidA]));
    assertS4($r->get_status() === 404, 'Another student cannot read this drill (404, no leakage)');
    assertS4($ctrl->answerDrill(s4Rq('POST', "/reinforce/drills/{$uidA}/answer", ['uid' => $uidA, 'question_id' => $qA[0], 'choice_id' => 'A', 'action_id' => "{$A}_hijack"]))->get_status() === 404, 'Another student cannot answer this drill');

    wp_set_current_user($parentId);
    $r = $ctrl->getDrillState(s4Rq('GET', "/reinforce/drills/{$uidA}", ['uid' => $uidA, 'target_student_id' => $student1Id]));
    $pj = s4Json($r);
    assertS4($r->get_status() === 200 && strpos($pj, 'question_text') === false && strpos($pj, 'choice_id') === false && strpos($pj, 'action_id') === false && strpos($pj, 'RF4 A question') === false, 'Parent drill view is a redacted summary (no questions/answers/ledger)');
    assertS4($ctrl->answerDrill(s4Rq('POST', "/reinforce/drills/{$uidA}/answer", ['uid' => $uidA, 'question_id' => $qA[0], 'choice_id' => 'A', 'action_id' => "{$A}_parans", 'target_student_id' => $student1Id]))->get_status() === 403, 'Parent answer returns 403');
    assertS4($ctrl->submitDrill(s4Rq('POST', "/reinforce/drills/{$uidA}/submit", ['uid' => $uidA, 'action_id' => "{$A}_parsub", 'target_student_id' => $student1Id]))->get_status() === 403, 'Parent submit returns 403');

    // -------------------------------------------------------------------------
    // 6. Review blocked while running; submit; immutability; assisted feedback
    // -------------------------------------------------------------------------
    echo "\n--- 6. Submit, Immutable Original Attempt & Assisted Feedback ---\n";
    wp_set_current_user($student1Id);
    $r = $ctrl->reviewDrill(s4Rq('GET', "/reinforce/drills/{$uidA}/review", ['uid' => $uidA]));
    assertS4($r->get_status() === 409, 'Feedback is blocked (409) while the drill is still running');

    $r = $ctrl->submitDrill(s4Rq('POST', "/reinforce/drills/{$uidA}/submit", ['uid' => $uidA]));
    assertS4($r->get_status() === 400, 'Submit without action_id returns 400');
    $r = $ctrl->submitDrill(s4Rq('POST', "/reinforce/drills/{$uidA}/submit", ['uid' => $uidA, 'action_id' => "{$A}_submitA"]));
    $ds = $r->get_data()['drill'] ?? [];
    assertS4($r->get_status() === 200 && $ds['status'] === 'completed', 'Submit finalizes the drill');
    assertS4((float) $ds['score_obtained'] === 3.0 && (float) $ds['max_score'] === 12.0, 'Marking +4/-1/0 yields 3 / 12');
    assertS4((int) $ds['correct_count'] === 1 && (int) $ds['incorrect_count'] === 1 && (int) $ds['unanswered_count'] === 1, 'Counts: 1 correct, 1 incorrect, 1 unattempted');
    assertS4(strpos(s4Json($r), 'RF4SECRET') === false && strpos(s4Json($r), 'correct_choice_id') === false, 'Submit payload still hides the answer key and explanations');
    assertS4($ds['missions_auto_completed'] === false && !empty($ds['refocus_url']), 'Result links to REFOCUS and reports no mission auto-completion');
    assertS4(is_array($ds['mistakes_queued']) && count($ds['mistakes_queued']) === 1, 'Exactly one mistake (incorrect Q2) is queued for reassessment');

    $r = $ctrl->submitDrill(s4Rq('POST', "/reinforce/drills/{$uidA}/submit", ['uid' => $uidA, 'action_id' => "{$A}_submitA"]));
    assertS4($r->get_status() === 200 && !empty($r->get_data()['drill']['idempotent_replay']) && (float) $r->get_data()['drill']['score_obtained'] === 3.0, 'Submit replay is idempotent with the same result');
    $r = $ctrl->submitDrill(s4Rq('POST', "/reinforce/drills/{$uidA}/submit", ['uid' => $uidA, 'action_id' => "{$A}_submitA_again"]));
    assertS4($r->get_status() === 200 && (float) $r->get_data()['drill']['score_obtained'] === 3.0, 'A second submit under a new action_id cannot change the frozen result');
    $r = $ans($qA[2], 'C', "{$A}_late", null);
    assertS4($r->get_status() === 409, 'Answers after submit are locked (409)');

    $reassessCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_practice_reassessments WHERE student_id = %d AND review_item_uid = %s", $student1Id, 'drill:' . $uidA));
    assertS4($reassessCount === 1, 'Reassessment row exists in the canonical queue tagged drill:{uid}');

    $before = $wpdb->get_row($wpdb->prepare("SELECT results_json, score_obtained, correct_count, incorrect_count, unanswered_count, status FROM {$p}cnm_reinforce_drills WHERE drill_uid = %s", $uidA), ARRAY_A);
    $r = $ctrl->reviewDrill(s4Rq('GET', "/reinforce/drills/{$uidA}/review", ['uid' => $uidA]));
    $fb = $r->get_data()['feedback'] ?? [];
    assertS4($r->get_status() === 200 && ($fb['view_mode'] ?? '') === 'assisted_feedback' && $fb['counts_as_independent'] === false, 'Assisted feedback is labelled and not counted as independent');
    $hasKey = false;
    foreach ($fb['items'] as $it) {
        if (!empty($it['correct_choice_id']) && strpos((string) $it['explanation'], 'RF4SECRET') !== false) {
            $hasKey = true;
        }
    }
    assertS4($hasKey && count($fb['items']) === 3, 'Assisted feedback reveals correct answers and explanations only after the drill');
    $ctrl->reviewDrill(s4Rq('GET', "/reinforce/drills/{$uidA}/review", ['uid' => $uidA]));
    $after = $wpdb->get_row($wpdb->prepare("SELECT results_json, score_obtained, correct_count, incorrect_count, unanswered_count, status FROM {$p}cnm_reinforce_drills WHERE drill_uid = %s", $uidA), ARRAY_A);
    assertS4($before === $after, 'Original attempt (results_json, score, counts, status) is byte-identical after assisted feedback');

    wp_set_current_user($parentId);
    $r = $ctrl->reviewDrill(s4Rq('GET', "/reinforce/drills/{$uidA}/review", ['uid' => $uidA, 'target_student_id' => $student1Id]));
    assertS4($r->get_status() === 403, 'Parent cannot open question-level feedback');
    $r = $ctrl->getDrillState(s4Rq('GET', "/reinforce/drills/{$uidA}", ['uid' => $uidA, 'target_student_id' => $student1Id]));
    assertS4($r->get_status() === 200 && strpos(s4Json($r), 'RF4 A question') === false && !isset($r->get_data()['drill']['original_results']), 'Parent finished-drill view stays redacted');

    // -------------------------------------------------------------------------
    // 7. Server timeout
    // -------------------------------------------------------------------------
    echo "\n--- 7. Server Timeout (Auto-Finalize) ---\n";
    wp_set_current_user($student1Id);
    $r = $ctrl->startDrill(s4Rq('POST', '/reinforce/drills/start', ['lesson_id' => $lessonB, 'drill_type' => 'sectional', 'action_id' => "{$A}_startB"]));
    $uidB = (string) ($r->get_data()['drill']['drill_uid'] ?? '');
    assertS4($r->get_status() === 200 && $uidB !== '', 'Student starts the timeout drill');
    $verB = (int) $r->get_data()['drill']['version'];
    $r = $ctrl->answerDrill(s4Rq('POST', "/reinforce/drills/{$uidB}/answer", ['uid' => $uidB, 'question_id' => $qB[0], 'choice_id' => 'A', 'action_id' => "{$A}_ansB1", 'expected_version' => $verB]));
    assertS4($r->get_status() === 200, 'Answer saved before the deadline');

    $wpdb->update("{$p}cnm_reinforce_drills", ['started_at' => gmdate('Y-m-d H:i:s', time() - 5000)], ['drill_uid' => $uidB]);
    $r = $ctrl->getDrillState(s4Rq('GET', "/reinforce/drills/{$uidB}", ['uid' => $uidB]));
    $dt = $r->get_data()['drill'] ?? [];
    assertS4($r->get_status() === 200 && $dt['status'] === 'expired' && !empty($dt['timed_out']), 'Expired drill is auto-finalized by the server clock on read');
    assertS4((float) $dt['score_obtained'] === 4.0 && (float) $dt['max_score'] === 8.0 && (int) $dt['unanswered_count'] === 1, 'Timeout marks saved answers only (4 / 8, 1 unattempted)');
    $r = $ctrl->answerDrill(s4Rq('POST', "/reinforce/drills/{$uidB}/answer", ['uid' => $uidB, 'question_id' => $qB[1], 'choice_id' => 'B', 'action_id' => "{$A}_ansB2"]));
    assertS4($r->get_status() === 409, 'Answers after the deadline are rejected (409)');
    $r = $ctrl->submitDrill(s4Rq('POST', "/reinforce/drills/{$uidB}/submit", ['uid' => $uidB, 'action_id' => "{$A}_submitB"]));
    assertS4($r->get_status() === 200 && (float) $r->get_data()['drill']['score_obtained'] === 4.0, 'Late submit cannot change the timed-out result');
    $mB = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_practice_reassessments WHERE student_id = %d AND review_item_uid = %s", $student1Id, 'drill:' . $uidB));
    assertS4($mB === 0, 'Unanswered questions are not turned into mistakes');

    // -------------------------------------------------------------------------
    // 8. Hub + mistake/reassessment queue
    // -------------------------------------------------------------------------
    echo "\n--- 8. Hub & Mistake/Reassessment Queue ---\n";
    $r = $ctrl->listDrills(s4Rq('GET', '/reinforce/drills'));
    $hub = $r->get_data();
    $setIds = array_map(fn($s) => $s['lesson_id'], $hub['available_sets'] ?? []);
    assertS4($r->get_status() === 200 && in_array($lessonA, $setIds, true) && count($hub['history']) >= 2, 'Hub lists drill-ready sets and finished drills');
    assertS4(strpos(s4Json($r), 'correct_choice_id') === false && strpos(s4Json($r), 'RF4SECRET') === false, 'Hub never leaks answer keys');

    $r = $ctrl->getQueue(s4Rq('GET', '/reinforce/reassessments'));
    $q = $r->get_data()['queue'] ?? [];
    assertS4($r->get_status() === 200 && count($q['items']) === 1 && $q['items'][0]['source'] === 'drill', 'Queue lists the drill mistake');
    assertS4(strpos(s4Json($r), 'correct_choice_id') === false && strpos(s4Json($r), 'RF4SECRET') === false, 'Queue items never expose the correct answer');
    assertS4($q['missions_auto_completed'] === false && !empty($q['refocus_url']), 'Queue is wired to REFOCUS without auto-completing missions');
    assertS4($q['items'][0]['is_due'] === false, 'New mistake is scheduled for the next day (not due yet)');
    $reId = (int) $q['items'][0]['id'];
    $notDue = $ctrl->answerReassessment(s4Rq('POST', "/reinforce/reassessments/{$reId}/answer", ['id' => $reId, 'choice_id' => 'B', 'action_id' => "{$A}_re0"]));
    assertS4($notDue->get_status() === 409, 'Reassessment answer before its due date returns 409');

    $wpdb->update("{$p}cnm_practice_reassessments", ['due_date' => wp_date('Y-m-d')], ['id' => $reId]);
    wp_set_current_user($student2Id);
    $r = $ctrl->answerReassessment(s4Rq('POST', "/reinforce/reassessments/{$reId}/answer", ['id' => $reId, 'choice_id' => 'B', 'action_id' => "{$A}_re_other"]));
    assertS4($r->get_status() === 404, 'Another student cannot answer this reassessment');
    wp_set_current_user($parentId);
    $r = $ctrl->answerReassessment(s4Rq('POST', "/reinforce/reassessments/{$reId}/answer", ['id' => $reId, 'choice_id' => 'B', 'action_id' => "{$A}_re_par", 'target_student_id' => $student1Id]));
    assertS4($r->get_status() === 403, 'Parent cannot answer a reassessment');
    $r = $ctrl->getQueue(s4Rq('GET', '/reinforce/reassessments', ['target_student_id' => $student1Id]));
    assertS4($r->get_status() === 200 && empty($r->get_data()['queue']['items']) && strpos(s4Json($r), 'RF4 A question') === false && ($r->get_data()['queue']['counts']['due_now'] ?? 0) >= 1, 'Parent queue shows aggregate counts only');

    wp_set_current_user($student1Id);
    $r = $ctrl->answerReassessment(s4Rq('POST', "/reinforce/reassessments/{$reId}/answer", ['id' => $reId, 'choice_id' => 'A', 'action_id' => "{$A}_re1"]));
    assertS4($r->get_status() === 200, 'Student answers the reassessment independently (wrong)');
    $row = $wpdb->get_row($wpdb->prepare("SELECT status, attempt_count FROM {$p}cnm_practice_reassessments WHERE id = %d", $reId), ARRAY_A);
    assertS4($row['status'] === 'failed' && (int) $row['attempt_count'] === 1, 'Wrong answer marks the item failed and schedules revision');
    $r = $ctrl->answerReassessment(s4Rq('POST', "/reinforce/reassessments/{$reId}/answer", ['id' => $reId, 'choice_id' => 'B', 'action_id' => "{$A}_re2"]));
    assertS4($r->get_status() === 409, 'Immediate retry after feedback is refused (409)');
    $wpdb->update("{$p}cnm_practice_reassessments", ['due_date' => wp_date('Y-m-d')], ['id' => $reId]);
    $r = $ctrl->answerReassessment(s4Rq('POST', "/reinforce/reassessments/{$reId}/answer", ['id' => $reId, 'choice_id' => 'B', 'action_id' => "{$A}_re3"]));
    $rowP = $wpdb->get_row($wpdb->prepare("SELECT status FROM {$p}cnm_practice_reassessments WHERE id = %d", $reId), ARRAY_A);
    assertS4($r->get_status() === 200 && $rowP['status'] === 'passed' && $r->get_data()['missions_auto_completed'] === false, 'Correct independent answer passes it, with no mission auto-completion');
    $r = $ctrl->answerReassessment(s4Rq('POST', "/reinforce/reassessments/{$reId}/answer", ['id' => $reId, 'choice_id' => 'B', 'action_id' => "{$A}_re3"]));
    assertS4($r->get_status() === 200, 'Reassessment answer replay (same action_id + payload) is idempotent');
    $r = $ctrl->answerReassessment(s4Rq('POST', "/reinforce/reassessments/{$reId}/answer", ['id' => $reId, 'choice_id' => 'C', 'action_id' => "{$A}_re3"]));
    assertS4($r->get_status() === 409, 'Reassessment replay with a different choice returns 409');

    // -------------------------------------------------------------------------
    // 9. Fail-closed schema
    // -------------------------------------------------------------------------
    echo "\n--- 9. Fail-Closed Schema ---\n";
    $origPrefix = $wpdb->prefix;
    $code = 0;
    try {
        $wpdb->prefix = 'rf4_missing_';
        (new ReinforceDrillRepository($wpdb))->assertSchema();
    } catch (\RuntimeException $e) {
        $code = (int) $e->getCode();
    } finally {
        $wpdb->prefix = $origPrefix;
    }
    assertS4($code === 503, 'Missing drills table fails closed with 503 (no constructor DDL)');

    // -------------------------------------------------------------------------
    // 10. Web rendering
    // -------------------------------------------------------------------------
    echo "\n--- 10. Web Rendering ---\n";
    wp_set_current_user($student1Id);
    $_GET = [];
    ob_start();
    try { $ctrl->showDrillsWeb(); $html = ob_get_clean(); } catch (\Throwable $e) { ob_end_clean(); $html = ''; echo '  [ERROR] ' . $e->getMessage() . "\n"; }
    assertS4(strpos($html, 'cnmReinforceDrills') !== false && strpos($html, 'cnm-drill-start') !== false, 'Drills hub renders with start controls');
    $_GET = ['drill' => $uidA];
    ob_start();
    try { $ctrl->showDrillsWeb(); $html = ob_get_clean(); } catch (\Throwable $e) { ob_end_clean(); $html = ''; }
    assertS4(strpos($html, 'cnm-drill-results') !== false && strpos($html, 'cnm-drill-open-feedback') !== false && strpos($html, 'RF4SECRET') === false, 'Finished drill renders locked results without revealing the key');
    $_GET = [];
    ob_start();
    try { $ctrl->showReassessmentsWeb(); $html = ob_get_clean(); } catch (\Throwable $e) { ob_end_clean(); $html = ''; }
    assertS4(strpos($html, 'cnmReinforceQueue') !== false && strpos($html, 'cnm-queue-refocus-link') !== false, 'Mistake queue page renders with REFOCUS link');
    wp_set_current_user($parentId);
    $_GET = ['student_id' => $student1Id];
    ob_start();
    try { $ctrl->showDrillsWeb(); $html = ob_get_clean(); } catch (\Throwable $e) { ob_end_clean(); $html = ''; }
    assertS4(strpos($html, 'cnmParentNotice') !== false && strpos($html, 'cnm-drill-start') === false && strpos($html, 'RF4 A question') === false, 'Parent hub is read-only and redacted');
    $_GET = [];

} finally {
    // -------------------------------------------------------------------------
    // 11. Teardown
    // -------------------------------------------------------------------------
    echo "\n--- 11. Cleaning Up Disposable Fixtures ---\n";
    wp_set_current_user(0);
    $_GET = [];
    purgeS4Users($userIds);
    foreach ($checkpointIds as $cid) {
        $cid = (int) $cid;
        if ($cid > 0) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d", $cid));
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_attempts WHERE checkpoint_id = %d", $cid));
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoints WHERE id = %d", $cid));
        }
    }
    foreach ($lessonIds as $lid) {
        delete_option('cnm_lesson_meta_' . (int) $lid);
    }
    foreach ($courseIds as $cid) {
        $courseRepo->deleteCourse((int) $cid);
    }

    $leftUsers   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'rf4_%'");
    $leftCourses = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_courses WHERE slug LIKE 'rf4-%'");
    $leftDrills  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_reinforce_drills WHERE title LIKE 'RF4 %'");
    $leftReass   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_practice_reassessments WHERE review_item_uid LIKE 'drill:drl_%' AND question_snapshot LIKE '%RF4 %'");
    assertS4($leftUsers === 0, 'Zero leftover rf4_* users after teardown');
    assertS4($leftCourses === 0, 'Zero leftover rf4-* courses after teardown');
    assertS4($leftDrills === 0, 'Zero leftover RF4 drill rows after teardown');
    assertS4($leftReass === 0, 'Zero leftover RF4 reassessment rows after teardown');
}

// -----------------------------------------------------------------------------
// 12. Post-run invariants
// -----------------------------------------------------------------------------
echo "\n--- 12. Post-Run Database Invariants ---\n";
$s96ScoreAfter   = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95ToolAfter    = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
$revRecordsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
assertS4($s96ScoreAfter !== null && (float) $s96ScoreAfter['score_obtained'] === 175.00, 'Student 96 score row 167 remains 175.00 post-run');
assertS4($s96ToolsAfter === 17, 'Student 96 universal tool states count remains exactly 17 post-run');
assertS4($s95ToolAfter !== null && $s95ToolAfter['tool_type'] === 'power_planner', 'Student 95 row 24 remains intact post-run');
assertS4($revRecordsAfter === 2, 'Founder review records 336 and 337 remain intact post-run');
assertS4(empty($wpdb->last_error), 'Zero database errors logged during suite execution');

echo "\n====================================================================\n";
echo "  SUMMARY: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";
exit($failed > 0 ? 1 : 0);
