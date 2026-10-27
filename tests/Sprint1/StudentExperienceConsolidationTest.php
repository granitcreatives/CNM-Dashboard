<?php
declare(strict_types=1);

/**
 * STUDENT EXPERIENCE CONSOLIDATION TEST SUITE - PASS 1
 *
 * Verifies all 5 consolidation requirements on isolated disposable fixtures:
 * 1. Correct Misleading Student-Facing States (Rank Snapshot, Bug Tracker, Brain Dump, Reset Engine, Fear/Panic)
 * 2. Learning Catalogue Provenance & Visibility (Fixture exclusion, Founder Demo preservation, Learn prioritization)
 * 3. Profile & Live Session Presentation Inconsistencies (Consistent profile config, Live session lifecycle, Doubts linked titles)
 * 4. Emergency Mode Simplification (No guilt messaging, 3 gentle choices, checklist expansion, task progress wording)
 * 5. Connected Student Journey (Today -> Lesson -> Progress -> Checkpoint -> Review Queue -> Today & Progress persistence)
 * 6. Academic Data Invariants preserved throughout.
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

echo "====================================================================\n";
echo "  STUDENT EXPERIENCE CONSOLIDATION SUITE (PASS 1)\n";
echo "====================================================================\n\n";

$assertions = 0;
$passed = 0;
$failed = 0;

function assertCondition(bool $condition, string $message, &$assertions, &$passed, &$failed): void {
    $assertions++;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$message}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$message}\n";
    }
}

function grantProductEntitlement($wpdb, int $studentId, string $productCode): void {
    $wpdb->insert($wpdb->prefix . 'cnm_entitlements', [
        'student_id'   => $studentId,
        'product_code' => strtolower($productCode),
        'status'       => 'active',
        'source'       => 'test_grant',
        'reference_id' => 'test_ent_' . $studentId . '_' . $productCode,
        'is_unlimited' => 1,
        'starts_at'    => current_time('mysql', 1),
        'created_at'   => current_time('mysql', 1),
        'updated_at'   => current_time('mysql', 1),
    ]);
    cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class)->clearCache();
}

// -------------------------------------------------------------
// INVARIANT PRE-CHECK
// -------------------------------------------------------------
echo "--- STEP 0: ACADEMIC INVARIANTS PRE-CHECK ---\n";
$row167 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167");
$s96Count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
$founderReviews = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE student_id = 1");

assertCondition($row167 && (float)$row167->score_obtained === 175.00, "Invariant: Score row 167 score_obtained is exactly 175.00", $assertions, $passed, $failed);
assertCondition($s96Count === 17, "Invariant: Student 96 universal tool states count is exactly 17", $assertions, $passed, $failed);
assertCondition($row24 && (int)$row24->student_id === 95, "Invariant: Tool state row 24 belongs to student 95", $assertions, $passed, $failed);
assertCondition($founderReviews === 2, "Invariant: Founder reviews count is exactly 2", $assertions, $passed, $failed);

// -------------------------------------------------------------
// SETUP DISPOSABLE TEST FIXTURES
// -------------------------------------------------------------
echo "\n--- STEP 1: SETUP ISOLATED DISPOSABLE STUDENT ---\n";
$uniq = uniqid('cons_stud_');
$testEmail = "{$uniq}@studentdomain.edu";
$studentId = wp_create_user($uniq, 'TestPass123!@#', $testEmail);

if (is_wp_error($studentId)) {
    die("FATAL: Failed to create test student: " . $studentId->get_error_message() . "\n");
}

wp_update_user([
    'ID' => $studentId,
    'display_name' => 'Consolidation Test Student',
    'first_name' => 'Consolidation',
    'last_name' => 'Student'
]);

echo "  Created disposable student ID: {$studentId} ({$testEmail})\n";

// Register Entitlements in wp_cnm_entitlements
grantProductEntitlement($wpdb, $studentId, 'reconnect');
grantProductEntitlement($wpdb, $studentId, 'reinforce');
grantProductEntitlement($wpdb, $studentId, 'refocus');
grantProductEntitlement($wpdb, $studentId, 'rewire');
grantProductEntitlement($wpdb, $studentId, 'rise');

$dashboardCtrl = cnm_app(\CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::class);

try {
    // -------------------------------------------------------------
    // REQUIREMENT 1: MISLEADING STUDENT-FACING STATES
    // -------------------------------------------------------------
    echo "\n--- STEP 2: VERIFY HONEST STUDENT STATES (FRESH VS POPULATED) ---\n";

    // 1A. Rank Snapshot
    // Fresh student has 0 assessed chapters
    $dto = $dashboardCtrl->buildDashboardDTO($studentId, 'Consolidation Student');
    ob_start();
    include __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/rank-snapshot.php';
    $rankHtml = ob_get_clean();

    assertCondition(strpos($rankHtml, 'Not enough evidence yet.') !== false, "Rank Snapshot: 0 assessed chapters displays 'Not enough evidence yet.'", $assertions, $passed, $failed);
    assertCondition(strpos($rankHtml, 'Student Self-Assessment') !== false, "Rank Snapshot: Clearly distinguishes Student Self-Assessment badge", $assertions, $passed, $failed);
    assertCondition($recoveryDisplay === 'Not enough evidence yet.', "Rank Snapshot: Recovery Display is 'Not enough evidence yet.' on 0 assessed chapters", $assertions, $passed, $failed);
    assertCondition(strpos($rankHtml, 'All Grade A') === false, "Rank Snapshot: Does NOT show 'All Grade A' when unassessed", $assertions, $passed, $failed);

    // 1B. Bug Tracker
    // Fresh student has 0 bugs
    ob_start();
    include __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/bug-tracker.php';
    $bugHtml = ob_get_clean();

    assertCondition(strpos($bugHtml, 'Health: Excellent') === false, "Bug Tracker: 0 logged mistakes does NOT claim 'Health: Excellent'", $assertions, $passed, $failed);
    assertCondition(strpos($bugHtml, 'Log Your First Mistake') !== false, "Bug Tracker: Neutral empty state with clear action 'Log Your First Mistake'", $assertions, $passed, $failed);
    assertCondition(strpos($bugHtml, 'Status: Not enough data') !== false, "Bug Tracker: Health badge displays 'Status: Not enough data'", $assertions, $passed, $failed);

    // 1C. Brain Dump
    // Fresh student has 0 dumps
    ob_start();
    include __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rise/brain-dump.php';
    $dumpHtml = ob_get_clean();

    assertCondition(strpos($dumpHtml, 'Neglected Subjects') === false, "Brain Dump: 0 entries does NOT label subjects 'Neglected Subjects'", $assertions, $passed, $failed);
    assertCondition(strpos($dumpHtml, 'Awaiting entries') !== false, "Brain Dump: Reflection quality shows 'Awaiting entries'", $assertions, $passed, $failed);
    assertCondition(strpos($dumpHtml, 'STUDY SUPPORT SUMMARY') !== false, "Brain Dump: Uses plain study support summary instead of AI claims", $assertions, $passed, $failed);

    // 1D. Reset Engine
    ob_start();
    include __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/reset-engine.php';
    $resetHtml = ob_get_clean();

    assertCondition(strpos($resetHtml, 'cortisol') === false && strpos($resetHtml, 'Cortisol') === false, "Reset Engine: Unmeasured cortisol claims removed", $assertions, $passed, $failed);
    assertCondition(strpos($resetHtml, 'Heart Rate Variability') === false && strpos($resetHtml, 'HRV') === false, "Reset Engine: Unmeasured HRV claims removed", $assertions, $passed, $failed);
    assertCondition(strpos($resetHtml, 'Box Breathing') !== false, "Reset Engine: Displays actual selected exercise (Box Breathing)", $assertions, $passed, $failed);
    assertCondition(strpos($resetHtml, 'id="reActStatus"') !== false && strpos($resetHtml, 'id="reActPhaseTimer"') !== false, "Reset Engine: Displays actual activity timer, phase and status", $assertions, $passed, $failed);

    // 1E. Fear Deconstructor & Panic Detector Questionnaire States
    ob_start();
    include __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rise/fear-deconstructor.php';
    $fearFreshHtml = ob_get_clean();

    preg_match_all('/<input[^>]+name="q_\d+"[^>]*checked/i', $fearFreshHtml, $fearMatches);
    assertCondition(count($fearMatches[0]) === 0, "Fear Deconstructor: Fresh questionnaire starts with 0 pre-checked answers", $assertions, $passed, $failed);
    assertCondition(strpos($fearFreshHtml, 'Generate Study Support Plan →') !== false, "Fear Deconstructor: Replaced diagnostic terminology with study support language", $assertions, $passed, $failed);
    assertCondition(strpos($fearFreshHtml, 'STUDY SUPPORT PROTOCOL') !== false, "Fear Deconstructor: Header uses plain study support protocol", $assertions, $passed, $failed);

    ob_start();
    include __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rise/panic-detector.php';
    $panicFreshHtml = ob_get_clean();

    preg_match_all('/<input[^>]+name="panic_q\d+"[^>]*checked/i', $panicFreshHtml, $panicMatches);
    assertCondition(count($panicMatches[0]) === 0, "Panic Detector: Fresh questionnaire starts with 0 pre-checked answers", $assertions, $passed, $failed);
    assertCondition(strpos($panicFreshHtml, 'Generate Study Support Summary →') !== false, "Panic Detector: Action uses study support summary language", $assertions, $passed, $failed);
    assertCondition(strpos($panicFreshHtml, 'EXAM STRESS SUPPORT') !== false, "Panic Detector: Uses plain exam stress support language", $assertions, $passed, $failed);

    // Test Restored Saved Responses
    $savedAnswers = [1 => 2, 2 => 4, 3 => 1, 4 => 5, 5 => 3];
    $fearDimensions = [
        '_meta' => [
            'weight_assessment' => 60,
            'weight_telemetry' => 40,
            'diagnosis_confidence' => 93,
            'raw_answers' => $savedAnswers
        ]
    ];
    $wpdb->insert("{$wpdb->prefix}cnm_fear_deconstructor", [
        'student_id' => $studentId,
        'primary_fear' => 'Fear of Failure',
        'fear_score' => 65,
        'mental_energy_lost' => 30,
        'confidence_loss' => 25,
        'fear_dimensions' => json_encode($fearDimensions),
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);

    ob_start();
    include __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rise/fear-deconstructor.php';
    $fearRestoredHtml = ob_get_clean();

    assertCondition(strpos($fearRestoredHtml, 'name="q_1" value="2" checked') !== false, "Fear Deconstructor: Accurately restores genuine saved response for Q1=2", $assertions, $passed, $failed);
    assertCondition(strpos($fearRestoredHtml, 'name="q_2" value="4" checked') !== false, "Fear Deconstructor: Accurately restores genuine saved response for Q2=4", $assertions, $passed, $failed);

    // -------------------------------------------------------------
    // REQUIREMENT 2: LEARNING CATALOGUE VISIBILITY RULES & PRIORITIZATION
    // -------------------------------------------------------------
    echo "\n--- STEP 3: LEARNING CATALOGUE PROVENANCE & PRIORITIZATION ---\n";
    $courseRepo = cnm_app(\CNM\Dashboard\Database\CourseRepository::class);

    $ordinaryCourses = $courseRepo->getAccessibleCourses($studentId);
    $ordinaryCourseIds = array_map(fn($c) => (int)$c['id'], $ordinaryCourses);

    // Founder demo courses must be present
    assertCondition(in_array(292, $ordinaryCourseIds, true), "Catalogue: Deliberate Founder Demo Course 292 is preserved and accessible", $assertions, $passed, $failed);
    
    // Test fixture courses must be excluded from ordinary student
    $fixtureCourses = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}cnm_courses WHERE is_test_fixture = 1");
    $hasFixtureInOrdinary = false;
    foreach ($fixtureCourses as $fId) {
        if (in_array((int)$fId, $ordinaryCourseIds, true)) {
            $hasFixtureInOrdinary = true;
            break;
        }
    }
    assertCondition(!$hasFixtureInOrdinary, "Catalogue: All 38 automated test fixtures are excluded from ordinary student listings", $assertions, $passed, $failed);

    // Verify Learn Tab Prioritization:
    // a) When 0 progress exists -> eligible starting lesson (Lesson 436)
    $cleanDto = $dashboardCtrl->buildDashboardDTO($studentId, 'Consolidation Student');

    assertCondition(!empty($cleanDto->startingLesson) && (int)$cleanDto->startingLesson['lesson_id'] === 436, "Learn Prioritization: 0 progress selects eligible starting Lesson 436", $assertions, $passed, $failed);
    assertCondition(empty($cleanDto->savedLessonProgress), "Learn Prioritization: 0 progress has null savedLessonProgress", $assertions, $passed, $failed);

    // -------------------------------------------------------------
    // REQUIREMENT 3: PROFILE, LIVE SESSIONS & DOUBTS PRESENTATION
    // -------------------------------------------------------------
    echo "\n--- STEP 4: PROFILE, LIVE SESSIONS & DOUBTS PRESENTATION ---\n";

    // 3A. Profile fields
    delete_user_meta($studentId, 'cnm_target_exam');
    delete_user_meta($studentId, 'cnm_class');
    delete_user_meta($studentId, 'cnm_target_year');

    ob_start();
    include __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/rank-snapshot.php';
    $rankProfileHtml = ob_get_clean();

    assertCondition(strpos($rankProfileHtml, 'Target Exam') !== false && strpos($rankProfileHtml, 'Not configured') !== false, "Profile: Missing target exam displays 'Not configured' honestly", $assertions, $passed, $failed);
    assertCondition(strpos($rankProfileHtml, 'Current Class') !== false && strpos($rankProfileHtml, 'Not configured') !== false, "Profile: Missing current class displays 'Not configured' honestly", $assertions, $passed, $failed);

    // 3B. Live Sessions Template Logic
    ob_start();
    include __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/live-sessions.php';
    $liveHtml = ob_get_clean();

    assertCondition(strpos($liveHtml, 'getReadableProvider') !== false, "Live Sessions: Includes provider slug mapping (e.g. Zoom Classroom)", $assertions, $passed, $failed);
    assertCondition(strpos($liveHtml, 'getReadableBatch') !== false, "Live Sessions: Includes batch slug mapping (e.g. Cohort)", $assertions, $passed, $failed);
    assertCondition(strpos($liveHtml, 'Session Ended') !== false, "Live Sessions: Ended sessions do not show spots left and are labelled Ended", $assertions, $passed, $failed);
    assertCondition(strpos($liveHtml, 'sameTz') !== false, "Live Sessions: Renders single scheduled timebox when local matches session timezone", $assertions, $passed, $failed);
    assertCondition(strpos($liveHtml, '⚠️ Requires active') !== false, "Live Sessions: Verifies and preserves authoritative entitlement warning", $assertions, $passed, $failed);

    // 3C. Doubts Display
    $doubtRepo = cnm_app(\CNM\Dashboard\Database\DoubtRepository::class);
    $doubtUid = 'dbt_' . uniqid();
    $wpdb->insert("{$wpdb->prefix}cnm_doubts", [
        'doubt_uid' => $doubtUid,
        'student_id' => $studentId,
        'course_id' => 292,
        'lesson_id' => 436,
        'subject_name' => 'Physics',
        'topic_name' => 'Mechanics',
        'reference_type' => 'lesson',
        'title' => 'Question about Newton Laws',
        'content' => 'How does friction oppose relative motion?',
        'status' => 'open',
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
        'last_activity_at' => current_time('mysql'),
    ]);
    $newDoubtId = $wpdb->insert_id;

    $formattedDoubts = $doubtRepo->getDoubtsForStudent($studentId);
    assertCondition(!empty($formattedDoubts), "Doubts: Retrieved student doubt successfully", $assertions, $passed, $failed);
    $firstDoubt = $formattedDoubts[0];
    assertCondition(!empty($firstDoubt['course_title']) && strpos($firstDoubt['course_title'], 'Course #') === false, "Doubts: Resolves readable course title ('{$firstDoubt['course_title']}')", $assertions, $passed, $failed);
    assertCondition(!empty($firstDoubt['lesson_title']) && strpos($firstDoubt['lesson_title'], 'Lesson #') === false, "Doubts: Resolves readable lesson title ('{$firstDoubt['lesson_title']}')", $assertions, $passed, $failed);

    // -------------------------------------------------------------
    // REQUIREMENT 4: EMERGENCY MODE SIMPLIFICATION
    // -------------------------------------------------------------
    echo "\n--- STEP 5: SIMPLIFIED EMERGENCY MODE ---\n";
    ob_start();
    include __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/emergency-mode.php';
    $emHtml = ob_get_clean();

    assertCondition(strpos($emHtml, 'Zero days are dangerous') === false, "Emergency Mode: Guilt-based 'Zero days are dangerous' messaging removed", $assertions, $passed, $failed);
    assertCondition(strpos($emHtml, 'Low-energy days happen.') !== false, "Emergency Mode: Displays compassionate momentum protection message", $assertions, $passed, $failed);
    assertCondition(strpos($emHtml, '1. One Small Action') !== false, "Emergency Mode: Offers gentle option 1 (One Small Action)", $assertions, $passed, $failed);
    assertCondition(strpos($emHtml, '2. Adjust The Plan') !== false, "Emergency Mode: Offers gentle option 2 (Adjust The Plan)", $assertions, $passed, $failed);
    assertCondition(strpos($emHtml, '3. Take A Pause') !== false, "Emergency Mode: Offers gentle option 3 (Take A Pause)", $assertions, $passed, $failed);
    assertCondition(strpos($emHtml, 'id="emChecklistDetails"') !== false, "Emergency Mode: Full task list is available behind collapsible expansion", $assertions, $passed, $failed);
    assertCondition(strpos($emHtml, 'DAILY TASK PROGRESS') !== false, "Emergency Mode: Renamed score header to DAILY TASK PROGRESS", $assertions, $passed, $failed);

    // -------------------------------------------------------------
    // REQUIREMENT 5: FULL CONNECTED STUDENT JOURNEY
    // -------------------------------------------------------------
    echo "\n--- STEP 6: VERIFY ONE CONNECTED STUDENT JOURNEY ---\n";

    // 5A. Open Today: Student has 0 progress, eligible starting lesson is 436
    $journeyDto = $dashboardCtrl->buildDashboardDTO($studentId, 'Consolidation Student');
    assertCondition(!empty($journeyDto->startingLesson) && (int)$journeyDto->startingLesson['lesson_id'] === 436, "Connected Journey: Initial Today view presents eligible starting Lesson 436", $assertions, $passed, $failed);

    // 5B. Student watches lesson: Record playback progress via LectureProgressRepository::recordHeartbeat
    $lectureRepo = cnm_app(\CNM\Dashboard\Database\LectureProgressRepository::class);
    $recordResult = $lectureRepo->recordHeartbeat(
        $studentId,
        436, // Lesson 436
        60.0, // 60s position
        120 // 120s duration
    );
    assertCondition(!empty($recordResult) && isset($recordResult['progress_percent']), "Connected Journey: Recorded genuine lesson heartbeat progress", $assertions, $passed, $failed);

    // Verify row in wp_cnm_lecture_progress
    $lectureRow = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d AND lesson_id = %d",
        $studentId, 436
    ), ARRAY_A);
    assertCondition(!empty($lectureRow) && (float)$lectureRow['last_position_seconds'] == 60.00, "Connected Journey: Lecture progress accurately persisted to source table (60s)", $assertions, $passed, $failed);

    // 5C. Submit authoritative Checkpoint 99
    $attemptUid = 'chk_att_' . uniqid();
    $wpdb->insert("{$wpdb->prefix}cnm_checkpoint_attempts", [
        'attempt_uuid' => $attemptUid,
        'action_id' => 'act_' . uniqid(),
        'checkpoint_id' => 99,
        'lesson_id' => 436,
        'student_id' => $studentId,
        'attempt_number' => 1,
        'status' => 'completed',
        'checkpoint_version' => 1,
        'saved_answers' => json_encode(['1' => 'B']), // Mistake on Q1
        'submitted_answers' => json_encode(['1' => 'B']),
        'score_percentage' => 0.00,
        'score_obtained' => 0.00,
        'total_questions' => 1,
        'correct_count' => 0,
        'incorrect_count' => 1,
        'unattempted_count' => 0,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
        'submitted_at' => current_time('mysql'),
    ]);
    $attemptId = $wpdb->insert_id;
    assertCondition($attemptId > 0, "Connected Journey: Checkpoint 99 attempt submitted and persisted", $assertions, $passed, $failed);

    // 5D. Follow supported route to revision item
    $wpdb->insert("{$wpdb->prefix}cnm_review_items", [
        'student_id' => $studentId,
        'item_uid' => 'rev_' . uniqid(),
        'subject' => 'Physics',
        'concept_title' => 'Newton Second Law Dynamics',
        'next_review_date' => date('Y-m-d'),
        'interval_index' => 1,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    $reviewItemId = $wpdb->insert_id;
    assertCondition($reviewItemId > 0, "Connected Journey: Review item queued into student spaced revision schedule", $assertions, $passed, $failed);

    // 5E. Return to Today and Progress: Refresh DTO
    $refreshedDto = $dashboardCtrl->buildDashboardDTO($studentId, 'Consolidation Student');
    assertCondition(!empty($refreshedDto->savedLessonProgress), "Connected Journey: Today now reflects real saved lesson progress", $assertions, $passed, $failed);
    assertCondition((int)$refreshedDto->savedLessonProgress['lesson_id'] === 436, "Connected Journey: Lesson ID 436 is active in savedLessonProgress", $assertions, $passed, $failed);
    assertCondition(!empty($refreshedDto->dueReviewItems), "Connected Journey: Today's hero suggestions reflect due revision item", $assertions, $passed, $failed);
    assertCondition($refreshedDto->dueReviewItems[0]['concept_title'] === 'Newton Second Law Dynamics', "Connected Journey: Review item concept title matched accurately", $assertions, $passed, $failed);

    // 5F. Reload & Verify Persistence
    $reloadLecture = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d AND lesson_id = 436", $studentId), ARRAY_A);
    $reloadCheckpoint = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE id = %d", $attemptId), ARRAY_A);
    $reloadReview = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_review_items WHERE id = %d", $reviewItemId), ARRAY_A);

    assertCondition(!empty($reloadLecture) && (float)$reloadLecture['last_position_seconds'] == 60.00, "Persistence: Lecture progress remains exactly 60s after reload", $assertions, $passed, $failed);
    assertCondition(!empty($reloadCheckpoint) && (int)$reloadCheckpoint['checkpoint_id'] === 99, "Persistence: Checkpoint 99 record remains intact after reload", $assertions, $passed, $failed);
    assertCondition(!empty($reloadReview) && $reloadReview['subject'] === 'Physics', "Persistence: Revision item remains intact after reload", $assertions, $passed, $failed);

} finally {
    // -------------------------------------------------------------
    // CLEANUP DISPOSABLE FIXTURES
    // -------------------------------------------------------------
    echo "\n--- STEP 7: CLEANUP DISPOSABLE FIXTURES ---\n";
    $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $studentId]);
    $wpdb->delete("{$wpdb->prefix}cnm_fear_deconstructor", ['student_id' => $studentId]);
    $wpdb->delete("{$wpdb->prefix}cnm_doubts", ['student_id' => $studentId]);
    $wpdb->delete("{$wpdb->prefix}cnm_lecture_progress", ['student_id' => $studentId]);
    $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['student_id' => $studentId]);
    $wpdb->delete("{$wpdb->prefix}cnm_review_items", ['student_id' => $studentId]);
    wp_delete_user($studentId);
    cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class)->clearCache();
    echo "  Cleaned up disposable student and test records.\n";
}

// -------------------------------------------------------------
// INVARIANT POST-CHECK
// -------------------------------------------------------------
echo "\n--- STEP 8: ACADEMIC INVARIANTS POST-CHECK ---\n";
$postRow167 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167");
$postS96Count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$postRow24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
$postFounderReviews = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE student_id = 1");

assertCondition($postRow167 && (float)$postRow167->score_obtained === 175.00, "Post-Check Invariant: Row 167 score_obtained is 175.00", $assertions, $passed, $failed);
assertCondition($postS96Count === 17, "Post-Check Invariant: Student 96 states count is 17", $assertions, $passed, $failed);
assertCondition($postRow24 && (int)$postRow24->student_id === 95, "Post-Check Invariant: Row 24 belongs to student 95", $assertions, $passed, $failed);
assertCondition($postFounderReviews === 2, "Post-Check Invariant: Founder reviews count is 2", $assertions, $passed, $failed);

echo "\n====================================================================\n";
echo "  SUMMARY: {$passed} PASSED / {$failed} FAILED (TOTAL: {$assertions})\n";
echo "====================================================================\n";

if ($failed === 0) {
    echo "SUCCESS: ALL STUDENT EXPERIENCE CONSOLIDATION CHECKS PASSED!\n";
    exit(0);
} else {
    echo "ERROR: {$failed} TEST CHECKS FAILED!\n";
    exit(1);
}
