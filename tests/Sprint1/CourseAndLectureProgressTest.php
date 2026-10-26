<?php
declare(strict_types=1);

/**
 * Sprint 1: CNM LMS Vertical Slice Comprehensive Verification Suite
 *
 * Verifies:
 * 1. Database Schema & Migration 8.0.0 (Courses, Sections, Lessons, Lecture Progress).
 * 2. Admin Operations: Curriculum creation, publication status, ordering, and entitlement mapping.
 * 3. Student Interface & Access Boundary: Active entitlement gating and strict draft isolation.
 * 4. Replaceable Media Boundary: Signed time-limited playback session tokens, parameter verification, and tamper rejection.
 * 5. Authoritative Lecture Progress: Resume position persistence and client-reported telemetry attribution.
 * 6. Configurable Completion Rules: Threshold percentage enforcement.
 * 7. Replay Idempotency: Stable action IDs prevent duplicate completion effects or duplicate events.
 * 8. Existing System Integration: Downstream outbox queuing, AI context sync, dashboard snapshot update,
 *    and staged WhatsApp notification contract without external network dispatch or fabricated XP/readiness.
 * 9. Dashboard Read Model Exposure: Aggregated curriculum progress surfaced to dashboard DTO.
 * 10. Data Safety: Existing student records remain 100% untouched. Complete fixture-only teardown.
 */

define('WP_USE_THEMES', false);
require_once dirname(dirname(__DIR__)) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\Contracts\MediaProviderInterface;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\LectureProgressRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Auth\AccessPolicy;
use CNM\Dashboard\Services\OutboxWorkerService;
use CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService;
use CNM\Dashboard\App\Controllers\CourseAdminController;
use CNM\Dashboard\App\Controllers\CourseStudentController;

echo "====================================================================" . PHP_EOL;
echo "  CNM LMS SPRINT 1: VERTICAL SLICE COMPREHENSIVE ACCEPTANCE TEST" . PHP_EOL;
echo "====================================================================" . PHP_EOL . PHP_EOL;

global $wpdb;
$passCount = 0;
$failCount = 0;

function assertLms(bool $condition, string $title, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$title}" . PHP_EOL;
    } else {
        $failCount++;
        echo "X [FAIL] {$title}" . PHP_EOL;
        if ($details) {
            echo "         Details: {$details}" . PHP_EOL;
        }
    }
}

// -----------------------------------------------------------------------------
// 1. Snapshot Pre-Test Invariants for Existing Students
// -----------------------------------------------------------------------------
echo "--- Section 1: Pre-Test Invariant Capture ---" . PHP_EOL;

$preS96Score = $wpdb->get_row(
    "SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167",
    ARRAY_A
);
$preS96ToolStatesCount = (int) $wpdb->get_var(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96"
);
$preTotalScoreRows = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores");

assertLms(!empty($preS96Score), "Student 96 score row 167 exists in database");
assertLms($preS96ToolStatesCount === 17, "Student 96 has exactly 17 universal tool state rows");

// -----------------------------------------------------------------------------
// 2. Schema and Verified Migration 8.0.0
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 2: Schema & Migration 8.0.0 Verification ---" . PHP_EOL;

$activeDbVersion = get_option('_cnm_db_version');
assertLms(version_compare((string) $activeDbVersion, '8.0.0', '>='), "Active database schema version is >= 8.0.0", "Found: '{$activeDbVersion}'");

$tables = [
    'cnm_courses',
    'cnm_course_sections',
    'cnm_course_lessons',
    'cnm_lecture_progress',
];

foreach ($tables as $tbl) {
    $fullName = $wpdb->prefix . $tbl;
    $exists = $wpdb->get_var("SHOW TABLES LIKE '{$fullName}'") === $fullName;
    assertLms($exists, "Table {$fullName} exists in schema");
}

// Verify indexes on cnm_lecture_progress
$indices = $wpdb->get_results("SHOW INDEX FROM {$wpdb->prefix}cnm_lecture_progress", ARRAY_A);
$indexNames = array_unique(array_column($indices, 'Key_name'));
assertLms(in_array('uq_student_lesson', $indexNames, true), "Unique constraint uq_student_lesson exists on cnm_lecture_progress");
assertLms(in_array('idx_completion_action', $indexNames, true), "Index idx_completion_action exists on cnm_lecture_progress");

// -----------------------------------------------------------------------------
// 3. Fixture Setup: Disposable Test Users & Entitlements
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 3: Fixture Setup ---" . PHP_EOL;

// Create admin user
$adminEmail = 'sprint1_admin_' . wp_generate_password(6, false) . '@test.local';
$adminId = wp_create_user('sprint1_admin_' . time(), 'TestAdminPass123!', $adminEmail);
$adminUser = get_user_by('id', $adminId);
$adminUser->set_role('administrator');

// Create entitled student
$entitledEmail = 'sprint1_entitled_' . wp_generate_password(6, false) . '@test.local';
$entitledStudentId = wp_create_user('sprint1_entitled_' . time(), 'StudentPass123!', $entitledEmail);
$entitledUser = get_user_by('id', $entitledStudentId);
$entitledUser->set_role('subscriber');

// Create unentitled student
$unentitledEmail = 'sprint1_unentitled_' . wp_generate_password(6, false) . '@test.local';
$unentitledStudentId = wp_create_user('sprint1_unentitled_' . time(), 'StudentPass123!', $unentitledEmail);
$unentitledUser = get_user_by('id', $unentitledStudentId);
$unentitledUser->set_role('subscriber');

// Create cross-student attacker
$crossEmail = 'sprint1_cross_' . wp_generate_password(6, false) . '@test.local';
$crossStudentId = wp_create_user('sprint1_cross_' . time(), 'StudentPass123!', $crossEmail);
$crossUser = get_user_by('id', $crossStudentId);
$crossUser->set_role('subscriber');

assertLms($adminId > 0 && $entitledStudentId > 0 && $unentitledStudentId > 0 && $crossStudentId > 0, "Disposable test users created successfully");

$container = Container::getInstance();
$entitlementRepo = $container->make(EntitlementRepository::class);
$courseRepo = $container->make(CourseRepository::class);
$progressRepo = $container->make(LectureProgressRepository::class);
$mediaProvider = $container->make(MediaProviderInterface::class);
$authService = $container->make(AuthorizationService::class);
$outboxService = $container->make(OutboxWorkerService::class);

// Grant active product entitlement for 'refocus' to entitled student
$grantResult = $entitlementRepo->grantEntitlement($entitledStudentId, AccessPolicy::PRODUCT_REFOCUS, [
    'is_unlimited' => 1,
    'actor_id'     => $adminId,
    'reason'       => 'Sprint 1 Acceptance Fixture',
]);
assertLms(!empty($grantResult['id']), "Active entitlement 'refocus' granted to entitled student {$entitledStudentId}");
assertLms($entitlementRepo->hasAccess($entitledStudentId, AccessPolicy::PRODUCT_REFOCUS), "Entitled student has verified active access to 'refocus'");
assertLms(!$entitlementRepo->hasAccess($unentitledStudentId, AccessPolicy::PRODUCT_REFOCUS), "Unentitled student has NO access to 'refocus' (fails closed)");

// -----------------------------------------------------------------------------
// 4. Admin Operations: Curriculum Creation & Publishing
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 4: Admin Curriculum Management ---" . PHP_EOL;

wp_set_current_user($adminId);
$adminController = $container->make(CourseAdminController::class);

// 4.1 Admin creates Course
$reqCreateCourse = new WP_REST_Request('POST', '/courses');
$reqCreateCourse->set_body_params([
    'title'                    => 'REFOCUS: Core Physics & Mechanics',
    'slug'                     => 'refocus-physics-' . time(),
    'description'              => 'Master mechanics and rotational motion through structured lecture delivery.',
    'product_code'             => AccessPolicy::PRODUCT_REFOCUS,
    'status'                   => 'draft', // starts in draft!
    'sort_order'               => 1,
    'completion_threshold_pct' => 80,
]);
$resCreateCourse = $adminController->createCourse($reqCreateCourse);
$courseId = (int) ($resCreateCourse->get_data()['course_id'] ?? 0);
assertLms($resCreateCourse->get_status() === 201 && $courseId > 0, "Admin created course in draft status (ID: {$courseId})");

// 4.2 Admin creates Section
$reqCreateSection = new WP_REST_Request('POST', "/courses/{$courseId}/sections");
$reqCreateSection->set_body_params([
    'course_id'   => $courseId,
    'title'       => 'Section 1: Newton Laws & Dynamics',
    'description' => 'Fundamental laws of motion and force analysis.',
    'sort_order'  => 1,
]);
$resCreateSection = $adminController->createSection($reqCreateSection);
$sectionId = (int) ($resCreateSection->get_data()['section_id'] ?? 0);
assertLms($resCreateSection->get_status() === 201 && $sectionId > 0, "Admin created section in course (ID: {$sectionId})");

// 4.3 Admin creates Lesson 1 (Published, threshold 80%, duration 600s)
$reqCreateL1 = new WP_REST_Request('POST', "/courses/{$courseId}/lessons");
$reqCreateL1->set_body_params([
    'course_id'                => $courseId,
    'section_id'               => $sectionId,
    'title'                    => 'Lecture 1.1: Inertia and Equilibrium',
    'slug'                     => 'lecture-1-1-inertia',
    'description'              => 'Introductory lecture on inertial frames of reference.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'fixture_refocus_physics_01',
    'duration_seconds'         => 600,
    'sort_order'               => 1,
    'status'                   => 'published',
    'completion_threshold_pct' => 80,
]);
$resCreateL1 = $adminController->createLesson($reqCreateL1);
$lesson1Id = (int) ($resCreateL1->get_data()['lesson_id'] ?? 0);
assertLms($resCreateL1->get_status() === 201 && $lesson1Id > 0, "Admin created published Lesson 1 (ID: {$lesson1Id})");

// 4.4 Admin creates Lesson 2 (Published, threshold 85%, duration 900s)
$reqCreateL2 = new WP_REST_Request('POST', "/courses/{$courseId}/lessons");
$reqCreateL2->set_body_params([
    'course_id'                => $courseId,
    'section_id'               => $sectionId,
    'title'                    => 'Lecture 1.2: Free Body Diagrams & Friction',
    'slug'                     => 'lecture-1-2-friction',
    'description'              => 'Detailed breakdown of normal reaction and frictional forces.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'fixture_refocus_physics_02',
    'duration_seconds'         => 900,
    'sort_order'               => 2,
    'status'                   => 'published',
    'completion_threshold_pct' => 85,
]);
$resCreateL2 = $adminController->createLesson($reqCreateL2);
$lesson2Id = (int) ($resCreateL2->get_data()['lesson_id'] ?? 0);
assertLms($resCreateL2->get_status() === 201 && $lesson2Id > 0, "Admin created published Lesson 2 (ID: {$lesson2Id})");

// 4.5 Admin creates Lesson 3 (Draft, duration 1200s)
$reqCreateL3 = new WP_REST_Request('POST', "/courses/{$courseId}/lessons");
$reqCreateL3->set_body_params([
    'course_id'                => $courseId,
    'section_id'               => $sectionId,
    'title'                    => 'Lecture 1.3: Advanced Circular Motion (Draft)',
    'slug'                     => 'lecture-1-3-circular',
    'description'              => 'Unpublished upcoming lecture.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'fixture_refocus_physics_03_draft',
    'duration_seconds'         => 1200,
    'sort_order'               => 3,
    'status'                   => 'draft', // DRAFT!
    'completion_threshold_pct' => 85,
]);
$resCreateL3 = $adminController->createLesson($reqCreateL3);
$lesson3Id = (int) ($resCreateL3->get_data()['lesson_id'] ?? 0);
assertLms($resCreateL3->get_status() === 201 && $lesson3Id > 0, "Admin created draft Lesson 3 (ID: {$lesson3Id})");

// 4.6 Admin views full course tree (all lessons visible to admin)
$reqTree = new WP_REST_Request('GET', "/courses/admin/{$courseId}");
$reqTree->set_query_params(['id' => $courseId]);
$resTree = $adminController->getCourseTree($reqTree);
$adminTreeData = $resTree->get_data()['course'] ?? [];
assertLms(count($adminTreeData['sections'][0]['lessons'] ?? []) === 3, "Admin tree returns all 3 lessons (2 published, 1 draft)");

// -----------------------------------------------------------------------------
// 5. Draft Content Isolation & Entitlement Boundary Enforcement
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 5: Draft Isolation & Entitlement Boundaries ---" . PHP_EOL;

$studentController = $container->make(CourseStudentController::class);

// 5.1 When course is still in draft: entitled student cannot see it in catalogue
wp_set_current_user($entitledStudentId);
$reqStudentCat = new WP_REST_Request('GET', '/courses/catalogue');
$resStudentCat = $studentController->catalogue($reqStudentCat);
$catCourses = $resStudentCat->get_data()['courses'] ?? [];
$courseFoundInDraft = false;
foreach ($catCourses as $c) {
    if ((int) $c['id'] === $courseId) {
        $courseFoundInDraft = true;
    }
}
assertLms(!$courseFoundInDraft, "Draft course is completely hidden from entitled student catalogue");

// Now Admin publishes Course A
wp_set_current_user($adminId);
$reqPubCourse = new WP_REST_Request('PUT', "/courses/{$courseId}");
$reqPubCourse->set_body_params(['id' => $courseId, 'status' => 'published']);
$resPubCourse = $adminController->updateCourse($reqPubCourse);
assertLms($resPubCourse->get_status() === 200, "Admin published course (status = 'published')");

// 5.2 Entitled student catalogue now includes published Course A
wp_set_current_user($entitledStudentId);
$resStudentCat2 = $studentController->catalogue($reqStudentCat);
$catCourses2 = $resStudentCat2->get_data()['courses'] ?? [];
$foundCourse = null;
foreach ($catCourses2 as $c) {
    if ((int) $c['id'] === $courseId) {
        $foundCourse = $c;
        break;
    }
}
assertLms(!empty($foundCourse), "Published course is now accessible in entitled student catalogue");
assertLms(($foundCourse['total_lessons'] ?? 0) === 2, "Course catalogue reports exactly 2 published lessons (draft Lesson 3 excluded)");

// 5.3 Unentitled student accesses catalogue: Course A is excluded (fails closed)
wp_set_current_user($unentitledStudentId);
$resUnentCat = $studentController->catalogue($reqStudentCat);
$unentCourses = $resUnentCat->get_data()['courses'] ?? [];
$unentFound = false;
foreach ($unentCourses as $c) {
    if ((int) $c['id'] === $courseId) {
        $unentFound = true;
    }
}
assertLms(!$unentFound, "Unentitled student cannot see Course A in catalogue (entitlement gating enforced)");

// 5.4 Unentitled student attempts direct access to published Lesson 1: 403 Forbidden
$reqDirectLesson = new WP_REST_Request('GET', "/courses/lessons/{$lesson1Id}");
$reqDirectLesson->set_query_params(['id' => $lesson1Id]);
$resDirectUnent = $studentController->lessonView($reqDirectLesson);
assertLms($resDirectUnent->get_status() === 403, "Unentitled student direct request for published lesson fails with 403 Forbidden");

// 5.5 Entitled student attempts to access draft Lesson 3: 403 Forbidden
wp_set_current_user($entitledStudentId);
$reqDraftLesson = new WP_REST_Request('GET', "/courses/lessons/{$lesson3Id}");
$reqDraftLesson->set_query_params(['id' => $lesson3Id]);
$resDraftLesson = $studentController->lessonView($reqDraftLesson);
assertLms($resDraftLesson->get_status() === 403, "Entitled student direct request for draft lesson fails with 403 Forbidden");

// 5.6 Cross-student access: Student B requests data specifying Student A's ID
wp_set_current_user($crossStudentId);
$reqCross = new WP_REST_Request('GET', '/courses/catalogue');
$reqCross->set_query_params(['student_id' => $entitledStudentId]);
$resCross = $studentController->catalogue($reqCross);
assertLms($resCross->get_status() === 403, "Cross-student catalogue request without parental/admin authority fails with 403 Forbidden");

// -----------------------------------------------------------------------------
// 6. Playback Delivery & Replaceable Media Boundary Security
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 6: Secure Media Delivery Boundary ---" . PHP_EOL;

wp_set_current_user($entitledStudentId);

// 6.1 Request signed playback session token
$reqSession = new WP_REST_Request('POST', "/courses/lessons/{$lesson1Id}/session");
$reqSession->set_body_params([
    'id'         => $lesson1Id,
    'student_id' => $entitledStudentId,
]);
$resSession = $studentController->requestPlaybackSession($reqSession);
$sessionData = $resSession->get_data();
assertLms($resSession->get_status() === 200, "Signed playback session generated successfully (200 OK)");
assertLms(!empty($sessionData['session_token']), "Playback session token returned");
assertLms($sessionData['provider'] === 'local_fixture', "Media provider is identified as local_fixture");
assertLms(strpos($sessionData['stream_url'], 'session_token=') !== false, "Stream URL contains session_token query argument");
assertLms(strpos($sessionData['stream_url'], 'fixture_refocus_physics_01') === false, "Naked media reference is NOT exposed in stream URL");

$validToken = $sessionData['session_token'];

// 6.2 Stream delivery with valid session token
$reqStream = new WP_REST_Request('GET', "/courses/lessons/{$lesson1Id}/media");
$reqStream->set_query_params([
    'id'            => $lesson1Id,
    'session_token' => $validToken,
    'student_id'    => $entitledStudentId,
]);
$resStream = $studentController->mediaStream($reqStream);
assertLms($resStream->get_status() === 200, "Media stream authorized with valid session token (200 OK)");
assertLms($resStream->get_data()['status'] === 'streaming_authorized', "Stream status is 'streaming_authorized'");

// 6.3 Tampered token rejected
$tamperedToken = $validToken . '_tampered';
$reqTampered = new WP_REST_Request('GET', "/courses/lessons/{$lesson1Id}/media");
$reqTampered->set_query_params([
    'id'            => $lesson1Id,
    'session_token' => $tamperedToken,
    'student_id'    => $entitledStudentId,
]);
$resTampered = $studentController->mediaStream($reqTampered);
assertLms($resTampered->get_status() === 403, "Tampered session token fails closed with 403 Forbidden");

// 6.4 Cross-student token usage rejected (token generated for Student A presented by Student B)
$reqCrossToken = new WP_REST_Request('GET', "/courses/lessons/{$lesson1Id}/media");
$reqCrossToken->set_query_params([
    'id'            => $lesson1Id,
    'session_token' => $validToken,
    'student_id'    => $crossStudentId, // Mismatched student ID!
]);
$resCrossToken = $studentController->mediaStream($reqCrossToken);
assertLms($resCrossToken->get_status() === 403, "Token presented for mismatched student ID rejected with 403 Forbidden");

// 6.5 Naked / Missing token rejected
$reqNaked = new WP_REST_Request('GET', "/courses/lessons/{$lesson1Id}/media");
$reqNaked->set_query_params(['id' => $lesson1Id]);
$resNaked = $studentController->mediaStream($reqNaked);
assertLms($resNaked->get_status() === 403, "Naked media stream request without token fails closed with 403 Forbidden");

// -----------------------------------------------------------------------------
// 7. Authoritative Lecture Progress & Resume Tracking
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 7: Playback Progress & Resume Tracking ---" . PHP_EOL;

wp_set_current_user($entitledStudentId);

// Inject deterministic clock for validated interval coverage
$progRepo = $container->make(\CNM\Dashboard\Database\LectureProgressRepository::class);
$testClockMs = 1700000000000;
$progRepo->setClockForTesting(function () use (&$testClockMs) { return $testClockMs; });
$sessId = 'sprint1_sess_' . wp_generate_password(8, false);
$sessSeq = 1;

// Session start anchor at 0s
$reqStart = new WP_REST_Request('POST', "/courses/lessons/{$lesson1Id}/progress");
$reqStart->set_body_params([
    'id'               => $lesson1Id,
    'student_id'       => $entitledStudentId,
    'position_seconds' => 0,
    'duration_seconds' => 600,
    'telemetry'        => ['event' => 'play', 'session_id' => $sessId, 'seq' => $sessSeq, 'playback_rate' => 1.0],
]);
$studentController->saveProgress($reqStart);

$advancePlayback = function(float $targetPos) use ($studentController, $lesson1Id, $entitledStudentId, &$testClockMs, $sessId, &$sessSeq, $wpdb) {
    $currentPos = (float) ($wpdb->get_var($wpdb->prepare(
        "SELECT last_position_seconds FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d AND lesson_id = %d",
        $entitledStudentId,
        $lesson1Id
    )) ?: 0.0);
    $lastRes = null;
    while ($currentPos < $targetPos) {
        $step = min(60.0, $targetPos - $currentPos);
        $currentPos += $step;
        $testClockMs += (int) ($step * 1000);
        $sessSeq++;
        $req = new WP_REST_Request('POST', "/courses/lessons/{$lesson1Id}/progress");
        $req->set_body_params([
            'id'               => $lesson1Id,
            'student_id'       => $entitledStudentId,
            'position_seconds' => $currentPos,
            'duration_seconds' => 600,
            'telemetry'        => ['event' => 'playback', 'session_id' => $sessId, 'seq' => $sessSeq, 'playback_rate' => 1.0],
        ]);
        $lastRes = $studentController->saveProgress($req);
    }
    return $lastRes;
};

// 7.1 Initial Heartbeat (Position 180s of 600s = 30%)
$resHeartbeat1 = $advancePlayback(180);
$hbData1 = $resHeartbeat1->get_data()['progress'] ?? [];
assertLms($resHeartbeat1->get_status() === 200, "First playback heartbeat recorded successfully");
assertLms(($hbData1['last_position_seconds'] ?? 0) === 180, "Resume position persisted: last_position_seconds = 180");
assertLms((float) ($hbData1['progress_percent'] ?? 0) === 30.0, "Progress percent calculated: 30.0%");
assertLms(empty($hbData1['is_completed']), "Lesson is not completed at 30%");

// Verify client-reported attribution in database
$rawProgRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d AND lesson_id = %d",
    $entitledStudentId,
    $lesson1Id
));
$decodedTelem = json_decode((string) $rawProgRow->client_telemetry, true);
assertLms(($decodedTelem['type'] ?? '') === 'client_reported_heartbeat', "Telemetry explicitly tagged as client_reported_heartbeat");

// 7.2 Second Heartbeat (Position 360s of 600s = 60%)
$resHeartbeat2 = $advancePlayback(360);
$hbData2 = $resHeartbeat2->get_data()['progress'] ?? [];
assertLms(($hbData2['last_position_seconds'] ?? 0) === 360, "Resume position updated: last_position_seconds = 360");
assertLms(($hbData2['furthest_position_seconds'] ?? 0) === 360, "Furthest position updated: furthest_position_seconds = 360");
assertLms((float) ($hbData2['progress_percent'] ?? 0) === 60.0, "Progress percent updated: 60.0%");

// 7.3 Entitled student views lesson details: receives updated resume position and navigation
$reqViewL1 = new WP_REST_Request('GET', "/courses/lessons/{$lesson1Id}");
$reqViewL1->set_query_params(['id' => $lesson1Id]);
$resViewL1 = $studentController->lessonView($reqViewL1);
$l1ViewData = $resViewL1->get_data()['lesson'] ?? [];
assertLms(($l1ViewData['progress']['last_position_seconds'] ?? 0) === 360, "Lesson view reflects persisted resume position (360s)");
assertLms(($l1ViewData['next_lesson']['id'] ?? 0) === $lesson2Id, "Sequential next lesson link resolved to Lesson 2 (ID: {$lesson2Id})");
assertLms(empty($l1ViewData['previous_lesson']), "Sequential previous lesson is null for first lesson");

// -----------------------------------------------------------------------------
// 8. Configurable Completion Rules & Replay Idempotency
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 8: Completion Rules & Replay Idempotency ---" . PHP_EOL;

$actionId1 = 'act_comp_sprint1_test_' . wp_generate_password(8, false);

// 8.1 Completion attempted below threshold (60% < 80% threshold): REJECTED
$reqPrematureComp = new WP_REST_Request('POST', "/courses/lessons/{$lesson1Id}/complete");
$reqPrematureComp->set_body_params([
    'id'               => $lesson1Id,
    'student_id'       => $entitledStudentId,
    'action_id'        => $actionId1,
    'position_seconds' => 360,
    'duration_seconds' => 600,
]);
$resPrematureComp = $studentController->completeLesson($reqPrematureComp);
assertLms($resPrematureComp->get_status() === 400, "Premature completion below threshold rejected with 400 Bad Request");
assertLms(($resPrematureComp->get_data()['error'] ?? '') === 'threshold_not_met', "Specific error 'threshold_not_met' returned");

// 8.2 Advance progress to meet threshold (510s of 600s = 85% >= 80% threshold)
$advancePlayback(510);

// Count outbox events before completion
$outboxCountBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events");

// 8.3 Submit completion meeting threshold: SUCCESS
$reqValidComp = new WP_REST_Request('POST', "/courses/lessons/{$lesson1Id}/complete");
$reqValidComp->set_body_params([
    'id'               => $lesson1Id,
    'student_id'       => $entitledStudentId,
    'action_id'        => $actionId1,
    'position_seconds' => 510,
    'duration_seconds' => 600,
]);
$resValidComp = $studentController->completeLesson($reqValidComp);
$compData = $resValidComp->get_data();

assertLms($resValidComp->get_status() === 200, "Valid completion request accepted (200 OK)");
assertLms(!empty($compData['is_completed']), "is_completed set to true in response");
assertLms(!empty($compData['completed_at']), "completed_at timestamp populated");
assertLms($compData['idempotent'] === false, "First completion marked as non-idempotent initial write");

// Assert Outbox Event was enqueued
$outboxCountAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events");
assertLms($outboxCountAfter === $outboxCountBefore + 1, "Exactly 1 outbox event enqueued upon initial lecture completion");

$latestOutboxRow = $wpdb->get_row(
    "SELECT * FROM {$wpdb->prefix}cnm_outbox_events ORDER BY id DESC LIMIT 1"
);
assertLms($latestOutboxRow->event_type === 'lecture_completed', "Outbox event_type is 'lecture_completed'");
assertLms($latestOutboxRow->action_id === $actionId1, "Outbox event action_id matches stable submission action_id");
assertLms($latestOutboxRow->tool_type === 'course_lecture', "Outbox tool_type is 'course_lecture'");

// 8.4 Replay Idempotency: Re-submitting identical completion request
$resReplayComp = $studentController->completeLesson($reqValidComp);
$replayData = $resReplayComp->get_data();
assertLms($resReplayComp->get_status() === 200, "Replayed completion request accepted (200 OK)");
assertLms($replayData['idempotent'] === true, "Replayed request recognized as idempotent duplicate");

$outboxCountReplay = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events");
assertLms($outboxCountReplay === $outboxCountAfter, "Zero duplicate outbox events created on completion replay");

// 8.5 Re-watching a completed lesson: Student sends heartbeat at 580s
$reqRewatch = new WP_REST_Request('POST', "/courses/lessons/{$lesson1Id}/progress");
$reqRewatch->set_body_params([
    'id'               => $lesson1Id,
    'student_id'       => $entitledStudentId,
    'position_seconds' => 580,
    'duration_seconds' => 600,
]);
$resRewatch = $studentController->saveProgress($reqRewatch);
$rewatchProg = $resRewatch->get_data()['progress'] ?? [];
assertLms(($rewatchProg['last_position_seconds'] ?? 0) === 580, "Re-watch updates last_position_seconds to 580s");
assertLms(!empty($rewatchProg['is_completed']), "is_completed remains true during re-watch");
assertLms($rewatchProg['completed_at'] === $compData['completed_at'], "Original completed_at timestamp remains preserved");

$outboxCountRewatch = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events");
assertLms($outboxCountRewatch === $outboxCountAfter, "Zero outbox events created when re-watching an already completed lesson");

// -----------------------------------------------------------------------------
// 9. Downstream Outbox Worker Execution
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 9: Downstream Outbox Processing ---" . PHP_EOL;

// Capture student XP and readiness before processing
$xpBefore = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT SUM(xp_amount) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d",
    $entitledStudentId
));

// Claim and process the outbox batch
$batchResult = $outboxService->processBatch(10, 300);
assertLms(($batchResult['succeeded'] ?? 0) >= 1, "Outbox worker processed lecture_completed batch successfully");

$processedJob = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_outbox_events WHERE id = %d",
    $latestOutboxRow->id
));
assertLms($processedJob->status === 'completed', "Outbox job status transitioned to 'completed'");

// Assert Consumer Receipts
$receipts = json_decode((string) $processedJob->consumer_receipts, true) ?: [];
assertLms(in_array('syncAIContextStore', $receipts, true), "Consumer receipt 'syncAIContextStore' recorded");
assertLms(in_array('stageWhatsAppNotification', $receipts, true), "Consumer receipt 'stageWhatsAppNotification' recorded");
assertLms(in_array('updateDashboardSnapshot', $receipts, true), "Consumer receipt 'updateDashboardSnapshot' recorded");

// Assert WhatsApp notification contract was staged into user meta WITHOUT network dispatch
$stagedNotifications = get_user_meta($entitledStudentId, '_cnm_staged_whatsapp_notifications', true);
assertLms(is_array($stagedNotifications) && !empty($stagedNotifications), "WhatsApp notification contract staged in student meta");
$latestContract = end($stagedNotifications);
assertLms(($latestContract['event'] ?? '') === 'lecture_completed', "Staged contract event is 'lecture_completed'");
assertLms(($latestContract['status'] ?? '') === 'staged_contract_only', "Staged contract status is 'staged_contract_only'");
assertLms($latestContract['dispatched'] === false, "Staged contract dispatched flag is false (no external messages sent)");

// Invariant Check: ZERO XP awarded for lecture completion (no invented policies)
$xpAfter = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT SUM(xp_amount) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d",
    $entitledStudentId
));
assertLms($xpAfter === $xpBefore, "Invariant verified: Zero XP awarded for lecture completion (policy preserved)");

// -----------------------------------------------------------------------------
// 10. Dashboard Read Models Integration
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 10: Dashboard Read Model Exposure ---" . PHP_EOL;

$aggregator = $container->make(DashboardAggregatorService::class);
$dashboardDto = $aggregator->getDashboardData($entitledStudentId);

assertLms(!empty($dashboardDto->courseProgress), "courseProgress property populated in DashboardDTO");
assertLms(($dashboardDto->courseProgress['enrolled_courses_count'] ?? 0) >= 1, "DashboardDTO reports active enrolled courses >= 1");
assertLms(($dashboardDto->courseProgress['completed_lectures_count'] ?? 0) >= 1, "DashboardDTO reports completed lectures >= 1");
assertLms(!empty($dashboardDto->courseProgress['recent_lesson']), "DashboardDTO includes recent lesson resume object");
assertLms(($dashboardDto->courseProgress['recent_lesson']['lesson_id'] ?? 0) === $lesson1Id, "DashboardDTO recent lesson matches Lesson 1");

// -----------------------------------------------------------------------------
// 11. Fixture Teardown & Invariant Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 11: Fixture Teardown & Invariant Verification ---" . PHP_EOL;

// Teardown created course hierarchy and progress
$progRepo->setClockForTesting(null);
$courseRepo->deleteCourse($courseId);
$wpdb->delete($wpdb->prefix . 'cnm_outbox_events', ['action_id' => $actionId1], ['%s']);
$wpdb->delete($wpdb->prefix . 'cnm_entitlements', ['student_id' => $entitledStudentId], ['%d']);
$wpdb->delete($wpdb->prefix . 'cnm_entitlement_audit_log', ['student_id' => $entitledStudentId], ['%d']);

// Delete test users
wp_delete_user($adminId);
wp_delete_user($entitledStudentId);
wp_delete_user($unentitledStudentId);
wp_delete_user($crossStudentId);

// Assert Invariants on Existing Student Data
$postS96Score = $wpdb->get_row(
    "SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167",
    ARRAY_A
);
$postS96ToolStatesCount = (int) $wpdb->get_var(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96"
);
$postTotalScoreRows = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores");

assertLms($postS96Score === $preS96Score, "Invariant: Student 96 score row 167 remained 100% untouched");
assertLms($postS96ToolStatesCount === $preS96ToolStatesCount, "Invariant: Student 96 tool states count remained exactly {$preS96ToolStatesCount}");
assertLms($postTotalScoreRows === $preTotalScoreRows, "Invariant: Total test score rows completely unchanged");

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  SPRINT 1 ACCEPTANCE SUITE RESULTS: {$passCount} PASSED, {$failCount} FAILED" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit($failCount === 0 ? 0 : 1);
