<?php
declare(strict_types=1);

/**
 * Sprint 1 / Phase 2: RECONNECT playback journey - real browser runner.
 *
 * Drives headless Chrome through the rendered application controls only (mouse clicks on the
 * player's Play/Pause button and scrubber, tab buttons, answer inputs, Save/Submit/Retry buttons).
 * No progress API calls are made by the test for the positive journey; coverage evidence comes
 * from the application's own heartbeat requests, observed through the Chrome DevTools Network
 * domain, and from the database after the run. Failures are injected with the DevTools Fetch domain.
 *
 * Fixture: disposable "[TEST FIXTURE]" course + 20 s labelled clip (see support/Phase2PlaybackFixture.php).
 * Exit code: 0 only if the browser script and every post-run database check pass.
 */

define('WP_USE_THEMES', false);
require_once dirname(dirname(__DIR__)) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once __DIR__ . '/support/Phase2PlaybackFixture.php';

echo "====================================================================" . PHP_EOL;
echo "  PHASE 2 RECONNECT - REAL BROWSER PLAYBACK JOURNEY RUNNER          " . PHP_EOL;
echo "====================================================================" . PHP_EOL;

global $wpdb;
$GLOBALS['b_total'] = 0; $GLOBALS['b_pass'] = 0; $GLOBALS['b_fail'] = 0;
function bcheck(bool $c, string $t, string $d = ''): void {
    $GLOBALS['b_total']++; $n = $GLOBALS['b_total'];
    if ($c) { $GLOBALS['b_pass']++; echo "  [PASS #{$n}] {$t}" . PHP_EOL; }
    else { $GLOBALS['b_fail']++; echo "X [FAIL #{$n}] {$t}" . ($d !== '' ? " | {$d}" : '') . PHP_EOL; }
}

$evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\phase2_evidence';
if (!is_dir($evidenceDir)) { mkdir($evidenceDir, 0777, true); }
foreach (glob($evidenceDir . '/phase2_*.png') as $old) { @unlink($old); } // never deliver stale screenshots

$row = $wpdb->get_row("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167 AND student_id = 96");
bcheck($row && (float) $row->score_obtained === 175.00, 'Pre-test: Student 96 score row 167 is 175.00');
bcheck((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96") === 17, 'Pre-test: Student 96 has 17 tool-state rows');
$founderBefore = phase2_founder_fingerprint();

$fixture = new Phase2PlaybackFixture();
$torn = false;
$teardown = function () use (&$torn, $fixture, $founderBefore) {
    if ($torn) { return; }
    $torn = true;
    global $wpdb;
    echo PHP_EOL . "--- Teardown, remnants, invariants, founder fingerprint ---" . PHP_EOL;
    echo "  [INFO] Deleted disposable rows: " . json_encode($fixture->cleanup()) . PHP_EOL;
    $rem = $fixture->remnants();
    bcheck(array_sum($rem) === 0, 'No fixture course/lesson/progress/checkpoint/user remains', json_encode($rem));
    $row = $wpdb->get_row("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167 AND student_id = 96");
    bcheck($row && (float) $row->score_obtained === 175.00, 'Student 96 score row 167 remains 175.00');
    bcheck((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96") === 17, 'Student 96 still has 17 tool-state rows');
    bcheck(phase2_founder_fingerprint() === $founderBefore, 'Founder course 292 / lesson 436 / checkpoint 99 unchanged (sha256 fingerprint)');
    echo PHP_EOL . "====================================================================" . PHP_EOL;
    echo "  RUNNER TOTAL: {$GLOBALS['b_total']}  PASSED: {$GLOBALS['b_pass']}  FAILED: {$GLOBALS['b_fail']}" . PHP_EOL;
    echo "====================================================================" . PHP_EOL;
};
register_shutdown_function(function () use ($teardown) { $teardown(); exit($GLOBALS['b_fail'] > 0 ? 1 : 0); });

try {
    $A = $fixture->createStudent('alpha');
    $B = $fixture->createStudent('bravo');
    $nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $expiresAt = $nowUtc->modify('+30 seconds');
    $E = $fixture->createStudent('expiring', ['is_unlimited' => false, 'starts_at' => $nowUtc->modify('-1 hour'), 'expires_at' => $expiresAt]);
    $fixture->createCourseTree();
    $L = $fixture->lessonId;

    // Student M: Migrated legacy student with 90% unvalidated progress and 0% validated coverage
    $M = $fixture->createStudent('migrated');
    $wpdb->insert($wpdb->prefix . 'cnm_lecture_progress', [
        'student_id'                => $M,
        'course_id'                 => $fixture->courseId,
        'lesson_id'                 => $L,
        'last_position_seconds'     => 0,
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
        'coverage_session_id'       => null,
        'coverage_seq'              => null,
        'coverage_anchor_position'  => null,
        'coverage_anchor_at_ms'     => null,
        'created_at'                => '2026-10-20 10:00:00',
        'updated_at'                => '2026-10-20 10:00:00',
    ]);

    echo "  [INFO] A={$A} B={$B} E={$E} M={$M} (E access expires {$expiresAt->format('H:i:s')} UTC); course={$fixture->courseId} lesson={$L} checkpoint={$fixture->checkpointId}" . PHP_EOL;

    $cookie = fn(int $id) => LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($id, time() + 3600, 'logged_in');
    $cmd = sprintf(
        'node %s --cookie-a %s --cookie-b %s --cookie-e %s --cookie-m %s --student-a %d --student-b %d --student-e %d --student-m %d --course-id %d --lesson-id %d --lesson-title %s --course-title %s --expires-ms %d --evidence-dir %s --port 9276',
        escapeshellarg(__DIR__ . '/Phase2ReconnectJourneyBrowserTest.js'),
        escapeshellarg($cookie($A)), escapeshellarg($cookie($B)), escapeshellarg($cookie($E)), escapeshellarg($cookie($M)),
        $A, $B, $E, $M, $fixture->courseId, $L,
        escapeshellarg("[TEST FIXTURE] 20-second playback clip {$fixture->suffix}"),
        escapeshellarg("[TEST FIXTURE] Playback Coverage Clip {$fixture->suffix}"),
        $expiresAt->getTimestamp() * 1000,
        escapeshellarg($evidenceDir)
    );
    echo PHP_EOL . "--- Headless Chrome journey (raw output follows) ---" . PHP_EOL;
    $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fclose($pipes[0]);
    $stdout = '';
    while (!feof($pipes[1])) { $line = fgets($pipes[1]); if ($line === false) break; $stdout .= $line; echo $line; }
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $nodeExit = proc_close($proc);
    if (trim($stderr) !== '') { echo "STDERR:" . PHP_EOL . $stderr . PHP_EOL; }
    echo "  [INFO] Browser script exit code: {$nodeExit}" . PHP_EOL;
    bcheck($nodeExit === 0, 'Browser journey script exited 0');

    $result = [];
    if (preg_match('/^RESULT (\{.*\})$/m', $stdout, $m)) { $result = json_decode($m[1], true) ?: []; }

    echo PHP_EOL . "--- Post-run database verification ---" . PHP_EOL;
    $pa = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d AND lesson_id = %d", $A, $L));
    bcheck($pa && (int) $pa->is_completed === 1, 'Student A lesson persisted as completed');
    bcheck($pa && (float) $pa->watched_seconds >= 16.0, 'Persisted validated coverage meets the 80% threshold (>= 16 s of 20 s)', $pa ? "watched {$pa->watched_seconds} intervals {$pa->watched_intervals}" : '');
    $ledger = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d AND event_type = 'LECTURE_COMPLETED'", $A));
    bcheck($ledger === 1, 'Exactly one LECTURE_COMPLETED event despite the failed first completion request', "count {$ledger}");
    $att = $wpdb->get_results($wpdb->prepare("SELECT action_id, status, score_percentage FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id = %d AND checkpoint_id = %d", $A, $fixture->checkpointId), ARRAY_A);
    $completedAtt = array_values(array_filter($att, fn($r) => $r['status'] === 'completed'));
    bcheck(count($completedAtt) === 1, 'Exactly one completed checkpoint attempt after the lost-response retry', json_encode($att));
    bcheck(!empty($result['checkpointActionId']) && ($completedAtt[0]['action_id'] ?? '') === $result['checkpointActionId'], 'Stored attempt carries the single logical submission action_id used by both browser requests');
    bcheck((float) ($completedAtt[0]['score_percentage'] ?? 0) === 100.0, 'Stored checkpoint score is 100% (server-marked)');
    $pe = $wpdb->get_row($wpdb->prepare("SELECT watched_seconds FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d AND lesson_id = %d", $E, $L));
    bcheck($pe && isset($result['expiredWatchedBefore']) && abs((float) $pe->watched_seconds - (float) $result['expiredWatchedBefore']) < 0.01, 'Expiring student: no coverage recorded after expiry', $pe ? "db {$pe->watched_seconds} vs before {$result['expiredWatchedBefore']}" : 'no row');
    bcheck(get_user_meta($A, 'cnm_lesson_note_' . $L, true) === 'ALPHA saved note', "Student A's persisted note is A's text");
    bcheck(get_user_meta($B, 'cnm_lesson_note_' . $L, true) === 'BRAVO note', "Student B's persisted note is B's text (no cross-account leakage)");

    // Student M: Migrated 90% legacy progress remained incomplete with validated coverage growing
    $pm = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d AND lesson_id = %d", $M, $L));
    bcheck($pm && (int) $pm->is_completed === 0, 'Migrated 90%-legacy student M remains is_completed = 0 after browser journey');
    bcheck($pm && (float) $pm->watched_seconds >= 2.5, 'Migrated 90%-legacy student M watched_seconds grew to >= 2.5s (validated coverage)', $pm ? "watched {$pm->watched_seconds}" : 'no row');
    bcheck($pm && (float) $pm->legacy_progress_percent === 90.00, 'Migrated 90%-legacy student M historical legacy_progress_percent preserved at 90.00%');
    bcheck($pm && (float) $pm->progress_percent === 90.00, 'Migrated 90%-legacy student M progress_percent preserved at 90.00%');
} catch (Throwable $e) {
    bcheck(false, 'Runner aborted with exception', $e->getMessage());
} finally {
    $teardown();
}
