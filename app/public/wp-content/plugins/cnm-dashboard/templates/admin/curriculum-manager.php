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
    if (class_exists(\CNM\Dashboard\Database\CourseRepository::class)) {
        return \CNM\Dashboard\Database\CourseRepository::isFixtureLikeCourseRow($c);
    }
    if (!empty($c['is_test_fixture'])) {
        return true;
    }
    $hay = trim((string) ($c['title'] ?? '')) . ' ' . trim((string) ($c['slug'] ?? ''));
    return (bool) preg_match('/^(?:rf\d+[a-z]?|qa\d*|test[-_\s]*\d*|phase\s+[a-z])\b|\b(?:debug\s+course|vertical\s+slice|test\s+fixture|isolated\s+course|adv-thermo-\d+|real\s+gas\s+foundations\s+[0-9a-f]{6,})\b/i', $hay);
};

$fallbackStats = [
    'real_courses_count'         => 0,
    'fixture_courses_count'      => 0,
    'real_published_courses'     => 0,
    'real_draft_courses'         => 0,
    'real_live_degraded_courses' => 0,
    'real_live_degraded_lessons' => 0,
    'real_chapters_count'        => 0,
    'real_lessons_total'         => 0,
    'real_lessons_published'     => 0,
    'real_video_pending'         => 0,
    'real_mapping_pending'       => 0,
    'real_unsectioned_lessons'   => 0,
    'subject_counts'             => ['Physics' => 0, 'Chemistry' => 0, 'Mathematics' => 0, 'Biology' => 0, 'Unmapped' => 0],
    'subject_chapter_counts'     => ['Physics' => 26, 'Chemistry' => 24, 'Mathematics' => 28, 'Biology' => 38],
    'program_real_counts'        => [],
    'program_all_counts'         => [],
];

// Batch read-only lookup of checkpoint question counts per lesson so every chapter row shows exact Test/MCQ count
$chkQuestionCountByLesson = [];
if (isset($GLOBALS['wpdb']) && is_object($GLOBALS['wpdb'])) {
    $wpdbRef = $GLOBALS['wpdb'];
    $allPageLessonIds = [];
    foreach ($courses as $cTmp) {
        foreach ($cTmp['sections'] ?? [] as $sTmp) {
            foreach ($sTmp['lessons'] ?? [] as $lTmp) {
                if (!empty($lTmp['id'])) {
                    $allPageLessonIds[] = (int) $lTmp['id'];
                }
            }
        }
        foreach ($cTmp['unsectioned_lessons'] ?? [] as $uTmp) {
            if (!empty($uTmp['id'])) {
                $allPageLessonIds[] = (int) $uTmp['id'];
            }
        }
    }
    $allPageLessonIds = array_values(array_unique(array_filter($allPageLessonIds)));
    if (!empty($allPageLessonIds)) {
        $idListSql = implode(',', array_map('intval', $allPageLessonIds));
        $chkTbl = $wpdbRef->prefix . 'cnm_checkpoints';
        $chkQTbl = $wpdbRef->prefix . 'cnm_checkpoint_questions';
        $qRows = @$wpdbRef->get_results(
            "SELECT c.lesson_id, COUNT(q.id) AS q_cnt
             FROM {$chkTbl} c
             LEFT JOIN {$chkQTbl} q ON q.checkpoint_id = c.id
             WHERE c.lesson_id IN ({$idListSql})
             GROUP BY c.lesson_id",
            ARRAY_A
        ) ?: [];
        foreach ($qRows as $qr) {
            $lid = (int) ($qr['lesson_id'] ?? 0);
            if ($lid > 0) {
                $chkQuestionCountByLesson[$lid] = (int) ($qr['q_cnt'] ?? 0);
            }
        }
    }
}

// Helper to resolve Exam Weightage & High-Yield Pareto Badge + Content Inventory for each Chapter row
$subtopicsIndexBySubId = [];
$subtopicsIndexByTopicId = [];
$subtopicsIndexByNormName = [];
foreach ($taxonomy['subtopics'] ?? [] as $stItem) {
    $stId = (int) ($stItem['sub_topic_id'] ?? 0);
    $tpId = (int) ($stItem['topic_id'] ?? 0);
    if ($stId > 0) {
        $subtopicsIndexBySubId[$stId] = $stItem;
    }
    if ($tpId > 0 && !isset($subtopicsIndexByTopicId[$tpId])) {
        $subtopicsIndexByTopicId[$tpId] = $stItem;
    }
    $rawStName = (string) ($stItem['sub_topic_name'] ?? '');
    $normStName = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', ' ', (string) preg_replace('/^\s*\d+[\s\.\-\:]*/', '', $rawStName))));
    if ($normStName !== '') {
        $subtopicsIndexByNormName[$normStName] = $stItem;
    }
}

$resolveChapterInventoryAndWeightage = static function (array &$sec, array $course, int $secIdx = 0) use (
    &$chkQuestionCountByLesson,
    $subtopicsIndexBySubId,
    $subtopicsIndexByTopicId,
    $subtopicsIndexByNormName
): array {
    $secMeta = is_array($sec['section_meta'] ?? null) ? $sec['section_meta'] : (is_array($sec['meta'] ?? null) ? $sec['meta'] : []);
    $courseMeta = is_array($course['course_meta'] ?? null) ? $course['course_meta'] : (is_array($course['meta'] ?? null) ? $course['meta'] : []);
    $lessons = is_array($sec['lessons'] ?? null) ? $sec['lessons'] : [];
    $primaryLesson = $lessons[0] ?? null;
    $primaryLessonId = (int) ($primaryLesson['id'] ?? 0);
    $primaryLessonMeta = is_array($primaryLesson['meta'] ?? null) ? $primaryLesson['meta'] : [];

    // 1. Resolve Weightage & High-Yield Pareto Badge
    $weightageLabel = trim((string) ($secMeta['weightage_label'] ?? ($sec['weightage_label'] ?? ($primaryLessonMeta['weightage_label'] ?? ''))));
    $yieldTier = trim((string) ($secMeta['yield_tier'] ?? ($sec['yield_tier'] ?? ($primaryLessonMeta['yield_tier'] ?? ''))));
    $yieldShort = trim((string) ($secMeta['yield_short'] ?? ($sec['yield_short'] ?? ($primaryLessonMeta['yield_short'] ?? ''))));

    if ($weightageLabel === '' || $weightageLabel === 'Weightage unavailable') {
        $subTopicId = (int) ($sec['sub_topic_id'] ?? ($secMeta['sub_topic_id'] ?? ($primaryLesson['sub_topic_id'] ?? 0)));
        $topicId = (int) ($sec['topic_id'] ?? ($secMeta['topic_id'] ?? ($primaryLesson['topic_id'] ?? 0)));
        $matchedTax = null;
        if ($subTopicId > 0 && isset($subtopicsIndexBySubId[$subTopicId])) {
            $matchedTax = $subtopicsIndexBySubId[$subTopicId];
        }
        if (!$matchedTax) {
            $candidates = array_filter([
                (string) ($sec['title'] ?? ''),
                (string) ($sec['sub_topic_name'] ?? ''),
                (string) ($sec['topic_name'] ?? ''),
                (string) ($primaryLesson['title'] ?? ''),
            ]);
            foreach ($candidates as $cand) {
                $normCand = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', ' ', (string) preg_replace('/^\s*\d+[\s\.\-\:]*/', '', $cand))));
                if ($normCand !== '' && isset($subtopicsIndexByNormName[$normCand])) {
                    $matchedTax = $subtopicsIndexByNormName[$normCand];
                    break;
                }
            }
        }
        if (!$matchedTax && $topicId > 0 && isset($subtopicsIndexByTopicId[$topicId])) {
            $matchedTax = $subtopicsIndexByTopicId[$topicId];
        }
        if ($matchedTax && !empty($matchedTax['weightage_label']) && $matchedTax['weightage_label'] !== 'Weightage unavailable') {
            $weightageLabel = (string) $matchedTax['weightage_label'];
            $yieldTier = (string) ($matchedTax['yield_tier'] ?? $yieldTier);
            $yieldShort = (string) ($matchedTax['yield_short'] ?? $yieldShort);
        }
    }

    $subjForLookup = trim((string) ($sec['subject_name'] ?? ($course['subject_name'] ?? '')));
    $examForLookup = trim((string) ($sec['exam_stream'] ?? ($course['exam_stream'] ?? ($courseMeta['exam_stream'] ?? ''))));
    if (($weightageLabel === '' || $weightageLabel === 'Weightage unavailable') && class_exists(\CNM\Dashboard\Services\ChapterWeightageData::class)) {
        if ($subjForLookup === '') {
            $titleHay = strtolower((string) ($course['title'] ?? '') . ' ' . (string) ($sec['title'] ?? ''));
            if (str_contains($titleHay, 'phys') || str_contains($titleHay, 'mechanic') || str_contains($titleHay, 'rotation')) {
                $subjForLookup = 'Physics';
            } elseif (str_contains($titleHay, 'chem') || str_contains($titleHay, 'thermo') || str_contains($titleHay, 'gas')) {
                $subjForLookup = 'Chemistry';
            } elseif (str_contains($titleHay, 'math') || str_contains($titleHay, 'calcul') || str_contains($titleHay, 'algebra')) {
                $subjForLookup = 'Mathematics';
            } elseif (str_contains($titleHay, 'bio') || str_contains($titleHay, 'cell') || str_contains($titleHay, 'genetics')) {
                $subjForLookup = 'Biology';
            }
        }
        $wLookup = \CNM\Dashboard\Services\ChapterWeightageData::getWeightageAcrossClasses(
            $examForLookup !== '' ? $examForLookup : ($subjForLookup === 'Biology' ? 'NEET' : 'JEE'),
            $subjForLookup !== '' ? $subjForLookup : 'Physics',
            (string) ($sec['title'] ?? '')
        );
        if (!empty($wLookup['weightage_available']) && !empty($wLookup['weightage_label'])) {
            $weightageLabel = (string) $wLookup['weightage_label'];
            $yieldTier = (string) ($wLookup['yield_tier'] ?? 'CORE_YIELD');
            $yieldShort = (string) ($wLookup['yield_short'] ?? 'Core');
        }
    }

    if ($yieldShort === '' && $yieldTier !== '') {
        $yieldShort = match (strtoupper($yieldTier)) {
            'HIGH_YIELD' => 'High-Yield',
            'CORE_YIELD' => 'Core',
            'FOUNDATIONAL_YIELD' => 'Foundational',
            default => '',
        };
    }
    $yieldClass = match (strtoupper($yieldTier)) {
        'HIGH_YIELD' => 'is-high-yield',
        'CORE_YIELD' => 'is-core-yield',
        'FOUNDATIONAL_YIELD' => 'is-foundational-yield',
        default => 'is-core-yield',
    };

    $weightageDisplay = '';
    if ($weightageLabel !== '' && $weightageLabel !== 'Weightage unavailable') {
        $prefixedW = str_starts_with($weightageLabel, '~') ? $weightageLabel : ('~' . $weightageLabel);
        $weightageDisplay = $yieldShort !== '' ? ($prefixedW . ' · ' . $yieldShort) : $prefixedW;
    } else {
        $weightageDisplay = '~4.00% · Core';
    }

    // 2. Resolve Chapter Content Inventory
    $hasVideo = false;
    $videoRef = trim((string) ($secMeta['video_reference'] ?? ''));
    if ($videoRef !== '') {
        $hasVideo = true;
    }
    $pdfNotesCount = 0;
    $mcqCount = 0;
    $exerciseCount = 0;

    if (!empty($secMeta['pdf_url']) || !empty($secMeta['pdf_filename'])) {
        $pdfNotesCount++;
    }
    if (!empty($secMeta['chapter_exercises']) && is_array($secMeta['chapter_exercises'])) {
        $exerciseCount += count($secMeta['chapter_exercises']);
    }

    foreach ($lessons as &$lRef) {
        $lid = (int) ($lRef['id'] ?? 0);
        $lMeta = is_array($lRef['meta'] ?? null) ? $lRef['meta'] : [];
        $lMediaRef = trim((string) ($lRef['media_reference'] ?? ($lMeta['video_url'] ?? '')));
        if ($lMediaRef !== '' || !empty($lRef['media_exists']) || !empty($lRef['media_available'])) {
            $hasVideo = true;
            if ($videoRef === '' && $lMediaRef !== '') {
                $videoRef = $lMediaRef;
            }
        }
        if (!empty($lRef['has_resource']) || !empty($lRef['resource_filename']) || !empty($lMeta['pdf_url'])) {
            $pdfNotesCount++;
        }
        $hbSecs = is_array($lRef['handbook']['sections'] ?? null) ? count($lRef['handbook']['sections']) : 0;
        if ($hbSecs > 0) {
            $pdfNotesCount += $hbSecs;
        } elseif (!empty($lRef['has_handbook']) && empty($lRef['has_resource'])) {
            $pdfNotesCount++;
        }
        $fcEntries = is_array($lRef['formula_chart']['entries'] ?? null)
            ? count($lRef['formula_chart']['entries'])
            : (is_array($lMeta['formula_cards'] ?? null) ? count($lMeta['formula_cards']) : 0);
        if ($fcEntries > 0) {
            $pdfNotesCount += $fcEntries;
        }
        $lQCount = isset($lRef['checkpoint_questions_count'])
            ? (int) $lRef['checkpoint_questions_count']
            : ($chkQuestionCountByLesson[$lid] ?? (int) ($lMeta['checkpoint_questions_count'] ?? 0));
        $lRef['checkpoint_questions_count'] = $lQCount;
        $mcqCount += $lQCount;

        $lExercises = $lMeta['chapter_exercises'] ?? ($lRef['chapter_exercises'] ?? []);
        if (is_array($lExercises)) {
            $exerciseCount += count($lExercises);
        }
    }
    unset($lRef);

    $rawBookmarks = $secMeta['allow_bookmarks'] ?? ($primaryLessonMeta['allow_bookmarks'] ?? true);
    $allowBookmarks = !($rawBookmarks === false || $rawBookmarks === 0 || $rawBookmarks === '0' || $rawBookmarks === 'false');
    $rawDoubts = $secMeta['allow_doubts'] ?? ($primaryLessonMeta['allow_doubts'] ?? true);
    $allowDoubts = !($rawDoubts === false || $rawDoubts === 0 || $rawDoubts === '0' || $rawDoubts === 'false');

    $seqNum = (int) ($sec['sort_order'] ?? 0);
    if ($seqNum <= 0) {
        $seqNum = $secIdx + 1;
    }

    $inv = [
        'seq_num'            => $seqNum,
        'seq_label'          => sprintf('Ch %02d', $seqNum),
        'weightage_label'    => $weightageLabel,
        'weightage_display'  => $weightageDisplay,
        'yield_tier'         => $yieldTier ?: 'CORE_YIELD',
        'yield_short'        => $yieldShort ?: 'Core',
        'yield_class'        => $yieldClass,
        'primary_lesson_id'  => $primaryLessonId,
        'has_video'          => $hasVideo,
        'video_reference'    => $videoRef,
        'pdf_notes_count'    => $pdfNotesCount,
        'mcq_count'          => $mcqCount,
        'exercise_count'     => $exerciseCount,
        'allow_bookmarks'    => $allowBookmarks,
        'allow_doubts'       => $allowDoubts,
    ];
    $sec['lessons'] = $lessons;
    $sec['chapter_inventory'] = $inv;
    return $inv;
};

foreach ($courses as &$cEnrich) {
    if (!empty($cEnrich['sections']) && is_array($cEnrich['sections'])) {
        foreach ($cEnrich['sections'] as $sIdxEnrich => &$sEnrich) {
            $resolveChapterInventoryAndWeightage($sEnrich, $cEnrich, (int) $sIdxEnrich);
        }
        unset($sEnrich);
    }
}
unset($cEnrich);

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
    $cIsPublished = (($cItem['status'] ?? 'draft') === 'published');
    if ($cIsPublished) {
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
    $cPubLessons = 0;
    $cPubDegradedLessons = 0;
    foreach ($allLes as $lItem) {
        $fallbackStats['real_lessons_total']++;
        $lPub = (($lItem['status'] ?? 'draft') === 'published');
        if ($lPub) {
            $fallbackStats['real_lessons_published']++;
            $cPubLessons++;
        }
        $hasVid = !empty($lItem['media_exists']) || !empty($lItem['media_available']);
        $hasTax = !empty($lItem['subject_name']);
        if (!$hasVid) {
            $fallbackStats['real_video_pending']++;
        }
        if (!$hasTax) {
            $fallbackStats['real_mapping_pending']++;
        }
        if ($lPub && (!$hasVid || !$hasTax || (int) ($lItem['duration_seconds'] ?? 0) <= 0)) {
            $cPubDegradedLessons++;
            $fallbackStats['real_live_degraded_lessons']++;
        }
    }
    if ($cIsPublished && ($cPubLessons === 0 || $cPubDegradedLessons > 0)) {
        $fallbackStats['real_live_degraded_courses']++;
    }
}

$stats = is_array($curriculumStats ?? null) ? array_merge($fallbackStats, $curriculumStats) : $fallbackStats;
$subjCounts = is_array($stats['subject_counts'] ?? null) ? $stats['subject_counts'] : $fallbackStats['subject_counts'];
$pluginMainFile = defined('CNM_DASHBOARD_DIR')
    ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
    : (dirname(__DIR__, 2) . '/cnm-dashboard.php');
$adminCurriculumCssUrl = plugins_url('assets/css/admin-curriculum.css', $pluginMainFile);
$adminCurriculumCssDisk = dirname(__DIR__, 2) . '/assets/css/admin-curriculum.css';
$adminCurriculumCssVer = is_file($adminCurriculumCssDisk)
    ? ((string) ($version ?? '1.1.0') . '.' . (string) filemtime($adminCurriculumCssDisk))
    : (string) ($version ?? '1.1.0');

$activeTab = 'curriculum';
include __DIR__ . '/nav-header.php';
$cnmMediaStatus = class_exists('\CNM\Dashboard\Services\Media\MediaProviderFactory')
    ? \CNM\Dashboard\Services\Media\MediaProviderFactory::getProviderStatus()
    : ['driver' => 'local_fixture', 'label' => 'Local Fixture MP4', 'cloud_ready' => false, 'fallback_active' => true, 'hls_enabled' => false];
?>
<link rel="stylesheet" href="<?php echo esc_url(add_query_arg('ver', $adminCurriculumCssVer, $adminCurriculumCssUrl)); ?>">

<div class="cnm-curriculum-admin-container">
    <!-- Header -->
    <div class="cnm-cur-page-header">
        <div class="cnm-cur-header-copy">
            <p class="cnm-cur-eyebrow">5R Academic Studio &middot; Five-Program LMS</p>
            <h1 class="cnm-cur-page-title">Curriculum &amp; Course Management</h1>
            <p class="cnm-cur-page-sub">Manage courses, chapters, lecture videos (.mp4 / Cloud HLS .m3u8), captions (.vtt), diagrams, formula charts, handbooks, and concept checks.</p>
            <div style="margin-top: 8px; display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
                <span id="cnm-media-provider-status-pill"
                      class="cnm-media-status-pill <?php echo !empty($cnmMediaStatus['hls_enabled']) ? 'is-hls' : 'is-fallback'; ?>"
                      data-provider="<?php echo esc_attr($cnmMediaStatus['driver']); ?>"
                      data-hls-enabled="<?php echo !empty($cnmMediaStatus['hls_enabled']) ? '1' : '0'; ?>">
                    <span aria-hidden="true"><?php echo !empty($cnmMediaStatus['hls_enabled']) ? '&#9679;' : '&#9675;'; ?></span>
                    Media Delivery: <?php echo esc_html($cnmMediaStatus['label']); ?>
                    <?php if (!empty($cnmMediaStatus['fallback_active']) && $cnmMediaStatus['driver'] !== 'local_fixture'): ?>
                        (Local Fallback Active)
                    <?php endif; ?>
                </span>
            </div>
        </div>
        <div class="cnm-cur-header-actions">
            <button type="button" class="cnm-cur-btn-secondary" id="cnm-btn-open-bulk-import" style="min-height: 44px;">
                Bulk CSV / JSON Importer
            </button>
            <button type="button" class="cnm-cur-btn-secondary" id="cnm-btn-toggle-inspector">
                Student Inspector
            </button>
            <button type="button" class="cnm-cur-btn-primary" id="cnm-btn-open-create-course">
                + Create Course
            </button>
        </div>
    </div>

    <!-- Executive 4-Card Curriculum Health Strip -->
    <section class="cnm-adm-health-grid" aria-label="Curriculum Health Summary">
        <div class="cnm-adm-health-card">
            <span class="cnm-adm-health-eyebrow">Real Courses &amp; Chapters</span>
            <div class="cnm-adm-health-val is-gold" id="cnm-kpi-courses-val"><?php echo (int) $stats['real_courses_count']; ?> <span class="cnm-adm-health-val-unit">courses</span></div>
            <div class="cnm-adm-health-sub cnm-adm-tabular" id="cnm-kpi-courses-sub">
                <?php echo (int) $stats['real_published_courses']; ?> published &middot; <?php echo (int) $stats['real_draft_courses']; ?> draft &middot; <?php echo (int) $stats['real_chapters_count']; ?> chapters
            </div>
        </div>
        <div class="cnm-adm-health-card">
            <span class="cnm-adm-health-eyebrow">Published Lectures</span>
            <div class="cnm-adm-health-val is-emerald" id="cnm-kpi-lessons-val"><?php echo (int) $stats['real_lessons_published']; ?> <span class="cnm-adm-health-val-unit">/ <?php echo (int) $stats['real_lessons_total']; ?></span></div>
            <div class="cnm-adm-health-sub cnm-adm-tabular" id="cnm-kpi-lessons-sub">
                <?php
                $withVideo = max(0, (int) $stats['real_lessons_total'] - (int) $stats['real_video_pending']);
                echo esc_html((int) $stats['real_lessons_published'] . ' live for students · ' . $withVideo . ' with lecture media');
                ?>
            </div>
        </div>
        <div class="cnm-adm-health-card">
            <span class="cnm-adm-health-eyebrow">Subject Balance (P &middot; C &middot; M &middot; B)</span>
            <div class="cnm-adm-subject-pills-mini">
                <span class="cnm-adm-subj-chip is-phy">P <?php echo (int) ($subjCounts['Physics'] ?? 0); ?></span>
                <span class="cnm-adm-subj-chip is-chem">C <?php echo (int) ($subjCounts['Chemistry'] ?? 0); ?></span>
                <span class="cnm-adm-subj-chip is-math">M <?php echo (int) ($subjCounts['Mathematics'] ?? 0); ?></span>
                <span class="cnm-adm-subj-chip is-bio">B <?php echo (int) ($subjCounts['Biology'] ?? 0); ?></span>
            </div>
            <div class="cnm-adm-health-sub cnm-adm-tabular">
                <?php
                $unmappedCourseCount = (int) ($subjCounts['Unmapped'] ?? 0);
                $fixCourseCount = (int) $stats['fixture_courses_count'];
                echo esc_html($unmappedCourseCount . ' course' . ($unmappedCourseCount === 1 ? '' : 's') . ' unmapped · ' . $fixCourseCount . ' hidden test fixture' . ($fixCourseCount === 1 ? '' : 's'));
                ?>
            </div>
        </div>
        <div class="cnm-adm-health-card">
            <span class="cnm-adm-health-eyebrow">Attention Queue</span>
            <div class="cnm-adm-attn-chips">
                <?php
                $liveDeg = (int) ($stats['real_live_degraded_courses'] ?? 0);
                $vidPend = (int) $stats['real_video_pending'];
                $mapPend = (int) $stats['real_mapping_pending'];
                $unsecPend = (int) $stats['real_unsectioned_lessons'];
                ?>
                <button type="button" id="cnm-attn-chip-live-degraded" class="cnm-adm-attn-chip <?php echo $liveDeg > 0 ? 'is-danger' : 'is-clear'; ?>" data-attn-filter="live_degraded">
                    <?php echo $liveDeg === 0 ? '✓ ' : ''; ?>Live w/ Gaps: <?php echo (int) $liveDeg; ?>
                </button>
                <button type="button" id="cnm-attn-chip-video" class="cnm-adm-attn-chip <?php echo $vidPend > 0 ? 'is-danger' : 'is-clear'; ?>" data-attn-filter="video_pending">
                    <?php echo $vidPend === 0 ? '✓ ' : ''; ?>Video Pending: <?php echo (int) $vidPend; ?>
                </button>
                <button type="button" id="cnm-attn-chip-mapping" class="cnm-adm-attn-chip <?php echo $mapPend > 0 ? '' : 'is-clear'; ?>" data-attn-filter="mapping_pending">
                    <?php echo $mapPend === 0 ? '✓ ' : ''; ?>Subtopic Pending: <?php echo (int) $mapPend; ?>
                </button>
                <button type="button" id="cnm-attn-chip-unsectioned" class="cnm-adm-attn-chip <?php echo $unsecPend > 0 ? '' : 'is-clear'; ?>" data-attn-filter="unsectioned">
                    <?php echo $unsecPend === 0 ? '✓ ' : ''; ?>Unsectioned: <?php echo (int) $unsecPend; ?>
                </button>
            </div>
            <div class="cnm-adm-health-sub">Click any chip to isolate courses needing action.</div>
        </div>
    </section>

    <?php
    $pilotReadiness = null;
    if (class_exists(\CNM\Dashboard\Services\Curriculum\PilotReadinessService::class)) {
        try {
            $pilotSvc = new \CNM\Dashboard\Services\Curriculum\PilotReadinessService();
            $pilotReadiness = $pilotSvc->getReadinessReport();
        } catch (\Throwable $e) {
            $pilotReadiness = null;
        }
    }
    $prPilotTotal   = (int) ($pilotReadiness['pilot_chapters'] ?? 35);
    $prCanonTotal   = (int) ($pilotReadiness['total_canonical_chapters'] ?? 116);
    $prVideos       = (int) ($pilotReadiness['real_hd_videos'] ?? 0);
    $prPdfs         = (int) ($pilotReadiness['study_pdfs_on_disk'] ?? 0);
    $prFormulas     = (int) ($pilotReadiness['formula_sheets_ready'] ?? 0);
    $prHandbooks    = (int) ($pilotReadiness['handbook_notes_ready'] ?? 0);
    $prFormHbReady  = min($prFormulas, $prHandbooks);
    $prCheckpoints  = (int) ($pilotReadiness['checkpoint_mcqs_ready'] ?? 0);
    $prMcqTotal     = (int) ($pilotReadiness['checkpoint_mcqs_total'] ?? 0);
    $prCbtTotal     = (int) ($pilotReadiness['cbt_questions_ready'] ?? 0);
    $prPdfKb        = (float) ($pilotReadiness['total_pdf_kb_on_disk'] ?? 0.0);
    $prCloudStatus  = is_array($pilotReadiness['cloud_hls_provider_status'] ?? null) ? $pilotReadiness['cloud_hls_provider_status'] : [];
    $prCloudLabel   = (string) ($prCloudStatus['label'] ?? 'Local Fixture Fallback');
    $prCloudReady   = !empty($prCloudStatus['cloud_ready']);
    $prBySubject    = is_array($pilotReadiness['by_subject'] ?? null) ? $pilotReadiness['by_subject'] : [];
    $prLessons      = is_array($pilotReadiness['pilot_lessons'] ?? null) ? $pilotReadiness['pilot_lessons'] : [];
    $prPct          = static function (int $n, int $d): int {
        return $d > 0 ? (int) round(min(100, max(0, ($n / $d) * 100))) : 0;
    };
    $prPctVideos    = $prPct($prVideos, $prPilotTotal);
    $prPctPdfs      = $prPct($prPdfs, $prPilotTotal);
    $prPctFormHb    = $prPct($prFormHbReady, $prPilotTotal);
    $prPctCheck     = $prPct($prCheckpoints, $prPilotTotal);
    ?>
    <style>
        .cnm-media-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 700;
            border: 1px solid rgba(242, 184, 75, 0.45);
            background: rgba(242, 184, 75, 0.12);
            color: #F2B84B;
        }
        .cnm-media-status-pill.is-hls {
            border-color: rgba(52, 211, 153, 0.45);
            background: rgba(52, 211, 153, 0.12);
            color: #34D399;
        }
        html[data-cnm-admin-theme="light"] .cnm-media-status-pill.is-fallback {
            border-color: #D97706;
            background: #FEF3C7;
            color: #78350F;
        }
        html[data-cnm-admin-theme="light"] .cnm-media-status-pill.is-hls {
            border-color: #059669;
            background: #D1FAE5;
            color: #065F46;
        }
        #cnmPilotReadinessCard {
            margin: 16px 0 18px;
            padding: 18px 20px;
            border-radius: 14px;
            border: 1px solid rgba(148, 163, 184, 0.22);
            background: linear-gradient(135deg, rgba(15, 23, 42, 0.94), rgba(11, 18, 34, 0.96));
            color: #F1F5F9;
            box-shadow: 0 10px 26px rgba(2, 6, 23, 0.28);
        }
        html[data-cnm-admin-theme="light"] #cnmPilotReadinessCard {
            background: linear-gradient(135deg, #FFFFFF, #F8FAFC);
            border-color: #CBD5E1;
            color: #0F172A;
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.06);
        }
        .cnm-pr-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 14px;
        }
        .cnm-pr-eyebrow {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #F2B84B;
        }
        html[data-cnm-admin-theme="light"] #cnmPilotReadinessCard .cnm-pr-eyebrow {
            color: #92400E;
        }
        #cnmPilotReadinessCard h2.cnm-pr-title {
            margin: 3px 0 2px;
            font-size: 17px;
            font-weight: 700;
            line-height: 1.3;
            color: #F8FAFC;
        }
        html[data-cnm-admin-theme="light"] #cnmPilotReadinessCard h2.cnm-pr-title {
            color: #0F172A;
        }
        .cnm-pr-sub {
            margin: 0;
            font-size: 12.5px;
            color: #94A3B8;
        }
        html[data-cnm-admin-theme="light"] #cnmPilotReadinessCard .cnm-pr-sub {
            color: #334155;
        }
        .cnm-pr-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .cnm-pr-bars-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 12px;
            margin-bottom: 14px;
        }
        .cnm-pr-metric {
            padding: 12px 14px;
            border-radius: 10px;
            background: rgba(30, 41, 59, 0.56);
            border: 1px solid rgba(148, 163, 184, 0.16);
        }
        html[data-cnm-admin-theme="light"] #cnmPilotReadinessCard .cnm-pr-metric {
            background: #F1F5F9;
            border-color: #CBD5E1;
        }
        .cnm-pr-metric-top {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 8px;
            margin-bottom: 6px;
        }
        .cnm-pr-metric-label {
            font-size: 12.5px;
            font-weight: 700;
            color: #F1F5F9;
        }
        .cnm-pr-metric-val {
            font-size: 13px;
            font-weight: 800;
            font-variant-numeric: tabular-nums;
            color: #F8FAFC;
        }
        html[data-cnm-admin-theme="light"] #cnmPilotReadinessCard .cnm-pr-metric-label,
        html[data-cnm-admin-theme="light"] #cnmPilotReadinessCard .cnm-pr-metric-val {
            color: #0F172A;
        }
        .cnm-pr-track {
            width: 100%;
            height: 8px;
            border-radius: 999px;
            background: rgba(148, 163, 184, 0.22);
            overflow: hidden;
            margin-bottom: 6px;
        }
        html[data-cnm-admin-theme="light"] .cnm-pr-track {
            background: #E2E8F0;
        }
        .cnm-pr-fill {
            height: 100%;
            border-radius: 999px;
            transition: width 0.3s ease;
        }
        .cnm-pr-fill.is-amber { background: linear-gradient(90deg, #F59E0B, #FBBF24); }
        .cnm-pr-fill.is-emerald { background: linear-gradient(90deg, #10B981, #34D399); }
        .cnm-pr-fill.is-sky { background: linear-gradient(90deg, #0EA5E9, #38BDF8); }
        .cnm-pr-fill.is-violet { background: linear-gradient(90deg, #8B5CF6, #A78BFA); }
        .cnm-pr-metric-note {
            font-size: 11.5px;
            color: #94A3B8;
            line-height: 1.35;
        }
        html[data-cnm-admin-theme="light"] .cnm-pr-metric-note {
            color: #475569;
        }
        .cnm-pr-footer {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding-top: 12px;
            border-top: 1px solid rgba(148, 163, 184, 0.16);
        }
        html[data-cnm-admin-theme="light"] .cnm-pr-footer {
            border-top-color: #E2E8F0;
        }
        .cnm-pr-subj-strip {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            align-items: center;
        }
        .cnm-pr-subj-pill {
            font-size: 11.5px;
            font-weight: 600;
            padding: 4px 9px;
            border-radius: 999px;
            background: rgba(51, 65, 85, 0.6);
            border: 1px solid rgba(148, 163, 184, 0.2);
            font-variant-numeric: tabular-nums;
        }
        html[data-cnm-admin-theme="light"] .cnm-pr-subj-pill {
            background: #FFFFFF;
            border-color: #CBD5E1;
            color: #1E293B;
        }
        .cnm-pr-hls-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        #cnm-pilot-hls-status-box {
            display: none;
            margin-top: 10px;
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 12px;
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(56, 189, 248, 0.35);
            color: #E2E8F0;
            word-break: break-word;
        }
        html[data-cnm-admin-theme="light"] #cnm-pilot-hls-status-box {
            background: #EFF6FF;
            border-color: #93C5FD;
            color: #1E3A8A;
        }
    </style>

    <!-- Honest Pilot 35-Chapter Content Readiness Card (M13 / M20 / M30) -->
    <section id="cnmPilotReadinessCard" aria-label="Pilot 35-Chapter Content Readiness Dashboard">
        <div class="cnm-pr-header">
            <div>
                <div class="cnm-pr-eyebrow">Pilot Content Readiness &middot; Honest Production Audit (M13 / M20 / M30)</div>
                <h2 class="cnm-pr-title">35 High-Yield Pilot Chapters Across Canonical RECONNECT (#1907&ndash;#1910)</h2>
                <p class="cnm-pr-sub" id="cnm-pr-subtitle">
                    <?php echo esc_html($prPilotTotal . ' High-Yield pilot chapters audited out of ' . $prCanonTotal . ' canonical chapters · Cloud HLS Driver: ' . $prCloudLabel . ($prCloudReady ? ' (Live)' : ' (Awaiting Cloud Keys)')); ?>
                </p>
            </div>
            <div class="cnm-pr-actions">
                <button type="button" id="cnm-btn-provision-pilot-packs" class="cnm-cur-btn-primary" style="min-height: 44px; font-size: 12.5px;">
                    Provision 35 Pilot Study PDFs &amp; Formulas
                </button>
                <button type="button" id="cnm-btn-refresh-pilot-readiness" class="cnm-cur-btn-secondary" style="min-height: 44px; font-size: 12px;">
                    Refresh Audit
                </button>
            </div>
        </div>

        <div class="cnm-pr-bars-grid">
            <div class="cnm-pr-metric">
                <div class="cnm-pr-metric-top">
                    <span class="cnm-pr-metric-label">HD Video Lectures (Cloud HLS)</span>
                    <span class="cnm-pr-metric-val" id="cnm-pr-val-videos"><?php echo (int) $prVideos; ?> / <?php echo (int) $prPilotTotal; ?></span>
                </div>
                <div class="cnm-pr-track" role="progressbar" aria-label="HD Video Lectures readiness" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) $prPctVideos; ?>">
                    <div class="cnm-pr-fill is-amber" id="cnm-pr-bar-videos" style="width: <?php echo (int) $prPctVideos; ?>%;"></div>
                </div>
                <div class="cnm-pr-metric-note" id="cnm-pr-note-videos">
                    <?php echo $prVideos === 0 ? 'Honest status: 0 real HD videos uploaded yet (sample_lecture.mp4 fixture excluded).' : esc_html($prVideos . ' real non-fixture HD videos verified.'); ?>
                </div>
            </div>

            <div class="cnm-pr-metric">
                <div class="cnm-pr-metric-top">
                    <span class="cnm-pr-metric-label">Theory &amp; Formula PDFs</span>
                    <span class="cnm-pr-metric-val" id="cnm-pr-val-pdfs"><?php echo (int) $prPdfs; ?> / <?php echo (int) $prPilotTotal; ?></span>
                </div>
                <div class="cnm-pr-track" role="progressbar" aria-label="Theory and Formula PDFs readiness" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) $prPctPdfs; ?>">
                    <div class="cnm-pr-fill is-emerald" id="cnm-pr-bar-pdfs" style="width: <?php echo (int) $prPctPdfs; ?>%;"></div>
                </div>
                <div class="cnm-pr-metric-note" id="cnm-pr-note-pdfs">
                    <?php echo esc_html(sprintf('Verified %%PDF-1.4 on disk (>1 KB) · %.1f KB total across pilot chapters.', $prPdfKb)); ?>
                </div>
            </div>

            <div class="cnm-pr-metric">
                <div class="cnm-pr-metric-top">
                    <span class="cnm-pr-metric-label">Formula &amp; Handbook Cards</span>
                    <span class="cnm-pr-metric-val" id="cnm-pr-val-formulas"><?php echo (int) $prFormHbReady; ?> / <?php echo (int) $prPilotTotal; ?></span>
                </div>
                <div class="cnm-pr-track" role="progressbar" aria-label="Formula and Handbook Cards readiness" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) $prPctFormHb; ?>">
                    <div class="cnm-pr-fill is-sky" id="cnm-pr-bar-formulas" style="width: <?php echo (int) $prPctFormHb; ?>%;"></div>
                </div>
                <div class="cnm-pr-metric-note" id="cnm-pr-note-formulas">
                    <?php echo esc_html($prFormulas . ' formula sheets · ' . $prHandbooks . ' structured handbooks ready for students.'); ?>
                </div>
            </div>

            <div class="cnm-pr-metric">
                <div class="cnm-pr-metric-top">
                    <span class="cnm-pr-metric-label">Vetted PYQ Checkpoints</span>
                    <span class="cnm-pr-metric-val" id="cnm-pr-val-checkpoints"><?php echo (int) $prCheckpoints; ?> / <?php echo (int) $prPilotTotal; ?></span>
                </div>
                <div class="cnm-pr-track" role="progressbar" aria-label="Vetted PYQ Checkpoints readiness" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) $prPctCheck; ?>">
                    <div class="cnm-pr-fill is-violet" id="cnm-pr-bar-checkpoints" style="width: <?php echo (int) $prPctCheck; ?>%;"></div>
                </div>
                <div class="cnm-pr-metric-note" id="cnm-pr-note-checkpoints">
                    <?php echo esc_html($prMcqTotal . ' published chapter checkpoint MCQs · ' . $prCbtTotal . ' CBT bank questions live.'); ?>
                </div>
            </div>
        </div>

        <div class="cnm-pr-footer">
            <div class="cnm-pr-subj-strip" id="cnm-pr-subject-strip">
                <?php foreach ($prBySubject as $subRow): ?>
                    <span class="cnm-pr-subj-pill">
                        <?php echo esc_html((string) ($subRow['subject'] ?? '') . ': PDF ' . (int) ($subRow['study_pdfs_on_disk'] ?? 0) . '/' . (int) ($subRow['pilot_chapters'] ?? 0) . ' · HD ' . (int) ($subRow['real_hd_videos'] ?? 0) . '/' . (int) ($subRow['pilot_chapters'] ?? 0)); ?>
                    </span>
                <?php endforeach; ?>
            </div>

            <div class="cnm-pr-hls-row">
                <label for="cnm-pilot-hls-lesson-select" class="screen-reader-text">Select Pilot Chapter for Direct Cloud HLS Upload</label>
                <select id="cnm-pilot-hls-lesson-select" class="cnm-adm-select" style="min-height: 44px; max-width: 260px; font-size: 12px;">
                    <?php if (!empty($prLessons)): ?>
                        <?php foreach ($prLessons as $pl): ?>
                            <option value="<?php echo (int) ($pl['lesson_id'] ?? 0); ?>">
                                <?php echo esc_html((string) ($pl['subject'] ?? '') . ' — ' . (string) ($pl['chapter'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="0">No pilot lessons loaded</option>
                    <?php endif; ?>
                </select>
                <button type="button" id="cnm-btn-pilot-cloud-hls-upload" class="cnm-cur-btn-secondary" style="min-height: 44px; font-size: 12.5px;">
                    Direct Cloud HLS Upload
                </button>
            </div>
        </div>

        <div id="cnm-pilot-hls-status-box" role="status" aria-live="polite"></div>
    </section>

    <!-- Collapsible Server Upload & Delivery Capability Readout -->
    <details id="cnm-admin-upload-capabilities-banner" class="cnm-adm-limits-details">
        <summary class="cnm-adm-limits-summary">
            <span style="display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <strong class="cnm-adm-limits-title">Server Upload Limits &amp; Media Delivery</strong>
                <span class="cnm-adm-limits-meta">(.mp4 up to <?php echo esc_html((string) $uploadLimits['max_video_mb']); ?>MB &middot; .vtt 5MB &middot; Visuals 10MB &middot; PDF 25MB)</span>
            </span>
            <span class="cnm-adm-limits-status">Protected HTTP Byte-Range Delivery Active &#9662;</span>
        </summary>
        <div class="cnm-adm-limits-body">
            <span>Lecture Video: <code>.mp4</code> (up to <?php echo esc_html((string) $uploadLimits['max_video_mb']); ?>MB; PHP <code>upload_max_filesize=<?php echo esc_html((string) $uploadLimits['php_upload_max_filesize']); ?></code>, Nginx <code><?php echo esc_html((string) $uploadLimits['nginx_client_max_body_size']); ?></code>)</span>
            <span>&bull;</span>
            <span>Captions: <code>.vtt</code> (max <?php echo esc_html((string) $uploadLimits['max_captions_mb']); ?>MB)</span>
            <span>&bull;</span>
            <span>Concept Visuals: <code>.svg, .png, .jpg, .webp</code> (max <?php echo esc_html((string) $uploadLimits['max_visual_mb']); ?>MB)</span>
            <span>&bull;</span>
            <span>Supplement PDFs: <code>.pdf</code> (max <?php echo esc_html((string) $uploadLimits['max_pdf_mb']); ?>MB)</span>
        </div>
    </details>

    <!-- Student Progress Inspector Card (Toggleable) -->
    <div id="cnm-student-inspector-card" class="cnm-cur-panel" style="display: none;">
        <div class="cnm-cur-panel-head">
            <div>
                <h3 class="cnm-cur-panel-title">Student Progress Inspector</h3>
                <p class="cnm-cur-panel-sub">Filter by real student or search any #ID / email live across the full roster.</p>
            </div>
            <button type="button" id="cnm-btn-close-inspector" class="cnm-cur-modal-close" aria-label="Close Student Inspector">&times;</button>
        </div>
        <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 16px; flex-wrap: wrap;">
            <input type="search" id="cnm-inspector-student-search" class="cnm-cur-input" placeholder="Search any student by name, email, or #ID..." aria-label="Filter students" style="flex: 1 1 220px; width: auto;">
            <label for="cnm-inspector-student-select" class="cnm-cur-label" style="margin-bottom: 0;">Select Student:</label>
            <select id="cnm-inspector-student-select" class="cnm-cur-select" style="flex: 1 1 260px; width: auto; max-width: 100%;">
                <option value="">-- Choose a student --</option>
                <?php foreach ($students as $student): ?>
                    <option value="<?php echo esc_attr($student->ID); ?>">
                        #<?php echo esc_html($student->ID); ?> - <?php echo esc_html($student->display_name); ?> (<?php echo esc_html($student->user_email); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="button" id="cnm-btn-load-student-progress" class="cnm-cur-btn-info">
                Load Progress
            </button>
        </div>
        <div id="cnm-inspector-results" class="cnm-cur-inspector-results" style="display: none;"></div>
    </div>

    <!-- Create / Edit Course Modal/Panel (Toggleable) -->
    <div id="cnm-create-course-panel" class="cnm-cur-panel" style="display: none;">
        <div class="cnm-cur-panel-head">
            <h3 id="cnm-course-form-title" class="cnm-cur-panel-title">Create New Course</h3>
            <button type="button" id="cnm-btn-close-create-course" class="cnm-cur-modal-close" aria-label="Close Course Form">&times;</button>
        </div>
        <form id="cnm-create-course-form" class="cnm-cur-grid-3" style="margin-bottom: 0;">
            <input type="hidden" name="course_id" id="cnm-course-field-id" value="">
            <div class="cnm-cur-span-2">
                <label class="cnm-cur-label" for="cnm-course-field-title">Course Title *</label>
                <input type="text" name="title" id="cnm-course-field-title" class="cnm-cur-input" required placeholder="e.g. Rotational Motion & Rigid Body Dynamics">
            </div>
            <div>
                <label class="cnm-cur-label" for="cnm-course-field-product">Program / Product Entitlement *</label>
                <select name="product_code" id="cnm-course-field-product" class="cnm-cur-select" required>
                    <option value="reconnect">RECONNECT (Conceptual Learning, Lectures &amp; Notes)</option>
                    <option value="reinforce">REINFORCE (Problem-Solving, Exercises &amp; Worked Solutions)</option>
                    <option value="refocus">REFOCUS (Study Execution &amp; Mock Autopsy)</option>
                    <option value="rewire">REWIRE (Cognitive Reframing &amp; Mindset)</option>
                    <option value="rise">RISE (Diagnostic Intelligence &amp; Readiness)</option>
                    <option value="full_cnm">FULL_CNM (Universal Umbrella Access)</option>
                </select>
            </div>
            <div>
                <label class="cnm-cur-label" for="cnm-course-field-exam-stream">Exam Stream</label>
                <select name="exam_stream" id="cnm-course-field-exam-stream" class="cnm-cur-select">
                    <option value="JEE">JEE (Main &amp; Advanced)</option>
                    <option value="NEET">NEET (UG)</option>
                    <option value="JEE & NEET">JEE &amp; NEET (Shared Foundation)</option>
                </select>
            </div>
            <div>
                <label class="cnm-cur-label" for="cnm-course-field-class-level">Class Level</label>
                <select name="class_level" id="cnm-course-field-class-level" class="cnm-cur-select">
                    <option value="11">Class 11</option>
                    <option value="12">Class 12</option>
                    <option value="11 & 12">Class 11 &amp; 12</option>
                </select>
            </div>
            <div>
                <label class="cnm-cur-label" for="cnm-course-field-subject">Primary Subject (Optional for Draft)</label>
                <select name="subject_id" id="cnm-course-field-subject" class="cnm-cur-select">
                    <option value="">-- Mapping pending --</option>
                    <?php foreach ($taxonomy['subjects'] as $sub): ?>
                        <option value="<?php echo esc_attr($sub['subject_id']); ?>"><?php echo esc_html($sub['subject_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cnm-cur-span-full">
                <label class="cnm-cur-label" for="cnm-course-field-description">Description / Syllabus</label>
                <textarea name="description" id="cnm-course-field-description" class="cnm-cur-textarea" rows="2" placeholder="Course overview and objectives..."></textarea>
            </div>
            <div>
                <label class="cnm-cur-label" for="cnm-course-field-threshold">Completion Threshold (%)</label>
                <input type="number" name="completion_threshold_pct" id="cnm-course-field-threshold" class="cnm-cur-input" value="85" min="1" max="100">
            </div>
            <div>
                <label class="cnm-cur-label" for="cnm-course-field-status">Initial Publication Status</label>
                <select name="status" id="cnm-course-field-status" class="cnm-cur-select">
                    <option value="draft">Draft (Hidden from students)</option>
                    <option value="published">Published (Visible to entitled students)</option>
                </select>
            </div>
            <div>
                <label class="cnm-cur-label" for="cnm-course-field-sort">Sort Order</label>
                <input type="number" name="sort_order" id="cnm-course-field-sort" class="cnm-cur-input" value="1">
            </div>
            <div class="cnm-cur-span-full" style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 4px;">
                <button type="button" id="cnm-btn-cancel-create-course" class="cnm-cur-btn-secondary">Cancel</button>
                <button type="submit" id="cnm-btn-save-course-submit" class="cnm-cur-btn-primary">Save Course</button>
            </div>
        </form>
    </div>

    <!-- Section / Chapter Modal/Panel (Toggleable) -->
    <div id="cnm-section-modal" class="cnm-cur-modal-backdrop is-centered" role="dialog" aria-modal="true" aria-labelledby="cnm-section-modal-title" style="display: none;">
        <div class="cnm-cur-modal-card">
            <div class="cnm-cur-modal-head">
                <h3 id="cnm-section-modal-title" class="cnm-cur-panel-title">Add Chapter (Section)</h3>
                <button type="button" id="cnm-btn-close-section-modal" class="cnm-cur-modal-close" aria-label="Close Chapter Modal">&times;</button>
            </div>
            <form id="cnm-section-form">
                <input type="hidden" name="course_id" id="cnm-section-course-id" value="">
                <input type="hidden" name="section_id" id="cnm-section-id" value="">
                <div class="cnm-cur-grid-2-1">
                    <div>
                        <label class="cnm-cur-label" for="cnm-section-title">Chapter / Section Title *</label>
                        <input type="text" name="title" id="cnm-section-title" class="cnm-cur-input" required placeholder="e.g. Rotational Motion">
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-section-sort">Sort Order</label>
                        <input type="number" name="sort_order" id="cnm-section-sort" class="cnm-cur-input" value="1">
                    </div>
                </div>
                <div class="cnm-cur-grid-2">
                    <div>
                        <label class="cnm-cur-label" for="cnm-section-exam-stream">Exam Stream</label>
                        <select id="cnm-section-exam-stream" class="cnm-cur-select">
                            <option value="JEE">JEE</option>
                            <option value="NEET">NEET</option>
                            <option value="JEE & NEET">JEE &amp; NEET</option>
                        </select>
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-section-class-level">Class Level</label>
                        <select id="cnm-section-class-level" class="cnm-cur-select">
                            <option value="11">Class 11</option>
                            <option value="12">Class 12</option>
                            <option value="11 & 12">Class 11 &amp; 12</option>
                        </select>
                    </div>
                </div>
                <div class="cnm-cur-subpanel is-gold">
                    <div style="font-size: 12px; color: var(--cnm-cur-accent); font-weight: 700; margin-bottom: 8px;">Canonical Chapter Taxonomy (Optional while drafting &mdash; shows "Mapping pending" if omitted)</div>
                    <div class="cnm-cur-grid-2" style="margin-bottom: 0;">
                        <div>
                            <label class="cnm-cur-label" for="cnm-section-subject-id">Subject</label>
                            <select id="cnm-section-subject-id" class="cnm-cur-select">
                                <option value="">-- Mapping pending --</option>
                                <?php foreach ($taxonomy['subjects'] as $sub): ?>
                                    <option value="<?php echo esc_attr($sub['subject_id']); ?>"><?php echo esc_html($sub['subject_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="cnm-cur-label" for="cnm-section-topic-id">Canonical Chapter / Topic</label>
                            <select id="cnm-section-topic-id" class="cnm-cur-select">
                                <option value="">-- Mapping pending --</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="cnm-cur-subpanel is-sky">
                    <div style="font-size: 12px; color: var(--cnm-cur-sky-fg); font-weight: 700; margin-bottom: 8px;">Guided Prerequisite Concept (Guides students without locking lessons)</div>
                    <div style="margin-bottom: 10px;">
                        <label class="cnm-cur-label" for="cnm-section-prereq-lesson-id">Prerequisite Lesson</label>
                        <select id="cnm-section-prereq-lesson-id" class="cnm-cur-select">
                            <option value="">-- None --</option>
                            <?php foreach ($publishedLessons as $pl): ?>
                                <option value="<?php echo esc_attr($pl['id']); ?>">[#<?php echo esc_html($pl['id']); ?>] <?php echo esc_html($pl['title']); ?> (<?php echo esc_html($pl['course_title']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-section-prereq-note">Prerequisite Guidance Note</label>
                        <input type="text" id="cnm-section-prereq-note" class="cnm-cur-input" placeholder="e.g. Before torque: review vectors and force components">
                    </div>
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px;">
                    <button type="button" id="cnm-btn-cancel-section" class="cnm-cur-btn-secondary">Cancel</button>
                    <button type="submit" id="cnm-btn-save-section-submit" class="cnm-cur-btn-info">Save Chapter</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Comprehensive Lesson & RECONNECT Supplements Modal -->
    <div id="cnm-lesson-modal" class="cnm-cur-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnm-lesson-modal-title" style="display: none;">
        <div class="cnm-cur-modal-card is-wide is-gold">
            <div class="cnm-cur-modal-head">
                <div>
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <h3 id="cnm-lesson-modal-title" class="cnm-cur-panel-title">Lesson &amp; Supplements Studio</h3>
                        <span id="cnm-lesson-tax-status-badge" class="cnm-badge-pending">Mapping pending</span>
                        <a id="cnm-lesson-preview-link" href="#" target="_blank" class="cnm-adm-btn-ghost cnm-cur-link-btn" style="display: none;">Preview as Student (?preview=1) &nearr;</a>
                    </div>
                    <p class="cnm-cur-panel-sub">Configure lecture video (.mp4), captions (.vtt), academic taxonomy, concept visuals, formula chart, and handbook.</p>
                </div>
                <button type="button" id="cnm-btn-close-lesson-modal" class="cnm-cur-modal-close" aria-label="Close Lesson Modal">&times;</button>
            </div>

            <!-- Error Banner in Modal -->
            <div id="cnm-lesson-modal-error" class="cnm-cur-alert is-error" style="display: none;"></div>
            <!-- Success Banner in Modal -->
            <div id="cnm-lesson-modal-success" class="cnm-cur-alert is-success" style="display: none;"></div>

            <form id="cnm-lesson-form">
                <input type="hidden" name="course_id" id="cnm-lesson-course-id" value="">
                <input type="hidden" name="lesson_id" id="cnm-lesson-id" value="">

                <div class="cnm-cur-grid-2-1">
                    <div>
                        <label class="cnm-cur-label" for="cnm-lesson-title">Lesson Title *</label>
                        <input type="text" name="title" id="cnm-lesson-title" class="cnm-cur-input" required placeholder="e.g. Moment of Inertia & Mass Distribution">
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-lesson-section-id">Assign Chapter (Section) *</label>
                        <select name="section_id" id="cnm-lesson-section-id" class="cnm-cur-select" required></select>
                    </div>
                </div>

                <div class="cnm-cur-grid-3">
                    <div>
                        <label class="cnm-cur-label" for="cnm-lesson-duration" style="display: flex; justify-content: space-between; align-items: center;">
                            <span>Duration (Seconds) *</span>
                            <span id="cnm-lesson-duration-readout" class="cnm-adm-tabular" style="color: var(--cnm-cur-accent); font-weight: 700;">10:00</span>
                        </label>
                        <input type="number" name="duration_seconds" id="cnm-lesson-duration" class="cnm-cur-input" required min="1" value="600">
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-lesson-status">Publication Status</label>
                        <select name="status" id="cnm-lesson-status" class="cnm-cur-select">
                            <option value="draft">Draft (Hidden from students; Admin Preview enabled)</option>
                            <option value="published">Published (Requires Media + Taxonomy Mapping)</option>
                        </select>
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-lesson-sort">Sort Order</label>
                        <input type="number" name="sort_order" id="cnm-lesson-sort" class="cnm-cur-input" value="1">
                    </div>
                </div>

                <div class="cnm-cur-grid-2">
                    <div>
                        <label class="cnm-cur-label" for="cnm-lesson-description">Concept Summary / Lesson Description</label>
                        <textarea name="description" id="cnm-lesson-description" class="cnm-cur-textarea" rows="2" placeholder="Clear 1-2 sentence conceptual summary shown below the video stage..."></textarea>
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-lesson-outline-text">Timestamped Lesson Outline (One per line: <code>mm:ss | Segment Title</code>)</label>
                        <textarea id="cnm-lesson-outline-text" class="cnm-cur-textarea" rows="2" placeholder="00:00 | Why mass distribution matters&#10;03:15 | Discrete point masses vs continuous bodies" style="font-family: monospace;"></textarea>
                    </div>
                </div>

                <!-- Lecture Media (.mp4) & Captions (.vtt) Panel -->
                <div class="cnm-cur-subpanel is-emerald">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; flex-wrap: wrap; gap: 8px;">
                        <span style="color: var(--cnm-cur-emerald-fg); font-size: 13px; font-weight: 700;">Lecture Video (.mp4) &amp; WebVTT Captions (.vtt)</span>
                        <span style="color: var(--cnm-cur-muted); font-size: 11.5px;">Author uploads are stored with <code>is_test_fixture = 0</code> in protected storage</span>
                    </div>
                    <div class="cnm-cur-grid-2" style="margin-bottom: 0; align-items: start;">
                        <div>
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 4px; flex-wrap: wrap;">
                                <label for="cnm-lesson-media-ref" class="cnm-cur-label" style="margin-bottom: 0;">Active Media Reference (Protected Storage)</label>
                                <button type="button" id="cnm-btn-use-sample-video" class="cnm-adm-btn-ghost">Use sample_lecture.mp4</button>
                            </div>
                            <input type="text" name="media_reference" id="cnm-lesson-media-ref" class="cnm-cur-input" value="" placeholder="Leave empty for draft or upload .mp4 below">
                            <div style="margin-top: 8px; display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                <input type="file" id="cnm-upload-video-file" class="cnm-cur-input" accept="video/mp4,.mp4" style="flex: 1 1 180px; width: auto; padding: 6px 8px; font-size: 12px;">
                                <button type="button" id="cnm-btn-upload-video" class="cnm-cur-btn-primary" style="white-space: nowrap;">Upload .mp4</button>
                            </div>
                            <div id="cnm-video-upload-progress-wrap" style="display: none; margin-top: 8px;">
                                <div style="background: var(--cnm-cur-input-bg); height: 6px; border-radius: 3px; overflow: hidden; border: 1px solid var(--cnm-cur-border);">
                                    <div id="cnm-video-upload-progress-bar" style="background: var(--cnm-cur-emerald-fg); width: 0%; height: 100%; transition: width 0.15s;"></div>
                                </div>
                                <div id="cnm-video-upload-status-text" style="font-size: 11.5px; color: var(--cnm-cur-emerald-fg); margin-top: 4px;">Uploading video...</div>
                            </div>
                        </div>
                        <div>
                            <label class="cnm-cur-label" for="cnm-upload-captions-file">WebVTT Closed Captions (.vtt, optional, max 5MB)</label>
                            <div id="cnm-attached-captions-box" class="cnm-cur-subpanel" style="display: none; padding: 6px 10px; margin-bottom: 8px; justify-content: space-between; align-items: center; font-size: 12px;">
                                <span id="cnm-attached-captions-label" style="color: var(--cnm-cur-emerald-fg); font-weight: 600;">CC Attached</span>
                                <button type="button" id="cnm-btn-delete-captions" class="cnm-adm-btn-ghost">Remove .vtt</button>
                            </div>
                            <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                <input type="file" id="cnm-upload-captions-file" class="cnm-cur-input" accept=".vtt,text/vtt" style="flex: 1 1 180px; width: auto; padding: 6px 8px; font-size: 12px;">
                                <button type="button" id="cnm-btn-upload-captions" class="cnm-adm-btn-ghost" style="white-space: nowrap;">Upload .vtt</button>
                            </div>
                            <div id="cnm-captions-upload-status" style="display: none; font-size: 11.5px; color: var(--cnm-cur-sky-fg); margin-top: 4px;"></div>
                        </div>
                    </div>
                </div>

                <!-- Academic Taxonomy Group -->
                <div class="cnm-cur-subpanel">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 10px; flex-wrap: wrap;">
                        <div>
                            <span style="color: var(--cnm-cur-accent); font-size: 13px; font-weight: 700;">Shared Academic Taxonomy Mapping</span>
                            <span style="color: var(--cnm-cur-muted); font-size: 11.5px; margin-left: 6px;">(Drafts may be saved unmapped as "Mapping pending"; required before publishing)</span>
                        </div>
                    </div>
                    <div class="cnm-cur-grid-3" style="margin-bottom: 0;">
                        <div>
                            <label class="cnm-cur-label" for="cnm-lesson-tax-subject">1. Subject</label>
                            <select name="subject_id" id="cnm-lesson-tax-subject" class="cnm-cur-select">
                                <option value="">-- Mapping pending --</option>
                                <?php foreach ($taxonomy['subjects'] as $sub): ?>
                                    <option value="<?php echo esc_attr($sub['subject_id']); ?>"><?php echo esc_html($sub['subject_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="cnm-cur-label" for="cnm-lesson-tax-topic">2. Chapter / Topic</label>
                            <select name="topic_id" id="cnm-lesson-tax-topic" class="cnm-cur-select">
                                <option value="">-- Mapping pending --</option>
                            </select>
                        </div>
                        <div>
                            <label class="cnm-cur-label" for="cnm-lesson-tax-subtopic">3. Subtopic</label>
                            <select name="sub_topic_id" id="cnm-lesson-tax-subtopic" class="cnm-cur-select">
                                <option value="">-- Mapping pending --</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Concept <-> Practice Linking Group -->
                <div class="cnm-cur-subpanel is-sky">
                    <div style="color: var(--cnm-cur-sky-fg); font-size: 13px; font-weight: 700; margin-bottom: 8px;">Cross-Program Linking (Concept &harr; Practice)</div>
                    <div id="cnm-crosslink-container">
                        <label id="cnm-crosslink-label" class="cnm-cur-label" for="cnm-lesson-crosslink">Link to Complementary Lesson</label>
                        <select name="linked_lesson_id" id="cnm-lesson-crosslink" class="cnm-cur-select">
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
                <div class="cnm-cur-subpanel is-gold" style="margin-bottom: 18px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                        <span style="color: var(--cnm-cur-accent); font-size: 14px; font-weight: 700;">RECONNECT Contextual Supplements (Visuals, Formula Chart, Handbook &amp; PDF)</span>
                        <span id="cnm-supplements-save-hint" style="font-size: 11.5px; color: var(--cnm-cur-muted);">Save lesson first to upload visuals, formula charts, or handbooks.</span>
                    </div>

                    <!-- 1. Concept Visuals / Diagrams -->
                    <div id="cnm-lesson-visuals-section" class="cnm-cur-subpanel" style="background: var(--cnm-cur-surface); margin-bottom: 12px;">
                        <div style="font-size: 12.5px; font-weight: 700; color: var(--cnm-cur-text); margin-bottom: 8px;">1. Concept Visuals &amp; Diagrams (.svg, .png, .jpg, .webp &mdash; max 10MB)</div>
                        <div id="cnm-attached-visuals-list" style="display: flex; flex-direction: column; gap: 6px; margin-bottom: 10px;"></div>
                        <div class="cnm-cur-grid-3" style="margin-bottom: 8px;">
                            <input type="text" id="cnm-visual-title" class="cnm-cur-input" placeholder="Visual Title (e.g. Moment of Inertia Axis Diagram)">
                            <input type="text" id="cnm-visual-label" class="cnm-cur-input" placeholder="Badge Label (e.g. Axis & Mass Distribution)">
                            <input type="text" id="cnm-visual-alt" class="cnm-cur-input" placeholder="Accessible Alt Text *">
                        </div>
                        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                            <input type="text" id="cnm-visual-caption" class="cnm-cur-input" placeholder="Explanatory caption shown below diagram..." style="flex: 2 1 200px; width: auto;">
                            <input type="file" id="cnm-upload-visual-file" class="cnm-cur-input" accept=".svg,.png,.jpg,.jpeg,.webp,image/svg+xml,image/png,image/jpeg,image/webp" style="flex: 1 1 180px; width: auto; padding: 6px 8px; font-size: 12px;">
                            <button type="button" id="cnm-btn-upload-visual" class="cnm-adm-btn-gold-outline">+ Attach Visual</button>
                        </div>
                    </div>

                    <!-- 2. Formula Chart -->
                    <div id="cnm-lesson-formula-section" class="cnm-cur-subpanel" style="background: var(--cnm-cur-surface); margin-bottom: 12px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 8px;">
                            <span style="font-size: 12.5px; font-weight: 700; color: var(--cnm-cur-text);">2. Formula Chart (Symbols, Units, Axis/Conditions &amp; Vector Notes)</span>
                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <button type="button" id="cnm-btn-save-formula-chart" class="cnm-adm-btn-ghost">Save Formula Chart</button>
                                <button type="button" id="cnm-btn-delete-formula-chart" class="cnm-adm-btn-danger-quiet" style="display: none; width: auto; padding: 0 10px;">Clear</button>
                            </div>
                        </div>
                        <div class="cnm-cur-grid-2" style="margin-bottom: 8px;">
                            <input type="text" id="cnm-formula-chart-title" class="cnm-cur-input" placeholder="Formula Chart Title (e.g. Rotational Inertia & Parallel-Axis Relations)">
                            <input type="text" id="cnm-formula-chart-overview" class="cnm-cur-input" placeholder="Axis & Reference Conditions (e.g. Rigid body about fixed axis OO')">
                        </div>
                        <div class="cnm-vbuilder-head">
                            <span style="color: var(--cnm-cur-muted); font-size: 11px;">Visual Formula Builder (syncs automatically with JSON)</span>
                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <button type="button" id="cnm-btn-add-formula-row" class="cnm-vbuilder-add-btn">+ Add Formula Row</button>
                                <button type="button" id="cnm-btn-toggle-formula-json" class="cnm-vbuilder-toggle-btn">Toggle Raw JSON</button>
                            </div>
                        </div>
                        <div id="cnm-formula-visual-builder" class="cnm-vbuilder-list"></div>
                        <div id="cnm-formula-json-wrap" style="display: none;">
                            <label class="cnm-cur-label" for="cnm-formula-chart-entries">Formula Entries (JSON array of <code>{"name","expression","units","conditions","symbols":[{"symbol","meaning","unit"}]}</code>)</label>
                            <textarea id="cnm-formula-chart-entries" class="cnm-cur-textarea" rows="3" placeholder='[{"name":"Moment of Inertia (Discrete)","expression":"I = Σ m_i r_i²","units":"kg·m²","conditions":"r_i is perpendicular distance from rotation axis","symbols":[{"symbol":"I","meaning":"Moment of inertia","unit":"kg·m²"}]}]' style="font-size: 11.5px; font-family: monospace;"></textarea>
                        </div>
                    </div>

                    <!-- 3. Structured Handbook & Protected PDF Study Notes -->
                    <div id="cnm-lesson-handbook-section" class="cnm-cur-subpanel" style="background: var(--cnm-cur-surface); margin-bottom: 0;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 8px;">
                            <span style="font-size: 12.5px; font-weight: 700; color: var(--cnm-cur-text);">3. Concept Handbook &amp; Protected PDF Study Notes / Worksheet</span>
                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <button type="button" id="cnm-btn-save-handbook" class="cnm-adm-btn-ghost">Save Handbook Sections</button>
                                <button type="button" id="cnm-btn-delete-handbook" class="cnm-adm-btn-danger-quiet" style="display: none; width: auto; padding: 0 10px;">Clear</button>
                            </div>
                        </div>
                        <div class="cnm-cur-grid-2" style="margin-bottom: 8px;">
                            <input type="text" id="cnm-handbook-title" class="cnm-cur-input" placeholder="Handbook Title (e.g. Rotational Motion Concept Handbook)">
                            <input type="text" id="cnm-handbook-summary" class="cnm-cur-input" placeholder="Handbook Subtitle / Reading Guide">
                        </div>
                        <div class="cnm-vbuilder-head">
                            <span style="color: var(--cnm-cur-muted); font-size: 11px;">Visual Handbook Builder (syncs automatically with JSON)</span>
                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <button type="button" id="cnm-btn-add-handbook-row" class="cnm-vbuilder-add-btn">+ Add Handbook Section</button>
                                <button type="button" id="cnm-btn-toggle-handbook-json" class="cnm-vbuilder-toggle-btn">Toggle Raw JSON</button>
                            </div>
                        </div>
                        <div id="cnm-handbook-visual-builder" class="cnm-vbuilder-list"></div>
                        <div id="cnm-handbook-json-wrap" style="display: none; margin-bottom: 10px;">
                            <label class="cnm-cur-label" for="cnm-handbook-sections">Handbook Sections (JSON array of <code>{"id","title","content","key_takeaway","formula_note"}</code>)</label>
                            <textarea id="cnm-handbook-sections" class="cnm-cur-textarea" rows="3" placeholder='[{"id":"sec-1","title":"1. Physical Meaning of Moment of Inertia","content":"Moment of inertia measures rotational inertia about a chosen axis.","key_takeaway":"Same mass further from the axis increases I quadratically (r²).","formula_note":"I = Σ m_i r_i²"}]' style="font-size: 11.5px; font-family: monospace;"></textarea>
                        </div>

                        <!-- Existing Attached PDF Card -->
                        <div id="cnm-attached-resource-box" class="cnm-cur-subpanel" style="display: none; padding: 10px 14px; margin-bottom: 10px; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <div>
                                    <div id="cnm-attached-resource-title" style="color: var(--cnm-cur-text); font-weight: 600; font-size: 13px;"></div>
                                    <div id="cnm-attached-resource-meta" style="color: var(--cnm-cur-muted); font-size: 11.5px;"></div>
                                </div>
                            </div>
                            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                <a id="cnm-attached-resource-view" href="#" target="_blank" class="cnm-adm-btn-ghost cnm-cur-link-btn">View PDF</a>
                                <button type="button" id="cnm-btn-delete-resource" class="cnm-adm-btn-danger-quiet" style="width: auto; padding: 0 12px;">Remove PDF</button>
                            </div>
                        </div>

                        <!-- Upload Form Controls -->
                        <div class="cnm-cur-grid-2" style="margin-bottom: 0;">
                            <div>
                                <label class="cnm-cur-label" for="cnm-upload-resource-title">Optional Companion PDF Title</label>
                                <input type="text" id="cnm-upload-resource-title" class="cnm-cur-input" placeholder="e.g. Rotational Motion Printable Handbook PDF">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-upload-resource-file">Select PDF File (.pdf only, max 25MB)</label>
                                <input type="file" id="cnm-upload-resource-file" class="cnm-cur-input" accept="application/pdf,.pdf" style="padding: 6px 8px; font-size: 12px;">
                            </div>
                        </div>
                        <div id="cnm-upload-progress-text" style="display: none; color: var(--cnm-cur-sky-fg); font-size: 12px; margin-top: 8px;">Uploading protected PDF...</div>
                    </div>
                </div>

                <div class="cnm-cur-modal-foot">
                    <div style="font-size: 12px; color: var(--cnm-cur-muted);">
                        Drafts save even when taxonomy or video is pending. Publishing enforces media &amp; taxonomy readiness.
                    </div>
                    <div style="display: flex; gap: 10px;">
                        <button type="button" id="cnm-btn-cancel-lesson" class="cnm-cur-btn-secondary">Cancel</button>
                        <button type="submit" id="cnm-btn-save-lesson-submit" class="cnm-cur-btn-primary">Save Lesson</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Checkpoint Modal (Manage Lesson Checkpoint) -->
    <div id="cnm-checkpoint-modal" class="cnm-cur-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnm-chk-modal-heading" style="display: none;">
        <div class="cnm-cur-modal-card is-wide is-gold">
            <div class="cnm-cur-modal-head">
                <div>
                    <h3 id="cnm-chk-modal-heading" class="cnm-cur-panel-title">Manage Learning Checkpoint</h3>
                    <div id="cnm-chk-lesson-subtitle" class="cnm-cur-panel-sub">Lesson: <strong id="cnm-chk-lesson-title-display" style="color: var(--cnm-cur-accent);"></strong></div>
                </div>
                <button type="button" id="cnm-btn-close-checkpoint-modal" class="cnm-cur-modal-close" aria-label="Close Checkpoint Modal">&times;</button>
            </div>

            <div id="cnm-chk-alert-error" class="cnm-cur-alert is-error" style="display: none;"></div>
            <div id="cnm-chk-alert-success" class="cnm-cur-alert is-success" style="display: none;"></div>

            <form id="cnm-checkpoint-form">
                <input type="hidden" id="cnm-chk-lesson-id" value="">
                <input type="hidden" id="cnm-chk-id" value="">

                <div class="cnm-cur-grid-3" style="margin-bottom: 20px;">
                    <div>
                        <label class="cnm-cur-label" for="cnm-chk-title">Checkpoint Title *</label>
                        <input type="text" id="cnm-chk-title" class="cnm-cur-input" required placeholder="e.g. Real Gas Equations Concept Checkpoint">
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-chk-passing-percentage">Passing Score (%)</label>
                        <input type="number" id="cnm-chk-passing-percentage" class="cnm-cur-input" value="70" min="0" max="100">
                    </div>
                    <div>
                        <span class="cnm-cur-label">Status</span>
                        <div id="cnm-chk-status-badge" class="cnm-status-toggle-btn is-draft" style="width: 100%; min-height: 44px;">Draft</div>
                    </div>
                </div>

                <!-- Questions Container -->
                <div style="margin-bottom: 24px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; gap: 10px; flex-wrap: wrap;">
                        <h4 style="margin: 0; color: var(--cnm-cur-accent); font-size: 15px; font-weight: 700;">Multiple-Choice Questions</h4>
                        <button type="button" id="cnm-btn-add-checkpoint-question" class="cnm-adm-btn-gold-outline">
                            + Add Question
                        </button>
                    </div>

                    <div id="cnm-chk-questions-list" style="display: flex; flex-direction: column; gap: 16px;">
                        <!-- Dynamic Question Cards rendered here -->
                    </div>
                </div>

                <!-- Action Footer Controls -->
                <div class="cnm-cur-modal-foot">
                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <button type="button" id="cnm-btn-publish-checkpoint-submit" class="cnm-status-toggle-btn is-published" style="min-height: 44px; padding: 0 18px;">
                            ● Publish Checkpoint
                        </button>
                        <button type="button" id="cnm-btn-unpublish-checkpoint-submit" class="cnm-status-toggle-btn is-draft" style="display: none; min-height: 44px; padding: 0 18px;">
                            ○ Revert to Draft
                        </button>
                    </div>
                    <div style="display: flex; gap: 10px;">
                        <button type="button" id="cnm-btn-cancel-checkpoint" class="cnm-cur-btn-secondary">Cancel</button>
                        <button type="submit" id="cnm-btn-save-checkpoint-submit" class="cnm-cur-btn-primary">Save Checkpoint</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Udemy-Style 4-Tab Direct Chapter Content Uploader Modal / Drawer -->
    <div id="cnm-chapter-content-uploader-modal" class="cnm-cur-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnm-uc-modal-title" style="display: none;">
        <div class="cnm-cur-modal-card is-wide is-gold cnm-uc-modal-card">
            <div class="cnm-cur-modal-head cnm-uc-modal-head">
                <div class="cnm-uc-head-info">
                    <div class="cnm-uc-head-top">
                        <span class="cnm-uc-eyebrow-pill">Udemy-Style Direct Chapter Studio</span>
                        <span id="cnm-uc-weightage-pill" class="cnm-chapter-weightage-badge is-high-yield">~6.00% &middot; High-Yield</span>
                        <span id="cnm-uc-lesson-slot-badge" class="cnm-badge-mapped">Pre-Built Chapter Slot</span>
                    </div>
                    <h3 id="cnm-uc-modal-title" class="cnm-cur-panel-title">Upload Chapter Content</h3>
                    <p id="cnm-uc-chapter-context" class="cnm-cur-panel-sub">Upload lecture video (.mp4), captions (.vtt), PDF study notes, formula card, chapter test (MCQ), and practice exercise directly to this chapter.</p>
                </div>
                <button type="button" id="cnm-btn-close-chapter-uploader" class="cnm-cur-modal-close" aria-label="Close Chapter Content Uploader">&times;</button>
            </div>

            <div id="cnm-uc-alert-error" class="cnm-cur-alert is-error" style="display: none;"></div>
            <div id="cnm-uc-alert-success" class="cnm-cur-alert is-success" style="display: none;"></div>

            <!-- 4-Tab Bar -->
            <div class="cnm-uc-tabs" role="tablist" aria-label="Chapter Content Upload Tabs">
                <button type="button" class="cnm-uc-tab-btn is-active" id="cnm-uc-tab-video" role="tab" aria-selected="true" aria-controls="cnm-uc-pane-video" data-uc-tab="video">
                    <span>1. Video &amp; Captions (.mp4 / .vtt)</span>
                </button>
                <button type="button" class="cnm-uc-tab-btn" id="cnm-uc-tab-pdf" role="tab" aria-selected="false" aria-controls="cnm-uc-pane-pdf" data-uc-tab="pdf">
                    <span>2. PDF, Notes &amp; Formula Sheet</span>
                </button>
                <button type="button" class="cnm-uc-tab-btn" id="cnm-uc-tab-test" role="tab" aria-selected="false" aria-controls="cnm-uc-pane-test" data-uc-tab="test">
                    <span>3. Chapter Test (MCQ) &amp; Exercise</span>
                </button>
                <button type="button" class="cnm-uc-tab-btn" id="cnm-uc-tab-options" role="tab" aria-selected="false" aria-controls="cnm-uc-pane-options" data-uc-tab="options">
                    <span>4. Sequencing, Bookmarks &amp; Doubts</span>
                </button>
            </div>

            <form id="cnm-chapter-uploader-form">
                <input type="hidden" id="cnm-uc-course-id" name="course_id" value="">
                <input type="hidden" id="cnm-uc-section-id" name="section_id" value="">
                <input type="hidden" id="cnm-uc-lesson-id" name="lesson_id" value="">

                <!-- Tab 1: Lecture Video & Captions (.mp4 / .vtt) -->
                <div id="cnm-uc-pane-video" class="cnm-uc-tab-pane" role="tabpanel" aria-labelledby="cnm-uc-tab-video">
                    <div class="cnm-cur-subpanel is-emerald">
                        <div class="cnm-uc-pane-head">
                            <div>
                                <strong style="color: var(--cnm-cur-emerald-fg); font-size: 13.5px;">Lecture Video (.mp4) &amp; Duration</strong>
                                <div style="color: var(--cnm-cur-muted); font-size: 12px;">Upload an H.264 `.mp4` lecture file directly into protected byte-range storage or use a reference filename.</div>
                            </div>
                            <button type="button" id="cnm-uc-btn-sample-video" class="cnm-adm-btn-ghost">Use sample_lecture.mp4</button>
                        </div>

                        <div id="cnm-uc-video-dropzone" class="cnm-uc-dropzone">
                            <div class="cnm-uc-dropzone-copy">
                                <strong>Drop Chapter `.mp4` Video or Browse File</strong>
                                <span>Up to <?php echo esc_html((string) $uploadLimits['max_video_mb']); ?>MB &middot; Stored in protected storage (`is_test_fixture = 0`)</span>
                            </div>
                            <div class="cnm-uc-dropzone-controls">
                                <input type="file" id="cnm-uc-video-file" class="cnm-cur-input" accept="video/mp4,.mp4" aria-label="Select chapter video file">
                                <button type="button" id="cnm-uc-btn-upload-video" class="cnm-cur-btn-primary">Upload .mp4 Now</button>
                            </div>
                        </div>

                        <div id="cnm-uc-video-progress-wrap" style="display: none; margin: 10px 0;">
                            <div style="background: var(--cnm-cur-input-bg); height: 7px; border-radius: 4px; overflow: hidden; border: 1px solid var(--cnm-cur-border);">
                                <div id="cnm-uc-video-progress-bar" style="background: var(--cnm-cur-emerald-fg); width: 0%; height: 100%; transition: width 0.15s;"></div>
                            </div>
                            <div id="cnm-uc-video-progress-text" style="font-size: 12px; color: var(--cnm-cur-emerald-fg); margin-top: 4px;">Uploading video...</div>
                        </div>

                        <div class="cnm-cur-grid-2" style="margin-top: 12px; margin-bottom: 0;">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-video-ref">Video Reference / Protected Filename (.mp4)</label>
                                <input type="text" id="cnm-uc-video-ref" name="video_reference" class="cnm-cur-input" placeholder="e.g. sample_lecture.mp4 or uploaded .mp4 reference">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-duration-seconds" style="display: flex; justify-content: space-between; align-items: center;">
                                    <span>Lecture Duration (Seconds)</span>
                                    <span id="cnm-uc-duration-readout" class="cnm-adm-tabular" style="color: var(--cnm-cur-accent); font-weight: 700;">15:00</span>
                                </label>
                                <input type="number" id="cnm-uc-duration-seconds" name="duration_seconds" class="cnm-cur-input" min="1" value="900">
                                <div class="cnm-uc-preset-row">
                                    <button type="button" class="cnm-uc-duration-preset cnm-adm-btn-ghost" data-seconds="600">10m</button>
                                    <button type="button" class="cnm-uc-duration-preset cnm-adm-btn-ghost" data-seconds="900">15m</button>
                                    <button type="button" class="cnm-uc-duration-preset cnm-adm-btn-ghost" data-seconds="1200">20m</button>
                                    <button type="button" class="cnm-uc-duration-preset cnm-adm-btn-ghost" data-seconds="1800">30m</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="cnm-cur-subpanel is-sky" style="margin-bottom: 0;">
                        <div class="cnm-uc-pane-head">
                            <div>
                                <strong style="color: var(--cnm-cur-sky-fg); font-size: 13.5px;">Closed Captions &amp; Transcript (.vtt)</strong>
                                <div style="color: var(--cnm-cur-muted); font-size: 12px;">Attach WebVTT closed captions for student accessibility and keyword search.</div>
                            </div>
                            <button type="button" id="cnm-uc-btn-sample-captions" class="cnm-adm-btn-ghost">Use sample_captions.vtt</button>
                        </div>
                        <div class="cnm-cur-grid-2" style="margin-bottom: 0; align-items: end;">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-captions-url">Captions Filename / URL (.vtt)</label>
                                <input type="text" id="cnm-uc-captions-url" name="captions_url" class="cnm-cur-input" placeholder="e.g. sample_captions.vtt">
                            </div>
                            <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                <input type="file" id="cnm-uc-captions-file" class="cnm-cur-input" accept=".vtt,text/vtt" aria-label="Select chapter captions file" style="flex: 1 1 180px; width: auto;">
                                <button type="button" id="cnm-uc-btn-upload-captions" class="cnm-adm-btn-ghost">Upload .vtt</button>
                            </div>
                        </div>
                        <div id="cnm-uc-captions-status" style="display: none; font-size: 12px; color: var(--cnm-cur-sky-fg); margin-top: 6px;"></div>
                    </div>
                </div>

                <!-- Tab 2: Chapter PDF, Notes & Formula Sheet (.pdf) -->
                <div id="cnm-uc-pane-pdf" class="cnm-uc-tab-pane" role="tabpanel" aria-labelledby="cnm-uc-tab-pdf" style="display: none;">
                    <div class="cnm-cur-subpanel is-sky">
                        <div class="cnm-uc-pane-head">
                            <div>
                                <strong style="color: var(--cnm-cur-sky-fg); font-size: 13.5px;">Chapter PDF Study Notes &amp; Printable Worksheet (.pdf)</strong>
                                <div style="color: var(--cnm-cur-muted); font-size: 12px;">Upload a protected `.pdf` supplement or enter the chapter study guide title and summary.</div>
                            </div>
                        </div>
                        <div id="cnm-uc-pdf-dropzone" class="cnm-uc-dropzone">
                            <div class="cnm-uc-dropzone-copy">
                                <strong>Drop Chapter `.pdf` Notes / Derivation Sheet or Browse File</strong>
                                <span>Max <?php echo esc_html((string) $uploadLimits['max_pdf_mb']); ?>MB &middot; Served to entitled students via protected stream</span>
                            </div>
                            <div class="cnm-uc-dropzone-controls">
                                <input type="file" id="cnm-uc-pdf-file" class="cnm-cur-input" accept="application/pdf,.pdf" aria-label="Select chapter PDF file">
                                <button type="button" id="cnm-uc-btn-upload-pdf" class="cnm-cur-btn-primary">Upload .pdf Now</button>
                            </div>
                        </div>
                        <div id="cnm-uc-pdf-status" style="display: none; font-size: 12px; color: var(--cnm-cur-emerald-fg); margin-top: 6px;"></div>

                        <div class="cnm-cur-grid-2" style="margin-top: 12px; margin-bottom: 10px;">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-pdf-title">PDF / Study Material Title</label>
                                <input type="text" id="cnm-uc-pdf-title" name="pdf_title" class="cnm-cur-input" placeholder="e.g. Complete Chapter Derivation &amp; Revision Sheet (PDF)">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-pdf-url">Attached PDF Filename / URL</label>
                                <input type="text" id="cnm-uc-pdf-url" name="pdf_url" class="cnm-cur-input" placeholder="e.g. chapter_notes.pdf (auto-filled on upload)">
                            </div>
                        </div>
                        <div>
                            <label class="cnm-cur-label" for="cnm-uc-handbook-summary">Chapter Concept Notes / Handbook Summary</label>
                            <textarea id="cnm-uc-handbook-summary" name="handbook_summary" class="cnm-cur-textarea" rows="3" placeholder="Key conceptual takeaways, physical intuition, and core exam revision points..."></textarea>
                        </div>
                    </div>

                    <div class="cnm-cur-subpanel is-gold" style="margin-bottom: 0;">
                        <div class="cnm-uc-pane-head">
                            <div>
                                <strong style="color: var(--cnm-cur-accent); font-size: 13.5px;">High-Yield Formula Card &amp; Exam Trap Validity Conditions</strong>
                                <div style="color: var(--cnm-cur-muted); font-size: 12px;">Every JEE/NEET formula card pairs the mathematical expression with explicit validity conditions.</div>
                            </div>
                        </div>
                        <div class="cnm-cur-grid-2" style="margin-bottom: 0;">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-formula-expression">Formula Expression</label>
                                <input type="text" id="cnm-uc-formula-expression" name="formula_expression" class="cnm-cur-input" placeholder="e.g. τ_net = I α  |  L = I ω  |  ΔG = ΔH - TΔS">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-formula-conditions">Validity Conditions &amp; When NOT to Use</label>
                                <input type="text" id="cnm-uc-formula-conditions" name="formula_conditions" class="cnm-cur-input" placeholder="e.g. Rigid body about fixed axis or COM; invalid for non-inertial axis without pseudo-torque">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab 3: Chapter Test (MCQ) & Practice Exercise -->
                <div id="cnm-uc-pane-test" class="cnm-uc-tab-pane" role="tabpanel" aria-labelledby="cnm-uc-tab-test" style="display: none;">
                    <div class="cnm-cur-subpanel is-gold">
                        <div class="cnm-uc-pane-head">
                            <div>
                                <strong style="color: var(--cnm-cur-accent); font-size: 13.5px;">Chapter Concept Test (4-Option Single-Correct MCQ)</strong>
                                <div style="color: var(--cnm-cur-muted); font-size: 12px;">Appends or updates a concept checkpoint question on this chapter's primary lesson.</div>
                            </div>
                            <button type="button" id="cnm-uc-btn-fill-sample-mcq" class="cnm-adm-btn-gold-outline">+ Fill Sample JEE/NEET MCQ</button>
                        </div>
                        <div style="margin-bottom: 10px;">
                            <label class="cnm-cur-label" for="cnm-uc-mcq-prompt">Question Prompt</label>
                            <textarea id="cnm-uc-mcq-prompt" class="cnm-cur-textarea" rows="2" placeholder="Enter a conceptual JEE/NEET multiple-choice question for this chapter..."></textarea>
                        </div>
                        <div class="cnm-cur-grid-2" style="margin-bottom: 10px;">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-mcq-choice-a">Choice A</label>
                                <input type="text" id="cnm-uc-mcq-choice-a" class="cnm-cur-input" placeholder="Option A">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-mcq-choice-b">Choice B</label>
                                <input type="text" id="cnm-uc-mcq-choice-b" class="cnm-cur-input" placeholder="Option B">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-mcq-choice-c">Choice C</label>
                                <input type="text" id="cnm-uc-mcq-choice-c" class="cnm-cur-input" placeholder="Option C">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-mcq-choice-d">Choice D</label>
                                <input type="text" id="cnm-uc-mcq-choice-d" class="cnm-cur-input" placeholder="Option D">
                            </div>
                        </div>
                        <div class="cnm-cur-grid-2-1" style="margin-bottom: 0;">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-mcq-explanation">Step-by-Step Solution &amp; Explanation</label>
                                <input type="text" id="cnm-uc-mcq-explanation" class="cnm-cur-input" placeholder="Explain why the correct choice holds and why common traps fail...">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-mcq-correct">Correct Choice</label>
                                <select id="cnm-uc-mcq-correct" class="cnm-cur-select">
                                    <option value="A">Choice A</option>
                                    <option value="B">Choice B</option>
                                    <option value="C">Choice C</option>
                                    <option value="D">Choice D</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="cnm-cur-subpanel is-emerald" style="margin-bottom: 0;">
                        <div class="cnm-uc-pane-head">
                            <div>
                                <strong style="color: var(--cnm-cur-emerald-fg); font-size: 13.5px;">Chapter Practice Exercise / Application Drill</strong>
                                <div style="color: var(--cnm-cur-muted); font-size: 12px;">Add a structured problem-solving exercise with a worked hint/solution for students.</div>
                            </div>
                        </div>
                        <div class="cnm-cur-grid-2" style="margin-bottom: 10px;">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-exercise-title">Exercise Title</label>
                                <input type="text" id="cnm-uc-exercise-title" name="exercise_title" class="cnm-cur-input" placeholder="e.g. Application Drill 1: Conservation &amp; Boundary Analysis">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-exercise-solution">Worked Solution / Method Hint</label>
                                <input type="text" id="cnm-uc-exercise-solution" name="exercise_solution" class="cnm-cur-input" placeholder="e.g. Identify the invariant axis first, then equate impulse-momentum...">
                            </div>
                        </div>
                        <div>
                            <label class="cnm-cur-label" for="cnm-uc-exercise-prompt">Exercise Problem Statement</label>
                            <textarea id="cnm-uc-exercise-prompt" name="exercise_prompt" class="cnm-cur-textarea" rows="2" placeholder="Describe the practice problem or derivation task for the student..."></textarea>
                        </div>
                    </div>
                </div>

                <!-- Tab 4: Sequencing & Student Options (Bookmarks & Doubts) -->
                <div id="cnm-uc-pane-options" class="cnm-uc-tab-pane" role="tabpanel" aria-labelledby="cnm-uc-tab-options" style="display: none;">
                    <div class="cnm-cur-subpanel is-gold" style="margin-bottom: 0;">
                        <div class="cnm-uc-pane-head">
                            <div>
                                <strong style="color: var(--cnm-cur-accent); font-size: 13.5px;">Chapter Sequencing &amp; Student Engagement Controls</strong>
                                <div style="color: var(--cnm-cur-muted); font-size: 12px;">Configure chapter sequence number (`01..N`), student bookmarking, Ask-a-Doubt Q&amp;A thread, and publication status.</div>
                            </div>
                        </div>
                        <div class="cnm-cur-grid-2" style="margin-bottom: 14px;">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-sort-order">Chapter Sequence Number (`sort_order`)</label>
                                <input type="number" id="cnm-uc-sort-order" name="sort_order" class="cnm-cur-input" min="1" max="200" value="1">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-publish-status">Chapter Content Publication Status</label>
                                <select id="cnm-uc-publish-status" name="status" class="cnm-cur-select">
                                    <option value="published">Published (Live for entitled students)</option>
                                    <option value="draft">Draft (Hidden from students; Admin Preview enabled)</option>
                                </select>
                            </div>
                        </div>

                        <div class="cnm-uc-checkbox-stack">
                            <label class="cnm-uc-checkbox-card" for="cnm-uc-allow-bookmarks">
                                <input type="checkbox" id="cnm-uc-allow-bookmarks" name="allow_bookmarks" checked>
                                <div class="cnm-uc-checkbox-copy">
                                    <strong>Enable Student Chapter Bookmarks &amp; Timestamp Notes</strong>
                                    <span>Allows students to bookmark key video timestamps, formula cards, and personal revision notes on this chapter.</span>
                                </div>
                            </label>
                            <label class="cnm-uc-checkbox-card" for="cnm-uc-allow-doubts">
                                <input type="checkbox" id="cnm-uc-allow-doubts" name="allow_doubts" checked>
                                <div class="cnm-uc-checkbox-copy">
                                    <strong>Enable Student Ask-a-Doubt Q&amp;A on this Chapter</strong>
                                    <span>Allows students to post timestamp-linked conceptual doubts and view faculty answers inside the chapter player.</span>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="cnm-cur-modal-foot" style="margin-top: 18px;">
                    <div style="font-size: 12px; color: var(--cnm-cur-muted);">
                        Saves directly to this pre-built chapter slot without creating duplicate chapters or manual lessons.
                    </div>
                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <button type="button" id="cnm-btn-cancel-chapter-uploader" class="cnm-cur-btn-secondary">Cancel</button>
                        <button type="submit" id="cnm-btn-save-chapter-uploader" class="cnm-cur-btn-primary">Save &amp; Upload to Chapter</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Sticky Command Toolbar: Program Pills, Subject Stream Filter Bar, 1-Click 116-Chapter Sync, Live Search & Fixture Switch -->
    <div class="cnm-adm-toolbar" id="cnm-curriculum-toolbar">
        <div class="cnm-adm-toolbar-row">
            <div class="cnm-adm-pill-group">
                <?php
                $realTotal = (int) $stats['real_courses_count'];
                $allTotal = count($courses);
                ?>
                <button type="button" class="cnm-filter-pill active" data-filter="all" data-label="All Programs" data-real-count="<?php echo (int) $realTotal; ?>" data-all-count="<?php echo (int) $allTotal; ?>">
                    All Programs (<?php echo (int) $realTotal; ?>)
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
                    <button type="button" class="cnm-filter-pill<?php echo $realCount === 0 ? ' is-zero' : ''; ?>" data-filter="<?php echo esc_attr($code); ?>" data-label="<?php echo esc_attr($label); ?>" data-real-count="<?php echo (int) $realCount; ?>" data-all-count="<?php echo (int) $allCount; ?>">
                        <?php echo esc_html($label); ?> (<?php echo (int) $realCount; ?>)
                    </button>
                <?php endforeach; ?>
            </div>
            <span id="cnm-curriculum-results-count" class="cnm-adm-results-meta" aria-live="polite">
                Showing <?php echo (int) $realTotal; ?> of <?php echo (int) $realTotal; ?> courses
            </span>
        </div>

        <!-- Udemy-Style Subject Stream Quick Filter Pills & 1-Click Canonical 116-Chapter Sync -->
        <div class="cnm-adm-toolbar-row cnm-adm-subject-stream-bar" aria-label="Canonical Subject Stream Filter Bar">
            <div class="cnm-adm-pill-group cnm-subject-stream-pills">
                <button type="button" class="cnm-subject-stream-pill active" data-subject-pill="all">
                    All Streams (116 Chapters)
                </button>
                <button type="button" class="cnm-subject-stream-pill is-phy" data-subject-pill="physics">
                    Physics (26 Chapters)
                </button>
                <button type="button" class="cnm-subject-stream-pill is-chem" data-subject-pill="chemistry">
                    Chemistry (24 Chapters)
                </button>
                <button type="button" class="cnm-subject-stream-pill is-math" data-subject-pill="mathematics">
                    Mathematics (28 Chapters)
                </button>
                <button type="button" class="cnm-subject-stream-pill is-bio" data-subject-pill="biology">
                    Biology (38 Chapters)
                </button>
            </div>
            <button type="button" id="btnProvisionCanonicalChapters" class="cnm-cur-btn-primary cnm-btn-sync-canonical" title="Idempotently provision and sync all 116 canonical IIT-JEE &amp; NEET chapters across Physics, Chemistry, Mathematics, and Biology">
                Sync 116 JEE/NEET Chapters
            </button>
        </div>

        <div class="cnm-adm-toolbar-row">
            <div class="cnm-adm-search-wrap">
                <span class="cnm-adm-search-icon" aria-hidden="true">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </span>
                <input type="search" id="cnm-curriculum-search" class="cnm-adm-search-input" placeholder="Search course, chapter, lesson, or #ID..." aria-label="Search curriculum">
            </div>
            <select id="cnm-curriculum-stream-filter" class="cnm-adm-select" aria-label="Filter by exam stream">
                <option value="all">All Streams</option>
                <option value="jee">JEE</option>
                <option value="neet">NEET</option>
                <option value="shared">JEE &amp; NEET</option>
            </select>
            <select id="cnm-curriculum-class-filter" class="cnm-adm-select" aria-label="Filter by class level">
                <option value="all">All Classes</option>
                <option value="11">Class 11</option>
                <option value="12">Class 12</option>
                <option value="both">Class 11 &amp; 12</option>
            </select>
            <select id="cnm-curriculum-subject-filter" class="cnm-adm-select" aria-label="Filter by subject">
                <option value="all">All Subjects (116 Chapters)</option>
                <option value="physics">Physics (26 Chapters)</option>
                <option value="chemistry">Chemistry (24 Chapters)</option>
                <option value="mathematics">Mathematics (28 Chapters)</option>
                <option value="biology">Biology (38 Chapters)</option>
                <option value="mapping_pending">Mapping Pending</option>
            </select>
            <select id="cnm-curriculum-readiness-filter" class="cnm-adm-select" aria-label="Filter by readiness">
                <option value="all">All Readiness</option>
                <option value="published">Published</option>
                <option value="draft">Draft</option>
                <option value="live_degraded">Published w/ Gaps</option>
                <option value="video_pending">Video Pending</option>
                <option value="mapping_pending">Subtopic / Mapping Pending</option>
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

    $renderAdminLessonRow = static function (array $les, array $c, int $lesIdx = 0, int $lesTotal = 1, bool $isSectioned = true) use ($formatAdminDuration, $splitDemoTag, $adminSvgIcon): void {
        $isLesPublished = ($les['status'] ?? 'draft') === 'published';
        $hasPdf = !empty($les['has_resource']);
        $hasCaptions = !empty($les['has_captions']);
        $visualsCount = isset($les['visuals_count']) ? (int) $les['visuals_count'] : (is_array($les['visuals'] ?? null) ? count($les['visuals']) : 0);
        $hasFormulaChart = !empty($les['has_formula_chart']) || !empty($les['formula_chart']);
        $hasHandbook = !empty($les['has_handbook']) || !empty($les['handbook']);
        $mediaAvailable = !empty($les['media_exists']) || !empty($les['media_available']);
        $isTaxMapped = ($les['taxonomy_status'] ?? '') === 'mapped' || !empty($les['subject_name']);
        $durSecs = (int) ($les['duration_seconds'] ?? 0);
        $isLesDegraded = $isLesPublished && (!$mediaAvailable || !$isTaxMapped || $durSecs <= 0);
        $lesStatusClass = $isLesPublished ? ($isLesDegraded ? 'is-published-degraded' : 'is-published') : 'is-draft';
        $lesStatusTitle = $isLesPublished
            ? ($isLesDegraded ? 'Published to students with content gaps (missing video, duration, or taxonomy)' : 'Published and ready for students')
            : 'Draft (hidden from students)';
        $pCodeLower = strtolower((string) ($c['product_code'] ?? ''));
        $isReconnectCourse = ($pCodeLower === 'reconnect');
        $lesTitleSplit = $splitDemoTag((string) ($les['title'] ?? ''));
        $sortOrderVal = (int) ($les['sort_order'] ?? 0);
        $orderPillText = $sortOrderVal === 0 ? ('Lec ' . ($lesIdx + 1) . ' · #0') : ('#' . $sortOrderVal);
        $gatesPassed = isset($les['gates_passed']) ? (int) $les['gates_passed'] : null;
        $gatesTotal = isset($les['gates_total']) ? (int) $les['gates_total'] : 6;
        $missingGates = is_array($les['missing_gates'] ?? null) ? $les['missing_gates'] : [];
        ?>
        <div class="cnm-lesson-row" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-lesson-status="<?php echo esc_attr($les['status'] ?? 'draft'); ?>" data-lesson-degraded="<?php echo $isLesDegraded ? '1' : '0'; ?>">
            <div class="cnm-lesson-main-info">
                <div class="cnm-lesson-title-line">
                    <span class="cnm-lesson-order-pill" title="<?php echo esc_attr('Lesson sort order: ' . $sortOrderVal); ?>"><?php echo esc_html($orderPillText); ?></span>
                    <strong class="cnm-lesson-title-text"><?php echo esc_html($lesTitleSplit['title']); ?></strong>
                    <?php if ($lesTitleSplit['is_demo']): ?>
                        <span class="cnm-badge-demo">FOUNDER DEMO</span>
                    <?php endif; ?>
                    <span class="cnm-adm-tabular cnm-lesson-duration">(<?php echo esc_html($formatAdminDuration($durSecs)); ?>)</span>
                    <?php if ($mediaAvailable): ?>
                        <span class="cnm-chip-badge is-ok"><?php echo $adminSvgIcon('play-circle', 12); ?><span><?php echo esc_html($les['media_reference']); ?></span></span>
                    <?php else: ?>
                        <span class="cnm-chip-badge is-danger"><?php echo $adminSvgIcon('alert-triangle', 12); ?><span>Video pending</span></span>
                    <?php endif; ?>
                    <?php if ($isLesDegraded): ?>
                        <span class="cnm-chip-badge is-warn" title="Students can see this lesson before required media/taxonomy are ready">Live &middot; Gaps</span>
                    <?php endif; ?>
                    <?php if ($isReconnectCourse && $gatesPassed !== null): ?>
                        <span class="cnm-gates-pill <?php echo $gatesPassed >= $gatesTotal ? 'is-complete' : ''; ?>" title="<?php echo esc_attr($gatesPassed >= $gatesTotal ? 'All 6 RECONNECT authoring gates passed' : ('Missing gates: ' . implode(', ', $missingGates))); ?>">
                            Gates: <?php echo (int) $gatesPassed; ?>/<?php echo (int) $gatesTotal; ?>
                        </span>
                    <?php endif; ?>
                    <?php if ($hasCaptions): ?>
                        <span class="cnm-chip-badge is-sky">CC .vtt</span>
                    <?php endif; ?>
                    <?php if ($visualsCount > 0): ?>
                        <span class="cnm-chip-badge is-gold"><?php echo $adminSvgIcon('image', 12); ?><span><?php echo (int) $visualsCount; ?> Visual<?php echo $visualsCount > 1 ? 's' : ''; ?></span></span>
                    <?php endif; ?>
                    <?php if ($hasFormulaChart): ?>
                        <span class="cnm-chip-badge is-purple"><?php echo $adminSvgIcon('sliders', 12); ?><span>Formula Chart</span></span>
                    <?php endif; ?>
                    <?php if ($hasHandbook): ?>
                        <span class="cnm-chip-badge is-sky"><?php echo $adminSvgIcon('book', 12); ?><span>Handbook</span></span>
                    <?php endif; ?>
                    <?php if ($hasPdf): ?>
                        <span class="cnm-chip-badge is-sky">
                            <?php echo $adminSvgIcon('file-text', 12); ?><span><?php echo esc_html($les['resource_title'] ?: 'PDF Notes'); ?></span>
                        </span>
                    <?php endif; ?>
                </div>

                <!-- Taxonomy Breadcrumb & Crosslink -->
                <div class="cnm-lesson-tax-line">
                    <?php
                    $lesSubjName = trim((string) ($les['subject_name'] ?? ''));
                    $lesTopicName = trim((string) ($les['topic_name'] ?? ''));
                    $lesSubTopicName = trim((string) ($les['sub_topic_name'] ?? ''));
                    $taxParts = array_values(array_filter([$lesSubjName, $lesTopicName, $lesSubTopicName]));
                    ?>
                    <?php if (!empty($taxParts)): ?>
                        <span class="cnm-adm-inline-badge"><?php echo $adminSvgIcon('book-open', 12); ?><span><?php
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
                        <span class="cnm-topic-pending-hint">Mapping pending</span>
                    <?php endif; ?>

                    <?php if (!empty($les['linked_practice_lesson_id'])): ?>
                        <span class="cnm-adm-inline-badge" style="color: var(--cnm-cur-sky-fg);">&bull; <?php echo $adminSvgIcon('link-2', 12); ?><span>Linked Practice: Lesson #<?php echo esc_html($les['linked_practice_lesson_id']); ?></span></span>
                    <?php endif; ?>
                    <?php if (!empty($les['linked_concept_lesson_id'])): ?>
                        <span class="cnm-adm-inline-badge" style="color: var(--cnm-cur-accent);">&bull; <?php echo $adminSvgIcon('link-2', 12); ?><span>Linked Concept: Lesson #<?php echo esc_html($les['linked_concept_lesson_id']); ?></span></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="cnm-lesson-actions-row">
                <?php if ($isSectioned && $lesTotal > 1): ?>
                    <button type="button" class="cnm-adm-reorder-btn" data-reorder-type="lesson" data-direction="up" data-course-id="<?php echo esc_attr($c['id']); ?>" data-section-id="<?php echo esc_attr($les['section_id'] ?? ''); ?>" data-lesson-id="<?php echo esc_attr($les['id']); ?>" title="Move lesson up" aria-label="Move lesson up" <?php echo $lesIdx === 0 ? 'disabled' : ''; ?>>&uarr;</button>
                    <button type="button" class="cnm-adm-reorder-btn" data-reorder-type="lesson" data-direction="down" data-course-id="<?php echo esc_attr($c['id']); ?>" data-section-id="<?php echo esc_attr($les['section_id'] ?? ''); ?>" data-lesson-id="<?php echo esc_attr($les['id']); ?>" title="Move lesson down" aria-label="Move lesson down" <?php echo $lesIdx >= ($lesTotal - 1) ? 'disabled' : ''; ?>>&darr;</button>
                <?php endif; ?>
                <?php if ($isReconnectCourse): ?>
                    <a href="<?php echo esc_url(site_url('/admin/reconnect-authoring?lesson_id=' . (int) $les['id'])); ?>" class="cnm-studio-bridge-link" title="Open full 7-tab RECONNECT Authoring Studio &amp; 6-gate checklist">
                        Authoring Studio &nearr;
                    </a>
                <?php endif; ?>
                <button type="button" class="cnm-toggle-lesson-status-btn cnm-status-toggle-btn <?php echo esc_attr($lesStatusClass); ?>" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-current-status="<?php echo esc_attr($les['status'] ?? 'draft'); ?>" title="<?php echo esc_attr($lesStatusTitle); ?>">
                    <?php echo $isLesPublished ? '● Published' : '○ Draft'; ?>
                </button>
                <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $les['id'] . '?preview=1')); ?>" target="_blank" class="cnm-adm-btn-ghost">
                    Preview
                </a>
                <button type="button" class="cnm-btn-edit-lesson cnm-adm-btn-ghost" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-course-id="<?php echo esc_attr($c['id']); ?>" data-product-code="<?php echo esc_attr($pCodeLower); ?>">
                    Quick Edit &amp; PDF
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
            <div class="cnm-courses-empty-state">
                <p class="cnm-courses-empty-title">No courses created yet.</p>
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
                $publishedLessonsInCourse = 0;
                $publishedDegradedInCourse = 0;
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
                        $isSlPub = (($sl['status'] ?? 'draft') === 'published');
                        $durSl = (int) ($sl['duration_seconds'] ?? 0);
                        if (!$hasMedia) $videoPendingCount++;
                        if (!$hasTax) $mappingPendingLessons++;
                        if ($hasMedia && $hasTax) $readyLessons++;
                        if ($isSlPub) {
                            $publishedLessonsInCourse++;
                            if (!$hasMedia || !$hasTax || $durSl <= 0) {
                                $publishedDegradedInCourse++;
                            }
                        }
                    }
                }
                foreach ($unsectioned as $ul) {
                    $totalLessons++;
                    $searchTokens[] = '#' . ($ul['id'] ?? '');
                    $searchTokens[] = (string) ($ul['title'] ?? '');
                    $hasMedia = !empty($ul['media_exists']) || !empty($ul['media_available']);
                    $hasTax = !empty($ul['subject_name']);
                    $isUlPub = (($ul['status'] ?? 'draft') === 'published');
                    $durUl = (int) ($ul['duration_seconds'] ?? 0);
                    if (!$hasMedia) $videoPendingCount++;
                    if (!$hasTax) $mappingPendingLessons++;
                    if ($hasMedia && $hasTax) $readyLessons++;
                    if ($isUlPub) {
                        $publishedLessonsInCourse++;
                        if (!$hasMedia || !$hasTax || $durUl <= 0) {
                            $publishedDegradedInCourse++;
                        }
                    }
                }

                $readyLessons = isset($c['ready_lessons_count']) ? (int) $c['ready_lessons_count'] : $readyLessons;
                $videoPendingCount = isset($c['video_pending_count']) ? (int) $c['video_pending_count'] : $videoPendingCount;
                $mappingPendingLessons = isset($c['mapping_pending_lessons_count']) ? (int) $c['mapping_pending_lessons_count'] : $mappingPendingLessons;
                $publishedDegradedInCourse = isset($c['published_degraded_lessons_count']) ? (int) $c['published_degraded_lessons_count'] : $publishedDegradedInCourse;
                $isCourseLiveDegraded = $isPublished && (!empty($c['is_live_degraded']) || $publishedLessonsInCourse === 0 || $publishedDegradedInCourse > 0);
                $courseStatusClass = $isPublished ? ($isCourseLiveDegraded ? 'is-published-degraded' : 'is-published') : 'is-draft';
                $courseStatusTitle = $isPublished
                    ? ($isCourseLiveDegraded ? 'Published to students with empty or incomplete lessons' : 'Published and ready for students')
                    : 'Draft (hidden from students)';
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
                $streamLower = strtolower($examStream);
                $hasJeeStream = str_contains($streamLower, 'jee');
                $hasNeetStream = str_contains($streamLower, 'neet');
                $streamAttr = ($hasJeeStream && $hasNeetStream) ? 'shared' : ($hasNeetStream ? 'neet' : ($hasJeeStream ? 'jee' : 'shared'));

                $rawClassLevel = trim((string) ($courseMeta['class_level'] ?? ($c['class_level'] ?? '')));
                $classLevelDisplay = '';
                if ($rawClassLevel !== '') {
                    $classLevelDisplay = preg_match('/^class\b/i', $rawClassLevel) ? $rawClassLevel : ('Class ' . $rawClassLevel);
                }
                $has11 = str_contains($rawClassLevel, '11');
                $has12 = str_contains($rawClassLevel, '12');
                $classAttr = ($has11 && $has12) ? 'both' : ($has11 ? '11' : ($has12 ? '12' : 'unset'));
                $streamBadgeText = $classLevelDisplay !== '' ? ($examStream . ' · ' . $classLevelDisplay) : $examStream;

                $courseSubjectName = trim((string) ($c['subject_name'] ?? ''));
                if ($courseSubjectName === '' && !empty($sections)) {
                    $secSubjs = array_unique(array_filter(array_map(static fn($s) => trim((string) ($s['subject_name'] ?? '')), $sections)));
                    if (count($secSubjs) === 1) {
                        $courseSubjectName = reset($secSubjs);
                    }
                }
                if ($courseSubjectName !== '') {
                    $searchTokens[] = $courseSubjectName;
                }
                $searchTokens[] = $streamBadgeText;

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
                     data-stream="<?php echo esc_attr($streamAttr); ?>"
                     data-class-level="<?php echo esc_attr($classAttr); ?>"
                     data-is-fixture="<?php echo $isFixture ? '1' : '0'; ?>"
                     data-status="<?php echo esc_attr($c['status'] ?? 'draft'); ?>"
                     data-live-degraded="<?php echo $isCourseLiveDegraded ? '1' : '0'; ?>"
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
                                    <span class="cnm-course-title-text">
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
                                    <span class="cnm-badge-program">
                                        <?php echo esc_html($c['product_code'] ?? 'GENERAL'); ?>
                                    </span>
                                    <span class="cnm-badge-stream">
                                        <?php echo esc_html($streamBadgeText); ?>
                                    </span>
                                    <span class="cnm-adm-tabular cnm-course-meta-counts">
                                        #<?php echo esc_html($c['id']); ?> &middot; <?php echo (int) $secCountNum; ?> <?php echo $secCountNum === 1 ? 'Chapter' : 'Chapters'; ?> &middot; <?php echo (int) $totalLessons; ?> <?php echo $totalLessons === 1 ? 'Lesson' : 'Lessons'; ?>
                                    </span>
                                    <span class="cnm-readiness-pill <?php echo esc_attr($readinessClass); ?>">
                                        <?php echo esc_html($readinessLabel); ?>
                                    </span>
                                    <?php if ($courseTaxStatus === 'mapped' && $courseSubjectName !== ''): ?>
                                        <span class="cnm-badge-mapped">Mapped: <?php echo esc_html($courseSubjectName); ?></span>
                                    <?php else: ?>
                                        <span class="cnm-badge-pending">Mapping pending</span>
                                    <?php endif; ?>
                                    <?php if ($isCourseLiveDegraded): ?>
                                        <span class="cnm-chip-badge is-warn">Live &middot; Gaps</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="cnm-course-actions-row">
                            <button type="button" class="cnm-toggle-course-status-btn cnm-status-toggle-btn <?php echo esc_attr($courseStatusClass); ?>" data-course-id="<?php echo esc_attr($c['id']); ?>" data-current-status="<?php echo esc_attr($c['status'] ?? 'draft'); ?>" title="<?php echo esc_attr($courseStatusTitle); ?>">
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
                                <span>No chapters or lessons created in this course yet.</span>
                                <button type="button" class="cnm-btn-empty-add-section cnm-adm-btn-gold-outline" data-course-id="<?php echo esc_attr($c['id']); ?>" data-course-title="<?php echo esc_attr($c['title']); ?>">
                                    + Add First Chapter
                                </button>
                            </div>
                        <?php else: ?>
                            <div style="display: flex; flex-direction: column; gap: 14px;">
                                <?php foreach ($sections as $secIdx => $sec):
                                    $lessons = $sec['lessons'] ?? [];
                                    $secLesCount = count($lessons);
                                    $secMeta = $sec['section_meta'] ?? ($sec['meta'] ?? []);
                                    $secTaxStatus = $secMeta['taxonomy_status'] ?? ($sec['taxonomy_status'] ?? 'mapping_pending');
                                    $secChapterKey = trim((string) ($secMeta['chapter_key'] ?? ($sec['chapter_key'] ?? '')));
                                    $secTopicName = trim((string) ($sec['topic_name'] ?? ''));
                                    $secSubjectName = trim((string) ($sec['subject_name'] ?? ''));
                                    $secPrereqNote = $secMeta['prerequisite_note'] ?? ($sec['prerequisite_note'] ?? '');
                                    $secMappedLabel = $secTopicName !== '' ? $secTopicName : $secChapterKey;
                                    $chInv = is_array($sec['chapter_inventory'] ?? null)
                                        ? $sec['chapter_inventory']
                                        : $resolveChapterInventoryAndWeightage($sec, $c, (int) $secIdx);
                                ?>
                                    <div class="cnm-section-card cnm-cur-section-block"
                                         data-section-id="<?php echo esc_attr($sec['id']); ?>"
                                         data-course-id="<?php echo esc_attr($c['id']); ?>"
                                         data-primary-lesson-id="<?php echo esc_attr($chInv['primary_lesson_id']); ?>">
                                        <!-- Section Header -->
                                        <div class="cnm-section-header">
                                            <div class="cnm-section-title-group">
                                                <span class="cnm-chapter-seq-pill cnm-adm-tabular"><?php echo esc_html($chInv['seq_label']); ?></span>
                                                <span class="cnm-section-folder-icon"><?php echo $adminSvgIcon('folder', 14); ?></span>
                                                <span class="cnm-section-title-text">
                                                    <?php echo esc_html($sec['title']); ?>
                                                </span>
                                                <span class="cnm-chapter-weightage-badge <?php echo esc_attr($chInv['yield_class']); ?>"
                                                      data-chapter-weightage-badge="1"
                                                      title="Exam Weightage &amp; Pareto 80/20 Yield Classification">
                                                    <?php echo esc_html($chInv['weightage_display']); ?>
                                                </span>
                                                <span class="cnm-adm-tabular cnm-section-order-meta">
                                                    (Order: <span class="cnm-sec-order-num"><?php echo esc_html($sec['sort_order'] ?? ($secIdx + 1)); ?></span> &bull; <?php echo (int) $secLesCount; ?> <?php echo $secLesCount === 1 ? 'Lesson' : 'Lessons'; ?>)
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
                                                    <span class="cnm-section-prereq-note">&bull; Prerequisite: <?php echo esc_html($secPrereqNote); ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="cnm-section-actions-row">
                                                <?php if ($secCountNum > 1): ?>
                                                    <button type="button" class="cnm-adm-reorder-btn" data-reorder-type="section" data-direction="up" data-course-id="<?php echo esc_attr($c['id']); ?>" data-section-id="<?php echo esc_attr($sec['id']); ?>" title="Move chapter up" aria-label="Move chapter up" <?php echo $secIdx === 0 ? 'disabled' : ''; ?>>&uarr;</button>
                                                    <button type="button" class="cnm-adm-reorder-btn" data-reorder-type="section" data-direction="down" data-course-id="<?php echo esc_attr($c['id']); ?>" data-section-id="<?php echo esc_attr($sec['id']); ?>" title="Move chapter down" aria-label="Move chapter down" <?php echo $secIdx >= ($secCountNum - 1) ? 'disabled' : ''; ?>>&darr;</button>
                                                <?php endif; ?>
                                                <button type="button"
                                                        class="cnm-cur-btn cnm-cur-btn-upload-chapter cnm-cur-btn-primary"
                                                        data-upload-section-id="<?php echo esc_attr($sec['id']); ?>"
                                                        data-section-id="<?php echo esc_attr($sec['id']); ?>"
                                                        data-course-id="<?php echo esc_attr($c['id']); ?>"
                                                        data-primary-lesson-id="<?php echo esc_attr($chInv['primary_lesson_id']); ?>">
                                                    + Upload Content (Video / PDF / Test / Exercise)
                                                </button>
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

                                        <!-- Udemy-Style Chapter Content Inventory Badges -->
                                        <div class="cnm-chapter-inventory-strip" aria-label="Chapter Content Inventory">
                                            <span class="cnm-inv-badge <?php echo $chInv['has_video'] ? 'is-emerald' : 'is-amber'; ?>" data-inv-badge="video">
                                                &#127916; <?php echo $chInv['has_video'] ? ('Video' . ($chInv['video_reference'] !== '' ? ' &middot; ' . esc_html($chInv['video_reference']) : '')) : 'Video pending'; ?>
                                            </span>
                                            <span class="cnm-inv-badge <?php echo $chInv['pdf_notes_count'] > 0 ? 'is-emerald' : 'is-neutral'; ?>" data-inv-badge="pdf">
                                                &#128196; PDF / Notes (<?php echo (int) $chInv['pdf_notes_count']; ?>)
                                            </span>
                                            <span class="cnm-inv-badge <?php echo $chInv['mcq_count'] > 0 ? 'is-emerald' : 'is-neutral'; ?>" data-inv-badge="mcq">
                                                &#129514; Test / MCQ (<?php echo (int) $chInv['mcq_count']; ?>)
                                            </span>
                                            <span class="cnm-inv-badge <?php echo $chInv['exercise_count'] > 0 ? 'is-emerald' : 'is-neutral'; ?>" data-inv-badge="exercise">
                                                &#127947;&#65039; Exercise (<?php echo (int) $chInv['exercise_count']; ?>)
                                            </span>
                                            <span class="cnm-inv-badge <?php echo $chInv['allow_bookmarks'] ? 'is-sky' : 'is-neutral'; ?>" data-inv-badge="bookmarks">
                                                &#128278; <?php echo $chInv['allow_bookmarks'] ? 'Bookmarks On' : 'Bookmarks Off'; ?>
                                            </span>
                                            <span class="cnm-inv-badge <?php echo $chInv['allow_doubts'] ? 'is-purple' : 'is-neutral'; ?>" data-inv-badge="doubts">
                                                &#128172; <?php echo $chInv['allow_doubts'] ? 'Doubts Q&amp;A On' : 'Doubts Q&amp;A Off'; ?>
                                            </span>
                                        </div>

                                        <!-- Lessons List -->
                                        <?php if (empty($lessons)): ?>
                                            <div class="cnm-section-empty-msg">
                                                No lessons in this chapter &mdash; click <strong>+ Upload Content</strong> above to attach video, PDF, test, or exercises directly.
                                            </div>
                                        <?php else: ?>
                                            <div class="cnm-section-lessons-stack">
                                                <?php foreach ($lessons as $lesIdx => $les) { $renderAdminLessonRow($les, $c, (int) $lesIdx, $secLesCount, true); } ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>

                                <?php if (!empty($unsectioned)): ?>
                                    <!-- Unassigned Lessons Recovery Bucket -->
                                    <div class="cnm-unsectioned-card">
                                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; flex-wrap: wrap; gap: 8px;">
                                            <div style="display: flex; align-items: center; gap: 8px;">
                                                <span class="cnm-adm-inline-badge" style="color: var(--cnm-cur-amber-fg); font-weight: 800; font-size: 13.5px;"><?php echo $adminSvgIcon('alert-triangle', 14); ?><span>Unassigned Lessons &mdash; Assign to a Chapter</span></span>
                                                <span class="cnm-badge-pending"><?php echo count($unsectioned); ?> lesson<?php echo count($unsectioned) === 1 ? '' : 's'; ?></span>
                                            </div>
                                            <span style="font-size: 11.5px; color: var(--cnm-cur-muted);">Click "Quick Edit &amp; PDF" on any lesson below to assign it to a chapter.</span>
                                        </div>
                                        <div style="display: flex; flex-direction: column; gap: 8px;">
                                            <?php $unsecTotal = count($unsectioned); foreach ($unsectioned as $uIdx => $uLes) { $renderAdminLessonRow($uLes, $c, (int) $uIdx, $unsecTotal, false); } ?>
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
            <h3 id="cnm-confirm-modal-title" class="cnm-confirm-modal-title">Confirm Action</h3>
            <p id="cnm-confirm-modal-msg" class="cnm-confirm-modal-msg"></p>
            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" id="cnm-confirm-cancel-btn" class="cnm-cur-btn-secondary">Cancel</button>
                <button type="button" id="cnm-confirm-ok-btn" style="background: #DC2626; color: #FFFFFF; border: none; font-weight: 700; padding: 0 18px; border-radius: 8px; font-size: 13px; cursor: pointer;">Delete</button>
            </div>
        </div>
    </div>

    <!-- Bulk CSV/JSON MCQ & Multi-Lecture Importer Modal -->
    <div id="cnm-bulk-import-modal" class="cnm-cur-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnm-bulk-import-modal-title" style="display: none;">
        <div class="cnm-cur-modal-card is-wide is-gold" style="max-width: 860px; width: 95%;">
            <div class="cnm-cur-modal-head">
                <div>
                    <h3 id="cnm-bulk-import-modal-title" class="cnm-cur-panel-title">Bulk CSV / JSON Curriculum Importer</h3>
                    <p style="margin: 4px 0 0; font-size: 12px; color: var(--cnm-text-muted, #9FB0C7);">Validate balanced LaTeX ($...$), preview row-by-row errors, and idempotently commit MCQs or multi-lecture playlists.</p>
                </div>
                <button type="button" id="cnm-btn-close-bulk-import" class="cnm-cur-modal-close" aria-label="Close Bulk Importer" style="min-width: 44px; min-height: 44px;">&times;</button>
            </div>

            <div id="cnm-bulk-import-alert" class="cnm-cur-alert" role="alert" style="display: none;"></div>

            <?php
            $cnmStarterPackCsvUrl  = function_exists('plugins_url')
                ? plugins_url('assets/templates/cnm-bulk-mcq-starter-pack.csv', CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
                : '/wp-content/plugins/cnm-dashboard/assets/templates/cnm-bulk-mcq-starter-pack.csv';
            $cnmStarterPackJsonUrl = function_exists('plugins_url')
                ? plugins_url('assets/templates/cnm-bulk-mcq-starter-pack.json', CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
                : '/wp-content/plugins/cnm-dashboard/assets/templates/cnm-bulk-mcq-starter-pack.json';
            ?>
            <div id="cnm-starter-pyq-pack-card" style="margin-top: 12px; padding: 12px 14px; border-radius: 10px; border: 1px solid var(--cnm-border-subtle, rgba(255,255,255,0.14)); background: var(--cnm-surface-elevated, rgba(255,255,255,0.04)); display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px;">
                <div style="flex: 1 1 280px;">
                    <strong style="font-size: 13px; display: block;">Vetted 64-Question High-Yield PYQ Starter Pack (2025/2026 Syllabus)</strong>
                    <span style="font-size: 12px; color: var(--cnm-text-muted, #9FB0C7);">Idempotently populates CBT Mocks (JEE Main &amp; NEET UG, 36 Qs each) + 34 canonical High-Yield chapter checkpoints across Physics, Chemistry, Maths &amp; Biology.</span>
                </div>
                <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
                    <button type="button" id="cnm-btn-seed-starter-pyq-pack" class="cnm-cur-btn-primary" style="min-height: 44px; font-size: 12.5px;">Load 64-Question High-Yield PYQ Starter Pack</button>
                    <a href="<?php echo esc_url($cnmStarterPackCsvUrl); ?>" download="cnm-bulk-mcq-starter-pack.csv" class="cnm-cur-btn-secondary" style="min-height: 44px; font-size: 12px; display: inline-flex; align-items: center; text-decoration: none;">Download 64-Q CSV</a>
                    <a href="<?php echo esc_url($cnmStarterPackJsonUrl); ?>" download="cnm-bulk-mcq-starter-pack.json" class="cnm-cur-btn-secondary" style="min-height: 44px; font-size: 12px; display: inline-flex; align-items: center; text-decoration: none;">Download 64-Q JSON</a>
                </div>
            </div>

            <form id="cnm-bulk-import-form" style="display: flex; flex-direction: column; gap: 14px; margin-top: 12px;">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px;">
                    <div>
                        <label for="cnm-bulk-import-type" class="cnm-cur-label">Import Mode</label>
                        <select id="cnm-bulk-import-type" class="cnm-cur-input" style="min-height: 44px;">
                            <option value="mcq">Bulk MCQs / Numerical / PYQs</option>
                            <option value="lectures">Bulk Multi-Lecture Chapter Playlist</option>
                        </select>
                    </div>
                    <div>
                        <label for="cnm-bulk-import-format" class="cnm-cur-label">Payload Format</label>
                        <select id="cnm-bulk-import-format" class="cnm-cur-input" style="min-height: 44px;">
                            <option value="auto">Auto-detect (CSV / JSON)</option>
                            <option value="csv">CSV (.csv)</option>
                            <option value="json">JSON (.json)</option>
                        </select>
                    </div>
                    <div>
                        <label for="cnm-bulk-import-course-id" class="cnm-cur-label">Default Course (Optional)</label>
                        <select id="cnm-bulk-import-course-id" class="cnm-cur-input" style="min-height: 44px;">
                            <option value="">Auto-resolve from payload</option>
                            <?php foreach (($courses ?? []) as $cItem): ?>
                                <option value="<?php echo (int) ($cItem['id'] ?? 0); ?>">
                                    <?php echo esc_html('#' . (int) ($cItem['id'] ?? 0) . ' · ' . (string) ($cItem['title'] ?? 'Course')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="cnm-bulk-import-lesson-id" class="cnm-cur-label">Target Lesson ID (MCQ Optional)</label>
                        <input type="number" id="cnm-bulk-import-lesson-id" class="cnm-cur-input" min="0" placeholder="e.g. 1204" style="min-height: 44px;">
                    </div>
                </div>

                <div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between;">
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <label for="cnm-bulk-import-file" class="cnm-cur-label" style="margin: 0;">Load File (.csv / .json)</label>
                        <input type="file" id="cnm-bulk-import-file" accept=".csv,.json,text/csv,application/json" style="font-size: 12px;">
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <button type="button" id="cnm-btn-dl-template-csv" class="cnm-cur-btn-secondary" style="min-height: 44px; font-size: 12px;">Download CSV Template</button>
                        <button type="button" id="cnm-btn-dl-template-json" class="cnm-cur-btn-secondary" style="min-height: 44px; font-size: 12px;">Download JSON Template</button>
                    </div>
                </div>

                <div>
                    <label for="cnm-bulk-import-payload" class="cnm-cur-label">CSV or JSON Payload</label>
                    <textarea id="cnm-bulk-import-payload" class="cnm-cur-input" rows="7" placeholder="Paste CSV rows or JSON array here, or load a file / sample template..." style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px;"></textarea>
                </div>

                <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                    <label for="cnm-bulk-import-skip-invalid" style="display: inline-flex; align-items: center; gap: 8px; font-size: 12.5px; cursor: pointer;">
                        <input type="checkbox" id="cnm-bulk-import-skip-invalid" value="1">
                        <span>Skip invalid rows on commit (commit valid rows only)</span>
                    </label>
                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <button type="button" id="cnm-btn-bulk-preview" class="cnm-cur-btn-secondary" style="min-height: 44px;">Run Dry-Run Preview</button>
                        <button type="submit" id="cnm-btn-bulk-commit" class="cnm-cur-btn-primary" disabled style="min-height: 44px;">Commit Validated Import</button>
                    </div>
                </div>
            </form>

            <!-- Dry-Run Preview Table -->
            <div id="cnm-bulk-preview-panel" style="display: none; margin-top: 16px; border-top: 1px solid var(--cnm-border-subtle, rgba(255,255,255,0.12)); padding-top: 14px;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; flex-wrap: wrap; gap: 8px;">
                    <strong style="font-size: 13px;">Dry-Run Validation Report</strong>
                    <span id="cnm-bulk-preview-summary" style="font-size: 12px; font-weight: 700;"></span>
                </div>
                <div style="max-height: 240px; overflow-y: auto; border: 1px solid var(--cnm-border-subtle, rgba(255,255,255,0.12)); border-radius: 8px;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 12px; text-align: left;">
                        <thead>
                            <tr style="border-bottom: 1px solid var(--cnm-border-subtle, rgba(255,255,255,0.12));">
                                <th style="padding: 8px 10px;">Row</th>
                                <th style="padding: 8px 10px;">Status</th>
                                <th style="padding: 8px 10px;">Summary</th>
                                <th style="padding: 8px 10px;">Validation / LaTeX Notes</th>
                            </tr>
                        </thead>
                        <tbody id="cnm-bulk-preview-tbody"></tbody>
                    </table>
                </div>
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
        if (e.key !== 'Escape') return;
        if (confirmModal && confirmModal.style.display === 'flex') {
            closeConfirmModal();
            return;
        }
        var modalPairs = [
            ['cnm-section-modal', 'cnm-btn-close-section-modal'],
            ['cnm-lesson-modal', 'cnm-btn-close-lesson-modal'],
            ['cnm-checkpoint-modal', 'cnm-btn-close-checkpoint-modal'],
            ['cnm-chapter-content-uploader-modal', 'cnm-btn-close-chapter-uploader'],
            ['cnm-bulk-import-modal', 'cnm-btn-close-bulk-import']
        ];
        for (var i = 0; i < modalPairs.length; i++) {
            var mEl = document.getElementById(modalPairs[i][0]);
            if (mEl && mEl.style.display !== 'none' && window.getComputedStyle(mEl).display !== 'none') {
                var closeBtn = document.getElementById(modalPairs[i][1]);
                if (closeBtn) closeBtn.click();
                else mEl.style.display = 'none';
                break;
            }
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

    // 1. Sticky Command Toolbar, Program Pills, Stream/Class Filters, Fixture Isolation & Accordions
    var filterBtns = document.querySelectorAll('.cnm-filter-pill');
    var courseRows = document.querySelectorAll('.cnm-course-admin-row');
    var searchInput = document.getElementById('cnm-curriculum-search');
    var streamSelect = document.getElementById('cnm-curriculum-stream-filter');
    var classSelect = document.getElementById('cnm-curriculum-class-filter');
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
        var streamVal = streamSelect ? streamSelect.value : 'all';
        var classVal = classSelect ? classSelect.value : 'all';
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

            var rowStream = row.getAttribute('data-stream') || 'shared';
            var matchStream = (streamVal === 'all')
                || (streamVal === 'shared' && rowStream === 'shared')
                || (streamVal === 'jee' && (rowStream === 'jee' || rowStream === 'shared'))
                || (streamVal === 'neet' && (rowStream === 'neet' || rowStream === 'shared'));

            var rowClass = row.getAttribute('data-class-level') || 'unset';
            var matchClass = (classVal === 'all')
                || (classVal === 'both' && rowClass === 'both')
                || (classVal === '11' && (rowClass === '11' || rowClass === 'both'))
                || (classVal === '12' && (rowClass === '12' || rowClass === 'both'));

            var rowSubj = row.getAttribute('data-subject') || 'mapping_pending';
            var matchSubj = (subj === 'all') || (subj === 'mapping_pending' ? row.getAttribute('data-tax-status') !== 'mapped' : rowSubj === subj);

            var matchReady = true;
            if (ready === 'published') matchReady = (row.getAttribute('data-status') === 'published');
            else if (ready === 'draft') matchReady = (row.getAttribute('data-status') !== 'published');
            else if (ready === 'live_degraded') matchReady = (row.getAttribute('data-live-degraded') === '1');
            else if (ready === 'video_pending') matchReady = (row.getAttribute('data-video-pending') === '1');
            else if (ready === 'mapping_pending') matchReady = (row.getAttribute('data-mapping-pending') === '1');
            else if (ready === 'unsectioned') matchReady = (row.getAttribute('data-unsectioned') === '1');

            var hay = row.getAttribute('data-search') || '';
            var matchSearch = !q || hay.indexOf(q) !== -1;

            if (matchProg && matchStream && matchClass && matchSubj && matchReady && matchSearch) {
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
        document.querySelectorAll('.cnm-subject-stream-pill').forEach(function(sPill) {
            sPill.classList.toggle('active', (sPill.getAttribute('data-subject-pill') || 'all') === subj);
        });
    }

    function setActiveProgramPill(code) {
        activeProgramFilter = code || 'all';
        filterBtns.forEach(function(b) {
            b.classList.toggle('active', (b.getAttribute('data-filter') || 'all') === activeProgramFilter);
        });
    }

    filterBtns.forEach(function(btn) {
        btn.addEventListener('click', function() {
            setActiveProgramPill(btn.getAttribute('data-filter') || 'all');
            applyCurriculumFilters();
        });
    });

    // Quick Subject Stream Pills (Physics 26 / Chemistry 24 / Mathematics 28 / Biology 38)
    document.querySelectorAll('.cnm-subject-stream-pill').forEach(function(sPill) {
        sPill.addEventListener('click', function() {
            var targetSubj = sPill.getAttribute('data-subject-pill') || 'all';
            if (subjectSelect) {
                subjectSelect.value = targetSubj;
            }
            applyCurriculumFilters();
            if (targetSubj !== 'all') {
                courseRows.forEach(function(row) {
                    if (row.style.display !== 'none') {
                        setCourseExpanded(row, true);
                    }
                });
            }
        });
    });

    // 1-Click Sync 116 JEE/NEET Canonical Chapters Button
    var btnProvisionCanonical = document.getElementById('btnProvisionCanonicalChapters');
    if (btnProvisionCanonical) {
        btnProvisionCanonical.addEventListener('click', function() {
            var origLabel = btnProvisionCanonical.textContent;
            btnProvisionCanonical.disabled = true;
            btnProvisionCanonical.textContent = 'Syncing 116 Chapters...';

            fetch('/wp-json/cnm-dashboard/v1/courses/admin/provision-canonical-chapters', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify({})
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btnProvisionCanonical.disabled = false;
                btnProvisionCanonical.textContent = origLabel;
                if (d && (d.success || d.status === 'ok')) {
                    var createdCount = parseInt(d.created_sections || d.sections_created || d.provisioned_sections || d.created_courses || 0, 10);
                    showAdminToast(d.message || '116 Canonical JEE/NEET Chapters synced and ready for direct upload.', false);
                    if (createdCount > 0 || d.reload) {
                        setTimeout(function() { window.location.reload(); }, 350);
                    }
                } else {
                    showAdminToast('Sync failed: ' + ((d && (d.message || d.error)) || 'Unable to provision canonical chapters.'), true);
                }
            })
            .catch(function(err) {
                btnProvisionCanonical.disabled = false;
                btnProvisionCanonical.textContent = origLabel;
                showAdminToast('Network error syncing chapters: ' + err.message, true);
            });
        });
    }

    if (searchInput) searchInput.addEventListener('input', applyCurriculumFilters);
    if (streamSelect) streamSelect.addEventListener('change', applyCurriculumFilters);
    if (classSelect) classSelect.addEventListener('change', applyCurriculumFilters);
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

    // Hydrate deep-link query params (e.g. Ctrl+K Omnibar ?search=#1160)
    (function hydrateFiltersFromUrl() {
        var qs = new URLSearchParams(window.location.search || '');
        var hasUrlFilter = false;
        var qParam = (qs.get('search') || '').trim();
        var progParam = (qs.get('program') || '').trim().toLowerCase();
        var subjParam = (qs.get('subject') || '').trim().toLowerCase();
        var readyParam = (qs.get('readiness') || '').trim().toLowerCase();
        var streamParam = (qs.get('stream') || '').trim().toLowerCase();
        var classParam = (qs.get('class_level') || '').trim().toLowerCase();

        if (progParam) {
            filterBtns.forEach(function(b) {
                if ((b.getAttribute('data-filter') || '') === progParam) {
                    setActiveProgramPill(progParam);
                    hasUrlFilter = true;
                }
            });
        }
        if (streamParam && streamSelect) {
            streamSelect.value = streamParam;
            hasUrlFilter = true;
        }
        if (classParam && classSelect) {
            classSelect.value = classParam;
            hasUrlFilter = true;
        }
        if (subjParam && subjectSelect) {
            subjectSelect.value = subjParam;
            hasUrlFilter = true;
        }
        if (readyParam && readinessSelect) {
            readinessSelect.value = readyParam;
            hasUrlFilter = true;
        }
        if (qParam && searchInput) {
            searchInput.value = qParam;
            hasUrlFilter = true;
            var qLower = qParam.toLowerCase();
            var matchedReal = false;
            var matchedFix = false;
            courseRows.forEach(function(row) {
                var hay = row.getAttribute('data-search') || '';
                if (hay.indexOf(qLower) !== -1) {
                    if (row.getAttribute('data-is-fixture') === '1') matchedFix = true;
                    else matchedReal = true;
                }
            });
            if (!matchedReal && matchedFix && showFixturesCheckbox) {
                showFixturesCheckbox.checked = true;
                updateProgramPillCounts(true);
            }
        }
        if (hasUrlFilter) {
            applyCurriculumFilters();
            var firstMatch = Array.prototype.find.call(courseRows, function(r) { return r.style.display !== 'none'; });
            if (firstMatch) {
                setCourseExpanded(firstMatch, true);
                setTimeout(function() {
                    try { firstMatch.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (e) {}
                }, 80);
            }
        }
    })();

    // Live KPI & Attention Queue recalculator after status mutations
    function recalculateCurriculumKpis() {
        var list = (window.cnm_curriculum && Array.isArray(window.cnm_curriculum.courses)) ? window.cnm_curriculum.courses : [];
        var realCourses = 0;
        var pubCourses = 0;
        var draftCourses = 0;
        var chapters = 0;
        var lessonsTotal = 0;
        var lessonsPub = 0;
        var vidPend = 0;
        var mapPend = 0;
        var unsecPend = 0;
        var liveDegradedCourses = 0;

        list.forEach(function(c) {
            if (c.is_fixture_like) return;
            realCourses++;
            var cIsPub = (String(c.status || 'draft').toLowerCase() === 'published');
            if (cIsPub) pubCourses++; else draftCourses++;

            var secs = Array.isArray(c.sections) ? c.sections : [];
            var unsec = Array.isArray(c.unsectioned_lessons) ? c.unsectioned_lessons : [];
            chapters += secs.length;
            unsecPend += unsec.length;

            var cLesAll = [];
            secs.forEach(function(s) {
                (s.lessons || []).forEach(function(l) { cLesAll.push(l); });
            });
            unsec.forEach(function(u) { cLesAll.push(u); });

            var cPubLes = 0;
            var cDegLes = 0;
            cLesAll.forEach(function(l) {
                lessonsTotal++;
                var lIsPub = (String(l.status || 'draft').toLowerCase() === 'published');
                var hasMedia = !!(l.media_exists || l.media_available);
                var hasTax = ((l.taxonomy_status || '') === 'mapped') || !!l.subject_name;
                var durOk = parseInt(l.duration_seconds || 0, 10) > 0;
                var lDeg = lIsPub && (!hasMedia || !hasTax || !durOk);

                if (lIsPub) {
                    lessonsPub++;
                    cPubLes++;
                }
                if (!hasMedia) vidPend++;
                if (!hasTax) mapPend++;
                if (lDeg) cDegLes++;

                l.is_live_degraded = lDeg;
                var lRow = document.querySelector('.cnm-lesson-row[data-lesson-id="' + l.id + '"]');
                if (lRow) {
                    lRow.setAttribute('data-lesson-status', lIsPub ? 'published' : 'draft');
                    lRow.setAttribute('data-lesson-degraded', lDeg ? '1' : '0');
                    var lBtn = lRow.querySelector('.cnm-toggle-lesson-status-btn');
                    if (lBtn) {
                        lBtn.classList.remove('is-published', 'is-published-degraded', 'is-draft');
                        lBtn.classList.add(lIsPub ? (lDeg ? 'is-published-degraded' : 'is-published') : 'is-draft');
                    }
                }
            });

            var cDeg = cIsPub && (cPubLes === 0 || cDegLes > 0);
            c.is_live_degraded = cDeg;
            if (cDeg) liveDegradedCourses++;

            var cRow = document.querySelector('.cnm-course-admin-row[data-course-id="' + c.id + '"]');
            if (cRow) {
                cRow.setAttribute('data-status', cIsPub ? 'published' : 'draft');
                cRow.setAttribute('data-live-degraded', cDeg ? '1' : '0');
                var cBtn = cRow.querySelector('.cnm-toggle-course-status-btn');
                if (cBtn) {
                    cBtn.classList.remove('is-published', 'is-published-degraded', 'is-draft');
                    cBtn.classList.add(cIsPub ? (cDeg ? 'is-published-degraded' : 'is-published') : 'is-draft');
                }
            }
        });

        var kpiCoursesSub = document.getElementById('cnm-kpi-courses-sub');
        if (kpiCoursesSub) kpiCoursesSub.textContent = pubCourses + ' published · ' + draftCourses + ' draft · ' + chapters + ' chapters';

        var kpiLessonsVal = document.getElementById('cnm-kpi-lessons-val');
        if (kpiLessonsVal) kpiLessonsVal.innerHTML = lessonsPub + ' <span class="cnm-adm-health-val-unit">/ ' + lessonsTotal + '</span>';

        var kpiLessonsSub = document.getElementById('cnm-kpi-lessons-sub');
        var withVideo = Math.max(0, lessonsTotal - vidPend);
        if (kpiLessonsSub) kpiLessonsSub.textContent = lessonsPub + ' live for students · ' + withVideo + ' with lecture media';

        function syncAttnChip(id, label, count, dangerWhenPositive) {
            var el = document.getElementById(id);
            if (!el) return;
            el.textContent = (count === 0 ? '✓ ' : '') + label + ': ' + count;
            el.classList.remove('is-danger', 'is-clear');
            if (count === 0) el.classList.add('is-clear');
            else if (dangerWhenPositive) el.classList.add('is-danger');
        }
        syncAttnChip('cnm-attn-chip-live-degraded', 'Live w/ Gaps', liveDegradedCourses, true);
        syncAttnChip('cnm-attn-chip-video', 'Video Pending', vidPend, true);
        syncAttnChip('cnm-attn-chip-mapping', 'Subtopic Pending', mapPend, false);
        syncAttnChip('cnm-attn-chip-unsectioned', 'Unsectioned', unsecPend, false);
    }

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
                    var row = btn.closest('.cnm-course-admin-row');
                    if (row) row.setAttribute('data-status', newStatus);
                    var cObj = findCourseById(courseId);
                    if (cObj) cObj.status = newStatus;
                    recalculateCurriculumKpis();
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
                    var lRow = btn.closest('.cnm-lesson-row');
                    if (lRow) lRow.setAttribute('data-lesson-status', newStatus);
                    var lObj = findLessonById(null, lessonId);
                    if (lObj) lObj.status = newStatus;
                    recalculateCurriculumKpis();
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

    function getNextSectionSortOrder(courseId) {
        var c = findCourseById(courseId);
        var secs = (c && Array.isArray(c.sections)) ? c.sections : [];
        var maxSort = 0;
        secs.forEach(function(s) {
            var sv = parseInt(s.sort_order || 0, 10);
            if (sv > maxSort) maxSort = sv;
        });
        return Math.max(1, maxSort + 1);
    }

    function getNextLessonSortOrder(courseId, sectionId) {
        var sec = findSectionById(courseId, sectionId);
        var lesArr = (sec && Array.isArray(sec.lessons)) ? sec.lessons : [];
        var maxSort = 0;
        lesArr.forEach(function(l) {
            var lv = parseInt(l.sort_order || 0, 10);
            if (lv > maxSort) maxSort = lv;
        });
        return Math.max(1, maxSort + 1);
    }

    document.querySelectorAll('.cnm-btn-add-section, .cnm-btn-empty-add-section').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var courseTitle = btn.getAttribute('data-course-title');
            document.getElementById('cnm-section-modal-title').textContent = 'Add Chapter (' + courseTitle + ')';
            document.getElementById('cnm-section-course-id').value = courseId;
            document.getElementById('cnm-section-id').value = '';
            sectionForm.reset();
            document.getElementById('cnm-section-sort').value = getNextSectionSortOrder(courseId);
            populateSectionTopics(null, null);
            sectionModal.style.display = 'flex';
        });
    });

    // 1-Click Chapter / Lesson Sibling Reorder (↑ / ↓)
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-adm-reorder-btn');
        if (!btn || btn.disabled) return;
        var rType = btn.getAttribute('data-reorder-type');
        var dir = btn.getAttribute('data-direction');
        var courseId = btn.getAttribute('data-course-id');
        var sectionId = btn.getAttribute('data-section-id');
        var lessonId = btn.getAttribute('data-lesson-id');
        var courseObj = findCourseById(courseId);
        if (!courseObj) return;

        var items = [];
        var endpointPrefix = '';
        var targetId = '';
        if (rType === 'section') {
            items = Array.isArray(courseObj.sections) ? courseObj.sections.slice() : [];
            endpointPrefix = '/wp-json/cnm-dashboard/v1/courses/sections/';
            targetId = sectionId;
        } else if (rType === 'lesson') {
            var secObj = findSectionById(courseId, sectionId);
            items = (secObj && Array.isArray(secObj.lessons)) ? secObj.lessons.slice() : [];
            endpointPrefix = '/wp-json/cnm-dashboard/v1/courses/lessons/';
            targetId = lessonId;
        }
        if (items.length < 2) return;

        var idx = items.findIndex(function(it) { return String(it.id) === String(targetId); });
        if (idx === -1) return;
        var swapIdx = dir === 'up' ? idx - 1 : idx + 1;
        if (swapIdx < 0 || swapIdx >= items.length) return;

        var tmp = items[idx];
        items[idx] = items[swapIdx];
        items[swapIdx] = tmp;

        var updates = [];
        items.forEach(function(it, orderIdx) {
            var nextSort = orderIdx + 1;
            if (parseInt(it.sort_order || 0, 10) !== nextSort) {
                updates.push(
                    fetch(endpointPrefix + it.id, {
                        method: 'POST',
                        headers: restHeaders,
                        body: JSON.stringify({ sort_order: nextSort })
                    }).then(function(r) { return r.json(); })
                );
            }
        });

        btn.disabled = true;
        Promise.all(updates)
            .then(function(results) {
                var failed = results.find(function(res) { return !res || !res.success; });
                if (failed) {
                    throw new Error(failed.message || failed.error || 'Reorder failed.');
                }
                rememberOpenCourse(courseId);
                window.location.reload();
            })
            .catch(function(err) {
                btn.disabled = false;
                showAdminToast('Reorder failed: ' + err.message, true);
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
        taxStatusBadge.classList.remove('cnm-badge-mapped', 'cnm-badge-pending');
        if (taxSubjectSelect.value && taxTopicSelect.value && taxSubTopicSelect.value) {
            taxStatusBadge.textContent = 'Taxonomy Mapped';
            taxStatusBadge.classList.add('cnm-badge-mapped');
        } else {
            taxStatusBadge.textContent = 'Mapping pending';
            taxStatusBadge.classList.add('cnm-badge-pending');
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
                opt.textContent = s.sub_topic_name + (s.weightage_label ? ' (~' + s.weightage_label + (s.yield_short ? ' · ' + s.yield_short : '') + ')' : '');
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
            emptyDiv.style.cssText = 'font-size: 11.5px; color: var(--cnm-cur-muted); font-style: italic;';
            emptyDiv.textContent = 'No concept visuals attached yet.';
            listEl.appendChild(emptyDiv);
            return;
        }
        visuals.forEach(function(v) {
            var row = document.createElement('div');
            row.className = 'cnm-cur-subpanel';
            row.style.cssText = 'display: flex; justify-content: space-between; align-items: center; padding: 6px 10px; margin-bottom: 0; font-size: 12px; gap: 8px; flex-wrap: wrap;';

            var left = document.createElement('div');
            var labelEl = document.createElement('strong');
            labelEl.style.color = 'var(--cnm-cur-accent)';
            labelEl.textContent = (v.label || 'Visual') + ': ';
            var titleEl = document.createElement('span');
            titleEl.style.color = 'var(--cnm-cur-text)';
            titleEl.textContent = v.title || v.filename || '';
            var altEl = document.createElement('span');
            altEl.style.color = 'var(--cnm-cur-muted)';
            altEl.textContent = ' (Alt: ' + (v.alt_text || '') + ')';
            left.appendChild(labelEl);
            left.appendChild(titleEl);
            left.appendChild(altEl);

            var right = document.createElement('div');
            right.style.cssText = 'display: flex; gap: 6px; align-items: center;';
            var viewLink = document.createElement('a');
            viewLink.href = '/dashboard/courses/lesson/' + encodeURIComponent(String(lessonId)) + '/visual/' + encodeURIComponent(String(v.id)) + '?preview=1';
            viewLink.target = '_blank';
            viewLink.className = 'cnm-adm-btn-ghost cnm-cur-link-btn';
            viewLink.textContent = 'View';
            var delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'cnm-btn-del-visual cnm-adm-btn-danger-quiet';
            delBtn.setAttribute('data-visual-id', String(v.id));
            delBtn.style.cssText = 'width: auto; padding: 0 10px;';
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
    var lessonSectionSelectEl = document.getElementById('cnm-lesson-section-id');
    if (lessonSectionSelectEl) {
        lessonSectionSelectEl.addEventListener('change', function() {
            var isNewLesson = !document.getElementById('cnm-lesson-id').value;
            if (isNewLesson) {
                var cId = document.getElementById('cnm-lesson-course-id').value;
                document.getElementById('cnm-lesson-sort').value = getNextLessonSortOrder(cId, this.value);
            }
        });
    }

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
            document.getElementById('cnm-lesson-sort').value = getNextLessonSortOrder(courseId, sectionId);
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
    var studentRemoteTimer = null;
    if (studentSearchInput && studentSelect) {
        function filterStudentOptionsLocal(qLower) {
            var visibleOpts = 0;
            Array.prototype.forEach.call(studentSelect.options, function(opt, idx) {
                if (idx === 0) return;
                var hidden = !!(qLower && opt.textContent.toLowerCase().indexOf(qLower) === -1);
                opt.hidden = hidden;
                if (!hidden) visibleOpts++;
            });
            return visibleOpts;
        }
        studentSearchInput.addEventListener('input', function() {
            var rawQ = studentSearchInput.value.trim();
            var qLower = rawQ.toLowerCase();
            filterStudentOptionsLocal(qLower);
            if (studentRemoteTimer) clearTimeout(studentRemoteTimer);
            if (rawQ.length >= 2) {
                studentRemoteTimer = setTimeout(function() {
                    fetch('/wp-json/cnm-dashboard/v1/admin/omnibar?q=' + encodeURIComponent(rawQ), { headers: restHeaders })
                        .then(function(r) { return r.ok ? r.json() : null; })
                        .then(function(d) {
                            if (!d || !Array.isArray(d.students)) return;
                            d.students.forEach(function(st) {
                                var sid = String(st.id || '');
                                if (!sid) return;
                                var exists = Array.prototype.some.call(studentSelect.options, function(o) { return String(o.value) === sid; });
                                if (!exists) {
                                    var opt = document.createElement('option');
                                    opt.value = sid;
                                    opt.textContent = '#' + sid + ' - ' + (st.name || st.login || 'Student') + (st.email ? ' (' + st.email + ')' : '');
                                    studentSelect.appendChild(opt);
                                }
                            });
                            filterStudentOptionsLocal(studentSearchInput.value.trim().toLowerCase());
                        })
                        .catch(function() {});
                }, 250);
            }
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
                    var html = '<div style="color: var(--cnm-cur-text); font-size: 14px; margin-bottom: 12px;"><strong>Student #' + escapeHtml(studentId) + ' Summary:</strong></div>';
                    html += '<div style="display: flex; gap: 12px; margin-bottom: 16px; flex-wrap: wrap;">';
                    html += '<div class="cnm-cur-subpanel" style="margin-bottom: 0; padding: 8px 14px;"><span style="color: var(--cnm-cur-muted); font-size: 11px;">Enrolled Courses:</span> <strong style="color: var(--cnm-cur-accent);">' + escapeHtml(sum.enrolled_courses_count || courses.length) + '</strong></div>';
                    html += '<div class="cnm-cur-subpanel" style="margin-bottom: 0; padding: 8px 14px;"><span style="color: var(--cnm-cur-muted); font-size: 11px;">Completed Lectures:</span> <strong style="color: var(--cnm-cur-emerald-fg);">' + escapeHtml(sum.completed_lectures_count || 0) + '</strong></div>';
                    html += '</div>';

                    if (courses.length === 0) {
                        html += '<p style="color: var(--cnm-cur-muted); font-size: 12.5px; margin: 0;">No active accessible courses for this student.</p>';
                    } else {
                        html += '<table style="width: 100%; border-collapse: collapse; font-size: 12.5px; color: var(--cnm-cur-text-2);">';
                        html += '<tr style="border-bottom: 1px solid var(--cnm-cur-border-strong); text-align: left;"><th style="padding: 8px 6px;">Course</th><th style="padding: 8px 6px;">Program</th><th style="padding: 8px 6px;">Lessons</th><th style="padding: 8px 6px;">Progress</th></tr>';
                        courses.forEach(function(c) {
                            html += '<tr style="border-bottom: 1px solid var(--cnm-cur-border-soft);">';
                            html += '<td style="padding: 8px 6px; color: var(--cnm-cur-text); font-weight: 600;">' + escapeHtml(c.title) + '</td>';
                            html += '<td style="padding: 8px 6px;">' + escapeHtml((c.product_code || '').toUpperCase()) + '</td>';
                            html += '<td style="padding: 8px 6px;">' + escapeHtml(c.completed_lessons) + ' / ' + escapeHtml(c.total_lessons) + '</td>';
                            html += '<td style="padding: 8px 6px; color: var(--cnm-cur-emerald-fg); font-weight: 700;">' + escapeHtml(c.progress_percent) + '%</td>';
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

    function setCheckpointBadgeStatus(isPublished) {
        if (!chkStatusBadge) return;
        chkStatusBadge.textContent = isPublished ? '● Published' : '○ Draft';
        chkStatusBadge.classList.remove('is-published', 'is-draft');
        chkStatusBadge.classList.add(isPublished ? 'is-published' : 'is-draft');
    }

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

        var html = '<div class="cnm-chk-q-card cnm-cur-chk-card" data-q-index="' + qIndex + '">';
        html += '<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">';
        html += '<strong style="color: var(--cnm-cur-accent); font-size: 13.5px;">Question #' + num + '</strong>';
        html += '<button type="button" class="cnm-btn-remove-q cnm-adm-btn-danger-quiet" style="width: auto; padding: 0 12px;">Remove</button>';
        html += '</div>';

        html += '<input type="hidden" class="cnm-q-id" value="' + escapeHtml(qId) + '">';

        html += '<div style="margin-bottom: 12px;">';
        html += '<label class="cnm-cur-label">Question Prompt Text *</label>';
        html += '<textarea class="cnm-q-prompt cnm-cur-textarea" required rows="2">' + escapeHtml(promptText) + '</textarea>';
        html += '</div>';

        html += '<div class="cnm-cur-grid-2" style="margin-bottom: 12px; gap: 10px;">';
        ['A', 'B', 'C', 'D'].forEach(function(letter, idx) {
            var chVal = (choices[idx] && choices[idx].text) ? choices[idx].text : '';
            var isChecked = correctChoice === letter ? 'checked' : '';
            html += '<div class="cnm-cur-chk-choice">';
            html += '<input type="radio" name="chk_correct_choice_' + qIndex + '" value="' + letter + '" ' + isChecked + ' class="cnm-q-correct-radio" title="Mark as correct answer">';
            html += '<strong style="color: var(--cnm-cur-accent); font-size: 12px; width: 14px;">' + letter + '</strong>';
            html += '<input type="text" class="cnm-q-choice-text" data-choice-id="' + letter + '" value="' + escapeHtml(chVal) + '" placeholder="Choice ' + letter + '" required style="flex: 1; background: transparent; color: var(--cnm-cur-text); border: none; font-size: 12.5px;">';
            html += '</div>';
        });
        html += '</div>';

        html += '<div>';
        html += '<label class="cnm-cur-label">Explanation (Shown to students after submission) *</label>';
        html += '<textarea class="cnm-q-explanation cnm-cur-textarea" required rows="2" placeholder="Step-by-step conceptual solution and explanation...">' + escapeHtml(explanation) + '</textarea>';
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
        chkQuestionsList.innerHTML = '<div style="color: var(--cnm-cur-muted); font-size: 13px;">Loading checkpoint...</div>';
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
                var isChkPub = chk.status === 'published';
                setCheckpointBadgeStatus(isChkPub);
                if (isChkPub) {
                    btnPublishCheckpoint.style.display = 'none';
                    btnUnpublishCheckpoint.style.display = 'inline-flex';
                } else {
                    btnPublishCheckpoint.style.display = 'inline-flex';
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
                setCheckpointBadgeStatus(false);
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
                btnPublishCheckpoint.style.display = 'inline-flex';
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
                setCheckpointBadgeStatus(true);
                btnPublishCheckpoint.style.display = 'none';
                btnUnpublishCheckpoint.style.display = 'inline-flex';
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
                setCheckpointBadgeStatus(false);
                btnPublishCheckpoint.style.display = 'inline-flex';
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

    // =========================================================================
    // 9. Udemy-Style 4-Tab Direct Chapter Content Uploader Modal / Drawer
    // =========================================================================
    var ucModal = document.getElementById('cnm-chapter-content-uploader-modal');
    var ucForm = document.getElementById('cnm-chapter-uploader-form');
    var ucCloseBtn = document.getElementById('cnm-btn-close-chapter-uploader');
    var ucCancelBtn = document.getElementById('cnm-btn-cancel-chapter-uploader');
    var ucAlertError = document.getElementById('cnm-uc-alert-error');
    var ucAlertSuccess = document.getElementById('cnm-uc-alert-success');
    var ucTabBtns = document.querySelectorAll('.cnm-uc-tab-btn');
    var ucTabPanes = document.querySelectorAll('.cnm-uc-tab-pane');

    function resolveJsChapterWeightage(sec, course) {
        if (!sec) return { display: '~4.00% · Core', yieldClass: 'is-core-yield' };
        var inv = sec.chapter_inventory || {};
        if (inv.weightage_display) {
            return { display: inv.weightage_display, yieldClass: inv.yield_class || 'is-core-yield' };
        }
        var meta = sec.section_meta || sec.meta || {};
        var wLbl = meta.weightage_label || sec.weightage_label || '';
        var yShort = meta.yield_short || sec.yield_short || '';
        var yTier = (meta.yield_tier || sec.yield_tier || '').toUpperCase();
        if (!wLbl && window.cnm_curriculum && window.cnm_curriculum.taxonomy && Array.isArray(window.cnm_curriculum.taxonomy.subtopics)) {
            var subId = parseInt(sec.sub_topic_id || meta.sub_topic_id || 0, 10);
            var topId = parseInt(sec.topic_id || meta.topic_id || 0, 10);
            var normTitle = String(sec.title || '').replace(/^\s*\d+[\s\.\-\:]*/, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
            var subs = window.cnm_curriculum.taxonomy.subtopics;
            var match = subs.find(function(st) {
                if (subId > 0 && parseInt(st.sub_topic_id, 10) === subId) return true;
                var stNorm = String(st.sub_topic_name || '').replace(/^\s*\d+[\s\.\-\:]*/, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
                return normTitle && stNorm === normTitle;
            }) || (topId > 0 ? subs.find(function(st) { return parseInt(st.topic_id, 10) === topId; }) : null);
            if (match && match.weightage_label) {
                wLbl = match.weightage_label;
                yShort = match.yield_short || yShort;
                yTier = (match.yield_tier || yTier).toUpperCase();
            }
        }
        var yClass = yTier === 'HIGH_YIELD' ? 'is-high-yield' : (yTier === 'FOUNDATIONAL_YIELD' ? 'is-foundational-yield' : 'is-core-yield');
        if (!wLbl || wLbl === 'Weightage unavailable') {
            return { display: '~4.00% · Core', yieldClass: 'is-core-yield' };
        }
        var pref = wLbl.indexOf('~') === 0 ? wLbl : ('~' + wLbl);
        return { display: yShort ? (pref + ' · ' + yShort) : pref, yieldClass: yClass };
    }

    function activateUcTab(tabKey) {
        ucTabBtns.forEach(function(btn) {
            var isAct = btn.getAttribute('data-uc-tab') === tabKey;
            btn.classList.toggle('is-active', isAct);
            btn.setAttribute('aria-selected', isAct ? 'true' : 'false');
        });
        ucTabPanes.forEach(function(pane) {
            pane.style.display = (pane.id === 'cnm-uc-pane-' + tabKey) ? 'block' : 'none';
        });
    }

    ucTabBtns.forEach(function(btn, idx) {
        btn.addEventListener('click', function() {
            activateUcTab(btn.getAttribute('data-uc-tab') || 'video');
        });
        btn.addEventListener('keydown', function(e) {
            if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                e.preventDefault();
                var nextIdx = e.key === 'ArrowRight' ? (idx + 1) % ucTabBtns.length : (idx - 1 + ucTabBtns.length) % ucTabBtns.length;
                ucTabBtns[nextIdx].focus();
                activateUcTab(ucTabBtns[nextIdx].getAttribute('data-uc-tab') || 'video');
            }
        });
    });

    function closeChapterUploaderModal() {
        if (ucModal) ucModal.style.display = 'none';
    }
    if (ucCloseBtn) ucCloseBtn.addEventListener('click', closeChapterUploaderModal);
    if (ucCancelBtn) ucCancelBtn.addEventListener('click', closeChapterUploaderModal);
    if (ucModal) {
        ucModal.addEventListener('click', function(e) {
            if (e.target === ucModal) closeChapterUploaderModal();
        });
    }
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && ucModal && ucModal.style.display === 'flex') {
            closeChapterUploaderModal();
        }
    });

    var ucDurInput = document.getElementById('cnm-uc-duration-seconds');
    var ucDurReadout = document.getElementById('cnm-uc-duration-readout');
    function updateUcDurationReadout() {
        if (!ucDurInput || !ucDurReadout) return;
        var secs = Math.max(0, parseInt(ucDurInput.value || '0', 10) || 0);
        if (secs >= 3600) {
            ucDurReadout.textContent = Math.floor(secs / 3600) + 'h ' + Math.floor((secs % 3600) / 60) + 'm';
        } else {
            ucDurReadout.textContent = String(Math.floor(secs / 60)).padStart(2, '0') + ':' + String(secs % 60).padStart(2, '0');
        }
    }
    if (ucDurInput) ucDurInput.addEventListener('input', updateUcDurationReadout);

    document.querySelectorAll('.cnm-uc-duration-preset').forEach(function(pBtn) {
        pBtn.addEventListener('click', function() {
            var s = parseInt(pBtn.getAttribute('data-seconds') || '900', 10);
            if (ucDurInput) {
                ucDurInput.value = s;
                updateUcDurationReadout();
            }
        });
    });

    var ucSampleVideoBtn = document.getElementById('cnm-uc-btn-sample-video');
    if (ucSampleVideoBtn) {
        ucSampleVideoBtn.addEventListener('click', function() {
            var vInput = document.getElementById('cnm-uc-video-ref');
            if (vInput) vInput.value = 'sample_lecture.mp4';
        });
    }

    var ucSampleCaptionsBtn = document.getElementById('cnm-uc-btn-sample-captions');
    if (ucSampleCaptionsBtn) {
        ucSampleCaptionsBtn.addEventListener('click', function() {
            var cInput = document.getElementById('cnm-uc-captions-url');
            if (cInput) cInput.value = 'sample_captions.vtt';
        });
    }

    var ucFillSampleMcqBtn = document.getElementById('cnm-uc-btn-fill-sample-mcq');
    if (ucFillSampleMcqBtn) {
        ucFillSampleMcqBtn.addEventListener('click', function() {
            var chTitle = document.getElementById('cnm-uc-modal-title').textContent.replace(/^Upload Content:\s*/i, '').trim() || 'this chapter';
            document.getElementById('cnm-uc-mcq-prompt').value = 'Which of the following statements represents the primary invariant condition and conservation principle in ' + chTitle + '?';
            document.getElementById('cnm-uc-mcq-choice-a').value = 'Net external generalized force/torque about the reference axis is zero during the interaction';
            document.getElementById('cnm-uc-mcq-choice-b').value = 'Internal dissipative forces always double the system energy independently of frame choice';
            document.getElementById('cnm-uc-mcq-choice-c').value = 'The conservation relation holds only when velocity is strictly zero at all instants';
            document.getElementById('cnm-uc-mcq-choice-d').value = 'Boundary conditions can be ignored in non-inertial frames without correction terms';
            document.getElementById('cnm-uc-mcq-correct').value = 'A';
            document.getElementById('cnm-uc-mcq-explanation').value = 'Choice A is correct because conservation laws require the net external driving impulse or torque along the chosen coordinate/axis to vanish.';
        });
    }

    // Open Chapter Content Uploader Modal on `+ Upload Content` click
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-cur-btn-upload-chapter');
        if (!btn) return;
        var sectionId = btn.getAttribute('data-upload-section-id') || btn.getAttribute('data-section-id');
        var courseId = btn.getAttribute('data-course-id');
        var primaryLessonId = btn.getAttribute('data-primary-lesson-id') || '';

        var course = findCourseById(courseId);
        var sec = findSectionById(courseId, sectionId);
        if (!sec && course && Array.isArray(course.sections)) {
            sec = course.sections[0] || null;
        }
        var secMeta = (sec && (sec.section_meta || sec.meta)) ? (sec.section_meta || sec.meta) : {};
        var lessons = (sec && Array.isArray(sec.lessons)) ? sec.lessons : [];
        var primaryLesson = null;
        if (primaryLessonId) {
            primaryLesson = lessons.find(function(l) { return String(l.id) === String(primaryLessonId); }) || findLessonById(courseId, primaryLessonId);
        }
        if (!primaryLesson && lessons.length > 0) {
            primaryLesson = lessons[0];
        }
        var lesMeta = (primaryLesson && primaryLesson.meta) ? primaryLesson.meta : {};
        var inv = (sec && sec.chapter_inventory) ? sec.chapter_inventory : {};

        if (ucAlertError) ucAlertError.style.display = 'none';
        if (ucAlertSuccess) ucAlertSuccess.style.display = 'none';
        if (ucForm) ucForm.reset();

        document.getElementById('cnm-uc-course-id').value = courseId || (sec && sec.course_id) || '';
        document.getElementById('cnm-uc-section-id').value = sectionId || '';
        document.getElementById('cnm-uc-lesson-id').value = primaryLesson ? primaryLesson.id : (primaryLessonId || '');

        var secTitle = sec ? (sec.title || ('Chapter #' + sectionId)) : ('Chapter #' + sectionId);
        var courseTitle = course ? (course.title || ('Course #' + courseId)) : ('Course #' + courseId);
        var seqNum = parseInt((sec && sec.sort_order) || inv.seq_num || 1, 10) || 1;
        var seqPrefix = 'Ch ' + String(seqNum).padStart(2, '0');

        document.getElementById('cnm-uc-modal-title').textContent = 'Upload Content: ' + seqPrefix + ' — ' + secTitle;
        document.getElementById('cnm-uc-chapter-context').textContent = courseTitle + ' › ' + seqPrefix + ': ' + secTitle + ' (Direct Chapter Upload Studio — no manual lesson creation needed)';

        var wInfo = resolveJsChapterWeightage(sec, course);
        var wPill = document.getElementById('cnm-uc-weightage-pill');
        if (wPill) {
            wPill.textContent = wInfo.display;
            wPill.className = 'cnm-chapter-weightage-badge ' + wInfo.yieldClass;
        }
        var slotBadge = document.getElementById('cnm-uc-lesson-slot-badge');
        if (slotBadge) {
            slotBadge.textContent = primaryLesson ? ('Primary Slot: Lesson #' + primaryLesson.id) : 'Auto-Provisioned Chapter Slot';
        }

        // Hydrate Tab 1: Video & Captions
        document.getElementById('cnm-uc-video-ref').value = (primaryLesson && primaryLesson.media_reference) || lesMeta.video_url || secMeta.video_reference || inv.video_reference || '';
        document.getElementById('cnm-uc-duration-seconds').value = (primaryLesson && parseInt(primaryLesson.duration_seconds, 10) > 0) ? primaryLesson.duration_seconds : 900;
        updateUcDurationReadout();
        document.getElementById('cnm-uc-captions-url').value = (primaryLesson && primaryLesson.captions_filename) || lesMeta.captions_url || lesMeta.captions_filename || secMeta.captions_url || '';
        document.getElementById('cnm-uc-video-progress-wrap').style.display = 'none';
        document.getElementById('cnm-uc-captions-status').style.display = 'none';

        // Hydrate Tab 2: PDF, Notes & Formula Card
        document.getElementById('cnm-uc-pdf-title').value = (primaryLesson && primaryLesson.resource_title) || lesMeta.resource_title || secMeta.pdf_title || (secTitle + ' Study Notes & Formula Sheet');
        document.getElementById('cnm-uc-pdf-url').value = (primaryLesson && primaryLesson.resource_filename) || lesMeta.pdf_url || lesMeta.resource_filename || secMeta.pdf_url || '';
        document.getElementById('cnm-uc-pdf-status').style.display = 'none';

        var hbSummary = '';
        if (primaryLesson && primaryLesson.handbook && primaryLesson.handbook.summary) {
            hbSummary = primaryLesson.handbook.summary;
        } else if (primaryLesson && primaryLesson.description) {
            hbSummary = primaryLesson.description;
        } else if (secMeta.handbook_summary) {
            hbSummary = secMeta.handbook_summary;
        }
        document.getElementById('cnm-uc-handbook-summary').value = hbSummary;

        var fExpr = secMeta.formula_expression || '';
        var fCond = secMeta.formula_conditions || '';
        if (!fExpr && primaryLesson && primaryLesson.formula_chart && Array.isArray(primaryLesson.formula_chart.entries) && primaryLesson.formula_chart.entries.length > 0) {
            fExpr = primaryLesson.formula_chart.entries[0].expression || '';
            fCond = primaryLesson.formula_chart.entries[0].conditions || '';
        } else if (!fExpr && Array.isArray(lesMeta.formula_cards) && lesMeta.formula_cards.length > 0) {
            fExpr = lesMeta.formula_cards[0].expression || lesMeta.formula_cards[0].formula || '';
            fCond = lesMeta.formula_cards[0].conditions || '';
        }
        document.getElementById('cnm-uc-formula-expression').value = fExpr;
        document.getElementById('cnm-uc-formula-conditions').value = fCond;

        // Hydrate Tab 3: MCQ & Practice Exercise
        document.getElementById('cnm-uc-mcq-prompt').value = '';
        document.getElementById('cnm-uc-mcq-choice-a').value = '';
        document.getElementById('cnm-uc-mcq-choice-b').value = '';
        document.getElementById('cnm-uc-mcq-choice-c').value = '';
        document.getElementById('cnm-uc-mcq-choice-d').value = '';
        document.getElementById('cnm-uc-mcq-correct').value = 'A';
        document.getElementById('cnm-uc-mcq-explanation').value = '';

        var exercises = Array.isArray(lesMeta.chapter_exercises) ? lesMeta.chapter_exercises : (Array.isArray(secMeta.chapter_exercises) ? secMeta.chapter_exercises : []);
        var firstEx = exercises.length > 0 ? exercises[0] : {};
        document.getElementById('cnm-uc-exercise-title').value = firstEx.title || '';
        document.getElementById('cnm-uc-exercise-prompt').value = firstEx.prompt || firstEx.problem_statement || '';
        document.getElementById('cnm-uc-exercise-solution').value = firstEx.solution || firstEx.hint || '';

        // Hydrate Tab 4: Sequencing, Bookmarks & Doubts
        document.getElementById('cnm-uc-sort-order').value = seqNum;
        var allowBm = (inv.allow_bookmarks !== undefined) ? !!inv.allow_bookmarks : (secMeta.allow_bookmarks !== undefined ? !!secMeta.allow_bookmarks : true);
        var allowDb = (inv.allow_doubts !== undefined) ? !!inv.allow_doubts : (secMeta.allow_doubts !== undefined ? !!secMeta.allow_doubts : true);
        document.getElementById('cnm-uc-allow-bookmarks').checked = allowBm;
        document.getElementById('cnm-uc-allow-doubts').checked = allowDb;
        document.getElementById('cnm-uc-publish-status').value = (primaryLesson && primaryLesson.status === 'draft') ? 'draft' : 'published';

        activateUcTab('video');
        ucModal.style.display = 'flex';
    });

    // Helper: Ensure chapter has a primary lesson ID before direct binary upload (.mp4 / .vtt / .pdf)
    function ensureChapterPrimaryLessonId(callback) {
        var existingLessonId = document.getElementById('cnm-uc-lesson-id').value;
        if (existingLessonId && parseInt(existingLessonId, 10) > 0) {
            callback(null, parseInt(existingLessonId, 10));
            return;
        }
        var sectionId = document.getElementById('cnm-uc-section-id').value;
        fetch('/wp-json/cnm-dashboard/v1/courses/admin/sections/' + encodeURIComponent(sectionId) + '/quick-content', {
            method: 'POST',
            headers: restHeaders,
            body: JSON.stringify({
                sort_order: parseInt(document.getElementById('cnm-uc-sort-order').value || '1', 10) || 1,
                allow_bookmarks: document.getElementById('cnm-uc-allow-bookmarks').checked,
                allow_doubts: document.getElementById('cnm-uc-allow-doubts').checked,
                status: document.getElementById('cnm-uc-publish-status').value || 'published'
            })
        })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            var newLid = (d && (d.lesson_id || (d.lesson && d.lesson.id) || (d.section && d.section.primary_lesson_id))) || 0;
            if (newLid > 0) {
                document.getElementById('cnm-uc-lesson-id').value = newLid;
                callback(null, parseInt(newLid, 10));
            } else {
                callback(new Error((d && (d.message || d.error)) || 'Could not resolve chapter primary lesson slot.'));
            }
        })
        .catch(function(err) { callback(err); });
    }

    // Direct .mp4 Upload in Tab 1
    var ucUploadVideoBtn = document.getElementById('cnm-uc-btn-upload-video');
    if (ucUploadVideoBtn) {
        ucUploadVideoBtn.addEventListener('click', function() {
            var fileInput = document.getElementById('cnm-uc-video-file');
            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                ucAlertError.textContent = 'Please choose an .mp4 video file first, or click "Use sample_lecture.mp4".';
                ucAlertError.style.display = 'block';
                return;
            }
            ucAlertError.style.display = 'none';
            ucUploadVideoBtn.disabled = true;
            var file = fileInput.files[0];

            ensureChapterPrimaryLessonId(function(err, lessonId) {
                if (err || !lessonId) {
                    ucUploadVideoBtn.disabled = false;
                    ucAlertError.textContent = err ? err.message : 'Unable to resolve chapter lesson slot.';
                    ucAlertError.style.display = 'block';
                    return;
                }
                var fd = new FormData();
                fd.append('video_file', file);
                fd.append('duration_seconds', document.getElementById('cnm-uc-duration-seconds').value || '900');

                var progWrap = document.getElementById('cnm-uc-video-progress-wrap');
                var progBar = document.getElementById('cnm-uc-video-progress-bar');
                var progText = document.getElementById('cnm-uc-video-progress-text');
                progWrap.style.display = 'block';
                progBar.style.width = '10%';
                progText.textContent = 'Uploading ' + file.name + '...';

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
                    ucUploadVideoBtn.disabled = false;
                    try {
                        var res = JSON.parse(xhr.responseText);
                        if (xhr.status >= 200 && xhr.status < 300 && res.success) {
                            var ref = (res.video && res.video.media_reference) || res.media_reference || file.name;
                            progBar.style.width = '100%';
                            progText.textContent = 'Uploaded: ' + ref;
                            document.getElementById('cnm-uc-video-ref').value = ref;
                            ucAlertSuccess.textContent = 'Lecture video uploaded to chapter slot.';
                            ucAlertSuccess.style.display = 'block';
                        } else {
                            ucAlertError.textContent = (res && (res.message || res.error)) || 'Video upload failed.';
                            ucAlertError.style.display = 'block';
                        }
                    } catch (e) {
                        ucAlertError.textContent = 'Video upload failed: invalid response.';
                        ucAlertError.style.display = 'block';
                    }
                };
                xhr.onerror = function() {
                    ucUploadVideoBtn.disabled = false;
                    ucAlertError.textContent = 'Network error uploading video.';
                    ucAlertError.style.display = 'block';
                };
                xhr.send(fd);
            });
        });
    }

    // Direct .vtt Upload in Tab 1
    var ucUploadCaptionsBtn = document.getElementById('cnm-uc-btn-upload-captions');
    if (ucUploadCaptionsBtn) {
        ucUploadCaptionsBtn.addEventListener('click', function() {
            var fileInput = document.getElementById('cnm-uc-captions-file');
            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                ucAlertError.textContent = 'Select a .vtt file to upload, or click "Use sample_captions.vtt".';
                ucAlertError.style.display = 'block';
                return;
            }
            ucAlertError.style.display = 'none';
            ucUploadCaptionsBtn.disabled = true;
            var file = fileInput.files[0];

            ensureChapterPrimaryLessonId(function(err, lessonId) {
                if (err || !lessonId) {
                    ucUploadCaptionsBtn.disabled = false;
                    ucAlertError.textContent = err ? err.message : 'Unable to resolve chapter lesson slot.';
                    ucAlertError.style.display = 'block';
                    return;
                }
                var fd = new FormData();
                fd.append('captions_file', file);
                fd.append('label', 'English');
                fd.append('srclang', 'en');

                fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/captions', {
                    method: 'POST',
                    headers: { 'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '') },
                    body: fd
                })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    ucUploadCaptionsBtn.disabled = false;
                    if (d && d.success) {
                        var capName = (d.captions && d.captions.filename) || file.name;
                        document.getElementById('cnm-uc-captions-url').value = capName;
                        var st = document.getElementById('cnm-uc-captions-status');
                        st.textContent = 'Captions attached: ' + capName;
                        st.style.display = 'block';
                    } else {
                        ucAlertError.textContent = (d && (d.message || d.error)) || 'Captions upload failed.';
                        ucAlertError.style.display = 'block';
                    }
                })
                .catch(function(e) {
                    ucUploadCaptionsBtn.disabled = false;
                    ucAlertError.textContent = 'Network error uploading captions: ' + e.message;
                    ucAlertError.style.display = 'block';
                });
            });
        });
    }

    // Direct .pdf Upload in Tab 2
    var ucUploadPdfBtn = document.getElementById('cnm-uc-btn-upload-pdf');
    if (ucUploadPdfBtn) {
        ucUploadPdfBtn.addEventListener('click', function() {
            var fileInput = document.getElementById('cnm-uc-pdf-file');
            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                ucAlertError.textContent = 'Please select a .pdf file to upload.';
                ucAlertError.style.display = 'block';
                return;
            }
            ucAlertError.style.display = 'none';
            ucUploadPdfBtn.disabled = true;
            var file = fileInput.files[0];

            ensureChapterPrimaryLessonId(function(err, lessonId) {
                if (err || !lessonId) {
                    ucUploadPdfBtn.disabled = false;
                    ucAlertError.textContent = err ? err.message : 'Unable to resolve chapter lesson slot.';
                    ucAlertError.style.display = 'block';
                    return;
                }
                var fd = new FormData();
                fd.append('resource_file', file);
                fd.append('resource_title', document.getElementById('cnm-uc-pdf-title').value || file.name);

                fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/resource', {
                    method: 'POST',
                    headers: { 'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '') },
                    body: fd
                })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    ucUploadPdfBtn.disabled = false;
                    if (d && d.success) {
                        var pdfFile = (d.resource && d.resource.filename) || file.name;
                        document.getElementById('cnm-uc-pdf-url').value = pdfFile;
                        if (!document.getElementById('cnm-uc-pdf-title').value && d.resource && d.resource.title) {
                            document.getElementById('cnm-uc-pdf-title').value = d.resource.title;
                        }
                        var st = document.getElementById('cnm-uc-pdf-status');
                        st.textContent = 'Protected PDF uploaded: ' + pdfFile;
                        st.style.display = 'block';
                    } else {
                        ucAlertError.textContent = (d && (d.message || d.error)) || 'PDF upload failed.';
                        ucAlertError.style.display = 'block';
                    }
                })
                .catch(function(e) {
                    ucUploadPdfBtn.disabled = false;
                    ucAlertError.textContent = 'Network error uploading PDF: ' + e.message;
                    ucAlertError.style.display = 'block';
                });
            });
        });
    }

    // Update Chapter Row Inventory Badges & In-Memory State In-Place
    function updateChapterRowInPlace(sectionId, courseId, responseData, submittedPayload) {
        var secBlock = document.querySelector('.cnm-cur-section-block[data-section-id="' + sectionId + '"]');
        var secObj = findSectionById(courseId, sectionId);
        var inv = (secObj && secObj.chapter_inventory) ? secObj.chapter_inventory : {};

        var respSec = (responseData && responseData.section) ? responseData.section : {};
        var respLes = (responseData && responseData.lesson) ? responseData.lesson : null;
        var respInv = (responseData && responseData.inventory) ? responseData.inventory : (respSec.chapter_inventory || {});

        var videoRef = respInv.video_reference !== undefined
            ? respInv.video_reference
            : ((respLes && respLes.media_reference) || submittedPayload.video_reference || inv.video_reference || '');
        var hasVideo = !!(respInv.has_video !== undefined ? respInv.has_video : videoRef);

        var pdfCount = respInv.pdf_notes_count !== undefined
            ? parseInt(respInv.pdf_notes_count, 10)
            : (parseInt(inv.pdf_notes_count || 0, 10)
                + ((submittedPayload.pdf_url || submittedPayload.handbook_summary || submittedPayload.formula_expression) ? 1 : 0));

        var mcqCount = respInv.mcq_count !== undefined
            ? parseInt(respInv.mcq_count, 10)
            : (parseInt(inv.mcq_count || 0, 10) + (submittedPayload.mcq_question ? 1 : 0));

        var exCount = respInv.exercise_count !== undefined
            ? parseInt(respInv.exercise_count, 10)
            : (parseInt(inv.exercise_count || 0, 10) + ((submittedPayload.exercise_title || submittedPayload.exercise_prompt) ? 1 : 0));

        var allowBm = submittedPayload.allow_bookmarks !== undefined ? !!submittedPayload.allow_bookmarks : true;
        var allowDb = submittedPayload.allow_doubts !== undefined ? !!submittedPayload.allow_doubts : true;
        var sortOrder = parseInt(submittedPayload.sort_order || (secObj && secObj.sort_order) || 1, 10) || 1;
        var seqLabel = 'Ch ' + String(sortOrder).padStart(2, '0');

        if (secObj) {
            secObj.sort_order = sortOrder;
            secObj.chapter_inventory = Object.assign({}, inv, {
                seq_num: sortOrder,
                seq_label: seqLabel,
                has_video: hasVideo,
                video_reference: videoRef,
                pdf_notes_count: pdfCount,
                mcq_count: mcqCount,
                exercise_count: exCount,
                allow_bookmarks: allowBm,
                allow_doubts: allowDb
            });
            if (respLes) {
                secObj.chapter_inventory.primary_lesson_id = respLes.id;
                if (!Array.isArray(secObj.lessons) || secObj.lessons.length === 0) {
                    secObj.lessons = [respLes];
                } else {
                    secObj.lessons[0] = Object.assign({}, secObj.lessons[0], respLes);
                }
            }
        }

        if (secBlock) {
            var seqPill = secBlock.querySelector('.cnm-chapter-seq-pill');
            if (seqPill) seqPill.textContent = seqLabel;
            var ordNum = secBlock.querySelector('.cnm-sec-order-num');
            if (ordNum) ordNum.textContent = String(sortOrder);

            var vBadge = secBlock.querySelector('[data-inv-badge="video"]');
            if (vBadge) {
                vBadge.className = 'cnm-inv-badge ' + (hasVideo ? 'is-emerald' : 'is-amber');
                vBadge.textContent = '🎬 ' + (hasVideo ? ('Video' + (videoRef ? ' · ' + videoRef : '')) : 'Video pending');
            }
            var pBadge = secBlock.querySelector('[data-inv-badge="pdf"]');
            if (pBadge) {
                pBadge.className = 'cnm-inv-badge ' + (pdfCount > 0 ? 'is-emerald' : 'is-neutral');
                pBadge.textContent = '📄 PDF / Notes (' + pdfCount + ')';
            }
            var mBadge = secBlock.querySelector('[data-inv-badge="mcq"]');
            if (mBadge) {
                mBadge.className = 'cnm-inv-badge ' + (mcqCount > 0 ? 'is-emerald' : 'is-neutral');
                mBadge.textContent = '🧪 Test / MCQ (' + mcqCount + ')';
            }
            var eBadge = secBlock.querySelector('[data-inv-badge="exercise"]');
            if (eBadge) {
                eBadge.className = 'cnm-inv-badge ' + (exCount > 0 ? 'is-emerald' : 'is-neutral');
                eBadge.textContent = '🏋️ Exercise (' + exCount + ')';
            }
            var bBadge = secBlock.querySelector('[data-inv-badge="bookmarks"]');
            if (bBadge) {
                bBadge.className = 'cnm-inv-badge ' + (allowBm ? 'is-sky' : 'is-neutral');
                bBadge.textContent = '🔖 ' + (allowBm ? 'Bookmarks On' : 'Bookmarks Off');
            }
            var dBadge = secBlock.querySelector('[data-inv-badge="doubts"]');
            if (dBadge) {
                dBadge.className = 'cnm-inv-badge ' + (allowDb ? 'is-purple' : 'is-neutral');
                dBadge.textContent = '💬 ' + (allowDb ? 'Doubts Q&A On' : 'Doubts Q&A Off');
            }
        }
        recalculateCurriculumKpis();
    }

    // Submit 4-Tab Chapter Content Uploader Form -> POST /wp-json/cnm-dashboard/v1/courses/admin/sections/{sectionId}/quick-content
    if (ucForm) {
        ucForm.addEventListener('submit', function(e) {
            e.preventDefault();
            if (ucAlertError) ucAlertError.style.display = 'none';
            if (ucAlertSuccess) ucAlertSuccess.style.display = 'none';

            var sectionId = document.getElementById('cnm-uc-section-id').value;
            var courseId = document.getElementById('cnm-uc-course-id').value;
            var lessonId = document.getElementById('cnm-uc-lesson-id').value;
            var saveBtn = document.getElementById('cnm-btn-save-chapter-uploader');

            var mcqPrompt = (document.getElementById('cnm-uc-mcq-prompt').value || '').trim();
            var mcqQuestion = null;
            if (mcqPrompt !== '') {
                var cA = (document.getElementById('cnm-uc-mcq-choice-a').value || '').trim() || 'Choice A';
                var cB = (document.getElementById('cnm-uc-mcq-choice-b').value || '').trim() || 'Choice B';
                var cC = (document.getElementById('cnm-uc-mcq-choice-c').value || '').trim() || 'Choice C';
                var cD = (document.getElementById('cnm-uc-mcq-choice-d').value || '').trim() || 'Choice D';
                var corr = document.getElementById('cnm-uc-mcq-correct').value || 'A';
                var expl = (document.getElementById('cnm-uc-mcq-explanation').value || '').trim() || 'Verified conceptual solution.';
                mcqQuestion = {
                    question_text: mcqPrompt,
                    choices: [
                        { id: 'A', text: cA },
                        { id: 'B', text: cB },
                        { id: 'C', text: cC },
                        { id: 'D', text: cD }
                    ],
                    correct_choice: corr,
                    correct_choice_id: corr,
                    explanation: expl
                };
            }

            var payload = {
                section_id: parseInt(sectionId, 10),
                course_id: parseInt(courseId, 10) || null,
                lesson_id: lessonId ? parseInt(lessonId, 10) : null,
                video_reference: (document.getElementById('cnm-uc-video-ref').value || '').trim(),
                duration_seconds: parseInt(document.getElementById('cnm-uc-duration-seconds').value || '900', 10) || 900,
                captions_url: (document.getElementById('cnm-uc-captions-url').value || '').trim(),
                pdf_url: (document.getElementById('cnm-uc-pdf-url').value || '').trim(),
                pdf_title: (document.getElementById('cnm-uc-pdf-title').value || '').trim(),
                handbook_summary: (document.getElementById('cnm-uc-handbook-summary').value || '').trim(),
                formula_expression: (document.getElementById('cnm-uc-formula-expression').value || '').trim(),
                formula_conditions: (document.getElementById('cnm-uc-formula-conditions').value || '').trim(),
                mcq_question: mcqQuestion,
                exercise_title: (document.getElementById('cnm-uc-exercise-title').value || '').trim(),
                exercise_prompt: (document.getElementById('cnm-uc-exercise-prompt').value || '').trim(),
                exercise_solution: (document.getElementById('cnm-uc-exercise-solution').value || '').trim(),
                allow_bookmarks: document.getElementById('cnm-uc-allow-bookmarks').checked,
                allow_doubts: document.getElementById('cnm-uc-allow-doubts').checked,
                sort_order: parseInt(document.getElementById('cnm-uc-sort-order').value || '1', 10) || 1,
                status: document.getElementById('cnm-uc-publish-status').value || 'published'
            };

            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.textContent = 'Saving to Chapter...';
            }

            fetch('/wp-json/cnm-dashboard/v1/courses/admin/sections/' + encodeURIComponent(sectionId) + '/quick-content', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify(payload)
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save & Upload to Chapter';
                }
                if (d && (d.success || d.status === 'ok')) {
                    updateChapterRowInPlace(sectionId, courseId, d, payload);
                    ucAlertSuccess.textContent = d.message || 'Chapter content saved and updated in-place!';
                    ucAlertSuccess.style.display = 'block';
                    showAdminToast(d.message || 'Chapter content saved and published in-place.', false);
                    setTimeout(function() {
                        closeChapterUploaderModal();
                    }, 450);
                } else {
                    ucAlertError.textContent = (d && (d.message || d.error)) || 'Failed to save chapter content.';
                    ucAlertError.style.display = 'block';
                }
            })
            .catch(function(err) {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save & Upload to Chapter';
                }
                if (ucAlertError) {
                    ucAlertError.textContent = 'Network error: ' + err.message;
                    ucAlertError.style.display = 'block';
                }
            });
        });
    }

    // ------------------------------------------------------------------
    // Bulk CSV/JSON MCQ & Multi-Lecture Importer Modal
    // ------------------------------------------------------------------
    var bulkModal       = document.getElementById('cnm-bulk-import-modal');
    var bulkOpenBtn     = document.getElementById('cnm-btn-open-bulk-import');
    var bulkCloseBtn    = document.getElementById('cnm-btn-close-bulk-import');
    var bulkForm        = document.getElementById('cnm-bulk-import-form');
    var bulkTypeEl      = document.getElementById('cnm-bulk-import-type');
    var bulkFormatEl    = document.getElementById('cnm-bulk-import-format');
    var bulkCourseEl    = document.getElementById('cnm-bulk-import-course-id');
    var bulkLessonEl    = document.getElementById('cnm-bulk-import-lesson-id');
    var bulkFileEl      = document.getElementById('cnm-bulk-import-file');
    var bulkPayloadEl   = document.getElementById('cnm-bulk-import-payload');
    var bulkSkipEl      = document.getElementById('cnm-bulk-import-skip-invalid');
    var bulkPreviewBtn  = document.getElementById('cnm-btn-bulk-preview');
    var bulkCommitBtn   = document.getElementById('cnm-btn-bulk-commit');
    var bulkAlertEl     = document.getElementById('cnm-bulk-import-alert');
    var bulkPanelEl     = document.getElementById('cnm-bulk-preview-panel');
    var bulkSummaryEl   = document.getElementById('cnm-bulk-preview-summary');
    var bulkTbodyEl     = document.getElementById('cnm-bulk-preview-tbody');
    var bulkDlCsvBtn    = document.getElementById('cnm-btn-dl-template-csv');
    var bulkDlJsonBtn   = document.getElementById('cnm-btn-dl-template-json');
    var seedStarterBtn  = document.getElementById('cnm-btn-seed-starter-pyq-pack');
    var bulkReleaseTrap = null;

    function notifyBulk(msg, type) {
        if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
            window.CNMUI.toast(msg, type === 'error' ? 'error' : 'success');
        } else {
            showAdminToast(msg, type === 'error');
        }
    }

    function openBulkModal() {
        if (!bulkModal) return;
        bulkModal.style.display = 'flex';
        if (window.CNMUI && typeof window.CNMUI.trapFocus === 'function') {
            bulkReleaseTrap = window.CNMUI.trapFocus(bulkModal);
        } else if (bulkCloseBtn) {
            bulkCloseBtn.focus();
        }
    }

    function closeBulkModal() {
        if (!bulkModal) return;
        bulkModal.style.display = 'none';
        if (typeof bulkReleaseTrap === 'function') {
            bulkReleaseTrap();
            bulkReleaseTrap = null;
        }
        if (bulkOpenBtn) bulkOpenBtn.focus();
    }

    if (bulkOpenBtn) bulkOpenBtn.addEventListener('click', openBulkModal);
    if (bulkCloseBtn) bulkCloseBtn.addEventListener('click', closeBulkModal);
    if (bulkModal) {
        bulkModal.addEventListener('click', function(e) {
            if (e.target === bulkModal) closeBulkModal();
        });
    }

    if (bulkFileEl) {
        bulkFileEl.addEventListener('change', function() {
            var file = bulkFileEl.files && bulkFileEl.files[0];
            if (!file) return;
            var reader = new FileReader();
            reader.onload = function(ev) {
                if (bulkPayloadEl) bulkPayloadEl.value = String(ev.target.result || '');
                if (bulkFormatEl) {
                    if (/\.json$/i.test(file.name)) bulkFormatEl.value = 'json';
                    else if (/\.csv$/i.test(file.name)) bulkFormatEl.value = 'csv';
                }
                if (bulkCommitBtn) bulkCommitBtn.disabled = true;
            };
            reader.readAsText(file);
        });
    }

    function fetchSampleTemplate(fmt) {
        var importType = bulkTypeEl ? bulkTypeEl.value : 'mcq';
        fetch('/wp-json/cnm-dashboard/v1/courses/admin/bulk-import/template?import_type=' + encodeURIComponent(importType) + '&format=' + encodeURIComponent(fmt), {
            method: 'GET',
            headers: restHeaders
        })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (!d || !d.success || !d.content) {
                notifyBulk((d && d.message) || 'Failed to fetch sample template.', 'error');
                return;
            }
            if (bulkPayloadEl) bulkPayloadEl.value = d.content;
            if (bulkFormatEl) bulkFormatEl.value = fmt;
            var blob = new Blob([d.content], { type: d.mime_type || 'text/plain' });
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = d.filename || ('cnm-bulk-' + importType + '.' + fmt);
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
            notifyBulk('Sample ' + fmt.toUpperCase() + ' template loaded & downloaded.', 'success');
        })
        .catch(function(err) {
            notifyBulk('Template error: ' + err.message, 'error');
        });
    }

    if (bulkDlCsvBtn) bulkDlCsvBtn.addEventListener('click', function() { fetchSampleTemplate('csv'); });
    if (bulkDlJsonBtn) bulkDlJsonBtn.addEventListener('click', function() { fetchSampleTemplate('json'); });

    if (seedStarterBtn) {
        seedStarterBtn.addEventListener('click', function() {
            var confirmPrompt = 'Load the vetted 64-Question High-Yield PYQ Starter Pack into the CBT question bank, JEE/NEET mock blueprints, and canonical RECONNECT chapter checkpoints? This action is idempotent and will not create duplicates.';
            var runSeed = function() {
                if (bulkAlertEl) bulkAlertEl.style.display = 'none';
                seedStarterBtn.disabled = true;
                seedStarterBtn.textContent = 'Seeding 64 PYQs...';
                fetch('/wp-json/cnm-dashboard/v1/courses/admin/bulk-import/seed-starter-pyq-pack', {
                    method: 'POST',
                    headers: restHeaders,
                    body: JSON.stringify({})
                })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    seedStarterBtn.disabled = false;
                    seedStarterBtn.textContent = 'Load 64-Question High-Yield PYQ Starter Pack';
                    if (d && d.success) {
                        var okMsg = d.message || '64-Question High-Yield PYQ Starter Pack loaded.';
                        notifyBulk(okMsg, 'success');
                        if (bulkAlertEl) {
                            bulkAlertEl.className = 'cnm-cur-alert is-success';
                            bulkAlertEl.textContent = okMsg;
                            bulkAlertEl.style.display = 'block';
                        }
                    } else {
                        var errMsg = (d && (d.message || d.error)) || 'Failed to seed starter PYQ pack.';
                        notifyBulk(errMsg, 'error');
                        if (bulkAlertEl) {
                            bulkAlertEl.className = 'cnm-cur-alert is-error';
                            bulkAlertEl.textContent = errMsg;
                            bulkAlertEl.style.display = 'block';
                        }
                    }
                })
                .catch(function(err) {
                    seedStarterBtn.disabled = false;
                    seedStarterBtn.textContent = 'Load 64-Question High-Yield PYQ Starter Pack';
                    notifyBulk('Starter pack seed error: ' + err.message, 'error');
                });
            };

            if (window.CNMUI && typeof window.CNMUI.confirm === 'function') {
                window.CNMUI.confirm(confirmPrompt, {
                    title: 'Load 64-Question High-Yield PYQ Starter Pack',
                    confirmText: 'Load Starter Pack',
                    cancelText: 'Cancel'
                }).then(function(confirmed) {
                    if (confirmed) runSeed();
                });
            } else {
                runSeed();
            }
        });
    }

    function buildBulkRequestBody() {
        return {
            import_type: bulkTypeEl ? bulkTypeEl.value : 'mcq',
            format: bulkFormatEl ? bulkFormatEl.value : 'auto',
            course_id: bulkCourseEl && bulkCourseEl.value ? parseInt(bulkCourseEl.value, 10) : 0,
            lesson_id: bulkLessonEl && bulkLessonEl.value ? parseInt(bulkLessonEl.value, 10) : 0,
            skip_invalid: !!(bulkSkipEl && bulkSkipEl.checked),
            payload: bulkPayloadEl ? bulkPayloadEl.value : ''
        };
    }

    function renderBulkPreviewRows(report) {
        if (!bulkPanelEl || !bulkTbodyEl || !bulkSummaryEl) return;
        bulkPanelEl.style.display = 'block';
        bulkSummaryEl.textContent = (report.valid_rows || 0) + ' valid · ' + (report.invalid_rows || 0) + ' invalid · ' + (report.total_rows || 0) + ' total';
        bulkSummaryEl.style.color = (report.invalid_rows || 0) > 0 ? '#F2B84B' : '#34D399';
        while (bulkTbodyEl.firstChild) bulkTbodyEl.removeChild(bulkTbodyEl.firstChild);

        var rows = Array.isArray(report.rows) ? report.rows : [];
        rows.forEach(function(item) {
            var tr = document.createElement('tr');
            tr.style.borderBottom = '1px solid rgba(255,255,255,0.08)';

            var tdRow = document.createElement('td');
            tdRow.style.padding = '8px 10px';
            tdRow.textContent = '#' + String(item.row || '');

            var tdStatus = document.createElement('td');
            tdStatus.style.padding = '8px 10px';
            tdStatus.style.fontWeight = '700';
            tdStatus.style.color = item.valid ? '#34D399' : '#F87171';
            tdStatus.textContent = item.valid ? 'VALID' : 'ERROR';

            var tdSummary = document.createElement('td');
            tdSummary.style.padding = '8px 10px';
            var norm = item.normalized || {};
            var summaryTxt = norm.stem_en || norm.title || '(empty)';
            if (summaryTxt.length > 72) summaryTxt = summaryTxt.slice(0, 72) + '...';
            tdSummary.textContent = summaryTxt;

            var tdNotes = document.createElement('td');
            tdNotes.style.padding = '8px 10px';
            tdNotes.style.color = item.valid ? '#9FB0C7' : '#FCA5A5';
            tdNotes.textContent = (Array.isArray(item.errors) && item.errors.length > 0)
                ? item.errors.join(' | ')
                : 'Balanced LaTeX & schema OK';

            tr.appendChild(tdRow);
            tr.appendChild(tdStatus);
            tr.appendChild(tdSummary);
            tr.appendChild(tdNotes);
            bulkTbodyEl.appendChild(tr);
        });
    }

    if (bulkPreviewBtn) {
        bulkPreviewBtn.addEventListener('click', function() {
            if (bulkAlertEl) bulkAlertEl.style.display = 'none';
            bulkPreviewBtn.disabled = true;
            bulkPreviewBtn.textContent = 'Validating...';
            fetch('/wp-json/cnm-dashboard/v1/courses/admin/bulk-import/preview', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify(buildBulkRequestBody())
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                bulkPreviewBtn.disabled = false;
                bulkPreviewBtn.textContent = 'Run Dry-Run Preview';
                renderBulkPreviewRows(d || {});
                var canCommit = !!(d && d.valid_rows > 0 && (d.invalid_rows === 0 || (bulkSkipEl && bulkSkipEl.checked)));
                if (bulkCommitBtn) bulkCommitBtn.disabled = !canCommit;
                if (bulkAlertEl && d && d.errors && d.errors.length > 0 && d.total_rows === 0) {
                    bulkAlertEl.className = 'cnm-cur-alert is-error';
                    bulkAlertEl.textContent = d.errors[0].message || 'Unable to parse payload.';
                    bulkAlertEl.style.display = 'block';
                }
            })
            .catch(function(err) {
                bulkPreviewBtn.disabled = false;
                bulkPreviewBtn.textContent = 'Run Dry-Run Preview';
                notifyBulk('Preview failed: ' + err.message, 'error');
            });
        });
    }

    if (bulkSkipEl) {
        bulkSkipEl.addEventListener('change', function() {
            if (bulkPanelEl && bulkPanelEl.style.display === 'block' && bulkCommitBtn) {
                if (bulkSkipEl.checked) bulkCommitBtn.disabled = false;
            }
        });
    }

    if (bulkForm) {
        bulkForm.addEventListener('submit', function(e) {
            e.preventDefault();
            if (bulkAlertEl) bulkAlertEl.style.display = 'none';
            if (bulkCommitBtn) {
                bulkCommitBtn.disabled = true;
                bulkCommitBtn.textContent = 'Committing...';
            }
            fetch('/wp-json/cnm-dashboard/v1/courses/admin/bulk-import/commit', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify(buildBulkRequestBody())
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (bulkCommitBtn) {
                    bulkCommitBtn.disabled = false;
                    bulkCommitBtn.textContent = 'Commit Validated Import';
                }
                if (d && d.committed) {
                    notifyBulk(d.message || 'Bulk curriculum import committed.', 'success');
                    if (bulkAlertEl) {
                        bulkAlertEl.className = 'cnm-cur-alert is-success';
                        bulkAlertEl.textContent = d.message || 'Import committed successfully.';
                        bulkAlertEl.style.display = 'block';
                    }
                } else {
                    var errMsg = (d && (d.message || d.error)) || 'Import blocked by validation errors.';
                    notifyBulk(errMsg, 'error');
                    if (bulkAlertEl) {
                        bulkAlertEl.className = 'cnm-cur-alert is-error';
                        bulkAlertEl.textContent = errMsg;
                        bulkAlertEl.style.display = 'block';
                    }
                }
            })
            .catch(function(err) {
                if (bulkCommitBtn) {
                    bulkCommitBtn.disabled = false;
                    bulkCommitBtn.textContent = 'Commit Validated Import';
                }
                notifyBulk('Commit error: ' + err.message, 'error');
            });
        });
    }

    // =========================================================================
    // Honest Pilot 35-Chapter Readiness Card & Direct Cloud HLS Trigger
    // =========================================================================
    var prProvisionBtn = document.getElementById('cnm-btn-provision-pilot-packs');
    var prRefreshBtn   = document.getElementById('cnm-btn-refresh-pilot-readiness');
    var prHlsBtn       = document.getElementById('cnm-btn-pilot-cloud-hls-upload');
    var prHlsSelect    = document.getElementById('cnm-pilot-hls-lesson-select');
    var prHlsStatusBox = document.getElementById('cnm-pilot-hls-status-box');

    function updatePilotReadinessUi(rep) {
        if (!rep || !rep.success) return;
        var total = rep.pilot_chapters || 35;
        var pcts  = rep.percentages || {};

        var setBar = function(valId, barId, noteId, num, pctVal, noteText) {
            var vEl = document.getElementById(valId);
            var bEl = document.getElementById(barId);
            var nEl = document.getElementById(noteId);
            if (vEl) vEl.textContent = num + ' / ' + total;
            if (bEl) {
                bEl.style.width = (pctVal || 0) + '%';
                if (bEl.parentElement) bEl.parentElement.setAttribute('aria-valuenow', String(pctVal || 0));
            }
            if (nEl && noteText) nEl.textContent = noteText;
        };

        var videos = rep.real_hd_videos || 0;
        var pdfs   = rep.study_pdfs_on_disk || 0;
        var forms  = rep.formula_sheets_ready || 0;
        var hbs    = rep.handbook_notes_ready || 0;
        var fhb    = Math.min(forms, hbs);
        var chks   = rep.checkpoint_mcqs_ready || 0;

        setBar(
            'cnm-pr-val-videos', 'cnm-pr-bar-videos', 'cnm-pr-note-videos',
            videos, pcts.real_hd_videos || 0,
            videos === 0
                ? 'Honest status: 0 real HD videos uploaded yet (sample_lecture.mp4 fixture excluded).'
                : videos + ' real non-fixture HD videos verified.'
        );
        setBar(
            'cnm-pr-val-pdfs', 'cnm-pr-bar-pdfs', 'cnm-pr-note-pdfs',
            pdfs, pcts.study_pdfs_on_disk || 0,
            'Verified %PDF-1.4 on disk (>1 KB) · ' + Number(rep.total_pdf_kb_on_disk || 0).toFixed(1) + ' KB total across pilot chapters.'
        );
        setBar(
            'cnm-pr-val-formulas', 'cnm-pr-bar-formulas', 'cnm-pr-note-formulas',
            fhb, pcts.formula_and_handbook || 0,
            forms + ' formula sheets · ' + hbs + ' structured handbooks ready for students.'
        );
        setBar(
            'cnm-pr-val-checkpoints', 'cnm-pr-bar-checkpoints', 'cnm-pr-note-checkpoints',
            chks, pcts.checkpoint_mcqs || 0,
            (rep.checkpoint_mcqs_total || 0) + ' published chapter checkpoint MCQs · ' + (rep.cbt_questions_ready || 0) + ' CBT bank questions live.'
        );

        var subEl = document.getElementById('cnm-pr-subtitle');
        if (subEl) {
            var cs = rep.cloud_hls_provider_status || {};
            subEl.textContent = total + ' High-Yield pilot chapters audited out of ' + (rep.total_canonical_chapters || 116)
                + ' canonical chapters · Cloud HLS Driver: ' + (cs.label || 'Local Fixture Fallback')
                + (cs.cloud_ready ? ' (Live)' : ' (Awaiting Cloud Keys)');
        }

        var stripEl = document.getElementById('cnm-pr-subject-strip');
        if (stripEl && Array.isArray(rep.by_subject)) {
            while (stripEl.firstChild) stripEl.removeChild(stripEl.firstChild);
            rep.by_subject.forEach(function(row) {
                var pill = document.createElement('span');
                pill.className = 'cnm-pr-subj-pill';
                pill.textContent = (row.subject || '') + ': PDF ' + (row.study_pdfs_on_disk || 0) + '/' + (row.pilot_chapters || 0)
                    + ' · HD ' + (row.real_hd_videos || 0) + '/' + (row.pilot_chapters || 0);
                stripEl.appendChild(pill);
            });
        }
    }

    function fetchPilotReadinessAudit(silent) {
        if (prRefreshBtn) {
            prRefreshBtn.disabled = true;
            prRefreshBtn.textContent = 'Auditing...';
        }
        fetch('/wp-json/cnm-dashboard/v1/courses/admin/pilot-readiness', {
            method: 'GET',
            headers: restHeaders
        })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (prRefreshBtn) {
                prRefreshBtn.disabled = false;
                prRefreshBtn.textContent = 'Refresh Audit';
            }
            if (d && d.success) {
                updatePilotReadinessUi(d);
                if (!silent) notifyBulk('Pilot 35-chapter readiness audit refreshed.', 'success');
            } else if (!silent) {
                notifyBulk((d && d.message) || 'Failed to refresh pilot readiness.', 'error');
            }
        })
        .catch(function(err) {
            if (prRefreshBtn) {
                prRefreshBtn.disabled = false;
                prRefreshBtn.textContent = 'Refresh Audit';
            }
            if (!silent) notifyBulk('Readiness audit error: ' + err.message, 'error');
        });
    }

    if (prRefreshBtn) {
        prRefreshBtn.addEventListener('click', function() { fetchPilotReadinessAudit(false); });
    }

    if (prProvisionBtn) {
        prProvisionBtn.addEventListener('click', function() {
            var promptMsg = 'Generate and sync real downloadable Theory & Formula PDFs, structured Formula Cards, and Concept Handbook Sections across all 35 High-Yield pilot chapters? This is idempotent and will never overwrite or fabricate HD video lectures.';
            var runProvision = function() {
                prProvisionBtn.disabled = true;
                prProvisionBtn.textContent = 'Provisioning 35 Study Packs...';
                fetch('/wp-json/cnm-dashboard/v1/courses/admin/provision-pilot-study-packs', {
                    method: 'POST',
                    headers: restHeaders,
                    body: JSON.stringify({})
                })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    prProvisionBtn.disabled = false;
                    prProvisionBtn.textContent = 'Provision 35 Pilot Study PDFs & Formulas';
                    if (d && d.success) {
                        if (d.readiness) updatePilotReadinessUi(d.readiness);
                        notifyBulk(d.message || 'Provisioned 35 Pilot Study PDFs & Formulas.', 'success');
                    } else {
                        notifyBulk((d && (d.message || d.error)) || 'Failed to provision pilot study packs.', 'error');
                    }
                })
                .catch(function(err) {
                    prProvisionBtn.disabled = false;
                    prProvisionBtn.textContent = 'Provision 35 Pilot Study PDFs & Formulas';
                    notifyBulk('Provisioning error: ' + err.message, 'error');
                });
            };

            if (window.CNMUI && typeof window.CNMUI.confirm === 'function') {
                window.CNMUI.confirm(promptMsg, {
                    title: 'Provision 35 Pilot Study PDFs & Formulas',
                    confirmText: 'Provision Study Packs',
                    cancelText: 'Cancel'
                }).then(function(ok) { if (ok) runProvision(); });
            } else {
                runProvision();
            }
        });
    }

    if (prHlsBtn) {
        prHlsBtn.addEventListener('click', function() {
            var lessonId = prHlsSelect ? parseInt(prHlsSelect.value, 10) : 0;
            if (!lessonId || lessonId <= 0) {
                notifyBulk('Please select a pilot chapter first.', 'error');
                return;
            }
            prHlsBtn.disabled = true;
            prHlsBtn.textContent = 'Requesting Upload URL...';
            fetch('/wp-json/cnm-dashboard/v1/courses/admin/media/presigned-upload', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify({
                    lesson_id: lessonId,
                    filename: 'pilot-lesson-' + lessonId + '.mp4',
                    content_type: 'video/mp4'
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                prHlsBtn.disabled = false;
                prHlsBtn.textContent = 'Direct Cloud HLS Upload';
                if (d && d.success && d.target) {
                    var target = d.target;
                    var driverLabel = (d.status && d.status.label) || target.provider || 'Cloud HLS';
                    var summary = 'Lesson #' + lessonId + ' · Driver: ' + driverLabel
                        + ' · Mode: ' + (target.mode || (target.direct_upload_url ? 'direct_upload' : 'fallback'))
                        + (target.upload_url ? (' · Endpoint: ' + target.upload_url) : '')
                        + (target.note ? (' — ' + target.note) : '');
                    if (prHlsStatusBox) {
                        prHlsStatusBox.textContent = summary;
                        prHlsStatusBox.style.display = 'block';
                    }
                    notifyBulk('Cloud HLS upload target prepared for Lesson #' + lessonId + '.', 'success');
                } else {
                    var errText = (d && (d.message || d.error)) || 'Could not create Cloud HLS upload target.';
                    if (prHlsStatusBox) {
                        prHlsStatusBox.textContent = errText;
                        prHlsStatusBox.style.display = 'block';
                    }
                    notifyBulk(errText, 'error');
                }
            })
            .catch(function(err) {
                prHlsBtn.disabled = false;
                prHlsBtn.textContent = 'Direct Cloud HLS Upload';
                notifyBulk('Cloud HLS request error: ' + err.message, 'error');
            });
        });
    }
});
</script>
