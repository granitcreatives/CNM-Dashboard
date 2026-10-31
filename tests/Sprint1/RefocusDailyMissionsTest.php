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
use CNM\Dashboard\Services\MissionService;
use CNM\Dashboard\Services\StudyActivityService;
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
        'cnm_rise_logs',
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
    // AREA 6: Dated Outcome Evidence, Separated Manual Minutes, Blocked, Couldn't Start & Objective Reset
    // =========================================================================
    echo "\n--- Area 6: Dated Outcome Evidence (Nov 5 vs Nov 6 Manual Minutes), Blocked, Couldn't Start & Objective Reset ---\n";
    // Step 6a: On 2026-11-05, report Partially completed on $firstTaskId (55m):
    // 25m completed effort, 15m manual study time on 2026-11-05, and reschedule remaining 30m to 2026-11-06.
    $nov5PartialActionId = 'dm_out_partial_nov5_' . $runTag;
    $partialRes = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'                  => $nov5PartialActionId,
        'task_id'                    => $firstTaskId,
        'date'                       => '2026-11-05',
        'view_date'                  => '2026-11-05',
        'outcome'                    => 'partial',
        'completed_effort_minutes'   => 25,
        'remaining_duration_minutes' => 30,
        'next_step'                  => 'Finish spherical shell cavity problems Q11-Q18',
        'remaining_schedule_mode'    => 'date',
        'remaining_target_date'      => '2026-11-06',
        'manual_reported_minutes'    => 15,
        'note'                       => 'Private partial reflection note for student only',
        'expected_revision'          => (int) ($afterFocusVm['revision'] ?? 0),
    ]);
    $vmNov5AfterReschedule = $partialRes['data']['missions_view'] ?? [];
    $vmNov6Initial = $dmSvc->getDailyMissionsViewModel($studentMain, ['selected_date' => '2026-11-06']);

    // Count how many instances of $firstTaskId exist across the entire canonical power_planner store
    [$rawAfterPartial, $revAfterPartial] = $planSvc->getRawPlannerState($studentMain);
    $firstTaskInstances = 0;
    $movedBlockRaw = null;
    foreach (($rawAfterPartial['planner'] ?? []) as $dObj) {
        foreach (($dObj['blocks'] ?? []) as $b) {
            if (($b['id'] ?? '') === $firstTaskId) {
                $firstTaskInstances++;
                $movedBlockRaw = $b;
            }
        }
    }
    foreach (($rawAfterPartial['unscheduled'] ?? []) as $ub) {
        if (($ub['id'] ?? '') === $firstTaskId) {
            $firstTaskInstances++;
        }
    }

    $nov5HistoryEntry = is_array($movedBlockRaw['completion_history'][0] ?? null) ? $movedBlockRaw['completion_history'][0] : [];
    dmtOk(
        $partialRes['status'] === 200
        && $firstTaskInstances === 1
        && count($vmNov5AfterReschedule['recorded_day_receipts'] ?? []) === 1
        && ((int) ($vmNov5AfterReschedule['summary']['recorded_study_time']['manual_reported_minutes'] ?? -1) === 15)
        && (($nov5HistoryEntry['scheduled_date'] ?? '') === '2026-11-05')
        && (($nov5HistoryEntry['study_date'] ?? '') === '2026-11-05')
        && str_starts_with((string) ($nov5HistoryEntry['recorded_at'] ?? ''), '2026-11-05T'),
        'Nov 5 retains its 15 reported manual minutes after rescheduling remaining work to Nov 6, with scheduled_date, recorded_at, and study_date stored separately'
    );

    dmtOk(
        (($vmNov6Initial['next_mission']['id'] ?? '') === $firstTaskId)
        && (($vmNov6Initial['next_mission']['outcome_state'] ?? '') === 'partial')
        && ((int) ($vmNov6Initial['next_mission']['duration'] ?? 0) === 30)
        && ((int) ($vmNov6Initial['next_mission']['original_duration'] ?? 0) === 55)
        && ((int) ($vmNov6Initial['next_mission']['day_manual_reported_minutes'] ?? -1) === 0)
        && ((int) ($vmNov6Initial['summary']['recorded_study_time']['minutes'] ?? -1) === 0)
        && ((int) ($vmNov6Initial['summary']['recorded_study_time']['manual_reported_minutes'] ?? -1) === 0)
        && (($vmNov6Initial['summary']['recorded_study_time']['manual_detail_label'] ?? null) === null),
        'Nov 6 initially has 0 reported manual minutes (moving remaining 30m work to Nov 6 does NOT move Nov 5\'s 15m study time)'
    );

    // Step 6b: Advance student clock to Friday 2026-11-06 10:20 IST and report another 20 manual minutes on 2026-11-06
    update_user_meta($studentMain, 'cnm_test_simulated_now_iso', '2026-11-06T10:20:00+05:30');
    $nov6PartialActionId = 'dm_out_partial_nov6_' . $runTag;
    $nov6ReportRes = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'                  => $nov6PartialActionId,
        'task_id'                    => $firstTaskId,
        'date'                       => '2026-11-06',
        'view_date'                  => '2026-11-06',
        'outcome'                    => 'partial',
        'completed_effort_minutes'   => 10,
        'remaining_duration_minutes' => 20,
        'next_step'                  => 'Finish Q15-Q18 final numericals',
        'remaining_schedule_mode'    => 'keep',
        'manual_reported_minutes'    => 20,
        'note'                       => 'Nov 6 follow-up off-timer session',
        'expected_revision'          => $revAfterPartial,
    ]);
    $vmNov5AfterNov6Report = $dmSvc->getDailyMissionsViewModel($studentMain, ['selected_date' => '2026-11-05']);
    $vmNov6AfterNov6Report = $nov6ReportRes['data']['missions_view'] ?? [];

    dmtOk(
        $nov6ReportRes['status'] === 200
        && ((int) ($vmNov5AfterNov6Report['summary']['recorded_study_time']['manual_reported_minutes'] ?? -1) === 15)
        && ((int) ($vmNov6AfterNov6Report['summary']['recorded_study_time']['manual_reported_minutes'] ?? -1) === 20)
        && ((int) ($vmNov6AfterNov6Report['next_mission']['day_manual_reported_minutes'] ?? -1) === 20),
        'Reporting another 20 manual minutes on Nov 6 preserves Nov 5\'s entry and produces separate daily totals of 15 (Nov 5) and 20 (Nov 6)'
    );

    // Step 6c: Retry EITHER report (both Nov 5 and Nov 6 action_ids) -> leaves both daily totals unchanged (15 and 20)
    $retryNov5Res = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'                  => $nov5PartialActionId,
        'task_id'                    => $firstTaskId,
        'date'                       => '2026-11-05',
        'view_date'                  => '2026-11-05',
        'outcome'                    => 'partial',
        'completed_effort_minutes'   => 25,
        'remaining_duration_minutes' => 30,
        'next_step'                  => 'Finish spherical shell cavity problems Q11-Q18',
        'remaining_schedule_mode'    => 'date',
        'remaining_target_date'      => '2026-11-06',
        'manual_reported_minutes'    => 15,
        'note'                       => 'Private partial reflection note for student only',
        'expected_revision'          => (int) ($afterFocusVm['revision'] ?? 0),
    ]);
    $retryNov6Res = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'                  => $nov6PartialActionId,
        'task_id'                    => $firstTaskId,
        'date'                       => '2026-11-06',
        'view_date'                  => '2026-11-06',
        'outcome'                    => 'partial',
        'completed_effort_minutes'   => 10,
        'remaining_duration_minutes' => 20,
        'next_step'                  => 'Finish Q15-Q18 final numericals',
        'remaining_schedule_mode'    => 'keep',
        'manual_reported_minutes'    => 20,
        'note'                       => 'Nov 6 follow-up off-timer session',
        'expected_revision'          => $revAfterPartial,
    ]);
    $vmNov5AfterRetries = $dmSvc->getDailyMissionsViewModel($studentMain, ['selected_date' => '2026-11-05']);
    $vmNov6AfterRetries = $dmSvc->getDailyMissionsViewModel($studentMain, ['selected_date' => '2026-11-06']);

    dmtOk(
        $retryNov5Res['status'] === 200
        && !empty($retryNov5Res['data']['already_applied'])
        && $retryNov6Res['status'] === 200
        && !empty($retryNov6Res['data']['already_applied'])
        && ((int) ($vmNov5AfterRetries['summary']['recorded_study_time']['manual_reported_minutes'] ?? -1) === 15)
        && ((int) ($vmNov6AfterRetries['summary']['recorded_study_time']['manual_reported_minutes'] ?? -1) === 20),
        'Retrying either the Nov 5 report or the Nov 6 report replays idempotently and leaves both daily totals unchanged (15 and 20)'
    );

    // Step 6d: Explicit historical study_date vs future study_date validation (never derived from task placement)
    $futureStudyDateRes = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'               => 'dm_out_future_sd_' . $runTag,
        'task_id'                 => $firstTaskId,
        'date'                    => '2026-11-06',
        'study_date'              => '2026-11-09',
        'outcome'                 => 'partial',
        'remaining_schedule_mode' => 'keep',
        'manual_reported_minutes' => 10,
        'expected_revision'       => (int) ($nov6ReportRes['data']['revision'] ?? 0),
    ]);
    $explicitHistRes = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'                  => 'dm_out_hist_nov4_' . $runTag,
        'task_id'                    => $firstTaskId,
        'date'                       => '2026-11-06',
        'view_date'                  => '2026-11-06',
        'study_date'                 => '2026-11-04',
        'outcome'                    => 'partial',
        'completed_effort_minutes'   => 10,
        'remaining_duration_minutes' => 15,
        'remaining_schedule_mode'    => 'keep',
        'manual_reported_minutes'    => 10,
        'note'                       => 'Explicit historical report for Nov 4 off-timer drill',
        'expected_revision'          => (int) ($nov6ReportRes['data']['revision'] ?? 0),
    ]);
    $vmNov4Explicit = $dmSvc->getDailyMissionsViewModel($studentMain, ['selected_date' => '2026-11-04']);
    $vmNov5Still15  = $dmSvc->getDailyMissionsViewModel($studentMain, ['selected_date' => '2026-11-05']);
    $vmNov6Still20  = $dmSvc->getDailyMissionsViewModel($studentMain, ['selected_date' => '2026-11-06']);
    $histHistoryList = $explicitHistRes['data']['task']['completion_history'] ?? [];
    $latestHistEntry = !empty($histHistoryList) ? $histHistoryList[count($histHistoryList) - 1] : [];

    dmtOk(
        $futureStudyDateRes['status'] === 400
        && $explicitHistRes['status'] === 200
        && (($latestHistEntry['scheduled_date'] ?? '') === '2026-11-06')
        && (($latestHistEntry['study_date'] ?? '') === '2026-11-04')
        && str_starts_with((string) ($latestHistEntry['recorded_at'] ?? ''), '2026-11-06T10:20:00')
        && ((int) ($vmNov4Explicit['summary']['recorded_study_time']['manual_reported_minutes'] ?? -1) === 10)
        && ((int) ($vmNov5Still15['summary']['recorded_study_time']['manual_reported_minutes'] ?? -1) === 15)
        && ((int) ($vmNov6Still20['summary']['recorded_study_time']['manual_reported_minutes'] ?? -1) === 20),
        'Future study_date is rejected (HTTP 400), and explicit historical study_date (2026-11-04) records separately from scheduled_date (2026-11-06) and recorded_at (2026-11-06T10:20:00)'
    );

    // Return $studentMain simulated clock to 2026-11-05 for subsequent Nov 5 outcome & completion checks
    update_user_meta($studentMain, 'cnm_test_simulated_now_iso', '2026-11-05T11:00:00+05:30');
    $revAfterPartial = (int) ($explicitHistRes['data']['revision'] ?? $revAfterPartial);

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

    // =========================================================================
    // AREA 11: Streak Integration (Dated Completion Evidence, REFOCUS-Only Positive Credit,
    //          Overdue Non-Fabrication, Retry Idempotency, Timezone Rollover & Reopen)
    // =========================================================================
    echo "\n--- Area 11: Streak Integration (REFOCUS-Only Eligibility, Overdue Non-Fabrication, Timezone, Retry & Reopen) ---\n";
    $studyActivitySvc = new StudyActivityService();
    $missionStreakSvc = new MissionService();

    // Create a strictly REFOCUS-only student in America/New_York (NO RISE entitlement, 0 RISE logs, 0 Focus Blocks, 0 Tests)
    $studentRefocusOnly = $makeUser('student', 'dm_refocus_only_streak', 'America/New_York');
    $entRepo->grantEntitlement($studentRefocusOnly, 'refocus', ['source' => 'dmt_streak_test', 'is_unlimited' => true]);
    update_user_meta($studentRefocusOnly, 'cnm_student_entitlements', ['REFOCUS']);

    // Pin UTC instant to 2026-11-06T02:30:00Z -> in UTC/IST it is already 2026-11-06,
    // while in America/New_York (UTC-5) it is still Thursday 2026-11-05 21:30:00!
    update_user_meta($studentRefocusOnly, 'cnm_test_simulated_now_iso', '2026-11-06T02:30:00Z');
    wp_set_current_user($studentRefocusOnly);

    // Schedule Mission A on yesterday (2026-11-04) so it is overdue on 2026-11-05, and leave Mission B unscheduled
    $ovCreateA = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id' => 'dm_streak_ov_a_' . $runTag,
        'title'     => 'Overdue Capacitors Numerical Sheet',
        'subject'   => 'Physics',
        'date'      => '2026-11-04',
        'duration'  => 40,
    ]);
    $ovTaskA = (string) ($ovCreateA['data']['task']['id'] ?? '');

    $unschedCreateB = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'     => 'dm_streak_unsch_b_' . $runTag,
        'title'         => 'Unscheduled Chemical Equilibrium Drill',
        'subject'       => 'Chemistry',
        'schedule_mode' => 'unscheduled',
        'duration'      => 35,
    ]);
    $unschTaskB = (string) ($unschedCreateB['data']['task']['id'] ?? '');

    // Complete overdue Mission A today (2026-11-05 in America/New_York) WITHOUT moving it off 2026-11-04
    $compOvA = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'         => 'dm_streak_comp_a_' . $runTag,
        'task_id'           => $ovTaskA,
        'date'              => '2026-11-04',
        'view_date'         => '2026-11-05',
        'outcome'           => 'completed',
        'expected_revision' => (int) ($unschedCreateB['data']['revision'] ?? 0),
    ]);

    dmtOk(
        $compOvA['status'] === 200
        && (($compOvA['data']['task']['scheduled_date'] ?? '') === '2026-11-04')
        && (($compOvA['data']['task']['completed_study_date'] ?? '') === '2026-11-05')
        && !$studyActivitySvc->isMeaningfulStudyDay($studentRefocusOnly, '2026-11-04')
        && !$studyActivitySvc->isMeaningfulStudyDay($studentRefocusOnly, '2026-11-05')
        && !$studyActivitySvc->isMeaningfulStudyDay($studentRefocusOnly, '2026-11-06'),
        'Completing 1 overdue mission today stamps completed_study_date in student timezone (2026-11-05 NY, not 2026-11-04 scheduled or 2026-11-06 UTC) and NEVER fabricates activity yesterday'
    );

    // Complete second mission (unscheduled Mission B) on 2026-11-05 NY -> REFOCUS-only student reaches >= 2 completed missions on 2026-11-05!
    $compUnschBActId = 'dm_streak_comp_b_' . $runTag;
    $compUnschB = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'         => $compUnschBActId,
        'task_id'           => $unschTaskB,
        'date'              => '',
        'view_date'         => '2026-11-05',
        'outcome'           => 'completed',
        'expected_revision' => (int) ($compOvA['data']['revision'] ?? 0),
    ]);

    $hasRiseTable = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_rise_logs')) === ($p . 'cnm_rise_logs'));
    $riseRowCount = $hasRiseTable
        ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_rise_logs WHERE student_id = %d", $studentRefocusOnly))
        : 0;
    $focusRowCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_focus_sessions WHERE student_id = %d", $studentRefocusOnly));
    $testRowCount  = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_test_scores WHERE student_id = %d", $studentRefocusOnly));

    $streakAfterTwo = $missionStreakSvc->getStreakSummary($studentRefocusOnly);
    $dmGetAfterTwo  = dmtRest('GET', '/refocus/daily-missions');

    dmtOk(
        $compUnschB['status'] === 200
        && $riseRowCount === 0
        && $focusRowCount === 0
        && $testRowCount === 0
        && !$studyActivitySvc->isMeaningfulStudyDay($studentRefocusOnly, '2026-11-04')
        && $studyActivitySvc->isMeaningfulStudyDay($studentRefocusOnly, '2026-11-05')
        && !$studyActivitySvc->isMeaningfulStudyDay($studentRefocusOnly, '2026-11-06')
        && $streakAfterTwo->streakCount === 1
        && (($dmGetAfterTwo['data']['missions_view']['summary']['streak']['status'] ?? '') === 'ok')
        && ((int) ($dmGetAfterTwo['data']['missions_view']['summary']['streak']['current_streak'] ?? -1) === 1),
        'Eligible REFOCUS-only student (0 RISE logs, 0 Focus Blocks, 0 Tests) completing 2 missions on 2026-11-05 NY earns 1-day consistency streak credit without fabricating activity on 2026-11-04 or 2026-11-06'
    );

    // Retry completion of Mission B -> idempotent streak, XP & Win Vault
    $xpBeforeStreakRetry = (int) get_user_meta($studentRefocusOnly, 'cnm_total_xp', true);
    $winsBeforeStreakRetry = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d", $studentRefocusOnly));
    $retryCompUnschB = dmtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'         => $compUnschBActId,
        'task_id'           => $unschTaskB,
        'date'              => '',
        'view_date'         => '2026-11-05',
        'outcome'           => 'completed',
        'expected_revision' => (int) ($compOvA['data']['revision'] ?? 0),
    ]);
    $streakAfterRetry = $missionStreakSvc->getStreakSummary($studentRefocusOnly);
    $xpAfterStreakRetry = (int) get_user_meta($studentRefocusOnly, 'cnm_total_xp', true);
    $winsAfterStreakRetry = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d", $studentRefocusOnly));

    dmtOk(
        $retryCompUnschB['status'] === 200
        && !empty($retryCompUnschB['data']['already_applied'])
        && $streakAfterRetry->streakCount === 1
        && $xpAfterStreakRetry === $xpBeforeStreakRetry
        && $xpAfterStreakRetry === (2 * XPPolicy::DAILY_MISSION)
        && $winsAfterStreakRetry === $winsBeforeStreakRetry
        && $winsAfterStreakRetry === 2,
        'Retrying mission completion keeps consistency streak at 1 and preserves exact XPPolicy::DAILY_MISSION (2 * 150) and Win Vault idempotency'
    );

    // Reopen Mission A -> active completed count on 2026-11-05 drops from 2 to 1 -> no longer a meaningful study day -> streak drops to 0!
    $reopenOvA = dmtRest('POST', '/refocus/daily-missions/task/reopen', [
        'task_id'           => $ovTaskA,
        'date'              => '2026-11-04',
        'view_date'         => '2026-11-05',
        'expected_revision' => (int) ($compUnschB['data']['revision'] ?? 0),
    ]);
    $streakAfterReopen = $missionStreakSvc->getStreakSummaryReadOnly($studentRefocusOnly);
    $dmGetAfterReopen  = dmtRest('GET', '/refocus/daily-missions');

    dmtOk(
        $reopenOvA['status'] === 200
        && !$studyActivitySvc->isMeaningfulStudyDay($studentRefocusOnly, '2026-11-05')
        && $streakAfterReopen->streakCount === 0
        && ((int) ($dmGetAfterReopen['data']['missions_view']['summary']['streak']['current_streak'] ?? -1) === 0),
        'Reopening 1 of the 2 completed missions clears dated completion eligibility for 2026-11-05 and refreshes persisted streak back to 0'
    );

    // Verify preservation of other qualifying activity sources (Focus Session >= 25m, Test Submitted, Full RISE Routine)
    $studentOtherSources = $makeUser('student', 'dm_other_sources', 'Asia/Kolkata');
    $entRepo->grantEntitlement($studentOtherSources, 'refocus', ['source' => 'dmt_other_src', 'is_unlimited' => true]);
    $wpdb->insert($p . 'cnm_focus_sessions', [
        'session_uuid'             => 'fsec_other_src_' . $runTag,
        'student_id'               => $studentOtherSources,
        'planned_duration_seconds' => 1800,
        'duration_seconds'         => 1500,
        'completion_status'        => 'completed',
        'objective'                => 'Alternating Current Deep Focus',
        'started_at'               => '2026-11-02 09:00:00',
        'completed_at'             => '2026-11-02 09:25:00',
    ]);
    $wpdb->insert($p . 'cnm_test_scores', [
        'student_id'       => $studentOtherSources,
        'test_name_custom' => 'Disposable Streak Source Verification Test ' . $runTag,
        'test_scope'       => 'Physics',
        'score_obtained'   => 72.00,
        'max_marks'        => 100.00,
        'score_percentage' => 72.00,
        'attempt_date'     => '2026-11-03',
        'submitted_at'     => '2026-11-03 14:00:00',
    ]);
    $riseQualifiesOk = true;
    if ($hasRiseTable) {
        $wpdb->insert($p . 'cnm_rise_logs', [
            'student_id'                => $studentOtherSources,
            'logged_date'               => '2026-11-04',
            'morning_routine_completed' => 1,
            'study_routine_completed'   => 1,
            'evening_routine_completed' => 1,
        ]);
        $riseQualifiesOk = $studyActivitySvc->isMeaningfulStudyDay($studentOtherSources, '2026-11-04');
    }
    dmtOk(
        $studyActivitySvc->isMeaningfulStudyDay($studentOtherSources, '2026-11-02')
        && $studyActivitySvc->isMeaningfulStudyDay($studentOtherSources, '2026-11-03')
        && $riseQualifiesOk,
        'Existing qualifying streak activity sources preserved: >=25m Focus Session (2026-11-02), Test Submitted (2026-11-03), and full RISE routine (2026-11-04)'
    );

    // =========================================================================
    // AREA 12: Real Database-Boundary Query Failures (SHOW TABLES & SELECT Errors)
    //          vs Genuinely Empty Successful Zero Reads
    // =========================================================================
    echo "\n--- Area 12: Real Database-Boundary Query Failures (\$wpdb / MySQL Errors) vs Genuinely Empty Zero Reads ---\n";
    $studentDbBoundary = $makeUser('student', 'dm_db_boundary', 'Asia/Kolkata');
    $entRepo->grantEntitlement($studentDbBoundary, 'refocus', ['source' => 'dmt_db_boundary', 'is_unlimited' => true]);
    update_user_meta($studentDbBoundary, 'cnm_student_entitlements', ['REFOCUS']);
    update_user_meta($studentDbBoundary, 'cnm_test_simulated_now_iso', '2026-11-05T10:00:00+05:30');
    wp_set_current_user($studentDbBoundary);

    // Seed 1 active mission on 2026-11-05 so next_mission is populated while Focus Blocks, Wins & Streaks remain genuinely empty (0 rows)
    $dbTaskCreate = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id' => 'dm_db_bound_task_' . $runTag,
        'title'     => 'Alternating Current Phasor Diagram Sheet',
        'subject'   => 'Physics',
        'date'      => '2026-11-05',
        'duration'  => 45,
    ]);

    // 12a. Genuinely empty successful reads -> must return status='ok' and display zero cleanly
    $emptyOkRes = dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-05']);
    $emptyOkSum = $emptyOkRes['data']['missions_view']['summary'] ?? [];
    dmtOk(
        $emptyOkRes['status'] === 200
        && (($emptyOkSum['recorded_study_time']['status'] ?? '') === 'ok')
        && (($emptyOkSum['recorded_study_time']['minutes'] ?? -1) === 0)
        && (($emptyOkSum['recorded_study_time']['formatted'] ?? '') === '0m')
        && (($emptyOkSum['wins']['status'] ?? '') === 'ok')
        && (($emptyOkSum['wins']['count'] ?? -1) === 0)
        && (($emptyOkSum['wins']['formatted'] ?? '') === '0 wins')
        && (($emptyOkSum['streak']['status'] ?? '') === 'ok')
        && (($emptyOkSum['streak']['current_streak'] ?? -1) === 0)
        && (($emptyOkSum['streak']['formatted'] ?? '') === '0 days'),
        'Genuinely empty successful database reads (0 rows, last_error="") return status="ok" and display 0m, 0 wins, and 0 days accurately'
    );

    /**
     * Helper to inject a REAL MySQL query failure at the WordPress `$wpdb` SQL boundary
     * (rewriting matching queries to select from a nonexistent table so `mysqli_query` fails
     * and sets `$wpdb->last_error` genuinely — never using `setSimulatedFailure()`).
     */
    $withRealMysqlFailure = static function (callable $shouldFailQuery, callable $assertionBody) use ($wpdb): mixed {
        $filter = static function (string $sql) use ($shouldFailQuery): string {
            if (str_contains($sql, '__cnm_forced_real_mysql_boundary_error__')) {
                return $sql;
            }
            if ($shouldFailQuery($sql)) {
                return 'SELECT * FROM __cnm_forced_real_mysql_boundary_error__';
            }
            return $sql;
        };
        add_filter('query', $filter, 9999);
        try {
            return $assertionBody();
        } finally {
            remove_filter('query', $filter, 9999);
            $wpdb->last_error = '';
        }
    };

    // 12b. Real DB failures on Focus Blocks: (i) SHOW TABLES LIKE '%cnm_focus_sessions%' and (ii) SELECT FROM cnm_focus_sessions
    $focusShowFailRes = $withRealMysqlFailure(
        static fn(string $sql): bool => stripos($sql, 'SHOW TABLES') !== false && stripos($sql, 'cnm_focus_sessions') !== false,
        static fn(): array => dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-05'])
    );
    $focusSelectFailRes = $withRealMysqlFailure(
        static fn(string $sql): bool => stripos($sql, 'SELECT') !== false && stripos($sql, 'cnm_focus_sessions') !== false,
        static fn(): array => dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-05'])
    );
    $fsVm1 = $focusShowFailRes['data']['missions_view'] ?? [];
    $fsVm2 = $focusSelectFailRes['data']['missions_view'] ?? [];
    $fsRec1 = $fsVm1['summary']['recorded_study_time'] ?? [];
    $fsRec2 = $fsVm2['summary']['recorded_study_time'] ?? [];
    dmtOk(
        $focusShowFailRes['status'] === 200
        && (($fsRec1['status'] ?? '') === 'unavailable')
        && array_key_exists('minutes', $fsRec1) && $fsRec1['minutes'] === null
        && (($fsRec1['formatted'] ?? '') === 'Unavailable')
        && (($fsVm1['next_mission']['focus_sessions']['status'] ?? '') === 'unavailable')
        && $focusSelectFailRes['status'] === 200
        && (($fsRec2['status'] ?? '') === 'unavailable')
        && array_key_exists('minutes', $fsRec2) && $fsRec2['minutes'] === null
        && (($fsRec2['formatted'] ?? '') === 'Unavailable')
        && (($fsVm2['next_mission']['focus_sessions']['status'] ?? '') === 'unavailable'),
        'Real MySQL errors on Focus Block SHOW TABLES and SELECT both return status="unavailable" (minutes=null, formatted="Unavailable") and NEVER substitute 0m'
    );

    // 12c. Real DB failures on Win Vault: (i) SHOW TABLES LIKE '%cnm_win_vault%' and (ii) SELECT FROM cnm_win_vault
    $winShowFailRes = $withRealMysqlFailure(
        static fn(string $sql): bool => stripos($sql, 'SHOW TABLES') !== false && stripos($sql, 'cnm_win_vault') !== false,
        static fn(): array => dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-05'])
    );
    $winSelectFailRes = $withRealMysqlFailure(
        static fn(string $sql): bool => stripos($sql, 'SELECT') !== false && stripos($sql, 'cnm_win_vault') !== false,
        static fn(): array => dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-05'])
    );
    $wvVm1 = $winShowFailRes['data']['missions_view'] ?? [];
    $wvVm2 = $winSelectFailRes['data']['missions_view'] ?? [];
    $wvWins1 = $wvVm1['summary']['wins'] ?? [];
    $wvWins2 = $wvVm2['summary']['wins'] ?? [];
    dmtOk(
        $winShowFailRes['status'] === 200
        && (($wvWins1['status'] ?? '') === 'unavailable')
        && array_key_exists('count', $wvWins1) && $wvWins1['count'] === null
        && (($wvWins1['formatted'] ?? '') === 'Unavailable')
        && (($wvVm1['screen_state']['recorded_wins_status'] ?? '') === 'unavailable')
        && $winSelectFailRes['status'] === 200
        && (($wvWins2['status'] ?? '') === 'unavailable')
        && array_key_exists('count', $wvWins2) && $wvWins2['count'] === null
        && (($wvVm2['screen_state']['recorded_wins_status'] ?? '') === 'unavailable'),
        'Real MySQL errors on Win Vault SHOW TABLES and SELECT both return status="unavailable" (count=null) and NEVER substitute 0 wins'
    );

    // 12d. Real DB failures on Streaks: (i) SHOW TABLES LIKE '%cnm_streaks%' and (ii) SELECT FROM cnm_streaks
    $streakShowFailRes = $withRealMysqlFailure(
        static fn(string $sql): bool => stripos($sql, 'SHOW TABLES') !== false && stripos($sql, 'cnm_streaks') !== false,
        static fn(): array => dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-05'])
    );
    $streakSelectFailRes = $withRealMysqlFailure(
        static fn(string $sql): bool => stripos($sql, 'SELECT') !== false && stripos($sql, 'cnm_streaks') !== false,
        static fn(): array => dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-05'])
    );
    $stVm1 = $streakShowFailRes['data']['missions_view'] ?? [];
    $stVm2 = $streakSelectFailRes['data']['missions_view'] ?? [];
    $stSum1 = $stVm1['summary']['streak'] ?? [];
    $stSum2 = $stVm2['summary']['streak'] ?? [];
    dmtOk(
        $streakShowFailRes['status'] === 200
        && (($stSum1['status'] ?? '') === 'unavailable')
        && array_key_exists('current_streak', $stSum1) && $stSum1['current_streak'] === null
        && (($stSum1['formatted'] ?? '') === 'Unavailable')
        && $streakSelectFailRes['status'] === 200
        && (($stSum2['status'] ?? '') === 'unavailable')
        && array_key_exists('current_streak', $stSum2) && $stSum2['current_streak'] === null
        && (($stSum2['formatted'] ?? '') === 'Unavailable'),
        'Real MySQL errors on Streak SHOW TABLES and SELECT both return status="unavailable" (current_streak=null, formatted="Unavailable") and NEVER substitute 0 days'
    );

    // 12e. Real DB failures on core canonical planner store (SELECT cnm_universal_tool_states) & course catalog table check -> HTTP 503 unavailable
    $coreToolFailRes = $withRealMysqlFailure(
        static fn(string $sql): bool => stripos($sql, 'SELECT') !== false && stripos($sql, 'cnm_universal_tool_states') !== false,
        static fn(): array => dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-05'])
    );
    $catalogShowFailRes = $withRealMysqlFailure(
        static fn(string $sql): bool => stripos($sql, 'SHOW TABLES') !== false && stripos($sql, 'cnm_courses') !== false,
        static fn(): array => dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-05'])
    );
    dmtOk(
        $coreToolFailRes['status'] === 503
        && (($coreToolFailRes['data']['status'] ?? '') === 'unavailable')
        && $catalogShowFailRes['status'] === 503
        && (($catalogShowFailRes['data']['status'] ?? '') === 'unavailable'),
        'Real MySQL errors on canonical cnm_universal_tool_states SELECT and course catalog SHOW TABLES return HTTP 503 status="unavailable"'
    );

    // 12f. Confirm post-failure recovery immediately returns genuine zeros again
    $recoveredZeroRes = dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-05']);
    $recZeroSum = $recoveredZeroRes['data']['missions_view']['summary'] ?? [];
    dmtOk(
        $recoveredZeroRes['status'] === 200
        && (($recZeroSum['recorded_study_time']['status'] ?? '') === 'ok')
        && (($recZeroSum['recorded_study_time']['minutes'] ?? -1) === 0)
        && (($recZeroSum['wins']['status'] ?? '') === 'ok')
        && (($recZeroSum['wins']['count'] ?? -1) === 0)
        && (($recZeroSum['streak']['status'] ?? '') === 'ok')
        && (($recZeroSum['streak']['current_streak'] ?? -1) === 0),
        'After DB boundary errors clear, genuinely empty reads immediately recover to status="ok" with 0m, 0 wins, and 0 days'
    );

    // =========================================================================
    // AREA 13: Completion-Replay Reward Binding to Original Objective Version
    //          & Immutable Evidence + Genuinely Missing Original-Reward Recovery
    // =========================================================================
    echo "\n--- Area 13: Completion-Replay Reward Binding & Missing-Reward Recovery ---\n";
    $studentReplay = $makeUser('student', 'dm_replay_reward_binding', 'Asia/Kolkata');
    $entRepo->grantEntitlement($studentReplay, 'refocus', ['source' => 'dmt_replay_reward_test', 'is_unlimited' => true]);
    update_user_meta($studentReplay, 'cnm_student_entitlements', ['REFOCUS']);
    update_user_meta($studentReplay, 'cnm_test_simulated_now_iso', '2026-11-05T10:00:00+05:30');
    wp_set_current_user($studentReplay);

    // 13a. Focused regression:
    //  1) Complete version 1 and capture XP/win totals.
    //  2) Change the objective, producing unfinished version 2.
    //  3) Replay the original completion request.
    //  4) Verify version 2 remains unfinished, with zero additional XP and zero new wins.
    //  5) Complete version 2 through a fresh action and verify its legitimate reward occurs exactly once.
    $m1CreateRes = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'            => 'dm_rep_m1_create_' . $runTag,
        'title'                => 'Electrostatics Gauss Law Sheet v1',
        'subject'              => 'Physics',
        'objective'            => 'Solve 15 Gauss law problems',
        'completion_criterion' => 'All 15 Gauss law derivations checked',
        'date'                 => '2026-11-05',
        'duration'             => 45,
    ]);
    $m1TaskId = (string) ($m1CreateRes['data']['task']['id'] ?? '');

    $v1CompleteAct = 'dm_rep_m1_comp_v1_' . $runTag;
    $v1CompletePayload = [
        'action_id'           => $v1CompleteAct,
        'task_id'             => $m1TaskId,
        'date'                => '2026-11-05',
        'view_date'           => '2026-11-05',
        'outcome'             => 'completed',
        'confirmed_condition' => true,
        'note'                => 'Completed all 15 Gauss law derivations in v1.',
        'expected_revision'   => (int) ($m1CreateRes['data']['revision'] ?? 0),
    ];
    $m1CompV1Res = dmtRest('POST', '/refocus/daily-missions/task/outcome', $v1CompletePayload);

    $xpAfterV1 = (int) get_user_meta($studentReplay, 'cnm_total_xp', true);
    $xpTxAfterV1 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d",
        $studentReplay
    ));
    $winsAfterV1 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d",
        $studentReplay
    ));
    $v1WinExists = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d AND event_key = %s",
        $studentReplay,
        "mission_{$studentReplay}_{$m1TaskId}_v1"
    ));

    dmtOk(
        $m1CompV1Res['status'] === 200
        && !empty($m1CompV1Res['data']['task']['is_completed'])
        && (int) ($m1CompV1Res['data']['task']['objective_version'] ?? 0) === 1
        && $xpAfterV1 === XPPolicy::DAILY_MISSION
        && $xpTxAfterV1 === 1
        && $winsAfterV1 === 1
        && $v1WinExists === 1,
        'Step 1: Completing version 1 awards 150 XP and 1 Win Vault entry bound to objective_version 1'
    );

    // Step 2: Change the objective -> produces unfinished version 2
    $m1UpdateToV2Res = dmtRest('POST', '/refocus/daily-missions/task/update', [
        'task_id'              => $m1TaskId,
        'current_date'         => '2026-11-05',
        'new_date'             => '2026-11-05',
        'title'                => 'Electrostatics Potential & Capacitance v2',
        'objective'            => 'Solve 20 potential energy and dielectric slab problems',
        'completion_criterion' => 'All 20 dielectric slab problems verified',
        'expected_revision'    => (int) ($m1CompV1Res['data']['revision'] ?? 0),
    ]);
    $revAtUnfinishedV2 = (int) ($m1UpdateToV2Res['data']['revision'] ?? 0);

    dmtOk(
        $m1UpdateToV2Res['status'] === 200
        && !empty($m1UpdateToV2Res['data']['reset_completion'])
        && empty($m1UpdateToV2Res['data']['task']['is_completed'])
        && (($m1UpdateToV2Res['data']['task']['status'] ?? '') === 'Not Started')
        && ($m1UpdateToV2Res['data']['task']['outcome_state'] ?? null) === null
        && (int) ($m1UpdateToV2Res['data']['task']['objective_version'] ?? 0) === 2,
        'Step 2: Changing the objective resets completion and produces unfinished objective_version 2'
    );

    // Step 3: Replay the original version 1 completion request
    $m1ReplayV1OnV2Res = dmtRest('POST', '/refocus/daily-missions/task/outcome', $v1CompletePayload);
    $m1GetAfterReplay = dmtRest('GET', '/refocus/daily-missions', ['date' => '2026-11-05']);

    $xpAfterReplayOnV2 = (int) get_user_meta($studentReplay, 'cnm_total_xp', true);
    $xpTxAfterReplayOnV2 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d",
        $studentReplay
    ));
    $winsAfterReplayOnV2 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d",
        $studentReplay
    ));
    $v2XpRowsAfterV1Replay = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d AND source_id = %s",
        $studentReplay,
        "mission_complete_{$m1TaskId}_v2"
    ));
    $v2WinRowsAfterV1Replay = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d AND event_key = %s",
        $studentReplay,
        "mission_{$studentReplay}_{$m1TaskId}_v2"
    ));

    $replayedNextMission = $m1GetAfterReplay['data']['missions_view']['next_mission'] ?? [];
    dmtOk(
        $m1ReplayV1OnV2Res['status'] === 200
        && !empty($m1ReplayV1OnV2Res['data']['already_applied'])
        && (int) ($m1ReplayV1OnV2Res['data']['committed_objective_version'] ?? 0) === 1
        && (int) ($m1ReplayV1OnV2Res['data']['revision'] ?? -1) === $revAtUnfinishedV2
        && empty($m1ReplayV1OnV2Res['data']['task']['is_completed'])
        && (($m1ReplayV1OnV2Res['data']['task']['status'] ?? '') === 'Not Started')
        && ($m1ReplayV1OnV2Res['data']['task']['outcome_state'] ?? null) === null
        && (int) ($m1ReplayV1OnV2Res['data']['task']['objective_version'] ?? 0) === 2
        && (($replayedNextMission['id'] ?? '') === $m1TaskId)
        && empty($replayedNextMission['is_completed'])
        && (int) ($replayedNextMission['objective_version'] ?? 0) === 2
        && $xpAfterReplayOnV2 === $xpAfterV1
        && $xpTxAfterReplayOnV2 === $xpTxAfterV1
        && $winsAfterReplayOnV2 === $winsAfterV1
        && $v2XpRowsAfterV1Replay === 0
        && $v2WinRowsAfterV1Replay === 0,
        'Steps 3 & 4: Replaying version 1 completion after objective change leaves version 2 unfinished with 0 additional XP and 0 new wins'
    );

    // Step 5: Complete version 2 through a fresh action and verify its legitimate reward occurs exactly once
    $v2CompleteAct = 'dm_rep_m1_comp_v2_' . $runTag;
    $v2CompletePayload = [
        'action_id'           => $v2CompleteAct,
        'task_id'             => $m1TaskId,
        'date'                => '2026-11-05',
        'view_date'           => '2026-11-05',
        'outcome'             => 'completed',
        'confirmed_condition' => true,
        'note'                => 'Completed all 20 dielectric slab problems in v2.',
        'expected_revision'   => $revAtUnfinishedV2,
    ];
    $m1CompV2Res = dmtRest('POST', '/refocus/daily-missions/task/outcome', $v2CompletePayload);
    $xpAfterFreshV2 = (int) get_user_meta($studentReplay, 'cnm_total_xp', true);
    $winsAfterFreshV2 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d",
        $studentReplay
    ));
    $v2WinRow = $wpdb->get_row($wpdb->prepare(
        "SELECT title, evidence_reference, metadata_json FROM {$p}cnm_win_vault WHERE student_id = %d AND event_key = %s",
        $studentReplay,
        "mission_{$studentReplay}_{$m1TaskId}_v2"
    ), ARRAY_A);
    $v2WinMeta = is_array($v2WinRow) ? (json_decode((string) ($v2WinRow['metadata_json'] ?? '{}'), true) ?: []) : [];

    // Also replay version 2's fresh completion action once to confirm exact-once idempotency
    $m1CompV2ReplayRes = dmtRest('POST', '/refocus/daily-missions/task/outcome', $v2CompletePayload);
    $xpAfterV2Replay = (int) get_user_meta($studentReplay, 'cnm_total_xp', true);
    $winsAfterV2Replay = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d",
        $studentReplay
    ));

    dmtOk(
        $m1CompV2Res['status'] === 200
        && !empty($m1CompV2Res['data']['task']['is_completed'])
        && (int) ($m1CompV2Res['data']['task']['objective_version'] ?? 0) === 2
        && ($xpAfterFreshV2 - $xpAfterV1) === XPPolicy::DAILY_MISSION
        && ($winsAfterFreshV2 - $winsAfterV1) === 1
        && is_array($v2WinRow)
        && (($v2WinRow['title'] ?? '') === 'Mission Completed: Electrostatics Potential & Capacitance v2')
        && (($v2WinRow['evidence_reference'] ?? '') === 'Self-reported criterion met: All 20 dielectric slab problems verified')
        && (int) ($v2WinMeta['objective_version'] ?? 0) === 2
        && $m1CompV2ReplayRes['status'] === 200
        && !empty($m1CompV2ReplayRes['data']['already_applied'])
        && $xpAfterV2Replay === $xpAfterFreshV2
        && $winsAfterV2Replay === $winsAfterFreshV2,
        'Step 5: Completing version 2 through a fresh action awards its legitimate _v2 XP and Win Vault entry exactly once'
    );

    // 13b. Preserve recovery of genuinely missing rewards for the original completion using strictly v1 immutable evidence
    $m2CreateRes = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'            => 'dm_rep_m2_create_' . $runTag,
        'title'                => 'Thermodynamics First Law v1',
        'subject'              => 'Chemistry',
        'objective'            => 'Complete 12 PV-diagram work problems',
        'completion_criterion' => 'All 12 PV work integrals solved',
        'date'                 => '2026-11-05',
        'duration'             => 40,
    ]);
    $m2TaskId = (string) ($m2CreateRes['data']['task']['id'] ?? '');

    $m2V1Act = 'dm_rep_m2_comp_v1_' . $runTag;
    $m2V1Payload = [
        'action_id'           => $m2V1Act,
        'task_id'             => $m2TaskId,
        'date'                => '2026-11-05',
        'view_date'           => '2026-11-05',
        'outcome'             => 'completed',
        'confirmed_condition' => true,
        'note'                => 'Solved all 12 PV integrals at 10:00 IST.',
        'expected_revision'   => (int) ($m2CreateRes['data']['revision'] ?? 0),
    ];
    $m2CompV1Res = dmtRest('POST', '/refocus/daily-missions/task/outcome', $m2V1Payload);
    $m2V1OriginalCompletedAt = (string) ($m2CompV1Res['data']['task']['completed_at'] ?? '');

    // Simulate transient reward-persistence failure on Mission 2's v1 completion after canonical planner commit
    $wpdb->delete($p . 'cnm_xp_transactions', [
        'student_id' => $studentReplay,
        'source_id'  => "mission_complete_{$m2TaskId}_v1",
    ]);
    update_user_meta($studentReplay, 'cnm_total_xp', $xpAfterV2Replay);
    $wpdb->delete($p . 'cnm_win_vault', [
        'student_id' => $studentReplay,
        'event_key'  => "mission_{$studentReplay}_{$m2TaskId}_v1",
    ]);

    // Advance simulated clock and change Mission 2's objective to unfinished Version 2 BEFORE replaying v1's action
    update_user_meta($studentReplay, 'cnm_test_simulated_now_iso', '2026-11-05T15:30:00+05:30');
    $m2UpdateToV2Res = dmtRest('POST', '/refocus/daily-missions/task/update', [
        'task_id'              => $m2TaskId,
        'current_date'         => '2026-11-05',
        'new_date'             => '2026-11-05',
        'title'                => 'Thermodynamics Carnot & Entropy v2',
        'objective'            => 'Complete 18 entropy and second-law problems',
        'completion_criterion' => 'All 18 second-law proofs verified',
        'expected_revision'    => (int) ($m2CompV1Res['data']['revision'] ?? 0),
    ]);

    $xpBeforeM2Recovery = (int) get_user_meta($studentReplay, 'cnm_total_xp', true);
    $winsBeforeM2Recovery = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d",
        $studentReplay
    ));

    // Replay Mission 2's original v1 completion action -> recovers ONLY missing _v1 rewards with v1's immutable evidence!
    $m2RecoverV1Res = dmtRest('POST', '/refocus/daily-missions/task/outcome', $m2V1Payload);
    $xpAfterM2Recovery = (int) get_user_meta($studentReplay, 'cnm_total_xp', true);
    $winsAfterM2Recovery = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d",
        $studentReplay
    ));
    $recoveredM2V1Win = $wpdb->get_row($wpdb->prepare(
        "SELECT title, evidence_reference, created_at, metadata_json FROM {$p}cnm_win_vault WHERE student_id = %d AND event_key = %s",
        $studentReplay,
        "mission_{$studentReplay}_{$m2TaskId}_v1"
    ), ARRAY_A);
    $recoveredM2V1Meta = is_array($recoveredM2V1Win) ? (json_decode((string) ($recoveredM2V1Win['metadata_json'] ?? '{}'), true) ?: []) : [];
    $m2V2WinCountDuringRecovery = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d AND event_key = %s",
        $studentReplay,
        "mission_{$studentReplay}_{$m2TaskId}_v2"
    ));

    dmtOk(
        $m2RecoverV1Res['status'] === 200
        && !empty($m2RecoverV1Res['data']['already_applied'])
        && !empty($m2RecoverV1Res['data']['rewards']['xp_awarded'])
        && !empty($m2RecoverV1Res['data']['rewards']['win_recorded'])
        && empty($m2RecoverV1Res['data']['task']['is_completed'])
        && (int) ($m2RecoverV1Res['data']['task']['objective_version'] ?? 0) === 2
        && ($xpAfterM2Recovery - $xpBeforeM2Recovery) === XPPolicy::DAILY_MISSION
        && ($winsAfterM2Recovery - $winsBeforeM2Recovery) === 1
        && is_array($recoveredM2V1Win)
        && (($recoveredM2V1Win['title'] ?? '') === 'Mission Completed: Thermodynamics First Law v1')
        && (($recoveredM2V1Win['evidence_reference'] ?? '') === 'Self-reported criterion met: All 12 PV work integrals solved')
        && (($recoveredM2V1Win['created_at'] ?? '') === $m2V1OriginalCompletedAt)
        && (int) ($recoveredM2V1Meta['objective_version'] ?? 0) === 1
        && (($recoveredM2V1Meta['objective'] ?? '') === 'Complete 12 PV-diagram work problems')
        && $m2V2WinCountDuringRecovery === 0,
        'Replay recovers genuinely missing _v1 XP and _v1 Win Vault row using strictly v1 immutable evidence & original timestamp while keeping v2 unfinished with 0 _v2 rewards'
    );

    // 13c. Explicitly reopened completion at version 1 does NOT mint missing rewards on stale replay
    $m3CreateRes = dmtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'            => 'dm_rep_m3_create_' . $runTag,
        'title'                => 'Calculus Definite Integrals v1',
        'subject'              => 'Mathematics',
        'completion_criterion' => 'Solve 10 King property integrals',
        'date'                 => '2026-11-05',
        'duration'             => 35,
    ]);
    $m3TaskId = (string) ($m3CreateRes['data']['task']['id'] ?? '');
    $m3V1Act = 'dm_rep_m3_comp_v1_' . $runTag;
    $m3V1Payload = [
        'action_id'           => $m3V1Act,
        'task_id'             => $m3TaskId,
        'date'                => '2026-11-05',
        'outcome'             => 'completed',
        'confirmed_condition' => true,
        'expected_revision'   => (int) ($m3CreateRes['data']['revision'] ?? 0),
    ];
    $m3CompRes = dmtRest('POST', '/refocus/daily-missions/task/outcome', $m3V1Payload);

    // Simulate missing v1 reward, then student explicitly reopens v1
    $wpdb->delete($p . 'cnm_xp_transactions', [
        'student_id' => $studentReplay,
        'source_id'  => "mission_complete_{$m3TaskId}_v1",
    ]);
    update_user_meta($studentReplay, 'cnm_total_xp', $xpAfterM2Recovery);
    $wpdb->delete($p . 'cnm_win_vault', [
        'student_id' => $studentReplay,
        'event_key'  => "mission_{$studentReplay}_{$m3TaskId}_v1",
    ]);
    $m3ReopenRes = dmtRest('POST', '/refocus/daily-missions/task/reopen', [
        'task_id'           => $m3TaskId,
        'date'              => '2026-11-05',
        'expected_revision' => (int) ($m3CompRes['data']['revision'] ?? 0),
    ]);

    $m3StaleReplayRes = dmtRest('POST', '/refocus/daily-missions/task/outcome', $m3V1Payload);
    $xpAfterM3StaleReplay = (int) get_user_meta($studentReplay, 'cnm_total_xp', true);
    $winsAfterM3StaleReplay = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d",
        $studentReplay
    ));

    dmtOk(
        $m3ReopenRes['status'] === 200
        && $m3StaleReplayRes['status'] === 200
        && !empty($m3StaleReplayRes['data']['already_applied'])
        && empty($m3StaleReplayRes['data']['task']['is_completed'])
        && empty($m3StaleReplayRes['data']['rewards']['xp_awarded'])
        && empty($m3StaleReplayRes['data']['rewards']['win_recorded'])
        && $xpAfterM3StaleReplay === $xpAfterM2Recovery
        && $winsAfterM3StaleReplay === $winsAfterM2Recovery,
        'Explicitly reopened version 1 completion marks its action retracted so stale replay leaves task open and mints 0 rewards'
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
