<?php
declare(strict_types=1);

/**
 * RECONNECT v1 Slice 5A Browser Runner — Concept Library Only
 *
 * Orchestrates Headless Chrome CDP verification across 1440x900, 390x844, and 320px for:
 * 1. Concept Library Entry & Shell Integration:
 *    - Renders inside RECONNECT shell (`context = 'reconnect'`, `active_target = 'library'`)
 *    - Displays only published resources from published, entitled RECONNECT courses/lessons
 *    - Strictly excludes draft lessons, draft courses, and unentitled courses
 *    - Surfaces configured-but-unavailable resources honestly in `#cnm-library-unavailable-section`
 * 2. Search & Filter by Subject, Chapter, and Resource Type:
 *    - Subject filter (`Physics` vs `Chemistry`) updates visible cards and scopes Chapter dropdown options
 *    - Chapter filter (`section_{id}`) narrows cards to the selected chapter
 *    - Resource Type pills (`All Types`, `Visuals`, `Formula Charts`, `Handbooks`) filter by resource type
 *    - Search query (`q`) filters across titles, captions, formulas, and handbook sections
 * 3. Honest Empty ("No Matches") & Query Failure States:
 *    - Search query with no matches (`subject=all, chapter=all, type=all`) preserves student's query in
 *      `#cnm-library-search-input` and `#cnm-library-empty-query-text`, shows `Edit search` as primary,
 *      hides `Clear filters`, and clicking `Edit search` focuses/selects `#cnm-library-search-input` without wiping
 *    - Filter combination with no matches shows `Clear filters`, which clears only filters while keeping search separate
 *    - Simulated query failure (`__cnmSimulateLibraryQueryFailure`) displays `#cnm-library-error-state` while keeping
 *      search and filters intact; clicking `Retry loading library` recovers and renders matching cards
 * 4. Canonical Bookmark Save/Remove & Interrupted-Request Recovery:
 *    - Server failure before commit (`__cnmSimulateLibraryBookmarkServerFailure`) does NOT show green `✓ Saved`;
 *      displays `.cnm-library-card-recovery` with `Retry save`; clicking `Retry save` succeeds and confirms `✓ Saved`
 *    - Committed write with lost response (`__cnmSimulateLostLibraryBookmarkResponse`) displays `.cnm-library-card-recovery`;
 *      clicking `Retry save` replays the identical `action_id` idempotently (or `Reconcile status` reconciles via GET)
 *      and confirms `✓ Saved` with zero duplicate DB rows
 *    - Removing a saved bookmark transitions back to `Save reference`
 * 5. Exact Resource Opening in Lesson Player & Validated Return Context Restoration:
 *    - Opening Visual #2 (`vis_parallel`) opens `#pane-visuals` with `vis_parallel` selected and `← Return to Concept Library` visible
 *    - Clicking `← Return to Concept Library` returns to `/dashboard/courses/library` and restores search query `q`,
 *      `subject`, `chapter`, `type`, and highlights/scrolls to the restored card (`.is-restored-target`)
 *    - Opening Formula Chart opens `#pane-formula-chart`
 *    - Opening Handbook Section 2 (`sec_parallel_axis`) opens `#pane-handbook` with Section 2 active
 * 6. Responsive Viewports & Cleanliness:
 *    - 1440x900 (Desktop), 390x844 (Mobile), and 320px (Compact Mobile) with zero horizontal overflow (`scrollWidth <= clientWidth`),
 *      >=44px primary touch targets, zero PHP warnings/notices, and zero JS console/page errors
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

function logSlice5A(string $msg): void {
    global $logBuffer;
    $logBuffer .= $msg . PHP_EOL;
    fwrite(STDOUT, $msg . PHP_EOL);
}

function rsb5AOk(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logSlice5A("  [PASS] {$msg}");
    } else {
        $failed++;
        logSlice5A("  [FAIL] {$msg}");
    }
}

logSlice5A("\n====================================================================");
logSlice5A("  RECONNECT v1 SLICE 5A (CONCEPT LIBRARY) BROWSER RUNNER");
logSlice5A("====================================================================\n");

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Run Protected Invariant Verification
// -----------------------------------------------------------------------------
logSlice5A("--- Section 1: Pre-Run Database Invariant Verification ---");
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
rsb5AOk(true, 'Pre-run protected historical DB invariants verified intact');

$suffix = substr(md5(uniqid('rs5a_brw_', true)), 0, 8);
$evidenceDir = dirname(__DIR__, 2) . '/founder_evidence/reconnect_slice5a';
$artifactDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/founder_evidence/reconnect_slice5a';
if (!is_dir($evidenceDir)) {
    @mkdir($evidenceDir, 0777, true);
}
if (!is_dir($artifactDir)) {
    @mkdir($artifactDir, 0777, true);
}

$container    = \CNM\Dashboard\App\Container::getInstance();
$courseRepo   = $container->make(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo      = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$bookmarkRepo = $container->make(\CNM\Dashboard\Database\LessonBookmarkRepository::class);

// Clean up any leftover rs5a_brw_* fixtures
$leftoverCourses = $wpdb->get_col("SELECT id FROM {$p}cnm_courses WHERE slug LIKE 'rs5a-brw-%'");
foreach ($leftoverCourses as $lcId) {
    $courseRepo->deleteCourse((int) $lcId);
}
$leftoverUsers = $wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'rs5a_brw_%'");
foreach ($leftoverUsers as $luId) {
    $wpdb->delete("{$p}cnm_entitlements", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_lesson_bookmarks", ['student_id' => (int) $luId]);
    $wpdb->delete("{$p}cnm_universal_tool_states", ['student_id' => (int) $luId]);
    wp_delete_user((int) $luId);
}

// -----------------------------------------------------------------------------
// SECTION 2: Seed Disposable Users, Courses, Chapters, Lessons & Supplements
// -----------------------------------------------------------------------------
logSlice5A("\n--- Section 2: Seed Disposable Users, Courses, Lessons & Supplements ---");

$studentId = wp_create_user('rs5a_brw_stu_' . $suffix, 'Pass123!@#', 'rs5a_brw_stu_' . $suffix . '@test.local');
(new WP_User($studentId))->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);
update_user_meta($studentId, 'cnm_target_exam', 'JEE');
$entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'slice5a_browser_test', 'is_unlimited' => true]);

$studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');

// Create valid SVG visual fixtures on disk
$visDir = $courseRepo->getProtectedResourcesBaseDir() . '/visuals';
if (!is_dir($visDir)) {
    wp_mkdir_p($visDir);
}
$vis1Filename = "rs5a_vis1_{$suffix}.svg";
$vis2Filename = "rs5a_vis2_{$suffix}.svg";
$vis3Filename = "rs5a_vis3_{$suffix}.svg";

$svgRing = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 480 220"><rect width="480" height="220" fill="#0B1220"/><circle cx="240" cy="110" r="70" stroke="#38bdf8" stroke-width="5" fill="none"/><circle cx="240" cy="110" r="5" fill="#F2B84B"/><text x="24" y="34" fill="#F4F7FC" font-family="sans-serif" font-size="14" font-weight="bold">Thin Ring Axis: I = M R²</text></svg>';
$svgParallel = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 480 220"><rect width="480" height="220" fill="#0B1220"/><line x1="180" y1="30" x2="180" y2="190" stroke="#38bdf8" stroke-width="3"/><line x1="300" y1="30" x2="300" y2="190" stroke="#F2B84B" stroke-width="3" stroke-dasharray="6,4"/><line x1="180" y1="110" x2="300" y2="110" stroke="#34d399" stroke-width="3"/><text x="225" y="100" fill="#34d399" font-family="sans-serif" font-size="14" font-weight="bold">d</text><text x="24" y="34" fill="#F4F7FC" font-family="sans-serif" font-size="14" font-weight="bold">Parallel Axis Shift: I = I_cm + M d²</text></svg>';
$svgOrbit = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 480 220"><rect width="480" height="220" fill="#0B1220"/><circle cx="200" cy="110" r="26" fill="#38bdf8"/><circle cx="200" cy="110" r="68" stroke="#F2B84B" stroke-width="3" fill="none"/><text x="24" y="34" fill="#F4F7FC" font-family="sans-serif" font-size="14" font-weight="bold">Bound Circular Orbit vs Escape Trajectory</text></svg>';

file_put_contents($visDir . '/' . $vis1Filename, $svgRing);
file_put_contents($visDir . '/' . $vis2Filename, $svgParallel);
file_put_contents($visDir . '/' . $vis3Filename, $svgOrbit);

// Course 1: Physics (subject_id = 2 in wp_cnm_academic_subjects)
$physicsCourseId = $courseRepo->createCourse([
    'product_code'             => 'reconnect',
    'title'                    => 'Physics — Rotational Mechanics & Gravitation',
    'slug'                     => 'rs5a-brw-phys-' . $suffix,
    'description'              => 'Published Physics RECONNECT course for Slice 5A Concept Library browser verification.',
    'status'                   => 'published',
    'completion_threshold_pct' => 90,
    'sort_order'               => 1,
    'subject_id'               => 2,
    'subject_name'             => 'Physics',
    'exam_stream'              => 'JEE',
    'is_test_fixture'          => 0,
]);

$physChap1Id = $courseRepo->createSection([
    'course_id'   => $physicsCourseId,
    'title'       => 'Chapter 1: Rotational Dynamics',
    'description' => 'Moment of inertia, torque, and parallel axis theorem.',
    'sort_order'  => 1,
]);

$physChap2Id = $courseRepo->createSection([
    'course_id'   => $physicsCourseId,
    'title'       => 'Chapter 2: Gravitation & Orbits',
    'description' => 'Gravitational potential and orbital energy.',
    'sort_order'  => 2,
]);

// Physics Lesson 1 (Ch 1): 2 Valid Visuals + 1 Broken Visual + Formula Chart + 2 Handbook Sections
$physLesson1Id = $courseRepo->createLesson([
    'course_id'                => $physicsCourseId,
    'section_id'               => $physChap1Id,
    'title'                    => 'Moment of Inertia & Parallel Axis Theorem',
    'slug'                     => 'rs5a-brw-phys-l1-' . $suffix,
    'summary'                  => 'Rotational inertia of rigid bodies and parallel axis shifts.',
    'key_idea'                 => 'I = I_cm + M d² relates any parallel axis to the center-of-mass axis.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'duration_seconds'         => 88,
    'completion_threshold_pct' => 90,
    'sort_order'               => 1,
    'status'                   => 'published',
]);

$courseRepo->addLessonVisual($physLesson1Id, [
    'id'       => 'vis_ring',
    'filename' => $vis1Filename,
    'title'    => 'Thin Ring Rotational Axis Diagram',
    'label'    => 'Primary Concept Diagram',
    'alt_text' => 'Diagram of a thin ring of radius R rotating about its central perpendicular axis',
    'caption'  => 'All mass elements lie at distance R from the axis, yielding I = M R².',
    'labels'   => [
        ['term' => 'Rotation Axis', 'detail' => 'Perpendicular through ring center O'],
        ['term' => 'Ring Radius R', 'detail' => 'Uniform distance of all mass elements dm'],
    ],
    'mime'     => 'image/svg+xml',
]);
$courseRepo->addLessonVisual($physLesson1Id, [
    'id'       => 'vis_parallel',
    'filename' => $vis2Filename,
    'title'    => 'Parallel Axis Shift Geometry',
    'label'    => 'Theorem Visual',
    'alt_text' => 'Parallel axis displaced by perpendicular distance d from center of mass',
    'caption'  => 'Shifting the rotation axis by perpendicular distance d adds M d² to I_cm.',
    'labels'   => [
        ['term' => 'Centroidal Axis', 'detail' => 'Passes through center of mass CM'],
        ['term' => 'Displaced Axis', 'detail' => 'Parallel axis at perpendicular separation d'],
    ],
    'mime'     => 'image/svg+xml',
]);
$courseRepo->addLessonVisual($physLesson1Id, [
    'id'       => 'vis_broken',
    'filename' => 'missing_nonexistent_gyroscope_' . $suffix . '.svg',
    'title'    => 'Broken Missing Gyroscope Diagram',
    'label'    => 'Unavailable Visual',
    'alt_text' => 'Missing file fixture',
    'caption'  => 'Configured visual whose underlying file is missing.',
    'mime'     => 'image/svg+xml',
]);

$courseRepo->saveLessonFormulaChart($physLesson1Id, [
    'title'    => 'Rotational Inertia & Parallel Axis Formula Chart',
    'overview' => 'Valid for rigid bodies rotating about a fixed axis in an inertial reference frame.',
    'entries'  => [
        [
            'id'         => 'formula_0',
            'name'       => 'Thin Ring Moment of Inertia',
            'expression' => 'I = M R²',
            'units'      => 'kg·m²',
            'conditions' => 'Axis through center perpendicular to ring plane',
            'symbols'    => [
                ['symbol' => 'I', 'meaning' => 'Moment of inertia', 'unit' => 'kg·m²'],
                ['symbol' => 'M', 'meaning' => 'Total mass', 'unit' => 'kg'],
                ['symbol' => 'R', 'meaning' => 'Ring radius', 'unit' => 'm'],
            ],
        ],
        [
            'id'         => 'formula_1',
            'name'       => 'Parallel Axis Theorem',
            'expression' => 'I = I_cm + M d²',
            'units'      => 'kg·m²',
            'conditions' => 'Any axis parallel to center-of-mass axis separated by d',
            'symbols'    => [
                ['symbol' => 'I_cm', 'meaning' => 'Center of mass inertia', 'unit' => 'kg·m²'],
                ['symbol' => 'd', 'meaning' => 'Perpendicular distance between axes', 'unit' => 'm'],
            ],
        ],
    ],
]);

$courseRepo->saveLessonHandbook($physLesson1Id, [
    'title'    => 'Rotational Dynamics Concept Handbook',
    'summary'  => 'Physical derivations, axis conditions, and problem-solving checkpoints.',
    'sections' => [
        [
            'id'           => 'sec_mass_dist',
            'title'        => '1. Mass Distribution & Rotational Inertia',
            'content'      => '<p>Unlike linear mass, rotational inertia depends quadratically on how far mass is distributed from the rotation axis.</p>',
            'formula_note' => 'I = ∑ m_i r_i²',
            'key_takeaway' => 'Moving mass twice as far from the axis quadruples its contribution to moment of inertia.',
        ],
        [
            'id'           => 'sec_parallel_axis',
            'title'        => '2. Applying the Parallel Axis Theorem',
            'content'      => '<p>Always start from the center-of-mass moment of inertia I_cm before shifting to a displaced parallel axis.</p>',
            'formula_note' => 'I_axis = I_cm + M d²',
            'key_takeaway' => 'Never shift directly between two non-centroidal axes without passing through I_cm.',
        ],
    ],
]);

// Physics Lesson 2 (Ch 2): 1 Valid Visual + 1 Broken PDF Handbook
$physLesson2Id = $courseRepo->createLesson([
    'course_id'                => $physicsCourseId,
    'section_id'               => $physChap2Id,
    'title'                    => 'Orbital Velocity & Escape Energy',
    'slug'                     => 'rs5a-brw-phys-l2-' . $suffix,
    'summary'                  => 'Bound circular orbits and escape speed from planetary surfaces.',
    'key_idea'                 => 'Escape speed is sqrt(2) times circular orbital speed at the same radius.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'duration_seconds'         => 88,
    'completion_threshold_pct' => 90,
    'sort_order'               => 1,
    'status'                   => 'published',
]);
$courseRepo->addLessonVisual($physLesson2Id, [
    'id'       => 'vis_orbit',
    'filename' => $vis3Filename,
    'title'    => 'Circular vs Escape Trajectory Diagram',
    'label'    => 'Orbital Visual',
    'alt_text' => 'Comparison of bound circular orbit and parabolic escape trajectory',
    'caption'  => 'At v = sqrt(2GM/r), total mechanical energy reaches zero.',
    'mime'     => 'image/svg+xml',
]);
$courseRepo->attachLessonResource($physLesson2Id, [
    'title'         => 'Unavailable Gravitation Supplement PDF',
    'filename'      => 'nonexistent_gravitation_handbook_' . $suffix . '.pdf',
    'original_name' => 'nonexistent_gravitation_handbook.pdf',
    'filesize'      => 20480,
]);

// Draft Lesson inside Physics Ch 1 (MUST NOT appear in Concept Library)
$draftLessonId = $courseRepo->createLesson([
    'course_id'                => $physicsCourseId,
    'section_id'               => $physChap1Id,
    'title'                    => 'Draft Unpublished Precession Lesson',
    'slug'                     => 'rs5a-brw-draft-les-' . $suffix,
    'summary'                  => 'Draft lesson.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'duration_seconds'         => 88,
    'completion_threshold_pct' => 90,
    'sort_order'               => 2,
    'status'                   => 'draft',
]);
$courseRepo->addLessonVisual($draftLessonId, [
    'id'       => 'vis_draft_secret',
    'filename' => $vis1Filename,
    'title'    => 'Secret Draft Gyroscope Diagram',
    'label'    => 'Draft Visual',
    'alt_text' => 'Should never be visible to students',
    'caption'  => 'Unpublished visual.',
    'mime'     => 'image/svg+xml',
]);

// Course 2: Chemistry (subject_id = 3 in wp_cnm_academic_subjects)
$chemCourseId = $courseRepo->createCourse([
    'product_code'             => 'reconnect',
    'title'                    => 'Chemistry — Chemical Thermodynamics',
    'slug'                     => 'rs5a-brw-chem-' . $suffix,
    'description'              => 'Published Chemistry RECONNECT course for Slice 5A Concept Library verification.',
    'status'                   => 'published',
    'completion_threshold_pct' => 90,
    'sort_order'               => 2,
    'subject_id'               => 3,
    'subject_name'             => 'Chemistry',
    'exam_stream'              => 'JEE',
    'is_test_fixture'          => 0,
]);

$chemChap1Id = $courseRepo->createSection([
    'course_id'   => $chemCourseId,
    'title'       => 'Chapter 1: Gibbs Free Energy & Spontaneity',
    'description' => 'Enthalpy, entropy, and spontaneity criteria.',
    'sort_order'  => 1,
]);

$chemLesson1Id = $courseRepo->createLesson([
    'course_id'                => $chemCourseId,
    'section_id'               => $chemChap1Id,
    'title'                    => 'Gibbs Free Energy & Equilibrium Constant',
    'slug'                     => 'rs5a-brw-chem-l1-' . $suffix,
    'summary'                  => 'Relating standard free energy change to K_eq.',
    'key_idea'                 => 'ΔG° = -R T ln K connects thermodynamic spontaneity to chemical equilibrium.',
    'media_provider'           => 'local_fixture',
    'media_reference'          => 'sample_lecture.mp4',
    'duration_seconds'         => 88,
    'completion_threshold_pct' => 90,
    'sort_order'               => 1,
    'status'                   => 'published',
]);
$courseRepo->saveLessonFormulaChart($chemLesson1Id, [
    'title'    => 'Gibbs Free Energy & Equilibrium Formula Chart',
    'overview' => 'Standard state 1 bar, temperature T in Kelvin.',
    'entries'  => [
        [
            'id'         => 'formula_gibbs',
            'name'       => 'Gibbs-Helmholtz Spontaneity Relation',
            'expression' => 'ΔG = ΔH - T ΔS',
            'units'      => 'kJ·mol⁻¹',
            'conditions' => 'Constant temperature T and pressure P',
            'symbols'    => [
                ['symbol' => 'ΔG', 'meaning' => 'Gibbs free energy change', 'unit' => 'kJ·mol⁻¹'],
                ['symbol' => 'ΔH', 'meaning' => 'Enthalpy change', 'unit' => 'kJ·mol⁻¹'],
                ['symbol' => 'ΔS', 'meaning' => 'Entropy change', 'unit' => 'J·mol⁻¹·K⁻¹'],
            ],
        ],
    ],
]);
$courseRepo->saveLessonHandbook($chemLesson1Id, [
    'title'    => 'Thermodynamics Spontaneity Handbook',
    'summary'  => 'Sign criteria for ΔH, ΔS, and ΔG across temperature regimes.',
    'sections' => [
        [
            'id'           => 'sec_gibbs_sign',
            'title'        => '1. Spontaneity Sign Table for ΔG',
            'content'      => '<p>A process at constant T and P is spontaneous when ΔG &lt; 0.</p>',
            'formula_note' => 'ΔG° = -R T ln K_eq',
            'key_takeaway' => 'When ΔH < 0 and ΔS > 0, the reaction is spontaneous at all temperatures.',
        ],
    ],
]);

rsb5AOk(
    $physicsCourseId > 0 && $chemCourseId > 0 && $physLesson1Id > 0 && $physLesson2Id > 0 && $chemLesson1Id > 0,
    "Seeded disposable Physics course #{$physicsCourseId}, Chemistry course #{$chemCourseId}, and lessons #{$physLesson1Id}, #{$physLesson2Id}, #{$chemLesson1Id}"
);

// -----------------------------------------------------------------------------
// SECTION 3: Execute Headless Chrome Browser Journey
// -----------------------------------------------------------------------------
logSlice5A("\n--- Section 3: Headless Chrome CDP Verification ---");
$jsScript = __DIR__ . '/ReconnectSlice5ABrowserTest.js';

$cmd = 'node "' . $jsScript . '"'
    . ' --site-url "http://cnm-student-dashboard.local"'
    . ' --student-cookie "' . $studentCookie . '"'
    . ' --student-id "' . $studentId . '"'
    . ' --phys-course-id "' . $physicsCourseId . '"'
    . ' --chem-course-id "' . $chemCourseId . '"'
    . ' --phys-chap1-id "' . $physChap1Id . '"'
    . ' --phys-chap2-id "' . $physChap2Id . '"'
    . ' --chem-chap1-id "' . $chemChap1Id . '"'
    . ' --phys-lesson1-id "' . $physLesson1Id . '"'
    . ' --phys-lesson2-id "' . $physLesson2Id . '"'
    . ' --chem-lesson1-id "' . $chemLesson1Id . '"'
    . ' --evidence-dir "' . $evidenceDir . '"'
    . ' --artifact-dir "' . $artifactDir . '"';

$childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_rs5a_out_');
$childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_rs5a_err_');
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
            logSlice5A(rtrim($line, "\r"));
        }
    }
    @unlink($childStdoutFile);
}
if (is_file($childStderrFile)) {
    $errTxt = (string) file_get_contents($childStderrFile);
    if ($errTxt !== '') {
        foreach (explode("\n", rtrim($errTxt, "\r\n")) as $line) {
            logSlice5A(rtrim($line, "\r"));
        }
    }
    @unlink($childStderrFile);
}
rsb5AOk($browserExitCode === 0, "Headless Chrome Slice 5A Browser Journey exited with code {$browserExitCode}");

// -----------------------------------------------------------------------------
// SECTION 4: Cleanup Disposable Fixtures & Verify Protected Invariants
// -----------------------------------------------------------------------------
logSlice5A("\n--- Section 4: Cleanup & Post-Run Protected Database Invariants ---");

foreach ([$vis1Filename, $vis2Filename, $vis3Filename] as $vf) {
    $pFile = $visDir . '/' . $vf;
    if (file_exists($pFile)) {
        @unlink($pFile);
    }
}

foreach ([$physLesson1Id, $physLesson2Id, $draftLessonId, $chemLesson1Id] as $lId) {
    $wpdb->delete("{$p}cnm_lecture_progress", ['lesson_id' => $lId]);
    $wpdb->delete("{$p}cnm_lesson_bookmarks", ['lesson_id' => $lId]);
    delete_option("cnm_lesson_meta_{$lId}");
}
foreach ([$physChap1Id, $physChap2Id, $chemChap1Id] as $secId) {
    delete_option("cnm_section_meta_{$secId}");
}
foreach ([$physicsCourseId, $chemCourseId] as $cId) {
    delete_option("cnm_course_meta_{$cId}");
    $courseRepo->deleteCourse($cId);
}

$wpdb->delete("{$p}cnm_entitlements", ['student_id' => (int) $studentId]);
$wpdb->delete("{$p}cnm_lesson_bookmarks", ['student_id' => (int) $studentId]);
$wpdb->delete("{$p}cnm_universal_tool_states", ['student_id' => (int) $studentId]);
wp_delete_user((int) $studentId);

$s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
$remCourses    = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_courses WHERE slug LIKE 'rs5a-brw-%'");

rsb5AOk(wp_json_encode($s96ScoreBefore) === wp_json_encode($s96ScoreAfter), 'Post-check: Student 96 score row 167 is 100% byte-identical');
rsb5AOk($s96ToolsBefore === $s96ToolsAfter, 'Post-check: Student 96 universal tool states count is unchanged (17)');
rsb5AOk(wp_json_encode($s95Row24Before) === wp_json_encode($s95Row24After), 'Post-check: Student 95 row 24 is 100% byte-identical');
rsb5AOk($rev336Before === $rev336After, 'Post-check: Founder review rows 336 and 337 are intact');
rsb5AOk($remCourses === 0, 'Post-check: Zero disposable rs5a-brw-* courses remain');

logSlice5A("\n====================================================================");
logSlice5A("  SLICE 5A BROWSER RUNNER SUMMARY: {$passed} runner checks passed, {$failed} failed");
logSlice5A("====================================================================");

file_put_contents($evidenceDir . '/raw_browser_test.log', $logBuffer);
@copy($evidenceDir . '/raw_browser_test.log', $artifactDir . '/raw_browser_test.log');

exit($failed > 0 || $browserExitCode !== 0 ? 1 : 0);
