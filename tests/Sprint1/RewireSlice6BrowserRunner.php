<?php
declare(strict_types=1);

/**
 * REWIRE Slice 6 Browser Runner — Mindset Workspace & Reflective Logs
 *
 * Orchestrates Headless Chrome CDP verification across 1440x900, 390x844, and 320px for:
 * 1. Mindset Workspace (/dashboard/rewire):
 *    - Hero orientation, badge, and [Private to student] privacy indicator
 *    - Tab switching between MVD, Inner Study Script, and Self-Definition Statement
 *    - Language toggle (English / Hinglish) for Inner Study Script prompts
 *    - MVD hours adjustment, component checklist, and active MVD toggle
 *    - Self-Definition Statement inputs and Winner's Identity mantra
 * 2. Reflective Logs (/dashboard/rewire/logs):
 *    - Inner Critic Externalization Log (name selection, triggers, phrases, reframe protocol)
 *    - Learning Ledger (Error types A/B/C/D, root cause, corrective action, review toggle)
 *    - Daily Win Log (effort, discipline, learning, persistence proof)
 * 3. Responsive UI & Accessibility:
 *    - Zero horizontal overflow (scrollWidth <= clientWidth) across 1440px, 390px, 320px
 *    - Touch targets >= 44x44px on all primary interactive buttons & inputs
 * 4. Pre & Post Historical Database Invariants audit
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;
$logBuffer = '';

function logRewire(string $msg): void {
    global $logBuffer;
    $logBuffer .= $msg . PHP_EOL;
    fwrite(STDOUT, $msg . PHP_EOL);
}

function assertBrowserRunner(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logRewire("  [PASS] {$msg}");
    } else {
        $failed++;
        logRewire("  [FAIL] {$msg}");
    }
}

logRewire("\n====================================================================");
logRewire("  REWIRE SLICE 6 (MINDSET WORKSPACE & LOGS) BROWSER RUNNER");
logRewire("====================================================================\n");

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Run Database Invariant Verification
// -----------------------------------------------------------------------------
logRewire("--- Section 1: Pre-Run Database Invariant Verification ---");
$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

if (
    !$s96ScoreBefore
    || abs((float) $s96ScoreBefore['score_obtained'] - 175.00) >= 0.01
    || $s96ToolsBefore !== 17
    || empty($s95Row24Before)
    || $rev336Before !== 2
) {
    fwrite(STDERR, "FATAL: Pre-test database invariant check failed. Aborting." . PHP_EOL);
    exit(1);
}

assertBrowserRunner(true, 'Pre-run protected historical DB invariants verified intact');

$suffix = substr(md5(uniqid('rewire_brw_', true)), 0, 8);
$evidenceDir = dirname(__DIR__, 2) . '/founder_evidence/rewire_slice6';
if (!is_dir($evidenceDir)) {
    @mkdir($evidenceDir, 0777, true);
}

$entRepo = new \CNM\Dashboard\Database\EntitlementRepository();
$repo    = new \CNM\Dashboard\Database\Rewire\RewireWorkspaceRepository();

// Purge any orphan test fixtures from previous interrupted runs
$orphanUsers = $wpdb->get_col("SELECT ID FROM {$p}users WHERE user_login LIKE 'rw_%'");
foreach ($orphanUsers as $orphanId) {
    $orphanId = (int) $orphanId;
    $repo->deleteStateForStudent($orphanId);
    $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $orphanId], ['%d']);
    $wpdb->delete("{$p}cnm_entitlement_audit_log", ['student_id' => $orphanId], ['%d']);
    wp_delete_user($orphanId);
}
$wpdb->query("DELETE FROM {$p}cnm_entitlements WHERE source IN ('slice6_test', 's6_test', 'slice6_browser_test')");
$wpdb->query("DELETE FROM {$p}cnm_entitlement_audit_log WHERE product_code = 'rewire' AND student_id NOT IN (SELECT ID FROM {$p}users)");

$createdUserIds = [];

try {
    // -------------------------------------------------------------------------
    // SECTION 2: Seed Disposable Student
    // -------------------------------------------------------------------------
    logRewire("\n--- Section 2: Seeding Disposable Student ---");

    $studentEmail = "rw_brw_{$suffix}@test.local";
    $studentId = wp_create_user("rw_brw_user_{$suffix}", 'TestPass123!@#', $studentEmail);
    (new WP_User($studentId))->set_role('student');
    update_user_meta($studentId, 'cnm_onboarding_completed', 1);
    update_user_meta($studentId, 'cnm_target_exam', 'JEE');
    $entRepo->grantEntitlement($studentId, 'rewire', ['source' => 'slice6_browser_test', 'is_unlimited' => true]);
    $createdUserIds[] = $studentId;

    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');

    assertBrowserRunner(true, "Seeded disposable student (#{$studentId}) with REWIRE entitlement");

    // -------------------------------------------------------------------------
    // SECTION 3: Execute Headless Chrome CDP Verification
    // -------------------------------------------------------------------------
    logRewire("\n--- Section 3: Headless Chrome CDP Verification ---");
    $jsScript = __DIR__ . '/RewireSlice6BrowserTest.js';

    $cmd = 'node "' . $jsScript . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --evidence-dir "' . $evidenceDir . '"';

    $childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_rw6_out_');
    $childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_rw6_err_');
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

    if (is_file($childStdoutFile)) {
        $outTxt = (string) file_get_contents($childStdoutFile);
        if ($outTxt !== '') {
            foreach (explode("\n", rtrim($outTxt, "\r\n")) as $line) {
                logRewire(rtrim($line, "\r"));
            }
        }
        @unlink($childStdoutFile);
    }

    if (is_file($childStderrFile)) {
        $errTxt = (string) file_get_contents($childStderrFile);
        if ($errTxt !== '') {
            foreach (explode("\n", rtrim($errTxt, "\r\n")) as $line) {
                logRewire('  [STDERR] ' . rtrim($line, "\r"));
            }
        }
        @unlink($childStderrFile);
    }

    assertBrowserRunner($browserExitCode === 0, "Headless Chrome CDP test suite finished with exit code {$browserExitCode}");

} catch (\Throwable $e) {
    logRewire("  [ERROR] Uncaught exception: " . $e->getMessage());
    $failed++;
} finally {
    // -------------------------------------------------------------------------
    // SECTION 4: Clean Up Disposable Test Fixtures
    // -------------------------------------------------------------------------
    logRewire("\n--- Section 4: Clean Up Disposable Fixtures ---");
    foreach ($createdUserIds as $uId) {
        $repo->deleteStateForStudent($uId);
        $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $uId], ['%d']);
        $wpdb->delete("{$p}cnm_entitlement_audit_log", ['student_id' => $uId], ['%d']);
        wp_delete_user($uId);
        logRewire("  [CLEANUP] Deleted disposable test user {$uId}");
    }

    // Assert zero leftover test rows remain in all affected tables
    $remainingUsers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}users WHERE user_login LIKE 'rw_%'");
    $remainingEnts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_entitlements WHERE source IN ('s6_test', 'slice6_test', 'slice6_browser_test')");
    $remainingStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id NOT IN (95, 96, 4657) AND tool_type = 'rewire_workspace'");
    $remainingEntries = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_rewire_entries WHERE student_id NOT IN (95, 96, 4657)");

    assertBrowserRunner($remainingUsers === 0, 'Zero leftover test users in wp_users');
    assertBrowserRunner($remainingEnts === 0, 'Zero leftover test entitlements in wp_cnm_entitlements');
    assertBrowserRunner($remainingStates === 0, 'Zero leftover test states in wp_cnm_universal_tool_states');
    assertBrowserRunner($remainingEntries === 0, 'Zero leftover test entries in wp_cnm_rewire_entries');

    if (!empty($createdUserIds)) {
        $uList = implode(',', array_map('intval', $createdUserIds));
        $resUserStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id IN ({$uList})");
        $resUserHistory = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_history WHERE student_id IN ({$uList})");
        $resUserEntries = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_rewire_entries WHERE student_id IN ({$uList})");
        $resUserEnts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_entitlements WHERE student_id IN ({$uList})");
        $resUserAudit = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_entitlement_audit_log WHERE student_id IN ({$uList})");

        assertBrowserRunner($resUserStates === 0, 'Zero leftover test user states in cnm_universal_tool_states');
        assertBrowserRunner($resUserHistory === 0, 'Zero leftover test user history in cnm_universal_tool_history');
        assertBrowserRunner($resUserEntries === 0, 'Zero leftover test user entries in cnm_rewire_entries');
        assertBrowserRunner($resUserEnts === 0, 'Zero leftover test user entitlements in cnm_entitlements');
        assertBrowserRunner($resUserAudit === 0, 'Zero leftover test user audit logs in cnm_entitlement_audit_log');
    }

    // -------------------------------------------------------------------------
    // SECTION 5: Post-Run Database Invariant Verification
    // -------------------------------------------------------------------------
    logRewire("\n--- Section 5: Post-Run Database Invariant Verification ---");
    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    assertBrowserRunner(
        $s96ScoreAfter && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01,
        'Post-check: Student 96 score row 167 = 175.00'
    );
    assertBrowserRunner($s96ToolsAfter === 17, 'Post-check: Student 96 universal tool states count = 17');
    assertBrowserRunner(
        !empty($s95Row24After) && ($s95Row24After['updated_at'] ?? '') === '2026-10-24 01:36:31',
        'Post-check: Student 95 row 24 intact'
    );
    assertBrowserRunner($rev336After === 2, 'Post-check: Founder review rows 336 and 337 intact');
}

logRewire("\n====================================================================");
logRewire("  BROWSER RUNNER SUMMARY: {$passed} PASSED, {$failed} FAILED");
logRewire("====================================================================\n");

if ($failed > 0) {
    exit(1);
}
exit(0);
