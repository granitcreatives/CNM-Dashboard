<?php
declare(strict_types=1);

/**
 * REFOCUS Strategy Sessions v1 — Bounded Real Headless Chrome Browser E2E & Layout Runner
 *
 * Time limits:
 * - Inner browser journey deadline: <= 90 seconds ($maxExecutionSeconds = 88, JS timeout = 82s).
 * - Outer PowerShell runner watchdog: <= 120 seconds.
 * - Child stdout/stderr redirected to temp files on Windows (no blocking sequential pipe reads).
 *
 * Fast CLI helper actions invoked mid-journey by RefocusStrategySessionsBrowserTest.js:
 *   php RefocusStrategySessionsBrowserRunner.php --helper-action=arm_failure --student-id=123 --failure-point=before_save_exercise
 *   php RefocusStrategySessionsBrowserRunner.php --helper-action=verify_state --student-id=123
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\App\Services\Refocus\StrategySessionsService;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\LectureProgressRepository;
use CNM\Dashboard\Database\MentorWorkflowRepository;
use CNM\Dashboard\Database\UniversalToolRepository;

global $wpdb;
$p = $wpdb->prefix;

$cliOpts = getopt('', [
    'helper-action::',
    'student-id::',
    'failure-point::',
    'task-id::',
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
        $fp = (string) ($cliOpts['failure-point'] ?? 'save_exercise');
        update_option('cnm_ss_fail_checkpoint_' . $sid, [
            'checkpoint' => $fp,
            'message'    => "Simulated Strategy Sessions failure at {$fp}.",
        ], false);
        echo PHP_EOL . wp_json_encode([
            'armed'         => true,
            'failure_point' => $fp,
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'external_planner_edit') {
        $tid = (string) ($cliOpts['task-id'] ?? '');
        $planSvc = new PlanJourneyService();
        [, $curRev] = $planSvc->getRawPlannerState($sid);
        $updRes = $planSvc->updateTask($sid, [
            'task_id'           => $tid,
            'action_id'         => 'browser_ext_edit_' . uniqid(),
            'expected_revision' => $curRev,
            'title'             => 'Rotational Motion (Externally Updated Before Reconcile)',
        ]);
        echo PHP_EOL . wp_json_encode([
            'updated'      => true,
            'new_revision' => (int) ($updRes['revision'] ?? ($curRev + 1)),
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'verify_state') {
        $appsTable = $p . 'cnm_strategy_applications';
        $appRows = $wpdb->get_results($wpdb->prepare(
            "SELECT application_uid, session_id, exercise_status, application_status, planner_handoff_status,
                    linked_task_id, chosen_action_text, is_student_reported_trial, feedback_outcome,
                    follow_up_change_note, linked_evidence_json, last_action_id, action_ledger_json, version
               FROM {$appsTable}
              WHERE student_id = %d
              ORDER BY id ASC",
            $sid
        ), ARRAY_A) ?: [];

        $planSvc = new PlanJourneyService();
        [$planData, $planRev] = $planSvc->getRawPlannerState($sid);
        $allTasks = [];
        foreach (($planData['planner'] ?? []) as $dateKey => $dayObj) {
            foreach (($dayObj['blocks'] ?? []) as $blk) {
                if (is_array($blk)) {
                    $allTasks[] = [
                        'id'       => $blk['id'] ?? '',
                        'title'    => $blk['title'] ?? '',
                        'duration' => (int) ($blk['duration'] ?? 0),
                        'date'     => $dateKey,
                        'notes'    => $blk['notes'] ?? '',
                    ];
                }
            }
        }

        $sharedCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_mentor_shared_reviews WHERE student_id = %d",
            $sid
        ));
        $xpCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d",
            $sid
        ));

        echo PHP_EOL . wp_json_encode([
            'application_count' => count($appRows),
            'applications'      => $appRows,
            'planner_revision'  => $planRev,
            'planner_tasks'     => $allTasks,
            'shared_count'      => $sharedCount,
            'xp_count'          => $xpCount,
        ]) . PHP_EOL;
        exit(0);
    }

    fwrite(STDERR, "Unknown helper-action: {$act}\n");
    exit(1);
}

$passed = 0;
$failed = 0;

function ssbOk(bool $cond, string $msg): void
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

function ssbCleanupUser(wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0 || in_array($uid, [95, 96], true)) {
        return;
    }
    delete_transient('cnm_ss_fail_checkpoint_' . $uid);
    delete_user_meta($uid, 'cnm_assigned_mentor_id');
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_mentor_review_feedback', ['mentor_id' => $uid]);
    $wpdb->delete($p . 'cnm_mentor_review_feedback', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_mentor_shared_reviews', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_mentor_shared_reviews', ['mentor_id' => $uid]);

    foreach ([
        'cnm_strategy_applications',
        'cnm_weekly_reviews',
        'cnm_focus_sessions',
        'cnm_mock_autopsy_items',
        'cnm_mock_autopsies',
        'cnm_checkpoint_attempts',
        'cnm_practice_events',
        'cnm_universal_tool_states',
        'cnm_universal_tool_history',
        'cnm_entitlements',
        'cnm_entitlement_audit_log',
        'cnm_daily_missions',
        'cnm_xp_transactions',
        'cnm_win_vault',
        'cnm_lesson_progress',
        'cnm_lesson_notes',
        'cnm_course_discussions',
    ] as $tbl) {
        $fullTbl = $p . $tbl;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTbl)) === $fullTbl) {
            if ($tbl === 'cnm_course_discussions') {
                $wpdb->delete($fullTbl, ['author_id' => $uid]);
            } else {
                $wpdb->delete($fullTbl, ['student_id' => $uid]);
            }
        }
    }
    wp_delete_user($uid);
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  REFOCUS STRATEGY SESSIONS V1 HEADLESS CHROME VERIFICATION" . PHP_EOL;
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
ssbOk(true, 'Pre-test invariants verified (Student 96 score 167 = 175.00 & 17 tool states; Student 95 row 24; Founder reviews 336/337)');

$suffix           = substr(md5(uniqid('ssb_', true)), 0, 8);
$createdUsers     = [];
$createdCourseIds = [];
$createdLessonIds = [];
$exitCode         = 0;

$childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_ss_browser_out_');
$childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_ss_browser_err_');

try {
    if (!get_role('student')) {
        add_role('student', 'Student', ['read' => true]);
    }
    if (!get_role('parent')) {
        add_role('parent', 'Parent', ['read' => true]);
    }

    // Returning student
    $studentId = (int) wp_create_user('ssb_student_' . $suffix, 'TestPass123!', 'ssb_student_' . $suffix . '@example.test');
    (new WP_User($studentId))->set_role('student');
    wp_update_user(['ID' => $studentId, 'display_name' => 'Aarav Strategy Browser ' . $suffix]);
    update_user_meta($studentId, 'cnm_onboarding_completed', '1');
    update_user_meta($studentId, 'cnm_is_test_fixture', '1');
    update_user_meta($studentId, 'cnm_timezone', 'Asia/Kolkata');
    update_user_meta($studentId, 'cnm_target_exam', 'JEE Advanced');
    update_user_meta($studentId, 'cnm_academic_class', '12');
    $createdUsers[] = $studentId;

    // First-visit student (no resume, no saved methods)
    $firstVisitId = (int) wp_create_user('ssb_first_' . $suffix, 'TestPass123!', 'ssb_first_' . $suffix . '@example.test');
    (new WP_User($firstVisitId))->set_role('student');
    wp_update_user(['ID' => $firstVisitId, 'display_name' => 'Diya FirstVisit Browser ' . $suffix]);
    update_user_meta($firstVisitId, 'cnm_onboarding_completed', '1');
    update_user_meta($firstVisitId, 'cnm_is_test_fixture', '1');
    update_user_meta($firstVisitId, 'cnm_timezone', 'Asia/Kolkata');
    $createdUsers[] = $firstVisitId;

    // Linked parent for privacy check
    $parentId = (int) wp_create_user('ssb_parent_' . $suffix, 'TestPass123!', 'ssb_parent_' . $suffix . '@example.test');
    (new WP_User($parentId))->set_role('parent');
    wp_update_user(['ID' => $parentId, 'display_name' => 'Parent Browser ' . $suffix]);
    update_user_meta($parentId, 'cnm_onboarding_completed', '1');
    update_user_meta($parentId, 'cnm_is_test_fixture', '1');
    $createdUsers[] = $parentId;

    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $parentId,
        'student_id'        => $studentId,
        'relationship_type' => 'parent',
        'created_at'        => current_time('mysql'),
    ]);

    // Grant REFOCUS entitlements
    $entRepo = function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository($wpdb);
    foreach ([$studentId, $firstVisitId] as $uid) {
        $entRepo->grantEntitlement($uid, 'refocus', ['source' => 'ss_v1_browser_test', 'is_unlimited' => true, 'is_test_fixture' => true]);
        update_user_meta($uid, 'cnm_student_entitlements', ['REFOCUS']);
    }

    // Ensure disposable local_fixture media file exists for Session 1 verification using a real playable MP4 video stream
    $fixtureDir = dirname(untrailingslashit(ABSPATH)) . '/protected_fixtures';
    if (!is_dir($fixtureDir)) {
        @mkdir($fixtureDir, 0775, true);
    }
    $fixtureFile = $fixtureDir . '/fixture_lesson_1.mp4';
    $sampleMp4 = $fixtureDir . '/sample_lecture.mp4';
    $createdFixtureFile = false;
    if (is_file($sampleMp4)) {
        @copy($sampleMp4, $fixtureFile);
        $createdFixtureFile = true;
    } elseif (!is_file($fixtureFile)) {
        @file_put_contents($fixtureFile, "DISPOSABLE_TEST_FIXTURE_MP4_PLACEHOLDER");
        $createdFixtureFile = true;
    }

    // Author 3 disposable Strategy Sessions via StrategySessionsService::upsertStrategySession
    $strategyService = function_exists('cnm_app')
        ? cnm_app(StrategySessionsService::class)
        : new StrategySessionsService($wpdb);

    $s1 = $strategyService->upsertStrategySession([
        'title'                  => 'Breaking Down 45-Minute Problem Sets into 25-Minute Sprints',
        'description'            => 'Replace open-ended problem blocks with bounded 25-minute execution sprints and a pre-staged formula checklist.',
        'category'               => 'Planning & Pacing',
        'learning_outcome'       => 'Convert one overloaded 45-minute problem block into a concrete 25-minute sprint.',
        'status'                 => 'published',
        'course_status'          => 'published',
        'required_entitlement'   => 'refocus',
        'is_introductory'        => true,
        'is_test_fixture'        => true,
        'include_test_fixtures'  => true,
        'session_version'        => 1,
        'content_version'        => 1,
        'exercise_version'       => 1,
        'duration_seconds'       => 480,
        'media_provider'         => 'local_fixture',
        'media_reference'        => 'fixture_lesson_1.mp4',
        'captions_available'     => true,
        'captions'               => [
            'available' => true,
            'cues'      => [
                ['start_seconds' => 0,   'end_seconds' => 30,  'text' => 'Replace open-ended 45-minute problem blocks with a strict 25-minute sprint boundary.'],
                ['start_seconds' => 30,  'end_seconds' => 90,  'text' => 'Stage your formula checklist before starting the 25-minute timer so you never stall mid-problem.'],
                ['start_seconds' => 90,  'end_seconds' => 240, 'text' => 'Write one concrete starting action step and link it to your Weekly Planner task.'],
            ],
        ],
        'supported_tool'         => 'weekly_planner',
        'application_mode'       => 'edit_or_create_task',
        'chapters'               => [
            ['timestamp_seconds' => 0,   'title' => 'Why 45-minute blocks stall mid-way'],
            ['timestamp_seconds' => 135, 'title' => 'Setting the 25-minute sprint boundary'],
            ['timestamp_seconds' => 285, 'title' => 'Writing your exact starting step'],
        ],
        'supplements'            => [
            [
                'title'   => '25-Minute Sprint Checklist',
                'type'    => 'checklist',
                'summary' => 'Pre-block readiness: formula sheet open, timer set to 25m, phone out of reach.',
            ],
        ],
        'recommendation_rules'   => [
            ['type' => 'weekly_review_blocker', 'blockers' => ['unrealistic_workload']],
        ],
        'exercise_spec'          => [
            'title'                  => '25-Minute Bounded Problem Sprint',
            'prompt'                 => 'Pick one scheduled task this week and rewrite it as a focused 25-minute sprint with an explicit starting step.',
            'action_label'           => 'Proposed action step for your sprint',
            'action_placeholder'     => 'Example: Break Rotational Motion problem set into one 25-minute sprint with formula sheet ready.',
            'supported_tool'         => 'weekly_planner',
            'application_mode'       => 'edit_or_create_task',
            'supports_task_selector' => true,
        ],
    ], $studentId);

    $createdCourseIds[] = (int) $s1['course_id'];
    $createdLessonIds[] = (int) $s1['session_id'];

    foreach ([$studentId, $firstVisitId] as $uid) {
        update_user_meta($uid, 'cnm_ss_test_only_course_id', (int) $s1['course_id']);
    }

    $s2 = $strategyService->upsertStrategySession([
        'course_id'              => (int) $s1['course_id'],
        'title'                  => 'Two-Pass Timed Triage for High-Pressure Mock Sections',
        'description'            => 'Secure high-confidence marks on Pass 1 before committing time to multi-step derivations on Pass 2.',
        'category'               => 'Exam Execution',
        'learning_outcome'       => 'Apply a strict 90-second skip rule on Pass 1 during timed Physics problem sets.',
        'status'                 => 'published',
        'required_entitlement'   => 'refocus',
        'is_introductory'        => false,
        'is_test_fixture'        => true,
        'include_test_fixtures'  => true,
        'session_version'        => 1,
        'content_version'        => 1,
        'exercise_version'       => 1,
        'duration_seconds'       => 540,
        'media_provider'         => 'mp4',
        'media_source'           => 'https://cdn.cnm.local/strategy/two-pass-triage.mp4',
        'recommendation_rules'   => [
            ['type' => 'focus_block_interruptions', 'min_distractions' => 1],
        ],
        'exercise_spec'          => [
            'method_title'     => 'Two-Pass 90-Second Triage Rule',
            'prompt'           => 'Write how you will apply the 90-second Pass 1 triage rule on your next practice set.',
            'supported_tool'   => 'focus_blocks',
            'application_mode' => 'standalone_method',
        ],
    ], $studentId);
    $createdLessonIds[] = (int) $s2['session_id'];

    $s3 = $strategyService->upsertStrategySession([
        'course_id'              => (int) $s1['course_id'],
        'title'                  => 'Error-Log Pre-Flight: Reviewing Past Mistakes Before Starting a New Chapter Task With Long Wrap Title Verification',
        'description'            => 'Spend 5 minutes reviewing your last 3 Mock Autopsy takeaways before starting a new practice block.',
        'category'               => 'Revision & Recall',
        'learning_outcome'       => 'Prevent repeat calculation and sign errors before starting a practice block.',
        'status'                 => 'published',
        'required_entitlement'   => 'refocus',
        'is_introductory'        => false,
        'is_test_fixture'        => true,
        'include_test_fixtures'  => true,
        'session_version'        => 1,
        'content_version'        => 1,
        'exercise_version'       => 1,
        'duration_seconds'       => 420,
        'media_provider'         => 'mp4',
        'media_source'           => 'https://cdn.cnm.local/strategy/error-log-preflight.mp4',
        'recommendation_rules'   => [
            ['type' => 'planner_task_outcome', 'outcomes' => ['blocked', 'partial']],
        ],
        'exercise_spec'          => [
            'method_title'     => '5-Minute Error-Log Pre-Flight',
            'prompt'           => 'Identify which error-log item you will check before starting your next study block.',
            'supported_tool'   => 'daily_missions',
            'application_mode' => 'edit_or_create_task',
        ],
    ], $studentId);
    $createdLessonIds[] = (int) $s3['session_id'];

    // Seed saved resume position 03:22 (202s) on Session 1 for returning student
    $strategyService->recordPlayback($studentId, [
        'session_id'       => (int) $s1['session_id'],
        'position_seconds' => 202.0,
        'is_seeking'       => true,
    ]);

    // Seed Weekly Planner (`power_planner/default`) so that:
    // - Target date `$d1` has 380m allocated out of 480m available (8h daily capacity)
    // - Linked task `tsk_ssb_rot_` has 45m duration
    // - When proposed action changes `tsk_ssb_rot_` from 45m to 25m (-20m delta),
    //   `capacity_after` is 360m / 480m = "6h allocated out of 8h available (75%)" (6 of 8 segments)!
    $tz = new DateTimeZone('Asia/Kolkata');
    $nowLocal = new DateTimeImmutable('now', $tz);
    $dow = (int) $nowLocal->format('N');
    $mondayLocal = $nowLocal->modify('-' . ($dow - 1) . ' days')->setTime(0, 0, 0);
    $d1 = $mondayLocal->format('Y-m-d');
    $d2 = $mondayLocal->modify('+1 day')->format('Y-m-d');

    $targetTaskId = 'tsk_ssb_rot_' . $suffix;
    $toolRepo = new UniversalToolRepository();
    $plannerPayload = [
        'revision'    => 2,
        'assumptions' => [
            'daily_availability_hours' => [
                'Monday'    => 8.0,
                'Tuesday'   => 8.0,
                'Wednesday' => 8.0,
                'Thursday'  => 8.0,
                'Friday'    => 8.0,
                'Saturday'  => 8.0,
                'Sunday'    => 8.0,
            ],
        ],
        'planner'     => [
            $d1 => [
                'blocks' => [
                    [
                        'id'                   => $targetTaskId,
                        'title'                => 'Rotational Motion Mixed Problem Set (Long Task Name Wrapping Check)',
                        'subject'              => 'Physics',
                        'chapter'              => 'Rotational Dynamics',
                        'task_type'            => 'Practice',
                        'duration'             => 45,
                        'start_time'           => '18:00',
                        'status'               => 'Not Started',
                        'objective'            => 'Solve 12 mixed torque and rolling motion problems.',
                        'completion_criterion' => '10/12 solved with full free-body diagrams.',
                    ],
                    [
                        'id'                   => 'tsk_ssb_chem_' . $suffix,
                        'title'                => 'Chemical Equilibrium NCERT & Exemplar Drill',
                        'subject'              => 'Chemistry',
                        'chapter'              => 'Equilibrium',
                        'task_type'            => 'Practice',
                        'duration'             => 135,
                        'status'               => 'Partially Done',
                        'outcome_state'        => 'partial',
                        'is_completed'         => false,
                        'completion_criterion' => 'Complete NCERT back exercises.',
                    ],
                    [
                        'id'                   => 'tsk_ssb_math_' . $suffix,
                        'title'                => 'Definite Integration Properties & Reduction Formulas',
                        'subject'              => 'Mathematics',
                        'chapter'              => 'Calculus',
                        'task_type'            => 'Theory',
                        'duration'             => 200,
                        'status'               => 'Not Started',
                        'completion_criterion' => 'Derive King and Queen rules.',
                    ],
                ],
            ],
        ],
    ];
    $toolRepo->saveState($studentId, 'power_planner', 'default', $plannerPayload);

    // Seed Weekly Review with student-reported `unrealistic_workload` blocker
    $wpdb->insert($p . 'cnm_weekly_reviews', [
        'week_key'        => $mondayLocal->format('o-\WW'),
        'student_id'      => $studentId,
        'week_start_date' => $d1,
        'week_end_date'   => $mondayLocal->modify('+6 days')->format('Y-m-d'),
        'review_status'   => 'completed',
        'reflection_json' => wp_json_encode([
            'what_worked'      => 'Morning Chemistry blocks were consistent.',
            'what_got_in_way'  => '45-minute Physics problem sets felt overloaded after school.',
            'what_will_change' => 'Break Physics problem sets into 25-minute sprints.',
            'blockers'         => ['unrealistic_workload'],
        ]),
        'version'         => 1,
        'completed_at'    => $d2 . ' 20:00:00',
        'created_at'      => $d2 . ' 19:50:00',
        'updated_at'      => $d2 . ' 20:00:00',
    ]);

    // Seed Focus Block for candidate evidence & recommendations
    $wpdb->insert($p . 'cnm_focus_sessions', [
        'student_id'               => $studentId,
        'session_uuid'             => 'fb_ssb_' . $suffix,
        'subject_label'            => 'Physics',
        'objective'                => 'Rotational Dynamics 25m Sprint',
        'duration_seconds'         => 1500,
        'planned_duration_seconds' => 1500,
        'completion_status'        => 'completed',
        'distraction_count'        => 2,
        'started_at'               => $d1 . ' 18:00:00',
        'completed_at'             => $d1 . ' 18:25:00',
    ]);

    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'      => wp_generate_uuid4(),
        'action_id'         => 'ssb_att_' . $suffix,
        'checkpoint_id'     => 9902,
        'lesson_id'         => (int) $s1['session_id'],
        'student_id'        => $studentId,
        'attempt_number'    => 1,
        'status'            => 'completed',
        'score_percentage'  => 75.00,
        'score_obtained'    => 12.00,
        'total_questions'   => 4,
        'correct_count'     => 3,
        'incorrect_count'   => 1,
        'unattempted_count' => 0,
        'detailed_results'  => wp_json_encode([
            ['question_id' => 701, 'is_correct' => true],
            ['question_id' => 702, 'is_correct' => true],
            ['question_id' => 703, 'is_correct' => true],
            ['question_id' => 704, 'is_correct' => false],
        ]),
        'created_at'        => $d1 . ' 16:00:00',
        'updated_at'        => $d1 . ' 16:20:00',
        'submitted_at'      => $d1 . ' 16:20:00',
    ]);
    $attemptId = (int) $wpdb->insert_id;

    $authoritativeAttemptBefore = $wpdb->get_row($wpdb->prepare(
        "SELECT score_obtained, score_percentage, correct_count, incorrect_count, unattempted_count, detailed_results
           FROM {$p}cnm_checkpoint_attempts WHERE id = %d",
        $attemptId
    ), ARRAY_A);

    // Seed Rank Snapshot state (protected student-owned ratings)
    $toolRepo->saveState($studentId, 'rank_snapshot', 'default', [
        'chapters' => [
            'rotational_dynamics' => [
                'grade'      => 'C',
                'subject'    => 'Physics',
                'updated_at' => $d1 . ' 15:00:00',
            ],
        ],
    ]);
    $rankSnapBefore = $wpdb->get_row($wpdb->prepare(
        "SELECT data, updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'rank_snapshot' LIMIT 1",
        $studentId
    ), ARRAY_A);

    ssbOk(
        $studentId > 0 && $firstVisitId > 0 && $parentId > 0 && (int) $s1['session_id'] > 0,
        "Seeded disposable returning student #{$studentId}, first-visit student #{$firstVisitId}, parent #{$parentId}, and 3 published Strategy Sessions (#{$s1['session_id']}, #{$s2['session_id']}, #{$s3['session_id']})"
    );

    $studentCookie    = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    $firstVisitCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($firstVisitId, time() + 3600, 'logged_in');
    $parentCookie     = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');

    $artifactDir = !empty($cliOpts['artifact-dir'])
        ? (string) $cliOpts['artifact-dir']
        : 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/evidence/strategy_sessions_v1';

    $jsScript = __DIR__ . '/RefocusStrategySessionsBrowserTest.js';
    $phpExe   = PHP_BINARY;
    $phpIni   = php_ini_loaded_file() ?: '';

    $cmd = 'node "' . $jsScript . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --first-visit-cookie "' . $firstVisitCookie . '"'
        . ' --parent-cookie "' . $parentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --session-id "' . (int) $s1['session_id'] . '"'
        . ' --target-task-id "' . $targetTaskId . '"'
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
        throw new RuntimeException('FATAL: Failed to launch node RefocusStrategySessionsBrowserTest.js');
    }

    $startTime = microtime(true);
    $maxExecutionSeconds = 88; // Strict <= 90s inner browser runner deadline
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

    ssbOk(
        !$timedOut && $exitCode === 0,
        "Headless Chrome Strategy Sessions v1 desktop (1440x900) & mobile (390x844) journey completed cleanly in {$elapsedSec}s (exit_code={$exitCode}, limit=88s)"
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

    ssbOk(
        $authoritativeAttemptAfter === $authoritativeAttemptBefore
        && $rankSnapAfter === $rankSnapBefore
        && $xpCount === 0,
        'Authoritative wp_cnm_checkpoint_attempts record and student-owned Rank Snapshot A/B/C/N/A ratings remained byte-identical (0 XP rows awarded)'
    );
} finally {
    if (!empty($createdFixtureFile) && isset($fixtureFile) && is_file($fixtureFile)) {
        @unlink($fixtureFile);
    }
    if (is_string($childStdoutFile) && is_file($childStdoutFile)) {
        @unlink($childStdoutFile);
    }
    if (is_string($childStderrFile) && is_file($childStderrFile)) {
        @unlink($childStderrFile);
    }
    foreach ($createdLessonIds as $lid) {
        delete_option('cnm_lesson_meta_' . (int) $lid);
        delete_option('cnm_strategy_session_spec_' . (int) $lid);
        $wpdb->delete($p . 'cnm_strategy_session_specs', ['lesson_id' => (int) $lid]);
        $wpdb->delete($p . 'cnm_course_lessons', ['id' => (int) $lid]);
    }
    foreach ($createdCourseIds as $cid) {
        $wpdb->delete($p . 'cnm_courses', ['id' => (int) $cid]);
    }
    foreach ($createdUsers as $uid) {
        ssbCleanupUser($wpdb, $p, (int) $uid);
    }
}

// Post-Cleanup Protected Historical DB Invariants
$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

ssbOk(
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
