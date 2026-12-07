<?php
declare(strict_types=1);

/**
 * Sprint 1 Dedicated Revision Queue Concurrency Worker
 *
 * Used by acceptance tests to execute parallel child processes over separate database connections
 * with filesystem barrier synchronization.
 */

define('WP_USE_THEMES', false);
require_once dirname(dirname(__DIR__)) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\CourseStudentController;

$options = getopt('', [
    'student_id:',
    'checkpoint_id:',
    'question_id:',
    'attempt_id:',
    'attempt_number:',
    'ready_file:',
    'start_file:',
]);

$studentId     = (int) ($options['student_id'] ?? 0);
$checkpointId  = (int) ($options['checkpoint_id'] ?? 0);
$questionId    = (int) ($options['question_id'] ?? 0);
$attemptId     = (int) ($options['attempt_id'] ?? 0);
$attemptNumber = (int) ($options['attempt_number'] ?? 1);
$readyFile     = $options['ready_file'] ?? null;
$startFile     = $options['start_file'] ?? null;

$response = [
    'pid'            => getmypid(),
    'success'        => false,
    'status_code'    => 500,
    'already_linked' => false,
    'data'           => null,
    'error'          => null,
];

try {
    if (!$studentId || !$checkpointId || !$questionId) {
        throw new InvalidArgumentException("Missing required arguments for revision concurrency worker.");
    }

    // Set WordPress user session for this independent process
    wp_set_current_user($studentId);

    // Signal readiness via barrier file
    if ($readyFile) {
        touch($readyFile);
    }

    // Wait for start signal from test coordinator
    if ($startFile) {
        $maxWait = 100; // Up to 5 seconds (100 * 50ms)
        $waited = 0;
        while (!file_exists($startFile) && $waited < $maxWait) {
            usleep(50000); // 50ms
            $waited++;
        }
    }

    // Resolve Controller from DI container
    $container = Container::getInstance();
    $controller = $container->make(CourseStudentController::class);

    // Build REST Request
    $request = new \WP_REST_Request('POST', '/cnm-dashboard/v1/courses/checkpoints/mistake/add-to-revision');
    $request->set_header('Content-Type', 'application/json');
    $request->set_body_params([
        'checkpoint_id'  => $checkpointId,
        'question_id'    => $questionId,
        'attempt_id'     => $attemptId,
        'attempt_number' => $attemptNumber,
        'student_id'     => $studentId,
    ]);

    $res = $controller->addCheckpointMistakeToRevision($request);
    $statusCode = $res->get_status();
    $data = $res->get_data();

    $response['status_code'] = $statusCode;
    $response['success'] = ($statusCode === 200 && !empty($data['success']));
    $response['already_linked'] = !empty($data['already_linked']);
    $response['data'] = $data;

    if ($statusCode !== 200) {
        $response['error'] = $data['message'] ?? 'Unknown error';
    }
} catch (\Throwable $e) {
    $response['success'] = false;
    $response['error'] = $e->getMessage();
}

echo json_encode($response) . PHP_EOL;
exit($response['success'] ? 0 : 1);
