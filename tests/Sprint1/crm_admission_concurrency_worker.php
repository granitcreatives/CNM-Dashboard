<?php
declare(strict_types=1);

/**
 * Concurrency worker for simultaneous admission sync tests.
 * Usage: php crm_admission_concurrency_worker.php <wp_user_id> <order_id> <order_number> <product_code> <amount> [<barrier_file>] [<result_file>] [<isolation_level>]
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Database\IdentityRepository;

$wpUserId    = isset($argv[1]) ? (int)$argv[1] : 0;
$orderId     = isset($argv[2]) ? (int)$argv[2] : 0;
$orderNumber = isset($argv[3]) ? (string)$argv[3] : '';
$productCode = isset($argv[4]) ? (string)$argv[4] : '';
$amount      = isset($argv[5]) ? (int)$argv[5] : 0;
$barrierFile = isset($argv[6]) && !empty($argv[6]) ? (string)$argv[6] : null;
$resultFile  = isset($argv[7]) && !empty($argv[7]) ? (string)$argv[7] : null;
$isolation   = isset($argv[8]) && !empty($argv[8]) ? (string)$argv[8] : null;

if ($wpUserId <= 0 || $orderId <= 0 || empty($orderNumber)) {
    fwrite(STDERR, "Invalid arguments for crm_admission_concurrency_worker\n");
    exit(1);
}

global $wpdb;
if (!empty($isolation) && in_array(strtoupper($isolation), ['REPEATABLE READ', 'READ COMMITTED', 'SERIALIZABLE'], true)) {
    $wpdb->query("SET SESSION TRANSACTION ISOLATION LEVEL " . strtoupper($isolation));
}

// Barrier synchronization
if (!empty($barrierFile)) {
    $timeout = microtime(true) + 10.0;
    while (!file_exists($barrierFile)) {
        if (microtime(true) > $timeout) {
            $err = json_encode(['status' => 'error', 'error' => 'Barrier timeout']);
            if ($resultFile) file_put_contents($resultFile, $err);
            fwrite(STDERR, $err . "\n");
            exit(1);
        }
        usleep(500); // 0.5 ms
    }
}

$repo = new IdentityRepository($wpdb);
$context = [
    'order_id'     => $orderId,
    'order_number' => $orderNumber,
    'product_code' => $productCode,
    'amount'       => $amount,
    'currency'     => 'INR',
    'payment_id'   => 'pay_' . $orderNumber,
    'starts_at'    => current_time('mysql'),
    'expires_at'   => date('Y-m-d H:i:s', time() + 365 * 86400),
    'admitted_at'  => current_time('mysql'),
];

try {
    $result = $repo->syncIdentityOnAdmission($wpUserId, $context);
    $out = [
        'status'  => 'success',
        'result'  => $result,
        'orderId' => $orderId,
    ];
    if ($resultFile) file_put_contents($resultFile, json_encode($out));
    echo json_encode($out) . "\n";
    exit(0);
} catch (\Throwable $e) {
    $err = [
        'status'  => 'error',
        'error'   => $e->getMessage(),
        'orderId' => $orderId,
    ];
    if ($resultFile) file_put_contents($resultFile, json_encode($err));
    fwrite(STDERR, json_encode($err) . "\n");
    exit(1);
}
