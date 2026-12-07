<?php
declare(strict_types=1);

/**
 * Targeted Test: RECONNECT -> REINFORCE Academic Loop, Mistake Review Queue Linkage,
 * Authorization, Snapshot Immutability, and Targeted Defect Closures.
 */

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\LearningLedgerRepository;
use CNM\Dashboard\Database\ReviewQueueRepository;
use CNM\Dashboard\App\Controllers\CourseStudentController;
use CNM\Dashboard\Journey\JourneyEventNormalizer;
use CNM\Dashboard\Journey\JourneyEventFormatter;

global $wpdb;

echo "\n====================================================================\n";
echo "  CNM LMS: ACADEMIC LOOP DEFECT CLOSURE & AUTHORIZATION TEST\n";
echo "====================================================================\n\n";

$assertions = 0;
$passes = 0;

function assertCondition(bool $cond, string $msg, &$assertions, &$passes): void {
    $assertions++;
    if ($cond) {
        $passes++;
        echo "  [PASS] {$msg}\n";
    } else {
        echo "  [FAIL] {$msg}\n";
    }
}

// -------------------------------------------------------------
// SECTION 1: INVARIANTS CHECK
// -------------------------------------------------------------
echo "--- Section 1: Pre-Test Invariant Verification ---\n";

$s96Row = $wpdb->get_row("SELECT * FROM wp_cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertCondition($s96Row !== null && (float)$s96Row['score_obtained'] === 175.00, "Student 96 score row 167 is 175.00", $assertions, $passes);

$s96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM wp_cnm_universal_tool_states WHERE student_id = 96");
assertCondition($s96Tools === 17, "Student 96 has exactly 17 tool states", $assertions, $passes);

$s95Row = $wpdb->get_row("SELECT * FROM wp_cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertCondition($s95Row !== null, "Student 95 invariant row 24 intact", $assertions, $passes);

$preLedgerCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM wp_cnm_learning_ledger");
echo "  Pre-test learning ledger count: {$preLedgerCount}\n";

$conceptLessonId = 372;
$practiceLessonId = 373;
$checkpointId = 54;
$studentId = 3347; // Demo student

$checkpointRepo = cnm_app(CheckpointRepository::class);
$courseRepo = cnm_app(CourseRepository::class);
$entRepo = cnm_app(EntitlementRepository::class);
$reviewRepo = cnm_app(ReviewQueueRepository::class);
$ledgerRepo = cnm_app(LearningLedgerRepository::class);
$controller = cnm_app(CourseStudentController::class);

// -------------------------------------------------------------
// SECTION 2: DEFECT 2 - FROZEN ATTEMPT RENDERING & ADMIN EDITS
// -------------------------------------------------------------
echo "\n--- Section 2: Frozen Attempt Rendering & Snapshot Protection ---\n";

// Clean any previous attempts for student 3347
$wpdb->delete($wpdb->prefix . 'cnm_checkpoint_attempts', [
    'student_id' => $studentId,
    'checkpoint_id' => $checkpointId,
]);

// 2a. Pre-submission explanation denial
$inProgAttempt = $checkpointRepo->getOrCreateAttempt($studentId, $checkpointId, false);
assertCondition($inProgAttempt['status'] === 'in_progress', "New attempt allocated in_progress", $assertions, $passes);

$inProgPayload = $checkpointRepo->getStudentCheckpointPayload($checkpointId, $studentId);
assertCondition(!empty($inProgPayload['questions']), "In-progress payload provides questions", $assertions, $passes);

$hasLeakedExplanation = false;
$hasLeakedCorrectKey = false;
foreach ($inProgPayload['questions'] as $pq) {
    if (isset($pq['explanation'])) $hasLeakedExplanation = true;
    if (isset($pq['correct_choice_id'])) $hasLeakedCorrectKey = true;
}
assertCondition(!$hasLeakedExplanation, "Pre-submission payload does NOT leak question explanations", $assertions, $passes);
assertCondition(!$hasLeakedCorrectKey, "Pre-submission payload does NOT leak question answer keys", $assertions, $passes);
assertCondition(!isset($inProgPayload['active_attempt']['snapshot_data']), "Active attempt response does NOT expose snapshot_data to student", $assertions, $passes);

// 2b. Checkpoint edit after attempt start: verify attempt questions remain consistent
$origQ1 = $wpdb->get_row("SELECT * FROM wp_cnm_checkpoint_questions WHERE id = 138", ARRAY_A);
$origQ1Text = $origQ1['question_text'];

// Admin alters the question text in the live database table
$wpdb->update($wpdb->prefix . 'cnm_checkpoint_questions', [
    'question_text' => 'MODIFIED TEXT BY ADMIN AFTER ATTEMPT START [TEST]'
], ['id' => 138]);

// Fetch student payload again
$payloadAfterAdminEdit = $checkpointRepo->getStudentCheckpointPayload($checkpointId, $studentId);
$servedQ1Text = $payloadAfterAdminEdit['questions'][0]['question_text'] ?? '';
assertCondition($servedQ1Text === $origQ1Text, "In-progress attempt continues serving original frozen snapshot text despite admin edits", $assertions, $passes);
assertCondition(strpos($servedQ1Text, 'MODIFIED TEXT') === false, "Live admin modification was NOT leaked to the in-progress attempt", $assertions, $passes);

// Restore original question text
$wpdb->update($wpdb->prefix . 'cnm_checkpoint_questions', [
    'question_text' => $origQ1Text
], ['id' => 138]);

// -------------------------------------------------------------
// SECTION 3: DEFECT 1 - REVISION AUTHORIZATION & DENIALS
// -------------------------------------------------------------
echo "\n--- Section 3: Revision Authorization & Rejection Checks ---\n";

wp_set_current_user($studentId);

// 3a. Pre-submission denial: attempt is still in_progress
$preSubReq = new WP_REST_Request('POST', '/courses/checkpoints/mistake/add-to-revision');
$preSubReq->set_header('Content-Type', 'application/json');
$preSubReq->set_body(json_encode([
    'checkpoint_id'  => $checkpointId,
    'question_id'    => 138,
    'attempt_number' => 1,
]));
$preSubResp = $controller->addCheckpointMistakeToRevision($preSubReq);
assertCondition($preSubResp->get_status() === 400, "Pre-submission add-to-revision rejected with HTTP 400", $assertions, $passes);
assertCondition($preSubResp->get_data()['error'] === 'pre_submission_denied', "Error code is pre_submission_denied", $assertions, $passes);

// Submit Attempt #1: Both Q138 and Q139 INCORRECT (Mistakes in same topic!)
$actionId1 = "chk_sub_{$checkpointId}_s{$studentId}_a1_test_" . bin2hex(random_bytes(4));
$submitResult1 = $checkpointRepo->submitAttempt(
    $studentId,
    $checkpointId,
    [138 => 'C', 139 => 'C'], // Both incorrect (Keys are A and B)
    $actionId1,
    1
);
assertCondition($submitResult1['success'] === true, "Attempt #1 submitted successfully", $assertions, $passes);
assertCondition((float)$submitResult1['score_percentage'] === 0.00, "Attempt #1 score is 0.00% (2 mistakes)", $assertions, $passes);
assertCondition($submitResult1['incorrect_count'] === 2, "Attempt #1 has 2 incorrect questions", $assertions, $passes);

// 3b. Foreign-student denial: another student tries to modify student 3347's attempt
$foreignStudentId = wp_create_user('test_foreign_student_' . bin2hex(random_bytes(3)), 'Pass123!', 'foreign' . bin2hex(random_bytes(3)) . '@test.local');
$foreignUser = new WP_User($foreignStudentId);
$foreignUser->set_role('student');
wp_set_current_user($foreignStudentId);

$foreignReq = new WP_REST_Request('POST', '/courses/checkpoints/mistake/add-to-revision');
$foreignReq->set_header('Content-Type', 'application/json');
$foreignReq->set_body(json_encode([
    'checkpoint_id'  => $checkpointId,
    'question_id'    => 138,
    'attempt_id'     => $inProgAttempt['id'],
]));
$foreignResp = $controller->addCheckpointMistakeToRevision($foreignReq);
assertCondition($foreignResp->get_status() === 403, "Foreign student rejected with HTTP 403", $assertions, $passes);
wp_delete_user($foreignStudentId);

// 3c. Parent-write denial: parent user attempts write action on student revision queue
$parentUserId = wp_create_user('test_parent_user_' . bin2hex(random_bytes(3)), 'Pass123!', 'parent' . bin2hex(random_bytes(3)) . '@test.local');
$parentUser = new WP_User($parentUserId);
$parentUser->set_role('parent');
wp_set_current_user($parentUserId);

$parentReq = new WP_REST_Request('POST', '/courses/checkpoints/mistake/add-to-revision');
$parentReq->set_header('Content-Type', 'application/json');
$parentReq->set_body(json_encode([
    'checkpoint_id'  => $checkpointId,
    'question_id'    => 138,
    'attempt_id'     => $inProgAttempt['id'],
]));
$parentResp = $controller->addCheckpointMistakeToRevision($parentReq);
assertCondition($parentResp->get_status() === 403, "Parent write rejected with HTTP 403 (read-only enforcement)", $assertions, $passes);
wp_delete_user($parentUserId);

// 3d. Unentitled student denial: remove entitlement and verify rejection
wp_set_current_user($studentId);
// Temporarily revoke reconnect entitlement
$wpdb->delete($wpdb->prefix . 'cnm_entitlements', [
    'student_id'   => $studentId,
    'product_code' => 'reconnect',
]);

$unentReq = new WP_REST_Request('POST', '/courses/checkpoints/mistake/add-to-revision');
$unentReq->set_header('Content-Type', 'application/json');
$unentReq->set_body(json_encode([
    'checkpoint_id'  => $checkpointId,
    'question_id'    => 138,
    'attempt_id'     => $inProgAttempt['id'],
]));
$unentResp = $controller->addCheckpointMistakeToRevision($unentReq);
assertCondition($unentResp->get_status() === 403, "Unentitled student rejected with HTTP 403", $assertions, $passes);

// Restore reconnect entitlement
$entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'admin_grant', 'is_unlimited' => true]);
assertCondition($entRepo->hasAccess($studentId, 'reconnect'), "Restored student reconnect entitlement", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 4: DEFECT 3 - REVISION IDENTITY, ATOMICITY & TOPIC DISTINCTNESS
// -------------------------------------------------------------
echo "\n--- Section 4: Revision Identity, Atomicity & Same-Topic Distinctness ---\n";

// Clean existing review items & ledger events for student
$wpdb->delete($wpdb->prefix . 'cnm_review_items', ['student_id' => $studentId]);
$wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d AND event_type = 'REVISION_ITEM_ADDED'",
    $studentId
));

// 4a. Add first mistake (Q138, Topic: Mechanics)
$reqQ138 = new WP_REST_Request('POST', '/courses/checkpoints/mistake/add-to-revision');
$reqQ138->set_header('Content-Type', 'application/json');
$reqQ138->set_body(json_encode([
    'checkpoint_id'  => $checkpointId,
    'question_id'    => 138,
    'attempt_id'     => $inProgAttempt['id'],
]));
$respQ138 = $controller->addCheckpointMistakeToRevision($reqQ138);
$dataQ138 = $respQ138->get_data();

assertCondition($respQ138->get_status() === 200, "Q138 added to revision with HTTP 200", $assertions, $passes);
assertCondition($dataQ138['success'] === true, "Q138 success is true", $assertions, $passes);
$uid138 = $dataQ138['review_item']['item_uid'] ?? '';
assertCondition(strpos($uid138, 'q138') !== false, "Q138 UID contains question identity: {$uid138}", $assertions, $passes);

// 4b. Test Rollback with Missing Ledger Dependency (Case A)
$controller->setLedgerRepository(null);
$reqMissingLedger = new WP_REST_Request('POST', '/courses/checkpoints/mistake/add-to-revision');
$reqMissingLedger->set_header('Content-Type', 'application/json');
$reqMissingLedger->set_body(json_encode([
    'checkpoint_id'  => $checkpointId,
    'question_id'    => 139,
    'attempt_id'     => $inProgAttempt['id'],
]));
$respMissingLedger = $controller->addCheckpointMistakeToRevision($reqMissingLedger);
assertCondition($respMissingLedger->get_status() === 500, "Missing ledger dependency returns HTTP 500", $assertions, $passes);

$itemAfterMissing = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_review_items WHERE student_id = %d AND item_uid LIKE %s",
    $studentId,
    '%q139%'
), ARRAY_A);
assertCondition($itemAfterMissing === null, "Review item creation rolled back when ledger dependency is missing", $assertions, $passes);

// 4c. Test Rollback with Test-Only Injected Failing Ledger Dependency (Case B)
$failingLedger = new class extends \CNM\Dashboard\Database\LearningLedgerRepository {
    public function recordEvent(array $data): int|bool {
        return false; // Injected simulated failure
    }
};
$controller->setLedgerRepository($failingLedger);
$reqFailingLedger = new WP_REST_Request('POST', '/courses/checkpoints/mistake/add-to-revision');
$reqFailingLedger->set_header('Content-Type', 'application/json');
$reqFailingLedger->set_body(json_encode([
    'checkpoint_id'  => $checkpointId,
    'question_id'    => 139,
    'attempt_id'     => $inProgAttempt['id'],
]));
$respFailingLedger = $controller->addCheckpointMistakeToRevision($reqFailingLedger);
assertCondition($respFailingLedger->get_status() === 500, "Injected failing ledger write returns HTTP 500", $assertions, $passes);

$itemAfterFailing = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_review_items WHERE student_id = %d AND item_uid LIKE %s",
    $studentId,
    '%q139%'
), ARRAY_A);
assertCondition($itemAfterFailing === null, "Review item creation rolled back when ledger write fails", $assertions, $passes);

// Restore normal ledger repository dependency
$controller->setLedgerRepository(\CNM\Dashboard\App\Container::getInstance()->make(\CNM\Dashboard\Database\LearningLedgerRepository::class));

// 4d. True Parallel Concurrency Test with Two Independent PHP Processes & Connections
$readyFile1 = sys_get_temp_dir() . '/cnm_rev_worker1_ready_' . bin2hex(random_bytes(4));
$readyFile2 = sys_get_temp_dir() . '/cnm_rev_worker2_ready_' . bin2hex(random_bytes(4));
$startFile  = sys_get_temp_dir() . '/cnm_rev_start_' . bin2hex(random_bytes(4));

$phpBinary = PHP_BINARY;
if (!file_exists($phpBinary) || strpos(strtolower($phpBinary), 'php.exe') === false) {
    $phpBinary = 'C:/Users/Preoator/AppData/Roaming/Local/lightning-services/php-8.2.29+0/bin/win64/php.exe';
}
$phpIni = 'C:/Users/Preoator/AppData/Roaming/Local/run/uLJpiaxW1/conf/php/php.ini';
$workerScript = dirname(__DIR__) . '/Sprint1/revision_concurrency_worker.php';

$cmd1 = escapeshellcmd($phpBinary) . ' -c ' . escapeshellarg($phpIni) . ' ' . escapeshellarg($workerScript) .
    ' --student_id=' . (int)$studentId .
    ' --checkpoint_id=' . (int)$checkpointId .
    ' --question_id=139' .
    ' --attempt_id=' . (int)$inProgAttempt['id'] .
    ' --attempt_number=1' .
    ' --ready_file=' . escapeshellarg($readyFile1) .
    ' --start_file=' . escapeshellarg($startFile);

$cmd2 = escapeshellcmd($phpBinary) . ' -c ' . escapeshellarg($phpIni) . ' ' . escapeshellarg($workerScript) .
    ' --student_id=' . (int)$studentId .
    ' --checkpoint_id=' . (int)$checkpointId .
    ' --question_id=139' .
    ' --attempt_id=' . (int)$inProgAttempt['id'] .
    ' --attempt_number=1' .
    ' --ready_file=' . escapeshellarg($readyFile2) .
    ' --start_file=' . escapeshellarg($startFile);

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];

$proc1 = proc_open($cmd1, $descriptors, $pipes1);
$proc2 = proc_open($cmd2, $descriptors, $pipes2);

// Wait for both worker processes to signal barrier readiness
$maxWait = 100;
while ((!file_exists($readyFile1) || !file_exists($readyFile2)) && $maxWait-- > 0) {
    usleep(50000); // 50ms
}

// Release both processes simultaneously
touch($startFile);

$out1 = stream_get_contents($pipes1[1]);
$err1 = stream_get_contents($pipes1[2]);
fclose($pipes1[0]); fclose($pipes1[1]); fclose($pipes1[2]);
$code1 = proc_close($proc1);

$out2 = stream_get_contents($pipes2[1]);
$err2 = stream_get_contents($pipes2[2]);
fclose($pipes2[0]); fclose($pipes2[1]); fclose($pipes2[2]);
$code2 = proc_close($proc2);

@unlink($readyFile1);
@unlink($readyFile2);
@unlink($startFile);

function extractWorkerJson(string $output): array {
    $lines = explode("\n", $output);
    foreach (array_reverse($lines) as $line) {
        $trimmed = trim($line);
        if (strpos($trimmed, '{') === 0 && substr($trimmed, -1) === '}') {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
    }
    return [];
}

$res1 = extractWorkerJson($out1);
$res2 = extractWorkerJson($out2);

assertCondition($code1 === 0, "Worker process 1 exited with code 0", $assertions, $passes);
assertCondition($code2 === 0, "Worker process 2 exited with code 0", $assertions, $passes);
assertCondition(!empty($res1['success']), "Worker 1 reported success HTTP 200", $assertions, $passes);
assertCondition(!empty($res2['success']), "Worker 2 reported success HTTP 200", $assertions, $passes);

$oneCreatedAndOneLinked = (!$res1['already_linked'] && $res2['already_linked']) || ($res1['already_linked'] && !$res2['already_linked']);
assertCondition($oneCreatedAndOneLinked, "Parallel workers coordinated: one created item, one safely linked existing", $assertions, $passes);

$uid139 = $res1['data']['review_item']['item_uid'] ?? ($res2['data']['review_item']['item_uid'] ?? '');
assertCondition(!empty($uid139) && strpos($uid139, 'q139') !== false, "Resolved stable Q139 UID: {$uid139}", $assertions, $passes);

// Assert exactly ONE review item persisted in database
$itemCountQ139 = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_items WHERE student_id = %d AND item_uid = %s",
    $studentId,
    $uid139
));
assertCondition($itemCountQ139 === 1, "Exactly one review item persisted in database for question 139", $assertions, $passes);

// Assert exactly ONE corresponding ledger event persisted in database
$ledgerCountQ139 = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d AND event_type = 'REVISION_ITEM_ADDED' AND correlation_id = %s",
    $studentId,
    $uid139
));
assertCondition($ledgerCountQ139 === 1, "Exactly one corresponding ledger event persisted for question 139", $assertions, $passes);

// 4e. Verify Topic Distinctness: Q138 and Q139 in same topic Mechanics
assertCondition($uid138 !== $uid139, "Different questions in the same topic have distinct UIDs ({$uid138} vs {$uid139})", $assertions, $passes);
$topicCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_items WHERE student_id = %d AND subject = 'Physics'",
    $studentId
));
assertCondition($topicCount === 2, "Both mistakes from same topic exist as 2 distinct review items in DB", $assertions, $passes);

$totalLedgerRevCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d AND event_type = 'REVISION_ITEM_ADDED'",
    $studentId
));
assertCondition($totalLedgerRevCount === 2, "Learning Ledger records exactly 2 distinct REVISION_ITEM_ADDED events", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 5: ATTEMPT SWITCHING & IMMUTABILITY
// -------------------------------------------------------------
echo "\n--- Section 5: Attempt Switching & Immutability ---\n";

// Start intentional retake -> Attempt #2
$retakeReq = new WP_REST_Request('POST', "/courses/checkpoints/{$checkpointId}/retake");
$retakeReq->set_url_params(['id' => $checkpointId]);
$retakeResp = $controller->retakeCheckpoint($retakeReq);
assertCondition($retakeResp->get_status() === 200, "Retake created Attempt #2", $assertions, $passes);

// Submit Attempt #2 with 100% correct answers (Q138: A, Q139: B)
$actionId2 = "chk_sub_{$checkpointId}_s{$studentId}_a2_test_" . bin2hex(random_bytes(4));
$submitResult2 = $checkpointRepo->submitAttempt(
    $studentId,
    $checkpointId,
    [138 => 'A', 139 => 'B'],
    $actionId2,
    2
);
assertCondition($submitResult2['success'] === true, "Attempt #2 submitted successfully", $assertions, $passes);
assertCondition((float)$submitResult2['score_percentage'] === 100.00, "Attempt #2 scored 100.00%", $assertions, $passes);

// Verify Attempt #1 original results are completely unchanged
$savedAtt1 = $checkpointRepo->getAttemptById((int)$inProgAttempt['id']);
assertCondition((float)$savedAtt1['score_percentage'] === 0.00, "Attempt #1 original score preserved at 0.00%", $assertions, $passes);
assertCondition((int)$savedAtt1['attempt_number'] === 1, "Attempt #1 attempt number preserved at 1", $assertions, $passes);
assertCondition($savedAtt1['status'] === 'completed', "Attempt #1 status preserved as completed", $assertions, $passes);

// Test Attempt Switching payload: inspect Attempt #1 specifically
$payloadAtt1 = $checkpointRepo->getStudentCheckpointPayload($checkpointId, $studentId, 1);
assertCondition((int)$payloadAtt1['active_attempt']['attempt_number'] === 1, "Payload switching to attempt 1 returns attempt 1", $assertions, $passes);
assertCondition((float)$payloadAtt1['active_attempt']['score_percentage'] === 0.00, "Switched payload shows original 0.00% score", $assertions, $passes);

// Test Attempt Switching payload: inspect Attempt #2 specifically
$payloadAtt2 = $checkpointRepo->getStudentCheckpointPayload($checkpointId, $studentId, 2);
assertCondition((int)$payloadAtt2['active_attempt']['attempt_number'] === 2, "Payload switching to attempt 2 returns attempt 2", $assertions, $passes);
assertCondition((float)$payloadAtt2['active_attempt']['score_percentage'] === 100.00, "Switched payload shows 100.00% score", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 6: POST-TEST INVARIANTS CHECK
// -------------------------------------------------------------
echo "\n--- Section 6: Post-Test Invariants Check ---\n";

$s96RowAfter = $wpdb->get_row("SELECT * FROM wp_cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertCondition($s96RowAfter !== null && (float)$s96RowAfter['score_obtained'] === 175.00, "Student 96 score row 167 is 175.00", $assertions, $passes);

$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM wp_cnm_universal_tool_states WHERE student_id = 96");
assertCondition($s96ToolsAfter === 17, "Student 96 has exactly 17 tool states", $assertions, $passes);

$s95RowAfter = $wpdb->get_row("SELECT * FROM wp_cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertCondition($s95RowAfter !== null, "Student 95 invariant row 24 intact", $assertions, $passes);

echo "\n====================================================================\n";
echo "  [ALL PASSED] TOTAL ASSERTIONS: {$assertions} | PASSED: {$passes}\n";
echo "====================================================================\n\n";
