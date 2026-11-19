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
    version_compare($dbVer, '8.23.0', '>=') && version_compare(TableInstaller::TARGET_SCHEMA_VERSION, '8.23.0', '>='),
    'AddWeeklyReviewMentorshipV1Migration (>=8.23.0) runs repeat-safely and schema version is at least 8.23.0'
);

$createdUsers = [];
$createdCheckpoints = [];
$createdCourses = [];
$createdLessons = [];
$createdTopics = [];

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
        && (int) ($lRes['independent_denominator'] ?? -1) === 3
        && (int) ($lRes['independent_coverage_count'] ?? -1) === 3
        && (int) ($lRes['independent_coverage_denominator'] ?? -1) === 5
        && str_contains((string) ($lRes['independent_coverage_label'] ?? ''), '3 / 5')
        && !str_contains(strtolower((string) ($lRes['independent_coverage_label'] ?? '')), 'independent accuracy')
        && (int) ($lRes['assisted_attempts_count'] ?? -1) >= 1
        && (int) ($lRes['solution_views_count'] ?? -1) >= 1
        && !isset($wsData['step1_review']['weekly_score'])
        && ($wsData['plan_history']['original_history_available'] ?? true) === false
        && ($wsData['plan_history']['notice'] ?? '') === 'Based on the current saved plan; original commitment history unavailable.',
        'Step 1 Learning results report 3/3 independent correctness (excluding assisted/solution-viewed from denominator) and 3/5 coverage separately, with zero weekly score and explicit current-plan limitation notice'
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
    $prevRes1 = $controller->previewShareWithMentor(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/share-preview', [
        'week_key'                  => $curWeekKey,
        'include_reflections'       => false,
        'include_distraction_notes' => false,
        'mentor_question'           => 'Should I prioritize Rotational Motion or Electrostatics first next week?',
    ]));
    $prevData1 = $prevRes1->get_data()['share_preview'] ?? [];
    $resSharePrivate = $controller->shareWithMentor(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/share', [
        'week_key'                  => $curWeekKey,
        'action_id'                 => 'act_share_priv_' . $ts,
        'expected_version'          => $prevData1['review_version'] ?? 0,
        'expected_mentor_id'        => $prevData1['recipient_mentor_id'] ?? $mentorM1,
        'expected_snapshot_hash'    => $prevData1['snapshot_hash'] ?? '',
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

    // 9c. Share v2 opting IN to personal reflections, then verify completed-review immutability & shared snapshot immutability!
    $prevRes2 = $controller->previewShareWithMentor(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/share-preview', [
        'week_key'                  => $curWeekKey,
        'include_reflections'       => true,
        'include_distraction_notes' => false,
        'mentor_question'           => 'Please review my reflection and suggest one practice block.',
    ]));
    $prevData2 = $prevRes2->get_data()['share_preview'] ?? [];
    $resShareOptIn = $controller->shareWithMentor(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/share', [
        'week_key'                  => $curWeekKey,
        'action_id'                 => 'act_share_optin_' . $ts,
        'expected_version'          => $prevData2['review_version'] ?? 0,
        'expected_mentor_id'        => $prevData2['recipient_mentor_id'] ?? $mentorM1,
        'expected_snapshot_hash'    => $prevData2['snapshot_hash'] ?? '',
        'include_reflections'       => true,
        'include_distraction_notes' => false,
        'mentor_question'           => 'Please review my reflection and suggest one practice block.',
    ]));
    $shareOptInData = $resShareOptIn->get_data();
    $shareId = (int) ($shareOptInData['shared_review']['id'] ?? 0);

    // Direct reflection edit attempt on completed review is rejected with 409 completed_review_immutable,
    // and dated amendment records post-completion notes without altering the already shared snapshot:
    $curVerBeforePrivEdit = (int) $shareOptInData['workspace']['review']['version'];
    $resDirectMutateCompleted = $controller->saveReflection(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/reflect', [
        'week_key'         => $curWeekKey,
        'expected_version' => $curVerBeforePrivEdit,
        'action_id'        => 'act_refl_later_priv_' . $ts,
        'what_worked'      => 'LATER PRIVATE EDIT THAT MUST NOT ALTER COMPLETED OR SHARED SNAPSHOT',
    ]));
    $resLaterAmend = $controller->amendReview(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/amend', [
        'week_key'         => $curWeekKey,
        'expected_version' => $curVerBeforePrivEdit,
        'action_id'        => 'act_amend_after_share_' . $ts,
        'amendment_note'   => 'Post-share amendment that must not alter already shared snapshot.',
    ]));

    $storedShareAfterPrivEdit = $mentorRepo->getShareById($shareId);
    wrOk(
        $shareId > 0
        && $resDirectMutateCompleted->get_status() === 409
        && (($resDirectMutateCompleted->get_data()['error_code'] ?? '') === 'completed_review_immutable')
        && $resLaterAmend->get_status() === 200
        && ($storedShareAfterPrivEdit['snapshot']['what_worked'] ?? '') === 'Morning 50-minute Focus Block on Rotational Motion worked well.'
        && count($storedShareAfterPrivEdit['snapshot']['amendments'] ?? []) === 1,
        'Completed review rejects direct reflection overwrite (409 completed_review_immutable) and later amendments do not alter an already shared snapshot'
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

    // ------------------------------------------------------------------
    // 11. Focused Correctness Repairs Verification (Findings 1–5)
    // ------------------------------------------------------------------
    echo PHP_EOL . "--- Section 11: Focused Correctness Repairs (Findings 1 to 5) ---" . PHP_EOL;

    // Create a clean disposable student for isolated Finding 1–5 scenarios
    $studentF = (int) wp_insert_user([
        'user_login'   => 'wr_stud_f_' . $ts,
        'user_pass'    => 'Pass123!@#',
        'user_email'   => "wr_stud_f_{$ts}@example.test",
        'display_name' => 'Focused Repair Student',
        'role'         => 'student',
    ]);
    $createdUsers[] = $studentF;
    update_user_meta($studentF, 'cnm_is_test_fixture', 1);
    update_user_meta($studentF, 'cnm_timezone', 'Asia/Kolkata');
    $entRepo->grantEntitlement($studentF, 'refocus', ['source' => 'wr_v1_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentF, 'reinforce', ['source' => 'wr_v1_test', 'is_unlimited' => true]);
    update_user_meta($studentF, 'cnm_student_entitlements', ['REFOCUS', 'REINFORCE']);

    wp_set_current_user($studentF);
    $fBounds = $reviewService->resolveWeekBounds($studentF);
    $fWeek1 = $fBounds['week_key'];
    $fWeek2 = $fBounds['prev_week_key'];
    $fWeek2Bounds = $reviewService->resolveWeekBounds($studentF, $fWeek2);
    $fWeek3 = $fWeek2Bounds['prev_week_key'];
    $fWeek3Bounds = $reviewService->resolveWeekBounds($studentF, $fWeek3);
    $fWeek4 = $fWeek3Bounds['prev_week_key'];
    $fWeek4Bounds = $reviewService->resolveWeekBounds($studentF, $fWeek4);

    // ------------------------------------------------------------------
    // Finding 1A: Mixed independent (1 correct, 1 incorrect), assisted (1), solution-viewed (1), unanswered (1)
    //             AND zero independent answers in another week
    // ------------------------------------------------------------------
    $w1Mon = $fBounds['monday_date'];
    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'      => 'att_f1_mixed_' . $ts,
        'action_id'         => 'act_f1_mixed_' . $ts,
        'checkpoint_id'     => 9911,
        'lesson_id'         => 201,
        'student_id'        => $studentF,
        'attempt_number'    => 1,
        'status'            => 'completed',
        'total_questions'   => 5,
        'correct_count'     => 2,
        'incorrect_count'   => 2,
        'unattempted_count' => 1,
        'score_percentage'  => 40.00,
        'score_obtained'    => 2.00,
        'detailed_results'  => wp_json_encode([
            ['question_id' => 701, 'is_correct' => true,  'is_unattempted' => false], // independent correct
            ['question_id' => 702, 'is_correct' => false, 'is_unattempted' => false], // independent incorrect
            ['question_id' => 703, 'is_correct' => true,  'is_unattempted' => false], // assisted
            ['question_id' => 704, 'is_correct' => false, 'is_unattempted' => false], // solution_viewed
            ['question_id' => 705, 'is_correct' => false, 'is_unattempted' => true, 'status' => 'unattempted'], // unanswered
        ]),
        'created_at'        => $w1Mon . ' 00:05:00',
        'updated_at'        => $w1Mon . ' 00:20:00',
        'submitted_at'      => $w1Mon . ' 00:20:00',
    ]);
    $wpdb->insert($p . 'cnm_practice_events', [
        'student_id'       => $studentF,
        'lesson_id'        => 201,
        'checkpoint_id'    => 9911,
        'attempt_number'   => 1,
        'question_id'      => 703,
        'event_type'       => 'hint_viewed',
        'bypassed_attempt' => 0,
        'action_id'        => 'ev_f1_hint_' . $ts,
        'created_at'       => $w1Mon . ' 00:08:00',
    ]);
    $wpdb->insert($p . 'cnm_practice_events', [
        'student_id'       => $studentF,
        'lesson_id'        => 201,
        'checkpoint_id'    => 9911,
        'attempt_number'   => 1,
        'question_id'      => 704,
        'event_type'       => 'solution_viewed',
        'bypassed_attempt' => 1,
        'action_id'        => 'ev_f1_sol_' . $ts,
        'created_at'       => $w1Mon . ' 00:10:00',
    ]);

    $wsF1Mixed = $reviewService->getWorkspace($studentF, ['week_key' => $fWeek1]);
    $lrMixed = $wsF1Mixed['step1_review']['learning_results'] ?? [];
    wrOk(
        (int) ($lrMixed['independent_correct_count'] ?? -1) === 1
        && (int) ($lrMixed['independent_incorrect_count'] ?? -1) === 1
        && (int) ($lrMixed['independent_denominator'] ?? -1) === 2
        && (int) ($lrMixed['assisted_questions_count'] ?? -1) === 1
        && (int) ($lrMixed['solution_viewed_questions_count'] ?? -1) === 1
        && (int) ($lrMixed['unanswered_questions_count'] ?? -1) === 1
        && (int) ($lrMixed['independent_coverage_count'] ?? -1) === 1
        && (int) ($lrMixed['independent_coverage_denominator'] ?? -1) === 5
        && ($lrMixed['independent_label'] ?? '') === '1 / 2 independent answers',
        'Finding 1: Mixed results include ONLY independently answered questions in independent_denominator (1/2), excluding assisted (1), solution-viewed (1), and unanswered (1), and expose coverage (1/5) separately'
    );

    // Seed a checkpoint attempt in $fWeek2 with ZERO independent answers (1 assisted, 1 solution-viewed, 1 unanswered)
    $w2Tue = (new DateTimeImmutable($fWeek2Bounds['monday_date']))->modify('+1 day')->format('Y-m-d');
    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'      => 'att_f1_noind_' . $ts,
        'action_id'         => 'act_f1_noind_' . $ts,
        'checkpoint_id'     => 9912,
        'lesson_id'         => 202,
        'student_id'        => $studentF,
        'attempt_number'    => 1,
        'status'            => 'completed',
        'total_questions'   => 3,
        'correct_count'     => 1,
        'incorrect_count'   => 1,
        'unattempted_count' => 1,
        'score_percentage'  => 33.33,
        'score_obtained'    => 1.00,
        'detailed_results'  => wp_json_encode([
            ['question_id' => 801, 'is_correct' => true,  'is_unattempted' => false], // assisted
            ['question_id' => 802, 'is_correct' => false, 'is_unattempted' => false], // solution_viewed
            ['question_id' => 803, 'is_correct' => false, 'is_unattempted' => true, 'status' => 'skipped'], // unanswered
        ]),
        'created_at'        => $w2Tue . ' 11:00:00',
        'updated_at'        => $w2Tue . ' 11:20:00',
        'submitted_at'      => $w2Tue . ' 11:20:00',
    ]);
    $wpdb->insert($p . 'cnm_practice_events', [
        'student_id'       => $studentF,
        'lesson_id'        => 202,
        'checkpoint_id'    => 9912,
        'attempt_number'   => 1,
        'question_id'      => 801,
        'event_type'       => 'hint_viewed',
        'bypassed_attempt' => 0,
        'action_id'        => 'ev_f1_noind_h_' . $ts,
        'created_at'       => $w2Tue . ' 11:05:00',
    ]);
    $wpdb->insert($p . 'cnm_practice_events', [
        'student_id'       => $studentF,
        'lesson_id'        => 202,
        'checkpoint_id'    => 9912,
        'attempt_number'   => 1,
        'question_id'      => 802,
        'event_type'       => 'solution_viewed',
        'bypassed_attempt' => 1,
        'action_id'        => 'ev_f1_noind_s_' . $ts,
        'created_at'       => $w2Tue . ' 11:10:00',
    ]);

    $wsF1NoInd = $reviewService->getWorkspace($studentF, ['week_key' => $fWeek2]);
    $lrNoInd = $wsF1NoInd['step1_review']['learning_results'] ?? [];
    wrOk(
        (int) ($lrNoInd['independent_correct_count'] ?? -1) === 0
        && (int) ($lrNoInd['independent_denominator'] ?? -1) === 0
        && ($lrNoInd['independent_label'] ?? '') === '0 / 0 independent answers'
        && (int) ($lrNoInd['independent_coverage_count'] ?? -1) === 0
        && (int) ($lrNoInd['independent_coverage_denominator'] ?? -1) === 3,
        'Finding 1: Zero independent answers reports 0 / 0 independent answers (never 0 / 3) while coverage reports 0 / 3'
    );

    // ------------------------------------------------------------------
    // Finding 1B: Recommendation provenance — Chemistry & Mathematics evidence,
    //             publication & entitlement checks, no first-published-lesson fallback,
    //             missing mappings -> student-defined action, and editable effort estimates
    // ------------------------------------------------------------------
    // Seed 3 courses & lessons:
    // 1. Entitled & published Chemistry course + lesson ("Chemical Equilibrium Le Chatelier Lesson")
    // 2. Entitled & published Mathematics course + lesson ("Definite Integrals King Property Lesson")
    // 3. Unentitled published course + lesson ("Unentitled Quantum Chemistry Lesson", product_code='unentitled_prod_xyz')
    // 4. Draft (unpublished) course + lesson ("Draft Unpublished Lesson")
    $wpdb->insert($p . 'cnm_courses', [
        'title'        => 'Chemistry Mastery: Chemical Equilibrium',
        'slug'         => 'wr-chem-eq-' . $ts,
        'description'  => 'Chemistry course',
        'product_code' => 'reinforce',
        'status'       => 'published',
        'created_by'   => $studentF,
        'created_at'   => current_time('mysql'),
        'updated_at'   => current_time('mysql'),
    ]);
    $chemCourseId = (int) $wpdb->insert_id;
    $createdCourses[] = $chemCourseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'        => $chemCourseId,
        'title'            => 'Chemical Equilibrium Le Chatelier Principle',
        'slug'             => 'wr-chem-lesson-' . $ts,
        'status'           => 'published',
        'sort_order'       => 1,
        'duration_seconds' => 1500,
        'created_at'       => current_time('mysql'),
        'updated_at'       => current_time('mysql'),
    ]);
    $chemLessonId = (int) $wpdb->insert_id;
    $createdLessons[] = $chemLessonId;

    $wpdb->insert($p . 'cnm_courses', [
        'title'        => 'Mathematics Mastery: Definite Integrals & Calculus',
        'slug'         => 'wr-math-int-' . $ts,
        'description'  => 'Mathematics course',
        'product_code' => 'reinforce',
        'status'       => 'published',
        'created_by'   => $studentF,
        'created_at'   => current_time('mysql'),
        'updated_at'   => current_time('mysql'),
    ]);
    $mathCourseId = (int) $wpdb->insert_id;
    $createdCourses[] = $mathCourseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'        => $mathCourseId,
        'title'            => 'Definite Integrals King Property & Reduction',
        'slug'             => 'wr-math-lesson-' . $ts,
        'status'           => 'published',
        'sort_order'       => 1,
        'duration_seconds' => 1800,
        'created_at'       => current_time('mysql'),
        'updated_at'       => current_time('mysql'),
    ]);
    $mathLessonId = (int) $wpdb->insert_id;
    $createdLessons[] = $mathLessonId;

    $wpdb->insert($p . 'cnm_courses', [
        'title'        => 'Unentitled Course: Chemical Kinetics',
        'slug'         => 'wr-unent-course-' . $ts,
        'description'  => 'Unentitled course',
        'product_code' => 'elite_unentitled_' . $ts,
        'status'       => 'published',
        'created_by'   => $studentF,
        'created_at'   => current_time('mysql'),
        'updated_at'   => current_time('mysql'),
    ]);
    $unentCourseId = (int) $wpdb->insert_id;
    $createdCourses[] = $unentCourseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'        => $unentCourseId,
        'title'            => 'Unentitled Chemical Kinetics Lesson',
        'slug'             => 'wr-unent-lesson-' . $ts,
        'status'           => 'published',
        'sort_order'       => 1,
        'duration_seconds' => 1200,
        'created_at'       => current_time('mysql'),
        'updated_at'       => current_time('mysql'),
    ]);
    $unentLessonId = (int) $wpdb->insert_id;
    $createdLessons[] = $unentLessonId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'        => $chemCourseId,
        'title'            => 'Unpublished Draft Chemistry Lesson',
        'slug'             => 'wr-draft-lesson-' . $ts,
        'status'           => 'draft',
        'sort_order'       => 2,
        'duration_seconds' => 1200,
        'created_at'       => current_time('mysql'),
        'updated_at'       => current_time('mysql'),
    ]);
    $draftLessonId = (int) $wpdb->insert_id;
    $createdLessons[] = $draftLessonId;

    // Seed Chemistry checkpoint attempt on $chemLessonId and Mathematics blocked task + Mock Autopsy item in $fWeek3
    $w3Wed = (new DateTimeImmutable($fWeek3Bounds['monday_date']))->modify('+2 days')->format('Y-m-d');
    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'      => 'att_f1_chem_' . $ts,
        'action_id'         => 'act_f1_chem_' . $ts,
        'checkpoint_id'     => 9913,
        'lesson_id'         => $chemLessonId,
        'student_id'        => $studentF,
        'attempt_number'    => 1,
        'status'            => 'completed',
        'total_questions'   => 2,
        'correct_count'     => 0,
        'incorrect_count'   => 2,
        'unattempted_count' => 0,
        'score_percentage'  => 0.00,
        'score_obtained'    => 0.00,
        'detailed_results'  => wp_json_encode([
            ['question_id' => 901, 'is_correct' => false, 'is_unattempted' => false],
            ['question_id' => 902, 'is_correct' => false, 'is_unattempted' => false],
        ]),
        'created_at'        => $w3Wed . ' 10:00:00',
        'updated_at'        => $w3Wed . ' 10:20:00',
        'submitted_at'      => $w3Wed . ' 10:20:00',
    ]);
    $chemAttId = (int) $wpdb->insert_id;

    // Also seed an attempt on the UNENTITLED lesson ($unentLessonId) and DRAFT lesson ($draftLessonId) to ensure they are rejected
    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'      => 'att_f1_unent_' . $ts,
        'action_id'         => 'act_f1_unent_' . $ts,
        'checkpoint_id'     => 9914,
        'lesson_id'         => $unentLessonId,
        'student_id'        => $studentF,
        'attempt_number'    => 1,
        'status'            => 'completed',
        'total_questions'   => 1,
        'correct_count'     => 0,
        'incorrect_count'   => 1,
        'unattempted_count' => 0,
        'score_percentage'  => 0.00,
        'score_obtained'    => 0.00,
        'detailed_results'  => wp_json_encode([
            ['question_id' => 903, 'is_correct' => false, 'is_unattempted' => false],
        ]),
        'created_at'        => $w3Wed . ' 11:00:00',
        'updated_at'        => $w3Wed . ' 11:10:00',
        'submitted_at'      => $w3Wed . ' 11:10:00',
    ]);

    // Seed Mathematics Mock Autopsy correction item & Mathematics Rank Snapshot priority chapter
    $mathAutopsyUid = 'ma_f1_math_' . $ts;
    $wpdb->insert($p . 'cnm_mock_autopsies', [
        'autopsy_uid'           => $mathAutopsyUid,
        'student_id'            => $studentF,
        'source_type'           => 'checkpoint_attempt',
        'checkpoint_attempt_id' => $chemAttId,
        'status'                => 'completed',
        'notes'                 => 'Mathematics definite integrals properties error.',
        'version'               => 1,
        'reviewed_at'           => $w3Wed . ' 15:00:00',
        'created_at'            => $w3Wed . ' 14:30:00',
        'updated_at'            => $w3Wed . ' 15:00:00',
        'is_test_fixture'       => 1,
    ]);
    $wpdb->insert($p . 'cnm_mock_autopsy_items', [
        'entry_uid'             => 'mai_f1_math_' . $ts,
        'autopsy_uid'           => $mathAutopsyUid,
        'student_id'            => $studentF,
        'checkpoint_attempt_id' => $chemAttId,
        'question_id'           => 901,
        'subject'               => 'Mathematics',
        'chapter_link'          => 'Definite Integrals',
        'primary_cause'         => 'Formula application error',
        'corrective_action'     => 'Practice Definite Integrals King Property.',
        'action_task_published' => 0,
        'created_at'            => $w3Wed . ' 15:00:00',
        'updated_at'            => $w3Wed . ' 15:00:00',
        'is_test_fixture'       => 1,
    ]);

    $wsF1ChemMath = $reviewService->getWorkspace($studentF, ['week_key' => $fWeek3]);
    $f1Props = $wsF1ChemMath['proposals'] ?? [];
    $foundChemProposal = false;
    $foundMathProposal = false;
    $leakedUnentitledOrDraft = false;
    $allFixedHaveEditableEstimateLabel = true;
    foreach ($f1Props as $fp) {
        if ((int) ($fp['lesson_id'] ?? 0) === $unentLessonId || (int) ($fp['lesson_id'] ?? 0) === $draftLessonId) {
            $leakedUnentitledOrDraft = true;
        }
        if (($fp['subject'] ?? '') === 'Chemistry' && (int) ($fp['lesson_id'] ?? 0) === $chemLessonId) {
            $foundChemProposal = true;
        }
        if (($fp['subject'] ?? '') === 'Mathematics') {
            $foundMathProposal = true;
        }
        if (in_array((string) ($fp['proposal_type'] ?? ''), ['add_concept', 'add_practice', 'schedule_correction'], true)) {
            if (empty($fp['effort_is_editable_estimate']) || ($fp['effort_estimate_label'] ?? '') !== 'Editable estimate') {
                $allFixedHaveEditableEstimateLabel = false;
            }
        }
    }
    wrOk(
        $foundChemProposal
        && $foundMathProposal
        && !$leakedUnentitledOrDraft
        && $allFixedHaveEditableEstimateLabel,
        'Finding 1: Recommendations derive Chemistry & Mathematics subjects from real entitled published source records, exclude unentitled/draft lessons, never hardcode Physics, and label fixed effort defaults as "Editable estimate"'
    );

    // Test missing lesson mapping in $fWeek4: mark prior mock autopsy item published and seed Rank Snapshot topic with no matching lesson in DB
    $wpdb->update($p . 'cnm_mock_autopsy_items', ['action_task_published' => 1], ['entry_uid' => 'mai_f1_math_' . $ts]);
    $toolRepo->saveState($studentF, 'rank_snapshot', 'default', [
        'chapters' => [
            'surface_chemistry_colloids' => [
                'title'      => 'Surface Chemistry & Colloids',
                'subject'    => 'Chemistry',
                'grade'      => 'C',
                'updated_at' => $fWeek4Bounds['monday_date'] . ' 10:00:00',
            ],
        ],
    ]);
    $wsF1MissingMap = $reviewService->getWorkspace($studentF, ['week_key' => $fWeek4]);
    $missingMapProps = $wsF1MissingMap['proposals'] ?? [];
    $selectedFirstPublishedFallback = false;
    $offeredStudentDefinedForUnmapped = false;
    foreach ($missingMapProps as $mp) {
        if (!empty($mp['lesson_id'])) {
            // Since no lesson matches "Surface Chemistry & Colloids", lesson_id MUST be null!
            $selectedFirstPublishedFallback = true;
        }
        if (($mp['subject'] ?? '') === 'Chemistry'
            && !empty($mp['is_custom'])
            && ($mp['provenance_label'] ?? '') === 'Student-defined action'
        ) {
            $offeredStudentDefinedForUnmapped = true;
        }
    }
    wrOk(
        !$selectedFirstPublishedFallback && $offeredStudentDefinedForUnmapped,
        'Finding 1: When no justified lesson mapping exists, helper never selects the first published lesson as a personalised recommendation and instead offers an explicitly student-defined action'
    );

    // ------------------------------------------------------------------
    // Finding 2: Partial-Application Recovery (all reconciliation paths,
    //            in-place task update preserving task_id, external planner edit,
    //            and reload recovery before final completion save)
    // ------------------------------------------------------------------
    $f2Props = [
        [
            'proposal_id'       => 'prop_f2_task1',
            'proposal_type'     => 'custom_action',
            'is_custom'         => true,
            'title'             => 'F2 Original Task 1 (Chemistry)',
            'subject'           => 'Chemistry',
            'estimated_minutes' => 30,
            'is_untimed'        => false,
            'schedule_choice'   => 'date',
            'scheduled_date'    => $fBounds['next_monday_date'],
            'selected'          => true,
        ],
        [
            'proposal_id'       => 'prop_f2_task2',
            'proposal_type'     => 'custom_action',
            'is_custom'         => true,
            'title'             => 'F2 Original Task 2 (Mathematics)',
            'subject'           => 'Mathematics',
            'estimated_minutes' => 40,
            'is_untimed'        => false,
            'schedule_choice'   => 'date',
            'scheduled_date'    => $fBounds['next_monday_date'],
            'selected'          => true,
        ],
    ];

    // 2A: Failure after proposal 1 of 2 -> Edited proposal 1 after it already committed -> `apply_edits` updates task 1 in place preserving task_id!
    [, $f2InitPlanRev] = $planService->getRawPlannerState($studentF);
    $f2Action1 = 'act_f2_edit_rec_' . $ts;
    $reviewService->setSimulatedFailure('after_first_planner_mutation', 'Drop after proposal 1 of 2.');
    $resF2Drop1 = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $fWeek1,
        'expected_version'          => 0,
        'expected_planner_revision' => $f2InitPlanRev,
        'action_id'                 => $f2Action1,
        'complete_without_changes'  => false,
        'proposals'                 => $f2Props,
    ]));

    $wsAfterF2Drop1 = $reviewService->getWorkspace($studentF, ['week_key' => $fWeek1]);
    $committedTask1Id = (string) ($wsAfterF2Drop1['review']['pending_operation']['progress']['applied_by_proposal']['prop_f2_task1']['task_id'] ?? '');

    // Simulate external planner edit before recovery -> verify 409 planner_revision_conflict is enforced during recovery!
    $planService->createTask($studentF, [
        'action_id' => 'ext_plan_edit_' . $ts,
        'title'     => 'External Planner Task Added Before Recovery',
        'subject'   => 'Physics',
        'task_type' => 'Revision',
        'date'      => $fBounds['next_monday_date'],
        'duration'  => 15,
    ]);
    $resF2ExtConflict = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $fWeek1,
        'expected_version'          => (int) $wsAfterF2Drop1['review']['version'],
        'expected_planner_revision' => (int) $wsAfterF2Drop1['planner_revision'], // stale due to external edit!
        'action_id'                 => $f2Action1,
        'complete_without_changes'  => false,
        'proposals'                 => $f2Props,
    ]));
    $extConflictData = $resF2ExtConflict->get_data();
    wrOk(
        $resF2Drop1->get_status() === 503
        && $committedTask1Id !== ''
        && $resF2ExtConflict->get_status() === 409
        && ($extConflictData['error_code'] ?? '') === 'planner_revision_conflict'
        && !empty($extConflictData['external_planner_edit']),
        'Finding 2: Recovery detects external planner edits (409 planner_revision_conflict with refreshed comparison) while retaining committed proposal 1 task ID'
    );

    // Edit ALREADY-COMMITTED Proposal 1 (title -> "F2 Edited Task 1 (45m)", duration -> 45m) and reconcile with `apply_edits`
    $f2EditedProps = $f2Props;
    $f2EditedProps[0]['title'] = 'F2 Edited Task 1 (Chemistry 45m)';
    $f2EditedProps[0]['estimated_minutes'] = 45;
    $reconcileEditActionId = 'act_f2_reconcile_op_' . $ts;

    $resF2ApplyEdits = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $fWeek1,
        'expected_version'          => (int) $wsAfterF2Drop1['review']['version'],
        'expected_planner_revision' => (int) $extConflictData['current_planner_revision'],
        'action_id'                 => $reconcileEditActionId,
        'reconcile_decision'        => 'apply_edits',
        'complete_without_changes'  => false,
        'proposals'                 => $f2EditedProps,
    ]));
    $f2ApplyEditsData = $resF2ApplyEdits->get_data();
    [$f2PlannerAfterEdits] = $planService->getRawPlannerState($studentF);
    $f2MonBlocks = $f2PlannerAfterEdits['planner'][$fBounds['next_monday_date']]['blocks'] ?? [];
    $updatedTask1Block = null;
    $f2Task1MatchCount = 0;
    foreach ($f2MonBlocks as $blk) {
        if (($blk['id'] ?? '') === $committedTask1Id) {
            $updatedTask1Block = $blk;
        }
        if (($blk['weekly_review_proposal_id'] ?? '') === 'prop_f2_task1') {
            $f2Task1MatchCount++;
        }
    }
    $f2RowAfterEdits = $wpdb->get_row($wpdb->prepare(
        "SELECT action_ledger_json FROM {$p}cnm_weekly_reviews WHERE student_id = %d AND week_key = %s",
        $studentF,
        $fWeek1
    ), ARRAY_A);
    $f2Ledger = json_decode((string) ($f2RowAfterEdits['action_ledger_json'] ?? '{}'), true) ?: [];

    wrOk(
        $resF2ApplyEdits->get_status() === 200
        && $f2Task1MatchCount === 1
        && $updatedTask1Block !== null
        && ($updatedTask1Block['title'] ?? '') === 'F2 Edited Task 1 (Chemistry 45m)'
        && (int) ($updatedTask1Block['duration'] ?? 0) === 45
        && in_array($committedTask1Id, $f2ApplyEditsData['apply_summary']['reconciled_updated_task_ids'] ?? [], true)
        && isset($f2Ledger[$f2Action1])
        && ($f2Ledger[$f2Action1]['state'] ?? '') === 'reconciled'
        && ($f2Ledger[$f2Action1]['drafts'][0]['title'] ?? '') === 'F2 Original Task 1 (Chemistry)'
        && isset($f2Ledger[$reconcileEditActionId])
        && ($f2Ledger[$reconcileEditActionId]['op'] ?? '') === 'apply_adjustments_reconcile',
        'Finding 2: "Apply edited details" updates already-applied Proposal 1 in place (preserving task_id without duplication), finishes Proposal 2, preserves original request identity in ledger, and records a separate reconciliation operation'
    );

    // 2B: Test `keep_committed` (finish remaining original operations without saving unapplied edits) on $fWeek2
    $f2KeepProps = [
        [
            'proposal_id'       => 'prop_f2_keep1',
            'proposal_type'     => 'custom_action',
            'is_custom'         => true,
            'title'             => 'Keep1 Original Title (25m)',
            'subject'           => 'Chemistry',
            'estimated_minutes' => 25,
            'is_untimed'        => false,
            'schedule_choice'   => 'date',
            'scheduled_date'    => $fWeek2Bounds['next_monday_date'],
            'selected'          => true,
        ],
        [
            'proposal_id'       => 'prop_f2_keep2',
            'proposal_type'     => 'custom_action',
            'is_custom'         => true,
            'title'             => 'Keep2 Original Title (35m)',
            'subject'           => 'Mathematics',
            'estimated_minutes' => 35,
            'is_untimed'        => false,
            'schedule_choice'   => 'date',
            'scheduled_date'    => $fWeek2Bounds['next_monday_date'],
            'selected'          => true,
        ],
    ];
    [, $f2KeepPlanRev] = $planService->getRawPlannerState($studentF);
    $keepActionId = 'act_f2_keep_' . $ts;
    $reviewService->setSimulatedFailure('after_first_planner_mutation', 'Drop after keep1.');
    $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $fWeek2,
        'expected_version'          => 0,
        'expected_planner_revision' => $f2KeepPlanRev,
        'action_id'                 => $keepActionId,
        'complete_without_changes'  => false,
        'proposals'                 => $f2KeepProps,
    ]));
    $wsAfterKeepDrop = $reviewService->getWorkspace($studentF, ['week_key' => $fWeek2]);

    // Send edited proposals with `reconcile_decision = 'keep_committed'` ( passing original initial planner revision to verify self-caused revision is accounted for!)
    $unappliedEditedKeepProps = $f2KeepProps;
    $unappliedEditedKeepProps[0]['title'] = 'UNAPPLIED EDIT THAT MUST NOT BE SAVED';
    $unappliedEditedKeepProps[1]['title'] = 'UNAPPLIED EDIT 2 THAT MUST NOT BE SAVED';
    $resKeepFinish = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $fWeek2,
        'expected_version'          => (int) $wsAfterKeepDrop['review']['version'],
        'expected_planner_revision' => $f2KeepPlanRev, // initial revision before self-caused mutation!
        'action_id'                 => $keepActionId,
        'reconcile_decision'        => 'keep_committed',
        'complete_without_changes'  => false,
        'proposals'                 => $unappliedEditedKeepProps,
    ]));
    $keepFinishData = $resKeepFinish->get_data();
    $keepSavedRow = $wpdb->get_row($wpdb->prepare(
        "SELECT proposals_draft_json, applied_adjustments_json FROM {$p}cnm_weekly_reviews WHERE student_id = %d AND week_key = %s",
        $studentF,
        $fWeek2
    ), ARRAY_A);
    wrOk(
        $resKeepFinish->get_status() === 200
        && (int) ($keepFinishData['apply_summary']['applied_count'] ?? 0) === 2
        && ($keepFinishData['apply_summary']['remaining_operations_status'] ?? '') === 'finished_original'
        && !str_contains((string) ($keepSavedRow['proposals_draft_json'] ?? ''), 'UNAPPLIED EDIT')
        && !str_contains((string) ($keepSavedRow['applied_adjustments_json'] ?? ''), 'UNAPPLIED EDIT'),
        'Finding 2: "Keep committed details" accounts for self-caused planner revision, finishes remaining original Proposal 2, and never saves claims of unapplied edits'
    );

    // 2C: Test `keep_committed_cancel_remaining` on $fWeek3 AND failure before final completion save on $fWeek4
    $f2CancelProps = [
        [
            'proposal_id'       => 'prop_f2_canc1',
            'proposal_type'     => 'custom_action',
            'is_custom'         => true,
            'title'             => 'Canc1 Committed Task',
            'subject'           => 'Chemistry',
            'estimated_minutes' => 20,
            'is_untimed'        => false,
            'schedule_choice'   => 'date',
            'scheduled_date'    => $fWeek3Bounds['next_monday_date'],
            'selected'          => true,
        ],
        [
            'proposal_id'       => 'prop_f2_canc2',
            'proposal_type'     => 'custom_action',
            'is_custom'         => true,
            'title'             => 'Canc2 Remaining Task To Cancel',
            'subject'           => 'Mathematics',
            'estimated_minutes' => 25,
            'is_untimed'        => false,
            'schedule_choice'   => 'date',
            'scheduled_date'    => $fWeek3Bounds['next_monday_date'],
            'selected'          => true,
        ],
    ];
    [, $f2CancPlanRev] = $planService->getRawPlannerState($studentF);
    $cancActionId = 'act_f2_canc_' . $ts;
    $reviewService->setSimulatedFailure('after_first_planner_mutation', 'Drop after canc1.');
    $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $fWeek3,
        'expected_version'          => 0,
        'expected_planner_revision' => $f2CancPlanRev,
        'action_id'                 => $cancActionId,
        'complete_without_changes'  => false,
        'proposals'                 => $f2CancelProps,
    ]));
    $wsAfterCancDrop = $reviewService->getWorkspace($studentF, ['week_key' => $fWeek3]);
    $resKeepCancel = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $fWeek3,
        'expected_version'          => (int) $wsAfterCancDrop['review']['version'],
        'expected_planner_revision' => (int) $wsAfterCancDrop['planner_revision'],
        'action_id'                 => $cancActionId,
        'reconcile_decision'        => 'keep_committed_cancel_remaining',
        'complete_without_changes'  => false,
        'proposals'                 => $f2CancelProps,
    ]));
    $keepCancelData = $resKeepCancel->get_data();
    wrOk(
        $resKeepCancel->get_status() === 200
        && (int) ($keepCancelData['apply_summary']['applied_count'] ?? 0) === 1
        && ($keepCancelData['apply_summary']['remaining_operations_status'] ?? '') === 'cancelled_remaining',
        'Finding 2: "Keep committed details & cancel remaining" preserves committed Proposal 1, explicitly cancels Proposal 2, and reports applied_count = 1 (never claiming full application)'
    );

    // 2D: Failure before final completion save (`before_final_review_save`) followed by reload (`getWorkspace`) and retry
    $f2FinalSaveProps = [
        [
            'proposal_id'       => 'prop_f2_fin1',
            'proposal_type'     => 'custom_action',
            'is_custom'         => true,
            'title'             => 'FinalSave Recovery Task',
            'subject'           => 'Chemistry',
            'estimated_minutes' => 25,
            'is_untimed'        => false,
            'schedule_choice'   => 'date',
            'scheduled_date'    => $fWeek4Bounds['next_monday_date'],
            'selected'          => true,
        ],
    ];
    [, $f2FinPlanRev] = $planService->getRawPlannerState($studentF);
    $finSaveActionId = 'act_f2_finsave_' . $ts;
    $reviewService->setSimulatedFailure('before_final_review_save', 'Drop right before final completion save.');
    $resFinDrop = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $fWeek4,
        'expected_version'          => 0,
        'expected_planner_revision' => $f2FinPlanRev,
        'action_id'                 => $finSaveActionId,
        'complete_without_changes'  => false,
        'proposals'                 => $f2FinalSaveProps,
    ]));
    $wsReloadedAfterFinDrop = $reviewService->getWorkspace($studentF, ['week_key' => $fWeek4]);
    $resFinRetry = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $fWeek4,
        'expected_version'          => (int) $wsReloadedAfterFinDrop['review']['version'],
        'expected_planner_revision' => (int) $wsReloadedAfterFinDrop['planner_revision'],
        'action_id'                 => $finSaveActionId,
        'complete_without_changes'  => false,
        'proposals'                 => $wsReloadedAfterFinDrop['proposals'],
    ]));
    [$finPlannerData] = $planService->getRawPlannerState($studentF);
    $finTaskMatches = 0;
    foreach (($finPlannerData['planner'][$fWeek4Bounds['next_monday_date']]['blocks'] ?? []) as $blk) {
        if (($blk['weekly_review_proposal_id'] ?? '') === 'prop_f2_fin1') {
            $finTaskMatches++;
        }
    }
    wrOk(
        $resFinDrop->get_status() === 503
        && $resFinRetry->get_status() === 200
        && ($resFinRetry->get_data()['workspace']['review']['review_status'] ?? '') === 'completed'
        && $finTaskMatches === 1,
        'Finding 2: Failure before final completion save followed by reload and retry completes the review with zero duplicated tasks'
    );

    // ------------------------------------------------------------------
    // Finding 3: Stable Mentor Proposal Application
    //            Accept -> accept with fresh action ID -> reload -> accept again (1 task)
    //            + Edited acceptance updating existing task
    //            + Failure after task creation (`after_mentor_proposal_task_created`) before decision persistence
    // ------------------------------------------------------------------
    $mentorRepo->assignMentor($studentF, $mentorM1, $studentF, 'Assigned for Finding 3 & 4 tests');
    $f3Prev = $reviewService->getSharePreview($studentF, ['week_key' => $fWeek1]);
    $f3ShareRes = $controller->shareWithMentor(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/share', [
        'week_key'               => $fWeek1,
        'action_id'              => 'act_f3_share_' . $ts,
        'expected_version'       => $f3Prev['review_version'],
        'expected_mentor_id'     => $f3Prev['recipient_mentor_id'],
        'expected_snapshot_hash' => $f3Prev['snapshot_hash'],
    ]));
    $f3ShareId = (int) ($f3ShareRes->get_data()['shared_review']['id'] ?? 0);

    wp_set_current_user($mentorM1);
    $f3FbRes = $mentorController->submitReviewFeedback(wrReq('POST', '/cnm-dashboard/v1/mentoring/mentor/review-feedback', [
        'shared_review_id' => $f3ShareId,
        'action_id'        => 'act_f3_fb_' . $ts,
        'feedback_text'    => 'Complete these Chemistry & Mathematics follow-up blocks.',
        'proposals'        => [
            [
                'proposal_id'          => 'mp_f3_stable_1',
                'action_type'          => 'add_practice',
                'title'                => 'Mentor Equilibrium Practice Set',
                'subject'              => 'Chemistry',
                'task_type'            => 'Practice',
                'duration_minutes'     => 35,
                'target_date'          => $fBounds['next_monday_date'],
                'completion_criterion' => 'Solve 10 equilibrium problems.',
            ],
            [
                'proposal_id'          => 'mp_f3_crash_recover_2',
                'action_type'          => 'add_practice',
                'title'                => 'Mentor Definite Integrals Drill',
                'subject'              => 'Mathematics',
                'task_type'            => 'Practice',
                'duration_minutes'     => 40,
                'target_date'          => $fBounds['next_monday_date'],
                'completion_criterion' => 'Solve 8 definite integral problems.',
            ],
        ],
    ]));
    $f3FeedbackId = (int) ($f3FbRes->get_data()['feedback']['id'] ?? 0);

    wp_set_current_user($studentF);
    $wsF3 = $reviewService->getWorkspace($studentF, ['week_key' => $fWeek1]);

    // Step 1: Accept `mp_f3_stable_1` with action_id #1
    $resMp1 = $controller->respondToMentorProposal(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/mentor-proposal-action', [
        'week_key'                  => $fWeek1,
        'feedback_id'               => $f3FeedbackId,
        'proposal_id'               => 'mp_f3_stable_1',
        'decision'                  => 'accept',
        'expected_planner_revision' => (int) $wsF3['planner_revision'],
        'action_id'                 => 'act_mp3_accept_1_' . $ts,
    ]));
    $mpTask1Id = (string) ($resMp1->get_data()['task_id'] ?? '');

    // Step 2: Accept `mp_f3_stable_1` AGAIN with a FRESH action_id #2
    $resMp2 = $controller->respondToMentorProposal(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/mentor-proposal-action', [
        'week_key'                  => $fWeek1,
        'feedback_id'               => $f3FeedbackId,
        'proposal_id'               => 'mp_f3_stable_1',
        'decision'                  => 'accept',
        'expected_planner_revision' => (int) ($resMp1->get_data()['workspace']['planner_revision'] ?? 0),
        'action_id'                 => 'act_mp3_accept_2_fresh_' . $ts,
    ]));

    // Step 3: Reload workspace (`getWorkspace`) and Accept AGAIN with a FRESH action_id #3
    $wsF3Reloaded = $reviewService->getWorkspace($studentF, ['week_key' => $fWeek1]);
    $resMp3 = $controller->respondToMentorProposal(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/mentor-proposal-action', [
        'week_key'                  => $fWeek1,
        'feedback_id'               => $f3FeedbackId,
        'proposal_id'               => 'mp_f3_stable_1',
        'decision'                  => 'accept',
        'expected_planner_revision' => (int) $wsF3Reloaded['planner_revision'],
        'action_id'                 => 'act_mp3_accept_3_after_reload_' . $ts,
    ]));

    // Verify plain `accept` with modified parameters on already-applied proposal returns 409 mentor_proposal_already_applied_modified
    $resMpModifiedAcceptConflict = $controller->respondToMentorProposal(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/mentor-proposal-action', [
        'week_key'                  => $fWeek1,
        'feedback_id'               => $f3FeedbackId,
        'proposal_id'               => 'mp_f3_stable_1',
        'decision'                  => 'accept',
        'title'                     => 'Modified Without Explicit Edit Mode',
        'duration_minutes'          => 55,
        'expected_planner_revision' => (int) $wsF3Reloaded['planner_revision'],
        'action_id'                 => 'act_mp3_mod_conflict_' . $ts,
    ]));

    // Step 4: Explicit `edit` on already-applied `mp_f3_stable_1` updates existing task in place preserving $mpTask1Id
    $resMpEditExisting = $controller->respondToMentorProposal(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/mentor-proposal-action', [
        'week_key'                  => $fWeek1,
        'feedback_id'               => $f3FeedbackId,
        'proposal_id'               => 'mp_f3_stable_1',
        'decision'                  => 'edit',
        'reconcile_decision'        => 'update_existing',
        'title'                     => 'Mentor Equilibrium Practice Set (Edited 45m)',
        'duration_minutes'          => 45,
        'target_date'               => $fBounds['next_monday_date'],
        'expected_planner_revision' => (int) $wsF3Reloaded['planner_revision'],
        'action_id'                 => 'act_mp3_edit_existing_' . $ts,
    ]));
    $mpEditData = $resMpEditExisting->get_data();

    [$f3Planner] = $planService->getRawPlannerState($studentF);
    $mp1TaskCount = 0;
    $mp1Block = null;
    foreach (($f3Planner['planner'][$fBounds['next_monday_date']]['blocks'] ?? []) as $blk) {
        if ((int) ($blk['mentor_feedback_id'] ?? 0) === $f3FeedbackId
            && ($blk['mentor_proposal_id'] ?? '') === 'mp_f3_stable_1'
        ) {
            $mp1TaskCount++;
            $mp1Block = $blk;
        }
    }

    wrOk(
        $resMp1->get_status() === 200
        && $resMp2->get_status() === 200
        && !empty($resMp2->get_data()['idempotent_replay'])
        && ($resMp2->get_data()['task_id'] ?? '') === $mpTask1Id
        && $resMp3->get_status() === 200
        && !empty($resMp3->get_data()['idempotent_replay'])
        && ($resMp3->get_data()['task_id'] ?? '') === $mpTask1Id
        && $resMpModifiedAcceptConflict->get_status() === 409
        && (($resMpModifiedAcceptConflict->get_data()['error_code'] ?? '') === 'mentor_proposal_already_applied_modified')
        && $resMpEditExisting->get_status() === 200
        && !empty($mpEditData['updated_existing_task'])
        && ($mpEditData['task_id'] ?? '') === $mpTask1Id
        && $mp1TaskCount === 1
        && ($mp1Block['title'] ?? '') === 'Mentor Equilibrium Practice Set (Edited 45m)'
        && (int) ($mp1Block['duration'] ?? 0) === 45
        && count($mpEditData['decision']['decision_history'] ?? []) === 4,
        'Finding 3: Accept -> accept with fresh action ID -> reload -> accept again returns the single existing task (1 linked task); editing updates task in place preserving task_id and maintains durable decision_history'
    );

    // Step 5: Failure after task creation (`after_mentor_proposal_task_created`) before decision persistence on `mp_f3_crash_recover_2`
    [, $revBeforeMpCrash] = $planService->getRawPlannerState($studentF);
    $reviewService->setSimulatedFailure('after_mentor_proposal_task_created', 'Simulated crash after task creation before decision save.');
    $resMpCrash = $controller->respondToMentorProposal(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/mentor-proposal-action', [
        'week_key'                  => $fWeek1,
        'feedback_id'               => $f3FeedbackId,
        'proposal_id'               => 'mp_f3_crash_recover_2',
        'decision'                  => 'accept',
        'expected_planner_revision' => $revBeforeMpCrash,
        'action_id'                 => 'act_mp3_crash_1_' . $ts,
    ]));

    // Retry with a FRESH action_id after the crash -> locates task in planner, persists decision, and creates 0 duplicates!
    [, $revAfterMpCrash] = $planService->getRawPlannerState($studentF);
    $resMpRecover = $controller->respondToMentorProposal(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/mentor-proposal-action', [
        'week_key'                  => $fWeek1,
        'feedback_id'               => $f3FeedbackId,
        'proposal_id'               => 'mp_f3_crash_recover_2',
        'decision'                  => 'accept',
        'expected_planner_revision' => $revAfterMpCrash,
        'action_id'                 => 'act_mp3_crash_2_fresh_' . $ts,
    ]));
    [$f3PlannerAfterRecover] = $planService->getRawPlannerState($studentF);
    $mp2TaskCount = 0;
    foreach (($f3PlannerAfterRecover['planner'][$fBounds['next_monday_date']]['blocks'] ?? []) as $blk) {
        if ((int) ($blk['mentor_feedback_id'] ?? 0) === $f3FeedbackId
            && ($blk['mentor_proposal_id'] ?? '') === 'mp_f3_crash_recover_2'
        ) {
            $mp2TaskCount++;
        }
    }
    wrOk(
        $resMpCrash->get_status() === 503
        && $resMpRecover->get_status() === 200
        && $mp2TaskCount === 1,
        'Finding 3: Failure after mentor proposal task creation but before decision persistence recovers cleanly on retry with exactly 1 linked task'
    );

    // ------------------------------------------------------------------
    // Finding 4: Bind Sharing to the Exact Preview
    //            Concurrent review edits after preview, mentor assignment changes,
    //            privacy selection changes, and lost post-commit response followed by reload/retry
    // ------------------------------------------------------------------
    $f4Prev = $reviewService->getSharePreview($studentF, [
        'week_key'                  => $fWeek2,
        'include_reflections'       => true,
        'include_distraction_notes' => false,
        'mentor_question'           => 'Initial question for preview binding test',
    ]);

    // 4A: Privacy selection or question changed without refreshing preview -> 409 share_preview_stale
    $resSharePrivacyMismatch = $controller->shareWithMentor(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/share', [
        'week_key'                  => $fWeek2,
        'action_id'                 => 'act_f4_priv_mismatch_' . $ts,
        'expected_version'          => $f4Prev['review_version'],
        'expected_mentor_id'        => $f4Prev['recipient_mentor_id'],
        'expected_snapshot_hash'    => $f4Prev['snapshot_hash'],
        'include_reflections'       => false, // changed from true without refreshing preview!
        'include_distraction_notes' => false,
        'mentor_question'           => 'Initial question for preview binding test',
    ]));

    // 4B: Mentor assignment changed after preview -> 409 share_preview_stale
    $mentorRepo->assignMentor($studentF, $mentorM2, $studentF, 'Reassigned after preview');
    $resShareMentorChanged = $controller->shareWithMentor(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/share', [
        'week_key'                  => $fWeek2,
        'action_id'                 => 'act_f4_mentor_changed_' . $ts,
        'expected_version'          => $f4Prev['review_version'],
        'expected_mentor_id'        => $f4Prev['recipient_mentor_id'], // M1, but now M2 is assigned!
        'expected_snapshot_hash'    => $f4Prev['snapshot_hash'],
        'include_reflections'       => true,
        'include_distraction_notes' => false,
        'mentor_question'           => 'Initial question for preview binding test',
    ]));

    // 4C: Concurrent review edit (dated amendment) after preview -> 409 share_preview_stale
    $f4PrevM2 = $reviewService->getSharePreview($studentF, [
        'week_key'                  => $fWeek2,
        'include_reflections'       => true,
        'include_distraction_notes' => false,
        'mentor_question'           => 'Question for M2',
    ]);
    $controller->amendReview(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/amend', [
        'week_key'         => $fWeek2,
        'expected_version' => $f4PrevM2['review_version'],
        'action_id'        => 'act_f4_concurrent_amend_' . $ts,
        'amendment_note'   => 'Concurrent amendment added after preview was generated.',
    ]));
    $resShareAfterConcurrentEdit = $controller->shareWithMentor(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/share', [
        'week_key'                  => $fWeek2,
        'action_id'                 => 'act_f4_stale_ver_' . $ts,
        'expected_version'          => $f4PrevM2['review_version'], // stale version!
        'expected_mentor_id'        => $f4PrevM2['recipient_mentor_id'],
        'expected_snapshot_hash'    => $f4PrevM2['snapshot_hash'],
        'include_reflections'       => true,
        'include_distraction_notes' => false,
        'mentor_question'           => 'Question for M2',
    ]));

    wrOk(
        $resSharePrivacyMismatch->get_status() === 409
        && (($resSharePrivacyMismatch->get_data()['error_code'] ?? '') === 'share_preview_stale')
        && $resShareMentorChanged->get_status() === 409
        && (($resShareMentorChanged->get_data()['error_code'] ?? '') === 'share_preview_stale')
        && $resShareAfterConcurrentEdit->get_status() === 409
        && (($resShareAfterConcurrentEdit->get_data()['error_code'] ?? '') === 'share_preview_stale'),
        'Finding 4: Sharing enforces server-side bindings to privacy selections/snapshot_hash, recipient mentor, and review version, rejecting stale previews with 409 share_preview_stale'
    );

    // 4D: Lost post-commit response (`after_share_committed`) followed by reload and identical retry with stable action_id
    $f4FreshPrev = $resShareAfterConcurrentEdit->get_data()['share_preview'] ?? $reviewService->getSharePreview($studentF, [
        'week_key'                  => $fWeek2,
        'include_reflections'       => true,
        'include_distraction_notes' => false,
        'mentor_question'           => 'Question for M2',
    ]);
    $stableShareActionId = 'act_f4_stable_share_' . $ts;
    $reviewService->setSimulatedFailure('after_share_committed', 'Simulated lost response after share row committed.');
    $resLostShare = $controller->shareWithMentor(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/share', [
        'week_key'                  => $fWeek2,
        'action_id'                 => $stableShareActionId,
        'expected_version'          => $f4FreshPrev['review_version'],
        'expected_mentor_id'        => $f4FreshPrev['recipient_mentor_id'],
        'expected_snapshot_hash'    => $f4FreshPrev['snapshot_hash'],
        'include_reflections'       => true,
        'include_distraction_notes' => false,
        'mentor_question'           => 'Question for M2',
    ]));

    // Reload workspace and retry with the SAME stable action_id -> confirms original share without creating another!
    $reviewService->getWorkspace($studentF, ['week_key' => $fWeek2]);
    $resRetryShareSame = $controller->shareWithMentor(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/share', [
        'week_key'                  => $fWeek2,
        'action_id'                 => $stableShareActionId,
        'expected_version'          => $f4FreshPrev['review_version'],
        'expected_mentor_id'        => $f4FreshPrev['recipient_mentor_id'],
        'expected_snapshot_hash'    => $f4FreshPrev['snapshot_hash'],
        'include_reflections'       => true,
        'include_distraction_notes' => false,
        'mentor_question'           => 'Question for M2',
    ]));
    $shareCountForFWeek2 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_mentor_shared_reviews WHERE student_id = %d AND week_key = %s",
        $studentF,
        $fWeek2
    ));

    // Attempt retry with same action_id but modified content -> 409 action_already_committed_modified_draft
    $resRetryShareModified = $controller->shareWithMentor(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/share', [
        'week_key'                  => $fWeek2,
        'action_id'                 => $stableShareActionId,
        'expected_version'          => $f4FreshPrev['review_version'],
        'expected_mentor_id'        => $f4FreshPrev['recipient_mentor_id'],
        'expected_snapshot_hash'    => $f4FreshPrev['snapshot_hash'],
        'include_reflections'       => false,
        'include_distraction_notes' => false,
        'mentor_question'           => 'Modified question with old action_id',
    ]));

    wrOk(
        $resLostShare->get_status() === 503
        && $resRetryShareSame->get_status() === 200
        && !empty($resRetryShareSame->get_data()['idempotent_replay'])
        && $shareCountForFWeek2 === 1
        && $resRetryShareModified->get_status() === 409
        && (($resRetryShareModified->get_data()['error_code'] ?? '') === 'action_already_committed_modified_draft'),
        'Finding 4: Lost post-commit share response followed by reload and identical retry confirms the original share (1 share row), while changed content requires a fresh share action'
    );

    // ------------------------------------------------------------------
    // Finding 5: Enforce Completed-Review History
    //            Test direct API mutation attempts against completed historical reviews
    //            (saveReflection, saveProposalsDraft, applyAdjustments),
    //            allow_completed_revision bypass attempts (true, "1", changed proposals + complete_review=false),
    //            identical committed-action replay, authorised dated amendments,
    //            and unchanged original/planner/shared records
    // ------------------------------------------------------------------
    $wsF5Before = $reviewService->getWorkspace($studentF, ['week_key' => $fWeek2]);
    $verF5 = (int) $wsF5Before['review']['version'];

    $f5RevRowBefore = $wpdb->get_row($wpdb->prepare(
        "SELECT review_status, version, reflection_json, proposals_draft_json, applied_adjustments_json, evidence_snapshot_json, amendments_json FROM {$p}cnm_weekly_reviews WHERE student_id = %d AND week_key = %s",
        $studentF,
        $fWeek2
    ), ARRAY_A);
    [$f5PlannerBefore, $f5PlanRevBefore] = $planService->getRawPlannerState($studentF);
    $f5SharedRowsBefore = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$p}cnm_mentor_shared_reviews WHERE student_id = %d AND week_key = %s ORDER BY id ASC",
        $studentF,
        $fWeek2
    ), ARRAY_A);

    $resMutRefl = $controller->saveReflection(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/reflect', [
        'week_key'         => $fWeek2,
        'expected_version' => $verF5,
        'action_id'        => 'act_f5_mut_refl_' . $ts,
        'what_worked'      => 'Illegal overwrite of completed reflection',
    ]));
    $resMutDraft = $controller->saveProposalsDraft(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/proposals-draft', [
        'week_key'         => $fWeek2,
        'expected_version' => $verF5,
        'action_id'        => 'act_f5_mut_draft_' . $ts,
        'proposals'        => [],
    ]));
    $resMutApply = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                 => $fWeek2,
        'expected_version'         => $verF5,
        'action_id'                => 'act_f5_mut_apply_' . $ts,
        'complete_without_changes' => true,
        'proposals'                => [],
    ]));

    wrOk(
        $resMutRefl->get_status() === 409
        && (($resMutRefl->get_data()['error_code'] ?? '') === 'completed_review_immutable')
        && $resMutDraft->get_status() === 409
        && (($resMutDraft->get_data()['error_code'] ?? '') === 'completed_review_immutable')
        && $resMutApply->get_status() === 409
        && (($resMutApply->get_data()['error_code'] ?? '') === 'completed_review_immutable'),
        'Finding 5: Ordinary reflection, proposal-draft, and apply routes reject direct mutation attempts against completed historical reviews with 409 completed_review_immutable'
    );

    // 5B: Explicit allow_completed_revision bypass attempts against completed historical review:
    //     1. Fresh action_id with allow_completed_revision = true
    //     2. Fresh action_id with allow_completed_revision = "1"
    //     3. Same bypass attempt with changed proposals and complete_review = false
    $f5BypassProposals = [
        [
            'proposal_id'       => 'prop_f5_bypass_attempt',
            'proposal_type'     => 'custom_action',
            'is_custom'         => true,
            'title'             => 'Illegal Bypass Task on Completed Review',
            'subject'           => 'Chemistry',
            'estimated_minutes' => 45,
            'is_untimed'        => false,
            'schedule_choice'   => 'date',
            'scheduled_date'    => $fWeek2Bounds['next_monday_date'],
            'selected'          => true,
        ],
    ];

    $resBypassBoolTrue = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $fWeek2,
        'expected_version'          => $verF5,
        'expected_planner_revision' => $f5PlanRevBefore,
        'action_id'                 => 'act_f5_bypass_bool_true_' . $ts,
        'allow_completed_revision'  => true,
        'complete_without_changes'  => false,
        'proposals'                 => $f5BypassProposals,
    ]));

    $resBypassStrOne = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $fWeek2,
        'expected_version'          => $verF5,
        'expected_planner_revision' => $f5PlanRevBefore,
        'action_id'                 => 'act_f5_bypass_str_one_' . $ts,
        'allow_completed_revision'  => '1',
        'complete_without_changes'  => false,
        'proposals'                 => $f5BypassProposals,
    ]));

    $resBypassChangedIncomplete = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $fWeek2,
        'expected_version'          => $verF5,
        'expected_planner_revision' => $f5PlanRevBefore,
        'action_id'                 => 'act_f5_bypass_changed_incomplete_' . $ts,
        'allow_completed_revision'  => true,
        'complete_review'           => false,
        'complete_without_changes'  => false,
        'proposals'                 => $f5BypassProposals,
    ]));

    $resBypassChangedIncompleteStrOne = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $fWeek2,
        'expected_version'          => $verF5,
        'expected_planner_revision' => $f5PlanRevBefore,
        'action_id'                 => 'act_f5_bypass_changed_incomplete_1_' . $ts,
        'allow_completed_revision'  => '1',
        'complete_review'           => false,
        'complete_without_changes'  => false,
        'proposals'                 => $f5BypassProposals,
    ]));

    $f5RevRowAfterBypass = $wpdb->get_row($wpdb->prepare(
        "SELECT review_status, version, reflection_json, proposals_draft_json, applied_adjustments_json, evidence_snapshot_json, amendments_json FROM {$p}cnm_weekly_reviews WHERE student_id = %d AND week_key = %s",
        $studentF,
        $fWeek2
    ), ARRAY_A);
    [$f5PlannerAfterBypass, $f5PlanRevAfterBypass] = $planService->getRawPlannerState($studentF);
    $f5SharedRowsAfterBypass = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$p}cnm_mentor_shared_reviews WHERE student_id = %d AND week_key = %s ORDER BY id ASC",
        $studentF,
        $fWeek2
    ), ARRAY_A);

    wrOk(
        $resBypassBoolTrue->get_status() === 409
        && (($resBypassBoolTrue->get_data()['error_code'] ?? '') === 'completed_review_immutable')
        && $resBypassStrOne->get_status() === 409
        && (($resBypassStrOne->get_data()['error_code'] ?? '') === 'completed_review_immutable')
        && $resBypassChangedIncomplete->get_status() === 409
        && (($resBypassChangedIncomplete->get_data()['error_code'] ?? '') === 'completed_review_immutable')
        && $resBypassChangedIncompleteStrOne->get_status() === 409
        && (($resBypassChangedIncompleteStrOne->get_data()['error_code'] ?? '') === 'completed_review_immutable')
        && $f5RevRowAfterBypass === $f5RevRowBefore
        && $f5PlanRevAfterBypass === $f5PlanRevBefore
        && $f5PlannerAfterBypass === $f5PlannerBefore
        && count($f5SharedRowsBefore) === 1
        && $f5SharedRowsAfterBypass === $f5SharedRowsBefore,
        'Finding 5: allow_completed_revision=true, allow_completed_revision="1", and changed proposals with complete_review=false all return 409 completed_review_immutable and leave review status/version/content, planner tasks/revision, and shared snapshots unchanged'
    );

    // 5C: Confirm identical committed-action replay still succeeds without new writes,
    //     and explicit dated amendment still succeeds while preserving original & shared snapshots
    $resCommittedReplayF5 = $controller->applyAdjustments(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/apply', [
        'week_key'                  => $fWeek2,
        'expected_version'          => $verF5,
        'expected_planner_revision' => $f5PlanRevBefore,
        'action_id'                 => $keepActionId,
        'complete_without_changes'  => false,
        'proposals'                 => $f2KeepProps,
    ]));
    $f5RevRowAfterReplay = $wpdb->get_row($wpdb->prepare(
        "SELECT review_status, version, reflection_json, proposals_draft_json, applied_adjustments_json, evidence_snapshot_json, amendments_json FROM {$p}cnm_weekly_reviews WHERE student_id = %d AND week_key = %s",
        $studentF,
        $fWeek2
    ), ARRAY_A);
    [$f5PlannerAfterReplay, $f5PlanRevAfterReplay] = $planService->getRawPlannerState($studentF);

    $resExplicitAmendF5 = $controller->amendReview(wrReq('POST', '/cnm-dashboard/v1/refocus/weekly-review/amend', [
        'week_key'         => $fWeek2,
        'expected_version' => $verF5,
        'action_id'        => 'act_f5_explicit_amend_' . $ts,
        'amendment_note'   => 'Authorised post-completion dated amendment note after bypass rejection.',
    ]));
    $f5RevRowAfterAmend = $wpdb->get_row($wpdb->prepare(
        "SELECT review_status, version, reflection_json, proposals_draft_json, applied_adjustments_json, evidence_snapshot_json, amendments_json FROM {$p}cnm_weekly_reviews WHERE student_id = %d AND week_key = %s",
        $studentF,
        $fWeek2
    ), ARRAY_A);
    $f5SharedRowsAfterAmend = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$p}cnm_mentor_shared_reviews WHERE student_id = %d AND week_key = %s ORDER BY id ASC",
        $studentF,
        $fWeek2
    ), ARRAY_A);

    wrOk(
        $resCommittedReplayF5->get_status() === 200
        && !empty($resCommittedReplayF5->get_data()['idempotent_replay'])
        && $f5RevRowAfterReplay === $f5RevRowBefore
        && $f5PlanRevAfterReplay === $f5PlanRevBefore
        && $f5PlannerAfterReplay === $f5PlannerBefore
        && $resExplicitAmendF5->get_status() === 200
        && (int) ($f5RevRowAfterAmend['version'] ?? 0) === ($verF5 + 1)
        && ($f5RevRowAfterAmend['reflection_json'] ?? '') === ($f5RevRowBefore['reflection_json'] ?? '')
        && ($f5RevRowAfterAmend['proposals_draft_json'] ?? '') === ($f5RevRowBefore['proposals_draft_json'] ?? '')
        && ($f5RevRowAfterAmend['applied_adjustments_json'] ?? '') === ($f5RevRowBefore['applied_adjustments_json'] ?? '')
        && ($f5RevRowAfterAmend['evidence_snapshot_json'] ?? '') === ($f5RevRowBefore['evidence_snapshot_json'] ?? '')
        && str_contains((string) ($f5RevRowAfterAmend['amendments_json'] ?? ''), 'Authorised post-completion dated amendment note')
        && $f5SharedRowsAfterAmend === $f5SharedRowsBefore,
        'Finding 5: Identical committed-action replay succeeds without new writes, and explicit dated amendment succeeds while preserving historical review fields and shared snapshots unchanged'
    );

} finally {
    foreach ($createdLessons as $lid) {
        $wpdb->delete($p . 'cnm_course_lessons', ['id' => (int) $lid]);
    }
    foreach ($createdCourses as $cid) {
        $wpdb->delete($p . 'cnm_courses', ['id' => (int) $cid]);
    }
    foreach ($createdCheckpoints as $cpid) {
        $wpdb->delete($p . 'cnm_checkpoints', ['id' => (int) $cpid]);
    }
    foreach ($createdTopics as $tid) {
        $wpdb->delete($p . 'cnm_syllabus_topics', ['id' => (int) $tid]);
    }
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
