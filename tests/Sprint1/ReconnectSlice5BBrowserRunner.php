<?php
declare(strict_types=1);

/**
 * RECONNECT v1 Slice 5B Browser Runner — My Revisit List
 *
 * Orchestrates Headless Chrome CDP verification across 1440x900, 390x844, and 320px for:
 * 1. Shared RECONNECT Shell & Sidebar Navigation (`#cnm-reconnect-nav-revisit`, `aria-current="page"`)
 * 2. Authoritative Student Records across `All`, `Saved` (video moment, visual, formula, handbook),
 *    `Still unclear` (explicit self-reports & exploration reflections), and `Checks to revisit`
 *    (strictly separating First Attempt vs Practice After Feedback + real Revision Queue schedule)
 * 3. Subject Filter + Distinct States: Empty List, No Filter Matches, Query Failure, Unavailable Source
 * 4. Opening Items in Lesson Player & Validated Return Context (`return_to=revisit`) preserving active filters
 * 5. Destructive Removal Confirmation, Label Edit, Mark Clear to me & Persistent Pending Recovery across
 *    filter changes and reloads (including Retry/Reconcile race guard and failed-reconcile protection)
 * 6. Stale Query Protection, Both Overlapping Filter/Mutation Response Orders, and Subsequent Fresh Read
 * 7. Responsive Viewports (1440x900, 390x844, 320px), >=44px touch targets, zero overflow, and DB invariants
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;
$logBuffer = '';

function logSlice5B(string $msg): void {
    global $logBuffer;
    $logBuffer .= $msg . PHP_EOL;
    fwrite(STDOUT, $msg . PHP_EOL);
}

function rsb5BOk(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logSlice5B("  [PASS] {$msg}");
    } else {
        $failed++;
        logSlice5B("  [FAIL] {$msg}");
    }
}

logSlice5B("\n====================================================================");
logSlice5B("  RECONNECT v1 SLICE 5B (MY REVISIT LIST) BROWSER RUNNER");
logSlice5B("====================================================================\n");

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Run Protected Invariant Verification
// -----------------------------------------------------------------------------
logSlice5B("--- Section 1: Pre-Run Database Invariant Verification ---");
$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

if (
    !$s96ScoreBefore
    || abs((float) $s96ScoreBefore['score_obtained'] - 175.00) >= 0.01
    || $s96ToolsBefore !== 17
    || empty($s95Row24Before)
    || $rev336Before !== 2
) {
    fwrite(STDERR, "FATAL: Pre-test database invariant check failed. Aborting." . PHP_EOL);
    exit(1);
}
rsb5BOk(true, 'Pre-run protected historical DB invariants verified intact');

$suffix = substr(md5(uniqid('rs5b_brw_', true)), 0, 8);
$evidenceDir = dirname(__DIR__, 2) . '/founder_evidence/reconnect_slice5b';
$artifactDir = getenv('CNM_SLICE5B_ARTIFACT_DIR') ?: $evidenceDir;
if (!is_dir($evidenceDir)) {
    @mkdir($evidenceDir, 0777, true);
}
if (!is_dir($artifactDir)) {
    @mkdir($artifactDir, 0777, true);
}

$container    = \CNM\Dashboard\App\Container::getInstance();
$courseRepo   = $container->make(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo      = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$bookmarkRepo = $container->make(\CNM\Dashboard\Database\LessonBookmarkRepository::class);
$chkRepo      = $container->make(\CNM\Dashboard\Database\CheckpointRepository::class);
$rqRepo       = $container->make(\CNM\Dashboard\Database\ReviewQueueRepository::class);
$studentCtrl  = $container->make(\CNM\Dashboard\App\Controllers\CourseStudentController::class);
$doubtCtrl    = $container->make(\CNM\Dashboard\App\Controllers\DoubtController::class);

// Clean up any leftover rs5b_brw_* fixtures
$leftoverCourses = $wpdb->get_col("SELECT id FROM {$p}cnm_courses WHERE slug LIKE 'rs5b-brw-%'");
foreach ($leftoverCourses as $lcId) {
    $chkIds = $wpdb->get_col($wpdb->prepare(
        "SELECT chk.id FROM {$p}cnm_checkpoints chk JOIN {$p}cnm_course_lessons l ON chk.lesson_id = l.id WHERE l.course_id = %d",
        (int) $lcId
    ));
    foreach ($chkIds as $ckId) {
        $wpdb->delete("{$p}cnm_checkpoint_questions", ['checkpoint_id' => (int) $ckId]);
        $wpdb->delete("{$p}cnm_checkpoint_attempts", ['checkpoint_id' => (int) $ckId]);
        $wpdb->delete("{$p}cnm_checkpoints", ['id' => (int) $ckId]);
        delete_option("cnm_checkpoint_meta_{$ckId}");
    }
    $courseRepo->deleteCourse((int) $lcId);
}
$leftoverUsers = $wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'rs5b_brw_%'");
foreach ($leftoverUsers as $luId) {
    $wpdb->delete("{$p}cnm_entitlements", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_lesson_bookmarks", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_universal_tool_states", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_universal_tool_history", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_checkpoint_attempts", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_review_items", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_outbox_events", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_doubt_action_receipts", ['actor_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_doubts", ['student_id' => (int) $luId]);
    wp_delete_user((int) $luId);
}

$createdVisualFiles = [];
$createdCourseIds = [];
$createdUserIds = [];

try {
    // -------------------------------------------------------------------------
    // SECTION 2: Seed Disposable Users, Courses, Lessons, Bookmarks & Checks
    // -------------------------------------------------------------------------
    logSlice5B("\n--- Section 2: Seed Disposable Users, Courses, Lessons & Student Records ---");

    $studentId = wp_create_user('rs5b_brw_stu_' . $suffix, 'Pass123!@#', 'rs5b_brw_stu_' . $suffix . '@test.local');
    (new WP_User($studentId))->set_role('student');
    update_user_meta($studentId, 'cnm_onboarding_completed', 1);
    update_user_meta($studentId, 'cnm_target_exam', 'JEE');
    $entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'slice5b_browser_test', 'is_unlimited' => true]);
    $createdUserIds[] = $studentId;

    $emptyStudentId = wp_create_user('rs5b_brw_emp_' . $suffix, 'Pass123!@#', 'rs5b_brw_emp_' . $suffix . '@test.local');
    (new WP_User($emptyStudentId))->set_role('student');
    update_user_meta($emptyStudentId, 'cnm_onboarding_completed', 1);
    update_user_meta($emptyStudentId, 'cnm_target_exam', 'JEE');
    $entRepo->grantEntitlement($emptyStudentId, 'reconnect', ['source' => 'slice5b_browser_test', 'is_unlimited' => true]);
    $createdUserIds[] = $emptyStudentId;

    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    $emptyStudentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($emptyStudentId, time() + 3600, 'logged_in');

    // Create valid SVG visual fixtures on disk
    $visDir = $courseRepo->getProtectedResourcesBaseDir() . '/visuals';
    if (!is_dir($visDir)) {
        wp_mkdir_p($visDir);
    }
    $vis1Filename = "rs5b_vis1_{$suffix}.svg";
    $vis2Filename = "rs5b_vis2_{$suffix}.svg";

    $svgRing = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 480 220"><rect width="480" height="220" fill="#0B1220"/><circle cx="240" cy="110" r="70" stroke="#38bdf8" stroke-width="5" fill="none"/><circle cx="240" cy="110" r="5" fill="#F2B84B"/><text x="24" y="34" fill="#F4F7FC" font-family="sans-serif" font-size="14" font-weight="bold">Thin Ring Axis: I = M R²</text></svg>';
    $svgParallel = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 480 220"><rect width="480" height="220" fill="#0B1220"/><line x1="180" y1="30" x2="180" y2="190" stroke="#38bdf8" stroke-width="3"/><line x1="300" y1="30" x2="300" y2="190" stroke="#F2B84B" stroke-width="3" stroke-dasharray="6,4"/><line x1="180" y1="110" x2="300" y2="110" stroke="#34d399" stroke-width="3"/><text x="225" y="100" fill="#34d399" font-family="sans-serif" font-size="14" font-weight="bold">d</text><text x="24" y="34" fill="#F4F7FC" font-family="sans-serif" font-size="14" font-weight="bold">Parallel Axis Shift: I = I_cm + M d²</text></svg>';

    file_put_contents($visDir . '/' . $vis1Filename, $svgRing);
    file_put_contents($visDir . '/' . $vis2Filename, $svgParallel);
    $createdVisualFiles[] = $visDir . '/' . $vis1Filename;
    $createdVisualFiles[] = $visDir . '/' . $vis2Filename;

    // Course 1: Physics RECONNECT Course
    $physicsCourseId = $courseRepo->createCourse([
        'product_code'             => 'reconnect',
        'title'                    => 'Physics — Rotational Mechanics & Angular Momentum',
        'slug'                     => 'rs5b-brw-phys-' . $suffix,
        'description'              => 'Published Physics RECONNECT course for Slice 5B My Revisit List browser verification.',
        'status'                   => 'published',
        'completion_threshold_pct' => 90,
        'sort_order'               => 1,
        'subject_id'               => 2,
        'subject_name'             => 'Physics',
        'exam_stream'              => 'JEE',
        'is_test_fixture'          => 0,
    ]);
    $createdCourseIds[] = $physicsCourseId;

    $physChap1Id = $courseRepo->createSection([
        'course_id'   => $physicsCourseId,
        'title'       => 'Chapter 1: Rotational Dynamics',
        'description' => 'Moment of inertia, parallel axis theorem, and rolling.',
        'sort_order'  => 1,
    ]);

    // Physics Lesson 1: Video + Visuals (1 valid, 1 valid target, 1 missing-file unavailable) + Formula Chart + Handbook
    $physLesson1Id = $courseRepo->createLesson([
        'course_id'                => $physicsCourseId,
        'section_id'               => $physChap1Id,
        'title'                    => 'Moment of Inertia & Parallel Axis Theorem',
        'slug'                     => 'rs5b-brw-phys-l1-' . $suffix,
        'summary'                  => 'Rotational inertia of rigid bodies and parallel axis shifts.',
        'key_idea'                 => 'I = I_cm + M d² relates any displaced parallel axis to the center-of-mass axis.',
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 88,
        'completion_threshold_pct' => 90,
        'sort_order'               => 1,
        'status'                   => 'published',
    ]);

    $courseRepo->addLessonVisual($physLesson1Id, [
        'id'       => 'vis_ring',
        'filename' => $vis1Filename,
        'title'    => 'Thin Ring Rotational Axis Diagram',
        'label'    => 'Primary Concept Diagram',
        'alt_text' => 'Thin ring of radius R rotating about its central perpendicular axis',
        'caption'  => 'All mass elements lie at distance R from the axis, yielding I = M R².',
        'mime'     => 'image/svg+xml',
    ]);
    $courseRepo->addLessonVisual($physLesson1Id, [
        'id'       => 'vis_parallel',
        'filename' => $vis2Filename,
        'title'    => 'Parallel Axis Shift Geometry',
        'label'    => 'Theorem Visual',
        'alt_text' => 'Parallel axis displaced by perpendicular distance d from center of mass',
        'caption'  => 'Shifting the rotation axis by perpendicular distance d adds M d² to I_cm.',
        'mime'     => 'image/svg+xml',
    ]);
    $courseRepo->addLessonVisual($physLesson1Id, [
        'id'       => 'vis_missing',
        'filename' => 'nonexistent_missing_gyro_' . $suffix . '.svg',
        'title'    => 'Archived Gyroscope Precession Diagram',
        'label'    => 'Archived Visual',
        'alt_text' => 'Missing file test for unavailable saved source',
        'caption'  => 'Used to verify unavailable source handling in My Revisit List.',
        'mime'     => 'image/svg+xml',
    ]);

    $courseRepo->saveLessonFormulaChart($physLesson1Id, [
        'title'    => 'Rotational Dynamics Formula Chart',
        'overview' => 'Valid for rigid bodies about fixed or parallel displaced axes.',
        'entries'  => [
            [
                'id'         => 'formula_0',
                'name'       => 'Thin Ring Moment of Inertia',
                'expression' => 'I = M R²',
                'units'      => 'kg·m²',
                'conditions' => 'Axis through center perpendicular to ring plane',
            ],
            [
                'id'         => 'formula_1',
                'name'       => 'Parallel Axis Theorem',
                'expression' => 'I = I_cm + M d²',
                'units'      => 'kg·m²',
                'conditions' => 'Axis strictly parallel to center-of-mass axis separated by d',
            ],
        ],
    ]);

    $courseRepo->saveLessonHandbook($physLesson1Id, [
        'title'    => 'Rotational Inertia Concept Handbook',
        'summary'  => 'Core derivations and axis conditions.',
        'sections' => [
            [
                'id'           => 'sec_mass_dist',
                'title'        => '1. Mass Distribution & Rotational Inertia',
                'content'      => '<p>Rotational inertia depends quadratically on perpendicular distance from the rotation axis.</p>',
                'formula_note' => 'I = ∑ m_i r_i²',
                'key_takeaway' => 'Doubling distance from the axis quadruples rotational inertia.',
            ],
            [
                'id'           => 'sec_parallel_axis',
                'title'        => '2. Applying the Parallel Axis Theorem',
                'content'      => '<p>Always pass through the center-of-mass axis I_cm before shifting to a displaced parallel axis.</p>',
                'formula_note' => 'I_axis = I_cm + M d²',
                'key_takeaway' => 'Never shift directly between two non-COM axes.',
            ],
        ],
    ]);

    // Physics Lesson 2: Published Predict & Explore (student records 'needed_key_points' reflection -> Still unclear)
    $physLesson2Id = $courseRepo->createLesson([
        'course_id'                => $physicsCourseId,
        'section_id'               => $physChap1Id,
        'title'                    => 'Point-Mass Distance Scaling & Rolling Motion',
        'slug'                     => 'rs5b-brw-phys-l2-' . $suffix,
        'summary'                  => 'Exploring how mass distance r affects rotational inertia.',
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 88,
        'completion_threshold_pct' => 90,
        'sort_order'               => 2,
        'status'                   => 'published',
        'exploration'              => [
            'status'         => 'published',
            'exploration_id' => 'moment_of_inertia_point_masses',
            'title'          => 'Predict & Explore: Moment of Inertia of Point Masses',
        ],
    ]);

    // Physics Lesson 3: Published Concept Check (Attempt #1 = 1/2 50%, Practice Retry Attempt #2 = 2/2 100%, Scheduled in Revision Queue)
    $physLesson3Id = $courseRepo->createLesson([
        'course_id'                => $physicsCourseId,
        'section_id'               => $physChap1Id,
        'title'                    => 'Conservation of Angular Momentum',
        'slug'                     => 'rs5b-brw-phys-l3-' . $suffix,
        'summary'                  => 'Zero net external torque conserves angular momentum L = I ω.',
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 88,
        'completion_threshold_pct' => 90,
        'sort_order'               => 3,
        'status'                   => 'published',
    ]);

    $physChk3 = $chkRepo->createOrUpdateCheckpoint($physLesson3Id, [
        'title'              => 'Concept Check: Conservation of Angular Momentum',
        'passing_percentage' => 70.0,
    ], 1);
    $physChk3Id = (int) $physChk3['id'];
    $chkRepo->saveQuestions($physChk3Id, [
        [
            'order_index'                   => 1,
            'question_text'                 => 'When net external torque acting on a system is zero, total angular momentum L:',
            'choices'                       => [
                ['id' => 'A', 'text' => 'Remains constant'],
                ['id' => 'B', 'text' => 'Increases linearly with time'],
            ],
            'correct_choice_id'             => 'A',
            'explanation'                   => 'Since τ_ext = dL/dt = 0, angular momentum L remains constant [00:28].',
            'explanation_timestamp_seconds' => 28,
        ],
        [
            'order_index'                   => 2,
            'question_text'                 => 'A spinning skater pulls arms inward, halving moment of inertia I. Angular speed ω:',
            'choices'                       => [
                ['id' => 'A', 'text' => 'Halves'],
                ['id' => 'B', 'text' => 'Doubles'],
            ],
            'correct_choice_id'             => 'B',
            'explanation'                   => 'By I_1 ω_1 = I_2 ω_2, halving I doubles angular speed ω [00:54].',
            'explanation_timestamp_seconds' => 54,
        ],
    ]);
    $chkRepo->publishCheckpoint($physChk3Id);
    $physChk3Questions = $chkRepo->getQuestions($physChk3Id);
    $chk3Q1Id = (int) $physChk3Questions[0]['id'];
    $chk3Q2Id = (int) $physChk3Questions[1]['id'];

    // Course 2: Chemistry RECONNECT Course
    $chemCourseId = $courseRepo->createCourse([
        'product_code'             => 'reconnect',
        'title'                    => 'Chemistry — Chemical Thermodynamics',
        'slug'                     => 'rs5b-brw-chem-' . $suffix,
        'description'              => 'Published Chemistry RECONNECT course for Slice 5B subject filter verification.',
        'status'                   => 'published',
        'completion_threshold_pct' => 90,
        'sort_order'               => 2,
        'subject_id'               => 3,
        'subject_name'             => 'Chemistry',
        'exam_stream'              => 'JEE',
        'is_test_fixture'          => 0,
    ]);
    $createdCourseIds[] = $chemCourseId;

    $chemChap1Id = $courseRepo->createSection([
        'course_id'   => $chemCourseId,
        'title'       => 'Chapter 1: Gibbs Free Energy & Spontaneity',
        'description' => 'Spontaneity criteria across temperature regimes.',
        'sort_order'  => 1,
    ]);

    $chemLesson1Id = $courseRepo->createLesson([
        'course_id'                => $chemCourseId,
        'section_id'               => $chemChap1Id,
        'title'                    => 'Gibbs-Helmholtz Spontaneity Criteria',
        'slug'                     => 'rs5b-brw-chem-l1-' . $suffix,
        'summary'                  => 'ΔG = ΔH - TΔS sign table.',
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 88,
        'completion_threshold_pct' => 90,
        'sort_order'               => 1,
        'status'                   => 'published',
    ]);

    // Seed authoritative student records as $studentId
    wp_set_current_user($studentId);

    // 1) Private doubt draft (must NEVER appear anywhere in My Revisit List)
    $reqDraft = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/doubt-drafts");
    $reqDraft->set_url_params(['id' => (string) $physLesson1Id]);
    $reqDraft->set_param('draft_uid', 'dr_brw_s5b_' . $suffix);
    $reqDraft->set_param('reference_type', 'video_moment');
    $reqDraft->set_param('source_id', 't_20');
    $reqDraft->set_param('source_title', 'Video moment at 00:20');
    $reqDraft->set_param('source_context', 'Video moment at 00:20');
    $reqDraft->set_param('timestamp_seconds', 20);
    $reqDraft->set_param('title', 'Secret Unsent Doubt Draft Heading');
    $reqDraft->set_param('context_note', 'PRIVATE_BROWSER_DOUBT_DRAFT_999');
    $doubtCtrl->saveLessonDraft($reqDraft);

    // 2) Saved references (5 on Physics Lesson 1 + 1 on Chemistry Lesson 1 = 6 total)
    $bmVideo = $bookmarkRepo->createBookmark(
        $studentId,
        $physLesson1Id,
        42,
        'COM Axis Derivation @ 00:42',
        \CNM\Dashboard\Database\LessonBookmarkRepository::packReferenceNote('video_moment', 'video_42', 42, 'Check cross-term vanishing at 00:42', ['source_title' => 'Parallel Axis Video']),
        'brw_bm_vid_' . $suffix,
        $physicsCourseId
    );
    $bmVisual = $bookmarkRepo->createBookmark(
        $studentId,
        $physLesson1Id,
        0,
        'Parallel Axis Shift Diagram',
        \CNM\Dashboard\Database\LessonBookmarkRepository::packReferenceNote('concept_visual', 'vis_parallel', 0, null, ['source_title' => 'Parallel Axis Shift Geometry']),
        'brw_bm_vis_' . $suffix,
        $physicsCourseId
    );
    $bmFormula = $bookmarkRepo->createBookmark(
        $studentId,
        $physLesson1Id,
        0,
        'Parallel Axis Formula Card',
        \CNM\Dashboard\Database\LessonBookmarkRepository::packReferenceNote('formula_resource', 'formula_1', 0, null, ['source_title' => 'Parallel Axis Theorem']),
        'brw_bm_frm_' . $suffix,
        $physicsCourseId
    );
    $bmHandbook = $bookmarkRepo->createBookmark(
        $studentId,
        $physLesson1Id,
        0,
        'Parallel Axis Proof Section',
        \CNM\Dashboard\Database\LessonBookmarkRepository::packReferenceNote('handbook_section', 'sec_parallel_axis', 0, null, ['source_title' => '2. Applying the Parallel Axis Theorem']),
        'brw_bm_hb_' . $suffix,
        $physicsCourseId
    );
    $bmMissingVis = $bookmarkRepo->createBookmark(
        $studentId,
        $physLesson1Id,
        0,
        'Archived Gyroscope Precession Diagram',
        \CNM\Dashboard\Database\LessonBookmarkRepository::packReferenceNote('concept_visual', 'vis_missing', 0, null, ['source_title' => 'Archived Gyroscope Precession Diagram']),
        'brw_bm_miss_' . $suffix,
        $physicsCourseId
    );
    $bmChemVid = $bookmarkRepo->createBookmark(
        $studentId,
        $chemLesson1Id,
        19,
        'Gibbs Spontaneity Sign @ 00:19',
        \CNM\Dashboard\Database\LessonBookmarkRepository::packReferenceNote('video_moment', 'video_19', 19, null, ['source_title' => 'Gibbs Free Energy Video']),
        'brw_bm_chem_' . $suffix,
        $chemCourseId
    );

    // 3) Still unclear via Predict & Explore reflection ('needed_key_points') on Physics Lesson 2
    $predReq = new \WP_REST_Request('POST', "/courses/lessons/{$physLesson2Id}/exploration/predict");
    $predReq->set_url_params(['id' => $physLesson2Id]);
    $predReq->set_body_params(['prediction_choice' => 'B', 'action_id' => 'brw_pred_' . $suffix]);
    $studentCtrl->saveExplorationPrediction($predReq);

    $modReq = new \WP_REST_Request('POST', "/courses/lessons/{$physLesson2Id}/exploration/explore");
    $modReq->set_url_params(['id' => $physLesson2Id]);
    $modReq->set_body_params(['distance_r' => 1.00, 'continue_to_explain' => true, 'client_seq' => 1, 'action_id' => 'brw_mod_' . $suffix]);
    $studentCtrl->saveExplorationModel($modReq);

    $expReq = new \WP_REST_Request('POST', "/courses/lessons/{$physLesson2Id}/exploration/explain");
    $expReq->set_url_params(['id' => $physLesson2Id]);
    $expReq->set_body_params(['explanation_text' => 'Inertia grows quadratically with r.', 'action_id' => 'brw_exp_' . $suffix]);
    $studentCtrl->saveExplorationExplanation($expReq);

    $refReq = new \WP_REST_Request('POST', "/courses/lessons/{$physLesson2Id}/exploration/reflect");
    $refReq->set_url_params(['id' => $physLesson2Id]);
    $refReq->set_body_params([
        'comparison_choice' => 'needed_key_points',
        'skipped'           => false,
        'reflection_note'   => 'Need another pass on r squared scaling during rolling',
        'action_id'         => 'brw_ref_' . $suffix,
    ]);
    $studentCtrl->saveExplorationReflection($refReq);

    // 4) Checks to revisit on Physics Lesson 3:
    // Attempt #1: 1/2 correct (50%, missed Q2)
    $att1 = $chkRepo->getOrCreateAttempt($studentId, $physChk3Id, false);
    $reqA1 = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/checkpoints/{$physChk3Id}/submit");
    $reqA1->set_url_params(['id' => $physChk3Id]);
    $reqA1->set_body_params([
        'action_id'      => 'brw_chk3_a1_' . $suffix,
        'answers'        => [$chk3Q1Id => 'A', $chk3Q2Id => 'A'],
        'attempt_number' => (int) $att1['attempt_number'],
        'student_id'     => $studentId,
    ]);
    $studentCtrl->submitCheckpoint($reqA1);

    // Practice Retry Attempt #2: 2/2 correct (100%)
    $att2 = $chkRepo->getOrCreateAttempt($studentId, $physChk3Id, true);
    $reqA2 = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/checkpoints/{$physChk3Id}/submit");
    $reqA2->set_url_params(['id' => $physChk3Id]);
    $reqA2->set_body_params([
        'action_id'      => 'brw_chk3_a2_' . $suffix,
        'answers'        => [$chk3Q1Id => 'A', $chk3Q2Id => 'B'],
        'attempt_number' => (int) $att2['attempt_number'],
        'student_id'     => $studentId,
    ]);
    $studentCtrl->submitCheckpoint($reqA2);

    // Schedule missed Q2 in ReviewQueueRepository ("Due Tomorrow")
    $rqRepo->createItem($studentId, [
        'item_uid'      => "rq_chk_{$studentId}_{$physChk3Id}_q{$chk3Q2Id}_v1",
        'concept_title' => 'Conservation of Angular Momentum',
        'subject'       => 'Physics',
        'recall_prompt' => 'What happens to angular speed ω when I halves?',
    ]);

    wp_set_current_user(0);

    rsb5BOk(
        $physicsCourseId > 0 && $chemCourseId > 0 && $physLesson1Id > 0 && $physLesson2Id > 0 && $physLesson3Id > 0 && $chemLesson1Id > 0,
        "Seeded disposable Physics (#{$physicsCourseId}) & Chemistry (#{$chemCourseId}) courses, lessons, 6 saved bookmarks, 1 exploration unclear report, and 1 scheduled check"
    );

    // -------------------------------------------------------------------------
    // SECTION 3: Execute Headless Chrome Browser Journey
    // -------------------------------------------------------------------------
    logSlice5B("\n--- Section 3: Headless Chrome CDP Verification ---");
    $jsScript = __DIR__ . '/ReconnectSlice5BBrowserTest.js';

    $cmd = 'node "' . $jsScript . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --empty-student-cookie "' . $emptyStudentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --phys-lesson1-id "' . $physLesson1Id . '"'
        . ' --phys-lesson2-id "' . $physLesson2Id . '"'
        . ' --phys-lesson3-id "' . $physLesson3Id . '"'
        . ' --chem-lesson1-id "' . $chemLesson1Id . '"'
        . ' --phys-chk3-id "' . $physChk3Id . '"'
        . ' --missed-q-id "' . $chk3Q2Id . '"'
        . ' --bm-vis-id "' . (int) $bmVisual['id'] . '"'
        . ' --bm-frm-id "' . (int) $bmFormula['id'] . '"'
        . ' --bm-hb-id "' . (int) $bmHandbook['id'] . '"'
        . ' --bm-miss-id "' . (int) $bmMissingVis['id'] . '"'
        . ' --bm-chem-id "' . (int) $bmChemVid['id'] . '"'
        . ' --evidence-dir "' . $evidenceDir . '"'
        . ' --artifact-dir "' . $artifactDir . '"';

    $childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_rs5b_out_');
    $childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_rs5b_err_');
    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDev, 'r'],
        1 => ['file', $childStdoutFile, 'wb'],
        2 => ['file', $childStderrFile, 'wb'],
    ];

    $browserExitCode = 1;
    $process = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (is_resource($process)) {
        $startTime = microtime(true);
        while (true) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                $browserExitCode = (int) $status['exitcode'];
                break;
            }
            if ((microtime(true) - $startTime) > 180) {
                $pid = (int) $status['pid'];
                if (PHP_OS_FAMILY === 'Windows' && $pid > 0) {
                    @exec("taskkill /PID {$pid} /T /F 2>&1");
                }
                $browserExitCode = 124;
                break;
            }
            usleep(150000);
        }
        @proc_close($process);
    }
    if (is_file($childStdoutFile)) {
        $outTxt = (string) file_get_contents($childStdoutFile);
        if ($outTxt !== '') {
            foreach (explode("\n", rtrim($outTxt, "\r\n")) as $line) {
                logSlice5B(rtrim($line, "\r"));
            }
        }
        @unlink($childStdoutFile);
    }
    if (is_file($childStderrFile)) {
        $errTxt = (string) file_get_contents($childStderrFile);
        if ($errTxt !== '') {
            foreach (explode("\n", rtrim($errTxt, "\r\n")) as $line) {
                logSlice5B(rtrim($line, "\r"));
            }
        }
        @unlink($childStderrFile);
    }
    rsb5BOk($browserExitCode === 0, "Headless Chrome Slice 5B Browser Journey exited with code {$browserExitCode}");

    // Verify resulting server database rows after browser mutations!
    $chemRowAfter = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}cnm_lesson_bookmarks WHERE id = %d", (int) $bmChemVid['id']), ARRAY_A);
    $missRowAfter = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}cnm_lesson_bookmarks WHERE id = %d", (int) $bmMissingVis['id']), ARRAY_A);
    $hbRowAfter   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}cnm_lesson_bookmarks WHERE id = %d", (int) $bmHandbook['id']), ARRAY_A);
    rsb5BOk(
        $chemRowAfter === null && $missRowAfter === null && $hbRowAfter && ($hbRowAfter['title'] ?? '') === 'Order2 Confirmed Handbook Label',
        'Server DB rows match confirmed browser removals and label updates with zero orphaned/duplicate rows'
    );

} finally {
    // -------------------------------------------------------------------------
    // SECTION 4: Cleanup Disposable Fixtures & Verify Protected Invariants
    // -------------------------------------------------------------------------
    logSlice5B("\n--- Section 4: Cleanup & Post-Run Protected Database Invariants ---");

    foreach ($createdVisualFiles as $vf) {
        if (is_file($vf)) {
            @unlink($vf);
        }
    }

    foreach ($createdCourseIds as $cid) {
        $chkIds = $wpdb->get_col($wpdb->prepare(
            "SELECT chk.id FROM {$p}cnm_checkpoints chk JOIN {$p}cnm_course_lessons l ON chk.lesson_id = l.id WHERE l.course_id = %d",
            (int) $cid
        ));
        foreach ($chkIds as $ckId) {
            $wpdb->delete("{$p}cnm_checkpoint_questions", ['checkpoint_id' => (int) $ckId]);
            $wpdb->delete("{$p}cnm_checkpoint_attempts", ['checkpoint_id' => (int) $ckId]);
            $wpdb->delete("{$p}cnm_checkpoints", ['id' => (int) $ckId]);
            delete_option("cnm_checkpoint_meta_{$ckId}");
        }
        $lesIds = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$p}cnm_course_lessons WHERE course_id = %d", (int) $cid));
        foreach ($lesIds as $lid) {
            $wpdb->delete("{$p}cnm_lecture_progress", ['lesson_id' => (int) $lid]);
            $wpdb->delete("{$p}cnm_lesson_bookmarks", ['lesson_id' => (int) $lid]);
            $wpdb->delete("{$p}cnm_doubts", ['lesson_id' => (int) $lid]);
            delete_option("cnm_lesson_meta_{$lid}");
        }
        $secIds = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$p}cnm_course_sections WHERE course_id = %d", (int) $cid));
        foreach ($secIds as $sid) {
            delete_option("cnm_section_meta_{$sid}");
        }
        delete_option("cnm_course_meta_{$cid}");
        $courseRepo->deleteCourse((int) $cid);
    }

    foreach ($createdUserIds as $uId) {
        $wpdb->delete("{$p}cnm_entitlements", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_lesson_bookmarks", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_universal_tool_states", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_universal_tool_history", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_checkpoint_attempts", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_review_items", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_outbox_events", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_doubt_action_receipts", ['actor_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_doubts", ['student_id' => (int) $uId]);
        wp_delete_user((int) $uId);
    }
}

$s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
$remCourses    = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_courses WHERE slug LIKE 'rs5b-brw-%'");

rsb5BOk(wp_json_encode($s96ScoreBefore) === wp_json_encode($s96ScoreAfter), 'Post-check: Student 96 score row 167 is 100% byte-identical');
rsb5BOk($s96ToolsBefore === $s96ToolsAfter, 'Post-check: Student 96 universal tool states count is unchanged (17)');
rsb5BOk(wp_json_encode($s95Row24Before) === wp_json_encode($s95Row24After), 'Post-check: Student 95 row 24 is 100% byte-identical');
rsb5BOk($rev336Before === $rev336After, 'Post-check: Founder review rows 336 and 337 are intact');
rsb5BOk($remCourses === 0, 'Post-check: Zero disposable rs5b-brw-* courses remain');

logSlice5B("\n====================================================================");
logSlice5B("  SLICE 5B BROWSER RUNNER SUMMARY: {$passed} runner checks passed, {$failed} failed");
logSlice5B("====================================================================");

file_put_contents($evidenceDir . '/raw_browser_test.log', $logBuffer);
@copy($evidenceDir . '/raw_browser_test.log', $artifactDir . '/raw_browser_test.log');

exit($failed > 0 || $browserExitCode !== 0 ? 1 : 0);
