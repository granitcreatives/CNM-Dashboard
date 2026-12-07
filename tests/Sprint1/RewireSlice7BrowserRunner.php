<?php
declare(strict_types=1);

/**
 * REWIRE Slice 7 Browser Runner: Circle of Control, Study Pattern Bugs, Mentor Share, Reset Routine.
 *
 * Seeds a disposable entitled student (with an assigned disposable mentor), runs the Headless Chrome
 * CDP suite (RewireSlice7BrowserTest.js) and cleans up every fixture. Preserves protected invariants.
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function logRewire7(string $msg): void {
    fwrite(STDOUT, $msg . PHP_EOL);
}

function assertRunner7(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logRewire7("  [PASS] {$msg}");
    } else {
        $failed++;
        logRewire7("  [FAIL] {$msg}");
    }
}

logRewire7("\n====================================================================");
logRewire7("  REWIRE SLICE 7 (CONTRACTS, RESET, BUGS & MENTOR SHARE) BROWSER RUNNER");
logRewire7("====================================================================\n");

// Section 1: Pre-run invariants
logRewire7('--- Section 1: Pre-Run Database Invariants ---');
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
    fwrite(STDERR, 'FATAL: Pre-test database invariant check failed. Aborting.' . PHP_EOL);
    exit(1);
}
assertRunner7(true, 'Pre-run protected historical DB invariants verified intact');

$suffix      = substr(md5(uniqid('rewire_s7brw_', true)), 0, 8);
$evidenceDir = dirname(__DIR__, 2) . '/founder_evidence/rewire_slice7';
if (!is_dir($evidenceDir)) {
    @mkdir($evidenceDir, 0777, true);
}

$entRepo = new \CNM\Dashboard\Database\EntitlementRepository();
$repo    = new \CNM\Dashboard\Database\Rewire\RewireContractsRepository();

// Purge orphan fixtures from interrupted runs.
$orphanUsers = $wpdb->get_col("SELECT ID FROM {$p}users WHERE user_login LIKE 'rw7b_%'");
foreach ($orphanUsers as $orphanId) {
    $orphanId = (int) $orphanId;
    if (in_array($orphanId, [95, 96, 4657], true)) {
        continue;
    }
    $repo->deleteStateForStudent($orphanId);
    $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $orphanId], ['%d']);
    $wpdb->delete("{$p}cnm_entitlement_audit_log", ['student_id' => $orphanId], ['%d']);
    wp_delete_user($orphanId);
}
$wpdb->query("DELETE FROM {$p}cnm_entitlements WHERE source = 's7_browser_test'");
$wpdb->query("DELETE FROM {$p}cnm_entitlement_audit_log WHERE product_code = 'rewire' AND student_id NOT IN (SELECT ID FROM {$p}users)");

$createdUserIds = [];

try {
    logRewire7("\n--- Section 2: Seeding Disposable Student & Mentor ---");

    $studentId = wp_create_user("rw7b_stu_{$suffix}", 'TestPass123!@#', "rw7b_stu_{$suffix}@test.local");
    (new WP_User($studentId))->set_role('student');
    update_user_meta($studentId, 'cnm_onboarding_completed', 1);
    update_user_meta($studentId, 'cnm_target_exam', 'JEE');
    $entRepo->grantEntitlement($studentId, 'rewire', ['source' => 's7_browser_test', 'is_unlimited' => true]);
    $createdUserIds[] = $studentId;

    $mentorId = wp_create_user("rw7b_men_{$suffix}", 'TestPass123!@#', "rw7b_men_{$suffix}@test.local");
    (new WP_User($mentorId))->set_role('mentor');
    $createdUserIds[] = $mentorId;
    update_user_meta($studentId, 'cnm_assigned_mentor_id', $mentorId);

    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    assertRunner7($studentId > 0 && $mentorId > 0, "Seeded disposable student (#{$studentId}) with assigned mentor (#{$mentorId})");

    logRewire7("\n--- Section 3: Headless Chrome CDP Verification ---");
    $jsScript = __DIR__ . '/RewireSlice7BrowserTest.js';

    $cmd = 'node "' . $jsScript . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --evidence-dir "' . $evidenceDir . '"';

    $childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_rw7_out_');
    $childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_rw7_err_');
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
                    logRewire7($prefix . rtrim($line, "\r"));
                }
            }
            @unlink($file);
        }
    }

    assertRunner7($browserExitCode === 0, "Headless Chrome CDP test suite finished with exit code {$browserExitCode}");
} catch (\Throwable $e) {
    logRewire7('  [ERROR] Uncaught exception: ' . $e->getMessage());
    $failed++;
} finally {
    logRewire7("\n--- Section 4: Clean Up Disposable Fixtures ---");
    foreach ($createdUserIds as $uId) {
        $repo->deleteStateForStudent($uId);
        $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $uId], ['%d']);
        $wpdb->delete("{$p}cnm_entitlement_audit_log", ['student_id' => $uId], ['%d']);
        delete_user_meta($uId, 'cnm_assigned_mentor_id');
        wp_delete_user($uId);
        logRewire7("  [CLEANUP] Deleted disposable test user {$uId}");
    }

    $remainingUsers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}users WHERE user_login LIKE 'rw7b_%'");
    $remainingEnts  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_entitlements WHERE source IN ('s7_browser_test', 's7_test')");
    assertRunner7($remainingUsers === 0, 'Zero leftover test users in wp_users');
    assertRunner7($remainingEnts === 0, 'Zero leftover test entitlements');

    if (!empty($createdUserIds)) {
        $uList = implode(',', array_map('intval', $createdUserIds));
        foreach ([
            'cnm_universal_tool_states', 'cnm_universal_tool_history', 'cnm_rewire_entries',
            'cnm_rewire_mentor_snapshots', 'cnm_entitlements', 'cnm_entitlement_audit_log',
        ] as $tbl) {
            $n = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}{$tbl} WHERE student_id IN ({$uList})");
            assertRunner7($n === 0, "Zero leftover fixture rows in {$tbl}");
        }
    }

    logRewire7("\n--- Section 5: Post-Run Database Invariants ---");
    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $s4657After    = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 4657");
    $rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    assertRunner7($s96ScoreAfter && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01, 'Post-check: Student 96 score row 167 = 175.00');
    assertRunner7($s96ToolsAfter === 17, 'Post-check: Student 96 universal tool states count = 17');
    assertRunner7(!empty($s95Row24After) && ($s95Row24After['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Post-check: Student 95 row 24 intact');
    assertRunner7($s4657After === $s4657Before, 'Post-check: Historical student 4657 rows unchanged');
    assertRunner7($rev336After === 2, 'Post-check: Founder review rows 336 and 337 intact');
}

logRewire7("\n====================================================================");
logRewire7("  BROWSER RUNNER SUMMARY: {$passed} PASSED, {$failed} FAILED");
logRewire7("====================================================================\n");

exit($failed > 0 ? 1 : 0);
