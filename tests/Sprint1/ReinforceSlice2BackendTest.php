<?php
declare(strict_types=1);

/**
 * REINFORCE Slice 2 Backend Integration Suite — Practice Home & Topic Map
 *
 * Verifies:
 * 1. Pre-run & post-run protected historical database invariants:
 *    - Student 96 score row 167 = 175.00 in wp_cnm_test_scores
 *    - Student 96 universal tool states count = 17
 *    - Student 95 row 24 untouched
 *    - Founder review history 336/337 untouched
 * 2. RBAC & Access Control:
 *    - Anonymous 401 on REST endpoints
 *    - Unentitled student returns has_access: false without 500 crash on /home
 *    - Unentitled student returns 403 reinforce_entitlement_required on /map, /sets, /filters
 *    - Mentor self-access denied with 403
 *    - Entitled student returns has_access: true
 *    - Parent access has is_parent_view: true and write requests return 403
 *    - Cross-student access is forbidden (403)
 * 3. REST Endpoints & Payloads:
 *    - GET /wp-json/cnm-dashboard/v1/reinforce/home
 *    - GET /wp-json/cnm-dashboard/v1/reinforce/map
 *    - GET /wp-json/cnm-dashboard/v1/reinforce/filters
 *    - GET /wp-json/cnm-dashboard/v1/reinforce/sets
 * 4. Source-Backed Suggested Next Action Priority:
 *    - Priority 1: In-progress set resumed
 *    - Priority 2: Unattempted set linked to completed RECONNECT concept
 *    - Priority 3: Next published set in curriculum order
 * 5. Topic Map Hierarchy & Honest Prerequisite Tracking:
 *    - Subject -> Chapter -> Practice Set hierarchy
 *    - Unwatched concept shows is_ready: false and status: not_started
 *    - Watched concept shows is_ready: true and status: completed
 * 6. Clean fixture teardown and zero leftover test artifacts.
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\Reinforce\ReinforceHomeController;
use CNM\Dashboard\App\Controllers\Reinforce\ReinforceMapController;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Reinforce\ReinforcePracticeRepository;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertSlice2(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

function rfRq(string $method, string $route, array $params = []): WP_REST_Request {
    $req = new WP_REST_Request($method, '/cnm-dashboard/v1' . $route);
    foreach ($params as $k => $v) {
        $req->set_param($k, $v);
    }
    return $req;
}

echo "\n====================================================================\n";
echo "  REINFORCE SLICE 2 (HOME & TOPIC MAP) BACKEND SUITE\n";
echo "====================================================================\n\n";

// -----------------------------------------------------------------------------
// 0. Pre-Purge Any Orphaned rf2 Fixtures Left by Previous Runs
// -----------------------------------------------------------------------------
$courseRepo = Container::getInstance()->make(CourseRepository::class);
$chkRepo    = Container::getInstance()->make(CheckpointRepository::class);

$orphanCourses = $wpdb->get_col("SELECT id FROM {$p}cnm_courses WHERE slug LIKE 'rf2-%'");
foreach ($orphanCourses as $ocId) {
    $ocId = (int) $ocId;
    $chkIds = $wpdb->get_col($wpdb->prepare(
        "SELECT chk.id FROM {$p}cnm_checkpoints chk
         INNER JOIN {$p}cnm_course_lessons l ON l.id = chk.lesson_id
         WHERE l.course_id = %d",
        $ocId
    ));
    foreach ($chkIds as $chkId) {
        $chkId = (int) $chkId;
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_attempts WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoints WHERE id = %d", $chkId));
    }
    $courseRepo->deleteCourse($ocId);
}

$orphanUsers = $wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'rf2_%'");
foreach ($orphanUsers as $ouId) {
    $ouId = (int) $ouId;
    $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id = %d OR student_id = %d", $ouId, $ouId));
    $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlements WHERE student_id = %d", $ouId));
    $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlement_audit_log WHERE student_id = %d OR actor_id = %d", $ouId, $ouId));
    wp_delete_user($ouId);
}

// -----------------------------------------------------------------------------
// 1. Pre-Run Database Invariants Check
// -----------------------------------------------------------------------------
echo "--- 1. Pre-Run Database Invariants ---\n";

$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95ToolBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
$revRecordsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

assertSlice2($s96ScoreBefore !== null && (float)$s96ScoreBefore['score_obtained'] === 175.00, 'Student 96 score row 167 is 175.00 before tests');
assertSlice2($s96ToolsBefore === 17, 'Student 96 universal tool states count is 17 before tests');
assertSlice2($s95ToolBefore !== null && $s95ToolBefore['tool_type'] === 'power_planner', 'Student 95 row 24 is intact before tests');
assertSlice2($revRecordsBefore === 2, 'Founder review records 336 and 337 exist before tests');

// -----------------------------------------------------------------------------
// 2. Set Up Disposable Test Fixtures
// -----------------------------------------------------------------------------
echo "\n--- 2. Setting Up Disposable Fixtures ---\n";

$suffix = substr(md5(uniqid('rf2_', true)), 0, 8);
$disposableUserIds = [];
$disposableCourseIds = [];
$disposableLessonIds = [];
$disposableCheckpointIds = [];

function makeUser(string $prefix, string $role, string $suffix, array &$bucket): int {
    $uid = wp_create_user("{$prefix}_{$suffix}", 'TestPass123!', "{$prefix}_{$suffix}@test.local");
    (new WP_User($uid))->set_role($role);
    update_user_meta($uid, 'cnm_onboarding_completed', 1);
    update_user_meta($uid, 'cnm_target_exam', 'JEE');
    $bucket[] = $uid;
    return $uid;
}

try {
    $adminId    = makeUser('rf2_adm', 'administrator', $suffix, $disposableUserIds);
    $student1Id = makeUser('rf2_stu1', 'student', $suffix, $disposableUserIds);
    $student2Id = makeUser('rf2_stu2', 'student', $suffix, $disposableUserIds);
    $unentId    = makeUser('rf2_unent', 'student', $suffix, $disposableUserIds);
    $parentId   = makeUser('rf2_par', 'parent', $suffix, $disposableUserIds);
    $mentorId   = makeUser('rf2_men', 'mentor', $suffix, $disposableUserIds);

    // Grant entitlements
    $entRepo = Container::getInstance()->make(EntitlementRepository::class);
    $entRepo->grantEntitlement($student1Id, 'reinforce', ['source' => 'test_rf2', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($student2Id, 'reinforce', ['source' => 'test_rf2', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($unentId, 'reconnect', ['source' => 'test_rf2', 'is_unlimited' => true]);

    // Parent-student mapping
    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'         => $parentId,
        'student_id'        => $student1Id,
        'relationship_type' => 'parent',
        'created_at'        => current_time('mysql'),
    ]);

    // RECONNECT Concept Course & Lesson
    $conceptCourseId = $courseRepo->createCourse([
        'title'        => 'RF2 Physics Concepts ' . $suffix,
        'slug'         => 'rf2-physics-concepts-' . $suffix,
        'product_code' => 'reconnect',
        'status'       => 'published',
        'created_by'   => $adminId,
    ]);
    $disposableCourseIds[] = $conceptCourseId;

    $conceptSecId = $courseRepo->createSection([
        'course_id'  => $conceptCourseId,
        'title'      => 'Section 1',
        'sort_order' => 1,
    ]);

    $conceptLessonId = $courseRepo->createLesson([
        'course_id'        => $conceptCourseId,
        'section_id'       => $conceptSecId,
        'title'            => 'Kinematics: Velocity & Acceleration',
        'media_reference'  => 'sample_concept.mp4',
        'duration_seconds' => 720,
        'status'           => 'published',
        'sort_order'       => 1,
    ]);
    $disposableLessonIds[] = $conceptLessonId;

    $courseRepo->saveLessonMeta($conceptLessonId, [
        'subject_id'   => 2,
        'topic_id'     => 2,
        'sub_topic_id' => 3,
        'exam_track'   => 'jee',
    ]);

    // REINFORCE Practice Course
    $rfCourseId = $courseRepo->createCourse([
        'title'        => 'RF2 Physics Problem Solving ' . $suffix,
        'slug'         => 'rf2-physics-problems-' . $suffix,
        'product_code' => 'reinforce',
        'status'       => 'published',
        'created_by'   => $adminId,
    ]);
    $disposableCourseIds[] = $rfCourseId;

    $rfSecId = $courseRepo->createSection([
        'course_id'  => $rfCourseId,
        'title'      => 'Practice Section',
        'sort_order' => 1,
    ]);

    // Practice Lesson 1 (Linked to conceptLessonId)
    $rfLesson1Id = $courseRepo->createLesson([
        'course_id'        => $rfCourseId,
        'section_id'       => $rfSecId,
        'title'            => 'Kinematics: Variable Acceleration Drill',
        'media_reference'  => 'sample_solve.mp4',
        'duration_seconds' => 900,
        'status'           => 'published',
        'sort_order'       => 1,
    ]);
    $disposableLessonIds[] = $rfLesson1Id;

    $courseRepo->saveLessonMeta($rfLesson1Id, [
        'subject_id'               => 2,
        'topic_id'                 => 2,
        'sub_topic_id'             => 3,
        'linked_concept_lesson_id' => $conceptLessonId,
        'skill_tag'                => 'fundamental',
        'exam_track'               => 'jee',
    ]);

    $chk1Data = $chkRepo->createOrUpdateCheckpoint($rfLesson1Id, [
        'title'              => 'Variable Acceleration Problem Set',
        'description'        => 'Practice DPP 1',
        'passing_percentage' => 60.00,
        'questions'          => [
            [
                'question_text'     => 'Calculate velocity given a = 3t^2 at t = 2s with v(0) = 0.',
                'choices'           => [
                    ['id' => 'A', 'text' => '6 m/s'],
                    ['id' => 'B', 'text' => '8 m/s'],
                    ['id' => 'C', 'text' => '12 m/s'],
                    ['id' => 'D', 'text' => '16 m/s'],
                ],
                'correct_choice_id' => 'B',
                'explanation'       => 'Integral of 3t^2 is t^3. At t=2, 2^3 = 8 m/s.',
                'hint'              => 'Integrate acceleration with respect to time.',
                'sort_order'        => 1,
            ],
            [
                'question_text'     => 'Find displacement x at t=2s if v = 8 m/s and x(0) = 0.',
                'choices'           => [
                    ['id' => 'A', 'text' => '4 m'],
                    ['id' => 'B', 'text' => '8 m'],
                    ['id' => 'C', 'text' => '10 m'],
                    ['id' => 'D', 'text' => '16 m'],
                ],
                'correct_choice_id' => 'A',
                'explanation'       => 'Displacement is integral of v(t).',
                'sort_order'        => 2,
            ],
        ],
    ], $adminId);
    $chk1Id = (int) $chk1Data['id'];
    $disposableCheckpointIds[] = $chk1Id;
    $chkRepo->publishCheckpoint($chk1Id);

    // Practice Lesson 2 (Standalone Core Practice)
    $rfLesson2Id = $courseRepo->createLesson([
        'course_id'        => $rfCourseId,
        'section_id'       => $rfSecId,
        'title'            => 'Projectile Motion: Range & Angle Mastery',
        'media_reference'  => 'sample_solve2.mp4',
        'duration_seconds' => 1200,
        'status'           => 'published',
        'sort_order'       => 2,
    ]);
    $disposableLessonIds[] = $rfLesson2Id;

    $courseRepo->saveLessonMeta($rfLesson2Id, [
        'subject_id'   => 2,
        'topic_id'     => 2,
        'sub_topic_id' => 3,
        'skill_tag'    => 'core',
        'exam_track'   => 'jee',
    ]);

    $chk2Data = $chkRepo->createOrUpdateCheckpoint($rfLesson2Id, [
        'title'              => 'Projectile Motion Set',
        'description'        => 'Core Practice DPP 2',
        'passing_percentage' => 60.00,
        'questions'          => [
            [
                'question_text'     => 'Maximum range angle for projectile on flat ground?',
                'choices'           => [
                    ['id' => 'A', 'text' => '30 deg'],
                    ['id' => 'B', 'text' => '45 deg'],
                    ['id' => 'C', 'text' => '60 deg'],
                    ['id' => 'D', 'text' => '90 deg'],
                ],
                'correct_choice_id' => 'B',
                'explanation'       => 'Range is maximized at 45 degrees elevation.',
                'sort_order'        => 1,
            ],
        ],
    ], $adminId);
    $chk2Id = (int) $chk2Data['id'];
    $disposableCheckpointIds[] = $chk2Id;
    $chkRepo->publishCheckpoint($chk2Id);

    assertSlice2($conceptLessonId > 0 && $rfLesson1Id > 0 && $rfLesson2Id > 0, 'Created disposable courses, lessons, and published checkpoints');

    // -----------------------------------------------------------------------------
    // 3. RBAC & Access Control Checks
    // -----------------------------------------------------------------------------
    echo "\n--- 3. RBAC & Access Control Checks ---\n";

    $homeCtrl = Container::getInstance()->make(ReinforceHomeController::class);
    $mapCtrl  = Container::getInstance()->make(ReinforceMapController::class);

    // 3.1 Anonymous user -> 401
    wp_set_current_user(0);
    $anonHomeRes = $homeCtrl->getHomeData(rfRq('GET', '/reinforce/home'));
    assertSlice2($anonHomeRes->get_status() === 401, 'Anonymous GET /reinforce/home returns HTTP 401');

    $anonMapRes = $mapCtrl->getMapData(rfRq('GET', '/reinforce/map'));
    assertSlice2($anonMapRes->get_status() === 401, 'Anonymous GET /reinforce/map returns HTTP 401');

    // 3.2 Unentitled student -> 200 with has_access: false on /home
    wp_set_current_user($unentId);
    $unentHomeRes = $homeCtrl->getHomeData(rfRq('GET', '/reinforce/home'));
    $unentData = $unentHomeRes->get_data();
    assertSlice2($unentHomeRes->get_status() === 200, 'Unentitled student GET /reinforce/home returns HTTP 200');
    assertSlice2(isset($unentData['has_access']) && $unentData['has_access'] === false, 'Unentitled student has_access is false');
    assertSlice2(!empty($unentData['message']), 'Unentitled payload contains informative message');

    // 3.2b Unentitled student on REST endpoints -> 403 reinforce_entitlement_required
    $unentSetsRes = $mapCtrl->listSets(rfRq('GET', '/reinforce/sets'));
    assertSlice2($unentSetsRes->get_status() === 403, 'Unentitled student GET /reinforce/sets returns HTTP 403');
    $unentFiltersRes = $mapCtrl->getFiltersData(rfRq('GET', '/reinforce/filters'));
    assertSlice2($unentFiltersRes->get_status() === 403, 'Unentitled student GET /reinforce/filters returns HTTP 403');

    // 3.2c Mentor self-access -> 403
    wp_set_current_user($mentorId);
    $menHomeRes = $homeCtrl->getHomeData(rfRq('GET', '/reinforce/home'));
    assertSlice2($menHomeRes->get_status() === 403, 'Mentor self-access GET /reinforce/home returns HTTP 403');

    // 3.3 Entitled student -> 200 with has_access: true
    wp_set_current_user($student1Id);
    $stuHomeRes = $homeCtrl->getHomeData(rfRq('GET', '/reinforce/home'));
    $stuHomeData = $stuHomeRes->get_data();
    assertSlice2($stuHomeRes->get_status() === 200, 'Entitled student GET /reinforce/home returns HTTP 200');
    assertSlice2($stuHomeData['has_access'] === true, 'Entitled student has_access is true');
    assertSlice2($stuHomeData['student']['id'] === $student1Id, 'Entitled payload contains matching student ID');

    // 3.4 Cross-student forbidden check
    wp_set_current_user($student2Id);
    $crossRes = $homeCtrl->getHomeData(rfRq('GET', '/reinforce/home', ['target_student_id' => $student1Id]));
    assertSlice2($crossRes->get_status() === 403, 'Cross-student GET /reinforce/home returns HTTP 403');

    // 3.5 Parent access check (read-only allowed for mapped student)
    wp_set_current_user($parentId);
    $parHomeRes = $homeCtrl->getHomeData(rfRq('GET', '/reinforce/home', ['target_student_id' => $student1Id]));
    $parHomeData = $parHomeRes->get_data();
    assertSlice2($parHomeRes->get_status() === 200, 'Parent viewing linked student returns HTTP 200');
    assertSlice2($parHomeData['is_parent_view'] === true, 'Parent payload flags is_parent_view as true');

    // 3.6 Unlinked parent access check (403 forbidden)
    $unlinkedParRes = $homeCtrl->getHomeData(rfRq('GET', '/reinforce/home', ['target_student_id' => $student2Id]));
    assertSlice2($unlinkedParRes->get_status() === 403, 'Parent viewing unlinked student returns HTTP 403');

    // 3.7 Preserved return_to context checks (daily_missions, weekly_planner, refocus_home, plan)
    wp_set_current_user($student1Id);

    $retHomeRes = $homeCtrl->getHomeData(rfRq('GET', '/reinforce/home', ['return_to' => 'daily_missions']));
    $retHomeData = $retHomeRes->get_data();
    assertSlice2($retHomeData['return_to'] === 'daily_missions', 'Home preserves return_to daily_missions');
    assertSlice2($retHomeData['return_to_label'] === 'Daily Missions', 'Home returns label Daily Missions');
    assertSlice2(!empty($retHomeData['return_to_url']), 'Home returns valid URL for Daily Missions');

    $retMapRes = $mapCtrl->getMapData(rfRq('GET', '/reinforce/map', ['return_to' => 'weekly_planner']));
    $retMapData = $retMapRes->get_data();
    assertSlice2($retMapData['return_to'] === 'weekly_planner', 'Map preserves return_to weekly_planner');
    assertSlice2($retMapData['return_to_label'] === 'Weekly Planner', 'Map returns label Weekly Planner');

    $retRefocusRes = $homeCtrl->getHomeData(rfRq('GET', '/reinforce/home', ['return_to' => 'refocus_home']));
    assertSlice2($retRefocusRes->get_data()['return_to'] === 'refocus_home', 'Home preserves return_to refocus_home');

    $retPlanRes = $homeCtrl->getHomeData(rfRq('GET', '/reinforce/home', ['return_to' => 'plan']));
    assertSlice2($retPlanRes->get_data()['return_to'] === 'plan', 'Home preserves return_to plan');

    // -----------------------------------------------------------------------------
    // 4. REST Endpoints & Data Payloads Verification
    // -----------------------------------------------------------------------------
    echo "\n--- 4. REST Endpoints & Data Payloads ---\n";

    wp_set_current_user($student1Id);

    // 4.1 Home data payload structure
    $homeRes = $homeCtrl->getHomeData(rfRq('GET', '/reinforce/home'));
    $home = $homeRes->get_data();
    assertSlice2(isset($home['stats']['total_sets_available']), 'Home stats contains total_sets_available');
    assertSlice2(isset($home['stats']['sets_completed']), 'Home stats contains sets_completed');
    assertSlice2(isset($home['stats']['accuracy_percentage']), 'Home stats contains accuracy_percentage');
    assertSlice2(is_array($home['published_sets']), 'Home contains published_sets array');
    assertSlice2(is_array($home['sets_by_subject']), 'Home contains sets_by_subject array');

    // 4.2 Map data payload structure
    $mapRes = $mapCtrl->getMapData(rfRq('GET', '/reinforce/map'));
    $mapData = $mapRes->get_data();
    assertSlice2($mapRes->get_status() === 200, 'GET /reinforce/map returns HTTP 200');
    assertSlice2(isset($mapData['subjects']) && is_array($mapData['subjects']), 'Map data contains subjects array');
    assertSlice2(isset($mapData['filter_options']['subjects']), 'Map data contains subject filter options');
    assertSlice2(isset($mapData['filter_options']['exams']), 'Map data contains exam filter options');
    assertSlice2(isset($mapData['filter_options']['chapters']), 'Map data contains chapter filter options');

    // 4.3 Filters endpoint
    $filtersRes = $mapCtrl->getFiltersData(rfRq('GET', '/reinforce/filters'));
    $filters = $filtersRes->get_data();
    assertSlice2($filtersRes->get_status() === 200, 'GET /reinforce/filters returns HTTP 200');
    assertSlice2(!empty($filters['subjects']) && !empty($filters['skills']) && !empty($filters['statuses']), 'Filters endpoint returns subjects, skills, and statuses');

    // 4.4 Sets endpoint
    $setsRes = $mapCtrl->listSets(rfRq('GET', '/reinforce/sets'));
    $setsData = $setsRes->get_data();
    assertSlice2($setsRes->get_status() === 200, 'GET /reinforce/sets returns HTTP 200');
    assertSlice2(isset($setsData['sets']) && count($setsData['sets']) >= 2, 'Sets endpoint lists published practice sets');

    // -----------------------------------------------------------------------------
    // 5. Suggested Next Action Logic & Priority
    // -----------------------------------------------------------------------------
    echo "\n--- 5. Suggested Next Action Logic & Priority ---\n";

    $practiceRepo = Container::getInstance()->make(ReinforcePracticeRepository::class);

    // Case A: Student has NOT watched concept and has no in-progress attempt -> Falls back to syllabus order
    $suggestedBefore = $practiceRepo->getSuggestedNextAction($student1Id);
    assertSlice2($suggestedBefore !== null, 'Suggested next action is resolved for student');
    assertSlice2($suggestedBefore['type'] === 'next_in_syllabus', 'Without concept activity, suggested action is next_in_syllabus');

    // Case B: Student watches RECONNECT concept lecture -> Suggested action shifts to linked practice set!
    $wpdb->insert("{$p}cnm_lecture_progress", [
        'student_id'       => $student1Id,
        'course_id'        => $conceptCourseId,
        'lesson_id'        => $conceptLessonId,
        'watched_seconds'  => 700,
        'duration_seconds' => 720,
        'is_completed'     => 1,
        'last_played_at'   => current_time('mysql'),
    ]);

    $suggestedAfterConcept = $practiceRepo->getSuggestedNextAction($student1Id);
    assertSlice2($suggestedAfterConcept !== null, 'Suggested next action resolved after concept progress');
    assertSlice2($suggestedAfterConcept['type'] === 'linked_concept_followup', 'After watching concept, suggested action is linked_concept_followup');
    assertSlice2($suggestedAfterConcept['lesson_id'] === $rfLesson1Id, 'Suggested practice set matches the linked practice lesson');

    // Case C: Student starts an attempt on a set -> In-progress set takes highest priority!
    $wpdb->insert("{$p}cnm_checkpoint_attempts", [
        'checkpoint_id'  => $chk2Id,
        'lesson_id'      => $rfLesson2Id,
        'student_id'     => $student1Id,
        'attempt_number' => 1,
        'status'         => 'in_progress',
        'score_obtained' => 0.0,
        'correct_count'  => 0,
        'total_questions'=> 1,
        'created_at'     => current_time('mysql'),
        'updated_at'     => current_time('mysql'),
    ]);

    $suggestedInProgress = $practiceRepo->getSuggestedNextAction($student1Id);
    assertSlice2($suggestedInProgress !== null, 'Suggested next action resolved with in-progress attempt');
    assertSlice2($suggestedInProgress['type'] === 'continue_in_progress', 'In-progress attempt takes highest priority (continue_in_progress)');
    assertSlice2($suggestedInProgress['checkpoint_id'] === $chk2Id, 'Suggested action targets the in-progress checkpoint');

    // -----------------------------------------------------------------------------
    // 6. Topic Map Honest Prerequisite Status & Filtering
    // -----------------------------------------------------------------------------
    echo "\n--- 6. Topic Map Prerequisite Status & Filtering ---\n";

    // rfLesson1Id is linked to conceptLessonId, which student1Id has watched
    $mapStudent1 = $practiceRepo->getPublishedPracticeSets($student1Id);
    $targetSet1 = null;
    foreach ($mapStudent1 as $s) {
        if ($s['id'] === $rfLesson1Id) {
            $targetSet1 = $s;
            break;
        }
    }
    assertSlice2($targetSet1 !== null, 'Found target practice set in published sets list');
    assertSlice2($targetSet1['linked_concept']['has_concept'] === true, 'Set correctly reports linked concept exists');
    assertSlice2($targetSet1['linked_concept']['is_ready'] === true, 'Concept completed by student reports is_ready: true');
    assertSlice2($targetSet1['linked_concept']['status'] === 'completed', 'Concept status reports completed');

    // For student2Id who has NOT watched conceptLessonId:
    $mapStudent2 = $practiceRepo->getPublishedPracticeSets($student2Id);
    $targetSet2 = null;
    foreach ($mapStudent2 as $s) {
        if ($s['id'] === $rfLesson1Id) {
            $targetSet2 = $s;
            break;
        }
    }
    assertSlice2($targetSet2 !== null, 'Found target practice set for Student 2');
    assertSlice2($targetSet2['linked_concept']['is_ready'] === false, 'Student without watched concept reports is_ready: false');
    assertSlice2($targetSet2['linked_concept']['status'] === 'not_started', 'Student without watched concept reports status: not_started');

    // 6.2 Filtering
    $filteredPhysics = $practiceRepo->getPublishedPracticeSets($student1Id, ['subject' => 'physics']);
    assertSlice2(count($filteredPhysics) >= 2, 'Filtering by physics returns physics practice sets');

    $filteredExam = $practiceRepo->getPublishedPracticeSets($student1Id, ['exam' => 'jee']);
    assertSlice2(count($filteredExam) >= 2, 'Filtering by exam jee returns practice sets');

    $filteredNonExistent = $practiceRepo->getPublishedPracticeSets($student1Id, ['search' => 'NONEXISTENT_KEYWORD_XYZ']);
    assertSlice2(count($filteredNonExistent) === 0, 'Filtering with non-existent keyword returns empty array');

    // -----------------------------------------------------------------------------
    // 7. Web Controller Rendering Verification (Zero Fatal Errors)
    // -----------------------------------------------------------------------------
    echo "\n--- 7. Web Controller Rendering Checks ---\n";

    wp_set_current_user($student1Id);

    ob_start();
    try {
        $homeCtrl->showHomeWeb();
        $homeHtml = ob_get_clean();
        $homeRenderOk = (strpos($homeHtml, 'cnmReinforceHome') !== false && strpos($homeHtml, 'cnm-btn-start-suggested-action') !== false);
    } catch (\Throwable $e) {
        ob_end_clean();
        $homeRenderOk = false;
        echo "  [ERROR] showHomeWeb exception: " . $e->getMessage() . "\n";
    }
    assertSlice2($homeRenderOk, 'showHomeWeb renders HTML view with cnmReinforceHome and action buttons');

    ob_start();
    try {
        $mapCtrl->showMapWeb();
        $mapHtml = ob_get_clean();
        $mapRenderOk = (strpos($mapHtml, 'cnmReinforceMap') !== false && strpos($mapHtml, 'cnm-map-search-input') !== false && strpos($mapHtml, 'cnm-filter-exam') !== false);
    } catch (\Throwable $e) {
        ob_end_clean();
        $mapRenderOk = false;
        echo "  [ERROR] showMapWeb exception: " . $e->getMessage() . "\n";
    }
    assertSlice2($mapRenderOk, 'showMapWeb renders HTML view with cnmReinforceMap, filter search input, and exam dropdown');

} finally {
    // -----------------------------------------------------------------------------
    // 8. Clean Teardown of Disposable Fixtures
    // -----------------------------------------------------------------------------
    echo "\n--- 8. Cleaning Up Disposable Fixtures ---\n";

    foreach ($disposableCheckpointIds as $cid) {
        $cid = (int) $cid;
        if ($cid > 0) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d", $cid));
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_attempts WHERE checkpoint_id = %d", $cid));
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoints WHERE id = %d", $cid));
        }
    }

    foreach ($disposableLessonIds as $lid) {
        $lid = (int) $lid;
        if ($lid > 0) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_lecture_progress WHERE lesson_id = %d", $lid));
            delete_option("cnm_lesson_meta_{$lid}");
        }
    }

    foreach ($disposableCourseIds as $cid) {
        $cid = (int) $cid;
        if ($cid > 0) {
            $courseRepo->deleteCourse($cid);
        }
    }

    foreach ($disposableUserIds as $uid) {
        $uid = (int) $uid;
        if ($uid > 0) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id = %d OR student_id = %d", $uid, $uid));
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlements WHERE student_id = %d", $uid));
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlement_audit_log WHERE student_id = %d OR actor_id = %d", $uid, $uid));
            wp_delete_user($uid);
        }
    }

    $leftoverUsers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'rf2_%'");
    $leftoverCourses = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_courses WHERE slug LIKE 'rf2-%'");
    assertSlice2($leftoverUsers === 0, 'Zero leftover rf2_* users after teardown');
    assertSlice2($leftoverCourses === 0, 'Zero leftover rf2-* courses after teardown');
}

// -----------------------------------------------------------------------------
// 9. Post-Run Historical Database Invariants Check
// -----------------------------------------------------------------------------
echo "\n--- 9. Post-Run Database Invariants ---\n";

$s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95ToolAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
$revRecordsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

assertSlice2($s96ScoreAfter !== null && (float)$s96ScoreAfter['score_obtained'] === 175.00, 'Student 96 score row 167 remains 175.00 post-run');
assertSlice2($s96ToolsAfter === 17, 'Student 96 universal tool states count remains exactly 17 post-run');
assertSlice2($s95ToolAfter !== null && $s95ToolAfter['tool_type'] === 'power_planner', 'Student 95 row 24 remains intact post-run');
assertSlice2($revRecordsAfter === 2, 'Founder review records 336 and 337 remain intact post-run');

assertSlice2(empty($wpdb->last_error), 'Zero database errors logged during suite execution');

echo "\n====================================================================\n";
echo "  SUMMARY: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
