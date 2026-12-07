<?php
declare(strict_types=1);

/**
 * REINFORCE Slice 2 Browser Runner — Practice Home & Topic Map
 *
 * Orchestrates Headless Chrome CDP verification across Desktop (1440x900),
 * Mobile (390x844), and Compact Mobile (320px) viewports:
 * 1. REINFORCE Home (#cnmReinforceHome, /dashboard/reinforce):
 *    - Header hero, target exam pill, practice stats grid
 *    - Suggested next action hero card (#cnm-reinforce-suggested-action)
 *    - Continue practice in-progress set (#cnm-reinforce-continue-section)
 *    - Published sets grid (#cnm-published-sets-grid) with subject tabs
 *    - Touch target >= 44x44px and zero horizontal overflow
 * 2. REINFORCE Topic & Practice Map (#cnmReinforceMap, /dashboard/reinforce/map):
 *    - Back to Home navigation button (#cnm-btn-return-home)
 *    - Search input (#cnm-map-search-input) and dropdown filters (exam, subject, chapter, skill, status)
 *    - Subject -> Chapter -> Sets hierarchy with honest concept prerequisite badges
 *    - Launch practice CTA buttons
 *    - Touch target >= 44x44px and zero horizontal overflow
 * 3. Unentitled student gate:
 *    - Honest unentitled card (#cnm-reinforce-unentitled-card) without 500 error
 * 4. Preservation of historical academic database invariants before and after test.
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\EntitlementRepository;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;
$logBuffer = '';

function logRf2(string $msg): void {
    global $logBuffer;
    $logBuffer .= $msg . PHP_EOL;
    fwrite(STDOUT, $msg . PHP_EOL);
}

function rf2Ok(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logRf2("  [PASS] {$msg}");
    } else {
        $failed++;
        logRf2("  [FAIL] {$msg}");
    }
}

logRf2("\n====================================================================");
logRf2("  REINFORCE SLICE 2 (HOME & TOPIC MAP) BROWSER RUNNER");
logRf2("====================================================================\n");

$container  = Container::getInstance();
$courseRepo = $container->make(CourseRepository::class);
$chkRepo    = $container->make(CheckpointRepository::class);
$entRepo    = $container->make(EntitlementRepository::class);

// -----------------------------------------------------------------------------
// SECTION 0: Pre-Purge Any Orphaned Fixtures
// -----------------------------------------------------------------------------
$orphanCourses = $wpdb->get_col("SELECT id FROM {$p}cnm_courses WHERE slug LIKE 'rf2-brw-%'");
foreach ($orphanCourses as $ocId) {
    $ocId = (int) $ocId;
    $chkIds = $wpdb->get_col($wpdb->prepare(
        "SELECT chk.id FROM {$p}cnm_checkpoints chk
         INNER JOIN {$p}cnm_course_lessons l ON l.id = chk.lesson_id
         WHERE l.course_id = %d",
        $ocId
    ));
    foreach ($chkIds as $chkId) {
        $chkId = (int) $chkId;
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_attempts WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoints WHERE id = %d", $chkId));
    }
    $courseRepo->deleteCourse($ocId);
}

$orphanUsers = $wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'rf2_brw_%'");
foreach ($orphanUsers as $ouId) {
    $ouId = (int) $ouId;
    $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id = %d OR student_id = %d", $ouId, $ouId));
    $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlements WHERE student_id = %d", $ouId));
    $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlement_audit_log WHERE student_id = %d OR actor_id = %d", $ouId, $ouId));
    wp_delete_user($ouId);
}

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Run Database Invariants Check
// -----------------------------------------------------------------------------
logRf2("--- Section 1: Pre-Run Database Invariant Verification ---");

$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

rf2Ok($s96ScoreBefore !== null && (float)$s96ScoreBefore['score_obtained'] === 175.00, "Student 96 score row 167 = 175.00 preserved");
rf2Ok($s96ToolsBefore === 17, "Student 96 universal tool states count = 17 preserved");
rf2Ok($s95Row24Before !== null && $s95Row24Before['tool_type'] === 'power_planner', "Student 95 row 24 power_planner preserved");
rf2Ok($rev336Before === 2, "Founder review history 336/337 preserved");

// -----------------------------------------------------------------------------
// SECTION 2: Seed Disposable Fixtures
// -----------------------------------------------------------------------------
logRf2("\n--- Section 2: Seeding Disposable Browser Fixtures ---");

$suffix = substr(md5(uniqid('rf2_brw_', true)), 0, 8);
$disposableUserIds = [];
$disposableCourseIds = [];
$disposableLessonIds = [];
$disposableCheckpointIds = [];

$evidenceDir = dirname(__DIR__, 2) . '/founder_evidence/reinforce_slice2';
if (!is_dir($evidenceDir)) {
    @mkdir($evidenceDir, 0777, true);
}

try {
    // Student A (Entitled to reinforce)
    $studentAId = wp_create_user("rf2_brw_stu_{$suffix}", 'TestPass123!', "rf2_brw_stu_{$suffix}@test.local");
    (new WP_User($studentAId))->set_role('student');
    update_user_meta($studentAId, 'cnm_onboarding_completed', 1);
    update_user_meta($studentAId, 'cnm_target_exam', 'JEE');
    $entRepo->grantEntitlement($studentAId, 'reinforce', ['source' => 'browser_test', 'is_unlimited' => true]);
    $disposableUserIds[] = $studentAId;

    // Student Unentitled (No reinforce entitlement)
    $studentUnentId = wp_create_user("rf2_brw_unent_{$suffix}", 'TestPass123!', "rf2_brw_unent_{$suffix}@test.local");
    (new WP_User($studentUnentId))->set_role('student');
    update_user_meta($studentUnentId, 'cnm_onboarding_completed', 1);
    update_user_meta($studentUnentId, 'cnm_target_exam', 'NEET');
    $entRepo->grantEntitlement($studentUnentId, 'reconnect', ['source' => 'browser_test', 'is_unlimited' => true]);
    $disposableUserIds[] = $studentUnentId;

    // Generate WordPress session cookies for both users
    wp_set_current_user($studentAId);
    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentAId, time() + 3600, 'logged_in');

    wp_set_current_user($studentUnentId);
    $unentitledCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentUnentId, time() + 3600, 'logged_in');

    // Admin user for publishing
    $adminId = wp_create_user("rf2_brw_adm_{$suffix}", 'TestPass123!', "rf2_brw_adm_{$suffix}@test.local");
    (new WP_User($adminId))->set_role('administrator');
    $disposableUserIds[] = $adminId;

    // 1. RECONNECT Concept Course & Lesson
    $recCourseId = $courseRepo->createCourse([
        'title'        => 'Physics: Mechanics Concepts ' . $suffix,
        'slug'         => 'rf2-brw-rec-mech-' . $suffix,
        'product_code' => 'reconnect',
        'status'       => 'published',
        'created_by'   => $adminId,
    ]);
    $disposableCourseIds[] = $recCourseId;

    $recSecId = $courseRepo->createSection(['course_id' => $recCourseId, 'title' => 'C1', 'sort_order' => 1]);
    $recLessonId = $courseRepo->createLesson([
        'course_id'        => $recCourseId,
        'section_id'       => $recSecId,
        'title'            => 'Concept: Newton Laws of Motion',
        'media_reference'  => 'concept_nlm.mp4',
        'duration_seconds' => 720,
        'status'           => 'published',
        'sort_order'       => 1,
    ]);
    $disposableLessonIds[] = $recLessonId;

    $courseRepo->saveLessonMeta($recLessonId, [
        'subject_id'   => 2,
        'topic_id'     => 2,
        'sub_topic_id' => 3,
        'exam_track'   => 'jee',
    ]);

    // Mark concept as watched by Student A
    $wpdb->insert("{$p}cnm_lecture_progress", [
        'student_id'       => $studentAId,
        'course_id'        => $recCourseId,
        'lesson_id'        => $recLessonId,
        'watched_seconds'  => 700,
        'duration_seconds' => 720,
        'is_completed'     => 1,
        'last_played_at'   => current_time('mysql'),
    ]);

    // 2. REINFORCE Practice Course
    $rfCourseId = $courseRepo->createCourse([
        'title'        => 'Physics: Problem Solving Masterclass ' . $suffix,
        'slug'         => 'rf2-brw-rf-solve-' . $suffix,
        'product_code' => 'reinforce',
        'status'       => 'published',
        'created_by'   => $adminId,
    ]);
    $disposableCourseIds[] = $rfCourseId;

    $rfSecId = $courseRepo->createSection(['course_id' => $rfCourseId, 'title' => 'P1', 'sort_order' => 1]);

    // Set 1: Linked to watched concept
    $rfLesson1Id = $courseRepo->createLesson([
        'course_id'        => $rfCourseId,
        'section_id'       => $rfSecId,
        'title'            => 'NLM: Friction & Pulley Dynamics Set',
        'media_reference'  => 'solve_nlm.mp4',
        'duration_seconds' => 900,
        'status'           => 'published',
        'sort_order'       => 1,
    ]);
    $disposableLessonIds[] = $rfLesson1Id;

    $courseRepo->saveLessonMeta($rfLesson1Id, [
        'subject_id'               => 2,
        'topic_id'                 => 2,
        'sub_topic_id'             => 3,
        'linked_concept_lesson_id' => $recLessonId,
        'skill_tag'                => 'fundamental',
        'exam_track'               => 'jee',
    ]);

    $chk1Data = $chkRepo->createOrUpdateCheckpoint($rfLesson1Id, [
        'title'              => 'NLM Pulley Practice Set',
        'description'        => 'Core DPP with 2 questions',
        'passing_percentage' => 60.00,
        'questions'          => [
            [
                'question_text'     => 'Find acceleration of 2kg and 3kg masses on frictionless pulley.',
                'choices'           => [
                    ['id' => 'A', 'text' => '1.96 m/s^2'],
                    ['id' => 'B', 'text' => '2.5 m/s^2'],
                    ['id' => 'C', 'text' => '3.2 m/s^2'],
                    ['id' => 'D', 'text' => '4.0 m/s^2'],
                ],
                'correct_choice_id' => 'A',
                'explanation'       => 'Formula: a = (m2 - m1)g / (m1 + m2) = 1*9.8/5 = 1.96 m/s^2.',
                'sort_order'        => 1,
            ],
        ],
    ], $adminId);
    $chk1Id = (int) $chk1Data['id'];
    $disposableCheckpointIds[] = $chk1Id;
    $chkRepo->publishCheckpoint($chk1Id);

    // Set 2: In-progress set
    $rfLesson2Id = $courseRepo->createLesson([
        'course_id'        => $rfCourseId,
        'section_id'       => $rfSecId,
        'title'            => 'Work, Power & Energy: Variable Force Drill',
        'media_reference'  => 'solve_wpe.mp4',
        'duration_seconds' => 1000,
        'status'           => 'published',
        'sort_order'       => 2,
    ]);
    $disposableLessonIds[] = $rfLesson2Id;

    $courseRepo->saveLessonMeta($rfLesson2Id, [
        'subject_id'   => 2,
        'topic_id'     => 2,
        'sub_topic_id' => 3,
        'skill_tag'    => 'core',
        'exam_track'   => 'jee',
    ]);

    $chk2Data = $chkRepo->createOrUpdateCheckpoint($rfLesson2Id, [
        'title'              => 'WPE Variable Force Set',
        'description'        => 'Advanced Drill',
        'passing_percentage' => 60.00,
        'questions'          => [
            [
                'question_text'     => 'Calculate work done by force F = 2x from x=0 to x=3m.',
                'choices'           => [
                    ['id' => 'A', 'text' => '6 J'],
                    ['id' => 'B', 'text' => '9 J'],
                    ['id' => 'C', 'text' => '12 J'],
                    ['id' => 'D', 'text' => '18 J'],
                ],
                'correct_choice_id' => 'B',
                'explanation'       => 'Integral of 2x dx from 0 to 3 is x^2 evaluated from 0 to 3 = 9 J.',
                'sort_order'        => 1,
            ],
        ],
    ], $adminId);
    $chk2Id = (int) $chk2Data['id'];
    $disposableCheckpointIds[] = $chk2Id;
    $chkRepo->publishCheckpoint($chk2Id);

    // Create in-progress attempt for Student A on Set 2
    $wpdb->insert("{$p}cnm_checkpoint_attempts", [
        'checkpoint_id'  => $chk2Id,
        'lesson_id'      => $rfLesson2Id,
        'student_id'     => $studentAId,
        'attempt_number' => 1,
        'status'         => 'in_progress',
        'score_obtained' => 0.0,
        'correct_count'  => 0,
        'total_questions'=> 1,
        'created_at'     => current_time('mysql'),
        'updated_at'     => current_time('mysql'),
    ]);

    rf2Ok(true, "Seeded test fixtures: Student A (#{$studentAId}), REINFORCE sets (#{$rfLesson1Id}, #{$rfLesson2Id})");

    // -------------------------------------------------------------------------
    // SECTION 3: Execute Headless Chrome CDP Verification
    // -------------------------------------------------------------------------
    logRf2("\n--- Section 3: Headless Chrome CDP Verification ---");
    $jsScript = __DIR__ . '/ReinforceSlice2BrowserTest.js';

    $cmd = 'node "' . $jsScript . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --unentitled-cookie "' . $unentitledCookie . '"'
        . ' --student-id "' . $studentAId . '"'
        . ' --lesson1-id "' . $rfLesson1Id . '"'
        . ' --lesson2-id "' . $rfLesson2Id . '"'
        . ' --evidence-dir "' . $evidenceDir . '"';

    $childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_rf2_out_');
    $childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_rf2_err_');
    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDev, 'r'],
        1 => ['file', $childStdoutFile, 'wb'],
        2 => ['file', $childStderrFile, 'wb'],
    ];

    $browserExitCode = 1;
    $process = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (is_resource($process)) {
        $startTime = microtime(true);
        while (true) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                $browserExitCode = (int) $status['exitcode'];
                break;
            }
            if ((microtime(true) - $startTime) > 180) {
                logRf2("  [TIMEOUT] Browser suite exceeded 180 seconds. Terminating.");
                proc_terminate($process);
                break;
            }
            usleep(250000);
        }
        proc_close($process);
    }

    $jsOut = file_exists($childStdoutFile) ? (string) file_get_contents($childStdoutFile) : '';
    $jsErr = file_exists($childStderrFile) ? (string) file_get_contents($childStderrFile) : '';
    @unlink($childStdoutFile);
    @unlink($childStderrFile);

    if (!empty($jsOut)) {
        logRf2($jsOut);
    }
    if (!empty($jsErr)) {
        logRf2("[NODE STDERR] " . $jsErr);
    }

    rf2Ok($browserExitCode === 0, "Headless Chrome browser runner finished with exit code 0");

} catch (\Throwable $e) {
    rf2Ok(false, "Exception in browser runner setup: " . $e->getMessage());
} finally {
    // -------------------------------------------------------------------------
    // SECTION 4: Teardown Disposable Fixtures
    // -------------------------------------------------------------------------
    logRf2("\n--- Section 4: Cleaning Up Disposable Fixtures ---");

    foreach ($disposableCheckpointIds as $cid) {
        $cid = (int) $cid;
        if ($cid > 0) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d", $cid));
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_attempts WHERE checkpoint_id = %d", $cid));
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoints WHERE id = %d", $cid));
        }
    }

    foreach ($disposableLessonIds as $lid) {
        $lid = (int) $lid;
        if ($lid > 0) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_lecture_progress WHERE lesson_id = %d", $lid));
            delete_option("cnm_lesson_meta_{$lid}");
        }
    }

    foreach ($disposableCourseIds as $cid) {
        $cid = (int) $cid;
        if ($cid > 0) {
            $courseRepo->deleteCourse($cid);
        }
    }

    foreach ($disposableUserIds as $uid) {
        $uid = (int) $uid;
        if ($uid > 0) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id = %d OR student_id = %d", $uid, $uid));
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlements WHERE student_id = %d", $uid));
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlement_audit_log WHERE student_id = %d OR actor_id = %d", $uid, $uid));
            wp_delete_user($uid);
        }
    }

    // -------------------------------------------------------------------------
    // SECTION 5: Post-Run Database Invariants Check
    // -------------------------------------------------------------------------
    logRf2("\n--- Section 5: Post-Run Database Invariant Verification ---");

    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    rf2Ok($s96ScoreAfter !== null && (float)$s96ScoreAfter['score_obtained'] === 175.00, "Student 96 score row 167 = 175.00 intact post-run");
    rf2Ok($s96ToolsAfter === 17, "Student 96 universal tool states count = 17 intact post-run");
    rf2Ok($s95Row24After !== null && $s95Row24After['tool_type'] === 'power_planner', "Student 95 row 24 power_planner intact post-run");
    rf2Ok($rev336After === 2, "Founder review history 336/337 intact post-run");
}

logRf2("\n====================================================================");
logRf2("  REINFORCE SLICE 2 BROWSER RUNNER SUMMARY: {$passed} Passed, {$failed} Failed");
logRf2("====================================================================\n");

$reportFile = $evidenceDir . '/browser_runner_summary.log';
@file_put_contents($reportFile, $logBuffer);

if ($failed > 0) {
    exit(1);
}
exit(0);
