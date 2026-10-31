<?php
declare(strict_types=1);

/**
 * REFOCUS Focus Blocks v1 — Bounded Real Headless Chrome Browser E2E & Layout Runner
 *
 * Supports fast CLI helper actions invoked mid-journey by RefocusFocusBlocksBrowserTest.js:
 *   php RefocusFocusBlocksBrowserRunner.php --helper-action=arm_fail --student-id=123 --operation=write --count=1
 *   php RefocusFocusBlocksBrowserRunner.php --helper-action=clear_fail --student-id=123
 *   php RefocusFocusBlocksBrowserRunner.php --helper-action=inject_uncertain --student-id=123
 *   php RefocusFocusBlocksBrowserRunner.php --helper-action=check_zero_active --student-id=123
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController;
use CNM\Dashboard\Modules\Refocus\Database\FocusSessionRepository;

global $wpdb;
$p = $wpdb->prefix;

$cliOpts = getopt('', ['helper-action::', 'student-id::', 'operation::', 'count::', 'session-uuid::', 'artifact-dir::']);
if (!empty($cliOpts['helper-action'])) {
    $act = (string) $cliOpts['helper-action'];
    $sid = (int) ($cliOpts['student-id'] ?? 0);
    if ($sid <= 0) {
        fwrite(STDERR, "Invalid student-id\n");
        exit(1);
    }

    if ($act === 'arm_fail') {
        $op  = (string) ($cliOpts['operation'] ?? 'write');
        $cnt = max(1, (int) ($cliOpts['count'] ?? 1));
        set_transient('cnm_test_fb_fail_' . $sid, [
            'operation' => $op,
            'remaining' => $cnt,
            'message'   => "Simulated Focus Blocks {$op} connection interruption.",
        ], 180);
        echo wp_json_encode(['armed' => true, 'student_id' => $sid, 'operation' => $op, 'remaining' => $cnt]);
        exit(0);
    }

    if ($act === 'clear_fail') {
        delete_transient('cnm_test_fb_fail_' . $sid);
        echo wp_json_encode(['cleared' => true, 'student_id' => $sid]);
        exit(0);
    }

    if ($act === 'check_zero_active') {
        $activeCnt = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_focus_sessions_active WHERE student_id = %d",
            $sid
        ));
        $histCnt = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_focus_sessions WHERE student_id = %d",
            $sid
        ));
        echo wp_json_encode(['active_count' => $activeCnt, 'history_count' => $histCnt]);
        exit(0);
    }

    if ($act === 'verify_db_after_save') {
        $uuid = trim((string) ($cliOpts['session-uuid'] ?? ''));
        $activeCnt = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_focus_sessions_active WHERE student_id = %d",
            $sid
        ));
        $sessCnt = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_focus_sessions WHERE student_id = %d",
            $sid
        ));
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT session_id, session_uuid, finalize_action_id, duration_seconds, notes AS reflection, (self_rating IS NULL) AS is_rating_null, self_rating
               FROM {$p}cnm_focus_sessions WHERE student_id = %d AND session_uuid = %s LIMIT 1",
            $sid,
            $uuid
        ), ARRAY_A);
        $xpCnt = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d AND source_type = 'focus_block'",
            $sid
        ));
        $totalXp = (int) get_user_meta($sid, 'cnm_total_xp', true);
        $winCnt = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d AND source_tool = 'focus_block'",
            $sid
        ));
        echo PHP_EOL . wp_json_encode([
            'active_count'       => $activeCnt,
            'session_count'      => $sessCnt,
            'session_id'         => is_array($row) ? (int) $row['session_id'] : 0,
            'session_uuid'       => is_array($row) ? (string) $row['session_uuid'] : '',
            'finalize_action_id' => is_array($row) ? (string) $row['finalize_action_id'] : '',
            'duration_seconds'   => is_array($row) ? (int) $row['duration_seconds'] : 0,
            'reflection'         => is_array($row) ? (string) $row['reflection'] : '',
            'is_rating_null'     => is_array($row) ? (int) $row['is_rating_null'] : 0,
            'self_rating'        => is_array($row) ? $row['self_rating'] : 'MISSING',
            'xp_tx_count'        => $xpCnt,
            'total_xp'           => $totalXp,
            'win_count'          => $winCnt,
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'inject_uncertain') {
        $activeTable = $p . 'cnm_focus_sessions_active';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$activeTable} WHERE student_id = %d LIMIT 1", $sid), ARRAY_A);
        if (is_array($row)) {
            $nowDt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $nowUtc = $nowDt->format('Y-m-d H:i:s');
            $activeStart = $nowDt->modify('-48 minutes')->format('Y-m-d H:i:s');
            $gapStart = $nowDt->modify('-18 minutes')->format('Y-m-d H:i:s');
            $closedIntervals = wp_json_encode([
                ['start_utc' => $activeStart, 'end_utc' => $gapStart],
            ]);
            $uncJson = wp_json_encode([
                'reason'                   => 'device_sleep_or_long_gap',
                'started_at_utc'           => $gapStart,
                'detected_at_utc'          => $nowUtc,
                'gap_seconds'              => 1080,
                'uncertain_seconds'        => 1080,
                'confirmed_before_sec'     => 1800,
                'confirmed_seconds_before' => 1800,
            ]);
            $wpdb->update(
                $activeTable,
                [
                    'session_state'           => 'paused',
                    'last_paused_at'          => $gapStart,
                    'intervals_json'          => $closedIntervals,
                    'elapsed_active_seconds'  => 1800,
                    'uncertain_interval_json' => $uncJson,
                    'revision'                => max(1, (int) ($row['revision'] ?? 1)) + 1,
                ],
                ['student_id' => $sid]
            );
            echo wp_json_encode(['injected' => true, 'confirmed_seconds' => 1800]);
            exit(0);
        }
        echo wp_json_encode(['injected' => false]);
        exit(0);
    }

    fwrite(STDERR, "Unknown helper-action: {$act}\n");
    exit(1);
}

$passed = 0;
$failed = 0;

function fbbOk(bool $cond, string $msg): void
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
echo "  REFOCUS FOCUS BLOCKS V1 REAL HEADLESS CHROME VERIFICATION" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// Step 1: Pre-Test Protected Academic Invariants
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
fbbOk(true, 'Pre-test invariants verified (Student 96 score 167 = 175.00 & 17 tool states; Student 95 row 24; Founder reviews 336/337)');

FocusSessionRepository::ensureFocusSessionTablesSchema($wpdb);
DashboardController::ensureWinVaultTableSchema($wpdb);

$container   = Container::getInstance();
$entRepo     = $container->make(EntitlementRepository::class);
$toolRepo    = $container->make(UniversalToolRepository::class);
$planService = new PlanJourneyService($toolRepo);

$suffix           = substr(md5(uniqid('fbb_', true)), 0, 8);
$createdUsers     = [];
$createdCourseIds = [];
$createdLessonIds = [];
$exitCode         = 0;

function fbbCreateUser(string $prefix, string $role, string $suffix, array &$registry): int
{
    if (!get_role($role)) {
        add_role($role, ucfirst(str_replace('_', ' ', $role)), ['read' => true]);
    }
    $uid = wp_create_user("{$prefix}_{$suffix}", 'TestPass123!', "{$prefix}_{$suffix}@test.local");
    $u = new WP_User($uid);
    $u->set_role($role);
    update_user_meta($uid, 'cnm_onboarding_completed', '1');
    update_user_meta($uid, 'cnm_is_test_fixture', '1');
    update_user_meta($uid, 'cnm_timezone', 'Asia/Kolkata');
    $registry[] = (int) $uid;
    return (int) $uid;
}

function fbbCleanupUser(wpdb $wpdb, string $p, int $uid): void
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
        'cnm_lesson_progress',
        'cnm_lesson_notes',
    ] as $tbl) {
        $fullTbl = $p . $tbl;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTbl)) === $fullTbl) {
            $wpdb->delete($fullTbl, ['student_id' => $uid]);
        }
    }
    wp_delete_user($uid);
}

$childStdoutFile = tempnam(sys_get_temp_dir(), 'fbb_out_');
$childStderrFile = tempnam(sys_get_temp_dir(), 'fbb_err_');

try {
    $studentId = fbbCreateUser('fbb_student', 'student', $suffix, $createdUsers);
    $parentId  = fbbCreateUser('fbb_parent', 'parent', $suffix, $createdUsers);

    $entRepo->grantEntitlement($studentId, 'refocus', ['source' => 'fbb_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'fbb_test', 'is_unlimited' => true]);
    update_user_meta($studentId, 'cnm_student_entitlements', ['REFOCUS', 'RECONNECT']);

    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $parentId,
        'student_id'        => $studentId,
        'relationship_type' => 'parent',
        'share_token'       => 'fbb_tok_' . $suffix,
        'created_at'        => current_time('mysql'),
    ]);

    $hasCourseFixtureCol = (bool) $wpdb->get_var("SHOW COLUMNS FROM {$p}cnm_courses LIKE 'is_test_fixture'");
    $courseRow = [
        'title'        => 'FBB Rotational Mechanics Course ' . $suffix,
        'slug'         => 'fbb-rotational-' . $suffix,
        'product_code' => 'reconnect',
        'status'       => 'published',
        'sort_order'   => 1,
        'created_at'   => current_time('mysql'),
        'updated_at'   => current_time('mysql'),
    ];
    if ($hasCourseFixtureCol) {
        $courseRow['is_test_fixture'] = 1;
    }
    $wpdb->insert($p . 'cnm_courses', $courseRow);
    $courseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $courseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'  => $courseId,
        'title'      => 'Moment of Inertia & Parallel-Axis Theorem Segment',
        'slug'       => 'fbb-moi-segment-' . $suffix,
        'status'     => 'published',
        'sort_order' => 1,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    $lessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $lessonId;

    $tz = new DateTimeZone('Asia/Kolkata');
    $todayStr = (new DateTimeImmutable('now', $tz))->format('Y-m-d');

    $mainMission = $planService->createTask($studentId, [
        'action_id'            => 'fbb_main_' . $suffix,
        'title'                => 'Moment of inertia: rebuild the concept',
        'subject'              => 'Physics',
        'chapter'              => '08 Rotational Motion',
        'task_type'            => 'Theory',
        'source'               => 'lesson',
        'source_id'            => $lessonId,
        'source_url'           => site_url('/dashboard/courses/lesson/' . $lessonId),
        'objective'            => 'Study the concept segment and attempt 4 foundational questions.',
        'completion_criterion' => 'Solve 4 foundational moment of inertia questions without hints.',
        'date'                 => $todayStr,
        'start_time'           => '09:30',
        'duration'             => 60,
    ]);
    $mainTaskId = (string) ($mainMission['task']['id'] ?? '');

    $longMission = $planService->createTask($studentId, [
        'action_id'            => 'fbb_long_' . $suffix,
        'title'                => 'Comprehensive Rotational Equilibrium Torque Conservation Angular Momentum Collision Multi-Axis Rigid Body Synthesis Practice Drill Without Numerical Shortcuts',
        'subject'              => 'Mathematics',
        'chapter'              => '07 Integrals',
        'task_type'            => 'Practice',
        'objective'            => 'Complete definite integral symmetry drill problems 1 through 10 cleanly.',
        'completion_criterion' => 'All 10 definite integral evaluations verified.',
        'date'                 => $todayStr,
        'start_time'           => '14:00',
        'duration'             => 45,
    ]);
    $longTaskId = (string) ($longMission['task']['id'] ?? '');

    $unschedMission = $planService->createTask($studentId, [
        'action_id'            => 'fbb_unsched_' . $suffix,
        'title'                => 'Chemical Kinetics First-Order Half-Life Revision Sheet',
        'subject'              => 'Chemistry',
        'chapter'              => '03 Chemical Kinetics',
        'task_type'            => 'Revision',
        'objective'            => 'Review integrated rate plots and half-life expressions.',
        'completion_criterion' => 'Write rate law derivations from memory.',
        'is_unscheduled'       => true,
        'duration'             => 45,
    ]);
    $unschedTaskId = (string) ($unschedMission['task']['id'] ?? '');

    $untimedMission = $planService->createTask($studentId, [
        'action_id'            => 'fbb_untimed_' . $suffix,
        'title'                => 'Qualitative Salt Analysis Reagent Table Review',
        'subject'              => 'Chemistry',
        'chapter'              => '12 Salt Analysis',
        'task_type'            => 'Revision',
        'objective'            => 'Review group reagent precipitates without a fixed duration.',
        'completion_criterion' => 'Recall all group reagents cleanly.',
        'date'                 => $todayStr,
        'duration'             => 0,
    ]);
    $untimedTaskId = (string) ($untimedMission['task']['id'] ?? '');

    fbbOk(
        $mainTaskId !== '' && $longTaskId !== '' && $unschedTaskId !== '' && $untimedTaskId !== '',
        "Seeded disposable missions (main={$mainTaskId}, long={$longTaskId}, unsched={$unschedTaskId}, untimed={$untimedTaskId})"
    );

    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    $parentCookie  = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');

    $artifactDir = !empty($cliOpts['artifact-dir'])
        ? (string) $cliOpts['artifact-dir']
        : 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/focus_blocks_v1_repair_evidence/screenshots';

    $jsScript = __DIR__ . '/RefocusFocusBlocksBrowserTest.js';
    $phpExe   = PHP_BINARY;
    $phpIni   = php_ini_loaded_file() ?: '';

    $cmd = 'node "' . $jsScript . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --parent-cookie "' . $parentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --main-task-id "' . $mainTaskId . '"'
        . ' --long-task-id "' . $longTaskId . '"'
        . ' --unsched-task-id "' . $unschedTaskId . '"'
        . ' --untimed-task-id "' . $untimedTaskId . '"'
        . ' --lesson-id "' . $lessonId . '"'
        . ' --today-date "' . $todayStr . '"'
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
        throw new RuntimeException('FATAL: Failed to launch node RefocusFocusBlocksBrowserTest.js');
    }

    $startTime = microtime(true);
    $maxExecutionSeconds = 180;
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
        usleep(120000);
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

    fbbOk(!$timedOut && $exitCode === 0, "Headless Chrome Focus Blocks v1 desktop & 390px mobile journey completed cleanly (exit_code={$exitCode})");

    // Post-browser DB verification for Findings 1, 2 & 4
    $fbSvc = new \CNM\Dashboard\App\Services\Refocus\FocusBlocksService();
    $finalVm = $fbSvc->getFocusBlocksViewModel($studentId);
    $finalMissionsById = [];
    foreach (array_merge($finalVm['ready']['scheduled_today'] ?? [], $finalVm['ready']['unscheduled'] ?? []) as $mEntry) {
        $finalMissionsById[(string) ($mEntry['id'] ?? '')] = $mEntry;
    }
    $nonNullRatingCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_focus_sessions WHERE student_id = %d AND self_rating IS NOT NULL",
        $studentId
    ));
    $savedSessionCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_focus_sessions WHERE student_id = %d",
        $studentId
    ));
    $xpCountFinal = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d AND source_type = 'focus_block'",
        $studentId
    ));
    $winCountFinal = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d AND source_tool = 'focus_block'",
        $studentId
    ));
    fbbOk(
        $savedSessionCount === 2
        && $nonNullRatingCount === 0
        && $xpCountFinal === 1
        && (int) get_user_meta($studentId, 'cnm_total_xp', true) === 100
        && $winCountFinal === 1
        && (int) ($finalMissionsById[$mainTaskId]['duration_minutes'] ?? -1) === 15
        && ($finalMissionsById[$mainTaskId]['is_timed_duration'] ?? false) === true
        && (int) ($finalMissionsById[$untimedTaskId]['duration_minutes'] ?? -1) === 0
        && ($finalMissionsById[$untimedTaskId]['is_timed_duration'] ?? true) === false,
        'Post-browser DB verification: self_rating IS NULL on all saved rows, exact-once 100 XP & 1 Win on qualifying recovered block, main partial remainder = 15m (not 30m), and untimed partial remainder stays untimed'
    );
} finally {
    if (is_string($childStdoutFile) && is_file($childStdoutFile)) {
        @unlink($childStdoutFile);
    }
    if (is_string($childStderrFile) && is_file($childStderrFile)) {
        @unlink($childStderrFile);
    }
    foreach ($createdLessonIds as $lid) {
        $wpdb->delete($p . 'cnm_course_lessons', ['id' => (int) $lid]);
    }
    foreach ($createdCourseIds as $cid) {
        $wpdb->delete($p . 'cnm_courses', ['id' => (int) $cid]);
    }
    foreach ($createdUsers as $uid) {
        fbbCleanupUser($wpdb, $p, (int) $uid);
    }
}

$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

fbbOk(
    $s96ScoreAfter
    && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01
    && $s96ToolsAfter === 17
    && !empty($s95Row24After)
    && $s95Row24After['updated_at'] === $s95Row24Before['updated_at']
    && $rev336After === 2,
    'Post-cleanup protected historical DB invariants verified intact'
);

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  SUMMARY: {$passed} passed, {$failed} failed" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit(($failed > 0 || $exitCode !== 0) ? 1 : 0);
