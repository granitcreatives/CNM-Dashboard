<?php
declare(strict_types=1);

/**
 * Concurrency worker for doubt thread reply testing.
 * Accepts: <doubt_id> <user_id> <action_id> <content> [<barrier_file>] [<result_file>] [<isolation_level>]
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\DoubtController;

$doubtId     = isset($argv[1]) ? (int) $argv[1] : 0;
$userId      = isset($argv[2]) ? (int) $argv[2] : 0;
$actionId    = isset($argv[3]) ? (string) $argv[3] : '';
$content     = isset($argv[4]) ? (string) $argv[4] : 'Concurrent reply test';
$barrierFile = isset($argv[5]) && !empty($argv[5]) ? (string) $argv[5] : null;
$resultFile  = isset($argv[6]) && !empty($argv[6]) ? (string) $argv[6] : null;
$isolation   = isset($argv[7]) && !empty($argv[7]) ? (string) $argv[7] : null;

if ($doubtId <= 0 || $userId <= 0 || empty($actionId)) {
    fwrite(STDERR, "Usage: php doubt_reply_concurrency_worker.php <doubt_id> <user_id> <action_id> <content> [<barrier_file>] [<result_file>] [<isolation_level>]\n");
    exit(1);
}

global $wpdb;
if (!empty($isolation) && in_array(strtoupper($isolation), ['REPEATABLE READ', 'READ COMMITTED', 'SERIALIZABLE', 'READ UNCOMMITTED'], true)) {
    $wpdb->query("SET SESSION TRANSACTION ISOLATION LEVEL " . strtoupper($isolation));
}

wp_set_current_user($userId);

$container = Container::getInstance();
$controller = $container->make(DoubtController::class);

// If barrier file specified, wait until barrier is dropped to synchronize simultaneous execution
if (!empty($barrierFile)) {
    $timeout = microtime(true) + 10.0;
    while (!file_exists($barrierFile)) {
        if (microtime(true) > $timeout) {
            $err = json_encode(['status' => 'error', 'error' => 'Barrier timeout']);
            if ($resultFile) {
                file_put_contents($resultFile, $err);
            }
            fwrite(STDERR, $err . "\n");
            exit(1);
        }
        usleep(500); // 0.5 ms poll
    }
}

$request = new \WP_REST_Request('POST', "/courses/doubts/{$doubtId}/reply");
$request->set_url_params(['id' => $doubtId]);
$request->set_body_params([
    'content'   => $content,
    'action_id' => $actionId,
]);

$response = $controller->replyDoubt($request);
$status = $response->get_status();
$data = $response->get_data();

$result = [
    'status'    => ($status === 200 || $status === 201) ? 'success' : 'error',
    'http_code' => $status,
    'data'      => $data,
];
$encoded = json_encode($result);

if (!empty($resultFile)) {
    file_put_contents($resultFile, $encoded);
}

if ($status === 200 || $status === 201) {
    echo $encoded . "\n";
    exit(0);
} else {
    echo $encoded . "\n";
    // Exit with 0 if resultFile captured, otherwise 2 for CLI script signals
    exit(!empty($resultFile) ? 0 : 2);
}
