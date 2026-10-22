<?php
/**
 * Test Suite: REFOCUS Mock Autopsy V1 REST API Endpoints & Ownership Guards
 */
require_once __DIR__ . '/../app/public/wp-load.php';

echo "====================================================================\n";
echo "   MOCK AUTOPSY V1: REST API & SECURITY AUDIT\n";
echo "====================================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertRest(bool $condition, string $title, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "✅ [PASS] {$title}\n";
        if (!empty($details)) {
            echo "   └─ {$details}\n";
        }
    } else {
        $failCount++;
        echo "❌ [FAIL] {$title}\n";
        if (!empty($details)) {
            echo "   └─ {$details}\n";
        }
    }
}

global $wpdb;
$controller = cnm_app(\CNM\Dashboard\App\Controllers\UniversalToolController::class);
$entitlementRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);
$studentId = 96;

$entitlementRepo->grantEntitlement($studentId, 'refocus', [
    'source'       => 'test_fixture',
    'reference_id' => 'test_suite',
    'reason'       => 'Refocus test suite entitlement for Student 96'
]);

// Find student 96 test score
$scoreRow = $wpdb->get_row($wpdb->prepare(
    "SELECT score_id FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d LIMIT 1",
    $studentId
));
assert(!empty($scoreRow), "Student 96 must have a test score");
$scoreId = (int) $scoreRow->score_id;

// Test 1: Unauthorized access when not logged in
wp_set_current_user(0);
$reqUnauth = new WP_REST_Request('GET', '/cnm-dashboard/v1/mock-autopsy/tests');
$resUnauth = $controller->getMockAutopsyTests($reqUnauth);
assertRest($resUnauth->get_status() === 401, 'Unauthorized request rejected with HTTP 401');

// Test 2: Student 96 accessing own tests list permitted (HTTP 200)
wp_set_current_user($studentId);
$reqOwn = new WP_REST_Request('GET', '/cnm-dashboard/v1/mock-autopsy/tests');
$resOwn = $controller->getMockAutopsyTests($reqOwn);
assertRest($resOwn->get_status() === 200, 'Student 96 accessing own tests list permitted (HTTP 200)');
$ownData = $resOwn->get_data();
assertRest(isset($ownData['tests']) && count($ownData['tests']) >= 1, 'Returns student test attempts');

// Test 3: Cross-student read attempt to Student 95 (Forbidden HTTP 403!)
$reqCross = new WP_REST_Request('GET', '/cnm-dashboard/v1/mock-autopsy/tests');
$reqCross->set_param('student_id', 95);
$resCross = $controller->getMockAutopsyTests($reqCross);
assertRest($resCross->get_status() === 403, 'Cross-student tests read forbidden (HTTP 403)');

// Test 4: Cross-student autopsy detail attempt to Student 95 (Forbidden HTTP 403!)
$reqCrossDetail = new WP_REST_Request('GET', '/cnm-dashboard/v1/mock-autopsy/detail');
$reqCrossDetail->set_param('student_id', 95);
$reqCrossDetail->set_param('score_id', $scoreId);
$resCrossDetail = $controller->getMockAutopsyDetail($reqCrossDetail);
assertRest($resCrossDetail->get_status() === 403, 'Cross-student detail read forbidden (HTTP 403)');

// Test 5: Cross-student entry write attempt to Student 95 (Forbidden HTTP 403!)
$reqCrossWrite = new WP_REST_Request('POST', '/cnm-dashboard/v1/mock-autopsy/entry');
$reqCrossWrite->set_body(json_encode([
    'student_id'   => 95,
    'score_id'     => $scoreId,
    'question_ref' => 'Q99',
    'subject'      => 'Physics'
]));
$resCrossWrite = $controller->saveMockAutopsyEntry($reqCrossWrite);
assertRest($resCrossWrite->get_status() === 403, 'Cross-student entry write strictly forbidden (HTTP 403)');

// Test 6: Save mistake entry via REST for Student 96 (HTTP 200)
$reqSave = new WP_REST_Request('POST', '/cnm-dashboard/v1/mock-autopsy/entry');
$reqSave->set_body(json_encode([
    'student_id'        => $studentId,
    'score_id'          => $scoreId,
    'question_ref'      => 'Q35',
    'subject'           => 'Chemistry',
    'chapter_link'      => '08 Thermodynamics',
    'question_type'     => 'Numerical',
    'outcome'           => 'incorrect',
    'primary_cause'     => 'Calculation or algebra',
    'what_happened'     => 'Used work done formula for irreversible process instead of reversible isothermal.',
    'corrective_action' => 'Check reversible vs irreversible keyword and verify W = -2.303 nRT log(V2/V1).',
    'has_marking_data'  => 1,
    'max_marks'         => 4.0,
    'awarded_marks'     => -1.0
]));
$resSave = $controller->saveMockAutopsyEntry($reqSave);
assertRest($resSave->get_status() === 200, 'Save mistake entry via REST succeeds (HTTP 200)');
$savedData = $resSave->get_data();
$savedEntry = $savedData['entry'];
assertRest((float)$savedEntry['marks_difference'] === 5.0, 'Marks difference arithmetic correct in REST response (5.0)');
assertRest(!empty($savedEntry['entry_uid']), 'Saved entry has entry_uid generated');

// Test 7: Get full autopsy detail via REST for Student 96 (HTTP 200)
$reqDetail = new WP_REST_Request('GET', '/cnm-dashboard/v1/mock-autopsy/detail');
$reqDetail->set_param('score_id', $scoreId);
$resDetail = $controller->getMockAutopsyDetail($reqDetail);
assertRest($resDetail->get_status() === 200, 'Get autopsy detail via REST succeeds (HTTP 200)');
$detailData = $resDetail->get_data();
assertRest(isset($detailData['metrics']), 'Response includes metrics');
assertRest(isset($detailData['marks']), 'Response includes marks accounting');
assertRest(isset($detailData['observations']), 'Response includes deterministic observations');

// Test 8: Schedule corrective task into Weekly Power Planner via REST (HTTP 200)
$targetDate = (new DateTimeImmutable('+2 days', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$reqSched = new WP_REST_Request('POST', '/cnm-dashboard/v1/mock-autopsy/schedule-task');
$reqSched->set_body(json_encode([
    'student_id' => $studentId,
    'entry_uid'  => $savedEntry['entry_uid'],
    'date'       => $targetDate,
    'slot'       => 'Afternoon',
    'duration'   => 45,
    'objective'  => 'Thermodynamics Isothermal Reversible Work Done Mastery'
]));
$resSched = $controller->scheduleMockAutopsyPlannerTask($reqSched);
assertRest($resSched->get_status() === 200, 'Schedule corrective task via REST succeeds (HTTP 200)');
$schedData = $resSched->get_data();
assertRest($schedData['success'] === true, 'Task schedule reported success');
assertRest(!empty($schedData['task']['id']), 'Scheduled task has ID');

// Test 9: Duplicate schedule attempt on same date returns HTTP 409
$reqDup = new WP_REST_Request('POST', '/cnm-dashboard/v1/mock-autopsy/schedule-task');
$reqDup->set_body(json_encode([
    'student_id' => $studentId,
    'entry_uid'  => $savedEntry['entry_uid'],
    'date'       => $targetDate,
    'slot'       => 'Evening',
    'duration'   => 45
]));
$resDup = $controller->scheduleMockAutopsyPlannerTask($reqDup);
assertRest($resDup->get_status() === 409, 'Duplicate task on same date rejected with HTTP 409');
assertRest(!empty($resDup->get_data()['duplicate']), 'Duplicate flag is true in error response');

// Test 10: 1-Click Add to Review Queue via REST (HTTP 200)
$reqRQ = new WP_REST_Request('POST', '/cnm-dashboard/v1/mock-autopsy/add-to-review-queue');
$reqRQ->set_body(json_encode([
    'student_id'    => $studentId,
    'entry_uid'     => $savedEntry['entry_uid'],
    'custom_prompt' => 'Thermodynamics work done formulas: Reversible vs Irreversible expressions.',
    'custom_note'   => 'Rev: W = -2.303 nRT log(V2/V1). Irrev: W = -P_ext * delta_V.'
]));
$resRQ = $controller->addMockAutopsyToReviewQueue($reqRQ);
assertRest($resRQ->get_status() === 200, 'Add to Review Queue via REST succeeds (HTTP 200)');
$rqData = $resRQ->get_data();
assertRest(!empty($rqData['review_item']['item_uid']), 'Review item created with UID via REST');

// Test 11: Save follow-up practice via REST (HTTP 200)
$reqFol = new WP_REST_Request('POST', '/cnm-dashboard/v1/mock-autopsy/followup');
$reqFol->set_body(json_encode([
    'student_id'             => $studentId,
    'entry_uid'              => $savedEntry['entry_uid'],
    'practice_date'          => current_time('Y-m-d'),
    'topic'                  => 'Thermodynamics Reversible Work',
    'is_repeat_of_original'  => 1,
    'questions_attempted'    => 3,
    'questions_correct'      => 3,
    'notes'                  => 'All 3 thermodynamics problems solved correctly.'
]));
$resFol = $controller->saveMockAutopsyFollowup($reqFol);
assertRest($resFol->get_status() === 200, 'Save follow-up practice via REST succeeds (HTTP 200)');
$folData = $resFol->get_data();
assertRest(!empty($folData['followup']['followup_uid']), 'Follow-up created with UID via REST');

// Test 12: Delete mistake entry via REST (HTTP 200)
$reqDel = new WP_REST_Request('DELETE', '/cnm-dashboard/v1/mock-autopsy/entry');
$reqDel->set_body(json_encode([
    'student_id' => $studentId,
    'entry_uid'  => $savedEntry['entry_uid']
]));
$resDel = $controller->deleteMockAutopsyEntry($reqDel);
assertRest($resDel->get_status() === 200, 'Delete mistake entry via REST succeeds (HTTP 200)');

// Test 13: Student 95 row 24 invariant check
$row24Final = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertRest($row24Final->updated_at === '2026-10-16 13:44:05', 'Student 95 row 24 updated_at invariant remains untouched');

echo "\n====================================================================\n";
echo "   REST TEST RESULTS: {$passCount} PASSED, {$failCount} FAILED\n";
echo "====================================================================\n";
