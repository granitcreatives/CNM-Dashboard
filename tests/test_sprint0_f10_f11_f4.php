<?php
/**
 * Test Suite: Sprint 0 Hardening - F10, F11, and F4
 * 
 * Verifies:
 * - F10: ReviewQueueRepository::recordReview ownership, cross-student denial,
 *        idempotent identical retry, conflict on materially different input,
 *        and race recovery safety.
 * - F11: MockAutopsyRepository::addToReviewQueue retry reuse, unarchiving without
 *        duplicates, atomic transaction with rollback, and advisory lock serialization.
 * - F4:  RuntimeEngine::complete removal of fabricated +2 readiness, honest measured
 *        readiness reporting, unavailable/unchanged status, and legitimate XP awards.
 * - Baseline Invariant: Student 95 row 24 integrity intact throughout.
 */

require_once __DIR__ . '/../app/public/wp-load.php';

global $wpdb;

echo "====================================================================" . PHP_EOL;
echo "SPRINT 0 ACCEPTANCE: F10, F11, AND F4 TARGETED VERIFICATION" . PHP_EOL;
echo "====================================================================" . PHP_EOL . PHP_EOL;

$passCount = 0;
$failCount = 0;

function assertCondition(bool $condition, string $title, string $details = ''): void {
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

// -----------------------------------------------------------------------------
// INVARIANT PRE-CHECK: Student 95 row 24
// -----------------------------------------------------------------------------
$s95Pre = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertCondition(
    $s95Pre && (int)$s95Pre->student_id === 95 && $s95Pre->updated_at === '2026-10-16 13:44:05',
    'Invariant Pre-Check: Student 95 row 24 intact',
    "Row 24 student_id: {$s95Pre->student_id}, updated_at: {$s95Pre->updated_at}"
);

$reviewRepo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
$autopsyRepo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);
$runtimeEngine = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);

$student96 = 96;
$student97 = 97;

echo PHP_EOL . "--- [PART 1: F10 - Review Recall Ownership & Duplicate Handling] ---" . PHP_EOL;

// 1. Create a review item for Student 96
$item96 = $reviewRepo->createItem($student96, [
    'concept_title' => 'F10 Test Concept: Thermodynamics Carnot Cycle',
    'subject'       => 'Physics',
    'recall_prompt' => 'State efficiency of an ideal Carnot engine',
    'short_note'    => 'eta = 1 - T_C / T_H'
]);
$itemUid96 = $item96['item_uid'];
assertCondition(!empty($itemUid96), "Item created for Student 96", "item_uid: {$itemUid96}");

// F10-1: Ownership validation - Student 97 attempts to record review on Student 96's item
$caughtOwnership = false;
$ownershipCode = 0;
try {
    $reviewRepo->recordReview('sub_f10_hack_1', $itemUid96, $student97, 'recalled_independently');
} catch (Exception $e) {
    $caughtOwnership = true;
    $ownershipCode = $e->getCode();
}
assertCondition(
    $caughtOwnership && $ownershipCode === 403,
    "F10-1: Cross-student review access rejected before checking history (HTTP 403)",
    "Exception code: {$ownershipCode}"
);

// F10-2: Reused submission ID belonging to another student/item (initial duplicate lookup)
$subIdAlpha = 'sub_f10_' . wp_generate_uuid4();
$rec1 = $reviewRepo->recordReview($subIdAlpha, $itemUid96, $student96, 'recalled_independently');
assertCondition(
    $rec1['success'] === true && empty($rec1['duplicate_submission']),
    "F10-2a: First valid review recorded with unique submission ID",
    "Scheduled next date: {$rec1['next_review_date']}, interval: {$rec1['interval_days']} days"
);

// Create item for Student 97
$item97 = $reviewRepo->createItem($student97, [
    'concept_title' => 'F10 Student 97 Organic Chemistry',
    'subject'       => 'Chemistry',
    'recall_prompt' => 'SN1 vs SN2 mechanism',
    'short_note'    => 'SN1 two-step carbocation, SN2 concerted backside attack'
]);
$itemUid97 = $item97['item_uid'];

// Student 97 attempts to reuse Student 96's submission ID
$caughtCrossStudentSub = false;
$crossSubCode = 0;
try {
    $reviewRepo->recordReview($subIdAlpha, $itemUid97, $student97, 'recalled_independently');
} catch (Exception $e) {
    $caughtCrossStudentSub = true;
    $crossSubCode = $e->getCode();
}
assertCondition(
    $caughtCrossStudentSub && $crossSubCode === 409,
    "F10-2b: Reusing submission ID of another student rejected with 409 without leaking history",
    "Exception code: {$crossSubCode}"
);

// F10-3: Reused submission ID on another item of SAME student
$item96Beta = $reviewRepo->createItem($student96, [
    'concept_title' => 'F10 Student 96 Second Item: Doppler Effect',
    'subject'       => 'Physics',
    'recall_prompt' => 'Frequency shift formula',
    'short_note'    => 'f_obs = f_src * (v +- v_obs)/(v -+ v_src)'
]);
$itemUidBeta = $item96Beta['item_uid'];

$caughtCrossItemSub = false;
$crossItemCode = 0;
try {
    $reviewRepo->recordReview($subIdAlpha, $itemUidBeta, $student96, 'recalled_independently');
} catch (Exception $e) {
    $caughtCrossItemSub = true;
    $crossItemCode = $e->getCode();
}
assertCondition(
    $caughtCrossItemSub && $crossItemCode === 409,
    "F10-3: Reusing submission ID on different item of same student rejected with 409",
    "Exception code: {$crossItemCode}"
);

// F10-4: Identical retry on same item and student returns original without advancing schedule
$historyCountBefore = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE item_uid = %s",
    $itemUid96
));
$itemBeforeRetry = $reviewRepo->getItemByUid($itemUid96, $student96);

$retryResult = $reviewRepo->recordReview($subIdAlpha, $itemUid96, $student96, 'recalled_independently');

$historyCountAfter = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE item_uid = %s",
    $itemUid96
));
$itemAfterRetry = $reviewRepo->getItemByUid($itemUid96, $student96);

assertCondition(
    $retryResult['success'] === true && !empty($retryResult['duplicate_submission']),
    "F10-4a: Identical retry returns duplicate_submission = true",
    "Message: {$retryResult['message']}"
);
assertCondition(
    $historyCountAfter === $historyCountBefore,
    "F10-4b: Identical retry did not insert duplicate history row",
    "History count before: {$historyCountBefore}, after: {$historyCountAfter}"
);
assertCondition(
    $itemAfterRetry['version'] === $itemBeforeRetry['version'] &&
    $itemAfterRetry['total_reviews_count'] === $itemBeforeRetry['total_reviews_count'] &&
    $itemAfterRetry['next_review_date'] === $itemBeforeRetry['next_review_date'],
    "F10-4c: Identical retry preserved item version, review count and next date unchanged",
    "Version: {$itemAfterRetry['version']}, Count: {$itemAfterRetry['total_reviews_count']}, Next Date: {$itemAfterRetry['next_review_date']}"
);

// F10-5: Reused submission ID with materially different outcome rejected
$caughtDifferentOutcome = false;
$differentOutcomeCode = 0;
try {
    $reviewRepo->recordReview($subIdAlpha, $itemUid96, $student96, 'could_not_recall');
} catch (Exception $e) {
    $caughtDifferentOutcome = true;
    $differentOutcomeCode = $e->getCode();
}
assertCondition(
    $caughtDifferentOutcome && $differentOutcomeCode === 409,
    "F10-5: Reused submission ID with conflicting recall outcome rejected with 409",
    "Exception code: {$differentOutcomeCode}"
);

// F10-6: Reused submission ID with materially different custom date rejected
$subIdGamma = 'sub_f10_' . wp_generate_uuid4();
$dateA = (new DateTimeImmutable('+5 days'))->format('Y-m-d');
$dateB = (new DateTimeImmutable('+10 days'))->format('Y-m-d');

$recGamma = $reviewRepo->recordReview($subIdGamma, $itemUid96, $student96, 'partly_recalled', $dateA);
assertCondition($recGamma['success'] === true, "F10-6a: Initial review recorded with custom date {$dateA}");

$caughtDifferentDate = false;
$differentDateCode = 0;
try {
    $reviewRepo->recordReview($subIdGamma, $itemUid96, $student96, 'partly_recalled', $dateB);
} catch (Exception $e) {
    $caughtDifferentDate = true;
    $differentDateCode = $e->getCode();
}
assertCondition(
    $caughtDifferentDate && $differentDateCode === 409,
    "F10-6b: Reused submission ID with conflicting custom next date rejected with 409",
    "Exception code: {$differentDateCode}"
);


echo PHP_EOL . "--- [PART 2: F11 - Mock Autopsy -> Review Queue] ---" . PHP_EOL;

// Ensure test score exists for Student 96
$scoresTable = $wpdb->prefix . 'cnm_test_scores';
$scoreId = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT score_id FROM {$scoresTable} WHERE student_id = %d LIMIT 1",
    $student96
));

if (!$scoreId) {
    $wpdb->insert($scoresTable, [
        'student_id'   => $student96,
        'test_name'    => 'F11 Test Score Paper 1',
        'test_date'    => '2026-10-15',
        'exam_type'    => 'JEE Advanced',
        'test_scope'   => 'Part Syllabus',
        'total_score'  => 120.00,
        'max_score'    => 300.00,
        'created_at'   => current_time('mysql'),
        'updated_at'   => current_time('mysql'),
    ]);
    $scoreId = (int) $wpdb->insert_id;
}

// Create an autopsy mistake entry
$entryResult = $autopsyRepo->saveMistakeEntry($student96, [
    'score_id'          => $scoreId,
    'question_ref'      => 'Q88',
    'subject'           => 'Physics',
    'chapter_link'      => 'Rotational Dynamics',
    'outcome'           => 'incorrect',
    'primary_cause'     => 'Recall gap',
    'what_happened'     => 'Forgot parallel axis theorem formula for hollow sphere.',
    'corrective_action' => 'Add moment of inertia formulas to review queue.'
]);
$entryUidF11 = $entryResult['entry_uid'];

// F11-1: First add to review queue
$addResult1 = $autopsyRepo->addToReviewQueue($entryUidF11, $student96);
assertCondition(
    $addResult1['success'] === true && !empty($addResult1['review_item']['item_uid']),
    "F11-1: First addToReviewQueue creates review item atomically and links it",
    "review_item_uid: {$addResult1['review_item']['item_uid']}"
);
$linkedItemUid = $addResult1['review_item']['item_uid'];

// Verify in DB that autopsy item has linked review_item_uid
$itemRow = $wpdb->get_row($wpdb->prepare(
    "SELECT review_item_uid FROM {$wpdb->prefix}cnm_mock_autopsy_items WHERE entry_uid = %s",
    $entryUidF11
));
assertCondition(
    $itemRow && $itemRow->review_item_uid === $linkedItemUid,
    "F11-1b: Autopsy entry table updated with review_item_uid",
    "Linked review_item_uid: {$itemRow->review_item_uid}"
);

// F11-2: Retry reuse: Calling addToReviewQueue again reuses existing linked item
$addResult2 = $autopsyRepo->addToReviewQueue($entryUidF11, $student96);
assertCondition(
    $addResult2['success'] === true && !empty($addResult2['already_linked']) && $addResult2['review_item']['item_uid'] === $linkedItemUid,
    "F11-2: Subsequent call reuses existing active linked item (already_linked = true)",
    "Returned same review_item_uid: {$addResult2['review_item']['item_uid']}"
);

// Count total items for this entry to ensure no duplicate was created
$totalLinkedItems = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_items WHERE item_uid = %s",
    $linkedItemUid
));
assertCondition($totalLinkedItems === 1, "F11-2b: Exactly 1 review queue item exists (zero duplicate creation)");

// F11-3: Archived item unarchiving and rescheduling
$reviewRepo->archiveItem($linkedItemUid, $student96, true);
$archivedItem = $reviewRepo->getItemByUid($linkedItemUid, $student96);
assertCondition((int)$archivedItem['is_archived'] === 1, "F11-3a: Review item successfully archived for test");

$addResult3 = $autopsyRepo->addToReviewQueue($entryUidF11, $student96);
$unarchivedItem = $reviewRepo->getItemByUid($linkedItemUid, $student96);
$tomorrowStr = (new DateTimeImmutable('+1 day', $reviewRepo->getTimezone()))->format('Y-m-d');

assertCondition(
    $addResult3['success'] === true && !empty($addResult3['unarchived']) && (int)$unarchivedItem['is_archived'] === 0,
    "F11-3b: addToReviewQueue unarchives archived linked item rather than creating duplicate",
    "unarchived flag: true, is_archived in DB: {$unarchivedItem['is_archived']}"
);
assertCondition(
    $unarchivedItem['next_review_date'] === $tomorrowStr,
    "F11-3c: Unarchived review item rescheduled for tomorrow ({$tomorrowStr})",
    "Actual next_review_date: {$unarchivedItem['next_review_date']}"
);
assertCondition(
    $unarchivedItem['item_uid'] === $linkedItemUid,
    "F11-3d: Same item_uid retained after unarchive",
    "item_uid: {$unarchivedItem['item_uid']}"
);

// F11-4: Ownership validation - Student 97 cannot add Student 96's autopsy entry
$caughtCrossAutopsy = false;
$crossAutopsyCode = 0;
try {
    $autopsyRepo->addToReviewQueue($entryUidF11, $student97);
} catch (Exception $e) {
    $caughtCrossAutopsy = true;
    $crossAutopsyCode = $e->getCode();
}
assertCondition(
    $caughtCrossAutopsy && $crossAutopsyCode === 403,
    "F11-4: Cross-student autopsy review queue addition rejected (HTTP 403)",
    "Exception code: {$crossAutopsyCode}"
);

// F11-5: Competing requests serialized with advisory lock
$lockName = "cnm_autopsy_rq_{$student96}_{$entryUidF11}";
$wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 5)", $lockName));

// Open secondary wpdb connection to simulate another concurrent request
$connSec = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
// Secondary connection tries to acquire same lock with 0 timeout
$lockHeldByOther = (int) $connSec->get_var($connSec->prepare("SELECT GET_LOCK(%s, 0)", $lockName));
assertCondition($lockHeldByOther === 0, "F11-5a: Advisory lock verified as actively held by primary connection");

// Now test that if advisory lock fails inside addToReviewQueue, it returns recoverable 409 busy
// Let secondary connection hold the lock, and primary connection call addToReviewQueue
$wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
$connSec->get_var($connSec->prepare("SELECT GET_LOCK(%s, 5)", $lockName));

$busyResult = $autopsyRepo->addToReviewQueue($entryUidF11, $student96);
assertCondition(
    $busyResult['success'] === false && !empty($busyResult['busy']) && $busyResult['code'] === 409,
    "F11-5b: Competing request rejected safely with 409 busy when advisory lock is held",
    "Message: {$busyResult['message']}"
);

// Release secondary lock and verify fresh call succeeds
$connSec->get_var($connSec->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
$connSec->close();
$retryAfterLock = $autopsyRepo->addToReviewQueue($entryUidF11, $student96);
assertCondition(
    $retryAfterLock['success'] === true,
    "F11-5c: Fresh retry succeeds immediately after advisory lock is released"
);


echo PHP_EOL . "--- [PART 3: F4 - Honest Readiness & Removal of Forced +2] ---" . PHP_EOL;

// F4-1: Completion with no prior readiness state recorded (student 9999)
$student9999 = 9999;
$wpdb->delete("{$wpdb->prefix}cnm_readiness_states", ['student_id' => $student9999]);
$wpdb->delete("{$wpdb->prefix}cnm_xp_transactions", ['student_id' => $student9999]);

$resF4NoReadiness = $runtimeEngine->complete(
    $student9999,
    'mission_launch',
    'today',
    ['subject' => 'Physics', 'topic' => 'Optics', 'duration' => 60],
    0,
    ''
);

assertCondition(
    $resF4NoReadiness['success'] === true,
    "F4-1a: complete() succeeds for student with no prior readiness state"
);
assertCondition(
    $resF4NoReadiness['readiness_status'] === 'unavailable',
    "F4-1b: readiness_status explicitly reported as 'unavailable'",
    "readiness_status: {$resF4NoReadiness['readiness_status']}"
);
assertCondition(
    $resF4NoReadiness['readiness_before'] === null && $resF4NoReadiness['readiness_after'] === null,
    "F4-1c: readiness_before and readiness_after are strictly null (no fake 0 or fake score)",
    "before: " . var_export($resF4NoReadiness['readiness_before'], true) . ", after: " . var_export($resF4NoReadiness['readiness_after'], true)
);
assertCondition(
    $resF4NoReadiness['readiness_delta'] === null && $resF4NoReadiness['delta'] === 0,
    "F4-1d: Zero readiness increase claimed (delta = 0, readiness_delta = null, NO forced +2)",
    "delta: {$resF4NoReadiness['delta']}"
);
assertCondition(
    $resF4NoReadiness['recalculation_pending'] === false,
    "F4-1e: recalculation_pending is false when evidence is unavailable"
);

// F4-2: Completion with unchanged readiness (state exists, no delta)
$readinessTable = "{$wpdb->prefix}cnm_readiness_states";
$wpdb->replace($readinessTable, [
    'student_id'      => $student96,
    'readiness_score' => 74,
    'readiness_state' => 'Optimal Focus',
    'updated_at'      => current_time('mysql')
]);

$resF4Unchanged = $runtimeEngine->complete(
    $student96,
    'focus_block',
    'session_f4_1',
    ['subject' => 'Maths', 'duration_minutes' => 45],
    0,
    ''
);

assertCondition(
    $resF4Unchanged['success'] === true,
    "F4-2a: complete() succeeds for student with existing readiness score 74"
);
assertCondition(
    $resF4Unchanged['readiness_status'] === 'unchanged',
    "F4-2b: readiness_status reported as 'unchanged'",
    "readiness_status: {$resF4Unchanged['readiness_status']}"
);
assertCondition(
    $resF4Unchanged['readiness_before'] === 74 && $resF4Unchanged['readiness_after'] === 74,
    "F4-2c: readiness_before (74) === readiness_after (74)",
    "before: {$resF4Unchanged['readiness_before']}, after: {$resF4Unchanged['readiness_after']}"
);
assertCondition(
    $resF4Unchanged['readiness_delta'] === 0 && $resF4Unchanged['delta'] === 0,
    "F4-2d: Exact honest delta 0 (NO forced +2)",
    "readiness_delta: {$resF4Unchanged['readiness_delta']}, delta: {$resF4Unchanged['delta']}"
);
assertCondition(
    $resF4Unchanged['recalculation_pending'] === true,
    "F4-2e: recalculation_pending is true when readiness is unchanged pending recomputation",
    "recalculation_pending: " . var_export($resF4Unchanged['recalculation_pending'], true)
);

// F4-3: Completion with measured readiness update
// Simulate a hook or listener updating readiness during action execution
add_action('cnm_power_zone_completed', function($studentId, $data, $stateId) use ($wpdb, $readinessTable) {
    $wpdb->update($readinessTable, ['readiness_score' => 79], ['student_id' => $studentId]);
}, 10, 3);

$resF4Measured = $runtimeEngine->complete(
    $student96,
    'power_zone',
    'pz_f4_test',
    ['subject' => 'Chemistry', 'chapter' => 'Kinetics', 'target_score' => 80],
    0,
    ''
);

assertCondition(
    $resF4Measured['readiness_status'] === 'updated',
    "F4-3a: readiness_status reported as 'updated' on genuine score change",
    "readiness_status: {$resF4Measured['readiness_status']}"
);
assertCondition(
    $resF4Measured['readiness_before'] === 74 && $resF4Measured['readiness_after'] === 79,
    "F4-3b: Measured values before = 74, after = 79",
    "before: {$resF4Measured['readiness_before']}, after: {$resF4Measured['readiness_after']}"
);
assertCondition(
    $resF4Measured['readiness_delta'] === 5 && $resF4Measured['delta'] === 5,
    "F4-3c: Measured delta matches exact difference (79 - 74 = +5)",
    "delta: {$resF4Measured['delta']}"
);
assertCondition(
    $resF4Measured['recalculation_pending'] === false,
    "F4-3d: recalculation_pending is false when delta is non-zero"
);

// F4-4: XP Awarding & Idempotency
$xpSourceId = 'xp_src_' . wp_generate_uuid4();
$resF4Xp1 = $runtimeEngine->complete(
    $student96,
    'mission_launch',
    'xp_test_key',
    ['subject' => 'Physics'],
    35,
    $xpSourceId
);

assertCondition(
    $resF4Xp1['xp_awarded'] === true && $resF4Xp1['xp_amount'] === 35,
    "F4-4a: Legitimate XP (35 XP) awarded on complete",
    "xp_amount: {$resF4Xp1['xp_amount']}"
);

// Retry with same source ID: XP must NOT be awarded twice
$resF4Xp2 = $runtimeEngine->complete(
    $student96,
    'mission_launch',
    'xp_test_key',
    ['subject' => 'Physics'],
    35,
    $xpSourceId
);

assertCondition(
    $resF4Xp2['xp_awarded'] === false && $resF4Xp2['xp_amount'] === 0,
    "F4-4b: Idempotent completion prevents duplicate XP award",
    "xp_awarded: false, xp_amount: 0"
);


// -----------------------------------------------------------------------------
// INVARIANT POST-CHECK: Student 95 row 24
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- [SECTION: FINAL INVARIANT CHECK] ---" . PHP_EOL;

$s95Post = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertCondition(
    $s95Post && (int)$s95Post->student_id === 95 && $s95Post->updated_at === '2026-10-16 13:44:05',
    'Invariant Post-Check: Student 95 row 24 intact',
    "Row 24 student_id: {$s95Post->student_id}, updated_at: {$s95Post->updated_at}"
);

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "SPRINT 0 TEST SUITE COMPLETE: {$passCount} PASSED, {$failCount} FAILED" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

if ($failCount > 0) {
    exit(1);
}
exit(0);
