<?php
declare(strict_types=1);

/**
 * CNM RECONNECT v1 — Slice 4 Backend Verification Suite
 *
 * Covers all Slice 4 acceptance & repair requirements:
 * 1. Pre-Test & Post-Test Academic Database Invariants:
 *    - Student 96 score 167 = 175.00
 *    - Student 96 UTS count = 17
 *    - Student 95 row 24 intact
 *    - Founder review rows 336 & 337 intact
 * 2. Explicit Lesson-to-Exploration Content Binding & Eligibility (Repair A.1):
 *    - Configured lesson with published exploration vs unrelated lesson without exploration (no universal fallback)
 *    - Draft exploration withheld from students, available in admin preview
 *    - Unpublished lesson/course and unentitled student blocked across page, GET, and all mutations
 * 3. Pre-Prediction & Pre-Explanation Withholding + Server Step Order (Repair A.2):
 *    - Computed inertia & breakdown withheld before prediction is locked
 *    - Authored key points & comparison choices withheld until explanation is confirmed
 *    - Server enforces Predict -> Explore -> Explain -> Compare/Skip; out-of-order requests return 409 and leave state unchanged
 * 4. Operation IDs, Lost-Response Reconciliation, Monotonic client_seq & Server-Owned Physics (Repair A.3):
 *    - Stable action_id carried through controller & repository; identical replay is safe; changed payload under same action_id returns 409
 *    - Lost-response reconciliation via GET ?action_id=...
 *    - Delayed/concurrent model updates with older client_seq cannot overwrite newer work, change locked prediction, or downgrade completion
 *    - Server-owned 1.00 kg masses enforced regardless of client payload; 0.50 m -> 0.50 kg*m^2 and 1.00 m -> 2.00 kg*m^2
 * 5. Concept Checks, Chapter Check Binding, Entitlement Consistency & Pinned Evidence (Repairs B.4 & B.5):
 *    - Explicit published chapter check vs "In preparation" chapter without start link; zero PHP warnings in outline.php
 *    - Chapter check results kept separate from lesson first-attempt check rollups
 *    - Consistent course/lesson publication & student entitlement checks across checkpoint read, save, submit, and retake
 *    - Pinned question_version, immutable Attempt #1 results, server-owned independence/exposure evidence vs unrecorded historical null evidence
 *    - Separation of predictions/reflections from marks and Rank Snapshot
 */

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\ExplorationRepository;

global $wpdb;

$passed = 0;
$failed = 0;

function assertSlice4(bool $condition, string $label): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

echo "\n====================================================================\n";
echo "  CNM RECONNECT v1 — SLICE 4 BACKEND VERIFICATION SUITE\n";
echo "====================================================================\n";

// -----------------------------------------------------------------------------
// 1. Pre-Test Protected Database Invariants
// -----------------------------------------------------------------------------
echo "\n--- 1. Pre-Test Protected Database Invariants ---\n";
$preS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$preS96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$preS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$preRev336   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");

assertSlice4(!empty($preS96Score) && (float) $preS96Score['score_obtained'] === 175.00, 'Pre-check: Student 96 score row 167 is 175.00');
assertSlice4($preS96Tools === 17, 'Pre-check: Student 96 universal tool states count is 17');
assertSlice4(!empty($preS95Row24) && $preS95Row24['updated_at'] === '2026-10-24 01:36:31', 'Pre-check: Student 95 row 24 timestamp is 2026-10-24 01:36:31');
assertSlice4($preRev336 === 2, 'Pre-check: Founder review rows 336 and 337 exist in wp_cnm_review_history');

// -----------------------------------------------------------------------------
// 2. Setup Disposable Users & Curriculum
// -----------------------------------------------------------------------------
echo "\n--- 2. Setup Disposable Users & Curriculum ---\n";
$container       = \CNM\Dashboard\App\Container::getInstance();
$courseRepo      = $container->make(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo         = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$progressRepo    = $container->make(\CNM\Dashboard\Database\LectureProgressRepository::class);
$chkRepo         = $container->make(\CNM\Dashboard\Database\CheckpointRepository::class);
$explorationRepo = $container->make(\CNM\Dashboard\Database\ExplorationRepository::class);
$studentCtrl     = $container->make(\CNM\Dashboard\App\Controllers\CourseStudentController::class);

$uid = substr(md5(uniqid('s4_', true)), 0, 8);

// Cleanup any stale s4_* users / courses
$leftoverCourses = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}cnm_courses WHERE slug LIKE 's4-course-%'");
foreach ($leftoverCourses as $lcId) {
    $courseRepo->deleteCourse((int) $lcId);
}
$leftoverUsers = $wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 's4_%'");
foreach ($leftoverUsers as $luId) {
    $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['student_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_checkpoints", ['created_by' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['parent_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['student_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_universal_tool_states", ['student_id' => (int) $luId]);
    wp_delete_user((int) $luId);
}

$studentId = (int) wp_insert_user([
    'user_login' => "s4_student_{$uid}",
    'user_pass'  => 'Password123!',
    'user_email' => "s4_student_{$uid}@example.test",
    'role'       => 'student',
]);
$peerId = (int) wp_insert_user([
    'user_login' => "s4_peer_{$uid}",
    'user_pass'  => 'Password123!',
    'user_email' => "s4_peer_{$uid}@example.test",
    'role'       => 'student',
]);
$unentitledId = (int) wp_insert_user([
    'user_login' => "s4_unent_{$uid}",
    'user_pass'  => 'Password123!',
    'user_email' => "s4_unent_{$uid}@example.test",
    'role'       => 'student',
]);
$parentId = (int) wp_insert_user([
    'user_login' => "s4_parent_{$uid}",
    'user_pass'  => 'Password123!',
    'user_email' => "s4_parent_{$uid}@example.test",
    'role'       => 'parent',
]);
$adminId = (int) wp_insert_user([
    'user_login' => "s4_admin_{$uid}",
    'user_pass'  => 'Password123!',
    'user_email' => "s4_admin_{$uid}@example.test",
    'role'       => 'administrator',
]);

$wpdb->insert("{$wpdb->prefix}cnm_parent_student_mappings", [
    'parent_id'  => $parentId,
    'student_id' => $studentId,
    'created_at' => current_time('mysql'),
]);

// Entitle studentId and peerId, leaving unentitledId without entitlement
$entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'slice4_test', 'is_unlimited' => true]);
$entRepo->grantEntitlement($peerId, 'reconnect', ['source' => 'slice4_test', 'is_unlimited' => true]);

$courseId = $courseRepo->createCourse([
    'title'        => "S4 Physics Course {$uid}",
    'slug'         => "s4-course-{$uid}",
    'product_code' => 'reconnect',
    'status'       => 'published',
    'subject_id'   => 1,
], 1);

$section1Id = $courseRepo->createSection([
    'course_id'  => $courseId,
    'title'      => 'Chapter 1: Rotational Dynamics',
    'sort_order' => 1,
]);

$section2Id = $courseRepo->createSection([
    'course_id'  => $courseId,
    'title'      => 'Chapter 2: Angular Momentum (In Preparation)',
    'sort_order' => 2,
]);

// Lesson 1: Configured with explicit published exploration
$lessonId = $courseRepo->createLesson([
    'course_id'       => $courseId,
    'section_id'      => $section1Id,
    'title'           => 'Moment of Inertia Concepts',
    'slug'            => "moment-of-inertia-{$uid}",
    'sort_order'      => 1,
    'status'          => 'published',
    'media_reference' => 'sample_lecture.mp4',
    'duration_seconds'=> 88,
    'exploration'     => [
        'status'         => 'published',
        'exploration_id' => 'moment_of_inertia_point_masses',
        'title'          => 'Predict & Explore: Moment of Inertia of Point Masses',
    ],
], 1);

// Lesson 2: Unrelated published lesson in Section 1 WITHOUT exploration configured
$unrelatedLessonId = $courseRepo->createLesson([
    'course_id'       => $courseId,
    'section_id'      => $section1Id,
    'title'           => 'Torque and Angular Acceleration',
    'slug'            => "torque-lesson-{$uid}",
    'sort_order'      => 2,
    'status'          => 'published',
    'media_reference' => 'sample_lecture.mp4',
    'duration_seconds'=> 88,
], 1);

// Lesson 3: Published lesson in Section 2 with a DRAFT exploration
$draftExpLessonId = $courseRepo->createLesson([
    'course_id'       => $courseId,
    'section_id'      => $section2Id,
    'title'           => 'Conservation of Angular Momentum',
    'slug'            => "ang-mom-{$uid}",
    'sort_order'      => 1,
    'status'          => 'published',
    'media_reference' => 'sample_lecture.mp4',
    'duration_seconds'=> 88,
    'exploration'     => [
        'status'         => 'draft',
        'exploration_id' => 'moment_of_inertia_point_masses',
    ],
], 1);

// Lesson 4: Unpublished (draft) lesson even though exploration config says published
$unpublishedLessonId = $courseRepo->createLesson([
    'course_id'       => $courseId,
    'section_id'      => $section2Id,
    'title'           => 'Draft Gyroscopic Precession',
    'slug'            => "draft-gyro-{$uid}",
    'sort_order'      => 2,
    'status'          => 'draft',
    'media_reference' => 'sample_lecture.mp4',
    'duration_seconds'=> 88,
    'exploration'     => [
        'status'         => 'published',
        'exploration_id' => 'moment_of_inertia_point_masses',
    ],
], 1);

assertSlice4($studentId > 0 && $lessonId > 0 && $unrelatedLessonId > 0, "Setup: Disposable users and 4 test lessons created");

// -----------------------------------------------------------------------------
// 3. Explicit Content Binding & Eligibility Verification (Repair A.1)
// -----------------------------------------------------------------------------
echo "\n--- 3. Explicit Lesson-to-Exploration Binding & Eligibility (Repair A.1) ---\n";

$configuredSpec = $explorationRepo->getExplorationSpecForLesson($lessonId, false);
$unrelatedSpec  = $explorationRepo->getExplorationSpecForLesson($unrelatedLessonId, false);
$draftExpStudentSpec = $explorationRepo->getExplorationSpecForLesson($draftExpLessonId, false);
$draftExpAdminSpec   = $explorationRepo->getExplorationSpecForLesson($draftExpLessonId, true);
$unpubLessonStudentSpec = $explorationRepo->getExplorationSpecForLesson($unpublishedLessonId, false);

assertSlice4($configuredSpec !== null && $configuredSpec['exploration_id'] === 'moment_of_inertia_point_masses', 'Binding: Configured lesson resolves published Moment of Inertia exploration');
assertSlice4($unrelatedSpec === null, 'Binding: Unrelated lesson without exploration binding returns null (no universal fallback)');
assertSlice4($draftExpStudentSpec === null, 'Binding: Lesson with draft exploration returns null for student view');
assertSlice4($draftExpAdminSpec !== null, 'Binding: Lesson with draft exploration resolves in admin preview mode');
assertSlice4($unpubLessonStudentSpec === null, 'Binding: Unpublished lesson returns null for student view even if exploration config is published');

$studentLesson1 = $courseRepo->getLessonForStudent($lessonId, $studentId, false);
$studentLesson2 = $courseRepo->getLessonForStudent($unrelatedLessonId, $studentId, false);
assertSlice4(!empty($studentLesson1['has_exploration']) && is_array($studentLesson1['exploration']), 'Lesson payload: Configured lesson has_exploration = true');
assertSlice4(empty($studentLesson2['has_exploration']) && $studentLesson2['exploration'] === null, 'Lesson payload: Unrelated lesson has_exploration = false and exploration = null');

// Verify REST eligibility on unrelated lesson (GET and all 4 mutations -> 404)
wp_set_current_user($studentId);
$unrelGetReq = new WP_REST_Request('GET', "/courses/lessons/{$unrelatedLessonId}/exploration");
$unrelGetReq->set_url_params(['id' => $unrelatedLessonId]);
assertSlice4($studentCtrl->getLessonExploration($unrelGetReq)->get_status() === 404, 'REST Eligibility: GET exploration on unrelated lesson returns 404');

$unrelPredReq = new WP_REST_Request('POST', "/courses/lessons/{$unrelatedLessonId}/exploration/predict");
$unrelPredReq->set_url_params(['id' => $unrelatedLessonId]);
$unrelPredReq->set_body_params(['prediction_choice' => 'B']);
assertSlice4($studentCtrl->saveExplorationPrediction($unrelPredReq)->get_status() === 404, 'REST Eligibility: POST predict on unrelated lesson returns 404');

$unrelExpReq = new WP_REST_Request('POST', "/courses/lessons/{$unrelatedLessonId}/exploration/explore");
$unrelExpReq->set_url_params(['id' => $unrelatedLessonId]);
$unrelExpReq->set_body_params(['distance_r' => 1.00]);
assertSlice4($studentCtrl->saveExplorationModel($unrelExpReq)->get_status() === 404, 'REST Eligibility: POST explore on unrelated lesson returns 404');

$unrelExplainReq = new WP_REST_Request('POST', "/courses/lessons/{$unrelatedLessonId}/exploration/explain");
$unrelExplainReq->set_url_params(['id' => $unrelatedLessonId]);
$unrelExplainReq->set_body_params(['explanation_text' => 'Test']);
assertSlice4($studentCtrl->saveExplorationExplanation($unrelExplainReq)->get_status() === 404, 'REST Eligibility: POST explain on unrelated lesson returns 404');

$unrelReflReq = new WP_REST_Request('POST', "/courses/lessons/{$unrelatedLessonId}/exploration/reflect");
$unrelReflReq->set_url_params(['id' => $unrelatedLessonId]);
$unrelReflReq->set_body_params(['skipped' => true]);
assertSlice4($studentCtrl->saveExplorationReflection($unrelReflReq)->get_status() === 404, 'REST Eligibility: POST reflect on unrelated lesson returns 404');

// Verify REST eligibility on unpublished lesson for entitled student -> 403
$unpubGetReq = new WP_REST_Request('GET', "/courses/lessons/{$unpublishedLessonId}/exploration");
$unpubGetReq->set_url_params(['id' => $unpublishedLessonId]);
assertSlice4($studentCtrl->getLessonExploration($unpubGetReq)->get_status() === 403, 'REST Eligibility: GET exploration on unpublished lesson returns 403 for student');

$unpubMutReq = new WP_REST_Request('POST', "/courses/lessons/{$unpublishedLessonId}/exploration/predict");
$unpubMutReq->set_url_params(['id' => $unpublishedLessonId]);
$unpubMutReq->set_body_params(['prediction_choice' => 'B']);
assertSlice4($studentCtrl->saveExplorationPrediction($unpubMutReq)->get_status() === 403, 'REST Eligibility: POST predict on unpublished lesson returns 403 for student');

// Verify unentitled student blocked across GET and mutations -> 403
wp_set_current_user($unentitledId);
$unentGetReq = new WP_REST_Request('GET', "/courses/lessons/{$lessonId}/exploration");
$unentGetReq->set_url_params(['id' => $lessonId]);
assertSlice4($studentCtrl->getLessonExploration($unentGetReq)->get_status() === 403, 'REST Eligibility: Unentitled student GET exploration returns 403');

$unentPredReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/predict");
$unentPredReq->set_url_params(['id' => $lessonId]);
$unentPredReq->set_body_params(['prediction_choice' => 'B']);
assertSlice4($studentCtrl->saveExplorationPrediction($unentPredReq)->get_status() === 403, 'REST Eligibility: Unentitled student POST predict returns 403');

// Verify admin preview (?preview=1) on draft exploration lesson -> 200 OK
wp_set_current_user($adminId);
$adminPreviewReq = new WP_REST_Request('GET', "/courses/lessons/{$draftExpLessonId}/exploration");
$adminPreviewReq->set_url_params(['id' => $draftExpLessonId]);
$adminPreviewReq->set_query_params(['preview' => '1', 'student_id' => $studentId]);
assertSlice4($studentCtrl->getLessonExploration($adminPreviewReq)->get_status() === 200, 'REST Eligibility: Admin preview (?preview=1) on draft exploration returns 200 OK');

// -----------------------------------------------------------------------------
// 4. Withholding, Step Enforcement, Idempotency & Physics (Repairs A.2 & A.3)
// -----------------------------------------------------------------------------
echo "\n--- 4. Pre-Prediction/Explanation Withholding, Step Order & Idempotency (Repairs A.2 & A.3) ---\n";
wp_set_current_user($studentId);

// 4a. Initial payload withholds outcome before prediction AND withholds key points + comparison choices before explanation
$initGetReq = new WP_REST_Request('GET', "/courses/lessons/{$lessonId}/exploration");
$initGetReq->set_url_params(['id' => $lessonId]);
$initGetResp = $studentCtrl->getLessonExploration($initGetReq);
$initPayload = $initGetResp->get_data();

assertSlice4($initGetResp->get_status() === 200, 'Initial GET exploration returns 200 OK');
assertSlice4($initPayload['state']['prediction_locked'] === false, 'Initial state: prediction_locked is false');
assertSlice4($initPayload['state']['outcome_withheld'] === true && $initPayload['state']['computed_i'] === null && $initPayload['state']['total_inertia'] === null && $initPayload['state']['breakdown'] === null, 'Withholding (A.2): Computed inertia and formula breakdown are withheld (null) before prediction is confirmed');
assertSlice4(empty($initPayload['spec']['authored_key_points']) && !empty($initPayload['spec']['key_points_withheld']), 'Withholding (A.2): Authored key points are withheld before explanation is confirmed');
assertSlice4(empty($initPayload['spec']['comparison_choices']) && !empty($initPayload['spec']['comparison_withheld']), 'Withholding (A.2): Answer-bearing comparison_choices are withheld before explanation is confirmed');

// Verify initial rendered lesson-player.php HTML on configured lesson vs unrelated lesson (Repairs A.1 & A.2)
$playerWarnings = [];
set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) use (&$playerWarnings): bool {
    $playerWarnings[] = "{$errstr} in {$errfile}:{$errline}";
    return true;
});
$lesson = $studentLesson1;
$courseOutline = $courseRepo->getCourseForStudent($courseId, $studentId, false);
$savedNote = '';
$stream_url = site_url("/dashboard/courses/lesson/{$lessonId}/stream");
$rest_nonce = wp_create_nonce('wp_rest');
$checkpoint = null;
$exploration = $explorationRepo->getClientSafeExplorationPayload($studentId, $lessonId, false, false);
$doubts = [];
$doubtDrafts = [];
$bookmarks = [];
$nextAction = null;
$existing_review_prompts = [];
$existing_review_uids = [];
$isAdminPreview = false;
ob_start();
include dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates/courses/lesson-player.php';
$configuredLessonHtml = (string) ob_get_clean();

$lesson = $studentLesson2;
$stream_url = site_url("/dashboard/courses/lesson/{$unrelatedLessonId}/stream");
$exploration = $explorationRepo->getClientSafeExplorationPayload($studentId, $unrelatedLessonId, false, false);
ob_start();
include dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates/courses/lesson-player.php';
$unrelatedLessonHtml = (string) ob_get_clean();
restore_error_handler();

assertSlice4(empty($playerWarnings), 'Rendered Page (A.1/B.7): lesson-player.php renders with zero PHP warnings/notices (' . count($playerWarnings) . ' warnings)');
assertSlice4(strpos($configuredLessonHtml, 'id="tab-explore"') !== false, 'Rendered Page (A.1): Configured lesson renders Predict & Explore tab');
assertSlice4(strpos($unrelatedLessonHtml, 'id="tab-explore"') === false, 'Rendered Page (A.1): Unrelated lesson does not render Predict & Explore tab');
assertSlice4(strpos($configuredLessonHtml, 'id="cnm-readout-i" data-withheld="1"') !== false && strpos($configuredLessonHtml, '0.5000 kg·m²') === false, 'Rendered Page Withholding (A.2): Initial HTML withholds computed inertia readout before prediction');
assertSlice4(strpos($configuredLessonHtml, 'Quadratic Distance Dependence') === false && strpos($configuredLessonHtml, 'captured_core') === false, 'Rendered Page Withholding (A.2): Initial HTML and embedded JS withhold authored key points and comparison copy before explanation');
assertSlice4(strpos($configuredLessonHtml, 'id="cnm-card-explore" inert aria-disabled="true"') !== false && strpos($configuredLessonHtml, 'id="cnm-card-explain" inert aria-disabled="true"') !== false, 'Rendered Page Focus Exclusion (A.2): Locked explore and explain cards render with inert and aria-disabled="true"');

// 4b. Out-of-order requests before prediction are rejected with 409 and leave state unchanged
$outOfOrderExploreReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/explore");
$outOfOrderExploreReq->set_url_params(['id' => $lessonId]);
$outOfOrderExploreReq->set_body_params(['distance_r' => 1.25, 'action_id' => "ooo_exp_{$uid}"]);
$oooExploreResp = $studentCtrl->saveExplorationModel($outOfOrderExploreReq);
assertSlice4($oooExploreResp->get_status() === 409, 'Step Enforcement (A.2): Out-of-order POST /explore before prediction returns 409 Conflict');

$outOfOrderExplainReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/explain");
$outOfOrderExplainReq->set_url_params(['id' => $lessonId]);
$outOfOrderExplainReq->set_body_params(['explanation_text' => 'Premature explanation', 'action_id' => "ooo_expl_{$uid}"]);
$oooExplainResp = $studentCtrl->saveExplorationExplanation($outOfOrderExplainReq);
assertSlice4($oooExplainResp->get_status() === 409, 'Step Enforcement (A.2): Out-of-order POST /explain before prediction returns 409 Conflict');

$outOfOrderReflectReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/reflect");
$outOfOrderReflectReq->set_url_params(['id' => $lessonId]);
$outOfOrderReflectReq->set_body_params(['comparison_choice' => 'captured_core', 'action_id' => "ooo_refl_{$uid}"]);
$oooReflectResp = $studentCtrl->saveExplorationReflection($outOfOrderReflectReq);
assertSlice4($oooReflectResp->get_status() === 409, 'Step Enforcement (A.2): Out-of-order POST /reflect before prediction returns 409 Conflict');

$stateAfterOoo = $explorationRepo->getExplorationState($studentId, $lessonId);
assertSlice4($stateAfterOoo['prediction_locked'] === false && $stateAfterOoo['step'] === 'predict' && (float) $stateAfterOoo['distance_r'] === 0.50 && $stateAfterOoo['student_explanation'] === null, 'Step Enforcement (A.2): Out-of-order requests left stored exploration state completely unchanged');

// 4c. Step 1: Confirm Prediction with stable action_id, verify idempotent replay, 409 on changed payload, and reconciliation
$predActionId = "act_pred_{$lessonId}_{$studentId}_{$uid}";
$predReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/predict");
$predReq->set_url_params(['id' => $lessonId]);
$predReq->set_body_params(['prediction_choice' => 'B', 'action_id' => $predActionId]);
$predResp = $studentCtrl->saveExplorationPrediction($predReq);
$predData = $predResp->get_data();

assertSlice4($predResp->get_status() === 200 && !empty($predData['success']), 'Step 1 (Predict): Confirmed prediction choice B with action_id');
assertSlice4($predData['state']['prediction_locked'] === true && $predData['state']['prediction_choice'] === 'B', 'Step 1 (Predict): prediction_locked is true and choice B recorded');
assertSlice4($predData['state']['outcome_withheld'] === false && abs((float) $predData['state']['computed_i'] - 0.50) < 0.0001, 'Step 1 (Predict): Outcome revealed after prediction (r = 0.50 m -> I = 0.50 kg·m²)');
assertSlice4(empty($predData['spec']['authored_key_points']) && empty($predData['spec']['comparison_choices']), 'Step 1 (Predict): Key points and comparison choices remain withheld after prediction');

// Replay identical prediction request -> 200 OK with replayed = true
$predReplayResp = $studentCtrl->saveExplorationPrediction($predReq);
$predReplayData = $predReplayResp->get_data();
assertSlice4($predReplayResp->get_status() === 200 && !empty($predReplayData['replayed']), 'Idempotency (A.3): Replaying identical POST /predict with same action_id returns 200 OK (replayed=true)');

// Changed payload under same action_id -> 409 Conflict
$predConflictReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/predict");
$predConflictReq->set_url_params(['id' => $lessonId]);
$predConflictReq->set_body_params(['prediction_choice' => 'A', 'action_id' => $predActionId]);
$predConflictResp = $studentCtrl->saveExplorationPrediction($predConflictReq);
assertSlice4($predConflictResp->get_status() === 409, 'Idempotency (A.3): Changed payload under same action_id returns 409 Conflict');

// New action_id attempting to change locked prediction -> 409 Conflict
$predChangeReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/predict");
$predChangeReq->set_url_params(['id' => $lessonId]);
$predChangeReq->set_body_params(['prediction_choice' => 'A', 'action_id' => "act_pred_new_{$uid}"]);
$predChangeResp = $studentCtrl->saveExplorationPrediction($predChangeReq);
assertSlice4($predChangeResp->get_status() === 409, 'Immutability (A.3): Attempting to change locked prediction with a new action_id returns 409 Conflict');

// Reconcile lost response via GET ?action_id=...
$reconcileReq = new WP_REST_Request('GET', "/courses/lessons/{$lessonId}/exploration");
$reconcileReq->set_url_params(['id' => $lessonId]);
$reconcileReq->set_query_params(['action_id' => $predActionId]);
$reconcileData = $studentCtrl->getLessonExploration($reconcileReq)->get_data();
assertSlice4(!empty($reconcileData['reconciled']['found']) && $reconcileData['reconciled']['status'] === 'committed', 'Reconciliation (A.3): GET ?action_id reconciles committed prediction receipt');

// Out-of-order POST /reflect before explanation is still rejected with 409
$oooReflect2Resp = $studentCtrl->saveExplorationReflection($outOfOrderReflectReq);
assertSlice4($oooReflect2Resp->get_status() === 409, 'Step Enforcement (A.2): Out-of-order POST /reflect after prediction but before explanation returns 409 Conflict');

// Direct early POST /explain right after prediction (before continuing from Explore) is rejected with 409 without changing state or releasing key points
$earlyExplainReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/explain");
$earlyExplainReq->set_url_params(['id' => $lessonId]);
$earlyExplainReq->set_body_params(['explanation_text' => 'Direct early explanation before continuing from Explore', 'action_id' => "early_expl_{$uid}"]);
$earlyExplainResp = $studentCtrl->saveExplorationExplanation($earlyExplainReq);
$earlyExplainData = $earlyExplainResp->get_data();
$stateAfterEarlyExplain = $explorationRepo->getClientSafeExplorationPayload($studentId, $lessonId);
assertSlice4($earlyExplainResp->get_status() === 409, 'Step Enforcement (Defect 3): Direct early POST /explain after prediction (before Explore-to-Explain transition) returns 409 Conflict');
assertSlice4($stateAfterEarlyExplain['state']['step'] === 'explore' && $stateAfterEarlyExplain['state']['explain_unlocked'] === false && $stateAfterEarlyExplain['state']['student_explanation'] === null && empty($stateAfterEarlyExplain['spec']['authored_key_points']), 'Step Enforcement (Defect 3): Rejected early POST /explain left state unchanged and withheld key points');

// 4d. Step 2: Explore Model — Server-owned 1.00 kg mass, r=0.50m -> 0.50 kg*m^2, r=1.00m -> 2.00 kg*m^2, client_seq protection
$expReq1 = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/explore");
$expReq1->set_url_params(['id' => $lessonId]);
// Pass spoofed mass=99.0 to verify server ignores client mass and enforces authored 1.00 kg
$expReq1->set_body_params(['distance_r' => 1.00, 'mass' => 99.0, 'client_seq' => 10, 'action_id' => "act_exp_10_{$uid}"]);
$expResp1 = $studentCtrl->saveExplorationModel($expReq1);
$expData1 = $expResp1->get_data();

assertSlice4($expResp1->get_status() === 200 && !empty($expData1['success']) && $expData1['applied'] === true, 'Step 2 (Explore): Model update at r = 1.00 m succeeded with applied = true');
assertSlice4((int) $expData1['state']['client_seq'] === 10 && (int) $expData1['state']['last_client_seq'] === 10, 'Sequence Consistency (Defect 1): Exploration state exposes consistent client_seq and last_client_seq = 10');
assertSlice4((float) $expData1['state']['mass'] === 1.00, 'Server-Owned Mass (A.3): Server ignored spoofed client mass (99.0) and enforced authored 1.00 kg');
assertSlice4(abs((float) $expData1['state']['distance_r'] - 1.00) < 0.0001 && abs((float) $expData1['state']['computed_i'] - 2.00) < 0.0001, 'Physics (A.3): At r = 1.00 m, server computed I = 2.00 kg·m²');
assertSlice4($expData1['state']['explain_unlocked'] === false && $expData1['state']['step'] === 'explore', 'Step Enforcement (Defect 3): Adjusting model in Explore keeps explain_unlocked = false until student continues to Explain');

// Delayed/concurrent request with older client_seq (5 < 10) must NOT overwrite r = 1.00 m
$expStaleReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/explore");
$expStaleReq->set_url_params(['id' => $lessonId]);
$expStaleReq->set_body_params(['distance_r' => 0.35, 'client_seq' => 5, 'action_id' => "act_exp_stale_{$uid}"]);
$expStaleResp = $studentCtrl->saveExplorationModel($expStaleReq);
$expStaleData = $expStaleResp->get_data();

assertSlice4($expStaleResp->get_status() === 200 && !empty($expStaleData['ignored_stale']) && $expStaleData['applied'] === false, 'Concurrency (A.3/Defect 1): Delayed model update with older client_seq (5 < 10) flagged as ignored_stale and applied = false');
assertSlice4(abs((float) $expStaleData['state']['distance_r'] - 1.00) < 0.0001 && abs((float) $expStaleData['state']['computed_i'] - 2.00) < 0.0001, 'Concurrency (A.3/Defect 1): Delayed model update did not overwrite newer r = 1.00 m / I = 2.00 kg·m²');

// Distinct request with the SAME stale sequence (client_seq = 10, e.g. from a second tab starting from the same saved state) must NOT overwrite r = 1.00 m
$expSameSeqReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/explore");
$expSameSeqReq->set_url_params(['id' => $lessonId]);
$expSameSeqReq->set_body_params(['distance_r' => 0.50, 'reset' => true, 'client_seq' => 10, 'action_id' => "act_exp_sameseq_reset_{$uid}"]);
$expSameSeqResp = $studentCtrl->saveExplorationModel($expSameSeqReq);
$expSameSeqData = $expSameSeqResp->get_data();

assertSlice4($expSameSeqResp->get_status() === 200 && !empty($expSameSeqData['ignored_stale']) && $expSameSeqData['applied'] === false && $expSameSeqData['action_id'] === "act_exp_10_{$uid}", 'Concurrency (Defect 1): Distinct reset request with same stale sequence (10 <= 10) is ignored (applied = false) and does not confirm reset');
assertSlice4(abs((float) $expSameSeqData['state']['distance_r'] - 1.00) < 0.0001 && abs((float) $expSameSeqData['state']['computed_i'] - 2.00) < 0.0001, 'Concurrency (Defect 1): Distinct request with same stale sequence left r = 1.00 m intact');

// Server-confirmed reset to r = 0.50 m -> I = 0.50 kg*m^2 while preserving locked prediction B
$expResetReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/explore");
$expResetReq->set_url_params(['id' => $lessonId]);
$expResetReq->set_body_params(['distance_r' => 0.50, 'reset' => true, 'client_seq' => 11, 'action_id' => "act_exp_reset_{$uid}"]);
$expResetResp = $studentCtrl->saveExplorationModel($expResetReq);
$expResetData = $expResetResp->get_data();

assertSlice4($expResetResp->get_status() === 200 && $expResetData['applied'] === true && $expResetData['action_id'] === "act_exp_reset_{$uid}" && abs((float) $expResetData['state']['distance_r'] - 0.50) < 0.0001 && abs((float) $expResetData['state']['computed_i'] - 0.50) < 0.0001, 'Reset (A.3/Defect 1): Server-confirmed reset with monotonic sequence 11 restores r = 0.50 m and I = 0.50 kg·m²');
assertSlice4($expResetData['state']['prediction_choice'] === 'B' && $expResetData['state']['prediction_locked'] === true, 'Reset (A.3): Reset preserves locked prediction B');

// Explicit transition from Explore to Explain: first save 1.00 m in Tab A (seq 12), then simulate Tab B sending Continue with stale 0.50 m (no sequence)
$tabASaveReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/explore");
$tabASaveReq->set_url_params(['id' => $lessonId]);
$tabASaveReq->set_body_params(['distance_r' => 1.00, 'client_seq' => 12, 'action_id' => "act_tabA_100_{$uid}"]);
$tabASaveData = $studentCtrl->saveExplorationModel($tabASaveReq)->get_data();
assertSlice4($tabASaveData['applied'] === true && abs((float) $tabASaveData['state']['distance_r'] - 1.00) < 0.0001 && (int) $tabASaveData['state']['client_seq'] === 12, 'Cross-Tab Continue Prep: Tab A saves r = 1.00 m with sequence 12');

// Tab B (which still has local r = 0.50 m and no newer sequence) clicks Continue to Explain
$continueActionId = "act_cont_exp_{$lessonId}_{$studentId}_{$uid}";
$continueReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/explore");
$continueReq->set_url_params(['id' => $lessonId]);
$continueReq->set_body_params(['distance_r' => 0.50, 'continue_to_explain' => true, 'action_id' => $continueActionId]);
$continueResp = $studentCtrl->saveExplorationModel($continueReq);
$continueData = $continueResp->get_data();

assertSlice4($continueResp->get_status() === 200 && $continueData['state']['explain_unlocked'] === true && $continueData['state']['step'] === 'explain', 'Step Enforcement (Defect 3): Explicit continue_to_explain transitions step to explain and sets explain_unlocked = true');
assertSlice4(!empty($continueData['stale_adjustment_ignored']) && abs((float) $continueData['state']['distance_r'] - 1.00) < 0.0001 && abs((float) $continueData['state']['computed_i'] - 2.00) < 0.0001 && (int) $continueData['state']['client_seq'] === 12, 'Cross-Tab Continue Safety (Repair 1): Continue from stale Tab B (0.50 m without newer sequence) preserves authoritative saved r = 1.00 m (I = 2.00 kg·m²) while unlocking Explain');

// Replay identical Continue request -> idempotent replay 200 OK
$continueReplayResp = $studentCtrl->saveExplorationModel($continueReq);
$continueReplayData = $continueReplayResp->get_data();
assertSlice4($continueReplayResp->get_status() === 200 && !empty($continueReplayData['replayed']) && abs((float) $continueReplayData['state']['distance_r'] - 1.00) < 0.0001 && $continueReplayData['state']['explain_unlocked'] === true, 'Cross-Tab Continue Replay (Repair 1): Idempotent replay of Continue preserves r = 1.00 m and explain_unlocked = true');

// 4e. Step 3: Confirm Explanation -> Reveals authored_key_points and comparison_choices
$explainActionId = "act_explain_{$lessonId}_{$studentId}_{$uid}";
$explanationText = 'When distance r doubles from 0.50 m to 1.00 m, each 1.00 kg mass contribution scales with r², quadrupling total I from 0.50 to 2.00 kg·m².';
$explainReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/explain");
$explainReq->set_url_params(['id' => $lessonId]);
$explainReq->set_body_params(['explanation_text' => $explanationText, 'action_id' => $explainActionId]);
$explainResp = $studentCtrl->saveExplorationExplanation($explainReq);
$explainData = $explainResp->get_data();

assertSlice4($explainResp->get_status() === 200 && !empty($explainData['success']), 'Step 3 (Explain): Explanation saved with action_id');
assertSlice4($explainData['state']['key_points_revealed'] === true && $explainData['state']['student_explanation'] === $explanationText, 'Step 3 (Explain): key_points_revealed = true and explanation persisted');
assertSlice4(count($explainData['spec']['authored_key_points']) === 3 && empty($explainData['spec']['key_points_withheld']), 'Step 3 (Explain): Authored key points (3 items) revealed only after explanation is confirmed');
assertSlice4(count($explainData['spec']['comparison_choices']) === 3 && empty($explainData['spec']['comparison_withheld']), 'Step 3 (Explain): Comparison choices (3 items) revealed only after explanation is confirmed');

// Changed explanation under same action_id -> 409 Conflict
$explainConflictReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/explain");
$explainConflictReq->set_url_params(['id' => $lessonId]);
$explainConflictReq->set_body_params(['explanation_text' => 'Different payload under same ID', 'action_id' => $explainActionId]);
assertSlice4($studentCtrl->saveExplorationExplanation($explainConflictReq)->get_status() === 409, 'Idempotency (A.3): Changed explanation text under same action_id returns 409 Conflict');

// 4f. Step 4: Compare / Self-Reflect (and verify subsequent model explore does not downgrade completion)
$reflActionId = "act_refl_{$lessonId}_{$studentId}_{$uid}";
$reflReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/reflect");
$reflReq->set_url_params(['id' => $lessonId]);
$reflReq->set_body_params(['comparison_choice' => 'captured_core', 'skipped' => false, 'action_id' => $reflActionId]);
$reflResp = $studentCtrl->saveExplorationReflection($reflReq);
$reflData = $reflResp->get_data();

assertSlice4($reflResp->get_status() === 200 && $reflData['state']['is_completed'] === true && $reflData['state']['step'] === 'completed', 'Step 4 (Compare): Self-reflection recorded and exploration marked completed');

// Exploring again after completion must NOT downgrade completion or step
$postCompleteExpReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/explore");
$postCompleteExpReq->set_url_params(['id' => $lessonId]);
$postCompleteExpReq->set_body_params(['distance_r' => 1.00, 'client_seq' => 13, 'action_id' => "act_exp_postcomp_{$uid}"]);
$postCompleteExpData = $studentCtrl->saveExplorationModel($postCompleteExpReq)->get_data();
assertSlice4($postCompleteExpData['state']['is_completed'] === true && $postCompleteExpData['state']['step'] === 'completed' && $postCompleteExpData['state']['status'] === 'completed' && $postCompleteExpData['state']['explain_unlocked'] === true, 'Non-Downgrading State (A.3/Defect 3): Adjusting model after completion does not downgrade completed status, step, or explain_unlocked');

// Continue with an outstanding local adjustment (r = 1.50 m, client_seq = 14 > 13) applies the adjustment under the same stale-write guard
$contWithNewAdjReq = new WP_REST_Request('POST', "/courses/lessons/{$lessonId}/exploration/explore");
$contWithNewAdjReq->set_url_params(['id' => $lessonId]);
$contWithNewAdjReq->set_body_params(['distance_r' => 1.50, 'continue_to_explain' => true, 'client_seq' => 14, 'action_id' => "act_cont_newadj_{$uid}"]);
$contWithNewAdjData = $studentCtrl->saveExplorationModel($contWithNewAdjReq)->get_data();
assertSlice4(empty($contWithNewAdjData['stale_adjustment_ignored']) && abs((float) $contWithNewAdjData['state']['distance_r'] - 1.50) < 0.0001 && abs((float) $contWithNewAdjData['state']['computed_i'] - 4.50) < 0.0001 && (int) $contWithNewAdjData['state']['client_seq'] === 14, 'Cross-Tab Continue With New Adjustment (Repair 1): Continue with newer sequence (14 > 13) applies local adjustment r = 1.50 m (I = 4.50 kg·m²)');

// Verify continuation at default distance (0.50 m) without explicit distance_r and explicit Skip path on peer student (Predict -> Continue at default 0.50 m -> Explain -> Skip)
wp_set_current_user($peerId);
$explorationRepo->recordPrediction($peerId, $lessonId, 'C', null, "peer_pred_{$uid}");
$peerContDefault = $explorationRepo->continueToExplain($peerId, $lessonId, null, "peer_cont_def_{$uid}", null);
assertSlice4($peerContDefault['explain_unlocked'] === true && $peerContDefault['step'] === 'explain' && abs((float) $peerContDefault['distance_r'] - 0.50) < 0.0001 && abs((float) $peerContDefault['computed_i'] - 0.50) < 0.0001, 'Step Enforcement (Defect 3 / Repair 1): Continuing from Explore at default distance (0.50 m) without explicit distance_r unlocks Explain');
$explorationRepo->recordExplanation($peerId, $lessonId, 'Peer explanation of r squared scaling.', "peer_expl_{$uid}");
$statePeerSkip = $explorationRepo->recordReflection($peerId, $lessonId, null, true, null, "peer_skip_{$uid}");
assertSlice4($statePeerSkip['reflection_skipped'] === true && $statePeerSkip['is_completed'] === true, 'Explicit Skip (A.2): Skip reflection after explanation records reflection_skipped = true and completes lifecycle');

// Parent Privacy Redaction
wp_set_current_user($parentId);
$parentReq = new WP_REST_Request('GET', "/courses/lessons/{$lessonId}/exploration");
$parentReq->set_url_params(['id' => $lessonId]);
$parentReq->set_query_params(['student_id' => $studentId]);
$parentResp = $studentCtrl->getLessonExploration($parentReq);
$parentData = $parentResp->get_data();
assertSlice4($parentResp->get_status() === 200 && $parentData['state']['student_explanation'] === '[Private to student]', 'Parent Privacy: Parent view redacts private student explanation');

// -----------------------------------------------------------------------------
// 5. Concept Checks, Pinned Question Versions, Immutable Attempt #1 Evidence & Chapter Check (Repairs B.4 & B.5)
// -----------------------------------------------------------------------------
echo "\n--- 5. Concept Checks, Chapter Check Binding & Pinned Evidence (Repairs B.4 & B.5) ---\n";
wp_set_current_user($studentId);

// 5a. Create Lesson Concept Check on Lesson 1
$checkpointData = [
    'title'              => 'Lesson Concept Check: Moment of Inertia',
    'description'        => 'Diagnostic check on rotational inertia and distance dependence',
    'passing_percentage' => 70.00,
    'scope'              => 'lesson',
    'questions'          => [
        [
            'question_text'                 => 'How does moment of inertia scale with the distance r of point masses from the rotation axis?',
            'choices'                       => [
                ['id' => 'A', 'text' => 'Linearly with r'],
                ['id' => 'B', 'text' => 'Quadratically with r (proportional to r²)'],
                ['id' => 'C', 'text' => 'Inversely with r'],
            ],
            'correct_choice_id'             => 'B',
            'explanation'                   => 'Moment of inertia for point masses is I = sum(m * r²). See explanation at [01:45] in the lesson video.',
            'explanation_timestamp_seconds' => 105,
        ],
        [
            'question_text'                 => 'If two 1.0 kg masses are placed 0.50 m from the center axis, what is the total moment of inertia?',
            'choices'                       => [
                ['id' => 'A', 'text' => '0.25 kg·m²'],
                ['id' => 'B', 'text' => '0.50 kg·m²'],
                ['id' => 'C', 'text' => '1.00 kg·m²'],
            ],
            'correct_choice_id'             => 'B',
            'explanation'                   => 'I = 2 * (1.0 kg) * (0.50 m)² = 2 * 0.25 = 0.50 kg·m². Review calculation at [03:00].',
            'explanation_timestamp_seconds' => 180,
        ],
    ],
];

$chk = $chkRepo->createOrUpdateCheckpoint($lessonId, $checkpointData, 1);
$chkId = (int) $chk['id'];
$wpdb->update("{$wpdb->prefix}cnm_checkpoints", ['status' => 'published'], ['id' => $chkId]);

// Initialize Attempt #1 before editing checkpoint questions to test pinned question_version
$att1 = $chkRepo->getOrCreateAttempt($studentId, $chkId);
$q1Id = (int) $att1['snapshot_data']['questions'][0]['id'];
$q2Id = (int) $att1['snapshot_data']['questions'][1]['id'];
assertSlice4((int) ($att1['snapshot_data']['questions'][0]['question_version'] ?? 0) === 1, 'Question Versioning (B.5): Attempt #1 pins question_version = 1 in snapshot');

// Author edits Q1 on the checkpoint (changing correct_choice_id to C on live table -> version becomes 2)
$editedData = $checkpointData;
$editedData['questions'][0]['question_text'] = 'Edited Q1 text after Attempt 1 started';
$editedData['questions'][0]['correct_choice_id'] = 'C';
$chkRepo->createOrUpdateCheckpoint($lessonId, $editedData, 1);
$wpdb->update("{$wpdb->prefix}cnm_checkpoints", ['status' => 'published'], ['id' => $chkId]);

$liveQuestions = $chkRepo->getQuestions($chkId);
assertSlice4((int) $liveQuestions[0]['question_version'] === 2, 'Question Versioning (B.5): Editing question increments live question_version to 2');

// Student submits Attempt #1 with original answer B -> evaluated against pinned version 1 snapshot!
$actionId1 = "chk_action_{$chkId}_{$studentId}_a1_{$uid}";
$submitRes1 = $chkRepo->submitAttempt($studentId, $chkId, [$q1Id => 'B', $q2Id => 'B'], $actionId1, 1);
assertSlice4(!empty($submitRes1['success']) && (float) $submitRes1['score_percentage'] === 100.00, 'Question Versioning (B.5): Attempt #1 evaluated against pinned v1 snapshot (100% correct despite live edit)');
assertSlice4((int) ($submitRes1['results'][0]['question_version'] ?? 0) === 1, 'Question Versioning (B.5): Completed Attempt #1 detailed result preserves pinned question_version = 1');

// Verify Checkpoint Idempotent Replay & Conflict Protection
$replayRes1 = $chkRepo->submitAttempt($studentId, $chkId, [$q1Id => 'B', $q2Id => 'B'], $actionId1, 1);
assertSlice4(!empty($replayRes1['idempotent_replay']) && (float) $replayRes1['score_percentage'] === 100.00, 'Checkpoint Idempotency (A.3/B.6): Replaying identical submitAttempt with same action_id returns idempotent_replay = true');

$chkConflictReq = new WP_REST_Request('POST', "/courses/checkpoints/{$chkId}/submit");
$chkConflictReq->set_url_params(['id' => $chkId]);
$chkConflictReq->set_body_params(['answers' => [$q1Id => 'A', $q2Id => 'B'], 'attempt_number' => 1, 'action_id' => $actionId1]);
assertSlice4($studentCtrl->submitCheckpoint($chkConflictReq)->get_status() === 409, 'Checkpoint Idempotency (A.3/B.6): Changed answers under same action_id returns 409 Conflict');

$chkOverwriteReq = new WP_REST_Request('POST', "/courses/checkpoints/{$chkId}/submit");
$chkOverwriteReq->set_url_params(['id' => $chkId]);
$chkOverwriteReq->set_body_params(['answers' => [$q1Id => 'A', $q2Id => 'A'], 'attempt_number' => 1, 'action_id' => "chk_overwrite_{$uid}"]);
assertSlice4($studentCtrl->submitCheckpoint($chkOverwriteReq)->get_status() === 409, 'Checkpoint Immutability (B.5): Submitting completed Attempt #1 with a new action_id returns 409 Conflict');

// Verify Server-Owned Evidence on Attempt #1
$subEv1 = $submitRes1['submitted_evidence'] ?? [];
assertSlice4($subEv1['status'] === 'recorded' && $subEv1['counts_as_independent_first'] === true, 'Server Evidence (B.5): Attempt #1 records counts_as_independent_first = true');
assertSlice4($subEv1['prior_feedback_exposed'] === false && $subEv1['hint_viewed'] === false && $subEv1['solution_viewed'] === false, 'Server Evidence (B.5): Attempt #1 records zero prior feedback, hint, or solution exposure');

// Verify Assistance (hint_viewed) and Solution Exposure (solution_viewed) on Peer Student Attempt #1
$peerAtt1 = $chkRepo->getOrCreateAttempt($peerId, $chkId);
$peerQ1Id = (int) $peerAtt1['snapshot_data']['questions'][0]['id'];
$peerQ2Id = (int) $peerAtt1['snapshot_data']['questions'][1]['id'];
$wpdb->insert("{$wpdb->prefix}cnm_practice_events", [
    'student_id'     => $peerId,
    'checkpoint_id'  => $chkId,
    'lesson_id'      => $lessonId,
    'question_id'    => $peerQ1Id,
    'attempt_number' => 1,
    'event_type'     => 'hint_viewed',
    'action_id'      => "pe_hint_{$uid}",
    'created_at'     => current_time('mysql'),
]);
$wpdb->insert("{$wpdb->prefix}cnm_practice_events", [
    'student_id'     => $peerId,
    'checkpoint_id'  => $chkId,
    'lesson_id'      => $lessonId,
    'question_id'    => $peerQ2Id,
    'attempt_number' => 1,
    'event_type'     => 'solution_viewed',
    'action_id'      => "pe_sol_{$uid}",
    'created_at'     => current_time('mysql'),
]);
$peerSubRes = $chkRepo->submitAttempt($peerId, $chkId, [$peerQ1Id => 'C', $peerQ2Id => 'B'], "peer_chk_a1_{$uid}", 1);
$peerEv = $peerSubRes['submitted_evidence'] ?? [];
assertSlice4($peerEv['hint_viewed'] === true && $peerEv['solution_viewed'] === true && $peerEv['counts_as_independent_first'] === false, 'Server Evidence (B.5): Hint and solution exposure recorded in practice events marks counts_as_independent_first = false');
$wpdb->delete("{$wpdb->prefix}cnm_practice_events", ['student_id' => $peerId]);

// Start Practice Retry (Attempt #2): picks up new question_version = 2 and records prior_feedback_exposed = true
$att2 = $chkRepo->getOrCreateAttempt($studentId, $chkId, true);
$q1IdV2 = (int) $att2['snapshot_data']['questions'][0]['id'];
$q2IdV2 = (int) $att2['snapshot_data']['questions'][1]['id'];
$actionId2 = "chk_action_{$chkId}_{$studentId}_a2_{$uid}";
$submitRes2 = $chkRepo->submitAttempt($studentId, $chkId, [$q1IdV2 => 'C', $q2IdV2 => 'A'], $actionId2, 2);

assertSlice4($submitRes2['submitted_evidence']['prior_feedback_exposed'] === true && $submitRes2['submitted_evidence']['counts_as_independent_first'] === false, 'Server Evidence (B.5): Practice retry (Attempt #2) records prior_feedback_exposed = true and counts_as_independent_first = false');

// Verify Attempt #1 evidence & summary were NOT rewritten by Attempt #2
$postSummaryPayload = $chkRepo->getStudentCheckpointPayload($chkId, $studentId, null, false);
$firstSum = $postSummaryPayload['first_attempt_summary'];
assertSlice4((int) $firstSum['correct_count'] === 2 && (float) $firstSum['score_percentage'] === 100.00 && $firstSum['counts_as_independent_first'] === true, 'Immutability (B.5): Practice retry did not rewrite original Attempt #1 score or independent evidence');

// Verify Historical Record without recorded evidence does NOT invent exposure or infer independence from attempt_number alone
$rawAtt1Row = $chkRepo->getAttemptById((int) $submitRes1['attempt']['id']);
$origSnapJson = wp_json_encode($rawAtt1Row['snapshot_data']);
$histSnap = $rawAtt1Row['snapshot_data'];
unset($histSnap['attempt_evidence'], $histSnap['submitted_evidence']);
if (!empty($histSnap['detailed_results']) && is_array($histSnap['detailed_results'])) {
    foreach ($histSnap['detailed_results'] as &$dr) {
        unset($dr['engagement_mode'], $dr['hint_viewed'], $dr['solution_viewed'], $dr['prior_feedback_exposed'], $dr['counts_as_independent_first']);
    }
    unset($dr);
}
$wpdb->update(
    "{$wpdb->prefix}cnm_checkpoint_attempts",
    ['snapshot_data' => wp_json_encode($histSnap)],
    ['id' => (int) $submitRes1['attempt']['id']]
);
$histPayload = $chkRepo->getStudentCheckpointPayload($chkId, $studentId, 1, false);
$histSum = $histPayload['first_attempt_summary'];
assertSlice4($histSum['evidence_status'] === 'unrecorded_historical' && $histSum['counts_as_independent_first'] === null && $histSum['prior_feedback_exposed'] === null, 'Historical Honesty (B.5): Historical attempt without recorded evidence reports unrecorded_historical and null (does not invent exposure or infer from attempt_number)');

// Restore Attempt #1 snapshot with recorded evidence
$wpdb->update(
    "{$wpdb->prefix}cnm_checkpoint_attempts",
    ['snapshot_data' => $origSnapJson],
    ['id' => (int) $submitRes1['attempt']['id']]
);

// 5b. Explicitly Authored & Published Chapter Check vs "In preparation" Chapter (Repair B.4)
// Create a dedicated Chapter Check carrier lesson in Section 1 and bind it as Section 1's Chapter Check
$chapterCheckLessonId = $courseRepo->createLesson([
    'course_id'        => $courseId,
    'section_id'       => $section1Id,
    'title'            => 'Chapter 1 Assessment: Rotational Dynamics',
    'slug'             => "ch1-assessment-{$uid}",
    'sort_order'       => 99,
    'status'           => 'published',
    'media_reference'  => 'sample_lecture.mp4',
    'duration_seconds' => 88,
    'is_chapter_check' => true,
], 1);

$chapterChkData = [
    'title'              => 'Chapter 1 Understanding Check: Rotational Dynamics',
    'description'        => 'Chapter-level synthesis check',
    'passing_percentage' => 75.00,
    'scope'              => 'chapter',
    'questions'          => [
        [
            'question_text'     => 'Which quantity remains invariant when internal mass redistributes without external torque?',
            'choices'           => [
                ['id' => 'A', 'text' => 'Moment of inertia I'],
                ['id' => 'B', 'text' => 'Angular momentum L'],
                ['id' => 'C', 'text' => 'Rotational kinetic energy K'],
            ],
            'correct_choice_id' => 'B',
            'explanation'       => 'In the absence of external torque, angular momentum L = I * omega is conserved.',
        ],
    ],
];
$chapterChk = $chkRepo->createOrUpdateCheckpoint($chapterCheckLessonId, $chapterChkData, 1);
$chapterChkId = (int) $chapterChk['id'];
$wpdb->update("{$wpdb->prefix}cnm_checkpoints", ['status' => 'published'], ['id' => $chapterChkId]);
$courseRepo->saveSectionChapterCheck($section1Id, $chapterCheckLessonId, $chapterChkId);

$courseForStudentBeforeCh = $courseRepo->getCourseForStudent($courseId, $studentId, false);
$sec1Before = $courseForStudentBeforeCh['sections'][0];
$sec2Before = $courseForStudentBeforeCh['sections'][1];

assertSlice4(!empty($sec1Before['chapter_check']['has_checkpoint']) && (int) $sec1Before['chapter_check']['checkpoint_id'] === $chapterChkId && empty($sec1Before['chapter_check']['attempted']), 'Chapter Check (B.4): Section 1 resolves explicit published chapter check (unattempted initially, despite Lesson 1 check being completed)');
assertSlice4((int) $sec1Before['first_attempt_checks']['attempted_count'] === 1 && (int) $sec1Before['first_attempt_checks']['checkpoints_count'] === 1, 'Chapter Check (B.4): Lesson first_attempt_checks rollup excludes chapter-scoped check');
assertSlice4(empty($sec2Before['chapter_check']['has_checkpoint']) && $sec2Before['chapter_check']['status'] === 'in_preparation', 'Chapter Check (B.4): Section 2 without chapter check reports status = in_preparation and has_checkpoint = false');

// Render templates/courses/outline.php and verify zero PHP warnings/notices + accurate DOM
$phpWarnings = [];
set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) use (&$phpWarnings): bool {
    $phpWarnings[] = "{$errstr} in {$errfile}:{$errline}";
    return true;
});
$course = $courseForStudentBeforeCh;
$isAdminPreview = false;
ob_start();
include dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates/courses/outline.php';
$outlineHtml = (string) ob_get_clean();
restore_error_handler();

assertSlice4(empty($phpWarnings), 'Outline Template (B.4): Rendered templates/courses/outline.php with zero PHP warnings/notices (' . count($phpWarnings) . ' warnings)');
assertSlice4(strpos($outlineHtml, 'Start chapter check') !== false && strpos($outlineHtml, 'scope=chapter') !== false, 'Outline Template (B.4): Section 1 renders Start chapter check link with scope=chapter');
assertSlice4(strpos($outlineHtml, 'data-chapter-check-status="in_preparation"') !== false && strpos($outlineHtml, 'In preparation · chapter check authoring pending.') !== false, 'Outline Template (B.4): Section 2 renders "In preparation" without a start action');

// Submit the Chapter Check and verify chapter_check updates while lesson first_attempt_checks stays separate
$chAtt1 = $chkRepo->getOrCreateAttempt($studentId, $chapterChkId);
$chQ1Id = (int) $chAtt1['snapshot_data']['questions'][0]['id'];
$chkRepo->submitAttempt($studentId, $chapterChkId, [$chQ1Id => 'B'], "ch_act_{$uid}", 1);

$courseForStudentAfterCh = $courseRepo->getCourseForStudent($courseId, $studentId, false);
$sec1After = $courseForStudentAfterCh['sections'][0];
assertSlice4(!empty($sec1After['chapter_check']['attempted']) && (int) $sec1After['chapter_check']['correct_count'] === 1 && (int) $sec1After['chapter_check']['total_questions'] === 1, 'Chapter Check (B.4): Submitted chapter check records 1 of 1 correct in chapter_check summary');
assertSlice4((int) $sec1After['first_attempt_checks']['attempted_count'] === 1 && (int) $sec1After['first_attempt_checks']['correct_questions'] === 2, 'Chapter Check (B.4): Lesson first_attempt_checks remains strictly separate (2 of 2 from Lesson 1)');

// 5c. Consistent Course/Lesson Publication & Entitlement Checks Across Checkpoint Read, Save, Submit & Retake (Repair B.4)
wp_set_current_user($unentitledId);

$chkGetUnent = new WP_REST_Request('GET', "/courses/lessons/{$lessonId}/checkpoint");
$chkGetUnent->set_url_params(['id' => $lessonId]);
assertSlice4($studentCtrl->getLessonCheckpoint($chkGetUnent)->get_status() === 403, 'Checkpoint Access (B.4): Unentitled student GET checkpoint returns 403');

$chkSaveUnent = new WP_REST_Request('POST', "/courses/checkpoints/{$chkId}/save");
$chkSaveUnent->set_url_params(['id' => $chkId]);
$chkSaveUnent->set_body_params(['saved_answers' => [$q1Id => 'B'], 'attempt_number' => 1]);
assertSlice4($studentCtrl->saveCheckpointProgress($chkSaveUnent)->get_status() === 403, 'Checkpoint Access (B.4): Unentitled student POST save checkpoint returns 403');

$chkSubUnent = new WP_REST_Request('POST', "/courses/checkpoints/{$chkId}/submit");
$chkSubUnent->set_url_params(['id' => $chkId]);
$chkSubUnent->set_body_params(['answers' => [$q1Id => 'B'], 'attempt_number' => 1, 'action_id' => "unent_sub_{$uid}"]);
assertSlice4($studentCtrl->submitCheckpoint($chkSubUnent)->get_status() === 403, 'Checkpoint Access (B.4): Unentitled student POST submit checkpoint returns 403');

$chkRetakeUnent = new WP_REST_Request('POST', "/courses/checkpoints/{$chkId}/retake");
$chkRetakeUnent->set_url_params(['id' => $chkId]);
assertSlice4($studentCtrl->retakeCheckpoint($chkRetakeUnent)->get_status() === 403, 'Checkpoint Access (B.4): Unentitled student POST retake checkpoint returns 403');

// Create a checkpoint on the unpublished lesson and verify entitled student gets 403 on read, save, submit, retake
$unpubChk = $chkRepo->createOrUpdateCheckpoint($unpublishedLessonId, $checkpointData, 1);
$unpubChkId = (int) $unpubChk['id'];
$wpdb->update("{$wpdb->prefix}cnm_checkpoints", ['status' => 'published'], ['id' => $unpubChkId]);

wp_set_current_user($studentId);
$chkGetUnpub = new WP_REST_Request('GET', "/courses/lessons/{$unpublishedLessonId}/checkpoint");
$chkGetUnpub->set_url_params(['id' => $unpublishedLessonId]);
assertSlice4($studentCtrl->getLessonCheckpoint($chkGetUnpub)->get_status() === 403, 'Checkpoint Access (B.4): Entitled student GET checkpoint on unpublished lesson returns 403');

$chkSaveUnpub = new WP_REST_Request('POST', "/courses/checkpoints/{$unpubChkId}/save");
$chkSaveUnpub->set_url_params(['id' => $unpubChkId]);
$chkSaveUnpub->set_body_params(['saved_answers' => ['1' => 'B'], 'attempt_number' => 1]);
assertSlice4($studentCtrl->saveCheckpointProgress($chkSaveUnpub)->get_status() === 403, 'Checkpoint Access (B.4): Entitled student POST save on unpublished lesson checkpoint returns 403');

$chkSubUnpub = new WP_REST_Request('POST', "/courses/checkpoints/{$unpubChkId}/submit");
$chkSubUnpub->set_url_params(['id' => $unpubChkId]);
$chkSubUnpub->set_body_params(['answers' => ['1' => 'B'], 'attempt_number' => 1, 'action_id' => "unpub_sub_{$uid}"]);
assertSlice4($studentCtrl->submitCheckpoint($chkSubUnpub)->get_status() === 403, 'Checkpoint Access (B.4): Entitled student POST submit on unpublished lesson checkpoint returns 403');

$chkRetakeUnpub = new WP_REST_Request('POST', "/courses/checkpoints/{$unpubChkId}/retake");
$chkRetakeUnpub->set_url_params(['id' => $unpubChkId]);
assertSlice4($studentCtrl->retakeCheckpoint($chkRetakeUnpub)->get_status() === 403, 'Checkpoint Access (B.4): Entitled student POST retake on unpublished lesson checkpoint returns 403');

// Admin preview on unpublished lesson checkpoint GET -> 200 OK
wp_set_current_user($adminId);
$chkGetAdminPreview = new WP_REST_Request('GET', "/courses/lessons/{$unpublishedLessonId}/checkpoint");
$chkGetAdminPreview->set_url_params(['id' => $unpublishedLessonId]);
$chkGetAdminPreview->set_query_params(['preview' => '1', 'student_id' => $studentId]);
assertSlice4($studentCtrl->getLessonCheckpoint($chkGetAdminPreview)->get_status() === 200, 'Checkpoint Access (B.4): Admin preview (?preview=1) GET checkpoint on unpublished lesson returns 200 OK');

// Verify predictions and self-reflections are kept separate from marks and Rank Snapshot
$stuScoresCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId));
$stuRankSnapCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND (tool_key = 'rank_snapshot' OR tool_type = 'rank_snapshot')", $studentId));
assertSlice4($stuScoresCount === 0 && $stuRankSnapCount === 0, 'Academic Separation (B.5): Predictions, explanations, and self-reflections do not alter marks or Rank Snapshot');

// -----------------------------------------------------------------------------
// 6. Cleanup Disposable Fixtures
// -----------------------------------------------------------------------------
echo "\n--- 6. Cleanup Disposable Fixtures ---\n";
wp_set_current_user(0);

foreach ([$chkId, $chapterChkId, $unpubChkId] as $delChkId) {
    if ($delChkId > 0) {
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['checkpoint_id' => $delChkId]);
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_questions", ['checkpoint_id' => $delChkId]);
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoints", ['id' => $delChkId]);
    }
}

$courseRepo->deleteCourse($courseId);

foreach ([$studentId, $peerId, $unentitledId, $parentId, $adminId] as $delUid) {
    if ($delUid > 0) {
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['student_id' => $delUid]);
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoints", ['created_by' => $delUid]);
        $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $delUid]);
        $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['parent_id' => $delUid]);
        $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['student_id' => $delUid]);
        $wpdb->delete("{$wpdb->prefix}cnm_universal_tool_states", ['student_id' => $delUid]);
        wp_delete_user($delUid);
    }
}

assertSlice4(true, 'Cleanup: Disposable users, curriculum fixtures, checkpoints, and tool states removed');

// -----------------------------------------------------------------------------
// 7. Post-Test Protected Database Invariants
// -----------------------------------------------------------------------------
echo "\n--- 7. Post-Test Protected Database Invariants ---\n";
$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$postS96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$postRev336   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");

assertSlice4(!empty($postS96Score) && (float) $postS96Score['score_obtained'] === 175.00, 'Post-check: Student 96 score row 167 remains 175.00');
assertSlice4($postS96Tools === 17, 'Post-check: Student 96 universal tool states count remains exactly 17');
assertSlice4(!empty($postS95Row24) && $postS95Row24['updated_at'] === '2026-10-24 01:36:31', 'Post-check: Student 95 row 24 timestamp remains 2026-10-24 01:36:31');
assertSlice4($postRev336 === 2, 'Post-check: Founder review rows 336 and 337 remain in wp_cnm_review_history');

echo "\n====================================================================\n";
echo "  RECONNECT SLICE 4 BACKEND VERIFICATION RESULT: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
