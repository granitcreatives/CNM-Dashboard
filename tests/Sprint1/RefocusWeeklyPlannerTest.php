<?php
declare(strict_types=1);

/**
 * REFOCUS Weekly Planner v1 — Comprehensive Backend Acceptance & Integration Suite
 *
 * Verifies:
 * 1. Protected historical DB invariants before & after disposable fixture cleanup
 * 2. Auth (401), REFOCUS entitlement (403), cross-student isolation (403), & parent read-only privacy (200 stripped / 403 writes)
 * 3. Zero DB mutations on GET /refocus/weekly-planner (including Blueprint context & suggestions)
 * 4. Student timezone, midnight rollover (Asia/Kolkata vs UTC), week navigation, & non-Monday selected-day defaults
 * 5. Honest time & capacity: 6 separate measures, open windows != budget, fixed-commitment exclusion flag (never double-deducted),
 *    unscheduled tasks excluded from allocated time, untimed tasks flagged "Duration needed", overallocation math, & "Time allocated" bar ratio
 * 6. Calendar scale accuracy (1.5px/min), overlap lane assignment without silent task shifting, fixed-commitment overlap, & window conflicts
 * 7. Main connected journey: Blueprint task -> Weekly Planner -> edit/move -> reload -> Daily Missions -> Focus Block handoff (idle timer)
 * 8. Task lifecycle: Return to unscheduled & reschedule without duplication, objective/criterion-change completion reset preserving history,
 *    unfinished earlier work visibility without auto-rollover, and Remove + Undo (/task/restore)
 * 9. Persistence & recovery: idempotent action_id retry (zero duplicates), optimistic concurrency (HTTP 409), & simulated DB outage (HTTP 503)
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\App\Services\Refocus\RankSnapshotService;
use CNM\Dashboard\App\Services\Refocus\WeeklyPlannerService;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\BlueprintReadModelService;

global $wpdb;
$p = $wpdb->prefix;
$passed = 0;
$failed = 0;

function wptOk(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

/**
 * Dispatch through the live WordPress REST server.
 *
 * @param array<string, mixed> $params
 * @return array{status:int,data:mixed}
 */
function wptRest(string $method, string $route, array $params = [], string $ns = '/cnm-dashboard/v1'): array
{
    $req = new WP_REST_Request($method, $ns . $route);
    if ($method === 'GET') {
        $req->set_query_params($params);
    } else {
        $req->set_header('Content-Type', 'application/json');
        $req->set_body(wp_json_encode($params));
        foreach ($params as $k => $v) {
            $req->set_param($k, $v);
        }
    }
    $res = rest_do_request($req);
    return [
        'status' => $res->get_status(),
        'data'   => $res->get_data(),
    ];
}

function wptVerifyProtectedInvariants(string $stage): void
{
    global $wpdb, $p;

    $score167 = $wpdb->get_var("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167");
    wptOk($score167 !== null && abs((float) $score167 - 175.0) < 0.01, "[{$stage}] Protected invariant: student 96 score_id=167 == 175.00");

    $states96 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    wptOk($states96 === 17, "[{$stage}] Protected invariant: student 96 tool_states count == 17 (actual={$states96})");

    $row60Json = (string) $wpdb->get_var("SELECT data FROM {$p}cnm_universal_tool_states WHERE id = 60 AND student_id = 96 AND tool_type = 'rank_snapshot'");
    $row60 = json_decode($row60Json, true);
    wptOk(
        is_array($row60) && (($row60['grades']['db911cab1a368af1317bd2453ecdfa42'] ?? '') === 'C'),
        "[{$stage}] Protected invariant: student 96 rank_snapshot Row #60 preserved"
    );

    $row24 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE id = 24 AND student_id = 95");
    wptOk($row24 === 1, "[{$stage}] Protected invariant: student 95 tool_state id=24 intact");

    $revRows = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
    wptOk($revRows === 2, "[{$stage}] Protected invariant: review_history rows (336, 337) intact");
}

function wptCleanupUser(\wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0 || in_array($uid, [95, 96], true)) {
        return;
    }
    delete_transient('cnm_test_wp_fail_' . $uid);
    delete_transient('cnm_test_bp_fail_' . $uid);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['student_id' => $uid]);

    foreach ([
        'cnm_universal_tool_states',
        'cnm_universal_tool_history',
        'cnm_entitlements',
        'cnm_focus_sessions',
        'cnm_mock_autopsy_items',
        'cnm_review_items',
        'cnm_review_history',
        'cnm_rank_snapshot_actions',
        'cnm_daily_missions',
        'cnm_win_vault',
    ] as $tbl) {
        $fullTbl = $p . $tbl;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTbl)) === $fullTbl) {
            $wpdb->delete($fullTbl, ['student_id' => $uid]);
        }
    }
    wp_delete_user($uid);
}

echo "=================================================================\n";
echo "REFOCUS WEEKLY PLANNER V1 — BACKEND ACCEPTANCE & JOURNEY SUITE\n";
echo "=================================================================\n\n";

rest_get_server();
wptVerifyProtectedInvariants('PRE-RUN');

$createdUsers = [];
$createdCourseIds = [];
$createdLessonIds = [];
$runTag = 'wpv1_' . time() . '_' . wp_rand(1000, 9999);

$makeUser = static function (string $role, string $label, string $exam = 'JEE', string $class = 'Class 11') use (&$createdUsers, $runTag): int {
    if (!get_role($role)) {
        add_role($role, ucfirst($role), ['read' => true]);
    }
    $login = $label . '_' . $runTag;
    $uid = wp_insert_user([
        'user_login'   => $login,
        'user_pass'    => wp_generate_password(20, true),
        'user_email'   => $login . '@example.local',
        'display_name' => ucfirst($label) . ' WeeklyPlanner Fixture',
        'role'         => $role,
    ]);
    if (is_wp_error($uid)) {
        throw new RuntimeException('Failed to create fixture user: ' . $uid->get_error_message());
    }
    $uid = (int) $uid;
    $createdUsers[] = $uid;
    update_user_meta($uid, 'cnm_is_test_fixture', '1');
    update_user_meta($uid, 'cnm_onboarding_completed', '1');
    update_user_meta($uid, 'cnm_timezone', 'Asia/Kolkata');
    if ($role === 'student' || $role === 'subscriber') {
        update_user_meta($uid, 'cnm_target_exam', $exam);
        update_user_meta($uid, 'cnm_class', $class);
        update_user_meta($uid, 'cnm_academic_class', str_contains($class, '12') ? '12' : '11');
    }
    return $uid;
};

try {
    $entRepo     = new EntitlementRepository($wpdb);
    $toolRepo    = new UniversalToolRepository();
    $planService = new PlanJourneyService();
    $wpService   = new WeeklyPlannerService();
    $bpService   = new BlueprintReadModelService($toolRepo);
    $rsService   = new RankSnapshotService();

    $studentId   = $makeUser('student', 'stu_main');
    $otherStuId  = $makeUser('student', 'stu_other');
    $noEntStuId  = $makeUser('student', 'stu_no_ent');
    $parentId    = $makeUser('parent', 'parent_linked');
    $unlinkedPid = $makeUser('parent', 'parent_unlinked');
    $mentorId    = $makeUser('mentor', 'mentor_assigned');

    // Grant REFOCUS + RECONNECT to main student, REFOCUS to other student, RECONNECT-only to noEntStuId
    $entRepo->grantEntitlement($studentId, 'refocus', ['source' => 'wpt_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'wpt_test', 'is_unlimited' => true]);
    update_user_meta($studentId, 'cnm_student_entitlements', ['REFOCUS', 'RECONNECT']);

    $entRepo->grantEntitlement($otherStuId, 'refocus', ['source' => 'wpt_test', 'is_unlimited' => true]);
    update_user_meta($otherStuId, 'cnm_student_entitlements', ['REFOCUS']);

    $entRepo->grantEntitlement($noEntStuId, 'reconnect', ['source' => 'wpt_test', 'is_unlimited' => true]);
    update_user_meta($noEntStuId, 'cnm_student_entitlements', ['RECONNECT']);

    // Link parent to studentId
    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $parentId,
        'student_id'        => $studentId,
        'relationship_type' => 'parent',
        'share_token'       => 'wpt_tok_' . $runTag,
        'created_at'        => current_time('mysql'),
    ]);

    // Create disposable RECONNECT course & lesson for Rotational Motion
    $hasCourseFixtureCol = (bool) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'is_test_fixture'",
        $p . 'cnm_courses'
    ));
    $courseInsert = [
        'title'        => 'RECONNECT Physics Mechanics ' . $runTag,
        'slug'         => 'reconnect-phys-' . $runTag,
        'product_code' => 'reconnect',
        'status'       => 'published',
        'sort_order'   => 1,
        'created_at'   => current_time('mysql'),
        'updated_at'   => current_time('mysql'),
    ];
    if ($hasCourseFixtureCol) {
        $courseInsert['is_test_fixture'] = 1;
    }
    $wpdb->insert($p . 'cnm_courses', $courseInsert);
    $courseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $courseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'  => $courseId,
        'title'      => '08 Rotational Motion Foundations',
        'slug'       => 'rotational-motion-foundations-' . $runTag,
        'status'     => 'published',
        'sort_order' => 1,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    $lessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $lessonId;
    update_option("cnm_lesson_meta_{$lessonId}", [
        'subject' => 'Physics',
        'chapter' => '08 Rotational Motion',
    ], false);

    // -------------------------------------------------------------------------
    // SECTION 1: Access Control & Entitlement Checks
    // -------------------------------------------------------------------------
    echo "\n--- Section 1: Access Control & Entitlement Enforcement ---\n";
    wp_set_current_user(0);
    $anonRes = wptRest('GET', '/refocus/weekly-planner');
    wptOk($anonRes['status'] === 401, 'Anonymous GET /refocus/weekly-planner rejected with HTTP 401');

    wp_set_current_user($noEntStuId);
    $noEntRes = wptRest('GET', '/refocus/weekly-planner');
    wptOk(
        $noEntRes['status'] === 403 && (($noEntRes['data']['error_code'] ?? '') === 'entitlement_required'),
        'Student without REFOCUS entitlement rejected with HTTP 403 entitlement_required'
    );

    wp_set_current_user($otherStuId);
    $crossRes = wptRest('GET', '/refocus/weekly-planner', ['student_id' => $studentId]);
    wptOk($crossRes['status'] === 403, 'Cross-student GET /refocus/weekly-planner rejected with HTTP 403');

    wp_set_current_user($unlinkedPid);
    $unlinkedRes = wptRest('GET', '/refocus/weekly-planner', ['student_id' => $studentId]);
    wptOk($unlinkedRes['status'] === 403, 'Unlinked parent GET /refocus/weekly-planner rejected with HTTP 403');

    // -------------------------------------------------------------------------
    // SECTION 2: Zero Mutations on GET, Suggestions & Blueprint Context
    // -------------------------------------------------------------------------
    echo "\n--- Section 2: Zero Mutations on GET, Suggestions & Blueprint Context ---\n";
    // Pin student clock to Thursday night 23:45 IST (2026-10-29T23:45:00+05:30 = 18:15 UTC)
    update_user_meta($studentId, 'cnm_test_simulated_now_iso', '2026-10-29T23:45:00+05:30');

    // Seed Rank Snapshot gap (Rotational Motion = C), Due Revision, and saved Blueprint
    $rotCid = md5('Class 11_Physics_08 Rotational Motion');
    $chemCid = md5('Class 11_Chemistry_04 Chemical Bonding and Molecular Structure');
    $toolRepo->saveState($studentId, 'rank_snapshot', 'default', [
        'grades' => [
            $rotCid  => 'C',
            $chemCid => 'B',
        ],
    ]);

    if ($wpdb->get_var("SHOW TABLES LIKE '{$p}cnm_mock_autopsy_items'") === "{$p}cnm_mock_autopsy_items") {
        $wpdb->insert($p . 'cnm_mock_autopsy_items', [
            'student_id'             => $studentId,
            'score_id'               => 1,
            'entry_uid'              => 'aut_entry_' . $runTag,
            'autopsy_uid'            => 'aut_' . $runTag,
            'question_ref'           => 'Q12',
            'question_type'          => 'MCQ',
            'subject'                => 'Physics',
            'chapter_link'           => '08 Rotational Motion',
            'outcome'                => 'incorrect',
            'primary_cause'          => 'Torque sign-convention error',
            'corrective_action'      => 'Re-derive parallel-axis theorem and solve 5 torque problems',
            'corrective_action_type' => 'Practice',
            'action_task_published'  => 0,
            'created_at'             => '2026-10-28 10:00:00',
            'updated_at'             => '2026-10-28 10:00:00',
        ]);
    }

    if ($wpdb->get_var("SHOW TABLES LIKE '{$p}cnm_review_items'") === "{$p}cnm_review_items") {
        $wpdb->insert($p . 'cnm_review_items', [
            'student_id'       => $studentId,
            'item_uid'         => 'rev_' . $runTag,
            'subject'          => 'Chemistry',
            'chapter_link'     => '04 Chemical Bonding and Molecular Structure',
            'concept_title'    => 'VSEPR Lone-Pair Repulsion Order',
            'recall_prompt'    => 'State lp-lp vs lp-bp vs bp-bp repulsion order and SF4 geometry.',
            'next_review_date' => '2026-10-29',
            'is_archived'      => 0,
            'created_at'       => '2026-10-26 10:00:00',
            'updated_at'       => '2026-10-26 10:00:00',
        ]);
    }

    // Save an active Blueprint state without publishing tasks yet
    wp_set_current_user($studentId);
    $bpSaveInitial = wptRest('POST', '/blueprint/save', [
        'expected_version' => 0,
        'assumptions'      => [
            'buffer_pct'                => 10.0,
            'weekly_availability_hours' => [
                'Monday' => 2.0, 'Tuesday' => 2.0, 'Wednesday' => 2.0,
                'Thursday' => 2.0, 'Friday' => 2.0, 'Saturday' => 2.5, 'Sunday' => 2.5,
            ],
        ],
        'phase_plans' => [
            [
                'phase_num'     => 1,
                'title'         => 'Foundation Repair',
                'summary'       => 'Stabilize Rotational Motion fundamentals.',
                'is_customized' => true,
                'priorities'    => [
                    [
                        'chapter_id'       => $rotCid,
                        'subject'          => 'Physics',
                        'chapter'          => '08 Rotational Motion',
                        'recommended_work' => 'Concept repair',
                        'reason'           => 'Rated C (Needs foundation) · High exam leverage',
                    ],
                ],
                'milestone' => [
                    'title'       => 'Derive & apply parallel-axis theorem independently',
                    'target_date' => '2026-11-15',
                    'criteria'    => [
                        [
                            'criterion_id'  => 'wp_c1',
                            'text'          => 'Derive parallel-axis theorem from scratch without notes.',
                            'evidence_type' => 'self_report',
                        ],
                    ],
                ],
            ],
        ],
    ]);
    wptOk($bpSaveInitial['status'] === 200, 'Saved initial 90-Day Blueprint milestone & priority context');

    $ppBeforeGet = $toolRepo->getCurrentState($studentId, 'power_planner', 'default');
    $histBeforeGet = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_universal_tool_history WHERE student_id = %d AND tool_type = 'power_planner'",
        $studentId
    ));

    $getVm1 = wptRest('GET', '/refocus/weekly-planner');
    $ppAfterGet = $toolRepo->getCurrentState($studentId, 'power_planner', 'default');
    $histAfterGet = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_universal_tool_history WHERE student_id = %d AND tool_type = 'power_planner'",
        $studentId
    ));

    wptOk($getVm1['status'] === 200 && (($getVm1['data']['status'] ?? '') === 'ok'), 'GET /refocus/weekly-planner returned HTTP 200');
    wptOk(
        $ppBeforeGet === null && $ppAfterGet === null && $histBeforeGet === 0 && $histAfterGet === 0,
        'Opening Weekly Planner & viewing suggestions/Blueprint context performed ZERO DB writes to power_planner'
    );

    $vm1 = $getVm1['data']['planner_view'] ?? [];
    wptOk(
        !empty($vm1['blueprint_context']['has_blueprint'])
        && ($vm1['blueprint_context']['milestone_title'] ?? '') === 'Derive & apply parallel-axis theorem independently'
        && count($vm1['blueprint_context']['priorities'] ?? []) >= 1,
        'Blueprint milestone context and priority explanations loaded read-only into Weekly Planner'
    );
    wptOk(
        count($vm1['suggestions'] ?? []) >= 3
        && (int) ($vm1['capacity']['time_allocated']['minutes'] ?? -1) === 0,
        'Suggestions (Mock Autopsy, Due Revision & Rank Snapshot) loaded read-only with 0 allocated minutes'
    );

    // -------------------------------------------------------------------------
    // SECTION 3: Timezone, Midnight Boundary & Non-Monday Selected-Day Defaults
    // -------------------------------------------------------------------------
    echo "\n--- Section 3: Timezone, Midnight Boundary & Selected-Day Defaults ---\n";
    wptOk(
        ($vm1['clock']['timezone'] ?? '') === 'Asia/Kolkata'
        && ($vm1['clock']['today_date'] ?? '') === '2026-10-29'
        && ($vm1['week']['selected_date'] ?? '') === '2026-10-29'
        && ($vm1['week']['monday'] ?? '') === '2026-10-26'
        && ($vm1['week']['sunday'] ?? '') === '2026-11-01',
        'At 2026-10-29T23:45:00+05:30 (Thu night IST), today_date & selected_date are Thursday 2026-10-29 (NOT Monday 2026-10-26)'
    );

    // Advance 30 minutes across IST midnight to Friday 00:15 IST (UTC is still Thursday 2026-10-29T18:45:00Z!)
    update_user_meta($studentId, 'cnm_test_simulated_now_iso', '2026-10-30T00:15:00+05:30');
    $vmMidnight = wptRest('GET', '/refocus/weekly-planner')['data']['planner_view'] ?? [];
    wptOk(
        ($vmMidnight['clock']['today_date'] ?? '') === '2026-10-30'
        && ($vmMidnight['week']['selected_date'] ?? '') === '2026-10-30',
        'At 2026-10-30T00:15:00+05:30 (Fri 00:15 IST while UTC is still Thu 18:45Z), today_date & selected_date advance to Friday 2026-10-30'
    );

    // Previous / Next week navigation remains non-mutating
    $vmNextWeek = wptRest('GET', '/refocus/weekly-planner', ['week_start' => '2026-11-02'])['data']['planner_view'] ?? [];
    $vmPrevWeek = wptRest('GET', '/refocus/weekly-planner', ['week' => '2026-W43'])['data']['planner_view'] ?? [];
    wptOk(
        ($vmNextWeek['week']['monday'] ?? '') === '2026-11-02'
        && ($vmNextWeek['week']['prev_week_key'] ?? '') === '2026-W44'
        && ($vmPrevWeek['week']['monday'] ?? '') === '2026-10-19'
        && ($vmPrevWeek['week']['next_week_key'] ?? '') === '2026-W44'
        && $toolRepo->getCurrentState($studentId, 'power_planner', 'default') === null,
        'Previous/Next week navigation returns accurate week bounds with ZERO DB mutations'
    );

    // Creating a task without passing a date defaults to student's today (Friday 2026-10-30), NEVER Monday morning
    $defaultDayCreate = wptRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'            => 'act_def_today_' . $runTag,
        'title'                => 'Torque & Angular Momentum Practice',
        'subject'              => 'Physics',
        'chapter'              => '08 Rotational Motion',
        'subtopic'             => 'Torque & Equilibrium',
        'objective'            => 'Solve 8 rotational equilibrium numericals cleanly',
        'completion_criterion' => '7/8 solved independently with free-body diagrams',
        'start_time'           => '16:00',
        'duration'             => 90,
        'source'               => 'manual',
    ]);
    wptOk(
        in_array($defaultDayCreate['status'], [200, 201], true)
        && (($defaultDayCreate['data']['task']['scheduled_date'] ?? '') === '2026-10-30')
        && (($defaultDayCreate['data']['task']['start_time'] ?? '') === '16:00'),
        'Task created without explicit date defaults to student current date (Friday 2026-10-30), never Monday morning'
    );
    $task1Id = (string) ($defaultDayCreate['data']['task']['id'] ?? '');

    // Adding from Saturday day column (2026-10-31) preselects and schedules on Saturday 2026-10-31
    $satColCreate = wptRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'            => 'act_sat_col_' . $runTag,
        'date'                 => '2026-10-31',
        'title'                => 'Chemical Bonding VSEPR Drill',
        'subject'              => 'Chemistry',
        'chapter'              => '04 Chemical Bonding and Molecular Structure',
        'objective'            => 'Practice hybridization & lone-pair geometry exceptions',
        'completion_criterion' => 'Complete 15 VSEPR structure cards without notes',
        'duration'             => 45, // Flexible (no start_time)
    ]);
    wptOk(
        in_array($satColCreate['status'], [200, 201], true)
        && (($satColCreate['data']['task']['scheduled_date'] ?? '') === '2026-10-31')
        && empty($satColCreate['data']['task']['is_timed']),
        'Adding from Saturday day column schedules directly on Saturday 2026-10-31'
    );
    $satTaskId = (string) ($satColCreate['data']['task']['id'] ?? '');

    // -------------------------------------------------------------------------
    // SECTION 4: Honest Time & Capacity (All 6 Measures Separate)
    // -------------------------------------------------------------------------
    echo "\n--- Section 4: Honest Time & Capacity (6 Separate Measures) ---\n";
    // Save 15.0h self-study budget (900m), 60m buffer, 28h open windows (4h/day 16:00-20:00 = 1680m),
    // and 4h fixed commitments (Coaching Tue & Thu 17:00-19:00 = 240m), excluded_from_budget = true
    $openWindows = [];
    foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $dn) {
        $openWindows[] = [
            'id'    => 'win_' . strtolower($dn),
            'day'   => $dn,
            'start' => '16:00',
            'end'   => '20:00',
            'label' => 'Evening study window',
        ];
    }
    $fixedCommitments = [
        [
            'id'       => 'fc_tue_coaching',
            'day'      => 'Tuesday',
            'start'    => '17:00',
            'end'      => '19:00',
            'title'    => 'Coaching · Batch A',
            'category' => 'Coaching',
        ],
        [
            'id'       => 'fc_thu_coaching',
            'day'      => 'Thursday',
            'start'    => '17:00',
            'end'      => '19:00',
            'title'    => 'Coaching · Batch A',
            'category' => 'Coaching',
        ],
    ];

    $availExcludedRes = wptRest('POST', '/refocus/weekly-planner/availability', [
        'weekly_availability_hours'        => 15.0,
        'buffer_minutes'                   => 60,
        'open_windows'                     => $openWindows,
        'fixed_commitments'                => $fixedCommitments,
        'commitments_excluded_from_budget' => true,
    ]);
    $astExcluded = $availExcludedRes['data']['planner_view']['capacity']['available_study_time'] ?? [];
    wptOk(
        $availExcludedRes['status'] === 200
        && (int) ($astExcluded['gross_minutes'] ?? 0) === 900
        && (int) ($astExcluded['open_window_minutes'] ?? 0) === 1680
        && (int) ($astExcluded['fixed_commitment_minutes'] ?? 0) === 240
        && !empty($astExcluded['commitments_excluded_from_budget'])
        && (int) ($astExcluded['net_minutes'] ?? 0) === 900
        && stripos((string) ($astExcluded['fixed_commitment_statement'] ?? ''), 'already excludes fixed commitments') !== false,
        'Open windows (28h=1680m) do NOT inflate 15h (900m) budget; fixed commitments (240m) with excluded=true are NOT deducted twice (net=900m)'
    );

    // Flip commitments_excluded_from_budget = false -> deducted once (900 - 240 = 660m)
    $availIncludedRes = wptRest('POST', '/refocus/weekly-planner/availability', [
        'weekly_availability_hours'        => 15.0,
        'buffer_minutes'                   => 60,
        'open_windows'                     => $openWindows,
        'fixed_commitments'                => $fixedCommitments,
        'commitments_excluded_from_budget' => false,
    ]);
    $astIncluded = $availIncludedRes['data']['planner_view']['capacity']['available_study_time'] ?? [];
    wptOk(
        $availIncludedRes['status'] === 200
        && empty($astIncluded['commitments_excluded_from_budget'])
        && (int) ($astIncluded['net_minutes'] ?? 0) === 660,
        'When commitments_excluded_from_budget=false, fixed commitments (240m) deduct once from 900m -> 660m net'
    );

    // Restore commitments_excluded_from_budget = true (900m net, 60m buffer)
    wptRest('POST', '/refocus/weekly-planner/availability', [
        'weekly_availability_hours'        => 15.0,
        'buffer_minutes'                   => 60,
        'open_windows'                     => $openWindows,
        'fixed_commitments'                => $fixedCommitments,
        'commitments_excluded_from_budget' => true,
    ]);

    // Add an UNSCHEDULED task (120m) and an UNTIMED scheduled task ("Duration needed")
    $unschedRes = wptRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'            => 'act_unsched_' . $runTag,
        'is_unscheduled'       => true,
        'title'                => 'Thermodynamics First Law Problem Set',
        'subject'              => 'Physics',
        'chapter'              => '11 Thermodynamics',
        'completion_criterion' => 'Solve 10 indicator diagram questions',
        'duration'             => 120,
    ]);
    $unschedId = (string) ($unschedRes['data']['task']['id'] ?? '');

    $untimedRes = wptRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'            => 'act_untimed_' . $runTag,
        'date'                 => '2026-10-31',
        'is_untimed'           => true,
        'title'                => 'Revise Binomial Theorem Formula Sheet',
        'subject'              => 'Mathematics',
        'chapter'              => '07 Binomial Theorem',
        'completion_criterion' => 'Write general term & middle term identities from memory',
    ]);
    $untimedTask = $untimedRes['data']['task'] ?? [];
    $untimedId = (string) ($untimedTask['id'] ?? '');

    wptOk(
        in_array($untimedRes['status'], [200, 201], true)
        && !empty($untimedTask['is_untimed'])
        && array_key_exists('duration', $untimedTask)
        && $untimedTask['duration'] === null
        && ($untimedTask['duration_formatted'] ?? '') === 'Duration needed',
        'Untimed task stores duration=null, is_untimed=true, and displays "Duration needed" (never fake 25m)'
    );

    // Complete task1 (90m) AND insert a real 50m (3000s) recorded Focus Block session
    $compRes = wptRest('POST', '/refocus/weekly-planner/task/complete', [
        'task_id'         => $task1Id,
        'date'            => '2026-10-30',
        'completion_note' => 'Solved 8/8 torque problems; sign convention solid.',
        'confirmed'       => true,
    ]);
    wptOk($compRes['status'] === 200, 'Self-reported completion recorded on 90m task');

    if ($wpdb->get_var("SHOW TABLES LIKE '{$p}cnm_focus_sessions'") === "{$p}cnm_focus_sessions") {
        $wpdb->insert($p . 'cnm_focus_sessions', [
            'student_id'        => $studentId,
            'session_uuid'      => wp_generate_uuid4(),
            'subject_id'        => 2,
            'objective'         => '[TaskID:' . $task1Id . '] Torque deep focus',
            'duration_seconds'  => 3000, // 50 minutes
            'completion_status' => 'completed',
            'started_at'        => '2026-10-30 16:00:00',
            'completed_at'      => '2026-10-30 16:50:00',
        ]);
    }

    // Check all 6 capacity measures:
    // Scheduled = 90m (task1) + 45m (satTask) + untimed (null) = 135m allocated
    // Unscheduled (120m) MUST NOT be in time_allocated.minutes!
    // Buffer = 60m -> Unallocated = 900 - 135 - 60 = 705m
    // Reported completed = 1 task (90m)
    // Recorded study time = 1 session (50m)
    // Bar label = "Time allocated", ratio = round(135 / 900 * 100, 2) = 15.0%
    $capVm = wptRest('GET', '/refocus/weekly-planner')['data']['planner_view']['capacity'] ?? [];
    wptOk(
        (int) ($capVm['available_study_time']['net_minutes'] ?? -1) === 900
        && (int) ($capVm['time_allocated']['minutes'] ?? -1) === 135
        && (int) ($capVm['unscheduled_work']['known_minutes'] ?? -1) === 120
        && (int) ($capVm['buffer']['minutes'] ?? -1) === 60
        && (int) ($capVm['unallocated_time']['minutes'] ?? -1) === 705
        && (int) ($capVm['reported_completed']['completed_blocks_count'] ?? -1) === 1
        && (int) ($capVm['reported_completed']['completed_minutes'] ?? -1) === 90
        && (int) ($capVm['recorded_study_time']['minutes'] ?? -1) === 50
        && (int) ($capVm['recorded_study_time']['sessions_count'] ?? -1) === 1
        && (int) ($capVm['time_allocated']['untimed_blocks_count'] ?? -1) === 1
        && ($capVm['time_allocated']['bar_label'] ?? '') === 'Time allocated'
        && abs((float) ($capVm['time_allocated']['bar_fill_pct'] ?? -1) - 15.0) < 0.05,
        'All 6 capacity measures kept separate (900m avail, 135m allocated excluding 120m unscheduled, 60m buffer, 705m unallocated, 1/90m reported, 50m recorded, 1 untimed, 15.0% "Time allocated" bar)'
    );

    // Test overallocation warning when budget is lowered below (allocated + buffer)
    $overAvailRes = wptRest('POST', '/refocus/weekly-planner/availability', [
        'weekly_availability_hours'        => 2.0, // 120m < 135m + 60m (195m)
        'buffer_minutes'                   => 60,
        'open_windows'                     => $openWindows,
        'fixed_commitments'                => $fixedCommitments,
        'commitments_excluded_from_budget' => true,
    ]);
    $overCap = $overAvailRes['data']['planner_view']['capacity'] ?? [];
    wptOk(
        !empty($overCap['unallocated_time']['is_overallocated'])
        && (int) ($overCap['unallocated_time']['overallocated_minutes'] ?? 0) === 75
        && (int) ($overCap['unallocated_time']['minutes'] ?? -1) === 0
        && abs((float) ($overCap['time_allocated']['bar_fill_pct'] ?? 0) - 100.0) < 0.01,
        'Overallocation detected honestly (135m allocated + 60m buffer vs 120m budget -> 75m overallocated, bar capped at 100%)'
    );

    // Restore 15.0h availability
    wptRest('POST', '/refocus/weekly-planner/availability', [
        'weekly_availability_hours'        => 15.0,
        'buffer_minutes'                   => 60,
        'open_windows'                     => $openWindows,
        'fixed_commitments'                => $fixedCommitments,
        'commitments_excluded_from_budget' => true,
    ]);

    // -------------------------------------------------------------------------
    // SECTION 5: Calendar Scale Accuracy, Overlaps & Availability Conflicts
    // -------------------------------------------------------------------------
    echo "\n--- Section 5: Calendar Scale Accuracy, Overlaps & Window Conflicts ---\n";
    // Schedule an overlapping Friday task at 17:00-18:00 (overlaps task1 16:00-17:30)
    $overlapCreate = wptRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'            => 'act_overlap_fri_' . $runTag,
        'date'                 => '2026-10-30',
        'title'                => 'Overlap Check: Rolling Motion',
        'subject'              => 'Physics',
        'chapter'              => '08 Rotational Motion',
        'completion_criterion' => 'Solve 4 rolling-without-slipping problems',
        'start_time'           => '17:00',
        'duration'             => 60,
    ]);
    $overlapFriId = (string) ($overlapCreate['data']['task']['id'] ?? '');

    // Schedule a task on Thursday 2026-10-29 at 17:30-18:30 (overlaps Fixed Commitment Coaching 17:00-19:00)
    $fixedOverlapCreate = wptRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'            => 'act_overlap_fixed_' . $runTag,
        'date'                 => '2026-10-29',
        'title'                => 'Conflict With Coaching Check',
        'subject'              => 'Mathematics',
        'chapter'              => '05 Complex Numbers',
        'completion_criterion' => 'Solve 5 Argand plane problems',
        'start_time'           => '17:30',
        'duration'             => 60,
    ]);
    $fixedOverlapId = (string) ($fixedOverlapCreate['data']['task']['id'] ?? '');

    // Schedule a task outside open windows on Friday 2026-10-30 at 21:00-22:00 (open window is 16:00-20:00)
    $outsideWinCreate = wptRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'            => 'act_outside_win_' . $runTag,
        'date'                 => '2026-10-30',
        'title'                => 'Late Night Revision Outside Window',
        'subject'              => 'Chemistry',
        'chapter'              => '04 Chemical Bonding and Molecular Structure',
        'completion_criterion' => 'Review MOT bond order table',
        'start_time'           => '21:00',
        'duration'             => 60,
    ]);
    $outsideWinId = (string) ($outsideWinCreate['data']['task']['id'] ?? '');

    $calVm = wptRest('GET', '/refocus/weekly-planner')['data']['planner_view'] ?? [];
    $grid = $calVm['calendar_grid'] ?? [];
    $pxPerMin = (float) ($grid['px_per_minute'] ?? 0);
    $gridStartMin = (int) ($grid['start_minutes'] ?? 360);

    $friDay = null;
    $thuDay = null;
    foreach (($calVm['week_days'] ?? []) as $dCol) {
        if (($dCol['date'] ?? '') === '2026-10-30') {
            $friDay = $dCol;
        }
        if (($dCol['date'] ?? '') === '2026-10-29') {
            $thuDay = $dCol;
        }
    }

    $t1Cal = null;
    $ovCal = null;
    $outCal = null;
    foreach (($friDay['timed_blocks'] ?? []) as $tt) {
        if (($tt['id'] ?? '') === $task1Id) {
            $t1Cal = $tt;
        }
        if (($tt['id'] ?? '') === $overlapFriId) {
            $ovCal = $tt;
        }
        if (($tt['id'] ?? '') === $outsideWinId) {
            $outCal = $tt;
        }
    }

    $thuFixedTask = null;
    foreach (($thuDay['timed_blocks'] ?? []) as $tt) {
        if (($tt['id'] ?? '') === $fixedOverlapId) {
            $thuFixedTask = $tt;
        }
    }

    wptOk(
        abs($pxPerMin - 1.5) < 0.001
        && $t1Cal !== null && $ovCal !== null
        && ($t1Cal['start_time'] ?? '') === '16:00'
        && ($ovCal['start_time'] ?? '') === '17:00'
        && abs((float) ($t1Cal['top_px'] ?? -1) - ((960 - $gridStartMin) * 1.5)) < 0.1
        && abs((float) ($t1Cal['height_px'] ?? -1) - (90 * 1.5)) < 0.1
        && abs((float) ($ovCal['top_px'] ?? -1) - ((1020 - $gridStartMin) * 1.5)) < 0.1
        && abs((float) ($ovCal['height_px'] ?? -1) - (60 * 1.5)) < 0.1,
        'Timed blocks derive exact top_px and height_px from start_time & duration on unified 1.5px/min scale without silently shifting overlapping tasks'
    );

    wptOk(
        !empty($t1Cal['has_overlap_conflict'])
        && !empty($ovCal['has_overlap_conflict'])
        && (int) ($t1Cal['lane_count'] ?? 1) === 2
        && (int) ($ovCal['lane_count'] ?? 1) === 2
        && (int) ($t1Cal['lane_index'] ?? -1) !== (int) ($ovCal['lane_index'] ?? -1),
        'Overlapping study blocks are flagged with has_overlap_conflict=true and placed in distinct side-by-side lanes'
    );

    wptOk(
        !empty($thuDay['fixed_commitments'])
        && !empty($thuDay['fixed_commitments'][0]['is_fixed'])
        && $thuFixedTask !== null
        && !empty($thuFixedTask['has_overlap_conflict'])
        && stripos(implode(', ', $thuFixedTask['overlap_reasons'] ?? []), 'Overlaps fixed commitment') !== false,
        'Fixed commitment blocks its window visibly and flags overlap conflict when a study block overlaps it'
    );

    wptOk(
        $outCal !== null
        && !empty($outCal['has_window_conflict'])
        && empty($t1Cal['has_window_conflict']),
        'Task outside 16:00-20:00 open window flags has_window_conflict=true while task inside window has no window conflict'
    );

    // Clean up extra conflict-check tasks so subsequent journey assertions remain focused
    wptRest('POST', '/refocus/weekly-planner/task/remove', ['task_id' => $overlapFriId, 'mode' => 'delete']);
    wptRest('POST', '/refocus/weekly-planner/task/remove', ['task_id' => $fixedOverlapId, 'mode' => 'delete']);
    wptRest('POST', '/refocus/weekly-planner/task/remove', ['task_id' => $outsideWinId, 'mode' => 'delete']);

    // -------------------------------------------------------------------------
    // SECTION 6: Main Connected Journey
    // Blueprint task -> Weekly Planner -> edit/move -> reload -> Daily Missions -> Focus Block handoff
    // -------------------------------------------------------------------------
    echo "\n--- Section 6: Main Connected Journey (Blueprint -> Weekly Planner -> Daily Missions -> Focus Block) ---\n";
    $bpTaskPayload = [
        'task_id'              => 'bp_task_main_' . $runTag,
        'planned_date'         => '2026-10-31',
        'day_name'             => 'Saturday',
        'slot'                 => 'Morning',
        'subject'              => 'Physics',
        'chapter'              => '08 Rotational Motion',
        'task_type'            => 'Concept repair',
        'objective'            => 'Derive parallel-axis theorem and apply to rod & disc',
        'estimated_minutes'    => 60,
        'completion_criterion' => 'Write full parallel-axis derivation without notes + 3 examples',
        'priority_reason'      => 'Phase 1 Priority · Rated C in Rank Snapshot',
        'origin'               => 'blueprint',
    ];
    $pubRes = $bpService->publishToPlanner($studentId, [$bpTaskPayload]);
    wptOk(!empty($pubRes['success']) && (int) ($pubRes['published_tasks_count'] ?? 0) === 1, 'Published selected task from 90-Day Blueprint into canonical power_planner');

    // Verify Blueprint task appears ONCE in Weekly Planner with source "90-Day Blueprint" and clean notes
    $vmAfterBp = wptRest('GET', '/refocus/weekly-planner')['data']['planner_view'] ?? [];
    $bpMatches = [];
    foreach (($vmAfterBp['week_days'] ?? []) as $dCol) {
        foreach (array_merge($dCol['timed_blocks'] ?? [], $dCol['flexible_blocks'] ?? []) as $t) {
            if (($t['blueprint_task_id'] ?? '') === $bpTaskPayload['task_id']) {
                $bpMatches[] = $t;
            }
        }
    }
    foreach (($vmAfterBp['unscheduled_tasks'] ?? []) as $ut) {
        if (($ut['blueprint_task_id'] ?? '') === $bpTaskPayload['task_id']) {
            $bpMatches[] = $ut;
        }
    }
    wptOk(
        count($bpMatches) === 1
        && ($bpMatches[0]['source'] ?? '') === 'blueprint'
        && ($bpMatches[0]['source_label'] ?? '') === '90-Day Blueprint'
        && strpos((string) ($bpMatches[0]['notes'] ?? ''), '[Blueprint:') === false,
        'Blueprint-selected work appears ONCE in Weekly Planner with source "90-Day Blueprint" and zero internal tag clutter'
    );
    $bpCanonicalId = (string) ($bpMatches[0]['id'] ?? '');

    // Edit & move Blueprint task to student's today (Friday 2026-10-30) at 18:15 for 75m with linked lesson
    $moveEditRes = wptRest('POST', '/refocus/weekly-planner/task/update', [
        'task_id'              => $bpCanonicalId,
        'current_date'         => '2026-10-31',
        'new_date'             => '2026-10-30',
        'start_time'           => '18:15',
        'duration'             => 75,
        'title'                => 'Parallel-Axis Theorem Mastery',
        'subtopic'             => 'Moment of Inertia Theorems',
        'objective'            => 'Derive I = I_cm + Md^2 and solve 4 composite-body numericals',
        'completion_criterion' => 'Clean derivation without notes + 4/4 numericals verified',
        'source_id'            => $lessonId,
        'notes'                => 'Check Steiner theorem proof constraints.',
    ]);
    wptOk($moveEditRes['status'] === 200, 'Edited and moved Blueprint task in Weekly Planner to today (2026-10-30 18:15, 75m)');

    // Reload Weekly Planner and verify canonical ID, provenance, single occurrence, lesson link, and Focus Block handoff URL
    $vmReloaded = wptRest('GET', '/refocus/weekly-planner')['data']['planner_view'] ?? [];
    $reloadedMatches = [];
    foreach (($vmReloaded['week_days'] ?? []) as $dCol) {
        foreach (array_merge($dCol['timed_blocks'] ?? [], $dCol['flexible_blocks'] ?? []) as $t) {
            if (($t['id'] ?? '') === $bpCanonicalId) {
                $reloadedMatches[] = $t;
            }
        }
    }
    $reloadedBpTask = $reloadedMatches[0] ?? [];
    $lessonDests = array_values(array_filter(
        $reloadedBpTask['study_destinations'] ?? [],
        static fn($d) => ($d['kind'] ?? '') === 'lesson'
    ));
    $lessonDestUrl = (string) ($lessonDests[0]['url'] ?? '');

    wptOk(
        count($reloadedMatches) === 1
        && ($reloadedBpTask['scheduled_date'] ?? '') === '2026-10-30'
        && ($reloadedBpTask['start_time'] ?? '') === '18:15'
        && (int) ($reloadedBpTask['duration'] ?? 0) === 75
        && ($reloadedBpTask['blueprint_task_id'] ?? '') === $bpTaskPayload['task_id']
        && ($reloadedBpTask['objective'] ?? '') === 'Derive I = I_cm + Md^2 and solve 4 composite-body numericals'
        && strpos($lessonDestUrl, '/lesson/' . $lessonId) !== false
        && strpos($lessonDestUrl, 'return_to=weekly_planner') !== false
        && strpos((string) ($reloadedBpTask['focus_block_url'] ?? ''), 'focus_task_id=' . urlencode($bpCanonicalId)) !== false,
        'Reloaded Weekly Planner preserves canonical ID, Blueprint provenance, single occurrence, lesson link, and Focus Block URL'
    );

    // Verify Daily Missions reads the exact same dated task from power_planner
    $prevGet = $_GET;
    $_GET = [];
    ob_start();
    include dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/daily-missions.php';
    $dailyMissionsHtml = (string) ob_get_clean();
    $_GET = $prevGet;

    wptOk(
        strpos($dailyMissionsHtml, 'Parallel-Axis Theorem Mastery') !== false
        && strpos($dailyMissionsHtml, 'focus_task_id=' . urlencode($bpCanonicalId)) !== false,
        'Daily Missions page reads the exact moved task for student today (2026-10-30) and exposes Focus Block handoff'
    );

    // Verify Focus Block handoff retains canonical task_id and objective WITHOUT auto-starting timer
    $_GET = [
        'focus_task_id' => $bpCanonicalId,
        'return_to'     => 'weekly_planner',
    ];
    ob_start();
    include dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/focus-block.php';
    $focusBlockHtml = (string) ob_get_clean();
    $_GET = $prevGet;

    wptOk(
        strpos($focusBlockHtml, 'data-canonical-task-id="' . $bpCanonicalId . '"') !== false
        && strpos($focusBlockHtml, 'Derive I = I_cm + Md^2 and solve 4 composite-body numericals') !== false
        && strpos($focusBlockHtml, 'Back to Weekly Planner') !== false
        && strpos($focusBlockHtml, 'GET READY TO FOCUS') !== false,
        'Focus Block handoff retains canonical task ID & objective, links back to Weekly Planner, and stays idle without auto-starting timer'
    );

    // -------------------------------------------------------------------------
    // SECTION 7: Return to Unscheduled, Objective/Criterion Reset, Unfinished Earlier Work & Remove/Undo
    // -------------------------------------------------------------------------
    echo "\n--- Section 7: Unscheduled Round-Trip, Objective/Criterion Reset, Overdue & Undo ---\n";
    // Return Blueprint task to unscheduled, then reschedule back to Friday without duplicating
    $toUnschedRes = wptRest('POST', '/refocus/weekly-planner/task/update', [
        'task_id'             => $bpCanonicalId,
        'move_to_unscheduled' => true,
    ]);
    $vmUnsched = $toUnschedRes['data']['planner_view'] ?? [];
    $inUnschedTray = array_values(array_filter(
        $vmUnsched['unscheduled_tasks'] ?? [],
        static fn($t) => ($t['id'] ?? '') === $bpCanonicalId
    ));
    $stillInDays = 0;
    foreach (($vmUnsched['week_days'] ?? []) as $dCol) {
        foreach (array_merge($dCol['timed_blocks'] ?? [], $dCol['flexible_blocks'] ?? []) as $t) {
            if (($t['id'] ?? '') === $bpCanonicalId) {
                $stillInDays++;
            }
        }
    }
    wptOk(
        $toUnschedRes['status'] === 200 && count($inUnschedTray) === 1 && $stillInDays === 0,
        'Return to unscheduled moves task cleanly to unscheduled tray with zero dated duplicates'
    );

    $backToSchedRes = wptRest('POST', '/refocus/weekly-planner/task/update', [
        'task_id'    => $bpCanonicalId,
        'new_date'   => '2026-10-30',
        'start_time' => '18:15',
    ]);
    wptOk(
        $backToSchedRes['status'] === 200
        && (($backToSchedRes['data']['task']['scheduled_date'] ?? '') === '2026-10-30')
        && (($backToSchedRes['data']['task']['blueprint_task_id'] ?? '') === $bpTaskPayload['task_id']),
        'Rescheduling from unscheduled restores dated slot while preserving canonical ID and Blueprint provenance'
    );

    // Complete task, then change OBJECTIVE -> must reset completion while retaining old outcome in history
    wptRest('POST', '/refocus/weekly-planner/task/complete', [
        'task_id'         => $bpCanonicalId,
        'date'            => '2026-10-30',
        'completion_note' => 'First completion before objective change.',
        'confirmed'       => true,
    ]);
    $objChangeRes = wptRest('POST', '/refocus/weekly-planner/task/update', [
        'task_id'   => $bpCanonicalId,
        'objective' => 'Derive BOTH parallel-axis and perpendicular-axis theorems and solve 6 problems',
    ]);
    wptOk(
        $objChangeRes['status'] === 200
        && !empty($objChangeRes['data']['reset_completion'])
        && empty($objChangeRes['data']['task']['is_completed'])
        && count($objChangeRes['data']['task']['completion_history'] ?? []) >= 2,
        'Changing a completed task objective resets completion and retains previous outcome in completion_history'
    );

    // Complete again, then change COMPLETION CRITERION -> must also reset completion while retaining history
    wptRest('POST', '/refocus/weekly-planner/task/complete', [
        'task_id'         => $bpCanonicalId,
        'date'            => '2026-10-30',
        'completion_note' => 'Second completion before criterion change.',
        'confirmed'       => true,
    ]);
    $critChangeRes = wptRest('POST', '/refocus/weekly-planner/task/update', [
        'task_id'              => $bpCanonicalId,
        'completion_criterion' => 'Derive both theorems + solve 6/6 problems under 25 minutes',
    ]);
    wptOk(
        $critChangeRes['status'] === 200
        && !empty($critChangeRes['data']['reset_completion'])
        && empty($critChangeRes['data']['task']['is_completed'])
        && count($critChangeRes['data']['task']['completion_history'] ?? []) >= 4,
        'Changing a completed task completion_criterion resets completion and retains all prior outcomes in history'
    );

    // Unfinished work on an earlier date (Wednesday 2026-10-28 < Friday 2026-10-30) stays on 2026-10-28 without auto-rollover
    $pastTaskRes = wptRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'            => 'act_past_wed_' . $runTag,
        'date'                 => '2026-10-28',
        'title'                => 'Unfinished Wednesday Kinematics Set',
        'subject'              => 'Physics',
        'chapter'              => '03 Motion in a Plane',
        'completion_criterion' => 'Finish 10 projectile problems',
        'duration'             => 50,
    ]);
    $pastTaskId = (string) ($pastTaskRes['data']['task']['id'] ?? '');
    $vmWithPast = wptRest('GET', '/refocus/weekly-planner')['data']['planner_view'] ?? [];
    $unfinishedIds = array_column($vmWithPast['unfinished_earlier_tasks'] ?? [], 'id');
    $friIds = [];
    foreach (($vmWithPast['week_days'] ?? []) as $dCol) {
        if (($dCol['date'] ?? '') === '2026-10-30') {
            foreach (array_merge($dCol['timed_blocks'] ?? [], $dCol['flexible_blocks'] ?? []) as $t) {
                $friIds[] = $t['id'] ?? '';
            }
        }
    }
    wptOk(
        in_array($pastTaskId, $unfinishedIds, true) && !in_array($pastTaskId, $friIds, true),
        'Unfinished earlier task (2026-10-28) stays visible for deliberate rescheduling with ZERO automatic rollover to today'
    );

    // Remove & Undo (/task/remove + /task/restore) preserves canonical ID, provenance, and completion_history
    $removeRes = wptRest('POST', '/refocus/weekly-planner/task/remove', [
        'task_id' => $bpCanonicalId,
        'date'    => '2026-10-30',
        'action'  => 'delete',
    ]);
    $removedSnap = $removeRes['data']['removed_task_snapshot'] ?? null;
    wptOk($removeRes['status'] === 200 && is_array($removedSnap), 'Remove task returns removed_task_snapshot for Undo');

    $restoreRes = wptRest('POST', '/refocus/weekly-planner/task/restore', [
        'task_id'  => $bpCanonicalId,
        'snapshot' => $removedSnap,
    ]);
    $restoredTask = $restoreRes['data']['task'] ?? [];
    wptOk(
        $restoreRes['status'] === 200
        && ($restoredTask['id'] ?? '') === $bpCanonicalId
        && ($restoredTask['blueprint_task_id'] ?? '') === $bpTaskPayload['task_id']
        && count($restoredTask['completion_history'] ?? []) >= 4,
        'Undo (/task/restore) restores exact canonical task ID, Blueprint provenance, and completion_history'
    );

    // -------------------------------------------------------------------------
    // SECTION 8: Idempotent Retries, Concurrent Edits (409) & Outage Recovery (503)
    // -------------------------------------------------------------------------
    echo "\n--- Section 8: Idempotent Retries, Concurrent Edits (409) & Outage Recovery (503) ---\n";
    $dupActionId = 'act_idemp_retry_' . $runTag;
    $createFirst = wptRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'            => $dupActionId,
        'date'                 => '2026-10-31',
        'title'                => 'Idempotent Retry Verification Task',
        'subject'              => 'Mathematics',
        'chapter'              => '06 Quadratic Equations',
        'completion_criterion' => 'Solve 6 root-location problems',
        'duration'             => 40,
    ]);
    $createReplay = wptRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'            => $dupActionId,
        'date'                 => '2026-10-31',
        'title'                => 'Idempotent Retry Verification Task',
        'subject'              => 'Mathematics',
        'chapter'              => '06 Quadratic Equations',
        'completion_criterion' => 'Solve 6 root-location problems',
        'duration'             => 40,
    ]);
    wptOk(
        $createFirst['status'] === 201
        && $createReplay['status'] === 200
        && !empty($createReplay['data']['already_existed'])
        && ($createFirst['data']['task']['id'] ?? '') === ($createReplay['data']['task']['id'] ?? ''),
        'Retrying POST /task/create with identical action_id is idempotent (already_existed=true, zero duplicates)'
    );

    // Optimistic concurrency detection (stale expected_revision -> HTTP 409 without overwriting newer session)
    $latestRev = (int) ($createReplay['data']['revision'] ?? 1);
    $staleRevision = max(0, $latestRev - 1);
    $conflictUpdate = wptRest('POST', '/refocus/weekly-planner/task/update', [
        'task_id'           => $bpCanonicalId,
        'expected_revision' => $staleRevision,
        'title'             => 'Stale Session Title Should Not Overwrite',
    ]);
    $conflictAvail = wptRest('POST', '/refocus/weekly-planner/availability', [
        'expected_revision'         => $staleRevision,
        'weekly_availability_hours' => 99.0,
    ]);
    $checkAfterConflict = wptRest('GET', '/refocus/weekly-planner')['data']['planner_view'] ?? [];
    wptOk(
        $conflictUpdate['status'] === 409
        && (($conflictUpdate['data']['error_code'] ?? '') === 'revision_conflict')
        && (int) ($conflictUpdate['data']['current_revision'] ?? 0) === $latestRev
        && is_array($conflictUpdate['data']['planner_view'] ?? null)
        && $conflictAvail['status'] === 409
        && (int) ($checkAfterConflict['capacity']['available_study_time']['net_minutes'] ?? 0) === 900,
        'Stale expected_revision returns HTTP 409 revision_conflict with fresh planner_view and never overwrites newer session state'
    );

    // Simulated DB save/move outage -> HTTP 503 retryable=true with zero DB mutation, followed by clean retry
    $revBefore503 = (int) ($checkAfterConflict['revision'] ?? $latestRev);
    set_transient('cnm_test_wp_fail_' . $studentId, [
        'operation' => 'move',
        'remaining' => 1,
        'message'   => 'Simulated drag-move database timeout.',
    ], 60);
    $failedMove = wptRest('POST', '/refocus/weekly-planner/task/update', [
        'task_id'      => $bpCanonicalId,
        'is_drag_move' => true,
        'new_date'     => '2026-11-01',
        'start_time'   => '17:00',
    ]);
    $vmAfterFailedMove = wptRest('GET', '/refocus/weekly-planner')['data']['planner_view'] ?? [];
    wptOk(
        $failedMove['status'] === 503
        && !empty($failedMove['data']['retryable'])
        && (int) ($vmAfterFailedMove['revision'] ?? -1) === $revBefore503,
        'Failed drag-move returns HTTP 503 retryable=true and leaves confirmed DB revision & task slot untouched'
    );

    // Retry move after transient clears -> HTTP 200
    $retryMove = wptRest('POST', '/refocus/weekly-planner/task/update', [
        'task_id'      => $bpCanonicalId,
        'is_drag_move' => true,
        'new_date'     => '2026-11-01',
        'start_time'   => '17:00',
    ]);
    wptOk(
        $retryMove['status'] === 200
        && (($retryMove['data']['task']['scheduled_date'] ?? '') === '2026-11-01')
        && (($retryMove['data']['task']['start_time'] ?? '') === '17:00'),
        'Retrying drag-move succeeds cleanly (HTTP 200) once transient outage clears'
    );

    // -------------------------------------------------------------------------
    // SECTION 9: Linked Parent Read-Only & Privacy Filtering
    // -------------------------------------------------------------------------
    echo "\n--- Section 9: Linked Parent Read-Only Access & Privacy Filtering ---\n";
    wp_set_current_user($parentId);
    $parentGet = wptRest('GET', '/refocus/weekly-planner', ['student_id' => $studentId]);
    $pVm = $parentGet['data']['planner_view'] ?? [];

    $leakedPrivateFields = false;
    foreach (($pVm['week_days'] ?? []) as $dCol) {
        foreach (array_merge($dCol['timed_blocks'] ?? [], $dCol['flexible_blocks'] ?? []) as $t) {
            if (array_key_exists('completion_note', $t) || array_key_exists('completion_history', $t) || array_key_exists('notes', $t)) {
                $leakedPrivateFields = true;
            }
        }
    }
    foreach (($pVm['unscheduled_tasks'] ?? []) as $ut) {
        if (array_key_exists('completion_note', $ut) || array_key_exists('completion_history', $ut) || array_key_exists('notes', $ut)) {
            $leakedPrivateFields = true;
        }
    }
    $hasMentorSugForParent = false;
    foreach (($pVm['suggestions'] ?? []) as $sug) {
        if (($sug['source'] ?? '') === 'mentor') {
            $hasMentorSugForParent = true;
        }
    }

    wptOk(
        $parentGet['status'] === 200
        && empty($pVm['permissions']['can_edit'])
        && !empty($pVm['permissions']['is_parent_readonly'])
        && !$leakedPrivateFields
        && !$hasMentorSugForParent,
        'Linked parent GET /refocus/weekly-planner is read-only (can_edit=false) and strips completion_note, completion_history, notes, and mentor suggestions'
    );

    $pCreate   = wptRest('POST', '/refocus/weekly-planner/task/create', ['student_id' => $studentId, 'title' => 'Parent Blocked']);
    $pUpdate   = wptRest('POST', '/refocus/weekly-planner/task/update', ['student_id' => $studentId, 'task_id' => $bpCanonicalId, 'title' => 'Parent Blocked']);
    $pComplete = wptRest('POST', '/refocus/weekly-planner/task/complete', ['student_id' => $studentId, 'task_id' => $bpCanonicalId]);
    $pReopen   = wptRest('POST', '/refocus/weekly-planner/task/reopen', ['student_id' => $studentId, 'task_id' => $bpCanonicalId]);
    $pRemove   = wptRest('POST', '/refocus/weekly-planner/task/remove', ['student_id' => $studentId, 'task_id' => $bpCanonicalId]);
    $pRestore  = wptRest('POST', '/refocus/weekly-planner/task/restore', ['student_id' => $studentId, 'removed_task' => $removedSnap]);
    $pAvail    = wptRest('POST', '/refocus/weekly-planner/availability', ['student_id' => $studentId, 'weekly_availability_hours' => 10]);

    wptOk(
        $pCreate['status'] === 403
        && $pUpdate['status'] === 403
        && $pComplete['status'] === 403
        && $pReopen['status'] === 403
        && $pRemove['status'] === 403
        && $pRestore['status'] === 403
        && $pAvail['status'] === 403,
        'All 7 Weekly Planner write endpoints reject linked parent mutations with HTTP 403'
    );

    // -------------------------------------------------------------------------
    // SECTION 9B: Focused Correctness Repairs (Unset Availability, Cross-Midnight, Lost-Response Retry)
    // -------------------------------------------------------------------------
    echo "\n--- Section 9B: Focused Correctness Checks (Unset Availability, Cross-Midnight 23:30+60m, Lost-Response Retry) ---\n";

    // Focused Check 1: A student with NO availability creates a task; availability remains unset after save/reload
    $noAvailStuId = $makeUser('student', 'stu_no_avail');
    $entRepo->grantEntitlement($noAvailStuId, 'refocus', ['source' => 'wpt_test', 'is_unlimited' => true]);
    update_user_meta($noAvailStuId, 'cnm_student_entitlements', ['REFOCUS']);
    update_user_meta($noAvailStuId, 'cnm_test_simulated_now_iso', '2026-10-30T10:00:00+05:30');
    wp_set_current_user($noAvailStuId);

    $noAvailInitial = wptRest('GET', '/refocus/weekly-planner')['data']['planner_view'] ?? [];
    $noAvailInitialAst = $noAvailInitial['capacity']['available_study_time'] ?? [];
    wptOk(
        empty($noAvailInitialAst['is_set'])
        && (($noAvailInitialAst['label'] ?? '') === 'Not set')
        && array_key_exists('weekly_hours', $noAvailInitialAst)
        && $noAvailInitialAst['weekly_hours'] === null,
        'Focused Check 1a: Fresh student with no Blueprint or Planner availability starts with availability unset ("Not set")'
    );

    $noAvailCreateRes = wptRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'            => 'act_no_avail_create_' . $runTag,
        'date'                 => '2026-10-30',
        'title'                => 'Kinematics Relative Velocity Drill',
        'subject'              => 'Physics',
        'chapter'              => '03 Motion in a Plane',
        'objective'            => 'Solve 8 river-swimmer and rain-umbrella problems',
        'completion_criterion' => '7/8 solved independently without hints',
        'start_time'           => '16:00',
        'duration'             => 60,
    ]);
    $noAvailTaskId = (string) ($noAvailCreateRes['data']['task']['id'] ?? '');
    $noAvailVmAfterSave = $noAvailCreateRes['data']['planner_view'] ?? [];
    $noAvailVmAfterReload = wptRest('GET', '/refocus/weekly-planner')['data']['planner_view'] ?? [];
    $noAvailSaveAst = $noAvailVmAfterSave['capacity']['available_study_time'] ?? [];
    $noAvailReloadAst = $noAvailVmAfterReload['capacity']['available_study_time'] ?? [];
    $noAvailReloadUnalloc = $noAvailVmAfterReload['capacity']['unallocated_time'] ?? [];
    $noAvailRawRow = $toolRepo->getCurrentState($noAvailStuId, 'power_planner', 'default');
    $noAvailRawAssump = ($noAvailRawRow && is_array($noAvailRawRow->data_decoded))
        ? ($noAvailRawRow->data_decoded['assumptions'] ?? [])
        : [];

    wptOk(
        $noAvailCreateRes['status'] === 201
        && $noAvailTaskId !== ''
        && empty($noAvailSaveAst['is_set'])
        && (($noAvailSaveAst['label'] ?? '') === 'Not set')
        && array_key_exists('weekly_hours', $noAvailSaveAst)
        && $noAvailSaveAst['weekly_hours'] === null
        && empty($noAvailReloadAst['is_set'])
        && (($noAvailReloadAst['label'] ?? '') === 'Not set')
        && array_key_exists('weekly_hours', $noAvailReloadAst)
        && $noAvailReloadAst['weekly_hours'] === null
        && array_key_exists('minutes', $noAvailReloadUnalloc)
        && $noAvailReloadUnalloc['minutes'] === null
        && (($noAvailReloadUnalloc['label'] ?? '') === '—')
        && (int) ($noAvailVmAfterReload['capacity']['time_allocated']['minutes'] ?? -1) === 60
        && (!array_key_exists('weekly_availability_hours', $noAvailRawAssump) || $noAvailRawAssump['weekly_availability_hours'] === null),
        'Focused Check 1b: Student with no availability creates a task -> availability remains unset ("Not set", weekly_hours=null) after save and after reload'
    );

    // Edit & complete task on no-availability student + save fixed commitment without budget -> availability STILL unset
    wptRest('POST', '/refocus/weekly-planner/task/update', [
        'task_id'   => $noAvailTaskId,
        'objective' => 'Solve 10 river-swimmer and projectile problems',
    ]);
    wptRest('POST', '/refocus/weekly-planner/task/complete', [
        'task_id'         => $noAvailTaskId,
        'date'            => '2026-10-30',
        'completion_note' => 'Completed 9/10 cleanly.',
        'confirmed'       => true,
    ]);
    $noAvailCommitOnly = wptRest('POST', '/refocus/weekly-planner/availability', [
        'weekly_availability_hours' => null,
        'buffer_minutes'            => 0,
        'fixed_commitments'         => [
            [
                'title'      => 'School Lab Practical',
                'recurrence' => 'weekly',
                'days'       => ['Friday'],
                'start_time' => '10:00',
                'end_time'   => '12:00',
            ],
        ],
    ]);
    $noAvailReload2 = wptRest('GET', '/refocus/weekly-planner')['data']['planner_view'] ?? [];
    $noAvailReload2Settings = $noAvailReload2['availability_settings'] ?? [];
    wptOk(
        $noAvailCommitOnly['status'] === 200
        && empty($noAvailReload2['capacity']['available_study_time']['is_set'])
        && (($noAvailReload2['capacity']['available_study_time']['label'] ?? '') === 'Not set')
        && array_key_exists('weekly_hours', $noAvailReload2Settings)
        && $noAvailReload2Settings['weekly_hours'] === null,
        'Focused Check 1c: Subsequent task edit, completion, and commitment-only save also keep unset availability as "Not set"'
    );

    // Focused Check 2: A 23:30 task lasting 60 minutes is rejected clearly before saving (create, move/update, & duration expansion)
    $revBeforeMidnightCheck = (int) ($noAvailReload2['revision'] ?? 0);
    $crossMidnightCreate = wptRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'  => 'act_2330_60m_' . $runTag,
        'date'       => '2026-10-30',
        'title'      => 'Late Night Cross-Midnight Block',
        'subject'    => 'Physics',
        'start_time' => '23:30',
        'duration'   => 60,
    ]);
    $crossMidnightMove = wptRest('POST', '/refocus/weekly-planner/task/update', [
        'task_id'    => $noAvailTaskId,
        'new_date'   => '2026-10-30',
        'start_time' => '23:30',
    ]);
    $revAfterRejectedMidnight = (int) (wptRest('GET', '/refocus/weekly-planner')['data']['planner_view']['revision'] ?? -1);

    wptOk(
        $crossMidnightCreate['status'] === 400
        && (($crossMidnightCreate['data']['error_code'] ?? '') === 'validation_error')
        && stripos((string) ($crossMidnightCreate['data']['error'] ?? ''), 'cannot cross midnight') !== false
        && $crossMidnightMove['status'] === 400
        && (($crossMidnightMove['data']['error_code'] ?? '') === 'validation_error')
        && stripos((string) ($crossMidnightMove['data']['error'] ?? ''), 'cannot cross midnight') !== false
        && $revAfterRejectedMidnight === $revBeforeMidnightCheck,
        'Focused Check 2a: 23:30 task lasting 60 minutes is rejected clearly with HTTP 400 validation_error before saving (both create and move/update, zero DB mutation)'
    );

    // Valid same-day 24:00 boundary tasks (23:30 for 30m and 23:00 for 60m) succeed, while expanding 23:30 from 30m -> 60m is rejected
    $valid2330For30 = wptRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'  => 'act_2330_30m_ok_' . $runTag,
        'date'       => '2026-10-30',
        'title'      => 'Valid 23:30 to 24:00 Quick Recall',
        'subject'    => 'Chemistry',
        'start_time' => '23:30',
        'duration'   => 30,
    ]);
    $valid2330Id = (string) ($valid2330For30['data']['task']['id'] ?? '');
    $expand2330To60 = wptRest('POST', '/refocus/weekly-planner/task/update', [
        'task_id'  => $valid2330Id,
        'duration' => 60,
    ]);
    $valid2300For60 = wptRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'  => 'act_2300_60m_ok_' . $runTag,
        'date'       => '2026-10-31',
        'title'      => 'Valid 23:00 to 24:00 Hour Block',
        'subject'    => 'Mathematics',
        'start_time' => '23:00',
        'duration'   => 60,
    ]);
    wptOk(
        $valid2330For30['status'] === 201
        && (($valid2330For30['data']['task']['end_time'] ?? '') === '24:00')
        && (int) ($valid2330For30['data']['task']['end_minutes'] ?? 0) === 1440
        && $expand2330To60['status'] === 400
        && stripos((string) ($expand2330To60['data']['error'] ?? ''), 'cannot cross midnight') !== false
        && $valid2300For60['status'] === 201
        && (($valid2300For60['data']['task']['end_time'] ?? '') === '24:00'),
        'Focused Check 2b: Same-day 24:00 boundary blocks (23:30+30m, 23:00+60m) save accurately, while expanding 23:30 task duration to 60m is rejected with HTTP 400'
    );

    // Focused Check 3: Create commits, response is lost -> changed draft retry rejected with 409 (never pretending edits saved); unchanged retry creates strictly 1 task
    $revBeforeLostCreate = (int) (wptRest('GET', '/refocus/weekly-planner')['data']['planner_view']['revision'] ?? 0);
    $lostRespActionId = 'act_lost_resp_' . $runTag;
    $originalDraftPayload = [
        'action_id'            => $lostRespActionId,
        'expected_revision'    => $revBeforeLostCreate,
        'date'                 => '2026-10-31',
        'title'                => 'Original Wave Optics YDSE Block',
        'subject'              => 'Physics',
        'chapter'              => '10 Wave Optics',
        'objective'            => 'Derive fringe width and path-difference conditions',
        'completion_criterion' => 'Solve 6 YDSE numericals without notes',
        'start_time'           => '18:00',
        'duration'             => 45,
    ];

    set_transient('cnm_test_wp_fail_' . $noAvailStuId, [
        'operation' => 'create_post_commit',
        'remaining' => 1,
        'message'   => 'Simulated connection drop after create committed.',
    ], 60);
    $lostCreateHttpRes = wptRest('POST', '/refocus/weekly-planner/task/create', $originalDraftPayload);

    // Count how many blocks carry $lostRespActionId in raw DB right after post-commit 503
    $countBlocksForAction = static function (int $uid, string $aid) use ($toolRepo): array {
        $stRow = $toolRepo->getCurrentState($uid, 'power_planner', 'default');
        $dec = ($stRow && is_array($stRow->data_decoded)) ? $stRow->data_decoded : [];
        $matches = [];
        foreach (($dec['planner'] ?? []) as $dKey => $dObj) {
            foreach (($dObj['blocks'] ?? []) as $b) {
                if (is_array($b) && ($b['action_id'] ?? '') === $aid) {
                    $b['_date'] = $dKey;
                    $matches[] = $b;
                }
            }
        }
        foreach (($dec['unscheduled'] ?? []) as $ub) {
            if (is_array($ub) && ($ub['action_id'] ?? '') === $aid) {
                $ub['_date'] = null;
                $matches[] = $ub;
            }
        }
        return $matches;
    };

    $committedAfterDrop = $countBlocksForAction($noAvailStuId, $lostRespActionId);
    wptOk(
        $lostCreateHttpRes['status'] === 503
        && count($committedAfterDrop) === 1
        && (($committedAfterDrop[0]['title'] ?? '') === 'Original Wave Optics YDSE Block'),
        'Focused Check 3a: Simulated post-commit lost response returned HTTP 503 after committing original task once in canonical power_planner'
    );

    // Changed draft + retry with same action_id (both with original expected_revision AND refreshed expected_revision)
    $modifiedDraftStaleRev = array_merge($originalDraftPayload, [
        'title'    => 'Modified Wave Optics & Diffraction Block',
        'duration' => 60,
    ]);
    $modifiedRetryRes1 = wptRest('POST', '/refocus/weekly-planner/task/create', $modifiedDraftStaleRev);

    $modifiedDraftFreshRev = array_merge($originalDraftPayload, [
        'expected_revision' => $revBeforeLostCreate + 1,
        'objective'         => 'Modified objective: include Fraunhofer single-slit diffraction minima',
    ]);
    $modifiedRetryRes2 = wptRest('POST', '/refocus/weekly-planner/task/create', $modifiedDraftFreshRev);

    $committedAfterModifiedRetries = $countBlocksForAction($noAvailStuId, $lostRespActionId);
    wptOk(
        $modifiedRetryRes1['status'] === 409
        && (($modifiedRetryRes1['data']['error_code'] ?? '') === 'create_already_committed_modified_draft')
        && (($modifiedRetryRes1['data']['committed_task']['title'] ?? '') === 'Original Wave Optics YDSE Block')
        && $modifiedRetryRes2['status'] === 409
        && (($modifiedRetryRes2['data']['error_code'] ?? '') === 'create_already_committed_modified_draft')
        && count($committedAfterModifiedRetries) === 1
        && (($committedAfterModifiedRetries[0]['title'] ?? '') === 'Original Wave Optics YDSE Block')
        && (int) ($committedAfterModifiedRetries[0]['duration'] ?? 0) === 45,
        'Focused Check 3b: Changing the draft and retrying with the same action_id returns HTTP 409 create_already_committed_modified_draft (never silently returning HTTP 200 as though edits were saved, and creating zero duplicate tasks)'
    );

    // Retrying the UNCHANGED request (even with original pre-commit expected_revision) returns HTTP 200 idempotently and keeps strictly 1 task
    $unchangedRetryRes = wptRest('POST', '/refocus/weekly-planner/task/create', $originalDraftPayload);
    $committedAfterUnchangedRetry = $countBlocksForAction($noAvailStuId, $lostRespActionId);
    wptOk(
        $unchangedRetryRes['status'] === 200
        && !empty($unchangedRetryRes['data']['already_existed'])
        && (($unchangedRetryRes['data']['task']['id'] ?? '') === ($committedAfterDrop[0]['id'] ?? ''))
        && (($unchangedRetryRes['data']['task']['title'] ?? '') === 'Original Wave Optics YDSE Block')
        && count($committedAfterUnchangedRetry) === 1,
        'Focused Check 3c: Retrying the unchanged create request returns HTTP 200 (already_existed=true) and keeps strictly 1 task in canonical power_planner'
    );

} finally {
    echo "\n--- Section 10: Guaranteed Fixture Cleanup & Post-Run Invariant Verification ---\n";
    wp_set_current_user(0);

    foreach ($createdLessonIds as $lid) {
        delete_option("cnm_lesson_meta_{$lid}");
        $wpdb->delete($p . 'cnm_course_lessons', ['id' => $lid]);
    }
    foreach ($createdCourseIds as $cid) {
        $wpdb->delete($p . 'cnm_courses', ['id' => $cid]);
    }
    foreach ($createdUsers as $uid) {
        wptCleanupUser($wpdb, $p, (int) $uid);
    }
}

wptVerifyProtectedInvariants('POST-CLEANUP');

$leftoverFixtures = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = 'cnm_is_test_fixture' AND meta_value = '1'");
wptOk($leftoverFixtures === 0, "Zero disposable fixture users remain after cleanup (actual={$leftoverFixtures})");

echo "\n=================================================================\n";
echo "SUMMARY: {$passed} passed, {$failed} failed\n";
echo "=================================================================\n";

exit($failed > 0 ? 1 : 0);
