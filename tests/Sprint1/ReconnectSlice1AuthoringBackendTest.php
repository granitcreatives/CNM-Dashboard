<?php
declare(strict_types=1);

/**
 * RECONNECT v1 Slice 1 Backend Integration Suite — Authoring Pipeline & Admin Metadata Management
 *
 * Verifies:
 * 1. Pre-run & post-run protected historical database invariants
 * 2. Strict RBAC isolation (Admin 200, Student 403, Parent 403, Mentor 403, Unauthenticated 401)
 * 3. CSRF nonce validation on mutations (missing/invalid nonce 403, valid nonce succeeds)
 * 4. Idempotent action_id replay (repeated mutation returns cached response without duplicate side effects)
 * 5. Durable content IDs across renames (visual_id, formula_id, section_id, question_id)
 * 6. Authoring Tree & Taxonomy retrieval
 * 7. Canonical subtopic validation (Gate 5) & Canonical linked REINFORCE practice validation (Gate 6)
 * 8. All 6 publishing readiness validation gates & hard-blocked 422 Unprocessable Entity on incomplete publish
 * 9. Successful publishing when all 6 validation gates pass (200 OK)
 * 10. Entitlement-aware Student Preview simulation (entitled full access vs unentitled locked CTA)
 * 11. Safe cleanup of all disposable test fixtures in finally block
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\Services\Reconnect\ReconnectAuthoringService;
use CNM\Dashboard\App\Controllers\Reconnect\ReconnectAuthoringController;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\EntitlementRepository;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertSlice1(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

echo "\n====================================================================\n";
echo "  RECONNECT v1 SLICE 1 (AUTHORING PIPELINE) BACKEND SUITE\n";
echo "====================================================================\n\n";

// -----------------------------------------------------------------------------
// 1. Pre-Run Database Invariants Check
// -----------------------------------------------------------------------------
echo "--- 1. Pre-Run Database Invariants ---\n";

$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

assertSlice1($s96ScoreBefore && abs((float) $s96ScoreBefore['score_obtained'] - 175.00) < 0.01, 'Pre-check: Student 96 score row 167 = 175.00');
assertSlice1($s96ToolsBefore === 17, 'Pre-check: Student 96 universal tool states count = 17');
assertSlice1(!empty($s95Row24Before) && ($s95Row24Before['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Pre-check: Student 95 row 24 intact');
assertSlice1($rev336Before === 2, 'Pre-check: Founder review rows 336 and 337 intact');

if ($failed > 0) {
    fwrite(STDERR, "FATAL: Pre-test database invariant check failed. Aborting.\n");
    exit(1);
}

$uid = substr(md5(uniqid('s1_be_', true)), 0, 8);
$container        = Container::getInstance();
$courseRepo       = $container->make(CourseRepository::class);
$checkpointRepo   = $container->make(CheckpointRepository::class);
$entRepo          = $container->make(EntitlementRepository::class);
$authoringService = $container->make(ReconnectAuthoringService::class);
$authoringCtrl    = $container->make(ReconnectAuthoringController::class);

$createdCourseIds = [];
$createdUserIds   = [];

// Clean up any lingering test fixture courses from previous interrupted runs
$orphanedCourseIds = $wpdb->get_col("SELECT id FROM {$p}cnm_courses WHERE id IN (1683, 1684) OR slug LIKE 'auth-test-course-%' OR slug LIKE 'rf-test-course-%' OR slug LIKE 'mechanics-calc-%' OR slug LIKE 'rf-drills-%'");
if (!empty($orphanedCourseIds)) {
    foreach ($orphanedCourseIds as $oldCid) {
        $oldCid = (int) $oldCid;
        $courseRepo->deleteCourse($oldCid);
    }
}
$wpdb->query("DELETE FROM {$p}cnm_course_sections WHERE course_id IN (1683, 1684)");
$wpdb->query("DELETE FROM {$p}cnm_course_lessons WHERE course_id IN (1683, 1684)");
delete_option('cnm_course_meta_1683');
delete_option('cnm_course_meta_1684');
$wpdb->query("DELETE FROM {$p}options WHERE option_name LIKE '_transient_cnm_rec_act_%' OR option_name LIKE '_transient_timeout_cnm_rec_act_%'");

try {
    // -------------------------------------------------------------------------
    // 2. Seed Disposable Users (Admin, Student, Parent, Mentor) & RBAC Verification
    // -------------------------------------------------------------------------
    echo "\n--- 2. Seed Disposable Users & Strict RBAC Verification ---\n";

    $adminUser = wp_create_user("s1_admin_{$uid}", 'Pass123!@#', "s1_admin_{$uid}@test.local");
    $uAdmin = new \WP_User($adminUser);
    $uAdmin->set_role('administrator');
    $createdUserIds[] = $adminUser;

    $studentUser = wp_create_user("s1_stu_{$uid}", 'Pass123!@#', "s1_stu_{$uid}@test.local");
    $uStudent = new \WP_User($studentUser);
    $uStudent->set_role('student');
    $createdUserIds[] = $studentUser;

    $parentUser = wp_create_user("s1_par_{$uid}", 'Pass123!@#', "s1_par_{$uid}@test.local");
    $uParent = new \WP_User($parentUser);
    $uParent->set_role('parent');
    $createdUserIds[] = $parentUser;

    $mentorUser = wp_create_user("s1_men_{$uid}", 'Pass123!@#', "s1_men_{$uid}@test.local");
    $uMentor = new \WP_User($mentorUser);
    $uMentor->set_role('mentor');
    $createdUserIds[] = $mentorUser;

    // Test RBAC on GET /admin/reconnect-authoring/lessons
    wp_set_current_user(0);
    $unauthReq = new \WP_REST_Request('GET', '/cnm-dashboard/v1/admin/reconnect-authoring/lessons');
    $unauthRes = $authoringCtrl->listLessons($unauthReq);
    assertSlice1($unauthRes->get_status() === 401, 'Anonymous request returns 401 Unauthorized');

    wp_set_current_user($studentUser);
    $stuReq = new \WP_REST_Request('GET', '/cnm-dashboard/v1/admin/reconnect-authoring/lessons');
    $stuRes = $authoringCtrl->listLessons($stuReq);
    assertSlice1($stuRes->get_status() === 403, 'Student request returns 403 Forbidden');

    wp_set_current_user($parentUser);
    $parReq = new \WP_REST_Request('GET', '/cnm-dashboard/v1/admin/reconnect-authoring/lessons');
    $parRes = $authoringCtrl->listLessons($parReq);
    assertSlice1($parRes->get_status() === 403, 'Parent request returns 403 Forbidden');

    wp_set_current_user($mentorUser);
    $menReq = new \WP_REST_Request('GET', '/cnm-dashboard/v1/admin/reconnect-authoring/lessons');
    $menRes = $authoringCtrl->listLessons($menReq);
    assertSlice1($menRes->get_status() === 403, 'Mentor request returns 403 Forbidden');

    wp_set_current_user($adminUser);
    $adminReq = new \WP_REST_Request('GET', '/cnm-dashboard/v1/admin/reconnect-authoring/lessons');
    $adminRes = $authoringCtrl->listLessons($adminReq);
    assertSlice1($adminRes->get_status() === 200, 'Admin request returns 200 OK');

    // -------------------------------------------------------------------------
    // 3. Seed Course, Section & Linked REINFORCE Practice
    // -------------------------------------------------------------------------
    echo "\n--- 3. Seed Test Course & Section ---\n";

    $recCourseId = $courseRepo->createCourse([
        'title'           => "Authoring Test Course ({$uid})",
        'slug'            => "auth-test-course-{$uid}",
        'product_code'    => 'reconnect',
        'status'          => 'published',
        'is_test_fixture' => 1,
    ]);
    $createdCourseIds[] = $recCourseId;

    $recSecId = $courseRepo->createSection([
        'course_id'  => $recCourseId,
        'title'      => "Authoring Mechanics Section",
        'sort_order' => 1,
    ]);

    // REINFORCE Course for Canonical Practice Handoff
    $rfCourseId = $courseRepo->createCourse([
        'title'           => "REINFORCE Practice Test Course ({$uid})",
        'slug'            => "rf-test-course-{$uid}",
        'product_code'    => 'reinforce',
        'status'          => 'published',
        'is_test_fixture' => 1,
    ]);
    $createdCourseIds[] = $rfCourseId;

    $rfSecId = $courseRepo->createSection([
        'course_id'  => $rfCourseId,
        'title'      => "REINFORCE Problem Drills",
        'sort_order' => 1,
    ]);

    $rfLessonId = $courseRepo->createLesson([
        'course_id'       => $rfCourseId,
        'section_id'      => $rfSecId,
        'title'           => "Kinematics Practice Set 1",
        'slug'            => "kinematics-practice-1-{$uid}",
        'status'          => 'published',
        'media_reference' => 'rf-fixture-01',
        'duration_seconds'=> 600,
        'sort_order'      => 1,
        'is_test_fixture' => 1,
    ]);

    // Seed a DRAFT REINFORCE lesson to test gate 6 draft rejection
    $rfDraftLessonId = $courseRepo->createLesson([
        'course_id'               => $rfCourseId,
        'section_id'              => $rfSecId,
        'title'                   => "Kinematics Practice Set Draft",
        'slug'                    => "kinematics-practice-draft-{$uid}",
        'status'                  => 'draft',
        'allow_empty_media_draft' => true,
        'sort_order'              => 2,
        'is_test_fixture'         => 1,
    ]);

    // -------------------------------------------------------------------------
    // 4. CSRF Nonce Validation on Mutations & Idempotent action_id Replay
    // -------------------------------------------------------------------------
    echo "\n--- 4. CSRF Nonce Validation & Idempotent action_id Replay ---\n";

    $validNonce = wp_create_nonce('wp_rest');

    // Mutation with NO nonce must return 403 invalid_nonce
    $noNonceReq = new \WP_REST_Request('POST', '/cnm-dashboard/v1/admin/reconnect-authoring/lessons');
    $noNonceReq->set_body_params([
        'section_id' => $recSecId,
        'title'      => 'Projectile Motion Proof',
    ]);
    $noNonceRes = $authoringCtrl->createLesson($noNonceReq);
    assertSlice1($noNonceRes->get_status() === 403 && $noNonceRes->get_data()['error'] === 'invalid_nonce', 'Mutation without CSRF nonce returns 403 invalid_nonce');

    // Mutation with INVALID nonce must return 403 invalid_nonce
    $badNonceReq = new \WP_REST_Request('POST', '/cnm-dashboard/v1/admin/reconnect-authoring/lessons');
    $badNonceReq->set_header('x-wp-nonce', 'bad_fake_nonce_value');
    $badNonceReq->set_body_params([
        'section_id' => $recSecId,
        'title'      => 'Projectile Motion Proof',
    ]);
    $badNonceRes = $authoringCtrl->createLesson($badNonceReq);
    assertSlice1($badNonceRes->get_status() === 403 && $badNonceRes->get_data()['error'] === 'invalid_nonce', 'Mutation with invalid CSRF nonce returns 403 invalid_nonce');

    // Mutation with VALID nonce and action_id succeeds
    $actionId = 'act_create_' . $uid;
    $createReq = new \WP_REST_Request('POST', '/cnm-dashboard/v1/admin/reconnect-authoring/lessons');
    $createReq->set_header('x-wp-nonce', $validNonce);
    $createReq->set_header('x-action-id', $actionId);
    $createReq->set_body_params([
        'action_id'  => $actionId,
        'section_id' => $recSecId,
        'title'      => 'Projectile Motion Proof',
        'slug'       => "projectile-motion-proof-{$uid}",
        'content'    => 'First-principles breakdown of independent orthogonal axes.',
    ]);
    $createRes = $authoringCtrl->createLesson($createReq);
    assertSlice1($createRes->get_status() === 201, 'Mutation with valid CSRF nonce returns 201 Created');
    $createdData = $createRes->get_data();
    $lessonId = (int) $createdData['lesson_id'];
    assertSlice1($lessonId > 0, 'Returned valid new lesson ID');

    // Idempotent action_id replay: Re-sending identical action_id returns cached response
    $replayRes = $authoringCtrl->createLesson($createReq);
    assertSlice1($replayRes->get_status() === 201, 'Replayed action_id returns 201 status');
    assertSlice1(!empty($replayRes->get_data()['idempotent_replay']), 'Response includes idempotent_replay: true marker');
    assertSlice1((int) $replayRes->get_data()['lesson_id'] === $lessonId, 'Replayed action_id returns identical lesson ID');

    // Reusing action_id with altered payload MUST return 409 Conflict
    $conflictReq = new \WP_REST_Request('POST', '/cnm-dashboard/v1/admin/reconnect-authoring/lessons');
    $conflictReq->set_header('x-wp-nonce', $validNonce);
    $conflictReq->set_header('x-action-id', $actionId);
    $conflictReq->set_body_params([
        'action_id'  => $actionId,
        'section_id' => $recSecId,
        'title'      => 'Different Conflicting Title',
        'slug'       => "projectile-motion-conflict-{$uid}",
        'content'    => 'Altered content payload.',
    ]);
    $conflictRes = $authoringCtrl->createLesson($conflictReq);
    assertSlice1($conflictRes->get_status() === 409, 'Reusing action_id with altered payload returns 409 Conflict');
    assertSlice1(($conflictRes->get_data()['error'] ?? '') === 'action_id_conflict', '409 response has error action_id_conflict');

    // -------------------------------------------------------------------------
    // 5. Initial Validation Gates & 422 Unprocessable Entity on Incomplete Publish
    // -------------------------------------------------------------------------
    echo "\n--- 5. Initial Validation Gates & 422 on Incomplete Publish ---\n";

    $valReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/validate");
    $valReq->set_param('id', $lessonId);
    $valRes = $authoringCtrl->validateLesson($valReq);
    assertSlice1($valRes->get_status() === 200, 'validateLesson returns 200');
    $valData = $valRes->get_data()['validation'];
    assertSlice1($valData['can_publish'] === false, 'Initial blank lesson cannot be published');
    assertSlice1(!empty($valData['errors']), 'Validation reports blocking errors on blank lesson');

    // Attempting to publish without passing gates MUST return 422 and NOT cache action_id
    $failActionId = 'act_pub_fail_' . $uid;
    $pubFailReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/publish");
    $pubFailReq->set_param('id', $lessonId);
    $pubFailReq->set_header('x-wp-nonce', $validNonce);
    $pubFailReq->set_header('x-action-id', $failActionId);
    $pubFailReq->set_body_params(['action_id' => $failActionId, 'force' => false]);
    $pubFailRes = $authoringCtrl->publishLesson($pubFailReq);
    assertSlice1($pubFailRes->get_status() === 422, 'POST /publish returns 422 Unprocessable Entity when gates fail');
    assertSlice1($pubFailRes->get_data()['can_publish'] === false, 'can_publish reports false in 422 response');

    // Verify 422 response is NOT cached under action_id
    $cachedFail = get_transient('cnm_rec_act_' . md5($adminUser . '_' . $failActionId));
    assertSlice1($cachedFail === false, 'Failed 422 response is not cached under action_id');

    // -------------------------------------------------------------------------
    // 6. Durable Content IDs across Renames (visual_id, formula_id, section_id, question_id)
    // -------------------------------------------------------------------------
    echo "\n--- 6. Incrementally Author Components & Verify Durable Content IDs ---\n";

    // A. Video & Captions (Satisfies Gates 1 & 2)
    $mediaReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/media");
    $mediaReq->set_param('id', $lessonId);
    $mediaReq->set_header('x-wp-nonce', $validNonce);
    $mediaReq->set_body_params([
        'video_url' => 'https://cdn.example.com/videos/kinematics-proof.mp4',
        'duration'  => 840,
    ]);
    $mediaRes = $authoringCtrl->saveMedia($mediaReq);
    assertSlice1($mediaRes->get_status() === 200, 'saveMedia returns 200');

    $capReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/captions");
    $capReq->set_param('id', $lessonId);
    $capReq->set_header('x-wp-nonce', $validNonce);
    $capReq->set_body_params([
        'captions_url' => 'https://cdn.example.com/captions/kinematics-proof.vtt',
    ]);
    $capRes = $authoringCtrl->saveCaptions($capReq);
    assertSlice1($capRes->get_status() === 200, 'saveCaptions returns 200');

    // B. Concept Visual with Durable visual_id
    $visReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/visuals");
    $visReq->set_param('id', $lessonId);
    $visReq->set_header('x-wp-nonce', $validNonce);
    $visReq->set_body_params([
        'id'       => 'vis_parabola_01',
        'title'    => 'Parabolic Vector Decomposition',
        'caption'  => 'Independence of horizontal velocity and vertical gravitational acceleration.',
        'url'      => 'https://cdn.example.com/visuals/parabola.png',
        'labels'   => ['vx = v*cos(theta)', 'vy = v*sin(theta) - gt'],
    ]);
    $visRes = $authoringCtrl->saveVisual($visReq);
    assertSlice1($visRes->get_status() === 201, 'saveVisual returns 201 Created');
    assertSlice1($visRes->get_data()['visual']['id'] === 'vis_parabola_01', 'Visual created with id vis_parabola_01');

    // Test durable visual_id on title edit: id must remain vis_parabola_01
    $visEditReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/visuals");
    $visEditReq->set_param('id', $lessonId);
    $visEditReq->set_header('x-wp-nonce', $validNonce);
    $visEditReq->set_body_params([
        'id'       => 'vis_parabola_01',
        'title'    => 'Renamed Parabolic Decomposition Title',
        'caption'  => 'Updated caption text.',
    ]);
    $visEditRes = $authoringCtrl->saveVisual($visEditReq);
    assertSlice1($visEditRes->get_data()['visual']['id'] === 'vis_parabola_01', 'Durable visual_id vis_parabola_01 preserved across title edit');

    // C. Formula Cards with Validity Conditions & Durable formula_id
    // First, verify formula card without conditions FAILS Gate 3
    $fcEmptyReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/formula-cards");
    $fcEmptyReq->set_param('id', $lessonId);
    $fcEmptyReq->set_header('x-wp-nonce', $validNonce);
    $fcEmptyReq->set_body_params([
        'formula_cards' => [
            [
                'id'         => 'fc_range_blank',
                'title'      => 'Horizontal Range on Flat Ground',
                'formula'    => 'R = \\frac{u^2 \\sin(2\\theta)}{g}',
                'conditions' => '', // Blank conditions
            ],
        ],
    ]);
    $authoringCtrl->saveFormulaCards($fcEmptyReq);
    $valEmptyFc = $authoringService->validateLesson($lessonId);
    assertSlice1($valEmptyFc['gates']['concept_support']['passed'] === false, 'Gate 3 fails when formula card has empty conditions');

    // Now save formula cards with full validity conditions
    $fcReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/formula-cards");
    $fcReq->set_param('id', $lessonId);
    $fcReq->set_header('x-wp-nonce', $validNonce);
    $fcReq->set_body_params([
        'formula_cards' => [
            [
                'id'              => 'fc_range',
                'title'           => 'Horizontal Range on Flat Ground',
                'formula'         => 'R = \\frac{u^2 \\sin(2\\theta)}{g}',
                'conditions'      => 'Launch and landing at identical vertical elevation (y0 = yf).',
                'validity_bounds' => '0 <= theta <= 90 deg, uniform g, zero aerodynamic drag.',
                'caveats'         => 'DO NOT use when launching off a cliff or onto an incline.',
                'units'           => 'meters (m)',
            ],
            [
                'id'              => 'fc_max_height',
                'title'           => 'Maximum Trajectory Height',
                'formula'         => 'H = \\frac{u^2 \\sin^2(\\theta)}{2g}',
                'conditions'      => 'Measured relative to launch plane.',
                'validity_bounds' => 'Uniform gravity field.',
                'caveats'         => 'Vertical velocity component vy is strictly zero at apex.',
                'units'           => 'meters (m)',
            ],
        ],
    ]);
    $fcRes = $authoringCtrl->saveFormulaCards($fcReq);
    assertSlice1($fcRes->get_status() === 200, 'saveFormulaCards returns 200');
    $storedCards = $fcRes->get_data()['formula_cards'];
    assertSlice1(count($storedCards) === 2, 'Stored 2 formula cards with validity conditions');
    assertSlice1($storedCards[0]['id'] === 'fc_range', 'Durable formula_id fc_range preserved');

    // Test durable formula_id on rename:
    $storedCards[0]['title'] = 'Renamed Range Formula Title';
    $fcEditReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/formula-cards");
    $fcEditReq->set_param('id', $lessonId);
    $fcEditReq->set_header('x-wp-nonce', $validNonce);
    $fcEditReq->set_body_params(['formula_cards' => $storedCards]);
    $fcEditRes = $authoringCtrl->saveFormulaCards($fcEditReq);
    assertSlice1($fcEditRes->get_data()['formula_cards'][0]['id'] === 'fc_range', 'Durable formula_id fc_range preserved across title rename');

    // D. Predict-Explore-Explain (PEE) Specification
    $peeReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/pee-spec");
    $peeReq->set_param('id', $lessonId);
    $peeReq->set_header('x-wp-nonce', $validNonce);
    $peeReq->set_body_params([
        'prompt'                 => 'If launch angle is increased from 30 deg to 60 deg with fixed speed u, how does horizontal range change?',
        'expected_observations'  => 'Horizontal range is identical because sin(2*30) = sin(60) = sin(120) = sin(2*60).',
        'conceptual_explanation' => 'Complementary angles (theta and 90 - theta) yield identical horizontal ranges because sin(2*(90-theta)) = sin(180-2*theta) = sin(2*theta).',
        'variable_sliders'       => [
            ['name' => 'theta', 'min' => 0, 'max' => 90, 'default' => 45],
            ['name' => 'velocity', 'min' => 10, 'max' => 100, 'default' => 30],
        ],
    ]);
    $peeRes = $authoringCtrl->savePeeSpec($peeReq);
    assertSlice1($peeRes->get_status() === 200, 'savePeeSpec returns 200');

    // E. Durable section_id test: updating lesson title does NOT change section_id
    $titleEditReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}");
    $titleEditReq->set_param('id', $lessonId);
    $titleEditReq->set_header('x-wp-nonce', $validNonce);
    $titleEditReq->set_body_params(['title' => 'Projectile Motion: Vector Decomposition (Renamed)']);
    $titleEditRes = $authoringCtrl->updateLesson($titleEditReq);
    assertSlice1($titleEditRes->get_status() === 200, 'updateLesson title returns 200');
    $dbLesson = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}cnm_course_lessons WHERE id = %d", $lessonId), ARRAY_A);
    assertSlice1((int) $dbLesson['section_id'] === $recSecId, 'Durable section_id untouched after lesson title edit');

    // F. Concept Check Checkpoint with Durable Question ID
    $chkReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/checkpoint");
    $chkReq->set_param('id', $lessonId);
    $chkReq->set_header('x-wp-nonce', $validNonce);
    $chkReq->set_body_params([
        'title'           => 'Trajectory Apex Concept Check',
        'type'            => 'lesson_quiz',
        'pass_percentage' => 80,
        'questions'       => [
            [
                'question_text'    => 'At the peak of projectile motion, what is the net acceleration of the object (ignoring air resistance)?',
                'explanation'      => 'Gravity acts continuously downward with constant magnitude g regardless of instantaneous velocity.',
                'hint'             => 'Newton second law: F = m*a. What forces act after launch?',
                'choices'          => [
                    ['id' => 'c1', 'text' => 'Zero'],
                    ['id' => 'c2', 'text' => 'g downward'],
                    ['id' => 'c3', 'text' => 'g in the direction of motion'],
                ],
                'correct_choice_id'=> 'c2',
                'sort_order'       => 1,
            ],
        ],
    ]);
    $chkRes = $authoringCtrl->saveCheckpoint($chkReq);
    assertSlice1($chkRes->get_status() === 200, 'saveCheckpoint returns 200');
    $checkpointQuestions = $chkRes->get_data()['checkpoint']['questions'] ?? [];
    $originalQId = !empty($checkpointQuestions[0]['id']) ? (int) $checkpointQuestions[0]['id'] : 0;
    assertSlice1($originalQId > 0, "Created checkpoint question with PK ID {$originalQId}");

    // Test durable question_id on edit
    $chkEditReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/checkpoint");
    $chkEditReq->set_param('id', $lessonId);
    $chkEditReq->set_header('x-wp-nonce', $validNonce);
    $chkEditReq->set_body_params([
        'title'           => 'Trajectory Apex Concept Check',
        'type'            => 'lesson_quiz',
        'pass_percentage' => 80,
        'questions'       => [
            [
                'id'               => $originalQId,
                'question_text'    => 'At maximum trajectory height, what is the vertical acceleration?',
                'explanation'      => 'Updated explanation: Gravity is uniform and always g downward.',
                'choices'          => [
                    ['id' => 'c1', 'text' => 'Zero'],
                    ['id' => 'c2', 'text' => 'g downward'],
                ],
                'correct_choice_id'=> 'c2',
                'sort_order'       => 1,
            ],
        ],
    ]);
    $chkEditRes = $authoringCtrl->saveCheckpoint($chkEditReq);
    $updatedQId = (int) ($chkEditRes->get_data()['checkpoint']['questions'][0]['id'] ?? 0);
    assertSlice1($updatedQId === $originalQId, "Durable question_id {$originalQId} preserved across question prompt edit");

    // G. Concept Handbook with Durable Handbook Section ID
    $hbReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/handbook");
    $hbReq->set_param('id', $lessonId);
    $hbReq->set_header('x-wp-nonce', $validNonce);
    $hbReq->set_body_params([
        'sections' => [
            [
                'id'       => 'sec_deriv_01',
                'title'    => 'Trajectory Equation Derivation',
                'content'  => 'Eliminating parameter t yields the parabola equation.',
                'formulas' => ['y = x\\tan(\\theta) - \\frac{gx^2}{2u^2\\cos^2(\\theta)}'],
            ],
        ],
    ]);
    $hbRes = $authoringCtrl->saveHandbook($hbReq);
    assertSlice1($hbRes->get_status() === 200, 'saveHandbook returns 200');
    $hbSections = $hbRes->get_data()['handbook']['sections'] ?? [];
    assertSlice1(!empty($hbSections[0]['id']) && $hbSections[0]['id'] === 'sec_deriv_01', 'Durable handbook section_id preserved');

    // Handbook section title edit preserves id
    $hbSections[0]['title'] = 'Renamed Derivation Title';
    $hbEditReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/handbook");
    $hbEditReq->set_param('id', $lessonId);
    $hbEditReq->set_header('x-wp-nonce', $validNonce);
    $hbEditReq->set_body_params(['sections' => $hbSections]);
    $hbEditRes = $authoringCtrl->saveHandbook($hbEditReq);
    assertSlice1($hbEditRes->get_data()['handbook']['sections'][0]['id'] === 'sec_deriv_01', 'Durable handbook section_id preserved across title rename');

    // -------------------------------------------------------------------------
    // 7. Test Canonical Subtopic (Gate 5) & Linked Practice (Gate 6) Validation
    // -------------------------------------------------------------------------
    echo "\n--- 7. Test Canonical Subtopic (Gate 5) & Linked Practice (Gate 6) Validation ---\n";

    // Test Gate 5 with non-existent subtopic ID
    $badTaxReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}");
    $badTaxReq->set_param('id', $lessonId);
    $badTaxReq->set_header('x-wp-nonce', $validNonce);
    $badTaxReq->set_body_params(['sub_topic_id' => 999999]);
    $authoringCtrl->updateLesson($badTaxReq);
    $valBadTax = $authoringService->validateLesson($lessonId);
    assertSlice1($valBadTax['gates']['subtopic']['passed'] === false, 'Gate 5 fails with non-existent sub_topic_id 999999');

    // Test Gate 6 with DRAFT reinforce lesson
    $tax = $authoringService->getAcademicTaxonomyTree();
    $validSubTopicId = !empty($tax[0]['topics'][0]['subtopics'][0]['sub_topic_id'])
        ? (int) $tax[0]['topics'][0]['subtopics'][0]['sub_topic_id']
        : (int) $wpdb->get_var("SELECT sub_topic_id FROM {$p}cnm_academic_sub_topics LIMIT 1");

    $draftRfReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}");
    $draftRfReq->set_param('id', $lessonId);
    $draftRfReq->set_header('x-wp-nonce', $validNonce);
    $draftRfReq->set_body_params([
        'sub_topic_id'              => $validSubTopicId,
        'linked_practice_lesson_id' => $rfDraftLessonId,
    ]);
    $authoringCtrl->updateLesson($draftRfReq);
    $valDraftRf = $authoringService->validateLesson($lessonId);
    assertSlice1($valDraftRf['gates']['linked_practice']['passed'] === false, 'Gate 6 fails when linked REINFORCE lesson is in draft status');

    // Test Gate 6 with PUBLISHED reinforce lesson
    $pubRfReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}");
    $pubRfReq->set_param('id', $lessonId);
    $pubRfReq->set_header('x-wp-nonce', $validNonce);
    $pubRfReq->set_body_params([
        'sub_topic_id'              => $validSubTopicId,
        'linked_practice_lesson_id' => $rfLessonId,
    ]);
    $mapRes = $authoringCtrl->updateLesson($pubRfReq);
    assertSlice1($mapRes->get_status() === 200, 'updateLesson sets valid sub_topic_id and published linked_practice_lesson_id');

    // -------------------------------------------------------------------------
    // 8. Re-Validate 6 Gates Complete & Publish Lesson
    // -------------------------------------------------------------------------
    echo "\n--- 8. Re-Validate All 6 Gates Complete & Publish Lesson ---\n";

    $reValRes = $authoringCtrl->validateLesson($valReq);
    assertSlice1($reValRes->get_status() === 200, 'validateLesson returns 200');
    $reValData = $reValRes->get_data()['validation'];
    assertSlice1($reValData['can_publish'] === true, 'All 6 validation gates pass: can_publish is TRUE');
    assertSlice1(empty($reValData['errors']), 'Zero validation errors remain');

    // Publish lesson (200 OK)
    $pubReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/publish");
    $pubReq->set_param('id', $lessonId);
    $pubReq->set_header('x-wp-nonce', $validNonce);
    $pubReq->set_body_params(['force' => false]);
    $pubRes = $authoringCtrl->publishLesson($pubReq);
    assertSlice1($pubRes->get_status() === 200, 'POST /publish returns 200 OK when all 6 gates pass');
    assertSlice1($pubRes->get_data()['status'] === 'published', 'Lesson status is now published');

    // Unpublish lesson
    $unpubReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/admin/reconnect-authoring/lessons/{$lessonId}/unpublish");
    $unpubReq->set_param('id', $lessonId);
    $unpubReq->set_header('x-wp-nonce', $validNonce);
    $unpubRes = $authoringCtrl->unpublishLesson($unpubReq);
    assertSlice1($unpubRes->get_status() === 200, 'POST /unpublish returns 200 OK');
    assertSlice1($unpubRes->get_data()['status'] === 'draft', 'Lesson status reverts to draft');

    // -------------------------------------------------------------------------
    // 9. Entitlement-Aware Student Preview Simulation
    // -------------------------------------------------------------------------
    echo "\n--- 9. Entitlement-Aware Student Preview Simulation ---\n";

    // Preview as Entitled Student
    $prevEntReq = new \WP_REST_Request('GET', "/cnm-dashboard/v1/admin/reconnect-authoring/preview-data/{$lessonId}");
    $prevEntReq->set_param('id', $lessonId);
    $prevEntReq->set_param('simulate', 'entitled');
    $prevEntRes = $authoringCtrl->getPreviewData($prevEntReq);
    assertSlice1($prevEntRes->get_status() === 200, 'Entitled preview returns 200');
    $entData = $prevEntRes->get_data()['preview'];
    assertSlice1($entData['has_access'] === true, 'Entitled preview has_access is true');
    assertSlice1(!empty($entData['video_url']), 'Entitled preview includes video_url');
    assertSlice1(!empty($entData['formula_cards']), 'Entitled preview includes formula cards');
    assertSlice1(!empty($entData['pee_spec']), 'Entitled preview includes PEE spec');

    // Preview as Unentitled Student
    $prevUnentReq = new \WP_REST_Request('GET', "/cnm-dashboard/v1/admin/reconnect-authoring/preview-data/{$lessonId}");
    $prevUnentReq->set_param('id', $lessonId);
    $prevUnentReq->set_param('simulate', 'unentitled');
    $prevUnentRes = $authoringCtrl->getPreviewData($prevUnentReq);
    assertSlice1($prevUnentRes->get_status() === 200, 'Unentitled preview returns 200');
    $unentData = $prevUnentRes->get_data()['preview'];
    assertSlice1($unentData['has_access'] === false, 'Unentitled preview has_access is false');
    assertSlice1($unentData['lock_reason'] === 'not_entitled', 'Lock reason is not_entitled');
    assertSlice1(!empty($unentData['cta_title']), 'Includes enrollment call-to-action');

} finally {
    // -------------------------------------------------------------------------
    // 10. Safe Cleanup of Disposable Fixtures
    // -------------------------------------------------------------------------
    echo "\n--- 10. Cleanup Disposable Test Fixtures ---\n";

    foreach ($createdCourseIds as $cid) {
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id IN (SELECT id FROM {$p}cnm_checkpoints WHERE lesson_id IN (SELECT id FROM {$p}cnm_course_lessons WHERE section_id IN (SELECT id FROM {$p}cnm_course_sections WHERE course_id = %d)))", $cid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoints WHERE lesson_id IN (SELECT id FROM {$p}cnm_course_lessons WHERE section_id IN (SELECT id FROM {$p}cnm_course_sections WHERE course_id = %d))", $cid));
        $courseRepo->deleteCourse($cid);
    }

    foreach ($createdUserIds as $uidToDelete) {
        wp_delete_user($uidToDelete);
    }

    $wpdb->query("DELETE FROM {$p}options WHERE option_name LIKE '_transient_cnm_rec_act_%' OR option_name LIKE '_transient_timeout_cnm_rec_act_%'");
}

// -----------------------------------------------------------------------------
// 11. Post-Run Database Invariants Check
// -----------------------------------------------------------------------------
echo "\n--- 11. Post-Run Database Invariants Check ---\n";

$s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
$orphanSections = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_course_sections WHERE course_id IN (1683, 1684)");

assertSlice1($s96ScoreAfter && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01, 'Post-check: Student 96 score row 167 = 175.00');
assertSlice1($s96ToolsAfter === 17, 'Post-check: Student 96 universal tool states count = 17');
assertSlice1(!empty($s95Row24After) && ($s95Row24After['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Post-check: Student 95 row 24 intact');
assertSlice1($rev336After === 2, 'Post-check: Founder review rows 336 and 337 intact');
assertSlice1($orphanSections === 0, 'Post-check: 0 orphaned course_sections for courses 1683, 1684');

echo "\n====================================================================\n";
echo "  RECONNECT SLICE 1 BACKEND RESULTS: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n\n";

if ($failed > 0) {
    exit(1);
}
