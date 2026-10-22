<?php
/**
 * Test Suite: Review Queue Backend Logic, Idempotency, Concurrency, and Planner Integration
 * Run outside webroot.
 */
require_once __DIR__ . '/../app/public/wp-load.php';

global $wpdb;

echo "====================================================================" . PHP_EOL;
echo "REVIEW QUEUE: BACKEND INTEGRITY & RECALL SCHEDULING AUDIT" . PHP_EOL;
echo "====================================================================" . PHP_EOL . PHP_EOL;

$passCount = 0;
$failCount = 0;

function assertTest(bool $condition, string $title, string $details = ''): void {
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

// Check Student 95 Invariant
$s95 = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertTest(
    $s95 && (int)$s95->student_id === 95 && $s95->updated_at === '2026-10-16 13:44:05',
    'Student 95 Invariant Check (Pre-Test)',
    "Row 24 student_id: {$s95->student_id}, updated_at: {$s95->updated_at}"
);

$studentId = 96;
$repo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
$plannerRepo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
$tz = $repo->getTimezone();
$nowKolkata = new DateTimeImmutable('now', $tz);
$todayKolkata = $nowKolkata->format('Y-m-d');
$tomorrowKolkata = $nowKolkata->modify('+1 day')->format('Y-m-d');
$overdueDateKolkata = $nowKolkata->modify('-3 days')->format('Y-m-d');

// Clean Student 96 fixtures in review tables before test
$wpdb->delete($wpdb->prefix . 'cnm_review_history', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_review_items', ['student_id' => $studentId]);

echo PHP_EOL . "--- STEP 1: Add Review Item & Default Scheduling ---" . PHP_EOL;

$createdItem = $repo->createItem($studentId, [
    'concept_title'       => 'Electromagnetic Induction - Faraday Law',
    'subject'             => 'Physics',
    'curriculum_topic_id' => 2,
    'chapter_link'        => '04 EMI & AC',
    'recall_prompt'       => 'State Faraday\'s Law of induction and Lenz\'s Law direction rule.',
    'short_note'          => 'Induced emf = -d(Phi)/dt. The minus sign represents Lenz\'s Law opposition to the change in magnetic flux.',
]);

assertTest(!empty($createdItem['item_uid']), 'Item created with stable item_uid', "UID: {$createdItem['item_uid']}");
assertTest($createdItem['next_review_date'] === $tomorrowKolkata, 'Default next review date is tomorrow in Asia/Kolkata', "Date: {$createdItem['next_review_date']} vs {$tomorrowKolkata}");
assertTest((int)$createdItem['interval_index'] === 0, 'New item starts at interval index 0 (1 day)');
assertTest((int)$createdItem['version'] === 1, 'Initial version is 1');

echo PHP_EOL . "--- STEP 2: Timezone & Bucketing (Overdue, Today, Upcoming) ---" . PHP_EOL;

// Create an overdue item
$overdueItem = $repo->createItem($studentId, [
    'concept_title'    => 'Chemical Kinetics - Arrhenius Equation',
    'subject'          => 'Chemistry',
    'chapter_link'     => '03 Chemical Kinetics',
    'recall_prompt'    => 'Write the Arrhenius equation relating rate constant and temperature.',
    'short_note'       => 'k = A * exp(-Ea / RT). Plot of ln(k) vs 1/T yields slope = -Ea/R.',
    'next_review_date' => $overdueDateKolkata,
]);

// Create a due today item
$todayItem = $repo->createItem($studentId, [
    'concept_title'    => 'Matrices & Determinants - Invertibility',
    'subject'          => 'Mathematics',
    'chapter_link'     => '01 Matrices & Determinants',
    'recall_prompt'    => 'What condition guarantees that a square matrix is invertible?',
    'short_note'       => 'Matrix A is invertible iff det(A) != 0. Inverse = (1/det(A)) * adj(A).',
    'next_review_date' => $todayKolkata,
]);

$bucketData = $repo->getItemsForStudent($studentId);

assertTest($bucketData['counts']['overdue'] === 1, 'Exactly 1 item in Overdue bucket', "Found: {$bucketData['counts']['overdue']}");
assertTest($bucketData['counts']['today'] === 1, 'Exactly 1 item in Due Today bucket', "Found: {$bucketData['counts']['today']}");
assertTest($bucketData['counts']['upcoming'] === 1, 'Exactly 1 item in Upcoming (next 7 days) bucket', "Found: {$bucketData['counts']['upcoming']}");
assertTest($bucketData['overdue'][0]['item_uid'] === $overdueItem['item_uid'], 'Overdue item correctly identified in bucket');
assertTest($bucketData['today'][0]['item_uid'] === $todayItem['item_uid'], 'Due Today item correctly identified in bucket');
assertTest($bucketData['upcoming'][0]['item_uid'] === $createdItem['item_uid'], 'Upcoming item correctly identified in bucket');

echo PHP_EOL . "--- STEP 3: Edit Item & Optimistic Concurrency Conflict ---" . PHP_EOL;

// Normal edit with expected_version = 1
$editRes = $repo->updateItem($createdItem['item_uid'], $studentId, [
    'concept_title' => 'Electromagnetic Induction - Faraday & Lenz Law (Updated)',
    'recall_prompt' => 'Updated prompt: Explain Lenz law and energy conservation.',
], 1);

assertTest($editRes['success'] === true, 'Item edit succeeds when expected_version matches');
assertTest((int)$editRes['item']['version'] === 2, 'Version incremented to 2 after successful edit');

// Stale edit with old expected_version = 1 (should conflict!)
$staleEditRes = $repo->updateItem($createdItem['item_uid'], $studentId, [
    'concept_title' => 'Stale overwriting title attempt',
], 1);

assertTest(!empty($staleEditRes['conflict']), 'Stale edit rejected with conflict');
assertTest($staleEditRes['code'] === 409, 'Conflict returns HTTP 409 code');
assertTest($staleEditRes['current_version'] === 2, 'Current server version (2) reported');
assertTest($staleEditRes['unsaved_data']['concept_title'] === 'Stale overwriting title attempt', 'Unsaved user edits preserved in conflict response');

echo PHP_EOL . "--- STEP 4: Recall Results & Transparent Interval Progression ---" . PHP_EOL;

$testItemUid = $createdItem['item_uid']; // current interval_index = 0 (1 day)

// 4a: 'recalled_independently' -> advances one index (0 -> 1 = 3 days)
$subId1 = 'sub_test_' . wp_generate_uuid4();
$rec1 = $repo->recordReview($subId1, $testItemUid, $studentId, 'recalled_independently');

assertTest($rec1['success'] === true, 'Recall result "recalled_independently" recorded');
assertTest($rec1['interval_index'] === 1, 'Interval index advanced from 0 to 1', "Index: {$rec1['interval_index']}");
assertTest($rec1['interval_days'] === 3, 'Interval days is 3 calendar days (default rule)');
$expectedDate1 = $nowKolkata->modify('+3 days')->format('Y-m-d');
assertTest($rec1['next_review_date'] === $expectedDate1, "Next date scheduled to {$expectedDate1}");

// 4b: 'partly_recalled' -> retains current index (retains 1 = 3 days)
$subId2 = 'sub_test_' . wp_generate_uuid4();
$rec2 = $repo->recordReview($subId2, $testItemUid, $studentId, 'partly_recalled');

assertTest($rec2['success'] === true, 'Recall result "partly_recalled" recorded');
assertTest($rec2['interval_index'] === 1, 'Interval index retained at 1 on partial recall', "Index: {$rec2['interval_index']}");
assertTest($rec2['interval_days'] === 3, 'Interval days remains 3 calendar days');

// 4c: Advance through indices to max cap: 1 -> 2 (7d) -> 3 (14d) -> 4 (30d) -> 4 (capped)
$subId3 = 'sub_test_' . wp_generate_uuid4();
$rec3 = $repo->recordReview($subId3, $testItemUid, $studentId, 'recalled_independently'); // index 2 (7 days)
assertTest($rec3['interval_index'] === 2 && $rec3['interval_days'] === 7, 'Advanced to Index 2 (7 days)');

$subId4 = 'sub_test_' . wp_generate_uuid4();
$rec4 = $repo->recordReview($subId4, $testItemUid, $studentId, 'recalled_independently'); // index 3 (14 days)
assertTest($rec4['interval_index'] === 3 && $rec4['interval_days'] === 14, 'Advanced to Index 3 (14 days)');

$subId5 = 'sub_test_' . wp_generate_uuid4();
$rec5 = $repo->recordReview($subId5, $testItemUid, $studentId, 'recalled_independently'); // index 4 (30 days)
assertTest($rec5['interval_index'] === 4 && $rec5['interval_days'] === 30, 'Advanced to Index 4 (30 days cap)');

$subId6 = 'sub_test_' . wp_generate_uuid4();
$rec6 = $repo->recordReview($subId6, $testItemUid, $studentId, 'recalled_independently'); // index 4 (still capped at 30 days)
assertTest($rec6['interval_index'] === 4 && $rec6['interval_days'] === 30, 'Remains capped at Index 4 (30 days)');

// 4d: 'could_not_recall' -> resets to index 0 (1 day)
$subId7 = 'sub_test_' . wp_generate_uuid4();
$rec7 = $repo->recordReview($subId7, $testItemUid, $studentId, 'could_not_recall');
assertTest($rec7['interval_index'] === 0 && $rec7['interval_days'] === 1, 'Could not recall resets interval index to 0 (1 day)');
$expectedDateReset = $nowKolkata->modify('+1 day')->format('Y-m-d');
assertTest($rec7['next_review_date'] === $expectedDateReset, "Next review reset to tomorrow ({$expectedDateReset})");

// 4e: Student override of proposed date
$customDate = $nowKolkata->modify('+10 days')->format('Y-m-d');
$subId8 = 'sub_test_' . wp_generate_uuid4();
$rec8 = $repo->recordReview($subId8, $testItemUid, $studentId, 'recalled_independently', $customDate);
assertTest($rec8['next_review_date'] === $customDate, "Student override date applied successfully: {$customDate}");
assertTest($rec8['is_date_overridden'] === true, 'Date identified as overridden by student');

echo PHP_EOL . "--- STEP 5: Idempotency & Duplicate Submission Safety ---" . PHP_EOL;

// Retry subId8 with identical submission_id
$historyCountBefore = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE student_id = %d",
    $studentId
));

$recRetry = $repo->recordReview($subId8, $testItemUid, $studentId, 'recalled_independently', $customDate);
$historyCountAfter = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE student_id = %d",
    $studentId
));

assertTest($recRetry['duplicate_submission'] === true, 'Duplicate submission identified as idempotent');
assertTest($historyCountAfter === $historyCountBefore, 'Zero duplicate history rows inserted on retry (count unchanged)', "Count: {$historyCountAfter}");
assertTest($recRetry['next_review_date'] === $customDate, 'Schedule not advanced a second time');

echo PHP_EOL . "--- STEP 6: Archive & History Retention ---" . PHP_EOL;

$archiveSuccess = $repo->archiveItem($testItemUid, $studentId, true);
assertTest($archiveSuccess === true, 'Item successfully archived');

$bucketAfterArchive = $repo->getItemsForStudent($studentId, false);
$activeUids = array_merge(
    array_column($bucketAfterArchive['overdue'], 'item_uid'),
    array_column($bucketAfterArchive['today'], 'item_uid'),
    array_column($bucketAfterArchive['upcoming'], 'item_uid'),
    array_column($bucketAfterArchive['future'], 'item_uid')
);
assertTest(!in_array($testItemUid, $activeUids, true), 'Archived item excluded from active queue');

$historyForArchived = $repo->getReviewHistoryForItem($testItemUid, $studentId);
assertTest(count($historyForArchived) === 8, 'All 8 review history entries retained intact after archive', "History count: " . count($historyForArchived));

// Unarchive for task scheduling test
$repo->archiveItem($testItemUid, $studentId, false);

echo PHP_EOL . "--- STEP 7: Schedule Revision Task in Power Planner & Duplicate Protection ---" . PHP_EOL;

// Ensure Student 96 has power_planner initialized
$plannerState = $plannerRepo->getCurrentState($studentId, 'power_planner', 'default');
if (!$plannerState) {
    $plannerRepo->saveState($studentId, 'power_planner', 'default', [
        'planner' => [],
        'revision' => 1
    ], 'active', 0.0);
}

$taskDate = $tomorrowKolkata;
$scheduleRes1 = $repo->schedulePlannerTask($testItemUid, $studentId, $taskDate, 'Morning', 45, 'Active recall test');

assertTest($scheduleRes1['success'] === true, 'Revision task scheduled in Power Planner');
assertTest($scheduleRes1['task']['review_item_uid'] === $testItemUid, 'Planner task linked to review item UID');
assertTest($scheduleRes1['task']['task_type'] === 'Revision', 'Planner task type is Revision');

// Attempting duplicate schedule on same date
$scheduleRes2 = $repo->schedulePlannerTask($testItemUid, $studentId, $taskDate, 'Evening', 60);

assertTest($scheduleRes2['success'] === false, 'Duplicate schedule attempt rejected');
assertTest(!empty($scheduleRes2['duplicate']), 'Duplicate flag reported');
assertTest(strpos($scheduleRes2['message'], 'already scheduled') !== false, 'Clear duplicate error message returned');

// Verify Power Planner contains exactly 1 task for this item on taskDate
$pStateCheck = $plannerRepo->getCurrentState($studentId, 'power_planner', 'default');
$blocksOnDate = $pStateCheck->data_decoded['planner'][$taskDate]['blocks'] ?? [];
$reviewTasks = array_filter($blocksOnDate, fn($b) => ($b['review_item_uid'] ?? '') === $testItemUid);
assertTest(count($reviewTasks) === 1, 'Power Planner contains exactly 1 task (no duplicate tasks created)');

echo PHP_EOL . "--- SECTION: STUDENT 95 INVARIANT FINAL CHECK ---" . PHP_EOL;
$s95Final = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertTest(
    $s95Final && (int)$s95Final->student_id === 95 && $s95Final->updated_at === '2026-10-16 13:44:05',
    'Student 95 Invariant Check (Post-Test)',
    "Row 24 student_id: {$s95Final->student_id}, updated_at: {$s95Final->updated_at}"
);

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "AUDIT RESULTS: {$passCount} PASSED, {$failCount} FAILED" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

if ($failCount > 0) {
    exit(1);
}
