<?php
declare(strict_types=1);

/**
 * CNM RECONNECT v1 Bounded End-to-End Browser Verification Runner
 *
 * Launches Headless Chrome CDP with strict outer/inner timeouts to verify all
 * RECONNECT v1 surfaces across Desktop (1440x900), Mobile (390x844), and 320px reflow:
 * 1. Admin Curriculum Studio (/admin/courses) - upload limits, taxonomy status, supplements.
 * 2. Admin Draft Preview (?preview=1) vs Student Draft Isolation.
 * 3. RECONNECT Home First-Visit State (/dashboard/courses?state=first_visit).
 * 4. RECONNECT Home Returning State & Concept Library No-Results State (/dashboard/courses).
 * 5. Subject & Chapter Map (/dashboard/courses/{id}) - separate Viewing, First-attempt checks, Self-rating, Prerequisite banner.
 * 6. Chapter Workspace / Lesson Player (/dashboard/courses/lesson/{id}?return_to=plan) -
 *    16:9 stage, controls below stage, captions, timestamped outline, Ask about this moment + Share Preview,
 *    Saved Moments & Doubts Drawer, Visuals viewer, Formula Chart, Handbook (search, A-/A/A+, PDF),
 *    Understanding Check (First attempt vs Practice retry separation + Practice not published card).
 * 7. Honest Video Unavailable State (/dashboard/courses/lesson/{unavailId}) - preserved 08:24 position + actions.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  CNM RECONNECT v1 REAL BROWSER VERIFICATION RUNNER                 " . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// STEP 1: Pre-Test Protected Invariant Capture
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 1: Pre-Test Protected Invariant Capture ---" . PHP_EOL;
$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$founderRows = $wpdb->get_results("SELECT id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id IN (336, 337) ORDER BY id ASC", ARRAY_A);

if (empty($s96Score) || (float) $s96Score['score_obtained'] !== 175.00 || $s96ToolStates !== 17 || empty($s95Row24)) {
    die("FATAL: Pre-test invariant check failed! Aborting browser verification." . PHP_EOL);
}
echo "  [PASS] Pre-test protected invariants verified intact" . PHP_EOL;

// -----------------------------------------------------------------------------
// STEP 2: Create Disposable RECONNECT v1 Fixtures
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 2: Create Disposable RECONNECT v1 Fixtures ---" . PHP_EOL;
$courseRepo = cnm_app(\CNM\Dashboard\Database\CourseRepository::class);
$progRepo   = cnm_app(\CNM\Dashboard\Database\LectureProgressRepository::class);
$entRepo    = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);
$chkRepo    = cnm_app(\CNM\Dashboard\Database\CheckpointRepository::class);

$uidSuffix = substr(md5(uniqid('recv1_brw_', true)), 0, 8);
$createdFiles = [];

// Disposable Admin & Student Users
$adminId = wp_create_user('adm_rb_' . $uidSuffix, 'AdminPass123!', 'adm_rb_' . $uidSuffix . '@test.local');
(new \WP_User($adminId))->set_role('administrator');

$studentId = wp_create_user('stu_rb_' . $uidSuffix, 'StudentPass123!', 'stu_rb_' . $uidSuffix . '@test.local');
(new \WP_User($studentId))->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'reconnect_v1_browser_test', 'is_unlimited' => true]);

// Lookup Physics taxonomy
$taxAll = $courseRepo->getAllAcademicTaxonomy(false);
$physSubj = null;
foreach ($taxAll['subjects'] as $s) {
    if (stripos($s['subject_name'], 'Physics') !== false) {
        $physSubj = $s;
        break;
    }
}
if (!$physSubj) {
    $physSubj = $taxAll['subjects'][0];
}
$physTopic = null;
foreach ($taxAll['topics'] as $t) {
    if ((int) $t['subject_id'] === (int) $physSubj['subject_id']) {
        $physTopic = $t;
        break;
    }
}
$physSubtopic = null;
if ($physTopic) {
    foreach ($taxAll['subtopics'] as $st) {
        if ((int) $st['topic_id'] === (int) $physTopic['topic_id']) {
            $physSubtopic = $st;
            break;
        }
    }
}

// Create RECONNECT Physics Course
$courseId = $courseRepo->createCourse([
    'title'                    => 'Physics · JEE Class 11 Concept Mastery',
    'slug'                     => 'physics-jee-11-' . $uidSuffix,
    'description'              => 'Crystal-clear visual explanations, formula charts, and concept checks for Rotational Motion.',
    'product_code'             => 'reconnect',
    'status'                   => 'published',
    'completion_threshold_pct' => 80,
    'is_test_fixture'          => 0,
    'created_by'               => $adminId,
    'exam_stream'              => 'JEE',
    'class_level'              => '11',
    'subject_id'               => (int) $physSubj['subject_id'],
]);

// Section 1: Prerequisite Chapter
$prereqSecId = $courseRepo->createSection([
    'course_id'  => $courseId,
    'title'      => 'Vectors & Force Components',
    'sort_order' => 1,
]);
$prereqLessonId = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $prereqSecId,
    'title'                    => 'Vectors and Force Components',
    'slug'                     => 'vectors-force-components-' . $uidSuffix,
    'description'              => 'Resolving forces perpendicular to the moment arm.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'cnm_playback_test_clip_20s.mp4',
    'duration_seconds'         => 20,
    'completion_threshold_pct' => 80,
    'status'                   => 'published',
    'sort_order'               => 1,
    'subject_id'               => (int) $physSubj['subject_id'],
    'topic_id'                 => (int) $physTopic['topic_id'],
]);

// Section 2: Rotational Motion (with guided prerequisite)
$rotSecId = $courseRepo->createSection([
    'course_id'              => $courseId,
    'title'                  => 'Rotational Motion',
    'sort_order'             => 2,
    'subject_id'             => (int) $physSubj['subject_id'],
    'topic_id'               => (int) $physTopic['topic_id'],
    'prerequisite_lesson_id' => $prereqLessonId,
    'prerequisite_note'      => 'Before torque: review vectors and force components',
]);

// Copy sample MP4 into protected_resources/videos as an author-uploaded lecture
$videosDir = $courseRepo->getProtectedResourcesBaseDir() . '/videos';
if (!is_dir($videosDir)) {
    wp_mkdir_p($videosDir);
}
$uploadedVideoFile = "vid_moi_{$uidSuffix}.mp4";
$uploadedVideoPath = $videosDir . '/' . $uploadedVideoFile;
copy($courseRepo->getProtectedFixturesBaseDir() . '/cnm_playback_test_clip_20s.mp4', $uploadedVideoPath);
$createdFiles[] = $uploadedVideoPath;

// Lesson 1: Moment of Inertia (Published with full connected supplements)
$lesson1Id = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $rotSecId,
    'title'                    => 'Moment of inertia',
    'slug'                     => 'moment-of-inertia-' . $uidSuffix,
    'description'              => 'Why mass distribution relative to the rotation axis determines rotational inertia I = Σ m_i r_i².',
    'media_provider'           => 'local_fixture',
    'media_reference'          => $uploadedVideoFile,
    'duration_seconds'         => 1120,
    'completion_threshold_pct' => 80,
    'status'                   => 'published',
    'sort_order'               => 1,
    'subject_id'               => (int) $physSubj['subject_id'],
    'topic_id'                 => (int) $physTopic['topic_id'],
    'sub_topic_id'             => $physSubtopic ? (int) $physSubtopic['sub_topic_id'] : null,
]);
$courseRepo->attachLessonVideo($lesson1Id, [
    'media_reference'  => $uploadedVideoFile,
    'filename'         => $uploadedVideoFile,
    'original_name'    => 'moment-of-inertia-lecture.mp4',
    'filesize'         => (int) filesize($uploadedVideoPath),
    'duration_seconds' => 1120,
]);

// Attach WebVTT captions to Lesson 1
$captionsDir = $courseRepo->getProtectedResourcesBaseDir() . '/captions';
if (!is_dir($captionsDir)) {
    wp_mkdir_p($captionsDir);
}
$vttFile = "cap_{$lesson1Id}_{$uidSuffix}.vtt";
$vttPath = $captionsDir . '/' . $vttFile;
$vttText = "WEBVTT\n\n00:00:00.000 --> 00:00:08.000\nMoment of inertia depends on how mass is distributed relative to the axis.\n\n00:00:08.000 --> 00:00:18.000\nMoving mass further from the axis increases rotational inertia quadratically.\n";
file_put_contents($vttPath, $vttText);
$createdFiles[] = $vttPath;
$courseRepo->attachLessonCaptions($lesson1Id, [
    'filename'      => $vttFile,
    'original_name' => 'moment-of-inertia-en.vtt',
    'filesize'      => strlen($vttText),
    'label'         => 'English',
    'srclang'       => 'en',
]);

// Attach SVG Concept Visual to Lesson 1
$visualsDir = $courseRepo->getProtectedResourcesBaseDir() . '/visuals';
if (!is_dir($visualsDir)) {
    wp_mkdir_p($visualsDir);
}
$svgFile = "vis_{$lesson1Id}_{$uidSuffix}.svg";
$svgPath = $visualsDir . '/' . $svgFile;
$svgXml  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 300"><rect width="600" height="300" rx="12" fill="#070E1B"/><line x1="300" y1="24" x2="300" y2="276" stroke="#F2B84B" stroke-width="3" stroke-dasharray="6,6"/><circle cx="220" cy="100" r="18" fill="#38bdf8"/><circle cx="380" cy="100" r="18" fill="#38bdf8"/><line x1="220" y1="100" x2="380" y2="100" stroke="#94a3b8" stroke-width="3"/><circle cx="110" cy="210" r="18" fill="#F2B84B"/><circle cx="490" cy="210" r="18" fill="#F2B84B"/><line x1="110" y1="210" x2="490" y2="210" stroke="#94a3b8" stroke-width="3"/><text x="30" y="42" fill="#F4F7FC" font-family="sans-serif" font-size="16" font-weight="bold">Moment of Inertia (I = Σ m r²)</text><text x="30" y="105" fill="#BBC7D8" font-family="sans-serif" font-size="13">Equal masses near axis (small r → smaller I)</text><text x="30" y="205" fill="#F2B84B" font-family="sans-serif" font-size="13">Equal masses far from axis (large r → 4× larger I)</text></svg>';
file_put_contents($svgPath, $svgXml);
$createdFiles[] = $svgPath;
$courseRepo->addLessonVisual($lesson1Id, [
    'id'            => 'vis_moi_1',
    'title'         => 'Mass Distribution Around Rotation Axis OO\'',
    'caption'       => 'Moving equal point masses twice as far from the rotation axis quadruples I = m r².',
    'alt_text'      => 'Diagram comparing two equal masses near rotation axis versus far from rotation axis',
    'labels'        => ['Axis OO\'', 'Near axis: r₁', 'Far from axis: r₂ = 2r₁'],
    'filename'      => $svgFile,
    'original_name' => 'mass-distribution-axis.svg',
    'filesize'      => strlen($svgXml),
    'mime'          => 'image/svg+xml',
]);

// Save Formula Chart on Lesson 1
$courseRepo->saveLessonFormulaChart($lesson1Id, [
    'title'     => 'Moment of Inertia & Axis Theorems',
    'summary'   => 'Reference formulas for discrete point masses, continuous rigid bodies, and parallel/perpendicular axis theorems.',
    'axis_note' => 'All distances r_i are measured perpendicular to the specified rotation axis OO\'.',
    'formulas'  => [
        [
            'label'      => 'Discrete Point Masses',
            'expression' => 'I = Σ m_i r_i²',
            'units'      => 'kg·m²',
            'conditions' => 'Rigid assembly of N particles at perpendicular distances r_i from axis',
            'symbols'    => [
                ['symbol' => 'I', 'meaning' => 'Moment of inertia about axis', 'unit' => 'kg·m²'],
                ['symbol' => 'm_i', 'meaning' => 'Mass of i-th particle', 'unit' => 'kg'],
                ['symbol' => 'r_i', 'meaning' => 'Perpendicular distance from rotation axis', 'unit' => 'm'],
            ],
        ],
        [
            'label'      => 'Parallel-Axis Theorem',
            'expression' => 'I = I_cm + M d²',
            'units'      => 'kg·m²',
            'conditions' => 'Any rigid body of mass M; axis parallel to COM axis at perpendicular distance d',
            'symbols'    => [
                ['symbol' => 'I_cm', 'meaning' => 'Moment of inertia about center-of-mass axis', 'unit' => 'kg·m²'],
                ['symbol' => 'M', 'meaning' => 'Total mass of rigid body', 'unit' => 'kg'],
                ['symbol' => 'd', 'meaning' => 'Perpendicular spacing between parallel axes', 'unit' => 'm'],
            ],
        ],
    ],
]);

// Attach Protected PDF & Structured Handbook on Lesson 1
$pdfFile = "lesson_{$lesson1Id}_handbook_{$uidSuffix}.pdf";
$pdfPath = $courseRepo->getProtectedResourcesBaseDir() . '/' . $pdfFile;
$pdfBin  = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n%%EOF\n";
file_put_contents($pdfPath, $pdfBin);
$createdFiles[] = $pdfPath;
$courseRepo->attachLessonResource($lesson1Id, [
    'filename'      => $pdfFile,
    'title'         => 'Moment of Inertia Concept Notes (PDF)',
    'original_name' => 'moment-of-inertia-notes.pdf',
    'filesize'      => strlen($pdfBin),
    'mime'          => 'application/pdf',
]);
$courseRepo->saveLessonHandbook($lesson1Id, [
    'title'    => 'Moment of Inertia — Concept Handbook',
    'subtitle' => 'Core physical intuition, axis dependence, and standard rigid-body results.',
    'sections' => [
        [
            'id'           => 'sec-1',
            'heading'      => '1. Physical Meaning of Rotational Inertia',
            'body'         => '<p>In translational mechanics, mass alone measures resistance to linear acceleration. In rotational motion about a fixed axis, resistance to angular acceleration depends not only on how much mass a body has, but on how far each mass element sits from the rotation axis.</p>',
            'key_takeaway' => 'Doubling perpendicular distance r from the axis multiplies rotational inertia by four.',
            'formula_note' => 'I = Σ m_i r_i² (SI unit: kg·m²)',
        ],
        [
            'id'           => 'sec-2',
            'heading'      => '2. Why the Axis Must Always Be Specified',
            'body'         => '<p>A single rigid body does not have a single number for moment of inertia. A uniform slender rod of length L has I = (1/12)ML² about the perpendicular bisector through its center, but I = (1/3)ML² when pivoted at one end.</p>',
            'key_takeaway' => 'Always state the axis of rotation before writing down or comparing I.',
            'formula_note' => 'I_end = (1/12)ML² + M(L/2)² = (1/3)ML²',
        ],
    ],
]);

// Save Timestamped Lesson Outline on Lesson 1
$courseRepo->saveLessonOutline($lesson1Id, [
    ['time_seconds' => 0,  'title' => 'Intuition: Near-axis vs far-axis mass distribution'],
    ['time_seconds' => 6,  'title' => 'Definition: I = Σ m_i r_i² and SI unit (kg·m²)'],
    ['time_seconds' => 14, 'title' => 'Axis dependence & uniform rod comparison'],
]);

// Create & Publish Understanding Check on Lesson 1
$chk = $chkRepo->createOrUpdateCheckpoint($lesson1Id, [
    'title'              => 'Moment of Inertia Understanding Check',
    'passing_percentage' => 50.00,
], $adminId);
$chkId = (int) $chk['id'];
$chkRepo->saveQuestions($chkId, [
    [
        'order_index'       => 1,
        'question_text'     => 'If the perpendicular distance r of a point mass m from the rotation axis is doubled, its moment of inertia becomes:',
        'choices'           => [
            ['id' => 'A', 'text' => 'Half'],
            ['id' => 'B', 'text' => 'Unchanged'],
            ['id' => 'C', 'text' => 'Twice as large'],
            ['id' => 'D', 'text' => 'Four times as large'],
        ],
        'correct_choice_id' => 'D',
        'explanation'       => 'Because I = m r², doubling r multiplies I by 2² = 4.',
    ],
    [
        'order_index'       => 2,
        'question_text'     => 'What is the SI unit of moment of inertia?',
        'choices'           => [
            ['id' => 'A', 'text' => 'kg·m'],
            ['id' => 'B', 'text' => 'kg·m²'],
            ['id' => 'C', 'text' => 'N·m'],
            ['id' => 'D', 'text' => 'J·s'],
        ],
        'correct_choice_id' => 'B',
        'explanation'       => 'Mass (kg) times perpendicular distance squared (m²) yields kg·m².',
    ],
]);
$chkRepo->publishCheckpoint($chkId);

// Seed resume position at 08:24 (504s) on Lesson 1 so Returning Home & Chapter Map show "Resume at 08:24"
$progRepo->recordHeartbeat($studentId, $lesson1Id, 504.0, 1120, ['event' => 'play', 'session_id' => 'seed_ses_1', 'seq' => 1]);

// Lesson 2: Parallel-Axis Theorem (Published next sequential lesson)
$lesson2Id = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $rotSecId,
    'title'                    => 'Parallel-axis theorem',
    'slug'                     => 'parallel-axis-theorem-' . $uidSuffix,
    'description'              => 'Relating moment of inertia about any axis to the parallel axis through the center of mass.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'cnm_playback_test_clip_20s.mp4',
    'duration_seconds'         => 900,
    'completion_threshold_pct' => 80,
    'status'                   => 'published',
    'sort_order'               => 2,
    'subject_id'               => (int) $physSubj['subject_id'],
    'topic_id'                 => (int) $physTopic['topic_id'],
]);

// Lesson 3: Rolling Motion (Draft lesson with Mapping Pending for Admin Preview vs Student Isolation)
$draftLessonId = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $rotSecId,
    'title'                    => 'Rolling motion without slipping (Draft)',
    'slug'                     => 'rolling-motion-draft-' . $uidSuffix,
    'description'              => 'Draft concept lecture combining translation and rotation.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'cnm_playback_test_clip_20s.mp4',
    'duration_seconds'         => 600,
    'completion_threshold_pct' => 80,
    'status'                   => 'draft',
    'sort_order'               => 3,
]);

// Lesson 4: Video Unavailable Lesson (Published lesson with missing media file and saved position 08:24)
$unavailLessonId = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $rotSecId,
    'title'                    => 'Conservation of angular momentum',
    'slug'                     => 'angular-momentum-unavail-' . $uidSuffix,
    'description'              => 'Lesson with missing media file to verify honest video unavailable state.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'missing_video_file_404.mp4',
    'duration_seconds'         => 1120,
    'completion_threshold_pct' => 80,
    'status'                   => 'published',
    'sort_order'               => 4,
    'subject_id'               => (int) $physSubj['subject_id'],
    'topic_id'                 => (int) $physTopic['topic_id'],
]);
$progRepo->recordHeartbeat($studentId, $unavailLessonId, 504.0, 1120, ['event' => 'play', 'session_id' => 'seed_ses_unavail', 'seq' => 1]);
// Ensure Lesson 1 is the most recently accessed lesson for CONTINUE LEARNING hero card
$progRepo->recordHeartbeat($studentId, $lesson1Id, 504.0, 1120, ['event' => 'pause', 'session_id' => 'seed_ses_1', 'seq' => 2]);

echo "  [PASS] Created Course #{$courseId}, Rotational Motion Section #{$rotSecId}, Lesson 1 #{$lesson1Id}, Lesson 2 #{$lesson2Id}, Draft #{$draftLessonId}, Unavail #{$unavailLessonId}" . PHP_EOL;

// -----------------------------------------------------------------------------
// STEP 3: Generate Auth Cookies for Admin & Student
// -----------------------------------------------------------------------------
$adminCookie   = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($adminId, time() + 3600, 'logged_in');
$studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');

// -----------------------------------------------------------------------------
// STEP 4: Launch Bounded Headless Chrome Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 4: Executing Bounded Headless Chrome Verification ---" . PHP_EOL;
$jsScript    = __DIR__ . '/ReconnectV1BrowserTest.js';
$evidenceDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/founder_evidence/reconnect_v1';
$artifactDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/reconnect_v1_evidence';

$cmd = 'node "' . $jsScript . '"'
    . ' --admin-cookie "' . $adminCookie . '"'
    . ' --student-cookie "' . $studentCookie . '"'
    . ' --course-id "' . $courseId . '"'
    . ' --lesson1-id "' . $lesson1Id . '"'
    . ' --lesson2-id "' . $lesson2Id . '"'
    . ' --draft-lesson-id "' . $draftLessonId . '"'
    . ' --unavail-lesson-id "' . $unavailLessonId . '"'
    . ' --evidence-dir "' . $evidenceDir . '"'
    . ' --artifact-dir "' . $artifactDir . '"';

$logDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'scratch';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0777, true);
}
$childStdoutFile = $logDir . DIRECTORY_SEPARATOR . "reconnect_v1_child_{$uidSuffix}.stdout.log";
$childStderrFile = $logDir . DIRECTORY_SEPARATOR . "reconnect_v1_child_{$uidSuffix}.stderr.log";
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
        throw new RuntimeException('FATAL: Failed to spawn node browser test process.');
    }

    $startTime = microtime(true);
    $maxExecutionSeconds = 180; // 3-minute hard outer limit
    $timedOut = false;
    $outReader = null;
    $errReader = null;
    $outOffset = 0;
    $errOffset = 0;
    $lastChildExit = -1;
    $initSt = proc_get_status($process);
    $spawnedPid = (int) ($initSt['pid'] ?? 0);
    echo '[' . gmdate('Y-m-d\TH:i:s\Z') . "] [CHILD_STARTUP] pid={$spawnedPid} | deadline_sec={$maxExecutionSeconds}" . PHP_EOL;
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
            echo PHP_EOL . '[' . gmdate('Y-m-d\TH:i:s\Z') . "] [RUNNER TIMEOUT] Hard limit of {$maxExecutionSeconds}s exceeded! Terminating PID {$procPid}..." . PHP_EOL;
            flush();
            if ($procPid > 0 && PHP_OS_FAMILY === 'Windows') {
                @exec("taskkill.exe /PID {$procPid} /T /F 2>NUL");
            } else {
                @proc_terminate($process, 9);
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

    $closeCode = @proc_close($process);
    if ($timedOut) {
        $exitCode = 124;
    } else {
        $exitCode = ($lastChildExit >= 0) ? $lastChildExit : (($closeCode >= 0) ? $closeCode : 0);
    }
} finally {
    @unlink($childStdoutFile);
    @unlink($childStderrFile);

    echo PHP_EOL . "--- Step 5: Teardown Disposable Fixtures & Verify Protected Invariants ---" . PHP_EOL;
    if (!empty($chkId)) {
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_attempts", ['checkpoint_id' => $chkId]);
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoint_questions", ['checkpoint_id' => $chkId]);
        $wpdb->delete("{$wpdb->prefix}cnm_checkpoints", ['id' => $chkId]);
    }
    if (!empty($courseId)) {
        $wpdb->delete("{$wpdb->prefix}cnm_lesson_bookmarks", ['course_id' => $courseId]);
        $wpdb->delete("{$wpdb->prefix}cnm_doubts", ['course_id' => $courseId]);
        $wpdb->delete("{$wpdb->prefix}cnm_lecture_progress", ['course_id' => $courseId]);
        $courseRepo->deleteCourse($courseId);
    }
    foreach ($createdFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
    foreach ([$adminId, $studentId] as $uid) {
        if ($uid > 0) {
            $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $uid]);
            $wpdb->delete("{$wpdb->prefix}cnm_entitlement_audit_log", ['student_id' => $uid]);
            $wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $uid]);
            $wpdb->delete("{$wpdb->prefix}cnm_learning_ledger", ['student_id' => $uid]);
            $wpdb->delete("{$wpdb->prefix}cnm_doubt_action_receipts", ['actor_id' => $uid]);
            wp_delete_user($uid);
        }
    }

    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96ToolStatesAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24After = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $founderRowsAfter = $wpdb->get_results("SELECT id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id IN (336, 337) ORDER BY id ASC", ARRAY_A);

    if (
        empty($s96ScoreAfter) ||
        (float) $s96ScoreAfter['score_obtained'] !== 175.00 ||
        $s96ToolStatesAfter !== 17 ||
        $s95Row24After !== $s95Row24 ||
        $founderRowsAfter !== $founderRows
    ) {
        echo "  [FAIL] Post-test protected invariant check failed!" . PHP_EOL;
        $exitCode = 1;
    } else {
        echo "  [PASS] All protected invariants verified 100% intact after browser run" . PHP_EOL;
    }
}

if ($exitCode !== 0) {
    echo PHP_EOL . "  [FAIL] RECONNECT v1 Browser Verification exited with code {$exitCode}" . PHP_EOL;
    exit($exitCode);
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  RECONNECT v1 BROWSER VERIFICATION COMPLETED SUCCESSFULLY!         " . PHP_EOL;
echo "====================================================================" . PHP_EOL;
exit(0);
