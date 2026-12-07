<?php
declare(strict_types=1);

/**
 * RECONNECT v1 Slice 5C Browser Runner — REINFORCE Practice Handoff & Lesson-End Availability States
 *
 * Orchestrates Headless Chrome CDP verification across 1440x900, 390x844, and 320px for:
 * 1. RECONNECT lesson-end card (#cnm-choose-next-step-card) with distinct evidence summaries:
 *    - Viewing coverage (#cnm-next-step-viewing-row)
 *    - Preserved first-attempt check (#cnm-next-step-first-attempt-row)
 *    - Later practice & retries (#cnm-next-step-later-practice-row)
 * 2. Distinct Handoff Actions:
 *    - Attempt Problem (#cnm-btn-handoff-attempt-problem, practice_entry=attempt)
 *    - View Worked Solution (#cnm-btn-handoff-solution-lesson, practice_entry=solution)
 * 3. Worked Solution Entry in REINFORCE Player:
 *    - Solution banner (#cnm-reinforce-solution-entry-banner) with reveal & try-first options
 *    - Preserved Attempt #1 evidence notice when solutions are viewed
 * 4. Preserved Round-Trip Return Context:
 *    - Originating mission/plan query parameters preserved
 *    - Return to RECONNECT lesson (#cnm-btn-return-to-reconnect-lesson) restoring previous tab
 * 5. Honest Practice Not Published State:
 *    - #cnm-practice-not-published-card rendered for unlinked/unpublished practice
 *    - Revisit explanation, return chapter, and return origin controls
 * 6. Strict Entitlement Gates:
 *    - Unentitled student (lacking REINFORCE access) receives honest unavailable state
 * 7. Responsive Viewports (1440x900, 390x844, 320px), >=44px touch targets, zero overflow, and DB invariants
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

function logSlice5C(string $msg): void {
    global $logBuffer;
    $logBuffer .= $msg . PHP_EOL;
    fwrite(STDOUT, $msg . PHP_EOL);
}

function rsb5COk(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logSlice5C("  [PASS] {$msg}");
    } else {
        $failed++;
        logSlice5C("  [FAIL] {$msg}");
    }
}

logSlice5C("\n====================================================================");
logSlice5C("  RECONNECT v1 SLICE 5C (PRACTICE HANDOFF) BROWSER RUNNER");
logSlice5C("====================================================================\n");

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Run Database Invariant Verification
// -----------------------------------------------------------------------------
logSlice5C("--- Section 1: Pre-Run Database Invariant Verification ---");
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
rsb5COk(true, 'Pre-run protected historical DB invariants verified intact');

$suffix = substr(md5(uniqid('rs5c_brw_', true)), 0, 8);
$evidenceDir = dirname(__DIR__, 2) . '/founder_evidence/reconnect_slice5c';
if (!is_dir($evidenceDir)) {
    @mkdir($evidenceDir, 0777, true);
}

$container    = \CNM\Dashboard\App\Container::getInstance();
$courseRepo   = $container->make(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo      = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$chkRepo      = $container->make(\CNM\Dashboard\Database\CheckpointRepository::class);
$studentCtrl  = $container->make(\CNM\Dashboard\App\Controllers\CourseStudentController::class);

$createdUserIds   = [];
$createdCourseIds = [];

try {
    // -------------------------------------------------------------------------
    // SECTION 2: Seed Disposable Users & Curriculum Fixtures
    // -------------------------------------------------------------------------
    logSlice5C("\n--- Section 2: Seeding Disposable Users & Courses ---");

    // Student A: Entitled to BOTH reconnect and reinforce
    $studentAEmail = "rs5c_std_a_{$suffix}@test.local";
    $studentAId = wp_create_user("std_a_{$suffix}", 'TestPass123!@#', $studentAEmail);
    (new WP_User($studentAId))->set_role('student');
    update_user_meta($studentAId, 'cnm_onboarding_completed', 1);
    update_user_meta($studentAId, 'cnm_target_exam', 'JEE');
    $entRepo->grantEntitlement($studentAId, 'reconnect', ['source' => 'slice5c_browser_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentAId, 'reinforce', ['source' => 'slice5c_browser_test', 'is_unlimited' => true]);
    $createdUserIds[] = $studentAId;

    // Student B: Entitled ONLY to reconnect (unentitled to reinforce)
    $studentBEmail = "rs5c_std_b_{$suffix}@test.local";
    $studentBId = wp_create_user("std_b_{$suffix}", 'TestPass123!@#', $studentBEmail);
    (new WP_User($studentBId))->set_role('student');
    update_user_meta($studentBId, 'cnm_onboarding_completed', 1);
    update_user_meta($studentBId, 'cnm_target_exam', 'JEE');
    $entRepo->grantEntitlement($studentBId, 'reconnect', ['source' => 'slice5c_browser_test', 'is_unlimited' => true]);
    $createdUserIds[] = $studentBId;

    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentAId, time() + 3600, 'logged_in');
    $unentitledCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentBId, time() + 3600, 'logged_in');

    // Course 1: RECONNECT Physics Course
    $recCourseId = $courseRepo->createCourse([
        'product_code'             => 'reconnect',
        'title'                    => 'Physics — Rotational Dynamics Concept',
        'slug'                     => 'rs5c-rec-course-' . $suffix,
        'description'              => 'RECONNECT concept course for Slice 5C browser verification.',
        'status'                   => 'published',
        'completion_threshold_pct' => 80,
        'sort_order'               => 1,
        'subject_id'               => 2,
        'subject_name'             => 'Physics',
        'exam_stream'              => 'JEE',
        'is_test_fixture'          => 0,
    ]);
    $createdCourseIds[] = $recCourseId;

    $recSecId = $courseRepo->createSection([
        'course_id'   => $recCourseId,
        'title'       => 'Chapter 1: Moment of Inertia',
        'description' => 'Fundamental derivations and axis properties.',
        'sort_order'  => 1,
    ]);

    // Course 2: REINFORCE Physics Course
    $reinfCourseId = $courseRepo->createCourse([
        'product_code'             => 'reinforce',
        'title'                    => 'Physics — Rotational Problem Solving',
        'slug'                     => 'rs5c-reinf-course-' . $suffix,
        'description'              => 'REINFORCE practice course for Slice 5C browser verification.',
        'status'                   => 'published',
        'completion_threshold_pct' => 80,
        'sort_order'               => 1,
        'subject_id'               => 2,
        'subject_name'             => 'Physics',
        'exam_stream'              => 'JEE',
        'is_test_fixture'          => 0,
    ]);
    $createdCourseIds[] = $reinfCourseId;

    $reinfSecId = $courseRepo->createSection([
        'course_id'   => $reinfCourseId,
        'title'       => 'Practice Chapter 1: Applied Inertia Problems',
        'description' => 'Step-by-step problem sets.',
        'sort_order'  => 1,
    ]);

    // REINFORCE Practice Lesson 1
    $reinfLesson1Id = $courseRepo->createLesson([
        'course_id'                => $reinfCourseId,
        'section_id'               => $reinfSecId,
        'title'                    => 'Practice Problem: Thin Ring & Disk Inertia Ratio',
        'slug'                     => 'rs5c-reinf-l1-' . $suffix,
        'summary'                  => 'Solve for the ratio of rotational inertias of thin ring vs solid disk.',
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 120,
        'completion_threshold_pct' => 80,
        'sort_order'               => 1,
        'status'                   => 'published',
    ]);

    // Checkpoint on REINFORCE Lesson 1
    $reinfChkRaw = $chkRepo->createOrUpdateCheckpoint($reinfLesson1Id, [
        'title'              => 'Practice Question: Ring to Disk Ratio',
        'description'        => 'Independent practice problem with worked solution walkthrough.',
        'passing_percentage' => 80.0,
        'status'             => 'published',
    ]);
    $reinfChk1Id = (int) $reinfChkRaw['id'];
    $chkRepo->saveQuestions($reinfChk1Id, [
        [
            'question_text'      => 'A thin ring and a solid disk have the same mass M and radius R. What is the ratio I_ring / I_disk?',
            'correct_choice_id'  => 'c1',
            'explanation'        => 'I_ring = M R^2, I_disk = 1/2 M R^2, so ratio = (M R^2)/(0.5 M R^2) = 2.0.',
            'choices'            => [
                ['id' => 'c1', 'text' => '2.0 (Ring has twice the moment of inertia)'],
                ['id' => 'c2', 'text' => '1.0 (Both are identical)'],
                ['id' => 'c3', 'text' => '0.5 (Disk has twice the moment of inertia)'],
            ],
            'subject_id'         => 2,
            'topic_id'           => 12,
            'sub_topic_id'       => 1201,
        ],
    ]);
    $chkRepo->publishCheckpoint($reinfChk1Id);

    // RECONNECT Lesson 1: Has explicit linked_practice_lesson_id pointing to REINFORCE Lesson 1
    $recLesson1Id = $courseRepo->createLesson([
        'course_id'                => $recCourseId,
        'section_id'               => $recSecId,
        'title'                    => 'Concept: Mass Distribution in Rigid Bodies',
        'slug'                     => 'rs5c-rec-l1-' . $suffix,
        'summary'                  => 'How perpendicular distance r influences moment of inertia.',
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 100,
        'completion_threshold_pct' => 80,
        'sort_order'               => 1,
        'status'                   => 'published',
    ]);
    $courseRepo->saveLessonMeta($recLesson1Id, [
        'linked_practice_lesson_id' => $reinfLesson1Id,
        'sub_topic_id'              => 1201,
    ]);

    // Checkpoint on RECONNECT Lesson 1
    $recChkRaw = $chkRepo->createOrUpdateCheckpoint($recLesson1Id, [
        'title'              => 'Concept Check: Rotational Inertia Fundamentals',
        'description'        => 'First-attempt diagnostic concept check.',
        'passing_percentage' => 80.0,
        'status'             => 'published',
    ]);
    $recChk1Id = (int) $recChkRaw['id'];
    $chkRepo->saveQuestions($recChk1Id, [
        [
            'question_text'      => 'Which mass elements contribute most to moment of inertia about a rotation axis?',
            'correct_choice_id'  => 'a1',
            'explanation'        => 'Contribution scales quadratically with perpendicular distance r from the axis (I = m r^2).',
            'choices'            => [
                ['id' => 'a1', 'text' => 'Mass elements furthest from the rotation axis'],
                ['id' => 'a2', 'text' => 'Mass elements closest to the rotation axis'],
            ],
            'subject_id'         => 2,
            'topic_id'           => 12,
            'sub_topic_id'       => 1201,
        ],
        [
            'question_text'      => 'If the distance of a point mass from the axis is doubled, its moment of inertia increases by factor of:',
            'correct_choice_id'  => 'b1',
            'explanation'        => 'Because I scales as r^2, (2r)^2 = 4 r^2, increasing by a factor of 4.',
            'choices'            => [
                ['id' => 'b1', 'text' => '4'],
                ['id' => 'b2', 'text' => '2'],
            ],
            'subject_id'         => 2,
            'topic_id'           => 12,
            'sub_topic_id'       => 1201,
        ],
    ]);
    $chkRepo->publishCheckpoint($recChk1Id);

    // RECONNECT Lesson 2: Unlinked Concept Lesson (NO linked practice lesson)
    $recLesson2Id = $courseRepo->createLesson([
        'course_id'                => $recCourseId,
        'section_id'               => $recSecId,
        'title'                    => 'Concept: Perpendicular Axis Theorem for Planar Laminae',
        'slug'                     => 'rs5c-rec-l2-' . $suffix,
        'summary'                  => 'Planar bodies and perpendicular axis theorem Iz = Ix + Iy.',
        'media_provider'           => 'local_fixture',
        'media_reference'          => 'sample_lecture.mp4',
        'duration_seconds'         => 90,
        'completion_threshold_pct' => 80,
        'sort_order'               => 2,
        'status'                   => 'published',
    ]);
    // Note: No linked_practice_lesson_id and no shared sub_topic_id with REINFORCE

    // Pre-record student progress on Lesson 1: watched 45 seconds
    $nowTime = current_time('mysql');
    $wpdb->insert("{$p}cnm_lecture_progress", [
        'student_id'                => $studentAId,
        'course_id'                 => $recCourseId,
        'lesson_id'                 => $recLesson1Id,
        'last_position_seconds'     => 45,
        'furthest_position_seconds' => 45,
        'duration_seconds'          => 100,
        'watched_seconds'           => 45.0,
        'progress_percent'          => 45.0,
        'is_completed'              => 0,
        'watched_intervals'         => json_encode([[0.0, 45.0]]),
        'created_at'                => $nowTime,
        'updated_at'                => $nowTime,
    ]);

    // Pre-submit Checkpoint Attempt #1 on RECONNECT Lesson 1: 1 of 2 correct (50% -> Needs review)
    $chkRepo->getOrCreateAttempt($studentAId, $recChk1Id);
    $qRows = $wpdb->get_results($wpdb->prepare("SELECT id FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d ORDER BY id ASC", $recChk1Id), ARRAY_A);
    $q1Id = (int) $qRows[0]['id'];
    $q2Id = (int) $qRows[1]['id'];
    $chkRepo->submitAttempt($studentAId, $recChk1Id, [
        $q1Id => 'a1', // correct
        $q2Id => 'b2', // incorrect (b1 is correct)
    ], "brw_rec_att1_{$suffix}", 1);

    // Pre-submit Checkpoint Attempt #1 on REINFORCE Lesson 1: 1 of 1 correct (100% -> Solved independently)
    $rfQRows = $wpdb->get_results($wpdb->prepare("SELECT id FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d ORDER BY id ASC", $reinfChk1Id), ARRAY_A);
    $rfQ1Id = (int) $rfQRows[0]['id'];

    // Record independent answer
    $practiceRepo = $container->make(\CNM\Dashboard\Database\PracticeLoopRepository::class);
    $chkRepo->getOrCreateAttempt($studentAId, $reinfChk1Id);
    $practiceRepo->recordFirstAnswer($studentAId, $reinfLesson1Id, $reinfChk1Id, 1, $rfQ1Id, 'c1', "brw_rf_ans1_{$suffix}");
    $chkRepo->submitAttempt($studentAId, $reinfChk1Id, [
        $rfQ1Id => 'c1',
    ], "brw_rf_sub1_{$suffix}", 1);

    rsb5COk(true, "Seeded RECONNECT Lesson 1 (#{$recLesson1Id}) linked to REINFORCE Lesson 1 (#{$reinfLesson1Id}) and unlinked Lesson 2 (#{$recLesson2Id})");

    // -------------------------------------------------------------------------
    // SECTION 3: Execute Headless Chrome CDP Verification
    // -------------------------------------------------------------------------
    logSlice5C("\n--- Section 3: Headless Chrome CDP Verification ---");
    $jsScript = __DIR__ . '/ReconnectSlice5CBrowserTest.js';

    $cmd = 'node "' . $jsScript . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --unentitled-cookie "' . $unentitledCookie . '"'
        . ' --student-id "' . $studentAId . '"'
        . ' --rec-lesson1-id "' . $recLesson1Id . '"'
        . ' --rec-lesson2-id "' . $recLesson2Id . '"'
        . ' --reinf-lesson1-id "' . $reinfLesson1Id . '"'
        . ' --reinf-chk1-id "' . $reinfChk1Id . '"'
        . ' --evidence-dir "' . $evidenceDir . '"';

    $childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_rs5c_out_');
    $childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_rs5c_err_');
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
                logSlice5C(rtrim($line, "\r"));
            }
        }
        @unlink($childStdoutFile);
    }
    if (is_file($childStderrFile)) {
        $errTxt = (string) file_get_contents($childStderrFile);
        if ($errTxt !== '') {
            foreach (explode("\n", rtrim($errTxt, "\r\n")) as $line) {
                logSlice5C(rtrim($line, "\r"));
            }
        }
        @unlink($childStderrFile);
    }

    rsb5COk($browserExitCode === 0, "Headless Chrome Slice 5C Browser Journey exited with code {$browserExitCode}");

} finally {
    // -------------------------------------------------------------------------
    // SECTION 4: Cleanup & Post-Run Protected Invariants
    // -------------------------------------------------------------------------
    logSlice5C("\n--- Section 4: Cleanup & Post-Run Invariant Checks ---");

    foreach ($createdCourseIds as $cid) {
        $chkIds = $wpdb->get_col($wpdb->prepare(
            "SELECT chk.id FROM {$p}cnm_checkpoints chk JOIN {$p}cnm_course_lessons l ON chk.lesson_id = l.id WHERE l.course_id = %d",
            (int) $cid
        ));
        foreach ($chkIds as $ckId) {
            $wpdb->delete("{$p}cnm_practice_events", ['checkpoint_id' => (int) $ckId]);
            $wpdb->delete("{$p}cnm_checkpoint_questions", ['checkpoint_id' => (int) $ckId]);
            $wpdb->delete("{$p}cnm_checkpoint_attempts", ['checkpoint_id' => (int) $ckId]);
            $wpdb->delete("{$p}cnm_checkpoints", ['id' => (int) $ckId]);
            delete_option("cnm_checkpoint_meta_{$ckId}");
        }
        $lesIds = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$p}cnm_course_lessons WHERE course_id = %d", (int) $cid));
        foreach ($lesIds as $lid) {
            $wpdb->delete("{$p}cnm_lecture_progress", ['lesson_id' => (int) $lid]);
            delete_option("cnm_lesson_meta_{$lid}");
        }
        $courseRepo->deleteCourse((int) $cid);
    }

    foreach ($createdUserIds as $uidToDel) {
        $wpdb->delete("{$p}cnm_parent_student_mappings", ['parent_id' => (int) $uidToDel]);
        $wpdb->delete("{$p}cnm_parent_student_mappings", ['student_id' => (int) $uidToDel]);
        $wpdb->delete("{$p}cnm_entitlements", ['student_id' => (int) $uidToDel]);
        $wpdb->delete("{$p}cnm_checkpoint_attempts", ['student_id' => (int) $uidToDel]);
        $wpdb->delete("{$p}cnm_practice_events", ['student_id' => (int) $uidToDel]);
        $wpdb->delete("{$p}cnm_lecture_progress", ['student_id' => (int) $uidToDel]);
        wp_delete_user((int) $uidToDel);
    }

    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    rsb5COk($s96ScoreAfter && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01, 'Post-check: Student 96 score row 167 = 175.00 intact');
    rsb5COk($s96ToolsAfter === 17, 'Post-check: Student 96 universal tool states count = 17 intact');
    rsb5COk(!empty($s95Row24After) && ($s95Row24After['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Post-check: Student 95 row 24 intact');
    rsb5COk($rev336After === 2, 'Post-check: Founder review rows 336 and 337 intact');
}

logSlice5C("\n====================================================================");
logSlice5C("  RECONNECT SLICE 5C BROWSER SUMMARY: {$passed} PASSED, {$failed} FAILED");
logSlice5C("====================================================================\n");

if ($failed > 0) {
    exit(1);
}
exit(0);
