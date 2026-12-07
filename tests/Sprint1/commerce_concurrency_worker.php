<?php
declare(strict_types=1);

/**
 * Commerce Concurrency Worker
 *
 * Supports two concurrency test modes:
 * Mode 1 (Admission Race): php commerce_concurrency_worker.php <order_id> <payment_id> <signature> <barrier_file> <result_file>
 * Mode 2 (Checkout Race):  php commerce_concurrency_worker.php checkout <student_id> <offer_code> <action_id> <barrier_file> <result_file>
 */

if ($argc < 6) {
    fwrite(STDERR, "Usage: php commerce_concurrency_worker.php <mode|order_id> ...\n");
    exit(1);
}

// Bootstrap WordPress
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\CommerceController;
use CNM\Dashboard\Commerce\AdmissionService;
use CNM\Dashboard\Commerce\Gateway\RazorpayTestGateway;
use CNM\Dashboard\Database\CommerceOrderRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Services\OutboxWorkerService;

if ($argv[1] === 'checkout') {
    if ($argc < 7) {
        fwrite(STDERR, "Usage: php commerce_concurrency_worker.php checkout <student_id> <offer_code> <action_id> <barrier_file> <result_file>\n");
        exit(1);
    }
    $studentId   = (int) $argv[2];
    $offerCode   = (string) $argv[3];
    $actionId    = (string) $argv[4];
    $barrierFile = (string) $argv[5];
    $resultFile  = (string) $argv[6];

    $gateway = new RazorpayTestGateway('rzp_test_fixture', 'test_secret_fixture', 'test_webhook_fixture');
    $orderRepo = new CommerceOrderRepository();
    $entRepo = new EntitlementRepository();
    $admissionService = new AdmissionService($orderRepo, $entRepo);
    $controller = new CommerceController($orderRepo, $admissionService, $gateway);

    wp_set_current_user($studentId);

    // Wait on synchronization barrier (up to 10 seconds)
    $timeout = microtime(true) + 10.0;
    while (!file_exists($barrierFile)) {
        if (microtime(true) > $timeout) {
            file_put_contents($resultFile, json_encode(['error' => 'Barrier timeout']));
            exit(1);
        }
        usleep(500); // 0.5 ms
    }

    try {
        $req = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
        $req->set_param('offer_code', $offerCode);
        $req->set_param('action_id', $actionId);
        $resp = $controller->createOrder($req);

        file_put_contents($resultFile, json_encode([
            'status_code' => $resp->get_status(),
            'data'        => $resp->get_data(),
        ]));
        exit(0);
    } catch (Throwable $e) {
        file_put_contents($resultFile, json_encode([
            'status_code' => 500,
            'error'       => $e->getMessage(),
        ]));
        exit(2);
    }
}

// Mode 1: Verified Admission Race
$orderId     = (int) $argv[1];
$paymentId   = $argv[2];
$signature   = $argv[3];
$barrierFile = $argv[4];
$resultFile  = $argv[5];

$container = Container::getInstance();
$orderRepo = $container->make(CommerceOrderRepository::class);
$entRepo   = $container->make(EntitlementRepository::class);
$admissionService = new AdmissionService($orderRepo, $entRepo);

// Wait on synchronization barrier (up to 10 seconds)
$timeout = microtime(true) + 10.0;
while (!file_exists($barrierFile)) {
    if (microtime(true) > $timeout) {
        file_put_contents($resultFile, json_encode(['error' => 'Barrier timeout']));
        exit(1);
    }
    usleep(500); // 0.5 ms
}

$start = microtime(true);
try {
    $result = $admissionService->processVerifiedAdmission($orderId, $paymentId, $signature);
    $duration = microtime(true) - $start;
    $result['duration'] = $duration;
    file_put_contents($resultFile, json_encode($result));
    exit(0);
} catch (Throwable $e) {
    $duration = microtime(true) - $start;
    file_put_contents($resultFile, json_encode([
        'error'     => $e->getMessage(),
        'duration'  => $duration,
        'exception' => get_class($e),
    ]));
    exit(2);
}
