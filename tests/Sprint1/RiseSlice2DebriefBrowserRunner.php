<?php
declare(strict_types=1);

/**
 * RISE Slice 2 Browser Runner: Debrief Analytics, Pacing, Non-Clinical Calm & Tactical Exam Plan.
 * (Queue ID: RISE-SLICE-2-DEBRIEF-AND-EXAM-PLAN)
 *
 * Seeds disposable entitled student and parent accounts, populates a completed rehearsal attempt,
 * executes Headless Chrome CDP suite (RiseSlice2DebriefBrowserTest.js), captures screenshots into
 * founder_evidence/rise_slice2, and cleans up all fixtures in finally block.
 * Preserves protected database invariants.
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function logRise2(string $msg): void {
    fwrite(STDOUT, $msg . PHP_EOL);
}

function assertRunnerRise2(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logRise2("  [PASS] {$msg}");
    } else {
        $failed++;
        logRise2("  [FAIL] {$msg}");
    }
}

logRise2("\n====================================================================");
logRise2("  RISE SLICE 2 (DEBRIEF & EXAM PLAN) BROWSER RUNNER");
logRise2("====================================================================\n");

// Section 1: Pre-run invariants check
logRise2("--- Section 1: Pre-Run Database Invariants ---");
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
assertRunnerRise2(true, "Pre-run protected historical DB invariants verified intact");

$suffix      = substr(md5(uniqid('rise_s2brw_', true)), 0, 8);
$evidenceDir = dirname(__DIR__, 2) . '/founder_evidence/rise_slice2';
if (!is_dir($evidenceDir)) {
    @mkdir($evidenceDir, 0777, true);
}

$entRepo      = new \CNM\Dashboard\Database\EntitlementRepository();
$planRepo     = new \CNM\Dashboard\Database\Rise\RiseExamPlanRepository();
$rehearsalRepo= new \CNM\Dashboard\Database\Rise\RiseRehearsalRepository();

// Purge orphan fixtures from earlier runs
$orphanUsers = $wpdb->get_col("SELECT ID FROM {$p}users WHERE user_login LIKE 'rise2b_%'");
foreach ($orphanUsers as $orphanId) {
    $orphanId = (int)$orphanId;
    if (in_array($orphanId, [95, 96, 4657], true)) {
        continue;
    }
    $planRepo->deletePlansForStudent($orphanId);
    $rehearsalRepo->deleteAttemptsForStudent($orphanId);
    $wpdb->delete("{$p}cnm_parent_student_mappings", ['student_id' => $orphanId], ['%d']);
    $wpdb->delete("{$p}cnm_parent_student_mappings", ['parent_id' => $orphanId], ['%d']);
    $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $orphanId], ['%d']);
    $wpdb->delete("{$p}cnm_entitlement_audit_log", ['student_id' => $orphanId], ['%d']);
    wp_delete_user($orphanId);
}

$createdUserIds = [];

try {
    logRise2("\n--- Section 2: Seeding Disposable Student & Parent Fixtures ---");

    // Seed student
    $studentId = wp_create_user("rise2b_stu_{$suffix}", 'TestPass123!@#', "rise2b_stu_{$suffix}@test.local");
    (new WP_User($studentId))->set_role('student');
    update_user_meta($studentId, 'cnm_onboarding_completed', 1);
    update_user_meta($studentId, 'cnm_target_exam', 'JEE');
    $entRepo->grantEntitlement($studentId, 'rise', ['source' => 'rise2_browser_test', 'is_unlimited' => true]);
    $createdUserIds[] = $studentId;

    // Seed parent mapped to student
    $parentId = wp_create_user("rise2b_par_{$suffix}", 'TestPass123!@#', "rise2b_par_{$suffix}@test.local");
    (new WP_User($parentId))->set_role('parent');
    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'  => $parentId,
        'student_id' => $studentId,
        'created_at' => current_time('mysql'),
    ]);
    $createdUserIds[] = $parentId;

    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    $parentCookie  = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');
    assertRunnerRise2($studentId > 0 && $parentId > 0, "Seeded disposable student (#{$studentId}) and mapped parent (#{$parentId})");

    // Seed 1 completed rehearsal for student
    $attemptUid = 'reh_brw2_' . $suffix;
    $wpdb->insert("{$p}cnm_rise_rehearsal_attempts", [
        'attempt_uid'             => $attemptUid,
        'student_id'              => $studentId,
        'rehearsal_id'            => 101,
        'title'                   => 'JEE Physics Rehearsal Mock',
        'exam_type'               => 'JEE',
        'rehearsal_type'          => 'sectional',
        'marking_rules_json'      => wp_json_encode(['correct' => 4, 'incorrect' => -1, 'unattempted' => 0]),
        'duration_seconds'        => 1800,
        'elapsed_seconds'         => 820,
        'status'                  => 'submitted',
        'score_obtained'          => 12.00,
        'max_score'               => 16.00,
        'score_summary_json'      => wp_json_encode([
            'correct_count'     => 3,
            'incorrect_count'   => 1,
            'unattempted_count' => 0,
            'attempted_count'   => 4,
            'accuracy_pct'      => 75.0,
            'percentage'        => 75.0,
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
        'action_id'               => 'act_brw_seed_' . $suffix,
        'action_ledger_json'      => wp_json_encode([]),
        'is_test_fixture'         => 1,
        'started_at'              => current_time('mysql'),
        'submitted_at'            => current_time('mysql'),
    ]);
    assertRunnerRise2(true, "Seeded completed rehearsal fixture with debrief data");

    logRise2("\n--- Section 3: Headless Chrome CDP Verification ---");
    $jsScript = __DIR__ . '/RiseSlice2DebriefBrowserTest.js';

    $cmd = 'node "' . $jsScript . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --parent-cookie "' . $parentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --evidence-dir "' . $evidenceDir . '"';

    $childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_rise2_out_');
    $childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_rise2_err_');
    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDev, 'r'],
        1 => ['file', $childStdoutFile, 'wb'],
        2 => ['file', $childStderrFile, 'wb'],
    ];

    $browserExitCode = 1;
    $process = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (is_resource($process)) {
        $startTime = microtime(true);
        while (true) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                $browserExitCode = (int) $status['exitcode'];
                break;
            }
            if ((microtime(true) - $startTime) > 180) {
                $pid = (int) $status['pid'];
                if (PHP_OS_FAMILY === 'Windows' && $pid > 0) {
                    @exec("taskkill /PID {$pid} /T /F 2>&1");
                }
                $browserExitCode = 124;
                break;
            }
            usleep(150000);
        }
        @proc_close($process);
    }

    foreach ([[$childStdoutFile, ''], [$childStderrFile, '  [STDERR] ']] as [$file, $prefix]) {
        if (is_file($file)) {
            $txt = (string) file_get_contents($file);
            if ($txt !== '') {
                foreach (explode("\n", rtrim($txt, "\r\n")) as $line) {
                    logRise2($prefix . rtrim($line, "\r"));
                }
            }
            @unlink($file);
        }
    }

    assertRunnerRise2($browserExitCode === 0, "Headless Chrome CDP test suite finished with exit code {$browserExitCode}");
} catch (\Throwable $e) {
    logRise2('  [ERROR] Uncaught exception: ' . $e->getMessage());
    $failed++;
} finally {
    logRise2("\n--- Section 4: Clean Up Disposable Fixtures ---");
    foreach ($createdUserIds as $uId) {
        $planRepo->deletePlansForStudent($uId);
        $rehearsalRepo->deleteAttemptsForStudent($uId);
        $wpdb->delete("{$p}cnm_parent_student_mappings", ['student_id' => $uId], ['%d']);
        $wpdb->delete("{$p}cnm_parent_student_mappings", ['parent_id' => $uId], ['%d']);
        $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $uId], ['%d']);
        $wpdb->delete("{$p}cnm_entitlement_audit_log", ['student_id' => $uId], ['%d']);
        wp_delete_user($uId);
        logRise2("  [CLEANUP] Deleted disposable test user {$uId}");
    }

    $remainingUsers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}users WHERE user_login LIKE 'rise2b_%'");
    $remainingEnts  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_entitlements WHERE source IN ('rise2_browser_test', 'rise2_test')");
    assertRunnerRise2($remainingUsers === 0, 'Zero leftover test users in wp_users');
    assertRunnerRise2($remainingEnts === 0, 'Zero leftover test entitlements');

    if (!empty($createdUserIds)) {
        $uList = implode(',', array_map('intval', $createdUserIds));
        $nAttempts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_rise_rehearsal_attempts WHERE student_id IN ({$uList})");
        $nPlans = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_rise_exam_plans WHERE student_id IN ({$uList})");
        assertRunnerRise2($nAttempts === 0 && $nPlans === 0, "Zero leftover fixture rows in cnm_rise_rehearsal_attempts and cnm_rise_exam_plans");
    }

    logRise2("\n--- Section 5: Post-Run Database Invariants ---");
    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $s4657After    = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 4657");
    $rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    assertRunnerRise2($s96ScoreAfter && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01, 'Post-check: Student 96 score row 167 = 175.00');
    assertRunnerRise2($s96ToolsAfter === 17, 'Post-check: Student 96 universal tool states count = 17');
    assertRunnerRise2(!empty($s95Row24After) && ($s95Row24After['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Post-check: Student 95 row 24 intact');
    assertRunnerRise2($s4657After === $s4657Before, 'Post-check: Historical student 4657 rows unchanged');
    assertRunnerRise2($rev336After === 2, 'Post-check: Founder review rows 336 and 337 intact');
}

logRise2("\n====================================================================");
logRise2("  BROWSER RUNNER SUMMARY: {$passed} PASSED, {$failed} FAILED");
logRise2("====================================================================\n");

exit($failed > 0 ? 1 : 0);
