<?php
declare(strict_types=1);

/**
 * REFOCUS Home (Overview) — Bounded Real Headless Chrome Browser Runner
 *
 * 1. Verifies protected academic database invariants before execution.
 * 2. Seeds disposable fixture students for:
 *    - State B (First visit)
 *    - State C (Setup in progress with required-subtopic partial chapter + explicit N/A)
 *    - State A (Returning student with accessible RECONNECT lesson, C rating + linked practice lesson +
 *      cited JEE weightage, 12h planned / 15h available, published REFOCUS strategy session, 3-day streak + Assessed win)
 *    - Edge / Recovery student (armed 503 failure -> bounded retry recovery -> 155-char external-study task + 18h/15h overloaded week)
 * 3. Launches RefocusHomeBrowserTest.js with direct-to-file stdout/stderr descriptors, bypass_shell=true,
 *    and a 300-second outer hard deadline (inner deadline 240s), capturing all 6 required desktop & mobile screenshots.
 * 4. Verifies zero DB mutations occurred for the First-Visit student and that opening Lesson Player / Focus Block
 *    setup did NOT auto-complete the Returning Student's canonical planner task.
 * 5. Guarantees complete disposable fixture cleanup in `finally` and re-verifies all 4 protected DB invariants.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Database\IdentityRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\LiveSessionRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\Onboarding\OnboardingJourneyService;

global $wpdb;
$p = $wpdb->prefix;
$passed = 0;
$failed = 0;

function rhbOk(bool $cond, string $msg): void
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
echo "  REFOCUS HOME (OVERVIEW) REAL HEADLESS CHROME BROWSER VERIFICATION" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// STEP 1: Pre-Test Protected Academic Invariants
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 1: Pre-Test Protected Academic Invariants ---" . PHP_EOL;
$s96ScoreBefore = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

if (!$s96ScoreBefore || (float) $s96ScoreBefore['score_obtained'] !== 175.00 || $s96ToolsBefore !== 17 || empty($s95Row24Before) || $rev336Before !== 2) {
    fwrite(STDERR, "FATAL: Pre-test database invariant check failed. Aborting." . PHP_EOL);
    exit(1);
}
rhbOk(true, 'Pre-test invariants verified (Student 96 score 167 = 175.00, 17 tool states; Student 95 row 24; Founder review 336/337)');

$container    = Container::getInstance();
$courseRepo   = $container->make(CourseRepository::class);
$entRepo      = $container->make(EntitlementRepository::class);
$toolRepo     = $container->make(UniversalToolRepository::class);
$onbService   = $container->make(OnboardingJourneyService::class);
$liveSessRepo = new LiveSessionRepository();

$suffix = substr(md5(uniqid('rhb_', true)), 0, 8);
$createdUsers = [];
$createdCourses = [];
$createdLiveSessionIds = [];
$createdWinIds = [];
$createdFocusSessionIds = [];
$exitCode = 0;

function rhbCreateUser(string $prefix, string $role, string $suffix, array &$registry): int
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

function rhbCleanupUser(wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0) {
        return;
    }
    delete_transient('cnm_test_rh_fail_' . $uid);
    foreach ([
        'cnm_mentor_review_feedback',
        'cnm_mentor_shared_reviews',
        'cnm_universal_tool_states',
        'cnm_universal_tool_history',
        'cnm_entitlements',
        'cnm_staff_tasks',
        'cnm_onboarding_checklists',
        'cnm_onboarding_events',
        'cnm_learning_ledger',
        'cnm_streaks',
        'cnm_daily_missions',
        'cnm_win_vault',
        'cnm_focus_sessions',
        'cnm_test_scores',
    ] as $tbl) {
        $fullTbl = $p . $tbl;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTbl)) === $fullTbl) {
            $wpdb->delete($fullTbl, ['student_id' => $uid]);
        }
    }
    foreach (['cnm_mentor_review_feedback', 'cnm_mentor_shared_reviews'] as $mtbl) {
        $fullTbl = $p . $mtbl;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTbl)) === $fullTbl) {
            $wpdb->delete($fullTbl, ['mentor_id' => $uid]);
        }
    }
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_identities')) === $p . 'cnm_identities') {
        $wpdb->delete($p . 'cnm_identities', ['wp_user_id' => $uid]);
    }
    wp_delete_user($uid);
}

$logDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'scratch';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0777, true);
}
$childStdoutFile = $logDir . DIRECTORY_SEPARATOR . "refocus_home_browser_child_{$suffix}.stdout.log";
$childStderrFile = $logDir . DIRECTORY_SEPARATOR . "refocus_home_browser_child_{$suffix}.stderr.log";
@unlink($childStdoutFile);
@unlink($childStderrFile);

try {
    // -------------------------------------------------------------------------
    // STEP 2: Seed Disposable Browser Fixtures
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 2: Seed Disposable REFOCUS Home Fixtures ---" . PHP_EOL;
    $adminId            = rhbCreateUser('rhb_adm', 'administrator', $suffix, $createdUsers);
    $mentorId           = rhbCreateUser('rhb_men', 'mentor', $suffix, $createdUsers);
    $studentFirstId     = rhbCreateUser('rhb_first', 'student', $suffix, $createdUsers);
    $studentSetupId     = rhbCreateUser('rhb_setup', 'student', $suffix, $createdUsers);
    $studentReturningId = rhbCreateUser('rhb_ret', 'student', $suffix, $createdUsers);
    $studentEdgeId      = rhbCreateUser('rhb_edge', 'student', $suffix, $createdUsers);

    wp_update_user(['ID' => $mentorId, 'display_name' => 'Dr. Vikram Sethi']);
    wp_update_user(['ID' => $studentFirstId, 'display_name' => 'Ananya Sharma']);
    wp_update_user(['ID' => $studentSetupId, 'display_name' => 'Devansh Kulkarni']);
    wp_update_user(['ID' => $studentReturningId, 'display_name' => 'Aarav Mehta']);
    wp_update_user(['ID' => $studentEdgeId, 'display_name' => 'Rohan Deshmukh']);

    foreach ([$studentFirstId, $studentSetupId, $studentReturningId, $studentEdgeId] as $sid) {
        update_user_meta($sid, 'cnm_target_exam', 'JEE Main');
        update_user_meta($sid, 'cnm_academic_class', '11');
        $entRepo->grantEntitlement($sid, 'refocus', ['source' => 'rhb_test', 'is_unlimited' => true]);
        update_user_meta($sid, 'cnm_student_entitlements', ['REFOCUS']);
    }
    $entRepo->grantEntitlement($studentReturningId, 'reconnect', ['source' => 'rhb_test', 'is_unlimited' => true]);
    update_user_meta($studentReturningId, 'cnm_student_entitlements', ['REFOCUS', 'RECONNECT']);

    // Assign mentor to Returning Student
    $identityRepo = new IdentityRepository($wpdb);
    $identityRepo->createIdentity([
        'identity_type' => 'student',
        'status'        => 'enrolled',
        'wp_user_id'    => $studentReturningId,
        'full_name'     => 'Aarav Mehta',
        'email'         => "rhb_ret_{$suffix}@test.local",
    ]);
    $onbService->assignMentor($studentReturningId, $mentorId, $adminId, 'RHB browser mentor assignment');

    // 1. State C (Setup In Progress): 4 fully rated Physics chapters (including 1 explicit N/A + 1 with 2/2 subtopics)
    //    + 1 partially rated Physics chapter (1/2 required subtopics rated)
    $chapUnits = md5('Class 11_Physics_01 Units and Measurements, Basic Mathematics and Vectors');
    $chap1D    = md5('Class 11_Physics_02 Motion in a Straight Line');
    $chap2D    = md5('Class 11_Physics_03 Motion in a Plane and Relative Motion');
    $chapLom   = md5('Class 11_Physics_04 Laws of Motion and Friction');
    $chapRot   = md5('Class 11_Physics_08 Rotational Motion');

    $toolRepo->saveState($studentSetupId, 'rank_snapshot', 'default', [
        'explicit_na_confirmed' => true,
        'total_assessed'        => 5,
        'required_subtopics'    => [
            $chap1D => [
                ['id' => 'sub_1d_kin', 'name' => 'Kinematic Equations'],
                ['id' => 'sub_1d_grp', 'name' => 'Motion Graphs'],
            ],
            $chapLom => [
                ['id' => 'sub_lom_fbd', 'name' => 'Free Body Diagrams'],
                ['id' => 'sub_lom_frc', 'name' => 'Friction Dynamics'],
            ],
        ],
        'subtopic_grades' => [
            $chap1D => [
                'sub_1d_kin' => 'A', // sub_1d_grp unrated -> partially rated chapter!
            ],
            $chapLom => [
                'sub_lom_fbd' => 'B',
                'sub_lom_frc' => 'C', // 2/2 rated -> fully rated chapter!
            ],
        ],
        'grades' => [
            $chapUnits => 'A',
            $chap2D    => 'B',
            $chapRot   => 'N/A', // explicit N/A -> fully rated (not mastered)
        ],
    ]);

    // 2. State A (Returning Student): Accessible RECONNECT lesson + linked REINFORCE practice lesson + 12h planned / 15h available
    $recCourseId = $courseRepo->createCourse([
        'title'        => 'RECONNECT Physics: Rotational Mechanics',
        'slug'         => "rhb-rec-rot-{$suffix}",
        'product_code' => 'reconnect',
        'status'       => 'published',
        'created_by'   => $adminId,
    ]);
    $createdCourses[] = (int) $recCourseId;
    $recSecId = $courseRepo->createSection(['course_id' => $recCourseId, 'title' => 'Rotational Dynamics', 'sort_order' => 1]);

    $reinfCourseId = $courseRepo->createCourse([
        'title'        => 'REINFORCE Physics: Rotational Practice',
        'slug'         => "rhb-reinf-rot-{$suffix}",
        'product_code' => 'reinforce',
        'status'       => 'published',
        'created_by'   => $adminId,
    ]);
    $createdCourses[] = (int) $reinfCourseId;
    $reinfSecId = $courseRepo->createSection(['course_id' => $reinfCourseId, 'title' => 'Practice Sets', 'sort_order' => 1]);

    $linkedPracticeLessonId = $courseRepo->createLesson([
        'course_id'        => $reinfCourseId,
        'section_id'       => $reinfSecId,
        'title'            => 'Angular Momentum & Rotational Dynamics Problem Set',
        'media_reference'  => 'sample_lecture.mp4',
        'duration_seconds' => 1500,
        'status'           => 'published',
        'sort_order'       => 1,
    ]);

    $canonicalTaskTitle = 'Moment of Inertia: Parallel-Axis Theorem';
    $conceptLessonId = $courseRepo->createLesson([
        'course_id'                 => $recCourseId,
        'section_id'                => $recSecId,
        'title'                     => $canonicalTaskTitle,
        'media_reference'           => 'sample_lecture.mp4',
        'duration_seconds'          => 1320,
        'status'                    => 'published',
        'sort_order'                => 1,
        'linked_practice_lesson_id' => $linkedPracticeLessonId,
    ]);

    $toolRepo->saveState($studentReturningId, 'rank_snapshot', 'default', [
        'total_assessed' => 2,
        'grades'         => [
            $chapRot => 'C',
            $chap1D  => 'A',
        ],
    ]);

    $tz = new DateTimeZone('Asia/Kolkata');
    $liveToday = wp_date('Y-m-d');
    $refDt = new DateTimeImmutable($liveToday, $tz);
    $isoYear = (int) $refDt->format('o');
    $isoWeek = (int) $refDt->format('W');

    // Pick 3 other dates in the current ISO week so total week planned = 90 + 210 + 210 + 210 = 720m (12h)
    $otherWeekDates = [];
    for ($dow = 1; $dow <= 7; $dow++) {
        $dStr = $refDt->setISODate($isoYear, $isoWeek, $dow)->format('Y-m-d');
        if ($dStr !== $liveToday && count($otherWeekDates) < 3) {
            $otherWeekDates[] = $dStr;
        }
    }

    $canonicalTaskId = 'tsk_rhb_lesson_1';
    $returningPlanner = [
        $liveToday => [
            'blocks' => [
                [
                    'id'                   => $canonicalTaskId,
                    'title'                => $canonicalTaskTitle,
                    'subject'              => 'Physics',
                    'chapter'              => 'Rotational Motion',
                    'task_type'            => 'Concept Lesson',
                    'source'               => 'lesson',
                    'source_id'            => $conceptLessonId,
                    'duration'             => 35,
                    'completion_criterion' => 'Watch the lesson and complete the 5-question check.',
                    'status'               => 'Not Started',
                ],
                [
                    'id'                   => 'tsk_rhb_today_2',
                    'title'                => 'Chemical Equilibrium NCERT Selected Questions',
                    'subject'              => 'Chemistry',
                    'chapter'              => 'Chemical Equillibrium',
                    'task_type'            => 'Practice',
                    'source'               => 'external',
                    'duration'             => 55,
                    'completion_criterion' => 'Solve 12 equilibrium constant questions in notebook.',
                    'status'               => 'Not Started',
                ],
            ],
        ],
    ];
    foreach ($otherWeekDates as $idx => $oDate) {
        $returningPlanner[$oDate] = [
            'blocks' => [
                [
                    'id'        => 'tsk_rhb_wk_' . ($idx + 1),
                    'title'     => 'Scheduled Study Block ' . ($idx + 1),
                    'subject'   => 'Mathematics',
                    'chapter'   => 'Conic Sections',
                    'task_type' => 'Practice',
                    'source'    => 'planner',
                    'duration'  => 210,
                    'status'    => 'Not Started',
                ],
            ],
        ];
    }

    $toolRepo->saveState($studentReturningId, 'power_planner', 'default', [
        'revision'    => 1,
        'assumptions' => ['weekly_availability_hours' => 15.0],
        'planner'     => $returningPlanner,
    ]);

    // Seed scheduled REFOCUS live strategy webinar (30-min real scheduled window) scoped to Returning Student's cohort
    // so First Visit & Setup In Progress screenshots demonstrate the honest unavailable teaching-content state,
    // while Returning Student screenshots demonstrate an active scheduled live REFOCUS webinar!
    $returningBatchId = "rhb_ret_batch_{$suffix}";
    update_user_meta($studentReturningId, 'cnm_batch_id', $returningBatchId);

    // LiveSessionRepository::createSession parses wall-clock times in $timezone ('Asia/Kolkata') to UTC
    $startIst = (new DateTimeImmutable('now', $tz))->modify('+2 hours')->format('Y-m-d H:i:s');
    $endIst   = (new DateTimeImmutable('now', $tz))->modify('+150 minutes')->format('Y-m-d H:i:s'); // 30m
    $sessRow = $liveSessRepo->createSession([
        'title'        => 'How to plan around weak Physics chapters',
        'description'  => 'Practical strategy for balancing C-rated mechanics chapters within your weekly capacity.',
        'program_slug' => 'refocus',
        'session_type' => 'strategy',
        'batch_id'     => $returningBatchId,
        'tutor_id'     => $mentorId,
        'tutor_name'   => 'Dr. Vikram Sethi',
        'start_time'   => $startIst,
        'end_time'     => $endIst,
        'timezone'     => 'Asia/Kolkata',
        'status'       => 'scheduled',
        'meeting_link' => 'https://zoom.example.test/refocus-strategy-private',
        'created_by'   => $adminId,
    ]);
    $createdLiveSessionIds[] = (int) ($sessRow['id'] ?? 0);

    // Seed 3 consecutive meaningful study days + 1 Assessed Win Vault entry for Returning Student
    $focusTable = $p . 'cnm_focus_sessions';
    for ($back = 2; $back >= 0; $back--) {
        $fDate = $refDt->modify("-{$back} days")->format('Y-m-d');
        $wpdb->insert($focusTable, [
            'student_id'               => $studentReturningId,
            'planned_duration_seconds' => 1800,
            'duration_seconds'         => 1500, // 25m >= 15m meaningful threshold
            'completion_status'        => 'completed',
            'objective'                => 'Rotational Mechanics Focus Block',
            'started_at'               => $fDate . ' 08:30:00',
            'completed_at'             => $fDate . ' 08:55:00',
        ]);
        $createdFocusSessionIds[] = (int) $wpdb->insert_id;
    }

    $wpdb->insert("{$p}cnm_win_vault", [
        'student_id'   => $studentReturningId,
        'event_key'    => "rhb_win_torque_{$suffix}",
        'source_tool'  => 'checkpoint',
        'source_event' => 'checkpoint_passed',
        'win_type'     => 'checkpoint_mastery',
        'title'        => 'Completed Torque Basics Check',
        'description'  => 'Independent checkpoint score 85%',
        'category'     => 'Academic',
        'metric_value' => '85%',
        'created_at'   => $liveToday . ' 09:30:00',
    ]);
    $createdWinIds[] = (int) $wpdb->insert_id;

    // 3. Edge / Recovery Student: 155-char external-study task + 18h/15h overloaded week + 1-shot simulated outage
    $longExternalTitle = 'Comprehensive HC Verma & Irodov Rotational Dynamics Multi-Axis Angular Momentum Conservation and Rolling Without Slipping Problem Set Chapters 9-10';
    $edgePlanner = [
        $liveToday => [
            'blocks' => [
                [
                    'id'               => 'tsk_rhb_long_ext',
                    'title'            => $longExternalTitle,
                    'subject'          => 'Physics',
                    'chapter'          => 'Rotational Motion',
                    'task_type'        => 'External Study',
                    'source'           => 'external',
                    'manual_selection' => true,
                    'duration'         => 120,
                    'status'           => 'Not Started',
                ],
            ],
        ],
    ];
    foreach ($otherWeekDates as $idx => $oDate) {
        $edgePlanner[$oDate] = [
            'blocks' => [
                [
                    'id'       => 'tsk_rhb_ov_' . ($idx + 1),
                    'title'    => 'Heavy Overload Study Block ' . ($idx + 1),
                    'subject'  => 'Chemistry',
                    'duration' => 320,
                    'status'   => 'Not Started',
                ],
            ],
        ];
    }
    $toolRepo->saveState($studentEdgeId, 'power_planner', 'default', [
        'revision'    => 1,
        'assumptions' => ['weekly_availability_hours' => 15.0],
        'planner'     => $edgePlanner,
    ]);
    set_transient('cnm_test_rh_fail_' . $studentEdgeId, [
        'remaining' => 1,
        'source'    => 'power_planner',
        'message'   => 'Simulated temporary planner database read timeout.',
    ], 180);

    rhbOk(true, "Seeded disposable fixtures (First #{$studentFirstId}, Setup #{$studentSetupId}, Returning #{$studentReturningId}, Edge #{$studentEdgeId})");

    // -------------------------------------------------------------------------
    // STEP 3: Launch Bounded Headless Chrome Journey (Direct-to-File Redirection)
    // -------------------------------------------------------------------------
    $returningCookie  = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentReturningId, time() + 3600, 'logged_in');
    $firstVisitCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentFirstId, time() + 3600, 'logged_in');
    $setupCookie      = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentSetupId, time() + 3600, 'logged_in');
    $edgeCookie       = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentEdgeId, time() + 3600, 'logged_in');

    $jsScript    = __DIR__ . '/RefocusHomeBrowserTest.js';
    $evidenceDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/founder_evidence';
    $artifactDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/refocus_home_evidence';

    $cmd = 'node "' . $jsScript . '"'
        . ' --returning-cookie "' . $returningCookie . '"'
        . ' --first-visit-cookie "' . $firstVisitCookie . '"'
        . ' --setup-cookie "' . $setupCookie . '"'
        . ' --edge-cookie "' . $edgeCookie . '"'
        . ' --canonical-task-id "' . $canonicalTaskId . '"'
        . ' --canonical-task-title "' . $canonicalTaskTitle . '"'
        . ' --long-external-title "' . $longExternalTitle . '"'
        . ' --lesson-id "' . $conceptLessonId . '"'
        . ' --evidence-dir "' . $evidenceDir . '"'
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
        throw new RuntimeException('FATAL: Failed to launch node RefocusHomeBrowserTest.js');
    }

    $startTime = microtime(true);
    $maxExecutionSeconds = 300;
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
            fwrite(STDERR, PHP_EOL . "FATAL: RefocusHomeBrowserTest.js exceeded {$maxExecutionSeconds}s deadline. Killing PID {$pid} tree..." . PHP_EOL);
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

    rhbOk(!$timedOut && $exitCode === 0, "Headless Chrome browser journey completed cleanly (exit_code={$exitCode})");

    // -------------------------------------------------------------------------
    // STEP 4: Post-Browser Authoritative MySQL & Screenshot Verification
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 4: Post-Browser Persistence, Zero-Mutation & Screenshot Audit ---" . PHP_EOL;

    // 4a. First-Visit student MUST still have 0 DB rows after loading Home on desktop & mobile!
    $firstToolRows   = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = %d", $studentFirstId));
    $firstStreakRows = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_streaks WHERE student_id = %d", $studentFirstId));
    $firstWinRows    = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d", $studentFirstId));
    $firstDailyRows  = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_daily_missions WHERE student_id = %d", $studentFirstId));
    rhbOk(
        $firstToolRows === 0 && $firstStreakRows === 0 && $firstWinRows === 0 && $firstDailyRows === 0,
        'Opening REFOCUS Home in real Chrome (desktop + mobile) created ZERO rows in tool_states, streaks, win_vault, or daily_missions'
    );

    // 4b. Opening Lesson Player & Focus Block setup MUST NOT have auto-completed canonical task `tsk_rhb_lesson_1`
    //     or created an active Focus Block timer session!
    $retPlanAfter = $toolRepo->getCurrentState($studentReturningId, 'power_planner', 'default');
    $retTodayBlocks = $retPlanAfter->data_decoded['planner'][$liveToday]['blocks'] ?? [];
    $lessonTaskStatus = $retTodayBlocks[0]['status'] ?? '';
    $activeFocusCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_focus_sessions WHERE student_id = %d AND completion_status = 'in_progress'",
        $studentReturningId
    ));
    rhbOk(
        $lessonTaskStatus === 'Not Started' && $activeFocusCount === 0,
        'Navigating through Lesson Player and Focus Block setup did NOT auto-start a timer or auto-complete the planner mission'
    );

    // 4c. Verify all 6 required screenshots exist and are non-empty PNGs
    $requiredShots = [
        'refocus_home_returning_desktop.png',
        'refocus_home_returning_mobile.png',
        'refocus_home_first_visit_desktop.png',
        'refocus_home_first_visit_mobile.png',
        'refocus_home_setup_in_progress_desktop.png',
        'refocus_home_setup_in_progress_mobile.png',
    ];
    foreach ($requiredShots as $shotName) {
        $shotPath = $artifactDir . '/' . $shotName;
        $exists = is_file($shotPath) && filesize($shotPath) > 5000;
        rhbOk($exists, "Captured screenshot {$shotName} (" . ($exists ? filesize($shotPath) : 0) . " bytes)");
    }

} finally {
    // -------------------------------------------------------------------------
    // STEP 5: Guaranteed Disposable Fixture Cleanup
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 5: Guaranteed Fixture Cleanup & Invariant Re-Verification ---" . PHP_EOL;
    wp_set_current_user(0);

    foreach ($createdWinIds as $wid) {
        if ($wid > 0) {
            $wpdb->delete("{$p}cnm_win_vault", ['win_id' => $wid]);
        }
    }
    foreach ($createdFocusSessionIds as $fsid) {
        if ($fsid > 0) {
            $wpdb->delete("{$p}cnm_focus_sessions", ['session_id' => $fsid]);
        }
    }
    foreach ($createdLiveSessionIds as $lsid) {
        if ($lsid > 0) {
            foreach (['cnm_live_session_registrations', 'cnm_live_session_attendance'] as $ltbl) {
                $fullLtbl = $p . $ltbl;
                if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullLtbl)) === $fullLtbl) {
                    $wpdb->delete($fullLtbl, ['session_id' => $lsid]);
                }
            }
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_live_sessions')) === $p . 'cnm_live_sessions') {
                $wpdb->delete($p . 'cnm_live_sessions', ['id' => $lsid]);
            }
        }
    }
    foreach ($createdCourses as $cid) {
        if ($cid > 0) {
            $courseRepo->deleteCourse((int) $cid);
        }
    }
    foreach ($createdUsers as $uid) {
        if ($uid > 0) {
            rhbCleanupUser($wpdb, $p, (int) $uid);
        }
    }
    @unlink($childStdoutFile);
    @unlink($childStderrFile);
}

$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

rhbOk($s96ScoreAfter && (float) $s96ScoreAfter['score_obtained'] === 175.00, 'Student 96 score_id 167 = 175.00 preserved');
rhbOk($s96ToolsAfter === 17, 'Student 96 universal tool states count (17) preserved');
rhbOk(($s95Row24After['updated_at'] ?? '') === ($s95Row24Before['updated_at'] ?? ''), 'Student 95 row 24 updated_at preserved untouched');
rhbOk($rev336After === 2, 'Founder review history rows 336 & 337 preserved untouched');

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  SUMMARY: {$passed} passed, {$failed} failed" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit(($failed > 0 || $exitCode !== 0) ? 1 : 0);
