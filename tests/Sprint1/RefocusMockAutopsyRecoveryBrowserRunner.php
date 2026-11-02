<?php
declare(strict_types=1);

/**
 * REFOCUS Mock Autopsy v1 — Focused Bounded Browser Recovery Runner (Finding 3)
 *
 * Verifies partial correction commit recovery in real Headless Chrome (1440x900):
 * - Scenario A: Failure injected after first planner task -> localStorage cleared + full reload
 *   -> honest server-backed partial progress UI ("Partial save — recovery needed", "1 of 2 tasks saved")
 *   -> identical retry resumes & completes without duplicating tasks or revision/reassessment items.
 * - Scenario B: Failure injected after first planner task -> localStorage cleared + full reload
 *   -> edited correction details -> HTTP 409 partial_commit_reconciliation_required UI comparison
 *   -> DB verified NOT to claim edited details were applied prior to reconciliation
 *   -> explicit "Apply edited details to plan" reconciles in-place preserving task_id & authoritative provenance.
 *
 * Time limits:
 * - Inner browser journey deadline: <= 90 seconds ($maxExecutionSeconds = 88, JS timeout = 82s).
 * - Outer PowerShell runner watchdog: <= 120 seconds.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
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
    'q1-id::',
    'q2-id::',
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
        $op  = (string) ($cliOpts['operation'] ?? 'after_first_planner_task');
        $cnt = max(1, (int) ($cliOpts['count'] ?? 1));
        set_transient('cnm_test_ma_fail_' . $sid, [
            'operation' => $op,
            'remaining' => $cnt,
            'message'   => "Simulated Mock Autopsy {$op} interruption.",
        ], 180);
        echo PHP_EOL . wp_json_encode([
            'armed'      => true,
            'student_id' => $sid,
            'operation'  => $op,
            'remaining'  => $cnt,
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'clear_fail') {
        delete_transient('cnm_test_ma_fail_' . $sid);
        echo PHP_EOL . wp_json_encode(['cleared' => true, 'student_id' => $sid]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'inspect_attempt_state') {
        $todayStr  = (string) ($cliOpts['today-date'] ?? wp_date('Y-m-d'));
        $attemptId = (int) ($cliOpts['attempt-id'] ?? 0);
        $q1Id      = (int) ($cliOpts['q1-id'] ?? 0);
        $q2Id      = (int) ($cliOpts['q2-id'] ?? 0);

        $toolRepo = new UniversalToolRepository();
        $planRow  = $toolRepo->getCurrentState($sid, 'power_planner', 'default');
        $planData = is_object($planRow) && is_array($planRow->data_decoded ?? null) ? $planRow->data_decoded : [];

        $allBlocks = [];
        if (is_array($planData['planner'] ?? null)) {
            foreach ($planData['planner'] as $dayStr => $dayObj) {
                foreach (($dayObj['blocks'] ?? []) as $blk) {
                    if (is_array($blk)) {
                        $blk['_bucket'] = (string) $dayStr;
                        $allBlocks[] = $blk;
                    }
                }
            }
        }
        foreach (($planData['unscheduled'] ?? []) as $blk) {
            if (is_array($blk)) {
                $blk['_bucket'] = 'unscheduled';
                $allBlocks[] = $blk;
            }
        }

        $attemptPrefix = "cor_chk_{$attemptId}_";
        $q1Prefix      = "cor_chk_{$attemptId}_q{$q1Id}_";
        $q2Prefix      = "cor_chk_{$attemptId}_q{$q2Id}_";

        $matchingTasksCount = 0;
        $q1Matches          = 0;
        $q2Matches          = 0;
        $q1Task             = null;
        $q2Task             = null;

        foreach ($allBlocks as $blk) {
            $aUid = (string) ($blk['autopsy_entry_uid'] ?? ($blk['source_ref'] ?? ''));
            if (!str_starts_with($aUid, $attemptPrefix)) {
                continue;
            }
            $matchingTasksCount++;
            if (str_starts_with($aUid, $q1Prefix)) {
                $q1Matches++;
                $q1Task = $blk;
            } elseif (str_starts_with($aUid, $q2Prefix)) {
                $q2Matches++;
                $q2Task = $blk;
            }
        }

        $autRow = $wpdb->get_row($wpdb->prepare(
            "SELECT status, version, selected_corrections_json, action_ledger_json
               FROM {$p}cnm_mock_autopsies
              WHERE student_id = %d AND checkpoint_attempt_id = %d
              LIMIT 1",
            $sid,
            $attemptId
        ), ARRAY_A);

        $hasInProgressOp = false;
        if (is_array($autRow) && !empty($autRow['action_ledger_json'])) {
            $ledger = json_decode((string) $autRow['action_ledger_json'], true);
            if (is_array($ledger)) {
                foreach ($ledger as $entry) {
                    if (is_array($entry) && ($entry['op'] ?? '') === 'apply_corrections' && ($entry['state'] ?? '') === 'in_progress') {
                        $hasInProgressOp = true;
                        break;
                    }
                }
            }
        }

        $savedQ1Title = null;
        $savedQ1Minutes = null;
        if (is_array($autRow) && !empty($autRow['selected_corrections_json'])) {
            $sel = json_decode((string) $autRow['selected_corrections_json'], true);
            if (is_array($sel)) {
                foreach ($sel as $sc) {
                    if (is_array($sc) && (int) ($sc['question_id'] ?? 0) === $q1Id) {
                        $savedQ1Title = (string) ($sc['title'] ?? '');
                        $savedQ1Minutes = isset($sc['estimated_minutes']) ? (int) $sc['estimated_minutes'] : null;
                        break;
                    }
                }
            }
        }

        $revCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_review_items WHERE student_id = %d",
            $sid
        ));

        $raRows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, status, question_version, question_snapshot FROM {$p}cnm_practice_reassessments WHERE student_id = %d AND question_id = %d",
            $sid,
            $q1Id
        ), ARRAY_A) ?: [];
        $q1QuestionVersion = null;
        if (!empty($raRows[0])) {
            if (isset($raRows[0]['question_version']) && (int) $raRows[0]['question_version'] > 0) {
                $q1QuestionVersion = (int) $raRows[0]['question_version'];
            } elseif (!empty($raRows[0]['question_snapshot'])) {
                $snap = json_decode((string) $raRows[0]['question_snapshot'], true);
                if (is_array($snap)) {
                    $q1QuestionVersion = isset($snap['question_version'])
                        ? (int) $snap['question_version']
                        : (isset($snap['checkpoint_version']) ? (int) $snap['checkpoint_version'] : null);
                }
            }
        }

        echo PHP_EOL . wp_json_encode([
            'matching_tasks_count' => $matchingTasksCount,
            'q1_matches'           => $q1Matches,
            'q2_matches'           => $q2Matches,
            'q1_task_id'           => is_array($q1Task) ? (string) ($q1Task['id'] ?? '') : '',
            'q1_title'             => is_array($q1Task) ? (string) ($q1Task['title'] ?? '') : '',
            'q1_duration'          => is_array($q1Task) ? (int) ($q1Task['duration'] ?? 0) : 0,
            'q1_topic_id'          => is_array($q1Task) && isset($q1Task['topic_id']) ? (int) $q1Task['topic_id'] : null,
            'q1_source_id'         => is_array($q1Task) && isset($q1Task['source_id']) ? (int) $q1Task['source_id'] : null,
            'q1_source_url'        => is_array($q1Task) ? (string) ($q1Task['source_url'] ?? '') : '',
            'q1_autopsy_uid'       => is_array($q1Task) ? (string) ($q1Task['autopsy_entry_uid'] ?? '') : '',
            'q2_bucket'            => is_array($q2Task) ? (string) ($q2Task['_bucket'] ?? '') : '',
            'autopsy_status'       => is_array($autRow) ? (string) ($autRow['status'] ?? '') : 'none',
            'autopsy_version'      => is_array($autRow) ? (int) ($autRow['version'] ?? 0) : 0,
            'has_in_progress_op'   => $hasInProgressOp,
            'saved_q1_title'       => $savedQ1Title,
            'saved_q1_minutes'     => $savedQ1Minutes,
            'review_items_count'   => $revCount,
            'reassessments_count'  => count($raRows),
            'q1_question_version'  => $q1QuestionVersion,
        ]) . PHP_EOL;
        exit(0);
    }

    fwrite(STDERR, "Unknown helper-action: {$act}\n");
    exit(1);
}

$passed = 0;
$failed = 0;

function marOk(bool $cond, string $msg): void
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

function marCleanupStudent(wpdb $wpdb, string $p, int $uid): void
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
echo "  REFOCUS MOCK AUTOPSY V1 FOCUSED BROWSER RECOVERY VERIFICATION" . PHP_EOL;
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
marOk(true, 'Pre-test invariants verified (Student 96 score 167 = 175.00 & 17 tool states; Student 95 row 24; Founder reviews 336/337)');

$suffix               = substr(md5(uniqid('mar_', true)), 0, 8);
$createdUsers         = [];
$createdCourseIds     = [];
$createdLessonIds     = [];
$createdCheckpointIds = [];
$createdQuestionIds   = [];
$createdSubjectIds    = [];
$createdTopicIds      = [];
$createdSubTopicIds   = [];
$exitCode             = 0;

$childStdoutFile = tempnam(sys_get_temp_dir(), 'mar_out_');
$childStderrFile = tempnam(sys_get_temp_dir(), 'mar_err_');

try {
    $entRepo    = new EntitlementRepository();
    $courseRepo = new CourseRepository($entRepo, $wpdb);

    if (!get_role('student')) {
        add_role('student', 'Student', ['read' => true]);
    }

    $studentId = (int) wp_create_user("mar_student_{$suffix}", 'TestPass123!', "mar_student_{$suffix}@test.local");
    (new WP_User($studentId))->set_role('student');
    wp_update_user(['ID' => $studentId, 'display_name' => 'Aarav Recovery Fixture']);
    update_user_meta($studentId, 'cnm_onboarding_completed', '1');
    update_user_meta($studentId, 'cnm_is_test_fixture', '1');
    update_user_meta($studentId, 'cnm_timezone', 'Asia/Kolkata');
    $createdUsers[] = $studentId;

    $entRepo->grantEntitlement($studentId, 'refocus', ['source' => 'mar_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentId, 'reinforce', ['source' => 'mar_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'mar_test', 'is_unlimited' => true]);
    update_user_meta($studentId, 'cnm_student_entitlements', ['REFOCUS', 'REINFORCE', 'RECONNECT']);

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
    $subTopicId = (int) $wpdb->insert_id;
    $createdSubTopicIds[] = $subTopicId;

    // Seed RECONNECT Concept Course/Lesson & REINFORCE Practice Course/Lesson
    $wpdb->insert($p . 'cnm_courses', [
        'slug'            => 'mar-reconnect-' . $suffix,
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
        'slug'            => 'mar-concept-moi-' . $suffix,
        'title'           => 'Concept Lesson: Moment of Inertia & Parallel-Axis Theorem',
        'media_provider'  => 'local_fixture',
        'media_reference' => 'mar_concept_' . $suffix,
        'status'          => 'published',
        'created_at'      => current_time('mysql'),
        'updated_at'      => current_time('mysql'),
    ]);
    $conceptLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $conceptLessonId;
    $courseRepo->saveLessonMeta($conceptLessonId, [
        'subject_id'   => $subjId,
        'topic_id'     => $topicId,
        'sub_topic_id' => $subTopicId,
    ]);

    $wpdb->insert($p . 'cnm_courses', [
        'slug'            => 'mar-reinforce-' . $suffix,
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
        'slug'            => 'mar-practice-rotational-' . $suffix,
        'title'           => 'REINFORCE Practice: Rotational Dynamics',
        'media_provider'  => 'local_fixture',
        'media_reference' => 'mar_practice_' . $suffix,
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
        'title'              => 'Rotational Dynamics Diagnostic Recovery Check [FIXTURE]',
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
            'sub_topic_id'  => $subTopicId,
        ],
        [
            'order_index'   => 2,
            'question_text' => 'Evaluate the torque vector tau = r x F for F = (2i + 3j) N acting at position r = (i - j) m.',
            'choices'       => [
                ['id' => 'a', 'text' => '+5k N·m', 'is_correct' => true],
                ['id' => 'b', 'text' => '-5k N·m', 'is_correct' => false],
            ],
            'explanation'   => 'tau_z = x*F_y - y*F_x = (1)(3) - (-1)(2) = +5 N·m.',
            'difficulty'    => 'hard',
            'subject_id'    => null,
            'topic_id'      => null,
            'sub_topic_id'  => null,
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

        $snapshotQuestions[] = [
            'id'                => $newQId,
            'question_version'  => 1,
            'question_text'     => $qd['question_text'],
            'choices'           => $qd['choices'],
            'correct_choice_id' => $correctChoiceId,
            'explanation'       => $qd['explanation'],
            'difficulty'        => $qd['difficulty'],
            'subject_id'        => $qd['subject_id'],
            'topic_id'          => $qd['topic_id'],
            'sub_topic_id'      => $qd['sub_topic_id'],
        ];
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
            'sub_topic_id'   => $subTopicId,
        ],
        [
            'question_id'    => $qIds[1],
            'user_choice'    => 'b',
            'correct_choice' => 'a',
            'is_correct'     => false,
            'is_unattempted' => false,
        ],
    ];

    $snapshotData = [
        'checkpoint_version' => 1,
        'marking_scheme'     => [
            'correct'        => 4,
            'incorrect'      => -1,
            'unattempted'    => 0,
            'max_marks'      => 8,
            'score_obtained' => -2,
        ],
        'questions'          => $snapshotQuestions,
    ];

    // Seed Attempt 1 (Scenario A: Identical Retry + Reload Recovery)
    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'       => wp_generate_uuid4(),
        'action_id'          => 'mar_att_identical_' . $suffix,
        'checkpoint_id'      => $chkId,
        'lesson_id'          => $practiceLessonId,
        'student_id'         => $studentId,
        'attempt_number'     => 1,
        'status'             => 'completed',
        'checkpoint_version' => 1,
        'score_percentage'   => 0.00,
        'score_obtained'     => -2.00,
        'total_questions'    => 2,
        'correct_count'      => 0,
        'incorrect_count'    => 2,
        'unattempted_count'  => 0,
        'snapshot_data'      => wp_json_encode($snapshotData),
        'detailed_results'   => wp_json_encode($detailedResults),
        'created_at'         => current_time('mysql'),
        'updated_at'         => current_time('mysql'),
        'submitted_at'       => current_time('mysql'),
    ]);
    $attemptIdenticalId = (int) $wpdb->insert_id;

    // Seed Attempt 2 (Scenario B: Edited Retry After Reload + Explicit Reconciliation)
    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'       => wp_generate_uuid4(),
        'action_id'          => 'mar_att_edited_' . $suffix,
        'checkpoint_id'      => $chkId,
        'lesson_id'          => $practiceLessonId,
        'student_id'         => $studentId,
        'attempt_number'     => 2,
        'status'             => 'completed',
        'checkpoint_version' => 1,
        'score_percentage'   => 0.00,
        'score_obtained'     => -2.00,
        'total_questions'    => 2,
        'correct_count'      => 0,
        'incorrect_count'    => 2,
        'unattempted_count'  => 0,
        'snapshot_data'      => wp_json_encode($snapshotData),
        'detailed_results'   => wp_json_encode($detailedResults),
        'created_at'         => current_time('mysql'),
        'updated_at'         => current_time('mysql'),
        'submitted_at'       => current_time('mysql'),
    ]);
    $attemptEditedId = (int) $wpdb->insert_id;

    $tz       = new DateTimeZone('Asia/Kolkata');
    $todayStr = (new DateTimeImmutable('now', $tz))->format('Y-m-d');

    marOk(
        $attemptIdenticalId > 0 && $attemptEditedId > 0 && count($qIds) === 2,
        "Seeded disposable partial-recovery checkpoint attempts #{$attemptIdenticalId} & #{$attemptEditedId}"
    );

    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    $artifactDir = !empty($cliOpts['artifact-dir'])
        ? (string) $cliOpts['artifact-dir']
        : 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/mock_autopsy_v1_repairs_evidence/screenshots';

    $jsScript = __DIR__ . '/RefocusMockAutopsyRecoveryBrowserTest.js';
    $phpExe   = PHP_BINARY;
    $phpIni   = php_ini_loaded_file() ?: '';

    $cmd = 'node "' . $jsScript . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --topic-id "' . $topicId . '"'
        . ' --practice-lesson-id "' . $practiceLessonId . '"'
        . ' --attempt-identical-id "' . $attemptIdenticalId . '"'
        . ' --attempt-edited-id "' . $attemptEditedId . '"'
        . ' --q1-id "' . $qIds[0] . '"'
        . ' --q2-id "' . $qIds[1] . '"'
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
        throw new RuntimeException('FATAL: Failed to launch node RefocusMockAutopsyRecoveryBrowserTest.js');
    }

    $startTime = microtime(true);
    $maxExecutionSeconds = 88;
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

    marOk(
        !$timedOut && $exitCode === 0,
        "Headless Chrome Mock Autopsy partial-commit recovery scenario completed cleanly in {$elapsedSec}s (exit_code={$exitCode}, limit=88s)"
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
        marCleanupStudent($wpdb, $p, (int) $uid);
    }
}

// Post-Cleanup Protected Historical DB Invariants
$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

marOk(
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
