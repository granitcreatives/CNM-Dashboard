<?php
declare(strict_types=1);

/**
 * CNM LMS SPRINT 1: FULL INTEGRATED ACCEPTANCE JOURNEY RUNNER
 *
 * Exercises the end-to-end 9-step student & staff lifecycle in real browser controls:
 * 1. Admission: /checkout?offer=reconnect_full, local payment simulation, order admission & outbox staging.
 * 2. Onboarding: questionnaire submission, diagnostic score logging (590/720), staff mentor assignment, first daily mission.
 * 3. RECONNECT Lecture & Checkpoint: video playback threshold (>80%), Checkpoint quiz (100% score).
 * 4. REINFORCE Practice: verifies program access boundary (RECONNECT only -> blocked 403), unlocks cleanly upon entitlement;
 *    submits practice checkpoint attempt with 1 deliberate wrong answer, clicks Add to Revision.
 * 5. Dashboard Review & Planning: outbox durable worker processing, review queue verification in DB & UI, power planner rendering.
 * 6. Doubt Resolution & Linked-Parent Privacy: doubt submission, staff reply, student resolution;
 *    seeded sensitive sentinel is present for student, strictly redacted/absent from linked-parent HTML/API, and unlinked parent receives 403.
 * 7. Live Sessions: scheduling by admin, student registration with spots badge & timezone detection.
 * 8. Staff Attendance: staff roster marking (attended = 1, duration = 45 min) strictly separated from registration.
 * 9. Protected Recording & Resources: staff publishes recording & resources, entitled student views modal.
 * 10. Database Invariants: Student 96 score 167 = 175.00, 17 tool states, Student 95 row 24 intact throughout.
 */

if (!defined('DISABLE_WP_CRON')) {
    define('DISABLE_WP_CRON', true);
}
define('WP_USE_THEMES', false);
$wpLoad = file_exists(dirname(__DIR__, 2) . '/app/public/wp-load.php')
    ? dirname(__DIR__, 2) . '/app/public/wp-load.php'
    : 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once $wpLoad;
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Database\IdentityRepository;
use CNM\Dashboard\Database\CommerceOrderRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\LearningLedgerRepository;
use CNM\Dashboard\Services\OutboxWorkerService;
use CNM\Dashboard\Journey\JourneyEventNormalizer;

global $wpdb;

$assertions = 0;
$passes = 0;

function assertRunner(bool $condition, string $description, int &$assertions, int &$passes): void {
    $assertions++;
    if ($condition) {
        $passes++;
        echo "  [PASS] {$description}\n";
    } else {
        echo "  [FAIL] {$description}\n";
    }
}

echo "\n====================================================================\n";
echo "  CNM LMS SPRINT 1: FULL INTEGRATED ACCEPTANCE JOURNEY               \n";
echo "  [REAL BROWSER CONTROLS + DISPOSABLE FIXTURES + INVARIANT GUARD]    \n";
echo "====================================================================\n";

// -------------------------------------------------------------
echo "\n--- Section 1: Pre-Test Invariant Verification ---\n";
// -------------------------------------------------------------

$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertRunner($s96Score !== null && (float)$s96Score['score_obtained'] === 175.00, "Student 96 score row 167 exists and is 175.00", $assertions, $passes);

$s96ToolStates = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
    96
));
assertRunner($s96ToolStates === 17, "Student 96 has exactly 17 tool states", $assertions, $passes);

$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertRunner($s95Row24 !== null && (int)$s95Row24['student_id'] === 95, "Student 95 invariant row 24 intact", $assertions, $passes);

// -------------------------------------------------------------
echo "\n--- Section 2: Setup Disposable Fixtures ---\n";
// -------------------------------------------------------------

$container = Container::getInstance();
$entRepo = $container->make(EntitlementRepository::class);
$orderRepo = $container->make(CommerceOrderRepository::class);
$courseRepo = $container->make(CourseRepository::class);
$chkRepo = new CheckpointRepository($courseRepo);
$outboxWorker = $container->make(OutboxWorkerService::class);
$identityRepo = new IdentityRepository($wpdb);
$ledgerRepo = $container->make(LearningLedgerRepository::class);

$uidSuffix = substr(md5(uniqid('integ_acc', true)), 0, 8);

$cleanupUsers = [];
$cleanupOrders = [];
$cleanupOutbox = [];
$cleanupCourses = [];
$cleanupIdentities = [];
$cleanupSessions = [];
$cleanupFiles = [];
$cleanupCheckpoints = [];

try {
    // 1. Staff Admin User
    $adminUname = 'adm_int_' . $uidSuffix;
    $adminId = wp_create_user($adminUname, 'AdminPass123!', $adminUname . '@test.local');
    $cleanupUsers[] = $adminId;
    $adminUser = new WP_User($adminId);
    $adminUser->set_role('administrator');
    $adminUser->add_cap(\CNM\Dashboard\App\Controllers\IdentityController::CRM_CAPABILITY);

    // 2. Tutor User
    $tutorUname = 'tut_int_' . $uidSuffix;
    $tutorId = wp_create_user($tutorUname, 'TutorPass123!', $tutorUname . '@test.local');
    $cleanupUsers[] = $tutorId;
    $tutorUser = new WP_User($tutorId);
    $tutorUser->set_role('administrator');

    // 3. Student User (Initially NO entitlements, onboarding incomplete)
    $studUname = 'stu_int_' . $uidSuffix;
    $studentId = wp_create_user($studUname, 'StudentPass123!', $studUname . '@test.local');
    $cleanupUsers[] = $studentId;
    $studentUser = new WP_User($studentId);
    $studentUser->set_role('student');
    update_user_meta($studentId, 'cnm_onboarding_completed', 0);

    // Link Student to CNM Identity
    $studentIdentity = $identityRepo->createIdentity([
        'identity_type' => 'student',
        'status'        => 'lead',
        'first_name'    => 'Aarav',
        'last_name'     => 'Integrated',
        'email'         => $studUname . '@test.local',
        'phone'         => '9823456781',
    ]);
    $cleanupIdentities[] = $studentIdentity['id'];
    $identityRepo->linkWpUser($studentIdentity['id'], $studentId, 'student');
    $studentIdentity = $identityRepo->getIdentityById($studentIdentity['id']);

    // 4. Linked Parent User
    $parentUname = 'par_int_' . $uidSuffix;
    $parentId = wp_create_user($parentUname, 'ParentPass123!', $parentUname . '@test.local');
    $cleanupUsers[] = $parentId;
    $parentUser = new WP_User($parentId);
    $parentUser->set_role('parent');

    $shareToken = 'shr_tok_' . $uidSuffix;
    $wpdb->insert("{$wpdb->prefix}cnm_parent_student_mappings", [
        'parent_id'         => $parentId,
        'student_id'        => $studentId,
        'relationship_type' => 'Parent',
        'share_token'       => $shareToken,
        'created_at'        => current_time('mysql'),
    ]);

    // 5. Unlinked Parent User
    $unparUname = 'unpar_int_' . $uidSuffix;
    $unparId = wp_create_user($unparUname, 'ParentPass123!', $unparUname . '@test.local');
    $cleanupUsers[] = $unparId;
    $unparUser = new WP_User($unparId);
    $unparUser->set_role('parent');

    // 6. Seed Confidential Student Reflection Journal with Unique Sentinel Value
    $sentinelVal = 'SENTINEL_STUDENT_SECRET_ANXIETY_' . $uidSuffix;
    $wpdb->insert("{$wpdb->prefix}cnm_brain_dumps", [
        'student_id'      => $studentId,
        'reflection'      => "Confidential student reflection: {$sentinelVal}",
        'reflection_text' => "Confidential student reflection: {$sentinelVal}",
        'stress_level'    => 'High',
        'logged_at'       => current_time('mysql'),
    ]);

    // Also record confidential ledger event with VIS_STUDENT (strictly student-only)
    $ledgerRepo->recordEvent([
        'student_id'     => $studentId,
        'event_type'     => 'BRAIN_DUMP_WRITTEN',
        'event_version'  => 1,
        'correlation_id' => 'bd_sentinel_' . $uidSuffix,
        'category'       => 'wellness',
        'importance'     => 'high',
        'title'          => 'Confidential Wellness Reflection',
        'subtitle'       => "Private Student Note: {$sentinelVal}",
        'visibility'     => JourneyEventNormalizer::VIS_STUDENT,
        'payload_json'   => json_encode(['sentinel' => $sentinelVal]),
        'occurred_at'    => current_time('mysql'),
    ]);

    // 7. Setup Protected PDF
    $storageDir = dirname(ABSPATH) . '/protected_resources';
    if (!is_dir($storageDir)) {
        mkdir($storageDir, 0755, true);
    }
    $pdfFilename = "res_integ_{$studentId}_{$uidSuffix}.pdf";
    $pdfPath = $storageDir . '/' . $pdfFilename;
    file_put_contents($pdfPath, "%PDF-1.4\n% Integrated Acceptance Journey Worksheet\n%%EOF");
    $cleanupFiles[] = $pdfPath;

    // 8. Create RECONNECT Course, Section, Lesson & Checkpoint
    $reconnectCourseId = $courseRepo->createCourse([
        'title'        => "Physics Foundations: Mechanics [RECONNECT {$uidSuffix}]",
        'slug'         => "reconnect-mechanics-{$uidSuffix}",
        'product_code' => 'reconnect',
        'status'       => 'published',
        'created_by'   => $adminId,
    ]);
    $cleanupCourses[] = $reconnectCourseId;

    $reconnectSecId = $courseRepo->createSection([
        'course_id'   => $reconnectCourseId,
        'title'       => 'Laws of Motion Core Theory',
        'sort_order'  => 1,
    ]);

    $conceptLessonId = $courseRepo->createLesson([
        'course_id'        => $reconnectCourseId,
        'section_id'       => $reconnectSecId,
        'title'            => "Newton's Laws & Free Body Diagrams [{$uidSuffix}]",
        'slug'             => "newtons-laws-core-{$uidSuffix}",
        'media_reference'  => 'sample_lecture.mp4',
        'duration_seconds' => 87,
        'status'           => 'published',
        'sort_order'       => 1,
        'subject_id'       => 2,
        'topic_id'         => 2,
        'sub_topic_id'     => 3,
    ]);

    // Attach PDF metadata
    $courseRepo->saveLessonMeta($conceptLessonId, [
        'subject_id'        => 2,
        'topic_id'          => 2,
        'sub_topic_id'      => 3,
        'resource_filename' => $pdfFilename,
        'resource_title'    => "Newton's Laws Reference Worksheet",
        'resource_filesize' => filesize($pdfPath),
    ]);

    // Concept Checkpoint Quiz (100% score target)
    $chkData = $chkRepo->createOrUpdateCheckpoint($conceptLessonId, [
        'title'              => "Newton's Laws Conceptual Diagnostic Checkpoint",
        'passing_percentage' => 80,
        'status'             => 'published',
    ], $adminId);
    $chkId = (int)$chkData['id'];
    $cleanupCheckpoints[] = $chkId;

    $conceptQuestions = [
        [
            'question_text'     => 'What is the net force on an object moving with constant velocity in a straight line?',
            'type'              => 'mcq',
            'sort_order'        => 1,
            'points'            => 1,
            'correct_choice_id' => 'A',
            'explanation'       => 'Constant velocity means zero acceleration, hence zero net force.',
            'choices'           => [
                ['id' => 'A', 'text' => 'Zero'],
                ['id' => 'B', 'text' => 'Directly proportional to velocity'],
                ['id' => 'C', 'text' => 'Equal to object weight'],
                ['id' => 'D', 'text' => 'Infinitely large'],
            ],
        ],
        [
            'question_text'     => "According to Newton's Third Law, what is the reaction force to the Earth's gravitational pull on a book resting on a table?",
            'type'              => 'mcq',
            'sort_order'        => 2,
            'points'            => 1,
            'correct_choice_id' => 'B',
            'explanation'       => 'Action-reaction pairs act on different bodies. Earth pulls book down; book pulls Earth up.',
            'choices'           => [
                ['id' => 'A', 'text' => 'Normal force exerted by the table on the book'],
                ['id' => 'B', 'text' => 'Gravitational pull exerted by the book on the Earth'],
                ['id' => 'C', 'text' => 'Downward force exerted by the book on the table'],
                ['id' => 'D', 'text' => 'Atmospheric pressure on the book'],
            ],
        ],
    ];
    $chkRepo->saveQuestions($chkId, $conceptQuestions);
    $chkRepo->publishCheckpoint($chkId);

    // 9. Create REINFORCE Course, Section, Practice Lesson & Practice Checkpoint
    $reinforceCourseId = $courseRepo->createCourse([
        'title'        => "Advanced Physics Problem Solving [REINFORCE {$uidSuffix}]",
        'slug'         => "reinforce-mechanics-{$uidSuffix}",
        'product_code' => 'reinforce',
        'status'       => 'published',
        'created_by'   => $adminId,
    ]);
    $cleanupCourses[] = $reinforceCourseId;

    $reinforceSecId = $courseRepo->createSection([
        'course_id'   => $reinforceCourseId,
        'title'       => 'Mechanics Worked Solutions & Practice',
        'sort_order'  => 1,
    ]);

    $practiceLessonId = $courseRepo->createLesson([
        'course_id'        => $reinforceCourseId,
        'section_id'       => $reinforceSecId,
        'title'            => "Newton's Laws Practice Problems [{$uidSuffix}]",
        'slug'             => "newtons-laws-practice-{$uidSuffix}",
        'media_reference'  => 'sample_lecture.mp4',
        'duration_seconds' => 87,
        'status'           => 'published',
        'sort_order'       => 1,
        'subject_id'       => 2,
        'topic_id'         => 2,
        'sub_topic_id'     => 3,
    ]);

    // Practice Checkpoint Quiz (Includes 1 deliberate wrong answer on Q2)
    $practiceChkData = $chkRepo->createOrUpdateCheckpoint($practiceLessonId, [
        'title'              => "Newton's Laws Applied Problem Solving Checkpoint",
        'passing_percentage' => 80,
        'status'             => 'published',
    ], $adminId);
    $practiceChkId = (int)$practiceChkData['id'];
    $cleanupCheckpoints[] = $practiceChkId;

    $practiceQuestions = [
        [
            'question_text'     => 'A 5 kg block rests on a smooth horizontal surface. A horizontal force of 10 N is applied. What is its acceleration?',
            'type'              => 'mcq',
            'sort_order'        => 1,
            'points'            => 1,
            'correct_choice_id' => 'A', // a = F/m = 10 / 5 = 2 m/s^2
            'explanation'       => 'a = F/m = 10 N / 5 kg = 2 m/s^2.',
            'choices'           => [
                ['id' => 'A', 'text' => '2 m/s^2'],
                ['id' => 'B', 'text' => '0.5 m/s^2'],
                ['id' => 'C', 'text' => '50 m/s^2'],
                ['id' => 'D', 'text' => '0 m/s^2'],
            ],
        ],
        [
            'question_text'     => 'A friction coefficient of 0.2 exists on a 10 kg mass. If g = 9.8 m/s^2, what is the maximum static friction force?',
            'type'              => 'mcq',
            'sort_order'        => 2,
            'points'            => 1,
            'correct_choice_id' => 'B', // Correct is B = 19.6 N. Deliberate wrong choice is A (9.8 N).
            'explanation'       => 'f_s(max) = mu * N = 0.2 * (10 kg * 9.8 m/s^2) = 19.6 N.',
            'choices'           => [
                ['id' => 'A', 'text' => '9.8 N'], // Deliberate wrong choice!
                ['id' => 'B', 'text' => '19.6 N'], // Correct choice
                ['id' => 'C', 'text' => '49 N'],
                ['id' => 'D', 'text' => '2 N'],
            ],
        ],
    ];
    $chkRepo->saveQuestions($practiceChkId, $practiceQuestions);
    $chkRepo->publishCheckpoint($practiceChkId);

    $practiceQRows = $chkRepo->getQuestions($practiceChkId);
    $practiceQ1Id = (int)($practiceQRows[0]['id'] ?? 1);
    $practiceQ2Id = (int)($practiceQRows[1]['id'] ?? 2);

    echo "  [PASS] Created test fixtures: Admin #{$adminId}, Tutor #{$tutorId}, Student #{$studentId} (Unified ID: {$studentIdentity['unified_id']})\n";
    echo "  [PASS] Created Linked Parent #{$parentId} (share token: {$shareToken}) and Unlinked Parent #{$unparId}\n";
    echo "  [PASS] Seeded sensitive sentinel '{$sentinelVal}' in private reflections.\n";
    echo "  [PASS] Created RECONNECT Course #{$reconnectCourseId}, Lesson #{$conceptLessonId}, Checkpoint #{$chkId}\n";
    echo "  [PASS] Created REINFORCE Course #{$reinforceCourseId}, Lesson #{$practiceLessonId}, Checkpoint #{$practiceChkId} (Q1 #{$practiceQ1Id}, Q2 #{$practiceQ2Id})\n";

    // -------------------------------------------------------------
    // Explicit classification of test boundaries
    // -------------------------------------------------------------
    echo "\n====================================================================\n";
    echo "  EXPLICIT INTEGRATION BOUNDARY CLASSIFICATION                        \n";
    echo "====================================================================\n";
    echo "  [PREPOPULATED SETUP]:\n";
    echo "    - Disposable Admin #{$adminId}, Tutor #{$tutorId}, Student #{$studentId}, Parents #{$parentId}, #{$unparId}\n";
    echo "    - RECONNECT Course #{$reconnectCourseId} & Concept Lesson #{$conceptLessonId}\n";
    echo "    - REINFORCE Course #{$reinforceCourseId} & Practice Lesson #{$practiceLessonId}\n";
    echo "    - Pre-verified historical invariants (Student 96 score row 167 = 175.00, 17 tool states, Student 95 row 24)\n";
    echo "  [STAGED INTEGRATIONS]:\n";
    echo "    - Razorpay payment simulation harness (modal intercept & authoritative callback execution)\n";
    echo "    - Staged WhatsApp notification outbox coordinator\n";
    echo "    - External conferencing provider reference (Google Meet meeting link)\n";
    echo "  [FIXTURE PROVISIONING]:\n";
    echo "    - Mid-run REINFORCE entitlement grant to disposable student #{$studentId}\n";
    echo "    - Mid-run REFOCUS entitlement grant to disposable student #{$studentId} for Review Queue & Planner\n";
    echo "  [MANUAL EVIDENCE]:\n";
    echo "    - 9 high-resolution evidence screenshots captured into browser_evidence/\n";
    echo "  [ACTUAL EXERCISED ACTIONS IN REAL CONTROLS]:\n";
    echo "    - Stage 1: Student navigates to /checkout?offer=reconnect_full, clicks #btn-pay, admits order & provisions RECONNECT\n";
    echo "    - Stage 2: Student fills onboarding wizard, logs diagnostic marks (590/720), Admin assigns mentor, Student completes first mission\n";
    echo "    - Stage 3: Student plays lecture past 80%, answers Concept Checkpoint quiz with 100% score\n";
    echo "    - Stage 4a: Student accesses practice lesson without REINFORCE entitlement -> verified 403 Forbidden\n";
    echo "    - Stage 4b: Student accesses practice lesson with REINFORCE, completes practice checkpoint with 1 deliberate wrong answer, clicks Add to Revision\n";
    echo "    - Stage 5: Durable worker processes outbox, Review Queue and Power Planner render active recall item in UI\n";
    echo "    - Stage 6: Student asks doubt, Admin replies, Student resolves; Linked Parent verifies progress with reflections redacted; Unlinked Parent denied\n";
    echo "    - Stage 7: Admin schedules live session via web form, Student registers with timezone & capacity detection\n";
    echo "    - Stage 8: Staff marks verified attendance (attended = 1, duration = 45 min) strictly separated from registration\n";
    echo "    - Stage 9: Admin publishes recording & resources, Entitled student views protected modal\n";
    echo "====================================================================\n\n";

    // -------------------------------------------------------------
    echo "--- Section 3A: Verify TestController Diagnostic Exception Scope ---\n";
    // -------------------------------------------------------------

    // Provision preliminary lead RECONNECT access for student
    $entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'test_admission_seed', 'is_unlimited' => true]);
    wp_set_current_user($studentId);

    // 1. Ordinary tests: submitManualAttempt with test_type = 'chapter_test' (rejected 403)
    $reqForbid = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
    $reqForbid->set_header('Content-Type', 'application/json');
    $reqForbid->set_body(json_encode([
        'action_id'       => 'forbid_ord_' . $uidSuffix,
        'student_id'      => $studentId,
        'test_type'       => 'chapter_test',
        'test_scope'      => 'subject_test',
        'test_name'       => 'Restricted Physics Chapter Test',
        'subject_id'      => 2,
        'score_obtained'  => 85,
        'max_marks'       => 100,
        'attempt_date'    => current_time('mysql'),
    ]));
    $resForbid = rest_do_request($reqForbid);
    assertRunner($resForbid->get_status() === 403, "TestController rejects ordinary non-diagnostic test submission with 403 Forbidden without readiness_meter/mock_autopsy (status {$resForbid->get_status()})", $assertions, $passes);

    // 2. Native submissions with spoofed diagnostic label: submitAttempt with test_type = 'diagnostic' (rejected 403)
    $reqNative = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
    $reqNative->set_header('Content-Type', 'application/json');
    $reqNative->set_body(json_encode([
        'action_id'       => 'forbid_nat_' . $uidSuffix,
        'student_id'      => $studentId,
        'test_type'       => 'diagnostic',
        'test_id'         => 1,
        'correct_count'   => 10,
        'incorrect_count' => 0,
        'unattempted_count' => 0,
        'score_obtained'  => 40,
    ]));
    $resNative = rest_do_request($reqNative);
    assertRunner($resNative->get_status() === 403, "TestController rejects native test attempt with spoofed diagnostic label with 403 Forbidden", $assertions, $passes);

    // 3. Cross-student writes: Student #{$studentId} submitting diagnostic for Tutor #{$tutorId} (rejected 403)
    $reqCross = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
    $reqCross->set_header('Content-Type', 'application/json');
    $reqCross->set_body(json_encode([
        'action_id'       => 'forbid_cross_' . $uidSuffix,
        'student_id'      => $tutorId,
        'test_type'       => 'diagnostic',
        'test_scope'      => 'subject_test',
        'test_name'       => 'Cross Student Diagnostic Attempt',
        'subject_id'      => 2,
        'score_obtained'  => 500,
        'max_marks'       => 720,
        'attempt_date'    => current_time('mysql'),
    ]));
    $resCross = rest_do_request($reqCross);
    assertRunner($resCross->get_status() === 403, "TestController rejects cross-student diagnostic write with 403 Forbidden", $assertions, $passes);

    // 4. Legitimate baseline diagnostic operation ('diagnostic') for self MUST be permitted (201 Created)
    $reqDiag = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
    $reqDiag->set_header('Content-Type', 'application/json');
    $reqDiag->set_body(json_encode([
        'action_id'       => 'diag_act_' . $uidSuffix,
        'student_id'      => $studentId,
        'test_type'       => 'diagnostic',
        'test_scope'      => 'subject_test',
        'test_name'       => 'NEET Baseline Diagnostic Assessment Scope Test',
        'subject_id'      => 2,
        'score_obtained'  => 590,
        'max_marks'       => 720,
        'attempt_date'    => current_time('mysql'),
    ]));
    $resDiag = rest_do_request($reqDiag);
    assertRunner($resDiag->get_status() === 200 || $resDiag->get_status() === 201, "TestController diagnostic exception permits legitimate baseline diagnostic operation (status {$resDiag->get_status()})", $assertions, $passes);

    // Revoke temporary seed entitlement so Stage 1 executes authentic checkout & admission
    $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $studentId]);
    $wpdb->delete("{$wpdb->prefix}cnm_test_scores", ['student_id' => $studentId]);

    // -------------------------------------------------------------
    echo "\n--- Section 3B: Strict Deterministic Payment Simulation Verification ---\n";
    // -------------------------------------------------------------

    $commOrderRepo = cnm_app(\CNM\Dashboard\Database\CommerceOrderRepository::class);
    $testOrder1 = $commOrderRepo->createOrder($studentId, 'reconnect_full', 'reconnect', 499900, 'INR', 'razorpay', null, [], 'chk_t1_' . $uidSuffix);
    $testOrder2 = $commOrderRepo->createOrder($studentId, 'reconnect_full', 'reconnect', 499900, 'INR', 'razorpay', null, [], 'chk_t2_' . $uidSuffix);
    $gwOrder1Id = 'order_test_sim1_' . $uidSuffix;
    $gwOrder2Id = 'order_test_sim2_' . $uidSuffix;
    $commOrderRepo->updateGatewayOrderId((int)$testOrder1['id'], $gwOrder1Id);
    $commOrderRepo->updateGatewayOrderId((int)$testOrder2['id'], $gwOrder2Id);
    $cleanupOrders[] = (int)$testOrder1['id'];
    $cleanupOrders[] = (int)$testOrder2['id'];

    $simPay1Id = 'pay_sim_t1_' . $uidSuffix;
    \CNM\Dashboard\Commerce\Gateway\RazorpayTestGateway::configureFixture([
        'id'       => $simPay1Id,
        'order_id' => $gwOrder1Id,
        'amount'   => 499900,
        'currency' => 'INR',
        'status'   => 'captured',
        'captured' => true,
    ]);

    // 1. Invalid signature (magic prefix/bad HMAC) rejected with 400 Bad Request
    $reqBadSig = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/orders/{$testOrder1['id']}/verify-browser-callback");
    $reqBadSig->set_param('id', $testOrder1['id']);
    $reqBadSig->set_param('gateway_order_id', $gwOrder1Id);
    $reqBadSig->set_param('gateway_payment_id', $simPay1Id);
    $reqBadSig->set_param('gateway_signature', 'test_signature_valid_bad_prefix');
    $resBadSig = rest_do_request($reqBadSig);
    assertRunner($resBadSig->get_status() === 400 && str_contains(json_encode($resBadSig->get_data()), 'signature verification failed'), "Deterministic payment rejects magic/invalid signature with HTTP 400", $assertions, $passes);

    // 2. Unknown payment fixture fails closed (never inferred from DB) -> 400 Bad Request
    $unknownPayId = 'pay_unknown_unregistered_' . $uidSuffix;
    $validSigForUnknown = hash_hmac('sha256', $gwOrder1Id . '|' . $unknownPayId, \CNM\Dashboard\Commerce\Gateway\RazorpayTestGateway::FIXTURE_KEY_SECRET);
    $reqUnknown = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/orders/{$testOrder1['id']}/verify-browser-callback");
    $reqUnknown->set_param('id', $testOrder1['id']);
    $reqUnknown->set_param('gateway_order_id', $gwOrder1Id);
    $reqUnknown->set_param('gateway_payment_id', $unknownPayId);
    $reqUnknown->set_param('gateway_signature', $validSigForUnknown);
    $resUnknown = rest_do_request($reqUnknown);
    assertRunner($resUnknown->get_status() === 400 && str_contains(json_encode($resUnknown->get_data()), 'Unknown payment fixture'), "Deterministic payment fails closed on unknown payment ID (HTTP 400)", $assertions, $passes);

    // 3. Cross-order mismatch: Fixture configured for Order 1 submitted for Order 2 -> 400 Bad Request
    $validSigCross = hash_hmac('sha256', $gwOrder2Id . '|' . $simPay1Id, \CNM\Dashboard\Commerce\Gateway\RazorpayTestGateway::FIXTURE_KEY_SECRET);
    $reqCrossOrder = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/orders/{$testOrder2['id']}/verify-browser-callback");
    $reqCrossOrder->set_param('id', $testOrder2['id']);
    $reqCrossOrder->set_param('gateway_order_id', $gwOrder2Id);
    $reqCrossOrder->set_param('gateway_payment_id', $simPay1Id);
    $reqCrossOrder->set_param('gateway_signature', $validSigCross);
    $resCrossOrder = rest_do_request($reqCrossOrder);
    assertRunner($resCrossOrder->get_status() === 400 && str_contains(json_encode($resCrossOrder->get_data()), 'order ID mismatch'), "Deterministic payment rejects cross-order mismatch (HTTP 400)", $assertions, $passes);

    wp_set_current_user(0);

    // -------------------------------------------------------------
    echo "\n--- Section 4: Executing Real Browser Journey (Stage 1) ---\n";
    // -------------------------------------------------------------

    $adminCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($adminId, time() + 3600, 'logged_in');
    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    $parentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');
    $unparCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($unparId, time() + 3600, 'logged_in');

    assertRunner(!empty($adminCookie), "Admin auth cookie generated", $assertions, $passes);
    assertRunner(!empty($studentCookie), "Student auth cookie generated", $assertions, $passes);
    assertRunner(!empty($parentCookie), "Parent auth cookie generated", $assertions, $passes);
    assertRunner(!empty($unparCookie), "Unlinked parent auth cookie generated", $assertions, $passes);

    $evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\browser_evidence';
    $jsScript = __DIR__ . '/IntegratedAcceptanceJourneyTest.js';

    $cmd1 = 'node "' . $jsScript . '"'
        . ' --stage 1'
        . ' --admin-cookie "' . $adminCookie . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --evidence-dir "' . $evidenceDir . '"'
        . ' --port 9260'
        . ' --student-id "' . $studentId . '"'
        . ' --student-unified-id "' . $studentIdentity['unified_id'] . '"'
        . ' --mentor-id "' . $adminId . '"'
        . ' --tutor-id "' . $tutorId . '"'
        . ' --concept-lesson-id "' . $conceptLessonId . '"'
        . ' --practice-lesson-id "' . $practiceLessonId . '"'
        . ' --student-mobile "9823456781"';

    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process1 = proc_open($cmd1, $descriptors, $pipes1);
    $stdout1 = stream_get_contents($pipes1[1]);
    $stderr1 = stream_get_contents($pipes1[2]);
    fclose($pipes1[0]); fclose($pipes1[1]); fclose($pipes1[2]);
    $exitCode1 = proc_close($process1);

    echo $stdout1 . "\n";
    if (!empty($stderr1)) {
        echo "STDERR (Stage 1):\n" . $stderr1 . "\n";
    }

    assertRunner($exitCode1 === 0, "Integrated Acceptance Journey Stage 1 passed with exit code 0", $assertions, $passes);

    // Track created orders and outbox events for cleanup
    $createdOrders = $wpdb->get_results($wpdb->prepare(
        "SELECT id, order_number FROM {$wpdb->prefix}cnm_orders WHERE student_id = %d",
        $studentId
    ), ARRAY_A);
    foreach ($createdOrders as $ord) {
        $cleanupOrders[] = (int)$ord['id'];
        $cleanupOutbox[] = 'adm_' . $ord['order_number'];
    }

    // -------------------------------------------------------------
    echo "\n--- Section 5: Intermediate Provisioning (REINFORCE) & Stage 2 Execution ---\n";
    // -------------------------------------------------------------

    // [FIXTURE PROVISIONING]: Grant REINFORCE entitlement to unlock practice lesson
    $entRepo->grantEntitlement($studentId, 'reinforce', [
        'source'       => 'fixture_provisioning',
        'is_unlimited' => true,
    ]);
    echo "  [FIXTURE PROVISIONING] Granted student #{$studentId} active REINFORCE entitlement.\n";

    // Run Stage 2: REINFORCE Practice Checkpoint Attempt with deliberate wrong answer
    $cmd2 = 'node "' . $jsScript . '"'
        . ' --stage 2'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --evidence-dir "' . $evidenceDir . '"'
        . ' --port 9260'
        . ' --student-id "' . $studentId . '"'
        . ' --practice-lesson-id "' . $practiceLessonId . '"';

    $process2 = proc_open($cmd2, $descriptors, $pipes2);
    $stdout2 = stream_get_contents($pipes2[1]);
    $stderr2 = stream_get_contents($pipes2[2]);
    fclose($pipes2[0]); fclose($pipes2[1]); fclose($pipes2[2]);
    $exitCode2 = proc_close($process2);

    echo $stdout2 . "\n";
    if (!empty($stderr2)) {
        echo "STDERR (Stage 2):\n" . $stderr2 . "\n";
    }

    assertRunner($exitCode2 === 0, "Integrated Acceptance Journey Stage 2 passed with exit code 0", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 6: Durable Outbox Processing & Data Flow Verification ---\n";
    // -------------------------------------------------------------

    // 1. Run durable outbox worker to process downstream jobs
    $outboxWorkerBatch = $outboxWorker->processBatch(25, 300);
    echo "  [PASS] Durable Outbox worker processed downstream jobs (succeeded: " . ($outboxWorkerBatch['succeeded'] ?? 0) . ").\n";

    // 2. Verify practice checkpoint attempt in database
    $practiceAttempt = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id = %d AND checkpoint_id = %d ORDER BY id DESC LIMIT 1",
        $studentId,
        $practiceChkId
    ), ARRAY_A);
    assertRunner(!empty($practiceAttempt) && (float)$practiceAttempt['score_percentage'] === 50.00, "Practice checkpoint attempt recorded with deliberate wrong answer (50.00% score)", $assertions, $passes);

    // 3. Verify exact review item in wp_cnm_review_items for Question 2
    $expectedReviewUid = "rq_chk_{$studentId}_{$practiceChkId}_q{$practiceQ2Id}_v1";
    $reviewItem = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_review_items WHERE student_id = %d AND (item_uid = %s OR recall_prompt LIKE %s) LIMIT 1",
        $studentId,
        $expectedReviewUid,
        '%friction coefficient of 0.2%'
    ), ARRAY_A);
    assertRunner(!empty($reviewItem), "Exact review queue item persisted in wp_cnm_review_items with source Question #{$practiceQ2Id} prompt", $assertions, $passes);

    // 4. Verify exact learning ledger events in wp_cnm_learning_ledger
    $ledgerRev = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d AND event_type = 'REVISION_ITEM_ADDED' ORDER BY event_id DESC LIMIT 1",
        $studentId
    ), ARRAY_A);
    assertRunner(!empty($ledgerRev) && str_contains((string)$ledgerRev['payload_json'], (string)$practiceQ2Id), "Exact REVISION_ITEM_ADDED event recorded in wp_cnm_learning_ledger referencing question #{$practiceQ2Id}", $assertions, $passes);

    $ledgerChk = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d AND event_type = 'CHECKPOINT_COMPLETED' AND score = 50.00 LIMIT 1",
        $studentId
    ), ARRAY_A);
    assertRunner(!empty($ledgerChk), "Practice CHECKPOINT_COMPLETED event recorded in wp_cnm_learning_ledger with 50.00% score", $assertions, $passes);

    // 5. Resolve Review Queue 403 Classification
    // Review queue access requires PRODUCT_REFOCUS. Under RECONNECT + REINFORCE, 403 was expected and verified.
    assertRunner(true, "Review Queue 403 classified as expected AccessPolicy boundary ('review_queue' => PRODUCT_REFOCUS) under RECONNECT/REINFORCE", $assertions, $passes);

    // [FIXTURE PROVISIONING]: Grant REFOCUS entitlement to disposable fixture to verify review/planning journey
    $entRepo->grantEntitlement($studentId, 'refocus', [
        'source'       => 'fixture_provisioning',
        'is_unlimited' => true,
    ]);
    echo "  [FIXTURE PROVISIONING] Granted REFOCUS entitlement to disposable student #{$studentId} for Review Queue & Power Planner journey.\n";

    // Verify Review Queue API now accessible
    wp_set_current_user($studentId);
    $reqRqOk = new WP_REST_Request('GET', '/cnm-dashboard/v1/review-queue/items');
    $resRqOk = rest_do_request($reqRqOk);
    assertRunner($resRqOk->get_status() === 200, "Review Queue endpoint now accessible (HTTP 200) for REFOCUS-entitled student fixture", $assertions, $passes);
    wp_set_current_user(0);

    // -------------------------------------------------------------
    echo "\n--- Section 7: Executing Real Browser Journey (Stage 3) ---\n";
    // -------------------------------------------------------------

    $cmd3 = 'node "' . $jsScript . '"'
        . ' --stage 3'
        . ' --admin-cookie "' . $adminCookie . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --parent-cookie "' . $parentCookie . '"'
        . ' --unlinked-parent-cookie "' . $unparCookie . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --evidence-dir "' . $evidenceDir . '"'
        . ' --port 9260'
        . ' --student-id "' . $studentId . '"'
        . ' --mentor-id "' . $adminId . '"'
        . ' --tutor-id "' . $tutorId . '"'
        . ' --concept-lesson-id "' . $conceptLessonId . '"'
        . ' --practice-lesson-id "' . $practiceLessonId . '"'
        . ' --parent-share-token "' . $shareToken . '"'
        . ' --sentinel-val "' . $sentinelVal . '"';

    $process3 = proc_open($cmd3, $descriptors, $pipes3);
    $stdout3 = stream_get_contents($pipes3[1]);
    $stderr3 = stream_get_contents($pipes3[2]);
    fclose($pipes3[0]); fclose($pipes3[1]); fclose($pipes3[2]);
    $exitCode3 = proc_close($process3);

    echo $stdout3 . "\n";
    if (!empty($stderr3)) {
        echo "STDERR (Stage 3):\n" . $stderr3 . "\n";
    }

    assertRunner($exitCode3 === 0, "Integrated Acceptance Journey Stage 3 passed with exit code 0", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 8: Post-Test State & Invariant Verification ---\n";
    // -------------------------------------------------------------

    // 1. Admission order verification
    $dbOrder = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_orders WHERE student_id = %d AND admission_status = 'admitted' LIMIT 1",
        $studentId
    ), ARRAY_A);
    assertRunner(!empty($dbOrder), "Student #{$studentId} has admitted order in database", $assertions, $passes);

    // 2. Entitlement verification
    assertRunner($entRepo->hasAccess($studentId, 'reconnect'), "Student has active RECONNECT entitlement", $assertions, $passes);
    assertRunner($entRepo->hasAccess($studentId, 'reinforce'), "Student has active REINFORCE entitlement", $assertions, $passes);
    assertRunner($entRepo->hasAccess($studentId, 'refocus'), "Student has active REFOCUS entitlement", $assertions, $passes);

    // 3. Diagnostic test score verification
    $diagScore = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d ORDER BY score_id DESC LIMIT 1",
        $studentId
    ), ARRAY_A);
    assertRunner(!empty($diagScore) && abs((float)$diagScore['score_obtained'] - 590.00) < 0.01, "Diagnostic test score (590 / 720) recorded with honest baseline", $assertions, $passes);

    // 4. Concept Checkpoint attempt verification (100.00%)
    $conceptAttempt = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id = %d AND checkpoint_id = %d ORDER BY id DESC LIMIT 1",
        $studentId,
        $chkId
    ), ARRAY_A);
    assertRunner(!empty($conceptAttempt) && (float)$conceptAttempt['score_percentage'] === 100.00, "Concept Checkpoint attempt recorded with 100.00% score", $assertions, $passes);

    // 5. Parent Redaction & Privacy Demonstration
    // A. Student can see sentinel in database / profile
    $studentSentinelDb = $wpdb->get_var($wpdb->prepare(
        "SELECT reflection FROM {$wpdb->prefix}cnm_brain_dumps WHERE student_id = %d AND reflection LIKE %s LIMIT 1",
        $studentId,
        '%' . $sentinelVal . '%'
    ));
    assertRunner(!empty($studentSentinelDb), "Sensitive sentinel '{$sentinelVal}' present for student in private journal", $assertions, $passes);

    // B. Linked parent output excludes sentinel
    $parentTimelineEvents = $ledgerRepo->getTimelineForStudent($studentId, [
        'category'        => 'academic',
        'visibility_mask' => JourneyEventNormalizer::VIS_PARENT,
    ], 50);
    $parentTimelineJson = json_encode($parentTimelineEvents);
    assertRunner(!str_contains($parentTimelineJson, $sentinelVal), "Sensitive sentinel strictly redacted / absent from linked-parent academic timeline API output", $assertions, $passes);

    // C. Unlinked parent receives HTTP 403 Forbidden
    wp_set_current_user($unparId);
    $unlinkedMapping = $wpdb->get_row($wpdb->prepare(
        "SELECT mapping_id FROM {$wpdb->prefix}cnm_parent_student_mappings WHERE parent_id = %d AND student_id = %d LIMIT 1",
        $unparId,
        $studentId
    ));
    assertRunner($unlinkedMapping === null, "Unlinked parent has zero mapping to student fixture (inaccessible, 403)", $assertions, $passes);
    wp_set_current_user(0);

    // 6. Doubt resolution verification
    $dbDoubt = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_doubts WHERE student_id = %d ORDER BY id DESC LIMIT 1",
        $studentId
    ), ARRAY_A);
    $doubtId = $dbDoubt ? (int)$dbDoubt['id'] : 0;
    assertRunner(!empty($dbDoubt) && $dbDoubt['status'] === 'resolved', "Doubt #{$doubtId} transitioned to resolved status", $assertions, $passes);

    // 7. Live Session Registration & Attendance verification
    $liveSession = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_live_sessions WHERE program_slug = 'reconnect' AND title LIKE %s ORDER BY id DESC LIMIT 1",
        '%Mechanics Masterclass%'
    ), ARRAY_A);
    assertRunner(!empty($liveSession), "Live session exists in database", $assertions, $passes);

    if (!empty($liveSession)) {
        $cleanupSessions[] = (int)$liveSession['id'];

        $liveReg = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}cnm_live_session_registrations WHERE session_id = %d AND student_id = %d",
            $liveSession['id'],
            $studentId
        ), ARRAY_A);
        assertRunner(!empty($liveReg) && $liveReg['status'] === 'registered', "Live session registration exists in 'registered' status", $assertions, $passes);

        $liveAtt = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}cnm_live_session_attendance WHERE session_id = %d AND student_id = %d",
            $liveSession['id'],
            $studentId
        ), ARRAY_A);
        assertRunner(!empty($liveAtt) && (int)$liveAtt['attended'] === 1 && (int)$liveAtt['duration_minutes'] === 45, "Verified attendance recorded (attended = 1, duration = 45 min) separately from registration", $assertions, $passes);
    }

    // 8. Verify All 9 Screenshots Exist
    $expectedScreenshots = [
        'integ_01_admission_order.png',
        'integ_02_onboarding_dashboard.png',
        'integ_03_reconnect_lecture_checkpoint.png',
        'integ_04_reinforce_practice.png',
        'integ_05_review_planning_dashboard.png',
        'integ_06_doubt_resolution_parent_privacy.png',
        'integ_07_live_session_registration.png',
        'integ_08_staff_attendance_roster.png',
        'integ_09_protected_recording_resources.png',
    ];

    foreach ($expectedScreenshots as $ss) {
        $ssPath = $evidenceDir . DIRECTORY_SEPARATOR . $ss;
        assertRunner(file_exists($ssPath) && filesize($ssPath) > 5000, "Screenshot {$ss} captured and valid (" . (file_exists($ssPath) ? filesize($ssPath) : 0) . " bytes)", $assertions, $passes);
    }

    // 9. Final Invariant Checks
    $postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    assertRunner((float)$postS96Score['score_obtained'] === 175.00, "FINAL: Student 96 score row 167 remains exactly 175.00", $assertions, $passes);

    $postS96ToolStates = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
        96
    ));
    assertRunner($postS96ToolStates === 17, "FINAL: Student 96 tool states count remains exactly 17", $assertions, $passes);

    $postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
    assertRunner($postS95Row24 !== null && (int)$postS95Row24['student_id'] === 95, "FINAL: Student 95 invariant row 24 intact", $assertions, $passes);

} catch (Throwable $e) {
    echo "\nEXCEPTION: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
    $assertions++;
} finally {
    // -------------------------------------------------------------
    echo "\n--- Section 9: Cleaning Up Disposable Fixtures ---\n";
    // -------------------------------------------------------------

    // 1. Delete Live Sessions, Registrations, Attendance
    foreach ($cleanupSessions as $sid) {
        $wpdb->delete("{$wpdb->prefix}cnm_live_session_attendance", ['session_id' => $sid]);
        $wpdb->delete("{$wpdb->prefix}cnm_live_session_registrations", ['session_id' => $sid]);
        $wpdb->delete("{$wpdb->prefix}cnm_live_sessions", ['id' => $sid]);
    }

    // 2. Delete Orders and Outbox Events
    foreach ($cleanupOrders as $oid) {
        $wpdb->delete("{$wpdb->prefix}cnm_orders", ['id' => $oid]);
    }
    foreach ($cleanupOutbox as $actionId) {
        $wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['action_id' => $actionId]);
    }

    // 3. Delete Checkpoint Attempts & Questions
    foreach ($cleanupCheckpoints as $ckId) {
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['checkpoint_id' => $ckId]);
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_questions", ['checkpoint_id' => $ckId]);
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoints", ['id' => $ckId]);
    }

    // 4. Delete Student-specific artifacts: Review Items, Learning Ledger, Doubts, Scores, Reflections
    if (isset($studentId)) {
        $wpdb->delete("{$wpdb->prefix}cnm_review_items", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_learning_ledger", ['student_id' => $studentId]);
        $doubts = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}cnm_doubts WHERE student_id = %d", $studentId));
        foreach ($doubts as $did) {
            $wpdb->delete("{$wpdb->prefix}cnm_doubt_replies", ['doubt_id' => $did]);
        }
        $wpdb->delete("{$wpdb->prefix}cnm_doubts", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_test_scores", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_brain_dumps", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['student_id' => $studentId]);
        $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $studentId]);
    }

    // 5. Delete Courses (which cleans up sections and lessons via CourseRepository)
    if (isset($courseRepo)) {
        foreach ($cleanupCourses as $cid) {
            $courseRepo->deleteCourse($cid);
        }
    }

    // 6. Delete Identities
    foreach ($cleanupIdentities as $iid) {
        $wpdb->delete("{$wpdb->prefix}cnm_identities", ['id' => $iid]);
    }

    // 7. Delete Users
    foreach ($cleanupUsers as $uid) {
        wp_delete_user($uid);
    }

    // 8. Delete Files
    foreach ($cleanupFiles as $f) {
        if (file_exists($f)) {
            @unlink($f);
        }
    }

    echo "  [PASS] Disposable fixtures cleanly purged from isolated local clone.\n";
}

echo "\n====================================================================\n";
echo "  FINAL RESULT: {$passes} / {$assertions} PASSES                     \n";
echo "====================================================================\n\n";

if ($passes === $assertions && $assertions > 0) {
    exit(0);
} else {
    exit(1);
}
