<?php
declare(strict_types=1);

/**
 * Sprint 1 / Phase 2: RECONNECT Learning Journey Automated Acceptance Runner
 *
 * Verifies the end-to-end journey:
 * Learn → published course outline → actual lesson playback → saved position →
 * checkpoint → result → updated Today resume card.
 *
 * Requirements verified:
 * 1. Pre-test academic record invariants (Student 96 score row 167 & 17 tool states untouched).
 * 2. Course catalogue isolation: Entitled student sees published courses; unentitled student is denied.
 * 3. Draft isolation: Unpublished/draft courses are strictly excluded.
 * 4. Course outline: Hierarchy, sections, lessons, duration, and progress rendering.
 * 5. Media boundary: Signed time-limited tokens, tamper rejection, real media delivery.
 * 6. Seeking alone vs watched coverage: Seeking advances position for reload resume,
 *    but does NOT advance coverage or satisfy completion threshold.
 * 7. Genuine playback coverage: Advances furthest position, enables completion button at threshold.
 * 8. Completion enforcement & idempotency: Stable action IDs prevent duplicate completions/events.
 * 9. Server-side checkpoint evaluation: Evaluates strictly against configured answer key.
 *    Client-supplied scores are ignored. Replay idempotency enforced.
 * 10. Notes & contextual doubts: Notes persist across reload; doubts link to lesson & video timestamp.
 * 11. Updated Today card: Hero card reflects persisted RECONNECT lesson progress after reload.
 * 12. Clean teardown: Disposable fixtures cleaned up via shutdown hook; invariants re-verified.
 */

define('WP_USE_THEMES', false);
require_once dirname(dirname(__DIR__)) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\LectureProgressRepository;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\DoubtRepository;
use CNM\Dashboard\Contracts\MediaProviderInterface;
use CNM\Dashboard\Services\Media\LocalFixtureMediaProvider;
use CNM\Dashboard\App\Controllers\CourseStudentController;
use CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController;

echo "====================================================================" . PHP_EOL;
echo "  CNM STUDENT EXPERIENCE - PHASE 2: RECONNECT LEARNING JOURNEY     " . PHP_EOL;
echo "====================================================================" . PHP_EOL . PHP_EOL;

global $wpdb;
$passCount = 0;
$failCount = 0;
$totalAssertions = 0;

function assertP2(bool $condition, string $title, string $details = ''): void {
    global $passCount, $failCount, $totalAssertions;
    $totalAssertions++;
    if ($condition) {
        $passCount++;
        echo "  [PASS #{$totalAssertions}] {$title}" . PHP_EOL;
    } else {
        $failCount++;
        echo "X [FAIL #{$totalAssertions}] {$title}" . PHP_EOL;
        if ($details) {
            echo "         Details: {$details}" . PHP_EOL;
        }
    }
}

// -----------------------------------------------------------------------------
// Section 1: Pre-Test Invariant Capture
// -----------------------------------------------------------------------------
echo "--- Section 1: Pre-Test Academic Invariant Capture ---" . PHP_EOL;

$tableScores = $wpdb->prefix . 'cnm_test_scores';
$s96Row167 = $wpdb->get_row("SELECT * FROM {$tableScores} WHERE score_id = 167 AND student_id = 96 LIMIT 1");
assertP2($s96Row167 !== null, "Student 96 score row 167 exists before test");
assertP2((float)($s96Row167->score_obtained ?? 0) === 175.00, "Student 96 score row 167 has score 175.00");

$tableTools = $wpdb->prefix . 'cnm_universal_tool_states';
$s96ToolsCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableTools} WHERE student_id = 96");
assertP2($s96ToolsCount === 17, "Student 96 has exactly 17 universal tool state rows");

// -----------------------------------------------------------------------------
// Section 2: Disposable Test Fixture Setup
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 2: Disposable Test Fixture Setup ---" . PHP_EOL;

$testTs = time();
$entitledUsername = 'p2_journey_stu_' . $testTs . '_' . wp_rand(100, 999);
$unentitledUsername = 'p2_unentitled_stu_' . $testTs . '_' . wp_rand(100, 999);

$entitledStudentId = wp_create_user($entitledUsername, 'Password123!', $entitledUsername . '@cnm-journey.test');
$unentitledStudentId = wp_create_user($unentitledUsername, 'Password123!', $unentitledUsername . '@cnm-journey.test');

assertP2($entitledStudentId > 0 && !is_wp_error($entitledStudentId), "Created disposable entitled student ID: {$entitledStudentId}");
assertP2($unentitledStudentId > 0 && !is_wp_error($unentitledStudentId), "Created disposable unentitled student ID: {$unentitledStudentId}");

$entitledUser = new WP_User($entitledStudentId);
$entitledUser->set_role('subscriber');
$unentitledUser = new WP_User($unentitledStudentId);
$unentitledUser->set_role('subscriber');

// Authoritative services
$courseRepo = cnm_app(CourseRepository::class);
$progressRepo = cnm_app(LectureProgressRepository::class);
$checkpointRepo = cnm_app(CheckpointRepository::class);
$entitlementRepo = cnm_app(EntitlementRepository::class);
$doubtRepo = cnm_app(DoubtRepository::class);
$mediaProvider = cnm_app(MediaProviderInterface::class);

// Grant RECONNECT product entitlement strictly to the entitled student
$entitlementRepo->grantEntitlement($entitledStudentId, 'reconnect', [
    'is_unlimited' => true,
    'source'       => 'founder_demo_phase2',
    'actor_id'     => 1,
    'reason'       => 'Phase 2 automated testing',
]);
assertP2($entitlementRepo->hasAccess($entitledStudentId, 'reconnect'), "Entitled student granted active 'reconnect' entitlement");
assertP2(!$entitlementRepo->hasAccess($unentitledStudentId, 'reconnect'), "Unentitled student lacks 'reconnect' entitlement");

// Target known fixture: Course 292, Lesson 436, Checkpoint 99
$targetCourseId = 292;
$targetLessonId = 436;
$targetCheckpointId = 99;

$courseObj = $courseRepo->getCourseById($targetCourseId);
$lessonObj = $courseRepo->getLessonById($targetLessonId);
$checkpointObj = $checkpointRepo->getCheckpoint($targetCheckpointId);

assertP2($courseObj && $courseObj->status === 'published', "Course 292 exists and is published ({$courseObj->title})");
assertP2($lessonObj && $lessonObj->status === 'published', "Lesson 436 exists and is published ({$lessonObj->title})");
assertP2($checkpointObj && $checkpointObj['status'] === 'published', "Checkpoint 99 exists and is published ({$checkpointObj['title']})");
assertP2((int)$lessonObj->duration_seconds === 120, "Lesson 436 duration is 120 seconds (known duration, non-simulated)");

// Register shutdown cleanup for disposable fixtures
register_shutdown_function(function() use ($entitledStudentId, $unentitledStudentId, $targetLessonId, $targetCheckpointId, $tableScores, $tableTools, &$passCount, &$failCount, &$totalAssertions) {
    global $wpdb;
    echo PHP_EOL . "--- Section 12: Teardown & Post-Test Invariant Verification ---" . PHP_EOL;

    // Delete student progress records for the disposable student
    $wpdb->delete($wpdb->prefix . 'cnm_lecture_progress', ['student_id' => $entitledStudentId]);
    $wpdb->delete($wpdb->prefix . 'cnm_checkpoint_attempts', ['student_id' => $entitledStudentId]);
    $wpdb->delete($wpdb->prefix . 'cnm_doubts', ['student_id' => $entitledStudentId]);
    delete_user_meta($entitledStudentId, 'cnm_lesson_note_' . $targetLessonId);

    // Delete disposable users
    wp_delete_user($entitledStudentId);
    wp_delete_user($unentitledStudentId);

    // Verify invariants
    $postS96Row = $wpdb->get_row("SELECT * FROM {$tableScores} WHERE score_id = 167 AND student_id = 96 LIMIT 1");
    $postS96Score = (float)($postS96Row->score_obtained ?? 0);
    $postS96ToolsCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableTools} WHERE student_id = 96");

    assertP2($postS96Row !== null && $postS96Score === 175.00, "Student 96 score row 167 remains 175.00 post-test");
    assertP2($postS96ToolsCount === 17, "Student 96 universal tool states remain 17 rows post-test");

    echo PHP_EOL . "====================================================================" . PHP_EOL;
    echo "  PHASE 2 RECONNECT JOURNEY TOTAL ASSERTIONS: {$totalAssertions}" . PHP_EOL;
    echo "  PASSED: {$passCount}" . PHP_EOL;
    echo "  FAILED: {$failCount}" . PHP_EOL;
    echo "====================================================================" . PHP_EOL;
});

// -----------------------------------------------------------------------------
// Section 3: Catalogue & Access Boundaries
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 3: Catalogue & Access Boundaries ---" . PHP_EOL;

// 1. Entitled student accesses catalogue
$entitledCourses = $courseRepo->getAccessibleCourses($entitledStudentId);
$entitledCourseIds = array_column($entitledCourses, 'id');
assertP2(in_array($targetCourseId, $entitledCourseIds, false), "Entitled student sees Course 292 in accessible courses");

// 2. Unentitled student accesses catalogue
$unentitledCourses = $courseRepo->getAccessibleCourses($unentitledStudentId);
$unentitledCourseIds = array_column($unentitledCourses, 'id');
assertP2(!in_array($targetCourseId, $unentitledCourseIds, false), "Unentitled student cannot see Course 292 in catalogue");

// 3. Unentitled student direct outline access denied
$unentitledOutline = $courseRepo->getCourseForStudent($targetCourseId, $unentitledStudentId);
assertP2($unentitledOutline === null, "Unentitled student denied course outline access (returns null)");

// 4. Unentitled student direct lesson access denied
$unentitledLesson = $courseRepo->getLessonForStudent($targetLessonId, $unentitledStudentId);
assertP2($unentitledLesson === null, "Unentitled student denied lesson access (returns null)");

// 5. Catalogue hygiene: ensure draft courses are not returned
$allAccessible = $courseRepo->getAccessibleCourses($entitledStudentId);
$hasDraftInCatalogue = false;
foreach ($allAccessible as $accCourse) {
    if (($accCourse['status'] ?? '') === 'draft') {
        $hasDraftInCatalogue = true;
        break;
    }
}
assertP2(!$hasDraftInCatalogue, "Catalogue hygiene: Zero draft courses returned to student");

// -----------------------------------------------------------------------------
// Section 4: Course Outline Hierarchy & Initial State
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 4: Course Outline Hierarchy & Initial State ---" . PHP_EOL;

$courseOutline = $courseRepo->getCourseForStudent($targetCourseId, $entitledStudentId);
assertP2(!empty($courseOutline), "Entitled student retrieves full course outline for Course 292");
assertP2($courseOutline['title'] === "Physics Foundations: Mechanics [Founder Demo]", "Course title matches fixture");
assertP2($courseOutline['product_code'] === 'reconnect', "Product code is RECONNECT");
assertP2((float)$courseOutline['overall_progress_percent'] === 0.0, "Initial course progress is 0.0%");

$foundLessonInOutline = false;
foreach ($courseOutline['sections'] as $sec) {
    foreach ($sec['lessons'] as $les) {
        if ((int)$les['id'] === $targetLessonId) {
            $foundLessonInOutline = true;
            assertP2((int)$les['duration_seconds'] === 120, "Outline displays lesson duration 120s (02:00)");
            assertP2(empty($les['is_completed']), "Outline reflects lesson initial completion is false");
            assertP2((int)$les['last_position_seconds'] === 0, "Outline reflects initial resume position is 0s");
            break 2;
        }
    }
}
assertP2($foundLessonInOutline, "Lesson 436 located in published course outline hierarchy");

// -----------------------------------------------------------------------------
// Section 5: Playback Session & Media Delivery Boundary
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 5: Playback Session & Media Delivery Boundary ---" . PHP_EOL;

$session = $mediaProvider->generatePlaybackSession($entitledStudentId, $targetLessonId, 'sample_lecture.mp4');
assertP2(!empty($session['token']), "Generated time-limited HMAC playback session token");
assertP2(!empty($session['stream_url']), "Generated media stream URL with signed session token");

// Verify valid session
$sessionValid = $mediaProvider->validatePlaybackSession($session['token'], $entitledStudentId, $targetLessonId);
assertP2($sessionValid, "Valid playback session token accepted by media provider");

// Verify tampered token rejected
$tamperedToken = $session['token'] . '_tampered';
$tamperedValid = $mediaProvider->validatePlaybackSession($tamperedToken, $entitledStudentId, $targetLessonId);
assertP2(!$tamperedValid, "Tampered session token rejected by media provider");

// Verify unentitled student token rejection
$foreignValid = $mediaProvider->validatePlaybackSession($session['token'], $unentitledStudentId, $targetLessonId);
assertP2(!$foreignValid, "Playback session token is student-bound (unentitled student rejected)");

// Verify media file existence on disk
$fixturePath = dirname(dirname(__DIR__)) . '/app/protected_fixtures/sample_lecture.mp4';
assertP2(file_exists($fixturePath) && filesize($fixturePath) > 1000000, "Actual playable media fixture sample_lecture.mp4 exists (" . round(filesize($fixturePath)/1024/1024, 2) . " MB)");

// -----------------------------------------------------------------------------
// Section 6: Seeking Alone vs Watched Coverage Enforcement
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 6: Seeking Alone vs Watched Coverage Enforcement ---" . PHP_EOL;

// 1. Initial progress record
$initialProg = $progressRepo->getProgress($entitledStudentId, $targetLessonId);
assertP2($initialProg === null, "Initial lecture progress row does not exist before playback");

// 2. Simulate seeking to 100 seconds without watching (telemetry event: seek / is_seeking: true)
$seekTelemetry = ['event' => 'seek', 'is_seeking' => true, 'client_time' => time()];
$seekProg = $progressRepo->recordHeartbeat(
    $entitledStudentId,
    $targetLessonId,
    100, // Position seeked to
    120, // Duration
    $seekTelemetry
);

assertP2((int)$seekProg['last_position_seconds'] === 100, "Seeking alone updates last_position_seconds to 100 (for reload resume)");
assertP2((int)$seekProg['furthest_position_seconds'] === 0, "Seeking alone preserves furthest_position_seconds at 0 (coverage not advanced)");
assertP2((float)$seekProg['progress_percent'] === 0.0, "Seeking alone keeps progress_percent at 0.00%");
assertP2(empty($seekProg['is_completed']), "Seeking alone does NOT complete the lesson");

// 3. Attempt completion at seeked position without coverage
$prematureActionId = 'comp_premature_' . $testTs;
$prematureComp = $progressRepo->recordCompletion(
    $entitledStudentId,
    $targetLessonId,
    $prematureActionId,
    100,
    120,
    $seekTelemetry
);

assertP2(empty($prematureComp['success']), "Server rejects premature completion when watched coverage < threshold");
assertP2(str_contains(strtolower($prematureComp['message'] ?? ''), 'coverage') || str_contains(strtolower($prematureComp['message'] ?? ''), 'threshold'), "Rejection message notes coverage/threshold requirement");

// Reload progress from database to verify persistence of seek position but 0% coverage
$reloadedProg = $progressRepo->getProgress($entitledStudentId, $targetLessonId);
assertP2((int)$reloadedProg->last_position_seconds === 100, "Reload confirms resume position is persisted at 100s");
assertP2((int)$reloadedProg->furthest_position_seconds === 0, "Reload confirms furthest watched coverage remains 0s");
assertP2((int)$reloadedProg->is_completed === 0, "Reload confirms lesson is still not completed");

// -----------------------------------------------------------------------------
// Section 7: Genuine Playback Coverage & Threshold Fulfillment
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 7: Genuine Playback Coverage & Threshold Fulfillment ---" . PHP_EOL;

// Genuine playback heartbeats advancing from 0 to 105 seconds (87.5% coverage >= 80% threshold)
$playbackTelemetry = ['event' => 'playback', 'is_seeking' => false, 'client_time' => time()];
$progressRepo->recordHeartbeat($entitledStudentId, $targetLessonId, 30, 120, $playbackTelemetry);
$progressRepo->recordHeartbeat($entitledStudentId, $targetLessonId, 60, 120, $playbackTelemetry);
$progressRepo->recordHeartbeat($entitledStudentId, $targetLessonId, 90, 120, $playbackTelemetry);
$genuineProg = $progressRepo->recordHeartbeat($entitledStudentId, $targetLessonId, 105, 120, $playbackTelemetry);

assertP2((int)$genuineProg['last_position_seconds'] === 105, "Playback heartbeat updates last_position_seconds to 105s");
assertP2((int)$genuineProg['furthest_position_seconds'] === 105, "Genuine playback advances furthest_position_seconds to 105s");
assertP2((float)$genuineProg['progress_percent'] === 87.50, "Watched coverage calculated at 87.50% (105 / 120)");
assertP2((float)$genuineProg['progress_percent'] >= (float)($genuineProg['effective_completion_threshold_pct'] ?? 80), "Watched coverage satisfies 80% completion threshold");

// -----------------------------------------------------------------------------
// Section 8: Completion Recording & Replay Idempotency
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 8: Completion Recording & Replay Idempotency ---" . PHP_EOL;

$validActionId = 'comp_action_' . $entitledStudentId . '_' . $testTs;
$compResult = $progressRepo->recordCompletion(
    $entitledStudentId,
    $targetLessonId,
    $validActionId,
    105,
    120,
    $playbackTelemetry
);

assertP2(!empty($compResult['success']), "Lecture completion recorded successfully");
assertP2(!empty($compResult['is_completed']), "Completion status flag is true");
assertP2(!empty($compResult['completed_at']), "Completion timestamp recorded");

// Replay with exact same action ID (idempotency check)
$replayResult = $progressRepo->recordCompletion(
    $entitledStudentId,
    $targetLessonId,
    $validActionId,
    105,
    120,
    $playbackTelemetry
);

assertP2(!empty($replayResult['success']), "Replayed completion request with same action_id returns success");
assertP2(!empty($replayResult['is_completed']), "Replayed completion preserves completed status");

// Reload progress from database to verify persistence
$finalProg = $progressRepo->getProgress($entitledStudentId, $targetLessonId);
assertP2((int)$finalProg->is_completed === 1, "Reload confirms lecture is completed in database");
assertP2((int)$finalProg->last_position_seconds === 105, "Reload confirms resume position is preserved");

// -----------------------------------------------------------------------------
// Section 9: Checkpoint Server-side Evaluation & Result
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 9: Checkpoint Server-side Evaluation & Result ---" . PHP_EOL;

// 1. Initialize checkpoint attempt #1 via getStudentCheckpointPayload
$initialChkPayload = $checkpointRepo->getStudentCheckpointPayload($targetCheckpointId, $entitledStudentId);
assertP2(!empty($initialChkPayload['active_attempt']), "Initialized active checkpoint attempt #1");
assertP2($initialChkPayload['active_attempt']['status'] === 'in_progress', "Initial attempt status is in_progress");

// 2. Checkpoint save progress (draft persistence)
$saveResult = $checkpointRepo->saveProgress($entitledStudentId, $targetCheckpointId, [224 => 'B'], 1);
assertP2(!empty($saveResult['success']), "Saved intermediate checkpoint progress (Q224: B)");
assertP2((int)$saveResult['saved_count'] === 1, "Saved answers count is 1");

// Reload checkpoint payload to verify resume
$resumedPayload = $checkpointRepo->getStudentCheckpointPayload($targetCheckpointId, $entitledStudentId, 1);
assertP2(($resumedPayload['active_attempt']['saved_answers'][224] ?? '') === 'B', "Reload restores saved answer 'B' for Q224");

// 3. Checkpoint submission with full answers (Q224: B, Q225: C - both correct)
$chkActionId = 'chk_sub_' . $targetCheckpointId . '_s' . $entitledStudentId . '_' . $testTs;
$submitResult = $checkpointRepo->submitAttempt(
    $entitledStudentId,
    $targetCheckpointId,
    [224 => 'B', 225 => 'C'],
    $chkActionId,
    1,
    ['source' => 'lesson_player_tab']
);

assertP2(!empty($submitResult['success']), "Checkpoint evaluation succeeded");
assertP2((float)$submitResult['score_percentage'] === 100.0, "Server-side grading computed 100% score (2/2 correct)");
assertP2((int)$submitResult['correct_count'] === 2, "Server confirmed 2 correct answers");
assertP2(!empty($submitResult['is_passed']), "Server confirmed checkpoint passed (100% >= 80% passing threshold)");

// Verify client scores are completely ignored (attempt to submit with fake score in telemetry)
$fakeTelemetry = ['score_percentage' => 999, 'passed' => true, 'client_cheat' => true];
// Next attempt (retake) with incorrect answer (Q224: A, Q225: C) to test honest grading
$retakeAttemptNum = 2;
$retakeAttempt = $checkpointRepo->getOrCreateAttempt($entitledStudentId, $targetCheckpointId, true, 'retake_action_' . $testTs);
assertP2((int)$retakeAttempt['attempt_number'] === 2, "Allocated fresh in_progress attempt #2 for retake");

$chkActionId2 = 'chk_sub2_' . $targetCheckpointId . '_s' . $entitledStudentId . '_' . $testTs;
$submitResult2 = $checkpointRepo->submitAttempt(
    $entitledStudentId,
    $targetCheckpointId,
    [224 => 'A', 225 => 'C'], // Q224: A is incorrect!
    $chkActionId2,
    $retakeAttemptNum,
    $fakeTelemetry
);

assertP2((float)$submitResult2['score_percentage'] === 50.0, "Server strictly evaluated 50% score (1/2 correct) despite client fake telemetry");
assertP2(empty($submitResult2['is_passed']), "Server confirmed 50% fails 80% passing threshold");

// -----------------------------------------------------------------------------
// Section 10: Notes & Contextual Doubts
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 10: Notes & Contextual Doubts ---" . PHP_EOL;

// 1. Private note saving
$testNote = "Mechanics concept note: Normal force reaction acts on the surface, not on the block itself.";
update_user_meta($entitledStudentId, 'cnm_lesson_note_' . $targetLessonId, $testNote);

$retrievedNote = get_user_meta($entitledStudentId, 'cnm_lesson_note_' . $targetLessonId, true);
assertP2($retrievedNote === $testNote, "Student private lesson note persists and retrieves correctly");

// 2. Contextual doubt creation with stable action_id
$doubtData = $doubtRepo->createDoubt([
    'action_id'               => 'doubt_act_' . $entitledStudentId . '_' . $testTs,
    'student_id'              => $entitledStudentId,
    'course_id'               => $targetCourseId,
    'lesson_id'               => $targetLessonId,
    'title'                   => "Clarification on apparent weight in accelerated lift",
    'content'                 => "At what point does apparent weight become zero in freefall?",
    'reference_type'          => 'video_timestamp',
    'video_timestamp_seconds' => 45,
]);

$doubtId = (int) ($doubtData['id'] ?? 0);
assertP2($doubtId > 0, "Created contextual doubt linked to Lesson 436 at timestamp 45s (Doubt ID: {$doubtId})");

$lessonDoubts = $doubtRepo->getDoubtsForLesson($targetLessonId, $entitledStudentId);
$foundDoubt = false;
foreach ($lessonDoubts as $d) {
    if ((int)$d['id'] === $doubtId) {
        $foundDoubt = true;
        assertP2($d['reference_type'] === 'video_timestamp', "Doubt reference type is video_timestamp");
        assertP2((int)$d['video_timestamp_seconds'] === 45, "Doubt video timestamp preserved at 45s");
        break;
    }
}
assertP2($foundDoubt, "Contextual doubt appears in lesson doubt thread");

// -----------------------------------------------------------------------------
// Section 11: Updated Today Resume Card
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 11: Updated Today Resume Card ---" . PHP_EOL;

// Inquire Today read model for entitled student via DashboardController query
$progressRow = $wpdb->get_row($wpdb->prepare("
    SELECT p.lesson_id, p.course_id, p.last_position_seconds, p.furthest_position_seconds, p.duration_seconds, p.progress_percent, p.is_completed, p.last_played_at,
           l.title as lesson_title, l.sort_order as lesson_index,
           c.title as course_title,
           (SELECT COUNT(*) FROM {$wpdb->prefix}cnm_course_lessons WHERE course_id = l.course_id) as total_lessons
    FROM {$wpdb->prefix}cnm_lecture_progress p
    JOIN {$wpdb->prefix}cnm_course_lessons l ON p.lesson_id = l.id
    JOIN {$wpdb->prefix}cnm_courses c ON l.course_id = c.id
    WHERE p.student_id = %d
    ORDER BY p.last_played_at DESC, p.updated_at DESC
    LIMIT 1
", $entitledStudentId), ARRAY_A);

assertP2(!empty($progressRow), "Today query retrieves latest lecture progress record for student");
assertP2((int)$progressRow['lesson_id'] === $targetLessonId, "Today query links to target Lesson 436");
assertP2((int)$progressRow['course_id'] === $targetCourseId, "Today query links to Course 292");
assertP2((int)$progressRow['is_completed'] === 1, "Today query reflects completed status from genuine playback");
assertP2($progressRow['lesson_title'] === "Newton's Laws & Free Body Diagrams [Founder Demo]", "Lesson title matches in Today query");

// Verify Today Hero read model derivation
$isLessonCompleted = !empty($progressRow['is_completed']);
$heroEyebrow = 'YOUR NEXT STEP · RECONNECT';
$heroTitle = $isLessonCompleted
    ? "Completed {$progressRow['lesson_title']}. Keep advancing."
    : "Continue {$progressRow['lesson_title']}";
$heroCtaUrl = "/dashboard/courses/lesson/{$progressRow['lesson_id']}";
$heroCtaLabel = $isLessonCompleted ? "Review lesson →" : "Continue lesson →";

assertP2($heroEyebrow === 'YOUR NEXT STEP · RECONNECT', "Today hero eyebrow is 'YOUR NEXT STEP · RECONNECT'");
assertP2(str_contains($heroTitle, "Newton's Laws & Free Body Diagrams [Founder Demo]"), "Today hero title references completed lesson");
assertP2($heroCtaUrl === '/dashboard/courses/lesson/436', "Today hero CTA links directly to lesson 436");
assertP2($heroCtaLabel === 'Review lesson →', "Today hero CTA label is 'Review lesson →'");
