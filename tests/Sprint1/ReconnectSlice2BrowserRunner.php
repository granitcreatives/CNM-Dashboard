<?php
declare(strict_types=1);

/**
 * RECONNECT v1 Slice 2 Browser Runner
 *
 * Orchestrates Headless Chrome CDP verification for:
 * A. Video-led lesson workspace (16:9 stage, controls outside stage, speed/mute/volume/captions/fullscreen, saved position & ?t= clamping).
 * B. Timestamped lesson outline (authored timestamps, deliberate seek, honest empty state on lesson without outline).
 * C. Concept visual viewer (Moment of Inertia diagram with OO' axis and r₁/r₂ brackets, zoom/pan/drag/keyboard/reset, return to lesson).
 * D. Formula resource viewer (expressions, symbol table, SI units, conditions, axis reference, mobile containment).
 * E. Flowing Handbook reader (structured HTML rendering without double-escaping, A-/A/A+, TOC, Prev/Next, search + no-results,
 *    section memory + renamed/removed section notice, optional protected PDF vs unavailable notice).
 * F. Navigation return-context preservation, pausing on resource tab entry without auto-resume on return,
 *    7 honest resource states, and video unavailable state (with saved position when > 0, hidden when 0).
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;
$p = $wpdb->prefix;

// CLI helper mode for live endpoint state-transition mutations during browser run
$cliArgs = $argv ?? [];
$mutateIdx = array_search('--mutate', $cliArgs, true);
if ($mutateIdx !== false) {
    $action    = (string) ($cliArgs[$mutateIdx + 1] ?? '');
    $lessonId  = 0;
    $studentId = 0;
    $suffixArg = '';
    for ($i = 1; $i < count($cliArgs); $i++) {
        if ($cliArgs[$i] === '--lesson-id') {
            $lessonId = (int) ($cliArgs[++$i] ?? 0);
        } elseif ($cliArgs[$i] === '--student-id') {
            $studentId = (int) ($cliArgs[++$i] ?? 0);
        } elseif ($cliArgs[$i] === '--suffix') {
            $suffixArg = (string) ($cliArgs[++$i] ?? '');
        }
    }
    $courseRepo = cnm_app(\CNM\Dashboard\Database\CourseRepository::class);
    $entRepo    = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);
    $resBase    = $courseRepo->getProtectedResourcesBaseDir();
    $visualsDir = $resBase . '/visuals';

    if ($action === 'restore_visual_and_formula' && $lessonId > 0) {
        $visFile = 'rs2_live_recovered_' . $suffixArg . '.svg';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 300" width="640" height="300"><rect width="640" height="300" rx="12" fill="#0B1426"/><text x="320" y="150" fill="#38BDF8" font-family="Inter, sans-serif" font-size="18" font-weight="700" text-anchor="middle">Recovered Parallel-Axis Diagram (OO\' to COM offset d)</text></svg>';
        file_put_contents($visualsDir . '/' . $visFile, $svg);
        $meta = $courseRepo->getLessonMeta($lessonId);
        $meta['visuals'] = [[
            'id'       => 'vis_live_rec',
            'title'    => 'Recovered Parallel-Axis Offset Diagram',
            'caption'  => 'Live-recovered diagram showing perpendicular offset d between COM axis and parallel axis.',
            'alt_text' => 'Diagram of COM axis and parallel axis separated by perpendicular offset d.',
            'filename' => $visFile,
            'mime'     => 'image/svg+xml',
            'labels'   => [
                ['term' => 'Offset d', 'detail' => 'Perpendicular separation between parallel axes (m).'],
            ],
        ]];
        $courseRepo->saveLessonMeta($lessonId, $meta);
        $courseRepo->saveLessonFormulaChart($lessonId, [
            'title'     => 'Parallel-Axis Formula Sheet',
            'summary'   => 'Initial published formula reference for Parallel-Axis Theorem.',
            'axis_note' => 'Both axes must be strictly parallel and separated by perpendicular distance d.',
            'formulas'  => [[
                'name'       => 'Parallel-Axis Theorem',
                'expression' => 'I = I_cm + M d²',
                'units'      => 'kg·m²',
                'conditions' => 'Rigid body of mass M about displaced parallel axis.',
                'symbols'    => [
                    ['symbol' => 'I_cm', 'meaning' => 'COM moment of inertia', 'unit' => 'kg·m²'],
                    ['symbol' => 'd',    'meaning' => 'Perpendicular axis offset', 'unit' => 'm'],
                ],
            ]],
        ]);
        echo json_encode(['ok' => true, 'action' => $action]);
        exit(0);
    }

    if ($action === 'revise_supplements' && $lessonId > 0) {
        $meta = $courseRepo->getLessonMeta($lessonId);
        if (!empty($meta['visuals'][0])) {
            $meta['visuals'][0]['title']   = 'Revised Parallel-Axis Diagram v2';
            $meta['visuals'][0]['caption'] = 'Updated caption: shifting from I_cm by perpendicular distance d adds M d².';
        }
        $courseRepo->saveLessonMeta($lessonId, $meta);
        $courseRepo->saveLessonFormulaChart($lessonId, [
            'title'     => 'Revised Parallel-Axis Formula Sheet v2',
            'summary'   => 'Updated formula summary after live author revision.',
            'axis_note' => 'Updated axis note: d is measured strictly perpendicular to the COM axis.',
            'formulas'  => [[
                'name'       => 'Parallel-Axis Theorem (Revised)',
                'expression' => 'I_parallel = I_cm + M d²',
                'units'      => 'kg·m²',
                'conditions' => 'Applies to any rigid body of total mass M.',
                'symbols'    => [
                    ['symbol' => 'I_parallel', 'meaning' => 'Displaced axis rotational inertia', 'unit' => 'kg·m²'],
                    ['symbol' => 'M',          'meaning' => 'Total rigid-body mass',             'unit' => 'kg'],
                ],
            ]],
        ]);
        $courseRepo->saveLessonHandbook($lessonId, [
            'title'    => 'Concept Handbook: Parallel-Axis Theorem (Revised)',
            'subtitle' => 'Live-updated handbook notes.',
            'sections' => [
                [
                    'id'           => 'sec-parallel-derivation',
                    'title'        => '1. Parallel-Axis Theorem Statement',
                    'content'      => '<h4>Revised Parallel-Axis Proof</h4><p>Updated live derivation content showing <code>I_parallel = I_cm + M d²</code> when the linear cross-term vanishes at the center of mass.</p>',
                    'key_takeaway' => 'Updated takeaway: COM axis minimizes rotational inertia among all parallel axes.',
                ],
            ],
        ]);
        echo json_encode(['ok' => true, 'action' => $action]);
        exit(0);
    }

    if ($action === 'rename_handbook_section' && $lessonId > 0) {
        $courseRepo->saveLessonHandbook($lessonId, [
            'title'    => 'Concept Handbook: Parallel-Axis Theorem (Revised)',
            'subtitle' => 'Live-updated handbook notes.',
            'sections' => [
                [
                    'id'           => 'sec-parallel-derivation',
                    'title'        => '1. Renamed Parallel-Axis Theorem Heading',
                    'content'      => '<h4>Revised Parallel-Axis Proof</h4><p>Section heading was updated while preserving section ID <code>sec-parallel-derivation</code>.</p>',
                    'key_takeaway' => 'COM axis minimizes rotational inertia.',
                ],
                [
                    'id'           => 'sec-second-keep',
                    'title'        => '2. Tangential Axis Application for Ring & Disc',
                    'content'      => '<h4>Shifting to a Rim Tangent</h4><p>For a uniform disc of radius <code>R</code>, shifting to a parallel axis through the rim gives <code>I = ½ M R² + M R² = (3/2) M R²</code>.</p>',
                    'key_takeaway' => 'Shifting to the rim adds M R².',
                ],
            ],
        ]);
        echo json_encode(['ok' => true, 'action' => $action]);
        exit(0);
    }

    if ($action === 'remove_handbook_section' && $lessonId > 0) {
        $courseRepo->saveLessonHandbook($lessonId, [
            'title'    => 'Concept Handbook: Parallel-Axis Theorem (Revised)',
            'subtitle' => 'Live-updated handbook notes.',
            'sections' => [
                [
                    'id'           => 'sec-second-keep',
                    'title'        => '2. Tangential Axis Application for Ring & Disc',
                    'content'      => '<h4>Shifting to a Rim Tangent</h4><p>For a uniform disc of radius <code>R</code>, shifting to a parallel axis through the rim gives <code>I = (3/2) M R²</code>.</p>',
                    'key_takeaway' => 'Shifting to the rim adds M R².',
                ],
            ],
        ]);
        echo json_encode(['ok' => true, 'action' => $action]);
        exit(0);
    }

    if ($action === 'unpublish_handbook' && $lessonId > 0) {
        $meta = $courseRepo->getLessonMeta($lessonId);
        unset($meta['handbook'], $meta['resource_filename'], $meta['resource_title']);
        $courseRepo->saveLessonMeta($lessonId, $meta);
        echo json_encode(['ok' => true, 'action' => $action]);
        exit(0);
    }

    if ($action === 'revoke_entitlement' && $studentId > 0) {
        $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $studentId, 'product_code' => 'reconnect']);
        echo json_encode(['ok' => true, 'action' => $action]);
        exit(0);
    }

    if ($action === 'restore_entitlement_and_handbook' && $lessonId > 0 && $studentId > 0) {
        $entRepo->grantEntitlement($studentId, 'reconnect', ['is_unlimited' => true]);
        $courseRepo->saveLessonHandbook($lessonId, [
            'title'    => 'Concept Handbook: Parallel-Axis Theorem (Restored)',
            'subtitle' => 'Restored handbook notes after entitlement and publication recovery.',
            'sections' => [
                [
                    'id'           => 'sec-second-keep',
                    'title'        => '1. Restored Tangential Axis Application',
                    'content'      => '<h4>Restored Handbook Section</h4><p>This section was rendered live after entitlement and publication were restored.</p>',
                    'key_takeaway' => 'Live recovery verified without page reload.',
                ],
            ],
        ]);
        echo json_encode(['ok' => true, 'action' => $action]);
        exit(0);
    }

    echo json_encode(['ok' => false, 'error' => 'unknown_mutation']);
    exit(1);
}

$passed = 0;
$failed = 0;
$logBuffer = '';

function logSlice2(string $msg): void {
    global $logBuffer;
    $logBuffer .= $msg . PHP_EOL;
    fwrite(STDOUT, $msg . PHP_EOL);
}

function rsb2Ok(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        logSlice2("  [PASS] {$msg}");
    } else {
        $failed++;
        logSlice2("  [FAIL] {$msg}");
    }
}

logSlice2("\n====================================================================");
logSlice2("  RECONNECT v1 SLICE 2 BROWSER RUNNER");
logSlice2("====================================================================\n");

// -----------------------------------------------------------------------------
// SECTION 1: Pre-Run Protected Invariant Verification
// -----------------------------------------------------------------------------
logSlice2("--- Section 1: Pre-Run Database Invariant Verification ---");
$s96ScoreBefore = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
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
rsb2Ok(true, 'Pre-run protected historical DB invariants verified intact');

$suffix = substr(md5(uniqid('rs2_brw_', true)), 0, 8);
$createdUsers = [];
$createdCourses = [];
$createdFiles = [];

$evidenceDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/founder_evidence/reconnect_slice2';
$artifactDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/founder_evidence/reconnect_slice2';

if (!is_dir($evidenceDir)) {
    wp_mkdir_p($evidenceDir);
}
if (!is_dir($artifactDir)) {
    wp_mkdir_p($artifactDir);
}

$childStdoutFile = tempnam(sys_get_temp_dir(), 'cnm_rs2_out_');
$childStderrFile = tempnam(sys_get_temp_dir(), 'cnm_rs2_err_');
$exitCode = 0;

$courseRepo = cnm_app(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo    = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);

try {
    // 1. Create Entitled Student
    $studentId = (int) wp_create_user('stu_rs2_' . $suffix, 'BrowserPass123!', 'stu_rs2_' . $suffix . '@example.test');
    (new WP_User($studentId))->set_role('student');
    update_user_meta($studentId, 'cnm_onboarding_completed', '1');
    $entRepo->grantEntitlement($studentId, 'reconnect', ['is_unlimited' => true]);
    $createdUsers[] = $studentId;

    // 2. Create Published Physics Course
    $courseId = $courseRepo->createCourse([
        'title'                    => 'Rotational Motion & Mechanics',
        'slug'                     => 'rot-mech-s2-' . $suffix,
        'description'              => 'Physics course syllabus',
        'product_code'             => 'reconnect',
        'status'                   => 'published',
        'is_test_fixture'          => 1,
        'completion_threshold_pct' => 80,
    ]);
    $createdCourses[] = $courseId;
    $courseRepo->saveCourseMeta($courseId, ['subject_id' => 2, 'exam_stream' => 'JEE']);

    $chKey = md5('physics_rotational_motion');
    $sectionId = $courseRepo->createSection([
        'course_id'  => $courseId,
        'title'      => 'Rotational Motion',
        'sort_order' => 1,
    ]);

    // Lesson 0 (Prerequisite): Vectors & Force Components
    $prereqLessonId = $courseRepo->createLesson([
        'course_id'                => $courseId,
        'section_id'               => $sectionId,
        'title'                    => 'Vectors & Force Components',
        'slug'                     => 'vectors-force-s2-' . $suffix,
        'duration_seconds'         => 600,
        'media_reference'          => 'sample_lecture.mp4',
        'status'                   => 'published',
        'sort_order'               => 1,
        'completion_threshold_pct' => 80,
    ]);

    // Lesson 1 (Primary Slice 2 Lesson): Moment of Inertia (88s matching sample_lecture.mp4 87.52s)
    $lesson1Id = $courseRepo->createLesson([
        'course_id'                => $courseId,
        'section_id'               => $sectionId,
        'title'                    => 'Moment of Inertia',
        'slug'                     => 'moment-of-inertia-s2-' . $suffix,
        'content_notes'            => 'Understand how mass distribution relative to rotation axis OO\' determines rotational inertia I = ∑ mᵢ rᵢ².',
        'duration_seconds'         => 88,
        'media_reference'          => 'sample_lecture.mp4',
        'status'                   => 'published',
        'sort_order'               => 2,
        'completion_threshold_pct' => 80,
    ]);

    // Lesson 2 (Secondary Lesson for duration-mismatch, empty-outline, unavailable-PDF & live refresh checks): Parallel-Axis Theorem
    $lesson2Id = $courseRepo->createLesson([
        'course_id'                => $courseId,
        'section_id'               => $sectionId,
        'title'                    => 'Parallel-Axis Theorem',
        'slug'                     => 'parallel-axis-s2-' . $suffix,
        'content_notes'            => 'Relating center-of-mass rotational inertia I_cm to any parallel displaced axis.',
        'duration_seconds'         => 1120,
        'media_reference'          => 'sample_lecture.mp4',
        'status'                   => 'published',
        'sort_order'               => 3,
        'completion_threshold_pct' => 80,
    ]);

    $courseRepo->saveSectionMeta($sectionId, [
        'subject_id'             => 2,
        'chapter_key'            => $chKey,
        'prerequisite_lesson_id' => $prereqLessonId,
        'prerequisite_note'      => 'Before torque and rotational inertia: review Vectors & Force Components',
    ]);

    // Prepare protected resource directories & files
    $resBase     = $courseRepo->getProtectedResourcesBaseDir();
    $visualsDir  = $resBase . '/visuals';
    $captionsDir = $resBase . '/captions';
    if (!is_dir($visualsDir)) {
        wp_mkdir_p($visualsDir);
    }
    if (!is_dir($captionsDir)) {
        wp_mkdir_p($captionsDir);
    }

    // Valid SVG Diagram 1: Moment of Inertia with Rotation Axis OO' and perpendicular distance brackets r1 and r2
    $svgDiagram1 = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 680 340" width="680" height="340">
  <rect width="680" height="340" rx="12" fill="#0B1426" stroke="#2B3B52" stroke-width="1.5"/>
  <text x="340" y="34" fill="#F4F7FC" font-family="Inter, sans-serif" font-size="16" font-weight="700" text-anchor="middle">Moment of Inertia (I = ∑ mᵢ rᵢ²) Relative to Rotation Axis OO'</text>
  <!-- Rotation Axis OO' at x = 190 -->
  <line x1="190" y1="58" x2="190" y2="292" stroke="#F2B84B" stroke-width="2.5" stroke-dasharray="6,4"/>
  <text x="190" y="52" fill="#F2B84B" font-family="Inter, sans-serif" font-size="13" font-weight="700" text-anchor="middle">O (Rotation Axis)</text>
  <text x="190" y="312" fill="#F2B84B" font-family="Inter, sans-serif" font-size="13" font-weight="700" text-anchor="middle">O'</text>
  <!-- Case A: Mass near axis OO' (r1 = 0.20 m from x=190 to x=270) -->
  <text x="32" y="122" fill="#BBC7D8" font-family="Inter, sans-serif" font-size="13" font-weight="600">Equal mass near axis:</text>
  <line x1="190" y1="125" x2="270" y2="125" stroke="#38BDF8" stroke-width="2.5"/>
  <line x1="190" y1="117" x2="190" y2="133" stroke="#38BDF8" stroke-width="2.5"/>
  <line x1="270" y1="117" x2="270" y2="133" stroke="#38BDF8" stroke-width="2.5"/>
  <text x="230" y="110" fill="#38BDF8" font-family="Inter, sans-serif" font-size="12" font-weight="700" text-anchor="middle">r₁ = 0.20 m</text>
  <circle cx="270" cy="125" r="15" fill="#38BDF8"/>
  <text x="270" y="129" fill="#070E1B" font-family="Inter, sans-serif" font-size="12" font-weight="800" text-anchor="middle">m</text>
  <text x="450" y="129" fill="#BBC7D8" font-family="Inter, sans-serif" font-size="12.5">I₁ = m r₁² (Smaller rotational inertia)</text>
  <!-- Case B: Mass far from axis OO' (r2 = 0.60 m from x=190 to x=430) -->
  <text x="32" y="232" fill="#BBC7D8" font-family="Inter, sans-serif" font-size="13" font-weight="600">Equal mass far from axis:</text>
  <line x1="190" y1="235" x2="430" y2="235" stroke="#F2B84B" stroke-width="2.5"/>
  <line x1="190" y1="227" x2="190" y2="243" stroke="#F2B84B" stroke-width="2.5"/>
  <line x1="430" y1="227" x2="430" y2="243" stroke="#F2B84B" stroke-width="2.5"/>
  <text x="310" y="220" fill="#F2B84B" font-family="Inter, sans-serif" font-size="12" font-weight="700" text-anchor="middle">r₂ = 0.60 m</text>
  <circle cx="430" cy="235" r="15" fill="#F2B84B"/>
  <text x="430" y="239" fill="#070E1B" font-family="Inter, sans-serif" font-size="12" font-weight="800" text-anchor="middle">m</text>
  <text x="465" y="239" fill="#F4F7FC" font-family="Inter, sans-serif" font-size="12.5" font-weight="700">I₂ = m r₂² = 9 I₁</text>
</svg>
SVG;

    // Valid SVG Diagram 2: Parallel-Axis Theorem
    $svgDiagram2 = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 680 340" width="680" height="340">
  <rect width="680" height="340" rx="12" fill="#0B1426" stroke="#2B3B52" stroke-width="1.5"/>
  <text x="340" y="34" fill="#F4F7FC" font-family="Inter, sans-serif" font-size="16" font-weight="700" text-anchor="middle">Parallel-Axis Shift (I = I_cm + M d²) Between Parallel Axes</text>
  <ellipse cx="260" cy="180" rx="110" ry="75" fill="#162238" stroke="#38BDF8" stroke-width="2"/>
  <line x1="260" y1="64" x2="260" y2="296" stroke="#38BDF8" stroke-width="2.5" stroke-dasharray="5,4"/>
  <text x="260" y="54" fill="#38BDF8" font-family="Inter, sans-serif" font-size="12.5" font-weight="700" text-anchor="middle">COM Axis (I_cm)</text>
  <circle cx="260" cy="180" r="6" fill="#38BDF8"/>
  <text x="235" y="172" fill="#F4F7FC" font-family="Inter, sans-serif" font-size="12" font-weight="700">COM (M)</text>
  <line x1="430" y1="64" x2="430" y2="296" stroke="#F2B84B" stroke-width="2.5" stroke-dasharray="5,4"/>
  <text x="430" y="54" fill="#F2B84B" font-family="Inter, sans-serif" font-size="12.5" font-weight="700" text-anchor="middle">Displaced Parallel Axis (I)</text>
  <line x1="260" y1="180" x2="430" y2="180" stroke="#F2B84B" stroke-width="2.5"/>
  <line x1="260" y1="172" x2="260" y2="188" stroke="#F2B84B" stroke-width="2.5"/>
  <line x1="430" y1="172" x2="430" y2="188" stroke="#F2B84B" stroke-width="2.5"/>
  <text x="345" y="168" fill="#F2B84B" font-family="Inter, sans-serif" font-size="13" font-weight="700" text-anchor="middle">d (perpendicular offset)</text>
</svg>
SVG;

    $visFile1 = 'rs2_moi_axis_' . $suffix . '.svg';
    $visFile2 = 'rs2_parallel_axis_' . $suffix . '.svg';
    file_put_contents($visualsDir . '/' . $visFile1, $svgDiagram1);
    file_put_contents($visualsDir . '/' . $visFile2, $svgDiagram2);
    $createdFiles[] = $visualsDir . '/' . $visFile1;
    $createdFiles[] = $visualsDir . '/' . $visFile2;

    $courseRepo->addLessonVisual($lesson1Id, [
        'id'       => 'vis_moi_1',
        'title'    => 'Mass Distribution & Perpendicular Distance r from Axis OO\'',
        'caption'  => 'Perpendicular distance brackets r₁ (0.20 m) and r₂ (0.60 m) run directly from rotation axis OO\' to each particle center m.',
        'alt_text' => 'Diagram comparing equal masses m at r1 = 0.20 m and r2 = 0.60 m measured perpendicularly from rotation axis OO\'.',
        'filename' => $visFile1,
        'mime'     => 'image/svg+xml',
        'labels'   => [
            ['term' => 'Rotation Axis OO\'', 'detail' => 'Fixed reference line about which angular rotation occurs.'],
            ['term' => 'Perpendicular Distance r', 'detail' => 'Shortest right-angle distance from OO\' to mass m (SI unit: m).'],
        ],
    ]);
    $courseRepo->addLessonVisual($lesson1Id, [
        'id'       => 'vis_moi_2',
        'title'    => 'Parallel-Axis Offset d Between COM Axis and Displaced Axis',
        'caption'  => 'Shifting from the center-of-mass axis I_cm to a parallel axis separated by perpendicular distance d adds M d².',
        'alt_text' => 'Diagram showing center-of-mass axis I_cm and parallel axis displaced by perpendicular distance d.',
        'filename' => $visFile2,
        'mime'     => 'image/svg+xml',
        'labels'   => [
            ['term' => 'COM Axis (I_cm)', 'detail' => 'Axis passing through the body center of mass.'],
            ['term' => 'Offset d', 'detail' => 'Perpendicular distance between the two parallel axes (SI unit: m).'],
        ],
    ]);

    // Timestamped Lesson Outline on Lesson 1 (valid timestamps within 87.52s media timeline)
    $courseRepo->saveLessonOutline($lesson1Id, [
        ['id' => 'out_axis', 'timestamp_seconds' => 0,  'title' => 'Defining rotation axis OO\' and perpendicular distance r', 'summary' => 'Why rotational inertia depends on axis choice'],
        ['id' => 'out_disc', 'timestamp_seconds' => 24, 'title' => 'Discrete particle system: I = ∑ mᵢ rᵢ²',                   'summary' => 'Comparing equal masses near and far from OO\''],
        ['id' => 'out_cont', 'timestamp_seconds' => 52, 'title' => 'Continuous rigid bodies: I = ∫ r² dm',                     'summary' => 'Ring, disc, and rod symmetry integrals'],
    ]);

    // Formula Chart on Lesson 1
    $courseRepo->saveLessonFormulaChart($lesson1Id, [
        'title'     => 'Moment of Inertia & Parallel-Axis Formula Sheet',
        'summary'   => 'Authoritative equations, SI units, symbol definitions, and axis reference conditions for rotational inertia.',
        'axis_note' => 'Always specify the rotation axis OO\' before computing I. Every distance rᵢ or d is measured strictly perpendicular to OO\'.',
        'formulas'  => [
            [
                'name'       => 'Discrete System Moment of Inertia',
                'expression' => 'I = ∑ mᵢ rᵢ²',
                'units'      => 'kg·m²',
                'conditions' => 'Rigid system of N discrete particles rotating about fixed axis OO\'.',
                'symbols'    => [
                    ['symbol' => 'I',  'meaning' => 'Moment of inertia about rotation axis OO\'', 'unit' => 'kg·m²'],
                    ['symbol' => 'mᵢ', 'meaning' => 'Mass of the i-th particle',                  'unit' => 'kg'],
                    ['symbol' => 'rᵢ', 'meaning' => 'Perpendicular distance from axis OO\' to mᵢ', 'unit' => 'm'],
                ],
            ],
            [
                'name'       => 'Parallel-Axis Theorem',
                'expression' => 'I = I_cm + M d²',
                'units'      => 'kg·m²',
                'conditions' => 'Rigid body of total mass M; displaced axis must be parallel to the axis through the center of mass (COM).',
                'symbols'    => [
                    ['symbol' => 'I_cm', 'meaning' => 'Moment of inertia about parallel COM axis',      'unit' => 'kg·m²'],
                    ['symbol' => 'M',    'meaning' => 'Total mass of the rigid body',                   'unit' => 'kg'],
                    ['symbol' => 'd',    'meaning' => 'Perpendicular spacing between the parallel axes', 'unit' => 'm'],
                ],
            ],
        ],
    ]);

    // Flowing Handbook on Lesson 1
    $courseRepo->saveLessonHandbook($lesson1Id, [
        'title'    => 'Concept Handbook: Moment of Inertia & Mass Distribution',
        'subtitle' => 'Structured reference notes, derivations, and standard symmetry axes for Rotational Motion.',
        'sections' => [
            [
                'id'           => 'sec-physical-meaning',
                'title'        => '1. Physical Meaning of Rotational Inertia',
                'content'      => '<h4>Why Perpendicular Distance From Axis OO\' Dominates</h4><p>In translational dynamics, mass <code>M</code> alone measures resistance to linear acceleration. In rotational motion about a fixed axis <strong>OO\'</strong>, torque produces angular acceleration according to <code>τ_ext = I α</code>, where each mass element contributes in proportion to the <em>square</em> of its perpendicular distance <code>r</code> from <strong>OO\'</strong>.</p><ul><li>Moving a particle from <code>r₁ = 0.20 m</code> to <code>r₂ = 0.60 m</code> triples the lever arm and increases its rotational inertia by a factor of <strong>9</strong>.</li><li>Changing the rotation axis changes the set of perpendicular distances <code>rᵢ</code> and therefore yields a different value of <code>I</code>.</li></ul><div class="equation">I = ∑ mᵢ rᵢ²   and   I = ∫ r² dm   (SI unit: kg·m²)</div>',
                'key_takeaway' => 'Moment of inertia is not an intrinsic scalar of a body alone; it is always defined relative to a specific rotation axis OO\'.',
                'formula_note' => 'I = ∑ mᵢ rᵢ² (kg·m²)',
            ],
            [
                'id'           => 'sec-standard-bodies',
                'title'        => '2. Standard Rigid-Body Symmetry Axes',
                'content'      => '<h4>Comparing Ring, Disc, and Rod</h4><p>For continuous rigid bodies of total mass <code>M</code>, evaluating <code>I = ∫ r² dm</code> about the standard symmetry axis through the center of mass gives:</p><table><thead><tr><th>Rigid Body</th><th>Rotation Axis Orientation</th><th>Moment of Inertia (I_cm)</th></tr></thead><tbody><tr><td>Thin Circular Ring (radius R)</td><td>Perpendicular to plane through center</td><td>M R²</td></tr><tr><td>Uniform Circular Disc (radius R)</td><td>Perpendicular to plane through center</td><td>½ M R²</td></tr><tr><td>Uniform Thin Rod (length L)</td><td>Perpendicular to rod through midpoint</td><td>(1/12) M L²</td></tr></tbody></table>',
                'key_takeaway' => 'A thin ring has twice the moment of inertia of a uniform disc of equal mass M and radius R because all of the ring\'s mass lies at the maximum distance r = R.',
                'formula_note' => 'I_ring = M R² vs I_disc = ½ M R²',
            ],
        ],
    ]);

    // Valid Protected PDF on Lesson 1
    $pdfFile1 = 'rs2_handbook_' . $suffix . '.pdf';
    file_put_contents($resBase . '/' . $pdfFile1, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
    $createdFiles[] = $resBase . '/' . $pdfFile1;
    $courseRepo->attachLessonResource($lesson1Id, [
        'filename' => $pdfFile1,
        'title'    => 'Rotational Inertia Printable Handbook (PDF)',
        'filesize' => filesize($resBase . '/' . $pdfFile1),
    ]);

    // Valid WebVTT Captions on Lesson 1
    $vttFile1 = 'rs2_captions_' . $suffix . '.vtt';
    $vttBody = "WEBVTT\n\n00:00:00.000 --> 00:00:20.000\nWelcome to Moment of Inertia. Notice rotation axis OO' and perpendicular distance r.\n\n00:00:20.000 --> 00:00:45.000\nAt 00:24 we compare equal masses m at r1 = 0.20 m and r2 = 0.60 m from axis OO'.\n\n00:00:45.000 --> 00:01:25.000\nAt 00:52 we integrate continuous rigid bodies I = integral r^2 dm.\n";
    file_put_contents($captionsDir . '/' . $vttFile1, $vttBody);
    $createdFiles[] = $captionsDir . '/' . $vttFile1;
    $courseRepo->attachLessonCaptions($lesson1Id, [
        'filename' => $vttFile1,
        'label'    => 'English',
        'srclang'  => 'en',
    ]);

    // On Lesson 2: configure an initially missing visual on disk (so visuals_status is unavailable),
    // a Handbook with 1 section, AND a missing PDF reference so #cnm-handbook-pdf-unavailable-notice is rendered
    $courseRepo->addLessonVisual($lesson2Id, [
        'id'       => 'vis_missing_initial',
        'title'    => 'Missing Parallel-Axis Diagram',
        'caption'  => 'Initial missing visual file to test live recovery.',
        'alt_text' => 'Missing diagram',
        'filename' => 'missing_visual_file_' . $suffix . '.svg',
        'mime'     => 'image/svg+xml',
    ]);
    $createdFiles[] = $visualsDir . '/rs2_live_recovered_' . $suffix . '.svg';
    $courseRepo->saveLessonHandbook($lesson2Id, [
        'title'    => 'Concept Handbook: Parallel-Axis Theorem',
        'subtitle' => 'Shifting rotational inertia between parallel axes.',
        'sections' => [
            [
                'id'           => 'sec-parallel-derivation',
                'title'        => '1. Parallel-Axis Theorem Statement',
                'content'      => '<p>For any rigid body of mass <code>M</code>, the moment of inertia about an axis parallel to the center-of-mass axis and displaced by perpendicular distance <code>d</code> is <code>I = I_cm + M d²</code>.</p>',
                'key_takeaway' => 'The minimum moment of inertia among all parallel axes is always about the axis passing through the center of mass.',
            ],
        ],
    ]);
    $courseRepo->attachLessonResource($lesson2Id, [
        'filename' => 'missing_pdf_file_' . $suffix . '.pdf',
        'title'    => 'Parallel-Axis Printable Supplement (PDF)',
    ]);

    // Seed saved progress on Lesson 1 at 24 seconds (00:24) within 88s media duration
    $wpdb->insert("{$p}cnm_lecture_progress", [
        'student_id'                => $studentId,
        'course_id'                 => $courseId,
        'lesson_id'                 => $lesson1Id,
        'last_position_seconds'     => 24,
        'furthest_position_seconds' => 24,
        'watched_seconds'           => 24,
        'watched_intervals'         => json_encode([[0, 24]]),
        'duration_seconds'          => 88,
        'is_completed'              => 0,
        'progress_percent'          => 27.3,
        'last_played_at'            => current_time('mysql'),
        'updated_at'                => current_time('mysql'),
    ]);

    // Seed saved moment at 00:24 on Lesson 1
    $wpdb->insert("{$p}cnm_lesson_bookmarks", [
        'student_id'        => $studentId,
        'course_id'         => $courseId,
        'lesson_id'         => $lesson1Id,
        'timestamp_seconds' => 24,
        'title'             => 'Mass distribution r₁ vs r₂',
        'created_at'        => current_time('mysql'),
    ]);

    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');

    rsb2Ok(true, "Seeded Slice 2 fixtures: Student #{$studentId}, Course #{$courseId}, Lesson 1 #{$lesson1Id}, Lesson 2 #{$lesson2Id}");

    $jsScript = __DIR__ . '/ReconnectSlice2BrowserTest.js';
    $phpBin   = PHP_BINARY;
    $phpIni   = (string) php_ini_loaded_file();
    $cmd = 'node "' . $jsScript . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --student-cookie "' . $studentCookie . '"'
        . ' --student-id "' . $studentId . '"'
        . ' --course-id "' . $courseId . '"'
        . ' --lesson1-id "' . $lesson1Id . '"'
        . ' --lesson2-id "' . $lesson2Id . '"'
        . ' --suffix "' . $suffix . '"'
        . ' --php-bin "' . $phpBin . '"'
        . ' --php-ini "' . $phpIni . '"'
        . ' --runner-script "' . __FILE__ . '"'
        . ' --evidence-dir "' . $evidenceDir . '"'
        . ' --artifact-dir "' . $artifactDir . '"';

    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDev, 'r'],
        1 => ['file', $childStdoutFile, 'wb'],
        2 => ['file', $childStderrFile, 'wb'],
    ];

    $process = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('FATAL: Failed to launch node ReconnectSlice2BrowserTest.js');
    }

    $startTime = microtime(true);
    $maxExecutionSeconds = 150;
    $timedOut = false;

    while (true) {
        $status = proc_get_status($process);
        if (!$status['running']) {
            $exitCode = (int) $status['exitcode'];
            break;
        }
        if ((microtime(true) - $startTime) > $maxExecutionSeconds) {
            $timedOut = true;
            $pid = (int) $status['pid'];
            if (PHP_OS_FAMILY === 'Windows' && $pid > 0) {
                @exec("taskkill /PID {$pid} /T /F 2>&1");
            } else {
                @proc_terminate($process, 9);
            }
            $exitCode = 124;
            break;
        }
        usleep(150000);
    }
    @proc_close($process);
    $elapsedSec = round(microtime(true) - $startTime, 2);

    if (is_file($childStdoutFile)) {
        $childStdout = (string) file_get_contents($childStdoutFile);
        $logBuffer .= $childStdout;
        fwrite(STDOUT, $childStdout);
    }
    if (is_file($childStderrFile)) {
        $errTxt = trim((string) file_get_contents($childStderrFile));
        if ($errTxt !== '') {
            $logBuffer .= "  [STDERR] " . $errTxt . PHP_EOL;
            fwrite(STDERR, $errTxt . PHP_EOL);
        }
    }

    rsb2Ok(
        !$timedOut && $exitCode === 0,
        "Headless Chrome CDP Slice 2 journey completed cleanly in {$elapsedSec}s (exit_code={$exitCode})"
    );

} finally {
    if (is_string($childStdoutFile) && is_file($childStdoutFile)) {
        @unlink($childStdoutFile);
    }
    if (is_string($childStderrFile) && is_file($childStderrFile)) {
        @unlink($childStderrFile);
    }

    foreach ($createdFiles as $fPath) {
        if (is_file($fPath)) {
            @unlink($fPath);
        }
    }
    foreach ($createdUsers as $uid) {
        $wpdb->delete("{$p}cnm_lecture_progress", ['student_id' => $uid]);
        $wpdb->delete("{$p}cnm_lesson_bookmarks", ['student_id' => $uid]);
        $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $uid]);
        $wpdb->delete("{$p}cnm_universal_tool_states", ['student_id' => $uid]);
        $wpdb->delete("{$p}cnm_outbox_events", ['student_id' => $uid]);
        $wpdb->delete("{$p}cnm_learning_ledger", ['student_id' => $uid]);
    }
    foreach ($createdCourses as $cid) {
        $courseRepo->deleteCourse((int) $cid);
    }
    foreach ($createdUsers as $uid) {
        wp_delete_user((int) $uid);
    }
}

// -----------------------------------------------------------------------------
// SECTION 2: Post-Run Protected Invariant Verification
// -----------------------------------------------------------------------------
logSlice2("\n--- Section 2: Post-Run Database Invariant Verification ---");
$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at, data FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

rsb2Ok(
    $s96ScoreAfter
    && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01
    && $s96ToolsAfter === 17
    && !empty($s95Row24After)
    && $s95Row24After['updated_at'] === $s95Row24Before['updated_at']
    && $s95Row24After['data'] === $s95Row24Before['data']
    && $rev336After === 2,
    'Post-run protected historical DB invariants verified 100% intact'
);

logSlice2("\n====================================================================");
logSlice2("  SLICE 2 BROWSER RUNNER SUMMARY: {$passed} passed, {$failed} failed");
logSlice2("====================================================================\n");

file_put_contents($artifactDir . '/raw_browser_test.log', $logBuffer);
file_put_contents($evidenceDir . '/raw_browser_test.log', $logBuffer);

exit(($failed > 0 || $exitCode !== 0) ? 1 : 0);
