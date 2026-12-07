<?php
declare(strict_types=1);

/**
 * RECONNECT v1 Slice 1 Browser Runner — Authoring Pipeline & Admin Metadata Management
 *
 * Orchestrates Headless Chrome CDP verification across Desktop (1440x900), Mobile (390x844),
 * and Compact Mobile (320px) for:
 * 1. Admin screen rendering at /admin/reconnect-authoring
 * 2. Curriculum tree navigation
 * 3. 6 publishing readiness validation gates
 * 4. Multi-tab editor navigation (Core, Video, Visuals/Formulas, PEE, Concept Check, Preview)
 * 5. Entitlement-aware Student Experience simulation
 * 6. Dirty-draft localStorage recovery
 * 7. Responsive layouts, >=44px touch targets, zero overflow, and DB invariants
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\Services\Reconnect\ReconnectAuthoringService;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\CheckpointRepository;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;
$logBuffer = '';

function logSlice1(string $msg): void {
    global $logBuffer;
    $logBuffer .= $msg . PHP_EOL;
    fwrite(STDOUT, $msg . PHP_EOL);
}

function rsb1Ok(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logSlice1("  [PASS] {$msg}");
    } else {
        $failed++;
        logSlice1("  [FAIL] {$msg}");
    }
}

logSlice1("\n====================================================================");
logSlice1("  RECONNECT v1 SLICE 1 (AUTHORING PIPELINE) BROWSER RUNNER");
logSlice1("====================================================================\n");

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Run Historical Database Invariants Verification
// -----------------------------------------------------------------------------
logSlice1("--- Section 1: Pre-Run Historical Invariants Verification ---");

$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

rsb1Ok($s96ScoreBefore && abs((float) $s96ScoreBefore['score_obtained'] - 175.00) < 0.01, 'Pre-check: Student 96 score row 167 = 175.00');
rsb1Ok($s96ToolsBefore === 17, 'Pre-check: Student 96 universal tool states count = 17');
rsb1Ok(!empty($s95Row24Before) && ($s95Row24Before['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Pre-check: Student 95 row 24 intact');
rsb1Ok($rev336Before === 2, 'Pre-check: Founder review rows 336 and 337 intact');

if ($failed > 0) {
    fwrite(STDERR, "FATAL: Pre-run database invariant verification failed. Aborting runner.\n");
    exit(1);
}

$evidenceDir = dirname(__DIR__, 2) . '/founder_evidence/reconnect_slice1';
if (!is_dir($evidenceDir)) {
    @mkdir($evidenceDir, 0777, true);
}

$suffix = substr(md5(uniqid('s1_brw_', true)), 0, 8);
$container = Container::getInstance();
$courseRepo = $container->make(CourseRepository::class);
$chkRepo = $container->make(CheckpointRepository::class);
$authoringService = $container->make(ReconnectAuthoringService::class);

$wpdb->query("DELETE FROM {$p}cnm_course_sections WHERE course_id IN (1683, 1684)");
$wpdb->query("DELETE FROM {$p}cnm_course_lessons WHERE course_id IN (1683, 1684)");
delete_option('cnm_course_meta_1683');
delete_option('cnm_course_meta_1684');

$createdCourseIds = [];
$createdUserIds   = [];

try {
    // -------------------------------------------------------------------------
    // SECTION 2: Seed Disposable Admin User & Course Content
    // -------------------------------------------------------------------------
    logSlice1("\n--- Section 2: Seed Disposable Admin User & Authoring Content ---");

    $adminUser = wp_create_user("s1_brw_adm_{$suffix}", 'Pass123!@#', "s1_brw_adm_{$suffix}@test.local");
    $uAdmin = new \WP_User($adminUser);
    $uAdmin->set_role('administrator');
    $createdUserIds[] = $adminUser;

    // Generate Auth Cookies for Admin
    $expiration = time() + 3600;
    $manager = \WP_Session_Tokens::get_instance($adminUser);
    $token = $manager->create($expiration);
    $logged_in_cookie = wp_generate_auth_cookie($adminUser, $expiration, 'logged_in', $token);
    $adminCookie = LOGGED_IN_COOKIE . '=' . rawurlencode($logged_in_cookie);

    // Seed RECONNECT Course
    $courseId = $courseRepo->createCourse([
        'title'           => "Mechanics & Calculus Foundations ({$suffix})",
        'slug'            => "mechanics-calc-{$suffix}",
        'product_code'    => 'reconnect',
        'status'          => 'published',
        'is_test_fixture' => 1,
    ]);
    $createdCourseIds[] = $courseId;

    $secId = $courseRepo->createSection([
        'course_id'  => $courseId,
        'title'      => "Kinematics & Trajectory Geometry",
        'sort_order' => 1,
    ]);

    // Seed REINFORCE Practice Course for canonical linkage
    $rfCourseId = $courseRepo->createCourse([
        'title'           => "REINFORCE Practice Drills ({$suffix})",
        'slug'            => "rf-drills-{$suffix}",
        'product_code'    => 'reinforce',
        'status'          => 'published',
        'is_test_fixture' => 1,
    ]);
    $createdCourseIds[] = $rfCourseId;

    $rfSecId = $courseRepo->createSection([
        'course_id'  => $rfCourseId,
        'title'      => "Problem Sets",
        'sort_order' => 1,
    ]);

    $rfLessonId = $courseRepo->createLesson([
        'course_id'       => $rfCourseId,
        'section_id'      => $rfSecId,
        'title'           => "Kinematics Independent Drill 1",
        'slug'            => "kinematics-drill-1-{$suffix}",
        'status'          => 'published',
        'media_reference' => 'rf-fixture-01',
        'duration_seconds'=> 600,
        'sort_order'      => 1,
        'is_test_fixture' => 1,
    ]);

    // Retrieve valid subtopic ID from taxonomy
    $tax = $authoringService->getAcademicTaxonomyTree();
    $subTopicId = !empty($tax[0]['topics'][0]['subtopics'][0]['sub_topic_id'])
        ? (int) $tax[0]['topics'][0]['subtopics'][0]['sub_topic_id']
        : (int) $wpdb->get_var("SELECT sub_topic_id FROM {$p}cnm_academic_sub_topics LIMIT 1");

    // Seed Lesson 1 (Complete)
    $lesson1Id = $authoringService->createLesson([
        'section_id' => $secId,
        'title'      => "Projectile Trajectory & Apex Proof",
        'slug'       => "projectile-trajectory-proof-{$suffix}",
        'sort_order' => 1,
    ]);

    $authoringService->saveMedia($lesson1Id, [
        'video_url' => 'https://cdn.example.com/videos/projectile-01.mp4',
        'duration'  => 780,
    ]);
    $authoringService->saveCaptions($lesson1Id, [
        'captions_url' => 'https://cdn.example.com/captions/projectile-01.vtt',
    ]);

    // Update metadata with sub_topic_id and linked_practice_lesson_id
    $authoringService->updateLesson($lesson1Id, [
        'sub_topic_id'              => $subTopicId,
        'linked_practice_lesson_id' => $rfLessonId,
    ]);

    // Add Concept Visual with durable visual_id
    $authoringService->saveVisual($lesson1Id, [
        'id'       => 'vis_apex_01',
        'title'    => 'Parabolic Vector Apex Breakdown',
        'caption'  => 'Vertical velocity component is strictly zero at apex.',
        'alt_text' => 'Vector breakdown diagram',
        'url'      => 'https://cdn.example.com/visuals/apex.png',
        'labels'   => ['vy = 0 at apex', 'vx = constant'],
    ]);

    // Add Formula Cards with conditions & durable formula_id
    $authoringService->saveFormulaCards($lesson1Id, [
        [
            'id'              => 'fc_1',
            'title'           => 'Apex Flight Time',
            'formula'         => 't_{apex} = \\frac{u \\sin(\\theta)}{g}',
            'conditions'      => 'Valid when launch plane is flat and uniform g acts.',
            'validity_bounds' => '0 <= theta <= 90 deg',
            'caveats'         => 'Do not use when air drag is non-zero.',
            'units'           => 'seconds (s)',
        ]
    ]);

    // Add PEE Spec
    $authoringService->savePeeSpec($lesson1Id, [
        'prompt'                 => 'How does flight time change if launch angle increases from 30 deg to 60 deg?',
        'expected_observations'  => 'Flight time increases by factor of sqrt(3).',
        'conceptual_explanation' => 'Vertical initial velocity component vy = u*sin(theta) governs time in air.',
        'variable_sliders'       => [
            ['name' => 'theta', 'min' => 0, 'max' => 90, 'default' => 45],
        ],
    ]);

    // Add Checkpoint
    $chkRepo->createOrUpdateCheckpoint($lesson1Id, [
        'title'           => 'Apex Concept Check',
        'type'            => 'lesson_quiz',
        'pass_percentage' => 80,
        'questions'       => [
            [
                'question_text'    => 'What is the vertical velocity at the trajectory peak?',
                'explanation'      => 'At maximum height, the particle instantaneously reverses vertical direction.',
                'choices'          => [
                    ['id' => 'c1', 'text' => '0 m/s', 'choice_text' => '0 m/s', 'is_correct' => true],
                    ['id' => 'c2', 'text' => 'Initial speed u', 'choice_text' => 'Initial speed u', 'is_correct' => false],
                ],
                'correct_choice_id'=> 'c1',
            ]
        ],
    ], $adminUser);

    rsb1Ok(true, "Seeded test course (#{$courseId}) and lesson (#{$lesson1Id}) with video, visual, formulas, PEE, and checkpoint");

    // -------------------------------------------------------------------------
    // SECTION 3: Execute Headless Chrome CDP Test Script
    // -------------------------------------------------------------------------
    logSlice1("\n--- Section 3: Execute Headless Chrome CDP Verification ---");
    $jsScript = __DIR__ . '/ReconnectSlice1AuthoringBrowserTest.js';

    $cmd = 'node "' . $jsScript . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --admin-cookie "' . $adminCookie . '"'
        . ' --lesson-id "' . $lesson1Id . '"'
        . ' --evidence-dir "' . $evidenceDir . '"';

    $childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_rs1_out_');
    $childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_rs1_err_');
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
                $pid = (int) $status['pid'];
                if (PHP_OS_FAMILY === 'Windows' && $pid > 0) {
                    @exec("taskkill /PID {$pid} /T /F 2>&1");
                }
                $browserExitCode = 124;
                break;
            }
            usleep(150000);
        }
        @proc_close($process);
    }

    if (is_file($childStdoutFile)) {
        $outTxt = (string) file_get_contents($childStdoutFile);
        if ($outTxt !== '') {
            foreach (explode("\n", rtrim($outTxt, "\r\n")) as $line) {
                logSlice1(rtrim($line, "\r"));
            }
        }
        @unlink($childStdoutFile);
    }

    if (is_file($childStderrFile)) {
        $errTxt = (string) file_get_contents($childStderrFile);
        if ($errTxt !== '') {
            foreach (explode("\n", rtrim($errTxt, "\r\n")) as $line) {
                logSlice1("[STDERR] " . rtrim($line, "\r"));
            }
        }
        @unlink($childStderrFile);
    }

    rsb1Ok($browserExitCode === 0, "Headless Chrome browser runner exited with code 0 (success)");

} finally {
    // -------------------------------------------------------------------------
    // SECTION 4: Cleanup Disposable Fixtures
    // -------------------------------------------------------------------------
    logSlice1("\n--- Section 4: Cleanup Disposable Test Fixtures ---");

    foreach ($createdCourseIds as $cid) {
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id IN (SELECT id FROM {$p}cnm_checkpoints WHERE lesson_id IN (SELECT id FROM {$p}cnm_course_lessons WHERE section_id IN (SELECT id FROM {$p}cnm_course_sections WHERE course_id = %d)))", $cid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoints WHERE lesson_id IN (SELECT id FROM {$p}cnm_course_lessons WHERE section_id IN (SELECT id FROM {$p}cnm_course_sections WHERE course_id = %d))", $cid));
        $courseRepo->deleteCourse($cid);
    }

    foreach ($createdUserIds as $uidToDelete) {
        wp_delete_user($uidToDelete);
    }
}

// -----------------------------------------------------------------------------
// SECTION 5: Post-Run Historical Database Invariants Verification
// -----------------------------------------------------------------------------
logSlice1("\n--- Section 5: Post-Run Historical Invariants Verification ---");

$s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

rsb1Ok($s96ScoreAfter && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01, 'Post-check: Student 96 score row 167 = 175.00');
rsb1Ok($s96ToolsAfter === 17, 'Post-check: Student 96 universal tool states count = 17');
rsb1Ok(!empty($s95Row24After) && ($s95Row24After['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Post-check: Student 95 row 24 intact');
rsb1Ok($rev336After === 2, 'Post-check: Founder review rows 336 and 337 intact');

logSlice1("\n====================================================================");
logSlice1("  RECONNECT SLICE 1 BROWSER RUNNER TOTAL: {$passed} Passed, {$failed} Failed");
logSlice1("====================================================================\n");

file_put_contents($evidenceDir . '/raw_browser_runner.log', $logBuffer);

if ($failed > 0) {
    exit(1);
}
