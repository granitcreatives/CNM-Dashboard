<?php
declare(strict_types=1);

/**
 * REINFORCE Academic Loop - Bounded Real Browser Runner
 *
 * Windows-safe non-blocking architecture:
 *  - Redirects child stdout and stderr directly to separate log files from process start
 *    (proc_open 'file' descriptors + bypass_shell=true). Avoids Win32 anonymous pipes completely
 *    because stream_set_blocking(..., false) returns false on Windows anonymous pipes and blocks fread().
 *  - Tails child stdout/stderr log files incrementally via non-blocking disk file reads every 100ms,
 *    routing child stdout to STDOUT and child stderr to STDERR.
 *  - Enforces an independent outer 5-minute (300s) wall-clock deadline across the journey
 *    (overridable via --outer-timeout-sec for focused timeout verification).
 *  - Terminates ONLY the spawned child process tree via bounded file-redirected taskkill (/PID <pid> /T /F),
 *    never calling proc_close() while a process handle is still running, and never touching Local-managed
 *    services (MySQL, Nginx, PHP-CGI) or pre-existing interactive Chrome.
 *  - Timestamps child startup, deadline detection, termination, and guaranteed finally cleanup.
 *
 * Optional CLI flags (for focused timeout verification):
 *  --outer-timeout-sec <int>  Override default 300s outer deadline (e.g. 5 for synthetic stall test).
 *  --synthetic-stall          Run disposable synthetic non-exiting child through the exact same bounded
 *                             runner engine & cleanup lifecycle without altering production browser deadlines.
 *  --log-dir <path>           Directory for per-child separate stdout/stderr log files (default: repo scratch/).
 */

$outerDeadlineSec = 300; // Production outer deadline: 300s (5 minutes), unchanged.
$syntheticStall = false;
$phaseOnly = null;
$logDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'scratch';

$argvList = $_SERVER['argv'] ?? [];
for ($i = 1; $i < count($argvList); $i++) {
    if ($argvList[$i] === '--outer-timeout-sec' && isset($argvList[$i + 1])) {
        $outerDeadlineSec = max(1, (int) $argvList[++$i]);
    } elseif ($argvList[$i] === '--synthetic-stall') {
        $syntheticStall = true;
    } elseif ($argvList[$i] === '--phase-only' && isset($argvList[$i + 1])) {
        $phaseOnly = (string) $argvList[++$i];
    } elseif ($argvList[$i] === '--log-dir' && isset($argvList[$i + 1])) {
        $logDir = (string) $argvList[++$i];
    }
}

if (!is_dir($logDir)) {
    @mkdir($logDir, 0777, true);
}

$runnerStart = microtime(true);
$exitCode = 0;

function runnerNowIso(): string {
    $now = microtime(true);
    $sec = (int) floor($now);
    $ms = (int) round(($now - $sec) * 1000);
    if ($ms >= 1000) {
        $sec++;
        $ms -= 1000;
    }
    return gmdate('Y-m-d\TH:i:s', $sec) . sprintf('.%03dZ', $ms);
}

function say(string $m): void {
    fwrite(STDOUT, '[' . runnerNowIso() . '] ' . $m . PHP_EOL);
    fflush(STDOUT);
}

function check(bool $c, string $m): void {
    global $exitCode;
    if ($c) {
        say("  [PASS] {$m}");
    } else {
        say("  X [FAIL] {$m}");
        if ($exitCode === 0) {
            $exitCode = 1;
        }
    }
}

/**
 * Terminate a spawned child PID and its descendants on Windows without using blocking anonymous pipes.
 *
 * @return array{rc:int, output:string}
 */
function terminateProcessTreeBounded(int $pid, string $logDir, string $tag): array {
    if ($pid <= 0) {
        return ['rc' => -1, 'output' => 'invalid_pid'];
    }
    if (PHP_OS_FAMILY !== 'Windows') {
        return ['rc' => 0, 'output' => 'posix_signal'];
    }

    $tkOut = $logDir . DIRECTORY_SEPARATOR . "taskkill_{$tag}.stdout.log";
    $tkErr = $logDir . DIRECTORY_SEPARATOR . "taskkill_{$tag}.stderr.log";
    @unlink($tkOut);
    @unlink($tkErr);

    $tkCmd = "taskkill.exe /PID {$pid} /T /F";
    $tkDesc = [
        0 => ['file', 'NUL', 'r'],
        1 => ['file', $tkOut, 'wb'],
        2 => ['file', $tkErr, 'wb'],
    ];
    $tkProc = @proc_open($tkCmd, $tkDesc, $tkPipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($tkProc)) {
        return ['rc' => -2, 'output' => 'failed_to_spawn_taskkill'];
    }

    $tkStart = microtime(true);
    $lastSt = proc_get_status($tkProc);
    while ($lastSt['running'] && (microtime(true) - $tkStart) < 5.0) {
        usleep(50000);
        $lastSt = proc_get_status($tkProc);
    }

    $rc = -1;
    if (!$lastSt['running']) {
        $exitVal = $lastSt['exitcode'] ?? -1;
        $closeVal = @proc_close($tkProc);
        $rc = ($exitVal >= 0) ? (int) $exitVal : (int) $closeVal;
    } else {
        @proc_terminate($tkProc, 9);
        $rc = 124;
    }

    $combined = trim((string) @file_get_contents($tkOut) . ' ' . (string) @file_get_contents($tkErr));
    @unlink($tkOut);
    @unlink($tkErr);
    return ['rc' => $rc, 'output' => preg_replace('/\s+/', ' ', $combined) ?? ''];
}

/**
 * Tail newly appended bytes from a file without blocking.
 */
function drainAppendedFileBytes(string $filePath, &$readerHandle, int &$offset, $targetStream): void {
    clearstatcache(true, $filePath);
    if (!is_file($filePath)) {
        return;
    }
    $size = @filesize($filePath);
    if ($size === false || $size <= $offset) {
        return;
    }
    if (!is_resource($readerHandle)) {
        $readerHandle = @fopen($filePath, 'rb');
        if (!is_resource($readerHandle)) {
            return;
        }
    }
    @fseek($readerHandle, $offset);
    while ($offset < $size) {
        $chunk = @fread($readerHandle, min(65536, $size - $offset));
        if ($chunk === false || $chunk === '') {
            break;
        }
        $offset += strlen($chunk);
        fwrite($targetStream, $chunk);
        fflush($targetStream);
    }
}

/**
 * Shared bounded child execution engine used by BOTH production browser phases and synthetic stall verification.
 */
function runBoundedChildProcess(
    string $phase,
    string $cmd,
    float $runnerStart,
    int $outerDeadlineSec,
    string $logDir,
    string $runTag
): int {
    $elapsedBefore = microtime(true) - $runnerStart;
    if ($elapsedBefore >= $outerDeadlineSec) {
        say(sprintf(
            "[DEADLINE_DETECTED] phase=%s | pre_spawn_exhausted=true | elapsed_sec=%.3f | deadline_sec=%d",
            $phase,
            $elapsedBefore,
            $outerDeadlineSec
        ));
        return 124;
    }

    $safePhase = preg_replace('/[^a-zA-Z0-9_-]/', '_', $phase);
    $stdoutFile = $logDir . DIRECTORY_SEPARATOR . "reinforce_child_{$safePhase}_{$runTag}.stdout.log";
    $stderrFile = $logDir . DIRECTORY_SEPARATOR . "reinforce_child_{$safePhase}_{$runTag}.stderr.log";
    @unlink($stdoutFile);
    @unlink($stderrFile);

    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDev, 'r'],
        1 => ['file', $stdoutFile, 'wb'],
        2 => ['file', $stderrFile, 'wb'],
    ];

    $proc = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($proc)) {
        say("FATAL: Failed to spawn child process for phase '{$phase}'.");
        return 1;
    }

    $initialStatus = proc_get_status($proc);
    $spawnedPid = (int) ($initialStatus['pid'] ?? 0);
    say(sprintf(
        "[CHILD_STARTUP] phase=%s | pid=%d | deadline_sec=%d | stdout_log=%s | stderr_log=%s",
        $phase,
        $spawnedPid,
        $outerDeadlineSec,
        $stdoutFile,
        $stderrFile
    ));

    $outReader = null;
    $errReader = null;
    $outOffset = 0;
    $errOffset = 0;
    $timedOut = false;
    $lastExitCode = -1;

    while (true) {
        $status = proc_get_status($proc);
        if (!$status['running'] && isset($status['exitcode']) && $status['exitcode'] >= 0) {
            $lastExitCode = (int) $status['exitcode'];
        }

        drainAppendedFileBytes($stdoutFile, $outReader, $outOffset, STDOUT);
        drainAppendedFileBytes($stderrFile, $errReader, $errOffset, STDERR);

        if (!$status['running']) {
            break;
        }

        $elapsed = microtime(true) - $runnerStart;
        if ($elapsed >= $outerDeadlineSec) {
            $timedOut = true;
            $killPid = (int) ($status['pid'] ?? $spawnedPid);
            say(sprintf(
                "[DEADLINE_DETECTED] phase=%s | pid=%d | elapsed_sec=%.3f | deadline_sec=%d",
                $phase,
                $killPid,
                $elapsed,
                $outerDeadlineSec
            ));
            say(sprintf("[CHILD_TERMINATION_START] phase=%s | pid=%d", $phase, $killPid));

            if (PHP_OS_FAMILY === 'Windows') {
                $tkRes = terminateProcessTreeBounded($killPid, $logDir, "{$safePhase}_{$runTag}");
            } else {
                @proc_terminate($proc, 9);
                $tkRes = ['rc' => 0, 'output' => 'sigkill'];
            }

            $stillRunning = true;
            for ($w = 0; $w < 20; $w++) {
                $stAfter = proc_get_status($proc);
                if (!$stAfter['running']) {
                    $stillRunning = false;
                    break;
                }
                usleep(100000);
            }

            say(sprintf(
                "[CHILD_TERMINATION_COMPLETE] phase=%s | pid=%d | taskkill_rc=%d | still_running=%s | detail=%s",
                $phase,
                $killPid,
                $tkRes['rc'],
                $stillRunning ? 'true' : 'false',
                $tkRes['output']
            ));
            break;
        }

        usleep(100000); // 100ms poll
    }

    drainAppendedFileBytes($stdoutFile, $outReader, $outOffset, STDOUT);
    drainAppendedFileBytes($stderrFile, $errReader, $errOffset, STDERR);

    if (is_resource($outReader)) {
        @fclose($outReader);
    }
    if (is_resource($errReader)) {
        @fclose($errReader);
    }

    $finalSt = proc_get_status($proc);
    if (!$finalSt['running']) {
        if ($lastExitCode < 0 && isset($finalSt['exitcode']) && $finalSt['exitcode'] >= 0) {
            $lastExitCode = (int) $finalSt['exitcode'];
        }
        $procCloseCode = @proc_close($proc);
        if (!$timedOut && $lastExitCode < 0) {
            $lastExitCode = (int) $procCloseCode;
        }
    } else {
        // Never invoke blocking proc_close() on a still-running Windows handle.
        @proc_terminate($proc, 9);
    }

    if ($timedOut) {
        return 124;
    }

    return $lastExitCode >= 0 ? $lastExitCode : 1;
}

// ============================================================================
// Focused Synthetic-Stall Mode (short timeout verification using the exact same
// runBoundedChildProcess() engine and guaranteed finally cleanup)
// ============================================================================
if ($syntheticStall) {
    $sfx = substr(md5(uniqid('rfb_syn', true)), 0, 8);
    $markerFixture = $logDir . DIRECTORY_SEPARATOR . "rfb_disposable_fixture_{$sfx}.tmp";
    say('====================================================================');
    say("  REINFORCE BOUNDED RUNNER: SYNTHETIC STALL MODE (outer_limit={$outerDeadlineSec}s, tag={$sfx})");
    say('====================================================================');

    try {
        file_put_contents($markerFixture, "disposable_fixture_tag={$sfx}\n");
        say("[FIXTURE_CREATED] path={$markerFixture}");
        $syntheticScript = __DIR__ . DIRECTORY_SEPARATOR . 'reinforce_synthetic_stall_child.js';
        $cmd = 'node "' . $syntheticScript . '"';
        $exitCode = runBoundedChildProcess('synthetic_stall', $cmd, $runnerStart, $outerDeadlineSec, $logDir, $sfx);
    } finally {
        say("[CLEANUP_START] tag={$sfx}");
        if (is_file($markerFixture)) {
            @unlink($markerFixture);
        }
        $markerRemoved = !is_file($markerFixture);
        say(sprintf("[CLEANUP_COMPLETE] tag=%s | fixture_removed=%s", $sfx, $markerRemoved ? 'true' : 'false'));
    }

    $totalSec = round(microtime(true) - $runnerStart, 3);
    say(sprintf("[RUNNER_EXIT] mode=synthetic_stall | elapsed_sec=%.3f | exit_code=%d", $totalSec, $exitCode));
    exit($exitCode);
}

// ============================================================================
// Full Production Browser Journey Mode (default outer_limit = 300s / 5 minutes)
// ============================================================================
define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;
$p = $wpdb->prefix;

say('====================================================================');
say("  CNM LMS: REINFORCE ACADEMIC LOOP REAL BROWSER JOURNEY (outer_limit={$outerDeadlineSec}s)");
say('====================================================================');

say('--- Step 1: Protected invariants (before) ---');
$s96 = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96States = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95 = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
$rev336Pre = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336,337)");
if (!$s96 || (float) $s96['score_obtained'] !== 175.00 || $s96States !== 17 || !$s95 || $rev336Pre !== 2) {
    fwrite(STDERR, "FATAL: protected invariants failed before the journey.\n");
    exit(1);
}
say('  [PASS] Student 96 score 167 = 175.00, 17 tool states; Student 95 row 24 intact; founder review 336/337 intact');

$c = \CNM\Dashboard\App\Container::getInstance();
$courseRepo = $c->make(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo = $c->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$chkRepo = $c->make(\CNM\Dashboard\Database\CheckpointRepository::class);
$sfx = substr(md5(uniqid('rfb', true)), 0, 8);

$adminId = 0;
$studentId = 0;
$unentId = 0;
$conceptCourse = 0;
$pCourse = 0;
$checkpointId = 0;

$runNodePhase = function (
    string $phase,
    string $studentCookie,
    string $unentCookie,
    int $lessonId,
    int $noMediaLesson,
    int $checkpointId,
    string $evidenceDir,
    string $artifactDir
) use ($runnerStart, $outerDeadlineSec, $logDir, $sfx): int {
    $cmd = 'node "' . __DIR__ . '/ReinforceAcademicLoopBrowserTest.js"'
        . ' --phase "' . $phase . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --unentitled-cookie "' . $unentCookie . '"'
        . ' --lesson-id ' . $lessonId
        . ' --no-media-lesson-id ' . $noMediaLesson
        . ' --checkpoint-id ' . $checkpointId
        . ' --evidence-dir "' . $evidenceDir . '"'
        . ' --artifact-dir "' . $artifactDir . '"';
    return runBoundedChildProcess($phase, $cmd, $runnerStart, $outerDeadlineSec, $logDir, $sfx);
};

try {
    say('--- Step 2: Disposable fixtures (tag=' . $sfx . ') ---');
    $mk = function (string $prefix, string $role) use ($sfx): int {
        $id = wp_create_user("{$prefix}_{$sfx}", 'TestPass123!', "{$prefix}_{$sfx}@test.local");
        (new WP_User($id))->set_role($role);
        update_user_meta($id, 'cnm_onboarding_completed', 1);
        return (int) $id;
    };
    $adminId = $mk('rfb_adm', 'administrator');
    $studentId = $mk('rfb_stu', 'student');
    $unentId = $mk('rfb_unent', 'student');
    foreach (['reconnect', 'reinforce', 'refocus'] as $prod) {
        $entRepo->grantEntitlement($studentId, $prod, ['source' => 'rfb_test', 'is_unlimited' => true]);
    }
    $entRepo->grantEntitlement($unentId, 'reconnect', ['source' => 'rfb_test', 'is_unlimited' => true]);

    $conceptCourse = (int) $courseRepo->createCourse([
        'title' => 'RFB Concept ' . $sfx, 'slug' => 'rfb-concept-' . $sfx,
        'product_code' => 'reconnect', 'status' => 'published', 'created_by' => $adminId, 'is_test_fixture' => 1,
    ]);
    $cSec = $courseRepo->createSection(['course_id' => $conceptCourse, 'title' => 'Concept', 'sort_order' => 1]);
    $conceptLesson = (int) $courseRepo->createLesson([
        'course_id' => $conceptCourse, 'section_id' => $cSec, 'title' => 'Projectile concept lecture ' . $sfx,
        'media_reference' => 'sample_lecture.mp4', 'duration_seconds' => 600, 'status' => 'published',
        'sort_order' => 1, 'subject_id' => 3, 'topic_id' => 3, 'sub_topic_id' => 5,
    ]);
    $pCourse = (int) $courseRepo->createCourse([
        'title' => 'RFB Reinforce ' . $sfx, 'slug' => 'rfb-reinforce-' . $sfx,
        'product_code' => 'reinforce', 'status' => 'published', 'created_by' => $adminId, 'is_test_fixture' => 1,
    ]);
    $pSec = $courseRepo->createSection(['course_id' => $pCourse, 'title' => 'Practice', 'sort_order' => 1]);
    $lessonId = (int) $courseRepo->createLesson([
        'course_id' => $pCourse, 'section_id' => $pSec, 'title' => 'Walkthrough: projectile problems ' . $sfx,
        'description' => 'Animated problem-solving walkthrough with independent practice.',
        'media_reference' => 'sample_lecture.mp4', 'duration_seconds' => 900, 'status' => 'published',
        'sort_order' => 1, 'subject_id' => 3, 'topic_id' => 3, 'sub_topic_id' => 5,
        'linked_concept_lesson_id' => $conceptLesson,
    ]);
    $noMediaLesson = (int) $courseRepo->createLesson([
        'course_id' => $pCourse, 'section_id' => $pSec, 'title' => 'Walkthrough pending upload ' . $sfx,
        'media_reference' => 'pending.mp4', 'duration_seconds' => 0, 'status' => 'published',
        'sort_order' => 2, 'subject_id' => 3, 'topic_id' => 3, 'sub_topic_id' => 5,
    ]);
    $wpdb->update("{$p}cnm_course_lessons", ['media_reference' => ''], ['id' => $noMediaLesson]);

    $cp = $chkRepo->createOrUpdateCheckpoint($lessonId, [
        'title' => 'Projectile practice set', 'description' => 'Independent practice', 'passing_percentage' => 50.00,
    ], $adminId);
    $checkpointId = (int) $cp['id'];
    $mkQ = fn($text, $correct, $expl, $hint, $n) => [
        'question_text' => $text,
        'choices' => [['id' => 'A', 'text' => 'Option A'], ['id' => 'B', 'text' => 'Option B'], ['id' => 'C', 'text' => 'Option C'], ['id' => 'D', 'text' => 'Option D']],
        'correct_choice_id' => $correct, 'explanation' => $expl, 'hint' => $hint, 'sort_order' => $n,
        'subject_id' => 3, 'topic_id' => 3, 'sub_topic_id' => 5,
    ];
    $chkRepo->saveQuestions($checkpointId, [
        $mkQ('Q1 range of a 45 degree launch', 'B', 'SOLUTION-Q1: R = u^2 sin(2a)/g', 'HINT-Q1: use symmetry of the trajectory', 1),
        $mkQ('Q2 time of flight', 'C', 'SOLUTION-Q2: T = 2u sin(a)/g', 'HINT-Q2: vertical motion only', 2),
        $mkQ('Q3 maximum height', 'A', 'SOLUTION-Q3: H = u^2 sin^2(a)/2g', 'HINT-Q3: vy = 0 at the top', 3),
        $mkQ('Q4 horizontal velocity', 'D', 'SOLUTION-Q4: ux is constant', 'HINT-Q4: no horizontal force', 4),
    ]);
    $chkRepo->publishCheckpoint($checkpointId);
    say("  [PASS] Created student #{$studentId}, unentitled #{$unentId}, REINFORCE lesson #{$lessonId} (linked to concept #{$conceptLesson}), media-less lesson #{$noMediaLesson}, checkpoint #{$checkpointId}");

    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    $unentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($unentId, time() + 3600, 'logged_in');

    $evidenceDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/founder_evidence';
    $artifactDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/founder_evidence';

    if ($phaseOnly !== null) {
        say("--- Step 3: Focused single-phase execution (--phase-only={$phaseOnly}) ---");
        $singleCode = $runNodePhase($phaseOnly, $studentCookie, $unentCookie, $lessonId, $noMediaLesson, $checkpointId, $evidenceDir, $artifactDir);
        if ($singleCode !== 0) {
            $exitCode = $singleCode;
            say("  [INFO] Single-phase '{$phaseOnly}' exited with code {$singleCode}");
        } else {
            say("  [PASS] Single-phase '{$phaseOnly}' exited with code 0");
        }
    } else {
        say('--- Step 3: Browser journey, phase 1 (attempt) ---');
        $code1 = $runNodePhase('attempt', $studentCookie, $unentCookie, $lessonId, $noMediaLesson, $checkpointId, $evidenceDir, $artifactDir);
        if ($code1 === 124) {
            $exitCode = 124;
            throw new RuntimeException('Outer deadline exceeded during attempt phase (exit 124).');
        }
        check($code1 === 0, "Headless Chrome attempt journey exit code 0 (got {$code1})");
        if ($code1 !== 0) {
            throw new RuntimeException("Stopping immediately after attempt phase failure (exit {$code1}).");
        }

        say('--- Step 4: Database evidence after the attempt ---');
        $ev = fn(string $type, int $q = 0) => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_practice_events WHERE student_id={$studentId} AND checkpoint_id={$checkpointId} AND event_type='{$type}'" . ($q ? " AND question_id={$q}" : ''));
        $qids = array_column($chkRepo->getQuestions($checkpointId), 'id');
        check($ev('first_answer') === 4, 'Exactly 4 independent-attempt events (one per question), including Q3 after the lost response retry (got ' . $ev('first_answer') . ')');
        check($ev('first_answer', (int) $qids[2]) === 1, 'Q3 lost-response retry produced exactly one attempt record');
        check($ev('hint_viewed') === 1 && $ev('hint_viewed', (int) $qids[0]) === 1, 'Exactly one hint view, on Q1');
        check($ev('solution_viewed') === 1 && $ev('solution_viewed', (int) $qids[1]) === 1, 'Exactly one solution view, on Q2');
        $att = $wpdb->get_results("SELECT attempt_number, status, correct_count, incorrect_count FROM {$p}cnm_checkpoint_attempts WHERE student_id={$studentId} AND checkpoint_id={$checkpointId}", ARRAY_A);
        check(count($att) === 1 && $att[0]['status'] === 'completed' && (int) $att[0]['correct_count'] === 3 && (int) $att[0]['incorrect_count'] === 1, 'One completed attempt (3 correct, 1 incorrect) despite the lost submit response');
        check((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_items WHERE student_id={$studentId} AND item_uid LIKE 'rq_chk_{$studentId}_{$checkpointId}_q%'") === 1, 'Exactly one Revision Queue item for the one mistake');
        check((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_practice_reassessments WHERE student_id={$studentId} AND checkpoint_id={$checkpointId} AND question_id={$qids[2]} AND status='pending'") === 1, 'Exactly one pending reassessment for Q3');
        check((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_checkpoint_attempts WHERE student_id={$unentId}") === 0 && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_practice_events WHERE student_id={$unentId}") === 0, 'Unentitled student left no attempt or practice records');
        $plan = $c->make(\CNM\Dashboard\Database\UniversalToolRepository::class)->getState($studentId, 'power_planner', 'default');
        $found = null;
        foreach (($plan['data']['planner'] ?? []) as $day) {
            foreach ($day['blocks'] ?? [] as $b) {
                if (($b['source'] ?? '') === 'lesson' && (int) ($b['source_id'] ?? 0) === $lessonId) {
                    $found = $b;
                }
            }
        }
        check($found !== null && ($found['task_type'] ?? '') === 'Practice' && strpos((string) $found['source_url'], 'return_to=plan') !== false, 'Add to Plan created one canonical planner task (Practice, linked back with return_to=plan)');

        say('--- Step 5a: Advance reassessment due date (day 1) -> browser phase reassess_fail (honest reassessment) ---');
        $wpdb->query("UPDATE {$p}cnm_practice_reassessments SET due_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE student_id = {$studentId}");
        $code2a = $runNodePhase('reassess_fail', $studentCookie, $unentCookie, $lessonId, $noMediaLesson, $checkpointId, $evidenceDir, $artifactDir);
        if ($code2a === 124) {
            $exitCode = 124;
            throw new RuntimeException('Outer deadline exceeded during reassess_fail phase (exit 124).');
        }
        check($code2a === 0, "Headless Chrome reassess_fail journey exit code 0 (got {$code2a})");
        if ($code2a !== 0) {
            throw new RuntimeException("Stopping immediately after reassess_fail failure (exit {$code2a}).");
        }
        $raAfterFail = $wpdb->get_row("SELECT status, attempt_count, passed_at, due_date FROM {$p}cnm_practice_reassessments WHERE student_id={$studentId} AND question_id={$qids[2]}", ARRAY_A);
        check(
            $raAfterFail && $raAfterFail['status'] === 'failed' && (int) $raAfterFail['attempt_count'] === 1 && $raAfterFail['passed_at'] === null && $raAfterFail['due_date'] > wp_date('Y-m-d'),
            'Failed reassessment attempt preserved and rescheduled to later date (' . ($raAfterFail['due_date'] ?? 'n/a') . '); immediate pass after revealed feedback prevented'
        );
        check((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_practice_reassessment_attempts WHERE student_id={$studentId}") === 1, 'Exactly one reassessment attempt recorded after failed attempt + refused immediate pass');

        say('--- Step 5b: Advance rescheduled due date (next review day) -> browser phase reassess_pass ---');
        $wpdb->query("UPDATE {$p}cnm_practice_reassessments SET due_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE student_id = {$studentId}");
        $code2b = $runNodePhase('reassess_pass', $studentCookie, $unentCookie, $lessonId, $noMediaLesson, $checkpointId, $evidenceDir, $artifactDir);
        if ($code2b === 124) {
            $exitCode = 124;
            throw new RuntimeException('Outer deadline exceeded during reassess_pass phase (exit 124).');
        }
        check($code2b === 0, "Headless Chrome reassess_pass journey exit code 0 (got {$code2b})");
        if ($code2b !== 0) {
            throw new RuntimeException("Stopping immediately after reassess_pass failure (exit {$code2b}).");
        }
        $raFinal = $wpdb->get_row("SELECT status, attempt_count, passed_at FROM {$p}cnm_practice_reassessments WHERE student_id={$studentId} AND question_id={$qids[2]}", ARRAY_A);
        check($raFinal && $raFinal['status'] === 'passed' && (int) $raFinal['attempt_count'] === 2 && !empty($raFinal['passed_at']), 'Later scheduled reassessment passed independently after 2 total recorded attempts (lost response retry not double counted)');
        check((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_practice_reassessment_attempts WHERE student_id={$studentId}") === 2, 'Exactly two reassessment answers stored');
        check((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_items WHERE student_id={$studentId} AND item_uid LIKE 'rq_chk_{$studentId}_{$checkpointId}_q%'") === 1, 'Revision item count unchanged by reassessment');
    }
} catch (Throwable $e) {
    say('RUNNER ERROR: ' . $e->getMessage());
    if ($exitCode === 0) {
        $exitCode = 1;
    }
} finally {
    say("[CLEANUP_START] tag={$sfx}");
    $runUsers = array_values(array_filter([$studentId, $unentId]));
    if (!empty($runUsers)) {
        foreach (['cnm_practice_reassessment_attempts', 'cnm_practice_reassessments', 'cnm_practice_events', 'cnm_review_items', 'cnm_review_history', 'cnm_checkpoint_attempts', 'cnm_outbox_events', 'cnm_learning_ledger', 'cnm_entitlements', 'cnm_universal_tool_states', 'cnm_universal_tool_history', 'cnm_lecture_progress'] as $t) {
            foreach ($runUsers as $uid) {
                $wpdb->delete("{$p}{$t}", ['student_id' => $uid]);
            }
        }
    }
    if ($checkpointId > 0) {
        $wpdb->delete("{$p}cnm_checkpoint_questions", ['checkpoint_id' => $checkpointId]);
        $wpdb->delete("{$p}cnm_checkpoints", ['id' => $checkpointId]);
    }
    if ($pCourse > 0) {
        $courseRepo->deleteCourse($pCourse);
    }
    if ($conceptCourse > 0) {
        $courseRepo->deleteCourse($conceptCourse);
    }
    foreach (array_filter([$adminId, $studentId, $unentId]) as $uid) {
        wp_delete_user($uid);
    }
    say("[CLEANUP_COMPLETE] tag={$sfx} | disposable_fixtures_removed=true");
}

say('--- Step 7: Protected invariants (after) ---');
$s96b = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
check($s96b && (float) $s96b['score_obtained'] === 175.00, 'Student 96 score row 167 = 175.00');
check((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96") === 17, 'Student 96 still has 17 tool states');
$s95b = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
check($s95b && $s95b['updated_at'] === $s95['updated_at'], 'Student 95 row 24 unmodified');
check((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336,337)") === 2, 'Founder review history 336/337 intact');

$totalSec = round(microtime(true) - $runnerStart, 2);
say('====================================================================');
say("  REINFORCE ACADEMIC LOOP BROWSER JOURNEY ({$totalSec}s): " . ($exitCode === 0 ? 'ALL CHECKS PASSED [SUCCESS]' : "EXITED WITH CODE {$exitCode}"));
say('====================================================================');
exit($exitCode);
