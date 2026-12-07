<?php
declare(strict_types=1);

/**
 * REINFORCE Slice 5 Browser Runner — Resources, Cheat Sheets & Contextual Doubts
 *
 * Seeds disposable fixtures, then executes Headless Chrome CDP verification (1440x900, 390x844, 320px):
 * Reference library hub, faceted type tabs & search, resource detail modal,
 * canonical bookmark toggle, contextual doubt drawer (draft + submit),
 * mobile touch targets (>=44px), unentitled lock state, and parent observer privacy redaction.
 *
 * Fixtures are always cleaned in finally; DB invariants are audited before and after.
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\DoubtRepository;
use CNM\Dashboard\Database\Reinforce\ReinforceResourceRepository;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;
$logBuffer = '';

function logRf5(string $msg): void {
    global $logBuffer;
    $logBuffer .= $msg . PHP_EOL;
    fwrite(STDOUT, $msg . PHP_EOL);
}

function rf5Ok(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logRf5("  [PASS] {$msg}");
    } else {
        $failed++;
        logRf5("  [FAIL] {$msg}");
    }
}

function rf5PurgeUsers(array $ids): void {
    global $wpdb, $p;
    foreach ($ids as $uid) {
        $uid = (int) $uid;
        if ($uid <= 0) {
            continue;
        }
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_lesson_bookmarks WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_doubts WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_doubt_action_receipts WHERE actor_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_doubt_replies WHERE author_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_universal_tool_states WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id = %d OR student_id = %d", $uid, $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlements WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlement_audit_log WHERE student_id = %d OR actor_id = %d", $uid, $uid));
        wp_delete_user($uid);
    }
}

logRf5("\n====================================================================");
logRf5("  REINFORCE SLICE 5 (RESOURCES & DOUBTS) BROWSER RUNNER");
logRf5("====================================================================\n");

$container = Container::getInstance();
$courseRepo = $container->make(CourseRepository::class);
$entRepo    = $container->make(EntitlementRepository::class);

// Section 0: Orphan purge
foreach ($wpdb->get_col("SELECT id FROM {$p}cnm_courses WHERE slug LIKE 'rf5brw-%'") as $ocId) {
    $courseRepo->deleteCourse((int) $ocId);
}
$wpdb->query("DELETE FROM {$p}cnm_reinforce_resources WHERE is_test_fixture = 1 OR resource_uid LIKE 'rf5brw_%'");
rf5PurgeUsers($wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'rf5brw%'"));

// Section 1: Pre-run DB Invariant Verification
logRf5("--- Section 1: Pre-Run Database Invariant Verification ---");
$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
rf5Ok($s96ScoreBefore !== null && (float) $s96ScoreBefore['score_obtained'] === 175.00, 'Student 96 score row 167 = 175.00 preserved');
rf5Ok($s96ToolsBefore === 17, 'Student 96 universal tool states count = 17 preserved');
rf5Ok($s95Row24Before !== null && $s95Row24Before['tool_type'] === 'power_planner', 'Student 95 row 24 power_planner preserved');
rf5Ok($rev336Before === 2, 'Founder review history 336/337 preserved');

// Section 2: Seed Disposable Browser Fixtures
logRf5("\n--- Section 2: Seeding Disposable Browser Fixtures ---");
$suffix = substr(md5(uniqid('rf5brw_', true)), 0, 8);
$userIds = [];
$courseIds = [];
$resourceUids = [];
$evidenceDir = dirname(__DIR__, 2) . '/founder_evidence/reinforce_slice5';
if (!is_dir($evidenceDir)) {
    @mkdir($evidenceDir, 0777, true);
}

function rf5Make(string $name, string $role, string $suffix, array &$bucket): int {
    $uid = wp_create_user("{$name}_{$suffix}", 'TestPass123!', "{$name}_{$suffix}@test.local");
    (new WP_User($uid))->set_role($role);
    update_user_meta($uid, 'cnm_onboarding_completed', 1);
    update_user_meta($uid, 'cnm_target_exam', 'JEE');
    $bucket[] = $uid;
    return $uid;
}

try {
    $studentId = rf5Make('rf5brw_stu', 'student', $suffix, $userIds);
    $unentId   = rf5Make('rf5brw_unent', 'student', $suffix, $userIds);
    $parentId  = rf5Make('rf5brw_par', 'parent', $suffix, $userIds);
    $adminId   = rf5Make('rf5brw_adm', 'administrator', $suffix, $userIds);

    $entRepo->grantEntitlement($studentId, 'reinforce', ['source' => 'test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($unentId, 'reconnect', ['source' => 'test', 'is_unlimited' => true]);

    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'  => $parentId,
        'student_id' => $studentId,
        'created_at' => current_time('mysql', true),
    ]);

    wp_set_current_user($studentId);
    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
    wp_set_current_user($unentId);
    $unentitledCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($unentId, time() + 3600, 'logged_in');
    wp_set_current_user($parentId);
    $parentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentId, time() + 3600, 'logged_in');
    wp_set_current_user(0);

    // Create course and lesson
    $courseId = $courseRepo->createCourse([
        'title'        => 'RF5 Browser Course ' . $suffix,
        'slug'         => 'rf5brw-course-' . $suffix,
        'product_code' => 'reinforce',
        'status'       => 'published',
        'created_by'   => $adminId,
    ]);
    $courseIds[] = $courseId;

    $secId = $courseRepo->createSection(['course_id' => $courseId, 'title' => 'Mechanics & Waves', 'sort_order' => 1]);
    $lessonId = $courseRepo->createLesson([
        'course_id'        => $courseId,
        'section_id'       => $secId,
        'title'            => 'RF5 Browser Lesson',
        'media_reference'  => 'electrostatics.mp4',
        'duration_seconds' => 600,
        'status'           => 'published',
        'sort_order'       => 1,
    ]);

    // Seed resources
    $resRepo = new ReinforceResourceRepository($wpdb);
    $resRepo->assertSchema();

    $uidCheat = "rf5brw_cs_{$suffix}";
    $resRepo->createResource([
        'resource_uid'    => $uidCheat,
        'course_id'       => $courseId,
        'lesson_id'       => $lessonId,
        'subject_key'     => 'physics',
        'chapter_title'   => 'Mechanics',
        'resource_type'   => 'cheat_sheet',
        'title'           => 'Rigid Body Dynamics Cheat Sheet',
        'summary'         => 'Moment of inertia tensors, rolling without slipping, and angular momentum conservation.',
        'status'          => 'published',
        'sort_order'      => 1,
        'is_test_fixture' => 1,
    ]);
    $resourceUids[] = $uidCheat;

    $uidDiag = "rf5brw_diag_{$suffix}";
    $resRepo->createResource([
        'resource_uid'    => $uidDiag,
        'course_id'       => $courseId,
        'lesson_id'       => $lessonId,
        'subject_key'     => 'physics',
        'chapter_title'   => 'Waves',
        'resource_type'   => 'concept_diagram',
        'title'           => 'Doppler Shift Acoustic Wavefront Diagram',
        'summary'         => 'Compressed spherical wavefronts, Mach cone angle, and relative observer velocity vector.',
        'status'          => 'published',
        'sort_order'      => 2,
        'is_test_fixture' => 1,
    ]);
    $resourceUids[] = $uidDiag;

    $uidForm = "rf5brw_form_{$suffix}";
    $resRepo->createResource([
        'resource_uid'    => $uidForm,
        'course_id'       => $courseId,
        'lesson_id'       => $lessonId,
        'subject_key'     => 'mathematics',
        'chapter_title'   => 'Calculus',
        'resource_type'   => 'formula_sheet',
        'title'           => 'Differential Equations Quick Reference',
        'summary'         => 'Integrating factor formulas, Bernoulli forms, and second-order linear roots.',
        'status'          => 'published',
        'sort_order'      => 3,
        'is_test_fixture' => 1,
    ]);
    $resourceUids[] = $uidForm;

    // Seed 1 existing student doubt
    $doubtRepo = new DoubtRepository($wpdb);
    $doubtRepo->createDoubt([
        'student_id'     => $studentId,
        'course_id'      => $courseId,
        'lesson_id'      => $lessonId,
        'title'          => 'Wavefront compression at supersonic speeds',
        'content'        => 'Can the observer hear the sound before the Mach cone arrives?',
        'action_id'      => 'act_seed_' . $suffix,
        'reference_type' => 'concept_visual',
        'source_id'      => $uidDiag,
        'source_title'   => 'Doppler Shift Acoustic Wavefront Diagram',
    ]);

    rf5Ok($lessonId > 0 && count($resourceUids) === 3, "Seeded fixtures: student #{$studentId}, parent #{$parentId}, resources (" . implode(', ', $resourceUids) . ")");

    // Section 3: Headless Chrome CDP Verification
    logRf5("\n--- Section 3: Headless Chrome CDP Verification ---");
    $jsScript = __DIR__ . '/ReinforceSlice5ResourcesBrowserTest.js';
    $cmd = 'node "' . $jsScript . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --unentitled-cookie "' . $unentitledCookie . '"'
        . ' --parent-cookie "' . $parentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --lesson-id "' . $lessonId . '"'
        . ' --resource-uid "' . $uidCheat . '"'
        . ' --evidence-dir "' . $evidenceDir . '"';

    $outFile = tempnam(sys_get_temp_dir(), 'cnm_rf5_out_');
    $errFile = tempnam(sys_get_temp_dir(), 'cnm_rf5_err_');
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
                logRf5('  [TIMEOUT] Browser suite exceeded 190 seconds. Terminating.');
                proc_terminate($proc);
                break;
            }
            usleep(250000);
        }
        proc_close($proc);
    }

    $outContent = file_exists($outFile) ? (string) file_get_contents($outFile) : '';
    $errContent = file_exists($errFile) ? (string) file_get_contents($errFile) : '';
    @unlink($outFile);
    @unlink($errFile);

    if ($outContent !== '') {
        logRf5($outContent);
    }
    if ($errContent !== '') {
        logRf5("STDERR:\n" . $errContent);
    }

    rf5Ok($exit === 0, "ReinforceSlice5ResourcesBrowserTest.js exited with 0");

} finally {
    // Section 4: Fixture Teardown
    logRf5("\n--- Section 4: Fixture Teardown ---");
    foreach ($resourceUids as $rUid) {
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_reinforce_resources WHERE resource_uid = %s", $rUid));
    }
    foreach ($courseIds as $cId) {
        $courseRepo->deleteCourse((int) $cId);
    }
    rf5PurgeUsers($userIds);
    logRf5("  [OK] Cleaned fixtures and test users");
}

// Section 5: Post-Run Invariants
logRf5("\n--- Section 5: Post-Run Database Invariant Verification ---");
$s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
rf5Ok($s96ScoreAfter !== null && (float) $s96ScoreAfter['score_obtained'] === 175.00, 'Student 96 score row 167 = 175.00 post-run verified');
rf5Ok($s96ToolsAfter === 17, 'Student 96 universal tool states count = 17 post-run verified');
rf5Ok($s95Row24After !== null && $s95Row24After['tool_type'] === 'power_planner', 'Student 95 row 24 power_planner post-run verified');
rf5Ok($rev336After === 2, 'Founder review history 336/337 post-run verified');
rf5Ok(empty($wpdb->last_error), 'Zero database errors across browser run');

logRf5("\n====================================================================");
logRf5("  REINFORCE SLICE 5 BROWSER RUNNER SUMMARY");
logRf5("  Passed: {$passed} | Failed: {$failed}");
logRf5("====================================================================\n");

file_put_contents($evidenceDir . '/runner_log.txt', $logBuffer);

if ($failed > 0) {
    exit(1);
}
exit(0);
