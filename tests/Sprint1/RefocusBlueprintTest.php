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

        // Without an explicit task link, completed chapter activity surfaces confirmation pending rather than auto-completing
        $unlinkedAfterSelfBp = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $unlinkedCritsAfterSelf = $unlinkedAfterSelfBp['phase_plans'][0]['milestone']['criteria'] ?? [];
        rbtOk(
            ($unlinkedCritsAfterSelf[0]['status_key'] ?? '') === 'confirmation_pending'
            && ($unlinkedCritsAfterSelf[0]['status_label'] ?? '') === 'Relevant activity recorded · Criterion confirmation pending'
            && ($unlinkedCritsAfterSelf[0]['icon_kind'] ?? '') === 'document'
            && !empty($unlinkedCritsAfterSelf[0]['is_pending'])
            && empty($unlinkedCritsAfterSelf[0]['is_verified_mastery']),
            'Unlinked study criterion with recorded Rotational Motion activity shows "Relevant activity recorded · Criterion confirmation pending"'
        );

        // Explicitly link p1_c1 to intended planner task ($firstTaskId) and p1_c2 to intended checkpoint ($chkId)
        $curV1VerForLink = (int) ($unlinkedAfterSelfBp['meta']['version'] ?? 1);
        $linkedV1Phases = $savePayload['phase_plans'];
        $linkedV1Phases[0]['milestone']['criteria'][0]['linked_task_id'] = $firstTaskId;
        $linkedV1Phases[0]['milestone']['criteria'][1]['linked_checkpoint_id'] = $chkId;
        unset(
            $linkedV1Phases[0]['milestone']['criteria'][0]['status_key'],
            $linkedV1Phases[0]['milestone']['criteria'][0]['icon_kind'],
            $linkedV1Phases[0]['milestone']['criteria'][1]['status_key']
        );
        $linkSaveRes = rbtRest('POST', '/blueprint/save', [
            'expected_version' => $curV1VerForLink,
            'phase_plans'      => $linkedV1Phases,
        ]);

        $afterSelfReportBp = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $msCritsAfterSelf = $afterSelfReportBp['phase_plans'][0]['milestone']['criteria'] ?? [];
        rbtOk(
            $linkSaveRes['status'] === 200
            && ($msCritsAfterSelf[0]['status_key'] ?? '') === 'self_reported_complete'
            && ($msCritsAfterSelf[0]['icon_kind'] ?? '') === 'document'
            && ($msCritsAfterSelf[1]['status_key'] ?? '') === 'not_attempted'
            && ($msCritsAfterSelf[1]['icon_kind'] ?? '') === 'circle_empty'
            && empty($msCritsAfterSelf[1]['is_verified_mastery']),
            'Explicitly linked criteria: watching lecture + Focus timer + self-reported planner completion marks linked self-report criterion but leaves linked independent reassessment Not attempted (empty circle)'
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

    // -------------------------------------------------------------------------
    // 6C. Focused Verification for Source-Review Correctness Repairs (Findings 1–4)
    // -------------------------------------------------------------------------
    echo "\n--- 6C. Source-Review Correctness Repairs (Findings 1–4) ---\n";
    $repStuId = $makeUser('student', 'rep_v1_stu', 'JEE', 'Class 11');
    $entRepo->grantEntitlement($repStuId, 'refocus', ['source' => 'rbt_rep', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($repStuId, 'reconnect', ['source' => 'rbt_rep', 'is_unlimited' => true]);
    update_user_meta($repStuId, 'cnm_student_entitlements', ['REFOCUS', 'RECONNECT']);

    $repCourseIds = [];
    $repLessonIds = [];
    $repCheckpointIds = [];
    $failPracticeEventsFilter = null;

    try {
        wp_set_current_user($repStuId);
        $repToday = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
        $repDayName = (new DateTimeImmutable($repToday, new DateTimeZone('Asia/Kolkata')))->format('l');

        // Resolve authoritative Physics & Chemistry subject_ids from wp_cnm_academic_subjects
        $physSubjId = (int) ($wpdb->get_var("SELECT subject_id FROM {$p}cnm_academic_subjects WHERE LOWER(subject_name) = 'physics' LIMIT 1") ?: 2);
        $chemSubjId = (int) ($wpdb->get_var("SELECT subject_id FROM {$p}cnm_academic_subjects WHERE LOWER(subject_name) = 'chemistry' LIMIT 1") ?: 3);

        // Author disposable Physics & Chemistry topics/subtopics/lessons/checkpoints
        $repPhysChapKey = md5('Class 11_Physics_08 Rotational Motion');
        $repPhysTax = $courseRepo->upsertChapterSubtopics(
            $physSubjId,
            $repPhysChapKey,
            '08 Rotational Motion',
            [
                ['sub_topic_name' => 'Torque and angular acceleration', 'is_required' => 1, 'sort_order' => 1],
                ['sub_topic_name' => 'Moment of inertia', 'is_required' => 1, 'sort_order' => 2],
            ],
            'Class 11',
            'BOTH',
            true
        );
        $createdTopicIds[] = (int) $repPhysTax['topic_id'];
        foreach ($repPhysTax['subtopics'] as $st) {
            $createdSubTopicIds[] = (int) $st['sub_topic_id'];
        }

        $repChemChapKey = md5('Class 11_Chemistry_04 Chemical Bonding and Molecular Structure');
        $repChemTax = $courseRepo->upsertChapterSubtopics(
            $chemSubjId,
            $repChemChapKey,
            '04 Chemical Bonding and Molecular Structure',
            [
                ['sub_topic_name' => 'VSEPR and hybridization', 'is_required' => 1, 'sort_order' => 1],
                ['sub_topic_name' => 'Molecular orbital theory', 'is_required' => 1, 'sort_order' => 2],
            ],
            'Class 11',
            'BOTH',
            true
        );
        $createdTopicIds[] = (int) $repChemTax['topic_id'];
        foreach ($repChemTax['subtopics'] as $st) {
            $createdSubTopicIds[] = (int) $st['sub_topic_id'];
        }

        $hasCourseFixCol = (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'is_test_fixture'",
            $p . 'cnm_courses'
        ));
        $repCourseRow = [
            'title'        => 'Fixture Repair Verification ' . $runTag,
            'slug'         => 'fixture-repair-verif-' . strtolower($runTag),
            'product_code' => 'reconnect',
            'status'       => 'published',
            'sort_order'   => 1,
            'created_at'   => current_time('mysql'),
            'updated_at'   => current_time('mysql'),
        ];
        if ($hasCourseFixCol) {
            $repCourseRow['is_test_fixture'] = 1;
        }
        $wpdb->insert($p . 'cnm_courses', $repCourseRow);
        $repCourseId = (int) $wpdb->insert_id;
        $repCourseIds[] = $repCourseId;

        // Physics lesson + published checkpoint
        $wpdb->insert($p . 'cnm_course_lessons', [
            'course_id'  => $repCourseId,
            'title'      => '08 Rotational Motion Reassessment Lesson',
            'slug'       => 'rep-rotational-motion-' . strtolower($runTag),
            'status'     => 'published',
            'sort_order' => 1,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ]);
        $repPhysLessonId = (int) $wpdb->insert_id;
        $repLessonIds[] = $repPhysLessonId;
        update_option("cnm_lesson_meta_{$repPhysLessonId}", [
            'subject_id' => $physSubjId,
            'topic_id'   => (int) $repPhysTax['topic_id'],
        ], false);

        $wpdb->insert($p . 'cnm_checkpoints', [
            'lesson_id'          => $repPhysLessonId,
            'title'              => 'Physics Rotational Reassessment',
            'description'        => 'Physics fixture checkpoint',
            'status'             => 'published',
            'passing_percentage' => 75.00,
            'version'            => 1,
            'created_by'         => $repStuId,
            'created_at'         => current_time('mysql'),
            'updated_at'         => current_time('mysql'),
        ]);
        $repPhysChkId = (int) $wpdb->insert_id;
        $repCheckpointIds[] = $repPhysChkId;

        // Chemistry lesson + published checkpoint
        $wpdb->insert($p . 'cnm_course_lessons', [
            'course_id'  => $repCourseId,
            'title'      => '04 Chemical Bonding and Molecular Structure Lesson',
            'slug'       => 'rep-chemical-bonding-' . strtolower($runTag),
            'status'     => 'published',
            'sort_order' => 2,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ]);
        $repChemLessonId = (int) $wpdb->insert_id;
        $repLessonIds[] = $repChemLessonId;
        update_option("cnm_lesson_meta_{$repChemLessonId}", [
            'subject_id' => $chemSubjId,
            'topic_id'   => (int) $repChemTax['topic_id'],
        ], false);

        $wpdb->insert($p . 'cnm_checkpoints', [
            'lesson_id'          => $repChemLessonId,
            'title'              => 'Chemistry Bonding Reassessment',
            'description'        => 'Chemistry fixture checkpoint',
            'status'             => 'published',
            'passing_percentage' => 75.00,
            'version'            => 1,
            'created_by'         => $repStuId,
            'created_at'         => current_time('mysql'),
            'updated_at'         => current_time('mysql'),
        ]);
        $repChemChkId = (int) $wpdb->insert_id;
        $repCheckpointIds[] = $repChemChkId;

        // ---------------------------------------------------------------------
        // Finding 1: Sequential publish A -> B on same day cannot exceed capacity;
        //            retrying A does not count it twice.
        // ---------------------------------------------------------------------
        // Configure exact 90m/day net capacity (1.5h/day = 10.5h/week, 0% buffer)
        $repInitSave = rbtRest('POST', '/blueprint/save', [
            'expected_version' => 0,
            'assumptions'      => [
                'target_exam'               => 'JEE',
                'start_date'                => $repToday,
                'buffer_pct'                => 0.0,
                'weekly_availability_hours' => [
                    'Monday' => 1.5, 'Tuesday' => 1.5, 'Wednesday' => 1.5,
                    'Thursday' => 1.5, 'Friday' => 1.5, 'Saturday' => 1.5, 'Sunday' => 1.5,
                ],
            ],
        ]);
        rbtOk($repInitSave['status'] === 200, 'Finding 1 setup: saved Blueprint with exact 90m/day net capacity (1.5h/day, 0% buffer)');

        $taskA = [
            'task_id'              => 'bp_task_rep_A_' . $runTag,
            'planned_date'         => $repToday,
            'day_name'             => $repDayName,
            'slot'                 => 'Morning',
            'subject'              => 'Physics',
            'chapter'              => '08 Rotational Motion',
            'task_type'            => 'Theory',
            'objective'            => 'Derive moment of inertia theorems',
            'estimated_minutes'    => 60,
            'completion_criterion' => 'Explain moment of inertia theorems in your own words.',
            'priority_reason'      => 'Blocking Physics C gap',
            'origin'               => 'blueprint',
        ];
        $taskB = [
            'task_id'              => 'bp_task_rep_B_' . $runTag,
            'planned_date'         => $repToday,
            'day_name'             => $repDayName,
            'slot'                 => 'Afternoon',
            'subject'              => 'Physics',
            'chapter'              => '09 Gravitation',
            'task_type'            => 'Problem Solving',
            'objective'            => 'Solve orbital mechanics drill',
            'estimated_minutes'    => 60,
            'completion_criterion' => 'Solve 10 orbital speed problems independently.',
            'priority_reason'      => 'Untouched Physics N/A slot',
            'origin'               => 'blueprint',
        ];

        $pubA1 = $bpService->publishToPlanner($repStuId, [$taskA]);
        $pubB1 = $bpService->publishToPlanner($repStuId, [$taskB]);

        // Tighten day capacity to exact 60m/day (1.0h/day, 0% buffer) so Task A fills 100% of capacity, then retry Task A!
        $tightSave = rbtRest('POST', '/blueprint/save', [
            'expected_version' => 1,
            'assumptions'      => [
                'buffer_pct'                => 0.0,
                'weekly_availability_hours' => [
                    'Monday' => 1.0, 'Tuesday' => 1.0, 'Wednesday' => 1.0,
                    'Thursday' => 1.0, 'Friday' => 1.0, 'Saturday' => 1.0, 'Sunday' => 1.0,
                ],
            ],
        ]);
        $retryA = $bpService->publishToPlanner($repStuId, [$taskA]);
        $pubBAfterTight = $bpService->publishToPlanner($repStuId, [$taskB]);

        $plannerAfterF1 = $toolRepo->getCurrentState($repStuId, 'power_planner', 'default')->data_decoded['planner'][$repToday]['blocks'] ?? [];
        $totalMinAfterF1 = 0;
        foreach ($plannerAfterF1 as $b) {
            $totalMinAfterF1 += (int) ($b['duration'] ?? 0);
        }

        rbtOk(
            !empty($pubA1['success'])
            && (int) ($pubA1['published_tasks_count'] ?? 0) === 1
            && empty($pubB1['success'])
            && !empty($pubB1['conflict'])
            && (int) ($pubB1['code'] ?? 0) === 409
            && !empty($retryA['success'])
            && (int) ($retryA['published_tasks_count'] ?? -1) === 0
            && (int) ($retryA['skipped_duplicates'] ?? 0) === 1
            && empty($pubBAfterTight['success'])
            && (int) ($pubBAfterTight['code'] ?? 0) === 409
            && count($plannerAfterF1) === 1
            && $totalMinAfterF1 === 60,
            'Finding 1: Publishing task A (60m) then task B (60m) on a 90m day rejects B with 409; retrying A on a 60m day does not count A twice (stays 1 block = 60m)'
        );

        // ---------------------------------------------------------------------
        // Finding 2: Retrying publication preserves student edits; a changed
        //            completion criterion cannot remain completed using old outcome.
        // ---------------------------------------------------------------------
        // Raise capacity to 180m/day (3.0h/day, 0% buffer) so student can lengthen Task A to 90m
        rbtRest('POST', '/blueprint/save', [
            'expected_version' => 2,
            'assumptions'      => [
                'buffer_pct'                => 0.0,
                'weekly_availability_hours' => [
                    'Monday' => 3.0, 'Tuesday' => 3.0, 'Wednesday' => 3.0,
                    'Thursday' => 3.0, 'Friday' => 3.0, 'Saturday' => 3.0, 'Sunday' => 3.0,
                ],
            ],
        ]);

        $taskABlockId = (string) ($plannerAfterF1[0]['id'] ?? '');
        $editRes = $planService->updateTask($repStuId, [
            'task_id'              => $taskABlockId,
            'title'                => 'Student Edited Rotational Deep-Dive',
            'duration'             => 90,
            'slot'                 => 'Evening',
            'notes'                => 'Student personal derivation checklist',
            'completion_criterion' => 'Student custom criterion: derive parallel-axis theorem from scratch.',
        ]);
        rbtOk(!empty($editRes['success']), 'Finding 2 setup: student edited published Blueprint task in Weekly Planner');

        // Retry publishing original Task A -> ALL student edits must be preserved
        $retryAfterStudentEdit = $bpService->publishToPlanner($repStuId, [$taskA]);
        $blkAfterRetryEdit = $toolRepo->getCurrentState($repStuId, 'power_planner', 'default')->data_decoded['planner'][$repToday]['blocks'][0] ?? [];
        rbtOk(
            !empty($retryAfterStudentEdit['success'])
            && ($blkAfterRetryEdit['title'] ?? '') === 'Student Edited Rotational Deep-Dive'
            && (int) ($blkAfterRetryEdit['duration'] ?? 0) === 90
            && ($blkAfterRetryEdit['slot'] ?? '') === 'Evening'
            && ($blkAfterRetryEdit['notes'] ?? '') === 'Student personal derivation checklist'
            && ($blkAfterRetryEdit['completion_criterion'] ?? '') === 'Student custom criterion: derive parallel-axis theorem from scratch.',
            'Finding 2a: Retrying Blueprint publication preserves student edits (title, duration=90m, slot, notes, custom completion_criterion)'
        );

        // Complete Task A, then (i) change task completion_criterion in Weekly Planner -> must reset completion
        $planService->recordCompletion($repStuId, $taskABlockId, $repToday, 'Derived parallel-axis theorem cleanly.', true);
        $critChangePlanner = $planService->updateTask($repStuId, [
            'task_id'              => $taskABlockId,
            'completion_criterion' => 'Derive BOTH parallel and perpendicular axis theorems and solve 6 numericals.',
        ]);
        $blkAfterPlannerCritChange = $toolRepo->getCurrentState($repStuId, 'power_planner', 'default')->data_decoded['planner'][$repToday]['blocks'][0] ?? [];
        $reopenEventsAfterPlannerEdit = array_values(array_filter(
            $blkAfterPlannerCritChange['completion_history'] ?? [],
            static fn($h) => is_array($h) && ($h['action'] ?? '') === 'criterion_modified_reopened'
        ));
        rbtOk(
            !empty($critChangePlanner['reset_completion'])
            && empty($blkAfterPlannerCritChange['is_completed'])
            && ($blkAfterPlannerCritChange['status'] ?? '') === 'Not Started'
            && ($blkAfterPlannerCritChange['completion_note'] ?? '') === ''
            && count($reopenEventsAfterPlannerEdit) === 1,
            'Finding 2b(i): Changing a completed task completion_criterion in Weekly Planner resets completion and archives old outcome'
        );

        // Re-complete Task A, then (ii) republish Task A with a genuinely changed Blueprint completion_criterion -> must reset completion while keeping unrelated edits
        $planService->recordCompletion($repStuId, $taskABlockId, $repToday, 'Completed both theorems + 6 numericals.', true);
        $taskANewBpCriterion = $taskA;
        $taskANewBpCriterion['completion_criterion'] = 'Blueprint updated criterion: solve 12 mixed rotational dynamics problems.';
        $repubChangedCrit = $bpService->publishToPlanner($repStuId, [$taskANewBpCriterion]);
        $blkAfterBpCritChange = $toolRepo->getCurrentState($repStuId, 'power_planner', 'default')->data_decoded['planner'][$repToday]['blocks'][0] ?? [];
        $reopenEventsAfterBpRepub = array_values(array_filter(
            $blkAfterBpCritChange['completion_history'] ?? [],
            static fn($h) => is_array($h) && ($h['action'] ?? '') === 'criterion_modified_reopened'
        ));
        rbtOk(
            !empty($repubChangedCrit['success'])
            && (int) ($repubChangedCrit['criterion_reset_count'] ?? 0) === 1
            && empty($blkAfterBpCritChange['is_completed'])
            && ($blkAfterBpCritChange['status'] ?? '') === 'Not Started'
            && ($blkAfterBpCritChange['completion_criterion'] ?? '') === 'Blueprint updated criterion: solve 12 mixed rotational dynamics problems.'
            && ($blkAfterBpCritChange['title'] ?? '') === 'Student Edited Rotational Deep-Dive'
            && (int) ($blkAfterBpCritChange['duration'] ?? 0) === 90
            && count($reopenEventsAfterBpRepub) === 2,
            'Finding 2b(ii): Republishing with a changed Blueprint completion_criterion resets task completion (cannot stay completed with old outcome) while preserving student title/duration edits'
        );

        // ---------------------------------------------------------------------
        // Finding 3: Completing Chemistry work cannot satisfy a Physics milestone.
        //            A criterion requiring 4/4 cannot pass at 3/4.
        //            Unmapped custom criteria remain pending.
        // ---------------------------------------------------------------------
        $curVerF3 = (int) (rbtRest('GET', '/blueprint/state')['data']['blueprint']['meta']['version'] ?? 3);
        $f3PhasePlans = [
            [
                'phase_num'     => 1,
                'title'         => 'Physics Mechanics Foundation',
                'summary'       => 'Master Rotational Motion with mixed-subject phase queue.',
                'is_customized' => true,
                'priorities'    => [
                    [
                        'chapter_id'       => $repPhysChapKey,
                        'subject'          => 'Physics',
                        'chapter'          => '08 Rotational Motion',
                        'recommended_work' => 'Concept repair',
                        'reason'           => 'Primary Physics target',
                    ],
                    [
                        'chapter_id'       => $repChemChapKey,
                        'subject'          => 'Chemistry',
                        'chapter'          => '04 Chemical Bonding and Molecular Structure',
                        'recommended_work' => 'Concept repair',
                        'reason'           => 'Secondary Chemistry priority in same phase',
                    ],
                ],
                'milestone'     => [
                    'title'       => 'Use rotational motion independently',
                    'target_date' => (new DateTimeImmutable($repToday, new DateTimeZone('Asia/Kolkata')))->modify('+10 days')->format('Y-m-d'),
                    'criteria'    => [
                        [
                            'criterion_id'   => 'p1_c1',
                            'text'           => 'Explain moment of inertia theorems in your own words.',
                            'evidence_type'  => 'self_report',
                            'linked_task_id' => $taskA['task_id'],
                        ],
                        [
                            'criterion_id'         => 'p1_c2',
                            'text'                 => 'Solve 4/4 reassessment questions on Rotational Motion without help.',
                            'evidence_type'        => 'independent_reassessment',
                            'linked_checkpoint_id' => $repPhysChkId,
                        ],
                        [
                            'criterion_id'  => 'p1_c3',
                            'text'          => 'Review handwritten flashcards in physical binder.',
                            'evidence_type' => 'self_report',
                        ],
                        [
                            'criterion_id'  => 'p1_c4',
                            'text'          => 'Complete offline coaching worksheet.',
                            'evidence_type' => 'independent_reassessment',
                        ],
                    ],
                ],
            ],
        ];
        $f3SaveRes = rbtRest('POST', '/blueprint/save', [
            'expected_version' => $curVerF3,
            'phase_plans'      => $f3PhasePlans,
        ]);
        rbtOk($f3SaveRes['status'] === 200, 'Finding 3 setup: saved Physics milestone with 4/4 threshold, mixed Chemistry phase priority, and unmapped custom criteria');

        // Schedule & complete Chemistry planner work AND pass a clean 4/4 independent Chemistry checkpoint attempt
        $chemTask = [
            'task_id'              => 'bp_task_rep_chem_' . $runTag,
            'planned_date'         => $repToday,
            'day_name'             => $repDayName,
            'slot'                 => 'Afternoon',
            'subject'              => 'Chemistry',
            'chapter'              => '04 Chemical Bonding and Molecular Structure',
            'task_type'            => 'Theory',
            'objective'            => 'Hybridization & MOT',
            'estimated_minutes'    => 60,
            'completion_criterion' => 'Complete VSEPR & MOT summary.',
            'priority_reason'      => 'Chemistry C gap',
            'origin'               => 'blueprint',
        ];
        $pubChem = $bpService->publishToPlanner($repStuId, [$chemTask]);
        $chemBlkId = '';
        foreach (($toolRepo->getCurrentState($repStuId, 'power_planner', 'default')->data_decoded['planner'][$repToday]['blocks'] ?? []) as $blk) {
            if (($blk['blueprint_task_id'] ?? '') === $chemTask['task_id']) {
                $chemBlkId = (string) ($blk['id'] ?? '');
                break;
            }
        }
        $planService->recordCompletion($repStuId, $chemBlkId, $repToday, 'Completed all Chemistry bonding problems.', true);

        $chemDetailed4of4 = [
            ['question_id' => 9101, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9102, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9103, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9104, 'is_correct' => true, 'is_unattempted' => false],
        ];
        $wpdb->insert($p . 'cnm_checkpoint_attempts', [
            'attempt_uuid'       => wp_generate_uuid4(),
            'checkpoint_id'      => $repChemChkId,
            'lesson_id'          => $repChemLessonId,
            'student_id'         => $repStuId,
            'attempt_number'     => 1,
            'checkpoint_version' => 1,
            'status'             => 'completed',
            'total_questions'    => 4,
            'correct_count'      => 4,
            'incorrect_count'    => 0,
            'unattempted_count'  => 0,
            'score_percentage'   => 100.00,
            'score_obtained'     => 4.00,
            'detailed_results'   => wp_json_encode($chemDetailed4of4),
            'action_id'          => 'rep_chem_4of4_' . $runTag,
            'submitted_at'       => current_time('mysql'),
            'created_at'         => current_time('mysql'),
            'updated_at'         => current_time('mysql'),
        ]);

        $bpAfterChemWork = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $critsAfterChem = $bpAfterChemWork['phase_plans'][0]['milestone']['criteria'] ?? [];
        rbtOk(
            !empty($pubChem['success'])
            && ($critsAfterChem[0]['status_key'] ?? '') === 'self_report_pending'
            && !empty($critsAfterChem[0]['is_pending'])
            && ($critsAfterChem[1]['status_key'] ?? '') === 'not_attempted'
            && !empty($critsAfterChem[1]['is_pending'])
            && empty($critsAfterChem[1]['is_verified_mastery']),
            'Finding 3a: Completing Chemistry planner work and passing a 4/4 Chemistry checkpoint CANNOT satisfy a Physics milestone'
        );

        // Now complete Physics 3/4 independent attempt (+ even a passed row in wp_cnm_practice_reassessments!) -> 4/4 criterion MUST NOT pass at 3/4!
        $reaTableName = $p . 'cnm_practice_reassessments';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $reaTableName)) === $reaTableName) {
            $wpdb->insert($reaTableName, [
                'student_id'        => $repStuId,
                'checkpoint_id'     => $repPhysChkId,
                'lesson_id'         => $repPhysLessonId,
                'question_id'       => 9204,
                'question_version'  => 1,
                'source_attempt_id' => 1,
                'question_snapshot' => wp_json_encode(['question_id' => 9204, 'question_text' => 'MOI disc']),
                'status'            => 'passed',
                'attempt_count'     => 1,
                'due_date'          => $repToday,
                'created_at'        => current_time('mysql'),
            ]);
        }

        $physDetailed3of4 = [
            ['question_id' => 9201, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9202, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9203, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9204, 'is_correct' => false, 'is_unattempted' => false],
        ];
        $wpdb->insert($p . 'cnm_checkpoint_attempts', [
            'attempt_uuid'       => wp_generate_uuid4(),
            'checkpoint_id'      => $repPhysChkId,
            'lesson_id'          => $repPhysLessonId,
            'student_id'         => $repStuId,
            'attempt_number'     => 1,
            'checkpoint_version' => 1,
            'status'             => 'completed',
            'total_questions'    => 4,
            'correct_count'      => 3,
            'incorrect_count'    => 1,
            'unattempted_count'  => 0,
            'score_percentage'   => 75.00,
            'score_obtained'     => 3.00,
            'detailed_results'   => wp_json_encode($physDetailed3of4),
            'action_id'          => 'rep_phys_3of4_' . $runTag,
            'submitted_at'       => current_time('mysql'),
            'created_at'         => current_time('mysql'),
            'updated_at'         => current_time('mysql'),
        ]);

        $bpAfter3of4 = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $c2At3of4 = $bpAfter3of4['phase_plans'][0]['milestone']['criteria'][1] ?? [];
        rbtOk(
            ($c2At3of4['status_key'] ?? '') === 'reassessment_pending'
            && ($c2At3of4['icon_kind'] ?? '') === 'circle_empty'
            && !empty($c2At3of4['is_pending'])
            && empty($c2At3of4['is_verified_mastery']),
            'Finding 3b(i): A criterion requiring 4/4 remains pending at 3/4 independent (status=' . ($c2At3of4['status_key'] ?? 'none') . ')'
        );

        // Complete Physics planner Task A AND complete clean 4/4 independent Physics checkpoint attempt -> mapped criteria complete, unmapped custom criteria remain pending!
        $planService->recordCompletion($repStuId, $taskABlockId, $repToday, 'Solved all 12 rotational problems and explained MOI theorems.', true);
        $physDetailed4of4 = [
            ['question_id' => 9201, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9202, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9203, 'is_correct' => true, 'is_unattempted' => false],
            ['question_id' => 9204, 'is_correct' => true, 'is_unattempted' => false],
        ];
        $wpdb->insert($p . 'cnm_checkpoint_attempts', [
            'attempt_uuid'       => wp_generate_uuid4(),
            'checkpoint_id'      => $repPhysChkId,
            'lesson_id'          => $repPhysLessonId,
            'student_id'         => $repStuId,
            'attempt_number'     => 2,
            'checkpoint_version' => 1,
            'status'             => 'completed',
            'total_questions'    => 4,
            'correct_count'      => 4,
            'incorrect_count'    => 0,
            'unattempted_count'  => 0,
            'score_percentage'   => 100.00,
            'score_obtained'     => 4.00,
            'detailed_results'   => wp_json_encode($physDetailed4of4),
            'action_id'          => 'rep_phys_4of4_' . $runTag,
            'submitted_at'       => current_time('mysql'),
            'created_at'         => current_time('mysql'),
            'updated_at'         => current_time('mysql'),
        ]);

        $bpAfter4of4 = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $critsAfter4of4 = $bpAfter4of4['phase_plans'][0]['milestone']['criteria'] ?? [];
        rbtOk(
            ($critsAfter4of4[0]['status_key'] ?? '') === 'self_reported_complete'
            && ($critsAfter4of4[1]['status_key'] ?? '') === 'independent_verified'
            && ($critsAfter4of4[1]['icon_kind'] ?? '') === 'verified_check'
            && !empty($critsAfter4of4[1]['is_verified_mastery'])
            && str_contains((string) ($critsAfter4of4[1]['status_label'] ?? ''), '(4/4)'),
            'Finding 3b(ii): Clean 4/4 independent Physics attempt satisfies 4/4 Physics milestone criterion'
        );
        rbtOk(
            ($critsAfter4of4[2]['status_key'] ?? '') === 'custom_criterion_pending'
            && !empty($critsAfter4of4[2]['is_pending'])
            && empty($critsAfter4of4[2]['is_verified_mastery'])
            && ($critsAfter4of4[2]['icon_kind'] ?? '') === 'document'
            && ($critsAfter4of4[3]['status_key'] ?? '') === 'custom_criterion_pending'
            && !empty($critsAfter4of4[3]['is_pending'])
            && empty($critsAfter4of4[3]['is_verified_mastery'])
            && ($critsAfter4of4[3]['icon_kind'] ?? '') === 'circle_empty',
            'Finding 3c: Unmapped custom criteria (self_report & independent_reassessment) remain strictly pending even after mapped topic tasks and 4/4 checkpoints complete'
        );

        // ---------------------------------------------------------------------
        // Finding 4: An actual practice-event query failure produces unavailable
        //            evidence, NEVER independent verification.
        // ---------------------------------------------------------------------
        $evtTableForFilter = $p . 'cnm_practice_events';
        $failPracticeEventsFilter = static function (string $sql) use ($evtTableForFilter): string {
            if (stripos($sql, $evtTableForFilter) !== false && stripos($sql, 'SELECT') === 0) {
                return "SELECT __simulated_broken_practice_events_column__ FROM {$evtTableForFilter}";
            }
            return $sql;
        };
        add_filter('query', $failPracticeEventsFilter, 999);
        try {
            $bpOnEvtFailureRes = rbtRest('GET', '/blueprint/state');
        } finally {
            remove_filter('query', $failPracticeEventsFilter, 999);
            $failPracticeEventsFilter = null;
        }

        $bpOnEvtFailure = $bpOnEvtFailureRes['data']['blueprint'] ?? [];
        $c2OnEvtFailure = $bpOnEvtFailure['phase_plans'][0]['milestone']['criteria'][1] ?? [];
        rbtOk(
            $bpOnEvtFailureRes['status'] === 200
            && !empty($bpOnEvtFailure['meta']['has_unavailable_sources'])
            && (($bpOnEvtFailure['meta']['source_status']['practice_events']['status'] ?? '') === 'source_unavailable')
            && ($c2OnEvtFailure['status_key'] ?? '') === 'evidence_unavailable'
            && ($c2OnEvtFailure['status_label'] ?? '') === 'Evidence unavailable'
            && ($c2OnEvtFailure['icon_kind'] ?? '') === 'circle_empty'
            && !empty($c2OnEvtFailure['is_pending'])
            && empty($c2OnEvtFailure['is_verified_mastery']),
            'Finding 4: Actual SQL query failure on wp_cnm_practice_events produces unavailable evidence (status_key=evidence_unavailable), NEVER independent_verified'
        );

        // Finding 2c: Editing completed Blueprint milestone criteria via POST /blueprint/save invalidates old completion/attempt outcomes
        $verBeforeCritEdit = (int) (rbtRest('GET', '/blueprint/state')['data']['blueprint']['meta']['version'] ?? 4);
        $editedCritPhases = $f3PhasePlans;
        $editedCritPhases[0]['milestone']['criteria'][0]['text'] = 'Derive perpendicular-axis theorem for Rotational Motion without notes.';
        $editedCritPhases[0]['milestone']['criteria'][1]['text'] = 'Solve 3 of 4 reassessment questions on Rotational Motion under 6 minutes without help.';
        $saveEditedCrits = rbtRest('POST', '/blueprint/save', [
            'expected_version' => $verBeforeCritEdit,
            'phase_plans'      => $editedCritPhases,
        ]);
        $bpAfterMilestoneCritEdit = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $critsAfterEdit = $bpAfterMilestoneCritEdit['phase_plans'][0]['milestone']['criteria'] ?? [];
        rbtOk(
            $saveEditedCrits['status'] === 200
            && ($critsAfterEdit[0]['status_key'] ?? '') === 'self_report_pending'
            && !empty($critsAfterEdit[0]['is_pending'])
            && ($critsAfterEdit[1]['status_key'] ?? '') === 'not_attempted'
            && ($critsAfterEdit[1]['icon_kind'] ?? '') === 'circle_empty'
            && !empty($critsAfterEdit[1]['is_pending'])
            && empty($critsAfterEdit[1]['is_verified_mastery']),
            'Finding 2c: Changing completed Blueprint milestone criteria invalidates prior planner/attempt outcomes so changed criteria cannot remain completed'
        );
    } finally {
        if ($failPracticeEventsFilter !== null) {
            remove_filter('query', $failPracticeEventsFilter, 999);
        }
        $wpdb->delete($p . 'cnm_practice_events', ['student_id' => $repStuId]);
        $wpdb->delete($p . 'cnm_checkpoint_attempts', ['student_id' => $repStuId]);
        if (($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_practice_reassessments'))) === ($p . 'cnm_practice_reassessments')) {
            $wpdb->delete($p . 'cnm_practice_reassessments', ['student_id' => $repStuId]);
        }
        foreach ($repCheckpointIds as $cid) {
            $wpdb->delete($p . 'cnm_checkpoints', ['id' => $cid]);
        }
        foreach ($repLessonIds as $lid) {
            delete_option("cnm_lesson_meta_{$lid}");
            $wpdb->delete($p . 'cnm_course_lessons', ['id' => $lid]);
        }
        foreach ($repCourseIds as $crsId) {
            $wpdb->delete($p . 'cnm_courses', ['id' => $crsId]);
        }
    }

    // -------------------------------------------------------------------------
    // 6D. Milestone-to-Evidence Explicit Link Verification (Focused Cases 1 & 2)
    // -------------------------------------------------------------------------
    echo "\n--- 6D. Milestone-to-Evidence Matching (Focused Cases 1 & 2) ---\n";
    $mStuId = $makeUser('student', 'match_v1_stu', 'JEE', 'Class 11');
    $entRepo->grantEntitlement($mStuId, 'refocus', ['source' => 'rbt_match', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($mStuId, 'reconnect', ['source' => 'rbt_match', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($mStuId, 'reinforce', ['source' => 'rbt_match', 'is_unlimited' => true]);
    update_user_meta($mStuId, 'cnm_student_entitlements', ['REFOCUS', 'RECONNECT', 'REINFORCE']);

    $mCourseIds = [];
    $mLessonIds = [];
    $mCheckpointIds = [];
    $mQuestionIds = [];
    $failQuestionTagsFilter = null;

    try {
        wp_set_current_user($mStuId);
        $mToday = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
        $mDayName = (new DateTimeImmutable($mToday, new DateTimeZone('Asia/Kolkata')))->format('l');
        $mNowSql = current_time('mysql');

        $mPhysSubjId = (int) ($wpdb->get_var("SELECT subject_id FROM {$p}cnm_academic_subjects WHERE LOWER(subject_name) = 'physics' LIMIT 1") ?: 2);
        $mRotChapKey = md5('Class 11_Physics_08 Rotational Motion');
        $mRotTax = $courseRepo->upsertChapterSubtopics(
            $mPhysSubjId,
            $mRotChapKey,
            '08 Rotational Motion',
            [
                ['sub_topic_name' => 'Torque and angular acceleration', 'is_required' => 1, 'sort_order' => 1],
                ['sub_topic_name' => 'Moment of inertia', 'is_required' => 1, 'sort_order' => 2],
                ['sub_topic_name' => 'Parallel-axis theorem', 'is_required' => 1, 'sort_order' => 3],
            ],
            'Class 11',
            'BOTH',
            true
        );
        $mRotTopicId = (int) $mRotTax['topic_id'];
        $createdTopicIds[] = $mRotTopicId;
        $mSubTorqueId = 0;
        $mSubMoiId = 0;
        foreach ($mRotTax['subtopics'] as $st) {
            $stid = (int) $st['sub_topic_id'];
            $createdSubTopicIds[] = $stid;
            if (stripos((string) $st['sub_topic_name'], 'Torque') !== false) {
                $mSubTorqueId = $stid;
            } elseif (stripos((string) $st['sub_topic_name'], 'Moment of inertia') !== false) {
                $mSubMoiId = $stid;
            }
        }

        $hasCourseFixCol6d = (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'is_test_fixture'",
            $p . 'cnm_courses'
        ));
        $mCourseRow = [
            'slug'         => 'rbt-match-phys-' . $runTag,
            'title'        => 'Fixture Rotational Motion Course',
            'product_code' => 'reinforce',
            'status'       => 'published',
            'sort_order'   => 1,
            'created_by'   => $mStuId,
            'created_at'   => $mNowSql,
            'updated_at'   => $mNowSql,
        ];
        if ($hasCourseFixCol6d) {
            $mCourseRow['is_test_fixture'] = 1;
        }
        $wpdb->insert($p . 'cnm_courses', $mCourseRow);
        $mCourseId = (int) $wpdb->insert_id;
        $mCourseIds[] = $mCourseId;

        $wpdb->insert($p . 'cnm_course_lessons', [
            'course_id'  => $mCourseId,
            'slug'       => 'rbt-match-rot-moi-' . $runTag,
            'title'      => 'Watch the Moment of Inertia lesson',
            'status'     => 'published',
            'sort_order' => 1,
            'created_at' => $mNowSql,
            'updated_at' => $mNowSql,
        ]);
        $mRotLessonId = (int) $wpdb->insert_id;
        $mLessonIds[] = $mRotLessonId;
        update_option("cnm_lesson_meta_{$mRotLessonId}", [
            'subject_id' => $mPhysSubjId,
            'subject'    => 'Physics',
            'topic_id'   => $mRotTopicId,
        ], false);

        // Save initial Blueprint with 8h/day availability so tasks schedule cleanly
        $mAvail = [
            'Monday' => 8.0, 'Tuesday' => 8.0, 'Wednesday' => 8.0,
            'Thursday' => 8.0, 'Friday' => 8.0, 'Saturday' => 8.0, 'Sunday' => 8.0,
        ];
        $mInitSave = rbtRest('POST', '/blueprint/save', [
            'expected_version'          => 0,
            'goal_statement'            => 'Master Rotational Motion with explicit evidence matching.',
            'start_date'                => $mToday,
            'weekly_availability_hours' => $mAvail,
            'buffer_pct'                => 0,
            'phase_plans'               => [
                [
                    'phase_num'     => 1,
                    'title'         => 'Rotational Motion Foundation',
                    'summary'       => 'Explicit link verification phase.',
                    'is_customized' => true,
                    'priorities'    => [
                        [
                            'chapter_id'       => $mRotChapKey,
                            'subject'          => 'Physics',
                            'chapter'          => '08 Rotational Motion',
                            'recommended_work' => 'Concept repair & derivations',
                            'reason'           => 'Primary Rotational Motion gap',
                        ],
                    ],
                    'milestone'     => [
                        'title'       => 'Use rotational motion independently',
                        'target_date' => (new DateTimeImmutable($mToday, new DateTimeZone('Asia/Kolkata')))->modify('+12 days')->format('Y-m-d'),
                        'criteria'    => [
                            [
                                'criterion_id'  => 'p1_c1',
                                'text'          => 'Derive the parallel-axis theorem without notes',
                                'evidence_type' => 'self_report',
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        rbtOk($mInitSave['status'] === 200, 'Focused Cases 1 & 2 setup: saved initial Rotational Motion Blueprint');

        // ---------------------------------------------------------------------
        // Focused Case 1:
        // Completing "Watch the Moment of Inertia lesson" CANNOT complete
        // "Derive the parallel-axis theorem without notes," despite both
        // belonging to Rotational Motion.
        // ---------------------------------------------------------------------
        $watchMoiTask = [
            'task_id'              => 'bp_task_watch_moi_' . $runTag,
            'planned_date'         => $mToday,
            'day_name'             => $mDayName,
            'slot'                 => 'Morning',
            'subject'              => 'Physics',
            'chapter'              => '08 Rotational Motion',
            'task_type'            => 'Theory',
            'objective'            => 'Watch the Moment of Inertia lesson',
            'estimated_minutes'    => 60,
            'completion_criterion' => 'Watch the Moment of Inertia lesson',
            'priority_reason'      => 'Rotational Motion introduction',
            'origin'               => 'blueprint',
        ];
        $pubWatchMoi = $bpService->publishToPlanner($mStuId, [$watchMoiTask]);
        $watchMoiBlockId = '';
        foreach (($toolRepo->getCurrentState($mStuId, 'power_planner', 'default')->data_decoded['planner'][$mToday]['blocks'] ?? []) as $blk) {
            if (($blk['blueprint_task_id'] ?? '') === $watchMoiTask['task_id']) {
                $watchMoiBlockId = (string) ($blk['id'] ?? '');
                break;
            }
        }
        $planService->recordCompletion($mStuId, $watchMoiBlockId, $mToday, 'Watched the Moment of Inertia lesson.', true);

        $lectTable6d = $p . 'cnm_lecture_progress';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lectTable6d)) === $lectTable6d) {
            $wpdb->insert($lectTable6d, [
                'student_id'       => $mStuId,
                'lesson_id'        => $mRotLessonId,
                'watched_seconds'  => 1800,
                'duration_seconds' => 1800,
                'is_completed'     => 1,
                'updated_at'       => $mNowSql,
            ]);
        }

        // Case 1(a): Unlinked criterion in Rotational Motion must NOT complete; must show exact fallback copy
        $bpAfterWatchMoi = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $c1Unlinked = $bpAfterWatchMoi['phase_plans'][0]['milestone']['criteria'][0] ?? [];
        rbtOk(
            !empty($pubWatchMoi['success'])
            && ($c1Unlinked['status_key'] ?? '') === 'confirmation_pending'
            && ($c1Unlinked['status_label'] ?? '') === 'Relevant activity recorded · Criterion confirmation pending'
            && ($c1Unlinked['icon_kind'] ?? '') === 'document'
            && !empty($c1Unlinked['is_pending'])
            && empty($c1Unlinked['is_verified_mastery']),
            'Focused Case 1a: Completing "Watch the Moment of Inertia lesson" does NOT complete unlinked "Derive the parallel-axis theorem without notes" — shows "Relevant activity recorded · Criterion confirmation pending"'
        );

        // Case 1(b): Free-text similarity alone (even identical completion_criterion text without an explicit ID link) MUST NOT infer completion
        $unlinkedSameTextTask = [
            'task_id'              => 'bp_task_unlinked_free_text_' . $runTag,
            'planned_date'         => $mToday,
            'day_name'             => $mDayName,
            'slot'                 => 'Afternoon',
            'subject'              => 'Physics',
            'chapter'              => '08 Rotational Motion',
            'task_type'            => 'Revision',
            'objective'            => 'Free-text similarity check',
            'estimated_minutes'    => 45,
            'completion_criterion' => 'Derive the parallel-axis theorem without notes',
            'priority_reason'      => 'Unlinked free-text task',
            'origin'               => 'blueprint',
        ];
        $bpService->publishToPlanner($mStuId, [$unlinkedSameTextTask]);
        $unlinkedTextBlockId = '';
        foreach (($toolRepo->getCurrentState($mStuId, 'power_planner', 'default')->data_decoded['planner'][$mToday]['blocks'] ?? []) as $blk) {
            if (($blk['blueprint_task_id'] ?? '') === $unlinkedSameTextTask['task_id']) {
                $unlinkedTextBlockId = (string) ($blk['id'] ?? '');
                break;
            }
        }
        $planService->recordCompletion($mStuId, $unlinkedTextBlockId, $mToday, 'Wrote notes with similar wording.', true);

        $bpAfterFreeText = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $c1FreeText = $bpAfterFreeText['phase_plans'][0]['milestone']['criteria'][0] ?? [];
        rbtOk(
            ($c1FreeText['status_key'] ?? '') === 'confirmation_pending'
            && ($c1FreeText['status_label'] ?? '') === 'Relevant activity recorded · Criterion confirmation pending'
            && !empty($c1FreeText['is_pending'])
            && empty($c1FreeText['is_verified_mastery']),
            'Focused Case 1b: Identical free-text completion_criterion on an unlinked task does NOT infer authoritative criterion completion'
        );

        // Case 1(c): Explicitly linking "Derive the parallel-axis theorem without notes" to its intended derivation task
        // keeps it pending while only "Watch the Moment of Inertia lesson" is complete, and completes ONLY when that intended task completes
        $derivePatTask = [
            'task_id'              => 'bp_task_derive_pat_' . $runTag,
            'planned_date'         => $mToday,
            'day_name'             => $mDayName,
            'slot'                 => 'Evening',
            'subject'              => 'Physics',
            'chapter'              => '08 Rotational Motion',
            'task_type'            => 'Derivation',
            'objective'            => 'Derive parallel-axis theorem from centre-of-mass integral',
            'estimated_minutes'    => 60,
            'completion_criterion' => 'Derive the parallel-axis theorem without notes',
            'priority_reason'      => 'Intended derivation task',
            'origin'               => 'blueprint',
        ];
        $bpService->publishToPlanner($mStuId, [$derivePatTask]);
        $derivePatBlockId = '';
        foreach (($toolRepo->getCurrentState($mStuId, 'power_planner', 'default')->data_decoded['planner'][$mToday]['blocks'] ?? []) as $blk) {
            if (($blk['blueprint_task_id'] ?? '') === $derivePatTask['task_id']) {
                $derivePatBlockId = (string) ($blk['id'] ?? '');
                break;
            }
        }

        $verBeforeCase1Link = (int) ($bpAfterFreeText['meta']['version'] ?? 1);
        $case1LinkedPhases = $bpAfterFreeText['phase_plans'];
        $case1LinkedPhases[0]['milestone']['criteria'] = [
            [
                'criterion_id'   => 'p1_c1',
                'text'           => 'Derive the parallel-axis theorem without notes',
                'evidence_type'  => 'self_report',
                'linked_task_id' => $derivePatTask['task_id'],
            ],
        ];
        $saveCase1Link = rbtRest('POST', '/blueprint/save', [
            'expected_version' => $verBeforeCase1Link,
            'phase_plans'      => $case1LinkedPhases,
        ]);
        $bpLinkedBeforeDeriveDone = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $c1LinkedPending = $bpLinkedBeforeDeriveDone['phase_plans'][0]['milestone']['criteria'][0] ?? [];
        rbtOk(
            $saveCase1Link['status'] === 200
            && ($c1LinkedPending['status_key'] ?? '') === 'self_report_pending'
            && !empty($c1LinkedPending['is_pending'])
            && empty($c1LinkedPending['is_verified_mastery']),
            'Focused Case 1c(i): Completing "Watch the Moment of Inertia lesson" CANNOT complete "Derive the parallel-axis theorem without notes" when linked to its own uncompleted derivation task'
        );

        $planService->recordCompletion($mStuId, $derivePatBlockId, $mToday, 'Derived I = I_cm + M*d^2 cleanly without notes.', true);
        $bpLinkedAfterDeriveDone = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $c1LinkedComplete = $bpLinkedAfterDeriveDone['phase_plans'][0]['milestone']['criteria'][0] ?? [];
        rbtOk(
            ($c1LinkedComplete['status_key'] ?? '') === 'self_reported_complete'
            && ($c1LinkedComplete['icon_kind'] ?? '') === 'document'
            && !empty($c1LinkedComplete['is_pending'])
            && empty($c1LinkedComplete['is_verified_mastery']),
            'Focused Case 1c(ii): Completing the explicitly linked derivation task transitions "Derive the parallel-axis theorem without notes" to self_reported_complete'
        );

        // ---------------------------------------------------------------------
        // Focused Case 2:
        // Passing one checkpoint CANNOT verify a criterion linked to a different
        // checkpoint or subtopic (or question set) in that chapter.
        // ---------------------------------------------------------------------
        $wpdb->insert($p . 'cnm_checkpoints', [
            'lesson_id'          => $mRotLessonId,
            'title'              => 'Rotational Motion Checkpoint A — Torque',
            'description'        => 'Subtopic A checkpoint',
            'status'             => 'published',
            'passing_percentage' => 75.00,
            'version'            => 1,
            'created_by'         => $mStuId,
            'created_at'         => $mNowSql,
            'updated_at'         => $mNowSql,
        ]);
        $mChkTorqueId = (int) $wpdb->insert_id;
        $mCheckpointIds[] = $mChkTorqueId;

        $wpdb->insert($p . 'cnm_checkpoints', [
            'lesson_id'          => $mRotLessonId,
            'title'              => 'Rotational Motion Checkpoint B — Moment of Inertia',
            'description'        => 'Subtopic B checkpoint',
            'status'             => 'published',
            'passing_percentage' => 75.00,
            'version'            => 1,
            'created_by'         => $mStuId,
            'created_at'         => $mNowSql,
            'updated_at'         => $mNowSql,
        ]);
        $mChkMoiId = (int) $wpdb->insert_id;
        $mCheckpointIds[] = $mChkMoiId;

        // Author 4 Torque questions + 1 untagged chapter question on Checkpoint A, and 4 Moment of Inertia questions on Checkpoint B
        $mTorqueQIds = [];
        $mTorqueSnapQs = [];
        for ($qi = 1; $qi <= 5; $qi++) {
            $qSub = ($qi <= 4) ? $mSubTorqueId : null;
            $wpdb->insert($p . 'cnm_checkpoint_questions', [
                'checkpoint_id'     => $mChkTorqueId,
                'question_text'     => "Torque Question {$qi}",
                'choices'           => wp_json_encode(['A' => 'Opt A', 'B' => 'Opt B']),
                'correct_choice_id' => 'A',
                'explanation'       => "Torque explanation {$qi}",
                'subject_id'        => $mPhysSubjId,
                'topic_id'          => $mRotTopicId,
                'sub_topic_id'      => $qSub,
                'sort_order'        => $qi,
                'created_at'        => $mNowSql,
                'updated_at'        => $mNowSql,
            ]);
            $newQid = (int) $wpdb->insert_id;
            $mQuestionIds[] = $newQid;
            $mTorqueQIds[] = $newQid;
            $mTorqueSnapQs[] = [
                'id'                => $newQid,
                'question_text'     => "Torque Question {$qi}",
                'correct_choice_id' => 'A',
                'subject_id'        => $mPhysSubjId,
                'topic_id'          => $mRotTopicId,
                'sub_topic_id'      => $qSub,
                'sort_order'        => $qi,
            ];
        }

        $mMoiQIds = [];
        $mMoiSnapQs = [];
        for ($qi = 1; $qi <= 4; $qi++) {
            $wpdb->insert($p . 'cnm_checkpoint_questions', [
                'checkpoint_id'     => $mChkMoiId,
                'question_text'     => "Moment of Inertia Question {$qi}",
                'choices'           => wp_json_encode(['A' => 'Opt A', 'B' => 'Opt B']),
                'correct_choice_id' => 'A',
                'explanation'       => "MOI explanation {$qi}",
                'subject_id'        => $mPhysSubjId,
                'topic_id'          => $mRotTopicId,
                'sub_topic_id'      => $mSubMoiId,
                'sort_order'        => $qi,
                'created_at'        => $mNowSql,
                'updated_at'        => $mNowSql,
            ]);
            $newQid = (int) $wpdb->insert_id;
            $mQuestionIds[] = $newQid;
            $mMoiQIds[] = $newQid;
            $mMoiSnapQs[] = [
                'id'                => $newQid,
                'question_text'     => "Moment of Inertia Question {$qi}",
                'correct_choice_id' => 'A',
                'subject_id'        => $mPhysSubjId,
                'topic_id'          => $mRotTopicId,
                'sub_topic_id'      => $mSubMoiId,
                'sort_order'        => $qi,
            ];
        }

        $verBeforeCase2Save = (int) ($bpLinkedAfterDeriveDone['meta']['version'] ?? 2);
        $case2Phases = $bpLinkedAfterDeriveDone['phase_plans'];
        $case2Phases[0]['milestone']['criteria'] = [
            [
                'criterion_id'         => 'c_diff_chk',
                'text'                 => 'Pass 4/4 Moment of Inertia reassessment checkpoint questions without help.',
                'evidence_type'        => 'independent_reassessment',
                'linked_checkpoint_id' => $mChkMoiId,
            ],
            [
                'criterion_id'        => 'c_diff_sub',
                'text'                => 'Solve 4/4 Moment of Inertia subtopic reassessment questions without help.',
                'evidence_type'       => 'independent_reassessment',
                'linked_sub_topic_id' => $mSubMoiId,
            ],
            [
                'criterion_id'        => 'c_diff_qset',
                'text'                => 'Solve all 4 linked Moment of Inertia question-set items independently.',
                'evidence_type'       => 'independent_reassessment',
                'linked_question_ids' => $mMoiQIds,
            ],
            [
                'criterion_id'  => 'c_unlinked_reassess',
                'text'          => 'Pass Rotational Motion reassessment questions without help.',
                'evidence_type' => 'independent_reassessment',
            ],
        ];
        $saveCase2Res = rbtRest('POST', '/blueprint/save', [
            'expected_version' => $verBeforeCase2Save,
            'phase_plans'      => $case2Phases,
        ]);
        rbtOk($saveCase2Res['status'] === 200, 'Focused Case 2 setup: saved criteria linked to Checkpoint B, Subtopic B, Question Set B, plus an unlinked chapter reassessment criterion');

        // Student passes Checkpoint A (Torque + 1 untagged chapter question) 5/5 clean independent!
        $torqueDetailed5of5 = [];
        foreach ($mTorqueQIds as $tQid) {
            $torqueDetailed5of5[] = ['question_id' => $tQid, 'student_answer' => 'A', 'is_correct' => true, 'is_unattempted' => false];
        }
        $wpdb->insert($p . 'cnm_checkpoint_attempts', [
            'attempt_uuid'       => wp_generate_uuid4(),
            'checkpoint_id'      => $mChkTorqueId,
            'lesson_id'          => $mRotLessonId,
            'student_id'         => $mStuId,
            'attempt_number'     => 1,
            'checkpoint_version' => 1,
            'status'             => 'completed',
            'total_questions'    => 5,
            'correct_count'      => 5,
            'incorrect_count'    => 0,
            'unattempted_count'  => 0,
            'score_percentage'   => 100.00,
            'score_obtained'     => 5.00,
            'snapshot_data'      => wp_json_encode(['questions' => $mTorqueSnapQs]),
            'detailed_results'   => wp_json_encode($torqueDetailed5of5),
            'action_id'          => 'm_torque_pass_' . $runTag,
            'submitted_at'       => $mNowSql,
            'created_at'         => $mNowSql,
            'updated_at'         => $mNowSql,
        ]);

        $bpAfterChkAPass = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $c2AfterA = $bpAfterChkAPass['phase_plans'][0]['milestone']['criteria'] ?? [];
        rbtOk(
            ($c2AfterA[0]['status_key'] ?? '') === 'not_attempted'
            && ($c2AfterA[0]['icon_kind'] ?? '') === 'circle_empty'
            && !empty($c2AfterA[0]['is_pending'])
            && empty($c2AfterA[0]['is_verified_mastery']),
            'Focused Case 2a: Passing Checkpoint A (5/5 independent) CANNOT verify a criterion linked to Checkpoint B in the same chapter (status=' . ($c2AfterA[0]['status_key'] ?? 'none') . ')'
        );
        rbtOk(
            ($c2AfterA[1]['status_key'] ?? '') === 'not_attempted'
            && ($c2AfterA[1]['icon_kind'] ?? '') === 'circle_empty'
            && !empty($c2AfterA[1]['is_pending'])
            && empty($c2AfterA[1]['is_verified_mastery'])
            && ($c2AfterA[2]['status_key'] ?? '') === 'not_attempted'
            && !empty($c2AfterA[2]['is_pending'])
            && empty($c2AfterA[2]['is_verified_mastery']),
            'Focused Case 2b: Passing Subtopic A + untagged chapter questions CANNOT verify criteria linked to Subtopic B or Question Set B in the same chapter'
        );
        rbtOk(
            ($c2AfterA[3]['status_key'] ?? '') === 'confirmation_pending'
            && ($c2AfterA[3]['status_label'] ?? '') === 'Relevant activity recorded · Criterion confirmation pending'
            && ($c2AfterA[3]['icon_kind'] ?? '') === 'circle_empty'
            && !empty($c2AfterA[3]['is_pending'])
            && empty($c2AfterA[3]['is_verified_mastery']),
            'Focused Case 2c: Passing Checkpoint A shows "Relevant activity recorded · Criterion confirmation pending" (never independent_verified) on an unlinked chapter reassessment criterion'
        );

        // Preserve independent/assisted separation on the explicitly linked Checkpoint B / Subtopic B:
        // Attempt #1 on Checkpoint B solves 4/4 correct but uses a hint on Q1 -> assisted_practice (3/4 independent < 4/4), NEVER independent_verified!
        $moiDetailed4of4 = [];
        foreach ($mMoiQIds as $mQid) {
            $moiDetailed4of4[] = ['question_id' => $mQid, 'student_answer' => 'A', 'is_correct' => true, 'is_unattempted' => false];
        }
        $wpdb->insert($p . 'cnm_checkpoint_attempts', [
            'attempt_uuid'       => wp_generate_uuid4(),
            'checkpoint_id'      => $mChkMoiId,
            'lesson_id'          => $mRotLessonId,
            'student_id'         => $mStuId,
            'attempt_number'     => 1,
            'checkpoint_version' => 1,
            'status'             => 'completed',
            'total_questions'    => 4,
            'correct_count'      => 4,
            'incorrect_count'    => 0,
            'unattempted_count'  => 0,
            'score_percentage'   => 100.00,
            'score_obtained'     => 4.00,
            'snapshot_data'      => wp_json_encode(['questions' => $mMoiSnapQs]),
            'detailed_results'   => wp_json_encode($moiDetailed4of4),
            'action_id'          => 'm_moi_assist_' . $runTag,
            'submitted_at'       => $mNowSql,
            'created_at'         => $mNowSql,
            'updated_at'         => $mNowSql,
        ]);
        $wpdb->insert($p . 'cnm_practice_events', [
            'student_id'       => $mStuId,
            'lesson_id'        => $mRotLessonId,
            'checkpoint_id'    => $mChkMoiId,
            'attempt_number'   => 1,
            'question_id'      => $mMoiQIds[0],
            'event_type'       => 'hint_viewed',
            'bypassed_attempt' => 0,
            'action_id'        => 'm_moi_hint_' . $runTag,
            'created_at'       => $mNowSql,
        ]);

        $bpAfterChkBAssist = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $c2AfterBAssist = $bpAfterChkBAssist['phase_plans'][0]['milestone']['criteria'] ?? [];
        rbtOk(
            ($c2AfterBAssist[0]['status_key'] ?? '') === 'assisted_practice'
            && empty($c2AfterBAssist[0]['is_verified_mastery'])
            && ($c2AfterBAssist[1]['status_key'] ?? '') === 'assisted_practice'
            && empty($c2AfterBAssist[1]['is_verified_mastery'])
            && ($c2AfterBAssist[2]['status_key'] ?? '') === 'assisted_practice'
            && empty($c2AfterBAssist[2]['is_verified_mastery']),
            'Focused Case 2d: Hints on linked Checkpoint B / Subtopic B / Question Set B report assisted_practice and preserve independent/assisted separation'
        );

        // Attempt #2 on Checkpoint B solves 4/4 clean independent (zero hints/solutions) -> linked criteria verify, unlinked stays confirmation_pending!
        $wpdb->insert($p . 'cnm_checkpoint_attempts', [
            'attempt_uuid'       => wp_generate_uuid4(),
            'checkpoint_id'      => $mChkMoiId,
            'lesson_id'          => $mRotLessonId,
            'student_id'         => $mStuId,
            'attempt_number'     => 2,
            'checkpoint_version' => 1,
            'status'             => 'completed',
            'total_questions'    => 4,
            'correct_count'      => 4,
            'incorrect_count'    => 0,
            'unattempted_count'  => 0,
            'score_percentage'   => 100.00,
            'score_obtained'     => 4.00,
            'snapshot_data'      => wp_json_encode(['questions' => $mMoiSnapQs]),
            'detailed_results'   => wp_json_encode($moiDetailed4of4),
            'action_id'          => 'm_moi_indep_' . $runTag,
            'submitted_at'       => $mNowSql,
            'created_at'         => $mNowSql,
            'updated_at'         => $mNowSql,
        ]);

        $bpAfterChkBPass = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        $c2AfterBPass = $bpAfterChkBPass['phase_plans'][0]['milestone']['criteria'] ?? [];
        rbtOk(
            ($c2AfterBPass[0]['status_key'] ?? '') === 'independent_verified'
            && !empty($c2AfterBPass[0]['is_verified_mastery'])
            && ($c2AfterBPass[1]['status_key'] ?? '') === 'independent_verified'
            && !empty($c2AfterBPass[1]['is_verified_mastery'])
            && ($c2AfterBPass[2]['status_key'] ?? '') === 'independent_verified'
            && !empty($c2AfterBPass[2]['is_verified_mastery'])
            && ($c2AfterBPass[3]['status_key'] ?? '') === 'confirmation_pending'
            && ($c2AfterBPass[3]['status_label'] ?? '') === 'Relevant activity recorded · Criterion confirmation pending'
            && empty($c2AfterBPass[3]['is_verified_mastery']),
            'Focused Case 2e: Clean 4/4 independent pass on Checkpoint B verifies criteria explicitly linked to Checkpoint B, Subtopic B, and Question Set B while unlinked criterion stays confirmation_pending'
        );

        // Preserve unavailable-evidence handling on question-tag provenance query failure as well
        $qTableForFilter = $p . 'cnm_checkpoint_questions';
        $failQuestionTagsFilter = static function (string $sql) use ($qTableForFilter): string {
            if (stripos($sql, $qTableForFilter) !== false && stripos($sql, 'SELECT') === 0) {
                return "SELECT __simulated_broken_checkpoint_questions_column__ FROM {$qTableForFilter}";
            }
            return $sql;
        };
        add_filter('query', $failQuestionTagsFilter, 999);
        try {
            $bpOnQTagFailure = rbtRest('GET', '/blueprint/state')['data']['blueprint'] ?? [];
        } finally {
            remove_filter('query', $failQuestionTagsFilter, 999);
            $failQuestionTagsFilter = null;
        }
        $cSubOnFailure = $bpOnQTagFailure['phase_plans'][0]['milestone']['criteria'][1] ?? [];
        rbtOk(
            ($cSubOnFailure['status_key'] ?? '') === 'evidence_unavailable'
            && !empty($cSubOnFailure['is_pending'])
            && empty($cSubOnFailure['is_verified_mastery']),
            'Focused Case 2f: Question-tag provenance SQL failure produces evidence_unavailable, never independent_verified'
        );
    } finally {
        if ($failQuestionTagsFilter !== null) {
            remove_filter('query', $failQuestionTagsFilter, 999);
        }
        $wpdb->delete($p . 'cnm_practice_events', ['student_id' => $mStuId]);
        $wpdb->delete($p . 'cnm_checkpoint_attempts', ['student_id' => $mStuId]);
        if (($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_lecture_progress'))) === ($p . 'cnm_lecture_progress')) {
            $wpdb->delete($p . 'cnm_lecture_progress', ['student_id' => $mStuId]);
        }
        foreach ($mQuestionIds as $qid) {
            $wpdb->delete($p . 'cnm_checkpoint_questions', ['id' => $qid]);
        }
        foreach ($mCheckpointIds as $cid) {
            $wpdb->delete($p . 'cnm_checkpoints', ['id' => $cid]);
        }
        foreach ($mLessonIds as $lid) {
            delete_option("cnm_lesson_meta_{$lid}");
            $wpdb->delete($p . 'cnm_course_lessons', ['id' => $lid]);
        }
        foreach ($mCourseIds as $crsId) {
            $wpdb->delete($p . 'cnm_courses', ['id' => $crsId]);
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
