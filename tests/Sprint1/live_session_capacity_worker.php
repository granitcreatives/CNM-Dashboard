<?php
declare(strict_types=1);

if ($argc < 8) {
    fwrite(STDERR, "Usage: php live_session_capacity_worker.php <wp_load> <session_id> <student_id> <action_id> <ready_file> <barrier_file> <out_file>\n");
    exit(2);
}

$wpLoadPath  = $argv[1];
$sessionId   = (int) $argv[2];
$studentId   = (int) $argv[3];
$actionId    = $argv[4];
$readyFile   = $argv[5];
$barrierFile = $argv[6];
$outFile     = $argv[7];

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
    $result = $service->registerStudent($sessionId, $studentId, $actionId);
    file_put_contents($outFile, json_encode([
        'status'   => 'success',
        'pid'      => getmypid(),
        'student'  => $studentId,
        'result'   => $result,
    ]));
    exit(0);
} catch (\CNM\Dashboard\Services\LiveSession\Exceptions\SessionCapacityExceededException $e) {
    file_put_contents($outFile, json_encode([
        'status'   => 'conflict_capacity',
        'pid'      => getmypid(),
        'student'  => $studentId,
        'error'    => $e->getMessage(),
        'capacity' => $e->getCapacity(),
    ]));
    exit(49); // HTTP 409
} catch (\Throwable $e) {
    file_put_contents($outFile, json_encode([
        'status'  => 'error',
        'pid'     => getmypid(),
        'student' => $studentId,
        'error'   => $e->getMessage(),
    ]));
    exit(1);
}
