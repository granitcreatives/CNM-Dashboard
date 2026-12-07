<?php
declare(strict_types=1);

if ($argc < 8) {
    fwrite(STDERR, "Usage: php live_session_reg_cancel_worker.php <wp_load> <mode> <session_id> <user_id> <ready_file> <barrier_file> <out_file> [extra]\n");
    exit(2);
}

$wpLoadPath  = $argv[1];
$mode        = $argv[2]; // 'register' or 'cancel'
$sessionId   = (int) $argv[3];
$userId      = (int) $argv[4]; // studentId for register, adminId for cancel
$readyFile   = $argv[5];
$barrierFile = $argv[6];
$outFile     = $argv[7];
$extra       = $argv[8] ?? '';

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
    if ($mode === 'register') {
        $actionId = !empty($extra) ? $extra : "race_reg_{$sessionId}_{$userId}_" . bin2hex(random_bytes(4));
        $result = $service->registerStudent($sessionId, $userId, $actionId);
        file_put_contents($outFile, json_encode([
            'status'  => 'success',
            'pid'     => getmypid(),
            'mode'    => 'register',
            'result'  => $result,
        ]));
        exit(0);
    } elseif ($mode === 'cancel') {
        $reason = !empty($extra) ? $extra : 'Concurrent cancellation race test';
        $result = $service->cancelSession($sessionId, $reason, $userId);
        file_put_contents($outFile, json_encode([
            'status'  => 'success',
            'pid'     => getmypid(),
            'mode'    => 'cancel',
            'result'  => $result,
        ]));
        exit(0);
    } else {
        throw new InvalidArgumentException("Unknown mode: {$mode}");
    }
} catch (\Throwable $e) {
    $isCancelledError = (str_contains($e->getMessage(), 'cancelled') || str_contains($e->getMessage(), 'Cancelled'));
    $exitCode = $isCancelledError ? 48 : 1;
    file_put_contents($outFile, json_encode([
        'status'  => $isCancelledError ? 'cancelled_rejected' : 'error',
        'pid'     => getmypid(),
        'mode'    => $mode,
        'error'   => $e->getMessage(),
    ]));
    exit($exitCode);
}
