<?php
declare(strict_types=1);

/**
 * Concurrency worker for simultaneous identity linking tests.
 * Usage: php crm_link_concurrency_worker.php <identity_id> <wp_user_id> [<barrier_file>] [<result_file>] [<isolation_level>]
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Database\IdentityRepository;
use CNM\Dashboard\App\Controllers\IdentityController;

$identityId  = isset($argv[1]) ? (int) $argv[1] : 0;
$wpUserId    = isset($argv[2]) ? (int) $argv[2] : 0;
$barrierFile = isset($argv[3]) && !empty($argv[3]) ? (string) $argv[3] : null;
$resultFile  = isset($argv[4]) && !empty($argv[4]) ? (string) $argv[4] : null;
$isolation   = isset($argv[5]) && !empty($argv[5]) ? (string) $argv[5] : null;

if ($identityId <= 0 || $wpUserId <= 0) {
    fwrite(STDERR, "Usage: php crm_link_concurrency_worker.php <identity_id> <wp_user_id> [<barrier_file>] [<result_file>] [<isolation_level>]\n");
    exit(1);
}

global $wpdb;
if (!empty($isolation) && in_array(strtoupper($isolation), ['REPEATABLE READ', 'READ COMMITTED', 'SERIALIZABLE', 'READ UNCOMMITTED'], true)) {
    $wpdb->query("SET SESSION TRANSACTION ISOLATION LEVEL " . strtoupper($isolation));
}

// Barrier synchronization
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
        usleep(500); // 0.5 ms
    }
}

// Authenticate as administrator with manage_cnm_crm capability
$adminUsers = get_users(['role' => 'administrator', 'number' => 1]);
if (!empty($adminUsers)) {
    wp_set_current_user($adminUsers[0]->ID);
} else {
    wp_set_current_user(1);
}

$container = Container::getInstance();
$controller = $container->make(IdentityController::class);

$request = new \WP_REST_Request('POST', '/cnm/v1/crm/identities/link');
$request->set_header('Content-Type', 'application/json');
$request->set_body(json_encode([
    'identity_id' => $identityId,
    'wp_user_id'  => $wpUserId,
]));

$response = $controller->adminLinkStudent($request);
$statusCode = $response->get_status();
$responseData = $response->get_data();

$result = [
    'identity_id' => $identityId,
    'wp_user_id'  => $wpUserId,
    'http_code'   => $statusCode,
    'status'      => ($statusCode === 200) ? 'success' : (($statusCode === 409) ? 'conflict' : 'error'),
    'data'        => $responseData,
];

$encoded = json_encode($result);
if (!empty($resultFile)) {
    file_put_contents($resultFile, $encoded);
}
echo $encoded . "\n";
exit($statusCode === 200 ? 0 : ($statusCode === 409 ? 2 : 1));
