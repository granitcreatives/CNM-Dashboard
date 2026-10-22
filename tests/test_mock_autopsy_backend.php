<?php
/**
 * Test Suite: REFOCUS Mock Autopsy V1 Backend Verification
 */
require_once __DIR__ . '/../app/public/wp-load.php';

global $wpdb;

echo "========================================================\n";
echo "   REFOCUS MOCK AUTOPSY V1 BACKEND TEST SUITE\n";
echo "========================================================\n\n";

$studentId = 96;
$repo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);

// Verify Invariant: Student 95 row 24
$row24 = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
echo "[INVARIANT] Student 95 row 24: id={$row24->id}, student_id={$row24->student_id}, updated_at={$row24->updated_at}\n";
assert($row24->student_id == 95, "Student 95 must remain row 24");
assert($row24->updated_at === '2026-10-16 13:44:05', "Row 24 updated_at must remain untouched");

// 1. Seed or retrieve a test attempt for student 96 in wp_cnm_test_scores
$existingScore = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d AND test_name_custom = %s",
    $studentId,
    'JEE Advanced Grand Mock 01'
), ARRAY_A);

if ($existingScore) {
    $scoreId = (int) $existingScore['score_id'];
    echo "[TEST SETUP] Found existing test attempt #{$scoreId} for Student 96\n";
} else {
    $today = current_time('Y-m-d');
    $wpdb->insert($wpdb->prefix . 'cnm_test_scores', [
        'student_id'         => $studentId,
        'test_id'            => 101,
        'test_name_custom'   => 'JEE Advanced Grand Mock 01',
        'attempt_date'       => $today,
        'score_obtained'     => 175.00,
        'max_marks'          => 300.00,
        'score_percentage'   => 58.33,
        'test_type'          => 'Mock Test',
        'test_scope'         => 'full_syllabus',
        'correct_count'      => 45,
        'incorrect_count'    => 15,
        'unattempted_count'  => 15,
        'time_taken_seconds' => 10800,
        'submitted_at'       => current_time('mysql'),
        'physics_marks'      => 60.00,
        'chemistry_marks'    => 65.00,
        'math_bio_marks'     => 50.00,
        'test_source'        => 'Custom',
        'is_manual'          => 1
    ]);
    $scoreId = (int) $wpdb->insert_id;
    echo "[TEST SETUP] Created test attempt #{$scoreId} for Student 96\n";
}

// Clean any previous autopsy items for this score to have a clean test run
$wpdb->delete($wpdb->prefix . 'cnm_mock_autopsy_followups', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_mock_autopsy_items', ['score_id' => $scoreId, 'student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_mock_autopsies', ['score_id' => $scoreId, 'student_id' => $studentId]);

// 2. Test getStudentTests
$tests = $repo->getStudentTests($studentId);
assert(count($tests) >= 1, "Must find at least 1 test for Student 96");
echo "✓ [PASS] getStudentTests returned " . count($tests) . " test(s) for Student 96\n";

// 3. Test getOrCreateAutopsy
$autopsy = $repo->getOrCreateAutopsy($scoreId, $studentId);
assert(!empty($autopsy['autopsy_uid']), "Autopsy record must have UID");
echo "✓ [PASS] getOrCreateAutopsy created autopsy UID: {$autopsy['autopsy_uid']}\n";

// 4. Test Marks Math Invariants (+4 / -1 = 5 Marks Difference: 4 unearned + 1 penalty)
// Entry 1: Incorrect, +4 / -1
$e1 = $repo->saveMistakeEntry($studentId, [
    'score_id'           => $scoreId,
    'question_ref'       => 'Q3',
    'subject'            => 'Physics',
    'chapter_link'       => '02 Units & Measurements',
    'question_type'      => 'MCQ Single',
    'outcome'            => 'incorrect',
    'primary_cause'      => 'Calculation or algebra',
    'what_happened'      => 'Made sign error in dimensional exponents.',
    'corrective_action'  => 'Write each dimension step-by-step.',
    'has_marking_data'   => 1,
    'max_marks'          => 4.00,
    'awarded_marks'      => -1.00
]);

assert((float)$e1['marks_difference'] === 5.0, "Diff must be exactly 5.0");
assert((float)$e1['marks_unearned'] === 4.0, "Unearned must be 4.0");
assert((float)$e1['marks_penalty'] === 1.0, "Penalty must be 1.0");
echo "✓ [PASS] Entry 1: +4 / -1 question gives exactly 5.0 marks difference (4.0 unearned + 1.0 penalty, zero double counting)\n";

// Entry 2: Partial credit, +4 / +1
$e2 = $repo->saveMistakeEntry($studentId, [
    'score_id'           => $scoreId,
    'question_ref'       => 'Q7',
    'subject'            => 'Physics',
    'chapter_link'       => '03 Motion in a Straight Line',
    'question_type'      => 'MCQ Multi',
    'outcome'            => 'partially_correct',
    'primary_cause'      => 'Calculation or algebra',
    'what_happened'      => 'Selected 1 correct option but missed second option due to hasty algebra.',
    'corrective_action'  => 'Evaluate all 4 options independently in multi-correct.',
    'has_marking_data'   => 1,
    'max_marks'          => 4.00,
    'awarded_marks'      => 1.00
]);

assert((float)$e2['marks_difference'] === 3.0, "Partial credit diff must be 3.0 (4 - 1)");
assert((float)$e2['marks_unearned'] === 3.0, "Partial credit unearned must be 3.0");
assert((float)$e2['marks_penalty'] === 0.0, "Partial credit penalty must be 0.0");
echo "✓ [PASS] Entry 2: Partial credit (+4 / +1) gives 3.0 difference (3.0 unearned + 0.0 penalty)\n";

// Entry 3: Unattempted, Skipped, +4 / 0
$e3 = $repo->saveMistakeEntry($studentId, [
    'score_id'           => $scoreId,
    'question_ref'       => 'Q14',
    'subject'            => 'Chemistry',
    'chapter_link'       => '04 Chemical Kinetics',
    'question_type'      => 'Numerical',
    'outcome'            => 'unattempted',
    'unattempted_reason' => 'skipped',
    'primary_cause'      => 'Recall gap',
    'what_happened'      => 'Did not recall Arrhenius 2-temperature formula.',
    'corrective_action'  => 'Memorize Arrhenius logarithmic form and practice 5 kinetics PYQs.',
    'has_marking_data'   => 1,
    'max_marks'          => 4.00,
    'awarded_marks'      => 0.00
]);

assert((float)$e3['marks_difference'] === 4.0, "Unattempted diff must be 4.0 (4 - 0)");
assert((float)$e3['marks_unearned'] === 4.0, "Unattempted unearned must be 4.0");
assert((float)$e3['marks_penalty'] === 0.0, "Unattempted penalty must be 0.0");
echo "✓ [PASS] Entry 3: Unattempted (+4 / 0) gives 4.0 difference (4.0 unearned + 0.0 penalty)\n";

// Entry 4: Incorrect, Concept gap, Physics
$e4 = $repo->saveMistakeEntry($studentId, [
    'score_id'           => $scoreId,
    'question_ref'       => 'Q21',
    'subject'            => 'Physics',
    'chapter_link'       => '06 Work Energy Power',
    'question_type'      => 'MCQ Single',
    'outcome'            => 'incorrect',
    'primary_cause'      => 'Calculation or algebra',
    'what_happened'      => 'Multiplied by g twice in potential energy integration.',
    'corrective_action'  => 'Perform unit consistency check before selecting answer.',
    'has_marking_data'   => 1,
    'max_marks'          => 4.00,
    'awarded_marks'      => -1.00
]);

// 5. Test Product Rule & Deterministic Observations (min 3 reviewed mistakes)
$detail = $repo->getAutopsyDetail($scoreId, $studentId);
$obs = $detail['observations'];
assert(!$obs['is_sample_sparse'], "With 4 mistakes, sample must NOT be sparse");
assert(count($obs['items']) >= 2, "Must generate at least 2 deterministic observations");
echo "✓ [PASS] Product Rule: Sample >= 3 unlocked " . count($obs['items']) . " deterministic observations:\n";
foreach ($obs['items'] as $item) {
    echo "    - [{$item['category']}] {$item['title']} (Scope: {$item['scope']})\n";
}

// 6. Test Primary Cause & Subject Marks Reconciliation
$marks = $detail['marks'];
$totalDiff = $marks['total_marks_difference'];
$expectedDiff = 5.0 + 3.0 + 4.0 + 5.0; // 17.0
assert((float)$totalDiff === (float)$expectedDiff, "Total diff must match sum of individual diffs");

// Sum of causes must match total difference exactly (1 primary cause per question)
$causeSumDiff = 0.0;
foreach ($marks['cause_breakdown'] as $c) {
    $causeSumDiff += $c['marks_difference'];
}
assert((float)$causeSumDiff === (float)$totalDiff, "Cause breakdown sums must reconcile to total marks difference");
echo "✓ [PASS] Marks Accounting: Total difference {$totalDiff} matches cause distribution sum {$causeSumDiff} perfectly (zero reconciliation error)\n";

// 7. Test Accuracy Calculation Scoped to Attempted Questions
$met = $detail['metrics'];
// Reviewed: Q3 (incorrect, attempted), Q7 (partially_correct, attempted), Q14 (unattempted), Q21 (incorrect, attempted)
// Attempted = 3 (Q3 incorrect, Q7 partial, Q21 incorrect), Q14 unattempted excluded
// Fully correct rate = 0 / 3 = 0.0%
assert($met['reviewed_attempted'] === 3, "Reviewed attempted must be 3");
assert($met['reviewed_correct'] === 0, "Reviewed fully correct must be 0");
assert($met['fully_correct_rate'] === 0.0, "Fully correct rate must be 0.0% (0 / 3)");
assert($met['credit_earned_on_reviewed_attempts'] === -8.3, "Credit earned on reviewed attempts must be -8.3% (-1.0 / 12.0m)");
echo "✓ [PASS] Accuracy Semantics: Fully correct rate = 0.0% (0/3), separate Credit earned = -8.3% on marked attempts (negative marking accounted)\n";

// 8. Test Reconciliation Conflict Warning
// Saved paper has 15 incorrect. If we test whether reviewed incorrect > 15 triggers warning:
$reconcil = $detail['reconciliation'];
assert(!$reconcil['has_conflict'], "3 incorrect <= 15 saved incorrect, so has_conflict must be false");
echo "✓ [PASS] Reconciliation: Normal partial review has zero conflicts\n";

// 9. Test Scheduling Corrective Task into Weekly Power Planner
$tomorrow = (new DateTimeImmutable('tomorrow', $repo->getTimezone()))->format('Y-m-d');
$schedRes = $repo->schedulePlannerTask(
    $e1['entry_uid'],
    $studentId,
    $tomorrow,
    'Morning',
    45,
    'Mock Autopsy Corrective Task: Q3 Units & Measurements dimensional algebra'
);
assert($schedRes['success'] === true, "Task must be scheduled successfully");
assert(!empty($schedRes['task']['id']), "Task must have unique ID");
assert(!empty($schedRes['task']['autopsy_entry_uid']), "Task must have autopsy_entry_uid provenance");
echo "✓ [PASS] schedulePlannerTask: Task {$schedRes['task']['id']} scheduled in Weekly Power Planner with revision {$schedRes['revision']}\n";

// Test Duplicate Prevention on same date
$dupRes = $repo->schedulePlannerTask(
    $e1['entry_uid'],
    $studentId,
    $tomorrow,
    'Morning',
    45
);
assert($dupRes['success'] === false, "Duplicate task on same date must be rejected");
assert(!empty($dupRes['duplicate']), "Duplicate flag must be set");
echo "✓ [PASS] Duplicate Protection: Second attempt on {$tomorrow} rejected safely with 409 duplicate warning\n";

// 10. Test 1-Click Add to Review Queue
$rqRes = $repo->addToReviewQueue($e3['entry_uid'], $studentId);
assert($rqRes['success'] === true, "Review Queue addition must succeed");
assert(!empty($rqRes['review_item']['item_uid']), "Review item must be created with UID");
echo "✓ [PASS] addToReviewQueue: Q14 added to Review Queue as item {$rqRes['review_item']['item_uid']}\n";

// 11. Test Follow-Up Practice Logging
$folRes = $repo->saveFollowup($studentId, [
    'entry_uid'             => $e1['entry_uid'],
    'practice_date'         => $tomorrow,
    'topic'                 => '02 Units & Measurements Dimensional Analysis',
    'is_repeat_of_original' => 1,
    'questions_attempted'   => 5,
    'questions_correct'     => 4,
    'notes'                 => 'Re-solved original Q3 cleanly plus 4 new dimensional analysis PYQs.'
]);
assert(!empty($folRes['followup_uid']), "Followup must be logged with UID");
assert($folRes['questions_correct'] === 4, "Correct count must be 4");
echo "✓ [PASS] saveFollowup: Logged followup practice UID {$folRes['followup_uid']} (4/5 correct)\n";

// 12. Test Cross-Student Security & Ownership Authorization
$unauthorizedExceptionThrown = false;
try {
    // Student 95 tries to modify Student 96's autopsy entry
    $repo->saveMistakeEntry(95, [
        'score_id'     => $scoreId, // belongs to 96
        'question_ref' => 'HACK',
        'subject'      => 'Physics'
    ]);
} catch (\Throwable $e) {
    if ($e->getCode() === 403 || strpos($e->getMessage(), 'Unauthorized') !== false) {
        $unauthorizedExceptionThrown = true;
    }
}
assert($unauthorizedExceptionThrown, "Cross-student access to test score must be rejected with 403");
echo "✓ [PASS] Security: Student 95 blocked from accessing Student 96 test attempt (HTTP 403)\n";

// Verify Student 95 Invariant is STILL untouched
$row24After = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assert($row24After->updated_at === '2026-10-16 13:44:05', "Row 24 updated_at must remain completely untouched");
echo "✓ [PASS] Invariant: Student 95 row 24 updated_at is intact ({$row24After->updated_at})\n";

echo "\n========================================================\n";
echo "   ALL 12 BACKEND UNIT & INTEGRATION TESTS PASSED!\n";
echo "========================================================\n";
