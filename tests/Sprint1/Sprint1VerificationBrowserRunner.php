<?php
declare(strict_types=1);

/**
 * Sprint 1 Verification Browser Runner
 * Seeds disposable student, runs Headless Chrome CDP suite, verifies database invariants.
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function logS1(string $msg): void {
    fwrite(STDOUT, $msg . PHP_EOL);
}

function assertRunnerS1(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logS1("  [PASS] {$msg}");
    } else {
        $failed++;
        logS1("  [FAIL] {$msg}");
    }
}

logS1("\n====================================================================");
logS1("  SPRINT 1 CDP VERIFICATION & RUNTIME AUDIT");
logS1("====================================================================\n");

// 1. Invariants check before test
logS1("--- Step 1: Pre-Run Database Invariants Check ---");
$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
$utsTotalBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states");

$invPrePass = (
    $s96ScoreBefore
    && abs((float) $s96ScoreBefore['score_obtained'] - 175.00) < 0.01
    && $s96ToolsBefore === 17
    && !empty($s95Row24Before)
    && (int)$s95Row24Before['student_id'] === 95
    && $rev336Before === 2
);

assertRunnerS1($invPrePass, "All 4 historical database invariants verified 100% intact before run");
if (!$invPrePass) {
    fwrite(STDERR, "FATAL: Pre-test invariant check failed. Aborting.\n");
    exit(1);
}

$suffix = substr(md5(uniqid('sprint1_cdp_', true)), 0, 8);
$evidenceDir = dirname(__DIR__, 2) . '/founder_evidence/sprint1_verification';
if (!is_dir($evidenceDir)) {
    @mkdir($evidenceDir, 0777, true);
}

$createdUserIds = [];

try {
    logS1("\n--- Step 2: Seeding Disposable Student & Entitlements ---");
    $studentId = wp_create_user("s1_test_{$suffix}", 'TestPass123!@#', "s1_test_{$suffix}@test.local");
    (new WP_User($studentId))->set_role('student');
    update_user_meta($studentId, 'cnm_onboarding_completed', 1);
    update_user_meta($studentId, 'cnm_target_exam', 'JEE');

    $entRepo = new \CNM\Dashboard\Database\EntitlementRepository();
    $entRepo->grantEntitlement($studentId, 'rise', ['source' => 's1_cdp_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentId, 'reinforce', ['source' => 's1_cdp_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentId, 'refocus', ['source' => 's1_cdp_test', 'is_unlimited' => true]);
    $createdUserIds[] = $studentId;

    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    assertRunnerS1($studentId > 0, "Seeded disposable student (#{$studentId}) with RISE, REINFORCE & REFOCUS entitlements");

    // Also seed a non-onboarded student for onboarding flow verification
    $onbStudentId = wp_create_user("s1_onb_{$suffix}", 'TestPass123!@#', "s1_onb_{$suffix}@test.local");
    (new WP_User($onbStudentId))->set_role('student');
    $createdUserIds[] = $onbStudentId;
    $onboardCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($onbStudentId, time() + 3600, 'logged_in');
    assertRunnerS1($onbStudentId > 0, "Seeded non-onboarded student (#{$onbStudentId}) for onboarding verification");

    // Also test GET /dashboard write-safety for this student
    $utsBeforeGet = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = %d", $studentId));
    
    // Simulate GET /dashboard
    $ch = curl_init('http://cnm-student-dashboard.local/dashboard');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIE, $studentCookie);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $dashboardHtml = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $utsAfterGet = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = %d", $studentId));
    assertRunnerS1($httpCode === 200, "GET /dashboard returned HTTP 200 OK");
    assertRunnerS1($utsAfterGet === $utsBeforeGet, "Zero database writes on GET /dashboard (UTS count remained {$utsBeforeGet})");

    logS1("\n--- Step 3: Executing Headless Chrome CDP Verification Suite ---");
    $jsScript = __DIR__ . '/Sprint1VerificationBrowserTest.js';
    $cmd = 'node "' . $jsScript . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --onboard-cookie "' . $onboardCookie . '"'
        . ' --evidence-dir "' . $evidenceDir . '"';

    $childStdoutFile = tempnam(sys_get_temp_dir(), 's1_out_');
    $childStderrFile = tempnam(sys_get_temp_dir(), 's1_err_');
    $descriptors = [
        0 => ['file', 'NUL', 'r'],
        1 => ['file', $childStdoutFile, 'wb'],
        2 => ['file', $childStderrFile, 'wb'],
    ];

    $process = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    $browserExitCode = 1;
    if (is_resource($process)) {
        $startTime = microtime(true);
        while (true) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                $browserExitCode = (int) $status['exitcode'];
                break;
            }
            if ((microtime(true) - $startTime) > 60) {
                $pid = (int) $status['pid'];
                if ($pid > 0) @exec("taskkill /PID {$pid} /T /F 2>&1");
                $browserExitCode = 124;
                break;
            }
            usleep(150000);
        }
        @proc_close($process);
    }

    if (is_file($childStdoutFile)) {
        echo file_get_contents($childStdoutFile);
        @unlink($childStdoutFile);
    }
    if (is_file($childStderrFile)) {
        $err = file_get_contents($childStderrFile);
        if ($err) echo "STDERR: " . $err;
        @unlink($childStderrFile);
    }

    assertRunnerS1($browserExitCode === 0, "Headless Chrome CDP suite completed with exit code 0");

} finally {
    logS1("\n--- Step 4: Cleanup & Post-Run Invariants Verification ---");
    foreach ($createdUserIds as $delId) {
        $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $delId], ['%d']);
        $wpdb->delete("{$p}cnm_entitlement_audit_log", ['student_id' => $delId], ['%d']);
        $wpdb->delete("{$p}cnm_universal_tool_states", ['student_id' => $delId], ['%d']);
        wp_delete_user($delId);
        logS1("  [CLEANUP] Deleted disposable test student (#{$delId})");
    }

    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
    $utsTotalAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states");

    $invPostPass = (
        $s96ScoreAfter
        && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01
        && $s96ToolsAfter === 17
        && !empty($s95Row24After)
        && (int)$s95Row24After['student_id'] === 95
        && $rev336After === 2
        && $utsTotalAfter === $utsTotalBefore
    );

    assertRunnerS1($invPostPass, "All 4 historical database invariants verified 100% intact after run (total UTS remained {$utsTotalBefore})");
}

logS1("\n====================================================================");
logS1("  SPRINT 1 AUDIT COMPLETE: Passed={$passed}, Failed={$failed}");
logS1("====================================================================\n");

if ($failed > 0) {
    exit(1);
}
exit(0);
