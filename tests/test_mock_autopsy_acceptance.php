<?php
/**
 * Test Suite: REFOCUS Mock Autopsy V1 Acceptance Pass
 * Tests all requirements from prompt:
 * 1. Plugin bootstrap migration 7.3.0 check
 * 2. Durable duplicate protection across all dates, mistake retries, followup retries
 * 3. Metric scope: 5 separate outcomes, explicit accuracy, zero attempts = null,
 *    unknowns excluded from denominator, missing marking data excluded from marks,
 *    awarded marks above maximum rejected, duplicate question references rejected,
 *    descriptive student-reported wording (no causation claims)
 * 4. Stale planner publishing rejected with HTTP 409
 * 5. Student 95 invariant preserved
 */
require_once __DIR__ . '/../app/public/wp-load.php';

global $wpdb;

echo "====================================================================\n";
echo "   MOCK AUTOPSY V1: COMPREHENSIVE ACCEPTANCE VERIFICATION PASS\n";
echo "====================================================================\n\n";

$studentId = 96;
$repo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);
$plannerRepo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);

// ---------------------------------------------------------------------
// INVARIANT CHECK: Student 95 row 24
// ---------------------------------------------------------------------
$row24 = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assert($row24->student_id == 95, "Student 95 must remain row 24");
assert($row24->updated_at === '2026-10-16 13:44:05', "Row 24 updated_at must remain untouched (2026-10-16 13:44:05)");
echo "✓ [PASS] Invariant: Student 95 row 24 updated_at is intact ({$row24->updated_at})\n";

// ---------------------------------------------------------------------
// TEST 1: Plugin Bootstrap Migration 7.3.0 Check
// ---------------------------------------------------------------------
echo "\n--- TEST 1: Plugin Bootstrap Upgrade Hook ---\n";
$versionManager = new \CNM\Dashboard\Database\VersionManager();
$currentDbVersion = $versionManager->getCurrentVersion();
echo "Current DB Version in VersionManager: {$currentDbVersion}\n";
assert(version_compare($currentDbVersion, '7.3.0', '>='), "DB schema version must be at least 7.3.0");

// Verify cnm-dashboard.php uses 7.3.0 in plugins_loaded hook
$pluginFile = file_get_contents(__DIR__ . '/../app/public/wp-content/plugins/cnm-dashboard/cnm-dashboard.php');
assert(strpos($pluginFile, "needsUpgrade( '7.3.0' )") !== false, "cnm-dashboard.php must check needsUpgrade('7.3.0') on plugins_loaded");
echo "✓ [PASS] Bootstrap hook in cnm-dashboard.php targets 7.3.0 auto-upgrade\n";

// Verify tables exist
$tableAutopsies = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cnm_mock_autopsies'");
$tableItems = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cnm_mock_autopsy_items'");
$tableFollowups = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cnm_mock_autopsy_followups'");
assert(!empty($tableAutopsies) && !empty($tableItems) && !empty($tableFollowups), "All 3 Mock Autopsy tables must exist in DB");
echo "✓ [PASS] All 3 Mock Autopsy tables exist in database\n";

// ---------------------------------------------------------------------
// SETUP: Clean Student 96 Test Data (Preserve attempt #167)
// ---------------------------------------------------------------------
echo "\n--- SETUP: Preparing Student 96 Test Baseline ---\n";
$testScore = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d AND score_id = 167",
    $studentId
), ARRAY_A);
if (!$testScore) {
    // If not #167, find or seed test attempt #167
    $testScore = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d LIMIT 1",
        $studentId
    ), ARRAY_A);
}
assert(!empty($testScore), "Pre-existing test attempt for Student 96 must exist");
$scoreId = (int) $testScore['score_id'];
echo "Using Student 96 Test Attempt #{$scoreId} ('{$testScore['test_name_custom']}')\n";

// Clean any autopsy items and followups for this score
$wpdb->delete($wpdb->prefix . 'cnm_mock_autopsy_followups', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_mock_autopsy_items', ['student_id' => $studentId]);
$autopsy = $repo->getOrCreateAutopsy($scoreId, $studentId);

// ---------------------------------------------------------------------
// TEST 2: Metric Scope & Accuracy Calculations
// ---------------------------------------------------------------------
echo "\n--- TEST 2: Metric Scope & Explicit Accuracy Math ---\n";

// Case 2A: Zero Attempts (Only Unattempted & Unknown)
echo "Case 2A: Zero Attempts (1 unattempted, 1 unknown) -> Accuracy must be null (Unavailable)\n";
$itemU = $repo->saveMistakeEntry($studentId, [
    'score_id'           => $scoreId,
    'question_ref'       => 'Q101',
    'subject'            => 'Physics',
    'outcome'            => 'unattempted',
    'unattempted_reason' => 'skipped',
    'primary_cause'      => 'Time allocation',
    'has_marking_data'   => 1,
    'max_marks'          => 4.0,
    'awarded_marks'      => 0.0
]);
$itemK = $repo->saveMistakeEntry($studentId, [
    'score_id'           => $scoreId,
    'question_ref'       => 'Q102',
    'subject'            => 'Chemistry',
    'outcome'            => 'unknown',
    'primary_cause'      => 'Not sure',
    'has_marking_data'   => 0
]);

$detZero = $repo->getAutopsyDetail($scoreId, $studentId);
$metZero = $detZero['metrics'];
assert($metZero['reviewed_attempted'] === 0, "Reviewed attempted must be 0 when only unattempted & unknown");
assert($metZero['reviewed_accuracy'] === null, "Reviewed accuracy must be null when attempted is 0 (Unavailable, not 0%)");
assert($metZero['reviewed_unattempted'] === 1, "Reviewed unattempted must be 1");
assert($metZero['reviewed_unknown'] === 1, "Reviewed unknown must be 1");
echo "✓ [PASS] Zero attempted items gives reviewed_accuracy = null (UI renders 'Unavailable')\n";
echo "✓ [PASS] Unknown outcomes do NOT inflate the attempted denominator (attempted = 0)\n";

// Case 2B: Missing Marking Data Excluded from Score Arithmetic
assert($detZero['marks']['entries_without_marking'] === 1, "Entries without marking must be 1");
assert($detZero['marks']['entries_with_marking'] === 1, "Entries with marking must be 1");
assert((float)$detZero['marks']['total_marks_difference'] === 4.0, "Total difference only counts Q101 (4.0m)");
echo "✓ [PASS] Missing marking data safely excluded from marks arithmetic without fabrication\n";

// Case 2C: Add Correct, Incorrect, and Partial Credit (all 5 outcomes present)
echo "Case 2C: All 5 outcome categories represented with explicit accuracy math\n";
$itemC = $repo->saveMistakeEntry($studentId, [
    'score_id'           => $scoreId,
    'question_ref'       => 'Q103',
    'subject'            => 'Mathematics',
    'outcome'            => 'correct',
    'primary_cause'      => 'Other',
    'has_marking_data'   => 1,
    'max_marks'          => 4.0,
    'awarded_marks'      => 4.0
]);
$itemI = $repo->saveMistakeEntry($studentId, [
    'score_id'           => $scoreId,
    'question_ref'       => 'Q104',
    'subject'            => 'Physics',
    'outcome'            => 'incorrect',
    'primary_cause'      => 'Calculation or algebra',
    'has_marking_data'   => 1,
    'max_marks'          => 4.0,
    'awarded_marks'      => -1.0
]);
$itemP = $repo->saveMistakeEntry($studentId, [
    'score_id'           => $scoreId,
    'question_ref'       => 'Q105',
    'subject'            => 'Physics',
    'outcome'            => 'partially_correct',
    'primary_cause'      => 'Calculation or algebra',
    'has_marking_data'   => 1,
    'max_marks'          => 4.0,
    'awarded_marks'      => 2.0 // 2/4 = 0.5 credit
]);

$detAll = $repo->getAutopsyDetail($scoreId, $studentId);
$metAll = $detAll['metrics'];
// Outcomes:
// Correct: Q103 (1)
// Incorrect: Q104 (1)
// Partial: Q105 (1)
// Unattempted: Q101 (1)
// Unknown: Q102 (1)
assert($metAll['reviewed_correct'] === 1, "Correct count must be 1");
assert($metAll['reviewed_incorrect'] === 1, "Incorrect count must be 1");
assert($metAll['reviewed_partially_correct'] === 1, "Partial count must be 1");
assert($metAll['reviewed_unattempted'] === 1, "Unattempted count must be 1");
assert($metAll['reviewed_unknown'] === 1, "Unknown count must be 1");
assert($metAll['reviewed_attempted'] === 3, "Attempted must be 3 (Correct + Incorrect + Partial). Excludes Q101 & Q102");

// Fully correct rate = 1 correct / 3 attempted = 33.3%
// Credit earned on reviewed attempts = (4.0 - 1.0 + 2.0) / 12.0 = 5.0 / 12.0 = 41.7%
assert($metAll['fully_correct_rate'] === 33.3, "Fully correct rate must be 33.3% (1 / 3)");
assert($metAll['credit_earned_on_reviewed_attempts'] === 41.7, "Credit earned must be 41.7% (5.0 / 12.0m)");
echo "✓ [PASS] All 5 outcome categories reported separately: C=1, P=1, I=1, U=1, K=1\n";
echo "✓ [PASS] Explicit accuracy math: Fully correct rate = 33.3%, separate Credit earned = 41.7%\n";

// Case 2D: Validation - Awarded marks > max marks rejected
echo "Case 2D: Validation - Awarded marks above maximum\n";
$rejectedMax = false;
try {
    $repo->saveMistakeEntry($studentId, [
        'score_id'         => $scoreId,
        'question_ref'     => 'Q999',
        'subject'          => 'Physics',
        'outcome'          => 'correct',
        'has_marking_data' => 1,
        'max_marks'        => 4.0,
        'awarded_marks'    => 5.0 // Invalid: > max
    ]);
} catch (\InvalidArgumentException $e) {
    $rejectedMax = true;
    echo "✓ [PASS] Awarded marks > max marks rejected with InvalidArgumentException: '{$e->getMessage()}'\n";
}
assert($rejectedMax, "Must throw InvalidArgumentException when awarded marks exceed max marks");

// Case 2E: Validation - Duplicate question references rejected
echo "Case 2E: Validation - Duplicate question reference with different parameters rejected\n";
$rejectedDupRef = false;
try {
    $repo->saveMistakeEntry($studentId, [
        'score_id'         => $scoreId,
        'question_ref'     => 'Q103', // Already exists as Mathematics Correct
        'subject'          => 'Chemistry',
        'outcome'          => 'incorrect',
        'primary_cause'    => 'Recall gap'
    ]);
} catch (\InvalidArgumentException $e) {
    $rejectedDupRef = true;
    echo "✓ [PASS] Duplicate question reference Q103 rejected with InvalidArgumentException: '{$e->getMessage()}'\n";
}
assert($rejectedDupRef, "Must throw InvalidArgumentException on duplicate question reference with conflicting data");

// Case 2F: Retries - Identical mistake submission is idempotent (does not duplicate row)
echo "Case 2F: Retried mistake submission is idempotent\n";
$countBefore = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_mock_autopsy_items WHERE autopsy_uid = %s", $autopsy['autopsy_uid']));
$retriedItem = $repo->saveMistakeEntry($studentId, [
    'score_id'           => $scoreId,
    'question_ref'       => 'Q103',
    'subject'            => 'Mathematics',
    'outcome'            => 'correct',
    'primary_cause'      => 'Other',
    'has_marking_data'   => 1,
    'max_marks'          => 4.0,
    'awarded_marks'      => 4.0
]);
$countAfter = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_mock_autopsy_items WHERE autopsy_uid = %s", $autopsy['autopsy_uid']));
assert($countBefore === $countAfter, "Retry must not create duplicate mistake row");
assert($retriedItem['entry_uid'] === $itemC['entry_uid'], "Retry must return existing entry record");
echo "✓ [PASS] Identical mistake submission retry returned existing record without duplicating rows\n";

// Case 2G: Wording Check - No "conclusive patterns" or "primary factor" claims
echo "Case 2G: Wording Check for descriptive student-reported language\n";
// Add another mistake with Calculation to reach product rule (3 mistakes)
$itemI2 = $repo->saveMistakeEntry($studentId, [
    'score_id'           => $scoreId,
    'question_ref'       => 'Q106',
    'subject'            => 'Physics',
    'outcome'            => 'incorrect',
    'primary_cause'      => 'Calculation or algebra',
    'has_marking_data'   => 1,
    'max_marks'          => 4.0,
    'awarded_marks'      => -1.0
]);

$detObs = $repo->getAutopsyDetail($scoreId, $studentId);
$obsList = $detObs['observations']['items'];
assert(!empty($obsList), "Observations unlocked with 3 reviewed mistakes with causes");

$allObsText = json_encode($detObs['observations']);
assert(strpos(strtolower($allObsText), 'primary factor') === false, "Must not contain 'primary factor' wording");
assert(strpos(strtolower($allObsText), 'conclusive patterns') === false, "Must not contain 'conclusive patterns' wording");
assert(strpos($allObsText, 'reported as the primary cause') !== false, "Must use descriptive wording 'reported as the primary cause'");
echo "✓ [PASS] Observations use descriptive student-reported wording ('reported as the primary cause') without false causation claims\n";

// Case 2H: Reconciled Marks Fixture & Tied Primary Causes
echo "Case 2H: Reconciled Marks Arithmetic & Tied Primary Causes\n";
// Clean items to test exact fixture: Q14 (+4/-1, Concept gap), Q15 (+4/+2, Calculation or algebra), Q16 (+4/-1, Concept gap)
$wpdb->delete($wpdb->prefix . 'cnm_mock_autopsy_items', ['student_id' => $studentId]);
$f14 = $repo->saveMistakeEntry($studentId, [
    'score_id'         => $scoreId,
    'question_ref'     => 'Q14',
    'subject'          => 'Physics',
    'outcome'          => 'incorrect',
    'primary_cause'    => 'Concept gap',
    'has_marking_data' => 1,
    'max_marks'        => 4.0,
    'awarded_marks'    => -1.0
]);
$f15 = $repo->saveMistakeEntry($studentId, [
    'score_id'         => $scoreId,
    'question_ref'     => 'Q15',
    'subject'          => 'Mathematics',
    'outcome'          => 'partially_correct',
    'primary_cause'    => 'Calculation or algebra',
    'has_marking_data' => 1,
    'max_marks'        => 4.0,
    'awarded_marks'    => 2.0
]);
// Check tie when Q14 and Q15 are logged (1 Concept gap, 1 Calculation or algebra)
$detTied = $repo->getAutopsyDetail($scoreId, $studentId);
assert($detTied['metrics']['is_cause_tied'] === true, "Must detect tie between Concept gap and Calculation or algebra");
assert($detTied['metrics']['top_primary_cause_display'] === 'Tied: Concept gap, Calculation or algebra (1 each)', "Tied display must be 'Tied: Concept gap, Calculation or algebra (1 each)'");
echo "✓ [PASS] Tied primary causes explicitly formatted: '{$detTied['metrics']['top_primary_cause_display']}'\n";

// Now add Q16 to complete the 12-mark difference fixture
$f16 = $repo->saveMistakeEntry($studentId, [
    'score_id'         => $scoreId,
    'question_ref'     => 'Q16',
    'subject'          => 'Chemistry',
    'outcome'          => 'incorrect',
    'primary_cause'    => 'Recall gap',
    'has_marking_data' => 1,
    'max_marks'        => 4.0,
    'awarded_marks'    => -1.0
]);
$detFixture = $repo->getAutopsyDetail($scoreId, $studentId);
$mFix = $detFixture['metrics'];
$mkFix = $detFixture['marks'];

// Accuracy: 0 correct + 1 partial + 2 incorrect => fully correct rate = 0/3 = 0.0%
assert($mFix['reviewed_correct'] === 0, "Reviewed correct must be 0");
assert($mFix['reviewed_partially_correct'] === 1, "Reviewed partial must be 1");
assert($mFix['reviewed_incorrect'] === 2, "Reviewed incorrect must be 2");
assert($mFix['reviewed_attempted'] === 3, "Reviewed attempted must be 3");
assert($mFix['fully_correct_rate'] === 0.0, "Fully correct rate must be 0.0% (0 / 3)");
assert($mFix['credit_earned_on_reviewed_attempts'] === 0.0, "Credit earned must be 0.0% ((-1 + 2 - 1) / 12 = 0 / 12)");

// Marks arithmetic:
// Q14: max 4, awarded -1 => 4 unearned + 1 penalty = 5 diff
// Q15: max 4, awarded 2 => 2 unearned + 0 penalty = 2 diff
// Q16: max 4, awarded -1 => 4 unearned + 1 penalty = 5 diff
// Totals: 10 unearned + 2 penalty = 12 difference
assert((float)$mkFix['total_unearned_marks'] === 10.0, "Total unearned must be 10.0 (4 + 2 + 4)");
assert((float)$mkFix['total_penalty_marks'] === 2.0, "Total penalty must be 2.0 (1 + 0 + 1)");
assert((float)$mkFix['total_marks_difference'] === 12.0, "Difference from full credit must be positive 12.0 (10 unearned + 2 penalty)");
echo "✓ [PASS] Reconciled Marks Fixture: 0/3 fully correct (0%), Credit earned = 0.0%, Difference from full credit = 12 Marks (10 unearned + 2 penalty)\n";

// Keep itemI pointing to f14 for subsequent planner task tests
$itemI = $f14;

// ---------------------------------------------------------------------
// TEST 3: Durable Duplicate Protection Across Full Planner & Followup Retries
// ---------------------------------------------------------------------
echo "\n--- TEST 3: Durable Duplicate Protection Across Full Planner ---\n";

$targetDateA = '2026-10-20';
$targetDateB = '2026-10-22';

// Clean student 96 planner blocks for these test dates
$pState = $plannerRepo->getCurrentState($studentId, 'power_planner', 'default');
$pData = ($pState && isset($pState->data_decoded) && is_array($pState->data_decoded)) ? $pState->data_decoded : ['planner' => [], 'revision' => 0];
unset($pData['planner'][$targetDateA]);
unset($pData['planner'][$targetDateB]);
$plannerRepo->saveState($studentId, 'power_planner', 'default', $pData, 'active', 0.0, ['expected_revision' => (int)($pData['revision'] ?? 0)]);

// 3A: Schedule task on Date A
$schedRes1 = $repo->schedulePlannerTask($itemI['entry_uid'], $studentId, $targetDateA, 'Morning', 45, 'Drill for Q104');
assert(!empty($schedRes1['success']), "First schedule request on Date A must succeed");
$taskId = $schedRes1['task']['id'];
echo "✓ [PASS] Scheduled corrective task {$taskId} on Date A ({$targetDateA})\n";

// 3B: Move the task to Date B in the Planner
$pState = $plannerRepo->getCurrentState($studentId, 'power_planner', 'default');
$pData = $pState->data_decoded;
$taskBlock = null;
foreach ($pData['planner'][$targetDateA]['blocks'] as $idx => $b) {
    if ($b['id'] === $taskId) {
        $taskBlock = $b;
        unset($pData['planner'][$targetDateA]['blocks'][$idx]);
        $pData['planner'][$targetDateA]['blocks'] = array_values($pData['planner'][$targetDateA]['blocks']);
        break;
    }
}
assert($taskBlock !== null, "Task block must be found on Date A");

if (!isset($pData['planner'][$targetDateB])) {
    $pData['planner'][$targetDateB] = ['day' => 'Thursday', 'blocks' => []];
}
$taskBlock['day'] = 'Thursday';
$pData['planner'][$targetDateB]['blocks'][] = $taskBlock;
$curRev = (int)($pData['revision'] ?? 0);
$pData['revision'] = $curRev + 1;

$plannerRepo->saveState($studentId, 'power_planner', 'default', $pData, 'active', 0.0, ['expected_revision' => $curRev]);
echo "✓ [PASS] Moved task {$taskId} from {$targetDateA} to {$targetDateB} in Planner\n";

// 3C: Retry the original publish request on Date A
// Old code only checked $targetDateA and would have created a duplicate!
// Our durable cross-date check must detect it on Date B and reject with 409!
$schedRes2 = $repo->schedulePlannerTask($itemI['entry_uid'], $studentId, $targetDateA, 'Morning', 45, 'Retry publish for Q104');
assert(empty($schedRes2['success']), "Retry publish on Date A must fail");
assert($schedRes2['code'] === 409, "Must return HTTP 409 duplicate warning");
assert(!empty($schedRes2['duplicate']), "Duplicate flag must be true");
assert($schedRes2['date'] === $targetDateB, "Must detect existing task on Date B ({$targetDateB})");
echo "✓ [PASS] Cross-date duplicate protection detected task on {$targetDateB} and rejected retry on {$targetDateA} with HTTP 409\n";

// 3D: Followup Retries Idempotence
echo "Case 3D: Followup practice submission retry idempotence\n";
$fol1 = $repo->saveFollowup($studentId, [
    'entry_uid'             => $itemI['entry_uid'],
    'practice_date'         => '2026-10-21',
    'topic'                 => 'Physics - Calculation',
    'is_repeat_of_original' => 1,
    'questions_attempted'   => 5,
    'questions_correct'     => 4,
    'notes'                 => 'Initial re-solve practice'
]);
assert(!empty($fol1['followup_uid']), "First followup save must succeed with UID");

$countFolBefore = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_mock_autopsy_followups WHERE entry_uid = %s", $itemI['entry_uid']));

// Retry identical followup
$fol2 = $repo->saveFollowup($studentId, [
    'entry_uid'             => $itemI['entry_uid'],
    'practice_date'         => '2026-10-21',
    'topic'                 => 'Physics - Calculation',
    'is_repeat_of_original' => 1,
    'questions_attempted'   => 5,
    'questions_correct'     => 4,
    'notes'                 => 'Initial re-solve practice'
]);
$countFolAfter = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_mock_autopsy_followups WHERE entry_uid = %s", $itemI['entry_uid']));

assert($countFolBefore === $countFolAfter, "Retry must not create duplicate follow-up row");
assert($fol2['followup_uid'] === $fol1['followup_uid'], "Retry must return existing followup record");
echo "✓ [PASS] Retried followup practice returned existing record without duplicating rows\n";

// ---------------------------------------------------------------------
// TEST 4: Stale Planner Write Conflict Protection
// ---------------------------------------------------------------------
echo "\n--- TEST 4: Stale Planner Write Conflict Protection ---\n";
$pState = $plannerRepo->getCurrentState($studentId, 'power_planner', 'default');
$realRev = (int) ($pState->revision ?? 0);
$staleRev = max(0, $realRev - 1);

$conflictCaught = false;
try {
    $plannerRepo->saveState(
        $studentId,
        'power_planner',
        'default',
        ['planner' => [], 'revision' => $staleRev],
        'active',
        0.0,
        ['expected_revision' => $staleRev] // Stale expected revision
    );
} catch (\CNM\Dashboard\App\Exceptions\StateConflictException $e) {
    $conflictCaught = true;
    echo "✓ [PASS] Stale planner save rejected with StateConflictException (HTTP 409): '{$e->getMessage()}'\n";
} catch (\Exception $e) {
    if (strpos($e->getMessage(), 'Conflict') !== false || $e->getCode() === 409) {
        $conflictCaught = true;
        echo "✓ [PASS] Stale planner save rejected with conflict (HTTP 409): '{$e->getMessage()}'\n";
    }
}
assert($conflictCaught, "Stale revision write must be rejected with 409 conflict");

// ---------------------------------------------------------------------
// CLEANUP & BASELINE RESTORATION
// ---------------------------------------------------------------------
echo "\n--- TEST 5: Baseline Restoration (Student 96) ---\n";
// Clean test-created tasks from planner
$pState = $plannerRepo->getCurrentState($studentId, 'power_planner', 'default');
$pData = $pState->data_decoded;
unset($pData['planner'][$targetDateA]);
unset($pData['planner'][$targetDateB]);
$curRev = (int)($pData['revision'] ?? 0);
$pData['revision'] = $curRev + 1;
$plannerRepo->saveState($studentId, 'power_planner', 'default', $pData, 'active', 0.0, ['expected_revision' => $curRev]);

// Clean test autopsy items & followups created during this test
$wpdb->delete($wpdb->prefix . 'cnm_mock_autopsy_followups', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_mock_autopsy_items', ['student_id' => $studentId]);

// Verify Attempt #167 is preserved intact
$check167 = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = %d AND student_id = %d", $scoreId, $studentId), ARRAY_A);
assert(!empty($check167), "Pre-existing test attempt #167 must remain intact");
echo "✓ [PASS] Test attempt #{$scoreId} preserved intact with score {$check167['score_obtained']}/{$check167['max_marks']}\n";

// Verify Student 95 row 24 is still untouched
$finalRow24 = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assert($finalRow24->student_id == 95 && $finalRow24->updated_at === '2026-10-16 13:44:05', "Student 95 row 24 must remain untouched");
echo "✓ [PASS] Final Invariant Check: Student 95 row 24 updated_at = 2026-10-16 13:44:05\n";

echo "\n====================================================================\n";
echo "   ALL COMPREHENSIVE ACCEPTANCE PASS TESTS PASSED SUCCESSFULLY!\n";
echo "====================================================================\n";
