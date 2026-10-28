<?php
declare(strict_types=1);

/**
 * Dedicated Bookmark Concurrency Worker
 *
 * Used by acceptance tests to execute parallel child processes over separate database connections
 * with filesystem barrier synchronization, proving database-level idempotency and race resilience.
 */

define('WP_USE_THEMES', false);
require_once dirname(dirname(__DIR__)) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\Database\LessonBookmarkRepository;

$options = getopt('', [
    'student_id:',
    'lesson_id:',
    'course_id:',
    'timestamp_seconds:',
    'title:',
    'action_id:',
    'ready_file:',
    'start_file:',
]);

$studentId        = (int) ($options['student_id'] ?? 0);
$lessonId         = (int) ($options['lesson_id'] ?? 0);
$courseId         = (int) ($options['course_id'] ?? 0);
$timestampSeconds = (int) ($options['timestamp_seconds'] ?? 0);
$title            = (string) ($options['title'] ?? '');
$actionId         = (string) ($options['action_id'] ?? '');
$readyFile        = $options['ready_file'] ?? null;
$startFile        = $options['start_file'] ?? null;

$response = [
    'pid'           => getmypid(),
    'success'       => false,
    'bookmark'      => null,
    'already_saved' => false,
    'error'         => null,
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
    $bmRepo = $container->make(LessonBookmarkRepository::class);

    $res = $bmRepo->createBookmark(
        $studentId,
        $lessonId,
        $timestampSeconds,
        $title,
        null,
        $actionId !== '' ? $actionId : null,
        $courseId
    );

    $response['success'] = true;
    $response['bookmark'] = $res;
    $response['already_saved'] = !empty($res['already_saved']);
} catch (\Throwable $e) {
    $response['success'] = false;
    $response['error'] = $e->getMessage();
}

echo json_encode($response) . PHP_EOL;
exit($response['success'] ? 0 : 1);
