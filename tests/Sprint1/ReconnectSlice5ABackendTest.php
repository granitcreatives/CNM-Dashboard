<?php
declare(strict_types=1);

/**
 * CNM RECONNECT v1 — Slice 5A (Concept Library Only) Backend Verification Suite
 *
 * Covers all Slice 5A requirements and repair items:
 * 1. Pre-Test & Post-Test Protected Academic Database Invariants:
 *    - Student 96 score 167 = 175.00
 *    - Student 96 UTS count = 17
 *    - Student 95 row 24 intact
 *    - Founder review rows 336 & 337 intact
 * 2. Entitlement, Publication, Product Boundaries & Web/REST Consistency:
 *    - Unauthenticated caller -> 401 on REST and Web
 *    - Cross-student caller -> 403 on REST and Web
 *    - Unentitled student -> 403 on REST and Web
 *    - REINFORCE-only student with a published REINFORCE course -> 403 on BOTH Web and REST Concept Library
 *    - Draft courses, draft lessons, non-RECONNECT courses, and test-fixture courses (is_test_fixture=1) excluded
 * 3. Production Hardening (No Production Fault-Injection or Fixture-Inclusion Hooks):
 *    - CourseStudentController::extractParams() precedence preserved for non-Library endpoints
 *    - GET /courses/library extractLibraryQueryParams() ignores leftover JSON body parameters
 *    - Passing include_fixtures=1, simulate_query_error=1, or test_force_failure=1 to production endpoints is ignored
 * 4. Search & Filter by Subject, Chapter, and Resource Type:
 *    - Published Concept Visuals (visual), Formula Charts (formula_chart), and Handbook Sections (handbook) returned
 *    - Subject filter, subject-scoped Chapter filter, Resource Type filter, and Search query (q) filter accurately
 *    - Type counts (all, visual, formula_chart, handbook) and subject/chapter facet counts match published resources
 * 5. Unavailable Resources vs No Matches vs Query Failures:
 *    - Registered visual with missing SVG file on disk reported honestly in unavailable_resources (not silently hidden or crashing)
 *    - Registered handbook with missing PDF and no sections reported in unavailable_resources
 *    - Test-harness DB query failure returns 500 with state = query_failure on REST and renders data-library-status="query_failure" on Web
 * 6. Exact Resource Deep-Linking & Return Context Restoration:
 *    - Each resource item provides exact open_tab, open_param_key, open_param_val, and open_url with return_to=library
 *    - CourseStudentController::resolveValidatedLessonReturnContext() accepts return_to=library and preserves q, subject, chapter, type, and item
 *    - Deferred revisit destination still falls back honestly to chapter_map while My Revisit List remains outside Slice 5A
 * 7. Canonical Bookmarks Integration, Displayed-Resource Lookup, Exact Canonical Matching & Unknown Lookup State:
 *    - LessonBookmarkRepository::getBookmarksForResources() resolves displayed resources even when >205 other bookmarks exist for the student (no 200-row cap)
 *    - Individual formula entry bookmark (formula_0) does NOT falsely mark the whole Formula Chart card (formula_chart) as Saved
 *    - Saving a visual, formula chart, or handbook section via POST /courses/lessons/{id}/bookmarks reflects is_saved=true, bookmark_status='saved', & bookmark_id in Concept Library
 *    - Idempotent replay with identical action_id returns 200 already_saved=true without creating duplicate bookmark rows
 *    - Conflicting payload with same action_id returns 409 action_conflict
 *    - Bookmark lookup DB failure sets bookmarks_status='unknown', bookmark_status='unknown', and is_saved=null (never falsely reporting Unsaved)
 *    - Deleting bookmark via DELETE /courses/lessons/{id}/bookmarks/{bookmarkId} reflects is_saved=false and bookmark_status='unsaved'
 */

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\Database\LessonBookmarkRepository;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertSlice5A(bool $condition, string $label): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

/**
 * Helper to invoke showConceptLibraryWeb() and capture either rendered HTML or wp_die status/message.
 */
function invokeShowConceptLibraryWeb(\CNM\Dashboard\App\Controllers\CourseStudentController $ctrl, array $getParams = []): array {
    $oldGet = $_GET;
    $_GET = $getParams;
    $status = 200;
    $dieMessage = '';
    $dieHandler = function ($message, $title = '', $args = []) use (&$status, &$dieMessage) {
        $status = (int) ($args['response'] ?? 500);
        $dieMessage = is_string($message) ? $message : '';
        throw new \RuntimeException('WP_DIE_INTERCEPTED');
    };
    $filterHook = function () use ($dieHandler) {
        return $dieHandler;
    };
    add_filter('wp_die_handler', $filterHook, 9999);
    ob_start();
    try {
        $ctrl->showConceptLibraryWeb($getParams);
        $html = (string) ob_get_clean();
    } catch (\RuntimeException $e) {
        $html = (string) ob_get_clean();
    } finally {
        remove_filter('wp_die_handler', $filterHook, 9999);
        $_GET = $oldGet;
    }
    return [
        'status'  => $status,
        'message' => $dieMessage,
        'html'    => $html,
    ];
}

echo "\n====================================================================\n";
echo "  CNM RECONNECT v1 — SLICE 5A (CONCEPT LIBRARY) BACKEND TEST SUITE\n";
echo "====================================================================\n";

// -----------------------------------------------------------------------------
// 1. Pre-Test Protected Database Invariants
// -----------------------------------------------------------------------------
echo "\n--- 1. Pre-Test Protected Database Invariants ---\n";
$preS96Score = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$preS96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$preS95Row24 = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$preRev336   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

assertSlice5A(!empty($preS96Score) && (float) $preS96Score['score_obtained'] === 175.00, 'Pre-check: Student 96 score row 167 is 175.00');
assertSlice5A($preS96Tools === 17, 'Pre-check: Student 96 universal tool states count is 17');
assertSlice5A(!empty($preS95Row24) && $preS95Row24['updated_at'] === '2026-10-24 01:36:31', 'Pre-check: Student 95 row 24 timestamp is 2026-10-24 01:36:31');
assertSlice5A($preRev336 === 2, 'Pre-check: Founder review rows 336 and 337 exist in wp_cnm_review_history');

// -----------------------------------------------------------------------------
// 2. Setup Disposable Users, Courses, Lessons & Supplements
// -----------------------------------------------------------------------------
echo "\n--- 2. Setup Disposable Users, Courses, Lessons & Supplements ---\n";
$container    = \CNM\Dashboard\App\Container::getInstance();
$courseRepo   = $container->make(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo      = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$bookmarkRepo = $container->make(\CNM\Dashboard\Database\LessonBookmarkRepository::class);
$studentCtrl  = $container->make(\CNM\Dashboard\App\Controllers\CourseStudentController::class);

$uid = substr(md5(uniqid('s5a_', true)), 0, 8);

// Cleanup any stale s5a_* courses / users
$leftoverCourses = $wpdb->get_col("SELECT id FROM {$p}cnm_courses WHERE slug LIKE 's5a-course-%'");
foreach ($leftoverCourses as $lcId) {
    $courseRepo->deleteCourse((int) $lcId);
}
$leftoverUsers = $wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 's5a_%'");
foreach ($leftoverUsers as $luId) {
    $wpdb->delete("{$p}cnm_lesson_bookmarks", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_entitlements", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_parent_student_mappings", ['parent_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_parent_student_mappings", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_universal_tool_states", ['student_id' => (int) $luId]);
    wp_delete_user((int) $luId);
}

$studentId = (int) wp_insert_user([
    'user_login' => "s5a_student_{$uid}",
    'user_pass'  => 'Password123!',
    'user_email' => "s5a_student_{$uid}@example.test",
    'role'       => 'student',
]);
$peerId = (int) wp_insert_user([
    'user_login' => "s5a_peer_{$uid}",
    'user_pass'  => 'Password123!',
    'user_email' => "s5a_peer_{$uid}@example.test",
    'role'       => 'student',
]);
$unentitledId = (int) wp_insert_user([
    'user_login' => "s5a_unent_{$uid}",
    'user_pass'  => 'Password123!',
    'user_email' => "s5a_unent_{$uid}@example.test",
    'role'       => 'student',
]);
$reinforceOnlyId = (int) wp_insert_user([
    'user_login' => "s5a_reinf_{$uid}",
    'user_pass'  => 'Password123!',
    'user_email' => "s5a_reinf_{$uid}@example.test",
    'role'       => 'student',
]);

$entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 's5a_backend_test', 'is_unlimited' => true]);
$entRepo->grantEntitlement($peerId, 'reconnect', ['source' => 's5a_backend_test', 'is_unlimited' => true]);
$entRepo->grantEntitlement($reinforceOnlyId, 'reinforce', ['source' => 's5a_backend_test', 'is_unlimited' => true]);

// Course 1: Published Physics RECONNECT Course (subject_id = 2, is_test_fixture = 0)
$physicsCourseId = $courseRepo->createCourse([
    'product_code'             => 'reconnect',
    'title'                    => 'Physics — Rotational Mechanics & Gravitation',
    'slug'                     => "s5a-course-phys-{$uid}",
    'description'              => 'Published Physics RECONNECT course for Concept Library verification.',
    'status'                   => 'published',
    'completion_threshold_pct' => 90,
    'sort_order'               => 1,
    'subject_id'               => 2,
    'exam_stream'              => 'JEE',
    'is_test_fixture'          => 0,
]);

$physChap1Id = $courseRepo->createSection([
    'course_id'   => $physicsCourseId,
    'title'       => 'Chapter 1: Rotational Dynamics',
    'description' => 'Moment of inertia and torque.',
    'sort_order'  => 1,
]);

$physChap2Id = $courseRepo->createSection([
    'course_id'   => $physicsCourseId,
    'title'       => 'Chapter 2: Gravitation & Orbits',
    'description' => 'Gravitational potential and orbital velocity.',
    'sort_order'  => 2,
]);

$visDir = $courseRepo->getProtectedResourcesBaseDir() . '/visuals';
if (!file_exists($visDir)) {
    wp_mkdir_p($visDir);
}
$vis1Filename = "s5a_vis1_{$uid}.svg";
$vis2Filename = "s5a_vis2_{$uid}.svg";
$vis3Filename = "s5a_vis3_{$uid}.svg";
$validSvgContent = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 200"><rect width="400" height="200" fill="#0B1220"/><circle cx="200" cy="100" r="60" stroke="#F2B84B" stroke-width="4" fill="none"/></svg>';
file_put_contents($visDir . '/' . $vis1Filename, $validSvgContent);
file_put_contents($visDir . '/' . $vis2Filename, $validSvgContent);
file_put_contents($visDir . '/' . $vis3Filename, $validSvgContent);

// Lesson 1 (Published, Physics Ch 1): 2 Valid Visuals + 1 Broken Visual + Formula Chart + 2 Handbook Sections
$physLesson1Id = $courseRepo->createLesson([
    'course_id'                => $physicsCourseId,
    'section_id'               => $physChap1Id,
    'title'                    => 'Moment of Inertia & Parallel Axis Theorem',
    'slug'                     => "s5a-phys-l1-{$uid}",
    'summary'                  => 'Rotational inertia of rigid bodies and axis shifts.',
    'key_idea'                 => 'I = I_cm + M d² relates any parallel axis to the center-of-mass axis.',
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
    'alt_text' => 'Diagram of a thin ring of radius R rotating about its central perpendicular axis',
    'caption'  => 'All mass elements lie at distance R from the axis, yielding I = M R².',
    'mime'     => 'image/svg+xml',
]);
$courseRepo->addLessonVisual($physLesson1Id, [
    'id'       => 'vis_parallel',
    'filename' => $vis2Filename,
    'title'    => 'Parallel Axis Shift Geometry',
    'label'    => 'Theorem Visual',
    'alt_text' => 'Parallel axis displaced by distance d from center of mass',
    'caption'  => 'Shifting the axis by distance d adds M d² to I_cm.',
    'mime'     => 'image/svg+xml',
]);
$courseRepo->addLessonVisual($physLesson1Id, [
    'id'       => 'vis_broken',
    'filename' => 'missing_nonexistent_diagram.svg',
    'title'    => 'Broken Missing Gyroscope Diagram',
    'label'    => 'Broken Diagram',
    'alt_text' => 'Missing file test',
    'caption'  => 'Should appear in unavailable_resources.',
    'mime'     => 'image/svg+xml',
]);

$courseRepo->saveLessonFormulaChart($physLesson1Id, [
    'title'    => 'Rotational Inertia & Torque Formula Chart',
    'overview' => 'Valid for rigid bodies with fixed axis of rotation in an inertial frame.',
    'entries'  => [
        [
            'id'         => 'formula_0',
            'name'       => 'Thin Ring Moment of Inertia',
            'expression' => 'I = M R²',
            'units'      => 'kg·m²',
            'conditions' => 'Axis through center perpendicular to ring plane',
            'symbols'    => [
                ['symbol' => 'I', 'meaning' => 'Moment of inertia', 'unit' => 'kg·m²'],
                ['symbol' => 'M', 'meaning' => 'Total mass', 'unit' => 'kg'],
                ['symbol' => 'R', 'meaning' => 'Ring radius', 'unit' => 'm'],
            ],
        ],
        [
            'id'         => 'formula_1',
            'name'       => 'Parallel Axis Theorem',
            'expression' => 'I = I_cm + M d²',
            'units'      => 'kg·m²',
            'conditions' => 'Any axis parallel to center-of-mass axis separated by d',
            'symbols'    => [
                ['symbol' => 'I_cm', 'meaning' => 'Center of mass inertia', 'unit' => 'kg·m²'],
                ['symbol' => 'd', 'meaning' => 'Perpendicular separation between axes', 'unit' => 'm'],
            ],
        ],
    ],
]);

$courseRepo->saveLessonHandbook($physLesson1Id, [
    'title'    => 'Rotational Dynamics Concept Handbook',
    'summary'  => 'Core physical derivations and sign conventions for rotational inertia.',
    'sections' => [
        [
            'id'           => 'sec_mass_dist',
            'title'        => '1. Mass Distribution & Rotational Inertia',
            'content'      => 'Unlike linear mass, rotational inertia depends quadratically on how far mass is distributed from the rotation axis.',
            'formula_note' => 'I = ∑ m_i r_i²',
            'key_takeaway' => 'Moving mass twice as far from the axis quadruples its contribution to moment of inertia.',
        ],
        [
            'id'           => 'sec_parallel_axis',
            'title'        => '2. Applying the Parallel Axis Theorem',
            'content'      => 'Always start from the center-of-mass moment of inertia I_cm before shifting to a displaced parallel axis.',
            'formula_note' => 'I_axis = I_cm + M d²',
            'key_takeaway' => 'Never shift directly between two non-centroidal axes without passing through I_cm.',
        ],
    ],
]);

// Lesson 2 (Published, Physics Ch 2): 1 Valid Visual + 1 Broken Handbook
$physLesson2Id = $courseRepo->createLesson([
    'course_id'                => $physicsCourseId,
    'section_id'               => $physChap2Id,
    'title'                    => 'Orbital Velocity & Escape Energy',
    'slug'                     => "s5a-phys-l2-{$uid}",
    'summary'                  => 'Bound circular orbits and escape speed from planetary surfaces.',
    'key_idea'                 => 'Escape speed is sqrt(2) times circular orbital speed at the same radius.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'duration_seconds'         => 88,
    'completion_threshold_pct' => 90,
    'sort_order'               => 1,
    'status'                   => 'published',
    'resource_title'           => 'Unavailable Gravitation Handbook',
    'resource_filename'        => 'nonexistent_gravitation_handbook.pdf',
]);
$courseRepo->addLessonVisual($physLesson2Id, [
    'id'       => 'vis_orbit',
    'filename' => $vis3Filename,
    'title'    => 'Circular vs Escape Trajectory Diagram',
    'label'    => 'Orbital Visual',
    'alt_text' => 'Comparison of bound circular orbit and parabolic escape trajectory',
    'caption'  => 'At v = sqrt(2GM/r), total mechanical energy reaches zero.',
    'mime'     => 'image/svg+xml',
]);

// Lesson 3 (DRAFT lesson inside Published Physics Course — MUST NOT appear for students)
$draftLessonId = $courseRepo->createLesson([
    'course_id'                => $physicsCourseId,
    'section_id'               => $physChap1Id,
    'title'                    => 'Draft Unpublished Precession Lesson',
    'slug'                     => "s5a-phys-draft-{$uid}",
    'summary'                  => 'Draft lesson.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'duration_seconds'         => 88,
    'completion_threshold_pct' => 90,
    'sort_order'               => 2,
    'status'                   => 'draft',
]);
$courseRepo->addLessonVisual($draftLessonId, [
    'id'       => 'vis_draft_secret',
    'filename' => $vis1Filename,
    'title'    => 'Secret Draft Gyroscope Diagram',
    'label'    => 'Draft Diagram',
    'alt_text' => 'Should never be returned to students',
    'caption'  => 'Unpublished visual.',
    'mime'     => 'image/svg+xml',
]);

// Course 2: Published Chemistry RECONNECT Course (subject_id = 3, is_test_fixture = 0)
$chemCourseId = $courseRepo->createCourse([
    'product_code'             => 'reconnect',
    'title'                    => 'Chemistry — Chemical Thermodynamics',
    'slug'                     => "s5a-course-chem-{$uid}",
    'description'              => 'Published Chemistry RECONNECT course.',
    'status'                   => 'published',
    'completion_threshold_pct' => 90,
    'sort_order'               => 2,
    'subject_id'               => 3,
    'exam_stream'              => 'JEE',
    'is_test_fixture'          => 0,
]);

$chemChap1Id = $courseRepo->createSection([
    'course_id'   => $chemCourseId,
    'title'       => 'Chapter 1: Gibbs Free Energy & Spontaneity',
    'description' => 'Enthalpy, entropy, and spontaneity criteria.',
    'sort_order'  => 1,
]);

$chemLesson1Id = $courseRepo->createLesson([
    'course_id'                => $chemCourseId,
    'section_id'               => $chemChap1Id,
    'title'                    => 'Gibbs Free Energy & Equilibrium Constant',
    'slug'                     => "s5a-chem-l1-{$uid}",
    'summary'                  => 'Relating standard free energy change to K_eq.',
    'key_idea'                 => 'ΔG° = -R T ln K connects thermodynamic spontaneity to chemical equilibrium.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'duration_seconds'         => 88,
    'completion_threshold_pct' => 90,
    'sort_order'               => 1,
    'status'                   => 'published',
]);
$courseRepo->saveLessonFormulaChart($chemLesson1Id, [
    'title'    => 'Gibbs Free Energy & Equilibrium Formula Chart',
    'overview' => 'Standard state 1 bar, temperature T in Kelvin.',
    'entries'  => [
        [
            'id'         => 'formula_gibbs',
            'name'       => 'Gibbs-Helmholtz Spontaneity Relation',
            'expression' => 'ΔG = ΔH - T ΔS',
            'units'      => 'kJ·mol⁻¹',
            'conditions' => 'Constant temperature T and pressure P',
            'symbols'    => [
                ['symbol' => 'ΔG', 'meaning' => 'Gibbs free energy change', 'unit' => 'kJ·mol⁻¹'],
                ['symbol' => 'ΔH', 'meaning' => 'Enthalpy change', 'unit' => 'kJ·mol⁻¹'],
                ['symbol' => 'ΔS', 'meaning' => 'Entropy change', 'unit' => 'J·mol⁻¹·K⁻¹'],
            ],
        ],
    ],
]);
$courseRepo->saveLessonHandbook($chemLesson1Id, [
    'title'    => 'Thermodynamics Spontaneity Handbook',
    'summary'  => 'Sign criteria for ΔH, ΔS, and ΔG across temperature regimes.',
    'sections' => [
        [
            'id'           => 'sec_gibbs_sign',
            'title'        => '1. Spontaneity Sign Table for ΔG',
            'content'      => 'A process at constant T and P is spontaneous when ΔG < 0.',
            'formula_note' => 'ΔG° = -R T ln K_eq',
            'key_takeaway' => 'When ΔH < 0 and ΔS > 0, the reaction is spontaneous at all temperatures.',
        ],
    ],
]);

// Course 3: DRAFT Course — MUST NOT appear for students
$draftCourseId = $courseRepo->createCourse([
    'product_code'             => 'reconnect',
    'title'                    => 'Draft Biology Course',
    'slug'                     => "s5a-course-draft-{$uid}",
    'description'              => 'Unpublished course.',
    'status'                   => 'draft',
    'completion_threshold_pct' => 90,
    'sort_order'               => 3,
    'subject_id'               => 4,
    'exam_stream'              => 'NEET',
]);
$draftCourseLessonId = $courseRepo->createLesson([
    'course_id'                => $draftCourseId,
    'section_id'               => 0,
    'title'                    => 'Draft Course Lesson',
    'slug'                     => "s5a-draft-c-l1-{$uid}",
    'summary'                  => 'Inside draft course.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'duration_seconds'         => 88,
    'completion_threshold_pct' => 90,
    'sort_order'               => 1,
    'status'                   => 'published',
]);
$courseRepo->addLessonVisual($draftCourseLessonId, [
    'id'       => 'vis_draft_course',
    'filename' => $vis1Filename,
    'title'    => 'Secret Draft Course Visual',
    'label'    => 'Hidden',
    'alt_text' => 'Hidden',
    'caption'  => 'Hidden',
    'mime'     => 'image/svg+xml',
]);

// Course 4: Test-Fixture Course (is_test_fixture = 1) — MUST NOT appear in ordinary Library requests even if include_fixtures=1 is passed
$fixtureCourseId = $courseRepo->createCourse([
    'product_code'             => 'reconnect',
    'title'                    => 'Fixture Secret Course',
    'slug'                     => "s5a-course-fix-{$uid}",
    'description'              => 'Marked is_test_fixture = 1.',
    'status'                   => 'published',
    'completion_threshold_pct' => 90,
    'sort_order'               => 4,
    'subject_id'               => 2,
    'exam_stream'              => 'JEE',
    'is_test_fixture'          => 1,
]);
$fixtureLessonId = $courseRepo->createLesson([
    'course_id'                => $fixtureCourseId,
    'section_id'               => 0,
    'title'                    => 'Fixture Secret Lesson',
    'slug'                     => "s5a-fix-l1-{$uid}",
    'summary'                  => 'Inside fixture course.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'duration_seconds'         => 88,
    'completion_threshold_pct' => 90,
    'sort_order'               => 1,
    'status'                   => 'published',
]);
$courseRepo->addLessonVisual($fixtureLessonId, [
    'id'       => 'vis_fixture_secret',
    'filename' => $vis1Filename,
    'title'    => 'Secret Fixture Visual That Must Stay Hidden',
    'label'    => 'Fixture Visual',
    'alt_text' => 'Fixture Visual',
    'caption'  => 'Fixture Visual',
    'mime'     => 'image/svg+xml',
]);

// Course 5: Published REINFORCE Course (product_code = 'reinforce') — for testing Web/REST entitlement consistency
$reinforceCourseId = $courseRepo->createCourse([
    'product_code'             => 'reinforce',
    'title'                    => 'REINFORCE Practice Course',
    'slug'                     => "s5a-course-reinf-{$uid}",
    'description'              => 'Published REINFORCE course.',
    'status'                   => 'published',
    'completion_threshold_pct' => 90,
    'sort_order'               => 5,
    'subject_id'               => 2,
    'exam_stream'              => 'JEE',
    'is_test_fixture'          => 0,
]);

assertSlice5A(
    $physicsCourseId > 0 && $chemCourseId > 0 && $draftCourseId > 0 && $fixtureCourseId > 0 && $reinforceCourseId > 0,
    'Created disposable Physics, Chemistry, Draft, Test-Fixture, and REINFORCE courses'
);

// -----------------------------------------------------------------------------
// 3. Authentication, Authorization & Web/REST Entitlement Consistency
// -----------------------------------------------------------------------------
echo "\n--- 3. Authentication, Authorization & Web/REST Entitlement Consistency ---\n";

wp_set_current_user(0);
$unauthReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library');
$unauthRes = $studentCtrl->getConceptLibrary($unauthReq);
assertSlice5A($unauthRes->get_status() === 401, 'Unauthenticated REST GET /courses/library returns 401');

$unauthWeb = invokeShowConceptLibraryWeb($studentCtrl);
assertSlice5A($unauthWeb['status'] === 401, 'Unauthenticated Web GET /dashboard/courses/library returns 401');

wp_set_current_user($studentId);
$crossReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library');
$crossReq->set_param('student_id', $peerId);
$crossRes = $studentCtrl->getConceptLibrary($crossReq);
assertSlice5A($crossRes->get_status() === 403, 'Cross-student REST GET /courses/library returns 403');

$crossWeb = invokeShowConceptLibraryWeb($studentCtrl, ['student_id' => (string) $peerId]);
assertSlice5A($crossWeb['status'] === 403, 'Cross-student Web GET /dashboard/courses/library returns 403');

wp_set_current_user($unentitledId);
$unentReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library');
$unentRes = $studentCtrl->getConceptLibrary($unentReq);
assertSlice5A($unentRes->get_status() === 403, 'Unentitled student REST GET /courses/library returns 403');

$unentWeb = invokeShowConceptLibraryWeb($studentCtrl);
assertSlice5A($unentWeb['status'] === 403, 'Unentitled student Web GET /dashboard/courses/library returns 403');

// REINFORCE-only student who has an accessible REINFORCE course (so getAccessibleCourses() is non-empty)
// MUST STILL receive 403 on BOTH REST and Web Concept Library because Concept Library requires 'reconnect' entitlement.
wp_set_current_user($reinforceOnlyId);
$reinfRestRes = $studentCtrl->getConceptLibrary(new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library'));
$reinfWebRes  = invokeShowConceptLibraryWeb($studentCtrl);
assertSlice5A($reinfRestRes->get_status() === 403, 'REINFORCE-only student REST GET /courses/library returns 403');
assertSlice5A($reinfWebRes['status'] === 403, 'REINFORCE-only student Web GET /dashboard/courses/library returns 403 (matches REST entitlement policy)');

wp_set_current_user($studentId);
$entWebRes = invokeShowConceptLibraryWeb($studentCtrl);
assertSlice5A(
    $entWebRes['status'] === 200 && strpos($entWebRes['html'], 'id="cnm-concept-library-root"') !== false && strpos($entWebRes['html'], 'data-library-status="ok"') !== false,
    'Entitled RECONNECT student Web GET /dashboard/courses/library renders 200 with Concept Library root'
);

// -----------------------------------------------------------------------------
// 4. Production Hardening: No Fault-Injection or Fixture-Inclusion Hooks & extractParams Precedence
// -----------------------------------------------------------------------------
echo "\n--- 4. Production Hardening & Shared extractParams Precedence ---\n";

wp_set_current_user($studentId);

// 4a. Verify shared CourseStudentController::extractParams() precedence is intact (matching Slice 4: url_params / query_params / json_params merged in exact Slice 4 order)
$refExtract = new \ReflectionMethod(\CNM\Dashboard\App\Controllers\CourseStudentController::class, 'extractParams');
$refExtract->setAccessible(true);
$testPrecReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/lessons/' . $physLesson1Id . '/bookmarks');
$testPrecReq->set_header('Content-Type', 'application/json');
$testPrecReq->set_body(wp_json_encode(['source_id' => 'from_json_body', 'only_in_body' => 'body_val']));
$testPrecReq->set_query_params(['source_id' => 'from_query_param', 'only_in_query' => 'query_val']);
$extractedShared = $refExtract->invoke($studentCtrl, $testPrecReq);
assertSlice5A(
    ($extractedShared['source_id'] ?? '') === 'from_query_param' &&
    ($extractedShared['only_in_body'] ?? '') === 'body_val' &&
    ($extractedShared['only_in_query'] ?? '') === 'query_val',
    'Shared CourseStudentController::extractParams() preserves exact Slice 4 precedence'
);

// 4b. Verify GET /courses/library uses extractLibraryQueryParams() and ignores leftover JSON body parameters
$libWithBodyReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library');
$libWithBodyReq->set_header('Content-Type', 'application/json');
$libWithBodyReq->set_body(wp_json_encode(['subject' => 'chemistry', 'q' => 'NonexistentBodyQuery']));
$libWithBodyReq->set_query_params(['subject' => 'physics']);
$libWithBodyRes = $studentCtrl->getConceptLibrary($libWithBodyReq);
$libWithBodyData = $libWithBodyRes->get_data()['library'] ?? [];
assertSlice5A(
    ($libWithBodyData['active_filters']['subject'] ?? '') === 'physics' &&
    ($libWithBodyData['active_filters']['q'] ?? '') === '' &&
    (int) ($libWithBodyData['filtered_count'] ?? 0) === 6,
    'GET /courses/library parses filter query params cleanly without being polluted by leftover JSON body parameters'
);

// 4c. Verify include_fixtures=1 query parameter is ignored on GET /courses/library and Web
$incFixReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library');
$incFixReq->set_param('include_fixtures', '1');
$incFixRes = $studentCtrl->getConceptLibrary($incFixReq);
$incFixTitles = array_column($incFixRes->get_data()['library']['resources'] ?? [], 'title');
assertSlice5A(
    !in_array('Secret Fixture Visual That Must Stay Hidden', $incFixTitles, true),
    'Ordinary GET /courses/library request ignores include_fixtures=1 and never exposes is_test_fixture=1 courses'
);

// 4d. Verify simulate_query_error=1 query parameter is ignored on GET /courses/library and Web
$simErrReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library');
$simErrReq->set_param('simulate_query_error', '1');
$simErrRes = $studentCtrl->getConceptLibrary($simErrReq);
assertSlice5A(
    $simErrRes->get_status() === 200 && !empty($simErrRes->get_data()['success']),
    'Ordinary GET /courses/library request ignores simulate_query_error=1 query parameter'
);

$simErrWeb = invokeShowConceptLibraryWeb($studentCtrl, ['simulate_query_error' => '1']);
assertSlice5A(
    $simErrWeb['status'] === 200 && strpos($simErrWeb['html'], 'data-library-status="ok"') !== false,
    'Ordinary Web /dashboard/courses/library request ignores simulate_query_error=1 query parameter'
);

// -----------------------------------------------------------------------------
// 5. Published Library Retrieval, Unpublished Exclusion & Unavailable Reporting
// -----------------------------------------------------------------------------
echo "\n--- 5. Published Library Retrieval, Unpublished Exclusion & Unavailable Reporting ---\n";

wp_set_current_user($studentId);
$libReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library');
$libRes = $studentCtrl->getConceptLibrary($libReq);
$libData = $libRes->get_data();

assertSlice5A($libRes->get_status() === 200 && !empty($libData['success']), 'Entitled student GET /courses/library returns 200 success');

$lib = $libData['library'] ?? [];
$resources = $lib['resources'] ?? [];
$unav = $lib['unavailable_resources'] ?? [];
$typeCounts = $lib['type_counts'] ?? [];

// Expected published resources for our seeded courses:
// Physics Lesson 1: 2 visuals (vis_ring, vis_parallel) + 1 formula_chart + 2 handbook sections = 5
// Physics Lesson 2: 1 visual (vis_orbit) = 1
// Chemistry Lesson 1: 1 formula_chart + 1 handbook section = 2
// Total = 8 published resources
assertSlice5A((int) ($lib['total_published'] ?? 0) === 8, 'Total published Concept Library resources is 8 (3 visuals, 2 formula charts, 3 handbook sections)');
assertSlice5A((int) ($typeCounts['all'] ?? 0) === 8, 'type_counts[all] is 8');
assertSlice5A((int) ($typeCounts['visual'] ?? 0) === 3, 'type_counts[visual] is 3');
assertSlice5A((int) ($typeCounts['formula_chart'] ?? 0) === 2, 'type_counts[formula_chart] is 2');
assertSlice5A((int) ($typeCounts['handbook'] ?? 0) === 3, 'type_counts[handbook] is 3');

// Verify draft lesson, draft course, and test-fixture course resources are strictly excluded
$allTitles = array_column($resources, 'title');
assertSlice5A(!in_array('Secret Draft Gyroscope Diagram', $allTitles, true), 'Draft lesson visual is excluded from Concept Library');
assertSlice5A(!in_array('Secret Draft Course Visual', $allTitles, true), 'Draft course visual is excluded from Concept Library');
assertSlice5A(!in_array('Secret Fixture Visual That Must Stay Hidden', $allTitles, true), 'Test-fixture course visual is excluded from Concept Library');

// Verify broken visual and broken handbook are reported in unavailable_resources (and NOT in published resources)
assertSlice5A(!in_array('Broken Missing Gyroscope Diagram', $allTitles, true), 'Broken visual with missing file is excluded from active published cards');
assertSlice5A(count($unav) === 2, '2 configured-but-unavailable resources (1 missing SVG visual + 1 missing PDF handbook) reported in unavailable_resources');

// -----------------------------------------------------------------------------
// 6. Filtering by Subject, Chapter, Resource Type, Search Query & Test-Harness Query Failure
// -----------------------------------------------------------------------------
echo "\n--- 6. Filtering by Subject, Chapter, Resource Type, Search Query & Test-Harness Query Failure ---\n";

// Filter by Subject = physics
$physReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library');
$physReq->set_param('subject', 'physics');
$physLib = $studentCtrl->getConceptLibrary($physReq)->get_data()['library'] ?? [];
assertSlice5A((int) ($physLib['filtered_count'] ?? 0) === 6, 'Subject filter subject=physics returns 6 resources');
assertSlice5A(count($physLib['chapters'] ?? []) === 2, 'Subject filter subject=physics scopes chapter facet list to 2 Physics chapters');

// Filter by Subject = chemistry
$chemReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library');
$chemReq->set_param('subject', 'chemistry');
$chemLib = $studentCtrl->getConceptLibrary($chemReq)->get_data()['library'] ?? [];
assertSlice5A((int) ($chemLib['filtered_count'] ?? 0) === 2, 'Subject filter subject=chemistry returns 2 resources');

// Filter by Chapter = section_{physChap2Id}
$chap2Key = 'section_' . $physChap2Id;
$chapReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library');
$chapReq->set_param('subject', 'physics');
$chapReq->set_param('chapter', $chap2Key);
$chapLib = $studentCtrl->getConceptLibrary($chapReq)->get_data()['library'] ?? [];
assertSlice5A((int) ($chapLib['filtered_count'] ?? 0) === 1, 'Chapter filter for Physics Chapter 2 returns 1 resource (Orbital visual)');
assertSlice5A(($chapLib['resources'][0]['source_id'] ?? '') === 'vis_orbit', 'Chapter 2 resource is vis_orbit');

// Filter by Resource Type = formula_chart
$typeReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library');
$typeReq->set_param('type', 'formula_chart');
$typeLib = $studentCtrl->getConceptLibrary($typeReq)->get_data()['library'] ?? [];
assertSlice5A((int) ($typeLib['filtered_count'] ?? 0) === 2, 'Type filter type=formula_chart returns 2 formula charts');

// Filter by Search Query q = "Parallel Axis"
$qReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library');
$qReq->set_param('q', 'Parallel Axis');
$qLib = $studentCtrl->getConceptLibrary($qReq)->get_data()['library'] ?? [];
assertSlice5A((int) ($qLib['filtered_count'] ?? 0) >= 3, 'Search query "Parallel Axis" matches visual, formula chart, and handbook section');

// Filter by Search Query with no matches
$noMatchReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library');
$noMatchReq->set_param('q', 'QuantumChromodynamicsNonexistentXYZ');
$noMatchLib = $studentCtrl->getConceptLibrary($noMatchReq)->get_data()['library'] ?? [];
assertSlice5A((int) ($noMatchLib['filtered_count'] ?? -1) === 0, 'Non-matching search query returns filtered_count = 0');
assertSlice5A((int) ($noMatchLib['total_published'] ?? 0) === 8, 'Non-matching search query still reports total_published = 8 so UI distinguishes no-matches from empty curriculum');
assertSlice5A(($noMatchLib['active_filters']['q'] ?? '') === 'QuantumChromodynamicsNonexistentXYZ', 'Non-matching response preserves active_filters.q');

// Test-Harness Query Failure via WordPress 'query' filter (no production hooks)
$failCoursesSqlFilter = function (string $sql) use ($p): string {
    if (strpos($sql, "{$p}cnm_courses") !== false && strpos($sql, 'ORDER BY sort_order ASC, id ASC') !== false) {
        return "SELECT * FROM {$p}cnm_nonexistent_broken_courses_table";
    }
    return $sql;
};
$wpdb->suppress_errors(true);
add_filter('query', $failCoursesSqlFilter);
$errRes = $studentCtrl->getConceptLibrary(new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library'));
$errWeb = invokeShowConceptLibraryWeb($studentCtrl, ['q' => 'Parallel Axis']);
remove_filter('query', $failCoursesSqlFilter);
$wpdb->suppress_errors(false);

assertSlice5A(
    $errRes->get_status() === 500 && ($errRes->get_data()['state'] ?? '') === 'query_failure',
    'Test-harness DB query failure on GET /courses/library returns 500 with state = query_failure'
);
assertSlice5A(
    $errWeb['status'] === 200 && strpos($errWeb['html'], 'data-library-status="query_failure"') !== false,
    'Test-harness DB query failure on Web /dashboard/courses/library renders data-library-status="query_failure"'
);

// -----------------------------------------------------------------------------
// 7. Deep-Link URLs & Validated Return Context Restoration
// -----------------------------------------------------------------------------
echo "\n--- 7. Deep-Link URLs & Validated Return Context Restoration ---\n";

$visParallelItem = null;
$formulaPhysItem = null;
$hbSec2Item = null;
foreach ($resources as $r) {
    if (($r['type'] ?? '') === 'visual' && ($r['source_id'] ?? '') === 'vis_parallel') {
        $visParallelItem = $r;
    } elseif (($r['type'] ?? '') === 'formula_chart' && (int) ($r['lesson_id'] ?? 0) === $physLesson1Id) {
        $formulaPhysItem = $r;
    } elseif (($r['type'] ?? '') === 'handbook' && ($r['source_id'] ?? '') === 'sec_parallel_axis') {
        $hbSec2Item = $r;
    }
}

assertSlice5A($visParallelItem !== null && strpos((string) $visParallelItem['open_url'], 'tab=visuals') !== false && strpos((string) $visParallelItem['open_url'], 'visual_id=vis_parallel') !== false && strpos((string) $visParallelItem['open_url'], 'return_to=library') !== false, 'Visual item open_url deep-links to ?tab=visuals&visual_id=vis_parallel&return_to=library');
assertSlice5A($formulaPhysItem !== null && strpos((string) $formulaPhysItem['open_url'], 'tab=formula-chart') !== false && strpos((string) $formulaPhysItem['open_url'], 'formula_id=formula_chart') !== false, 'Formula chart item open_url deep-links to ?tab=formula-chart&formula_id=formula_chart');
assertSlice5A($hbSec2Item !== null && strpos((string) $hbSec2Item['open_url'], 'tab=handbook') !== false && strpos((string) $hbSec2Item['open_url'], 'section_id=sec_parallel_axis') !== false, 'Handbook section item open_url deep-links to ?tab=handbook&section_id=sec_parallel_axis');

$lessonArr = $courseRepo->getLessonForStudent($physLesson1Id, $studentId, false);
$returnCtx = $studentCtrl->resolveValidatedLessonReturnContext($lessonArr, [
    'return_to'   => 'library',
    'lib_q'       => 'Parallel Axis',
    'lib_subject' => 'physics',
    'lib_chapter' => 'section_' . $physChap1Id,
    'lib_type'    => 'handbook',
    'lib_item'    => $hbSec2Item['item_key'] ?? '',
], false);

assertSlice5A(($returnCtx['return_to'] ?? '') === 'library' && empty($returnCtx['fallback_used']) && empty($returnCtx['was_rejected']), 'resolveValidatedLessonReturnContext accepts return_to=library without fallback or rejection');
assertSlice5A(($returnCtx['primary_label'] ?? '') === 'Return to Concept Library', 'Primary return label is "Return to Concept Library"');
assertSlice5A(
    strpos((string) $returnCtx['primary_url'], '/dashboard/courses/library') !== false &&
    (strpos((string) $returnCtx['primary_url'], 'q=Parallel+Axis') !== false || strpos((string) $returnCtx['primary_url'], 'q=Parallel%20Axis') !== false) &&
    strpos((string) $returnCtx['primary_url'], 'subject=physics') !== false &&
    strpos((string) $returnCtx['primary_url'], 'chapter=section_' . $physChap1Id) !== false &&
    strpos((string) $returnCtx['primary_url'], 'type=handbook') !== false &&
    strpos((string) $returnCtx['primary_url'], 'item=' . ($hbSec2Item['item_key'] ?? '')) !== false,
    'Primary return URL restores q, subject, chapter, type, and item position on /dashboard/courses/library'
);

// Verify 'revisit' resolves cleanly to /dashboard/courses/revisit now that Slice 5B is active
$revisitCtx = $studentCtrl->resolveValidatedLessonReturnContext($lessonArr, ['return_to' => 'revisit'], false);
assertSlice5A(($revisitCtx['return_to'] ?? '') === 'revisit' && empty($revisitCtx['fallback_used']) && strpos((string) ($revisitCtx['primary_url'] ?? ''), '/dashboard/courses/revisit') !== false, 'return_to=revisit resolves cleanly to canonical /dashboard/courses/revisit');

// -----------------------------------------------------------------------------
// 8. Canonical Bookmarks: Displayed-Resource Lookup (>200 Cap Removal), Exact Canonical Match & Unknown Lookup State
// -----------------------------------------------------------------------------
echo "\n--- 8. Canonical Bookmarks: Displayed-Resource Lookup, Exact Match & Unknown State ---\n";

$actionIdVis = "s5a_bm_vis_{$uid}";

// 8a. Verify test_force_failure=1 parameter is ignored by production saveBookmark() and saves normally (201)
$saveVisReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/bookmarks");
$saveVisReq->set_param('id', $physLesson1Id);
$saveVisReq->set_param('reference_type', LessonBookmarkRepository::REF_CONCEPT_VISUAL);
$saveVisReq->set_param('source_id', 'vis_parallel');
$saveVisReq->set_param('source_title', 'Parallel Axis Shift Geometry');
$saveVisReq->set_param('title', 'Parallel Axis Shift Geometry');
$saveVisReq->set_param('action_id', $actionIdVis);
$saveVisReq->set_param('test_force_failure', 1);
$saveVisRes = $studentCtrl->saveBookmark($saveVisReq);
$saveVisData = $saveVisRes->get_data();
$visBookmarkId = (int) ($saveVisData['bookmark']['id'] ?? 0);
assertSlice5A(
    $saveVisRes->get_status() === 201 && $visBookmarkId > 0,
    'saveBookmark ignores test_force_failure=1 and persists canonical bookmark (201 Created)'
);

// 8b. Idempotent replay with identical action_id returns 200 already_saved=true without duplicate rows
$replayVisRes = $studentCtrl->saveBookmark($saveVisReq);
$replayVisData = $replayVisRes->get_data();
assertSlice5A(
    $replayVisRes->get_status() === 200 &&
    !empty($replayVisData['already_saved']) &&
    (int) ($replayVisData['bookmark']['id'] ?? 0) === $visBookmarkId,
    'Idempotent replay with identical action_id returns 200 already_saved=true and identical bookmark_id'
);

// 8c. Conflicting payload with same action_id returns 409 action_conflict
$conflictReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/bookmarks");
$conflictReq->set_param('id', $physLesson1Id);
$conflictReq->set_param('reference_type', LessonBookmarkRepository::REF_CONCEPT_VISUAL);
$conflictReq->set_param('source_id', 'vis_ring');
$conflictReq->set_param('title', 'Different Visual');
$conflictReq->set_param('action_id', $actionIdVis);
$conflictRes = $studentCtrl->saveBookmark($conflictReq);
assertSlice5A($conflictRes->get_status() === 409 && ($conflictRes->get_data()['error'] ?? '') === 'action_conflict', 'Conflicting resource under same action_id returns 409 action_conflict');

// 8d. Exact canonical bookmark matching: saving an individual formula entry (formula_0) must NOT mark the whole Formula Chart card (formula_chart) as Saved
$saveFormulaEntryReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/bookmarks");
$saveFormulaEntryReq->set_param('id', $physLesson1Id);
$saveFormulaEntryReq->set_param('reference_type', LessonBookmarkRepository::REF_FORMULA_RESOURCE);
$saveFormulaEntryReq->set_param('source_id', 'formula_0');
$saveFormulaEntryReq->set_param('source_title', 'Thin Ring Moment of Inertia');
$saveFormulaEntryReq->set_param('title', 'Thin Ring Moment of Inertia');
$saveFormulaEntryReq->set_param('action_id', "s5a_bm_f0_{$uid}");
$saveFormulaEntryRes = $studentCtrl->saveBookmark($saveFormulaEntryReq);
assertSlice5A($saveFormulaEntryRes->get_status() === 201, 'Saved individual formula entry bookmark (source_id=formula_0)');

$checkExactMatch = $studentCtrl->getConceptLibrary(new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library'))->get_data()['library']['resources'] ?? [];
$physFormulaCard = null;
foreach ($checkExactMatch as $r) {
    if (($r['type'] ?? '') === 'formula_chart' && (int) ($r['lesson_id'] ?? 0) === $physLesson1Id) {
        $physFormulaCard = $r;
    }
}
assertSlice5A(
    $physFormulaCard !== null && $physFormulaCard['is_saved'] === false && ($physFormulaCard['bookmark_status'] ?? '') === 'unsaved',
    'Formula Chart card (source_id=formula_chart) is NOT falsely marked Saved when only formula_0 is bookmarked'
);

// Now save the canonical Formula Chart bookmark (source_id=formula_chart) and confirm it IS marked Saved
$saveFormulaChartReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/bookmarks");
$saveFormulaChartReq->set_param('id', $physLesson1Id);
$saveFormulaChartReq->set_param('reference_type', LessonBookmarkRepository::REF_FORMULA_RESOURCE);
$saveFormulaChartReq->set_param('source_id', 'formula_chart');
$saveFormulaChartReq->set_param('source_title', 'Rotational Inertia & Torque Formula Chart');
$saveFormulaChartReq->set_param('title', 'Rotational Inertia & Torque Formula Chart');
$saveFormulaChartReq->set_param('action_id', "s5a_bm_fc_{$uid}");
$saveFormulaChartRes = $studentCtrl->saveBookmark($saveFormulaChartReq);
$fcBookmarkId = (int) ($saveFormulaChartRes->get_data()['bookmark']['id'] ?? 0);

$checkAfterFcSave = $studentCtrl->getConceptLibrary(new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library'))->get_data()['library']['resources'] ?? [];
$physFormulaCardAfter = null;
foreach ($checkAfterFcSave as $r) {
    if (($r['type'] ?? '') === 'formula_chart' && (int) ($r['lesson_id'] ?? 0) === $physLesson1Id) {
        $physFormulaCardAfter = $r;
    }
}
assertSlice5A(
    $physFormulaCardAfter !== null && $physFormulaCardAfter['is_saved'] === true && ($physFormulaCardAfter['bookmark_status'] ?? '') === 'saved' && (int) ($physFormulaCardAfter['bookmark_id'] ?? 0) === $fcBookmarkId,
    'Canonical Formula Chart bookmark (source_id=formula_chart) marks Formula Chart card as saved with exact bookmark_id'
);

// 8e. Displayed-resources lookup without 200-row student-wide cap:
// Insert 210 newer video bookmarks on another lesson ($draftCourseLessonId) so a 200-row student-wide DESC lookup would push out $visBookmarkId and $fcBookmarkId.
$nowStr = current_time('mysql');
for ($i = 1; $i <= 210; $i++) {
    $wpdb->insert("{$p}cnm_lesson_bookmarks", [
        'student_id'                 => $studentId,
        'course_id'                  => $draftCourseId,
        'lesson_id'                  => $draftCourseLessonId,
        'reference_type'             => 'video_moment',
        'source_id'                  => "ts:{$i}",
        'timestamp_seconds'          => $i,
        'captured_timestamp_seconds' => $i,
        'title'                      => "Bulk Video Bookmark #{$i}",
        'note'                       => '',
        'action_id'                  => null,
        'created_at'                 => date('Y-m-d H:i:s', strtotime($nowStr) + $i),
        'updated_at'                 => date('Y-m-d H:i:s', strtotime($nowStr) + $i),
    ]);
}
$totalStudentBookmarks = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_lesson_bookmarks WHERE student_id = %d", $studentId));
assertSlice5A($totalStudentBookmarks >= 212, "Seeded {$totalStudentBookmarks} total student bookmarks (>200 cap threshold)");

$checkAfter210 = $studentCtrl->getConceptLibrary(new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library'))->get_data()['library']['resources'] ?? [];
$visAfter210 = null;
$fcAfter210  = null;
foreach ($checkAfter210 as $r) {
    if (($r['source_id'] ?? '') === 'vis_parallel') {
        $visAfter210 = $r;
    } elseif (($r['type'] ?? '') === 'formula_chart' && (int) ($r['lesson_id'] ?? 0) === $physLesson1Id) {
        $fcAfter210 = $r;
    }
}
assertSlice5A(
    $visAfter210 !== null && $visAfter210['is_saved'] === true && (int) ($visAfter210['bookmark_id'] ?? 0) === $visBookmarkId &&
    $fcAfter210 !== null && $fcAfter210['is_saved'] === true && (int) ($fcAfter210['bookmark_id'] ?? 0) === $fcBookmarkId,
    'Displayed-resource bookmark lookup resolves saved state accurately even when student has >210 newer bookmarks on other lessons'
);

// 8f. Bookmark lookup failure treats saved state as 'unknown' (is_saved = null, bookmark_status = 'unknown'), NOT 'unsaved'
$failBookmarkLookupFilter = function (string $sql) use ($p): string {
    if (strpos($sql, "{$p}cnm_lesson_bookmarks") !== false && strpos($sql, 'lesson_id IN') !== false) {
        return "SELECT * FROM {$p}cnm_nonexistent_bookmarks_lookup_table";
    }
    return $sql;
};
$wpdb->suppress_errors(true);
add_filter('query', $failBookmarkLookupFilter);
$unknownBmRes = $studentCtrl->getConceptLibrary(new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library'))->get_data()['library'] ?? [];
$unknownBmWeb = invokeShowConceptLibraryWeb($studentCtrl);
remove_filter('query', $failBookmarkLookupFilter);
$wpdb->suppress_errors(false);

$firstUnknownRes = $unknownBmRes['resources'][0] ?? [];
assertSlice5A(
    ($unknownBmRes['bookmarks_status'] ?? '') === 'unknown' &&
    ($firstUnknownRes['bookmark_status'] ?? '') === 'unknown' &&
    array_key_exists('is_saved', $firstUnknownRes) && $firstUnknownRes['is_saved'] === null,
    'Bookmark lookup failure sets bookmarks_status="unknown", bookmark_status="unknown", and is_saved=null (never falsely reporting Unsaved)'
);
assertSlice5A(
    strpos($unknownBmWeb['html'], 'data-bookmarks-status="unknown"') !== false &&
    strpos($unknownBmWeb['html'], 'data-is-saved="unknown"') !== false &&
    strpos($unknownBmWeb['html'], 'Status unknown') !== false,
    'Web render on bookmark lookup failure marks cards with data-is-saved="unknown" and "Status unknown" recovery control'
);

// 8f-bis. Repair Item 1: GET /courses/lessons/{id}/bookmarks reconciliation endpoint on DB lookup failure
// With a real saved row ($visBookmarkId) on the server, inject a query failure on LessonBookmarkRepository::getBookmarksForLesson
$failLessonBookmarksFilter = function (string $sql) use ($p, $physLesson1Id): string {
    if (
        strpos($sql, "{$p}cnm_lesson_bookmarks") !== false &&
        strpos($sql, "lesson_id = {$physLesson1Id}") !== false &&
        strpos($sql, 'SELECT * FROM') !== false
    ) {
        return "SELECT * FROM {$p}cnm_nonexistent_lesson_bookmarks_reconcile_table";
    }
    return $sql;
};
$wpdb->suppress_errors(true);
add_filter('query', $failLessonBookmarksFilter);
$reconcileFailReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/bookmarks");
$reconcileFailReq->set_param('id', $physLesson1Id);
$reconcileFailRes = $studentCtrl->getBookmarks($reconcileFailReq);
$reconcileFailData = $reconcileFailRes->get_data();
remove_filter('query', $failLessonBookmarksFilter);
$wpdb->suppress_errors(false);

assertSlice5A(
    $reconcileFailRes->get_status() === 500 &&
    ($reconcileFailData['error'] ?? '') === 'server_error' &&
    ($reconcileFailData['message'] ?? '') === 'An internal error occurred while retrieving bookmarks. Please try again.' &&
    !isset($reconcileFailData['bookmarks']),
    'GET /courses/lessons/{id}/bookmarks returns 500 server_error with sanitized message on DB lookup failure (never 200 OK with empty bookmarks)'
);
assertSlice5A(
    stripos(wp_json_encode($reconcileFailData), 'cnm_nonexistent') === false &&
    stripos(wp_json_encode($reconcileFailData), 'SELECT') === false,
    'GET /courses/lessons/{id}/bookmarks error payload leaks zero SQL or table details'
);

// Restore query and verify GET /courses/lessons/{id}/bookmarks returns the authoritative saved row ($visBookmarkId)
$reconcileOkReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/bookmarks");
$reconcileOkReq->set_param('id', $physLesson1Id);
$reconcileOkRes = $studentCtrl->getBookmarks($reconcileOkReq);
$reconcileOkData = $reconcileOkRes->get_data();
$reconcileVisFound = false;
foreach (($reconcileOkData['bookmarks'] ?? []) as $bmRow) {
    if ((int) ($bmRow['id'] ?? 0) === $visBookmarkId && ($bmRow['source_id'] ?? '') === 'vis_parallel') {
        $reconcileVisFound = true;
        break;
    }
}
assertSlice5A(
    $reconcileOkRes->get_status() === 200 &&
    !empty($reconcileOkData['success']) &&
    $reconcileVisFound,
    'Restoring DB query allows GET /courses/lessons/{id}/bookmarks to return 200 with the authoritative saved row'
);

// 8g. Delete bookmark (verifying test_force_failure=1 is ignored and delete succeeds)
$delReq = new WP_REST_Request('DELETE', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/bookmarks/{$visBookmarkId}");
$delReq->set_param('id', $physLesson1Id);
$delReq->set_param('bookmarkId', $visBookmarkId);
$delReq->set_param('test_force_failure', 1);
$delRes = $studentCtrl->deleteBookmark($delReq);
assertSlice5A($delRes->get_status() === 200 && !empty($delRes->get_data()['success']), 'DELETE /courses/lessons/{id}/bookmarks/{bookmarkId} ignores test_force_failure=1 and succeeds (200)');

$checkAfterDel = $studentCtrl->getConceptLibrary(new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/library'))->get_data()['library']['resources'] ?? [];
$visAfterDel = null;
foreach ($checkAfterDel as $r) {
    if (($r['source_id'] ?? '') === 'vis_parallel') {
        $visAfterDel = $r;
    }
}
assertSlice5A(
    $visAfterDel !== null && $visAfterDel['is_saved'] === false && ($visAfterDel['bookmark_status'] ?? '') === 'unsaved' && empty($visAfterDel['bookmark_id']),
    'Concept Library payload reflects is_saved=false and bookmark_status="unsaved" after bookmark removal'
);

// -----------------------------------------------------------------------------
// 9. Teardown Disposable Fixtures & Verify Protected Invariants
// -----------------------------------------------------------------------------
echo "\n--- 9. Teardown Disposable Fixtures & Post-Test Invariants ---\n";

foreach ([$physicsCourseId, $chemCourseId, $draftCourseId, $fixtureCourseId, $reinforceCourseId] as $cId) {
    $courseRepo->deleteCourse((int) $cId);
}
foreach ([$vis1Filename, $vis2Filename, $vis3Filename] as $vf) {
    if (file_exists($visDir . '/' . $vf)) {
        @unlink($visDir . '/' . $vf);
    }
}
foreach ([$studentId, $peerId, $unentitledId, $reinforceOnlyId] as $uId) {
    $wpdb->delete("{$p}cnm_lesson_bookmarks", ['student_id' => (int) $uId]);
    $wpdb->delete("{$p}cnm_entitlements", ['student_id' => (int) $uId]);
    $wpdb->delete("{$p}cnm_universal_tool_states", ['student_id' => (int) $uId]);
    wp_delete_user((int) $uId);
}

$postS96Score = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$postS96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$postS95Row24 = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$postRev336   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
$leftoverCheck = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_courses WHERE slug LIKE 's5a-course-%'");

assertSlice5A(wp_json_encode($preS96Score) === wp_json_encode($postS96Score), 'Post-check: Student 96 score row 167 is 100% byte-identical');
assertSlice5A($preS96Tools === $postS96Tools, 'Post-check: Student 96 universal tool states count is unchanged (17)');
assertSlice5A(wp_json_encode($preS95Row24) === wp_json_encode($postS95Row24), 'Post-check: Student 95 row 24 is 100% byte-identical');
assertSlice5A($preRev336 === $postRev336, 'Post-check: Founder review rows 336 and 337 are intact');
assertSlice5A($leftoverCheck === 0, 'Post-check: Zero disposable s5a-course-* rows remain');

echo "\n====================================================================\n";
echo "  SLICE 5A BACKEND SUMMARY: {$passed} passed, {$failed} failed\n";
echo "====================================================================\n";

exit($failed > 0 ? 1 : 0);
