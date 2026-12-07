<?php
declare(strict_types=1);

/**
 * CNM RECONNECT v1 — Slice 2 Backend Verification Suite
 *
 * Scope:
 * A. Video-led lesson workspace (16:9 stage, saved position clamping, ?t= clamping, retry session without duplicate writes).
 * B. Timestamped lesson outline (stable IDs, clamped timestamps, empty state) & captions availability.
 * C. Concept visual viewer & active SVG security validation (rejecting <script>, on*, javascript:, <foreignObject>, <!ENTITY>, external URLs/@import).
 * D. Formula resource viewer (expressions, symbol table, SI units, conditions/assumptions, axis/reference conditions).
 * E. Flowing Handbook reader (structured HTML rendering without double-escaping, section IDs, optional protected PDF validation).
 * F. Navigation return-context allowlist validation, role/entitlement/publication enforcement across all endpoints,
 *    zero student GET/read writes, and 7 honest resource availability states.
 */

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

$passed = 0;
$failed = 0;

function assertSlice2(bool $condition, string $label): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

echo "\n====================================================================\n";
echo "  CNM RECONNECT v1 — SLICE 2 BACKEND VERIFICATION SUITE\n";
echo "====================================================================\n";

// -----------------------------------------------------------------------------
// 1. Pre-Test Protected Database Invariants
// -----------------------------------------------------------------------------
echo "\n--- 1. Pre-Test Protected Database Invariants ---\n";
$preS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$preS96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$preS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$preRev336   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");

assertSlice2(!empty($preS96Score) && (float) $preS96Score['score_obtained'] === 175.00, 'Pre-check: Student 96 score row 167 is 175.00');
assertSlice2($preS96Tools === 17, 'Pre-check: Student 96 universal tool states count is 17');
assertSlice2(!empty($preS95Row24) && $preS95Row24['updated_at'] === '2026-10-24 01:36:31', 'Pre-check: Student 95 row 24 timestamp is 2026-10-24 01:36:31');
assertSlice2($preRev336 === 2, 'Pre-check: Founder review rows 336 and 337 exist in wp_cnm_review_history');

// -----------------------------------------------------------------------------
// 2. Setup Disposable Users, Course, Section & Lessons
// -----------------------------------------------------------------------------
echo "\n--- 2. Setup Disposable Users & Curriculum ---\n";
$container    = \CNM\Dashboard\App\Container::getInstance();
$courseRepo   = $container->make(\CNM\Dashboard\Database\CourseRepository::class);
$entRepo      = $container->make(\CNM\Dashboard\Database\EntitlementRepository::class);
$progressRepo = $container->make(\CNM\Dashboard\Database\LectureProgressRepository::class);
$studentCtrl  = $container->make(\CNM\Dashboard\App\Controllers\CourseStudentController::class);
$adminCtrl    = $container->make(\CNM\Dashboard\App\Controllers\CourseAdminController::class);

$uid = substr(md5(uniqid('s2_', true)), 0, 8);

// Clean up any leftover disposable s2_* fixtures from an interrupted run
$resBase = $courseRepo->getProtectedResourcesBaseDir();
foreach (array_merge(glob($resBase . '/s2_*') ?: [], glob($resBase . '/visuals/s2_*') ?: [], glob($resBase . '/captions/s2_*') ?: []) as $staleFile) {
    @unlink($staleFile);
}
$leftoverCourses = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}cnm_courses WHERE slug LIKE 'physics-rotational-dynamics-%' OR slug LIKE 'draft-physics-%'");
foreach ($leftoverCourses as $lcId) {
    $courseRepo->deleteCourse((int) $lcId);
}
$leftoverUsers = $wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 's2_%'");
foreach ($leftoverUsers as $luId) {
    $wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['parent_id' => (int) $luId]);
    $wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['student_id' => (int) $luId]);
    wp_delete_user((int) $luId);
}

$adminId = wp_create_user('s2_adm_' . $uid, 'Pass123!@#', 's2_adm_' . $uid . '@test.local');
(new WP_User($adminId))->set_role('administrator');

$studentId = wp_create_user('s2_stu_' . $uid, 'Pass123!@#', 's2_stu_' . $uid . '@test.local');
(new WP_User($studentId))->set_role('student');
update_user_meta($studentId, 'cnm_onboarding_completed', 1);
$entRepo->grantEntitlement($studentId, 'reconnect', ['source' => 'slice2_test', 'is_unlimited' => true]);

$unentId = wp_create_user('s2_unent_' . $uid, 'Pass123!@#', 's2_unent_' . $uid . '@test.local');
(new WP_User($unentId))->set_role('student');

$linkedParentId = wp_create_user('s2_par_' . $uid, 'Pass123!@#', 's2_par_' . $uid . '@test.local');
(new WP_User($linkedParentId))->set_role('parent');
$wpdb->insert("{$wpdb->prefix}cnm_parent_student_mappings", [
    'parent_id'  => $linkedParentId,
    'student_id' => $studentId,
    'created_at' => current_time('mysql'),
]);

$unlinkedParentId = wp_create_user('s2_upar_' . $uid, 'Pass123!@#', 's2_upar_' . $uid . '@test.local');
(new WP_User($unlinkedParentId))->set_role('parent');

assertSlice2($adminId > 0 && $studentId > 0 && $unentId > 0 && $linkedParentId > 0 && $unlinkedParentId > 0, 'Disposable test users created');

$courseId = $courseRepo->createCourse([
    'title'                    => 'Physics — Rotational Dynamics ' . $uid,
    'slug'                     => 'physics-rotational-dynamics-' . $uid,
    'description'              => 'Subject: Physics | Exam: JEE Advanced',
    'product_code'             => 'reconnect',
    'status'                   => 'published',
    'is_test_fixture'          => 1,
    'completion_threshold_pct' => 80,
    'created_by'               => $adminId,
]);

$draftCourseId = $courseRepo->createCourse([
    'title'                    => 'Draft Physics Course ' . $uid,
    'slug'                     => 'draft-physics-' . $uid,
    'product_code'             => 'reconnect',
    'status'                   => 'draft',
    'is_test_fixture'          => 1,
    'completion_threshold_pct' => 80,
    'created_by'               => $adminId,
]);

$sectionId = $courseRepo->createSection([
    'course_id'  => $courseId,
    'title'      => 'Rotational Motion',
    'sort_order' => 1,
]);

$draftCourseSectionId = $courseRepo->createSection([
    'course_id'  => $draftCourseId,
    'title'      => 'Draft Chapter',
    'sort_order' => 1,
]);

// Create a disposable 1120s MP4 fixture in protected_resources/videos for $lessonId
$resourcesDir = $courseRepo->getProtectedResourcesBaseDir();
$videosDir    = $resourcesDir . '/videos';
if (!is_dir($videosDir)) {
    wp_mkdir_p($videosDir);
}
$moi1120VideoFile = 's2_moi_1120_' . $uid . '.mp4';
$sampleMp4Path    = $courseRepo->resolveMediaFilePath('sample_lecture.mp4');
$sampleMp4Bytes   = file_get_contents($sampleMp4Path);
$mvhdPos          = strpos($sampleMp4Bytes, 'mvhd');
if ($mvhdPos !== false) {
    $mvhdVersion = ord($sampleMp4Bytes[$mvhdPos + 4]);
    if ($mvhdVersion === 0) {
        // Set timescale = 1000, duration = 1120000 (1120.00s)
        $sampleMp4Bytes = substr_replace($sampleMp4Bytes, pack('NN', 1000, 1120000), $mvhdPos + 16, 8);
    }
}
file_put_contents($videosDir . '/' . $moi1120VideoFile, $sampleMp4Bytes);

$lessonId = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $sectionId,
    'title'                    => 'Moment of Inertia',
    'slug'                     => 'moment-of-inertia-' . $uid,
    'content_notes'            => 'Understand how mass distribution relative to the rotation axis OO\' determines rotational inertia.',
    'duration_seconds'         => 1120,
    'media_reference'          => $moi1120VideoFile,
    'status'                   => 'published',
    'sort_order'               => 1,
    'completion_threshold_pct' => 80,
]);

$nextLessonId = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $sectionId,
    'title'                    => 'Parallel-Axis Theorem',
    'slug'                     => 'parallel-axis-theorem-' . $uid,
    'duration_seconds'         => 960,
    'media_reference'          => 'sample_lecture.mp4',
    'status'                   => 'published',
    'sort_order'               => 2,
    'completion_threshold_pct' => 80,
]);

$draftLessonId = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $sectionId,
    'title'                    => 'Rolling Motion (Draft)',
    'slug'                     => 'rolling-motion-draft-' . $uid,
    'duration_seconds'         => 800,
    'media_reference'          => 'sample_lecture.mp4',
    'status'                   => 'draft',
    'sort_order'               => 3,
]);

$lessonInDraftCourseId = $courseRepo->createLesson([
    'course_id'                => $draftCourseId,
    'section_id'               => $draftCourseSectionId,
    'title'                    => 'Published Lesson in Draft Course',
    'slug'                     => 'pub-lesson-draft-course-' . $uid,
    'duration_seconds'         => 600,
    'media_reference'          => 'sample_lecture.mp4',
    'status'                   => 'published',
    'sort_order'               => 1,
]);

assertSlice2($courseId > 0 && $lessonId > 0 && $nextLessonId > 0 && $draftLessonId > 0 && $lessonInDraftCourseId > 0, 'Disposable courses and lessons created');

// -----------------------------------------------------------------------------
// 3. Active SVG Security Validation & Concept Visual Viewer
// -----------------------------------------------------------------------------
echo "\n--- 3. Active SVG Security Validation & Concept Visual Viewer ---\n";

$unsafeSvgs = [
    'script_tag'          => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><script>alert(1)</script><circle cx="50" cy="50" r="40"/></svg>',
    'onload_attr'         => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)" viewBox="0 0 100 100"><circle cx="50" cy="50" r="40"/></svg>',
    'onerror_attr'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><image href="x" onerror="alert(1)"/></svg>',
    'javascript_href'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><a href="javascript:alert(1)"><text x="10" y="20">Click</text></a></svg>',
    'foreign_object'      => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><foreignObject width="100" height="100"><div>HTML</div></foreignObject></svg>',
    'xxe_entity'          => '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg">&xxe;</svg>',
    'bare_doctype'        => '<?xml version="1.0"?><!DOCTYPE svg SYSTEM "http://evil.example/svg.dtd"><svg xmlns="http://www.w3.org/2000/svg"><circle cx="10" cy="10" r="5"/></svg>',
    'malformed_xml'       => '<svg xmlns="http://www.w3.org/2000/svg"><circle cx="10" cy="10" r="5"></svg>',
    'non_svg_root'        => '<g xmlns="http://www.w3.org/2000/svg"><circle cx="10" cy="10" r="5"/></g>',
    'unapproved_ns'       => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xhtml="http://www.w3.org/1999/xhtml"><xhtml:div>bad</xhtml:div></svg>',
    'animate_element'     => '<svg xmlns="http://www.w3.org/2000/svg"><animate attributeName="href" to="javascript:alert(1)"/></svg>',
    'set_element'         => '<svg xmlns="http://www.w3.org/2000/svg"><set attributeName="onload" to="alert(1)"/></svg>',
    'external_image'      => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><image href="https://evil.example/tracker.png" width="100" height="100"/></svg>',
    'proto_relative'      => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><use xlink:href="//evil.example/shapes.svg#icon"/></svg>',
    'relative_href'       => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><use href="other.svg#shape"/></svg>',
    'root_relative_href'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><use xlink:href="/path/shapes.svg#icon"/></svg>',
    'attr_rel_url'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="50" height="50" fill="url(foo.svg#bar)"/></svg>',
    'style_rel_url'       => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><style>rect { fill: url("foo.svg#bar"); }</style><rect width="50" height="50"/></svg>',
    'encoded_js_href'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><use href="&#x6a;avascript:alert(1)"/></svg>',
    'percent_rel_href'    => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><use href="other%2esvg#id"/></svg>',
    'percent_frag_href'   => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><use href="%23id"/></svg>',
    'css_import'          => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><style>@import url("https://evil.example/style.css");</style><rect width="100" height="100"/></svg>',
    'css_ext_url'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" style="fill:url(http://evil.example/pat)"/></svg>',
];

foreach ($unsafeSvgs as $label => $badSvg) {
    assertSlice2($courseRepo->sanitizeAndValidateSvg($badSvg) === null, "sanitizeAndValidateSvg rejects unsafe SVG ({$label})");
}

$validLocalRefSvg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 120 120"><defs><linearGradient id="grad_local"><stop offset="0%" stop-color="#38BDF8"/></linearGradient><circle id="dot_local" r="8"/></defs><rect width="100" height="100" fill="url(#grad_local)"/><use href="#dot_local" x="20" y="20"/><use xlink:href="#dot_local" x="60" y="60"/></svg>';
$cleanedLocalRefSvg = $courseRepo->sanitizeAndValidateSvg($validLocalRefSvg);
assertSlice2($cleanedLocalRefSvg !== null && strpos($cleanedLocalRefSvg, 'url(#grad_local)') !== false, 'sanitizeAndValidateSvg accepts valid local #id fragment references in href, xlink:href, and url(#id)');

$validMoiSvg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 320" width="640" height="320">
  <rect width="640" height="320" rx="12" fill="#0B1426"/>
  <text x="320" y="34" fill="#F4F7FC" font-family="Inter, sans-serif" font-size="16" font-weight="700" text-anchor="middle">Moment of Inertia (I = ∑ mᵢ rᵢ²) Relative to Rotation Axis OO'</text>
  <!-- Rotation Axis OO' at x = 180 -->
  <line x1="180" y1="56" x2="180" y2="276" stroke="#F2B84B" stroke-width="2.5" stroke-dasharray="6,4"/>
  <text x="180" y="50" fill="#F2B84B" font-family="Inter, sans-serif" font-size="13" font-weight="700" text-anchor="middle">O (Rotation Axis)</text>
  <text x="180" y="294" fill="#F2B84B" font-family="Inter, sans-serif" font-size="13" font-weight="700" text-anchor="middle">O'</text>
  <!-- Case 1: Near axis (r1 = 0.20 m from axis OO' at x=180 to particle center at x=260) -->
  <text x="40" y="112" fill="#BBC7D8" font-family="Inter, sans-serif" font-size="13" font-weight="600">Near axis (small r₁):</text>
  <line x1="180" y1="115" x2="260" y2="115" stroke="#38BDF8" stroke-width="2"/>
  <line x1="180" y1="108" x2="180" y2="122" stroke="#38BDF8" stroke-width="2"/>
  <line x1="260" y1="108" x2="260" y2="122" stroke="#38BDF8" stroke-width="2"/>
  <text x="220" y="105" fill="#38BDF8" font-family="Inter, sans-serif" font-size="12" font-weight="700" text-anchor="middle">r₁ = 0.20 m</text>
  <circle cx="260" cy="115" r="14" fill="#38BDF8"/>
  <text x="260" y="119" fill="#070E1B" font-family="Inter, sans-serif" font-size="11" font-weight="800" text-anchor="middle">m</text>
  <text x="430" y="119" fill="#94A3B8" font-family="Inter, sans-serif" font-size="12">I₁ = m r₁² (Lower rotational inertia)</text>
  <!-- Case 2: Far from axis (r2 = 0.60 m from axis OO' at x=180 to particle center at x=420) -->
  <text x="40" y="212" fill="#BBC7D8" font-family="Inter, sans-serif" font-size="13" font-weight="600">Far from axis (large r₂):</text>
  <line x1="180" y1="215" x2="420" y2="215" stroke="#F2B84B" stroke-width="2"/>
  <line x1="180" y1="208" x2="180" y2="222" stroke="#F2B84B" stroke-width="2"/>
  <line x1="420" y1="208" x2="420" y2="222" stroke="#F2B84B" stroke-width="2"/>
  <text x="300" y="205" fill="#F2B84B" font-family="Inter, sans-serif" font-size="12" font-weight="700" text-anchor="middle">r₂ = 0.60 m</text>
  <circle cx="420" cy="215" r="14" fill="#F2B84B"/>
  <text x="420" y="219" fill="#070E1B" font-family="Inter, sans-serif" font-size="11" font-weight="800" text-anchor="middle">m</text>
  <text x="450" y="219" fill="#F4F7FC" font-family="Inter, sans-serif" font-size="12" font-weight="600">I₂ = m r₂² = 9 I₁</text>
</svg>
SVG;

$cleanedSvg = $courseRepo->sanitizeAndValidateSvg($validMoiSvg);
assertSlice2($cleanedSvg !== null && strpos($cleanedSvg, "Rotation Axis OO'") !== false, 'sanitizeAndValidateSvg accepts valid Moment of Inertia diagram SVG');

// Save valid visual on disk in protected visuals directory
$resourcesDir = $courseRepo->getProtectedResourcesBaseDir();
$visualsDir   = $resourcesDir . '/visuals';
$captionsDir  = $resourcesDir . '/captions';
if (!is_dir($visualsDir)) {
    wp_mkdir_p($visualsDir);
}
if (!is_dir($captionsDir)) {
    wp_mkdir_p($captionsDir);
}
$visualFile1 = 's2_moi_axis_' . $uid . '.svg';
$visualFile2 = 's2_parallel_axis_' . $uid . '.svg';
file_put_contents($visualsDir . '/' . $visualFile1, $cleanedSvg);
file_put_contents($visualsDir . '/' . $visualFile2, $cleanedSvg);

$courseRepo->addLessonVisual($lessonId, [
    'id'       => 'vis_moi_1',
    'title'    => 'Mass Distribution & Perpendicular Distance r from Axis OO\'',
    'alt_text' => 'Diagram comparing equal masses m at r1 = 0.20 m and r2 = 0.60 m measured perpendicularly from rotation axis OO\'.',
    'caption'  => 'Perpendicular distance brackets r₁ and r₂ run directly from rotation axis OO\' (x = 180) to each particle center m.',
    'filename' => $visualFile1,
    'mime'     => 'image/svg+xml',
]);
$courseRepo->addLessonVisual($lessonId, [
    'id'       => 'vis_moi_2',
    'title'    => 'Parallel-Axis Offset d Between COM Axis and Displaced Axis',
    'alt_text' => 'Diagram showing center-of-mass axis I_cm and parallel axis displaced by perpendicular distance d.',
    'caption'  => 'I = I_cm + M d² where d is the perpendicular separation between parallel axes.',
    'filename' => $visualFile2,
    'mime'     => 'image/svg+xml',
]);

$validatedVisuals = $courseRepo->getValidatedLessonVisuals($lessonId);
assertSlice2(count($validatedVisuals) === 2, 'getValidatedLessonVisuals returns 2 valid visuals');

// Verify tampered SVG on disk is caught as unavailable
$tamperedFile = 's2_tampered_' . $uid . '.svg';
file_put_contents($visualsDir . '/' . $tamperedFile, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
assertSlice2($courseRepo->isProtectedVisualFileValid($tamperedFile) === false, 'isProtectedVisualFileValid rejects SVG tampered on disk with <script>');
@unlink($visualsDir . '/' . $tamperedFile);

// -----------------------------------------------------------------------------
// 4. Timestamped Outline, Formula Reference, Handbook & Protected PDF Setup
// -----------------------------------------------------------------------------
echo "\n--- 4. Timestamped Outline, Formula Reference, Handbook & Protected PDF ---\n";

$savedOutline = $courseRepo->saveLessonOutline($lessonId, [
    ['id' => 'out_axis',  'timestamp_seconds' => 0,    'title' => 'Defining the rotation axis OO\' and perpendicular distance r'],
    ['id' => 'out_disc',  'timestamp_seconds' => 504,  'title' => 'Discrete particle system: I = ∑ mᵢ rᵢ²'],
    ['id' => 'out_cont',  'timestamp_seconds' => 880,  'title' => 'Continuous rigid bodies: I = ∫ r² dm'],
    ['id' => 'out_clamp', 'timestamp_seconds' => 9999, 'title' => 'Clamped summary marker at end of lecture'],
]);

assertSlice2(count($savedOutline) === 4, 'Lesson outline saved with 4 items');
assertSlice2($savedOutline[0]['id'] === 'out_axis', 'Lesson outline preserves stable item ID out_axis');
assertSlice2((int) $savedOutline[3]['timestamp_seconds'] === 1120, 'Lesson outline clamps timestamp 9999s to lesson duration 1120s');

$courseRepo->saveLessonFormulaChart($lessonId, [
    'title'     => 'Rotational Inertia & Parallel-Axis Reference Sheet',
    'summary'   => 'Core expressions for discrete and continuous rigid-body rotational inertia.',
    'axis_note' => 'All distances rᵢ and d are measured strictly perpendicular to the specified rotation axis OO\'.',
    'formulas'  => [
        [
            'name'       => 'Discrete System Moment of Inertia',
            'expression' => 'I = ∑ mᵢ rᵢ²',
            'units'      => 'kg·m²',
            'conditions' => 'Rigid assembly of N point masses rotating about a fixed axis OO\'.',
            'symbols'    => [
                ['symbol' => 'I',  'meaning' => 'Moment of inertia about axis OO\'',     'unit' => 'kg·m²'],
                ['symbol' => 'mᵢ', 'meaning' => 'Mass of the i-th particle',             'unit' => 'kg'],
                ['symbol' => 'rᵢ', 'meaning' => 'Perpendicular distance from axis OO\'', 'unit' => 'm'],
            ],
        ],
        [
            'name'       => 'Parallel-Axis Theorem',
            'expression' => 'I = I_cm + M d²',
            'units'      => 'kg·m²',
            'conditions' => 'Rigid body of total mass M; both axes must be strictly parallel and separated by perpendicular distance d.',
            'symbols'    => [
                ['symbol' => 'I_cm', 'meaning' => 'Moment of inertia about parallel COM axis', 'unit' => 'kg·m²'],
                ['symbol' => 'M',    'meaning' => 'Total mass of the rigid body',              'unit' => 'kg'],
                ['symbol' => 'd',    'meaning' => 'Perpendicular distance between axes',       'unit' => 'm'],
            ],
        ],
    ],
]);

$courseRepo->saveLessonHandbook($lessonId, [
    'title'    => 'Concept Handbook: Moment of Inertia & Mass Distribution',
    'subtitle' => 'Physics · Rotational Motion',
    'sections' => [
        [
            'id'           => 'sec-physical-meaning',
            'title'        => '1. Physical Meaning of Rotational Inertia',
            'content'      => '<h4>Why Mass Distribution Matters</h4><p>In linear motion, mass <code>M</code> alone measures inertia. In rotational motion about an axis <strong>OO\'</strong>, each mass element contributes in proportion to the <em>square</em> of its perpendicular distance <code>r</code> from that axis.</p><ul><li>Masses close to the axis require small torque to angularly accelerate.</li><li>Doubling the perpendicular distance <code>r</code> quadruples the rotational inertia contribution.</li></ul><div class="equation">I = ∑ mᵢ rᵢ²   (SI unit: kg·m²)</div>',
            'key_takeaway' => 'Moment of inertia depends on both total mass and how that mass is distributed relative to the chosen rotation axis.',
        ],
        [
            'id'           => 'sec-standard-bodies',
            'title'        => '2. Standard Rigid Body Moments of Inertia',
            'content'      => '<h4>Symmetry Axes Through Center of Mass</h4><p>For continuous bodies, replace the sum with the volume/mass integral <code>I = ∫ r² dm</code>.</p><table><thead><tr><th>Rigid Body</th><th>Axis Orientation</th><th>Moment of Inertia</th></tr></thead><tbody><tr><td>Thin Ring (radius R)</td><td>Perpendicular through center</td><td>M R²</td></tr><tr><td>Uniform Disc / Cylinder (radius R)</td><td>Perpendicular symmetry axis</td><td>½ M R²</td></tr><tr><td>Uniform Thin Rod (length L)</td><td>Perpendicular through COM</td><td>(1/12) M L²</td></tr></tbody></table><script>alert("strip-me")</script>',
            'key_takeaway' => 'A thin ring has twice the moment of inertia of a uniform disc of the same mass and radius because all its mass is at r = R.',
        ],
    ],
]);

// Create a valid protected PDF file for the lesson
$pdfFilename = 's2_handbook_' . $uid . '.pdf';
file_put_contents($resourcesDir . '/' . $pdfFilename, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
$courseRepo->attachLessonResource($lessonId, [
    'filename' => $pdfFilename,
    'title'    => 'Rotational Inertia Printable Handbook (PDF)',
    'filesize' => filesize($resourcesDir . '/' . $pdfFilename),
]);

// Create a valid VTT captions file for the lesson
$vttFilename = 's2_captions_' . $uid . '.vtt';
$vttContent = "WEBVTT\n\n00:00:00.000 --> 00:00:10.000\nWelcome to Moment of Inertia. Notice the rotation axis OO' and perpendicular distance r.\n\n00:08:24.000 --> 00:08:35.000\nFor a discrete system of particles, I equals the sum of m_i times r_i squared.\n";
file_put_contents($captionsDir . '/' . $vttFilename, $vttContent);
$courseRepo->attachLessonCaptions($lessonId, [
    'filename' => $vttFilename,
    'label'    => 'English',
    'srclang'  => 'en',
]);

// -----------------------------------------------------------------------------
// 5. Verify Structured Handbook HTML Rendering (No Double Escaping & No XSS)
// -----------------------------------------------------------------------------
echo "\n--- 5. Structured Handbook HTML Rendering & PDF Status ---\n";
$studentLesson = $courseRepo->getLessonForStudent($lessonId, $studentId);
assertSlice2($studentLesson !== null, 'getLessonForStudent returns populated lesson for entitled student');
assertSlice2($studentLesson['visuals_status'] === 'ok', 'visuals_status is ok');
assertSlice2($studentLesson['formula_chart_status'] === 'ok', 'formula_chart_status is ok');
assertSlice2($studentLesson['handbook_status'] === 'ok', 'handbook_status is ok');
assertSlice2($studentLesson['pdf_status'] === 'ok', 'pdf_status is ok when valid %PDF- file exists on disk');
assertSlice2($studentLesson['captions_status'] === 'ok', 'captions_status is ok when valid .vtt file exists on disk');

$sec1Html = $studentLesson['handbook']['sections'][0]['rendered_html'] ?? '';
$sec2Html = $studentLesson['handbook']['sections'][1]['rendered_html'] ?? '';
assertSlice2(strpos($sec1Html, '<h4>Why Mass Distribution Matters</h4>') !== false, 'Handbook section HTML preserves <h4> tags without double-escaping');
assertSlice2(strpos($sec1Html, '&lt;h4&gt;') === false, 'Handbook section HTML does not double-escape tags into literal &lt;h4&gt;');
assertSlice2(strpos($sec2Html, '<table>') !== false && strpos($sec2Html, '<th>Rigid Body</th>') !== false, 'Handbook section HTML preserves structured <table> markup');
assertSlice2(stripos($sec2Html, '<script') === false, 'Handbook section HTML strips unsafe <script> tags');

// Check PDF unavailable detection when file is missing
$courseRepo->attachLessonResource($nextLessonId, [
    'filename' => 'non_existent_missing_' . $uid . '.pdf',
    'title'    => 'Missing PDF Resource',
]);
$nextLessonView = $courseRepo->getLessonForStudent($nextLessonId, $studentId);
assertSlice2($nextLessonView['pdf_status'] === 'unavailable', 'pdf_status is unavailable when referenced PDF is missing on disk');
assertSlice2(empty($nextLessonView['has_resource']), 'has_resource is false when referenced PDF is missing on disk');
$courseRepo->deleteLessonResource($nextLessonId);

// -----------------------------------------------------------------------------
// 6. Zero Student GET/Read Writes Verification
// -----------------------------------------------------------------------------
echo "\n--- 6. Zero Student GET/Read Writes Verification ---\n";
wp_set_current_user($studentId);

$countBeforeProgress = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d", $studentId));
$countBeforeAttempts = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id = %d", $studentId));
$countBeforeLedger   = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d", $studentId));
$countBeforeOutbox   = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d", $studentId));
$countBeforeTools    = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d", $studentId));

// Perform student GET/read requests
$reqView = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}");
$reqView->set_url_params(['id' => $lessonId]);
$resView = $studentCtrl->lessonView($reqView);
assertSlice2($resView->get_status() === 200, 'Student GET lessonView returns 200 OK');

$reqSupp = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/supplements");
$reqSupp->set_url_params(['id' => $lessonId]);
$reqSupp->set_param('resource', 'handbook');
$reqSupp->set_param('expect_published', '1');
$resSupp = $studentCtrl->getLessonSupplements($reqSupp);
assertSlice2($resSupp->get_status() === 200, 'Student GET getLessonSupplements returns 200 OK');

$reqRes = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/resource");
$reqRes->set_url_params(['id' => $lessonId]);
$resRes = $studentCtrl->getLessonResource($reqRes);
assertSlice2($resRes->get_status() === 200, 'Student GET getLessonResource returns 200 OK');

ob_start();
$studentCtrl->showLessonWeb(['id' => $lessonId]);
$webHtml = ob_get_clean();
assertSlice2(!empty($webHtml), 'Student GET showLessonWeb renders HTML');

$countAfterProgress = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d", $studentId));
$countAfterAttempts = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id = %d", $studentId));
$countAfterLedger   = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d", $studentId));
$countAfterOutbox   = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d", $studentId));
$countAfterTools    = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d", $studentId));

assertSlice2($countAfterProgress === $countBeforeProgress, 'Zero writes to wp_cnm_lecture_progress on student GET requests');
assertSlice2($countAfterAttempts === $countBeforeAttempts, 'Zero writes to wp_cnm_checkpoint_attempts on student GET requests');
assertSlice2($countAfterLedger === $countBeforeLedger, 'Zero writes to wp_cnm_learning_ledger on student GET requests');
assertSlice2($countAfterOutbox === $countBeforeOutbox, 'Zero writes to wp_cnm_outbox_events on student GET requests');
assertSlice2($countAfterTools === $countBeforeTools, 'Zero writes to wp_cnm_universal_tool_states on student GET requests');

// -----------------------------------------------------------------------------
// 7. Role, Entitlement & Publication Enforcement Across Endpoints
// -----------------------------------------------------------------------------
echo "\n--- 7. Role, Entitlement & Publication Enforcement Across Endpoints ---\n";

// 7.1 Anonymous user -> 401
wp_set_current_user(0);
$anonLessonRes = $studentCtrl->lessonView($reqView);
$anonSuppRes   = $studentCtrl->getLessonSupplements($reqSupp);
$anonResMeta   = $studentCtrl->getLessonResource($reqRes);
$anonSessionReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/session");
$anonSessionReq->set_url_params(['id' => $lessonId]);
$anonSessionRes = $studentCtrl->requestPlaybackSession($anonSessionReq);

assertSlice2($anonLessonRes->get_status() === 401, 'Anonymous lessonView rejected with 401');
assertSlice2($anonSuppRes->get_status() === 401, 'Anonymous getLessonSupplements rejected with 401');
assertSlice2($anonResMeta->get_status() === 401, 'Anonymous getLessonResource rejected with 401');
assertSlice2($anonSessionRes->get_status() === 401, 'Anonymous requestPlaybackSession rejected with 401');

// 7.2 Unentitled student -> 403
wp_set_current_user($unentId);
$unentLessonRes  = $studentCtrl->lessonView($reqView);
$unentSuppRes    = $studentCtrl->getLessonSupplements($reqSupp);
$unentResMeta    = $studentCtrl->getLessonResource($reqRes);
$unentSessionRes = $studentCtrl->requestPlaybackSession($anonSessionReq);

assertSlice2($unentLessonRes->get_status() === 403, 'Unentitled student lessonView rejected with 403');
assertSlice2($unentSuppRes->get_status() === 403 && $unentSuppRes->get_data()['error'] === 'access_removed', 'Unentitled student getLessonSupplements rejected with 403 access_removed');
assertSlice2($unentResMeta->get_status() === 403, 'Unentitled student getLessonResource rejected with 403');
assertSlice2($unentSessionRes->get_status() === 403, 'Unentitled student requestPlaybackSession rejected with 403');

// 7.3 Entitled student on draft lesson -> 404 (even if ?preview=1 is passed!)
wp_set_current_user($studentId);
$_GET['preview'] = '1';
$draftViewReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}");
$draftViewReq->set_url_params(['id' => $draftLessonId]);
$draftViewReq->set_param('preview', '1');
$draftViewRes = $studentCtrl->lessonView($draftViewReq);

$draftSuppReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/supplements");
$draftSuppReq->set_url_params(['id' => $draftLessonId]);
$draftSuppReq->set_param('preview', '1');
$draftSuppRes = $studentCtrl->getLessonSupplements($draftSuppReq);

$draftSessReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$draftLessonId}/session");
$draftSessReq->set_url_params(['id' => $draftLessonId]);
$draftSessReq->set_param('preview', '1');
$draftSessRes = $studentCtrl->requestPlaybackSession($draftSessReq);

assertSlice2($draftViewRes->get_status() === 403, 'Entitled student blocked from viewing draft lesson even with ?preview=1 (403)');
assertSlice2($draftSuppRes->get_status() === 404 && $draftSuppRes->get_data()['error'] === 'unpublished', 'Entitled student blocked from draft lesson supplements with 404 unpublished');
assertSlice2($draftSessRes->get_status() === 403 && $draftSessRes->get_data()['state'] === 'unpublished', 'Entitled student blocked from draft lesson playback session');

// 7.4 Entitled student on published lesson inside a draft course -> 404
$inDraftCourseReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonInDraftCourseId}/supplements");
$inDraftCourseReq->set_url_params(['id' => $lessonInDraftCourseId]);
$inDraftCourseRes = $studentCtrl->getLessonSupplements($inDraftCourseReq);
assertSlice2($inDraftCourseRes->get_status() === 404, 'Entitled student blocked from lesson inside draft course (404)');

// 7.5 Authorised Admin with ?preview=1 on draft lesson -> 200 OK
wp_set_current_user($adminId);
$_GET['preview'] = '1';
$admDraftViewRes = $studentCtrl->lessonView($draftViewReq);
$admDraftSuppRes = $studentCtrl->getLessonSupplements($draftSuppReq);
assertSlice2($admDraftViewRes->get_status() === 200, 'Authorised admin with ?preview=1 can preview draft lesson (200 OK)');
assertSlice2($admDraftSuppRes->get_status() === 200 && !empty($admDraftSuppRes->get_data()['is_preview']), 'Authorised admin with ?preview=1 can preview draft lesson supplements (200 OK)');
unset($_GET['preview']);

// 7.6 Parent access: unlinked parent -> 403, linked parent -> 200
wp_set_current_user($unlinkedParentId);
$uparReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/supplements");
$uparReq->set_url_params(['id' => $lessonId]);
$uparReq->set_param('student_id', $studentId);
$uparRes = $studentCtrl->getLessonSupplements($uparReq);
assertSlice2($uparRes->get_status() === 403, 'Unlinked parent rejected from viewing student lesson supplements (403)');

wp_set_current_user($linkedParentId);
$lparRes = $studentCtrl->getLessonSupplements($uparReq);
assertSlice2($lparRes->get_status() === 200, 'Linked parent permitted to read child lesson supplements (200 OK)');

// -----------------------------------------------------------------------------
// 8. Saved Position Clamping, ?t= Validation, and Retry Session Safety
// -----------------------------------------------------------------------------
echo "\n--- 8. Saved Position Clamping, ?t= Validation & Retry Session Safety ---\n";
wp_set_current_user($studentId);

// Record a valid heartbeat at 504s (08:24)
$hbReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/progress");
$hbReq->set_url_params(['id' => $lessonId]);
$hbReq->set_body_params([
    'position_seconds' => 504,
    'duration_seconds' => 1120,
]);
$hbRes = $studentCtrl->saveProgress($hbReq);
assertSlice2($hbRes->get_status() === 200, 'Student heartbeat at 504s recorded (200 OK)');

$lessonWithPos = $courseRepo->getLessonForStudent($lessonId, $studentId);
assertSlice2((int) $lessonWithPos['last_position_seconds'] === 504, 'Saved position is 504s (08:24)');
assertSlice2((int) $lessonWithPos['resume_position_seconds'] === 504, 'Resume position is 504s');

// Simulate an out-of-range stored position in DB (e.g., 5000s > duration 1120s) and verify clamping
$wpdb->update(
    "{$wpdb->prefix}cnm_lecture_progress",
    ['last_position_seconds' => 5000, 'furthest_position_seconds' => 5000],
    ['student_id' => $studentId, 'lesson_id' => $lessonId]
);
$clampedLesson = $courseRepo->getLessonForStudent($lessonId, $studentId);
assertSlice2((int) $clampedLesson['last_position_seconds'] === 1120, 'Out-of-range stored position (5000s) is clamped to lesson duration (1120s)');
assertSlice2((int) $clampedLesson['furthest_position_seconds'] === 1120, 'Out-of-range furthest position is clamped to lesson duration (1120s)');

// Restore 504s
$wpdb->update(
    "{$wpdb->prefix}cnm_lecture_progress",
    ['last_position_seconds' => 504, 'furthest_position_seconds' => 504],
    ['student_id' => $studentId, 'lesson_id' => $lessonId]
);

// Verify ?t= query parameter clamping in showLessonWeb
$_GET['t'] = '99999';
ob_start();
$studentCtrl->showLessonWeb(['id' => $lessonId]);
$htmlClampedHigh = ob_get_clean();
assertSlice2(strpos($htmlClampedHigh, 'data-saved-position="1120"') !== false, '?t=99999 is clamped to duration 1120s in rendered player');

$_GET['t'] = '-45';
ob_start();
$studentCtrl->showLessonWeb(['id' => $lessonId]);
$htmlClampedLow = ob_get_clean();
assertSlice2(strpos($htmlClampedLow, 'data-saved-position="0"') !== false, '?t=-45 is clamped to 0s in rendered player');
unset($_GET['t']);

// Verify Retry Video session endpoint does not alter progress or write duplicate rows
$progBeforeRetry = $progressRepo->getProgress($studentId, $lessonId);
$sessRetryReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/session");
$sessRetryReq->set_url_params(['id' => $lessonId]);
$sessRetryRes = $studentCtrl->requestPlaybackSession($sessRetryReq);
$progAfterRetry = $progressRepo->getProgress($studentId, $lessonId);
assertSlice2($sessRetryRes->get_status() === 200 && !empty($sessRetryRes->get_data()['stream_url']), 'requestPlaybackSession returns fresh stream_url (200 OK)');
assertSlice2((int) $progAfterRetry->last_position_seconds === (int) $progBeforeRetry->last_position_seconds, 'requestPlaybackSession preserves saved position without duplicate progress writes');

// Verify server-side MP4 duration probe and verified media duration discrepancy handling
$probedMp4Dur = $courseRepo->probeLocalMediaDurationSeconds('sample_lecture.mp4');
assertSlice2($probedMp4Dur !== null && abs($probedMp4Dur - 87.52) < 0.1, 'probeLocalMediaDurationSeconds reads 87.52s from sample_lecture.mp4 mvhd atom');

$mismatchLessonId = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $sectionId,
    'title'                    => 'Mismatched Duration Verification Lesson',
    'slug'                     => 'mismatch-dur-' . $uid,
    'duration_seconds'         => 1120,
    'media_reference'          => 'sample_lecture.mp4',
    'status'                   => 'published',
    'sort_order'               => 3,
    'completion_threshold_pct' => 80,
]);

// 8.1 Fractional rounding rule (87.52s -> 88s via PHP_ROUND_HALF_UP) and resolveAuthoritativeLessonDuration
$mismatchLessonRow = $courseRepo->getLessonById($mismatchLessonId);
$authDurInfo       = $courseRepo->resolveAuthoritativeLessonDuration($mismatchLessonRow);
assertSlice2((int) $authDurInfo['effective_duration'] === 88, 'resolveAuthoritativeLessonDuration rounds 87.52s half-up to 88s');
assertSlice2(!empty($authDurInfo['discrepancy']['detected']) && (int) $authDurInfo['discrepancy']['configured_duration_seconds'] === 1120 && (int) $authDurInfo['discrepancy']['verified_media_duration_seconds'] === 88, 'resolveAuthoritativeLessonDuration detects discrepancy between configured 1120s and verified 88s');

// 8.2 Client flag use_verified_media_duration (true, false, omitted) cannot select server duration policy
// Seed a 22s watched interval [0, 22] on $mismatchLessonId so coverage is 22/88 = 25%
$wpdb->insert("{$wpdb->prefix}cnm_lecture_progress", [
    'student_id'                => $studentId,
    'course_id'                 => $courseId,
    'lesson_id'                 => $mismatchLessonId,
    'last_position_seconds'     => 22,
    'furthest_position_seconds' => 22,
    'duration_seconds'          => 88,
    'watched_intervals'         => json_encode([[0, 22]]),
    'watched_seconds'           => 22,
    'progress_percent'          => 25.0,
    'is_completed'              => 0,
    'play_count'                => 1,
    'last_played_at'            => current_time('mysql'),
    'created_at'                => current_time('mysql'),
    'updated_at'                => current_time('mysql'),
]);

$hbFlagTrue = $progressRepo->recordHeartbeat($studentId, $mismatchLessonId, 500, 1120, [
    'reported_media_duration'     => 1120,
    'use_verified_media_duration' => true,
    'event'                       => 'pause',
]);
$hbFlagFalse = $progressRepo->recordHeartbeat($studentId, $mismatchLessonId, 500, 1120, [
    'reported_media_duration'     => 1120,
    'use_verified_media_duration' => false,
    'event'                       => 'pause',
]);
$hbFlagOmitted = $progressRepo->recordHeartbeat($studentId, $mismatchLessonId, 500, 1120, [
    'reported_media_duration' => 1120,
    'event'                   => 'pause',
]);

assertSlice2((int) $hbFlagTrue['duration_seconds'] === 88 && (int) $hbFlagFalse['duration_seconds'] === 88 && (int) $hbFlagOmitted['duration_seconds'] === 88, 'recordHeartbeat resolves authoritative duration 88s identically when use_verified_media_duration is true, false, or omitted');
assertSlice2((int) $hbFlagTrue['last_position_seconds'] === 88 && (int) $hbFlagFalse['last_position_seconds'] === 88 && (int) $hbFlagOmitted['last_position_seconds'] === 88, 'recordHeartbeat clamps position 500s to 88s regardless of client use_verified_media_duration flag');
assertSlice2((int) $hbFlagTrue['coverage_percent'] === 25 && (int) $hbFlagFalse['coverage_percent'] === 25 && (int) $hbFlagOmitted['coverage_percent'] === 25, 'recordHeartbeat computes identical coverage_percent (22/88 = 25%) when use_verified_media_duration is true, false, or omitted');
assertSlice2(!empty($hbFlagFalse['server_eval']['duration_discrepancy']['detected']) && !empty($hbFlagOmitted['server_eval']['duration_discrepancy']['detected']), 'duration_discrepancy is recorded even when client omits or passes false for use_verified_media_duration');

// 8.3 Agreement across getLessonForStudent and showLessonWeb
$mismatchStudentView = $courseRepo->getLessonForStudent($mismatchLessonId, $studentId);
assertSlice2((int) $mismatchStudentView['duration_seconds'] === 88 && (int) $mismatchStudentView['authoritative_duration_seconds'] === 88 && (int) $mismatchStudentView['configured_duration_seconds'] === 1120, 'getLessonForStudent returns authoritative duration 88s and configured duration 1120s');
assertSlice2((int) $mismatchStudentView['progress']['duration_seconds'] === 88 && (int) $mismatchStudentView['progress']['coverage_percent'] === 25, 'getLessonForStudent progress payload agrees on duration 88s and 25% coverage');

ob_start();
$studentCtrl->showLessonWeb(['id' => $mismatchLessonId]);
$mismatchHtml = ob_get_clean();
assertSlice2(strpos($mismatchHtml, 'data-duration="88"') !== false && strpos($mismatchHtml, 'data-configured-duration="1120"') !== false && strpos($mismatchHtml, 'data-duration-mismatch="1"') !== false, 'showLessonWeb renders data-duration="88", data-configured-duration="1120", and data-duration-mismatch="1"');

// 8.4 Completion and idempotent completion replay return identical authoritative duration & coverage
// Credit full 88s coverage on $mismatchLessonId so completion succeeds
$wpdb->update(
    "{$wpdb->prefix}cnm_lecture_progress",
    [
        'watched_intervals'     => json_encode([[0, 88]]),
        'watched_seconds'       => 88,
        'progress_percent'      => 100,
        'last_position_seconds' => 88,
    ],
    ['student_id' => $studentId, 'lesson_id' => $mismatchLessonId]
);

$outboxBeforeComplete = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d", $studentId));
$ledgerBeforeComplete = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d", $studentId));

$compActionId = 'comp_s2_mismatch_' . $uid;
$compInitial = $progressRepo->recordCompletion($studentId, $mismatchLessonId, $compActionId, 88, 1120, ['use_verified_media_duration' => false]);
$outboxAfterInitial = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d", $studentId));
$ledgerAfterInitial = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d", $studentId));

$compReplayTrue    = $progressRepo->recordCompletion($studentId, $mismatchLessonId, $compActionId, 88, 1120, ['use_verified_media_duration' => true]);
$compReplayFalse   = $progressRepo->recordCompletion($studentId, $mismatchLessonId, $compActionId, 88, 1120, ['use_verified_media_duration' => false]);
$compReplayOmitted = $progressRepo->recordCompletion($studentId, $mismatchLessonId, $compActionId, 88, 1120, []);

$outboxAfterReplays = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d", $studentId));
$ledgerAfterReplays = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_learning_ledger WHERE student_id = %d", $studentId));

assertSlice2(!empty($compInitial['is_completed']) && empty($compInitial['idempotent']) && (int) $compInitial['duration_seconds'] === 88 && (int) $compInitial['coverage_percent'] === 100, 'Initial recordCompletion uses authoritative duration 88s and 100% coverage');
assertSlice2(!empty($compReplayTrue['idempotent']) && (int) $compReplayTrue['duration_seconds'] === 88 && (int) $compReplayTrue['coverage_percent'] === 100, 'Completion replay (flag=true) returns idempotent=true with duration 88s and 100% coverage');
assertSlice2(!empty($compReplayFalse['idempotent']) && (int) $compReplayFalse['duration_seconds'] === 88 && (int) $compReplayFalse['coverage_percent'] === 100, 'Completion replay (flag=false) returns idempotent=true with duration 88s and 100% coverage');
assertSlice2(!empty($compReplayOmitted['idempotent']) && (int) $compReplayOmitted['duration_seconds'] === 88 && (int) $compReplayOmitted['coverage_percent'] === 100, 'Completion replay (flag omitted) returns idempotent=true with duration 88s and 100% coverage');
assertSlice2($outboxAfterInitial === $outboxBeforeComplete + 1 && $outboxAfterReplays === $outboxAfterInitial, 'Idempotent completion replays do not emit duplicate outbox events');
assertSlice2($ledgerAfterInitial === $ledgerBeforeComplete + 1 && $ledgerAfterReplays === $ledgerAfterInitial, 'Idempotent completion replays do not emit duplicate learning ledger events');

// 8.5 Unavailable authoritative duration fails closed for coverage and completion
$unverifiedLessonId = $courseRepo->createLesson([
    'course_id'                => $courseId,
    'section_id'               => $sectionId,
    'title'                    => 'Missing Media Duration Lesson',
    'slug'                     => 'missing-media-dur-' . $uid,
    'duration_seconds'         => 600,
    'media_reference'          => 'nonexistent_video_' . $uid . '.mp4',
    'status'                   => 'published',
    'sort_order'               => 4,
    'completion_threshold_pct' => 80,
]);
$unverifiedHb = $progressRepo->recordHeartbeat($studentId, $unverifiedLessonId, 120, 600, [
    'event'         => 'heartbeat',
    'session_id'    => 'sess_unverified_1234',
    'seq'           => 1,
    'playback_rate' => 1.0,
]);
assertSlice2((int) $unverifiedHb['duration_seconds'] === 0 && (int) $unverifiedHb['coverage_percent'] === 0 && (int) $unverifiedHb['watched_seconds'] === 0, 'When verified on-disk media is missing, authoritative duration is 0 and coverage fails closed (0%)');

$unverifiedCompRes = $progressRepo->recordCompletion($studentId, $unverifiedLessonId, 'comp_unverified_' . $uid, 120, 600, ['reported_media_duration' => 600]);
assertSlice2(empty($unverifiedCompRes['success']) && ($unverifiedCompRes['error'] ?? '') === 'authoritative_duration_unavailable' && (int) ($unverifiedCompRes['duration_seconds'] ?? -1) === 0, 'recordCompletion fails closed when authoritative duration cannot be resolved from verified server media');

// -----------------------------------------------------------------------------
// 9. Validated Return Context Allowlist & Parameter Preservation
// -----------------------------------------------------------------------------
echo "\n--- 9. Validated Return Context Allowlist & Parameter Preservation ---\n";

$baseLesson = $courseRepo->getLessonForStudent($lessonId, $studentId);

// 9.1 Chapter Map return context with subject, filter, q, exam
$ctxChapterMap = $studentCtrl->resolveValidatedLessonReturnContext($baseLesson, [
    'return_to' => 'chapter_map',
    'subject'   => 'Physics',
    'filter'    => 'in_progress',
    'q'         => 'inertia',
    'exam'      => 'JEE Advanced',
]);
assertSlice2($ctxChapterMap['return_to'] === 'chapter_map', 'return_to=chapter_map recognized');
assertSlice2(strpos($ctxChapterMap['chapter_url'], '/dashboard/courses/' . $courseId) !== false, 'chapter_url points to canonical course Chapter Map');
assertSlice2(strpos($ctxChapterMap['chapter_url'], 'subject=Physics') !== false && strpos($ctxChapterMap['chapter_url'], 'filter=in_progress') !== false && strpos($ctxChapterMap['chapter_url'], 'q=inertia') !== false, 'chapter_url preserves subject, filter, and search query parameters');

// 9.2 Canonical REFOCUS & RECONNECT return destinations
$ctxMission = $studentCtrl->resolveValidatedLessonReturnContext($baseLesson, [
    'return_to'   => 'mission',
    'return_date' => '2026-11-06',
    'mission_id'  => '42',
]);
assertSlice2($ctxMission['primary_key'] === 'mission' && $ctxMission['primary_label'] === 'Return to Daily Missions', 'return_to=mission sets primary return action to Return to Daily Missions');
assertSlice2(strpos($ctxMission['primary_url'], '/dashboard/refocus/daily-missions') !== false && strpos($ctxMission['primary_url'], 'date=2026-11-06') !== false && strpos($ctxMission['primary_url'], 'mission_id=42') !== false, 'mission return URL points to canonical /dashboard/refocus/daily-missions with preserved date and mission_id');

$ctxPlan = $studentCtrl->resolveValidatedLessonReturnContext($baseLesson, [
    'return_to'   => 'plan',
    'return_date' => '2026-11-06',
    'task_id'     => '77',
]);
assertSlice2($ctxPlan['primary_key'] === 'plan' && $ctxPlan['primary_label'] === 'Return to Plan', 'return_to=plan sets label Return to Plan');
assertSlice2(strpos($ctxPlan['primary_url'], '/dashboard/refocus/weekly-planner') !== false && strpos($ctxPlan['primary_url'], 'date=2026-11-06') !== false && strpos($ctxPlan['primary_url'], 'task_id=77') !== false, 'plan return URL points to canonical /dashboard/refocus/weekly-planner with preserved date and task_id');

$ctxWeekly = $studentCtrl->resolveValidatedLessonReturnContext($baseLesson, [
    'return_to' => 'weekly_planner',
]);
assertSlice2(strpos($ctxWeekly['primary_url'], '/dashboard/refocus/weekly-planner') !== false && $ctxWeekly['primary_label'] === 'Return to Weekly Planner', 'weekly_planner points to canonical /dashboard/refocus/weekly-planner');

$ctxFocus = $studentCtrl->resolveValidatedLessonReturnContext($baseLesson, [
    'return_to'        => 'focus_blocks',
    'focus_session_id' => '91',
]);
assertSlice2(strpos($ctxFocus['primary_url'], '/dashboard/refocus/focus-blocks') !== false && strpos($ctxFocus['primary_url'], 'focus_session_id=91') !== false && $ctxFocus['primary_label'] === 'Return to Focus Block', 'focus_blocks points to canonical /dashboard/refocus/focus-blocks with focus_session_id');

$ctxRank = $studentCtrl->resolveValidatedLessonReturnContext($baseLesson, [
    'return_to' => 'rank_snapshot',
]);
assertSlice2(strpos($ctxRank['primary_url'], '/dashboard/refocus/rank-snapshot') !== false && $ctxRank['primary_label'] === 'Return to Rank Snapshot', 'rank_snapshot points to canonical /dashboard/refocus/rank-snapshot');

$ctxBlueprint = $studentCtrl->resolveValidatedLessonReturnContext($baseLesson, [
    'return_to' => 'blueprint',
]);
assertSlice2(strpos($ctxBlueprint['primary_url'], '/dashboard/refocus/blueprint') !== false && $ctxBlueprint['primary_label'] === 'Return to 90-Day Blueprint' && stripos($ctxBlueprint['primary_label'], '24-Month') === false, 'blueprint points to canonical /dashboard/refocus/blueprint with Return to 90-Day Blueprint label');

$ctxRefocusHome = $studentCtrl->resolveValidatedLessonReturnContext($baseLesson, [
    'return_to' => 'refocus_home',
]);
assertSlice2(strpos($ctxRefocusHome['primary_url'], '/dashboard/refocus') !== false && $ctxRefocusHome['primary_label'] === 'Return to REFOCUS', 'refocus_home points to canonical /dashboard/refocus');

$ctxReconnectHome = $studentCtrl->resolveValidatedLessonReturnContext($baseLesson, [
    'return_to' => 'reconnect_home',
    'subject'   => 'Physics',
    'exam'      => 'JEE',
]);
assertSlice2(strpos($ctxReconnectHome['primary_url'], '/dashboard/courses') !== false && $ctxReconnectHome['primary_label'] === 'Return to RECONNECT Home', 'reconnect_home points to canonical /dashboard/courses');

// Slice 5A & 5B: library and revisit point to canonical /dashboard/courses/library and /dashboard/courses/revisit
$ctxLibrary = $studentCtrl->resolveValidatedLessonReturnContext($baseLesson, [
    'return_to' => 'library',
]);
assertSlice2($ctxLibrary['return_to'] === 'library' && strpos($ctxLibrary['primary_url'], '/dashboard/courses/library') !== false && $ctxLibrary['primary_label'] === 'Return to Concept Library', "Destination 'library' resolves to canonical /dashboard/courses/library");

$ctxRevisit = $studentCtrl->resolveValidatedLessonReturnContext($baseLesson, [
    'return_to' => 'revisit',
]);
assertSlice2($ctxRevisit['return_to'] === 'revisit' && empty($ctxRevisit['fallback_used']) && strpos($ctxRevisit['primary_url'], '/dashboard/courses/revisit') !== false && $ctxRevisit['primary_label'] === 'Return to My Revisit List', "Destination 'revisit' resolves to canonical /dashboard/courses/revisit");

// 9.3 Reject external or unsafe return_url values
$unsafeReturnUrls = [
    'https://evil.example/phish',
    '//evil.example/phish',
    'javascript:alert(1)',
    '/wp-admin/options-general.php',
];
foreach ($unsafeReturnUrls as $badUrl) {
    $ctxBad = $studentCtrl->resolveValidatedLessonReturnContext($baseLesson, [
        'return_url' => $badUrl,
    ]);
    assertSlice2(
        strpos($ctxBad['primary_url'], 'evil.example') === false
        && strpos($ctxBad['primary_url'], 'javascript:') === false
        && strpos($ctxBad['primary_url'], 'wp-admin') === false,
        "Unsafe return_url '{$badUrl}' is rejected and falls back to safe Chapter Map route"
    );
}

// -----------------------------------------------------------------------------
// 10. Honest Resource Availability States & Database Failure Redaction
// -----------------------------------------------------------------------------
echo "\n--- 10. Honest Resource Availability States & Database Failure Redaction ---\n";

// 10.1 Unpublished resource detection after page open (expect_published=1 when resource is removed)
$emptyResLesson = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$nextLessonId}/supplements");
$emptyResLesson->set_url_params(['id' => $nextLessonId]);
$emptyResLesson->set_param('resource', 'handbook');
$emptyResLesson->set_param('expect_published', '0');
$resNoPub = $studentCtrl->getLessonSupplements($emptyResLesson);
assertSlice2($resNoPub->get_status() === 200 && $resNoPub->get_data()['resource_state'] === 'no_resource_published', 'When expect_published=0 and no handbook exists, resource_state is no_resource_published');

$emptyResLessonUnpub = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$nextLessonId}/supplements");
$emptyResLessonUnpub->set_url_params(['id' => $nextLessonId]);
$emptyResLessonUnpub->set_param('resource', 'handbook');
$emptyResLessonUnpub->set_param('expect_published', '1');
$resUnpubAfterOpen = $studentCtrl->getLessonSupplements($emptyResLessonUnpub);
assertSlice2($resUnpubAfterOpen->get_status() === 404 && $resUnpubAfterOpen->get_data()['resource_state'] === 'unpublished', 'When expect_published=1 and resource was unpublished after page open, resource_state is unpublished (404)');

// 10.2 Database failure returns 503 with redacted error message
$failingCourseRepo = new class extends \CNM\Dashboard\Database\CourseRepository {
    public function __construct() {}
    public function getLessonById(int $lessonId): ?object {
        throw new \RuntimeException("Database query failed on wp_cnm_courses_lessons: host 127.0.0.1:10005 credentials leaked");
    }
};
$refProp = new \ReflectionProperty(\CNM\Dashboard\App\Controllers\CourseStudentController::class, 'courseRepo');
$refProp->setAccessible(true);
$origCourseRepo = $refProp->getValue($studentCtrl);
$refProp->setValue($studentCtrl, $failingCourseRepo);

$dbFailRes = $studentCtrl->getLessonSupplements($reqSupp);
assertSlice2($dbFailRes->get_status() === 503, 'Database failure in getLessonSupplements returns HTTP 503');
$dbFailJson = json_encode($dbFailRes->get_data());
assertSlice2(strpos($dbFailJson, '10005') === false && strpos($dbFailJson, 'wp_cnm_courses_lessons') === false, 'Database failure response redacts internal SQL/table/host details');

$refProp->setValue($studentCtrl, $origCourseRepo);

// -----------------------------------------------------------------------------
// 11. Teardown Disposable Fixtures & Verify Protected Invariants
// -----------------------------------------------------------------------------
echo "\n--- 11. Teardown Disposable Fixtures & Verify Protected Invariants ---\n";

@unlink($visualsDir . '/' . $visualFile1);
@unlink($visualsDir . '/' . $visualFile2);
@unlink($resourcesDir . '/' . $pdfFilename);
@unlink($captionsDir . '/' . $vttFilename);
@unlink($videosDir . '/' . $moi1120VideoFile);

$wpdb->delete("{$wpdb->prefix}cnm_lecture_progress", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_parent_student_mappings", ['parent_id' => $linkedParentId]);
$wpdb->delete("{$wpdb->prefix}cnm_entitlements", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['student_id' => $studentId]);
$wpdb->delete("{$wpdb->prefix}cnm_learning_ledger", ['student_id' => $studentId]);

$courseRepo->deleteCourse($courseId);
$courseRepo->deleteCourse($draftCourseId);

wp_delete_user($adminId);
wp_delete_user($studentId);
wp_delete_user($unentId);
wp_delete_user($linkedParentId);
wp_delete_user($unlinkedParentId);

$postS96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$postS96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$postS95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$postRev336   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");

assertSlice2(!empty($postS96Score) && (float) $postS96Score['score_obtained'] === 175.00, 'Post-check: Student 96 score row 167 remains 175.00');
assertSlice2($postS96Tools === 17, 'Post-check: Student 96 universal tool states count remains 17');
assertSlice2(!empty($postS95Row24) && $postS95Row24['updated_at'] === '2026-10-24 01:36:31', 'Post-check: Student 95 row 24 timestamp remains 2026-10-24 01:36:31');
assertSlice2($postRev336 === 2, 'Post-check: Founder review rows 336 and 337 remain intact in wp_cnm_review_history');

echo "\n====================================================================\n";
echo "  SLICE 2 BACKEND SUMMARY: {$passed} passed, {$failed} failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
