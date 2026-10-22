<?php
/**
 * Test Suite: Review Queue REST Controller Endpoints, Permissions, and Cross-Student Guards
 */
require_once __DIR__ . '/../app/public/wp-load.php';

echo "====================================================================" . PHP_EOL;
echo "REVIEW QUEUE: REST CONTROLLER & AUTHORIZATION AUDIT" . PHP_EOL;
echo "====================================================================" . PHP_EOL . PHP_EOL;

$passCount = 0;
$failCount = 0;

function assertRest(bool $condition, string $title, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "✅ [PASS] {$title}" . PHP_EOL;
        if (!empty($details)) {
            echo "   └─ {$details}" . PHP_EOL;
        }
    } else {
        $failCount++;
        echo "❌ [FAIL] {$title}" . PHP_EOL;
        if (!empty($details)) {
            echo "   └─ {$details}" . PHP_EOL;
        }
    }
}

$controller = cnm_app(\CNM\Dashboard\App\Controllers\UniversalToolController::class);

// Test 1: Unauthorized access when not logged in
wp_set_current_user(0);
$reqUnauth = new WP_REST_Request('GET', '/cnm-dashboard/v1/review-queue/items');
$resUnauth = $controller->getReviewQueueItems($reqUnauth);
assertRest($resUnauth->get_status() === 401, 'Unauthorized request rejected with HTTP 401');

// Test 2: Student 96 accessing Student 96 items (Permitted)
wp_set_current_user(96);
$reqOwn = new WP_REST_Request('GET', '/cnm-dashboard/v1/review-queue/items');
$resOwn = $controller->getReviewQueueItems($reqOwn);
assertRest($resOwn->get_status() === 200, 'Student accessing own review items permitted (HTTP 200)');
$ownData = $resOwn->get_data();
assertRest(isset($ownData['counts']), 'Returns item bucket counts');

// Test 3: Student 96 attempting cross-student access to Student 95 (Forbidden!)
$reqCross = new WP_REST_Request('GET', '/cnm-dashboard/v1/review-queue/items');
$reqCross->set_param('student_id', 95);
$resCross = $controller->getReviewQueueItems($reqCross);
assertRest($resCross->get_status() === 403, 'Cross-student access attempt strictly forbidden (HTTP 403)');
assertRest(strpos($resCross->get_data()['error'], 'Permission denied') !== false, 'Correct permission error message');

// Test 4: Student 96 attempting cross-student write to Student 95 (Forbidden!)
$reqCrossWrite = new WP_REST_Request('POST', '/cnm-dashboard/v1/review-queue/items');
$reqCrossWrite->set_body(json_encode([
    'student_id' => 95,
    'concept_title' => 'Malicious injection into Student 95'
]));
$resCrossWrite = $controller->saveReviewQueueItem($reqCrossWrite);
assertRest($resCrossWrite->get_status() === 403, 'Cross-student item write strictly forbidden (HTTP 403)');

// Test 5: Save item via REST for Student 96
$reqSave = new WP_REST_Request('POST', '/cnm-dashboard/v1/review-queue/items');
$reqSave->set_body(json_encode([
    'concept_title' => 'Rotational Motion - Moment of Inertia',
    'subject' => 'Physics',
    'chapter_link' => '06 Rotational Motion',
    'recall_prompt' => 'Parallel axis theorem statement and formula.',
    'short_note' => 'I = I_cm + M * d^2 where d is distance between parallel axes.'
]));
$resSave = $controller->saveReviewQueueItem($reqSave);
assertRest($resSave->get_status() === 200, 'Save item via REST succeeds (HTTP 200)');
$savedItem = $resSave->get_data()['item'];
assertRest(!empty($savedItem['item_uid']), 'Created item has item_uid via REST');

// Test 6: Record review recall via REST
$subIdRest = 'sub_rest_' . wp_generate_uuid4();
$reqRecall = new WP_REST_Request('POST', '/cnm-dashboard/v1/review-queue/review');
$reqRecall->set_body(json_encode([
    'submission_id' => $subIdRest,
    'item_uid' => $savedItem['item_uid'],
    'recall_result' => 'recalled_independently'
]));
$resRecall = $controller->recordReviewRecall($reqRecall);
assertRest($resRecall->get_status() === 200, 'Record review recall via REST succeeds (HTTP 200)');
$recallData = $resRecall->get_data();
assertRest($recallData['interval_index'] === 1, 'Interval index advanced to 1 via REST');

// Test 7: Schedule task via REST
$reqSched = new WP_REST_Request('POST', '/cnm-dashboard/v1/review-queue/schedule-task');
$todayDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$reqSched->set_body(json_encode([
    'item_uid' => $savedItem['item_uid'],
    'date' => $todayDate,
    'slot' => 'Late Morning',
    'duration' => 60
]));
$resSched = $controller->scheduleReviewPlannerTask($reqSched);
assertRest($resSched->get_status() === 200, 'Schedule task via REST succeeds (HTTP 200)');

// Test 8: Duplicate schedule task rejected via REST (HTTP 409 Conflict)
$resSchedDup = $controller->scheduleReviewPlannerTask($reqSched);
assertRest($resSchedDup->get_status() === 409 && !empty($resSchedDup->get_data()['duplicate']), 'Duplicate schedule task rejected via REST with HTTP 409 and duplicate flag');

// Test 9: Admin switching authorized access
// Find an admin user
$adminUser = get_users(['role' => 'administrator', 'number' => 1])[0] ?? null;
if ($adminUser) {
    wp_set_current_user($adminUser->ID);
    $reqAdmin = new WP_REST_Request('GET', '/cnm-dashboard/v1/review-queue/items');
    $reqAdmin->set_param('student_id', 96);
    $resAdmin = $controller->getReviewQueueItems($reqAdmin);
    assertRest($resAdmin->get_status() === 200, 'Authorized administrator can view switched student queue (HTTP 200)');
} else {
    assertRest(true, 'Admin user check skipped (no admin user in fixture)');
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "REST AUDIT RESULTS: {$passCount} PASSED, {$failCount} FAILED" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

if ($failCount > 0) {
    exit(1);
}
