<?php
/**
 * Test Suite: F10/F11 Real Authenticated REST API HTTP Behavior:
 * 1. Safely isolated test fixtures with dynamic WordPress test users.
 * 2. Clearly delineated Direct Controller Unit/Integration Tests.
 * 3. Real Network-Level Authenticated HTTP Requests through Local REST URLs.
 * 4. Verification of unauthenticated denial (401), cross-student denial (403),
 *    changed-submission conflict (409), and advisory lock-busy conflict (409).
 * 5. Clean teardown with zero foreign history or credentials logged.
 * 6. Student 95 row 24 invariant check before and after.
 */

require_once __DIR__ . '/../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

echo "====================================================================" . PHP_EOL;
echo "SPRINT 0: REAL HTTP REST API ENDPOINT & BOUNDARY AUDIT" . PHP_EOL;
echo "====================================================================" . PHP_EOL . PHP_EOL;

$passCount = 0;
$failCount = 0;

function assertHttp(bool $condition, string $title, string $details = ''): void {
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

global $wpdb;

// Invariant Pre-Check
$row24Pre = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertHttp(
    $row24Pre && (int) $row24Pre->student_id === 95 && $row24Pre->updated_at === '2026-10-16 13:44:05',
    'Invariant Pre-Check: Student 95 row 24 intact',
    "Row 24 student_id: {$row24Pre->student_id}, updated_at: {$row24Pre->updated_at}"
);

// Create fresh dynamic WordPress test users with unique run identifier
$runId = substr(md5(uniqid('rest_', true)), 0, 8);
$userAUsername = "rest_user_a_{$runId}";
$userBUsername = "rest_user_b_{$runId}";

$studentA = wp_create_user($userAUsername, wp_generate_password(24, true, true), "{$userAUsername}@test.local");
$studentB = wp_create_user($userBUsername, wp_generate_password(24, true, true), "{$userBUsername}@test.local");

assertHttp(
    $studentA && !is_wp_error($studentA) && $studentB && !is_wp_error($studentB),
    "Dynamic test users created with unique run ID ({$runId})",
    "User A ID: {$studentA}, User B ID: {$studentB}"
);

// Create Application Passwords for real network-level HTTP authentication
list($appPassA, $itemAppA) = WP_Application_Passwords::create_new_application_password($studentA, ['name' => 'RestHttpAuditA']);
list($appPassB, $itemAppB) = WP_Application_Passwords::create_new_application_password($studentB, ['name' => 'RestHttpAuditB']);

assertHttp(
    !empty($appPassA) && !empty($appPassB),
    'WordPress Application Passwords successfully generated for dynamic test users'
);

$authHeaderA = 'Basic ' . base64_encode("{$userAUsername}:{$appPassA}");
$authHeaderB = 'Basic ' . base64_encode("{$userBUsername}:{$appPassB}");

// Fixture tracking
$trackedUsers = [(int) $studentA, (int) $studentB];
$trackedScores = [];
$trackedReviewItems = [];
$trackedAutopsyEntries = [];

$tableReviewItems = $wpdb->prefix . 'cnm_review_items';
$tableReviewHistory = $wpdb->prefix . 'cnm_review_history';
$tableAutopsyItems = $wpdb->prefix . 'cnm_mock_autopsy_items';
$tableAutopsies = $wpdb->prefix . 'cnm_mock_autopsies';
$tableTestScores = $wpdb->prefix . 'cnm_test_scores';

// Safe targeted cleanup
register_shutdown_function(function() use (&$trackedUsers, &$trackedScores, &$trackedReviewItems, &$trackedAutopsyEntries, $wpdb, $tableReviewHistory, $tableReviewItems, $tableAutopsyItems, $tableAutopsies, $tableTestScores, $studentA, $itemAppA, $studentB, $itemAppB) {
    if (!empty($trackedReviewItems)) {
        $uids = "'" . implode("','", array_map('esc_sql', $trackedReviewItems)) . "'";
        $wpdb->query("DELETE FROM {$tableReviewHistory} WHERE item_uid IN ($uids)");
        $wpdb->query("DELETE FROM {$tableReviewItems} WHERE item_uid IN ($uids)");
    }
    if (!empty($trackedAutopsyEntries)) {
        $uids = "'" . implode("','", array_map('esc_sql', $trackedAutopsyEntries)) . "'";
        $wpdb->query("DELETE FROM {$tableAutopsyItems} WHERE entry_uid IN ($uids)");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_mock_autopsy_followups WHERE entry_uid IN ($uids)");
    }
    if (!empty($trackedScores)) {
        $ids = implode(',', array_map('intval', $trackedScores));
        $wpdb->query("DELETE FROM {$tableAutopsies} WHERE score_id IN ($ids)");
        $wpdb->query("DELETE FROM {$tableTestScores} WHERE score_id IN ($ids)");
    }
    if (!empty($itemAppA['uuid'])) {
        WP_Application_Passwords::delete_application_password($studentA, $itemAppA['uuid']);
    }
    if (!empty($itemAppB['uuid'])) {
        WP_Application_Passwords::delete_application_password($studentB, $itemAppB['uuid']);
    }
    $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_entitlements WHERE student_id IN ($studentA, $studentB)");
    $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id IN ($studentA, $studentB)");
    remove_all_actions('delete_user');
    remove_all_actions('deleted_user');
    foreach ($trackedUsers as $uId) {
        wp_delete_user($uId);
    }
});

$controller = cnm_app(\CNM\Dashboard\App\Controllers\UniversalToolController::class);
$reviewRepo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
$autopsyRepo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);
$entitlementRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);

// Authorize Student A and Student B with 'refocus' product entitlement
$entitlementRepo->grantEntitlement($studentA, 'refocus', [
    'source'       => 'test_fixture',
    'reference_id' => 'sprint0_test',
    'is_unlimited' => true,
    'reason'       => 'Sprint 0 Test Fixture Grant'
]);
$entitlementRepo->grantEntitlement($studentB, 'refocus', [
    'source'       => 'test_fixture',
    'reference_id' => 'sprint0_test',
    'is_unlimited' => true,
    'reason'       => 'Sprint 0 Test Fixture Grant'
]);

// Seed test score for Student A
$wpdb->insert($tableTestScores, [
    'student_id'         => $studentA,
    'test_name_custom'   => "Sprint 0 REST Audit Mock {$runId}",
    'attempt_date'       => '2026-10-19',
    'score_obtained'     => 150.0,
    'max_marks'          => 300.0,
    'score_percentage'   => 50.0,
    'correct_count'      => 40,
    'incorrect_count'    => 10,
    'unattempted_count'  => 25,
    'time_taken_seconds' => 10800,
    'test_type'          => 'Full Mock',
    'test_scope'         => 'Full Syllabus',
    'test_source'        => 'Manual'
]);
$scoreIdA = (int) $wpdb->insert_id;
$trackedScores[] = $scoreIdA;

// Create review items
$itemA1 = $reviewRepo->createItem($studentA, [
    'concept_title'    => 'Student A Secret Concept: Photoelectric Work Function',
    'subject'          => 'Physics',
    'recall_prompt'    => 'Explain stopping potential and threshold frequency',
    'short_note'       => 'eV_0 = h*nu - phi',
    'next_review_date' => '2026-10-20'
]);
$trackedReviewItems[] = $itemA1['item_uid'];

$itemA2 = $reviewRepo->createItem($studentA, [
    'concept_title'    => 'Student A Item 2: De Broglie Wavelength',
    'subject'          => 'Physics',
    'next_review_date' => '2026-10-20'
]);
$trackedReviewItems[] = $itemA2['item_uid'];

$itemB1 = $reviewRepo->createItem($studentB, [
    'concept_title'    => 'Student B Concept: Thermodynamic Carnot Engine',
    'subject'          => 'Physics',
    'next_review_date' => '2026-10-20'
]);
$trackedReviewItems[] = $itemB1['item_uid'];

// Create autopsy mistake entry for Student A
$autopsyEntryA = $autopsyRepo->saveMistakeEntry($studentA, [
    'score_id'          => $scoreIdA,
    'question_ref'      => 'Q12',
    'subject'           => 'Physics',
    'outcome'           => 'incorrect',
    'primary_cause'     => 'Concept gap',
    'what_happened'     => 'Confusion between threshold wavelength and frequency',
    'corrective_action' => 'Remember nu0 = c / lambda0 (inverse relation)',
]);
$entryUidA = $autopsyEntryA['entry_uid'];
$trackedAutopsyEntries[] = $entryUidA;

// ====================================================================
// SECTION 1: DIRECT CONTROLLER UNIT/INTEGRATION TESTS
// ====================================================================
echo PHP_EOL . "--- [SECTION 1: DIRECT CONTROLLER TESTS] ---" . PHP_EOL;

// 1. Cross-student review recall attempt
wp_set_current_user($studentB);
$reqCrossRecall = new WP_REST_Request('POST', '/cnm/v1/review-queue/review');
$reqCrossRecall->set_body_params([
    'submission_id' => 'sub_direct_cross_' . wp_generate_uuid4(),
    'item_uid'      => $itemA1['item_uid'],
    'recall_result' => 'recalled_independently'
]);
$resCrossRecall = $controller->recordReviewRecall($reqCrossRecall);
assertHttp(
    $resCrossRecall->get_status() === 403,
    '[Direct Controller] Cross-student review recall attempt rejected with HTTP 403',
    "HTTP Status: {$resCrossRecall->get_status()}, error: " . ($resCrossRecall->get_data()['error'] ?? '')
);

// 2. Cross-student autopsy review queue addition
wp_set_current_user($studentB);
$reqCrossAutopsy = new WP_REST_Request('POST', '/cnm/v1/mock-autopsy/add-to-review-queue');
$reqCrossAutopsy->set_body_params(['entry_uid' => $entryUidA]);
$resCrossAutopsy = $controller->addMockAutopsyToReviewQueue($reqCrossAutopsy);
assertHttp(
    $resCrossAutopsy->get_status() === 403,
    '[Direct Controller] Cross-student autopsy review queue addition rejected with HTTP 403',
    "HTTP Status: {$resCrossAutopsy->get_status()}"
);

// 3. Legitimate review by Student A
wp_set_current_user($studentA);
$subIdShared = 'sub_direct_shared_' . wp_generate_uuid4();
$reqA = new WP_REST_Request('POST', '/cnm/v1/review-queue/review');
$reqA->set_body_params([
    'submission_id' => $subIdShared,
    'item_uid'      => $itemA1['item_uid'],
    'recall_result' => 'recalled_independently'
]);
$resA = $controller->recordReviewRecall($reqA);
assertHttp($resA->get_status() === 200, '[Direct Controller] Legitimate review by Student A succeeds with HTTP 200');

// 4. Student B reusing Student A's submission ID
wp_set_current_user($studentB);
$reqBReusing = new WP_REST_Request('POST', '/cnm/v1/review-queue/review');
$reqBReusing->set_body_params([
    'submission_id' => $subIdShared,
    'item_uid'      => $itemB1['item_uid'],
    'recall_result' => 'recalled_independently'
]);
$resBReusing = $controller->recordReviewRecall($reqBReusing);
assertHttp(
    $resBReusing->get_status() === 409,
    '[Direct Controller] Reusing foreign student submission ID rejected with HTTP 409 Conflict'
);
$dataLeaked = $resBReusing->get_data();
assertHttp(
    empty($dataLeaked['history']) && empty($dataLeaked['item']) && strpos(json_encode($dataLeaked), 'Photoelectric') === false,
    '[Direct Controller] Zero foreign history, item fields, or confidential student concepts leaked in response',
    "Response payload: " . json_encode($dataLeaked)
);

// 5. Changed outcome reuse rejected with 409
wp_set_current_user($studentA);
$reqChangedOutcome = new WP_REST_Request('POST', '/cnm/v1/review-queue/review');
$reqChangedOutcome->set_body_params([
    'submission_id' => $subIdShared,
    'item_uid'      => $itemA1['item_uid'],
    'recall_result' => 'could_not_recall'
]);
$resChangedOutcome = $controller->recordReviewRecall($reqChangedOutcome);
assertHttp(
    $resChangedOutcome->get_status() === 409,
    '[Direct Controller] Reusing submission ID with changed recall outcome rejected with HTTP 409 Conflict'
);

// ====================================================================
// SECTION 2: NETWORK HTTP REST BOUNDARY TESTS
// ====================================================================
echo PHP_EOL . "--- [SECTION 2: NETWORK HTTP REST BOUNDARY TESTS] ---" . PHP_EOL;

$restBaseUrl = rest_url('cnm-dashboard/v1');

// Test 1: Unauthenticated network request denied with HTTP 401
$resUnauth = wp_remote_post("{$restBaseUrl}/review-queue/review", [
    'headers'   => ['Content-Type' => 'application/json'],
    'body'      => json_encode([
        'submission_id' => 'sub_net_unauth_' . wp_generate_uuid4(),
        'item_uid'      => $itemA1['item_uid'],
        'recall_result' => 'recalled_independently'
    ]),
    'sslverify' => false,
    'timeout'   => 5
]);
$statusUnauth = wp_remote_retrieve_response_code($resUnauth);
assertHttp(
    $statusUnauth === 401,
    '[Network HTTP] Unauthenticated request to /review-queue/review rejected with HTTP 401',
    "HTTP Status: {$statusUnauth}"
);

// Test 2: Cross-student review network request denied with HTTP 403
$resNetCross = wp_remote_post("{$restBaseUrl}/review-queue/review", [
    'headers'   => [
        'Content-Type'  => 'application/json',
        'Authorization' => $authHeaderB // Authenticated as User B attempting User A's item
    ],
    'body'      => json_encode([
        'submission_id' => 'sub_net_cross_' . wp_generate_uuid4(),
        'item_uid'      => $itemA1['item_uid'],
        'recall_result' => 'recalled_independently'
    ]),
    'sslverify' => false,
    'timeout'   => 5
]);
$statusNetCross = wp_remote_retrieve_response_code($resNetCross);
assertHttp(
    $statusNetCross === 403,
    '[Network HTTP] Cross-student review request through real REST routing rejected with HTTP 403',
    "HTTP Status: {$statusNetCross}"
);

// Test 3: Cross-student mock autopsy review queue addition denied with HTTP 403
$resNetCrossAut = wp_remote_post("{$restBaseUrl}/mock-autopsy/add-to-review-queue", [
    'headers'   => [
        'Content-Type'  => 'application/json',
        'Authorization' => $authHeaderB // Authenticated as User B attempting User A's autopsy entry
    ],
    'body'      => json_encode([
        'entry_uid' => $entryUidA
    ]),
    'sslverify' => false,
    'timeout'   => 5
]);
$statusNetCrossAut = wp_remote_retrieve_response_code($resNetCrossAut);
assertHttp(
    $statusNetCrossAut === 403,
    '[Network HTTP] Cross-student autopsy review queue addition rejected with HTTP 403',
    "HTTP Status: {$statusNetCrossAut}"
);

// Test 4: Legitimate network review by Student A
$netSubId = 'sub_net_legit_' . wp_generate_uuid4();
$resNetA = wp_remote_post("{$restBaseUrl}/review-queue/review", [
    'headers'   => [
        'Content-Type'  => 'application/json',
        'Authorization' => $authHeaderA
    ],
    'body'      => json_encode([
        'submission_id'    => $netSubId,
        'item_uid'         => $itemA2['item_uid'],
        'recall_result'    => 'recalled_independently',
        'custom_next_date' => '2026-10-25'
    ]),
    'sslverify' => false,
    'timeout'   => 5
]);
$statusNetA = wp_remote_retrieve_response_code($resNetA);
assertHttp(
    $statusNetA === 200,
    '[Network HTTP] Authenticated legitimate review by Student A succeeds with HTTP 200',
    "HTTP Status: {$statusNetA}"
);

// Test 5: Reusing Student A's submission ID by Student B over network returns 409 without leaking history
$resNetReusedForeign = wp_remote_post("{$restBaseUrl}/review-queue/review", [
    'headers'   => [
        'Content-Type'  => 'application/json',
        'Authorization' => $authHeaderB
    ],
    'body'      => json_encode([
        'submission_id' => $netSubId,
        'item_uid'      => $itemB1['item_uid'],
        'recall_result' => 'recalled_independently'
    ]),
    'sslverify' => false,
    'timeout'   => 5
]);
$statusNetReusedForeign = wp_remote_retrieve_response_code($resNetReusedForeign);
$bodyNetReusedForeign = json_decode(wp_remote_retrieve_body($resNetReusedForeign), true);
assertHttp(
    $statusNetReusedForeign === 409,
    '[Network HTTP] Reusing foreign submission ID over network rejected with HTTP 409 Conflict',
    "HTTP Status: {$statusNetReusedForeign}"
);
assertHttp(
    empty($bodyNetReusedForeign['history']) && empty($bodyNetReusedForeign['item']) && strpos(json_encode($bodyNetReusedForeign), 'De Broglie') === false,
    '[Network HTTP] Zero foreign data leaked over network response',
    "Response: " . json_encode($bodyNetReusedForeign)
);

// Test 6: Reusing submission ID with changed payload over network returns 409
$resNetChanged = wp_remote_post("{$restBaseUrl}/review-queue/review", [
    'headers'   => [
        'Content-Type'  => 'application/json',
        'Authorization' => $authHeaderA
    ],
    'body'      => json_encode([
        'submission_id' => $netSubId,
        'item_uid'      => $itemA2['item_uid'],
        'recall_result' => 'could_not_recall' // Changed outcome
    ]),
    'sslverify' => false,
    'timeout'   => 5
]);
$statusNetChanged = wp_remote_retrieve_response_code($resNetChanged);
assertHttp(
    $statusNetChanged === 409,
    '[Network HTTP] Changed-payload submission reuse over network rejected with HTTP 409 Conflict',
    "HTTP Status: {$statusNetChanged}"
);

// Test 7: Advisory lock busy returns explicit HTTP 409 over network
$dbConnLock = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$lockNameNet = "cnm_autopsy_rq_{$studentA}_{$entryUidA}";
$acquiredNet = (int) $dbConnLock->get_var($dbConnLock->prepare("SELECT GET_LOCK(%s, 5)", $lockNameNet));
assertHttp($acquiredNet === 1, '[Network HTTP] Advisory lock acquired by independent DB connection');

// Send network HTTP request while lock held
$resNetBusy = wp_remote_post("{$restBaseUrl}/mock-autopsy/add-to-review-queue", [
    'headers'   => [
        'Content-Type'  => 'application/json',
        'Authorization' => $authHeaderA
    ],
    'body'      => json_encode([
        'entry_uid'    => $entryUidA,
        'lock_timeout' => 1
    ]),
    'sslverify' => false,
    'timeout'   => 10
]);
$statusNetBusy = wp_remote_retrieve_response_code($resNetBusy);
$bodyNetBusy = json_decode(wp_remote_retrieve_body($resNetBusy), true);

assertHttp(
    $statusNetBusy === 409,
    '[Network HTTP] Lock-busy state returns explicit HTTP 409 Conflict over network',
    "HTTP Status: {$statusNetBusy}"
);
assertHttp(
    !empty($bodyNetBusy['busy']) && $bodyNetBusy['code'] === 409,
    '[Network HTTP] Response contains busy => true and code => 409',
    "Body: " . json_encode($bodyNetBusy)
);

// Release lock
$releasedNet = (int) $dbConnLock->get_var($dbConnLock->prepare("SELECT RELEASE_LOCK(%s)", $lockNameNet));
$dbConnLock->close();
assertHttp($releasedNet === 1, '[Network HTTP] Advisory lock released');

// Retry after lock release succeeds with HTTP 200 over network
$resNetRecovered = wp_remote_post("{$restBaseUrl}/mock-autopsy/add-to-review-queue", [
    'headers'   => [
        'Content-Type'  => 'application/json',
        'Authorization' => $authHeaderA
    ],
    'body'      => json_encode([
        'entry_uid' => $entryUidA
    ]),
    'sslverify' => false,
    'timeout'   => 5
]);
$statusNetRecovered = wp_remote_retrieve_response_code($resNetRecovered);
$bodyNetRecovered = json_decode(wp_remote_retrieve_body($resNetRecovered), true);

assertHttp(
    $statusNetRecovered === 200,
    '[Network HTTP] Retry after lock release succeeds with HTTP 200 over network',
    "HTTP Status: {$statusNetRecovered}"
);
assertHttp(
    !empty($bodyNetRecovered['review_item']['item_uid']),
    '[Network HTTP] Review item created and linked via network REST response',
    "Linked item_uid: " . ($bodyNetRecovered['review_item']['item_uid'] ?? '')
);
if (!empty($bodyNetRecovered['review_item']['item_uid'])) {
    $trackedReviewItems[] = $bodyNetRecovered['review_item']['item_uid'];
}

// Final Invariant Check
echo PHP_EOL . "--- [SECTION: FINAL INVARIANT CHECK] ---" . PHP_EOL;
$row24Post = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertHttp(
    $row24Post && (int) $row24Post->student_id === 95 && $row24Post->updated_at === '2026-10-16 13:44:05',
    'Invariant Post-Check: Student 95 row 24 intact',
    "Row 24 student_id: {$row24Post->student_id}, updated_at: {$row24Post->updated_at}"
);

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "REST AUDIT RESULTS: {$passCount} PASSED, {$failCount} FAILED" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit($failCount === 0 ? 0 : 1);
