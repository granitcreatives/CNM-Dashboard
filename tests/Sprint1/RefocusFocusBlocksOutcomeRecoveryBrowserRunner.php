<?php
declare(strict_types=1);

/**
 * REFOCUS Focus Blocks v1 — Bounded Mission-Outcome Recovery & Stale-Plan Conflict Browser Runner
 *
 * Verifies in real headless Chrome (CDP):
 *   1. Page-load detection of a pending mission-outcome draft and `Resume outcome draft` CTA.
 *   2. Restoration of mission/session identity, selected outcome, remaining effort, scheduling choices,
 *      and action_id, plus authoritative mission-state fetch before submission.
 *   3. Real Daily Missions API response (`missions_view` / `current_revision` / `revision`) and 409 conflict
 *      handling — never claiming "Refreshed latest revision" unless the revision was genuinely refreshed.
 *   4. Both pre-commit interrupted outcome + stale-plan 409 conflict AND post-commit lost outcome response
 *      -> reload -> Resume outcome draft -> retry: one intended outcome, preserved remaining effort,
 *      and zero duplicate rewards or timer minutes.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Services\Refocus\FocusBlocksService;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController;
use CNM\Dashboard\Modules\Refocus\Database\FocusSessionRepository;

global $wpdb;
$p = $wpdb->prefix;

$cliOpts = getopt('', [
    'helper-action::',
    'student-id::',
    'operation::',
    'count::',
    'task-id::',
    'duration-seconds::',
    'artifact-dir::',
]);

if (!empty($cliOpts['helper-action'])) {
    $act = (string) $cliOpts['helper-action'];
    $sid = (int) ($cliOpts['student-id'] ?? 0);
    if ($sid <= 0) {
        fwrite(STDERR, "Invalid student-id\n");
        exit(1);
    }

    if ($act === 'arm_dm_fail') {
        $op  = (string) ($cliOpts['operation'] ?? 'outcome');
        $cnt = max(1, (int) ($cliOpts['count'] ?? 1));
        set_transient('cnm_test_dm_fail_' . $sid, [
            'operation' => $op,
            'remaining' => $cnt,
            'message'   => "Simulated Daily Missions {$op} interruption.",
        ], 180);
        echo PHP_EOL . wp_json_encode(['armed_dm' => true, 'student_id' => $sid, 'operation' => $op, 'remaining' => $cnt]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'clear_fails') {
        delete_transient('cnm_test_dm_fail_' . $sid);
        delete_transient('cnm_test_fb_fail_' . $sid);
        echo PHP_EOL . wp_json_encode(['cleared' => true, 'student_id' => $sid]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'fast_forward_active') {
        $durSecs = max(60, (int) ($cliOpts['duration-seconds'] ?? 1680));
        $activeTable = $p . 'cnm_focus_sessions_active';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$activeTable} WHERE student_id = %d LIMIT 1", $sid), ARRAY_A);
        if (!is_array($row)) {
            echo PHP_EOL . wp_json_encode(['ok' => false, 'error' => 'no_active_session']) . PHP_EOL;
            exit(0);
        }
        $nowDt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $startUtc = $nowDt->modify("-{$durSecs} seconds")->format('Y-m-d H:i:s');
        $intervals = wp_json_encode([['start_utc' => $startUtc, 'end_utc' => null]]);
        $wpdb->update(
            $activeTable,
            [
                'started_at_utc'     => $startUtc,
                'intervals_json'     => $intervals,
                'last_heartbeat_utc' => $nowDt->format('Y-m-d H:i:s'),
            ],
            ['student_id' => $sid]
        );
        echo PHP_EOL . wp_json_encode(['ok' => true, 'duration_seconds' => $durSecs]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'bump_planner_revision') {
        $container = Container::getInstance();
        $toolRepo = $container->make(UniversalToolRepository::class);
        $planSvc = new PlanJourneyService($toolRepo);
        $tz = new DateTimeZone('Asia/Kolkata');
        $todayStr = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
        $extra = $planSvc->createTask($sid, [
            'action_id'      => 'fbor_bump_' . bin2hex(random_bytes(4)),
            'title'          => 'Concurrent tab planner task ' . substr(md5((string) microtime(true)), 0, 5),
            'subject'        => 'Mathematics',
            'task_type'      => 'Revision',
            'objective'      => 'Concurrent planner edit in another tab.',
            'is_unscheduled' => true,
            'duration'       => 20,
        ]);
        echo PHP_EOL . wp_json_encode([
            'bumped'       => true,
            'new_revision' => (int) ($extra['revision'] ?? 0),
            'extra_id'     => (string) ($extra['task']['id'] ?? ''),
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'inspect_state') {
        $tid = trim((string) ($cliOpts['task-id'] ?? ''));
        $container = Container::getInstance();
        $toolRepo = $container->make(UniversalToolRepository::class);
        $planSvc = new PlanJourneyService($toolRepo);
        [$rawData, $rev] = $planSvc->getRawPlannerState($sid);

        $foundBlock = null;
        $foundDate = null;
        $foundBucket = null;
        foreach ((array) ($rawData['planner'] ?? []) as $dKey => $dayBucket) {
            foreach ((array) ($dayBucket['blocks'] ?? []) as $blk) {
                if (is_array($blk) && (string) ($blk['id'] ?? '') === $tid) {
                    $foundBlock = $blk;
                    $foundDate = (string) $dKey;
                    $foundBucket = 'planner';
                    break 2;
                }
            }
        }
        if ($foundBlock === null) {
            foreach ((array) ($rawData['unscheduled'] ?? []) as $blk) {
                if (is_array($blk) && (string) ($blk['id'] ?? '') === $tid) {
                    $foundBlock = $blk;
                    $foundDate = null;
                    $foundBucket = 'unscheduled';
                    break;
                }
            }
        }

        $sessRows = $wpdb->get_results($wpdb->prepare(
            "SELECT session_id, session_uuid, mission_id, duration_seconds, xp_earned, (self_rating IS NULL) AS rating_null
               FROM {$p}cnm_focus_sessions WHERE student_id = %d ORDER BY session_id ASC",
            $sid
        ), ARRAY_A) ?: [];
        $totalTimerSeconds = 0;
        foreach ($sessRows as $sr) {
            $totalTimerSeconds += (int) ($sr['duration_seconds'] ?? 0);
        }

        $fbXpCnt = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d AND source_type = 'focus_block'",
            $sid
        ));
        $dmXpCnt = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d AND source_type = 'daily_missions'",
            $sid
        ));
        $totalXp = (int) get_user_meta($sid, 'cnm_total_xp', true);
        $fbWinCnt = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d AND source_tool = 'focus_block'",
            $sid
        ));
        $dmWinCnt = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d AND source_tool = 'daily_missions'",
            $sid
        ));

        $hist = is_array($foundBlock['completion_history'] ?? null) ? $foundBlock['completion_history'] : [];
        echo PHP_EOL . wp_json_encode([
            'planner_revision'         => (int) $rev,
            'task_found'               => is_array($foundBlock),
            'bucket'                   => $foundBucket,
            'scheduled_date'           => $foundDate,
            'outcome_state'            => $foundBlock['outcome_state'] ?? null,
            'status'                   => $foundBlock['status'] ?? null,
            'duration'                 => isset($foundBlock['duration']) ? (int) $foundBlock['duration'] : null,
            'remaining_effort_minutes' => isset($foundBlock['remaining_effort_minutes']) ? (int) $foundBlock['remaining_effort_minutes'] : null,
            'completed_effort_minutes' => isset($foundBlock['completed_effort_minutes']) ? (int) $foundBlock['completed_effort_minutes'] : null,
            'original_duration'        => isset($foundBlock['original_duration']) ? (int) $foundBlock['original_duration'] : null,
            'manual_reported_minutes'  => (int) ($foundBlock['manual_reported_minutes'] ?? 0),
            'next_step'                => (string) ($foundBlock['next_step'] ?? ''),
            'completion_note'          => (string) ($foundBlock['completion_note'] ?? ''),
            'history_count'            => count($hist),
            'focus_session_count'      => count($sessRows),
            'total_timer_seconds'      => $totalTimerSeconds,
            'fb_xp_tx_count'           => $fbXpCnt,
            'dm_xp_tx_count'           => $dmXpCnt,
            'total_xp'                 => $totalXp,
            'fb_win_count'             => $fbWinCnt,
            'dm_win_count'             => $dmWinCnt,
        ]) . PHP_EOL;
        exit(0);
    }

    fwrite(STDERR, "Unknown helper-action: {$act}\n");
    exit(1);
}

$passed = 0;
$failed = 0;

function fborOk(bool $cond, string $msg): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}" . PHP_EOL;
    } else {
        $failed++;
        echo "  [FAIL] {$msg}" . PHP_EOL;
    }
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  FOCUS BLOCKS MISSION-OUTCOME RECOVERY & STALE-PLAN BROWSER CHECK" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

$s96ScoreBefore = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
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
fborOk(true, 'Pre-test invariants verified (Student 96 score 167 = 175.00 & 17 tool states; Student 95 row 24; Founder reviews 336/337)');

FocusSessionRepository::ensureFocusSessionTablesSchema($wpdb);
DashboardController::ensureWinVaultTableSchema($wpdb);

$container   = Container::getInstance();
$entRepo     = $container->make(EntitlementRepository::class);
$toolRepo    = $container->make(UniversalToolRepository::class);
$planService = new PlanJourneyService($toolRepo);

$suffix       = substr(md5(uniqid('fbor_', true)), 0, 8);
$createdUsers = [];
$exitCode     = 0;

function fborCreateStudent(string $suffix, array &$registry): int
{
    if (!get_role('student')) {
        add_role('student', 'Student', ['read' => true]);
    }
    $uid = wp_create_user("fbor_student_{$suffix}", 'TestPass123!', "fbor_student_{$suffix}@test.local");
    $u = new WP_User($uid);
    $u->set_role('student');
    update_user_meta($uid, 'cnm_onboarding_completed', '1');
    update_user_meta($uid, 'cnm_is_test_fixture', '1');
    update_user_meta($uid, 'cnm_timezone', 'Asia/Kolkata');
    $registry[] = (int) $uid;
    return (int) $uid;
}

function fborCleanupUser(wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0 || in_array($uid, [95, 96], true)) {
        return;
    }
    delete_transient('cnm_test_fb_fail_' . $uid);
    delete_transient('cnm_test_dm_fail_' . $uid);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['student_id' => $uid]);
    foreach ([
        'cnm_universal_tool_states',
        'cnm_universal_tool_history',
        'cnm_entitlements',
        'cnm_entitlement_audit_log',
        'cnm_focus_sessions',
        'cnm_focus_sessions_active',
        'cnm_daily_missions',
        'cnm_win_vault',
        'cnm_xp_transactions',
        'cnm_streaks',
    ] as $tbl) {
        $fullTbl = $p . $tbl;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTbl)) === $fullTbl) {
            $wpdb->delete($fullTbl, ['student_id' => $uid]);
        }
    }
    wp_delete_user($uid);
}

$childStdoutFile = tempnam(sys_get_temp_dir(), 'fbor_out_');
$childStderrFile = tempnam(sys_get_temp_dir(), 'fbor_err_');

try {
    $studentId = fborCreateStudent($suffix, $createdUsers);
    $entRepo->grantEntitlement($studentId, 'refocus', ['source' => 'fbor_test', 'is_unlimited' => true]);
    update_user_meta($studentId, 'cnm_student_entitlements', ['REFOCUS']);

    $tz = new DateTimeZone('Asia/Kolkata');
    $nowLocal = new DateTimeImmutable('now', $tz);
    $todayStr = $nowLocal->format('Y-m-d');
    $tomorrowStr = $nowLocal->modify('+1 day')->format('Y-m-d');

    $m1 = $planService->createTask($studentId, [
        'action_id'            => 'fbor_m1_' . $suffix,
        'title'                => 'Rotational Dynamics Torque Equilibrium Drill',
        'subject'              => 'Physics',
        'chapter'              => '08 Rotational Motion',
        'task_type'            => 'Practice',
        'objective'            => 'Solve 8 torque equilibrium numericals without formula lookup.',
        'completion_criterion' => 'All 8 torque equilibrium numericals solved cleanly.',
        'date'                 => $todayStr,
        'start_time'           => '09:30',
        'duration'             => 60,
    ]);
    $taskAId = (string) ($m1['task']['id'] ?? '');

    $m2 = $planService->createTask($studentId, [
        'action_id'            => 'fbor_m2_' . $suffix,
        'title'                => 'Electrochemistry Nernst Equation Cell Potential Problems',
        'subject'              => 'Chemistry',
        'chapter'              => '03 Electrochemistry',
        'task_type'            => 'Practice',
        'objective'            => 'Complete 6 Nernst equation cell potential derivations.',
        'completion_criterion' => 'All 6 Nernst derivations checked.',
        'date'                 => $todayStr,
        'start_time'           => '14:00',
        'duration'             => 45,
    ]);
    $taskBId = (string) ($m2['task']['id'] ?? '');

    fborOk($taskAId !== '' && $taskBId !== '', "Seeded disposable missions (taskA={$taskAId} [60m], taskB={$taskBId} [45m])");

    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    $artifactDir = !empty($cliOpts['artifact-dir'])
        ? (string) $cliOpts['artifact-dir']
        : 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/outcome_recovery_evidence';

    $jsScript = __DIR__ . '/RefocusFocusBlocksOutcomeRecoveryBrowserTest.js';
    $phpExe   = PHP_BINARY;
    $phpIni   = php_ini_loaded_file() ?: '';

    $cmd = 'node "' . $jsScript . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --task-a-id "' . $taskAId . '"'
        . ' --task-b-id "' . $taskBId . '"'
        . ' --today-date "' . $todayStr . '"'
        . ' --tomorrow-date "' . $tomorrowStr . '"'
        . ' --php-exe "' . $phpExe . '"'
        . ' --php-ini "' . $phpIni . '"'
        . ' --runner-php "' . __FILE__ . '"'
        . ' --artifact-dir "' . $artifactDir . '"';

    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDev, 'r'],
        1 => ['file', $childStdoutFile, 'wb'],
        2 => ['file', $childStderrFile, 'wb'],
    ];

    $process = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('FATAL: Failed to launch node RefocusFocusBlocksOutcomeRecoveryBrowserTest.js');
    }

    $startTime = microtime(true);
    $maxExecutionSeconds = 95;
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
        usleep(100000);
    }
    @proc_close($process);

    if (is_file($childStdoutFile)) {
        fwrite(STDOUT, (string) file_get_contents($childStdoutFile));
    }
    if (is_file($childStderrFile)) {
        $errTxt = trim((string) file_get_contents($childStderrFile));
        if ($errTxt !== '') {
            fwrite(STDERR, $errTxt . PHP_EOL);
        }
    }

    fborOk(!$timedOut && $exitCode === 0, "Headless Chrome mission-outcome recovery & stale-plan conflict scenario completed cleanly (exit_code={$exitCode})");
} finally {
    if (is_string($childStdoutFile) && is_file($childStdoutFile)) {
        @unlink($childStdoutFile);
    }
    if (is_string($childStderrFile) && is_file($childStderrFile)) {
        @unlink($childStderrFile);
    }
    foreach ($createdUsers as $uid) {
        fborCleanupUser($wpdb, $p, (int) $uid);
    }
}

$leftoverFixtures = (int) $wpdb->get_var(
    "SELECT COUNT(*) FROM {$p}usermeta WHERE meta_key = 'cnm_is_test_fixture' AND user_id NOT IN (95, 96)"
);
$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

fborOk(
    $leftoverFixtures === 0
    && $s96ScoreAfter
    && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01
    && $s96ToolsAfter === 17
    && !empty($s95Row24After)
    && $s95Row24After['updated_at'] === $s95Row24Before['updated_at']
    && $rev336After === 2,
    "Post-cleanup invariants verified intact (0 leftover fixtures; Student 96 = 175.00 / 17 tool states; Student 95 row 24; Founder reviews 336/337)"
);

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  SUMMARY: {$passed} passed, {$failed} failed" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit(($failed > 0 || $exitCode !== 0) ? 1 : 0);
