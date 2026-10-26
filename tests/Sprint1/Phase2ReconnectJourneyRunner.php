<?php
declare(strict_types=1);

/**
 * Sprint 1 / Phase 2: RECONNECT playback-coverage backend runner (server-side checks).
 *
 * Uses a disposable "[TEST FIXTURE]" course whose lesson plays a 20 s labelled test clip
 * (metadata 20 s). Founder course 292 / lesson 436 / checkpoint 99 are fingerprinted and
 * must be byte-identical after the run.
 *
 * Sections
 *  1. Pre-test invariants + founder-content fingerprint
 *  2. Disposable fixture
 *  3. Access boundaries (repository + REST controller)
 *  4. Coverage model, deterministic clock (positive checks)
 *  5. Coverage model, deterministic clock (NEGATIVE / API-tampering checks)
 *  6. Completion eligibility uses persisted coverage only
 *  7. REST heartbeat path with the real clock
 *  8. Expired access (existing EntitlementRepository expiry) + expired media token
 *  9. Checkpoint retry safety (existing CheckpointRepository idempotency)
 * 10. Private-note ownership (REST)
 * 11. Teardown, remnant check, invariants, founder fingerprint
 *
 * Exit code: 0 only if every assertion passed.
 */

define('WP_USE_THEMES', false);
require_once dirname(dirname(__DIR__)) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once __DIR__ . '/support/Phase2PlaybackFixture.php';

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\LectureProgressRepository;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Contracts\MediaProviderInterface;

echo "====================================================================" . PHP_EOL;
echo "  PHASE 2 RECONNECT - PLAYBACK COVERAGE BACKEND RUNNER              " . PHP_EOL;
echo "====================================================================" . PHP_EOL;

global $wpdb;
$GLOBALS['p2_total'] = 0;
$GLOBALS['p2_pass'] = 0;
$GLOBALS['p2_fail'] = 0;

function check(bool $cond, string $title, string $details = ''): void {
    $GLOBALS['p2_total']++;
    $n = $GLOBALS['p2_total'];
    if ($cond) {
        $GLOBALS['p2_pass']++;
        echo "  [PASS #{$n}] {$title}" . PHP_EOL;
    } else {
        $GLOBALS['p2_fail']++;
        echo "X [FAIL #{$n}] {$title}" . ($details !== '' ? " | {$details}" : '') . PHP_EOL;
    }
}

function section(string $t): void {
    echo PHP_EOL . "--- {$t} ---" . PHP_EOL;
}

function rest(string $method, string $route, array $params, int $asUser): WP_REST_Response {
    wp_set_current_user($asUser);
    $req = new WP_REST_Request($method, '/cnm-dashboard/v1' . $route);
    if ($method === 'GET') {
        $req->set_query_params($params);
    } else {
        $req->set_header('content-type', 'application/json');
        $req->set_body(json_encode($params));
    }
    $res = rest_do_request($req);
    return $res instanceof WP_REST_Response ? $res : rest_ensure_response($res);
}

function approx(float $a, float $b, float $tol = 0.01): bool {
    return abs($a - $b) <= $tol;
}

$fixture = new Phase2PlaybackFixture();
$torn = false;
$teardown = function () use (&$torn, $fixture, &$founderBefore) {
    if ($torn) { return; }
    $torn = true;
    global $wpdb;
    section('Section 11: Teardown, remnants, invariants, founder fingerprint');
    $progressRepo = cnm_app(LectureProgressRepository::class);
    $progressRepo->setClockForTesting(null);
    $deleted = $fixture->cleanup();
    echo "  [INFO] Deleted disposable rows: " . json_encode($deleted) . PHP_EOL;
    $rem = $fixture->remnants();
    check(array_sum($rem) === 0, 'No fixture course/lesson/progress/checkpoint/user remains', json_encode($rem));
    $row = $wpdb->get_row("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167 AND student_id = 96");
    check($row && (float) $row->score_obtained === 175.00, 'Student 96 score row 167 remains 175.00');
    check((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96") === 17, 'Student 96 still has 17 tool-state rows');
    check(phase2_founder_fingerprint() === $founderBefore, 'Founder course 292 / lesson 436 / checkpoint 99 rows unchanged (sha256 fingerprint)');
    echo PHP_EOL . "====================================================================" . PHP_EOL;
    echo "  TOTAL: {$GLOBALS['p2_total']}  PASSED: {$GLOBALS['p2_pass']}  FAILED: {$GLOBALS['p2_fail']}" . PHP_EOL;
    echo "====================================================================" . PHP_EOL;
};
register_shutdown_function(function () use ($teardown) {
    $teardown();
    exit($GLOBALS['p2_fail'] > 0 ? 1 : 0);
});

try {
    // -------------------------------------------------------------------------
    section('Section 1: Pre-test invariants + founder fingerprint');
    $row = $wpdb->get_row("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167 AND student_id = 96");
    check($row && (float) $row->score_obtained === 175.00, 'Student 96 score row 167 is 175.00 before test');
    check((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96") === 17, 'Student 96 has 17 tool-state rows before test');
    $founderBefore = phase2_founder_fingerprint();
    echo "  [INFO] Founder content fingerprint: {$founderBefore}" . PHP_EOL;

    // -------------------------------------------------------------------------
    section('Section 2: Disposable fixture');
    $A = $fixture->createStudent('alpha');
    $B = $fixture->createStudent('bravo');
    $U = $fixture->createStudent('unentitled', null);
    $nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $E = $fixture->createStudent('expiring', [
        'is_unlimited' => false,
        'starts_at'    => $nowUtc->modify('-1 hour'),
        'expires_at'   => $nowUtc->modify('+1 hour'),
    ]);
    $fixture->createCourseTree();
    $L = $fixture->lessonId;
    echo "  [INFO] Students A={$A} B={$B} U={$U} E={$E}; course={$fixture->courseId} lesson={$L} checkpoint={$fixture->checkpointId}" . PHP_EOL;
    $courseRepo = cnm_app(CourseRepository::class);
    $lessonRow = $courseRepo->getLessonById($L);
    check(is_file($fixture->clipPath()) && filesize($fixture->clipPath()) > 100000, 'Labelled test clip exists in protected_fixtures (' . basename($fixture->clipPath()) . ', ' . @filesize($fixture->clipPath()) . ' bytes)');
    check((int) $lessonRow->duration_seconds === Phase2PlaybackFixture::CLIP_DURATION_SECONDS, 'Lesson metadata duration is 20 s (clip measured at 20.003 s by GeneratePlaybackTestClip.js; browser runner re-measures)');
    check($lessonRow->media_reference === Phase2PlaybackFixture::CLIP_FILE, 'Lesson plays the test clip, not founder media');
    check(str_starts_with($lessonRow->title, '[TEST FIXTURE]'), 'Fixture lesson is labelled [TEST FIXTURE]');

    // -------------------------------------------------------------------------
    section('Section 3: Access boundaries');
    $ids = array_map(fn($c) => (int) (is_array($c) ? $c['id'] : $c->id), $courseRepo->getAccessibleCourses($A));
    check(in_array($fixture->courseId, $ids, true), 'Entitled student sees the published fixture course');
    $idsU = array_map(fn($c) => (int) (is_array($c) ? $c['id'] : $c->id), $courseRepo->getAccessibleCourses($U));
    check(!in_array($fixture->courseId, $idsU, true), 'Unentitled student does not see the fixture course');
    check($courseRepo->getCourseForStudent($fixture->courseId, $U) === null, 'Unentitled student is denied the outline');
    check($courseRepo->getLessonForStudent($L, $U) === null, 'Unentitled student is denied the lesson');
    $r = rest('POST', "/courses/lessons/{$L}/progress", ['position_seconds' => 3, 'telemetry' => ['event' => 'playback']], $U);
    check($r->get_status() === 403, 'REST heartbeat from unentitled student returns 403', 'status ' . $r->get_status());
    $r = rest('POST', "/courses/lessons/{$L}/progress", ['position_seconds' => 3, 'student_id' => $A, 'telemetry' => ['event' => 'playback']], $B);
    check($r->get_status() === 403, 'REST heartbeat written for another student returns 403', 'status ' . $r->get_status());

    // -------------------------------------------------------------------------
    section('Section 4: Coverage model with deterministic clock (positive checks)');
    $repo = cnm_app(LectureProgressRepository::class);
    $t = 1700000000000;
    $repo->setClockForTesting(function () use (&$t) { return $t; });
    $sess = 'sessA_' . $fixture->suffix;
    $seq = 0;
    $hb = function (float $pos, string $event, array $extra = []) use ($repo, $A, $L, $sess, &$seq) {
        $seq++;
        return $repo->recordHeartbeat($A, $L, $pos, 20, array_merge(['event' => $event, 'session_id' => $sess, 'seq' => $seq], $extra));
    };

    $p = $hb(0, 'play');
    check($p['coverage']['rejected_reason'] === 'play_anchor' && approx($p['watched_seconds'], 0), 'Play start only anchors; no coverage credited');
    $t += 4000; $p = $hb(4, 'playback');
    check($p['coverage']['credited_segment'] === [0.0, 4.0] && approx($p['watched_seconds'], 4), 'Ordinary playback 0->4 s over 4 s credits [0,4]');
    $t += 4000; $p = $hb(8, 'playback');
    check(approx($p['watched_seconds'], 8), 'Continued playback accumulates to 8 s', json_encode($p['watched_intervals']));
    $t += 100; $p = $hb(8, 'pause');
    check(approx($p['watched_seconds'], 8) && $p['coverage']['rejected_reason'] === 'no_forward_progress', 'Pause at same position adds nothing');
    $t += 60000; $p = $hb(8, 'play');
    $t += 4000; $p = $hb(12, 'playback');
    check(approx($p['watched_seconds'], 12), 'After 60 s paused, 4 s more playback gives 12 s (paused time excluded)', 'watched ' . $p['watched_seconds']);
    $t += 100; $p = $hb(15, 'seek');
    check($p['coverage']['rejected_reason'] === 'seek_anchor' && approx($p['watched_seconds'], 12), 'Seek forward to 15 s credits nothing');
    $t += 2000; $p = $hb(17, 'playback');
    check(approx($p['watched_seconds'], 14) && $p['watched_intervals'] === [[0.0, 12.0], [15.0, 17.0]], 'Seek to 15 s + 2 s playback credits only [15,17]: 14 s watched, not 17 s', json_encode($p['watched_intervals']));
    check((int) $p['last_position_seconds'] === 17 && (int) $p['furthest_position_seconds'] === 17, 'Resume position (17) is tracked separately from coverage (14 s)');
    $t += 100; $hb(2, 'seek');
    $t += 4000; $p = $hb(6, 'playback');
    check(approx($p['watched_seconds'], 14) && $p['coverage']['credited_segment'] === [2.0, 6.0], 'Replaying 2->6 s is accepted but not double-counted (still 14 s)', 'watched ' . $p['watched_seconds']);
    check((int) $repo->getProgress($A, $L)->last_position_seconds === 6, 'Persisted resume position is the last reported position (6 s)');

    // -------------------------------------------------------------------------
    section('Section 5: NEGATIVE / API-tampering checks (direct repository calls, not UI behaviour)');
    $t += 100; $p = $hb(20, 'playback');
    check($p['coverage']['rejected_reason'] === 'advance_exceeds_elapsed_time' && approx($p['watched_seconds'], 14), 'NEGATIVE: "playback" claiming 6->20 s within 0.1 s is rejected (is_seeking:false is not proof of playback)');
    $t += 100; $hb(6, 'seek');
    $t += 2000; $p = $hb(14, 'playback', ['playback_rate' => 16]);
    check($p['coverage']['rejected_reason'] === 'advance_exceeds_elapsed_time' && approx($p['watched_seconds'], 14), 'NEGATIVE: claimed playback_rate 16 is capped at 2x; 8 s advance in 2 s rejected');
    $before = $repo->getProgress($A, $L);
    $p = $repo->recordHeartbeat($A, $L, 19, 20, ['event' => 'playback', 'session_id' => $sess, 'seq' => 1]);
    $after = $repo->getProgress($A, $L);
    check(!empty($p['coverage']['stale']) && $after->watched_seconds === $before->watched_seconds && (int) $after->last_position_seconds === (int) $before->last_position_seconds, 'NEGATIVE: replayed/out-of-order sequence number changes nothing');
    $t += 4000; $repo->recordHeartbeat($A, $L, 6, 20, ['event' => 'playback', 'is_seeking' => false]);
    $t += 4000; $p = $repo->recordHeartbeat($A, $L, 10, 20, ['event' => 'playback', 'is_seeking' => false]);
    check($p['coverage']['rejected_reason'] === 'missing_session' && approx($p['watched_seconds'], 14), 'NEGATIVE: legacy {event:playback,is_seeking:false} without a session earns no coverage');
    $p = $repo->recordHeartbeat($A, $L, 12, 20, ['event' => 'playback', 'session_id' => 'other_session_x1', 'seq' => 99]);
    check($p['coverage']['rejected_reason'] === 'new_session_anchor' && approx($p['watched_seconds'], 14), 'NEGATIVE: first heartbeat of a different session only anchors');

    // Missing, invalid and non-increasing sequence numbers
    $pNoSeq = $repo->recordHeartbeat($A, $L, 7, 20, ['event' => 'playback', 'session_id' => $sess]);
    check($pNoSeq['coverage']['rejected_reason'] === 'invalid_or_missing_sequence' && approx($pNoSeq['watched_seconds'], 14), 'NEGATIVE: missing sequence number earns no credit');
    $pBadSeq = $repo->recordHeartbeat($A, $L, 7, 20, ['event' => 'playback', 'session_id' => $sess, 'seq' => 'invalid_str']);
    check($pBadSeq['coverage']['rejected_reason'] === 'invalid_or_missing_sequence' && approx($pBadSeq['watched_seconds'], 14), 'NEGATIVE: non-integer sequence earns no credit');
    $pZeroSeq = $repo->recordHeartbeat($A, $L, 7, 20, ['event' => 'playback', 'session_id' => $sess, 'seq' => 0]);
    check($pZeroSeq['coverage']['rejected_reason'] === 'invalid_or_missing_sequence' && approx($pZeroSeq['watched_seconds'], 14), 'NEGATIVE: non-positive sequence earns no credit');

    // Rapid small increments attack
    $rapidSess = 'rapid_' . $fixture->suffix;
    $t += 100; $repo->recordHeartbeat($A, $L, 6, 20, ['event' => 'play', 'session_id' => $rapidSess, 'seq' => 1]);
    $rapidRejected = false;
    $rapidPos = 6.0;
    for ($i = 2; $i <= 6; $i++) {
        $t += 100; // 0.1s elapsed per request
        $rapidPos += 0.8; // claims 0.8s advancement in 0.1s
        $rHb = $repo->recordHeartbeat($A, $L, $rapidPos, 20, ['event' => 'playback', 'session_id' => $rapidSess, 'seq' => $i]);
        if (($rHb['coverage']['rejected_reason'] ?? '') === 'advance_exceeds_elapsed_time') {
            $rapidRejected = true;
        }
    }
    check($rapidRejected, 'NEGATIVE: rapid small increments are rejected once tolerance budget is exhausted');

    // Repeated session reset attempts
    $resetBlocked = true;
    $watchedBeforeReset = (float) $repo->getProgress($A, $L)->watched_seconds;
    for ($k = 1; $k <= 4; $k++) {
        $cycleSess = "cycle_{$k}_" . $fixture->suffix;
        $t += 50;
        $repo->recordHeartbeat($A, $L, 6, 20, ['event' => 'play', 'session_id' => $cycleSess, 'seq' => 1]);
        $t += 50; // 0.05s elapsed
        $resHb = $repo->recordHeartbeat($A, $L, 7.5, 20, ['event' => 'playback', 'session_id' => $cycleSess, 'seq' => 2]);
        if (($resHb['coverage']['rejected_reason'] ?? '') !== 'advance_exceeds_elapsed_time') {
            $resetBlocked = false;
        }
    }
    $watchedAfterReset = (float) $repo->getProgress($A, $L)->watched_seconds;
    check($resetBlocked && approx($watchedAfterReset, $watchedBeforeReset), 'NEGATIVE: repeated session resets cannot bypass elapsed-time budget to gain coverage');

    // Sustained sequence attempting 2.5x rate over 9 steps (rate 2.5x > MAX_RATE 2.0x)
    $S = $fixture->createStudent('sustained');
    $sustainedSess = 'sustained_' . $fixture->suffix;
    $t += 1000;
    $repo->recordHeartbeat($S, $L, 0, 20, ['event' => 'play', 'session_id' => $sustainedSess, 'seq' => 1]);
    $sustainedPos = 0.0;
    $sustainedRejectedCount = 0;
    for ($step = 2; $step <= 9; $step++) {
        $t += 1000; // 1.0s elapsed per step
        $sustainedPos += 2.5; // claiming 2.5s advance in 1.0s
        $sHb = $repo->recordHeartbeat($S, $L, min(20.0, $sustainedPos), 20, [
            'event' => 'playback',
            'session_id' => $sustainedSess,
            'seq' => $step,
            'playback_rate' => 2.0
        ]);
        if (($sHb['coverage']['rejected_reason'] ?? '') === 'advance_exceeds_elapsed_time') {
            $sustainedRejectedCount++;
        }
    }
    check($sustainedRejectedCount >= 5, 'NEGATIVE: sustained sequence attempting rate > 2.0x is rejected once jitter budget is exhausted (' . $sustainedRejectedCount . '/8 rejected)');

    // -------------------------------------------------------------------------
    section('Section 6: Completion eligibility uses persisted coverage only');
    $c = $repo->recordCompletion($A, $L, 'comp_' . $fixture->suffix . '_early', 20, 20, ['event' => 'ended']);
    check(empty($c['success']) && $c['error'] === 'threshold_not_met' && approx((float) $c['progress_percent'], 70.0), 'Completion with client position 20/20 is refused at 70% persisted coverage', json_encode($c));
    check((int) $repo->getProgress($A, $L)->is_completed === 0, 'Lesson remains incomplete after refused completion');
    $sess2 = 'sessA2_' . $fixture->suffix;
    $t += 1000; $repo->recordHeartbeat($A, $L, 12, 20, ['event' => 'play', 'session_id' => $sess2, 'seq' => 1]);
    $t += 3000; $p = $repo->recordHeartbeat($A, $L, 15, 20, ['event' => 'pause', 'session_id' => $sess2, 'seq' => 2]);
    check(approx($p['watched_seconds'], 17) && $p['watched_intervals'] === [[0.0, 17.0]] && approx($p['progress_percent'], 85.0), 'New session (reload) playback 12->15 s fills the gap: [0,17] = 17 s = 85%', json_encode($p['watched_intervals']));
    $actionId = 'comp_' . $fixture->suffix . '_ok';
    $c = $repo->recordCompletion($A, $L, $actionId, 15, 20, []);
    check(!empty($c['success']) && empty($c['idempotent']) && approx((float) $c['progress_percent'], 85.0), 'Completion succeeds at 85% validated coverage');
    $c2 = $repo->recordCompletion($A, $L, $actionId, 15, 20, []);
    check(!empty($c2['success']) && !empty($c2['idempotent']), 'Replayed completion is idempotent');
    $ledgerCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d AND event_type = 'LECTURE_COMPLETED'", $A));
    check($ledgerCount === 1, 'Exactly one LECTURE_COMPLETED ledger event', "count {$ledgerCount}");
    $t += 100; $hb(3, 'seek');
    $p = $repo->getProgress($A, $L);
    check((int) $p->is_completed === 1 && approx((float) $p->progress_percent, 85.0), 'Later heartbeats keep completion and do not reduce progress');

    // Migrated incomplete 90%-legacy / 0%-validated fixture case
    $M_id = $fixture->createStudent('legacy90');
    $wpdb->insert($wpdb->prefix . 'cnm_lecture_progress', [
        'student_id'                => $M_id,
        'course_id'                 => $fixture->courseId,
        'lesson_id'                 => $L,
        'last_position_seconds'     => 18,
        'furthest_position_seconds' => 18,
        'duration_seconds'          => 20,
        'progress_percent'          => 90.00,
        'legacy_progress_percent'   => 90.00,
        'completion_origin'         => null,
        'is_completed'              => 0,
        'completed_at'              => null,
        'completion_action_id'      => null,
        'play_count'                => 1,
        'last_played_at'            => '2026-10-20 10:00:00',
        'client_telemetry'          => null,
        'watched_intervals'         => null,
        'watched_seconds'           => 0.00,
        'created_at'                => '2026-10-20 10:00:00',
        'updated_at'                => '2026-10-20 10:00:00',
    ]);
    $cRepo = cnm_app(\CNM\Dashboard\Database\CourseRepository::class);
    $mLesson = $cRepo->getLessonForStudent($L, $M_id);
    check($mLesson !== null, 'Entitled student M can access migrated lesson');
    check(approx((float) ($mLesson['progress']['coverage_percent'] ?? 0.0), 0.00), 'Migrated incomplete lesson has coverage_percent = 0.00%');
    check(approx((float) ($mLesson['progress']['legacy_progress_percent'] ?? 0.0), 90.00), 'Migrated incomplete lesson preserves legacy_progress_percent = 90.00%');
    check(($mLesson['progress']['provenance'] ?? '') === 'legacy_unvalidated', 'Migrated incomplete lesson has provenance = legacy_unvalidated');
    check(empty($mLesson['progress']['is_completed']), 'Migrated incomplete lesson is not completed');

    // Attempting completion on migrated incomplete 90%-legacy / 0%-validated lesson MUST fail
    $mComp = $repo->recordCompletion($M_id, $L, 'comp_m_migrated_legacy_fail', 18, 20, []);
    check($mComp['success'] === false && $mComp['error'] === 'threshold_not_met', 'Completion refused for 90%-legacy / 0%-validated lesson');
    $mRowAfter = $repo->getProgress($M_id, $L);
    check((int) $mRowAfter->is_completed === 0, 'Lesson remains incomplete in database after refused completion');

    // Verification 1 & 2: Migrated incomplete student's original historical percentage remains unchanged as validated coverage grows
    $t += 1000;
    $repo->recordHeartbeat($M_id, $L, 0, 20, ['event' => 'play', 'session_id' => 'sess_m_' . $fixture->suffix, 'seq' => 1]);
    $t += 3000;
    $pM = $repo->recordHeartbeat($M_id, $L, 3, 20, ['event' => 'playback', 'session_id' => 'sess_m_' . $fixture->suffix, 'seq' => 2]);
    check(approx((float) $pM['legacy_progress_percent'], 90.00), 'Migrated student M: legacy_progress_percent remains 90.00% as validated coverage grows');
    check(approx((float) $pM['coverage_percent'], 15.00), 'Migrated student M: coverage_percent grows to 15.00%');
    check($pM['provenance'] === 'migrated_validated', 'Migrated student M: provenance is now migrated_validated');

    // Verification 3: Historical progress remains separately identifiable after reload
    $mLessonReload = $cRepo->getLessonForStudent($L, $M_id);
    check(approx((float) $mLessonReload['progress']['legacy_progress_percent'], 90.00), 'Reload: legacy_progress_percent preserved at 90.00%');
    check(approx((float) $mLessonReload['progress']['coverage_percent'], 15.00), 'Reload: coverage_percent preserved at 15.00%');
    check($mLessonReload['progress']['provenance'] === 'migrated_validated', 'Reload: provenance remains migrated_validated');

    // Verification 4: Completion eligibility continues using validated coverage only
    $mCompStillRefused = $repo->recordCompletion($M_id, $L, 'comp_m_migrated_still_fail', 18, 20, []);
    check($mCompStillRefused['success'] === false && $mCompStillRefused['error'] === 'threshold_not_met', 'Completion still refused when validated coverage (15%) is below threshold');

    // Verification 5: A legacy-completed lesson retains its legacy completion origin after brief replay
    $L_comp_id = $fixture->createStudent('legacy_comp');
    $wpdb->insert($wpdb->prefix . 'cnm_lecture_progress', [
        'student_id'                => $L_comp_id,
        'course_id'                 => $fixture->courseId,
        'lesson_id'                 => $L,
        'last_position_seconds'     => 20,
        'furthest_position_seconds' => 20,
        'duration_seconds'          => 20,
        'progress_percent'          => 100.00,
        'legacy_progress_percent'   => 100.00,
        'completion_origin'         => 'legacy',
        'is_completed'              => 1,
        'completed_at'              => '2026-10-18 10:00:00',
        'completion_action_id'      => 'legacy_action_998',
        'play_count'                => 1,
        'last_played_at'            => '2026-10-18 10:00:00',
        'client_telemetry'          => null,
        'watched_intervals'         => null,
        'watched_seconds'           => 0.00,
        'created_at'                => '2026-10-18 10:00:00',
        'updated_at'                => '2026-10-18 10:00:00',
    ]);
    $lCompLesson = $cRepo->getLessonForStudent($L, $L_comp_id);
    check($lCompLesson['progress']['provenance'] === 'legacy_completed', 'Legacy completed lesson has initial provenance legacy_completed');
    check($lCompLesson['progress']['completion_origin'] === 'legacy', 'Legacy completed lesson has completion_origin legacy');

    // Student reopens and briefly replays 4 seconds
    $t += 1000;
    $repo->recordHeartbeat($L_comp_id, $L, 0, 20, ['event' => 'play', 'session_id' => 'sess_l_comp_' . $fixture->suffix, 'seq' => 1]);
    $t += 4000;
    $pReplay = $repo->recordHeartbeat($L_comp_id, $L, 4, 20, ['event' => 'playback', 'session_id' => 'sess_l_comp_' . $fixture->suffix, 'seq' => 2]);
    check($pReplay['provenance'] === 'legacy_completed', 'Legacy completed lesson retains legacy_completed provenance after replay');
    check($pReplay['completion_origin'] === 'legacy', 'Legacy completed lesson retains legacy completion_origin in heartbeat response');

    $lCompAfterReplay = $cRepo->getLessonForStudent($L, $L_comp_id);
    check($lCompAfterReplay['progress']['provenance'] === 'legacy_completed', 'Legacy completed lesson retains legacy_completed after reload');
    check($lCompAfterReplay['progress']['completion_origin'] === 'legacy', 'Legacy completed lesson retains legacy completion_origin after reload');

    // Verification 6: A new student remains server_validated after playback
    $N_new = $fixture->createStudent('fresh');
    $t += 1000;
    $repo->recordHeartbeat($N_new, $L, 0, 20, ['event' => 'play', 'session_id' => 'sess_n_' . $fixture->suffix, 'seq' => 1]);
    $t += 3000;
    $pN = $repo->recordHeartbeat($N_new, $L, 3, 20, ['event' => 'playback', 'session_id' => 'sess_n_' . $fixture->suffix, 'seq' => 2]);
    check($pN['provenance'] === 'server_validated', 'New student has server_validated provenance after playback');
    check($pN['legacy_progress_percent'] === null, 'New student has null legacy_progress_percent');

    $repo->setClockForTesting(null);

    // -------------------------------------------------------------------------
    section('Section 7: REST heartbeat path with the real clock');
    $rs = 'rest_' . $fixture->suffix;
    $r1 = rest('POST', "/courses/lessons/{$L}/progress", ['position_seconds' => 0.4, 'telemetry' => ['event' => 'play', 'session_id' => $rs, 'seq' => 1]], $B);
    usleep(2200000);
    $r2 = rest('POST', "/courses/lessons/{$L}/progress", ['position_seconds' => 2.55, 'telemetry' => ['event' => 'pause', 'session_id' => $rs, 'seq' => 2]], $B);
    $d2 = $r2->get_data();
    check($r1->get_status() === 200 && $r2->get_status() === 200, 'REST heartbeats accepted for entitled student');
    check(($d2['progress']['coverage']['credited_segment'] ?? null) === [0.4, 2.55] && approx((float) $d2['progress']['watched_seconds'], 2.15), 'Fractional positions preserved: credited [0.4, 2.55] after 2.2 s real time', json_encode($d2['progress']['coverage'] ?? null));
    $r3 = rest('POST', "/courses/lessons/{$L}/progress", ['position_seconds' => 18, 'telemetry' => ['event' => 'playback', 'session_id' => $rs, 'seq' => 3]], $B);
    check(($r3->get_data()['progress']['coverage']['rejected_reason'] ?? '') === 'advance_exceeds_elapsed_time', 'NEGATIVE: REST jump 2.55->18 s immediately after is rejected');
    $r4 = rest('POST', "/courses/lessons/{$L}/complete", ['action_id' => 'comp_rest_' . $fixture->suffix, 'position_seconds' => 20], $B);
    check($r4->get_status() === 400 && ($r4->get_data()['error'] ?? '') === 'threshold_not_met', 'REST completion refused for student B (coverage ~11%)');

    // -------------------------------------------------------------------------
    section('Section 8: Expired access (existing entitlement expiry) and media tokens');
    $entRepo = cnm_app(EntitlementRepository::class);
    $entRepo->clearCache($E);
    check($entRepo->hasAccess($E, 'reconnect'), 'Limited entitlement grants access before expiry');
    check(!$entRepo->hasAccess($E, 'reconnect', $nowUtc->modify('+2 hours')), 'Same entitlement evaluated after expires_at denies access');
    $es = 'exp_' . $fixture->suffix;
    $rA = rest('POST', "/courses/lessons/{$L}/progress", ['position_seconds' => 1, 'telemetry' => ['event' => 'play', 'session_id' => $es, 'seq' => 1]], $E);
    check($rA->get_status() === 200, 'Heartbeat accepted while access is active');
    $entRepo->amendEntitlement($E, 'reconnect', ['expires_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+2 seconds')], 1, 'Phase 2 test: let disposable entitlement expire');
    sleep(3);
    $entRepo->clearCache($E); // CLI runs share one process; each web request starts with an empty cache
    check(!$entRepo->hasAccess($E, 'reconnect'), 'Entitlement has now expired naturally');
    $rB = rest('POST', "/courses/lessons/{$L}/progress", ['position_seconds' => 4, 'telemetry' => ['event' => 'playback', 'session_id' => $es, 'seq' => 2]], $E);
    check($rB->get_status() === 403 && ($rB->get_data()['error_code'] ?? '') === 'access_inactive', 'Heartbeat after expiry returns 403 access_inactive');
    $rowE = $repo->getProgress($E, $L);
    check($rowE && approx((float) $rowE->watched_seconds, 0) && (int) $rowE->last_position_seconds === 1, 'Nothing was recorded after expiry');
    $rC = rest('POST', "/courses/lessons/{$L}/complete", ['action_id' => 'comp_exp_' . $fixture->suffix], $E);
    check($rC->get_status() === 403, 'Completion after expiry returns 403');
    $rD = rest('GET', "/courses/lessons/{$L}/note", [], $E);
    check($rD->get_status() === 403, 'Private note endpoint after expiry returns 403');
    $rS = rest('POST', "/courses/checkpoints/{$fixture->checkpointId}/submit", ['action_id' => 'chk_exp_' . $fixture->suffix, 'answers' => []], $E);
    check($rS->get_status() === 403, 'Checkpoint submission after expiry returns 403');
    check($courseRepo->getLessonForStudent($L, $E) === null, 'Lesson page access after expiry is denied');
    $media = cnm_app(MediaProviderInterface::class);
    $sessE = $media->generatePlaybackSession($E, $L, Phase2PlaybackFixture::CLIP_FILE);
    $rM = rest('GET', "/courses/lessons/{$L}/media", ['session_token' => $sessE['token'], 'student_id' => $E], $E);
    check($rM->get_status() === 403, 'Media stream with a still-valid token is refused once entitlement expired', 'status ' . $rM->get_status());
    $ref = new ReflectionMethod($media, 'getSecretKey');
    $ref->setAccessible(true);
    $payload = rtrim(strtr(base64_encode(json_encode(['sub' => $A, 'lesson_id' => $L, 'media_ref' => Phase2PlaybackFixture::CLIP_FILE, 'iat' => time() - 7200, 'exp' => time() - 3600, 'nonce' => 'x', 'prov' => 'local_fixture'])), '+/', '-_'), '=');
    $expiredToken = $payload . '.' . hash_hmac('sha256', $payload, $ref->invoke($media));
    check(!$media->validatePlaybackSession($expiredToken, $A, $L), 'Correctly signed but expired media token is rejected');

    // -------------------------------------------------------------------------
    section('Section 9: Checkpoint retry safety (existing CheckpointRepository)');
    $chkRepo = cnm_app(CheckpointRepository::class);
    $chkRepo->getStudentCheckpointPayload($fixture->checkpointId, $A);
    $qs = $chkRepo->getQuestions($fixture->checkpointId);
    $right = [(string) $qs[0]['id'] => 'B', (string) $qs[1]['id'] => 'C'];
    $wrong = [(string) $qs[0]['id'] => 'A', (string) $qs[1]['id'] => 'A'];
    $act = 'chk_retry_' . $fixture->suffix;
    $s1 = rest('POST', "/courses/checkpoints/{$fixture->checkpointId}/submit", ['action_id' => $act, 'answers' => $right, 'attempt_number' => 1], $A);
    $d1 = $s1->get_data();
    check($s1->get_status() === 200 && (float) $d1['score_percentage'] === 100.0, 'First submission graded server-side: 100%');
    $s2 = rest('POST', "/courses/checkpoints/{$fixture->checkpointId}/submit", ['action_id' => $act, 'answers' => $right, 'attempt_number' => 1], $A);
    $d2 = $s2->get_data();
    check($s2->get_status() === 200 && !empty($d2['idempotent_replay']) && (float) $d2['score_percentage'] === 100.0 && (int) ($d2['attempt']['attempt_number'] ?? 0) === 1, 'Retry with the same action_id and same answers replays the original result (no new attempt)', json_encode(['status' => $s2->get_status(), 'replay' => $d2['idempotent_replay'] ?? null, 'score' => $d2['score_percentage'] ?? null]));
    $s2b = rest('POST', "/courses/checkpoints/{$fixture->checkpointId}/submit", ['action_id' => $act, 'answers' => $wrong, 'attempt_number' => 1], $A);
    check($s2b->get_status() === 409, 'NEGATIVE: same action_id with changed answers is a 409 conflict, not a regrade', 'status ' . $s2b->get_status());
    $attempts = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id = %d AND checkpoint_id = %d AND status = 'completed'", $A, $fixture->checkpointId));
    check($attempts === 1, 'Exactly one completed attempt exists after retry', "count {$attempts}");
    $s3 = rest('POST', "/courses/checkpoints/{$fixture->checkpointId}/submit", ['action_id' => $act . '_fake', 'answers' => $wrong, 'attempt_number' => 1, 'score_percentage' => 100, 'is_passed' => true], $A);
    $d3 = $s3->get_data();
    $overwritten = $s3->get_status() === 200 && !empty($d3['success']) && empty($d3['idempotent_replay']) && (float) ($d3['score_percentage'] ?? 0) === 100.0;
    $attemptsAfter = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id = %d AND checkpoint_id = %d AND status = 'completed'", $A, $fixture->checkpointId));
    check(!$overwritten && $attemptsAfter === 1, 'NEGATIVE: a new action_id with wrong answers + client score 100 cannot overwrite the completed attempt', 'status ' . $s3->get_status() . ' ' . json_encode(['error' => $d3['error'] ?? null, 'score' => $d3['score_percentage'] ?? null, 'attempts' => $attemptsAfter]));

    // -------------------------------------------------------------------------
    section('Section 10: Private-note ownership (REST)');
    $n1 = rest('POST', "/courses/lessons/{$L}/note", ['note' => 'ALPHA-PRIVATE-NOTE'], $A);
    check($n1->get_status() === 200 && (int) $n1->get_data()['student_id'] === $A, 'Student A saves own note');
    $n2 = rest('GET', "/courses/lessons/{$L}/note", [], $B);
    check($n2->get_status() === 200 && $n2->get_data()['note'] === '' && (int) $n2->get_data()['student_id'] === $B, "Student B reads only B's (empty) note");
    $n3 = rest('GET', "/courses/lessons/{$L}/note", ['student_id' => $A], $B);
    check($n3->get_status() === 403, "NEGATIVE: Student B requesting A's note gets 403");
    $n4 = rest('POST', "/courses/lessons/{$L}/note", ['note' => 'overwrite', 'student_id' => $A], $B);
    check($n4->get_status() === 403 && get_user_meta($A, 'cnm_lesson_note_' . $L, true) === 'ALPHA-PRIVATE-NOTE', "NEGATIVE: Student B cannot overwrite A's note");
    $n5 = rest('GET', "/courses/lessons/{$L}/note", [], $U);
    check($n5->get_status() === 403, 'Unentitled student cannot read or write notes on the lesson');
} catch (Throwable $e) {
    check(false, 'Runner aborted with exception', get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    $teardown();
}
