<?php
/**
 * Admin Curriculum & Course Management Template
 *
 * Provides comprehensive administration for the 5 CNM programs:
 * REWIRE, RECONNECT, REINFORCE, REFOCUS, and RISE.
 *
 * Supports:
 * - Course / Section / Lesson CRUD and ordering
 * - Validated shared academic taxonomy selection (Subject -> Topic -> Subtopic)
 * - Concept <-> Practice cross-program linking
 * - Protected PDF upload, viewing, and deletion
 * - Real-time validation and upload feedback
 * - Student progress inspection
 *
 * @var array  $courses          Enriched list of courses with sections, lessons, and resources.
 * @var array  $students         List of registered students for progress inspection.
 * @var array  $taxonomy         Full academic taxonomy (subjects, topics, subtopics).
 * @var array  $publishedLessons Published lessons for concept/practice link dropdowns.
 * @var string $version          Asset version string.
 */

$taxonomy = $taxonomy ?? [
    'subjects' => [],
    'topics' => [],
    'subtopics' => []
];
$publishedLessons = $publishedLessons ?? [];
$uploadLimits = $uploadLimits ?? [
    'php_upload_max_filesize'    => '300M',
    'php_post_max_size'          => '1000M',
    'nginx_client_max_body_size' => '1000M',
    'max_video_mb'               => 300,
    'max_pdf_mb'                 => 25,
    'max_visual_mb'              => 10,
    'max_captions_mb'            => 5,
];

$formatAdminDuration = static function (int $seconds): string {
    $seconds = max(0, $seconds);
    if ($seconds >= 3600) {
        $hrs = (int) floor($seconds / 3600);
        $mins = (int) floor(($seconds % 3600) / 60);
        return $hrs . 'h ' . $mins . 'm';
    }
    $mins = (int) floor($seconds / 60);
    $secs = $seconds % 60;
    return sprintf('%02d:%02d', $mins, $secs);
};

$isCourseFixtureFallback = static function (array $c): bool {
    if (array_key_exists('is_fixture_like', $c)) {
        return !empty($c['is_fixture_like']);
    }
    if (!empty($c['is_test_fixture'])) {
        return true;
    }
    $hay = trim((string) ($c['title'] ?? '')) . ' ' . trim((string) ($c['slug'] ?? ''));
    return (bool) preg_match('/^(?:rf\d+[a-z]?|qa\d*|test[-_\s]*\d*|phase\s+[a-z])\b|\b(?:debug\s+course|vertical\s+slice|test\s+fixture|isolated\s+course|adv-thermo-\d+|real\s+gas\s+foundations\s+[0-9a-f]{6,})\b/i', $hay);
};

$fallbackStats = [
    'real_courses_count'        => 0,
    'fixture_courses_count'     => 0,
    'real_published_courses'    => 0,
    'real_draft_courses'        => 0,
    'real_chapters_count'       => 0,
    'real_lessons_total'        => 0,
    'real_lessons_published'    => 0,
    'real_video_pending'        => 0,
    'real_mapping_pending'      => 0,
    'real_unsectioned_lessons'  => 0,
    'subject_counts'            => ['Physics' => 0, 'Chemistry' => 0, 'Mathematics' => 0, 'Biology' => 0, 'Unmapped' => 0],
    'program_real_counts'       => [],
    'program_all_counts'        => [],
];

foreach ($courses as $cItem) {
    $pCode = strtolower((string) ($cItem['product_code'] ?? ''));
    $fallbackStats['program_all_counts'][$pCode] = ($fallbackStats['program_all_counts'][$pCode] ?? 0) + 1;
    $isFix = $isCourseFixtureFallback($cItem);
    if ($isFix) {
        $fallbackStats['fixture_courses_count']++;
        continue;
    }
    $fallbackStats['real_courses_count']++;
    $fallbackStats['program_real_counts'][$pCode] = ($fallbackStats['program_real_counts'][$pCode] ?? 0) + 1;
    if (($cItem['status'] ?? 'draft') === 'published') {
        $fallbackStats['real_published_courses']++;
    } else {
        $fallbackStats['real_draft_courses']++;
    }
    $cSecs = $cItem['sections'] ?? [];
    $cUnsec = $cItem['unsectioned_lessons'] ?? [];
    $fallbackStats['real_chapters_count'] += count($cSecs);
    $fallbackStats['real_unsectioned_lessons'] += count($cUnsec);
    $cSubj = trim((string) ($cItem['subject_name'] ?? ''));
    if ($cSubj === '' && !empty($cSecs)) {
        $secSubjs = array_unique(array_filter(array_map(static fn($s) => trim((string) ($s['subject_name'] ?? '')), $cSecs)));
        if (count($secSubjs) === 1) {
            $cSubj = reset($secSubjs);
        }
    }
    if (isset($fallbackStats['subject_counts'][$cSubj])) {
        $fallbackStats['subject_counts'][$cSubj]++;
    } else {
        $fallbackStats['subject_counts']['Unmapped']++;
    }
    $allLes = $cUnsec;
    foreach ($cSecs as $sItem) {
        foreach ($sItem['lessons'] ?? [] as $lItem) {
            $allLes[] = $lItem;
        }
    }
    foreach ($allLes as $lItem) {
        $fallbackStats['real_lessons_total']++;
        if (($lItem['status'] ?? 'draft') === 'published') {
            $fallbackStats['real_lessons_published']++;
        }
        if (empty($lItem['media_exists']) && empty($lItem['media_available'])) {
            $fallbackStats['real_video_pending']++;
        }
        if (empty($lItem['subject_name'])) {
            $fallbackStats['real_mapping_pending']++;
        }
    }
}

$stats = is_array($curriculumStats ?? null) ? array_merge($fallbackStats, $curriculumStats) : $fallbackStats;
$subjCounts = is_array($stats['subject_counts'] ?? null) ? $stats['subject_counts'] : $fallbackStats['subject_counts'];
$pluginMainFile = defined('CNM_DASHBOARD_DIR')
    ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
    : (dirname(__DIR__, 2) . '/cnm-dashboard.php');
$adminCurriculumCssUrl = plugins_url('assets/css/admin-curriculum.css', $pluginMainFile);

$activeTab = 'curriculum';
include __DIR__ . '/nav-header.php';
?>
<link rel="stylesheet" href="<?php echo esc_url(add_query_arg('ver', (string) ($version ?? '1.1.0'), $adminCurriculumCssUrl)); ?>">

<div class="cnm-curriculum-admin-container">
    <!-- Header -->
    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 18px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 16px; flex-wrap: wrap; gap: 16px;">
        <div>
            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 8px;">
                <a href="<?php echo esc_url(site_url('/admin')); ?>" style="color: #94a3b8; text-decoration: none; font-size: 13px;">&larr; Admin Portal</a>
                <span style="color: #475569;">|</span>
                <span style="color: #F2B84B; font-size: 13px; font-weight: 600;">RECONNECT v1 &amp; LMS Content Setup</span>
            </div>
            <h1 style="font-size: 26px; font-weight: 800; color: #fff; margin: 0 0 6px 0;">Curriculum &amp; Course Management</h1>
            <p style="color: #94a3b8; margin: 0; font-size: 14px;">Create chapters, upload concept lectures (.mp4), captions (.vtt), diagrams, formula charts, handbooks, and understanding checks.</p>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button type="button" class="cnm-btn" id="cnm-btn-toggle-inspector" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #e2e8f0; padding: 9px 15px; border-radius: 6px; cursor: pointer; font-size: 13px; font-weight: 600;">
                Student Inspector
            </button>
            <button type="button" class="cnm-btn" id="cnm-btn-open-create-course" style="background: #F2B84B; color: #070E1B; border: none; padding: 9px 18px; border-radius: 6px; cursor: pointer; font-size: 13px; font-weight: 700;">
                + Create Course
            </button>
        </div>
    </div>

    <!-- Executive 4-Card Curriculum Health Strip -->
    <section class="cnm-adm-health-grid" aria-label="Curriculum Health Summary">
        <div class="cnm-adm-health-card">
            <span class="cnm-adm-health-eyebrow">Real Courses &amp; Chapters</span>
            <div class="cnm-adm-health-val is-gold"><?php echo (int) $stats['real_courses_count']; ?> <span style="font-size: 14px; font-weight: 600; color: #9FB0C7;">courses</span></div>
            <div class="cnm-adm-health-sub cnm-adm-tabular">
                <?php echo (int) $stats['real_published_courses']; ?> published &middot; <?php echo (int) $stats['real_draft_courses']; ?> draft &middot; <?php echo (int) $stats['real_chapters_count']; ?> chapters
            </div>
        </div>
        <div class="cnm-adm-health-card">
            <span class="cnm-adm-health-eyebrow">Published Lectures</span>
            <div class="cnm-adm-health-val is-emerald"><?php echo (int) $stats['real_lessons_published']; ?> <span style="font-size: 14px; font-weight: 600; color: #9FB0C7;">/ <?php echo (int) $stats['real_lessons_total']; ?></span></div>
            <div class="cnm-adm-health-sub cnm-adm-tabular">
                <?php
                $withVideo = max(0, (int) $stats['real_lessons_total'] - (int) $stats['real_video_pending']);
                echo esc_html((int) $stats['real_lessons_published'] . ' live for students · ' . $withVideo . ' with lecture media');
                ?>
            </div>
        </div>
        <div class="cnm-adm-health-card">
            <span class="cnm-adm-health-eyebrow">Subject Balance (P &middot; C &middot; M &middot; B)</span>
            <div class="cnm-adm-subject-pills-mini">
                <span class="cnm-adm-subj-chip" style="border-color: rgba(56,189,248,0.35); color: #7DD3FC;">P <?php echo (int) ($subjCounts['Physics'] ?? 0); ?></span>
                <span class="cnm-adm-subj-chip" style="border-color: rgba(192,132,252,0.35); color: #D8B4FE;">C <?php echo (int) ($subjCounts['Chemistry'] ?? 0); ?></span>
                <span class="cnm-adm-subj-chip" style="border-color: rgba(96,165,250,0.35); color: #93C5FD;">M <?php echo (int) ($subjCounts['Mathematics'] ?? 0); ?></span>
                <span class="cnm-adm-subj-chip" style="border-color: rgba(52,211,153,0.35); color: #6EE7B7;">B <?php echo (int) ($subjCounts['Biology'] ?? 0); ?></span>
            </div>
            <div class="cnm-adm-health-sub cnm-adm-tabular">
                <?php echo (int) ($subjCounts['Unmapped'] ?? 0); ?> unmapped &middot; <?php echo (int) $stats['fixture_courses_count']; ?> hidden test fixture<?php echo (int) $stats['fixture_courses_count'] === 1 ? '' : 's'; ?>
            </div>
        </div>
        <div class="cnm-adm-health-card">
            <span class="cnm-adm-health-eyebrow">Attention Queue</span>
            <div class="cnm-adm-attn-chips">
                <?php
                $vidPend = (int) $stats['real_video_pending'];
                $mapPend = (int) $stats['real_mapping_pending'];
                $unsecPend = (int) $stats['real_unsectioned_lessons'];
                ?>
                <button type="button" class="cnm-adm-attn-chip <?php echo $vidPend > 0 ? 'is-danger' : 'is-clear'; ?>" data-attn-filter="video_pending">
                    <?php echo $vidPend === 0 ? '✓ ' : ''; ?>Video Pending: <?php echo $vidPend; ?>
                </button>
                <button type="button" class="cnm-adm-attn-chip <?php echo $mapPend > 0 ? '' : 'is-clear'; ?>" data-attn-filter="mapping_pending">
                    <?php echo $mapPend === 0 ? '✓ ' : ''; ?>Mapping Pending: <?php echo $mapPend; ?>
                </button>
                <button type="button" class="cnm-adm-attn-chip <?php echo $unsecPend > 0 ? '' : 'is-clear'; ?>" data-attn-filter="unsectioned">
                    <?php echo $unsecPend === 0 ? '✓ ' : ''; ?>Unsectioned: <?php echo $unsecPend; ?>
                </button>
            </div>
            <div class="cnm-adm-health-sub">Click any chip to isolate courses needing action.</div>
        </div>
    </section>

    <!-- Collapsible Server Upload & Delivery Capability Readout -->
    <details id="cnm-admin-upload-capabilities-banner" class="cnm-adm-limits-details">
        <summary class="cnm-adm-limits-summary">
            <span style="display: inline-flex; align-items: center; gap: 8px;">
                <strong style="color: #F2B84B;">Server Upload Limits &amp; Media Delivery</strong>
                <span style="color: #94A3B8;">(.mp4 up to <?php echo esc_html((string) $uploadLimits['max_video_mb']); ?>MB &middot; .vtt 5MB &middot; Visuals 10MB &middot; PDF 25MB)</span>
            </span>
            <span style="color: #34D399; font-weight: 600;">Protected HTTP Byte-Range Delivery Active &#9662;</span>
        </summary>
        <div class="cnm-adm-limits-body">
            <span>Lecture Video: <code style="color: #F4F7FC;">.mp4</code> (up to <?php echo esc_html((string) $uploadLimits['max_video_mb']); ?>MB; PHP <code>upload_max_filesize=<?php echo esc_html((string) $uploadLimits['php_upload_max_filesize']); ?></code>, Nginx <code><?php echo esc_html((string) $uploadLimits['nginx_client_max_body_size']); ?></code>)</span>
            <span>&bull;</span>
            <span>Captions: <code style="color: #F4F7FC;">.vtt</code> (max <?php echo esc_html((string) $uploadLimits['max_captions_mb']); ?>MB)</span>
            <span>&bull;</span>
            <span>Concept Visuals: <code style="color: #F4F7FC;">.svg, .png, .jpg, .webp</code> (max <?php echo esc_html((string) $uploadLimits['max_visual_mb']); ?>MB)</span>
            <span>&bull;</span>
            <span>Supplement PDFs: <code style="color: #F4F7FC;">.pdf</code> (max <?php echo esc_html((string) $uploadLimits['max_pdf_mb']); ?>MB)</span>
        </div>
    </details>

    <!-- Student Progress Inspector Card (Toggleable) -->
    <div id="cnm-student-inspector-card" style="display: none; background: #161c24; border: 1px solid rgba(214, 175, 54, 0.3); border-radius: 8px; padding: 20px; margin-bottom: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="margin: 0; color: #D6AF36; font-size: 16px; font-weight: 600;">Student Progress Inspector</h3>
            <button type="button" id="cnm-btn-close-inspector" style="background: transparent; border: none; color: #94a3b8; font-size: 20px; cursor: pointer;" aria-label="Close Student Inspector">&times;</button>
        </div>
        <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 16px; flex-wrap: wrap;">
            <input type="search" id="cnm-inspector-student-search" placeholder="Filter students by name, email, or #ID..." aria-label="Filter students" style="background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 7px 12px; font-size: 13px; min-width: 220px;">
            <label for="cnm-inspector-student-select" style="color: #94a3b8; font-size: 13px;">Select Student:</label>
            <select id="cnm-inspector-student-select" style="background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 7px 12px; font-size: 13px; max-width: 100%;">
                <option value="">-- Choose a student --</option>
                <?php foreach ($students as $student): ?>
                    <option value="<?php echo esc_attr($student->ID); ?>">
                        #<?php echo esc_html($student->ID); ?> - <?php echo esc_html($student->display_name); ?> (<?php echo esc_html($student->user_email); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="button" id="cnm-btn-load-student-progress" style="background: #3b82f6; color: #fff; border: none; padding: 7px 16px; border-radius: 4px; font-size: 13px; font-weight: 600; cursor: pointer;">
                Load Progress
            </button>
        </div>
        <div id="cnm-inspector-results" style="display: none; background: #0b0f14; border-radius: 6px; padding: 16px;"></div>
    </div>

    <!-- Create / Edit Course Modal/Panel (Toggleable) -->
    <div id="cnm-create-course-panel" style="display: none; background: #161c24; border: 1px solid rgba(214,175,54,0.4); border-radius: 10px; padding: 24px; margin-bottom: 28px; box-shadow: 0 8px 30px rgba(0,0,0,0.4);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
            <h3 id="cnm-course-form-title" style="margin: 0; color: #fff; font-size: 18px; font-weight: 700;">Create New Course</h3>
            <button type="button" id="cnm-btn-close-create-course" style="background: transparent; border: none; color: #94a3b8; font-size: 20px; cursor: pointer;">&times;</button>
        </div>
        <form id="cnm-create-course-form" style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px;">
            <input type="hidden" name="course_id" id="cnm-course-field-id" value="">
            <div style="grid-column: span 2;">
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Course Title *</label>
                <input type="text" name="title" id="cnm-course-field-title" required placeholder="e.g. Rotational Motion & Rigid Body Dynamics" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;">
            </div>
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Program / Product Entitlement *</label>
                <select name="product_code" id="cnm-course-field-product" required style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;">
                    <option value="reconnect">RECONNECT (Conceptual Learning, Lectures &amp; Notes)</option>
                    <option value="reinforce">REINFORCE (Problem-Solving, Exercises &amp; Worked Solutions)</option>
                    <option value="refocus">REFOCUS (Study Execution &amp; Mock Autopsy)</option>
                    <option value="rewire">REWIRE (Cognitive Reframing &amp; Mindset)</option>
                    <option value="rise">RISE (Diagnostic Intelligence &amp; Readiness)</option>
                    <option value="full_cnm">FULL_CNM (Universal Umbrella Access)</option>
                </select>
            </div>
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Exam Stream</label>
                <select name="exam_stream" id="cnm-course-field-exam-stream" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;">
                    <option value="JEE">JEE (Main &amp; Advanced)</option>
                    <option value="NEET">NEET (UG)</option>
                    <option value="JEE & NEET">JEE &amp; NEET (Shared Foundation)</option>
                </select>
            </div>
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Class Level</label>
                <select name="class_level" id="cnm-course-field-class-level" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;">
                    <option value="11">Class 11</option>
                    <option value="12">Class 12</option>
                    <option value="11 & 12">Class 11 &amp; 12</option>
                </select>
            </div>
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Primary Subject (Optional for Draft)</label>
                <select name="subject_id" id="cnm-course-field-subject" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;">
                    <option value="">-- Mapping pending --</option>
                    <?php foreach ($taxonomy['subjects'] as $sub): ?>
                        <option value="<?php echo esc_attr($sub['subject_id']); ?>"><?php echo esc_html($sub['subject_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="grid-column: 1 / -1;">
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Description / Syllabus</label>
                <textarea name="description" id="cnm-course-field-description" rows="2" placeholder="Course overview and objectives..." style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;"></textarea>
            </div>
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Completion Threshold (%)</label>
                <input type="number" name="completion_threshold_pct" id="cnm-course-field-threshold" value="85" min="1" max="100" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;">
            </div>
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Initial Publication Status</label>
                <select name="status" id="cnm-course-field-status" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;">
                    <option value="draft">Draft (Hidden from students)</option>
                    <option value="published">Published (Visible to entitled students)</option>
                </select>
            </div>
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Sort Order</label>
                <input type="number" name="sort_order" id="cnm-course-field-sort" value="0" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;">
            </div>
            <div style="grid-column: 1 / -1; display: flex; justify-content: flex-end; gap: 10px; margin-top: 8px;">
                <button type="button" id="cnm-btn-cancel-create-course" style="background: transparent; color: #94a3b8; border: 1px solid rgba(255,255,255,0.2); padding: 8px 16px; border-radius: 5px; cursor: pointer; font-size: 13px;">Cancel</button>
                <button type="submit" id="cnm-btn-save-course-submit" style="background: #D6AF36; color: #000; border: none; font-weight: 700; padding: 8px 20px; border-radius: 5px; cursor: pointer; font-size: 13px;">Save Course</button>
            </div>
        </form>
    </div>

    <!-- Section / Chapter Modal/Panel (Toggleable) -->
    <div id="cnm-section-modal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.75); z-index: 9999; align-items: center; justify-content: center; padding: 20px;">
        <div style="background: #161c24; border: 1px solid rgba(255,255,255,0.15); border-radius: 10px; max-width: 600px; width: 100%; padding: 24px; box-shadow: 0 10px 40px rgba(0,0,0,0.5); max-height: 90vh; overflow-y: auto;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h3 id="cnm-section-modal-title" style="margin: 0; color: #fff; font-size: 17px; font-weight: 700;">Add Chapter (Section)</h3>
                <button type="button" id="cnm-btn-close-section-modal" style="background: transparent; border: none; color: #94a3b8; font-size: 20px; cursor: pointer;">&times;</button>
            </div>
            <form id="cnm-section-form">
                <input type="hidden" name="course_id" id="cnm-section-course-id" value="">
                <input type="hidden" name="section_id" id="cnm-section-id" value="">
                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Chapter / Section Title *</label>
                        <input type="text" name="title" id="cnm-section-title" required placeholder="e.g. Rotational Motion" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;">
                    </div>
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Sort Order</label>
                        <input type="number" name="sort_order" id="cnm-section-sort" value="0" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 4px;">Exam Stream</label>
                        <select id="cnm-section-exam-stream" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 10px; font-size: 12.5px;">
                            <option value="JEE">JEE</option>
                            <option value="NEET">NEET</option>
                            <option value="JEE & NEET">JEE &amp; NEET</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 4px;">Class Level</label>
                        <select id="cnm-section-class-level" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 10px; font-size: 12.5px;">
                            <option value="11">Class 11</option>
                            <option value="12">Class 12</option>
                            <option value="11 & 12">Class 11 &amp; 12</option>
                        </select>
                    </div>
                </div>
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 6px; padding: 12px; margin-bottom: 14px;">
                    <div style="font-size: 12px; color: #F2B84B; font-weight: 700; margin-bottom: 6px;">Canonical Chapter Taxonomy (Optional while drafting — shows "Mapping pending" if omitted)</div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                        <div>
                            <label style="display: block; color: #94a3b8; font-size: 11.5px; margin-bottom: 3px;">Subject</label>
                            <select id="cnm-section-subject-id" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 7px 10px; font-size: 12px;">
                                <option value="">-- Mapping pending --</option>
                                <?php foreach ($taxonomy['subjects'] as $sub): ?>
                                    <option value="<?php echo esc_attr($sub['subject_id']); ?>"><?php echo esc_html($sub['subject_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label style="display: block; color: #94a3b8; font-size: 11.5px; margin-bottom: 3px;">Canonical Chapter / Topic</label>
                            <select id="cnm-section-topic-id" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 7px 10px; font-size: 12px;">
                                <option value="">-- Mapping pending --</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div style="background: rgba(59,130,246,0.04); border: 1px solid rgba(59,130,246,0.2); border-radius: 6px; padding: 12px; margin-bottom: 14px;">
                    <div style="font-size: 12px; color: #60a5fa; font-weight: 700; margin-bottom: 6px;">Guided Prerequisite Concept (Guides students without locking lessons)</div>
                    <div style="margin-bottom: 8px;">
                        <label style="display: block; color: #94a3b8; font-size: 11.5px; margin-bottom: 3px;">Prerequisite Lesson</label>
                        <select id="cnm-section-prereq-lesson-id" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 7px 10px; font-size: 12px;">
                            <option value="">-- None --</option>
                            <?php foreach ($publishedLessons as $pl): ?>
                                <option value="<?php echo esc_attr($pl['id']); ?>">[#<?php echo esc_html($pl['id']); ?>] <?php echo esc_html($pl['title']); ?> (<?php echo esc_html($pl['course_title']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 11.5px; margin-bottom: 3px;">Prerequisite Guidance Note</label>
                        <input type="text" id="cnm-section-prereq-note" placeholder="e.g. Before torque: review vectors and force components" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 7px 10px; font-size: 12px;">
                    </div>
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px;">
                    <button type="button" id="cnm-btn-cancel-section" style="background: transparent; color: #94a3b8; border: 1px solid rgba(255,255,255,0.2); padding: 8px 16px; border-radius: 5px; cursor: pointer;">Cancel</button>
                    <button type="submit" id="cnm-btn-save-section-submit" style="background: #3b82f6; color: #fff; border: none; font-weight: 700; padding: 8px 20px; border-radius: 5px; cursor: pointer;">Save Chapter</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Comprehensive Lesson & RECONNECT Supplements Modal -->
    <div id="cnm-lesson-modal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 10000; align-items: flex-start; justify-content: center; padding: 24px 16px; overflow-y: auto;">
        <div style="background: #161c24; border: 1px solid rgba(214,175,54,0.4); border-radius: 12px; max-width: 920px; width: 100%; padding: 26px; box-shadow: 0 12px 50px rgba(0,0,0,0.6); margin: auto;">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 18px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 12px; gap: 12px;">
                <div>
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <h3 id="cnm-lesson-modal-title" style="margin: 0; color: #fff; font-size: 19px; font-weight: 700;">Lesson &amp; Supplements Studio</h3>
                        <span id="cnm-lesson-tax-status-badge" style="font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 4px; background: rgba(245,158,11,0.15); color: #fbbf24; border: 1px solid rgba(245,158,11,0.3);">Mapping pending</span>
                        <a id="cnm-lesson-preview-link" href="#" target="_blank" style="display: none; font-size: 12px; font-weight: 600; color: #38bdf8; text-decoration: none; background: rgba(56,189,248,0.12); border: 1px solid rgba(56,189,248,0.3); padding: 3px 10px; border-radius: 4px;">👁 Preview as Student (?preview=1) &nearr;</a>
                    </div>
                    <p style="margin: 4px 0 0 0; color: #94a3b8; font-size: 13px;">Configure lecture video (.mp4), captions (.vtt), academic taxonomy, concept visuals, formula chart, and handbook.</p>
                </div>
                <button type="button" id="cnm-btn-close-lesson-modal" style="background: transparent; border: none; color: #94a3b8; font-size: 24px; cursor: pointer; line-height: 1;">&times;</button>
            </div>

            <!-- Error Banner in Modal -->
            <div id="cnm-lesson-modal-error" style="display: none; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.4); color: #f87171; padding: 12px 16px; border-radius: 6px; font-size: 13px; margin-bottom: 16px;"></div>
            <!-- Success Banner in Modal -->
            <div id="cnm-lesson-modal-success" style="display: none; background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.4); color: #34d399; padding: 12px 16px; border-radius: 6px; font-size: 13px; margin-bottom: 16px;"></div>

            <form id="cnm-lesson-form">
                <input type="hidden" name="course_id" id="cnm-lesson-course-id" value="">
                <input type="hidden" name="lesson_id" id="cnm-lesson-id" value="">

                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 14px; margin-bottom: 14px;">
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Lesson Title *</label>
                        <input type="text" name="title" id="cnm-lesson-title" required placeholder="e.g. Moment of Inertia & Mass Distribution" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;">
                    </div>
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Assign Chapter (Section) *</label>
                        <select name="section_id" id="cnm-lesson-section-id" required style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;"></select>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 14px; margin-bottom: 14px;">
                    <div>
                        <label style="display: flex; justify-content: space-between; align-items: center; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">
                            <span>Duration (Seconds) *</span>
                            <span id="cnm-lesson-duration-readout" class="cnm-adm-tabular" style="color: #F2B84B; font-weight: 700; font-size: 11.5px;">10:00</span>
                        </label>
                        <input type="number" name="duration_seconds" id="cnm-lesson-duration" required min="1" value="600" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;">
                    </div>
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Publication Status</label>
                        <select name="status" id="cnm-lesson-status" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;">
                            <option value="draft">Draft (Hidden from students; Admin Preview enabled)</option>
                            <option value="published">Published (Requires Media + Taxonomy Mapping)</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Sort Order</label>
                        <input type="number" name="sort_order" id="cnm-lesson-sort" value="0" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Concept Summary / Lesson Description</label>
                        <textarea name="description" id="cnm-lesson-description" rows="2" placeholder="Clear 1-2 sentence conceptual summary shown below the video stage..." style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13px;"></textarea>
                    </div>
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Timestamped Lesson Outline (One per line: <code>mm:ss | Segment Title</code>)</label>
                        <textarea id="cnm-lesson-outline-text" rows="2" placeholder="00:00 | Why mass distribution matters&#10;03:15 | Discrete point masses vs continuous bodies" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 12.5px; font-family: monospace;"></textarea>
                    </div>
                </div>

                <!-- Lecture Media (.mp4) & Captions (.vtt) Panel -->
                <div style="background: rgba(16,185,129,0.04); border: 1px solid rgba(16,185,129,0.25); border-radius: 8px; padding: 14px 16px; margin-bottom: 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; flex-wrap: wrap; gap: 8px;">
                        <span style="color: #34d399; font-size: 13px; font-weight: 700;">🎬 Lecture Video (.mp4) &amp; WebVTT Captions (.vtt)</span>
                        <span style="color: #94a3b8; font-size: 11.5px;">Author uploads are stored with <code>is_test_fixture = 0</code> in protected storage</span>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; align-items: start;">
                        <div>
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 4px; flex-wrap: wrap;">
                                <label for="cnm-lesson-media-ref" style="color: #94a3b8; font-size: 12px;">Active Media Reference (Protected Storage)</label>
                                <button type="button" id="cnm-btn-use-sample-video" style="background: rgba(56,189,248,0.12); color: #7DD3FC; border: 1px solid rgba(56,189,248,0.3); border-radius: 4px; padding: 2px 7px; font-size: 10.5px; font-weight: 600; cursor: pointer;">Use sample_lecture.mp4</button>
                            </div>
                            <input type="text" name="media_reference" id="cnm-lesson-media-ref" value="" placeholder="Leave empty for draft or upload .mp4 below" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 7px 10px; font-size: 13px;">
                            <div style="margin-top: 8px; display: flex; gap: 8px; align-items: center;">
                                <input type="file" id="cnm-upload-video-file" accept="video/mp4,.mp4" style="flex: 1; background: #0f141a; color: #94a3b8; border: 1px solid rgba(255,255,255,0.15); border-radius: 4px; padding: 5px 8px; font-size: 11.5px;">
                                <button type="button" id="cnm-btn-upload-video" style="background: #10b981; color: #070E1B; border: none; font-weight: 700; padding: 6px 12px; border-radius: 4px; font-size: 12px; cursor: pointer; white-space: nowrap;">Upload .mp4</button>
                            </div>
                            <div id="cnm-video-upload-progress-wrap" style="display: none; margin-top: 8px;">
                                <div style="background: #0f141a; height: 6px; border-radius: 3px; overflow: hidden; border: 1px solid rgba(255,255,255,0.1);">
                                    <div id="cnm-video-upload-progress-bar" style="background: #34d399; width: 0%; height: 100%; transition: width 0.15s;"></div>
                                </div>
                                <div id="cnm-video-upload-status-text" style="font-size: 11.5px; color: #34d399; margin-top: 4px;">Uploading video...</div>
                            </div>
                        </div>
                        <div>
                            <label style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 4px;">WebVTT Closed Captions (.vtt, optional, max 5MB)</label>
                            <div id="cnm-attached-captions-box" style="display: none; background: #0f141a; border: 1px solid rgba(255,255,255,0.1); border-radius: 5px; padding: 6px 10px; margin-bottom: 8px; justify-content: space-between; align-items: center; font-size: 12px;">
                                <span id="cnm-attached-captions-label" style="color: #34d399; font-weight: 600;">CC Attached</span>
                                <button type="button" id="cnm-btn-delete-captions" style="background: rgba(239,68,68,0.15); color: #f87171; border: 1px solid rgba(239,68,68,0.3); padding: 2px 8px; border-radius: 4px; font-size: 11px; cursor: pointer;">Remove .vtt</button>
                            </div>
                            <div style="display: flex; gap: 8px; align-items: center;">
                                <input type="file" id="cnm-upload-captions-file" accept=".vtt,text/vtt" style="flex: 1; background: #0f141a; color: #94a3b8; border: 1px solid rgba(255,255,255,0.15); border-radius: 4px; padding: 5px 8px; font-size: 11.5px;">
                                <button type="button" id="cnm-btn-upload-captions" style="background: rgba(56,189,248,0.2); color: #38bdf8; border: 1px solid rgba(56,189,248,0.4); font-weight: 600; padding: 6px 12px; border-radius: 4px; font-size: 12px; cursor: pointer; white-space: nowrap;">Upload .vtt</button>
                            </div>
                            <div id="cnm-captions-upload-status" style="display: none; font-size: 11.5px; color: #38bdf8; margin-top: 4px;"></div>
                        </div>
                    </div>
                </div>

                <!-- Academic Taxonomy Group -->
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 14px 16px; margin-bottom: 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 10px; flex-wrap: wrap;">
                        <div>
                            <span style="color: #D6AF36; font-size: 13px; font-weight: 700;">Shared Academic Taxonomy Mapping</span>
                            <span style="color: #64748b; font-size: 11.5px; margin-left: 6px;">(Drafts may be saved unmapped as "Mapping pending"; required before publishing)</span>
                        </div>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px;">
                        <div>
                            <label style="display: block; color: #94a3b8; font-size: 11.5px; margin-bottom: 3px;">1. Subject</label>
                            <select name="subject_id" id="cnm-lesson-tax-subject" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 7px 10px; font-size: 12.5px;">
                                <option value="">-- Mapping pending --</option>
                                <?php foreach ($taxonomy['subjects'] as $sub): ?>
                                    <option value="<?php echo esc_attr($sub['subject_id']); ?>"><?php echo esc_html($sub['subject_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label style="display: block; color: #94a3b8; font-size: 11.5px; margin-bottom: 3px;">2. Chapter / Topic</label>
                            <select name="topic_id" id="cnm-lesson-tax-topic" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 7px 10px; font-size: 12.5px;">
                                <option value="">-- Mapping pending --</option>
                            </select>
                        </div>
                        <div>
                            <label style="display: block; color: #94a3b8; font-size: 11.5px; margin-bottom: 3px;">3. Subtopic</label>
                            <select name="sub_topic_id" id="cnm-lesson-tax-subtopic" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 7px 10px; font-size: 12.5px;">
                                <option value="">-- Mapping pending --</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Concept <-> Practice Linking Group -->
                <div style="background: rgba(59,130,246,0.04); border: 1px solid rgba(59,130,246,0.2); border-radius: 8px; padding: 14px 16px; margin-bottom: 16px;">
                    <div style="color: #60a5fa; font-size: 13px; font-weight: 700; margin-bottom: 8px;">Cross-Program Linking (Concept &harr; Practice)</div>
                    <div id="cnm-crosslink-container">
                        <label id="cnm-crosslink-label" style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 4px;">Link to Complementary Lesson</label>
                        <select name="linked_lesson_id" id="cnm-lesson-crosslink" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 8px 12px; font-size: 13px;">
                            <option value="">-- None (Standalone) --</option>
                            <?php foreach ($publishedLessons as $pl): ?>
                                <option value="<?php echo esc_attr($pl['id']); ?>" data-product="<?php echo esc_attr(strtolower($pl['product_code'])); ?>">
                                    [<?php echo esc_html(strtoupper($pl['product_code'])); ?>] <?php echo esc_html($pl['title']); ?> (<?php echo esc_html($pl['course_title']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- RECONNECT Contextual Learning Supplements (Visuals, Formula Chart, Handbook & PDF) -->
                <div style="background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; padding: 16px; margin-bottom: 18px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                        <span style="color: #F2B84B; font-size: 14px; font-weight: 700;">✨ RECONNECT Contextual Supplements (Visuals, Formula Chart, Handbook &amp; PDF)</span>
                        <span id="cnm-supplements-save-hint" style="font-size: 11.5px; color: #94a3b8;">Save lesson first to upload visuals, formula charts, or handbooks.</span>
                    </div>

                    <!-- 1. Concept Visuals / Diagrams -->
                    <div id="cnm-lesson-visuals-section" style="background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.07); border-radius: 6px; padding: 12px; margin-bottom: 12px;">
                        <div style="font-size: 12.5px; font-weight: 700; color: #e2e8f0; margin-bottom: 8px;">🖼 1. Concept Visuals &amp; Diagrams (.svg, .png, .jpg, .webp — max 10MB)</div>
                        <div id="cnm-attached-visuals-list" style="display: flex; flex-direction: column; gap: 6px; margin-bottom: 10px;"></div>
                        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; margin-bottom: 8px;">
                            <input type="text" id="cnm-visual-title" placeholder="Visual Title (e.g. Moment of Inertia Axis Diagram)" style="background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.18); border-radius: 4px; padding: 6px 8px; font-size: 12px;">
                            <input type="text" id="cnm-visual-label" placeholder="Badge Label (e.g. Axis & Mass Distribution)" style="background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.18); border-radius: 4px; padding: 6px 8px; font-size: 12px;">
                            <input type="text" id="cnm-visual-alt" placeholder="Accessible Alt Text *" style="background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.18); border-radius: 4px; padding: 6px 8px; font-size: 12px;">
                        </div>
                        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                            <input type="text" id="cnm-visual-caption" placeholder="Explanatory caption shown below diagram..." style="flex: 2; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.18); border-radius: 4px; padding: 6px 8px; font-size: 12px;">
                            <input type="file" id="cnm-upload-visual-file" accept=".svg,.png,.jpg,.jpeg,.webp,image/svg+xml,image/png,image/jpeg,image/webp" style="flex: 1; background: #0f141a; color: #94a3b8; border: 1px solid rgba(255,255,255,0.18); border-radius: 4px; padding: 4px 8px; font-size: 11.5px;">
                            <button type="button" id="cnm-btn-upload-visual" style="background: #F2B84B; color: #070E1B; border: none; font-weight: 700; padding: 6px 12px; border-radius: 4px; font-size: 12px; cursor: pointer;">+ Attach Visual</button>
                        </div>
                    </div>

                    <!-- 2. Formula Chart -->
                    <div id="cnm-lesson-formula-section" style="background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.07); border-radius: 6px; padding: 12px; margin-bottom: 12px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <span style="font-size: 12.5px; font-weight: 700; color: #e2e8f0;">📐 2. Formula Chart (Symbols, Units, Axis/Conditions &amp; Vector Notes)</span>
                            <div style="display: flex; gap: 6px;">
                                <button type="button" id="cnm-btn-save-formula-chart" style="background: rgba(52,211,153,0.18); color: #34d399; border: 1px solid rgba(52,211,153,0.35); font-weight: 700; padding: 4px 10px; border-radius: 4px; font-size: 11.5px; cursor: pointer;">Save Formula Chart</button>
                                <button type="button" id="cnm-btn-delete-formula-chart" style="display: none; background: rgba(239,68,68,0.15); color: #f87171; border: 1px solid rgba(239,68,68,0.3); padding: 4px 8px; border-radius: 4px; font-size: 11px; cursor: pointer;">Clear</button>
                            </div>
                        </div>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 8px;">
                            <input type="text" id="cnm-formula-chart-title" placeholder="Formula Chart Title (e.g. Rotational Inertia & Parallel-Axis Relations)" style="background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.18); border-radius: 4px; padding: 6px 8px; font-size: 12px;">
                            <input type="text" id="cnm-formula-chart-overview" placeholder="Axis & Reference Conditions (e.g. Rigid body about fixed axis OO')" style="background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.18); border-radius: 4px; padding: 6px 8px; font-size: 12px;">
                        </div>
                        <div class="cnm-vbuilder-head">
                            <span style="color: #94a3b8; font-size: 11px;">Visual Formula Builder (syncs automatically with JSON)</span>
                            <div style="display: flex; gap: 6px;">
                                <button type="button" id="cnm-btn-add-formula-row" class="cnm-vbuilder-add-btn">+ Add Formula Row</button>
                                <button type="button" id="cnm-btn-toggle-formula-json" class="cnm-vbuilder-toggle-btn">Toggle Raw JSON</button>
                            </div>
                        </div>
                        <div id="cnm-formula-visual-builder" class="cnm-vbuilder-list"></div>
                        <div id="cnm-formula-json-wrap" style="display: none;">
                            <label style="display: block; color: #94a3b8; font-size: 11px; margin-bottom: 3px;">Formula Entries (JSON array of <code>{"name","expression","units","conditions","symbols":[{"symbol","meaning","unit"}]}</code>)</label>
                            <textarea id="cnm-formula-chart-entries" rows="3" placeholder='[{"name":"Moment of Inertia (Discrete)","expression":"I = Σ m_i r_i²","units":"kg·m²","conditions":"r_i is perpendicular distance from rotation axis","symbols":[{"symbol":"I","meaning":"Moment of inertia","unit":"kg·m²"}]}]' style="width: 100%; box-sizing: border-box; background: #0f141a; color: #e2e8f0; border: 1px solid rgba(255,255,255,0.18); border-radius: 4px; padding: 6px 8px; font-size: 11.5px; font-family: monospace;"></textarea>
                        </div>
                    </div>

                    <!-- 3. Structured Handbook & Protected PDF Study Notes -->
                    <div id="cnm-lesson-handbook-section" style="background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.07); border-radius: 6px; padding: 12px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <span style="font-size: 12.5px; font-weight: 700; color: #e2e8f0;">📖 3. Concept Handbook &amp; Protected PDF Study Notes / Worksheet</span>
                            <div style="display: flex; gap: 6px;">
                                <button type="button" id="cnm-btn-save-handbook" style="background: rgba(56,189,248,0.18); color: #38bdf8; border: 1px solid rgba(56,189,248,0.35); font-weight: 700; padding: 4px 10px; border-radius: 4px; font-size: 11.5px; cursor: pointer;">Save Handbook Sections</button>
                                <button type="button" id="cnm-btn-delete-handbook" style="display: none; background: rgba(239,68,68,0.15); color: #f87171; border: 1px solid rgba(239,68,68,0.3); padding: 4px 8px; border-radius: 4px; font-size: 11px; cursor: pointer;">Clear</button>
                            </div>
                        </div>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 8px;">
                            <input type="text" id="cnm-handbook-title" placeholder="Handbook Title (e.g. Rotational Motion Concept Handbook)" style="background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.18); border-radius: 4px; padding: 6px 8px; font-size: 12px;">
                            <input type="text" id="cnm-handbook-summary" placeholder="Handbook Subtitle / Reading Guide" style="background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.18); border-radius: 4px; padding: 6px 8px; font-size: 12px;">
                        </div>
                        <div class="cnm-vbuilder-head">
                            <span style="color: #94a3b8; font-size: 11px;">Visual Handbook Builder (syncs automatically with JSON)</span>
                            <div style="display: flex; gap: 6px;">
                                <button type="button" id="cnm-btn-add-handbook-row" class="cnm-vbuilder-add-btn">+ Add Handbook Section</button>
                                <button type="button" id="cnm-btn-toggle-handbook-json" class="cnm-vbuilder-toggle-btn">Toggle Raw JSON</button>
                            </div>
                        </div>
                        <div id="cnm-handbook-visual-builder" class="cnm-vbuilder-list"></div>
                        <div id="cnm-handbook-json-wrap" style="display: none; margin-bottom: 10px;">
                            <label style="display: block; color: #94a3b8; font-size: 11px; margin-bottom: 3px;">Handbook Sections (JSON array of <code>{"id","title","content","key_takeaway","formula_note"}</code>)</label>
                            <textarea id="cnm-handbook-sections" rows="3" placeholder='[{"id":"sec-1","title":"1. Physical Meaning of Moment of Inertia","content":"Moment of inertia measures rotational inertia about a chosen axis.","key_takeaway":"Same mass further from the axis increases I quadratically (r²).","formula_note":"I = Σ m_i r_i²"}]' style="width: 100%; box-sizing: border-box; background: #0f141a; color: #e2e8f0; border: 1px solid rgba(255,255,255,0.18); border-radius: 4px; padding: 6px 8px; font-size: 11.5px; font-family: monospace;"></textarea>
                        </div>

                        <!-- Existing Attached PDF Card -->
                        <div id="cnm-attached-resource-box" style="display: none; background: #0f141a; border: 1px solid rgba(255,255,255,0.1); border-radius: 6px; padding: 10px 14px; margin-bottom: 10px; justify-content: space-between; align-items: center;">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <span style="font-size: 18px;">📄</span>
                                <div>
                                    <div id="cnm-attached-resource-title" style="color: #fff; font-weight: 600; font-size: 13px;"></div>
                                    <div id="cnm-attached-resource-meta" style="color: #64748b; font-size: 11.5px;"></div>
                                </div>
                            </div>
                            <div style="display: flex; gap: 8px;">
                                <a id="cnm-attached-resource-view" href="#" target="_blank" style="background: rgba(255,255,255,0.08); color: #cbd5e1; border: 1px solid rgba(255,255,255,0.15); padding: 4px 10px; border-radius: 4px; font-size: 11.5px; text-decoration: none;">View PDF</a>
                                <button type="button" id="cnm-btn-delete-resource" style="background: rgba(239,68,68,0.15); color: #f87171; border: 1px solid rgba(239,68,68,0.3); padding: 4px 10px; border-radius: 4px; font-size: 11.5px; cursor: pointer;">Remove PDF</button>
                            </div>
                        </div>

                        <!-- Upload Form Controls -->
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                            <div>
                                <label style="display: block; color: #94a3b8; font-size: 11.5px; margin-bottom: 3px;">Optional Companion PDF Title</label>
                                <input type="text" id="cnm-upload-resource-title" placeholder="e.g. Rotational Motion Printable Handbook PDF" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 6px 10px; font-size: 12px;">
                            </div>
                            <div>
                                <label style="display: block; color: #94a3b8; font-size: 11.5px; margin-bottom: 3px;">Select PDF File (.pdf only, max 25MB)</label>
                                <input type="file" id="cnm-upload-resource-file" accept="application/pdf,.pdf" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #94a3b8; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 5px 10px; font-size: 11.5px;">
                            </div>
                        </div>
                        <div id="cnm-upload-progress-text" style="display: none; color: #3b82f6; font-size: 12px; margin-top: 8px;">Uploading protected PDF...</div>
                    </div>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 16px; flex-wrap: wrap;">
                    <div style="font-size: 12px; color: #94a3b8;">
                        Drafts save even when taxonomy or video is pending. Publishing enforces media &amp; taxonomy readiness.
                    </div>
                    <div style="display: flex; gap: 10px;">
                        <button type="button" id="cnm-btn-cancel-lesson" style="background: transparent; color: #94a3b8; border: 1px solid rgba(255,255,255,0.2); padding: 9px 18px; border-radius: 5px; cursor: pointer; font-size: 13.5px;">Cancel</button>
                        <button type="submit" id="cnm-btn-save-lesson-submit" style="background: #F2B84B; color: #070E1B; border: none; font-weight: 700; padding: 9px 24px; border-radius: 5px; cursor: pointer; font-size: 13.5px;">Save Lesson</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Checkpoint Modal (Manage Lesson Checkpoint) -->
    <div id="cnm-checkpoint-modal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.85); z-index: 10000; overflow-y: auto; padding: 30px 20px; box-sizing: border-box;">
        <div style="max-width: 860px; margin: 0 auto; background: #161c24; border: 1px solid rgba(214,175,54,0.4); border-radius: 12px; padding: 28px; box-shadow: 0 10px 40px rgba(0,0,0,0.6);">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 16px;">
                <div>
                    <h3 id="cnm-chk-modal-heading" style="margin: 0 0 6px 0; color: #fff; font-size: 19px; font-weight: 700;">Manage Learning Checkpoint</h3>
                    <div id="cnm-chk-lesson-subtitle" style="color: #94a3b8; font-size: 13px;">Lesson: <strong id="cnm-chk-lesson-title-display" style="color: #D6AF36;"></strong></div>
                </div>
                <button type="button" id="cnm-btn-close-checkpoint-modal" style="background: transparent; border: none; color: #94a3b8; font-size: 24px; cursor: pointer;">&times;</button>
            </div>

            <div id="cnm-chk-alert-error" style="display: none; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.3); color: #f87171; border-radius: 6px; padding: 12px; font-size: 13px; margin-bottom: 16px;"></div>
            <div id="cnm-chk-alert-success" style="display: none; background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.3); color: #34d399; border-radius: 6px; padding: 12px; font-size: 13px; margin-bottom: 16px;"></div>

            <form id="cnm-checkpoint-form">
                <input type="hidden" id="cnm-chk-lesson-id" value="">
                <input type="hidden" id="cnm-chk-id" value="">

                <div style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 14px; margin-bottom: 20px;">
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Checkpoint Title *</label>
                        <input type="text" id="cnm-chk-title" required placeholder="e.g. Real Gas Equations Concept Checkpoint" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13px;">
                    </div>
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Passing Score (%)</label>
                        <input type="number" id="cnm-chk-passing-percentage" value="70" min="0" max="100" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13px;">
                    </div>
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Status</label>
                        <div id="cnm-chk-status-badge" style="padding: 9px 12px; background: rgba(255,255,255,0.05); border-radius: 5px; font-size: 12.5px; font-weight: 700; color: #94a3b8; text-align: center;">Draft</div>
                    </div>
                </div>

                <!-- Questions Container -->
                <div style="margin-bottom: 24px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                        <h4 style="margin: 0; color: #D6AF36; font-size: 15px; font-weight: 700;">Multiple-Choice Questions</h4>
                        <button type="button" id="cnm-btn-add-checkpoint-question" style="background: rgba(214,175,54,0.15); color: #D6AF36; border: 1px solid rgba(214,175,54,0.3); padding: 6px 14px; border-radius: 5px; font-size: 12.5px; font-weight: 600; cursor: pointer;">
                            + Add Question
                        </button>
                    </div>

                    <div id="cnm-chk-questions-list" style="display: flex; flex-direction: column; gap: 16px;">
                        <!-- Dynamic Question Cards rendered here -->
                    </div>
                </div>

                <!-- Action Footer Controls -->
                <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 18px; flex-wrap: wrap; gap: 12px;">
                    <div style="display: flex; gap: 10px;">
                        <button type="button" id="cnm-btn-publish-checkpoint-submit" style="background: #10b981; color: #fff; border: none; font-weight: 700; padding: 9px 18px; border-radius: 5px; cursor: pointer; font-size: 13px;">
                            ● Publish Checkpoint
                        </button>
                        <button type="button" id="cnm-btn-unpublish-checkpoint-submit" style="display: none; background: rgba(239,68,68,0.15); color: #f87171; border: 1px solid rgba(239,68,68,0.3); font-weight: 600; padding: 9px 18px; border-radius: 5px; cursor: pointer; font-size: 13px;">
                            ○ Revert to Draft
                        </button>
                    </div>
                    <div style="display: flex; gap: 10px;">
                        <button type="button" id="cnm-btn-cancel-checkpoint" style="background: transparent; color: #94a3b8; border: 1px solid rgba(255,255,255,0.2); padding: 9px 18px; border-radius: 5px; cursor: pointer; font-size: 13px;">Cancel</button>
                        <button type="submit" id="cnm-btn-save-checkpoint-submit" style="background: #D6AF36; color: #000; border: none; font-weight: 700; padding: 9px 24px; border-radius: 5px; cursor: pointer; font-size: 13.5px;">Save Checkpoint</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Sticky Command Toolbar: Program Pills, Live Search, Subject/Readiness Filters & Fixture Switch -->
    <div class="cnm-adm-toolbar" id="cnm-curriculum-toolbar">
        <div class="cnm-adm-toolbar-row">
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <?php
                $realTotal = (int) $stats['real_courses_count'];
                $allTotal = count($courses);
                ?>
                <button type="button" class="cnm-filter-pill active" data-filter="all" data-label="All Programs" data-real-count="<?php echo $realTotal; ?>" data-all-count="<?php echo $allTotal; ?>" style="background: #D6AF36; color: #000; border: none; padding: 6px 14px; border-radius: 20px; font-size: 12.5px; font-weight: 700; cursor: pointer;">
                    All Programs (<?php echo $realTotal; ?>)
                </button>
                <?php
                $programs = [
                    'reconnect' => 'RECONNECT (Theory)',
                    'reinforce' => 'REINFORCE (Practice)',
                    'refocus'   => 'REFOCUS',
                    'rewire'    => 'REWIRE',
                    'rise'      => 'RISE',
                    'full_cnm'  => 'Full CNM',
                ];
                foreach ($programs as $code => $label):
                    $realCount = (int) ($stats['program_real_counts'][$code] ?? 0);
                    $allCount = (int) ($stats['program_all_counts'][$code] ?? 0);
                ?>
                    <button type="button" class="cnm-filter-pill<?php echo $realCount === 0 ? ' is-zero' : ''; ?>" data-filter="<?php echo esc_attr($code); ?>" data-label="<?php echo esc_attr($label); ?>" data-real-count="<?php echo $realCount; ?>" data-all-count="<?php echo $allCount; ?>" style="background: rgba(255,255,255,0.06); color: #cbd5e1; border: 1px solid rgba(255,255,255,0.12); padding: 6px 14px; border-radius: 20px; font-size: 12.5px; font-weight: 600; cursor: pointer;">
                        <?php echo esc_html($label); ?> (<?php echo $realCount; ?>)
                    </button>
                <?php endforeach; ?>
            </div>
            <span id="cnm-curriculum-results-count" class="cnm-adm-results-meta" aria-live="polite">
                Showing <?php echo $realTotal; ?> of <?php echo $realTotal; ?> courses
            </span>
        </div>

        <div class="cnm-adm-toolbar-row">
            <div class="cnm-adm-search-wrap">
                <span class="cnm-adm-search-icon" aria-hidden="true">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </span>
                <input type="search" id="cnm-curriculum-search" class="cnm-adm-search-input" placeholder="Search course, chapter, lesson, or #ID..." aria-label="Search curriculum">
            </div>
            <select id="cnm-curriculum-subject-filter" class="cnm-adm-select" aria-label="Filter by subject">
                <option value="all">All Subjects</option>
                <option value="physics">Physics</option>
                <option value="chemistry">Chemistry</option>
                <option value="mathematics">Mathematics</option>
                <option value="biology">Biology</option>
                <option value="mapping_pending">Mapping Pending</option>
            </select>
            <select id="cnm-curriculum-readiness-filter" class="cnm-adm-select" aria-label="Filter by readiness">
                <option value="all">All Readiness</option>
                <option value="published">Published</option>
                <option value="draft">Draft</option>
                <option value="video_pending">Video Pending</option>
                <option value="mapping_pending">Mapping Pending</option>
                <option value="unsectioned">Unsectioned Lessons</option>
            </select>
            <label class="cnm-adm-fixture-toggle" title="Toggle internal automated test fixtures">
                <input type="checkbox" id="cnm-toggle-show-fixtures">
                <span>Show Test Fixtures (<?php echo (int) $stats['fixture_courses_count']; ?>)</span>
            </label>
            <button type="button" id="cnm-btn-expand-all" class="cnm-adm-toolbar-btn">Expand All</button>
            <button type="button" id="cnm-btn-collapse-all" class="cnm-adm-toolbar-btn">Collapse All</button>
        </div>
    </div>

    <?php
    $splitDemoTag = static function (string $rawTitle): array {
        $isDemo = (bool) preg_match('/\s*\[Founder\s+Demo\]\s*$/i', $rawTitle);
        $clean = trim((string) preg_replace('/\s*\[Founder\s+Demo\]\s*$/i', '', $rawTitle));
        return ['title' => $clean !== '' ? $clean : $rawTitle, 'is_demo' => $isDemo];
    };

    $adminSvgIcon = static function (string $name, int $size = 13): string {
        $s = max(10, min(20, $size));
        $base = 'width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" style="flex-shrink:0;"';
        return match ($name) {
            'folder' => '<svg ' . $base . '><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>',
            'book-open' => '<svg ' . $base . '><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>',
            'play-circle' => '<svg ' . $base . '><circle cx="12" cy="12" r="10"/><polygon points="10 8 16 12 10 16 10 8"/></svg>',
            'alert-triangle' => '<svg ' . $base . '><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
            'image' => '<svg ' . $base . '><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
            'sliders' => '<svg ' . $base . '><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>',
            'book' => '<svg ' . $base . '><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
            'file-text' => '<svg ' . $base . '><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
            'link-2' => '<svg ' . $base . '><path d="M15 7h3a5 5 0 0 1 5 5 5 5 0 0 1-5 5h-3m-6 0H6a5 5 0 0 1-5-5 5 5 0 0 1 5-5h3"/><line x1="8" y1="12" x2="16" y2="12"/></svg>',
            'trash-2' => '<svg ' . $base . '><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>',
            default => '',
        };
    };

    $renderAdminLessonRow = static function (array $les, array $c) use ($formatAdminDuration, $splitDemoTag, $adminSvgIcon): void {
        $isLesPublished = ($les['status'] ?? 'draft') === 'published';
        $hasPdf = !empty($les['has_resource']);
        $hasCaptions = !empty($les['has_captions']);
        $visualsCount = (int) ($les['visuals_count'] ?? 0);
        $hasFormulaChart = !empty($les['has_formula_chart']);
        $hasHandbook = !empty($les['has_handbook']);
        $mediaAvailable = !empty($les['media_exists']) || !empty($les['media_available']);
        $pCodeLower = strtolower((string) ($c['product_code'] ?? ''));
        $isReconnectCourse = ($pCodeLower === 'reconnect');
        $lesTitleSplit = $splitDemoTag((string) ($les['title'] ?? ''));
        ?>
        <div class="cnm-lesson-row" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-lesson-status="<?php echo esc_attr($les['status'] ?? 'draft'); ?>" style="display: flex; justify-content: space-between; align-items: center; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.05); border-radius: 6px; padding: 10px 14px; flex-wrap: wrap; gap: 10px;">
            <div style="min-width: 0; flex: 1 1 320px;">
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <span class="cnm-lesson-order-pill" title="<?php echo esc_attr('Lesson sort order: ' . ($les['sort_order'] ?? 0)); ?>">#<?php echo esc_html($les['sort_order'] ?? 0); ?></span>
                    <strong style="color: #fff; font-size: 14px;"><?php echo esc_html($lesTitleSplit['title']); ?></strong>
                    <?php if ($lesTitleSplit['is_demo']): ?>
                        <span class="cnm-badge-demo">FOUNDER DEMO</span>
                    <?php endif; ?>
                    <span class="cnm-adm-tabular" style="color: #64748b; font-size: 12px;">(<?php echo esc_html($formatAdminDuration((int) ($les['duration_seconds'] ?? 0))); ?>)</span>
                    <?php if ($mediaAvailable): ?>
                        <span class="cnm-adm-inline-badge" style="font-size: 10.5px; background: rgba(16,185,129,0.12); color: #34d399; border: 1px solid rgba(16,185,129,0.28); padding: 2px 6px; border-radius: 4px; font-weight: 600;"><?php echo $adminSvgIcon('play-circle', 12); ?><span><?php echo esc_html($les['media_reference']); ?></span></span>
                    <?php else: ?>
                        <span class="cnm-adm-inline-badge" style="font-size: 10.5px; background: rgba(239,68,68,0.15); color: #f87171; border: 1px solid rgba(239,68,68,0.3); padding: 2px 6px; border-radius: 4px; font-weight: 600;"><?php echo $adminSvgIcon('alert-triangle', 12); ?><span>Video pending</span></span>
                    <?php endif; ?>
                    <?php if ($hasCaptions): ?>
                        <span class="cnm-adm-inline-badge" style="font-size: 10.5px; background: rgba(56,189,248,0.15); color: #38bdf8; border: 1px solid rgba(56,189,248,0.3); padding: 2px 6px; border-radius: 4px; font-weight: 600;">CC .vtt</span>
                    <?php endif; ?>
                    <?php if ($visualsCount > 0): ?>
                        <span class="cnm-adm-inline-badge" style="font-size: 10.5px; background: rgba(242,184,75,0.15); color: #F2B84B; border: 1px solid rgba(242,184,75,0.3); padding: 2px 6px; border-radius: 4px; font-weight: 600;"><?php echo $adminSvgIcon('image', 12); ?><span><?php echo $visualsCount; ?> Visual<?php echo $visualsCount > 1 ? 's' : ''; ?></span></span>
                    <?php endif; ?>
                    <?php if ($hasFormulaChart): ?>
                        <span class="cnm-adm-inline-badge" style="font-size: 10.5px; background: rgba(168,85,247,0.15); color: #c084fc; border: 1px solid rgba(168,85,247,0.3); padding: 2px 6px; border-radius: 4px; font-weight: 600;"><?php echo $adminSvgIcon('sliders', 12); ?><span>Formula Chart</span></span>
                    <?php endif; ?>
                    <?php if ($hasHandbook): ?>
                        <span class="cnm-adm-inline-badge" style="font-size: 10.5px; background: rgba(59,130,246,0.15); color: #60a5fa; border: 1px solid rgba(59,130,246,0.3); padding: 2px 6px; border-radius: 4px; font-weight: 600;"><?php echo $adminSvgIcon('book', 12); ?><span>Handbook</span></span>
                    <?php endif; ?>
                    <?php if ($hasPdf): ?>
                        <span class="cnm-adm-inline-badge" style="font-size: 10.5px; background: rgba(59,130,246,0.15); color: #60a5fa; border: 1px solid rgba(59,130,246,0.3); padding: 2px 6px; border-radius: 4px; font-weight: 600;">
                            <?php echo $adminSvgIcon('file-text', 12); ?><span><?php echo esc_html($les['resource_title'] ?: 'PDF Notes'); ?></span>
                        </span>
                    <?php endif; ?>
                </div>

                <!-- Taxonomy Breadcrumb & Crosslink -->
                <div style="font-size: 12px; color: #94a3b8; margin-top: 4px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <?php
                    $lesSubjName = trim((string) ($les['subject_name'] ?? ''));
                    $lesTopicName = trim((string) ($les['topic_name'] ?? ''));
                    $lesSubTopicName = trim((string) ($les['sub_topic_name'] ?? ''));
                    $taxParts = array_values(array_filter([$lesSubjName, $lesTopicName, $lesSubTopicName]));
                    ?>
                    <?php if (!empty($taxParts)): ?>
                        <span class="cnm-adm-inline-badge" style="color: #9FB0C7;"><?php echo $adminSvgIcon('book-open', 12); ?><span><?php
                            $lastIdx = count($taxParts) - 1;
                            foreach ($taxParts as $tIdx => $tPart) {
                                if ($tIdx > 0) {
                                    echo ' &rsaquo; ';
                                }
                                if ($tIdx === $lastIdx && $lastIdx > 0) {
                                    echo '<strong>' . esc_html($tPart) . '</strong>';
                                } else {
                                    echo esc_html($tPart);
                                }
                            }
                        ?></span></span>
                        <?php if ($lesSubjName !== '' && $lesTopicName === ''): ?>
                            <span class="cnm-topic-pending-hint">&middot; Topic pending</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span style="color: #fbbf24; font-weight: 600;">Mapping pending</span>
                    <?php endif; ?>

                    <?php if (!empty($les['linked_practice_lesson_id'])): ?>
                        <span class="cnm-adm-inline-badge" style="color: #60a5fa;">&bull; <?php echo $adminSvgIcon('link-2', 12); ?><span>Linked Practice: Lesson #<?php echo esc_html($les['linked_practice_lesson_id']); ?></span></span>
                    <?php endif; ?>
                    <?php if (!empty($les['linked_concept_lesson_id'])): ?>
                        <span class="cnm-adm-inline-badge" style="color: #D6AF36;">&bull; <?php echo $adminSvgIcon('link-2', 12); ?><span>Linked Concept: Lesson #<?php echo esc_html($les['linked_concept_lesson_id']); ?></span></span>
                    <?php endif; ?>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                <?php if ($isReconnectCourse): ?>
                    <a href="<?php echo esc_url(site_url('/admin/reconnect-authoring?lesson_id=' . (int) $les['id'])); ?>" class="cnm-studio-bridge-link">
                        7-Tab Studio &nearr;
                    </a>
                <?php endif; ?>
                <button type="button" class="cnm-toggle-lesson-status-btn" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-current-status="<?php echo esc_attr($les['status'] ?? 'draft'); ?>" style="background: <?php echo $isLesPublished ? 'rgba(16,185,129,0.14)' : 'rgba(148,163,184,0.12)'; ?>; color: <?php echo $isLesPublished ? '#34d399' : '#cbd5e1'; ?>; border: 1px solid <?php echo $isLesPublished ? 'rgba(16,185,129,0.32)' : 'rgba(148,163,184,0.28)'; ?>; font-size: 11px; font-weight: 700; padding: 4px 9px; border-radius: 5px; cursor: pointer;">
                    <?php echo $isLesPublished ? '● Published' : '○ Draft'; ?>
                </button>
                <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $les['id'] . '?preview=1')); ?>" target="_blank" class="cnm-adm-btn-ghost">
                    Preview
                </a>
                <button type="button" class="cnm-btn-edit-lesson cnm-adm-btn-ghost" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-course-id="<?php echo esc_attr($c['id']); ?>" data-product-code="<?php echo esc_attr($pCodeLower); ?>">
                    Edit &amp; Supplements
                </button>
                <button type="button" class="cnm-btn-manage-checkpoint cnm-adm-btn-ghost" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-lesson-title="<?php echo esc_attr($les['title']); ?>">Checkpoint</button>
                <button type="button" class="cnm-btn-delete-lesson cnm-adm-btn-danger-quiet" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-lesson-title="<?php echo esc_attr($les['title']); ?>" aria-label="Delete Lesson">
                    <?php echo $adminSvgIcon('trash-2', 13); ?>
                </button>
            </div>
        </div>
        <?php
    };
    ?>

    <!-- Course Tree List -->
    <div id="cnm-courses-admin-list" style="display: flex; flex-direction: column; gap: 16px;">
        <?php if (empty($courses)): ?>
            <div style="background: #161c24; border: 1px dashed rgba(255,255,255,0.15); border-radius: 10px; padding: 40px; text-align: center; color: #94a3b8;">
                <p style="margin: 0 0 8px 0; font-size: 17px; color: #fff; font-weight: 700;">No courses created yet.</p>
                <p style="margin: 0; font-size: 13.5px;">Click "+ Create Course" above to build the curriculum hierarchy.</p>
            </div>
        <?php else: ?>
            <?php
            $nonFixtureRank = 0;
            foreach ($courses as $c):
                $isFixture = $isCourseFixtureFallback($c);
                if (!$isFixture) {
                    $nonFixtureRank++;
                }
                $isDefaultExpanded = (!$isFixture && $nonFixtureRank <= 3);
                $isPublished = ($c['status'] ?? 'draft') === 'published';
                $sections = $c['sections'] ?? [];
                $unsectioned = $c['unsectioned_lessons'] ?? [];
                $totalLessons = 0;
                $readyLessons = 0;
                $videoPendingCount = 0;
                $mappingPendingLessons = 0;
                $searchTokens = ['#' . $c['id'], (string) ($c['title'] ?? ''), (string) ($c['product_code'] ?? '')];

                foreach ($sections as $s) {
                    $searchTokens[] = (string) ($s['title'] ?? '');
                    foreach ($s['lessons'] ?? [] as $sl) {
                        $totalLessons++;
                        $searchTokens[] = '#' . ($sl['id'] ?? '');
                        $searchTokens[] = (string) ($sl['title'] ?? '');
                        $hasMedia = !empty($sl['media_exists']) || !empty($sl['media_available']);
                        $hasTax = !empty($sl['subject_name']);
                        if (!$hasMedia) $videoPendingCount++;
                        if (!$hasTax) $mappingPendingLessons++;
                        if ($hasMedia && $hasTax) $readyLessons++;
                    }
                }
                foreach ($unsectioned as $ul) {
                    $totalLessons++;
                    $searchTokens[] = '#' . ($ul['id'] ?? '');
                    $searchTokens[] = (string) ($ul['title'] ?? '');
                    $hasMedia = !empty($ul['media_exists']) || !empty($ul['media_available']);
                    $hasTax = !empty($ul['subject_name']);
                    if (!$hasMedia) $videoPendingCount++;
                    if (!$hasTax) $mappingPendingLessons++;
                    if ($hasMedia && $hasTax) $readyLessons++;
                }

                $readyLessons = isset($c['ready_lessons_count']) ? (int) $c['ready_lessons_count'] : $readyLessons;
                $videoPendingCount = isset($c['video_pending_count']) ? (int) $c['video_pending_count'] : $videoPendingCount;
                $mappingPendingLessons = isset($c['mapping_pending_lessons_count']) ? (int) $c['mapping_pending_lessons_count'] : $mappingPendingLessons;
                $unsectionedCount = count($unsectioned);

                $courseMeta = $c['course_meta'] ?? ($c['meta'] ?? []);
                $rawExamStream = trim((string) ($courseMeta['exam_stream'] ?? ($c['exam_stream'] ?? '')));
                if ($rawExamStream === '') {
                    $titleSlugHay = (string) ($c['title'] ?? '') . ' ' . (string) ($c['slug'] ?? '');
                    $hasNeetHint = (bool) preg_match('/\bneet\b/i', $titleSlugHay);
                    $hasJeeHint = (bool) preg_match('/\bjee\b/i', $titleSlugHay);
                    if ($hasNeetHint && !$hasJeeHint) {
                        $examStream = 'NEET';
                    } elseif ($hasJeeHint && !$hasNeetHint) {
                        $examStream = 'JEE';
                    } else {
                        $examStream = 'NEET & JEE';
                    }
                } else {
                    $examStream = $rawExamStream;
                }
                $rawClassLevel = trim((string) ($courseMeta['class_level'] ?? ($c['class_level'] ?? '')));
                $classLevelDisplay = '';
                if ($rawClassLevel !== '') {
                    $classLevelDisplay = preg_match('/^class\b/i', $rawClassLevel) ? $rawClassLevel : ('Class ' . $rawClassLevel);
                }
                $streamBadgeText = $classLevelDisplay !== '' ? ($examStream . ' · ' . $classLevelDisplay) : $examStream;

                $courseSubjectName = trim((string) ($c['subject_name'] ?? ''));
                if ($courseSubjectName === '' && !empty($sections)) {
                    $secSubjs = array_unique(array_filter(array_map(static fn($s) => trim((string) ($s['subject_name'] ?? '')), $sections)));
                    if (count($secSubjs) === 1) {
                        $courseSubjectName = reset($secSubjs);
                    }
                }
                $courseTaxStatus = ($c['taxonomy_status'] ?? ($courseMeta['taxonomy_status'] ?? '')) ?: ($courseSubjectName !== '' ? 'mapped' : 'mapping_pending');
                $readinessClass = $totalLessons === 0
                    ? ($isPublished ? 'is-empty-published' : 'is-empty')
                    : ($readyLessons >= $totalLessons ? '' : 'is-partial');
                $readinessLabel = $totalLessons === 0
                    ? ($isPublished ? 'Empty · 0 Lessons' : '0 Lessons')
                    : ((int) $readyLessons . '/' . (int) $totalLessons . ' Ready');
                $searchHaystack = strtolower(implode(' ', $searchTokens));
                $courseTitleSplit = $splitDemoTag((string) ($c['title'] ?? ''));
                $secCountNum = count($sections);
            ?>
                <div class="cnm-course-admin-row"
                     data-course-id="<?php echo esc_attr($c['id']); ?>"
                     data-product="<?php echo esc_attr(strtolower($c['product_code'] ?? '')); ?>"
                     data-is-fixture="<?php echo $isFixture ? '1' : '0'; ?>"
                     data-status="<?php echo esc_attr($c['status'] ?? 'draft'); ?>"
                     data-subject="<?php echo esc_attr($courseSubjectName !== '' ? strtolower($courseSubjectName) : 'mapping_pending'); ?>"
                     data-tax-status="<?php echo esc_attr($courseTaxStatus); ?>"
                     data-video-pending="<?php echo $videoPendingCount > 0 ? '1' : '0'; ?>"
                     data-mapping-pending="<?php echo ($courseTaxStatus !== 'mapped' || $mappingPendingLessons > 0) ? '1' : '0'; ?>"
                     data-unsectioned="<?php echo $unsectionedCount > 0 ? '1' : '0'; ?>"
                     data-search="<?php echo esc_attr($searchHaystack); ?>"
                     style="<?php echo $isFixture ? 'display: none;' : ''; ?>">
                    <!-- Course Header Bar (Deterministic 2-Line Stack) -->
                    <div class="cnm-course-header-bar">
                        <div class="cnm-course-header-left">
                            <button type="button"
                                    class="cnm-course-accordion-btn"
                                    data-course-id="<?php echo esc_attr($c['id']); ?>"
                                    aria-expanded="<?php echo $isDefaultExpanded ? 'true' : 'false'; ?>"
                                    aria-label="Toggle chapters for <?php echo esc_attr($c['title']); ?>">
                                <svg class="cnm-course-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
                            </button>
                            <div class="cnm-course-title-stack">
                                <div class="cnm-course-title-row">
                                    <span style="font-weight: 700; font-size: 16px; color: #F4F7FC; line-height: 1.3;">
                                        <?php echo esc_html($courseTitleSplit['title']); ?>
                                    </span>
                                    <?php if ($courseTitleSplit['is_demo']): ?>
                                        <span class="cnm-badge-demo">FOUNDER DEMO</span>
                                    <?php endif; ?>
                                    <?php if ($isFixture): ?>
                                        <span class="cnm-badge-fixture">[TEST FIXTURE]</span>
                                    <?php endif; ?>
                                </div>
                                <div class="cnm-course-meta-row">
                                    <span style="font-size: 10.5px; font-weight: 800; padding: 2px 7px; border-radius: 4px; background: rgba(214,175,54,0.14); color: #F2B84B; border: 1px solid rgba(214,175,54,0.3); text-transform: uppercase;">
                                        <?php echo esc_html($c['product_code'] ?? 'GENERAL'); ?>
                                    </span>
                                    <span style="font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 4px; background: rgba(56,189,248,0.10); color: #7DD3FC; border: 1px solid rgba(56,189,248,0.24);">
                                        <?php echo esc_html($streamBadgeText); ?>
                                    </span>
                                    <span class="cnm-adm-tabular" style="font-size: 12px; color: #8A99AD;">
                                        #<?php echo esc_html($c['id']); ?> &middot; <?php echo $secCountNum; ?> <?php echo $secCountNum === 1 ? 'Chapter' : 'Chapters'; ?> &middot; <?php echo $totalLessons; ?> <?php echo $totalLessons === 1 ? 'Lesson' : 'Lessons'; ?>
                                    </span>
                                    <span class="cnm-readiness-pill <?php echo esc_attr($readinessClass); ?>">
                                        <?php echo esc_html($readinessLabel); ?>
                                    </span>
                                    <?php if ($courseTaxStatus === 'mapped' && $courseSubjectName !== ''): ?>
                                        <span class="cnm-badge-mapped">Mapped: <?php echo esc_html($courseSubjectName); ?></span>
                                    <?php else: ?>
                                        <span class="cnm-badge-pending">Mapping pending</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div style="display: flex; align-items: center; gap: 7px; flex-wrap: wrap;">
                            <button type="button" class="cnm-toggle-course-status-btn" data-course-id="<?php echo esc_attr($c['id']); ?>" data-current-status="<?php echo esc_attr($c['status'] ?? 'draft'); ?>" style="background: <?php echo $isPublished ? 'rgba(16,185,129,0.14)' : 'rgba(148,163,184,0.12)'; ?>; color: <?php echo $isPublished ? '#34d399' : '#cbd5e1'; ?>; border: 1px solid <?php echo $isPublished ? 'rgba(16,185,129,0.32)' : 'rgba(148,163,184,0.28)'; ?>; font-size: 11.5px; font-weight: 700; padding: 5px 11px; border-radius: 5px; cursor: pointer;">
                                <?php echo $isPublished ? '● Published' : '○ Draft'; ?>
                            </button>
                            <button type="button" class="cnm-btn-add-section cnm-adm-btn-gold-outline" data-course-id="<?php echo esc_attr($c['id']); ?>" data-course-title="<?php echo esc_attr($c['title']); ?>">
                                + Add Chapter
                            </button>
                            <a href="<?php echo esc_url(site_url('/dashboard/courses/view/' . $c['id'] . '?preview=1')); ?>" target="_blank" class="cnm-adm-btn-ghost">
                                Preview Map
                            </a>
                            <button type="button" class="cnm-btn-edit-course cnm-adm-btn-ghost" data-course-id="<?php echo esc_attr($c['id']); ?>">
                                Edit Course
                            </button>
                            <button type="button" class="cnm-btn-delete-course cnm-adm-btn-danger-quiet" data-course-id="<?php echo esc_attr($c['id']); ?>" data-course-title="<?php echo esc_attr($c['title']); ?>" aria-label="Delete Course">
                                <?php echo $adminSvgIcon('trash-2', 13); ?>
                            </button>
                        </div>
                    </div>

                    <!-- Course Sections & Lessons Content -->
                    <div class="cnm-course-body<?php echo $isDefaultExpanded ? '' : ' is-collapsed'; ?>">
                        <?php if (empty($sections) && empty($unsectioned)): ?>
                            <div class="cnm-empty-course-bar">
                                <span style="color: #9FB0C7; font-size: 13px;">No chapters or lessons created in this course yet.</span>
                                <button type="button" class="cnm-btn-empty-add-section cnm-adm-btn-gold-outline" data-course-id="<?php echo esc_attr($c['id']); ?>" data-course-title="<?php echo esc_attr($c['title']); ?>">
                                    + Add First Chapter
                                </button>
                            </div>
                        <?php else: ?>
                            <div style="display: flex; flex-direction: column; gap: 14px;">
                                <?php foreach ($sections as $sec):
                                    $lessons = $sec['lessons'] ?? [];
                                    $secLesCount = count($lessons);
                                    $secMeta = $sec['section_meta'] ?? ($sec['meta'] ?? []);
                                    $secTaxStatus = $secMeta['taxonomy_status'] ?? ($sec['taxonomy_status'] ?? 'mapping_pending');
                                    $secChapterKey = trim((string) ($secMeta['chapter_key'] ?? ($sec['chapter_key'] ?? '')));
                                    $secTopicName = trim((string) ($sec['topic_name'] ?? ''));
                                    $secSubjectName = trim((string) ($sec['subject_name'] ?? ''));
                                    $secPrereqNote = $secMeta['prerequisite_note'] ?? ($sec['prerequisite_note'] ?? '');
                                    $secMappedLabel = $secTopicName !== '' ? $secTopicName : $secChapterKey;
                                ?>
                                    <div class="cnm-section-card" data-section-id="<?php echo esc_attr($sec['id']); ?>" style="background: #0B1220; border: 1px solid rgba(255,255,255,0.07); border-radius: 8px; padding: 14px 18px;">
                                        <!-- Section Header -->
                                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                                <span style="color: #F2B84B; display: inline-flex; align-items: center;"><?php echo $adminSvgIcon('folder', 14); ?></span>
                                                <span style="color: #e2e8f0; font-weight: 700; font-size: 14.5px;">
                                                    <?php echo esc_html($sec['title']); ?>
                                                </span>
                                                <span class="cnm-adm-tabular" style="color: #8A99AD; font-size: 12px;">
                                                    (Order: <?php echo esc_html($sec['sort_order'] ?? 0); ?> &bull; <?php echo $secLesCount; ?> <?php echo $secLesCount === 1 ? 'Lesson' : 'Lessons'; ?>)
                                                </span>
                                                <?php if ($secTaxStatus === 'mapped' && $secMappedLabel !== ''): ?>
                                                    <span class="cnm-badge-mapped">
                                                        Mapped: <?php echo esc_html($secMappedLabel); ?>
                                                    </span>
                                                <?php elseif ($secSubjectName !== ''): ?>
                                                    <span class="cnm-badge-subj-partial">
                                                        Subject: <?php echo esc_html($secSubjectName); ?> &middot; Topic pending
                                                    </span>
                                                <?php else: ?>
                                                    <span class="cnm-badge-pending">
                                                        Mapping pending
                                                    </span>
                                                <?php endif; ?>
                                                <?php if (!empty($secPrereqNote)): ?>
                                                    <span style="font-size: 11px; color: #60a5fa;">&bull; Prerequisite: <?php echo esc_html($secPrereqNote); ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div style="display: flex; align-items: center; gap: 7px;">
                                                <button type="button" class="cnm-btn-add-lesson cnm-adm-btn-gold-outline" data-course-id="<?php echo esc_attr($c['id']); ?>" data-product-code="<?php echo esc_attr(strtolower($c['product_code'] ?? '')); ?>" data-section-id="<?php echo esc_attr($sec['id']); ?>">
                                                    + Add Lesson
                                                </button>
                                                <button type="button" class="cnm-btn-edit-section cnm-adm-btn-ghost" data-section-id="<?php echo esc_attr($sec['id']); ?>" data-course-id="<?php echo esc_attr($c['id']); ?>">
                                                    Edit Chapter
                                                </button>
                                                <button type="button" class="cnm-btn-delete-section cnm-adm-btn-danger-quiet" data-section-id="<?php echo esc_attr($sec['id']); ?>" data-section-title="<?php echo esc_attr($sec['title']); ?>" aria-label="Delete Chapter">
                                                    <?php echo $adminSvgIcon('trash-2', 13); ?>
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Lessons List -->
                                        <?php if (empty($lessons)): ?>
                                            <div style="padding-left: 12px; color: #64748b; font-size: 12.5px; font-style: italic;">
                                                No lessons in this chapter.
                                            </div>
                                        <?php else: ?>
                                            <div style="display: flex; flex-direction: column; gap: 8px; padding-left: 14px; border-left: 2px solid rgba(255,255,255,0.08);">
                                                <?php foreach ($lessons as $les) { $renderAdminLessonRow($les, $c); } ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>

                                <?php if (!empty($unsectioned)): ?>
                                    <!-- Unassigned Lessons Recovery Bucket -->
                                    <div class="cnm-unsectioned-card">
                                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; flex-wrap: wrap; gap: 8px;">
                                            <div style="display: flex; align-items: center; gap: 8px;">
                                                <span class="cnm-adm-inline-badge" style="color: #FBBF24; font-weight: 800; font-size: 13.5px;"><?php echo $adminSvgIcon('alert-triangle', 14); ?><span>Unassigned Lessons — Assign to a Chapter</span></span>
                                                <span class="cnm-badge-pending"><?php echo count($unsectioned); ?> lesson<?php echo count($unsectioned) === 1 ? '' : 's'; ?></span>
                                            </div>
                                            <span style="font-size: 11.5px; color: #9FB0C7;">Click "Edit &amp; Supplements" on any lesson below to assign it to a chapter.</span>
                                        </div>
                                        <div style="display: flex; flex-direction: column; gap: 8px;">
                                            <?php foreach ($unsectioned as $uLes) { $renderAdminLessonRow($uLes, $c); } ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Accessible Confirmation Modal -->
    <div id="cnm-confirm-modal" class="cnm-confirm-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnm-confirm-modal-title" aria-describedby="cnm-confirm-modal-msg">
        <div class="cnm-confirm-modal-card">
            <h3 id="cnm-confirm-modal-title" style="margin: 0 0 8px 0; color: #F4F7FC; font-size: 17px; font-weight: 700;">Confirm Action</h3>
            <p id="cnm-confirm-modal-msg" style="margin: 0 0 18px 0; color: #BBC7D8; font-size: 13.5px; line-height: 1.5;"></p>
            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" id="cnm-confirm-cancel-btn" style="background: transparent; color: #CBD5E1; border: 1px solid rgba(255,255,255,0.2); padding: 8px 16px; border-radius: 6px; font-size: 13px; cursor: pointer;">Cancel</button>
                <button type="button" id="cnm-confirm-ok-btn" style="background: #EF4444; color: #fff; border: none; font-weight: 700; padding: 8px 18px; border-radius: 6px; font-size: 13px; cursor: pointer;">Delete</button>
            </div>
        </div>
    </div>

    <!-- Non-Blocking Status Toast -->
    <div id="cnm-adm-toast" class="cnm-adm-toast" role="status" aria-live="polite"></div>
</div>

<script>
window.cnm_rest = window.cnm_rest || { nonce: '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>' };
window.cnm_curriculum = {
    taxonomy: <?php echo wp_json_encode($taxonomy, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
    publishedLessons: <?php echo wp_json_encode($publishedLessons, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
    courses: <?php echo wp_json_encode($courses, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
};

document.addEventListener('DOMContentLoaded', function() {
    var restHeaders = {
        'Content-Type': 'application/json',
        'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '')
    };

    function escapeHtml(val) {
        return String(val === null || val === undefined ? '' : val)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // Toast & Accessible Confirmation Modal Helpers
    var toastEl = document.getElementById('cnm-adm-toast');
    var toastTimer = null;
    function showAdminToast(message, isError) {
        if (!toastEl) return;
        toastEl.textContent = message;
        toastEl.classList.toggle('is-error', !!isError);
        toastEl.style.display = 'block';
        if (toastTimer) clearTimeout(toastTimer);
        toastTimer = setTimeout(function() { toastEl.style.display = 'none'; }, 3600);
    }

    var confirmModal = document.getElementById('cnm-confirm-modal');
    var confirmTitleEl = document.getElementById('cnm-confirm-modal-title');
    var confirmMsgEl = document.getElementById('cnm-confirm-modal-msg');
    var confirmOkBtn = document.getElementById('cnm-confirm-ok-btn');
    var confirmCancelBtn = document.getElementById('cnm-confirm-cancel-btn');
    var pendingConfirmFn = null;

    function closeConfirmModal() {
        if (confirmModal) confirmModal.style.display = 'none';
        pendingConfirmFn = null;
    }
    function openConfirmModal(title, message, okLabel, onConfirm) {
        if (!confirmModal) {
            if (onConfirm) onConfirm();
            return;
        }
        if (confirmTitleEl) confirmTitleEl.textContent = title || 'Confirm Action';
        if (confirmMsgEl) confirmMsgEl.textContent = message || '';
        if (confirmOkBtn) confirmOkBtn.textContent = okLabel || 'Delete';
        pendingConfirmFn = onConfirm || null;
        confirmModal.style.display = 'flex';
        if (confirmCancelBtn) confirmCancelBtn.focus();
    }
    if (confirmCancelBtn) confirmCancelBtn.addEventListener('click', closeConfirmModal);
    if (confirmOkBtn) {
        confirmOkBtn.addEventListener('click', function() {
            var fn = pendingConfirmFn;
            closeConfirmModal();
            if (typeof fn === 'function') fn();
        });
    }
    if (confirmModal) {
        confirmModal.addEventListener('click', function(e) {
            if (e.target === confirmModal) closeConfirmModal();
        });
    }
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && confirmModal && confirmModal.style.display === 'flex') {
            closeConfirmModal();
        }
    });

    // SessionStorage persistence for expanded courses (preserves visibility across reloads & browser tests)
    var OPEN_COURSES_KEY = 'cnm_admin_open_courses';
    function getStoredOpenCourses() {
        try {
            var raw = sessionStorage.getItem(OPEN_COURSES_KEY);
            var parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed.map(String) : [];
        } catch (err) {
            return [];
        }
    }
    function rememberOpenCourse(courseId) {
        if (!courseId) return;
        try {
            var list = getStoredOpenCourses();
            var idStr = String(courseId);
            if (list.indexOf(idStr) === -1) {
                list.push(idStr);
                sessionStorage.setItem(OPEN_COURSES_KEY, JSON.stringify(list.slice(-25)));
            }
        } catch (err) {}
    }

    function setCourseExpanded(row, expanded) {
        if (!row) return;
        var body = row.querySelector('.cnm-course-body');
        var btn = row.querySelector('.cnm-course-accordion-btn');
        if (body) body.classList.toggle('is-collapsed', !expanded);
        if (btn) btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    }

    // Lookup helpers from window.cnm_curriculum.courses
    function findCourseById(courseId) {
        var list = (window.cnm_curriculum && window.cnm_curriculum.courses) ? window.cnm_curriculum.courses : [];
        return list.find(function(item) { return String(item.id) === String(courseId); }) || null;
    }
    function findSectionById(courseId, sectionId) {
        var c = findCourseById(courseId);
        if (c && Array.isArray(c.sections)) {
            var found = c.sections.find(function(s) { return String(s.id) === String(sectionId); });
            if (found) return found;
        }
        var list = (window.cnm_curriculum && window.cnm_curriculum.courses) ? window.cnm_curriculum.courses : [];
        for (var i = 0; i < list.length; i++) {
            var secs = list[i].sections || [];
            for (var j = 0; j < secs.length; j++) {
                if (String(secs[j].id) === String(sectionId)) return secs[j];
            }
        }
        return null;
    }
    function findLessonById(courseId, lessonId) {
        var c = findCourseById(courseId);
        var pools = c ? [c] : ((window.cnm_curriculum && window.cnm_curriculum.courses) ? window.cnm_curriculum.courses : []);
        for (var i = 0; i < pools.length; i++) {
            var secs = pools[i].sections || [];
            for (var j = 0; j < secs.length; j++) {
                var lesArr = secs[j].lessons || [];
                for (var k = 0; k < lesArr.length; k++) {
                    if (String(lesArr[k].id) === String(lessonId)) return lesArr[k];
                }
            }
            var unsec = pools[i].unsectioned_lessons || [];
            for (var u = 0; u < unsec.length; u++) {
                if (String(unsec[u].id) === String(lessonId)) return unsec[u];
            }
        }
        return null;
    }

    // 1. Sticky Command Toolbar, Program Pills, Fixture Isolation & Accordions
    var filterBtns = document.querySelectorAll('.cnm-filter-pill');
    var courseRows = document.querySelectorAll('.cnm-course-admin-row');
    var searchInput = document.getElementById('cnm-curriculum-search');
    var subjectSelect = document.getElementById('cnm-curriculum-subject-filter');
    var readinessSelect = document.getElementById('cnm-curriculum-readiness-filter');
    var showFixturesCheckbox = document.getElementById('cnm-toggle-show-fixtures');
    var resultsCountEl = document.getElementById('cnm-curriculum-results-count');
    var attnChips = document.querySelectorAll('.cnm-adm-attn-chip');
    var activeProgramFilter = 'all';

    // Restore any previously interacted courses from sessionStorage
    var storedOpenIds = getStoredOpenCourses();
    if (storedOpenIds.length) {
        courseRows.forEach(function(row) {
            if (storedOpenIds.indexOf(String(row.getAttribute('data-course-id'))) !== -1) {
                setCourseExpanded(row, true);
            }
        });
    }

    document.querySelectorAll('.cnm-course-accordion-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var row = btn.closest('.cnm-course-admin-row');
            var isOpen = btn.getAttribute('aria-expanded') === 'true';
            setCourseExpanded(row, !isOpen);
            if (!isOpen && row) {
                rememberOpenCourse(row.getAttribute('data-course-id'));
            }
        });
    });

    var expandAllBtn = document.getElementById('cnm-btn-expand-all');
    var collapseAllBtn = document.getElementById('cnm-btn-collapse-all');
    if (expandAllBtn) {
        expandAllBtn.addEventListener('click', function() {
            courseRows.forEach(function(row) {
                if (row.style.display !== 'none') setCourseExpanded(row, true);
            });
        });
    }
    if (collapseAllBtn) {
        collapseAllBtn.addEventListener('click', function() {
            courseRows.forEach(function(row) { setCourseExpanded(row, false); });
        });
    }

    function updateProgramPillCounts(showFixtures) {
        filterBtns.forEach(function(b) {
            var lbl = b.getAttribute('data-label') || '';
            var cnt = showFixtures ? b.getAttribute('data-all-count') : b.getAttribute('data-real-count');
            if (lbl && cnt !== null) {
                b.textContent = lbl + ' (' + cnt + ')';
                b.classList.toggle('is-zero', parseInt(cnt, 10) === 0);
            }
        });
    }

    function applyCurriculumFilters() {
        var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
        var subj = subjectSelect ? subjectSelect.value : 'all';
        var ready = readinessSelect ? readinessSelect.value : 'all';
        var showFixtures = showFixturesCheckbox ? showFixturesCheckbox.checked : false;
        var visibleCount = 0;
        var poolTotal = 0;

        courseRows.forEach(function(row) {
            var isFix = row.getAttribute('data-is-fixture') === '1';
            if (isFix && !showFixtures) {
                row.style.display = 'none';
                return;
            }
            poolTotal++;
            var matchProg = (activeProgramFilter === 'all' || row.getAttribute('data-product') === activeProgramFilter);
            var rowSubj = row.getAttribute('data-subject') || 'mapping_pending';
            var matchSubj = (subj === 'all') || (subj === 'mapping_pending' ? row.getAttribute('data-tax-status') !== 'mapped' : rowSubj === subj);
            var matchReady = true;
            if (ready === 'published') matchReady = (row.getAttribute('data-status') === 'published');
            else if (ready === 'draft') matchReady = (row.getAttribute('data-status') !== 'published');
            else if (ready === 'video_pending') matchReady = (row.getAttribute('data-video-pending') === '1');
            else if (ready === 'mapping_pending') matchReady = (row.getAttribute('data-mapping-pending') === '1');
            else if (ready === 'unsectioned') matchReady = (row.getAttribute('data-unsectioned') === '1');

            var hay = row.getAttribute('data-search') || '';
            var matchSearch = !q || hay.indexOf(q) !== -1;

            if (matchProg && matchSubj && matchReady && matchSearch) {
                row.style.display = 'block';
                visibleCount++;
                if (q) setCourseExpanded(row, true);
            } else {
                row.style.display = 'none';
            }
        });

        if (resultsCountEl) {
            resultsCountEl.textContent = 'Showing ' + visibleCount + ' of ' + poolTotal + ' course' + (poolTotal === 1 ? '' : 's');
        }
        attnChips.forEach(function(chip) {
            chip.classList.toggle('is-active', chip.getAttribute('data-attn-filter') === ready);
        });
    }

    filterBtns.forEach(function(btn) {
        btn.addEventListener('click', function() {
            filterBtns.forEach(function(b) {
                b.classList.remove('active');
                b.style.background = 'rgba(255,255,255,0.06)';
                b.style.color = '#cbd5e1';
                b.style.border = '1px solid rgba(255,255,255,0.12)';
            });
            btn.classList.add('active');
            btn.style.background = '#D6AF36';
            btn.style.color = '#000';
            btn.style.border = 'none';
            activeProgramFilter = btn.getAttribute('data-filter') || 'all';
            applyCurriculumFilters();
        });
    });

    if (searchInput) searchInput.addEventListener('input', applyCurriculumFilters);
    if (subjectSelect) subjectSelect.addEventListener('change', applyCurriculumFilters);
    if (readinessSelect) readinessSelect.addEventListener('change', applyCurriculumFilters);
    if (showFixturesCheckbox) {
        showFixturesCheckbox.addEventListener('change', function() {
            updateProgramPillCounts(showFixturesCheckbox.checked);
            applyCurriculumFilters();
        });
    }
    attnChips.forEach(function(chip) {
        chip.addEventListener('click', function() {
            var target = chip.getAttribute('data-attn-filter');
            if (readinessSelect) {
                readinessSelect.value = (readinessSelect.value === target) ? 'all' : target;
            }
            applyCurriculumFilters();
        });
    });

    // 2. Optimistic Non-Reloading Course Status Toggle
    document.querySelectorAll('.cnm-toggle-course-status-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var currStatus = btn.getAttribute('data-current-status');
            var newStatus = currStatus === 'published' ? 'draft' : 'published';
            var origText = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Updating...';

            fetch('/wp-json/cnm-dashboard/v1/courses/' + courseId, {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify({ status: newStatus })
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btn.disabled = false;
                if (d.success) {
                    var isPub = (newStatus === 'published');
                    btn.setAttribute('data-current-status', newStatus);
                    btn.textContent = isPub ? '● Published' : '○ Draft';
                    btn.style.background = isPub ? 'rgba(16,185,129,0.15)' : 'rgba(239,68,68,0.15)';
                    btn.style.color = isPub ? '#34d399' : '#f87171';
                    btn.style.borderColor = isPub ? 'rgba(16,185,129,0.3)' : 'rgba(239,68,68,0.3)';
                    var row = btn.closest('.cnm-course-admin-row');
                    if (row) row.setAttribute('data-status', newStatus);
                    var cObj = findCourseById(courseId);
                    if (cObj) cObj.status = newStatus;
                    showAdminToast('Course #' + courseId + ' set to ' + (isPub ? 'Published' : 'Draft') + '.', false);
                } else {
                    btn.textContent = origText;
                    showAdminToast('Failed: ' + (d.message || d.error || 'Could not update course.'), true);
                }
            })
            .catch(function(err) {
                btn.disabled = false;
                btn.textContent = origText;
                showAdminToast('Network error: ' + err.message, true);
            });
        });
    });

    // 3. Optimistic Non-Reloading Lesson Publish / Unpublish Toggle
    document.querySelectorAll('.cnm-toggle-lesson-status-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var lessonId = btn.getAttribute('data-lesson-id');
            var currStatus = btn.getAttribute('data-current-status');
            var newStatus = currStatus === 'published' ? 'draft' : 'published';
            var endpoint = currStatus === 'published'
                ? ('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/unpublish')
                : ('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/publish');
            btn.disabled = true;
            var origText = btn.textContent;
            btn.textContent = '...';

            fetch(endpoint, {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify({})
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btn.disabled = false;
                if (d.success) {
                    var isPub = (newStatus === 'published');
                    btn.setAttribute('data-current-status', newStatus);
                    btn.textContent = isPub ? '● Published' : '○ Draft';
                    btn.style.background = isPub ? 'rgba(16,185,129,0.15)' : 'rgba(239,68,68,0.15)';
                    btn.style.color = isPub ? '#34d399' : '#f87171';
                    btn.style.borderColor = isPub ? 'rgba(16,185,129,0.3)' : 'rgba(239,68,68,0.3)';
                    var lRow = btn.closest('.cnm-lesson-row');
                    if (lRow) lRow.setAttribute('data-lesson-status', newStatus);
                    var lObj = findLessonById(null, lessonId);
                    if (lObj) lObj.status = newStatus;
                    showAdminToast('Lesson #' + lessonId + ' ' + (isPub ? 'published.' : 'reverted to draft.'), false);
                } else {
                    var msg = d.message || d.error || 'Publication check failed.';
                    if (d.missing_requirements && d.missing_requirements.length) {
                        msg += ' (' + d.missing_requirements.join('; ') + ')';
                    }
                    showAdminToast(msg, true);
                    btn.textContent = origText;
                }
            })
            .catch(function(err) {
                btn.disabled = false;
                btn.textContent = origText;
                showAdminToast('Network error: ' + err.message, true);
            });
        });
    });

    // 4. Create / Edit Course Modal
    var openCreateCourseBtn = document.getElementById('cnm-btn-open-create-course');
    var coursePanel = document.getElementById('cnm-create-course-panel');
    var closeCourseBtn = document.getElementById('cnm-btn-close-create-course');
    var cancelCourseBtn = document.getElementById('cnm-btn-cancel-create-course');
    var courseForm = document.getElementById('cnm-create-course-form');

    if (openCreateCourseBtn && coursePanel) {
        openCreateCourseBtn.addEventListener('click', function() {
            document.getElementById('cnm-course-form-title').textContent = 'Create New Course';
            document.getElementById('cnm-course-field-id').value = '';
            courseForm.reset();
            coursePanel.style.display = 'block';
            coursePanel.scrollIntoView({ behavior: 'smooth' });
        });
    }
    var hideCoursePanel = function() { if (coursePanel) coursePanel.style.display = 'none'; };
    if (closeCourseBtn) closeCourseBtn.addEventListener('click', hideCoursePanel);
    if (cancelCourseBtn) cancelCourseBtn.addEventListener('click', hideCoursePanel);

    document.querySelectorAll('.cnm-btn-edit-course').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var data = findCourseById(courseId) || (btn.getAttribute('data-course') ? JSON.parse(btn.getAttribute('data-course')) : null);
            if (!data) return;
            var meta = data.meta || data.course_meta || {};
            document.getElementById('cnm-course-form-title').textContent = 'Edit Course #' + data.id;
            document.getElementById('cnm-course-field-id').value = data.id;
            document.getElementById('cnm-course-field-title').value = data.title || '';
            document.getElementById('cnm-course-field-product').value = data.product_code || 'reconnect';
            document.getElementById('cnm-course-field-exam-stream').value = meta.exam_stream || data.exam_stream || 'JEE';
            document.getElementById('cnm-course-field-class-level').value = meta.class_level || data.class_level || '11 & 12';
            document.getElementById('cnm-course-field-subject').value = meta.subject_id || data.subject_id || '';
            document.getElementById('cnm-course-field-description').value = data.description || '';
            document.getElementById('cnm-course-field-threshold').value = data.completion_threshold_pct || 85;
            document.getElementById('cnm-course-field-status').value = data.status || 'draft';
            document.getElementById('cnm-course-field-sort').value = data.sort_order || 0;
            coursePanel.style.display = 'block';
            coursePanel.scrollIntoView({ behavior: 'smooth' });
        });
    });

    document.querySelectorAll('.cnm-btn-delete-course').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var courseTitle = btn.getAttribute('data-course-title') || ('Course #' + courseId);
            openConfirmModal(
                'Delete Course #' + courseId + '?',
                'Permanently delete "' + courseTitle + '"? All chapters and lessons inside will be permanently deleted.',
                'Delete Course',
                function() {
                    fetch('/wp-json/cnm-dashboard/v1/courses/' + courseId, { method: 'DELETE', headers: restHeaders })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d.success) window.location.reload();
                        else showAdminToast('Error: ' + (d.message || d.error), true);
                    });
                }
            );
        });
    });

    if (courseForm) {
        courseForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var courseId = document.getElementById('cnm-course-field-id').value;
            var subjVal = document.getElementById('cnm-course-field-subject').value;
            var payload = {
                title: document.getElementById('cnm-course-field-title').value,
                product_code: document.getElementById('cnm-course-field-product').value,
                exam_stream: document.getElementById('cnm-course-field-exam-stream').value,
                class_level: document.getElementById('cnm-course-field-class-level').value,
                subject_id: subjVal ? parseInt(subjVal, 10) : null,
                description: document.getElementById('cnm-course-field-description').value,
                completion_threshold_pct: parseInt(document.getElementById('cnm-course-field-threshold').value, 10),
                status: document.getElementById('cnm-course-field-status').value,
                sort_order: parseInt(document.getElementById('cnm-course-field-sort').value, 10)
            };

            var url = courseId ? ('/wp-json/cnm-dashboard/v1/courses/' + courseId) : '/wp-json/cnm-dashboard/v1/courses';
            fetch(url, { method: 'POST', headers: restHeaders, body: JSON.stringify(payload) })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    var savedId = courseId || d.course_id || (d.course && d.course.id);
                    if (savedId) rememberOpenCourse(savedId);
                    window.location.reload();
                } else {
                    showAdminToast('Error: ' + (d.message || d.error), true);
                }
            })
            .catch(function(err) { showAdminToast('Request failed: ' + err.message, true); });
        });
    }

    // 5. Section / Chapter Modal
    var sectionModal = document.getElementById('cnm-section-modal');
    var sectionForm = document.getElementById('cnm-section-form');
    var closeSectionBtn = document.getElementById('cnm-btn-close-section-modal');
    var cancelSectionBtn = document.getElementById('cnm-btn-cancel-section');
    var secSubjSelect = document.getElementById('cnm-section-subject-id');
    var secTopicSelect = document.getElementById('cnm-section-topic-id');

    function populateSectionTopics(subjectId, selectedTopicId) {
        if (!secTopicSelect) return;
        secTopicSelect.innerHTML = '<option value="">-- Mapping pending --</option>';
        if (!subjectId) return;
        var topics = window.cnm_curriculum.taxonomy.topics || [];
        topics.forEach(function(t) {
            if (parseInt(t.subject_id, 10) === parseInt(subjectId, 10)) {
                var opt = document.createElement('option');
                opt.value = t.topic_id;
                opt.textContent = t.topic_name + (t.chapter_key ? ' [' + t.chapter_key + ']' : '');
                if (selectedTopicId && parseInt(selectedTopicId, 10) === parseInt(t.topic_id, 10)) {
                    opt.selected = true;
                }
                secTopicSelect.appendChild(opt);
            }
        });
    }
    if (secSubjSelect) {
        secSubjSelect.addEventListener('change', function() {
            populateSectionTopics(this.value, null);
        });
    }

    var hideSectionModal = function() { if (sectionModal) sectionModal.style.display = 'none'; };
    if (closeSectionBtn) closeSectionBtn.addEventListener('click', hideSectionModal);
    if (cancelSectionBtn) cancelSectionBtn.addEventListener('click', hideSectionModal);

    document.querySelectorAll('.cnm-btn-add-section, .cnm-btn-empty-add-section').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var courseTitle = btn.getAttribute('data-course-title');
            document.getElementById('cnm-section-modal-title').textContent = 'Add Chapter (' + courseTitle + ')';
            document.getElementById('cnm-section-course-id').value = courseId;
            document.getElementById('cnm-section-id').value = '';
            sectionForm.reset();
            populateSectionTopics(null, null);
            sectionModal.style.display = 'flex';
        });
    });

    document.querySelectorAll('.cnm-btn-edit-section').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var sectionId = btn.getAttribute('data-section-id');
            var data = findSectionById(courseId, sectionId) || (btn.getAttribute('data-section') ? JSON.parse(btn.getAttribute('data-section')) : null);
            if (!data) return;
            var meta = data.meta || data.section_meta || {};
            document.getElementById('cnm-section-modal-title').textContent = 'Edit Chapter #' + data.id;
            document.getElementById('cnm-section-course-id').value = data.course_id || courseId;
            document.getElementById('cnm-section-id').value = data.id;
            document.getElementById('cnm-section-title').value = data.title || '';
            document.getElementById('cnm-section-sort').value = data.sort_order || 0;
            document.getElementById('cnm-section-exam-stream').value = meta.exam_stream || data.exam_stream || 'JEE';
            document.getElementById('cnm-section-class-level').value = meta.class_level || data.class_level || '11 & 12';
            var subjId = meta.subject_id || data.subject_id || '';
            var topId = meta.topic_id || data.topic_id || '';
            secSubjSelect.value = subjId;
            populateSectionTopics(subjId, topId);
            document.getElementById('cnm-section-prereq-lesson-id').value = meta.prerequisite_lesson_id || data.prerequisite_lesson_id || '';
            document.getElementById('cnm-section-prereq-note').value = meta.prerequisite_note || data.prerequisite_note || '';
            sectionModal.style.display = 'flex';
        });
    });

    document.querySelectorAll('.cnm-btn-delete-section').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var sectionId = btn.getAttribute('data-section-id');
            var secTitle = btn.getAttribute('data-section-title') || ('Chapter #' + sectionId);
            openConfirmModal(
                'Delete Chapter?',
                'Are you sure you want to delete "' + secTitle + '"?',
                'Delete Chapter',
                function() {
                    fetch('/wp-json/cnm-dashboard/v1/courses/sections/' + sectionId, { method: 'DELETE', headers: restHeaders })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d.success) window.location.reload();
                        else showAdminToast('Error: ' + (d.message || d.error), true);
                    });
                }
            );
        });
    });

    if (sectionForm) {
        sectionForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var sectionId = document.getElementById('cnm-section-id').value;
            var courseId = document.getElementById('cnm-section-course-id').value;
            var sSubj = secSubjSelect ? secSubjSelect.value : '';
            var sTop = secTopicSelect ? secTopicSelect.value : '';
            var sPrereq = document.getElementById('cnm-section-prereq-lesson-id').value;
            var payload = {
                course_id: parseInt(courseId, 10),
                title: document.getElementById('cnm-section-title').value,
                sort_order: parseInt(document.getElementById('cnm-section-sort').value, 10),
                exam_stream: document.getElementById('cnm-section-exam-stream').value,
                class_level: document.getElementById('cnm-section-class-level').value,
                subject_id: sSubj ? parseInt(sSubj, 10) : null,
                topic_id: sTop ? parseInt(sTop, 10) : null,
                prerequisite_lesson_id: sPrereq ? parseInt(sPrereq, 10) : null,
                prerequisite_note: document.getElementById('cnm-section-prereq-note').value
            };

            var url = sectionId ? ('/wp-json/cnm-dashboard/v1/courses/sections/' + sectionId) : ('/wp-json/cnm-dashboard/v1/courses/' + courseId + '/sections');
            fetch(url, { method: 'POST', headers: restHeaders, body: JSON.stringify(payload) })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    rememberOpenCourse(courseId);
                    window.location.reload();
                } else {
                    showAdminToast('Error: ' + (d.message || d.error), true);
                }
            });
        });
    }

    // 6. Comprehensive Lesson Modal with Supplements, Captions, Video XHR & Cascading Taxonomy
    var lessonModal = document.getElementById('cnm-lesson-modal');
    var lessonForm = document.getElementById('cnm-lesson-form');
    var closeLessonBtn = document.getElementById('cnm-btn-close-lesson-modal');
    var cancelLessonBtn = document.getElementById('cnm-btn-cancel-lesson');
    var taxSubjectSelect = document.getElementById('cnm-lesson-tax-subject');
    var taxTopicSelect = document.getElementById('cnm-lesson-tax-topic');
    var taxSubTopicSelect = document.getElementById('cnm-lesson-tax-subtopic');
    var taxStatusBadge = document.getElementById('cnm-lesson-tax-status-badge');
    var lessonPreviewLink = document.getElementById('cnm-lesson-preview-link');
    var lessonModalError = document.getElementById('cnm-lesson-modal-error');
    var lessonModalSuccess = document.getElementById('cnm-lesson-modal-success');

    var hideLessonModal = function() { if (lessonModal) lessonModal.style.display = 'none'; };
    if (closeLessonBtn) closeLessonBtn.addEventListener('click', hideLessonModal);
    if (cancelLessonBtn) cancelLessonBtn.addEventListener('click', hideLessonModal);

    function updateTaxonomyStatusBadge() {
        if (!taxStatusBadge) return;
        if (taxSubjectSelect.value && taxTopicSelect.value && taxSubTopicSelect.value) {
            taxStatusBadge.textContent = 'Taxonomy Mapped';
            taxStatusBadge.style.background = 'rgba(16,185,129,0.15)';
            taxStatusBadge.style.color = '#34d399';
            taxStatusBadge.style.borderColor = 'rgba(16,185,129,0.3)';
        } else {
            taxStatusBadge.textContent = 'Mapping pending';
            taxStatusBadge.style.background = 'rgba(245,158,11,0.15)';
            taxStatusBadge.style.color = '#fbbf24';
            taxStatusBadge.style.borderColor = 'rgba(245,158,11,0.3)';
        }
    }

    function populateTaxonomyTopics(subjectId, selectedTopicId) {
        taxTopicSelect.innerHTML = '<option value="">-- Mapping pending --</option>';
        taxSubTopicSelect.innerHTML = '<option value="">-- Mapping pending --</option>';
        if (!subjectId) { updateTaxonomyStatusBadge(); return; }

        var topics = window.cnm_curriculum.taxonomy.topics || [];
        topics.forEach(function(t) {
            if (parseInt(t.subject_id, 10) === parseInt(subjectId, 10)) {
                var opt = document.createElement('option');
                opt.value = t.topic_id;
                opt.textContent = t.topic_name;
                if (selectedTopicId && parseInt(selectedTopicId, 10) === parseInt(t.topic_id, 10)) {
                    opt.selected = true;
                }
                taxTopicSelect.appendChild(opt);
            }
        });
        updateTaxonomyStatusBadge();
    }

    function populateTaxonomySubtopics(topicId, selectedSubTopicId) {
        taxSubTopicSelect.innerHTML = '<option value="">-- Mapping pending --</option>';
        if (!topicId) { updateTaxonomyStatusBadge(); return; }

        var subtopics = window.cnm_curriculum.taxonomy.subtopics || [];
        subtopics.forEach(function(s) {
            if (parseInt(s.topic_id, 10) === parseInt(topicId, 10)) {
                var opt = document.createElement('option');
                opt.value = s.sub_topic_id;
                opt.textContent = s.sub_topic_name;
                if (selectedSubTopicId && parseInt(selectedSubTopicId, 10) === parseInt(s.sub_topic_id, 10)) {
                    opt.selected = true;
                }
                taxSubTopicSelect.appendChild(opt);
            }
        });
        updateTaxonomyStatusBadge();
    }

    if (taxSubjectSelect) {
        taxSubjectSelect.addEventListener('change', function() {
            populateTaxonomyTopics(this.value, null);
        });
    }
    if (taxTopicSelect) {
        taxTopicSelect.addEventListener('change', function() {
            populateTaxonomySubtopics(this.value, null);
        });
    }
    if (taxSubTopicSelect) {
        taxSubTopicSelect.addEventListener('change', updateTaxonomyStatusBadge);
    }

    function setupLessonSectionDropdown(courseId, selectedSectionId) {
        var sectionSelect = document.getElementById('cnm-lesson-section-id');
        sectionSelect.innerHTML = '';
        var courses = window.cnm_curriculum.courses || [];
        var c = courses.find(function(item) { return parseInt(item.id, 10) === parseInt(courseId, 10); });
        if (c && c.sections) {
            c.sections.forEach(function(s) {
                var opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = s.title;
                if (selectedSectionId && parseInt(selectedSectionId, 10) === parseInt(s.id, 10)) {
                    opt.selected = true;
                }
                sectionSelect.appendChild(opt);
            });
        }
    }

    function setupCrosslinkDropdown(courseProductCode, currentLinkedId) {
        var crosslinkSelect = document.getElementById('cnm-lesson-crosslink');
        var crosslinkLabel = document.getElementById('cnm-crosslink-label');
        crosslinkSelect.value = currentLinkedId || '';

        if (courseProductCode === 'reconnect') {
            crosslinkLabel.textContent = 'Link to REINFORCE (Problem-Solving / Worked Solution)';
        } else if (courseProductCode === 'reinforce') {
            crosslinkLabel.textContent = 'Link to RECONNECT (Core Theory / Concept Lecture)';
        } else {
            crosslinkLabel.textContent = 'Link to Related Practice / Concept Lecture';
        }
    }

    function formatOutlineLines(outlineArr) {
        if (!Array.isArray(outlineArr) || !outlineArr.length) return '';
        return outlineArr.map(function(item) {
            var secs = parseInt(item.timestamp_seconds || 0, 10);
            var mm = String(Math.floor(secs / 60)).padStart(2, '0');
            var ss = String(secs % 60).padStart(2, '0');
            return mm + ':' + ss + ' | ' + (item.title || '');
        }).join('\n');
    }

    function parseOutlineLines(text) {
        if (!text || !text.trim()) return [];
        var lines = text.split('\n');
        var out = [];
        lines.forEach(function(line) {
            var trimmed = line.trim();
            if (!trimmed) return;
            var parts = trimmed.split('|');
            if (parts.length >= 2) {
                var timeStr = parts[0].trim();
                var titleStr = parts.slice(1).join('|').trim();
                var timeParts = timeStr.split(':');
                var secs = 0;
                if (timeParts.length === 2) {
                    secs = (parseInt(timeParts[0], 10) || 0) * 60 + (parseInt(timeParts[1], 10) || 0);
                } else {
                    secs = parseInt(timeStr, 10) || 0;
                }
                if (titleStr) {
                    out.push({ timestamp_seconds: secs, title: titleStr });
                }
            } else {
                out.push({ timestamp_seconds: 0, title: trimmed });
            }
        });
        return out;
    }

    function renderAttachedVisualsList(lessonId, visuals) {
        var listEl = document.getElementById('cnm-attached-visuals-list');
        if (!listEl) return;
        listEl.textContent = '';
        if (!Array.isArray(visuals) || !visuals.length) {
            var emptyDiv = document.createElement('div');
            emptyDiv.style.cssText = 'font-size: 11.5px; color: #64748b; font-style: italic;';
            emptyDiv.textContent = 'No concept visuals attached yet.';
            listEl.appendChild(emptyDiv);
            return;
        }
        visuals.forEach(function(v) {
            var row = document.createElement('div');
            row.style.cssText = 'display: flex; justify-content: space-between; align-items: center; background: #0f141a; border: 1px solid rgba(255,255,255,0.1); border-radius: 5px; padding: 6px 10px; font-size: 12px;';

            var left = document.createElement('div');
            var labelEl = document.createElement('strong');
            labelEl.style.color = '#F2B84B';
            labelEl.textContent = (v.label || 'Visual') + ': ';
            var titleEl = document.createElement('span');
            titleEl.style.color = '#fff';
            titleEl.textContent = v.title || v.filename || '';
            var altEl = document.createElement('span');
            altEl.style.color = '#64748b';
            altEl.textContent = ' (Alt: ' + (v.alt_text || '') + ')';
            left.appendChild(labelEl);
            left.appendChild(titleEl);
            left.appendChild(altEl);

            var right = document.createElement('div');
            right.style.cssText = 'display: flex; gap: 6px;';
            var viewLink = document.createElement('a');
            viewLink.href = '/dashboard/courses/lesson/' + encodeURIComponent(String(lessonId)) + '/visual/' + encodeURIComponent(String(v.id)) + '?preview=1';
            viewLink.target = '_blank';
            viewLink.style.cssText = 'color: #38bdf8; text-decoration: none; font-size: 11px;';
            viewLink.textContent = 'View';
            var delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'cnm-btn-del-visual';
            delBtn.setAttribute('data-visual-id', String(v.id));
            delBtn.style.cssText = 'background: rgba(239,68,68,0.15); color: #f87171; border: 1px solid rgba(239,68,68,0.3); border-radius: 3px; padding: 1px 6px; font-size: 11px; cursor: pointer;';
            delBtn.textContent = 'Remove';
            right.appendChild(viewLink);
            right.appendChild(delBtn);

            row.appendChild(left);
            row.appendChild(right);
            listEl.appendChild(row);
        });
    }

    // Live mm:ss duration readout & 1-click sample video chip
    var durInput = document.getElementById('cnm-lesson-duration');
    var durReadout = document.getElementById('cnm-lesson-duration-readout');
    function updateDurationReadout() {
        if (!durInput || !durReadout) return;
        var secs = Math.max(0, parseInt(durInput.value || '0', 10) || 0);
        if (secs >= 3600) {
            durReadout.textContent = Math.floor(secs / 3600) + 'h ' + Math.floor((secs % 3600) / 60) + 'm';
        } else {
            durReadout.textContent = String(Math.floor(secs / 60)).padStart(2, '0') + ':' + String(secs % 60).padStart(2, '0');
        }
    }
    if (durInput) durInput.addEventListener('input', updateDurationReadout);

    var useSampleBtn = document.getElementById('cnm-btn-use-sample-video');
    if (useSampleBtn) {
        useSampleBtn.addEventListener('click', function() {
            var mediaField = document.getElementById('cnm-lesson-media-ref');
            if (mediaField) mediaField.value = 'sample_lecture.mp4';
        });
    }

    // Visual Row Builders for Formula Chart & Handbook Sections
    var formulaBuilderEl = document.getElementById('cnm-formula-visual-builder');
    var formulaJsonTextarea = document.getElementById('cnm-formula-chart-entries');
    var formulaJsonWrap = document.getElementById('cnm-formula-json-wrap');
    var addFormulaRowBtn = document.getElementById('cnm-btn-add-formula-row');
    var toggleFormulaJsonBtn = document.getElementById('cnm-btn-toggle-formula-json');

    function syncFormulaBuilderToJson() {
        if (!formulaBuilderEl || !formulaJsonTextarea) return;
        var rows = formulaBuilderEl.querySelectorAll('.cnm-vbuilder-row');
        var out = [];
        rows.forEach(function(r) {
            var name = (r.querySelector('[data-f="name"]').value || '').trim();
            var expr = (r.querySelector('[data-f="expression"]').value || '').trim();
            var units = (r.querySelector('[data-f="units"]').value || '').trim();
            var cond = (r.querySelector('[data-f="conditions"]').value || '').trim();
            if (name || expr || units || cond) {
                out.push({ name: name, expression: expr, units: units, conditions: cond });
            }
        });
        formulaJsonTextarea.value = out.length ? JSON.stringify(out, null, 2) : '';
    }
    function appendFormulaRow(item) {
        if (!formulaBuilderEl) return;
        item = item || {};
        var row = document.createElement('div');
        row.className = 'cnm-vbuilder-row';
        var fields = [
            { k: 'name', ph: 'Formula Name (e.g. Moment of Inertia)' },
            { k: 'expression', ph: 'Expression (e.g. I = Σ m_i r_i²)' },
            { k: 'units', ph: 'Units (e.g. kg·m²)' },
            { k: 'conditions', ph: 'Axis / Conditions' }
        ];
        fields.forEach(function(f) {
            var inp = document.createElement('input');
            inp.type = 'text';
            inp.setAttribute('data-f', f.k);
            inp.placeholder = f.ph;
            inp.value = item[f.k] || '';
            inp.addEventListener('input', syncFormulaBuilderToJson);
            row.appendChild(inp);
        });
        var del = document.createElement('button');
        del.type = 'button';
        del.className = 'cnm-vbuilder-del-btn';
        del.textContent = '×';
        del.title = 'Remove row';
        del.addEventListener('click', function() { row.remove(); syncFormulaBuilderToJson(); });
        row.appendChild(del);
        formulaBuilderEl.appendChild(row);
    }
    function hydrateFormulaBuilderFromJson() {
        if (!formulaBuilderEl || !formulaJsonTextarea) return;
        formulaBuilderEl.innerHTML = '';
        var raw = formulaJsonTextarea.value.trim();
        if (!raw) return;
        try {
            var arr = JSON.parse(raw);
            if (Array.isArray(arr)) arr.forEach(appendFormulaRow);
        } catch (err) {}
    }
    if (addFormulaRowBtn) addFormulaRowBtn.addEventListener('click', function() { appendFormulaRow({}); });
    if (toggleFormulaJsonBtn && formulaJsonWrap) {
        toggleFormulaJsonBtn.addEventListener('click', function() {
            formulaJsonWrap.style.display = (formulaJsonWrap.style.display === 'none') ? 'block' : 'none';
        });
    }
    if (formulaJsonTextarea) formulaJsonTextarea.addEventListener('blur', hydrateFormulaBuilderFromJson);

    var handbookBuilderEl = document.getElementById('cnm-handbook-visual-builder');
    var handbookJsonTextarea = document.getElementById('cnm-handbook-sections');
    var handbookJsonWrap = document.getElementById('cnm-handbook-json-wrap');
    var addHandbookRowBtn = document.getElementById('cnm-btn-add-handbook-row');
    var toggleHandbookJsonBtn = document.getElementById('cnm-btn-toggle-handbook-json');

    function syncHandbookBuilderToJson() {
        if (!handbookBuilderEl || !handbookJsonTextarea) return;
        var rows = handbookBuilderEl.querySelectorAll('.cnm-vbuilder-row');
        var out = [];
        rows.forEach(function(r, idx) {
            var title = (r.querySelector('[data-h="title"]').value || '').trim();
            var content = (r.querySelector('[data-h="content"]').value || '').trim();
            var takeaway = (r.querySelector('[data-h="key_takeaway"]').value || '').trim();
            var fnote = (r.querySelector('[data-h="formula_note"]').value || '').trim();
            if (title || content || takeaway || fnote) {
                out.push({ id: 'sec-' + (idx + 1), title: title, content: content, key_takeaway: takeaway, formula_note: fnote });
            }
        });
        handbookJsonTextarea.value = out.length ? JSON.stringify(out, null, 2) : '';
    }
    function appendHandbookRow(item) {
        if (!handbookBuilderEl) return;
        item = item || {};
        var row = document.createElement('div');
        row.className = 'cnm-vbuilder-row';
        var fields = [
            { k: 'title', ph: 'Section Title' },
            { k: 'content', ph: 'Concept Explanation' },
            { k: 'key_takeaway', ph: 'Key Takeaway' },
            { k: 'formula_note', ph: 'Formula Note' }
        ];
        fields.forEach(function(f) {
            var inp = document.createElement('input');
            inp.type = 'text';
            inp.setAttribute('data-h', f.k);
            inp.placeholder = f.ph;
            inp.value = item[f.k] || '';
            inp.addEventListener('input', syncHandbookBuilderToJson);
            row.appendChild(inp);
        });
        var del = document.createElement('button');
        del.type = 'button';
        del.className = 'cnm-vbuilder-del-btn';
        del.textContent = '×';
        del.title = 'Remove section';
        del.addEventListener('click', function() { row.remove(); syncHandbookBuilderToJson(); });
        row.appendChild(del);
        handbookBuilderEl.appendChild(row);
    }
    function hydrateHandbookBuilderFromJson() {
        if (!handbookBuilderEl || !handbookJsonTextarea) return;
        handbookBuilderEl.innerHTML = '';
        var raw = handbookJsonTextarea.value.trim();
        if (!raw) return;
        try {
            var arr = JSON.parse(raw);
            if (Array.isArray(arr)) arr.forEach(appendHandbookRow);
        } catch (err) {}
    }
    if (addHandbookRowBtn) addHandbookRowBtn.addEventListener('click', function() { appendHandbookRow({}); });
    if (toggleHandbookJsonBtn && handbookJsonWrap) {
        toggleHandbookJsonBtn.addEventListener('click', function() {
            handbookJsonWrap.style.display = (handbookJsonWrap.style.display === 'none') ? 'block' : 'none';
        });
    }
    if (handbookJsonTextarea) handbookJsonTextarea.addEventListener('blur', hydrateHandbookBuilderFromJson);

    // Open Lesson Modal for New Lesson
    document.querySelectorAll('.cnm-btn-add-lesson').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var sectionId = btn.getAttribute('data-section-id');
            var productCode = btn.getAttribute('data-product-code');

            document.getElementById('cnm-lesson-modal-title').textContent = 'Add Lesson';
            document.getElementById('cnm-lesson-course-id').value = courseId;
            document.getElementById('cnm-lesson-id').value = '';
            document.getElementById('cnm-attached-resource-box').style.display = 'none';
            document.getElementById('cnm-attached-captions-box').style.display = 'none';
            if (lessonPreviewLink) lessonPreviewLink.style.display = 'none';
            document.getElementById('cnm-supplements-save-hint').style.display = 'inline';
            lessonModalError.style.display = 'none';
            lessonModalSuccess.style.display = 'none';

            lessonForm.reset();
            setupLessonSectionDropdown(courseId, sectionId);
            setupCrosslinkDropdown(productCode, '');
            populateTaxonomyTopics(null, null);
            document.getElementById('cnm-lesson-duration').value = 600;
            updateDurationReadout();
            document.getElementById('cnm-lesson-media-ref').value = '';
            document.getElementById('cnm-lesson-description').value = '';
            document.getElementById('cnm-lesson-outline-text').value = '';
            document.getElementById('cnm-formula-chart-title').value = '';
            document.getElementById('cnm-formula-chart-overview').value = '';
            document.getElementById('cnm-formula-chart-entries').value = '';
            hydrateFormulaBuilderFromJson();
            document.getElementById('cnm-handbook-title').value = '';
            document.getElementById('cnm-handbook-summary').value = '';
            document.getElementById('cnm-handbook-sections').value = '';
            hydrateHandbookBuilderFromJson();
            renderAttachedVisualsList('', []);
            lessonModal.style.display = 'flex';
        });
    });

    // Open Lesson Modal for Edit
    document.querySelectorAll('.cnm-btn-edit-lesson').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var lessonId = btn.getAttribute('data-lesson-id');
            var les = findLessonById(courseId, lessonId) || (btn.getAttribute('data-lesson') ? JSON.parse(btn.getAttribute('data-lesson')) : null);
            if (!les) return;
            var productCode = btn.getAttribute('data-product-code');

            document.getElementById('cnm-lesson-modal-title').textContent = 'Edit Lesson #' + les.id;
            document.getElementById('cnm-lesson-course-id').value = courseId;
            document.getElementById('cnm-lesson-id').value = les.id;
            document.getElementById('cnm-lesson-title').value = les.title || '';
            document.getElementById('cnm-lesson-duration').value = les.duration_seconds || 600;
            updateDurationReadout();
            document.getElementById('cnm-lesson-status').value = les.status || 'draft';
            document.getElementById('cnm-lesson-sort').value = les.sort_order || 0;
            document.getElementById('cnm-lesson-media-ref').value = les.media_reference || '';
            document.getElementById('cnm-lesson-description').value = les.description || '';
            document.getElementById('cnm-lesson-outline-text').value = formatOutlineLines(les.lesson_outline || []);
            document.getElementById('cnm-supplements-save-hint').style.display = 'none';
            if (lessonPreviewLink) {
                lessonPreviewLink.href = '/dashboard/courses/lesson/' + les.id + '?preview=1';
                lessonPreviewLink.style.display = 'inline-block';
            }
            lessonModalError.style.display = 'none';
            lessonModalSuccess.style.display = 'none';

            setupLessonSectionDropdown(courseId, les.section_id);

            // Setup crosslinks
            var linkedId = (productCode === 'reconnect') ? les.linked_practice_lesson_id : les.linked_concept_lesson_id;
            setupCrosslinkDropdown(productCode, linkedId);

            // Setup taxonomy
            if (les.subject_id) {
                taxSubjectSelect.value = les.subject_id;
                populateTaxonomyTopics(les.subject_id, les.topic_id);
                if (les.topic_id) {
                    populateTaxonomySubtopics(les.topic_id, les.sub_topic_id);
                }
            } else {
                taxSubjectSelect.value = '';
                populateTaxonomyTopics(null, null);
            }

            // Captions UI
            var capBox = document.getElementById('cnm-attached-captions-box');
            if (les.has_captions && les.captions) {
                capBox.style.display = 'flex';
                document.getElementById('cnm-attached-captions-label').textContent = 'CC: ' + (les.captions.label || les.captions.filename || 'Attached (.vtt)');
            } else {
                capBox.style.display = 'none';
            }

            // Visuals UI
            renderAttachedVisualsList(les.id, les.visuals || []);

            // Formula Chart UI
            var fc = les.formula_chart || null;
            document.getElementById('cnm-formula-chart-title').value = fc ? (fc.title || '') : '';
            document.getElementById('cnm-formula-chart-overview').value = fc ? (fc.overview || '') : '';
            document.getElementById('cnm-formula-chart-entries').value = (fc && fc.entries) ? JSON.stringify(fc.entries, null, 2) : '';
            hydrateFormulaBuilderFromJson();
            document.getElementById('cnm-btn-delete-formula-chart').style.display = fc ? 'inline-block' : 'none';

            // Handbook UI
            var hb = les.handbook || null;
            document.getElementById('cnm-handbook-title').value = hb ? (hb.title || '') : '';
            document.getElementById('cnm-handbook-summary').value = hb ? (hb.summary || '') : '';
            document.getElementById('cnm-handbook-sections').value = (hb && hb.sections) ? JSON.stringify(hb.sections, null, 2) : '';
            hydrateHandbookBuilderFromJson();
            document.getElementById('cnm-btn-delete-handbook').style.display = hb ? 'inline-block' : 'none';

            // Attached Resource UI
            var resBox = document.getElementById('cnm-attached-resource-box');
            if (les.resource_filename) {
                resBox.style.display = 'flex';
                document.getElementById('cnm-attached-resource-title').textContent = les.resource_title || les.resource_filename;
                document.getElementById('cnm-attached-resource-meta').textContent = Math.round((les.resource_filesize || 0) / 1024) + ' KB • Stored in Protected Storage';
                document.getElementById('cnm-attached-resource-view').href = '/dashboard/courses/lesson/' + les.id + '/resource';
            } else {
                resBox.style.display = 'none';
            }

            lessonModal.style.display = 'flex';
        });
    });

    // Video (.mp4) Upload with XHR Progress Bar
    var uploadVideoBtn = document.getElementById('cnm-btn-upload-video');
    if (uploadVideoBtn) {
        uploadVideoBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            var fileInput = document.getElementById('cnm-upload-video-file');
            if (!lessonId) {
                lessonModalError.textContent = 'Save the lesson draft first before uploading a lecture video.';
                lessonModalError.style.display = 'block';
                return;
            }
            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                lessonModalError.textContent = 'Please select an .mp4 video file to upload.';
                lessonModalError.style.display = 'block';
                return;
            }
            var file = fileInput.files[0];
            var fd = new FormData();
            fd.append('video_file', file);

            var progWrap = document.getElementById('cnm-video-upload-progress-wrap');
            var progBar = document.getElementById('cnm-video-upload-progress-bar');
            var progText = document.getElementById('cnm-video-upload-status-text');
            progWrap.style.display = 'block';
            progBar.style.width = '5%';
            progText.textContent = 'Uploading ' + file.name + '...';
            uploadVideoBtn.disabled = true;

            var xhr = new XMLHttpRequest();
            xhr.open('POST', '/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/media-upload', true);
            xhr.setRequestHeader('X-WP-Nonce', (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : ''));
            xhr.upload.onprogress = function(ev) {
                if (ev.lengthComputable) {
                    var pct = Math.round((ev.loaded / ev.total) * 100);
                    progBar.style.width = pct + '%';
                    progText.textContent = 'Uploading ' + file.name + ' (' + pct + '%)...';
                }
            };
            xhr.onload = function() {
                uploadVideoBtn.disabled = false;
                try {
                    var res = JSON.parse(xhr.responseText);
                    if (xhr.status >= 200 && xhr.status < 300 && res.success) {
                        progBar.style.width = '100%';
                        progText.textContent = 'Upload complete: ' + res.media_reference + ' (is_test_fixture = 0)';
                        document.getElementById('cnm-lesson-media-ref').value = res.media_reference;
                        lessonModalSuccess.textContent = res.message || 'Lecture video uploaded and verified.';
                        lessonModalSuccess.style.display = 'block';
                    } else {
                        progText.textContent = 'Upload failed.';
                        lessonModalError.textContent = res.message || res.error || 'Video upload failed.';
                        lessonModalError.style.display = 'block';
                    }
                } catch (err) {
                    lessonModalError.textContent = 'Video upload failed: invalid server response.';
                    lessonModalError.style.display = 'block';
                }
            };
            xhr.onerror = function() {
                uploadVideoBtn.disabled = false;
                progText.textContent = 'Network error during upload.';
                lessonModalError.textContent = 'Network error while uploading video. You can safely retry.';
                lessonModalError.style.display = 'block';
            };
            xhr.send(fd);
        });
    }

    // Captions (.vtt) Upload & Delete
    var uploadCaptionsBtn = document.getElementById('cnm-btn-upload-captions');
    if (uploadCaptionsBtn) {
        uploadCaptionsBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            var fileInput = document.getElementById('cnm-upload-captions-file');
            if (!lessonId) {
                lessonModalError.textContent = 'Save the lesson draft first before uploading captions.';
                lessonModalError.style.display = 'block';
                return;
            }
            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                lessonModalError.textContent = 'Select a .vtt file to upload.';
                lessonModalError.style.display = 'block';
                return;
            }
            var fd = new FormData();
            fd.append('captions_file', fileInput.files[0]);
            fd.append('label', 'English');
            fd.append('srclang', 'en');
            uploadCaptionsBtn.disabled = true;
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/captions', {
                method: 'POST',
                headers: { 'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '') },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                uploadCaptionsBtn.disabled = false;
                if (d.success) {
                    document.getElementById('cnm-attached-captions-box').style.display = 'flex';
                    document.getElementById('cnm-attached-captions-label').textContent = 'CC: ' + (d.captions.filename || 'Attached (.vtt)');
                    lessonModalSuccess.textContent = 'WebVTT captions uploaded.';
                    lessonModalSuccess.style.display = 'block';
                } else {
                    lessonModalError.textContent = d.message || d.error || 'Failed to upload captions.';
                    lessonModalError.style.display = 'block';
                }
            });
        });
    }
    var deleteCaptionsBtn = document.getElementById('cnm-btn-delete-captions');
    if (deleteCaptionsBtn) {
        deleteCaptionsBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            if (!lessonId) return;
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/captions', { method: 'DELETE', headers: restHeaders })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    document.getElementById('cnm-attached-captions-box').style.display = 'none';
                    lessonModalSuccess.textContent = 'Captions removed.';
                    lessonModalSuccess.style.display = 'block';
                }
            });
        });
    }

    // Concept Visuals Upload & Delete
    var uploadVisualBtn = document.getElementById('cnm-btn-upload-visual');
    if (uploadVisualBtn) {
        uploadVisualBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            var fileInput = document.getElementById('cnm-upload-visual-file');
            if (!lessonId) {
                lessonModalError.textContent = 'Save the lesson draft first before attaching visuals.';
                lessonModalError.style.display = 'block';
                return;
            }
            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                lessonModalError.textContent = 'Select a visual file (.svg, .png, .jpg, .webp) to attach.';
                lessonModalError.style.display = 'block';
                return;
            }
            var fd = new FormData();
            fd.append('visual_file', fileInput.files[0]);
            fd.append('title', document.getElementById('cnm-visual-title').value);
            fd.append('label', document.getElementById('cnm-visual-label').value);
            fd.append('alt_text', document.getElementById('cnm-visual-alt').value || document.getElementById('cnm-visual-title').value);
            fd.append('caption', document.getElementById('cnm-visual-caption').value);

            uploadVisualBtn.disabled = true;
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/visuals', {
                method: 'POST',
                headers: { 'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '') },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                uploadVisualBtn.disabled = false;
                if (d.success) {
                    lessonModalSuccess.textContent = 'Concept visual attached: ' + (d.visual.title || d.visual.filename);
                    lessonModalSuccess.style.display = 'block';
                    fileInput.value = '';
                    window.location.reload();
                } else {
                    lessonModalError.textContent = d.message || d.error || 'Visual upload failed.';
                    lessonModalError.style.display = 'block';
                }
            });
        });
    }
    document.getElementById('cnm-attached-visuals-list').addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-del-visual');
        if (!btn) return;
        var lessonId = document.getElementById('cnm-lesson-id').value;
        var visualId = btn.getAttribute('data-visual-id');
        if (!lessonId || !visualId) return;
        fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/visuals/' + visualId, { method: 'DELETE', headers: restHeaders })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.success) window.location.reload();
        });
    });

    // Formula Chart Save & Delete
    var saveFormulaBtn = document.getElementById('cnm-btn-save-formula-chart');
    if (saveFormulaBtn) {
        saveFormulaBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            if (!lessonId) {
                lessonModalError.textContent = 'Save the lesson draft first before saving the formula chart.';
                lessonModalError.style.display = 'block';
                return;
            }
            var entriesRaw = document.getElementById('cnm-formula-chart-entries').value.trim();
            var entries = [];
            if (entriesRaw) {
                try { entries = JSON.parse(entriesRaw); } catch (err) {
                    lessonModalError.textContent = 'Formula entries must be valid JSON array.';
                    lessonModalError.style.display = 'block';
                    return;
                }
            }
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/formula-chart', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify({
                    title: document.getElementById('cnm-formula-chart-title').value,
                    overview: document.getElementById('cnm-formula-chart-overview').value,
                    entries: entries
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    lessonModalSuccess.textContent = 'Formula chart saved.';
                    lessonModalSuccess.style.display = 'block';
                    document.getElementById('cnm-btn-delete-formula-chart').style.display = 'inline-block';
                } else {
                    lessonModalError.textContent = d.message || d.error;
                    lessonModalError.style.display = 'block';
                }
            });
        });
    }
    var deleteFormulaBtn = document.getElementById('cnm-btn-delete-formula-chart');
    if (deleteFormulaBtn) {
        deleteFormulaBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            if (!lessonId) return;
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/formula-chart', { method: 'DELETE', headers: restHeaders })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    document.getElementById('cnm-formula-chart-title').value = '';
                    document.getElementById('cnm-formula-chart-overview').value = '';
                    document.getElementById('cnm-formula-chart-entries').value = '';
                    deleteFormulaBtn.style.display = 'none';
                    lessonModalSuccess.textContent = 'Formula chart cleared.';
                    lessonModalSuccess.style.display = 'block';
                }
            });
        });
    }

    // Handbook Save & Delete
    var saveHandbookBtn = document.getElementById('cnm-btn-save-handbook');
    if (saveHandbookBtn) {
        saveHandbookBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            if (!lessonId) {
                lessonModalError.textContent = 'Save the lesson draft first before saving handbook sections.';
                lessonModalError.style.display = 'block';
                return;
            }
            var sectionsRaw = document.getElementById('cnm-handbook-sections').value.trim();
            var sections = [];
            if (sectionsRaw) {
                try { sections = JSON.parse(sectionsRaw); } catch (err) {
                    lessonModalError.textContent = 'Handbook sections must be valid JSON array.';
                    lessonModalError.style.display = 'block';
                    return;
                }
            }
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/handbook', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify({
                    title: document.getElementById('cnm-handbook-title').value,
                    summary: document.getElementById('cnm-handbook-summary').value,
                    sections: sections
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    lessonModalSuccess.textContent = 'Handbook sections saved.';
                    lessonModalSuccess.style.display = 'block';
                    document.getElementById('cnm-btn-delete-handbook').style.display = 'inline-block';
                } else {
                    lessonModalError.textContent = d.message || d.error;
                    lessonModalError.style.display = 'block';
                }
            });
        });
    }
    var deleteHandbookBtn = document.getElementById('cnm-btn-delete-handbook');
    if (deleteHandbookBtn) {
        deleteHandbookBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            if (!lessonId) return;
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/handbook', { method: 'DELETE', headers: restHeaders })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    document.getElementById('cnm-handbook-title').value = '';
                    document.getElementById('cnm-handbook-summary').value = '';
                    document.getElementById('cnm-handbook-sections').value = '';
                    deleteHandbookBtn.style.display = 'none';
                    lessonModalSuccess.textContent = 'Handbook cleared.';
                    lessonModalSuccess.style.display = 'block';
                }
            });
        });
    }

    // Delete Lesson
    document.querySelectorAll('.cnm-btn-delete-lesson').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var lessonId = btn.getAttribute('data-lesson-id');
            var lessonTitle = btn.getAttribute('data-lesson-title') || ('Lesson #' + lessonId);
            openConfirmModal(
                'Delete Lesson #' + lessonId + '?',
                'Are you sure you want to delete "' + lessonTitle + '"? Student progress and attached PDF will be permanently deleted.',
                'Delete Lesson',
                function() {
                    fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId, { method: 'DELETE', headers: restHeaders })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d.success) window.location.reload();
                        else showAdminToast('Error: ' + (d.message || d.error), true);
                    });
                }
            );
        });
    });

    // Delete Attached Resource
    var deleteResourceBtn = document.getElementById('cnm-btn-delete-resource');
    if (deleteResourceBtn) {
        deleteResourceBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            if (!lessonId) return;
            openConfirmModal(
                'Remove Attached PDF?',
                'Remove the attached protected PDF resource from Lesson #' + lessonId + '?',
                'Remove PDF',
                function() {
                    fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/resource', { method: 'DELETE', headers: restHeaders })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d.success) {
                            document.getElementById('cnm-attached-resource-box').style.display = 'none';
                            lessonModalSuccess.textContent = 'Protected PDF removed.';
                            lessonModalSuccess.style.display = 'block';
                        } else {
                            lessonModalError.textContent = d.message || d.error;
                            lessonModalError.style.display = 'block';
                        }
                    });
                }
            );
        });
    }

    // Save Lesson Form Submit
    if (lessonForm) {
        lessonForm.addEventListener('submit', function(e) {
            e.preventDefault();
            lessonModalError.style.display = 'none';
            lessonModalSuccess.style.display = 'none';

            var lessonId = document.getElementById('cnm-lesson-id').value;
            var courseId = document.getElementById('cnm-lesson-course-id').value;
            var submitBtn = document.getElementById('cnm-btn-save-lesson-submit');
            submitBtn.disabled = true;
            submitBtn.textContent = 'Saving...';

            var crosslinkVal = document.getElementById('cnm-lesson-crosslink').value;
            var courses = window.cnm_curriculum.courses || [];
            var c = courses.find(function(item) { return parseInt(item.id, 10) === parseInt(courseId, 10); });
            var pCode = c ? (c.product_code || '').toLowerCase() : '';
            var targetStatus = document.getElementById('cnm-lesson-status').value;

            var payload = {
                course_id: parseInt(courseId, 10),
                section_id: parseInt(document.getElementById('cnm-lesson-section-id').value, 10),
                title: document.getElementById('cnm-lesson-title').value,
                description: document.getElementById('cnm-lesson-description').value,
                duration_seconds: parseInt(document.getElementById('cnm-lesson-duration').value, 10),
                status: targetStatus,
                sort_order: parseInt(document.getElementById('cnm-lesson-sort').value, 10),
                media_reference: document.getElementById('cnm-lesson-media-ref').value,
                allow_empty_media_draft: targetStatus === 'draft',
                enforce_publication_requirements: targetStatus === 'published',
                subject_id: taxSubjectSelect.value ? parseInt(taxSubjectSelect.value, 10) : null,
                topic_id: taxTopicSelect.value ? parseInt(taxTopicSelect.value, 10) : null,
                sub_topic_id: taxSubTopicSelect.value ? parseInt(taxSubTopicSelect.value, 10) : null,
                lesson_outline: parseOutlineLines(document.getElementById('cnm-lesson-outline-text').value)
            };

            if (pCode === 'reconnect') {
                payload.linked_practice_lesson_id = crosslinkVal ? parseInt(crosslinkVal, 10) : null;
            } else if (pCode === 'reinforce') {
                payload.linked_concept_lesson_id = crosslinkVal ? parseInt(crosslinkVal, 10) : null;
            }

            var url = lessonId ? ('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId) : ('/wp-json/cnm-dashboard/v1/courses/' + courseId + '/lessons');

            fetch(url, { method: 'POST', headers: restHeaders, body: JSON.stringify(payload) })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (!d.success) {
                    throw new Error(d.message || d.error || 'Failed to save lesson.');
                }
                var activeLessonId = lessonId || d.lesson_id;

                // Check if user also selected a PDF to upload
                var fileInput = document.getElementById('cnm-upload-resource-file');
                if (fileInput && fileInput.files && fileInput.files.length > 0) {
                    var pdfFile = fileInput.files[0];
                    var fd = new FormData();
                    fd.append('resource_file', pdfFile);
                    fd.append('resource_title', document.getElementById('cnm-upload-resource-title').value || pdfFile.name);

                    var uploadText = document.getElementById('cnm-upload-progress-text');
                    uploadText.style.display = 'block';

                    return fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + activeLessonId + '/resource', {
                        method: 'POST',
                        headers: { 'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '') },
                        body: fd
                    })
                    .then(function(upRes) { return upRes.json(); })
                    .then(function(upData) {
                        if (!upData.success) {
                            throw new Error(upData.message || upData.error || 'Lesson saved, but PDF upload failed.');
                        }
                        rememberOpenCourse(courseId);
                        window.location.reload();
                    });
                } else {
                    rememberOpenCourse(courseId);
                    window.location.reload();
                }
            })
            .catch(function(err) {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Save Lesson';
                lessonModalError.textContent = err.message;
                lessonModalError.style.display = 'block';
            });
        });
    }

    // 7. Student Inspector (with live student filter)
    var toggleInspectorBtn = document.getElementById('cnm-btn-toggle-inspector');
    var inspectorCard = document.getElementById('cnm-student-inspector-card');
    var closeInspectorBtn = document.getElementById('cnm-btn-close-inspector');
    var studentSearchInput = document.getElementById('cnm-inspector-student-search');
    if (toggleInspectorBtn && inspectorCard) {
        toggleInspectorBtn.addEventListener('click', function() {
            inspectorCard.style.display = inspectorCard.style.display === 'none' ? 'block' : 'none';
        });
    }
    if (closeInspectorBtn && inspectorCard) {
        closeInspectorBtn.addEventListener('click', function() { inspectorCard.style.display = 'none'; });
    }

    var loadProgressBtn = document.getElementById('cnm-btn-load-student-progress');
    var studentSelect = document.getElementById('cnm-inspector-student-select');
    var resultsBox = document.getElementById('cnm-inspector-results');
    if (studentSearchInput && studentSelect) {
        studentSearchInput.addEventListener('input', function() {
            var q = studentSearchInput.value.trim().toLowerCase();
            Array.prototype.forEach.call(studentSelect.options, function(opt, idx) {
                if (idx === 0) return;
                opt.hidden = !!(q && opt.textContent.toLowerCase().indexOf(q) === -1);
            });
        });
    }
    if (loadProgressBtn && studentSelect && resultsBox) {
        loadProgressBtn.addEventListener('click', function() {
            var studentId = studentSelect.value;
            if (!studentId) { showAdminToast('Please select a student first.', true); return; }
            loadProgressBtn.disabled = true;
            loadProgressBtn.textContent = 'Loading...';

            fetch('/wp-json/cnm-dashboard/v1/courses/admin/student-progress/' + encodeURIComponent(studentId), {
                headers: restHeaders
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                loadProgressBtn.disabled = false;
                loadProgressBtn.textContent = 'Load Progress';
                if (d.success) {
                    resultsBox.style.display = 'block';
                    var sum = d.summary || {};
                    var courses = d.courses || [];
                    var html = '<div style="color: #fff; font-size: 14px; margin-bottom: 12px;"><strong>Student #' + escapeHtml(studentId) + ' Summary:</strong></div>';
                    html += '<div style="display: flex; gap: 16px; margin-bottom: 16px;">';
                    html += '<div style="background: rgba(255,255,255,0.05); padding: 8px 14px; border-radius: 4px;"><span style="color: #94a3b8; font-size: 11px;">Enrolled Courses:</span> <strong style="color: #D6AF36;">' + escapeHtml(sum.enrolled_courses_count || courses.length) + '</strong></div>';
                    html += '<div style="background: rgba(255,255,255,0.05); padding: 8px 14px; border-radius: 4px;"><span style="color: #94a3b8; font-size: 11px;">Completed Lectures:</span> <strong style="color: #34d399;">' + escapeHtml(sum.completed_lectures_count || 0) + '</strong></div>';
                    html += '</div>';

                    if (courses.length === 0) {
                        html += '<p style="color: #94a3b8; font-size: 12px;">No active accessible courses for this student.</p>';
                    } else {
                        html += '<table style="width: 100%; border-collapse: collapse; font-size: 12px; color: #cbd5e1;">';
                        html += '<tr style="border-bottom: 1px solid rgba(255,255,255,0.1); text-align: left;"><th style="padding: 6px;">Course</th><th style="padding: 6px;">Program</th><th style="padding: 6px;">Lessons</th><th style="padding: 6px;">Progress</th></tr>';
                        courses.forEach(function(c) {
                            html += '<tr style="border-bottom: 1px solid rgba(255,255,255,0.04);">';
                            html += '<td style="padding: 6px; color: #fff;">' + escapeHtml(c.title) + '</td>';
                            html += '<td style="padding: 6px;">' + escapeHtml((c.product_code || '').toUpperCase()) + '</td>';
                            html += '<td style="padding: 6px;">' + escapeHtml(c.completed_lessons) + ' / ' + escapeHtml(c.total_lessons) + '</td>';
                            html += '<td style="padding: 6px; color: #34d399;">' + escapeHtml(c.progress_percent) + '%</td>';
                            html += '</tr>';
                        });
                        html += '</table>';
                    }
                    resultsBox.innerHTML = html;
                } else {
                    showAdminToast('Failed: ' + (d.message || d.error || 'Unable to load progress.'), true);
                }
            })
            .catch(function(err) {
                loadProgressBtn.disabled = false;
                loadProgressBtn.textContent = 'Load Progress';
                showAdminToast('Network error: ' + err.message, true);
            });
        });
    }

    // =========================================================================
    // 8. Learning Checkpoint Management Logic
    // =========================================================================
    var checkpointModal = document.getElementById('cnm-checkpoint-modal');
    var chkLessonIdInput = document.getElementById('cnm-chk-lesson-id');
    var chkIdInput = document.getElementById('cnm-chk-id');
    var chkTitleInput = document.getElementById('cnm-chk-title');
    var chkPassingInput = document.getElementById('cnm-chk-passing-percentage');
    var chkStatusBadge = document.getElementById('cnm-chk-status-badge');
    var chkQuestionsList = document.getElementById('cnm-chk-questions-list');
    var chkAlertError = document.getElementById('cnm-chk-alert-error');
    var chkAlertSuccess = document.getElementById('cnm-chk-alert-success');
    var btnAddQuestion = document.getElementById('cnm-btn-add-checkpoint-question');
    var btnPublishCheckpoint = document.getElementById('cnm-btn-publish-checkpoint-submit');
    var btnUnpublishCheckpoint = document.getElementById('cnm-btn-unpublish-checkpoint-submit');
    var btnCloseChkModal = document.getElementById('cnm-btn-close-checkpoint-modal');
    var btnCancelChk = document.getElementById('cnm-btn-cancel-checkpoint');
    var checkpointForm = document.getElementById('cnm-checkpoint-form');

    function closeCheckpointModal() {
        if (checkpointModal) checkpointModal.style.display = 'none';
    }
    if (btnCloseChkModal) btnCloseChkModal.addEventListener('click', closeCheckpointModal);
    if (btnCancelChk) btnCancelChk.addEventListener('click', closeCheckpointModal);

    function createQuestionCardHtml(q, qIndex) {
        var num = qIndex + 1;
        var qId = q.id || '';
        var promptText = q.question_text || '';
        var choices = q.choices || [
            { id: 'A', text: '' },
            { id: 'B', text: '' },
            { id: 'C', text: '' },
            { id: 'D', text: '' }
        ];
        var correctChoice = q.correct_choice_id || 'A';
        var explanation = q.explanation || '';
        var topicId = q.topic_id || '';

        var html = '<div class="cnm-chk-q-card" data-q-index="' + qIndex + '" style="background: #0f141a; border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 18px; position: relative;">';
        html += '<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">';
        html += '<strong style="color: #D6AF36; font-size: 13.5px;">Question #' + num + '</strong>';
        html += '<button type="button" class="cnm-btn-remove-q" style="background: rgba(239,68,68,0.12); color: #f87171; border: 1px solid rgba(239,68,68,0.25); border-radius: 4px; padding: 3px 8px; font-size: 11px; cursor: pointer;">Remove</button>';
        html += '</div>';

        html += '<input type="hidden" class="cnm-q-id" value="' + escapeHtml(qId) + '">';

        html += '<div style="margin-bottom: 12px;">';
        html += '<label style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 4px;">Question Prompt Text *</label>';
        html += '<textarea class="cnm-q-prompt" required rows="2" style="width: 100%; box-sizing: border-box; background: #161c24; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 7px 10px; font-size: 13px;">' + escapeHtml(promptText) + '</textarea>';
        html += '</div>';

        html += '<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 12px;">';
        ['A', 'B', 'C', 'D'].forEach(function(letter, idx) {
            var chVal = (choices[idx] && choices[idx].text) ? choices[idx].text : '';
            var isChecked = correctChoice === letter ? 'checked' : '';
            html += '<div style="display: flex; align-items: center; gap: 8px; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 5px; padding: 6px 10px;">';
            html += '<input type="radio" name="chk_correct_choice_' + qIndex + '" value="' + letter + '" ' + isChecked + ' class="cnm-q-correct-radio" title="Mark as correct answer">';
            html += '<strong style="color: #D6AF36; font-size: 12px; width: 14px;">' + letter + '</strong>';
            html += '<input type="text" class="cnm-q-choice-text" data-choice-id="' + letter + '" value="' + escapeHtml(chVal) + '" placeholder="Choice ' + letter + '" required style="flex: 1; background: transparent; color: #fff; border: none; font-size: 12.5px;">';
            html += '</div>';
        });
        html += '</div>';

        html += '<div style="margin-bottom: 12px;">';
        html += '<label style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 4px;">Explanation (Shown to students after submission) *</label>';
        html += '<textarea class="cnm-q-explanation" required rows="2" placeholder="Step-by-step conceptual solution and explanation..." style="width: 100%; box-sizing: border-box; background: #161c24; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 7px 10px; font-size: 12.5px;">' + escapeHtml(explanation) + '</textarea>';
        html += '</div>';

        html += '</div>';
        return html;
    }

    // Delegate Click to Open Checkpoint Modal
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-manage-checkpoint');
        if (!btn) return;
        var lessonId = btn.getAttribute('data-lesson-id');
        var lessonTitle = btn.getAttribute('data-lesson-title');

        chkAlertError.style.display = 'none';
        chkAlertSuccess.style.display = 'none';
        chkLessonIdInput.value = lessonId;
        chkIdInput.value = '';
        chkTitleInput.value = 'Checkpoint: ' + lessonTitle;
        document.getElementById('cnm-chk-lesson-title-display').textContent = lessonTitle;
        chkQuestionsList.innerHTML = '<div style="color: #94a3b8; font-size: 13px;">Loading checkpoint...</div>';
        checkpointModal.style.display = 'block';

        fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/checkpoint', { headers: restHeaders })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            chkQuestionsList.innerHTML = '';
            var chk = d.checkpoint;
            if (chk) {
                chkIdInput.value = chk.id;
                chkTitleInput.value = chk.title;
                chkPassingInput.value = chk.passing_percentage;
                chkStatusBadge.textContent = chk.status === 'published' ? '● Published' : '○ Draft';
                chkStatusBadge.style.color = chk.status === 'published' ? '#34d399' : '#94a3b8';
                if (chk.status === 'published') {
                    btnPublishCheckpoint.style.display = 'none';
                    btnUnpublishCheckpoint.style.display = 'inline-block';
                } else {
                    btnPublishCheckpoint.style.display = 'inline-block';
                    btnUnpublishCheckpoint.style.display = 'none';
                }
                var questions = chk.questions || [];
                if (questions.length === 0) {
                    chkQuestionsList.innerHTML = createQuestionCardHtml({}, 0);
                } else {
                    questions.forEach(function(q, idx) {
                        chkQuestionsList.insertAdjacentHTML('beforeend', createQuestionCardHtml(q, idx));
                    });
                }
            } else {
                chkTitleInput.value = 'Checkpoint: ' + lessonTitle;
                chkPassingInput.value = '70';
                chkStatusBadge.textContent = '○ Draft';
                chkStatusBadge.style.color = '#94a3b8';
                btnPublishCheckpoint.style.display = 'none';
                btnUnpublishCheckpoint.style.display = 'none';
                chkQuestionsList.innerHTML = createQuestionCardHtml({}, 0);
            }
        })
        .catch(function(err) {
            chkQuestionsList.innerHTML = createQuestionCardHtml({}, 0);
        });
    });

    // Add Question Button Click
    if (btnAddQuestion) {
        btnAddQuestion.addEventListener('click', function() {
            var currentCount = chkQuestionsList.querySelectorAll('.cnm-chk-q-card').length;
            chkQuestionsList.insertAdjacentHTML('beforeend', createQuestionCardHtml({}, currentCount));
        });
    }

    // Remove Question Button Click (Event delegation)
    if (chkQuestionsList) {
        chkQuestionsList.addEventListener('click', function(e) {
            if (e.target.classList.contains('cnm-btn-remove-q')) {
                var card = e.target.closest('.cnm-chk-q-card');
                if (card) {
                    card.remove();
                    // Re-index remaining questions
                    var cards = chkQuestionsList.querySelectorAll('.cnm-chk-q-card');
                    cards.forEach(function(c, idx) {
                        c.setAttribute('data-q-index', idx);
                        var heading = c.querySelector('strong');
                        if (heading) heading.textContent = 'Question #' + (idx + 1);
                        var radios = c.querySelectorAll('.cnm-q-correct-radio');
                        radios.forEach(function(r) { r.name = 'chk_correct_choice_' + idx; });
                    });
                }
            }
        });
    }

    // Helper to gather checkpoint questions payload
    function getCheckpointPayload() {
        var lessonId = chkLessonIdInput.value;
        var title = chkTitleInput.value;
        var passingPercentage = parseFloat(chkPassingInput.value) || 70;
        var cards = chkQuestionsList.querySelectorAll('.cnm-chk-q-card');
        var questions = [];

        cards.forEach(function(card, idx) {
            var qId = card.querySelector('.cnm-q-id').value;
            var promptText = card.querySelector('.cnm-q-prompt').value;
            var explanation = card.querySelector('.cnm-q-explanation').value;
            var checkedRadio = card.querySelector('.cnm-q-correct-radio:checked');
            var correctChoice = checkedRadio ? checkedRadio.value : 'A';

            var choices = [];
            var choiceInputs = card.querySelectorAll('.cnm-q-choice-text');
            choiceInputs.forEach(function(ci) {
                choices.push({
                    id: ci.getAttribute('data-choice-id'),
                    text: ci.value
                });
            });

            questions.push({
                id: qId ? parseInt(qId, 10) : null,
                question_text: promptText,
                choices: choices,
                correct_choice_id: correctChoice,
                explanation: explanation,
                sort_order: idx + 1
            });
        });

        return {
            title: title,
            passing_percentage: passingPercentage,
            questions: questions
        };
    }

    // Save Checkpoint Submit
    if (checkpointForm) {
        checkpointForm.addEventListener('submit', function(e) {
            e.preventDefault();
            chkAlertError.style.display = 'none';
            chkAlertSuccess.style.display = 'none';

            var lessonId = chkLessonIdInput.value;
            var payload = getCheckpointPayload();
            var saveBtn = document.getElementById('cnm-btn-save-checkpoint-submit');
            saveBtn.disabled = true;
            saveBtn.textContent = 'Saving...';

            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/checkpoint', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify(payload)
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Save Checkpoint';
                if (!d.success) {
                    throw new Error(d.message || d.error || 'Failed to save checkpoint.');
                }
                chkIdInput.value = d.checkpoint.id;
                chkAlertSuccess.textContent = 'Checkpoint saved successfully.';
                chkAlertSuccess.style.display = 'block';
                btnPublishCheckpoint.style.display = 'inline-block';
            })
            .catch(function(err) {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Save Checkpoint';
                chkAlertError.textContent = err.message;
                chkAlertError.style.display = 'block';
            });
        });
    }

    // Publish Checkpoint Button Click
    if (btnPublishCheckpoint) {
        btnPublishCheckpoint.addEventListener('click', function() {
            var chkId = chkIdInput.value;
            if (!chkId) {
                // Trigger save first if not saved yet
                checkpointForm.dispatchEvent(new Event('submit', { cancelable: true }));
                return;
            }

            chkAlertError.style.display = 'none';
            chkAlertSuccess.style.display = 'none';
            btnPublishCheckpoint.disabled = true;
            btnPublishCheckpoint.textContent = 'Publishing...';

            fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/publish', {
                method: 'POST',
                headers: restHeaders
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btnPublishCheckpoint.disabled = false;
                btnPublishCheckpoint.textContent = '● Publish Checkpoint';
                if (!d.success) {
                    throw new Error(d.message || d.error || 'Failed to publish checkpoint.');
                }
                chkStatusBadge.textContent = '● Published';
                chkStatusBadge.style.color = '#34d399';
                btnPublishCheckpoint.style.display = 'none';
                btnUnpublishCheckpoint.style.display = 'inline-block';
                chkAlertSuccess.textContent = 'Checkpoint published! Now live for enrolled students.';
                chkAlertSuccess.style.display = 'block';
            })
            .catch(function(err) {
                btnPublishCheckpoint.disabled = false;
                btnPublishCheckpoint.textContent = '● Publish Checkpoint';
                chkAlertError.textContent = err.message;
                chkAlertError.style.display = 'block';
            });
        });
    }

    // Unpublish Checkpoint Button Click
    if (btnUnpublishCheckpoint) {
        btnUnpublishCheckpoint.addEventListener('click', function() {
            var chkId = chkIdInput.value;
            if (!chkId) return;

            btnUnpublishCheckpoint.disabled = true;
            btnUnpublishCheckpoint.textContent = 'Reverting...';

            fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/unpublish', {
                method: 'POST',
                headers: restHeaders
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btnUnpublishCheckpoint.disabled = false;
                btnUnpublishCheckpoint.textContent = '○ Revert to Draft';
                if (!d.success) {
                    throw new Error(d.message || d.error || 'Failed to unpublish checkpoint.');
                }
                chkStatusBadge.textContent = '○ Draft';
                chkStatusBadge.style.color = '#94a3b8';
                btnPublishCheckpoint.style.display = 'inline-block';
                btnUnpublishCheckpoint.style.display = 'none';
                chkAlertSuccess.textContent = 'Checkpoint reverted to draft.';
                chkAlertSuccess.style.display = 'block';
            })
            .catch(function(err) {
                btnUnpublishCheckpoint.disabled = false;
                btnUnpublishCheckpoint.textContent = '○ Revert to Draft';
                chkAlertError.textContent = err.message;
                chkAlertError.style.display = 'block';
            });
        });
    }
});
</script>
