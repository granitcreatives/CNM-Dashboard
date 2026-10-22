<?php
/**
 * Test: Weekly Power Planner & Daily Missions Template Render & Review Queue Verification
 */
require_once __DIR__ . '/../app/public/wp-load.php';

global $wpdb;

echo "====================================================================" . PHP_EOL;
echo "TEST: POWER PLANNER & DAILY MISSIONS REVIEW QUEUE RENDERING" . PHP_EOL;
echo "====================================================================" . PHP_EOL . PHP_EOL;

$pass = 0;
$fail = 0;

function check(bool $cond, string $msg) {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "✅ [PASS] {$msg}" . PHP_EOL;
    } else {
        $fail++;
        echo "❌ [FAIL] {$msg}" . PHP_EOL;
    }
}

// 1. Check Student 95 invariant before
$row95 = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
check($row95 && (int)$row95->id === 24 && (int)$row95->student_id === 95 && $row95->updated_at === '2026-10-16 13:44:05', 'Student 95 Row 24 Invariant (Pre-test)');

// 2. Set current user to Student 96
wp_set_current_user(96);
$studentId = 96;

// 3. Render Weekly Power Planner template
ob_start();
try {
    include __DIR__ . '/../app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/power-planner.php';
    $plannerOutput = ob_get_clean();
    $plannerRenderSuccess = true;
} catch (\Throwable $e) {
    ob_end_clean();
    $plannerRenderSuccess = false;
    $plannerError = $e->getMessage();
}

check($plannerRenderSuccess, 'Weekly Power Planner template rendered without PHP fatal errors');
if (!$plannerRenderSuccess) {
    echo "Error: {$plannerError}" . PHP_EOL;
}

check(strpos($plannerOutput, 'id="cnmReviewQueueSection"') !== false, 'Review Queue collapsible section present in Power Planner');
check(strpos($plannerOutput, 'id="openAddReviewItemBtn"') !== false, 'Add Review Item button present in Power Planner');
check(strpos($plannerOutput, 'id="reviewItemModal"') !== false, 'Add/Edit Review Item modal present in Power Planner');
check(strpos($plannerOutput, 'id="reviewRecallModal"') !== false, 'Active Recall Review modal present in Power Planner');
check(strpos($plannerOutput, 'id="scheduleRevisionTaskModal"') !== false, 'Schedule Revision Task modal present in Power Planner');
check(strpos($plannerOutput, 'data-today-date=') !== false, 'Asia/Kolkata today date data attribute present in wrapper');
check(strpos($plannerOutput, 'data-default-review-date=') !== false, 'Default review date attribute present in wrapper');
check(strpos($plannerOutput, 'fetchReviewQueue') !== false, 'fetchReviewQueue JavaScript function embedded');
check(strpos($plannerOutput, 'openReviewRecallModalByUid') !== false, 'openReviewRecallModalByUid helper embedded');

// 4. Create a test planner block with review_item_uid on today's date for Student 96
$rqRepo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
$universalRepo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
$tz = $rqRepo->getTimezone();
$todayDateKolkata = (new \DateTime('now', $tz))->format('Y-m-d');

// Create a review item
$createdItem = $rqRepo->createItem($studentId, [
    'concept_title' => 'Rotational Dynamics & Rolling Friction',
    'subject' => 'Physics',
    'chapter_link' => '07 Systems of Particles and Rotational Motion',
    'recall_prompt' => 'Write down torque and angular momentum relation',
    'short_note' => 'tau = dL/dt = I * alpha',
    'next_review_date' => $todayDateKolkata
]);
$itemUid = $createdItem['item_uid'];
check(!empty($itemUid), "Review Item created for Student 96 (UID: {$itemUid})");

// Schedule a revision task for today
$schedRes = $rqRepo->schedulePlannerTask(
    $itemUid,
    $studentId,
    $todayDateKolkata,
    'Morning',
    45,
    'Review rolling motion conditions'
);
check($schedRes['success'] === true, 'Revision task scheduled in planner for today');

// 5. Render Daily Missions template
ob_start();
try {
    include __DIR__ . '/../app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/daily-missions.php';
    $missionsOutput = ob_get_clean();
    $missionsRenderSuccess = true;
} catch (\Throwable $e) {
    ob_end_clean();
    $missionsRenderSuccess = false;
    $missionsError = $e->getMessage();
}

check($missionsRenderSuccess, 'Daily Missions template rendered without PHP fatal errors');
if (!$missionsRenderSuccess) {
    echo "Error: {$missionsError}" . PHP_EOL;
}

check(strpos($missionsOutput, '🔁 Review') !== false, 'Daily Missions displays 🔁 Review badge for scheduled review item');
check(strpos($missionsOutput, 'Systems of Particles') !== false, 'Daily Missions renders the review task chapter');

// 6. Complete task in Daily Missions and verify recall is NOT automatically recorded
$plannerState = $universalRepo->getCurrentState($studentId, 'power_planner', 'default');
$stateData = $plannerState->data_decoded;
$targetTaskId = null;
foreach ($stateData['planner'][$todayDateKolkata]['blocks'] as &$block) {
    if (($block['review_item_uid'] ?? null) === $itemUid) {
        $block['status'] = 'Completed';
        $block['is_completed'] = true;
        $targetTaskId = $block['id'];
    }
}
$universalRepo->saveState($studentId, 'power_planner', 'default', $stateData, 'active', 0.0, ['expected_revision' => (int)($stateData['revision'] ?? 0)]);

// Re-check Review Item history count - should be 0 (completing task does NOT record recall!)
$itemCheck = $rqRepo->getItemByUid($itemUid, $studentId);
$history = $rqRepo->getReviewHistoryForItem($itemUid, $studentId);
check(count($history) === 0, 'Completing planner task does NOT record recall outcome (history count is 0)');
check((int)$itemCheck['interval_index'] === 0, 'Completing planner task does NOT advance interval index');

// Re-render Daily Missions: Completed task should now show "Record Recall" action link
ob_start();
include __DIR__ . '/../app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/daily-missions.php';
$missionsOutputCompleted = ob_get_clean();
check(strpos($missionsOutputCompleted, 'Record Recall') !== false, 'Completed review task in Daily Missions displays Record Recall button');
check(strpos($missionsOutputCompleted, 'review_item_uid=' . urlencode($itemUid)) !== false, 'Record Recall links to Weekly Planner with review_item_uid');

// Clean up Student 96 fixtures created during this test
$wpdb->delete($wpdb->prefix . 'cnm_review_history', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_review_items', ['student_id' => $studentId]);

// 7. Check Student 95 invariant post-test
$row95After = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
check($row95After && (int)$row95After->id === 24 && (int)$row95After->student_id === 95 && $row95After->updated_at === '2026-10-16 13:44:05', 'Student 95 Row 24 Invariant (Post-test)');

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "TEST RESULTS: {$pass} PASSED, {$fail} FAILED" . PHP_EOL;
echo "====================================================================" . PHP_EOL;
