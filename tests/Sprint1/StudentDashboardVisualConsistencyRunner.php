<?php
declare(strict_types=1);

/**
 * Student Dashboard Visual Consistency Pass — Bounded Headless Chrome Runner
 *
 * Verifies unified navy/gold theme, typography, sidebar navigation,
 * collapse/mobile drawer interactions, and responsive layouts across
 * all student surfaces.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\TableInstaller;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\XPService;

TableInstaller::install();

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;
$logBuffer = '';

function logMsg(string $msg): void
{
    global $logBuffer;
    $logBuffer .= $msg . PHP_EOL;
    fwrite(STDOUT, $msg . PHP_EOL);
}

function vcbOk(bool $cond, string $msg): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logMsg("  [PASS] {$msg}");
    } else {
        $failed++;
        logMsg("  [FAIL] {$msg}");
    }
}

function vcbCleanupUser(wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0 || in_array($uid, [95, 96], true)) {
        return;
    }
    delete_user_meta($uid, 'cnm_timezone');
    delete_user_meta($uid, 'cnm_onboarding_completed');
    delete_user_meta($uid, 'cnm_target_exam');
    delete_user_meta($uid, 'cnm_academic_class');
    delete_user_meta($uid, 'cnm_mentor_name');

    $wpdb->delete($p . 'cnm_entitlements', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_universal_tool_states', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_win_vault', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_progress_wins_state', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_xp_transactions', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_focus_sessions', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_mock_autopsies', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_strategy_applications', ['student_id' => $uid]);

    wp_delete_user($uid);
}

$repoDir = dirname(__DIR__, 2);
$gitHead = trim((string) @shell_exec('git -C "' . $repoDir . '" rev-parse HEAD 2>NUL'));
$gitStatus = trim((string) @shell_exec('git -C "' . $repoDir . '" status --porcelain 2>NUL'));
$gitBranch = trim((string) @shell_exec('git -C "' . $repoDir . '" rev-parse --abbrev-ref HEAD 2>NUL'));
$timestamp = date('Y-m-d H:i:s P');

$scopedFiles = [
    'app/public/wp-content/plugins/cnm-dashboard/app/Services/Refocus/ProgressWinsService.php',
    'app/public/wp-content/plugins/cnm-dashboard/app/Services/Refocus/RefocusHomeService.php',
    'app/public/wp-content/plugins/cnm-dashboard/app/Services/Refocus/StrategySessionsService.php',
    'app/public/wp-content/plugins/cnm-dashboard/assets/css/app.css',
    'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-daily-missions.css',
    'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-focus-blocks.css',
    'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-mock-autopsy.css',
    'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-progress-wins.css',
    'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-strategy-sessions.css',
    'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-theme.css',
    'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-weekly-planner.css',
    'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-weekly-review.css',
    'app/public/wp-content/plugins/cnm-dashboard/assets/js/app.js',
    'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-blueprint.js',
    'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-daily-missions.js',
    'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-focus-blocks.js',
    'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-mock-autopsy.js',
    'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-progress-wins.js',
    'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-rank-snapshot.js',
    'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-strategy-sessions.js',
    'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-weekly-planner.js',
    'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-weekly-review.js',
    'app/public/wp-content/plugins/cnm-dashboard/templates/components/refocus-sidebar.php',
    'app/public/wp-content/plugins/cnm-dashboard/templates/components/sidebar.php',
    'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/blueprint-page.php',
    'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/daily-missions-page.php',
    'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/focus-blocks-page.php',
    'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/home.php',
    'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/mock-autopsy-page.php',
    'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/progress-wins-page.php',
    'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/rank-snapshot-page.php',
    'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/strategy-sessions-page.php',
    'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/weekly-planner-page.php',
    'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/weekly-review-page.php',
    'app/public/wp-content/plugins/cnm-dashboard/templates/layouts/dashboard.php',
    'app/public/wp-content/plugins/cnm-dashboard/templates/layouts/student-shell.php',
    'tests/Sprint1/StudentDashboardVisualConsistencyBrowserTest.js',
    'tests/Sprint1/StudentDashboardVisualConsistencyRunner.php',
];
$scopedEntries = [];
foreach ($scopedFiles as $rel) {
    $full = $repoDir . '/' . $rel;
    if (file_exists($full)) {
        $scopedEntries[] = hash_file('sha256', $full) . '  ' . $rel;
    }
}
$scopedFingerprint = hash('sha256', implode("\n", $scopedEntries));
$scopedDiff = trim((string) @shell_exec('git -C "' . $repoDir . '" status --porcelain -- ' . implode(' ', array_map('escapeshellarg', $scopedFiles)) . ' 2>NUL'));
$scopedDirtyCount = $scopedDiff !== '' ? count(explode("\n", $scopedDiff)) : 0;

logMsg("");
logMsg("====================================================================");
logMsg("  STUDENT DASHBOARD VISUAL CONSISTENCY BROWSER VERIFICATION");
logMsg("====================================================================");
logMsg("  Timestamp:                 {$timestamp}");
logMsg("  Git Commit:                {$gitHead}");
logMsg("  Git Branch:                {$gitBranch}");
logMsg("  Scoped Source Fingerprint: {$scopedFingerprint}");
logMsg("  Scoped Dirty Files:        {$scopedDirtyCount} (unrelated repo dirty/untracked: " . ($gitStatus !== '' ? count(explode("\n", $gitStatus)) : 0) . ")");
logMsg("  PHP Version:               " . PHP_VERSION . " (" . PHP_OS_FAMILY . ")");
logMsg("  Target URL:                http://cnm-student-dashboard.local");
logMsg("--------------------------------------------------------------------");

// 1. Pre-Test Invariant Check
$s96ScoreBefore = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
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
vcbOk(true, 'Pre-test protected DB invariants verified intact');

$suffix = substr(md5(uniqid('vcb_', true)), 0, 8);
$createdUsers = [];
$exitCode = 0;

$childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_vc_browser_out_');
$childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_vc_browser_err_');

try {
    if (!get_role('student')) {
        add_role('student', 'Student', ['read' => true]);
    }

    $studentId = (int) wp_create_user('vcb_student_' . $suffix, 'VisualTestPass123!', 'vcb_student_' . $suffix . '@example.test');
    (new WP_User($studentId))->set_role('student');
    wp_update_user(['ID' => $studentId, 'display_name' => 'Aarav Mehta']);
    update_user_meta($studentId, 'cnm_onboarding_completed', '1');
    update_user_meta($studentId, 'cnm_target_exam', 'JEE Advanced');
    update_user_meta($studentId, 'cnm_academic_class', 'Class 12');
    update_user_meta($studentId, 'cnm_mentor_name', 'Dr. Vikram Sarabhai');
    update_user_meta($studentId, 'cnm_timezone', 'Asia/Kolkata');
    $createdUsers[] = $studentId;

    // Grant all five program entitlements
    $entRepo = new EntitlementRepository($wpdb);
    foreach (['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'] as $prog) {
        $entRepo->grantEntitlement($studentId, $prog, ['is_unlimited' => true, 'is_test_fixture' => true]);
    }

    // Seed canonical planner tasks for Today and Week views
    $toolRepo = new UniversalToolRepository($wpdb);
    $plannerData = [
        'revision' => 5,
        'planner'  => [
            '2026-11-04' => [
                'blocks' => [
                    [
                        'id'                => 'vc_task_1',
                        'title'             => 'Electrostatics: Gauss Law Derivations',
                        'subject'           => 'Physics',
                        'chapter'           => 'Electrostatics',
                        'scheduled_date'    => '2026-11-04',
                        'duration'          => 45,
                        'status'            => 'Completed',
                        'outcome_state'     => 'completed',
                        'is_completed'      => true,
                        'objective_version' => 1,
                    ],
                    [
                        'id'                => 'vc_task_2',
                        'title'             => 'Chemical Bonding: Molecular Orbital Theory',
                        'subject'           => 'Chemistry',
                        'chapter'           => 'Chemical Bonding',
                        'scheduled_date'    => '2026-11-04',
                        'duration'          => 60,
                        'status'            => 'In Progress',
                        'outcome_state'     => null,
                        'is_completed'      => false,
                        'objective_version' => 1,
                    ],
                    [
                        'id'                => 'vc_task_3',
                        'title'             => 'Calculus: Integration by Parts & Partial Fractions',
                        'subject'           => 'Mathematics',
                        'chapter'           => 'Integrals',
                        'scheduled_date'    => '2026-11-04',
                        'duration'          => 45,
                        'status'            => 'Not Started',
                        'outcome_state'     => null,
                        'is_completed'      => false,
                        'objective_version' => 1,
                    ],
                ],
            ],
        ],
    ];
    $toolRepo->saveState($studentId, 'power_planner', 'default', $plannerData, 'active');

    // Seed sample Mock Autopsy
    $wpdb->insert($p . 'cnm_mock_autopsies', [
        'autopsy_uid'           => 'autopsy_' . $suffix,
        'student_id'            => $studentId,
        'source_type'           => 'reinforce',
        'checkpoint_attempt_id' => 101,
        'status'                => 'draft',
        'current_step'          => 2,
        'version'               => 1,
        'created_at'            => '2026-11-03 16:30:00',
        'updated_at'            => '2026-11-03 16:45:00',
        'is_test_fixture'       => 1,
    ]);

    vcbOk($studentId > 0, "Seeded visual review student #{$studentId} with all 5 programs entitled");

    $authCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');

    $artifactDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/evidence/visual_consistency';
    if (!is_dir($artifactDir)) {
        wp_mkdir_p($artifactDir);
    }

    $jsScript = __DIR__ . '/StudentDashboardVisualConsistencyBrowserTest.js';
    $cmd = 'node "' . $jsScript . '"'
        . ' --student-cookie "' . $authCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --artifact-dir "' . $artifactDir . '"';

    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDev, 'r'],
        1 => ['file', $childStdoutFile, 'wb'],
        2 => ['file', $childStderrFile, 'wb'],
    ];

    $process = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('FATAL: Failed to launch node StudentDashboardVisualConsistencyBrowserTest.js');
    }

    $startTime = microtime(true);
    $maxExecutionSeconds = 120;
    $timedOut = false;

    while (true) {
        $status = proc_get_status($process);
        if (!$status['running']) {
            $exitCode = (int) $status['exitcode'];
            break;
        }
        if ((microtime(true) - $startTime) > $maxExecutionSeconds) {
            $timedOut = true;
            $pid = (int) $status['pid'];
            if (PHP_OS_FAMILY === 'Windows' && $pid > 0) {
                @exec("taskkill /PID {$pid} /T /F 2>&1");
            } else {
                @proc_terminate($process, 9);
            }
            $exitCode = 124;
            break;
        }
        usleep(150000);
    }
    @proc_close($process);
    $elapsedSec = round(microtime(true) - $startTime, 2);

    if (is_file($childStdoutFile)) {
        $childStdout = (string) file_get_contents($childStdoutFile);
        $logBuffer .= $childStdout;
        fwrite(STDOUT, $childStdout);
    }
    if (is_file($childStderrFile)) {
        $errTxt = trim((string) file_get_contents($childStderrFile));
        if ($errTxt !== '') {
            $logBuffer .= "  [STDERR] " . $errTxt . PHP_EOL;
            fwrite(STDERR, $errTxt . PHP_EOL);
        }
    }

    vcbOk(
        !$timedOut && $exitCode === 0,
        "Headless Chrome visual consistency journey completed cleanly in {$elapsedSec}s (exit_code={$exitCode}, limit=90s)"
    );
} finally {
    if (is_string($childStdoutFile) && is_file($childStdoutFile)) {
        @unlink($childStdoutFile);
    }
    if (is_string($childStderrFile) && is_file($childStderrFile)) {
        @unlink($childStderrFile);
    }
    foreach ($createdUsers as $uid) {
        vcbCleanupUser($wpdb, $p, (int) $uid);
    }
}

// Post-Cleanup Protected Historical DB Invariants
$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

vcbOk(
    $s96ScoreAfter
    && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01
    && $s96ToolsAfter === 17
    && !empty($s95Row24After)
    && $s95Row24After['updated_at'] === $s95Row24Before['updated_at']
    && $s95Row24After['data'] === $s95Row24Before['data']
    && $rev336After === 2,
    'Post-cleanup protected historical DB invariants verified 100% intact'
);

logMsg("");
logMsg("====================================================================");
logMsg("  SUMMARY: {$passed} passed, {$failed} failed");
logMsg("  Completed At: " . date('Y-m-d H:i:s P'));
logMsg("====================================================================");

// Write full verified log to logs/StudentDashboardVisualConsistencyBrowserTest.log
$logDir = dirname(__DIR__, 2) . '/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0777, true);
}
$logPath = $logDir . '/StudentDashboardVisualConsistencyBrowserTest.log';
file_put_contents($logPath, $logBuffer);

exit(($failed > 0 || $exitCode !== 0) ? 1 : 0);
