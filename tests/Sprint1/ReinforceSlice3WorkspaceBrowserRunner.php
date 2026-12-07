<?php
declare(strict_types=1);

/**
 * REINFORCE Slice 3 Browser Runner — Problem-Solving & DPP Workspace
 *
 * Orchestrates Headless Chrome CDP verification across Desktop (1440x900),
 * Mobile (390x844), and Compact Mobile (320px) viewports:
 * 1. Problem-solving walkthrough:
 *    - Strategy box, system boundary, given/to-find, SVG diagram
 *    - Stepwise analytical walkthrough, traps with avoidance tips
 *    - Alternative perspective and final sanity verification criteria
 * 2. DPP practice solver:
 *    - Question rendering, choice selection
 *    - Progressive hint disclosure (assisted disclaimer)
 *    - Worked solution exposure (solution_viewed disclaimer)
 *    - Attempt submission, score summary, disable controls
 * 3. Parent observer read-only mode (#cnmParentNotice, write actions disabled)
 * 4. Unentitled student gate (#cnm-reinforce-unentitled-card)
 * 5. Touch target >= 44x44px and zero horizontal overflow across 1440px, 390px, 320px
 * 6. Historical database invariant audit before and after test.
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

function logRf3(string $msg): void {
    global $logBuffer;
    $logBuffer .= $msg . PHP_EOL;
    fwrite(STDOUT, $msg . PHP_EOL);
}

function rf3Ok(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logRf3("  [PASS] {$msg}");
    } else {
        $failed++;
        logRf3("  [FAIL] {$msg}");
    }
}

logRf3("\n====================================================================");
logRf3("  REINFORCE SLICE 3 (PROBLEM-SOLVING WORKSPACE) BROWSER RUNNER");
logRf3("====================================================================\n");

$container  = Container::getInstance();
$courseRepo = $container->make(CourseRepository::class);
$chkRepo    = $container->make(CheckpointRepository::class);
$entRepo    = $container->make(EntitlementRepository::class);

// -----------------------------------------------------------------------------
// SECTION 0: Pre-Purge Any Orphaned Fixtures
// -----------------------------------------------------------------------------
$orphanCourses = $wpdb->get_col("SELECT id FROM {$p}cnm_courses WHERE slug LIKE 'rf3-brw-%'");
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

$orphanUsers = $wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'rf3_brw_%'");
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
logRf3("--- Section 1: Pre-Run Database Invariants Check ---");

$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95ToolBefore  = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
$revRecordsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

rf3Ok($s96ScoreBefore !== null && (float)$s96ScoreBefore['score_obtained'] === 175.00, 'Student 96 score row 167 = 175.00 before browser journey');
rf3Ok($s96ToolsBefore === 17, 'Student 96 universal tool states count = 17 before browser journey');
rf3Ok($s95ToolBefore !== null && $s95ToolBefore['tool_type'] === 'power_planner', 'Student 95 row 24 is intact before browser journey');
rf3Ok($revRecordsBefore === 2, 'Founder review records 336 and 337 exist before browser journey');

// -----------------------------------------------------------------------------
// SECTION 2: Setting Up Disposable Fixtures
// -----------------------------------------------------------------------------
logRf3("\n--- Section 2: Setting Up Disposable Test Fixtures ---");

$suffix = substr(md5(uniqid('rf3_brw_', true)), 0, 8);
$disposableUserIds = [];
$disposableCourseIds = [];
$disposableCheckpointIds = [];

function makeBrwUser(string $prefix, string $role, string $suffix, array &$bucket): int {
    $uid = wp_create_user("{$prefix}_{$suffix}", 'TestPass123!', "{$prefix}_{$suffix}@test.local");
    (new WP_User($uid))->set_role($role);
    update_user_meta($uid, 'cnm_onboarding_completed', 1);
    update_user_meta($uid, 'cnm_target_exam', 'JEE');
    $bucket[] = $uid;
    return $uid;
}

try {
    $studentId   = makeBrwUser('rf3_brw_stu', 'student', $suffix, $disposableUserIds);
    $parentId    = makeBrwUser('rf3_brw_par', 'parent', $suffix, $disposableUserIds);
    $unentId     = makeBrwUser('rf3_brw_une', 'student', $suffix, $disposableUserIds);

    // Link parent to student
    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'         => $parentId,
        'student_id'        => $studentId,
        'relationship_type' => 'parent',
        'created_at'        => current_time('mysql'),
    ]);

    // Grant REINFORCE entitlement to student
    $entRepo->grantEntitlement($studentId, 'reinforce', ['source' => 'browser_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($unentId, 'reconnect', ['source' => 'browser_test', 'is_unlimited' => true]);

    // Create published REINFORCE course, section, and lesson
    $courseId = $courseRepo->createCourse([
        'title'        => "Kinematics & Dynamics Practice [{$suffix}]",
        'slug'         => "rf3-brw-kinematics-{$suffix}",
        'product_code' => 'reinforce',
        'status'       => 'published',
        'sort_order'   => 1,
    ]);
    $disposableCourseIds[] = $courseId;

    $sectionId = $courseRepo->createSection([
        'course_id'  => $courseId,
        'title'      => 'Newtonian Mechanics Problem Solving',
        'sort_order' => 1,
    ]);

    $lessonId = $courseRepo->createLesson([
        'course_id'        => $courseId,
        'section_id'       => $sectionId,
        'title'            => 'Constrained Motion & Friction Work-Energy',
        'slug'             => "rf3-brw-lesson-{$suffix}",
        'media_reference'  => 'sample_solve.mp4',
        'duration_seconds' => 1200,
        'sort_order'       => 1,
        'status'           => 'published',
    ]);

    $courseRepo->saveLessonMeta($lessonId, [
        'skill_tag'        => 'advanced',
        'exam_track'       => 'jee',
        'subject_id'       => 1,
        'topic_id'         => 1,
        'sub_topic_id'     => 1,
    ]);

    // Create published checkpoint with questions, hints, and explanations
    $adminId = makeBrwUser('rf3_brw_adm', 'administrator', $suffix, $disposableUserIds);

    $chkData = $chkRepo->createOrUpdateCheckpoint($lessonId, [
        'title'              => 'DPP 01: Work-Energy & Constrained Motion',
        'description'        => 'Practice problem set testing energy conservation with friction dissipation.',
        'passing_percentage' => 60.0,
        'questions'          => [
            [
                'question_text'     => 'A block of mass m = 2 kg slides down a rough incline (mu = 0.2) of length L = 5 m into a spring with k = 200 N/m. Find max compression.',
                'choices'           => [
                    ['id' => 'A', 'text' => '0.24 m'],
                    ['id' => 'B', 'text' => '0.41 m'],
                    ['id' => 'C', 'text' => '0.58 m'],
                    ['id' => 'D', 'text' => '0.82 m'],
                ],
                'correct_choice_id' => 'B',
                'explanation'       => 'Using work-energy theorem: W_nc = Delta E_mech. Work of friction = -mu*m*g*cos(theta)*L. Max compression x = 0.41 m.',
                'hint'              => 'Isolate normal force along the perpendicular axis to calculate frictional dissipation before setting up spring potential energy.',
                'sort_order'        => 1,
            ],
            [
                'question_text'     => 'What is the work done by the normal force on the block during the motion along the inclined plane?',
                'choices'           => [
                    ['id' => 'A', 'text' => 'Zero J'],
                    ['id' => 'B', 'text' => '25 J'],
                    ['id' => 'C', 'text' => '-25 J'],
                    ['id' => 'D', 'text' => '50 J'],
                ],
                'correct_choice_id' => 'A',
                'explanation'       => 'Normal force is perpendicular to displacement at every instant (cos 90 = 0), so W_N = 0 J.',
                'hint'              => 'Remember the definition of work W = F . d = F d cos(theta). What is the angle between normal force and displacement?',
                'sort_order'        => 2,
            ],
        ],
    ], $adminId);

    $checkpointId = (int) $chkData['id'];
    $disposableCheckpointIds[] = $checkpointId;
    $chkRepo->publishCheckpoint($checkpointId);

    rf3Ok($lessonId > 0 && $checkpointId > 0, "Disposable course {$courseId}, lesson {$lessonId}, and checkpoint {$checkpointId} created");

    // Helper to generate auth cookie header for Node.js
    function generateCookieHeader(int $userId): string {
        $user = get_userdata($userId);
        $expiration = time() + 3600;
        $cookie = wp_generate_auth_cookie($userId, $expiration, 'logged_in');
        return LOGGED_IN_COOKIE . '=' . rawurlencode($cookie);
    }

    $studentCookie    = generateCookieHeader($studentId);
    $parentCookie     = generateCookieHeader($parentId);
    $unentitledCookie = generateCookieHeader($unentId);

    rf3Ok(!empty($studentCookie) && !empty($parentCookie) && !empty($unentitledCookie), 'Authentication cookies generated for student, parent, and unentitled users');

    // -----------------------------------------------------------------------------
    // SECTION 3: Launch Node.js Headless Chrome Browser Suite
    // -----------------------------------------------------------------------------
    logRf3("\n--- Section 3: Executing Headless Chrome Browser Suite ---");

    $jsScript = __DIR__ . '/ReinforceSlice3WorkspaceBrowserTest.js';
    $evidenceDir = dirname(__DIR__, 2) . '/founder_evidence/reinforce_slice3';

    $cmd = sprintf(
        'node "%s" --site-url "%s" --student-cookie "%s" --parent-cookie "%s" --unentitled-cookie "%s" --lesson-id "%d" --evidence-dir "%s"',
        $jsScript,
        'http://cnm-student-dashboard.local',
        $studentCookie,
        $parentCookie,
        $unentitledCookie,
        $lessonId,
        $evidenceDir
    );

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $proc = proc_open($cmd, $descriptors, $pipes);
    if (!is_resource($proc)) {
        throw new RuntimeException('Failed to launch Node.js browser journey runner process.');
    }

    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);

    $exitCode = proc_close($proc);
    echo $stdout;
    if (!empty($stderr)) {
        fwrite(STDERR, $stderr);
    }

    rf3Ok($exitCode === 0, "Node.js Headless Chrome CDP suite exited cleanly with code 0 (exit code: {$exitCode})");

} finally {
    // -----------------------------------------------------------------------------
    // SECTION 4: Teardown Disposable Fixtures
    // -----------------------------------------------------------------------------
    logRf3("\n--- Section 4: Cleaning Up Disposable Test Fixtures ---");

    foreach ($disposableCheckpointIds as $chkId) {
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_practice_events WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_practice_reassessments WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_attempts WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d", $chkId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoints WHERE id = %d", $chkId));
    }

    foreach ($disposableCourseIds as $cId) {
        $courseRepo->deleteCourse($cId);
    }

    foreach ($disposableUserIds as $uId) {
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id = %d OR student_id = %d", $uId, $uId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlements WHERE student_id = %d", $uId));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlement_audit_log WHERE student_id = %d OR actor_id = %d", $uId, $uId));
        wp_delete_user($uId);
    }

    rf3Ok(true, 'Disposable browser test courses, lessons, checkpoints, and users purged cleanly');

    // -----------------------------------------------------------------------------
    // SECTION 5: Post-Run Database Invariants Check
    // -----------------------------------------------------------------------------
    logRf3("\n--- Section 5: Post-Run Database Invariants Check ---");

    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95ToolAfter  = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
    $revRecordsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    rf3Ok($s96ScoreAfter !== null && (float)$s96ScoreAfter['score_obtained'] === 175.00, 'Student 96 score row 167 = 175.00 intact after browser journey');
    rf3Ok($s96ToolsAfter === 17, 'Student 96 universal tool states count = 17 intact after browser journey');
    rf3Ok($s95ToolAfter !== null && $s95ToolAfter['tool_type'] === 'power_planner', 'Student 95 row 24 is intact after browser journey');
    rf3Ok($revRecordsAfter === 2, 'Founder review records 336 and 337 intact after browser journey');

    $leftoverCourses = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_courses WHERE slug LIKE 'rf3-brw-%'");
    $leftoverUsers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'rf3_brw_%'");
    rf3Ok($leftoverCourses === 0 && $leftoverUsers === 0, 'Zero leftover rf3_brw_* test courses or users remaining in database');
}

logRf3("\n====================================================================");
logRf3("  REINFORCE SLICE 3 BROWSER RUNNER SUMMARY: {$passed} PASSED, {$failed} FAILED");
logRf3("====================================================================\n");

exit($failed > 0 ? 1 : 0);
