<?php
declare(strict_types=1);

/**
 * REINFORCE Slice 4 Browser Runner — Timed Drills & Mistake/Reassessment Queue
 *
 * Seeds disposable fixtures, then runs Headless Chrome CDP verification (1440x900, 390x844, 320px):
 * hub, server-timed drill (reload + cross-tab stale 409), locked results, assisted feedback,
 * mistake queue (REFOCUS-linked), unentitled gate and parent observer redaction.
 * Fixtures are always cleaned in finally; DB invariants are checked before and after.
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

function logRf4(string $msg): void {
    global $logBuffer;
    $logBuffer .= $msg . PHP_EOL;
    fwrite(STDOUT, $msg . PHP_EOL);
}

function rf4Ok(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logRf4("  [PASS] {$msg}");
    } else {
        $failed++;
        logRf4("  [FAIL] {$msg}");
    }
}

function rf4PurgeUsers(array $ids): void {
    global $wpdb, $p;
    foreach ($ids as $uid) {
        $uid = (int) $uid;
        if ($uid <= 0) {
            continue;
        }
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_reinforce_drills WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_practice_reassessment_attempts WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_practice_reassessments WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_practice_events WHERE student_id = %d", $uid));
        if ($wpdb->get_var("SHOW TABLES LIKE '{$p}cnm_win_vault'") === "{$p}cnm_win_vault") {
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_win_vault WHERE student_id = %d", $uid));
        }
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id = %d OR student_id = %d", $uid, $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlements WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlement_audit_log WHERE student_id = %d OR actor_id = %d", $uid, $uid));
        wp_delete_user($uid);
    }
}

logRf4("\n====================================================================");
logRf4("  REINFORCE SLICE 4 (DRILLS & REASSESSMENT) BROWSER RUNNER");
logRf4("====================================================================\n");

$container  = Container::getInstance();
$courseRepo = $container->make(CourseRepository::class);
$chkRepo    = $container->make(CheckpointRepository::class);
$entRepo    = $container->make(EntitlementRepository::class);

// Section 0: orphan purge
foreach ($wpdb->get_col("SELECT id FROM {$p}cnm_courses WHERE slug LIKE 'rf4brw-%'") as $ocId) {
    foreach ($wpdb->get_col($wpdb->prepare(
        "SELECT chk.id FROM {$p}cnm_checkpoints chk INNER JOIN {$p}cnm_course_lessons l ON l.id = chk.lesson_id WHERE l.course_id = %d",
        (int) $ocId
    )) as $chkId) {
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d", (int) $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_attempts WHERE checkpoint_id = %d", (int) $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoints WHERE id = %d", (int) $chkId));
    }
    $courseRepo->deleteCourse((int) $ocId);
}
rf4PurgeUsers($wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'rf4brw%'"));

// Section 1: pre-run invariants
logRf4("--- Section 1: Pre-Run Database Invariant Verification ---");
$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
rf4Ok($s96ScoreBefore !== null && (float) $s96ScoreBefore['score_obtained'] === 175.00, 'Student 96 score row 167 = 175.00 preserved');
rf4Ok($s96ToolsBefore === 17, 'Student 96 universal tool states count = 17 preserved');
rf4Ok($s95Row24Before !== null && $s95Row24Before['tool_type'] === 'power_planner', 'Student 95 row 24 power_planner preserved');
rf4Ok($rev336Before === 2, 'Founder review history 336/337 preserved');

// Section 2: seed
logRf4("\n--- Section 2: Seeding Disposable Browser Fixtures ---");
$suffix = substr(md5(uniqid('rf4brw_', true)), 0, 8);
$userIds = [];
$courseIds = [];
$lessonIds = [];
$checkpointIds = [];
$evidenceDir = dirname(__DIR__, 2) . '/founder_evidence/reinforce_slice4';
if (!is_dir($evidenceDir)) {
    @mkdir($evidenceDir, 0777, true);
}

function rf4Make(string $name, string $role, string $suffix, array &$bucket): int {
    $uid = wp_create_user("{$name}_{$suffix}", 'TestPass123!', "{$name}_{$suffix}@test.local");
    (new WP_User($uid))->set_role($role);
    update_user_meta($uid, 'cnm_onboarding_completed', 1);
    update_user_meta($uid, 'cnm_target_exam', 'JEE');
    $bucket[] = $uid;
    return $uid;
}

try {
    $studentId = rf4Make('rf4brw_stu', 'student', $suffix, $userIds);
    $unentId   = rf4Make('rf4brw_unent', 'student', $suffix, $userIds);
    $parentId  = rf4Make('rf4brw_par', 'parent', $suffix, $userIds);
    $adminId   = rf4Make('rf4brw_adm', 'administrator', $suffix, $userIds);

    $entRepo->grantEntitlement($studentId, 'reinforce', ['source' => 'browser_test_rf4', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($unentId, 'reconnect', ['source' => 'browser_test_rf4', 'is_unlimited' => true]);
    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id' => $parentId, 'student_id' => $studentId, 'relationship_type' => 'parent', 'created_at' => current_time('mysql'),
    ]);

    wp_set_current_user($studentId);
    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    wp_set_current_user($unentId);
    $unentitledCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($unentId, time() + 3600, 'logged_in');
    wp_set_current_user($parentId);
    $parentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');
    wp_set_current_user(0);

    $courseId = $courseRepo->createCourse([
        'title' => 'RF4B Drill Course ' . $suffix, 'slug' => 'rf4brw-drills-' . $suffix,
        'product_code' => 'reinforce', 'status' => 'published', 'created_by' => $adminId,
    ]);
    $courseIds[] = $courseId;
    $secId = $courseRepo->createSection(['course_id' => $courseId, 'title' => 'P1', 'sort_order' => 1]);
    $lessonId = $courseRepo->createLesson([
        'course_id' => $courseId, 'section_id' => $secId, 'title' => 'RF4B Drill Lesson',
        'media_reference' => 'rf4b.mp4', 'duration_seconds' => 600, 'status' => 'published', 'sort_order' => 1,
    ]);
    $lessonIds[] = $lessonId;
    $courseRepo->saveLessonMeta($lessonId, ['subject_id' => 2, 'topic_id' => 2, 'sub_topic_id' => 3, 'skill_tag' => 'core', 'exam_track' => 'jee']);

    $mk = fn(string $text, string $correct, string $secret) => [
        'question_text' => $text,
        'choices' => [['id' => 'A', 'text' => 'Option A'], ['id' => 'B', 'text' => 'Option B'], ['id' => 'C', 'text' => 'Option C']],
        'correct_choice_id' => $correct,
        'explanation' => $secret,
    ];
    $chk = $chkRepo->createOrUpdateCheckpoint($lessonId, [
        'title' => 'RF4B Set', 'description' => 'Browser drill set', 'passing_percentage' => 60.00,
        'questions' => [
            $mk('RF4B question one', 'A', 'RF4BSECRET explanation one'),
            $mk('RF4B question two', 'B', 'RF4BSECRET explanation two'),
        ],
    ], $adminId);
    $chkId = (int) $chk['id'];
    $checkpointIds[] = $chkId;
    $chkRepo->publishCheckpoint($chkId);

    rf4Ok($lessonId > 0 && $chkId > 0, "Seeded fixtures: student #{$studentId}, lesson #{$lessonId}, checkpoint #{$chkId}");

    // Section 3: Chrome CDP
    logRf4("\n--- Section 3: Headless Chrome CDP Verification ---");
    $jsScript = __DIR__ . '/ReinforceSlice4DrillsBrowserTest.js';
    $cmd = 'node "' . $jsScript . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --unentitled-cookie "' . $unentitledCookie . '"'
        . ' --parent-cookie "' . $parentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --lesson-id "' . $lessonId . '"'
        . ' --evidence-dir "' . $evidenceDir . '"';

    $outFile = tempnam(sys_get_temp_dir(), 'cnm_rf4_out_');
    $errFile = tempnam(sys_get_temp_dir(), 'cnm_rf4_err_');
    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [0 => ['file', $nullDev, 'r'], 1 => ['file', $outFile, 'wb'], 2 => ['file', $errFile, 'wb']];

    $exit = 1;
    $proc = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (is_resource($proc)) {
        $start = microtime(true);
        while (true) {
            $st = proc_get_status($proc);
            if (!$st['running']) {
                $exit = (int) $st['exitcode'];
                break;
            }
            if ((microtime(true) - $start) > 190) {
                logRf4('  [TIMEOUT] Browser suite exceeded 190 seconds. Terminating.');
                proc_terminate($proc);
                break;
            }
            usleep(250000);
        }
        proc_close($proc);
    }
    $jsOut = file_exists($outFile) ? (string) file_get_contents($outFile) : '';
    $jsErr = file_exists($errFile) ? (string) file_get_contents($errFile) : '';
    @unlink($outFile);
    @unlink($errFile);
    if ($jsOut !== '') {
        logRf4($jsOut);
    }
    if ($jsErr !== '') {
        logRf4('[NODE STDERR] ' . $jsErr);
    }
    rf4Ok($exit === 0, 'Headless Chrome browser runner finished with exit code 0');
} catch (\Throwable $e) {
    rf4Ok(false, 'Exception in browser runner setup: ' . $e->getMessage());
} finally {
    // Section 4: teardown
    logRf4("\n--- Section 4: Cleaning Up Disposable Fixtures ---");
    wp_set_current_user(0);
    rf4PurgeUsers($userIds);
    foreach ($checkpointIds as $cid) {
        $cid = (int) $cid;
        if ($cid > 0) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d", $cid));
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_attempts WHERE checkpoint_id = %d", $cid));
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoints WHERE id = %d", $cid));
        }
    }
    foreach ($lessonIds as $lid) {
        delete_option('cnm_lesson_meta_' . (int) $lid);
    }
    foreach ($courseIds as $cid) {
        $courseRepo->deleteCourse((int) $cid);
    }
    rf4Ok((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'rf4brw%'") === 0, 'Zero leftover rf4brw users');
    rf4Ok((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_courses WHERE slug LIKE 'rf4brw-%'") === 0, 'Zero leftover rf4brw courses');
    rf4Ok((int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_reinforce_drills WHERE title LIKE 'RF4B %'") === 0, 'Zero leftover RF4B drill rows');

    // Section 5: post-run invariants
    logRf4("\n--- Section 5: Post-Run Database Invariant Verification ---");
    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
    rf4Ok($s96ScoreAfter !== null && (float) $s96ScoreAfter['score_obtained'] === 175.00, 'Student 96 score row 167 = 175.00 intact post-run');
    rf4Ok($s96ToolsAfter === 17, 'Student 96 universal tool states count = 17 intact post-run');
    rf4Ok($s95Row24After !== null && $s95Row24After['tool_type'] === 'power_planner', 'Student 95 row 24 power_planner intact post-run');
    rf4Ok($rev336After === 2, 'Founder review history 336/337 intact post-run');
}

logRf4("\n====================================================================");
logRf4("  REINFORCE SLICE 4 BROWSER RUNNER SUMMARY: {$passed} Passed, {$failed} Failed");
logRf4("====================================================================\n");
@file_put_contents($evidenceDir . '/browser_runner_summary.log', $logBuffer);
exit($failed > 0 ? 1 : 0);
