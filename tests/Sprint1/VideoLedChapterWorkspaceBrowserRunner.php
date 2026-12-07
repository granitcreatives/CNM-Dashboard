<?php
declare(strict_types=1);

/**
 * CNM LMS Video-Led Chapter Workspace Real Browser Journey Runner
 *
 * Launches Headless Chrome CDP to execute the full student learning journey:
 * 1. Open entitled lesson player in video-led chapter workspace.
 * 2. Assert dominant 16:9 video container and controls bar (speed toggle, fullscreen, captions, scrubber).
 * 3. Interact with controls: play/pause, cycle playback speed to 1.25x.
 * 4. Save moment (bookmark) at timestamp, assert instant chip, click chip to jump, verify DB persistence.
 * 5. Open contextual doubt form, assert stable locked timestamp pill (@ 00:00), submit doubt, verify server success.
 * 6. Switch to Checkpoint tab, answer Q1 correctly and Q2 incorrectly, save progress, submit evaluation.
 * 7. Assert results panel (50% score, NEEDS REVIEW outcome badge, detailed question review with explanation).
 * 8. Add mistake to spaced revision queue, verify button status updates.
 * 9. Assert Next Learning Action card is present and links to Lesson 2 without invented content.
 * 10. Switch to mobile (390x844), assert zero horizontal scroll overflow, verify mobile chapter outline drawer.
 * 11. Capture Desktop and Mobile screenshots for founder evidence.
 * 12. Verify all academic invariants remain 100% intact.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  CNM LMS SPRINT 1: VIDEO-LED CHAPTER WORKSPACE REAL BROWSER JOURNEY " . PHP_EOL;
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
$chkRepo    = $container->make(\CNM\Dashboard\Database\CheckpointRepository::class);

$uidSuffix = substr(md5(uniqid('ws_brw', true)), 0, 8);

// Admin User
$adminUname = 'adm_ws_' . $uidSuffix;
$adminId = wp_create_user($adminUname, 'AdminPass123!', $adminUname . '@test.local');
$adminUser = new WP_User($adminId);
$adminUser->set_role('administrator');

// Entitled Student 1 (Primary)
$studUname = 'stu_ws1_' . $uidSuffix;
$studentId = wp_create_user($studUname, 'StudentPass123!', $studUname . '@test.local');
$studentUser = new WP_User($studentId);
$studentUser->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'admin_grant', 'is_unlimited' => true]);

// Entitled Student 2 (Draft Isolation & Session Expiry)
$stud2Uname = 'stu_ws2_' . $uidSuffix;
$student2Id = wp_create_user($stud2Uname, 'StudentPass123!', $stud2Uname . '@test.local');
$student2User = new WP_User($student2Id);
$student2User->set_role('student');
update_user_meta($student2Id, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($student2Id, 'reconnect', ['source' => 'admin_grant', 'is_unlimited' => true]);

echo "  [PASS] Created disposable users (Admin #{$adminId}, Student 1 #{$studentId}, Student 2 #{$student2Id})" . PHP_EOL;

// Course & Section
$courseId = $courseRepo->createCourse([
    'title'                    => 'Fluid Mechanics Workspace ' . $uidSuffix,
    'slug'                     => 'fluid-mechanics-ws-' . $uidSuffix,
    'product_code'             => 'reconnect',
    'status'                   => 'published',
    'is_test_fixture'          => 1,
    'completion_threshold_pct' => 80,
    'created_by'               => $adminId,
]);

$sectionId = $courseRepo->createSection([
    'course_id'  => $courseId,
    'title'      => 'Chapter 1: Fluid Properties & Streamlines',
    'sort_order' => 1,
]);

// Lesson 1: Target lesson
$lesson1Id = $courseRepo->createLesson([
    'course_id'                 => $courseId,
    'section_id'                => $sectionId,
    'title'                     => 'Bernoulli Principle & Streamlines ' . $uidSuffix,
    'slug'                      => 'bernoulli-streamlines-' . $uidSuffix,
    'duration_seconds'          => 300,
    'media_reference'           => 'sample_lecture.mp4',
    'status'                    => 'published',
    'sort_order'                => 1,
    'completion_threshold_pct'  => 80,
]);

// Lesson 2: Next sequential lesson
$lesson2Id = $courseRepo->createLesson([
    'course_id'                 => $courseId,
    'section_id'                => $sectionId,
    'title'                     => 'Torricelli Law & Orifice Flow ' . $uidSuffix,
    'slug'                      => 'torricelli-orifice-flow-' . $uidSuffix,
    'duration_seconds'          => 420,
    'media_reference'           => 'sample_lecture.mp4',
    'status'                    => 'published',
    'sort_order'                => 2,
    'completion_threshold_pct'  => 80,
]);

echo "  [PASS] Created Course #{$courseId}, Section #{$sectionId}, Lesson 1 #{$lesson1Id}, Lesson 2 #{$lesson2Id}" . PHP_EOL;

// Create and publish Checkpoint on Lesson 1
$chk = $chkRepo->createOrUpdateCheckpoint($lesson1Id, [
    'title'              => 'Fluid Properties Validation Checkpoint',
    'passing_percentage' => 75.00,
], $adminId);
$chkId = (int) $chk['id'];

$chkRepo->saveQuestions($chkId, [
    [
        'order_index'        => 1,
        'question_text'      => 'What are the dimensions of dynamic viscosity?',
        'choices'            => [
            ['id' => 'A', 'text' => 'M L^-1 T^-1'],
            ['id' => 'B', 'text' => 'M L^-1 T^-2'],
            ['id' => 'C', 'text' => 'M L^2 T^-1'],
            ['id' => 'D', 'text' => 'M L^-2 T^-1'],
        ],
        'correct_choice_id'  => 'A',
        'explanation'        => 'Dynamic viscosity has dimensions [M L^-1 T^-1] (Pa*s).',
    ],
    [
        'order_index'        => 2,
        'question_text'      => 'For an ideal fluid, what is the shear stress?',
        'choices'            => [
            ['id' => 'A', 'text' => 'Infinite'],
            ['id' => 'B', 'text' => 'Proportional to velocity'],
            ['id' => 'C', 'text' => 'Zero'],
            ['id' => 'D', 'text' => 'Undefined'],
        ],
        'correct_choice_id'  => 'C',
        'explanation'        => 'An ideal fluid is inviscid, meaning dynamic viscosity is zero, hence shear stress is zero.',
    ],
]);
$chkRepo->publishCheckpoint($chkId);

echo "  [PASS] Created and published Checkpoint #{$chkId} with 2 questions" . PHP_EOL;

// -----------------------------------------------------------------------------
// STEP 3: Generate Student Auth Cookies
// -----------------------------------------------------------------------------
$studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
$student2Cookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($student2Id, time() + 3600, 'logged_in');

// -----------------------------------------------------------------------------
// STEP 4: Launch Headless Chrome Real Browser Test
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 4: Executing Real Browser Journey in Headless Chrome ---" . PHP_EOL;
$jsScript = __DIR__ . '/VideoLedChapterWorkspaceBrowserTest.js';
$evidenceDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/founder_evidence';
$artifactDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/founder_evidence';

$cmd = 'node "' . $jsScript . '"'
    . ' --student-cookie "' . $studentCookie . '"'
    . ' --student2-cookie "' . $student2Cookie . '"'
    . ' --course-id "' . $courseId . '"'
    . ' --lesson-id "' . $lesson1Id . '"'
    . ' --lesson2-id "' . $lesson2Id . '"'
    . ' --evidence-dir "' . $evidenceDir . '"'
    . ' --artifact-dir "' . $artifactDir . '"';

$logDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'scratch';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0777, true);
}
$childStdoutFile = $logDir . DIRECTORY_SEPARATOR . "chapter_ws_child_{$uidSuffix}.stdout.log";
$childStderrFile = $logDir . DIRECTORY_SEPARATOR . "chapter_ws_child_{$uidSuffix}.stderr.log";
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
                $tkOut = $logDir . DIRECTORY_SEPARATOR . "tk_ws_{$uidSuffix}.tmp";
                $tkErr = $logDir . DIRECTORY_SEPARATOR . "tk_ws_{$uidSuffix}.err.tmp";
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

// 5.1 Bookmark Records (4s and 10s)
$bm4 = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_lesson_bookmarks WHERE student_id = %d AND lesson_id = %d AND timestamp_seconds = 4 LIMIT 1",
    $studentId, $lesson1Id
), ARRAY_A);
if (!empty($bm4)) {
    echo "  [PASS] Server-backed saved moment (4s bookmark) persisted: ID #{$bm4['id']}" . PHP_EOL;
} else {
    echo "  X [FAIL] 4s saved moment record not found in database!" . PHP_EOL;
    $exitCode = 1;
}

$bm10 = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_lesson_bookmarks WHERE student_id = %d AND lesson_id = %d AND timestamp_seconds = 10 LIMIT 1",
    $studentId, $lesson1Id
), ARRAY_A);
if (!empty($bm10)) {
    echo "  [PASS] Server-backed saved moment (10s retry bookmark) persisted: ID #{$bm10['id']}" . PHP_EOL;
} else {
    echo "  X [FAIL] 10s retry saved moment record not found in database!" . PHP_EOL;
    $exitCode = 1;
}

$bm25 = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_lesson_bookmarks WHERE student_id = %d AND lesson_id = %d AND timestamp_seconds = 25",
    $studentId, $lesson1Id
), ARRAY_A);
if (count($bm25) === 1) {
    echo "  [PASS] Ambiguous commit retry bookmark (25s) persisted exactly ONCE: ID #{$bm25[0]['id']}" . PHP_EOL;
} else {
    echo "  X [FAIL] Expected exactly 1 bookmark at 25s, found " . count($bm25) . PHP_EOL;
    $exitCode = 1;
}

// 5.2 Contextual Doubt Record (Accurate 6s timestamp lock & 401 recovered doubt)
$doubtRecord = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_doubts WHERE student_id = %d AND lesson_id = %d AND video_timestamp_seconds = 6 LIMIT 1",
    $studentId, $lesson1Id
), ARRAY_A);
if (!empty($doubtRecord)) {
    echo "  [PASS] Contextual timestamped doubt persisted with exact form-opening timestamp (6s): ID #{$doubtRecord['id']}, Title: '{$doubtRecord['title']}', Status: {$doubtRecord['status']}" . PHP_EOL;
} else {
    echo "  X [FAIL] Doubt record with locked 6s timestamp not found in database!" . PHP_EOL;
    $exitCode = 1;
}

$doubt401 = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_doubts WHERE student_id = %d AND lesson_id = %d AND title LIKE %s LIMIT 1",
    $studentId, $lesson1Id, '%Navier-Stokes convective%'
), ARRAY_A);
if (!empty($doubt401)) {
    echo "  [PASS] 401 Session recovery doubt persisted: ID #{$doubt401['id']}, Title: '{$doubt401['title']}'" . PHP_EOL;
} else {
    echo "  X [FAIL] 401 recovered doubt record not found in database!" . PHP_EOL;
    $exitCode = 1;
}

// 5.2B Ambiguous Doubt Commit & Retry Record
$ambiguousDoubtRecords = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_doubts WHERE student_id = %d AND lesson_id = %d AND title = %s",
    $studentId, $lesson1Id, 'Poiseuille centerline velocity gradient'
), ARRAY_A);

if (count($ambiguousDoubtRecords) === 1) {
    $d = $ambiguousDoubtRecords[0];
    echo "  [PASS] Ambiguous commit retry doubt persisted exactly ONCE: ID #{$d['id']}, Action ID: '{$d['action_id']}', Timestamp: {$d['video_timestamp_seconds']}s" . PHP_EOL;
} else {
    echo "  X [FAIL] Expected exactly 1 doubt record for 'Poiseuille centerline velocity gradient', found " . count($ambiguousDoubtRecords) . PHP_EOL;
    $exitCode = 1;
}

$hackedCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_doubts WHERE student_id = %d AND lesson_id = %d AND title LIKE %s",
    $studentId, $lesson1Id, '%HACKED%'
));
if ($hackedCount === 0) {
    echo "  [PASS] Zero mutated client records committed (no title/content mutation allowed during retry)" . PHP_EOL;
} else {
    echo "  X [FAIL] Found {$hackedCount} illegally mutated doubt records in database!" . PHP_EOL;
    $exitCode = 1;
}

// 5.3 Checkpoint Attempt Record (50.00% score)
$attemptRecord = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id = %d AND checkpoint_id = %d LIMIT 1",
    $studentId, $chkId
), ARRAY_A);
if (!empty($attemptRecord) && (float)$attemptRecord['score_percentage'] === 50.00 && $attemptRecord['status'] === 'completed') {
    echo "  [PASS] Checkpoint attempt evaluated & persisted: ID #{$attemptRecord['id']}, Score: {$attemptRecord['score_percentage']}%, Status: {$attemptRecord['status']}" . PHP_EOL;
} else {
    echo "  X [FAIL] Checkpoint attempt record mismatch: " . json_encode($attemptRecord) . PHP_EOL;
    $exitCode = 1;
}

// 5.4 Spaced Revision Item Record
$revRecord = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}cnm_review_items WHERE student_id = %d LIMIT 1",
    $studentId
), ARRAY_A);
if (!empty($revRecord)) {
    echo "  [PASS] Spaced revision queue record persisted: ID #{$revRecord['id']}, UID: '{$revRecord['item_uid']}', Title: '{$revRecord['concept_title']}'" . PHP_EOL;
} else {
    echo "  X [FAIL] Spaced revision record not found in database!" . PHP_EOL;
    $exitCode = 1;
}
} catch (Throwable $runnerErr) {
    echo PHP_EOL . 'RUNNER ERROR: ' . $runnerErr->getMessage() . PHP_EOL;
    if ($exitCode === 0) {
        $exitCode = 1;
    }
} finally {
// -----------------------------------------------------------------------------
// STEP 6: Cleanup Disposable Test Fixtures
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 6: Cleaning Up Disposable Test Fixtures ---" . PHP_EOL;
$wpdb->delete("{$wpdb->prefix}cnm_lesson_bookmarks", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_lesson_bookmarks", ['student_id' => $student2Id]);
$wpdb->delete("{$wpdb->prefix}cnm_doubts", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_doubts", ['student_id' => $student2Id]);
$wpdb->delete("{$wpdb->prefix}cnm_review_items", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_review_items", ['student_id' => $student2Id]);
$wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['checkpoint_id' => $chkId]);
$wpdb->delete("{$wpdb->prefix}cnm_checkpoint_questions", ['checkpoint_id' => $chkId]);
$wpdb->delete("{$wpdb->prefix}cnm_checkpoints", ['id' => $chkId]);
$courseRepo->deleteCourse((int) $courseId);

$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $student2Id]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlement_audit_log", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlement_audit_log", ['student_id' => $student2Id]);
$wpdb->delete("{$wpdb->prefix}cnm_lecture_progress", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_lecture_progress", ['student_id' => $student2Id]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $student2Id]);
$wpdb->delete("{$wpdb->prefix}cnm_learning_ledger", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_learning_ledger", ['student_id' => $student2Id]);
$courseRepo->deleteCourse($courseId);
wp_delete_user($adminId);
wp_delete_user($studentId);
wp_delete_user($student2Id);

echo "  [PASS] Cleaned up disposable users, course, lessons, checkpoint, bookmarks, doubts, and review items." . PHP_EOL;
}

// -----------------------------------------------------------------------------
// STEP 7: Verify Post-Test Invariants
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 7: Post-Test Invariant Verification ---" . PHP_EOL;
$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$postS96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);

if ($postS96Score['score_obtained'] !== $s96Score['score_obtained'] || $postS96ToolStates !== 17 || $postS95Row24['updated_at'] !== $s95Row24['updated_at']) {
    die("FATAL: Invariant post-check failed!" . PHP_EOL);
}
echo "  [PASS] Academic Invariants 100% intact post-test." . PHP_EOL;

if ($exitCode !== 0) {
    exit(1);
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  VIDEO-LED CHAPTER WORKSPACE REAL BROWSER JOURNEY: ALL CHECKS PASSED!" . PHP_EOL;
echo "====================================================================" . PHP_EOL;
exit(0);
