<?php
declare(strict_types=1);

/**
 * REINFORCE Runner Short Stalled-Child Timeout Verification
 *
 * Requirements verified:
 *  - Uses a disposable synthetic child (reinforce_synthetic_stall_child.js) that spawns a descendant
 *    and intentionally never exits.
 *  - Overrides ReinforceAcademicLoopBrowserRunner.php outer deadline to 5 seconds for this test only
 *    (production 300s outer / 240s inner browser deadlines remain unchanged).
 *  - Redirects runner stdout and stderr directly to separate log files from process start
 *    (zero anonymous pipes anywhere on Windows).
 *  - Verifies timestamped child startup, deadline detection, termination, and cleanup.
 *  - Verifies runner reports timeout / nonzero status (exit 124).
 *  - Verifies both the synthetic child and its test-created descendant are completely gone.
 *  - Verifies Local-managed services (mysqld.exe, nginx.exe, php-cgi.exe) and pre-existing interactive
 *    Chrome PIDs remain 100% untouched, and active Local site responds over HTTP.
 *  - Requires the entire demonstration, including cleanup and assertions, to finish within 20 seconds.
 */

$demoStart = microtime(true);
$pass = 0;
$fail = 0;

function nowIso(): string {
    $now = microtime(true);
    $sec = (int) floor($now);
    $ms = (int) round(($now - $sec) * 1000);
    if ($ms >= 1000) {
        $sec++;
        $ms -= 1000;
    }
    return gmdate('Y-m-d\TH:i:s', $sec) . sprintf('.%03dZ', $ms);
}

function logLine(string $msg): void {
    fwrite(STDOUT, '[' . nowIso() . '] ' . $msg . PHP_EOL);
    fflush(STDOUT);
}

function ok(bool $cond, string $msg): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        logLine("  [PASS] {$msg}");
    } else {
        $fail++;
        logLine("  [FAIL] {$msg}");
    }
}

/**
 * Execute a short Windows command redirecting stdout/stderr directly to files (no anonymous pipes).
 */
function runCommandViaFiles(string $cmd, string $workDir, string $prefix, float $timeoutSec = 5.0): string {
    $outFile = $workDir . DIRECTORY_SEPARATOR . "{$prefix}.stdout.tmp";
    $errFile = $workDir . DIRECTORY_SEPARATOR . "{$prefix}.stderr.tmp";
    @unlink($outFile);
    @unlink($errFile);

    $desc = [
        0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
        1 => ['file', $outFile, 'wb'],
        2 => ['file', $errFile, 'wb'],
    ];
    $p = @proc_open($cmd, $desc, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($p)) {
        return '';
    }
    $t0 = microtime(true);
    $st = proc_get_status($p);
    while ($st['running'] && (microtime(true) - $t0) < $timeoutSec) {
        usleep(40000);
        $st = proc_get_status($p);
    }
    if (!$st['running']) {
        @proc_close($p);
    } else {
        @proc_terminate($p, 9);
    }
    $content = (string) @file_get_contents($outFile);
    @unlink($outFile);
    @unlink($errFile);
    return $content;
}

/**
 * Snapshot all running Windows processes in a single bounded tasklist call.
 *
 * @return array{all_pids: array<int,bool>, by_image: array<string,int[]>}
 */
function snapshotWindowsProcesses(string $workDir, string $tag): array {
    $csv = runCommandViaFiles('tasklist.exe /FO CSV /NH', $workDir, "tasklist_{$tag}", 5.0);
    $allPids = [];
    $byImage = [];
    foreach (preg_split('/\r?\n/', $csv) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || stripos($line, 'INFO:') === 0) {
            continue;
        }
        $cols = str_getcsv($line);
        if (isset($cols[0], $cols[1]) && is_numeric($cols[1])) {
            $img = strtolower(trim($cols[0]));
            $pid = (int) $cols[1];
            $allPids[$pid] = true;
            $byImage[$img][] = $pid;
        }
    }
    foreach ($byImage as $k => $list) {
        sort($list);
        $byImage[$k] = array_values(array_unique($list));
    }
    return ['all_pids' => $allPids, 'by_image' => $byImage];
}

$repoRoot = dirname(__DIR__, 2);
$logDir = $repoRoot . DIRECTORY_SEPARATOR . 'scratch';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0777, true);
}

logLine('====================================================================');
logLine('  REINFORCE BOUNDED RUNNER: SHORT SYNTHETIC STALL DEMONSTRATION');
logLine('====================================================================');

logLine('--- Step 1: Snapshot Local-managed services & pre-existing Chrome PIDs ---');
$snapBefore = snapshotWindowsProcesses($logDir, 'before');
$beforeMysql  = $snapBefore['by_image']['mysqld.exe'] ?? [];
$beforeNginx  = $snapBefore['by_image']['nginx.exe'] ?? [];
$beforePhpCgi = $snapBefore['by_image']['php-cgi.exe'] ?? [];
$beforeChrome = $snapBefore['by_image']['chrome.exe'] ?? [];

logLine('  mysqld.exe  PIDs before: [' . implode(', ', $beforeMysql) . ']');
logLine('  nginx.exe   PIDs before: [' . implode(', ', $beforeNginx) . ']');
logLine('  php-cgi.exe PIDs before: [' . implode(', ', $beforePhpCgi) . ']');
logLine('  chrome.exe  PIDs before: count=' . count($beforeChrome));

ok(!empty($beforeMysql) && !empty($beforeNginx) && !empty($beforePhpCgi), 'Local-managed MySQL, Nginx, and PHP-CGI services are running before test');

logLine('--- Step 2: Launch ReinforceAcademicLoopBrowserRunner.php (--synthetic-stall --outer-timeout-sec 5) ---');
$runnerStdoutFile = $logDir . DIRECTORY_SEPARATOR . 'reinforce_timeout_runner.stdout.log';
$runnerStderrFile = $logDir . DIRECTORY_SEPARATOR . 'reinforce_timeout_runner.stderr.log';
@unlink($runnerStdoutFile);
@unlink($runnerStderrFile);

$phpBin = PHP_BINARY;
$phpIni = php_ini_loaded_file();
$runnerPath = __DIR__ . DIRECTORY_SEPARATOR . 'ReinforceAcademicLoopBrowserRunner.php';

$cmd = '"' . $phpBin . '"'
    . ($phpIni ? ' -c "' . $phpIni . '"' : '')
    . ' "' . $runnerPath . '" --synthetic-stall --outer-timeout-sec 5 --log-dir "' . $logDir . '"';

$desc = [
    0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
    1 => ['file', $runnerStdoutFile, 'wb'],
    2 => ['file', $runnerStderrFile, 'wb'],
];

$tRunner0 = microtime(true);
$proc = @proc_open($cmd, $desc, $pipes, null, null, ['bypass_shell' => true]);
if (!is_resource($proc)) {
    fwrite(STDERR, "FATAL: Failed to launch ReinforceAcademicLoopBrowserRunner.php.\n");
    exit(1);
}

$runnerInitial = proc_get_status($proc);
$runnerPid = (int) ($runnerInitial['pid'] ?? 0);
logLine("  [HARNESS_LAUNCHED_RUNNER] runner_pid={$runnerPid} | stdout={$runnerStdoutFile} | stderr={$runnerStderrFile}");

$internalWatchdogTriggered = false;
$internalLimitSec = 18.0; // Strictly inside the 20s demonstration budget; if triggered, test MUST FAIL.
$lastExitCode = -1;

while (true) {
    $st = proc_get_status($proc);
    if (!$st['running']) {
        if (isset($st['exitcode']) && $st['exitcode'] >= 0) {
            $lastExitCode = (int) $st['exitcode'];
        }
        break;
    }
    if ((microtime(true) - $tRunner0) >= $internalLimitSec) {
        $internalWatchdogTriggered = true;
        logLine("  [HARNESS_TIMEOUT_FAIL] Runner PID {$runnerPid} exceeded {$internalLimitSec}s internal ceiling; terminating...");
        runCommandViaFiles("taskkill.exe /PID {$runnerPid} /T /F", $logDir, 'harness_kill', 4.0);
        for ($w = 0; $w < 15; $w++) {
            if (!proc_get_status($proc)['running']) {
                break;
            }
            usleep(100000);
        }
        break;
    }
    usleep(100000);
}

$finalSt = proc_get_status($proc);
if (!$finalSt['running']) {
    if ($lastExitCode < 0 && isset($finalSt['exitcode']) && $finalSt['exitcode'] >= 0) {
        $lastExitCode = (int) $finalSt['exitcode'];
    }
    $closeCode = @proc_close($proc);
    if ($lastExitCode < 0) {
        $lastExitCode = (int) $closeCode;
    }
} else {
    @proc_terminate($proc, 9);
}

$runnerElapsed = round(microtime(true) - $tRunner0, 3);
$runnerOut = (string) @file_get_contents($runnerStdoutFile);
$runnerErr = (string) @file_get_contents($runnerStderrFile);

logLine("  [HARNESS_RUNNER_FINISHED] runner_elapsed_sec={$runnerElapsed} | exit_code={$lastExitCode} | internal_kill=" . ($internalWatchdogTriggered ? 'true' : 'false'));

// Allow brief OS handle cleanup window (200ms) before process snapshot
usleep(200000);
$snapAfter = snapshotWindowsProcesses($logDir, 'after');

logLine('--- Step 3: Verify timeout status, timestamped events, separate logs, descendant cleanup & Local safety ---');
ok(!$internalWatchdogTriggered, 'Runner exited on its own deadline without needing harness emergency kill');
ok($lastExitCode === 124, "Runner exited nonzero with timeout status 124 (got {$lastExitCode})");
ok($runnerElapsed >= 4.8 && $runnerElapsed < 15.0, "Runner enforced 5s deadline promptly (runner_elapsed={$runnerElapsed}s)");

ok(is_file($runnerStdoutFile) && filesize($runnerStdoutFile) > 0, 'Runner separate stdout log file written directly from start');
ok(is_file($runnerStderrFile) && strpos($runnerErr, '[SYNTHETIC_CHILD_STDERR]') !== false, 'Runner separate stderr log file captured child stderr directly');

// Verify timestamped lifecycle milestones in runner stdout
$isoPattern = '\[\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z\]';
ok(preg_match("/{$isoPattern}\s+\[CHILD_STARTUP\]/", $runnerOut) === 1, 'Timestamped [CHILD_STARTUP] recorded');
ok(preg_match("/{$isoPattern}\s+\[DEADLINE_DETECTED\]/", $runnerOut) === 1, 'Timestamped [DEADLINE_DETECTED] recorded');
ok(preg_match("/{$isoPattern}\s+\[CHILD_TERMINATION_START\]/", $runnerOut) === 1 && preg_match("/{$isoPattern}\s+\[CHILD_TERMINATION_COMPLETE\]/", $runnerOut) === 1, 'Timestamped [CHILD_TERMINATION_START] and [CHILD_TERMINATION_COMPLETE] recorded');
ok(preg_match("/{$isoPattern}\s+\[CLEANUP_START\]/", $runnerOut) === 1 && preg_match("/{$isoPattern}\s+\[CLEANUP_COMPLETE\][^\r\n]*fixture_removed=true/", $runnerOut) === 1, 'Timestamped [CLEANUP_START] and [CLEANUP_COMPLETE] verified disposable fixture removal');

// Verify child separate stdout/stderr files also exist on disk
$childStdoutPath = '';
$childStderrPath = '';
if (preg_match('/stdout_log=([^\r\n|]+?)\s*\|\s*stderr_log=([^\r\n]+)/', $runnerOut, $mLogs)) {
    $childStdoutPath = trim($mLogs[1]);
    $childStderrPath = trim($mLogs[2]);
}
ok($childStdoutPath !== '' && is_file($childStdoutPath) && $childStderrPath !== '' && is_file($childStderrPath), 'Child separate stdout and stderr log files exist on disk');

$childPid = 0;
$descendantPid = 0;
if (preg_match('/\[SYNTHETIC_CHILD_READY\]\s*(\{[^\r\n]+\})/', $runnerOut, $mReady)) {
    $readyMeta = json_decode($mReady[1], true);
    $childPid = (int) ($readyMeta['child_pid'] ?? 0);
    $descendantPid = (int) ($readyMeta['descendant_pid'] ?? 0);
}
ok($childPid > 0 && $descendantPid > 0, "Synthetic child and descendant PIDs captured (child_pid={$childPid}, descendant_pid={$descendantPid})");
ok($childPid > 0 && !isset($snapAfter['all_pids'][$childPid]), "Synthetic child PID {$childPid} is gone");
ok($descendantPid > 0 && !isset($snapAfter['all_pids'][$descendantPid]), "Synthetic descendant PID {$descendantPid} is gone");

$afterMysql  = $snapAfter['by_image']['mysqld.exe'] ?? [];
$afterNginx  = $snapAfter['by_image']['nginx.exe'] ?? [];
$afterPhpCgi = $snapAfter['by_image']['php-cgi.exe'] ?? [];
$afterChrome = $snapAfter['by_image']['chrome.exe'] ?? [];

ok(empty(array_diff($beforeMysql, $afterMysql)), 'All Local mysqld.exe PIDs preserved untouched: [' . implode(', ', $afterMysql) . ']');
ok(empty(array_diff($beforeNginx, $afterNginx)), 'All Local nginx.exe PIDs preserved untouched: [' . implode(', ', $afterNginx) . ']');
ok(empty(array_diff($beforePhpCgi, $afterPhpCgi)), 'All Local php-cgi.exe PIDs preserved untouched: [' . implode(', ', $afterPhpCgi) . ']');
ok(empty(array_diff($beforeChrome, $afterChrome)), 'All pre-existing interactive chrome.exe PIDs preserved untouched (' . count($beforeChrome) . '/' . count($beforeChrome) . ')');

$ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 5, 'ignore_errors' => true, 'follow_location' => 0]]);
@file_get_contents('http://cnm-student-dashboard.local/', false, $ctx);
$statusLine = $http_response_header[0] ?? '';
ok(preg_match('/HTTP\/\d\.\d\s+(200|301|302)/', $statusLine) === 1, "Active Local site remains healthy ({$statusLine})");

$totalDemoElapsed = round(microtime(true) - $demoStart, 3);
ok($totalDemoElapsed < 20.0, "Entire timeout demonstration including cleanup finished within 20s ({$totalDemoElapsed}s)");

logLine('====================================================================');
logLine("  SHORT TIMEOUT DEMONSTRATION ({$totalDemoElapsed}s): {$pass} PASSED, {$fail} FAILED");
logLine('====================================================================');
exit(($fail === 0 && $pass > 0) ? 0 : 1);
