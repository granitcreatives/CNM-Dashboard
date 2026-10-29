<?php
declare(strict_types=1);

/**
 * Connected Mentor / Tutor Workflows — Real Headless Chrome Browser Runner
 *
 * 1. Verifies protected academic database invariants before execution.
 * 2. Seeds disposable users, mentor assignment, REINFORCE independent/assisted/solution-viewed practice,
 *    self-reported planner completion, and a contextual lesson doubt.
 * 3. Launches MentorTutorWorkflowBrowserTest.js with direct-to-file stdout/stderr descriptors,
 *    bypass_shell=true, and a 300-second outer hard deadline (inner deadline 240s).
 * 4. Verifies authoritative MySQL persistence (immutable v1 shared snapshot vs later private draft edit,
 *    mentor feedback row, and exactly 1 scheduled task in canonical power_planner).
 * 5. Guarantees complete disposable fixture cleanup in `finally` and re-verifies all protected DB invariants.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\PracticeLoopController;
use CNM\Dashboard\App\Database\IdentityRepository;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\DoubtRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\Onboarding\OnboardingJourneyService;

global $wpdb;
$p = $wpdb->prefix;
$passed = 0;
$failed = 0;

function mbrOk(bool $cond, string $msg): void {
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
echo "  CONNECTED MENTOR / TUTOR WORKFLOWS REAL BROWSER JOURNEY" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// STEP 1: Pre-Test Invariant Capture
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
mbrOk(true, 'Pre-test invariants verified (Student 96 score 167 = 175.00, 17 tool states; Student 95 row 24; Founder review 336/337)');

$container   = Container::getInstance();
$courseRepo  = $container->make(CourseRepository::class);
$entRepo     = $container->make(EntitlementRepository::class);
$chkRepo     = $container->make(CheckpointRepository::class);
$doubtRepo   = $container->make(DoubtRepository::class);
$toolRepo    = $container->make(UniversalToolRepository::class);
$onbService  = $container->make(OnboardingJourneyService::class);
$planService = new PlanJourneyService();
$practiceCtl = cnm_app(PracticeLoopController::class);

$suffix = substr(md5(uniqid('mtw_brw_', true)), 0, 8);
$createdUsers = [];
$createdCourses = [];
$createdCheckpoints = [];
$createdDoubtIds = [];
$parentMappingCreated = false;
$exitCode = 0;

function mbrCreateUser(string $prefix, string $role, string $suffix, array &$registry): int {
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

$logDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'scratch';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0777, true);
}
$childStdoutFile = $logDir . DIRECTORY_SEPARATOR . "mentor_browser_child_{$suffix}.stdout.log";
$childStderrFile = $logDir . DIRECTORY_SEPARATOR . "mentor_browser_child_{$suffix}.stderr.log";
@unlink($childStdoutFile);
@unlink($childStderrFile);

try {
    // -------------------------------------------------------------------------
    // STEP 2: Seed Disposable Fixtures
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 2: Create Disposable Fixtures & Learning Evidence ---" . PHP_EOL;
    $adminId             = mbrCreateUser('mbr_adm', 'administrator', $suffix, $createdUsers);
    $studentUnassignedId = mbrCreateUser('mbr_stuu', 'student', $suffix, $createdUsers);
    $studentAssignedId   = mbrCreateUser('mbr_stua', 'student', $suffix, $createdUsers);
    $mentorAssignedId    = mbrCreateUser('mbr_mena', 'mentor', $suffix, $createdUsers);
    $mentorUnassignedId  = mbrCreateUser('mbr_menu', 'mentor', $suffix, $createdUsers);
    $parentLinkedId      = mbrCreateUser('mbr_parl', 'parent', $suffix, $createdUsers);

    $mentorDisplayName = "Mentor Ananya {$suffix}";
    wp_update_user(['ID' => $mentorAssignedId, 'display_name' => $mentorDisplayName]);
    wp_update_user(['ID' => $studentAssignedId, 'display_name' => "Aarav Verma {$suffix}"]);
    update_user_meta($studentAssignedId, 'cnm_target_exam', 'JEE Advanced');
    update_user_meta($studentAssignedId, 'cnm_academic_class', '12');

    // Grant Doubt Desk view access as well so mentor can follow the contextual doubt deep-link
    $mentorUserObj = new WP_User($mentorAssignedId);
    $mentorUserObj->add_cap('manage_cnm_doubts');

    foreach (['refocus', 'reinforce', 'reconnect'] as $prod) {
        $entRepo->grantEntitlement($studentAssignedId, $prod, ['source' => 'mbr_test', 'is_unlimited' => true]);
    }
    $entRepo->grantEntitlement($studentUnassignedId, 'refocus', ['source' => 'mbr_test', 'is_unlimited' => true]);
    update_user_meta($studentAssignedId, 'cnm_student_entitlements', ['REFOCUS', 'REINFORCE', 'RECONNECT']);
    update_user_meta($studentUnassignedId, 'cnm_student_entitlements', ['REFOCUS']);

    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'         => $parentLinkedId,
        'student_id'        => $studentAssignedId,
        'relationship_type' => 'parent',
        'share_token'       => "mbr_tok_{$suffix}",
        'created_at'        => current_time('mysql'),
    ]);
    $parentMappingCreated = true;

    $identityRepo = new IdentityRepository($wpdb);
    $identityRepo->createIdentity([
        'identity_type' => 'student',
        'status'        => 'enrolled',
        'wp_user_id'    => $studentAssignedId,
        'full_name'     => "Aarav Verma {$suffix}",
        'email'         => "mbr_stua_{$suffix}@test.local",
    ]);
    $onbService->assignMentor($studentAssignedId, $mentorAssignedId, $adminId, 'Browser test mentor assignment');

    // Seed REINFORCE practice lesson + 4-question checkpoint (1 independent, 1 hint-assisted, 1 solution-viewed, 1 missed->reassessment)
    $courseId = $courseRepo->createCourse([
        'title'        => "MBR Rotational Mechanics {$suffix}",
        'slug'         => "mbr-rotational-{$suffix}",
        'product_code' => 'reinforce',
        'status'       => 'published',
        'created_by'   => $adminId,
    ]);
    $createdCourses[] = (int) $courseId;
    $secId = $courseRepo->createSection(['course_id' => $courseId, 'title' => 'Torque & Rolling', 'sort_order' => 1]);
    $lessonId = $courseRepo->createLesson([
        'course_id'        => $courseId,
        'section_id'       => $secId,
        'title'            => "Torque & Angular Momentum Walkthrough {$suffix}",
        'media_reference'  => 'sample_lecture.mp4',
        'duration_seconds' => 900,
        'status'           => 'published',
        'sort_order'       => 1,
        'subject_id'       => 3,
        'topic_id'         => 3,
        'sub_topic_id'     => 5,
    ]);

    $cp = $chkRepo->createOrUpdateCheckpoint($lessonId, [
        'title'              => "Torque Practice Set {$suffix}",
        'description'        => 'Independent vs assisted evidence seed',
        'passing_percentage' => 60.00,
    ], $adminId);
    $checkpointId = (int) $cp['id'];
    $createdCheckpoints[] = $checkpointId;

    $mkQ = fn(string $t, string $c, int $n): array => [
        'question_text'     => $t,
        'choices'           => [
            ['id' => 'A', 'text' => 'Choice A'],
            ['id' => 'B', 'text' => 'Choice B'],
            ['id' => 'C', 'text' => 'Choice C'],
            ['id' => 'D', 'text' => 'Choice D'],
        ],
        'correct_choice_id' => $c,
        'explanation'       => "Worked solution {$n}",
        'hint'              => "Hint {$n}",
        'sort_order'        => $n,
        'subject_id'        => 3,
        'topic_id'          => 3,
        'sub_topic_id'      => 5,
    ];
    $chkRepo->saveQuestions($checkpointId, [
        $mkQ('Q1 Net Torque Equilibrium', 'B', 1),
        $mkQ('Q2 Angular Impulse Collision', 'C', 2),
        $mkQ('Q3 Parallel Axis Moment', 'A', 3),
        $mkQ('Q4 Rolling Without Slipping', 'D', 4),
    ]);
    $chkRepo->publishCheckpoint($checkpointId);
    $qs = $chkRepo->getQuestions($checkpointId);
    $qids = array_column($qs, 'id');

    wp_set_current_user($studentAssignedId);
    foreach ([
        ['recordAnswer', ['checkpoint_id' => $checkpointId, 'question_id' => $qids[0], 'choice_id' => 'B', 'action_id' => "mbr_q1_{$suffix}"]],
        ['recordAnswer', ['checkpoint_id' => $checkpointId, 'question_id' => $qids[1], 'choice_id' => 'A', 'action_id' => "mbr_q2a_{$suffix}"]],
        ['reveal',       ['checkpoint_id' => $checkpointId, 'question_id' => $qids[1], 'kind' => 'hint', 'action_id' => "mbr_q2h_{$suffix}"]],
        ['recordAnswer', ['checkpoint_id' => $checkpointId, 'question_id' => $qids[1], 'choice_id' => 'C', 'action_id' => "mbr_q2b_{$suffix}"]],
        ['reveal',       ['checkpoint_id' => $checkpointId, 'question_id' => $qids[2], 'kind' => 'solution', 'skip_attempt' => true, 'action_id' => "mbr_q3s_{$suffix}"]],
        ['recordAnswer', ['checkpoint_id' => $checkpointId, 'question_id' => $qids[2], 'choice_id' => 'A', 'action_id' => "mbr_q3a_{$suffix}"]],
        ['recordAnswer', ['checkpoint_id' => $checkpointId, 'question_id' => $qids[3], 'choice_id' => 'B', 'action_id' => "mbr_q4a_{$suffix}"]],
    ] as [$fn, $params]) {
        $rq = new WP_REST_Request('POST', '/cnm-dashboard/v1/practice/' . ($fn === 'reveal' ? 'reveal' : 'answer'));
        foreach ($params as $k => $v) {
            $rq->set_param($k, $v);
        }
        $practiceCtl->$fn($rq);
    }
    $subRq = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/checkpoints/' . $checkpointId . '/submit');
    $subRq->set_param('id', $checkpointId);
    $subRq->set_param('action_id', "mbr_sub_{$suffix}");
    $subRq->set_param('attempt_number', 1);
    $subRq->set_param('answers', [
        (string) $qids[0] => 'B',
        (string) $qids[1] => 'C',
        (string) $qids[2] => 'A',
        (string) $qids[3] => 'B',
    ]);
    $practiceCtl->submitCheckpoint($subRq);

    // Seed 2 canonical planner tasks (1 completed self-reported, 1 planned)
    $todayStr = wp_date('Y-m-d');
    $weekKey  = wp_date('o-\WW');
    $t1 = $planService->createTask($studentAssignedId, [
        'title'                => "HCV Rotational Problems 1-8 {$suffix}",
        'subject'              => 'Physics',
        'date'                 => $todayStr,
        'duration'             => 45,
        'completion_criterion' => 'Done means 8 problems solved in notebook.',
    ]);
    $planService->recordCompletion($studentAssignedId, (string) $t1['task']['id'], $todayStr, 'Completed all 8.', true);
    $planService->createTask($studentAssignedId, [
        'title'                => "Organic Isomerism Notes {$suffix}",
        'subject'              => 'Chemistry',
        'date'                 => $todayStr,
        'duration'             => 30,
        'completion_criterion' => 'Done means stereoisomerism summary sheet reviewed.',
    ]);

    // Seed 1 contextual lesson doubt in existing wp_cnm_doubts
    $doubtTitle = "Torque Axis Doubt {$suffix}";
    $createdDoubt = $doubtRepo->createDoubt([
        'action_id'               => "mbr_dbt_{$suffix}",
        'student_id'              => $studentAssignedId,
        'course_id'               => $courseId,
        'lesson_id'               => $lessonId,
        'reference_type'          => 'video_timestamp',
        'video_timestamp_seconds' => 145, // Video 02:25
        'subject_name'            => 'Physics',
        'title'                   => $doubtTitle,
        'content'                 => 'When can torque be taken about the instantaneous axis of rotation?',
    ]);
    $createdDoubtIds[] = (int) ($createdDoubt['id'] ?? 0);
    wp_set_current_user(0);

    mbrOk(true, "Seeded disposable fixtures (Assigned Student #{$studentAssignedId}, Unassigned Student #{$studentUnassignedId}, Assigned Mentor #{$mentorAssignedId}, Unassigned Mentor #{$mentorUnassignedId}, Parent #{$parentLinkedId})");

    // -------------------------------------------------------------------------
    // STEP 3: Generate Auth Cookies & Execute Headless Chrome Journey
    // -------------------------------------------------------------------------
    $unassignedStudentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentUnassignedId, time() + 3600, 'logged_in');
    $assignedStudentCookie   = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentAssignedId, time() + 3600, 'logged_in');
    $assignedMentorCookie    = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($mentorAssignedId, time() + 3600, 'logged_in');
    $unassignedMentorCookie  = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($mentorUnassignedId, time() + 3600, 'logged_in');
    $linkedParentCookie      = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($parentLinkedId, time() + 3600, 'logged_in');

    $jsScript    = __DIR__ . '/MentorTutorWorkflowBrowserTest.js';
    $evidenceDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/founder_evidence';
    $artifactDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/founder_evidence';

    $cmd = 'node "' . $jsScript . '"'
        . ' --unassigned-student-cookie "' . $unassignedStudentCookie . '"'
        . ' --assigned-student-cookie "' . $assignedStudentCookie . '"'
        . ' --assigned-mentor-cookie "' . $assignedMentorCookie . '"'
        . ' --unassigned-mentor-cookie "' . $unassignedMentorCookie . '"'
        . ' --linked-parent-cookie "' . $linkedParentCookie . '"'
        . ' --assigned-student-id "' . $studentAssignedId . '"'
        . ' --mentor-display-name "' . $mentorDisplayName . '"'
        . ' --doubt-title "' . $doubtTitle . '"'
        . ' --suffix "' . $suffix . '"'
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
        throw new RuntimeException('FATAL: Failed to launch node MentorTutorWorkflowBrowserTest.js');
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
            echo PHP_EOL . '[' . gmdate('Y-m-d\TH:i:s\Z') . "] [RUNNER_TIMEOUT] Hard limit of {$maxExecutionSeconds}s exceeded! Terminating child tree PID {$procPid}..." . PHP_EOL;
            flush();
            if ($procPid > 0 && PHP_OS_FAMILY === 'Windows') {
                $tkOut = $logDir . DIRECTORY_SEPARATOR . "tk_mtw_{$suffix}.tmp";
                $tkErr = $logDir . DIRECTORY_SEPARATOR . "tk_mtw_{$suffix}.err.tmp";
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

    $childExitCode = $timedOut ? 124 : ($lastChildExit >= 0 ? $lastChildExit : 1);
    mbrOk($childExitCode === 0, "Headless Chrome browser journey exited cleanly (exit_code={$childExitCode})");

    // -------------------------------------------------------------------------
    // STEP 4: Verify Authoritative MySQL Persistence from Browser Journey
    // -------------------------------------------------------------------------
    if ($childExitCode === 0) {
        echo PHP_EOL . "--- Step 4: Authoritative Database Persistence Verification ---" . PHP_EOL;

        $sharedRows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$p}cnm_mentor_shared_reviews WHERE student_id = %d ORDER BY id ASC",
            $studentAssignedId
        ), ARRAY_A) ?: [];
        mbrOk(count($sharedRows) === 1 && (int) $sharedRows[0]['share_version'] === 1, 'Database holds exactly 1 immutable shared snapshot (Version #1) despite retry & later draft edit');

        $storedSnap = json_decode((string) ($sharedRows[0]['snapshot_json'] ?? '{}'), true) ?: [];
        mbrOk(
            ($storedSnap['what_worked'] ?? '') === "Browser V1 Morning Physics Worked {$suffix}",
            'Stored shared snapshot in MySQL equals original Version #1 text (uncorrupted by later private draft edit)'
        );

        $rawPlannerRow = $toolRepo->getCurrentState($studentAssignedId, 'power_planner', 'default');
        $rawPlannerData = $rawPlannerRow ? ($rawPlannerRow->data_decoded ?? (json_decode($rawPlannerRow->data ?? '', true) ?: [])) : [];
        $workingDraft = $rawPlannerData['reviews'][$weekKey]['what_worked'] ?? '';
        mbrOk(
            $workingDraft === "LATER_UNSHARED_DRAFT_EDIT_{$suffix}"
            && ($rawPlannerData['reviews'][$weekKey]['status'] ?? '') === 'draft',
            'Private working draft in power_planner holds the later unshared edit with status=draft'
        );

        $fbRows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$p}cnm_mentor_review_feedback WHERE student_id = %d ORDER BY id ASC",
            $studentAssignedId
        ), ARRAY_A) ?: [];
        mbrOk(count($fbRows) === 1 && !empty($fbRows[0]['added_task_id']), 'Database holds exactly 1 mentor feedback row linked to added_task_id');

        $expectedTitle = "Unaided Rotational Torque Set {$suffix}";
        $matchedPlannerTasks = [];
        foreach (($rawPlannerData['planner'] ?? []) as $dKey => $dayObj) {
            foreach (($dayObj['blocks'] ?? []) as $blk) {
                if (($blk['title'] ?? '') === $expectedTitle) {
                    $matchedPlannerTasks[] = $blk;
                }
            }
        }
        mbrOk(
            count($matchedPlannerTasks) === 1
            && (int) ($matchedPlannerTasks[0]['mentor_feedback_id'] ?? 0) === (int) $fbRows[0]['id']
            && (string) ($matchedPlannerTasks[0]['id'] ?? '') === (string) $fbRows[0]['added_task_id'],
            'Canonical power_planner contains EXACTLY ONE scheduled task for the mentor suggestion (zero duplicates)'
        );
    }

} finally {
    // -------------------------------------------------------------------------
    // STEP 5: Guaranteed Fixture Teardown & Post-Test Invariant Audit
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 5: Guaranteed Fixture Cleanup & Post-Test Invariant Audit ---" . PHP_EOL;
    wp_set_current_user(0);

    foreach ([$studentAssignedId ?? 0, $studentUnassignedId ?? 0] as $uid) {
        if ($uid > 0) {
            foreach ([
                'cnm_mentor_review_feedback',
                'cnm_mentor_shared_reviews',
                'cnm_universal_tool_states',
                'cnm_universal_tool_history',
                'cnm_practice_reassessment_attempts',
                'cnm_practice_reassessments',
                'cnm_practice_events',
                'cnm_review_items',
                'cnm_review_history',
                'cnm_checkpoint_attempts',
                'cnm_outbox_events',
                'cnm_transactional_outbox',
                'cnm_learning_ledger',
                'cnm_entitlements',
                'cnm_staff_tasks',
                'cnm_onboarding_checklists',
                'cnm_onboarding_events',
            ] as $tbl) {
                $fullTbl = $p . $tbl;
                if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTbl)) === $fullTbl) {
                    $wpdb->delete($fullTbl, ['student_id' => $uid]);
                }
            }
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_identities')) === $p . 'cnm_identities') {
                $wpdb->delete($p . 'cnm_identities', ['wp_user_id' => $uid]);
            }
        }
    }

    foreach ($createdDoubtIds as $did) {
        if ($did > 0) {
            foreach (['cnm_doubt_action_receipts', 'cnm_doubt_replies', 'cnm_doubt_messages'] as $dtbl) {
                if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . $dtbl)) === $p . $dtbl) {
                    $wpdb->delete($p . $dtbl, ['doubt_id' => $did]);
                }
            }
            $wpdb->delete("{$p}cnm_doubts", ['id' => $did]);
        }
    }

    foreach ($createdCheckpoints as $cid) {
        if ($cid > 0) {
            $wpdb->delete("{$p}cnm_checkpoint_questions", ['checkpoint_id' => $cid]);
            $wpdb->delete("{$p}cnm_checkpoints", ['id' => $cid]);
        }
    }

    foreach ($createdCourses as $cid) {
        if ($cid > 0) {
            $courseRepo->deleteCourse($cid);
        }
    }

    if ($parentMappingCreated && !empty($parentLinkedId)) {
        $wpdb->delete("{$p}cnm_parent_student_mappings", ['parent_id' => $parentLinkedId]);
    }

    foreach ($createdUsers as $uid) {
        if ($uid > 0) {
            wp_delete_user($uid);
        }
    }
    @unlink($childStdoutFile);
    @unlink($childStderrFile);
}

$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

mbrOk($s96ScoreAfter && (float) $s96ScoreAfter['score_obtained'] === 175.00, 'Post-test invariant: Student 96 score_id 167 = 175.00');
mbrOk($s96ToolsAfter === 17, 'Post-test invariant: Student 96 has 17 universal tool states');
mbrOk($s95Row24After && $s95Row24After['updated_at'] === $s95Row24Before['updated_at'], 'Post-test invariant: Student 95 row 24 updated_at unchanged');
mbrOk($rev336After === 2, 'Post-test invariant: Founder review history 336/337 intact');

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  MENTOR / TUTOR BROWSER RUNNER SUMMARY: {$passed} PASSED, {$failed} FAILED" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit($failed > 0 ? 1 : 0);
