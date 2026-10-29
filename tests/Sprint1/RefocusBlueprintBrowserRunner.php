<?php
declare(strict_types=1);

/**
 * REFOCUS 90-Day Blueprint v1 — Bounded Real Headless Chrome Browser E2E Runner
 *
 * Also supports fast CLI helper actions invoked mid-journey by RefocusBlueprintBrowserTest.js:
 *   php RefocusBlueprintBrowserRunner.php --helper-action=arm_fail --student-id=123 --operation=write --count=1
 *   php RefocusBlueprintBrowserRunner.php --helper-action=complete_all_ratings --student-id=123 --subtopic-id=456
 *
 * Verifies on real headless Chrome (Desktop 1366x900 & Mobile 390x844):
 * 1. Upstream navigation from REFOCUS Home (/dashboard/refocus) -> /dashboard/refocus/blueprint
 * 2. Established REFOCUS rail/drawer with ONLY 90-Day Blueprint active, navy-and-gold theme, >= 44px touch targets,
 *    visible keyboard focus, and zero horizontal overflow on Desktop & Mobile (390px)
 * 3. Provisional state with partial ratings, honest partial A ("Partly rated (A so far)"), real RECONNECT lesson link
 *    (?return_to=blueprint) + honest missing-lesson gap, pending milestone criteria with document/empty-circle icons
 *    (zero checked icons), exact capacity bar width matching numbers, and unassigned mentor with independent Plan this week
 * 4. Mobile 390px priority order (Current phase -> Next milestone -> Plan this week -> Collapsed accordions) and
 *    stacked milestone criterion text above status pill
 * 5. Save failure (HTTP 503) preserving user-scoped unsaved recovery draft (cnm_bp_recovery_v1_u{id}) + Retry save + reload persistence
 * 6. Editable phase priorities & milestone criteria + non-mutating Preview proposed changes + Shortened 45-day exam horizon
 * 7. Non-auto-scheduling "Plan this week" modal, explicit selective apply to Weekly Planner, Established state, and downstream Weekly Planner handoff
 * 8. Linked Parent read-only view (/dashboard/refocus/blueprint?student_id=...) stripping edit controls and private mentor guidance
 * 9. Guaranteed fixture cleanup & protected historical DB invariant re-verification
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Services\Refocus\RankSnapshotService;
use CNM\Dashboard\App\Services\Refocus\RefocusHomeService;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\BlueprintReadModelService;
use CNM\Dashboard\Services\ChapterPriorityEngine;

// -----------------------------------------------------------------------------
// Fast Helper Sub-Mode (invoked by Node during live browser failure/state steps)
// -----------------------------------------------------------------------------
$cliOpts = getopt('', ['helper-action::', 'student-id::', 'operation::', 'count::', 'subtopic-id::']);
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
        set_transient('cnm_test_bp_fail_' . $sid, [
            'operation' => $op,
            'source'    => 'blueprint_write',
            'remaining' => $cnt,
            'message'   => 'Simulated temporary Blueprint database save outage.',
        ], 120);
        echo wp_json_encode(['armed' => true, 'student_id' => $sid, 'operation' => $op, 'remaining' => $cnt]);
        exit(0);
    }

    if ($act === 'complete_all_ratings') {
        $subId = (int) ($cliOpts['subtopic-id'] ?? 0);
        $rsSvc = Container::getInstance()->make(RankSnapshotService::class);
        if ($subId > 0) {
            $rsSvc->rateItem($sid, [
                'action_id'  => 'helper_sub_' . uniqid('', true),
                'item_scope' => 'subtopic',
                'item_id'    => (string) $subId,
                'rating'     => 'A',
            ]);
        }
        $toolRepo = Container::getInstance()->make(UniversalToolRepository::class);
        $curState = $toolRepo->getCurrentState($sid, 'rank_snapshot', 'default');
        $decoded  = ($curState && is_array($curState->data_decoded)) ? $curState->data_decoded : [];
        if (!isset($decoded['grades']) || !is_array($decoded['grades'])) {
            $decoded['grades'] = [];
        }
        $master = ChapterPriorityEngine::getMasterChaptersList()['Class 11'] ?? [];
        foreach (['Physics', 'Chemistry', 'Mathematics'] as $subj) {
            foreach (($master[$subj] ?? []) as $cName) {
                $cid = md5("Class 11_{$subj}_{$cName}");
                if (empty($decoded['grades'][$cid])) {
                    $decoded['grades'][$cid] = 'A';
                }
            }
        }
        $toolRepo->saveState($sid, 'rank_snapshot', 'default', $decoded);
        echo wp_json_encode(['completed_ratings' => true, 'student_id' => $sid]);
        exit(0);
    }

    fwrite(STDERR, "Unknown helper-action: {$act}\n");
    exit(1);
}

global $wpdb;
$p = $wpdb->prefix;
$passed = 0;
$failed = 0;

function bpbOk(bool $cond, string $msg): void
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
echo "  REFOCUS 90-DAY BLUEPRINT V1 REAL HEADLESS CHROME VERIFICATION" . PHP_EOL;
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
bpbOk(true, 'Pre-test invariants verified (Student 96 score 167 = 175.00, 17 tool states & Row #60; Student 95 row 24; Founder review 336/337)');

$container   = Container::getInstance();
$courseRepo  = $container->make(CourseRepository::class);
$entRepo     = $container->make(EntitlementRepository::class);
$toolRepo    = $container->make(UniversalToolRepository::class);
$rsService   = $container->make(RankSnapshotService::class);
$homeService = $container->make(RefocusHomeService::class);
$bpService   = $container->make(BlueprintReadModelService::class);

$suffix = substr(md5(uniqid('bpb_', true)), 0, 8);
$createdUsers = [];
$createdTopicIds = [];
$createdSubTopicIds = [];
$createdCourseIds = [];
$createdLessonIds = [];
$exitCode = 0;

function bpbCreateUser(string $prefix, string $role, string $suffix, array &$registry): int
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

function bpbCleanupUser(wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0) {
        return;
    }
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
$childStdoutFile = $logDir . DIRECTORY_SEPARATOR . "refocus_bp_v1_browser_child_{$suffix}.stdout.log";
$childStderrFile = $logDir . DIRECTORY_SEPARATOR . "refocus_bp_v1_browser_child_{$suffix}.stderr.log";
@unlink($childStdoutFile);
@unlink($childStderrFile);

try {
    // -------------------------------------------------------------------------
    // STEP 2: Seed Disposable Blueprint v1 Browser Fixtures
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 2: Seed Disposable Blueprint v1 Browser Fixtures ---" . PHP_EOL;
    $studentId = bpbCreateUser('bpb_stu', 'student', $suffix, $createdUsers);
    $parentId  = bpbCreateUser('bpb_par', 'parent', $suffix, $createdUsers);

    wp_update_user(['ID' => $studentId, 'display_name' => 'Aarav Mehta']);
    wp_update_user(['ID' => $parentId, 'display_name' => 'Rajesh Mehta']);

    update_user_meta($studentId, 'cnm_target_exam', 'JEE');
    update_user_meta($studentId, 'cnm_class', 'Class 11');
    update_user_meta($studentId, 'cnm_academic_class', '11');
    $entRepo->grantEntitlement($studentId, 'refocus', ['source' => 'bpb_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'bpb_test', 'is_unlimited' => true]);
    update_user_meta($studentId, 'cnm_student_entitlements', ['REFOCUS', 'RECONNECT']);

    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $parentId,
        'student_id'        => $studentId,
        'relationship_type' => 'parent',
        'share_token'       => 'bpb_tok_' . $suffix,
        'created_at'        => current_time('mysql'),
    ]);

    // Author disposable (`is_test_fixture = 1`) subtopics for Rotational Motion, Gravitation, and Motion in a Straight Line
    $chapRot  = md5('Class 11_Physics_08 Rotational Motion');
    $chapGrav = md5('Class 11_Physics_09 Gravitation');
    $chapKin  = md5('Class 11_Physics_02 Motion in a Straight Line');
    $chapChem = md5('Class 11_Chemistry_04 Chemical Bonding and Molecular Structure');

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
    $kinUnratedSubId = (int) $kinAuthored['subtopics'][1]['sub_topic_id'];

    // Author a real disposable published RECONNECT lesson + prerequisite link for 08 Rotational Motion
    // (while leaving 09 Gravitation without a lesson so BOTH real lesson link AND missing-lesson gap appear honestly!)
    $hasCourseFixtureCol = (bool) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'is_test_fixture'",
        $p . 'cnm_courses'
    ));
    $courseInsert = [
        'title'        => 'Fixture Mechanics ' . $suffix,
        'slug'         => 'fixture-mechanics-' . $suffix,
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
    $rotConceptLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $rotConceptLessonId;
    update_option("cnm_lesson_meta_{$rotConceptLessonId}", [
        'subject_id' => 2,
        'topic_id'   => (int) $rotAuthored['topic_id'],
    ], false);

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'  => $fixtureCourseId,
        'title'      => 'Rigid Body Rolling Dynamics',
        'slug'       => 'rigid-body-rolling-dynamics-' . $suffix,
        'status'     => 'published',
        'sort_order' => 2,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    $rotDownstreamLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $rotDownstreamLessonId;
    update_option("cnm_lesson_meta_{$rotDownstreamLessonId}", [
        'subject_id'               => 2,
        'linked_concept_lesson_id' => $rotConceptLessonId,
    ], false);

    // Seed Rank Snapshot ratings via canonical RankSnapshotService:
    // - Rotational Motion: Sub1 = C, Sub2 = B (effective C)
    // - Gravitation: Sub1 = A, Sub2 = N/A (effective N/A — reserved untouched slot)
    // - Motion in a Straight Line: Sub1 = A, Sub2 = Unrated (partial A — never false B!)
    // - Chemical Bonding: chapter B
    wp_set_current_user($studentId);
    $rsService->rateItem($studentId, [
        'action_id'  => 'bpb_r1_' . $suffix,
        'item_scope' => 'subtopic',
        'item_id'    => (string) $rotAuthored['subtopics'][0]['sub_topic_id'],
        'rating'     => 'C',
    ]);
    $rsService->rateItem($studentId, [
        'action_id'  => 'bpb_r2_' . $suffix,
        'item_scope' => 'subtopic',
        'item_id'    => (string) $rotAuthored['subtopics'][1]['sub_topic_id'],
        'rating'     => 'B',
    ]);
    $rsService->rateItem($studentId, [
        'action_id'  => 'bpb_r3_' . $suffix,
        'item_scope' => 'subtopic',
        'item_id'    => (string) $gravAuthored['subtopics'][0]['sub_topic_id'],
        'rating'     => 'A',
    ]);
    $rsService->rateItem($studentId, [
        'action_id'  => 'bpb_r4_' . $suffix,
        'item_scope' => 'subtopic',
        'item_id'    => (string) $gravAuthored['subtopics'][1]['sub_topic_id'],
        'rating'     => 'N/A',
    ]);
    $rsService->rateItem($studentId, [
        'action_id'  => 'bpb_r5_' . $suffix,
        'item_scope' => 'subtopic',
        'item_id'    => (string) $kinAuthored['subtopics'][0]['sub_topic_id'],
        'rating'     => 'A',
    ]);
    $rsService->rateItem($studentId, [
        'action_id'  => 'bpb_r6_' . $suffix,
        'item_scope' => 'chapter',
        'item_id'    => $chapChem,
        'rating'     => 'B',
    ]);

    // Seed power_planner with 1 manual commitment today (45m) + 18h/wk availability + 1 unfinished past Blueprint block
    $nowIst = new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata'));
    $todayStr = $nowIst->format('Y-m-d');
    $yesterdayStr = $nowIst->modify('-1 day')->format('Y-m-d');
    $shortExamDate = $nowIst->modify('+45 days')->format('Y-m-d');

    $toolRepo->saveState($studentId, 'power_planner', 'default', [
        'revision'    => 1,
        'assumptions' => [
            'weekly_availability_hours' => 18.0,
        ],
        'roadmap'     => [
            'goal'       => 'Strengthen Physics & Chemistry problem solving',
            'priorities' => [['id' => 'p1', 'title' => 'Rotational Mechanics']],
        ],
        'planner'     => [
            $yesterdayStr => [
                'blocks' => [
                    [
                        'id'                => 'bpb_past_bp_1',
                        'blueprint_task_id' => 'bp_past_task_1',
                        'origin'            => 'blueprint',
                        'source'            => 'blueprint',
                        'title'             => 'Unfinished Yesterday Rotational Drill',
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
                        'id'                   => 'bpb_manual_today_1',
                        'title'                => 'School Coaching Doubt Sheet',
                        'subject'              => 'Mathematics',
                        'chapter'              => '05 Complex Numbers',
                        'task_type'            => 'Practice',
                        'duration'             => 45,
                        'completion_criterion' => 'Finish 8 coaching problems.',
                        'status'               => 'Not Started',
                        'is_completed'         => false,
                    ],
                ],
            ],
        ],
    ]);

    bpbOk(true, "Seeded disposable Blueprint v1 browser fixtures (Student #{$studentId}, Linked Parent #{$parentId}, Lesson #{$rotConceptLessonId})");

    // -------------------------------------------------------------------------
    // STEP 3: Launch Bounded Headless Chrome Journey
    // -------------------------------------------------------------------------
    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    $parentCookie  = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');
    $jsScript      = __DIR__ . '/RefocusBlueprintBrowserTest.js';
    $artifactDir   = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/blueprint_v1_evidence';
    $phpExe        = PHP_BINARY;
    $phpIni        = php_ini_loaded_file() ?: '';

    $cmd = 'node "' . $jsScript . '"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --parent-cookie "' . $parentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --lesson-id "' . $rotConceptLessonId . '"'
        . ' --unrated-subtopic-id "' . $kinUnratedSubId . '"'
        . ' --short-exam-date "' . $shortExamDate . '"'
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
        throw new RuntimeException('FATAL: Failed to launch node RefocusBlueprintBrowserTest.js');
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
            fwrite(STDERR, PHP_EOL . "FATAL: RefocusBlueprintBrowserTest.js exceeded {$maxExecutionSeconds}s deadline. Killing PID {$pid} tree..." . PHP_EOL);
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

    bpbOk(!$timedOut && $exitCode === 0, "Headless Chrome browser journey completed cleanly (exit_code={$exitCode})");

    // -------------------------------------------------------------------------
    // STEP 4: Post-Browser Canonical State & Screenshot Verification
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 4: Post-Browser Canonical State & Screenshot Verification ---" . PHP_EOL;

    $finalBpState = $bpService->loadSavedBlueprintState($studentId);
    bpbOk(
        is_array($finalBpState)
        && ($finalBpState['status'] ?? '') === 'active'
        && count($finalBpState['published_info']['published_task_ids'] ?? []) === 2,
        'Live browser selective publish persisted active status and exact 2 selected published_task_ids in canonical blueprint state'
    );

    $finalPlanner = $toolRepo->getCurrentState($studentId, 'power_planner', 'default');
    $pDecoded = $finalPlanner ? $finalPlanner->data_decoded : [];
    $preservedManual = false;
    $syncedBpBlocks = 0;
    foreach (($pDecoded['planner'] ?? []) as $dKey => $dObj) {
        foreach (($dObj['blocks'] ?? []) as $blk) {
            if (($blk['id'] ?? '') === 'bpb_manual_today_1') {
                $preservedManual = true;
            }
            if ($dKey >= $todayStr && (($blk['origin'] ?? '') === 'blueprint' || !empty($blk['blueprint_task_id']))) {
                $syncedBpBlocks++;
            }
        }
    }
    bpbOk(
        !empty($pDecoded['roadmap']['priorities'])
        && $preservedManual
        && $syncedBpBlocks === 2,
        "Live browser selective publish preserved existing roadmap & manual commitment while adding ONLY the 2 selected Blueprint tasks (actual={$syncedBpBlocks})"
    );

    wp_set_current_user($studentId);
    $finalHomeVm = $homeService->getHomeViewModel($studentId);
    bpbOk(
        in_array($finalHomeVm['home_state'] ?? '', ['state_a_today_active', 'state_d_no_mission_today'], true)
        && (int) ($finalHomeVm['weekly_summary']['planned_minutes'] ?? 0) > 45,
        'REFOCUS Home reflects the browser-applied Blueprint tasks in its live weekly summary (' . ($finalHomeVm['weekly_summary']['planned_minutes'] ?? 0) . ' min planned)'
    );

    $requiredShots = [
        'blueprint_v1_provisional_desktop.png',
        'blueprint_v1_provisional_mobile.png',
        'blueprint_v1_save_failure_recovery_desktop.png',
        'blueprint_v1_save_failure_recovery_mobile.png',
        'blueprint_v1_shortened_horizon_desktop.png',
        'blueprint_v1_plan_this_week_desktop.png',
        'blueprint_v1_established_desktop.png',
        'blueprint_v1_established_mobile.png',
        'blueprint_v1_downstream_weekly_planner_desktop.png',
        'blueprint_v1_parent_readonly_desktop.png',
    ];
    foreach ($requiredShots as $shotName) {
        $shotPath = $artifactDir . '/' . $shotName;
        $exists = is_file($shotPath) && filesize($shotPath) > 5000;
        bpbOk($exists, "Captured screenshot {$shotName} (" . ($exists ? filesize($shotPath) : 0) . " bytes)");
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
            bpbCleanupUser($wpdb, $p, (int) $uid);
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

bpbOk($s96ScoreAfter && (float) $s96ScoreAfter['score_obtained'] === 175.00, 'Student 96 score_id 167 = 175.00 preserved');
bpbOk((int) $s96ToolsAfter === 17, 'Student 96 universal tool states count (17) preserved');
bpbOk(($s96Row60After['data'] ?? '') === ($s96Row60Before['data'] ?? ''), 'Student 96 Row #60 rank_snapshot preserved untouched');
bpbOk(($s95Row24After['updated_at'] ?? '') === ($s95Row24Before['updated_at'] ?? ''), 'Student 95 row 24 updated_at preserved untouched');
bpbOk($rev336After === 2, 'Founder review history rows 336 & 337 preserved untouched');

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  SUMMARY: {$passed} passed, {$failed} failed" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit(($failed > 0 || $exitCode !== 0) ? 1 : 0);
