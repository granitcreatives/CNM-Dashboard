<?php
/**
 * Test Suite: F10/F11/F4 Targeted Verification:
 * 1. Safely isolated test fixtures with dynamic WordPress test users.
 * 2. Actual Concurrency with two independent PHP processes (recordReview and addToReviewQueue).
 * 3. Worker readiness barrier confirmation and exit code capture.
 * 4. Reporting whether the duplicate-insert recovery branch was actually exercised.
 * 5. Lock-busy timeout and subsequent recovery.
 * 6. Controlled failure path (transactional rollback & zero orphans).
 * 7. Full-inventory duplicate assertions (comparing all rows for student across table).
 * 8. Edge cases: missing linked items, foreign-owned linked items, normalized request identity.
 * 9. Student 95 row 24 invariant check before and after.
 */

require_once __DIR__ . '/../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

echo "====================================================================" . PHP_EOL;
echo "SPRINT 0: CONCURRENCY, ROLLBACK, AND EDGE CASE VERIFICATION" . PHP_EOL;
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

global $wpdb;
$phpBinary = 'C:\Users\Preoator\AppData\Roaming\Local\lightning-services\php-8.2.29+0\bin\win64\php.exe';
$phpIni = 'C:\Users\Preoator\AppData\Roaming\Local\run\uLJpiaxW1\conf\php\php.ini';
$workerScript = __DIR__ . '/test_concurrency_worker.php';

// Invariant Pre-Check
$row24Pre = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertTest(
    $row24Pre && (int) $row24Pre->student_id === 95 && $row24Pre->updated_at === '2026-10-16 13:44:05',
    'Invariant Pre-Check: Student 95 row 24 intact',
    "Row 24 student_id: {$row24Pre->student_id}, updated_at: {$row24Pre->updated_at}"
);

// Generate unique run identifier for safe test isolation
$runId = substr(md5(uniqid('conc_', true)), 0, 8);
$userAUsername = "conc_user_a_{$runId}";
$userBUsername = "conc_user_b_{$runId}";

$studentIso1 = wp_create_user($userAUsername, wp_generate_password(24, true, true), "{$userAUsername}@test.local");
$studentIso2 = wp_create_user($userBUsername, wp_generate_password(24, true, true), "{$userBUsername}@test.local");

assertTest(
    $studentIso1 && !is_wp_error($studentIso1) && $studentIso2 && !is_wp_error($studentIso2),
    "Dynamic test users created with unique run ID ({$runId})",
    "User A ID: {$studentIso1}, User B ID: {$studentIso2}"
);

// Fixture tracking for targeted cleanup
$trackedUsers = [(int) $studentIso1, (int) $studentIso2];
$trackedScores = [];
$trackedReviewItems = [];
$trackedAutopsyEntries = [];

$reviewRepo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
$autopsyRepo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);

$tableReviewItems = $wpdb->prefix . 'cnm_review_items';
$tableReviewHistory = $wpdb->prefix . 'cnm_review_history';
$tableAutopsyItems = $wpdb->prefix . 'cnm_mock_autopsy_items';
$tableAutopsies = $wpdb->prefix . 'cnm_mock_autopsies';
$tableTestScores = $wpdb->prefix . 'cnm_test_scores';

// Cleanup on exit/failure - ONLY clean up records created in this run
register_shutdown_function(function() use (&$trackedUsers, &$trackedScores, &$trackedReviewItems, &$trackedAutopsyEntries, $wpdb, $tableReviewHistory, $tableReviewItems, $tableAutopsyItems, $tableAutopsies, $tableTestScores) {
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
    // Remove unrelated hook that references missing column in notifications table
    remove_all_actions('delete_user');
    remove_all_actions('deleted_user');
    foreach ($trackedUsers as $uId) {
        wp_delete_user($uId);
    }
});

// Seed test score for dynamic studentIso1
$wpdb->insert($tableTestScores, [
    'student_id'          => $studentIso1,
    'test_name_custom'    => "Sprint 0 Concurrency Test Exam {$runId}",
    'attempt_date'        => '2026-10-19',
    'score_obtained'      => 120.0,
    'max_marks'           => 300.0,
    'score_percentage'    => 40.0,
    'correct_count'       => 30,
    'incorrect_count'     => 15,
    'unattempted_count'   => 30,
    'time_taken_seconds'  => 10800,
    'physics_marks'       => 40.0,
    'chemistry_marks'     => 40.0,
    'math_bio_marks'      => 40.0,
    'test_type'           => 'Full Mock',
    'test_scope'          => 'Full Syllabus',
    'test_source'         => 'Manual'
]);
$scoreIdIso = (int) $wpdb->insert_id;
$trackedScores[] = $scoreIdIso;

echo PHP_EOL . "--- [PART 1: ACTUAL CONCURRENCY - recordReview() 2 INDEPENDENT PROCESSES] ---" . PHP_EOL;

// 1. Create a review item for studentIso1
$itemIso = $reviewRepo->createItem($studentIso1, [
    'concept_title'    => 'Wave Optics - Interference & Double Slit',
    'subject'          => 'Physics',
    'chapter_link'     => '09 Wave Optics',
    'recall_prompt'    => 'Fringe width formula and phase difference condition.',
    'short_note'       => 'beta = lambda * D / d. Path diff = n * lambda.',
    'next_review_date' => '2026-10-20'
]);
$itemUidIso = $itemIso['item_uid'];
$trackedReviewItems[] = $itemUidIso;
$concurrentSubId = 'sub_conc_' . wp_generate_uuid4();

// Baseline inventory before concurrency
$allReviewsBefore = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$tableReviewItems} WHERE student_id = %d", $studentIso1), ARRAY_A);
assertTest(count($allReviewsBefore) === 1, "Initial inventory: exactly 1 review item exists for student {$studentIso1}");

// Setup readiness flags, barrier and output files
$readyWorkerA = sys_get_temp_dir() . '/ready_a_' . wp_generate_uuid4() . '.flag';
$readyWorkerB = sys_get_temp_dir() . '/ready_b_' . wp_generate_uuid4() . '.flag';
$barrierRecord = sys_get_temp_dir() . '/barrier_record_' . wp_generate_uuid4() . '.flag';
$outWorkerA = sys_get_temp_dir() . '/worker_a_' . wp_generate_uuid4() . '.json';
$outWorkerB = sys_get_temp_dir() . '/worker_b_' . wp_generate_uuid4() . '.json';

@unlink($readyWorkerA);
@unlink($readyWorkerB);
@unlink($barrierRecord);
@unlink($outWorkerA);
@unlink($outWorkerB);

$cmdBase = "\"{$phpBinary}\" -c \"{$phpIni}\" \"{$workerScript}\" --action=record_review --student_id={$studentIso1} --sub_id={$concurrentSubId} --item_uid={$itemUidIso} --recall_result=recalled_independently --barrier_file=\"{$barrierRecord}\"";

$cmdA = $cmdBase . " --ready_file=\"{$readyWorkerA}\" --out_file=\"{$outWorkerA}\"";
$cmdB = $cmdBase . " --ready_file=\"{$readyWorkerB}\" --out_file=\"{$outWorkerB}\"";

$descA = [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']];
$descB = [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']];

$procA = proc_open($cmdA, $descA, $pipesA);
$procB = proc_open($cmdB, $descB, $pipesB);

// Wait for both worker processes to bootstrap and reach readiness barrier
$startWait = microtime(true);
$bothReady = false;
while (microtime(true) - $startWait < 6.0) {
    if (file_exists($readyWorkerA) && file_exists($readyWorkerB)) {
        $bothReady = true;
        break;
    }
    usleep(1000); // 1ms poll
}
assertTest($bothReady, 'Both independent workers reached readiness barrier before release');

// Release barrier: touch barrier file so both processes fire simultaneously
touch($barrierRecord);

// Read stdout/stderr pipes to prevent OS pipe buffer saturation
$stdoutA = stream_get_contents($pipesA[1]);
$stderrA = stream_get_contents($pipesA[2]);
$stdoutB = stream_get_contents($pipesB[1]);
$stderrB = stream_get_contents($pipesB[2]);

fclose($pipesA[0]); fclose($pipesA[1]); fclose($pipesA[2]);
fclose($pipesB[0]); fclose($pipesB[1]); fclose($pipesB[2]);

$exitCodeA = proc_close($procA);
$exitCodeB = proc_close($procB);

assertTest(
    $exitCodeA === 0 && $exitCodeB === 0,
    "Both workers exited successfully with code 0",
    "Worker A Exit Code: {$exitCodeA}, Worker B Exit Code: {$exitCodeB}"
);

$resA = json_decode(file_get_contents($outWorkerA), true);
$resB = json_decode(file_get_contents($outWorkerB), true);

assertTest(
    !empty($resA) && !empty($resB) && isset($resA['success']) && isset($resB['success']),
    'Both independent PHP processes executed and returned JSON results'
);

assertTest(
    $resA['success'] === true && $resB['success'] === true,
    'Both concurrent recordReview calls succeeded without fatal errors'
);

// Verify duplicate handling
$dupA = $resA['data']['duplicate_submission'] ?? false;
$dupB = $resB['data']['duplicate_submission'] ?? false;
assertTest(
    ($dupA && !$dupB) || (!$dupA && $dupB),
    'Exactly one process inserted initially and the competing process resolved via duplicate handling',
    "Worker A duplicate: " . var_export($dupA, true) . ", Worker B duplicate: " . var_export($dupB, true)
);

// Check if duplicate-insert race recovery branch was exercised
$pathA = $resA['data']['recovery_path'] ?? 'none';
$pathB = $resB['data']['recovery_path'] ?? 'none';
$raceExercised = ($pathA === 'duplicate_insert_race' || $pathB === 'duplicate_insert_race');

assertTest(
    $raceExercised,
    'Duplicate-insert race recovery branch was actually exercised in concurrency race',
    "Worker A path: {$pathA}, Worker B path: {$pathB}"
);

// Database Assertions
$historyRows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$tableReviewHistory} WHERE submission_id = %s", $concurrentSubId), ARRAY_A);
assertTest(
    count($historyRows) === 1,
    'Exactly ONE history row exists in database for concurrent submission ID',
    "History rows found: " . count($historyRows)
);

$updatedItem = $reviewRepo->getItemByUid($itemUidIso, $studentIso1);
assertTest((int)$updatedItem['total_reviews_count'] === 1, 'Total reviews count incremented exactly once (0 -> 1)');
assertTest((int)$updatedItem['version'] === 2, 'Item version incremented exactly once (1 -> 2)');
assertTest((int)$updatedItem['interval_index'] === 1, 'Interval index advanced to 1 (3 days)');

// Cleanup Part 1 temp files
@unlink($readyWorkerA);
@unlink($readyWorkerB);
@unlink($barrierRecord);
@unlink($outWorkerA);
@unlink($outWorkerB);

echo PHP_EOL . "--- [PART 2: ACTUAL CONCURRENCY - addToReviewQueue() 2 INDEPENDENT PROCESSES] ---" . PHP_EOL;

// Create mistake entry for studentIso1 via official repository method
$savedEntry = $autopsyRepo->saveMistakeEntry($studentIso1, [
    'score_id'          => $scoreIdIso,
    'question_ref'      => 'Q1',
    'subject'           => 'Chemistry',
    'chapter_link'      => '03 Chemical Kinetics',
    'outcome'           => 'incorrect',
    'primary_cause'     => 'Concept gap',
    'what_happened'     => 'Forgot formula for second order half life',
    'corrective_action' => 'Memorize 1/(k*A0) vs ln(2)/k',
]);
$entryUidIso = $savedEntry['entry_uid'];
$trackedAutopsyEntries[] = $entryUidIso;

// Inventory count before concurrent calls
$invBeforeAut = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableReviewItems} WHERE student_id = %d", $studentIso1));

// Setup readiness flags and barrier files for addToReviewQueue
$readyAutA = sys_get_temp_dir() . '/ready_aut_a_' . wp_generate_uuid4() . '.flag';
$readyAutB = sys_get_temp_dir() . '/ready_aut_b_' . wp_generate_uuid4() . '.flag';
$barrierAut = sys_get_temp_dir() . '/barrier_aut_' . wp_generate_uuid4() . '.flag';
$outAutA = sys_get_temp_dir() . '/aut_a_' . wp_generate_uuid4() . '.json';
$outAutB = sys_get_temp_dir() . '/aut_b_' . wp_generate_uuid4() . '.json';

@unlink($readyAutA);
@unlink($readyAutB);
@unlink($barrierAut);
@unlink($outAutA);
@unlink($outAutB);

$cmdAutBase = "\"{$phpBinary}\" -c \"{$phpIni}\" \"{$workerScript}\" --action=add_to_rq --student_id={$studentIso1} --entry_uid={$entryUidIso} --barrier_file=\"{$barrierAut}\"";
$cmdAutA = $cmdAutBase . " --ready_file=\"{$readyAutA}\" --out_file=\"{$outAutA}\"";
$cmdAutB = $cmdAutBase . " --ready_file=\"{$readyAutB}\" --out_file=\"{$outAutB}\"";

$procAutA = proc_open($cmdAutA, $descA, $pipesAutA);
$procAutB = proc_open($cmdAutB, $descB, $pipesAutB);

// Wait for both worker processes to bootstrap and reach readiness barrier
$startWaitAut = microtime(true);
$bothReadyAut = false;
while (microtime(true) - $startWaitAut < 6.0) {
    if (file_exists($readyAutA) && file_exists($readyAutB)) {
        $bothReadyAut = true;
        break;
    }
    usleep(1000);
}
assertTest($bothReadyAut, 'Both addToReviewQueue workers reached readiness barrier before release');

// Release barrier
touch($barrierAut);

$stdoutAutA = stream_get_contents($pipesAutA[1]);
$stderrAutA = stream_get_contents($pipesAutA[2]);
$stdoutAutB = stream_get_contents($pipesAutB[1]);
$stderrAutB = stream_get_contents($pipesAutB[2]);

fclose($pipesAutA[0]); fclose($pipesAutA[1]); fclose($pipesAutA[2]);
fclose($pipesAutB[0]); fclose($pipesAutB[1]); fclose($pipesAutB[2]);

$exitCodeAutA = proc_close($procAutA);
$exitCodeAutB = proc_close($procAutB);

assertTest(
    $exitCodeAutA === 0 && $exitCodeAutB === 0,
    "Both addToReviewQueue workers exited successfully with code 0",
    "Worker A: {$exitCodeAutA}, Worker B: {$exitCodeAutB}"
);

$resAutA = json_decode(file_get_contents($outAutA), true);
$resAutB = json_decode(file_get_contents($outAutB), true);

assertTest(!empty($resAutA) && !empty($resAutB), 'Both independent processes for addToReviewQueue finished and outputted results');
assertTest($resAutA['success'] === true && $resAutB['success'] === true, 'Both concurrent addToReviewQueue calls returned success');

$linkedUidA = $resAutA['data']['review_item']['item_uid'] ?? null;
$linkedUidB = $resAutB['data']['review_item']['item_uid'] ?? null;

assertTest(
    !empty($linkedUidA) && $linkedUidA === $linkedUidB,
    'Both processes agreed on the exact same linked review item UID',
    "UID A: {$linkedUidA}, UID B: {$linkedUidB}"
);

if (!empty($linkedUidA)) {
    $trackedReviewItems[] = $linkedUidA;
}

// Full inventory duplicate assertion: count ALL review items for this student in DB
$invAfterAut = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableReviewItems} WHERE student_id = %d", $studentIso1));
assertTest(
    $invAfterAut === $invBeforeAut + 1,
    'Full Inventory Duplicate Assertion: Total review items increased by exactly 1 under concurrency',
    "Before: {$invBeforeAut}, After: {$invAfterAut}"
);

// Verify DB entry link
$entryInDb = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tableAutopsyItems} WHERE entry_uid = %s", $entryUidIso), ARRAY_A);
assertTest(
    $entryInDb['review_item_uid'] === $linkedUidA,
    'Autopsy entry stably linked to the review item in database'
);

@unlink($readyAutA);
@unlink($readyAutB);
@unlink($barrierAut);
@unlink($outAutA);
@unlink($outAutB);

echo PHP_EOL . "--- [PART 3: ADVISORY LOCK BUSY TIMEOUT & RECOVERY] ---" . PHP_EOL;

// Hold lock from connection A
$dbConnA = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$lockNameTest = "cnm_autopsy_rq_{$studentIso1}_{$entryUidIso}";
$acquiredA = (int) $dbConnA->get_var($dbConnA->prepare("SELECT GET_LOCK(%s, 5)", $lockNameTest));
assertTest($acquiredA === 1, 'Advisory lock acquired by independent DB Connection A');

// Call addToReviewQueue directly while lock held
$busyResult = $autopsyRepo->addToReviewQueue($entryUidIso, $studentIso1, null, null, ['lock_timeout' => 1]);
assertTest(
    !empty($busyResult['code']) && $busyResult['code'] === 409 && !empty($busyResult['busy']),
    'addToReviewQueue returned explicit 409 busy response while lock held by Connection A',
    "code: {$busyResult['code']}, busy: " . var_export($busyResult['busy'], true) . ", message: {$busyResult['message']}"
);

// Release lock from Connection A
$releasedA = (int) $dbConnA->get_var($dbConnA->prepare("SELECT RELEASE_LOCK(%s)", $lockNameTest));
$dbConnA->close();
assertTest($releasedA === 1, 'Advisory lock successfully released by Connection A');

// Fresh call succeeds after release
$recoveredResult = $autopsyRepo->addToReviewQueue($entryUidIso, $studentIso1);
assertTest($recoveredResult['success'] === true, 'Fresh call succeeds cleanly after lock release (recovery verified)');

echo PHP_EOL . "--- [PART 4: CONTROLLED FAILURE PATH (ROLLBACK & ZERO ORPHANS)] ---" . PHP_EOL;

// Create new autopsy entry for failure test via official method
$failEntry = $autopsyRepo->saveMistakeEntry($studentIso1, [
    'score_id'          => $scoreIdIso,
    'question_ref'      => 'Q99',
    'subject'           => 'Physics',
    'chapter_link'      => '05 Rotational Motion',
    'outcome'           => 'incorrect',
    'primary_cause'     => 'Calculation or algebra',
    'what_happened'     => 'Moment of inertia integration mistake',
    'corrective_action' => 'Re-derive disk moment of inertia',
]);
$failEntryUid = $failEntry['entry_uid'];
$trackedAutopsyEntries[] = $failEntryUid;

$entryBefore = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tableAutopsyItems} WHERE entry_uid = %s", $failEntryUid), ARRAY_A);
assertTest($entryBefore['review_item_uid'] === null, 'New autopsy entry has review_item_uid = null initially');

$itemsBeforeFail = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableReviewItems} WHERE student_id = %d", $studentIso1));

// Trigger failure via controlled test seam
$exceptionCaught = false;
$exceptionMsg = '';
try {
    $autopsyRepo->addToReviewQueue($failEntryUid, $studentIso1, null, null, ['test_force_failure_after_create' => true]);
} catch (\Throwable $e) {
    $exceptionCaught = true;
    $exceptionMsg = $e->getMessage();
}

assertTest($exceptionCaught, 'Controlled test seam failure caught as expected', "Exception: {$exceptionMsg}");

// Assert zero orphans survived
$itemsAfterFail = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableReviewItems} WHERE student_id = %d", $studentIso1));
assertTest(
    $itemsAfterFail === $itemsBeforeFail,
    'Zero orphan review items survived after transaction rollback',
    "Items before: {$itemsBeforeFail}, Items after: {$itemsAfterFail}"
);

// Assert autopsy entry link unchanged
$entryAfterFail = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tableAutopsyItems} WHERE entry_uid = %s", $failEntryUid), ARRAY_A);
assertTest($entryAfterFail['review_item_uid'] === null, 'Autopsy entry review_item_uid remains unchanged (NULL)');

// Assert advisory lock released
$lockCheck = (int) $wpdb->get_var($wpdb->prepare("SELECT IS_FREE_LOCK(%s)", "cnm_autopsy_rq_{$studentIso1}_{$failEntryUid}"));
assertTest($lockCheck === 1, 'Advisory lock was cleanly released following rollback');

// Assert subsequent legitimate retry succeeds
$retryResult = $autopsyRepo->addToReviewQueue($failEntryUid, $studentIso1);
assertTest($retryResult['success'] === true, 'Subsequent legitimate call succeeds completely and links review item', "Linked item_uid: {$retryResult['review_item']['item_uid']}");
$trackedReviewItems[] = $retryResult['review_item']['item_uid'];

$entryFinal = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tableAutopsyItems} WHERE entry_uid = %s", $failEntryUid), ARRAY_A);
assertTest($entryFinal['review_item_uid'] === $retryResult['review_item']['item_uid'], 'Autopsy entry now updated with legitimate review_item_uid in database');

echo PHP_EOL . "--- [PART 5: EDGE CASES - MISSING, FOREIGN-OWNED, AND NORMALIZED DATES] ---" . PHP_EOL;

// Edge case 1: Missing linked item healing
$healEntry = $autopsyRepo->saveMistakeEntry($studentIso1, [
    'score_id'          => $scoreIdIso,
    'question_ref'      => 'Q42',
    'subject'           => 'Physics',
    'outcome'           => 'incorrect',
    'primary_cause'     => 'Recall gap',
]);
$healEntryUid = $healEntry['entry_uid'];
$trackedAutopsyEntries[] = $healEntryUid;

// Corrupt the link to simulate missing item
$missingItemUid = 'rq_item_nonexistent_' . wp_generate_uuid4();
$wpdb->update($tableAutopsyItems, ['review_item_uid' => $missingItemUid], ['entry_uid' => $healEntryUid]);

$healRes = $autopsyRepo->addToReviewQueue($healEntryUid, $studentIso1);
assertTest($healRes['success'] === true && $healRes['review_item']['item_uid'] !== $missingItemUid, 'Missing linked review item is healed by creating a fresh review item and re-linking', "New item_uid: {$healRes['review_item']['item_uid']}");
$trackedReviewItems[] = $healRes['review_item']['item_uid'];

// Edge case 2: Foreign-owned linked item (Security check)
$foreignItem = $reviewRepo->createItem($studentIso2, [
    'concept_title'    => 'Student Iso 2 Private Concept',
    'subject'          => 'Maths',
    'next_review_date' => '2026-10-25'
]);
$foreignItemUid = $foreignItem['item_uid'];
$trackedReviewItems[] = $foreignItemUid;

$foreignEntry = $autopsyRepo->saveMistakeEntry($studentIso1, [
    'score_id'          => $scoreIdIso,
    'question_ref'      => 'Q77',
    'subject'           => 'Maths',
    'outcome'           => 'incorrect',
    'primary_cause'     => 'Recall gap',
]);
$foreignEntryUid = $foreignEntry['entry_uid'];
$trackedAutopsyEntries[] = $foreignEntryUid;
$wpdb->update($tableAutopsyItems, ['review_item_uid' => $foreignItemUid], ['entry_uid' => $foreignEntryUid]);

$securityBlocked = false;
$secCode = 0;
try {
    $autopsyRepo->addToReviewQueue($foreignEntryUid, $studentIso1);
} catch (\Throwable $e) {
    $securityBlocked = true;
    $secCode = (int) $e->getCode();
}
assertTest($securityBlocked && $secCode === 403, 'Foreign-owned linked review item rejected with Security Violation (HTTP 403)', "Exception code: {$secCode}");

// Edge case 3: Normalized Request Identity (Removing custom date on retry)
$normItem = $reviewRepo->createItem($studentIso1, [
    'concept_title'    => 'Organic Chemistry - Aldol Condensation',
    'subject'          => 'Chemistry',
    'next_review_date' => '2026-10-20'
]);
$trackedReviewItems[] = $normItem['item_uid'];
$normSubId = 'sub_norm_' . wp_generate_uuid4();
$customDate1 = '2026-10-27';

// 1. Initial review with custom date
$normRes1 = $reviewRepo->recordReview($normSubId, $normItem['item_uid'], $studentIso1, 'recalled_independently', $customDate1);
assertTest($normRes1['success'] === true, "Review recorded with custom date {$customDate1}");

// 2. Retry with identical custom date (permitted idempotent duplicate)
$normRes2 = $reviewRepo->recordReview($normSubId, $normItem['item_uid'], $studentIso1, 'recalled_independently', $customDate1);
assertTest($normRes2['duplicate_submission'] === true, 'Identical retry with same custom date accepted as duplicate submission');

// 3. Retry with removed custom date (MUST be rejected with 409)
$normRemovedCaught = false;
$normRemovedCode = 0;
try {
    $reviewRepo->recordReview($normSubId, $normItem['item_uid'], $studentIso1, 'recalled_independently', null);
} catch (\Throwable $e) {
    $normRemovedCaught = true;
    $normRemovedCode = (int) $e->getCode();
}
assertTest($normRemovedCaught && $normRemovedCode === 409, 'Removing custom date on retry cannot bypass changed-payload detection (rejected with HTTP 409)', "Code: {$normRemovedCode}");

// 4. Retry with altered custom date (rejected with 409)
$normAlteredCaught = false;
$normAlteredCode = 0;
try {
    $reviewRepo->recordReview($normSubId, $normItem['item_uid'], $studentIso1, 'recalled_independently', '2026-10-29');
} catch (\Throwable $e) {
    $normAlteredCaught = true;
    $normAlteredCode = (int) $e->getCode();
}
assertTest($normAlteredCaught && $normAlteredCode === 409, 'Changing custom date on retry rejected with HTTP 409', "Code: {$normAlteredCode}");

// 5. Initial review WITHOUT custom date
$normSubId2 = 'sub_norm2_' . wp_generate_uuid4();
$normItem2 = $reviewRepo->createItem($studentIso1, [
    'concept_title'    => 'Physics - Gauss Law Applications',
    'subject'          => 'Physics',
    'next_review_date' => '2026-10-20'
]);
$trackedReviewItems[] = $normItem2['item_uid'];
$normRes3 = $reviewRepo->recordReview($normSubId2, $normItem2['item_uid'], $studentIso1, 'recalled_independently', null);
assertTest($normRes3['success'] === true, 'Review recorded without custom date (uses default)');

// 6. Adding custom date to previously default submission (MUST be rejected with 409)
$normAddCaught = false;
$normAddCode = 0;
try {
    $reviewRepo->recordReview($normSubId2, $normItem2['item_uid'], $studentIso1, 'recalled_independently', '2026-10-28');
} catch (\Throwable $e) {
    $normAddCaught = true;
    $normAddCode = (int) $e->getCode();
}
assertTest($normAddCaught && $normAddCode === 409, 'Adding custom date to previously default submission rejected with HTTP 409', "Code: {$normAddCode}");

// Final Invariant Check
echo PHP_EOL . "--- [SECTION: FINAL INVARIANT CHECK] ---" . PHP_EOL;
$row24Post = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertTest(
    $row24Post && (int) $row24Post->student_id === 95 && $row24Post->updated_at === '2026-10-16 13:44:05',
    'Invariant Post-Check: Student 95 row 24 intact',
    "Row 24 student_id: {$row24Post->student_id}, updated_at: {$row24Post->updated_at}"
);

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "CONCURRENCY & FAILURE TEST RESULTS: {$passCount} PASSED, {$failCount} FAILED" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit($failCount === 0 ? 0 : 1);
