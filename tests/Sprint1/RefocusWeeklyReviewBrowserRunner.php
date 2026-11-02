<?php
declare(strict_types=1);

/**
 * REFOCUS Weekly Review & Mentorship v1 — Bounded Real Headless Chrome Browser E2E & Layout Runner
 *
 * Time limits:
 * - Inner browser journey deadline: <= 90 seconds ($maxExecutionSeconds = 88, JS timeout = 82s).
 * - Outer PowerShell runner watchdog: <= 120 seconds.
 * - Child stdout/stderr redirected to temp files on Windows (no blocking sequential pipe reads).
 *
 * Fast CLI helper actions invoked mid-journey by RefocusWeeklyReviewBrowserTest.js:
 *   php RefocusWeeklyReviewBrowserRunner.php --helper-action=bump_planner_revision --student-id=123 --target-date=2026-11-09
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\MentorWorkflowRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\UniversalToolRepository;

global $wpdb;
$p = $wpdb->prefix;

$cliOpts = getopt('', [
    'helper-action::',
    'student-id::',
    'target-date::',
    'failure-point::',
    'artifact-dir::',
]);

if (!empty($cliOpts['helper-action'])) {
    $act = (string) $cliOpts['helper-action'];
    $sid = (int) ($cliOpts['student-id'] ?? 0);
    if ($sid <= 0) {
        fwrite(STDERR, "Invalid student-id\n");
        exit(1);
    }

    if ($act === 'arm_failure') {
        $fp = (string) ($cliOpts['failure-point'] ?? '');
        set_transient('cnm_test_wr_fail_' . $sid, [
            'operation' => $fp,
            'remaining' => 1,
            'message'   => "Simulated Weekly Review failure at {$fp}.",
        ], 300);
        echo PHP_EOL . wp_json_encode([
            'armed'         => true,
            'failure_point' => $fp,
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'bump_review_version') {
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, version, amendments_json FROM {$p}cnm_weekly_reviews WHERE student_id = %d ORDER BY id DESC LIMIT 1",
            $sid
        ), ARRAY_A);
        $newVer = 0;
        if (is_array($row) && !empty($row['id'])) {
            $newVer = ((int) $row['version']) + 1;
            $amends = json_decode((string) ($row['amendments_json'] ?? '[]'), true) ?: [];
            $amends[] = [
                'amendment_id'   => 'amd_concurrent_' . substr(md5((string) microtime(true)), 0, 8),
                'action_id'      => 'act_concurrent_' . substr(md5((string) microtime(true)), 0, 8),
                'note'           => 'Concurrent review amendment recorded before share confirmation.',
                'amendment_note' => 'Concurrent review amendment recorded before share confirmation.',
                'created_at'     => current_time('mysql'),
            ];
            $wpdb->update(
                $p . 'cnm_weekly_reviews',
                [
                    'version'         => $newVer,
                    'amendments_json' => wp_json_encode($amends),
                    'updated_at'      => current_time('mysql'),
                ],
                ['id' => (int) $row['id']]
            );
        }
        echo PHP_EOL . wp_json_encode([
            'bumped'  => true,
            'version' => $newVer,
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'verify_state') {
        $toolRepo = new UniversalToolRepository();
        $planRow = $toolRepo->getCurrentState($sid, 'power_planner', 'default');
        $planData = is_object($planRow) && is_array($planRow->data_decoded ?? null) ? $planRow->data_decoded : [];
        $mentorTasks = [];
        foreach (($planData['planner'] ?? []) as $dKey => $dObj) {
            foreach (($dObj['blocks'] ?? []) as $blk) {
                if (is_array($blk) && (($blk['origin'] ?? '') === 'mentor_suggestion' || !empty($blk['mentor_feedback_id']))) {
                    $mentorTasks[] = [
                        'id'       => (string) ($blk['id'] ?? ''),
                        'title'    => (string) ($blk['title'] ?? ''),
                        'duration' => (int) ($blk['duration'] ?? 0),
                        'date'     => (string) $dKey,
                    ];
                }
            }
        }
        $shareCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_mentor_shared_reviews WHERE student_id = %d",
            $sid
        ));
        echo PHP_EOL . wp_json_encode([
            'mentor_task_count' => count($mentorTasks),
            'mentor_tasks'      => $mentorTasks,
            'share_count'       => $shareCount,
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'bump_planner_revision') {
        $targetDate = (string) ($cliOpts['target-date'] ?? wp_date('Y-m-d'));
        $toolRepo = new UniversalToolRepository();
        $planSvc  = new PlanJourneyService($toolRepo);
        $res = $planSvc->createTask($sid, [
            'action_id'            => 'wrb_concurrent_bump_' . wp_generate_uuid4(),
            'title'                => 'Concurrent Thermodynamics Formula Revision [FIXTURE]',
            'subject'              => 'Physics',
            'chapter'              => 'Thermodynamics',
            'task_type'            => 'Revision',
            'objective'            => 'Review Carnot cycle efficiency.',
            'completion_criterion' => 'Write Carnot efficiency formula from memory.',
            'date'                 => $targetDate,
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

    fwrite(STDERR, "Unknown helper-action: {$act}\n");
    exit(1);
}

$passed = 0;
$failed = 0;

function wrbOk(bool $cond, string $msg): void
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

function wrbCleanupUser(wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0 || in_array($uid, [95, 96], true)) {
        return;
    }
    delete_transient('cnm_test_wr_fail_' . $uid);
    delete_user_meta($uid, 'cnm_assigned_mentor_id');
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_mentor_review_feedback', ['mentor_id' => $uid]);
    $wpdb->delete($p . 'cnm_mentor_review_feedback', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_mentor_shared_reviews', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_mentor_shared_reviews', ['mentor_id' => $uid]);

    foreach ([
        'cnm_weekly_reviews',
        'cnm_focus_sessions',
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
echo "  REFOCUS WEEKLY REVIEW & MENTORSHIP V1 HEADLESS CHROME VERIFICATION" . PHP_EOL;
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
wrbOk(true, 'Pre-test invariants verified (Student 96 score 167 = 175.00 & 17 tool states; Student 95 row 24; Founder reviews 336/337)');

$suffix               = substr(md5(uniqid('wrb_', true)), 0, 8);
$createdUsers         = [];
$createdCourseIds     = [];
$createdLessonIds     = [];
$createdCheckpointIds = [];
$createdQuestionIds   = [];
$createdSubjectIds    = [];
$createdTopicIds      = [];
$createdSubTopicIds   = [];
$exitCode             = 0;

$childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_wr_browser_out_');
$childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_wr_browser_err_');

try {
    if (!get_role('student')) {
        add_role('student', 'Student', ['read' => true]);
    }
    if (!get_role('parent')) {
        add_role('parent', 'Parent', ['read' => true]);
    }
    if (!get_role('mentor')) {
        add_role('mentor', 'Mentor', ['read' => true]);
    }

    $studentId = (int) wp_create_user('wrb_student_' . $suffix, 'TestPass123!', 'wrb_student_' . $suffix . '@example.test');
    (new WP_User($studentId))->set_role('student');
    wp_update_user(['ID' => $studentId, 'display_name' => 'Aarav WeeklyReview Browser ' . $suffix]);
    update_user_meta($studentId, 'cnm_onboarding_completed', '1');
    update_user_meta($studentId, 'cnm_is_test_fixture', '1');
    $createdUsers[] = $studentId;

    $mentorId = (int) wp_create_user('wrb_mentor_' . $suffix, 'TestPass123!', 'wrb_mentor_' . $suffix . '@example.test');
    (new WP_User($mentorId))->set_role('mentor');
    wp_update_user(['ID' => $mentorId, 'display_name' => 'Dr. Meera Krishnan (Mentor)']);
    update_user_meta($mentorId, 'cnm_onboarding_completed', '1');
    update_user_meta($mentorId, 'cnm_is_test_fixture', '1');
    $createdUsers[] = $mentorId;

    $parentId = (int) wp_create_user('wrb_parent_' . $suffix, 'TestPass123!', 'wrb_parent_' . $suffix . '@example.test');
    (new WP_User($parentId))->set_role('parent');
    wp_update_user(['ID' => $parentId, 'display_name' => 'Parent Browser ' . $suffix]);
    update_user_meta($parentId, 'cnm_onboarding_completed', '1');
    update_user_meta($parentId, 'cnm_is_test_fixture', '1');
    $createdUsers[] = $parentId;

    update_user_meta($studentId, 'cnm_timezone', 'Asia/Kolkata');
    update_user_meta($studentId, 'cnm_target_exam', 'JEE Advanced');
    update_user_meta($studentId, 'cnm_academic_class', '12');

    // Grant REFOCUS + REINFORCE entitlements
    $entRepo = function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository($wpdb);
    $entRepo->grantEntitlement($studentId, 'refocus', ['source' => 'wr_v1_browser_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentId, 'reinforce', ['source' => 'wr_v1_browser_test', 'is_unlimited' => true]);
    update_user_meta($studentId, 'cnm_student_entitlements', ['REFOCUS', 'REINFORCE']);

    // Link Parent & Mentor
    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $parentId,
        'student_id'        => $studentId,
        'relationship_type' => 'parent',
        'created_at'        => current_time('mysql'),
    ]);
    $mentorRepo = new MentorWorkflowRepository($wpdb);
    $mentorRepo->assignMentor($studentId, $mentorId, $studentId, 'Assigned for Weekly Review v1 browser test');

    $tz = new DateTimeZone('Asia/Kolkata');
    $nowLocal = new DateTimeImmutable('now', $tz);
    $dow = (int) $nowLocal->format('N');
    $mondayLocal = $nowLocal->modify('-' . ($dow - 1) . ' days')->setTime(0, 0, 0);
    $nextMondayLocal = $mondayLocal->modify('+7 days');
    $d1 = $mondayLocal->format('Y-m-d');
    $d2 = $mondayLocal->modify('+1 day')->format('Y-m-d');
    $d3 = $mondayLocal->modify('+2 days')->format('Y-m-d');
    $d4 = $mondayLocal->modify('+3 days')->format('Y-m-d');
    $nextD1 = $nextMondayLocal->format('Y-m-d');
    $nextD2 = $nextMondayLocal->modify('+1 day')->format('Y-m-d');

    // Seed canonical power_planner/default WITHOUT wp_cnm_universal_tool_history row before week start
    // so that "Based on the current saved plan; original commitment history unavailable." is shown!
    $toolRepo = new UniversalToolRepository();
    $plannerPayload = [
        'revision' => 2,
        'planner'  => [
            $d1 => [
                'blocks' => [
                    [
                        'id'                     => 'tsk_wrb_done_' . $suffix,
                        'title'                  => 'Rotational Kinematics Concept Notes',
                        'subject'                => 'Physics',
                        'chapter'                => 'Rotational Dynamics',
                        'task_type'              => 'Theory',
                        'duration'               => 40,
                        'status'                 => 'Completed',
                        'is_completed'           => true,
                        'manual_minutes_by_date' => [$d1 => 40],
                        'completion_criterion'   => 'Summarize axis theorems.',
                    ],
                ],
            ],
            $d2 => [
                'blocks' => [
                    [
                        'id'                     => 'tsk_wrb_partial_' . $suffix,
                        'title'                  => 'Torque & Angular Momentum Drill',
                        'subject'                => 'Physics',
                        'chapter'                => 'Rotational Dynamics',
                        'task_type'              => 'Practice',
                        'duration'               => 60,
                        'status'                 => 'Partially Done',
                        'progress_pct'           => 50,
                        'manual_minutes_by_date' => [$d2 => 30],
                        'completion_criterion'   => 'Solve 12 problems.',
                    ],
                ],
            ],
            $d3 => [
                'blocks' => [
                    [
                        'id'                   => 'tsk_wrb_blocked_' . $suffix,
                        'title'                => 'Rolling Motion Mixed Problems',
                        'subject'              => 'Physics',
                        'chapter'              => 'Rotational Dynamics',
                        'task_type'            => 'Practice',
                        'duration'             => 50,
                        'status'               => 'Blocked',
                        'is_blocked'           => true,
                        'blocker_reason'       => 'Concept gap on instantaneous axis of rotation.',
                        'completion_criterion' => 'Complete 8 rolling problems.',
                    ],
                ],
            ],
            $d4 => [
                'blocks' => [
                    [
                        'id'                   => 'tsk_wrb_unfin_' . $suffix,
                        'title'                => 'Chemical Equilibrium NCERT Revision',
                        'subject'              => 'Chemistry',
                        'chapter'              => 'Equilibrium',
                        'task_type'            => 'Revision',
                        'duration'             => 45,
                        'status'               => 'Not Started',
                        'completion_criterion' => 'Revise Le Chatelier principle notes.',
                    ],
                ],
            ],
            $nextD1 => [
                'blocks' => [
                    [
                        'id'                   => 'tsk_wrb_next_existing_' . $suffix,
                        'title'                => 'Electrostatics Coulomb Law Foundation',
                        'subject'              => 'Physics',
                        'chapter'              => 'Electrostatics',
                        'task_type'            => 'Theory',
                        'duration'             => 45,
                        'status'               => 'Not Started',
                        'completion_criterion' => 'Complete lecture notes.',
                    ],
                ],
            ],
        ],
        'unscheduled' => [
            [
                'id'                   => 'tsk_wrb_unsch_' . $suffix,
                'title'                => 'Coordinate Geometry Formula Sheet',
                'subject'              => 'Mathematics',
                'task_type'            => 'Revision',
                'duration'             => 25,
                'status'               => 'Not Started',
                'is_unscheduled'       => true,
                'completion_criterion' => 'Write parabola standard forms.',
            ],
        ],
    ];
    $toolRepo->saveState($studentId, 'power_planner', 'default', $plannerPayload);
    // Remove tool history rows so original commitment history is unavailable for the notice test
    $wpdb->delete($p . 'cnm_universal_tool_history', [
        'student_id' => $studentId,
        'tool_type'  => 'power_planner',
    ]);

    // Seed Rank Snapshot state (protected student-owned ratings)
    $rankPayload = [
        'chapters' => [
            'rotational_motion' => [
                'grade'          => 'C',
                'previous_grade' => 'B',
                'subject'        => 'Physics',
                'updated_at'     => $d2 . ' 16:00:00',
            ],
        ],
    ];
    $toolRepo->saveState($studentId, 'rank_snapshot', 'default', $rankPayload);
    $rankSnapBefore = $wpdb->get_row($wpdb->prepare(
        "SELECT data, updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'rank_snapshot' LIMIT 1",
        $studentId
    ), ARRAY_A);

    // Seed Focus Block session with private distraction note
    $wpdb->insert($p . 'cnm_focus_sessions', [
        'student_id'               => $studentId,
        'session_uuid'             => 'fbuuid_wrb_' . $suffix,
        'subject_label'            => 'Physics',
        'objective'                => 'Rotational Kinematics Focus Block',
        'duration_seconds'         => 2400,
        'planned_duration_seconds' => 2400,
        'completion_status'        => 'completed',
        'distraction_count'        => 1,
        'distraction_log_json'     => wp_json_encode([['category' => 'doorbell', 'note' => 'PRIVATE_DISTRACTION_DOORBELL_' . $suffix]]),
        'notes'                    => 'PRIVATE_FOCUS_NOTE_' . $suffix,
        'daily_attribution_json'   => wp_json_encode([$d1 => 2400]),
        'started_at'               => $d1 . ' 10:00:00',
        'completed_at'             => $d1 . ' 10:40:00',
    ]);

    // Seed Checkpoint Attempt & Practice Events (1/3 independent, 1 assisted, 1 solution view)
    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'      => wp_generate_uuid4(),
        'action_id'         => 'wrb_att_' . $suffix,
        'checkpoint_id'     => 9901,
        'lesson_id'         => 101,
        'student_id'        => $studentId,
        'attempt_number'    => 1,
        'status'            => 'completed',
        'score_percentage'  => 66.67,
        'score_obtained'    => 7.00,
        'total_questions'   => 3,
        'correct_count'     => 2,
        'incorrect_count'   => 1,
        'unattempted_count' => 0,
        'detailed_results'  => wp_json_encode([
            ['question_id' => 601, 'is_correct' => true,  'is_unattempted' => false],
            ['question_id' => 602, 'is_correct' => true,  'is_unattempted' => false], // assisted
            ['question_id' => 603, 'is_correct' => false, 'is_unattempted' => false], // solution viewed
        ]),
        'created_at'        => $d2 . ' 14:00:00',
        'updated_at'        => $d2 . ' 14:25:00',
        'submitted_at'      => $d2 . ' 14:25:00',
    ]);
    $attemptId = (int) $wpdb->insert_id;

    $authoritativeAttemptBefore = $wpdb->get_row($wpdb->prepare(
        "SELECT score_obtained, score_percentage, correct_count, incorrect_count, unattempted_count, detailed_results
           FROM {$p}cnm_checkpoint_attempts WHERE id = %d",
        $attemptId
    ), ARRAY_A);

    $wpdb->insert($p . 'cnm_practice_events', [
        'student_id'       => $studentId,
        'lesson_id'        => 101,
        'checkpoint_id'    => 9901,
        'attempt_number'   => 1,
        'question_id'      => 602,
        'event_type'       => 'hint_viewed',
        'bypassed_attempt' => 0,
        'action_id'        => 'wrb_ev_h_' . $suffix,
        'created_at'       => $d2 . ' 14:10:00',
    ]);
    $wpdb->insert($p . 'cnm_practice_events', [
        'student_id'       => $studentId,
        'lesson_id'        => 101,
        'checkpoint_id'    => 9901,
        'attempt_number'   => 1,
        'question_id'      => 603,
        'event_type'       => 'solution_viewed',
        'bypassed_attempt' => 1,
        'action_id'        => 'wrb_ev_s_' . $suffix,
        'created_at'       => $d2 . ' 14:15:00',
    ]);

    // Seed Mock Autopsy with 1 unscheduled correction item
    $autopsyUid = 'ma_wrb_' . $suffix;
    $wpdb->insert($p . 'cnm_mock_autopsies', [
        'autopsy_uid'           => $autopsyUid,
        'student_id'            => $studentId,
        'source_type'           => 'checkpoint_attempt',
        'checkpoint_attempt_id' => $attemptId,
        'status'                => 'completed',
        'notes'                 => 'Need to rework rotational equilibrium.',
        'version'               => 1,
        'reviewed_at'           => $d3 . ' 15:00:00',
        'created_at'            => $d3 . ' 14:30:00',
        'updated_at'            => $d3 . ' 15:00:00',
        'is_test_fixture'       => 1,
    ]);
    $wpdb->insert($p . 'cnm_mock_autopsy_items', [
        'entry_uid'             => 'mai_wrb_' . $suffix,
        'autopsy_uid'           => $autopsyUid,
        'student_id'            => $studentId,
        'checkpoint_attempt_id' => $attemptId,
        'question_id'           => 603,
        'subject'               => 'Physics',
        'chapter_link'          => 'Rotational Motion',
        'primary_cause'         => 'Concept gap',
        'corrective_action'     => 'Rework rotational equilibrium torque balance.',
        'action_task_published' => 0,
        'created_at'            => $d3 . ' 15:00:00',
        'updated_at'            => $d3 . ' 15:00:00',
        'is_test_fixture'       => 1,
    ]);

    // Seed Win Vault item
    $wpdb->insert($p . 'cnm_win_vault', [
        'student_id'   => $studentId,
        'source_tool'  => 'focus_blocks',
        'source_event' => 'session_completed',
        'event_key'    => 'win_wrb_' . $suffix,
        'win_type'     => 'focus_streak',
        'title'        => 'Completed 40-minute Physics Focus Block',
        'description'  => 'Completed 40-minute Physics Focus Block without giving up',
        'category'     => 'consistency',
        'created_at'   => $d1 . ' 11:00:00',
    ]);

    wrbOk(
        $studentId > 0 && $mentorId > 0 && $parentId > 0 && $attemptId > 0,
        "Seeded disposable student #{$studentId}, assigned mentor #{$mentorId}, linked parent #{$parentId}, and week evidence fixtures"
    );

    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    $mentorCookie  = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($mentorId, time() + 3600, 'logged_in');
    $parentCookie  = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');

    $artifactDir = !empty($cliOpts['artifact-dir'])
        ? (string) $cliOpts['artifact-dir']
        : 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/evidence/weekly_review_v1';

    $jsScript = __DIR__ . '/RefocusWeeklyReviewBrowserTest.js';
    $phpExe   = PHP_BINARY;
    $phpIni   = php_ini_loaded_file() ?: '';

    $cmd = 'node "' . $jsScript . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --mentor-cookie "' . $mentorCookie . '"'
        . ' --parent-cookie "' . $parentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --next-week-date "' . $nextD2 . '"'
        . ' --secret-distraction "PRIVATE_DISTRACTION_DOORBELL_' . $suffix . '"'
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
        throw new RuntimeException('FATAL: Failed to launch node RefocusWeeklyReviewBrowserTest.js');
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

    wrbOk(
        !$timedOut && $exitCode === 0,
        "Headless Chrome Weekly Review & Mentorship v1 desktop & 390px mobile journey completed cleanly in {$elapsedSec}s (exit_code={$exitCode}, limit=88s)"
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
    $xpCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d",
        $studentId
    ));

    wrbOk(
        $authoritativeAttemptAfter === $authoritativeAttemptBefore
        && $rankSnapAfter === $rankSnapBefore
        && $xpCount === 0,
        'Authoritative wp_cnm_checkpoint_attempts record and student-owned Rank Snapshot A/B/C/N/A ratings remained byte-identical (0 invented XP rows)'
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
        wrbCleanupUser($wpdb, $p, (int) $uid);
    }
}

// Post-Cleanup Protected Historical DB Invariants
$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

wrbOk(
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
