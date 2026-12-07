<?php
declare(strict_types=1);

/**
 * RECONNECT v1 Slice 4 Browser Runner
 *
 * Orchestrates Headless Chrome CDP verification across 1440x900, 390x844, and 320px for:
 * 1. Explicit Content Binding & Eligibility:
 *    - Configured lesson with published exploration renders Predict & Explore tab
 *    - Unrelated lesson without exploration binding omits Predict & Explore tab
 * 2. Concept Checks Flow & Recovery:
 *    - Authored questions with explanation timestamps (extracted from text and explicit)
 *    - Pre-submission payload scrubs keys, explanations, and timestamps
 *    - Student response preservation across reload (localStorage auto-save)
 *    - Recovery from rejected/failed request AND committed write with lost response
 *    - Server-side marking evaluates attempt against frozen snapshot without duplicate records
 *    - Answer key & explanation released ONLY at feedback step
 *    - Return to explanation (mm:ss) button seeking video to 00:24, keeping paused, and restoring focus
 * 3. Predict → Explore → Explain → Compare Flow & Recovery:
 *    - Moment of Inertia verification fixture explicitly bound to Lesson 1
 *    - Predict: Outcome withheld before prediction is confirmed; locked controls inert & excluded from focus
 *    - Authored key points & comparison choices withheld from HTML/JS/REST until explanation is confirmed
 *    - Prediction recovery across failed request and committed write with lost response
 *    - Explore: Interactive distance slider (r in [0.20, 2.00], step 0.05), steppers, presets, keyboard arrows
 *    - Numerical physics: r=0.50m -> I=0.5000 kg*m^2; r=1.00m -> I=2.0000 kg*m^2 (I = 2*m*r^2)
 *    - Server-confirmed Reset restores r=0.50m while preserving locked prediction
 *    - Explain: Private draft preserved across reload and failed request; authored key points & comparison revealed on submit
 *    - Reflection: Comparison choice saved
 *    - Return to lesson playback switches tab, preserves paused playback at current position, and restores focus
 * 4. Chapter Outline Check Card End-to-End:
 *    - Dedicated published Chapter 1 Understanding Check resolved canonically, link exercised end-to-end
 *    - Chapter 1 check result displayed separately from lesson check results
 *    - Chapter 2 without published chapter check displays "In preparation" with no start button
 * 5. Responsive Viewports & Cleanliness:
 *    - 1440x900 (Desktop) & 390x844 (Mobile) for check, feedback, prediction, exploration, and comparison states
 *    - 320px (Compact Mobile reflow without horizontal overflow)
 *    - 44px touch targets, scrolled into view before each screenshot, zero PHP warnings/notices or JS errors
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;
$logBuffer = '';

function logSlice4(string $msg): void {
    global $logBuffer;
    $logBuffer .= $msg . PHP_EOL;
    fwrite(STDOUT, $msg . PHP_EOL);
}

function rsb4Ok(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logSlice4("  [PASS] {$msg}");
    } else {
        $failed++;
        logSlice4("  [FAIL] {$msg}");
    }
}

logSlice4("\n====================================================================");
logSlice4("  RECONNECT v1 SLICE 4 BROWSER RUNNER");
logSlice4("====================================================================\n");

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Run Protected Invariant Verification
// -----------------------------------------------------------------------------
logSlice4("--- Section 1: Pre-Run Database Invariant Verification ---");
$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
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
rsb4Ok(true, 'Pre-run protected historical DB invariants verified intact');

$suffix = substr(md5(uniqid('rs4_brw_', true)), 0, 8);
$evidenceDir = dirname(__DIR__, 2) . '/founder_evidence/reconnect_slice4';
$artifactDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/founder_evidence/reconnect_slice4';
if (!is_dir($evidenceDir)) {
    @mkdir($evidenceDir, 0777, true);
}
if (!is_dir($artifactDir)) {
    @mkdir($artifactDir, 0777, true);
}

$container       = \CNM\Dashboard\App\Container::getInstance();
$courseRepo      = $container->make(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo         = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$progressRepo    = $container->make(\CNM\Dashboard\Database\LectureProgressRepository::class);
$chkRepo         = $container->make(\CNM\Dashboard\Database\CheckpointRepository::class);
$explorationRepo = $container->make(\CNM\Dashboard\Database\ExplorationRepository::class);

// Clean up any leftover rs4_brw_* fixtures
$leftoverCourses = $wpdb->get_col("SELECT id FROM {$p}cnm_courses WHERE slug LIKE 'rs4-brw-course-%'");
foreach ($leftoverCourses as $lcId) {
    $courseRepo->deleteCourse((int) $lcId);
}
$leftoverUsers = $wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'rs4_brw_%'");
foreach ($leftoverUsers as $luId) {
    $wpdb->delete("{$p}cnm_entitlements", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_checkpoint_attempts", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_checkpoints", ['created_by' => (int) $luId]);
    $wpdb->delete("{$p}cnm_universal_tool_states", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_parent_student_mappings", ['parent_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_parent_student_mappings", ['student_id' => (int) $luId]);
    wp_delete_user((int) $luId);
}

// -----------------------------------------------------------------------------
// SECTION 2: Seed Disposable Users, Course, Lessons, Checkpoints & Exploration
// -----------------------------------------------------------------------------
logSlice4("\n--- Section 2: Seed Disposable Users, Course, Lessons, Checkpoints & Exploration ---");

$studentId = wp_create_user('rs4_brw_stu_' . $suffix, 'Pass123!@#', 'rs4_brw_stu_' . $suffix . '@test.local');
(new WP_User($studentId))->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'slice4_browser_test', 'is_unlimited' => true]);

$parentId = wp_create_user('rs4_brw_par_' . $suffix, 'Pass123!@#', 'rs4_brw_par_' . $suffix . '@test.local');
(new WP_User($parentId))->set_role('parent');
$wpdb->insert("{$p}cnm_parent_student_mappings", [
    'parent_id'  => $parentId,
    'student_id' => $studentId,
    'created_at' => current_time('mysql'),
]);

$studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');

// Default subject ID for Physics
$subjectId = 1;

$courseId = $courseRepo->createCourse([
    'product_code'             => 'reconnect',
    'title'                    => 'Physics — Rotational Dynamics',
    'slug'                     => 'rs4-brw-course-' . $suffix,
    'description'              => 'Moment of Inertia, Point Masses, and Concept Checks.',
    'status'                   => 'published',
    'completion_threshold_pct' => 90,
    'sort_order'               => 1,
    'subject_id'               => $subjectId,
    'exam_stream'              => 'JEE',
]);

$sectionId = $courseRepo->createSection([
    'course_id'   => $courseId,
    'title'       => 'Chapter 7: Moment of Inertia of Point Masses',
    'description' => 'Predict, explore, and verify rotational inertia.',
    'sort_order'  => 1,
]);

// Lesson 1: explicitly configured with published Moment of Inertia exploration
$lessonId = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $sectionId,
    'title'                    => 'Moment of Inertia: Two Point Masses',
    'slug'                     => 'rs4-brw-lesson-' . $suffix,
    'summary'                  => 'Explore how distance affects rotational inertia for two symmetric point masses.',
    'key_idea'                 => 'Moment of inertia scales with r²: doubling distance quadruples rotational resistance.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'duration_seconds'         => 88,
    'completion_threshold_pct' => 90,
    'sort_order'               => 1,
    'status'                   => 'published',
    'exploration'              => [
        'status'         => 'published',
        'exploration_id' => 'moment_of_inertia_point_masses',
    ],
]);

// Lesson 2: unrelated published lesson in Chapter 7 WITHOUT exploration binding
$unrelatedLessonId = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $sectionId,
    'title'                    => 'Parallel Axis Theorem Derivations',
    'slug'                     => 'rs4-brw-unrelated-' . $suffix,
    'summary'                  => 'Derivation of parallel axis shifts for rigid bodies.',
    'key_idea'                 => 'I = I_cm + M*d² shifts rotational inertia to any parallel axis.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'duration_seconds'         => 88,
    'completion_threshold_pct' => 90,
    'sort_order'               => 2,
    'status'                   => 'published',
]);

// Dedicated Chapter 7 Check host lesson & canonical chapter checkpoint
$chapterCheckLessonId = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $sectionId,
    'title'                    => 'Chapter 7 Understanding Check: Rotational Inertia',
    'slug'                     => 'rs4-brw-chchk-' . $suffix,
    'summary'                  => 'Dedicated chapter-level synthesis check for Chapter 7.',
    'key_idea'                 => 'Synthesize point-mass and parallel-axis rotational inertia.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'duration_seconds'         => 88,
    'completion_threshold_pct' => 90,
    'sort_order'               => 3,
    'status'                   => 'published',
    'is_chapter_check'         => true,
]);

// Authored Lesson 1 Checkpoint with 2 questions & timestamp metadata
$checkpointData = [
    'title'              => 'Lesson Concept Check: Rotational Inertia',
    'description'        => 'Diagnostic check on rotational inertia and distance dependence',
    'passing_percentage' => 70.00,
    'scope'              => 'lesson',
    'questions'          => [
        [
            'question_text'                 => 'How does moment of inertia scale with the distance r of point masses from the rotation axis?',
            'choices'                       => [
                ['id' => 'A', 'text' => 'Linearly with r'],
                ['id' => 'B', 'text' => 'Quadratically with r (proportional to r²)'],
                ['id' => 'C', 'text' => 'Inversely with r'],
            ],
            'correct_choice_id'             => 'B',
            'explanation'                   => 'Moment of inertia for point masses is I = sum(m * r²). See explanation at [00:24] in the lesson video.',
            'explanation_timestamp_seconds' => 24,
        ],
        [
            'question_text'                 => 'If two 1.0 kg masses are placed 0.50 m from the center axis, what is the total moment of inertia?',
            'choices'                       => [
                ['id' => 'A', 'text' => '0.25 kg·m²'],
                ['id' => 'B', 'text' => '0.50 kg·m²'],
                ['id' => 'C', 'text' => '1.00 kg·m²'],
            ],
            'correct_choice_id'             => 'B',
            'explanation'                   => 'I = 2 * (1.0 kg) * (0.50 m)² = 2 * 0.25 = 0.50 kg·m². Review calculation at [00:45].',
            'explanation_timestamp_seconds' => 45,
        ],
    ],
];

$chk = $chkRepo->createOrUpdateCheckpoint($lessonId, $checkpointData, 1);
$chkId = (int) $chk['id'];
$wpdb->update("{$p}cnm_checkpoints", ['status' => 'published'], ['id' => $chkId]);

// Authored Chapter 7 Checkpoint (scope = chapter, explicitly bound to section)
$chapterCheckpointData = [
    'title'              => 'Chapter 7 Understanding Check: Rotational Inertia Synthesis',
    'description'        => 'Chapter-wide check on rotational inertia scaling',
    'passing_percentage' => 70.00,
    'scope'              => 'chapter',
    'questions'          => [
        [
            'question_text'                 => 'When both point masses are moved from 0.50 m to 1.00 m, by what factor does the total moment of inertia change?',
            'choices'                       => [
                ['id' => 'A', 'text' => 'Increases by a factor of 2'],
                ['id' => 'B', 'text' => 'Increases by a factor of 4 (from 0.50 to 2.00 kg·m²)'],
                ['id' => 'C', 'text' => 'Remains unchanged'],
            ],
            'correct_choice_id'             => 'B',
            'explanation'                   => 'Doubling r multiplies r² by 4, increasing I from 0.50 to 2.00 kg·m². Review at [00:24].',
            'explanation_timestamp_seconds' => 24,
        ],
    ],
];
$chapterChk = $chkRepo->createOrUpdateCheckpoint($chapterCheckLessonId, $chapterCheckpointData, 1);
$chapterChkId = (int) $chapterChk['id'];
$wpdb->update("{$p}cnm_checkpoints", ['status' => 'published'], ['id' => $chapterChkId]);
$courseRepo->saveSectionChapterCheck($sectionId, $chapterCheckLessonId, $chapterChkId);

// Section 2: Chapter 8 WITHOUT a published chapter check ("In preparation")
$section2Id = $courseRepo->createSection([
    'course_id'   => $courseId,
    'title'       => 'Chapter 8: Angular Momentum & Conservation',
    'description' => 'Conservation laws in isolated rotational systems.',
    'sort_order'  => 2,
]);
$sec2LessonId = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $section2Id,
    'title'                    => 'Angular Momentum of a Particle',
    'slug'                     => 'rs4-brw-sec2-les-' . $suffix,
    'summary'                  => 'Definition of L = r x p for a single particle.',
    'key_idea'                 => 'Angular momentum depends on the chosen origin and perpendicular lever arm.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'duration_seconds'         => 88,
    'completion_threshold_pct' => 90,
    'sort_order'               => 1,
    'status'                   => 'published',
]);

// Initial progress heartbeat at 10 seconds
$progressRepo->recordHeartbeat($studentId, $lessonId, 10, 88, [
    'event'      => 'pause',
    'session_id' => 'rs4_seed_sess',
    'seq'        => 1,
]);

rsb4Ok(
    $courseId > 0 && $lessonId > 0 && $unrelatedLessonId > 0 && $chkId > 0 && $chapterChkId > 0,
    "Seeded disposable course #{$courseId}, lesson #{$lessonId}, unrelated lesson #{$unrelatedLessonId}, lesson chk #{$chkId}, chapter chk #{$chapterChkId}"
);

// -----------------------------------------------------------------------------
// SECTION 3: Execute Headless Chrome Browser Journey
// -----------------------------------------------------------------------------
logSlice4("\n--- Section 3: Headless Chrome CDP Verification ---");
$jsScript = __DIR__ . '/ReconnectSlice4BrowserTest.js';

$cmd = 'node "' . $jsScript . '"'
    . ' --site-url "http://cnm-student-dashboard.local"'
    . ' --student-cookie "' . $studentCookie . '"'
    . ' --student-id "' . $studentId . '"'
    . ' --course-id "' . $courseId . '"'
    . ' --lesson-id "' . $lessonId . '"'
    . ' --unrelated-lesson-id "' . $unrelatedLessonId . '"'
    . ' --checkpoint-id "' . $chkId . '"'
    . ' --chapter-lesson-id "' . $chapterCheckLessonId . '"'
    . ' --chapter-checkpoint-id "' . $chapterChkId . '"'
    . ' --evidence-dir "' . $evidenceDir . '"'
    . ' --artifact-dir "' . $artifactDir . '"';

$childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_rs4_out_');
$childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_rs4_err_');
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
        if ((microtime(true) - $startTime) > 150) {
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
            logSlice4(rtrim($line, "\r"));
        }
    }
    @unlink($childStdoutFile);
}
if (is_file($childStderrFile)) {
    $errTxt = (string) file_get_contents($childStderrFile);
    if ($errTxt !== '') {
        foreach (explode("\n", rtrim($errTxt, "\r\n")) as $line) {
            logSlice4(rtrim($line, "\r"));
        }
    }
    @unlink($childStderrFile);
}
rsb4Ok($browserExitCode === 0, "Headless Chrome Slice 4 Browser Journey exited with code {$browserExitCode}");

// -----------------------------------------------------------------------------
// SECTION 4: Cleanup Disposable Fixtures & Verify Protected Invariants
// -----------------------------------------------------------------------------
logSlice4("\n--- Section 4: Cleanup & Post-Run Protected Database Invariants ---");

foreach ([$chkId, $chapterChkId] as $cId) {
    $wpdb->delete("{$p}cnm_checkpoint_attempts", ['checkpoint_id' => $cId]);
    $wpdb->delete("{$p}cnm_checkpoints", ['id' => $cId]);
}
foreach ([$lessonId, $unrelatedLessonId, $chapterCheckLessonId, $sec2LessonId] as $lId) {
    $wpdb->delete("{$p}cnm_lecture_progress", ['lesson_id' => $lId]);
}
$courseRepo->deleteCourse($courseId);

foreach ([$studentId, $parentId] as $uId) {
    $wpdb->delete("{$p}cnm_entitlements", ['student_id' => (int) $uId]);
    $wpdb->delete("{$p}cnm_universal_tool_states", ['student_id' => (int) $uId]);
    $wpdb->delete("{$p}cnm_universal_tool_history", ['student_id' => (int) $uId]);
    $wpdb->delete("{$p}cnm_parent_student_mappings", ['parent_id' => (int) $uId]);
    $wpdb->delete("{$p}cnm_parent_student_mappings", ['student_id' => (int) $uId]);
    wp_delete_user((int) $uId);
}

$s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

rsb4Ok(wp_json_encode($s96ScoreBefore) === wp_json_encode($s96ScoreAfter), 'Post-check: Student 96 score row 167 is 100% byte-identical');
rsb4Ok($s96ToolsBefore === $s96ToolsAfter, 'Post-check: Student 96 universal tool states count is unchanged (17)');
rsb4Ok(wp_json_encode($s95Row24Before) === wp_json_encode($s95Row24After), 'Post-check: Student 95 row 24 is 100% byte-identical');
rsb4Ok($rev336Before === $rev336After, 'Post-check: Founder review rows 336 and 337 are intact');

logSlice4("\n====================================================================");
logSlice4("  SLICE 4 BROWSER RUNNER SUMMARY: {$passed} runner checks passed, {$failed} failed");
logSlice4("====================================================================");

file_put_contents($evidenceDir . '/raw_browser_test.log', $logBuffer);
@copy($evidenceDir . '/raw_browser_test.log', $artifactDir . '/raw_browser_test.log');

exit($failed > 0 || $browserExitCode !== 0 ? 1 : 0);
