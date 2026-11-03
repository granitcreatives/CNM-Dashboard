<?php
declare(strict_types=1);

/**
 * REFOCUS Progress & Wins v1 — Bounded Real Headless Chrome Browser E2E & Layout Runner
 *
 * Time limits:
 * - Inner browser journey deadline: <= 90 seconds ($maxExecutionSeconds = 88, JS timeout = 82s).
 * - Child stdout/stderr redirected to temp files on Windows (no blocking sequential pipe reads).
 *
 * Fast CLI helper actions invoked mid-journey by RefocusProgressWinsBrowserTest.js:
 *   php RefocusProgressWinsBrowserRunner.php --helper-action=arm_failure --student-id=123 --failure-point=save_personal_win
 *   php RefocusProgressWinsBrowserRunner.php --helper-action=bump_win_version --student-id=123 --win-id=456
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\TableInstaller;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController;
use CNM\Dashboard\Services\XPService;

TableInstaller::install();

global $wpdb;
$p = $wpdb->prefix;

$cliOpts = getopt('', [
    'helper-action::',
    'student-id::',
    'failure-point::',
    'win-id::',
    'action-id::',
    'title::',
    'occurrence-date::',
    'artifact-dir::',
]);

if (!empty($cliOpts['helper-action'])) {
    $act = (string) $cliOpts['helper-action'];
    $sid = (int) ($cliOpts['student-id'] ?? 0);
    if ($sid <= 0) {
        fwrite(STDERR, "Invalid student-id\n");
        exit(1);
    }

    if ($act === 'arm_failure') {
        $fp = (string) ($cliOpts['failure-point'] ?? 'save_personal_win');
        update_option('cnm_pw_fail_checkpoint_' . $sid, [
            'checkpoint' => $fp,
            'message'    => "Simulated Progress & Wins database interruption at {$fp}.",
            'consume'    => true,
        ], false);
        echo PHP_EOL . wp_json_encode([
            'armed'         => true,
            'failure_point' => $fp,
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'bump_win_version') {
        $wid = (int) ($cliOpts['win-id'] ?? 0);
        $curVer = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT version FROM {$p}cnm_win_vault WHERE win_id = %d AND student_id = %d",
            $wid,
            $sid
        ));
        $nextVer = max(1, $curVer) + 1;
        $wpdb->update(
            $p . 'cnm_win_vault',
            [
                'version'    => $nextVer,
                'title'      => 'Derived Rotational Inertia Tensor (Updated in Another Tab)',
                'updated_at' => current_time('mysql'),
            ],
            ['win_id' => $wid, 'student_id' => $sid]
        );
        echo PHP_EOL . wp_json_encode([
            'bumped'      => true,
            'win_id'      => $wid,
            'new_version' => $nextVer,
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'commit_personal_win_direct') {
        $actionId = (string) ($cliOpts['action-id'] ?? ('pw_direct_' . substr(md5(uniqid('pw', true)), 0, 8)));
        $title    = (string) ($cliOpts['title'] ?? 'Ambiguous Committed Personal Win');
        $occDate  = (string) ($cliOpts['occurrence-date'] ?? '2026-11-04');

        $pwService = new \CNM\Dashboard\App\Services\Refocus\ProgressWinsService();
        $res = $pwService->createPersonalWin($sid, [
            'action_id'       => $actionId,
            'title'           => $title,
            'description'     => 'Direct committed win for ambiguous recovery test.',
            'why_it_mattered' => 'Built resilient recovery mechanism.',
            'occurrence_date' => $occDate,
        ]);

        echo PHP_EOL . wp_json_encode([
            'committed'   => true,
            'action_id'   => $actionId,
            'win_id'      => (int) ($res['personal_win']['win_id'] ?? 0),
            'win_version' => (int) ($res['personal_win']['version'] ?? 1),
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'count_wins_by_action_id') {
        $actionId = (string) ($cliOpts['action-id'] ?? '');
        $title    = (string) ($cliOpts['title'] ?? '');
        $eventKey = 'personal_win_' . $sid . '_' . substr(hash('sha256', $sid . ':' . $actionId), 0, 24);
        if ($title !== '') {
            $count = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d AND (event_key = %s OR title = %s)",
                $sid,
                $eventKey,
                $title
            ));
        } else {
            $count = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d AND event_key = %s",
                $sid,
                $eventKey
            ));
        }
        echo PHP_EOL . wp_json_encode([
            'count'      => $count,
            'action_id'  => $actionId,
            'student_id' => $sid,
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'test_action_status_lock_serialization') {
        $lockName = "cnm_pw_mut_u{$sid}";
        $acq = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lockName));
        if ($acq !== 1) {
            echo PHP_EOL . wp_json_encode(['success' => false, 'error' => 'Could not acquire lock for test']) . PHP_EOL;
            exit(1);
        }
        $start = microtime(true);
        $dbHost = defined('DB_HOST') ? DB_HOST : 'localhost';
        $dbUser = defined('DB_USER') ? DB_USER : 'root';
        $dbPass = defined('DB_PASSWORD') ? DB_PASSWORD : '';
        $dbName = defined('DB_NAME') ? DB_NAME : 'local';
        $conn2 = @new mysqli($dbHost, $dbUser, $dbPass, $dbName);
        if ($conn2->connect_error) {
            $wpdb->query($wpdb->prepare('DO RELEASE_LOCK(%s)', $lockName));
            echo PHP_EOL . wp_json_encode(['success' => false, 'error' => $conn2->connect_error]) . PHP_EOL;
            exit(1);
        }
        $res2 = $conn2->query("SELECT GET_LOCK('{$lockName}', 1)");
        $row2 = $res2 ? $res2->fetch_row() : [null];
        $blockedResult = (int) ($row2[0] ?? 0);
        $elapsedBlocked = microtime(true) - $start;

        $wpdb->query($wpdb->prepare('DO RELEASE_LOCK(%s)', $lockName));

        $start2 = microtime(true);
        $res3 = $conn2->query("SELECT GET_LOCK('{$lockName}', 5)");
        $row3 = $res3 ? $res3->fetch_row() : [null];
        $acquiredAfterRelease = (int) ($row3[0] ?? 0);
        $elapsedAfterRelease = microtime(true) - $start2;
        $conn2->query("DO RELEASE_LOCK('{$lockName}')");
        $conn2->close();

        echo PHP_EOL . wp_json_encode([
            'success'                => true,
            'blocked_while_held'     => ($blockedResult === 0 && $elapsedBlocked >= 0.9),
            'acquired_after_release' => ($acquiredAfterRelease === 1 && $elapsedAfterRelease < 0.5),
            'elapsed_blocked'        => round($elapsedBlocked, 3),
            'elapsed_after_release'  => round($elapsedAfterRelease, 3),
        ]) . PHP_EOL;
        exit(0);
    }

    if ($act === 'check_action_tombstone') {
        $actionId = (string) ($cliOpts['action-id'] ?? '');
        $stateRow = $wpdb->get_row($wpdb->prepare(
            "SELECT action_ledger_json FROM {$wpdb->prefix}cnm_progress_wins_state WHERE student_id = %d",
            $sid
        ), ARRAY_A);
        $ledger = json_decode((string) ($stateRow['action_ledger_json'] ?? '{}'), true);
        $isCancelled = is_array($ledger) && isset($ledger[$actionId]) && (($ledger[$actionId]['status'] ?? '') === 'cancelled');
        echo PHP_EOL . wp_json_encode([
            'success'      => true,
            'is_cancelled' => $isCancelled,
            'action_id'    => $actionId,
        ]) . PHP_EOL;
        exit(0);
    }

    fwrite(STDERR, "Unknown helper-action: {$act}\n");
    exit(1);
}

$passed = 0;
$failed = 0;

function pwbOk(bool $cond, string $msg): void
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

function pwbCleanupUser(wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0 || in_array($uid, [95, 96], true)) {
        return;
    }
    delete_option('cnm_pw_fail_checkpoint_' . $uid);
    delete_user_meta($uid, 'cnm_test_pw_now');
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
    $wpdb->delete($p . 'cnm_parent_student_mappings', ['student_id' => $uid]);

    foreach ([
        'cnm_win_vault',
        'cnm_progress_wins_state',
        'cnm_xp_transactions',
        'cnm_focus_sessions',
        'cnm_streaks',
        'cnm_checkpoint_attempts',
        'cnm_practice_events',
        'cnm_practice_reassessments',
        'cnm_practice_reassessment_attempts',
        'cnm_mock_autopsies',
        'cnm_mock_autopsy_items',
        'cnm_weekly_reviews',
        'cnm_strategy_applications',
        'cnm_entitlements',
        'cnm_universal_tool_states',
    ] as $tbl) {
        $fullTbl = $p . $tbl;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTbl)) === $fullTbl) {
            $wpdb->delete($fullTbl, ['student_id' => $uid]);
        }
    }
    wp_delete_user($uid);
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  REFOCUS PROGRESS & WINS V1 HEADLESS CHROME VERIFICATION" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// 1. Pre-Test Protected Academic Invariants
$s96ScoreBefore = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

if (
    !$s96ScoreBefore
    || abs((float) $s96ScoreBefore['score_obtained'] - 175.00) >= 0.01
    || $s96ToolsBefore !== 17
    || empty($s95Row24Before)
    || $rev336Before !== 2
) {
    fwrite(STDERR, "FATAL: Pre-test database invariant check failed. Aborting." . PHP_EOL);
    exit(1);
}
pwbOk(true, 'Pre-test invariants verified (Student 96 score 167 = 175.00 & 17 tool states; Student 95 row 24; Founder reviews 336/337)');

$suffix       = substr(md5(uniqid('pwb_', true)), 0, 8);
$createdUsers = [];
$exitCode     = 0;

$childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_pw_browser_out_');
$childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_pw_browser_err_');

try {
    if (!get_role('student')) {
        add_role('student', 'Student', ['read' => true]);
    }
    if (!get_role('parent')) {
        add_role('parent', 'Parent', ['read' => true]);
    }

    // 1. Populated Student
    $studentId = (int) wp_create_user('pwb_student_' . $suffix, 'TestPass123!', 'pwb_student_' . $suffix . '@example.test');
    (new WP_User($studentId))->set_role('student');
    wp_update_user(['ID' => $studentId, 'display_name' => 'Aarav Progress ' . $suffix]);
    update_user_meta($studentId, 'cnm_onboarding_completed', '1');
    update_user_meta($studentId, 'cnm_is_test_fixture', '1');
    update_user_meta($studentId, 'cnm_timezone', 'Asia/Kolkata');
    update_user_meta($studentId, 'cnm_test_pw_now', '2026-11-04 14:30:00');
    $createdUsers[] = $studentId;

    // 2. First-Visit Student (0 activity, 0 wins)
    $firstVisitId = (int) wp_create_user('pwb_first_' . $suffix, 'TestPass123!', 'pwb_first_' . $suffix . '@example.test');
    (new WP_User($firstVisitId))->set_role('student');
    wp_update_user(['ID' => $firstVisitId, 'display_name' => 'Diya FirstVisit ' . $suffix]);
    update_user_meta($firstVisitId, 'cnm_onboarding_completed', '1');
    update_user_meta($firstVisitId, 'cnm_is_test_fixture', '1');
    update_user_meta($firstVisitId, 'cnm_timezone', 'Asia/Kolkata');
    update_user_meta($firstVisitId, 'cnm_test_pw_now', '2026-11-04 14:30:00');
    $createdUsers[] = $firstVisitId;

    // 3. Linked Parent
    $parentId = (int) wp_create_user('pwb_parent_' . $suffix, 'TestPass123!', 'pwb_parent_' . $suffix . '@example.test');
    (new WP_User($parentId))->set_role('parent');
    wp_update_user(['ID' => $parentId, 'display_name' => 'Parent Browser ' . $suffix]);
    update_user_meta($parentId, 'cnm_onboarding_completed', '1');
    update_user_meta($parentId, 'cnm_is_test_fixture', '1');
    $createdUsers[] = $parentId;

    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'  => $parentId,
        'student_id' => $studentId,
        'created_at' => current_time('mysql'),
    ]);

    // Grant REFOCUS entitlements
    $entRepo = new EntitlementRepository($wpdb);
    foreach ([$studentId, $firstVisitId] as $uid) {
        $entRepo->grantEntitlement($uid, 'refocus', ['is_unlimited' => true, 'is_test_fixture' => true]);
    }

    $xpService = new XPService();
    $toolRepo  = new UniversalToolRepository($wpdb);

    // Seed Focus Blocks for populated student:
    // - Monday 2026-11-02: 30m (1800s) completed -> qualifying day
    // - Tuesday 2026-11-03: 25m (1500s) finished_early -> qualifying day
    // - Wednesday 2026-11-04 (Today): 10m (600s) completed -> other activity on today (today remains in_progress)
    $wpdb->insert($p . 'cnm_focus_sessions', [
        'student_id'                 => $studentId,
        'session_uuid'               => 'pwb_fb_mon_' . $suffix,
        'subject_label'              => 'Physics',
        'chapter_label'              => 'Electrostatics',
        'objective'                  => 'Gauss Law & Flux Derivations',
        'duration_seconds'           => 1800,
        'confirmed_duration_seconds' => 1800,
        'completion_status'          => 'completed',
        'daily_attribution_json'     => wp_json_encode(['2026-11-02' => 1800]),
        'started_at'                 => '2026-11-02 09:00:00',
        'completed_at'               => '2026-11-02 09:30:00',
    ]);
    $focusIdMon = (int) $wpdb->insert_id;

    $wpdb->insert($p . 'cnm_focus_sessions', [
        'student_id'                 => $studentId,
        'session_uuid'               => 'pwb_fb_tue_' . $suffix,
        'subject_label'              => 'Chemistry',
        'chapter_label'              => 'Thermodynamics',
        'objective'                  => 'First Law Numericals Sprint',
        'duration_seconds'           => 1500,
        'confirmed_duration_seconds' => 1500,
        'completion_status'          => 'finished_early',
        'daily_attribution_json'     => wp_json_encode(['2026-11-03' => 1500]),
        'started_at'                 => '2026-11-03 10:00:00',
        'completed_at'               => '2026-11-03 10:25:00',
    ]);

    $wpdb->insert($p . 'cnm_focus_sessions', [
        'student_id'                 => $studentId,
        'session_uuid'               => 'pwb_fb_wed_' . $suffix,
        'subject_label'              => 'Mathematics',
        'chapter_label'              => 'Calculus',
        'objective'                  => 'Definite Integrals Warmup',
        'duration_seconds'           => 600,
        'confirmed_duration_seconds' => 600,
        'completion_status'          => 'completed',
        'daily_attribution_json'     => wp_json_encode(['2026-11-04' => 600]),
        'started_at'                 => '2026-11-04 08:00:00',
        'completed_at'               => '2026-11-04 08:10:00',
    ]);

    DashboardController::recordWinEvent($studentId, [
        'event_key'          => "focus_block_session_{$studentId}_{$focusIdMon}",
        'source_tool'        => 'focus_blocks',
        'source_event'       => 'session_completed',
        'title'              => 'Focus Block Completed: Gauss Law & Flux Derivations',
        'description'        => 'Completed 30m Focus Block in Physics (Electrostatics).',
        'category'           => 'FOCUS',
        'xp_earned'          => 50,
        'occurrence_date'    => '2026-11-02',
        'evidence_reference' => "Focus Session #{$focusIdMon}",
        'metadata'           => ['session_id' => $focusIdMon, 'study_date' => '2026-11-02'],
    ]);
    $xpService->awardXP($studentId, 50, 'focus_blocks', "focus_session_{$focusIdMon}");
    $focusWinId = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT win_id FROM {$p}cnm_win_vault WHERE student_id = %d AND event_key = %s LIMIT 1",
        $studentId,
        "focus_block_session_{$studentId}_{$focusIdMon}"
    ));

    // Seed Canonical Planner & Daily Missions (`power_planner/default`):
    // - Task `t_mon_1` completed at Objective v1 ("Original Gauss Law Sheet v1", 45m manual), later edited to Objective v2 ("Edited Gauss Law Sheet v2")
    // - Task `t_tue_partial` partially completed (20m manual)
    // - Task `t_tue_blocked` blocked
    // - Task `t_tue_unfin` unfinished scheduled
    $plannerPayload = [
        'revision' => 4,
        'planner'  => [
            '2026-11-02' => [
                'blocks' => [
                    [
                        'id'                 => 't_mon_1',
                        'title'              => 'Edited Gauss Law Sheet v2',
                        'subject'            => 'Physics',
                        'chapter'            => 'Electrostatics',
                        'scheduled_date'     => '2026-11-02',
                        'duration'           => 60,
                        'status'             => 'Not Started',
                        'outcome_state'      => null,
                        'is_completed'       => false,
                        'objective_version'  => 2,
                        'completion_history' => [
                            [
                                'entry_id'                => 'cmp_t_mon_1_v1',
                                'action'                  => 'completed',
                                'objective_version'       => 1,
                                'study_date'              => '2026-11-02',
                                'scheduled_date'          => '2026-11-02',
                                'recorded_at'             => '2026-11-02T11:15:00+05:30',
                                'timestamp'               => '2026-11-02 11:15:00',
                                'manual_reported_minutes' => 45,
                                'completion_valid'        => true,
                                'outcome'                 => 'Completed all 18 Gauss law problems with surface diagrams and verified boundary conditions across non-uniform charge distributions.',
                                'completion_evidence'     => [
                                    'id'                      => 't_mon_1',
                                    'task_id'                 => 't_mon_1',
                                    'objective_version'       => 1,
                                    'title'                   => 'Original Gauss Law Sheet v1',
                                    'subject'                 => 'Physics',
                                    'chapter'                 => 'Electrostatics',
                                    'study_date'              => '2026-11-02',
                                    'scheduled_date'          => '2026-11-02',
                                    'completed_at'            => '2026-11-02 11:15:00',
                                    'recorded_at'             => '2026-11-02T11:15:00+05:30',
                                    'manual_reported_minutes' => 45,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            '2026-11-03' => [
                'blocks' => [
                    [
                        'id'                 => 't_tue_partial',
                        'title'              => 'Thermodynamics Problem Set A',
                        'subject'            => 'Chemistry',
                        'chapter'            => 'Thermodynamics',
                        'scheduled_date'     => '2026-11-03',
                        'duration'           => 45,
                        'status'             => 'Partially Completed',
                        'outcome_state'      => 'partial',
                        'last_outcome_date'  => '2026-11-03',
                        'is_completed'       => false,
                        'objective_version'  => 1,
                        'updated_at'         => '2026-11-03 19:00:00',
                        'completion_history' => [
                            [
                                'entry_id'                => 'part_t_tue_1',
                                'action'                  => 'partial',
                                'objective_version'       => 1,
                                'study_date'              => '2026-11-03',
                                'scheduled_date'          => '2026-11-03',
                                'recorded_at'             => '2026-11-03T19:00:00+05:30',
                                'timestamp'               => '2026-11-03 19:00:00',
                                'manual_reported_minutes' => 20,
                                'outcome'                 => 'Completed first 12 adiabatic expansion problems; remaining 8 isothermal cycle questions scheduled for follow-up block.',
                            ],
                        ],
                    ],
                    [
                        'id'                => 't_tue_blocked',
                        'title'             => 'Ionic Equilibrium Advanced Sheet',
                        'subject'           => 'Chemistry',
                        'chapter'           => 'Equilibrium',
                        'scheduled_date'    => '2026-11-03',
                        'duration'          => 60,
                        'status'            => 'Blocked',
                        'outcome_state'     => 'blocked',
                        'last_outcome_date' => '2026-11-03',
                        'blocked_reason'    => 'Confused by buffer capacity sign convention',
                        'next_step'         => 'Review Henderson-Hasselbalch derivation first',
                        'is_completed'      => false,
                        'objective_version' => 1,
                        'updated_at'        => '2026-11-03 20:00:00',
                    ],
                    [
                        'id'                => 't_tue_unfin',
                        'title'             => 'Coordinate Geometry Revision',
                        'subject'           => 'Mathematics',
                        'chapter'           => 'Conic Sections',
                        'scheduled_date'    => '2026-11-03',
                        'duration'          => 40,
                        'status'            => 'Not Started',
                        'outcome_state'     => null,
                        'is_completed'      => false,
                        'objective_version' => 1,
                    ],
                ],
            ],
        ],
    ];
    $toolRepo->saveState($studentId, 'power_planner', 'default', $plannerPayload, 'active');

    DashboardController::recordWinEvent($studentId, [
        'event_key'          => "mission_{$studentId}_t_mon_1_v1",
        'source_tool'        => 'daily_missions',
        'source_event'       => 'mission_completed',
        'title'              => 'Daily Mission Completed: Original Gauss Law Sheet v1',
        'description'        => 'Completed Physics mission on 2026-11-02 (Objective v1).',
        'category'           => 'EXECUTION',
        'xp_earned'          => 25,
        'occurrence_date'    => '2026-11-02',
        'evidence_reference' => 'Daily Mission · t_mon_1 · Objective v1',
        'metadata'           => [
            'task_id'           => 't_mon_1',
            'objective_version' => 1,
            'study_date'        => '2026-11-02',
            'original_title'    => 'Original Gauss Law Sheet v1',
        ],
    ]);
    $xpService->awardXP($studentId, 25, 'daily_missions', 'mission_complete_t_mon_1_v1');
    // Reverse the mission XP so we can also verify reward_reversed in the browser
    $xpService->reverseTransaction($studentId, 'daily_missions', 'mission_complete_t_mon_1_v1', 'Task reopened and objective updated to v2');
    $missionWinId = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT win_id FROM {$p}cnm_win_vault WHERE student_id = %d AND event_key = %s LIMIT 1",
        $studentId,
        "mission_{$studentId}_t_mon_1_v1"
    ));

    // Seed Checkpoint Attempt & Practice Events (2/3 independent, 2 assisted, 1 solution viewed)
    $chkId = 9201;
    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'       => 'pwb_att_' . $suffix,
        'action_id'          => 'pwb_act_' . $suffix,
        'checkpoint_id'      => $chkId,
        'lesson_id'          => 1,
        'student_id'         => $studentId,
        'attempt_number'     => 1,
        'status'             => 'completed',
        'checkpoint_version' => 1,
        'score_percentage'   => 60.0,
        'score_obtained'     => 3.0,
        'total_questions'    => 5,
        'correct_count'      => 3,
        'incorrect_count'    => 2,
        'unattempted_count'  => 0,
        'detailed_results'   => wp_json_encode([
            ['question_id' => 2001, 'is_correct' => true,  'status' => 'correct'],
            ['question_id' => 2002, 'is_correct' => true,  'status' => 'correct'],
            ['question_id' => 2003, 'is_correct' => false, 'status' => 'incorrect'],
            ['question_id' => 2004, 'is_correct' => true,  'status' => 'correct'],
            ['question_id' => 2005, 'is_correct' => false, 'status' => 'incorrect'],
        ]),
        'created_at'         => '2026-11-02 14:40:00',
        'updated_at'         => '2026-11-02 15:00:00',
        'submitted_at'       => '2026-11-02 15:00:00',
    ]);
    $attemptId = (int) $wpdb->insert_id;

    $practiceEventRows = [
        ['question_id' => 2001, 'event_type' => 'first_answer',    'choice_id' => 'A'],
        ['question_id' => 2002, 'event_type' => 'first_answer',    'choice_id' => 'B'],
        ['question_id' => 2003, 'event_type' => 'first_answer',    'choice_id' => 'C'],
        ['question_id' => 2004, 'event_type' => 'hint_viewed',     'choice_id' => null],
        ['question_id' => 2004, 'event_type' => 'first_answer',    'choice_id' => 'A'],
        ['question_id' => 2005, 'event_type' => 'hint_viewed',     'choice_id' => null],
        ['question_id' => 2005, 'event_type' => 'solution_viewed', 'choice_id' => null],
        ['question_id' => 2005, 'event_type' => 'first_answer',    'choice_id' => 'D'],
    ];
    foreach ($practiceEventRows as $idx => $pe) {
        $wpdb->insert($p . 'cnm_practice_events', [
            'student_id'       => $studentId,
            'lesson_id'        => 1,
            'checkpoint_id'    => $chkId,
            'attempt_number'   => 1,
            'question_id'      => $pe['question_id'],
            'event_type'       => $pe['event_type'],
            'choice_id'        => $pe['choice_id'],
            'bypassed_attempt' => 0,
            'action_id'        => "pwb_pe_{$suffix}_{$idx}",
            'created_at'       => '2026-11-02 14:50:00',
        ]);
    }

    // Seed Mock Autopsy, Weekly Review, Strategy Session Trial, Rank Snapshot
    $autopsyUid = 'pwb_aut_' . $suffix;
    $wpdb->insert($p . 'cnm_mock_autopsies', [
        'autopsy_uid'               => $autopsyUid,
        'student_id'                => $studentId,
        'score_id'                  => 0,
        'status'                    => 'completed',
        'notes'                     => 'Reviewed Electrostatics checkpoint errors',
        'version'                   => 1,
        'source_type'               => 'checkpoint',
        'checkpoint_attempt_id'     => $attemptId,
        'current_step'              => 4,
        'selected_corrections_json' => wp_json_encode([['question_id' => 2003, 'action' => 'Re-derive flux']]),
        'reviewed_at'               => '2026-11-02 16:30:00',
        'is_test_fixture'           => 1,
        'created_at'                => '2026-11-02 16:00:00',
        'updated_at'                => '2026-11-02 16:30:00',
    ]);

    $wpdb->insert($p . 'cnm_weekly_reviews', [
        'student_id'               => $studentId,
        'week_key'                 => '2026-W44',
        'week_start_date'          => '2026-10-26',
        'week_end_date'            => '2026-11-01',
        'review_status'            => 'completed',
        'applied_adjustments_json' => wp_json_encode([['type' => 'rebalance', 'subject' => 'Chemistry']]),
        'completed_at'             => '2026-11-02 20:00:00',
        'created_at'               => '2026-11-02 19:45:00',
        'updated_at'               => '2026-11-02 20:00:00',
    ]);

    $wpdb->insert($p . 'cnm_strategy_applications', [
        'application_uid'           => 'pwb_strat_' . $suffix,
        'student_id'                => $studentId,
        'session_id'                => 101,
        'lesson_id'                 => 101,
        'session_title_snapshot'    => 'Two-Pass Numerical Triage',
        'method_title'              => 'Two-Pass Triage Protocol',
        'chosen_action_text'        => 'Mark multi-concept questions for pass 2 after 90 seconds',
        'exercise_status'           => 'saved',
        'application_status'        => 'followed_up',
        'is_student_reported_trial' => 1,
        'tried_reported_at'         => '2026-11-03 11:00:00',
        'follow_up_recorded_at'     => '2026-11-03 17:00:00',
        'feedback_outcome'          => 'helped',
        'follow_up_change_note'     => 'Saved 8 minutes on Thermodynamics set',
        'target_date'               => '2026-11-03',
        'explicit_target_date'      => '2026-11-03',
        'created_at'                => '2026-11-02 21:00:00',
        'updated_at'                => '2026-11-03 17:00:00',
    ]);

    $toolRepo->saveState($studentId, 'rank_snapshot', 'default', [
        'rating_history' => [
            [
                'topic_key'      => 'electrostatics',
                'title'          => 'Electrostatics',
                'subject'        => 'Physics',
                'previous_grade' => 'C',
                'current_grade'  => 'B',
                'updated_at'     => '2026-11-03 18:00:00',
            ],
        ],
    ], 'active');

    pwbOk(
        $studentId > 0 && $firstVisitId > 0 && $parentId > 0 && $focusWinId > 0 && $missionWinId > 0,
        "Seeded disposable populated student #{$studentId}, first-visit student #{$firstVisitId}, parent #{$parentId}, Focus Win #{$focusWinId}, and Mission Win #{$missionWinId}"
    );

    $studentCookie    = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    $firstVisitCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($firstVisitId, time() + 3600, 'logged_in');
    $parentCookie     = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');

    $artifactDir = !empty($cliOpts['artifact-dir'])
        ? (string) $cliOpts['artifact-dir']
        : 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/evidence/progress_wins_v1';

    $jsScript = __DIR__ . '/RefocusProgressWinsBrowserTest.js';
    $phpExe   = PHP_BINARY;
    $phpIni   = php_ini_loaded_file() ?: '';

    $cmd = 'node "' . $jsScript . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --first-visit-cookie "' . $firstVisitCookie . '"'
        . ' --parent-cookie "' . $parentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --focus-win-id "' . $focusWinId . '"'
        . ' --mission-win-id "' . $missionWinId . '"'
        . ' --php-exe "' . $phpExe . '"'
        . ' --php-ini "' . $phpIni . '"'
        . ' --runner-php "' . __FILE__ . '"'
        . ' --artifact-dir "' . $artifactDir . '"';

    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDev, 'r'],
        1 => ['file', $childStdoutFile, 'wb'],
        2 => ['file', $childStderrFile, 'wb'],
    ];

    $process = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('FATAL: Failed to launch node RefocusProgressWinsBrowserTest.js');
    }

    $startTime = microtime(true);
    $maxExecutionSeconds = 88;
    $timedOut = false;

    while (true) {
        $status = proc_get_status($process);
        if (!$status['running']) {
            $exitCode = (int) $status['exitcode'];
            break;
        }
        if ((microtime(true) - $startTime) > $maxExecutionSeconds) {
            $timedOut = true;
            $pid = (int) $status['pid'];
            if (PHP_OS_FAMILY === 'Windows' && $pid > 0) {
                @exec("taskkill /PID {$pid} /T /F 2>&1");
            } else {
                @proc_terminate($process, 9);
            }
            $exitCode = 124;
            break;
        }
        usleep(120000);
    }
    @proc_close($process);
    $elapsedSec = round(microtime(true) - $startTime, 2);

    if (is_file($childStdoutFile)) {
        fwrite(STDOUT, (string) file_get_contents($childStdoutFile));
    }
    if (is_file($childStderrFile)) {
        $errTxt = trim((string) file_get_contents($childStderrFile));
        if ($errTxt !== '') {
            fwrite(STDERR, $errTxt . PHP_EOL);
        }
    }

    pwbOk(
        !$timedOut && $exitCode === 0,
        "Headless Chrome Progress & Wins v1 desktop (1440x900) & mobile (390x844) journey completed cleanly in {$elapsedSec}s (exit_code={$exitCode}, limit=88s)"
    );

    // Verify net XP remained 50 (personal wins, favourites, and private notes earned 0 XP)
    $netXpAfter = $xpService->getTotalXP($studentId);
    pwbOk(
        $netXpAfter === 50,
        "Post-browser XP ledger check: Student net XP remained 50 (0 XP awarded for personal wins, favourites, or private notes)"
    );
} finally {
    if (is_string($childStdoutFile) && is_file($childStdoutFile)) {
        @unlink($childStdoutFile);
    }
    if (is_string($childStderrFile) && is_file($childStderrFile)) {
        @unlink($childStderrFile);
    }
    foreach ($createdUsers as $uid) {
        pwbCleanupUser($wpdb, $p, (int) $uid);
    }
}

// Post-Cleanup Protected Historical DB Invariants
$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

pwbOk(
    $s96ScoreAfter
    && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01
    && $s96ToolsAfter === 17
    && !empty($s95Row24After)
    && $s95Row24After['updated_at'] === $s95Row24Before['updated_at']
    && $s95Row24After['data'] === $s95Row24Before['data']
    && $rev336After === 2,
    'Post-cleanup protected historical DB invariants verified 100% intact'
);

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  SUMMARY: {$passed} passed, {$failed} failed" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit(($failed > 0 || $exitCode !== 0) ? 1 : 0);
