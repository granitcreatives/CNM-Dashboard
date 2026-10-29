<?php
declare(strict_types=1);

/**
 * REINFORCE Academic Loop - Backend Acceptance Test
 *
 * Proves, with disposable fixtures and protected-record preservation:
 *  1. Access control: anonymous 401, unentitled / RECONNECT-only 403, parent write 403,
 *     RECONNECT lesson rejected, another student's reassessment indistinguishable (404).
 *  2. Independent attempt first: hint/solution refused (409, no text leaked) until an attempt is recorded;
 *     explicit skip is allowed but recorded as assisted / solution_viewed.
 *  3. Independent vs assisted vs solution-viewed are recorded separately; watching/reading a solution never
 *     counts as an independent solve (even when the answer is then correct).
 *  4. Answer feedback + mistake capture to Revision Queue + reassessment, exactly once across retries,
 *     replayed submits, explicit retakes, and repeated captures.
 *  5. Reload/resume state, failed-capture recovery (idempotent heal).
 *  6. Reassessment: not due -> 409; wrong -> failed; replay idempotent; correct -> passed; passed is final.
 *  7. No answer key / explanation / hint text in student payloads before reveal.
 *  8. Protected academic invariants unchanged.
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\PracticeLoopController;

global $wpdb;
$pass = 0; $fail = 0;
function ok(bool $c, string $m): void { global $pass, $fail; if ($c) { $pass++; echo "  [PASS] {$m}\n"; } else { $fail++; echo "  [FAIL] {$m}\n"; } }
function rq(string $method, string $route, array $p = []): WP_REST_Request { $r = new WP_REST_Request($method, '/cnm-dashboard/v1' . $route); foreach ($p as $k => $v) { $r->set_param($k, $v); } return $r; }
function leaks($data, array $forbidden): array {
    $found = []; $stack = [[$data, '$']];
    while ($stack) { [$cur, $path] = array_pop($stack);
        if (is_array($cur)) { foreach ($cur as $k => $v) { if (in_array((string) $k, $forbidden, true)) { $found[] = "$path.$k"; } if (is_array($v)) { $stack[] = [$v, "$path.$k"]; } } }
    }
    return $found;
}

echo "\n====================================================================\n";
echo "  REINFORCE ACADEMIC LOOP BACKEND ACCEPTANCE TEST\n";
echo "====================================================================\n";

// ---------------------------------------------------------------- Section 1
echo "\n--- Section 1: Protected invariants (before) ---\n";
$p = $wpdb->prefix;
$s96 = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96States = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95 = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
$rev336 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336,337)");
ok($s96 && (float) $s96['score_obtained'] === 175.00, 'Student 96 score row 167 = 175.00');
ok($s96States === 17, 'Student 96 has 17 universal tool states');
ok(!empty($s95), 'Student 95 row 24 exists');
ok($rev336 === 2, 'Founder review history 336/337 exist');

// ---------------------------------------------------------------- Section 2
echo "\n--- Section 2: Schema (8.18.0) and disposable fixtures ---\n";
\CNM\Dashboard\Database\TableInstaller::install();
ok(version_compare((string) get_option('_cnm_db_version'), '8.18.0', '>='), 'Schema version is at least 8.18.0 via the normal migration mechanism');
foreach (['cnm_practice_events', 'cnm_practice_reassessments', 'cnm_practice_reassessment_attempts'] as $t) {
    ok($wpdb->get_var("SHOW TABLES LIKE '{$p}{$t}'") === "{$p}{$t}", "Table {$t} exists");
}
ok((bool) $wpdb->get_var("SHOW COLUMNS FROM {$p}cnm_checkpoint_questions LIKE 'hint'"), 'Additive nullable hint column exists');

$c = \CNM\Dashboard\App\Container::getInstance();
$courseRepo = $c->make(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo = $c->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$chkRepo = $c->make(\CNM\Dashboard\Database\CheckpointRepository::class);
$ctl = cnm_app(PracticeLoopController::class);
$suffix = substr(md5(uniqid('rl', true)), 0, 8);

function mkUser(string $prefix, string $role, string $suffix): int {
    $id = wp_create_user("{$prefix}_{$suffix}", 'TestPass123!', "{$prefix}_{$suffix}@test.local");
    (new WP_User($id))->set_role($role);
    update_user_meta($id, 'cnm_onboarding_completed', 1);
    return $id;
}
$adminId = mkUser('rl_adm', 'administrator', $suffix);
$studentId = mkUser('rl_stu', 'student', $suffix);
$otherId = mkUser('rl_oth', 'student', $suffix);
$unentId = mkUser('rl_unent', 'student', $suffix);
$reconOnlyId = mkUser('rl_recon', 'student', $suffix);
$parentId = mkUser('rl_par', 'parent', $suffix);
$entRepo->grantEntitlement($studentId, 'reinforce', ['source' => 'rl_test', 'is_unlimited' => true]);
$entRepo->grantEntitlement($otherId, 'reinforce', ['source' => 'rl_test', 'is_unlimited' => true]);
$entRepo->grantEntitlement($reconOnlyId, 'reconnect', ['source' => 'rl_test', 'is_unlimited' => true]);
$wpdb->insert("{$p}cnm_parent_student_mappings", ['parent_id' => $parentId, 'student_id' => $studentId, 'relationship_type' => 'parent', 'created_at' => current_time('mysql')]);

$conceptCourse = $courseRepo->createCourse(['title' => 'RL Concept ' . $suffix, 'slug' => 'rl-concept-' . $suffix, 'product_code' => 'reconnect', 'status' => 'published', 'created_by' => $adminId]);
$conceptSec = $courseRepo->createSection(['course_id' => $conceptCourse, 'title' => 'C1', 'sort_order' => 1]);
$conceptLesson = $courseRepo->createLesson(['course_id' => $conceptCourse, 'section_id' => $conceptSec, 'title' => 'Concept lecture', 'media_reference' => 'sample_lecture.mp4', 'duration_seconds' => 600, 'status' => 'published', 'sort_order' => 1, 'subject_id' => 3, 'topic_id' => 3, 'sub_topic_id' => 5]);
$pCourse = $courseRepo->createCourse(['title' => 'RL Reinforce ' . $suffix, 'slug' => 'rl-reinforce-' . $suffix, 'product_code' => 'reinforce', 'status' => 'published', 'created_by' => $adminId]);
$pSec = $courseRepo->createSection(['course_id' => $pCourse, 'title' => 'P1', 'sort_order' => 1]);
$lessonId = $courseRepo->createLesson(['course_id' => $pCourse, 'section_id' => $pSec, 'title' => 'Walkthrough: projectile problems', 'media_reference' => 'sample_lecture.mp4', 'duration_seconds' => 900, 'status' => 'published', 'sort_order' => 1, 'subject_id' => 3, 'topic_id' => 3, 'sub_topic_id' => 5, 'linked_concept_lesson_id' => $conceptLesson]);
// A REINFORCE lesson WITHOUT media: the content gap must be explicit (verified in the browser test) and must not break the loop.
$noMediaLesson = $courseRepo->createLesson(['course_id' => $pCourse, 'section_id' => $pSec, 'title' => 'Walkthrough pending upload', 'media_reference' => 'pending.mp4', 'duration_seconds' => 0, 'status' => 'published', 'sort_order' => 2, 'subject_id' => 3, 'topic_id' => 3, 'sub_topic_id' => 5]);
$wpdb->update("{$p}cnm_course_lessons", ['media_reference' => ''], ['id' => $noMediaLesson]);
ok($conceptLesson > 0 && $lessonId > 0 && $noMediaLesson > 0, "Created REINFORCE lesson #{$lessonId} linked to concept lesson #{$conceptLesson}");

$cp = $chkRepo->createOrUpdateCheckpoint($lessonId, ['title' => 'Projectile practice set', 'description' => 'Independent practice', 'passing_percentage' => 60.00], $adminId);
$checkpointId = (int) $cp['id'];
$mkQ = fn($text, $correct, $expl, $hint, $n) => ['question_text' => $text, 'choices' => [['id' => 'A', 'text' => 'Option A'], ['id' => 'B', 'text' => 'Option B'], ['id' => 'C', 'text' => 'Option C'], ['id' => 'D', 'text' => 'Option D']], 'correct_choice_id' => $correct, 'explanation' => $expl, 'hint' => $hint, 'sort_order' => $n, 'subject_id' => 3, 'topic_id' => 3, 'sub_topic_id' => 5];
$chkRepo->saveQuestions($checkpointId, [
    $mkQ('Q1 range of a 45 degree launch', 'B', 'SOLUTION-Q1: R = u^2 sin(2a)/g', 'HINT-Q1: use symmetry of the trajectory', 1),
    $mkQ('Q2 time of flight', 'C', 'SOLUTION-Q2: T = 2u sin(a)/g', 'HINT-Q2: vertical motion only', 2),
    $mkQ('Q3 maximum height', 'A', 'SOLUTION-Q3: H = u^2 sin^2(a)/2g', 'HINT-Q3: vy = 0 at the top', 3),
    $mkQ('Q4 horizontal velocity', 'D', 'SOLUTION-Q4: ux is constant', 'HINT-Q4: no horizontal force', 4),
    $mkQ('Q5 angle for maximum range', 'B', 'SOLUTION-Q5: 45 degrees', '', 5),
]);
$chkRepo->publishCheckpoint($checkpointId);
$qs = $chkRepo->getQuestions($checkpointId);
$qid = array_column($qs, 'id');
ok(count($qid) === 5 && $qs[0]['hint'] === 'HINT-Q1: use symmetry of the trajectory' && $qs[4]['hint'] === null, 'Five questions saved; hints persisted (Q5 has none)');

// ---------------------------------------------------------------- Section 3
echo "\n--- Section 3: Access restrictions ---\n";
wp_set_current_user(0);
ok($ctl->recordAnswer(rq('POST', '/practice/answer', ['checkpoint_id' => $checkpointId, 'question_id' => $qid[0], 'choice_id' => 'B', 'action_id' => 'x']))->get_status() === 401, 'Anonymous answer -> 401');
foreach ([['unentitled', $unentId], ['RECONNECT-only', $reconOnlyId]] as [$label, $uid]) {
    wp_set_current_user($uid);
    ok($ctl->recordAnswer(rq('POST', '/practice/answer', ['checkpoint_id' => $checkpointId, 'question_id' => $qid[0], 'choice_id' => 'B', 'action_id' => "x_$uid"]))->get_status() === 403, "$label student cannot record an attempt (403)");
    ok($ctl->reveal(rq('POST', '/practice/reveal', ['checkpoint_id' => $checkpointId, 'question_id' => $qid[0], 'kind' => 'hint', 'action_id' => "y_$uid", 'skip_attempt' => true]))->get_status() === 403, "$label student cannot reveal hint (403)");
    ok($ctl->state(rq('GET', '/practice/state', ['lesson_id' => $lessonId]))->get_status() === 403, "$label student cannot read practice state (403)");
}
wp_set_current_user($parentId);
ok($ctl->recordAnswer(rq('POST', '/practice/answer', ['student_id' => $studentId, 'checkpoint_id' => $checkpointId, 'question_id' => $qid[0], 'choice_id' => 'B', 'action_id' => 'par1']))->get_status() === 403, 'Parent cannot write practice evidence (403)');
ok($ctl->state(rq('GET', '/practice/state', ['student_id' => $studentId, 'lesson_id' => $lessonId]))->get_status() === 403, 'Parent cannot read solutions/hints via practice state (403)');
wp_set_current_user($otherId);
ok($ctl->recordAnswer(rq('POST', '/practice/answer', ['student_id' => $studentId, 'checkpoint_id' => $checkpointId, 'question_id' => $qid[0], 'choice_id' => 'B', 'action_id' => 'imp1']))->get_status() === 403, 'Another entitled student cannot act for this student (403)');
$conceptChk = $chkRepo->createOrUpdateCheckpoint($conceptLesson, ['title' => 'Concept check', 'passing_percentage' => 50.0], $adminId);
$chkRepo->saveQuestions((int) $conceptChk['id'], [$mkQ('Concept Q', 'A', 'expl', 'h', 1)]);
$chkRepo->publishCheckpoint((int) $conceptChk['id']);
wp_set_current_user($reconOnlyId);
ok($ctl->recordAnswer(rq('POST', '/practice/answer', ['checkpoint_id' => (int) $conceptChk['id'], 'question_id' => 1, 'choice_id' => 'A', 'action_id' => 'rc1']))->get_status() === 400, 'RECONNECT lesson is not a practice lesson (400 not_a_reinforce_lesson)');

// ---------------------------------------------------------------- Section 4
echo "\n--- Section 4: Independent attempt first; no answer leakage ---\n";
wp_set_current_user($studentId);
$payload = $chkRepo->getStudentCheckpointPayload($checkpointId, $studentId);
$leak = leaks($payload, ['correct_choice_id', 'correct_choice', 'explanation', 'snapshot_data', 'hint']);
ok(empty($leak), 'Student practice payload exposes no key, explanation or hint text before reveal: ' . implode(',', $leak));
ok($payload['questions'][0]['has_hint'] === true && $payload['questions'][4]['has_hint'] === false, 'Payload carries only a has_hint flag');
$attemptNo = (int) $payload['active_attempt']['attempt_number'];
ok($attemptNo === 1, 'Opening the practice set starts attempt #1');

$gate = $ctl->reveal(rq('POST', '/practice/reveal', ['checkpoint_id' => $checkpointId, 'question_id' => $qid[0], 'kind' => 'hint', 'action_id' => 'h_gate', 'attempt_number' => 1]));
ok($gate->get_status() === 409 && ($gate->get_data()['error'] ?? '') === 'attempt_first', 'Hint before an attempt is refused (409 attempt_first)');
ok(empty(leaks($gate->get_data(), ['hint', 'solution'])) && strpos(wp_json_encode($gate->get_data()), 'HINT-Q1') === false, 'Refusal leaks no hint text');
$gate2 = $ctl->reveal(rq('POST', '/practice/reveal', ['checkpoint_id' => $checkpointId, 'question_id' => $qid[0], 'kind' => 'solution', 'action_id' => 's_gate', 'attempt_number' => 1]));
ok($gate2->get_status() === 409 && strpos(wp_json_encode($gate2->get_data()), 'SOLUTION-Q1') === false, 'Solution before an attempt is refused with no solution text');
ok((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_practice_events WHERE student_id = {$studentId}") === 0, 'Refused reveals recorded no engagement events');
$badAttempt = $ctl->recordAnswer(rq('POST', '/practice/answer', ['checkpoint_id' => $checkpointId, 'question_id' => $qid[0], 'choice_id' => 'B', 'action_id' => 'a_bad', 'attempt_number' => 7]));
ok($badAttempt->get_status() === 409, 'Manufactured attempt number rejected (409)');
$badChoice = $ctl->recordAnswer(rq('POST', '/practice/answer', ['checkpoint_id' => $checkpointId, 'question_id' => $qid[0], 'choice_id' => 'Z', 'action_id' => 'a_badc', 'attempt_number' => 1]));
ok($badChoice->get_status() === 400, 'Choice outside the question rejected (400)');

// ---------------------------------------------------------------- Section 5
echo "\n--- Section 5: Independent / assisted / solution-viewed recorded separately ---\n";
$ans = fn($q, $ch, $act) => $ctl->recordAnswer(rq('POST', '/practice/answer', ['checkpoint_id' => $checkpointId, 'question_id' => $q, 'choice_id' => $ch, 'action_id' => $act, 'attempt_number' => 1]));
$rev = fn($q, $kind, $act, $skip = false) => $ctl->reveal(rq('POST', '/practice/reveal', ['checkpoint_id' => $checkpointId, 'question_id' => $q, 'kind' => $kind, 'action_id' => $act, 'attempt_number' => 1, 'skip_attempt' => $skip]));

// Q1: independent, correct
$r = $ans($qid[0], 'B', 'a_q1'); ok($r->get_status() === 200 && $r->get_data()['answer_locked'] === true, 'Q1 independent attempt recorded');
$rr = $ans($qid[0], 'B', 'a_q1'); ok($rr->get_status() === 200 && $rr->get_data()['replayed'] === true, 'Replayed answer action is idempotent');
$rr2 = $ans($qid[0], 'C', 'a_q1_changed'); ok($rr2->get_status() === 200 && $rr2->get_data()['replayed'] === true, 'A later change does not replace the first independent attempt');
ok((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_practice_events WHERE student_id={$studentId} AND question_id={$qid[0]} AND event_type='first_answer'") === 1, 'Exactly one first_answer event for Q1');
// Q2: attempt -> hint -> correct (assisted)
$ans($qid[1], 'A', 'a_q2');
$h = $rev($qid[1], 'hint', 'h_q2'); ok($h->get_status() === 200 && $h->get_data()['hint'] === 'HINT-Q2: vertical motion only' && $h->get_data()['mode'] === 'assisted' && $h->get_data()['counts_as_independent'] === false, 'Q2 hint revealed after attempt and flagged assisted');
ok(!isset($h->get_data()['solution']), 'Hint reveal does not include the solution');
$h2 = $rev($qid[1], 'hint', 'h_q2'); ok($h2->get_data()['replayed'] === true, 'Replayed hint reveal is idempotent');
// Q3: attempt -> solution viewed -> correct (must NOT count as independent)
$ans($qid[2], 'B', 'a_q3');
$sv = $rev($qid[2], 'solution', 's_q3'); ok($sv->get_status() === 200 && $sv->get_data()['solution'] === 'SOLUTION-Q3: H = u^2 sin^2(a)/2g' && $sv->get_data()['mode'] === 'solution_viewed', 'Q3 solution revealed after attempt and flagged solution_viewed');
ok(!isset($sv->get_data()['correct_choice_id']) && !isset($sv->get_data()['correct_choice']), 'Solution reveal does not send the answer key field');
// Q4: independent, wrong
$ans($qid[3], 'A', 'a_q4');
// Q5: skip attempt: reveal solution directly (bypass) -> assisted/solution_viewed, never independent
$bp = $rev($qid[4], 'solution', 's_q5', true); ok($bp->get_status() === 200 && $bp->get_data()['mode'] === 'solution_viewed', 'Q5 explicit skip reveal allowed and recorded as solution_viewed');
ok((int) $wpdb->get_var("SELECT bypassed_attempt FROM {$p}cnm_practice_events WHERE student_id={$studentId} AND question_id={$qid[4]} AND event_type='solution_viewed'") === 1, 'Q5 solution event records that no attempt preceded it');
$nh = $rev($qid[4], 'hint', 'h_q5', true); ok($nh->get_status() === 404, 'Question without an authored hint returns 404 no_hint');

echo "\n--- Section 5b: Reload / resume ---\n";
$st = $ctl->state(rq('GET', '/practice/state', ['lesson_id' => $lessonId]))->get_data();
ok($st['attempt_number'] === 1 && $st['engagement'][$qid[1]]['hint_viewed'] === true && $st['engagement'][$qid[2]]['solution_viewed'] === true, 'State after reload restores hint/solution engagement');
ok($st['revealed'][$qid[1]]['hint'] === 'HINT-Q2: vertical motion only' && $st['revealed'][$qid[2]]['solution'] === 'SOLUTION-Q3: H = u^2 sin^2(a)/2g', 'State after reload re-serves only what the student already revealed');
ok(!isset($st['revealed'][$qid[0]]) && !isset($st['revealed'][$qid[3]]), 'Questions never revealed expose nothing after reload');
ok(strpos(wp_json_encode($st), 'SOLUTION-Q1') === false && strpos(wp_json_encode($st), 'HINT-Q4') === false, 'Unrevealed hint/solution text is absent from state');
$resumed = $chkRepo->getStudentCheckpointPayload($checkpointId, $studentId);
ok(($resumed['active_attempt']['saved_answers'][(string) $qid[3]] ?? '') === 'A', 'Recorded answers were saved so the attempt resumes');

// ---------------------------------------------------------------- Section 6
echo "\n--- Section 6: Submit, evidence summary, mistake capture, reassessment ---\n";
$answers = [(string) $qid[0] => 'B', (string) $qid[1] => 'C', (string) $qid[2] => 'A', (string) $qid[3] => 'A', (string) $qid[4] => 'A'];
$submitReq = fn() => rq('POST', '/courses/checkpoints/' . $checkpointId . '/submit', ['id' => $checkpointId, 'action_id' => 'sub_rl_1', 'answers' => $answers, 'attempt_number' => 1]);
$sub = $ctl->submitCheckpoint($submitReq());
$sd = $sub->get_data();
ok($sub->get_status() === 200 && !empty($sd['success']), 'Practice set submitted and marked on the server');
$sum = $sd['practice']['summary'] ?? [];
$qm = []; foreach ($sum['questions'] ?? [] as $x) { $qm[$x['question_id']] = $x; }
ok($qm[$qid[0]]['mode'] === 'independent' && $qm[$qid[0]]['is_correct'] && $qm[$qid[0]]['counts_as_independent_solve'], 'Q1: independent + correct counts as independently solved');
ok($qm[$qid[1]]['mode'] === 'assisted' && $qm[$qid[1]]['is_correct'] && !$qm[$qid[1]]['counts_as_independent_solve'], 'Q2: hint then correct is ASSISTED, not independent');
ok($qm[$qid[2]]['mode'] === 'solution_viewed' && $qm[$qid[2]]['is_correct'] && !$qm[$qid[2]]['counts_as_independent_solve'], 'Q3: viewing the solution then answering correctly is NOT an independent solve');
ok($qm[$qid[3]]['mode'] === 'independent' && !$qm[$qid[3]]['is_correct'], 'Q4: independent but incorrect');
ok($qm[$qid[4]]['mode'] === 'solution_viewed' && !$qm[$qid[4]]['counts_as_independent_solve'], 'Q5: skipped attempt + solution viewed is not independent');
ok($sum['independently_solved'] === 1 && $sum['counts']['assisted_correct'] === 1 && $sum['counts']['solution_viewed_correct'] === 1 && $sum['counts']['independent_incorrect'] === 1 && $sum['counts']['solution_viewed_incorrect'] === 1, 'Summary reports independent / assisted / solution-viewed separately (1 independently solved of 5)');
ok((int) $sd['correct_count'] === 3 && (int) $sd['incorrect_count'] === 2, 'Server marking is unchanged: 3 correct, 2 incorrect');

$cap = $sd['practice']['capture'];
ok($cap['missed'] === 2 && $cap['newly_added'] === 2 && $cap['failed'] === 0 && count($cap['reassessments']) === 2, 'Both mistakes captured to Revision with a reassessment each');
$revCount = fn() => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_items WHERE student_id={$studentId} AND item_uid LIKE 'rq_chk_{$studentId}_{$checkpointId}_q%'");
$raCount = fn() => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_practice_reassessments WHERE student_id={$studentId} AND checkpoint_id={$checkpointId}");
ok($revCount() === 2 && $raCount() === 2, 'Database holds exactly 2 revision items and 2 reassessments');
$dueRows = $wpdb->get_col("SELECT due_date FROM {$p}cnm_practice_reassessments WHERE student_id={$studentId}");
ok(count(array_filter($dueRows, fn($d) => $d > wp_date('Y-m-d'))) === 2, 'Reassessments are scheduled for a later date');

// Replay of the committed submit (lost response retry)
$replay = $ctl->submitCheckpoint($submitReq())->get_data();
ok(!empty($replay['idempotent_replay']) && $replay['practice']['capture']['newly_added'] === 0 && $replay['practice']['capture']['already_in_revision'] === 2, 'Replayed submit is idempotent and adds nothing');
ok($revCount() === 2 && $raCount() === 2, 'Still exactly 2 revision items and 2 reassessments after replay');
ok((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_checkpoint_attempts WHERE student_id={$studentId} AND checkpoint_id={$checkpointId}") === 1, 'Retry did not create a duplicate attempt');
ok($replay['practice']['summary']['independently_solved'] === 1, 'Evidence summary is stable across replay');

// Changed payload under same action id conflicts (already covered by checkpoint service, verified for REINFORCE)
$conflict = $ctl->submitCheckpoint(rq('POST', '/courses/checkpoints/' . $checkpointId . '/submit', ['id' => $checkpointId, 'action_id' => 'sub_rl_1', 'answers' => [(string) $qid[0] => 'A'], 'attempt_number' => 1]));
ok($conflict->get_status() === 409, 'Same action id with changed answers conflicts (409)');

echo "\n--- Section 6b: Failed-capture recovery ---\n";
$wpdb->delete("{$p}cnm_practice_reassessments", ['student_id' => $studentId]);
$stPending = $ctl->state(rq('GET', '/practice/state', ['lesson_id' => $lessonId]))->get_data();
ok($stPending['completed'] === true && $stPending['capture_pending'] === 2, 'Page state reports 2 missed questions still awaiting capture');
$heal = $ctl->capture(rq('POST', '/practice/capture', ['checkpoint_id' => $checkpointId, 'attempt_number' => 1]))->get_data();
ok(!empty($heal['success']) && $heal['practice']['capture']['already_in_revision'] === 2 && $raCount() === 2 && $revCount() === 2, 'Capture retry heals reassessments without duplicating revision items');
$heal2 = $ctl->capture(rq('POST', '/practice/capture', ['checkpoint_id' => $checkpointId, 'attempt_number' => 1]))->get_data();
ok($raCount() === 2 && $revCount() === 2, 'Second capture retry is a no-op');
wp_set_current_user($otherId);
ok($ctl->capture(rq('POST', '/practice/capture', ['student_id' => $studentId, 'checkpoint_id' => $checkpointId, 'attempt_number' => 1]))->get_status() === 403, 'Another student cannot trigger capture for this student (403)');
wp_set_current_user($studentId);

echo "\n--- Section 6c: Explicit retake does not duplicate mistakes ---\n";
$retake = $ctl->retakeCheckpoint(rq('POST', '/courses/checkpoints/' . $checkpointId . '/retake', ['id' => $checkpointId, 'action_id' => 'retake_rl']));
ok($retake->get_status() === 200 && (int) $retake->get_data()['attempt']['attempt_number'] === 2, 'Explicit retake allocated attempt #2');
$ctl->recordAnswer(rq('POST', '/practice/answer', ['checkpoint_id' => $checkpointId, 'question_id' => $qid[3], 'choice_id' => 'A', 'action_id' => 'a2_q4', 'attempt_number' => 2]));
$sub2 = $ctl->submitCheckpoint(rq('POST', '/courses/checkpoints/' . $checkpointId . '/submit', ['id' => $checkpointId, 'action_id' => 'sub_rl_2', 'answers' => [(string) $qid[0] => 'B', (string) $qid[1] => 'C', (string) $qid[2] => 'A', (string) $qid[3] => 'A', (string) $qid[4] => 'B'], 'attempt_number' => 2]))->get_data();
ok($sub2['practice']['summary']['independently_solved'] === 4 && $sub2['practice']['capture']['missed'] === 1, 'Attempt #2: Q1,Q2,Q3,Q5 independent correct (4); Q4 missed again');
ok($sub2['practice']['capture']['already_in_revision'] === 1 && $sub2['practice']['capture']['newly_added'] === 0, 'Re-missing Q4 reuses the existing revision item');
ok($revCount() === 2 && $raCount() === 2, 'Still exactly 2 revision items and 2 reassessments after the retake');
ok($sub2['practice']['summary']['counts']['assisted_correct'] === 0, 'Engagement is scoped per attempt: attempt #2 starts clean (no inherited hints)');

// ---------------------------------------------------------------- Section 7
echo "\n--- Section 7: Reassessment ---\n";
$list = $ctl->reassessments(rq('GET', '/practice/reassessments', ['lesson_id' => $lessonId]))->get_data()['reassessments'];
ok(count($list) === 2 && $list[0]['status'] === 'pending' && $list[0]['is_due'] === false, 'Two pending, not-yet-due reassessments listed');
ok(empty(leaks($list, ['correct_choice_id', 'explanation', 'hint', 'question_snapshot'])), 'Reassessment list exposes no key or explanation');
$raId = (int) $list[0]['id']; $raQ = (int) $list[0]['question_id'];
$early = $ctl->reassess(rq('POST', '/practice/reassess', ['reassessment_id' => $raId, 'choice_id' => 'A', 'action_id' => 'ra_early']));
ok($early->get_status() === 409, 'Reassessment before its due date is refused (409)');
$wpdb->query("UPDATE {$p}cnm_practice_reassessments SET due_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE student_id = {$studentId}");
$correctChoice = ['' . $qid[3] => 'D', '' . $qid[4] => 'B'][(string) $raQ];
$wrongChoice = $correctChoice === 'A' ? 'B' : 'A';
wp_set_current_user($otherId);
ok($ctl->reassess(rq('POST', '/practice/reassess', ['reassessment_id' => $raId, 'choice_id' => $correctChoice, 'action_id' => 'ra_steal']))->get_status() === 404, "Another student cannot answer this student's reassessment (404, indistinguishable)");
wp_set_current_user($unentId);
ok($ctl->reassess(rq('POST', '/practice/reassess', ['reassessment_id' => $raId, 'choice_id' => $correctChoice, 'action_id' => 'ra_unent']))->get_status() === 404, 'Unentitled student cannot answer it either (404)');
wp_set_current_user($studentId);
$wrong = $ctl->reassess(rq('POST', '/practice/reassess', ['reassessment_id' => $raId, 'choice_id' => $wrongChoice, 'action_id' => 'ra_1']))->get_data();
ok(!empty($wrong['success']) && $wrong['is_correct'] === false && $wrong['status'] === 'failed' && $wrong['mode'] === 'independent' && !empty($wrong['explanation']), 'Wrong reassessment answer: marked on server, status failed, explanation revealed only after answering');
$wrongReplay = $ctl->reassess(rq('POST', '/practice/reassess', ['reassessment_id' => $raId, 'choice_id' => $wrongChoice, 'action_id' => 'ra_1']))->get_data();
ok($wrongReplay['idempotent_replay'] === true && (int) $wrongReplay['attempt_count'] === 1, 'Replay of the same reassessment answer is idempotent (attempt_count stays 1)');
$rc = $ctl->reassess(rq('POST', '/practice/reassess', ['reassessment_id' => $raId, 'choice_id' => $correctChoice, 'action_id' => 'ra_1']));
ok($rc->get_status() === 409, 'Reusing an action id for a different answer conflicts (409)');
$right = $ctl->reassess(rq('POST', '/practice/reassess', ['reassessment_id' => $raId, 'choice_id' => $correctChoice, 'action_id' => 'ra_2']))->get_data();
ok($right['is_correct'] === true && $right['status'] === 'passed' && (int) $right['attempt_count'] === 2, 'Correct independent reassessment passes (attempt 2)');
$again = $ctl->reassess(rq('POST', '/practice/reassess', ['reassessment_id' => $raId, 'choice_id' => $wrongChoice, 'action_id' => 'ra_3']));
ok($again->get_status() === 409, 'A passed reassessment is final (409)');
ok((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_practice_reassessment_attempts WHERE student_id={$studentId} AND reassessment_id={$raId}") === 2, 'Exactly two recorded reassessment answers (no duplicates from replays)');
$final = $ctl->reassessments(rq('GET', '/practice/reassessments', ['lesson_id' => $lessonId]))->get_data()['reassessments'];
$statuses = array_column($final, 'status', 'id');
ok($statuses[$raId] === 'passed' && count(array_filter($statuses, fn($s) => $s === 'pending')) === 1, 'List shows one passed and one pending reassessment');

echo "\n--- Section 8: Course access revoked mid-journey ---\n";
$wpdb->update("{$p}cnm_entitlements", ['status' => 'revoked'], ['student_id' => $studentId, 'product_code' => 'reinforce']);
if (method_exists($entRepo, 'clearCache')) { $entRepo->clearCache(); }
$ref = new ReflectionProperty(\CNM\Dashboard\Database\EntitlementRepository::class, 'cache'); $ref->setAccessible(true); $ref->setValue(null, []);
$other = array_values(array_filter($final, fn($x) => $x['status'] === 'pending'))[0];
$blocked = $ctl->reassess(rq('POST', '/practice/reassess', ['reassessment_id' => (int) $other['id'], 'choice_id' => 'A', 'action_id' => 'ra_revoked']));
ok($blocked->get_status() === 403, 'Revoked entitlement blocks reassessment (403)');
$blockedAns = $ctl->recordAnswer(rq('POST', '/practice/answer', ['checkpoint_id' => $checkpointId, 'question_id' => $qid[0], 'choice_id' => 'B', 'action_id' => 'a_revoked']));
ok($blockedAns->get_status() === 403, 'Revoked entitlement blocks practice evidence (403)');

echo "\n--- Section 9: Teardown and invariants ---\n";
foreach (['cnm_practice_reassessment_attempts', 'cnm_practice_reassessments', 'cnm_practice_events', 'cnm_review_items', 'cnm_review_history', 'cnm_checkpoint_attempts', 'cnm_outbox_events', 'cnm_learning_ledger', 'cnm_entitlements'] as $t) {
    foreach ([$studentId, $otherId, $unentId, $reconOnlyId] as $uid) { $wpdb->delete("{$p}{$t}", ['student_id' => $uid]); }
}
foreach ([$checkpointId, (int) $conceptChk['id']] as $cid) {
    $wpdb->delete("{$p}cnm_checkpoint_questions", ['checkpoint_id' => $cid]);
    $wpdb->delete("{$p}cnm_checkpoints", ['id' => $cid]);
}
$courseRepo->deleteCourse($pCourse); $courseRepo->deleteCourse($conceptCourse);
$wpdb->delete("{$p}cnm_parent_student_mappings", ['parent_id' => $parentId]);
foreach ([$adminId, $studentId, $otherId, $unentId, $reconOnlyId, $parentId] as $uid) { wp_delete_user($uid); }
$s96b = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
ok($s96b && (float) $s96b['score_obtained'] === 175.00, 'Invariant: Student 96 score row 167 = 175.00');
ok((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96") === 17, 'Invariant: Student 96 still has 17 tool states');
$s95b = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
ok($s95b && $s95b['updated_at'] === $s95['updated_at'], 'Invariant: Student 95 row 24 unmodified');
ok((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336,337)") === 2, 'Invariant: founder review history 336/337 intact');

echo "\n====================================================================\n";
echo "  REINFORCE ACADEMIC LOOP BACKEND TEST: {$pass} PASSED, {$fail} FAILED\n";
echo "====================================================================\n";
exit($fail > 0 ? 1 : 0);
