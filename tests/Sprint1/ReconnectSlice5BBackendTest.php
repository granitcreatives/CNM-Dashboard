<?php
declare(strict_types=1);

/**
 * RECONNECT v1 Slice 5B Backend Integration Suite — My Revisit List
 *
 * Verifies:
 * 1. Pre-run & post-run protected historical database invariants + real pilot readiness report
 * 2. Route wiring (`/dashboard/courses/revisit`, `?view=revisit`, `GET /courses/revisit`,
 *    `GET|POST /courses/lessons/{id}/understanding`), sidebar `aria-current="page"`, shared RECONNECT shell
 * 3. RBAC, ownership, entitlement (`401` unauthenticated, `403` unentitled, `403` cross-student,
 *    parent read-only with `[Private to student]` redaction and `403` on writes)
 * 4. Strict exclusion of private doubt drafts (`reconnect_doubt_drafts`), REINFORCE courses, and unentitled courses
 * 5. Authoritative student records:
 *    - `Saved`: all 4 canonical reference types (`video_moment`, `concept_visual`, `formula_resource`, `handbook_section`),
 *      exact deep-link URLs, personal-reference copy (never implying weakness)
 *    - `Still unclear`: explicit lesson self-report & exploration self-reflection only (never inferred from low scores or bookmarks),
 *      idempotent `action_id` replay & `409` payload conflict
 *    - `Checks to revisit`: recorded RECONNECT checkpoint attempts with missed/unattempted questions,
 *      strict separation of `first_attempt` vs `practice_after_feedback`, real `ReviewQueueRepository` scheduling rules
 *      (no arbitrary due dates when unscheduled), exclusion of 100% passed checks with 0 missed items
 * 6. Distinct states: `empty_list`, `no_matches`, sanitized `500` `query_failure` (via test-harness `query` filter),
 *    and `is_source_unavailable` preservation when a lesson or resource becomes unavailable while course entitlement remains
 * 7. Zero academic side effects on `wp_cnm_checkpoint_attempts`, `wp_cnm_test_scores`, `rank_snapshot`, XP, or `power_planner`,
 *    plus zero DB writes on `GET /courses/revisit` and `showRevisitListWeb`
 * 8. Validated `return_to=revisit` context restoring `category`, `subject`, and `item` while rejecting external URLs
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\CourseStudentController;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\DoubtRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\ExplorationRepository;
use CNM\Dashboard\Database\LessonBookmarkRepository;
use CNM\Dashboard\Database\ReviewQueueRepository;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertSlice5B(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

/**
 * Helper to invoke Web controller actions cleanly without terminating CLI on wp_die().
 */
function invokeWebActionSlice5B(callable $fn): array {
    $capturedStatus = 200;
    $capturedDieMsg = '';
    $dieHandler = function ($message, $title = '', $args = []) use (&$capturedStatus, &$capturedDieMsg) {
        $capturedStatus = (int) ($args['response'] ?? 500);
        $capturedDieMsg = is_string($message) ? $message : '';
        throw new \RuntimeException('WP_DIE_' . $capturedStatus);
    };
    $filterHook = function () use ($dieHandler) {
        return $dieHandler;
    };
    add_filter('wp_die_handler', $filterHook, 9999);
    ob_start();
    try {
        $fn();
        $html = (string) ob_get_clean();
    } catch (\RuntimeException $e) {
        $partial = (string) ob_get_clean();
        $html = $partial !== '' ? $partial : $capturedDieMsg;
    } finally {
        remove_filter('wp_die_handler', $filterHook, 9999);
    }
    return [
        'status' => $capturedStatus,
        'html'   => $html,
    ];
}

echo "\n====================================================================\n";
echo "  RECONNECT v1 SLICE 5B (MY REVISIT LIST) BACKEND INTEGRATION SUITE\n";
echo "====================================================================\n\n";

// -----------------------------------------------------------------------------
// 1. Pre-Run Protected Historical Database Invariants & Pilot Readiness Check
// -----------------------------------------------------------------------------
echo "--- 1. Pre-Run Database Invariants & Pilot Content Readiness ---\n";

$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

assertSlice5B($s96ScoreBefore && abs((float) $s96ScoreBefore['score_obtained'] - 175.00) < 0.01, 'Pre-check: Student 96 score row 167 = 175.00');
assertSlice5B($s96ToolsBefore === 17, 'Pre-check: Student 96 universal tool states count = 17');
assertSlice5B(!empty($s95Row24Before) && ($s95Row24Before['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Pre-check: Student 95 row 24 intact');
assertSlice5B($rev336Before === 2, 'Pre-check: Founder review rows 336 and 337 intact');

if ($failed > 0) {
    fwrite(STDERR, "FATAL: Pre-test database invariant check failed. Aborting.\n");
    exit(1);
}

// Read-only real pilot curriculum check (keep real readiness separate from disposable fixtures)
$realReconnectCourses = $wpdb->get_results(
    "SELECT id, title, status FROM {$p}cnm_courses WHERE product_code = 'reconnect' AND is_test_fixture = 0 AND slug NOT LIKE 's5%' AND slug NOT LIKE 'rs5%'",
    ARRAY_A
) ?: [];
echo "  [INFO] Non-fixture real RECONNECT courses found in Local DB: " . count($realReconnectCourses) . "\n";

$uid = substr(md5(uniqid('s5b_be_', true)), 0, 8);
$container   = Container::getInstance();
$courseRepo  = $container->make(CourseRepository::class);
$entRepo     = $container->make(EntitlementRepository::class);
$bmRepo      = $container->make(LessonBookmarkRepository::class);
$expRepo     = $container->make(ExplorationRepository::class);
$chkRepo     = $container->make(CheckpointRepository::class);
$doubtRepo   = $container->make(DoubtRepository::class);
$doubtCtrl   = $container->make(\CNM\Dashboard\App\Controllers\DoubtController::class);
$rqRepo      = $container->make(ReviewQueueRepository::class);
$studentCtrl = $container->make(CourseStudentController::class);

$createdCourseIds = [];
$createdUserIds = [];
$createdVisualFiles = [];

try {
    // -------------------------------------------------------------------------
    // 2. Seed Disposable Users, Courses, Lessons, Supplements & Checkpoints
    // -------------------------------------------------------------------------
    echo "\n--- 2. Seed Disposable Users, Courses, Lessons & Supplements ---\n";

    $studentA = wp_create_user("s5b_stu_a_{$uid}", 'Pass123!@#', "s5b_stu_a_{$uid}@test.local");
    $uA = new \WP_User($studentA);
    $uA->set_role('student');
    update_user_meta($studentA, 'cnm_onboarding_completed', 1);
    update_user_meta($studentA, 'cnm_target_exam', 'JEE');
    $createdUserIds[] = $studentA;

    $studentEmpty = wp_create_user("s5b_stu_empty_{$uid}", 'Pass123!@#', "s5b_stu_empty_{$uid}@test.local");
    $uEmpty = new \WP_User($studentEmpty);
    $uEmpty->set_role('student');
    update_user_meta($studentEmpty, 'cnm_onboarding_completed', 1);
    update_user_meta($studentEmpty, 'cnm_target_exam', 'JEE');
    $createdUserIds[] = $studentEmpty;

    $studentUnentitled = wp_create_user("s5b_stu_unent_{$uid}", 'Pass123!@#', "s5b_stu_unent_{$uid}@test.local");
    $uUnent = new \WP_User($studentUnentitled);
    $uUnent->set_role('student');
    $createdUserIds[] = $studentUnentitled;

    $parentUser = wp_create_user("s5b_parent_{$uid}", 'Pass123!@#', "s5b_parent_{$uid}@test.local");
    $uParent = new \WP_User($parentUser);
    $uParent->set_role('parent');
    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'  => $parentUser,
        'student_id' => $studentA,
        'created_at' => current_time('mysql'),
    ]);
    $createdUserIds[] = $parentUser;

    // Grant RECONNECT entitlement to studentA and studentEmpty (NOT studentUnentitled)
    $entRepo->grantEntitlement($studentA, 'reconnect', ['source' => 's5b_backend_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentEmpty, 'reconnect', ['source' => 's5b_backend_test', 'is_unlimited' => true]);
    // Also grant REINFORCE to studentA to verify REINFORCE bookmarks/checks do NOT bleed into RECONNECT Revisit List
    $entRepo->grantEntitlement($studentA, 'reinforce', ['source' => 's5b_backend_test', 'is_unlimited' => true]);

    // Create protected SVG visual file on disk
    $visDir = $courseRepo->getProtectedResourcesBaseDir() . '/visuals';
    if (!is_dir($visDir)) {
        @mkdir($visDir, 0777, true);
    }
    $visFilename = "s5b_vis_{$uid}.svg";
    file_put_contents($visDir . '/' . $visFilename, '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="120"><rect width="200" height="120" fill="#111A2B"/></svg>');
    $createdVisualFiles[] = $visDir . '/' . $visFilename;

    $visRemovableFilename = "s5b_vis_rem_{$uid}.svg";
    file_put_contents($visDir . '/' . $visRemovableFilename, '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="120"><circle cx="60" cy="60" r="40" fill="#F2B84B"/></svg>');
    $createdVisualFiles[] = $visDir . '/' . $visRemovableFilename;

    // Physics RECONNECT Course
    $physCourseId = $courseRepo->createCourse([
        'product_code'             => 'reconnect',
        'title'                    => "Physics — Rotational Dynamics ({$uid})",
        'slug'                     => "s5b-course-phys-{$uid}",
        'description'              => 'Disposable Physics RECONNECT course for Slice 5B.',
        'status'                   => 'published',
        'completion_threshold_pct' => 90,
        'sort_order'               => 1,
        'subject_id'               => 2,
        'subject_name'             => 'Physics',
        'exam_stream'              => 'JEE',
        'is_test_fixture'          => 0,
    ]);
    $createdCourseIds[] = $physCourseId;

    $physSecId = $courseRepo->createSection([
        'course_id'   => $physCourseId,
        'title'       => 'Chapter 1: Moment of Inertia & Torque',
        'description' => 'Rotational inertia theorems.',
        'sort_order'  => 1,
    ]);

    $physLesson1Id = $courseRepo->createLesson([
        'course_id'                => $physCourseId,
        'section_id'               => $physSecId,
        'title'                    => 'Parallel Axis Theorem',
        'slug'                     => "s5b-phys-l1-{$uid}",
        'summary'                  => 'Shifting rotational axes parallel to COM.',
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 88,
        'completion_threshold_pct' => 90,
        'sort_order'               => 1,
        'status'                   => 'published',
    ]);
    $courseRepo->addLessonVisual($physLesson1Id, [
        'id'       => 'vis_parallel',
        'filename' => $visFilename,
        'title'    => 'Parallel Axis Geometry Diagram',
        'label'    => 'Concept Diagram',
        'alt_text' => 'Parallel axis shift by distance d',
        'caption'  => 'I = I_cm + M d^2',
        'mime'     => 'image/svg+xml',
    ]);
    $courseRepo->addLessonVisual($physLesson1Id, [
        'id'       => 'vis_temp_avail',
        'filename' => $visRemovableFilename,
        'title'    => 'Temporary Torque Axis Diagram',
        'label'    => 'Concept Diagram',
        'alt_text' => 'Removable visual diagram',
        'caption'  => 'Used to verify unavailable source handling.',
        'mime'     => 'image/svg+xml',
    ]);
    $courseRepo->saveLessonFormulaChart($physLesson1Id, [
        'title'    => 'Rotational Inertia Formula Chart',
        'overview' => 'Rigid body parallel axis shifts.',
        'entries'  => [
            [
                'id'         => 'formula_parallel',
                'name'       => 'Parallel Axis Theorem',
                'expression' => 'I = I_cm + M d²',
                'units'      => 'kg·m²',
                'conditions' => 'Rigid body of mass M',
            ],
        ],
    ]);
    $courseRepo->saveLessonHandbook($physLesson1Id, [
        'title'    => 'Rotational Inertia Handbook',
        'summary'  => 'Core rotational theorems.',
        'sections' => [
            [
                'id'           => 'sec_parallel_axis',
                'title'        => 'Parallel Axis Proof & Conditions',
                'content'      => '<p>Always measure d from the center-of-mass axis.</p>',
                'formula_note' => 'I = I_cm + M d²',
                'key_takeaway' => 'Minimum moment of inertia occurs through the COM.',
            ],
        ],
    ]);

    // Physics Lesson 2 with published Predict & Explore
    $physLesson2Id = $courseRepo->createLesson([
        'course_id'                => $physCourseId,
        'section_id'               => $physSecId,
        'title'                    => 'Rolling Without Slipping & Kinetic Energy',
        'slug'                     => "s5b-phys-l2-{$uid}",
        'summary'                  => 'Translational plus rotational kinetic energy.',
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

    // Physics Lesson 3: Low checkpoint score lesson WITHOUT any self-report (proves Still unclear is NEVER inferred from scores!)
    $physLesson3Id = $courseRepo->createLesson([
        'course_id'                => $physCourseId,
        'section_id'               => $physSecId,
        'title'                    => 'Angular Momentum Conservation',
        'slug'                     => "s5b-phys-l3-{$uid}",
        'summary'                  => 'Zero external torque implies constant L.',
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 88,
        'completion_threshold_pct' => 90,
        'sort_order'               => 3,
        'status'                   => 'published',
    ]);
    $physChk3 = $chkRepo->createOrUpdateCheckpoint($physLesson3Id, [
        'title'              => 'Concept Check: Angular Momentum Conservation',
        'passing_percentage' => 70.0,
    ], 1);
    $physChk3Id = (int) $physChk3['id'];
    $chkRepo->saveQuestions($physChk3Id, [
        [
            'order_index'                   => 1,
            'question_text'                 => 'When net external torque is zero, angular momentum L is:',
            'choices'                       => [
                ['id' => 'A', 'text' => 'Conserved'],
                ['id' => 'B', 'text' => 'Doubled'],
            ],
            'correct_choice_id'             => 'A',
            'explanation'                   => 'Zero net external torque means dL/dt = 0 [00:35].',
            'explanation_timestamp_seconds' => 35,
        ],
        [
            'order_index'                   => 2,
            'question_text'                 => 'If an ice skater pulls arms inward (I halves), angular speed ω:',
            'choices'                       => [
                ['id' => 'A', 'text' => 'Halves'],
                ['id' => 'B', 'text' => 'Doubles'],
            ],
            'correct_choice_id'             => 'B',
            'explanation'                   => 'I_1 ω_1 = I_2 ω_2 so halving I doubles ω [00:58].',
            'explanation_timestamp_seconds' => 58,
        ],
    ]);
    $chkRepo->publishCheckpoint($physChk3Id);
    $physChk3Questions = $chkRepo->getQuestions($physChk3Id);

    // Chemistry RECONNECT Course
    $chemCourseId = $courseRepo->createCourse([
        'product_code'             => 'reconnect',
        'title'                    => "Chemistry — Chemical Thermodynamics ({$uid})",
        'slug'                     => "s5b-course-chem-{$uid}",
        'description'              => 'Disposable Chemistry RECONNECT course for Slice 5B.',
        'status'                   => 'published',
        'completion_threshold_pct' => 90,
        'sort_order'               => 2,
        'subject_id'               => 3,
        'subject_name'             => 'Chemistry',
        'exam_stream'              => 'JEE',
        'is_test_fixture'          => 0,
    ]);
    $createdCourseIds[] = $chemCourseId;

    $chemSecId = $courseRepo->createSection([
        'course_id'   => $chemCourseId,
        'title'       => 'Chapter 1: Gibbs Free Energy',
        'description' => 'Spontaneity criteria.',
        'sort_order'  => 1,
    ]);
    $chemLesson1Id = $courseRepo->createLesson([
        'course_id'                => $chemCourseId,
        'section_id'               => $chemSecId,
        'title'                    => 'Gibbs-Helmholtz Spontaneity',
        'slug'                     => "s5b-chem-l1-{$uid}",
        'summary'                  => 'ΔG = ΔH - TΔS.',
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 88,
        'completion_threshold_pct' => 90,
        'sort_order'               => 1,
        'status'                   => 'published',
    ]);
    $chemChk1 = $chkRepo->createOrUpdateCheckpoint($chemLesson1Id, [
        'title'              => 'Concept Check: Gibbs Spontaneity',
        'passing_percentage' => 70.0,
    ], 1);
    $chemChk1Id = (int) $chemChk1['id'];
    $chkRepo->saveQuestions($chemChk1Id, [
        [
            'order_index'       => 1,
            'question_text'     => 'A reaction at constant T, P is spontaneous when:',
            'choices'           => [
                ['id' => 'A', 'text' => 'ΔG < 0'],
                ['id' => 'B', 'text' => 'ΔG > 0'],
            ],
            'correct_choice_id' => 'A',
            'explanation'       => 'Negative Gibbs free energy change indicates spontaneity.',
        ],
    ]);
    $chkRepo->publishCheckpoint($chemChk1Id);
    $chemChk1Questions = $chkRepo->getQuestions($chemChk1Id);

    // REINFORCE Course (should be excluded from RECONNECT My Revisit List)
    $reinforceCourseId = $courseRepo->createCourse([
        'product_code'             => 'reinforce',
        'title'                    => "REINFORCE Physics Practice ({$uid})",
        'slug'                     => "s5b-course-reinf-{$uid}",
        'status'                   => 'published',
        'completion_threshold_pct' => 90,
        'sort_order'               => 3,
        'subject_id'               => 2,
        'subject_name'             => 'Physics',
        'is_test_fixture'          => 0,
    ]);
    $createdCourseIds[] = $reinforceCourseId;
    $reinfSecId = $courseRepo->createSection(['course_id' => $reinforceCourseId, 'title' => 'Practice Set 1', 'sort_order' => 1]);
    $reinfLessonId = $courseRepo->createLesson([
        'course_id'       => $reinforceCourseId,
        'section_id'      => $reinfSecId,
        'title'           => 'Rotational Practice Set',
        'slug'            => "s5b-reinf-l1-{$uid}",
        'media_provider'  => 'local_fixture',
        'media_reference' => 'sample_lecture.mp4',
        'duration_seconds'=> 88,
        'status'          => 'published',
    ]);

    assertSlice5B($physCourseId > 0 && $chemCourseId > 0 && $reinforceCourseId > 0, 'Seeded disposable Physics, Chemistry, and REINFORCE courses');

    // -------------------------------------------------------------------------
    // 3. Route Wiring, Shared RECONNECT Shell & RBAC Enforcement
    // -------------------------------------------------------------------------
    echo "\n--- 3. Route Wiring, Shared Shell & RBAC Enforcement ---\n";

    // Unauthenticated (401)
    wp_set_current_user(0);
    $unauthRest = $studentCtrl->getRevisitList(new \WP_REST_Request('GET', '/cnm-dashboard/v1/courses/revisit'));
    assertSlice5B($unauthRest->get_status() === 401 && ($unauthRest->get_data()['error'] ?? '') === 'session_expired', 'Unauthenticated GET /courses/revisit returns 401 session_expired');

    $unauthUndGet = new \WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/understanding");
    $unauthUndGet->set_param('id', $physLesson1Id);
    assertSlice5B($studentCtrl->getLessonUnderstanding($unauthUndGet)->get_status() === 401, 'Unauthenticated GET /understanding returns 401');

    $unauthUndPost = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/understanding");
    $unauthUndPost->set_param('id', $physLesson1Id);
    $unauthUndPost->set_param('state', 'still_unclear');
    assertSlice5B($studentCtrl->saveLessonUnderstanding($unauthUndPost)->get_status() === 401, 'Unauthenticated POST /understanding returns 401');

    $unauthWeb = invokeWebActionSlice5B(fn() => $studentCtrl->showRevisitListWeb());
    assertSlice5B($unauthWeb['status'] === 401, 'Unauthenticated Web /dashboard/courses/revisit returns 401');

    // Unentitled student (403)
    wp_set_current_user($studentUnentitled);
    $unentRest = $studentCtrl->getRevisitList(new \WP_REST_Request('GET', '/cnm-dashboard/v1/courses/revisit'));
    assertSlice5B($unentRest->get_status() === 403 && ($unentRest->get_data()['error'] ?? '') === 'access_removed', 'Unentitled student GET /courses/revisit returns 403 access_removed');

    $unentWeb = invokeWebActionSlice5B(fn() => $studentCtrl->showRevisitListWeb());
    assertSlice5B($unentWeb['status'] === 403, 'Unentitled student Web /dashboard/courses/revisit returns 403');

    // Cross-student read/write blocked (403)
    wp_set_current_user($studentEmpty);
    $crossReadReq = new \WP_REST_Request('GET', '/cnm-dashboard/v1/courses/revisit');
    $crossReadReq->set_param('student_id', $studentA);
    assertSlice5B($studentCtrl->getRevisitList($crossReadReq)->get_status() === 403, 'Cross-student GET /courses/revisit returns 403');

    $crossWriteReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/understanding");
    $crossWriteReq->set_param('id', $physLesson1Id);
    $crossWriteReq->set_param('student_id', $studentA);
    $crossWriteReq->set_param('state', 'still_unclear');
    assertSlice5B($studentCtrl->saveLessonUnderstanding($crossWriteReq)->get_status() === 403, 'Cross-student POST /understanding returns 403');

    // Empty List state & Shared RECONNECT Shell on Web route + ?view=revisit alias
    $_GET = [];
    $emptyRest = $studentCtrl->getRevisitList(new \WP_REST_Request('GET', '/cnm-dashboard/v1/courses/revisit'));
    $emptyRev = $emptyRest->get_data()['revisit'] ?? [];
    assertSlice5B(
        $emptyRest->get_status() === 200
        && ($emptyRev['state'] ?? '') === 'empty_list'
        && (int) ($emptyRev['total_unfiltered'] ?? -1) === 0
        && (int) ($emptyRev['filtered_count'] ?? -1) === 0,
        'Entitled student with 0 revisit items receives 200 with state = empty_list'
    );

    $emptyWeb = invokeWebActionSlice5B(fn() => $studentCtrl->showRevisitListWeb());
    assertSlice5B(
        $emptyWeb['status'] === 200
        && strpos($emptyWeb['html'], 'id="cnm-revisit-list-root"') !== false
        && strpos($emptyWeb['html'], 'data-revisit-state="empty_list"') !== false
        && strpos($emptyWeb['html'], 'id="cnm-reconnect-nav-revisit"') !== false
        && preg_match('/id="cnm-reconnect-nav-revisit"[^>]*aria-current="page"/', $emptyWeb['html']) === 1,
        'Web /dashboard/courses/revisit renders inside shared RECONNECT shell with My Revisit List nav item aria-current="page"'
    );

    $_GET = ['view' => 'revisit'];
    $aliasWeb = invokeWebActionSlice5B(fn() => $studentCtrl->showCatalogueWeb());
    $_GET = [];
    assertSlice5B($aliasWeb['status'] === 200 && strpos($aliasWeb['html'], 'id="cnm-revisit-list-root"') !== false, 'Alias /dashboard/courses?view=revisit delegates cleanly to My Revisit List');

    // -------------------------------------------------------------------------
    // 4. Authoritative Student Records: Saved, Still Unclear, Checks to Revisit
    // -------------------------------------------------------------------------
    echo "\n--- 4. Authoritative Student Records Across All 3 Categories ---\n";
    wp_set_current_user($studentA);

    // Seed academic records for studentA BEFORE revisit mutations to prove zero side effects
    $stuAScoreTemplate = $s96ScoreBefore;
    unset($stuAScoreTemplate['score_id']);
    $stuAScoreTemplate['student_id'] = $studentA;
    $stuAScoreTemplate['score_obtained'] = 142.50;
    $wpdb->insert("{$p}cnm_test_scores", $stuAScoreTemplate);
    $stuAScoreId = (int) $wpdb->insert_id;

    $wpdb->insert("{$p}cnm_universal_tool_states", [
        'student_id' => $studentA,
        'tool_type'  => 'rank_snapshot',
        'tool_key'   => 'default',
        'status'     => 'active',
        'progress'   => 50,
        'data'       => wp_json_encode(['ratings' => ['rotational_dynamics' => 'amber']]),
        'created_at' => '2026-11-01 10:00:00',
        'updated_at' => '2026-11-01 10:00:00',
    ]);
    $stuARankRowId = (int) $wpdb->insert_id;

    $wpdb->insert("{$p}cnm_universal_tool_states", [
        'student_id' => $studentA,
        'tool_type'  => 'power_planner',
        'tool_key'   => 'default',
        'status'     => 'active',
        'progress'   => 25,
        'data'       => wp_json_encode(['tasks' => [['id' => 1, 'title' => 'Revise Torque']]]),
        'created_at' => '2026-11-01 10:00:00',
        'updated_at' => '2026-11-01 10:00:00',
    ]);
    $stuAPlannerRowId = (int) $wpdb->insert_id;
    update_user_meta($studentA, 'cnm_student_xp', 480);

    // Seed private doubt draft on physLesson1Id (must NEVER leak into My Revisit List)
    $reqSaveDraft = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/doubt-drafts");
    $reqSaveDraft->set_url_params(['id' => (string) $physLesson1Id]);
    $reqSaveDraft->set_param('draft_uid', "dr_s5b_{$uid}");
    $reqSaveDraft->set_param('reference_type', 'video_moment');
    $reqSaveDraft->set_param('source_id', 't_25');
    $reqSaveDraft->set_param('source_title', 'Video moment at 00:25');
    $reqSaveDraft->set_param('source_context', 'Video moment at 00:25');
    $reqSaveDraft->set_param('timestamp_seconds', 25);
    $reqSaveDraft->set_param('title', 'Private Unsent Draft Title');
    $reqSaveDraft->set_param('context_note', 'PRIVATE_DOUBT_DRAFT_SECRET_XYZ_999');
    $doubtCtrl->saveLessonDraft($reqSaveDraft);

    // 4a. Save all 4 canonical bookmark types on Physics + 1 on Chemistry + 1 on REINFORCE (REINFORCE must be excluded)
    $bmVideo = $bmRepo->createBookmark(
        $studentA,
        $physLesson1Id,
        42,
        'COM Axis Derivation @ 00:42',
        LessonBookmarkRepository::packReferenceNote('video_moment', 'video_42', 42, 'Private student video note', ['source_title' => 'Parallel Axis Video']),
        "s5b_bm_vid_{$uid}",
        $physCourseId
    );
    $bmVisual = $bmRepo->createBookmark(
        $studentA,
        $physLesson1Id,
        0,
        'My Parallel Shift Diagram',
        LessonBookmarkRepository::packReferenceNote('concept_visual', 'vis_parallel', 0, 'Check d perpendicular distance', ['source_title' => 'Parallel Axis Geometry Diagram']),
        "s5b_bm_vis_{$uid}",
        $physCourseId
    );
    $bmVisRemovable = $bmRepo->createBookmark(
        $studentA,
        $physLesson1Id,
        0,
        'Saved Removable Diagram',
        LessonBookmarkRepository::packReferenceNote('concept_visual', 'vis_temp_avail', 0, null, ['source_title' => 'Temporary Torque Axis Diagram']),
        "s5b_bm_visrem_{$uid}",
        $physCourseId
    );
    $bmFormula = $bmRepo->createBookmark(
        $studentA,
        $physLesson1Id,
        0,
        'Parallel Axis Equation',
        LessonBookmarkRepository::packReferenceNote('formula_resource', 'formula_0', 0, null, ['source_title' => 'Parallel Axis Theorem']),
        "s5b_bm_frm_{$uid}",
        $physCourseId
    );
    $bmHandbook = $bmRepo->createBookmark(
        $studentA,
        $physLesson1Id,
        0,
        'COM Minimum Inertia Note',
        LessonBookmarkRepository::packReferenceNote('handbook_section', 'sec_parallel_axis', 0, null, ['source_title' => 'Parallel Axis Proof & Conditions']),
        "s5b_bm_hb_{$uid}",
        $physCourseId
    );
    $bmChemVid = $bmRepo->createBookmark(
        $studentA,
        $chemLesson1Id,
        19,
        'Spontaneity Sign Rule @ 00:19',
        null,
        "s5b_bm_chem_{$uid}",
        $chemCourseId
    );
    // REINFORCE bookmark (must NOT appear in RECONNECT My Revisit List)
    $bmRepo->createBookmark(
        $studentA,
        $reinfLessonId,
        15,
        'REINFORCE Practice Timestamp',
        null,
        "s5b_bm_reinf_{$uid}",
        $reinforceCourseId
    );

    // 4b. Checkpoints:
    // - Physics Lesson 3 checkpoint: Attempt #1 scores 1/2 (50%, missed Q2), then Practice Retry Attempt #2 scores 2/2 (100%)
    $chk3QIds = array_map(fn($q) => (int) $q['id'], $physChk3Questions);
    $att1Start = $chkRepo->getOrCreateAttempt($studentA, $physChk3Id, false);
    $reqChk3A1 = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/checkpoints/{$physChk3Id}/submit");
    $reqChk3A1->set_url_params(['id' => $physChk3Id]);
    $reqChk3A1->set_body_params([
        'action_id'      => "s5b_chk3_a1_{$uid}",
        'answers'        => [
            $chk3QIds[0] => 'A', // Correct
            $chk3QIds[1] => 'A', // Incorrect (correct is B)
        ],
        'attempt_number' => (int) $att1Start['attempt_number'],
        'student_id'     => $studentA,
    ]);
    $att1Res = $studentCtrl->submitCheckpoint($reqChk3A1)->get_data();
    $att1Submit = $att1Res['attempt'] ?? $att1Res;
    assertSlice5B((int) ($att1Submit['correct_count'] ?? 0) === 1 && (int) ($att1Submit['incorrect_count'] ?? 0) === 1, 'Physics checkpoint Attempt #1 recorded 1/2 (50%)');

    // Practice Retry Attempt #2 after feedback: scores 2/2 (100%)
    $att2Start = $chkRepo->getOrCreateAttempt($studentA, $physChk3Id, true);
    $reqChk3A2 = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/checkpoints/{$physChk3Id}/submit");
    $reqChk3A2->set_url_params(['id' => $physChk3Id]);
    $reqChk3A2->set_body_params([
        'action_id'      => "s5b_chk3_a2_{$uid}",
        'answers'        => [
            $chk3QIds[0] => 'A',
            $chk3QIds[1] => 'B',
        ],
        'attempt_number' => (int) $att2Start['attempt_number'],
        'student_id'     => $studentA,
    ]);
    $att2Res = $studentCtrl->submitCheckpoint($reqChk3A2)->get_data();
    $att2Submit = $att2Res['attempt'] ?? $att2Res;
    assertSlice5B((int) ($att2Submit['correct_count'] ?? 0) === 2 && (int) $att2Start['attempt_number'] === 2, 'Physics checkpoint Practice Retry Attempt #2 recorded 2/2 (100%)');

    // Chemistry Lesson 1 checkpoint: Attempt #1 scores 1/1 (100%, passed, 0 missed) -> should NOT be in Checks to revisit
    $chemQIds = array_map(fn($q) => (int) $q['id'], $chemChk1Questions);
    $chemAtt1 = $chkRepo->getOrCreateAttempt($studentA, $chemChk1Id, false);
    $reqChemA1 = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/checkpoints/{$chemChk1Id}/submit");
    $reqChemA1->set_url_params(['id' => $chemChk1Id]);
    $reqChemA1->set_body_params([
        'action_id'      => "s5b_chem_a1_{$uid}",
        'answers'        => [$chemQIds[0] => 'A'],
        'attempt_number' => (int) $chemAtt1['attempt_number'],
        'student_id'     => $studentA,
    ]);
    $studentCtrl->submitCheckpoint($reqChemA1);

    // BEFORE any self-report: verify Physics Lesson 3 (50% check score) and Physics Lesson 1 (5 saved bookmarks) are NOT in `Still unclear`!
    $preUnclearRes = $studentCtrl->getRevisitList(new \WP_REST_Request('GET', '/cnm-dashboard/v1/courses/revisit'));
    $preUnclearPayload = $preUnclearRes->get_data()['revisit'] ?? [];
    assertSlice5B(
        (int) ($preUnclearPayload['unfiltered_category_counts']['unclear'] ?? -1) === 0,
        'Still unclear is NEVER inferred from low checkpoint scores (50%) or saved bookmarks (count = 0 before explicit self-report)'
    );

    // 4c. Explicit Student Understanding Self-Reports:
    // Lesson 1: explicit `still_unclear` via POST /courses/lessons/{id}/understanding + idempotency + 409 conflict
    $undActionId = "s5b_und_l1_{$uid}";
    $undPost1 = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/understanding");
    $undPost1->set_param('id', $physLesson1Id);
    $undPost1->set_param('state', 'still_unclear');
    $undPost1->set_param('note', 'Private student confusion note about d²');
    $undPost1->set_param('action_id', $undActionId);
    $undRes1 = $studentCtrl->saveLessonUnderstanding($undPost1);
    assertSlice5B(
        $undRes1->get_status() === 200
        && empty($undRes1->get_data()['idempotent_replay'])
        && ($undRes1->get_data()['understanding']['state'] ?? '') === 'still_unclear',
        'POST /understanding marks Physics Lesson 1 as still_unclear'
    );

    // Idempotent replay with identical action_id & payload
    $undReplayRes = $studentCtrl->saveLessonUnderstanding($undPost1);
    assertSlice5B(
        $undReplayRes->get_status() === 200 && !empty($undReplayRes->get_data()['idempotent_replay']),
        'Identical action_id replay on POST /understanding returns 200 with idempotent_replay = true'
    );

    // Payload conflict with same action_id -> 409
    $undConflictReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/understanding");
    $undConflictReq->set_param('id', $physLesson1Id);
    $undConflictReq->set_param('state', 'clear_to_me');
    $undConflictReq->set_param('action_id', $undActionId);
    $undConflictRes = $studentCtrl->saveLessonUnderstanding($undConflictReq);
    assertSlice5B($undConflictRes->get_status() === 409, 'Reusing understanding action_id with different state returns 409 conflict');

    // Lesson 2: Predict -> Explore -> Explain -> Reflection ('needed_key_points')
    $predReq2 = new \WP_REST_Request('POST', "/courses/lessons/{$physLesson2Id}/exploration/predict");
    $predReq2->set_url_params(['id' => $physLesson2Id]);
    $predReq2->set_body_params(['prediction_choice' => 'B', 'action_id' => "s5b_pred_{$uid}"]);
    $studentCtrl->saveExplorationPrediction($predReq2);

    $modReq2 = new \WP_REST_Request('POST', "/courses/lessons/{$physLesson2Id}/exploration/explore");
    $modReq2->set_url_params(['id' => $physLesson2Id]);
    $modReq2->set_body_params(['distance_r' => 0.80, 'continue_to_explain' => true, 'client_seq' => 1, 'action_id' => "s5b_mod_{$uid}"]);
    $studentCtrl->saveExplorationModel($modReq2);

    $expReq2 = new \WP_REST_Request('POST', "/courses/lessons/{$physLesson2Id}/exploration/explain");
    $expReq2->set_url_params(['id' => $physLesson2Id]);
    $expReq2->set_body_params(['explanation_text' => 'Moment of inertia grows as r squared.', 'action_id' => "s5b_exp_{$uid}"]);
    $studentCtrl->saveExplorationExplanation($expReq2);

    $refReq2 = new \WP_REST_Request('POST', "/courses/lessons/{$physLesson2Id}/exploration/reflect");
    $refReq2->set_url_params(['id' => $physLesson2Id]);
    $refReq2->set_body_params([
        'comparison_choice' => 'needed_key_points',
        'skipped'           => false,
        'reflection_note'   => 'Private reflection note on rolling',
        'action_id'         => "s5b_ref_{$uid}",
    ]);
    $studentCtrl->saveExplorationReflection($refReq2);

    // -------------------------------------------------------------------------
    // 5. Verify Full Revisit List Payload, Deep Links, Separation & Zero Writes on GET
    // -------------------------------------------------------------------------
    echo "\n--- 5. Full Revisit List Payload, Deep Links, First-Attempt Separation & Read Purity ---\n";

    $writeQueriesOnGet = [];
    $sqlWriteDetector = function (string $sql) use (&$writeQueriesOnGet): string {
        if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|TRUNCATE)\b/i', $sql)) {
            $writeQueriesOnGet[] = $sql;
        }
        return $sql;
    };
    add_filter('query', $sqlWriteDetector);
    $fullRes = $studentCtrl->getRevisitList(new \WP_REST_Request('GET', '/cnm-dashboard/v1/courses/revisit'));
    $_GET = [];
    $fullWeb = invokeWebActionSlice5B(fn() => $studentCtrl->showRevisitListWeb());
    remove_filter('query', $sqlWriteDetector);

    assertSlice5B(count($writeQueriesOnGet) === 0, 'GET /courses/revisit and Web /dashboard/courses/revisit perform zero database writes');

    $rev = $fullRes->get_data()['revisit'] ?? [];
    $counts = $rev['unfiltered_category_counts'] ?? [];
    // Expected:
    // - Saved: 5 Physics + 1 Chemistry = 6 (REINFORCE bookmark excluded!)
    // - Still unclear: 2 Physics (Lesson 1 explicit self-report + Lesson 2 exploration reflection)
    // - Checks to revisit: 1 Physics (Lesson 3 check with 1/2 first attempt; Chemistry 1/1 passed check excluded!)
    // Total = 9
    assertSlice5B((int) ($counts['saved'] ?? -1) === 6, 'Saved count = 6 (all 4 RECONNECT reference types included; REINFORCE excluded)');
    assertSlice5B((int) ($counts['unclear'] ?? -1) === 2, 'Still unclear count = 2 (explicit lesson self-report + exploration reflection)');
    assertSlice5B((int) ($counts['checks'] ?? -1) === 1, 'Checks to revisit count = 1 (missed check included; 100% passed Chemistry check excluded)');
    assertSlice5B((int) ($rev['total_unfiltered'] ?? -1) === 9, 'Total unfiltered revisit items = 9');

    // Verify private doubt draft never appears anywhere in JSON or HTML
    $serializedJson = wp_json_encode($rev);
    assertSlice5B(
        strpos((string) $serializedJson, 'PRIVATE_DOUBT_DRAFT_SECRET_XYZ_999') === false
        && strpos($fullWeb['html'], 'PRIVATE_DOUBT_DRAFT_SECRET_XYZ_999') === false
        && strpos((string) $serializedJson, 'Private Unsent Draft Title') === false,
        'Private doubt drafts (reconnect_doubt_drafts) never leak into My Revisit List JSON or HTML'
    );

    // Verify deep links for all 4 Saved types + Unclear + Checks
    $byCanonical = [];
    foreach ($rev['all_items'] ?? [] as $it) {
        $byCanonical[$it['canonical_key']] = $it;
    }

    $vidCard = $byCanonical['bm:' . $physLesson1Id . ':' . $bmVideo['resource_key']] ?? null;
    $visCard = $byCanonical['bm:' . $physLesson1Id . ':' . $bmVisual['resource_key']] ?? null;
    $frmCard = $byCanonical['bm:' . $physLesson1Id . ':' . $bmFormula['resource_key']] ?? null;
    $hbCard  = $byCanonical['bm:' . $physLesson1Id . ':' . $bmHandbook['resource_key']] ?? null;
    $unc1Card = $byCanonical['unclear:' . $physLesson1Id] ?? null;
    $unc2Card = $byCanonical['unclear:' . $physLesson2Id] ?? null;
    $chk3Card = $byCanonical['chk:' . $physChk3Id] ?? null;

    assertSlice5B($vidCard && strpos((string) $vidCard['open_url'], 't=42') !== false && strpos((string) $vidCard['reason_text'], 'personal reference') !== false, 'Saved video moment deep-links to ?t=42 and states personal reference');
    assertSlice5B($visCard && strpos((string) $visCard['open_url'], 'tab=visuals') !== false && strpos((string) $visCard['open_url'], 'visual_id=vis_parallel') !== false, 'Saved concept visual deep-links to ?tab=visuals&visual_id=vis_parallel');
    assertSlice5B($frmCard && strpos((string) $frmCard['open_url'], 'tab=formula-chart') !== false && strpos((string) $frmCard['open_url'], 'formula_id=formula_0') !== false && strpos((string) $frmCard['open_url'], '#formula-card-formula_0') !== false, 'Saved formula reference deep-links to ?tab=formula-chart&formula_id=formula_0#formula-card-formula_0');
    assertSlice5B($hbCard && strpos((string) $hbCard['open_url'], 'tab=handbook') !== false && strpos((string) $hbCard['open_url'], 'section_id=sec_parallel_axis') !== false && strpos((string) $hbCard['open_url'], '#hb-section-sec_parallel_axis') !== false, 'Saved handbook section deep-links to ?tab=handbook&section_id=sec_parallel_axis#hb-section-sec_parallel_axis');
    assertSlice5B($unc1Card && ($unc1Card['granularity_level'] ?? '') === 'lesson' && !empty($rev['curriculum_granularity_note']), 'Unmapped Still unclear lesson honestly reports lesson granularity with curriculum_granularity_note');
    assertSlice5B($unc2Card && strpos((string) $unc2Card['open_url'], 'tab=explore') !== false, 'Predict & Explore reflection Still unclear item deep-links to ?tab=explore');

    // Verify Check to revisit keeps First Attempt (1/2, 50%) separate from Practice Retry (2/2, 100%) and has no fake due date before scheduling
    assertSlice5B(
        $chk3Card !== null
        && (int) ($chk3Card['first_attempt']['correct_count'] ?? -1) === 1
        && (int) ($chk3Card['first_attempt']['total_questions'] ?? -1) === 2
        && (float) ($chk3Card['first_attempt']['score_percentage'] ?? -1) === 50.0
        && (int) ($chk3Card['practice_retries_count'] ?? -1) === 1
        && (int) ($chk3Card['latest_practice_retry']['correct_count'] ?? -1) === 2
        && empty($chk3Card['revision_schedule']['is_scheduled'])
        && ($chk3Card['revision_schedule']['next_review_date'] ?? null) === null
        && strpos((string) $chk3Card['open_url'], 'tab=checkpoint') !== false
        && strpos((string) $chk3Card['open_url'], 'attempt=1') !== false
        && strpos((string) $chk3Card['open_url'], '#checkpoint-q-' . $chk3QIds[1]) !== false,
        'Checks to revisit keeps first_attempt (1/2) separate from practice_after_feedback (2/2), invents no due date when unscheduled, and links to attempt=1#checkpoint-q-{missedId}'
    );

    // Schedule missed question in ReviewQueueRepository and verify real Asia/Kolkata schedule surfaces
    $rqItem = $rqRepo->createItem($studentA, [
        'item_uid'      => "rq_chk_{$studentA}_{$physChk3Id}_q{$chk3QIds[1]}_v1",
        'concept_title' => 'Angular Momentum Conservation',
        'subject'       => 'Physics',
        'recall_prompt' => 'What happens to ω when I halves?',
    ]);
    $afterSchedRev = $studentCtrl->getRevisitList(new \WP_REST_Request('GET', '/cnm-dashboard/v1/courses/revisit'))->get_data()['revisit'] ?? [];
    $schedChkCard = null;
    foreach ($afterSchedRev['all_items'] ?? [] as $it) {
        if (($it['canonical_key'] ?? '') === 'chk:' . $physChk3Id) {
            $schedChkCard = $it;
            break;
        }
    }
    assertSlice5B(
        $schedChkCard !== null
        && !empty($schedChkCard['revision_schedule']['is_scheduled'])
        && ($schedChkCard['revision_schedule']['next_review_date'] ?? '') === ($rqItem['next_review_date'] ?? '')
        && ($schedChkCard['revision_schedule']['relative_label'] ?? '') === 'Due Tomorrow',
        'Scheduled missed check question surfaces real ReviewQueueRepository next_review_date and "Due Tomorrow" label'
    );

    // -------------------------------------------------------------------------
    // 6. Category + Subject Filtering, No Filter Matches & Query Failure State
    // -------------------------------------------------------------------------
    echo "\n--- 6. Filtering, No Filter Matches & Test-Harness Query Failure ---\n";

    $chemSavedReq = new \WP_REST_Request('GET', '/cnm-dashboard/v1/courses/revisit');
    $chemSavedReq->set_param('category', 'saved');
    $chemSavedReq->set_param('subject', 'chemistry');
    $chemSavedRev = $studentCtrl->getRevisitList($chemSavedReq)->get_data()['revisit'] ?? [];
    assertSlice5B(
        ($chemSavedRev['state'] ?? '') === 'ready'
        && (int) ($chemSavedRev['filtered_count'] ?? -1) === 1
        && ($chemSavedRev['items'][0]['subject_key'] ?? '') === 'chemistry',
        'Filtering category=saved&subject=chemistry returns 1 Chemistry saved moment'
    );

    $noMatchReq = new \WP_REST_Request('GET', '/cnm-dashboard/v1/courses/revisit');
    $noMatchReq->set_param('category', 'unclear');
    $noMatchReq->set_param('subject', 'chemistry');
    $noMatchRev = $studentCtrl->getRevisitList($noMatchReq)->get_data()['revisit'] ?? [];
    assertSlice5B(
        ($noMatchRev['state'] ?? '') === 'no_matches'
        && (int) ($noMatchRev['filtered_count'] ?? -1) === 0
        && (int) ($noMatchRev['total_unfiltered'] ?? 0) === 9,
        'Filtering category=unclear&subject=chemistry distinguishes state = no_matches (total_unfiltered = 9, filtered_count = 0)'
    );

    // Test-harness SQL failure on GET /courses/revisit and GET /understanding
    $failRevisitSql = function (string $sql) use ($p): string {
        if (strpos($sql, "{$p}cnm_lesson_bookmarks") !== false && strpos($sql, 'LEFT JOIN') !== false) {
            return "SELECT * FROM {$p}cnm_nonexistent_revisit_broken_table";
        }
        return $sql;
    };
    $wpdb->suppress_errors(true);
    add_filter('query', $failRevisitSql);
    $errRevRes = $studentCtrl->getRevisitList($chemSavedReq);
    $_GET = ['category' => 'saved', 'subject' => 'chemistry'];
    $errRevWeb = invokeWebActionSlice5B(fn() => $studentCtrl->showRevisitListWeb());
    $_GET = [];
    remove_filter('query', $failRevisitSql);

    $failUndSql = function (string $sql) use ($p): string {
        if (strpos($sql, "{$p}cnm_universal_tool_states") !== false && strpos($sql, 'reconnect_explorations') !== false) {
            return "SELECT * FROM {$p}cnm_nonexistent_und_broken_table";
        }
        return $sql;
    };
    add_filter('query', $failUndSql);
    $undGetReq = new \WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/understanding");
    $undGetReq->set_param('id', $physLesson1Id);
    $errUndRes = $studentCtrl->getLessonUnderstanding($undGetReq);
    remove_filter('query', $failUndSql);
    $wpdb->suppress_errors(false);

    assertSlice5B(
        $errRevRes->get_status() === 500
        && ($errRevRes->get_data()['state'] ?? '') === 'query_failure'
        && strpos((string) wp_json_encode($errRevRes->get_data()), 'cnm_nonexistent') === false,
        'DB query failure on GET /courses/revisit returns sanitized 500 with state = query_failure'
    );
    assertSlice5B(
        $errRevWeb['status'] === 200
        && strpos($errRevWeb['html'], 'data-revisit-status="query_failure"') !== false
        && strpos($errRevWeb['html'], 'data-active-category="saved"') !== false
        && strpos($errRevWeb['html'], 'data-active-subject="chemistry"') !== false,
        'Web /dashboard/courses/revisit preserves active category and subject on query_failure'
    );
    assertSlice5B($errUndRes->get_status() === 500, 'DB query failure on GET /understanding returns sanitized 500 (never confirms absent state)');

    // -------------------------------------------------------------------------
    // 7. Parent Privacy Redaction & Write Denial
    // -------------------------------------------------------------------------
    echo "\n--- 7. Parent Read-Only Privacy Redaction & Write Denial ---\n";
    wp_set_current_user($parentUser);

    $parentReadReq = new \WP_REST_Request('GET', '/cnm-dashboard/v1/courses/revisit');
    $parentReadReq->set_param('student_id', $studentA);
    $parentReadRes = $studentCtrl->getRevisitList($parentReadReq);
    $parentRev = $parentReadRes->get_data()['revisit'] ?? [];
    $parentJson = (string) wp_json_encode($parentRev);

    assertSlice5B(
        $parentReadRes->get_status() === 200
        && !empty($parentRev['is_parent_viewer'])
        && strpos($parentJson, 'Private student video note') === false
        && strpos($parentJson, 'Private student confusion note') === false
        && strpos($parentJson, 'Private reflection note on rolling') === false
        && strpos($parentJson, '[Private to student]') !== false,
        'Parent GET /courses/revisit succeeds read-only with private bookmark & understanding notes redacted as [Private to student]'
    );

    $parentWriteUnd = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/understanding");
    $parentWriteUnd->set_param('id', $physLesson1Id);
    $parentWriteUnd->set_param('student_id', $studentA);
    $parentWriteUnd->set_param('state', 'clear_to_me');
    assertSlice5B($studentCtrl->saveLessonUnderstanding($parentWriteUnd)->get_status() === 403, 'Parent POST /understanding is rejected with 403');

    $parentDelBm = new \WP_REST_Request('DELETE', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/bookmarks/{$bmVideo['id']}");
    $parentDelBm->set_param('id', $physLesson1Id);
    $parentDelBm->set_param('bookmarkId', (int) $bmVideo['id']);
    $parentDelBm->set_param('student_id', $studentA);
    assertSlice5B($studentCtrl->deleteBookmark($parentDelBm)->get_status() === 403, 'Parent DELETE /bookmarks/{id} is rejected with 403');

    // -------------------------------------------------------------------------
    // 8. Unavailable Source Preservation, Owner Label-Edit/Delete & Clear Update
    // -------------------------------------------------------------------------
    echo "\n--- 8. Unavailable Source Preservation & Academic Invariant Non-Interference ---\n";
    wp_set_current_user($studentA);

    // 8a. Delete the removable visual file on disk -> bookmark stays visible with is_source_unavailable = true
    @unlink($visDir . '/' . $visRemovableFilename);
    $afterVisMissing = $studentCtrl->getRevisitList(new \WP_REST_Request('GET', '/cnm-dashboard/v1/courses/revisit'))->get_data()['revisit'] ?? [];
    $remCard = null;
    foreach ($afterVisMissing['all_items'] ?? [] as $it) {
        if ((int) ($it['bookmark_id'] ?? 0) === (int) $bmVisRemovable['id']) {
            $remCard = $it;
            break;
        }
    }
    assertSlice5B(
        $remCard !== null
        && !empty($remCard['is_source_unavailable'])
        && empty($remCard['can_open'])
        && ($remCard['source_status'] ?? '') === 'unavailable',
        'Missing visual file marks saved reference is_source_unavailable = true while keeping it visible'
    );

    // 8b. Unpublish Chemistry Lesson 1 while student remains entitled -> Chemistry bookmark remains visible AND owner can edit label & remove it!
    $wpdb->update("{$p}cnm_course_lessons", ['status' => 'draft'], ['id' => $chemLesson1Id]);
    $afterLessonUnpub = $studentCtrl->getRevisitList(new \WP_REST_Request('GET', '/cnm-dashboard/v1/courses/revisit'))->get_data()['revisit'] ?? [];
    $unpubChemCard = null;
    foreach ($afterLessonUnpub['all_items'] ?? [] as $it) {
        if ((int) ($it['bookmark_id'] ?? 0) === (int) $bmChemVid['id']) {
            $unpubChemCard = $it;
            break;
        }
    }
    assertSlice5B(
        $unpubChemCard !== null
        && !empty($unpubChemCard['is_source_unavailable'])
        && empty($unpubChemCard['can_open'])
        && ($unpubChemCard['lesson_fallback_url'] ?? null) === null,
        'Unpublished lesson keeps student-owned saved bookmark visible with is_source_unavailable = true and can_open = false'
    );

    $updUnpubReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$chemLesson1Id}/bookmarks/{$bmChemVid['id']}");
    $updUnpubReq->set_param('id', $chemLesson1Id);
    $updUnpubReq->set_param('bookmarkId', (int) $bmChemVid['id']);
    $updUnpubReq->set_param('title', 'Renamed Chemistry Moment');
    $updUnpubRes = $studentCtrl->updateBookmark($updUnpubReq);
    assertSlice5B(
        $updUnpubRes->get_status() === 200 && ($updUnpubRes->get_data()['bookmark']['title'] ?? '') === 'Renamed Chemistry Moment',
        'Student owner can update personal bookmark label even when source lesson became unpublished'
    );

    $delUnpubReq = new \WP_REST_Request('DELETE', "/cnm-dashboard/v1/courses/lessons/{$chemLesson1Id}/bookmarks/{$bmChemVid['id']}");
    $delUnpubReq->set_param('id', $chemLesson1Id);
    $delUnpubReq->set_param('bookmarkId', (int) $bmChemVid['id']);
    $delUnpubRes = $studentCtrl->deleteBookmark($delUnpubReq);
    assertSlice5B($delUnpubRes->get_status() === 200 && !empty($delUnpubRes->get_data()['success']), 'Student owner can remove their saved bookmark even when source lesson became unpublished');

    // 8c. Clear Physics Lesson 1 understanding (`clear_to_me`) -> leaves `Still unclear` while keeping Lesson 2 intact
    $clearL1Req = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/understanding");
    $clearL1Req->set_param('id', $physLesson1Id);
    $clearL1Req->set_param('state', 'clear_to_me');
    $clearL1Req->set_param('action_id', "s5b_clear_l1_{$uid}");
    $clearL1Res = $studentCtrl->saveLessonUnderstanding($clearL1Req);
    assertSlice5B($clearL1Res->get_status() === 200 && ($clearL1Res->get_data()['understanding']['state'] ?? '') === 'clear_to_me', 'Marking Physics Lesson 1 Clear to me succeeds');

    $afterClearRev = $studentCtrl->getRevisitList(new \WP_REST_Request('GET', '/cnm-dashboard/v1/courses/revisit'))->get_data()['revisit'] ?? [];
    assertSlice5B((int) ($afterClearRev['unfiltered_category_counts']['unclear'] ?? -1) === 1, 'After marking Lesson 1 Clear to me, Still unclear count decrements from 2 to 1');

    // 8c-ii. RF-5B-06 & RF-5B-07 Regressions: Reconciliation Receipt Privacy + Historical Clear-to-me Supersedence
    $privMarker = "STRICTLY_PRIVATE_CONFUSION_NOTE_{$uid}";
    $histClearActionId = "s5b_hist_clear_{$uid}";
    $newerUnclearActionId = "s5b_newer_unclear_{$uid}";

    // Record historical Clear to me receipt with private note, then immediately supersede with a newer Still unclear report
    $histClearReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/understanding");
    $histClearReq->set_param('id', $physLesson1Id);
    $histClearReq->set_param('state', 'clear_to_me');
    $histClearReq->set_param('note', $privMarker);
    $histClearReq->set_param('action_id', $histClearActionId);
    $histClearRes = $studentCtrl->saveLessonUnderstanding($histClearReq);
    assertSlice5B($histClearRes->get_status() === 200, 'RF-5B-06/07 setup: historical Clear to me with private note recorded');

    $newerUnclearReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/understanding");
    $newerUnclearReq->set_param('id', $physLesson1Id);
    $newerUnclearReq->set_param('state', 'still_unclear');
    $newerUnclearReq->set_param('note', $privMarker);
    $newerUnclearReq->set_param('action_id', $newerUnclearActionId);
    $newerUnclearRes = $studentCtrl->saveLessonUnderstanding($newerUnclearReq);
    assertSlice5B(
        $newerUnclearRes->get_status() === 200 && ($newerUnclearRes->get_data()['understanding']['state'] ?? '') === 'still_unclear',
        'RF-5B-07 setup: newer Still unclear report recorded immediately after Clear to me'
    );

    // Student reconciliation of historical Clear to me receipt: no private note in reconciled_action.payload + superseded = true
    $stuRecHistReq = new \WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/understanding");
    $stuRecHistReq->set_param('id', $physLesson1Id);
    $stuRecHistReq->set_param('reconcile_action_id', $histClearActionId);
    $stuRecHistRes = $studentCtrl->getLessonUnderstanding($stuRecHistReq);
    $stuRecHistUnd = $stuRecHistRes->get_data()['understanding'] ?? [];
    $stuRecHistObj = $stuRecHistUnd['reconciled_action'] ?? [];
    $stuRecHistPayloadJson = (string) wp_json_encode($stuRecHistObj);

    assertSlice5B(
        strpos($stuRecHistPayloadJson, $privMarker) === false
        && !array_key_exists('note', (array) ($stuRecHistObj['payload'] ?? [])),
        'RF-5B-06: Student reconciliation receipt payload strips all private student free-text notes'
    );
    assertSlice5B(
        ($stuRecHistUnd['state'] ?? '') === 'still_unclear'
        && !empty($stuRecHistObj['reconciled'])
        && !empty($stuRecHistObj['superseded'])
        && ($stuRecHistObj['is_current'] ?? true) === false
        && ($stuRecHistObj['status'] ?? '') === 'superseded'
        && ($stuRecHistObj['recorded_state'] ?? '') === 'clear_to_me'
        && ($stuRecHistObj['current_state'] ?? '') === 'still_unclear',
        'RF-5B-07: Historical Clear to me receipt reports superseded=true / is_current=false while keeping authoritative state=still_unclear'
    );

    // Student probing non-understanding receipt (e.g. explanation receipt on Lesson 2) via /understanding exposes zero private text
    $stuProbeExpReq = new \WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$physLesson2Id}/understanding");
    $stuProbeExpReq->set_param('id', $physLesson2Id);
    $stuProbeExpReq->set_param('reconcile_action_id', "s5b_exp_{$uid}");
    $stuProbeExpData = $studentCtrl->getLessonUnderstanding($stuProbeExpReq)->get_data();
    assertSlice5B(
        empty($stuProbeExpData['understanding']['reconciled_action']['found'])
        && strpos((string) wp_json_encode($stuProbeExpData), 'Moment of inertia grows') === false,
        'RF-5B-06: Probing explanation action_id on GET /understanding returns not_found and zero explanation text'
    );

    // Parent caller reconciliation probe on both /understanding and /exploration exposes zero private text and null reconciled_action / action_id
    wp_set_current_user($parentUser);
    $parUndProbeReq = new \WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/understanding");
    $parUndProbeReq->set_param('id', $physLesson1Id);
    $parUndProbeReq->set_param('student_id', $studentA);
    $parUndProbeReq->set_param('reconcile_action_id', $histClearActionId);
    $parUndProbeRes = $studentCtrl->getLessonUnderstanding($parUndProbeReq);
    $parUndProbeData = $parUndProbeRes->get_data();
    $parUndProbeJson = (string) wp_json_encode($parUndProbeData);
    assertSlice5B(
        $parUndProbeRes->get_status() === 200
        && ($parUndProbeData['understanding']['note'] ?? '') === '[Private to student]'
        && array_key_exists('action_id', (array) ($parUndProbeData['understanding'] ?? []))
        && $parUndProbeData['understanding']['action_id'] === null
        && array_key_exists('reconciled_action', (array) ($parUndProbeData['understanding'] ?? []))
        && $parUndProbeData['understanding']['reconciled_action'] === null
        && strpos($parUndProbeJson, $privMarker) === false,
        'RF-5B-06: Parent GET /understanding redacts note, hides action_id and reconciled_action, and leaks zero private text'
    );

    $parExpProbeReq = new \WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$physLesson2Id}/exploration");
    $parExpProbeReq->set_url_params(['id' => $physLesson2Id]);
    $parExpProbeReq->set_param('student_id', $studentA);
    $parExpProbeReq->set_param('action_id', "s5b_ref_{$uid}");
    $parExpProbeRes = $studentCtrl->getLessonExploration($parExpProbeReq);
    $parExpProbeData = $parExpProbeRes->get_data();
    $parExpProbeJson = (string) wp_json_encode($parExpProbeData);
    assertSlice5B(
        $parExpProbeRes->get_status() === 200
        && array_key_exists('reconciled_action', (array) $parExpProbeData)
        && $parExpProbeData['reconciled_action'] === null
        && strpos($parExpProbeJson, 'Private reflection note') === false
        && strpos($parExpProbeJson, 'Moment of inertia grows') === false,
        'RF-5B-06: Parent GET /exploration hides reconciled_action and leaks zero private reflection or explanation text'
    );
    wp_set_current_user($studentA);

    // Idempotent POST replay of historical Clear to me receipt MUST NOT overwrite newer Still unclear state
    $replayHistClearReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/understanding");
    $replayHistClearReq->set_param('id', $physLesson1Id);
    $replayHistClearReq->set_param('state', 'clear_to_me');
    $replayHistClearReq->set_param('note', $privMarker);
    $replayHistClearReq->set_param('action_id', $histClearActionId);
    $replayHistClearRes = $studentCtrl->saveLessonUnderstanding($replayHistClearReq);
    $replayHistClearData = $replayHistClearRes->get_data();
    assertSlice5B(
        $replayHistClearRes->get_status() === 200
        && !empty($replayHistClearData['idempotent_replay'])
        && !empty($replayHistClearData['superseded'])
        && ($replayHistClearData['understanding']['state'] ?? '') === 'still_unclear'
        && strpos((string) wp_json_encode($replayHistClearData['understanding']['reconciled_action'] ?? []), $privMarker) === false,
        'RF-5B-07: Idempotent POST replay of historical Clear to me receipt preserves newer Still unclear state and flags superseded=true'
    );

    $revAfterSupersededReplay = $studentCtrl->getRevisitList(new \WP_REST_Request('GET', '/cnm-dashboard/v1/courses/revisit'))->get_data()['revisit'] ?? [];
    assertSlice5B(
        (int) ($revAfterSupersededReplay['unfiltered_category_counts']['unclear'] ?? -1) === 2,
        'RF-5B-07: Newer Still unclear item remains in My Revisit List after reconciling/replaying historical Clear to me receipt'
    );

    // Also verify reflection-based supersedence on Lesson 2 (Clear to me -> newer Predict & Explore reflection Still unclear)
    $l2HistClearReq = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson2Id}/understanding");
    $l2HistClearReq->set_param('id', $physLesson2Id);
    $l2HistClearReq->set_param('state', 'clear_to_me');
    $l2HistClearReq->set_param('action_id', "s5b_l2_hist_clear_{$uid}");
    $studentCtrl->saveLessonUnderstanding($l2HistClearReq);

    $l2NewerRefReq = new \WP_REST_Request('POST', "/courses/lessons/{$physLesson2Id}/exploration/reflect");
    $l2NewerRefReq->set_url_params(['id' => $physLesson2Id]);
    $l2NewerRefReq->set_body_params([
        'comparison_choice' => 'partially_captured',
        'skipped'           => false,
        'reflection_note'   => 'Private reflection confusion after revisit',
        'action_id'         => "s5b_l2_newer_ref_{$uid}",
    ]);
    $studentCtrl->saveExplorationReflection($l2NewerRefReq);

    $l2RecCheckReq = new \WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$physLesson2Id}/understanding");
    $l2RecCheckReq->set_param('id', $physLesson2Id);
    $l2RecCheckReq->set_param('reconcile_action_id', "s5b_l2_hist_clear_{$uid}");
    $l2RecCheckUnd = $studentCtrl->getLessonUnderstanding($l2RecCheckReq)->get_data()['understanding'] ?? [];
    assertSlice5B(
        ($l2RecCheckUnd['state'] ?? '') === 'still_unclear'
        && !empty($l2RecCheckUnd['reconciled_action']['superseded']),
        'RF-5B-07: Historical Clear to me receipt is superseded when student subsequently reports partial understanding in Predict & Explore'
    );

    // Restore Physics Lesson 1 to Clear to me so downstream assertions see unclear=1 (Lesson 2)
    $finalClearL1Req = new \WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$physLesson1Id}/understanding");
    $finalClearL1Req->set_param('id', $physLesson1Id);
    $finalClearL1Req->set_param('state', 'clear_to_me');
    $finalClearL1Req->set_param('action_id', "s5b_final_clear_l1_{$uid}");
    $studentCtrl->saveLessonUnderstanding($finalClearL1Req);

    // 8d. Verify zero academic side effects on studentA's check attempts, test scores, rank_snapshot, XP, and power_planner
    $stuAScoreAfter   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}cnm_test_scores WHERE score_id = %d", $stuAScoreId), ARRAY_A);
    $stuARankAfter    = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}cnm_universal_tool_states WHERE id = %d", $stuARankRowId), ARRAY_A);
    $stuAPlannerAfter = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}cnm_universal_tool_states WHERE id = %d", $stuAPlannerRowId), ARRAY_A);
    $stuAXpAfter      = (int) get_user_meta($studentA, 'cnm_student_xp', true);
    $chk3AttsAfter    = $wpdb->get_results($wpdb->prepare("SELECT attempt_number, score_percentage, correct_count FROM {$p}cnm_checkpoint_attempts WHERE student_id = %d AND checkpoint_id = %d ORDER BY attempt_number ASC", $studentA, $physChk3Id), ARRAY_A);

    assertSlice5B($stuAScoreAfter && abs((float) $stuAScoreAfter['score_obtained'] - 142.50) < 0.01, 'Bookmark & understanding updates never alter wp_cnm_test_scores');
    assertSlice5B($stuARankAfter && ($stuARankAfter['data'] ?? '') === '{"ratings":{"rotational_dynamics":"amber"}}' && ($stuARankAfter['updated_at'] ?? '') === '2026-11-01 10:00:00', 'Bookmark & understanding updates never alter rank_snapshot topic ratings');
    assertSlice5B($stuAPlannerAfter && ($stuAPlannerAfter['updated_at'] ?? '') === '2026-11-01 10:00:00', 'Bookmark & understanding updates never alter power_planner state');
    assertSlice5B($stuAXpAfter === 480, 'Bookmark & understanding updates never alter student XP');
    assertSlice5B(count($chk3AttsAfter) === 2 && (int) $chk3AttsAfter[0]['correct_count'] === 1 && (int) $chk3AttsAfter[1]['correct_count'] === 2, 'Bookmark & understanding updates never alter wp_cnm_checkpoint_attempts');

    // -------------------------------------------------------------------------
    // 9. Validated Return Context (`return_to=revisit`)
    // -------------------------------------------------------------------------
    echo "\n--- 9. Validated Return Context Restoration (`return_to=revisit`) ---\n";

    $lessonArr = $courseRepo->getLessonForStudent($physLesson1Id, $studentA, false);
    $revCtx = $studentCtrl->resolveValidatedLessonReturnContext($lessonArr, [
        'return_to'    => 'revisit',
        'rev_category' => 'saved',
        'rev_subject'  => 'physics',
        'rev_item'     => 'rev_saved_bm_' . $bmVisual['id'],
    ], false);

    assertSlice5B(
        ($revCtx['return_to'] ?? '') === 'revisit'
        && empty($revCtx['fallback_used'])
        && empty($revCtx['was_rejected'])
        && ($revCtx['primary_label'] ?? '') === 'Return to My Revisit List'
        && strpos((string) $revCtx['primary_url'], '/dashboard/courses/revisit') !== false
        && strpos((string) $revCtx['primary_url'], 'category=saved') !== false
        && strpos((string) $revCtx['primary_url'], 'subject=physics') !== false
        && strpos((string) $revCtx['primary_url'], 'item=rev_saved_bm_' . $bmVisual['id']) !== false,
        'return_to=revisit preserves category=saved, subject=physics, and item position onto /dashboard/courses/revisit'
    );

    $evilCtx = $studentCtrl->resolveValidatedLessonReturnContext($lessonArr, [
        'return_to'  => 'https://evil.example/revisit',
        'return_url' => 'https://evil.example/phish',
    ], false);
    assertSlice5B(($evilCtx['return_to'] ?? '') === 'chapter_map' && !empty($evilCtx['was_rejected']), 'External return_to / return_url values are rejected and fall back safely to chapter_map');

    // Render Lesson Player with return_to=revisit and verify <- Return to My Revisit List link + personal understanding card
    $_GET = [
        'return_to'    => 'revisit',
        'rev_category' => 'saved',
        'rev_subject'  => 'physics',
        'rev_item'     => 'rev_saved_bm_' . $bmVisual['id'],
    ];
    $lpWeb = invokeWebActionSlice5B(fn() => $studentCtrl->showLessonWeb(['id' => $physLesson1Id]));
    $_GET = [];
    assertSlice5B(
        $lpWeb['status'] === 200
        && strpos($lpWeb['html'], 'id="cnm-btn-return-to-revisit"') !== false
        && strpos($lpWeb['html'], 'id="cnm-lesson-understanding-card"') !== false
        && strpos($lpWeb['html'], 'data-understanding-state="clear_to_me"') !== false,
        'Lesson Player renders <- Return to My Revisit List and personal understanding card with current clear_to_me state'
    );

} finally {
    // -------------------------------------------------------------------------
    // 10. Disposable Fixture Cleanup & Post-Run Invariant Verification
    // -------------------------------------------------------------------------
    echo "\n--- 10. Cleanup & Post-Run Historical DB Invariant Verification ---\n";

    foreach ($createdVisualFiles as $vf) {
        if (is_file($vf)) {
            @unlink($vf);
        }
    }
    foreach ($createdCourseIds as $cid) {
        $chkIds = $wpdb->get_col($wpdb->prepare(
            "SELECT chk.id FROM {$p}cnm_checkpoints chk JOIN {$p}cnm_course_lessons l ON chk.lesson_id = l.id WHERE l.course_id = %d",
            $cid
        ));
        foreach ($chkIds as $ckId) {
            $wpdb->delete("{$p}cnm_checkpoint_questions", ['checkpoint_id' => (int) $ckId]);
            $wpdb->delete("{$p}cnm_checkpoint_attempts", ['checkpoint_id' => (int) $ckId]);
            $wpdb->delete("{$p}cnm_checkpoints", ['id' => (int) $ckId]);
            delete_option("cnm_checkpoint_meta_{$ckId}");
        }
        $lesIds = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$p}cnm_course_lessons WHERE course_id = %d", $cid));
        foreach ($lesIds as $lid) {
            $wpdb->delete("{$p}cnm_doubts", ['lesson_id' => (int) $lid]);
            delete_option("cnm_lesson_meta_{$lid}");
        }
        $courseRepo->deleteCourse((int) $cid);
    }
    foreach ($createdUserIds as $uId) {
        $wpdb->delete("{$p}cnm_parent_student_mappings", ['parent_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_parent_student_mappings", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_entitlements", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_lesson_bookmarks", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_universal_tool_states", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_universal_tool_history", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_checkpoint_attempts", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_review_items", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_test_scores", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_outbox_events", ['student_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_doubt_action_receipts", ['actor_id' => (int) $uId]);
        $wpdb->delete("{$p}cnm_doubts", ['student_id' => (int) $uId]);
        wp_delete_user((int) $uId);
    }
    // Clean any outbox/ledger rows tied to created checkpoints
    $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_courses WHERE slug LIKE %s", "s5b-course-%-{$uid}"));
}

$s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
$leftoverS5B   = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_courses WHERE slug LIKE %s", "s5b-course-%-{$uid}"));

assertSlice5B($s96ScoreAfter && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01, 'Post-check: Student 96 score row 167 remains 175.00');
assertSlice5B($s96ToolsAfter === 17, 'Post-check: Student 96 universal tool states count remains 17');
assertSlice5B($s95Row24After === $s95Row24Before, 'Post-check: Student 95 row 24 is 100% byte-identical');
assertSlice5B($rev336After === 2, 'Post-check: Founder review rows 336 and 337 remain intact');
assertSlice5B($leftoverS5B === 0, 'Post-check: Zero disposable s5b-course-* rows remain');

echo "\n====================================================================\n";
echo "  SLICE 5B BACKEND SUMMARY: {$passed} passed, {$failed} failed\n";
echo "====================================================================\n";

exit($failed > 0 ? 1 : 0);
