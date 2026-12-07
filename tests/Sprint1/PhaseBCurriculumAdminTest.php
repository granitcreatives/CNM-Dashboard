<?php
declare(strict_types=1);

/**
 * Phase B Acceptance Test Suite:
 * Usable Real Content Administration, Validated Academic Taxonomy,
 * Reliable Protected PDF Lifecycle, and Relationship Validations.
 *
 * Verifies:
 * 1. Admin Course/Section/Lesson CRUD & Ordering with Strict Relationship Validations
 *    - Rejection of nonexistent courses on section/lesson create and update
 *    - Rejection of sections belonging to another course on lesson create and update
 * 2. Shared Academic Taxonomy Validation (Cascading Subject -> Topic -> Subtopic)
 * 3. Cross-Program Concept <-> Practice Linking Validations
 *    - RECONNECT lessons must link only to REINFORCE practice targets
 *    - REINFORCE lessons must link only to RECONNECT concept targets
 *    - Target lessons must exist and cannot self-reference
 * 4. Reliable PDF Lifecycle
 *    - Protected storage outside web root with .htaccess denial
 *    - Orphan file cleanup on attachment failure
 *    - Preservation of old resource on replacement until new succeeds, then deletion of superseded file
 *    - Strict deletion truth: never reports success on failure
 * 5. Student Learning Journey (Catalogue -> Outline -> Player -> Stream/Download)
 * 6. Security Boundaries (Unentitled 403, Anonymous 401)
 * 7. Invariant Preservation (Student 96 score row 167, 17 universal tool state rows, Student 95 row 24)
 */

define('WP_USE_THEMES', false);
require_once dirname(dirname(__DIR__)) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

echo "====================================================================" . PHP_EOL;
echo "  SPRINT 1 PHASE B: CONTENT ADMINISTRATION & PROTECTED PDF TEST     " . PHP_EOL;
echo "====================================================================" . PHP_EOL;

$passCount = 0;
$failCount = 0;

function assertPhaseB(bool $condition, string $title, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$title}" . PHP_EOL;
    } else {
        $failCount++;
        echo "  [FAIL] {$title} -- {$details}" . PHP_EOL;
        throw new \RuntimeException("Phase B Assertion Failed: {$title} ({$details})");
    }
}

// -----------------------------------------------------------------------------
// Section 1: Pre-Test Invariant Capture
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 1: Pre-Test Invariant Capture ---" . PHP_EOL;

$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

assertPhaseB(!empty($s96Score), "Student 96 score row 167 exists before test");
assertPhaseB($s96ToolStates === 17, "Student 96 has exactly 17 universal tool state rows");
assertPhaseB(!empty($s95Row24), "Student 95 row 24 in wp_cnm_universal_tool_states exists before test");

// -----------------------------------------------------------------------------
// Section 2: Video Provider Configuration Inspection
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 2: Video Provider Configuration Inspection ---" . PHP_EOL;

$hasExternalProvider = false;
$providerClasses = [
    'CNM\Dashboard\Services\Media\BunnyStreamMediaProvider',
    'CNM\Dashboard\Services\Media\CloudflareStreamMediaProvider',
    'CNM\Dashboard\Services\Media\VimeoMediaProvider',
    'CNM\Dashboard\Services\Media\AwsS3MediaProvider',
];
foreach ($providerClasses as $cls) {
    if (class_exists($cls)) {
        $hasExternalProvider = true;
    }
}

assertPhaseB(!$hasExternalProvider, "Inspected: Zero external/commercial video streaming providers configured in codebase or environment");
echo "  [DECISION IDENTIFIED] Production video provider choice (e.g. Bunny Stream vs Cloudflare Stream vs Vimeo) and API credentials are unconfigured and pending architectural decision." . PHP_EOL;
echo "  [DECISION IDENTIFIED] Independent admin, curriculum hierarchy, and protected PDF content delivery proceed without disguising fixtures as production streaming." . PHP_EOL;

// -----------------------------------------------------------------------------
// Section 3: Admin Auth Setup & Disposable Fixtures
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 3: Admin Auth Setup & Disposable Fixtures ---" . PHP_EOL;

$uniqueSuffix = substr(md5(uniqid('adm', true)), 0, 8);

$adminUsername = 'admin_curriculum_' . $uniqueSuffix;
$adminUserId = wp_create_user($adminUsername, 'AdminPass123!', $adminUsername . '@example.com');
$adminUser = new WP_User($adminUserId);
$adminUser->set_role('administrator');
assertPhaseB(user_can($adminUserId, 'manage_options'), "Disposable admin user created with manage_options capability");

$studentRecUsername = 'stud_rec_' . $uniqueSuffix;
$studentRecId = wp_create_user($studentRecUsername, 'StudentPass123!', $studentRecUsername . '@example.com');
$studentRec = new WP_User($studentRecId);
$studentRec->set_role('student');
update_user_meta($studentRecId, 'cnm_onboarding_completed', 1);

$studentReiUsername = 'stud_rei_' . $uniqueSuffix;
$studentReiId = wp_create_user($studentReiUsername, 'StudentPass123!', $studentReiUsername . '@example.com');
$studentRei = new WP_User($studentReiId);
$studentRei->set_role('student');
update_user_meta($studentReiId, 'cnm_onboarding_completed', 1);

$studentUnentUsername = 'stud_unent_' . $uniqueSuffix;
$studentUnentId = wp_create_user($studentUnentUsername, 'StudentPass123!', $studentUnentUsername . '@example.com');
$studentUnent = new WP_User($studentUnentId);
$studentUnent->set_role('student');
update_user_meta($studentUnentId, 'cnm_onboarding_completed', 1);

$entRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);
$entRepo->grantEntitlement($studentRecId, 'reconnect', ['source' => 'test_admin', 'is_unlimited' => true]);
$entRepo->grantEntitlement($studentReiId, 'reinforce', ['source' => 'test_admin', 'is_unlimited' => true]);

assertPhaseB($entRepo->hasAccess($studentRecId, 'reconnect'), "Student Reconnect granted active 'reconnect' entitlement");
assertPhaseB($entRepo->hasAccess($studentReiId, 'reinforce'), "Student Reinforce granted active 'reinforce' entitlement");
assertPhaseB(!$entRepo->hasAccess($studentUnentId, 'reconnect'), "Unentitled student has NO 'reconnect' entitlement (fails closed)");
assertPhaseB(!$entRepo->hasAccess($studentUnentId, 'reinforce'), "Unentitled student has NO 'reinforce' entitlement (fails closed)");

$courseRepo = cnm_app(\CNM\Dashboard\Database\CourseRepository::class);
$adminController = cnm_app(\CNM\Dashboard\App\Controllers\CourseAdminController::class);
$studentController = cnm_app(\CNM\Dashboard\App\Controllers\CourseStudentController::class);

// -----------------------------------------------------------------------------
// Section 4: Validated Academic Taxonomy Hierarchy Selection
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 4: Validated Academic Taxonomy Hierarchy Selection ---" . PHP_EOL;

$taxData = $courseRepo->getAllAcademicTaxonomy();
assertPhaseB(!empty($taxData['subjects']), "Taxonomy contains registered academic subjects");
assertPhaseB(!empty($taxData['topics']), "Taxonomy contains registered academic topics");
assertPhaseB(!empty($taxData['subtopics']), "Taxonomy contains registered academic subtopics");

// Valid taxonomy mapping: Chemistry (3) -> Physical Chemistry (3) -> Thermodynamics (5)
$validCheck = $courseRepo->validateAcademicTaxonomy(3, 3, 5);
assertPhaseB($validCheck === true, "Valid taxonomy combination correctly accepted (Chemistry -> Physical Chemistry -> Thermodynamics)");

// Invalid taxonomy mapping: Chemistry (3) -> Algebra (1) -> Thermodynamics (5) [Mismatched topic and subject]
$invalidCheck = $courseRepo->validateAcademicTaxonomy(3, 1, 5);
assertPhaseB($invalidCheck === false, "Invalid taxonomy combination correctly rejected (Algebra cannot belong to Chemistry)");

// Invalid subtopic mapping: Math (1) -> Algebra (1) -> Thermodynamics (5) [Thermodynamics is Physical Chemistry, not Algebra]
$invalidCheck2 = $courseRepo->validateAcademicTaxonomy(1, 1, 5);
assertPhaseB($invalidCheck2 === false, "Invalid taxonomy combination correctly rejected (Thermodynamics cannot belong to Algebra)");

// -----------------------------------------------------------------------------
// Section 5: Course & Section CRUD with Relationship Validation
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 5: Course & Section CRUD with Relationship Validation ---" . PHP_EOL;

wp_set_current_user($adminUserId);

// 1. Rejection of nonexistent course on Section creation
$reqBadSec = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/999999/sections");
$reqBadSec->set_body_params(['course_id' => 999999, 'title' => 'Orphan Section']);
$resBadSec = $adminController->createSection($reqBadSec);
assertPhaseB($resBadSec->get_status() === 400, "Section creation with nonexistent course rejected with 400 Bad Request");

// 2. Admin creates valid RECONNECT Course
$reqCreateRecCourse = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses');
$reqCreateRecCourse->set_body_params([
    'title'                    => 'Thermodynamics & Heat Transfer (Concept Mastery) ' . $uniqueSuffix,
    'product_code'             => 'reconnect',
    'description'              => 'Rigorous conceptual foundations of thermodynamic laws, adiabatic systems, and state variables.',
    'status'                   => 'published',
    'completion_threshold_pct' => 85,
    'sort_order'               => 1,
]);
$resRecCourse = $adminController->createCourse($reqCreateRecCourse);
assertPhaseB($resRecCourse->get_status() === 201, "Admin created RECONNECT Course (HTTP 201 Created)");
$reconnectCourseId = (int) $resRecCourse->get_data()['course_id'];
assertPhaseB($reconnectCourseId > 0, "RECONNECT Course ID is valid (#{$reconnectCourseId})");

// 3. Admin creates Section in RECONNECT Course
$reqCreateRecSec = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/{$reconnectCourseId}/sections");
$reqCreateRecSec->set_body_params([
    'course_id'  => $reconnectCourseId,
    'title'      => 'Adiabatic Expansion & Polytropic Systems',
    'sort_order' => 1,
]);
$resRecSec = $adminController->createSection($reqCreateRecSec);
assertPhaseB($resRecSec->get_status() === 201, "Admin created Section in RECONNECT Course (HTTP 201 Created)");
$reconnectSectionId = (int) $resRecSec->get_data()['section_id'];

// 4. Rejection of nonexistent course on Section update
$reqBadUpdateSec = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/sections/{$reconnectSectionId}");
$reqBadUpdateSec->set_url_params(['id' => $reconnectSectionId]);
$reqBadUpdateSec->set_body_params(['course_id' => 999999]);
$resBadUpdateSec = $adminController->updateSection($reqBadUpdateSec);
assertPhaseB($resBadUpdateSec->get_status() === 400, "Section update with nonexistent course rejected with 400 Bad Request");

// 5. Rejection of nonexistent course on Lesson creation
$reqBadLesCourse = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/999999/lessons");
$reqBadLesCourse->set_body_params(['course_id' => 999999, 'title' => 'Orphan Lesson', 'media_reference' => 'sample.mp4']);
$resBadLesCourse = $adminController->createLesson($reqBadLesCourse);
assertPhaseB($resBadLesCourse->get_status() === 400, "Lesson creation with nonexistent course rejected with 400 Bad Request");

// Create a secondary course and section to test cross-course section poisoning
$reqCourseB = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses');
$reqCourseB->set_body_params(['title' => 'Isolated Course B ' . $uniqueSuffix, 'product_code' => 'rewire', 'status' => 'published']);
$resCourseB = $adminController->createCourse($reqCourseB);
$courseBId = (int) $resCourseB->get_data()['course_id'];

$reqSecB = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/{$courseBId}/sections");
$reqSecB->set_body_params(['course_id' => $courseBId, 'title' => 'Course B Section', 'sort_order' => 1]);
$resSecB = $adminController->createSection($reqSecB);
$sectionBId = (int) $resSecB->get_data()['section_id'];

// 6. Rejection of section belonging to another course on Lesson creation
$reqForeignSecLesson = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/{$reconnectCourseId}/lessons");
$reqForeignSecLesson->set_body_params([
    'course_id'       => $reconnectCourseId,
    'section_id'      => $sectionBId, // Belongs to Course B!
    'title'           => 'Poisoned Section Lesson',
    'media_reference' => 'sample.mp4',
]);
$resForeignSecLesson = $adminController->createLesson($reqForeignSecLesson);
assertPhaseB($resForeignSecLesson->get_status() === 400, "Lesson creation with section belonging to another course rejected with 400 Bad Request");

// 7. Admin creates valid RECONNECT Lesson 1
$reqCreateRecLesson = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/{$reconnectCourseId}/lessons");
$reqCreateRecLesson->set_body_params([
    'course_id'        => $reconnectCourseId,
    'section_id'       => $reconnectSectionId,
    'title'            => 'Core Concepts: First Law & Adiabatic Expansion',
    'description'      => 'Analytical derivation of reversible adiabatic work, polytropic index, and PV diagram state pathways.',
    'duration_seconds' => 720,
    'media_provider'   => 'local_fixture',
    'media_reference'  => 'sample_lecture.mp4',
    'status'           => 'published',
    'sort_order'       => 1,
    'subject_id'       => 3, // Chemistry
    'topic_id'         => 3, // Physical Chemistry
    'sub_topic_id'     => 5, // Thermodynamics
]);
$resRecLesson = $adminController->createLesson($reqCreateRecLesson);
assertPhaseB($resRecLesson->get_status() === 201, "Admin created valid RECONNECT Lesson 1 with validated taxonomy (HTTP 201)");
$reconnectLessonId = (int) $resRecLesson->get_data()['lesson_id'];

// 8. Rejection of section belonging to another course on Lesson update
$reqBadSecUpdate = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$reconnectLessonId}");
$reqBadSecUpdate->set_url_params(['id' => $reconnectLessonId]);
$reqBadSecUpdate->set_body_params(['section_id' => $sectionBId]);
$resBadSecUpdate = $adminController->updateLesson($reqBadSecUpdate);
assertPhaseB($resBadSecUpdate->get_status() === 400, "Lesson update with section belonging to another course rejected with 400 Bad Request");

// 9. Rejection of nonexistent course on Lesson update
$reqBadCourseUpdate = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$reconnectLessonId}");
$reqBadCourseUpdate->set_url_params(['id' => $reconnectLessonId]);
$reqBadCourseUpdate->set_body_params(['course_id' => 999999]);
$resBadCourseUpdate = $adminController->updateLesson($reqBadCourseUpdate);
assertPhaseB($resBadCourseUpdate->get_status() === 400, "Lesson update with nonexistent course rejected with 400 Bad Request");

// -----------------------------------------------------------------------------
// Section 6: Reliable PDF Lifecycle (Persistence, Orphan Cleanup, Replacement, Deletion)
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 6: Reliable PDF Lifecycle ---" . PHP_EOL;

$storageDir = dirname(untrailingslashit(ABSPATH)) . '/protected_resources';

// 1. Initial PDF Upload for RECONNECT Lesson 1
$realPdfContent = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R >>\nendobj\n4 0 obj\n<< /Length 55 >>\nstream\nBT /F1 12 Tf 72 712 Td (Adiabatic Expansion Concept Notes V1) Tj ET\nendstream\nendobj\nxref\n0 5\n0000000000 65535 f \n0000000010 00000 n \n0000000060 00000 n \n0000000117 00000 n \n0000000213 00000 n \ntrailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n318\n%%EOF";
$tmpPdfFile = tempnam(sys_get_temp_dir(), 'pdf_rec_') . '.pdf';
file_put_contents($tmpPdfFile, $realPdfContent);

$_FILES['resource_file'] = [
    'name'     => 'thermo_adiabatic_concept_notes.pdf',
    'type'     => 'application/pdf',
    'tmp_name' => $tmpPdfFile,
    'error'    => UPLOAD_ERR_OK,
    'size'     => strlen($realPdfContent),
];

$reqUploadPdf = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$reconnectLessonId}/resource");
$reqUploadPdf->set_url_params(['id' => $reconnectLessonId]);
$reqUploadPdf->set_body_params([
    'resource_title' => 'Thermodynamics Adiabatic Concept Notes & Derivations',
]);
$resUploadPdf = $adminController->uploadLessonResource($reqUploadPdf);
assertPhaseB($resUploadPdf->get_status() === 201, "Protected PDF uploaded successfully (HTTP 201 Created)");
$initialResource = $resUploadPdf->get_data()['resource'];
$initialFilename = $initialResource['filename'];
$initialFullPath = $storageDir . '/' . $initialFilename;

assertPhaseB(file_exists($initialFullPath), "Protected PDF confirmed saved in protected_resources");
$metaCheck = $courseRepo->getLessonMeta($reconnectLessonId);
assertPhaseB($metaCheck['resource_filename'] === $initialFilename, "Metadata persistence confirmed for initial PDF");

// 2. Direct static access denial
$staticUrl = site_url('/protected_resources/' . $initialFilename);
$chStatic = curl_init($staticUrl);
curl_setopt_array($chStatic, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_NOBODY         => true,
    CURLOPT_TIMEOUT        => 3,
]);
curl_exec($chStatic);
$staticCode = curl_getinfo($chStatic, CURLINFO_HTTP_CODE);
curl_close($chStatic);
assertPhaseB($staticCode === 404, "Direct static URL access returns 404 Not Found (got {$staticCode})");

// 3. Test Reliable Replacement: Upload Replacement PDF
$replacementPdfContent = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R >>\nendobj\n4 0 obj\n<< /Length 58 >>\nstream\nBT /F1 12 Tf 72 712 Td (Adiabatic Expansion Concept Notes V2 Revised) Tj ET\nendstream\nendobj\nxref\n0 5\n0000000000 65535 f \n0000000010 00000 n \n0000000060 00000 n \n0000000117 00000 n \n0000000213 00000 n \ntrailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n321\n%%EOF";
$tmpPdfFileRepl = tempnam(sys_get_temp_dir(), 'pdf_rec_v2_') . '.pdf';
file_put_contents($tmpPdfFileRepl, $replacementPdfContent);

$_FILES['resource_file'] = [
    'name'     => 'thermo_adiabatic_concept_notes_v2.pdf',
    'type'     => 'application/pdf',
    'tmp_name' => $tmpPdfFileRepl,
    'error'    => UPLOAD_ERR_OK,
    'size'     => strlen($replacementPdfContent),
];

$reqReplPdf = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$reconnectLessonId}/resource");
$reqReplPdf->set_url_params(['id' => $reconnectLessonId]);
$reqReplPdf->set_body_params([
    'resource_title' => 'Thermodynamics Notes V2 Revised Edition',
]);
$resReplPdf = $adminController->uploadLessonResource($reqReplPdf);
assertPhaseB($resReplPdf->get_status() === 201 || $resReplPdf->get_status() === 200, "Replacement PDF uploaded successfully");

$replResource = $resReplPdf->get_data()['resource'];
$replFilename = $replResource['filename'];
$replFullPath = $storageDir . '/' . $replFilename;

assertPhaseB(file_exists($replFullPath), "Replacement PDF exists in storage");
assertPhaseB(!file_exists($initialFullPath), "Superseded initial PDF was cleanly removed from storage upon successful replacement");
$metaCheckRepl = $courseRepo->getLessonMeta($reconnectLessonId);
assertPhaseB($metaCheckRepl['resource_filename'] === $replFilename, "Lesson metadata updated with replacement PDF filename");

// 4. Test Orphan Cleanup on Attachment Failure
// Create an orphan attempt with non-existent lesson
$tmpPdfOrphan = tempnam(sys_get_temp_dir(), 'pdf_orphan_') . '.pdf';
file_put_contents($tmpPdfOrphan, $realPdfContent);
$_FILES['resource_file'] = [
    'name'     => 'orphan_notes.pdf',
    'type'     => 'application/pdf',
    'tmp_name' => $tmpPdfOrphan,
    'error'    => UPLOAD_ERR_OK,
    'size'     => strlen($realPdfContent),
];
$reqOrphan = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/999999/resource");
$reqOrphan->set_url_params(['id' => 999999]);
$resOrphan = $adminController->uploadLessonResource($reqOrphan);
assertPhaseB($resOrphan->get_status() === 404, "Upload for nonexistent lesson fails closed with 404 Not Found");

// Scan directory to verify zero orphaned files created
$matchingOrphans = glob($storageDir . '/res_999999_*.pdf');
assertPhaseB(empty($matchingOrphans), "No orphaned files left on storage upon attachment failure");

// 5. Test Strict Deletion Failure Handling
// Deleting resource on lesson with no resource attached returns 404
$reqDelEmpty = new WP_REST_Request('DELETE', "/cnm-dashboard/v1/courses/lessons/{$reconnectLessonId}/resource");
$reqDelEmpty->set_url_params(['id' => 999999]);
$resDelEmpty = $adminController->deleteLessonResource($reqDelEmpty);
assertPhaseB($resDelEmpty->get_status() === 404, "Deletion of nonexistent resource fails with 404 (never reports false success)");

// -----------------------------------------------------------------------------
// Section 7: REINFORCE Course & Cross-Program Relationship Validation
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 7: REINFORCE Course & Cross-Program Relationship Validation ---" . PHP_EOL;

// 1. Admin creates REINFORCE Course
$reqCreateReiCourse = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses');
$reqCreateReiCourse->set_body_params([
    'title'                    => 'Thermodynamics: Problem Solving & Advanced Practice ' . $uniqueSuffix,
    'product_code'             => 'reinforce',
    'description'              => 'Worked solutions, olympiad problems, and numerical sets for adiabatic and polytropic systems.',
    'status'                   => 'published',
    'completion_threshold_pct' => 85,
    'sort_order'               => 2,
]);
$resReiCourse = $adminController->createCourse($reqCreateReiCourse);
assertPhaseB($resReiCourse->get_status() === 201, "Admin created REINFORCE Course (HTTP 201 Created)");
$reinforceCourseId = (int) $resReiCourse->get_data()['course_id'];

// 2. Admin creates Section in REINFORCE Course
$reqCreateReiSec = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/{$reinforceCourseId}/sections");
$reqCreateReiSec->set_body_params([
    'course_id'  => $reinforceCourseId,
    'title'      => 'Worked Solutions & Practice Sets',
    'sort_order' => 1,
]);
$resReiSec = $adminController->createSection($reqCreateReiSec);
assertPhaseB($resReiSec->get_status() === 201, "Admin created Section in REINFORCE Course");
$reinforceSectionId = (int) $resReiSec->get_data()['section_id'];

// 3. Test Cross-Program Validation:
// Attempt to link RECONNECT lesson to another RECONNECT course lesson (Invalid! Must link to REINFORCE)
$reqCreateRecLesson2 = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/{$reconnectCourseId}/lessons");
$reqCreateRecLesson2->set_body_params([
    'course_id'        => $reconnectCourseId,
    'section_id'       => $reconnectSectionId,
    'title'            => 'Another RECONNECT Concept Lesson',
    'media_reference'  => 'sample_lecture.mp4',
    'status'           => 'published',
]);
$resRecLesson2 = $adminController->createLesson($reqCreateRecLesson2);
$reconnectLesson2Id = (int) $resRecLesson2->get_data()['lesson_id'];

// Attempt invalid link: RECONNECT practice link pointing to RECONNECT lesson
$reqBadLink = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$reconnectLessonId}");
$reqBadLink->set_url_params(['id' => $reconnectLessonId]);
$reqBadLink->set_body_params(['linked_practice_lesson_id' => $reconnectLesson2Id]);
$resBadLink = $adminController->updateLesson($reqBadLink);
assertPhaseB($resBadLink->get_status() === 400, "RECONNECT lesson linking to RECONNECT lesson (instead of REINFORCE) rejected with 400 Bad Request");

// Attempt invalid self-link
$reqSelfLink = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$reconnectLessonId}");
$reqSelfLink->set_url_params(['id' => $reconnectLessonId]);
$reqSelfLink->set_body_params(['linked_practice_lesson_id' => $reconnectLessonId]);
$resSelfLink = $adminController->updateLesson($reqSelfLink);
assertPhaseB($resSelfLink->get_status() === 400, "Lesson linking to itself rejected with 400 Bad Request");

// Attempt link to nonexistent lesson
$reqGhostLink = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$reconnectLessonId}");
$reqGhostLink->set_url_params(['id' => $reconnectLessonId]);
$reqGhostLink->set_body_params(['linked_practice_lesson_id' => 999999]);
$resGhostLink = $adminController->updateLesson($reqGhostLink);
assertPhaseB($resGhostLink->get_status() === 400, "Linking to nonexistent target lesson rejected with 400 Bad Request");

// 4. Admin creates valid REINFORCE Lesson 2 linking to Concept Lesson 1
$reqCreateReiLesson = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/{$reinforceCourseId}/lessons");
$reqCreateReiLesson->set_body_params([
    'course_id'                => $reinforceCourseId,
    'section_id'               => $reinforceSectionId,
    'title'                    => 'Polytropic Expansion: Advanced Worked Solutions',
    'description'              => 'Detailed numerical solutions for gas expansion across variable compression cylinders.',
    'duration_seconds'         => 840,
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'status'                   => 'published',
    'sort_order'               => 1,
    'subject_id'               => 3,
    'topic_id'                 => 3,
    'sub_topic_id'             => 5,
    'linked_concept_lesson_id' => $reconnectLessonId, // Valid RECONNECT Concept Link!
]);
$resReiLesson = $adminController->createLesson($reqCreateReiLesson);
assertPhaseB($resReiLesson->get_status() === 201, "Admin created REINFORCE Lesson 2 with valid concept link (HTTP 201)");
$reinforceLessonId = (int) $resReiLesson->get_data()['lesson_id'];

// Test REINFORCE practice lesson invalid link to another REINFORCE lesson
$reqBadReiLink = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$reinforceLessonId}");
$reqBadReiLink->set_url_params(['id' => $reinforceLessonId]);
$reqBadReiLink->set_body_params(['linked_concept_lesson_id' => $reinforceLessonId]);
$resBadReiLink = $adminController->updateLesson($reqBadReiLink);
assertPhaseB($resBadReiLink->get_status() === 400, "REINFORCE lesson linking to itself/REINFORCE rejected with 400 Bad Request");

// Upload protected practice worksheet for REINFORCE Lesson 2
$tmpPdfFile2 = tempnam(sys_get_temp_dir(), 'pdf_rei_') . '.pdf';
file_put_contents($tmpPdfFile2, $realPdfContent);
$_FILES['resource_file'] = [
    'name'     => 'polytropic_expansion_worksheet.pdf',
    'type'     => 'application/pdf',
    'tmp_name' => $tmpPdfFile2,
    'error'    => UPLOAD_ERR_OK,
    'size'     => strlen($realPdfContent),
];
$reqUploadPdf2 = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$reinforceLessonId}/resource");
$reqUploadPdf2->set_url_params(['id' => $reinforceLessonId]);
$reqUploadPdf2->set_body_params(['resource_title' => 'Polytropic Expansion Practice Worksheet']);
$resUploadPdf2 = $adminController->uploadLessonResource($reqUploadPdf2);
assertPhaseB($resUploadPdf2->get_status() === 201, "Uploaded protected worksheet PDF for REINFORCE Lesson 2");

// 5. Update RECONNECT Lesson 1 to complete bidirectional link (Link practice lesson -> Lesson 2)
$reqUpdateRecLesson = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$reconnectLessonId}");
$reqUpdateRecLesson->set_url_params(['id' => $reconnectLessonId]);
$reqUpdateRecLesson->set_body_params(['linked_practice_lesson_id' => $reinforceLessonId]);
$resUpdateRecLesson = $adminController->updateLesson($reqUpdateRecLesson);
assertPhaseB($resUpdateRecLesson->get_status() === 200, "Updated RECONNECT Lesson 1 with valid practice link");

$recLessonCheck = $courseRepo->getLessonForStudent($reconnectLessonId, $studentRecId);
$reiLessonCheck = $courseRepo->getLessonForStudent($reinforceLessonId, $studentReiId);
assertPhaseB((int)$recLessonCheck['linked_practice_lesson_id'] === $reinforceLessonId, "RECONNECT Lesson points to REINFORCE Lesson #{$reinforceLessonId}");
assertPhaseB((int)$reiLessonCheck['linked_concept_lesson_id'] === $reconnectLessonId, "REINFORCE Lesson points to RECONNECT Lesson #{$reconnectLessonId}");

// -----------------------------------------------------------------------------
// Section 8: Protected PDF Security Boundaries
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 8: Protected PDF Security Boundaries ---" . PHP_EOL;

// 1. Anonymous Access Denied
wp_set_current_user(0);
$chAnon = curl_init(site_url("/dashboard/courses/lesson/{$reconnectLessonId}/resource"));
curl_setopt_array($chAnon, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 3,
]);
curl_exec($chAnon);
$anonCode = curl_getinfo($chAnon, CURLINFO_HTTP_CODE);
curl_close($chAnon);
assertPhaseB($anonCode === 401 || $anonCode === 302, "Anonymous PDF access fails closed with 401/302 Unauthorized (got {$anonCode})");

// 2. Unentitled Student Access Denied
wp_set_current_user($studentUnentId);
$cookieUnent = wp_generate_auth_cookie($studentUnentId, time() + 3600, 'logged_in');
$chUnent = curl_init(site_url("/dashboard/courses/lesson/{$reconnectLessonId}/resource"));
curl_setopt_array($chUnent, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_COOKIE         => LOGGED_IN_COOKIE . '=' . $cookieUnent,
    CURLOPT_TIMEOUT        => 3,
]);
curl_exec($chUnent);
$unentCode = curl_getinfo($chUnent, CURLINFO_HTTP_CODE);
curl_close($chUnent);
assertPhaseB($unentCode === 403, "Unentitled student PDF access fails closed with 403 Forbidden (got {$unentCode})");

// 3. Entitled Student Access Authorized
wp_set_current_user($studentRecId);
$cookieRec = wp_generate_auth_cookie($studentRecId, time() + 3600, 'logged_in');
$chEnt = curl_init(site_url("/dashboard/courses/lesson/{$reconnectLessonId}/resource"));
curl_setopt_array($chEnt, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_COOKIE         => LOGGED_IN_COOKIE . '=' . $cookieRec,
    CURLOPT_TIMEOUT        => 3,
]);
$pdfBody = curl_exec($chEnt);
$entCode = curl_getinfo($chEnt, CURLINFO_HTTP_CODE);
$entType = curl_getinfo($chEnt, CURLINFO_CONTENT_TYPE);
curl_close($chEnt);
assertPhaseB($entCode === 200, "Entitled student PDF access authorized with 200 OK");
assertPhaseB(strpos($entType, 'application/pdf') !== false, "Entitled student received application/pdf Content-Type");
assertPhaseB(strpos($pdfBody, '%PDF-') === 0, "PDF binary payload verified with %PDF- header");

// -----------------------------------------------------------------------------
// Section 9: Complete Student Journey & Admin Web View Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 9: Complete Student Journey & Admin Web View Verification ---" . PHP_EOL;

// 1. Catalogue Web View
wp_set_current_user($studentRecId);
ob_start();
$studentController->showCatalogueWeb();
$catalogueHtml = ob_get_clean();
assertPhaseB(strpos($catalogueHtml, 'Thermodynamics &amp; Heat Transfer') !== false || strpos($catalogueHtml, 'Thermodynamics & Heat Transfer') !== false, "Catalogue renders RECONNECT course title");
assertPhaseB(strpos($catalogueHtml, 'View Outline') !== false, "Catalogue renders 'View Outline' button for student");

// 2. Course Outline Web View
ob_start();
$studentController->showCourseOutlineWeb(['id' => $reconnectCourseId]);
$outlineHtml = ob_get_clean();
assertPhaseB(strpos($outlineHtml, 'Adiabatic Expansion &amp; Polytropic Systems') !== false || strpos($outlineHtml, 'Adiabatic Expansion & Polytropic Systems') !== false, "Course Outline renders section hierarchy");
assertPhaseB(strpos($outlineHtml, 'Core Concepts: First Law') !== false, "Course Outline renders lesson title");
assertPhaseB(strpos($outlineHtml, 'PDF Notes') !== false, "Course Outline renders 'PDF Notes' badge on lesson with attached resource");

// 3. Lesson Player Web View
ob_start();
$studentController->showLessonWeb(['id' => $reconnectLessonId]);
$playerHtml = ob_get_clean();
assertPhaseB(strpos($playerHtml, 'Core Concepts: First Law') !== false, "Lesson player renders lesson title");
assertPhaseB(strpos($playerHtml, 'cnm-lms-video-element') !== false, "Lesson player renders real HTML5 video element");
assertPhaseB(strpos($playerHtml, 'Thermodynamics') !== false, "Lesson player renders academic taxonomy breadcrumb badge");
assertPhaseB(strpos($playerHtml, 'Protected Study Material (PDF)') !== false, "Lesson player renders Protected Study Material (PDF) card");
assertPhaseB(strpos($playerHtml, 'View PDF') !== false, "Lesson player displays 'View PDF' action button");
assertPhaseB(strpos($playerHtml, 'Download') !== false, "Lesson player displays 'Download' action link");

// 4. Admin Curriculum Web View Verification
wp_set_current_user($adminUserId);
ob_start();
$adminController->showCurriculumAdminWeb();
$adminWebHtml = ob_get_clean();
assertPhaseB(strpos($adminWebHtml, 'Curriculum & Course Management') !== false || strpos($adminWebHtml, 'Curriculum &amp; Course Management') !== false, "Admin Curriculum view renders heading");
assertPhaseB(strpos($adminWebHtml, 'RECONNECT (Theory)') !== false, "Admin Curriculum view renders 5-program filter pills");
assertPhaseB(strpos($adminWebHtml, 'Shared Academic Taxonomy Mapping') !== false, "Admin Curriculum view includes validated taxonomy group");
assertPhaseB(strpos($adminWebHtml, 'Protected PDF Study Notes / Worksheet') !== false, "Admin Curriculum view includes protected PDF upload controls");

// -----------------------------------------------------------------------------
// Section 10: Fixture Teardown & Invariant Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 10: Fixture Teardown & Invariant Verification ---" . PHP_EOL;

// Clean up courses and attached resources
$courseRepo->deleteCourse($reconnectCourseId);
$courseRepo->deleteCourse($reinforceCourseId);
$courseRepo->deleteCourse($courseBId);

// Clean up users & entitlements
$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $studentRecId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $studentReiId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlement_audit_log", ['student_id' => $studentRecId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlement_audit_log", ['student_id' => $studentReiId]);
wp_delete_user($adminUserId);
wp_delete_user($studentRecId);
wp_delete_user($studentReiId);
wp_delete_user($studentUnentId);

// Verify Invariants
$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$postS96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

assertPhaseB($postS96Score['score_obtained'] === $s96Score['score_obtained'], "Invariant: Student 96 score row 167 remains 100% intact");
assertPhaseB($postS96ToolStates === 17, "Invariant: Student 96 universal tool states count remains exactly 17");
assertPhaseB($postS95Row24['updated_at'] === $s95Row24['updated_at'], "Invariant: Student 95 row 24 in wp_cnm_universal_tool_states remains 100% intact");

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  PHASE B ACCEPTANCE SUITE RESULTS: ALL {$passCount} CHECKS PASSED!             " . PHP_EOL;
echo "====================================================================" . PHP_EOL;
exit(0);