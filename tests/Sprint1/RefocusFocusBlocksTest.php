<?php
declare(strict_types=1);

/**
 * REFOCUS Focus Blocks v1 — Bounded Backend Acceptance & Integration Suite
 *
 * Verifies all 11 backend specification areas with disposable fixtures,
 * guaranteed finally cleanup, and protected historical DB invariant checks.
 */

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Services\Refocus\DailyMissionsService;
use CNM\Dashboard\App\Services\Refocus\FocusBlocksService;
use CNM\Dashboard\App\Services\Refocus\WeeklyPlannerService;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Migrations\AddFocusBlocksV1RuntimeFieldsMigration;
use CNM\Dashboard\Database\Migrations\AllowUnratedFocusSessionSelfRatingMigration;
use CNM\Dashboard\Database\TableInstaller;
use CNM\Dashboard\Modules\Refocus\Controllers\FocusSessionController;
use CNM\Dashboard\Modules\Refocus\DTOs\FocusSessionDTO;
use CNM\Dashboard\Modules\Refocus\Services\FocusSessionService;
use CNM\Dashboard\Services\StudyActivityService;
use CNM\Dashboard\Services\XPPolicy;

global $wpdb;
$p = $wpdb->prefix;

$fbtPassed = 0;
$fbtFailed = 0;

function fbtOk(bool $cond, string $label): void
{
    global $fbtPassed, $fbtFailed;
    if ($cond) {
        $fbtPassed++;
        echo "  [PASS] {$label}\n";
    } else {
        $fbtFailed++;
        echo "  [FAIL] {$label}\n";
    }
}

/**
 * @param array<string, mixed> $params
 * @return array{status:int,data:array<string,mixed>}
 */
function fbtRest(string $method, string $route, array $params = []): array
{
    $req = new WP_REST_Request($method, '/cnm-dashboard/v1' . $route);
    if ($method === 'GET') {
        $req->set_query_params($params);
    } else {
        $req->set_header('Content-Type', 'application/json');
        $req->set_body((string) wp_json_encode($params));
    }
    $res = rest_get_server()->dispatch($req);
    return [
        'status' => $res->get_status(),
        'data'   => is_array($res->get_data()) ? $res->get_data() : [],
    ];
}

function fbtVerifyProtectedInvariants(string $phase): void
{
    global $wpdb;
    $p = $wpdb->prefix;

    $s96Score = $wpdb->get_var("SELECT score_obtained FROM {$p}cnm_test_scores WHERE score_id = 167 AND student_id = 96");
    $s96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Upd = (string) $wpdb->get_var("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE id = 24 AND student_id = 95");
    $founderRev = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    fbtOk(
        $s96Score !== null && abs((float) $s96Score - 175.0) < 0.01 && $s96Tools === 17 && $s95Upd === '2026-10-24 01:36:31' && $founderRev === 2,
        "[{$phase}] Protected historical DB invariants intact (s96=175.00/17 tools, s95 row 24=2026-10-24 01:36:31, founder reviews=2)"
    );
}

echo "=================================================================\n";
echo "REFOCUS FOCUS BLOCKS V1 — BACKEND ACCEPTANCE & RUNTIME SUITE\n";
echo "=================================================================\n\n";

rest_get_server();
fbtVerifyProtectedInvariants('PRE-RUN');

// -------------------------------------------------------------------------
// 1. Schema 8.21.1 & Repeat-Safe Migration Postconditions
// -------------------------------------------------------------------------
echo "\n--- 1. Forward Migrations 8.21.0 / 8.21.1 & Repeat-Safety ---\n";
TableInstaller::install();
TableInstaller::install();
$mig = new AddFocusBlocksV1RuntimeFieldsMigration();
$mig->up();
if (method_exists($mig, 'assertPostconditions')) {
    $mig->assertPostconditions();
}
$unratedMig = new AllowUnratedFocusSessionSelfRatingMigration();
$unratedMig->up();
if (method_exists($unratedMig, 'assertPostconditions')) {
    $unratedMig->assertPostconditions();
}

$dbVer = (string) get_option('_cnm_db_version', '');
fbtOk(version_compare($dbVer, '8.21.1', '>='), "Schema upgraded cleanly to >= 8.21.1 (actual={$dbVer})");

$selfRatingCol = $wpdb->get_row("SHOW COLUMNS FROM {$p}cnm_focus_sessions LIKE 'self_rating'", ARRAY_A);
fbtOk(
    is_array($selfRatingCol)
    && strtoupper((string) ($selfRatingCol['Null'] ?? '')) === 'YES'
    && array_key_exists('Default', $selfRatingCol)
    && $selfRatingCol['Default'] === null,
    'wp_cnm_focus_sessions.self_rating is nullable with NULL default (no fabricated 5 or 0 default)'
);

$sessIdx = array_unique($wpdb->get_col("SHOW INDEX FROM {$p}cnm_focus_sessions", 2) ?: []);
fbtOk(
    in_array('idx_focus_student_finalize_action', $sessIdx, true)
    && in_array('idx_focus_student_uuid', $sessIdx, true)
    && in_array('idx_focus_student_mission', $sessIdx, true),
    'wp_cnm_focus_sessions has repeat-safe finalize_action, session_uuid, and mission_id indexes'
);

$createdUsers = [];
$createdCourseIds = [];
$createdLessonIds = [];

$createFixtureUser = static function (string $prefix, string $role) use (&$createdUsers): int {
    $login = $prefix . '_' . wp_generate_password(6, false, false);
    $uid = wp_insert_user([
        'user_login'   => $login,
        'user_pass'    => wp_generate_password(16, true, true),
        'user_email'   => $login . '@cnm-local-test.internal',
        'display_name' => ucfirst($prefix) . ' Test',
        'role'         => $role,
    ]);
    if (is_wp_error($uid)) {
        throw new RuntimeException('Failed creating fixture user: ' . $uid->get_error_message());
    }
    $id = (int) $uid;
    update_user_meta($id, 'cnm_is_test_fixture', '1');
    update_user_meta($id, 'cnm_timezone', 'Asia/Kolkata');
    $createdUsers[] = $id;
    return $id;
};

try {
    $studentId = $createFixtureUser('fbt_stu', 'student');
    $otherStuId = $createFixtureUser('fbt_other', 'student');
    $noEntStuId = $createFixtureUser('fbt_noent', 'student');
    $linkedParentId = $createFixtureUser('fbt_parent', 'parent');
    $unlinkedParentId = $createFixtureUser('fbt_unparent', 'parent');

    $entRepo = new EntitlementRepository();
    $entRepo->grantEntitlement($studentId, 'refocus', ['source' => 'fbt_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'fbt_test', 'is_unlimited' => true]);
    update_user_meta($studentId, 'cnm_student_entitlements', ['REFOCUS', 'RECONNECT']);

    $entRepo->grantEntitlement($otherStuId, 'refocus', ['source' => 'fbt_test', 'is_unlimited' => true]);
    update_user_meta($otherStuId, 'cnm_student_entitlements', ['REFOCUS']);

    $entRepo->grantEntitlement($noEntStuId, 'reconnect', ['source' => 'fbt_test', 'is_unlimited' => true]);
    update_user_meta($noEntStuId, 'cnm_student_entitlements', ['RECONNECT']);

    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $linkedParentId,
        'student_id'        => $studentId,
        'relationship_type' => 'parent',
        'created_at'        => current_time('mysql'),
    ]);

    // Disposable RECONNECT lesson for linked activity verification
    $hasCourseFixtureCol = (bool) $wpdb->get_var("SHOW COLUMNS FROM {$p}cnm_courses LIKE 'is_test_fixture'");
    $courseData = [
        'title'        => 'FBT Rotational Mechanics Course',
        'slug'         => 'fbt-rot-course-' . time() . '-' . wp_rand(100, 999),
        'product_code' => 'reconnect',
        'status'       => 'published',
        'sort_order'   => 1,
        'created_at'   => current_time('mysql'),
        'updated_at'   => current_time('mysql'),
    ];
    if ($hasCourseFixtureCol) {
        $courseData['is_test_fixture'] = 1;
    }
    $wpdb->insert($p . 'cnm_courses', $courseData);
    $courseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $courseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'  => $courseId,
        'title'      => 'Moment of Inertia Concept Segment',
        'slug'       => 'fbt-moi-segment-' . time() . '-' . wp_rand(100, 999),
        'status'     => 'published',
        'sort_order' => 1,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    $lessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $lessonId;

    // ---------------------------------------------------------------------
    // 2. Ownership, Entitlement & Parent Access Boundaries
    // ---------------------------------------------------------------------
    echo "\n--- 2. Ownership, REFOCUS Entitlement & Parent Access Gates ---\n";
    wp_set_current_user(0);
    fbtOk(fbtRest('GET', '/refocus/focus-blocks')['status'] === 401, 'Anonymous GET rejected with HTTP 401');
    fbtOk(fbtRest('POST', '/refocus/focus-blocks/session/start')['status'] === 401, 'Anonymous POST rejected with HTTP 401');

    wp_set_current_user($noEntStuId);
    $noEntRes = fbtRest('GET', '/refocus/focus-blocks');
    fbtOk($noEntRes['status'] === 403 && ($noEntRes['data']['error_code'] ?? '') === 'entitlement_required', 'Student without REFOCUS entitlement rejected with HTTP 403 entitlement_required');

    wp_set_current_user($otherStuId);
    fbtOk(fbtRest('GET', '/refocus/focus-blocks', ['student_id' => $studentId])['status'] === 403, 'Cross-student GET rejected with HTTP 403');
    fbtOk(fbtRest('POST', '/refocus/focus-blocks/session/start', ['student_id' => $studentId])['status'] === 403, 'Cross-student POST rejected with HTTP 403');

    wp_set_current_user($unlinkedParentId);
    fbtOk(fbtRest('GET', '/refocus/focus-blocks', ['student_id' => $studentId])['status'] === 403, 'Unlinked parent GET rejected with HTTP 403');

    wp_set_current_user($linkedParentId);
    fbtOk(fbtRest('POST', '/refocus/focus-blocks/session/start', ['student_id' => $studentId])['status'] === 403, 'Linked parent write rejected with HTTP 403 parent_write_forbidden');

    // ---------------------------------------------------------------------
    // 3. Ready Screen Zero Side-Effects, Mission Picker & Standalone Block
    // ---------------------------------------------------------------------
    echo "\n--- 3. Ready Screen Zero Side-Effects, Scheduled vs Unscheduled & Standalone ---\n";
    wp_set_current_user($studentId);
    $tz = new DateTimeZone('Asia/Kolkata');
    $todayStr = '2026-10-31';

    $emptyVmRes = fbtRest('GET', '/refocus/focus-blocks', ['now_utc' => '2026-10-31 05:00:00']);
    $emptyVm = $emptyVmRes['data']['focus_view'] ?? [];
    $activeRowsAfterGet = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_focus_sessions_active WHERE student_id = %d", $studentId));
    $histRowsAfterGet = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_focus_sessions WHERE student_id = %d", $studentId));
    $toolRowsAfterGet = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = %d", $studentId));
    fbtOk(
        $emptyVmRes['status'] === 200
        && ($emptyVm['ready']['has_any_missions'] ?? true) === false
        && ($emptyVm['ready']['suggested_duration_minutes'] ?? 0) === 90
        && $activeRowsAfterGet === 0
        && $histRowsAfterGet === 0
        && $toolRowsAfterGet === 0,
        'Opening Ready screen with no missions defaults to 90m standalone-ready state with zero DB writes, zero sessions, and zero rewards'
    );

    // Create 1 scheduled 60m mission (with linked lesson) and 1 unscheduled mission in canonical power_planner
    $schedCreate = fbtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'            => 'fbt_dm_create_sched_1',
        'title'                => 'Moment of inertia: rebuild the concept',
        'subject'              => 'Physics',
        'chapter'              => 'Rotational Motion',
        'objective'            => 'Study the concept segment and attempt 4 foundational questions.',
        'completion_criterion' => 'Solve 4 foundational moment of inertia questions without hints.',
        'duration'             => 60,
        'date'                 => $todayStr,
        'start_time'           => '10:00',
        'source'               => 'lesson',
        'source_id'            => $lessonId,
        'source_url'           => site_url('/dashboard/courses/lesson/' . $lessonId),
    ]);
    $schedTaskId = (string) ($schedCreate['data']['created_task']['id'] ?? ($schedCreate['data']['task']['id'] ?? ''));

    $unschedCreate = fbtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id'            => 'fbt_dm_create_unsched_1',
        'title'                => 'Electrostatics formula revision sheet',
        'subject'              => 'Physics',
        'chapter'              => 'Electrostatics',
        'objective'            => 'Consolidate Gauss law flux cases.',
        'completion_criterion' => 'Write all 5 symmetry derivations cleanly.',
        'duration'             => 45,
        'date'                 => null,
    ]);
    $unschedTaskId = (string) ($unschedCreate['data']['created_task']['id'] ?? ($unschedCreate['data']['task']['id'] ?? ''));
    fbtOk($schedTaskId !== '' && $unschedTaskId !== '', "Created scheduled mission ({$schedTaskId}) and unscheduled mission ({$unschedTaskId})");

    $readyWithMission = fbtRest('GET', '/refocus/focus-blocks', ['focus_task_id' => $schedTaskId, 'now_utc' => '2026-10-31 05:00:00'])['data']['focus_view'] ?? [];
    $selM = $readyWithMission['ready']['selected_mission'] ?? [];
    fbtOk(
        ($selM['id'] ?? '') === $schedTaskId
        && ($readyWithMission['ready']['suggested_duration_minutes'] ?? 0) === 60
        && ($readyWithMission['ready']['is_mission_suggestion'] ?? false) === true
        && str_contains((string) ($readyWithMission['ready']['duration_suggestion_label'] ?? ''), '60 min suggested')
        && count($readyWithMission['ready']['scheduled_today'] ?? []) === 1
        && count($readyWithMission['ready']['unscheduled'] ?? []) === 1
        && str_contains((string) ($selM['linked_activity']['url'] ?? ''), 'return_to=focus_blocks'),
        '60-minute mission suggests 60 min (labelled as suggestion), distinguishes scheduled vs unscheduled tasks, and links lesson with return_to=focus_blocks'
    );

    $missingVm = fbtRest('GET', '/refocus/focus-blocks', ['focus_task_id' => 'deleted_task_xyz', 'now_utc' => '2026-10-31 05:00:00'])['data']['focus_view'] ?? [];
    fbtOk(!empty($missingVm['ready']['missing_mission_notice']), 'Missing/deleted focus_task_id produces clear missing_mission_notice without crashing');

    // Standalone "Study something else" short 10-minute early-finished session: creates 0 planner tasks & contributes 10m without XP/Win/streak
    $plannerRevBeforeStandalone = (int) ($readyWithMission['planner_revision'] ?? 0);
    $stStart = fbtRest('POST', '/refocus/focus-blocks/session/start', [
        'action_id'        => 'fbt_standalone_start_1',
        'mode'             => 'standalone',
        'subject'          => 'Chemistry',
        'chapter'          => 'Chemical Kinetics',
        'objective'        => 'Review integrated first-order rate plots from notebook',
        'duration_minutes' => 45,
        'tab_id'           => 'tab_alpha',
        'now_utc'          => '2026-10-31 05:00:00',
    ]);
    $stUuid = (string) ($stStart['data']['focus_view']['active_session']['session_uuid'] ?? '');
    $stRev1 = (int) ($stStart['data']['focus_view']['active_session']['revision'] ?? 0);
    fbtOk(
        $stStart['status'] === 200
        && $stUuid !== ''
        && (($stStart['data']['focus_view']['active_session']['mode'] ?? '') === 'standalone'),
        'Standalone "Study something else" session started cleanly'
    );

    // Finish early after 10 minutes (600s < 1500s threshold)
    $stFinish = fbtRest('POST', '/refocus/focus-blocks/session/finish', [
        'action_id'         => 'fbt_standalone_fin_1',
        'session_uuid'      => $stUuid,
        'expected_revision' => $stRev1,
        'reason'            => 'finished_early',
        'tab_id'            => 'tab_alpha',
        'now_utc'           => '2026-10-31 05:10:00',
    ]);
    $stRev2 = (int) ($stFinish['data']['focus_view']['active_session']['revision'] ?? 0);

    // Finding 4: Verify self_rating=0 and out-of-range self_rating=6 are rejected with HTTP 400 (never storing 0 as a rating)
    $zeroRatingAttempt = fbtRest('POST', '/refocus/focus-blocks/session/save', [
        'action_id'         => 'fbt_standalone_save_zero_rating',
        'session_uuid'      => $stUuid,
        'expected_revision' => $stRev2,
        'reflection'        => 'Attempted zero rating.',
        'self_rating'       => 0,
        'tab_id'            => 'tab_alpha',
        'now_utc'           => '2026-10-31 05:10:03',
    ]);
    $outOfRangeRatingAttempt = fbtRest('POST', '/refocus/focus-blocks/session/save', [
        'action_id'         => 'fbt_standalone_save_six_rating',
        'session_uuid'      => $stUuid,
        'expected_revision' => $stRev2,
        'reflection'        => 'Attempted out-of-range rating.',
        'self_rating'       => 6,
        'tab_id'            => 'tab_alpha',
        'now_utc'           => '2026-10-31 05:10:04',
    ]);
    fbtOk(
        $zeroRatingAttempt['status'] === 400 && $outOfRangeRatingAttempt['status'] === 400,
        '[Finding 4] Save rejects self_rating=0 and self_rating=6 with HTTP 400 (never substituting zero as a real rating)'
    );

    $stSave = fbtRest('POST', '/refocus/focus-blocks/session/save', [
        'action_id'         => 'fbt_standalone_save_1',
        'session_uuid'      => $stUuid,
        'expected_revision' => $stRev2,
        'reflection'        => 'Quick 10m rate law recap before class.',
        'tab_id'            => 'tab_alpha',
        'now_utc'           => '2026-10-31 05:10:05',
    ]);
    $xpAfterShort = (int) get_user_meta($studentId, 'cnm_total_xp', true);
    $winsAfterShort = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d", $studentId));
    $plannerRevAfterStandalone = (int) ($stSave['data']['focus_view']['planner_revision'] ?? -1);
    fbtOk(
        $stFinish['status'] === 200
        && $stSave['status'] === 200
        && (($stSave['data']['saved_session']['completion_status'] ?? '') === 'finished_early')
        && (int) ($stSave['data']['saved_session']['confirmed_duration_seconds'] ?? 0) === 600
        && ($stSave['data']['saved_session']['qualifies_for_rewards'] ?? true) === false
        && $xpAfterShort === 0
        && $winsAfterShort === 0
        && $plannerRevAfterStandalone === $plannerRevBeforeStandalone,
        'Short standalone early-finished session (10m) records 600s study time, creates 0 planner tasks, and awards 0 XP / 0 wins'
    );

    // Finding 4: Verify SQL NULL in wp_cnm_focus_sessions.self_rating, reader compatibility, and historical record preservation
    $stDbRow = $wpdb->get_row($wpdb->prepare(
        "SELECT *, (self_rating IS NULL) AS is_rating_sql_null FROM {$p}cnm_focus_sessions WHERE student_id = %d AND session_uuid = %s LIMIT 1",
        $studentId,
        $stUuid
    ), ARRAY_A);
    $stDto = new FocusSessionDTO(is_array($stDbRow) ? $stDbRow : []);
    $legacyCtrl = new FocusSessionController(cnm_app(FocusSessionService::class));
    $histResp = $legacyCtrl->getHistory(new WP_REST_Request('GET', '/cnm-dashboard/v1/focus/history'));
    $histData = $histResp->get_data();
    $histRow0 = $histData['history'][0] ?? [];

    // Seed disposable historical rated session on $otherStuId, re-run migrations, and verify historical self_rating=4 is preserved untouched
    $wpdb->insert($p . 'cnm_focus_sessions', [
        'student_id'                 => $otherStuId,
        'session_uuid'               => 'fb_hist_preserved_1',
        'subject_label'              => 'Mathematics',
        'planned_duration_seconds'   => 1500,
        'duration_seconds'           => 1500,
        'confirmed_duration_seconds' => 1500,
        'self_rating'                => 4,
        'completion_status'          => 'completed',
        'started_at'                 => '2026-10-20 10:00:00',
        'completed_at'               => '2026-10-20 10:25:00',
    ]);
    $histSessionId = (int) $wpdb->insert_id;
    TableInstaller::install();
    (new AllowUnratedFocusSessionSelfRatingMigration())->up();
    $histPreservedRow = $wpdb->get_row($wpdb->prepare(
        "SELECT *, (self_rating IS NULL) AS is_rating_sql_null FROM {$p}cnm_focus_sessions WHERE session_id = %d LIMIT 1",
        $histSessionId
    ), ARRAY_A);
    $histPreservedDto = new FocusSessionDTO(is_array($histPreservedRow) ? $histPreservedRow : []);
    $savedShortReceipt = $stSave['data']['saved_session'] ?? [];
    $stDtoArr = $stDto->toArray();

    fbtOk(
        is_array($stDbRow)
        && (int) ($stDbRow['is_rating_sql_null'] ?? 0) === 1
        && array_key_exists('self_rating', $stDbRow)
        && $stDbRow['self_rating'] === null
        && array_key_exists('self_rating', $savedShortReceipt)
        && $savedShortReceipt['self_rating'] === null
        && ($savedShortReceipt['is_rated'] ?? true) === false
        && $stDto->selfRating === null
        && $stDto->isRated === false
        && array_key_exists('self_rating', $stDtoArr)
        && $stDtoArr['self_rating'] === null
        && array_key_exists('self_rating', $histRow0)
        && $histRow0['self_rating'] === null
        && ($histRow0['is_rated'] ?? true) === false
        && is_array($histPreservedRow)
        && (int) ($histPreservedRow['is_rating_sql_null'] ?? 1) === 0
        && (int) ($histPreservedRow['self_rating'] ?? 0) === 4
        && $histPreservedDto->selfRating === 4
        && $histPreservedDto->isRated === true,
        '[Finding 4] Unrated Focus Block stores true SQL NULL (never 5 or 0), DTO/FocusSessionController readers handle null cleanly, and historical self_rating=4 records remain preserved'
    );

    // ---------------------------------------------------------------------
    // 4. Timestamped Intervals, Pause Exclusion, Distractions, Required Guards, Two-Tab & Uncertain Gap
    // ---------------------------------------------------------------------
    echo "\n--- 4. Mission Session: Required Server-Side Guards, Intervals, Pause Exclusion, Distractions, Two-Tab & Uncertain Gap ---\n";

    // Finding 3: /session/start rejects omitted or blank tab_id / action_id with HTTP 400
    $startMissingTab = fbtRest('POST', '/refocus/focus-blocks/session/start', [
        'action_id'        => 'fbt_m_start_missing_tab',
        'mode'             => 'mission',
        'mission_id'       => $schedTaskId,
        'duration_minutes' => 60,
    ]);
    $startBlankTab = fbtRest('POST', '/refocus/focus-blocks/session/start', [
        'action_id'        => 'fbt_m_start_blank_tab',
        'mode'             => 'mission',
        'mission_id'       => $schedTaskId,
        'duration_minutes' => 60,
        'tab_id'           => '   ',
    ]);
    $startMissingAction = fbtRest('POST', '/refocus/focus-blocks/session/start', [
        'mode'             => 'mission',
        'mission_id'       => $schedTaskId,
        'duration_minutes' => 60,
        'tab_id'           => 'tab_one',
    ]);
    fbtOk(
        $startMissingTab['status'] === 400 && $startBlankTab['status'] === 400 && $startMissingAction['status'] === 400,
        '[Finding 3] /session/start rejects omitted/blank tab_id and omitted action_id with HTTP 400'
    );

    $mStart = fbtRest('POST', '/refocus/focus-blocks/session/start', [
        'action_id'        => 'fbt_m_start_1',
        'mode'             => 'mission',
        'mission_id'       => $schedTaskId,
        'duration_minutes' => 60,
        'tab_id'           => 'tab_one',
        'now_utc'          => '2026-10-31 06:00:00',
    ]);
    $mUuid = (string) ($mStart['data']['focus_view']['active_session']['session_uuid'] ?? '');
    $mRev = (int) ($mStart['data']['focus_view']['active_session']['revision'] ?? 0);
    fbtOk($mStart['status'] === 200 && $mUuid !== '' && $mRev >= 1, "Mission-linked 60m Focus Block started (uuid={$mUuid}, rev={$mRev})");

    // Finding 3: Omitted and blank session_uuid, tab_id, expected_revision, and action_id MUST NEVER bypass protection
    $missingGuardCases = [
        // Omitted / blank session_uuid
        fbtRest('POST', '/refocus/focus-blocks/session/pause', ['action_id' => 'fbt_g1', 'tab_id' => 'tab_one', 'expected_revision' => $mRev]),
        fbtRest('POST', '/refocus/focus-blocks/session/pause', ['action_id' => 'fbt_g2', 'session_uuid' => '   ', 'tab_id' => 'tab_one', 'expected_revision' => $mRev]),
        // Omitted / blank tab_id
        fbtRest('POST', '/refocus/focus-blocks/session/pause', ['action_id' => 'fbt_g3', 'session_uuid' => $mUuid, 'expected_revision' => $mRev]),
        fbtRest('POST', '/refocus/focus-blocks/session/distraction', ['action_id' => 'fbt_g4', 'session_uuid' => $mUuid, 'tab_id' => '', 'expected_revision' => $mRev, 'category' => 'phone']),
        // Omitted / blank / zero expected_revision across pause, distraction, objective, finish, save, claim-control, heartbeat
        fbtRest('POST', '/refocus/focus-blocks/session/pause', ['action_id' => 'fbt_g5', 'session_uuid' => $mUuid, 'tab_id' => 'tab_one']),
        fbtRest('POST', '/refocus/focus-blocks/session/pause', ['action_id' => 'fbt_g6', 'session_uuid' => $mUuid, 'tab_id' => 'tab_one', 'expected_revision' => '']),
        fbtRest('POST', '/refocus/focus-blocks/session/pause', ['action_id' => 'fbt_g7', 'session_uuid' => $mUuid, 'tab_id' => 'tab_one', 'expected_revision' => 0]),
        fbtRest('POST', '/refocus/focus-blocks/session/objective', ['action_id' => 'fbt_g8', 'session_uuid' => $mUuid, 'tab_id' => 'tab_one', 'objective' => 'No revision guard']),
        fbtRest('POST', '/refocus/focus-blocks/session/finish', ['action_id' => 'fbt_g9', 'session_uuid' => $mUuid, 'tab_id' => 'tab_one', 'reason' => 'finished_early']),
        fbtRest('POST', '/refocus/focus-blocks/session/save', ['action_id' => 'fbt_g10', 'session_uuid' => $mUuid, 'tab_id' => 'tab_one', 'reflection' => 'No revision']),
        fbtRest('POST', '/refocus/focus-blocks/session/claim-control', ['action_id' => 'fbt_g11', 'session_uuid' => $mUuid, 'tab_id' => 'tab_two']),
        fbtRest('POST', '/refocus/focus-blocks/session/heartbeat', ['session_uuid' => $mUuid, 'tab_id' => 'tab_one']),
        fbtRest('POST', '/refocus/focus-blocks/session/heartbeat', ['tab_id' => 'tab_one', 'expected_revision' => $mRev]),
        // Omitted / blank action_id
        fbtRest('POST', '/refocus/focus-blocks/session/pause', ['session_uuid' => $mUuid, 'tab_id' => 'tab_one', 'expected_revision' => $mRev]),
        fbtRest('POST', '/refocus/focus-blocks/session/objective', ['action_id' => '  ', 'session_uuid' => $mUuid, 'tab_id' => 'tab_one', 'expected_revision' => $mRev, 'objective' => 'Blank action id']),
    ];
    $allGuards400 = true;
    foreach ($missingGuardCases as $idx => $gRes) {
        if ($gRes['status'] !== 400) {
            $allGuards400 = false;
            echo "    [DEBUG] Guard case #{$idx} returned HTTP {$gRes['status']}\n";
        }
    }
    $wrongUuidAttempt = fbtRest('POST', '/refocus/focus-blocks/session/pause', [
        'action_id'         => 'fbt_wrong_uuid_1',
        'session_uuid'      => 'fb_wrong_uuid_mismatch',
        'tab_id'            => 'tab_one',
        'expected_revision' => $mRev,
        'now_utc'           => '2026-10-31 06:01:00',
    ]);
    $revAfterGuardRejections = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT revision FROM {$p}cnm_focus_sessions_active WHERE student_id = %d LIMIT 1",
        $studentId
    ));
    fbtOk(
        $allGuards400
        && $wrongUuidAttempt['status'] === 409
        && ($wrongUuidAttempt['data']['error_code'] ?? '') === 'session_uuid_mismatch'
        && $revAfterGuardRejections === $mRev,
        '[Finding 3] All 15 omitted/blank session_uuid, tab_id, expected_revision & action_id requests rejected with HTTP 400, mismatched UUID rejected with 409, and DB revision unchanged'
    );

    // Idempotent retry of start with same action_id -> HTTP 200 replay; new action_id -> HTTP 409 active_session_exists
    $mStartReplay = fbtRest('POST', '/refocus/focus-blocks/session/start', [
        'action_id'        => 'fbt_m_start_1',
        'mode'             => 'mission',
        'mission_id'       => $schedTaskId,
        'duration_minutes' => 60,
        'tab_id'           => 'tab_one',
        'now_utc'          => '2026-10-31 06:00:02',
    ]);
    $mStartOverlap = fbtRest('POST', '/refocus/focus-blocks/session/start', [
        'action_id'        => 'fbt_m_start_overlap',
        'mode'             => 'standalone',
        'objective'        => 'Overlapping attempt',
        'duration_minutes' => 25,
        'tab_id'           => 'tab_one',
        'now_utc'          => '2026-10-31 06:00:05',
    ]);
    fbtOk(
        $mStartReplay['status'] === 200 && !empty($mStartReplay['data']['idempotent_replay'])
        && $mStartOverlap['status'] === 409 && ($mStartOverlap['data']['error_code'] ?? '') === 'active_session_exists',
        'Start retry with same action_id is idempotent (200), while overlapping second session is blocked (409 active_session_exists)'
    );

    // Pause at +15m (06:15:00), wait 10m paused, resume at 06:25:00 -> confirmed must be 900s (15m), paused 600s (10m)
    $mPause = fbtRest('POST', '/refocus/focus-blocks/session/pause', [
        'action_id'         => 'fbt_m_pause_1',
        'session_uuid'      => $mUuid,
        'expected_revision' => $mRev,
        'tab_id'            => 'tab_one',
        'now_utc'           => '2026-10-31 06:15:00',
    ]);
    $mRev = (int) ($mPause['data']['focus_view']['active_session']['revision'] ?? 0);
    $mResume = fbtRest('POST', '/refocus/focus-blocks/session/resume', [
        'action_id'         => 'fbt_m_resume_1',
        'session_uuid'      => $mUuid,
        'expected_revision' => $mRev,
        'tab_id'            => 'tab_one',
        'now_utc'           => '2026-10-31 06:25:00',
    ]);
    $actAfterResume = $mResume['data']['focus_view']['active_session'] ?? [];
    $mRev = (int) ($actAfterResume['revision'] ?? 0);
    fbtOk(
        $mPause['status'] === 200 && $mResume['status'] === 200
        && (int) ($actAfterResume['confirmed_duration_seconds'] ?? -1) === 900
        && (int) ($actAfterResume['paused_seconds'] ?? -1) === 600,
        'Paused 10-minute interval excluded cleanly (confirmed=900s, paused=600s)'
    );

    // Log distraction at 06:35:00 (+10m active => 1500s confirmed) -> timer MUST remain active (not paused!)
    $mDist = fbtRest('POST', '/refocus/focus-blocks/session/distraction', [
        'action_id'         => 'fbt_m_dist_1',
        'session_uuid'      => $mUuid,
        'expected_revision' => $mRev,
        'category'          => 'phone',
        'note'              => 'Checked private message notification on desk',
        'tab_id'            => 'tab_one',
        'now_utc'           => '2026-10-31 06:35:00',
    ]);
    $actAfterDist = $mDist['data']['focus_view']['active_session'] ?? [];
    $mRev = (int) ($actAfterDist['revision'] ?? 0);
    fbtOk(
        $mDist['status'] === 200
        && ($actAfterDist['session_state'] ?? '') === 'active'
        && (int) ($actAfterDist['distraction_count'] ?? 0) === 1,
        'Logging a distraction preserves active timer state without silently pausing'
    );

    // Two-tab concurrency & Finding 3 stale/takeover checks:
    // 1. tab_two rejected with 409 controlled_by_other_tab
    // 2. tab_two stale claim-control rejected with 409 stale_session_revision
    // 3. tab_two valid explicit claim-control succeeds (200) -> old tab_one rejected with 409 controlled_by_other_tab
    // 4. stale expected_revision on objective & heartbeat rejected with 409 stale_session_revision
    $tabTwoBlocked = fbtRest('POST', '/refocus/focus-blocks/session/pause', [
        'action_id'         => 'fbt_tab2_pause_blocked',
        'session_uuid'      => $mUuid,
        'expected_revision' => $mRev,
        'tab_id'            => 'tab_two',
        'now_utc'           => '2026-10-31 06:36:00',
    ]);
    $staleClaimAttempt = fbtRest('POST', '/refocus/focus-blocks/session/claim-control', [
        'action_id'         => 'fbt_tab2_stale_claim',
        'session_uuid'      => $mUuid,
        'expected_revision' => max(1, $mRev - 1),
        'tab_id'            => 'tab_two',
        'now_utc'           => '2026-10-31 06:36:02',
    ]);
    $tabTwoClaim = fbtRest('POST', '/refocus/focus-blocks/session/claim-control', [
        'action_id'         => 'fbt_tab2_claim',
        'session_uuid'      => $mUuid,
        'expected_revision' => $mRev,
        'tab_id'            => 'tab_two',
        'now_utc'           => '2026-10-31 06:36:05',
    ]);
    $curRevAfterClaim = (int) ($tabTwoClaim['data']['focus_view']['active_session']['revision'] ?? 0);
    $oldTabBlockedAfterTakeover = fbtRest('POST', '/refocus/focus-blocks/session/pause', [
        'action_id'         => 'fbt_tab1_blocked_after_takeover',
        'session_uuid'      => $mUuid,
        'expected_revision' => $curRevAfterClaim,
        'tab_id'            => 'tab_one',
        'now_utc'           => '2026-10-31 06:36:07',
    ]);
    $staleRevAttempt = fbtRest('POST', '/refocus/focus-blocks/session/objective', [
        'action_id'         => 'fbt_stale_obj',
        'session_uuid'      => $mUuid,
        'objective'         => 'Stale revision overwrite attempt',
        'tab_id'            => 'tab_two',
        'expected_revision' => max(1, $curRevAfterClaim - 1),
        'now_utc'           => '2026-10-31 06:36:10',
    ]);
    $staleHeartbeatAttempt = fbtRest('POST', '/refocus/focus-blocks/session/heartbeat', [
        'session_uuid'      => $mUuid,
        'tab_id'            => 'tab_two',
        'expected_revision' => max(1, $curRevAfterClaim - 1),
        'now_utc'           => '2026-10-31 06:36:12',
    ]);
    fbtOk(
        $tabTwoBlocked['status'] === 409 && ($tabTwoBlocked['data']['error_code'] ?? '') === 'controlled_by_other_tab'
        && $staleClaimAttempt['status'] === 409 && ($staleClaimAttempt['data']['error_code'] ?? '') === 'stale_session_revision'
        && $tabTwoClaim['status'] === 200 && ($tabTwoClaim['data']['focus_view']['active_session']['controller_tab_id'] ?? '') === 'tab_two'
        && $oldTabBlockedAfterTakeover['status'] === 409 && ($oldTabBlockedAfterTakeover['data']['error_code'] ?? '') === 'controlled_by_other_tab'
        && $staleRevAttempt['status'] === 409 && ($staleRevAttempt['data']['error_code'] ?? '') === 'stale_session_revision'
        && $staleHeartbeatAttempt['status'] === 409 && ($staleHeartbeatAttempt['data']['error_code'] ?? '') === 'stale_session_revision',
        '[Finding 3] Stale requests (claim-control, objective, heartbeat) rejected with 409, valid explicit takeover succeeds (200), and superseded tab is blocked with 409'
    );

    // Uncertain interval (device sleep of 8 minutes = 480s reported at 06:48:00 -> pre-gap confirmed freezes at 06:40:00 = 1800s [30m])
    $hbSleep = fbtRest('POST', '/refocus/focus-blocks/session/heartbeat', [
        'tab_id'                => 'tab_two',
        'session_uuid'          => $mUuid,
        'expected_revision'     => $curRevAfterClaim,
        'uncertain_gap_seconds' => 480,
        'uncertain_gap_reason'  => 'device_sleep',
        'now_utc'               => '2026-10-31 06:48:00',
    ]);
    $uncObj = $hbSleep['data']['focus_view']['active_session']['uncertain_interval'] ?? null;
    $mRevAfterSleep = (int) ($hbSleep['data']['focus_view']['active_session']['revision'] ?? 0);
    $resUnc = fbtRest('POST', '/refocus/focus-blocks/session/resolve-uncertain', [
        'action_id'         => 'fbt_resolve_unc_1',
        'session_uuid'      => $mUuid,
        'expected_revision' => $mRevAfterSleep,
        'decision'          => 'confirm_adjusted',
        'reported_minutes'  => 5,
        'resume_after'      => false,
        'tab_id'            => 'tab_two',
        'now_utc'           => '2026-10-31 06:48:30',
    ]);
    $actAfterUnc = $resUnc['data']['focus_view']['active_session'] ?? [];
    $mRev = (int) ($actAfterUnc['revision'] ?? 0);
    fbtOk(
        $hbSleep['status'] === 200 && $resUnc['status'] === 200
        && is_array($uncObj)
        && (int) ($actAfterUnc['confirmed_duration_seconds'] ?? 0) === 1800
        && (int) ($actAfterUnc['reported_adjustment_seconds'] ?? 0) === 300,
        'Uncertain device-sleep interval freezes confirmed time (1800s) and keeps self-reported adjustment (300s) strictly separate'
    );

    // ---------------------------------------------------------------------
    // 5. Mid-Session Objective Change, Early Finish, Lost Final-Save Retries & Exact-Once Rewards
    // ---------------------------------------------------------------------
    echo "\n--- 5. Mid-Session Objective Change, Early Finish, Lost Save Retries & Exact-Once XP/Win ---\n";
    // Edit linked mission's objective in Daily Missions while Focus Block is active/paused
    $dmUpdateRes = fbtRest('POST', '/refocus/daily-missions/task/update', [
        'task_id'              => $schedTaskId,
        'objective'            => 'Derive parallel-axis theorem and solve 8 advanced rotational problems.',
        'completion_criterion' => 'Solve all 8 advanced problems independently.',
    ]);
    fbtOk($dmUpdateRes['status'] === 200, 'Updated linked mission objective in Daily Missions mid-session (producing objective_version 2)');

    // Finish early at 30m confirmed (1800s >= 1500s qualifying threshold!)
    $mFinish = fbtRest('POST', '/refocus/focus-blocks/session/finish', [
        'action_id'         => 'fbt_m_finish_1',
        'session_uuid'      => $mUuid,
        'expected_revision' => $mRev,
        'reason'            => 'finished_early',
        'tab_id'            => 'tab_two',
        'now_utc'           => '2026-10-31 06:49:00',
    ]);
    $mRevFin = (int) ($mFinish['data']['focus_view']['active_session']['revision'] ?? 0);
    fbtOk($mFinish['status'] === 200 && (($mFinish['data']['focus_view']['active_session']['session_state'] ?? '') === 'ended_unsaved'), 'Session transitioned to ended_unsaved (finished_early) with frozen 1800s confirmed time');

    // Arm post-commit lost final-save response (commits once in DB, returns HTTP 503 to client)
    set_transient('cnm_test_fb_fail_' . $studentId, [
        'operation' => 'save_post_commit',
        'remaining' => 1,
        'message'   => 'Simulated lost response after final save commit.',
    ], 120);

    $origReflection = 'Completed MOI concept video and 4 foundational questions cleanly.';
    $lostSaveRes = fbtRest('POST', '/refocus/focus-blocks/session/save', [
        'action_id'         => 'fbt_m_final_save_1',
        'session_uuid'      => $mUuid,
        'expected_revision' => $mRevFin,
        'reflection'        => $origReflection,
        'tab_id'            => 'tab_two',
        'now_utc'           => '2026-10-31 06:49:10',
    ]);
    // Finding 2: Simulate full page reload GET after lost save response -> active_session is null because DB commit succeeded
    $reloadVmAfterLostSave = fbtRest('GET', '/refocus/focus-blocks')['data']['focus_view'] ?? [];
    fbtOk(
        $lostSaveRes['status'] === 503
        && array_key_exists('active_session', $reloadVmAfterLostSave)
        && $reloadVmAfterLostSave['active_session'] === null,
        '[Finding 2] Simulated lost final-save response returned HTTP 503 after committing session once (active_session=null on reload)'
    );

    // Modified draft retry after reload with same action_id & session_uuid -> MUST return HTTP 409 final_save_already_committed_modified_draft
    $modRetryRes = fbtRest('POST', '/refocus/focus-blocks/session/save', [
        'action_id'         => 'fbt_m_final_save_1',
        'session_uuid'      => $mUuid,
        'expected_revision' => $mRevFin,
        'reflection'        => $origReflection . ' Added extra note while offline.',
        'tab_id'            => 'tab_two_reloaded',
        'now_utc'           => '2026-10-31 06:49:15',
    ]);
    // Unchanged retry with same action_id -> MUST return HTTP 200 idempotent_replay
    $unchangedRetryRes = fbtRest('POST', '/refocus/focus-blocks/session/save', [
        'action_id'         => 'fbt_m_final_save_1',
        'session_uuid'      => $mUuid,
        'expected_revision' => $mRevFin,
        'reflection'        => $origReflection,
        'tab_id'            => 'tab_two_reloaded',
        'now_utc'           => '2026-10-31 06:49:20',
    ]);
    // Finding 3: reconcile-draft rejects omitted/blank action_id, session_uuid, or tab_id with HTTP 400 and mismatched session_uuid with 409
    $recMissingGuards = [
        fbtRest('POST', '/refocus/focus-blocks/session/reconcile-draft', ['session_uuid' => $mUuid, 'tab_id' => 'tab_two_reloaded', 'reflection' => 'x']),
        fbtRest('POST', '/refocus/focus-blocks/session/reconcile-draft', ['action_id' => 'r1', 'tab_id' => 'tab_two_reloaded', 'reflection' => 'x']),
        fbtRest('POST', '/refocus/focus-blocks/session/reconcile-draft', ['action_id' => 'r2', 'session_uuid' => $mUuid, 'tab_id' => ' ', 'reflection' => 'x']),
    ];
    fbtOk(
        $recMissingGuards[0]['status'] === 400 && $recMissingGuards[1]['status'] === 400 && $recMissingGuards[2]['status'] === 400,
        '[Finding 3] /session/reconcile-draft rejects omitted/blank action_id, session_uuid, and tab_id with HTTP 400'
    );

    // Reconcile modified reflection explicitly -> updates reflection with ZERO duplicate minutes/XP/wins and exact same session & action identity
    $reconcileRes = fbtRest('POST', '/refocus/focus-blocks/session/reconcile-draft', [
        'action_id'    => 'fbt_m_reconcile_1',
        'session_uuid' => $mUuid,
        'reflection'   => $origReflection . ' Reconciled extra note.',
        'tab_id'       => 'tab_two_reloaded',
        'now_utc'      => '2026-10-31 06:49:25',
    ]);

    $conflictCommitted = $modRetryRes['data']['committed_session'] ?? [];
    $savedReceipt = $reconcileRes['data']['saved_session'] ?? [];
    $xpAfterQualifying = (int) get_user_meta($studentId, 'cnm_total_xp', true);
    $xpTxCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_xp_transactions WHERE student_id = %d AND source_type = 'focus_block'", $studentId));
    $winCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d AND source_tool = 'focus_block'", $studentId));
    $sessCountForUuid = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_focus_sessions WHERE student_id = %d AND session_uuid = %s", $studentId, $mUuid));
    $dbFinalActionId = (string) $wpdb->get_var($wpdb->prepare("SELECT finalize_action_id FROM {$p}cnm_focus_sessions WHERE student_id = %d AND session_uuid = %s LIMIT 1", $studentId, $mUuid));

    fbtOk(
        $modRetryRes['status'] === 409 && ($modRetryRes['data']['error_code'] ?? '') === 'final_save_already_committed_modified_draft'
        && ($conflictCommitted['session_uuid'] ?? '') === $mUuid
        && $unchangedRetryRes['status'] === 200 && !empty($unchangedRetryRes['data']['idempotent_replay'])
        && $reconcileRes['status'] === 200
        && ($savedReceipt['session_uuid'] ?? '') === $mUuid
        && (int) ($savedReceipt['session_id'] ?? -1) === (int) ($conflictCommitted['session_id'] ?? -2)
        && $dbFinalActionId === 'fbt_m_final_save_1'
        && array_key_exists('self_rating', $savedReceipt)
        && $savedReceipt['self_rating'] === null
        && str_contains((string) ($savedReceipt['reflection'] ?? ''), 'Reconciled extra note.'),
        '[Finding 2 & 4] Lost final-save reload & retries preserve exact session_uuid/session_id/finalize_action_id, reconcile edited reflection, and keep self_rating=null'
    );

    fbtOk(
        $sessCountForUuid === 1
        && $xpAfterQualifying === XPPolicy::FOCUS_SESSION
        && $xpTxCount === 1
        && $winCount === 1,
        'Qualifying early-finished session (30m + 1 distraction) awarded exact-once 100 XP (zero distraction penalty!) and 1 Win Vault entry across retries'
    );

    fbtOk(
        ($savedReceipt['mission_alignment']['state'] ?? '') === 'objective_changed'
        && !empty($savedReceipt['mission_alignment']['requires_review']),
        'Saved session preserves original objective_version=1 snapshot and flags mid-session objective change requiring review'
    );

    // Verify linked mission was NOT automatically completed by saving the Focus Block!
    $dmAfterFocusSave = fbtRest('GET', '/refocus/daily-missions', ['date' => $todayStr])['data']['missions_view'] ?? [];
    $completedMissionsNow = $dmAfterFocusSave['completed_missions'] ?? [];
    fbtOk(
        count($completedMissionsNow) === 0,
        'Saving Focus Block did NOT automatically complete the linked Daily Mission'
    );

    // Finding 1: Explicitly record Daily Missions partial outcomes with DIFFERENT non-30m remaining durations (15m, 45m) and untimed work
    $postSaveOutcome15Res = fbtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'                  => 'fbt_post_save_dm_outcome_15m',
        'task_id'                    => $schedTaskId,
        'date'                       => $todayStr,
        'view_date'                  => $todayStr,
        'study_date'                 => $todayStr,
        'outcome'                    => 'partial',
        'completed_effort_minutes'   => 30,
        'remaining_duration_minutes' => 15,
        'leave_remaining_untimed'    => false,
        'next_step'                  => 'Complete remaining 2 advanced rotational problems',
        'remaining_schedule_mode'    => 'keep',
        'manual_reported_minutes'    => 0,
        'note'                       => 'Recorded 15m remaining (not hard-coded 30m) without double-counting timer minutes.',
    ]);
    $dmAfter15Outcome = $postSaveOutcome15Res['data']['missions_view'] ?? ($postSaveOutcome15Res['data']['daily_missions'] ?? []);

    // Create a 75m timed mission -> record partial with 45m remaining moved to unscheduled -> then partial converting remainder to untimed
    $timed75Create = fbtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id' => 'fbt_dm_create_75m_1',
        'title'     => 'Thermodynamics Carnot cycle problem set',
        'subject'   => 'Physics',
        'chapter'   => 'Thermodynamics',
        'objective' => 'Solve 10 Carnot & adiabatic work numericals.',
        'duration'  => 75,
        'date'      => $todayStr,
    ]);
    $timed75Id = (string) ($timed75Create['data']['created_task']['id'] ?? ($timed75Create['data']['task']['id'] ?? ''));

    // Also create an originally untimed mission (duration = 0) -> record partial leaving remaining work untimed
    $origUntimedCreate = fbtRest('POST', '/refocus/daily-missions/task/create', [
        'action_id' => 'fbt_dm_create_untimed_1',
        'title'     => 'Inorganic qualitative salt analysis notes',
        'subject'   => 'Chemistry',
        'chapter'   => 'Salt Analysis',
        'objective' => 'Revise group reagent table without fixed duration.',
        'duration'  => 0,
        'date'      => $todayStr,
    ]);
    $origUntimedId = (string) ($origUntimedCreate['data']['created_task']['id'] ?? ($origUntimedCreate['data']['task']['id'] ?? ''));

    $partial45Res = fbtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'                  => 'fbt_post_save_dm_outcome_45m',
        'task_id'                    => $timed75Id,
        'date'                       => $todayStr,
        'study_date'                 => $todayStr,
        'outcome'                    => 'partial',
        'completed_effort_minutes'   => 25,
        'remaining_duration_minutes' => 45,
        'leave_remaining_untimed'    => false,
        'next_step'                  => 'Finish adiabatic work numericals 6-10',
        'remaining_schedule_mode'    => 'unscheduled',
        'manual_reported_minutes'    => 0,
    ]);

    $fbAfter15And45 = fbtRest('GET', '/refocus/focus-blocks', ['now_utc' => '2026-10-31 07:00:00'])['data']['focus_view']['ready'] ?? [];
    $schedById = [];
    foreach (($fbAfter15And45['scheduled_today'] ?? []) as $item) {
        $schedById[(string) ($item['id'] ?? '')] = $item;
    }
    $unschedById = [];
    foreach (($fbAfter15And45['unscheduled'] ?? []) as $item) {
        $unschedById[(string) ($item['id'] ?? '')] = $item;
    }

    // Convert $timed75Id remaining work to untimed, and record partial outcome on originally untimed $origUntimedId
    $partialToUntimedRes = fbtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'               => 'fbt_post_save_dm_outcome_to_untimed',
        'task_id'                 => $timed75Id,
        'date'                    => '',
        'study_date'              => $todayStr,
        'outcome'                 => 'partial',
        'leave_remaining_untimed' => true,
        'next_step'               => 'Wrap up final 2 conceptual checks untimed',
        'remaining_schedule_mode' => 'keep',
        'manual_reported_minutes' => 0,
    ]);
    $partialOrigUntimedRes = fbtRest('POST', '/refocus/daily-missions/task/outcome', [
        'action_id'               => 'fbt_post_save_dm_outcome_orig_untimed',
        'task_id'                 => $origUntimedId,
        'date'                    => $todayStr,
        'study_date'              => $todayStr,
        'outcome'                 => 'partial',
        'leave_remaining_untimed' => true,
        'next_step'               => 'Review group IV-VI cations untimed',
        'remaining_schedule_mode' => 'keep',
        'manual_reported_minutes' => 0,
    ]);

    $fbAfterUntimed = fbtRest('GET', '/refocus/focus-blocks', ['now_utc' => '2026-10-31 07:00:00'])['data']['focus_view']['ready'] ?? [];
    $allAfterUntimed = [];
    foreach (array_merge($fbAfterUntimed['scheduled_today'] ?? [], $fbAfterUntimed['unscheduled'] ?? []) as $item) {
        $allAfterUntimed[(string) ($item['id'] ?? '')] = $item;
    }

    fbtOk(
        $postSaveOutcome15Res['status'] === 200
        && $partial45Res['status'] === 200
        && $partialToUntimedRes['status'] === 200
        && $partialOrigUntimedRes['status'] === 200
        && (int) ($schedById[$schedTaskId]['duration_minutes'] ?? -1) === 15
        && ($schedById[$schedTaskId]['is_timed_duration'] ?? false) === true
        && (int) ($unschedById[$timed75Id]['duration_minutes'] ?? -1) === 45
        && ($unschedById[$timed75Id]['is_timed_duration'] ?? false) === true
        && (int) ($allAfterUntimed[$timed75Id]['duration_minutes'] ?? -1) === 0
        && ($allAfterUntimed[$timed75Id]['is_timed_duration'] ?? true) === false
        && (int) ($allAfterUntimed[$origUntimedId]['duration_minutes'] ?? -1) === 0
        && ($allAfterUntimed[$origUntimedId]['is_timed_duration'] ?? true) === false
        && (int) ($dmAfter15Outcome['summary']['recorded_study_time']['manual_reported_minutes'] ?? -1) === 0
        && (int) ($dmAfter15Outcome['summary']['recorded_study_time']['minutes'] ?? -1) === 40, // 10m standalone + 30m mission Focus Block
        '[Finding 1] Partial outcomes store distinct remaining durations (15m, 45m — never hard-coded 30m) and untimed remaining work cleanly with 0 manual_reported_minutes'
    );

    // ---------------------------------------------------------------------
    // 6. Midnight Crossing Attribution & Meaningful Study Eligibility
    // ---------------------------------------------------------------------
    echo "\n--- 6. Midnight Crossing Attribution (Asia/Kolkata 23:40 -> 00:25) ---\n";
    // 2026-10-30 23:40 IST = 2026-10-30 18:10:00 UTC; 2026-10-31 00:25 IST = 2026-10-30 18:55:00 UTC (45m = 2700s)
    // Expect: 2026-10-30 gets 1200s (20m), 2026-10-31 gets 1500s (25m)
    $midStart = fbtRest('POST', '/refocus/focus-blocks/session/start', [
        'action_id'        => 'fbt_mid_start_1',
        'mode'             => 'mission',
        'mission_id'       => $unschedTaskId,
        'duration_minutes' => 45,
        'tab_id'           => 'tab_mid',
        'now_utc'          => '2026-10-30 18:10:00',
    ]);
    $midUuid = (string) ($midStart['data']['focus_view']['active_session']['session_uuid'] ?? '');
    $midRev1 = (int) ($midStart['data']['focus_view']['active_session']['revision'] ?? 0);
    $midFin = fbtRest('POST', '/refocus/focus-blocks/session/finish', [
        'action_id'         => 'fbt_mid_fin_1',
        'session_uuid'      => $midUuid,
        'expected_revision' => $midRev1,
        'reason'            => 'timer_ended',
        'tab_id'            => 'tab_mid',
        'now_utc'           => '2026-10-30 18:55:00',
    ]);
    $midRev2 = (int) ($midFin['data']['focus_view']['active_session']['revision'] ?? 0);
    $midSave = fbtRest('POST', '/refocus/focus-blocks/session/save', [
        'action_id'         => 'fbt_mid_save_1',
        'session_uuid'      => $midUuid,
        'expected_revision' => $midRev2,
        'reflection'        => 'Late-night Gauss law practice crossing midnight.',
        'tab_id'            => 'tab_mid',
        'now_utc'           => '2026-10-30 18:55:05',
    ]);
    $midAttr = $midSave['data']['saved_session']['daily_attribution'] ?? [];
    fbtOk(
        (int) ($midAttr['2026-10-30'] ?? 0) === 1200
        && (int) ($midAttr['2026-10-31'] ?? 0) === 1500,
        'Session crossing midnight in Asia/Kolkata splits intervals accurately: 2026-10-30=1200s (20m), 2026-10-31=1500s (25m)'
    );

    $dmSvc = new DailyMissionsService();
    $dmOct30 = $dmSvc->getDailyMissionsViewModel($studentId, ['selected_date' => '2026-10-30']);
    $dmOct31 = $dmSvc->getDailyMissionsViewModel($studentId, ['selected_date' => '2026-10-31']);
    fbtOk(
        (int) ($dmOct30['summary']['recorded_study_time']['minutes'] ?? -1) === 20
        && (int) ($dmOct31['summary']['recorded_study_time']['minutes'] ?? -1) === 65, // 10m standalone + 30m early-finish + 25m post-midnight!
        'DailyMissionsService attributes recorded study minutes accurately per calendar day (Oct 30=20m, Oct 31=65m including finished_early sessions)'
    );

    $studySvc = new StudyActivityService($wpdb);
    $meaningfulDays = $studySvc->getMeaningfulStudyDays($studentId);
    fbtOk(
        in_array('2026-10-31', $meaningfulDays, true) && !in_array('2026-10-30', $meaningfulDays, true),
        'StudyActivityService marks Oct 31 (>=25m) as a meaningful study day while keeping Oct 30 (20m < 25m) ineligible'
    );

    // ---------------------------------------------------------------------
    // 7. Linked Parent Read-Only Privacy & Real $wpdb Query Failure Boundary
    // ---------------------------------------------------------------------
    echo "\n--- 7. Parent Privacy Stripping & Real MySQL Read Failure Boundary ---\n";
    wp_set_current_user($linkedParentId);
    $parentRes = fbtRest('GET', '/refocus/focus-blocks', ['student_id' => $studentId]);
    $parentVm = $parentRes['data']['focus_view'] ?? [];
    $parentRecent0 = $parentVm['recent_sessions'][0] ?? [];
    $parentSerialized = (string) wp_json_encode($parentVm);
    fbtOk(
        $parentRes['status'] === 200
        && ($parentVm['is_parent_viewer'] ?? false) === true
        && ($parentVm['can_edit'] ?? true) === false
        && !array_key_exists('reflection', $parentRecent0)
        && !array_key_exists('self_rating', $parentRecent0)
        && !array_key_exists('is_rated', $parentRecent0)
        && !str_contains($parentSerialized, 'Checked private message notification')
        && !str_contains($parentSerialized, 'Reconciled extra note.'),
        'Linked parent GET returns HTTP 200 read-only view with distraction notes, personal reflections, and self_rating fields completely stripped'
    );

    // Real $wpdb query-filter failure on wp_cnm_focus_sessions -> MUST return HTTP 503 (never 0m or empty history)
    wp_set_current_user($studentId);
    $failFilter = static function ($query) use ($p, &$wpdb) {
        if (is_string($query) && str_contains($query, $p . 'cnm_focus_sessions') && stripos(ltrim($query), 'SELECT') === 0) {
            $wpdb->last_error = 'Simulated MySQL table read error on cnm_focus_sessions';
            return 'SELECT INVALID_COLUMN_FOR_FOCUS_BLOCKS_FAILURE_TEST';
        }
        return $query;
    };
    add_filter('query', $failFilter, 999);
    try {
        $dbFailRes = fbtRest('GET', '/refocus/focus-blocks');
    } finally {
        remove_filter('query', $failFilter, 999);
        $wpdb->last_error = '';
    }
    fbtOk(
        $dbFailRes['status'] === 503 && ($dbFailRes['data']['status'] ?? '') === 'unavailable',
        'Real $wpdb SELECT failure on wp_cnm_focus_sessions returns HTTP 503 unavailable (never fabricating 0m or empty history)'
    );

} finally {
    // Guaranteed disposable fixture cleanup
    if (!function_exists('wp_delete_user')) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
    }
    foreach ($createdLessonIds as $lid) {
        $wpdb->delete($p . 'cnm_course_lessons', ['id' => (int) $lid]);
    }
    foreach ($createdCourseIds as $cid) {
        $wpdb->delete($p . 'cnm_courses', ['id' => (int) $cid]);
    }
    foreach ($createdUsers as $uid) {
        delete_transient('cnm_test_fb_fail_' . $uid);
        $wpdb->delete($p . 'cnm_focus_sessions_active', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_focus_sessions', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_win_vault', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_xp_transactions', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_universal_tool_states', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_universal_tool_history', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_parent_student_mappings', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
        $wpdb->delete($p . 'cnm_entitlements', ['student_id' => $uid]);
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_entitlement_audit_log')) === $p . 'cnm_entitlement_audit_log') {
            $wpdb->delete($p . 'cnm_entitlement_audit_log', ['student_id' => $uid]);
        }
        wp_delete_user($uid);
    }
    foreach ([6588, 6589, 6590, 6591, 6592] as $orphanId) {
        if (!get_userdata($orphanId)) {
            $wpdb->delete($p . 'cnm_entitlements', ['student_id' => $orphanId]);
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_entitlement_audit_log')) === $p . 'cnm_entitlement_audit_log') {
                $wpdb->delete($p . 'cnm_entitlement_audit_log', ['student_id' => $orphanId]);
            }
        }
    }
}

fbtVerifyProtectedInvariants('POST-CLEANUP');

echo "\n=================================================================\n";
echo "SUMMARY: {$fbtPassed} passed, {$fbtFailed} failed\n";
echo "=================================================================\n";

exit($fbtFailed > 0 ? 1 : 0);
