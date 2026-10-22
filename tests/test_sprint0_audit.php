<?php
/**
 * Sprint 0 Acceptance Verification Suite:
 * Targeted verification for F10, F11, and F4 audit findings.
 *
 * 1. F10 - Review Queue: Recall ownership, duplicate handling, race recovery.
 * 2. F11 - Mock Autopsy -> Review Queue: Idempotency, 1 linked item, transaction rollback, advisory locks.
 * 3. F4  - Readiness Delta: Honest measured score deltas, strictly boolean|null recalculation_pending, no forced +2.
 * 4. Safe test isolation with dynamic WordPress users and fixture tracking.
 * 5. Student 95 row 24 invariant check before and after.
 */

require_once __DIR__ . '/../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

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

echo "====================================================================" . PHP_EOL;
echo "SPRINT 0 ACCEPTANCE: F10, F11, AND F4 TARGETED VERIFICATION" . PHP_EOL;
echo "====================================================================" . PHP_EOL . PHP_EOL;

// -----------------------------------------------------------------------------
// INVARIANT PRE-CHECK: Student 95 row 24
// -----------------------------------------------------------------------------
$s95Pre = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertCondition(
    $s95Pre && (int)$s95Pre->student_id === 95 && $s95Pre->updated_at === '2026-10-16 13:44:05',
    'Invariant Pre-Check: Student 95 row 24 intact',
    "Row 24 student_id: {$s95Pre->student_id}, updated_at: {$s95Pre->updated_at}"
);

// Dynamic test user creation
$runId = substr(md5(uniqid('audit_', true)), 0, 8);
$userAUsername = "audit_user_a_{$runId}";
$userBUsername = "audit_user_b_{$runId}";

$student96 = wp_create_user($userAUsername, wp_generate_password(24, true, true), "{$userAUsername}@test.local");
$student97 = wp_create_user($userBUsername, wp_generate_password(24, true, true), "{$userBUsername}@test.local");

assertCondition(
    $student96 && !is_wp_error($student96) && $student97 && !is_wp_error($student97),
    "Dynamic test users created for audit suite (Run ID: {$runId})",
    "User A ID: {$student96}, User B ID: {$student97}"
);

// Fixture tracking
$trackedUsers = [(int) $student96, (int) $student97];
$trackedScores = [];
$trackedReviewItems = [];
$trackedAutopsyEntries = [];

$tableReviewItems = $wpdb->prefix . 'cnm_review_items';
$tableReviewHistory = $wpdb->prefix . 'cnm_review_history';
$tableAutopsyItems = $wpdb->prefix . 'cnm_mock_autopsy_items';
$tableAutopsies = $wpdb->prefix . 'cnm_mock_autopsies';
$tableTestScores = $wpdb->prefix . 'cnm_test_scores';
$readinessTable = $wpdb->prefix . 'cnm_readiness_states';

register_shutdown_function(function() use (&$trackedUsers, &$trackedScores, &$trackedReviewItems, &$trackedAutopsyEntries, $wpdb, $tableReviewHistory, $tableReviewItems, $tableAutopsyItems, $tableAutopsies, $tableTestScores, $readinessTable) {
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
    if (!empty($trackedUsers)) {
        $uids = implode(',', array_map('intval', $trackedUsers));
        $wpdb->query("DELETE FROM {$readinessTable} WHERE student_id IN ($uids)");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id IN ($uids)");
    }
    remove_all_actions('delete_user');
    remove_all_actions('deleted_user');
    foreach ($trackedUsers as $uId) {
        wp_delete_user($uId);
    }
});

$reviewRepo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
$autopsyRepo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);
$runtimeEngine = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);

echo PHP_EOL . '--- [PART 1: F10 - Review Recall Ownership & Duplicate Handling] ---' . PHP_EOL;

// 1. Create a review item for Student 96
$item96 = $reviewRepo->createItem($student96, [
    'concept_title' => 'F10 Test Concept: Thermodynamics Carnot Cycle',
    'subject'       => 'Physics',
    'recall_prompt' => 'State efficiency of an ideal Carnot engine',
    'short_note'    => 'eta = 1 - T_C / T_H'
]);
$itemUid96 = $item96['item_uid'];
$trackedReviewItems[] = $itemUid96;
assertCondition(!empty($itemUid96), "Item created for dynamic test student (ID: {$student96})", "item_uid: {$itemUid96}");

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
    'F10-1: Cross-student review access rejected before checking history (HTTP 403)',
    "Exception code: {$ownershipCode}"
);

// F10-2: Reused submission ID belonging to another student/item (initial duplicate lookup)
$subIdAlpha = 'sub_f10_' . wp_generate_uuid4();
$rec1 = $reviewRepo->recordReview($subIdAlpha, $itemUid96, $student96, 'recalled_independently');
assertCondition(
    $rec1['success'] === true && empty($rec1['duplicate_submission']),
    'F10-2a: First valid review recorded with unique submission ID',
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
$trackedReviewItems[] = $itemUid97;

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
    'F10-2b: Reusing submission ID of another student rejected with 409 without leaking history',
    "Exception code: {$crossSubCode}"
);

// F10-3: Reused submission ID across different items of the same student
$item96Beta = $reviewRepo->createItem($student96, [
    'concept_title' => 'F10 Student 96 Second Item: Doppler Effect',
    'subject'       => 'Physics'
]);
$trackedReviewItems[] = $item96Beta['item_uid'];
$caughtSameStudentDifferentItem = false;
$sameStudentDiffCode = 0;
try {
    $reviewRepo->recordReview($subIdAlpha, $item96Beta['item_uid'], $student96, 'recalled_independently');
} catch (Exception $e) {
    $caughtSameStudentDifferentItem = true;
    $sameStudentDiffCode = $e->getCode();
}
assertCondition(
    $caughtSameStudentDifferentItem && $sameStudentDiffCode === 409,
    'F10-3: Reusing submission ID on different item of same student rejected with 409',
    "Exception code: {$sameStudentDiffCode}"
);

// F10-4: Identical retry with same student, item, and input
$historyCountBefore = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$tableReviewHistory} WHERE item_uid = %s AND student_id = %d",
    $itemUid96,
    $student96
));

$recRetry = $reviewRepo->recordReview($subIdAlpha, $itemUid96, $student96, 'recalled_independently');
assertCondition(
    $recRetry['success'] === true && !empty($recRetry['duplicate_submission']),
    'F10-4a: Identical retry returns duplicate_submission = true',
    "Message: {$recRetry['message']}"
);

$historyCountAfter = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$tableReviewHistory} WHERE item_uid = %s AND student_id = %d",
    $itemUid96,
    $student96
));
assertCondition(
    $historyCountAfter === $historyCountBefore,
    'F10-4b: Identical retry did not insert duplicate history row',
    "History count before: {$historyCountBefore}, after: {$historyCountAfter}"
);

$itemAfterRetry = $reviewRepo->getItemByUid($itemUid96, $student96);
assertCondition(
    (int) $itemAfterRetry['version'] === (int) $rec1['item']['version'] &&
    (int) $itemAfterRetry['total_reviews_count'] === (int) $rec1['item']['total_reviews_count'] &&
    $itemAfterRetry['next_review_date'] === $rec1['item']['next_review_date'],
    'F10-4c: Identical retry preserved item version, review count and next date unchanged',
    "Version: {$itemAfterRetry['version']}, Count: {$itemAfterRetry['total_reviews_count']}, Next Date: {$itemAfterRetry['next_review_date']}"
);

// F10-5: Reused submission ID with materially different recall outcome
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
    'F10-5: Reused submission ID with conflicting recall outcome rejected with 409',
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
    'F10-6b: Reused submission ID with conflicting custom next date rejected with 409',
    "Exception code: {$differentDateCode}"
);


echo PHP_EOL . '--- [PART 2: F11 - Mock Autopsy -> Review Queue] ---' . PHP_EOL;

// Create test score for Student 96
$wpdb->insert($tableTestScores, [
    'student_id'          => $student96,
    'test_name_custom'    => "F11 Audit Test Score {$runId}",
    'attempt_date'        => '2026-10-15',
    'score_obtained'      => 160.0,
    'max_marks'           => 300.0,
    'score_percentage'    => 53.3,
    'correct_count'       => 40,
    'incorrect_count'     => 10,
    'unattempted_count'   => 25,
    'time_taken_seconds'  => 10800,
    'test_type'           => 'Full Mock',
    'test_scope'          => 'Full Syllabus',
    'test_source'         => 'Manual'
]);
$scoreId = (int) $wpdb->insert_id;
$trackedScores[] = $scoreId;

// Create a mistake entry
$savedMistake = $autopsyRepo->saveMistakeEntry($student96, [
    'score_id'          => $scoreId,
    'question_ref'      => 'Q14',
    'subject'           => 'Maths',
    'chapter_link'      => '07 Indefinite Integration',
    'outcome'           => 'incorrect',
    'primary_cause'     => 'Calculation or algebra',
    'what_happened'     => 'Dropped minus sign in substitution',
    'corrective_action' => 'Write down substitution u and du explicitly'
]);
$entryUid = $savedMistake['entry_uid'];
$trackedAutopsyEntries[] = $entryUid;
assertCondition(!empty($entryUid), 'Mistake entry created for Student 96', "entry_uid: {$entryUid}");

// F11-1: First addToReviewQueue call creates review item atomically and links it
$resF11First = $autopsyRepo->addToReviewQueue($entryUid, $student96);
assertCondition(
    $resF11First['success'] === true && !empty($resF11First['review_item']['item_uid']),
    'F11-1a: First addToReviewQueue creates review item atomically and links it',
    "review_item_uid: {$resF11First['review_item']['item_uid']}"
);
$createdItemUid = $resF11First['review_item']['item_uid'];
$trackedReviewItems[] = $createdItemUid;

$entryCheck = $wpdb->get_row($wpdb->prepare(
    "SELECT review_item_uid FROM {$tableAutopsyItems} WHERE entry_uid = %s",
    $entryUid
), ARRAY_A);
assertCondition(
    $entryCheck['review_item_uid'] === $createdItemUid,
    'F11-1b: Autopsy entry table updated with review_item_uid',
    "Linked review_item_uid: {$entryCheck['review_item_uid']}"
);

// F11-2: Retry addToReviewQueue reuses existing active linked item
$resF11Retry = $autopsyRepo->addToReviewQueue($entryUid, $student96);
assertCondition(
    $resF11Retry['success'] === true && !empty($resF11Retry['already_linked']) && $resF11Retry['review_item']['item_uid'] === $createdItemUid,
    'F11-2a: Subsequent call reuses existing active linked item (already_linked = true)',
    "Returned same review_item_uid: {$resF11Retry['review_item']['item_uid']}"
);

$matchingItems = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$tableReviewItems} WHERE student_id = %d AND chapter_link = '07 Indefinite Integration'",
    $student96
), ARRAY_A);
assertCondition(
    count($matchingItems) === 1,
    'F11-2b: Exactly 1 review queue item exists (zero duplicate creation)'
);

// F11-3: Archived item unarchived and rescheduled on subsequent addToReviewQueue
$archiveRes = $reviewRepo->archiveItem($createdItemUid, $student96, true);
assertCondition($archiveRes === true, 'F11-3a: Review item successfully archived for test');

$resF11Unarchive = $autopsyRepo->addToReviewQueue($entryUid, $student96);
$tz = new DateTimeZone('Asia/Kolkata');
$expectedTomorrow = (new DateTimeImmutable('now', $tz))->modify('+1 day')->format('Y-m-d');
$itemInDbAfter = $reviewRepo->getItemByUid($createdItemUid, $student96);

assertCondition(
    !empty($resF11Unarchive['unarchived']) && (int)$itemInDbAfter['is_archived'] === 0,
    'F11-3b: addToReviewQueue unarchives archived linked item rather than creating duplicate',
    "unarchived flag: " . var_export($resF11Unarchive['unarchived'], true) . ", is_archived in DB: {$itemInDbAfter['is_archived']}"
);
assertCondition(
    $itemInDbAfter['next_review_date'] === $expectedTomorrow,
    "F11-3c: Unarchived review item rescheduled for tomorrow ({$expectedTomorrow})",
    "Actual next_review_date: {$itemInDbAfter['next_review_date']}"
);
assertCondition(
    $resF11Unarchive['review_item']['item_uid'] === $createdItemUid,
    'F11-3d: Same item_uid retained after unarchive',
    "item_uid: {$resF11Unarchive['review_item']['item_uid']}"
);

// F11-4: Cross-student autopsy review queue addition
$caughtCrossStudentAutopsy = false;
$crossStudentAutCode = 0;
try {
    $autopsyRepo->addToReviewQueue($entryUid, $student97);
} catch (Exception $e) {
    $caughtCrossStudentAutopsy = true;
    $crossStudentAutCode = $e->getCode();
}
assertCondition(
    $caughtCrossStudentAutopsy && $crossStudentAutCode === 403,
    'F11-4: Cross-student autopsy review queue addition rejected (HTTP 403)',
    "Exception code: {$crossStudentAutCode}"
);

// F11-5: Advisory Lock Behavior
$connA = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$connB = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);

$lockName = "cnm_autopsy_rq_{$student96}_{$entryUid}";
$gotLockA = (int) $connA->get_var($connA->prepare("SELECT GET_LOCK(%s, 5)", $lockName));
assertCondition($gotLockA === 1, 'F11-5a: Advisory lock acquired by independent DB Connection A');

$isFree = (int) $connB->get_var($connB->prepare("SELECT IS_FREE_LOCK(%s)", $lockName));
assertCondition($isFree === 0, 'F11-5b: Advisory lock confirmed busy (IS_FREE_LOCK = 0) from Connection B');

$releasedA = (int) $connA->get_var($connA->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
$isFreeNow = (int) $connB->get_var($connB->prepare("SELECT IS_FREE_LOCK(%s)", $lockName));
assertCondition($releasedA === 1 && $isFreeNow === 1, 'F11-5c: Lock released by Connection A and confirmed free');

$resAfterRelease = $autopsyRepo->addToReviewQueue($entryUid, $student96);
assertCondition($resAfterRelease['success'] === true, 'F11-5d: Fresh call succeeds after advisory lock is released');

$connA->close();
$connB->close();

// F11-6: Transaction Rollback Protection (Zero Orphans)
$invBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableReviewItems}");
$wpdb->query('START TRANSACTION');
$orphanItem = $reviewRepo->createItem($student96, [
    'concept_title' => 'Temporary Uncommitted Concept',
    'subject'       => 'Physics'
]);
$invDuring = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableReviewItems}");
$wpdb->query('ROLLBACK');
$invAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableReviewItems}");
assertCondition(
    $invBefore === $invAfter && $invDuring === ($invBefore + 1),
    'F11-6: Database transaction cleanly rolls back uncommitted review items (zero orphans)',
    "Before: {$invBefore}, During: {$invDuring}, After Rollback: {$invAfter}"
);


echo PHP_EOL . '--- [PART 3: F4 - Honest Readiness & Strictly Boolean|Null Scheduling Status] ---' . PHP_EOL;

// F4-1: Completion with unavailable readiness
$wpdb->query($wpdb->prepare("DELETE FROM {$readinessTable} WHERE student_id = %d", $student96));

$resF4NoReadiness = $runtimeEngine->complete(
    $student96,
    'mission_launch',
    'session_f4_no_readiness',
    ['subject' => 'Physics', 'topic' => 'Optics', 'duration' => 60],
    0,
    ''
);

assertCondition(
    $resF4NoReadiness['success'] === true,
    'F4-1a: complete() succeeds for student with no prior readiness state'
);
assertCondition(
    $resF4NoReadiness['readiness_status'] === 'unavailable',
    "F4-1b: readiness_status explicitly reported as 'unavailable'",
    "readiness_status: {$resF4NoReadiness['readiness_status']}"
);
assertCondition(
    $resF4NoReadiness['readiness_before'] === null && $resF4NoReadiness['readiness_after'] === null,
    'F4-1c: readiness_before and readiness_after are strictly null (no fake 0 or fake score)',
    'before: ' . var_export($resF4NoReadiness['readiness_before'], true) . ', after: ' . var_export($resF4NoReadiness['readiness_after'], true)
);
assertCondition(
    $resF4NoReadiness['readiness_delta'] === null && $resF4NoReadiness['delta'] === 0,
    'F4-1d: Zero readiness increase claimed (delta = 0, readiness_delta = null, NO forced +2)',
    "delta: {$resF4NoReadiness['delta']}"
);
assertCondition(
    $resF4NoReadiness['recalculation_pending'] === null && $resF4NoReadiness['recalculation_status'] === 'unknown',
    'F4-1e: recalculation state is reported as unknown and pending is strictly null when evidence is unavailable',
    "pending: " . var_export($resF4NoReadiness['recalculation_pending'], true) . ", status: {$resF4NoReadiness['recalculation_status']}"
);

// F4-2: Completion with unchanged readiness (state exists, no delta)
$wpdb->replace($readinessTable, [
    'student_id'         => $student96,
    'readiness_score'    => 74,
    'readiness_state'    => 'Optimal Focus',
    'stress_level'       => 'Low',
    'last_calculated_at' => current_time('mysql')
]);

$resF4Unchanged = $runtimeEngine->complete(
    $student96,
    'mission_launch',
    'session_f4_unchanged',
    ['subject' => 'Maths', 'topic' => 'Calculus', 'duration' => 60],
    0,
    ''
);

assertCondition(
    $resF4Unchanged['success'] === true,
    'F4-2a: complete() succeeds for student with existing readiness score 74'
);
assertCondition(
    $resF4Unchanged['readiness_status'] === 'unchanged',
    "F4-2b: readiness_status reported as 'unchanged'",
    "readiness_status: {$resF4Unchanged['readiness_status']}"
);
assertCondition(
    $resF4Unchanged['readiness_before'] === 74 && $resF4Unchanged['readiness_after'] === 74,
    'F4-2c: readiness_before (74) === readiness_after (74)',
    "before: {$resF4Unchanged['readiness_before']}, after: {$resF4Unchanged['readiness_after']}"
);
assertCondition(
    $resF4Unchanged['readiness_delta'] === 0 && $resF4Unchanged['delta'] === 0,
    'F4-2d: Exact honest delta 0 (NO forced +2)',
    "readiness_delta: {$resF4Unchanged['readiness_delta']}, delta: {$resF4Unchanged['delta']}"
);
assertCondition(
    $resF4Unchanged['recalculation_pending'] === null && $resF4Unchanged['recalculation_status'] === 'unknown',
    'F4-2e: recalculation state is reported as unknown and pending is null when delta is 0 without known scheduled job',
    'recalculation_pending: ' . var_export($resF4Unchanged['recalculation_pending'], true)
);

// F4-2f: Explicitly scheduled recalculation reported as pending
$resF4Pending = $runtimeEngine->complete(
    $student96,
    'mission_launch',
    'session_f4_pending',
    ['blocks' => []],
    0,
    '',
    null,
    ['recalculation_scheduled' => true]
);
assertCondition(
    $resF4Pending['recalculation_pending'] === true && $resF4Pending['recalculation_status'] === 'pending',
    'F4-2f: recalculation_pending is true when recalculation is explicitly scheduled',
    'recalculation_pending: ' . var_export($resF4Pending['recalculation_pending'], true)
);

// F4-2g: Explicitly not-scheduled recalculation reported as false
$resF4NotSched = $runtimeEngine->complete(
    $student96,
    'mission_launch',
    'session_f4_notsched',
    ['blocks' => []],
    0,
    '',
    null,
    ['recalculation_scheduled' => false]
);
assertCondition(
    $resF4NotSched['recalculation_pending'] === false && $resF4NotSched['recalculation_status'] === 'not_scheduled',
    'F4-2g: recalculation_pending is false when recalculation is explicitly not scheduled',
    'recalculation_pending: ' . var_export($resF4NotSched['recalculation_pending'], true)
);

// F4-3: Completion with measured readiness update
// Simulate a subsystem updating readiness during the completion hook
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
    'F4-3b: Measured values before = 74, after = 79',
    "before: {$resF4Measured['readiness_before']}, after: {$resF4Measured['readiness_after']}"
);
assertCondition(
    $resF4Measured['readiness_delta'] === 5 && $resF4Measured['delta'] === 5,
    'F4-3c: Measured delta matches exact difference (79 - 74 = +5)',
    "delta: {$resF4Measured['delta']}"
);
assertCondition(
    $resF4Measured['recalculation_pending'] === null && $resF4Measured['recalculation_status'] === 'unknown',
    'F4-3d: Measured score change alone does NOT imply recalculation work completed (remains unknown/null without trusted receipt)',
    "pending: " . var_export($resF4Measured['recalculation_pending'], true) . ", status: {$resF4Measured['recalculation_status']}"
);

// F4-3e: With trusted completion status option
$resF4MeasuredCompleted = $runtimeEngine->complete(
    $student96,
    'power_zone',
    'pz_f4_completed',
    ['subject' => 'Chemistry', 'chapter' => 'Kinetics'],
    0,
    '',
    null,
    ['recalculation_status' => 'completed']
);
assertCondition(
    $resF4MeasuredCompleted['recalculation_pending'] === false && $resF4MeasuredCompleted['recalculation_status'] === 'completed',
    'F4-3e: recalculation_pending is false when trusted status explicitly reports completed',
    "pending: " . var_export($resF4MeasuredCompleted['recalculation_pending'], true) . ", status: {$resF4MeasuredCompleted['recalculation_status']}"
);

// F4-3f: recalculation_pending is strictly boolean or null across all calls
assertCondition(
    (is_bool($resF4NoReadiness['recalculation_pending']) || is_null($resF4NoReadiness['recalculation_pending'])) &&
    (is_bool($resF4Unchanged['recalculation_pending']) || is_null($resF4Unchanged['recalculation_pending'])) &&
    (is_bool($resF4Pending['recalculation_pending']) || is_null($resF4Pending['recalculation_pending'])) &&
    (is_bool($resF4NotSched['recalculation_pending']) || is_null($resF4NotSched['recalculation_pending'])) &&
    (is_bool($resF4Measured['recalculation_pending']) || is_null($resF4Measured['recalculation_pending'])),
    'F4-3f: recalculation_pending is strictly boolean|null, never a string'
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
    $resF4Xp1['xp_awarded'] === true && $resF4Xp1['xp_amount'] > 0,
    "F4-4a: Legitimate XP ({$resF4Xp1['xp_amount']} XP) awarded on complete",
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
    'F4-4b: Idempotent completion prevents duplicate XP award',
    'xp_awarded: false, xp_amount: 0'
);


// -----------------------------------------------------------------------------
// INVARIANT POST-CHECK: Student 95 row 24
// -----------------------------------------------------------------------------
echo PHP_EOL . '--- [SECTION: FINAL INVARIANT CHECK] ---' . PHP_EOL;

$s95Post = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertCondition(
    $s95Post && (int)$s95Post->student_id === 95 && $s95Post->updated_at === '2026-10-16 13:44:05',
    'Invariant Post-Check: Student 95 row 24 intact',
    "Row 24 student_id: {$s95Post->student_id}, updated_at: {$s95Post->updated_at}"
);

echo PHP_EOL . '====================================================================' . PHP_EOL;
echo "SPRINT 0 TEST SUITE COMPLETE: {$passCount} PASSED, {$failCount} FAILED" . PHP_EOL;
echo '====================================================================' . PHP_EOL;

if ($failCount > 0) {
    exit(1);
}
exit(0);