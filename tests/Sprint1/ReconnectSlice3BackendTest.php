<?php
declare(strict_types=1);

/**
 * CNM RECONNECT v1 — Slice 3 Backend Verification Suite
 *
 * Scope:
 * 1. Saved Moments & Resource References (`video_moment`, `concept_visual`, `formula_resource`, `handbook_section`):
 *    - Save, idempotent deduplication, personal label edit preserving source metadata, remove with zero impact on
 *      lesson coverage/checkpoints/ratings/doubts, and live source status (`available`, `revised`, `removed`, `unavailable`).
 * 2. Private Doubt Drafts & Explicit Submission:
 *    - Contextual draft creation & update for all 4 reference types, locked source metadata preservation,
 *      strict student-owner-only access (rejecting anonymous, cross-student, linked/unlinked parents, and staff/mentors/admins),
 *      draft-to-submitted transition, and `409 Conflict` (`draft_already_submitted`) blocking silent edits to submitted doubts.
 * 3. Authoritative Submission Reconciliation & Recovery:
 *    - `/courses/doubts/reconcile` for committed and uncommitted operation IDs / draft UIDs, duplicate submission retry idempotency,
 *      and `403 access_removed` / `403 unpublished` enforcement when entitlement or publication changes during editing.
 * 4. Replies, Follow-ups, Resolution & Academic Invariant Isolation:
 *    - Staff reply transitions status to `answered` (never auto-resolving), student follow-up in same thread preserves history,
 *      student explicit resolution & reopen, parent privacy summary redaction, zero automatic changes to topic ratings,
 *      checkpoint/test results, planner tasks, XP, or lesson completion, and zero writes on student GET/read routes.
 */

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

$passed = 0;
$failed = 0;

function assertSlice3(bool $condition, string $label): void {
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
echo "  CNM RECONNECT v1 — SLICE 3 BACKEND VERIFICATION SUITE\n";
echo "====================================================================\n";

// -----------------------------------------------------------------------------
// 1. Pre-Test Protected Database Invariants
// -----------------------------------------------------------------------------
echo "\n--- 1. Pre-Test Protected Database Invariants ---\n";
$preS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$preS96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$preS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$preRev336   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");

assertSlice3(!empty($preS96Score) && (float) $preS96Score['score_obtained'] === 175.00, 'Pre-check: Student 96 score row 167 is 175.00');
assertSlice3($preS96Tools === 17, 'Pre-check: Student 96 universal tool states count is 17');
assertSlice3(!empty($preS95Row24) && $preS95Row24['updated_at'] === '2026-10-24 01:36:31', 'Pre-check: Student 95 row 24 timestamp is 2026-10-24 01:36:31');
assertSlice3($preRev336 === 2, 'Pre-check: Founder review rows 336 and 337 exist in wp_cnm_review_history');

// -----------------------------------------------------------------------------
// 2. Setup Disposable Users, Course, Section, Lesson & Resources
// -----------------------------------------------------------------------------
echo "\n--- 2. Setup Disposable Users & Curriculum ---\n";
$container    = \CNM\Dashboard\App\Container::getInstance();
$courseRepo   = $container->make(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo      = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$progressRepo = $container->make(\CNM\Dashboard\Database\LectureProgressRepository::class);
$bookmarkRepo = $container->make(\CNM\Dashboard\Database\LessonBookmarkRepository::class);
$doubtRepo    = $container->make(\CNM\Dashboard\Database\DoubtRepository::class);
$chkRepo      = $container->make(\CNM\Dashboard\Database\CheckpointRepository::class);
$toolRepo     = $container->make(\CNM\Dashboard\Database\UniversalToolRepository::class);
$studentCtrl  = $container->make(\CNM\Dashboard\App\Controllers\CourseStudentController::class);
$doubtCtrl    = $container->make(\CNM\Dashboard\App\Controllers\DoubtController::class);

$uid = substr(md5(uniqid('s3_', true)), 0, 8);

// Clean up any leftover s3_* fixtures from an interrupted run
$resBase = $courseRepo->getProtectedResourcesBaseDir();
foreach (array_merge(glob($resBase . '/s3_*') ?: [], glob($resBase . '/visuals/s3_*') ?: []) as $staleFile) {
    @unlink($staleFile);
}
$leftoverCourses = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}cnm_courses WHERE slug LIKE 's3-physics-rotational-%'");
foreach ($leftoverCourses as $lcId) {
    $courseRepo->deleteCourse((int) $lcId);
}
$leftoverUsers = $wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 's3_%'");
foreach ($leftoverUsers as $luId) {
    $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['student_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_checkpoints", ['created_by' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['parent_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['student_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_lesson_bookmarks", ['student_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_doubt_action_receipts", ['actor_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_doubt_replies", ['author_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_doubts", ['student_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_lecture_progress", ['student_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_universal_tool_states", ['student_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_universal_tool_history", ['student_id' => (int) $luId]);
    wp_delete_user((int) $luId);
}

$adminId = wp_create_user('s3_adm_' . $uid, 'Pass123!@#', 's3_adm_' . $uid . '@test.local');
(new WP_User($adminId))->set_role('administrator');

$tutorId = wp_create_user('s3_tut_' . $uid, 'Pass123!@#', 's3_tut_' . $uid . '@test.local');
$tutorUser = new WP_User($tutorId);
$tutorUser->set_role('editor');
$tutorUser->add_cap('cnm_respond_doubts');

$studentA = wp_create_user('s3_stu_a_' . $uid, 'Pass123!@#', 's3_stu_a_' . $uid . '@test.local');
(new WP_User($studentA))->set_role('student');
update_user_meta($studentA, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($studentA, 'reconnect', ['source' => 'slice3_test', 'is_unlimited' => true]);

$studentB = wp_create_user('s3_stu_b_' . $uid, 'Pass123!@#', 's3_stu_b_' . $uid . '@test.local');
(new WP_User($studentB))->set_role('student');
update_user_meta($studentB, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($studentB, 'reconnect', ['source' => 'slice3_test', 'is_unlimited' => true]);

$unentStudent = wp_create_user('s3_unent_' . $uid, 'Pass123!@#', 's3_unent_' . $uid . '@test.local');
(new WP_User($unentStudent))->set_role('student');

$linkedParent = wp_create_user('s3_lpar_' . $uid, 'Pass123!@#', 's3_lpar_' . $uid . '@test.local');
(new WP_User($linkedParent))->set_role('parent');
$wpdb->insert("{$wpdb->prefix}cnm_parent_student_mappings", [
    'parent_id'  => $linkedParent,
    'student_id' => $studentA,
    'created_at' => current_time('mysql'),
]);

$unlinkedParent = wp_create_user('s3_upar_' . $uid, 'Pass123!@#', 's3_upar_' . $uid . '@test.local');
(new WP_User($unlinkedParent))->set_role('parent');

// Create valid SVG visual files on disk
$visDir = $resBase . '/visuals';
if (!is_dir($visDir)) {
    wp_mkdir_p($visDir);
}
$vis1Filename = 's3_vis1_' . $uid . '.svg';
$vis2Filename = 's3_vis2_' . $uid . '.svg';
$validSvgContent = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 200"><rect width="400" height="200" fill="#0B1220"/><circle cx="200" cy="100" r="60" stroke="#F2B84B" stroke-width="4" fill="none"/></svg>';
file_put_contents($visDir . '/' . $vis1Filename, $validSvgContent);
file_put_contents($visDir . '/' . $vis2Filename, $validSvgContent);

$courseId = $courseRepo->createCourse([
    'slug'                     => 's3-physics-rotational-' . $uid,
    'title'                    => 'Physics: Rotational Dynamics (Slice 3)',
    'description'              => 'Subject: Physics | Exam: JEE Advanced',
    'product_code'             => 'reconnect',
    'status'                   => 'published',
    'is_test_fixture'          => 1,
    'completion_threshold_pct' => 80,
    'created_by'               => $adminId,
]);
$sectionId = $courseRepo->createSection([
    'course_id'  => $courseId,
    'title'      => 'Chapter 1: Moment of Inertia & Theorems',
    'sort_order' => 1,
]);

$lessonId = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $sectionId,
    'title'                    => 'Parallel-Axis & Perpendicular-Axis Theorems',
    'slug'                     => 'parallel-perpendicular-axis-' . $uid,
    'content_notes'            => 'Deriving I = I_cm + M*d^2 and planar perpendicular-axis relations.',
    'duration_seconds'         => 88,
    'media_reference'          => 'sample_lecture.mp4',
    'status'                   => 'published',
    'sort_order'               => 1,
    'completion_threshold_pct' => 80,
]);

$courseRepo->addLessonVisual($lessonId, [
    'id'       => 'vis_axis_1',
    'title'    => 'Parallel-Axis Geometry Diagram',
    'alt_text' => 'Rigid body with center-of-mass axis and parallel displaced axis separated by distance d',
    'caption'  => 'Perpendicular distance d between COM axis and parallel rotation axis.',
    'filename' => $vis1Filename,
    'mime'     => 'image/svg+xml',
]);
$courseRepo->addLessonVisual($lessonId, [
    'id'       => 'vis_lamina_2',
    'title'    => 'Perpendicular-Axis Planar Lamina',
    'alt_text' => 'Planar lamina in XY plane with orthogonal Z axis',
    'caption'  => 'I_z = I_x + I_y applies strictly to thin planar bodies.',
    'filename' => $vis2Filename,
    'mime'     => 'image/svg+xml',
]);

$initialFormulaChart = [
    'title'     => 'Rotational Inertia Theorem Reference',
    'summary'   => 'All moments of inertia must be evaluated about a clearly specified axis.',
    'axis_note' => 'Measure all perpendicular distances relative to the specified axis.',
    'formulas'  => [
        [
            'name'       => 'Parallel-Axis Theorem',
            'expression' => 'I = I_cm + M d^2',
            'units'      => 'kg m^2',
            'conditions' => 'Valid for any rigid body; axis must be strictly parallel to the axis through the center of mass.',
            'symbols'    => [
                ['symbol' => 'I_cm', 'meaning' => 'Moment of inertia about center-of-mass axis', 'unit' => 'kg m^2'],
                ['symbol' => 'M',    'meaning' => 'Total mass of rigid body',                    'unit' => 'kg'],
                ['symbol' => 'd',    'meaning' => 'Perpendicular distance between parallel axes', 'unit' => 'm'],
            ],
        ],
        [
            'name'       => 'Perpendicular-Axis Theorem',
            'expression' => 'I_z = I_x + I_y',
            'units'      => 'kg m^2',
            'conditions' => 'Valid only for planar 2D laminae where x and y axes lie in the plane and z is perpendicular.',
            'symbols'    => [
                ['symbol' => 'I_z', 'meaning' => 'Moment of inertia about perpendicular z-axis', 'unit' => 'kg m^2'],
            ],
        ],
    ],
];
$courseRepo->saveLessonFormulaChart($lessonId, $initialFormulaChart);

$initialHandbook = [
    'title'    => 'Parallel & Perpendicular Axis Handbook',
    'subtitle' => 'Complete structured derivation and applicability rules.',
    'sections' => [
        [
            'id'           => 'sec_parallel',
            'title'        => '1. Parallel-Axis Theorem Derivation',
            'content'      => '<p>Let <code>r_i</code> be the position relative to the center of mass. The cross-term vanishes because <code>sum(m_i r_i) = 0</code> about the center of mass.</p>',
            'key_takeaway' => 'Always measure d from the center-of-mass axis, never between two arbitrary non-COM axes.',
        ],
        [
            'id'           => 'sec_perp',
            'title'        => '2. Perpendicular-Axis Theorem for Laminae',
            'content'      => '<p>For a flat lamina in the xy-plane, <code>z_i = 0</code> for every mass element, so <code>r_i^2 = x_i^2 + y_i^2</code>.</p>',
            'key_takeaway' => 'Do not apply I_z = I_x + I_y to 3D spheres or cylinders.',
        ],
    ],
];
$courseRepo->saveLessonHandbook($lessonId, $initialHandbook);

// Seed baseline academic state for studentA to prove zero unintended side effects
$progressRepo->recordHeartbeat($studentA, $lessonId, 36, 88, [
    'event'       => 'pause',
    'session_id'  => 's3_seed_sess',
    'seq'         => 1,
    'watched_seg' => [[0, 36]],
]);
$chk = $chkRepo->createOrUpdateCheckpoint($lessonId, [
    'title'              => 'Theorem Applicability Check',
    'passing_percentage' => 80.00,
], $adminId);
$chkId = (int) $chk['id'];
$chkRepo->saveQuestions($chkId, [
    [
        'order_index'       => 1,
        'question_text'     => 'Which axis must d be measured from in I = I_cm + M d^2?',
        'choices'           => [
            ['id' => 'A', 'text' => 'The axis passing through the center of mass'],
            ['id' => 'B', 'text' => 'Any arbitrary axis'],
        ],
        'correct_choice_id' => 'A',
        'explanation'       => 'The cross-term 2 d sum(m_i y_i) vanishes only when the reference axis passes through the center of mass.',
    ],
]);
$chkRepo->publishCheckpoint($chkId);
$chkQuestions = $chkRepo->getQuestions($chkId);
$qId = (int) $chkQuestions[0]['id'];
$chkRepo->getOrCreateAttempt($studentA, $chkId, false);
$reqSeedChk = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/checkpoints/{$chkId}/submit");
$reqSeedChk->set_url_params(['id' => $chkId]);
$reqSeedChk->set_body_params([
    'action_id'      => 's3_seed_chk_act_' . $uid,
    'answers'        => [$qId => 'A'],
    'attempt_number' => 1,
    'student_id'     => $studentA,
]);
wp_set_current_user($studentA);
$studentCtrl->submitCheckpoint($reqSeedChk);

$toolRepo->saveState($studentA, 'rank_snapshot', 'default', [
    'ratings' => ['rotational_motion' => 'B'],
]);
$toolRepo->saveState($studentA, 'power_planner', 'default', [
    'tasks' => [
        ['id' => 'task_s3_1', 'title' => 'Revise Parallel-Axis Theorem', 'status' => 'pending'],
    ],
]);

assertSlice3($courseId > 0 && $lessonId > 0, 'Created disposable published RECONNECT course, section, and lesson with visuals, formulas, and handbook');

// -----------------------------------------------------------------------------
// 3. Saved References (All 4 Types), Deduplication, Label Edit & Live Source Status
// -----------------------------------------------------------------------------
echo "\n--- 3. Saved References (4 Types), Deduplication, Label Edit & Live Source Status ---\n";
wp_set_current_user($studentA);

// 3a. Save video_moment
$reqBmVideo = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/bookmarks");
$reqBmVideo->set_url_params(['id' => (string) $lessonId]);
$reqBmVideo->set_param('reference_type', 'video_moment');
$reqBmVideo->set_param('source_id', 't_24');
$reqBmVideo->set_param('source_title', 'Cross-term cancellation at 00:24');
$reqBmVideo->set_param('source_context', 'Video moment at 00:24');
$reqBmVideo->set_param('timestamp_seconds', 24);
$reqBmVideo->set_param('title', 'Moment at 00:24');
$reqBmVideo->set_param('action_id', 'bm_vid_' . $uid);
$resBmVideo = $studentCtrl->saveBookmark($reqBmVideo);
$dataBmVideo = $resBmVideo->get_data();

assertSlice3($resBmVideo->get_status() === 201 && !empty($dataBmVideo['success']), 'Saved video_moment reference returns 201 Created');
$bmVideoId = (int) ($dataBmVideo['bookmark']['id'] ?? 0);
assertSlice3(($dataBmVideo['bookmark']['reference_type'] ?? '') === 'video_moment' && ($dataBmVideo['bookmark']['source_id'] ?? '') === 't_24', 'Saved video_moment preserves reference_type and source_id');
assertSlice3(($dataBmVideo['bookmark']['source_status'] ?? '') === 'available', 'Saved video_moment has live source_status = available');

// 3b. Save concept_visual
$reqBmVis = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/bookmarks");
$reqBmVis->set_url_params(['id' => (string) $lessonId]);
$reqBmVis->set_param('reference_type', 'concept_visual');
$reqBmVis->set_param('source_id', 'vis_axis_1');
$reqBmVis->set_param('source_title', 'Parallel-Axis Geometry Diagram');
$reqBmVis->set_param('source_context', 'Perpendicular distance d between COM axis and parallel rotation axis.');
$reqBmVis->set_param('timestamp_seconds', 24);
$reqBmVis->set_param('title', 'Visual: Parallel-Axis Geometry Diagram');
$reqBmVis->set_param('action_id', 'bm_vis_' . $uid);
$resBmVis = $studentCtrl->saveBookmark($reqBmVis);
$dataBmVis = $resBmVis->get_data();
$bmVisId = (int) ($dataBmVis['bookmark']['id'] ?? 0);

assertSlice3($resBmVis->get_status() === 201 && $bmVisId > 0 && $bmVisId !== $bmVideoId, 'Saved concept_visual at same video timestamp creates distinct bookmark via canonical resource identity');
assertSlice3(($dataBmVis['bookmark']['reference_type'] ?? '') === 'concept_visual' && ($dataBmVis['bookmark']['source_id'] ?? '') === 'vis_axis_1', 'Saved concept_visual preserves reference_type and source_id');

// 3c. Save formula_resource
$reqBmForm = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/bookmarks");
$reqBmForm->set_url_params(['id' => (string) $lessonId]);
$reqBmForm->set_param('reference_type', 'formula_resource');
$reqBmForm->set_param('source_id', 'formula_0');
$reqBmForm->set_param('source_title', 'Parallel-Axis Theorem');
$reqBmForm->set_param('source_context', 'I = I_cm + M d^2');
$reqBmForm->set_param('timestamp_seconds', 24);
$reqBmForm->set_param('title', 'Formula: Parallel-Axis Theorem');
$reqBmForm->set_param('action_id', 'bm_form_' . $uid);
$resBmForm = $studentCtrl->saveBookmark($reqBmForm);
$dataBmForm = $resBmForm->get_data();
$bmFormId = (int) ($dataBmForm['bookmark']['id'] ?? 0);

assertSlice3($resBmForm->get_status() === 201 && $bmFormId > 0, 'Saved formula_resource returns 201 Created');
assertSlice3(($dataBmForm['bookmark']['reference_type'] ?? '') === 'formula_resource' && ($dataBmForm['bookmark']['source_id'] ?? '') === 'formula_0', 'Saved formula_resource preserves reference_type and source_id');

// 3d. Save handbook_section
$reqBmHb = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/bookmarks");
$reqBmHb->set_url_params(['id' => (string) $lessonId]);
$reqBmHb->set_param('reference_type', 'handbook_section');
$reqBmHb->set_param('source_id', 'sec_parallel');
$reqBmHb->set_param('source_title', '1. Parallel-Axis Theorem Derivation');
$reqBmHb->set_param('source_context', 'Handbook Section: 1. Parallel-Axis Theorem Derivation');
$reqBmHb->set_param('timestamp_seconds', 24);
$reqBmHb->set_param('title', 'Handbook: 1. Parallel-Axis Theorem Derivation');
$reqBmHb->set_param('action_id', 'bm_hb_' . $uid);
$resBmHb = $studentCtrl->saveBookmark($reqBmHb);
$dataBmHb = $resBmHb->get_data();
$bmHbId = (int) ($dataBmHb['bookmark']['id'] ?? 0);

assertSlice3($resBmHb->get_status() === 201 && $bmHbId > 0, 'Saved handbook_section returns 201 Created');
assertSlice3(($dataBmHb['bookmark']['reference_type'] ?? '') === 'handbook_section' && ($dataBmHb['bookmark']['source_id'] ?? '') === 'sec_parallel', 'Saved handbook_section preserves reference_type and source_id');

// 3e. Idempotent deduplication by action_id and by (reference_type, source_id)
$resBmHbDupAction = $studentCtrl->saveBookmark($reqBmHb);
$dataBmHbDupAction = $resBmHbDupAction->get_data();
assertSlice3(!empty($dataBmHbDupAction['already_saved']) && (int) ($dataBmHbDupAction['bookmark']['id'] ?? 0) === $bmHbId, 'Repeat save with same action_id is idempotent and returns existing bookmark');

$reqBmHbDupSource = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/bookmarks");
$reqBmHbDupSource->set_url_params(['id' => (string) $lessonId]);
$reqBmHbDupSource->set_param('reference_type', 'handbook_section');
$reqBmHbDupSource->set_param('source_id', 'sec_parallel');
$reqBmHbDupSource->set_param('source_title', '1. Parallel-Axis Theorem Derivation');
$reqBmHbDupSource->set_param('title', 'Handbook: 1. Parallel-Axis Theorem Derivation');
$reqBmHbDupSource->set_param('action_id', 'bm_hb_second_action_' . $uid);
$resBmHbDupSource = $studentCtrl->saveBookmark($reqBmHbDupSource);
$dataBmHbDupSource = $resBmHbDupSource->get_data();
assertSlice3(!empty($dataBmHbDupSource['already_saved']) && (int) ($dataBmHbDupSource['bookmark']['id'] ?? 0) === $bmHbId, 'Repeat save of same (reference_type, source_id) with new action_id deduplicates cleanly');

// 3f. Edit personal label while preserving packed source metadata
$reqUpdateBm = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/bookmarks/{$bmHbId}");
$reqUpdateBm->set_url_params(['id' => (string) $lessonId, 'bookmarkId' => (string) $bmHbId]);
$reqUpdateBm->set_param('title', 'My Key Derivation Note: sum(m_i r_i) = 0');
$resUpdateBm = $studentCtrl->updateBookmark($reqUpdateBm);
$dataUpdateBm = $resUpdateBm->get_data();
assertSlice3($resUpdateBm->get_status() === 200 && ($dataUpdateBm['bookmark']['title'] ?? '') === 'My Key Derivation Note: sum(m_i r_i) = 0', 'Editing personal label updates bookmark title');
assertSlice3(
    ($dataUpdateBm['bookmark']['reference_type'] ?? '') === 'handbook_section' &&
    ($dataUpdateBm['bookmark']['source_id'] ?? '') === 'sec_parallel' &&
    ($dataUpdateBm['bookmark']['source_title'] ?? '') === '1. Parallel-Axis Theorem Derivation',
    'Editing personal label preserves packed reference_type, source_id, and original source_title'
);

// 3g. Live source status detection: revised, removed, and unavailable
$revisedHandbook = $initialHandbook;
$revisedHandbook['sections'][0]['heading'] = '1. Parallel-Axis Theorem Proof (Revised Heading)';
$revisedHandbook['sections'][0]['title']   = '1. Parallel-Axis Theorem Proof (Revised Heading)';
$courseRepo->saveLessonHandbook($lessonId, $revisedHandbook);

$metaBeforeRev = $courseRepo->getLessonMeta($lessonId);
$savedInitialVisuals = $metaBeforeRev['visuals'] ?? [];
$metaWithRemovedVis = $metaBeforeRev;
$metaWithRemovedVis['visuals'] = array_values(array_filter($savedInitialVisuals, static fn($v) => ($v['id'] ?? '') !== 'vis_axis_1'));
$courseRepo->saveLessonMeta($lessonId, $metaWithRemovedVis);

$reqGetBms = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/bookmarks");
$reqGetBms->set_url_params(['id' => (string) $lessonId]);
$resGetBms = $studentCtrl->getBookmarks($reqGetBms);
$bmsById = [];
foreach (($resGetBms->get_data()['bookmarks'] ?? []) as $row) {
    $bmsById[(int) $row['id']] = $row;
}

assertSlice3(($bmsById[$bmHbId]['source_status'] ?? '') === 'revised', 'Handbook section heading update is detected as source_status = revised');
assertSlice3(($bmsById[$bmHbId]['current_source_title'] ?? '') === '1. Parallel-Axis Theorem Proof (Revised Heading)', 'Revised handbook section reports updated current_source_title');
assertSlice3(($bmsById[$bmHbId]['title'] ?? '') === 'My Key Derivation Note: sum(m_i r_i) = 0', 'Revised source does not overwrite student personal bookmark label');
assertSlice3(($bmsById[$bmVisId]['source_status'] ?? '') === 'removed', 'Removed concept visual is detected as source_status = removed');
assertSlice3(stripos((string) ($bmsById[$bmVisId]['source_status_message'] ?? ''), 'removed') !== false, 'Removed concept visual provides honest source_status_message');

// Restore initial visuals and handbook
$metaRestored = $courseRepo->getLessonMeta($lessonId);
$metaRestored['visuals'] = $savedInitialVisuals;
$courseRepo->saveLessonMeta($lessonId, $metaRestored);
$courseRepo->saveLessonHandbook($lessonId, $initialHandbook);

// 3h. Removing a saved reference has zero impact on coverage, checkpoints, self-rating, or doubts
$covBeforeDel = $progressRepo->getProgress($studentA, $lessonId);
$chkBeforeDel = $chkRepo->getLatestAttempt($studentA, $chkId);
$rsBeforeDel  = $toolRepo->getState($studentA, 'rank_snapshot', 'default');

$reqDelBm = new WP_REST_Request('DELETE', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/bookmarks/{$bmFormId}");
$reqDelBm->set_url_params(['id' => (string) $lessonId, 'bookmarkId' => (string) $bmFormId]);
$resDelBm = $studentCtrl->deleteBookmark($reqDelBm);
assertSlice3($resDelBm->get_status() === 200 && !empty($resDelBm->get_data()['success']), 'Deleting saved formula reference succeeds');

$covAfterDel = $progressRepo->getProgress($studentA, $lessonId);
$chkAfterDel = $chkRepo->getLatestAttempt($studentA, $chkId);
$rsAfterDel  = $toolRepo->getState($studentA, 'rank_snapshot', 'default');

assertSlice3(
    (float) ($covBeforeDel->watched_seconds ?? 0) === (float) ($covAfterDel->watched_seconds ?? 0) &&
    (int) ($covBeforeDel->coverage_percent ?? 0) === (int) ($covAfterDel->coverage_percent ?? 0),
    'Removing saved reference does not alter watched_seconds or coverage_percent'
);
assertSlice3((float) ($chkBeforeDel['score_percentage'] ?? 0) === (float) ($chkAfterDel['score_percentage'] ?? 0), 'Removing saved reference does not alter checkpoint attempt scores');
assertSlice3(wp_json_encode($rsBeforeDel) === wp_json_encode($rsAfterDel), 'Removing saved reference does not alter Rank Snapshot self-ratings');

// Re-save formula_0 so all 4 types remain present
$reqBmForm->set_param('action_id', 'act_s3_bm_form_resave_' . $uid);
$studentCtrl->saveBookmark($reqBmForm);

// -----------------------------------------------------------------------------
// 4. Private Doubt Drafts & Strict Ownership / Privacy Boundaries
// -----------------------------------------------------------------------------
echo "\n--- 4. Private Doubt Drafts & Strict Ownership / Privacy Boundaries ---\n";
wp_set_current_user($studentA);

$draftUid1 = 'dr_s3_hb_' . $uid;
$reqSaveDraft = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubt-drafts");
$reqSaveDraft->set_url_params(['id' => (string) $lessonId]);
$reqSaveDraft->set_param('draft_uid', $draftUid1);
$reqSaveDraft->set_param('reference_type', 'handbook_section');
$reqSaveDraft->set_param('source_id', 'sec_parallel');
$reqSaveDraft->set_param('source_title', 'Handbook: 1. Parallel-Axis Theorem Derivation');
$reqSaveDraft->set_param('source_context', 'Handbook Section: 1. Parallel-Axis Theorem Derivation');
$reqSaveDraft->set_param('timestamp_seconds', 24);
$reqSaveDraft->set_param('title', 'Why does the cross-term 2d sum(m_i r_i) vanish only for the COM axis?');
$reqSaveDraft->set_param('context_note', 'I tried expanding (r_i + d)^2 for an axis 2 cm away from COM.');
$resSaveDraft = $doubtCtrl->saveLessonDraft($reqSaveDraft);
$dataSaveDraft = $resSaveDraft->get_data();

assertSlice3($resSaveDraft->get_status() === 200 && !empty($dataSaveDraft['success']), 'Saving private doubt draft returns 200 success');
assertSlice3(($dataSaveDraft['draft']['status'] ?? '') === 'draft' && ($dataSaveDraft['draft']['display_status_label'] ?? '') === 'Private draft', 'Saved private draft is marked status = draft (Private draft)');
assertSlice3(($dataSaveDraft['draft']['reference_type'] ?? '') === 'handbook_section' && ($dataSaveDraft['draft']['source_id'] ?? '') === 'sec_parallel', 'Saved private draft preserves locked reference_type and source_id');

// Update the same draft_uid without changing locked source context
$reqUpdateDraft = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubt-drafts");
$reqUpdateDraft->set_url_params(['id' => (string) $lessonId]);
$reqUpdateDraft->set_param('draft_uid', $draftUid1);
$reqUpdateDraft->set_param('reference_type', 'handbook_section');
$reqUpdateDraft->set_param('source_id', 'sec_parallel');
$reqUpdateDraft->set_param('source_title', 'Handbook: 1. Parallel-Axis Theorem Derivation');
$reqUpdateDraft->set_param('source_context', 'Handbook Section: 1. Parallel-Axis Theorem Derivation');
$reqUpdateDraft->set_param('timestamp_seconds', 24);
$reqUpdateDraft->set_param('title', 'Why does the cross-term 2d sum(m_i r_i) vanish strictly for the COM axis?');
$reqUpdateDraft->set_param('context_note', 'Updated note: I checked sum(m_i r_i) = M R_cm.');
$resUpdateDraft = $doubtCtrl->saveLessonDraft($reqUpdateDraft);
assertSlice3($resUpdateDraft->get_status() === 200 && count($doubtRepo->getDraftsForLesson($lessonId, $studentA)) === 1, 'Updating private draft by draft_uid updates in-place without duplicating');

// Save a second private draft to test draft deletion
$draftUidToDelete = 'dr_s3_temp_' . $uid;
$reqSaveDraft2 = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubt-drafts");
$reqSaveDraft2->set_url_params(['id' => (string) $lessonId]);
$reqSaveDraft2->set_param('draft_uid', $draftUidToDelete);
$reqSaveDraft2->set_param('reference_type', 'video_moment');
$reqSaveDraft2->set_param('source_id', 't_12');
$reqSaveDraft2->set_param('timestamp_seconds', 12);
$reqSaveDraft2->set_param('title', 'Temporary private draft to discard');
$doubtCtrl->saveLessonDraft($reqSaveDraft2);
assertSlice3(count($doubtRepo->getDraftsForLesson($lessonId, $studentA)) === 2, 'Two private drafts stored for studentA');

// Privacy & Ownership checks on Private Drafts:
// 1) Anonymous user -> 401
wp_set_current_user(0);
$reqAnonDrafts = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubt-drafts");
$reqAnonDrafts->set_url_params(['id' => (string) $lessonId]);
assertSlice3($doubtCtrl->getLessonDrafts($reqAnonDrafts)->get_status() === 401, 'Anonymous user rejected (401) on GET /doubt-drafts');
assertSlice3($doubtCtrl->saveLessonDraft($reqUpdateDraft)->get_status() === 401, 'Anonymous user rejected (401) on POST /doubt-drafts');

// 2) Linked Parent -> 403 Forbidden (parents cannot read or mutate student doubt drafts or doubts)
wp_set_current_user($linkedParent);
$reqParentDrafts = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubt-drafts");
$reqParentDrafts->set_url_params(['id' => (string) $lessonId]);
$reqParentDrafts->set_param('student_id', $studentA);
assertSlice3($doubtCtrl->getLessonDrafts($reqParentDrafts)->get_status() === 403, 'Linked parent rejected (403) on GET /doubt-drafts');
assertSlice3($doubtCtrl->saveLessonDraft($reqUpdateDraft)->get_status() === 403, 'Linked parent rejected (403) on POST /doubt-drafts');

$reqParentDelDraft = new WP_REST_Request('DELETE', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubt-drafts/{$draftUid1}");
$reqParentDelDraft->set_url_params(['id' => (string) $lessonId, 'draftUid' => $draftUid1]);
assertSlice3($doubtCtrl->deleteLessonDraft($reqParentDelDraft)->get_status() === 403, 'Linked parent rejected (403) on DELETE /doubt-drafts');

$reqParentDoubts = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubts");
$reqParentDoubts->set_url_params(['id' => (string) $lessonId]);
$reqParentDoubts->set_param('student_id', $studentA);
assertSlice3($doubtCtrl->getDoubtsForLesson($reqParentDoubts)->get_status() === 403, 'Linked parent rejected (403) on GET /doubts');

// 3) Unlinked Parent -> 403 Forbidden
wp_set_current_user($unlinkedParent);
assertSlice3($doubtCtrl->getLessonDrafts($reqParentDrafts)->get_status() === 403, 'Unlinked parent rejected (403) on GET /doubt-drafts');

// 4) Staff / Tutor / Admin -> 403 Forbidden on private drafts (unsubmitted drafts are strictly private to the student)
wp_set_current_user($tutorId);
$reqTutorDrafts = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubt-drafts");
$reqTutorDrafts->set_url_params(['id' => (string) $lessonId]);
$reqTutorDrafts->set_param('student_id', $studentA);
$resTutorDrafts = $doubtCtrl->getLessonDrafts($reqTutorDrafts);
assertSlice3($resTutorDrafts->get_status() === 403 && ($resTutorDrafts->get_data()['error'] ?? '') === 'private_draft_owner_only', 'Tutor/Staff rejected (403 private_draft_owner_only) on GET /doubt-drafts');

wp_set_current_user($adminId);
$resAdminDrafts = $doubtCtrl->getLessonDrafts($reqTutorDrafts);
assertSlice3($resAdminDrafts->get_status() === 403 && ($resAdminDrafts->get_data()['error'] ?? '') === 'private_draft_owner_only', 'Admin rejected (403 private_draft_owner_only) on GET /doubt-drafts');
assertSlice3($doubtCtrl->saveLessonDraft($reqUpdateDraft)->get_status() === 403, 'Admin rejected (403) on POST /doubt-drafts');
assertSlice3($doubtCtrl->deleteLessonDraft($reqParentDelDraft)->get_status() === 403, 'Admin rejected (403) on DELETE /doubt-drafts');

// 5) Another Student (studentB) -> 403 when querying studentA, and isolated when querying own drafts
wp_set_current_user($studentB);
$reqStuBCross = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubt-drafts");
$reqStuBCross->set_url_params(['id' => (string) $lessonId]);
$reqStuBCross->set_param('student_id', $studentA);
assertSlice3($doubtCtrl->getLessonDrafts($reqStuBCross)->get_status() === 403, 'Another student (studentB) rejected (403) when passing student_id = studentA');

$reqStuBOwn = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubt-drafts");
$reqStuBOwn->set_url_params(['id' => (string) $lessonId]);
$resStuBOwn = $doubtCtrl->getLessonDrafts($reqStuBOwn);
assertSlice3($resStuBOwn->get_status() === 200 && empty($resStuBOwn->get_data()['drafts']), 'StudentB own draft list is empty and completely isolated from StudentA drafts');

$resStuBDelA = $doubtCtrl->deleteLessonDraft($reqParentDelDraft);
assertSlice3(count($doubtRepo->getDraftsForLesson($lessonId, $studentA)) === 2, 'StudentB cannot delete StudentA private draft');

// StudentA deletes the temporary second draft
wp_set_current_user($studentA);
$reqDelDraft2 = new WP_REST_Request('DELETE', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubt-drafts/{$draftUidToDelete}");
$reqDelDraft2->set_url_params(['id' => (string) $lessonId, 'draftUid' => $draftUidToDelete]);
$resDelDraft2 = $doubtCtrl->deleteLessonDraft($reqDelDraft2);
assertSlice3($resDelDraft2->get_status() === 200 && count($doubtRepo->getDraftsForLesson($lessonId, $studentA)) === 1, 'StudentA discards temporary private draft cleanly');

// -----------------------------------------------------------------------------
// 5. Explicit Submission, Reconciliation & Blocking Edits to Submitted Drafts
// -----------------------------------------------------------------------------
echo "\n--- 5. Explicit Submission, Reconciliation & Blocking Edits to Submitted Drafts ---\n";
wp_set_current_user($studentA);

// Before submitting, verify reconcile returns not_found
$submitActionId1 = 'act_s3_sub1_' . $uid;
$reqRecPre = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/doubts/reconcile');
$reqRecPre->set_param('action_id', $submitActionId1);
$reqRecPre->set_param('draft_uid', $draftUid1);
$reqRecPre->set_param('lesson_id', $lessonId);
$resRecPre = $doubtCtrl->reconcileDoubt($reqRecPre);
assertSlice3(
    $resRecPre->get_status() === 200 &&
    empty($resRecPre->get_data()['reconciled']) &&
    ($resRecPre->get_data()['status'] ?? '') === 'not_found',
    'Reconcile before submission returns reconciled = false, status = not_found'
);

// Submit the private draft explicitly
$reqSubmit1 = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/doubts/submit');
$reqSubmit1->set_param('action_id', $submitActionId1);
$reqSubmit1->set_param('draft_uid', $draftUid1);
$reqSubmit1->set_param('student_id', $studentA);
$reqSubmit1->set_param('course_id', $courseId);
$reqSubmit1->set_param('lesson_id', $lessonId);
$reqSubmit1->set_param('reference_type', 'handbook_section');
$reqSubmit1->set_param('source_id', 'sec_parallel');
$reqSubmit1->set_param('source_title', 'Handbook: 1. Parallel-Axis Theorem Derivation');
$reqSubmit1->set_param('source_context', 'Handbook Section: 1. Parallel-Axis Theorem Derivation');
$reqSubmit1->set_param('video_timestamp_seconds', 24);
$reqSubmit1->set_param('title', 'Why does the cross-term 2d sum(m_i r_i) vanish strictly for the COM axis?');
$reqSubmit1->set_param('context_note', 'Updated note: I checked sum(m_i r_i) = M R_cm.');
$reqSubmit1->set_param('content', "Why does the cross-term 2d sum(m_i r_i) vanish strictly for the COM axis?\n\nContext: Updated note: I checked sum(m_i r_i) = M R_cm.");

$resSubmit1 = $doubtCtrl->submitDoubt($reqSubmit1);
$dataSubmit1 = $resSubmit1->get_data();
$submittedDoubtId = (int) ($dataSubmit1['doubt_id'] ?? 0);

assertSlice3($resSubmit1->get_status() === 201 && !empty($dataSubmit1['success']) && $submittedDoubtId > 0, 'Explicit doubt submission succeeds (201) and returns doubt_id');
assertSlice3(($dataSubmit1['doubt']['status'] ?? '') === 'open', 'Submitted doubt has initial status = open (Submitted · Awaiting reply)');
assertSlice3(
    ($dataSubmit1['doubt']['reference_type'] ?? '') === 'handbook_section' &&
    ($dataSubmit1['doubt']['source_id'] ?? '') === 'sec_parallel' &&
    ($dataSubmit1['doubt']['source_title'] ?? '') === 'Handbook: 1. Parallel-Axis Theorem Derivation',
    'Submitted doubt preserves Slice 3 reference_type, source_id, and source_title'
);
assertSlice3(count($doubtRepo->getDraftsForLesson($lessonId, $studentA)) === 0, 'Submitting private draft removes it from active private drafts list');

// Attempting to overwrite the already-submitted draft_uid via saveLessonDraft must fail with 409 Conflict
$resOverwriteSubmitted = $doubtCtrl->saveLessonDraft($reqUpdateDraft);
assertSlice3(
    $resOverwriteSubmitted->get_status() === 409 &&
    ($resOverwriteSubmitted->get_data()['error'] ?? '') === 'draft_already_submitted',
    'Attempting to edit an already-submitted question via the private draft endpoint returns 409 Conflict (draft_already_submitted)'
);

// Duplicate retry with same action_id or same draft_uid is idempotent
$resSubmitDupAction = $doubtCtrl->submitDoubt($reqSubmit1);
assertSlice3(
    $resSubmitDupAction->get_status() === 200 &&
    !empty($resSubmitDupAction->get_data()['already_submitted']) &&
    (int) ($resSubmitDupAction->get_data()['doubt_id'] ?? 0) === $submittedDoubtId,
    'Retry submission with same action_id is idempotent and returns existing doubt_id without duplicating'
);

// Authoritative Reconciliation after commit (simulating lost client response recovery)
$resRecPost = $doubtCtrl->reconcileDoubt($reqRecPre);
$dataRecPost = $resRecPost->get_data();
assertSlice3(
    $resRecPost->get_status() === 200 &&
    !empty($dataRecPost['reconciled']) &&
    ($dataRecPost['status'] ?? '') === 'committed' &&
    (int) ($dataRecPost['doubt_id'] ?? 0) === $submittedDoubtId &&
    ($dataRecPost['doubt']['title'] ?? '') === 'Why does the cross-term 2d sum(m_i r_i) vanish strictly for the COM axis?',
    'Reconcile endpoint authoritatively confirms committed submission by action_id/draft_uid and returns full doubt record'
);

// Cross-student reconciliation cannot leak studentA's doubt to studentB
wp_set_current_user($studentB);
$resRecCross = $doubtCtrl->reconcileDoubt($reqRecPre);
assertSlice3(empty($resRecCross->get_data()['reconciled']), 'Cross-student reconcile does not leak studentA committed doubt to studentB');

// -----------------------------------------------------------------------------
// 6. Replies, Follow-ups, Student Resolution & Academic Invariant Isolation
// -----------------------------------------------------------------------------
echo "\n--- 6. Replies, Follow-ups, Student Resolution & Academic Invariant Isolation ---\n";

// Snapshot studentA's academic records before reply/resolution lifecycle
$snapProgressBefore = $progressRepo->getProgress($studentA, $lessonId);
$snapChkBefore      = $chkRepo->getLatestAttempt($studentA, $chkId);
$snapRankBefore     = $toolRepo->getState($studentA, 'rank_snapshot', 'default');
$snapPlanBefore     = $toolRepo->getState($studentA, 'power_planner', 'default');
$snapXpBefore       = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d", $studentA));
$snapScoresBefore   = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentA));

// 6a. Tutor replies to the submitted doubt
wp_set_current_user($tutorId);
$reqTutorReply = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/doubts/{$submittedDoubtId}/reply");
$reqTutorReply->set_url_params(['id' => (string) $submittedDoubtId]);
$reqTutorReply->set_param('content', 'By definition of the center of mass, sum(m_i r_i) = 0 when r_i is measured from the COM.');
$reqTutorReply->set_param('action_id', 'act_tut_rep1_' . $uid);
$resTutorReply = $doubtCtrl->replyDoubt($reqTutorReply);
$dataTutorReply = $resTutorReply->get_data();

assertSlice3($resTutorReply->get_status() === 201 && !empty($dataTutorReply['success']), 'Authorized tutor reply succeeds (201)');
assertSlice3(($dataTutorReply['doubt']['status'] ?? '') === 'answered', 'Tutor reply sets status = answered (Reply available) and NEVER auto-resolves');
assertSlice3(count($dataTutorReply['doubt']['replies'] ?? []) === 1, 'Doubt thread contains 1 reply after tutor response');

// 6b. Student reads the reply (GET /doubts) — reading does NOT auto-resolve or imply mastery
wp_set_current_user($studentA);
$reqReadDoubts = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubts");
$reqReadDoubts->set_url_params(['id' => (string) $lessonId]);
$resReadDoubts = $doubtCtrl->getDoubtsForLesson($reqReadDoubts);
$readDoubtRow = $resReadDoubts->get_data()['doubts'][0] ?? [];
assertSlice3(($readDoubtRow['status'] ?? '') === 'answered', 'Reading reply keeps doubt status = answered (does not auto-resolve)');

// 6c. Student posts a follow-up in the same contextual thread
$reqStuFollowup = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/doubts/{$submittedDoubtId}/reply");
$reqStuFollowup->set_url_params(['id' => (string) $submittedDoubtId]);
$reqStuFollowup->set_param('content', 'Thank you! So if we shift between two non-COM parallel axes d_1 and d_2, we must route through I_cm first?');
$reqStuFollowup->set_param('action_id', 'act_stu_fup1_' . $uid);
$resStuFollowup = $doubtCtrl->replyDoubt($reqStuFollowup);
$dataStuFollowup = $resStuFollowup->get_data();

assertSlice3($resStuFollowup->get_status() === 201 && ($dataStuFollowup['doubt']['status'] ?? '') !== 'resolved', 'Student follow-up in thread succeeds (201) and keeps thread open/active');
assertSlice3(count($dataStuFollowup['doubt']['replies'] ?? []) === 2, 'Contextual thread preserves both prior tutor reply and new student follow-up');

// 6d. Tutor replies to follow-up, then Student explicitly marks resolved
wp_set_current_user($tutorId);
$reqTutorReply2 = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/doubts/{$submittedDoubtId}/reply");
$reqTutorReply2->set_url_params(['id' => (string) $submittedDoubtId]);
$reqTutorReply2->set_param('content', 'Exactly: compute I_cm = I_1 - M d_1^2 first, then I_2 = I_cm + M d_2^2.');
$reqTutorReply2->set_param('action_id', 'act_tut_rep2_' . $uid);
$doubtCtrl->replyDoubt($reqTutorReply2);

wp_set_current_user($studentA);
$reqResolve = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/doubts/{$submittedDoubtId}/resolve");
$reqResolve->set_url_params(['id' => (string) $submittedDoubtId]);
$reqResolve->set_param('action_id', 'act_stu_res_' . $uid);
$resResolve = $doubtCtrl->resolveDoubt($reqResolve);
$dataResolve = $resResolve->get_data();

assertSlice3($resResolve->get_status() === 200 && ($dataResolve['doubt']['status'] ?? '') === 'resolved', 'Student explicit resolution transitions doubt status to resolved');
assertSlice3(count($dataResolve['doubt']['replies'] ?? []) === 3, 'Resolved doubt preserves full 3-message reply thread');

// Idempotent repeat resolve
$resResolveDup = $doubtCtrl->resolveDoubt($reqResolve);
assertSlice3($resResolveDup->get_status() === 200 && !empty($resResolveDup->get_data()['already_resolved']), 'Repeat resolve is idempotent');

// 6e. Parent-safe summary redaction check
$parentSummary = $doubtRepo->getParentSafeSummaryForStudent($studentA);
$parentSummaryJson = wp_json_encode($parentSummary);
assertSlice3(
    (int) ($parentSummary['total_submitted_count'] ?? 0) === 1 &&
    (int) ($parentSummary['resolved_count'] ?? 0) === 1 &&
    stripos($parentSummaryJson, 'cross-term') === false &&
    stripos($parentSummaryJson, 'Updated note') === false,
    'Parent-safe summary exposes aggregate counts only and never leaks question text, context notes, or replies'
);

// 6f. Verify zero automatic changes to topic ratings, test results, planner tasks, XP, or lesson completion
$snapProgressAfter = $progressRepo->getProgress($studentA, $lessonId);
$snapChkAfter      = $chkRepo->getLatestAttempt($studentA, $chkId);
$snapRankAfter     = $toolRepo->getState($studentA, 'rank_snapshot', 'default');
$snapPlanAfter     = $toolRepo->getState($studentA, 'power_planner', 'default');
$snapXpAfter       = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d", $studentA));
$snapScoresAfter   = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentA));

assertSlice3(
    (float) ($snapProgressBefore->watched_seconds ?? 0) === (float) ($snapProgressAfter->watched_seconds ?? 0) &&
    (int) ($snapProgressBefore->coverage_percent ?? 0) === (int) ($snapProgressAfter->coverage_percent ?? 0) &&
    (int) ($snapProgressBefore->is_completed ?? 0) === (int) ($snapProgressAfter->is_completed ?? 0),
    'Doubt submission, replies, and resolution do not alter lecture progress or completion'
);
assertSlice3(wp_json_encode($snapChkBefore) === wp_json_encode($snapChkAfter), 'Doubt lifecycle does not alter checkpoint attempt results');
assertSlice3(wp_json_encode($snapRankBefore) === wp_json_encode($snapRankAfter), 'Doubt lifecycle does not automatically change topic ratings in Rank Snapshot');
assertSlice3(wp_json_encode($snapPlanBefore) === wp_json_encode($snapPlanAfter), 'Doubt lifecycle does not automatically modify planner tasks');
assertSlice3($snapXpBefore === $snapXpAfter && $snapScoresBefore === $snapScoresAfter, 'Doubt lifecycle does not award XP or alter test scores');

// -----------------------------------------------------------------------------
// 7. Zero Student GET/Read Database Writes
// -----------------------------------------------------------------------------
echo "\n--- 7. Zero Student GET/Read Database Writes ---\n";
wp_set_current_user($studentA);
$writeQueries = [];
$queryFilter = function (string $query) use (&$writeQueries): string {
    if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|CREATE)\b/i', $query)) {
        $writeQueries[] = $query;
    }
    return $query;
};
add_filter('query', $queryFilter);

$studentCtrl->getBookmarks($reqGetBms);
$reqOwnDrafts = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubt-drafts");
$reqOwnDrafts->set_url_params(['id' => (string) $lessonId]);
$doubtCtrl->getLessonDrafts($reqOwnDrafts);
$doubtCtrl->getDoubtsForLesson($reqReadDoubts);

ob_start();
$_GET = [];
$studentCtrl->showLessonWeb(['id' => $lessonId]);
$lessonHtmlOnRead = (string) ob_get_clean();

remove_filter('query', $queryFilter);
assertSlice3(
    empty($writeQueries) && stripos($lessonHtmlOnRead, 'cnm-reconnect-drawer') !== false,
    'Zero database write queries (0 DDL, 0 DML) executed during student GET bookmarks, GET doubt-drafts, GET doubts, and lesson player render'
);

// -----------------------------------------------------------------------------
// 8. Access Removed (403 access_removed) & Lesson Unpublished (403 unpublished)
// -----------------------------------------------------------------------------
echo "\n--- 8. Access Removed & Lesson Unpublished Enforcement ---\n";
wp_set_current_user($unentStudent);

$reqUnentBm = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/bookmarks");
$reqUnentBm->set_url_params(['id' => (string) $lessonId]);
$resUnentBm = $studentCtrl->getBookmarks($reqUnentBm);
assertSlice3($resUnentBm->get_status() === 403 && ($resUnentBm->get_data()['error'] ?? '') === 'access_removed', 'Unentitled student receives 403 access_removed on GET /bookmarks');

$reqUnentDraft = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubt-drafts");
$reqUnentDraft->set_url_params(['id' => (string) $lessonId]);
$reqUnentDraft->set_param('title', 'Unentitled draft');
$resUnentDraft = $doubtCtrl->saveLessonDraft($reqUnentDraft);
assertSlice3($resUnentDraft->get_status() === 403 && ($resUnentDraft->get_data()['error'] ?? '') === 'access_removed', 'Unentitled student receives 403 access_removed on POST /doubt-drafts');

$reqUnentSub = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/doubts/submit');
$reqUnentSub->set_param('lesson_id', $lessonId);
$reqUnentSub->set_param('course_id', $courseId);
$reqUnentSub->set_param('title', 'Unentitled question');
$reqUnentSub->set_param('content', 'Unentitled content');
$resUnentSub = $doubtCtrl->submitDoubt($reqUnentSub);
assertSlice3($resUnentSub->get_status() === 403 && ($resUnentSub->get_data()['error'] ?? '') === 'access_removed', 'Unentitled student receives 403 access_removed on POST /doubts/submit');

// Now unpublish the lesson and verify entitled studentA receives 403 unpublished
$wpdb->update("{$wpdb->prefix}cnm_course_lessons", ['status' => 'draft'], ['id' => $lessonId]);
wp_set_current_user($studentA);

$resUnpubBm = $studentCtrl->getBookmarks($reqGetBms);
assertSlice3($resUnpubBm->get_status() === 403 && ($resUnpubBm->get_data()['error'] ?? '') === 'unpublished', 'Entitled student receives 403 unpublished on GET /bookmarks when lesson is unpublished');

$resUnpubDraft = $doubtCtrl->saveLessonDraft($reqSaveDraft2);
assertSlice3($resUnpubDraft->get_status() === 403 && ($resUnpubDraft->get_data()['error'] ?? '') === 'unpublished', 'Entitled student receives 403 unpublished on POST /doubt-drafts when lesson is unpublished');

$resUnpubSub = $doubtCtrl->submitDoubt($reqSubmit1);
assertSlice3($resUnpubSub->get_status() === 403 && ($resUnpubSub->get_data()['error'] ?? '') === 'unpublished', 'Entitled student receives 403 unpublished on POST /doubts/submit when lesson is unpublished');

// Restore lesson publication for Section 9 focused repair checks
$wpdb->update("{$wpdb->prefix}cnm_course_lessons", ['status' => 'published'], ['id' => $lessonId]);

// -----------------------------------------------------------------------------
// 9. Focused Slice 3 Repairs: Canonical Identity, Durable Drafts, Concurrency,
//    Canonical Submission Snapshots, Lesson-Scoped Reconcile & Error Redaction
// -----------------------------------------------------------------------------
echo "\n--- 9. Focused Slice 3 Repairs Verification ---\n";
wp_set_current_user($studentA);

// 9a. Colliding bookmark source IDs (visual_41500 and visual_42626) in the same lesson
$courseRepo->addLessonVisual($lessonId, [
    'id'       => 'visual_41500',
    'title'    => 'Free-Body Diagram A (41500)',
    'alt_text' => 'Diagram 41500',
    'caption'  => 'First visual with colliding legacy CRC32 slot.',
    'filename' => $vis1Filename,
    'mime'     => 'image/svg+xml',
]);
$courseRepo->addLessonVisual($lessonId, [
    'id'       => 'visual_42626',
    'title'    => 'Angular Momentum Diagram B (42626)',
    'alt_text' => 'Diagram 42626',
    'caption'  => 'Second visual with colliding legacy CRC32 slot.',
    'filename' => $vis2Filename,
    'mime'     => 'image/svg+xml',
]);

$reqBm41500 = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/bookmarks");
$reqBm41500->set_url_params(['id' => (string) $lessonId]);
$reqBm41500->set_param('reference_type', 'concept_visual');
$reqBm41500->set_param('source_id', 'visual_41500');
$reqBm41500->set_param('source_title', 'Free-Body Diagram A (41500)');
$reqBm41500->set_param('source_context', 'First visual with colliding legacy CRC32 slot.');
$reqBm41500->set_param('timestamp_seconds', 31);
$reqBm41500->set_param('title', 'Visual: Free-Body Diagram A (41500)');
$reqBm41500->set_param('action_id', 'bm_v41500_' . $uid);
$resBm41500 = $studentCtrl->saveBookmark($reqBm41500);
$dataBm41500 = $resBm41500->get_data();
$bm41500Id = (int) ($dataBm41500['bookmark']['id'] ?? 0);

$reqBm42626 = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/bookmarks");
$reqBm42626->set_url_params(['id' => (string) $lessonId]);
$reqBm42626->set_param('reference_type', 'concept_visual');
$reqBm42626->set_param('source_id', 'visual_42626');
$reqBm42626->set_param('source_title', 'Angular Momentum Diagram B (42626)');
$reqBm42626->set_param('source_context', 'Second visual with colliding legacy CRC32 slot.');
$reqBm42626->set_param('timestamp_seconds', 31);
$reqBm42626->set_param('title', 'Visual: Angular Momentum Diagram B (42626)');
$reqBm42626->set_param('action_id', 'bm_v42626_' . $uid);
$resBm42626 = $studentCtrl->saveBookmark($reqBm42626);
$dataBm42626 = $resBm42626->get_data();
$bm42626Id = (int) ($dataBm42626['bookmark']['id'] ?? 0);

assertSlice3(
    $resBm41500->get_status() === 201 &&
    $resBm42626->get_status() === 201 &&
    $bm41500Id > 0 &&
    $bm42626Id > 0 &&
    $bm41500Id !== $bm42626Id &&
    empty($dataBm42626['already_saved']),
    'Colliding legacy CRC32 visual IDs visual_41500 and visual_42626 both save as distinct canonical bookmarks (201)'
);

$rawBm41500 = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_lesson_bookmarks WHERE id = %d", $bm41500Id), ARRAY_A);
$rawBm42626 = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_lesson_bookmarks WHERE id = %d", $bm42626Id), ARRAY_A);
assertSlice3(
    $rawBm41500['timestamp_seconds'] === null &&
    (int) ($rawBm41500['captured_timestamp_seconds'] ?? -1) === 31 &&
    $rawBm41500['reference_type'] === 'concept_visual' &&
    $rawBm41500['source_id'] === 'visual_41500' &&
    $rawBm42626['timestamp_seconds'] === null &&
    $rawBm42626['reference_type'] === 'concept_visual' &&
    $rawBm42626['source_id'] === 'visual_42626',
    'Non-video bookmarks store NULL in timestamp_seconds, preserve captured_timestamp_seconds, and store canonical reference_type + source_id columns'
);

$resGetColliding = $studentCtrl->getBookmarks($reqGetBms);
$collidingMap = [];
foreach (($resGetColliding->get_data()['bookmarks'] ?? []) as $bRow) {
    $collidingMap[(string) ($bRow['source_id'] ?? '')] = $bRow;
}
assertSlice3(
    isset($collidingMap['visual_41500'], $collidingMap['visual_42626']) &&
    ($collidingMap['visual_41500']['source_title'] ?? '') === 'Free-Body Diagram A (41500)' &&
    ($collidingMap['visual_42626']['source_title'] ?? '') === 'Angular Momentum Diagram B (42626)' &&
    ($collidingMap['visual_41500']['source_status'] ?? '') === 'available' &&
    ($collidingMap['visual_42626']['source_status'] ?? '') === 'available',
    'Both visual_41500 and visual_42626 are independently listed and reopenable with accurate source titles and available status'
);

// 9b. Bookmark action_id replay validation: identical retry (200) vs mismatched source/lesson/payload (409)
$resBm41500Retry = $studentCtrl->saveBookmark($reqBm41500);
assertSlice3(
    $resBm41500Retry->get_status() === 200 &&
    !empty($resBm41500Retry->get_data()['already_saved']) &&
    (int) ($resBm41500Retry->get_data()['bookmark']['id'] ?? 0) === $bm41500Id,
    'Exact bookmark retry with same action_id and identical payload returns 200 already_saved'
);

$reqBmConflictSource = clone $reqBm41500;
$reqBmConflictSource->set_param('source_id', 'visual_42626');
$resBmConflictSource = $studentCtrl->saveBookmark($reqBmConflictSource);
assertSlice3(
    $resBmConflictSource->get_status() === 409 &&
    ($resBmConflictSource->get_data()['error'] ?? '') === 'action_conflict',
    'Reusing bookmark action_id with different source_id returns 409 Conflict (action_conflict)'
);

$reqBmConflictTitle = clone $reqBm41500;
$reqBmConflictTitle->set_param('title', 'Tampered title on reused action_id');
$resBmConflictTitle = $studentCtrl->saveBookmark($reqBmConflictTitle);
assertSlice3(
    $resBmConflictTitle->get_status() === 409 &&
    ($resBmConflictTitle->get_data()['error'] ?? '') === 'action_conflict',
    'Reusing bookmark action_id with modified title/note payload returns 409 Conflict (action_conflict)'
);

// Create a second lesson to test cross-lesson action_id conflict on bookmarks and reconcile
$lessonId2 = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $sectionId,
    'title'                    => 'Conservation of Angular Momentum',
    'slug'                     => 'conservation-angular-momentum-' . $uid,
    'content_notes'            => 'Second lesson for cross-lesson action_id scoping.',
    'duration_seconds'         => 60,
    'media_reference'          => 'sample_lecture.mp4',
    'status'                   => 'published',
    'sort_order'               => 2,
    'completion_threshold_pct' => 80,
]);

$reqBmConflictLesson = clone $reqBm41500;
$reqBmConflictLesson->set_url_params(['id' => (string) $lessonId2]);
$resBmConflictLesson = $studentCtrl->saveBookmark($reqBmConflictLesson);
assertSlice3(
    $resBmConflictLesson->get_status() === 409 &&
    ($resBmConflictLesson->get_data()['error'] ?? '') === 'action_conflict',
    'Reusing bookmark action_id across a different lesson returns 409 Conflict (action_conflict)'
);

// 9c. Versioned migration lifecycle (8.26.0), postconditions, failure safety & repository read-only constructor/guard
$constructorCapturedSql = [];
$ctorFilter = static function (string $query) use (&$constructorCapturedSql): string {
    $constructorCapturedSql[] = $query;
    return $query;
};
add_filter('query', $ctorFilter);
$freshBookmarkRepo = new \CNM\Dashboard\Database\LessonBookmarkRepository($wpdb);
remove_filter('query', $ctorFilter);

assertSlice3(
    empty($constructorCapturedSql),
    'LessonBookmarkRepository::__construct() executes zero SQL queries (no DDL ALTER TABLE and no UPDATE backfills)'
);

$origPrefix = $wpdb->prefix;
$isoPrefix = 'cnm_s3m_' . $uid . '_';
$isoTable = $isoPrefix . 'cnm_lesson_bookmarks';
$isoOptKey = '_cnm_test_db_ver_s3_' . $uid;

try {
    $origOptionsTable = $wpdb->options;
    $wpdb->set_prefix($isoPrefix);
    $wpdb->options = $origOptionsTable;
    $wpdb->query("DROP TABLE IF EXISTS `{$isoTable}`");

    // Create exact previous 8.17.0 / 8.25.0 bookmark schema (before 8.26.0 canonical identity columns existed)
    $charsetCollate = $wpdb->get_charset_collate();
    $wpdb->query("CREATE TABLE `{$isoTable}` (
        `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        `student_id` bigint(20) unsigned NOT NULL,
        `lesson_id` bigint(20) unsigned NOT NULL,
        `course_id` bigint(20) unsigned NOT NULL DEFAULT 0,
        `timestamp_seconds` int(10) unsigned NOT NULL,
        `title` varchar(255) NOT NULL DEFAULT '',
        `note` text NULL,
        `action_id` varchar(128) NULL,
        `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_student_lesson_ts` (`student_id`, `lesson_id`, `timestamp_seconds`),
        UNIQUE KEY `uq_student_bookmark_action` (`student_id`, `action_id`),
        KEY `idx_student_lesson` (`student_id`, `lesson_id`)
    ) {$charsetCollate}");

    // Seed legacy plain video bookmark and legacy packed-resource bookmarks (including colliding CRC32 slot)
    $legacyPackedNote = \CNM\Dashboard\Database\LessonBookmarkRepository::packReferenceNote(
        'concept_visual',
        'vis_lamina_2',
        18,
        'Legacy packed visual note',
        [
            'source_title'   => 'Perpendicular-Axis Planar Lamina',
            'source_context' => 'I_z = I_x + I_y applies strictly to thin planar bodies.',
        ]
    );
    $wpdb->insert($isoTable, [
        'student_id'        => $studentB,
        'course_id'         => $courseId,
        'lesson_id'         => $lessonId,
        'timestamp_seconds' => 1081883692,
        'title'             => 'Visual: Perpendicular-Axis Planar Lamina',
        'note'              => $legacyPackedNote,
        'action_id'         => 'legacy_packed_bm_' . $uid,
        'created_at'        => '2026-10-25 10:00:00',
        'updated_at'        => '2026-10-25 10:00:00',
    ]);
    $legacyPackedId = (int) $wpdb->insert_id;

    $wpdb->insert($isoTable, [
        'student_id'        => $studentB,
        'course_id'         => $courseId,
        'lesson_id'         => $lessonId,
        'timestamp_seconds' => 42,
        'title'             => 'Moment at 00:42',
        'note'              => 'Plain legacy video moment note at 00:42',
        'action_id'         => 'legacy_video_bm_' . $uid,
        'created_at'        => '2026-10-25 10:05:00',
        'updated_at'        => '2026-10-25 10:05:00',
    ]);
    $legacyVideoId = (int) $wpdb->insert_id;

    // Verify incomplete schema blocks writes via LessonBookmarkRepository::assertCanonicalWriteSchemaReady()
    $isoRepo = new \CNM\Dashboard\Database\LessonBookmarkRepository($wpdb);
    $writeBlockedOnPreMigration = false;
    try {
        $isoRepo->createBookmark($studentB, $lessonId, 55, 'Blocked write before migration', 'Note', 'blk_pre_' . $uid, $courseId);
    } catch (\RuntimeException $e) {
        $writeBlockedOnPreMigration = stripos($e->getMessage(), 'Bookmark storage schema is incomplete') !== false;
    }
    assertSlice3(
        $writeBlockedOnPreMigration,
        'Incomplete pre-8.26.0 schema blocks bookmark writes via assertCanonicalWriteSchemaReady()'
    );

    // Verify legacy rows are still safely readable on GET paths without executing any writes
    $isoReadQueries = [];
    $isoReadFilter = static function (string $query) use (&$isoReadQueries): string {
        $isoReadQueries[] = $query;
        return $query;
    };
    add_filter('query', $isoReadFilter);
    $preMigratedList = $isoRepo->getBookmarksForLesson($studentB, $lessonId);
    remove_filter('query', $isoReadFilter);
    $isoReadWriteCount = 0;
    foreach ($isoReadQueries as $rq) {
        if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE)\b/i', $rq)) {
            $isoReadWriteCount++;
        }
    }
    assertSlice3(
        count($preMigratedList) === 2 && $isoReadWriteCount === 0,
        'Pre-8.26.0 legacy bookmark rows are readable with zero DDL/DML writes on read paths'
    );

    // Set isolated VersionManager to 8.25.0 and test injected ALTER failure does not advance schema version
    $isoVersionMgr = new \CNM\Dashboard\Database\VersionManager($isoOptKey, $wpdb);
    $isoVersionMgr->updateVersion('8.25.0');
    $isoMigrator = new \CNM\Dashboard\Database\Migrator($isoVersionMgr, new \CNM\Dashboard\Database\SchemaInspector($wpdb), $wpdb);
    $isoMigrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddLessonBookmarkCanonicalResourceIdentityMigration($wpdb));

    $prevSuppressMig = $wpdb->suppress_errors(true);
    $injectAlterFail = static function (string $query) use ($isoTable): string {
        if (stripos($query, "ALTER TABLE `{$isoTable}` ADD COLUMN `source_id`") !== false) {
            return "ALTER TABLE `{$isoTable}` ADD COLUMN `source_id` INVALID_SQL_TYPE";
        }
        return $query;
    };
    add_filter('query', $injectAlterFail);
    $alterFailedAsExpected = false;
    try {
        $isoMigrator->run('8.26.0');
    } catch (\CNM\Dashboard\Database\Exceptions\MigrationSqlException $e) {
        $alterFailedAsExpected = true;
    } finally {
        remove_filter('query', $injectAlterFail);
    }

    assertSlice3(
        $alterFailedAsExpected && $isoVersionMgr->getRawPersistedVersion() === '8.25.0',
        'Injected ALTER TABLE failure throws MigrationSqlException and does not advance persisted schema version'
    );

    // Test injected backfill UPDATE failure on partial upgrade (reference_type already added) does not advance version
    $injectUpdateFail = static function (string $query) use ($isoTable): string {
        if (stripos($query, "UPDATE `{$isoTable}`") !== false) {
            return "UPDATE `{$isoTable}` SET `non_existent_col` = 1 WHERE `id` = 1";
        }
        return $query;
    };
    add_filter('query', $injectUpdateFail);
    $updateFailedAsExpected = false;
    try {
        $isoMigrator->run('8.26.0');
    } catch (\CNM\Dashboard\Database\Exceptions\MigrationSqlException $e) {
        $updateFailedAsExpected = true;
    } finally {
        remove_filter('query', $injectUpdateFail);
    }

    assertSlice3(
        $updateFailedAsExpected && $isoVersionMgr->getRawPersistedVersion() === '8.25.0',
        'Injected backfill UPDATE failure on partially upgraded table throws MigrationSqlException and does not advance schema version'
    );

    // Test conflicting duplicate canonical resource rows fail closed without deleting or merging student bookmarks
    $conflictPackedNote = \CNM\Dashboard\Database\LessonBookmarkRepository::packReferenceNote(
        'concept_visual',
        'vis_lamina_2',
        25,
        'Second conflicting row for same visual',
        ['source_title' => 'Perpendicular-Axis Planar Lamina']
    );
    $wpdb->insert($isoTable, [
        'student_id'                 => $studentB,
        'course_id'                  => $courseId,
        'lesson_id'                  => $lessonId,
        'reference_type'             => 'concept_visual',
        'source_id'                  => 'vis_lamina_2',
        'timestamp_seconds'          => null,
        'captured_timestamp_seconds' => 25,
        'title'                      => 'Conflicting duplicate visual bookmark',
        'note'                       => $conflictPackedNote,
        'action_id'                  => 'conflict_dup_bm_' . $uid,
        'created_at'                 => '2026-10-25 10:10:00',
        'updated_at'                 => '2026-10-25 10:10:00',
    ]);
    $conflictDupId = (int) $wpdb->insert_id;

    $conflictDetected = false;
    $conflictMessage = '';
    try {
        $isoMigrator->run('8.26.0');
    } catch (\CNM\Dashboard\Database\Exceptions\MigrationSqlException $e) {
        $conflictDetected = true;
        $conflictMessage = $e->getMessage();
    }
    $countAfterConflict = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$isoTable}`");
    assertSlice3(
        $conflictDetected &&
        stripos($conflictMessage, 'vis_lamina_2') !== false &&
        $isoVersionMgr->getRawPersistedVersion() === '8.25.0' &&
        $countAfterConflict === 3,
        'Conflicting duplicate canonical bookmark rows fail closed with explicit conflict report and preserve all student rows untouched'
    );

    // Remove the deliberate conflict fixture and test recovery from partial upgrade to full 8.26.0 completion
    $wpdb->delete($isoTable, ['id' => $conflictDupId]);
    $wpdb->suppress_errors($prevSuppressMig);

    $appliedVersions = $isoMigrator->run('8.26.0');
    assertSlice3(
        in_array('8.26.0', $appliedVersions, true) && $isoVersionMgr->getRawPersistedVersion() === '8.26.0',
        'Migration 8.26.0 recovers cleanly from partial upgrade, verifies postconditions, and advances persisted version to 8.26.0'
    );

    // Verify legacy packed-resource and plain video rows after migration
    $upPacked = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$isoTable}` WHERE id = %d", $legacyPackedId), ARRAY_A);
    $upVideo  = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$isoTable}` WHERE id = %d", $legacyVideoId), ARRAY_A);
    $hydPacked = $isoRepo->hydrateBookmarkRow($upPacked);
    $hydVideo  = $isoRepo->hydrateBookmarkRow($upVideo);

    assertSlice3(
        ($upPacked['reference_type'] ?? '') === 'concept_visual' &&
        ($upPacked['source_id'] ?? '') === 'vis_lamina_2' &&
        $upPacked['timestamp_seconds'] === null &&
        (int) ($upPacked['captured_timestamp_seconds'] ?? -1) === 18 &&
        ($upPacked['title'] ?? '') === 'Visual: Perpendicular-Axis Planar Lamina' &&
        ($upPacked['action_id'] ?? '') === 'legacy_packed_bm_' . $uid &&
        ($hydPacked['note'] ?? '') === 'Legacy packed visual note' &&
        ($hydPacked['source_title'] ?? '') === 'Perpendicular-Axis Planar Lamina' &&
        ($upVideo['reference_type'] ?? '') === 'video_moment' &&
        ($upVideo['source_id'] ?? '') === 'video_42' &&
        (int) ($upVideo['timestamp_seconds'] ?? -1) === 42 &&
        (int) ($upVideo['captured_timestamp_seconds'] ?? -1) === 42 &&
        ($upVideo['title'] ?? '') === 'Moment at 00:42' &&
        ($upVideo['note'] ?? '') === 'Plain legacy video moment note at 00:42' &&
        ($upVideo['action_id'] ?? '') === 'legacy_video_bm_' . $uid &&
        ($hydVideo['note'] ?? '') === 'Plain legacy video moment note at 00:42',
        'Migration 8.26.0 preserves legacy video and packed-resource rows, labels, notes, source contexts, and action identities'
    );

    // Verify repeat execution (idempotency)
    $migInstance = new \CNM\Dashboard\Database\Migrations\AddLessonBookmarkCanonicalResourceIdentityMigration($wpdb);
    $migInstance->up();
    $migInstance->assertPostconditions();
    $upPackedRerun = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$isoTable}` WHERE id = %d", $legacyPackedId), ARRAY_A);
    $upVideoRerun  = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$isoTable}` WHERE id = %d", $legacyVideoId), ARRAY_A);
    assertSlice3(
        $upPackedRerun === $upPacked && $upVideoRerun === $upVideo,
        'Repeat execution of AddLessonBookmarkCanonicalResourceIdentityMigration::up() is idempotent and leaves migrated rows unchanged'
    );

    // Verify non-unique index with the same name (uq_student_lesson_resource) is rejected by postconditions AND repository write guard
    $wpdb->query("ALTER TABLE `{$isoTable}` DROP INDEX `uq_student_lesson_resource`");
    $wpdb->query("ALTER TABLE `{$isoTable}` ADD INDEX `uq_student_lesson_resource` (`student_id`, `lesson_id`, `reference_type`, `source_id`)");

    $nonUniquePostconditionCaught = false;
    try {
        $migInstance->assertPostconditions();
    } catch (\CNM\Dashboard\Database\Exceptions\MigrationPostconditionException $e) {
        $nonUniquePostconditionCaught = stripos($e->getMessage(), 'uq_student_lesson_resource') !== false;
    }

    $nonUniqueWriteBlocked = false;
    try {
        $isoRepo->createBookmark($studentB, $lessonId, 60, 'Should fail on non-unique index', null, 'blk_nonuniq_' . $uid, $courseId);
    } catch (\RuntimeException $e) {
        $nonUniqueWriteBlocked = stripos($e->getMessage(), 'uq_student_lesson_resource') !== false;
    }

    assertSlice3(
        $nonUniquePostconditionCaught && $nonUniqueWriteBlocked,
        'Non-unique uq_student_lesson_resource index is rejected by both migration postconditions and repository write guard'
    );

    // Verify wrong column list on uq_student_lesson_resource is rejected by postconditions AND repository write guard
    $wpdb->query("ALTER TABLE `{$isoTable}` DROP INDEX `uq_student_lesson_resource`");
    $wpdb->query("ALTER TABLE `{$isoTable}` ADD UNIQUE INDEX `uq_student_lesson_resource` (`student_id`, `lesson_id`, `source_id`)");

    $wrongColsPostconditionCaught = false;
    try {
        $migInstance->assertPostconditions();
    } catch (\CNM\Dashboard\Database\Exceptions\MigrationPostconditionException $e) {
        $wrongColsPostconditionCaught = stripos($e->getMessage(), 'uq_student_lesson_resource') !== false;
    }

    $wrongColsWriteBlocked = false;
    try {
        $isoRepo->createBookmark($studentB, $lessonId, 60, 'Should fail on wrong index columns', null, 'blk_wrongcols_' . $uid, $courseId);
    } catch (\RuntimeException $e) {
        $wrongColsWriteBlocked = stripos($e->getMessage(), 'uq_student_lesson_resource') !== false;
    }

    assertSlice3(
        $wrongColsPostconditionCaught && $wrongColsWriteBlocked,
        'Incorrectly ordered/defined columns on uq_student_lesson_resource are rejected by both migration postconditions and repository write guard'
    );
} finally {
    $wpdb->query("DROP TABLE IF EXISTS `{$isoTable}`");
    $wpdb->set_prefix($origPrefix);
    delete_option($isoOptKey);
}

// Ensure active workspace database is upgraded to TableInstaller::TARGET_SCHEMA_VERSION (8.26.0)
\CNM\Dashboard\Database\TableInstaller::install();
$activeVerMgr = new \CNM\Dashboard\Database\VersionManager();
assertSlice3(
    \CNM\Dashboard\Database\TableInstaller::TARGET_SCHEMA_VERSION === '8.26.0' &&
    $activeVerMgr->getRawPersistedVersion() === '8.26.0',
    'Active workspace schema is migrated and verified at version 8.26.0 via TableInstaller::install()'
);

// Verify controller saveBookmark returns a safe redacted 500 if canonical schema/index check fails
$brokenSchemaInspector = new class($wpdb) extends \CNM\Dashboard\Database\SchemaInspector {
    public function getIndexDetails(string $table, string $indexName): ?array {
        if ($indexName === 'uq_student_lesson_resource') {
            return null;
        }
        return parent::getIndexDetails($table, $indexName);
    }
};
$origContainerRepo = $studentCtrl->getBookmarkRepo();
$studentCtrl->setBookmarkRepo(new \CNM\Dashboard\Database\LessonBookmarkRepository($wpdb, $brokenSchemaInspector));
wp_set_current_user($studentA);
$reqBrokenSchema = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/bookmarks");
$reqBrokenSchema->set_url_params(['id' => (string) $lessonId]);
$reqBrokenSchema->set_param('reference_type', 'concept_visual');
$reqBrokenSchema->set_param('source_id', 'visual_schema_guard_test');
$reqBrokenSchema->set_param('timestamp_seconds', 12);
$reqBrokenSchema->set_param('title', 'Should not save when index missing');
$reqBrokenSchema->set_param('action_id', 'bm_broken_schema_' . $uid);
$resBrokenSchema = $studentCtrl->saveBookmark($reqBrokenSchema);
$brokenSchemaBody = wp_json_encode($resBrokenSchema->get_data());
$studentCtrl->setBookmarkRepo($origContainerRepo);

$countBrokenSaved = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_lesson_bookmarks WHERE action_id = %s",
    'bm_broken_schema_' . $uid
));
assertSlice3(
    $resBrokenSchema->get_status() === 500 &&
    ($resBrokenSchema->get_data()['error'] ?? '') === 'server_error' &&
    !empty($resBrokenSchema->get_data()['correlation_id']) &&
    stripos($brokenSchemaBody, 'uq_student_lesson_resource') === false &&
    $countBrokenSaved === 0,
    'Controller saveBookmark fails closed with redacted 500 and correlation_id (zero writes) when canonical uniqueness index is missing'
);

// 9d. Concurrent distinct-reference bookmark saves for the same student and lesson
$phpBin = PHP_BINARY;
$phpIni = php_ini_loaded_file();
$phpBaseArgs = array_merge([$phpBin], $phpIni ? ['-c', $phpIni] : [], ['-d', 'display_startup_errors=0']);
$wpLoadPath = dirname(__DIR__, 2) . '/app/public/wp-load.php';

$concBmScript = sys_get_temp_dir() . '/s3_conc_bm_' . $uid . '.php';
file_put_contents($concBmScript, '<?php
require_once ' . var_export($wpLoadPath, true) . ';
$refType = $argv[1];
$srcId   = $argv[2];
$title   = $argv[3];
$actId   = $argv[4];
$stuId   = (int) $argv[5];
$crsId   = (int) $argv[6];
$lesId   = (int) $argv[7];
$repo = \CNM\Dashboard\App\Container::getInstance()->make(\CNM\Dashboard\Database\LessonBookmarkRepository::class);
$packed = \CNM\Dashboard\Database\LessonBookmarkRepository::packReferenceNote($refType, $srcId, 15, null, [
    "source_title"   => $title,
    "source_context" => "Concurrent save test",
]);
$res = $repo->createBookmark($stuId, $lesId, 15, $title, $packed, $actId, $crsId);
echo "\n__JSON__" . wp_json_encode(["status" => empty($res["already_saved"]) ? "created" : "dup", "id" => (int) ($res["id"] ?? 0)]);
');

$descSpec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$pBm1 = proc_open(array_merge($phpBaseArgs, [$concBmScript, 'formula_resource', 'formula_1', 'Formula: Perpendicular-Axis', "bm_conc_1_{$uid}", (string) $studentB, (string) $courseId, (string) $lessonId]), $descSpec, $pipesBm1);
$pBm2 = proc_open(array_merge($phpBaseArgs, [$concBmScript, 'handbook_section', 'sec_perp', 'Handbook: Perpendicular-Axis', "bm_conc_2_{$uid}", (string) $studentB, (string) $courseId, (string) $lessonId]), $descSpec, $pipesBm2);
$outBm1 = stream_get_contents($pipesBm1[1]); fclose($pipesBm1[0]); fclose($pipesBm1[1]); fclose($pipesBm1[2]); proc_close($pBm1);
$outBm2 = stream_get_contents($pipesBm2[1]); fclose($pipesBm2[0]); fclose($pipesBm2[1]); fclose($pipesBm2[2]); proc_close($pBm2);
@unlink($concBmScript);

$jsonBm1 = json_decode(strpos((string) $outBm1, '__JSON__') !== false ? substr((string) $outBm1, strpos((string) $outBm1, '__JSON__') + 8) : (string) $outBm1, true);
$jsonBm2 = json_decode(strpos((string) $outBm2, '__JSON__') !== false ? substr((string) $outBm2, strpos((string) $outBm2, '__JSON__') + 8) : (string) $outBm2, true);
assertSlice3(
    ($jsonBm1['status'] ?? '') === 'created' &&
    ($jsonBm2['status'] ?? '') === 'created' &&
    (int) ($jsonBm1['id'] ?? 0) > 0 &&
    (int) ($jsonBm2['id'] ?? 0) > 0 &&
    (int) $jsonBm1['id'] !== (int) $jsonBm2['id'],
    'Concurrent distinct-reference bookmark saves for the same student and lesson both succeed without collision'
);

// 9e. Durable draft & submitted-source metadata verification in wp_cnm_universal_tool_states
$draftStateRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'reconnect_doubt_drafts' AND tool_key = %s",
    $studentA,
    'lesson_' . $lessonId
), ARRAY_A);
$draftStateData = is_array($draftStateRow) ? json_decode((string) ($draftStateRow['data'] ?? ''), true) : null;
$metaStateRow = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'reconnect_doubt_source_meta' AND tool_key = %s",
    $studentA,
    'doubt_' . $submittedDoubtId
), ARRAY_A);
$metaStateData = is_array($metaStateRow) ? json_decode((string) ($metaStateRow['data'] ?? ''), true) : null;

assertSlice3(
    is_array($draftStateData) &&
    (int) ($draftStateData['version'] ?? 0) >= 1 &&
    isset($draftStateData['submitted_map'][$draftUid1]['doubt_id']) &&
    (int) $draftStateData['submitted_map'][$draftUid1]['doubt_id'] === $submittedDoubtId &&
    is_array($metaStateData) &&
    ($metaStateData['source_id'] ?? '') === 'sec_parallel' &&
    ($metaStateData['draft_uid'] ?? '') === $draftUid1,
    'Private draft map, submitted-draft map, and submitted doubt source metadata are durably persisted in wp_cnm_universal_tool_states with version tracking'
);

// 9f. Genuine storage-failure injection at $wpdb boundary: rollback, draft preservation & error redaction
$failDraftUid = 'dr_fail_atomic_' . $uid;
$reqSaveFailDraft = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/doubt-drafts");
$reqSaveFailDraft->set_url_params(['id' => (string) $lessonId]);
$reqSaveFailDraft->set_param('draft_uid', $failDraftUid);
$reqSaveFailDraft->set_param('reference_type', 'formula_resource');
$reqSaveFailDraft->set_param('source_id', 'formula_0');
$reqSaveFailDraft->set_param('source_title', 'Parallel-Axis Theorem');
$reqSaveFailDraft->set_param('source_context', 'I = I_cm + M d^2');
$reqSaveFailDraft->set_param('timestamp_seconds', 28);
$reqSaveFailDraft->set_param('title', 'Does M in I = I_cm + M d^2 include the mass of a massless connecting rod?');
$reqSaveFailDraft->set_param('context_note', 'Testing atomic rollback when durable metadata storage fails.');
$resSaveFailDraft = $doubtCtrl->saveLessonDraft($reqSaveFailDraft);
assertSlice3($resSaveFailDraft->get_status() === 200, 'Seeded active private draft before storage-failure injection');

$prevSuppress = $wpdb->suppress_errors(true);

// Test 1: Inject storage failure during saveLessonDraft
$failDraftWriteFilter = static function (string $query): string {
    if (preg_match('/^\s*(INSERT|UPDATE)\b/i', $query) && stripos($query, 'cnm_universal_tool_states') !== false) {
        return "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Simulated SQL failure on wp_cnm_universal_tool_states'";
    }
    return $query;
};
add_filter('query', $failDraftWriteFilter);

$reqFailDraftUpdate = clone $reqSaveFailDraft;
$reqFailDraftUpdate->set_param('title', 'Attempted update while storage is failing');
$resFailDraftUpdate = $doubtCtrl->saveLessonDraft($reqFailDraftUpdate);
$failDraftBody = wp_json_encode($resFailDraftUpdate->get_data());
remove_filter('query', $failDraftWriteFilter);

assertSlice3(
    $resFailDraftUpdate->get_status() === 500 &&
    ($resFailDraftUpdate->get_data()['error'] ?? '') === 'server_error' &&
    !empty($resFailDraftUpdate->get_data()['correlation_id']) &&
    stripos($failDraftBody, 'wp_cnm_') === false &&
    stripos($failDraftBody, 'SQLSTATE') === false &&
    stripos($failDraftBody, 'Simulated SQL') === false,
    'Failed durable draft write returns 500 with correlation_id and redacts all internal SQL/table details'
);

// Test 2: Inject storage failure on reconnect_doubt_source_meta write during submitDoubt
// Must roll back the doubt & receipt creation and preserve the active private draft!
$doubtsBeforeFailSub = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_doubts WHERE student_id = %d AND lesson_id = %d", $studentA, $lessonId));
$failActionId = 'act_fail_atomic_' . $uid;

$failMetaWriteFilter = static function (string $query): string {
    if (preg_match('/^\s*(INSERT|UPDATE)\b/i', $query) && stripos($query, 'reconnect_doubt_source_meta') !== false) {
        return "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Simulated metadata write failure on wp_cnm_universal_tool_states'";
    }
    return $query;
};
add_filter('query', $failMetaWriteFilter);

$reqFailSubmit = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/doubts/submit');
$reqFailSubmit->set_param('action_id', $failActionId);
$reqFailSubmit->set_param('draft_uid', $failDraftUid);
$reqFailSubmit->set_param('student_id', $studentA);
$reqFailSubmit->set_param('course_id', $courseId);
$reqFailSubmit->set_param('lesson_id', $lessonId);
$reqFailSubmit->set_param('reference_type', 'formula_resource');
$reqFailSubmit->set_param('source_id', 'formula_0');
$reqFailSubmit->set_param('source_title', 'Parallel-Axis Theorem');
$reqFailSubmit->set_param('source_context', 'I = I_cm + M d^2');
$reqFailSubmit->set_param('video_timestamp_seconds', 28);
$reqFailSubmit->set_param('title', 'Does M in I = I_cm + M d^2 include the mass of a massless connecting rod?');
$reqFailSubmit->set_param('context_note', 'Testing atomic rollback when durable metadata storage fails.');
$reqFailSubmit->set_param('content', "Does M in I = I_cm + M d^2 include the mass of a massless connecting rod?\n\nContext: Testing atomic rollback when durable metadata storage fails.");

$resFailSubmit = $doubtCtrl->submitDoubt($reqFailSubmit);
$failSubmitBody = wp_json_encode($resFailSubmit->get_data());
remove_filter('query', $failMetaWriteFilter);
$wpdb->suppress_errors($prevSuppress);

$doubtsAfterFailSub = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_doubts WHERE student_id = %d AND lesson_id = %d", $studentA, $lessonId));
$orphanReceiptCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_doubt_action_receipts WHERE action_id = %s", $failActionId));
$activeDraftsAfterFail = $doubtRepo->getDraftsForLesson($lessonId, $studentA);

assertSlice3(
    $resFailSubmit->get_status() === 500 &&
    !empty($resFailSubmit->get_data()['correlation_id']) &&
    stripos($failSubmitBody, 'wp_cnm_') === false &&
    stripos($failSubmitBody, 'SQLSTATE') === false &&
    $doubtsAfterFailSub === $doubtsBeforeFailSub &&
    $orphanReceiptCount === 0 &&
    count($activeDraftsAfterFail) === 1 &&
    ($activeDraftsAfterFail[0]['draft_uid'] ?? '') === $failDraftUid,
    'Storage failure during submission rolls back doubt and receipt creation, preserves the active private draft, and returns a redacted 500 response'
);

// Retry the same submission after storage recovery -> must succeed cleanly!
$resRecoveredSubmit = $doubtCtrl->submitDoubt($reqFailSubmit);
$recoveredDoubtId = (int) ($resRecoveredSubmit->get_data()['doubt_id'] ?? 0);
assertSlice3(
    $resRecoveredSubmit->get_status() === 201 &&
    $recoveredDoubtId > 0 &&
    count($doubtRepo->getDraftsForLesson($lessonId, $studentA)) === 0,
    'Retrying submission with original action_id and draft_uid after storage failure succeeds (201) and transitions draft cleanly'
);

// 9g. Canonical submission snapshot verification: exact retry (200) vs modified source_title/source_context/draft_uid (409),
//     v1 legacy receipt compatibility, and immutability after lesson source edits
$resSnapExact = $doubtCtrl->submitDoubt($reqFailSubmit);
assertSlice3(
    $resSnapExact->get_status() === 200 &&
    !empty($resSnapExact->get_data()['already_submitted']) &&
    (int) ($resSnapExact->get_data()['doubt_id'] ?? 0) === $recoveredDoubtId,
    'Canonical v2 submission snapshot allows exact retry (200 already_submitted)'
);

$reqSnapModTitle = clone $reqFailSubmit;
$reqSnapModTitle->set_param('source_title', 'Modified Source Title On Reused Action ID');
$resSnapModTitle = $doubtCtrl->submitDoubt($reqSnapModTitle);
assertSlice3(
    $resSnapModTitle->get_status() === 409 &&
    ($resSnapModTitle->get_data()['conflict']['conflict_type'] ?? '') === 'payload_mismatch',
    'Canonical v2 submission snapshot rejects reused action_id with modified source_title (409 payload_mismatch)'
);

$reqSnapModCtx = clone $reqFailSubmit;
$reqSnapModCtx->set_param('source_context', 'Modified Source Context On Reused Action ID');
$resSnapModCtx = $doubtCtrl->submitDoubt($reqSnapModCtx);
assertSlice3(
    $resSnapModCtx->get_status() === 409 &&
    ($resSnapModCtx->get_data()['conflict']['conflict_type'] ?? '') === 'payload_mismatch',
    'Canonical v2 submission snapshot rejects reused action_id with modified source_context (409 payload_mismatch)'
);

$reqSnapModDraft = clone $reqFailSubmit;
$reqSnapModDraft->set_param('draft_uid', 'dr_different_uid_' . $uid);
$resSnapModDraft = $doubtCtrl->submitDoubt($reqSnapModDraft);
assertSlice3(
    $resSnapModDraft->get_status() === 409 &&
    ($resSnapModDraft->get_data()['conflict']['conflict_type'] ?? '') === 'payload_mismatch',
    'Canonical v2 submission snapshot rejects reused action_id with modified draft_uid (409 payload_mismatch)'
);

// Legacy v1 receipt compatibility check
$v1Payload = wp_json_encode([
    'student_id'              => $studentA,
    'course_id'               => $courseId,
    'lesson_id'               => $lessonId,
    'title'                   => 'Does M in I = I_cm + M d^2 include the mass of a massless connecting rod?',
    'content'                 => "Does M in I = I_cm + M d^2 include the mass of a massless connecting rod?\n\nContext: Testing atomic rollback when durable metadata storage fails.",
    'reference_type'          => 'formula_resource',
    'video_timestamp_seconds' => 28,
]);
$fullV2Payload = $wpdb->get_var($wpdb->prepare("SELECT payload_json FROM {$wpdb->prefix}cnm_doubt_action_receipts WHERE action_id = %s", $failActionId));
$wpdb->update("{$wpdb->prefix}cnm_doubt_action_receipts", ['payload_json' => $v1Payload], ['action_id' => $failActionId]);

$resV1Compat = $doubtCtrl->submitDoubt($reqFailSubmit);
assertSlice3(
    $resV1Compat->get_status() === 200 &&
    !empty($resV1Compat->get_data()['already_submitted']) &&
    (int) ($resV1Compat->get_data()['doubt_id'] ?? 0) === $recoveredDoubtId,
    'Legacy v1 receipt payload remains compatible with legitimate client retries without false 409 conflicts'
);
$wpdb->update("{$wpdb->prefix}cnm_doubt_action_receipts", ['payload_json' => $fullV2Payload], ['action_id' => $failActionId]);

// Verify immutability of submitted doubt context after later lesson formula edits
$editedFormulaChart = $initialFormulaChart;
$editedFormulaChart['formulas'][0]['name'] = 'Parallel-Axis Theorem (Edited Later By Faculty)';
$editedFormulaChart['formulas'][0]['expression'] = 'I_axis = I_cm + M_total * d_perp^2';
$courseRepo->saveLessonFormulaChart($lessonId, $editedFormulaChart);

$resDoubtsAfterEdit = $doubtCtrl->getDoubtsForLesson($reqReadDoubts);
$doubtsByIdAfterEdit = [];
foreach (($resDoubtsAfterEdit->get_data()['doubts'] ?? []) as $dRow) {
    $doubtsByIdAfterEdit[(int) $dRow['id']] = $dRow;
}
assertSlice3(
    ($doubtsByIdAfterEdit[$recoveredDoubtId]['source_title'] ?? '') === 'Parallel-Axis Theorem' &&
    ($doubtsByIdAfterEdit[$recoveredDoubtId]['source_context']['summary'] ?? '') === 'I = I_cm + M d^2' &&
    ($doubtsByIdAfterEdit[$recoveredDoubtId]['context_note'] ?? '') === 'Testing atomic rollback when durable metadata storage fails.' &&
    ($doubtsByIdAfterEdit[$recoveredDoubtId]['draft_uid'] ?? '') === $failDraftUid,
    'Submitted doubt preserves immutable student-confirmed source_title, source_context, context_note, and draft_uid after later lesson edits'
);
$courseRepo->saveLessonFormulaChart($lessonId, $initialFormulaChart);

// 9h. Concurrent draft save/delete/submission writes preserving whole-map integrity
$doubtRepo->saveDraft($studentB, $lessonId, [
    'draft_uid'      => 'dr_conc_keep_' . $uid,
    'reference_type' => 'video_moment',
    'source_id'      => 't_10',
    'title'          => 'Draft that must be kept across concurrent writes',
]);
$doubtRepo->saveDraft($studentB, $lessonId, [
    'draft_uid'      => 'dr_conc_del_' . $uid,
    'reference_type' => 'video_moment',
    'source_id'      => 't_20',
    'title'          => 'Draft that will be deleted concurrently',
]);

$concDraftScript = sys_get_temp_dir() . '/s3_conc_draft_' . $uid . '.php';
file_put_contents($concDraftScript, '<?php
require_once ' . var_export($wpLoadPath, true) . ';
$op    = $argv[1];
$stuId = (int) $argv[2];
$crsId = (int) $argv[3];
$lesId = (int) $argv[4];
$uid   = $argv[5];
$repo  = \CNM\Dashboard\App\Container::getInstance()->make(\CNM\Dashboard\Database\DoubtRepository::class);
if ($op === "save") {
    $repo->saveDraft($stuId, $lesId, [
        "draft_uid"      => "dr_conc_new_" . $uid,
        "reference_type" => "handbook_section",
        "source_id"      => "sec_perp",
        "source_title"   => "2. Perpendicular-Axis Theorem for Laminae",
        "title"          => "Concurrently saved draft",
    ]);
    echo "saved";
} elseif ($op === "delete") {
    $repo->deleteDraft($lesId, $stuId, "dr_conc_del_" . $uid);
    echo "deleted";
} elseif ($op === "save_extra") {
    $repo->saveDraft($stuId, $lesId, [
        "draft_uid"      => "dr_conc_extra_" . $uid,
        "reference_type" => "formula_resource",
        "source_id"      => "formula_0",
        "title"          => "Concurrently saved extra draft during submission",
    ]);
    echo "saved_extra";
} elseif ($op === "submit") {
    $repo->createDoubt([
        "action_id"      => "act_conc_sub_" . $uid,
        "draft_uid"      => "dr_conc_new_" . $uid,
        "student_id"     => $stuId,
        "course_id"      => $crsId,
        "lesson_id"      => $lesId,
        "reference_type" => "handbook_section",
        "source_id"      => "sec_perp",
        "source_title"   => "2. Perpendicular-Axis Theorem for Laminae",
        "title"          => "Concurrently saved draft",
        "content"        => "Concurrently saved draft",
    ]);
    echo "submitted";
}
');

// Pair 1: Concurrent save + delete
$pDr1 = proc_open(array_merge($phpBaseArgs, [$concDraftScript, 'save', (string) $studentB, (string) $courseId, (string) $lessonId, $uid]), $descSpec, $pipesDr1);
$pDr2 = proc_open(array_merge($phpBaseArgs, [$concDraftScript, 'delete', (string) $studentB, (string) $courseId, (string) $lessonId, $uid]), $descSpec, $pipesDr2);
$outDr1 = stream_get_contents($pipesDr1[1]); fclose($pipesDr1[0]); fclose($pipesDr1[1]); fclose($pipesDr1[2]); proc_close($pDr1);
$outDr2 = stream_get_contents($pipesDr2[1]); fclose($pipesDr2[0]); fclose($pipesDr2[1]); fclose($pipesDr2[2]); proc_close($pDr2);

// Pair 2: Concurrent save_extra + submit
$pDr3 = proc_open(array_merge($phpBaseArgs, [$concDraftScript, 'save_extra', (string) $studentB, (string) $courseId, (string) $lessonId, $uid]), $descSpec, $pipesDr3);
$pDr4 = proc_open(array_merge($phpBaseArgs, [$concDraftScript, 'submit', (string) $studentB, (string) $courseId, (string) $lessonId, $uid]), $descSpec, $pipesDr4);
$outDr3 = stream_get_contents($pipesDr3[1]); fclose($pipesDr3[0]); fclose($pipesDr3[1]); fclose($pipesDr3[2]); proc_close($pDr3);
$outDr4 = stream_get_contents($pipesDr4[1]); fclose($pipesDr4[0]); fclose($pipesDr4[1]); fclose($pipesDr4[2]); proc_close($pDr4);
@unlink($concDraftScript);

$stuBFinalDrafts = $doubtRepo->getDraftsForLesson($lessonId, $studentB);
$stuBDraftUids = array_column($stuBFinalDrafts, 'draft_uid');
sort($stuBDraftUids);
$expectedUids = ['dr_conc_extra_' . $uid, 'dr_conc_keep_' . $uid];
sort($expectedUids);
$concSubRec = $doubtRepo->getSubmittedDraftRecord($studentB, $lessonId, 'dr_conc_new_' . $uid);

assertSlice3(
    trim((string) $outDr1) === 'saved' &&
    trim((string) $outDr2) === 'deleted' &&
    trim((string) $outDr3) === 'saved_extra' &&
    trim((string) $outDr4) === 'submitted' &&
    $stuBDraftUids === $expectedUids &&
    (int) ($concSubRec['doubt_id'] ?? 0) > 0,
    'Concurrent draft save, delete, and submission operations serialize cleanly via advisory locking with zero lost updates'
);

// 9i. Reconciliation lesson-scoping (409 on lesson mismatch) & DB error redaction (500 instead of false not_found)
wp_set_current_user($studentA);
$reqRecWrongLesson = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/doubts/reconcile');
$reqRecWrongLesson->set_param('action_id', $submitActionId1);
$reqRecWrongLesson->set_param('draft_uid', $draftUid1);
$reqRecWrongLesson->set_param('lesson_id', $lessonId2);
$resRecWrongLesson = $doubtCtrl->reconcileDoubt($reqRecWrongLesson);
assertSlice3(
    $resRecWrongLesson->get_status() === 409 &&
    ($resRecWrongLesson->get_data()['error'] ?? '') === 'action_conflict',
    'Reconcile rejects action_id belonging to a different lesson with 409 Conflict (lesson_mismatch)'
);

$prevSuppressRec = $wpdb->suppress_errors(true);
$failRecQueryFilter = static function (string $query): string {
    if (stripos($query, 'cnm_doubt_action_receipts') !== false) {
        return "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Simulated DB read error on wp_cnm_doubt_action_receipts'";
    }
    return $query;
};
add_filter('query', $failRecQueryFilter);
$resRecDbError = $doubtCtrl->reconcileDoubt($reqRecPre);
$recErrBody = wp_json_encode($resRecDbError->get_data());
remove_filter('query', $failRecQueryFilter);
$wpdb->suppress_errors($prevSuppressRec);

assertSlice3(
    $resRecDbError->get_status() === 500 &&
    ($resRecDbError->get_data()['error'] ?? '') === 'server_error' &&
    !empty($resRecDbError->get_data()['correlation_id']) &&
    ($resRecDbError->get_data()['status'] ?? '') !== 'not_found' &&
    stripos($recErrBody, 'wp_cnm_') === false &&
    stripos($recErrBody, 'SQLSTATE') === false,
    'Reconcile returns redacted 500 server_error with correlation_id on DB failure and NEVER reports false not_found'
);

// -----------------------------------------------------------------------------
// 10. Cleanup Disposable Fixtures & Verify Protected Invariants
// -----------------------------------------------------------------------------
echo "\n--- 10. Cleanup & Post-Test Protected Database Invariants ---\n";
@unlink($visDir . '/' . $vis1Filename);
@unlink($visDir . '/' . $vis2Filename);
if (!empty($videoPath) && is_string($videoPath)) {
    @unlink($videoPath);
}

$wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['checkpoint_id' => $chkId]);
$wpdb->delete("{$wpdb->prefix}cnm_checkpoint_questions", ['checkpoint_id' => $chkId]);
$wpdb->delete("{$wpdb->prefix}cnm_checkpoints", ['id' => $chkId]);
$wpdb->delete("{$wpdb->prefix}cnm_lesson_bookmarks", ['course_id' => $courseId]);
$allDisposableDoubtIds = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}cnm_doubts WHERE course_id = %d", $courseId));
foreach ($allDisposableDoubtIds as $dId) {
    $wpdb->delete("{$wpdb->prefix}cnm_doubt_action_receipts", ['doubt_id' => (int) $dId]);
    $wpdb->delete("{$wpdb->prefix}cnm_doubt_replies", ['doubt_id' => (int) $dId]);
}
$wpdb->delete("{$wpdb->prefix}cnm_doubts", ['course_id' => $courseId]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $studentA]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $studentB]);
$wpdb->delete("{$wpdb->prefix}cnm_lecture_progress", ['lesson_id' => $lessonId]);
$wpdb->delete("{$wpdb->prefix}cnm_lecture_progress", ['lesson_id' => $lessonId2]);
$courseRepo->deleteCourse($courseId);

foreach ([$adminId, $tutorId, $studentA, $studentB, $unentStudent, $linkedParent, $unlinkedParent] as $uId) {
    $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => (int) $uId]);
    $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['parent_id' => (int) $uId]);
    $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['student_id' => (int) $uId]);
    $wpdb->delete("{$wpdb->prefix}cnm_universal_tool_states", ['student_id' => (int) $uId]);
    $wpdb->delete("{$wpdb->prefix}cnm_universal_tool_history", ['student_id' => (int) $uId]);
    wp_delete_user((int) $uId);
}

$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$postS96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$postRev336   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");

assertSlice3(wp_json_encode($preS96Score) === wp_json_encode($postS96Score), 'Post-check: Student 96 score row 167 is 100% byte-identical');
assertSlice3($preS96Tools === $postS96Tools, 'Post-check: Student 96 universal tool states count is unchanged (17)');
assertSlice3(wp_json_encode($preS95Row24) === wp_json_encode($postS95Row24), 'Post-check: Student 95 row 24 is 100% byte-identical');
assertSlice3($preRev336 === $postRev336, 'Post-check: Founder review rows 336 and 337 are intact');

echo "\n====================================================================\n";
echo "  SLICE 3 BACKEND SUMMARY: {$passed} passed, {$failed} failed\n";
echo "====================================================================\n";

exit($failed > 0 ? 1 : 0);
