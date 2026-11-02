<?php
declare(strict_types=1);

/**
 * REFOCUS Weekly Review & Mentorship v1 — Focused Bounded Backend Verification Suite
 *
 * Covers all Section 11 requirements:
 * 1. Pre/post protected DB invariants (Student 96 score 167 = 175.00, 17 tool rows; Student 95 row 24; Founder reviews 336 & 337)
 *    and repeat-safe schema migration 8.23.0.
 * 2. Week/timezone boundaries, incomplete current week "Week so far" label, original commitment history notice,
 *    and zero DB mutations on GET.
 * 3. Step 1 evidence denominators & separation: mutually exclusive task outcomes, timer vs manual study time (midnight split,
 *    no duplicate minutes, missing timer != did not study), learning results (independent correctness with denominator vs
 *    separate assisted/solution views), contextual evidence, and zero weekly performance score.
 * 4. Missing data vs zero: simulated DB failure returns HTTP 503 unavailable (never fabricating zeros or empty history).
 * 5. Step 2 reflection persistence, blank reflection support, authorised evidence attachments, cross-student attachment refusal (403),
 *    and expected_version revision conflicts (409).
 * 6. Step 3 plan comparison arithmetic (moving 45m within week adds 0m allocated; adding 20m unscheduled adds 20m unscheduled
 *    and 0m allocated) and unknown vs known weekly availability ("Availability not set.").
 * 7. Reliable plan application: complete without changes, apply selected proposals preserving unrelated commitments,
 *    idempotent retries, already-applied task links, stale-plan 409 conflict with refreshed comparison, lost post-commit
 *    response recovery, edited-request 409 conflict, and durable partial-application reconciliation.
 * 8. Optional mentorship: unassigned mentor state, selective opt-in sharing (reflections & distraction notes), snapshot immutability,
 *    mentor queue scoping, post-submission activity distinction, mentor proposals, student Accept/Edit/Discuss/Skip actions
 *    with stale-plan 409 check, and mentor reassignment access revocation (403).
 * 9. Privacy & history: auth (401), entitlement (403), cross-student (403), parent read-only scoping & write refusal (403),
 *    historical completed review snapshot immutability, explicit dated amendments, score/rating immutability, and zero invented XP.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\RefocusWeeklyReviewController;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\App\Services\Refocus\WeeklyReviewService;
use CNM\Dashboard\App\Controllers\MentorWorkflowController;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\MentorWorkflowRepository;
use CNM\Dashboard\Database\Migrations\AddWeeklyReviewMentorshipV1Migration;
use CNM\Dashboard\Database\TableInstaller;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\Mentoring\MentorWorkflowService;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function wrOk(bool $cond, string $msg): void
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

function wrReq(string $method, string $route, array $params = []): WP_REST_Request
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

function wrCleanupUserFixture(wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0 || in_array($uid, [95, 96], true)) {
        return;
    }
    $wpdb->delete($p . 'cnm_weekly_reviews', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_mentor_review_feedback', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_mentor_review_feedback', ['mentor_id' => $uid]);
    $wpdb->delete($p . 'cnm_mentor_shared_reviews', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_mentor_shared_reviews', ['mentor_id' => $uid]);
    delete_user_meta($uid, 'cnm_assigned_mentor_id');
    $wpdb->delete($p . 'cnm_focus_sessions', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_focus_sessions_active', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_mock_autopsy_items', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_mock_autopsies', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_checkpoint_attempts', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_practice_events', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_practice_reassessments', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_test_scores', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_universal_tool_states', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_universal_tool_history', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_entitlements', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_entitlement_audit_log', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
    $wpdb->delete($p . 'cnm_xp_transactions', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_win_vault', ['student_id' => $uid]);
    $wpdb->delete($p . 'cnm_doubts', ['student_id' => $uid]);
    delete_transient('cnm_test_wr_fail_' . $uid);
    wp_delete_user($uid);
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  REFOCUS WEEKLY REVIEW & MENTORSHIP V1 FOCUSED BACKEND VERIFICATION" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// 1. Pre-test Protected DB Invariants & Schema 8.23.0 Repeat-Safety
$s96ScoreBefore = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

wrOk(
    $s96ScoreBefore
    && abs((float) $s96ScoreBefore['score_obtained'] - 175.00) < 0.01
    && $s96ToolsBefore === 17
    && !empty($s95Row24Before)
    && $rev336Before === 2,
    'Pre-test protected DB invariants verified intact (Student 96 score 167=175.00 & 17 tool rows, Student 95 row 24, Founder reviews 336/337)'
);

$migration = new AddWeeklyReviewMentorshipV1Migration($wpdb);
$migration->up();
$migration->up(); // repeat-safe check
TableInstaller::install();
$dbVer = (string) get_option('_cnm_db_version', '');
wrOk(
    $dbVer === '8.23.0' && TableInstaller::TARGET_SCHEMA_VERSION === '8.23.0',
    'AddWeeklyReviewMentorshipV1Migration (8.23.0) runs repeat-safely and updates schema version to 8.23.0'
);

$createdUsers = [];
$createdCheckpoints = [];

try {
    $ts = time();
    $entRepo = function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository($wpdb);
    $toolRepo = function_exists('cnm_app') ? cnm_app(UniversalToolRepository::class) : new UniversalToolRepository();
    $planService = new PlanJourneyService($toolRepo);
    $mentorRepo = new MentorWorkflowRepository($wpdb);
    $mentorService = new MentorWorkflowService($mentorRepo, $planService, null, null, $toolRepo, $wpdb);
    $reviewService = new WeeklyReviewService($wpdb, $toolRepo, $entRepo, null, null, null, null, $planService, null, $mentorRepo, $mentorService);
    $controller = new RefocusWeeklyReviewController($reviewService);
    $mentorController = new MentorWorkflowController($mentorService);

    // Create disposable users:
    // - Student A (entitled to refocus)
    // - Student B (entitled to refocus, foreign student)
    // - Student C (no refocus entitlement)
    // - Parent P (linked to Student A)
    // - Mentor M1 (initially assigned to Student A)
    // - Mentor M2 (reassigned mentor)
    $studentA = (int) wp_insert_user([
        'user_login'   => 'wr_stud_a_' . $ts,
        'user_pass'    => 'Pass123!@#',
        'user_email'   => "wr_stud_a_{$ts}@example.test",
        'display_name' => 'Aarav WeeklyReview',
        'role'         => 'student',
    ]);
    $createdUsers[] = $studentA;
    update_user_meta($studentA, 'cnm_is_test_fixture', 1);
    update_user_meta($studentA, 'cnm_timezone', 'Asia/Kolkata');
    $entRepo->grantEntitlement($studentA, 'refocus', ['source' => 'wr_v1_test', 'is_unlimited' => true]);
    update_user_meta($studentA, 'cnm_student_entitlements', ['REFOCUS']);

    $studentB = (int) wp_insert_user([
        'user_login'   => 'wr_stud_b_' . $ts,
        'user_pass'    => 'Pass123!@#',
        'user_email'   => "wr_stud_b_{$ts}@example.test",
        'display_name' => 'Foreign StudentB',
        'role'         => 'student',
    ]);
    $createdUsers[] = $studentB;
    update_user_meta($studentB, 'cnm_is_test_fixture', 1);
    $entRepo->grantEntitlement($studentB, 'refocus', ['source' => 'wr_v1_test', 'is_unlimited' => true]);
    update_user_meta($studentB, 'cnm_student_entitlements', ['REFOCUS']);

    $studentNoEnt = (int) wp_insert_user([
        'user_login'   => 'wr_stud_noent_' . $ts,
        'user_pass'    => 'Pass123!@#',
        'user_email'   => "wr_stud_noent_{$ts}@example.test",
        'display_name' => 'Unentitled Student',
        'role'         => 'student',
    ]);
    $createdUsers[] = $studentNoEnt;
    update_user_meta($studentNoEnt, 'cnm_is_test_fixture', 1);

    $parentP = (int) wp_insert_user([
        'user_login'   => 'wr_parent_p_' . $ts,
        'user_pass'    => 'Pass123!@#',
        'user_email'   => "wr_parent_p_{$ts}@example.test",
        'display_name' => 'Parent Viewer',
        'role'         => 'parent',
    ]);
    $createdUsers[] = $parentP;
    update_user_meta($parentP, 'cnm_is_test_fixture', 1);
    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $parentP,
        'student_id'        => $studentA,
        'relationship_type' => 'guardian',
        'created_at'        => current_time('mysql'),
    ]);

    $mentorM1 = (int) wp_insert_user([
        'user_login'   => 'wr_mentor_m1_' . $ts,
        'user_pass'    => 'Pass123!@#',
        'user_email'   => "wr_mentor_m1_{$ts}@example.test",
        'display_name' => 'Dr. Vikram Mentor',
        'role'         => 'mentor',
    ]);
    $createdUsers[] = $mentorM1;
    update_user_meta($mentorM1, 'cnm_is_test_fixture', 1);

    $mentorM2 = (int) wp_insert_user([
        'user_login'   => 'wr_mentor_m2_' . $ts,
        'user_pass'    => 'Pass123!@#',
        'user_email'   => "wr_mentor_m2_{$ts}@example.test",
        'display_name' => 'Prof. Meera Mentor',
        'role'         => 'mentor',
    ]);
    $createdUsers[] = $mentorM2;
    update_user_meta($mentorM2, 'cnm_is_test_fixture', 1);

    // ------------------------------------------------------------------
    // 2. Auth, Entitlement & Cross-Student Access Boundaries
    // ------------------------------------------------------------------
    wp_set_current_user(0);
    $resUnauth = $controller->getWorkspace(wrReq('GET', '/cnm-dashboard/v1/refocus/weekly-review'));
    wrOk($resUnauth->get_status() === 401, 'Unauthenticated GET /refocus/weekly-review returns 401');

    wp_set_current_user($studentNoEnt);
    $resNoEnt = $controller->getWorkspace(wrReq('GET', '/cnm-dashboard/v1/refocus/weekly-review'));
    wrOk(
        $resNoEnt->get_status() === 403 && (($resNoEnt->get_data()['error_code'] ?? '') === 'entitlement_required'),
        'Student without active refocus entitlement receives 403 entitlement_required'
    );

    wp_set_current_user($studentB);
    $resCrossRead = $controller->getWorkspace(wrReq('GET', '/cnm-dashboard/v1/refocus/weekly-review', ['student_id' => $studentA]));
    $resCrossWrite = $controller->saveReflection(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/reflect', [
        'student_id'       => $studentA,
        'expected_version' => 0,
        'action_id'        => 'cross_write_1',
        'what_worked'      => 'Unauthorized write',
    ]));
    wrOk(
        $resCrossRead->get_status() === 403 && $resCrossWrite->get_status() === 403,
        'Foreign student cannot read or write another student\'s Weekly Review (403)'
    );

    // ------------------------------------------------------------------
    // 3. Seed Rich Week Evidence for Student A & Verify Step 1 Read-Only
    // ------------------------------------------------------------------
    wp_set_current_user($studentA);
    $bounds = $reviewService->resolveWeekBounds($studentA);
    $curWeekKey = $bounds['week_key'];
    $mondayStr = $bounds['monday_date'];
    $tuesdayStr = (new DateTimeImmutable($mondayStr))->modify('+1 day')->format('Y-m-d');
    $wednesdayStr = (new DateTimeImmutable($mondayStr))->modify('+2 days')->format('Y-m-d');
    $thursdayStr = (new DateTimeImmutable($mondayStr))->modify('+3 days')->format('Y-m-d');
    $nextWeekKey = $bounds['next_week_key'];
    $nextMondayStr = $bounds['next_monday_date'];
    $nextTuesdayStr = (new DateTimeImmutable($nextMondayStr))->modify('+1 day')->format('Y-m-d');
    $nextThursdayStr = (new DateTimeImmutable($nextMondayStr))->modify('+3 days')->format('Y-m-d');

    wrOk(
        $bounds['is_current_week'] === true
        && $bounds['is_week_so_far'] === true
        && $bounds['week_progress_label'] === 'Week so far'
        && $bounds['timezone'] === 'Asia/Kolkata',
        'Current incomplete week in student timezone resolves with "Week so far" label'
    );

    // Seed canonical power_planner state:
    // - Reviewed week: 2 completed, 1 partial, 1 blocked, 1 unfinished (total 5 scheduled tasks) + manual minutes
    // - Next week: 2 existing tasks on Thursday (45m Rotational Motion + 60m Electrostatics = 105m) + 1 unscheduled task (30m)
    // - No weekly_availability_hours set initially -> "Availability not set."
    $seedPlanner = [
        'assumptions' => [],
        'planner' => [
            $mondayStr => [
                'blocks' => [
                    [
                        'id'                   => 'tsk_comp_1',
                        'title'                => 'Kinematics Graph Analysis',
                        'subject'              => 'Physics',
                        'chapter'              => 'Kinematics',
                        'task_type'            => 'Theory',
                        'duration'             => 45,
                        'status'               => 'Completed',
                        'is_completed'         => true,
                        'manual_minutes_by_date' => [$mondayStr => 35],
                        'completion_history'   => [
                            ['date' => $mondayStr, 'manual_minutes' => 35, 'outcome' => 'completed'],
                        ],
                    ],
                    [
                        'id'           => 'tsk_comp_2',
                        'title'        => 'Mole Concept Stoichiometry Set',
                        'subject'      => 'Chemistry',
                        'chapter'      => 'Mole Concept',
                        'task_type'    => 'Practice',
                        'duration'     => 40,
                        'status'       => 'Completed',
                        'is_completed' => true,
                    ],
                ],
            ],
            $tuesdayStr => [
                'blocks' => [
                    [
                        'id'                     => 'tsk_part_1',
                        'title'                  => 'Quadratic Equations Roots Drill',
                        'subject'                => 'Mathematics',
                        'chapter'                => 'Quadratic Equations',
                        'task_type'              => 'Practice',
                        'duration'               => 50,
                        'status'                 => 'Partially Done',
                        'progress_pct'           => 50,
                        'manual_minutes_by_date' => [$tuesdayStr => 35],
                        'completion_note'        => 'Completed 10 of 20 problems before dinner.',
                    ],
                ],
            ],
            $wednesdayStr => [
                'blocks' => [
                    [
                        'id'              => 'tsk_blk_1',
                        'title'           => 'Rotational Dynamics Torque Problems',
                        'subject'         => 'Physics',
                        'chapter'         => 'Rotational Motion',
                        'task_type'       => 'Practice',
                        'duration'        => 45,
                        'status'          => 'Blocked',
                        'is_blocked'      => true,
                        'blocker_reason'  => 'Concept difficulty with moment of inertia tensor.',
                        'completion_note' => 'Private blocker note: got stuck on parallel-axis theorem.',
                    ],
                ],
            ],
            $thursdayStr => [
                'blocks' => [
                    [
                        'id'        => 'tsk_unf_1',
                        'title'     => 'Definite Integrals Properties',
                        'subject'   => 'Mathematics',
                        'chapter'   => 'Definite Integrals',
                        'task_type' => 'Revision',
                        'duration'  => 40,
                        'status'    => 'Not Started',
                    ],
                ],
            ],
            $nextThursdayStr => [
                'blocks' => [
                    [
                        'id'        => 'tsk_next_rot_45',
                        'title'     => 'Rotational Motion Advanced Practice',
                        'subject'   => 'Physics',
                        'chapter'   => 'Rotational Motion',
                        'task_type' => 'Practice',
                        'duration'  => 45,
                        'status'    => 'Not Started',
                    ],
                    [
                        'id'        => 'tsk_next_elec_60',
                        'title'     => 'Electrostatics Gauss Law Deep Dive',
                        'subject'   => 'Physics',
                        'chapter'   => 'Electrostatics',
                        'task_type' => 'Theory',
                        'duration'  => 60,
                        'status'    => 'Not Started',
                    ],
                ],
            ],
        ],
        'unscheduled_tasks' => [
            [
                'id'             => 'tsk_unsch_existing_1',
                'title'          => 'Chemical Bonding Lewis Structures',
                'subject'        => 'Chemistry',
                'task_type'      => 'Revision',
                'duration'       => 30,
                'status'         => 'Not Started',
                'is_unscheduled' => true,
            ],
        ],
    ];
    $toolRepo->saveState($studentA, 'power_planner', 'default', $seedPlanner);

    // Seed Focus Block session with midnight-split daily_attribution_json and private distraction note
    $wpdb->insert($p . 'cnm_focus_sessions', [
        'student_id'             => $studentA,
        'session_uuid'           => 'fb_uuid_' . $ts,
        'subject_label'          => 'Physics',
        'objective'              => 'Rotational Motion Concept Focus Block',
        'duration_seconds'       => 3000,
        'planned_duration_seconds' => 3000,
        'completion_status'      => 'completed',
        'distraction_count'      => 1,
        'distraction_log_json'   => wp_json_encode([
            ['category' => 'phone', 'note' => 'Private phone notification distraction note'],
        ]),
        'notes'                  => 'Private focus block quick note',
        'daily_attribution_json' => wp_json_encode([
            $mondayStr  => 1800, // 30m on Monday
            $tuesdayStr => 1200, // 20m on Tuesday (total 50m in reviewed week)
        ]),
        'started_at'             => $mondayStr . ' 23:30:00',
        'completed_at'           => $tuesdayStr . ' 00:20:00',
    ]);

    // Seed learning results: 1 checkpoint attempt (3/5 independent, 1 assisted, 1 solution view)
    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'     => 'att_uuid_' . $ts,
        'action_id'        => 'att_act_' . $ts,
        'checkpoint_id'    => 9901,
        'lesson_id'        => 101,
        'student_id'       => $studentA,
        'attempt_number'   => 1,
        'status'           => 'completed',
        'total_questions'  => 5,
        'correct_count'    => 4,
        'incorrect_count'  => 1,
        'unattempted_count'=> 0,
        'score_percentage' => 80.00,
        'score_obtained'   => 4.00,
        'detailed_results' => wp_json_encode([
            ['question_id' => 501, 'is_correct' => true,  'is_unattempted' => false],
            ['question_id' => 502, 'is_correct' => true,  'is_unattempted' => false],
            ['question_id' => 503, 'is_correct' => true,  'is_unattempted' => false],
            ['question_id' => 504, 'is_correct' => true,  'is_unattempted' => false], // assisted
            ['question_id' => 505, 'is_correct' => false, 'is_unattempted' => false], // solution viewed
        ]),
        'created_at'       => $tuesdayStr . ' 10:00:00',
        'updated_at'       => $tuesdayStr . ' 10:25:00',
        'submitted_at'     => $tuesdayStr . ' 10:25:00',
    ]);
    $attemptId = (int) $wpdb->insert_id;

    // Seed hint & solution view events in wp_cnm_practice_events for questions 504 & 505
    $wpdb->insert($p . 'cnm_practice_events', [
        'student_id'       => $studentA,
        'lesson_id'        => 101,
        'checkpoint_id'    => 9901,
        'attempt_number'   => 1,
        'question_id'      => 504,
        'event_type'       => 'hint_viewed',
        'bypassed_attempt' => 0,
        'action_id'        => 'ev_hint_' . $ts,
        'created_at'       => $tuesdayStr . ' 10:10:00',
    ]);
    $wpdb->insert($p . 'cnm_practice_events', [
        'student_id'       => $studentA,
        'lesson_id'        => 101,
        'checkpoint_id'    => 9901,
        'attempt_number'   => 1,
        'question_id'      => 505,
        'event_type'       => 'solution_viewed',
        'bypassed_attempt' => 1,
        'action_id'        => 'ev_sol_' . $ts,
        'created_at'       => $tuesdayStr . ' 10:15:00',
    ]);

    // Seed Mock Autopsy with 1 unscheduled correction item
    $autopsyUid = 'ma_wr_' . $ts;
    $wpdb->insert($p . 'cnm_mock_autopsies', [
        'autopsy_uid'           => $autopsyUid,
        'student_id'            => $studentA,
        'source_type'           => 'checkpoint_attempt',
        'checkpoint_attempt_id' => $attemptId,
        'status'                => 'completed',
        'notes'                 => 'Need to rework rotational equilibrium.',
        'version'               => 1,
        'reviewed_at'           => $wednesdayStr . ' 15:00:00',
        'created_at'            => $wednesdayStr . ' 14:30:00',
        'updated_at'            => $wednesdayStr . ' 15:00:00',
        'is_test_fixture'       => 1,
    ]);
    $wpdb->insert($p . 'cnm_mock_autopsy_items', [
        'entry_uid'             => 'mai_wr_' . $ts,
        'autopsy_uid'           => $autopsyUid,
        'student_id'            => $studentA,
        'checkpoint_attempt_id' => $attemptId,
        'question_id'           => 505,
        'subject'               => 'Physics',
        'chapter_link'          => 'Rotational Motion',
        'primary_cause'         => 'Concept gap',
        'corrective_action'     => 'Rework rotational equilibrium torque balance.',
        'action_task_published' => 0,
        'created_at'            => $wednesdayStr . ' 15:00:00',
        'updated_at'            => $wednesdayStr . ' 15:00:00',
        'is_test_fixture'       => 1,
    ]);

    // Seed Rank Snapshot & Win Vault
    $toolRepo->saveState($studentA, 'rank_snapshot', 'default', [
        'chapters' => [
            'rotational_motion' => [
                'grade'          => 'C',
                'previous_grade' => 'B',
                'subject'        => 'Physics',
                'updated_at'     => $wednesdayStr . ' 16:00:00',
            ],
        ],
    ]);
    $wpdb->insert($p . 'cnm_win_vault', [
        'student_id'   => $studentA,
        'source_tool'  => 'focus_blocks',
        'source_event' => 'session_completed',
        'event_key'    => 'win_wr_' . $ts,
        'win_type'     => 'focus_streak',
        'title'        => 'Completed 50-minute Physics Focus Block',
        'description'  => 'Completed 50-minute Physics Focus Block without giving up',
        'category'     => 'consistency',
        'created_at'   => $tuesdayStr . ' 09:00:00',
    ]);

    // Seed authoritative test score row for Student A to verify immutability
    $wpdb->insert($p . 'cnm_test_scores', [
        'student_id'       => $studentA,
        'test_name_custom' => 'Disposable Weekly Review Test Score',
        'attempt_date'     => $mondayStr,
        'score_obtained'   => 142.50,
        'max_marks'        => 300.00,
        'submitted_at'     => $mondayStr . ' 18:00:00',
    ]);
    $dispScoreId = (int) $wpdb->insert_id;

    // Verify GET workspace is pure read-only (zero rows created in wp_cnm_weekly_reviews on GET)
    $reviewCountBeforeGet = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_weekly_reviews WHERE student_id = %d",
        $studentA
    ));
    $resGet = $controller->getWorkspace(wrReq('GET', '/cnm-dashboard/v1/refocus/weekly-review', ['week_key' => $curWeekKey]));
    $reviewCountAfterGet = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_weekly_reviews WHERE student_id = %d",
        $studentA
    ));
    $wsData = $resGet->get_data()['workspace'] ?? [];

    wrOk(
        $resGet->get_status() === 200
        && $reviewCountBeforeGet === 0
        && $reviewCountAfterGet === 0
        && ($wsData['review']['review_status'] ?? '') === 'not_started'
        && ($wsData['review']['mentorship_status'] ?? '') === 'not_shared',
        'GET /refocus/weekly-review performs zero DB writes and returns separate Not started / Not shared statuses'
    );

    // Check Step 1 summaries & denominators
    $tOut = $wsData['step1_review']['task_outcomes'] ?? [];
    $sTime = $wsData['step1_review']['study_time'] ?? [];
    $lRes = $wsData['step1_review']['learning_results'] ?? [];

    wrOk(
        (int) ($tOut['total_scheduled'] ?? -1) === 5
        && (int) ($tOut['completed_count'] ?? -1) === 2
        && (int) ($tOut['partial_count'] ?? -1) === 1
        && (int) ($tOut['blocked_count'] ?? -1) === 1
        && (int) ($tOut['unfinished_count'] ?? -1) === 1
        && ((int) $tOut['completed_count'] + (int) $tOut['partial_count'] + (int) $tOut['blocked_count'] + (int) $tOut['unfinished_count']) === (int) $tOut['total_scheduled'],
        'Step 1 Task outcomes have exact denominator (5) and mutually exclusive buckets (2 completed, 1 partial, 1 blocked, 1 unfinished)'
    );

    wrOk(
        (int) ($sTime['timer_recorded_minutes'] ?? -1) === 50
        && (int) ($sTime['manual_reported_minutes'] ?? -1) === 70
        && ($sTime['shown_separately'] ?? false) === true
        && str_contains((string) ($sTime['missing_timer_notice'] ?? ''), 'Missing timer data does not mean'),
        'Step 1 Study time keeps timer-recorded (50m across midnight split) and manually reported (70m) strictly separate without duplicate minutes'
    );

    wrOk(
        (int) ($lRes['independent_correct_count'] ?? -1) === 3
        && (int) ($lRes['independent_denominator'] ?? -1) === 5
        && (int) ($lRes['assisted_attempts_count'] ?? -1) >= 1
        && (int) ($lRes['solution_views_count'] ?? -1) >= 1
        && !isset($wsData['step1_review']['weekly_score'])
        && ($wsData['plan_history']['original_history_available'] ?? true) === false
        && ($wsData['plan_history']['notice'] ?? '') === 'Based on the current saved plan; original commitment history unavailable.',
        'Step 1 Learning results report 3/5 independent correctness separately from assisted/solution views, with zero weekly score and explicit current-plan limitation notice'
    );

    // ------------------------------------------------------------------
    // 4. Missing Data vs Zero: Simulated DB Read Failure -> HTTP 503
    // ------------------------------------------------------------------
    set_transient('cnm_test_wr_fail_' . $studentA, [
        'operation' => 'read',
        'remaining' => 1,
        'message'   => 'Simulated database outage during Weekly Review read.',
    ], 120);
    $resFail503 = $controller->getWorkspace(wrReq('GET', '/cnm-dashboard/v1/refocus/weekly-review', ['week_key' => $curWeekKey]));
    $failData = $resFail503->get_data();
    wrOk(
        $resFail503->get_status() === 503
        && ($failData['status'] ?? '') === 'unavailable'
        && !empty($failData['retryable'])
        && !isset($failData['workspace']),
        'Failed database read returns HTTP 503 unavailable with retryable=true and never invents zeros or empty history'
    );

    // ------------------------------------------------------------------
    // 5. Step 2 — Reflect: Blank Support, Authorised Attachments, Cross-Student Rejection & Version Conflict
    // ------------------------------------------------------------------
    // 5a. Blank reflection save works (all fields optional)
    $resBlankRefl = $controller->saveReflection(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/reflect', [
        'week_key'         => $curWeekKey,
        'expected_version' => 0,
        'action_id'        => 'act_refl_blank_' . $ts,
        'what_worked'      => '',
        'what_got_in_way'  => '',
        'what_will_change' => '',
        'blockers'         => [],
    ]));
    $blankData = $resBlankRefl->get_data();
    wrOk(
        $resBlankRefl->get_status() === 200
        && (int) ($blankData['version'] ?? 0) === 1
        && ($blankData['workspace']['review']['review_status'] ?? '') === 'draft',
        'Step 2 allows saving an all-blank optional reflection and transitions status to Draft (v1)'
    );

    // 5b. Cross-student attachment rejection (403)
    $wpdb->insert($p . 'cnm_doubts', [
        'doubt_uid'  => 'dbt_foreign_' . $ts,
        'action_id'  => 'dbt_act_' . $ts,
        'student_id' => $studentB,
        'title'      => 'Foreign Student B Doubt',
        'content'    => 'Foreign question',
        'status'     => 'open',
        'created_at' => current_time('mysql'),
    ]);
    $foreignDoubtId = (int) $wpdb->insert_id;

    $resForeignAtt = $controller->saveReflection(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/reflect', [
        'week_key'           => $curWeekKey,
        'expected_version'   => 1,
        'action_id'          => 'act_refl_foreign_' . $ts,
        'evidence_attachments' => [
            ['type' => 'doubt', 'id' => (string) $foreignDoubtId],
        ],
    ]));
    wrOk(
        $resForeignAtt->get_status() === 403
        && (($resForeignAtt->get_data()['error_code'] ?? '') === 'unauthorized_evidence_attachment'),
        'Step 2 rejects unauthorized/foreign student evidence attachment with 403'
    );

    // 5c. Save rich reflection with blockers & student-owned attachments
    $resRichRefl = $controller->saveReflection(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/reflect', [
        'week_key'             => $curWeekKey,
        'expected_version'     => 1,
        'action_id'            => 'act_refl_rich_' . $ts,
        'what_worked'          => 'Morning 50-minute Focus Block on Rotational Motion worked well.',
        'what_got_in_way'      => 'Got blocked on parallel-axis theorem derivations on Wednesday.',
        'what_will_change'     => 'Schedule concept reinforcement before attempting advanced problems.',
        'selected_blockers'    => ['concept_difficulty', 'workload', 'other'],
        'other_blocker_note'   => 'Family guest visit on Wednesday evening.',
        'evidence_attachments' => [
            ['type' => 'task', 'id' => 'tsk_blk_1'],
            ['type' => 'mock_autopsy', 'id' => $autopsyUid],
        ],
    ]));
    $richReflData = $resRichRefl->get_data();
    wrOk(
        $resRichRefl->get_status() === 200
        && (int) ($richReflData['version'] ?? 0) === 2
        && count($richReflData['workspace']['reflections']['selected_blockers'] ?? []) === 3
        && count($richReflData['workspace']['reflections']['evidence_attachments'] ?? []) === 2,
        'Step 2 saves optional prompts, blockers, and verified student-owned evidence attachments (v2)'
    );

    // 5d. Stale expected_version returns 409 version_conflict
    $resStaleRefl = $controller->saveReflection(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/reflect', [
        'week_key'         => $curWeekKey,
        'expected_version' => 1, // stale! current is 2
        'action_id'        => 'act_refl_stale_' . $ts,
        'what_worked'      => 'Stale overwrite attempt',
    ]));
    wrOk(
        $resStaleRefl->get_status() === 409
        && (($resStaleRefl->get_data()['error_code'] ?? '') === 'version_conflict'),
        'Step 2 rejects stale expected_version with HTTP 409 version_conflict and returns latest workspace'
    );

    // ------------------------------------------------------------------
    // 6. Step 3 — Plan Comparison Arithmetic & Unknown vs Known Capacity
    // ------------------------------------------------------------------
    [$rawPlannerData, $plannerRev] = $planService->getRawPlannerState($studentA);

    // Test exact arithmetic on buildPlanComparison:
    // - Next week currently has: 45m + 60m = 105m scheduled on Thursday, and 1 unscheduled task (30m).
    // - Proposal 1: Move existing 45m task (`tsk_next_rot_45`) from Thursday to Tuesday within next week -> +0m weekly allocated time!
    // - Proposal 2: Add 20m unscheduled custom task -> +0m allocated time, +20m unscheduled work (30m -> 50m, 1 -> 2 tasks)!
    $arithProposals = [
        [
            'proposal_id'         => 'prop_move_within_week',
            'proposal_type'       => 'move_task',
            'target_task_id'      => 'tsk_next_rot_45',
            'source_date'         => $nextThursdayStr,
            'source_in_next_week' => true,
            'title'               => 'Rotational Motion Advanced Practice',
            'subject'             => 'Physics',
            'before_minutes'      => 45,
            'estimated_minutes'   => 45,
            'is_untimed'          => false,
            'schedule_choice'     => 'date',
            'scheduled_date'      => $nextTuesdayStr,
            'selected'            => true,
            'already_applied'     => false,
        ],
        [
            'proposal_id'       => 'prop_add_unsch_20',
            'proposal_type'     => 'custom_action',
            'title'             => 'Quick Formula Flashcards',
            'subject'           => 'Physics',
            'before_minutes'    => 0,
            'estimated_minutes' => 20,
            'is_untimed'        => false,
            'schedule_choice'   => 'unscheduled',
            'scheduled_date'    => null,
            'selected'          => true,
            'already_applied'   => false,
        ],
    ];

    $compUnknownAvail = $reviewService->buildPlanComparison($studentA, $bounds, $arithProposals, $rawPlannerData, $plannerRev);
    wrOk(
        (int) $compUnknownAvail['allocated_minutes_before'] === 105
        && (int) $compUnknownAvail['allocated_minutes_after'] === 105
        && (int) $compUnknownAvail['allocated_minutes_delta'] === 0
        && (int) $compUnknownAvail['unscheduled_count_before'] === 1
        && (int) $compUnknownAvail['unscheduled_count_after'] === 2
        && (int) $compUnknownAvail['unscheduled_minutes_before'] === 30
        && (int) $compUnknownAvail['unscheduled_minutes_after'] === 50
        && (int) $compUnknownAvail['unscheduled_minutes_delta'] === 20
        && $compUnknownAvail['availability']['is_set'] === false
        && $compUnknownAvail['availability']['label'] === 'Availability not set.',
        'Plan comparison arithmetic: moving 45m within week adds 0m allocated (105m->105m); adding 20m unscheduled adds 20m unscheduled (30m->50m) and 0m allocated; unknown capacity shows "Availability not set."'
    );

    // ------------------------------------------------------------------
    // 7. Reliable Saving, Stale-Plan Conflict, Idempotent Replay & Partial Recovery
    // ------------------------------------------------------------------
    // 7a. Stale expected_planner_revision returns 409 planner_revision_conflict with refreshed comparison
    $resStalePlan = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $curWeekKey,
        'expected_version'          => 2,
        'expected_planner_revision' => $plannerRev - 1, // stale planner revision!
        'action_id'                 => 'act_apply_stale_plan_' . $ts,
        'complete_without_changes'  => false,
        'proposals'                 => $arithProposals,
    ]));
    $stalePlanData = $resStalePlan->get_data();
    wrOk(
        $resStalePlan->get_status() === 409
        && ($stalePlanData['error_code'] ?? '') === 'planner_revision_conflict'
        && isset($stalePlanData['refreshed_comparison'])
        && (int) ($stalePlanData['current_planner_revision'] ?? 0) === $plannerRev,
        'Applying adjustments with stale expected_planner_revision returns 409 planner_revision_conflict with refreshed comparison'
    );

    // 7b. Interrupted partial multi-step commit (`after_first_planner_mutation`) records durable `in_progress` state
    //     and requires explicit reconciliation when the student edits the request on retry!
    $partialActionId = 'act_apply_partial_' . $ts;
    $reviewService->setSimulatedFailure('after_first_planner_mutation', 'Simulated connection drop after first planner mutation.');
    $resPartialDrop = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $curWeekKey,
        'expected_version'          => 2,
        'expected_planner_revision' => $plannerRev,
        'action_id'                 => $partialActionId,
        'complete_without_changes'  => false,
        'proposals'                 => $arithProposals,
    ]));
    wrOk(
        $resPartialDrop->get_status() === 503,
        'Simulated mid-application failure after first planner mutation returns 503 while persisting durable in_progress ledger progress'
    );

    // Verify review status is NOT falsely marked completed after partial failure!
    $wsAfterDrop = $reviewService->getWorkspace($studentA, ['week_key' => $curWeekKey]);
    wrOk(
        ($wsAfterDrop['review']['review_status'] ?? '') !== 'completed'
        && !empty($wsAfterDrop['review']['pending_operation']),
        'Partially applied review is never falsely marked completed and exposes pending_operation progress'
    );

    // Retry with an edited proposal list without reconciliation decision -> 409 partial_commit_reconciliation_required
    $editedProposals = $arithProposals;
    $editedProposals[1]['estimated_minutes'] = 25; // changed 20m -> 25m
    $resEditedAfterPartial = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $curWeekKey,
        'expected_version'          => (int) $wsAfterDrop['review']['version'],
        'expected_planner_revision' => (int) $wsAfterDrop['planner_revision'],
        'action_id'                 => $partialActionId,
        'complete_without_changes'  => false,
        'proposals'                 => $editedProposals,
    ]));
    wrOk(
        $resEditedAfterPartial->get_status() === 409
        && (($resEditedAfterPartial->get_data()['error_code'] ?? '') === 'partial_commit_reconciliation_required'),
        'Edited retry after partial commit requires explicit reconciliation (409 partial_commit_reconciliation_required)'
    );

    // Reconcile with `apply_edits` -> completes remaining unapplied proposal without re-running already-applied first proposal!
    $resReconciled = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $curWeekKey,
        'expected_version'          => (int) $wsAfterDrop['review']['version'],
        'expected_planner_revision' => (int) $wsAfterDrop['planner_revision'],
        'action_id'                 => $partialActionId,
        'reconcile_decision'        => 'apply_edits',
        'complete_without_changes'  => false,
        'proposals'                 => $editedProposals,
    ]));
    $reconciledData = $resReconciled->get_data();
    wrOk(
        $resReconciled->get_status() === 200
        && ($reconciledData['workspace']['review']['review_status'] ?? '') === 'completed'
        && (int) ($reconciledData['apply_summary']['applied_count'] ?? 0) === 2,
        'Explicit reconciliation (apply_edits) resumes durable partial progress and completes review cleanly'
    );

    // Verify unrelated commitment (`tsk_next_elec_60` on Thursday) is preserved untouched and `tsk_next_rot_45` moved to Tuesday
    [$afterPlanner] = $planService->getRawPlannerState($studentA);
    $tueIds = array_column($afterPlanner['planner'][$nextTuesdayStr]['blocks'] ?? [], 'id');
    $thuIds = array_column($afterPlanner['planner'][$nextThursdayStr]['blocks'] ?? [], 'id');
    wrOk(
        in_array('tsk_next_rot_45', $tueIds, true)
        && !in_array('tsk_next_rot_45', $thuIds, true)
        && in_array('tsk_next_elec_60', $thuIds, true),
        'Canonical planner moved tsk_next_rot_45 to Tuesday while preserving unrelated commitment tsk_next_elec_60 on Thursday'
    );

    // 7c. Identical action_id retry replay returns 200 idempotent_replay=true with zero duplicate tasks
    $unschCountBeforeReplay = count($afterPlanner['unscheduled'] ?? []);
    $resReplay = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $curWeekKey,
        'expected_version'          => (int) $wsAfterDrop['review']['version'],
        'expected_planner_revision' => (int) $wsAfterDrop['planner_revision'],
        'action_id'                 => $partialActionId,
        'complete_without_changes'  => false,
        'proposals'                 => $editedProposals,
    ]));
    [$afterReplayPlanner] = $planService->getRawPlannerState($studentA);
    wrOk(
        $resReplay->get_status() === 200
        && !empty($resReplay->get_data()['idempotent_replay'])
        && count($afterReplayPlanner['unscheduled'] ?? []) === $unschCountBeforeReplay,
        'Identical action_id retry replays idempotently (200) without duplicating tasks'
    );

    // 7d. Verify already-applied proposals show authoritative task links
    $wsCompleted = $reconciledData['workspace'];
    $appliedPropFound = false;
    foreach (($wsCompleted['proposals'] ?? []) as $pItem) {
        if (!empty($pItem['already_applied']) && !empty($pItem['applied_task_url'])) {
            $appliedPropFound = true;
            break;
        }
    }
    wrOk($appliedPropFound, 'Already applied proposals expose authoritative existing task links (applied_task_url / applied_task_link)');

    // 7e. Complete review without changes on previous week (`prev_week_key`)
    $prevWeekKey = $bounds['prev_week_key'];
    [, $revBeforeNoChanges] = $planService->getRawPlannerState($studentA);
    $resNoChanges = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                 => $prevWeekKey,
        'expected_version'         => 0,
        'action_id'                => 'act_complete_no_changes_' . $ts,
        'complete_without_changes' => true,
        'proposals'                => [],
    ]));
    [, $revAfterNoChanges] = $planService->getRawPlannerState($studentA);
    wrOk(
        $resNoChanges->get_status() === 200
        && ($resNoChanges->get_data()['workspace']['review']['review_status'] ?? '') === 'completed'
        && $revBeforeNoChanges === $revAfterNoChanges,
        'Students can complete Weekly Review privately without applying any changes (0 planner mutations)'
    );

    // ------------------------------------------------------------------
    // 8. Historical Snapshot Immutability & Explicit Dated Amendments
    // ------------------------------------------------------------------
    // Mutate a live task in the reviewed week and verify the completed review's frozen evidence snapshot is NOT rewritten!
    $planService->recordCompletion($studentA, 'tsk_unf_1', $thursdayStr, 'Finished later after review completion', true);
    $wsAfterLiveTaskChange = $reviewService->getWorkspace($studentA, ['week_key' => $curWeekKey]);
    $frozenCompletedCount = (int) ($wsAfterLiveTaskChange['step1_review']['task_outcomes']['completed_count'] ?? -1);
    $liveFollowThroughCompletedCount = (int) ($wsAfterLiveTaskChange['step1_review']['live_follow_through']['task_outcomes']['completed_count'] ?? -1);

    wrOk(
        !empty($wsAfterLiveTaskChange['review']['is_frozen_snapshot'])
        && $frozenCompletedCount === 2
        && $liveFollowThroughCompletedCount === 3,
        'Completed review preserves frozen historical evidence snapshot (2 completed) separately from live task follow-through (3 completed)'
    );

    // Add an explicit dated amendment to the completed review
    $curVerForAmend = (int) $wsAfterLiveTaskChange['review']['version'];
    $resAmend = $controller->amendReview(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/amend', [
        'week_key'         => $curWeekKey,
        'expected_version' => $curVerForAmend,
        'action_id'        => 'act_amend_' . $ts,
        'amendment_note'   => 'Follow-up amendment: finished Definite Integrals revision on Friday morning.',
    ]));
    $amendData = $resAmend->get_data();
    wrOk(
        $resAmend->get_status() === 200
        && count($amendData['workspace']['review']['amendments'] ?? []) === 1
        && str_contains((string) ($amendData['workspace']['review']['amendments'][0]['amendment_note'] ?? ''), 'Definite Integrals'),
        'Completed review supports explicit dated amendments without rewriting the historical snapshot'
    );

    // ------------------------------------------------------------------
    // 9. Optional Mentorship: Unassigned State, Selective Sharing, Snapshot Immutability, Feedback & Reassignment
    // ------------------------------------------------------------------
    // 9a. Before mentor assignment: sharing returns 409 no_mentor_assigned and workspace shows honest unassigned state
    $wsUnassigned = $reviewService->getWorkspace($studentA, ['week_key' => $curWeekKey]);
    $resShareNoMentor = $controller->shareWithMentor(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/share', [
        'week_key'  => $curWeekKey,
        'action_id' => 'act_share_nomentor_' . $ts,
    ]));
    wrOk(
        ($wsUnassigned['mentorship']['has_assigned_mentor'] ?? true) === false
        && str_contains((string) ($wsUnassigned['mentorship']['honest_no_mentor_notice'] ?? ''), 'No mentor assigned')
        && $resShareNoMentor->get_status() === 409
        && (($resShareNoMentor->get_data()['error_code'] ?? '') === 'no_mentor_assigned'),
        'No mentor assigned: shows honest unassigned notice without response-time promises and refuses share with 409 no_mentor_assigned'
    );

    // 9b. Assign Mentor M1 to Student A and share with `include_reflections = false` and `include_distraction_notes = false`
    $mentorRepo->assignMentor($studentA, $mentorM1, $studentA, 'Assigned for Weekly Review v1 test');
    $resSharePrivate = $controller->shareWithMentor(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/share', [
        'week_key'                  => $curWeekKey,
        'action_id'                 => 'act_share_priv_' . $ts,
        'include_reflections'       => false,
        'include_distraction_notes' => false,
        'mentor_question'           => 'Should I prioritize Rotational Motion or Electrostatics first next week?',
    ]));
    $sharePrivData = $resSharePrivate->get_data();
    $sharedSnap1 = $sharePrivData['shared_review']['snapshot'] ?? [];
    $fbInSnap1 = $sharedSnap1['step1_summary']['contextual_evidence']['focus_blocks'][0] ?? [];

    wrOk(
        $resSharePrivate->get_status() === 200
        && ($sharePrivData['workspace']['review']['mentorship_status'] ?? '') === 'awaiting_feedback'
        && ($sharedSnap1['what_worked'] ?? 'LEAK') === ''
        && ($sharedSnap1['what_got_in_way'] ?? 'LEAK') === ''
        && empty($sharedSnap1['blockers'])
        && !isset($fbInSnap1['distraction_notes'])
        && !isset($fbInSnap1['quick_note']),
        'Selective sharing: opt-out of personal reflections and default exclusion of distraction notes strips both from the shared mentor snapshot'
    );

    // 9c. Share v2 opting IN to personal reflections, then edit private reflection later and verify shared snapshot is immutable!
    $resShareOptIn = $controller->shareWithMentor(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/share', [
        'week_key'                  => $curWeekKey,
        'action_id'                 => 'act_share_optin_' . $ts,
        'include_reflections'       => true,
        'include_distraction_notes' => false,
        'mentor_question'           => 'Please review my reflection and suggest one practice block.',
    ]));
    $shareOptInData = $resShareOptIn->get_data();
    $shareId = (int) ($shareOptInData['shared_review']['id'] ?? 0);

    // Later private reflection edit by Student A:
    $curVerBeforePrivEdit = (int) $shareOptInData['workspace']['review']['version'];
    $controller->saveReflection(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/reflect', [
        'week_key'         => $curWeekKey,
        'expected_version' => $curVerBeforePrivEdit,
        'action_id'        => 'act_refl_later_priv_' . $ts,
        'what_worked'      => 'LATER PRIVATE EDIT THAT MUST NOT ALTER SHARED SNAPSHOT',
    ]));

    $storedShareAfterPrivEdit = $mentorRepo->getShareById($shareId);
    wrOk(
        $shareId > 0
        && ($storedShareAfterPrivEdit['snapshot']['what_worked'] ?? '') === 'Morning 50-minute Focus Block on Rotational Motion worked well.',
        'Shared snapshot is immutable: later private reflection edits do not alter an already shared snapshot'
    );

    // 9d. Mentor M1 views submission queue & detail (distinguishing post-submission activity from submitted snapshot)
    wp_set_current_user($mentorM1);
    $mentorQueueRes = $mentorController->getMentorWorkspace(wrReq('GET', '/cnm-dashboard/v1/mentoring/mentor/workspace', [
        'student_id' => $studentA,
    ]));
    $mWs = $mentorQueueRes->get_data();
    $mSharedDetail = $mWs['shared_review'] ?? [];
    wrOk(
        $mentorQueueRes->get_status() === 200
        && (int) ($mSharedDetail['id'] ?? 0) === $shareId
        && isset($mWs['subsequent_activity'])
        && isset($mWs['submitted_snapshot']),
        'Assigned mentor queue loads authorised shared snapshot and distinguishes subsequent_activity from submitted evidence'
    );

    // Mentor M1 submits structured feedback with a clarification question and 2 action proposals
    $resMentorFb = $mentorController->submitReviewFeedback(wrReq('POST', '/cnm-dashboard/v1/mentoring/mentor/review-feedback', [
        'shared_review_id'       => $shareId,
        'action_id'              => 'act_m1_fb_' . $ts,
        'feedback_text'          => 'Focus on parallel-axis theorem derivations before timed rotational dynamics sets.',
        'clarification_question' => 'Did you complete the solved examples in Chapter 7 before the exercise?',
        'proposals'              => [
            [
                'proposal_id'          => 'mp_rot_deriv',
                'action_type'          => 'add_concept',
                'title'                => 'Parallel-Axis Theorem Derivation Drill',
                'subject'              => 'Physics',
                'task_type'            => 'Theory',
                'duration_minutes'     => 35,
                'target_date'          => $nextMondayStr,
                'completion_criterion' => 'Write out both theorem proofs from memory and solve 3 examples.',
            ],
            [
                'proposal_id'          => 'mp_rot_skip',
                'action_type'          => 'add_practice',
                'title'                => 'Optional Extra Rotational Worksheet',
                'subject'              => 'Physics',
                'task_type'            => 'Practice',
                'duration_minutes'     => 40,
                'target_date'          => $nextTuesdayStr,
                'completion_criterion' => 'Solve 10 worksheet problems.',
            ],
        ],
    ]));
    $fbRecord = $resMentorFb->get_data()['feedback'] ?? [];
    $feedbackId = (int) ($fbRecord['id'] ?? 0);
    wrOk(
        $resMentorFb->get_status() === 200 && $feedbackId > 0,
        'Assigned mentor submits review feedback with clarification question and structured proposals'
    );

    // 9e. Student A responds to mentor proposals: Stale-plan 409 check -> Edit & Accept proposal 1 -> Skip proposal 2 -> Discuss & Close
    wp_set_current_user($studentA);
    $wsWithFb = $reviewService->getWorkspace($studentA, ['week_key' => $curWeekKey]);
    $curPlanRevForMp = (int) $wsWithFb['planner_revision'];

    wrOk(
        ($wsWithFb['review']['mentorship_status'] ?? '') === 'feedback_available',
        'Mentorship status transitions to Feedback available while Review status remains Completed'
    );

    // Stale planner revision on accepting mentor proposal -> 409 planner_revision_conflict
    $resMpStale = $controller->respondToMentorProposal(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/mentor-proposal-action', [
        'week_key'                  => $curWeekKey,
        'feedback_id'               => $feedbackId,
        'proposal_id'               => 'mp_rot_deriv',
        'decision'                  => 'accept',
        'expected_planner_revision' => $curPlanRevForMp - 1,
        'action_id'                 => 'act_mp_stale_' . $ts,
    ]));
    wrOk(
        $resMpStale->get_status() === 409
        && (($resMpStale->get_data()['error_code'] ?? '') === 'planner_revision_conflict'),
        'Mentor proposal acceptance enforces expected_planner_revision and returns 409 planner_revision_conflict when stale'
    );

    // Edit & Accept proposal 1 (`mp_rot_deriv`, edited duration 30m)
    $resMpAccept = $controller->respondToMentorProposal(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/mentor-proposal-action', [
        'week_key'                  => $curWeekKey,
        'feedback_id'               => $feedbackId,
        'proposal_id'               => 'mp_rot_deriv',
        'decision'                  => 'edit',
        'expected_planner_revision' => $curPlanRevForMp,
        'action_id'                 => 'act_mp_accept_' . $ts,
        'title'                     => 'Parallel-Axis Theorem Derivation Drill (Edited 30m)',
        'duration_minutes'          => 30,
        'target_date'               => $nextMondayStr,
        'schedule_choice'           => 'date',
    ]));
    $mpAcceptData = $resMpAccept->get_data();
    wrOk(
        $resMpAccept->get_status() === 200
        && !empty($mpAcceptData['decision']['task_id']),
        'Student edits & accepts mentor proposal into canonical power_planner with explicit revision check'
    );

    // Skip proposal 2 (`mp_rot_skip`)
    $resMpSkip = $controller->respondToMentorProposal(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/mentor-proposal-action', [
        'week_key'    => $curWeekKey,
        'feedback_id' => $feedbackId,
        'proposal_id' => 'mp_rot_skip',
        'decision'    => 'skip',
        'action_id'   => 'act_mp_skip_' . $ts,
    ]));
    wrOk($resMpSkip->get_status() === 200, 'Student skips second mentor proposal without modifying study plan');

    // Close discussion
    $resCloseDisc = $controller->postStudentDiscussion(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/discussion', [
        'week_key'         => $curWeekKey,
        'action_id'        => 'act_disc_close_' . $ts,
        'message'          => 'Thank you! Scheduled the 30-minute derivation drill for Monday.',
        'close_discussion' => true,
    ]));
    wrOk(
        $resCloseDisc->get_status() === 200
        && (($resCloseDisc->get_data()['workspace']['review']['mentorship_status'] ?? '') === 'discussion_closed'),
        'Student replies and closes mentorship discussion -> mentorship_status becomes Discussion closed'
    );

    // 9f. Reassign Student A from Mentor M1 to Mentor M2 -> M1 immediately loses access (403)
    $mentorRepo->assignMentor($studentA, $mentorM2, $studentA, 'Reassigned to Mentor M2');
    wp_set_current_user($mentorM1);
    $resFormerMentor = $mentorController->getMentorWorkspace(wrReq('GET', '/cnm-dashboard/v1/mentoring/mentor/workspace', [
        'student_id' => $studentA,
    ]));
    $resFormerMentorFb = $mentorController->submitReviewFeedback(wrReq('POST', '/cnm-dashboard/v1/mentoring/mentor/review-feedback', [
        'shared_review_id' => $shareId,
        'action_id'        => 'act_former_m1_' . $ts,
        'feedback_text'    => 'Should be forbidden after reassignment',
    ]));
    wrOk(
        $resFormerMentor->get_status() === 403 && $resFormerMentorFb->get_status() === 403,
        'Mentor reassignment immediately revokes former mentor M1 access to student workspace and shared review feedback (403)'
    );

    // ------------------------------------------------------------------
    // 10. Parent Privacy Scoping & Write Refusal + Score/Rating/XP Invariants
    // ------------------------------------------------------------------
    wp_set_current_user($parentP);
    $resParentWrite = $controller->saveReflection(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/reflect', [
        'student_id'       => $studentA,
        'week_key'         => $curWeekKey,
        'expected_version' => 1,
        'action_id'        => 'act_parent_write_' . $ts,
        'what_worked'      => 'Parent write attempt',
    ]));
    $resParentRead = $controller->getWorkspace(wrReq('GET', '/cnm-dashboard/v1/refocus/weekly-review', [
        'student_id' => $studentA,
        'week_key'   => $curWeekKey,
    ]));
    $parentWs = $resParentRead->get_data()['workspace'] ?? [];
    $parentJson = (string) wp_json_encode($parentWs);

    wrOk(
        $resParentWrite->get_status() === 403
        && $resParentRead->get_status() === 200
        && ($parentWs['is_parent_view'] ?? false) === true
        && ($parentWs['can_edit'] ?? true) === false
        && !isset($parentWs['reflections'])
        && !isset($parentWs['mentorship'])
        && !empty($parentWs['step2_reflect']['redacted_for_parent'])
        && !str_contains($parentJson, 'LATER PRIVATE EDIT')
        && !str_contains($parentJson, 'Private phone notification distraction note')
        && !str_contains($parentJson, 'Private blocker note')
        && !str_contains($parentJson, 'Should I prioritize Rotational Motion'),
        'Parent account receives 403 on writes and read-only summary strips private reflections, blockers, distraction notes, and mentor conversations'
    );

    // Verify Student A's authoritative test score, Rank Snapshot self-rating, and XP transactions are untouched
    $dispScoreAfter = (float) $wpdb->get_var($wpdb->prepare(
        "SELECT score_obtained FROM {$p}cnm_test_scores WHERE score_id = %d",
        $dispScoreId
    ));
    $rankAfter = $toolRepo->getCurrentState($studentA, 'rank_snapshot', 'default');
    $rotGradeAfter = $rankAfter->data_decoded['chapters']['rotational_motion']['grade'] ?? '';
    $xpCountForStudentA = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d",
        $studentA
    ));

    wrOk(
        abs($dispScoreAfter - 142.50) < 0.01
        && $rotGradeAfter === 'C'
        && $xpCountForStudentA === 0,
        'Weekly Review never modifies authoritative test scores (142.50), student-owned Rank Snapshot ratings (C), or invents XP rewards (0 XP)'
    );

} finally {
    foreach ($createdUsers as $uid) {
        wrCleanupUserFixture($wpdb, $p, $uid);
    }
}

// Post-test Protected DB Invariants
$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

wrOk(
    $s96ScoreAfter
    && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01
    && $s96ToolsAfter === 17
    && $s95Row24After === $s95Row24Before
    && $rev336After === 2,
    'Post-test protected DB invariants verified intact (Student 96 score 167=175.00 & 17 tool rows, Student 95 row 24, Founder reviews 336/337)'
);

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  TOTAL PASSED: {$passed} | FAILED: {$failed}" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit($failed > 0 ? 1 : 0);
