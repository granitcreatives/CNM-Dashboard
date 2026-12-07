<?php
declare(strict_types=1);

if ($argc < 7) {
    fwrite(STDERR, "Usage: php live_session_reminder_worker.php <wp_load> <mode> <session_id> <ready_file> <barrier_file> <out_file> [extra]\n");
    exit(2);
}

$wpLoadPath  = $argv[1];
$mode        = $argv[2]; // 'worker' or 'cancel' or 'reschedule'
$sessionId   = (int) $argv[3];
$readyFile   = $argv[4];
$barrierFile = $argv[5];
$outFile     = $argv[6];
$extra       = $argv[7] ?? '';

if (!file_exists($wpLoadPath)) {
    file_put_contents($outFile, json_encode(['error' => "wp-load.php not found at {$wpLoadPath}"]));
    exit(3);
}

if (!defined('DISABLE_WP_CRON')) {
    define('DISABLE_WP_CRON', true);
}
require_once $wpLoadPath;

// Signal readiness to coordinator
file_put_contents($readyFile, (string) getmypid());

// Wait at rendezvous barrier until coordinator releases it
$maxWait = 10000;
$waited = 0;
while (file_exists($barrierFile) && $waited < $maxWait) {
    usleep(1000); // 1ms
    $waited++;
}

try {
    $service = new \CNM\Dashboard\Services\LiveSession\LiveSessionService();
    if ($mode === 'worker') {
        $worker = new \CNM\Dashboard\Services\OutboxWorkerService();
        $processed = $worker->processBatch(10, 300);
        file_put_contents($outFile, json_encode([
            'status'    => 'success',
            'pid'       => getmypid(),
            'mode'      => 'worker',
            'processed' => $processed,
        ]));
        exit(0);
    } elseif ($mode === 'cancel') {
        $adminId = !empty($extra) ? (int)$extra : 1;
        $result = $service->cancelSession($sessionId, "Concurrently cancelled during worker run", $adminId);
        file_put_contents($outFile, json_encode([
            'status'  => 'success',
            'pid'     => getmypid(),
            'mode'    => 'cancel',
            'result'  => $result,
        ]));
        exit(0);
    } elseif ($mode === 'reschedule') {
        $adminId = !empty($extra) ? (int)$extra : 1;
        $result = $service->updateSession($sessionId, [
            'start_time' => '2026-10-26 18:00:00',
            'end_time'   => '2026-10-26 19:00:00',
        ], $adminId);
        file_put_contents($outFile, json_encode([
            'status'  => 'success',
            'pid'     => getmypid(),
            'mode'    => 'reschedule',
            'result'  => $result,
        ]));
        exit(0);
    } else {
        throw new InvalidArgumentException("Unknown mode: {$mode}");
    }
} catch (\Throwable $e) {
    file_put_contents($outFile, json_encode([
        'status'  => 'error',
        'pid'     => getmypid(),
        'mode'    => $mode,
        'error'   => $e->getMessage(),
    ]));
    exit(1);
}
