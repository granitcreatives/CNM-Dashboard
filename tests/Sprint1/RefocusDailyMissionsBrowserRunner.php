<?php
declare(strict_types=1);

/**
 * REFOCUS Daily Missions v1 — Bounded Real Headless Chrome Browser E2E & Layout Runner
 *
 * Supports fast CLI helper actions invoked mid-journey by RefocusDailyMissionsBrowserTest.js:
 *   php RefocusDailyMissionsBrowserRunner.php --helper-action=arm_fail --student-id=123 --operation=create --count=1
 *   php RefocusDailyMissionsBrowserRunner.php --helper-action=bump_revision --student-id=123
 *
 * Verifies on live http://cnm-student-dashboard.local (Desktop 1366x900 & Mobile 390x844):
 * 1. Navigation & Theme: Colourful navy-and-gold REFOCUS theme with strictly ONLY Daily Missions active
 *    in desktop rail and mobile drawer; /dashboard/refocus nav link + /dashboard#daily-missions alias routing.
 * 2. Browser Quality (Desktop 1366px & Actual 390px Mobile): 0px horizontal overflow, >= 44px touch targets,
 *    readable body/secondary text, 165-char long title wrapping onto multiple lines without clipping,
 *    accessible form labels, keyboard Tab :focus-visible outline, clear continuation below viewport,
 *    and progress bar width mathematically matching its percentage label.
 * 3. Correct Day, Timezone & Midnight Rollover: Opens on student's actual current date (Today),
 *    Previous day / Next day / Today controls, simulated midnight rollover banner without auto-moving
 *    earlier unfinished work, and Overdue Move to today / Choose another day / Leave unscheduled.
 * 4. Unknown Availability & Cross-Midnight Guard: Empty state "Set your starting point" -> cross-midnight
 *    23:30 + 60m rejected inline before saving -> creating first mission keeps "Availability not set".
 * 5. Mission Actions & Honest Destinations: Linked published lesson -> Primary "Open lesson" (lands on
 *    lesson player, returns via #cnm-btn-return-to-daily-missions without false completion) + Secondary
 *    "Study in a Focus Block"; unpublished lesson -> NO "Open lesson" button, explains missing lesson,
 *    keeps Focus Block & Record outcome accessible; Practice / Test / Revision labels & Untimed honesty.
 * 6. Focus Block Handoff & Return: Passes task_id, objective, linked_activity, suggested_duration (60m
 *    preselected, timer idle — never auto-completes), and returns cleanly to Daily Missions.
 * 7. Record Outcome (4 Choices) + All-Completed State: Partially completed adjusts remaining effort &
 *    schedules onto tomorrow without duplicating task ID (leaving receipt on today + separate manual time);
 *    Blocked records blocker + next action; Completed updates progress bar & Win Vault idempotently across
 *    reload; completing tomorrow's mission renders all_completed with recorded Win Vault win & zero extra work;
 *    Weekly Planner <-> Daily Missions two-way canonical sync + Remove & Undo.
 * 8. Persistence, Lost-Response Reconciliation & Browser Storage Honesty: Pre-commit HTTP 503 ("Not saved" +
 *    retry), post-commit lost response (create_post_commit) + edited draft -> HTTP 409 reconciliation banner
 *    ("Apply edited draft" -> strictly 1 task), simulated HTTP 401 ("Session expired" preserving draft),
 *    verified localStorage draft recovery across reload, and storage-unavailable warning banner.
 * 9. Empty States ("Set your starting point", "Plan your week.", "day_empty", "all_completed", HTTP 503 unavailable)
 *    & Linked Parent Read-Only View (hiding mutation controls & stripping private reflections/blocker notes).
 * 10. Guaranteed disposable fixture cleanup & protected historical database invariant re-verification.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Services\Refocus\DailyMissionsService;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\App\Services\Refocus\WeeklyPlannerService;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController;
use CNM\Dashboard\Modules\Refocus\Database\FocusSessionRepository;
use CNM\Dashboard\Services\XPPolicy;
use CNM\Dashboard\Services\XPService;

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
        set_transient('cnm_test_dm_fail_' . $sid, [
            'operation' => $op,
            'remaining' => $cnt,
            'message'   => "Simulated temporary Daily Missions {$op} outage.",
        ], 180);
        echo wp_json_encode(['armed' => true, 'student_id' => $sid, 'operation' => $op, 'remaining' => $cnt]);
        exit(0);
    }

    if ($act === 'clear_fail') {
        delete_transient('cnm_test_dm_fail_' . $sid);
        echo wp_json_encode(['cleared' => true, 'student_id' => $sid]);
        exit(0);
    }

    if ($act === 'bump_revision') {
        $planSvc = new PlanJourneyService(Container::getInstance()->make(UniversalToolRepository::class));
        $created = $planSvc->createTask($sid, [
            'action_id'            => 'dmb_concurrent_tab_' . uniqid('', true),
            'title'                => 'Concurrent Tab Unscheduled Revision Note',
            'subject'              => 'Chemistry',
            'chapter'              => '04 Chemical Bonding and Molecular Structure',
            'task_type'            => 'Revision',
            'duration'             => 25,
            'is_unscheduled'       => true,
            'completion_criterion' => 'Review molecular orbital bond order table.',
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

function dmbOk(bool $cond, string $msg): void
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
echo "  REFOCUS DAILY MISSIONS V1 REAL HEADLESS CHROME VERIFICATION" . PHP_EOL;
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
dmbOk(true, 'Pre-test invariants verified (Student 96 score 167 = 175.00, 17 tool states & Row #60; Student 95 row 24; Founder review 336/337)');

$container      = Container::getInstance();
$entRepo        = $container->make(EntitlementRepository::class);
$toolRepo       = $container->make(UniversalToolRepository::class);
$planService    = new PlanJourneyService($toolRepo);
$plannerService = new WeeklyPlannerService($planService);
$dmService      = new DailyMissionsService($planService, $toolRepo, null, $wpdb);
$xpService      = $container->make(XPService::class);

$suffix           = substr(md5(uniqid('dmb_', true)), 0, 8);
$createdUsers     = [];
$createdCourseIds = [];
$createdLessonIds = [];
$exitCode         = 0;

function dmbCreateUser(string $prefix, string $role, string $suffix, array &$registry): int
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

function dmbCleanupUser(wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0) {
        return;
    }
    delete_transient('cnm_test_dm_fail_' . $uid);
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
        'cnm_xp_transactions',
        'cnm_streaks',
        'cnm_lesson_progress',
        'cnm_lesson_notes',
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
$childStdoutFile = $logDir . DIRECTORY_SEPARATOR . "refocus_dm_v1_browser_child_{$suffix}.stdout.log";
$childStderrFile = $logDir . DIRECTORY_SEPARATOR . "refocus_dm_v1_browser_child_{$suffix}.stderr.log";
@unlink($childStdoutFile);
@unlink($childStderrFile);

try {
    // -------------------------------------------------------------------------
    // STEP 2: Seed Disposable Daily Missions v1 Browser Fixtures
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 2: Seed Disposable Daily Missions v1 Browser Fixtures ---" . PHP_EOL;
    $studentId        = dmbCreateUser('dmb_stu', 'student', $suffix, $createdUsers);
    $noAvailStudentId = dmbCreateUser('dmb_noavail', 'student', $suffix, $createdUsers);
    $planWeekStudent  = dmbCreateUser('dmb_planwk', 'student', $suffix, $createdUsers);
    $parentId         = dmbCreateUser('dmb_par', 'parent', $suffix, $createdUsers);

    wp_update_user(['ID' => $studentId, 'display_name' => 'Aarav Mehta']);
    wp_update_user(['ID' => $noAvailStudentId, 'display_name' => 'Meera Nair']);
    wp_update_user(['ID' => $planWeekStudent, 'display_name' => 'Rohan Kulkarni']);
    wp_update_user(['ID' => $parentId, 'display_name' => 'Rajesh Mehta']);

    foreach ([$studentId, $noAvailStudentId, $planWeekStudent] as $sid) {
        update_user_meta($sid, 'cnm_timezone', 'Asia/Kolkata');
        update_user_meta($sid, 'cnm_target_exam', 'JEE');
        update_user_meta($sid, 'cnm_class', 'Class 11');
        update_user_meta($sid, 'cnm_academic_class', '11');
    }

    $entRepo->grantEntitlement($studentId, 'refocus', ['source' => 'dmb_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'dmb_test', 'is_unlimited' => true]);
    update_user_meta($studentId, 'cnm_student_entitlements', ['REFOCUS', 'RECONNECT']);

    $entRepo->grantEntitlement($noAvailStudentId, 'refocus', ['source' => 'dmb_test', 'is_unlimited' => true]);
    update_user_meta($noAvailStudentId, 'cnm_student_entitlements', ['REFOCUS']);

    $entRepo->grantEntitlement($planWeekStudent, 'refocus', ['source' => 'dmb_test', 'is_unlimited' => true]);
    update_user_meta($planWeekStudent, 'cnm_student_entitlements', ['REFOCUS']);

    // Seed saved Rank Snapshot ratings (and no weekly plan) for $planWeekStudent -> "Plan your week."
    $toolRepo->saveState($planWeekStudent, 'rank_snapshot', 'default', [
        'exam'   => 'JEE',
        'grades' => [
            'Physics::Rotational Motion' => 'C',
            'Chemistry::Thermodynamics'  => 'B',
            'Mathematics::Integrals'     => 'A',
        ],
    ], 'active');

    // Link parent -> main student
    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $parentId,
        'student_id'        => $studentId,
        'relationship_type' => 'parent',
        'share_token'       => 'dmb_tok_' . $suffix,
        'created_at'        => current_time('mysql'),
    ]);

    // Seed RECONNECT course with 1 published lesson and 1 unpublished draft lesson
    $hasCourseFixtureCol = $wpdb->get_var("SHOW COLUMNS FROM {$p}cnm_courses LIKE 'is_test_fixture'") !== null;
    $courseRow = [
        'title'        => 'RECONNECT JEE Physics Masterclass ' . $suffix,
        'slug'         => 'dmb-reconnect-phys-' . $suffix,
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
    $courseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $courseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'        => $courseId,
        'title'            => 'Torque & Rolling Motion Masterclass',
        'slug'             => 'torque-rolling-' . $suffix,
        'status'           => 'published',
        'duration_seconds' => 1800,
        'sort_order'       => 1,
        'created_at'       => current_time('mysql'),
        'updated_at'       => current_time('mysql'),
    ]);
    $rotLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $rotLessonId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'        => $courseId,
        'title'            => 'Unpublished Wave Optics Interference Draft',
        'slug'             => 'wave-optics-draft-' . $suffix,
        'status'           => 'draft',
        'duration_seconds' => 1500,
        'sort_order'       => 2,
        'created_at'       => current_time('mysql'),
        'updated_at'       => current_time('mysql'),
    ]);
    $draftLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $draftLessonId;

    // Resolve actual student current date in Asia/Kolkata
    $tzIst        = new DateTimeZone('Asia/Kolkata');
    $nowIst       = new DateTimeImmutable('now', $tzIst);
    $todayStr     = $nowIst->format('Y-m-d');
    $yesterdayStr = $nowIst->modify('-1 day')->format('Y-m-d');
    $tomorrowStr  = $nowIst->modify('+1 day')->format('Y-m-d');
    $dayAfterStr  = $nowIst->modify('+2 days')->format('Y-m-d');

    // Configure explicit 21h/week study availability for $studentId (3.0h/day)
    $planService->saveAvailabilityAndCommitments($studentId, [
        'weekly_availability_hours'        => 21.0,
        'buffer_minutes'                   => 60,
        'commitments_excluded_from_budget' => true,
    ]);

    // 1. Next Mission Spotlight: Blueprint-linked published lesson mission on today (09:00, 60m)
    $bpCreate = $planService->createTask($studentId, [
        'action_id'            => 'dmb_bp_lesson_' . $suffix,
        'title'                => 'Rotational Dynamics — Torque & Rolling Motion',
        'subject'              => 'Physics',
        'chapter'              => '08 Rotational Motion',
        'chapter_key'          => 'physics::08_rotational_motion',
        'task_type'            => 'Theory',
        'source'               => 'lesson',
        'source_id'            => $rotLessonId,
        'source_url'           => site_url('/dashboard/courses/lesson/' . $rotLessonId),
        'origin'               => 'blueprint',
        'blueprint_task_id'    => 'bp_rot_01',
        'blueprint_phase'      => '1',
        'priority'             => 'High',
        'priority_reason'      => 'High-weightage Grade C priority from 90-Day Blueprint',
        'objective'            => 'Master torque about instantaneous axis of rotation & rolling without slipping',
        'completion_criterion' => 'Derive rolling acceleration on incline independently without notes',
        'date'                 => $todayStr,
        'start_time'           => '09:00',
        'duration'             => 60,
    ]);
    $bpLessonTaskId = (string) ($bpCreate['task']['id'] ?? '');

    // 2. Remaining Mission #1: 165-char long-title Practice mission on today (11:30, 50m)
    $longCreate = $planService->createTask($studentId, [
        'action_id'            => 'dmb_long_prac_' . $suffix,
        'title'                => 'Comprehensive Electrostatics & Gauss Law Multi-Shell Dielectric Boundary Value Numerical Mastery Sheet with Spherical Cavity Superposition Verification Problems (Set A & B)',
        'subject'              => 'Physics',
        'chapter'              => '01 Electric Charges and Fields',
        'task_type'            => 'Practice',
        'source'               => 'practice',
        'source_url'           => '/dashboard#practice-electrostatics',
        'priority'             => 'High',
        'objective'            => 'Solve concentric shell & cavity field problems with zero sign errors',
        'completion_criterion' => 'Complete 14 problems independently before checking worked solutions',
        'date'                 => $todayStr,
        'start_time'           => '11:30',
        'duration'             => 50,
    ]);
    $longPracticeTaskId = (string) ($longCreate['task']['id'] ?? '');

    // 3. Remaining Mission #2: Unpublished draft lesson mission on today (15:00, 35m) -> honest missing destination
    $draftCreate = $planService->createTask($studentId, [
        'action_id'            => 'dmb_draft_les_' . $suffix,
        'title'                => 'Wave Optics — Young Double Slit Interference Path Difference',
        'subject'              => 'Physics',
        'chapter'              => '10 Wave Optics',
        'task_type'            => 'Theory',
        'source'               => 'lesson',
        'source_id'            => $draftLessonId,
        'date'                 => $todayStr,
        'start_time'           => '15:00',
        'duration'             => 35,
        'completion_criterion' => 'Summarize fringe shift formula for thin mica sheet',
    ]);
    $draftLessonTaskId = (string) ($draftCreate['task']['id'] ?? '');

    // 4. Remaining Mission #3: Untimed Revision mission on today (Flexible, Untimed)
    $untimedCreate = $planService->createTask($studentId, [
        'action_id'            => 'dmb_untimed_rev_' . $suffix,
        'title'                => 'Organic Named Reactions — Aldol & Cannizzaro Flashcard Sweep',
        'subject'              => 'Chemistry',
        'chapter'              => '12 Aldehydes, Ketones and Carboxylic Acids',
        'task_type'            => 'Revision',
        'source'               => 'review_queue',
        'date'                 => $todayStr,
        'is_untimed'           => true,
        'duration'             => null,
        'completion_criterion' => 'Recall all 8 reagent conditions accurately',
    ]);
    $untimedTaskId = (string) ($untimedCreate['task']['id'] ?? '');

    // 5. Completed Mission on today (07:30, 30m) with private reflection note (must be hidden from parent!)
    $doneCreate = $planService->createTask($studentId, [
        'action_id'            => 'dmb_done_math_' . $suffix,
        'title'                => 'Complex Numbers — Argand Plane Locus Warmup',
        'subject'              => 'Mathematics',
        'chapter'              => '05 Complex Numbers',
        'task_type'            => 'Practice',
        'date'                 => $todayStr,
        'start_time'           => '07:30',
        'duration'             => 30,
        'completion_criterion' => 'Solve 10 Argand locus problems cleanly',
    ]);
    $doneTaskId = (string) ($doneCreate['task']['id'] ?? '');
    $planService->recordMissionOutcome($studentId, [
        'action_id'           => 'dmb_done_out_' . $suffix,
        'task_id'             => $doneTaskId,
        'date'                => $todayStr,
        'outcome'             => 'completed',
        'confirmed_condition' => true,
        'note'                => 'PRIVATE_STUDENT_REFLECTION_DO_NOT_LEAK_TO_PARENT',
    ]);

    // 6. Earlier Unfinished (Overdue) Mission on yesterday (18:00, 40m) — must NOT auto-move to today!
    $overdueCreate = $planService->createTask($studentId, [
        'action_id'            => 'dmb_overdue_kin_' . $suffix,
        'title'                => 'Earlier Unfinished Kinematics v-t Graph Area Set',
        'subject'              => 'Physics',
        'chapter'              => '03 Motion in a Straight Line',
        'task_type'            => 'Practice',
        'date'                 => $yesterdayStr,
        'start_time'           => '18:00',
        'duration'             => 40,
        'completion_criterion' => 'Solve 8 relative velocity graph problems',
    ]);
    $overdueTaskId = (string) ($overdueCreate['task']['id'] ?? '');

    // 7. Unscheduled Test Mission (60m — excluded from today's allocated time)
    $unschedCreate = $planService->createTask($studentId, [
        'action_id'            => 'dmb_unsched_test_' . $suffix,
        'title'                => 'JEE Main Physics Sectional Mock Test 04',
        'subject'              => 'Physics',
        'chapter'              => 'Full Mechanics Syllabus',
        'task_type'            => 'Mock Test',
        'source'               => 'test',
        'is_unscheduled'       => true,
        'duration'             => 60,
        'completion_criterion' => 'Attempt all 25 questions under 60-minute exam clock',
    ]);
    $unschedTaskId = (string) ($unschedCreate['task']['id'] ?? '');

    // 8. Seed 1 recorded 40-minute completed Focus Block session linked to $bpLessonTaskId today
    FocusSessionRepository::ensureFocusSessionTablesSchema($wpdb);
    $wpdb->insert($p . 'cnm_focus_sessions', [
        'student_id'        => $studentId,
        'session_uuid'      => 'fsec_dmb_' . $suffix,
        'subject_id'        => 2,
        'mission_id'        => $bpLessonTaskId,
        'objective'         => 'Rotational Dynamics deep focus block',
        'duration_seconds'  => 2400,
        'completion_status' => 'completed',
        'started_at'        => $nowIst->format('Y-m-d 08:10:00'),
        'completed_at'      => $nowIst->format('Y-m-d 08:50:00'),
    ]);
    $focusSessionId = (int) $wpdb->insert_id;
    $xpService->awardXP($studentId, XPPolicy::FOCUS_SESSION, 'focus_block', 'focus_session_' . $focusSessionId);
    DashboardController::recordWinEvent($studentId, [
        'source_tool'  => 'focus_block',
        'source_event' => 'session_completed',
        'event_key'    => "focus_block_{$studentId}_{$focusSessionId}",
        'win_type'     => 'execution',
        'category'     => 'EXECUTION',
        'title'        => '40m Focus Block Completed',
        'description'  => 'Completed 40m Focus Block on Rotational Dynamics.',
        'xp_earned'    => XPPolicy::FOCUS_SESSION,
        'created_at'   => $nowIst->format('Y-m-d 08:50:00'),
    ]);

    dmbOk(
        true,
        "Seeded disposable Daily Missions v1 browser fixtures (Student #{$studentId}, NoAvail #{$noAvailStudentId}, PlanWeek #{$planWeekStudent}, Parent #{$parentId}, Lesson #{$rotLessonId})"
    );

    // -------------------------------------------------------------------------
    // STEP 3: Launch Bounded Headless Chrome Browser Journey
    // -------------------------------------------------------------------------
    $studentCookie  = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    $noAvailCookie  = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($noAvailStudentId, time() + 3600, 'logged_in');
    $planWeekCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($planWeekStudent, time() + 3600, 'logged_in');
    $parentCookie   = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');

    $jsScript    = __DIR__ . '/RefocusDailyMissionsBrowserTest.js';
    $runnerOpts  = getopt('', ['artifact-dir::']);
    $artifactDir = !empty($runnerOpts['artifact-dir'])
        ? (string) $runnerOpts['artifact-dir']
        : 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/daily_missions_v1_evidence';
    $phpExe      = PHP_BINARY;
    $phpIni      = php_ini_loaded_file() ?: '';

    $cmd = 'node "' . $jsScript . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --no-avail-cookie "' . $noAvailCookie . '"'
        . ' --no-avail-student-id "' . $noAvailStudentId . '"'
        . ' --plan-week-cookie "' . $planWeekCookie . '"'
        . ' --parent-cookie "' . $parentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --bp-task-id "' . $bpLessonTaskId . '"'
        . ' --long-task-id "' . $longPracticeTaskId . '"'
        . ' --draft-task-id "' . $draftLessonTaskId . '"'
        . ' --untimed-task-id "' . $untimedTaskId . '"'
        . ' --done-task-id "' . $doneTaskId . '"'
        . ' --overdue-task-id "' . $overdueTaskId . '"'
        . ' --unsched-task-id "' . $unschedTaskId . '"'
        . ' --lesson-id "' . $rotLessonId . '"'
        . ' --today-date "' . $todayStr . '"'
        . ' --yesterday-date "' . $yesterdayStr . '"'
        . ' --tomorrow-date "' . $tomorrowStr . '"'
        . ' --day-after-date "' . $dayAfterStr . '"'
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
        throw new RuntimeException('FATAL: Failed to launch node RefocusDailyMissionsBrowserTest.js');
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
            fwrite(STDERR, PHP_EOL . "FATAL: RefocusDailyMissionsBrowserTest.js exceeded {$maxExecutionSeconds}s deadline. Killing PID {$pid} tree..." . PHP_EOL);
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

    dmbOk(!$timedOut && $exitCode === 0, "Headless Chrome Daily Missions v1 journey completed cleanly (exit_code={$exitCode})");

    // -------------------------------------------------------------------------
    // STEP 4: Post-Browser Canonical State, Reward Idempotency & Screenshot Verification
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 4: Post-Browser Canonical State, Reward Idempotency & Screenshot Verification ---" . PHP_EOL;

    $finalPlanner = $toolRepo->getCurrentState($studentId, 'power_planner', 'default');
    $pDecoded = ($finalPlanner && is_array($finalPlanner->data_decoded)) ? $finalPlanner->data_decoded : [];

    // 4a. Partial-then-completed $longPracticeTaskId exists strictly ONCE (moved to tomorrow, no duplicate workload)
    $longInstances = 0;
    $longFinalBlk = null;
    $longFinalDate = null;
    // 4b. Reconciled post-commit lost-response task ('Modern Physics Photoelectric V2 Reconciled') exists strictly ONCE
    $reconciledInstances = 0;
    $reconciledTitle = '';
    // 4c. 503-retried + Remove/Undo restored task ('Thermodynamics Carnot Cycle Sheet') exists strictly ONCE
    $carnotInstances = 0;

    foreach (($pDecoded['planner'] ?? []) as $dKey => $dObj) {
        foreach (($dObj['blocks'] ?? []) as $blk) {
            if (!is_array($blk) || strtolower((string) ($blk['status'] ?? '')) === 'cancelled') {
                continue;
            }
            if (($blk['id'] ?? '') === $longPracticeTaskId) {
                $longInstances++;
                $longFinalBlk = $blk;
                $longFinalDate = (string) $dKey;
            }
            $tStr = (string) ($blk['title'] ?? '');
            if (stripos($tStr, 'Modern Physics Photoelectric') !== false) {
                $reconciledInstances++;
                $reconciledTitle = $tStr;
            }
            if (stripos($tStr, 'Thermodynamics Carnot Cycle Sheet') !== false) {
                $carnotInstances++;
            }
        }
    }
    foreach (($pDecoded['unscheduled'] ?? []) as $uBlk) {
        if (!is_array($uBlk) || strtolower((string) ($uBlk['status'] ?? '')) === 'cancelled') {
            continue;
        }
        if (($uBlk['id'] ?? '') === $longPracticeTaskId) {
            $longInstances++;
        }
    }

    dmbOk(
        $longInstances === 1
        && $longFinalDate === $tomorrowStr
        && !empty($longFinalBlk['is_completed'])
        && (int) ($longFinalBlk['original_duration'] ?? 0) === 50
        && (int) ($longFinalBlk['duration'] ?? 0) === 30,
        "Partially-completed then finished mission persisted strictly ONCE on {$tomorrowStr} (remaining 30m of original 50m, zero duplication)"
    );

    dmbOk(
        $reconciledInstances === 1
        && $reconciledTitle === 'Modern Physics Photoelectric V2 Reconciled',
        "Post-commit lost-response + modified draft 409 reconciliation persisted strictly 1 task with reconciled title '{$reconciledTitle}'"
    );

    dmbOk(
        $carnotInstances === 1,
        "Pre-commit 503-retried + Remove/Undo restored task persisted strictly once in canonical power_planner (count={$carnotInstances})"
    );

    // 4d. Weekly Planner read-model sees the Daily Missions changes immediately on the same canonical task IDs
    $wpReadTomorrow = $plannerService->getWeeklyPlannerViewModel($studentId, ['selected_date' => $tomorrowStr]);
    $foundLongInWp = false;
    foreach (($wpReadTomorrow['week_days'] ?? []) as $wDay) {
        if (($wDay['date'] ?? '') === $tomorrowStr) {
            foreach (($wDay['blocks'] ?? []) as $wb) {
                if (($wb['id'] ?? '') === $longPracticeTaskId && !empty($wb['is_completed'])) {
                    $foundLongInWp = true;
                }
            }
        }
    }
    dmbOk($foundLongInWp, 'Weekly Planner read-model reflects Daily Missions rescheduled & completed task on identical canonical ID');

    // 4e. Win Vault & XP idempotency: zero duplicate event_keys, zero manufactured verified test_scores
    $bpWinCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d AND event_key = %s",
        $studentId,
        "mission_{$studentId}_{$bpLessonTaskId}_v1"
    ));
    $manufacturedScores = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_test_scores WHERE student_id = %d",
        $studentId
    ));
    dmbOk(
        $bpWinCount === 1 && $manufacturedScores === 0,
        "Win Vault recorded strictly 1 execution win for completed Blueprint mission across reloads (count={$bpWinCount}) and 0 manufactured academic test scores"
    );

    // 4f. No-availability student kept availability unset after creating first mission
    $noAvailState = $toolRepo->getCurrentState($noAvailStudentId, 'power_planner', 'default');
    $noAvailDecoded = ($noAvailState && is_array($noAvailState->data_decoded)) ? $noAvailState->data_decoded : [];
    $noAvailAssump = is_array($noAvailDecoded['assumptions'] ?? null) ? $noAvailDecoded['assumptions'] : [];
    $noAvailCreatedCount = 0;
    foreach (($noAvailDecoded['planner'] ?? []) as $dObj) {
        foreach (($dObj['blocks'] ?? []) as $blk) {
            if (stripos((string) ($blk['title'] ?? ''), 'Wave Motion Standing Waves Drill') !== false) {
                $noAvailCreatedCount++;
            }
        }
    }
    dmbOk(
        $noAvailCreatedCount === 1
        && (!array_key_exists('weekly_availability_hours', $noAvailAssump) || $noAvailAssump['weekly_availability_hours'] === null),
        'No-availability student persisted 1 task in canonical power_planner while keeping weekly_availability_hours unset'
    );

    $requiredShots = [
        'daily_missions_v1_desktop_main.png',
        'daily_missions_v1_desktop_record_outcome_modal.png',
        'daily_missions_v1_focus_block_handoff_desktop.png',
        'daily_missions_v1_lost_response_reconcile_desktop.png',
        'daily_missions_v1_empty_starting_point_desktop.png',
        'daily_missions_v1_all_completed_desktop.png',
        'daily_missions_v1_mobile_390_main.png',
        'daily_missions_v1_mobile_390_nav_drawer.png',
        'daily_missions_v1_parent_readonly_desktop.png',
    ];
    foreach ($requiredShots as $shotName) {
        $shotPath = $artifactDir . '/' . $shotName;
        $exists = is_file($shotPath) && filesize($shotPath) > 5000;
        dmbOk($exists, "Captured screenshot {$shotName} (" . ($exists ? filesize($shotPath) : 0) . " bytes)");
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
    foreach ($createdUsers as $uid) {
        if ($uid > 0) {
            dmbCleanupUser($wpdb, $p, (int) $uid);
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

dmbOk($s96ScoreAfter && (float) $s96ScoreAfter['score_obtained'] === 175.00, 'Student 96 score_id 167 = 175.00 preserved');
dmbOk((int) $s96ToolsAfter === 17, 'Student 96 universal tool states count (17) preserved');
dmbOk(($s96Row60After['data'] ?? '') === ($s96Row60Before['data'] ?? ''), 'Student 96 Row #60 rank_snapshot preserved untouched');
dmbOk(($s95Row24After['updated_at'] ?? '') === ($s95Row24Before['updated_at'] ?? ''), 'Student 95 row 24 updated_at preserved untouched');
dmbOk($rev336After === 2, 'Founder review history rows 336 & 337 preserved untouched');

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  DAILY MISSIONS V1 BROWSER SUMMARY: {$passed} passed, {$failed} failed" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit(($failed > 0 || $exitCode !== 0) ? 1 : 0);
