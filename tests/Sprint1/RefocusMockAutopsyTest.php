<?php
declare(strict_types=1);

/**
 * REFOCUS Mock Autopsy v1 — Focused Bounded Backend Verification Suite
 *
 * Covers all Section 15 & Section 16 requirements:
 * 1. Pre/post protected DB invariants (Student 96 score 167 = 175.00, 17 tool rows; Student 95 row 24; Founder reviews 336 & 337).
 * 2. Attempt ownership, auth (401), entitlement (403), cross-student read/write refusal (403), missing attempt (404),
 *    in-progress attempt refusal (400), restricted/unpublished source content redaction, and zero DB mutations on GET.
 * 3. Authoritative score & attempt immutability (wp_cnm_checkpoint_attempts & wp_cnm_test_scores byte-identical).
 * 4. Missing metadata ("Difficulty not tagged", "Topic not mapped", "Timing unavailable"), assisted/solution-viewed context,
 *    and aggregate-only manual test logs (zero fabricated question rows, explicit limitation notice).
 * 5. Classification validation (rejects "silly mistake" & invalid enums with 400; suggestions require explicit confirmation;
 *    correct answers flaggable without rewriting authoritative outcome).
 * 6. Accurate summary denominators, non-double-counting of contributing causes, marks-lost breakdown,
 *    N/A vs C priority rule, and Rank Snapshot self-rating immutability.
 * 7. Draft expected_version 409 conflicts.
 * 8. Idempotent correction-task & revision/reassessment creation, "Already added" live linkage, completing with 0 tasks,
 *    genuinely new custom correction later, and 5 strictly separated follow-through states (independent vs assisted reassessment).
 * 9. Ambiguous lost-response commit replay (200 idempotent_replay), modified draft after commit (409), and planner 409 conflict.
 * 10. Parent privacy (403 on writes; read-only GET strips private notes, reflections, and doubt links).
 * 11. Database read failures returning HTTP 503 unavailable (never fabricating empty history or zero errors) & zero invented XP.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\RefocusMockAutopsyController;
use CNM\Dashboard\App\Services\Refocus\MockAutopsyService;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\UniversalToolRepository;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function maOk(bool $cond, string $msg): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}" . PHP_EOL;
    } else {
        $failed++;
        echo "  [FAIL] {$msg}" . PHP_EOL;
    }
}

function maReq(string $method, string $route, array $params = []): WP_REST_Request
{
    $req = new WP_REST_Request($method, $route);
    if ($method === 'GET') {
        $req->set_query_params($params);
    } else {
        $req->set_header('content-type', 'application/json');
        $req->set_body((string) wp_json_encode($params));
    }
    return $req;
}

function maCleanupStudentFixtures(wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0 || in_array($uid, [95, 96], true)) {
        return;
    }
    $wpdb->delete($p . 'cnm_mock_autopsy_items', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_mock_autopsies', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_checkpoint_attempts', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_practice_events', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_practice_reassessment_attempts', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_practice_reassessments', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_review_items', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_test_scores', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_universal_tool_states', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_entitlements', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_entitlement_audit_log', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
    $wpdb->delete($p . 'cnm_xp_transactions', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_win_vault', ['student_id' => $uid]);
    delete_transient('cnm_test_ma_fail_' . $uid);
    wp_delete_user($uid);
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  REFOCUS MOCK AUTOPSY V1 FOCUSED BACKEND VERIFICATION" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// 1. Pre-test Protected DB Invariants
$s96ScoreBefore = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

maOk(
    $s96ScoreBefore
    && abs((float) $s96ScoreBefore['score_obtained'] - 175.00) < 0.01
    && $s96ToolsBefore === 17
    && !empty($s95Row24Before)
    && $rev336Before === 2,
    'Pre-test protected DB invariants verified intact (Student 96 score 167=175.00 & 17 tool rows, Student 95 row 24, Founder reviews 336/337)'
);

$createdUsers = [];
$createdCourseIds = [];
$createdLessonIds = [];
$createdCheckpointIds = [];
$createdQuestionIds = [];
$createdSubjectIds = [];
$createdTopicIds = [];
$createdSubTopicIds = [];

try {
    $ts = time() . '_' . wp_rand(100, 999);
    $entRepo = new EntitlementRepository();
    $courseRepo = new CourseRepository($entRepo, $wpdb);
    $toolRepo = new UniversalToolRepository();
    $planSvc = new PlanJourneyService($toolRepo);
    $practiceRepo = new PracticeLoopRepository($wpdb);
    $autopsySvc = new MockAutopsyService($wpdb, $toolRepo, $entRepo, $courseRepo, null, $practiceRepo, null, $planSvc);
    $ctrl = new RefocusMockAutopsyController($autopsySvc);

    // Create disposable fixture users
    $studentA = (int) wp_insert_user([
        'user_login'   => 'ma_fx_stu_a_' . $ts,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => "ma_fx_stu_a_{$ts}@example.test",
        'display_name' => 'Fixture Student A',
        'role'         => 'student',
    ]);
    $createdUsers[] = $studentA;
    update_user_meta($studentA, 'cnm_is_test_fixture', '1');
    $entRepo->grantEntitlement($studentA, 'refocus', ['source' => 'ma_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentA, 'reinforce', ['source' => 'ma_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentA, 'reconnect', ['source' => 'ma_test', 'is_unlimited' => true]);
    update_user_meta($studentA, 'cnm_student_entitlements', ['REFOCUS', 'REINFORCE', 'RECONNECT']);

    $studentB = (int) wp_insert_user([
        'user_login'   => 'ma_fx_stu_b_' . $ts,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => "ma_fx_stu_b_{$ts}@example.test",
        'display_name' => 'Fixture Student B',
        'role'         => 'student',
    ]);
    $createdUsers[] = $studentB;
    update_user_meta($studentB, 'cnm_is_test_fixture', '1');
    $entRepo->grantEntitlement($studentB, 'refocus', ['source' => 'ma_test', 'is_unlimited' => true]);
    update_user_meta($studentB, 'cnm_student_entitlements', ['REFOCUS']);

    $unentitledStudent = (int) wp_insert_user([
        'user_login'   => 'ma_fx_unent_' . $ts,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => "ma_fx_unent_{$ts}@example.test",
        'display_name' => 'Fixture Unentitled',
        'role'         => 'student',
    ]);
    $createdUsers[] = $unentitledStudent;
    update_user_meta($unentitledStudent, 'cnm_is_test_fixture', '1');

    $linkedParent = (int) wp_insert_user([
        'user_login'   => 'ma_fx_parent_' . $ts,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => "ma_fx_parent_{$ts}@example.test",
        'display_name' => 'Fixture Linked Parent',
        'role'         => 'parent',
    ]);
    $createdUsers[] = $linkedParent;
    update_user_meta($linkedParent, 'cnm_is_test_fixture', '1');
    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $linkedParent,
        'student_id'        => $studentA,
        'relationship_type' => 'parent',
        'share_token'       => 'ma_tok_' . $ts,
        'created_at'        => current_time('mysql'),
    ]);

    $unlinkedParent = (int) wp_insert_user([
        'user_login'   => 'ma_fx_stranger_p_' . $ts,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => "ma_fx_stranger_p_{$ts}@example.test",
        'display_name' => 'Fixture Unlinked Parent',
        'role'         => 'parent',
    ]);
    $createdUsers[] = $unlinkedParent;

    // 2A. Unauthenticated & Unentitled Checks + Honest Empty State
    wp_set_current_user(0);
    $unauthRes = $ctrl->getHomeData(maReq('GET', '/refocus/mock-autopsy'));
    maOk($unauthRes->get_status() === 401, 'Unauthenticated GET /refocus/mock-autopsy returns 401');

    wp_set_current_user($unentitledStudent);
    $unentRes = $ctrl->getHomeData(maReq('GET', '/refocus/mock-autopsy'));
    maOk($unentRes->get_status() === 403 && (($unentRes->get_data()['error_code'] ?? '') === 'entitlement_required'), 'Student without REFOCUS entitlement receives 403 entitlement_required');

    wp_set_current_user($studentA);
    $emptyHomeRes = $ctrl->getHomeData(maReq('GET', '/refocus/mock-autopsy'));
    $emptyHomeData = $emptyHomeRes->get_data();
    maOk(
        $emptyHomeRes->get_status() === 200
        && ($emptyHomeData['home_view']['counts']['total_eligible'] ?? -1) === 0
        && !empty($emptyHomeData['home_view']['empty_state']['reinforce_url']),
        'First-time student with 0 completed tests gets honest empty state with route to eligible REINFORCE assessments'
    );

    // Seed disposable academic taxonomy, RECONNECT concept lesson, REINFORCE practice lesson & checkpoint
    $wpdb->insert($p . 'cnm_academic_subjects', [
        'subject_name' => 'FX Physics ' . $ts,
    ]);
    $subjId = (int) $wpdb->insert_id;
    $createdSubjectIds[] = $subjId;

    $wpdb->insert($p . 'cnm_academic_topics', [
        'subject_id'      => $subjId,
        'topic_name'      => 'Rotational Dynamics FX',
        'is_test_fixture' => 1,
    ]);
    $topicCId = (int) $wpdb->insert_id;
    $createdTopicIds[] = $topicCId;

    $wpdb->insert($p . 'cnm_academic_sub_topics', [
        'topic_id'        => $topicCId,
        'sub_topic_name'  => 'Moment of Inertia FX',
        'is_test_fixture' => 1,
    ]);
    $subTopicCId = (int) $wpdb->insert_id;
    $createdSubTopicIds[] = $subTopicCId;

    $wpdb->insert($p . 'cnm_academic_sub_topics', [
        'topic_id'        => $topicCId,
        'sub_topic_name'  => 'Angular Momentum FX',
        'is_test_fixture' => 1,
    ]);
    $subTopicNAId = (int) $wpdb->insert_id;
    $createdSubTopicIds[] = $subTopicNAId;

    // Seed student-owned Rank Snapshot self-ratings: subTopicC = 'C', subTopicNA = 'N/A'
    $rankSnapPayload = [
        'subtopic_ratings' => [
            (string) $subTopicCId  => ['rating' => 'C'],
            (string) $subTopicNAId => ['rating' => 'N/A'],
        ],
    ];
    $toolRepo->saveState($studentA, 'rank_snapshot', 'default', $rankSnapPayload);
    $rankSnapRowBefore = $wpdb->get_row($wpdb->prepare(
        "SELECT id, data, updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'rank_snapshot' LIMIT 1",
        $studentA
    ), ARRAY_A);

    // Seed RECONNECT concept course & lesson + REINFORCE practice course & lesson
    $wpdb->insert($p . 'cnm_courses', [
        'slug'            => 'fx-reconnect-phys-' . $ts,
        'title'           => 'FX RECONNECT Physics',
        'product_code'    => 'reconnect',
        'status'          => 'published',
        'is_test_fixture' => 1,
        'created_at'      => current_time('mysql'),
        'updated_at'      => current_time('mysql'),
    ]);
    $conceptCourseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $conceptCourseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'       => $conceptCourseId,
        'slug'            => 'fx-concept-rotational-' . $ts,
        'title'           => 'Concept Lesson: Moment of Inertia',
        'media_provider'  => 'local_fixture',
        'media_reference' => 'fx_concept_' . $ts,
        'status'          => 'published',
        'created_at'      => current_time('mysql'),
        'updated_at'      => current_time('mysql'),
    ]);
    $conceptLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $conceptLessonId;
    $courseRepo->saveLessonMeta($conceptLessonId, [
        'subject_id'   => $subjId,
        'topic_id'     => $topicCId,
        'sub_topic_id' => $subTopicCId,
    ]);

    $wpdb->insert($p . 'cnm_courses', [
        'slug'            => 'fx-reinforce-phys-' . $ts,
        'title'           => 'FX REINFORCE Physics',
        'product_code'    => 'reinforce',
        'status'          => 'published',
        'is_test_fixture' => 1,
        'created_at'      => current_time('mysql'),
        'updated_at'      => current_time('mysql'),
    ]);
    $reinforceCourseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $reinforceCourseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'       => $reinforceCourseId,
        'slug'            => 'fx-practice-rotational-' . $ts,
        'title'           => 'REINFORCE Practice: Rotational Motion',
        'media_provider'  => 'local_fixture',
        'media_reference' => 'fx_practice_' . $ts,
        'status'          => 'published',
        'created_at'      => current_time('mysql'),
        'updated_at'      => current_time('mysql'),
    ]);
    $practiceLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $practiceLessonId;
    $courseRepo->saveLessonMeta($practiceLessonId, [
        'subject_id'                => $subjId,
        'topic_id'                  => $topicCId,
        'linked_concept_lesson_id'  => $conceptLessonId,
        'linked_practice_lesson_id' => $practiceLessonId,
    ]);

    // Restricted / draft course for removed-content redaction check
    $wpdb->insert($p . 'cnm_courses', [
        'slug'            => 'fx-draft-course-' . $ts,
        'title'           => 'FX Unpublished Course',
        'product_code'    => 'reinforce',
        'status'          => 'draft',
        'is_test_fixture' => 1,
        'created_at'      => current_time('mysql'),
        'updated_at'      => current_time('mysql'),
    ]);
    $draftCourseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $draftCourseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'       => $draftCourseId,
        'slug'            => 'fx-draft-lesson-' . $ts,
        'title'           => 'Unpublished Lesson',
        'media_provider'  => 'local_fixture',
        'media_reference' => 'fx_draft_' . $ts,
        'status'          => 'draft',
        'created_at'      => current_time('mysql'),
        'updated_at'      => current_time('mysql'),
    ]);
    $draftLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $draftLessonId;

    $wpdb->insert($p . 'cnm_checkpoints', [
        'lesson_id'          => $practiceLessonId,
        'title'              => 'Rotational Motion Chapter Test [FIXTURE]',
        'passing_percentage' => 75,
        'status'             => 'published',
        'version'            => 1,
    ]);
    $chkId = (int) $wpdb->insert_id;
    $createdCheckpointIds[] = $chkId;

    // 4 questions covering:
    // Q1: Incorrect, Medium, mapped to subTopicC ('C' in Rank Snapshot)
    // Q2: Unattempted, missing difficulty tag, mapped to subTopicNA ('N/A' in Rank Snapshot)
    // Q3: Incorrect, Hard, missing topic mapping ("Topic not mapped"), recorded time_spent_seconds = 95
    // Q4: Correct, Easy, mapped to subTopicC, assisted (solution_viewed during practice -> not independent success)
    $qDefs = [
        [
            'order_index'   => 1,
            'question_text' => 'Find the moment of inertia of a uniform disc about its tangent in plane.',
            'choices'       => [
                ['id' => 'a', 'text' => '(1/2) MR^2', 'is_correct' => false],
                ['id' => 'b', 'text' => '(5/4) MR^2', 'is_correct' => true],
            ],
            'explanation'   => 'By parallel axis theorem: I = (1/4)MR^2 + MR^2 = (5/4)MR^2.',
            'difficulty'    => 'medium',
            'subject_id'    => $subjId,
            'topic_id'      => $topicCId,
            'sub_topic_id'  => $subTopicCId,
        ],
        [
            'order_index'   => 2,
            'question_text' => 'A skater pulls their arms in with negligible external torque. Angular speed?',
            'choices'       => [
                ['id' => 'a', 'text' => 'Unchanged', 'is_correct' => false],
                ['id' => 'b', 'text' => 'Increases', 'is_correct' => true],
            ],
            'explanation'   => 'L = I * omega is conserved; decreasing I increases omega.',
            'difficulty'    => '',
            'subject_id'    => $subjId,
            'topic_id'      => $topicCId,
            'sub_topic_id'  => $subTopicNAId,
        ],
        [
            'order_index'   => 3,
            'question_text' => 'Compute net torque for F = (2i + 3j) N at r = (i - j) m.',
            'choices'       => [
                ['id' => 'a', 'text' => '5k N·m', 'is_correct' => true],
                ['id' => 'b', 'text' => '-5k N·m', 'is_correct' => false],
            ],
            'explanation'   => 'tau = r x F = (1*3 - (-1)*2)k = 5k N·m.',
            'difficulty'    => 'hard',
            'subject_id'    => null,
            'topic_id'      => null,
            'sub_topic_id'  => null,
        ],
        [
            'order_index'   => 4,
            'question_text' => 'Condition for pure rolling without slipping on a fixed horizontal surface.',
            'choices'       => [
                ['id' => 'a', 'text' => 'v_cm = R * omega', 'is_correct' => true],
                ['id' => 'b', 'text' => 'v_cm = 2R * omega', 'is_correct' => false],
            ],
            'explanation'   => 'Contact point velocity is v_cm - R*omega = 0.',
            'difficulty'    => 'easy',
            'subject_id'    => $subjId,
            'topic_id'      => $topicCId,
            'sub_topic_id'  => $subTopicCId,
        ],
    ];

    $qIds = [];
    $snapshotQuestions = [];
    foreach ($qDefs as $qd) {
        $correctChoiceId = 'a';
        foreach ($qd['choices'] as $chItem) {
            if (!empty($chItem['is_correct'])) {
                $correctChoiceId = (string) $chItem['id'];
            }
        }
        $wpdb->insert($p . 'cnm_checkpoint_questions', [
            'checkpoint_id'     => $chkId,
            'question_text'     => $qd['question_text'],
            'choices'           => wp_json_encode($qd['choices']),
            'correct_choice_id' => $correctChoiceId,
            'explanation'       => $qd['explanation'],
            'sort_order'        => $qd['order_index'],
            'subject_id'        => $qd['subject_id'],
            'topic_id'          => $qd['topic_id'],
            'sub_topic_id'      => $qd['sub_topic_id'],
            'created_at'        => current_time('mysql'),
            'updated_at'        => current_time('mysql'),
        ]);
        $newQId = (int) $wpdb->insert_id;
        $createdQuestionIds[] = $newQId;
        $qIds[] = $newQId;
        $snapQ = [
            'id'                => $newQId,
            'question_text'     => $qd['question_text'],
            'choices'           => $qd['choices'],
            'correct_choice_id' => $correctChoiceId,
            'explanation'       => $qd['explanation'],
            'subject_id'        => $qd['subject_id'],
            'topic_id'          => $qd['topic_id'],
            'sub_topic_id'      => $qd['sub_topic_id'],
        ];
        if ($qd['difficulty'] !== '') {
            $snapQ['difficulty'] = $qd['difficulty'];
        }
        $snapshotQuestions[] = $snapQ;
    }

    // Completed attempt for Student A (+4 / -1 scheme: 1 correct (+4), 2 incorrect (-2), 1 unattempted (0) => 2 / 16)
    $detailedResults = [
        [
            'question_id'    => $qIds[0],
            'user_choice'    => 'a',
            'correct_choice' => 'b',
            'is_correct'     => false,
            'is_unattempted' => false,
            'subject_id'     => $subjId,
            'topic_id'       => $topicCId,
            'sub_topic_id'   => $subTopicCId,
        ],
        [
            'question_id'    => $qIds[1],
            'user_choice'    => null,
            'correct_choice' => 'b',
            'is_correct'     => false,
            'is_unattempted' => true,
            'subject_id'     => $subjId,
            'topic_id'       => $topicCId,
            'sub_topic_id'   => $subTopicNAId,
        ],
        [
            'question_id'        => $qIds[2],
            'user_choice'        => 'b',
            'correct_choice'     => 'a',
            'is_correct'         => false,
            'is_unattempted'     => false,
            'time_spent_seconds' => 95,
        ],
        [
            'question_id'    => $qIds[3],
            'user_choice'    => 'a',
            'correct_choice' => 'a',
            'is_correct'     => true,
            'is_unattempted' => false,
            'subject_id'     => $subjId,
            'topic_id'       => $topicCId,
            'sub_topic_id'   => $subTopicCId,
        ],
    ];

    $snapshotData = [
        'checkpoint_version' => 1,
        'marking_scheme'     => [
            'correct'        => 4,
            'incorrect'      => -1,
            'unattempted'    => 0,
            'max_marks'      => 16,
            'score_obtained' => 2,
        ],
        'questions'          => $snapshotQuestions,
    ];

    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'       => wp_generate_uuid4(),
        'action_id'          => 'fx_att_main_' . $ts,
        'checkpoint_id'      => $chkId,
        'lesson_id'          => $practiceLessonId,
        'student_id'         => $studentA,
        'attempt_number'     => 1,
        'status'             => 'completed',
        'checkpoint_version' => 1,
        'score_percentage'   => 25.00,
        'score_obtained'     => 2.00,
        'total_questions'    => 4,
        'correct_count'      => 1,
        'incorrect_count'    => 2,
        'unattempted_count'  => 1,
        'snapshot_data'      => wp_json_encode($snapshotData),
        'detailed_results'   => wp_json_encode($detailedResults),
        'created_at'         => current_time('mysql'),
        'updated_at'         => current_time('mysql'),
        'submitted_at'       => current_time('mysql'),
    ]);
    $attemptAId = (int) $wpdb->insert_id;

    // Record solution_viewed engagement on Q4 (correct answer that was assisted, not independent!)
    $practiceRepo->recordEvent($studentA, $practiceLessonId, $chkId, 1, $qIds[3], PracticeLoopRepository::EVENT_SOLUTION, 'ma_q4_sol_' . $ts, null, true);
    $practiceRepo->recordEvent($studentA, $practiceLessonId, $chkId, 1, $qIds[3], PracticeLoopRepository::EVENT_FIRST_ANSWER, 'ma_q4_ans_' . $ts, 'a');

    // In-progress attempt (must be rejected with 400 and zero solution leak)
    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'       => wp_generate_uuid4(),
        'action_id'          => 'fx_att_inprog_' . $ts,
        'checkpoint_id'      => $chkId,
        'lesson_id'          => $practiceLessonId,
        'student_id'         => $studentA,
        'attempt_number'     => 99,
        'status'             => 'in_progress',
        'checkpoint_version' => 1,
        'total_questions'    => 4,
        'snapshot_data'      => wp_json_encode($snapshotData),
        'created_at'         => current_time('mysql'),
        'updated_at'         => current_time('mysql'),
    ]);
    $inProgressAttemptId = (int) $wpdb->insert_id;

    // Restricted / removed source content completed attempt
    $wpdb->insert($p . 'cnm_checkpoints', [
        'lesson_id'          => $draftLessonId,
        'title'              => 'Archived Assessment [FIXTURE]',
        'passing_percentage' => 70,
        'status'             => 'draft',
        'version'            => 1,
    ]);
    $draftChkId = (int) $wpdb->insert_id;
    $createdCheckpointIds[] = $draftChkId;

    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'       => wp_generate_uuid4(),
        'action_id'          => 'fx_att_restr_' . $ts,
        'checkpoint_id'      => $draftChkId,
        'lesson_id'          => $draftLessonId,
        'student_id'         => $studentA,
        'attempt_number'     => 1,
        'status'             => 'completed',
        'checkpoint_version' => 1,
        'score_percentage'   => 50.00,
        'score_obtained'     => 1.00,
        'total_questions'    => 2,
        'correct_count'      => 1,
        'incorrect_count'    => 1,
        'unattempted_count'  => 0,
        'snapshot_data'      => wp_json_encode(['questions' => [
            ['id' => 999001, 'question_text' => 'SECRET RESTRICTED PROMPT', 'choices' => [['id' => 'a', 'text' => 'SECRET ANSWER', 'is_correct' => true]], 'explanation' => 'SECRET EXPLANATION'],
        ]]),
        'detailed_results'   => wp_json_encode([
            ['question_id' => 999001, 'user_choice' => 'b', 'correct_choice' => 'a', 'is_correct' => false],
        ]),
        'created_at'         => current_time('mysql'),
        'updated_at'         => current_time('mysql'),
        'submitted_at'       => current_time('mysql'),
    ]);
    $restrictedAttemptId = (int) $wpdb->insert_id;

    // Aggregate-only manual test score row for Student A
    $wpdb->insert($p . 'cnm_test_scores', [
        'student_id'        => $studentA,
        'test_id'           => 0,
        'score_percentage'  => 60.00,
        'score_obtained'    => 180.00,
        'max_marks'         => 300.00,
        'correct_count'     => 50,
        'incorrect_count'   => 20,
        'unattempted_count' => 5,
        'attempt_date'      => gmdate('Y-m-d'),
        'is_manual'         => 1,
        'test_source'       => 'manual_student',
        'test_name_custom'  => 'Manual Coaching Mock #4 [FIXTURE]',
    ]);
    $manualScoreId = (int) $wpdb->insert_id;

    // Snapshot authoritative attempt & score rows BEFORE any Mock Autopsy calls
    $origAttemptHash = hash('sha256', (string) wp_json_encode($wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$p}cnm_checkpoint_attempts WHERE id = %d",
        $attemptAId
    ), ARRAY_A)));
    $origScoreHash = hash('sha256', (string) wp_json_encode($wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$p}cnm_test_scores WHERE score_id = %d",
        $manualScoreId
    ), ARRAY_A)));

    // 2B. Zero DB mutations on GET + Attempt Ownership & Restricted Content Checks
    wp_set_current_user($studentA);
    $homeRes = $ctrl->getHomeData(maReq('GET', '/refocus/mock-autopsy'));
    $homeData = $homeRes->get_data();
    $attRes = $ctrl->getAttemptData(maReq('GET', '/refocus/mock-autopsy/attempt', ['attempt_id' => $attemptAId]));
    $attWs = $attRes->get_data()['workspace'] ?? [];

    $autopsiesCreatedOnGet = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_mock_autopsies WHERE student_id = %d",
        $studentA
    ));
    maOk(
        $homeRes->get_status() === 200
        && $attRes->get_status() === 200
        && $autopsiesCreatedOnGet === 0
        && ($attWs['autopsy']['review_status'] ?? '') === 'not_started',
        'GET /refocus/mock-autopsy and GET /attempt perform zero DB writes and report Not started'
    );

    $notFoundRes = $ctrl->getAttemptData(maReq('GET', '/refocus/mock-autopsy/attempt', ['attempt_id' => 99999999]));
    maOk($notFoundRes->get_status() === 404, 'Non-existent attempt_id returns 404 attempt_not_found');

    $inProgRes = $ctrl->getAttemptData(maReq('GET', '/refocus/mock-autopsy/attempt', ['attempt_id' => $inProgressAttemptId]));
    maOk(
        $inProgRes->get_status() === 400
        && strpos((string) wp_json_encode($inProgRes->get_data()), '5/4') === false,
        'In-progress attempt is rejected with 400 and leaks zero solutions'
    );

    $restrictedRes = $ctrl->getAttemptData(maReq('GET', '/refocus/mock-autopsy/attempt', ['attempt_id' => $restrictedAttemptId]));
    $restrictedRaw = (string) wp_json_encode($restrictedRes->get_data());
    $rQ0 = $restrictedRes->get_data()['workspace']['questions'][0] ?? [];
    maOk(
        $restrictedRes->get_status() === 200
        && !empty($rQ0['content_restricted'])
        && $rQ0['question_text'] === null
        && $rQ0['explanation'] === null
        && strpos($restrictedRaw, 'SECRET RESTRICTED PROMPT') === false
        && strpos($restrictedRaw, 'SECRET ANSWER') === false,
        'Removed/unpublished source course content is redacted from analysis API while preserving score summary'
    );

    // Cross-student read & write refusal
    wp_set_current_user($studentB);
    $crossReadRes = $ctrl->getAttemptData(maReq('GET', '/refocus/mock-autopsy/attempt', ['attempt_id' => $attemptAId]));
    $crossWriteRes = $ctrl->saveQuestionReview(maReq('POST', '/refocus/mock-autopsy/question/save', [
        'action_id'        => 'cross_w_1',
        'attempt_id'       => $attemptAId,
        'expected_version' => 0,
        'question_id'      => $qIds[0],
        'primary_cause'    => 'Concept gap',
    ]));
    $crossParamWriteRes = $ctrl->saveQuestionReview(maReq('POST', '/refocus/mock-autopsy/question/save', [
        'action_id'         => 'cross_w_2',
        'target_student_id' => $studentA,
        'attempt_id'        => $attemptAId,
        'expected_version'  => 0,
        'question_id'       => $qIds[0],
        'primary_cause'     => 'Concept gap',
    ]));
    maOk(
        $crossReadRes->get_status() === 403
        && $crossWriteRes->get_status() === 403
        && $crossParamWriteRes->get_status() === 403,
        'Cross-student attempt reads and writes are strictly rejected with 403'
    );

    // 3. Missing Metadata, Assisted Context, Unconfirmed Suggestions & Aggregate-Only Record
    wp_set_current_user($studentA);
    $qsById = [];
    foreach (($attWs['questions'] ?? []) as $qItem) {
        $qsById[(int) $qItem['question_id']] = $qItem;
    }
    maOk(
        ($qsById[$qIds[1]]['difficulty_label'] ?? '') === 'Difficulty not tagged'
        && ($qsById[$qIds[0]]['timing_label'] ?? '') === 'Timing unavailable'
        && ($qsById[$qIds[2]]['topic_label'] ?? '') === 'Topic not mapped'
        && ($qsById[$qIds[2]]['timing_label'] ?? '') === '1m 35s'
        && ($qsById[$qIds[3]]['attempt_context'] ?? '') === 'solution_viewed'
        && ($qsById[$qIds[3]]['is_independent_success'] ?? true) === false,
        'Missing metadata renders "Difficulty not tagged", "Topic not mapped", "Timing unavailable" while recorded timing and solution_viewed context are preserved'
    );

    maOk(
        !empty($qsById[$qIds[1]]['suggestion']['cause'])
        && ($qsById[$qIds[1]]['is_classification_confirmed'] ?? true) === false
        && ($qsById[$qIds[1]]['review_status'] ?? '') === 'not_reviewed',
        'Suggestions are clearly labelled and remain unconfirmed until explicitly saved by the student'
    );

    $aggRes = $ctrl->getAttemptData(maReq('GET', '/refocus/mock-autopsy/attempt', ['score_id' => $manualScoreId]));
    $aggWs = $aggRes->get_data()['workspace'] ?? [];
    maOk(
        $aggRes->get_status() === 200
        && ($aggWs['attempt']['is_aggregate_only'] ?? false) === true
        && ($aggWs['attempt']['is_self_reported'] ?? false) === true
        && ($aggWs['questions'] ?? ['non_empty']) === []
        && !empty($aggWs['attempt']['data_limitation_notice'])
        && ($aggWs['follow_through']['reassessment_available'] ?? true) === false,
        'Aggregate-only manual test record fabricates 0 question rows, labels itself self-reported, and marks reassessment unavailable'
    );

    // 4. Classification Validation ("silly mistake" & invalid enum rejected; valid save & correct-question flag)
    $sillyRes = $ctrl->saveQuestionReview(maReq('POST', '/refocus/mock-autopsy/question/save', [
        'action_id'        => 'ma_silly_' . $ts,
        'attempt_id'       => $attemptAId,
        'expected_version' => 0,
        'question_id'      => $qIds[0],
        'primary_cause'    => 'silly mistake',
    ]));
    $badEnumRes = $ctrl->saveQuestionReview(maReq('POST', '/refocus/mock-autopsy/question/save', [
        'action_id'        => 'ma_badenum_' . $ts,
        'attempt_id'       => $attemptAId,
        'expected_version' => 0,
        'question_id'      => $qIds[0],
        'primary_cause'    => 'Invented quantum error',
    ]));
    maOk(
        $sillyRes->get_status() === 400
        && $badEnumRes->get_status() === 400,
        'Classification validation rejects "silly mistake" and unknown taxonomy codes with 400'
    );

    // Save Q1 with Concept gap + 2 contributing causes + private note
    $saveQ1Res = $ctrl->saveQuestionReview(maReq('POST', '/refocus/mock-autopsy/question/save', [
        'action_id'                => 'ma_q1_save_' . $ts,
        'attempt_id'               => $attemptAId,
        'expected_version'         => 0,
        'question_id'              => $qIds[0],
        'primary_cause'            => 'Concept gap',
        'contributing_causes'      => ['Calculation or algebra', 'Time allocation'],
        'note'                     => 'Private student note: forgot parallel axis offset R^2.',
        'proposed_correction_type' => 'revisit_concept_lesson',
    ]));
    $verAfterQ1 = (int) ($saveQ1Res->get_data()['version'] ?? -1);
    maOk($saveQ1Res->get_status() === 200 && $verAfterQ1 === 1, 'Saved Q1 classification (Concept gap + contributing causes) -> version 1');

    // Save Q2 (unattempted, N/A topic) with Not studied yet
    $saveQ2Res = $ctrl->saveQuestionReview(maReq('POST', '/refocus/mock-autopsy/question/save', [
        'action_id'        => 'ma_q2_save_' . $ts,
        'attempt_id'       => $attemptAId,
        'expected_version' => $verAfterQ1,
        'question_id'      => $qIds[1],
        'primary_cause'    => 'Not studied yet',
        'note'             => 'Angular momentum chapter not covered yet.',
    ]));
    $verAfterQ2 = (int) ($saveQ2Res->get_data()['version'] ?? -1);

    // Flag Q4 (Correct answer) for uncertain reasoning WITHOUT rewriting its authoritative Correct result!
    $saveQ4FlagRes = $ctrl->saveQuestionReview(maReq('POST', '/refocus/mock-autopsy/question/save', [
        'action_id'             => 'ma_q4_flag_' . $ts,
        'attempt_id'            => $attemptAId,
        'expected_version'      => $verAfterQ2,
        'question_id'           => $qIds[3],
        'primary_cause'         => '',
        'is_flagged_for_review' => 1,
        'note'                  => 'Used solution during practice; need independent rework.',
    ]));
    $wsAfterQ4 = $saveQ4FlagRes->get_data()['workspace'] ?? [];
    $verAfterQ4 = (int) ($saveQ4FlagRes->get_data()['version'] ?? -1);

    $q4After = null;
    foreach (($wsAfterQ4['questions'] ?? []) as $qq) {
        if ((int) $qq['question_id'] === $qIds[3]) {
            $q4After = $qq;
        }
    }
    maOk(
        $saveQ4FlagRes->get_status() === 200
        && ($q4After['outcome'] ?? '') === 'correct'
        && ($q4After['is_flagged_for_review'] ?? false) === true,
        'Correct answer can be flagged for uncertain reasoning/review while keeping authoritative outcome = correct'
    );

    // 5. Accurate Summary Denominators, Non-Double-Counting, Marks-Lost Accounting & N/A vs C Priority
    // Error/flagged pool now has 4 questions: Q1 (Concept gap + 2 contrib), Q2 (Not studied yet), Q3 (unreviewed incorrect), Q4 (flagged correct without cause)
    // => 2 classified with specific cause out of 4 error/flagged questions, 2 unclassified shown separately!
    $ins = $wsAfterQ4['insights'] ?? [];
    $sumOfCauseCounts = 0;
    foreach (($ins['cause_breakdown'] ?? []) as $cb) {
        $sumOfCauseCounts += (int) ($cb['count'] ?? 0);
    }
    $topicsFollow = $ins['topics_needing_followup'] ?? [];
    $firstTopic = $topicsFollow[0] ?? [];
    $secondTopic = $topicsFollow[1] ?? [];
    $marksLoss = $ins['marks_loss_breakdown'] ?? [];

    maOk(
        (int) ($ins['classified_errors_count'] ?? -1) === 2
        && (int) ($ins['total_error_questions_count'] ?? -1) === 4
        && (int) ($ins['unclassified_questions_count'] ?? -1) === 2
        && $sumOfCauseCounts === 2
        && abs((float) ($marksLoss['missed_positive_marks'] ?? 0) - 12.0) < 0.01
        && abs((float) ($marksLoss['negative_penalty_marks'] ?? 0) - 2.0) < 0.01,
        'Insights report exact denominators (2 of 4 classified, 2 unclassified separately), zero double-counting of contributing causes, and exact marks lost (12 positive missed + 2 negative penalty)'
    );

    maOk(
        ($firstTopic['rank_snapshot_rating'] ?? '') === 'C'
        && ($secondTopic['rank_snapshot_rating'] ?? '') === 'N/A',
        'Topic priority preserves prerequisite/schedule policy: studied C concept gap ranks ahead of untouched N/A topic'
    );

    // 6. Draft expected_version Concurrency Conflict (409)
    $staleDraftRes = $ctrl->saveDraft(maReq('POST', '/refocus/mock-autopsy/draft/save', [
        'action_id'        => 'ma_stale_draft_' . $ts,
        'attempt_id'       => $attemptAId,
        'expected_version' => 0, // stale! current is $verAfterQ4
        'current_step'     => 2,
        'notes'            => 'Stale write attempt',
    ]));
    maOk(
        $staleDraftRes->get_status() === 409
        && (($staleDraftRes->get_data()['error_code'] ?? '') === 'version_conflict')
        && !empty($staleDraftRes->get_data()['workspace']),
        'Stale expected_version on draft save returns 409 version_conflict with authoritative workspace'
    );

    // Valid draft save at Step 2 with reflection note -> status = Draft on Home
    $validDraftRes = $ctrl->saveDraft(maReq('POST', '/refocus/mock-autopsy/draft/save', [
        'action_id'        => 'ma_valid_draft_' . $ts,
        'attempt_id'       => $attemptAId,
        'expected_version' => $verAfterQ4,
        'current_step'     => 2,
        'notes'            => 'Private reflection: always sketch axis offset before writing I.',
    ]));
    $verAfterDraft = (int) ($validDraftRes->get_data()['version'] ?? -1);
    $homeDuringDraft = $ctrl->getHomeData(maReq('GET', '/refocus/mock-autopsy'))->get_data()['home_view'] ?? [];
    $chkHomeCard = null;
    foreach (($homeDuringDraft['eligible_tests'] ?? []) as $et) {
        if (($et['attempt_key'] ?? '') === 'chk_' . $attemptAId) {
            $chkHomeCard = $et;
        }
    }
    maOk(
        $validDraftRes->get_status() === 200
        && ($chkHomeCard['review_status'] ?? '') === 'draft'
        && ($chkHomeCard['primary_action_label'] ?? '') === 'Continue analysis',
        'Saved draft restores at Step 2 and displays Draft / Continue analysis on Mock Autopsy Home'
    );

    // 7A. Complete aggregate manual test analysis with 0 tasks added (Section 8 & 13)
    $aggCompleteZeroRes = $ctrl->applyCorrections(maReq('POST', '/refocus/mock-autopsy/corrections/apply', [
        'action_id'         => 'ma_agg_zero_' . $ts,
        'score_id'          => $manualScoreId,
        'expected_version'  => 0,
        'complete_analysis' => 1,
        'notes'             => 'Reviewed manual mock paper offline.',
        'corrections'       => [
            [
                'correction_uid'  => 'cor_score_' . $manualScoreId . '_general',
                'action_type'     => 'targeted_independent_practice',
                'title'           => 'Skipped task',
                'schedule_choice' => 'skip',
            ],
        ],
    ]));
    maOk(
        $aggCompleteZeroRes->get_status() === 200
        && ($aggCompleteZeroRes->get_data()['workspace']['autopsy']['review_status'] ?? '') === 'reviewed'
        && (int) ($aggCompleteZeroRes->get_data()['summary']['tasks_created_count'] ?? -1) === 0,
        'Student can complete an analysis with 0 correction tasks selected'
    );

    // 7B. Seed unrelated existing commitment in canonical power_planner + test 409 planner_revision_conflict
    $todayStr = (new DateTimeImmutable('now', wp_timezone()))->format('Y-m-d');
    $unrelatedTaskRes = $planSvc->createTask($studentA, [
        'action_id' => 'unrelated_seed_' . $ts,
        'title'     => 'Existing Chemistry Organic Revision',
        'subject'   => 'Chemistry',
        'chapter'   => 'Aldehydes',
        'task_type' => 'Revision',
        'date'      => $todayStr,
        'duration'  => 45,
    ]);
    $unrelatedTaskId = (string) ($unrelatedTaskRes['task']['id'] ?? '');
    $currentPlanRev = (int) ($unrelatedTaskRes['revision'] ?? 1);

    // Concurrent planner edit increments revision behind Mock Autopsy's back -> stale expected_planner_revision -> 409
    $stalePlanConflictRes = $ctrl->applyCorrections(maReq('POST', '/refocus/mock-autopsy/corrections/apply', [
        'action_id'                 => 'ma_plan_stale_' . $ts,
        'attempt_id'                => $attemptAId,
        'expected_version'          => $verAfterDraft,
        'expected_planner_revision' => max(0, $currentPlanRev - 1),
        'complete_analysis'         => 1,
        'corrections'               => [
            [
                'correction_uid'    => 'cor_chk_' . $attemptAId . '_q' . $qIds[0],
                'action_type'       => 'revisit_concept_lesson',
                'title'             => 'Revisit Moment of Inertia concept lesson (Q1)',
                'subject_name'      => 'Physics',
                'topic_label'       => 'Moment of Inertia FX',
                'topic_id'          => $topicCId,
                'sub_topic_id'      => $subTopicCId,
                'question_id'       => $qIds[0],
                'question_ref'      => 'Q1',
                'estimated_minutes' => 30,
                'is_untimed'        => false,
                'schedule_choice'   => 'dated',
                'scheduled_date'    => $todayStr,
                'lesson_id'         => $conceptLessonId,
                'destination_url'   => site_url('/dashboard/courses/lesson/' . $conceptLessonId),
                'enqueue_revision'  => true,
            ],
        ],
    ]));
    maOk(
        $stalePlanConflictRes->get_status() === 409
        && (($stalePlanConflictRes->get_data()['error_code'] ?? '') === 'planner_revision_conflict')
        && (int) ($stalePlanConflictRes->get_data()['workspace']['planner_context']['planner_revision'] ?? -1) === $currentPlanRev,
        'Stale expected_planner_revision returns 409 planner_revision_conflict with refreshed canonical plan comparison'
    );

    // 8. Apply 2 corrections (1 dated + opt-in Revision/Reassessment, 1 unscheduled & untimed) + Lost-Response Replay & Modified-Draft 409
    $applyActionId = 'ma_apply_main_' . $ts;
    $applyCorrectionsList = [
        [
            'correction_uid'    => 'cor_chk_' . $attemptAId . '_q' . $qIds[0],
            'action_type'       => 'revisit_concept_lesson',
            'title'             => 'Revisit Moment of Inertia concept lesson (Q1)',
            'subject_name'      => 'Physics',
            'topic_label'       => 'Moment of Inertia FX',
            'topic_id'          => $topicCId,
            'sub_topic_id'      => $subTopicCId,
            'question_id'       => $qIds[0],
            'question_ref'      => 'Q1',
            'estimated_minutes' => 30,
            'is_untimed'        => false,
            'schedule_choice'   => 'dated',
            'scheduled_date'    => $todayStr,
            'lesson_id'         => $conceptLessonId,
            'destination_url'   => site_url('/dashboard/courses/lesson/' . $conceptLessonId),
            'enqueue_revision'  => true,
        ],
        [
            'correction_uid'   => 'cor_chk_' . $attemptAId . '_q' . $qIds[2],
            'action_type'      => 'rework_without_solution',
            'title'            => 'Rework Q3 net torque cross-product without solution',
            'subject_name'     => 'Physics',
            'topic_label'      => 'Torque Drill',
            'question_id'      => $qIds[2],
            'question_ref'     => 'Q3',
            'is_untimed'       => true,
            'schedule_choice'  => 'unscheduled',
            'enqueue_revision' => false, // not opted-in -> must NOT auto-enqueue Q3!
        ],
    ];

    $applyRes = $ctrl->applyCorrections(maReq('POST', '/refocus/mock-autopsy/corrections/apply', [
        'action_id'                 => $applyActionId,
        'attempt_id'                => $attemptAId,
        'expected_version'          => $verAfterDraft,
        'expected_planner_revision' => $currentPlanRev,
        'complete_analysis'         => 1,
        'notes'                     => 'Private reflection: always sketch axis offset before writing I.',
        'corrections'               => $applyCorrectionsList,
    ]));
    $applyData = $applyRes->get_data();
    $verAfterApply = (int) ($applyData['version'] ?? -1);

    // Lost-response replay with IDENTICAL action_id & payload (even though server version & planner revision already advanced!)
    $replayRes = $ctrl->applyCorrections(maReq('POST', '/refocus/mock-autopsy/corrections/apply', [
        'action_id'                 => $applyActionId,
        'attempt_id'                => $attemptAId,
        'expected_version'          => $verAfterDraft,
        'expected_planner_revision' => $currentPlanRev,
        'complete_analysis'         => 1,
        'notes'                     => 'Private reflection: always sketch axis offset before writing I.',
        'corrections'               => $applyCorrectionsList,
    ]));

    // Modified draft sent under ALREADY-COMMITTED action_id -> MUST return 409 action_already_committed_modified_draft!
    $modifiedAfterCommitRes = $ctrl->applyCorrections(maReq('POST', '/refocus/mock-autopsy/corrections/apply', [
        'action_id'                 => $applyActionId,
        'attempt_id'                => $attemptAId,
        'expected_version'          => $verAfterDraft,
        'expected_planner_revision' => $currentPlanRev,
        'complete_analysis'         => 1,
        'notes'                     => 'EDITED AFTER LOST RESPONSE',
        'corrections'               => $applyCorrectionsList,
    ]));

    $reviewQueueCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_review_items WHERE student_id = %d",
        $studentA
    ));
    $reassessCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_practice_reassessments WHERE student_id = %d",
        $studentA
    ));

    $planStateAfter = $toolRepo->getCurrentState($studentA, 'power_planner', 'default');
    $todayBlocks = $planStateAfter->data_decoded['planner'][$todayStr]['blocks'] ?? [];
    $unschedBlocks = $planStateAfter->data_decoded['unscheduled'] ?? [];

    maOk(
        $applyRes->get_status() === 200
        && $replayRes->get_status() === 200
        && !empty($replayRes->get_data()['idempotent_replay'])
        && $modifiedAfterCommitRes->get_status() === 409
        && (($modifiedAfterCommitRes->get_data()['error_code'] ?? '') === 'action_already_committed_modified_draft')
        && count($todayBlocks) === 2 // 1 pre-existing Chemistry task + 1 dated Q1 autopsy task (0 duplicates!)
        && count($unschedBlocks) === 1 // 1 unscheduled/untimed Q3 autopsy task
        && $reviewQueueCount === 1 // ONLY opted-in Q1 enqueued, Q3 NOT silently auto-enqueued!
        && $reassessCount === 1,
        'Idempotent planner & revision creation: 0 duplicates on lost-response replay, 409 on modified committed draft, unrelated tasks preserved, and only opted-in question enqueued'
    );

    // Verify "Already added" + Adding a genuinely new custom correction later + 5 separate follow-through states
    $wsReviewed = $replayRes->get_data()['workspace'] ?? [];
    $corMap = [];
    foreach (($wsReviewed['corrections'] ?? []) as $cItem) {
        $corMap[$cItem['correction_uid']] = $cItem;
    }
    $q1Cor = $corMap['cor_chk_' . $attemptAId . '_q' . $qIds[0]] ?? [];
    $q1TaskId = (string) ($q1Cor['linked_task']['task_id'] ?? '');

    // Add a genuinely NEW custom correction later under a fresh action_id -> must add 1 new task (not treated as retry of old action)
    $newCustomActionRes = $ctrl->applyCorrections(maReq('POST', '/refocus/mock-autopsy/corrections/apply', [
        'action_id'                 => 'ma_new_custom_later_' . $ts,
        'attempt_id'                => $attemptAId,
        'expected_version'          => $verAfterApply,
        'expected_planner_revision' => (int) ($wsReviewed['planner_context']['planner_revision'] ?? 0),
        'complete_analysis'         => 1,
        'corrections'               => [
            [
                'correction_uid'    => 'cor_chk_' . $attemptAId . '_custom_drill1',
                'action_type'       => 'calculation_or_reading_drill',
                'title'             => '15-min cross-product sign check drill',
                'estimated_minutes' => 15,
                'is_untimed'        => false,
                'schedule_choice'   => 'dated',
                'scheduled_date'    => $todayStr,
                'is_custom'         => true,
            ],
        ],
    ]));

    // Complete Q1 planner task via canonical PlanJourneyService -> verify correction_completed_count = 1 while reassessment stays pending (NOT mastered!)
    $planSvc->recordCompletion($studentA, $q1TaskId, $todayStr, 'Completed concept lesson review independently.', true);
    $wsAfterTaskDone = $ctrl->getAttemptData(maReq('GET', '/refocus/mock-autopsy/attempt', ['attempt_id' => $attemptAId]))->get_data()['workspace'] ?? [];
    $ftAfterTaskDone = $wsAfterTaskDone['follow_through'] ?? [];

    // Record an ASSISTED later checkpoint attempt first (hint viewed on Q1 -> assisted, NOT independent pass),
    // then submit the standalone INDEPENDENT reassessment pass -> verify independent vs assisted distinction!
    $reassessRow = $wpdb->get_row($wpdb->prepare(
        "SELECT id FROM {$p}cnm_practice_reassessments WHERE student_id = %d AND checkpoint_id = %d AND question_id = %d LIMIT 1",
        $studentA,
        $chkId,
        $qIds[0]
    ), ARRAY_A);
    $reassessId = (int) ($reassessRow['id'] ?? 0);

    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'       => wp_generate_uuid4(),
        'action_id'          => 'fx_att_later2_' . $ts,
        'checkpoint_id'      => $chkId,
        'lesson_id'          => $practiceLessonId,
        'student_id'         => $studentA,
        'attempt_number'     => 2,
        'status'             => 'completed',
        'checkpoint_version' => 1,
        'score_percentage'   => 100.00,
        'score_obtained'     => 16.00,
        'total_questions'    => 4,
        'correct_count'      => 4,
        'incorrect_count'    => 0,
        'unattempted_count'  => 0,
        'snapshot_data'      => wp_json_encode($snapshotData),
        'detailed_results'   => wp_json_encode([
            ['question_id' => $qIds[0], 'user_choice' => 'b', 'correct_choice' => 'b', 'is_correct' => true, 'is_unattempted' => false],
        ]),
        'created_at'         => current_time('mysql'),
        'updated_at'         => current_time('mysql'),
        'submitted_at'       => current_time('mysql'),
    ]);
    $practiceRepo->recordEvent($studentA, $practiceLessonId, $chkId, 2, $qIds[0], PracticeLoopRepository::EVENT_HINT, 'reass_hint_' . $ts);
    $practiceRepo->recordEvent($studentA, $practiceLessonId, $chkId, 2, $qIds[0], PracticeLoopRepository::EVENT_FIRST_ANSWER, 'reass_ans2_' . $ts, 'b');

    $ftAfterAssisted = $ctrl->getAttemptData(maReq('GET', '/refocus/mock-autopsy/attempt', ['attempt_id' => $attemptAId]))->get_data()['workspace']['follow_through'] ?? [];

    $practiceRepo->submitReassessment($studentA, $reassessId, 'b', 'reass_indep_' . $ts, $todayStr);
    $ftAfterIndep = $ctrl->getAttemptData(maReq('GET', '/refocus/mock-autopsy/attempt', ['attempt_id' => $attemptAId]))->get_data()['workspace']['follow_through'] ?? [];

    maOk(
        !empty($q1Cor['already_added'])
        && $newCustomActionRes->get_status() === 200
        && (int) ($newCustomActionRes->get_data()['summary']['tasks_created_count'] ?? 0) === 1
        && (int) ($ftAfterTaskDone['correction_planned_count'] ?? 0) === 3
        && (int) ($ftAfterTaskDone['correction_completed_count'] ?? 0) === 1
        && (int) ($ftAfterTaskDone['reassessment_pending_count'] ?? 0) === 1
        && (int) ($ftAfterTaskDone['reassessment_recorded_count'] ?? -1) === 0
        && (int) ($ftAfterAssisted['reassessment_assisted_count'] ?? 0) === 1
        && (int) ($ftAfterAssisted['reassessment_independent_passed_count'] ?? -1) === 0
        && (int) ($ftAfterIndep['reassessment_independent_passed_count'] ?? 0) === 1,
        'Existing task shows "Already added", genuinely new custom correction creates 1 task, and 5 follow-through states separate task completion from assisted vs independent reassessment'
    );

    // 9. Parent Privacy & Read-Only Enforcement
    wp_set_current_user($unlinkedParent);
    $unlinkedParentRes = $ctrl->getHomeData(maReq('GET', '/refocus/mock-autopsy', ['student_id' => $studentA]));
    maOk($unlinkedParentRes->get_status() === 403, 'Unlinked parent cannot read another student\'s Mock Autopsy (403)');

    wp_set_current_user($linkedParent);
    $parentWriteQ = $ctrl->saveQuestionReview(maReq('POST', '/refocus/mock-autopsy/question/save', [
        'action_id'        => 'parent_w_1',
        'student_id'       => $studentA,
        'attempt_id'       => $attemptAId,
        'expected_version' => 1,
        'question_id'      => $qIds[0],
        'primary_cause'    => 'Other',
    ]));
    $parentWritePlan = $ctrl->applyCorrections(maReq('POST', '/refocus/mock-autopsy/corrections/apply', [
        'action_id'        => 'parent_w_2',
        'student_id'       => $studentA,
        'attempt_id'       => $attemptAId,
        'expected_version' => 1,
        'corrections'      => [],
    ]));
    $parentReadRes = $ctrl->getAttemptData(maReq('GET', '/refocus/mock-autopsy/attempt', [
        'student_id' => $studentA,
        'attempt_id' => $attemptAId,
    ]));
    $parentWs = $parentReadRes->get_data()['workspace'] ?? [];
    $parentRawJson = (string) wp_json_encode($parentWs);

    maOk(
        $parentWriteQ->get_status() === 403
        && $parentWritePlan->get_status() === 403
        && $parentReadRes->get_status() === 200
        && ($parentWs['can_edit'] ?? true) === false
        && ($parentWs['is_parent_view'] ?? false) === true
        && ($parentWs['autopsy']['notes'] ?? 'LEAK') === ''
        && strpos($parentRawJson, 'Private student note') === false
        && strpos($parentRawJson, 'Private reflection') === false
        && array_key_exists('doubt_url', $parentWs['questions'][0] ?? [])
        && $parentWs['questions'][0]['doubt_url'] === null,
        'Verified parent view is strictly read-only (403 on all writes) and strips private reflections, question notes, and doubt URLs'
    );

    // 10. Database Read Failure Handling (HTTP 503, never "No tests yet")
    wp_set_current_user($studentA);
    $autopsySvc->setSimulatedFailure('checkpoint_attempts', 'Simulated DB read error on checkpoint_attempts');
    $dbFailHomeRes = $ctrl->getHomeData(maReq('GET', '/refocus/mock-autopsy'));
    $autopsySvc->clearSimulatedFailures();

    $autopsySvc->setSimulatedFailure('checkpoint_attempt_detail', 'Simulated DB read error on attempt detail');
    $dbFailAttRes = $ctrl->getAttemptData(maReq('GET', '/refocus/mock-autopsy/attempt', ['attempt_id' => $attemptAId]));
    $autopsySvc->clearSimulatedFailures();

    maOk(
        $dbFailHomeRes->get_status() === 503
        && (($dbFailHomeRes->get_data()['status'] ?? '') === 'unavailable')
        && !isset($dbFailHomeRes->get_data()['home_view'])
        && $dbFailAttRes->get_status() === 503
        && (($dbFailAttRes->get_data()['status'] ?? '') === 'unavailable'),
        'Database read failures return HTTP 503 status=unavailable and never fabricate empty history or zero errors'
    );

    // 11. Authoritative Score Immutability, Rank Snapshot Immutability & Zero Invented XP/Win Vault Rewards
    $afterAttemptHash = hash('sha256', (string) wp_json_encode($wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$p}cnm_checkpoint_attempts WHERE id = %d",
        $attemptAId
    ), ARRAY_A)));
    $afterScoreHash = hash('sha256', (string) wp_json_encode($wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$p}cnm_test_scores WHERE score_id = %d",
        $manualScoreId
    ), ARRAY_A)));
    $rankSnapRowAfter = $wpdb->get_row($wpdb->prepare(
        "SELECT id, data, updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'rank_snapshot' LIMIT 1",
        $studentA
    ), ARRAY_A);
    $inventedXpCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d AND source_type LIKE %s",
        $studentA,
        '%autopsy%'
    ));

    maOk(
        hash_equals($origAttemptHash, $afterAttemptHash)
        && hash_equals($origScoreHash, $afterScoreHash)
        && ($rankSnapRowAfter['data'] ?? '') === ($rankSnapRowBefore['data'] ?? 'DIFF')
        && $inventedXpCount === 0,
        'Authoritative checkpoint attempt, manual test score, and student-owned Rank Snapshot ratings remain byte-identical, with 0 invented Mock Autopsy XP transactions'
    );
} finally {
    $autopsySvc->clearSimulatedFailures();
    foreach ($createdQuestionIds as $qid) {
        $wpdb->delete($p . 'cnm_checkpoint_questions', ['id' => (int) $qid]);
    }
    foreach ($createdCheckpointIds as $cid) {
        $wpdb->delete($p . 'cnm_checkpoints', ['id' => (int) $cid]);
    }
    foreach ($createdLessonIds as $lid) {
        delete_option('cnm_lesson_meta_' . (int) $lid);
        $wpdb->delete($p . 'cnm_course_lessons', ['id' => (int) $lid]);
    }
    foreach ($createdCourseIds as $crid) {
        $wpdb->delete($p . 'cnm_courses', ['id' => (int) $crid]);
    }
    foreach ($createdSubTopicIds as $stid) {
        $wpdb->delete($p . 'cnm_academic_sub_topics', ['sub_topic_id' => (int) $stid]);
    }
    foreach ($createdTopicIds as $tid) {
        $wpdb->delete($p . 'cnm_academic_topics', ['topic_id' => (int) $tid]);
    }
    foreach ($createdSubjectIds as $sid) {
        $wpdb->delete($p . 'cnm_academic_subjects', ['subject_id' => (int) $sid]);
    }
    foreach ($createdUsers as $uid) {
        maCleanupStudentFixtures($wpdb, $p, (int) $uid);
    }
}

// Post-test Protected DB Invariants
$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

maOk(
    $s96ScoreAfter
    && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01
    && $s96ToolsAfter === 17
    && !empty($s95Row24After)
    && $s95Row24After['updated_at'] === $s95Row24Before['updated_at']
    && $s95Row24After['data'] === $s95Row24Before['data']
    && $rev336After === 2,
    'Post-cleanup protected historical DB invariants verified 100% intact'
);

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  SUMMARY: {$passed} passed, {$failed} failed" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit($failed > 0 ? 1 : 0);
