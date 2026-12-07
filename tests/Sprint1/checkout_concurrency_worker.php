<?php
declare(strict_types=1);

/**
 * Checkout Concurrency Worker Process
 * Invoked as a separate OS process to test parallel checkout initialization on the same (student_id, action_id).
 */

if ($argc < 6) {
    echo json_encode(['error' => 'Usage: php checkout_concurrency_worker.php <studentId> <offerCode> <actionId> <barrierFile> <outputFile>']);
    exit(1);
}

$studentId   = (int) $argv[1];
$offerCode   = (string) $argv[2];
$actionId    = (string) $argv[3];
$barrierFile = (string) $argv[4];
$outputFile  = (string) $argv[5];

require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';

use CNM\Dashboard\App\Controllers\CommerceController;
use CNM\Dashboard\Commerce\Gateway\RazorpayTestGateway;
use CNM\Dashboard\Database\CommerceOrderRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Services\OutboxWorkerService;

$gateway = new RazorpayTestGateway('rzp_test_fixture', 'test_secret_fixture', 'test_webhook_fixture');
$orderRepo = new CommerceOrderRepository();
$entRepo = new EntitlementRepository();
$outboxWorker = new OutboxWorkerService();
$controller = new CommerceController($orderRepo, $entRepo, $outboxWorker, $gateway);

wp_set_current_user($studentId);

// Wait on barrier file for simultaneous release
$startTime = time();
while (!file_exists($barrierFile)) {
    usleep(5000); // 5ms
    if (time() - $startTime > 10) {
        file_put_contents($outputFile, json_encode(['error' => 'Barrier timeout']));
        exit(1);
    }
}

// Call checkout initialization
$req = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
$req->set_param('offer_code', $offerCode);
$req->set_param('action_id', $actionId);

$resp = $controller->createOrder($req);

$data = [
    'status_code' => $resp->get_status(),
    'data'        => $resp->get_data(),
];

file_put_contents($outputFile, json_encode($data));
exit(0);
