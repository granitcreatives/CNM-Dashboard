<?php
declare(strict_types=1);

/**
 * Sprint 1 Dedicated Checkpoint Concurrency Worker
 *
 * Used by acceptance tests to execute parallel child processes over separate database connections
 * with filesystem barrier synchronization.
 */

define('WP_USE_THEMES', false);
require_once dirname(dirname(dirname(__DIR__))) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\Database\CheckpointRepository;

$options = getopt('', [
    'action:',
    'student_id:',
    'checkpoint_id:',
    'action_id:',
    'attempt_number:',
    'answers_json:',
    'ready_file:',
    'start_file:',
]);

$action        = $options['action'] ?? 'create_attempt';
$studentId     = (int) ($options['student_id'] ?? 0);
$checkpointId  = (int) ($options['checkpoint_id'] ?? 0);
$actionId      = (string) ($options['action_id'] ?? '');
$attemptNumber = (int) ($options['attempt_number'] ?? 1);
$answersJson   = (string) ($options['answers_json'] ?? '{}');
$readyFile     = $options['ready_file'] ?? null;
$startFile     = $options['start_file'] ?? null;

$response = [
    'pid'     => getmypid(),
    'success' => false,
    'data'    => null,
    'error'   => null,
];

try {
    // 1. Signal readiness to coordinator
    if ($readyFile) {
        touch($readyFile);
    }

    // 2. Wait at barrier for coordinator release signal
    if ($startFile) {
        $maxWait = 120; // Up to 6 seconds (120 * 50ms)
        $waited = 0;
        while (!file_exists($startFile) && $waited < $maxWait) {
            usleep(50000); // 50ms
            $waited++;
        }
    }

    $container = Container::getInstance();
    $chkRepo = $container->make(CheckpointRepository::class);

    if ($action === 'create_attempt') {
        $res = $chkRepo->getOrCreateAttempt($studentId, $checkpointId, false);
        $response['success'] = true;
        $response['data'] = [
            'attempt_id'     => $res['id'],
            'attempt_number' => $res['attempt_number'],
            'attempt_uuid'   => $res['attempt_uuid'],
            'status'         => $res['status'],
        ];
    } elseif ($action === 'submit_attempt') {
        $answers = json_decode($answersJson, true) ?: [];
        $res = $chkRepo->submitAttempt($studentId, $checkpointId, $answers, $actionId, $attemptNumber);
        $response['success'] = !empty($res['success']);
        $response['data'] = [
            'is_passed'         => $res['is_passed'],
            'score_percentage'  => $res['score_percentage'],
            'correct_count'     => $res['correct_count'],
            'idempotent_replay' => $res['idempotent_replay'] ?? false,
        ];
    } elseif ($action === 'retake') {
        $res = $chkRepo->getOrCreateAttempt($studentId, $checkpointId, true, $actionId !== '' ? $actionId : null);
        $response['success'] = true;
        $response['data'] = [
            'attempt_id'     => $res['id'],
            'attempt_number' => $res['attempt_number'],
            'attempt_uuid'   => $res['attempt_uuid'],
            'action_id'      => $res['action_id'],
            'status'         => $res['status'],
        ];
    } else {
        throw new InvalidArgumentException("Unknown worker action '{$action}'");
    }
} catch (\Throwable $e) {
    $response['success'] = false;
    $response['error'] = $e->getMessage();
}

echo json_encode($response) . PHP_EOL;
exit($response['success'] ? 0 : 1);
