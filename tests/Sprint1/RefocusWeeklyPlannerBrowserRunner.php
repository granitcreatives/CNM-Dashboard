<?php
declare(strict_types=1);

/**
 * REFOCUS Weekly Planner v1 — Bounded Real Headless Chrome Browser E2E Runner
 *
 * Supports fast CLI helper actions invoked mid-journey by RefocusWeeklyPlannerBrowserTest.js:
 *   php RefocusWeeklyPlannerBrowserRunner.php --helper-action=arm_fail --student-id=123 --operation=move --count=1
 *   php RefocusWeeklyPlannerBrowserRunner.php --helper-action=bump_revision --student-id=123
 *
 * Verifies on real headless Chrome (Desktop 1366x900 & Mobile 390x844):
 * 1. Main connected journey: Blueprint task -> Weekly Planner -> edit/move -> reload -> Daily Missions -> Focus Block handoff
 * 2. Scoped navy-and-gold REFOCUS theme with ONLY Weekly Planner active in navigation, >= 44px touch targets,
 *    visible keyboard :focus-visible outlines, long-title wrapping, and zero horizontal overflow at 1366px and 390px
 * 3. Honest 6-measure capacity separation (Available study time, Time allocated, Buffer, Unallocated time,
 *    Reported completed, Recorded study time), "Time allocated" bar fill matching exact ratio, open-window
 *    vs budget distinction, fixed-commitment non-double-deduction statement, unscheduled exclusion, and
 *    untimed "Duration needed" honesty
 * 4. Calendar accuracy: unified PX_PER_MINUTE = 1.5 scale, side-by-side overlap lanes + Overlap badge without
 *    silent shifting, fixed commitment blocking, explained legend indicators, Previous/Next/This week & Week/List controls
 * 5. Student timezone/date defaults (never forced to Monday morning), day-column "+" preselecting that day,
 *    collapsed Blueprint priority disclosures, and non-mutating suggestion review
 * 6. Persistence & recovery: failed drag-move (HTTP 503) never claiming Saved, restoring confirmed position &
 *    Retry move; failed create save (HTTP 503) preserving edits + idempotent action_id retry without duplicates;
 *    concurrent edit detection (HTTP 409) without silent overwrite; Return to unscheduled; accessible Move modal;
 *    Remove + Undo restoring canonical task ID
 * 7. Mobile 390px selected-day agenda cards + compact 7-day pill strip (never shrinking 7 columns onto mobile)
 * 8. Linked Parent read-only view stripping mutation controls and private notes/mentor suggestions
 * 9. Guaranteed fixture cleanup & protected historical DB invariant re-verification
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\App\Services\Refocus\RankSnapshotService;
use CNM\Dashboard\App\Services\Refocus\WeeklyPlannerService;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\BlueprintReadModelService;

// -----------------------------------------------------------------------------
// Fast Helper Sub-Mode (invoked by Node during live browser failure/conflict steps)
// -----------------------------------------------------------------------------
$cliOpts = getopt('', ['helper-action::', 'student-id::', 'operation::', 'count::']);
if (!empty($cliOpts['helper-action'])) {
    $act = (string) $cliOpts['helper-action'];
    $sid = (int) ($cliOpts['student-id'] ?? 0);
    if ($sid <= 0) {
        fwrite(STDERR, "Invalid student-id\n");
        exit(1);
    }

    if ($act === 'arm_fail') {
        $op  = (string) ($cliOpts['operation'] ?? 'write');
        $cnt = max(1, (int) ($cliOpts['count'] ?? 1));
        set_transient('cnm_test_wp_fail_' . $sid, [
            'operation' => $op,
            'remaining' => $cnt,
            'message'   => "Simulated temporary Weekly Planner {$op} outage.",
        ], 180);
        echo wp_json_encode(['armed' => true, 'student_id' => $sid, 'operation' => $op, 'remaining' => $cnt]);
        exit(0);
    }

    if ($act === 'bump_revision') {
        $planSvc = new PlanJourneyService(Container::getInstance()->make(UniversalToolRepository::class));
        $created = $planSvc->createTask($sid, [
            'action_id'            => 'wpb_concurrent_tab_' . uniqid('', true),
            'title'                => 'Concurrent Session Unscheduled Note',
            'subject'              => 'Chemistry',
            'chapter'              => '04 Chemical Bonding and Molecular Structure',
            'task_type'            => 'Revision',
            'duration'             => 30,
            'is_unscheduled'       => true,
            'completion_criterion' => 'Review hybridization table.',
        ]);
        echo wp_json_encode([
            'bumped'       => true,
            'student_id'   => $sid,
            'new_revision' => $created['revision'] ?? null,
            'task_id'      => $created['task']['id'] ?? '',
        ]);
        exit(0);
    }

    fwrite(STDERR, "Unknown helper-action: {$act}\n");
    exit(1);
}

global $wpdb;
$p = $wpdb->prefix;
$passed = 0;
$failed = 0;

function wpbOk(bool $cond, string $msg): void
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

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  REFOCUS WEEKLY PLANNER V1 REAL HEADLESS CHROME VERIFICATION" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// STEP 1: Pre-Test Protected Academic Invariants
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 1: Pre-Test Protected Academic Invariants ---" . PHP_EOL;
$s96ScoreBefore = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s96Row60Before = $wpdb->get_row("SELECT data FROM {$p}cnm_universal_tool_states WHERE id = 60 AND student_id = 96", ARRAY_A);
$s95Row24Before = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

if (
    !$s96ScoreBefore
    || (float) $s96ScoreBefore['score_obtained'] !== 175.00
    || $s96ToolsBefore !== 17
    || empty($s96Row60Before)
    || empty($s95Row24Before)
    || $rev336Before !== 2
) {
    fwrite(STDERR, "FATAL: Pre-test database invariant check failed. Aborting." . PHP_EOL);
    exit(1);
}
wpbOk(true, 'Pre-test invariants verified (Student 96 score 167 = 175.00, 17 tool states & Row #60; Student 95 row 24; Founder review 336/337)');

$container      = Container::getInstance();
$courseRepo     = $container->make(CourseRepository::class);
$entRepo        = $container->make(EntitlementRepository::class);
$toolRepo       = $container->make(UniversalToolRepository::class);
$rsService      = $container->make(RankSnapshotService::class);
$bpService      = $container->make(BlueprintReadModelService::class);
$planService    = new PlanJourneyService($toolRepo);
$plannerService = new WeeklyPlannerService($planService);

$suffix             = substr(md5(uniqid('wpb_', true)), 0, 8);
$createdUsers       = [];
$createdTopicIds    = [];
$createdSubTopicIds = [];
$createdCourseIds   = [];
$createdLessonIds   = [];
$exitCode           = 0;

function wpbCreateUser(string $prefix, string $role, string $suffix, array &$registry): int
{
    if (!get_role($role)) {
        add_role($role, ucfirst(str_replace('_', ' ', $role)), ['read' => true]);
    }
    $uid = wp_create_user("{$prefix}_{$suffix}", 'TestPass123!', "{$prefix}_{$suffix}@test.local");
    $u = new WP_User($uid);
    $u->set_role($role);
    update_user_meta($uid, 'cnm_onboarding_completed', 1);
    update_user_meta($uid, 'cnm_is_test_fixture', 1);
    $registry[] = (int) $uid;
    return (int) $uid;
}

function wpbCleanupUser(wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0) {
        return;
    }
    delete_transient('cnm_test_wp_fail_' . $uid);
    delete_transient('cnm_test_bp_fail_' . $uid);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['student_id' => $uid]);
    foreach ([
        'cnm_rank_snapshot_actions',
        'cnm_universal_tool_states',
        'cnm_universal_tool_history',
        'cnm_entitlements',
        'cnm_onboarding_checklists',
        'cnm_onboarding_events',
        'cnm_daily_missions',
        'cnm_focus_sessions',
        'cnm_focus_sessions_active',
        'cnm_review_items',
        'cnm_mock_autopsy_items',
        'cnm_test_scores',
        'cnm_win_vault',
    ] as $tbl) {
        $fullTbl = $p . $tbl;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTbl)) === $fullTbl) {
            $wpdb->delete($fullTbl, ['student_id' => $uid]);
        }
    }
    wp_delete_user($uid);
}

$logDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'scratch';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0777, true);
}
$childStdoutFile = $logDir . DIRECTORY_SEPARATOR . "refocus_wp_v1_browser_child_{$suffix}.stdout.log";
$childStderrFile = $logDir . DIRECTORY_SEPARATOR . "refocus_wp_v1_browser_child_{$suffix}.stderr.log";
@unlink($childStdoutFile);
@unlink($childStderrFile);

try {
    // -------------------------------------------------------------------------
    // STEP 2: Seed Disposable Weekly Planner v1 Browser Fixtures
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 2: Seed Disposable Weekly Planner v1 Browser Fixtures ---" . PHP_EOL;
    $studentId        = wpbCreateUser('wpb_stu', 'student', $suffix, $createdUsers);
    $noAvailStudentId = wpbCreateUser('wpb_noavail', 'student', $suffix, $createdUsers);
    $parentId         = wpbCreateUser('wpb_par', 'parent', $suffix, $createdUsers);

    wp_update_user(['ID' => $studentId, 'display_name' => 'Aarav Mehta']);
    wp_update_user(['ID' => $noAvailStudentId, 'display_name' => 'Meera Nair']);
    wp_update_user(['ID' => $parentId, 'display_name' => 'Rajesh Mehta']);

    update_user_meta($studentId, 'cnm_timezone', 'Asia/Kolkata');
    update_user_meta($studentId, 'cnm_target_exam', 'JEE');
    update_user_meta($studentId, 'cnm_class', 'Class 11');
    update_user_meta($studentId, 'cnm_academic_class', '11');

    update_user_meta($noAvailStudentId, 'cnm_timezone', 'Asia/Kolkata');
    update_user_meta($noAvailStudentId, 'cnm_target_exam', 'JEE');
    update_user_meta($noAvailStudentId, 'cnm_class', 'Class 11');
    update_user_meta($noAvailStudentId, 'cnm_academic_class', '11');

    $entRepo->grantEntitlement($studentId, 'refocus', ['source' => 'wpb_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'wpb_test', 'is_unlimited' => true]);
    update_user_meta($studentId, 'cnm_student_entitlements', ['REFOCUS', 'RECONNECT']);

    $entRepo->grantEntitlement($noAvailStudentId, 'refocus', ['source' => 'wpb_test', 'is_unlimited' => true]);
    update_user_meta($noAvailStudentId, 'cnm_student_entitlements', ['REFOCUS']);

    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $parentId,
        'student_id'        => $studentId,
        'relationship_type' => 'parent',
        'share_token'       => 'wpb_tok_' . $suffix,
        'created_at'        => current_time('mysql'),
    ]);

    // Author disposable taxonomy + published RECONNECT lesson for Rotational Motion
    $chapRot  = md5('Class 11_Physics_08 Rotational Motion');
    $chapChem = md5('Class 11_Chemistry_04 Chemical Bonding and Molecular Structure');
    $chapGrav = md5('Class 11_Physics_09 Gravitation');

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

    $hasCourseFixtureCol = (bool) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'is_test_fixture'",
        $p . 'cnm_courses'
    ));
    $courseInsert = [
        'title'        => 'Fixture Rotational Course ' . $suffix,
        'slug'         => 'fixture-rotational-course-' . $suffix,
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
    $fixtureCourseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $fixtureCourseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'  => $fixtureCourseId,
        'title'      => '08 Rotational Motion Foundations',
        'slug'       => 'rotational-motion-foundations-' . $suffix,
        'status'     => 'published',
        'sort_order' => 1,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    $rotLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $rotLessonId;
    update_option("cnm_lesson_meta_{$rotLessonId}", [
        'subject'    => 'Physics',
        'chapter'    => '08 Rotational Motion',
        'subject_id' => 2,
        'topic_id'   => (int) $rotAuthored['topic_id'],
    ], false);

    // Seed Rank Snapshot ratings (drives Blueprint & read-only Weekly Planner suggestions)
    wp_set_current_user($studentId);
    $rsService->rateItem($studentId, [
        'action_id'  => 'wpb_rs1_' . $suffix,
        'item_scope' => 'subtopic',
        'item_id'    => (string) $rotAuthored['subtopics'][0]['sub_topic_id'],
        'rating'     => 'C',
    ]);
    $rsService->rateItem($studentId, [
        'action_id'  => 'wpb_rs2_' . $suffix,
        'item_scope' => 'subtopic',
        'item_id'    => (string) $rotAuthored['subtopics'][1]['sub_topic_id'],
        'rating'     => 'B',
    ]);
    $rsService->rateItem($studentId, [
        'action_id'  => 'wpb_rs3_' . $suffix,
        'item_scope' => 'chapter',
        'item_id'    => $chapChem,
        'rating'     => 'C',
    ]);
    $rsService->rateItem($studentId, [
        'action_id'  => 'wpb_rs4_' . $suffix,
        'item_scope' => 'chapter',
        'item_id'    => $chapGrav,
        'rating'     => 'B',
    ]);

    // Seed initial availability & commitments in power_planner BEFORE publishing Blueprint task
    $nowIst      = new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata'));
    $todayStr    = $nowIst->format('Y-m-d');
    $todayName   = $nowIst->format('l');
    $isoYear     = (int) $nowIst->format('o');
    $isoWeek     = (int) $nowIst->format('W');
    $mondayDt    = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->setISODate($isoYear, $isoWeek, 1);
    $sundayDt    = $mondayDt->modify('+6 days');
    $mondayStr   = $mondayDt->format('Y-m-d');
    $sundayStr   = $sundayDt->format('Y-m-d');
    $pastDateStr = $nowIst->modify('-2 days')->format('Y-m-d');

    $openWindowsAllDays = [];
    foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $dName) {
        $openWindowsAllDays[$dName] = [['start' => '15:00', 'end' => '21:00']];
    }
    $fixedDays = array_values(array_unique([$todayName, 'Monday', 'Wednesday', 'Friday']));

    // Save active 90-Day Blueprint milestone & priority context, then publish 1 task into canonical power_planner
    $bpService->saveBlueprintValidated($studentId, [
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
                'summary'       => 'Stabilize Rotational Motion & Chemical Bonding fundamentals.',
                'is_customized' => true,
                'priorities'    => [
                    [
                        'chapter_id'       => $chapRot,
                        'subject'          => 'Physics',
                        'chapter'          => '08 Rotational Motion',
                        'recommended_work' => 'Concept repair',
                        'reason'           => 'Rated C (Needs foundation) · High exam leverage',
                    ],
                ],
                'milestone' => [
                    'title'       => 'Derive & apply parallel-axis theorem independently',
                    'target_date' => $nowIst->modify('+21 days')->format('Y-m-d'),
                    'criteria'    => [
                        [
                            'criterion_id'  => 'wpb_c1',
                            'text'          => 'Derive parallel-axis theorem from scratch without notes.',
                            'evidence_type' => 'self_report',
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $planService->saveAvailabilityAndCommitments($studentId, [
        'weekly_availability_hours'        => 15.0,
        'buffer_minutes'                   => 60,
        'commitments_excluded_from_budget' => true,
        'open_windows'                     => $openWindowsAllDays,
        'fixed_commitments'                => [
            [
                'id'         => 'fc_coaching_' . $suffix,
                'title'      => 'Coaching · Batch A',
                'recurrence' => 'weekly',
                'days'       => $fixedDays,
                'start_time' => '17:00',
                'end_time'   => '19:00',
            ],
        ],
    ]);

    $bpTaskPayload = [
        'task_id'              => 'bp_task_wpb_' . $suffix,
        'planned_date'         => $todayStr,
        'day_name'             => $todayName,
        'slot'                 => 'Afternoon',
        'subject'              => 'Physics',
        'chapter'              => '08 Rotational Motion',
        'task_type'            => 'Concept repair',
        'objective'            => 'Understand torque & angular acceleration derivations',
        'estimated_minutes'    => 60,
        'completion_criterion' => 'Write full torque & rotational dynamics derivation without notes',
        'priority_reason'      => 'Phase 1 C-rated Physics foundation in 90-Day Blueprint',
        'origin'               => 'blueprint',
    ];
    $pubRes = $bpService->publishToPlanner($studentId, [$bpTaskPayload]);
    if (empty($pubRes['success'])) {
        throw new RuntimeException('publishToPlanner failed: ' . wp_json_encode($pubRes));
    }

    $bpPlannerTaskId = '';
    $rawP = $toolRepo->getCurrentState($studentId, 'power_planner', 'default');
    $decP = ($rawP && is_array($rawP->data_decoded)) ? $rawP->data_decoded : [];
    foreach (($decP['planner'] ?? []) as $dKey => $dObj) {
        foreach (($dObj['blocks'] ?? []) as $blk) {
            if (($blk['blueprint_task_id'] ?? '') === $bpTaskPayload['task_id'] || ($blk['origin'] ?? '') === 'blueprint') {
                $bpPlannerTaskId = (string) $blk['id'];
                $planService->updateTask($studentId, [
                    'task_id'         => $bpPlannerTaskId,
                    'current_date'    => $dKey,
                    'new_date'        => $todayStr,
                    'start_time'      => '15:00',
                    'duration'        => 60,
                    'objective'       => 'Understand torque & angular acceleration derivations',
                    'priority_reason' => 'Phase 1 C-rated Physics foundation in 90-Day Blueprint',
                    'notes'           => 'Private student derivation note (hidden from parent)',
                ]);
                break 2;
            }
        }
    }

    if ($bpPlannerTaskId === '') {
        throw new RuntimeException('Failed to seed published 90-Day Blueprint task in canonical power_planner.');
    }

    // Seed overlapping timed tasks on todayStr (15:30-16:30 overlaps Blueprint 15:00-16:00!)
    $overlapRes = $planService->createTask($studentId, [
        'action_id'            => 'wpb_overlap_' . $suffix,
        'title'                => 'Derive and apply Parallel-Axis and Perpendicular-Axis Moment of Inertia Theorems across composite rigid bodies without reference notes',
        'subject'              => 'Physics',
        'chapter'              => '08 Rotational Motion',
        'subtopic'             => 'Moment of inertia',
        'task_type'            => 'Practice',
        'date'                 => $todayStr,
        'start_time'           => '15:30',
        'duration'             => 60,
        'objective'            => 'Master moment of inertia tensor & axis theorems',
        'completion_criterion' => 'Complete 8 composite rigid-body derivations.',
    ]);
    $overlapTaskId = (string) ($overlapRes['task']['id'] ?? '');

    // Seed 1 completed timed task on todayStr (19:30-20:15, 45m) so Reported completed = 1 of 4 scheduled
    $doneRes = $planService->createTask($studentId, [
        'action_id'            => 'wpb_done_' . $suffix,
        'title'                => 'Complex Numbers Argand Plane Drill',
        'subject'              => 'Mathematics',
        'chapter'              => '05 Complex Numbers and Quadratic Equations',
        'task_type'            => 'Practice',
        'date'                 => $todayStr,
        'start_time'           => '19:30',
        'duration'             => 45,
        'objective'            => 'Solve locus problems on Argand plane',
        'completion_criterion' => 'Solve 10 locus problems accurately.',
    ]);
    $doneTaskId = (string) ($doneRes['task']['id'] ?? '');
    $planService->recordCompletion(
        $studentId,
        $doneTaskId,
        $todayStr,
        'Solved 10/10 Argand locus problems cleanly.',
        true
    );

    // Seed 1 untimed scheduled task on todayStr ("Duration needed", never 0m or 25m)
    $untimedRes = $planService->createTask($studentId, [
        'action_id'            => 'wpb_untimed_' . $suffix,
        'title'                => 'Chemical Bonding VSEPR Summary Sheet',
        'subject'              => 'Chemistry',
        'chapter'              => '04 Chemical Bonding and Molecular Structure',
        'task_type'            => 'Revision',
        'date'                 => $todayStr,
        'is_untimed'           => true,
        'duration'             => null,
        'completion_criterion' => 'Summarize lone-pair geometry exceptions.',
    ]);
    $untimedTaskId = (string) ($untimedRes['task']['id'] ?? '');

    // Seed 1 unscheduled task (excluded from Time allocated)
    $unschedRes = $planService->createTask($studentId, [
        'action_id'            => 'wpb_unsched_' . $suffix,
        'title'                => 'Unscheduled Thermodynamics Concept Map',
        'subject'              => 'Chemistry',
        'chapter'              => '06 Thermodynamics',
        'task_type'            => 'Theory',
        'duration'             => 45,
        'is_unscheduled'       => true,
        'completion_criterion' => 'Draft first-law sign convention table.',
    ]);
    $unschedTaskId = (string) ($unschedRes['task']['id'] ?? '');

    // Seed 1 unfinished earlier-day task (kept on pastDateStr without automatic rollover)
    $pastRes = $planService->createTask($studentId, [
        'action_id'            => 'wpb_past_' . $suffix,
        'title'                => 'Unfinished Earlier Kinematics Graph Set',
        'subject'              => 'Physics',
        'chapter'              => '02 Motion in a Straight Line',
        'task_type'            => 'Practice',
        'date'                 => $pastDateStr,
        'start_time'           => '16:00',
        'duration'             => 40,
        'completion_criterion' => 'Complete 6 v-t graph area problems.',
    ]);
    $pastTaskId = (string) ($pastRes['task']['id'] ?? '');

    // Seed 1 due revision item in wp_cnm_review_items (drives read-only Suggestions)
    $wpdb->insert($p . 'cnm_review_items', [
        'item_uid'         => 'rev_wpb_' . $suffix,
        'student_id'       => $studentId,
        'subject'          => 'Physics',
        'chapter_link'     => '08 Rotational Motion',
        'concept_title'    => 'Rolling without slipping condition',
        'recall_prompt'    => 'State v_cm = R * omega and friction direction on incline',
        'next_review_date' => $todayStr,
        'is_archived'      => 0,
        'created_at'       => current_time('mysql'),
        'updated_at'       => current_time('mysql'),
    ]);

    // Seed 1 recorded 50-minute completed Focus Block session in this week (drives separate Recorded study time)
    \CNM\Dashboard\Modules\Refocus\Database\FocusSessionRepository::ensureFocusSessionTablesSchema($wpdb);
    $wpdb->insert($p . 'cnm_focus_sessions', [
        'student_id'        => $studentId,
        'session_uuid'      => 'fsec_wpb_' . $suffix,
        'subject_id'        => 2,
        'objective'         => 'Rotational Motion deep work block',
        'duration_seconds'  => 3000,
        'completion_status' => 'completed',
        'started_at'        => $nowIst->format('Y-m-d 14:00:00'),
        'completed_at'      => $nowIst->format('Y-m-d 14:50:00'),
    ]);

    wpbOk(true, "Seeded disposable Weekly Planner v1 browser fixtures (Student #{$studentId}, Linked Parent #{$parentId}, Blueprint Task {$bpPlannerTaskId}, Lesson #{$rotLessonId})");

    // -------------------------------------------------------------------------
    // STEP 3: Launch Bounded Headless Chrome Browser Journey
    // -------------------------------------------------------------------------
    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    $noAvailCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($noAvailStudentId, time() + 3600, 'logged_in');
    $parentCookie  = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');
    $jsScript      = __DIR__ . '/RefocusWeeklyPlannerBrowserTest.js';
    $runnerOpts    = getopt('', ['artifact-dir::']);
    $artifactDir   = !empty($runnerOpts['artifact-dir'])
        ? (string) $runnerOpts['artifact-dir']
        : 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/weekly_planner_v1_repair_evidence';
    $phpExe        = PHP_BINARY;
    $phpIni        = php_ini_loaded_file() ?: '';

    $cmd = 'node "' . $jsScript . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --no-avail-cookie "' . $noAvailCookie . '"'
        . ' --no-avail-student-id "' . $noAvailStudentId . '"'
        . ' --parent-cookie "' . $parentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --bp-task-id "' . $bpPlannerTaskId . '"'
        . ' --overlap-task-id "' . $overlapTaskId . '"'
        . ' --untimed-task-id "' . $untimedTaskId . '"'
        . ' --unsched-task-id "' . $unschedTaskId . '"'
        . ' --past-task-id "' . $pastTaskId . '"'
        . ' --lesson-id "' . $rotLessonId . '"'
        . ' --today-date "' . $todayStr . '"'
        . ' --monday-date "' . $mondayStr . '"'
        . ' --sunday-date "' . $sundayStr . '"'
        . ' --php-exe "' . $phpExe . '"'
        . ' --php-ini "' . $phpIni . '"'
        . ' --runner-php "' . __FILE__ . '"'
        . ' --artifact-dir "' . $artifactDir . '"';

    echo PHP_EOL . "--- Step 3: Launching Bounded Headless Chrome Browser Journey ---" . PHP_EOL;

    $drainFileChunk = static function (string $filePath, &$reader, int &$offset, $targetStream): void {
        clearstatcache(true, $filePath);
        if (!is_file($filePath)) {
            return;
        }
        $sz = @filesize($filePath);
        if ($sz === false || $sz <= $offset) {
            return;
        }
        if (!is_resource($reader)) {
            $reader = @fopen($filePath, 'rb');
            if (!is_resource($reader)) {
                return;
            }
        }
        @fseek($reader, $offset);
        while ($offset < $sz) {
            $chunk = @fread($reader, min(65536, $sz - $offset));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $offset += strlen($chunk);
            fwrite($targetStream, $chunk);
            fflush($targetStream);
        }
    };

    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDev, 'r'],
        1 => ['file', $childStdoutFile, 'wb'],
        2 => ['file', $childStderrFile, 'wb'],
    ];

    $process = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('FATAL: Failed to launch node RefocusWeeklyPlannerBrowserTest.js');
    }

    $startTime = microtime(true);
    $maxExecutionSeconds = 180;
    $timedOut = false;
    $outReader = null;
    $errReader = null;
    $outOffset = 0;
    $errOffset = 0;

    while (true) {
        $status = proc_get_status($process);
        $drainFileChunk($childStdoutFile, $outReader, $outOffset, STDOUT);
        $drainFileChunk($childStderrFile, $errReader, $errOffset, STDERR);

        if (!$status['running']) {
            $exitCode = (int) $status['exitcode'];
            break;
        }

        if ((microtime(true) - $startTime) > $maxExecutionSeconds) {
            $timedOut = true;
            $pid = (int) $status['pid'];
            fwrite(STDERR, PHP_EOL . "FATAL: RefocusWeeklyPlannerBrowserTest.js exceeded {$maxExecutionSeconds}s deadline. Killing PID {$pid} tree..." . PHP_EOL);
            if (PHP_OS_FAMILY === 'Windows' && $pid > 0) {
                @exec("taskkill /PID {$pid} /T /F 2>&1");
            } else {
                @proc_terminate($process, 9);
            }
            $exitCode = 124;
            break;
        }
        usleep(100000);
    }

    $drainFileChunk($childStdoutFile, $outReader, $outOffset, STDOUT);
    $drainFileChunk($childStderrFile, $errReader, $errOffset, STDERR);
    if (is_resource($outReader)) {
        @fclose($outReader);
    }
    if (is_resource($errReader)) {
        @fclose($errReader);
    }
    @proc_close($process);

    wpbOk(!$timedOut && $exitCode === 0, "Headless Chrome browser journey completed cleanly (exit_code={$exitCode})");

    // -------------------------------------------------------------------------
    // STEP 4: Post-Browser Canonical State & Screenshot Verification
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 4: Post-Browser Canonical State & Screenshot Verification ---" . PHP_EOL;

    $finalPlanner = $toolRepo->getCurrentState($studentId, 'power_planner', 'default');
    $pDecoded = ($finalPlanner && is_array($finalPlanner->data_decoded)) ? $finalPlanner->data_decoded : [];

    $bpBlockInstances = 0;
    $bpFinalBlock = null;
    $electroInstances = 0;
    foreach (($pDecoded['planner'] ?? []) as $dKey => $dObj) {
        foreach (($dObj['blocks'] ?? []) as $blk) {
            if (($blk['id'] ?? '') === $bpPlannerTaskId) {
                $bpBlockInstances++;
                $bpFinalBlock = $blk;
                $bpFinalBlock['_date'] = $dKey;
            }
            if (stripos((string) ($blk['title'] ?? ''), 'Electrostatics Gauss Law Sheet') !== false && strtolower((string) ($blk['status'] ?? '')) !== 'cancelled') {
                $electroInstances++;
            }
        }
    }
    foreach (($pDecoded['unscheduled'] ?? []) as $uBlk) {
        if (($uBlk['id'] ?? '') === $bpPlannerTaskId) {
            $bpBlockInstances++;
        }
    }

    wpbOk(
        $bpBlockInstances === 1
        && is_array($bpFinalBlock)
        && ($bpFinalBlock['_date'] ?? '') === $todayStr
        && ($bpFinalBlock['start_time'] ?? '') === '20:00'
        && ($bpFinalBlock['objective'] ?? '') === 'Solve 12 rotational torque & rolling problems independently'
        && !empty($bpFinalBlock['blueprint_task_id']),
        'Blueprint task persisted once in canonical power_planner with moved slot (20:00), edited objective, and intact Blueprint provenance'
    );

    wpbOk(
        $electroInstances === 1,
        "Idempotent 503-retried + 409-resolved + Remove/Undo restored task exists exactly once in canonical power_planner (count={$electroInstances})"
    );

    $modernPhysInstances = 0;
    $modernPhysTitle = '';
    $semicondInstances = 0;
    foreach (($pDecoded['planner'] ?? []) as $dKey => $dObj) {
        foreach (($dObj['blocks'] ?? []) as $blk) {
            $tStr = (string) ($blk['title'] ?? '');
            if (stripos($tStr, 'Modern Physics Photoelectric') !== false && strtolower((string) ($blk['status'] ?? '')) !== 'cancelled') {
                $modernPhysInstances++;
                $modernPhysTitle = $tStr;
            }
            if (stripos($tStr, 'Semiconductors Logic Gates Unchanged') !== false && strtolower((string) ($blk['status'] ?? '')) !== 'cancelled') {
                $semicondInstances++;
            }
        }
    }
    wpbOk(
        $modernPhysInstances === 1
        && $modernPhysTitle === 'Modern Physics Photoelectric V2 Edited'
        && $semicondInstances === 1,
        "Lost-response post-commit retry checks persisted strictly 1 modified-then-updated block ('{$modernPhysTitle}') and strictly 1 unchanged-retried block"
    );

    $noAvailFinalState = $toolRepo->getCurrentState($noAvailStudentId, 'power_planner', 'default');
    $noAvailDecoded = ($noAvailFinalState && is_array($noAvailFinalState->data_decoded)) ? $noAvailFinalState->data_decoded : [];
    $noAvailAssump = is_array($noAvailDecoded['assumptions'] ?? null) ? $noAvailDecoded['assumptions'] : [];
    $noAvailTaskCount = 0;
    foreach (($noAvailDecoded['planner'] ?? []) as $dObj) {
        foreach (($dObj['blocks'] ?? []) as $blk) {
            if (stripos((string) ($blk['title'] ?? ''), 'Wave Motion Standing Waves Task') !== false) {
                $noAvailTaskCount++;
            }
        }
    }
    wpbOk(
        $noAvailTaskCount === 1
        && (!array_key_exists('weekly_availability_hours', $noAvailAssump) || $noAvailAssump['weekly_availability_hours'] === null),
        'No-availability student persisted 1 created task in canonical power_planner while keeping weekly_availability_hours unset'
    );

    $requiredShots = [
        'weekly_planner_v1_desktop_calendar.png',
        'weekly_planner_v1_desktop_calendar_grid.png',
        'weekly_planner_v1_failed_move_recovery_desktop.png',
        'weekly_planner_v1_task_drawer_desktop.png',
        'weekly_planner_v1_daily_missions_handoff.png',
        'weekly_planner_v1_focus_block_handoff.png',
        'weekly_planner_v1_mobile_agenda.png',
        'weekly_planner_v1_mobile_drawer.png',
        'weekly_planner_v1_parent_readonly_desktop.png',
    ];
    foreach ($requiredShots as $shotName) {
        $shotPath = $artifactDir . '/' . $shotName;
        $exists = is_file($shotPath) && filesize($shotPath) > 5000;
        wpbOk($exists, "Captured screenshot {$shotName} (" . ($exists ? filesize($shotPath) : 0) . " bytes)");
    }

} finally {
    // -------------------------------------------------------------------------
    // STEP 5: Guaranteed Disposable Fixture Cleanup
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 5: Guaranteed Fixture Cleanup & Invariant Re-Verification ---" . PHP_EOL;
    wp_set_current_user(0);

    foreach ($createdLessonIds as $lid) {
        delete_option("cnm_lesson_meta_{$lid}");
        $wpdb->delete($p . 'cnm_course_lessons', ['id' => $lid]);
    }
    foreach ($createdCourseIds as $cid) {
        $wpdb->delete($p . 'cnm_courses', ['id' => $cid]);
    }
    foreach ($createdSubTopicIds as $stid) {
        $wpdb->delete($p . 'cnm_academic_sub_topics', ['sub_topic_id' => $stid]);
    }
    foreach ($createdTopicIds as $tid) {
        $wpdb->delete($p . 'cnm_academic_topics', ['topic_id' => $tid]);
    }
    $wpdb->query("DELETE FROM {$p}cnm_academic_sub_topics WHERE is_test_fixture = 1");
    $wpdb->query("DELETE FROM {$p}cnm_academic_topics WHERE is_test_fixture = 1");
    $wpdb->query("DELETE FROM {$p}cnm_rank_snapshot_actions WHERE is_test_fixture = 1");

    foreach ($createdUsers as $uid) {
        if ($uid > 0) {
            wpbCleanupUser($wpdb, $p, (int) $uid);
        }
    }
    @unlink($childStdoutFile);
    @unlink($childStderrFile);
}

$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s96Row60After = $wpdb->get_row("SELECT data FROM {$p}cnm_universal_tool_states WHERE id = 60 AND student_id = 96", ARRAY_A);
$s95Row24After = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

wpbOk($s96ScoreAfter && (float) $s96ScoreAfter['score_obtained'] === 175.00, 'Student 96 score_id 167 = 175.00 preserved');
wpbOk((int) $s96ToolsAfter === 17, 'Student 96 universal tool states count (17) preserved');
wpbOk(($s96Row60After['data'] ?? '') === ($s96Row60Before['data'] ?? ''), 'Student 96 Row #60 rank_snapshot preserved untouched');
wpbOk(($s95Row24After['updated_at'] ?? '') === ($s95Row24Before['updated_at'] ?? ''), 'Student 95 row 24 updated_at preserved untouched');
wpbOk($rev336After === 2, 'Founder review history rows 336 & 337 preserved untouched');

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  SUMMARY: {$passed} passed, {$failed} failed" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit(($failed > 0 || $exitCode !== 0) ? 1 : 0);
