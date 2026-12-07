<?php
declare(strict_types=1);

/**
 * RECONNECT -> REINFORCE Integrated Learning Journey Test
 *
 * Verifies the complete end-to-end learning sequence:
 * 1. Admin publishes a RECONNECT concept lesson with video fixture, protected PDF resource, and learning checkpoint.
 * 2. Admin links its REINFORCE practice lesson (program compatibility, cross-linking metadata).
 * 3. Entitled student watches video, resumes from saved position, submits checkpoint, and opens linked practice lesson (subject to entitlement).
 * 4. Show resulting academic evidence in Learning Ledger and Student Dashboard using shared taxonomy and existing event contracts.
 * 5. Parent view shows permitted academic progress with sensitive psychological fields strictly redacted.
 * 6. Pre and Post invariant preservation across student records (Students 95 & 96).
 */

define('WP_USE_THEMES', false);
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\LectureProgressRepository;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\LearningLedgerRepository;
use CNM\Dashboard\Journey\JourneyEventNormalizer;
use CNM\Dashboard\Journey\JourneyEventFormatter;
use CNM\Dashboard\Journey\JourneyController;
use CNM\Dashboard\Services\OutboxWorkerService;
use CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService;
use CNM\Dashboard\App\Controllers\DashboardController;
use CNM\Dashboard\App\Controllers\CourseStudentController;
use CNM\Dashboard\App\Container;

global $wpdb;

$assertCount = 0;
function assertJourney(bool $condition, string $description): void {
    global $assertCount;
    $assertCount++;
    if (!$condition) {
        echo "X [FAIL] {$description}" . PHP_EOL;
        throw new RuntimeException("Assertion failed: {$description}");
    }
    echo "  [PASS] {$description}" . PHP_EOL;
}

echo PHP_EOL . "=================================================================" . PHP_EOL;
echo "  RECONNECT -> REINFORCE INTEGRATED LEARNING JOURNEY VERIFICATION" . PHP_EOL;
echo "=================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// PRE-INVARIANT VERIFICATION (Students 95 and 96)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Pre-Invariant Verification ---" . PHP_EOL;

$preS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$preS96Count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$preS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

assertJourney(!empty($preS96Score), "Student 96 score row 167 exists prior to test");
assertJourney((float)$preS96Score['score_obtained'] === 175.00, "Student 96 score is 175.00 prior to test");
assertJourney($preS96Count === 17, "Student 96 has exactly 17 tool states prior to test");
assertJourney(!empty($preS95Row24), "Student 95 tool state row 24 exists prior to test");

// Resolve DI Container & Services
$container   = Container::getInstance();
$courseRepo  = $container->make(CourseRepository::class);
$entRepo     = $container->make(EntitlementRepository::class);
$chkRepo     = $container->make(CheckpointRepository::class);
$progressRepo= $container->make(LectureProgressRepository::class);
$ledgerRepo  = $container->make(LearningLedgerRepository::class);
$outboxWorker= $container->make(OutboxWorkerService::class);
$formatter   = $container->make(JourneyEventFormatter::class);
$aggregator  = $container->make(DashboardAggregatorService::class);

$uidSuffix = substr(md5(uniqid('rrj', true)), 0, 8);

// -----------------------------------------------------------------------------
// SETUP: TEST USERS & ROLES
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Setting Up Test Users ---" . PHP_EOL;

$adminUname = 'adm_rrj_' . $uidSuffix;
$adminId = wp_create_user($adminUname, 'AdminPass123!', $adminUname . '@test.local');
$adminUser = new WP_User($adminId);
$adminUser->set_role('administrator');

$studentUname = 'stu_rrj_' . $uidSuffix;
$studentId = wp_create_user($studentUname, 'StudentPass123!', $studentUname . '@test.local');
$studentUser = new WP_User($studentId);
$studentUser->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);

$parentUname = 'par_rrj_' . $uidSuffix;
$parentId = wp_create_user($parentUname, 'ParentPass123!', $parentUname . '@test.local');
$parentUser = new WP_User($parentId);
$parentUser->set_role('parent');

$unentUname = 'unent_rrj_' . $uidSuffix;
$unentId = wp_create_user($unentUname, 'StudentPass123!', $unentUname . '@test.local');
$unentUser = new WP_User($unentId);
$unentUser->set_role('student');
update_user_meta($unentId, 'cnm_onboarding_completed', 1);

// Map Parent to Student in wp_cnm_parent_student_mappings
$tableMappings = $wpdb->prefix . 'cnm_parent_student_mappings';
$shareToken = 'tok_' . $uidSuffix;
$wpdb->insert($tableMappings, [
    'parent_id'         => $parentId,
    'student_id'        => $studentId,
    'relationship_type' => 'parent',
    'share_token'       => $shareToken,
    'created_at'        => current_time('mysql'),
]);

assertJourney($studentId > 0 && $adminId > 0 && $parentId > 0 && $unentId > 0, "Test users (admin, student, parent, unentitled) created successfully");

$reconnectCourseId = 0;
$reinforceCourseId = 0;
$conceptLessonId = 0;
$practiceLessonId = 0;
$checkpointId = 0;

try {
    // -------------------------------------------------------------------------
    // STEP 1: Admin Publishes RECONNECT Concept Lesson with Video, PDF & Checkpoint
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 1: Admin Publishes RECONNECT Concept Lesson ---" . PHP_EOL;

    wp_set_current_user($adminId);

    // 1A. Create RECONNECT Course
    $reconnectCourseId = $courseRepo->createCourse([
        'title'                   => "JEE Physics 2026: Mechanics Core [{$uidSuffix}]",
        'slug'                    => "jee-physics-mechanics-{$uidSuffix}",
        'product_code'            => 'reconnect',
        'status'                  => 'published',
        'completion_threshold_pct'=> 80,
    ]);
    assertJourney($reconnectCourseId > 0, "Admin created and published RECONNECT course #{$reconnectCourseId}");

    // 1B. Create Protected PDF file fixture
    $storageDir = dirname(dirname(__DIR__)) . '/app/protected_resources';
    if (!file_exists($storageDir)) {
        mkdir($storageDir, 0755, true);
    }
    $pdfFilename = "res_test_nl_fbd_concept_{$uidSuffix}.pdf";
    $pdfPath = $storageDir . '/' . $pdfFilename;
    file_put_contents($pdfPath, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 1/Kids[3 0 R]>>endobj\n3 0 obj<</Type/Page/MediaBox[0 0 612 792]>>endobj\nxref\n0 4\n0000000000 65535 f\n0000000009 00000 n\n0000000052 00000 n\n0000000108 00000 n\ntrailer<</Size 4/Root 1 0 R>>\nstartxref\n167\n%%EOF");

    // 1C. Create RECONNECT Concept Lesson with Video Fixture and Academic Taxonomy
    $conceptLessonId = $courseRepo->createLesson([
        'course_id'                => $reconnectCourseId,
        'title'                    => "Newton's Laws & Free Body Diagrams",
        'slug'                     => "newtons-laws-fbd-{$uidSuffix}",
        'media_provider'           => 'fixture',
        'media_reference'          => "fixture_playback_nl_fbd_{$uidSuffix}.mp4",
        'duration_seconds'         => 600,
        'completion_threshold_pct' => 80,
        'status'                   => 'published',
        'subject_id'               => 2, // Physics
        'topic_id'                 => 2, // Mechanics
        'sub_topic_id'             => 3, // Kinematics / Dynamics
        'resource_title'           => "Newton's Laws Reference & Derivations",
        'resource_filename'        => $pdfFilename,
        'resource_original_name'   => "newtons_laws_notes.pdf",
        'resource_filesize'        => filesize($pdfPath),
    ]);
    assertJourney($conceptLessonId > 0, "Admin created and published RECONNECT concept lesson #{$conceptLessonId} with fixture playback and PDF");

    // Verify Lesson Metadata
    $conceptMeta = $courseRepo->getLessonMeta($conceptLessonId);
    assertJourney((int)$conceptMeta['subject_id'] === 2, "Concept lesson metadata retains subject_id = 2 (Physics)");
    assertJourney((int)$conceptMeta['topic_id'] === 2, "Concept lesson metadata retains topic_id = 2 (Mechanics)");
    assertJourney((int)$conceptMeta['sub_topic_id'] === 3, "Concept lesson metadata retains sub_topic_id = 3 (Kinematics)");
    assertJourney($conceptMeta['resource_filename'] === $pdfFilename, "Concept lesson metadata references protected PDF file");

    // 1D. Create and Publish Checkpoint on RECONNECT Lesson
    $checkpoint = $chkRepo->createOrUpdateCheckpoint($conceptLessonId, [
        'title'              => "Mechanics Checkpoint: Free Body Mastery",
        'description'        => "Formative diagnostic on Newton's Laws and balance of forces.",
        'passing_percentage' => 70.00,
    ]);
    $checkpointId = (int) $checkpoint['id'];
    assertJourney($checkpointId > 0, "Admin created checkpoint #{$checkpointId} for concept lesson");

    // Add Checkpoint Questions with Shared Academic Taxonomy
    $questions = [
        [
            'question_text'     => "When the net external force acting on a body is zero, what is its acceleration?",
            'question_type'     => 'single_choice',
            'choices'           => [
                ['id' => 'a', 'text' => 'Zero (Constant velocity)'],
                ['id' => 'b', 'text' => '9.8 m/s^2 downwards'],
                ['id' => 'c', 'text' => 'Undefined'],
            ],
            'correct_choice_id' => 'a',
            'explanation'       => "Newton's First Law dictates that zero net force produces zero acceleration.",
            'subject_id'        => 2,
            'topic_id'          => 2,
            'sub_topic_id'      => 3,
            'sort_order'        => 1,
        ],
        [
            'question_text'     => "In an ideal Atwood machine with masses m1 > m2, what creates the net driving force?",
            'question_type'     => 'single_choice',
            'choices'           => [
                ['id' => 'a', 'text' => 'Tension in the cord'],
                ['id' => 'b', 'text' => '(m1 - m2) * g (Gravitational imbalance)'],
                ['id' => 'c', 'text' => '(m1 + m2) * g'],
            ],
            'correct_choice_id' => 'b',
            'explanation'       => "The difference in gravitational weight of the two masses provides the net accelerating force.",
            'subject_id'        => 2,
            'topic_id'          => 2,
            'sub_topic_id'      => 3,
            'sort_order'        => 2,
        ],
    ];

    $chkRepo->saveQuestions($checkpointId, $questions);
    $savedQuestions = $chkRepo->getQuestions($checkpointId);
    assertJourney(count($savedQuestions) === 2, "Admin saved 2 diagnostic questions tagged with shared academic taxonomy");
    $q1Id = (int) $savedQuestions[0]['id'];
    $q2Id = (int) $savedQuestions[1]['id'];

    $publishResult = $chkRepo->publishCheckpoint($checkpointId);
    assertJourney($publishResult['status'] === 'published', "Admin published checkpoint #{$checkpointId}");

    // -------------------------------------------------------------------------
    // STEP 2: Admin Links REINFORCE Practice Lesson
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 2: Admin Links REINFORCE Practice Lesson ---" . PHP_EOL;

    // 2A. Create REINFORCE Practice Course
    $reinforceCourseId = $courseRepo->createCourse([
        'title'                   => "JEE Physics 2026: Advanced Problem Solving [{$uidSuffix}]",
        'slug'                    => "jee-physics-reinforce-{$uidSuffix}",
        'product_code'            => 'reinforce',
        'status'                  => 'published',
        'completion_threshold_pct'=> 80,
    ]);
    assertJourney($reinforceCourseId > 0, "Admin created and published REINFORCE course #{$reinforceCourseId}");

    // 2B. Create REINFORCE Practice Lesson
    $practiceLessonId = $courseRepo->createLesson([
        'course_id'                => $reinforceCourseId,
        'title'                    => "FBD Problem Solving: Advanced Pulley Systems",
        'slug'                     => "fbd-practice-pulleys-{$uidSuffix}",
        'media_provider'           => 'fixture',
        'media_reference'          => "fixture_playback_pulley_practice_{$uidSuffix}.mp4",
        'duration_seconds'         => 450,
        'completion_threshold_pct' => 80,
        'status'                   => 'published',
        'subject_id'               => 2,
        'topic_id'                 => 2,
        'sub_topic_id'             => 3,
    ]);
    assertJourney($practiceLessonId > 0, "Admin created REINFORCE practice lesson #{$practiceLessonId}");

    // 2C. Link Practice Lesson to Concept Lesson (and vice versa)
    $courseRepo->updateLesson($conceptLessonId, [
        'linked_practice_lesson_id' => $practiceLessonId,
    ]);
    $courseRepo->updateLesson($practiceLessonId, [
        'linked_concept_lesson_id' => $conceptLessonId,
    ]);

    $conceptMetaUpdated = $courseRepo->getLessonMeta($conceptLessonId);
    $practiceMetaUpdated = $courseRepo->getLessonMeta($practiceLessonId);

    assertJourney((int)$conceptMetaUpdated['linked_practice_lesson_id'] === $practiceLessonId, "RECONNECT concept lesson links to REINFORCE practice lesson #{$practiceLessonId}");
    assertJourney((int)$practiceMetaUpdated['linked_concept_lesson_id'] === $conceptLessonId, "REINFORCE practice lesson links back to RECONNECT concept lesson #{$conceptLessonId}");

    // Cross-program validation: Attempting self-link throws InvalidArgumentException
    $invalidLinkedCaught = false;
    try {
        $courseRepo->updateLesson($conceptLessonId, [
            'linked_practice_lesson_id' => $conceptLessonId, // self link
        ]);
    } catch (\InvalidArgumentException $e) {
        $invalidLinkedCaught = true;
    }
    assertJourney($invalidLinkedCaught, "Self-linking lesson is strictly rejected by domain validation");

    // -------------------------------------------------------------------------
    // STEP 3: Entitled Student Watches, Resumes, Submits Checkpoint & Opens Linked Practice
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 3: Entitled Student Learning Journey ---" . PHP_EOL;

    // Grant student RECONNECT entitlement initially (NO REINFORCE entitlement yet)
    $entRepo->grantEntitlement($studentId, 'reconnect', [
        'source'       => 'test_fixture',
        'is_unlimited' => true,
    ]);
    assertJourney($entRepo->hasAccess($studentId, 'reconnect'), "Student #{$studentId} has active RECONNECT entitlement");
    assertJourney(!$entRepo->hasAccess($studentId, 'reinforce'), "Student #{$studentId} initially lacks REINFORCE entitlement");

    wp_set_current_user($studentId);

    // 3A. Student Loads Concept Lesson
    $lessonView = $courseRepo->getLessonForStudent($conceptLessonId, $studentId);
    assertJourney(!empty($lessonView), "Entitled student can access RECONNECT concept lesson");
    assertJourney(!empty($lessonView['linked_practice_lesson']), "Concept lesson includes linked practice lesson summary");
    assertJourney($lessonView['linked_practice_lesson']['is_accessible'] === false, "Linked practice lesson is_accessible=false because student lacks REINFORCE entitlement");

    // Unentitled student cannot access RECONNECT lesson
    $unentLessonView = $courseRepo->getLessonForStudent($conceptLessonId, $unentId);
    assertJourney($unentLessonView === null, "Unentitled student #{$unentId} is denied access to RECONNECT lesson (getLessonForStudent returns null)");

    // 3B. Protected PDF Resource Access Verification
    // Entitled student can access resource URL
    assertJourney(!empty($lessonView['resource_url']), "Protected PDF resource URL is generated for entitled student");
    assertJourney(file_exists($pdfPath), "Protected PDF file exists in secure storage");

    // 3C. Student Watches Video & Resumes Playback
    // Watch 300 seconds of 600s (50% progress, threshold is 80%)
    $progMid = $progressRepo->recordHeartbeat($studentId, $conceptLessonId, 300, 600);
    assertJourney((int)$progMid['last_position_seconds'] === 300, "Student recorded video progress at 300 seconds via heartbeat");
    assertJourney($progMid['is_completed'] === false, "Lesson is not yet completed at 50% (threshold: 80%)");
    assertJourney((float)$progMid['progress_percent'] === 50.00, "Progress percent recorded as 50.00%");

    // Verify resume state
    $resumeState = $progressRepo->getProgress($studentId, $conceptLessonId);
    assertJourney((int)$resumeState->last_position_seconds === 300, "Playback resume position verified at 300 seconds");

    // Resume and finish video to 540 seconds (90% progress >= 80% threshold)
    $watchFinAction = "act_watch_fin_{$uidSuffix}";
    $progFin = $progressRepo->recordCompletion($studentId, $conceptLessonId, $watchFinAction, 540, 600);
    assertJourney($progFin['success'] === true, "Student resumed and completed video at 540 seconds");
    assertJourney($progFin['is_completed'] === true, "Lesson marked completed upon crossing 80% threshold (at 90.0%)");

    // 3D. Checkpoint Pre-Submission Payload Inspection (Zero Answer Leakage)
    $initialAttempt = $chkRepo->getOrCreateAttempt($studentId, $checkpointId, false);
    assertJourney($initialAttempt['status'] === 'in_progress', "Initial attempt created in 'in_progress' status");

    $preSubmitPayload = $chkRepo->getStudentCheckpointPayload($checkpointId, $studentId);
    assertJourney(!empty($preSubmitPayload['questions']), "Student checkpoint payload contains questions");
    foreach ($preSubmitPayload['questions'] as $q) {
        assertJourney(!isset($q['correct_choice_id']), "Pre-submission question does NOT leak correct_choice_id");
        assertJourney(!isset($q['explanation']), "Pre-submission question does NOT leak explanation");
    }

    // 3E. Student Submits Checkpoint Answers
    $chkActionId = "act_chk_sub_{$uidSuffix}";
    $submittedAnswers = [
        $q1Id => 'a', // Correct
        $q2Id => 'b', // Correct
    ];
    $submitResult = $chkRepo->submitAttempt($studentId, $checkpointId, $submittedAnswers, $chkActionId, 1);

    assertJourney($submitResult['success'] === true, "Checkpoint attempt 1 submitted successfully");
    assertJourney($submitResult['is_passed'] === true, "Checkpoint evaluated as PASSED");
    assertJourney((float)$submitResult['score_percentage'] === 100.00, "Score is 100.00% (2/2 correct)");
    assertJourney($submitResult['correct_count'] === 2, "Correct count is 2");

    // Verify recommendation points to linked practice lesson
    assertJourney(!empty($submitResult['recommendation']), "Submission result includes top-level practice recommendation");
    assertJourney((int)$submitResult['recommendation']['lesson_id'] === $practiceLessonId, "Recommendation points to linked REINFORCE practice lesson #{$practiceLessonId}");
    assertJourney($submitResult['recommendation']['is_entitled'] === false, "Recommendation notes REINFORCE enrollment required (is_entitled=false)");

    // 3F. Student Attempts to Open Linked Practice Lesson Prior to REINFORCE Admission
    $blockedPractice = $courseRepo->getLessonForStudent($practiceLessonId, $studentId);
    assertJourney($blockedPractice === null, "Student is blocked from opening REINFORCE practice lesson before admission");

    // 3G. Student Acquires REINFORCE Entitlement (Simulated Admission / Enrollment)
    $entRepo->grantEntitlement($studentId, 'reinforce', [
        'source'       => 'test_admission',
        'is_unlimited' => true,
    ]);
    assertJourney($entRepo->hasAccess($studentId, 'reinforce'), "Student granted active REINFORCE entitlement");

    // Now student opens linked practice lesson
    $unlockedPractice = $courseRepo->getLessonForStudent($practiceLessonId, $studentId);
    assertJourney(!empty($unlockedPractice), "Student successfully opens linked REINFORCE practice lesson after entitlement");
    assertJourney((int)$unlockedPractice['id'] === $practiceLessonId, "Opened practice lesson matches expected ID");

    // Concept lesson view now reflects is_accessible = true
    $lessonViewAfter = $courseRepo->getLessonForStudent($conceptLessonId, $studentId);
    assertJourney($lessonViewAfter['linked_practice_lesson']['is_accessible'] === true, "Concept lesson cross-link badge updates to accessible (is_accessible=true)");

    // -------------------------------------------------------------------------
    // STEP 4: Show Academic Evidence in Student Dashboard & Learning Ledger
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 4: Academic Evidence in Student Dashboard & Learning Ledger ---" . PHP_EOL;

    // 4A. Verify Learning Ledger Events
    $tableLedger = $wpdb->prefix . 'cnm_learning_ledger';

    // Lecture Completed Event
    $lectureLedgerRow = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$tableLedger} WHERE student_id = %d AND event_type = 'LECTURE_COMPLETED' AND correlation_id = %s LIMIT 1",
        $studentId,
        $watchFinAction
    ), ARRAY_A);

    assertJourney(!empty($lectureLedgerRow), "Learning Ledger contains LECTURE_COMPLETED event");
    assertJourney($lectureLedgerRow['category'] === 'academic', "Lecture ledger category is 'academic'");
    assertJourney($lectureLedgerRow['importance'] === 'medium', "Lecture ledger importance is 'medium'");
    assertJourney((int)$lectureLedgerRow['visibility'] === JourneyEventNormalizer::VIS_ALL, "Lecture visibility is VIS_ALL (31)");

    $lecturePayload = json_decode($lectureLedgerRow['payload_json'], true);
    assertJourney((int)($lecturePayload['subject_id'] ?? 0) === 2, "Lecture ledger payload preserves subject_id = 2 (Physics)");
    assertJourney((int)($lecturePayload['topic_id'] ?? 0) === 2, "Lecture ledger payload preserves topic_id = 2 (Mechanics)");
    assertJourney((int)($lecturePayload['sub_topic_id'] ?? 0) === 3, "Lecture ledger payload preserves sub_topic_id = 3 (Kinematics)");
    assertJourney($lecturePayload['lesson_title'] === "Newton's Laws & Free Body Diagrams", "Lecture ledger payload includes lesson title");

    // Checkpoint Completed Event
    $chkLedgerRow = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$tableLedger} WHERE student_id = %d AND event_type = 'CHECKPOINT_COMPLETED' AND correlation_id = %s LIMIT 1",
        $studentId,
        $chkActionId
    ), ARRAY_A);

    assertJourney(!empty($chkLedgerRow), "Learning Ledger contains CHECKPOINT_COMPLETED event");
    assertJourney($chkLedgerRow['category'] === 'academic', "Checkpoint ledger category is 'academic'");
    assertJourney($chkLedgerRow['importance'] === 'medium', "Checkpoint ledger importance is 'medium'");
    assertJourney((float)$chkLedgerRow['score'] === 100.00, "Checkpoint ledger score is 100.00%");
    assertJourney((int)$chkLedgerRow['xp_earned'] === 0, "Checkpoint ledger xp_earned is 0 (no fabricated XP)");

    $chkPayload = json_decode($chkLedgerRow['payload_json'], true);
    assertJourney((int)($chkPayload['subject_id'] ?? 0) === 2, "Checkpoint ledger payload preserves subject_id = 2 (Physics)");
    assertJourney((int)($chkPayload['topic_id'] ?? 0) === 2, "Checkpoint ledger payload preserves topic_id = 2 (Mechanics)");
    assertJourney((int)($chkPayload['sub_topic_id'] ?? 0) === 3, "Checkpoint ledger payload preserves sub_topic_id = 3 (Kinematics)");

    // 4B. Run Outbox Worker to process downstream jobs (WhatsApp notifications, journey hooks)
    $workerResult = $outboxWorker->processBatch(10, 300);
    assertJourney($workerResult['succeeded'] >= 2, "Outbox worker processed lecture and checkpoint downstream jobs");

    // Verify staged WhatsApp notification contracts (clearly labelled staged/test only)
    $tableOutbox = $wpdb->prefix . 'cnm_outbox_events';
    $outboxRows = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$tableOutbox} WHERE student_id = %d AND status = 'completed'",
        $studentId
    ), ARRAY_A);
    assertJourney(count($outboxRows) >= 2, "Outbox events for student marked completed without errors");

    // Verify Idempotency of Learning Ledger (OutboxWorker did not insert duplicate rows)
    $totalLectureLedger = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$tableLedger} WHERE student_id = %d AND event_type = 'LECTURE_COMPLETED'",
        $studentId
    ));
    $totalChkLedger = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$tableLedger} WHERE student_id = %d AND event_type = 'CHECKPOINT_COMPLETED'",
        $studentId
    ));
    assertJourney($totalLectureLedger === 1, "Exactly one LECTURE_COMPLETED ledger row exists (idempotent)");
    assertJourney($totalChkLedger === 1, "Exactly one CHECKPOINT_COMPLETED ledger row exists (idempotent)");

    // 4C. Formatted Journey Timeline REST API Verification
    $journeyCtrl = $container->make(JourneyController::class);
    $restRequest = new WP_REST_Request('GET', '/cnm-dashboard/v2/journey');
    $restRequest->set_param('student_id', $studentId);
    $restResponse = $journeyCtrl->getTimeline($restRequest);

    assertJourney($restResponse->get_status() === 200, "Journey REST API returns HTTP 200");
    $journeyData = $restResponse->get_data();
    assertJourney($journeyData['success'] === true, "Journey API response reports success");
    assertJourney(!empty($journeyData['events']), "Journey API returns formatted events list");

    $eventTypesFound = array_column($journeyData['events'], 'event_type');
    assertJourney(in_array('LECTURE_COMPLETED', $eventTypesFound, true), "Journey timeline includes LECTURE_COMPLETED");
    assertJourney(in_array('CHECKPOINT_COMPLETED', $eventTypesFound, true), "Journey timeline includes CHECKPOINT_COMPLETED");

    // -------------------------------------------------------------------------
    // STEP 5: Parent View Shows Permitted Academic Progress with Sensitive Fields Redacted
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 5: Parent View Academic Progress & Redaction ---" . PHP_EOL;

    // 5A. Seed Sensitive Student Psychological Fields
    // Seed Brain Dump (private mental reflection)
    $tableDumps = $wpdb->prefix . 'cnm_brain_dumps';
    $wpdb->insert($tableDumps, [
        'student_id'      => $studentId,
        'reflection'      => 'Confidential student journal: feeling severe exam anxiety about mechanics.',
        'reflection_text' => 'Confidential student journal: feeling severe exam anxiety about mechanics.',
        'stress_level'    => 'High',
        'logged_at'       => current_time('mysql'),
    ]);

    // Seed cognitive bugs, panic detector, and fear deconstructor
    $wpdb->insert("{$wpdb->prefix}cnm_cognitive_bugs", [
        'student_id' => $studentId,
        'bug_title'  => 'Test friction bug',
        'category'   => 'Execution',
        'status'     => 'open',
        'logged_at'  => current_time('mysql'),
    ]);
    $wpdb->insert("{$wpdb->prefix}cnm_panic_trigger_detector", [
        'student_id'      => $studentId,
        'panic_score'     => 78,
        'primary_trigger' => 'Exam countdown',
        'created_at'      => current_time('mysql'),
    ]);
    $wpdb->insert("{$wpdb->prefix}cnm_fear_deconstructor", [
        'student_id'   => $studentId,
        'primary_fear' => 'Failing mechanics',
        'fear_score'   => 85,
    ]);

    // 5B. Query Dashboard Data as Parent Caller
    wp_set_current_user($parentId);
    $parentDto = $aggregator->getDashboardData($studentId, $parentId);

    // Verify Redaction on Sensitive Fields
    assertJourney($parentDto->cognitiveBugsCount === null, "Parent DTO strictly redacts cognitive_bugs_count (null)");
    assertJourney($parentDto->panicScore === null, "Parent DTO strictly redacts panic_score (null)");
    assertJourney($parentDto->fearCount === null, "Parent DTO strictly redacts fear_count (null)");
    assertJourney(empty($parentDto->recentBrainDumps), "Parent DTO strictly excludes private brain dump journals");
    assertJourney($parentDto->stressLevel === 'Unavailable', "Parent DTO does not expose student high-stress alert (Unavailable)");

    // 5C. Query Learning Ledger as Parent Caller via JourneyController
    $parentRestRequest = new WP_REST_Request('GET', '/cnm-dashboard/v2/journey');
    $parentRestRequest->set_param('student_id', $studentId);
    $parentRestResponse = $journeyCtrl->getTimeline($parentRestRequest);

    assertJourney($parentRestResponse->get_status() === 200, "Parent Journey REST query returns HTTP 200");
    $parentEvents = $parentRestResponse->get_data()['events'];

    // Verify Parent can see Academic events
    $parentEventTypes = array_column($parentEvents, 'event_type');
    assertJourney(in_array('CHECKPOINT_COMPLETED', $parentEventTypes, true), "Parent view contains CHECKPOINT_COMPLETED");
    assertJourney(in_array('LECTURE_COMPLETED', $parentEventTypes, true), "Parent view contains LECTURE_COMPLETED");

    // Verify Parent CANNOT see any private student reflection events
    assertJourney(!in_array('BRAIN_DUMP_WRITTEN', $parentEventTypes, true), "Parent view excludes BRAIN_DUMP_WRITTEN");
    assertJourney(!in_array('REWIRE_SESSION_LOGGED', $parentEventTypes, true), "Parent view excludes REWIRE_SESSION_LOGGED");

    // 5D. Parent HTML View Rendering
    $_GET['share_token'] = $shareToken;
    ob_start();
    $dashCtrl = $container->make(DashboardController::class);
    $dashCtrl->parentIndex();
    $parentHtml = ob_get_clean();

    assertJourney(str_contains($parentHtml, 'ACADEMIC PROGRESS &amp; LEARNING LEDGER') || str_contains($parentHtml, 'ACADEMIC PROGRESS & LEARNING LEDGER'), "Parent HTML contains Academic Progress & Learning Ledger section");
    assertJourney(str_contains($parentHtml, "Newton&#039;s Laws &amp; Free Body Diagrams") || str_contains($parentHtml, "Newton's Laws"), "Parent HTML displays completed concept lesson title");
    assertJourney(str_contains($parentHtml, "Mechanics Checkpoint: Free Body Mastery"), "Parent HTML displays completed checkpoint title");
    assertJourney(str_contains($parentHtml, "100%"), "Parent HTML displays student 100% checkpoint score");
    assertJourney(str_contains($parentHtml, "Physics") && str_contains($parentHtml, "Mechanics"), "Parent HTML displays shared academic taxonomy (Physics • Mechanics)");
    assertJourney(!str_contains($parentHtml, "Confidential student journal"), "Parent HTML strictly excludes private student journal reflections");

    // 5E. Security: Unmapped Parent Access Denied
    $unmappedParentUname = 'unmap_par_' . $uidSuffix;
    $unmappedParentId = wp_create_user($unmappedParentUname, 'ParentPass123!', $unmappedParentUname . '@test.local');
    $unmappedParentUser = new WP_User($unmappedParentId);
    $unmappedParentUser->set_role('parent');

    wp_set_current_user($unmappedParentId);
    $unmappedRestRequest = new WP_REST_Request('GET', '/cnm-dashboard/v2/journey');
    $unmappedRestRequest->set_param('student_id', $studentId);
    $unmappedRestResponse = $journeyCtrl->getTimeline($unmappedRestRequest);
    assertJourney($unmappedRestResponse->get_status() === 403, "Unmapped parent #{$unmappedParentId} is strictly denied access (HTTP 403)");

    wp_delete_user($unmappedParentId);

} finally {
    // -------------------------------------------------------------------------
    // CLEANUP FIXTURES
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Cleaning Up Fixtures ---" . PHP_EOL;

    if ($studentId > 0) {
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_lecture_progress", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_learning_ledger", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_brain_dumps", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_cognitive_bugs", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_panic_trigger_detector", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_fear_deconstructor", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_dashboard_snapshot", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['student_id' => $studentId]);
    }

    if ($checkpointId > 0) {
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_questions", ['checkpoint_id' => $checkpointId]);
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoints", ['id' => $checkpointId]);
    }

    if ($conceptLessonId > 0) {
        $courseRepo->deleteLesson($conceptLessonId);
        delete_option("cnm_lesson_meta_{$conceptLessonId}");
    }

    if ($practiceLessonId > 0) {
        $courseRepo->deleteLesson($practiceLessonId);
        delete_option("cnm_lesson_meta_{$practiceLessonId}");
    }

    if ($reconnectCourseId > 0) {
        $courseRepo->deleteCourse($reconnectCourseId);
    }

    if ($reinforceCourseId > 0) {
        $courseRepo->deleteCourse($reinforceCourseId);
    }

    // Delete PDF file
    if (isset($pdfPath) && file_exists($pdfPath)) {
        unlink($pdfPath);
    }

    // Delete test users
    if ($adminId > 0) wp_delete_user($adminId);
    if ($studentId > 0) wp_delete_user($studentId);
    if ($parentId > 0) wp_delete_user($parentId);
    if ($unentId > 0) wp_delete_user($unentId);
}

// -----------------------------------------------------------------------------
// POST-INVARIANT VERIFICATION (Students 95 and 96)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Post-Invariant Verification ---" . PHP_EOL;

$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$postS96Count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

assertJourney(!empty($postS96Score), "Student 96 score row 167 exists after test execution");
assertJourney((float)$postS96Score['score_obtained'] === 175.00, "Student 96 score preserved at 175.00");
assertJourney($postS96Count === 17, "Student 96 has exactly 17 tool states after test execution");
assertJourney(!empty($postS95Row24), "Student 95 tool state row 24 preserved after test execution");

echo PHP_EOL . "=================================================================" . PHP_EOL;
echo "  RECONNECT -> REINFORCE JOURNEY TEST PASSED ({$assertCount}/{$assertCount} ASSERTIONS)" . PHP_EOL;
echo "=================================================================" . PHP_EOL;
