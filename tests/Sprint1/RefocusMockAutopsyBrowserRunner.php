<?php
declare(strict_types=1);

/**
 * REFOCUS Mock Autopsy v1 — Bounded Real Headless Chrome Browser E2E & Layout Runner
 *
 * Time limits (Section 16):
 * - Inner browser journey deadline: <= 90 seconds ($maxExecutionSeconds = 88, JS timeout = 82s).
 * - Outer PowerShell runner watchdog: <= 120 seconds.
 * - Child stdout/stderr redirected to temp files on Windows (no blocking sequential pipe reads).
 *
 * Fast CLI helper actions invoked mid-journey by RefocusMockAutopsyBrowserTest.js:
 *   php RefocusMockAutopsyBrowserRunner.php --helper-action=arm_fail --student-id=123 --operation=question_save --count=1
 *   php RefocusMockAutopsyBrowserRunner.php --helper-action=clear_fail --student-id=123
 *   php RefocusMockAutopsyBrowserRunner.php --helper-action=bump_planner_revision --student-id=123 --today-date=2026-11-01
 *   php RefocusMockAutopsyBrowserRunner.php --helper-action=verify_post_apply_db --student-id=123 --attempt-id=456 --q1-id=789 --today-date=2026-11-01
 *   php RefocusMockAutopsyBrowserRunner.php --helper-action=complete_task_only --student-id=123 --attempt-id=456 --q1-id=789 --today-date=2026-11-01
 *   php RefocusMockAutopsyBrowserRunner.php --helper-action=submit_independent_reassessment --student-id=123 --checkpoint-id=11 --q1-id=789
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Services\Refocus\MockAutopsyService;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\UniversalToolRepository;

global $wpdb;
$p = $wpdb->prefix;

$cliOpts = getopt('', [
    'helper-action::',
    'student-id::',
    'operation::',
    'count::',
    'today-date::',
    'attempt-id::',
    'checkpoint-id::',
    'q1-id::',
    'artifact-dir::',
]);

if (!empty($cliOpts['helper-action'])) {
    $act = (string) $cliOpts['helper-action'];
    $sid = (int) ($cliOpts['student-id'] ?? 0);
    if ($sid <= 0) {
        fwrite(STDERR, "Invalid student-id\n");
        exit(1);
    }

    if ($act === 'arm_fail') {
        $op  = (string) ($cliOpts['operation'] ?? 'question_save');
        $cnt = max(1, (int) ($cliOpts['count'] ?? 1));
        set_transient('cnm_test_ma_fail_' . $sid, [
            'operation' => $op,
            'remaining' => $cnt,
            'message'   => "Simulated Mock Autopsy {$op} interruption.",
        ], 180);
        echo PHP_EOL . wp_json_encode(['armed' => true, 'student_id' => $sid, 'operation' => $op, 'remaining' => $cnt]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'clear_fail') {
        delete_transient('cnm_test_ma_fail_' . $sid);
        echo PHP_EOL . wp_json_encode(['cleared' => true, 'student_id' => $sid]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'bump_planner_revision') {
        $todayStr = (string) ($cliOpts['today-date'] ?? wp_date('Y-m-d'));
        $toolRepo = new UniversalToolRepository();
        $planSvc  = new PlanJourneyService($toolRepo);
        $res = $planSvc->createTask($sid, [
            'action_id'            => 'mab_concurrent_chem_' . wp_generate_uuid4(),
            'title'                => 'Concurrent Chemistry Kinetics Formula Revision [FIXTURE]',
            'subject'              => 'Chemistry',
            'chapter'              => 'Chemical Kinetics',
            'task_type'            => 'Revision',
            'objective'            => 'Review first-order integrated rate law.',
            'completion_criterion' => 'Write half-life expression from memory.',
            'date'                 => $todayStr,
            'duration'             => 25,
        ]);
        $planRow = $toolRepo->getCurrentState($sid, 'power_planner', 'default');
        $newRev  = is_object($planRow) && is_array($planRow->data_decoded ?? null)
            ? (int) ($planRow->data_decoded['revision'] ?? 1)
            : 0;
        echo PHP_EOL . wp_json_encode([
            'bumped'           => true,
            'planner_revision' => $newRev,
            'task_id'          => (string) ($res['task']['id'] ?? ''),
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'verify_post_apply_db') {
        $todayStr  = (string) ($cliOpts['today-date'] ?? wp_date('Y-m-d'));
        $attemptId = (int) ($cliOpts['attempt-id'] ?? 0);
        $q1Id      = (int) ($cliOpts['q1-id'] ?? 0);

        $toolRepo = new UniversalToolRepository();
        $planRow  = $toolRepo->getCurrentState($sid, 'power_planner', 'default');
        $planData = is_object($planRow) && is_array($planRow->data_decoded ?? null) ? $planRow->data_decoded : [];
        $todayBlocks = is_array($planData['planner'][$todayStr]['blocks'] ?? null) ? $planData['planner'][$todayStr]['blocks'] : [];
        $unschedBlocks = is_array($planData['unscheduled'] ?? null) ? $planData['unscheduled'] : [];

        $q1UidPrefix = "cor_chk_{$attemptId}_q{$q1Id}";
        $q1TaskMatches = 0;
        $q1TaskId = '';
        $q1Duration = 0;
        foreach ($todayBlocks as $blk) {
            $aUid = (string) ($blk['autopsy_entry_uid'] ?? '');
            $sRef = (string) ($blk['source_ref'] ?? '');
            if (str_starts_with($aUid, $q1UidPrefix) || str_starts_with($sRef, $q1UidPrefix)) {
                $q1TaskMatches++;
                $q1TaskId = (string) ($blk['id'] ?? '');
                $q1Duration = (int) ($blk['duration'] ?? 0);
            }
        }

        $revCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_review_items WHERE student_id = %d",
            $sid
        ));
        $reassessCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_practice_reassessments WHERE student_id = %d",
            $sid
        ));
        $xpCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d",
            $sid
        ));

        // Verify Rank Snapshot row is untouched
        $rankSnapRow = $toolRepo->getCurrentState($sid, 'rank_snapshot', 'default');
        $ratings = is_object($rankSnapRow) && is_array($rankSnapRow->data_decoded['subtopic_ratings'] ?? null)
            ? $rankSnapRow->data_decoded['subtopic_ratings']
            : [];

        echo PHP_EOL . wp_json_encode([
            'today_blocks_count'   => count($todayBlocks),
            'unsched_blocks_count' => count($unschedBlocks),
            'q1_task_matches'      => $q1TaskMatches,
            'q1_task_id'           => $q1TaskId,
            'q1_duration'          => $q1Duration,
            'review_items_count'   => $revCount,
            'reassessments_count'  => $reassessCount,
            'xp_count'             => $xpCount,
            'rank_ratings_count'   => count($ratings),
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'complete_task_only') {
        $todayStr  = (string) ($cliOpts['today-date'] ?? wp_date('Y-m-d'));
        $attemptId = (int) ($cliOpts['attempt-id'] ?? 0);
        $q1Id      = (int) ($cliOpts['q1-id'] ?? 0);
        $q1UidPrefix = "cor_chk_{$attemptId}_q{$q1Id}";

        $toolRepo = new UniversalToolRepository();
        $planSvc  = new PlanJourneyService($toolRepo);
        $planRow  = $toolRepo->getCurrentState($sid, 'power_planner', 'default');
        $todayBlocks = is_object($planRow) && is_array($planRow->data_decoded['planner'][$todayStr]['blocks'] ?? null)
            ? $planRow->data_decoded['planner'][$todayStr]['blocks']
            : [];

        $taskId = '';
        foreach ($todayBlocks as $blk) {
            $aUid = (string) ($blk['autopsy_entry_uid'] ?? '');
            $sRef = (string) ($blk['source_ref'] ?? '');
            if (str_starts_with($aUid, $q1UidPrefix) || str_starts_with($sRef, $q1UidPrefix)) {
                $taskId = (string) ($blk['id'] ?? '');
                break;
            }
        }
        if ($taskId === '') {
            fwrite(STDERR, "Q1 correction task not found in today's blocks\n");
            exit(1);
        }

        $planSvc->recordCompletion($sid, $taskId, $todayStr, 'Completed parallel-axis concept lesson & rework.', true);
        echo PHP_EOL . wp_json_encode(['completed_task_id' => $taskId]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'submit_independent_reassessment') {
        $chkId = (int) ($cliOpts['checkpoint-id'] ?? 0);
        $q1Id  = (int) ($cliOpts['q1-id'] ?? 0);
        $reassessRow = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM {$p}cnm_practice_reassessments WHERE student_id = %d AND checkpoint_id = %d AND question_id = %d LIMIT 1",
            $sid,
            $chkId,
            $q1Id
        ), ARRAY_A);
        $reassessId = (int) ($reassessRow['id'] ?? 0);
        if ($reassessId <= 0) {
            fwrite(STDERR, "Reassessment row not found\n");
            exit(1);
        }
        $practiceRepo = new PracticeLoopRepository($wpdb);
        $subRes = $practiceRepo->submitReassessment($sid, $reassessId, 'b', 'mab_indep_pass_' . wp_generate_uuid4());
        echo PHP_EOL . wp_json_encode([
            'reassessment_id' => $reassessId,
            'is_correct'      => !empty($subRes['is_correct']),
            'status'          => (string) ($subRes['status'] ?? ''),
        ]) . PHP_EOL;
        exit(0);
    }

    fwrite(STDERR, "Unknown helper-action: {$act}\n");
    exit(1);
}

$passed = 0;
$failed = 0;

function mabOk(bool $cond, string $msg): void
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

function mabCleanupStudent(wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0 || in_array($uid, [95, 96], true)) {
        return;
    }
    delete_transient('cnm_test_ma_fail_' . $uid);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['student_id' => $uid]);
    foreach ([
        'cnm_mock_autopsy_items',
        'cnm_mock_autopsies',
        'cnm_checkpoint_attempts',
        'cnm_practice_events',
        'cnm_practice_reassessment_attempts',
        'cnm_practice_reassessments',
        'cnm_review_items',
        'cnm_test_scores',
        'cnm_universal_tool_states',
        'cnm_universal_tool_history',
        'cnm_entitlements',
        'cnm_entitlement_audit_log',
        'cnm_daily_missions',
        'cnm_xp_transactions',
        'cnm_win_vault',
        'cnm_lesson_progress',
        'cnm_lesson_notes',
    ] as $tbl) {
        $fullTbl = $p . $tbl;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTbl)) === $fullTbl) {
            $wpdb->delete($fullTbl, ['student_id' => $uid]);
        }
    }
    wp_delete_user($uid);
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  REFOCUS MOCK AUTOPSY V1 REAL HEADLESS CHROME VERIFICATION" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// 1. Pre-Test Protected Academic Invariants
$s96ScoreBefore = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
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
mabOk(true, 'Pre-test invariants verified (Student 96 score 167 = 175.00 & 17 tool states; Student 95 row 24; Founder reviews 336/337)');

$suffix               = substr(md5(uniqid('mab_', true)), 0, 8);
$createdUsers         = [];
$createdCourseIds     = [];
$createdLessonIds     = [];
$createdCheckpointIds = [];
$createdQuestionIds   = [];
$createdSubjectIds    = [];
$createdTopicIds      = [];
$createdSubTopicIds   = [];
$exitCode             = 0;

$childStdoutFile = tempnam(sys_get_temp_dir(), 'mab_out_');
$childStderrFile = tempnam(sys_get_temp_dir(), 'mab_err_');

try {
    $entRepo      = new EntitlementRepository();
    $courseRepo   = new CourseRepository($entRepo, $wpdb);
    $toolRepo     = new UniversalToolRepository();
    $practiceRepo = new PracticeLoopRepository($wpdb);

    if (!get_role('student')) {
        add_role('student', 'Student', ['read' => true]);
    }
    if (!get_role('parent')) {
        add_role('parent', 'Parent', ['read' => true]);
    }

    $studentId = (int) wp_create_user("mab_student_{$suffix}", 'TestPass123!', "mab_student_{$suffix}@test.local");
    (new WP_User($studentId))->set_role('student');
    wp_update_user(['ID' => $studentId, 'display_name' => 'Aarav Fixture']);
    update_user_meta($studentId, 'cnm_onboarding_completed', '1');
    update_user_meta($studentId, 'cnm_is_test_fixture', '1');
    update_user_meta($studentId, 'cnm_timezone', 'Asia/Kolkata');
    $createdUsers[] = $studentId;

    $parentId = (int) wp_create_user("mab_parent_{$suffix}", 'TestPass123!', "mab_parent_{$suffix}@test.local");
    (new WP_User($parentId))->set_role('parent');
    wp_update_user(['ID' => $parentId, 'display_name' => 'Parent Fixture']);
    update_user_meta($parentId, 'cnm_onboarding_completed', '1');
    update_user_meta($parentId, 'cnm_is_test_fixture', '1');
    $createdUsers[] = $parentId;

    $entRepo->grantEntitlement($studentId, 'refocus', ['source' => 'mab_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentId, 'reinforce', ['source' => 'mab_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'mab_test', 'is_unlimited' => true]);
    update_user_meta($studentId, 'cnm_student_entitlements', ['REFOCUS', 'REINFORCE', 'RECONNECT']);

    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $parentId,
        'student_id'        => $studentId,
        'relationship_type' => 'parent',
        'share_token'       => 'mab_tok_' . $suffix,
        'created_at'        => current_time('mysql'),
    ]);

    // Seed disposable academic taxonomy
    $wpdb->insert($p . 'cnm_academic_subjects', [
        'subject_name' => 'FX Physics ' . $suffix,
    ]);
    $subjId = (int) $wpdb->insert_id;
    $createdSubjectIds[] = $subjId;

    $wpdb->insert($p . 'cnm_academic_topics', [
        'subject_id'      => $subjId,
        'topic_name'      => 'Rotational Dynamics',
        'is_test_fixture' => 1,
    ]);
    $topicId = (int) $wpdb->insert_id;
    $createdTopicIds[] = $topicId;

    $wpdb->insert($p . 'cnm_academic_sub_topics', [
        'topic_id'        => $topicId,
        'sub_topic_name'  => 'Moment of Inertia & Parallel-Axis Theorem',
        'is_test_fixture' => 1,
    ]);
    $subTopicCId = (int) $wpdb->insert_id;
    $createdSubTopicIds[] = $subTopicCId;

    $wpdb->insert($p . 'cnm_academic_sub_topics', [
        'topic_id'        => $topicId,
        'sub_topic_name'  => 'Angular Momentum Conservation',
        'is_test_fixture' => 1,
    ]);
    $subTopicNAId = (int) $wpdb->insert_id;
    $createdSubTopicIds[] = $subTopicNAId;

    // Seed student-owned Rank Snapshot self-ratings ('C' vs 'N/A')
    $toolRepo->saveState($studentId, 'rank_snapshot', 'default', [
        'subtopic_ratings' => [
            (string) $subTopicCId  => ['rating' => 'C'],
            (string) $subTopicNAId => ['rating' => 'N/A'],
        ],
    ]);
    $rankSnapBefore = $wpdb->get_row($wpdb->prepare(
        "SELECT data, updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'rank_snapshot' LIMIT 1",
        $studentId
    ), ARRAY_A);

    // Seed RECONNECT Concept Course/Lesson & REINFORCE Practice Course/Lesson
    $wpdb->insert($p . 'cnm_courses', [
        'slug'            => 'mab-reconnect-' . $suffix,
        'title'           => 'RECONNECT Physics: Mechanics',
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
        'slug'            => 'mab-concept-moi-' . $suffix,
        'title'           => 'Concept Lesson: Moment of Inertia & Parallel-Axis Theorem',
        'media_provider'  => 'local_fixture',
        'media_reference' => 'mab_concept_' . $suffix,
        'status'          => 'published',
        'created_at'      => current_time('mysql'),
        'updated_at'      => current_time('mysql'),
    ]);
    $conceptLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $conceptLessonId;
    $courseRepo->saveLessonMeta($conceptLessonId, [
        'subject_id'   => $subjId,
        'topic_id'     => $topicId,
        'sub_topic_id' => $subTopicCId,
    ]);

    $wpdb->insert($p . 'cnm_courses', [
        'slug'            => 'mab-reinforce-' . $suffix,
        'title'           => 'REINFORCE Physics: Chapter Assessments',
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
        'slug'            => 'mab-practice-rotational-' . $suffix,
        'title'           => 'REINFORCE Practice: Rotational Dynamics',
        'media_provider'  => 'local_fixture',
        'media_reference' => 'mab_practice_' . $suffix,
        'status'          => 'published',
        'created_at'      => current_time('mysql'),
        'updated_at'      => current_time('mysql'),
    ]);
    $practiceLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $practiceLessonId;
    $courseRepo->saveLessonMeta($practiceLessonId, [
        'subject_id'                => $subjId,
        'topic_id'                  => $topicId,
        'linked_concept_lesson_id'  => $conceptLessonId,
        'linked_practice_lesson_id' => $practiceLessonId,
    ]);

    $wpdb->insert($p . 'cnm_checkpoints', [
        'lesson_id'          => $practiceLessonId,
        'title'              => 'Rotational Dynamics & Rigid Body Equilibrium Chapter Diagnostic [FIXTURE]',
        'passing_percentage' => 75,
        'status'             => 'published',
        'version'            => 1,
    ]);
    $chkId = (int) $wpdb->insert_id;
    $createdCheckpointIds[] = $chkId;

    $qDefs = [
        [
            'order_index'   => 1,
            'question_text' => 'Find the moment of inertia of a uniform circular disc of mass M and radius R about a tangent in its own plane.',
            'choices'       => [
                ['id' => 'a', 'text' => '(1/2) M R^2', 'is_correct' => false],
                ['id' => 'b', 'text' => '(5/4) M R^2', 'is_correct' => true],
            ],
            'explanation'   => 'About diameter I_d = (1/4)MR^2; by parallel-axis theorem I_t = I_d + MR^2 = (5/4)MR^2.',
            'difficulty'    => 'medium',
            'subject_id'    => $subjId,
            'topic_id'      => $topicId,
            'sub_topic_id'  => $subTopicCId,
        ],
        [
            'order_index'   => 2,
            'question_text' => 'An ice skater pulls their arms inward on frictionless ice (net external torque = 0). How does angular speed change?',
            'choices'       => [
                ['id' => 'a', 'text' => 'Remains constant', 'is_correct' => false],
                ['id' => 'b', 'text' => 'Increases inversely with I', 'is_correct' => true],
            ],
            'explanation'   => 'Angular momentum L = I * omega is conserved; reducing I increases omega.',
            'difficulty'    => '', // missing difficulty tag -> "Difficulty not tagged"
            'subject_id'    => $subjId,
            'topic_id'      => $topicId,
            'sub_topic_id'  => $subTopicNAId,
        ],
        [
            'order_index'   => 3,
            'question_text' => 'Evaluate the torque vector tau = r x F for F = (2i + 3j) N acting at position r = (i - j) m.',
            'choices'       => [
                ['id' => 'a', 'text' => '+5k N·m', 'is_correct' => true],
                ['id' => 'b', 'text' => '-5k N·m', 'is_correct' => false],
            ],
            'explanation'   => 'tau_z = x*F_y - y*F_x = (1)(3) - (-1)(2) = +5 N·m.',
            'difficulty'    => 'hard',
            'subject_id'    => null, // missing topic mapping -> "Topic not mapped"
            'topic_id'      => null,
            'sub_topic_id'  => null,
        ],
        [
            'order_index'   => 4,
            'question_text' => 'State the kinematic constraint for pure rolling without slipping of a cylinder of radius R on a stationary plane.',
            'choices'       => [
                ['id' => 'a', 'text' => 'v_cm = R * omega', 'is_correct' => true],
                ['id' => 'b', 'text' => 'v_cm = 2 R * omega', 'is_correct' => false],
            ],
            'explanation'   => 'Instantaneous contact velocity v_cm - R*omega = 0.',
            'difficulty'    => 'easy',
            'subject_id'    => $subjId,
            'topic_id'      => $topicId,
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

    $detailedResults = [
        [
            'question_id'    => $qIds[0],
            'user_choice'    => 'a',
            'correct_choice' => 'b',
            'is_correct'     => false,
            'is_unattempted' => false,
            'subject_id'     => $subjId,
            'topic_id'       => $topicId,
            'sub_topic_id'   => $subTopicCId,
        ],
        [
            'question_id'    => $qIds[1],
            'user_choice'    => null,
            'correct_choice' => 'b',
            'is_correct'     => false,
            'is_unattempted' => true,
            'subject_id'     => $subjId,
            'topic_id'       => $topicId,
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
            'topic_id'       => $topicId,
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
        'action_id'          => 'mab_att_main_' . $suffix,
        'checkpoint_id'      => $chkId,
        'lesson_id'          => $practiceLessonId,
        'student_id'         => $studentId,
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
    $attemptId = (int) $wpdb->insert_id;

    $authoritativeAttemptBefore = $wpdb->get_row($wpdb->prepare(
        "SELECT score_obtained, score_percentage, correct_count, incorrect_count, unattempted_count, detailed_results
           FROM {$p}cnm_checkpoint_attempts WHERE id = %d",
        $attemptId
    ), ARRAY_A);

    // Record solution_viewed on Q4 so Q4 is correct-but-assisted (appears under "Correct but uncertain")
    $practiceRepo->recordEvent($studentId, $practiceLessonId, $chkId, 1, $qIds[3], PracticeLoopRepository::EVENT_SOLUTION, 'mab_q4_sol_' . $suffix, null, true);
    $practiceRepo->recordEvent($studentId, $practiceLessonId, $chkId, 1, $qIds[3], PracticeLoopRepository::EVENT_FIRST_ANSWER, 'mab_q4_ans_' . $suffix, 'a');

    // Seed historical aggregate-only manual test score log
    $tz = new DateTimeZone('Asia/Kolkata');
    $todayStr = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
    $wpdb->insert($p . 'cnm_test_scores', [
        'student_id'        => $studentId,
        'test_id'           => 0,
        'score_percentage'  => 47.33,
        'score_obtained'    => 142.00,
        'max_marks'         => 300.00,
        'correct_count'     => 40,
        'incorrect_count'   => 18,
        'unattempted_count' => 17,
        'attempt_date'      => $todayStr,
        'is_manual'         => 1,
        'test_source'       => 'manual_student',
        'test_name_custom'  => 'Manual Full Syllabus Mock Test #1 [FIXTURE]',
    ]);
    $manualScoreId = (int) $wpdb->insert_id;

    mabOk(
        $attemptId > 0 && $manualScoreId > 0 && count($qIds) === 4,
        "Seeded disposable REINFORCE checkpoint attempt #{$attemptId} (4 questions) & manual aggregate score #{$manualScoreId}"
    );

    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    $parentCookie  = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');

    $artifactDir = !empty($cliOpts['artifact-dir'])
        ? (string) $cliOpts['artifact-dir']
        : 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/mock_autopsy_v1_evidence/screenshots';

    $jsScript = __DIR__ . '/RefocusMockAutopsyBrowserTest.js';
    $phpExe   = PHP_BINARY;
    $phpIni   = php_ini_loaded_file() ?: '';

    $cmd = 'node "' . $jsScript . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --parent-cookie "' . $parentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --practice-lesson-id "' . $practiceLessonId . '"'
        . ' --checkpoint-id "' . $chkId . '"'
        . ' --attempt-id "' . $attemptId . '"'
        . ' --manual-score-id "' . $manualScoreId . '"'
        . ' --q1-id "' . $qIds[0] . '"'
        . ' --q3-id "' . $qIds[2] . '"'
        . ' --today-date "' . $todayStr . '"'
        . ' --php-exe "' . $phpExe . '"'
        . ' --php-ini "' . $phpIni . '"'
        . ' --runner-php "' . __FILE__ . '"'
        . ' --artifact-dir "' . $artifactDir . '"';

    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDev, 'r'],
        1 => ['file', $childStdoutFile, 'wb'],
        2 => ['file', $childStderrFile, 'wb'],
    ];

    $process = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('FATAL: Failed to launch node RefocusMockAutopsyBrowserTest.js');
    }

    $startTime = microtime(true);
    $maxExecutionSeconds = 88; // Strict <= 90s inner browser runner deadline!
    $timedOut = false;

    while (true) {
        $status = proc_get_status($process);
        if (!$status['running']) {
            $exitCode = (int) $status['exitcode'];
            break;
        }
        if ((microtime(true) - $startTime) > $maxExecutionSeconds) {
            $timedOut = true;
            $pid = (int) $status['pid'];
            if (PHP_OS_FAMILY === 'Windows' && $pid > 0) {
                @exec("taskkill /PID {$pid} /T /F 2>&1");
            } else {
                @proc_terminate($process, 9);
            }
            $exitCode = 124;
            break;
        }
        usleep(120000);
    }
    @proc_close($process);
    $elapsedSec = round(microtime(true) - $startTime, 2);

    if (is_file($childStdoutFile)) {
        fwrite(STDOUT, (string) file_get_contents($childStdoutFile));
    }
    if (is_file($childStderrFile)) {
        $errTxt = trim((string) file_get_contents($childStderrFile));
        if ($errTxt !== '') {
            fwrite(STDERR, $errTxt . PHP_EOL);
        }
    }

    mabOk(
        !$timedOut && $exitCode === 0,
        "Headless Chrome Mock Autopsy v1 desktop & 390px mobile journey completed cleanly in {$elapsedSec}s (exit_code={$exitCode}, limit=88s)"
    );

    // Post-browser authoritative immutability & Rank Snapshot immutability verification
    $authoritativeAttemptAfter = $wpdb->get_row($wpdb->prepare(
        "SELECT score_obtained, score_percentage, correct_count, incorrect_count, unattempted_count, detailed_results
           FROM {$p}cnm_checkpoint_attempts WHERE id = %d",
        $attemptId
    ), ARRAY_A);
    $rankSnapAfter = $wpdb->get_row($wpdb->prepare(
        "SELECT data, updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'rank_snapshot' LIMIT 1",
        $studentId
    ), ARRAY_A);

    mabOk(
        $authoritativeAttemptAfter === $authoritativeAttemptBefore
        && $rankSnapAfter === $rankSnapBefore,
        'Authoritative wp_cnm_checkpoint_attempts record and student-owned Rank Snapshot A/B/C/N/A ratings remained byte-identical throughout browser journey'
    );
} finally {
    if (is_string($childStdoutFile) && is_file($childStdoutFile)) {
        @unlink($childStdoutFile);
    }
    if (is_string($childStderrFile) && is_file($childStderrFile)) {
        @unlink($childStderrFile);
    }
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
    foreach ($createdCourseIds as $cid) {
        $wpdb->delete($p . 'cnm_courses', ['id' => (int) $cid]);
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
        mabCleanupStudent($wpdb, $p, (int) $uid);
    }
}

// Post-Cleanup Protected Historical DB Invariants
$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

mabOk(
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

exit(($failed > 0 || $exitCode !== 0) ? 1 : 0);
