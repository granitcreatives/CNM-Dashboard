<?php
declare(strict_types=1);

/**
 * REFOCUS 90-Day Blueprint — Core Journey, Connected Ecosystem, Capacity Math,
 * Parent Read-Only Scoping, Canonical Publishing & Real Query-Failure Acceptance Suite
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\App\Services\Refocus\RankSnapshotService;
use CNM\Dashboard\App\Services\Refocus\RefocusHomeService;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\BlueprintReadModelService;

global $wpdb;
$p = $wpdb->prefix;
$passed = 0;
$failed = 0;

function rbtOk(bool $cond, string $label): void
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
 * Dispatch through the live WordPress REST server (`routes/web.php` + `Router` + Controllers).
 *
 * @param array<string, mixed> $params
 * @return array{status:int,data:mixed}
 */
function rbtRest(string $method, string $route, array $params = [], string $ns = '/cnm-dashboard/v1'): array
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

function rbtVerifyProtectedInvariants(string $stage): void
{
    global $wpdb, $p;

    $score167 = $wpdb->get_var("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167");
    rbtOk($score167 !== null && abs((float) $score167 - 175.0) < 0.01, "[{$stage}] Protected invariant: student 96 score_id=167 == 175.00");

    $states96 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    rbtOk($states96 === 17, "[{$stage}] Protected invariant: student 96 tool_states count == 17 (actual={$states96})");

    $row60Json = (string) $wpdb->get_var("SELECT data FROM {$p}cnm_universal_tool_states WHERE id = 60 AND student_id = 96 AND tool_type = 'rank_snapshot'");
    $row60 = json_decode($row60Json, true);
    rbtOk(
        is_array($row60) && (($row60['grades']['db911cab1a368af1317bd2453ecdfa42'] ?? '') === 'C'),
        "[{$stage}] Protected invariant: student 96 rank_snapshot Row #60 preserved"
    );

    $row24 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE id = 24 AND student_id = 95");
    rbtOk($row24 === 1, "[{$stage}] Protected invariant: student 95 tool_state id=24 intact");

    $revRows = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
    rbtOk($revRows === 2, "[{$stage}] Protected invariant: review_history rows (336, 337) intact");
}

echo "=================================================================\n";
echo "REFOCUS 90-DAY BLUEPRINT — CORE JOURNEY & CONNECTIONS SUITE\n";
echo "=================================================================\n\n";

rest_get_server();
rbtVerifyProtectedInvariants('PRE-RUN');

$createdUsers = [];
$createdTopicIds = [];
$createdSubTopicIds = [];
$createdScoreIds = [];
$createdFocusSessionIds = [];
$runTag = 'bp_' . time() . '_' . wp_rand(1000, 9999);

$makeUser = static function (string $role, string $label, string $exam = 'JEE', string $class = 'Class 11') use (&$createdUsers, $runTag): int {
    if (!get_role($role)) {
        add_role($role, ucfirst($role), ['read' => true]);
    }
    $login = $label . '_' . $runTag;
    $uid = wp_insert_user([
        'user_login'   => $login,
        'user_pass'    => wp_generate_password(20, true),
        'user_email'   => $login . '@example.local',
        'display_name' => ucfirst($label) . ' Blueprint Fixture',
        'role'         => $role,
    ]);
    if (is_wp_error($uid)) {
        throw new RuntimeException('Failed to create fixture user: ' . $uid->get_error_message());
    }
    $uid = (int) $uid;
    $createdUsers[] = $uid;
    update_user_meta($uid, 'cnm_is_test_fixture', '1');
    update_user_meta($uid, 'cnm_onboarding_completed', '1');
    if ($role === 'student' || $role === 'subscriber') {
        update_user_meta($uid, 'cnm_target_exam', $exam);
        update_user_meta($uid, 'cnm_class', $class);
        update_user_meta($uid, 'cnm_academic_class', str_contains($class, '12') ? '12' : '11');
    }
    return $uid;
};

try {
    $entRepo = new EntitlementRepository($wpdb);
    $toolRepo = new UniversalToolRepository();
    $courseRepo = cnm_app(CourseRepository::class) ?: new CourseRepository($entRepo);
    $bpService = new BlueprintReadModelService($toolRepo);
    $rsService = new RankSnapshotService();
    $planService = new PlanJourneyService();
    $homeService = new RefocusHomeService();

    $studentId         = $makeUser('student', 'refocus_stu', 'JEE', 'Class 11');
    $availStudentId    = $makeUser('student', 'avail_stu', 'JEE', 'Class 12');
    $nonRefocusStuId   = $makeUser('student', 'norefocus_stu', 'JEE', 'Class 11');
    $linkedParentId    = $makeUser('parent', 'linked_par');
    $unlinkedParentId  = $makeUser('parent', 'unlinked_par');

    foreach ([$studentId, $availStudentId] as $sid) {
        $entRepo->grantEntitlement($sid, 'refocus', ['source' => 'rbt_test', 'is_unlimited' => true]);
        update_user_meta($sid, 'cnm_student_entitlements', ['REFOCUS']);
    }
    $entRepo->grantEntitlement($nonRefocusStuId, 'reconnect', ['source' => 'rbt_test', 'is_unlimited' => true]);
    update_user_meta($nonRefocusStuId, 'cnm_student_entitlements', ['RECONNECT']);

    // Link $linkedParentId -> $studentId
    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $linkedParentId,
        'student_id'        => $studentId,
        'relationship_type' => 'parent',
        'share_token'       => 'tok_' . $runTag,
        'created_at'        => current_time('mysql'),
    ]);

    // -------------------------------------------------------------------------
    // 1. Auth, Entitlement & Parent Read-Only Scoping
    // -------------------------------------------------------------------------
    echo "\n--- 1. Auth, Entitlement & Parent Read-Only Scoping ---\n";
    wp_set_current_user(0);
    $anonRes = rbtRest('GET', '/blueprint/state');
    rbtOk($anonRes['status'] === 401, 'Anonymous GET /blueprint/state returns 401');

    wp_set_current_user($nonRefocusStuId);
    $noEntGet = rbtRest('GET', '/blueprint/state');
    $noEntPost = rbtRest('POST', '/blueprint/draft', ['target_exam' => 'JEE']);
    rbtOk($noEntGet['status'] === 403 && $noEntPost['status'] === 403, 'Non-REFOCUS student receives 403 on GET /blueprint/state and POST /blueprint/draft');

    wp_set_current_user($unlinkedParentId);
    $unlinkedGet = rbtRest('GET', '/blueprint/state', ['student_id' => $studentId]);
    rbtOk($unlinkedGet['status'] === 403, 'Unlinked parent receives 403 on GET /blueprint/state?student_id=...');

    wp_set_current_user($linkedParentId);
    $linkedGet = rbtRest('GET', '/blueprint/state', ['student_id' => $studentId]);
    $linkedDraft = rbtRest('POST', '/blueprint/draft', ['student_id' => $studentId, 'target_exam' => 'JEE']);
    $linkedSave = rbtRest('POST', '/blueprint/save', ['student_id' => $studentId, 'data' => ['status' => 'draft']]);
    $linkedPub = rbtRest('POST', '/blueprint/publish', ['student_id' => $studentId]);
    rbtOk(
        $linkedGet['status'] === 200 && !empty($linkedGet['data']['success']),
        'Linked parent receives 200 on read-only GET /blueprint/state?student_id=... (aligned with REFOCUS Home navigation)'
    );
    rbtOk(
        $linkedDraft['status'] === 403 && $linkedSave['status'] === 403 && $linkedPub['status'] === 403,
        'Linked parent receives 403 on all Blueprint mutation endpoints (POST /draft, /save, /publish)'
    );

    // -------------------------------------------------------------------------
    // 2. Upstream Rank Snapshot -> Blueprint Connection & N/A vs Unrated Separation
    // -------------------------------------------------------------------------
    echo "\n--- 2. Rank Snapshot -> Blueprint Connection & N/A vs Unrated Separation ---\n";
    $chapRot  = md5('Class 11_Physics_08 Rotational Motion');
    $chapGrav = md5('Class 11_Physics_09 Gravitation');
    $chapKin  = md5('Class 11_Physics_02 Motion in a Straight Line');
    $chapNlm  = md5('Class 11_Physics_01 Units and Measurements, Basic Mathematics and Vectors');

    $rotAuthored = $courseRepo->upsertChapterSubtopics(
        2,
        $chapRot,
        '08 Rotational Motion',
        [
            ['sub_topic_name' => 'Torque and angular acceleration', 'is_required' => 1, 'sort_order' => 1],
            ['sub_topic_name' => 'Moment of inertia', 'is_required' => 1, 'sort_order' => 2],
        ],
        'Class 11',
        'BOTH',
        true
    );
    $createdTopicIds[] = (int) $rotAuthored['topic_id'];
    foreach ($rotAuthored['subtopics'] as $st) {
        $createdSubTopicIds[] = (int) $st['sub_topic_id'];
    }

    $gravAuthored = $courseRepo->upsertChapterSubtopics(
        2,
        $chapGrav,
        '09 Gravitation',
        [
            ['sub_topic_name' => 'Universal law of gravitation', 'is_required' => 1, 'sort_order' => 1],
            ['sub_topic_name' => 'Gravitational potential and escape speed', 'is_required' => 1, 'sort_order' => 2],
        ],
        'Class 11',
        'BOTH',
        true
    );
    $createdTopicIds[] = (int) $gravAuthored['topic_id'];
    foreach ($gravAuthored['subtopics'] as $st) {
        $createdSubTopicIds[] = (int) $st['sub_topic_id'];
    }

    $kinAuthored = $courseRepo->upsertChapterSubtopics(
        2,
        $chapKin,
        '02 Motion in a Straight Line',
        [
            ['sub_topic_name' => 'Position, displacement and velocity', 'is_required' => 1, 'sort_order' => 1],
            ['sub_topic_name' => 'Kinematic equations and graphs', 'is_required' => 1, 'sort_order' => 2],
        ],
        'Class 11',
        'BOTH',
        true
    );
    $createdTopicIds[] = (int) $kinAuthored['topic_id'];
    foreach ($kinAuthored['subtopics'] as $st) {
        $createdSubTopicIds[] = (int) $st['sub_topic_id'];
    }

    wp_set_current_user($studentId);

    // Subtopic-only ratings via RankSnapshotService:
    // - Rotational Motion: Sub1 = C, Sub2 = B -> effective C
    // - Gravitation: Sub1 = A, Sub2 = N/A -> effective N/A (A + N/A retains untouched-content needs, never B)
    // - Motion in a Straight Line: Sub1 = A, Sub2 = Unrated -> partial A (creates no false B)
    // - Newton's Laws of Motion: chapter-level B
    $rsService->rateItem($studentId, [
        'action_id'  => 'rbt_act_1_' . $runTag,
        'item_scope' => 'subtopic',
        'item_id'    => (string) $rotAuthored['subtopics'][0]['sub_topic_id'],
        'rating'     => 'C',
    ]);
    $rsService->rateItem($studentId, [
        'action_id'  => 'rbt_act_2_' . $runTag,
        'item_scope' => 'subtopic',
        'item_id'    => (string) $rotAuthored['subtopics'][1]['sub_topic_id'],
        'rating'     => 'B',
    ]);
    $rsService->rateItem($studentId, [
        'action_id'  => 'rbt_act_3_' . $runTag,
        'item_scope' => 'subtopic',
        'item_id'    => (string) $gravAuthored['subtopics'][0]['sub_topic_id'],
        'rating'     => 'A',
    ]);
    $rsService->rateItem($studentId, [
        'action_id'  => 'rbt_act_4_' . $runTag,
        'item_scope' => 'subtopic',
        'item_id'    => (string) $gravAuthored['subtopics'][1]['sub_topic_id'],
        'rating'     => 'N/A',
    ]);
    $rsService->rateItem($studentId, [
        'action_id'  => 'rbt_act_5_' . $runTag,
        'item_scope' => 'subtopic',
        'item_id'    => (string) $kinAuthored['subtopics'][0]['sub_topic_id'],
        'rating'     => 'A',
    ]);
    $rsService->rateItem($studentId, [
        'action_id'  => 'rbt_act_6_' . $runTag,
        'item_scope' => 'chapter',
        'item_id'    => $chapNlm,
        'rating'     => 'B',
    ]);

    $stateRes = rbtRest('GET', '/blueprint/state');
    rbtOk($stateRes['status'] === 200 && !empty($stateRes['data']['success']), 'Authenticated REFOCUS student GET /blueprint/state returns 200');
    $bp1 = $stateRes['data']['blueprint'];
    $cg1 = $bp1['evidence_inputs']['chapter_grades'] ?? [];
    $counts1 = $cg1['counts'] ?? [];

    rbtOk(
        ($counts1['C'] ?? -1) === 1
        && ($counts1['B'] ?? -1) === 1
        && ($counts1['A'] ?? -1) === 1
        && ($counts1['N/A'] ?? -1) === 1
        && ($cg1['unassessed_count'] ?? 0) > 10,
        'Blueprint chapter_grades counts strictly separate A (1, partial A creates no false B), B (1), C (1), N/A (1, A+N/A untouched), and Unrated (' . ($cg1['unassessed_count'] ?? 0) . ')'
    );
    rbtOk(
        str_contains((string) ($cg1['display_summary'] ?? ''), 'N/A (Not started): 1')
        && str_contains((string) ($cg1['display_summary'] ?? ''), 'Unrated:')
        && !str_contains((string) ($cg1['display_summary'] ?? ''), 'Unassessed: 1'),
        'Blueprint display_summary labels explicit N/A as "N/A (Not started)" and separates "Unrated" (never calling N/A "Unassessed")'
    );

    $proposed1 = $bp1['proposed_tasks_next_7_days'] ?? [];
    $proposedChapters = array_column($proposed1, 'chapter');
    rbtOk(
        in_array('08 Rotational Motion', $proposedChapters, true)
        && in_array('09 Gravitation', $proposedChapters, true),
        'Subtopic-only C (08 Rotational Motion) and A+N/A untouched subtopic chapter (09 Gravitation) drive Blueprint 7-day task proposals'
    );

    $kinFalseB = false;
    foreach ($proposed1 as $pt) {
        if (($pt['chapter'] ?? '') === '02 Motion in a Straight Line' && str_contains(strtolower((string) ($pt['priority_reason'] ?? '')), 'grade b')) {
            $kinFalseB = true;
        }
    }
    rbtOk(!$kinFalseB, 'Partly assessed A-only chapter (02 Motion in a Straight Line) never manufactures a false Grade B diagnosis');

    // -------------------------------------------------------------------------
    // 3. Two-Way Availability Connection (Weekly Planner <-> Blueprint <-> REFOCUS Home)
    // -------------------------------------------------------------------------
    echo "\n--- 3. Two-Way Availability Connection (Weekly Planner <-> Blueprint <-> REFOCUS Home) ---\n";
    wp_set_current_user($availStudentId);

    // 3a. Save availability first in Weekly Planner (21h/week) -> verify Blueprint prefills from Power Planner
    $planAvailSave = $planService->saveAvailability($availStudentId, 21.0, []);
    rbtOk(!empty($planAvailSave['success']), 'Saved 21.0h/wk availability in Weekly Planner (power_planner)');

    $availBp1 = $bpService->buildBlueprint($availStudentId);
    rbtOk(
        ($availBp1['assumptions']['availability_source'] ?? '') === 'Power Planner'
        && abs((float) ($availBp1['assumptions']['weekly_availability_total_hours'] ?? 0) - 21.0) < 0.2,
        'BlueprintReadModelService prefills weekly availability (21h/wk) from Power Planner when Blueprint has no saved override'
    );

    // 3b. Save availability directly in Blueprint (day-map array summing to 28h/wk) on a student without power_planner availability
    wp_set_current_user($studentId);
    $homeBefore = $homeService->getHomeViewModel($studentId);
    rbtOk(
        array_key_exists('available_minutes', $homeBefore['weekly_summary'] ?? [])
        && $homeBefore['weekly_summary']['available_minutes'] === null
        && ($homeBefore['state_card']['steps'][1]['status_label'] ?? '') === 'Not set',
        'Before Blueprint draft save, REFOCUS Home reports Step 2 weekly availability as "Not set" (available_minutes === null)'
    );

    $nowIst = new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata'));
    $todayStr = $nowIst->format('Y-m-d');
    $shortExamDate = $nowIst->modify('+30 days')->format('Y-m-d');
    $draftRes = rbtRest('POST', '/blueprint/draft', [
        'start_date'  => $todayStr,
        'exam_date'   => $shortExamDate,
        'target_exam' => 'JEE',
        'target_score'=> 245,
        'buffer_pct'  => 10,
        'weekly_availability_hours' => [
            'Monday'    => 4.0,
            'Tuesday'   => 4.0,
            'Wednesday' => 4.0,
            'Thursday'  => 4.0,
            'Friday'    => 4.0,
            'Saturday'  => 4.0,
            'Sunday'    => 4.0,
        ],
    ]);
    rbtOk($draftRes['status'] === 200 && !empty($draftRes['data']['success']), 'POST /blueprint/draft recalculates and persists Blueprint assumptions (HTTP 200)');

    $homeAfterBpDraft = $homeService->getHomeViewModel($studentId);
    rbtOk(
        ($homeAfterBpDraft['weekly_summary']['available_minutes'] ?? 0) === 1680
        && ($homeAfterBpDraft['state_card']['steps'][1]['status_label'] ?? '') === '28h / wk'
        && ($homeAfterBpDraft['state_card']['steps'][1]['state'] ?? '') === 'done'
        && ($homeAfterBpDraft['state_card']['steps'][2]['status_label'] ?? '') === 'Draft saved',
        'REFOCUS Home recognizes Blueprint 7-day availability map (28h / wk = 1680m, Step 2 done, Step 3 Draft saved)'
    );

    // -------------------------------------------------------------------------
    // 4. Horizon Validation, Shortened Exam Horizon & Recalculation Revision Diff
    // -------------------------------------------------------------------------
    echo "\n--- 4. Horizon Validation, Shortened Exam Horizon & Recalculation Revision Diff ---\n";
    $bpShort = $draftRes['data']['blueprint'];
    rbtOk(
        !empty($bpShort['horizon']['is_shortened'])
        && (int) ($bpShort['horizon']['total_days'] ?? 0) === 30
        && is_array($draftRes['data']['revision_diff'] ?? null),
        'Shortened exam horizon concludes day preceding exam (30 calendar days) and returns structured revision_diff'
    );

    $badDateRes = rbtRest('POST', '/blueprint/draft', [
        'start_date' => $todayStr,
        'exam_date'  => $todayStr,
    ]);
    rbtOk($badDateRes['status'] === 400, 'POST /blueprint/draft rejects exam_date <= start_date with HTTP 400');

    // Seed an unfinished past Blueprint task in power_planner to verify zero silent rollover on recalculate
    $yesterdayStr = $nowIst->modify('-1 day')->format('Y-m-d');
    $existingPreSeed = $toolRepo->getCurrentState($studentId, 'power_planner', 'default');
    $seedOpts = $existingPreSeed ? ['expected_revision' => (int) ($existingPreSeed->data_decoded['revision'] ?? 0)] : [];
    $toolRepo->saveState($studentId, 'power_planner', 'default', [
        'revision' => 1,
        'roadmap'  => [
            'goal'       => 'Crack JEE Main Physics & Math',
            'horizon'    => 'JEE Main 2027',
            'priorities' => [['id' => 'prio_1', 'title' => 'Rotational Dynamics']],
        ],
        'reviews'  => [
            '2026-W43' => ['status' => 'draft', 'what_worked' => 'Consistent morning blocks'],
        ],
        'assumptions' => [
            'weekly_availability_hours' => 28.0,
        ],
        'planner' => [
            $yesterdayStr => [
                'blocks' => [
                    [
                        'id'                => 'blk_bp_past_unfinished',
                        'blueprint_task_id' => 'bp_task_past_01',
                        'origin'            => 'blueprint',
                        'source'            => 'blueprint',
                        'title'             => 'Past Unfinished Rotational Block',
                        'subject'           => 'Physics',
                        'chapter'           => '08 Rotational Motion',
                        'duration'          => 60,
                        'status'            => 'Not Started',
                        'is_completed'      => false,
                    ],
                ],
            ],
            $todayStr => [
                'blocks' => [
                    [
                        'id'                   => 'blk_manual_today_1',
                        'title'                => 'School Coaching Doubt Sheet',
                        'subject'              => 'Mathematics',
                        'chapter'              => '05 Complex Numbers',
                        'task_type'            => 'Practice',
                        'duration'             => 60,
                        'completion_criterion' => 'Finish 8 coaching problems.',
                        'status'               => 'Not Started',
                        'is_completed'         => false,
                    ],
                ],
            ],
        ],
    ], 'active', 0.0, $seedOpts);

    $recalcWithPast = rbtRest('POST', '/blueprint/draft', [
        'start_date'  => $todayStr,
        'target_exam' => 'JEE',
        'buffer_pct'  => 10,
        'weekly_availability_hours' => [
            'Monday' => 4.0, 'Tuesday' => 4.0, 'Wednesday' => 4.0,
            'Thursday' => 4.0, 'Friday' => 4.0, 'Saturday' => 4.0, 'Sunday' => 4.0,
        ],
    ]);
    $revDiff2 = $recalcWithPast['data']['revision_diff'] ?? [];
    rbtOk(
        $recalcWithPast['status'] === 200
        && count($revDiff2['uncompleted_past_tasks'] ?? []) === 1
        && (int) ($revDiff2['preserved_manual_count'] ?? 0) === 1,
        'Recalculation surfaces unfinished past Blueprint tasks honestly without rolling them forward, and counts preserved manual commitments'
    );

    // -------------------------------------------------------------------------
    // 5. Canonical Publishing to Weekly Planner, Deduplication & Partial-Write Protection
    // -------------------------------------------------------------------------
    echo "\n--- 5. Canonical Publishing, Deduplication, Concurrency Guard & Partial-Write Safety ---\n";
    $pubRes1 = rbtRest('POST', '/blueprint/publish', []);
    rbtOk(
        $pubRes1['status'] === 200
        && !empty($pubRes1['data']['success'])
        && (int) ($pubRes1['data']['published_count'] ?? 0) > 0,
        'POST /blueprint/publish publishes capacity-bounded 7-day tasks into canonical power_planner (count=' . ($pubRes1['data']['published_count'] ?? 0) . ')'
    );

    // Verify downstream PlanJourneyService (`Weekly Planner` + `Today's Execution Queue`) sees clean titles, `source === 'blueprint'`, and zero `[Blueprint: ...]` clutter
    $fullPlan = $planService->getFullPlan($studentId);
    $todayQueue = $fullPlan['today_tasks'] ?? [];
    $foundCleanBpTask = false;
    $firstBpBlockId = null;
    $firstBpDate = null;
    foreach (($fullPlan['week_schedule'] ?? []) as $dayEntry) {
        foreach (($dayEntry['blocks'] ?? []) as $tk) {
            if (($tk['source'] ?? '') === 'blueprint' && ($tk['id'] ?? '') !== 'blk_bp_past_unfinished') {
                $firstBpBlockId = $tk['id'];
                $firstBpDate = $dayEntry['date'];
                if (
                    ($tk['source_title'] ?? '') === '90-Day Blueprint'
                    && !empty($tk['title'])
                    && $tk['title'] !== 'Scheduled Study Block'
                    && !str_contains((string) ($tk['notes'] ?? ''), '[Blueprint:')
                ) {
                    $foundCleanBpTask = true;
                }
                break 2;
            }
        }
    }
    rbtOk($foundCleanBpTask, 'PlanJourneyService::getFullPlan() resolves published Blueprint blocks with source="blueprint", source_title="90-Day Blueprint", clean title, and clean notes');

    // Verify Blueprint state atomically persisted published_info.published_task_ids during publish transaction
    $savedBpAfterPublish = $bpService->loadSavedBlueprintState($studentId);
    rbtOk(
        ($savedBpAfterPublish['status'] ?? '') === 'active'
        && !empty($savedBpAfterPublish['published_info']['published_at'])
        && count($savedBpAfterPublish['published_info']['published_task_ids'] ?? []) >= (int) ($pubRes1['data']['published_count'] ?? 0),
        'publishToPlanner() atomically persists published_info.published_task_ids and active status inside blueprint tool state'
    );

    // Verify REFOCUS Home advances to Returning / Active Plan state once Blueprint publishes into today/week
    $homeAfterPublish = $homeService->getHomeViewModel($studentId);
    rbtOk(
        in_array($homeAfterPublish['home_state'] ?? '', ['state_a_today_active', 'state_d_no_mission_today'], true)
        && (int) ($homeAfterPublish['weekly_summary']['planned_minutes'] ?? 0) > 0
        && ($homeAfterPublish['weekly_summary']['mode'] ?? 'no_plan') !== 'no_plan',
        'REFOCUS Home recognizes published Blueprint tasks as an active current-week plan (home_state=' . ($homeAfterPublish['home_state'] ?? 'unknown') . ')'
    );

    // Mark first published Blueprint task completed with a student completion note, then re-publish and verify idempotent deduplication + completion preservation
    if ($firstBpBlockId && $firstBpDate) {
        $compRes = $planService->recordCompletion($studentId, $firstBpBlockId, $firstBpDate, 'Solved all 15 rotational torque problems independently.', true);
        rbtOk(!empty($compRes['success']), 'Completed published Blueprint task via PlanJourneyService::recordCompletion()');
    }

    $beforeRepublishState = $toolRepo->getCurrentState($studentId, 'power_planner', 'default')->data_decoded;
    $countOnFirstDateBefore = count($beforeRepublishState['planner'][$firstBpDate]['blocks'] ?? []);

    $pubRes2 = rbtRest('POST', '/blueprint/publish', []);
    $afterRepublishState = $toolRepo->getCurrentState($studentId, 'power_planner', 'default')->data_decoded;
    $countOnFirstDateAfter = count($afterRepublishState['planner'][$firstBpDate]['blocks'] ?? []);

    $preservedCompletedNote = false;
    foreach (($afterRepublishState['planner'][$firstBpDate]['blocks'] ?? []) as $blk) {
        if (($blk['id'] ?? '') === $firstBpBlockId) {
            $preservedCompletedNote = !empty($blk['is_completed'])
                && ($blk['status'] ?? '') === 'Completed'
                && ($blk['completion_note'] ?? '') === 'Solved all 15 rotational torque problems independently.';
        }
    }
    rbtOk(
        $pubRes2['status'] === 200
        && $countOnFirstDateAfter === $countOnFirstDateBefore
        && $preservedCompletedNote,
        'Repeated POST /blueprint/publish deduplicates in-place without duplicating blocks and preserves student completion status & completion_note'
    );

    // Concurrent manual commitment race via test_interleave_hook -> atomic 409 conflict rollback
    $proposedForRace = $bpService->buildBlueprint($studentId)['proposed_tasks_next_7_days'] ?? [];
    $raceDate = $proposedForRace[0]['planned_date'] ?? $todayStr;
    $raceResult = $bpService->publishToPlanner($studentId, $proposedForRace, [
        'test_interleave_hook' => static function () use ($toolRepo, $studentId, $raceDate): void {
            $currObj = $toolRepo->getCurrentState($studentId, 'power_planner', 'default');
            $curr = $currObj ? $currObj->data_decoded : [];
            $expectedRev = (int) ($curr['revision'] ?? 0);
            $curr['planner'][$raceDate]['blocks'][] = [
                'id'       => 'blk_concurrent_manual_heavy',
                'title'    => 'Concurrent Full-Length Mock Test',
                'subject'  => 'Physics',
                'duration' => 240,
                'status'   => 'Not Started',
            ];
            $toolRepo->saveState($studentId, 'power_planner', 'default', $curr, 'active', 0.0, [
                'expected_revision' => $expectedRev,
            ]);
        },
    ]);
    rbtOk(
        empty($raceResult['success'])
        && !empty($raceResult['conflict'])
        && !empty($raceResult['concurrent_race_detected']),
        'Concurrent manual planner commitment exceeding net capacity triggers atomic rollback + conflict response without overwriting manual task'
    );

    // Verify UniversalToolRepository::saveState partial replacement payload (omitting roadmap, reviews, assumptions) preserves them!
    $latestStateObj = $toolRepo->getCurrentState($studentId, 'power_planner', 'default');
    $latestDecoded = $latestStateObj ? $latestStateObj->data_decoded : [];
    $latestPlannerOnly = $latestDecoded['planner'] ?? [];
    $latestExpectedRev = (int) ($latestDecoded['revision'] ?? 0);
    $toolRepo->saveState($studentId, 'power_planner', 'default', [
        'schemaVersion' => 1,
        'planner'       => $latestPlannerOnly,
    ], 'active', 0.0, [
        'expected_revision' => $latestExpectedRev,
    ]);
    $afterPartialSave = $toolRepo->getCurrentState($studentId, 'power_planner', 'default')->data_decoded;
    rbtOk(
        !empty($afterPartialSave['roadmap']['priorities'])
        && !empty($afterPartialSave['reviews']['2026-W43'])
        && isset($afterPartialSave['assumptions']['weekly_availability_hours']),
        'UniversalToolRepository::saveState preserves roadmap, reviews, and assumptions when a partial power_planner payload omits them'
    );

    // -------------------------------------------------------------------------
    // 6. Real MySQL Query Failure vs Empty Evidence & Write Failure (503)
    // -------------------------------------------------------------------------
    echo "\n--- 6. Real MySQL Query Failure vs Empty State & Write Persistence Guards ---\n";

    // Student has 0 rows in cnm_test_scores and 0 rows in cnm_focus_sessions right now.
    // Inject real SQL failures on cnm_test_scores and cnm_focus_sessions and prove Blueprint NEVER reports "No assessments recorded" or verified 0h study!
    $failTelemetryQueriesFilter = static function (string $sql) use ($p): string {
        if (stripos($sql, 'SELECT ') !== false && str_contains($sql, $p . 'cnm_test_scores')) {
            return "SELECT __BROKEN_TEST_SCORES_COL__ FROM {$p}cnm_test_scores";
        }
        if (stripos($sql, 'SELECT ') !== false && str_contains($sql, $p . 'cnm_focus_sessions')) {
            return "SELECT __BROKEN_FOCUS_SESSIONS_COL__ FROM {$p}cnm_focus_sessions";
        }
        return $sql;
    };
    add_filter('query', $failTelemetryQueriesFilter, 9999);
    try {
        $bpSqlFail = $bpService->buildBlueprint($availStudentId);
    } finally {
        remove_filter('query', $failTelemetryQueriesFilter, 9999);
        $wpdb->last_error = '';
    }

    $laFail = $bpSqlFail['evidence_inputs']['latest_assessment'] ?? [];
    $rsFail = $bpSqlFail['evidence_inputs']['recorded_study'] ?? [];
    rbtOk(
        !empty($bpSqlFail['meta']['has_unavailable_sources'])
        && ($bpSqlFail['meta']['source_status']['test_scores']['status'] ?? '') === 'source_unavailable'
        && ($bpSqlFail['meta']['source_status']['focus_sessions']['status'] ?? '') === 'source_unavailable'
        && !empty($laFail['source_unavailable'])
        && ($laFail['source'] ?? '') === 'Source Unavailable'
        && !empty($rsFail['source_unavailable'])
        && ($rsFail['source'] ?? '') === 'Source Unavailable',
        'Actual SQL failure on cnm_test_scores & cnm_focus_sessions marks source_unavailable ("Source Unavailable") and NEVER masquerades as "No assessments recorded" or verified 0h study'
    );

    // Real SQL failure on cnm_academic_sub_topics during Rank Snapshot read inside Blueprint
    $failRankSubtopicsFilter = static function (string $sql) use ($p): string {
        if (stripos($sql, 'SELECT ') !== false && str_contains($sql, $p . 'cnm_academic_sub_topics')) {
            return "SELECT __BROKEN_SUBTOPICS_COL__ FROM {$p}cnm_academic_sub_topics";
        }
        return $sql;
    };
    add_filter('query', $failRankSubtopicsFilter, 9999);
    try {
        $bpRankSqlFail = $bpService->buildBlueprint($studentId);
    } finally {
        remove_filter('query', $failRankSubtopicsFilter, 9999);
        $wpdb->last_error = '';
    }
    rbtOk(
        !empty($bpRankSqlFail['meta']['has_unavailable_sources'])
        && ($bpRankSqlFail['meta']['source_status']['rank_snapshot']['status'] ?? '') === 'source_unavailable'
        && !empty($bpRankSqlFail['evidence_inputs']['chapter_grades']['source_unavailable'])
        && ($bpRankSqlFail['evidence_inputs']['chapter_grades']['display_summary'] ?? '') === 'Rank Snapshot source temporarily unavailable',
        'Actual SQL failure on Rank Snapshot subtopics marks chapter_grades.source_unavailable=true and never displays an empty/unassessed summary'
    );

    // Simulated / failed write persistence returns false / HTTP 503
    $bpService->setSimulatedFailure('blueprint_write', 'Simulated DB write failure');
    $writeOk = $bpService->saveRawBlueprintState($studentId, ['status' => 'draft']);
    $recalcFailThrown = false;
    try {
        $bpService->recalculate($studentId, ['target_exam' => 'JEE']);
    } catch (RuntimeException $e) {
        $recalcFailThrown = true;
    }
    $bpService->clearSimulatedFailures();
    rbtOk(!$writeOk && $recalcFailThrown, 'Failed Blueprint DB persistence returns false / throws RuntimeException (HTTP 503) rather than reporting false save success');

    // -------------------------------------------------------------------------
    // 6B. 90-Day Blueprint v1 Core Journeys, Milestones, Selective Handoff & Honesty
    // -------------------------------------------------------------------------
    echo "\n--- 6B. 90-Day Blueprint v1 Core Journeys, Milestones, Selective Handoff & Honesty ---\n";

    $v1CourseIds = [];
    $v1LessonIds = [];
    $v1CheckpointIds = [];

    try {
        $v1StuId = $makeUser('student', 'v1_bp_stu', 'JEE', 'Class 11');
        $entRepo->grantEntitlement($v1StuId, 'refocus', ['source' => 'rbt_v1', 'is_unlimited' => true]);
        update_user_meta($v1StuId, 'cnm_student_entitlements', ['REFOCUS']);

        $wpdb->insert($p . 'cnm_parent_student_mappings', [
            'parent_id'         => $linkedParentId,
            'student_id'        => $v1StuId,
            'relationship_type' => 'parent',
            'share_token'       => 'tok_v1_' . $runTag,
            'created_at'        => current_time('mysql'),
        ]);

        // 6B.1 Honest setup state + zero DB mutations on GET
        wp_set_current_user($v1StuId);
        $beforeToolRows = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = %d",
            $v1StuId
        ));
        $setupGet = rbtRest('GET', '/blueprint/state');
        $afterToolRows = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = %d",
            $v1StuId
        ));
        $setupBp = $setupGet['data']['blueprint'] ?? [];
        rbtOk(
            $setupGet['status'] === 200
            && $beforeToolRows === 0
            && $afterToolRows === 0
            && empty($setupBp['meta']['is_saved'])
            && (int) ($setupBp['meta']['version'] ?? -1) === 0,
            'GET /blueprint/state performs zero DB writes on load (unsaved provisional state stays version 0)'
        );
        rbtOk(
            ($setupBp['plan_status']['state'] ?? '') === 'setup_needed'
            && !empty($setupBp['plan_status']['missing_ratings'])
            && !empty($setupBp['plan_status']['missing_availability'])
            && empty($setupBp['capacity_card']['has_explicit_availability'])
            && ($setupBp['capacity_card']['available_label'] ?? '') === 'Not set'
            && ($setupBp['mentor_guidance']['state'] ?? '') === 'unassigned'
            && ($setupBp['mentor_guidance']['visible'] ?? false) === true,
            'No ratings + no availability + no mentor assigned renders honest setup_needed state with independent planning available'
        );

        // 6B.2 Partial ratings provisional Blueprint + repaired Rank Snapshot rules + real lesson link vs honest gap
        // Rate Rotational Motion (subtopics already authored earlier in test!) as C, Gravitation as N/A, and Motion in a Straight Line as partial A (1 of 2 subtopics = A)
        $rotTopics = $wpdb->get_row($wpdb->prepare(
            "SELECT topic_id FROM {$p}cnm_academic_topics WHERE chapter_key = %s AND is_test_fixture = 1 ORDER BY topic_id DESC LIMIT 1",
            md5('Class 11_Physics_08 Rotational Motion')
        ), ARRAY_A);
        $rotSubIds = $rotTopics ? $wpdb->get_col($wpdb->prepare(
            "SELECT sub_topic_id FROM {$p}cnm_academic_sub_topics WHERE topic_id = %d ORDER BY sort_order ASC",
            (int) $rotTopics['topic_id']
        )) : [];

        $kinChapKey = md5('Class 11_Physics_02 Motion in a Straight Line');
        $kinAuth = $courseRepo->upsertChapterSubtopics(
            2,
            $kinChapKey,
            '02 Motion in a Straight Line',
            [
                ['sub_topic_name' => 'Instantaneous velocity', 'is_required' => 1, 'sort_order' => 1],
                ['sub_topic_name' => 'Relative motion 1D', 'is_required' => 1, 'sort_order' => 2],
            ],
            'Class 11',
            'BOTH',
            true
        );
        $createdTopicIds[] = (int) $kinAuth['topic_id'];
        foreach ($kinAuth['subtopics'] as $kst) {
            $createdSubTopicIds[] = (int) $kst['sub_topic_id'];
        }

        if (!empty($rotSubIds[0])) {
            $rsService->rateItem($v1StuId, [
                'action_id'  => 'v1_r1_' . $runTag,
                'item_scope' => 'subtopic',
                'item_id'    => (string) $rotSubIds[0],
                'rating'     => 'C',
            ]);
        }
        $rsService->rateItem($v1StuId, [
            'action_id'  => 'v1_r2_' . $runTag,
            'item_scope' => 'chapter',
            'item_id'    => md5('Class 11_Physics_09 Gravitation'),
            'rating'     => 'N/A',
        ]);
        // Partial A: rate ONLY subtopic 1 of Motion in a Straight Line as A, leaving subtopic 2 unrated
        $rsService->rateItem($v1StuId, [
            'action_id'  => 'v1_r3_' . $runTag,
            'item_scope' => 'subtopic',
            'item_id'    => (string) $kinAuth['subtopics'][0]['sub_topic_id'],
            'rating'     => 'A',
        ]);

        // Before authoring a lesson for Rotational Motion, verify missing lesson & missing prerequisite/schedule stay honest
        $provBeforeLesson = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $p1PriosBefore = $provBeforeLesson['phase_plans'][0]['priorities'] ?? [];
        $rotPrioBefore = null;
        $gravPrioBefore = null;
        $kinPrioBefore = null;
        $rotIdx = -1;
        $gravIdx = -1;
        foreach ($p1PriosBefore as $idx => $pr) {
            if (str_contains((string) ($pr['chapter'] ?? ''), 'Rotational Motion')) {
                $rotPrioBefore = $pr;
                $rotIdx = $idx;
            }
            if (str_contains((string) ($pr['chapter'] ?? ''), 'Gravitation')) {
                $gravPrioBefore = $pr;
                $gravIdx = $idx;
            }
            if (str_contains((string) ($pr['chapter'] ?? ''), 'Motion in a Straight Line')) {
                $kinPrioBefore = $pr;
            }
        }
        rbtOk(
            ($provBeforeLesson['plan_status']['state'] ?? '') === 'provisional'
            && str_contains((string) ($provBeforeLesson['plan_status']['pill_text'] ?? ''), 'Continue assessment')
            && $rotPrioBefore !== null
            && $gravPrioBefore !== null
            && $rotIdx < $gravIdx
            && ($gravPrioBefore['rating'] ?? '') === 'N/A'
            && ($gravPrioBefore['recommended_work'] ?? '') === 'First exposure',
            'Partial ratings produce usable provisional Blueprint where C precedes N/A while untouched N/A receives reserved Phase 1 capacity'
        );
        rbtOk(
            $kinPrioBefore !== null
            && ($kinPrioBefore['rating'] ?? '') === 'A'
            && ($kinPrioBefore['coverage_state'] ?? '') === 'partially_rated'
            && ($kinPrioBefore['rating_note'] ?? '') === 'Partly rated (A so far)',
            'Partial A chapter (1/2 subtopics rated A) stays A with partially_rated coverage and NEVER becomes false B'
        );
        rbtOk(
            ($rotPrioBefore['prerequisite_status'] ?? '') === 'unknown'
            && ($rotPrioBefore['teaching_schedule_status'] ?? '') === 'unknown'
            && empty($rotPrioBefore['learning_link']['available'])
            && ($rotPrioBefore['learning_link']['gap_label'] ?? '') === 'No linked lesson published yet'
            && !empty($rotPrioBefore['weightage_is_assumption'])
            && str_contains((string) ($rotPrioBefore['weightage_assumption'] ?? ''), 'planning weightage assumption'),
            'Missing lesson, prerequisite, and teaching schedule remain honestly unknown/unlinked, and v2025.1 weightage is labeled an internal planning assumption'
        );

        // Now author a real disposable RECONNECT concept lesson + downstream REINFORCE practice lesson linked via linked_concept_lesson_id
        $entRepo->grantEntitlement($v1StuId, 'reconnect', ['source' => 'rbt_v1', 'is_unlimited' => true]);
        update_user_meta($v1StuId, 'cnm_student_entitlements', ['REFOCUS', 'RECONNECT']);

        $hasCourseFixtureCol = (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'is_test_fixture'",
            $p . 'cnm_courses'
        ));
        $courseRow = [
            'title'        => 'Fixture Mechanics ' . $runTag,
            'slug'         => 'fixture-mechanics-' . strtolower($runTag),
            'product_code' => 'reconnect',
            'status'       => 'published',
            'sort_order'   => 1,
            'created_at'   => current_time('mysql'),
            'updated_at'   => current_time('mysql'),
        ];
        if ($hasCourseFixtureCol) {
            $courseRow['is_test_fixture'] = 1;
        }
        $wpdb->insert($p . 'cnm_courses', $courseRow);
        $conceptCourseId = (int) $wpdb->insert_id;
        $v1CourseIds[] = $conceptCourseId;

        $wpdb->insert($p . 'cnm_course_lessons', [
            'course_id'  => $conceptCourseId,
            'title'      => '08 Rotational Motion Foundations',
            'slug'       => 'rotational-motion-foundations-' . strtolower($runTag),
            'status'     => 'published',
            'sort_order' => 1,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ]);
        $conceptLessonId = (int) $wpdb->insert_id;
        $v1LessonIds[] = $conceptLessonId;
        update_option("cnm_lesson_meta_{$conceptLessonId}", [
            'subject_id' => 2,
            'topic_id'   => $rotTopics ? (int) $rotTopics['topic_id'] : 0,
        ], false);

        $wpdb->insert($p . 'cnm_course_lessons', [
            'course_id'  => $conceptCourseId,
            'title'      => 'Advanced Rotational Dynamics Drill',
            'slug'       => 'rotational-dynamics-drill-' . strtolower($runTag),
            'status'     => 'published',
            'sort_order' => 2,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ]);
        $downstreamLessonId = (int) $wpdb->insert_id;
        $v1LessonIds[] = $downstreamLessonId;
        update_option("cnm_lesson_meta_{$downstreamLessonId}", [
            'subject_id'               => 2,
            'linked_concept_lesson_id' => $conceptLessonId,
        ], false);

        $provWithLesson = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $rotPrioAfter = null;
        foreach (($provWithLesson['phase_plans'][0]['priorities'] ?? []) as $pr) {
            if (str_contains((string) ($pr['chapter'] ?? ''), 'Rotational Motion')) {
                $rotPrioAfter = $pr;
                break;
            }
        }
        rbtOk(
            $rotPrioAfter !== null
            && !empty($rotPrioAfter['learning_link']['available'])
            && str_contains((string) ($rotPrioAfter['learning_link']['url'] ?? ''), "/dashboard/courses/lesson/{$conceptLessonId}?return_to=blueprint")
            && ($rotPrioAfter['prerequisite_status'] ?? '') === 'authored'
            && str_contains(strtolower((string) ($rotPrioAfter['reason'] ?? '')), 'prerequisite for'),
            'Entitled authored RECONNECT lesson + linked_concept_lesson_id surfaces real lesson URL (?return_to=blueprint) and authored prerequisite reason'
        );

        // 6B.3 Structured v1 Save (Goal, Start Date, Availability, Editable Phase Priorities & Milestone Criteria), Reload, 409 Conflict & 503 Failure
        $chosenStart = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
        $expectedEnd90 = (new DateTimeImmutable($chosenStart, new DateTimeZone('Asia/Kolkata')))->modify('+89 days')->format('Y-m-d');

        $savePayload = [
            'expected_version' => 0,
            'assumptions'      => [
                'goal_statement'                  => 'Master Rotational Motion and Chemical Bonding with verified reassessments.',
                'target_exam'                     => 'JEE',
                'start_date'                      => $chosenStart,
                'exam_date'                       => '',
                'weekly_availability_total_hours' => 15.0,
                'buffer_pct'                      => 20.0,
            ],
            'phase_plans'      => [
                [
                    'phase_num'     => 1,
                    'title'         => 'Build core mechanics foundations',
                    'summary'       => 'Repair C gaps and start untouched N/A topics.',
                    'is_customized' => true,
                    'priorities'    => [
                        [
                            'chapter_id'       => md5('Class 11_Physics_08 Rotational Motion'),
                            'subject'          => 'Physics',
                            'chapter'          => '08 Rotational Motion',
                            'recommended_work' => 'Concept repair & derivations',
                            'reason'           => 'Blocking C gap before dynamics sets',
                        ],
                        [
                            'chapter_id'       => md5('Class 11_Physics_09 Gravitation'),
                            'subject'          => 'Physics',
                            'chapter'          => '09 Gravitation',
                            'recommended_work' => 'First exposure',
                            'reason'           => 'Reserved untouched N/A slot',
                        ],
                    ],
                    'milestone'     => [
                        'title'       => 'Use rotational motion independently',
                        'target_date' => (new DateTimeImmutable($chosenStart, new DateTimeZone('Asia/Kolkata')))->modify('+9 days')->format('Y-m-d'),
                        'criteria'    => [
                            [
                                'criterion_id'  => 'p1_c1',
                                'text'          => 'Explain moment of inertia theorems in your own words.',
                                'evidence_type' => 'self_report',
                                // Spoofed status fields must be stripped server-side!
                                'status_key'    => 'independent_verified',
                                'icon_kind'     => 'verified_check',
                            ],
                            [
                                'criterion_id'  => 'p1_c2',
                                'text'          => 'Solve 3 of 4 reassessment questions without help.',
                                'evidence_type' => 'independent_reassessment',
                                'status_key'    => 'independent_verified',
                            ],
                        ],
                    ],
                ],
            ],
        ];
        $v1SaveRes = rbtRest('POST', '/blueprint/save', $savePayload);
        $reloadedAfterSave = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $p1Reloaded = $reloadedAfterSave['phase_plans'][0] ?? [];
        $p2Reloaded = $reloadedAfterSave['phase_plans'][1] ?? [];
        $p3Reloaded = $reloadedAfterSave['phase_plans'][2] ?? [];

        rbtOk(
            $v1SaveRes['status'] === 200
            && !empty($reloadedAfterSave['meta']['is_saved'])
            && (int) ($reloadedAfterSave['meta']['version'] ?? 0) === 1
            && ($reloadedAfterSave['goal_and_horizon']['goal_statement'] ?? '') === 'Master Rotational Motion and Chemical Bonding with verified reassessments.'
            && ($reloadedAfterSave['goal_and_horizon']['start_date'] ?? '') === $chosenStart
            && ($reloadedAfterSave['goal_and_horizon']['end_date'] ?? '') === $expectedEnd90
            && ($p1Reloaded['days_label'] ?? '') === 'Days 1 – 30'
            && ($p2Reloaded['days_label'] ?? '') === 'Days 31 – 60'
            && ($p3Reloaded['days_label'] ?? '') === 'Days 61 – 90'
            && ($p1Reloaded['title'] ?? '') === 'Build core mechanics foundations'
            && ($p1Reloaded['milestone']['title'] ?? '') === 'Use rotational motion independently',
            'Save & reload restores goal, Day 1..Day 90 dates (start_date + 89d), exact phase day labels (1–30, 31–60, 61–90), and custom phase/milestone edits'
        );

        $c1Rel = $p1Reloaded['milestone']['criteria'][0] ?? [];
        $c2Rel = $p1Reloaded['milestone']['criteria'][1] ?? [];
        rbtOk(
            empty($c1Rel['is_verified_mastery'])
            && ($c1Rel['icon_kind'] ?? '') === 'document'
            && empty($c2Rel['is_verified_mastery'])
            && ($c2Rel['icon_kind'] ?? '') === 'circle_empty',
            'Client-spoofed milestone completion is stripped; pending criteria use document / circle_empty icons (never checked)'
        );

        // Stale expected_version -> HTTP 409 (prevents silent overwrite)
        $staleSave = rbtRest('POST', '/blueprint/save', [
            'expected_version' => 0,
            'assumptions'      => ['goal_statement' => 'Stale overwrite attempt'],
        ]);
        $afterStale = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        rbtOk(
            $staleSave['status'] === 409
            && !empty($staleSave['data']['conflict'])
            && ($afterStale['goal_and_horizon']['goal_statement'] ?? '') === 'Master Rotational Motion and Chemical Bonding with verified reassessments.',
            'Stale expected_version returns HTTP 409 conflict and prevents silent overwrite of saved Blueprint'
        );

        // Simulated transient write failure -> HTTP 503 preserving saved state
        set_transient('cnm_test_bp_fail_' . $v1StuId, [
            'operation' => 'write',
            'source'    => 'blueprint_write',
            'remaining' => 1,
            'message'   => 'Simulated DB write outage.',
        ], 60);
        $failSave = rbtRest('POST', '/blueprint/save', [
            'expected_version' => 1,
            'assumptions'      => ['goal_statement' => 'Should fail with 503'],
        ]);
        $afterFailSave = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        rbtOk(
            $failSave['status'] === 503
            && !empty($failSave['data']['retryable'])
            && (int) ($afterFailSave['meta']['version'] ?? 0) === 1,
            'Transient DB save failure returns HTTP 503 retryable=true and leaves authoritative saved Blueprint untouched'
        );

        // 6B.4 Upstream Rank Snapshot change detection + non-mutating preview (`preview_only: true`)
        $rsService->rateItem($v1StuId, [
            'action_id'  => 'v1_r4_' . $runTag,
            'item_scope' => 'chapter',
            'item_id'    => md5('Class 11_Chemistry_04 Chemical Bonding and Molecular Structure'),
            'rating'     => 'C',
        ]);
        $afterUpstreamRead = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        rbtOk(
            !empty($afterUpstreamRead['upstream_changes']['has_changes'])
            && !empty($afterUpstreamRead['upstream_changes']['ratings_changed'])
            && (int) ($afterUpstreamRead['meta']['version'] ?? 0) === 1
            && ($afterUpstreamRead['phase_plans'][0]['title'] ?? '') === 'Build core mechanics foundations',
            'Rating a new chapter in Rank Snapshot surfaces upstream_changes.has_changes=true on GET without mutating saved Blueprint'
        );

        $previewDraft = rbtRest('POST', '/blueprint/draft', [
            'preview_only' => true,
        ]);
        $afterPreviewRead = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        rbtOk(
            $previewDraft['status'] === 200
            && !empty($previewDraft['data']['preview_only'])
            && is_array($previewDraft['data']['revision_diff'] ?? null)
            && (int) ($afterPreviewRead['meta']['version'] ?? 0) === 1,
            'POST /blueprint/draft with preview_only=true previews proposed changes with zero DB mutations and preserves customized phases'
        );

        // 6B.5 Selective Weekly Planner handoff (`selected_task_ids`), preservation of existing blocks & duplicate prevention
        $toolRepo->saveState($v1StuId, 'power_planner', 'default', [
            'revision' => 1,
            'planner'  => [
                $chosenStart => [
                    'blocks' => [
                        [
                            'id'           => 'v1_existing_manual_1',
                            'title'        => 'Coaching Homework Sheet',
                            'subject'      => 'Mathematics',
                            'chapter'      => '05 Complex Numbers',
                            'duration'     => 30,
                            'status'       => 'Not Started',
                            'is_completed' => false,
                        ],
                    ],
                ],
            ],
        ]);

        // Empty selection must NOT silently schedule everything
        $emptyPub = rbtRest('POST', '/blueprint/publish', [
            'selected_task_ids' => [],
        ]);
        rbtOk($emptyPub['status'] === 400, 'POST /blueprint/publish with empty selected_task_ids=[] returns HTTP 400 and schedules nothing');

        $liveProposed = rbtRest('GET', '/blueprint/state')['data']['blueprint']['proposed_tasks_next_7_days'] ?? [];
        $firstTaskId = '';
        foreach ($liveProposed as $lp) {
            if (str_contains((string) ($lp['chapter'] ?? ''), 'Rotational Motion')) {
                $firstTaskId = (string) ($lp['task_id'] ?? '');
                break;
            }
        }
        if ($firstTaskId === '') {
            $firstTaskId = (string) ($liveProposed[0]['task_id'] ?? '');
        }
        $selectivePub1 = rbtRest('POST', '/blueprint/publish', [
            'selected_task_ids' => [$firstTaskId],
        ]);
        $selectivePub2 = rbtRest('POST', '/blueprint/publish', [
            'selected_task_ids' => [$firstTaskId],
        ]);

        $v1PlannerAfter = $toolRepo->getCurrentState($v1StuId, 'power_planner', 'default')->data_decoded['planner'] ?? [];
        $manualCountAfter = 0;
        $bpMatchingCountAfter = 0;
        foreach ($v1PlannerAfter as $dKey => $dObj) {
            foreach (($dObj['blocks'] ?? []) as $blk) {
                if (($blk['id'] ?? '') === 'v1_existing_manual_1') {
                    $manualCountAfter++;
                }
                if (($blk['blueprint_task_id'] ?? '') === $firstTaskId) {
                    $bpMatchingCountAfter++;
                }
            }
        }
        rbtOk(
            $selectivePub1['status'] === 200
            && (int) ($selectivePub1['data']['published_tasks_count'] ?? 0) === 1
            && $selectivePub2['status'] === 200
            && (int) ($selectivePub2['data']['published_tasks_count'] ?? -1) === 0
            && (int) ($selectivePub2['data']['skipped_duplicates'] ?? 0) === 1
            && $manualCountAfter === 1
            && $bpMatchingCountAfter === 1,
            'Selective publish schedules ONLY chosen task_id, preserves existing manual weekly task, and prevents duplicates on repeated clicks/retries'
        );

        // Verify Capacity graphic percentage exactly matches committed_minutes / available_minutes * 100
        $capCheck = $selectivePub1['data']['blueprint']['capacity_card'] ?? [];
        $expectedPct = round(((int) ($capCheck['committed_minutes'] ?? 0) / max(1, (int) ($capCheck['available_minutes'] ?? 900))) * 100, 1);
        rbtOk(
            abs((float) ($capCheck['committed_bar_pct'] ?? -1) - $expectedPct) < 0.05
            && str_contains((string) ($capCheck['graphic_measure_label'] ?? ''), 'Measures scheduled time, not completed study'),
            "Capacity bar graphic ({$capCheck['committed_bar_pct']}%) matches numbers ({$expectedPct}%) and states it measures scheduled planning time"
        );

        // 6B.6 Milestone honesty: lecture watch + focus timer + self-reported planner completion do NOT establish mastery
        $lectTable = $p . 'cnm_lecture_progress';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lectTable)) === $lectTable) {
            $wpdb->insert($lectTable, [
                'student_id'       => $v1StuId,
                'lesson_id'        => $conceptLessonId,
                'watched_seconds'  => 1800,
                'duration_seconds' => 1800,
                'is_completed'     => 1,
                'updated_at'       => current_time('mysql'),
            ]);
        }
        $yestFocusStr = (new DateTimeImmutable($chosenStart, new DateTimeZone('Asia/Kolkata')))->modify('-1 day')->format('Y-m-d');
        $wpdb->insert($p . 'cnm_focus_sessions', [
            'student_id'               => $v1StuId,
            'planned_duration_seconds' => 5400,
            'duration_seconds'         => 5400,
            'completion_status'        => 'completed',
            'objective'                => 'Rotational Motion derivations',
            'started_at'               => $yestFocusStr . ' 17:00:00',
            'completed_at'             => $yestFocusStr . ' 18:30:00',
        ]);
        $createdFocusSessionIds[] = (int) $wpdb->insert_id;

        // Mark Rotational Motion block self-reported completed via authoritative PlanJourneyService::recordCompletion()
        $v1RotBlockId = '';
        $v1RotBlockDate = '';
        foreach ($v1PlannerAfter as $dKey => $dObj) {
            foreach (($dObj['blocks'] ?? []) as $blk) {
                if (($blk['blueprint_task_id'] ?? '') === $firstTaskId) {
                    $v1RotBlockId = (string) ($blk['id'] ?? '');
                    $v1RotBlockDate = (string) $dKey;
                    break 2;
                }
            }
        }
        $planService->recordCompletion($v1StuId, $v1RotBlockId, $v1RotBlockDate, 'Explained moment of inertia theorems in my own words.', true);

        // Publish a checkpoint for Rotational Motion lesson, first test unattempted, then assisted, then independent
        $wpdb->insert($p . 'cnm_checkpoints', [
            'lesson_id'          => $conceptLessonId,
            'title'              => 'Rotational Motion Reassessment',
            'description'        => 'Fixture reassessment',
            'status'             => 'published',
            'passing_percentage' => 75.00,
            'version'            => 1,
            'created_by'         => $v1StuId,
            'created_at'         => current_time('mysql'),
            'updated_at'         => current_time('mysql'),
        ]);
        $chkId = (int) $wpdb->insert_id;
        $v1CheckpointIds[] = $chkId;

        $afterSelfReportBp = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $msCritsAfterSelf = $afterSelfReportBp['phase_plans'][0]['milestone']['criteria'] ?? [];
        rbtOk(
            ($msCritsAfterSelf[0]['status_key'] ?? '') === 'self_reported_complete'
            && ($msCritsAfterSelf[0]['icon_kind'] ?? '') === 'document'
            && ($msCritsAfterSelf[1]['status_key'] ?? '') === 'not_attempted'
            && ($msCritsAfterSelf[1]['icon_kind'] ?? '') === 'circle_empty'
            && empty($msCritsAfterSelf[1]['is_verified_mastery']),
            'Watching lecture + Focus timer + self-reported planner completion marks self-report criterion but leaves independent reassessment Not attempted (empty circle)'
        );

        // Assisted practice attempt (4/4 correct, but hint_viewed recorded on Q1..Q2) -> must report assisted_practice, NOT independent_verified!
        $detailed4 = [
            ['question_id' => 9001, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9002, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9003, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9004, 'is_correct' => true, 'is_unattempted' => false],
        ];
        $wpdb->insert($p . 'cnm_checkpoint_attempts', [
            'attempt_uuid'       => wp_generate_uuid4(),
            'checkpoint_id'      => $chkId,
            'lesson_id'          => $conceptLessonId,
            'student_id'         => $v1StuId,
            'attempt_number'     => 1,
            'checkpoint_version' => 1,
            'status'             => 'completed',
            'total_questions'    => 4,
            'correct_count'      => 4,
            'incorrect_count'    => 0,
            'unattempted_count'  => 0,
            'score_percentage'   => 100.00,
            'score_obtained'     => 4.00,
            'detailed_results'   => wp_json_encode($detailed4),
            'action_id'          => 'v1_att1_' . $runTag,
            'submitted_at'       => current_time('mysql'),
            'created_at'         => current_time('mysql'),
            'updated_at'         => current_time('mysql'),
        ]);
        foreach ([9001, 9002] as $qId) {
            $wpdb->insert($p . 'cnm_practice_events', [
                'student_id'       => $v1StuId,
                'lesson_id'        => $conceptLessonId,
                'checkpoint_id'    => $chkId,
                'attempt_number'   => 1,
                'question_id'      => $qId,
                'event_type'       => 'hint_viewed',
                'bypassed_attempt' => 0,
                'action_id'        => "v1_ev_{$qId}_{$runTag}",
                'created_at'       => current_time('mysql'),
            ]);
        }

        $afterAssistedBp = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $c2Assisted = $afterAssistedBp['phase_plans'][0]['milestone']['criteria'][1] ?? [];
        rbtOk(
            ($c2Assisted['status_key'] ?? '') === 'assisted_practice'
            && ($c2Assisted['icon_kind'] ?? '') === 'circle_empty'
            && empty($c2Assisted['is_verified_mastery']),
            'Checkpoint attempt solved with hints reports assisted_practice (empty circle) and does NOT establish independent mastery'
        );

        // Clean independent attempt #2 (3/4 correct, zero hints or solutions viewed) -> independent_verified!
        $detailedIndep = [
            ['question_id' => 9001, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9002, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9003, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9004, 'is_correct' => false, 'is_unattempted' => false],
        ];
        $wpdb->insert($p . 'cnm_checkpoint_attempts', [
            'attempt_uuid'       => wp_generate_uuid4(),
            'checkpoint_id'      => $chkId,
            'lesson_id'          => $conceptLessonId,
            'student_id'         => $v1StuId,
            'attempt_number'     => 2,
            'checkpoint_version' => 1,
            'status'             => 'completed',
            'total_questions'    => 4,
            'correct_count'      => 3,
            'incorrect_count'    => 1,
            'unattempted_count'  => 0,
            'score_percentage'   => 75.00,
            'score_obtained'     => 3.00,
            'detailed_results'   => wp_json_encode($detailedIndep),
            'action_id'          => 'v1_att2_' . $runTag,
            'submitted_at'       => current_time('mysql'),
            'created_at'         => current_time('mysql'),
            'updated_at'         => current_time('mysql'),
        ]);

        $afterIndepBp = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $c2Indep = $afterIndepBp['phase_plans'][0]['milestone']['criteria'][1] ?? [];
        rbtOk(
            ($c2Indep['status_key'] ?? '') === 'independent_verified'
            && ($c2Indep['icon_kind'] ?? '') === 'verified_check'
            && !empty($c2Indep['is_verified_mastery']),
            'Clean independent reassessment (3/4 without hints/solutions) transitions criterion to independent_verified'
        );

        // 6B.7 Shortened horizon heading & Concluded/expired Blueprint state
        $shortExam = (new DateTimeImmutable($chosenStart, new DateTimeZone('Asia/Kolkata')))->modify('+25 days')->format('Y-m-d');
        $shortBp = $bpService->buildBlueprint($v1StuId, ['start_date' => $chosenStart, 'exam_date' => $shortExam]);
        rbtOk(
            ($shortBp['goal_and_horizon']['heading'] ?? '') === 'Your next 25 days.'
            && ($shortBp['goal_and_horizon']['roadmap_mobile_label'] ?? '') === 'Full 25-day roadmap'
            && !empty($shortBp['goal_and_horizon']['is_shortened']),
            'Shortened exam horizon displays "Your next 25 days." and "Full 25-day roadmap" without suggesting 90 days remain'
        );

        $pastStart = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->modify('-120 days')->format('Y-m-d');
        $expiredBp = $bpService->buildBlueprint($v1StuId, ['start_date' => $pastStart, 'exam_date' => '']);
        rbtOk(
            ($expiredBp['plan_status']['state'] ?? '') === 'concluded'
            && !empty($expiredBp['goal_and_horizon']['is_concluded']),
            'Completed/expired Blueprint dates evaluate to honest concluded plan_status'
        );

        // 6B.8 Parent read-only privacy on v1 Blueprint state
        wp_set_current_user($linkedParentId);
        $parGetV1 = rbtRest('GET', '/blueprint/state', ['student_id' => $v1StuId]);
        rbtOk(
            $parGetV1['status'] === 200
            && empty($parGetV1['data']['blueprint']['mentor_guidance']['visible']),
            'Parent read-only GET /blueprint/state strips private mentor_guidance section (visible=false)'
        );
    } finally {
        $wpdb->delete($p . 'cnm_practice_events', ['student_id' => $v1StuId ?? 0]);
        $wpdb->delete($p . 'cnm_checkpoint_attempts', ['student_id' => $v1StuId ?? 0]);
        if (($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_lecture_progress'))) === ($p . 'cnm_lecture_progress')) {
            $wpdb->delete($p . 'cnm_lecture_progress', ['student_id' => $v1StuId ?? 0]);
        }
        foreach ($v1CheckpointIds as $cid) {
            $wpdb->delete($p . 'cnm_checkpoints', ['id' => $cid]);
        }
        foreach ($v1LessonIds as $lid) {
            delete_option("cnm_lesson_meta_{$lid}");
            $wpdb->delete($p . 'cnm_course_lessons', ['id' => $lid]);
        }
        foreach ($v1CourseIds as $crsId) {
            $wpdb->delete($p . 'cnm_courses', ['id' => $crsId]);
        }
        if (!empty($v1StuId)) {
            delete_transient('cnm_test_bp_fail_' . $v1StuId);
        }
    }

} finally {
    echo "\n--- 7. Guaranteed Fixture Cleanup & Post-Run Invariant Verification ---\n";
    wp_set_current_user(0);

    foreach ($createdSubTopicIds as $stid) {
        $wpdb->delete($p . 'cnm_academic_sub_topics', ['sub_topic_id' => $stid]);
    }
    foreach ($createdTopicIds as $tid) {
        $wpdb->delete($p . 'cnm_academic_topics', ['topic_id' => $tid]);
    }
    $wpdb->query("DELETE FROM {$p}cnm_academic_sub_topics WHERE is_test_fixture = 1");
    $wpdb->query("DELETE FROM {$p}cnm_academic_topics WHERE is_test_fixture = 1");

    foreach ($createdScoreIds as $scId) {
        $wpdb->delete($p . 'cnm_test_scores', ['score_id' => $scId]);
    }
    foreach ($createdFocusSessionIds as $fsId) {
        $wpdb->delete($p . 'cnm_focus_sessions', ['session_id' => $fsId]);
    }

    foreach ($createdUsers as $uid) {
        $wpdb->delete($p . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
        $wpdb->delete($p . 'cnm_parent_student_mappings', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_entitlements', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_universal_tool_states', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_universal_tool_history', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_rank_snapshot_actions', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_win_vault', ['student_id' => $uid]);
        wp_delete_user($uid);
    }
    $wpdb->query("DELETE FROM {$p}cnm_rank_snapshot_actions WHERE is_test_fixture = 1");
}

rbtVerifyProtectedInvariants('POST-CLEANUP');

$leftoverTopicFixtures = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_academic_topics WHERE is_test_fixture = 1");
$leftoverSubFixtures = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_academic_sub_topics WHERE is_test_fixture = 1");
rbtOk($leftoverTopicFixtures === 0 && $leftoverSubFixtures === 0, 'Zero disposable taxonomy fixtures remain in academic tables');

echo "\n=================================================================\n";
echo "SUMMARY: {$passed} passed, {$failed} failed\n";
echo "=================================================================\n";

exit($failed > 0 ? 1 : 0);
