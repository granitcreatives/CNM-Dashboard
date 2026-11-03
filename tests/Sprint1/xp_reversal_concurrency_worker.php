<?php
declare(strict_types=1);

/**
 * XP Reversal Concurrency Worker Process
 *
 * Invoked as a separate OS process with its own database connection
 * to test simultaneous execution of XPService::reverseTransaction.
 */

if ($argc < 8) {
    echo json_encode(['error' => 'Usage: php xp_reversal_concurrency_worker.php <studentId> <sourceType> <sourceId> <reason> <readyFile> <barrierFile> <outputFile>']);
    exit(1);
}

$studentId   = (int) $argv[1];
$sourceType  = (string) $argv[2];
$sourceId    = (string) $argv[3];
$reason      = (string) $argv[4];
$readyFile   = (string) $argv[5];
$barrierFile = (string) $argv[6];
$outputFile  = (string) $argv[7];

require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';

use CNM\Dashboard\Services\XPService;

$xpService = new XPService();

// Signal parent that worker process is booted and ready
touch($readyFile);

// Spin-wait for parent barrier release
$startTime = time();
while (!file_exists($barrierFile)) {
    usleep(2000); // 2ms
    if (time() - $startTime > 15) {
        file_put_contents($outputFile, json_encode([
            'status' => 'timeout',
            'error'  => 'Timed out waiting for concurrency barrier file',
        ]));
        exit(1);
    }
}

// Barrier released: execute reverseTransaction concurrently
$result = [
    'status'    => 'ok',
    'worker_pid'=> getmypid(),
    'data'      => null,
    'error'     => null,
];

try {
    $res = $xpService->reverseTransaction($studentId, $sourceType, $sourceId, $reason);
    $result['data'] = $res;
} catch (\Throwable $e) {
    $result['status'] = 'error';
    $result['error']  = $e->getMessage();
    $result['code']   = $e->getCode();
}

file_put_contents($outputFile, json_encode($result));
exit(0);
