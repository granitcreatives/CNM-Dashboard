<?php
declare(strict_types=1);

/**
 * Sprint 1 Dedicated Lecture Concurrency Worker
 *
 * Used by acceptance tests to execute parallel child processes over separate database connections.
 */

define('WP_USE_THEMES', false);
require_once dirname(dirname(__DIR__)) . '/app/public/wp-load.php';

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\LectureProgressRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Services\OutboxWorkerService;

$options = getopt('', [
    'action:',
    'student_id:',
    'lesson_id:',
    'action_id:',
    'position:',
    'duration:',
    'ready_file:',
    'start_file:',
    'hold_seconds:',
]);

$action       = $options['action'] ?? 'complete';
$studentId    = (int) ($options['student_id'] ?? 0);
$lessonId     = (int) ($options['lesson_id'] ?? 0);
$actionId     = (string) ($options['action_id'] ?? '');
$pos          = (int) ($options['position'] ?? 0);
$dur          = (int) ($options['duration'] ?? 0);
$readyFile    = $options['ready_file'] ?? null;
$startFile    = $options['start_file'] ?? null;
$holdSeconds  = (int) ($options['hold_seconds'] ?? 2);

$response = [
    'pid'     => getmypid(),
    'success' => false,
    'data'    => null,
    'error'   => null,
];

try {
    global $wpdb;

    if ($action === 'hold_lock') {
        $lockKey = "cnm_prog_{$studentId}_{$lessonId}";
        $lockAcquired = (int) $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 5)", $lockKey));
        if ($lockAcquired !== 1) {
            throw new RuntimeException("Worker failed to acquire lock {$lockKey}");
        }

        // Signal readiness AFTER lock is actually acquired
        if ($readyFile) {
            touch($readyFile);
        }

        // Keep lock held for specified duration
        sleep($holdSeconds);

        $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockKey));
        $response['success'] = true;
        $response['data'] = ['held_seconds' => $holdSeconds, 'lock' => $lockKey];
    } elseif ($action === 'complete') {
        // Signal readiness that worker is initialized and waiting on start barrier
        if ($readyFile) {
            touch($readyFile);
        }

        // Wait for start barrier
        if ($startFile) {
            $maxWait = 100;
            $waited = 0;
            while (!file_exists($startFile) && $waited < $maxWait) {
                usleep(100000); // 100ms
                $waited++;
            }
        }

        $entRepo = new EntitlementRepository();
        $outboxService = new OutboxWorkerService();
        $courseRepo = new CourseRepository($entRepo, $wpdb);
        $progressRepo = new LectureProgressRepository($courseRepo, $outboxService, $wpdb);

        $res = $progressRepo->recordCompletion($studentId, $lessonId, $actionId, $pos, $dur);
        $response['success'] = !empty($res['success']);
        $response['data'] = $res;
    } else {
        throw new InvalidArgumentException("Unknown action {$action}");
    }
} catch (\Throwable $e) {
    $response['success'] = false;
    $response['error'] = $e->getMessage();
}

echo json_encode($response) . PHP_EOL;
exit($response['success'] ? 0 : 1);
