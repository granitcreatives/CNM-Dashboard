<?php
declare(strict_types=1);

/**
 * RECONNECT v1 Slice 3 Browser Runner
 *
 * Orchestrates Headless Chrome CDP verification across 1440x900, 390x844, and 320px for:
 * 1. Saved Moments & Resource References (video_moment, concept_visual, formula_resource, handbook_section),
 *    type filters, personal label editing, inline delete confirmation, and live source status (available, revised, removed).
 * 2. Drawer accessibility: video pause on open without altering currentTime, no auto-resume on close,
 *    focus entry/return, Escape close, background inertness, real CDP Tab/Shift+Tab focus containment,
 *    and mutual exclusion with mobile navigation drawer.
 * 3. Private Doubt Drafts: locked source context, unsaved-draft close guard (Keep editing / Save draft and close / Discard),
 *    private draft save/resume/discard, and strict privacy isolation.
 * 4. Explicit Submission Preview: recipient role, source context, question/note preview, and Included/Excluded privacy summary.
 * 5. Uncertain Submission Recovery: interrupted response handling, fork-on-edit so edited text never reuses original action_id,
 *    and authoritative reconciliation via /courses/doubts/reconcile.
 * 6. Contextual Reply Thread, Student Follow-up, and Explicit Student Resolution (no auto-resolve on read).
 * 7. Session Expiry / Access Removal Draft Preservation & Copy Fallback.
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;
$p = $wpdb->prefix;

// CLI helper mode for live server mutations during the browser run
$cliArgs = $argv ?? [];
$mutateIdx = array_search('--mutate', $cliArgs, true);
if ($mutateIdx !== false) {
    $action    = (string) ($cliArgs[$mutateIdx + 1] ?? '');
    $lessonId  = 0;
    $courseId  = 0;
    $studentId = 0;
    $tutorId   = 0;
    $doubtId   = 0;
    $draftUid  = '';
    $actionId  = '';
    $titleArg  = '';
    $noteArg   = '';
    for ($i = 1; $i < count($cliArgs); $i++) {
        if ($cliArgs[$i] === '--lesson-id') {
            $lessonId = (int) ($cliArgs[++$i] ?? 0);
        } elseif ($cliArgs[$i] === '--course-id') {
            $courseId = (int) ($cliArgs[++$i] ?? 0);
        } elseif ($cliArgs[$i] === '--student-id') {
            $studentId = (int) ($cliArgs[++$i] ?? 0);
        } elseif ($cliArgs[$i] === '--tutor-id') {
            $tutorId = (int) ($cliArgs[++$i] ?? 0);
        } elseif ($cliArgs[$i] === '--doubt-id') {
            $doubtId = (int) ($cliArgs[++$i] ?? 0);
        } elseif ($cliArgs[$i] === '--draft-uid') {
            $draftUid = (string) ($cliArgs[++$i] ?? '');
        } elseif ($cliArgs[$i] === '--action-id') {
            $actionId = (string) ($cliArgs[++$i] ?? '');
        } elseif ($cliArgs[$i] === '--title') {
            $titleArg = (string) ($cliArgs[++$i] ?? '');
        } elseif ($cliArgs[$i] === '--note') {
            $noteArg = (string) ($cliArgs[++$i] ?? '');
        }
    }

    $container  = \CNM\Dashboard\App\Container::getInstance();
    $courseRepo = $container->make(\CNM\Dashboard\Database\CourseRepository::class);
    $doubtCtrl  = $container->make(\CNM\Dashboard\App\Controllers\DoubtController::class);

    if ($action === 'revise_and_remove_sources' && $lessonId > 0) {
        $courseRepo->saveLessonHandbook($lessonId, [
            'title'    => 'Concept Handbook: Rotational Inertia Theorems',
            'subtitle' => 'Rigorous derivations and applicability conditions.',
            'sections' => [
                [
                    'id'           => 'sec_parallel',
                    'heading'      => '1. Parallel-Axis Theorem Proof (Revised Heading)',
                    'title'        => '1. Parallel-Axis Theorem Proof (Revised Heading)',
                    'content'      => '<p>For any rigid body of mass <code>M</code>, shifting the axis of rotation by perpendicular distance <code>d</code> from the center of mass gives <code>I = I_cm + M d^2</code>.</p>',
                    'key_takeaway' => 'Always shift from the center-of-mass axis first.',
                ],
            ],
        ]);
        $meta = $courseRepo->getLessonMeta($lessonId);
        $visuals = $meta['visuals'] ?? [];
        $meta['visuals'] = array_values(array_filter($visuals, static fn($v) => ($v['id'] ?? '') !== 'vis_axis_1'));
        $courseRepo->saveLessonMeta($lessonId, $meta);
        echo json_encode(['ok' => true, 'action' => $action]);
        exit(0);
    }

    if ($action === 'restore_sources' && $lessonId > 0) {
        $courseRepo->saveLessonHandbook($lessonId, [
            'title'    => 'Concept Handbook: Rotational Inertia Theorems',
            'subtitle' => 'Rigorous derivations and applicability conditions.',
            'sections' => [
                [
                    'id'           => 'sec_parallel',
                    'heading'      => '1. Parallel-Axis Theorem Derivation',
                    'title'        => '1. Parallel-Axis Theorem Derivation',
                    'content'      => '<p>For any rigid body of mass <code>M</code>, shifting the axis of rotation by perpendicular distance <code>d</code> from the center of mass gives <code>I = I_cm + M d^2</code> because <code>sum(m_i r_i) = 0</code> in the COM frame.</p>',
                    'key_takeaway' => 'Always shift from the center-of-mass axis first.',
                ],
                [
                    'id'           => 'sec_perp',
                    'heading'      => '2. Planar Lamina Condition',
                    'title'        => '2. Planar Lamina Condition',
                    'content'      => '<p>For a flat lamina in the xy-plane, <code>z_i = 0</code> for every mass element, so <code>r_i^2 = x_i^2 + y_i^2</code>.</p>',
                    'key_takeaway' => 'Do not apply I_z = I_x + I_y to 3D spheres or cylinders.',
                ],
            ],
        ]);
        $meta = $courseRepo->getLessonMeta($lessonId);
        if (!empty($meta['saved_initial_visuals'])) {
            $meta['visuals'] = $meta['saved_initial_visuals'];
            $courseRepo->saveLessonMeta($lessonId, $meta);
        }
        echo json_encode(['ok' => true, 'action' => $action]);
        exit(0);
    }

    if ($action === 'commit_uncertain_doubt' && $lessonId > 0 && $courseId > 0 && $studentId > 0) {
        wp_set_current_user($studentId);
        $req = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/doubts/submit');
        $req->set_param('action_id', $actionId);
        $req->set_param('draft_uid', $draftUid);
        $req->set_param('student_id', $studentId);
        $req->set_param('course_id', $courseId);
        $req->set_param('lesson_id', $lessonId);
        $req->set_param('reference_type', 'handbook_section');
        $req->set_param('source_id', 'sec_parallel');
        $req->set_param('source_title', 'Handbook: 1. Parallel-Axis Theorem Derivation');
        $req->set_param('source_context', 'Handbook Section: 1. Parallel-Axis Theorem Derivation');
        $req->set_param('video_timestamp_seconds', 24);
        $req->set_param('title', $titleArg);
        $req->set_param('context_note', $noteArg);
        $req->set_param('content', $titleArg . ($noteArg !== '' ? ("\n\nContext: " . $noteArg) : ''));
        $res = $doubtCtrl->submitDoubt($req);
        $data = $res->get_data();
        echo json_encode([
            'ok'       => ($res->get_status() === 201 || $res->get_status() === 200),
            'doubt_id' => (int) ($data['doubt_id'] ?? 0),
        ]);
        exit(0);
    }

    if ($action === 'tutor_reply' && $doubtId > 0 && $tutorId > 0) {
        wp_set_current_user($tutorId);
        $req = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/doubts/{$doubtId}/reply");
        $req->set_url_params(['id' => (string) $doubtId]);
        $req->set_param('content', 'Faculty Reply: Because r_i is measured from the Center of Mass, sum(m_i r_i) = M R_cm = 0, so the cross-term 2d sum(m_i r_i) vanishes identically.');
        $req->set_param('action_id', 'act_brw_tut_rep1_' . $doubtId);
        $res = $doubtCtrl->replyDoubt($req);
        echo json_encode(['ok' => ($res->get_status() === 201 || $res->get_status() === 200)]);
        exit(0);
    }

    if ($action === 'tutor_reply_2' && $doubtId > 0 && $tutorId > 0) {
        wp_set_current_user($tutorId);
        $req = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/doubts/{$doubtId}/reply");
        $req->set_url_params(['id' => (string) $doubtId]);
        $req->set_param('content', 'Faculty Reply 2: Yes! Always shift to I_cm first: I_2 = (I_1 - M d_1^2) + M d_2^2.');
        $req->set_param('action_id', 'act_brw_tut_rep2_' . $doubtId);
        $res = $doubtCtrl->replyDoubt($req);
        echo json_encode(['ok' => ($res->get_status() === 201 || $res->get_status() === 200)]);
        exit(0);
    }

    echo json_encode(['ok' => false, 'error' => 'unknown_mutation']);
    exit(1);
}

$passed = 0;
$failed = 0;
$logBuffer = '';

function logSlice3(string $msg): void {
    global $logBuffer;
    $logBuffer .= $msg . PHP_EOL;
    fwrite(STDOUT, $msg . PHP_EOL);
}

function rsb3Ok(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logSlice3("  [PASS] {$msg}");
    } else {
        $failed++;
        logSlice3("  [FAIL] {$msg}");
    }
}

logSlice3("\n====================================================================");
logSlice3("  RECONNECT v1 SLICE 3 BROWSER RUNNER");
logSlice3("====================================================================\n");

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Run Protected Invariant Verification
// -----------------------------------------------------------------------------
logSlice3("--- Section 1: Pre-Run Database Invariant Verification ---");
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
rsb3Ok(true, 'Pre-run protected historical DB invariants verified intact');

$suffix = substr(md5(uniqid('rs3_brw_', true)), 0, 8);
$evidenceDir = dirname(__DIR__, 2) . '/founder_evidence/reconnect_slice3';
$artifactDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/founder_evidence/reconnect_slice3';
if (!is_dir($evidenceDir)) {
    @mkdir($evidenceDir, 0777, true);
}
if (!is_dir($artifactDir)) {
    @mkdir($artifactDir, 0777, true);
}

$container    = \CNM\Dashboard\App\Container::getInstance();
$courseRepo   = $container->make(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo      = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$progressRepo = $container->make(\CNM\Dashboard\Database\LectureProgressRepository::class);

// Clean up any leftover rs3_brw_* fixtures
$resBase = $courseRepo->getProtectedResourcesBaseDir();
foreach (array_merge(glob($resBase . '/rs3_brw_*') ?: [], glob($resBase . '/visuals/rs3_brw_*') ?: []) as $staleFile) {
    @unlink($staleFile);
}
$leftoverCourses = $wpdb->get_col("SELECT id FROM {$p}cnm_courses WHERE slug LIKE 'rs3-brw-course-%'");
foreach ($leftoverCourses as $lcId) {
    $courseRepo->deleteCourse((int) $lcId);
}
$leftoverUsers = $wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'rs3_brw_%'");
foreach ($leftoverUsers as $luId) {
    $wpdb->delete("{$p}cnm_entitlements", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_lesson_bookmarks", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_doubt_action_receipts", ['actor_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_doubt_replies", ['author_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_doubts", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_outbox_events", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_lecture_progress", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_universal_tool_states", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_universal_tool_history", ['student_id' => (int) $luId]);
    wp_delete_user((int) $luId);
}

// -----------------------------------------------------------------------------
// SECTION 2: Seed Disposable Users, Course, Lesson & Resources
// -----------------------------------------------------------------------------
logSlice3("\n--- Section 2: Seed Disposable Users, Course, Lesson & Resources ---");

$studentId = wp_create_user('rs3_brw_stu_' . $suffix, 'Pass123!@#', 'rs3_brw_stu_' . $suffix . '@test.local');
(new WP_User($studentId))->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'slice3_browser_test', 'is_unlimited' => true]);

$tutorId = wp_create_user('rs3_brw_tut_' . $suffix, 'Pass123!@#', 'rs3_brw_tut_' . $suffix . '@test.local');
$tutorUser = new WP_User($tutorId);
$tutorUser->set_role('editor');
$tutorUser->add_cap('cnm_respond_doubts');

$studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');

$courseId = $courseRepo->createCourse([
    'product_code'             => 'reconnect',
    'title'                    => 'Physics — Rotational Dynamics',
    'slug'                     => 'rs3-brw-course-' . $suffix,
    'description'              => 'Concept rebuild for Rotational Inertia and Axis Theorems.',
    'status'                   => 'published',
    'completion_threshold_pct' => 90,
    'sort_order'               => 1,
    'subject_id'               => 1,
    'exam_stream'              => 'JEE',
]);

$sectionId = $courseRepo->createSection([
    'course_id'   => $courseId,
    'title'       => 'Chapter 7: Moment of Inertia & Axis Theorems',
    'description' => 'Parallel-axis and perpendicular-axis theorems.',
    'sort_order'  => 1,
]);

// Ensure sample_lecture.mp4 exists in protected_fixtures
$fixBase = $courseRepo->getProtectedFixturesBaseDir();
if (!is_dir($fixBase)) {
    @mkdir($fixBase, 0777, true);
}
$visDir = $resBase . '/visuals';
if (!is_dir($visDir)) {
    @mkdir($visDir, 0777, true);
}

$lessonId = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $sectionId,
    'title'                    => 'Parallel-Axis & Perpendicular-Axis Theorems',
    'slug'                     => 'rs3-brw-lesson-' . $suffix,
    'summary'                  => 'Derive I = I_cm + M d² and I_z = I_x + I_y with explicit axis conditions.',
    'key_idea'                 => 'The parallel-axis shift I = I_cm + M d² must always originate from the center-of-mass axis.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'duration_seconds'         => 88,
    'completion_threshold_pct' => 90,
    'sort_order'               => 1,
    'status'                   => 'published',
]);

$vis1Filename = 'rs3_brw_vis1_' . $suffix . '.svg';
$vis2Filename = 'rs3_brw_vis2_' . $suffix . '.svg';
$svg1 = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 320"><rect width="600" height="320" fill="#0B1426"/><line x1="200" y1="30" x2="200" y2="290" stroke="#38BDF8" stroke-width="3"/><line x1="380" y1="30" x2="380" y2="290" stroke="#F2B84B" stroke-width="3" stroke-dasharray="8 6"/><text x="140" y="55" fill="#38BDF8" font-size="16" font-family="sans-serif">COM Axis (I_cm)</text><text x="395" y="55" fill="#F2B84B" font-size="16" font-family="sans-serif">Displaced Axis OO\' (d)</text></svg>';
$svg2 = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 320"><rect width="600" height="320" fill="#0B1426"/><circle cx="300" cy="160" r="95" fill="none" stroke="#34D399" stroke-width="3"/><text x="230" y="165" fill="#F4F7FC" font-size="16" font-family="sans-serif">Planar Lamina: I_z = I_x + I_y</text></svg>';
file_put_contents($visDir . '/' . $vis1Filename, $svg1);
file_put_contents($visDir . '/' . $vis2Filename, $svg2);

$courseRepo->addLessonVisual($lessonId, [
    'id'       => 'vis_axis_1',
    'title'    => 'Parallel-Axis Geometry (COM to Displaced Axis d)',
    'caption'  => 'Shifting rotation axis by perpendicular distance d from COM.',
    'alt_text' => 'Diagram of COM axis and parallel axis separated by distance d',
    'filename' => $vis1Filename,
    'mime'     => 'image/svg+xml',
    'labels'   => [
        ['term' => 'I_cm', 'detail' => 'Moment of inertia through Center of Mass'],
        ['term' => 'd',    'detail' => 'Perpendicular separation between parallel axes'],
    ],
]);
$courseRepo->addLessonVisual($lessonId, [
    'id'       => 'vis_lamina_2',
    'title'    => 'Perpendicular-Axis Planar Lamina Condition',
    'caption'  => 'Valid strictly for 2D planar bodies where z_i = 0.',
    'alt_text' => 'Planar lamina with orthogonal axes x, y in-plane and z normal',
    'filename' => $vis2Filename,
    'mime'     => 'image/svg+xml',
    'labels'   => [
        ['term' => 'I_z = I_x + I_y', 'detail' => 'Perpendicular-axis relation for planar lamina'],
    ],
]);
$courseRepo->addLessonVisual($lessonId, [
    'id'       => 'visual_41500',
    'title'    => 'Free-Body Diagram A (41500)',
    'caption'  => 'Colliding legacy CRC32 visual A.',
    'alt_text' => 'Free-body diagram A',
    'filename' => $vis1Filename,
    'mime'     => 'image/svg+xml',
]);
$courseRepo->addLessonVisual($lessonId, [
    'id'       => 'visual_42626',
    'title'    => 'Angular Momentum Diagram B (42626)',
    'caption'  => 'Colliding legacy CRC32 visual B.',
    'alt_text' => 'Angular momentum diagram B',
    'filename' => $vis2Filename,
    'mime'     => 'image/svg+xml',
]);

// Save copy of initial visuals array inside lesson meta so restore_sources can restore it cleanly
$metaInit = $courseRepo->getLessonMeta($lessonId);
$metaInit['saved_initial_visuals'] = $metaInit['visuals'] ?? [];
$courseRepo->saveLessonMeta($lessonId, $metaInit);

$courseRepo->saveLessonFormulaChart($lessonId, [
    'title'     => 'Rotational Inertia Axis Theorems — Formula Reference',
    'summary'   => 'Core theorem expressions, variable definitions, SI units, and validity conditions.',
    'axis_note' => 'All distances d and coordinates (x_i, y_i) are measured perpendicular to the respective rotation axes.',
    'formulas'  => [
        [
            'id'         => 'formula_0',
            'name'       => 'Parallel-Axis Theorem',
            'expression' => 'I = I_cm + M d²',
            'units'      => 'kg·m²',
            'conditions' => 'Valid for any 2D or 3D rigid body; reference axis must pass through the Center of Mass (COM).',
            'symbols'    => [
                ['symbol' => 'I_cm', 'meaning' => 'Moment of inertia about COM axis', 'unit' => 'kg·m²'],
                ['symbol' => 'M',    'meaning' => 'Total mass of rigid body',         'unit' => 'kg'],
                ['symbol' => 'd',    'meaning' => 'Perpendicular distance between parallel axes', 'unit' => 'm'],
            ],
        ],
        [
            'id'         => 'formula_1',
            'name'       => 'Perpendicular-Axis Theorem',
            'expression' => 'I_z = I_x + I_y',
            'units'      => 'kg·m²',
            'conditions' => 'Valid strictly for a planar lamina lying in the xy-plane with z-axis perpendicular to the plane.',
            'symbols'    => [
                ['symbol' => 'I_x, I_y', 'meaning' => 'In-plane orthogonal moments of inertia', 'unit' => 'kg·m²'],
                ['symbol' => 'I_z',      'meaning' => 'Normal-axis moment of inertia',          'unit' => 'kg·m²'],
            ],
        ],
    ],
]);

$courseRepo->saveLessonHandbook($lessonId, [
    'title'    => 'Concept Handbook: Rotational Inertia Theorems',
    'subtitle' => 'Rigorous derivations and applicability conditions.',
    'sections' => [
        [
            'id'           => 'sec_parallel',
            'heading'      => '1. Parallel-Axis Theorem Derivation',
            'title'        => '1. Parallel-Axis Theorem Derivation',
            'content'      => '<p>For any rigid body of mass <code>M</code>, shifting the axis of rotation by perpendicular distance <code>d</code> from the center of mass gives <code>I = I_cm + M d^2</code> because <code>sum(m_i r_i) = 0</code> in the COM frame.</p>',
            'key_takeaway' => 'Always shift from the center-of-mass axis first.',
        ],
        [
            'id'           => 'sec_perp',
            'heading'      => '2. Planar Lamina Condition',
            'title'        => '2. Planar Lamina Condition',
            'content'      => '<p>For a flat lamina in the xy-plane, <code>z_i = 0</code> for every mass element, so <code>r_i^2 = x_i^2 + y_i^2</code>.</p>',
            'key_takeaway' => 'Do not apply I_z = I_x + I_y to 3D spheres or cylinders.',
        ],
    ],
]);

$progressRepo->recordHeartbeat($studentId, $lessonId, 24, 88, [
    'event'      => 'pause',
    'session_id' => 'rs3_seed_sess',
    'seq'        => 1,
]);

rsb3Ok($courseId > 0 && $lessonId > 0, "Seeded disposable RECONNECT course #{$courseId} and lesson #{$lessonId}");

// -----------------------------------------------------------------------------
// SECTION 3: Execute Headless Chrome Browser Journey
// -----------------------------------------------------------------------------
logSlice3("\n--- Section 3: Headless Chrome CDP Verification ---");
$phpBin = PHP_BINARY;
$phpIni = php_ini_loaded_file() ?: '';
$jsScript = __DIR__ . '/ReconnectSlice3BrowserTest.js';

$cmd = 'node "' . $jsScript . '"'
    . ' --site-url "http://cnm-student-dashboard.local"'
    . ' --student-cookie "' . $studentCookie . '"'
    . ' --student-id "' . $studentId . '"'
    . ' --tutor-id "' . $tutorId . '"'
    . ' --course-id "' . $courseId . '"'
    . ' --lesson-id "' . $lessonId . '"'
    . ' --php-bin "' . $phpBin . '"'
    . ' --php-ini "' . $phpIni . '"'
    . ' --runner-script "' . __FILE__ . '"'
    . ' --evidence-dir "' . $evidenceDir . '"'
    . ' --artifact-dir "' . $artifactDir . '"';

$childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_rs3_out_');
$childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_rs3_err_');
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
            logSlice3(rtrim($line, "\r"));
        }
    }
    @unlink($childStdoutFile);
}
if (is_file($childStderrFile)) {
    $errTxt = (string) file_get_contents($childStderrFile);
    if ($errTxt !== '') {
        foreach (explode("\n", rtrim($errTxt, "\r\n")) as $line) {
            logSlice3(rtrim($line, "\r"));
        }
    }
    @unlink($childStderrFile);
}
rsb3Ok($browserExitCode === 0, "Headless Chrome Slice 3 Browser Journey exited with code {$browserExitCode}");

// -----------------------------------------------------------------------------
// SECTION 4: Cleanup Disposable Fixtures & Verify Protected Invariants
// -----------------------------------------------------------------------------
logSlice3("\n--- Section 4: Cleanup & Post-Run Protected Database Invariants ---");
@unlink($visDir . '/' . $vis1Filename);
@unlink($visDir . '/' . $vis2Filename);

$wpdb->delete("{$p}cnm_lesson_bookmarks", ['lesson_id' => $lessonId]);
$doubtIds = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$p}cnm_doubts WHERE lesson_id = %d", $lessonId));
foreach ($doubtIds as $dId) {
    $wpdb->delete("{$p}cnm_doubt_action_receipts", ['doubt_id' => (int) $dId]);
    $wpdb->delete("{$p}cnm_doubt_replies", ['doubt_id' => (int) $dId]);
}
$wpdb->delete("{$p}cnm_doubts", ['lesson_id' => $lessonId]);
$wpdb->delete("{$p}cnm_outbox_events", ['student_id' => $studentId]);
$wpdb->delete("{$p}cnm_lecture_progress", ['lesson_id' => $lessonId]);
$courseRepo->deleteCourse($courseId);

foreach ([$studentId, $tutorId] as $uId) {
    $wpdb->delete("{$p}cnm_entitlements", ['student_id' => (int) $uId]);
    $wpdb->delete("{$p}cnm_universal_tool_states", ['student_id' => (int) $uId]);
    $wpdb->delete("{$p}cnm_universal_tool_history", ['student_id' => (int) $uId]);
    wp_delete_user((int) $uId);
}

$s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

rsb3Ok(wp_json_encode($s96ScoreBefore) === wp_json_encode($s96ScoreAfter), 'Post-check: Student 96 score row 167 is 100% byte-identical');
rsb3Ok($s96ToolsBefore === $s96ToolsAfter, 'Post-check: Student 96 universal tool states count is unchanged (17)');
rsb3Ok(wp_json_encode($s95Row24Before) === wp_json_encode($s95Row24After), 'Post-check: Student 95 row 24 is 100% byte-identical');
rsb3Ok($rev336Before === $rev336After, 'Post-check: Founder review rows 336 and 337 are intact');

logSlice3("\n====================================================================");
logSlice3("  SLICE 3 BROWSER RUNNER SUMMARY: {$passed} runner checks passed, {$failed} failed");
logSlice3("====================================================================");

file_put_contents($evidenceDir . '/raw_browser_test.log', $logBuffer);
@copy($evidenceDir . '/raw_browser_test.log', $artifactDir . '/raw_browser_test.log');

exit($failed > 0 || $browserExitCode !== 0 ? 1 : 0);
