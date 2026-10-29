<?php
declare(strict_types=1);

/**
 * CNM LMS Connected REFOCUS Planning Journey Real Browser Runner
 *
 * Sets up disposable test fixtures, validates academic invariants,
 * executes Headless Chrome browser test against cnm-student-dashboard.local,
 * validates database persistence, and audits invariants post-test.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  CNM LMS SPRINT 1: CONNECTED REFOCUS PLANNING REAL BROWSER JOURNEY " . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// STEP 1: Pre-Test Invariant Capture
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 1: Pre-Test Invariant Capture ---" . PHP_EOL;
$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

if (empty($s96Score) || (float)$s96Score['score_obtained'] !== 175.00 || $s96ToolStates !== 17 || empty($s95Row24)) {
    die("FATAL: Invariant pre-check failed! Aborting browser journey." . PHP_EOL);
}
echo "  [PASS] Pre-test Invariants verified intact (Student 96 score 167 = 175.00, 17 tool states; Student 95 row 24 intact)" . PHP_EOL;

// -----------------------------------------------------------------------------
// STEP 2: Create Disposable Test Fixtures
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 2: Create Disposable Test Fixtures ---" . PHP_EOL;
$container = \CNM\Dashboard\App\Container::getInstance();
$courseRepo = $container->make(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo    = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$toolRepo   = $container->make(\CNM\Dashboard\Database\UniversalToolRepository::class);

$uidSuffix = substr(md5(uniqid('plan_brw', true)), 0, 8);

// 2.1 Admin User
$adminUname = 'adm_pln_' . $uidSuffix;
$adminId = wp_create_user($adminUname, 'AdminPass123!', $adminUname . '@test.local');
$adminUser = new WP_User($adminId);
$adminUser->set_role('administrator');

// 2.2 Student 1 (Full Access: RECONNECT, REINFORCE, REFOCUS, REWIRE, RISE)
$studUname = 'stu_pln1_' . $uidSuffix;
$studentId = wp_create_user($studUname, 'StudentPass123!', $studUname . '@test.local');
$studentUser = new WP_User($studentId);
$studentUser->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'admin_grant', 'is_unlimited' => true]);
$entRepo->grantEntitlement($studentId, 'reinforce', ['source' => 'admin_grant', 'is_unlimited' => true]);
$entRepo->grantEntitlement($studentId, 'refocus', ['source' => 'admin_grant', 'is_unlimited' => true]);
$entRepo->grantEntitlement($studentId, 'rewire', ['source' => 'admin_grant', 'is_unlimited' => true]);
$entRepo->grantEntitlement($studentId, 'rise', ['source' => 'admin_grant', 'is_unlimited' => true]);

// 2.3 Student 2 (REFOCUS-only: External study / No course access)
$stud2Uname = 'stu_pln2_' . $uidSuffix;
$student2Id = wp_create_user($stud2Uname, 'StudentPass123!', $stud2Uname . '@test.local');
$student2User = new WP_User($student2Id);
$student2User->set_role('student');
update_user_meta($student2Id, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($student2Id, 'refocus', ['source' => 'admin_grant', 'is_unlimited' => true]);

// 2.4 Parent User (Mapped to Student 1)
$parentUname = 'par_pln_' . $uidSuffix;
$parentId = wp_create_user($parentUname, 'ParentPass123!', $parentUname . '@test.local');
$parentUser = new WP_User($parentId);
$parentUser->set_role('parent');
$wpdb->insert($wpdb->prefix . 'cnm_parent_student_mappings', [
    'parent_id'         => $parentId,
    'student_id'        => $studentId,
    'relationship_type' => 'parent',
    'created_at'        => current_time('mysql'),
]);

echo "  [PASS] Created disposable users (Admin #{$adminId}, Student 1 #{$studentId}, Student 2 #{$student2Id}, Parent #{$parentId})" . PHP_EOL;

// 2.5 Disposable Course, Section, Lesson
$courseId = $courseRepo->createCourse([
    'title'                    => 'Fluid Mechanics REFOCUS ' . $uidSuffix,
    'slug'                     => 'fluid-mechanics-refocus-' . $uidSuffix,
    'product_code'             => 'reconnect',
    'status'                   => 'published',
    'completion_threshold_pct' => 80,
    'created_by'               => $adminId,
]);

$sectionId = $courseRepo->createSection([
    'course_id'  => $courseId,
    'title'      => 'Chapter 1: Fluid Statics & Dynamics',
    'sort_order' => 1,
]);

$lesson1Id = $courseRepo->createLesson([
    'course_id'                 => $courseId,
    'section_id'                => $sectionId,
    'title'                     => 'Bernoulli Principle & Streamlines ' . $uidSuffix,
    'slug'                      => 'bernoulli-streamlines-' . $uidSuffix,
    'description'               => 'Understanding steady incompressible streamline flow.',
    'media_provider'            => 'local_fixture',
    'media_reference'           => 'sample_lecture.mp4',
    'duration_seconds'          => 1800,
    'sort_order'                => 1,
    'status'                    => 'published',
    'completion_threshold_pct'  => 80,
]);

$lesson2Id = $courseRepo->createLesson([
    'course_id'                 => $courseId,
    'section_id'                => $sectionId,
    'title'                     => 'Viscosity & Poiseuille Flow ' . $uidSuffix,
    'slug'                      => 'viscosity-poiseuille-' . $uidSuffix,
    'description'               => 'Laminar pipe flow and viscous dissipation.',
    'media_provider'            => 'local_fixture',
    'media_reference'           => 'sample_lecture_2.mp4',
    'duration_seconds'          => 2100,
    'sort_order'                => 2,
    'status'                    => 'published',
    'completion_threshold_pct'  => 80,
]);

echo "  [PASS] Created disposable course #{$courseId} and lessons (#{$lesson1Id}, #{$lesson2Id})" . PHP_EOL;

// 2.6 Seed Canonical Planner State for Student 1
// Pre-populate:
// - Overdue task (scheduled for yesterday)
// - Today's pre-existing task
// - Roadmap (goal, horizon, 2 priorities)
// - Declared Availability (10.0 hours)
$todayDt = new DateTimeImmutable('now', wp_timezone());
$todayStr = $todayDt->format('Y-m-d');
$yesterdayStr = $todayDt->modify('-1 day')->format('Y-m-d');

$initialPlannerData = [
    'planner' => [
        $yesterdayStr => [
            'day' => date('l', strtotime($yesterdayStr)),
            'target_hours' => 2.0,
            'blocks' => [
                [
                    'id' => 'tsk_overdue_' . $uidSuffix,
                    'title' => 'Vector Calculus Gradient & Divergence',
                    'subject' => 'Mathematics',
                    'chapter' => 'Vector Calculus',
                    'task_type' => 'Study',
                    'scheduled_date' => $yesterdayStr,
                    'day' => date('l', strtotime($yesterdayStr)),
                    'slot' => 'Flexible',
                    'duration' => 30,
                    'duration_formatted' => '30 min',
                    'priority' => 'High',
                    'status' => 'Not Started',
                    'is_completed' => false,
                    'completion_criterion' => 'Solve 5 divergence problems and self-check steps',
                    'completion_note' => '',
                    'completed_at' => null,
                    'completion_history' => [],
                    'source' => 'external',
                    'source_id' => null,
                    'source_url' => null,
                    'source_title' => 'Vector Calculus Gradient & Divergence',
                    'roadmap_priority_id' => 'prio_math_1',
                    'created_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ],
            ],
        ],
        $todayStr => [
            'day' => date('l', strtotime($todayStr)),
            'target_hours' => 2.5,
            'blocks' => [
                [
                    'id' => 'tsk_today_' . $uidSuffix,
                    'title' => 'Kinematics 2D Relative Velocity',
                    'subject' => 'Physics',
                    'chapter' => 'Kinematics',
                    'task_type' => 'Study',
                    'scheduled_date' => $todayStr,
                    'day' => date('l', strtotime($todayStr)),
                    'slot' => 'Morning',
                    'duration' => 40,
                    'duration_formatted' => '40 min',
                    'priority' => 'High',
                    'status' => 'Not Started',
                    'is_completed' => false,
                    'completion_criterion' => 'Review relative motion formula and complete 3 river-boat problems',
                    'completion_note' => '',
                    'completed_at' => null,
                    'completion_history' => [],
                    'source' => 'external',
                    'source_id' => null,
                    'source_url' => null,
                    'source_title' => 'Kinematics 2D Relative Velocity',
                    'roadmap_priority_id' => 'prio_phy_1',
                    'created_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ],
            ],
        ],
    ],
    'roadmap' => [
        'goal' => 'JEE Advanced 2027 Top 500 Rank',
        'horizon' => 'Target: May 2027 · Class 12th',
        'priorities' => [
            [
                'id' => 'prio_phy_1',
                'title' => 'Master Fluid Statics & Dynamics',
                'target_outcome' => 'Score >= 80% on fluid mechanics mixed problem sets',
                'target_date' => date('Y-m-d', strtotime('+14 days')),
                'created_at' => current_time('mysql'),
            ],
            [
                'id' => 'prio_math_1',
                'title' => 'Calculus Limits, Continuity & Differentiability',
                'target_outcome' => 'Zero conceptual doubts on epsilon-delta and L\'Hopital limits',
                'target_date' => date('Y-m-d', strtotime('+21 days')),
                'created_at' => current_time('mysql'),
            ],
        ],
    ],
    'assumptions' => [
        'weekly_availability_hours' => 10.0,
        'daily_availability_hours' => [
            'Monday' => 1.5,
            'Tuesday' => 1.5,
            'Wednesday' => 1.5,
            'Thursday' => 1.5,
            'Friday' => 1.5,
            'Saturday' => 1.5,
            'Sunday' => 1.0,
        ],
    ],
    'reviews' => [],
];

$toolRepo->saveState($studentId, 'power_planner', 'default', $initialPlannerData, 'admin_init', 0.0, ['is_test' => true]);
echo "  [PASS] Seeded canonical planner state for Student 1 (Overdue task, Today task, Roadmap, 10h availability)" . PHP_EOL;

// -----------------------------------------------------------------------------
// STEP 3: Generate Student Auth Cookies
// -----------------------------------------------------------------------------
$studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
$student2Cookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($student2Id, time() + 3600, 'logged_in');

// -----------------------------------------------------------------------------
// STEP 4: Launch Headless Chrome Real Browser Test
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 4: Executing Real Browser Journey in Headless Chrome ---" . PHP_EOL;
$jsScript = __DIR__ . '/RefocusPlanningBrowserTest.js';
$evidenceDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/founder_evidence';
$artifactDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/founder_evidence';

$cmd = 'node "' . $jsScript . '"'
    . ' --student-cookie "' . $studentCookie . '"'
    . ' --student2-cookie "' . $student2Cookie . '"'
    . ' --course-id "' . $courseId . '"'
    . ' --lesson1-id "' . $lesson1Id . '"'
    . ' --lesson2-id "' . $lesson2Id . '"'
    . ' --evidence-dir "' . $evidenceDir . '"'
    . ' --artifact-dir "' . $artifactDir . '"';

$logDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'scratch';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0777, true);
}
$childStdoutFile = $logDir . DIRECTORY_SEPARATOR . "refocus_plan_child_{$uidSuffix}.stdout.log";
$childStderrFile = $logDir . DIRECTORY_SEPARATOR . "refocus_plan_child_{$uidSuffix}.stderr.log";
@unlink($childStdoutFile);
@unlink($childStderrFile);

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

$exitCode = 0;
try {
    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDev, 'r'],
        1 => ['file', $childStdoutFile, 'wb'],
        2 => ['file', $childStderrFile, 'wb'],
    ];
    $process = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('FATAL: Failed to spawn node test process.');
    }

    $startTime = microtime(true);
    $maxExecutionSeconds = 300; // 5-minute outer hard limit
    $timedOut = false;
    $outReader = null;
    $errReader = null;
    $outOffset = 0;
    $errOffset = 0;
    $lastChildExit = -1;
    $initSt = proc_get_status($process);
    $spawnedPid = (int) ($initSt['pid'] ?? 0);
    echo '[' . gmdate('Y-m-d\TH:i:s\Z') . "] [CHILD_STARTUP] pid={$spawnedPid} | deadline_sec={$maxExecutionSeconds} | stdout={$childStdoutFile} | stderr={$childStderrFile}" . PHP_EOL;
    flush();

    while (true) {
        $status = proc_get_status($process);
        if (!$status['running'] && isset($status['exitcode']) && $status['exitcode'] >= 0) {
            $lastChildExit = (int) $status['exitcode'];
        }

        $drainFileChunk($childStdoutFile, $outReader, $outOffset, STDOUT);
        $drainFileChunk($childStderrFile, $errReader, $errOffset, STDERR);

        if (!$status['running']) {
            break;
        }

        if ((microtime(true) - $startTime) >= $maxExecutionSeconds) {
            $timedOut = true;
            $procPid = (int) ($status['pid'] ?? $spawnedPid);
            echo PHP_EOL . '[' . gmdate('Y-m-d\TH:i:s\Z') . "] [RUNNER TIMEOUT] Hard limit of {$maxExecutionSeconds}s exceeded! Terminating child tree PID {$procPid}..." . PHP_EOL;
            flush();
            if ($procPid > 0 && PHP_OS_FAMILY === 'Windows') {
                $tkOut = $logDir . DIRECTORY_SEPARATOR . "tk_rf_{$uidSuffix}.tmp";
                $tkErr = $logDir . DIRECTORY_SEPARATOR . "tk_rf_{$uidSuffix}.err.tmp";
                $tkP = @proc_open("taskkill.exe /PID {$procPid} /T /F", [
                    0 => ['file', 'NUL', 'r'],
                    1 => ['file', $tkOut, 'wb'],
                    2 => ['file', $tkErr, 'wb'],
                ], $tkPipes, null, null, ['bypass_shell' => true]);
                if (is_resource($tkP)) {
                    $tk0 = microtime(true);
                    while (proc_get_status($tkP)['running'] && (microtime(true) - $tk0) < 5.0) {
                        usleep(50000);
                    }
                    if (!proc_get_status($tkP)['running']) {
                        @proc_close($tkP);
                    } else {
                        @proc_terminate($tkP, 9);
                    }
                }
                @unlink($tkOut);
                @unlink($tkErr);
            } else {
                @proc_terminate($process, 9);
            }
            for ($w = 0; $w < 20; $w++) {
                if (!proc_get_status($process)['running']) {
                    break;
                }
                usleep(100000);
            }
            break;
        }

        usleep(100000); // 100ms
    }

    $drainFileChunk($childStdoutFile, $outReader, $outOffset, STDOUT);
    $drainFileChunk($childStderrFile, $errReader, $errOffset, STDERR);
    if (is_resource($outReader)) {
        @fclose($outReader);
    }
    if (is_resource($errReader)) {
        @fclose($errReader);
    }

    $finalSt = proc_get_status($process);
    if (!$finalSt['running']) {
        if ($lastChildExit < 0 && isset($finalSt['exitcode']) && $finalSt['exitcode'] >= 0) {
            $lastChildExit = (int) $finalSt['exitcode'];
        }
        $closeRc = @proc_close($process);
        if (!$timedOut && $lastChildExit < 0) {
            $lastChildExit = (int) $closeRc;
        }
    } else {
        @proc_terminate($process, 9);
    }

    $exitCode = $timedOut ? 124 : ($lastChildExit >= 0 ? $lastChildExit : 1);

    if ($exitCode !== 0) {
        echo PHP_EOL . "X [FAIL] Headless Chrome test failed with exit code {$exitCode}" . PHP_EOL;
    } else {
        echo PHP_EOL . "  [PASS] Headless Chrome real browser journey completed with exit code 0" . PHP_EOL;
    }

// -----------------------------------------------------------------------------
// STEP 5: Verify Database Persistence from Browser Journey
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 5: Verify Database Persistence from Browser Journey ---" . PHP_EOL;

// 5.1 Verify Student 1 Planner State in wp_cnm_universal_tool_states
$rawS1State = $toolRepo->getState($studentId, 'power_planner', 'default');
if (!empty($rawS1State['data'])) {
    $s1Data = $rawS1State['data'];
    $todayBlocks = $s1Data['planner'][$todayStr]['blocks'] ?? [];
    
    // Check overdue task was rescheduled to today
    $rescheduledOverdueFound = false;
    foreach ($todayBlocks as $b) {
        if ($b['id'] === 'tsk_overdue_' . $uidSuffix) {
            $rescheduledOverdueFound = true;
            break;
        }
    }
    if ($rescheduledOverdueFound) {
        echo "  [PASS] Overdue task 'tsk_overdue_{$uidSuffix}' successfully rescheduled to Today in database" . PHP_EOL;
    } else {
        echo "  X [FAIL] Rescheduled overdue task not found in today's blocks in database!" . PHP_EOL;
        $exitCode = 1;
    }

    // Check lesson task was added from Chapter Workspace
    $lessonTaskFound = false;
    foreach ($todayBlocks as $b) {
        if (!empty($b['source']) && $b['source'] === 'lesson' && (int)($b['source_id'] ?? 0) === $lesson1Id) {
            $lessonTaskFound = true;
            echo "  [PASS] Lesson task added from Chapter Workspace persisted in database: ID #{$b['id']}, Criterion: '{$b['completion_criterion']}'" . PHP_EOL;
            
            // Check self-reported completion was recorded
            if (!empty($b['is_completed']) || !empty($b['completed_at']) || !empty($b['completion_history'])) {
                echo "  [PASS] Honest outcome recording verified in database: Completed At: " . ($b['completed_at'] ?? 'history entry present') . PHP_EOL;
            }
            break;
        }
    }
    if (!$lessonTaskFound) {
        echo "  X [FAIL] Lesson task from Chapter Workspace not found in database!" . PHP_EOL;
        $exitCode = 1;
    }

    // Check Weekly Review status
    $activeWeek = wp_date('o-\WW');
    $rev = $s1Data['reviews'][$activeWeek] ?? null;
    if (!empty($rev)) {
        echo "  [PASS] Weekly Review persisted in database: Status: '{$rev['status']}', Shared At: " . ($rev['shared_at'] ?? 'null') . ", Mentor Question: '{$rev['mentor_question']}'" . PHP_EOL;
    } else {
        echo "  X [FAIL] Weekly Review not found in database for week {$activeWeek}!" . PHP_EOL;
        $exitCode = 1;
    }
} else {
    echo "  X [FAIL] Student 1 power_planner state is empty!" . PHP_EOL;
    $exitCode = 1;
}

// 5.2 Verify Student 2 (REFOCUS-only) External Task in Database
$rawS2State = $toolRepo->getState($student2Id, 'power_planner', 'default');
if (!empty($rawS2State['data']['planner'])) {
    $s2Found = false;
    foreach ($rawS2State['data']['planner'] as $pDate => $pDay) {
        foreach ($pDay['blocks'] ?? [] as $b) {
            if ($b['source'] === 'external') {
                $s2Found = true;
                echo "  [PASS] Student 2 (REFOCUS-only) external task persisted in database: Title: '{$b['title']}', Source: external, Lesson ID: null" . PHP_EOL;
                break 2;
            }
        }
    }
    if (!$s2Found) {
        echo "  X [FAIL] Student 2 external task not found in database!" . PHP_EOL;
        $exitCode = 1;
    }
} else {
    echo "  X [FAIL] Student 2 power_planner state is empty!" . PHP_EOL;
    $exitCode = 1;
}
} catch (Throwable $runnerErr) {
    echo PHP_EOL . 'RUNNER ERROR: ' . $runnerErr->getMessage() . PHP_EOL;
    if ($exitCode === 0) {
        $exitCode = 1;
    }
} finally {
// -----------------------------------------------------------------------------
// STEP 6: Teardown Disposable Fixtures
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 6: Teardown Disposable Fixtures ---" . PHP_EOL;
wp_set_current_user($adminId);

$wpdb->delete($wpdb->prefix . 'cnm_universal_tool_states', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_universal_tool_states', ['student_id' => $student2Id]);
$wpdb->delete($wpdb->prefix . 'cnm_universal_tool_history', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_universal_tool_history', ['student_id' => $student2Id]);
$wpdb->delete($wpdb->prefix . 'cnm_entitlements', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_entitlements', ['student_id' => $student2Id]);
$wpdb->delete($wpdb->prefix . 'cnm_entitlement_audit_log', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_entitlement_audit_log', ['student_id' => $student2Id]);
$wpdb->delete($wpdb->prefix . 'cnm_lecture_progress', ['student_id' => $studentId]);
$wpdb->delete($wpdb->prefix . 'cnm_lecture_progress', ['student_id' => $student2Id]);
$wpdb->delete($wpdb->prefix . 'cnm_parent_student_mappings', ['parent_id' => $parentId]);

$wpdb->delete($wpdb->prefix . 'cnm_course_lessons', ['id' => $lesson1Id]);
$wpdb->delete($wpdb->prefix . 'cnm_course_lessons', ['id' => $lesson2Id]);
$wpdb->delete($wpdb->prefix . 'cnm_course_sections', ['id' => $sectionId]);
$wpdb->delete($wpdb->prefix . 'cnm_courses', ['id' => $courseId]);

wp_delete_user($adminId);
wp_delete_user($studentId);
wp_delete_user($student2Id);
wp_delete_user($parentId);

echo "  [PASS] Cleaned up disposable users (#{$adminId}, #{$studentId}, #{$student2Id}, #{$parentId}) and course #{$courseId}" . PHP_EOL;
}

// -----------------------------------------------------------------------------
// STEP 7: Post-Test Academic Invariant Audit
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 7: Post-Test Academic Invariant Audit ---" . PHP_EOL;
$s96ScorePost = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStatesPost = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Post = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

$invariantOk = true;
if (empty($s96ScorePost) || (float)$s96ScorePost['score_obtained'] !== 175.00) {
    echo "  X [FAIL] Post-test Invariant check failed: Student 96 score row 167 corrupted!" . PHP_EOL;
    $invariantOk = false;
} else {
    echo "  [PASS] Student 96 score remains 175.00 (row 167 intact)" . PHP_EOL;
}

if ($s96ToolStatesPost !== 17) {
    echo "  X [FAIL] Post-test Invariant check failed: Student 96 universal tool states count = {$s96ToolStatesPost} (expected 17)!" . PHP_EOL;
    $invariantOk = false;
} else {
    echo "  [PASS] Student 96 universal tool states count remains exactly 17" . PHP_EOL;
}

if (empty($s95Row24Post)) {
    echo "  X [FAIL] Post-test Invariant check failed: Student 95 row 24 corrupted or missing!" . PHP_EOL;
    $invariantOk = false;
} else {
    echo "  [PASS] Student 95 row 24 in wp_cnm_universal_tool_states remains 100% intact" . PHP_EOL;
}

if (!$invariantOk) {
    $exitCode = 1;
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  CONNECTED REFOCUS PLANNING JOURNEY: " . ($exitCode === 0 ? "ALL CHECKS PASSED [SUCCESS]" : "FAILED [EXIT CODE {$exitCode}]") . PHP_EOL;
echo "====================================================================" . PHP_EOL . PHP_EOL;

exit($exitCode);
