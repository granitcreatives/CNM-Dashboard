<?php
declare(strict_types=1);

/**
 * RECONNECT v1 Slice 5C Backend Integration Suite — REINFORCE Practice Handoff & Lesson-End States
 *
 * Verifies:
 * 1. Pre-run & post-run protected historical database invariants
 * 2. Canonical content linkage (explicit linked_practice_lesson_id vs shared sub_topic_id)
 *    and strict prohibition against matching by lesson/chapter titles or text
 * 3. Publication & entitlement gates for related practice (draft lesson, draft course,
 *    non-reinforce course, unentitled student)
 * 4. Separate records for video viewing, first-attempt concept check, and subsequent practice/retries
 * 5. Preserved independent first-attempt when worked solution is viewed (immutable Attempt #1)
 * 6. Full round-trip return context from Daily Missions to RECONNECT to REINFORCE and back
 * 7. Anti-inflation invariants (zero mission auto-completion, zero wp_cnm_test_scores writes)
 * 8. RBAC and privacy isolation (student ownership, parent read-only, cross-student 403)
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\CourseStudentController;
use CNM\Dashboard\App\Controllers\PracticeLoopController;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertSlice5C(bool $cond, string $msg): void {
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
echo "  RECONNECT v1 SLICE 5C (PRACTICE HANDOFF & STATES) BACKEND SUITE\n";
echo "====================================================================\n\n";

// -----------------------------------------------------------------------------
// 1. Pre-Run Database Invariants Check
// -----------------------------------------------------------------------------
echo "--- 1. Pre-Run Database Invariants ---\n";

$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

assertSlice5C($s96ScoreBefore && abs((float) $s96ScoreBefore['score_obtained'] - 175.00) < 0.01, 'Pre-check: Student 96 score row 167 = 175.00');
assertSlice5C($s96ToolsBefore === 17, 'Pre-check: Student 96 universal tool states count = 17');
assertSlice5C(!empty($s95Row24Before) && ($s95Row24Before['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Pre-check: Student 95 row 24 intact');
assertSlice5C($rev336Before === 2, 'Pre-check: Founder review rows 336 and 337 intact');

if ($failed > 0) {
    fwrite(STDERR, "FATAL: Pre-test database invariant check failed. Aborting.\n");
    exit(1);
}

$uid = substr(md5(uniqid('s5c_be_', true)), 0, 8);
$container    = Container::getInstance();
$courseRepo   = $container->make(CourseRepository::class);
$entRepo      = $container->make(EntitlementRepository::class);
$chkRepo      = $container->make(CheckpointRepository::class);
$practiceRepo = $container->make(PracticeLoopRepository::class);
$practiceCtrl = $container->make(PracticeLoopController::class);
$studentCtrl  = $container->make(CourseStudentController::class);

$createdCourseIds = [];
$createdUserIds   = [];
$cleanOptions     = [];

try {
    // -------------------------------------------------------------------------
    // 2. Seed Disposable Users & Entitlements
    // -------------------------------------------------------------------------
    echo "\n--- 2. Seed Disposable Users & Entitlements ---\n";

    // Student A: Entitled to BOTH RECONNECT and REINFORCE
    $studentA = wp_create_user("s5c_stu_a_{$uid}", 'Pass123!@#', "s5c_stu_a_{$uid}@test.local");
    $uA = new \WP_User($studentA);
    $uA->set_role('student');
    $createdUserIds[] = $studentA;
    $entRepo->grantEntitlement($studentA, 'reconnect', ['source' => 's5c_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentA, 'reinforce', ['source' => 's5c_test', 'is_unlimited' => true]);

    // Student B: Entitled ONLY to RECONNECT (unentitled to REINFORCE)
    $studentB = wp_create_user("s5c_stu_b_{$uid}", 'Pass123!@#', "s5c_stu_b_{$uid}@test.local");
    $uB = new \WP_User($studentB);
    $uB->set_role('student');
    $createdUserIds[] = $studentB;
    $entRepo->grantEntitlement($studentB, 'reconnect', ['source' => 's5c_test', 'is_unlimited' => true]);

    // Student C: Unentitled to everything
    $studentC = wp_create_user("s5c_stu_c_{$uid}", 'Pass123!@#', "s5c_stu_c_{$uid}@test.local");
    $uC = new \WP_User($studentC);
    $uC->set_role('student');
    $createdUserIds[] = $studentC;

    // Parent of Student A
    $parentUser = wp_create_user("s5c_parent_{$uid}", 'Pass123!@#', "s5c_parent_{$uid}@test.local");
    $uParent = new \WP_User($parentUser);
    $uParent->set_role('parent');
    $createdUserIds[] = $parentUser;
    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'  => $parentUser,
        'student_id' => $studentA,
        'created_at' => current_time('mysql'),
    ]);

    assertSlice5C($entRepo->hasAccess($studentA, 'reconnect'), 'Student A has reconnect access');
    assertSlice5C($entRepo->hasAccess($studentA, 'reinforce'), 'Student A has reinforce access');
    assertSlice5C($entRepo->hasAccess($studentB, 'reconnect'), 'Student B has reconnect access');
    assertSlice5C(!$entRepo->hasAccess($studentB, 'reinforce'), 'Student B lacks reinforce access');

    // -------------------------------------------------------------------------
    // 3. Seed RECONNECT Concept Courses & REINFORCE Practice Courses
    // -------------------------------------------------------------------------
    echo "\n--- 3. Seed Courses, Sections, Lessons & Checkpoints ---\n";

    // Course 1: RECONNECT Concept Course (published)
    $recCourseId = $courseRepo->createCourse([
        'title'        => "RECONNECT Kinematics Concept ({$uid})",
        'slug'         => "reconnect-kinematics-{$uid}",
        'product_code' => 'reconnect',
        'status'       => 'published',
        'is_test_fixture' => 1,
    ]);
    $createdCourseIds[] = $recCourseId;

    $recSecId = $courseRepo->createSection([
        'course_id'  => $recCourseId,
        'title'      => 'Projectile Motion Theory',
        'sort_order' => 1,
    ]);

    // Course 2: REINFORCE Practice Course (published)
    $reinfCourseId = $courseRepo->createCourse([
        'title'        => "REINFORCE Kinematics Problem Sets ({$uid})",
        'slug'         => "reinforce-kinematics-{$uid}",
        'product_code' => 'reinforce',
        'status'       => 'published',
        'is_test_fixture' => 1,
    ]);
    $createdCourseIds[] = $reinfCourseId;

    $reinfSecId = $courseRepo->createSection([
        'course_id'  => $reinfCourseId,
        'title'      => 'Projectile Problem Set 1',
        'sort_order' => 1,
    ]);

    // Course 3: Draft REINFORCE Course (unpublished)
    $draftReinfCourseId = $courseRepo->createCourse([
        'title'        => "REINFORCE Draft Dynamics ({$uid})",
        'slug'         => "reinforce-draft-{$uid}",
        'product_code' => 'reinforce',
        'status'       => 'draft',
        'is_test_fixture' => 1,
    ]);
    $createdCourseIds[] = $draftReinfCourseId;

    $draftReinfSecId = $courseRepo->createSection([
        'course_id'  => $draftReinfCourseId,
        'title'      => 'Draft Problems',
        'sort_order' => 1,
    ]);

    // SubTopic fixture IDs for taxonomy testing
    $subTopicKinematics = 901;
    $subTopicDynamics   = 902;
    $subTopicOrphan     = 903;

    // Lesson 1: Published REINFORCE Target Lesson
    $reinfLessonId = $courseRepo->createLesson([
        'course_id'                => $reinfCourseId,
        'section_id'               => $reinfSecId,
        'title'                    => "Projectile Advanced Trajectory ({$uid})",
        'slug'                     => "reinf-proj-traj-{$uid}",
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 120,
        'completion_threshold_pct' => 80,
        'status'                   => 'published',
        'sort_order'               => 1,
        'is_test_fixture'          => 1,
    ]);
    $courseRepo->saveLessonMeta($reinfLessonId, [
        'sub_topic_id' => $subTopicKinematics,
    ]);

    // Checkpoint for REINFORCE Target Lesson
    $reinfChkRaw = $chkRepo->createOrUpdateCheckpoint($reinfLessonId, [
        'title'              => "Projectile Trajectory Checkpoint ({$uid})",
        'description'        => 'Problem solving check',
        'passing_percentage' => 80.0,
    ]);
    $reinfChkId = (int) $reinfChkRaw['id'];
    $chkRepo->saveQuestions($reinfChkId, [
        [
            'question_text'     => "Calculate range of projectile at 45 degrees.",
            'choices'           => [
                ['id' => 'c1', 'text' => 'v^2 / g'],
                ['id' => 'c2', 'text' => '2v^2 / g'],
            ],
            'correct_choice_id' => 'c1',
            'explanation'       => "At 45 degrees, sin(2theta) = 1, giving maximum range R = v^2 / g.",
            'hint'              => "Use the standard range formula R = (v^2 sin 2theta) / g.",
            'sort_order'        => 1,
            'sub_topic_id'      => $subTopicKinematics,
        ],
    ]);
    $chkRepo->publishCheckpoint($reinfChkId);
    $savedReinfQs = $chkRepo->getQuestions($reinfChkId);
    $rfQ1Id = (int) $savedReinfQs[0]['id'];

    // Lesson 2: Draft REINFORCE Lesson
    $draftReinfLessonId = $courseRepo->createLesson([
        'course_id'                => $reinfCourseId,
        'section_id'               => $reinfSecId,
        'title'                    => "Draft Projectile Lesson ({$uid})",
        'slug'                     => "reinf-draft-proj-{$uid}",
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 120,
        'completion_threshold_pct' => 80,
        'status'                   => 'draft',
        'sort_order'               => 2,
        'is_test_fixture'          => 1,
    ]);

    // Lesson 3: Published REINFORCE Lesson in Draft Course
    $lessonInDraftCourseId = $courseRepo->createLesson([
        'course_id'                => $draftReinfCourseId,
        'section_id'               => $draftReinfSecId,
        'title'                    => "Dynamics Problem 1 ({$uid})",
        'slug'                     => "reinf-dyn-1-{$uid}",
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 120,
        'completion_threshold_pct' => 80,
        'status'                   => 'published',
        'sort_order'               => 1,
        'is_test_fixture'          => 1,
    ]);

    // Lesson A: RECONNECT Lesson with EXPLICIT linked_practice_lesson_id pointing to published REINFORCE lesson
    $recLessonAId = $courseRepo->createLesson([
        'course_id'                => $recCourseId,
        'section_id'               => $recSecId,
        'title'                    => "Understanding Projectile Motion ({$uid})",
        'slug'                     => "rec-proj-a-{$uid}",
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 120,
        'completion_threshold_pct' => 80,
        'status'                   => 'published',
        'sort_order'               => 1,
        'is_test_fixture'          => 1,
    ]);
    $courseRepo->saveLessonMeta($recLessonAId, [
        'linked_practice_lesson_id' => $reinfLessonId,
        'sub_topic_id'              => $subTopicKinematics,
    ]);

    // Checkpoint for RECONNECT Lesson A (2 questions)
    $recAChkRaw = $chkRepo->createOrUpdateCheckpoint($recLessonAId, [
        'title'              => "Concept Check: Projectile Motion ({$uid})",
        'description'        => 'Understanding check',
        'passing_percentage' => 80.0,
    ]);
    $recAChkId = (int) $recAChkRaw['id'];
    $chkRepo->saveQuestions($recAChkId, [
        [
            'question_text'     => "What is the horizontal acceleration of a projectile?",
            'choices'           => [
                ['id' => 'a1', 'text' => 'Zero'],
                ['id' => 'a2', 'text' => 'g downwards'],
            ],
            'correct_choice_id' => 'a1',
            'explanation'       => "In standard ideal projectile motion, horizontal acceleration is zero.",
            'sort_order'        => 1,
            'sub_topic_id'      => $subTopicKinematics,
        ],
        [
            'question_text'     => "What is the vertical velocity at the highest point?",
            'choices'           => [
                ['id' => 'b1', 'text' => 'Zero'],
                ['id' => 'b2', 'text' => 'Maximum'],
            ],
            'correct_choice_id' => 'b1',
            'explanation'       => "At the peak of trajectory, the vertical velocity component momentarily becomes zero.",
            'sort_order'        => 2,
            'sub_topic_id'      => $subTopicKinematics,
        ],
    ]);
    $chkRepo->publishCheckpoint($recAChkId);
    $savedRecAQs = $chkRepo->getQuestions($recAChkId);
    $recAQ1Id = (int) $savedRecAQs[0]['id'];
    $recAQ2Id = (int) $savedRecAQs[1]['id'];

    // Lesson B: RECONNECT Lesson with NO explicit link, but matching sub_topic_id (Shared Taxonomy Link)
    $recLessonBId = $courseRepo->createLesson([
        'course_id'                => $recCourseId,
        'section_id'               => $recSecId,
        'title'                    => "Components of Projectile Velocity ({$uid})",
        'slug'                     => "rec-proj-b-{$uid}",
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 120,
        'completion_threshold_pct' => 80,
        'status'                   => 'published',
        'sort_order'               => 2,
        'is_test_fixture'          => 1,
    ]);
    $courseRepo->saveLessonMeta($recLessonBId, [
        'sub_topic_id' => $subTopicKinematics,
    ]);

    // Lesson C: RECONNECT Lesson with identical title to REINFORCE lesson, but NO canonical ID or subtopic match
    $recLessonCId = $courseRepo->createLesson([
        'course_id'                => $recCourseId,
        'section_id'               => $recSecId,
        'title'                    => "Projectile Advanced Trajectory ({$uid})", // Exact same title as REINFORCE lesson!
        'slug'                     => "rec-proj-c-{$uid}",
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 120,
        'completion_threshold_pct' => 80,
        'status'                   => 'published',
        'sort_order'               => 3,
        'is_test_fixture'          => 1,
    ]);
    $courseRepo->saveLessonMeta($recLessonCId, [
        'sub_topic_id' => $subTopicOrphan, // No REINFORCE lessons have this subtopic
    ]);

    // Lesson D: RECONNECT Lesson linking to draft REINFORCE lesson
    $recLessonDId = $courseRepo->createLesson([
        'course_id'                => $recCourseId,
        'section_id'               => $recSecId,
        'title'                    => "Projectile Special Cases ({$uid})",
        'slug'                     => "rec-proj-d-{$uid}",
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 120,
        'completion_threshold_pct' => 80,
        'status'                   => 'published',
        'sort_order'               => 4,
        'is_test_fixture'          => 1,
    ]);
    $courseRepo->saveLessonMeta($recLessonDId, [
        'linked_practice_lesson_id' => $draftReinfLessonId,
    ]);

    // Lesson E: RECONNECT Lesson linking to lesson in draft course
    $recLessonEId = $courseRepo->createLesson([
        'course_id'                => $recCourseId,
        'section_id'               => $recSecId,
        'title'                    => "Newton Laws Intro ({$uid})",
        'slug'                     => "rec-newton-e-{$uid}",
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 120,
        'completion_threshold_pct' => 80,
        'status'                   => 'published',
        'sort_order'               => 5,
        'is_test_fixture'          => 1,
    ]);
    $courseRepo->saveLessonMeta($recLessonEId, [
        'linked_practice_lesson_id' => $lessonInDraftCourseId,
    ]);

    // -------------------------------------------------------------------------
    // 4. Test Canonical Content Linkage & Anti-Guessing Rules
    // -------------------------------------------------------------------------
    echo "\n--- 4. Canonical Linkage & Anti-Guessing Invariants ---\n";

    // Priority 1: Explicit linked_practice_lesson_id for entitled Student A
    $handoffA = $courseRepo->resolveCanonicalLinkedPracticeForStudent($recLessonAId, $studentA, false);
    assertSlice5C($handoffA['status'] === 'available', 'Explicit link resolves to available for entitled Student A');
    assertSlice5C($handoffA['link_source'] === 'linked_practice_lesson_id', 'link_source is linked_practice_lesson_id');
    assertSlice5C($handoffA['is_entitled'] === true, 'is_entitled is true');
    assertSlice5C($handoffA['is_published'] === true, 'is_published is true');
    assertSlice5C(!empty($handoffA['lesson']) && (int) $handoffA['lesson']['id'] === $reinfLessonId, 'Resolves exact target lesson ID');

    // Priority 2: Shared sub_topic_id for entitled Student A
    $handoffB = $courseRepo->resolveCanonicalLinkedPracticeForStudent($recLessonBId, $studentA, false);
    assertSlice5C($handoffB['status'] === 'available', 'Shared subtopic resolves to available for entitled Student A');
    assertSlice5C($handoffB['link_source'] === 'shared_sub_topic_id', 'link_source is shared_sub_topic_id');
    assertSlice5C(!empty($handoffB['lesson']) && (int) $handoffB['lesson']['id'] === $reinfLessonId, 'Resolves first published REINFORCE lesson for subtopic');

    // STRICT ANTI-GUESSING: Same Title with NO canonical IDs MUST NOT match!
    $handoffC = $courseRepo->resolveCanonicalLinkedPracticeForStudent($recLessonCId, $studentA, false);
    assertSlice5C($handoffC['status'] === 'not_published', 'Same-title lesson without canonical ID returns status not_published');
    assertSlice5C($handoffC['lesson'] === null, 'Same-title lesson without canonical ID yields null lesson (zero guessing)');

    // -------------------------------------------------------------------------
    // 5. Test Publication & Entitlement Gates
    // -------------------------------------------------------------------------
    echo "\n--- 5. Publication & Entitlement Gates ---\n";

    // Unentitled student (Student B has RECONNECT but NOT REINFORCE)
    $handoffA_unent = $courseRepo->resolveCanonicalLinkedPracticeForStudent($recLessonAId, $studentB, false);
    assertSlice5C($handoffA_unent['status'] === 'unentitled', 'Unentitled student receives status = unentitled');
    assertSlice5C($handoffA_unent['reason'] === 'reinforce_entitlement_required', 'Reason reports reinforce_entitlement_required');
    assertSlice5C($handoffA_unent['lesson'] === null, 'Unentitled student lesson payload is null (never exposes actionable link)');
    assertSlice5C($handoffA_unent['is_published'] === true, 'is_published reports true for published target');
    assertSlice5C($handoffA_unent['is_entitled'] === false, 'is_entitled reports false');

    // Admin preview bypasses entitlement and publication
    $handoffA_admin = $courseRepo->resolveCanonicalLinkedPracticeForStudent($recLessonAId, $studentB, true);
    assertSlice5C($handoffA_admin['status'] === 'available', 'Admin preview grants available status to unentitled student');

    // Target lesson is draft
    $handoffD = $courseRepo->resolveCanonicalLinkedPracticeForStudent($recLessonDId, $studentA, false);
    assertSlice5C($handoffD['status'] === 'not_published', 'Draft target lesson returns not_published');
    assertSlice5C($handoffD['reason'] === 'target_unpublished', 'Reason is target_unpublished');
    assertSlice5C($handoffD['lesson'] === null, 'Draft target lesson yields null');

    // Target course is draft
    $handoffE = $courseRepo->resolveCanonicalLinkedPracticeForStudent($recLessonEId, $studentA, false);
    assertSlice5C($handoffE['status'] === 'not_published', 'Lesson in draft course returns not_published');
    assertSlice5C($handoffE['lesson'] === null, 'Lesson in draft course yields null');

    // Verify CourseRepository::getLessonForStudent populates practice_handoff and linked_practice_lesson
    $studentALessonA = $courseRepo->getLessonForStudent($recLessonAId, $studentA, false);
    assertSlice5C(!empty($studentALessonA['linked_practice_lesson']) && (int) $studentALessonA['linked_practice_lesson']['id'] === $reinfLessonId, 'Student A getLessonForStudent includes linked_practice_lesson');
    assertSlice5C(($studentALessonA['practice_handoff']['status'] ?? '') === 'available', 'Student A practice_handoff is available');

    $studentBLessonA = $courseRepo->getLessonForStudent($recLessonAId, $studentB, false);
    assertSlice5C($studentBLessonA['linked_practice_lesson'] === null, 'Student B getLessonForStudent linked_practice_lesson is null');
    assertSlice5C(($studentBLessonA['practice_handoff']['status'] ?? '') === 'unentitled', 'Student B practice_handoff is unentitled');

    // Direct REINFORCE REST access forbidden for unentitled student
    wp_set_current_user($studentB);
    $reqB = new \WP_REST_Request('GET', '/cnm-dashboard/v1/practice/state');
    $reqB->set_param('lesson_id', $reinfLessonId);
    $respB = $practiceCtrl->state($reqB);
    assertSlice5C($respB->get_status() === 403, 'Direct GET /practice/state for unentitled student returns 403 Forbidden');

    // -------------------------------------------------------------------------
    // 6. Test Separate Evidence Records (Viewing, First-Attempt, Later Practice)
    // -------------------------------------------------------------------------
    echo "\n--- 6. Separate Evidence Records in next_step_summary ---\n";

    // State 1: Untouched lesson
    $sumUntouched = $studentCtrl->buildReconnectNextStepSummary($studentALessonA, null, $studentA, false);
    assertSlice5C($sumUntouched['viewing']['state'] === 'not_started', 'Untouched viewing state is not_started');
    assertSlice5C($sumUntouched['first_attempt_check']['state'] === 'no_checkpoint', 'Untouched without checkpoint payload is no_checkpoint');
    assertSlice5C($sumUntouched['later_practice']['practice_retries_count'] === 0, 'Untouched practice_retries_count is 0');

    // State 2: Video partially watched (45 seconds of 100)
    $nowTime = current_time('mysql');
    $wpdb->insert("{$p}cnm_lecture_progress", [
        'student_id'                => $studentA,
        'course_id'                 => $recCourseId,
        'lesson_id'                 => $recLessonAId,
        'last_position_seconds'     => 45,
        'furthest_position_seconds' => 45,
        'duration_seconds'          => 100,
        'watched_seconds'           => 45.0,
        'progress_percent'          => 45.0,
        'is_completed'              => 0,
        'watched_intervals'         => json_encode([[0.0, 45.0]]),
        'created_at'                => $nowTime,
        'updated_at'                => $nowTime,
    ]);
    $lessonA_afterWatch = $courseRepo->getLessonForStudent($recLessonAId, $studentA, false);
    $chkPayload_beforeAttempt = $chkRepo->getStudentCheckpointPayload($recAChkId, $studentA, null, false);
    $sumWatch = $studentCtrl->buildReconnectNextStepSummary($lessonA_afterWatch, $chkPayload_beforeAttempt, $studentA, false);

    assertSlice5C($sumWatch['viewing']['state'] === 'in_progress', 'Viewing state is in_progress');
    assertSlice5C($sumWatch['viewing']['coverage_percent'] >= 45.0, 'Coverage percent >= 45%');
    assertSlice5C($sumWatch['first_attempt_check']['state'] === 'not_attempted', 'Check state is not_attempted');

    // State 3: First attempt completed with 1 of 2 correct (50% -> Needs review)
    $chkRepo->getOrCreateAttempt($studentA, $recAChkId);
    $att1ActionId = "act_att1_{$uid}";
    $sub1 = $chkRepo->submitAttempt($studentA, $recAChkId, [
        $recAQ1Id => 'a1', // correct
        $recAQ2Id => 'b2', // incorrect (choice 'b1' is correct)
    ], $att1ActionId, 1);
    assertSlice5C($sub1['success'] === true, 'First attempt submit succeeds');
    assertSlice5C($sub1['is_passed'] === false, 'First attempt score 50% is not passed (< 80%)');

    $chkPayload_afterAtt1 = $chkRepo->getStudentCheckpointPayload($recAChkId, $studentA, null, false);
    $sumAtt1 = $studentCtrl->buildReconnectNextStepSummary($lessonA_afterWatch, $chkPayload_afterAtt1, $studentA, false);

    assertSlice5C($sumAtt1['first_attempt_check']['state'] === 'needs_review', 'First-attempt state is needs_review');
    assertSlice5C($sumAtt1['first_attempt_check']['correct_count'] === 1, 'First-attempt correct count is 1');
    assertSlice5C($sumAtt1['first_attempt_check']['total_questions'] === 2, 'First-attempt total questions is 2');
    assertSlice5C($sumAtt1['later_practice']['practice_retries_count'] === 0, 'Later practice retries count is 0 after first attempt');

    // State 4: Retry Attempt 2 completed with 2 of 2 correct (100% -> Passed)
    $att2 = $chkRepo->getOrCreateAttempt($studentA, $recAChkId, true);
    assertSlice5C((int) $att2['attempt_number'] === 2, 'Retake allocated attempt #2');
    $att2ActionId = "act_att2_{$uid}";
    $sub2 = $chkRepo->submitAttempt($studentA, $recAChkId, [
        $recAQ1Id => 'a1', // correct
        $recAQ2Id => 'b1', // correct
    ], $att2ActionId, 2);
    assertSlice5C($sub2['success'] === true, 'Attempt 2 submit succeeds');

    $chkPayload_afterAtt2 = $chkRepo->getStudentCheckpointPayload($recAChkId, $studentA, null, false);
    $sumAtt2 = $studentCtrl->buildReconnectNextStepSummary($lessonA_afterWatch, $chkPayload_afterAtt2, $studentA, false);

    // CRITICAL: First attempt check remains 1 of 2 (Needs review), while later practice records 1 retry (2 of 2)!
    assertSlice5C($sumAtt2['first_attempt_check']['correct_count'] === 1, 'First attempt record remains 1 of 2 (NEVER mutated by retry)');
    assertSlice5C($sumAtt2['first_attempt_check']['state'] === 'needs_review', 'First attempt state remains needs_review');
    assertSlice5C($sumAtt2['later_practice']['practice_retries_count'] === 1, 'Later practice retries count is 1');
    assertSlice5C($sumAtt2['later_practice']['latest_retry_correct'] === 2, 'Later practice latest retry correct is 2 of 2');

    // -------------------------------------------------------------------------
    // 7. Test Preserved Independent Attempts When Solution Is Viewed
    // -------------------------------------------------------------------------
    echo "\n--- 7. Preserved Independent Attempts & Solution Exposure ---\n";

    // Setup: Student A attempts Question 1 on REINFORCE lesson independently
    wp_set_current_user($studentA);
    $rfQ1 = $wpdb->get_row($wpdb->prepare("SELECT id FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d LIMIT 1", $reinfChkId), ARRAY_A);
    $rfQ1Id = (int) $rfQ1['id'];

    // Independent Answer via POST /practice/answer
    $ansReq = new \WP_REST_Request('POST', '/cnm-dashboard/v1/practice/answer');
    $ansReq->set_body_params([
        'checkpoint_id'  => $reinfChkId,
        'question_id'    => $rfQ1Id,
        'choice_id'      => 'c1', // correct choice
        'action_id'      => "rf_ans1_{$uid}",
        'attempt_number' => 1,
    ]);
    $ansResp = $practiceCtrl->recordAnswer($ansReq);
    assertSlice5C($ansResp->get_status() === 200, 'POST /practice/answer records independent answer');

    // Submit Attempt 1 on REINFORCE Checkpoint
    $rfAtt1Sub = $chkRepo->submitAttempt($studentA, $reinfChkId, [
        $rfQ1Id => 'c1',
    ], "rf_sub1_{$uid}", 1);
    assertSlice5C($rfAtt1Sub['success'] === true, 'REINFORCE Attempt 1 completed successfully');

    // Verify REINFORCE Attempt 1 Practice State
    $rfStateAfterAtt1 = $practiceCtrl->buildState($studentA, $reinfLessonId);
    assertSlice5C($rfStateAfterAtt1['completed'] === true, 'REINFORCE Attempt 1 is completed');
    assertSlice5C($rfStateAfterAtt1['summary']['independently_solved'] === 1, 'REINFORCE Attempt 1 has 1 solved independently');
    assertSlice5C($rfStateAfterAtt1['first_attempt_summary'] !== null, 'first_attempt_summary is present');
    assertSlice5C($rfStateAfterAtt1['first_attempt_summary']['independently_solved'] === 1, 'first_attempt_summary has 1 solved independently');

    // Invariant: Direct recordEvent on Attempt #1 MUST throw 409
    $threw409 = false;
    try {
        $practiceRepo->recordEvent(
            $studentA, $reinfLessonId, $reinfChkId, 1, $rfQ1Id,
            PracticeLoopRepository::EVENT_SOLUTION, "rf_illegal_{$uid}", null, true
        );
    } catch (\RuntimeException $rex) {
        if ($rex->getCode() === 409) {
            $threw409 = true;
        }
    }
    assertSlice5C($threw409, 'recordEvent on completed Attempt 1 throws 409 Conflict (completed attempts are immutable)');

    // Now: Student opens worked solution on REINFORCE lesson via POST /practice/reveal with skip_attempt=true
    $revReq = new \WP_REST_Request('POST', '/cnm-dashboard/v1/practice/reveal');
    $revReq->set_body_params([
        'checkpoint_id'               => $reinfChkId,
        'question_id'                 => $rfQ1Id,
        'kind'                        => 'solution',
        'skip_attempt'                => true,
        'allocate_retry_on_completed' => true,
        'action_id'                   => "rf_rev1_{$uid}",
    ]);
    $revResp = $practiceCtrl->reveal($revReq);
    assertSlice5C($revResp->get_status() === 200, 'POST /practice/reveal with allocate_retry_on_completed returns 200 OK');
    $revData = $revResp->get_data();
    assertSlice5C($revData['attempt_number'] === 2, 'Solution reveal was recorded on Attempt #2 (retake)');
    assertSlice5C($revData['mode'] === PracticeLoopRepository::MODE_SOLUTION_VIEWED, 'Mode is solution_viewed on Attempt #2');
    assertSlice5C($revData['preserved_first_attempt_independent'] === true, 'preserved_first_attempt_independent reports true');

    // Verify Attempt #1 evidence in DB remains 100% untouched
    $att1Row = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$p}cnm_checkpoint_attempts WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = 1",
        $studentA, $reinfChkId
    ), ARRAY_A);
    assertSlice5C($att1Row['status'] === 'completed', 'Attempt #1 status in DB remains completed');
    assertSlice5C((float) $att1Row['score_percentage'] === 100.0, 'Attempt #1 score in DB remains 100%');

    $att1Events = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$p}cnm_practice_events WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = 1",
        $studentA, $reinfChkId
    ), ARRAY_A);
    $att1EventTypes = array_column($att1Events, 'event_type');
    assertSlice5C(in_array('first_answer', $att1EventTypes, true), 'Attempt #1 has first_answer event');
    assertSlice5C(!in_array('solution_viewed', $att1EventTypes, true), 'Attempt #1 has ZERO solution_viewed events');

    // Verify buildState preserves first_attempt_summary independently_solved = 1
    $rfStateAfterRev = $practiceCtrl->buildState($studentA, $reinfLessonId);
    assertSlice5C($rfStateAfterRev['attempt_number'] === 2, 'Current in-progress attempt is #2');
    assertSlice5C($rfStateAfterRev['first_attempt_summary']['independently_solved'] === 1, 'Preserved Attempt #1 evidence still reports 1 solved independently');

    // Check next_step_summary later_practice on RECONNECT lesson reflects linked REINFORCE independent solve AND retry solution exposure
    $sumWithReinf = $studentCtrl->buildReconnectNextStepSummary($studentALessonA, $chkPayload_afterAtt2, $studentA, false);
    assertSlice5C($sumWithReinf['later_practice']['linked_reinforce_attempted'] === true, 'Linked REINFORCE is reported as attempted');
    assertSlice5C($sumWithReinf['later_practice']['linked_reinforce_independently_solved'] === 1, 'Linked REINFORCE reports 1 solved independently preserved from Attempt #1');
    assertSlice5C($sumWithReinf['later_practice']['linked_reinforce_solution_viewed_count'] === 1, 'Linked REINFORCE reports 1 solution viewed on retry Attempt #2');
    assertSlice5C(strpos($sumWithReinf['later_practice']['status_label'], '(1 solution viewed)') !== false, 'Status label explicitly includes (1 solution viewed) alongside independent mastery');

    // -------------------------------------------------------------------------
    // 8. Test Round-Trip Return Context (Daily Missions -> RECONNECT -> REINFORCE -> RECONNECT)
    // -------------------------------------------------------------------------
    echo "\n--- 8. Full Round-Trip Return Context ---\n";

    // Step A: Open RECONNECT lesson from Daily Missions
    $missionQueryParams = [
        'return_to'    => 'daily_missions',
        'return_date'  => '2026-11-12',
        'mission_id'   => 'm_5c_test_1',
        'task_id'      => '456',
        'block_id'     => 'b_phys_1',
    ];
    $recReturnContext = $studentCtrl->resolveValidatedLessonReturnContext($studentALessonA, $missionQueryParams, false);
    assertSlice5C($recReturnContext['return_to'] === 'daily_missions', 'Return to is daily_missions');
    assertSlice5C($recReturnContext['primary_key'] === 'daily_missions', 'Primary key is daily_missions');
    assertSlice5C(strpos($recReturnContext['primary_url'], 'daily-missions') !== false, 'Primary URL points to daily-missions');
    assertSlice5C($recReturnContext['return_query_args']['mission_id'] === 'm_5c_test_1', 'mission_id preserved');
    assertSlice5C($recReturnContext['return_query_args']['return_date'] === '2026-11-12', 'return_date preserved');

    // Step B: Hand off to REINFORCE lesson carrying from_reconnect_lesson and originating mission args
    $reinfLessonObj = $courseRepo->getLessonForStudent($reinfLessonId, $studentA, false);
    $handoffParams = array_merge($recReturnContext['return_query_args'], [
        'from_reconnect_lesson' => (string) $recLessonAId,
        'from_reconnect_tab'    => 'checkpoint',
        'practice_entry'        => 'attempt',
    ]);
    $reinfReturnContext = $studentCtrl->resolveValidatedLessonReturnContext($reinfLessonObj, $handoffParams, false);

    assertSlice5C(!empty($reinfReturnContext['reconnect_lesson_return']), 'REINFORCE player resolves reconnect_lesson_return');
    $reconnectReturn = $reinfReturnContext['reconnect_lesson_return'];
    assertSlice5C((int) $reconnectReturn['lesson_id'] === $recLessonAId, 'reconnect_lesson_return targets RECONNECT Lesson A');
    assertSlice5C(strpos($reconnectReturn['url'], '/dashboard/courses/lesson/' . $recLessonAId) !== false, 'reconnect_lesson_return URL points to RECONNECT Lesson A');
    assertSlice5C(strpos($reconnectReturn['url'], 'return_to=daily_missions') !== false, 'Originating return_to=daily_missions is preserved in reconnect return URL');
    assertSlice5C(strpos($reconnectReturn['url'], 'mission_id=m_5c_test_1') !== false, 'Originating mission_id is preserved in reconnect return URL');
    assertSlice5C(strpos($reconnectReturn['url'], 'tab=checkpoint') !== false, 'Originating tab=checkpoint is restored in reconnect return URL');
    assertSlice5C(strpos($reconnectReturn['url'], 'from_reconnect_lesson') === false, 'from_reconnect_lesson is cleanly excluded from restored return URL');
    assertSlice5C(strpos($reconnectReturn['url'], 'practice_entry') === false, 'practice_entry is cleanly excluded from restored return URL');

    // Direct daily missions return also remains available in REINFORCE player
    assertSlice5C(strpos($reinfReturnContext['primary_url'], 'daily-missions') !== false, 'Direct Daily Missions return URL remains available in REINFORCE header');

    // -------------------------------------------------------------------------
    // 9. Anti-Inflation Invariants & RBAC Isolation
    // -------------------------------------------------------------------------
    echo "\n--- 9. Anti-Inflation Invariants & RBAC Isolation ---\n";

    // Power planner task is untouched (zero auto-completion)
    $plannerRow = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    assertSlice5C(!empty($plannerRow) && ($plannerRow['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Anti-inflation: Student 95 power_planner row 24 is untouched');

    // Parent caller: read-only visibility (200 on GET, 403 on POST)
    wp_set_current_user($parentUser);
    $parentReq = new \WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$recLessonAId}");
    $parentReq->set_param('id', $recLessonAId);
    $parentReq->set_param('student_id', $studentA);
    $parentResp = $studentCtrl->lessonView($parentReq);
    assertSlice5C($parentResp->get_status() === 200, 'Parent can read child lessonView (200 OK)');

    $parentAnsReq = new \WP_REST_Request('POST', '/cnm-dashboard/v1/practice/answer');
    $parentAnsReq->set_body_params([
        'checkpoint_id'  => $reinfChkId,
        'question_id'    => $rfQ1Id,
        'choice_id'      => 'c1',
        'action_id'      => "parent_ans_{$uid}",
        'attempt_number' => 2,
        'student_id'     => $studentA,
    ]);
    $parentAnsResp = $practiceCtrl->recordAnswer($parentAnsReq);
    assertSlice5C($parentAnsResp->get_status() === 403, 'Parent writing practice answer returns 403 Forbidden (student-only write)');

    // Cross-student write isolation: Student B cannot submit practice on Student A's session
    wp_set_current_user($studentB);
    $crossAnsReq = new \WP_REST_Request('POST', '/cnm-dashboard/v1/practice/answer');
    $crossAnsReq->set_body_params([
        'checkpoint_id'  => $reinfChkId,
        'question_id'    => $rfQ1Id,
        'choice_id'      => 'c1',
        'action_id'      => "cross_ans_{$uid}",
        'attempt_number' => 2,
        'student_id'     => $studentA,
    ]);
    $crossAnsResp = $practiceCtrl->recordAnswer($crossAnsReq);
    assertSlice5C($crossAnsResp->get_status() === 403, 'Cross-student practice submission returns 403 Forbidden');

    // C5C-03 Regression: Linked parent caller resolves reconnect_lesson_return and preserves student_id across return links
    wp_set_current_user($parentUser);
    $parentHandoffParams = array_merge($handoffParams, [
        'student_id' => (string) $studentA,
    ]);
    $parentReinfReturnContext = $studentCtrl->resolveValidatedLessonReturnContext($reinfLessonObj, $parentHandoffParams, false);
    assertSlice5C(!empty($parentReinfReturnContext['reconnect_lesson_return']), 'C5C-03: Linked parent resolves reconnect_lesson_return on child REINFORCE lesson');
    assertSlice5C((int) ($parentReinfReturnContext['reconnect_lesson_return']['lesson_id'] ?? 0) === $recLessonAId, 'C5C-03: Parent reconnect_lesson_return targets child RECONNECT Lesson A');
    assertSlice5C(strpos((string) ($parentReinfReturnContext['reconnect_lesson_return']['url'] ?? ''), 'student_id=' . $studentA) !== false, 'C5C-03: Parent reconnect_lesson_return URL preserves student_id');
    assertSlice5C(strpos((string) ($parentReinfReturnContext['primary_url'] ?? ''), 'student_id=' . $studentA) !== false, 'C5C-03: Parent primary return URL preserves student_id');
    assertSlice5C(strpos((string) ($parentReinfReturnContext['chapter_url'] ?? ''), 'student_id=' . $studentA) !== false, 'C5C-03: Parent chapter_url preserves student_id');

    // C5C-04 Regression: Submitting Attempt #2 with an unanswered skip_attempt solution reveal still counts solution_viewed
    wp_set_current_user($studentA);
    $rfAtt2UnansweredSub = $chkRepo->submitAttempt($studentA, $reinfChkId, [], "rf_sub2_unanswered_{$uid}", 2);
    assertSlice5C($rfAtt2UnansweredSub['success'] === true, 'C5C-04: REINFORCE Attempt #2 completed with unanswered skip-revealed question');
    $sumAfterCompletedUnansweredRev = $studentCtrl->buildReconnectNextStepSummary($studentALessonA, $chkPayload_afterAtt2, $studentA, false);
    assertSlice5C($sumAfterCompletedUnansweredRev['later_practice']['linked_reinforce_independently_solved'] === 1, 'C5C-04: Completed Attempt #2 still preserves Attempt #1 independent solve count (1)');
    assertSlice5C($sumAfterCompletedUnansweredRev['later_practice']['linked_reinforce_solution_viewed_count'] === 1, 'C5C-04: Completed Attempt #2 with unanswered skip_attempt reveal still reports 1 solution viewed');
    assertSlice5C(strpos($sumAfterCompletedUnansweredRev['later_practice']['status_label'], '(1 solution viewed)') !== false, 'C5C-04: Status label retains (1 solution viewed) after unanswered retry completion');

    // C5C-01 & C5C-02 Regression: Verify template & controller enforce owner-only note privacy and truthful post-response confirmation
    $lessonPlayerFile = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates/courses/lesson-player.php';
    $lessonPlayerSrc = (string) file_get_contents($lessonPlayerFile);
    assertSlice5C(strpos($lessonPlayerSrc, '(score 100%)') === false, 'C5C-01: lesson-player.php contains no hardcoded (score 100%) confirmation string');
    assertSlice5C(strpos($lessonPlayerSrc, 'd.preserved_first_attempt_independent') !== false, 'C5C-01: lesson-player.php branches confirmation message on d.preserved_first_attempt_independent inside practiceReveal');
    assertSlice5C(strpos($lessonPlayerSrc, 'cnm-parent-private-note-notice') !== false && strpos($lessonPlayerSrc, 'cnm-parent-readonly-solution-notice') !== false, 'C5C-02: lesson-player.php hides student note editor and solution entry write buttons for parent viewers');
    $ctrlFile = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/app/Controllers/CourseStudentController.php';
    $ctrlSrc = (string) file_get_contents($ctrlFile);
    assertSlice5C(strpos($ctrlSrc, '!$isParentViewer && (int) $currentUserId === (int) $studentId') !== false, 'C5C-02: showLessonWeb guards cnm_lesson_note user_meta with owner-only check');

} finally {
    // -------------------------------------------------------------------------
    // Cleanup Disposable Fixtures
    // -------------------------------------------------------------------------
    echo "\n--- Cleanup Disposable Fixtures ---\n";

    foreach ($createdCourseIds as $cid) {
        $chkIds = $wpdb->get_col($wpdb->prepare(
            "SELECT chk.id FROM {$p}cnm_checkpoints chk JOIN {$p}cnm_course_lessons l ON chk.lesson_id = l.id WHERE l.course_id = %d",
            $cid
        ));
        foreach ($chkIds as $ckId) {
            $wpdb->delete("{$p}cnm_practice_events", ['checkpoint_id' => (int) $ckId]);
            $wpdb->delete("{$p}cnm_checkpoint_questions", ['checkpoint_id' => (int) $ckId]);
            $wpdb->delete("{$p}cnm_checkpoint_attempts", ['checkpoint_id' => (int) $ckId]);
            $wpdb->delete("{$p}cnm_checkpoints", ['id' => (int) $ckId]);
            delete_option("cnm_checkpoint_meta_{$ckId}");
        }
        $lesIds = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$p}cnm_course_lessons WHERE course_id = %d", $cid));
        foreach ($lesIds as $lid) {
            $wpdb->delete("{$p}cnm_lecture_progress", ['lesson_id' => (int) $lid]);
            delete_option("cnm_lesson_meta_{$lid}");
        }
        $courseRepo->deleteCourse((int) $cid);
    }

    foreach ($createdUserIds as $uidToDel) {
        $wpdb->delete("{$p}cnm_parent_student_mappings", ['parent_id' => (int) $uidToDel]);
        $wpdb->delete("{$p}cnm_parent_student_mappings", ['student_id' => (int) $uidToDel]);
        $wpdb->delete("{$p}cnm_entitlements", ['student_id' => (int) $uidToDel]);
        $wpdb->delete("{$p}cnm_checkpoint_attempts", ['student_id' => (int) $uidToDel]);
        $wpdb->delete("{$p}cnm_practice_events", ['student_id' => (int) $uidToDel]);
        $wpdb->delete("{$p}cnm_lecture_progress", ['student_id' => (int) $uidToDel]);
        wp_delete_user((int) $uidToDel);
    }
}

// -----------------------------------------------------------------------------
// 10. Post-Run Database Invariants Check
// -----------------------------------------------------------------------------
echo "\n--- 10. Post-Run Database Invariants ---\n";

$s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

assertSlice5C($s96ScoreAfter && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01, 'Post-check: Student 96 score row 167 = 175.00 intact');
assertSlice5C($s96ToolsAfter === 17, 'Post-check: Student 96 universal tool states count = 17 intact');
assertSlice5C(!empty($s95Row24After) && ($s95Row24After['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Post-check: Student 95 row 24 intact');
assertSlice5C($rev336After === 2, 'Post-check: Founder review rows 336 and 337 intact');

echo "\n====================================================================\n";
echo "  RECONNECT SLICE 5C BACKEND SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
echo "====================================================================\n\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
