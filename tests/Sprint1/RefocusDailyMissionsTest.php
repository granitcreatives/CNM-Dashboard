<?php
declare(strict_types=1);

/**
 * REFOCUS Daily Missions v1 — Comprehensive Backend Acceptance & Integration Suite
 *
 * Covers all 10 required Section 11 verification areas with disposable fixtures:
 * 1. Correct student date, configured timezone, never defaulting to Monday, & midnight rollover without auto-moving overdue work
 * 2. Weekly Planner <-> Daily Missions canonical task identity, provenance, & two-way live updates (single power_planner/default store)
 * 3. First-task creation with unknown availability ("Availability not set" preserved), untimed honesty, & cross-midnight rejection
 * 4. Destination actions (Open lesson + Study in a Focus Block, Open practice, Start test, Open revision, missing-destination honesty) & activity opening without false completion
 * 5. Mission -> Focus Block handoff linkage, deduplicated recorded session time vs manual study time, & timer end never auto-completing
 * 6. Record outcome (Completed, Partially completed + remaining-work scheduling without workload duplication, Blocked, Couldn't start) & objective-change reset
 * 7. Completion, reopening, Win Vault, XP (XPPolicy::DAILY_MISSION = 150) & streak idempotency (zero double awards, zero GET DB writes, zero fabricated academic results)
 * 8. Failed saves (503), post-commit lost responses, unchanged retry (200) vs modified-draft reconciliation (409), concurrent revision conflict (409), & Remove + Undo
 * 9. Ownership (401/403), REFOCUS entitlement (403), & linked Parent read-only access preserving privacy boundaries
 * 10. All Section 9 empty, partial-setup, ratings-no-plan, day-empty, all-completed, and 503 unavailable states
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Services\Refocus\DailyMissionsService;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\App\Services\Refocus\WeeklyPlannerService;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController;
use CNM\Dashboard\Modules\Refocus\Database\FocusSessionRepository;
use CNM\Dashboard\Services\XPPolicy;
use CNM\Dashboard\Services\XPService;

global $wpdb;
$p = $wpdb->prefix;
$passed = 0;
$failed = 0;

function dmtOk(bool $cond, string $label): void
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
function dmtRest(string $method, string $route, array $params = [], string $ns = '/cnm-dashboard/v1'): array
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

function dmtVerifyProtectedInvariants(string $stage): void
{
    global $wpdb, $p;

    $score167 = $wpdb->get_var("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167");
    dmtOk($score167 !== null && abs((float) $score167 - 175.0) < 0.01, "[{$stage}] Protected invariant: student 96 score_id=167 == 175.00");

    $states96 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    dmtOk($states96 === 17, "[{$stage}] Protected invariant: student 96 tool_states count == 17 (actual={$states96})");

    $row60Json = (string) $wpdb->get_var("SELECT data FROM {$p}cnm_universal_tool_states WHERE id = 60 AND student_id = 96 AND tool_type = 'rank_snapshot'");
    $row60 = json_decode($row60Json, true);
    dmtOk(
        is_array($row60) && (($row60['grades']['db911cab1a368af1317bd2453ecdfa42'] ?? '') === 'C'),
        "[{$stage}] Protected invariant: student 96 rank_snapshot Row #60 preserved"
    );

    $row24 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE id = 24 AND student_id = 95");
    dmtOk($row24 === 1, "[{$stage}] Protected invariant: student 95 tool_state id=24 intact");

    $revRows = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
    dmtOk($revRows === 2, "[{$stage}] Protected invariant: review_history rows (336, 337) intact");
}

function dmtCleanupUser(\wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0 || in_array($uid, [95, 96], true)) {
        return;
    }
    delete_transient('cnm_test_dm_fail_' . $uid);
    delete_transient('cnm_test_wp_fail_' . $uid);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['student_id' => $uid]);

    foreach ([
        'cnm_universal_tool_states',
        'cnm_universal_tool_history',
        'cnm_entitlements',
        'cnm_focus_sessions',
        'cnm_focus_sessions_active',
        'cnm_mock_autopsy_items',
        'cnm_review_items',
        'cnm_review_history',
        'cnm_rank_snapshot_actions',
        'cnm_daily_missions',
        'cnm_win_vault',
        'cnm_xp_transactions',
        'cnm_streaks',
        'cnm_test_scores',
    ] as $tbl) {
        $fullTbl = $p . $tbl;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTbl)) === $fullTbl) {
            $wpdb->delete($fullTbl, ['student_id' => $uid]);
        }
    }
    wp_delete_user($uid);
}

echo "=================================================================\n";
echo "REFOCUS DAILY MISSIONS V1 — BACKEND ACCEPTANCE & JOURNEY SUITE\n";
echo "=================================================================\n\n";

rest_get_server();
FocusSessionRepository::ensureFocusSessionTablesSchema($wpdb);
DashboardController::ensureWinVaultTableSchema($wpdb);

dmtVerifyProtectedInvariants('PRE-RUN');

$createdUsers = [];
$createdCourseIds = [];
$createdLessonIds = [];
$runTag = 'dmv1_' . time() . '_' . wp_rand(1000, 9999);

$makeUser = static function (string $role, string $label, string $tz = 'Asia/Kolkata', string $exam = 'JEE') use (&$createdUsers, $runTag): int {
    if (!get_role($role)) {
        add_role($role, ucfirst($role), ['read' => true]);
    }
    $login = $label . '_' . $runTag;
    $uid = wp_insert_user([
        'user_login'   => $login,
        'user_pass'    => wp_generate_password(20, true),
        'user_email'   => $login . '@example.local',
        'display_name' => ucfirst($label) . ' DailyMissions Fixture',
        'role'         => $role,
    ]);
    if (is_wp_error($uid)) {
        throw new RuntimeException('Failed to create fixture user: ' . $uid->get_error_message());
    }
    $uid = (int) $uid;
    $createdUsers[] = $uid;
    update_user_meta($uid, 'cnm_is_test_fixture', '1');
    update_user_meta($uid, 'cnm_onboarding_completed', '1');
    update_user_meta($uid, 'cnm_timezone', $tz);
    if ($role === 'student') {
        update_user_meta($uid, 'cnm_target_exam', $exam);
        update_user_meta($uid, 'cnm_class', 'Class 12');
        update_user_meta($uid, 'cnm_academic_class', '12');
    }
    return $uid;
};

try {
    $entRepo     = new EntitlementRepository($wpdb);
    $toolRepo    = new UniversalToolRepository();
    $planSvc     = new PlanJourneyService($toolRepo);
    $wpSvc       = new WeeklyPlannerService($planSvc);
    $dmSvc       = new DailyMissionsService($planSvc, $toolRepo);
    $xpSvc       = new XPService();

    // Create disposable fixture users
    $studentMain      = $makeUser('student', 'dm_main', 'Asia/Kolkata');
    $studentAuckland  = $makeUser('student', 'dm_auckland', 'Pacific/Auckland');
    $studentLA        = $makeUser('student', 'dm_la', 'America/Los_Angeles');
    $studentForeign   = $makeUser('student', 'dm_foreign', 'Asia/Kolkata');
    $studentNoEnt     = $makeUser('student', 'dm_noent', 'Asia/Kolkata');
    $studentStates    = $makeUser('student', 'dm_states', 'Asia/Kolkata');
    $parentLinked     = $makeUser('parent', 'dm_parent_linked', 'Asia/Kolkata');
    $parentUnlinked   = $makeUser('parent', 'dm_parent_unlinked', 'Asia/Kolkata');

    // Grant REFOCUS entitlement to entitled students; grant RECONNECT course access only to $studentMain
    foreach ([$studentMain, $studentAuckland, $studentLA, $studentForeign, $studentStates] as $sid) {
        $entRepo->grantEntitlement($sid, 'refocus', ['source' => 'dmt_test', 'is_unlimited' => true]);
        update_user_meta($sid, 'cnm_student_entitlements', ['REFOCUS']);
    }
    $entRepo->grantEntitlement($studentMain, 'reconnect', ['source' => 'dmt_test', 'is_unlimited' => true]);
    update_user_meta($studentMain, 'cnm_student_entitlements', ['REFOCUS', 'RECONNECT']);

    // Link $parentLinked -> $studentMain
    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $parentLinked,
        'student_id'        => $studentMain,
        'relationship_type' => 'parent',
        'share_token'       => 'dmt_tok_' . $runTag,
        'created_at'        => current_time('mysql'),
    ]);

    // Seed disposable course lessons:
    // 1) Published + RECONNECT-entitled lesson
    // 2) Draft (unpublished) lesson
    // 3) Published RISE-only lesson (unentitled for $studentMain)
    $hasCourseFixtureCol = (bool) $wpdb->get_var("SHOW COLUMNS FROM {$p}cnm_courses LIKE 'is_test_fixture'");

    $reconnectCourseData = [
        'title'        => 'DMv1 Rotational Dynamics Course ' . $runTag,
        'slug'         => 'dmv1-rotational-' . $runTag,
        'product_code' => 'reconnect',
        'status'       => 'published',
        'sort_order'   => 1,
        'created_at'   => current_time('mysql'),
        'updated_at'   => current_time('mysql'),
    ];
    if ($hasCourseFixtureCol) {
        $reconnectCourseData['is_test_fixture'] = 1;
    }
    $wpdb->insert($p . 'cnm_courses', $reconnectCourseData);
    $jeeCourseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $jeeCourseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'  => $jeeCourseId,
        'title'      => 'Torque & Rolling Motion Masterclass',
        'slug'       => 'torque-rolling-' . $runTag,
        'status'     => 'published',
        'sort_order' => 1,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    $publishedLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $publishedLessonId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'  => $jeeCourseId,
        'title'      => 'Draft Rigid Body Collisions Lecture',
        'slug'       => 'draft-collisions-' . $runTag,
        'status'     => 'draft',
        'sort_order' => 2,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    $draftLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $draftLessonId;

    $riseCourseData = [
        'title'        => 'DMv1 RISE Advanced Test Series Course ' . $runTag,
        'slug'         => 'dmv1-rise-' . $runTag,
        'product_code' => 'rise',
        'status'       => 'published',
        'sort_order'   => 2,
        'created_at'   => current_time('mysql'),
        'updated_at'   => current_time('mysql'),
    ];
    if ($hasCourseFixtureCol) {
        $riseCourseData['is_test_fixture'] = 1;
    }
    $wpdb->insert($p . 'cnm_courses', $riseCourseData);
    $neetCourseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $neetCourseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'  => $neetCourseId,
        'title'      => 'Plant Kingdom Classification Lesson',
        'slug'       => 'plant-kingdom-' . $runTag,
        'status'     => 'published',
        'sort_order' => 1,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    $unentitledLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $unentitledLessonId;

    // =========================================================================
    // AREA 1: Correct Student Date, Configured Timezone & Midnight Rollover
    // =========================================================================
    echo "\n--- Area 1: Student Date, Configured Timezone & Midnight Rollover ---\n";
    // Same UTC instant: 2026-11-04T22:30:00Z -> Thursday 2026-11-05 (11:30) in Pacific/Auckland vs Wednesday 2026-11-04 (14:30) in America/Los_Angeles
    $sameUtcIso = '2026-11-04T22:30:00Z';
    update_user_meta($studentAuckland, 'cnm_test_simulated_now_iso', $sameUtcIso);
    update_user_meta($studentLA, 'cnm_test_simulated_now_iso', $sameUtcIso);

    wp_set_current_user($studentAuckland);
    $auckRes = dmtRest('GET', '/refocus/daily-missions');
    $auckVm = $auckRes['data']['missions_view'] ?? [];
    dmtOk(
        $auckRes['status'] === 200
        && ($auckVm['clock']['timezone'] ?? '') === 'Pacific/Auckland'
        && ($auckVm['selected_day']['date'] ?? '') === '2026-11-05'
        && ($auckVm['selected_day']['day_name'] ?? '') === 'Thursday'
        && !empty($auckVm['selected_day']['is_today']),
        'Pacific/Auckland student opens on actual Thursday 2026-11-05 (never defaulting to Monday)'
    );

    wp_set_current_user($studentLA);
    $laRes = dmtRest('GET', '/refocus/daily-missions');
    $laVm = $laRes['data']['missions_view'] ?? [];
    dmtOk(
        $laRes['status'] === 200
        && ($laVm['clock']['timezone'] ?? '') === 'America/Los_Angeles'
        && ($laVm['selected_day']['date'] ?? '') === '2026-11-04'
        && ($laVm['selected_day']['day_name'] ?? '') === 'Wednesday'
        && !empty($laVm['selected_day']['is_today']),
        'America/Los_Angeles student at same UTC instant opens on actual Wednesday 2026-11-04'
    );

    // Pin $studentMain to Wednesday 2026-11-04 23:55 IST, create a mission on 2026-11-04, then roll clock past midnight to Thursday 2026-11-05 00:05 IST
    update_user_meta($studentMain, 'cnm_test_simulated_now_iso', '2026-11-04T23:55:00+05:30');
    wp_set_current_user($studentMain);

    // =========================================================================
    // AREA 3: First-Task Creation with Unknown Availability + Cross-Midnight Check
    // =========================================================================
    echo "\n--- Area 3: First-Task Creation with Unknown Availability & Cross-Midnight Rejection ---\n";
    $crossMidnightRes = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'  => 'dm_cross_mid_' . $runTag,
        'title'      => 'Invalid Cross Midnight Task',
        'subject'    => 'Physics',
        'task_type'  => 'Practice',
        'date'       => '2026-11-04',
        'start_time' => '23:30',
        'duration'   => 60,
    ]);
    dmtOk(
        $crossMidnightRes['status'] === 400
        && stripos((string) ($crossMidnightRes['data']['error'] ?? ''), 'midnight') !== false,
        '23:30 task lasting 60 minutes is explicitly rejected (HTTP 400) before saving'
    );

    $firstTaskCreate = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'            => 'dm_first_noavail_' . $runTag,
        'title'                => 'Electrostatics Gauss Law Sheet',
        'subject'              => 'Physics',
        'chapter'              => '01 Electric Charges and Fields',
        'task_type'            => 'Practice',
        'date'                 => '2026-11-04',
        'start_time'           => '21:00',
        'duration'             => 45,
        'completion_criterion' => 'Solve 10 Gauss Law problems without hints',
    ]);
    $firstTaskId = (string) ($firstTaskCreate['data']['task']['id'] ?? '');
    $firstVm = $firstTaskCreate['data']['missions_view'] ?? [];
    [$rawAfterFirst, $revAfterFirst] = $planSvc->getRawPlannerState($studentMain);
    $rawAssump = is_array($rawAfterFirst['assumptions'] ?? null) ? $rawAfterFirst['assumptions'] : [];

    dmtOk(
        $firstTaskCreate['status'] === 201
        && $firstTaskId !== ''
        && empty($firstVm['summary']['availability']['is_set'])
        && ($firstVm['summary']['availability']['label'] ?? '') === 'Availability not set'
        && (!array_key_exists('weekly_availability_hours', $rawAssump) || $rawAssump['weekly_availability_hours'] === null),
        'Creating first task does NOT invent availability (availability.is_set === false, "Availability not set" preserved)'
    );

    // Roll clock past midnight to Thursday 2026-11-05 00:05 IST & verify zero auto-rollover!
    update_user_meta($studentMain, 'cnm_test_simulated_now_iso', '2026-11-05T00:05:00+05:30');
    $statesCountBeforeGet = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = %d",
        $studentMain
    ));
    $revBeforeGet = $revAfterFirst;

    $afterMidnightRes = dmtRest('GET', '/refocus/daily-missions');
    $afterMidnightVm = $afterMidnightRes['data']['missions_view'] ?? [];
    [, $revAfterGet] = $planSvc->getRawPlannerState($studentMain);
    $statesCountAfterGet = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = %d",
        $studentMain
    ));

    dmtOk(
        $afterMidnightRes['status'] === 200
        && ($afterMidnightVm['selected_day']['date'] ?? '') === '2026-11-05'
        && ($afterMidnightVm['selected_day']['prev_date'] ?? '') === '2026-11-04'
        && ($afterMidnightVm['selected_day']['next_date'] ?? '') === '2026-11-06'
        && $afterMidnightVm['next_mission'] === null
        && count($afterMidnightVm['overdue_missions'] ?? []) === 1
        && (($afterMidnightVm['overdue_missions'][0]['id'] ?? '') === $firstTaskId)
        && (($afterMidnightVm['overdue_missions'][0]['scheduled_date'] ?? '') === '2026-11-04'),
        'Midnight rollover opens on new date (2026-11-05), keeps yesterday\'s unfinished work on 2026-11-04 in overdue_missions, and NEVER auto-moves it into today'
    );
    dmtOk(
        $revAfterGet === $revBeforeGet && $statesCountAfterGet === $statesCountBeforeGet,
        'GET /refocus/daily-missions performs ZERO database writes or revision increments'
    );

    // Previous day navigation (?date=2026-11-04) shows the task on its scheduled date
    $prevDayRes = dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-04']);
    dmtOk(
        $prevDayRes['status'] === 200
        && (($prevDayRes['data']['missions_view']['selected_day']['date'] ?? '') === '2026-11-04')
        && (($prevDayRes['data']['missions_view']['next_mission']['id'] ?? '') === $firstTaskId),
        'Previous day control (?date=2026-11-04) loads yesterday\'s scheduled work accurately'
    );

    // Move overdue work to today (2026-11-05) preserving canonical task ID
    $moveOverdueToday = dmtRest('POST', '/refocus/daily-missions/task/update', [
        'task_id'           => $firstTaskId,
        'current_date'      => '2026-11-04',
        'new_date'          => '2026-11-05',
        'view_date'         => '2026-11-05',
        'expected_revision' => $revAfterGet,
    ]);
    dmtOk(
        $moveOverdueToday['status'] === 200
        && (($moveOverdueToday['data']['missions_view']['next_mission']['id'] ?? '') === $firstTaskId)
        && count($moveOverdueToday['data']['missions_view']['overdue_missions'] ?? []) === 0,
        'Overdue "Move to today" moves task onto 2026-11-05 while preserving canonical task ID'
    );

    // =========================================================================
    // AREA 2: Weekly Planner <-> Daily Missions Canonical Identity & Updates
    // =========================================================================
    echo "\n--- Area 2: Weekly Planner <-> Daily Missions Canonical Task Identity & Two-Way Sync ---\n";
    // Create a Blueprint-origin task via Weekly Planner endpoint on 2026-11-05 + an untimed task + an unscheduled task
    $wpCreateBp = dmtRest('POST', '/refocus/weekly-planner/task/create', [
        'action_id'            => 'wp_to_dm_bp_' . $runTag,
        'title'                => 'Rotational Dynamics — Torque & Rolling Masterclass',
        'subject'              => 'Physics',
        'chapter'              => '08 Rotational Motion',
        'chapter_key'          => 'physics::08_rotational_motion',
        'task_type'            => 'Theory',
        'source'               => 'lesson',
        'source_id'            => $publishedLessonId,
        'source_url'           => site_url('/dashboard/courses/lesson/' . $publishedLessonId),
        'blueprint_task_id'    => 'bp_rot_01',
        'blueprint_phase'      => 1,
        'priority'             => 'High',
        'priority_reason'      => 'High-weightage Grade C priority from 90-Day Blueprint',
        'objective'            => 'Master torque about instantaneous axis of rotation',
        'completion_criterion' => 'Derive rolling acceleration on incline without notes',
        'date'                 => '2026-11-05',
        'start_time'           => '09:00',
        'duration'             => 60,
    ]);
    $bpLessonTaskId = (string) ($wpCreateBp['data']['task']['id'] ?? '');

    $dmCreateUntimed = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'    => 'dm_untimed_' . $runTag,
        'title'        => 'Organic Named Reactions Flashcard Sweep',
        'subject'      => 'Chemistry',
        'chapter'      => '12 Aldehydes, Ketones and Carboxylic Acids',
        'task_type'    => 'Revision',
        'source'       => 'review_queue',
        'date'         => '2026-11-05',
        'has_duration' => false,
        'duration'     => null,
    ]);
    $untimedTaskId = (string) ($dmCreateUntimed['data']['task']['id'] ?? '');

    $dmCreateUnsched = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id' => 'dm_unsched_' . $runTag,
        'title'     => 'Definite Integration Properties Drill',
        'subject'   => 'Mathematics',
        'chapter'   => '07 Integrals',
        'task_type' => 'Practice',
        'source'    => 'practice',
        'source_url'=> '/dashboard#practice-integrals',
        'date'      => null,
        'duration'  => 50,
    ]);
    $unschedTaskId = (string) ($dmCreateUnsched['data']['task']['id'] ?? '');

    $dmAfterWp = dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-05']);
    $vmSync = $dmAfterWp['data']['missions_view'] ?? [];
    dmtOk(
        $bpLessonTaskId !== ''
        && (($vmSync['next_mission']['id'] ?? '') === $bpLessonTaskId)
        && (($vmSync['next_mission']['blueprint_task_id'] ?? '') === 'bp_rot_01')
        && (($vmSync['next_mission']['priority_reason'] ?? '') === 'High-weightage Grade C priority from 90-Day Blueprint')
        && ((int) ($vmSync['summary']['allocated_time']['minutes'] ?? -1) === 105) // 60m + 45m (untimed & unscheduled excluded!)
        && ((int) ($vmSync['summary']['allocated_time']['untimed_count'] ?? -1) === 1)
        && count($vmSync['unscheduled_missions'] ?? []) === 1,
        'Weekly Planner task appears in Daily Missions preserving Blueprint provenance, while untimed (1) and unscheduled (50m) remain strictly separated from 105m allocated time'
    );

    // Edit $firstTaskId in Daily Missions and confirm Weekly Planner reflects the update with same ID
    $dmUpdateForWp = dmtRest('POST', '/refocus/daily-missions/task/update', [
        'task_id'           => $firstTaskId,
        'current_date'      => '2026-11-05',
        'new_date'          => '2026-11-05',
        'title'             => 'Electrostatics Gauss Law Sheet (Updated in Daily Missions)',
        'duration'          => 55,
        'expected_revision' => (int) ($vmSync['revision'] ?? 0),
    ]);
    $wpReadModel = $wpSvc->getWeeklyPlannerViewModel($studentMain, ['selected_date' => '2026-11-05']);
    $foundInWp = null;
    foreach (($wpReadModel['week_days'] ?? []) as $dayCol) {
        if (($dayCol['date'] ?? '') === '2026-11-05') {
            foreach (($dayCol['blocks'] ?? []) as $wb) {
                if (($wb['id'] ?? '') === $firstTaskId) {
                    $foundInWp = $wb;
                }
            }
        }
    }
    dmtOk(
        $dmUpdateForWp['status'] === 200
        && is_array($foundInWp)
        && ($foundInWp['title'] ?? '') === 'Electrostatics Gauss Law Sheet (Updated in Daily Missions)'
        && (int) ($foundInWp['duration'] ?? 0) === 55,
        'Daily Missions edit appears immediately in Weekly Planner on the same canonical task ID'
    );

    // =========================================================================
    // AREA 4: Mission Actions, Honest Unavailable Destinations & No False Completion
    // =========================================================================
    echo "\n--- Area 4: Mission Actions, Honest Unavailable Destinations & No False Completion ---\n";
    // Create test mission + draft-lesson mission + unentitled-lesson mission
    $testTaskRes = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id' => 'dm_test_dest_' . $runTag,
        'title'     => 'JEE Physics Sectional Test 03',
        'subject'   => 'Physics',
        'task_type' => 'Mock Test',
        'source'    => 'test',
        'date'      => '2026-11-05',
        'duration'  => 60,
    ]);
    $testTaskId = (string) ($testTaskRes['data']['task']['id'] ?? '');

    $draftLessonTaskRes = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id' => 'dm_draft_lesson_' . $runTag,
        'title'     => 'Rigid Body Collisions Unpublished Lesson Mission',
        'subject'   => 'Physics',
        'task_type' => 'Theory',
        'source'    => 'lesson',
        'source_id' => $draftLessonId,
        'date'      => '2026-11-05',
        'duration'  => 40,
    ]);
    $draftLessonTaskId = (string) ($draftLessonTaskRes['data']['task']['id'] ?? '');

    $unentLessonTaskRes = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id' => 'dm_unent_lesson_' . $runTag,
        'title'     => 'NEET Botany Unentitled Lesson Mission',
        'subject'   => 'Biology',
        'task_type' => 'Theory',
        'source'    => 'lesson',
        'source_id' => $unentitledLessonId,
        'date'      => '2026-11-05',
        'duration'  => 30,
    ]);
    $unentLessonTaskId = (string) ($unentLessonTaskRes['data']['task']['id'] ?? '');

    $vmActions = $unentLessonTaskRes['data']['missions_view'] ?? [];
    $allIndexed = [];
    foreach (array_merge(
        $vmActions['next_mission'] ? [$vmActions['next_mission']] : [],
        $vmActions['remaining_missions'] ?? [],
        $vmActions['unscheduled_missions'] ?? []
    ) as $item) {
        $allIndexed[$item['id']] = $item;
    }

    $mLesson   = $allIndexed[$bpLessonTaskId] ?? [];
    $mRevision = $allIndexed[$untimedTaskId] ?? [];
    $mPractice = $allIndexed[$unschedTaskId] ?? [];
    $mTest     = $allIndexed[$testTaskId] ?? [];
    $mDraft    = $allIndexed[$draftLessonTaskId] ?? [];
    $mUnent    = $allIndexed[$unentLessonTaskId] ?? [];

    dmtOk(
        ($mLesson['primary_action']['label'] ?? '') === 'Open lesson'
        && ($mLesson['secondary_action']['label'] ?? '') === 'Study in a Focus Block'
        && str_contains((string) ($mLesson['primary_action']['url'] ?? ''), '/dashboard/courses/lesson/' . $publishedLessonId)
        && str_contains((string) ($mLesson['primary_action']['url'] ?? ''), 'return_to=daily_missions'),
        'Linked accessible lesson renders Primary "Open lesson" and Secondary "Study in a Focus Block" with return parameters'
    );
    dmtOk(
        ($mPractice['primary_action']['label'] ?? '') === 'Open practice'
        && ($mTest['primary_action']['label'] ?? '') === 'Start test'
        && ($mRevision['primary_action']['label'] ?? '') === 'Open revision'
        && ($mRevision['duration_label'] ?? '') === 'Untimed',
        'Practice, Test, and untimed Revision missions expose "Open practice", "Start test", and "Open revision" while keeping untimed work visibly Untimed'
    );
    dmtOk(
        empty($mDraft['destination']['available'])
        && $mDraft['destination']['action_label'] === null
        && stripos((string) ($mDraft['destination']['missing_reason'] ?? ''), 'not published') !== false
        && ($mDraft['primary_action']['label'] ?? '') === 'Study in a Focus Block'
        && empty($mUnent['destination']['available'])
        && $mUnent['destination']['action_label'] === null
        && stripos((string) ($mUnent['destination']['missing_reason'] ?? ''), 'RISE') !== false
        && ($mUnent['primary_action']['label'] ?? '') === 'Study in a Focus Block',
        'Unpublished and unentitled lessons NEVER show an "Open lesson" button, explain what is missing, and keep "Study in a Focus Block" accessible'
    );

    // Simulate opening lesson & viewing solution -> verify mission is NOT completed and zero scores are fabricated
    update_user_meta($studentMain, 'cnm_last_opened_lesson_id', $publishedLessonId);
    update_user_meta($studentMain, 'cnm_viewed_solution_lesson_' . $publishedLessonId, '1');
    $checkAfterOpen = dmtRest('GET', '/refocus/daily-missions', [
        'date'           => '2026-11-05',
        'highlight_task' => $bpLessonTaskId,
    ]);
    $afterOpenTask = $checkAfterOpen['data']['missions_view']['next_mission'] ?? [];
    $scoresForMain = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_test_scores WHERE student_id = %d",
        $studentMain
    ));
    dmtOk(
        ($afterOpenTask['id'] ?? '') === $bpLessonTaskId
        && empty($afterOpenTask['is_completed'])
        && ($afterOpenTask['outcome_state'] ?? null) === null
        && $scoresForMain === 0,
        'Opening a linked lesson or watching a solution does NOT complete the mission or manufacture academic answers'
    );

    // =========================================================================
    // AREA 5: Mission -> Focus Block Linkage, Deduplicated Time & No Timer Auto-Complete
    // =========================================================================
    echo "\n--- Area 5: Mission -> Focus Block Linkage, Deduplicated Time & No Timer Auto-Complete ---\n";
    $focusUrl = (string) ($mLesson['focus_block_url'] ?? '');
    $parsedFocusUrl = wp_parse_url(explode('#', $focusUrl)[0]);
    parse_str($parsedFocusUrl['query'] ?? '', $focusQuery);
    dmtOk(
        ($focusQuery['focus_task_id'] ?? '') === $bpLessonTaskId
        && ($focusQuery['return_to'] ?? '') === 'daily_missions'
        && ($focusQuery['return_date'] ?? '') === '2026-11-05'
        && (int) ($focusQuery['suggested_duration'] ?? 0) === 60
        && !empty($focusQuery['focus_objective'])
        && ($focusQuery['linked_activity'] ?? '') === 'Torque & Rolling Motion Masterclass',
        'Focus Block handoff passes task_id, objective, linked_activity, suggested_duration (60m), and return connection'
    );

    // Insert a completed 30m Focus Block session linked to $bpLessonTaskId (+ duplicate session_uuid row to test deduplication!)
    $dupUuid = 'fsec_dm_dedup_' . $runTag;
    for ($dupIdx = 0; $dupIdx < 2; $dupIdx++) {
        $wpdb->insert($p . 'cnm_focus_sessions', [
            'session_uuid'             => $dupUuid,
            'student_id'               => $studentMain,
            'mission_id'               => $bpLessonTaskId,
            'subject_id'               => 1,
            'planned_duration_seconds' => 1800,
            'duration_seconds'         => 1800,
            'completion_status'        => 'completed',
            'objective'                => 'Master torque about instantaneous axis of rotation',
            'started_at'               => '2026-11-05 09:00:00',
            'completed_at'             => '2026-11-05 09:30:00',
        ]);
    }
    $focusSessionId = (int) $wpdb->insert_id;

    // Simulate Focus Block completion rewards (XP + Win Vault for focus_block) before completing the mission
    $xpSvc->awardXP($studentMain, XPPolicy::FOCUS_SESSION, 'focus_block', 'focus_session_' . $focusSessionId);
    DashboardController::recordWinEvent($studentMain, [
        'source_tool'  => 'focus_block',
        'source_event' => 'session_completed',
        'event_key'    => "focus_block_{$studentMain}_{$focusSessionId}",
        'win_type'     => 'execution',
        'category'     => 'EXECUTION',
        'title'        => '30m Focus Block Completed',
        'description'  => 'Completed 30m Focus Block on Rotational Dynamics.',
        'xp_earned'    => XPPolicy::FOCUS_SESSION,
        'created_at'   => '2026-11-05 09:30:00',
    ]);

    $afterFocusVm = $dmSvc->getDailyMissionsViewModel($studentMain, ['selected_date' => '2026-11-05']);
    dmtOk(
        (int) ($afterFocusVm['summary']['recorded_study_time']['minutes'] ?? -1) === 30
        && (int) ($afterFocusVm['summary']['recorded_study_time']['sessions_count'] ?? -1) === 1
        && (int) ($afterFocusVm['summary']['completed_missions']['completed_count'] ?? -1) === 0
        && empty($afterFocusVm['next_mission']['is_completed'])
        && (int) ($afterFocusVm['next_mission']['focus_sessions']['recorded_minutes'] ?? 0) === 30,
        'Recorded study time (30m) is derived from deduplicated Focus Block sessions, linked to its mission, and timer completion NEVER auto-completes the mission'
    );

    // =========================================================================
    // AREA 6: Record Outcome (Partial, Blocked, Couldn't Start, Objective Reset)
    // =========================================================================
    echo "\n--- Area 6: Partial Outcome, Remaining-Work Scheduling, Blocked, Couldn't Start & Objective Reset ---\n";
    // Record Partially completed on $firstTaskId (55m): 25m done, 30m remaining scheduled on 2026-11-06 + 15m manual study time
    $partialRes = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'                 => 'dm_out_partial_' . $runTag,
        'task_id'                   => $firstTaskId,
        'date'                      => '2026-11-05',
        'view_date'                 => '2026-11-05',
        'outcome'                   => 'partial',
        'completed_effort_minutes'  => 25,
        'remaining_duration_minutes'=> 30,
        'next_step'                 => 'Finish spherical shell cavity problems Q11-Q18',
        'remaining_schedule_mode'   => 'date',
        'remaining_target_date'     => '2026-11-06',
        'manual_reported_minutes'   => 15,
        'note'                      => 'Private partial reflection note for student only',
        'expected_revision'         => (int) ($afterFocusVm['revision'] ?? 0),
    ]);
    $vmAfterPartialToday = $partialRes['data']['missions_view'] ?? [];
    $vmTomorrow = $dmSvc->getDailyMissionsViewModel($studentMain, ['selected_date' => '2026-11-06']);

    // Count how many instances of $firstTaskId exist across the entire canonical power_planner store
    [$rawAfterPartial, $revAfterPartial] = $planSvc->getRawPlannerState($studentMain);
    $firstTaskInstances = 0;
    foreach (($rawAfterPartial['planner'] ?? []) as $dObj) {
        foreach (($dObj['blocks'] ?? []) as $b) {
            if (($b['id'] ?? '') === $firstTaskId) {
                $firstTaskInstances++;
            }
        }
    }
    foreach (($rawAfterPartial['unscheduled'] ?? []) as $ub) {
        if (($ub['id'] ?? '') === $firstTaskId) {
            $firstTaskInstances++;
        }
    }

    dmtOk(
        $partialRes['status'] === 200
        && $firstTaskInstances === 1
        && count($vmAfterPartialToday['recorded_day_receipts'] ?? []) === 1
        && (($vmTomorrow['next_mission']['id'] ?? '') === $firstTaskId)
        && (($vmTomorrow['next_mission']['outcome_state'] ?? '') === 'partial')
        && ((int) ($vmTomorrow['next_mission']['duration'] ?? 0) === 30)
        && ((int) ($vmTomorrow['next_mission']['original_duration'] ?? 0) === 55)
        && (($vmTomorrow['next_mission']['next_step'] ?? '') === 'Finish spherical shell cavity problems Q11-Q18')
        && ((int) ($vmTomorrow['summary']['recorded_study_time']['minutes'] ?? -1) === 0)
        && ((int) ($vmTomorrow['summary']['recorded_study_time']['manual_reported_minutes'] ?? -1) === 15),
        'Partial outcome preserves single task ID, adjusts remaining duration to 30m (of 55m) on 2026-11-06 without duplicating workload, leaves day receipt on 2026-11-05, and keeps 15m manual time separate from 0m Focus Blocks'
    );

    // Record Blocked on $draftLessonTaskId (optional blocker reason + useful next action, keep on day)
    $blockedRes = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'               => 'dm_out_blocked_' . $runTag,
        'task_id'                 => $draftLessonTaskId,
        'date'                    => '2026-11-05',
        'view_date'               => '2026-11-05',
        'outcome'                 => 'blocked',
        'blocked_reason'          => 'Private blocker: confused by impulse-momentum vector sign',
        'next_step'               => 'Review centre-of-mass impulse notes for 15m first',
        'remaining_schedule_mode' => 'keep',
        'expected_revision'       => $revAfterPartial,
    ]);
    dmtOk(
        $blockedRes['status'] === 200
        && (($blockedRes['data']['task']['outcome_state'] ?? '') === 'blocked')
        && (($blockedRes['data']['task']['blocked_reason'] ?? '') === 'Private blocker: confused by impulse-momentum vector sign')
        && (($blockedRes['data']['task']['next_step'] ?? '') === 'Review centre-of-mass impulse notes for 15m first'),
        'Blocked outcome records optional blocker reason and useful next action cleanly'
    );

    // Record Couldn't start on $unentLessonTaskId and return to unscheduled
    $cnsRes = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'               => 'dm_out_cns_' . $runTag,
        'task_id'                 => $unentLessonTaskId,
        'date'                    => '2026-11-05',
        'view_date'               => '2026-11-05',
        'outcome'                 => 'could_not_start',
        'remaining_schedule_mode' => 'unscheduled',
        'expected_revision'       => (int) ($blockedRes['data']['revision'] ?? 0),
    ]);
    dmtOk(
        $cnsRes['status'] === 200
        && (($cnsRes['data']['task']['outcome_state'] ?? '') === 'could_not_start')
        && !empty($cnsRes['data']['task']['is_unscheduled']),
        'Couldn\'t start outcome records honestly and moves mission to unscheduled pool'
    );

    // =========================================================================
    // AREA 7: Completion, Reopening, Rewards, Win Vault & Streak Idempotency
    // =========================================================================
    echo "\n--- Area 7: Completion, Reopening, Rewards, Win Vault & Streak Idempotency ---\n";
    $xpBeforeComplete = (int) get_user_meta($studentMain, 'cnm_total_xp', true);
    $winsBeforeComplete = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d",
        $studentMain
    ));

    // Complete $bpLessonTaskId (which already had a Focus Block completed above!)
    $completeActionId = 'dm_out_comp_bp_' . $runTag;
    $compRes1 = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'         => $completeActionId,
        'task_id'           => $bpLessonTaskId,
        'date'              => '2026-11-05',
        'view_date'         => '2026-11-05',
        'outcome'           => 'completed',
        'criterion_met'     => true,
        'note'              => 'Private student reflection: derived a = g sin(theta) / (1 + I/mR^2) cleanly.',
        'expected_revision' => (int) ($cnsRes['data']['revision'] ?? 0),
    ]);

    $xpAfterComp1 = (int) get_user_meta($studentMain, 'cnm_total_xp', true);
    $winsAfterComp1 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d",
        $studentMain
    ));
    $scoresAfterComp1 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_test_scores WHERE student_id = %d",
        $studentMain
    ));

    dmtOk(
        $compRes1['status'] === 200
        && !empty($compRes1['data']['task']['is_completed'])
        && ($xpAfterComp1 - $xpBeforeComplete) === XPPolicy::DAILY_MISSION
        && ($winsAfterComp1 - $winsBeforeComplete) === 1
        && $scoresAfterComp1 === 0,
        'Completing mission after Focus Block awards XPPolicy::DAILY_MISSION (150) once, records 1 Win Vault execution win, and manufactures 0 verified academic test scores'
    );

    // Retry identical completion request + reload GET + reopen + re-complete unchanged mission -> 0 duplicate XP or wins!
    $compRetry = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'         => $completeActionId,
        'task_id'           => $bpLessonTaskId,
        'date'              => '2026-11-05',
        'view_date'         => '2026-11-05',
        'outcome'           => 'completed',
        'criterion_met'     => true,
        'note'              => 'Private student reflection: derived a = g sin(theta) / (1 + I/mR^2) cleanly.',
        'expected_revision' => (int) ($cnsRes['data']['revision'] ?? 0),
    ]);
    dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-05']);

    $reopenRes = dmtRest('POST', '/refocus/daily-missions/task/reopen', [
        'task_id'           => $bpLessonTaskId,
        'date'              => '2026-11-05',
        'expected_revision' => (int) ($compRes1['data']['revision'] ?? 0),
    ]);
    $recompleteRes = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'         => 'dm_out_recomp_bp_' . $runTag,
        'task_id'           => $bpLessonTaskId,
        'date'              => '2026-11-05',
        'view_date'         => '2026-11-05',
        'outcome'           => 'completed',
        'criterion_met'     => true,
        'note'              => 'Private student reflection: re-confirmed after double-checking.',
        'expected_revision' => (int) ($reopenRes['data']['revision'] ?? 0),
    ]);

    $xpAfterRecomplete = (int) get_user_meta($studentMain, 'cnm_total_xp', true);
    $winsAfterRecomplete = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d",
        $studentMain
    ));
    dmtOk(
        $compRetry['status'] === 200
        && !empty($compRetry['data']['already_applied'])
        && $reopenRes['status'] === 200
        && $recompleteRes['status'] === 200
        && $xpAfterRecomplete === $xpAfterComp1
        && $winsAfterRecomplete === $winsAfterComp1,
        'Completion retry, GET reload, and reopen + re-completing unchanged mission are strictly idempotent (0 extra XP, 0 duplicate Win Vault rows)'
    );

    // Material objective/criterion change on completed $testTaskId resets completion and preserves earlier history!
    $compTestRes = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'         => 'dm_comp_test_' . $runTag,
        'task_id'           => $testTaskId,
        'date'              => '2026-11-05',
        'outcome'           => 'completed',
        'expected_revision' => (int) ($recompleteRes['data']['revision'] ?? 0),
    ]);
    $resetObjRes = dmtRest('POST', '/refocus/daily-missions/task/update', [
        'task_id'              => $testTaskId,
        'current_date'         => '2026-11-05',
        'new_date'             => '2026-11-05',
        'objective'            => 'Complete full 30-question timed JEE Physics Sectional Test 03 + error log',
        'completion_criterion' => 'Submit all 30 questions and log top 3 mistakes',
        'expected_revision'    => (int) ($compTestRes['data']['revision'] ?? 0),
    ]);
    dmtOk(
        $resetObjRes['status'] === 200
        && empty($resetObjRes['data']['task']['is_completed'])
        && ($resetObjRes['data']['task']['outcome_state'] ?? null) === null
        && (int) ($resetObjRes['data']['task']['objective_version'] ?? 1) === 2
        && !empty($resetObjRes['data']['task']['completion_history']),
        'Materially changing objective/criterion resets completion state, increments objective_version to 2, and preserves earlier evidence in completion_history'
    );

    // =========================================================================
    // AREA 8: Failed Saves (503), Lost Responses, Modified-Draft 409 & Concurrency
    // =========================================================================
    echo "\n--- Area 8: Failed Saves, Post-Commit Lost Responses, Modified-Draft 409 & Concurrency ---\n";
    [, $revBeforeOutage] = $planSvc->getRawPlannerState($studentMain);

    // 8a. Pre-commit 503 failure
    set_transient('cnm_test_dm_fail_' . $studentMain, [
        'operation' => 'create',
        'remaining' => 1,
        'message'   => 'Simulated Daily Missions pre-commit outage.',
    ], 120);
    $preFailRes = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'         => 'dm_prefail_' . $runTag,
        'title'             => 'Pre-Commit Outage Mission',
        'subject'           => 'Chemistry',
        'date'              => '2026-11-05',
        'duration'          => 30,
        'expected_revision' => $revBeforeOutage,
    ]);
    [, $revAfterPreFail] = $planSvc->getRawPlannerState($studentMain);
    dmtOk(
        $preFailRes['status'] === 503 && $revAfterPreFail === $revBeforeOutage,
        'Pre-commit write failure returns HTTP 503 without mutating canonical revision'
    );

    // 8b. Post-commit lost response -> unchanged retry returns HTTP 200 with exactly 1 task
    $lostUnchangedAct = 'dm_lost_unchanged_' . $runTag;
    set_transient('cnm_test_dm_fail_' . $studentMain, [
        'operation' => 'create_post_commit',
        'remaining' => 1,
        'message'   => 'Simulated lost response after DB commit.',
    ], 120);
    $lostResp1 = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'         => $lostUnchangedAct,
        'title'             => 'Wave Optics Interference Sheet',
        'subject'           => 'Physics',
        'date'              => '2026-11-05',
        'duration'          => 40,
        'expected_revision' => $revBeforeOutage,
    ]);
    $unchangedRetry = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'         => $lostUnchangedAct,
        'title'             => 'Wave Optics Interference Sheet',
        'subject'           => 'Physics',
        'date'              => '2026-11-05',
        'duration'          => 40,
        'expected_revision' => $revBeforeOutage,
    ]);
    dmtOk(
        $lostResp1['status'] === 503
        && $unchangedRetry['status'] === 200
        && !empty($unchangedRetry['data']['already_existed']),
        'Unchanged retry after a post-commit lost response replays HTTP 200 idempotently creating strictly 1 task'
    );

    // 8c. Post-commit lost response -> student edits draft before retrying -> MUST return HTTP 409 (NOT a misleading 200!)
    [, $revBeforeMod] = $planSvc->getRawPlannerState($studentMain);
    $lostModifiedAct = 'dm_lost_modified_' . $runTag;
    set_transient('cnm_test_dm_fail_' . $studentMain, [
        'operation' => 'create_post_commit',
        'remaining' => 1,
        'message'   => 'Simulated lost response on modified-draft test.',
    ], 120);
    $lostMod1 = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'         => $lostModifiedAct,
        'title'             => 'Coordination Compounds Isomerism V1',
        'subject'           => 'Chemistry',
        'date'              => '2026-11-05',
        'duration'          => 35,
        'expected_revision' => $revBeforeMod,
    ]);
    $modifiedRetry = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'         => $lostModifiedAct,
        'title'             => 'Coordination Compounds Isomerism V2 EDITED',
        'subject'           => 'Chemistry',
        'date'              => '2026-11-05',
        'duration'          => 50,
        'expected_revision' => $revBeforeMod,
    ]);
    $committedModId = (string) ($modifiedRetry['data']['committed_task']['id'] ?? '');
    dmtOk(
        $lostMod1['status'] === 503
        && $modifiedRetry['status'] === 409
        && ($modifiedRetry['data']['error_code'] ?? '') === 'action_already_committed_modified_draft'
        && $committedModId !== ''
        && ($modifiedRetry['data']['committed_task']['title'] ?? '') === 'Coordination Compounds Isomerism V1',
        'Modified draft retried after a post-commit lost response returns HTTP 409 reconciliation (never falsely claiming edited fields were saved)'
    );

    // Reconcile & apply edited draft onto $committedModId + test Remove & Undo restore
    $reconcileUpdate = dmtRest('POST', '/refocus/daily-missions/task/update', [
        'task_id'           => $committedModId,
        'current_date'      => '2026-11-05',
        'new_date'          => '2026-11-05',
        'title'             => 'Coordination Compounds Isomerism V2 EDITED',
        'duration'          => 50,
        'expected_revision' => (int) ($modifiedRetry['data']['current_revision'] ?? 0),
    ]);
    $staleConflict = dmtRest('POST', '/refocus/daily-missions/task/update', [
        'task_id'           => $committedModId,
        'current_date'      => '2026-11-05',
        'new_date'          => '2026-11-05',
        'title'             => 'Stale Overwrite Attempt',
        'expected_revision' => 1,
    ]);
    $removeRes = dmtRest('POST', '/refocus/daily-missions/task/remove', [
        'task_id'           => $committedModId,
        'date'              => '2026-11-05',
        'action'            => 'delete',
        'expected_revision' => (int) ($reconcileUpdate['data']['revision'] ?? 0),
    ]);
    $restoreRes = dmtRest('POST', '/refocus/daily-missions/task/restore', [
        'task_snapshot'     => $removeRes['data']['removed_task_snapshot'] ?? [],
        'target_date'       => '2026-11-05',
        'expected_revision' => (int) ($removeRes['data']['revision'] ?? 0),
    ]);
    dmtOk(
        $reconcileUpdate['status'] === 200
        && $staleConflict['status'] === 409
        && ($staleConflict['data']['error_code'] ?? '') === 'revision_conflict'
        && $removeRes['status'] === 200
        && $restoreRes['status'] === 200
        && (($restoreRes['data']['task']['id'] ?? '') === $committedModId),
        'Reconciled update succeeds, stale expected_revision returns HTTP 409 revision_conflict, and Remove + Undo restores canonical task ID'
    );

    // =========================================================================
    // AREA 9: Ownership, Entitlement & Parent Read-Only Privacy Boundaries
    // =========================================================================
    echo "\n--- Area 9: Ownership, Entitlement & Parent Read-Only Privacy Boundaries ---\n";
    // Add mentor note task so we verify private mentor priority_reason is stripped for parents too
    [, $revForMentor] = $planSvc->getRawPlannerState($studentMain);
    dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'          => 'dm_mentor_priv_' . $runTag,
        'title'              => 'Mentor Assigned Vector 3D Drill',
        'subject'            => 'Mathematics',
        'date'               => '2026-11-05',
        'duration'           => 30,
        'mentor_feedback_id' => 777,
        'priority_reason'    => 'CONFIDENTIAL_MENTOR_GUIDANCE_NOTE',
        'expected_revision'  => $revForMentor,
    ]);

    wp_set_current_user(0);
    $unauthGet = dmtRest('GET', '/refocus/daily-missions');
    $unauthPost = dmtRest('POST', '/refocus/daily-missions/task/create', ['title' => 'Anon']);
    dmtOk($unauthGet['status'] === 401 && $unauthPost['status'] === 401, 'Unauthenticated GET and POST return HTTP 401');

    wp_set_current_user($studentNoEnt);
    $noEntGet = dmtRest('GET', '/refocus/daily-missions');
    dmtOk(
        $noEntGet['status'] === 403 && ($noEntGet['data']['error_code'] ?? '') === 'entitlement_required',
        'Student without REFOCUS entitlement receives HTTP 403 entitlement_required'
    );

    wp_set_current_user($studentForeign);
    $foreignGet = dmtRest('GET', '/refocus/daily-missions', ['student_id' => $studentMain]);
    $foreignPost = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'student_id' => $studentMain,
        'task_id'    => $bpLessonTaskId,
        'outcome'    => 'completed',
    ]);
    dmtOk($foreignGet['status'] === 403 && $foreignPost['status'] === 403, 'Foreign student read and write attempts return HTTP 403');

    wp_set_current_user($parentUnlinked);
    $unlinkedParentGet = dmtRest('GET', '/refocus/daily-missions', ['student_id' => $studentMain]);
    dmtOk($unlinkedParentGet['status'] === 403, 'Unlinked parent receives HTTP 403');

    wp_set_current_user($parentLinked);
    $parentGet = dmtRest('GET', '/refocus/daily-missions', [
        'student_id' => $studentMain,
        'date'       => '2026-11-05',
    ]);
    $parentJson = wp_json_encode($parentGet['data']);
    dmtOk(
        $parentGet['status'] === 200
        && empty($parentGet['data']['missions_view']['can_edit'])
        && !empty($parentGet['data']['missions_view']['is_parent_viewer'])
        && stripos($parentJson, 'Private student reflection') === false
        && stripos($parentJson, 'Private blocker') === false
        && stripos($parentJson, 'Private partial reflection') === false
        && stripos($parentJson, 'CONFIDENTIAL_MENTOR_GUIDANCE_NOTE') === false,
        'Linked parent GET returns HTTP 200 read-only view with private reflections, blocker reasons, history notes, and private mentor notes stripped'
    );

    $parentWriteRoutes = [
        '/refocus/daily-missions/task/create',
        '/refocus/daily-missions/task/update',
        '/refocus/daily-missions/task/outcome',
        '/refocus/daily-missions/task/reopen',
        '/refocus/daily-missions/task/remove',
        '/refocus/daily-missions/task/restore',
        '/refocus/daily-missions/availability',
    ];
    $allParentWritesBlocked = true;
    foreach ($parentWriteRoutes as $pwRoute) {
        $pwRes = dmtRest('POST', $pwRoute, ['student_id' => $studentMain, 'title' => 'Parent Write']);
        if ($pwRes['status'] !== 403) {
            $allParentWritesBlocked = false;
        }
    }
    dmtOk($allParentWritesBlocked, 'All 7 Daily Missions POST mutation routes reject linked parent writes with HTTP 403');

    // =========================================================================
    // AREA 10: Section 9 Empty, Partial-Setup, Ratings-No-Plan, All-Completed & 503 States
    // =========================================================================
    echo "\n--- Area 10: Section 9 Empty, Incomplete Setup, All-Completed & Error States ---\n";
    update_user_meta($studentStates, 'cnm_test_simulated_now_iso', '2026-11-05T10:00:00+05:30');
    wp_set_current_user($studentStates);

    // 10a. No ratings, no plan -> "Set your starting point" with subject-by-subject guidance
    $st1 = dmtRest('GET', '/refocus/daily-missions');
    $ss1 = $st1['data']['missions_view']['screen_state'] ?? [];
    dmtOk(
        ($ss1['mode'] ?? '') === 'no_ratings_no_plan'
        && ($ss1['heading'] ?? '') === 'Set your starting point'
        && count($ss1['subjects_guidance'] ?? []) === 3,
        'Empty state 9A: No ratings and no plan renders "Set your starting point" with 3-subject assessment guidance'
    );

    // 10b. Partially completed setup -> continue from saved progress
    $toolRepo->saveState($studentStates, 'rank_snapshot', 'default', [
        'exam'         => 'JEE',
        'setup_status' => 'in_progress',
        'grades'       => ['physics::rotational_motion' => 'C'],
    ]);
    $st2 = dmtRest('GET', '/refocus/daily-missions');
    $ss2 = $st2['data']['missions_view']['screen_state'] ?? [];
    dmtOk(
        ($ss2['mode'] ?? '') === 'partially_completed_setup'
        && stripos((string) ($ss2['heading'] ?? ''), 'saved progress') !== false
        && count($ss2['setup_steps'] ?? []) === 3,
        'Empty state 9B: Partial setup renders "Continue from your saved progress" with saved setup steps'
    );

    // 10c. Ratings exist, no weekly plan -> "Plan your week."
    $toolRepo->saveState($studentStates, 'rank_snapshot', 'default', [
        'exam'         => 'JEE',
        'setup_status' => 'completed',
        'grades'       => [
            'physics::rotational_motion'   => 'C',
            'chemistry::thermodynamics'    => 'B',
            'mathematics::definite_integ'  => 'A',
        ],
    ]);
    $st3 = dmtRest('GET', '/refocus/daily-missions');
    $ss3 = $st3['data']['missions_view']['screen_state'] ?? [];
    dmtOk(
        ($ss3['mode'] ?? '') === 'ratings_no_plan'
        && ($ss3['heading'] ?? '') === 'Plan your week.',
        'Empty state 9C: Completed ratings with no weekly plan renders "Plan your week."'
    );

    // 10d. Weekly plan exists on tomorrow (2026-11-06), selected day (2026-11-05) empty -> day_empty
    $planCreateTomorrow = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id' => 'dm_states_tom_' . $runTag,
        'title'     => 'Thermodynamics Carnot Cycle Practice',
        'subject'   => 'Chemistry',
        'date'      => '2026-11-06',
        'duration'  => 45,
    ]);
    $tomTaskId = (string) ($planCreateTomorrow['data']['task']['id'] ?? '');
    $st4 = dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-05']);
    $ss4 = $st4['data']['missions_view']['screen_state'] ?? [];
    dmtOk(
        ($ss4['mode'] ?? '') === 'day_empty'
        && empty($st4['data']['missions_view']['next_mission']),
        'Empty state 9D: Weekly plan exists with selected day empty renders day_empty without inventing missions'
    );

    // 10e. Everything scheduled on 2026-11-06 completed -> all_completed with recorded wins & zero auto-added work
    $compTomRes = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'         => 'dm_states_comp_' . $runTag,
        'task_id'           => $tomTaskId,
        'date'              => '2026-11-06',
        'view_date'         => '2026-11-06',
        'outcome'           => 'completed',
        'expected_revision' => (int) ($planCreateTomorrow['data']['revision'] ?? 0),
    ]);
    $vmAllDone = $compTomRes['data']['missions_view'] ?? [];
    dmtOk(
        (($vmAllDone['screen_state']['mode'] ?? '') === 'all_completed')
        && !empty($vmAllDone['screen_state']['recorded_wins'])
        && $vmAllDone['next_mission'] === null
        && count($vmAllDone['completed_missions'] ?? []) === 1,
        'Empty state 9E: All scheduled missions completed renders all_completed with recorded Win Vault wins and adds zero automatic extra work'
    );

    // 10f. Simulated read outage -> HTTP 503 unavailable (distinct from an empty day)
    set_transient('cnm_test_dm_fail_' . $studentStates, [
        'operation' => 'read',
        'remaining' => 1,
        'message'   => 'Simulated Daily Missions read failure.',
    ], 120);
    $st503 = dmtRest('GET', '/refocus/daily-missions');
    dmtOk(
        $st503['status'] === 503
        && ($st503['data']['status'] ?? '') === 'unavailable'
        && !empty($st503['data']['retryable']),
        'Empty state 9F: Read failure returns HTTP 503 status="unavailable" distinct from an empty day'
    );

} finally {
    echo "\n--- Cleanup Disposable Fixtures ---\n";
    wp_set_current_user(0);

    foreach ($createdLessonIds as $lid) {
        delete_option("cnm_lesson_meta_{$lid}");
        $wpdb->delete($p . 'cnm_course_lessons', ['id' => $lid]);
    }
    foreach ($createdCourseIds as $cid) {
        $wpdb->delete($p . 'cnm_courses', ['id' => $cid]);
    }
    foreach ($createdUsers as $uid) {
        dmtCleanupUser($wpdb, $p, (int) $uid);
    }
}

echo "\n";
dmtVerifyProtectedInvariants('POST-CLEANUP');

echo "\n=================================================================\n";
echo "DAILY MISSIONS V1 BACKEND SUMMARY: {$passed} passed, {$failed} failed\n";
echo "=================================================================\n";

exit($failed > 0 ? 1 : 0);
