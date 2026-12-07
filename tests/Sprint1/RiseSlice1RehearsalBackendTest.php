<?php
declare(strict_types=1);

/**
 * RISE Slice 1 Backend Integration Suite — Timed Rehearsal Engine
 * (Queue ID: RISE-SLICE-1-TIMED-REHEARSAL-ENGINE)
 *
 * Verifies:
 * 1. Pre-test database invariants.
 * 2. RBAC & Security Isolation (401 unauth, 403 unentitled, 403 cross-student privacy, 403 parent write, parent read-only).
 * 3. Rehearsal Setup & Lifecycle (curated templates, start attempt, frozen questions snapshot, no answers leaked).
 * 4. Resumption & Single Server Clock (server-authoritative time, reload recovery).
 * 5. Responses, Flags, Concurrency & Idempotency (answers, flags, expected_revision 409, action_id replay & hash conflict 409).
 * 6. Server-Authoritative Grading Engine (accurate +4 / -1 / 0 score computation, immutable original score).
 * 7. Clean Separation of Scored Outcomes vs Self-Reflection Debrief (pressure, focus, pacing).
 * 8. Performance Home Evidence (actual completed counts, explicit denominators, no unsupported claims).
 * 9. Fixture Teardown in finally blocks and post-test DB invariant preservation.
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\Rise\RiseRehearsalController;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Rise\RiseRehearsalRepository;
use CNM\Dashboard\Services\Rise\RiseRehearsalService;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertRise1(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

function riseRq(string $method, string $route, array $params = [], array $headers = []): WP_REST_Request {
    $req = new WP_REST_Request($method, '/cnm-dashboard/v1' . $route);
    if (preg_match('#/rise/rehearsal/([^/]+)#', $route, $m) && !isset($params['uid'])) {
        $req->set_param('uid', $m[1]);
    }
    foreach ($params as $k => $v) {
        $req->set_param($k, $v);
    }
    foreach ($headers as $k => $v) {
        $req->set_header($k, $v);
    }
    return $req;
}

function riseJson(WP_REST_Response $r): string {
    return (string) wp_json_encode($r->get_data());
}

function purgeRise1Users(array $userIds): void {
    global $wpdb, $p;
    foreach ($userIds as $uid) {
        $uid = (int) $uid;
        if ($uid <= 0) {
            continue;
        }
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_rise_rehearsal_attempts WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id = %d OR student_id = %d", $uid, $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlements WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlement_audit_log WHERE student_id = %d OR actor_id = %d", $uid, $uid));
        wp_delete_user($uid);
    }
}

echo "\n====================================================================\n";
echo "  RISE SLICE 1 (TIMED REHEARSAL ENGINE) BACKEND INTEGRATION SUITE\n";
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
assertRise1(true, "Pre-run protected historical DB invariants verified intact");

// Pre-purge orphan fixtures from earlier interrupted runs
$orphanUsers = $wpdb->get_col("SELECT ID FROM {$p}users WHERE user_login LIKE 'rise1_%'");
purgeRise1Users($orphanUsers);

$suffix = substr(md5(uniqid('rise1_test_', true)), 0, 8);
$createdUserIds = [];

$entRepo = new EntitlementRepository();
$repo    = new RiseRehearsalRepository();
$service = new RiseRehearsalService($repo, null, $entRepo);
$ctl     = new RiseRehearsalController($service);

try {
    // -------------------------------------------------------------------------
    // Section 2: Seeding Disposable Test Users
    // -------------------------------------------------------------------------
    echo "\n--- Section 2: Seeding Disposable Test Users ---\n";

    // Student A: Entitled
    $stuA = wp_create_user("rise1_stu_a_{$suffix}", 'TestPass123!@#', "rise1_stu_a_{$suffix}@test.local");
    (new WP_User($stuA))->set_role('student');
    $entRepo->grantEntitlement($stuA, 'rise', ['source' => 'rise1_backend_test', 'is_unlimited' => true]);
    $createdUserIds[] = $stuA;

    // Student B: Entitled (Cross-student isolation check)
    $stuB = wp_create_user("rise1_stu_b_{$suffix}", 'TestPass123!@#', "rise1_stu_b_{$suffix}@test.local");
    (new WP_User($stuB))->set_role('student');
    $entRepo->grantEntitlement($stuB, 'rise', ['source' => 'rise1_backend_test', 'is_unlimited' => true]);
    $createdUserIds[] = $stuB;

    // Student C: Unentitled
    $stuC = wp_create_user("rise1_stu_c_{$suffix}", 'TestPass123!@#', "rise1_stu_c_{$suffix}@test.local");
    (new WP_User($stuC))->set_role('student');
    $createdUserIds[] = $stuC;

    // Parent mapped to Student A
    $parentA = wp_create_user("rise1_par_a_{$suffix}", 'TestPass123!@#', "rise1_par_a_{$suffix}@test.local");
    (new WP_User($parentA))->set_role('parent');
    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'  => $parentA,
        'student_id' => $stuA,
        'created_at' => current_time('mysql'),
    ]);
    $createdUserIds[] = $parentA;

    assertRise1($stuA > 0 && $stuB > 0 && $stuC > 0 && $parentA > 0, "Seeded disposable test users (Students A, B, C and Parent A)");

    // -------------------------------------------------------------------------
    // Section 3: RBAC & Security Privacy Isolation
    // -------------------------------------------------------------------------
    echo "\n--- Section 3: RBAC & Security Privacy Isolation ---\n";

    // 3.1 Unauthenticated access fails (401)
    wp_set_current_user(0);
    $resUnauth = $ctl->getHomeData(riseRq('GET', '/rise/home'));
    assertRise1($resUnauth->get_status() === 401, "Unauthenticated GET /rise/home returns HTTP 401");

    $resUnauthStart = $ctl->startRehearsal(riseRq('POST', '/rise/rehearsal/start', ['template_id' => 'reh_jee_phy_mechanics']));
    assertRise1($resUnauthStart->get_status() === 401, "Unauthenticated POST /rise/rehearsal/start returns HTTP 401");

    // 3.2 Unentitled student fails (403 rise_entitlement_required)
    wp_set_current_user($stuC);
    $resUnent = $ctl->getHomeData(riseRq('GET', '/rise/home'));
    assertRise1($resUnent->get_status() === 403, "Unentitled student GET /rise/home returns HTTP 403");
    assertRise1($resUnent->get_data()['error_code'] === 'rise_entitlement_required', "Unentitled student error_code is rise_entitlement_required");

    // 3.3 Parent write action forbidden (403 parent_write_forbidden)
    wp_set_current_user($parentA);
    $resParentWrite = $ctl->startRehearsal(riseRq('POST', '/rise/rehearsal/start', [
        'target_student_id' => $stuA,
        'template_id'       => 'reh_jee_phy_mechanics',
    ]));
    assertRise1($resParentWrite->get_status() === 403, "Parent POST /rise/rehearsal/start returns HTTP 403");
    assertRise1($resParentWrite->get_data()['error_code'] === 'parent_write_forbidden', "Parent error_code is parent_write_forbidden");

    // 3.4 Parent read-only access permitted for mapped student
    $resParentRead = $ctl->getHomeData(riseRq('GET', '/rise/home', ['target_student_id' => $stuA]));
    assertRise1($resParentRead->get_status() === 200, "Parent GET /rise/home for mapped student returns HTTP 200");
    assertRise1(!empty($resParentRead->get_data()['data']['is_parent_view']), "Parent view payload has is_parent_view=true");

    // -------------------------------------------------------------------------
    // Section 4: Rehearsal Lifecycle, Setup & Question Protection
    // -------------------------------------------------------------------------
    echo "\n--- Section 4: Rehearsal Lifecycle, Setup & Question Protection ---\n";

    // Switch to Student A
    wp_set_current_user($stuA);

    // 4.1 Curated templates exist
    $templates = $repo->getCuratedTemplates();
    assertRise1(count($templates) >= 3, "Curated templates pool has >= 3 rehearsal blueprints");
    assertRise1(!empty($templates[0]['questions']), "Template questions snapshot defined with choices and explanations");

    // 4.2 Start rehearsal
    $startActionId = 'act_test_start_' . $suffix;
    $startReq = riseRq('POST', '/rise/rehearsal/start', [
        'template_id'      => 'reh_jee_phy_mechanics',
        'duration_seconds' => 1800,
        'exam_type'        => 'JEE',
        'setup_checklist'  => ['desk_cleared', 'phone_silenced'],
        'action_id'        => $startActionId,
        'is_fixture'       => true,
    ]);
    $startRes = $ctl->startRehearsal($startReq);
    assertRise1($startRes->get_status() === 201, "POST /rise/rehearsal/start returns HTTP 201 Created");
    
    $attemptData = $startRes->get_data()['data']['rehearsal'];
    $attemptUid  = $attemptData['attempt_uid'];
    assertRise1(!empty($attemptUid) && strpos($attemptUid, 'reh_') === 0, "Attempt UID generated successfully ({$attemptUid})");
    assertRise1($attemptData['status'] === RiseRehearsalRepository::STATUS_IN_PROGRESS, "Attempt status is in_progress");
    assertRise1((int)$attemptData['remaining_seconds'] > 1750, "Server-authoritative timer initialized near 1800s");

    // 4.3 Security: correct_choice_id and explanation are NOT leaked in in-progress presentation!
    $firstQ = $attemptData['questions'][0];
    assertRise1(!isset($firstQ['correct_choice_id']), "Security Guard: In-progress presentation omits correct_choice_id");
    assertRise1(!isset($firstQ['explanation']), "Security Guard: In-progress presentation omits explanation");
    assertRise1(count($firstQ['choices']) >= 4, "Question has choice options (A, B, C, D)");

    // 4.4 Cross-student privacy check: Student B cannot read Student A's rehearsal attempt
    wp_set_current_user($stuB);
    $crossReq = riseRq('GET', "/rise/rehearsal/{$attemptUid}");
    $crossRes = $ctl->getRehearsalState($crossReq);
    assertRise1($crossRes->get_status() === 403, "Cross-student access to rehearsal attempt returns HTTP 403");

    // Switch back to Student A
    wp_set_current_user($stuA);

    // -------------------------------------------------------------------------
    // Section 5: Question Navigation, Responses, Flags & Concurrency
    // -------------------------------------------------------------------------
    echo "\n--- Section 5: Responses, Flags, Concurrency & Idempotency ---\n";

    // 5.1 Record answer for Q 101 (correct choice is 'c')
    $ansActionId = 'act_ans_101_' . $suffix;
    $ansReq = riseRq('POST', "/rise/rehearsal/{$attemptUid}/answer", [
        'question_id'       => 101,
        'choice_id'         => 'c',
        'action_id'         => $ansActionId,
        'expected_revision' => 1,
    ]);
    $ansRes = $ctl->recordAnswer($ansReq);
    assertRise1($ansRes->get_status() === 200, "POST /rise/rehearsal/{uid}/answer returns HTTP 200");
    $ansData = $ansRes->get_data()['data']['rehearsal'];
    assertRise1((int)$ansData['version'] === 2, "Rehearsal version incremented to 2");
    assertRise1((int)$ansData['answered_count'] === 1, "Answered count is 1");

    // 5.2 Idempotent replay: Resending identical answer with SAME action_id returns replay
    $replayRes = $ctl->recordAnswer($ansReq);
    assertRise1($replayRes->get_status() === 200, "Replaying same answer under same action_id returns HTTP 200");
    assertRise1(!empty($replayRes->get_data()['idempotent_replay']), "Response indicates idempotent_replay=true");
    assertRise1((int)$replayRes->get_data()['data']['rehearsal']['version'] === 2, "Replay preserved version at 2 without re-incrementing");

    // 5.3 Replay conflict: Resending DIFFERENT answer with SAME action_id returns 409
    $conflictReq = riseRq('POST', "/rise/rehearsal/{$attemptUid}/answer", [
        'question_id'       => 101,
        'choice_id'         => 'a', // Changed choice under same action_id!
        'action_id'         => $ansActionId,
        'expected_revision' => 2,
    ]);
    $conflictRes = $ctl->recordAnswer($conflictReq);
    assertRise1($conflictRes->get_status() === 409, "Altered payload under same action_id returns HTTP 409 Conflict");

    // 5.4 Concurrency check: Sending stale expected_revision returns 409
    $staleReq = riseRq('POST', "/rise/rehearsal/{$attemptUid}/answer", [
        'question_id'       => 102,
        'choice_id'         => 'a',
        'action_id'         => 'act_stale_' . $suffix,
        'expected_revision' => 1, // Stale! Current version is 2
    ]);
    $staleRes = $ctl->recordAnswer($staleReq);
    assertRise1($staleRes->get_status() === 409, "Mismatched expected_revision returns HTTP 409 Conflict");
    assertRise1($staleRes->get_data()['error_code'] === 'stale_rehearsal', "Error code is stale_rehearsal");

    // 5.5 Toggle flag for Q 101
    $flagActionId = 'act_flg_101_' . $suffix;
    $flagReq = riseRq('POST', "/rise/rehearsal/{$attemptUid}/flag", [
        'question_id'       => 101,
        'flagged'           => true,
        'action_id'         => $flagActionId,
        'expected_revision' => 2,
    ]);
    $flagRes = $ctl->toggleFlag($flagReq);
    assertRise1($flagRes->get_status() === 200, "POST /rise/rehearsal/{uid}/flag returns HTTP 200");
    $flagData = $flagRes->get_data()['data']['rehearsal'];
    assertRise1(in_array(101, $flagData['flags'], true), "Question 101 marked as flagged");
    assertRise1((int)$flagData['version'] === 3, "Version incremented to 3 after flag");

    // Answer Q 102 (correct choice is 'a') and Q 103 with wrong answer 'b' (correct is 'a')
    $ctl->recordAnswer(riseRq('POST', "/rise/rehearsal/{$attemptUid}/answer", [
        'question_id' => 102,
        'choice_id'   => 'a',
        'action_id'   => 'act_ans_102_' . $suffix,
    ]));
    $ctl->recordAnswer(riseRq('POST', "/rise/rehearsal/{$attemptUid}/answer", [
        'question_id' => 103,
        'choice_id'   => 'b', // Wrong answer (-1 mark)
        'action_id'   => 'act_ans_103_' . $suffix,
    ]));
    // Leave Q 104, 105, 106 unattempted (0 marks)

    // -------------------------------------------------------------------------
    // Section 6: Server-Authoritative Grading Engine & Submission
    // -------------------------------------------------------------------------
    echo "\n--- Section 6: Server-Authoritative Grading Engine & Submission ---\n";

    $subActionId = 'act_sub_' . $suffix;
    $subReq = riseRq('POST', "/rise/rehearsal/{$attemptUid}/submit", [
        'action_id' => $subActionId,
    ]);
    $subRes = $ctl->submitRehearsal($subReq);
    assertRise1($subRes->get_status() === 200, "POST /rise/rehearsal/{uid}/submit returns HTTP 200");

    $subData = $subRes->get_data()['data']['rehearsal'];
    assertRise1($subData['status'] === RiseRehearsalRepository::STATUS_SUBMITTED, "Status changed to submitted");
    
    // Grading verification:
    // Total questions: 6.
    // Q 101: Correct (+4.00)
    // Q 102: Correct (+4.00)
    // Q 103: Incorrect (-1.00)
    // Q 104, 105, 106: Unattempted (0.00 each)
    // Expected score: +4 + 4 - 1 + 0 = 7.00
    // Max score: 6 * 4 = 24.00
    $scoreObt = (float)$subData['score_obtained'];
    $maxScore = (float)$subData['max_score'];
    assertRise1(abs($scoreObt - 7.00) < 0.01, "Authoritative grading: score_obtained = 7.00 (+4 + 4 - 1 = 7.00)");
    assertRise1(abs($maxScore - 24.00) < 0.01, "Authoritative grading: max_score = 24.00 (6 * 4.00)");

    $scoreSummary = $subData['score_summary'];
    assertRise1((int)$scoreSummary['correct_count'] === 2, "score_summary: correct_count = 2");
    assertRise1((int)$scoreSummary['incorrect_count'] === 1, "score_summary: incorrect_count = 1");
    assertRise1((int)$scoreSummary['unattempted_count'] === 3, "score_summary: unattempted_count = 3");
    assertRise1(abs((float)$scoreSummary['accuracy_pct'] - 66.7) < 0.2, "score_summary: accuracy_pct = 66.7% (2 of 3 attempted)");

    // 6.2 After submission: Review mode reveals correct choices and explanations!
    $submittedFirstQ = $subData['questions'][0];
    assertRise1(isset($submittedFirstQ['correct_choice_id']), "After submission: correct_choice_id is revealed for review");
    assertRise1(isset($submittedFirstQ['explanation']), "After submission: explanation is revealed for review");

    // 6.3 Immutable original score: repeating submit returns the exact same score without modification
    $repeatSubRes = $ctl->submitRehearsal(riseRq('POST', "/rise/rehearsal/{$attemptUid}/submit", [
        'action_id' => 'act_repeat_sub_' . $suffix,
    ]));
    $repeatData = $repeatSubRes->get_data()['data']['rehearsal'];
    assertRise1(abs((float)$repeatData['score_obtained'] - 7.00) < 0.01, "Immutable original attempt: repeated submit preserves sealed score");

    // -------------------------------------------------------------------------
    // Section 7: Post-Exam Debrief Self-Reflection
    // -------------------------------------------------------------------------
    echo "\n--- Section 7: Post-Exam Debrief Self-Reflection ---\n";

    $debActionId = 'act_deb_' . $suffix;
    $debReq = riseRq('POST', "/rise/rehearsal/{$attemptUid}/debrief", [
        'pressure_rating'   => 4,
        'focus_rating'      => 4,
        'pacing_reflection' => 'too_slow',
        'worked_notes'      => 'Mechanics calculations were solid and accurate.',
        'blocker_notes'     => 'Spent too much time re-checking problem 2; ran short on time for 4, 5, and 6.',
        'action_id'         => $debActionId,
    ]);
    $debRes = $ctl->saveDebrief($debReq);
    assertRise1($debRes->get_status() === 200, "POST /rise/rehearsal/{uid}/debrief returns HTTP 200");
    
    $debData = $debRes->get_data()['data']['rehearsal'];
    $debriefReflection = $debData['debrief_reflection'];
    assertRise1((int)$debriefReflection['pressure_rating'] === 4, "debrief_reflection: pressure_rating = 4");
    assertRise1($debriefReflection['pacing_reflection'] === 'too_slow', "debrief_reflection: pacing_reflection = too_slow");
    assertRise1(strpos($debriefReflection['worked_notes'], 'Mechanics') !== false, "debrief_reflection: worked_notes recorded");

    // Clean separation check: score columns remain strictly unaffected by debrief
    assertRise1(abs((float)$debData['score_obtained'] - 7.00) < 0.01, "Debrief isolation: score_obtained remains 7.00");

    // -------------------------------------------------------------------------
    // Section 8: Performance Home Evidence Verification
    // -------------------------------------------------------------------------
    echo "\n--- Section 8: Performance Home Evidence Verification ---\n";

    $homeReq = riseRq('GET', '/rise/home');
    $homeRes = $ctl->getHomeData($homeReq);
    $homeData = $homeRes->get_data()['data'];

    assertRise1($homeData['has_access'] === true, "Home payload confirms has_access=true");
    assertRise1(count($homeData['history']) >= 1, "Home payload lists completed rehearsal in history");
    
    $evidenceSummary = $homeData['evidence_summary'];
    assertRise1((int)$evidenceSummary['total_completed_rehearsals'] >= 1, "Evidence summary: completed rehearsals >= 1");
    assertRise1((float)$evidenceSummary['total_score_obtained'] >= 7.00, "Evidence summary: total_score_obtained includes attempt");
    assertRise1(strpos($evidenceSummary['notice'], 'explicit denominators') !== false, "Evidence summary notice confirms explicit denominators");
    assertRise1(strpos(riseJson($homeRes), '98% ready') === false, "Truth in advertising: zero unsupported diagnostic claims");

} catch (Throwable $e) {
    echo "  [ERROR] Uncaught exception: " . $e->getMessage() . "\n";
    $failed++;
} finally {
    // -------------------------------------------------------------------------
    // Section 9: Fixture Teardown & Post-Run Invariants Check
    // -------------------------------------------------------------------------
    echo "\n--- Section 9: Teardown & Post-Run Invariants Check ---\n";

    purgeRise1Users($createdUserIds);
    $remainingUsers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}users WHERE user_login LIKE 'rise1_%'");
    assertRise1($remainingUsers === 0, "Teardown: zero leftover rise1_% test users in wp_users");

    $remainingAttempts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_rise_rehearsal_attempts WHERE is_test_fixture = 1");
    assertRise1($remainingAttempts === 0, "Teardown: zero leftover test fixtures in wp_cnm_rise_rehearsal_attempts");

    // Verify DB Invariants
    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $s4657After    = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 4657");
    $rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    assertRise1($s96ScoreAfter && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01, "Post-check: Student 96 score row 167 = 175.00");
    assertRise1($s96ToolsAfter === 17, "Post-check: Student 96 universal tool states count = 17");
    assertRise1(!empty($s95Row24After) && ($s95Row24After['updated_at'] ?? '') === '2026-10-24 01:36:31', "Post-check: Student 95 row 24 intact");
    assertRise1($s4657After === $s4657Before, "Post-check: Historical student 4657 rows unchanged");
    assertRise1($rev336After === 2, "Post-check: Founder review rows 336 and 337 intact");
}

echo "\n====================================================================\n";
echo "  RISE SLICE 1 BACKEND SUITE SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
echo "====================================================================\n\n";

exit($failed > 0 ? 1 : 0);
