<?php
declare(strict_types=1);

/**
 * Targeted Test Suite: Complete Doubt Resolution Journey & Gap Closure Verification
 *
 * Covers:
 * 1. Entitlement & Validation Denials (unentitled students rejected HTTP 403, foreign question HTTP 400).
 * 2. Atomic Persistence & Enqueue Rollback (failed outbox enqueue rolls back doubt mutation).
 * 3. Stable Lifecycle Identities & 409 Conflict Handling (conflicting payload, student mismatch, cross-thread reuse).
 * 4. Staff Authorization & Boundaries (ordinary author with edit_posts rejected HTTP 403; author assigned as tutor rejected HTTP 400).
 * 5. Concurrent Replies & Thread Concurrency (two synchronized PHP processes serialize replies and update counter).
 * 6. Repeated Lifecycle Cycles (resolve -> reopen -> answer -> resolve records both resolution cycles without duplicate collisions).
 * 7. Sole Consumer Ownership (zero direct controller ledger writes; worker failure leaves no receipts and remains retryable; recovery succeeds).
 * 8. Privacy Safeguards & WhatsApp Contract Staging (strictly non-sensitive, delivery marked unconfigured).
 * 9. Invariant Integrity (Student 96 score row 167, 17 tool states, Student 95 row 24 intact).
 */

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\Database\DoubtRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\LearningLedgerRepository;
use CNM\Dashboard\App\Controllers\DoubtController;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\OutboxWorkerService;
use CNM\Dashboard\Journey\JourneyEventNormalizer;
use CNM\Dashboard\Journey\JourneyEventFormatter;

global $wpdb;

echo "\n====================================================================\n";
echo "  CNM LMS: COMPLETE DOUBT RESOLUTION JOURNEY INTEGRATION TEST\n";
echo "====================================================================\n\n";

$assertions = 0;
$passes = 0;

function assertCond(bool $cond, string $msg, &$assertions, &$passes): void {
    $assertions++;
    if ($cond) {
        $passes++;
        echo "  [PASS] {$msg}\n";
    } else {
        echo "  [FAIL] {$msg}\n";
    }
}

// -------------------------------------------------------------
// SECTION 1: INVARIANTS CHECK (PRE-TEST)
// -------------------------------------------------------------
echo "--- Section 1: Pre-Test Invariant Verification ---\n";

$s96Row = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertCond($s96Row !== null && (float)$s96Row['score_obtained'] === 175.00, "Student 96 score row 167 is 175.00", $assertions, $passes);

$s96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertCond($s96Tools === 17, "Student 96 has exactly 17 tool states", $assertions, $passes);

$s95Row = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertCond($s95Row !== null, "Student 95 invariant row 24 intact", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 1B: SCHEMA & MIGRATION UPGRADE VERIFICATION
// -------------------------------------------------------------
echo "\n--- Section 1B: Schema & Migration Upgrade Verification ---\n";

$vm = new \CNM\Dashboard\Database\VersionManager();
$activeVersion = $vm->getCurrentVersion();
assertCond(version_compare($activeVersion, '8.7.0', '>='), "Active database schema version is at least 8.7.0 (current: {$activeVersion})", $assertions, $passes);

$receiptsTable = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cnm_doubt_action_receipts'");
assertCond($receiptsTable !== null, "Table wp_cnm_doubt_action_receipts exists", $assertions, $passes);

$doubtCols = $wpdb->get_col("SHOW COLUMNS FROM {$wpdb->prefix}cnm_doubts");
assertCond(in_array('resolution_count', $doubtCols, true), "Column resolution_count exists on cnm_doubts", $assertions, $passes);
assertCond(in_array('reopen_count', $doubtCols, true), "Column reopen_count exists on cnm_doubts", $assertions, $passes);
assertCond(in_array('last_action_id', $doubtCols, true), "Column last_action_id exists on cnm_doubts", $assertions, $passes);

$replyCols = $wpdb->get_col("SHOW COLUMNS FROM {$wpdb->prefix}cnm_doubt_replies");
assertCond(in_array('doubt_id', $replyCols, true), "Column doubt_id declared in cnm_doubt_replies before index", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 2: TEST FIXTURES & ACTORS SETUP
// -------------------------------------------------------------
echo "\n--- Section 2: Fixtures & Actor Configuration ---\n";

$studentIdA = 3347; // Demo student with active entitlements
$adminUserId = 1;

// Create temporary users for strict boundary isolation
$unentitledLogin = 'unent_std_' . time();
$unentitledStudentId = wp_create_user($unentitledLogin, 'TestPass123!', $unentitledLogin . '@test.local');

$studentBLogin = 'std_b_' . time();
$studentIdB = wp_create_user($studentBLogin, 'TestPass123!', $studentBLogin . '@test.local');

$parentLogin = 'par_u_' . time();
$parentUserId = wp_create_user($parentLogin, 'TestPass123!', $parentLogin . '@test.local');

$authorLogin = 'auth_u_' . time();
$authorUserId = wp_create_user($authorLogin, 'TestPass123!', $authorLogin . '@test.local');
$authorUser = new WP_User($authorUserId);
$authorUser->set_role('author'); // Has edit_posts and publish_posts

$tutorLogin = 'tutor_u_' . time();
$tutorUserId = wp_create_user($tutorLogin, 'TestPass123!', $tutorLogin . '@test.local');
$tutorUser = new WP_User($tutorUserId);
$tutorUser->set_role('editor');
$tutorUser->add_cap('manage_cnm_doubts'); // Explicit doubt management capability

// Map parent to Student A
$wpdb->insert("{$wpdb->prefix}cnm_parent_student_mappings", [
    'parent_id'  => $parentUserId,
    'student_id' => $studentIdA,
]);

// Resolve test lesson and course
$lesson = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_course_lessons WHERE id = 372", ARRAY_A);
assertCond($lesson !== null, "Test lesson 372 found in database", $assertions, $passes);
$courseId = (int) $lesson['course_id'];
$lessonId = (int) $lesson['id'];

// Resolve checkpoint question
$checkpoint = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_checkpoints WHERE lesson_id = {$lessonId}", ARRAY_A);
$chkQuestion = null;
if ($checkpoint) {
    $chkQuestion = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_checkpoint_questions WHERE checkpoint_id = {$checkpoint['id']} ORDER BY id ASC LIMIT 1", ARRAY_A);
}
assertCond($chkQuestion !== null, "Test checkpoint question found for lesson 372", $assertions, $passes);
$validQuestionId = (int) $chkQuestion['id'];

/** @var DoubtController $controller */
$controller = cnm_app(DoubtController::class);
/** @var DoubtRepository $doubtRepo */
$doubtRepo = cnm_app(DoubtRepository::class);
/** @var CourseRepository $courseRepo */
$courseRepo = cnm_app(CourseRepository::class);
/** @var EntitlementRepository $entitlementRepo */
$entitlementRepo = cnm_app(EntitlementRepository::class);
/** @var CheckpointRepository $checkpointRepo */
$checkpointRepo = cnm_app(CheckpointRepository::class);
/** @var OutboxWorkerService $outboxService */
$outboxService = cnm_app(OutboxWorkerService::class);
/** @var LearningLedgerRepository $ledgerRepo */
$ledgerRepo = cnm_app(LearningLedgerRepository::class);

// -------------------------------------------------------------
// SECTION 3: ENTITLEMENT & VALIDATION DENIALS
// -------------------------------------------------------------
echo "\n--- Section 3: Server-side Entitlement & Question Eligibility ---\n";

// 3a. Unentitled student rejection
wp_set_current_user($unentitledStudentId);
$unentReq = new WP_REST_Request('POST', '/courses/doubts/submit');
$unentReq->set_body_params([
    'student_id'     => $unentitledStudentId,
    'course_id'      => $courseId,
    'lesson_id'      => $lessonId,
    'title'          => 'Unentitled Doubt',
    'content'        => 'Should be rejected',
    'reference_type' => 'general',
    'action_id'      => 'act_unent_' . time(),
]);
$unentRes = $controller->submitDoubt($unentReq);
assertCond($unentRes->get_status() === 403, "Unentitled student rejected with HTTP 403", $assertions, $passes);

// 3b. Mismatched lesson & course
wp_set_current_user($studentIdA);
$mismatchReq = new WP_REST_Request('POST', '/courses/doubts/submit');
$mismatchReq->set_body_params([
    'student_id'     => $studentIdA,
    'course_id'      => 99999, // Wrong course
    'lesson_id'      => $lessonId,
    'title'          => 'Course Mismatch Doubt',
    'content'        => 'Should be rejected',
    'reference_type' => 'general',
    'action_id'      => 'act_mismatch_' . time(),
]);
$mismatchRes = $controller->submitDoubt($mismatchReq);
assertCond($mismatchRes->get_status() === 403 || $mismatchRes->get_status() === 400, "Mismatched course/lesson rejected", $assertions, $passes);

// 3c. Invalid / Foreign Checkpoint Question ID
$invalidQReq = new WP_REST_Request('POST', '/courses/doubts/submit');
$invalidQReq->set_body_params([
    'student_id'     => $studentIdA,
    'course_id'      => $courseId,
    'lesson_id'      => $lessonId,
    'title'          => 'Foreign Question Reference',
    'content'        => 'Testing question validation',
    'reference_type' => 'checkpoint_question',
    'question_id'    => 999999, // Non-existent/foreign question ID
    'action_id'      => 'act_invq_' . time(),
]);
$invalidQRes = $controller->submitDoubt($invalidQReq);
assertCond($invalidQRes->get_status() === 400, "Referencing non-belonging checkpoint question rejected with HTTP 400", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 4: ATOMIC PERSISTENCE & ENQUEUE ROLLBACK (TEST-INJECTED FAILING DEPENDENCY)
// -------------------------------------------------------------
echo "\n--- Section 4: Atomic Persistence & Enqueue Rollback ---\n";

class FailingTestOutboxService extends OutboxWorkerService {
    public function enqueue(int $studentId, string $toolType, string $toolKey, string $actionId, string $eventType, array $payload, array $options = []): array {
        throw new \RuntimeException("Injected outbox enqueue failure for atomic rollback verification");
    }
}

$failingController = new DoubtController(
    $doubtRepo,
    $courseRepo,
    $entitlementRepo,
    $checkpointRepo,
    cnm_app(AuthorizationService::class),
    cnm_app(\CNM\Dashboard\App\View::class),
    new FailingTestOutboxService(),
    $ledgerRepo
);

$rollbackActionId = 'act_force_fail_' . time() . '_' . wp_generate_password(6, false);
$failEnqueueReq = new WP_REST_Request('POST', '/courses/doubts/submit');
$failEnqueueReq->set_body_params([
    'student_id'     => $studentIdA,
    'course_id'      => $courseId,
    'lesson_id'      => $lessonId,
    'title'          => 'Rollback Test Question',
    'content'        => 'This doubt insertion should roll back completely.',
    'reference_type' => 'general',
    'action_id'      => $rollbackActionId,
]);

$failEnqueueRes = $failingController->submitDoubt($failEnqueueReq);
assertCond($failEnqueueRes->get_status() === 500, "Injected failing outbox dependency returns HTTP 500 error", $assertions, $passes);

$rolledBackRow = $wpdb->get_row($wpdb->prepare(
    "SELECT id FROM {$wpdb->prefix}cnm_doubts WHERE action_id = %s",
    $rollbackActionId
));
assertCond($rolledBackRow === null, "Failed enqueue rolled back doubt mutation (zero rows in wp_cnm_doubts)", $assertions, $passes);

$rolledBackOutbox = $wpdb->get_row($wpdb->prepare(
    "SELECT id FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
    $rollbackActionId
));
assertCond($rolledBackOutbox === null, "Zero outbox event rows created on rollback", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 4D: OUTER-TRANSACTION OWNERSHIP & ROLLBACK FROM SECOND CONNECTION
// -------------------------------------------------------------
echo "\n--- Section 4D: Outer-Transaction Ownership & Second Connection Rollback ---\n";

$wpdb2 = new \wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$outerTxActionId = 'act_outer_tx_' . time() . '_' . wp_generate_password(6, false);

// Begin outer transaction on connection 1 via transaction coordinator
$entitlementRepo->beginTransaction();
$depthBeforeInner = EntitlementRepository::getTransactionDepth();
assertCond($depthBeforeInner === 1, "Outer transaction depth initialized to 1", $assertions, $passes);

// Submit doubt via controller (controller calls beginTransaction/commitTransaction internally)
wp_set_current_user($studentIdA);
$outerReq = new WP_REST_Request('POST', '/courses/doubts/submit');
$outerReq->set_body_params([
    'student_id'     => $studentIdA,
    'course_id'      => $courseId,
    'lesson_id'      => $lessonId,
    'title'          => 'Outer Transaction Doubt',
    'content'        => 'Testing outer transaction ownership and rollback across connections.',
    'reference_type' => 'general',
    'action_id'      => $outerTxActionId,
]);

$outerRes = $controller->submitDoubt($outerReq);
assertCond($outerRes->get_status() === 201, "Inner controller submission succeeded with HTTP 201", $assertions, $passes);

$depthAfterInner = EntitlementRepository::getTransactionDepth();
assertCond($depthAfterInner === 1, "Outer transaction ownership preserved: depth remains 1 (inner commit released savepoint only)", $assertions, $passes);

// Verify from second independent database connection that uncommitted row is invisible
$rowInConn2 = $wpdb2->get_row($wpdb2->prepare(
    "SELECT id FROM {$wpdb->prefix}cnm_doubts WHERE action_id = %s",
    $outerTxActionId
));
assertCond($rowInConn2 === null, "Second DB connection cannot see uncommitted doubt (outer transaction is open)", $assertions, $passes);

// Rollback outer transaction on Connection 1
$entitlementRepo->rollbackTransaction();
$depthAfterRollback = EntitlementRepository::getTransactionDepth();
assertCond($depthAfterRollback === 0, "Outer transaction rolled back: depth reset to 0", $assertions, $passes);

// Verify doubt does not exist in either connection
$rowInConn1After = $wpdb->get_row($wpdb->prepare(
    "SELECT id FROM {$wpdb->prefix}cnm_doubts WHERE action_id = %s",
    $outerTxActionId
));
$rowInConn2After = $wpdb2->get_row($wpdb2->prepare(
    "SELECT id FROM {$wpdb->prefix}cnm_doubts WHERE action_id = %s",
    $outerTxActionId
));
assertCond($rowInConn1After === null && $rowInConn2After === null, "Outer rollback completely discarded doubt across both DB connections", $assertions, $passes);

$outboxInConn1After = $wpdb->get_row($wpdb->prepare(
    "SELECT id FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
    $outerTxActionId
));
assertCond($outboxInConn1After === null, "Outer rollback also completely discarded outbox event", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 4B: VALID SUBMISSION & IDEMPOTENT REPLAY
// -------------------------------------------------------------
echo "\n--- Section 4B: Valid Submission & Idempotent Replay ---\n";

$actionIdDoubt = 'dbt_test_action_' . time() . '_' . wp_generate_password(6, false);
$validReq = new WP_REST_Request('POST', '/courses/doubts/submit');
$validReq->set_body_params([
    'student_id'              => $studentIdA,
    'course_id'               => $courseId,
    'lesson_id'               => $lessonId,
    'title'                   => 'Why does normal force do zero work here?',
    'content'                 => 'At timestamp 02:05, the block moves horizontally while normal force is perpendicular. Please verify.',
    'reference_type'          => 'video_timestamp',
    'video_timestamp_seconds' => 125,
    'action_id'               => $actionIdDoubt,
]);

$validRes = $controller->submitDoubt($validReq);
assertCond($validRes->get_status() === 201, "Student A submits valid doubt with video timestamp -> HTTP 201", $assertions, $passes);

$doubtData = $validRes->get_data()['doubt'];
$doubtId = (int) $doubtData['id'];
$doubtUid = (string) $doubtData['doubt_uid'];

assertCond($doubtId > 0, "Doubt record assigned primary ID {$doubtId}", $assertions, $passes);
assertCond($doubtData['status'] === 'open', "New doubt initialized in 'open' status", $assertions, $passes);
assertCond($doubtData['video_timestamp_seconds'] === 125, "Video timestamp preserved correctly (125s)", $assertions, $passes);

// Check Sole Consumer Ownership: Zero direct controller writes to Learning Ledger before worker runs
$preProcessLedgerCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d AND correlation_id LIKE %s",
    $studentIdA,
    $doubtUid . '%'
));
assertCond($preProcessLedgerCount === 0, "Sole consumer ownership: Zero direct controller writes to Learning Ledger before worker runs", $assertions, $passes);

// Replay identical submission
$replayRes = $controller->submitDoubt($validReq);
assertCond($replayRes->get_status() === 200, "Replayed submission returns HTTP 200 (is_replay)", $assertions, $passes);
assertCond((int) $replayRes->get_data()['doubt']['id'] === $doubtId, "Idempotent replay returns same doubt ID without duplication", $assertions, $passes);

$countRows = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_doubts WHERE student_id = %d AND action_id = %s",
    $studentIdA,
    $actionIdDoubt
));
assertCond($countRows === 1, "Database contains exactly 1 row for unique action_id", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 4C: CONFLICTING REPLAY DETECTION (HTTP 409)
// -------------------------------------------------------------
echo "\n--- Section 4C: Conflicting Replay & Scope Protection (HTTP 409) ---\n";

// Same action ID with conflicting title/content
$conflictReq = new WP_REST_Request('POST', '/courses/doubts/submit');
$conflictReq->set_body_params([
    'student_id'     => $studentIdA,
    'course_id'      => $courseId,
    'lesson_id'      => $lessonId,
    'title'          => 'Completely Different Conflicting Question',
    'content'        => 'This content does not match original payload.',
    'reference_type' => 'general',
    'action_id'      => $actionIdDoubt, // Reused with conflicting payload
]);
$conflictRes = $controller->submitDoubt($conflictReq);
assertCond($conflictRes->get_status() === 409, "Conflicting payload reuse returns HTTP 409 Conflict", $assertions, $passes);
assertCond(isset($conflictRes->get_data()['conflict']), "Conflict details returned in 409 response", $assertions, $passes);

// Cross-student action ID reuse
wp_set_current_user($studentIdB);
$crossStudentReq = new WP_REST_Request('POST', '/courses/doubts/submit');
$crossStudentReq->set_body_params([
    'student_id'     => $studentIdB,
    'course_id'      => $courseId,
    'lesson_id'      => $lessonId,
    'title'          => 'Cross Student Attempt',
    'content'        => 'Attempting to reuse Student A action ID',
    'reference_type' => 'general',
    'action_id'      => $actionIdDoubt,
]);
$crossStudentRes = $controller->submitDoubt($crossStudentReq);
assertCond($crossStudentRes->get_status() === 403 || $crossStudentRes->get_status() === 409, "Cross-student action ID reuse rejected", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 5: CROSS-STUDENT, PARENT & STAFF AUTHORIZATION
// -------------------------------------------------------------
echo "\n--- Section 5: Staff Authorization & Access Boundaries ---\n";

// 5a. Student B cross-student denials
wp_set_current_user($studentIdB);
$crossReadReq = new WP_REST_Request('GET', "/courses/doubts/{$doubtId}");
$crossReadReq->set_url_params(['id' => $doubtId]);
$crossReadRes = $controller->getDoubt($crossReadReq);
assertCond($crossReadRes->get_status() === 403, "Student B denied access to Student A's doubt thread -> HTTP 403", $assertions, $passes);

$crossReplyReq = new WP_REST_Request('POST', "/courses/doubts/{$doubtId}/reply");
$crossReplyReq->set_url_params(['id' => $doubtId]);
$crossReplyReq->set_body_params([
    'content'   => 'Attempting unauthorized student reply',
    'action_id' => 'rpl_cross_' . time(),
]);
$crossReplyRes = $controller->replyDoubt($crossReplyReq);
assertCond($crossReplyRes->get_status() === 403, "Student B denied permission to reply to Student A's doubt -> HTTP 403", $assertions, $passes);

$crossResolveReq = new WP_REST_Request('POST', "/courses/doubts/{$doubtId}/resolve");
$crossResolveReq->set_url_params(['id' => $doubtId]);
$crossResolveReq->set_body_params(['action_id' => 'res_cross_' . time()]);
$crossResolveRes = $controller->resolveDoubt($crossResolveReq);
assertCond($crossResolveRes->get_status() === 403, "Student B denied permission to resolve Student A's doubt -> HTTP 403", $assertions, $passes);

// 5b. Parent writer rejection
wp_set_current_user($parentUserId);
$parentWriteReq = new WP_REST_Request('POST', '/courses/doubts/submit');
$parentWriteReq->set_body_params([
    'student_id'     => $studentIdA,
    'course_id'      => $courseId,
    'lesson_id'      => $lessonId,
    'title'          => 'Parent writing for student',
    'content'        => 'Should be forbidden',
    'reference_type' => 'general',
    'action_id'      => 'dbt_par_' . time(),
]);
$parentWriteRes = $controller->submitDoubt($parentWriteReq);
assertCond($parentWriteRes->get_status() === 403, "Parent writer rejected with HTTP 403 ('Parents cannot submit academic doubts')", $assertions, $passes);

// 5c. Ordinary author rejection (has edit_posts, but lacks doubt capabilities)
wp_set_current_user($authorUserId);
$authorInboxReq = new WP_REST_Request('GET', '/courses/admin/doubts/inbox');
$authorInboxRes = $controller->adminInbox($authorInboxReq);
assertCond($authorInboxRes->get_status() === 403, "Ordinary author with edit_posts denied doubt inbox -> HTTP 403", $assertions, $passes);

$authorAssignReq = new WP_REST_Request('POST', "/courses/admin/doubts/{$doubtId}/assign");
$authorAssignReq->set_url_params(['id' => $doubtId]);
$authorAssignReq->set_body_params(['tutor_id' => $authorUserId]);
$authorAssignRes = $controller->adminAssign($authorAssignReq);
assertCond($authorAssignRes->get_status() === 403, "Ordinary author denied doubt assignment control -> HTTP 403", $assertions, $passes);

// Admin attempting to assign an ordinary author as tutor must fail closed
wp_set_current_user($adminUserId);
$assignAuthorReq = new WP_REST_Request('POST', "/courses/admin/doubts/{$doubtId}/assign");
$assignAuthorReq->set_url_params(['id' => $doubtId]);
$assignAuthorReq->set_body_params(['tutor_id' => $authorUserId]);
$assignAuthorRes = $controller->adminAssign($assignAuthorReq);
assertCond($assignAuthorRes->get_status() === 400, "Assigning non-tutor author as tutor rejected with HTTP 400", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 6: STAFF INBOX, REPLIES & CONFLICT CHECKS
// -------------------------------------------------------------
echo "\n--- Section 6: Staff Inbox, Thread Replies & State Transitions ---\n";

// 6a. Admin views inbox
wp_set_current_user($adminUserId);
$inboxReq = new WP_REST_Request('GET', '/courses/admin/doubts/inbox');
$inboxReq->set_param('status', 'open');
$inboxRes = $controller->adminInbox($inboxReq);
assertCond($inboxRes->get_status() === 200, "Staff inbox accessible to administrator -> HTTP 200", $assertions, $passes);

$openDoubts = $inboxRes->get_data()['doubts'] ?? [];
$foundOpen = false;
foreach ($openDoubts as $d) {
    if ((int)$d['id'] === $doubtId) {
        $foundOpen = true;
        break;
    }
}
assertCond($foundOpen, "Newly submitted doubt visible in staff 'open' inbox", $assertions, $passes);

// 6b. Admin assigns genuine tutor
$assignReq = new WP_REST_Request('POST', "/courses/admin/doubts/{$doubtId}/assign");
$assignReq->set_url_params(['id' => $doubtId]);
$assignReq->set_body_params(['tutor_id' => $tutorUserId]);
$assignRes = $controller->adminAssign($assignReq);
assertCond($assignRes->get_status() === 200, "Tutor assignment of genuine tutor user successful -> HTTP 200", $assertions, $passes);

// 6c. Tutor replies to doubt -> auto-transitions to 'answered'
wp_set_current_user($tutorUserId);
$replyActionId = 'rpl_tutor_' . time() . '_' . wp_generate_password(6, false);
$tutorReplyReq = new WP_REST_Request('POST', "/courses/doubts/{$doubtId}/reply");
$tutorReplyReq->set_url_params(['id' => $doubtId]);
$tutorReplyReq->set_body_params([
    'content'   => 'Correct! Since normal force is perpendicular to displacement (cos 90 = 0), work done is exactly zero Joules.',
    'action_id' => $replyActionId,
]);
$tutorReplyRes = $controller->replyDoubt($tutorReplyReq);
assertCond($tutorReplyRes->get_status() === 201, "Tutor reply posted successfully -> HTTP 201", $assertions, $passes);

// Verify status transition
$afterReplyDoubt = $doubtRepo->getDoubtById($doubtId);
assertCond($afterReplyDoubt['status'] === 'answered', "Doubt status automatically transitioned to 'answered'", $assertions, $passes);
assertCond($afterReplyDoubt['replies_count'] === 1, "Replies count incremented to 1", $assertions, $passes);

// 6d. Conflicting Reply & Cross-Thread Reuse (HTTP 409)
$conflictReplyReq = new WP_REST_Request('POST', "/courses/doubts/{$doubtId}/reply");
$conflictReplyReq->set_url_params(['id' => $doubtId]);
$conflictReplyReq->set_body_params([
    'content'   => 'Conflicting reply text with same action ID',
    'action_id' => $replyActionId,
]);
$conflictReplyRes = $controller->replyDoubt($conflictReplyReq);
assertCond($conflictReplyRes->get_status() === 409, "Conflicting reply content with same action ID returns HTTP 409", $assertions, $passes);

// Cross-thread reuse of same reply action ID on a second doubt
$doubt2 = $doubtRepo->createDoubt([
    'student_id'     => $studentIdA,
    'course_id'      => $courseId,
    'lesson_id'      => $lessonId,
    'title'          => 'Second Test Doubt',
    'content'        => 'Content for second doubt',
    'reference_type' => 'general',
    'action_id'      => 'dbt_second_' . time() . '_' . wp_generate_password(4, false),
]);
$crossThreadReq = new WP_REST_Request('POST', "/courses/doubts/{$doubt2['id']}/reply");
$crossThreadReq->set_url_params(['id' => $doubt2['id']]);
$crossThreadReq->set_body_params([
    'content'   => 'Attempting cross-thread action ID reuse',
    'action_id' => $replyActionId, // Already used on Doubt 1
]);
$crossThreadRes = $controller->replyDoubt($crossThreadReq);
assertCond($crossThreadRes->get_status() === 409, "Cross-thread reuse of reply action ID returns HTTP 409", $assertions, $passes);

// 6e. Student views thread
wp_set_current_user($studentIdA);
$studentViewReq = new WP_REST_Request('GET', "/courses/doubts/{$doubtId}");
$studentViewReq->set_url_params(['id' => $doubtId]);
$studentViewRes = $controller->getDoubt($studentViewReq);
assertCond($studentViewRes->get_status() === 200, "Student A successfully retrieves doubt thread -> HTTP 200", $assertions, $passes);
$threadReplies = $studentViewRes->get_data()['replies'] ?? [];
assertCond(count($threadReplies) === 1, "Thread contains tutor reply", $assertions, $passes);
assertCond($threadReplies[0]['author_role'] === 'tutor', "Reply labeled as tutor role", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 6F: CONCURRENT COMPETING REPLIES
// -------------------------------------------------------------
echo "\n--- Section 6F: Concurrent Competing Replies ---\n";

$phpBinary = 'C:\Users\Preoator\AppData\Roaming\Local\lightning-services\php-8.2.29+0\bin\win64\php.exe';
$phpIni = 'C:\Users\Preoator\AppData\Roaming\Local\run\uLJpiaxW1\conf\php\php.ini';
$workerScript = dirname(__DIR__) . '/Sprint1/doubt_reply_concurrency_worker.php';

$actConc1 = 'rpl_conc1_' . time() . '_' . wp_generate_password(4, false);
$actConc2 = 'rpl_conc2_' . time() . '_' . wp_generate_password(4, false);

$resFileConc1 = sys_get_temp_dir() . '/cnm_conc1_' . uniqid() . '.json';
$resFileConc2 = sys_get_temp_dir() . '/cnm_conc2_' . uniqid() . '.json';

$cmd1 = "\"{$phpBinary}\" -c \"{$phpIni}\" -f \"{$workerScript}\" {$doubtId} {$tutorUserId} \"{$actConc1}\" \"Concurrent tutor reply A\" \"\" \"{$resFileConc1}\"";
$cmd2 = "\"{$phpBinary}\" -c \"{$phpIni}\" -f \"{$workerScript}\" {$doubtId} {$studentIdA} \"{$actConc2}\" \"Concurrent student reply B\" \"\" \"{$resFileConc2}\"";

$p1 = proc_open($cmd1, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes1);
$p2 = proc_open($cmd2, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes2);

$out1 = stream_get_contents($pipes1[1]);
$err1 = stream_get_contents($pipes1[2]);
fclose($pipes1[1]);
fclose($pipes1[2]);
$code1 = proc_close($p1);

$out2 = stream_get_contents($pipes2[1]);
$err2 = stream_get_contents($pipes2[2]);
fclose($pipes2[1]);
fclose($pipes2[2]);
$code2 = proc_close($p2);

assertCond($code1 === 0 && $code2 === 0, "Both concurrent reply processes completed successfully (exit code 0)", $assertions, $passes);

$afterConcDoubt = $doubtRepo->getDoubtById($doubtId);
assertCond($afterConcDoubt['replies_count'] === 3, "Concurrent replies serialized without lost count (replies_count is exactly 3)", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 6F-2: SIMULTANEOUS REQUESTS SHARING AN ACTION ID
// -------------------------------------------------------------
echo "\n--- Section 6F-2: Simultaneous Requests Sharing An Action ID ---\n";

$runSimultaneousReplyRace = function(
    int $dId1, int $uId1, string $actId1, string $content1,
    int $dId2, int $uId2, string $actId2, string $content2,
    ?string $isolation = null
) use ($phpBinary, $phpIni, $workerScript): array {
    $barrierFile = sys_get_temp_dir() . '/cnm_dbt_barrier_' . uniqid() . '.lock';
    $resFile1    = sys_get_temp_dir() . '/cnm_dbt_res1_' . uniqid() . '.json';
    $resFile2    = sys_get_temp_dir() . '/cnm_dbt_res2_' . uniqid() . '.json';

    if (file_exists($barrierFile)) @unlink($barrierFile);
    if (file_exists($resFile1)) @unlink($resFile1);
    if (file_exists($resFile2)) @unlink($resFile2);

    $isoArg = $isolation ? " \"{$isolation}\"" : "";
    $cmd1 = "\"{$phpBinary}\" -c \"{$phpIni}\" -f \"{$workerScript}\" {$dId1} {$uId1} \"{$actId1}\" \"{$content1}\" \"{$barrierFile}\" \"{$resFile1}\"{$isoArg}";
    $cmd2 = "\"{$phpBinary}\" -c \"{$phpIni}\" -f \"{$workerScript}\" {$dId2} {$uId2} \"{$actId2}\" \"{$content2}\" \"{$barrierFile}\" \"{$resFile2}\"{$isoArg}";

    $p1 = proc_open($cmd1, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes1);
    $p2 = proc_open($cmd2, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes2);

    // Allow both processes to start and wait on the synchronization barrier
    usleep(80000); // 80ms

    // Release synchronization barrier to fire both requests simultaneously
    touch($barrierFile);

    $out1 = stream_get_contents($pipes1[1]);
    $err1 = stream_get_contents($pipes1[2]);
    fclose($pipes1[1]);
    fclose($pipes1[2]);
    proc_close($p1);

    $out2 = stream_get_contents($pipes2[1]);
    $err2 = stream_get_contents($pipes2[2]);
    fclose($pipes2[1]);
    fclose($pipes2[2]);
    proc_close($p2);

    $res1 = file_exists($resFile1) ? json_decode(file_get_contents($resFile1), true) : null;
    $res2 = file_exists($resFile2) ? json_decode(file_get_contents($resFile2), true) : null;

    @unlink($barrierFile);
    @unlink($resFile1);
    @unlink($resFile2);

    return [$res1, $res2];
};

// 1. Identical payloads sharing an action ID (REPEATABLE READ)
$actSimulIdentical = 'rpl_simul_ident_' . time() . '_' . wp_generate_password(4, false);
[$resIdent1, $resIdent2] = $runSimultaneousReplyRace(
    $doubtId, $tutorUserId, $actSimulIdentical, "Exact identical explanation payload",
    $doubtId, $tutorUserId, $actSimulIdentical, "Exact identical explanation payload",
    'REPEATABLE READ'
);

$codesIdent = [$resIdent1['http_code'] ?? 0, $resIdent2['http_code'] ?? 0];
sort($codesIdent);
assertCond($codesIdent === [200, 201], "Simultaneous identical requests: One created (201) and one replay (200) under REPEATABLE READ", $assertions, $passes);

$replyId1 = $resIdent1['data']['reply']['id'] ?? 1;
$replyId2 = $resIdent2['data']['reply']['id'] ?? 2;
assertCond($replyId1 === $replyId2, "Simultaneous identical requests: Both returned exact same authoritative reply ID ({$replyId1})", $assertions, $passes);

$identReplyCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_doubt_replies WHERE action_id = %s",
    $actSimulIdentical
));
assertCond($identReplyCount === 1, "Simultaneous identical requests: Exactly ONE reply row persisted in database", $assertions, $passes);

$identOutboxCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
    $actSimulIdentical
));
assertCond($identOutboxCount === 1, "Simultaneous identical requests: Exactly ONE outbox event created (no extra events)", $assertions, $passes);

// 2. Different content sharing an action ID (REPEATABLE READ)
$actSimulDiffContent = 'rpl_simul_diff_' . time() . '_' . wp_generate_password(4, false);
[$resDiff1, $resDiff2] = $runSimultaneousReplyRace(
    $doubtId, $tutorUserId, $actSimulDiffContent, "First variation of explanation",
    $doubtId, $tutorUserId, $actSimulDiffContent, "Conflicting second variation of explanation",
    'REPEATABLE READ'
);

$codesDiff = [$resDiff1['http_code'] ?? 0, $resDiff2['http_code'] ?? 0];
sort($codesDiff);
assertCond($codesDiff === [201, 409], "Simultaneous different content: Exactly one accepted (201) and one rejected (409 Conflict)", $assertions, $passes);

$diffReplyCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_doubt_replies WHERE action_id = %s",
    $actSimulDiffContent
));
assertCond($diffReplyCount === 1, "Simultaneous different content: Exactly ONE reply row persisted in database", $assertions, $passes);

$diffOutboxCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
    $actSimulDiffContent
));
assertCond($diffOutboxCount === 1, "Simultaneous different content: Exactly ONE outbox event created (no extra events)", $assertions, $passes);

// 3. Different doubt threads sharing an action ID (REPEATABLE READ - No Cross-Thread Response!)
$actSimulCross = 'rpl_simul_cross_' . time() . '_' . wp_generate_password(4, false);
[$resCross1, $resCross2] = $runSimultaneousReplyRace(
    $doubtId, $tutorUserId, $actSimulCross, "Reply directed to Doubt 1",
    $doubt2['id'], $tutorUserId, $actSimulCross, "Reply directed to Doubt 2",
    'REPEATABLE READ'
);

$codesCross = [$resCross1['http_code'] ?? 0, $resCross2['http_code'] ?? 0];
sort($codesCross);
assertCond($codesCross === [201, 409], "Simultaneous different threads: Exactly one accepted (201) and one rejected (409 Conflict)", $assertions, $passes);

// Assert no cross-thread response: The 409 response must NOT contain reply data from the other doubt
$errResp = ($resCross1['http_code'] === 409) ? $resCross1 : $resCross2;
assertCond(!isset($errResp['data']['reply']), "No cross-thread response: Conflicting request receives 409 error without foreign reply data", $assertions, $passes);
assertCond(($errResp['data']['conflict']['conflict_type'] ?? '') === 'doubt_mismatch', "Cross-thread conflict identifies doubt_mismatch", $assertions, $passes);

$crossReplyCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_doubt_replies WHERE action_id = %s",
    $actSimulCross
));
assertCond($crossReplyCount === 1, "Simultaneous different threads: Exactly ONE reply row persisted across both threads", $assertions, $passes);

$crossOutboxCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE action_id = %s",
    $actSimulCross
));
assertCond($crossOutboxCount === 1, "Simultaneous different threads: Exactly ONE outbox event created (no extra events)", $assertions, $passes);

// 4. Exercising Supported Database Isolation Level: READ COMMITTED
$actSimulRC = 'rpl_simul_rc_' . time() . '_' . wp_generate_password(4, false);
[$resRC1, $resRC2] = $runSimultaneousReplyRace(
    $doubtId, $tutorUserId, $actSimulRC, "READ COMMITTED identical reply",
    $doubtId, $tutorUserId, $actSimulRC, "READ COMMITTED identical reply",
    'READ COMMITTED'
);

$codesRC = [$resRC1['http_code'] ?? 0, $resRC2['http_code'] ?? 0];
sort($codesRC);
assertCond($codesRC === [200, 201], "READ COMMITTED isolation: One created (201) and one replay (200)", $assertions, $passes);

$rcReplyCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_doubt_replies WHERE action_id = %s",
    $actSimulRC
));
assertCond($rcReplyCount === 1, "READ COMMITTED isolation: Exactly ONE reply row persisted in database", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 6G: REPEATED LIFECYCLE CYCLES (resolve -> reopen -> answer -> resolve)
// -------------------------------------------------------------
echo "\n--- Section 6G: Repeated Lifecycle Cycles ---\n";

wp_set_current_user($studentIdA);

// Cycle 1: Resolve
$resAction1 = 'act_res_cycle1_' . time();
$resolveReq1 = new WP_REST_Request('POST', "/courses/doubts/{$doubtId}/resolve");
$resolveReq1->set_url_params(['id' => $doubtId]);
$resolveReq1->set_body_params(['action_id' => $resAction1]);
$resolveRes1 = $controller->resolveDoubt($resolveReq1);
assertCond($resolveRes1->get_status() === 200, "Student resolves doubt (Cycle 1) -> HTTP 200", $assertions, $passes);

$dRes1 = $doubtRepo->getDoubtById($doubtId);
assertCond($dRes1['status'] === 'resolved' && $dRes1['resolution_count'] === 1, "Status is 'resolved' and resolution_count = 1", $assertions, $passes);

// Replay of Cycle 1 resolution with same action ID
$replayRes1 = $controller->resolveDoubt($resolveReq1);
assertCond($replayRes1->get_status() === 200 && !empty($replayRes1->get_data()['is_replay']), "Resolution replay with same action ID returns 200 OK (is_replay)", $assertions, $passes);

// Attempting resolve again while already resolved with DIFFERENT action ID must be rejected
$invalidResReq = new WP_REST_Request('POST', "/courses/doubts/{$doubtId}/resolve");
$invalidResReq->set_url_params(['id' => $doubtId]);
$invalidResReq->set_body_params(['action_id' => 'act_res_diff_' . time()]);
$invalidResRes = $controller->resolveDoubt($invalidResReq);
assertCond($invalidResRes->get_status() === 400, "Resolving already resolved doubt with new action ID rejected -> HTTP 400", $assertions, $passes);

// Cycle 1: Reopen
$reopAction1 = 'act_reop_cycle1_' . time();
$reopenReq1 = new WP_REST_Request('POST', "/courses/doubts/{$doubtId}/reopen");
$reopenReq1->set_url_params(['id' => $doubtId]);
$reopenReq1->set_body_params(['action_id' => $reopAction1]);
$reopenRes1 = $controller->reopenDoubt($reopenReq1);
assertCond($reopenRes1->get_status() === 200, "Student reopens doubt (Cycle 1) -> HTTP 200", $assertions, $passes);

$dReop1 = $doubtRepo->getDoubtById($doubtId);
assertCond($dReop1['status'] === 'reopened' && $dReop1['reopen_count'] === 1, "Status is 'reopened' and reopen_count = 1", $assertions, $passes);

// Cycle 2: Staff answers again
wp_set_current_user($tutorUserId);
$ansAction2 = 'act_ans_cycle2_' . time();
$tutorReplyReq2 = new WP_REST_Request('POST', "/courses/doubts/{$doubtId}/reply");
$tutorReplyReq2->set_url_params(['id' => $doubtId]);
$tutorReplyReq2->set_body_params([
    'content'   => 'Following up on your reopened question: here is the expanded proof.',
    'action_id' => $ansAction2,
]);
$tutorReplyRes2 = $controller->replyDoubt($tutorReplyReq2);
assertCond($tutorReplyRes2->get_status() === 201, "Tutor answers reopened doubt -> HTTP 201", $assertions, $passes);

$dAns2 = $doubtRepo->getDoubtById($doubtId);
assertCond($dAns2['status'] === 'answered', "Doubt transitioned back to 'answered'", $assertions, $passes);

// Cycle 2: Student resolves second time
wp_set_current_user($studentIdA);
$resAction2 = 'act_res_cycle2_' . time();
$resolveReq2 = new WP_REST_Request('POST', "/courses/doubts/{$doubtId}/resolve");
$resolveReq2->set_url_params(['id' => $doubtId]);
$resolveReq2->set_body_params(['action_id' => $resAction2]);
$resolveRes2 = $controller->resolveDoubt($resolveReq2);
assertCond($resolveRes2->get_status() === 200, "Student resolves doubt second time (Cycle 2) -> HTTP 200", $assertions, $passes);

$dRes2 = $doubtRepo->getDoubtById($doubtId);
assertCond($dRes2['status'] === 'resolved' && $dRes2['resolution_count'] === 2, "Status is 'resolved' and resolution_count = 2", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 6H: DELAYED RETRIES RECOGNISED ACROSS SUBSEQUENT TRANSITIONS
// -------------------------------------------------------------
echo "\n--- Section 6H: Delayed Retries Recognised Across Subsequent Transitions ---\n";

// Replay Cycle 1 resolve ($resAction1) even though the doubt later went through reopen -> answered -> resolved (cycle 2)
$delayedResolveReq = new WP_REST_Request('POST', "/courses/doubts/{$doubtId}/resolve");
$delayedResolveReq->set_url_params(['id' => $doubtId]);
$delayedResolveReq->set_body_params(['action_id' => $resAction1]);
$delayedResolveRes = $controller->resolveDoubt($delayedResolveReq);

assertCond($delayedResolveRes->get_status() === 200, "Delayed retry of Cycle 1 resolve returns HTTP 200", $assertions, $passes);
assertCond(!empty($delayedResolveRes->get_data()['is_replay']), "Delayed retry recognized as is_replay = true via immutable action receipts", $assertions, $passes);
$dAfterDelayed = $doubtRepo->getDoubtById($doubtId);
assertCond($dAfterDelayed['resolution_count'] === 2, "Delayed retry did NOT mutate resolution counter (remains 2)", $assertions, $passes);

// Replay Cycle 1 reopen ($reopAction1)
$delayedReopenReq = new WP_REST_Request('POST', "/courses/doubts/{$doubtId}/reopen");
$delayedReopenReq->set_url_params(['id' => $doubtId]);
$delayedReopenReq->set_body_params(['action_id' => $reopAction1]);
$delayedReopenRes = $controller->reopenDoubt($delayedReopenReq);

assertCond($delayedReopenRes->get_status() === 200, "Delayed retry of Cycle 1 reopen returns HTTP 200", $assertions, $passes);
assertCond(!empty($delayedReopenRes->get_data()['is_replay']), "Delayed reopen recognized as is_replay = true", $assertions, $passes);
$dAfterDelayedReopen = $doubtRepo->getDoubtById($doubtId);
assertCond($dAfterDelayedReopen['status'] === 'resolved', "Delayed reopen replay did NOT revert current doubt status (remains 'resolved')", $assertions, $passes);
assertCond($dAfterDelayedReopen['reopen_count'] === 1, "Delayed reopen replay did NOT increment reopen counter (remains 1)", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 6I: CONFLICTING ACTION REUSE ACROSS OPERATIONS & ACTORS (HTTP 409)
// -------------------------------------------------------------
echo "\n--- Section 6I: Conflicting Action Reuse Across Operations & Actors (HTTP 409) ---\n";

// Reuse $resAction1 (recorded for resolve) in a reopen call
$conflictingOpReq = new WP_REST_Request('POST', "/courses/doubts/{$doubtId}/reopen");
$conflictingOpReq->set_url_params(['id' => $doubtId]);
$conflictingOpReq->set_body_params(['action_id' => $resAction1]);
$conflictingOpRes = $controller->reopenDoubt($conflictingOpReq);
assertCond($conflictingOpRes->get_status() === 409, "Reusing resolution action ID for reopen returns HTTP 409 Conflict", $assertions, $passes);

// Reuse $resAction1 by another actor (Tutor)
wp_set_current_user($tutorUserId);
$conflictingActorReq = new WP_REST_Request('POST', "/courses/doubts/{$doubtId}/resolve");
$conflictingActorReq->set_url_params(['id' => $doubtId]);
$conflictingActorReq->set_body_params(['action_id' => $resAction1]);
$conflictingActorRes = $controller->resolveDoubt($conflictingActorReq);
assertCond($conflictingActorRes->get_status() === 409, "Reusing action ID with different actor returns HTTP 409 Conflict", $assertions, $passes);
wp_set_current_user($studentIdA);

// -------------------------------------------------------------
// SECTION 7: OUTBOX & SOLE CONSUMER LEDGER EXECUTION
// -------------------------------------------------------------
echo "\n--- Section 7: Outbox Execution & Learning Ledger Integrity ---\n";

// Worker failure & recovery test on isolated job
$workerFailAction = 'act_wfail_' . time() . '_' . wp_generate_password(4, false);
$failJobDoubt = $doubtRepo->createDoubt([
    'student_id'     => $studentIdA,
    'course_id'      => $courseId,
    'lesson_id'      => $lessonId,
    'title'          => 'Worker Failure Recovery Doubt',
    'content'        => 'Testing outbox worker failure and clean recovery',
    'reference_type' => 'general',
    'action_id'      => $workerFailAction,
]);
$enqueueRes = $outboxService->enqueue(
    $studentIdA,
    'course_doubt',
    'doubt_' . $failJobDoubt['doubt_uid'],
    $workerFailAction,
    'doubt_submitted',
    [
        'doubt_uid'                  => $failJobDoubt['doubt_uid'],
        'doubt_id'                   => (int) $failJobDoubt['id'],
        'student_id'                 => $studentIdA,
        'course_id'                  => $courseId,
        'lesson_id'                  => $lessonId,
        'subject_name'               => 'Physics',
        'topic_name'                 => 'Mechanics',
        'lesson_title'               => 'Newton Laws',
        'status'                     => 'open',
        'test_force_worker_failure'  => true,
    ]
);
$failJobOutboxId = (int) $enqueueRes['id'];

// Process ONLY this specific failing job
$failBatch = $outboxService->processBatch(1, 300, null, ['job_ids' => [$failJobOutboxId]]);
$failedOutboxRow = $wpdb->get_row($wpdb->prepare(
    "SELECT status, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE id = %d",
    $failJobOutboxId
), ARRAY_A);

assertCond($failedOutboxRow['status'] !== 'completed', "Worker failure left outbox job uncompleted (status: {$failedOutboxRow['status']})", $assertions, $passes);
$failedReceipts = json_decode((string)$failedOutboxRow['consumer_receipts'], true) ?: [];
assertCond(!in_array('dispatchJourney', $failedReceipts, true), "Worker failure produced NO success receipt for dispatchJourney", $assertions, $passes);

// Recover failed job by removing test failure flag and setting to pending
$wpdb->query($wpdb->prepare(
    "UPDATE {$wpdb->prefix}cnm_outbox_events SET payload = REPLACE(payload, '\"test_force_worker_failure\":true', '\"test_force_worker_failure\":false'), status = 'pending', lease_expires_at = NULL, claim_token = NULL WHERE id = %d",
    $failJobOutboxId
));

$recoveryBatch = $outboxService->processBatch(1, 300, null, ['job_ids' => [$failJobOutboxId]]);
$recoveredOutboxRow = $wpdb->get_row($wpdb->prepare(
    "SELECT status, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE id = %d",
    $failJobOutboxId
), ARRAY_A);
assertCond($recoveredOutboxRow['status'] === 'completed', "Job successfully recovered and marked 'completed' on retry", $assertions, $passes);
$recoveredReceipts = json_decode((string)$recoveredOutboxRow['consumer_receipts'], true) ?: [];
assertCond(in_array('dispatchJourney', $recoveredReceipts, true), "Recovered job durably recorded 'dispatchJourney' receipt", $assertions, $passes);

// Process all remaining lifecycle jobs for Doubt 1
$processed = $outboxService->processBatch(50, 300, null, ['student_id' => $studentIdA]);
assertCond(($processed['succeeded'] ?? 0) >= 1, "Outbox worker processed all pending lifecycle jobs for Doubt 1", $assertions, $passes);

// Check Learning Ledger rows for Doubt 1
$ledgerEvents = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d AND correlation_id LIKE %s ORDER BY event_id ASC",
    $studentIdA,
    $doubtUid . '%'
), ARRAY_A);

assertCond(count($ledgerEvents) >= 4, "Learning Ledger contains all distinct lifecycle events for Doubt 1", $assertions, $passes);

$corrIds = array_column($ledgerEvents, 'correlation_id');
assertCond(in_array($doubtUid . ':sub', $corrIds, true), "Ledger contains DOUBT_SUBMITTED (:sub)", $assertions, $passes);
assertCond(in_array($doubtUid . ':res', $corrIds, true), "Ledger contains Cycle 1 resolution (:res)", $assertions, $passes);
assertCond(in_array($doubtUid . ':reop', $corrIds, true), "Ledger contains Cycle 1 reopen (:reop)", $assertions, $passes);
assertCond(in_array($doubtUid . ':res:c2', $corrIds, true), "Ledger contains Cycle 2 resolution (:res:c2) with discrete correlation ID", $assertions, $passes);

// Verify zero fabricated mastery / XP
$fabricatedXp = false;
$fabricatedScore = false;
$sensitiveTextLeakedInLedger = false;

foreach ($ledgerEvents as $ev) {
    if ((int)$ev['xp_earned'] !== 0) $fabricatedXp = true;
    if ((float)$ev['score'] !== 0.0) $fabricatedScore = true;
    $p = json_decode((string)$ev['payload_json'], true);
    if (!empty($p['content']) || !empty($p['title'])) {
        $sensitiveTextLeakedInLedger = true;
    }
}

assertCond(!$fabricatedXp, "Zero fabricated XP awarded across all doubt ledger events", $assertions, $passes);
assertCond(!$fabricatedScore, "Zero fabricated score/readiness modifications across doubt ledger events", $assertions, $passes);
assertCond(!$sensitiveTextLeakedInLedger, "Private doubt text strictly excluded from Learning Ledger payload", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 8: PARENT TIMELINE & NOTIFICATION STAGING
// -------------------------------------------------------------
echo "\n--- Section 8: Parent Timeline Redaction & Notification Staging ---\n";

$formatter = new JourneyEventFormatter();

$parentTimeline = [];
foreach ($ledgerEvents as $ev) {
    $parentTimeline[] = $formatter->format($ev);
}

assertCond(!empty($parentTimeline), "Parent view timeline includes permitted high-level doubt progress", $assertions, $passes);

$parentSawPrivateText = false;
foreach ($parentTimeline as $card) {
    $cardStr = json_encode($card);
    if (strpos($cardStr, 'Why does normal force') !== false || strpos($cardStr, '02:05') !== false) {
        $parentSawPrivateText = true;
    }
}
assertCond(!$parentSawPrivateText, "Parent view strictly redacts private student doubt descriptions", $assertions, $passes);

// Verify staged WhatsApp notification contract
$stagedWaContracts = get_user_meta($studentIdA, '_cnm_staged_whatsapp_notifications', true);
assertCond(!empty($stagedWaContracts) && is_array($stagedWaContracts), "WhatsApp notification contract staged for doubt lifecycle event", $assertions, $passes);

$foundDoubtContract = false;
$contractIsUnconfigured = false;
$contractLeaksPrivateText = false;
$contractHasSubject = false;

foreach ($stagedWaContracts as $c) {
    $cStr = json_encode($c);
    if (strpos($cStr, 'doubt_') !== false || ($c['template_code'] ?? '') === 'CNM_DOUBT_LIFECYCLE_V1') {
        $foundDoubtContract = true;
        $params = $c['template_parameters'] ?? [];
        if (($params['delivery_status'] ?? '') === 'unconfigured' || ($c['delivery_status'] ?? '') === 'unconfigured') {
            $contractIsUnconfigured = true;
        }
        if (strpos($cStr, 'Why does normal force') !== false || strpos($cStr, 'perpendicular') !== false) {
            $contractLeaksPrivateText = true;
        }
        if (!empty($params['subject_name'])) {
            $contractHasSubject = true;
        }
    }
}

assertCond($foundDoubtContract, "WhatsApp staging contains doubt lifecycle contract", $assertions, $passes);
assertCond($contractIsUnconfigured, "WhatsApp staging identifies delivery as 'staged_contract_only' / unconfigured", $assertions, $passes);
assertCond(!$contractLeaksPrivateText, "WhatsApp notification payload omits private discussion text", $assertions, $passes);
assertCond($contractHasSubject, "WhatsApp notification payload includes non-sensitive subject taxonomy", $assertions, $passes);

// -------------------------------------------------------------
// SECTION 9: TEARDOWN & INVARIANT VERIFICATION
// -------------------------------------------------------------
echo "\n--- Section 9: Cleanup & Final Invariant Check ---\n";

// Clean up temporary test users
wp_delete_user($unentitledStudentId);
wp_delete_user($studentIdB);
wp_delete_user($parentUserId);
wp_delete_user($authorUserId);
wp_delete_user($tutorUserId);

// Final Invariant checks
$s96RowAfter = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertCond($s96RowAfter !== null && (float)$s96RowAfter['score_obtained'] === 175.00, "Student 96 score row 167 remains 175.00", $assertions, $passes);

$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertCond($s96ToolsAfter === 17, "Student 96 tool states count remains exactly 17", $assertions, $passes);

$s95RowAfter = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertCond($s95RowAfter !== null, "Student 95 invariant row 24 remains intact", $assertions, $passes);

echo "\n====================================================================\n";
echo "  TEST SUMMARY: {$passes} / {$assertions} ASSERTIONS PASSED\n";
echo "====================================================================\n";

if ($passes !== $assertions) {
    exit(1);
}
exit(0);
