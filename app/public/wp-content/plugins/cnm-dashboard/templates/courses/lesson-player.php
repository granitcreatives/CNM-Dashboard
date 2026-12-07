<?php
/**
 * Student Lesson Player Template - Video-Led Chapter Workspace
 *
 * Implements approved shared visual system for lesson playback,
 * server-backed saved moments (bookmarks), contextual timestamped doubts,
 * notes persistence, server-side evaluated checkpoints, and configured next learning actions.
 *
 * @var array  $lesson                  Lesson data including course, progress, and navigation.
 * @var array  $courseOutline           Full course outline with sections and lessons.
 * @var string $savedNote               Existing student note for this lesson.
 * @var int    $studentId               Target student identifier.
 * @var string $stream_url              Signed media delivery endpoint URL.
 * @var string $rest_nonce              WordPress REST API nonce.
 * @var array  $checkpoint              Checkpoint payload with questions and active attempt.
 * @var array  $doubts                  List of doubts linked to this lesson.
 * @var array  $bookmarks               List of student-owned saved moments/bookmarks for this lesson.
 * @var array  $nextAction              Configured next learning action metadata.
 * @var array  $existing_review_prompts Existing prompts already in review queue.
 * @var array  $existing_review_uids    Existing item UIDs in review queue.
 */

$progress = $lesson['progress'] ?? [];
$isCompleted = !empty($progress['is_completed']);
$duration = (int) ($lesson['authoritative_duration_seconds'] ?? $lesson['duration_seconds'] ?? 0);
$configuredDuration = (int) ($lesson['configured_duration_seconds'] ?? $lesson['duration_seconds'] ?? $duration);
$watchedSeconds = round((float) ($progress['watched_seconds'] ?? 0.0), 2);
$durationDiscrepancy = $lesson['duration_discrepancy'] ?? ($progress['duration_discrepancy'] ?? null);
$hasServerDiscrepancy = !empty($durationDiscrepancy['detected']);
$rawLastPos = max(0, (int) ($progress['last_position_seconds'] ?? 0));
$lastPosition = ($duration > 0) ? min($rawLastPos, $duration) : $rawLastPos;
$coveragePercent = (float) ($progress['coverage_percent'] ?? 0.0);
$legacyProgress = (float) ($progress['legacy_progress_percent'] ?? 0.0);
$provenance = (string) ($progress['provenance'] ?? '');
$threshold = (int) ($lesson['effective_completion_threshold_pct'] ?? 85);
// Honest duration: an unconfigured or unverifiable duration is shown as unknown and earns no coverage server-side.
$durationLabel = $duration > 0 ? gmdate('i:s', $duration) : '--:--';

$nextLesson = $lesson['next_lesson'] ?? null;
$prevLesson = $lesson['previous_lesson'] ?? null;

$productCode = strtoupper((string) ($lesson['product_code'] ?? 'RECONNECT'));
$subjectName = strtoupper((string) ($lesson['subject_name'] ?? ''));
$subjectLabel = (string) ($lesson['subject_name'] ?? 'Subject');
$courseTitle = $lesson['course_title'] ?? 'Course';

// 5 Program Identities
$programBadgeLabel = match ($productCode) {
    'RECONNECT' => 'RECONNECT · animated concept teaching',
    'REINFORCE' => 'REINFORCE · animated problem-solving teaching and independent practice',
    'REFOCUS'   => 'REFOCUS · study strategy, planning, execution and mentorship',
    'REWIRE'    => 'REWIRE · guided mindset and study-pattern work',
    'RISE'      => 'RISE · exam-performance preparation and rehearsal',
    default     => esc_html($productCode) . ' · Academic Workspace',
};

// Flatten outline lessons for "In this chapter" sidebar navigation
$allCourseLessons = [];
if (!empty($courseOutline['sections'])) {
    foreach ($courseOutline['sections'] as $sec) {
        foreach ($sec['lessons'] ?? [] as $sl) {
            $allCourseLessons[] = $sl;
        }
    }
}
if (!empty($courseOutline['unsectioned_lessons'])) {
    foreach ($courseOutline['unsectioned_lessons'] as $ul) {
        $allCourseLessons[] = $ul;
    }
}
if (empty($allCourseLessons)) {
    $allCourseLessons = [$lesson];
}

$lessonBookmarks = is_array($bookmarks ?? null) ? $bookmarks : [];
$doubts = is_array($doubts ?? null) ? $doubts : [];
$doubtDrafts = is_array($doubtDrafts ?? null) ? $doubtDrafts : [];

// REINFORCE academic loop state (server-authoritative; empty for other programs)
$isReinforce = ($productCode === 'REINFORCE');
$practice = is_array($practiceState ?? null) ? $practiceState : [];
$practiceEngagement = is_array($practice['engagement'] ?? null) ? $practice['engagement'] : [];
$practiceRevealed = is_array($practice['revealed'] ?? null) ? $practice['revealed'] : [];
$linkedConceptId = (int) ($lesson['linked_concept_lesson_id'] ?? 0);
$linkedConceptTitle = (string) ($lesson['linked_concept_lesson']['title'] ?? 'the matching concept lesson');
$mediaMissing = empty($stream_url);
$isAdminPreview = !empty($isAdminPreview);
$previewSuffix = $isAdminPreview ? '?preview=1' : '';

// Validated local return context (with safe fallback when template is included directly in unit tests)
$returnContext = is_array($returnContext ?? null) ? $returnContext : [];
$courseIdForReturn = (int) ($lesson['course_id'] ?? 0);
$defaultChapterUrl = site_url('/dashboard/courses/' . $courseIdForReturn . $previewSuffix);
$chapterReturnUrl = !empty($returnContext['chapter_url']) ? (string) $returnContext['chapter_url'] : $defaultChapterUrl;
$primaryReturnKey = (string) ($returnContext['return_to'] ?? (isset($_GET['return_to']) ? sanitize_key((string) $_GET['return_to']) : 'chapter_map'));
$primaryReturnUrl = !empty($returnContext['primary_url']) ? (string) $returnContext['primary_url'] : $chapterReturnUrl;
$primaryReturnLabel = !empty($returnContext['primary_label']) ? (string) $returnContext['primary_label'] : 'Return to chapter';
$returnQueryArgs = is_array($returnContext['query_args'] ?? null) ? $returnContext['query_args'] : ($isAdminPreview ? ['preview' => '1'] : []);

$lessonVisuals = is_array($lesson['visuals'] ?? null) ? $lesson['visuals'] : [];
$unavailableVisuals = is_array($lesson['unavailable_visuals'] ?? null) ? $lesson['unavailable_visuals'] : [];
$visualsStatus = (string) ($lesson['visuals_status'] ?? (!empty($lessonVisuals) ? 'ok' : (!empty($unavailableVisuals) ? 'unavailable' : 'none')));

$lessonFormulaChart = is_array($lesson['formula_chart'] ?? null) ? $lesson['formula_chart'] : null;
$formulaChartStatus = (string) ($lesson['formula_chart_status'] ?? (($lessonFormulaChart && !empty($lessonFormulaChart['entries'])) ? 'ok' : 'none'));

$lessonHandbook = is_array($lesson['handbook'] ?? null) ? $lesson['handbook'] : null;
$handbookStatus = (string) ($lesson['handbook_status'] ?? (($lessonHandbook && (!empty($lessonHandbook['sections']) || !empty($lessonHandbook['has_pdf']))) ? 'ok' : 'none'));
$pdfStatus = (string) ($lesson['pdf_status'] ?? ($lessonHandbook['pdf_status'] ?? (!empty($lesson['resource_url']) ? 'ok' : 'none')));

$lessonOutlineItems = is_array($lesson['lesson_outline'] ?? null) ? $lesson['lesson_outline'] : [];
$captionsUrl = !empty($lesson['captions_url']) ? ($lesson['captions_url'] . ($isAdminPreview ? '?preview=1' : '')) : null;
$rawUrlSeek = isset($_GET['t']) && is_numeric($_GET['t']) ? max(0, (int) $_GET['t']) : null;
$urlSeekTarget = ($rawUrlSeek !== null && $duration > 0) ? min($rawUrlSeek, $duration) : $rawUrlSeek;
$effectiveStartPos = $urlSeekTarget !== null ? $urlSeekTarget : $lastPosition;
$hasKnownPosition = ($lastPosition > 0 || $effectiveStartPos > 0);
$lessonContextLine = trim(($subjectLabel !== '' ? $subjectLabel . ' · ' : '') . $courseTitle . ' · ' . ($lesson['title'] ?? 'Lesson'));

$hasLinkedPractice = (!$isReinforce && !empty($lesson['linked_practice_lesson']) && !empty($lesson['linked_practice_lesson']['id']));
$attemptHandoffHref = '';
$solutionHandoffHref = '';
if ($hasLinkedPractice) {
    $practiceLessonId = (int) $lesson['linked_practice_lesson']['id'];
    $currentActiveTabForHandoff = !empty($returnContext['from_reconnect_tab']) ? $returnContext['from_reconnect_tab'] : 'video';
    $attemptHandoffHref = add_query_arg(array_merge($returnQueryArgs, [
        'practice_entry'        => 'attempt',
        'tab'                   => 'checkpoint',
        'from_reconnect_lesson' => (int) $lesson['id'],
        'from_reconnect_tab'    => $currentActiveTabForHandoff,
    ]), site_url('/dashboard/courses/lesson/' . $practiceLessonId));
    $solutionHandoffHref = add_query_arg(array_merge($returnQueryArgs, [
        'practice_entry'        => 'solution',
        'from_reconnect_lesson' => (int) $lesson['id'],
        'from_reconnect_tab'    => $currentActiveTabForHandoff,
    ]), site_url('/dashboard/courses/lesson/' . $practiceLessonId));
}

$isParentReadOnly = !empty($isParentViewer) || (
    function_exists('current_user_can')
    && current_user_can('cnm_view_parent_dashboard')
    && !current_user_can('cnm_view_student_dashboard')
    && !current_user_can('manage_options')
);
$recallSubjectDefault = trim((string) ($lesson['subject_name'] ?? ''));
if ($recallSubjectDefault === '') {
    $recallSubjectDefault = 'General';
}
$recallBaseLessonUrl = site_url('/dashboard/courses/lesson/' . (int) ($lesson['id'] ?? 0));
$recallDefaultPrompt = 'Explain the core concept and key relations from "' . (string) ($lesson['title'] ?? 'this lesson') . '" without checking notes.';
$recallDefaultNote = trim($courseTitle . (!empty($lesson['topic_name']) ? ' · ' . $lesson['topic_name'] : ''));

// Resolve Chapter Exam Weightage & High-Yield Pareto Badge via ChapterWeightageData
$chapterWeightageInfo = [
    'weightage_available' => false,
    'weightage_label'     => '',
    'yield_tier'          => 'UNAVAILABLE',
    'yield_label'         => '',
    'yield_short'         => '',
    'matched_chapter'     => null,
];
if (class_exists('\CNM\Dashboard\Services\ChapterWeightageData')) {
    $wSubjectCandidate = $subjectLabel !== '' && $subjectLabel !== 'Subject' ? $subjectLabel : $courseTitle;
    $wExamCandidate = (stripos($courseTitle, 'NEET') !== false || stripos($wSubjectCandidate, 'Bio') !== false) ? 'NEET' : 'JEE';
    $chapterCandidates = array_filter([
        (string) ($lesson['sub_topic_name'] ?? ''),
        (string) ($lesson['section_title'] ?? ''),
        (string) ($lesson['topic_name'] ?? ''),
        (string) ($lesson['title'] ?? ''),
        (string) $courseTitle,
    ]);
    foreach (['Physics', 'Chemistry', 'Mathematics', 'Biology'] as $canonSubj) {
        if (stripos($wSubjectCandidate, $canonSubj) !== false || stripos($courseTitle, $canonSubj) !== false) {
            $wSubjectCandidate = $canonSubj;
            break;
        }
    }
    foreach ($chapterCandidates as $candName) {
        $wLookup = \CNM\Dashboard\Services\ChapterWeightageData::getWeightageAcrossClasses($wExamCandidate, $wSubjectCandidate, $candName);
        if (!empty($wLookup['weightage_available'])) {
            $chapterWeightageInfo = $wLookup;
            break;
        }
        // Try parts before colon or dash (e.g. "Rotational Motion & Mechanics" -> "Rotational Motion")
        $splitParts = preg_split('/[\:\—\–\-\&]/u', $candName);
        if (!empty($splitParts[0]) && trim($splitParts[0]) !== $candName) {
            $wLookup2 = \CNM\Dashboard\Services\ChapterWeightageData::getWeightageAcrossClasses($wExamCandidate, $wSubjectCandidate, trim($splitParts[0]));
            if (!empty($wLookup2['weightage_available'])) {
                $chapterWeightageInfo = $wLookup2;
                break;
            }
        }
    }
}
$formulaCardsCount = ($lessonFormulaChart && !empty($lessonFormulaChart['entries']) && is_array($lessonFormulaChart['entries'])) ? count($lessonFormulaChart['entries']) : 0;
$handbookSectionsCount = ($lessonHandbook && !empty($lessonHandbook['sections']) && is_array($lessonHandbook['sections'])) ? count($lessonHandbook['sections']) : 0;
$hasPdfOrHandbook = ($handbookSectionsCount > 0 || !empty($lessonHandbook['has_pdf']) || !empty($lesson['resource_url']));
$checkpointQuestionsCount = (!empty($checkpoint['questions']) && is_array($checkpoint['questions'])) ? count($checkpoint['questions']) : 0;
$chapterExercisesList = (!empty($lesson['chapter_exercises']) && is_array($lesson['chapter_exercises'])) ? $lesson['chapter_exercises'] : [];

// Media reference classification & Anti-Piracy Dynamic Watermark preparation
$lessonMediaRefRaw = trim((string) ($lesson['media_reference'] ?? ''));
$isSamplePlaceholderVideo = ($lessonMediaRefRaw === 'sample_lecture.mp4' || basename($lessonMediaRefRaw) === 'sample_lecture.mp4');
$isHlsStream = (!empty($stream_url) && stripos((string) $stream_url, '.m3u8') !== false);

$wmStudentId = (int) ($studentId ?? get_current_user_id());
$wmUserObj = $wmStudentId > 0 ? get_userdata($wmStudentId) : wp_get_current_user();
$wmRawEmail = ($wmUserObj && !empty($wmUserObj->user_email)) ? (string) $wmUserObj->user_email : '';
$wmMaskedEmail = '';
if ($wmRawEmail !== '' && str_contains($wmRawEmail, '@')) {
    [$wmLocal, $wmDomain] = explode('@', $wmRawEmail, 2);
    $wmPrefix = strlen($wmLocal) <= 2 ? substr($wmLocal, 0, 1) : substr($wmLocal, 0, 2);
    $wmMaskedEmail = $wmPrefix . '***@' . $wmDomain;
}
$watermarkBadgeText = 'CNM · ID #' . $wmStudentId . ($wmMaskedEmail !== '' ? (' · ' . $wmMaskedEmail) : '');
?>
<div class="cnm-lms-player-container"
     data-lesson-id="<?php echo esc_attr($lesson['id']); ?>"
     data-course-id="<?php echo esc_attr($courseIdForReturn); ?>"
     data-student-id="<?php echo esc_attr($studentId ?? 0); ?>"
     data-parent-readonly="<?php echo $isParentReadOnly ? '1' : '0'; ?>"
     data-lesson-title="<?php echo esc_attr($lesson['title'] ?? 'Lesson'); ?>"
     data-lesson-subject="<?php echo esc_attr($recallSubjectDefault); ?>"
     data-lesson-base-url="<?php echo esc_url($recallBaseLessonUrl); ?>"
     data-threshold="<?php echo esc_attr($threshold); ?>"
     data-duration="<?php echo esc_attr($duration); ?>"
     data-configured-duration="<?php echo esc_attr($configuredDuration); ?>"
     data-watched-seconds="<?php echo esc_attr($watchedSeconds); ?>"
     data-duration-provisional="1"
     data-duration-mismatch="<?php echo $hasServerDiscrepancy ? '1' : '0'; ?>"
     data-position-restored="0"
     data-actual-media-position="0"
     data-pending-seek-position="<?php echo esc_attr($effectiveStartPos); ?>"
     data-saved-position="<?php echo esc_attr($effectiveStartPos); ?>"
     data-has-saved-position="<?php echo $hasKnownPosition ? '1' : '0'; ?>"
     data-is-completed="<?php echo $isCompleted ? '1' : '0'; ?>"
     data-coverage-percent="<?php echo esc_attr($coveragePercent); ?>"
     data-preview="<?php echo $isAdminPreview ? '1' : '0'; ?>"
     data-chapter-return-url="<?php echo esc_url($chapterReturnUrl); ?>"
     data-primary-return-url="<?php echo esc_url($primaryReturnUrl); ?>"
     data-initial-visuals-published="<?php echo ($visualsStatus !== 'none') ? '1' : '0'; ?>"
     data-initial-formula-published="<?php echo ($formulaChartStatus !== 'none') ? '1' : '0'; ?>"
     data-initial-handbook-published="<?php echo ($handbookStatus !== 'none') ? '1' : '0'; ?>">

    <div id="cnm-lesson-workspace-main">
    <?php if ($isAdminPreview): ?>
        <div class="card" id="cnm-admin-preview-banner" style="background: rgba(242,184,75,0.12); border: 1px solid rgba(242,184,75,0.45); padding: 12px 18px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#F2B84B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                <strong style="color: #F2B84B;">Admin Preview Mode (?preview=1)</strong>
                <span class="mini" style="color: #F4F7FC;">Lesson status: <code><?php echo esc_html($lesson['status'] ?? 'draft'); ?></code> · Previewing exact student presentation before publication.</span>
            </div>
            <a href="<?php echo esc_url(site_url('/admin/curriculum')); ?>" class="btn">Return to Curriculum Studio</a>
        </div>
    <?php endif; ?>

    <!-- Top Header & Breadcrumb -->
    <div class="title-row cnm-lesson-title-row" style="margin: 0; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
        <div class="cnm-lesson-title-text" style="min-width: 0; flex: 1 1 auto;">
            <div class="eyebrow" style="margin-bottom: 4px;"><?php echo esc_html($programBadgeLabel); ?><?php if ($subjectName !== ''): ?> / <?php echo esc_html($subjectName); ?><?php endif; ?></div>
            <h1><?php echo esc_html($lesson['title']); ?></h1>
            <p class="cnm-lesson-subtitle">
                <?php echo esc_html($courseTitle); ?><?php if (!empty($lesson['topic_name'])): ?> · <?php echo esc_html($lesson['topic_name']); ?><?php endif; ?>
            </p>
            <?php if (!empty($chapterWeightageInfo['weightage_available'])): ?>
                <div class="cnm-rcx-roi-row" id="cnm-header-chapter-weightage-row" style="margin-top: 6px;">
                    <span class="cnm-rcx-roi-badge" id="cnm-header-weightage-badge" title="<?php echo esc_attr($chapterWeightageInfo['source_citation'] ?? 'Exam weightage trend'); ?>">
                        <span>Exam Weightage: ~<?php echo esc_html($chapterWeightageInfo['weightage_label']); ?></span>
                    </span>
                    <?php if (!empty($chapterWeightageInfo['yield_short'])): ?>
                        <span class="cnm-rcx-roi-badge <?php echo ($chapterWeightageInfo['yield_tier'] ?? '') === 'HIGH_YIELD' ? 'is-emerald' : 'is-cyan'; ?>" id="cnm-header-yield-badge">
                            <span><?php echo esc_html($chapterWeightageInfo['yield_label'] ?: $chapterWeightageInfo['yield_short']); ?></span>
                        </span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
        $conceptReturnUrl = !empty($returnContext['reconnect_lesson_return']['url'])
            ? $returnContext['reconnect_lesson_return']['url']
            : ($linkedConceptId > 0 ? (!empty($returnQueryArgs) ? add_query_arg($returnQueryArgs, site_url('/dashboard/courses/lesson/' . $linkedConceptId)) : site_url('/dashboard/courses/lesson/' . $linkedConceptId)) : '');
        $conceptReturnTitle = !empty($returnContext['reconnect_lesson_return']['title'])
            ? $returnContext['reconnect_lesson_return']['title']
            : ($linkedConceptTitle ?: 'RECONNECT Concept Lesson');
        $practiceEntry = $returnContext['practice_entry'] ?? ($_GET['practice_entry'] ?? '');
        ?>
        <div class="cnm-title-action" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <?php if ($isReinforce && !empty($conceptReturnUrl)): ?>
                <a class="btn primary" id="cnm-btn-return-to-reconnect-lesson" href="<?php echo esc_url($conceptReturnUrl); ?>" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600; min-height: 44px; border-radius: 8px;" aria-label="Back to RECONNECT Concept Lesson">
                    &larr; Back to RECONNECT Concept Lesson
                </a>
            <?php endif; ?>
            <?php if ($primaryReturnKey === 'plan'): ?>
                <a class="btn" id="cnm-btn-return-to-plan" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Plan">
                    &larr; Return to Plan
                </a>
            <?php elseif ($primaryReturnKey === 'reconnect_home' || $primaryReturnKey === 'home'): ?>
                <a class="btn" id="cnm-btn-return-to-reconnect-home" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to RECONNECT Home">
                    &larr; Return to RECONNECT Home
                </a>
            <?php elseif ($primaryReturnKey === 'refocus_home'): ?>
                <a class="btn" id="cnm-btn-return-to-refocus" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to REFOCUS">
                    &larr; Return to REFOCUS
                </a>
            <?php elseif ($primaryReturnKey === 'rank_snapshot'): ?>
                <a class="btn" id="cnm-btn-return-to-rank-snapshot" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Rank Snapshot">
                    &larr; Return to Rank Snapshot
                </a>
            <?php elseif ($primaryReturnKey === 'blueprint'): ?>
                <a class="btn" id="cnm-btn-return-to-blueprint" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to 90-Day Blueprint">
                    &larr; Return to 90-Day Blueprint
                </a>
            <?php elseif ($primaryReturnKey === 'weekly_planner'): ?>
                <a class="btn" id="cnm-btn-return-to-weekly-planner" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Weekly Planner">
                    &larr; Return to Weekly Planner
                </a>
            <?php elseif ($primaryReturnKey === 'daily_missions' || $primaryReturnKey === 'mission'): ?>
                <a class="btn" id="cnm-btn-return-to-daily-missions" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Daily Missions">
                    &larr; Return to Daily Missions
                </a>
            <?php elseif ($primaryReturnKey === 'focus_blocks'): ?>
                <a class="btn" id="cnm-btn-return-to-focus-blocks" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Focus Block">
                    &larr; Return to Focus Block
                </a>
            <?php elseif ($primaryReturnKey === 'library'): ?>
                <a class="btn" id="cnm-btn-return-to-library" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Concept Library">
                    &larr; Return to Concept Library
                </a>
            <?php elseif ($primaryReturnKey === 'revisit'): ?>
                <a class="btn" id="cnm-btn-return-to-revisit" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to My Revisit List">
                    &larr; Return to My Revisit List
                </a>
            <?php endif; ?>
            <a class="btn" id="cnm-btn-course-outline" href="<?php echo esc_url($chapterReturnUrl); ?>" style="display: inline-flex; align-items: center;">
                &larr; Return to chapter
            </a>
        </div>
    </div>

    <!-- Mobile Chapter Outline Drawer (Collapsible behind labelled control on <= 760px) -->
    <details class="cnm-chapter-outline-drawer">
        <summary>
            <span style="display: inline-flex; align-items: center; gap: 8px;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#F2B84B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                <span>In this chapter (<?php echo count($allCourseLessons); ?> lessons)</span>
            </span>
            <span class="cnm-outline-toggle-hint" style="color: var(--gold);">Toggle Outline ▾</span>
        </summary>
        <div style="padding: 6px 0;">
            <?php foreach ($allCourseLessons as $idx => $cLesson): 
                $cId = (int) $cLesson['id'];
                $isSelected = ($cId === (int) $lesson['id']);
                $isLessonDone = !empty($cLesson['is_completed']);
                $cDuration = (int) ($cLesson['duration_seconds'] ?? 0);
                $cLessonHref = !empty($returnQueryArgs)
                    ? add_query_arg($returnQueryArgs, site_url('/dashboard/courses/lesson/' . $cId))
                    : site_url('/dashboard/courses/lesson/' . $cId);
            ?>
                <a href="<?php echo esc_url($cLessonHref); ?>" class="cnm-mobile-outline-link <?php echo $isSelected ? 'selected' : ''; ?>" data-lesson-id="<?php echo esc_attr($cId); ?>" style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-bottom: 1px solid var(--line); color: <?php echo $isSelected ? 'var(--gold)' : 'var(--text)'; ?>; background: <?php echo $isSelected ? 'rgba(242, 184, 75, 0.12)' : 'transparent'; ?>; text-decoration: none;">
                    <span>
                        <?php if ($isLessonDone): ?><span style="color: var(--green);">✓</span> <?php else: ?><?php echo esc_html($idx + 1); ?>. <?php endif; ?>
                        <?php echo esc_html($cLesson['title']); ?>
                    </span>
                    <?php if ($cDuration > 0): ?>
                        <small style="color: var(--muted);"><?php echo esc_html(gmdate('i:s', $cDuration)); ?></small>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </details>

    <?php if ($isReinforce): ?>
        <!-- REINFORCE: how the practice loop works (the animated lecture below stays the primary teaching surface) -->
        <div class="card" id="cnm-reinforce-flow" style="margin-bottom: 16px; padding: 14px 18px;">
            <div class="eyebrow" style="margin-bottom: 6px;">Problem-solving loop</div>
            <ol style="margin: 0; padding-left: 18px; font-size: 13px; line-height: 1.7; color: var(--muted);">
                <li><strong style="color: var(--text);">Watch</strong> the animated problem-solving walkthrough.</li>
                <li><strong style="color: var(--text);">Try each question yourself first.</strong> Hints and the worked solution unlock after your attempt.</li>
                <li>A hint is recorded as <em>assisted</em>; a viewed solution is recorded separately and never counts as solving it yourself.</li>
                <li>Mistakes go to your Revision Queue and return later as a <strong style="color: var(--text);">reassessment</strong>.</li>
            </ol>
            <?php if (!empty($conceptReturnUrl)): ?>
                <div style="margin-top: 12px;">
                    <a href="<?php echo esc_url($conceptReturnUrl); ?>" id="cnm-btn-return-to-reconnect-lesson-body" class="btn" style="min-height: 44px; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                        &larr; Back to RECONNECT Concept Lesson: <?php echo esc_html($conceptReturnTitle); ?>
                    </a>
                </div>
            <?php elseif ($linkedConceptId > 0): ?>
                <p class="mini" style="margin: 10px 0 0;">Need the idea first? <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $linkedConceptId)); ?>" id="cnm-link-concept-lesson"><?php echo esc_html($linkedConceptTitle); ?> (RECONNECT) →</a></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Main Grid Layout -->
    <div class="grid" id="cnm-lesson-workspace-main">
        <!-- Left Column: Dominant Video Viewport & Interaction Tabs -->
        <div class="stack">
            <?php if ($isReinforce && $practiceEntry === 'solution'): ?>
                <div class="card" id="cnm-reinforce-solution-entry-banner" style="margin-bottom: 16px; padding: 16px; border: 1px solid rgba(242, 184, 75, 0.4); background: #111A2B; border-radius: 14px;">
                    <div class="eyebrow" style="color: var(--gold); font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px; font-weight: 700;">WORKED SOLUTION ENTRY</div>
                    <strong style="display: block; color: #F4F7FC; font-size: 15px; margin-bottom: 6px;">
                        Worked solution entry: You opened this REINFORCE lesson via the worked solution route.
                    </strong>
                    <p class="mini" style="margin: 0 0 10px 0; color: #BBC7D8; font-size: 13px; line-height: 1.5;">
                        Viewing the worked solution is recorded separately from independent problem-solving.
                    </p>
                    <?php if (!empty($practice['first_attempt_summary']) && !empty($practice['first_attempt_summary']['attempted'])): ?>
                        <div id="cnm-preserved-independent-attempt-notice" class="mini" style="margin-bottom: 12px; padding: 8px 12px; background: rgba(59, 130, 246, 0.12); border: 1px solid rgba(96, 165, 250, 0.35); border-radius: 8px; color: #93C5FD;">
                            Your earlier first attempt (<?php echo (int) ($practice['first_attempt_summary']['independently_solved'] ?? 0); ?> of <?php echo (int) ($practice['first_attempt_summary']['total_questions'] ?? 0); ?> solved independently) is preserved as a separate record and will not be overwritten.
                        </div>
                    <?php endif; ?>
                    <?php if (empty($isParentViewer)): ?>
                        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                            <button type="button" id="cnm-btn-solution-entry-reveal" class="btn primary" style="min-height: 44px; border-radius: 8px; font-weight: 600; white-space: normal; text-align: center; line-height: 1.35; padding: 10px 14px; max-width: 100%; box-sizing: border-box;">
                                Reveal worked solution (recorded as solution viewed)
                            </button>
                            <button type="button" id="cnm-btn-solution-entry-try-first" class="btn" style="min-height: 44px; border-radius: 8px; font-weight: 600; white-space: normal; text-align: center; line-height: 1.35; padding: 10px 14px; max-width: 100%; box-sizing: border-box;">
                                Try problem independently first &rarr;
                            </button>
                        </div>
                    <?php else: ?>
                        <p class="mini" id="cnm-parent-readonly-solution-notice" style="margin: 4px 0 0 0; color: #94A3B8; font-size: 12px;">
                            Parent read-only view: practice actions are available only to the student.
                        </p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <!-- Cinema Focus Dimmer Backdrop & Exit Pill -->
            <div id="cnm-cinema-dimmer-backdrop" class="cnm-rcx-cinema-backdrop" aria-hidden="true"></div>
            <button type="button" id="cnm-cinema-exit-pill" class="cnm-rcx-cinema-exit-pill" aria-label="Exit Cinema Focus Mode">
                <span>🎭 Exit Cinema Mode</span>
                <span class="cnm-rcx-kbd" style="margin-left: 4px;">F / Esc</span>
            </button>

            <?php if (!$isParentReadOnly): ?>
                <!-- 1-Click Lock into Spaced Recall Popover & Emerald Toast -->
                <div id="cnmRecallBridgePopover" class="cnm-rcx-recall-popover" role="dialog" aria-label="Lock into Spaced Recall Queue" hidden>
                    <div class="cnm-rcx-recall-popover-head">
                        <div>
                            <strong style="display: block; font-size: 13px; color: #34D399; letter-spacing: 0.04em; text-transform: uppercase;">🧠 Lock into Spaced Recall</strong>
                            <span style="font-size: 11.5px; color: #9FB0C7;">Schedules active recall starting tomorrow (1-3-7-14-30d)</span>
                        </div>
                        <button type="button" id="cnmRecallCloseBtn" class="btn text" style="min-height: 36px; min-width: 36px; padding: 2px 8px; color: #9FB0C7; font-size: 15px;" aria-label="Close Spaced Recall popover">&times;</button>
                    </div>
                    <div id="cnmRecallDeepLinkPreview" class="cnm-rcx-recall-deeplink-pill" title="<?php echo esc_attr($recallBaseLessonUrl); ?>">
                        🔗 Deep link: Lesson Workspace
                    </div>
                    <input type="hidden" id="cnmRecallChapterLink" value="<?php echo esc_attr($recallBaseLessonUrl); ?>">
                    <div class="cnm-rcx-recall-field">
                        <label for="cnmRecallConceptTitle">Concept / Formula Title</label>
                        <input type="text" id="cnmRecallConceptTitle" class="cnm-rcx-recall-input" maxlength="220" value="<?php echo esc_attr($lesson['title'] ?? 'Lesson'); ?>">
                    </div>
                    <div class="cnm-rcx-recall-field">
                        <label for="cnmRecallSubject">Subject</label>
                        <input type="text" id="cnmRecallSubject" class="cnm-rcx-recall-input" maxlength="80" value="<?php echo esc_attr($recallSubjectDefault); ?>">
                    </div>
                    <div class="cnm-rcx-recall-field">
                        <label for="cnmRecallPrompt">Active Recall Prompt</label>
                        <textarea id="cnmRecallPrompt" class="cnm-rcx-recall-textarea" rows="2"><?php echo esc_textarea($recallDefaultPrompt); ?></textarea>
                    </div>
                    <div class="cnm-rcx-recall-field" style="margin-bottom: 4px;">
                        <label for="cnmRecallShortNote">Short Note / Answer Cue</label>
                        <textarea id="cnmRecallShortNote" class="cnm-rcx-recall-textarea" rows="2"><?php echo esc_textarea($recallDefaultNote); ?></textarea>
                    </div>
                    <div id="cnmRecallErrorMsg" class="cnm-rcx-recall-error" role="alert" hidden></div>
                    <div class="cnm-rcx-recall-actions">
                        <button type="button" id="cnmRecallCancelBtn" class="cnm-rcx-recall-cancel-btn">Cancel</button>
                        <button type="button" id="cnmRecallSubmitBtn" class="cnm-rcx-recall-submit-btn">🧠 Lock into Spaced Recall</button>
                    </div>
                </div>
                <div id="cnmRecallConfirmToast" class="cnm-rcx-recall-toast" role="status" aria-live="polite" hidden>
                    <span id="cnmRecallConfirmToastText">Locked into Spaced Recall Queue ✓</span>
                    <a href="<?php echo esc_url(site_url('/dashboard#revision')); ?>">Open Queue &nearr;</a>
                </div>
            <?php endif; ?>

            <?php
            $lpCoreDone = !empty($progress["completed"]) || ((int) ($progress["watch_percentage"] ?? 0) >= 80) || ((int) ($progress["progress_percent"] ?? 0) >= 80);
            $lpSupplementsDone = in_array((string) ($_GET["tab"] ?? ""), ["visuals", "formula-chart"], true);
            $lpCheckDone = !empty($checkpoint["active_attempt"]["status"]) && $checkpoint["active_attempt"]["status"] === "completed";
            ?>
            <div class="cnm-lesson-finish-bar" id="cnmLessonFinishBar" aria-label="Lesson completion progress">
                <div class="cnm-lesson-finish-step<?php echo $lpCoreDone ? " is-done" : ""; ?>" id="cnmFinishStepCore">
                    <span class="cnm-finish-dot" aria-hidden="true"><?php echo $lpCoreDone ? "&#10003;" : "1"; ?></span>
                    <span>1. Core Explanation</span>
                </div>
                <div class="cnm-lesson-finish-step<?php echo $lpSupplementsDone ? " is-done" : ""; ?>" id="cnmFinishStepVisuals">
                    <span class="cnm-finish-dot" aria-hidden="true"><?php echo $lpSupplementsDone ? "&#10003;" : "2"; ?></span>
                    <span>2. Visuals / Formulas</span>
                </div>
                <div class="cnm-lesson-finish-step<?php echo $lpCheckDone ? " is-done" : ""; ?>" id="cnmFinishStepCheck">
                    <span class="cnm-finish-dot" aria-hidden="true"><?php echo $lpCheckDone ? "&#10003;" : "3"; ?></span>
                    <span>3. First-Attempt Check</span>
                </div>
            </div>

            <?php if ($isSamplePlaceholderVideo && !empty($stream_url)): ?>
            <div id="cnm-placeholder-video-notice" role="note" style="margin-bottom: 10px; padding: 10px 14px; border-radius: 10px; border: 1px solid rgba(242, 184, 75, 0.45); background: rgba(242, 184, 75, 0.1); color: var(--cnm-text-primary, #F4F7FC); display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; font-size: 13px; line-height: 1.45;">
                <span style="font-weight: 700; color: var(--cnm-accent-gold, #F2B84B);">Preview Placeholder &middot; Full HD Chapter Lecture Coming Soon</span>
                <span style="color: var(--cnm-text-muted, #9FB0C7); font-size: 12px;">A sample clip is loaded for player preview. Chapter notes, formulas, and checkpoints below are ready now.</span>
            </div>
            <?php endif; ?>

            <!-- Video Player Card -->
            <div class="card" id="cnm-rcx-video-player-card" style="padding: 0; overflow: hidden; background: #000; border: 1px solid var(--line);">
                <!-- Dominant 16:9 Viewport -->
                <div id="cnm-video-container" class="cnm-video-container" tabindex="0" role="region" aria-label="Video Player Viewport" style="position: relative;">
                    <video id="cnm-lms-video-element"
                        <?php if (!$isHlsStream): ?>src="<?php echo esc_url($stream_url ?? ''); ?>"<?php endif; ?>
                        data-stream-url="<?php echo esc_attr($stream_url ?? ''); ?>"
                        data-is-hls="<?php echo $isHlsStream ? '1' : '0'; ?>"
                        playsinline
                        preload="metadata"
                        aria-label="<?php echo esc_attr($lesson['title']); ?>"
                    >
                        <?php if ($isHlsStream): ?>
                            <source src="<?php echo esc_url($stream_url ?? ''); ?>" type="application/vnd.apple.mpegurl">
                        <?php endif; ?>
                        <?php if ($captionsUrl): ?>
                            <track kind="captions" src="<?php echo esc_url($captionsUrl); ?>" srclang="<?php echo esc_attr($lesson['captions']['srclang'] ?? 'en'); ?>" label="<?php echo esc_attr($lesson['captions']['label'] ?? 'English'); ?>" default>
                        <?php endif; ?>
                    </video>

                    <!-- Dynamic Anti-Piracy Moving Watermark Overlay -->
                    <div id="cnmVideoWatermark"
                         aria-hidden="true"
                         data-no-i18n="1"
                         data-watermark-interval-ms="18000"
                         style="position: absolute; top: 14px; right: 16px; z-index: 4; pointer-events: none; user-select: none; -webkit-user-select: none; opacity: 0.28; background: rgba(7, 14, 27, 0.55); color: #F4F7FC; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 11px; font-weight: 600; letter-spacing: 0.04em; padding: 4px 10px; border-radius: 999px; border: 1px solid rgba(255, 255, 255, 0.14); transition: top 0.6s ease, left 0.6s ease, right 0.6s ease, bottom 0.6s ease;">
                        <?php echo esc_html($watermarkBadgeText); ?>
                    </div>

                    <div id="cnm-rcx-hud-toast" class="cnm-rcx-hud-toast" role="status" aria-live="polite"></div>

                    <!-- Honest Video Unavailable State (Matches Approved Board 4) -->
                    <div id="cnm-video-unavailable-state" role="alert" data-video-state="<?php echo empty($stream_url) ? 'unavailable' : 'ready'; ?>" style="display: <?php echo empty($stream_url) ? 'flex' : 'none'; ?>; position: absolute; inset: 0; background: #070E1B; flex-direction: column; align-items: center; justify-content: center; padding: 20px; text-align: center; z-index: 5; overflow-y: auto;">
                        <div style="width: 38px; height: 38px; border-radius: 50%; border: 2px solid #BBC7D8; color: #F4F7FC; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; margin-bottom: 8px; flex-shrink: 0;">i</div>
                        <h3 id="cnm-video-unavailable-heading" style="margin: 0 0 4px 0; color: #F4F7FC; font-size: 17px;">Video could not be loaded.</h3>
                        <p id="cnm-video-unavailable-reason" class="mini" style="display: none; margin: 0 0 6px 0; color: #F2B84B;"></p>
                        <p id="cnm-video-unavailable-saved-pos" class="mini" style="display: <?php echo $hasKnownPosition ? 'block' : 'none'; ?>; margin: 0 0 12px 0; color: #BBC7D8;">
                            Your saved position is <span id="cnm-unavailable-saved-pos"><?php echo esc_html(gmdate('i:s', $effectiveStartPos)); ?></span>.
                        </p>
                        <div style="display: flex; gap: 10px; flex-wrap: wrap; justify-content: center; margin-bottom: 8px;">
                            <button type="button" id="cnm-btn-retry-video" class="btn primary" style="min-height: 44px; padding: 8px 16px;">Retry video</button>
                            <a href="<?php echo esc_url($chapterReturnUrl); ?>" id="cnm-btn-return-chapter" class="btn" style="min-height: 44px; padding: 8px 16px;">Return to chapter</a>
                        </div>
                        <button type="button" id="cnm-link-view-resources" class="btn text" style="color: #38bdf8; font-size: 13px; padding: 6px 10px; min-height: 44px;">View available lesson resources &rarr;</button>
                    </div>
                </div>

                <!-- Controls Bar (Placed directly underneath, NEVER shrinks teaching area) -->
                <div class="cnm-player-controls-bar">
                    <!-- Scrubber Track -->
                    <div id="cnm-scrubber-track" class="cnm-scrubber-track" role="slider" aria-label="Seek video position" aria-valuemin="0" aria-valuemax="<?php echo esc_attr($duration); ?>" aria-valuenow="0" tabindex="0">
                        <div id="cnm-scrubber-fill" class="cnm-scrubber-fill" style="width: 0%;"></div>
                    </div>

                    <!-- Bottom Controls Row -->
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <button type="button" id="cnm-btn-toggle-play" class="cnm-ctrl-btn" aria-label="Play or pause video" style="min-height: 44px; padding: 6px 12px;">
                                <span>▶ Play</span>
                            </button>
                            <button type="button" id="cnm-btn-mute" class="cnm-ctrl-btn" aria-label="Mute or unmute audio" aria-pressed="false" style="min-height: 44px; padding: 6px 10px;">
                                <span id="cnm-mute-label">Audio</span>
                            </button>
                            <input type="range" id="cnm-volume-slider" min="0" max="1" step="0.05" value="1" aria-label="Volume" style="width: 68px; min-height: 44px; accent-color: #F2B84B; cursor: pointer;">
                            <span id="cnm-time-readout" data-duration-provisional="1" style="color: var(--muted); font-size: 12px; font-family: monospace;">
                                00:00 / <?php echo esc_html($durationLabel); ?>
                            </span>
                        </div>

                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <!-- Playback Speed Toggle -->
                            <button type="button" id="cnm-btn-speed" class="cnm-ctrl-btn" aria-label="Change playback speed" title="Click to cycle speed (0.75x to 2.0x)" style="min-height: 44px; padding: 6px 10px;">
                                1.0x
                            </button>

                            <!-- Honest Captions Button (shown only if real track exists) -->
                            <button type="button" id="cnm-btn-captions" class="cnm-ctrl-btn" aria-pressed="<?php echo $captionsUrl ? 'true' : 'false'; ?>" style="display: <?php echo $captionsUrl ? 'inline-flex' : 'none'; ?>; min-height: 44px; padding: 6px 10px; color: <?php echo $captionsUrl ? '#F2B84B' : 'var(--muted)'; ?>;" aria-label="Toggle subtitles/captions">
                                CC
                            </button>

                            <!-- Fullscreen Button -->
                            <button type="button" id="cnm-btn-fullscreen" class="cnm-ctrl-btn" aria-label="Toggle Fullscreen" style="min-height: 44px; padding: 6px 10px;">
                                Fullscreen
                            </button>

                            <!-- Completion Badge -->
                            <span id="cnm-completion-badge" class="tag <?php echo $isCompleted ? 'gold' : ''; ?>">
                                <?php echo $isCompleted ? '✓ Completed' : round($coveragePercent) . '% watched (Req: ' . $threshold . '%)'; ?>
                            </span>
                            <?php if (!$isCompleted && in_array($provenance, ['legacy_unvalidated', 'migrated_validated'], true) && $legacyProgress > 0): ?>
                                <span id="cnm-legacy-provenance-badge" class="tag" style="background: rgba(255,255,255,0.06); color: var(--muted);" title="Historical unvalidated progress: <?php echo esc_attr(round($legacyProgress)); ?>%">
                                    Legacy: <?php echo esc_html(round($legacyProgress)); ?>%
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Gen-Z Pro Playback Speed Pill Bar, Cinema Dimmer & Shortcuts HUD -->
                    <div class="cnm-rcx-video-hud-bar" id="cnm-pro-video-hud-bar" role="toolbar" aria-label="Pro playback speed and focus controls">
                        <div class="cnm-rcx-speed-pill-group" id="cnm-pro-speed-pill-bar" role="group" aria-label="Playback speed presets">
                            <span class="cnm-rcx-speed-pill-label">Speed</span>
                            <button type="button" class="cnm-rcx-speed-pill is-active" data-speed="1" aria-pressed="true">1x</button>
                            <button type="button" class="cnm-rcx-speed-pill" data-speed="1.25" aria-pressed="false">1.25x</button>
                            <button type="button" class="cnm-rcx-speed-pill" data-speed="1.5" aria-pressed="false">1.5x</button>
                            <button type="button" class="cnm-rcx-speed-pill" data-speed="1.75" aria-pressed="false">1.75x</button>
                            <button type="button" class="cnm-rcx-speed-pill" data-speed="2" aria-pressed="false">2x</button>
                        </div>
                        <div class="cnm-rcx-hud-actions">
                            <?php if (!$isParentReadOnly): ?>
                                <button type="button" id="cnmSendToRecallBtn" class="cnm-rcx-hud-btn cnm-rcx-hud-btn-recall" aria-expanded="false" aria-controls="cnmRecallBridgePopover" aria-label="Lock concept into Spaced Recall Queue">
                                    <span>🧠 + Spaced Recall</span>
                                </button>
                            <?php endif; ?>
                            <button type="button" id="cnm-btn-cinema-mode" class="cnm-rcx-hud-btn" aria-pressed="false" aria-label="Toggle Cinema Focus Dimmer Mode">
                                <span>🎭 Cinema Mode</span>
                            </button>
                            <button type="button" id="cnm-btn-shortcuts-hud" class="cnm-rcx-hud-btn" aria-expanded="false" aria-controls="cnm-shortcuts-hud-popover" aria-label="Toggle keyboard shortcuts guide">
                                <span>⌨️ Shortcuts</span>
                            </button>
                            <div id="cnm-shortcuts-hud-popover" class="cnm-rcx-shortcuts-popover" role="dialog" aria-label="Keyboard shortcuts" hidden>
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                                    <strong style="font-size: 13px; color: #F2B84B; letter-spacing: 0.04em; text-transform: uppercase;">⚡ Pro Study Shortcuts</strong>
                                    <button type="button" id="cnm-btn-close-shortcuts-hud" class="btn text" style="min-height: 32px; min-width: 32px; padding: 2px 8px; color: #9FB0C7; font-size: 13px;" aria-label="Close shortcuts guide">&times;</button>
                                </div>
                                <div class="cnm-rcx-shortcut-row">
                                    <span>Play / Pause lecture</span>
                                    <kbd class="cnm-rcx-kbd">Space</kbd>
                                </div>
                                <div class="cnm-rcx-shortcut-row">
                                    <span>Rewind / Skip 10s</span>
                                    <span><kbd class="cnm-rcx-kbd">J</kbd> / <kbd class="cnm-rcx-kbd">L</kbd></span>
                                </div>
                                <div class="cnm-rcx-shortcut-row">
                                    <span>Cycle Pro Speed (1x–2x)</span>
                                    <kbd class="cnm-rcx-kbd">S</kbd>
                                </div>
                                <div class="cnm-rcx-shortcut-row">
                                    <span>Save Timestamp Bookmark</span>
                                    <kbd class="cnm-rcx-kbd">B</kbd>
                                </div>
                                <div class="cnm-rcx-shortcut-row">
                                    <span>Cinema Focus Dimmer</span>
                                    <kbd class="cnm-rcx-kbd">F</kbd>
                                </div>
                                <p class="mini" style="margin: 8px 0 0; font-size: 11px; color: #9FB0C7; line-height: 1.4;">
                                    Shortcuts auto-pause whenever you type inside notes, doubts, or search fields.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Udemy-Style Chapter Engagement & Resources Bar -->
                    <div class="cnm-udemy-chapter-bar" id="cnm-udemy-chapter-engagement-bar" role="region" aria-label="Chapter Engagement and Resources Bar" style="background: linear-gradient(155deg, rgba(17, 26, 43, 0.96) 0%, rgba(9, 17, 32, 0.98) 100%); border: 1px solid rgba(242, 184, 75, 0.35); border-radius: 12px; padding: 12px 14px; margin-top: 12px; display: flex; flex-direction: column; gap: 10px; box-sizing: border-box;">
                        <div class="cnm-udemy-chapter-bar-top" style="display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                            <div class="cnm-udemy-weightage-cluster" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <span style="font-size: 11px; font-weight: 800; letter-spacing: 0.05em; text-transform: uppercase; color: #9FB0C7;">Chapter Engagement &amp; Resources</span>
                                <?php if (!empty($chapterWeightageInfo['weightage_available'])): ?>
                                    <span class="cnm-rcx-roi-badge" id="cnm-chapter-bar-weightage-badge">
                                        <span>Weightage: ~<?php echo esc_html($chapterWeightageInfo['weightage_label']); ?></span>
                                    </span>
                                    <?php if (!empty($chapterWeightageInfo['yield_short'])): ?>
                                        <span class="cnm-rcx-roi-badge <?php echo ($chapterWeightageInfo['yield_tier'] ?? '') === 'HIGH_YIELD' ? 'is-emerald' : 'is-cyan'; ?>" id="cnm-chapter-bar-yield-badge">
                                            <span><?php echo esc_html($chapterWeightageInfo['yield_short']); ?></span>
                                        </span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="cnm-rcx-roi-badge is-cyan" id="cnm-chapter-bar-weightage-badge">
                                        <span>Core Syllabus Chapter</span>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <div class="cnm-udemy-engagement-actions" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <button type="button"
                                        id="cnm-btn-udemy-bookmark-chapter"
                                        class="btn"
                                        style="min-height: 44px; min-width: 44px; padding: 8px 14px; border-radius: 8px; background: rgba(242, 184, 75, 0.14); border: 1px solid rgba(242, 184, 75, 0.48); color: #F2B84B; font-weight: 700; display: inline-flex; align-items: center; gap: 6px;"
                                        aria-label="Bookmark Chapter or Timestamp">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                                    <span>Bookmark Chapter / Timestamp</span>
                                </button>
                                <button type="button"
                                        id="cnm-btn-udemy-ask-doubt-chapter"
                                        class="btn"
                                        style="min-height: 44px; min-width: 44px; padding: 8px 14px; border-radius: 8px; background: rgba(56, 189, 248, 0.14); border: 1px solid rgba(56, 189, 248, 0.48); color: #38BDF8; font-weight: 700; display: inline-flex; align-items: center; gap: 6px;"
                                        aria-label="Ask a Doubt on this Chapter">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                                    <span>Ask a Doubt on this Chapter</span>
                                </button>
                            </div>
                        </div>

                        <!-- Udemy-Style Chapter Content Pills -->
                        <div class="cnm-udemy-resource-pills-row" id="cnm-udemy-chapter-content-pills" role="navigation" aria-label="Jump to Chapter Content Resources" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; padding-top: 8px; border-top: 1px solid rgba(255, 255, 255, 0.08);">
                            <button type="button"
                                    class="btn cnm-udemy-content-pill is-active"
                                    data-jump-resource="video"
                                    style="min-height: 44px; min-width: 44px; padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;">
                                <span>Video Lecture</span>
                                <span class="tag gold" style="font-size: 10px; padding: 1px 6px;"><?php echo esc_html($durationLabel); ?></span>
                            </button>
                            <button type="button"
                                    class="btn cnm-udemy-content-pill"
                                    data-jump-resource="handbook"
                                    style="min-height: 44px; min-width: 44px; padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;">
                                <span>PDF / Handbook</span>
                                <?php if ($hasPdfOrHandbook): ?>
                                    <span class="tag gold" style="font-size: 10px; padding: 1px 6px;"><?php echo $handbookSectionsCount > 0 ? (int) $handbookSectionsCount : 'PDF'; ?></span>
                                <?php endif; ?>
                            </button>
                            <button type="button"
                                    class="btn cnm-udemy-content-pill"
                                    data-jump-resource="formula-chart"
                                    style="min-height: 44px; min-width: 44px; padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;">
                                <span>Formula Cards</span>
                                <?php if ($formulaCardsCount > 0): ?>
                                    <span class="tag gold" style="font-size: 10px; padding: 1px 6px;"><?php echo (int) $formulaCardsCount; ?></span>
                                <?php endif; ?>
                            </button>
                            <button type="button"
                                    class="btn cnm-udemy-content-pill"
                                    data-jump-resource="checkpoint"
                                    style="min-height: 44px; min-width: 44px; padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;">
                                <span>Concept Check Quiz</span>
                                <?php if ($checkpointQuestionsCount > 0): ?>
                                    <span class="tag gold" style="font-size: 10px; padding: 1px 6px;"><?php echo (int) $checkpointQuestionsCount; ?> Q</span>
                                <?php endif; ?>
                            </button>
                            <button type="button"
                                    class="btn cnm-udemy-content-pill"
                                    data-jump-resource="practice-exercise"
                                    data-practice-href="<?php echo esc_url($hasLinkedPractice ? $attemptHandoffHref : ''); ?>"
                                    style="min-height: 44px; min-width: 44px; padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;">
                                <span>Practice Exercise</span>
                                <?php if ($hasLinkedPractice || !empty($chapterExercisesList)): ?>
                                    <span class="tag gold" style="font-size: 10px; padding: 1px 6px;">Ready</span>
                                <?php endif; ?>
                            </button>
                        </div>
                    </div>

                    <!-- Saved Moments & Contextual Doubt Actions Row -->
                    <div class="cnm-saved-moments-section">
                        <button type="button" id="cnm-btn-add-to-plan" class="cnm-ctrl-btn" style="border-color: rgba(242, 184, 75, 0.4); color: var(--gold); min-height: 44px; gap: 6px;" aria-label="Schedule this lesson into your weekly plan">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                            <span>+ Add to plan</span>
                        </button>
                        <span id="cnm-plan-save-status" class="mini" style="display: none; color: var(--gold); margin-right: 4px;"></span>
                        <button type="button" id="cnm-btn-save-moment" class="cnm-ctrl-btn" style="border-color: rgba(242, 184, 75, 0.4); color: var(--gold); min-height: 44px; gap: 6px;" aria-label="Bookmark current video timestamp">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                            <span>Save Moment</span>
                        </button>
                        <button type="button" id="cnm-btn-ask-moment" class="cnm-ctrl-btn" style="border-color: rgba(56, 189, 248, 0.45); color: #38bdf8; min-height: 44px; gap: 6px;" aria-label="Ask a doubt about this exact moment">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                            <span>Ask about this moment</span>
                        </button>
                        <button type="button" id="cnm-btn-open-reconnect-drawer" class="cnm-ctrl-btn" style="min-height: 44px; gap: 6px;" aria-label="Open Saved Moments and Doubts drawer" aria-expanded="false" aria-controls="cnm-reconnect-drawer">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                            <span>Saved &amp; Doubts (<span id="cnm-drawer-total-count"><?php echo count($lessonBookmarks) + count($doubts) + count($doubtDrafts); ?></span>)</span>
                        </button>
                        <span id="cnm-moment-save-status" class="mini" style="display: none; color: var(--gold); margin-right: 4px;"></span>
                        <div id="cnm-saved-moments-list" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <?php foreach ($lessonBookmarks as $bm): 
                                $bmRefType = (string) ($bm['reference_type'] ?? 'video_moment');
                                if ($bmRefType !== 'video_moment') {
                                    continue;
                                }
                                $bmTs = (int) ($bm['timestamp_seconds'] ?? 0);
                                $bmTitle = !empty($bm['title']) ? $bm['title'] : sprintf('Moment at %02d:%02d', floor($bmTs / 60), $bmTs % 60);
                                $bmId = (int) ($bm['id'] ?? 0);
                            ?>
                                <div class="cnm-moment-chip" data-bookmark-id="<?php echo esc_attr($bmId); ?>" data-timestamp="<?php echo esc_attr($bmTs); ?>" role="group" aria-label="Saved moment at <?php echo esc_attr(gmdate('i:s', $bmTs)); ?>">
                                    <button type="button" class="cnm-moment-jump-btn" data-timestamp="<?php echo esc_attr($bmTs); ?>" aria-label="Jump to moment at <?php echo esc_attr(gmdate('i:s', $bmTs) . ': ' . $bmTitle); ?>">
                                        <span><?php echo esc_html(gmdate('i:s', $bmTs)); ?></span> <span class="cnm-moment-title"><?php echo esc_html($bmTitle); ?></span>
                                    </button>
                                    <button type="button" class="cnm-moment-del-btn" data-del-id="<?php echo esc_attr($bmId); ?>" aria-label="Remove moment at <?php echo esc_attr(gmdate('i:s', $bmTs)); ?>" title="Remove moment">✕</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Add to Plan Dialog Modal -->
                    <dialog id="cnm-dialog-add-plan" style="background: #111A2B; color: var(--text); border: 1px solid #2B3B52; border-radius: 14px; padding: 24px; width: min(480px, calc(100% - 32px)); box-shadow: 0 20px 60px rgba(0,0,0,0.8); z-index: 10000;">
                        <h2 style="font-size: 20px; margin: 0 0 10px 0; color: var(--gold);">Add Lesson to Plan</h2>
                        <p class="mini" style="margin: 0 0 16px 0; color: var(--muted);">Schedule a dedicated study block for &ldquo;<?php echo esc_html($lesson['title']); ?>&rdquo; into your Weekly Plan or Today.</p>
                        
                        <label for="cnm-plan-modal-date" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 5px;">Scheduled Date</label>
                        <input type="date" id="cnm-plan-modal-date" value="<?php echo esc_attr(wp_date('Y-m-d')); ?>" min="<?php echo esc_attr(wp_date('Y-m-d')); ?>" style="width: 100%; background: #070E1B; color: var(--text); border: 1px solid #2B3B52; border-radius: 6px; padding: 10px; margin-bottom: 14px; box-sizing: border-box;">

                        <label for="cnm-plan-modal-duration" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 5px;">Estimated Minutes</label>
                        <input type="number" id="cnm-plan-modal-duration" value="25" min="5" max="240" step="5" style="width: 100%; background: #070E1B; color: var(--text); border: 1px solid #2B3B52; border-radius: 6px; padding: 10px; margin-bottom: 14px; box-sizing: border-box;">

                        <label for="cnm-plan-modal-criterion" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 5px;">Done means... (Explicit Completion Condition)</label>
                        <textarea id="cnm-plan-modal-criterion" rows="2" style="width: 100%; background: #070E1B; color: var(--text); border: 1px solid #2B3B52; border-radius: 6px; padding: 10px; margin-bottom: 16px; box-sizing: border-box;"><?php echo $isReinforce ? 'Watch the walkthrough, then attempt every practice question yourself before any hint or solution' : 'Complete concept explanation and solve Checkpoint understanding check'; ?></textarea>

                        <div id="cnm-plan-modal-error" style="display: none; color: #f87171; font-size: 12px; margin-bottom: 12px;"></div>

                        <div style="display: flex; justify-content: flex-end; gap: 10px;">
                            <button type="button" id="cnm-btn-cancel-add-plan" class="btn text" style="color: var(--muted);">Cancel</button>
                            <button type="button" id="cnm-btn-confirm-add-plan" class="btn primary">Add to Plan &rarr;</button>
                        </div>
                    </dialog>

                    <!-- Playback Status Alerts -->
                    <div id="cnm-playback-status" role="status" aria-live="polite" class="mini" style="display: none; margin-top: 8px; color: #f0b36b;"></div>
                    <div id="cnm-duration-discrepancy-note" role="note" data-duration-mismatch="0" class="mini" style="display: none; margin-top: 6px; color: #9FB0C7; font-size: 12px; line-height: 1.45;"></div>
                    <?php if ($isReinforce && !empty($stream_url) && !empty($mediaPlaceholder)): ?>
                        <div id="cnm-reinforce-media-placeholder" role="note" style="margin-top: 8px; padding: 10px 12px; border: 1px dashed #f0b36b; border-radius: 8px; color: #f0b36b; font-size: 12px; line-height: 1.5;">
                            <strong>Placeholder clip:</strong> this site is still serving a local placeholder video, not the real animated problem-solving walkthrough. The real lecture has not been delivered yet.
                        </div>
                    <?php endif; ?>
                    <?php if (empty($stream_url)): ?>
                        <?php if ($isReinforce): ?>
                            <div id="cnm-reinforce-media-gap" role="note" style="margin-top: 8px; padding: 10px 12px; border: 1px dashed #f0b36b; border-radius: 8px; color: #f0b36b; font-size: 12px; line-height: 1.5;">
                                <strong>Content gap:</strong> the animated problem-solving lecture for this lesson has not been uploaded yet. You can still attempt the practice questions, but no walkthrough is available and progress cannot be recorded. A PDF is supplementary and does not replace the lecture.
                            </div>
                        <?php else: ?>
                            <div class="mini" style="margin-top: 8px; color: #f0b36b;">No video stream is configured for this lesson. Progress cannot be recorded.</div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Interaction & Connected Supplements Tabs Card -->
            <div class="card" id="cnm-lesson-supplements-card">
                <div class="tabs" id="cnm-lesson-tabs" role="tablist" style="display: flex; flex-wrap: wrap; gap: 6px;">
                    <button type="button" class="active" data-tab="key-idea" role="tab" aria-selected="true" id="tab-key-idea">Key idea</button>
                    <button type="button" data-tab="visuals" data-expect-published="<?php echo ($visualsStatus !== 'none') ? '1' : '0'; ?>" role="tab" aria-selected="false" id="tab-visuals">
                        Visuals <?php if (!empty($lessonVisuals)): ?><span class="tag gold" style="margin-left: 4px;"><?php echo count($lessonVisuals); ?></span><?php elseif ($visualsStatus === 'unavailable'): ?><span class="tag" style="margin-left: 4px; color: #f0b36b;">!</span><?php endif; ?>
                    </button>
                    <button type="button" data-tab="formula-chart" data-expect-published="<?php echo ($formulaChartStatus !== 'none') ? '1' : '0'; ?>" role="tab" aria-selected="false" id="tab-formula-chart">
                        Formula Chart <?php if ($lessonFormulaChart && !empty($lessonFormulaChart['entries'])): ?><span class="tag gold" style="margin-left: 4px;"><?php echo count($lessonFormulaChart['entries']); ?></span><?php endif; ?>
                    </button>
                    <button type="button" data-tab="handbook" data-expect-published="<?php echo ($handbookStatus !== 'none') ? '1' : '0'; ?>" role="tab" aria-selected="false" id="tab-handbook">
                        Handbook <?php if ($lessonHandbook && (!empty($lessonHandbook['sections']) || !empty($lessonHandbook['has_pdf']))): ?><span class="tag gold" style="margin-left: 4px;">●</span><?php elseif ($handbookStatus === 'unavailable'): ?><span class="tag" style="margin-left: 4px; color: #f0b36b;">!</span><?php endif; ?>
                    </button>
                    <button type="button" data-tab="notes" role="tab" aria-selected="false" id="tab-notes">My notes</button>
                    <?php if (!empty($exploration['spec'])): ?>
                        <button type="button" data-tab="explore" role="tab" aria-selected="false" id="tab-explore">Predict &amp; Explore</button>
                    <?php endif; ?>
                    <button type="button" data-tab="checkpoint" role="tab" aria-selected="false" id="tab-checkpoint"><?php echo $isReinforce ? 'Practice' : 'Checkpoint'; ?></button>
                </div>

                <!-- Tab Pane 1: Key Idea & Timestamped Lesson Outline -->
                <div class="cnm-tab-pane" id="pane-key-idea" role="tabpanel" aria-labelledby="tab-key-idea">
                    <h3 style="margin-top: 4px;"><?php echo esc_html($lesson['title']); ?></h3>
                    <?php
                    $lessonDescriptionHtml = !empty($lesson['description'])
                        ? $lesson['description']
                        : ($lesson['content_notes'] ?? '');
                    ?>
                    <?php if (!empty($lessonDescriptionHtml)): ?>
                        <div class="cnm-lesson-description" data-no-i18n="1" style="color: #BBC7D8; line-height: 1.7; margin: 12px 0 20px;">
                            <?php echo wp_kses_post($lessonDescriptionHtml); ?>
                        </div>
                    <?php endif; ?>

                    <div id="cnm-lesson-outline-section" style="background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 14px 16px; margin-bottom: 18px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 10px;">
                            <div class="eyebrow" style="color: #F2B84B; margin: 0;">Timestamped Lesson Outline</div>
                            <?php if (!empty($lessonOutlineItems)): ?>
                                <span class="mini" style="color: #9FB0C7;">Select a timestamp to jump directly to that concept segment</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($lessonOutlineItems)): ?>
                            <div id="cnm-lesson-outline-list" style="display: flex; flex-direction: column; gap: 8px;">
                                <?php foreach ($lessonOutlineItems as $oIdx => $oItem):
                                    $rawOSec = max(0, (int) ($oItem['timestamp_seconds'] ?? 0));
                                    $oSec = ($duration > 0) ? min($rawOSec, $duration) : $rawOSec;
                                    $oItemId = (string) ($oItem['id'] ?? ('out_' . ($oIdx + 1) . '_' . $oSec));
                                ?>
                                    <button type="button"
                                            class="cnm-outline-seek-btn"
                                            data-outline-id="<?php echo esc_attr($oItemId); ?>"
                                            data-raw-timestamp="<?php echo esc_attr($rawOSec); ?>"
                                            data-timestamp="<?php echo esc_attr($oSec); ?>">
                                        <span class="tag gold cnm-outline-time-badge" style="font-family: monospace; flex-shrink: 0;"><?php echo esc_html(gmdate('i:s', $oSec)); ?></span>
                                        <span style="display: flex; flex-direction: column; gap: 2px; min-width: 0;">
                                            <strong style="color: #F4F7FC; font-weight: 600;"><?php echo esc_html($oItem['title'] ?? ''); ?></strong>
                                            <?php if (!empty($oItem['summary'])): ?>
                                                <span class="mini" style="color: #BBC7D8;"><?php echo esc_html($oItem['summary']); ?></span>
                                            <?php endif; ?>
                                        </span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div id="cnm-outline-empty-state" data-outline-state="no_outline_published" class="mini" style="color: #BBC7D8; padding: 6px 0;">
                                No timestamped outline is published for this lesson yet.
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($lesson['resource_url'])): ?>
                        <div id="cnm-key-idea-pdf-card" style="background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 14px 18px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                            <div>
                                <small style="letter-spacing: 0.5px; text-transform: uppercase;"><?php echo $isReinforce ? 'Supplementary material (PDF)' : 'Protected Study Material (PDF)'; ?></small>
                                <div style="font-weight: 600; color: var(--text); margin-top: 2px; display: flex; align-items: center; gap: 6px;">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#F2B84B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                    <span><?php echo esc_html($lesson['resource_title'] ?: ($lesson['title'] . ' Notes')); ?></span>
                                </div>
                            </div>
                            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                <a href="<?php echo esc_url($lesson['resource_url'] . $previewSuffix); ?>" target="_blank" rel="noopener noreferrer" class="btn">
                                    View PDF ↗
                                </a>
                                <a href="<?php echo esc_url(add_query_arg('download', '1', $lesson['resource_url'] . $previewSuffix)); ?>" class="btn">
                                    Download PDF
                                </a>
                            </div>
                        </div>
                    <?php elseif ($pdfStatus === 'unavailable'): ?>
                        <div id="cnm-key-idea-pdf-unavailable" data-resource-state="unavailable" style="background: #070E1B; border: 1px solid rgba(242, 184, 75, 0.35); border-radius: 8px; padding: 12px 16px; margin-bottom: 20px; color: #BBC7D8;">
                            <strong style="color: #F2B84B;">Supplementary PDF unavailable:</strong> The printable PDF file for this lesson is currently unavailable.
                        </div>
                    <?php endif; ?>

                    <?php if ($productCode === 'RECONNECT'):
                        $undPayload = is_array($understanding ?? null) ? $understanding : [];
                        $undState = isset($undPayload['state']) && in_array($undPayload['state'], ['still_unclear', 'clear_to_me'], true)
                            ? (string) $undPayload['state']
                            : '';
                        $isParentReadOnly = !empty($isParentViewer);
                    ?>
                        <div id="cnm-lesson-understanding-card"
                             data-understanding-state="<?php echo esc_attr($undState); ?>"
                             style="background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 14px 16px; margin-bottom: 18px;">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;">
                                <div style="min-width: 0; flex: 1 1 240px;">
                                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                                        <span class="eyebrow" style="color: #F2B84B; margin: 0;">PERSONAL CONCEPT UNDERSTANDING</span>
                                        <span id="cnm-lesson-understanding-badge"
                                              class="tag <?php echo $undState === 'still_unclear' ? 'gold' : ''; ?>"
                                              data-state="<?php echo esc_attr($undState); ?>"
                                              style="<?php echo $undState === 'clear_to_me' ? 'border-color: rgba(16,185,129,0.5); color: #34D399;' : ''; ?>">
                                            <?php
                                            if ($undState === 'still_unclear') {
                                                echo 'Marked: Still unclear';
                                            } elseif ($undState === 'clear_to_me') {
                                                echo '✓ Marked: Clear to me';
                                            } else {
                                                echo 'Not marked yet';
                                            }
                                            ?>
                                        </span>
                                    </div>
                                    <p class="mini" style="margin: 0; color: #BBC7D8; line-height: 1.45;">
                                        Mark <strong style="color: #F4F7FC;">Still unclear</strong> to place this concept in <a href="<?php echo esc_url(site_url('/dashboard/courses/revisit?category=unclear')); ?>" style="color: #F2B84B; text-decoration: underline;">My Revisit List</a>, or <strong style="color: #F4F7FC;">Clear to me</strong> once it clicks. Personal self-report only — never alters check results, scores, or topic ratings.
                                    </p>
                                </div>
                                <?php if (!$isParentReadOnly): ?>
                                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                        <button type="button"
                                                id="cnm-btn-mark-still-unclear"
                                                class="btn <?php echo $undState === 'still_unclear' ? 'primary' : ''; ?>"
                                                aria-pressed="<?php echo $undState === 'still_unclear' ? 'true' : 'false'; ?>"
                                                style="min-height: 44px; display: inline-flex; align-items: center; gap: 6px;">
                                            Still unclear
                                        </button>
                                        <button type="button"
                                                id="cnm-btn-mark-clear-to-me"
                                                class="btn <?php echo $undState === 'clear_to_me' ? 'primary' : ''; ?>"
                                                aria-pressed="<?php echo $undState === 'clear_to_me' ? 'true' : 'false'; ?>"
                                                style="min-height: 44px; display: inline-flex; align-items: center; gap: 6px;">
                                            Clear to me
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div id="cnm-lesson-understanding-feedback"
                                 role="status"
                                 aria-live="polite"
                                 class="mini"
                                 style="display: none; margin-top: 10px; color: #BBC7D8;"></div>
                            <div id="cnm-lesson-understanding-recovery"
                                 style="display: none; margin-top: 10px; padding: 10px 12px; border-radius: 6px; background: rgba(242,184,75,0.08); border: 1px solid rgba(242,184,75,0.4);">
                                <div id="cnm-lesson-understanding-error-msg" class="mini" style="color: #F2B84B; margin-bottom: 8px;"></div>
                                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                    <button type="button" id="cnm-btn-retry-understanding" class="btn sm primary" style="min-height: 44px; min-width: 44px;">Retry update</button>
                                    <button type="button" id="cnm-btn-reconcile-understanding" class="btn sm" style="min-height: 44px; min-width: 44px;">Reconcile status</button>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div style="border-top: 1px solid var(--line); padding-top: 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
                        <div class="mini">
                            Duration: <strong style="color: var(--text);"><?php echo esc_html($durationLabel); ?></strong> · 
                            Threshold: <strong style="color: var(--text);"><?php echo esc_html($threshold); ?>%</strong>
                        </div>
                        <div>
                            <?php if ($isCompleted): ?>
                                <span class="tag gold" style="padding: 6px 14px;">✓ Lesson Completed</span>
                            <?php else: ?>
                                <button type="button" id="cnm-btn-complete-lesson" class="btn primary" style="opacity: <?php echo ($coveragePercent >= $threshold) ? '1' : '0.5'; ?>;" <?php echo ($coveragePercent < $threshold) ? 'disabled' : ''; ?>>
                                    Mark Lesson Completed
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Tab Pane: Concept Visuals / Image Viewer (Section 4) -->
                <div class="cnm-tab-pane" id="pane-visuals" role="tabpanel" aria-labelledby="tab-visuals" style="display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; border-bottom: 1px solid #2B3B52; padding-bottom: 12px;">
                        <div style="min-width: 0;">
                            <div class="eyebrow" style="margin-bottom: 4px;">CONCEPT VISUAL VIEWER</div>
                            <div class="mini" style="color: #BBC7D8;"><?php echo esc_html($lessonContextLine); ?></div>
                        </div>
                        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                            <button type="button" id="cnm-btn-save-visual" class="btn" style="display: <?php echo !empty($lessonVisuals) ? 'inline-flex' : 'none'; ?>;">Save visual</button>
                            <button type="button" id="cnm-btn-ask-visual" class="btn" style="display: <?php echo !empty($lessonVisuals) ? 'inline-flex' : 'none'; ?>;">Ask about this visual</button>
                            <span id="cnm-visual-save-status" class="mini" style="color: #F2B84B;"></span>
                            <button type="button" class="btn cnm-btn-refresh-supplement" data-resource="visuals">Refresh status</button>
                            <button type="button" id="cnm-btn-return-from-visual" class="btn primary">
                                Return to lesson
                            </button>
                        </div>
                    </div>

                    <!-- Live Resource Status Banner for Visuals -->
                    <div id="cnm-resource-live-state-visuals" class="cnm-resource-live-banner" data-resource-state="<?php echo empty($lessonVisuals) ? ($visualsStatus === 'unavailable' ? 'unavailable' : 'no_resource_published') : 'ready'; ?>" style="display: <?php echo (empty($lessonVisuals)) ? 'block' : 'none'; ?>; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 18px 16px; margin-bottom: 14px; text-align: center;">
                        <?php if ($visualsStatus === 'unavailable' && empty($lessonVisuals)): ?>
                            <strong style="display: block; color: #F2B84B; margin-bottom: 6px;">Concept visual is currently unavailable.</strong>
                            <p class="mini" style="margin: 0 0 10px 0; color: #BBC7D8;">A diagram was registered for this lesson, but its image file could not be loaded or verified.</p>
                            <button type="button" class="btn cnm-btn-refresh-supplement" data-resource="visuals">Retry loading visual</button>
                        <?php elseif (empty($lessonVisuals)): ?>
                            <strong style="display: block; color: #F4F7FC; margin-bottom: 6px;">No concept visual is published for this lesson yet.</strong>
                            <p class="mini" style="margin: 0; color: #BBC7D8;">Continue with the animated explanation or explore the Formula Chart and Handbook.</p>
                        <?php endif; ?>
                    </div>

                    <div id="cnm-visual-partial-unavailable" data-resource-state="<?php echo (!empty($unavailableVisuals) && !empty($lessonVisuals)) ? 'unavailable' : 'ready'; ?>" style="display: <?php echo (!empty($unavailableVisuals) && !empty($lessonVisuals)) ? 'block' : 'none'; ?>; background: rgba(242, 184, 75, 0.08); border: 1px solid rgba(242, 184, 75, 0.35); border-radius: 8px; padding: 10px 14px; margin-bottom: 12px; color: #BBC7D8;">
                        <?php if (!empty($unavailableVisuals) && !empty($lessonVisuals)): ?>
                            <strong style="color: #F2B84B;">Note:</strong> <?php echo count($unavailableVisuals); ?> additional diagram(s) registered for this lesson are currently unavailable.
                        <?php endif; ?>
                    </div>

                    <div id="cnm-visual-viewer-content" style="display: <?php echo empty($lessonVisuals) ? 'none' : 'block'; ?>;">
                        <?php
                        $firstVis = $lessonVisuals[0] ?? [
                            'id' => '',
                            'title' => $lesson['title'] ?? 'Concept Diagram',
                            'label' => 'Concept Diagram',
                            'url' => '',
                            'alt_text' => 'Concept visual diagram',
                            'caption' => '',
                        ];
                        $firstVisUrl = !empty($firstVis['url']) ? ($firstVis['url'] . $previewSuffix) : '';
                        ?>
                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 12px;">
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; min-width: 0;">
                                <span class="tag gold" id="cnm-visual-viewer-badge"><?php echo esc_html(($firstVis['label'] ?? 'Concept Diagram') ?: 'Concept Diagram'); ?></span>
                                <strong id="cnm-visual-viewer-title" class="cnm-section-heading"><?php echo esc_html(($firstVis['title'] ?? '') ?: $lesson['title']); ?></strong>
                            </div>
                            <div class="cnm-visual-toolbar" style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;" role="toolbar" aria-label="Diagram zoom and pan controls">
                                <button type="button" id="cnm-visual-zoom-out" class="btn" aria-label="Zoom out diagram">&minus;</button>
                                <span id="cnm-visual-zoom-readout" class="mini" style="min-width: 46px; text-align: center; font-weight: 700; color: #F4F7FC;">100%</span>
                                <button type="button" id="cnm-visual-zoom-in" class="btn" aria-label="Zoom in diagram">+</button>
                                <button type="button" id="cnm-visual-pan-left" class="btn" aria-label="Pan diagram left" title="Pan left">&larr;</button>
                                <button type="button" id="cnm-visual-pan-up" class="btn" aria-label="Pan diagram up" title="Pan up">&uarr;</button>
                                <button type="button" id="cnm-visual-pan-down" class="btn" aria-label="Pan diagram down" title="Pan down">&darr;</button>
                                <button type="button" id="cnm-visual-pan-right" class="btn" aria-label="Pan diagram right" title="Pan right">&rarr;</button>
                                <button type="button" id="cnm-visual-zoom-reset" class="btn" aria-label="Reset diagram zoom and pan">Reset</button>
                            </div>
                        </div>

                        <div id="cnm-visual-selector-list" style="display: <?php echo count($lessonVisuals) > 1 ? 'flex' : 'none'; ?>; gap: 8px; flex-wrap: wrap; margin-bottom: 12px;">
                            <?php foreach ($lessonVisuals as $vIdx => $vis): ?>
                                <button type="button" class="btn <?php echo $vIdx === 0 ? 'primary' : ''; ?> cnm-visual-select-btn"
                                    data-visual-id="<?php echo esc_attr($vis['id'] ?? ('vis_' . $vIdx)); ?>"
                                    data-url="<?php echo esc_url(($vis['url'] ?? '') . $previewSuffix); ?>"
                                    data-title="<?php echo esc_attr($vis['title'] ?? ''); ?>"
                                    data-label="<?php echo esc_attr($vis['label'] ?? 'Concept Diagram'); ?>"
                                    data-alt="<?php echo esc_attr($vis['alt_text'] ?? $vis['title'] ?? 'Concept diagram'); ?>"
                                    data-caption="<?php echo esc_attr($vis['caption'] ?? ''); ?>">
                                    <?php echo esc_html(($vis['title'] ?? '') ?: ('Diagram #' . ($vIdx + 1))); ?>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <div id="cnm-visual-stage" tabindex="0" role="region" aria-label="Interactive concept diagram stage (use arrow keys or toolbar buttons to pan, + or - to zoom, 0 to reset)" style="background: #070E1B; border: 1px solid #2B3B52; border-radius: 10px; overflow: hidden; min-height: 280px; display: flex; align-items: center; justify-content: center; padding: 14px; position: relative; cursor: grab; touch-action: none;">
                            <img id="cnm-visual-stage-img"
                                src="<?php echo esc_url($firstVisUrl); ?>"
                                alt="<?php echo esc_attr($firstVis['alt_text'] ?: $firstVis['title'] ?: 'Concept visual diagram'); ?>"
                                style="max-width: 100%; max-height: 420px; width: auto; height: auto; transform-origin: center center; transition: transform 0.12s ease-out; user-select: none;"
                            >
                            <div id="cnm-visual-error-state" data-resource-state="unavailable" style="display: none; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 20px;">
                                <strong style="color: #F2B84B; margin-bottom: 6px;">Diagram could not be loaded.</strong>
                                <p class="mini" style="margin: 0 0 10px 0; color: #BBC7D8;">This concept visual is currently unavailable or failed validation.</p>
                                <button type="button" id="cnm-btn-retry-visual-img" class="btn">Retry diagram</button>
                            </div>
                        </div>
                        <div style="background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 12px 14px; margin-top: 10px;">
                            <div id="cnm-visual-viewer-caption" class="cnm-visual-viewer-caption">
                                <?php echo esc_html($firstVis['caption'] ?: ($firstVis['title'] ?? '')); ?>
                            </div>
                            <div id="cnm-visual-viewer-alt" class="mini" style="color: #BBC7D8;">
                                <strong>Accessible description:</strong> <span id="cnm-visual-viewer-alt-text"><?php echo esc_html($firstVis['alt_text'] ?: $firstVis['title'] ?: 'Concept diagram'); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab Pane: Formula Chart (Section 4) -->
                <div class="cnm-tab-pane" id="pane-formula-chart" role="tabpanel" aria-labelledby="tab-formula-chart" style="display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; border-bottom: 1px solid #2B3B52; padding-bottom: 12px;">
                        <div style="min-width: 0;">
                            <div class="eyebrow" style="margin-bottom: 4px;">FORMULA RESOURCE VIEWER</div>
                            <div class="mini" style="color: #BBC7D8;"><?php echo esc_html($lessonContextLine); ?></div>
                        </div>
                        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                            <button type="button" class="btn cnm-btn-refresh-supplement" data-resource="formula-chart">Refresh status</button>
                            <button type="button" id="cnm-btn-return-from-formula" class="btn primary">
                                Return to lesson
                            </button>
                        </div>
                    </div>

                    <!-- Live Resource Status Banner for Formula Chart -->
                    <div id="cnm-resource-live-state-formula-chart" class="cnm-resource-live-banner" data-resource-state="<?php echo (!$lessonFormulaChart || empty($lessonFormulaChart['entries'])) ? 'no_resource_published' : 'ready'; ?>" style="display: <?php echo (!$lessonFormulaChart || empty($lessonFormulaChart['entries'])) ? 'block' : 'none'; ?>; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 18px 16px; margin-bottom: 14px; text-align: center;">
                        <strong style="display: block; color: #F4F7FC; margin-bottom: 6px;">No formula chart is published for this lesson yet.</strong>
                        <p class="mini" style="margin: 0; color: #BBC7D8;">A structured formula reference has not been published for this concept lesson yet.</p>
                    </div>

                    <div id="cnm-formula-viewer-content" style="display: <?php echo (!$lessonFormulaChart || empty($lessonFormulaChart['entries'])) ? 'none' : 'block'; ?>;">
                        <div style="margin-bottom: 14px;">
                            <h3 id="cnm-formula-chart-title" style="margin: 0 0 6px 0;"><?php echo esc_html($lessonFormulaChart['title'] ?? 'Formula Chart'); ?></h3>
                            <div id="cnm-formula-chart-overview" class="cnm-formula-chart-overview" style="display: <?php echo !empty($lessonFormulaChart['overview']) ? 'block' : 'none'; ?>;">
                                <?php if (!empty($lessonFormulaChart['overview'])): ?>
                                    <strong style="color: #F2B84B;">Axis &amp; Reference Conditions:</strong> <span id="cnm-formula-chart-overview-text"><?php echo esc_html($lessonFormulaChart['overview']); ?></span>
                                <?php else: ?>
                                    <strong style="color: #F2B84B;">Axis &amp; Reference Conditions:</strong> <span id="cnm-formula-chart-overview-text"></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div id="cnm-formula-entries-list" data-no-i18n="1" style="display: flex; flex-direction: column; gap: 14px;">
                            <?php foreach (($lessonFormulaChart['entries'] ?? []) as $fIdx => $fEntry):
                                $fName = (string) ($fEntry['name'] ?? 'Relation');
                                $fExpr = (string) ($fEntry['expression'] ?? '');
                                $fUnits = (string) ($fEntry['units'] ?? '');
                                $fCond = (string) ($fEntry['conditions'] ?? '');
                                $fId = !empty($fEntry['id']) ? (string) $fEntry['id'] : ('formula_' . $fIdx);
                                $fAccessible = (string) ($fEntry['accessible_text'] ?? ($fName . ': ' . $fExpr . ($fUnits !== '' ? ' (SI Unit: ' . $fUnits . ')' : '')));
                            ?>
                                <div class="cnm-formula-entry-card" id="formula-card-<?php echo esc_attr($fId); ?>" data-formula-id="<?php echo esc_attr($fId); ?>" data-formula-name="<?php echo esc_attr($fName); ?>" data-formula-expr="<?php echo esc_attr($fExpr); ?>" style="background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 14px 16px; min-width: 0; scroll-margin-top: 90px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 8px;">
                                        <strong class="cnm-formula-entry-name"><?php echo esc_html($fName); ?></strong>
                                        <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                            <?php if ($fUnits !== ''): ?>
                                                <span class="tag gold">SI Unit: <?php echo esc_html($fUnits); ?></span>
                                            <?php endif; ?>
                                            <?php if (!$isParentReadOnly): ?>
                                                <button type="button" class="btn cnm-btn-queue-formula-recall" data-formula-id="<?php echo esc_attr($fId); ?>" data-formula-name="<?php echo esc_attr($fName); ?>" data-formula-expr="<?php echo esc_attr($fExpr); ?>" data-formula-units="<?php echo esc_attr($fUnits); ?>" data-formula-cond="<?php echo esc_attr($fCond); ?>">🧠 Queue Recall</button>
                                            <?php endif; ?>
                                            <button type="button" class="btn cnm-btn-save-formula" data-formula-id="<?php echo esc_attr($fId); ?>" data-formula-name="<?php echo esc_attr($fName); ?>" data-formula-expr="<?php echo esc_attr($fExpr); ?>">Save formula</button>
                                            <button type="button" class="btn cnm-btn-ask-formula" data-formula-id="<?php echo esc_attr($fId); ?>" data-formula-name="<?php echo esc_attr($fName); ?>" data-formula-expr="<?php echo esc_attr($fExpr); ?>">Ask about this formula</button>
                                        </div>
                                    </div>
                                    <div class="cnm-formula-expression-box" role="math" aria-label="<?php echo esc_attr($fAccessible); ?>">
                                        <?php echo esc_html($fExpr); ?>
                                    </div>
                                    <?php if ($fCond !== ''): ?>
                                        <p class="mini" style="margin: 0 0 10px 0; color: #BBC7D8;"><strong>Validity / Axis Condition:</strong> <?php echo esc_html($fCond); ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($fEntry['symbols']) && is_array($fEntry['symbols'])): ?>
                                        <div class="cnm-formula-symbols-wrap" style="overflow-x: auto; max-width: 100%;">
                                            <table class="cnm-formula-symbols-table">
                                                <thead>
                                                    <tr>
                                                        <th>Symbol</th>
                                                        <th>Physical Meaning</th>
                                                        <th>Unit</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($fEntry['symbols'] as $sym): ?>
                                                        <tr>
                                                            <td class="cnm-formula-sym-cell"><?php echo esc_html($sym['symbol'] ?? ''); ?></td>
                                                            <td class="cnm-formula-meaning-cell"><?php echo esc_html($sym['meaning'] ?? ''); ?></td>
                                                            <td class="cnm-formula-unit-cell"><?php echo esc_html($sym['unit'] ?? ''); ?></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Tab Pane: Handbook View (Section 4) -->
                <div class="cnm-tab-pane" id="pane-handbook" role="tabpanel" aria-labelledby="tab-handbook" style="display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; border-bottom: 1px solid #2B3B52; padding-bottom: 12px;">
                        <div style="min-width: 0; flex: 1 1 220px;">
                            <div class="eyebrow" style="margin-bottom: 4px;">CONCEPT HANDBOOK READER</div>
                            <h3 id="cnm-handbook-reader-title" style="margin: 0 0 4px 0;"><?php echo esc_html($lessonHandbook['title'] ?? ($lesson['title'] . ' Handbook')); ?></h3>
                            <div class="mini" style="color: #BBC7D8;"><?php echo esc_html($lessonContextLine); ?></div>
                            <p id="cnm-handbook-reader-summary" class="mini" style="display: <?php echo !empty($lessonHandbook['summary']) ? 'block' : 'none'; ?>; margin: 4px 0 0 0; color: #9FB0C7;"><?php echo esc_html($lessonHandbook['summary'] ?? ''); ?></p>
                        </div>
                        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                            <div role="group" aria-label="Handbook text size" style="display: inline-flex; gap: 4px;">
                                <button type="button" class="btn cnm-hb-fontsize-btn" data-size="15px" aria-label="Decrease handbook text size">A-</button>
                                <button type="button" class="btn primary cnm-hb-fontsize-btn" data-size="16px" aria-label="Default handbook text size">A</button>
                                <button type="button" class="btn cnm-hb-fontsize-btn" data-size="18px" aria-label="Increase handbook text size">A+</button>
                            </div>
                            <?php
                            $hbPdfDownloadUrl = !empty($lessonHandbook['pdf_download_url'])
                                ? ($lessonHandbook['pdf_download_url'] . ($isAdminPreview ? '&preview=1' : ''))
                                : (!empty($lessonHandbook['pdf_url']) ? add_query_arg('download', '1', $lessonHandbook['pdf_url'] . $previewSuffix) : '');
                            ?>
                            <a href="<?php echo esc_url($hbPdfDownloadUrl ?: '#'); ?>" id="cnm-handbook-pdf-link" class="btn" style="display: <?php echo (!empty($lessonHandbook['has_pdf']) && $hbPdfDownloadUrl !== '') ? 'inline-flex' : 'none'; ?>; gap: 6px;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#F2B84B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                <span>Download PDF</span>
                            </a>
                            <button type="button" class="btn cnm-btn-refresh-supplement" data-resource="handbook">Refresh status</button>
                            <button type="button" id="cnm-btn-return-from-handbook" class="btn primary">
                                Return to lesson
                            </button>
                        </div>
                    </div>

                    <div id="cnm-handbook-pdf-unavailable-notice" data-resource-state="<?php echo (($lessonHandbook['pdf_status'] ?? $pdfStatus) === 'unavailable') ? 'unavailable' : 'ready'; ?>" style="display: <?php echo (($lessonHandbook['pdf_status'] ?? $pdfStatus) === 'unavailable') ? 'block' : 'none'; ?>; background: rgba(242, 184, 75, 0.08); border: 1px solid rgba(242, 184, 75, 0.35); border-radius: 8px; padding: 10px 14px; margin-bottom: 14px; color: #BBC7D8;">
                        <strong style="color: #F2B84B;">Printable PDF unavailable:</strong> The optional PDF file for this Handbook is currently unavailable on disk. The complete flowing Handbook remains available below.
                    </div>

                    <!-- Section Status Notice (shown when a remembered or linked section was renamed or unpublished/removed) -->
                    <div id="cnm-handbook-section-notice" role="status" aria-live="polite" style="display: none; background: rgba(56, 189, 248, 0.1); border: 1px solid rgba(56, 189, 248, 0.35); border-radius: 8px; padding: 10px 14px; margin-bottom: 14px; color: #F4F7FC;"></div>

                    <!-- Live Resource Status Banner for Handbook -->
                    <?php
                    $hbHasSections = !empty($lessonHandbook['sections']) && is_array($lessonHandbook['sections']);
                    $hbHasPdf = !empty($lessonHandbook['has_pdf']);
                    $hbInitialState = ($hbHasSections || $hbHasPdf) ? 'ready' : ($handbookStatus === 'unavailable' ? 'unavailable' : 'no_resource_published');
                    ?>
                    <div id="cnm-resource-live-state-handbook" class="cnm-resource-live-banner" data-resource-state="<?php echo esc_attr($hbInitialState); ?>" style="display: <?php echo ($hbInitialState === 'ready') ? 'none' : 'block'; ?>; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 18px 16px; margin-bottom: 14px; text-align: center;">
                        <?php if ($hbInitialState === 'unavailable'): ?>
                            <strong style="display: block; color: #F2B84B; margin-bottom: 6px;">Concept Handbook is currently unavailable.</strong>
                            <p class="mini" style="margin: 0 0 10px 0; color: #BBC7D8;">A supplement was registered for this lesson, but its file could not be loaded.</p>
                            <button type="button" class="btn cnm-btn-refresh-supplement" data-resource="handbook">Retry loading Handbook</button>
                        <?php else: ?>
                            <strong style="display: block; color: #F4F7FC; margin-bottom: 6px;">No Handbook is published for this lesson yet.</strong>
                            <p class="mini" style="margin: 0; color: #BBC7D8;">A structured concept handbook has not been published for this lesson yet.</p>
                        <?php endif; ?>
                    </div>

                    <?php
                    $hbSections = $hbHasSections ? $lessonHandbook['sections'] : [];
                    ?>
                    <div id="cnm-handbook-reader-content" style="display: <?php echo ($hbHasSections || $hbHasPdf) ? 'block' : 'none'; ?>;">
                        <div id="cnm-handbook-sections-wrap" style="display: <?php echo !empty($hbSections) ? 'block' : 'none'; ?>;">
                            <!-- In-Handbook Search & Table of Contents -->
                            <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 14px; flex-wrap: wrap;">
                                <input type="search" id="cnm-handbook-search-input" placeholder="Search within handbook..." aria-label="Search within handbook">
                                <span id="cnm-handbook-search-count" class="mini" style="color: #F2B84B;"></span>
                            </div>

                            <details id="cnm-handbook-toc-details" style="background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 10px 14px; margin-bottom: 14px;" open>
                                <summary class="cnm-handbook-toc-summary">
                                    <span>Handbook Contents (<span id="cnm-handbook-toc-count"><?php echo count($hbSections); ?></span> sections)</span>
                                    <span class="mini" style="color: #9FB0C7; font-weight: 500;">Toggle contents ▾</span>
                                </summary>
                                <nav id="cnm-handbook-toc-nav" aria-label="Handbook sections" style="display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px;">
                                    <?php foreach ($hbSections as $sIdx => $hbSec):
                                        $secId = (string) ($hbSec['id'] ?? ('sec_' . ($sIdx + 1)));
                                        $secTitle = (string) ($hbSec['title'] ?? ('Section ' . ($sIdx + 1)));
                                        $cleanSecTitle = (string) preg_replace('/^\d+\.\s*/', '', $secTitle);
                                    ?>
                                        <a href="#hb-section-<?php echo esc_attr($secId); ?>"
                                           class="btn cnm-hb-toc-link"
                                           data-sec-idx="<?php echo esc_attr($sIdx); ?>"
                                           data-section-id="<?php echo esc_attr($secId); ?>"
                                           data-section-title="<?php echo esc_attr($secTitle); ?>">
                                            <?php echo esc_html(($sIdx + 1) . '. ' . $cleanSecTitle); ?>
                                        </a>
                                    <?php endforeach; ?>
                                </nav>
                            </details>

                            <div id="cnm-handbook-no-matches" data-search-state="no_results" style="display: none; text-align: center; padding: 22px 16px; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; margin-bottom: 14px;">
                                <strong style="display: block; color: #F4F7FC; margin-bottom: 4px;">No handbook sections match your search.</strong>
                                <p class="mini" style="margin: 0 0 12px 0; color: #BBC7D8;">Try a different concept term, symbol, or clear your search filter.</p>
                                <div style="display: flex; gap: 8px; justify-content: center; flex-wrap: wrap;">
                                    <button type="button" id="cnm-btn-clear-handbook-search" class="btn primary">Clear search</button>
                                    <button type="button" id="cnm-btn-edit-handbook-search" class="btn">Edit search</button>
                                </div>
                            </div>

                            <div id="cnm-handbook-article-body" data-no-i18n="1">
                                <?php foreach ($hbSections as $sIdx => $hbSec):
                                    $secId = (string) ($hbSec['id'] ?? ('sec_' . ($sIdx + 1)));
                                    $secTitle = (string) ($hbSec['title'] ?? ('Section ' . ($sIdx + 1)));
                                    $cleanSecTitle = (string) preg_replace('/^\d+\.\s*/', '', $secTitle);
                                    $rawSecContent = (string) ($hbSec['content'] ?? '');
                                    $renderedSecHtml = !empty($hbSec['rendered_html'])
                                        ? (string) $hbSec['rendered_html']
                                        : wp_kses_post(nl2br(esc_html($rawSecContent)));
                                    $plainSearchText = strtolower($secTitle . ' ' . wp_strip_all_tags($rawSecContent) . ' ' . ($hbSec['formula_note'] ?? '') . ' ' . ($hbSec['key_takeaway'] ?? ''));
                                ?>
                                    <article id="hb-section-<?php echo esc_attr($secId); ?>"
                                             class="cnm-handbook-section-card"
                                             data-sec-idx="<?php echo esc_attr($sIdx); ?>"
                                             data-section-id="<?php echo esc_attr($secId); ?>"
                                             data-section-title="<?php echo esc_attr($secTitle); ?>"
                                             data-search-text="<?php echo esc_attr($plainSearchText); ?>"
                                             style="background: #070E1B; border: 1px solid #2B3B52; border-radius: 10px; padding: 18px; scroll-margin-top: 90px;">
                                        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap; margin-bottom: 10px;">
                                            <h4 class="cnm-handbook-section-heading">
                                                <span><?php echo esc_html(($sIdx + 1) . '. ' . $cleanSecTitle); ?></span>
                                                <a href="#hb-section-<?php echo esc_attr($secId); ?>"
                                                   class="cnm-hb-section-anchor-link mini"
                                                   data-section-id="<?php echo esc_attr($secId); ?>"
                                                   data-section-title="<?php echo esc_attr($secTitle); ?>"
                                                   aria-label="Direct link to section <?php echo esc_attr($secTitle); ?>"
                                                   style="color: #F2B84B; text-decoration: none; font-weight: 600;">#</a>
                                            </h4>
                                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                                <button type="button" class="btn cnm-btn-save-hb-section" data-section-id="<?php echo esc_attr($secId); ?>" data-section-title="<?php echo esc_attr($secTitle); ?>">Save section</button>
                                                <button type="button" class="btn cnm-btn-ask-hb-section" data-section-id="<?php echo esc_attr($secId); ?>" data-section-title="<?php echo esc_attr($secTitle); ?>">Ask doubt</button>
                                            </div>
                                        </div>
                                        <div class="cnm-hb-section-content" style="color: #BBC7D8; margin-bottom: 10px; overflow-x: auto;">
                                            <?php echo $renderedSecHtml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized via CourseRepository::renderSafeHandbookHtml ?>
                                        </div>
                                        <?php if (!empty($hbSec['formula_note'])): ?>
                                            <div class="cnm-hb-formula-note">
                                                <?php echo esc_html($hbSec['formula_note']); ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($hbSec['key_takeaway'])): ?>
                                            <div class="cnm-hb-key-takeaway">
                                                <strong>Key Takeaway:</strong> <?php echo esc_html($hbSec['key_takeaway']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>

                            <!-- Previous / Next Section Navigation -->
                            <div id="cnm-handbook-prev-next-nav" style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 16px; padding-top: 14px; border-top: 1px solid #2B3B52;">
                                <button type="button" id="cnm-hb-prev-section" class="btn" disabled>
                                    &larr; Previous section
                                </button>
                                <span id="cnm-hb-active-section-indicator" class="mini" style="color: #BBC7D8;">
                                    <?php if (!empty($hbSections)): ?>
                                        Section 1 of <?php echo count($hbSections); ?>: <strong style="color: #F4F7FC;"><?php echo esc_html($hbSections[0]['title'] ?? 'Section 1'); ?></strong>
                                    <?php endif; ?>
                                </span>
                                <button type="button" id="cnm-hb-next-section" class="btn" <?php echo count($hbSections) <= 1 ? 'disabled' : ''; ?>>
                                    Next section &rarr;
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab Pane 2: My Notes -->
                <div class="cnm-tab-pane" id="pane-notes" role="tabpanel" aria-labelledby="tab-notes" style="display: none;">
                    <?php if (empty($isParentViewer)): ?>
                        <label for="cnm-student-note" style="display: block; margin-bottom: 8px; font-weight: 600; color: var(--text);">A note for your next revision</label>
                        <textarea id="cnm-student-note" rows="5" placeholder="Record your key takeaways, formula variations, or questions to revisit..."><?php echo esc_textarea($savedNote ?? ''); ?></textarea>
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <span id="cnm-note-status" class="mini"></span>
                            <button type="button" id="cnm-btn-save-note" class="btn primary">Save note</button>
                        </div>
                    <?php else: ?>
                        <p class="mini" id="cnm-parent-private-note-notice" style="margin: 8px 0; color: var(--muted);">
                            Private lesson notes are visible only to the student.
                        </p>
                    <?php endif; ?>
                </div>

                <!-- Tab Pane 3: Checkpoint Diagnostic -->
                <?php
                $chk = $checkpoint ?? null;
                $chkAttempt = $chk['active_attempt'] ?? null;
                $firstAttemptSum = $chk['first_attempt_summary'] ?? null;
                $isChkCompleted = !empty($chkAttempt) && ($chkAttempt['status'] ?? '') === 'completed';
                $savedAnswers = !empty($chkAttempt['saved_answers']) && is_array($chkAttempt['saved_answers']) ? $chkAttempt['saved_answers'] : [];
                $detailedResults = !empty($chkAttempt['detailed_results']) && is_array($chkAttempt['detailed_results']) ? $chkAttempt['detailed_results'] : [];

                $expSpec = !empty($exploration['spec']) ? $exploration['spec'] : null;
                $expState = !empty($exploration['state']) ? $exploration['state'] : null;
                $isPredictionLocked = !empty($expState['prediction_locked']);
                $isOutcomeWithheld = !empty($expState['outcome_withheld']) || !$isPredictionLocked;
                $hasExplanation = !empty($expState['student_explanation']);
                $isKeyPointsRevealed = !empty($expState['key_points_revealed']);
                $isReflectionDone = !empty($expState['comparison_choice']) || !empty($expState['reflection_skipped']);
                $isExplainUnlocked = !empty($expState['explain_unlocked'])
                    || in_array((string) ($expState['step'] ?? ''), ['explain', 'completed'], true)
                    || $hasExplanation
                    || $isKeyPointsRevealed
                    || $isReflectionDone;
                $currentR = isset($expState['distance_r']) ? (float) $expState['distance_r'] : 0.50;
                $currentI = (!$isOutcomeWithheld && isset($expState['computed_i']) && $expState['computed_i'] !== null)
                    ? (float) $expState['computed_i']
                    : null;
                ?>

                <!-- Tab Pane: Predict & Explore (Physics Simulation & Reflection) -->
                <?php if ($expSpec): ?>
                <div class="cnm-tab-pane" id="pane-explore" role="tabpanel" aria-labelledby="tab-explore" style="display: none;">
                        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--line); padding-bottom: 14px; margin-bottom: 18px; flex-wrap: wrap; gap: 10px;">
                            <div>
                                <div class="eyebrow" style="color: #F2B84B; margin: 0 0 4px 0;">Predict &rarr; Explore &rarr; Explain</div>
                                <h3 style="margin: 0;"><?php echo esc_html($expSpec['title'] ?? 'Predict & Explore: Moment of Inertia of Point Masses'); ?></h3>
                                <p class="mini" style="margin: 4px 0 0; color: #BBC7D8;">Active physics modeling &middot; Commit your prediction before running the simulation.</p>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <span class="tag gold" id="cnm-explore-status-badge">
                                    <?php echo $isReflectionDone ? 'Completed' : ($isKeyPointsRevealed ? 'Comparing' : ($isExplainUnlocked ? 'Explaining' : ($isPredictionLocked ? 'Exploring' : 'Predict'))); ?>
                                </span>
                            </div>
                        </div>

                        <div id="cnm-explore-status-msg" role="status" aria-live="polite" style="display: none; padding: 10px 14px; border-radius: 6px; font-size: 13px; margin-bottom: 16px; overflow-wrap: anywhere; word-break: break-word;"></div>
                        <div id="cnm-explore-retry-bar" style="display: none; margin-bottom: 16px;">
                            <button type="button" id="cnm-btn-retry-explore-op" class="btn" style="min-height: 44px; min-width: 44px; padding: 8px 16px; background: #eab308; color: #000; font-weight: 600;">
                                ↻ Retry Preserved Submission
                            </button>
                        </div>

                        <!-- Step 1: Predict -->
                        <div class="card" id="cnm-card-predict" style="background: #070E1B; border: 1px solid var(--line); margin-bottom: 18px; padding: 18px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                                <div style="font-weight: 700; color: #F4F7FC; font-size: 15px; display: flex; align-items: center; gap: 8px;">
                                    <span style="background: rgba(242,184,75,0.2); color: #F2B84B; width: 24px; height: 24px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 12px;">1</span>
                                    Step 1: Predict Physical Behavior
                                </div>
                                <span id="cnm-predict-lock-indicator" class="tag <?php echo $isPredictionLocked ? 'gold' : ''; ?>" style="font-size: 11px;">
                                    <?php echo $isPredictionLocked ? 'Locked in' : 'Choice required'; ?>
                                </span>
                            </div>

                            <p style="font-size: 14px; color: #F4F7FC; line-height: 1.6; margin-bottom: 14px;">
                                <?php echo esc_html($expSpec['prediction_prompt'] ?? 'If the distance r of two 1 kg point masses from the rotation axis is doubled from 0.50 m to 1.00 m, how will the total moment of inertia I change?'); ?>
                            </p>

                            <div id="cnm-predict-options-list" style="display: flex; flex-direction: column; gap: 10px; margin-bottom: 16px;">
                                <?php foreach (($expSpec['prediction_options'] ?? []) as $opt): 
                                    $optId = $opt['id'];
                                    $isSel = ($expState['prediction_choice'] ?? '') === $optId;
                                ?>
                                    <label class="answer <?php echo $isSel ? 'selected' : ''; ?>" style="display: flex; align-items: center; gap: 12px; min-height: 44px; padding: 10px 14px; border: 1px solid <?php echo $isSel ? '#F2B84B' : '#2B3B52'; ?>; border-radius: 8px; background: <?php echo $isSel ? 'rgba(242,184,75,0.08)' : '#111A2B'; ?>; cursor: <?php echo $isPredictionLocked ? 'default' : 'pointer'; ?>;">
                                        <input type="radio" name="cnm_predict_choice" value="<?php echo esc_attr($optId); ?>" <?php echo $isSel ? 'checked' : ''; ?> <?php echo $isPredictionLocked ? 'disabled' : ''; ?> style="accent-color: #F2B84B; cursor: pointer;">
                                        <strong style="color: #F2B84B; font-size: 14px; min-width: 18px;"><?php echo esc_html($optId); ?>.</strong>
                                        <span style="color: #F4F7FC; font-size: 13.5px;"><?php echo esc_html($opt['text']); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>

                            <?php if (!$isPredictionLocked): ?>
                                <button type="button" id="cnm-btn-lock-prediction" class="btn primary" style="min-height: 44px; min-width: 44px; padding: 10px 18px; font-weight: 600;">
                                    Lock in Prediction &amp; Unlock Model &rarr;
                                </button>
                            <?php else: ?>
                                <div id="cnm-prediction-locked-banner" style="background: rgba(16,185,129,0.12); border: 1px solid rgba(16,185,129,0.3); border-radius: 6px; padding: 10px 14px; color: #34d399; font-size: 13px;">
                                    ✓ Your prediction (Option <strong><?php echo esc_html($expState['prediction_choice'] ?? ''); ?></strong>) is locked in. The simulation model is unlocked below.
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Step 2: Explore -->
                        <div class="card" id="cnm-card-explore" <?php echo $isPredictionLocked ? '' : 'inert aria-disabled="true"'; ?> style="background: #070E1B; border: 1px solid var(--line); margin-bottom: 18px; padding: 18px; <?php echo $isPredictionLocked ? '' : 'opacity: 0.5; pointer-events: none;'; ?>">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                                <div style="font-weight: 700; color: #F4F7FC; font-size: 15px; display: flex; align-items: center; gap: 8px;">
                                    <span style="background: rgba(56,189,248,0.2); color: #38BDF8; width: 24px; height: 24px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 12px;">2</span>
                                    Step 2: Explore the Physical Model
                                </div>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <button type="button" id="cnm-btn-reset-explore" class="btn sm" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> style="min-height: 44px; min-width: 44px; background: #111A2B; border: 1px solid #2B3B52; color: #BBC7D8; font-size: 12px; padding: 8px 14px;" title="Reset r to 0.50m (preserves prediction)">
                                        ↺ Reset Model (r = 0.50 m)
                                    </button>
                                </div>
                            </div>

                            <div style="background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; padding: 12px 16px; margin-bottom: 16px;">
                                <div class="eyebrow" style="color: #38BDF8; margin: 0 0 6px 0; font-size: 11px;">Quantities Held Constant</div>
                                <ul style="margin: 0; padding-left: 20px; font-size: 13px; color: #BBC7D8; line-height: 1.6;">
                                    <?php foreach (($expSpec['quantities_held_constant'] ?? []) as $qhc): ?>
                                        <li><?php echo esc_html($qhc); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>

                            <div style="background: #0B111D; border: 1px solid #2B3B52; border-radius: 8px; padding: 16px; margin-bottom: 16px; text-align: center;">
                                <svg id="cnm-explore-svg" viewBox="0 0 600 180" style="width: 100%; max-width: 600px; height: auto; display: block; margin: 0 auto;" aria-label="Rotational axis and two symmetrical point masses on a rod">
                                    <line x1="50" y1="90" x2="550" y2="90" stroke="#334155" stroke-width="4" stroke-linecap="round" />
                                    <line x1="300" y1="15" x2="300" y2="165" stroke="#F2B84B" stroke-width="2.5" stroke-dasharray="6,4" />
                                    <text x="300" y="12" fill="#F2B84B" font-size="11" font-weight="700" text-anchor="middle">Axis Ω (x = 0)</text>
                                    
                                    <circle id="cnm-svg-m1" cx="<?php echo 300 - ($currentR * 120); ?>" cy="90" r="16" fill="#38BDF8" stroke="#0284C7" stroke-width="3" />
                                    <text id="cnm-svg-m1-text" x="<?php echo 300 - ($currentR * 120); ?>" y="125" fill="#38BDF8" font-size="12" font-weight="600" text-anchor="middle">m₁ = 1.00 kg</text>
                                    
                                    <circle id="cnm-svg-m2" cx="<?php echo 300 + ($currentR * 120); ?>" cy="90" r="16" fill="#38BDF8" stroke="#0284C7" stroke-width="3" />
                                    <text id="cnm-svg-m2-text" x="<?php echo 300 + ($currentR * 120); ?>" y="125" fill="#38BDF8" font-size="12" font-weight="600" text-anchor="middle">m₂ = 1.00 kg</text>

                                    <line id="cnm-svg-dist-line" x1="<?php echo 300 - ($currentR * 120); ?>" y1="50" x2="<?php echo 300 + ($currentR * 120); ?>" y2="50" stroke="#94A3B8" stroke-width="1.5" stroke-dasharray="2,2" />
                                    <text id="cnm-svg-dist-text" x="300" y="44" fill="#F4F7FC" font-size="12" font-weight="700" text-anchor="middle">r = <?php echo number_format($currentR, 2); ?> m (each side)</text>
                                </svg>
                            </div>

                            <div style="background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; padding: 16px; margin-bottom: 16px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; flex-wrap: wrap; gap: 8px;">
                                    <label for="cnm-explore-r-slider" style="font-weight: 600; color: #F4F7FC; font-size: 13.5px;">
                                        Adjust Distance <span style="color: #38BDF8;">r</span> from rotation axis:
                                    </label>
                                    <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                        <button type="button" id="cnm-btn-step-dec" class="btn sm" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> style="padding: 8px 14px; font-weight: 700; min-height: 44px; min-width: 44px;" title="Decrease distance by 0.05m">-</button>
                                        <button type="button" id="cnm-btn-step-inc" class="btn sm" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> style="padding: 8px 14px; font-weight: 700; min-height: 44px; min-width: 44px;" title="Increase distance by 0.05m">+</button>
                                        <button type="button" id="cnm-btn-preset-half" class="btn sm" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> style="font-size: 12px; padding: 8px 12px; min-height: 44px; min-width: 44px;">0.50 m</button>
                                        <button type="button" id="cnm-btn-preset-one" class="btn sm" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> style="font-size: 12px; padding: 8px 12px; min-height: 44px; min-width: 44px;">1.00 m</button>
                                    </div>
                                </div>

                                <div style="display: flex; align-items: center; gap: 14px; margin-bottom: 14px;">
                                    <input type="range" id="cnm-explore-r-slider" min="0.20" max="2.00" step="0.05" value="<?php echo number_format($currentR, 2); ?>" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> style="flex: 1; min-height: 44px; accent-color: #38BDF8; cursor: pointer;" aria-label="Distance r in meters" />
                                    <span id="cnm-readout-r" style="font-family: monospace; font-size: 16px; font-weight: 700; color: #38BDF8; min-width: 65px; text-align: right;">
                                        <?php echo number_format($currentR, 2); ?> m
                                    </span>
                                </div>

                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; padding: 12px; background: #070E1B; border-radius: 6px; border: 1px solid #1E293B;">
                                    <div>
                                        <div class="mini" style="color: #94A3B8;">Formula</div>
                                        <div style="font-family: monospace; color: #F4F7FC; font-size: 13.5px; margin-top: 2px;">
                                            I = &Sigma; mᵢ · rᵢ&sup2;
                                        </div>
                                    </div>
                                    <div>
                                        <div class="mini" style="color: #94A3B8;">Calculation</div>
                                        <div id="cnm-readout-calc" data-withheld="<?php echo $isOutcomeWithheld ? '1' : '0'; ?>" style="font-family: monospace; color: #F4F7FC; font-size: 13.5px; margin-top: 2px;">
                                            <?php if ($isOutcomeWithheld): ?>
                                                Lock in prediction to reveal
                                            <?php else: ?>
                                                2 &times; 1.00 &times; (<?php echo number_format($currentR, 2); ?>)&sup2;
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="mini" style="color: #F2B84B;">Total Moment of Inertia (I)</div>
                                        <div id="cnm-readout-i" data-withheld="<?php echo $isOutcomeWithheld ? '1' : '0'; ?>" style="font-family: monospace; color: #F2B84B; font-size: 17px; font-weight: 700; margin-top: 2px;">
                                            <?php if ($isOutcomeWithheld || $currentI === null): ?>
                                                Lock in prediction to reveal
                                            <?php else: ?>
                                                <?php echo number_format($currentI, 4); ?> kg·m²
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <button type="button" id="cnm-btn-goto-explain" class="btn primary" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> style="min-height: 44px; min-width: 44px; padding: 10px 18px; font-weight: 600;">
                                Proceed to Explanation &amp; Reflection &rarr;
                            </button>
                        </div>

                        <!-- Step 3: Explain & Reflect -->
                        <div class="card" id="cnm-card-explain" <?php echo $isExplainUnlocked ? '' : 'inert aria-disabled="true"'; ?> style="background: #070E1B; border: 1px solid var(--line); margin-bottom: 18px; padding: 18px; <?php echo $isExplainUnlocked ? '' : 'opacity: 0.5; pointer-events: none;'; ?>">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                                <div style="font-weight: 700; color: #F4F7FC; font-size: 15px; display: flex; align-items: center; gap: 8px;">
                                    <span style="background: rgba(16,185,129,0.2); color: #10B981; width: 24px; height: 24px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 12px;">3</span>
                                    Step 3: Explain &amp; Self-Reflect
                                </div>
                                <span id="cnm-explain-status-indicator" class="tag <?php echo $isReflectionDone ? 'gold' : ''; ?>" style="font-size: 11px;">
                                    <?php echo $isReflectionDone ? 'Completed' : ($isKeyPointsRevealed ? 'Comparison pending' : ($isExplainUnlocked ? 'Drafting' : 'Locked')); ?>
                                </span>
                            </div>

                            <div style="margin-bottom: 16px;">
                                <label for="cnm-student-explain-text" style="display: block; font-weight: 600; color: #F4F7FC; font-size: 13.5px; margin-bottom: 6px;">
                                    Explain in your own words why doubling the distance changed the moment of inertia this way:
                                </label>
                                <?php if (!$isParentReadOnly): ?>
                                <div class="cnm-starter-chips-row" id="cnmPeeStarterChips" role="group" aria-label="Explanation starter prompts">
                                    <button type="button" class="cnm-starter-chip" data-pee-starter="If the key variable increases, the outcome will...">If the key variable increases, the outcome will...</button>
                                    <button type="button" class="cnm-starter-chip" data-pee-starter="This quantity stays conserved because...">This quantity stays conserved because...</button>
                                    <button type="button" class="cnm-starter-chip" data-pee-starter="At the limit, the behavior reverses because...">At the limit, the behavior reverses because...</button>
                                </div>
                                <?php endif; ?>
                                <textarea id="cnm-student-explain-text" rows="4" <?php echo $isExplainUnlocked ? '' : 'disabled'; ?> style="width: 100%; box-sizing: border-box; background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; padding: 10px 12px; color: #F4F7FC; font-size: 13.5px; line-height: 1.5; resize: vertical;" placeholder="When distance doubled, each mass contributed..."><?php echo esc_textarea($expState['student_explanation'] ?? ''); ?></textarea>
                                <div id="cnm-explain-unsaved-draft-indicator" role="status" aria-live="polite" style="display: none; margin-top: 6px; padding: 6px 10px; border-radius: 6px; background: rgba(242,184,75,0.12); border: 1px solid rgba(242,184,75,0.38); color: #F2B84B; font-size: 12px; font-weight: 600; line-height: 1.4;">
                                    Unsaved newer draft shown in editor (saved explanation on server is preserved separately until you update).
                                </div>
                                <div style="margin-top: 8px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                                    <button type="button" id="cnm-btn-submit-explain" class="btn primary" <?php echo $isExplainUnlocked ? '' : 'disabled'; ?> style="min-height: 44px; min-width: 44px; padding: 10px 18px; font-size: 13px;">
                                        <?php echo $hasExplanation ? 'Update Explanation &amp; Reveal Key Points' : 'Save Explanation &amp; Reveal Key Points &rarr;'; ?>
                                    </button>
                                </div>
                            </div>

                            <div id="cnm-authored-key-points-box" <?php echo $isKeyPointsRevealed ? '' : 'inert aria-hidden="true"'; ?> style="display: <?php echo $isKeyPointsRevealed ? 'block' : 'none'; ?>; background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; padding: 16px; margin-bottom: 16px;">
                                <div class="eyebrow" style="color: #F2B84B; margin: 0 0 10px 0; font-size: 11px;">Authored Physical Key Points</div>
                                <div id="cnm-key-points-list" style="display: flex; flex-direction: column; gap: 12px; margin-bottom: 16px;">
                                    <?php if ($isKeyPointsRevealed): ?>
                                        <?php foreach (($expSpec['authored_key_points'] ?? []) as $kp): ?>
                                            <div class="cnm-key-point-item" style="background: #070E1B; border: 1px solid #1E293B; border-radius: 6px; padding: 12px;">
                                                <div style="font-weight: 600; color: #38BDF8; font-size: 13.5px; margin-bottom: 4px;">
                                                    <?php echo esc_html($kp['title']); ?>
                                                </div>
                                                <div style="font-size: 13px; color: #BBC7D8; line-height: 1.5;">
                                                    <?php echo esc_html($kp['detail']); ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>

                                <div style="border-top: 1px solid #2B3B52; padding-top: 14px;">
                                    <div style="font-weight: 600; color: #F4F7FC; font-size: 13.5px; margin-bottom: 10px;">
                                        How closely did your explanation match these physical key points?
                                    </div>
                                    <div id="cnm-comparison-choices-list" style="display: flex; flex-direction: column; gap: 8px; margin-bottom: 14px;">
                                        <?php if ($isKeyPointsRevealed): ?>
                                            <?php foreach (($expSpec['comparison_choices'] ?? []) as $cOpt): 
                                                $cId = $cOpt['id'];
                                                $isCSel = ($expState['comparison_choice'] ?? '') === $cId;
                                            ?>
                                                <label class="answer <?php echo $isCSel ? 'selected' : ''; ?>" style="display: flex; align-items: center; gap: 10px; min-height: 44px; padding: 8px 12px; border: 1px solid <?php echo $isCSel ? '#F2B84B' : '#2B3B52'; ?>; border-radius: 6px; background: <?php echo $isCSel ? 'rgba(242,184,75,0.08)' : '#070E1B'; ?>; cursor: pointer;">
                                                    <input type="radio" name="cnm_reflection_comparison" value="<?php echo esc_attr($cId); ?>" <?php echo $isCSel ? 'checked' : ''; ?> style="accent-color: #F2B84B; cursor: pointer;">
                                                    <span style="color: #F4F7FC; font-size: 13px;"><?php echo esc_html($cOpt['label']); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>

                                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                                        <button type="button" id="cnm-btn-save-reflection" class="btn primary" <?php echo $isKeyPointsRevealed ? '' : 'disabled'; ?> style="min-height: 44px; min-width: 44px; padding: 10px 18px; font-size: 13px;">
                                            Save Reflection
                                        </button>
                                        <button type="button" id="cnm-btn-skip-reflection" class="btn sm" <?php echo $isKeyPointsRevealed ? '' : 'disabled'; ?> style="min-height: 44px; min-width: 44px; padding: 10px 16px; font-size: 12.5px; background: transparent; border: 1px solid #2B3B52; color: #94A3B8;">
                                            Skip reflection for now
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div id="cnm-explore-return-box" style="margin-top: 14px; padding-top: 14px; border-top: 1px dashed #2B3B52;">
                                <button type="button" id="cnm-btn-explore-return-playback" class="btn" style="min-height: 44px; min-width: 44px; padding: 10px 18px; font-size: 13.5px; background: #1E293B; border: 1px solid #334155; color: #F4F7FC; cursor: pointer; display: inline-flex; align-items: center; gap: 8px;">
                                    <span>▶</span> Return to Lesson Playback (playback paused) &rarr;
                                </button>
                            </div>
                        </div>
                </div>
                <?php endif; ?>

                <div class="cnm-tab-pane" id="pane-checkpoint" role="tabpanel" aria-labelledby="tab-checkpoint" style="display: none;">
                    <?php if (!$chk): ?>
                        <div style="text-align: center; padding: 32px 16px;">
                            <h3>No Checkpoint Available</h3>
                            <p class="mini">This lesson does not currently have an assigned checkpoint diagnostic.</p>
                        </div>
                    <?php else: ?>
                        <!-- Checkpoint Header -->
                        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--line); padding-bottom: 14px; margin-bottom: 18px; flex-wrap: wrap; gap: 10px;">
                            <div>
                                <h3 id="cnm-checkpoint-title" style="margin: 0;"><?php echo esc_html($chk['title']); ?></h3>
                                <p class="mini" style="margin: 4px 0 0;"><?php echo $isReinforce ? 'Independent practice &middot; attempt first, then hint, then worked solution' : ((($chk['scope'] ?? 'lesson') === 'chapter') ? 'Chapter Understanding Check &middot; Conceptual &amp; Formula Mastery' : 'Topic Diagnostic &amp; Conceptual Validation Checkpoint'); ?></p>
                                <?php if ($firstAttemptSum && !empty($firstAttemptSum['attempted'])): ?>
                                    <div id="cnm-first-attempt-record-banner" class="mini" style="margin-top: 6px; color: #F2B84B; font-weight: 600;">
                                        First-attempt check: <?php echo (int) $firstAttemptSum['correct_count']; ?> of <?php echo (int) $firstAttemptSum['total_questions']; ?> correct · Practice after feedback is recorded separately<?php if (!empty($firstAttemptSum['practice_attempts_count'])): ?> (<?php echo (int) $firstAttemptSum['practice_attempts_count']; ?> practice retry)<?php endif; ?>.
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <span class="tag">Passing: <?php echo esc_html($chk['passing_percentage']); ?>%</span>
                                <span class="tag">Questions: <?php echo esc_html($chk['total_questions']); ?></span>
                                <span id="cnm-checkpoint-status-badge" class="tag <?php echo $isChkCompleted ? 'gold' : ''; ?>">
                                    <?php echo $isChkCompleted ? 'Completed' : (!empty($savedAnswers) ? 'Resumed' : 'Ready'); ?>
                                </span>
                            </div>
                        </div>
                        <?php if ($isReinforce && !$isParentReadOnly):
                            $paceTargetSec = (strtoupper((string) ($dto->targetExam ?? "JEE")) === "NEET") ? 48 : 90;
                            $paceExamTag   = ($paceTargetSec === 48) ? "NEET" : "JEE";
                        ?>
                            <div class="cnm-pace-pacer-bar" id="cnmPracticePacePacer" data-target-sec="<?php echo (int) $paceTargetSec; ?>" role="region" aria-label="Optional exam-pace pacer">
                                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                                    <span id="cnmPracticePaceReadout">Pace: <strong id="cnmPracticeElapsedSec">0s</strong> &middot; Target &le; <?php echo (int) $paceTargetSec; ?>s/Q (<?php echo esc_html($paceExamTag); ?>)</span>
                                    <span class="tag gold" id="cnmPracticeComboBadge">🔥 Independent Combo: <span id="cnmPracticeComboCount">0</span></span>
                                </div>
                                <button type="button" class="btn" id="cnmToggleCalmPaceBtn" aria-pressed="false" style="min-height: 44px; white-space: nowrap;">Calm Untimed Mode</button>
                            </div>
                        <?php endif; ?>

                        <div id="cnm-checkpoint-error-box" role="alert" style="display: none; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.3); color: #f87171; border-radius: 6px; padding: 10px 14px; font-size: 13px; margin-bottom: 16px;"></div>
                        <div id="cnm-checkpoint-success-box" role="status" aria-live="polite" style="display: none; background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.3); color: #34d399; border-radius: 6px; padding: 10px 14px; font-size: 13px; margin-bottom: 16px;"></div>

                        <!-- Results Panel (Visible if completed or after submit) -->
                        <div id="cnm-checkpoint-results-panel" style="<?php echo $isChkCompleted ? 'display: block;' : 'display: none;'; ?> margin-bottom: 24px;">
                            <div class="card" style="background: #070E1B; border: 1px solid var(--line); margin-bottom: 20px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
                                    <div>
                                        <small>Earned Score</small>
                                        <div class="metric" style="margin: 4px 0;">
                                            <span id="cnm-result-score-percent"><?php echo esc_html($chkAttempt['score_percentage'] ?? 0); ?></span>%
                                            <span style="font-size: 14px; color: var(--muted);">(<span id="cnm-result-correct-count"><?php echo esc_html($chkAttempt['correct_count'] ?? 0); ?></span> / <span id="cnm-result-total-count"><?php echo esc_html($chkAttempt['total_questions'] ?? 0); ?></span> correct)</span>
                                        </div>
                                    </div>
                                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                                        <?php 
                                        $passed = !empty($chkAttempt) && ((float)($chkAttempt['score_percentage'] ?? 0) >= (float)($chk['passing_percentage'] ?? 80));
                                        $completedAttemptId = !empty($isChkCompleted) ? (int) ($chkAttempt['id'] ?? 0) : 0;
                                        $mockAutopsyAttemptUrl = $completedAttemptId > 0
                                            ? add_query_arg('attempt_id', $completedAttemptId, site_url('/dashboard/refocus/mock-autopsy'))
                                            : site_url('/dashboard/refocus/mock-autopsy');
                                        ?>
                                        <span id="cnm-result-outcome-badge" class="tag <?php echo $passed ? 'gold' : ''; ?>" style="font-size: 13px; padding: 6px 14px; font-weight: 700;">
                                            <?php echo $passed ? '✓ PASSED' : '✕ NEEDS REVIEW'; ?>
                                        </span>
                                        <button type="button" id="cnm-btn-practice-again-checkpoint" class="btn sm" style="min-height: 44px; min-width: 44px; padding: 8px 14px;">
                                            ↻ Practice again (recorded separately)
                                        </button>
                                        <a id="cnm-checkpoint-mock-autopsy-link"
                                           class="btn sm"
                                           href="<?php echo esc_url($mockAutopsyAttemptUrl); ?>"
                                           data-base-url="<?php echo esc_url(site_url('/dashboard/refocus/mock-autopsy')); ?>"
                                           style="<?php echo $completedAttemptId > 0 ? 'display: inline-flex;' : 'display: none;'; ?> min-height: 44px; min-width: 44px; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; padding: 8px 14px; background: rgba(242, 184, 75, 0.14); border: 1px solid rgba(242, 184, 75, 0.45); color: #F2B84B; text-decoration: none; border-radius: 6px;">
                                            Analyse in Mock Autopsy &rarr;
                                        </a>
                                    </div>
                                </div>
                            </div>

                            <?php if (!$isParentReadOnly): ?>
                                <div id="cnmConceptCheckDecompressionHost" data-reset-url="<?php echo esc_url(site_url("/dashboard/rewire/reset")); ?>"></div>
                            <?php endif; ?>

                            <?php if (!$isReinforce): ?>
                                <!-- Independent Checkpoint Mastery Micro-Celebration -->
                                <div id="cnm-checkpoint-mastery-celebration"
                                     class="cnm-rcx-mastery-celebration"
                                     role="status"
                                     aria-live="polite"
                                     style="<?php echo $passed ? 'display: flex;' : 'display: none;'; ?>">
                                    <span style="width: 38px; height: 38px; border-radius: 50%; background: rgba(52,211,153,0.18); border: 1px solid rgba(52,211,153,0.5); color: #34D399; display: inline-flex; align-items: center; justify-content: center; font-size: 18px; font-weight: 800; flex-shrink: 0;">✦</span>
                                    <div style="min-width: 0; flex: 1;">
                                        <strong id="cnm-checkpoint-celebration-heading" style="display: block; font-size: 14.5px; color: #F4F7FC;">
                                            Concept Checkpoint Mastered — Ready to Lock It In!
                                        </strong>
                                        <span id="cnm-checkpoint-celebration-sub" class="mini" style="color: #BBC7D8; font-size: 12.5px;">
                                            Convert fresh conceptual clarity into exam-speed problem solving while neural recall is hot.
                                        </span>
                                    </div>
                                </div>

                                <?php if ($hasLinkedPractice && !$isParentReadOnly): ?>
                                    <section class="cnm-relay-card" id="cnmReconnectMomentumRelay" aria-label="RECONNECT to REINFORCE Momentum Relay">
                                        <div class="cnm-relay-card__copy">
                                            <span class="cnm-relay-card__eyebrow">CLOSED-LOOP MOMENTUM RELAY</span>
                                            <h3 class="cnm-relay-card__title">Momentum Relay: Lock In With Guided Practice &rarr;</h3>
                                        </div>
                                        <a href="<?php echo esc_url($attemptHandoffHref); ?>" class="btn primary" style="min-height: 44px; display: inline-flex; align-items: center; white-space: nowrap;">Start Guided Practice &rarr;</a>
                                    </section>
                                <?php endif; ?>

                                <!-- Closed-Loop "⚡ Lock It In: Drill in REINFORCE" Handoff Card -->
                                <div id="cnm-checkpoint-lock-it-in-card" class="cnm-rcx-lock-in-card">
                                    <div class="eyebrow" style="font-size: 11px; color: #F2B84B; text-transform: uppercase; letter-spacing: 0.07em; font-weight: 800; margin-bottom: 4px;">
                                        ⚡ LOCK IT IN: DRILL IN REINFORCE
                                    </div>
                                    <?php if ($hasLinkedPractice): ?>
                                        <strong style="display: block; font-size: 15.5px; color: #F4F7FC; margin-bottom: 6px;">
                                            <?php echo esc_html((string) ($lesson['linked_practice_lesson']['title'] ?? 'Canonical REINFORCE Problem Set')); ?>
                                        </strong>
                                        <p class="mini" style="margin: 0 0 12px 0; color: #BBC7D8; font-size: 12.5px; line-height: 1.5;">
                                            Bridge RECONNECT theory directly into independent problem-solving. Worked solutions remain separated so your first-attempt accuracy stays truthful.
                                        </p>
                                        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                                            <a href="<?php echo esc_url($attemptHandoffHref); ?>" id="cnm-btn-checkpoint-lock-in-attempt" class="btn primary" style="min-height: 44px; padding: 10px 18px; border-radius: 9px; font-weight: 800; font-size: 13.5px; display: inline-flex; align-items: center; gap: 6px;">
                                                ⚡ Lock It In: Drill in REINFORCE &rarr;
                                            </a>
                                            <a href="<?php echo esc_url($solutionHandoffHref); ?>" id="cnm-btn-checkpoint-lock-in-solution" class="btn" style="min-height: 44px; padding: 10px 16px; border-radius: 9px; font-weight: 600; font-size: 13px; display: inline-flex; align-items: center; gap: 6px;">
                                                View worked solution &rarr;
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <strong style="display: block; font-size: 15px; color: #F4F7FC; margin-bottom: 6px;">
                                            Keep the closed loop rolling in REINFORCE Speed-Lab
                                        </strong>
                                        <p class="mini" style="margin: 0 0 12px 0; color: #BBC7D8; font-size: 12.5px; line-height: 1.5;">
                                            A direct problem set for this specific lecture is not published yet — open REINFORCE Practice Workspace or continue to your next chapter concept.
                                        </p>
                                        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                                            <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="btn primary" style="min-height: 44px; padding: 10px 18px; border-radius: 9px; font-weight: 800; font-size: 13.5px; display: inline-flex; align-items: center; gap: 6px;">
                                                ⚡ Open REINFORCE Workspace &rarr;
                                            </a>
                                            <a href="<?php echo esc_url($nextActionHref); ?>" class="btn" style="min-height: 44px; padding: 10px 16px; border-radius: 9px; font-weight: 600; font-size: 13px; display: inline-flex; align-items: center; gap: 6px;">
                                                <?php echo esc_html($nextAction['label'] ?? 'Next concept →'); ?>
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <!-- REINFORCE evidence summary: independent / assisted / solution-viewed are reported separately -->
                            <?php if ($isReinforce): ?>
                                <div id="cnm-practice-summary" class="card" style="background: #070E1B; border: 1px solid var(--line); margin-bottom: 20px; display: none;" role="status" aria-live="polite"></div>
                                <div id="cnm-practice-capture-status" class="mini" style="margin-bottom: 14px; display: none;" role="status" aria-live="polite">
                                    <span id="cnm-practice-capture-text"></span>
                                    <button type="button" id="cnm-practice-capture-retry" class="btn sm" style="display: none; margin-left: 8px;">Retry saving mistakes to Revision</button>
                                </div>
                            <?php endif; ?>

                            <!-- Detailed Review Breakdown -->
                            <div id="cnm-checkpoint-results-list" style="display: flex; flex-direction: column; gap: 14px;">
                                <?php if (!empty($detailedResults)): ?>
                                    <?php foreach ($detailedResults as $qResult): 
                                        $qId = (int) $qResult['question_id'];
                                        $isQCorrect = !empty($qResult['is_correct']);
                                        $userAns = $qResult['student_answer'] ?? $qResult['user_choice'] ?? '—';
                                        $correctAns = $qResult['correct_answer'] ?? $qResult['correct_choice'] ?? '';
                                    ?>
                                        <div class="card" id="checkpoint-q-<?php echo esc_attr($qId); ?>" data-question-id="<?php echo esc_attr($qId); ?>" style="background: #111A2B; border-left: 3px solid <?php echo $isQCorrect ? 'var(--green)' : 'var(--gold)'; ?>;">
                                            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 8px;">
                                                <strong>Question #<?php echo esc_html($qResult['order_index'] ?? $qId); ?></strong>
                                                <span class="tag <?php echo $isQCorrect ? '' : 'gold'; ?>"><?php echo $isQCorrect ? 'Correct' : 'Incorrect'; ?></span>
                                            </div>
                                            <div style="font-size: 13px; margin-bottom: 8px;"><?php echo esc_html($qResult['question_text'] ?? $qResult['prompt'] ?? ''); ?></div>
                                            <div class="mini">
                                                Your answer: <strong style="color: var(--text);"><?php echo esc_html($userAns); ?></strong> · 
                                                Correct: <strong style="color: var(--gold);"><?php echo esc_html($correctAns); ?></strong>
                                            </div>
                                            <?php if (!empty($qResult['explanation'])): ?>
                                                <div class="feedback" style="margin-top: 10px; font-size: 12px;">
                                                    <?php echo esc_html($qResult['explanation']); ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php
                                            $expTs = !empty($qResult['explanation_timestamp_seconds']) ? (int) $qResult['explanation_timestamp_seconds'] : (!empty($qResult['video_timestamp_seconds']) ? (int) $qResult['video_timestamp_seconds'] : null);
                                            if ($expTs === null && !empty($qResult['explanation'])) {
                                                if (preg_match('/(?:\[|\bat\s+|\(@\s*|\()(\d{1,2}):(\d{2})(?:\]|\))?/i', $qResult['explanation'], $tm)) {
                                                    $expTs = ((int) $tm[1]) * 60 + ((int) $tm[2]);
                                                }
                                            }
                                            if ($expTs !== null && $expTs >= 0): 
                                                $m = floor($expTs / 60);
                                                $s = $expTs % 60;
                                                $timeStr = sprintf('%02d:%02d', $m, $s);
                                            ?>
                                                <div style="margin-top: 8px;">
                                                    <button type="button" class="btn sm cnm-btn-return-explanation" data-timestamp="<?php echo esc_attr($expTs); ?>" style="min-height: 44px; min-width: 44px; font-size: 12px; padding: 8px 14px; background: rgba(59, 130, 246, 0.12); border: 1px solid #3b82f6; color: #60a5fa; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                                                        <span>▶</span> Return to explanation (<?php echo esc_html($timeStr); ?>) &rarr;
                                                    </button>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!$isQCorrect): ?>
                                                <div style="margin-top: 12px;">
                                                    <button type="button" class="btn sm cnm-btn-add-revision" data-question-id="<?php echo esc_attr($qId); ?>" data-attempt-id="<?php echo esc_attr($chkAttempt['id'] ?? 0); ?>" data-checkpoint-id="<?php echo esc_attr($chk['id'] ?? 0); ?>" style="min-height: 44px; min-width: 44px; font-size: 12px; padding: 8px 14px; background: rgba(245, 158, 11, 0.1); border: 1px solid var(--gold); color: var(--gold);">
                                                        Add to Revision Queue →
                                                    </button>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Interactive Form (Visible if not completed) -->
                        <div id="cnm-checkpoint-interactive-panel" style="<?php echo $isChkCompleted ? 'display: none;' : 'display: block;'; ?>">
                            <form id="cnm-checkpoint-quiz-form">
                                <input type="hidden" id="cnm-chk-quiz-checkpoint-id" value="<?php echo esc_attr($chk['id'] ?? $chk['checkpoint_id']); ?>">
                                <input type="hidden" id="cnm-chk-quiz-attempt-number" value="<?php echo esc_attr($chkAttempt['attempt_number'] ?? 1); ?>">
                                <input type="hidden" id="cnm-chk-completed-action-id" value="<?php echo esc_attr($isChkCompleted ? ($chkAttempt['action_id'] ?? '') : ''); ?>">

                                <div id="cnm-quiz-questions-list" style="display: flex; flex-direction: column; gap: 20px; margin-bottom: 24px;">
                                    <?php foreach ($chk['questions'] as $qIdx => $q): 
                                        $qId = (int) $q['id'];
                                        $selectedChoice = $savedAnswers[$qId] ?? null;
                                    ?>
                                        <div class="cnm-quiz-question-box" id="checkpoint-active-q-<?php echo esc_attr($qId); ?>" data-question-id="<?php echo esc_attr($qId); ?>">
                                            <div style="font-weight: 600; margin-bottom: 10px; color: var(--text);">
                                                <?php echo esc_html($qIdx + 1); ?>. <span data-no-i18n="1"><?php echo esc_html($q['question_text'] ?? $q['prompt'] ?? ''); ?></span>
                                            </div>
                                            <div style="display: flex; flex-direction: column; gap: 8px;">
                                                <?php foreach ($q['choices'] as $ch): 
                                                    $isSel = ($selectedChoice === $ch['id']);
                                                ?>
                                                    <label class="answer <?php echo $isSel ? 'selected' : ''; ?>" style="display: flex; align-items: center; gap: 10px; min-height: 44px; padding: 10px 14px; cursor: pointer;">
                                                        <input type="radio" name="checkpoint_q_<?php echo esc_attr($qId); ?>" value="<?php echo esc_attr($ch['id']); ?>" <?php echo $isSel ? 'checked' : ''; ?> class="cnm-quiz-choice-input" style="accent-color: var(--gold); cursor: pointer;">
                                                        <strong style="color: var(--gold);"><?php echo esc_html($ch['id']); ?>.</strong>
                                                        <span data-no-i18n="1"><?php echo esc_html($ch['text']); ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php if ($isReinforce):
                                                $eng = $practiceEngagement[$qId] ?? [];
                                                $rv = $practiceRevealed[$qId] ?? [];
                                                $hintSeen = !empty($eng['hint_viewed']);
                                                $solSeen  = !empty($eng['solution_viewed']);
                                                $hasHint  = !empty($q['has_hint']);
                                            ?>
                                                <div class="cnm-practice-controls" data-question-id="<?php echo esc_attr($qId); ?>" data-locked="<?php echo !empty($eng['answer_locked']) ? '1' : '0'; ?>" data-hint-seen="<?php echo $hintSeen ? '1' : '0'; ?>" data-solution-seen="<?php echo $solSeen ? '1' : '0'; ?>" style="margin-top: 12px; padding-top: 10px; border-top: 1px dashed var(--line);">
                                                    <div class="cnm-practice-status mini" role="status" aria-live="polite" style="margin-bottom: 8px;"></div>
                                                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                                        <?php if ($hasHint): ?>
                                                            <button type="button" class="btn sm cnm-practice-reveal" data-kind="hint" style="min-height: 44px; min-width: 44px;">Show hint</button>
                                                        <?php endif; ?>
                                                        <button type="button" class="btn sm cnm-practice-reveal" data-kind="solution" style="min-height: 44px; min-width: 44px;">Show worked solution</button>
                                                    </div>
                                                    <div class="cnm-practice-gate mini" style="display: none; margin-top: 8px; color: #f0b36b;">
                                                        <span>Try this one yourself first &mdash; pick your answer and hints unlock. If you reveal now it is recorded as assisted.</span>
                                                        <button type="button" class="btn sm cnm-practice-skip" style="margin-left: 6px; min-height: 44px;">Reveal anyway (assisted)</button>
                                                    </div>
                                                    <div class="cnm-practice-error mini" style="display: none; margin-top: 8px; color: #f87171;">
                                                        <span class="cnm-practice-error-text"></span>
                                                        <button type="button" class="btn sm cnm-practice-retry" style="margin-left: 6px; min-height: 44px;">Retry</button>
                                                    </div>
                                                    <div class="feedback cnm-practice-hint" style="margin-top: 10px; font-size: 12px; <?php echo $hintSeen ? '' : 'display: none;'; ?>"><strong>Hint (assisted):</strong> <span class="cnm-practice-hint-text" data-no-i18n="1"><?php echo esc_html($rv['hint'] ?? ''); ?></span></div>
                                                    <div class="feedback cnm-practice-solution" style="margin-top: 10px; font-size: 12px; <?php echo $solSeen ? '' : 'display: none;'; ?>"><strong>Worked solution (viewed &mdash; not counted as independent):</strong> <span class="cnm-practice-solution-text" data-no-i18n="1"><?php echo esc_html($rv['solution'] ?? ''); ?></span></div>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--line); padding-top: 16px; flex-wrap: wrap; gap: 12px;">
                                    <div id="cnm-checkpoint-save-status" class="mini">
                                        <?php echo !empty($savedAnswers) ? 'Answers restored from previous save.' : 'Select your choices above.'; ?>
                                    </div>
                                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                                        <button type="button" id="cnm-btn-save-checkpoint-progress" class="btn" style="min-height: 44px; min-width: 44px; padding: 10px 18px;">
                                            Save Progress
                                        </button>
                                        <button type="button" id="cnm-btn-retry-checkpoint-submit" class="btn" style="display: none; min-height: 44px; min-width: 44px; padding: 10px 18px; background: #eab308; color: #000; font-weight: 600;">
                                            ↻ Retry Submission
                                        </button>
                                        <button type="submit" id="cnm-btn-submit-checkpoint" class="btn primary" style="min-height: 44px; min-width: 44px; padding: 10px 18px;">
                                            Submit Checkpoint →
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    <?php endif; ?>

                    <?php if ($isReinforce): ?>
                        <!-- Reassessment of captured mistakes (rendered from server state; answers are checked on the server) -->
                        <div id="cnm-reassess-card" class="card" style="margin-top: 20px; background: #070E1B; border: 1px solid var(--line); display: none;">
                            <h4 style="margin: 0 0 6px 0;">Reassess your earlier mistakes</h4>
                            <p class="mini" style="margin: 0 0 12px 0;">Each missed question comes back once for an independent attempt, after your revision. No hints are offered here.</p>
                            <div id="cnm-reassess-list" style="display: flex; flex-direction: column; gap: 14px;"></div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="section-note" style="margin-top: 24px;">
                    Lesson coverage records exposure. Your checkpoint gives separate evidence of understanding.
                </div>
            </div>
        </div>

        <!-- Right Column: Next Learning Action, Chapter Navigation & Contextual Doubts -->
        <div class="stack">
            <!-- Next Learning Action Card (One relevant next action: Check understanding OR Continue) -->
            <?php if (!empty($nextAction)):
                $nextActionHref = (string) ($nextAction['url'] ?? '');
                if (($nextAction['type'] ?? '') === 'next_lesson' && !empty($returnQueryArgs)) {
                    $nextActionHref = add_query_arg($returnQueryArgs, $nextActionHref);
                } elseif (($nextAction['type'] ?? '') === 'course_outline') {
                    $nextActionHref = $chapterReturnUrl;
                }
            ?>
                <div class="cnm-next-action-card" id="cnm-choose-next-step-card">
                    <small style="color: var(--gold); text-transform: uppercase; font-size: 10px; letter-spacing: 1px; font-weight: 700; display: block; margin-bottom: 6px;">
                        Next Learning Action
                    </small>
                    <?php if (!$isReinforce):
                        $nextStepSummary = $lesson['next_step_summary'] ?? [
                            'viewing' => ['status_label' => 'Not watched yet', 'state' => 'not_started'],
                            'first_attempt_check' => ['status_label' => 'No concept check on this lesson', 'state' => 'no_checkpoint'],
                            'later_practice' => ['status_label' => 'No practice after feedback or linked practice recorded yet', 'practice_retries_count' => 0],
                        ];
                    ?>
                        <div id="cnm-next-step-evidence-summary" style="margin-bottom: 14px; padding-bottom: 12px; border-bottom: 1px solid var(--line);">
                            <div style="font-size: 11px; color: var(--gold); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 8px; font-weight: 700;">
                                Your learning progress on this concept
                            </div>
                            <div id="cnm-next-step-viewing-row" data-viewing-state="<?php echo esc_attr($nextStepSummary['viewing']['state'] ?? 'not_started'); ?>" style="font-size: 12.5px; color: var(--text); margin-bottom: 6px; display: flex; align-items: flex-start; gap: 6px;">
                                <span style="color: var(--muted); font-weight: 600; flex-shrink: 0;">1. Concept viewing:</span>
                                <span class="cnm-evidence-text"><?php echo esc_html($nextStepSummary['viewing']['status_label'] ?? ''); ?></span>
                            </div>
                            <div id="cnm-next-step-first-attempt-row" data-first-attempt-state="<?php echo esc_attr($nextStepSummary['first_attempt_check']['state'] ?? 'no_checkpoint'); ?>" style="font-size: 12.5px; color: var(--text); margin-bottom: 6px; display: flex; align-items: flex-start; gap: 6px;">
                                <span style="color: var(--muted); font-weight: 600; flex-shrink: 0;">2. First-attempt check (recorded):</span>
                                <span class="cnm-evidence-text"><?php echo esc_html($nextStepSummary['first_attempt_check']['status_label'] ?? ''); ?></span>
                            </div>
                            <div id="cnm-next-step-later-practice-row" data-later-practice-retries="<?php echo esc_attr((string) ($nextStepSummary['later_practice']['practice_retries_count'] ?? 0)); ?>" style="font-size: 12.5px; color: var(--text); display: flex; align-items: flex-start; gap: 6px;">
                                <span style="color: var(--muted); font-weight: 600; flex-shrink: 0;">3. Later practice & retries:</span>
                                <span class="cnm-evidence-text"><?php echo esc_html($nextStepSummary['later_practice']['status_label'] ?? ''); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($chk && !$isChkCompleted): ?>
                        <div style="font-size: 15px; font-weight: 600; color: var(--text); margin-bottom: 8px;">
                            Check understanding: <?php echo esc_html($chk['title']); ?>
                        </div>
                        <p class="mini" style="margin: 0 0 12px 0;">
                            Validate your conceptual understanding before moving to the next concept.
                        </p>
                        <button type="button" id="cnm-btn-next-check-understanding" class="btn primary" style="width: 100%; box-sizing: border-box; justify-content: center; margin-bottom: 8px; min-height: 44px;">
                            Check understanding &rarr;
                        </button>
                    <?php endif; ?>
                    <div style="font-size: 15px; font-weight: 600; color: var(--text); margin-bottom: 8px;">
                        <?php echo esc_html($nextAction['title']); ?>
                    </div>
                    <p class="mini" style="margin: 0 0 14px 0;">
                        <?php echo ($nextAction['type'] === 'next_lesson') ? 'Progress sequentially to solidify this chapter\'s concepts.' : 'You have completed all published lessons in this chapter.'; ?>
                    </p>
                    <a href="<?php echo esc_url($nextActionHref); ?>" class="btn <?php echo (!$chk || $isChkCompleted) ? 'primary' : ''; ?>" style="width: 100%; box-sizing: border-box; justify-content: center; min-height: 44px;">
                        <?php echo esc_html($nextAction['label'] ?? 'Continue →'); ?>
                    </a>
                </div>
            <?php endif; ?>

            <?php if (!$isReinforce && empty($lesson['linked_practice_lesson'])): 
                $handoffStatus = $lesson['practice_handoff']['status'] ?? 'not_published';
                $isUnentitled = ($handoffStatus === 'unentitled');
            ?>
                <!-- Honest Practice Availability State (Matches Approved Board 4) -->
                <div class="card" id="cnm-practice-not-published-card" data-handoff-status="<?php echo esc_attr($handoffStatus); ?>" style="padding: 16px; margin-top: 14px; background: #111A2B; border: 1px solid var(--line); border-radius: 14px;">
                    <div class="eyebrow" style="font-size: 11px; color: #BBC7D8; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px; font-weight: 700;">REINFORCE Practice Link</div>
                    <strong style="display: block; color: #F4F7FC; font-size: 14px; margin-bottom: 6px;">Related practice is not published yet.</strong>
                    <p class="mini" style="margin: 0 0 12px 0; color: #BBC7D8; font-size: 12.5px; line-height: 1.5;">
                        <?php if ($isUnentitled): ?>
                            Related practice is not published yet for your current plan (REINFORCE access required). Continue with available concept lessons or return to your chapter or plan.
                        <?php else: ?>
                            No published REINFORCE problem set is canonically linked to this concept yet. Continue with available concept resources, revisit the explanation, or return to your chapter or plan.
                        <?php endif; ?>
                    </p>
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <button type="button" id="cnm-btn-unavailable-revisit-explanation" class="btn" style="width: 100%; box-sizing: border-box; justify-content: center; min-height: 44px; border-radius: 8px;">
                            Revisit explanation
                        </button>
                        <a href="<?php echo esc_url($chapterReturnUrl); ?>" id="cnm-btn-unavailable-return-chapter" class="btn" style="width: 100%; box-sizing: border-box; justify-content: center; min-height: 44px; border-radius: 8px;">
                            Return to chapter
                        </a>
                        <?php if ($primaryReturnKey !== 'chapter_map'): ?>
                            <a href="<?php echo esc_url($primaryReturnUrl); ?>" id="cnm-btn-unavailable-return-origin" class="btn primary" style="width: 100%; box-sizing: border-box; justify-content: center; min-height: 44px; border-radius: 8px;">
                                &larr; <?php echo esc_html($primaryReturnLabel); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php elseif ($hasLinkedPractice): ?>
                <div class="card cnm-rcx-lock-in-card" id="cnm-practice-handoff-card" data-handoff-status="available" data-link-source="<?php echo esc_attr($lesson['practice_handoff']['link_source'] ?? 'linked_practice_lesson_id'); ?>" style="padding: 16px; margin-top: 14px; margin-bottom: 0;">
                    <div class="eyebrow" style="font-size: 11px; color: var(--gold); text-transform: uppercase; letter-spacing: 0.06em; margin-bottom: 4px; font-weight: 800;">⚡ LOCK IT IN · REINFORCE HANDOFF</div>
                    <strong id="cnm-handoff-practice-title" style="display: block; color: #F4F7FC; font-size: 14px; margin-bottom: 8px;"><?php echo esc_html($lesson['linked_practice_lesson']['title']); ?></strong>
                    <div style="display: flex; flex-direction: column; gap: 8px; margin-bottom: 10px;">
                        <a href="<?php echo esc_url($attemptHandoffHref); ?>" id="cnm-btn-handoff-attempt-problem" class="btn primary" style="width: 100%; box-sizing: border-box; justify-content: center; min-height: 44px; border-radius: 8px; font-weight: 700;">⚡ Attempt problem in REINFORCE &rarr;</a>
                        <a href="<?php echo esc_url($solutionHandoffHref); ?>" id="cnm-btn-handoff-solution-lesson" class="btn" style="width: 100%; box-sizing: border-box; justify-content: center; min-height: 44px; border-radius: 8px; font-weight: 600;">View worked solution lesson &rarr;</a>
                    </div>
                    <p class="mini" style="margin: 0; color: #BBC7D8; font-size: 12px; line-height: 1.5;">
                        Attempt problem opens independent problem-solving first. Viewing a worked solution is recorded separately and never overwrites an earlier independent attempt.
                    </p>
                </div>
            <?php endif; ?>

            <!-- Desktop Chapter Syllabus Navigation -->
            <div class="card cnm-desktop-chapter-nav">
                <div class="section-head" style="margin-bottom: 12px;">
                    <h3>In this chapter</h3>
                </div>
                <div class="lesson-nav">
                    <?php foreach ($allCourseLessons as $idx => $cLesson): 
                        $cId = (int) $cLesson['id'];
                        $isSelected = ($cId === (int) $lesson['id']);
                        $isLessonDone = !empty($cLesson['is_completed']);
                        $cDuration = (int) ($cLesson['duration_seconds'] ?? 0);
                        $cDesktopHref = !empty($returnQueryArgs)
                            ? add_query_arg($returnQueryArgs, site_url('/dashboard/courses/lesson/' . $cId))
                            : site_url('/dashboard/courses/lesson/' . $cId . $previewSuffix);
                    ?>
                        <a href="<?php echo esc_url($cDesktopHref); ?>" class="btn text <?php echo $isSelected ? 'selected' : ''; ?>" style="display: flex; justify-content: space-between; align-items: center; width: 100%; text-align: left; padding: 14px 10px; border-bottom: 1px solid var(--line); color: <?php echo $isSelected ? 'var(--gold)' : 'var(--text)'; ?>; background: <?php echo $isSelected ? 'rgba(242, 184, 75, 0.12)' : 'transparent'; ?>; text-decoration: none;">
                            <span>
                                <?php if ($isLessonDone): ?><span style="color: var(--green);">✓</span> <?php else: ?><?php echo esc_html($idx + 1); ?>. <?php endif; ?>
                                <?php echo esc_html($cLesson['title']); ?>
                            </span>
                            <?php if ($cDuration > 0): ?>
                                <small style="color: var(--muted);"><?php echo esc_html(gmdate('i:s', $cDuration)); ?></small>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Contextual Timestamped Doubt Creation -->
            <div class="card" id="cnm-doubt-card">
                <div class="section-head" style="margin-bottom: 8px;">
                    <h3>Something unclear?</h3>
                </div>
                <p class="mini" style="margin: 0 0 14px 0;">Your question is linked to this exact moment so your faculty has full context.</p>
                <button type="button" id="cnm-btn-toggle-ask-doubt" class="btn text" style="font-weight: 600; padding: 0;">Ask a doubt →</button>

                <div id="cnm-doubt-form-box" style="display: none; margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--line);">
                    <!-- Stable Context Pill -->
                    <div id="cnm-doubt-context-indicator" class="cnm-doubt-context-pill">
                        <span>Linking doubt to: <?php echo esc_html($lesson['title']); ?> @ <span id="cnm-doubt-locked-time">00:00</span></span>
                    </div>

                    <div id="cnm-doubt-form-error" style="display: none; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.3); color: #f87171; border-radius: 6px; padding: 8px; margin-bottom: 10px;"></div>
                    <div id="cnm-doubt-form-success" style="display: none; background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.3); color: #34d399; border-radius: 6px; padding: 8px; margin-bottom: 10px;"></div>

                    <input type="text" id="cnm-doubt-title-input" placeholder="Title / Core question...">

                    <textarea id="cnm-doubt-content-input" placeholder="Describe the formula, calculation, or concept where you are stuck..." rows="3"></textarea>

                    <!-- Explicit Share Preview Box before Faculty Submission -->
                    <div id="cnm-doubt-share-preview-box" style="display: none; background: #070E1B; border: 1px solid rgba(242,184,75,0.4); border-radius: 8px; padding: 10px 12px; margin-bottom: 10px;">
                        <div style="color: #F2B84B; font-weight: 700; margin-bottom: 4px;">Share Preview (Visible to Faculty upon submission):</div>
                        <div style="color: #BBC7D8; margin-bottom: 4px;">Lesson: <strong style="color: #F4F7FC;"><?php echo esc_html($lesson['title']); ?></strong> · Timestamp: <strong id="cnm-doubt-preview-time" style="color: #F2B84B;">00:00</strong></div>
                        <div id="cnm-doubt-preview-title" style="font-weight: 600; color: #F4F7FC;"></div>
                        <div id="cnm-doubt-preview-body" style="color: #BBC7D8; margin-top: 2px;"></div>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <span id="cnm-doubt-local-draft-badge" class="mini" style="color: #BBC7D8;">Private draft until submitted</span>
                        <div style="display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap;">
                            <button type="button" id="cnm-btn-preview-doubt" class="btn">Preview Share</button>
                            <button type="button" id="cnm-btn-discard-doubt" class="btn" style="display: none; color: #f87171;" title="Discard local pending request. Does not delete any records that may have already been saved on the server.">Discard Pending Request</button>
                            <button type="button" id="cnm-btn-cancel-doubt" class="btn">Cancel</button>
                            <button type="button" id="cnm-btn-submit-doubt" class="btn primary">Submit Doubt</button>
                        </div>
                    </div>
                </div>

                <!-- Existing Doubts List -->
                <div id="cnm-doubts-list-container" data-no-i18n="1" style="margin-top: 16px; display: flex; flex-direction: column; gap: 10px;">
                    <?php if (!empty($doubts)): ?>
                        <?php foreach ($doubts as $d):
                            $dId = (int) ($d['id'] ?? 0);
                            $dStatus = strtolower((string) ($d['status'] ?? 'open'));
                            $dReplies = !empty($d['replies']) && is_array($d['replies']) ? $d['replies'] : [];
                        ?>
                            <div id="student-doubt-<?php echo esc_attr($dId); ?>" class="cnm-student-doubt-card cnm-doubt-row" data-doubt-id="<?php echo esc_attr($dId); ?>" style="background: #070E1B; border: 1px solid var(--line); border-radius: 6px; padding: 10px 12px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                                    <strong style="color: var(--text);"><?php echo esc_html($d['title']); ?></strong>
                                    <span class="tag <?php echo $dStatus === 'answered' ? 'gold' : ''; ?> cnm-doubt-status-pill"><?php echo esc_html(strtoupper($dStatus)); ?></span>
                                </div>
                                <p class="mini" style="margin: 0 0 8px 0;"><?php echo esc_html(wp_strip_all_tags(mb_strimwidth((string) ($d['content'] ?? ''), 0, 110, '...'))); ?></p>
                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                                    <button type="button" class="btn sm cnm-btn-toggle-student-thread" data-doubt-id="<?php echo esc_attr($dId); ?>">View Thread (<?php echo count($dReplies); ?>)</button>
                                    <button type="button" class="btn sm cnm-btn-open-doubt-in-drawer" data-doubt-id="<?php echo esc_attr($dId); ?>">Open in Drawer</button>
                                </div>
                                <div id="student-thread-<?php echo esc_attr($dId); ?>" class="cnm-student-thread-box" style="display: none; margin-top: 10px; padding-top: 10px; border-top: 1px solid #2B3B52;">
                                    <div class="mini" style="color: #F4F7FC; margin-bottom: 8px; white-space: pre-wrap;"><?php echo esc_html($d['content'] ?? ''); ?></div>
                                    <div class="cnm-student-thread-replies" style="display: flex; flex-direction: column; gap: 8px; margin-bottom: 10px;">
                                        <?php if (empty($dReplies)): ?>
                                            <div class="mini" style="color: #9FB0C7;">Submitted &middot; Awaiting faculty reply.</div>
                                        <?php else: ?>
                                            <?php foreach ($dReplies as $rep):
                                                $isInstr = !empty($rep['is_instructor_reply']);
                                            ?>
                                                <div style="background: <?php echo $isInstr ? 'rgba(242, 184, 75, 0.08)' : '#111A2B'; ?>; border: 1px solid <?php echo $isInstr ? 'rgba(242, 184, 75, 0.35)' : '#2B3B52'; ?>; border-radius: 6px; padding: 8px 10px;">
                                                    <div class="mini" style="font-weight: 700; color: <?php echo $isInstr ? '#F2B84B' : '#BBC7D8'; ?>; margin-bottom: 2px;">
                                                        <?php echo $isInstr ? 'Faculty / Support Reply' : 'Your Follow-up'; ?>
                                                    </div>
                                                    <div class="mini" style="color: #F4F7FC; white-space: pre-wrap;"><?php echo esc_html($rep['content'] ?? ''); ?></div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($dStatus !== 'resolved'): ?>
                                        <button type="button" class="btn sm primary cnm-btn-student-resolve" data-doubt-id="<?php echo esc_attr($dId); ?>">Mark Resolved</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    </div><!-- /#cnm-lesson-workspace-main -->

    <!-- Saved Moments & Doubts Contextual Drawer (RECONNECT Slice 3) -->
    <div id="cnm-reconnect-drawer"
         class="cnm-reconnect-drawer"
         role="dialog"
         aria-modal="false"
         aria-label="Saved Moments and Doubts Drawer"
         aria-hidden="true"
         hidden
         inert>
        <div class="cnm-drawer-header" style="display: flex; justify-content: space-between; align-items: center; gap: 10px; border-bottom: 1px solid #2B3B52; padding-bottom: 12px; margin-bottom: 14px;">
            <div style="min-width: 0;">
                <div class="eyebrow">RECONNECT WORKSPACE</div>
                <h3 style="margin: 2px 0 0 0; color: #F4F7FC; font-size: 18px;">Saved Moments &amp; Doubts</h3>
            </div>
            <button type="button" id="cnm-btn-close-reconnect-drawer" class="btn" aria-label="Close Saved Moments and Doubts drawer">&times; Close</button>
        </div>

        <!-- Unsaved Draft Close Guard (Slice 3 Section 6) -->
        <div id="cnm-drawer-unsaved-close-guard"
             role="alertdialog"
             aria-label="Unsaved private draft changes"
             style="display: none; background: #070E1B; border: 1px solid #F2B84B; border-radius: 8px; padding: 14px; margin-bottom: 14px;">
            <strong style="display: block; color: #F2B84B; margin-bottom: 6px; font-size: 15px;">You have unsaved changes in your private doubt draft.</strong>
            <p class="mini" style="margin: 0 0 12px 0; color: #BBC7D8; font-size: 14px;">Choose how you would like to proceed before closing the drawer:</p>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <button type="button" id="cnm-btn-guard-keep-editing" class="btn primary">Keep editing</button>
                <button type="button" id="cnm-btn-guard-save-and-close" class="btn">Save draft and close</button>
                <button type="button" id="cnm-btn-guard-discard-and-close" class="btn" style="color: #f87171;">Discard changes</button>
            </div>
        </div>

        <!-- Primary Drawer Tabs: Saved / Doubts -->
        <div role="tablist" aria-label="Saved Moments and Doubts views" style="display: flex; gap: 8px; margin-bottom: 14px;">
            <button type="button"
                    role="tab"
                    id="cnm-drawer-tab-moments"
                    aria-selected="true"
                    aria-controls="cnm-drawer-pane-moments"
                    class="btn primary cnm-drawer-tab-btn"
                    data-drawer-tab="moments"
                    style="flex: 1; justify-content: center;">
                Saved (<span id="cnm-drawer-saved-count"><?php echo count($lessonBookmarks); ?></span>)
            </button>
            <button type="button"
                    role="tab"
                    id="cnm-drawer-tab-doubts"
                    aria-selected="false"
                    aria-controls="cnm-drawer-pane-doubts"
                    class="btn cnm-drawer-tab-btn"
                    data-drawer-tab="doubts"
                    style="flex: 1; justify-content: center;">
                Doubts (<span id="cnm-drawer-doubts-count"><?php echo count($doubts); ?></span>)
            </button>
        </div>

        <!-- Drawer Tab 1: Saved References (Video Moments, Concept Visuals, Formulas, Handbook Sections) -->
        <div id="cnm-drawer-pane-moments" role="tabpanel" aria-labelledby="cnm-drawer-tab-moments">
            <div role="group" aria-label="Filter saved references by type" style="display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px;">
                <button type="button" class="btn primary sm cnm-drawer-filter-btn" data-filter="all">All</button>
                <button type="button" class="btn sm cnm-drawer-filter-btn" data-filter="video_moment">Video Moments</button>
                <button type="button" class="btn sm cnm-drawer-filter-btn" data-filter="concept_visual">Visuals</button>
                <button type="button" class="btn sm cnm-drawer-filter-btn" data-filter="formula_resource">Formulas</button>
                <button type="button" class="btn sm cnm-drawer-filter-btn" data-filter="handbook_section">Handbook</button>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 12px;">
                <button type="button" id="cnm-drawer-save-current-moment-btn" class="btn" style="width: 100%; justify-content: center;">
                    + Save current video moment
                </button>
            </div>

            <div id="cnm-drawer-saved-status-msg" role="status" aria-live="polite" style="display: none; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 10px 12px; margin-bottom: 12px; font-size: 14px; color: #F4F7FC;"></div>

            <p class="mini" style="margin: 0 0 12px 0; color: #BBC7D8; font-size: 14px;">
                Opening a saved reference takes you directly to that timestamp or resource. Removing a reference never alters your coverage, checkpoints, or doubts.
            </p>

            <div id="cnm-drawer-moments-items" style="display: flex; flex-direction: column; gap: 10px;">
                <?php if (empty($lessonBookmarks)): ?>
                    <div id="cnm-drawer-moments-empty" class="mini" style="padding: 16px; text-align: center; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; font-size: 14px;">
                        No saved moments or resource references in this lesson yet.
                    </div>
                <?php else: ?>
                    <?php foreach ($lessonBookmarks as $bm):
                        $bmId = (int) ($bm['id'] ?? 0);
                        $bmTs = (int) ($bm['timestamp_seconds'] ?? 0);
                        $bmRefType = (string) ($bm['reference_type'] ?? 'video_moment');
                        $bmSourceId = (string) ($bm['source_id'] ?? ('t_' . $bmTs));
                        $bmSourceTitle = (string) ($bm['source_title'] ?? '');
                        $rawBmCtx = $bm['source_context'] ?? '';
                        $bmSourceCtx = is_array($rawBmCtx)
                            ? (string) ($rawBmCtx['summary'] ?? $rawBmCtx['source_title'] ?? '')
                            : (string) $rawBmCtx;
                        $bmSourceStatus = (string) ($bm['source_status'] ?? 'available');
                        $bmStatusMsg = (string) ($bm['source_status_message'] ?? '');
                        $bmTitle = !empty($bm['title']) ? (string) $bm['title'] : sprintf('Moment at %02d:%02d', floor($bmTs / 60), $bmTs % 60);
                        $bmNote = (string) ($bm['note'] ?? '');
                        $isResRef = ($bmRefType !== 'video_moment');

                        $typeBadgeLabel = 'Video Moment';
                        $openBtnLabel = '▶ ' . gmdate('i:s', max(0, $bmTs));
                        if ($bmRefType === 'concept_visual') {
                            $typeBadgeLabel = 'Concept Visual';
                            $openBtnLabel = 'Open Visual';
                        } elseif ($bmRefType === 'formula_resource') {
                            $typeBadgeLabel = 'Formula';
                            $openBtnLabel = 'Open Formula';
                        } elseif ($bmRefType === 'handbook_section') {
                            $typeBadgeLabel = 'Handbook Section';
                            $openBtnLabel = 'Open Section';
                        }
                        $canOpenSource = !in_array($bmSourceStatus, ['removed', 'unavailable'], true);
                    ?>
                        <div class="cnm-drawer-moment-card"
                             data-bookmark-id="<?php echo esc_attr($bmId); ?>"
                             data-reference-type="<?php echo esc_attr($bmRefType); ?>"
                             data-source-id="<?php echo esc_attr($bmSourceId); ?>"
                             data-source-title="<?php echo esc_attr($bmSourceTitle); ?>"
                             data-source-context="<?php echo esc_attr($bmSourceCtx); ?>"
                             data-source-status="<?php echo esc_attr($bmSourceStatus); ?>"
                             data-timestamp="<?php echo esc_attr($bmTs); ?>"
                             data-kind="<?php echo $isResRef ? 'resource' : 'moment'; ?>"
                             style="background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 12px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 6px;">
                                <span class="tag"><?php echo esc_html($typeBadgeLabel); ?></span>
                                <?php if ($bmSourceStatus === 'revised'): ?>
                                    <span class="tag gold cnm-bm-source-status-badge" data-status="revised">Updated</span>
                                <?php elseif ($bmSourceStatus === 'removed'): ?>
                                    <span class="tag cnm-bm-source-status-badge" data-status="removed" style="color: #f87171; border-color: rgba(248,113,113,0.4);">Removed</span>
                                <?php elseif ($bmSourceStatus === 'unavailable'): ?>
                                    <span class="tag cnm-bm-source-status-badge" data-status="unavailable" style="color: #F2B84B; border-color: rgba(242,184,75,0.4);">Unavailable</span>
                                <?php endif; ?>
                            </div>

                            <div style="margin-bottom: 6px;">
                                <strong class="cnm-drawer-bm-label" style="display: block; color: #F4F7FC; font-size: 15px; word-break: break-word;"><?php echo esc_html($bmTitle); ?></strong>
                                <?php if ($bmSourceTitle !== '' && $bmSourceTitle !== $bmTitle): ?>
                                    <div class="mini cnm-drawer-bm-source-title" style="color: #9FB0C7; font-size: 13px;">Source: <?php echo esc_html($bmSourceTitle); ?></div>
                                <?php endif; ?>
                                <?php if ($bmNote !== ''): ?>
                                    <div class="mini cnm-drawer-bm-note" style="color: #BBC7D8; margin-top: 2px; font-size: 13px;"><?php echo esc_html($bmNote); ?></div>
                                <?php endif; ?>
                            </div>

                            <?php if ($bmSourceStatus !== 'available' && $bmStatusMsg !== ''): ?>
                                <div class="cnm-bm-source-status-notice mini" style="background: rgba(242, 184, 75, 0.08); border: 1px solid rgba(242, 184, 75, 0.35); border-radius: 6px; padding: 8px 10px; margin-bottom: 8px; color: #BBC7D8; font-size: 13px;">
                                    <?php echo esc_html($bmStatusMsg); ?>
                                </div>
                            <?php endif; ?>

                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap;">
                                <button type="button"
                                        class="btn sm cnm-drawer-open-ref-btn cnm-drawer-seek-btn"
                                        data-bookmark-id="<?php echo esc_attr($bmId); ?>"
                                        data-reference-type="<?php echo esc_attr($bmRefType); ?>"
                                        data-source-id="<?php echo esc_attr($bmSourceId); ?>"
                                        data-timestamp="<?php echo esc_attr($bmTs); ?>"
                                        <?php echo $canOpenSource ? '' : 'disabled aria-disabled="true"'; ?>
                                        style="color: #F2B84B;">
                                    <?php echo esc_html($openBtnLabel); ?>
                                </button>
                                <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                    <button type="button"
                                            class="btn sm cnm-drawer-ask-ref-btn"
                                            data-bookmark-id="<?php echo esc_attr($bmId); ?>"
                                            data-reference-type="<?php echo esc_attr($bmRefType); ?>"
                                            data-source-id="<?php echo esc_attr($bmSourceId); ?>"
                                            data-source-title="<?php echo esc_attr($bmSourceTitle ?: $bmTitle); ?>"
                                            data-source-context="<?php echo esc_attr($bmSourceCtx); ?>"
                                            data-timestamp="<?php echo esc_attr($bmTs); ?>">
                                        Ask doubt
                                    </button>
                                    <button type="button" class="btn sm cnm-drawer-edit-label-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>">✎ Label</button>
                                    <button type="button" class="btn sm cnm-drawer-request-delete-bm-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>" style="color: #f87171;">Remove</button>
                                </div>
                            </div>

                            <div class="cnm-drawer-label-editor" style="display: none; flex-direction: column; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px solid #2B3B52;">
                                <label class="mini" style="color: #BBC7D8; font-size: 13px;">Personal label</label>
                                <input type="text" class="cnm-drawer-label-input" value="<?php echo esc_attr($bmTitle); ?>" aria-label="Personal bookmark label">
                                <div style="display: flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap;">
                                    <button type="button" class="btn sm cnm-drawer-cancel-label-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>">Cancel</button>
                                    <button type="button" class="btn primary sm cnm-drawer-save-label-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>">Save label</button>
                                </div>
                            </div>

                            <div class="cnm-drawer-delete-confirm" style="display: none; flex-direction: column; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px solid rgba(248,113,113,0.35);">
                                <div class="mini" style="color: #F4F7FC; font-size: 13px;">Remove this saved reference? Your lesson coverage, checkpoints, and doubts will not be affected.</div>
                                <div style="display: flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap;">
                                    <button type="button" class="btn sm cnm-drawer-cancel-delete-bm-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>">Keep reference</button>
                                    <button type="button" class="btn sm cnm-drawer-confirm-delete-bm-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>" style="background: rgba(239,68,68,0.2); border-color: rgba(239,68,68,0.5); color: #f87171;">Confirm remove</button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Drawer Tab 2: Private Doubt Drafts, Explicit Submission & Replies -->
        <div id="cnm-drawer-pane-doubts" role="tabpanel" aria-labelledby="cnm-drawer-tab-doubts" style="display: none;">
            <!-- Recovery / Session Expiry / Access / Storage Notice Banner -->
            <div id="cnm-drawer-doubt-recovery-banner"
                 role="alert"
                 style="display: none; background: rgba(242, 184, 75, 0.1); border: 1px solid #F2B84B; border-radius: 8px; padding: 12px; margin-bottom: 12px;">
                <strong id="cnm-drawer-recovery-title" style="display: block; color: #F2B84B; margin-bottom: 4px; font-size: 14px;"></strong>
                <p id="cnm-drawer-recovery-message" class="mini" style="margin: 0 0 8px 0; color: #F4F7FC; font-size: 14px;"></p>
                <div id="cnm-drawer-recovery-actions" style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" id="cnm-btn-copy-expired-draft" class="btn sm primary" style="display: none;">Copy draft text</button>
                    <button type="button" id="cnm-btn-dismiss-recovery-banner" class="btn sm">Dismiss</button>
                </div>
                <textarea id="cnm-expired-draft-copy-fallback"
                          readonly
                          aria-label="Recoverable draft text for manual copy"
                          style="display: none; width: 100%; margin-top: 8px; font-size: 14px;"
                          rows="3"></textarea>
            </div>

            <!-- Uncertain Submission Reconciliation Box (Slice 3 Section 6) -->
            <div id="cnm-drawer-uncertain-submission-box"
                 role="region"
                 aria-label="Uncertain submission recovery"
                 style="display: none; background: #070E1B; border: 1px solid #F2B84B; border-radius: 8px; padding: 12px; margin-bottom: 12px;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 6px;">
                    <strong style="color: #F2B84B; font-size: 14px;">Submission response interrupted</strong>
                    <span id="cnm-uncertain-op-badge" class="tag gold">Checking</span>
                </div>
                <p id="cnm-uncertain-status-text" class="mini" style="margin: 0 0 8px 0; color: #BBC7D8; font-size: 14px;">
                    Your submission request was sent, but the connection closed before confirmation arrived. Your original submitted question is preserved below.
                </p>
                <div style="background: #111A2B; border: 1px solid #2B3B52; border-radius: 6px; padding: 8px 10px; margin-bottom: 8px;">
                    <div class="mini" style="color: #9FB0C7; font-size: 12px;">Original submitted question payload:</div>
                    <strong id="cnm-uncertain-original-title" style="display: block; color: #F4F7FC; font-size: 14px;"></strong>
                    <div id="cnm-uncertain-original-note" class="mini" style="color: #BBC7D8; font-size: 13px;"></div>
                </div>
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" id="cnm-btn-reconcile-submission" class="btn sm primary">Check submission status</button>
                    <button type="button" id="cnm-btn-retry-uncertain-submission" class="btn sm">Retry original submission</button>
                    <button type="button" id="cnm-btn-dismiss-uncertain-submission" class="btn sm">Hide notice</button>
                    <button type="button" id="cnm-btn-abandon-uncertain-submission" class="btn sm" style="color: #f87171;">Abandon &amp; start new</button>
                </div>
            </div>

            <!-- Compact recovery bar when uncertain submission notice is hidden -->
            <div id="cnm-drawer-uncertain-hidden-pill"
                 role="region"
                 aria-label="Hidden pending submission recovery"
                 style="display: none; background: #070E1B; border: 1px solid rgba(242,184,75,0.5); border-radius: 8px; padding: 8px 12px; margin-bottom: 12px; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                <span class="mini" style="color: #F2B84B; font-size: 13px;">1 unresolved submission preserved (<span id="cnm-uncertain-pill-op-id"></span>)</span>
                <button type="button" id="cnm-btn-restore-uncertain-submission" class="btn sm primary">Show recovery options</button>
            </div>

            <div style="display: flex; gap: 8px; margin-bottom: 12px;">
                <button type="button" id="cnm-drawer-new-doubt-btn" class="btn primary" style="width: 100%; justify-content: center;">
                    + Ask about current moment or resource
                </button>
            </div>

            <!-- Private Doubt Composer + Explicit Submission Preview -->
            <div id="cnm-drawer-doubt-composer" style="display: none; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 14px; margin-bottom: 14px;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                    <span id="cnm-drawer-composer-state-badge" class="tag" style="color: #38bdf8; border-color: rgba(56,189,248,0.4);">Private draft</span>
                    <span id="cnm-drawer-composer-fork-notice" class="mini" style="display: none; color: #F2B84B; font-size: 12px;">New draft (preserving pending submission separately)</span>
                </div>

                <!-- Captured Context Pill (Locked when draft opens) -->
                <div id="cnm-drawer-composer-context-pill"
                     data-ref-type="video_moment"
                     data-source-id="t_0"
                     data-timestamp="0"
                     style="background: #111A2B; border: 1px solid #2B3B52; border-radius: 6px; padding: 8px 10px; margin-bottom: 10px;">
                    <div style="font-size: 13px; color: #F2B84B; font-weight: 600;">
                        Linked Reference: <span id="cnm-drawer-composer-context-label"><?php echo esc_html($lesson['title']); ?> @ 00:00</span>
                    </div>
                    <div class="mini" style="color: #9FB0C7; font-size: 12px; margin-top: 2px;">
                        Captured when draft opened &middot; Playback or tab changes will not overwrite this reference.
                    </div>
                </div>

                <div id="cnm-drawer-composer-error" role="alert" style="display: none; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.35); color: #f87171; border-radius: 6px; padding: 8px 10px; margin-bottom: 10px; font-size: 14px;"></div>
                <div id="cnm-drawer-composer-status" role="status" aria-live="polite" style="display: none; background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.35); color: #34d399; border-radius: 6px; padding: 8px 10px; margin-bottom: 10px; font-size: 14px;"></div>

                <div id="cnm-drawer-composer-fields">
                    <label for="cnm-drawer-doubt-title" class="mini" style="display: block; color: #F4F7FC; font-weight: 600; margin-bottom: 4px; font-size: 14px;">Your question *</label>
                    <textarea id="cnm-drawer-doubt-title" rows="2" placeholder="State the exact concept, step, or formula question..."></textarea>

                    <label for="cnm-drawer-doubt-context-note" class="mini" style="display: block; color: #BBC7D8; font-weight: 600; margin-bottom: 4px; font-size: 14px;">What you tried / optional context</label>
                    <textarea id="cnm-drawer-doubt-context-note" rows="3" placeholder="Optional: share your working, assumption, or where the derivation felt unclear..."></textarea>
                </div>

                <!-- Explicit Submission Preview (Slice 3 Section 4) -->
                <div id="cnm-drawer-submission-preview" style="display: none; background: #111A2B; border: 1px solid rgba(242,184,75,0.5); border-radius: 8px; padding: 12px; margin-bottom: 12px;">
                    <div style="color: #F2B84B; font-weight: 700; font-size: 14px; margin-bottom: 8px;">Submission Preview &amp; Privacy Summary</div>
                    <div style="margin-bottom: 6px; font-size: 14px;">
                        <span style="color: #9FB0C7;">Recipient:</span>
                        <strong id="cnm-preview-recipient-role" style="color: #F4F7FC;">Subject Faculty &amp; Authorized Academic Support</strong>
                    </div>
                    <div style="margin-bottom: 6px; font-size: 14px;">
                        <span style="color: #9FB0C7;">Lesson &amp; Source Context:</span>
                        <strong id="cnm-preview-source-context-text" style="color: #F4F7FC;"></strong>
                    </div>
                    <div style="background: #070E1B; border: 1px solid #2B3B52; border-radius: 6px; padding: 8px 10px; margin-bottom: 8px;">
                        <div style="font-weight: 600; color: #F4F7FC; font-size: 14px;" id="cnm-preview-question-text"></div>
                        <div style="color: #BBC7D8; font-size: 13px; margin-top: 4px; white-space: pre-wrap;" id="cnm-preview-context-note-text"></div>
                    </div>
                    <div class="mini" style="color: #BBC7D8; font-size: 13px; line-height: 1.45; margin-bottom: 10px;">
                        <strong style="color: #34d399;">Included:</strong> Your question, optional context note, and linked lesson/resource reference.<br>
                        <strong style="color: #F2B84B;">Excluded:</strong> Unsubmitted private drafts, personal saved-moment labels, and private lesson notes. Parent accounts cannot view your doubt text.
                    </div>
                    <div style="display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap;">
                        <button type="button" id="cnm-btn-back-from-preview" class="btn">Edit draft</button>
                        <button type="button" id="cnm-btn-confirm-submit-doubt" class="btn primary">Submit question</button>
                    </div>
                </div>

                <div id="cnm-drawer-composer-actions" style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                        <button type="button" id="cnm-btn-save-private-draft" class="btn">Save private draft</button>
                        <button type="button" id="cnm-btn-open-submission-preview" class="btn primary">Review &amp; submit</button>
                    </div>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                        <button type="button" id="cnm-btn-discard-private-draft" class="btn" style="color: #f87171;">Discard draft</button>
                        <button type="button" id="cnm-btn-close-composer" class="btn">Close</button>
                    </div>
                </div>
            </div>

            <!-- Saved Private Drafts List -->
            <div id="cnm-drawer-drafts-section" style="margin-bottom: 16px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <strong style="color: #F4F7FC; font-size: 14px;">Private Drafts (<span id="cnm-drawer-drafts-count"><?php echo count($doubtDrafts); ?></span>)</strong>
                    <span class="mini" style="color: #9FB0C7; font-size: 12px;">Visible only to you</span>
                </div>
                <div id="cnm-drawer-drafts-list" style="display: flex; flex-direction: column; gap: 8px;">
                    <?php if (empty($doubtDrafts)): ?>
                        <div id="cnm-drawer-drafts-empty" class="mini" style="padding: 10px 12px; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; color: #9FB0C7; font-size: 13px;">
                            No saved private drafts for this lesson.
                        </div>
                    <?php else: ?>
                        <?php foreach ($doubtDrafts as $dr):
                            $drUid = (string) ($dr['draft_uid'] ?? '');
                            $drRefType = (string) ($dr['reference_type'] ?? 'video_moment');
                            $drSourceId = (string) ($dr['source_id'] ?? 't_0');
                            $drSourceTitle = (string) ($dr['source_title'] ?? '');
                            $rawDrCtx = $dr['source_context'] ?? '';
                            $drSourceCtx = is_array($rawDrCtx)
                                ? (string) ($rawDrCtx['summary'] ?? $rawDrCtx['source_title'] ?? '')
                                : (string) $rawDrCtx;
                            $drTs = (int) ($dr['timestamp_seconds'] ?? 0);
                            $drTitle = (string) ($dr['title'] ?? '');
                            $drNote = (string) ($dr['context_note'] ?? '');
                        ?>
                            <div class="cnm-drawer-draft-card"
                                 data-draft-uid="<?php echo esc_attr($drUid); ?>"
                                 data-reference-type="<?php echo esc_attr($drRefType); ?>"
                                 data-source-id="<?php echo esc_attr($drSourceId); ?>"
                                 data-source-title="<?php echo esc_attr($drSourceTitle); ?>"
                                 data-source-context="<?php echo esc_attr($drSourceCtx); ?>"
                                 data-timestamp="<?php echo esc_attr($drTs); ?>"
                                 data-title="<?php echo esc_attr($drTitle); ?>"
                                 data-context-note="<?php echo esc_attr($drNote); ?>"
                                 style="background: #070E1B; border: 1px solid rgba(56,189,248,0.35); border-radius: 8px; padding: 12px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 6px;">
                                    <span class="tag" style="color: #38bdf8; border-color: rgba(56,189,248,0.4);">Private draft</span>
                                    <span class="mini" style="color: #9FB0C7; font-size: 12px;"><?php echo esc_html($drSourceTitle ?: gmdate('i:s', max(0, $drTs))); ?></span>
                                </div>
                                <strong style="display: block; color: #F4F7FC; font-size: 14px; margin-bottom: 4px;"><?php echo esc_html($drTitle ?: '(Untitled draft)'); ?></strong>
                                <?php if ($drNote !== ''): ?>
                                    <p class="mini" style="margin: 0 0 8px 0; color: #BBC7D8; font-size: 13px;"><?php echo esc_html($drNote); ?></p>
                                <?php endif; ?>
                                <div style="display: flex; justify-content: flex-end; gap: 6px; flex-wrap: wrap;">
                                    <button type="button" class="btn sm primary cnm-btn-resume-draft" data-draft-uid="<?php echo esc_attr($drUid); ?>">Resume draft</button>
                                    <button type="button" class="btn sm cnm-btn-delete-draft" data-draft-uid="<?php echo esc_attr($drUid); ?>" style="color: #f87171;">Discard</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Submitted Questions & Contextual Reply Threads -->
            <div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <strong style="color: #F4F7FC; font-size: 14px;">Submitted Questions &amp; Replies</strong>
                </div>
                <div id="cnm-drawer-doubts-list" style="display: flex; flex-direction: column; gap: 10px;">
                    <?php if (empty($doubts)): ?>
                        <div id="cnm-drawer-doubts-empty" class="mini" style="padding: 16px; text-align: center; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; font-size: 14px;">
                            No questions submitted for this lesson yet.
                        </div>
                    <?php else: ?>
                        <?php foreach ($doubts as $d):
                            $dId = (int) ($d['id'] ?? 0);
                            $dTs = (int) ($d['timestamp_seconds'] ?? $d['video_timestamp_seconds'] ?? 0);
                            $dRefType = (string) ($d['reference_type'] ?? 'video_moment');
                            $dSourceId = (string) ($d['source_id'] ?? ('t_' . $dTs));
                            $dSourceTitle = (string) ($d['source_title'] ?? '');
                            $dContextNote = (string) ($d['context_note'] ?? '');
                            $dStatus = strtolower((string) ($d['status'] ?? 'open'));
                            $dReplies = !empty($d['replies']) && is_array($d['replies']) ? $d['replies'] : [];

                            $statusBadgeText = 'Submitted · Awaiting reply';
                            if ($dStatus === 'answered') {
                                $statusBadgeText = 'Reply available';
                            } elseif ($dStatus === 'resolved') {
                                $statusBadgeText = 'Resolved by student';
                            } elseif ($dStatus === 'reopened') {
                                $statusBadgeText = 'Submitted · Awaiting reply';
                            }

                            $sourceOpenLabel = '▶ ' . gmdate('i:s', max(0, $dTs));
                            if ($dRefType === 'concept_visual') {
                                $sourceOpenLabel = 'Open Visual';
                            } elseif ($dRefType === 'formula_resource') {
                                $sourceOpenLabel = 'Open Formula';
                            } elseif ($dRefType === 'handbook_section') {
                                $sourceOpenLabel = 'Open Section';
                            }
                        ?>
                            <div class="cnm-drawer-doubt-card"
                                 data-doubt-id="<?php echo esc_attr($dId); ?>"
                                 data-status="<?php echo esc_attr($dStatus); ?>"
                                 data-reference-type="<?php echo esc_attr($dRefType); ?>"
                                 data-source-id="<?php echo esc_attr($dSourceId); ?>"
                                 data-timestamp="<?php echo esc_attr($dTs); ?>"
                                 style="background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 12px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 6px;">
                                    <span class="tag <?php echo $dStatus === 'answered' ? 'gold' : ''; ?> cnm-drawer-doubt-status-tag" data-status="<?php echo esc_attr($dStatus); ?>">
                                        <?php echo esc_html($statusBadgeText); ?>
                                    </span>
                                    <button type="button"
                                            class="btn sm cnm-drawer-open-ref-btn cnm-drawer-seek-btn"
                                            data-reference-type="<?php echo esc_attr($dRefType); ?>"
                                            data-source-id="<?php echo esc_attr($dSourceId); ?>"
                                            data-timestamp="<?php echo esc_attr($dTs); ?>"
                                            style="color: #F2B84B;">
                                        <?php echo esc_html($sourceOpenLabel); ?>
                                    </button>
                                </div>
                                <strong style="display: block; color: #F4F7FC; font-size: 15px; margin-bottom: 4px;"><?php echo esc_html($d['title']); ?></strong>
                                <?php if ($dSourceTitle !== ''): ?>
                                    <div class="mini" style="color: #9FB0C7; font-size: 12px; margin-bottom: 4px;">Context: <?php echo esc_html($dSourceTitle); ?></div>
                                <?php endif; ?>
                                <p class="mini" style="margin: 0 0 8px 0; color: #BBC7D8; font-size: 14px; white-space: pre-wrap;"><?php echo esc_html($d['content']); ?></p>

                                <!-- Contextual Reply Thread -->
                                <div class="cnm-drawer-doubt-thread" data-doubt-id="<?php echo esc_attr($dId); ?>" style="border-top: 1px solid #2B3B52; padding-top: 8px; margin-top: 8px; margin-bottom: 8px; display: flex; flex-direction: column; gap: 8px;">
                                    <?php if (empty($dReplies)): ?>
                                        <div class="mini cnm-drawer-thread-empty" style="color: #9FB0C7; font-size: 13px;">No replies yet. Your question is in the faculty queue.</div>
                                    <?php else: ?>
                                        <?php foreach ($dReplies as $rep):
                                            $isInstr = !empty($rep['is_instructor_reply']);
                                        ?>
                                            <div class="cnm-drawer-reply-item" data-is-instructor="<?php echo $isInstr ? '1' : '0'; ?>" style="background: <?php echo $isInstr ? 'rgba(242, 184, 75, 0.08)' : '#111A2B'; ?>; border: 1px solid <?php echo $isInstr ? 'rgba(242, 184, 75, 0.35)' : '#2B3B52'; ?>; border-radius: 6px; padding: 8px 10px;">
                                                <div class="mini" style="font-weight: 700; color: <?php echo $isInstr ? '#F2B84B' : '#BBC7D8'; ?>; font-size: 12px; margin-bottom: 2px;">
                                                    <?php echo $isInstr ? 'Faculty / Academic Support Reply' : 'Your Follow-up'; ?>
                                                </div>
                                                <div class="mini" style="color: #F4F7FC; font-size: 14px; white-space: pre-wrap;"><?php echo esc_html($rep['content'] ?? ''); ?></div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>

                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap;">
                                    <button type="button" class="btn sm cnm-drawer-toggle-followup-btn" data-doubt-id="<?php echo esc_attr($dId); ?>">Ask follow-up</button>
                                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                        <?php if ($dStatus !== 'resolved'): ?>
                                            <button type="button" class="btn sm cnm-drawer-resolve-doubt-btn" data-doubt-id="<?php echo esc_attr($dId); ?>">✓ Mark resolved</button>
                                        <?php else: ?>
                                            <button type="button" class="btn sm cnm-drawer-reopen-doubt-btn" data-doubt-id="<?php echo esc_attr($dId); ?>">↻ Reopen</button>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="cnm-drawer-followup-box" data-doubt-id="<?php echo esc_attr($dId); ?>" style="display: none; flex-direction: column; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px solid #2B3B52;">
                                    <label class="mini" style="color: #BBC7D8; font-size: 13px;">Follow-up in this thread</label>
                                    <textarea class="cnm-drawer-followup-input" rows="2" placeholder="Add a follow-up question or clarification..."></textarea>
                                    <div style="display: flex; justify-content: flex-end; gap: 6px; flex-wrap: wrap;">
                                        <button type="button" class="btn sm cnm-drawer-cancel-followup-btn" data-doubt-id="<?php echo esc_attr($dId); ?>">Cancel</button>
                                        <button type="button" class="btn sm primary cnm-drawer-send-followup-btn" data-doubt-id="<?php echo esc_attr($dId); ?>">Send follow-up</button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
window.cnm_rest = { nonce: '<?php echo esc_js($rest_nonce ?? wp_create_nonce("wp_rest")); ?>' };
<?php if ($isReinforce): ?>
window.CNM_PRACTICE = <?php echo wp_json_encode([
    'enabled'             => true,
    'checkpointId'        => (int) ($checkpoint['checkpoint_id'] ?? 0),
    'attemptNumber'       => $practice['attempt_number'] ?? null,
    'completed'           => !empty($practice['completed']),
    'summary'             => $practice['summary'] ?? null,
    'firstAttemptSummary' => $practice['first_attempt_summary'] ?? null,
    'capturePending'      => (int) ($practice['capture_pending'] ?? 0),
    'reassessments'       => $practice['reassessments'] ?? [],
    'mediaMissing'        => $mediaMissing,
]); ?>;
<?php endif; ?>

document.addEventListener('DOMContentLoaded', function() {
    var playerWrapper = document.querySelector('.cnm-lms-player-container');
    if (!playerWrapper) return;

    var video = document.getElementById('cnm-lms-video-element');
    var videoContainer = document.getElementById('cnm-video-container');
    var watermarkEl = document.getElementById('cnmVideoWatermark');
    var activeHlsInstance = null;

    function attachCnmVideoSource(videoEl, streamUrl) {
        if (!videoEl || !streamUrl) return;
        var isHls = /\.m3u8(\?|$)/i.test(streamUrl);

        if (activeHlsInstance && typeof activeHlsInstance.destroy === 'function') {
            try { activeHlsInstance.destroy(); } catch (e) {}
            activeHlsInstance = null;
        }

        if (!isHls) {
            videoEl.src = streamUrl;
            return;
        }

        // 1. Native HLS support (Safari / iOS / Edge native)
        if (typeof videoEl.canPlayType === 'function' && videoEl.canPlayType('application/vnd.apple.mpegurl') !== '') {
            videoEl.src = streamUrl;
            return;
        }

        // 2. MSE HLS via window.Hls if already loaded
        function bindHlsJs() {
            if (window.Hls && typeof window.Hls.isSupported === 'function' && window.Hls.isSupported()) {
                activeHlsInstance = new window.Hls({ enableWorker: true, lowLatencyMode: false });
                activeHlsInstance.loadSource(streamUrl);
                activeHlsInstance.attachMedia(videoEl);
                return true;
            }
            return false;
        }

        if (bindHlsJs()) {
            return;
        }

        // 3. Optional dynamically configured local HLS.js bundle fallback, else native source fallback
        if (window.CNM_HLS_JS_URL && !document.querySelector('script[data-cnm-hls-loader="1"]')) {
            var hs = document.createElement('script');
            hs.src = window.CNM_HLS_JS_URL;
            hs.setAttribute('data-cnm-hls-loader', '1');
            hs.onload = function() {
                if (!bindHlsJs()) {
                    videoEl.src = streamUrl;
                }
            };
            hs.onerror = function() {
                videoEl.src = streamUrl;
            };
            document.head.appendChild(hs);
        } else {
            videoEl.src = streamUrl;
        }
    }

    if (video && video.getAttribute('data-is-hls') === '1') {
        var initialHlsUrl = video.getAttribute('data-stream-url') || '';
        if (initialHlsUrl) {
            attachCnmVideoSource(video, initialHlsUrl);
        }
    }

    // Dynamic Anti-Piracy Moving Watermark — repositions across corners every 18s during playback
    if (watermarkEl && video) {
        var wmPositions = [
            { top: '14px', right: '16px', bottom: 'auto', left: 'auto' },
            { top: 'auto', right: '16px', bottom: '20px', left: 'auto' },
            { top: 'auto', right: 'auto', bottom: '20px', left: '16px' },
            { top: '14px', right: 'auto', bottom: 'auto', left: '16px' },
            { top: '18%',  right: '18px', bottom: 'auto', left: 'auto' },
            { top: 'auto', right: 'auto', bottom: '22%',  left: '18px' }
        ];
        var wmIdx = 0;
        var wmTimer = null;

        function moveWatermarkPosition() {
            wmIdx = (wmIdx + 1) % wmPositions.length;
            var pos = wmPositions[wmIdx];
            watermarkEl.style.top = pos.top;
            watermarkEl.style.right = pos.right;
            watermarkEl.style.bottom = pos.bottom;
            watermarkEl.style.left = pos.left;
        }

        function startWatermarkRotation() {
            if (wmTimer) return;
            wmTimer = window.setInterval(function() {
                if (!video.paused && !video.ended) {
                    moveWatermarkPosition();
                }
            }, 18000);
        }

        function stopWatermarkRotation() {
            if (wmTimer) {
                window.clearInterval(wmTimer);
                wmTimer = null;
            }
        }

        video.addEventListener('play', startWatermarkRotation);
        video.addEventListener('pause', stopWatermarkRotation);
        video.addEventListener('ended', stopWatermarkRotation);
    }
    var playBtn = document.getElementById('cnm-btn-toggle-play');
    var completeBtn = document.getElementById('cnm-btn-complete-lesson');
    var scrubberFill = document.getElementById('cnm-scrubber-fill');
    var scrubberTrack = document.getElementById('cnm-scrubber-track');
    var timeReadout = document.getElementById('cnm-time-readout');
    var completionBadge = document.getElementById('cnm-completion-badge');
    var playbackStatus = document.getElementById('cnm-playback-status');

    var speedBtn = document.getElementById('cnm-btn-speed');
    var captionsBtn = document.getElementById('cnm-btn-captions');
    var fullscreenBtn = document.getElementById('cnm-btn-fullscreen');

    var btnSaveMoment = document.getElementById('cnm-btn-save-moment');
    var momentSaveStatus = document.getElementById('cnm-moment-save-status');
    var momentsList = document.getElementById('cnm-saved-moments-list');

    var lessonId = parseInt(playerWrapper.getAttribute('data-lesson-id'), 10);
    var studentId = parseInt(playerWrapper.getAttribute('data-student-id'), 10);
    var threshold = parseInt(playerWrapper.getAttribute('data-threshold'), 10);
    var savedPosition = parseInt(playerWrapper.getAttribute('data-saved-position') || '0', 10);
    var isCompleted = playerWrapper.getAttribute('data-is-completed') === '1';
    var restNonce = (typeof cnm_rest !== 'undefined' && cnm_rest.nonce) ? cnm_rest.nonce : '<?php echo esc_js($rest_nonce ?? wp_create_nonce("wp_rest")); ?>';

    // ------------------------------------------------------------------
    // Playback Heartbeats & Watched Coverage
    // ------------------------------------------------------------------
    var playbackSessionId = 'pb_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 10);
    var heartbeatSeq = 0;
    var heartbeatChain = Promise.resolve();
    var lastHeartbeatTime = 0;
    var lastPlayPos = 0;
    var segmentOpen = false;
    var accessLost = false;
    var mediaFailed = false;

    window.__cnmWaitForHeartbeatIdle = function() {
        return heartbeatChain;
    };

    function roundMediaDurationSeconds(s) {
        var n = parseFloat(s);
        if (isNaN(n) || !isFinite(n) || n <= 0) return 0;
        return Math.max(1, Math.round(n));
    }

    function formatTime(s) {
        if (isNaN(s) || s < 0 || !isFinite(s)) s = 0;
        var totalSec = Math.floor(s);
        var mins = Math.floor(totalSec / 60);
        var secs = totalSec % 60;
        return (mins < 10 ? '0' : '') + mins + ':' + (secs < 10 ? '0' : '') + secs;
    }

    function formatDuration(s) {
        var rounded = roundMediaDurationSeconds(s);
        if (rounded <= 0) return '--:--';
        return formatTime(rounded);
    }

    function setStatus(msg, tone) {
        if (!playbackStatus) return;
        if (!msg) { playbackStatus.style.display = 'none'; playbackStatus.textContent = ''; playbackStatus.removeAttribute('data-state'); return; }
        playbackStatus.textContent = msg;
        playbackStatus.setAttribute('data-state', tone || 'warning');
        playbackStatus.style.color = tone === 'error' ? '#f87171' : '#f0b36b';
        playbackStatus.style.display = 'block';
    }

    function setCompleteEnabled(enabled) {
        if (!completeBtn || isCompleted) return;
        completeBtn.disabled = !enabled;
        completeBtn.style.opacity = enabled ? '1' : '0.5';
        completeBtn.style.cursor = enabled ? 'pointer' : 'not-allowed';
    }

    function handleAccessLost() {
        accessLost = true;
        segmentOpen = false;
        if (video && !video.paused) video.pause();
        if (playBtn) playBtn.disabled = true;
        setCompleteEnabled(false);
        setStatus('Your access to this lesson is no longer active. Playback progress is not being saved.', 'error');
    }

    function enqueueHeartbeat(eventName, fixedPos) {
        if (accessLost || mediaFailed || !video) return heartbeatChain;
        lastHeartbeatTime = Date.now();
        heartbeatChain = heartbeatChain.then(function() {
            if (accessLost) return;
            var actualMediaPos = (video && typeof video.currentTime === 'number' && !isNaN(video.currentTime)) ? video.currentTime : 0;
            var pos = (typeof fixedPos === 'number') ? fixedPos : actualMediaPos;
            var dur = getEffectiveDuration();
            var hasFiniteDur = hasFiniteMediaDuration();
            heartbeatSeq += 1;
            return fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/progress', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    position_seconds: Math.round((pos || 0) * 100) / 100,
                    duration_seconds: (dur && isFinite(dur)) ? roundMediaDurationSeconds(dur) : 0,
                    student_id: studentId,
                    telemetry: {
                        event: eventName,
                        session_id: playbackSessionId,
                        seq: heartbeatSeq,
                        playback_rate: video.playbackRate || 1,
                        media_duration_seconds: hasFiniteDur ? Math.round(video.duration * 100) / 100 : 0
                    }
                })
            }).then(function(res) {
                if (res.status === 401 || res.status === 403) { handleAccessLost(); return null; }
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            }).then(function(data) {
                if (!data) return;
                if (!data.success || !data.progress) throw new Error('Progress was not acknowledged');
                var covPct = parseFloat(data.progress.coverage_percent !== undefined ? data.progress.coverage_percent : data.progress.progress_percent) || 0;
                var watchedSec = parseFloat(data.progress.watched_seconds || 0) || 0;
                playerWrapper.setAttribute('data-coverage-percent', String(covPct));
                playerWrapper.setAttribute('data-watched-seconds', String(Math.round(watchedSec * 100) / 100));
                if (data.progress.last_position_seconds !== undefined) {
                    playerWrapper.setAttribute('data-saved-position', String(parseInt(data.progress.last_position_seconds, 10) || 0));
                }
                if (!isCompleted && completionBadge) {
                    completionBadge.textContent = Math.round(covPct) + '% watched (Req: ' + threshold + '%)';
                }
                setCompleteEnabled(covPct >= threshold);
                if (covPct >= threshold) {
                    var rowViewing = document.getElementById('cnm-next-step-viewing-row');
                    if (rowViewing) {
                        rowViewing.setAttribute('data-viewing-state', 'completed');
                        var txtViewingEl = rowViewing.querySelector('.cnm-evidence-text');
                        if (txtViewingEl) txtViewingEl.textContent = 'Viewed · 100% coverage';
                    }
                }
                if (playbackStatus && playbackStatus.getAttribute('data-state') === 'save-failed') setStatus('');
            }).catch(function() {
                setStatus('Progress could not be saved. Watched time during connection loss is not credited. Please check your connection before continuing.', 'warning');
                if (playbackStatus) playbackStatus.setAttribute('data-state', 'save-failed');
            });
        });
        return heartbeatChain;
    }

    // ------------------------------------------------------------------
    // Add to Plan Modal Handler (Connected REFOCUS Journey)
    // ------------------------------------------------------------------
    var btnAddToPlan = document.getElementById('cnm-btn-add-to-plan');
    var dialogAddPlan = document.getElementById('cnm-dialog-add-plan');
    var btnCancelAddPlan = document.getElementById('cnm-btn-cancel-add-plan');
    var btnConfirmAddPlan = document.getElementById('cnm-btn-confirm-add-plan');
    var planSaveStatus = document.getElementById('cnm-plan-save-status');
    var planModalError = document.getElementById('cnm-plan-modal-error');
    var pendingPlanActionId = null;

    if (btnAddToPlan && dialogAddPlan) {
        btnAddToPlan.addEventListener('click', function() {
            if (planModalError) planModalError.style.display = 'none';
            pendingPlanActionId = 'plan_lesson_' + lessonId + '_' + studentId + '_' + Date.now();
            if (typeof dialogAddPlan.showModal === 'function') {
                dialogAddPlan.showModal();
            } else {
                dialogAddPlan.style.display = 'block';
            }
        });
    }

    if (btnCancelAddPlan && dialogAddPlan) {
        btnCancelAddPlan.addEventListener('click', function() {
            if (typeof dialogAddPlan.close === 'function') {
                dialogAddPlan.close();
            } else {
                dialogAddPlan.style.display = 'none';
            }
        });
    }

    if (btnConfirmAddPlan) {
        btnConfirmAddPlan.addEventListener('click', function() {
            var dateInput = document.getElementById('cnm-plan-modal-date');
            var durInput = document.getElementById('cnm-plan-modal-duration');
            var critInput = document.getElementById('cnm-plan-modal-criterion');

            var targetDate = dateInput ? dateInput.value.trim() : '';
            var durationMins = durInput ? (parseInt(durInput.value, 10) || 25) : 25;
            var criterionText = critInput ? critInput.value.trim() : '';

            if (!targetDate) {
                if (planModalError) {
                    planModalError.textContent = 'Please select a scheduled date.';
                    planModalError.style.display = 'block';
                }
                return;
            }

            btnConfirmAddPlan.disabled = true;
            btnConfirmAddPlan.textContent = 'Adding...';
            if (planModalError) planModalError.style.display = 'none';

            var lessonTitle = <?php echo json_encode($lesson['title'] ?? 'Lesson'); ?>;
            var subjectName = <?php echo json_encode($subjectName ?: 'General'); ?>;

            var payload = {
                title: lessonTitle,
                subject: subjectName,
                chapter: lessonTitle,
                task_type: <?php echo $isReinforce ? "'Practice'" : "'Theory'"; ?>,
                date: targetDate,
                duration: durationMins,
                completion_criterion: criterionText,
                source: 'lesson',
                source_id: lessonId,
                source_url: '/dashboard/courses/lesson/' + lessonId + '?return_to=plan',
                source_title: lessonTitle,
                action_id: pendingPlanActionId || ('plan_lesson_' + lessonId + '_' + studentId + '_' + Date.now())
            };

            fetch('/wp-json/cnm-dashboard/v1/plan/task/create', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify(payload)
            })
            .then(function(res) { return res.json().then(function(d) { return { ok: res.ok, data: d }; }); })
            .then(function(r) {
                btnConfirmAddPlan.disabled = false;
                btnConfirmAddPlan.textContent = 'Add to Plan →';
                if (r.ok && r.data && r.data.success) {
                    if (typeof dialogAddPlan.close === 'function') {
                        dialogAddPlan.close();
                    } else {
                        dialogAddPlan.style.display = 'none';
                    }
                    if (planSaveStatus) {
                        planSaveStatus.textContent = r.data.already_existed ? '✓ Already in Plan' : '✓ Added to Plan!';
                        planSaveStatus.style.display = 'inline';
                        setTimeout(function() { planSaveStatus.style.display = 'none'; }, 3000);
                    }
                } else {
                    if (planModalError) {
                        planModalError.textContent = (r.data && (r.data.message || r.data.error)) || 'Unable to add to plan.';
                        planModalError.style.display = 'block';
                    }
                }
            })
            .catch(function(err) {
                btnConfirmAddPlan.disabled = false;
                btnConfirmAddPlan.textContent = 'Add to Plan →';
                if (planModalError) {
                    planModalError.textContent = 'Network error: ' + err.message;
                    planModalError.style.display = 'block';
                }
            });
        });
    }

    // ------------------------------------------------------------------
    // Video Controls, Clamped Seeking, Audio/Speed, & Events
    // ------------------------------------------------------------------
    var authoritativeDuration = parseInt(playerWrapper.getAttribute('data-duration') || '0', 10) || 0;
    var configuredDuration = parseInt(playerWrapper.getAttribute('data-configured-duration') || playerWrapper.getAttribute('data-duration') || '0', 10) || 0;
    var pendingRestorePosition = savedPosition > 0 ? savedPosition : 0;
    var metadataInitialized = false;
    var suppressMediaSeekEvent = false;
    var durationDiscrepancyNote = document.getElementById('cnm-duration-discrepancy-note');
    var muteBtn = document.getElementById('cnm-btn-mute');
    var muteLabel = document.getElementById('cnm-mute-label');
    var volumeSlider = document.getElementById('cnm-volume-slider');

    function hasFiniteMediaDuration() {
        return Boolean(video && typeof video.duration === 'number' && !isNaN(video.duration) && isFinite(video.duration) && video.duration > 0);
    }

    function getEffectiveDuration() {
        if (hasFiniteMediaDuration()) {
            return video.duration;
        }
        return authoritativeDuration > 0 ? authoritativeDuration : 0;
    }

    function clampTimestampToDuration(targetSec) {
        var sec = parseFloat(targetSec);
        if (isNaN(sec) || !isFinite(sec) || sec < 0) sec = 0;
        if (hasFiniteMediaDuration()) {
            var actualDur = video.duration;
            if (sec > actualDur) {
                sec = actualDur;
            }
            return sec;
        }
        if (authoritativeDuration > 0 && sec > authoritativeDuration) {
            sec = authoritativeDuration;
        }
        return sec;
    }

    function seekVideoClamped(targetSec, isInitialRestore) {
        if (!video) return 0;
        var requested = parseFloat(targetSec);
        if (isNaN(requested) || !isFinite(requested)) requested = 0;

        // Before finite media metadata arrives, do not claim that a seek has been restored
        // or fabricate a playback position; queue it until loadedmetadata establishes video.duration.
        if (!hasFiniteMediaDuration()) {
            pendingRestorePosition = Math.max(0, requested);
            playerWrapper.setAttribute('data-position-restored', '0');
            playerWrapper.setAttribute('data-pending-seek-position', String(Math.floor(pendingRestorePosition)));
            return 0;
        }

        var dur = video.duration;
        var wasClamped = (requested < 0 || requested > dur);
        var clamped = Math.max(0, Math.min(dur, requested));
        var prevMediaTime = (typeof video.currentTime === 'number' && !isNaN(video.currentTime)) ? video.currentTime : 0;

        suppressMediaSeekEvent = Boolean(isInitialRestore);
        try {
            video.currentTime = clamped;
        } catch (e) {}

        var actualNow = (typeof video.currentTime === 'number' && !isNaN(video.currentTime)) ? video.currentTime : clamped;
        lastPlayPos = actualNow;
        savedPosition = Math.floor(actualNow);
        playerWrapper.setAttribute('data-saved-position', String(savedPosition));
        playerWrapper.setAttribute('data-actual-media-position', String(Math.round(actualNow * 100) / 100));
        playerWrapper.setAttribute('data-position-restored', '1');
        playerWrapper.setAttribute('data-last-seek-clamped', wasClamped ? '1' : '0');
        if (savedPosition > 0) {
            playerWrapper.setAttribute('data-has-saved-position', '1');
        }
        if (timeReadout) {
            timeReadout.textContent = formatTime(actualNow) + ' / ' + formatDuration(dur);
        }
        if (scrubberFill && dur > 0) {
            scrubberFill.style.width = Math.min(100, Math.max(0, (actualNow / dur) * 100)) + '%';
        }
        updateScrubberAria(actualNow, dur);

        if (!isInitialRestore && Math.abs(prevMediaTime - clamped) < 0.01 && !video.seeking) {
            enqueueHeartbeat('seek', actualNow);
        }
        return actualNow;
    }

    function updateScrubberAria(cur, dur) {
        if (!scrubberTrack) return;
        var curSec = Math.floor(cur || 0);
        var durSec = roundMediaDurationSeconds(dur);
        scrubberTrack.setAttribute('aria-valuenow', curSec);
        if (durSec > 0) {
            scrubberTrack.setAttribute('aria-valuemax', durSec);
        }
        scrubberTrack.setAttribute('aria-valuetext', formatTime(curSec) + ' of ' + formatTime(durSec));
    }

    function showVideoUnavailableState(reasonText, stateCode) {
        mediaFailed = true;
        segmentOpen = false;
        if (playBtn) playBtn.disabled = true;
        var unavailBox = document.getElementById('cnm-video-unavailable-state');
        var unavailReason = document.getElementById('cnm-video-unavailable-reason');
        var unavailPosWrap = document.getElementById('cnm-video-unavailable-saved-pos');
        var unavailPosSpan = document.getElementById('cnm-unavailable-saved-pos');
        var actualPos = (hasFiniteMediaDuration() && video && video.currentTime > 0) ? Math.floor(video.currentTime) : 0;
        var knownPos = Math.floor(Math.max(actualPos, savedPosition || 0));
        if (unavailPosSpan) {
            unavailPosSpan.textContent = formatTime(knownPos);
        }
        if (unavailPosWrap) {
            unavailPosWrap.style.display = (knownPos > 0) ? 'block' : 'none';
        }
        if (unavailReason) {
            if (reasonText) {
                unavailReason.textContent = reasonText;
                unavailReason.style.display = 'block';
            } else {
                unavailReason.textContent = '';
                unavailReason.style.display = 'none';
            }
        }
        if (unavailBox) {
            unavailBox.setAttribute('data-video-state', stateCode || 'unavailable');
            unavailBox.style.display = 'flex';
        }
    }

    function onMetadataReady() {
        if (!video || !hasFiniteMediaDuration()) return;
        metadataInitialized = true;
        var dur = video.duration;
        var roundedDur = roundMediaDurationSeconds(dur);
        authoritativeDuration = roundedDur;
        playerWrapper.setAttribute('data-duration', String(roundedDur));
        playerWrapper.setAttribute('data-duration-provisional', '0');
        playerWrapper.setAttribute('data-media-duration', String(Math.round(dur * 100) / 100));
        if (timeReadout) {
            timeReadout.setAttribute('data-duration-provisional', '0');
        }

        // Explicitly detect and surface any discrepancy between configured duration and actual media duration
        var hasMismatch = (configuredDuration > 0 && Math.abs(configuredDuration - roundedDur) >= 2);
        playerWrapper.setAttribute('data-duration-mismatch', hasMismatch ? '1' : '0');
        if (durationDiscrepancyNote) {
            durationDiscrepancyNote.setAttribute('data-duration-mismatch', hasMismatch ? '1' : '0');
            if (hasMismatch) {
                durationDiscrepancyNote.textContent = 'Media duration (' + formatDuration(dur) + ') differs from configured metadata (' + formatDuration(configuredDuration) + '). Playback and timestamps are governed by actual media length.';
                durationDiscrepancyNote.style.display = 'block';
            } else {
                durationDiscrepancyNote.textContent = '';
                durationDiscrepancyNote.style.display = 'none';
            }
        }

        // Clamp outline buttons to actual finite video.duration
        document.querySelectorAll('.cnm-outline-seek-btn').forEach(function(btn) {
            var rawAttr = btn.getAttribute('data-raw-timestamp') || btn.getAttribute('data-timestamp') || '0';
            var rawTs = parseInt(rawAttr, 10);
            if (!isNaN(rawTs)) {
                var clampedTs = Math.max(0, Math.min(Math.floor(dur), rawTs));
                btn.setAttribute('data-timestamp', String(clampedTs));
                btn.setAttribute('data-timestamp-clamped', rawTs > dur ? '1' : '0');
                var badge = btn.querySelector('.cnm-outline-time-badge');
                if (badge) {
                    badge.textContent = formatTime(clampedTs);
                }
            }
        });

        if (pendingRestorePosition !== null && pendingRestorePosition > 0) {
            var targetRestore = pendingRestorePosition;
            pendingRestorePosition = null;
            seekVideoClamped(targetRestore, true);
        } else {
            pendingRestorePosition = null;
            var cur = (typeof video.currentTime === 'number' && !isNaN(video.currentTime)) ? video.currentTime : 0;
            playerWrapper.setAttribute('data-position-restored', '1');
            playerWrapper.setAttribute('data-actual-media-position', String(Math.round(cur * 100) / 100));
            if (timeReadout) {
                timeReadout.textContent = formatTime(cur) + ' / ' + formatDuration(dur);
            }
            if (scrubberFill) {
                scrubberFill.style.width = (dur > 0 ? Math.min(100, Math.max(0, (cur / dur) * 100)) : 0) + '%';
            }
            updateScrubberAria(cur, dur);
        }

        // Check if honest captions track exists
        if (captionsBtn && video.textTracks && video.textTracks.length > 0) {
            captionsBtn.style.display = 'inline-flex';
            var trk = video.textTracks[0];
            var isShowing = (trk.mode === 'showing');
            captionsBtn.setAttribute('aria-pressed', isShowing ? 'true' : 'false');
            captionsBtn.style.color = isShowing ? 'var(--gold)' : 'var(--muted)';
        }
    }

    if (video) {
        video.addEventListener('loadedmetadata', function() {
            onMetadataReady();
        });
        video.addEventListener('durationchange', function() {
            if (!metadataInitialized && hasFiniteMediaDuration()) {
                onMetadataReady();
            }
        });
        if (video.readyState >= 1 && hasFiniteMediaDuration()) {
            onMetadataReady();
        }

        video.addEventListener('error', function() {
            showVideoUnavailableState('', 'unavailable');
            setStatus('This video could not be loaded. No progress is being recorded. Please retry the video or open lesson resources below.', 'error');
        });

        video.addEventListener('play', function() {
            if (playBtn) playBtn.innerHTML = '<span>⏸ Pause</span>';
            segmentOpen = true;
            var cur = (typeof video.currentTime === 'number' && !isNaN(video.currentTime)) ? video.currentTime : 0;
            lastPlayPos = cur;
            enqueueHeartbeat('play', cur);
        });

        video.addEventListener('pause', function() {
            if (playBtn) playBtn.innerHTML = '<span>▶ Play</span>';
            if (video.seeking) return;
            if (video.ended) return;
            var cur = (typeof video.currentTime === 'number' && !isNaN(video.currentTime)) ? video.currentTime : 0;
            if (segmentOpen) enqueueHeartbeat('pause', cur);
            segmentOpen = false;
        });

        video.addEventListener('seeking', function() {
            if (suppressMediaSeekEvent) return;
            if (segmentOpen) enqueueHeartbeat('playback', lastPlayPos);
        });

        video.addEventListener('seeked', function() {
            var clampedNow = clampTimestampToDuration(video.currentTime);
            if (Math.abs(clampedNow - video.currentTime) > 0.5) {
                try { video.currentTime = clampedNow; } catch (e) {}
            }
            var actualNow = (typeof video.currentTime === 'number' && !isNaN(video.currentTime)) ? video.currentTime : clampedNow;
            lastPlayPos = actualNow;
            savedPosition = Math.floor(actualNow);
            playerWrapper.setAttribute('data-saved-position', String(savedPosition));
            playerWrapper.setAttribute('data-actual-media-position', String(Math.round(actualNow * 100) / 100));
            playerWrapper.setAttribute('data-position-restored', '1');
            if (savedPosition > 0) playerWrapper.setAttribute('data-has-saved-position', '1');
            var dur = getEffectiveDuration();
            if (timeReadout) timeReadout.textContent = formatTime(actualNow) + ' / ' + (dur > 0 ? formatDuration(dur) : '--:--');
            if (scrubberFill && dur > 0) {
                scrubberFill.style.width = Math.min(100, Math.max(0, (actualNow / dur) * 100)) + '%';
            }
            updateScrubberAria(actualNow, dur);
            if (suppressMediaSeekEvent) {
                suppressMediaSeekEvent = false;
                return;
            }
            enqueueHeartbeat('seek', actualNow);
            segmentOpen = !video.paused;
        });

        video.addEventListener('timeupdate', function() {
            if (video.seeking || video.paused || suppressMediaSeekEvent) return;
            var cur = video.currentTime;
            var dur = getEffectiveDuration();
            if (!dur || isNaN(dur) || dur <= 0) return;
            if (scrubberFill) scrubberFill.style.width = Math.min(100, (cur / dur) * 100) + '%';
            if (timeReadout) timeReadout.textContent = formatTime(cur) + ' / ' + formatDuration(dur);
            updateScrubberAria(cur, dur);
            playerWrapper.setAttribute('data-actual-media-position', String(Math.round(cur * 100) / 100));
            if (cur > 0) {
                savedPosition = Math.floor(cur);
                playerWrapper.setAttribute('data-saved-position', String(savedPosition));
                playerWrapper.setAttribute('data-has-saved-position', '1');
            }
            lastPlayPos = cur;
            if (segmentOpen && (Date.now() - lastHeartbeatTime > 4000)) enqueueHeartbeat('playback', cur);
        });

        video.addEventListener('ended', function() {
            if (playBtn) playBtn.innerHTML = '<span>▶ Play</span>';
            if (segmentOpen) enqueueHeartbeat('ended');
            segmentOpen = false;
        });

        video.addEventListener('click', function() {
            if (video.paused) { video.play(); } else { video.pause(); }
        });
    }

    if (playBtn && video) {
        playBtn.addEventListener('click', function() {
            if (mediaFailed || accessLost) return;
            if (video.paused) {
                var p = video.play();
                if (p && p.catch) p.catch(function() { setStatus('Playback could not start. Please try again.', 'error'); });
            } else {
                video.pause();
            }
        });
    }

    // Mute / Unmute & Volume Controls
    function syncAudioControls() {
        if (!video) return;
        var isMuted = video.muted || video.volume === 0;
        if (muteBtn) {
            muteBtn.setAttribute('aria-pressed', isMuted ? 'true' : 'false');
            muteBtn.style.color = isMuted ? '#f0b36b' : 'var(--text-primary, #F4F7FC)';
        }
        if (muteLabel) {
            muteLabel.textContent = isMuted ? 'Muted' : 'Audio';
        }
        if (volumeSlider && !isMuted) {
            volumeSlider.value = String(video.volume);
        } else if (volumeSlider && isMuted) {
            volumeSlider.value = '0';
        }
    }
    if (muteBtn && video) {
        muteBtn.addEventListener('click', function() {
            video.muted = !video.muted;
            if (!video.muted && video.volume === 0) {
                video.volume = 1;
            }
            syncAudioControls();
        });
    }
    if (volumeSlider && video) {
        volumeSlider.addEventListener('input', function() {
            var v = Math.max(0, Math.min(1, parseFloat(volumeSlider.value || '1')));
            video.volume = v;
            video.muted = (v === 0);
            syncAudioControls();
        });
    }

    // Pro Playback Speed Pill Bar + localStorage Persistence (0.75x .. 2.0x)
    var speeds = [0.75, 1.0, 1.25, 1.5, 1.75, 2.0];
    var proQuickSpeeds = [1.0, 1.25, 1.5, 1.75, 2.0];
    var SPEED_STORAGE_KEY = 'cnm_reconnect_playback_speed';
    var currentSpeedIdx = 1; // defaults to 1.0x
    var speedPills = document.querySelectorAll('#cnm-pro-speed-pill-bar .cnm-rcx-speed-pill');
    var hudToastEl = document.getElementById('cnm-rcx-hud-toast');
    var hudToastTimer = null;

    function showHudToast(msg) {
        if (!hudToastEl) return;
        hudToastEl.textContent = msg;
        hudToastEl.classList.add('is-visible');
        if (hudToastTimer) clearTimeout(hudToastTimer);
        hudToastTimer = setTimeout(function() {
            hudToastEl.classList.remove('is-visible');
        }, 1600);
    }

    function formatSpeedButtonLabel(rate) {
        if (rate === 0.75 || rate === 1.25 || rate === 1.75) return rate.toFixed(2) + 'x';
        return rate.toFixed(1) + 'x';
    }

    function applyPlaybackSpeed(rate, persistPref, toastPrefix) {
        var numericRate = parseFloat(rate);
        if (isNaN(numericRate) || numericRate < 0.5 || numericRate > 3) numericRate = 1.0;
        var matchedIdx = speeds.indexOf(numericRate);
        if (matchedIdx !== -1) currentSpeedIdx = matchedIdx;

        if (video) {
            try { video.playbackRate = numericRate; } catch (err) {}
        }
        if (speedBtn) {
            speedBtn.textContent = formatSpeedButtonLabel(numericRate);
        }
        speedPills.forEach(function(pill) {
            var pSpeed = parseFloat(pill.getAttribute('data-speed') || '1');
            var isMatch = Math.abs(pSpeed - numericRate) < 0.01;
            pill.classList.toggle('is-active', isMatch);
            pill.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
        });
        if (persistPref) {
            try { window.localStorage.setItem(SPEED_STORAGE_KEY, String(numericRate)); } catch (err) {}
        }
        if (toastPrefix) {
            showHudToast(toastPrefix + ' ' + formatSpeedButtonLabel(numericRate));
        }
    }

    (function restoreSavedPlaybackSpeed() {
        var savedStr = null;
        try { savedStr = window.localStorage.getItem(SPEED_STORAGE_KEY); } catch (err) {}
        if (savedStr === null && window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs && window.CNM_STUDENT_PREFS.prefs.tools && window.CNM_STUDENT_PREFS.prefs.tools.playback_speed) {
            savedStr = String(window.CNM_STUDENT_PREFS.prefs.tools.playback_speed);
        }
        if (savedStr !== null) {
            var parsed = parseFloat(savedStr);
            if (!isNaN(parsed) && speeds.indexOf(parsed) !== -1) {
                applyPlaybackSpeed(parsed, false, '');
            }
        }
        if (video) {
            video.addEventListener('loadedmetadata', function() {
                var curRate = speeds[currentSpeedIdx] || 1.0;
                if (Math.abs((video.playbackRate || 1.0) - curRate) > 0.01) {
                    try { video.playbackRate = curRate; } catch (err) {}
                }
            });
        }
    })();

    if (speedBtn && video) {
        speedBtn.addEventListener('click', function() {
            currentSpeedIdx = (currentSpeedIdx + 1) % speeds.length;
            applyPlaybackSpeed(speeds[currentSpeedIdx], true, '⚡ Speed');
        });
    }

    speedPills.forEach(function(pill) {
        pill.addEventListener('click', function() {
            var targetRate = parseFloat(pill.getAttribute('data-speed') || '1');
            applyPlaybackSpeed(targetRate, true, '⚡ Speed');
        });
    });

    // Cinema Focus Dimmer Mode & Keyboard Shortcuts HUD Popover
    var btnCinemaMode = document.getElementById('cnm-btn-cinema-mode');
    var cinemaBackdrop = document.getElementById('cnm-cinema-dimmer-backdrop');
    var cinemaExitPill = document.getElementById('cnm-cinema-exit-pill');
    var btnShortcutsHud = document.getElementById('cnm-btn-shortcuts-hud');
    var shortcutsPopover = document.getElementById('cnm-shortcuts-hud-popover');
    var btnCloseShortcutsHud = document.getElementById('cnm-btn-close-shortcuts-hud');

    function toggleCinemaMode(forceState) {
        var nextActive = (typeof forceState === 'boolean')
            ? forceState
            : !document.body.classList.contains('cnm-reconnect-cinema-active');
        document.body.classList.toggle('cnm-reconnect-cinema-active', nextActive);
        if (btnCinemaMode) {
            btnCinemaMode.classList.toggle('is-active', nextActive);
            btnCinemaMode.setAttribute('aria-pressed', nextActive ? 'true' : 'false');
        }
        showHudToast(nextActive ? '🎭 Cinema Focus ON' : '🎭 Cinema Focus OFF');
    }

    if (btnCinemaMode) {
        btnCinemaMode.addEventListener('click', function() { toggleCinemaMode(); });
    }
    if (cinemaBackdrop) {
        cinemaBackdrop.addEventListener('click', function() { toggleCinemaMode(false); });
    }
    if (cinemaExitPill) {
        cinemaExitPill.addEventListener('click', function() { toggleCinemaMode(false); });
    }

    function setShortcutsPopoverOpen(open) {
        if (!shortcutsPopover || !btnShortcutsHud) return;
        if (open) {
            shortcutsPopover.removeAttribute('hidden');
            btnShortcutsHud.classList.add('is-active');
            btnShortcutsHud.setAttribute('aria-expanded', 'true');
        } else {
            shortcutsPopover.setAttribute('hidden', 'hidden');
            btnShortcutsHud.classList.remove('is-active');
            btnShortcutsHud.setAttribute('aria-expanded', 'false');
        }
    }

    if (btnShortcutsHud && shortcutsPopover) {
        btnShortcutsHud.addEventListener('click', function(e) {
            e.stopPropagation();
            var isOpen = !shortcutsPopover.hasAttribute('hidden');
            setShortcutsPopoverOpen(!isOpen);
        });
    }
    if (btnCloseShortcutsHud) {
        btnCloseShortcutsHud.addEventListener('click', function() {
            setShortcutsPopoverOpen(false);
        });
    }
    document.addEventListener('click', function(e) {
        if (shortcutsPopover && !shortcutsPopover.hasAttribute('hidden')) {
            if (!shortcutsPopover.contains(e.target) && e.target !== btnShortcutsHud && (!btnShortcutsHud || !btnShortcutsHud.contains(e.target))) {
                setShortcutsPopoverOpen(false);
            }
        }
    });

    // Fullscreen Toggle
    if (fullscreenBtn && videoContainer) {
        fullscreenBtn.addEventListener('click', function() {
            if (!document.fullscreenElement) {
                if (videoContainer.requestFullscreen) {
                    videoContainer.requestFullscreen();
                } else if (videoContainer.webkitRequestFullscreen) {
                    videoContainer.webkitRequestFullscreen();
                }
            } else {
                if (document.exitFullscreen) {
                    document.exitFullscreen();
                }
            }
        });
    }

    // Honest Captions Toggle
    if (captionsBtn && video) {
        captionsBtn.addEventListener('click', function() {
            if (video.textTracks && video.textTracks.length > 0) {
                var track = video.textTracks[0];
                if (track.mode === 'showing') {
                    track.mode = 'hidden';
                    captionsBtn.setAttribute('aria-pressed', 'false');
                    captionsBtn.style.color = 'var(--muted)';
                } else {
                    track.mode = 'showing';
                    captionsBtn.setAttribute('aria-pressed', 'true');
                    captionsBtn.style.color = 'var(--gold)';
                }
            }
        });
    }

    // Keyboard Shortcuts (Space Play/Pause, J/L +-10s, S Speed, B Bookmark, F Cinema Dimmer, ArrowLeft/Right +-5s, M Mute)
    // Strictly ignored when focus is inside input, textarea, select, or contenteditable!
    window.addEventListener('keydown', function(e) {
        if (e.ctrlKey || e.metaKey || e.altKey) return;
        var activeEl = document.activeElement;
        var activeTag = activeEl ? activeEl.tagName.toLowerCase() : '';
        if (activeTag === 'input' || activeTag === 'textarea' || activeTag === 'select') return;
        if (activeEl && (activeEl.isContentEditable || (activeEl.closest && activeEl.closest('[contenteditable="true"], [contenteditable=""]')))) return;
        if (activeEl && activeEl.id === 'cnm-visual-stage') return;

        if (e.key === 'Escape') {
            if (shortcutsPopover && !shortcutsPopover.hasAttribute('hidden')) {
                setShortcutsPopoverOpen(false);
                return;
            }
            if (document.body.classList.contains('cnm-reconnect-cinema-active')) {
                toggleCinemaMode(false);
                return;
            }
        }

        if (e.key === 'f' || e.key === 'F') {
            e.preventDefault();
            toggleCinemaMode();
            return;
        }

        if (!video) return;

        if (e.code === 'Space' || e.key === ' ') {
            if (activeTag === 'button' || activeTag === 'summary' || activeTag === 'a') return;
            e.preventDefault();
            if (video.paused) {
                video.play();
                showHudToast('▶ Playing');
            } else {
                video.pause();
                showHudToast('⏸ Paused');
            }
        } else if (e.key === 'j' || e.key === 'J') {
            e.preventDefault();
            seekVideoClamped((video.currentTime || 0) - 10);
            showHudToast('⏪ -10s');
        } else if (e.key === 'l' || e.key === 'L') {
            e.preventDefault();
            seekVideoClamped((video.currentTime || 0) + 10);
            showHudToast('⏩ +10s');
        } else if (e.key === 's' || e.key === 'S') {
            e.preventDefault();
            var curSpd = speeds[currentSpeedIdx] || 1.0;
            var pIdx = proQuickSpeeds.indexOf(curSpd);
            var nextSpd = proQuickSpeeds[(pIdx + 1) % proQuickSpeeds.length];
            applyPlaybackSpeed(nextSpd, true, '⚡ Speed');
        } else if (e.key === 'b' || e.key === 'B') {
            var saveMomentBtnEl = document.getElementById('cnm-btn-save-moment');
            if (saveMomentBtnEl) {
                e.preventDefault();
                saveMomentBtnEl.click();
                showHudToast('🔖 Moment Bookmarked');
            }
        } else if (e.code === 'ArrowLeft' || e.key === 'ArrowLeft') {
            if (activeEl === scrubberTrack) return;
            e.preventDefault();
            seekVideoClamped((video.currentTime || 0) - 5);
        } else if (e.code === 'ArrowRight' || e.key === 'ArrowRight') {
            if (activeEl === scrubberTrack) return;
            e.preventDefault();
            seekVideoClamped((video.currentTime || 0) + 5);
        } else if (e.key === 'm' || e.key === 'M') {
            if (muteBtn) muteBtn.click();
        }
    });

    if (scrubberTrack && video) {
        scrubberTrack.addEventListener('click', function(e) {
            var rect = scrubberTrack.getBoundingClientRect();
            var pct = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width));
            var dur = getEffectiveDuration();
            if (dur > 0) {
                seekVideoClamped(pct * dur);
            }
        });

        // Accessible slider keyboard behavior (ArrowLeft/Right, PageUp/Down, Home, End)
        scrubberTrack.addEventListener('keydown', function(e) {
            var dur = getEffectiveDuration();
            if (dur <= 0) return;
            var step = 5;
            var handled = true;

            switch (e.key) {
                case 'ArrowRight':
                case 'ArrowUp':
                    seekVideoClamped((video.currentTime || 0) + step);
                    break;
                case 'ArrowLeft':
                case 'ArrowDown':
                    seekVideoClamped((video.currentTime || 0) - step);
                    break;
                case 'PageUp':
                    seekVideoClamped((video.currentTime || 0) + 30);
                    break;
                case 'PageDown':
                    seekVideoClamped((video.currentTime || 0) - 30);
                    break;
                case 'Home':
                    seekVideoClamped(0);
                    break;
                case 'End':
                    seekVideoClamped(dur);
                    break;
                default:
                    handled = false;
                    break;
            }

            if (handled) {
                e.preventDefault();
                e.stopPropagation();
            }
        });
    }

    // Mark Lesson Completed button
    var pendingCompletionActionId = null;
    if (completeBtn) {
        completeBtn.addEventListener('click', function() {
            if (completeBtn.disabled) return;
            completeBtn.disabled = true;
            completeBtn.textContent = 'Recording completion...';

            if (!pendingCompletionActionId) {
                pendingCompletionActionId = 'comp_' + lessonId + '_' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 8);
            }

            heartbeatChain.then(function() {
                var hasFiniteDur = hasFiniteMediaDuration();
                return fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/complete', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                    body: JSON.stringify({
                        action_id: pendingCompletionActionId,
                        position_seconds: video ? Math.round(video.currentTime * 100) / 100 : 0,
                        duration_seconds: hasFiniteDur ? roundMediaDurationSeconds(video.duration) : 0,
                        student_id: studentId,
                        telemetry: {
                            media_duration_seconds: hasFiniteDur ? Math.round(video.duration * 100) / 100 : 0
                        }
                    })
                });
            })
            .then(function(res) {
                if (res.status === 401 || res.status === 403) { handleAccessLost(); return null; }
                return res.json().then(function(data) { return { ok: res.ok, data: data }; });
            })
            .then(function(r) {
                if (!r) { completeBtn.textContent = 'Mark Lesson Completed'; return; }
                if (r.ok && r.data && r.data.success) {
                    pendingCompletionActionId = null;
                    window.location.reload();
                    return;
                }
                setStatus('Lesson not marked complete: ' + ((r.data && (r.data.message || r.data.error)) || 'the server did not confirm completion.'), 'warning');
                completeBtn.textContent = 'Retry completion';
                completeBtn.disabled = false;
            })
            .catch(function() {
                setStatus('Lesson not marked complete: the request failed. Your watched progress is unchanged. Please retry.', 'error');
                completeBtn.textContent = 'Retry completion';
                completeBtn.disabled = false;
            });
        });
    }

    // ------------------------------------------------------------------
    // Saved Moments (Bookmarks) Capability: Keyboard-Operable & Idempotent Retry Loop
    // ------------------------------------------------------------------
    function attachMomentChipEvents(chip) {
        var jumpBtn = chip.querySelector('.cnm-moment-jump-btn');
        if (jumpBtn) {
            jumpBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                var ts = parseInt(jumpBtn.getAttribute('data-timestamp'), 10);
                if (!isNaN(ts) && video) {
                    seekVideoClamped(ts);
                }
            });
        }

        var delBtn = chip.querySelector('.cnm-moment-del-btn');
        if (delBtn) {
            delBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                var bmId = parseInt(delBtn.getAttribute('data-del-id'), 10);
                if (!bmId) return;
                delBtn.textContent = '...';
                delBtn.disabled = true;

                fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/bookmarks/' + bmId, {
                    method: 'DELETE',
                    headers: { 'X-WP-Nonce': restNonce }
                })
                .then(function(res) { return res.json(); })
                .then(function(d) {
                    if (d.success) {
                        chip.remove();
                        var drawerCard = document.querySelector('.cnm-drawer-moment-card[data-bookmark-id="' + bmId + '"]');
                        if (drawerCard) drawerCard.remove();
                        if (typeof window.__cnmSyncSavedDoubtsCounts === 'function') {
                            window.__cnmSyncSavedDoubtsCounts();
                        }
                    } else {
                        delBtn.textContent = '✕';
                        delBtn.disabled = false;
                        if (window.CNMUI) window.CNMUI.toast('Could not delete moment: ' + (d.message || d.error || 'Please try again.'), 'error');
                    }
                })
                .catch(function(err) {
                    delBtn.textContent = '✕';
                    delBtn.disabled = false;
                    if (window.CNMUI) window.CNMUI.toast('Error deleting moment: ' + (err.message || 'Please try again.'), 'error');
                });
            });
        }
    }

    // Attach to existing pre-rendered chips
    document.querySelectorAll('.cnm-moment-chip').forEach(attachMomentChipEvents);

    var pendingBookmark = null;

    if (btnSaveMoment) {
        btnSaveMoment.addEventListener('click', function() {
            var payload;
            if (pendingBookmark) {
                // Preserve originally captured timestamp and action ID on retry:
                // DO NOT read video.currentTime again!
                payload = pendingBookmark;
            } else {
                var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime)) : 0;
                var title = 'Moment at ' + formatTime(ts);
                var actionId = 'bm_' + lessonId + '_' + studentId + '_' + ts + '_' + Date.now();
                pendingBookmark = {
                    timestamp_seconds: ts,
                    title: title,
                    action_id: actionId
                };
                payload = pendingBookmark;
            }

            btnSaveMoment.disabled = true;
            if (momentSaveStatus) {
                momentSaveStatus.style.display = 'inline';
                momentSaveStatus.textContent = 'Saving...';
            }

            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/bookmarks', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify(payload)
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                btnSaveMoment.disabled = false;
                if (data.success && data.bookmark) {
                    // Confirmed acceptance: clear pending bookmark
                    pendingBookmark = null;
                    btnSaveMoment.textContent = 'Save Moment';

                    if (momentSaveStatus) {
                        momentSaveStatus.textContent = data.already_saved ? '✓ Saved' : '✓ Moment saved!';
                        setTimeout(function() { momentSaveStatus.style.display = 'none'; }, 2000);
                    }

                    // If not already in DOM, append chip using safe DOM creation (Item 2 & 3)
                    var bm = data.bookmark;
                    var existingChip = document.querySelector('.cnm-moment-chip[data-timestamp="' + bm.timestamp_seconds + '"]');
                    if (!existingChip && momentsList) {
                        var chip = document.createElement('div');
                        chip.className = 'cnm-moment-chip';
                        chip.setAttribute('data-bookmark-id', bm.id);
                        chip.setAttribute('data-timestamp', bm.timestamp_seconds);
                        chip.setAttribute('role', 'group');
                        chip.setAttribute('aria-label', 'Saved moment at ' + formatTime(bm.timestamp_seconds));

                        var jumpBtn = document.createElement('button');
                        jumpBtn.type = 'button';
                        jumpBtn.className = 'cnm-moment-jump-btn';
                        jumpBtn.setAttribute('data-timestamp', bm.timestamp_seconds);
                        jumpBtn.setAttribute('aria-label', 'Jump to moment at ' + formatTime(bm.timestamp_seconds) + ': ' + (bm.title || ''));

                        var timeSpan = document.createElement('span');
                        timeSpan.textContent = formatTime(bm.timestamp_seconds);
                        jumpBtn.appendChild(timeSpan);

                        var spaceNode = document.createTextNode(' ');
                        jumpBtn.appendChild(spaceNode);

                        var titleSpan = document.createElement('span');
                        titleSpan.className = 'cnm-moment-title';
                        titleSpan.textContent = bm.title || '';
                        jumpBtn.appendChild(titleSpan);

                        var delBtn = document.createElement('button');
                        delBtn.type = 'button';
                        delBtn.className = 'cnm-moment-del-btn';
                        delBtn.setAttribute('data-del-id', bm.id);
                        delBtn.setAttribute('aria-label', 'Remove moment at ' + formatTime(bm.timestamp_seconds));
                        delBtn.setAttribute('title', 'Remove moment');
                        delBtn.textContent = '✕';

                        chip.appendChild(jumpBtn);
                        chip.appendChild(delBtn);
                        momentsList.appendChild(chip);
                        attachMomentChipEvents(chip);
                    }
                    if (typeof window.__cnmUpsertDrawerMomentCard === 'function') {
                        window.__cnmUpsertDrawerMomentCard(bm);
                    }
                    if (typeof window.__cnmSyncSavedDoubtsCounts === 'function') {
                        window.__cnmSyncSavedDoubtsCounts();
                    }
                } else {
                    // Preserve pendingBookmark for retry
                    btnSaveMoment.textContent = '↻ Retry Save at ' + formatTime(payload.timestamp_seconds);
                    if (momentSaveStatus) {
                        momentSaveStatus.textContent = 'Error: ' + (data.message || data.error);
                        setTimeout(function() { momentSaveStatus.style.display = 'none'; }, 4000);
                    }
                }
            })
            .catch(function(err) {
                // Preserve pendingBookmark for retry
                btnSaveMoment.disabled = false;
                btnSaveMoment.textContent = '↻ Retry Save at ' + formatTime(payload.timestamp_seconds);
                if (momentSaveStatus) {
                    momentSaveStatus.textContent = 'Failed: ' + err.message;
                    setTimeout(function() { momentSaveStatus.style.display = 'none'; }, 4000);
                }
            });
        });
    }

    // ------------------------------------------------------------------
    // Tabs Navigation (Pause on Separate Reading/Viewing Surface; Never Reset Position)
    // ------------------------------------------------------------------
    var tabs = document.querySelectorAll('#cnm-lesson-tabs button');
    var panes = document.querySelectorAll('.cnm-tab-pane');
    var separateReadingTabs = { 'visuals': true, 'formula-chart': true, 'handbook': true, 'explore': true };

    function switchLessonTab(targetTabName, skipSupplementSync) {
        if (separateReadingTabs[targetTabName] && video && !video.paused) {
            // Pause playback when entering a separate viewing/reading surface without altering currentTime
            video.pause();
        }
        tabs.forEach(function(t) {
            var isMatch = (t.getAttribute('data-tab') === targetTabName);
            t.classList.toggle('active', isMatch);
            t.setAttribute('aria-selected', isMatch ? 'true' : 'false');
        });
        panes.forEach(function(p) {
            p.style.display = (p.id === 'pane-' + targetTabName) ? 'block' : 'none';
        });
        if (separateReadingTabs[targetTabName] && !skipSupplementSync && typeof refreshLessonSupplements === 'function') {
            refreshLessonSupplements(targetTabName, false);
        }
        if (targetTabName === 'handbook' && typeof restoreHandbookSectionContext === 'function') {
            restoreHandbookSectionContext();
        }

        var btnHandoffAttempt = document.getElementById('cnm-btn-handoff-attempt-problem');
        var btnHandoffSolution = document.getElementById('cnm-btn-handoff-solution-lesson');
        if (btnHandoffAttempt) {
            try {
                var u = new URL(btnHandoffAttempt.href, window.location.origin);
                u.searchParams.set('from_reconnect_tab', targetTabName);
                btnHandoffAttempt.href = u.pathname + u.search + u.hash;
            } catch(e) {}
        }
        if (btnHandoffSolution) {
            try {
                var u2 = new URL(btnHandoffSolution.href, window.location.origin);
                u2.searchParams.set('from_reconnect_tab', targetTabName);
                btnHandoffSolution.href = u2.pathname + u2.search + u2.hash;
            } catch(e) {}
        }
    }

    tabs.forEach(function(tab) {
        tab.addEventListener('click', function() {
            var target = tab.getAttribute('data-tab');
            switchLessonTab(target, false);
        });
    });

    try {
        var initParams = new URLSearchParams(window.location.search);
        var initTab = initParams.get('tab');
        var initEntry = initParams.get('practice_entry');
        if (initEntry === 'attempt' && document.getElementById('pane-checkpoint')) {
            switchLessonTab('checkpoint', false);
        } else if (initTab && document.getElementById('pane-' + initTab)) {
            switchLessonTab(initTab, false);
        }
    } catch(e) {}

    var btnRevisitExp = document.getElementById('cnm-btn-unavailable-revisit-explanation');
    if (btnRevisitExp) {
        btnRevisitExp.addEventListener('click', function() {
            var targetTab = document.getElementById('pane-video') ? 'video' : (document.getElementById('pane-key-idea') ? 'key-idea' : null);
            if (targetTab && typeof switchLessonTab === 'function') {
                switchLessonTab(targetTab, false);
            }
            if (videoContainer) {
                videoContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            if (video) {
                try {
                    video.currentTime = 0;
                    video.pause();
                } catch(e) {}
            }
        });
    }

    var btnSolTryFirst = document.getElementById('cnm-btn-solution-entry-try-first');
    if (btnSolTryFirst) {
        btnSolTryFirst.addEventListener('click', function() {
            if (typeof switchLessonTab === 'function') {
                switchLessonTab('checkpoint', false);
            }
            var chkPane = document.getElementById('pane-checkpoint');
            if (chkPane) {
                chkPane.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    }

    var btnSolReveal = document.getElementById('cnm-btn-solution-entry-reveal');
    if (btnSolReveal) {
        btnSolReveal.addEventListener('click', function() {
            if (typeof switchLessonTab === 'function') {
                switchLessonTab('checkpoint', false);
            }
            var firstCtrl = document.querySelector('.cnm-practice-controls');
            if (firstCtrl && typeof practiceReveal === 'function') {
                btnSolReveal.disabled = true;
                practiceReveal(firstCtrl, 'solution', true);
            }
        });
    }

    // ------------------------------------------------------------------
    // Student Notes Persistence
    // ------------------------------------------------------------------
    var noteInput = document.getElementById('cnm-student-note');
    var btnSaveNote = document.getElementById('cnm-btn-save-note');
    var noteStatus = document.getElementById('cnm-note-status');
    var DRAFT_PREFIX = 'cnm-note-draft:';
    var draftKey = DRAFT_PREFIX + studentId + ':' + lessonId;
    var ownPrefix = DRAFT_PREFIX + studentId + ':';

    try {
        for (var i = sessionStorage.length - 1; i >= 0; i--) {
            var k = sessionStorage.key(i);
            if (!k) continue;
            var legacy = /^cnm-note-\d+$/.test(k);
            var foreign = k.indexOf(DRAFT_PREFIX) === 0 && k.indexOf(ownPrefix) !== 0;
            if (legacy || foreign) sessionStorage.removeItem(k);
        }
    } catch (e) {}

    function setNoteStatus(msg, color) {
        if (!noteStatus) return;
        noteStatus.textContent = msg;
        noteStatus.style.color = color || '';
    }

    if (noteInput) {
        var ownDraft = null;
        try { ownDraft = sessionStorage.getItem(draftKey); } catch (e) {}
        if (ownDraft !== null && ownDraft !== noteInput.value) {
            noteInput.value = ownDraft;
            setNoteStatus('Unsaved draft restored on this device.', 'var(--gold)');
        }
        noteInput.addEventListener('input', function() {
            try { sessionStorage.setItem(draftKey, noteInput.value); } catch (e) {}
        });
    }

    if (btnSaveNote && noteInput) {
        btnSaveNote.addEventListener('click', function() {
            var noteVal = noteInput.value.trim();
            try { sessionStorage.setItem(draftKey, noteVal); } catch (e) {}
            btnSaveNote.disabled = true;
            setNoteStatus('Saving note...');

            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/note', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ note: noteVal })
            })
            .then(function(res) { return res.json().then(function(d) { return { ok: res.ok, data: d }; }); })
            .then(function(r) {
                btnSaveNote.disabled = false;
                if (r.ok && r.data && r.data.success && parseInt(r.data.student_id, 10) === studentId) {
                    try { sessionStorage.removeItem(draftKey); } catch (e) {}
                    setNoteStatus('✓ Note saved to your account.', 'var(--green)');
                } else {
                    setNoteStatus('Not saved to your account. Your draft is kept on this device.', '#f87171');
                }
            })
            .catch(function() {
                btnSaveNote.disabled = false;
                setNoteStatus('Not saved to your account. Your draft is kept on this device.', '#f87171');
            });
        });
    }

    // ------------------------------------------------------------------
    // Checkpoint Diagnostic Interaction
    // ------------------------------------------------------------------
    var chkForm = document.getElementById('cnm-checkpoint-quiz-form');
    var btnSaveChk = document.getElementById('cnm-btn-save-checkpoint-progress');
    var btnSubmitChk = document.getElementById('cnm-btn-submit-checkpoint');
    var btnRetryChk = document.getElementById('cnm-btn-retry-checkpoint-submit');
    var btnPracticeAgainChk = document.getElementById('cnm-btn-practice-again-checkpoint');
    var chkSaveStatus = document.getElementById('cnm-checkpoint-save-status');
    var chkErrorBox = document.getElementById('cnm-checkpoint-error-box');
    var chkSuccessBox = document.getElementById('cnm-checkpoint-success-box');
    var chkInteractivePanel = document.getElementById('cnm-checkpoint-interactive-panel');
    var chkResultsPanel = document.getElementById('cnm-checkpoint-results-panel');

    var chkIdEl = document.getElementById('cnm-chk-quiz-checkpoint-id');
    var chkId = chkIdEl ? parseInt(chkIdEl.value, 10) : 0;
    var chkAttemptNumEl = document.getElementById('cnm-chk-quiz-attempt-number');
    var chkAttemptNumber = chkAttemptNumEl ? parseInt(chkAttemptNumEl.value, 10) : 1;
    var chkCompletedActionIdEl = document.getElementById('cnm-chk-completed-action-id');
    var chkCompletedActionId = chkCompletedActionIdEl ? (chkCompletedActionIdEl.value || '') : '';
    var chkDraftKey = 'cnm-chk-draft:' + studentId + ':' + chkId + ':' + chkAttemptNumber;

    // Restore draft answers on page load
    try {
        var rawChkDraft = localStorage.getItem(chkDraftKey);
        if (rawChkDraft) {
            var draftObj = JSON.parse(rawChkDraft);
            if (draftObj && typeof draftObj === 'object') {
                Object.keys(draftObj).forEach(function(qId) {
                    var val = draftObj[qId];
                    var rad = document.querySelector('input[name="checkpoint_q_' + qId + '"][value="' + val + '"]');
                    if (rad && !rad.checked) {
                        rad.checked = true;
                        var questionBox = rad.closest('.cnm-quiz-question-box');
                        if (questionBox) {
                            questionBox.querySelectorAll('.answer').forEach(function(lbl) { lbl.classList.remove('selected'); });
                            var parentLbl = rad.closest('.answer');
                            if (parentLbl) parentLbl.classList.add('selected');
                        }
                    }
                });
            }
        }
    } catch(e) {}

    function gatherAnswers() {
        var ans = {};
        document.querySelectorAll('.cnm-quiz-question-box').forEach(function(box) {
            var qId = box.getAttribute('data-question-id');
            var radio = box.querySelector('.cnm-quiz-choice-input:checked');
            if (radio) {
                ans[qId] = radio.value;
            }
        });
        return ans;
    }

    document.querySelectorAll('.cnm-quiz-choice-input').forEach(function(input) {
        input.addEventListener('change', function() {
            var questionBox = input.closest('.cnm-quiz-question-box');
            if (questionBox) {
                questionBox.querySelectorAll('.answer').forEach(function(lbl) { lbl.classList.remove('selected'); });
                var parentLbl = input.closest('.answer');
                if (parentLbl) parentLbl.classList.add('selected');
            }
            // Auto-persist draft to localStorage
            try {
                var curAnswers = gatherAnswers();
                localStorage.setItem(chkDraftKey, JSON.stringify(curAnswers));
            } catch(e) {}
        });
    });

    if (btnSaveChk) {
        btnSaveChk.addEventListener('click', function() {
            var answers = gatherAnswers();
            btnSaveChk.disabled = true;
            if (chkSaveStatus) chkSaveStatus.textContent = 'Saving progress...';

            fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/save', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    saved_answers: answers,
                    attempt_number: chkAttemptNumber,
                    student_id: studentId
                })
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                btnSaveChk.disabled = false;
                if (data.success) {
                    if (chkSaveStatus) {
                        chkSaveStatus.textContent = '✓ Progress saved (' + data.saved_count + ' answers).';
                        chkSaveStatus.style.color = 'var(--green)';
                    }
                } else {
                    if (chkSaveStatus) {
                        chkSaveStatus.textContent = 'Failed to save: ' + (data.message || data.error);
                        chkSaveStatus.style.color = '#f87171';
                    }
                }
            })
            .catch(function(err) {
                btnSaveChk.disabled = false;
                if (chkSaveStatus) {
                    chkSaveStatus.textContent = 'Error: ' + err.message;
                    chkSaveStatus.style.color = '#f87171';
                }
            });
        });
    }

    var CHK_SUBMIT_PENDING_KEY = 'cnm-chk-submit-pending:' + studentId + ':' + chkId;
    var pendingChkSubmit = null;
    try {
        var rawChkPending = localStorage.getItem(CHK_SUBMIT_PENDING_KEY) || sessionStorage.getItem(CHK_SUBMIT_PENDING_KEY);
        if (rawChkPending) {
            var parsedChk = JSON.parse(rawChkPending);
            if (parsedChk && parsedChk.actionId && parsedChk.answers && typeof parsedChk.answers === 'object') {
                pendingChkSubmit = parsedChk;
            }
        }
    } catch (e) {}

    function setQuizInputsLockedForSubmit(locked, frozenAnswers) {
        document.querySelectorAll('.cnm-quiz-question-box').forEach(function(box) {
            var qId = box.getAttribute('data-question-id');
            var targetVal = (frozenAnswers && frozenAnswers[qId] !== undefined) ? String(frozenAnswers[qId]) : null;
            box.querySelectorAll('.cnm-quiz-choice-input').forEach(function(inp) {
                if (targetVal !== null) {
                    inp.checked = (inp.value === targetVal);
                    var lbl = inp.closest('.answer');
                    if (lbl) lbl.classList.toggle('selected', inp.checked);
                }
                inp.disabled = !!locked;
            });
        });
    }

    function clearPendingChkSubmit() {
        pendingChkSubmit = null;
        try {
            localStorage.removeItem(CHK_SUBMIT_PENDING_KEY);
            sessionStorage.removeItem(CHK_SUBMIT_PENDING_KEY);
        } catch (e) {}
    }

    // Reconcile pending checkpoint submission on page load (handles reload after lost response OR reload after failed request)
    if (pendingChkSubmit) {
        if (chkResultsPanel && chkResultsPanel.style.display !== 'none' && (!chkCompletedActionId || chkCompletedActionId === pendingChkSubmit.actionId)) {
            var recoveredId = pendingChkSubmit.actionId;
            var recoveredAtt = pendingChkSubmit.attemptNumber || chkAttemptNumber;
            window.__cnmRecoveredCheckpointSubmit = {
                action_id: recoveredId,
                attempt_number: recoveredAtt,
                recovered: true
            };
            clearPendingChkSubmit();
            try { localStorage.removeItem(chkDraftKey); } catch (e) {}
            if (chkSuccessBox) {
                chkSuccessBox.textContent = '✓ Recovered completed checkpoint submission (' + recoveredId + ') without duplicate records.';
                chkSuccessBox.style.display = 'block';
            }
        } else if (chkInteractivePanel && chkInteractivePanel.style.display !== 'none') {
            setQuizInputsLockedForSubmit(true, pendingChkSubmit.answers);
            if (chkErrorBox) {
                chkErrorBox.textContent = 'Unresolved checkpoint submission preserved (' + pendingChkSubmit.actionId + '). Preserving retry identity and answers.';
                chkErrorBox.style.display = 'block';
            }
            if (btnSubmitChk) btnSubmitChk.style.display = 'none';
            if (btnRetryChk) {
                btnRetryChk.style.display = 'inline-block';
                btnRetryChk.onclick = submitCheckpointEval;
            }
        }
    }

    function submitCheckpointEval() {
        if (chkErrorBox) chkErrorBox.style.display = 'none';
        if (chkSuccessBox) chkSuccessBox.style.display = 'none';
        if (btnRetryChk) btnRetryChk.style.display = 'none';
        if (btnSubmitChk) {
            btnSubmitChk.style.display = 'inline-block';
            btnSubmitChk.disabled = true;
            btnSubmitChk.textContent = 'Evaluating on server...';
        }

        if (!pendingChkSubmit || !pendingChkSubmit.actionId || !pendingChkSubmit.answers) {
            pendingChkSubmit = {
                actionId: 'chk_sub_' + chkId + '_s' + studentId + '_a' + chkAttemptNumber + '_' + Date.now(),
                answers: gatherAnswers(),
                attemptNumber: chkAttemptNumber
            };
            try {
                localStorage.setItem(CHK_SUBMIT_PENDING_KEY, JSON.stringify(pendingChkSubmit));
                sessionStorage.setItem(CHK_SUBMIT_PENDING_KEY, JSON.stringify(pendingChkSubmit));
            } catch (e) {}
        }
        var submitActionId = pendingChkSubmit.actionId;
        var answers = pendingChkSubmit.answers;
        var submitAttemptNum = pendingChkSubmit.attemptNumber || chkAttemptNumber;
        setQuizInputsLockedForSubmit(true, answers);

        var fetchPromise;
        if (window.__cnmSimulateCheckpointFailOnce) {
            window.__cnmSimulateCheckpointFailOnce = false;
            fetchPromise = Promise.reject(new Error('Simulated failed checkpoint request before commit'));
        } else {
            fetchPromise = fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/submit', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    action_id: submitActionId,
                    answers: answers,
                    attempt_number: submitAttemptNum,
                    student_id: studentId
                })
            });
        }

        fetchPromise
        .then(function(res) {
            return res.text().then(function(t) {
                var json = null;
                try { json = JSON.parse(t); } catch (e) { json = null; }
                return { ok: res.ok, status: res.status, data: json, raw: t };
            });
        })
        .then(function(resp) {
            if (window.__cnmSimulateCheckpointLostResponseOnce) {
                window.__cnmSimulateCheckpointLostResponseOnce = false;
                throw new Error('Simulated lost checkpoint response after server commit');
            }
            var data = resp.data || {};
            if (resp.ok && data.success && (data.evaluation || data.score_percentage !== undefined)) {
                var evalData = data.evaluation || data;
                window.__cnmLastCheckpointSubmit = {
                    action_id: submitActionId,
                    attempt_number: submitAttemptNum,
                    evaluation: evalData
                };
                clearPendingChkSubmit();
                setQuizInputsLockedForSubmit(false, null);
                if (chkInteractivePanel) chkInteractivePanel.style.display = 'none';
                if (chkResultsPanel) chkResultsPanel.style.display = 'block';
                if (chkCompletedActionIdEl) chkCompletedActionIdEl.value = submitActionId;

                var statusBadgeEl = document.getElementById('cnm-checkpoint-status-badge');
                if (statusBadgeEl) {
                    statusBadgeEl.textContent = 'Completed';
                    statusBadgeEl.classList.add('gold');
                }

                var scoreEl = document.getElementById('cnm-result-score-percent');
                var correctEl = document.getElementById('cnm-result-correct-count');
                var totalEl = document.getElementById('cnm-result-total-count');
                var badgeEl = document.getElementById('cnm-result-outcome-badge');

                if (scoreEl) scoreEl.textContent = evalData.score_percentage;
                if (correctEl) correctEl.textContent = evalData.correct_count;
                if (totalEl) totalEl.textContent = evalData.total_questions;

                var isPass = evalData.passed !== undefined ? evalData.passed : evalData.is_passed;
                if (badgeEl) {
                    badgeEl.textContent = isPass ? '✓ PASSED' : '✕ NEEDS REVIEW';
                    badgeEl.className = 'tag ' + (isPass ? 'gold' : '');
                }

                var masteryCelebEl = document.getElementById('cnm-checkpoint-mastery-celebration');
                if (masteryCelebEl) {
                    if (isPass) {
                        var celebHead = document.getElementById('cnm-checkpoint-celebration-heading');
                        if (celebHead) {
                            celebHead.textContent = (submitAttemptNum === 1)
                                ? '✦ Independent First-Attempt Mastery Unlocked!'
                                : '✓ Checkpoint Passed — Ready to Lock It In!';
                        }
                        masteryCelebEl.style.display = 'flex';
                        masteryCelebEl.classList.remove('is-celebrating');
                        void masteryCelebEl.offsetWidth;
                        masteryCelebEl.classList.add('is-celebrating');
                    } else {
                        masteryCelebEl.style.display = 'none';
                        masteryCelebEl.classList.remove('is-celebrating');
                    }
                }

                var rowFirst = document.getElementById('cnm-next-step-first-attempt-row');
                var rowLater = document.getElementById('cnm-next-step-later-practice-row');
                if (submitAttemptNum === 1 && rowFirst) {
                    var passText = isPass ? 'Passed' : 'Needs review';
                    rowFirst.setAttribute('data-first-attempt-state', isPass ? 'passed' : 'needs_review');
                    var txtEl = rowFirst.querySelector('.cnm-evidence-text');
                    if (txtEl) {
                        txtEl.textContent = 'First-attempt check: ' + evalData.correct_count + ' of ' + evalData.total_questions + ' correct (' + Math.round(evalData.score_percentage) + '% · ' + passText + ')';
                    }
                } else if (submitAttemptNum > 1 && rowLater) {
                    var retryCount = submitAttemptNum - 1;
                    rowLater.setAttribute('data-later-practice-retries', String(retryCount));
                    var txtLaterEl = rowLater.querySelector('.cnm-evidence-text');
                    if (txtLaterEl) {
                        txtLaterEl.textContent = 'Practice after feedback: ' + retryCount + ' retry (' + evalData.correct_count + ' of ' + evalData.total_questions + ')';
                    }
                }

                var autopsyLinkEl = document.getElementById('cnm-checkpoint-mock-autopsy-link');
                var submittedAttemptId = (evalData.attempt && evalData.attempt.id) ? evalData.attempt.id : (evalData.attempt_id || (typeof chkAttemptId !== 'undefined' ? chkAttemptId : 0));
                if (autopsyLinkEl && submittedAttemptId) {
                    var baseAutopsyUrl = autopsyLinkEl.getAttribute('data-base-url') || '/dashboard/refocus/mock-autopsy';
                    autopsyLinkEl.href = baseAutopsyUrl + (baseAutopsyUrl.indexOf('?') !== -1 ? '&' : '?') + 'attempt_id=' + encodeURIComponent(submittedAttemptId);
                    autopsyLinkEl.style.display = 'inline-flex';
                }

                var listEl = document.getElementById('cnm-checkpoint-results-list');
                var resultsList = evalData.results || (evalData.attempt ? evalData.attempt.detailed_results : []);
                if (listEl && Array.isArray(resultsList)) {
                    listEl.innerHTML = '';
                    resultsList.forEach(function(r, idx) {
                        var card = document.createElement('div');
                        card.className = 'card';
                        card.style.background = '#111A2B';
                        card.setAttribute('data-question-id', r.question_id || (idx + 1));
                        card.style.borderLeft = '3px solid ' + (r.is_correct ? 'var(--green)' : 'var(--gold)');
                        var currentAttemptId = (evalData.attempt && evalData.attempt.id) ? evalData.attempt.id : (typeof chkAttemptId !== 'undefined' ? chkAttemptId : 0);
                        var mistakeRevisionBtn = '';
                        if (!r.is_correct) {
                            mistakeRevisionBtn = '<div style="margin-top:12px;">' +
                                '<button type="button" class="btn sm cnm-btn-add-revision" data-question-id="' + (r.question_id || (idx + 1)) + '" data-attempt-id="' + currentAttemptId + '" data-checkpoint-id="' + chkId + '" style="min-height:44px; min-width:44px; font-size:12px; padding:8px 14px; background:rgba(245, 158, 11, 0.1); border:1px solid var(--gold); color:var(--gold);">' +
                                'Add to Revision Queue →' +
                                '</button>' +
                                '</div>';
                        }
                        var expTs = r.explanation_timestamp_seconds != null ? parseInt(r.explanation_timestamp_seconds, 10) : (r.video_timestamp_seconds != null ? parseInt(r.video_timestamp_seconds, 10) : null);
                        if (expTs == null && r.explanation) {
                            var tm = r.explanation.match(/(?:\[|\bat\s+|\(@\s*|\()(\d{1,2}):(\d{2})(?:\]|\))?/i);
                            if (tm) { expTs = parseInt(tm[1], 10) * 60 + parseInt(tm[2], 10); }
                        }
                        var returnBtn = '';
                        if (expTs != null && !isNaN(expTs) && expTs >= 0) {
                            var min = Math.floor(expTs / 60);
                            var sec = expTs % 60;
                            var timeStr = (min < 10 ? '0' : '') + min + ':' + (sec < 10 ? '0' : '') + sec;
                            returnBtn = '<div style="margin-top:8px;">' +
                                '<button type="button" class="btn sm cnm-btn-return-explanation" data-timestamp="' + expTs + '" style="min-height:44px; min-width:44px; font-size:12px; padding:8px 14px; background:rgba(59, 130, 246, 0.12); border:1px solid #3b82f6; color:#60a5fa; cursor:pointer; display:inline-flex; align-items:center; gap:6px;">' +
                                '<span>▶</span> Return to explanation (' + timeStr + ') →' +
                                '</button></div>';
                        }
                        card.innerHTML = '<div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:8px;">' +
                            '<strong>Question #' + (idx + 1) + '</strong>' +
                            '<span class="tag ' + (r.is_correct ? '' : 'gold') + '">' + (r.is_correct ? 'Correct' : 'Incorrect') + '</span>' +
                            '</div>' +
                            '<div data-no-i18n="1" style="font-size:13px; margin-bottom:8px;">' + (r.question_text || r.prompt || '') + '</div>' +
                            '<div class="mini">Your answer: <strong style="color:var(--text);">' + (r.student_answer || r.user_choice || '—') + '</strong> · Correct: <strong style="color:var(--gold);">' + (r.correct_answer || r.correct_choice || '') + '</strong></div>' +
                            (r.explanation ? '<div class="feedback" data-no-i18n="1" style="margin-top:10px; font-size:12px;">' + r.explanation + '</div>' : '') +
                            (returnBtn || '') +
                            mistakeRevisionBtn;
                        listEl.appendChild(card);
                    });
                    if (typeof window.cnmRenderMath === 'function') {
                        window.cnmRenderMath(listEl);
                    }
                }
                try {
                    localStorage.removeItem(chkDraftKey);
                } catch(e) {}
                if (typeof practiceAfterSubmit === 'function') { practiceAfterSubmit(data); }
            } else if (resp.status >= 500 || !resp.data) {
                if (chkErrorBox) {
                    chkErrorBox.textContent = 'Server error (' + resp.status + '): ' + (data.message || data.error || 'Temporary failure') + '. Preserving retry identity and answers.';
                    chkErrorBox.style.display = 'block';
                }
                if (btnSubmitChk) btnSubmitChk.style.display = 'none';
                if (btnRetryChk) {
                    btnRetryChk.style.display = 'inline-block';
                    btnRetryChk.onclick = submitCheckpointEval;
                }
            } else {
                clearPendingChkSubmit();
                setQuizInputsLockedForSubmit(false, null);
                if (chkErrorBox) {
                    chkErrorBox.textContent = 'Submission error: ' + (data.message || data.error || ('HTTP ' + resp.status));
                    chkErrorBox.style.display = 'block';
                }
                if (btnSubmitChk) {
                    btnSubmitChk.disabled = false;
                    btnSubmitChk.textContent = 'Submit Checkpoint →';
                }
            }
        })
        .catch(function(err) {
            if (chkErrorBox) {
                chkErrorBox.textContent = 'Network or submission error: ' + err.message + '. Preserving retry identity (' + submitActionId + ') and answers.';
                chkErrorBox.style.display = 'block';
            }
            if (btnSubmitChk) btnSubmitChk.style.display = 'none';
            if (btnRetryChk) {
                btnRetryChk.style.display = 'inline-block';
                btnRetryChk.onclick = submitCheckpointEval;
            }
        });
    }

    if (chkForm) {
        chkForm.addEventListener('submit', function(e) {
            e.preventDefault();
            submitCheckpointEval();
        });
    }

    if (btnPracticeAgainChk) {
        btnPracticeAgainChk.addEventListener('click', function() {
            btnPracticeAgainChk.disabled = true;
            btnPracticeAgainChk.textContent = 'Starting practice retry...';
            fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/retake', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ student_id: studentId })
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                btnPracticeAgainChk.disabled = false;
                btnPracticeAgainChk.textContent = '↻ Practice again (recorded separately)';
                if (data && data.success && data.attempt) {
                    chkAttemptNumber = parseInt(data.attempt.attempt_number, 10) || (chkAttemptNumber + 1);
                    if (chkAttemptNumEl) chkAttemptNumEl.value = String(chkAttemptNumber);
                    chkDraftKey = 'cnm-chk-draft:' + studentId + ':' + chkId + ':' + chkAttemptNumber;
                    clearPendingChkSubmit();
                    document.querySelectorAll('.cnm-quiz-choice-input').forEach(function(inp) {
                        inp.checked = false;
                        inp.disabled = false;
                        var lbl = inp.closest('.answer');
                        if (lbl) lbl.classList.remove('selected');
                    });
                    if (chkResultsPanel) chkResultsPanel.style.display = 'none';
                    if (chkInteractivePanel) chkInteractivePanel.style.display = 'block';
                    if (btnSubmitChk) {
                        btnSubmitChk.style.display = 'inline-block';
                        btnSubmitChk.disabled = false;
                        btnSubmitChk.textContent = 'Submit Practice Retry →';
                    }
                    var statusBadgeEl = document.getElementById('cnm-checkpoint-status-badge');
                    if (statusBadgeEl) {
                        statusBadgeEl.textContent = 'Practice Retry #' + chkAttemptNumber;
                        statusBadgeEl.classList.remove('gold');
                    }
                }
            })
            .catch(function() {
                btnPracticeAgainChk.disabled = false;
                btnPracticeAgainChk.textContent = '↻ Practice again (recorded separately)';
            });
        });
    }

    // Interactive Revision Link Handler
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-add-revision');
        if (!btn) return;

        var qId = btn.getAttribute('data-question-id');
        var aId = btn.getAttribute('data-attempt-id') || 0;
        var cId = btn.getAttribute('data-checkpoint-id') || chkId;

        var originalText = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Adding to Revision...';

        fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/mistake/add-to-revision', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({
                checkpoint_id: parseInt(cId, 10),
                attempt_id: parseInt(aId, 10),
                question_id: parseInt(qId, 10),
                student_id: studentId
            })
        })
        .then(function(res) { return res.json(); })
        .then(function(data) {
            btn.disabled = false;
            if (data.success) {
                if (data.already_linked) {
                    btn.textContent = '✓ Already in Revision Queue';
                    btn.style.borderColor = 'var(--text-muted, #94a3b8)';
                    btn.style.color = 'var(--text-muted, #94a3b8)';
                } else {
                    btn.textContent = '✓ Added to Revision Queue';
                    btn.style.borderColor = 'var(--green, #10b981)';
                    btn.style.color = 'var(--green, #10b981)';
                }
            } else {
                btn.textContent = originalText;
                if (window.CNMUI) window.CNMUI.toast('Failed to add to revision queue: ' + (data.message || data.error || 'Please try again.'), 'error');
            }
        })
        .catch(function(err) {
            btn.disabled = false;
            btn.textContent = originalText;
            if (window.CNMUI) window.CNMUI.toast('Network error adding to revision queue: ' + (err.message || 'Please try again.'), 'error');
        });
    });

    function restoreFocusToPlaybackControl() {
        var focusTarget = document.getElementById('cnm-btn-toggle-play') || document.getElementById('tab-key-idea');
        if (focusTarget) {
            try {
                focusTarget.focus({ preventScroll: false });
            } catch (e) {
                try { focusTarget.focus(); } catch (e2) {}
            }
        }
    }

    // Return to explanation button handler: seeks video to timestamp, pauses, switches to key-idea tab, restores focus
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-return-explanation');
        if (!btn) return;
        var ts = parseInt(btn.getAttribute('data-timestamp'), 10);
        if (isNaN(ts) || ts < 0) return;
        if (video) {
            video.pause();
            if (typeof seekVideoClamped === 'function') {
                seekVideoClamped(ts);
            } else {
                video.currentTime = ts;
            }
        }
        if (typeof switchLessonTab === 'function') {
            switchLessonTab('key-idea', false);
        }
        if (video) {
            video.pause();
        }
        restoreFocusToPlaybackControl();
    });

    // ------------------------------------------------------------------
    // Predict -> Explore -> Explain Controller
    // ------------------------------------------------------------------
    (function initExplorationModule() {
        var paneExplore = document.getElementById('pane-explore');
        if (!paneExplore) return;

        var lessonIdVal = <?php echo (int) $lesson['id']; ?>;
        var nonce = '<?php echo esc_js($rest_nonce ?? wp_create_nonce('wp_rest')); ?>';
        var restBase = '/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonIdVal + '/exploration';

        var statusMsg = document.getElementById('cnm-explore-status-msg');
        var retryBar = document.getElementById('cnm-explore-retry-bar');
        var btnRetryExploreOp = document.getElementById('cnm-btn-retry-explore-op');
        var statusBadge = document.getElementById('cnm-explore-status-badge');
        var cardPredict = document.getElementById('cnm-card-predict');
        var cardExplore = document.getElementById('cnm-card-explore');
        var cardExplain = document.getElementById('cnm-card-explain');

        var btnLockPredict = document.getElementById('cnm-btn-lock-prediction');
        var rSlider = document.getElementById('cnm-explore-r-slider');
        var readoutR = document.getElementById('cnm-readout-r');
        var readoutCalc = document.getElementById('cnm-readout-calc');
        var readoutI = document.getElementById('cnm-readout-i');
        var btnStepDec = document.getElementById('cnm-btn-step-dec');
        var btnStepInc = document.getElementById('cnm-btn-step-inc');
        var btnPresetHalf = document.getElementById('cnm-btn-preset-half');
        var btnPresetOne = document.getElementById('cnm-btn-preset-one');
        var btnResetExplore = document.getElementById('cnm-btn-reset-explore');
        var btnGotoExplain = document.getElementById('cnm-btn-goto-explain');

        var svgM1 = document.getElementById('cnm-svg-m1');
        var svgM1Text = document.getElementById('cnm-svg-m1-text');
        var svgM2 = document.getElementById('cnm-svg-m2');
        var svgM2Text = document.getElementById('cnm-svg-m2-text');
        var svgDistLine = document.getElementById('cnm-svg-dist-line');
        var svgDistText = document.getElementById('cnm-svg-dist-text');

        var studentExplainText = document.getElementById('cnm-student-explain-text');
        var explainUnsavedDraftIndicator = document.getElementById('cnm-explain-unsaved-draft-indicator');
        var btnSubmitExplain = document.getElementById('cnm-btn-submit-explain');
        var keyPointsBox = document.getElementById('cnm-authored-key-points-box');
        var keyPointsList = document.getElementById('cnm-key-points-list');
        var comparisonChoicesList = document.getElementById('cnm-comparison-choices-list');
        var btnSaveReflection = document.getElementById('cnm-btn-save-reflection');
        var btnSkipReflection = document.getElementById('cnm-btn-skip-reflection');
        var btnReturnPlayback = document.getElementById('cnm-btn-explore-return-playback');

        var isPredictionLockedJs = <?php echo $isPredictionLocked ? 'true' : 'false'; ?>;
        var isExplainUnlockedJs = <?php echo $isExplainUnlocked ? 'true' : 'false'; ?>;
        var isKeyPointsRevealedJs = <?php echo $isKeyPointsRevealed ? 'true' : 'false'; ?>;
        var clientSeq = <?php echo (int) ($expState['client_seq'] ?? ($expState['last_client_seq'] ?? ($expState['exploration_model']['client_seq'] ?? 0))); ?>;
        var latestAppliedSeq = clientSeq;
        var hasUnsavedLocalModelAdjustment = false;
        var committedExplanationText = <?php echo wp_json_encode((string) ($expState['student_explanation'] ?? '')); ?>;

        var EXP_DRAFT_KEY = 'cnm-exp-draft:' + studentId + ':' + lessonIdVal;
        var EXP_PENDING_KEY = 'cnm-exp-pending:' + studentId + ':' + lessonIdVal;
        var pendingExploreOp = null;

        try {
            var rawPendingExp = localStorage.getItem(EXP_PENDING_KEY);
            if (rawPendingExp) {
                var parsedExp = JSON.parse(rawPendingExp);
                if (parsedExp && parsedExp.action_id && parsedExp.step) {
                    pendingExploreOp = parsedExp;
                }
            }
        } catch (e) {}

        function hasDistinctNewerExplainDraft() {
            try {
                var savedExpDraft = localStorage.getItem(EXP_DRAFT_KEY);
                if (savedExpDraft === null || savedExpDraft.trim() === '') return false;
                var cleanDraft = savedExpDraft.trim();
                var cleanCommitted = String(committedExplanationText || '').trim();
                var cleanPending = (pendingExploreOp && pendingExploreOp.step === 'explain' && pendingExploreOp.payload && pendingExploreOp.payload.explanation_text)
                    ? String(pendingExploreOp.payload.explanation_text).trim()
                    : '';
                if (cleanDraft === cleanCommitted) return false;
                if (cleanPending !== '' && cleanDraft === cleanPending && cleanCommitted === '') return false;
                return true;
            } catch (e) {
                return false;
            }
        }

        function syncExplainDraftIndicator() {
            if (!explainUnsavedDraftIndicator) return;
            var showIndicator = false;
            var cleanCommitted = String(committedExplanationText || '').trim();
            if (hasDistinctNewerExplainDraft()) {
                showIndicator = true;
            } else if (studentExplainText && cleanCommitted !== '') {
                var curEditorVal = studentExplainText.value.trim();
                if (curEditorVal !== '' && curEditorVal !== cleanCommitted) {
                    showIndicator = true;
                }
            }
            explainUnsavedDraftIndicator.style.display = showIndicator ? 'block' : 'none';
            var expInd = document.getElementById('cnm-explain-status-indicator');
            if (expInd && showIndicator && cleanCommitted !== '') {
                expInd.textContent = 'Unsaved draft (saved on server)';
            }
        }

        // Restore private explanation draft from localStorage on load (even when an older submission exists)
        if (studentExplainText) {
            try {
                var savedExpDraft = localStorage.getItem(EXP_DRAFT_KEY);
                if (savedExpDraft !== null && savedExpDraft.trim() !== '') {
                    var cleanSavedDraft = savedExpDraft.trim();
                    var cleanServerExp = String(committedExplanationText || '').trim();
                    if (cleanServerExp === '' || cleanSavedDraft !== cleanServerExp) {
                        studentExplainText.value = savedExpDraft;
                    }
                }
            } catch (e) {}
            syncExplainDraftIndicator();
            studentExplainText.addEventListener('input', function() {
                try {
                    localStorage.setItem(EXP_DRAFT_KEY, studentExplainText.value);
                } catch (e) {}
                syncExplainDraftIndicator();
            });
        }

        function savePendingExploreOp(op) {
            pendingExploreOp = op;
            try {
                localStorage.setItem(EXP_PENDING_KEY, JSON.stringify(op));
            } catch (e) {}
        }

        function clearPendingExploreOp() {
            pendingExploreOp = null;
            try {
                localStorage.removeItem(EXP_PENDING_KEY);
            } catch (e) {}
            if (retryBar) retryBar.style.display = 'none';
        }

        function showExploreNotice(msg, isError, showRetry) {
            if (!statusMsg) return;
            statusMsg.textContent = msg;
            statusMsg.style.display = 'block';
            statusMsg.style.background = isError ? 'rgba(239,68,68,0.15)' : 'rgba(16,185,129,0.15)';
            statusMsg.style.border = isError ? '1px solid rgba(239,68,68,0.3)' : '1px solid rgba(16,185,129,0.3)';
            statusMsg.style.color = isError ? '#f87171' : '#34d399';
            if (retryBar) {
                retryBar.style.display = (showRetry && pendingExploreOp) ? 'block' : 'none';
            }
        }

        function bindComparisonRadioListeners() {
            var compRadios = document.querySelectorAll('input[name="cnm_reflection_comparison"]');
            compRadios.forEach(function(rad) {
                rad.addEventListener('change', function() {
                    document.querySelectorAll('#cnm-card-explain label.answer').forEach(function(l) {
                        l.classList.remove('selected');
                        l.style.borderColor = '#2B3B52';
                        l.style.background = '#070E1B';
                    });
                    var parentLbl = rad.closest('label.answer');
                    if (parentLbl) {
                        parentLbl.classList.add('selected');
                        parentLbl.style.borderColor = '#F2B84B';
                        parentLbl.style.background = 'rgba(242,184,75,0.08)';
                    }
                });
            });
        }
        bindComparisonRadioListeners();

        function applyVisualCoordinatesAndReadouts(rVal, iVal, isWithheld) {
            rVal = Math.max(0.20, Math.min(2.00, parseFloat(rVal) || 0.50));
            if (rSlider) rSlider.value = rVal.toFixed(2);
            if (readoutR) readoutR.textContent = rVal.toFixed(2) + ' m';

            var cx1 = 300 - (rVal * 120);
            var cx2 = 300 + (rVal * 120);
            if (svgM1) svgM1.setAttribute('cx', cx1);
            if (svgM1Text) svgM1Text.setAttribute('x', cx1);
            if (svgM2) svgM2.setAttribute('cx', cx2);
            if (svgM2Text) svgM2Text.setAttribute('x', cx2);
            if (svgDistLine) {
                svgDistLine.setAttribute('x1', cx1);
                svgDistLine.setAttribute('x2', cx2);
            }
            if (svgDistText) svgDistText.textContent = 'r = ' + rVal.toFixed(2) + ' m (each side)';

            if (isWithheld || !isPredictionLockedJs) {
                if (readoutCalc) {
                    readoutCalc.setAttribute('data-withheld', '1');
                    readoutCalc.textContent = 'Lock in prediction to reveal';
                }
                if (readoutI) {
                    readoutI.setAttribute('data-withheld', '1');
                    readoutI.textContent = 'Lock in prediction to reveal';
                }
            } else {
                var effectiveI = (typeof iVal === 'number' && !isNaN(iVal)) ? iVal : (2.0 * 1.00 * (rVal * rVal));
                if (readoutCalc) {
                    readoutCalc.setAttribute('data-withheld', '0');
                    readoutCalc.innerHTML = '2 &times; 1.00 &times; (' + rVal.toFixed(2) + ')&sup2;';
                }
                if (readoutI) {
                    readoutI.setAttribute('data-withheld', '0');
                    readoutI.textContent = effectiveI.toFixed(4) + ' kg·m²';
                }
            }
        }

        function unlockExploreStep(stateData) {
            isPredictionLockedJs = true;
            var lockedChoice = (stateData && stateData.prediction_choice) ? stateData.prediction_choice : '';
            if (cardExplore) {
                cardExplore.removeAttribute('inert');
                cardExplore.removeAttribute('aria-disabled');
                cardExplore.style.opacity = '1';
                cardExplore.style.pointerEvents = 'auto';
            }
            [btnResetExplore, btnStepDec, btnStepInc, btnPresetHalf, btnPresetOne, rSlider, btnGotoExplain].forEach(function(el) {
                if (el) el.disabled = false;
            });
            document.querySelectorAll('input[name="cnm_predict_choice"]').forEach(function(r) {
                if (lockedChoice && r.value === lockedChoice) {
                    r.checked = true;
                    var pLbl = r.closest('label.answer');
                    if (pLbl) {
                        pLbl.classList.add('selected');
                        pLbl.style.borderColor = '#F2B84B';
                        pLbl.style.background = 'rgba(242,184,75,0.08)';
                    }
                }
                r.disabled = true;
            });
            var currentLockBtn = document.getElementById('cnm-btn-lock-prediction');
            if (currentLockBtn && currentLockBtn.parentNode) {
                var banner = document.createElement('div');
                banner.id = 'cnm-prediction-locked-banner';
                banner.style.background = 'rgba(16,185,129,0.12)';
                banner.style.border = '1px solid rgba(16,185,129,0.3)';
                banner.style.borderRadius = '6px';
                banner.style.padding = '10px 14px';
                banner.style.color = '#34d399';
                banner.style.fontSize = '13px';
                banner.innerHTML = '✓ Your prediction (Option <strong>' + (lockedChoice || '') + '</strong>) is locked in. The simulation model is unlocked below.';
                currentLockBtn.parentNode.replaceChild(banner, currentLockBtn);
            }
            var lockInd = document.getElementById('cnm-predict-lock-indicator');
            if (lockInd) {
                lockInd.textContent = 'Locked in';
                lockInd.classList.add('gold');
            }
            var rVal = (stateData && typeof stateData.distance_r === 'number') ? stateData.distance_r : (rSlider ? parseFloat(rSlider.value) : 0.50);
            var iVal = (stateData && typeof stateData.computed_i === 'number') ? stateData.computed_i : (2.0 * 1.00 * rVal * rVal);
            applyVisualCoordinatesAndReadouts(rVal, iVal, false);
        }

        function unlockExplainStep(stateData) {
            isExplainUnlockedJs = true;
            if (cardExplain) {
                cardExplain.removeAttribute('inert');
                cardExplain.removeAttribute('aria-disabled');
                cardExplain.style.opacity = '1';
                cardExplain.style.pointerEvents = 'auto';
            }
            if (studentExplainText) studentExplainText.disabled = false;
            if (btnSubmitExplain) btnSubmitExplain.disabled = false;
            var expInd = document.getElementById('cnm-explain-status-indicator');
            if (expInd && expInd.textContent.trim() === 'Locked') {
                expInd.textContent = 'Drafting';
            }
        }

        function renderRevealedComparisonSurface(specData, stateData) {
            isKeyPointsRevealedJs = true;
            if (!keyPointsBox) return;
            if (keyPointsList && specData && Array.isArray(specData.authored_key_points) && specData.authored_key_points.length > 0) {
                keyPointsList.innerHTML = '';
                specData.authored_key_points.forEach(function(kp) {
                    var item = document.createElement('div');
                    item.className = 'cnm-key-point-item';
                    item.style.cssText = 'background: #070E1B; border: 1px solid #1E293B; border-radius: 6px; padding: 12px;';
                    var t = document.createElement('div');
                    t.style.cssText = 'font-weight: 600; color: #38BDF8; font-size: 13.5px; margin-bottom: 4px;';
                    t.textContent = kp.title || '';
                    var d = document.createElement('div');
                    d.style.cssText = 'font-size: 13px; color: #BBC7D8; line-height: 1.5;';
                    d.textContent = kp.detail || '';
                    item.appendChild(t);
                    item.appendChild(d);
                    keyPointsList.appendChild(item);
                });
            }
            if (comparisonChoicesList && specData && Array.isArray(specData.comparison_choices) && specData.comparison_choices.length > 0) {
                var selectedComp = (stateData && stateData.comparison_choice) ? stateData.comparison_choice : '';
                comparisonChoicesList.innerHTML = '';
                specData.comparison_choices.forEach(function(cOpt) {
                    var isCSel = (selectedComp === cOpt.id);
                    var lbl = document.createElement('label');
                    lbl.className = 'answer' + (isCSel ? ' selected' : '');
                    lbl.style.cssText = 'display: flex; align-items: center; gap: 10px; min-height: 44px; padding: 8px 12px; border: 1px solid ' + (isCSel ? '#F2B84B' : '#2B3B52') + '; border-radius: 6px; background: ' + (isCSel ? 'rgba(242,184,75,0.08)' : '#070E1B') + '; cursor: pointer;';
                    var rad = document.createElement('input');
                    rad.type = 'radio';
                    rad.name = 'cnm_reflection_comparison';
                    rad.value = cOpt.id;
                    rad.checked = isCSel;
                    rad.style.cssText = 'accent-color: #F2B84B; cursor: pointer;';
                    var sp = document.createElement('span');
                    sp.style.cssText = 'color: #F4F7FC; font-size: 13px;';
                    sp.textContent = cOpt.label || '';
                    lbl.appendChild(rad);
                    lbl.appendChild(sp);
                    comparisonChoicesList.appendChild(lbl);
                });
                bindComparisonRadioListeners();
            }
            keyPointsBox.removeAttribute('inert');
            keyPointsBox.removeAttribute('aria-hidden');
            keyPointsBox.style.display = 'block';
            if (btnSaveReflection) btnSaveReflection.disabled = false;
            if (btnSkipReflection) btnSkipReflection.disabled = false;
        }

        function applyAuthoritativeExplorationPayload(data, preserveNewerDraft) {
            if (!data) return;
            var st = data.state || {};
            var sp = data.spec || null;
            var srvSeq = typeof st.client_seq === 'number'
                ? st.client_seq
                : (typeof st.last_client_seq === 'number' ? st.last_client_seq : null);
            if (srvSeq !== null && srvSeq > latestAppliedSeq) {
                latestAppliedSeq = srvSeq;
                clientSeq = Math.max(clientSeq, srvSeq);
            }
            if (st.prediction_locked) {
                unlockExploreStep(st);
            }
            var explainUnlockedFromState = !!(
                st.explain_unlocked ||
                st.step === 'explain' ||
                st.step === 'completed' ||
                st.key_points_revealed ||
                st.student_explanation
            );
            if (explainUnlockedFromState) {
                unlockExplainStep(st);
            }
            if (st.student_explanation) {
                committedExplanationText = String(st.student_explanation);
            }
            if (st.student_explanation && studentExplainText) {
                var savedDraftNow = null;
                try { savedDraftNow = localStorage.getItem(EXP_DRAFT_KEY); } catch (e) {}
                var hasDistinctDraft = (savedDraftNow !== null && savedDraftNow.trim() !== '' && savedDraftNow.trim() !== String(st.student_explanation).trim());
                if ((preserveNewerDraft || hasDistinctDraft) && hasDistinctDraft) {
                    studentExplainText.value = savedDraftNow;
                } else {
                    studentExplainText.value = st.student_explanation;
                }
            }
            if (st.key_points_revealed) {
                renderRevealedComparisonSurface(sp, st);
            }
            if (st.comparison_choice || st.reflection_skipped) {
                if (statusBadge) statusBadge.textContent = 'Completed';
                var expInd = document.getElementById('cnm-explain-status-indicator');
                if (expInd) {
                    expInd.textContent = 'Completed';
                    expInd.classList.add('gold');
                }
            } else if (st.key_points_revealed) {
                if (statusBadge) statusBadge.textContent = 'Comparing';
                var expInd2 = document.getElementById('cnm-explain-status-indicator');
                if (expInd2) expInd2.textContent = 'Comparison pending';
            } else if (explainUnlockedFromState) {
                if (statusBadge) statusBadge.textContent = 'Explaining';
                var expInd3 = document.getElementById('cnm-explain-status-indicator');
                if (expInd3) expInd3.textContent = 'Drafting';
            } else if (st.prediction_locked) {
                if (statusBadge) statusBadge.textContent = 'Exploring';
            }
            syncExplainDraftIndicator();
        }

        function cleanupCommittedExplainDraft(committedText) {
            try {
                if (committedText) {
                    committedExplanationText = String(committedText);
                }
                var currentSavedDraft = localStorage.getItem(EXP_DRAFT_KEY);
                var cleanCommitted = String(committedText || '').trim();
                if (!currentSavedDraft || currentSavedDraft.trim() === '' || currentSavedDraft.trim() === cleanCommitted) {
                    localStorage.removeItem(EXP_DRAFT_KEY);
                    return false;
                }
                return true;
            } catch (e) {
                return false;
            }
        }

        function executeExploreMutation(stepName, endpointSuffix, basePayload, onSuccess, onFailReset) {
            if (pendingExploreOp && pendingExploreOp.action_id && pendingExploreOp.step !== stepName) {
                if (typeof onFailReset === 'function') onFailReset();
                showExploreNotice(
                    'An unresolved ' + pendingExploreOp.step + ' submission (' + pendingExploreOp.action_id + ') is still pending. Please retry it first before starting another step.',
                    true,
                    true
                );
                return Promise.resolve(false);
            }

            var op = (pendingExploreOp && pendingExploreOp.step === stepName)
                ? pendingExploreOp
                : {
                    action_id: 'exp_' + stepName + '_' + lessonIdVal + '_s' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7),
                    step: stepName,
                    endpoint: endpointSuffix,
                    payload: Object.assign({}, basePayload)
                };
            savePendingExploreOp(op);

            var reqPayload = Object.assign({}, op.payload, { action_id: op.action_id });
            var reqPromise;
            if (window.__cnmSimulateExplorationFailOnce) {
                window.__cnmSimulateExplorationFailOnce = false;
                reqPromise = Promise.reject(new Error('Simulated failed exploration request before commit'));
            } else {
                reqPromise = fetch(restBase + op.endpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                    body: JSON.stringify(reqPayload)
                });
            }

            return reqPromise
            .then(function(res) {
                return res.text().then(function(t) {
                    var json = null;
                    try { json = JSON.parse(t); } catch (e) { json = null; }
                    return { ok: res.ok, status: res.status, data: json };
                });
            })
            .then(function(resp) {
                if (window.__cnmSimulateExplorationLostResponseOnce) {
                    window.__cnmSimulateExplorationLostResponseOnce = false;
                    throw new Error('Simulated lost exploration response after server commit');
                }
                var data = resp.data || {};
                if (resp.ok && data.success) {
                    window.__cnmLastExplorationOp = {
                        action_id: op.action_id,
                        step: op.step,
                        replayed: !!data.replayed,
                        state: data.state
                    };
                    clearPendingExploreOp();
                    var hasNewerDraft = false;
                    if (op.step === 'explain') {
                        hasNewerDraft = cleanupCommittedExplainDraft(op.payload && op.payload.explanation_text);
                    }
                    applyAuthoritativeExplorationPayload(data, hasNewerDraft);
                    if (typeof onSuccess === 'function') onSuccess(data, op);
                    return true;
                } else if (resp.status >= 400 && resp.status < 500) {
                    clearPendingExploreOp();
                    if (typeof onFailReset === 'function') onFailReset();
                    showExploreNotice((data && data.message) || 'Request rejected (' + resp.status + ').', true, false);
                    return false;
                } else {
                    if (typeof onFailReset === 'function') onFailReset();
                    showExploreNotice(((data && data.message) || 'Temporary server error.') + ' Preserving operation ID (' + op.action_id + ') for retry.', true, true);
                    return false;
                }
            })
            .catch(function(err) {
                if (typeof onFailReset === 'function') onFailReset();
                showExploreNotice('Network or response error: ' + err.message + '. Preserving operation ID (' + op.action_id + ') and draft for retry.', true, true);
                return false;
            });
        }

        // Reconcile any unresolved pending operation on page load
        if (pendingExploreOp && pendingExploreOp.action_id) {
            fetch(restBase + '?action_id=' + encodeURIComponent(pendingExploreOp.action_id), {
                method: 'GET',
                headers: { 'X-WP-Nonce': nonce }
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                if (d && d.success && d.reconciled && d.reconciled.found && d.reconciled.status === 'committed') {
                    var recOp = pendingExploreOp;
                    window.__cnmRecoveredExplorationOp = {
                        action_id: recOp.action_id,
                        step: recOp.step,
                        reconciled: true
                    };
                    clearPendingExploreOp();
                    var hasNewerDraftRec = false;
                    if (recOp.step === 'explain') {
                        hasNewerDraftRec = cleanupCommittedExplainDraft(recOp.payload && recOp.payload.explanation_text);
                    }
                    applyAuthoritativeExplorationPayload(d, hasNewerDraftRec);
                    showExploreNotice('✓ Recovered saved ' + recOp.step + ' submission (' + recOp.action_id + ') from server without duplicate writes.', false, false);
                } else if (pendingExploreOp) {
                    if (pendingExploreOp.step === 'predict' && pendingExploreOp.payload && pendingExploreOp.payload.prediction_choice) {
                        var rad = document.querySelector('input[name="cnm_predict_choice"][value="' + pendingExploreOp.payload.prediction_choice + '"]');
                        if (rad && !rad.disabled) rad.checked = true;
                    }
                    if (pendingExploreOp.step === 'explain' && pendingExploreOp.payload && pendingExploreOp.payload.explanation_text && studentExplainText) {
                        var newerLocalDraft = null;
                        try { newerLocalDraft = localStorage.getItem(EXP_DRAFT_KEY); } catch (e) {}
                        if (newerLocalDraft && newerLocalDraft.trim() !== '') {
                            studentExplainText.value = newerLocalDraft;
                        } else {
                            studentExplainText.value = pendingExploreOp.payload.explanation_text;
                        }
                        syncExplainDraftIndicator();
                    }
                    showExploreNotice('Unresolved ' + pendingExploreOp.step + ' submission preserved (' + pendingExploreOp.action_id + '). Click Retry to resend.', true, true);
                }
            })
            .catch(function() {
                if (pendingExploreOp) {
                    showExploreNotice('Unresolved ' + pendingExploreOp.step + ' submission preserved (' + pendingExploreOp.action_id + '). Click Retry to resend.', true, true);
                }
            });
        }

        if (btnRetryExploreOp) {
            btnRetryExploreOp.addEventListener('click', function() {
                if (!pendingExploreOp) return;
                var retryOpSnapshot = pendingExploreOp;
                executeExploreMutation(
                    retryOpSnapshot.step,
                    retryOpSnapshot.endpoint,
                    retryOpSnapshot.payload,
                    function(data, completedOp) {
                        var stepLabel = (completedOp && completedOp.step) ? completedOp.step : retryOpSnapshot.step;
                        if (stepLabel === 'explain' && btnSubmitExplain) {
                            btnSubmitExplain.disabled = false;
                            btnSubmitExplain.textContent = 'Update Explanation & Reveal Key Points';
                        }
                        showExploreNotice('✓ Preserved ' + stepLabel + ' submission completed on retry!', false, false);
                    }
                );
            });
        }

        // Live calculation and SVG update (with monotonic client_seq protection)
        function updateModelVisual(rVal, syncServer, isReset) {
            if (!isPredictionLockedJs) {
                showExploreNotice('Please lock in your prediction in Step 1 before adjusting the model.', true, false);
                return Promise.resolve(false);
            }
            rVal = Math.max(0.20, Math.min(2.00, parseFloat(rVal) || 0.50));
            if (!isReset) {
                applyVisualCoordinatesAndReadouts(rVal, 2.0 * 1.00 * (rVal * rVal), false);
            }
            if (!syncServer) {
                hasUnsavedLocalModelAdjustment = true;
                return Promise.resolve(true);
            }
            hasUnsavedLocalModelAdjustment = false;
            var reqSeq = ++clientSeq;
            if (!isReset) {
                latestAppliedSeq = reqSeq;
            }
            var actionId = 'exp_model_' + lessonIdVal + '_s' + studentId + '_seq' + reqSeq + '_' + Date.now();
            return fetch(restBase + '/explore', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                body: JSON.stringify({
                    distance_r: rVal,
                    reset: !!isReset,
                    client_seq: reqSeq,
                    action_id: actionId
                })
            })
            .then(function(res) { return res.json().then(function(d) { return { ok: res.ok, status: res.status, data: d }; }); })
            .then(function(r) {
                if (r.ok && r.data && r.data.success && r.data.state) {
                    var st = r.data.state;
                    var srvSeq = typeof st.client_seq === 'number'
                        ? st.client_seq
                        : (typeof st.last_client_seq === 'number' ? st.last_client_seq : reqSeq);
                    var wasStale = !!(r.data.ignored_stale || r.data.stale_ignored || r.data.applied === false);
                    var matchedAction = (r.data.action_id === actionId) && !wasStale;

                    if (matchedAction) {
                        if (reqSeq >= latestAppliedSeq && srvSeq >= latestAppliedSeq) {
                            latestAppliedSeq = Math.max(latestAppliedSeq, srvSeq);
                            clientSeq = Math.max(clientSeq, srvSeq);
                            applyVisualCoordinatesAndReadouts(st.distance_r, st.computed_i, false);
                        }
                        return true;
                    }

                    if (wasStale && reqSeq >= latestAppliedSeq) {
                        latestAppliedSeq = Math.max(latestAppliedSeq, srvSeq);
                        clientSeq = Math.max(clientSeq, srvSeq);
                        applyVisualCoordinatesAndReadouts(st.distance_r, st.computed_i, false);
                    }
                    return false;
                }
                return false;
            })
            .catch(function() { return false; });
        }

        // Radio highlight for predict options
        var predictRadios = document.querySelectorAll('input[name="cnm_predict_choice"]');
        predictRadios.forEach(function(rad) {
            rad.addEventListener('change', function() {
                document.querySelectorAll('#cnm-predict-options-list label.answer').forEach(function(l) {
                    l.classList.remove('selected');
                    l.style.borderColor = '#2B3B52';
                    l.style.background = '#111A2B';
                });
                var parentLbl = rad.closest('label.answer');
                if (parentLbl) {
                    parentLbl.classList.add('selected');
                    parentLbl.style.borderColor = '#F2B84B';
                    parentLbl.style.background = 'rgba(242,184,75,0.08)';
                }
            });
        });

        // Step 1: Lock in prediction
        if (btnLockPredict) {
            btnLockPredict.addEventListener('click', function() {
                var chosenVal = (pendingExploreOp && pendingExploreOp.step === 'predict' && pendingExploreOp.payload)
                    ? pendingExploreOp.payload.prediction_choice
                    : null;
                if (!chosenVal) {
                    var checkedOpt = document.querySelector('input[name="cnm_predict_choice"]:checked');
                    if (!checkedOpt) {
                        showExploreNotice('Please select a prediction option to lock in your physical hypothesis.', true, false);
                        return;
                    }
                    chosenVal = checkedOpt.value;
                }
                btnLockPredict.disabled = true;
                btnLockPredict.textContent = 'Locking in...';
                executeExploreMutation(
                    'predict',
                    '/predict',
                    { prediction_choice: chosenVal },
                    function() {
                        showExploreNotice('Prediction successfully locked in. Interactive model unlocked!', false, false);
                    },
                    function() {
                        var b = document.getElementById('cnm-btn-lock-prediction');
                        if (b) {
                            b.disabled = false;
                            b.textContent = 'Lock in Prediction & Unlock Model →';
                        }
                    }
                );
            });
        }

        // Step 2: Slider & Stepper listeners
        if (rSlider) {
            rSlider.addEventListener('input', function() {
                updateModelVisual(parseFloat(rSlider.value), false, false);
            });
            rSlider.addEventListener('change', function() {
                updateModelVisual(parseFloat(rSlider.value), true, false);
            });
            rSlider.addEventListener('keydown', function(e) {
                var cur = parseFloat(rSlider.value);
                if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') {
                    e.preventDefault();
                    updateModelVisual(Math.max(0.20, cur - 0.05), true, false);
                } else if (e.key === 'ArrowRight' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    updateModelVisual(Math.min(2.00, cur + 0.05), true, false);
                }
            });
        }

        if (btnStepDec) {
            btnStepDec.addEventListener('click', function() {
                var cur = parseFloat(rSlider ? rSlider.value : 0.50);
                updateModelVisual(Math.max(0.20, cur - 0.05), true, false);
            });
        }
        if (btnStepInc) {
            btnStepInc.addEventListener('click', function() {
                var cur = parseFloat(rSlider ? rSlider.value : 0.50);
                updateModelVisual(Math.min(2.00, cur + 0.05), true, false);
            });
        }
        if (btnPresetHalf) {
            btnPresetHalf.addEventListener('click', function() {
                updateModelVisual(0.50, true, false);
            });
        }
        if (btnPresetOne) {
            btnPresetOne.addEventListener('click', function() {
                updateModelVisual(1.00, true, false);
            });
        }
        if (btnResetExplore) {
            btnResetExplore.addEventListener('click', function() {
                if (!isPredictionLockedJs) return;
                btnResetExplore.disabled = true;
                updateModelVisual(0.50, true, true).then(function(confirmed) {
                    btnResetExplore.disabled = false;
                    if (confirmed) {
                        showExploreNotice('Model distance reset to 0.50 m on server. Prediction choice preserved.', false, false);
                    } else {
                        showExploreNotice('Could not confirm model reset on server. Please retry.', true, false);
                    }
                });
            });
        }
        if (btnGotoExplain) {
            btnGotoExplain.addEventListener('click', function() {
                if (!isPredictionLockedJs) return;
                if (isExplainUnlockedJs && !(pendingExploreOp && pendingExploreOp.step === 'continue_explain')) {
                    if (studentExplainText) {
                        studentExplainText.focus();
                        studentExplainText.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                    return;
                }
                var curR = Math.max(0.20, Math.min(2.00, parseFloat(rSlider ? rSlider.value : 0.50) || 0.50));
                var continuePayload = { continue_to_explain: true };
                if (hasUnsavedLocalModelAdjustment) {
                    var contSeq = ++clientSeq;
                    latestAppliedSeq = contSeq;
                    hasUnsavedLocalModelAdjustment = false;
                    continuePayload.distance_r = curR;
                    continuePayload.client_seq = contSeq;
                }
                btnGotoExplain.disabled = true;
                btnGotoExplain.textContent = 'Continuing to Explain...';
                executeExploreMutation(
                    'continue_explain',
                    '/explore',
                    continuePayload,
                    function(data) {
                        btnGotoExplain.disabled = false;
                        btnGotoExplain.textContent = 'Proceed to Explanation & Reflection →';
                        unlockExplainStep(data && data.state ? data.state : null);
                        showExploreNotice('Exploration recorded. Step 3 (Explain & Self-Reflect) is now unlocked below.', false, false);
                        if (studentExplainText) {
                            studentExplainText.focus();
                            studentExplainText.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                    },
                    function() {
                        btnGotoExplain.disabled = false;
                        btnGotoExplain.textContent = 'Proceed to Explanation & Reflection →';
                    }
                );
            });
        }

        // Step 3: Explanation submit
        if (btnSubmitExplain && studentExplainText) {
            btnSubmitExplain.addEventListener('click', function() {
                if (!isExplainUnlockedJs) {
                    showExploreNotice('Please continue from Step 2 (Explore) before submitting your explanation.', true, false);
                    return;
                }
                var textVal = (pendingExploreOp && pendingExploreOp.step === 'explain' && pendingExploreOp.payload && pendingExploreOp.payload.explanation_text)
                    ? pendingExploreOp.payload.explanation_text
                    : studentExplainText.value.trim();
                if (textVal === '') {
                    showExploreNotice('Please provide your explanation before revealing authored key points.', true, false);
                    return;
                }
                if (!(pendingExploreOp && pendingExploreOp.step === 'explain')) {
                    try { localStorage.setItem(EXP_DRAFT_KEY, textVal); } catch (e) {}
                }
                btnSubmitExplain.disabled = true;
                btnSubmitExplain.textContent = 'Saving explanation...';
                executeExploreMutation(
                    'explain',
                    '/explain',
                    { explanation_text: textVal },
                    function() {
                        btnSubmitExplain.disabled = false;
                        btnSubmitExplain.textContent = 'Update Explanation & Reveal Key Points';
                        showExploreNotice('Explanation saved! Compare your reasoning with the authored key points below.', false, false);
                    },
                    function() {
                        btnSubmitExplain.disabled = false;
                        btnSubmitExplain.textContent = 'Save Explanation & Reveal Key Points →';
                    }
                );
            });
        }

        if (btnSaveReflection) {
            btnSaveReflection.addEventListener('click', function() {
                var chosenComp = (pendingExploreOp && pendingExploreOp.step === 'reflect' && pendingExploreOp.payload && pendingExploreOp.payload.comparison_choice)
                    ? pendingExploreOp.payload.comparison_choice
                    : null;
                if (!chosenComp) {
                    var checkedComp = document.querySelector('input[name="cnm_reflection_comparison"]:checked');
                    if (!checkedComp) {
                        showExploreNotice('Please select how closely your explanation matched, or choose Skip.', true, false);
                        return;
                    }
                    chosenComp = checkedComp.value;
                }
                btnSaveReflection.disabled = true;
                btnSaveReflection.textContent = 'Saving...';
                executeExploreMutation(
                    'reflect',
                    '/reflect',
                    { comparison_choice: chosenComp, skipped: false },
                    function() {
                        btnSaveReflection.disabled = false;
                        btnSaveReflection.textContent = 'Save Reflection';
                        showExploreNotice('Reflection recorded! You may now return to lesson playback.', false, false);
                    },
                    function() {
                        btnSaveReflection.disabled = false;
                        btnSaveReflection.textContent = 'Save Reflection';
                    }
                );
            });
        }

        if (btnSkipReflection) {
            btnSkipReflection.addEventListener('click', function() {
                btnSkipReflection.disabled = true;
                executeExploreMutation(
                    'reflect',
                    '/reflect',
                    { skipped: true },
                    function() {
                        btnSkipReflection.disabled = false;
                        showExploreNotice('Reflection skipped. You may now return to lesson playback.', false, false);
                    },
                    function() {
                        btnSkipReflection.disabled = false;
                    }
                );
            });
        }

        // Return to playback button: switch tab to key-idea, strictly keep playback paused, and restore focus!
        if (btnReturnPlayback) {
            btnReturnPlayback.addEventListener('click', function() {
                if (video) {
                    video.pause();
                }
                if (typeof switchLessonTab === 'function') {
                    switchLessonTab('key-idea', false);
                }
                if (video) {
                    video.pause();
                }
                restoreFocusToPlaybackControl();
            });
        }
    })();

    // ------------------------------------------------------------------
    // REINFORCE academic loop: independent attempt first, separate assisted / solution-viewed evidence,
    // mistake-capture feedback and later reassessment. Evidence is recorded and decided on the server.
    // ------------------------------------------------------------------
    var practiceBoot = window.CNM_PRACTICE || null;
    var PRACTICE_BASE = '/wp-json/cnm-dashboard/v1/practice/';

    function practiceRandomId(prefix) {
        return prefix + '_' + chkId + '_s' + studentId + '_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 8);
    }
    function practiceRequest(method, path, body) {
        var opts = { method: method, headers: { 'X-WP-Nonce': restNonce } };
        if (body) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        return fetch(PRACTICE_BASE + path, opts).then(function(res) {
            return res.text().then(function(t) {
                var json;
                try { json = JSON.parse(t); } catch (e) { json = { error: 'bad_response', message: 'Unexpected server response.' }; }
                return { status: res.status, data: json };
            });
        });
    }
    function practicePendingKey(kind, id) { return 'cnm-practice-pending:' + studentId + ':' + lessonId + ':' + kind + ':' + id; }
    function practiceGetPending(kind, id) {
        try {
            var rec = JSON.parse(sessionStorage.getItem(practicePendingKey(kind, id)) || 'null');
            return (rec && rec.id) ? rec : null;
        } catch (e) { return null; }
    }
    // Unresolved requests retain BOTH their original action_id identity AND original payload across retries/reloads.
    function practiceEnsurePending(kind, id, payload) {
        var existing = practiceGetPending(kind, id);
        if (existing) return existing;
        var rec = { id: practiceRandomId(kind), payload: payload || {} };
        try { sessionStorage.setItem(practicePendingKey(kind, id), JSON.stringify(rec)); } catch (e) {}
        return rec;
    }
    function practiceClearPending(kind, id) { try { sessionStorage.removeItem(practicePendingKey(kind, id)); } catch (e) {} }

    function practiceSetQuestionChoicesLocked(qid, locked, forcedChoice) {
        var box = document.querySelector('.cnm-quiz-question-box[data-question-id="' + qid + '"]');
        if (!box) return;
        box.querySelectorAll('.cnm-quiz-choice-input').forEach(function(inp) {
            if (forcedChoice !== null && forcedChoice !== undefined && forcedChoice !== '') {
                inp.checked = (inp.value === String(forcedChoice));
                var lbl = inp.closest('.answer');
                if (lbl) lbl.classList.toggle('selected', inp.checked);
            }
            inp.disabled = !!locked;
        });
    }

    function practiceShowError(ctrl, message, retryFn) {
        var box = ctrl.querySelector('.cnm-practice-error');
        if (!box) return;
        box.querySelector('.cnm-practice-error-text').textContent = message;
        box.style.display = 'block';
        ctrl._retry = retryFn;
    }
    function practiceHideError(ctrl) {
        var box = ctrl.querySelector('.cnm-practice-error');
        if (box) box.style.display = 'none';
        ctrl._retry = null;
    }

    function renderPracticeStatus(ctrl) {
        var el = ctrl.querySelector('.cnm-practice-status');
        if (!el) return;
        var locked = ctrl.getAttribute('data-locked') === '1';
        var hint = ctrl.getAttribute('data-hint-seen') === '1';
        var sol = ctrl.getAttribute('data-solution-seen') === '1';
        var mode = sol ? 'solution_viewed' : (hint ? 'assisted' : (locked ? 'independent' : 'unanswered'));
        var text = {
            solution_viewed: 'Solution viewed \u2014 this question will not count as independently solved.',
            assisted: 'Assisted \u2014 a hint was viewed for this question.',
            independent: 'Independent attempt recorded \u2713 \u2014 hints and the worked solution are now available.',
            unanswered: 'Not attempted yet \u2014 choose your answer to record your independent attempt.'
        }[mode];
        el.textContent = text;
        el.style.color = (mode === 'independent') ? 'var(--green)' : (mode === 'unanswered' ? 'var(--muted)' : '#f0b36b');
        ctrl.setAttribute('data-mode', mode);
    }

    function practiceRecordAnswer(qid, choice) {
        var ctrl = document.querySelector('.cnm-practice-controls[data-question-id="' + qid + '"]');
        if (!ctrl || ctrl.getAttribute('data-locked') === '1') return;
        var pending = practiceEnsurePending('answer', qid, { choice_id: choice, attempt_number: chkAttemptNumber });
        var authoritativeChoice = (pending.payload && pending.payload.choice_id) ? pending.payload.choice_id : choice;
        practiceSetQuestionChoicesLocked(qid, true, authoritativeChoice);
        var retry = function() { practiceRecordAnswer(qid, authoritativeChoice); };
        practiceRequest('POST', 'answer', {
            checkpoint_id: chkId, question_id: parseInt(qid, 10), choice_id: authoritativeChoice,
            attempt_number: chkAttemptNumber, student_id: studentId,
            action_id: pending.id
        }).then(function(r) {
            if (r.data && r.data.success) {
                var serverChoice = r.data.choice_id || authoritativeChoice;
                practiceClearPending('answer', qid);
                ctrl.setAttribute('data-locked', '1');
                practiceSetQuestionChoicesLocked(qid, false, serverChoice);
                practiceHideError(ctrl);
                renderPracticeStatus(ctrl);
            } else if (r.status >= 400 && r.status < 500) {
                practiceClearPending('answer', qid);
                practiceSetQuestionChoicesLocked(qid, false, null);
                practiceShowError(ctrl, (r.data && r.data.message) || 'Your attempt could not be recorded.', retry);
            } else {
                practiceShowError(ctrl, ((r.data && r.data.message) || 'Your attempt could not be confirmed.') + ' Original answer locked for retry.', retry);
            }
        }).catch(function() {
            practiceShowError(ctrl, 'Network problem: your attempt was not recorded yet. Original answer locked for retry.', retry);
        });
    }

    function practiceReveal(ctrl, kind, skip) {
        var qid = ctrl.getAttribute('data-question-id');
        var gate = ctrl.querySelector('.cnm-practice-gate');
        var locked = ctrl.getAttribute('data-locked') === '1';
        if (!locked && !skip) {
            gate.setAttribute('data-kind', kind);
            gate.style.display = 'block';
            return;
        }
        gate.style.display = 'none';
        var pending = practiceEnsurePending(kind, qid, { kind: kind, skip_attempt: !!skip });
        var effectiveSkip = (pending.payload && pending.payload.skip_attempt !== undefined) ? !!pending.payload.skip_attempt : !!skip;
        var retry = function() { practiceReveal(ctrl, kind, effectiveSkip); };
        practiceRequest('POST', 'reveal', {
            checkpoint_id: chkId, question_id: parseInt(qid, 10), kind: kind, skip_attempt: effectiveSkip,
            allocate_retry_on_completed: true,
            attempt_number: chkAttemptNumber, student_id: studentId,
            action_id: pending.id
        }).then(function(r) {
            var d = r.data || {};
            if (d.success) {
                if (d.attempt_number) {
                    chkAttemptNumber = d.attempt_number;
                }
                practiceClearPending(kind, qid);
                practiceHideError(ctrl);
                var box = ctrl.querySelector(kind === 'hint' ? '.cnm-practice-hint' : '.cnm-practice-solution');
                box.querySelector(kind === 'hint' ? '.cnm-practice-hint-text' : '.cnm-practice-solution-text').textContent = (kind === 'hint' ? d.hint : d.solution) || '';
                box.style.display = 'block';
                if (typeof window.cnmRenderMath === 'function') {
                    window.cnmRenderMath(box);
                }
                ctrl.setAttribute(kind === 'hint' ? 'data-hint-seen' : 'data-solution-seen', '1');
                renderPracticeStatus(ctrl);
                if (kind === 'solution') {
                    var entryRevealBtn = document.getElementById('cnm-btn-solution-entry-reveal');
                    if (entryRevealBtn) {
                        entryRevealBtn.disabled = true;
                        entryRevealBtn.textContent = 'Worked solution revealed';
                    }
                    var entryBanner = document.getElementById('cnm-reinforce-solution-entry-banner');
                    if (entryBanner) {
                        var confMsg = document.getElementById('cnm-solution-revealed-confirmation');
                        if (!confMsg) {
                            confMsg = document.createElement('div');
                            confMsg.id = 'cnm-solution-revealed-confirmation';
                            confMsg.className = 'mini';
                            confMsg.style.marginTop = '10px';
                            confMsg.style.padding = '8px 12px';
                            confMsg.style.background = 'rgba(16, 185, 129, 0.12)';
                            confMsg.style.border = '1px solid rgba(16, 185, 129, 0.35)';
                            confMsg.style.borderRadius = '8px';
                            confMsg.style.color = '#34D399';
                            entryBanner.appendChild(confMsg);
                        }
                        if (d.preserved_first_attempt_independent) {
                            var fa = (typeof practiceBoot !== 'undefined' && practiceBoot && practiceBoot.first_attempt_summary) ? practiceBoot.first_attempt_summary : null;
                            if (fa && fa.total_questions > 0) {
                                confMsg.textContent = 'Solution viewed. Your earlier independent first attempt (' + (fa.independently_solved || 0) + ' of ' + fa.total_questions + ' solved independently) remains preserved as evidence.';
                            } else {
                                confMsg.textContent = 'Solution viewed. Your earlier independent first attempt remains preserved as evidence.';
                            }
                        } else {
                            confMsg.textContent = 'Solution viewed. Recorded separately as solution viewed — this question will not count as independently solved.';
                        }
                    }
                }
            } else if (d.error === 'attempt_first') {
                if (kind === 'solution') {
                    var entryBtnGate = document.getElementById('cnm-btn-solution-entry-reveal');
                    if (entryBtnGate && entryBtnGate.textContent !== 'Worked solution revealed') {
                        entryBtnGate.disabled = false;
                    }
                }
                practiceClearPending(kind, qid);
                gate.setAttribute('data-kind', kind);
                gate.style.display = 'block';
            } else {
                if (kind === 'solution') {
                    var entryBtnErr = document.getElementById('cnm-btn-solution-entry-reveal');
                    if (entryBtnErr && entryBtnErr.textContent !== 'Worked solution revealed') {
                        entryBtnErr.disabled = false;
                    }
                }
                if (r.status >= 400 && r.status < 500) practiceClearPending(kind, qid);
                practiceShowError(ctrl, d.message || 'Could not reveal this. Nothing was recorded.', retry);
            }
        }).catch(function() {
            if (kind === 'solution') {
                var entryBtnCatch = document.getElementById('cnm-btn-solution-entry-reveal');
                if (entryBtnCatch && entryBtnCatch.textContent !== 'Worked solution revealed') {
                    entryBtnCatch.disabled = false;
                }
            }
            practiceShowError(ctrl, 'Network problem: nothing was revealed or recorded. Retry to continue.', retry);
        });
    }

    function renderPracticeSummary(summary) {
        var box = document.getElementById('cnm-practice-summary');
        if (!box || !summary) return;
        var c = summary.counts || {};
        var ind = (c.independent_correct || 0) + (c.independent_incorrect || 0);
        var asst = (c.assisted_correct || 0) + (c.assisted_incorrect || 0);
        var sv = (c.solution_viewed_correct || 0) + (c.solution_viewed_incorrect || 0);
        box.textContent = '';
        var h = document.createElement('div');
        h.style.fontWeight = '700';
        h.textContent = 'Practice evidence: ' + (summary.independently_solved || 0) + ' of ' + (summary.total_questions || 0) + ' solved independently';
        var l = document.createElement('div');
        l.className = 'mini';
        l.style.marginTop = '6px';
        l.id = 'cnm-practice-summary-breakdown';
        l.textContent = 'Independent attempts: ' + ind + ' (' + (c.independent_correct || 0) + ' correct) \u00b7 Assisted (hint): ' + asst + ' \u00b7 Solution viewed: ' + sv + ' \u00b7 Not attempted: ' + (c.unanswered || 0);
        var n = document.createElement('div');
        n.className = 'mini';
        n.style.marginTop = '6px';
        n.textContent = summary.evidence_note || '';
        box.appendChild(h); box.appendChild(l); box.appendChild(n);

        if (practiceBoot && practiceBoot.firstAttemptSummary && ((summary.attempt_number || 0) > 1 || (chkAttemptNumber > 1))) {
            var pres = document.createElement('div');
            pres.id = 'cnm-practice-first-attempt-preserved';
            pres.className = 'mini';
            pres.style.marginTop = '6px';
            pres.style.padding = '6px 10px';
            pres.style.background = 'rgba(59, 130, 246, 0.12)';
            pres.style.border = '1px solid rgba(96, 165, 250, 0.35)';
            pres.style.borderRadius = '6px';
            pres.style.color = '#93C5FD';
            var firstSol = practiceBoot.firstAttemptSummary.independently_solved || 0;
            var firstTot = practiceBoot.firstAttemptSummary.total_questions || 0;
            pres.textContent = 'Preserved Attempt #1 evidence: ' + firstSol + ' of ' + firstTot + ' solved independently · Latest attempt (#' + (summary.attempt_number || chkAttemptNumber) + ') recorded separately.';
            box.appendChild(pres);
        }

        box.style.display = 'block';

        var labels = { independent: null, assisted: 'Assisted (hint)', solution_viewed: 'Solution viewed', unanswered: 'Not attempted' };
        (summary.questions || []).forEach(function(q) {
            var card = document.querySelector('#cnm-checkpoint-results-list [data-question-id="' + q.question_id + '"]');
            if (!card) return;
            var old = card.querySelector('.cnm-mode-badge');
            if (old) old.parentNode.removeChild(old);
            var label = labels[q.mode];
            if (q.mode === 'independent') label = q.is_correct ? 'Solved independently' : 'Independent attempt';
            var b = document.createElement('span');
            b.className = 'tag cnm-mode-badge';
            b.setAttribute('data-mode', q.mode);
            b.setAttribute('data-independent-solve', q.counts_as_independent_solve ? '1' : '0');
            b.style.marginLeft = '6px';
            b.textContent = label;
            var headerRow = card.firstElementChild;
            if (headerRow) headerRow.appendChild(b);
        });
    }

    function renderCapture(practice) {
        var box = document.getElementById('cnm-practice-capture-status');
        var txt = document.getElementById('cnm-practice-capture-text');
        var retryBtn = document.getElementById('cnm-practice-capture-retry');
        if (!box || !txt || !practice) return;
        box.style.display = 'block';
        var needRetry = false;
        if (practice.error) {
            txt.textContent = 'Your answers are saved, but adding mistakes to your Revision Queue did not finish.';
            needRetry = true;
        } else {
            var c = practice.capture || {};
            if (!c.missed) {
                txt.textContent = 'No mistakes to review \u2014 nothing was added to your Revision Queue.';
            } else {
                txt.textContent = c.missed + ' mistake(s) captured: ' + c.newly_added + ' newly added, ' + c.already_in_revision + ' already in your Revision Queue. Each returns later as a reassessment.';
                if (c.failed > 0) { txt.textContent += ' ' + c.failed + ' could not be saved yet.'; needRetry = true; }
            }
        }
        if (retryBtn) retryBtn.style.display = needRetry ? 'inline-block' : 'none';
    }

    function renderReassessments(list) {
        var card = document.getElementById('cnm-reassess-card');
        var host = document.getElementById('cnm-reassess-list');
        if (!card || !host) return;
        host.textContent = '';
        if (!list || !list.length) { card.style.display = 'none'; return; }
        card.style.display = 'block';
        list.forEach(function(item) {
            var wrap = document.createElement('div');
            wrap.className = 'cnm-reassess-item';
            wrap.setAttribute('data-reassessment-id', item.id);
            wrap.setAttribute('data-status', item.status);
            wrap.style.cssText = 'background:#141715; border:1px solid var(--line); border-radius:8px; padding:12px 14px;';
            var q = document.createElement('div');
            q.style.cssText = 'font-weight:600; margin-bottom:8px;';
            q.setAttribute('data-no-i18n', '1');
            q.textContent = item.question_text;
            wrap.appendChild(q);
            var state = document.createElement('div');
            state.className = 'mini cnm-reassess-state';
            state.setAttribute('role', 'status');
            wrap.appendChild(state);
            if (item.status === 'passed') {
                practiceClearPending('reassess', item.id);
                state.textContent = '\u2713 Passed independently';
                state.style.color = 'var(--green)';
            } else if (!item.is_due) {
                practiceClearPending('reassess', item.id);
                if (item.status === 'failed') {
                    state.textContent = 'Not correct last time \u2014 rescheduled for ' + item.due_date + ' after revision.';
                    state.style.color = '#f0b36b';
                } else {
                    state.textContent = 'Opens on ' + item.due_date + ' (after your revision).';
                }
            } else {
                var pendingRa = practiceGetPending('reassess', item.id);
                var lockedChoice = (pendingRa && pendingRa.payload && pendingRa.payload.choice_id) ? String(pendingRa.payload.choice_id) : null;
                if (lockedChoice) {
                    state.textContent = 'Unresolved answer preserved. Press submit again \u2014 it will not be counted twice.';
                    state.style.color = '#f87171';
                } else if (item.status === 'failed') {
                    state.textContent = 'Scheduled reassessment ready \u2014 answer independently without hints.';
                    state.style.color = '#f0b36b';
                }
                var form = document.createElement('div');
                form.className = 'cnm-reassess-form';
                form.style.cssText = 'display:flex; flex-direction:column; gap:8px; margin-top:8px;';
                item.choices.forEach(function(ch) {
                    var lab = document.createElement('label');
                    lab.className = 'answer';
                    lab.style.cssText = 'display:flex; align-items:center; gap:10px; cursor:pointer; min-height:44px;';
                    var inp = document.createElement('input');
                    inp.type = 'radio';
                    inp.name = 'reassess_' + item.id;
                    inp.value = ch.id;
                    inp.className = 'cnm-reassess-choice';
                    inp.style.accentColor = 'var(--gold)';
                    if (lockedChoice !== null) {
                        inp.checked = (ch.id === lockedChoice);
                        inp.disabled = true;
                    }
                    var s1 = document.createElement('strong'); s1.style.color = 'var(--gold)'; s1.textContent = ch.id + '.';
                    var s2 = document.createElement('span'); s2.setAttribute('data-no-i18n', '1'); s2.textContent = ch.text;
                    lab.appendChild(inp); lab.appendChild(s1); lab.appendChild(s2);
                    form.appendChild(lab);
                });
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn primary cnm-reassess-submit';
                btn.style.minHeight = '44px';
                btn.textContent = 'Submit reassessment';
                btn.addEventListener('click', function() { submitReassessment(item, wrap, btn); });
                form.appendChild(btn);
                wrap.appendChild(form);
                var fb = document.createElement('div');
                fb.className = 'feedback cnm-reassess-feedback';
                fb.style.cssText = 'display:none; margin-top:10px; font-size:12px;';
                wrap.appendChild(fb);
            }
            host.appendChild(wrap);
        });
        if (typeof window.cnmRenderMath === 'function') {
            window.cnmRenderMath(host);
        }
    }

    function submitReassessment(item, wrap, btn) {
        var existingPending = practiceGetPending('reassess', item.id);
        var picked = wrap.querySelector('.cnm-reassess-choice:checked');
        var state = wrap.querySelector('.cnm-reassess-state');
        var fb = wrap.querySelector('.cnm-reassess-feedback');
        var chosenVal = (existingPending && existingPending.payload && existingPending.payload.choice_id)
            ? String(existingPending.payload.choice_id)
            : (picked ? picked.value : '');
        if (!chosenVal) { state.textContent = 'Choose an answer first.'; state.style.color = '#f0b36b'; return; }
        var pending = practiceEnsurePending('reassess', item.id, { choice_id: chosenVal });
        chosenVal = (pending.payload && pending.payload.choice_id) ? String(pending.payload.choice_id) : chosenVal;
        wrap.querySelectorAll('.cnm-reassess-choice').forEach(function(inp) {
            inp.checked = (inp.value === chosenVal);
            inp.disabled = true;
        });
        btn.disabled = true;
        state.textContent = 'Checking on the server...';
        practiceRequest('POST', 'reassess', {
            reassessment_id: item.id, choice_id: chosenVal, action_id: pending.id, student_id: studentId
        }).then(function(r) {
            btn.disabled = false;
            var d = r.data || {};
            if (d.success) {
                practiceClearPending('reassess', item.id);
                state.style.color = d.is_correct ? 'var(--green)' : '#f0b36b';
                if (d.is_correct) {
                    state.textContent = '\u2713 Correct \u2014 passed independently.';
                    fb.textContent = 'Correct answer: ' + d.correct_choice_id + '. ' + (d.explanation || '');
                    fb.style.display = 'block';
                    refreshReassessments();
                } else {
                    state.textContent = '\u2715 Not correct this time \u2014 rescheduled for ' + (d.due_date || 'your next revision day') + ' after revision.';
                    fb.textContent = 'Correct answer: ' + d.correct_choice_id + '. ' + (d.explanation || '');
                    fb.style.display = 'block';
                    // Feedback was revealed and reassessment is now rescheduled server-side: remove immediate retry form.
                    btn.style.display = 'none';
                    wrap.setAttribute('data-status', 'failed');
                }
            } else if (r.status >= 400 && r.status < 500) {
                practiceClearPending('reassess', item.id);
                wrap.querySelectorAll('.cnm-reassess-choice').forEach(function(inp) { inp.disabled = false; });
                state.style.color = '#f87171';
                state.textContent = (d.message || 'Could not record your answer.');
            } else {
                state.style.color = '#f87171';
                state.textContent = (d.message || 'Could not record your answer.') + ' Original answer locked; press submit again to retry.';
            }
        }).catch(function() {
            btn.disabled = false;
            state.style.color = '#f87171';
            state.textContent = 'Network problem: your answer was not confirmed. Press submit again \u2014 it will not be counted twice.';
        });
    }

    function refreshReassessments() {
        return practiceRequest('GET', 'reassessments?lesson_id=' + lessonId + '&student_id=' + studentId).then(function(r) {
            if (r.data && r.data.success) renderReassessments(r.data.reassessments || []);
        }).catch(function() {});
    }

    function runCapture(attemptNumber) {
        return practiceRequest('POST', 'capture', {
            checkpoint_id: chkId, attempt_number: attemptNumber, student_id: studentId
        }).then(function(r) {
            if (r.data && r.data.success) {
                renderCapture(r.data.practice);
                return refreshReassessments();
            }
            renderCapture({ error: 'capture_failed' });
        }).catch(function() { renderCapture({ error: 'capture_failed' }); });
    }

    function practiceAfterSubmit(data) {
        if (!practiceBoot || !data) return;
        var pr = data.practice || null;
        if (pr && pr.summary) renderPracticeSummary(pr.summary);
        if (pr) renderCapture(pr);
        refreshReassessments();
    }

    if (practiceBoot && practiceBoot.enabled) {
        document.querySelectorAll('.cnm-practice-controls').forEach(function(ctrl) {
            renderPracticeStatus(ctrl);
            var qid = ctrl.getAttribute('data-question-id');
            if (ctrl.getAttribute('data-locked') === '1') {
                practiceClearPending('answer', qid);
            } else {
                var pendingAns = practiceGetPending('answer', qid);
                if (pendingAns && pendingAns.payload && pendingAns.payload.choice_id) {
                    var lockedAns = String(pendingAns.payload.choice_id);
                    practiceSetQuestionChoicesLocked(qid, true, lockedAns);
                    practiceShowError(ctrl, 'Unresolved attempt preserved. Retry to confirm your locked answer.', function() {
                        practiceRecordAnswer(qid, lockedAns);
                    });
                }
            }
        });
        document.querySelectorAll('.cnm-quiz-choice-input').forEach(function(input) {
            input.addEventListener('change', function() {
                var box = input.closest('.cnm-quiz-question-box');
                if (box) practiceRecordAnswer(box.getAttribute('data-question-id'), input.value);
            });
        });
        document.addEventListener('click', function(e) {
            var rb = e.target.closest('.cnm-practice-reveal');
            if (rb) { practiceReveal(rb.closest('.cnm-practice-controls'), rb.getAttribute('data-kind'), false); return; }
            var sk = e.target.closest('.cnm-practice-skip');
            if (sk) {
                var c = sk.closest('.cnm-practice-controls');
                practiceReveal(c, c.querySelector('.cnm-practice-gate').getAttribute('data-kind') || 'solution', true);
                return;
            }
            var rt = e.target.closest('.cnm-practice-retry');
            if (rt) { var c2 = rt.closest('.cnm-practice-controls'); if (c2 && c2._retry) c2._retry(); return; }
            if (e.target.closest('#cnm-practice-capture-retry')) { runCapture(practiceBoot.attemptNumber || chkAttemptNumber); }
        });
        if (practiceBoot.summary) renderPracticeSummary(practiceBoot.summary);
        renderReassessments(practiceBoot.reassessments || []);
        if (practiceBoot.completed && practiceBoot.capturePending > 0) {
            runCapture(practiceBoot.attemptNumber || chkAttemptNumber);
        }
    }
    // ------------------------------------------------------------------
    // Contextual Timestamped Doubts Form: Single Pending Action ID & Idempotent Submission Loop
    // ------------------------------------------------------------------
    var toggleDoubtBtn = document.getElementById('cnm-btn-toggle-ask-doubt');
    var doubtFormBox = document.getElementById('cnm-doubt-form-box');
    var btnCancelDoubt = document.getElementById('cnm-btn-cancel-doubt');
    var btnDiscardDoubt = document.getElementById('cnm-btn-discard-doubt');
    var btnSubmitDoubt = document.getElementById('cnm-btn-submit-doubt');
    var lockedTimeSpan = document.getElementById('cnm-doubt-locked-time');

    var capturedDoubtTimestamp = 0;
    var DOUBT_PREFIX = 'cnm-doubt-draft:';
    var DOUBT_DRAFT_KEY = DOUBT_PREFIX + studentId + ':' + lessonId;
    var DOUBT_PENDING_KEY = 'cnm-doubt-pending:' + studentId + ':' + lessonId;
    var pendingDoubt = null;

    function restoreDoubtState() {
        var titleInput = document.getElementById('cnm-doubt-title-input');
        var contentInput = document.getElementById('cnm-doubt-content-input');
        var errBox = document.getElementById('cnm-doubt-form-error');

        // Check for preserved pending submission first (across reload / re-auth / failed attempt)
        try {
            var rawPending = sessionStorage.getItem(DOUBT_PENDING_KEY);
            if (rawPending) {
                pendingDoubt = JSON.parse(rawPending);
                if (pendingDoubt && pendingDoubt.actionId) {
                    if (titleInput && pendingDoubt.title) {
                        titleInput.value = pendingDoubt.title;
                        titleInput.readOnly = true;
                    }
                    if (contentInput && pendingDoubt.content) {
                        contentInput.value = pendingDoubt.content;
                        contentInput.readOnly = true;
                    }
                    if (pendingDoubt.timestamp !== undefined) {
                        capturedDoubtTimestamp = pendingDoubt.timestamp;
                        if (lockedTimeSpan) lockedTimeSpan.textContent = formatTime(capturedDoubtTimestamp);
                    }
                    if (btnSubmitDoubt) btnSubmitDoubt.textContent = '↻ Retry Submission';
                    if (btnDiscardDoubt) {
                        btnDiscardDoubt.textContent = 'Discard Pending Request';
                        btnDiscardDoubt.style.display = 'inline-block';
                    }
                    if (errBox) {
                        errBox.textContent = '⚠️ Preserved unresolved submission from earlier attempt. Retrying will check and resend the original submission. Input fields are locked to preserve submission identity. Click "Discard Pending Request" to start a new doubt (local browser state only; does not delete server records).';
                        errBox.style.display = 'block';
                    }
                    return true;
                }
            }
        } catch (e) {}

        // Fall back to stored draft (editable)
        if (titleInput) titleInput.readOnly = false;
        if (contentInput) contentInput.readOnly = false;
        try {
            var rawDraft = sessionStorage.getItem(DOUBT_DRAFT_KEY);
            if (rawDraft) {
                var draft = JSON.parse(rawDraft);
                if (draft) {
                    if (titleInput && draft.title) titleInput.value = draft.title;
                    if (contentInput && draft.content) contentInput.value = draft.content;
                    if (draft.timestamp !== undefined) {
                        capturedDoubtTimestamp = draft.timestamp;
                        if (lockedTimeSpan) lockedTimeSpan.textContent = formatTime(capturedDoubtTimestamp);
                    }
                }
            }
        } catch (e) {}
        return false;
    }

    // Initialize state on page load
    restoreDoubtState();

    if (toggleDoubtBtn && doubtFormBox) {
        toggleDoubtBtn.addEventListener('click', function() {
            var isOpen = (doubtFormBox.style.display === 'block');
            if (isOpen) {
                doubtFormBox.style.display = 'none';
            } else {
                var hasPending = restoreDoubtState();
                if (!hasPending && !pendingDoubt) {
                    // Capture timestamp at the exact moment form opens
                    capturedDoubtTimestamp = video ? Math.floor(video.currentTime) : 0;
                    if (lockedTimeSpan) lockedTimeSpan.textContent = formatTime(capturedDoubtTimestamp);
                }
                doubtFormBox.style.display = 'block';
                saveDoubtDraft();
            }
        });
    }

    // Save draft on typing (only when no unresolved submission is pending)
    var titleInput = document.getElementById('cnm-doubt-title-input');
    var contentInput = document.getElementById('cnm-doubt-content-input');
    var localDraftBadge = document.getElementById('cnm-doubt-local-draft-badge');
    function saveDoubtDraft() {
        if (pendingDoubt && pendingDoubt.actionId) return;
        try {
            sessionStorage.setItem(DOUBT_DRAFT_KEY, JSON.stringify({
                title: titleInput ? titleInput.value : '',
                content: contentInput ? contentInput.value : '',
                timestamp: capturedDoubtTimestamp
            }));
            if (localDraftBadge && ((titleInput && titleInput.value) || (contentInput && contentInput.value))) {
                localDraftBadge.textContent = '✓ Saved as private draft on this device';
                localDraftBadge.style.color = '#34D399';
            }
        } catch (e) {
            if (localDraftBadge) {
                localDraftBadge.textContent = 'Private draft (local storage unavailable)';
                localDraftBadge.style.color = '#f0b36b';
            }
        }
    }
    if (titleInput) titleInput.addEventListener('input', saveDoubtDraft);
    if (contentInput) contentInput.addEventListener('input', saveDoubtDraft);

    if (btnCancelDoubt && doubtFormBox) {
        btnCancelDoubt.addEventListener('click', function() {
            doubtFormBox.style.display = 'none';
        });
    }

    if (btnDiscardDoubt) {
        btnDiscardDoubt.addEventListener('click', function() {
            try {
                sessionStorage.removeItem(DOUBT_PENDING_KEY);
                sessionStorage.removeItem(DOUBT_DRAFT_KEY);
            } catch (e) {}
            pendingDoubt = null;
            if (titleInput) {
                titleInput.value = '';
                titleInput.readOnly = false;
            }
            if (contentInput) {
                contentInput.value = '';
                contentInput.readOnly = false;
            }
            var errBox = document.getElementById('cnm-doubt-form-error');
            if (errBox) {
                errBox.style.display = 'none';
                errBox.textContent = '';
            }
            if (btnSubmitDoubt) {
                btnSubmitDoubt.disabled = false;
                btnSubmitDoubt.textContent = 'Submit Doubt';
            }
            btnDiscardDoubt.style.display = 'none';
        });
    }

    if (btnSubmitDoubt) {
        btnSubmitDoubt.addEventListener('click', function() {
            var errBox = document.getElementById('cnm-doubt-form-error');
            var succBox = document.getElementById('cnm-doubt-form-success');

            // Preserve submission identity across retries:
            // If already pending, reuse existing pending identity, title, content, timestamp (DO NOT MUTATE)
            var isRetry = !!(pendingDoubt && pendingDoubt.actionId);

            if (!isRetry) {
                var titleVal = titleInput ? titleInput.value.trim() : '';
                var contentVal = contentInput ? contentInput.value.trim() : '';

                if (!titleVal || !contentVal) {
                    if (errBox) {
                        errBox.textContent = 'Please enter both a title and description for your doubt.';
                        errBox.style.display = 'block';
                    }
                    return;
                }

                var doubtActionId = 'dbt_' + lessonId + '_' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 8);
                pendingDoubt = {
                    actionId: doubtActionId,
                    title: titleVal,
                    content: contentVal,
                    timestamp: capturedDoubtTimestamp
                };
            } else {
                // Ensure inputs reflect the immutable pending payload
                if (titleInput) titleInput.value = pendingDoubt.title;
                if (contentInput) contentInput.value = pendingDoubt.content;
                capturedDoubtTimestamp = pendingDoubt.timestamp;
                if (lockedTimeSpan) lockedTimeSpan.textContent = formatTime(capturedDoubtTimestamp);
            }

            // Lock pending fields read-only while unresolved
            if (titleInput) titleInput.readOnly = true;
            if (contentInput) contentInput.readOnly = true;

            btnSubmitDoubt.disabled = true;
            btnSubmitDoubt.textContent = isRetry ? 'Checking/resending submission...' : 'Submitting to faculty...';
            if (errBox) errBox.style.display = 'none';

            // Immediately persist pending submission to survive network failure or page reload
            try {
                sessionStorage.setItem(DOUBT_PENDING_KEY, JSON.stringify(pendingDoubt));
            } catch (e) {}

            var payload = {
                action_id: pendingDoubt.actionId,
                student_id: studentId,
                course_id: parseInt(<?php echo (int)($lesson['course_id'] ?? 0); ?>, 10),
                lesson_id: lessonId,
                title: pendingDoubt.title,
                content: pendingDoubt.content,
                reference_type: 'video_timestamp',
                video_timestamp_seconds: pendingDoubt.timestamp
            };

            fetch('/wp-json/cnm-dashboard/v1/courses/doubts/submit', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify(payload)
            })
            .then(function(res) { return res.json().then(function(d) { return { ok: res.ok, status: res.status, data: d }; }); })
            .then(function(r) {
                btnSubmitDoubt.disabled = false;
                if (r.ok && r.data && r.data.success) {
                    // Confirmed acceptance: clear pending state and draft
                    try {
                        sessionStorage.removeItem(DOUBT_PENDING_KEY);
                        sessionStorage.removeItem(DOUBT_DRAFT_KEY);
                    } catch (e) {}
                    pendingDoubt = null;
                    btnSubmitDoubt.textContent = 'Submit Doubt';
                    if (btnDiscardDoubt) btnDiscardDoubt.style.display = 'none';

                    if (succBox) {
                        succBox.textContent = '✓ Doubt submitted successfully to faculty.';
                        succBox.style.display = 'block';
                    }
                    if (titleInput) {
                        titleInput.value = '';
                        titleInput.readOnly = false;
                    }
                    if (contentInput) {
                        contentInput.value = '';
                        contentInput.readOnly = false;
                    }

                    // Render authoritative saved record returned by server (Requirement 4)
                    var serverRecord = (r.data && r.data.doubt) ? r.data.doubt : {
                        id: r.data.doubt_id || 0,
                        title: payload.title,
                        content: payload.content,
                        status: 'open',
                        timestamp_seconds: payload.video_timestamp_seconds,
                        replies: []
                    };
                    if (typeof window.__cnmUpsertMainColumnDoubtCard === 'function') {
                        window.__cnmUpsertMainColumnDoubtCard(serverRecord);
                    }
                    if (typeof window.__cnmUpsertDrawerDoubtCard === 'function') {
                        window.__cnmUpsertDrawerDoubtCard(serverRecord);
                    }
                    if (typeof window.__cnmSyncSavedDoubtsCounts === 'function') {
                        window.__cnmSyncSavedDoubtsCounts();
                    }

                    setTimeout(function() {
                        if (doubtFormBox) doubtFormBox.style.display = 'none';
                        if (succBox) succBox.style.display = 'none';
                    }, 2000);
                } else {
                    // Failed or ambiguous response: keep fields locked read-only and offer retry
                    if (titleInput) titleInput.readOnly = true;
                    if (contentInput) contentInput.readOnly = true;
                    btnSubmitDoubt.textContent = '↻ Retry Submission';
                    if (btnDiscardDoubt) {
                        btnDiscardDoubt.textContent = 'Discard Pending Request';
                        btnDiscardDoubt.style.display = 'inline-block';
                    }
                    if (errBox) {
                        errBox.textContent = 'Submission unresolved (' + r.status + '): ' + ((r.data && (r.data.message || r.data.error)) || 'Unknown response') + '. Your original submission is locked and preserved. Retrying will check and resend the original submission.';
                        errBox.style.display = 'block';
                    }
                }
            })
            .catch(function(err) {
                // Network failure or lost response: keep fields locked read-only and offer retry
                btnSubmitDoubt.disabled = false;
                if (titleInput) titleInput.readOnly = true;
                if (contentInput) contentInput.readOnly = true;
                btnSubmitDoubt.textContent = '↻ Retry Submission';
                if (btnDiscardDoubt) {
                    btnDiscardDoubt.textContent = 'Discard Pending Request';
                    btnDiscardDoubt.style.display = 'inline-block';
                }
                if (errBox) {
                    errBox.textContent = 'Network error: ' + err.message + '. Your submission identity and payload are locked and preserved. Retrying will check and resend the original submission.';
                    errBox.style.display = 'block';
                }
            });
        });
    }

    // ------------------------------------------------------------------
    // RECONNECT v1: Video Unavailable Recovery, Outline Seek, Ask Moment,
    // Share Preview, Visual Viewer, Formula Viewer, Handbook, Practice Retry, & Drawer
    // ------------------------------------------------------------------
    var isPreviewMode = playerWrapper ? (playerWrapper.getAttribute('data-preview') === '1') : false;
    var btnRetryVideo = document.getElementById('cnm-btn-retry-video');
    var linkViewResources = document.getElementById('cnm-link-view-resources');
    if (btnRetryVideo && video) {
        btnRetryVideo.addEventListener('click', function() {
            if (hasFiniteMediaDuration() && video.currentTime > 0) {
                savedPosition = Math.max(savedPosition, Math.floor(video.currentTime));
            }
            if (savedPosition > 0) {
                pendingRestorePosition = savedPosition;
            }
            metadataInitialized = false;
            playerWrapper.setAttribute('data-position-restored', '0');
            btnRetryVideo.disabled = true;
            setStatus('Retrying video stream...', 'warning');
            var sessionUrl = '/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/session' + (isPreviewMode ? '?preview=1' : '');
            fetch(sessionUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify(isPreviewMode ? { preview: 1 } : {})
            })
            .then(function(res) {
                return res.json().catch(function() { return {}; }).then(function(d) {
                    return { status: res.status, ok: res.ok, data: d };
                });
            })
            .then(function(r) {
                btnRetryVideo.disabled = false;
                if (r.status === 401) {
                    showVideoUnavailableState('Video could not be loaded.', 'session_expired');
                    return;
                }
                if (r.status === 403) {
                    var code403 = (r.data && r.data.error === 'unpublished') ? 'unpublished' : 'access_removed';
                    showVideoUnavailableState('Video could not be loaded.', code403);
                    return;
                }
                if (r.status === 404) {
                    showVideoUnavailableState('Video could not be loaded.', 'unpublished');
                    return;
                }
                if (!r.ok || r.status >= 500) {
                    showVideoUnavailableState('Video could not be loaded.', 'network_error');
                    return;
                }
                var unavailBox = document.getElementById('cnm-video-unavailable-state');
                if (unavailBox) unavailBox.style.display = 'none';
                mediaFailed = false;
                if (playBtn) playBtn.disabled = false;
                if (r.data && r.data.stream_url) {
                    attachCnmVideoSource(video, r.data.stream_url);
                }
                video.load();
            })
            .catch(function() {
                btnRetryVideo.disabled = false;
                showVideoUnavailableState('Video could not be loaded.', 'network_error');
            });
        });
    }
    if (linkViewResources) {
        linkViewResources.addEventListener('click', function() {
            var visTab = document.getElementById('tab-visuals');
            var fcTab = document.getElementById('tab-formula-chart');
            var hbTab = document.getElementById('tab-handbook');
            var keyTab = document.getElementById('tab-key-idea');
            if (visTab && visTab.getAttribute('data-expect-published') === '1') {
                visTab.click();
            } else if (hbTab && hbTab.getAttribute('data-expect-published') === '1') {
                hbTab.click();
            } else if (fcTab && fcTab.getAttribute('data-expect-published') === '1') {
                fcTab.click();
            } else if (keyTab) {
                keyTab.click();
            }
            var suppCard = document.getElementById('cnm-lesson-supplements-card');
            if (suppCard) suppCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    function returnToLessonFromResource() {
        switchLessonTab('key-idea', true);
        if (videoContainer) {
            videoContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        if (playBtn && !playBtn.disabled) {
            playBtn.focus({ preventScroll: true });
        }
    }

    var btnReturnFromVisual = document.getElementById('cnm-btn-return-from-visual');
    if (btnReturnFromVisual) {
        btnReturnFromVisual.addEventListener('click', returnToLessonFromResource);
    }
    var btnReturnFromFormula = document.getElementById('cnm-btn-return-from-formula');
    if (btnReturnFromFormula) {
        btnReturnFromFormula.addEventListener('click', returnToLessonFromResource);
    }
    var btnReturnFromHb = document.getElementById('cnm-btn-return-from-handbook');
    if (btnReturnFromHb) {
        btnReturnFromHb.addEventListener('click', returnToLessonFromResource);
    }

    // Live Resource Availability State Handler (Visuals, Formula Reference, Handbook)
    var supplementRequestSeq = { 'visuals': 0, 'formula-chart': 0, 'handbook': 0 };

    function getResourceContentWrap(resourceType) {
        if (resourceType === 'visuals') return document.getElementById('cnm-visual-viewer-content');
        if (resourceType === 'formula-chart') return document.getElementById('cnm-formula-viewer-content');
        return document.getElementById('cnm-handbook-reader-content');
    }

    function renderResourceLiveBanner(resourceType, stateCode, titleText, detailText, showRetry) {
        var banner = document.getElementById('cnm-resource-live-state-' + resourceType);
        var contentWrap = getResourceContentWrap(resourceType);
        if (!banner) return;
        banner.setAttribute('data-resource-state', stateCode);
        if (stateCode === 'ready') {
            banner.style.display = 'none';
            banner.innerHTML = '';
            if (contentWrap) contentWrap.style.display = 'block';
            return;
        }
        if (contentWrap && stateCode !== 'loading') {
            contentWrap.style.display = 'none';
        }
        banner.style.display = 'block';
        banner.innerHTML = '';

        var row = document.createElement('div');
        row.style.cssText = 'display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; text-align:left;';

        var textCol = document.createElement('div');
        var strongEl = document.createElement('strong');
        strongEl.style.cssText = 'display:block; color:#F4F7FC; margin-bottom:4px;';
        strongEl.textContent = titleText;
        var spanEl = document.createElement('span');
        spanEl.className = 'muted';
        spanEl.style.cssText = 'color:#BBC7D8; line-height:1.5;';
        spanEl.textContent = detailText;
        textCol.appendChild(strongEl);
        textCol.appendChild(spanEl);
        row.appendChild(textCol);

        var actionsCol = document.createElement('div');
        actionsCol.style.cssText = 'display:flex; gap:8px; align-items:center; flex-wrap:wrap;';
        if (showRetry) {
            var retryBtn = document.createElement('button');
            retryBtn.type = 'button';
            retryBtn.id = 'cnm-resource-retry-' + resourceType;
            retryBtn.className = 'btn primary cnm-btn-retry-resource';
            retryBtn.setAttribute('data-resource-type', resourceType);
            retryBtn.style.cssText = 'background:#F2B84B; color:#070E1B; border-color:#F2B84B; font-weight:700;';
            retryBtn.textContent = 'Retry resource';
            retryBtn.addEventListener('click', function() {
                refreshLessonSupplements(resourceType, true);
            });
            actionsCol.appendChild(retryBtn);
        }
        var backBtn = document.createElement('button');
        backBtn.type = 'button';
        backBtn.className = 'btn';
        backBtn.textContent = '← Return to lesson';
        backBtn.addEventListener('click', returnToLessonFromResource);
        actionsCol.appendChild(backBtn);
        row.appendChild(actionsCol);

        banner.appendChild(row);
    }

    function rebuildVisualsViewerFromPayload(visuals, unavailableVisuals) {
        if (!Array.isArray(visuals) || visuals.length === 0) {
            return false;
        }
        var selectorList = document.getElementById('cnm-visual-selector-list');
        var partialBox = document.getElementById('cnm-visual-partial-unavailable');
        var activeBtnEl = document.querySelector('.cnm-visual-select-btn.primary');
        var urlVisualId = '';
        try {
            var vParams = new URLSearchParams(window.location.search);
            urlVisualId = vParams.get('visual_id') || vParams.get('visual') || '';
        } catch (e) {}
        var prevSelectedId = urlVisualId || (activeBtnEl ? (activeBtnEl.getAttribute('data-visual-id') || '') : '');
        if (!prevSelectedId) {
            try { prevSelectedId = sessionStorage.getItem(VISUAL_MEM_KEY) || ''; } catch (e) {}
        }

        var buttons = [];
        var matchedBtn = null;
        if (selectorList) {
            selectorList.innerHTML = '';
            visuals.forEach(function(vis, vIdx) {
                var vId = String(vis.id || ('vis_' + vIdx));
                var vUrl = String(vis.url || '');
                if (isPreviewMode && vUrl && vUrl.indexOf('preview=1') === -1) {
                    vUrl += (vUrl.indexOf('?') === -1 ? '?preview=1' : '&preview=1');
                }
                var vTitle = String(vis.title || ('Diagram #' + (vIdx + 1)));
                var vLabel = String(vis.label || 'Concept Diagram');
                var vAlt = String(vis.alt_text || vTitle || 'Concept diagram');
                var vCaption = String(vis.caption || '');

                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn cnm-visual-select-btn';
                btn.setAttribute('data-visual-id', vId);
                btn.setAttribute('data-url', vUrl);
                btn.setAttribute('data-title', vTitle);
                btn.setAttribute('data-label', vLabel);
                btn.setAttribute('data-alt', vAlt);
                btn.setAttribute('data-caption', vCaption);
                btn.textContent = vTitle;
                btn.addEventListener('click', function() {
                    selectConceptVisualButton(btn, true);
                });
                selectorList.appendChild(btn);
                buttons.push(btn);
                if (prevSelectedId && vId === prevSelectedId) {
                    matchedBtn = btn;
                }
            });
            selectorList.style.display = visuals.length > 1 ? 'flex' : 'none';
        }

        var removedSelectionNote = '';
        if (prevSelectedId && !matchedBtn) {
            removedSelectionNote = 'The previously selected diagram is no longer available. Showing the first available diagram.';
        }

        if (partialBox) {
            var unavailCount = Array.isArray(unavailableVisuals) ? unavailableVisuals.length : 0;
            if (unavailCount > 0 || removedSelectionNote) {
                partialBox.innerHTML = '';
                var strongNote = document.createElement('strong');
                strongNote.style.color = '#F2B84B';
                strongNote.textContent = 'Note: ';
                partialBox.appendChild(strongNote);
                var msgParts = [];
                if (removedSelectionNote) msgParts.push(removedSelectionNote);
                if (unavailCount > 0) msgParts.push(unavailCount + ' additional diagram(s) registered for this lesson are currently unavailable.');
                partialBox.appendChild(document.createTextNode(msgParts.join(' ')));
                partialBox.setAttribute('data-resource-state', unavailCount > 0 ? 'unavailable' : 'notice');
                partialBox.style.display = 'block';
            } else {
                partialBox.innerHTML = '';
                partialBox.setAttribute('data-resource-state', 'ready');
                partialBox.style.display = 'none';
            }
        }

        var targetBtn = matchedBtn || buttons[0] || null;
        if (targetBtn) {
            selectConceptVisualButton(targetBtn, Boolean(matchedBtn));
            var altSpan = document.getElementById('cnm-visual-viewer-alt-text');
            if (altSpan) {
                altSpan.textContent = targetBtn.getAttribute('data-alt') || targetBtn.getAttribute('data-title') || 'Concept diagram';
            }
        }

        var tabVis = document.getElementById('tab-visuals');
        if (tabVis) tabVis.setAttribute('data-expect-published', '1');
        var saveVisBtn = document.getElementById('cnm-btn-save-visual');
        var askVisBtn = document.getElementById('cnm-btn-ask-visual');
        if (saveVisBtn) saveVisBtn.style.display = 'inline-flex';
        if (askVisBtn) askVisBtn.style.display = 'inline-flex';
        return true;
    }

    function rebuildFormulaViewerFromPayload(formulaChart) {
        if (!formulaChart || typeof formulaChart !== 'object') return false;
        var entries = Array.isArray(formulaChart.entries) && formulaChart.entries.length
            ? formulaChart.entries
            : (Array.isArray(formulaChart.formulas) ? formulaChart.formulas : []);
        if (!entries.length) return false;

        var titleEl = document.getElementById('cnm-formula-chart-title');
        if (titleEl) {
            titleEl.textContent = String(formulaChart.title || 'Formula Chart');
        }
        var overviewBox = document.getElementById('cnm-formula-chart-overview');
        var overviewText = document.getElementById('cnm-formula-chart-overview-text');
        var ovVal = String(formulaChart.overview || formulaChart.summary || '').trim();
        if (overviewBox) {
            if (ovVal) {
                if (overviewText) {
                    overviewText.textContent = ovVal;
                } else {
                    overviewBox.innerHTML = '';
                    var st = document.createElement('strong');
                    st.style.color = '#F2B84B';
                    st.textContent = 'Axis & Reference Conditions: ';
                    overviewBox.appendChild(st);
                    var sp = document.createElement('span');
                    sp.id = 'cnm-formula-chart-overview-text';
                    sp.textContent = ovVal;
                    overviewBox.appendChild(sp);
                }
                overviewBox.style.display = 'block';
            } else {
                overviewBox.style.display = 'none';
            }
        }

        var listEl = document.getElementById('cnm-formula-entries-list');
        if (!listEl) return false;
        listEl.innerHTML = '';

        entries.forEach(function(fEntry, fIdx) {
            var fName = String(fEntry.name || fEntry.label || 'Relation');
            var fExpr = String(fEntry.expression || '');
            var fUnits = String(fEntry.units || '');
            var fCond = String(fEntry.conditions || '');
            var fId = String(fEntry.id || ('formula_' + fIdx));
            var fAccessible = String(fEntry.accessible_text || (fName + ': ' + fExpr + (fUnits ? ' (SI Unit: ' + fUnits + ')' : '')));

            var card = document.createElement('div');
            card.className = 'cnm-formula-entry-card';
            card.id = 'formula-card-' + fId;
            card.setAttribute('data-formula-id', fId);
            card.setAttribute('data-formula-name', fName);
            card.setAttribute('data-formula-expr', fExpr);
            card.style.cssText = 'background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 14px 16px; min-width: 0; scroll-margin-top: 90px;';

            var hdr = document.createElement('div');
            hdr.style.cssText = 'display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 8px;';
            var nameStrong = document.createElement('strong');
            nameStrong.className = 'cnm-formula-entry-name';
            nameStrong.textContent = fName;
            hdr.appendChild(nameStrong);

            var rightCtrl = document.createElement('div');
            rightCtrl.style.cssText = 'display: flex; align-items: center; gap: 6px; flex-wrap: wrap;';
            if (fUnits) {
                var unitTag = document.createElement('span');
                unitTag.className = 'tag gold';
                unitTag.textContent = 'SI Unit: ' + fUnits;
                rightCtrl.appendChild(unitTag);
            }
            var isParentRo = playerWrapper ? (playerWrapper.getAttribute('data-parent-readonly') === '1') : false;
            if (!isParentRo) {
                var queueRecallFBtn = document.createElement('button');
                queueRecallFBtn.type = 'button';
                queueRecallFBtn.className = 'btn cnm-btn-queue-formula-recall';
                queueRecallFBtn.setAttribute('data-formula-id', fId);
                queueRecallFBtn.setAttribute('data-formula-name', fName);
                queueRecallFBtn.setAttribute('data-formula-expr', fExpr);
                queueRecallFBtn.setAttribute('data-formula-units', fUnits);
                queueRecallFBtn.setAttribute('data-formula-cond', fCond);
                queueRecallFBtn.textContent = '🧠 Queue Recall';
                rightCtrl.appendChild(queueRecallFBtn);
            }
            var saveFBtn = document.createElement('button');
            saveFBtn.type = 'button';
            saveFBtn.className = 'btn cnm-btn-save-formula';
            saveFBtn.setAttribute('data-formula-id', fId);
            saveFBtn.setAttribute('data-formula-name', fName);
            saveFBtn.setAttribute('data-formula-expr', fExpr);
            saveFBtn.textContent = 'Save formula';

            var askFBtn = document.createElement('button');
            askFBtn.type = 'button';
            askFBtn.className = 'btn cnm-btn-ask-formula';
            askFBtn.setAttribute('data-formula-id', fId);
            askFBtn.setAttribute('data-formula-name', fName);
            askFBtn.setAttribute('data-formula-expr', fExpr);
            askFBtn.textContent = 'Ask about this formula';

            rightCtrl.appendChild(saveFBtn);
            rightCtrl.appendChild(askFBtn);
            hdr.appendChild(rightCtrl);
            card.appendChild(hdr);

            var exprBox = document.createElement('div');
            exprBox.className = 'cnm-formula-expression-box';
            exprBox.setAttribute('role', 'math');
            exprBox.setAttribute('aria-label', fAccessible);
            exprBox.textContent = fExpr;
            card.appendChild(exprBox);

            if (fCond) {
                var condP = document.createElement('p');
                condP.className = 'mini';
                condP.style.cssText = 'margin: 0 0 10px 0; color: #BBC7D8;';
                var condStrong = document.createElement('strong');
                condStrong.textContent = 'Validity / Axis Condition: ';
                condP.appendChild(condStrong);
                condP.appendChild(document.createTextNode(fCond));
                card.appendChild(condP);
            }

            if (Array.isArray(fEntry.symbols) && fEntry.symbols.length > 0) {
                var tblWrap = document.createElement('div');
                tblWrap.className = 'cnm-formula-symbols-wrap';
                tblWrap.style.cssText = 'overflow-x: auto; max-width: 100%;';
                var tbl = document.createElement('table');
                tbl.className = 'cnm-formula-symbols-table';
                var thead = document.createElement('thead');
                var trHead = document.createElement('tr');
                ['Symbol', 'Physical Meaning', 'Unit'].forEach(function(colText) {
                    var th = document.createElement('th');
                    th.textContent = colText;
                    trHead.appendChild(th);
                });
                thead.appendChild(trHead);
                tbl.appendChild(thead);

                var tbody = document.createElement('tbody');
                fEntry.symbols.forEach(function(sym) {
                    var tr = document.createElement('tr');
                    var tdSym = document.createElement('td');
                    tdSym.className = 'cnm-formula-sym-cell';
                    tdSym.textContent = String(sym.symbol || '');
                    var tdMean = document.createElement('td');
                    tdMean.className = 'cnm-formula-meaning-cell';
                    tdMean.textContent = String(sym.meaning || '');
                    var tdUnit = document.createElement('td');
                    tdUnit.className = 'cnm-formula-unit-cell';
                    tdUnit.textContent = String(sym.unit || '');
                    tr.appendChild(tdSym);
                    tr.appendChild(tdMean);
                    tr.appendChild(tdUnit);
                    tbody.appendChild(tr);
                });
                tbl.appendChild(tbody);
                tblWrap.appendChild(tbl);
                card.appendChild(tblWrap);
            }

            listEl.appendChild(card);
        });

        if (typeof window.cnmRenderMath === 'function') {
            window.cnmRenderMath(listEl);
        }

        var tabFc = document.getElementById('tab-formula-chart');
        if (tabFc) tabFc.setAttribute('data-expect-published', '1');
        return true;
    }

    function bindHandbookSectionCardActions(scopeEl) {
        if (!scopeEl) return;
        scopeEl.querySelectorAll('.cnm-btn-save-hb-section').forEach(function(sBtn) {
            if (sBtn.getAttribute('data-bound') === '1') return;
            sBtn.setAttribute('data-bound', '1');
            sBtn.addEventListener('click', function() {
                var secId = sBtn.getAttribute('data-section-id') || 'sec_1';
                var secTitle = sBtn.getAttribute('data-section-title') || 'Handbook Section';
                var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
                if (typeof window.__cnmSaveReferenceToDrawer === 'function') {
                    window.__cnmSaveReferenceToDrawer({
                        reference_type: 'handbook_section',
                        source_id: secId,
                        source_title: secTitle,
                        source_context: 'Handbook Section: ' + secTitle,
                        title: 'Handbook: ' + secTitle,
                        timestamp_seconds: ts
                    }, sBtn, '✓ Section saved', 'Save section');
                }
            });
        });
        scopeEl.querySelectorAll('.cnm-btn-ask-hb-section').forEach(function(aBtn) {
            if (aBtn.getAttribute('data-bound') === '1') return;
            aBtn.setAttribute('data-bound', '1');
            aBtn.addEventListener('click', function() {
                var secId = aBtn.getAttribute('data-section-id') || 'sec_1';
                var secTitle = aBtn.getAttribute('data-section-title') || 'Handbook Section';
                var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
                if (typeof window.__cnmOpenDrawerDoubtComposer === 'function') {
                    window.__cnmOpenDrawerDoubtComposer({
                        reference_type: 'handbook_section',
                        source_id: secId,
                        source_title: 'Handbook: ' + secTitle,
                        source_context: 'Handbook Section: ' + secTitle,
                        timestamp_seconds: ts,
                        triggerEl: aBtn
                    });
                }
            });
        });
    }

    function rebuildHandbookViewerFromPayload(handbook) {
        if (!handbook || typeof handbook !== 'object') return false;
        var sections = Array.isArray(handbook.sections) ? handbook.sections : [];
        var hasPdf = Boolean(handbook.has_pdf && (handbook.pdf_download_url || handbook.pdf_url));
        if (!sections.length && !hasPdf) {
            return false;
        }

        // Snapshot previous active section ID and title BEFORE rebuilding DOM
        var prevSnapshot = null;
        if (currentHbSectionId) {
            var oldCard = document.getElementById('hb-section-' + currentHbSectionId);
            prevSnapshot = {
                id: currentHbSectionId,
                title: oldCard ? (oldCard.getAttribute('data-section-title') || '') : ''
            };
        } else {
            try {
                var rawMem = sessionStorage.getItem(HB_SECTION_MEM_KEY);
                if (rawMem) prevSnapshot = JSON.parse(rawMem);
            } catch (e) {}
        }

        var hbTitleEl = document.getElementById('cnm-handbook-reader-title');
        if (hbTitleEl && handbook.title) {
            hbTitleEl.textContent = String(handbook.title);
        }
        var hbSumEl = document.getElementById('cnm-handbook-reader-summary');
        if (hbSumEl) {
            var sumText = String(handbook.summary || handbook.subtitle || '').trim();
            hbSumEl.textContent = sumText;
            hbSumEl.style.display = sumText ? 'block' : 'none';
        }

        var pdfLinkEl = document.getElementById('cnm-handbook-pdf-link');
        if (pdfLinkEl) {
            var dlUrl = String(handbook.pdf_download_url || handbook.pdf_url || '');
            if (hasPdf && dlUrl) {
                pdfLinkEl.href = dlUrl;
                pdfLinkEl.style.display = 'inline-flex';
            } else {
                pdfLinkEl.style.display = 'none';
            }
        }
        var pdfUnavailEl = document.getElementById('cnm-handbook-pdf-unavailable-notice');
        if (pdfUnavailEl) {
            var isPdfUnavail = (handbook.pdf_status === 'unavailable');
            pdfUnavailEl.setAttribute('data-resource-state', isPdfUnavail ? 'unavailable' : 'ready');
            pdfUnavailEl.style.display = isPdfUnavail ? 'block' : 'none';
        }

        var sectionsWrap = document.getElementById('cnm-handbook-sections-wrap');
        var tocCountEl = document.getElementById('cnm-handbook-toc-count');
        var tocNavEl = document.getElementById('cnm-handbook-toc-nav');
        var articleBodyEl = document.getElementById('cnm-handbook-article-body');

        if (!sections.length) {
            if (sectionsWrap) sectionsWrap.style.display = 'none';
            var tabHbOnlyPdf = document.getElementById('tab-handbook');
            if (tabHbOnlyPdf) tabHbOnlyPdf.setAttribute('data-expect-published', '1');
            return true;
        }

        if (sectionsWrap) sectionsWrap.style.display = 'block';
        if (tocCountEl) tocCountEl.textContent = String(sections.length);
        if (tocNavEl) tocNavEl.innerHTML = '';
        if (articleBodyEl) articleBodyEl.innerHTML = '';

        sections.forEach(function(hbSec, sIdx) {
            var secId = String(hbSec.id || ('sec_' + (sIdx + 1)));
            var secTitle = String(hbSec.title || hbSec.heading || ('Section ' + (sIdx + 1)));
            var cleanSecTitle = secTitle.replace(/^\d+\.\s*/, '');
            var rawSecContent = String(hbSec.content || hbSec.body || '');
            var renderedSecHtml = String(hbSec.rendered_html || '');
            var formulaNote = String(hbSec.formula_note || '');
            var keyTakeaway = String(hbSec.key_takeaway || '');

            if (tocNavEl) {
                var tocLink = document.createElement('a');
                tocLink.href = '#hb-section-' + secId;
                tocLink.className = 'btn cnm-hb-toc-link';
                tocLink.setAttribute('data-sec-idx', String(sIdx));
                tocLink.setAttribute('data-section-id', secId);
                tocLink.setAttribute('data-section-title', secTitle);
                tocLink.textContent = (sIdx + 1) + '. ' + cleanSecTitle;
                tocLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    showHandbookSectionNotice('');
                    if (hbSearchInput && hbSearchInput.value) {
                        hbSearchInput.value = '';
                        filterHandbookSections();
                    }
                    setActiveHandbookSection(secId, true, true);
                });
                tocNavEl.appendChild(tocLink);
            }

            if (articleBodyEl) {
                var art = document.createElement('article');
                art.id = 'hb-section-' + secId;
                art.className = 'cnm-handbook-section-card';
                art.setAttribute('data-sec-idx', String(sIdx));
                art.setAttribute('data-section-id', secId);
                art.setAttribute('data-section-title', secTitle);
                art.style.cssText = 'background: #070E1B; border: 1px solid #2B3B52; border-radius: 10px; padding: 18px; scroll-margin-top: 90px;';

                var topRow = document.createElement('div');
                topRow.style.cssText = 'display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap; margin-bottom: 10px;';

                var h4 = document.createElement('h4');
                h4.className = 'cnm-handbook-section-heading';
                var titleSpan = document.createElement('span');
                titleSpan.textContent = (sIdx + 1) + '. ' + cleanSecTitle;
                h4.appendChild(titleSpan);

                var anchorLink = document.createElement('a');
                anchorLink.href = '#hb-section-' + secId;
                anchorLink.className = 'cnm-hb-section-anchor-link mini';
                anchorLink.setAttribute('data-section-id', secId);
                anchorLink.setAttribute('data-section-title', secTitle);
                anchorLink.setAttribute('aria-label', 'Direct link to section ' + secTitle);
                anchorLink.style.cssText = 'color: #F2B84B; text-decoration: none; font-weight: 600;';
                anchorLink.textContent = '#';
                h4.appendChild(anchorLink);
                topRow.appendChild(h4);

                var btnCol = document.createElement('div');
                btnCol.style.cssText = 'display: flex; gap: 6px; flex-wrap: wrap;';
                var saveBtn = document.createElement('button');
                saveBtn.type = 'button';
                saveBtn.className = 'btn cnm-btn-save-hb-section';
                saveBtn.setAttribute('data-section-id', secId);
                saveBtn.setAttribute('data-section-title', secTitle);
                saveBtn.textContent = 'Save section';
                var askBtn = document.createElement('button');
                askBtn.type = 'button';
                askBtn.className = 'btn cnm-btn-ask-hb-section';
                askBtn.setAttribute('data-section-id', secId);
                askBtn.setAttribute('data-section-title', secTitle);
                askBtn.textContent = 'Ask doubt';
                btnCol.appendChild(saveBtn);
                btnCol.appendChild(askBtn);
                topRow.appendChild(btnCol);
                art.appendChild(topRow);

                var contentDiv = document.createElement('div');
                contentDiv.className = 'cnm-hb-section-content';
                contentDiv.style.cssText = 'color: #BBC7D8; margin-bottom: 10px; overflow-x: auto;';
                if (renderedSecHtml) {
                    contentDiv.innerHTML = renderedSecHtml;
                } else {
                    contentDiv.textContent = rawSecContent;
                }
                art.appendChild(contentDiv);

                var plainBody = (contentDiv.textContent || rawSecContent || '').toLowerCase();
                art.setAttribute('data-search-text', (secTitle + ' ' + plainBody + ' ' + formulaNote + ' ' + keyTakeaway).toLowerCase());

                if (formulaNote) {
                    var fnDiv = document.createElement('div');
                    fnDiv.className = 'cnm-hb-formula-note';
                    fnDiv.textContent = formulaNote;
                    art.appendChild(fnDiv);
                }
                if (keyTakeaway) {
                    var ktDiv = document.createElement('div');
                    ktDiv.className = 'cnm-hb-key-takeaway';
                    var ktStrong = document.createElement('strong');
                    ktStrong.textContent = 'Key Takeaway: ';
                    ktDiv.appendChild(ktStrong);
                    ktDiv.appendChild(document.createTextNode(keyTakeaway));
                    art.appendChild(ktDiv);
                }

                bindHandbookSectionCardActions(art);
                articleBodyEl.appendChild(art);
            }
        });

        if (articleBodyEl && typeof window.cnmRenderMath === 'function') {
            window.cnmRenderMath(articleBodyEl);
        }

        var tabHb = document.getElementById('tab-handbook');
        if (tabHb) tabHb.setAttribute('data-expect-published', '1');

        restoreHandbookSectionContext(sections, prevSnapshot);
        if (hbSearchInput && hbSearchInput.value) {
            filterHandbookSections();
        }
        return true;
    }

    function refreshLessonSupplements(resourceType, isManualRefresh) {
        var reqSeq = (supplementRequestSeq[resourceType] || 0) + 1;
        supplementRequestSeq[resourceType] = reqSeq;

        var tabEl = document.getElementById('tab-' + resourceType);
        var expectPub = tabEl ? (tabEl.getAttribute('data-expect-published') || '0') : '0';
        var contentWrap = getResourceContentWrap(resourceType);
        if (isManualRefresh || !contentWrap) {
            renderResourceLiveBanner(
                resourceType,
                'loading',
                'Loading resource...',
                'Checking latest availability and access for this lesson resource.',
                false
            );
        }
        var suppUrl = '/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/supplements?resource=' + encodeURIComponent(resourceType) + '&expect_published=' + encodeURIComponent(expectPub) + (isPreviewMode ? '&preview=1' : '') + '&_t=' + Date.now();
        return fetch(suppUrl, {
            method: 'GET',
            headers: { 'X-WP-Nonce': restNonce }
        })
        .then(function(res) {
            return res.json().catch(function() { return {}; }).then(function(d) {
                return { status: res.status, ok: res.ok, data: d };
            });
        })
        .then(function(r) {
            if (supplementRequestSeq[resourceType] !== reqSeq) {
                return; // Out-of-order stale response ignored
            }
            if (r.status === 401) {
                renderResourceLiveBanner(
                    resourceType,
                    'session_expired',
                    'Session expired.',
                    'Your login session has expired. Please sign in again to view this lesson resource.',
                    true
                );
                return;
            }
            if (r.status === 403) {
                if (r.data && r.data.error === 'unpublished') {
                    renderResourceLiveBanner(
                        resourceType,
                        'unpublished',
                        'This resource was unpublished after the page was opened.',
                        'This lesson or resource is no longer published. Return to the chapter map or continue with other available resources.',
                        false
                    );
                } else {
                    renderResourceLiveBanner(
                        resourceType,
                        'access_removed',
                        'Access removed.',
                        'Your entitlement for this course or resource is no longer active.',
                        true
                    );
                }
                return;
            }
            if (r.status === 404) {
                renderResourceLiveBanner(
                    resourceType,
                    'unpublished',
                    'This resource was unpublished after the page was opened.',
                    'This lesson or resource is no longer published.',
                    false
                );
                return;
            }
            if (!r.ok || r.status >= 500 || !r.data || !r.data.success) {
                renderResourceLiveBanner(
                    resourceType,
                    'network_error',
                    'Network or server failure.',
                    'Could not verify or load this lesson resource due to a temporary server or connection error.',
                    true
                );
                return;
            }

            var statusKey = resourceType === 'visuals'
                ? 'visuals_status'
                : (resourceType === 'formula-chart' ? 'formula_chart_status' : 'handbook_status');
            var resStatus = r.data[statusKey] || 'none';
            var resState = r.data.resource_state || resStatus;

            if (resState === 'unpublished' || (resStatus === 'none' && expectPub === '1')) {
                renderResourceLiveBanner(
                    resourceType,
                    'unpublished',
                    'This resource was unpublished after the page was opened.',
                    'This resource has been unpublished since you opened the lesson.',
                    false
                );
                return;
            }
            if (resStatus === 'unavailable' || resState === 'unavailable') {
                renderResourceLiveBanner(
                    resourceType,
                    'unavailable',
                    'Resource unavailable.',
                    'This resource is published for this lesson, but its file or content is currently unavailable.',
                    true
                );
                return;
            }
            if (resStatus === 'none') {
                renderResourceLiveBanner(
                    resourceType,
                    'no_resource_published',
                    'No resource published.',
                    'No ' + resourceType.replace('-', ' ') + ' resource has been published for this lesson yet.',
                    false
                );
                return;
            }

            // Rebuild DOM from fresh authoritative payload before reporting ready
            var renderedOk = false;
            if (resourceType === 'visuals') {
                renderedOk = rebuildVisualsViewerFromPayload(r.data.visuals || [], r.data.unavailable_visuals || []);
            } else if (resourceType === 'formula-chart') {
                renderedOk = rebuildFormulaViewerFromPayload(r.data.formula_chart || null);
            } else if (resourceType === 'handbook') {
                renderedOk = rebuildHandbookViewerFromPayload(r.data.handbook || null);
            }

            if (!renderedOk) {
                renderResourceLiveBanner(
                    resourceType,
                    'unavailable',
                    'Resource unavailable.',
                    'This resource is published for this lesson, but no valid content could be rendered.',
                    true
                );
                return;
            }

            renderResourceLiveBanner(resourceType, 'ready', '', '', false);
        })
        .catch(function() {
            if (supplementRequestSeq[resourceType] !== reqSeq) {
                return;
            }
            renderResourceLiveBanner(
                resourceType,
                'network_error',
                'Network or server failure.',
                'Could not reach the server to load this lesson resource. Check your connection and retry.',
                true
            );
        });
    }
    window.cnmRefreshLessonSupplements = refreshLessonSupplements;
    document.querySelectorAll('.cnm-btn-refresh-supplement').forEach(function(rBtn) {
        rBtn.addEventListener('click', function() {
            var resType = rBtn.getAttribute('data-resource') || 'handbook';
            refreshLessonSupplements(resType, true);
        });
    });

    // Lesson Outline Timestamp Seek Buttons
    document.querySelectorAll('.cnm-outline-seek-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var ts = parseInt(btn.getAttribute('data-timestamp') || '0', 10);
            if (!isNaN(ts) && video) {
                seekVideoClamped(ts, false);
            }
        });
    });

    // "Ask about this moment" direct action button
    function openContextualDoubtAtCurrentMoment(prefillPrefix) {
        var hasPending = restoreDoubtState();
        if (!hasPending && !pendingDoubt) {
            capturedDoubtTimestamp = video ? Math.floor(video.currentTime || 0) : 0;
            if (lockedTimeSpan) lockedTimeSpan.textContent = formatTime(capturedDoubtTimestamp);
            if (prefillPrefix && titleInput && !titleInput.value) {
                titleInput.value = prefillPrefix;
            }
        }
        if (doubtFormBox) {
            doubtFormBox.style.display = 'block';
        }
        var previewTimeEl = document.getElementById('cnm-doubt-preview-time');
        if (previewTimeEl) previewTimeEl.textContent = formatTime(capturedDoubtTimestamp);
        saveDoubtDraft();
        var doubtCard = document.getElementById('cnm-doubt-card');
        if (doubtCard) doubtCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (titleInput && !titleInput.readOnly) titleInput.focus();
    }

    var btnAskMoment = document.getElementById('cnm-btn-ask-moment');
    if (btnAskMoment) {
        btnAskMoment.addEventListener('click', function() {
            openContextualDoubtAtCurrentMoment('');
            var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
            if (typeof window.__cnmOpenDrawerDoubtComposer === 'function') {
                window.__cnmOpenDrawerDoubtComposer({
                    reference_type: 'video_moment',
                    source_id: 't_' + ts,
                    source_title: <?php echo json_encode($lesson['title'] ?? 'Lesson'); ?> + ' @ ' + formatTime(ts),
                    source_context: 'Video moment at ' + formatTime(ts),
                    timestamp_seconds: ts,
                    triggerEl: btnAskMoment
                });
            }
        });
    }

    // Explicit Share Preview Button before Faculty Submission
    var btnPreviewDoubt = document.getElementById('cnm-btn-preview-doubt');
    var sharePreviewBox = document.getElementById('cnm-doubt-share-preview-box');
    if (btnPreviewDoubt && sharePreviewBox) {
        btnPreviewDoubt.addEventListener('click', function() {
            var isShown = sharePreviewBox.style.display === 'block';
            if (isShown) {
                sharePreviewBox.style.display = 'none';
                btnPreviewDoubt.textContent = 'Preview Share';
            } else {
                var pTime = document.getElementById('cnm-doubt-preview-time');
                var pTitle = document.getElementById('cnm-doubt-preview-title');
                var pBody = document.getElementById('cnm-doubt-preview-body');
                if (pTime) pTime.textContent = formatTime(capturedDoubtTimestamp);
                if (pTitle) pTitle.textContent = (titleInput && titleInput.value.trim()) ? titleInput.value.trim() : '(Untitled question)';
                if (pBody) pBody.textContent = (contentInput && contentInput.value.trim()) ? contentInput.value.trim() : '(No question details entered yet)';
                sharePreviewBox.style.display = 'block';
                btnPreviewDoubt.textContent = 'Hide Preview';
            }
        });
    }

    // Concept Visual / Diagram Viewer (Zoom, Pan, Pointer Drag, Reset, Switcher, Error State, Memory)
    var visualStage = document.getElementById('cnm-visual-stage');
    var visualImg = document.getElementById('cnm-visual-stage-img');
    var visualErrorState = document.getElementById('cnm-visual-error-state');
    var btnRetryVisualImg = document.getElementById('cnm-btn-retry-visual-img');
    var visualZoomReadout = document.getElementById('cnm-visual-zoom-readout');
    var btnZoomIn = document.getElementById('cnm-visual-zoom-in');
    var btnZoomOut = document.getElementById('cnm-visual-zoom-out');
    var btnZoomReset = document.getElementById('cnm-visual-zoom-reset');
    var btnPanLeft = document.getElementById('cnm-visual-pan-left');
    var btnPanUp = document.getElementById('cnm-visual-pan-up');
    var btnPanDown = document.getElementById('cnm-visual-pan-down');
    var btnPanRight = document.getElementById('cnm-visual-pan-right');
    var visualZoom = 1;
    var visualPanX = 0;
    var visualPanY = 0;
    var VISUAL_MEM_KEY = 'cnm-active-visual:' + studentId + ':' + lessonId;

    function applyVisualTransform() {
        if (!visualImg) return;
        visualImg.style.transform = 'translate(' + visualPanX + 'px, ' + visualPanY + 'px) scale(' + visualZoom + ')';
        if (visualZoomReadout) visualZoomReadout.textContent = Math.round(visualZoom * 100) + '%';
    }
    if (visualImg) {
        visualImg.addEventListener('error', function() {
            visualImg.style.display = 'none';
            if (visualErrorState) {
                visualErrorState.style.display = 'block';
                visualErrorState.setAttribute('data-resource-state', 'unavailable');
            }
        });
        visualImg.addEventListener('load', function() {
            visualImg.style.display = 'block';
            if (visualErrorState) {
                visualErrorState.style.display = 'none';
            }
        });
    }
    if (btnRetryVisualImg && visualImg) {
        btnRetryVisualImg.addEventListener('click', function() {
            var currentSrc = visualImg.getAttribute('src') || '';
            if (!currentSrc) return;
            var sep = currentSrc.indexOf('?') === -1 ? '?' : '&';
            var baseSrc = currentSrc.replace(/([?&])_retry=\d+/, '');
            visualImg.src = baseSrc + sep + '_retry=' + Date.now();
        });
    }
    if (btnZoomIn) {
        btnZoomIn.addEventListener('click', function() {
            visualZoom = Math.min(3, Math.round((visualZoom + 0.25) * 100) / 100);
            applyVisualTransform();
        });
    }
    if (btnZoomOut) {
        btnZoomOut.addEventListener('click', function() {
            visualZoom = Math.max(0.5, Math.round((visualZoom - 0.25) * 100) / 100);
            applyVisualTransform();
        });
    }
    if (btnZoomReset) {
        btnZoomReset.addEventListener('click', function() {
            visualZoom = 1;
            visualPanX = 0;
            visualPanY = 0;
            applyVisualTransform();
        });
    }
    if (btnPanLeft) {
        btnPanLeft.addEventListener('click', function() {
            visualPanX += 32;
            applyVisualTransform();
        });
    }
    if (btnPanRight) {
        btnPanRight.addEventListener('click', function() {
            visualPanX -= 32;
            applyVisualTransform();
        });
    }
    if (btnPanUp) {
        btnPanUp.addEventListener('click', function() {
            visualPanY += 32;
            applyVisualTransform();
        });
    }
    if (btnPanDown) {
        btnPanDown.addEventListener('click', function() {
            visualPanY -= 32;
            applyVisualTransform();
        });
    }
    if (visualStage) {
        var isDraggingVisual = false;
        var dragStartX = 0;
        var dragStartY = 0;
        var dragOriginPanX = 0;
        var dragOriginPanY = 0;

        visualStage.addEventListener('pointerdown', function(e) {
            if (e.target && e.target.closest('button')) return;
            isDraggingVisual = true;
            dragStartX = e.clientX;
            dragStartY = e.clientY;
            dragOriginPanX = visualPanX;
            dragOriginPanY = visualPanY;
            visualStage.style.cursor = 'grabbing';
            if (visualStage.setPointerCapture && e.pointerId !== undefined) {
                try { visualStage.setPointerCapture(e.pointerId); } catch (err) {}
            }
        });
        visualStage.addEventListener('pointermove', function(e) {
            if (!isDraggingVisual) return;
            visualPanX = Math.round(dragOriginPanX + (e.clientX - dragStartX));
            visualPanY = Math.round(dragOriginPanY + (e.clientY - dragStartY));
            applyVisualTransform();
        });
        var stopVisualDrag = function(e) {
            if (!isDraggingVisual) return;
            isDraggingVisual = false;
            visualStage.style.cursor = 'grab';
            if (visualStage.releasePointerCapture && e && e.pointerId !== undefined) {
                try { visualStage.releasePointerCapture(e.pointerId); } catch (err) {}
            }
        };
        visualStage.addEventListener('pointerup', stopVisualDrag);
        visualStage.addEventListener('pointercancel', stopVisualDrag);

        visualStage.addEventListener('keydown', function(e) {
            var handled = true;
            if (e.key === '+' || e.key === '=') {
                visualZoom = Math.min(3, Math.round((visualZoom + 0.25) * 100) / 100);
            } else if (e.key === '-' || e.key === '_') {
                visualZoom = Math.max(0.5, Math.round((visualZoom - 0.25) * 100) / 100);
            } else if (e.key === '0') {
                visualZoom = 1; visualPanX = 0; visualPanY = 0;
            } else if (e.key === 'ArrowLeft') {
                visualPanX += 24;
            } else if (e.key === 'ArrowRight') {
                visualPanX -= 24;
            } else if (e.key === 'ArrowUp') {
                visualPanY += 24;
            } else if (e.key === 'ArrowDown') {
                visualPanY -= 24;
            } else {
                handled = false;
            }
            if (handled) {
                e.preventDefault();
                e.stopPropagation();
                applyVisualTransform();
            }
        });
    }
    function selectConceptVisualButton(vBtn, persistChoice) {
        if (!vBtn) return;
        document.querySelectorAll('.cnm-visual-select-btn').forEach(function(b) {
            b.classList.remove('primary');
            b.setAttribute('aria-pressed', 'false');
        });
        vBtn.classList.add('primary');
        vBtn.setAttribute('aria-pressed', 'true');
        if (visualErrorState) visualErrorState.style.display = 'none';
        if (visualImg) {
            visualImg.style.display = 'block';
            visualImg.src = vBtn.getAttribute('data-url') || '';
            visualImg.alt = vBtn.getAttribute('data-alt') || 'Concept diagram';
        }
        var badge = document.getElementById('cnm-visual-viewer-badge');
        var title = document.getElementById('cnm-visual-viewer-title');
        var cap = document.getElementById('cnm-visual-viewer-caption');
        var altDesc = document.getElementById('cnm-visual-viewer-alt-desc');
        var altSpan = document.getElementById('cnm-visual-viewer-alt-text');
        var newAlt = vBtn.getAttribute('data-alt') || '';
        var newCap = vBtn.getAttribute('data-caption') || '';
        if (badge) badge.textContent = vBtn.getAttribute('data-label') || 'Concept Diagram';
        if (title) title.textContent = vBtn.getAttribute('data-title') || '';
        if (cap) cap.textContent = newCap || ('Diagram description: ' + newAlt);
        if (altSpan) altSpan.textContent = newAlt || vBtn.getAttribute('data-title') || 'Concept diagram';
        if (altDesc) {
            if (newAlt && newCap && newAlt !== newCap) {
                altDesc.textContent = 'Accessible description: ' + newAlt;
                altDesc.style.display = 'block';
            } else {
                altDesc.style.display = 'none';
            }
        }
        visualZoom = 1; visualPanX = 0; visualPanY = 0;
        applyVisualTransform();
        if (persistChoice !== false) {
            try {
                sessionStorage.setItem(VISUAL_MEM_KEY, vBtn.getAttribute('data-visual-id') || '');
            } catch (e) {}
        }
    }
    document.querySelectorAll('.cnm-visual-select-btn').forEach(function(vBtn) {
        vBtn.addEventListener('click', function() {
            selectConceptVisualButton(vBtn, true);
        });
    });
    try {
        var initUrlVisualId = '';
        try {
            var initVParams = new URLSearchParams(window.location.search);
            initUrlVisualId = initVParams.get('visual_id') || initVParams.get('visual') || '';
        } catch (e) {}
        var rememberedVisualId = initUrlVisualId || sessionStorage.getItem(VISUAL_MEM_KEY);
        if (rememberedVisualId) {
            var remVisualBtn = document.querySelector('.cnm-visual-select-btn[data-visual-id="' + rememberedVisualId.replace(/"/g, '\\"') + '"]');
            if (remVisualBtn) {
                selectConceptVisualButton(remVisualBtn, Boolean(initUrlVisualId));
            }
        }
    } catch (e) {}

    // Handbook View: Text Size, Search, TOC/Section Memory, Prev/Next Section, Save Section, Contextual Doubt, & Return
    var hbArticleBody = document.getElementById('cnm-handbook-article-body');
    var HB_FONTSIZE_KEY = 'cnm-hb-fontsize:' + studentId;
    var HB_SECTION_MEM_KEY = 'cnm-hb-active-section:' + studentId + ':' + lessonId;

    function applyHandbookFontSize(sizeVal, persist) {
        var cleanSize = (sizeVal === '15px' || sizeVal === '16px' || sizeVal === '18px' || sizeVal === '13px' || sizeVal === '17px') ? sizeVal : '16px';
        if (cleanSize === '13px') cleanSize = '15px';
        if (cleanSize === '17px') cleanSize = '18px';
        document.querySelectorAll('.cnm-hb-fontsize-btn').forEach(function(b) {
            var isMatch = (b.getAttribute('data-size') === cleanSize);
            b.classList.toggle('primary', isMatch);
            b.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
        });
        if (hbArticleBody) {
            hbArticleBody.style.fontSize = cleanSize;
        }
        if (persist !== false) {
            try { localStorage.setItem(HB_FONTSIZE_KEY, cleanSize); } catch (e) {}
        }
    }
    document.querySelectorAll('.cnm-hb-fontsize-btn').forEach(function(fBtn) {
        fBtn.addEventListener('click', function() {
            applyHandbookFontSize(fBtn.getAttribute('data-size') || '16px', true);
        });
    });
    try {
        var savedHbSize = localStorage.getItem(HB_FONTSIZE_KEY);
        if (savedHbSize) applyHandbookFontSize(savedHbSize, false);
    } catch (e) {}

    var hbSearchInput = document.getElementById('cnm-handbook-search-input');
    var hbSearchCount = document.getElementById('cnm-handbook-search-count');
    var hbNoMatches = document.getElementById('cnm-handbook-no-matches');
    var hbClearBtn = document.getElementById('cnm-btn-clear-handbook-search');
    var hbEditBtn = document.getElementById('cnm-btn-edit-handbook-search');
    function filterHandbookSections() {
        if (!hbSearchInput) return;
        var q = hbSearchInput.value.trim().toLowerCase();
        var cards = document.querySelectorAll('.cnm-handbook-section-card');
        var matchCount = 0;
        cards.forEach(function(card) {
            var hay = (card.getAttribute('data-search-text') || '').toLowerCase();
            var match = !q || hay.indexOf(q) !== -1;
            card.style.display = match ? 'block' : 'none';
            if (match) matchCount++;
        });
        if (hbSearchCount) {
            hbSearchCount.textContent = q ? (matchCount + ' of ' + cards.length + ' sections match') : '';
        }
        if (hbNoMatches) {
            hbNoMatches.style.display = (q && matchCount === 0) ? 'block' : 'none';
        }
    }
    if (hbSearchInput) hbSearchInput.addEventListener('input', filterHandbookSections);
    if (hbClearBtn && hbSearchInput) {
        hbClearBtn.addEventListener('click', function() {
            hbSearchInput.value = '';
            filterHandbookSections();
            hbSearchInput.focus();
        });
    }
    if (hbEditBtn && hbSearchInput) {
        hbEditBtn.addEventListener('click', function() {
            hbSearchInput.focus();
            if (hbSearchInput.select) hbSearchInput.select();
        });
    }

    var hbSectionNotice = document.getElementById('cnm-handbook-section-notice');
    var hbPrevBtn = document.getElementById('cnm-hb-prev-section');
    var hbNextBtn = document.getElementById('cnm-hb-next-section');
    var hbActiveIndicator = document.getElementById('cnm-hb-active-section-indicator');
    var currentHbSectionId = '';

    function showHandbookSectionNotice(msg) {
        if (!hbSectionNotice) return;
        if (!msg) {
            hbSectionNotice.style.display = 'none';
            hbSectionNotice.textContent = '';
            return;
        }
        hbSectionNotice.textContent = msg;
        hbSectionNotice.style.display = 'block';
    }

    function getHandbookSectionCards() {
        return Array.prototype.slice.call(document.querySelectorAll('.cnm-handbook-section-card'));
    }

    function setActiveHandbookSection(sectionId, scrollIntoView, persistMemory) {
        var cards = getHandbookSectionCards();
        if (!cards.length) return false;
        var targetIndex = -1;
        for (var i = 0; i < cards.length; i++) {
            if (cards[i].getAttribute('data-section-id') === sectionId) {
                targetIndex = i;
                break;
            }
        }
        if (targetIndex === -1) return false;

        var targetCard = cards[targetIndex];
        var secTitle = targetCard.getAttribute('data-section-title') || ('Section ' + (targetIndex + 1));
        currentHbSectionId = sectionId;

        cards.forEach(function(c, idx) {
            c.style.borderColor = (idx === targetIndex) ? 'rgba(242,184,75,0.65)' : '#2B3B52';
            c.setAttribute('data-active-section', (idx === targetIndex) ? '1' : '0');
        });
        document.querySelectorAll('.cnm-hb-toc-link').forEach(function(link) {
            var isAct = link.getAttribute('data-section-id') === sectionId;
            link.classList.remove('primary');
            link.style.borderColor = isAct ? '#F2B84B' : '#2B3B52';
            link.style.background = isAct ? 'rgba(242,184,75,0.14)' : 'rgba(22,34,56,0.7)';
            link.style.color = isAct ? '#F2B84B' : '#F4F7FC';
            link.setAttribute('aria-current', isAct ? 'location' : 'false');
        });
        if (hbActiveIndicator) {
            var cleanIndTitle = secTitle.replace(/^\d+\.\s*/, '');
            hbActiveIndicator.textContent = 'Section ' + (targetIndex + 1) + ' of ' + cards.length + ' · ' + cleanIndTitle;
        }
        if (hbPrevBtn) {
            hbPrevBtn.disabled = (targetIndex <= 0);
        }
        if (hbNextBtn) {
            hbNextBtn.disabled = (targetIndex >= cards.length - 1);
        }
        if (persistMemory !== false) {
            try {
                sessionStorage.setItem(HB_SECTION_MEM_KEY, JSON.stringify({
                    id: sectionId,
                    title: secTitle
                }));
            } catch (e) {}
            if (window.history && window.history.replaceState) {
                var activePane = document.getElementById('pane-handbook');
                if (activePane && activePane.style.display !== 'none') {
                    window.history.replaceState(null, '', '#hb-section-' + sectionId);
                }
            }
        }
        if (scrollIntoView && targetCard.scrollIntoView) {
            targetCard.scrollIntoView({ behavior: 'auto', block: 'nearest' });
        }
        return true;
    }

    document.querySelectorAll('.cnm-hb-toc-link').forEach(function(link) {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            var secId = link.getAttribute('data-section-id') || '';
            showHandbookSectionNotice('');
            if (hbSearchInput && hbSearchInput.value) {
                hbSearchInput.value = '';
                filterHandbookSections();
            }
            setActiveHandbookSection(secId, true, true);
        });
    });

    if (hbPrevBtn) {
        hbPrevBtn.addEventListener('click', function() {
            var cards = getHandbookSectionCards();
            var idx = cards.findIndex(function(c) { return c.getAttribute('data-section-id') === currentHbSectionId; });
            if (idx > 0) {
                showHandbookSectionNotice('');
                setActiveHandbookSection(cards[idx - 1].getAttribute('data-section-id') || '', true, true);
            }
        });
    }
    if (hbNextBtn) {
        hbNextBtn.addEventListener('click', function() {
            var cards = getHandbookSectionCards();
            var idx = cards.findIndex(function(c) { return c.getAttribute('data-section-id') === currentHbSectionId; });
            if (idx >= 0 && idx < cards.length - 1) {
                showHandbookSectionNotice('');
                setActiveHandbookSection(cards[idx + 1].getAttribute('data-section-id') || '', true, true);
            }
        });
    }

    function restoreHandbookSectionContext(liveSectionsOpt, prevSnapshotOpt) {
        var cards = getHandbookSectionCards();
        if (!cards.length) return;

        var requestedHashId = '';
        if (window.location.hash && window.location.hash.indexOf('#hb-section-') === 0) {
            requestedHashId = decodeURIComponent(window.location.hash.substring('#hb-section-'.length));
        }
        var requestedUrlSectionId = '';
        try {
            var hbUrlParams = new URLSearchParams(window.location.search);
            requestedUrlSectionId = hbUrlParams.get('section_id') || hbUrlParams.get('section') || '';
        } catch (e) {}
        var rememberedObj = prevSnapshotOpt || null;
        if (!rememberedObj) {
            try {
                var rawMem = sessionStorage.getItem(HB_SECTION_MEM_KEY);
                if (rawMem) rememberedObj = JSON.parse(rawMem);
            } catch (e) {}
        }

        var targetId = requestedUrlSectionId || requestedHashId || ((rememberedObj && rememberedObj.id) ? String(rememberedObj.id) : '');
        var rememberedTitle = (!requestedUrlSectionId && rememberedObj && rememberedObj.title) ? String(rememberedObj.title) : '';

        if (Array.isArray(liveSectionsOpt) && targetId) {
            var liveMatch = null;
            for (var i = 0; i < liveSectionsOpt.length; i++) {
                if (String(liveSectionsOpt[i].id || '') === targetId) {
                    liveMatch = liveSectionsOpt[i];
                    break;
                }
            }
            if (!liveMatch) {
                showHandbookSectionNotice('The section you were viewing is no longer available in this Handbook. Showing the first available section.');
                setActiveHandbookSection(cards[0].getAttribute('data-section-id') || '', false, true);
                return;
            }
            var liveTitle = String(liveMatch.title || liveMatch.heading || '');
            if (rememberedTitle && liveTitle && rememberedTitle !== liveTitle) {
                showHandbookSectionNotice('Section heading updated to: "' + liveTitle + '".');
            } else {
                showHandbookSectionNotice('');
            }
            setActiveHandbookSection(targetId, false, true);
            return;
        }

        if (targetId) {
            var foundInDom = setActiveHandbookSection(targetId, Boolean(requestedHashId || requestedUrlSectionId), Boolean(requestedUrlSectionId));
            if (!foundInDom) {
                showHandbookSectionNotice('The section you were viewing is no longer available in this Handbook. Showing the first available section.');
                setActiveHandbookSection(cards[0].getAttribute('data-section-id') || '', false, true);
            } else if (rememberedTitle && !Array.isArray(liveSectionsOpt)) {
                var matchedCard = document.getElementById('hb-section-' + targetId);
                var currentDomTitle = matchedCard ? (matchedCard.getAttribute('data-section-title') || '') : '';
                if (currentDomTitle && currentDomTitle !== rememberedTitle) {
                    showHandbookSectionNotice('Section heading updated to: "' + currentDomTitle + '".');
                    setActiveHandbookSection(targetId, false, true);
                }
            }
        } else {
            setActiveHandbookSection(cards[0].getAttribute('data-section-id') || '', false, false);
        }
    }

    restoreHandbookSectionContext(null, null);
    if (window.location.hash && window.location.hash.indexOf('#hb-section-') === 0) {
        switchLessonTab('handbook', true);
    }

    bindHandbookSectionCardActions(document.getElementById('cnm-handbook-article-body'));

    // Next Learning Action: "Check understanding" button
    var btnNextCheckUnderstanding = document.getElementById('cnm-btn-next-check-understanding');
    if (btnNextCheckUnderstanding) {
        btnNextCheckUnderstanding.addEventListener('click', function() {
            var chkTab = document.getElementById('tab-checkpoint');
            if (chkTab) chkTab.click();
            var chkPane = document.getElementById('pane-checkpoint');
            if (chkPane) chkPane.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    // Checkpoint: "Practice again (recorded separately)" button
    var btnPracticeAgainChk = document.getElementById('cnm-btn-practice-again-checkpoint');
    if (btnPracticeAgainChk && chkId > 0) {
        btnPracticeAgainChk.addEventListener('click', function() {
            btnPracticeAgainChk.disabled = true;
            btnPracticeAgainChk.textContent = 'Starting practice retry...';
            fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/retake', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ student_id: studentId })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                btnPracticeAgainChk.disabled = false;
                btnPracticeAgainChk.textContent = '↻ Practice again (recorded separately)';
                var nextAttemptNum = (d && d.attempt_number) ? parseInt(d.attempt_number, 10) : (chkAttemptNumber + 1);
                chkAttemptNumber = nextAttemptNum;
                if (chkAttemptNumEl) chkAttemptNumEl.value = String(chkAttemptNumber);
                CHK_SUBMIT_PENDING_KEY = 'cnm-chk-submit-pending:' + studentId + ':' + chkId + ':' + chkAttemptNumber;
                clearPendingChkSubmit();
                document.querySelectorAll('.cnm-quiz-choice-input').forEach(function(inp) {
                    inp.checked = false;
                    inp.disabled = false;
                    var lbl = inp.closest('.answer');
                    if (lbl) lbl.classList.remove('selected');
                });
                if (chkResultsPanel) chkResultsPanel.style.display = 'none';
                if (chkInteractivePanel) chkInteractivePanel.style.display = 'block';
                if (btnSubmitChk) {
                    btnSubmitChk.disabled = false;
                    btnSubmitChk.style.display = 'inline-block';
                    btnSubmitChk.textContent = 'Submit Practice Retry →';
                }
            })
            .catch(function() {
                btnPracticeAgainChk.disabled = false;
                btnPracticeAgainChk.textContent = '↻ Practice again (recorded separately)';
            });
        });
    }

    // ------------------------------------------------------------------
    // RECONNECT Slice 3: Saved Moments & Doubts Contextual Drawer Controller,
    // Saved References (4 Types), Private Doubt Drafts, Explicit Submission,
    // Replies & Resolution, and Save / Submission Recovery
    // ------------------------------------------------------------------
    var reconnectDrawer = document.getElementById('cnm-reconnect-drawer');
    var workspaceMain = document.getElementById('cnm-lesson-workspace-main');
    var btnOpenDrawer = document.getElementById('cnm-btn-open-reconnect-drawer');
    var btnCloseDrawer = document.getElementById('cnm-btn-close-reconnect-drawer');
    var unsavedGuardBox = document.getElementById('cnm-drawer-unsaved-close-guard');
    var btnGuardKeep = document.getElementById('cnm-btn-guard-keep-editing');
    var btnGuardSaveClose = document.getElementById('cnm-btn-guard-save-and-close');
    var btnGuardDiscardClose = document.getElementById('cnm-btn-guard-discard-and-close');

    var isReconnectDrawerOpen = false;
    var drawerReturnFocusEl = null;
    var currentDrawerFilter = 'all';

    // Account- and draft-scoped browser recovery storage
    var S3_RECOVERY_PREFIX = 'cnm-s3-doubt-recovery:';
    var S3_OWN_PREFIX = S3_RECOVERY_PREFIX + studentId + ':';
    var S3_UNCERTAIN_KEY = S3_OWN_PREFIX + lessonId + ':uncertain';
    try {
        for (var sIdx = sessionStorage.length - 1; sIdx >= 0; sIdx--) {
            var sKey = sessionStorage.key(sIdx);
            if (!sKey) continue;
            if (sKey.indexOf(S3_RECOVERY_PREFIX) === 0 && sKey.indexOf(S3_OWN_PREFIX) !== 0) {
                sessionStorage.removeItem(sKey);
            }
        }
    } catch (e) {}

    function showDrawerRecoveryBanner(titleText, msgText, showCopyBtn, copyPayloadText) {
        var banner = document.getElementById('cnm-drawer-doubt-recovery-banner');
        var titleEl = document.getElementById('cnm-drawer-recovery-title');
        var msgEl = document.getElementById('cnm-drawer-recovery-message');
        var copyBtn = document.getElementById('cnm-btn-copy-expired-draft');
        var fallbackArea = document.getElementById('cnm-expired-draft-copy-fallback');
        if (!banner) return;
        if (titleEl) titleEl.textContent = titleText || 'Notice';
        if (msgEl) msgEl.textContent = msgText || '';
        if (copyBtn) {
            copyBtn.style.display = showCopyBtn ? 'inline-flex' : 'none';
            copyBtn.setAttribute('data-copy-text', copyPayloadText || '');
        }
        if (fallbackArea) {
            fallbackArea.value = copyPayloadText || '';
            fallbackArea.style.display = 'none';
        }
        banner.style.display = 'block';
    }

    function hideDrawerRecoveryBanner() {
        var banner = document.getElementById('cnm-drawer-doubt-recovery-banner');
        var fallbackArea = document.getElementById('cnm-expired-draft-copy-fallback');
        if (banner) banner.style.display = 'none';
        if (fallbackArea) fallbackArea.style.display = 'none';
    }

    var btnDismissRecovery = document.getElementById('cnm-btn-dismiss-recovery-banner');
    if (btnDismissRecovery) {
        btnDismissRecovery.addEventListener('click', hideDrawerRecoveryBanner);
    }

    var btnCopyExpiredDraft = document.getElementById('cnm-btn-copy-expired-draft');
    if (btnCopyExpiredDraft) {
        btnCopyExpiredDraft.addEventListener('click', function() {
            var fallbackArea = document.getElementById('cnm-expired-draft-copy-fallback');
            var msgEl = document.getElementById('cnm-drawer-recovery-message');
            var textToCopy = btnCopyExpiredDraft.getAttribute('data-copy-text') || '';
            if (!textToCopy) {
                var tEl = document.getElementById('cnm-drawer-doubt-title');
                var nEl = document.getElementById('cnm-drawer-doubt-context-note');
                textToCopy = (tEl ? tEl.value : '') + (nEl && nEl.value ? ('\n\nContext: ' + nEl.value) : '');
            }
            if (window.__cnmSimulateClipboardFailure || !navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') {
                if (fallbackArea) {
                    fallbackArea.value = textToCopy;
                    fallbackArea.style.display = 'block';
                    fallbackArea.focus();
                    if (fallbackArea.select) fallbackArea.select();
                }
                if (msgEl) {
                    msgEl.textContent = 'Automatic clipboard copy was blocked or unavailable. Your full draft is selected in the box below so you can copy it manually.';
                }
                return;
            }
            navigator.clipboard.writeText(textToCopy).then(function() {
                if (msgEl) {
                    msgEl.textContent = '✓ Your draft text has been copied to the clipboard.';
                }
            }).catch(function() {
                if (fallbackArea) {
                    fallbackArea.value = textToCopy;
                    fallbackArea.style.display = 'block';
                    fallbackArea.focus();
                    if (fallbackArea.select) fallbackArea.select();
                }
                if (msgEl) {
                    msgEl.textContent = 'Automatic clipboard copy failed. Your full draft is selected in the box below so you can copy it manually.';
                }
            });
        });
    }

    function safeWriteRecoveryStorage(subKey, obj) {
        try {
            if (window.__cnmSimulateStorageUnavailable) {
                throw new Error('Storage disabled');
            }
            sessionStorage.setItem(S3_OWN_PREFIX + lessonId + ':' + subKey, JSON.stringify(obj));
            return true;
        } catch (e) {
            showDrawerRecoveryBanner(
                'Browser draft recovery storage is unavailable',
                'Local browser storage could not be accessed. Your text remains editable in this window; please save or copy your draft before leaving the page.',
                true,
                (obj && obj.title ? obj.title : '') + (obj && obj.context_note ? ('\n\nContext: ' + obj.context_note) : '')
            );
            return false;
        }
    }

    function safeReadRecoveryStorage(subKey) {
        try {
            if (window.__cnmSimulateStorageUnavailable) {
                return null;
            }
            var raw = sessionStorage.getItem(S3_OWN_PREFIX + lessonId + ':' + subKey);
            return raw ? JSON.parse(raw) : null;
        } catch (e) {
            return null;
        }
    }

    function safeRemoveRecoveryStorage(subKey) {
        try {
            sessionStorage.removeItem(S3_OWN_PREFIX + lessonId + ':' + subKey);
        } catch (e) {}
    }

    function getDrawerFocusableControls() {
        if (!reconnectDrawer || !isReconnectDrawerOpen) return [];
        var candidates = reconnectDrawer.querySelectorAll(
            'button:not([disabled]), [href], input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
        );
        var visible = [];
        candidates.forEach(function(el) {
            if (el.offsetWidth > 0 || el.offsetHeight > 0 || el.getClientRects().length > 0) {
                var style = window.getComputedStyle(el);
                if (style.display !== 'none' && style.visibility !== 'hidden') {
                    visible.push(el);
                }
            }
        });
        return visible;
    }

    function switchDrawerTab(tabName) {
        var target = (tabName === 'doubts') ? 'doubts' : 'moments';
        document.querySelectorAll('.cnm-drawer-tab-btn').forEach(function(b) {
            var isMatch = (b.getAttribute('data-drawer-tab') === target);
            b.classList.toggle('primary', isMatch);
            b.setAttribute('aria-selected', isMatch ? 'true' : 'false');
        });
        var mPane = document.getElementById('cnm-drawer-pane-moments');
        var dPane = document.getElementById('cnm-drawer-pane-doubts');
        if (mPane) mPane.style.display = (target === 'moments') ? 'block' : 'none';
        if (dPane) dPane.style.display = (target === 'doubts') ? 'block' : 'none';
    }

    function openReconnectDrawer(activeTab, triggerEl, focusTargetSelector) {
        if (!reconnectDrawer) return;
        // Mutual exclusion with mobile navigation drawer (#cnm-mobile-drawer)
        var mobileNavDrawer = document.getElementById('cnm-mobile-drawer');
        var mobileNavCloseBtn = document.getElementById('cnm-mobile-drawer-close');
        if (mobileNavDrawer && !mobileNavDrawer.hasAttribute('hidden')) {
            if (mobileNavCloseBtn) mobileNavCloseBtn.click();
        }

        if (!isReconnectDrawerOpen) {
            drawerReturnFocusEl = triggerEl || document.activeElement || btnOpenDrawer;
        }
        // Opening the drawer pauses active video playback cleanly without altering currentTime
        if (video && !video.paused) {
            video.pause();
        }

        isReconnectDrawerOpen = true;
        if (workspaceMain) {
            workspaceMain.setAttribute('inert', '');
            workspaceMain.inert = true;
            workspaceMain.setAttribute('aria-hidden', 'true');
        }
        document.body.classList.add('cnm-reconnect-drawer-open');
        document.body.style.overflow = 'hidden';

        reconnectDrawer.removeAttribute('hidden');
        reconnectDrawer.removeAttribute('inert');
        reconnectDrawer.inert = false;
        reconnectDrawer.setAttribute('aria-hidden', 'false');
        reconnectDrawer.setAttribute('aria-modal', 'true');
        reconnectDrawer.classList.add('is-open');
        reconnectDrawer.style.display = 'flex';

        if (activeTab) {
            switchDrawerTab(activeTab);
        }

        var targetFocus = focusTargetSelector ? reconnectDrawer.querySelector(focusTargetSelector) : null;
        if (!targetFocus || targetFocus.offsetParent === null) {
            targetFocus = btnCloseDrawer || getDrawerFocusableControls()[0] || reconnectDrawer;
        }
        if (targetFocus && typeof targetFocus.focus === 'function') {
            targetFocus.focus({ preventScroll: true });
        }
    }

    // Mutual exclusion if mobile navigation toggle is clicked while reconnect drawer is open
    var mobileDrawerToggleBtn = document.getElementById('cnm-mobile-drawer-toggle');
    if (mobileDrawerToggleBtn) {
        mobileDrawerToggleBtn.addEventListener('click', function() {
            if (isReconnectDrawerOpen) {
                forceCloseReconnectDrawer(true);
            }
        });
    }

    var isComposerOpen = false;
    var isComposerDirty = false;

    function forceCloseReconnectDrawer(skipFocusReturn) {
        if (!reconnectDrawer) return;
        isReconnectDrawerOpen = false;
        if (unsavedGuardBox) unsavedGuardBox.style.display = 'none';

        if (workspaceMain) {
            workspaceMain.removeAttribute('inert');
            workspaceMain.inert = false;
            workspaceMain.removeAttribute('aria-hidden');
        }
        document.body.classList.remove('cnm-reconnect-drawer-open');
        document.body.style.overflow = '';

        reconnectDrawer.classList.remove('is-open');
        reconnectDrawer.style.display = 'none';
        reconnectDrawer.setAttribute('hidden', '');
        reconnectDrawer.setAttribute('inert', '');
        reconnectDrawer.inert = true;
        reconnectDrawer.setAttribute('aria-hidden', 'true');
        reconnectDrawer.setAttribute('aria-modal', 'false');

        // Closing restores lesson context and position without unexpected autoplay
        if (!skipFocusReturn) {
            var returnEl = (drawerReturnFocusEl && document.body.contains(drawerReturnFocusEl) && drawerReturnFocusEl.offsetParent !== null)
                ? drawerReturnFocusEl
                : btnOpenDrawer;
            if (returnEl && typeof returnEl.focus === 'function') {
                returnEl.focus({ preventScroll: true });
            }
        }
    }

    function requestCloseReconnectDrawer() {
        if (!isReconnectDrawerOpen) return;
        if (isComposerOpen && isComposerDirty) {
            switchDrawerTab('doubts');
            if (unsavedGuardBox) {
                unsavedGuardBox.style.display = 'block';
                if (btnGuardKeep) btnGuardKeep.focus();
            }
            return;
        }
        forceCloseReconnectDrawer(false);
    }

    if (btnOpenDrawer) {
        btnOpenDrawer.addEventListener('click', function() {
            openReconnectDrawer('moments', btnOpenDrawer);
        });
    }
    if (btnCloseDrawer) {
        btnCloseDrawer.addEventListener('click', function() {
            requestCloseReconnectDrawer();
        });
    }
    if (btnGuardKeep) {
        btnGuardKeep.addEventListener('click', function() {
            if (unsavedGuardBox) unsavedGuardBox.style.display = 'none';
            var titleEl = document.getElementById('cnm-drawer-doubt-title');
            if (titleEl) titleEl.focus();
        });
    }
    if (btnGuardDiscardClose) {
        btnGuardDiscardClose.addEventListener('click', function() {
            isComposerDirty = false;
            closeDrawerDoubtComposer(true);
            if (unsavedGuardBox) unsavedGuardBox.style.display = 'none';
            forceCloseReconnectDrawer(false);
        });
    }
    if (btnGuardSaveClose) {
        btnGuardSaveClose.addEventListener('click', function() {
            savePrivateDraftToServer(true);
        });
    }

    // Focus containment (Tab / Shift+Tab) & Escape handling while Drawer is open
    document.addEventListener('keydown', function(e) {
        if (!isReconnectDrawerOpen || !reconnectDrawer) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            requestCloseReconnectDrawer();
            return;
        }
        if (e.key === 'Tab') {
            var focusables = getDrawerFocusableControls();
            if (!focusables.length) {
                e.preventDefault();
                return;
            }
            var firstEl = focusables[0];
            var lastEl = focusables[focusables.length - 1];
            var active = document.activeElement;
            var inside = reconnectDrawer.contains(active);
            if (e.shiftKey) {
                if (!inside || active === firstEl) {
                    e.preventDefault();
                    lastEl.focus();
                }
            } else {
                if (!inside || active === lastEl) {
                    e.preventDefault();
                    firstEl.focus();
                }
            }
        }
    }, true);

    document.addEventListener('focusin', function(e) {
        if (!isReconnectDrawerOpen || !reconnectDrawer) return;
        if (e.target && !reconnectDrawer.contains(e.target)) {
            var focusables = getDrawerFocusableControls();
            var fallback = btnCloseDrawer || focusables[0];
            if (fallback && typeof fallback.focus === 'function') {
                fallback.focus({ preventScroll: true });
            }
        }
    }, true);

    window.addEventListener('resize', function() {
        if (!isReconnectDrawerOpen) {
            document.body.classList.remove('cnm-reconnect-drawer-open');
            document.body.style.overflow = '';
            if (workspaceMain) {
                workspaceMain.removeAttribute('inert');
                workspaceMain.inert = false;
                workspaceMain.removeAttribute('aria-hidden');
            }
        }
    });

    document.querySelectorAll('.cnm-drawer-tab-btn').forEach(function(tBtn) {
        tBtn.addEventListener('click', function() {
            switchDrawerTab(tBtn.getAttribute('data-drawer-tab') || 'moments');
        });
    });

    function applyDrawerMomentsFilter(filterVal) {
        currentDrawerFilter = filterVal || 'all';
        document.querySelectorAll('.cnm-drawer-filter-btn').forEach(function(b) {
            b.classList.toggle('primary', (b.getAttribute('data-filter') || 'all') === currentDrawerFilter);
        });
        document.querySelectorAll('.cnm-drawer-moment-card').forEach(function(card) {
            var refType = card.getAttribute('data-reference-type') || 'video_moment';
            var kind = card.getAttribute('data-kind') || (refType === 'video_moment' ? 'moment' : 'resource');
            var visible = (currentDrawerFilter === 'all') ||
                          (currentDrawerFilter === refType) ||
                          (currentDrawerFilter === kind);
            card.style.display = visible ? 'block' : 'none';
        });
    }

    document.querySelectorAll('.cnm-drawer-filter-btn').forEach(function(fBtn) {
        fBtn.addEventListener('click', function() {
            applyDrawerMomentsFilter(fBtn.getAttribute('data-filter') || 'all');
        });
    });

    function syncSavedDoubtsCounts() {
        var bmCount = document.querySelectorAll('#cnm-drawer-moments-items .cnm-drawer-moment-card').length;
        var dbtCount = document.querySelectorAll('#cnm-drawer-doubts-list .cnm-drawer-doubt-card').length;
        var drCount = document.querySelectorAll('#cnm-drawer-drafts-list .cnm-drawer-draft-card').length;

        var savedCountSpan = document.getElementById('cnm-drawer-saved-count');
        var doubtsCountSpan = document.getElementById('cnm-drawer-doubts-count');
        var draftsCountSpan = document.getElementById('cnm-drawer-drafts-count');
        if (savedCountSpan) savedCountSpan.textContent = String(bmCount);
        if (doubtsCountSpan) doubtsCountSpan.textContent = String(dbtCount);
        if (draftsCountSpan) draftsCountSpan.textContent = String(drCount);
        if (btnOpenDrawer) {
            btnOpenDrawer.textContent = 'Saved & Doubts (' + bmCount + ' · ' + dbtCount + ')';
        }

        var mItems = document.getElementById('cnm-drawer-moments-items');
        var mEmpty = document.getElementById('cnm-drawer-moments-empty');
        if (bmCount === 0 && mItems && !mEmpty) {
            var emptyDiv = document.createElement('div');
            emptyDiv.id = 'cnm-drawer-moments-empty';
            emptyDiv.className = 'mini';
            emptyDiv.style.cssText = 'padding: 16px; text-align: center; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; font-size: 14px;';
            emptyDiv.textContent = 'No saved moments or resource references in this lesson yet.';
            mItems.appendChild(emptyDiv);
        } else if (bmCount > 0 && mEmpty) {
            mEmpty.remove();
        }

        var dList = document.getElementById('cnm-drawer-drafts-list');
        var dEmpty = document.getElementById('cnm-drawer-drafts-empty');
        if (drCount === 0 && dList && !dEmpty) {
            var drEmptyDiv = document.createElement('div');
            drEmptyDiv.id = 'cnm-drawer-drafts-empty';
            drEmptyDiv.className = 'mini';
            drEmptyDiv.style.cssText = 'padding: 10px 12px; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; color: #9FB0C7; font-size: 13px;';
            drEmptyDiv.textContent = 'No saved private drafts for this lesson.';
            dList.appendChild(drEmptyDiv);
        } else if (drCount > 0 && dEmpty) {
            dEmpty.remove();
        }

        var dbtList = document.getElementById('cnm-drawer-doubts-list');
        var dbtEmpty = document.getElementById('cnm-drawer-doubts-empty');
        if (dbtCount === 0 && dbtList && !dbtEmpty) {
            var dbtEmptyDiv = document.createElement('div');
            dbtEmptyDiv.id = 'cnm-drawer-doubts-empty';
            dbtEmptyDiv.className = 'mini';
            dbtEmptyDiv.style.cssText = 'padding: 16px; text-align: center; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; font-size: 14px;';
            dbtEmptyDiv.textContent = 'No questions submitted for this lesson yet.';
            dbtList.appendChild(dbtEmptyDiv);
        } else if (dbtCount > 0 && dbtEmpty) {
            dbtEmpty.remove();
        }
    }
    window.__cnmSyncSavedDoubtsCounts = syncSavedDoubtsCounts;

    function showSavedStatusMessage(text, isError) {
        var box = document.getElementById('cnm-drawer-saved-status-msg');
        if (!box) return;
        if (!text) {
            box.style.display = 'none';
            box.textContent = '';
            return;
        }
        box.textContent = text;
        box.style.borderColor = isError ? 'rgba(248,113,113,0.45)' : 'rgba(52,211,153,0.45)';
        box.style.color = isError ? '#f87171' : '#34d399';
        box.style.display = 'block';
    }

    function upsertDrawerMomentCard(bm) {
        if (!bm || !bm.id) return;
        var container = document.getElementById('cnm-drawer-moments-items');
        if (!container) return;
        var bmId = parseInt(bm.id, 10);
        var bmTs = parseInt(bm.timestamp_seconds || 0, 10) || 0;
        var bmRefType = String(bm.reference_type || 'video_moment');
        var bmSourceId = String(bm.source_id || ('t_' + bmTs));
        var bmSourceTitle = String(bm.source_title || '');
        var bmSourceCtx = (bm.source_context && typeof bm.source_context === 'object')
            ? String(bm.source_context.summary || bm.source_context.source_title || '')
            : String(bm.source_context || '');
        var bmSourceStatus = String(bm.source_status || 'available');
        var bmStatusMsg = String(bm.source_status_message || '');
        var bmTitle = String(bm.title || ('Moment at ' + formatTime(bmTs)));
        var bmNote = String(bm.note || '');
        var isResRef = (bmRefType !== 'video_moment');

        var typeBadgeLabel = 'Video Moment';
        var openBtnLabel = '▶ ' + formatTime(bmTs);
        if (bmRefType === 'concept_visual') {
            typeBadgeLabel = 'Concept Visual';
            openBtnLabel = 'Open Visual';
        } else if (bmRefType === 'formula_resource') {
            typeBadgeLabel = 'Formula';
            openBtnLabel = 'Open Formula';
        } else if (bmRefType === 'handbook_section') {
            typeBadgeLabel = 'Handbook Section';
            openBtnLabel = 'Open Section';
        }
        var canOpenSource = (bmSourceStatus !== 'removed' && bmSourceStatus !== 'unavailable');

        var existing = container.querySelector('.cnm-drawer-moment-card[data-bookmark-id="' + bmId + '"]');
        var card = existing || document.createElement('div');
        card.className = 'cnm-drawer-moment-card';
        card.setAttribute('data-bookmark-id', String(bmId));
        card.setAttribute('data-reference-type', bmRefType);
        card.setAttribute('data-source-id', bmSourceId);
        card.setAttribute('data-source-title', bmSourceTitle);
        card.setAttribute('data-source-context', bmSourceCtx);
        card.setAttribute('data-source-status', bmSourceStatus);
        card.setAttribute('data-timestamp', String(bmTs));
        card.setAttribute('data-kind', isResRef ? 'resource' : 'moment');
        card.style.cssText = 'background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 12px;';
        card.innerHTML = '';

        var topRow = document.createElement('div');
        topRow.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 6px;';
        var typeTag = document.createElement('span');
        typeTag.className = 'tag';
        typeTag.textContent = typeBadgeLabel;
        topRow.appendChild(typeTag);

        if (bmSourceStatus === 'revised' || bmSourceStatus === 'removed' || bmSourceStatus === 'unavailable') {
            var stTag = document.createElement('span');
            stTag.className = 'tag cnm-bm-source-status-badge' + (bmSourceStatus === 'revised' ? ' gold' : '');
            stTag.setAttribute('data-status', bmSourceStatus);
            stTag.textContent = bmSourceStatus === 'revised' ? 'Updated' : (bmSourceStatus === 'removed' ? 'Removed' : 'Unavailable');
            if (bmSourceStatus === 'removed') {
                stTag.style.color = '#f87171';
                stTag.style.borderColor = 'rgba(248,113,113,0.4)';
            }
            topRow.appendChild(stTag);
        }
        card.appendChild(topRow);

        var bodyDiv = document.createElement('div');
        bodyDiv.style.marginBottom = '6px';
        var lblStrong = document.createElement('strong');
        lblStrong.className = 'cnm-drawer-bm-label';
        lblStrong.style.cssText = 'display: block; color: #F4F7FC; font-size: 15px; word-break: break-word;';
        lblStrong.textContent = bmTitle;
        bodyDiv.appendChild(lblStrong);

        if (bmSourceTitle && bmSourceTitle !== bmTitle) {
            var srcTitleDiv = document.createElement('div');
            srcTitleDiv.className = 'mini cnm-drawer-bm-source-title';
            srcTitleDiv.style.cssText = 'color: #9FB0C7; font-size: 13px;';
            srcTitleDiv.textContent = 'Source: ' + bmSourceTitle;
            bodyDiv.appendChild(srcTitleDiv);
        }
        if (bmNote) {
            var noteDiv = document.createElement('div');
            noteDiv.className = 'mini cnm-drawer-bm-note';
            noteDiv.style.cssText = 'color: #BBC7D8; margin-top: 2px; font-size: 13px;';
            noteDiv.textContent = bmNote;
            bodyDiv.appendChild(noteDiv);
        }
        card.appendChild(bodyDiv);

        if (bmSourceStatus !== 'available' && bmStatusMsg) {
            var noticeBox = document.createElement('div');
            noticeBox.className = 'cnm-bm-source-status-notice mini';
            noticeBox.style.cssText = 'background: rgba(242, 184, 75, 0.08); border: 1px solid rgba(242, 184, 75, 0.35); border-radius: 6px; padding: 8px 10px; margin-bottom: 8px; color: #BBC7D8; font-size: 13px;';
            noticeBox.textContent = bmStatusMsg;
            card.appendChild(noticeBox);
        }

        var actionsRow = document.createElement('div');
        actionsRow.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap;';
        var openBtn = document.createElement('button');
        openBtn.type = 'button';
        openBtn.className = 'btn sm cnm-drawer-open-ref-btn cnm-drawer-seek-btn';
        openBtn.setAttribute('data-bookmark-id', String(bmId));
        openBtn.setAttribute('data-reference-type', bmRefType);
        openBtn.setAttribute('data-source-id', bmSourceId);
        openBtn.setAttribute('data-timestamp', String(bmTs));
        openBtn.style.color = '#F2B84B';
        openBtn.textContent = openBtnLabel;
        if (!canOpenSource) {
            openBtn.disabled = true;
            openBtn.setAttribute('aria-disabled', 'true');
        }
        actionsRow.appendChild(openBtn);

        var rightBtns = document.createElement('div');
        rightBtns.style.cssText = 'display: flex; gap: 6px; flex-wrap: wrap;';
        var askBtn = document.createElement('button');
        askBtn.type = 'button';
        askBtn.className = 'btn sm cnm-drawer-ask-ref-btn';
        askBtn.setAttribute('data-bookmark-id', String(bmId));
        askBtn.setAttribute('data-reference-type', bmRefType);
        askBtn.setAttribute('data-source-id', bmSourceId);
        askBtn.setAttribute('data-source-title', bmSourceTitle || bmTitle);
        askBtn.setAttribute('data-source-context', bmSourceCtx);
        askBtn.setAttribute('data-timestamp', String(bmTs));
        askBtn.textContent = 'Ask doubt';

        var editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'btn sm cnm-drawer-edit-label-btn';
        editBtn.setAttribute('data-bookmark-id', String(bmId));
        editBtn.textContent = '✎ Label';

        var delReqBtn = document.createElement('button');
        delReqBtn.type = 'button';
        delReqBtn.className = 'btn sm cnm-drawer-request-delete-bm-btn';
        delReqBtn.setAttribute('data-bookmark-id', String(bmId));
        delReqBtn.style.color = '#f87171';
        delReqBtn.textContent = 'Remove';

        rightBtns.appendChild(askBtn);
        rightBtns.appendChild(editBtn);
        rightBtns.appendChild(delReqBtn);
        actionsRow.appendChild(rightBtns);
        card.appendChild(actionsRow);

        var edDiv = document.createElement('div');
        edDiv.className = 'cnm-drawer-label-editor';
        edDiv.style.cssText = 'display: none; flex-direction: column; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px solid #2B3B52;';
        var edLbl = document.createElement('label');
        edLbl.className = 'mini';
        edLbl.style.cssText = 'color: #BBC7D8; font-size: 13px;';
        edLbl.textContent = 'Personal label';
        var edInp = document.createElement('input');
        edInp.type = 'text';
        edInp.className = 'cnm-drawer-label-input';
        edInp.value = bmTitle;
        edInp.setAttribute('aria-label', 'Personal bookmark label');
        var edBtns = document.createElement('div');
        edBtns.style.cssText = 'display: flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap;';
        var cancelLblBtn = document.createElement('button');
        cancelLblBtn.type = 'button';
        cancelLblBtn.className = 'btn sm cnm-drawer-cancel-label-btn';
        cancelLblBtn.setAttribute('data-bookmark-id', String(bmId));
        cancelLblBtn.textContent = 'Cancel';
        var saveLblBtn = document.createElement('button');
        saveLblBtn.type = 'button';
        saveLblBtn.className = 'btn primary sm cnm-drawer-save-label-btn';
        saveLblBtn.setAttribute('data-bookmark-id', String(bmId));
        saveLblBtn.textContent = 'Save label';
        edBtns.appendChild(cancelLblBtn);
        edBtns.appendChild(saveLblBtn);
        edDiv.appendChild(edLbl);
        edDiv.appendChild(edInp);
        edDiv.appendChild(edBtns);
        card.appendChild(edDiv);

        var delConfirmDiv = document.createElement('div');
        delConfirmDiv.className = 'cnm-drawer-delete-confirm';
        delConfirmDiv.style.cssText = 'display: none; flex-direction: column; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px solid rgba(248,113,113,0.35);';
        var delMsg = document.createElement('div');
        delMsg.className = 'mini';
        delMsg.style.cssText = 'color: #F4F7FC; font-size: 13px;';
        delMsg.textContent = 'Remove this saved reference? Your lesson coverage, checkpoints, and doubts will not be affected.';
        var delBtns = document.createElement('div');
        delBtns.style.cssText = 'display: flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap;';
        var cancelDelBtn = document.createElement('button');
        cancelDelBtn.type = 'button';
        cancelDelBtn.className = 'btn sm cnm-drawer-cancel-delete-bm-btn';
        cancelDelBtn.setAttribute('data-bookmark-id', String(bmId));
        cancelDelBtn.textContent = 'Keep reference';
        var confirmDelBtn = document.createElement('button');
        confirmDelBtn.type = 'button';
        confirmDelBtn.className = 'btn sm cnm-drawer-confirm-delete-bm-btn';
        confirmDelBtn.setAttribute('data-bookmark-id', String(bmId));
        confirmDelBtn.style.cssText = 'background: rgba(239,68,68,0.2); border-color: rgba(239,68,68,0.5); color: #f87171;';
        confirmDelBtn.textContent = 'Confirm remove';
        delBtns.appendChild(cancelDelBtn);
        delBtns.appendChild(confirmDelBtn);
        delConfirmDiv.appendChild(delMsg);
        delConfirmDiv.appendChild(delBtns);
        card.appendChild(delConfirmDiv);

        if (!existing) {
            container.appendChild(card);
        }
        applyDrawerMomentsFilter(currentDrawerFilter);
        syncSavedDoubtsCounts();
    }
    window.__cnmUpsertDrawerMomentCard = upsertDrawerMomentCard;

    function saveLessonReference(opts, triggerBtn, savedLabel, defaultLabel) {
        var refType = opts.reference_type || 'video_moment';
        var ts = (opts.timestamp_seconds !== undefined) ? parseInt(opts.timestamp_seconds, 10) : (video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0);
        var sourceId = opts.source_id || ('t_' + ts);
        var sourceTitle = opts.source_title || '';
        var sourceCtx = opts.source_context || '';
        var title = opts.title || sourceTitle || ('Moment at ' + formatTime(ts));
        var actionId = opts.action_id || ('bm_' + refType + '_' + lessonId + '_' + studentId + '_' + Date.now());

        if (triggerBtn) {
            triggerBtn.disabled = true;
            triggerBtn.textContent = 'Saving...';
        }

        return fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/bookmarks', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({
                reference_type: refType,
                source_id: sourceId,
                source_title: sourceTitle,
                source_context: sourceCtx,
                title: title,
                timestamp_seconds: ts,
                action_id: actionId
            })
        })
        .then(function(res) {
            return res.json().catch(function() { return {}; }).then(function(d) {
                return { ok: res.ok, status: res.status, data: d };
            });
        })
        .then(function(r) {
            if (triggerBtn) triggerBtn.disabled = false;
            if (r.ok && r.data && r.data.success && r.data.bookmark) {
                var bm = r.data.bookmark;
                if (triggerBtn) {
                    triggerBtn.textContent = r.data.already_saved ? '✓ Already saved' : (savedLabel || '✓ Saved');
                }
                upsertDrawerMomentCard(bm);
                showSavedStatusMessage(r.data.already_saved ? '✓ Reference is already in your Saved list.' : '✓ Reference saved to this lesson.', false);
                if (bm.reference_type === 'video_moment' && momentsList) {
                    var existingChip = document.querySelector('.cnm-moment-chip[data-bookmark-id="' + bm.id + '"]');
                    if (!existingChip) {
                        var chip = document.createElement('div');
                        chip.className = 'cnm-moment-chip';
                        chip.setAttribute('data-bookmark-id', bm.id);
                        chip.setAttribute('data-reference-type', 'video_moment');
                        chip.setAttribute('data-source-id', bm.source_id || ('t_' + bm.timestamp_seconds));
                        chip.setAttribute('data-timestamp', bm.timestamp_seconds);
                        chip.setAttribute('role', 'group');
                        chip.setAttribute('aria-label', 'Saved moment at ' + formatTime(bm.timestamp_seconds));

                        var jumpBtn = document.createElement('button');
                        jumpBtn.type = 'button';
                        jumpBtn.className = 'cnm-moment-jump-btn';
                        jumpBtn.setAttribute('data-timestamp', bm.timestamp_seconds);
                        jumpBtn.setAttribute('aria-label', 'Jump to moment at ' + formatTime(bm.timestamp_seconds) + ': ' + (bm.title || ''));
                        var timeSpan = document.createElement('span');
                        timeSpan.textContent = formatTime(bm.timestamp_seconds);
                        jumpBtn.appendChild(timeSpan);
                        jumpBtn.appendChild(document.createTextNode(' '));
                        var titleSpan = document.createElement('span');
                        titleSpan.className = 'cnm-moment-title';
                        titleSpan.textContent = bm.title || '';
                        jumpBtn.appendChild(titleSpan);

                        var delBtn = document.createElement('button');
                        delBtn.type = 'button';
                        delBtn.className = 'cnm-moment-del-btn';
                        delBtn.setAttribute('data-del-id', bm.id);
                        delBtn.setAttribute('aria-label', 'Remove moment at ' + formatTime(bm.timestamp_seconds));
                        delBtn.textContent = '✕';

                        chip.appendChild(jumpBtn);
                        chip.appendChild(delBtn);
                        momentsList.appendChild(chip);
                        attachMomentChipEvents(chip);
                    }
                }
                return r;
            }
            if (triggerBtn) triggerBtn.textContent = defaultLabel || 'Retry save';
            var errMsg = (r.data && (r.data.message || r.data.error)) || 'Could not save reference.';
            showSavedStatusMessage(errMsg, true);
            return r;
        })
        .catch(function() {
            if (triggerBtn) {
                triggerBtn.disabled = false;
                triggerBtn.textContent = defaultLabel || 'Retry save';
            }
            showSavedStatusMessage('Network error while saving reference. Please retry.', true);
        });
    }
    window.__cnmSaveReferenceToDrawer = saveLessonReference;

    var btnDrawerSaveMoment = document.getElementById('cnm-drawer-save-current-moment-btn');
    if (btnDrawerSaveMoment) {
        btnDrawerSaveMoment.addEventListener('click', function() {
            var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
            saveLessonReference({
                reference_type: 'video_moment',
                source_id: 't_' + ts,
                source_title: 'Video moment at ' + formatTime(ts),
                source_context: <?php echo json_encode($lesson['title'] ?? 'Lesson'); ?> + ' @ ' + formatTime(ts),
                title: 'Moment at ' + formatTime(ts),
                timestamp_seconds: ts
            }, btnDrawerSaveMoment, '✓ Video moment saved', '+ Save current video moment');
        });
    }

    function getActiveVisualMetadata() {
        var activeBtn = document.querySelector('.cnm-visual-select-btn.primary') || document.querySelector('.cnm-visual-select-btn');
        var vId = activeBtn ? (activeBtn.getAttribute('data-visual-id') || 'vis_0') : 'vis_0';
        var titleEl = document.getElementById('cnm-visual-viewer-title');
        var capEl = document.getElementById('cnm-visual-viewer-caption');
        var vTitle = activeBtn ? (activeBtn.getAttribute('data-title') || '') : '';
        if (!vTitle && titleEl) vTitle = titleEl.textContent.trim();
        if (!vTitle) vTitle = 'Concept Diagram';
        var vCap = activeBtn ? (activeBtn.getAttribute('data-caption') || '') : (capEl ? capEl.textContent.trim() : '');
        return { id: vId, title: vTitle, caption: vCap };
    }

    var btnSaveVisual = document.getElementById('cnm-btn-save-visual');
    if (btnSaveVisual) {
        btnSaveVisual.addEventListener('click', function() {
            var visMeta = getActiveVisualMetadata();
            var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
            saveLessonReference({
                reference_type: 'concept_visual',
                source_id: visMeta.id,
                source_title: visMeta.title,
                source_context: visMeta.caption || visMeta.title,
                title: 'Visual: ' + visMeta.title,
                timestamp_seconds: ts
            }, btnSaveVisual, '✓ Visual saved', 'Save visual');
        });
    }

    var btnAskVisual = document.getElementById('cnm-btn-ask-visual');
    if (btnAskVisual) {
        btnAskVisual.addEventListener('click', function() {
            var visMeta = getActiveVisualMetadata();
            var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
            openDrawerDoubtComposer({
                reference_type: 'concept_visual',
                source_id: visMeta.id,
                source_title: 'Visual: ' + visMeta.title,
                source_context: visMeta.caption || visMeta.title,
                timestamp_seconds: ts,
                triggerEl: btnAskVisual
            });
        });
    }

    function openSavedReferenceTarget(refType, sourceId, ts) {
        var cleanTs = parseInt(ts || 0, 10) || 0;
        if (refType === 'concept_visual') {
            switchLessonTab('visuals', true);
            if (sourceId) {
                var vBtn = document.querySelector('.cnm-visual-select-btn[data-visual-id="' + sourceId.replace(/"/g, '\\"') + '"]');
                if (vBtn) selectConceptVisualButton(vBtn, true);
            }
            requestCloseReconnectDrawer();
            return;
        }
        if (refType === 'formula_resource') {
            switchLessonTab('formula-chart', true);
            requestCloseReconnectDrawer();
            if (sourceId) {
                var fCard = document.getElementById('formula-card-' + sourceId) ||
                            document.querySelector('.cnm-formula-entry-card[data-formula-id="' + sourceId.replace(/"/g, '\\"') + '"]');
                if (fCard) {
                    document.querySelectorAll('.cnm-formula-entry-card').forEach(function(c) {
                        c.style.borderColor = (c === fCard) ? '#F2B84B' : '#2B3B52';
                    });
                    if (fCard.scrollIntoView) fCard.scrollIntoView({ behavior: 'auto', block: 'nearest' });
                }
            }
            return;
        }
        if (refType === 'handbook_section') {
            switchLessonTab('handbook', true);
            if (sourceId) {
                setActiveHandbookSection(sourceId, true, true);
            }
            requestCloseReconnectDrawer();
            return;
        }
        // Default: video_moment
        switchLessonTab('key-idea', true);
        if (video) {
            seekVideoClamped(cleanTs, false);
        }
        requestCloseReconnectDrawer();
    }

    // ------------------------------------------------------------------
    // Private Doubt Drafts, Submission Preview, Uncertain Submission & Threads
    // ------------------------------------------------------------------
    var composerBox = document.getElementById('cnm-drawer-doubt-composer');
    var composerContextPill = document.getElementById('cnm-drawer-composer-context-pill');
    var composerContextLabel = document.getElementById('cnm-drawer-composer-context-label');
    var composerTitleInput = document.getElementById('cnm-drawer-doubt-title');
    var composerNoteInput = document.getElementById('cnm-drawer-doubt-context-note');
    var composerErrorBox = document.getElementById('cnm-drawer-composer-error');
    var composerStatusBox = document.getElementById('cnm-drawer-composer-status');
    var composerForkNotice = document.getElementById('cnm-drawer-composer-fork-notice');
    var previewBox = document.getElementById('cnm-drawer-submission-preview');
    var composerFieldsWrap = document.getElementById('cnm-drawer-composer-fields');
    var composerActionsWrap = document.getElementById('cnm-drawer-composer-actions');

    var activeComposerDraft = {
        draft_uid: '',
        reference_type: 'video_moment',
        source_id: 't_0',
        source_title: '',
        source_context: '',
        timestamp_seconds: 0,
        title: '',
        context_note: '',
        action_id: ''
    };

    var uncertainSubmission = safeReadRecoveryStorage('uncertain') || null;
    if (uncertainSubmission && uncertainSubmission.action_id) {
        // Restore visible pending state on reload even if the notice was hidden in the previous view
        uncertainSubmission.hidden_banner = false;
    }
    var isSubmittingDoubt = false;

    function renderUncertainSubmissionBox() {
        var box = document.getElementById('cnm-drawer-uncertain-submission-box');
        var pill = document.getElementById('cnm-drawer-uncertain-hidden-pill');
        var pillOp = document.getElementById('cnm-uncertain-pill-op-id');
        var origTitle = document.getElementById('cnm-uncertain-original-title');
        var origNote = document.getElementById('cnm-uncertain-original-note');
        var statusTxt = document.getElementById('cnm-uncertain-status-text');
        var badge = document.getElementById('cnm-uncertain-op-badge');
        if (!box) return;
        if (!uncertainSubmission || !uncertainSubmission.action_id) {
            box.style.display = 'none';
            if (pill) pill.style.display = 'none';
            return;
        }
        if (origTitle) origTitle.textContent = uncertainSubmission.title || '';
        if (origNote) origNote.textContent = uncertainSubmission.context_note || '';
        if (statusTxt && uncertainSubmission.statusMessage) {
            statusTxt.textContent = uncertainSubmission.statusMessage;
        }
        if (badge) {
            badge.textContent = uncertainSubmission.badgeText || 'Checking';
        }
        if (pillOp) {
            pillOp.textContent = uncertainSubmission.action_id;
        }
        if (uncertainSubmission.hidden_banner) {
            box.style.display = 'none';
            if (pill) pill.style.display = 'flex';
        } else {
            if (pill) pill.style.display = 'none';
            box.style.display = 'block';
        }
    }
    renderUncertainSubmissionBox();

    function setComposerError(msg) {
        if (!composerErrorBox) return;
        if (!msg) {
            composerErrorBox.style.display = 'none';
            composerErrorBox.textContent = '';
            return;
        }
        composerErrorBox.textContent = msg;
        composerErrorBox.style.display = 'block';
    }

    function setComposerStatus(msg) {
        if (!composerStatusBox) return;
        if (!msg) {
            composerStatusBox.style.display = 'none';
            composerStatusBox.textContent = '';
            return;
        }
        composerStatusBox.textContent = msg;
        composerStatusBox.style.display = 'block';
    }

    function openDrawerDoubtComposer(opts) {
        opts = opts || {};
        openReconnectDrawer('doubts', opts.triggerEl || null, '#cnm-drawer-doubt-title');
        setComposerError('');
        setComposerStatus('');
        if (previewBox) previewBox.style.display = 'none';
        if (composerFieldsWrap) composerFieldsWrap.style.display = 'block';
        if (composerActionsWrap) composerActionsWrap.style.display = 'flex';
        if (composerForkNotice) composerForkNotice.style.display = 'none';

        var shouldInitContext = !isComposerOpen || !isComposerDirty || Boolean(opts.forceLoadDraft);
        if (shouldInitContext) {
            var ts = (opts.timestamp_seconds !== undefined)
                ? (parseInt(opts.timestamp_seconds, 10) || 0)
                : (video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0);
            var refType = opts.reference_type || 'video_moment';
            var srcId = opts.source_id || ('t_' + ts);
            var lessonTitleStr = <?php echo json_encode($lesson['title'] ?? 'Lesson'); ?>;
            var srcTitle = opts.source_title || (lessonTitleStr + ' @ ' + formatTime(ts));
            var srcCtx = opts.source_context || ('Video moment at ' + formatTime(ts));
            var draftUid = opts.draft_uid || ('dr_' + lessonId + '_' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7));

            activeComposerDraft = {
                draft_uid: draftUid,
                reference_type: refType,
                source_id: srcId,
                source_title: srcTitle,
                source_context: srcCtx,
                timestamp_seconds: ts,
                title: opts.title || '',
                context_note: opts.context_note || '',
                action_id: ''
            };

            if (composerContextPill) {
                composerContextPill.setAttribute('data-ref-type', refType);
                composerContextPill.setAttribute('data-source-id', srcId);
                composerContextPill.setAttribute('data-timestamp', String(ts));
            }
            if (composerContextLabel) {
                composerContextLabel.textContent = srcTitle;
            }
            if (composerTitleInput) composerTitleInput.value = activeComposerDraft.title;
            if (composerNoteInput) composerNoteInput.value = activeComposerDraft.context_note;
            isComposerDirty = false;
        }

        isComposerOpen = true;
        if (composerBox) composerBox.style.display = 'block';
        if (composerTitleInput) composerTitleInput.focus({ preventScroll: true });
    }
    window.__cnmOpenDrawerDoubtComposer = openDrawerDoubtComposer;

    function closeDrawerDoubtComposer(forceDiscard) {
        if (!forceDiscard && isComposerDirty) {
            if (unsavedGuardBox) {
                unsavedGuardBox.style.display = 'block';
                if (btnGuardKeep) btnGuardKeep.focus();
            }
            return;
        }
        isComposerOpen = false;
        isComposerDirty = false;
        if (composerBox) composerBox.style.display = 'none';
        if (previewBox) previewBox.style.display = 'none';
        if (composerForkNotice) composerForkNotice.style.display = 'none';
        setComposerError('');
        setComposerStatus('');
    }

    function handleComposerInputEdit() {
        var newTitle = composerTitleInput ? composerTitleInput.value : '';
        var newNote = composerNoteInput ? composerNoteInput.value : '';

        // If an uncertain submission exists for the same draft_uid / action_id, fork a new draft identity
        // so edited content is NEVER resent under the original operation ID!
        if (uncertainSubmission && uncertainSubmission.action_id &&
            (activeComposerDraft.action_id === uncertainSubmission.action_id ||
             activeComposerDraft.draft_uid === uncertainSubmission.draft_uid)) {
            if (newTitle !== uncertainSubmission.title || newNote !== uncertainSubmission.context_note) {
                activeComposerDraft.draft_uid = 'dr_fork_' + lessonId + '_' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 6);
                activeComposerDraft.action_id = '';
                if (composerForkNotice) composerForkNotice.style.display = 'inline';
            }
        } else {
            activeComposerDraft.action_id = '';
        }

        activeComposerDraft.title = newTitle;
        activeComposerDraft.context_note = newNote;
        isComposerDirty = true;
        safeWriteRecoveryStorage('draft_' + activeComposerDraft.draft_uid, activeComposerDraft);
    }

    if (composerTitleInput) composerTitleInput.addEventListener('input', handleComposerInputEdit);
    if (composerNoteInput) composerNoteInput.addEventListener('input', handleComposerInputEdit);

    var btnDrawerNewDoubt2 = document.getElementById('cnm-drawer-new-doubt-btn');
    if (btnDrawerNewDoubt2) {
        btnDrawerNewDoubt2.addEventListener('click', function() {
            var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
            openDrawerDoubtComposer({
                reference_type: 'video_moment',
                source_id: 't_' + ts,
                source_title: <?php echo json_encode($lesson['title'] ?? 'Lesson'); ?> + ' @ ' + formatTime(ts),
                source_context: 'Video moment at ' + formatTime(ts),
                timestamp_seconds: ts,
                triggerEl: btnDrawerNewDoubt2,
                forceLoadDraft: !isComposerDirty
            });
        });
    }

    var btnCloseComposer = document.getElementById('cnm-btn-close-composer');
    if (btnCloseComposer) {
        btnCloseComposer.addEventListener('click', function() {
            closeDrawerDoubtComposer(false);
        });
    }

    function upsertDrawerDraftCard(dr) {
        if (!dr || !dr.draft_uid) return;
        var list = document.getElementById('cnm-drawer-drafts-list');
        if (!list) return;
        var uid = String(dr.draft_uid);
        var existing = list.querySelector('.cnm-drawer-draft-card[data-draft-uid="' + uid.replace(/"/g, '\\"') + '"]');
        var card = existing || document.createElement('div');
        card.className = 'cnm-drawer-draft-card';
        card.setAttribute('data-draft-uid', uid);
        card.setAttribute('data-reference-type', dr.reference_type || 'video_moment');
        card.setAttribute('data-source-id', dr.source_id || 't_0');
        card.setAttribute('data-source-title', dr.source_title || '');
        var drCtxStr = (dr.source_context && typeof dr.source_context === 'object')
            ? String(dr.source_context.summary || dr.source_context.source_title || '')
            : String(dr.source_context || '');
        card.setAttribute('data-source-context', drCtxStr);
        card.setAttribute('data-timestamp', String(dr.timestamp_seconds || 0));
        card.setAttribute('data-title', dr.title || '');
        card.setAttribute('data-context-note', dr.context_note || '');
        card.style.cssText = 'background: #070E1B; border: 1px solid rgba(56,189,248,0.35); border-radius: 8px; padding: 12px;';
        card.innerHTML = '';

        var hdr = document.createElement('div');
        hdr.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 6px;';
        var tag = document.createElement('span');
        tag.className = 'tag';
        tag.style.cssText = 'color: #38bdf8; border-color: rgba(56,189,248,0.4);';
        tag.textContent = 'Private draft';
        var ctxSpan = document.createElement('span');
        ctxSpan.className = 'mini';
        ctxSpan.style.cssText = 'color: #9FB0C7; font-size: 12px;';
        ctxSpan.textContent = dr.source_title || formatTime(dr.timestamp_seconds || 0);
        hdr.appendChild(tag);
        hdr.appendChild(ctxSpan);
        card.appendChild(hdr);

        var titleStrong = document.createElement('strong');
        titleStrong.style.cssText = 'display: block; color: #F4F7FC; font-size: 14px; margin-bottom: 4px;';
        titleStrong.textContent = dr.title || '(Untitled draft)';
        card.appendChild(titleStrong);

        if (dr.context_note) {
            var noteP = document.createElement('p');
            noteP.className = 'mini';
            noteP.style.cssText = 'margin: 0 0 8px 0; color: #BBC7D8; font-size: 13px;';
            noteP.textContent = dr.context_note;
            card.appendChild(noteP);
        }

        var btnRow = document.createElement('div');
        btnRow.style.cssText = 'display: flex; justify-content: flex-end; gap: 6px; flex-wrap: wrap;';
        var resumeBtn = document.createElement('button');
        resumeBtn.type = 'button';
        resumeBtn.className = 'btn sm primary cnm-btn-resume-draft';
        resumeBtn.setAttribute('data-draft-uid', uid);
        resumeBtn.textContent = 'Resume draft';
        var delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'btn sm cnm-btn-delete-draft';
        delBtn.setAttribute('data-draft-uid', uid);
        delBtn.style.color = '#f87171';
        delBtn.textContent = 'Discard';
        btnRow.appendChild(resumeBtn);
        btnRow.appendChild(delBtn);
        card.appendChild(btnRow);

        if (!existing) {
            list.prepend(card);
        }
        syncSavedDoubtsCounts();
    }

    function savePrivateDraftToServer(closeAfterSave) {
        var titleVal = composerTitleInput ? composerTitleInput.value.trim() : '';
        var noteVal = composerNoteInput ? composerNoteInput.value.trim() : '';
        if (!titleVal && !noteVal) {
            setComposerError('Please enter a question or note before saving a private draft.');
            return Promise.resolve(false);
        }
        setComposerError('');
        setComposerStatus('Saving private draft...');
        var saveBtn = document.getElementById('cnm-btn-save-private-draft');
        if (saveBtn) saveBtn.disabled = true;

        var payload = {
            draft_uid: activeComposerDraft.draft_uid || ('dr_' + lessonId + '_' + studentId + '_' + Date.now()),
            reference_type: activeComposerDraft.reference_type || 'video_moment',
            source_id: activeComposerDraft.source_id || ('t_' + (activeComposerDraft.timestamp_seconds || 0)),
            source_title: activeComposerDraft.source_title || '',
            source_context: activeComposerDraft.source_context || '',
            timestamp_seconds: activeComposerDraft.timestamp_seconds || 0,
            title: titleVal,
            context_note: noteVal
        };
        activeComposerDraft.draft_uid = payload.draft_uid;
        activeComposerDraft.title = titleVal;
        activeComposerDraft.context_note = noteVal;

        return fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/doubt-drafts', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify(payload)
        })
        .then(function(res) {
            return res.json().catch(function() { return {}; }).then(function(d) {
                return { ok: res.ok, status: res.status, data: d };
            });
        })
        .then(function(r) {
            if (saveBtn) saveBtn.disabled = false;
            if (r.ok && r.data && r.data.success && r.data.draft) {
                isComposerDirty = false;
                safeRemoveRecoveryStorage('draft_' + payload.draft_uid);
                upsertDrawerDraftCard(r.data.draft);
                setComposerStatus('✓ Private draft saved. Only visible to you.');
                if (unsavedGuardBox) unsavedGuardBox.style.display = 'none';
                if (closeAfterSave) {
                    forceCloseReconnectDrawer(false);
                }
                return true;
            }
            var copyStr = titleVal + (noteVal ? ('\n\nContext: ' + noteVal) : '');
            if (r.status === 401) {
                setComposerStatus('');
                setComposerError('Your session has expired. Your draft remains editable here; copy it below before signing in again.');
                showDrawerRecoveryBanner(
                    'Session expired — your draft is preserved',
                    'Your login session expired before the draft could be saved to the server. Your text is preserved below; use Copy draft text before signing in again.',
                    true,
                    copyStr
                );
                return false;
            }
            if (r.status === 403 || r.status === 404) {
                var isUnpub = (r.status === 404 || (r.data && r.data.error === 'unpublished'));
                setComposerStatus('');
                setComposerError((r.data && r.data.message) || (isUnpub ? 'This lesson was unpublished while you were editing.' : 'Your access to this course was removed while you were editing.'));
                showDrawerRecoveryBanner(
                    isUnpub ? 'Lesson unpublished during editing' : 'Course access removed during editing',
                    'Server saving and submission are unavailable for this lesson, but your editable text is preserved below so you can copy it.',
                    true,
                    copyStr
                );
                return false;
            }
            if (r.status === 409) {
                setComposerStatus('');
                setComposerError((r.data && r.data.message) || 'This draft has already been submitted and cannot be overwritten as a private draft.');
                return false;
            }
            safeWriteRecoveryStorage('draft_' + payload.draft_uid, activeComposerDraft);
            setComposerStatus('');
            setComposerError(((r.data && (r.data.message || r.data.error)) || 'Could not save draft right now.') + ' Your editable text is preserved in this window.');
            return false;
        })
        .catch(function() {
            if (saveBtn) saveBtn.disabled = false;
            safeWriteRecoveryStorage('draft_' + payload.draft_uid, activeComposerDraft);
            setComposerStatus('');
            setComposerError('Network error while saving private draft. Your editable text is preserved in this window; please retry.');
            return false;
        });
    }

    var btnSavePrivateDraft = document.getElementById('cnm-btn-save-private-draft');
    if (btnSavePrivateDraft) {
        btnSavePrivateDraft.addEventListener('click', function() {
            savePrivateDraftToServer(false);
        });
    }

    var btnDiscardPrivateDraft = document.getElementById('cnm-btn-discard-private-draft');
    if (btnDiscardPrivateDraft) {
        btnDiscardPrivateDraft.addEventListener('click', function() {
            var uid = activeComposerDraft.draft_uid;
            isComposerDirty = false;
            if (uid) {
                safeRemoveRecoveryStorage('draft_' + uid);
                var existingCard = document.querySelector('.cnm-drawer-draft-card[data-draft-uid="' + uid.replace(/"/g, '\\"') + '"]');
                if (existingCard) {
                    fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/doubt-drafts/' + encodeURIComponent(uid), {
                        method: 'DELETE',
                        headers: { 'X-WP-Nonce': restNonce }
                    }).then(function() {
                        existingCard.remove();
                        syncSavedDoubtsCounts();
                    }).catch(function() {});
                }
            }
            closeDrawerDoubtComposer(true);
        });
    }

    var btnOpenSubPreview = document.getElementById('cnm-btn-open-submission-preview');
    var btnBackFromPreview = document.getElementById('cnm-btn-back-from-preview');
    var btnConfirmSubmitDoubt = document.getElementById('cnm-btn-confirm-submit-doubt');

    if (btnOpenSubPreview) {
        btnOpenSubPreview.addEventListener('click', function() {
            var qVal = composerTitleInput ? composerTitleInput.value.trim() : '';
            var nVal = composerNoteInput ? composerNoteInput.value.trim() : '';
            if (!qVal) {
                setComposerError('Please enter your question before reviewing for submission.');
                if (composerTitleInput) composerTitleInput.focus();
                return;
            }
            setComposerError('');
            setComposerStatus('');
            var pQuestion = document.getElementById('cnm-preview-question-text');
            var pNote = document.getElementById('cnm-preview-context-note-text');
            var pSource = document.getElementById('cnm-preview-source-context-text');
            if (pQuestion) pQuestion.textContent = qVal;
            if (pNote) {
                pNote.textContent = nVal ? ('Context: ' + nVal) : '(No additional context note)';
            }
            if (pSource) {
                pSource.textContent = activeComposerDraft.source_title || (<?php echo json_encode($lesson['title'] ?? 'Lesson'); ?> + ' @ ' + formatTime(activeComposerDraft.timestamp_seconds || 0));
            }
            if (composerFieldsWrap) composerFieldsWrap.style.display = 'none';
            if (composerActionsWrap) composerActionsWrap.style.display = 'none';
            if (previewBox) previewBox.style.display = 'block';
            if (btnConfirmSubmitDoubt) btnConfirmSubmitDoubt.focus();
        });
    }

    if (btnBackFromPreview) {
        btnBackFromPreview.addEventListener('click', function() {
            if (previewBox) previewBox.style.display = 'none';
            if (composerFieldsWrap) composerFieldsWrap.style.display = 'block';
            if (composerActionsWrap) composerActionsWrap.style.display = 'flex';
            if (composerTitleInput) composerTitleInput.focus();
        });
    }

    function upsertMainColumnDoubtCard(d) {
        if (!d || !d.id) return;
        var list = document.getElementById('cnm-doubts-list-container');
        if (!list) return;
        var dId = parseInt(d.id, 10);
        var dStatus = String(d.status || 'open').toLowerCase();
        var dReplies = Array.isArray(d.replies) ? d.replies : [];

        var existing = document.getElementById('student-doubt-' + dId);
        var card = existing || document.createElement('div');
        card.id = 'student-doubt-' + dId;
        card.className = 'cnm-student-doubt-card cnm-doubt-row';
        card.setAttribute('data-doubt-id', String(dId));
        card.style.cssText = 'background: #070E1B; border: 1px solid var(--line); border-radius: 6px; padding: 10px 12px;';
        card.innerHTML = '';

        var hdr = document.createElement('div');
        hdr.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;';
        var st = document.createElement('strong');
        st.style.color = 'var(--text)';
        st.textContent = d.title || '';
        var pill = document.createElement('span');
        pill.className = 'tag cnm-doubt-status-pill' + (dStatus === 'answered' ? ' gold' : '');
        pill.textContent = dStatus.toUpperCase();
        hdr.appendChild(st);
        hdr.appendChild(pill);
        card.appendChild(hdr);

        var p = document.createElement('p');
        p.className = 'mini';
        p.style.margin = '0 0 8px 0';
        var rawBody = String(d.content || '');
        p.textContent = rawBody.length > 110 ? (rawBody.substring(0, 110) + '...') : rawBody;
        card.appendChild(p);

        var actRow = document.createElement('div');
        actRow.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;';
        var toggleThreadBtn = document.createElement('button');
        toggleThreadBtn.type = 'button';
        toggleThreadBtn.className = 'btn sm cnm-btn-toggle-student-thread';
        toggleThreadBtn.setAttribute('data-doubt-id', String(dId));
        toggleThreadBtn.textContent = 'View Thread (' + dReplies.length + ')';
        var openInDrawerBtn = document.createElement('button');
        openInDrawerBtn.type = 'button';
        openInDrawerBtn.className = 'btn sm cnm-btn-open-doubt-in-drawer';
        openInDrawerBtn.setAttribute('data-doubt-id', String(dId));
        openInDrawerBtn.textContent = 'Open in Drawer';
        actRow.appendChild(toggleThreadBtn);
        actRow.appendChild(openInDrawerBtn);
        card.appendChild(actRow);

        var threadBox = document.createElement('div');
        threadBox.id = 'student-thread-' + dId;
        threadBox.className = 'cnm-student-thread-box';
        threadBox.style.cssText = 'display: none; margin-top: 10px; padding-top: 10px; border-top: 1px solid #2B3B52;';
        var fullQ = document.createElement('div');
        fullQ.className = 'mini';
        fullQ.style.cssText = 'color: #F4F7FC; margin-bottom: 8px; white-space: pre-wrap;';
        fullQ.textContent = rawBody;
        threadBox.appendChild(fullQ);

        var repWrap = document.createElement('div');
        repWrap.className = 'cnm-student-thread-replies';
        repWrap.style.cssText = 'display: flex; flex-direction: column; gap: 8px; margin-bottom: 10px;';
        if (!dReplies.length) {
            var emptyRep = document.createElement('div');
            emptyRep.className = 'mini';
            emptyRep.style.color = '#9FB0C7';
            emptyRep.textContent = 'Submitted · Awaiting faculty reply.';
            repWrap.appendChild(emptyRep);
        } else {
            dReplies.forEach(function(rep) {
                var isInstr = Boolean(rep.is_instructor_reply && String(rep.is_instructor_reply) !== '0');
                var rDiv = document.createElement('div');
                rDiv.style.cssText = 'background: ' + (isInstr ? 'rgba(242, 184, 75, 0.08)' : '#111A2B') + '; border: 1px solid ' + (isInstr ? 'rgba(242, 184, 75, 0.35)' : '#2B3B52') + '; border-radius: 6px; padding: 8px 10px;';
                var rWho = document.createElement('div');
                rWho.className = 'mini';
                rWho.style.cssText = 'font-weight: 700; color: ' + (isInstr ? '#F2B84B' : '#BBC7D8') + '; margin-bottom: 2px;';
                rWho.textContent = isInstr ? 'Faculty / Support Reply' : 'Your Follow-up';
                var rTxt = document.createElement('div');
                rTxt.className = 'mini';
                rTxt.style.cssText = 'color: #F4F7FC; white-space: pre-wrap;';
                rTxt.textContent = rep.content || '';
                rDiv.appendChild(rWho);
                rDiv.appendChild(rTxt);
                repWrap.appendChild(rDiv);
            });
        }
        threadBox.appendChild(repWrap);

        if (dStatus !== 'resolved') {
            var resBtn = document.createElement('button');
            resBtn.type = 'button';
            resBtn.className = 'btn sm primary cnm-btn-student-resolve';
            resBtn.setAttribute('data-doubt-id', String(dId));
            resBtn.textContent = 'Mark Resolved';
            threadBox.appendChild(resBtn);
        }
        card.appendChild(threadBox);

        if (!existing) {
            list.prepend(card);
        }
        if (typeof window.cnmRenderMath === 'function') {
            window.cnmRenderMath(card);
        }
    }
    window.__cnmUpsertMainColumnDoubtCard = upsertMainColumnDoubtCard;

    function upsertDrawerDoubtCard(d) {
        if (!d || !d.id) return;
        var list = document.getElementById('cnm-drawer-doubts-list');
        if (!list) return;
        var dId = parseInt(d.id, 10);
        var dTs = parseInt(d.timestamp_seconds !== undefined ? d.timestamp_seconds : (d.video_timestamp_seconds || 0), 10) || 0;
        var dRefType = String(d.reference_type || 'video_moment');
        var dSourceId = String(d.source_id || ('t_' + dTs));
        var dSourceTitle = String(d.source_title || '');
        var dStatus = String(d.status || 'open').toLowerCase();
        var dReplies = Array.isArray(d.replies) ? d.replies : [];

        var statusBadgeText = 'Submitted · Awaiting reply';
        if (dStatus === 'answered') {
            statusBadgeText = 'Reply available';
        } else if (dStatus === 'resolved') {
            statusBadgeText = 'Resolved by student';
        }

        var sourceOpenLabel = '▶ ' + formatTime(dTs);
        if (dRefType === 'concept_visual') {
            sourceOpenLabel = 'Open Visual';
        } else if (dRefType === 'formula_resource') {
            sourceOpenLabel = 'Open Formula';
        } else if (dRefType === 'handbook_section') {
            sourceOpenLabel = 'Open Section';
        }

        var existing = list.querySelector('.cnm-drawer-doubt-card[data-doubt-id="' + dId + '"]');
        var card = existing || document.createElement('div');
        card.className = 'cnm-drawer-doubt-card';
        card.setAttribute('data-doubt-id', String(dId));
        card.setAttribute('data-status', dStatus);
        card.setAttribute('data-reference-type', dRefType);
        card.setAttribute('data-source-id', dSourceId);
        card.setAttribute('data-timestamp', String(dTs));
        card.style.cssText = 'background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 12px;';
        card.innerHTML = '';

        var topRow = document.createElement('div');
        topRow.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 6px;';
        var stTag = document.createElement('span');
        stTag.className = 'tag cnm-drawer-doubt-status-tag' + (dStatus === 'answered' ? ' gold' : '');
        stTag.setAttribute('data-status', dStatus);
        stTag.textContent = statusBadgeText;

        var openSrcBtn = document.createElement('button');
        openSrcBtn.type = 'button';
        openSrcBtn.className = 'btn sm cnm-drawer-open-ref-btn cnm-drawer-seek-btn';
        openSrcBtn.setAttribute('data-reference-type', dRefType);
        openSrcBtn.setAttribute('data-source-id', dSourceId);
        openSrcBtn.setAttribute('data-timestamp', String(dTs));
        openSrcBtn.style.color = '#F2B84B';
        openSrcBtn.textContent = sourceOpenLabel;

        topRow.appendChild(stTag);
        topRow.appendChild(openSrcBtn);
        card.appendChild(topRow);

        var titleStrong = document.createElement('strong');
        titleStrong.style.cssText = 'display: block; color: #F4F7FC; font-size: 15px; margin-bottom: 4px;';
        titleStrong.textContent = d.title || '';
        card.appendChild(titleStrong);

        if (dSourceTitle) {
            var ctxDiv = document.createElement('div');
            ctxDiv.className = 'mini';
            ctxDiv.style.cssText = 'color: #9FB0C7; font-size: 12px; margin-bottom: 4px;';
            ctxDiv.textContent = 'Context: ' + dSourceTitle;
            card.appendChild(ctxDiv);
        }

        var bodyP = document.createElement('p');
        bodyP.className = 'mini';
        bodyP.style.cssText = 'margin: 0 0 8px 0; color: #BBC7D8; font-size: 14px; white-space: pre-wrap;';
        bodyP.textContent = d.content || '';
        card.appendChild(bodyP);

        var threadDiv = document.createElement('div');
        threadDiv.className = 'cnm-drawer-doubt-thread';
        threadDiv.setAttribute('data-doubt-id', String(dId));
        threadDiv.style.cssText = 'border-top: 1px solid #2B3B52; padding-top: 8px; margin-top: 8px; margin-bottom: 8px; display: flex; flex-direction: column; gap: 8px;';
        if (!dReplies.length) {
            var emptyRep = document.createElement('div');
            emptyRep.className = 'mini cnm-drawer-thread-empty';
            emptyRep.style.cssText = 'color: #9FB0C7; font-size: 13px;';
            emptyRep.textContent = 'No replies yet. Your question is in the faculty queue.';
            threadDiv.appendChild(emptyRep);
        } else {
            dReplies.forEach(function(rep) {
                var isInstr = Boolean(rep.is_instructor_reply && String(rep.is_instructor_reply) !== '0');
                var repCard = document.createElement('div');
                repCard.className = 'cnm-drawer-reply-item';
                repCard.setAttribute('data-is-instructor', isInstr ? '1' : '0');
                repCard.style.cssText = 'background: ' + (isInstr ? 'rgba(242, 184, 75, 0.08)' : '#111A2B') + '; border: 1px solid ' + (isInstr ? 'rgba(242, 184, 75, 0.35)' : '#2B3B52') + '; border-radius: 6px; padding: 8px 10px;';
                var whoDiv = document.createElement('div');
                whoDiv.className = 'mini';
                whoDiv.style.cssText = 'font-weight: 700; color: ' + (isInstr ? '#F2B84B' : '#BBC7D8') + '; font-size: 12px; margin-bottom: 2px;';
                whoDiv.textContent = isInstr ? 'Faculty / Academic Support Reply' : 'Your Follow-up';
                var txtDiv = document.createElement('div');
                txtDiv.className = 'mini';
                txtDiv.style.cssText = 'color: #F4F7FC; font-size: 14px; white-space: pre-wrap;';
                txtDiv.textContent = rep.content || '';
                repCard.appendChild(whoDiv);
                repCard.appendChild(txtDiv);
                threadDiv.appendChild(repCard);
            });
        }
        card.appendChild(threadDiv);

        var actionsRow = document.createElement('div');
        actionsRow.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap;';
        var followBtn = document.createElement('button');
        followBtn.type = 'button';
        followBtn.className = 'btn sm cnm-drawer-toggle-followup-btn';
        followBtn.setAttribute('data-doubt-id', String(dId));
        followBtn.textContent = 'Ask follow-up';
        actionsRow.appendChild(followBtn);

        var rightCol = document.createElement('div');
        rightCol.style.cssText = 'display: flex; gap: 6px; flex-wrap: wrap;';
        if (dStatus !== 'resolved') {
            var resBtn = document.createElement('button');
            resBtn.type = 'button';
            resBtn.className = 'btn sm cnm-drawer-resolve-doubt-btn';
            resBtn.setAttribute('data-doubt-id', String(dId));
            resBtn.textContent = '✓ Mark resolved';
            rightCol.appendChild(resBtn);
        } else {
            var reopBtn = document.createElement('button');
            reopBtn.type = 'button';
            reopBtn.className = 'btn sm cnm-drawer-reopen-doubt-btn';
            reopBtn.setAttribute('data-doubt-id', String(dId));
            reopBtn.textContent = '↻ Reopen';
            rightCol.appendChild(reopBtn);
        }
        actionsRow.appendChild(rightCol);
        card.appendChild(actionsRow);

        var followBox = document.createElement('div');
        followBox.className = 'cnm-drawer-followup-box';
        followBox.setAttribute('data-doubt-id', String(dId));
        followBox.style.cssText = 'display: none; flex-direction: column; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px solid #2B3B52;';
        var fLbl = document.createElement('label');
        fLbl.className = 'mini';
        fLbl.style.cssText = 'color: #BBC7D8; font-size: 13px;';
        fLbl.textContent = 'Follow-up in this thread';
        var fInp = document.createElement('textarea');
        fInp.className = 'cnm-drawer-followup-input';
        fInp.rows = 2;
        fInp.placeholder = 'Add a follow-up question or clarification...';
        var fBtns = document.createElement('div');
        fBtns.style.cssText = 'display: flex; justify-content: flex-end; gap: 6px; flex-wrap: wrap;';
        var fCancel = document.createElement('button');
        fCancel.type = 'button';
        fCancel.className = 'btn sm cnm-drawer-cancel-followup-btn';
        fCancel.setAttribute('data-doubt-id', String(dId));
        fCancel.textContent = 'Cancel';
        var fSend = document.createElement('button');
        fSend.type = 'button';
        fSend.className = 'btn sm primary cnm-drawer-send-followup-btn';
        fSend.setAttribute('data-doubt-id', String(dId));
        fSend.textContent = 'Send follow-up';
        fBtns.appendChild(fCancel);
        fBtns.appendChild(fSend);
        followBox.appendChild(fLbl);
        followBox.appendChild(fInp);
        followBox.appendChild(fBtns);
        card.appendChild(followBox);

        if (!existing) {
            list.prepend(card);
        }
        syncSavedDoubtsCounts();
    }
    window.__cnmUpsertDrawerDoubtCard = upsertDrawerDoubtCard;

    function executeDrawerDoubtSubmission(submissionPayload) {
        if (isSubmittingDoubt) return Promise.resolve();
        isSubmittingDoubt = true;
        if (btnConfirmSubmitDoubt) {
            btnConfirmSubmitDoubt.disabled = true;
            btnConfirmSubmitDoubt.textContent = 'Submitting...';
        }
        var retryUncertainBtn = document.getElementById('cnm-btn-retry-uncertain-submission');
        if (retryUncertainBtn) retryUncertainBtn.disabled = true;

        // Preserve any existing unresolved uncertainSubmission unless this is the same operation
        // or no unresolved operation was pending.
        if (!uncertainSubmission || !uncertainSubmission.action_id || uncertainSubmission.action_id === submissionPayload.action_id) {
            uncertainSubmission = {
                action_id: submissionPayload.action_id,
                draft_uid: submissionPayload.draft_uid,
                reference_type: submissionPayload.reference_type,
                source_id: submissionPayload.source_id,
                source_title: submissionPayload.source_title,
                source_context: submissionPayload.source_context,
                timestamp_seconds: submissionPayload.timestamp_seconds,
                title: submissionPayload.title,
                context_note: submissionPayload.context_note,
                content: submissionPayload.content,
                reconcileState: 'in_flight',
                badgeText: 'In flight',
                hidden_banner: false,
                statusMessage: 'Submitting question...'
            };
            safeWriteRecoveryStorage('uncertain', uncertainSubmission);
        }

        return fetch('/wp-json/cnm-dashboard/v1/courses/doubts/submit', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({
                action_id: submissionPayload.action_id,
                draft_uid: submissionPayload.draft_uid,
                student_id: studentId,
                course_id: parseInt(<?php echo (int)($lesson['course_id'] ?? 0); ?>, 10),
                lesson_id: lessonId,
                reference_type: submissionPayload.reference_type,
                source_id: submissionPayload.source_id,
                source_title: submissionPayload.source_title,
                source_context: submissionPayload.source_context,
                video_timestamp_seconds: submissionPayload.timestamp_seconds,
                title: submissionPayload.title,
                content: submissionPayload.content,
                context_note: submissionPayload.context_note
            })
        })
        .then(function(res) {
            if (window.__cnmSimulateLostSubmissionResponse) {
                window.__cnmSimulateLostSubmissionResponse = false;
                throw new Error('Simulated lost submission response after server commit');
            }
            return res.text().then(function(rawText) {
                var parsed = {};
                var parseValid = false;
                try {
                    parsed = JSON.parse(rawText);
                    parseValid = Boolean(parsed && typeof parsed === 'object');
                } catch (e) {
                    parseValid = false;
                }
                return { ok: res.ok, status: res.status, parseValid: parseValid, data: parsed };
            });
        })
        .then(function(r) {
            isSubmittingDoubt = false;
            if (btnConfirmSubmitDoubt) {
                btnConfirmSubmitDoubt.disabled = false;
                btnConfirmSubmitDoubt.textContent = 'Submit question';
            }
            if (retryUncertainBtn) retryUncertainBtn.disabled = false;

            if (r.ok && r.parseValid && r.data && r.data.success) {
                if (uncertainSubmission && uncertainSubmission.action_id === submissionPayload.action_id) {
                    uncertainSubmission = null;
                    safeRemoveRecoveryStorage('uncertain');
                }
                renderUncertainSubmissionBox();

                if (submissionPayload.draft_uid) {
                    safeRemoveRecoveryStorage('draft_' + submissionPayload.draft_uid);
                    var drCard = document.querySelector('.cnm-drawer-draft-card[data-draft-uid="' + submissionPayload.draft_uid.replace(/"/g, '\\"') + '"]');
                    if (drCard) drCard.remove();
                }

                var dbt = r.data.doubt || {
                    id: r.data.doubt_id || 0,
                    title: submissionPayload.title,
                    content: submissionPayload.content,
                    context_note: submissionPayload.context_note,
                    reference_type: submissionPayload.reference_type,
                    source_id: submissionPayload.source_id,
                    source_title: submissionPayload.source_title,
                    timestamp_seconds: submissionPayload.timestamp_seconds,
                    status: 'open',
                    replies: []
                };
                upsertDrawerDoubtCard(dbt);
                upsertMainColumnDoubtCard(dbt);

                // Only clear the composer if the user has not forked it into a new draft
                if (activeComposerDraft.draft_uid === submissionPayload.draft_uid) {
                    isComposerDirty = false;
                    closeDrawerDoubtComposer(true);
                }
                syncSavedDoubtsCounts();
                return r;
            }

            if (previewBox) previewBox.style.display = 'none';
            if (composerFieldsWrap) composerFieldsWrap.style.display = 'block';
            if (composerActionsWrap) composerActionsWrap.style.display = 'flex';

            var copyStr = submissionPayload.title + (submissionPayload.context_note ? ('\n\nContext: ' + submissionPayload.context_note) : '');
            if (r.status === 401) {
                if (uncertainSubmission) {
                    uncertainSubmission.reconcileState = 'session_expired';
                    uncertainSubmission.badgeText = 'Session expired';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = 'Session expired — Your question and operation ID are preserved below. Sign in again to verify or retry submission.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                }
                setComposerError('Your login session expired. Your question and operation ID remain preserved.');
                showDrawerRecoveryBanner(
                    'Session expired before confirmation',
                    'Your login session expired. Your question and pending operation ID are preserved below; copy your text before signing in again.',
                    true,
                    copyStr
                );
                return r;
            }
            if (r.status === 403 || r.status === 404) {
                var isUnpub = (r.status === 404 || (r.data && r.data.error === 'unpublished'));
                if (uncertainSubmission) {
                    uncertainSubmission.reconcileState = isUnpub ? 'unpublished' : 'access_removed';
                    uncertainSubmission.badgeText = isUnpub ? 'Lesson unpublished' : 'Access removed';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = ((r.data && r.data.message) || 'Course access or lesson publication status changed.') + ' Your pending submission and operation ID remain preserved.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                }
                setComposerError((r.data && r.data.message) || 'Course access or lesson publication status changed. Your text and operation ID remain preserved.');
                showDrawerRecoveryBanner(
                    isUnpub ? 'Lesson unpublished' : 'Access removed',
                    (r.data && r.data.message) || 'This question could not be confirmed because access or publication status changed. Your text and operation ID remain preserved below.',
                    true,
                    copyStr
                );
                return r;
            }
            if (r.status === 409) {
                var conflictMsg = (r.data && (r.data.message || r.data.error)) || 'Submission conflict detected.';
                if (uncertainSubmission) {
                    uncertainSubmission.reconcileState = 'conflict';
                    uncertainSubmission.badgeText = 'Conflict';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = conflictMsg + ' Your pending operation record remains preserved.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                }
                setComposerError(conflictMsg);
                return r;
            }

            var errMsg = (r.parseValid && r.data && (r.data.message || r.data.error))
                ? String(r.data.message || r.data.error)
                : ('Unable to submit your question right now (HTTP ' + r.status + '). Your text is preserved.');
            setComposerError(errMsg);
            if (uncertainSubmission) {
                uncertainSubmission.reconcileState = 'server_error';
                uncertainSubmission.badgeText = 'Submission failed';
                uncertainSubmission.hidden_banner = false;
                uncertainSubmission.statusMessage = errMsg + ' Your original submission payload and operation ID remain preserved below.';
                safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                renderUncertainSubmissionBox();
            }
            return r;
        })
        .catch(function() {
            isSubmittingDoubt = false;
            if (btnConfirmSubmitDoubt) {
                btnConfirmSubmitDoubt.disabled = false;
                btnConfirmSubmitDoubt.textContent = 'Submit question';
            }
            if (retryUncertainBtn) retryUncertainBtn.disabled = false;

            if (uncertainSubmission) {
                uncertainSubmission.reconcileState = 'network_interrupted';
                uncertainSubmission.badgeText = 'Checking';
                uncertainSubmission.hidden_banner = false;
                uncertainSubmission.statusMessage = 'Connection closed before confirmation arrived. Your original submitted question and operation ID are preserved below.';
                safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                renderUncertainSubmissionBox();
            }
            if (previewBox) previewBox.style.display = 'none';
            if (composerFieldsWrap) composerFieldsWrap.style.display = 'block';
            if (composerActionsWrap) composerActionsWrap.style.display = 'flex';
        });
    }

    if (btnConfirmSubmitDoubt) {
        btnConfirmSubmitDoubt.addEventListener('click', function() {
            var qVal = composerTitleInput ? composerTitleInput.value.trim() : '';
            var nVal = composerNoteInput ? composerNoteInput.value.trim() : '';
            if (!qVal) return;

            if (!activeComposerDraft.action_id) {
                activeComposerDraft.action_id = 's3_dbt_' + lessonId + '_' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
            }
            if (!activeComposerDraft.draft_uid) {
                activeComposerDraft.draft_uid = 'dr_' + lessonId + '_' + studentId + '_' + Date.now();
            }
            var fullContent = nVal ? (qVal + '\n\nContext: ' + nVal) : qVal;

            executeDrawerDoubtSubmission({
                action_id: activeComposerDraft.action_id,
                draft_uid: activeComposerDraft.draft_uid,
                reference_type: activeComposerDraft.reference_type || 'video_moment',
                source_id: activeComposerDraft.source_id || ('t_' + (activeComposerDraft.timestamp_seconds || 0)),
                source_title: activeComposerDraft.source_title || '',
                source_context: activeComposerDraft.source_context || '',
                timestamp_seconds: activeComposerDraft.timestamp_seconds || 0,
                title: qVal,
                context_note: nVal,
                content: fullContent
            });
        });
    }

    var btnReconcileSub = document.getElementById('cnm-btn-reconcile-submission');
    var btnRetryUncertainSub = document.getElementById('cnm-btn-retry-uncertain-submission');
    var btnDismissUncertainSub = document.getElementById('cnm-btn-dismiss-uncertain-submission');
    var btnRestoreUncertainSub = document.getElementById('cnm-btn-restore-uncertain-submission');
    var btnAbandonUncertainSub = document.getElementById('cnm-btn-abandon-uncertain-submission');

    if (btnReconcileSub) {
        btnReconcileSub.addEventListener('click', function() {
            if (!uncertainSubmission || !uncertainSubmission.action_id) return;
            btnReconcileSub.disabled = true;
            btnReconcileSub.textContent = 'Checking...';

            fetch('/wp-json/cnm-dashboard/v1/courses/doubts/reconcile', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    action_id: uncertainSubmission.action_id,
                    draft_uid: uncertainSubmission.draft_uid || '',
                    lesson_id: lessonId
                })
            })
            .then(function(res) {
                return res.text().then(function(rawText) {
                    var parsed = null;
                    var parseValid = false;
                    try {
                        parsed = JSON.parse(rawText);
                        parseValid = Boolean(parsed && typeof parsed === 'object');
                    } catch (e) {
                        parseValid = false;
                    }
                    return {
                        ok: res.ok,
                        status: res.status,
                        parseValid: parseValid,
                        data: parsed
                    };
                });
            })
            .then(function(r) {
                btnReconcileSub.disabled = false;
                btnReconcileSub.textContent = 'Check submission status';
                if (!uncertainSubmission) return;

                var d = r.data;

                // 1. Invalid / malformed JSON on any status
                if (!r.parseValid || !d) {
                    uncertainSubmission.reconcileState = 'invalid_response';
                    uncertainSubmission.badgeText = 'Status check failed';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = 'Status check failed — The server returned an unreadable response. Your pending submission and operation ID remain preserved.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                    return;
                }

                // 2. HTTP 200 committed
                if (r.status === 200 && d.success === true && d.reconciled && d.status === 'committed' && d.doubt) {
                    var committedOriginalUid = uncertainSubmission.draft_uid;
                    uncertainSubmission = null;
                    safeRemoveRecoveryStorage('uncertain');
                    renderUncertainSubmissionBox();

                    if (committedOriginalUid) {
                        safeRemoveRecoveryStorage('draft_' + committedOriginalUid);
                        var drCard = document.querySelector('.cnm-drawer-draft-card[data-draft-uid="' + committedOriginalUid.replace(/"/g, '\\"') + '"]');
                        if (drCard) drCard.remove();
                    }
                    upsertDrawerDoubtCard(d.doubt);
                    upsertMainColumnDoubtCard(d.doubt);
                    if (activeComposerDraft.draft_uid === committedOriginalUid) {
                        isComposerDirty = false;
                        closeDrawerDoubtComposer(true);
                    }
                    syncSavedDoubtsCounts();
                    return;
                }

                // 3. HTTP 200 authoritative not_found
                if (r.status === 200 && d.success === true && d.status === 'not_found') {
                    uncertainSubmission.reconcileState = 'not_found';
                    uncertainSubmission.badgeText = 'Not yet received';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = 'Confirmed not yet received by server — Click "Retry original submission" to resend the preserved original payload with the same operation ID, or "Abandon & start new" to discard this retry.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                    return;
                }

                // 4. HTTP 401 Session expired
                if (r.status === 401) {
                    uncertainSubmission.reconcileState = 'session_expired';
                    uncertainSubmission.badgeText = 'Session expired';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = 'Session expired — Please sign in again to verify whether your question was received. Your pending submission and operation ID remain preserved.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                    return;
                }

                // 5. HTTP 403 Access removed or lesson unpublished
                if (r.status === 403) {
                    var isUnpub = (d.error === 'unpublished' || d.state === 'unpublished');
                    uncertainSubmission.reconcileState = isUnpub ? 'unpublished' : 'access_removed';
                    uncertainSubmission.badgeText = isUnpub ? 'Lesson unpublished' : 'Access removed';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = (d.message || (isUnpub ? 'This lesson is no longer published.' : 'Course access is no longer active.')) + ' Could not verify submission status; your pending submission and operation ID remain preserved.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                    return;
                }

                // 6. HTTP 409 Conflict (e.g. lesson mismatch or operation mismatch)
                if (r.status === 409) {
                    uncertainSubmission.reconcileState = 'conflict';
                    uncertainSubmission.badgeText = 'Conflict';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = (d.message || d.error || 'Operation conflict detected during status check.') + ' Your pending submission record remains preserved.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                    return;
                }

                // 7. HTTP 500+ or any other non-200 failure
                uncertainSubmission.reconcileState = 'server_error';
                uncertainSubmission.badgeText = 'Status check failed';
                uncertainSubmission.hidden_banner = false;
                uncertainSubmission.statusMessage = (d.message || 'Status check failed due to a server error.') + ' Could not verify whether the server received your question; your pending submission and operation ID remain preserved.';
                safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                renderUncertainSubmissionBox();
            })
            .catch(function() {
                btnReconcileSub.disabled = false;
                btnReconcileSub.textContent = 'Check submission status';
                if (uncertainSubmission) {
                    uncertainSubmission.reconcileState = 'network_error';
                    uncertainSubmission.badgeText = 'Status check failed';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = 'Could not reach server to check status. Your original submission and operation ID remain preserved.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                }
            });
        });
    }

    if (btnRetryUncertainSub) {
        btnRetryUncertainSub.addEventListener('click', function() {
            if (!uncertainSubmission || !uncertainSubmission.action_id) return;
            // Always resend the immutable original payload and original action_id from uncertainSubmission,
            // never any later edits in the composer!
            executeDrawerDoubtSubmission({
                action_id: uncertainSubmission.action_id,
                draft_uid: uncertainSubmission.draft_uid,
                reference_type: uncertainSubmission.reference_type,
                source_id: uncertainSubmission.source_id,
                source_title: uncertainSubmission.source_title,
                source_context: uncertainSubmission.source_context,
                timestamp_seconds: uncertainSubmission.timestamp_seconds,
                title: uncertainSubmission.title,
                context_note: uncertainSubmission.context_note,
                content: uncertainSubmission.content
            });
        });
    }

    if (btnDismissUncertainSub) {
        btnDismissUncertainSub.addEventListener('click', function() {
            if (!uncertainSubmission || !uncertainSubmission.action_id) return;
            // Hiding the notice preserves action_id and original payload in recovery storage,
            // shows the compact recovery bar, and restores the pending state on reload.
            uncertainSubmission.hidden_banner = true;
            safeWriteRecoveryStorage('uncertain', uncertainSubmission);
            renderUncertainSubmissionBox();
        });
    }

    if (btnRestoreUncertainSub) {
        btnRestoreUncertainSub.addEventListener('click', function() {
            if (!uncertainSubmission || !uncertainSubmission.action_id) return;
            uncertainSubmission.hidden_banner = false;
            safeWriteRecoveryStorage('uncertain', uncertainSubmission);
            renderUncertainSubmissionBox();
        });
    }

    if (btnAbandonUncertainSub) {
        btnAbandonUncertainSub.addEventListener('click', function() {
            if (!uncertainSubmission) return;
            var abandonedDraftUid = uncertainSubmission.draft_uid;
            uncertainSubmission = null;
            safeRemoveRecoveryStorage('uncertain');
            renderUncertainSubmissionBox();
            if (activeComposerDraft.draft_uid === abandonedDraftUid) {
                activeComposerDraft.action_id = 's3_dbt_' + lessonId + '_' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
                activeComposerDraft.draft_uid = 'dr_' + lessonId + '_' + studentId + '_' + Date.now();
            }
        });
    }

    // Delegated actions for Formula cards, Saved Moments, Private Drafts, and Doubt Threads
    document.addEventListener('click', function(e) {
        // Formula card Save & Ask buttons
        var saveFBtn = e.target.closest('.cnm-btn-save-formula');
        if (saveFBtn) {
            var fId = saveFBtn.getAttribute('data-formula-id') || 'formula_0';
            var fName = saveFBtn.getAttribute('data-formula-name') || 'Formula';
            var fExpr = saveFBtn.getAttribute('data-formula-expr') || '';
            var tsF = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
            saveLessonReference({
                reference_type: 'formula_resource',
                source_id: fId,
                source_title: fName,
                source_context: fExpr,
                title: 'Formula: ' + fName,
                timestamp_seconds: tsF
            }, saveFBtn, '✓ Formula saved', 'Save formula');
            return;
        }

        var askFBtn = e.target.closest('.cnm-btn-ask-formula');
        if (askFBtn) {
            var afId = askFBtn.getAttribute('data-formula-id') || 'formula_0';
            var afName = askFBtn.getAttribute('data-formula-name') || 'Formula';
            var afExpr = askFBtn.getAttribute('data-formula-expr') || '';
            var tsAF = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
            openDrawerDoubtComposer({
                reference_type: 'formula_resource',
                source_id: afId,
                source_title: 'Formula: ' + afName,
                source_context: afExpr,
                timestamp_seconds: tsAF,
                triggerEl: askFBtn
            });
            return;
        }

        // Open saved reference or doubt source target
        var openRefBtn = e.target.closest('.cnm-drawer-open-ref-btn, .cnm-drawer-seek-btn');
        if (openRefBtn) {
            if (openRefBtn.disabled || openRefBtn.getAttribute('aria-disabled') === 'true') return;
            var rType = openRefBtn.getAttribute('data-reference-type') || 'video_moment';
            var sId = openRefBtn.getAttribute('data-source-id') || '';
            var sTs = parseInt(openRefBtn.getAttribute('data-timestamp') || '0', 10) || 0;
            openSavedReferenceTarget(rType, sId, sTs);
            return;
        }

        // Ask doubt from a saved reference card inside Drawer
        var askRefBtn = e.target.closest('.cnm-drawer-ask-ref-btn');
        if (askRefBtn) {
            openDrawerDoubtComposer({
                reference_type: askRefBtn.getAttribute('data-reference-type') || 'video_moment',
                source_id: askRefBtn.getAttribute('data-source-id') || 't_0',
                source_title: askRefBtn.getAttribute('data-source-title') || '',
                source_context: askRefBtn.getAttribute('data-source-context') || '',
                timestamp_seconds: parseInt(askRefBtn.getAttribute('data-timestamp') || '0', 10) || 0,
                triggerEl: askRefBtn,
                forceLoadDraft: !isComposerDirty
            });
            return;
        }

        // Inline personal bookmark label edit / cancel / save
        var editLblBtn = e.target.closest('.cnm-drawer-edit-label-btn');
        if (editLblBtn) {
            var card = editLblBtn.closest('.cnm-drawer-moment-card');
            if (card) {
                var ed = card.querySelector('.cnm-drawer-label-editor');
                if (ed) {
                    var openNow = (ed.style.display !== 'flex');
                    ed.style.display = openNow ? 'flex' : 'none';
                    if (openNow) {
                        var inp = ed.querySelector('.cnm-drawer-label-input');
                        if (inp) inp.focus();
                    }
                }
            }
            return;
        }

        var cancelLblBtn = e.target.closest('.cnm-drawer-cancel-label-btn');
        if (cancelLblBtn) {
            var cCard = cancelLblBtn.closest('.cnm-drawer-moment-card');
            if (cCard) {
                var cEd = cCard.querySelector('.cnm-drawer-label-editor');
                if (cEd) cEd.style.display = 'none';
            }
            return;
        }

        var saveLblBtn = e.target.closest('.cnm-drawer-save-label-btn');
        if (saveLblBtn) {
            var bmId = parseInt(saveLblBtn.getAttribute('data-bookmark-id') || '0', 10);
            var mCard = saveLblBtn.closest('.cnm-drawer-moment-card');
            var inp2 = mCard ? mCard.querySelector('.cnm-drawer-label-input') : null;
            var newTitle = inp2 ? inp2.value.trim() : '';
            if (!bmId || !newTitle) return;
            saveLblBtn.disabled = true;
            saveLblBtn.textContent = 'Saving...';
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/bookmarks/' + bmId, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ title: newTitle })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                saveLblBtn.disabled = false;
                saveLblBtn.textContent = 'Save label';
                if (d && d.success && d.bookmark) {
                    upsertDrawerMomentCard(d.bookmark);
                    var chipTitle = document.querySelector('.cnm-moment-chip[data-bookmark-id="' + bmId + '"] .cnm-moment-title');
                    if (chipTitle) chipTitle.textContent = d.bookmark.title;
                    showSavedStatusMessage('✓ Personal label updated.', false);
                }
            })
            .catch(function() {
                saveLblBtn.disabled = false;
                saveLblBtn.textContent = 'Save label';
                showSavedStatusMessage('Could not update label. Please retry.', true);
            });
            return;
        }

        // Request / cancel / confirm bookmark removal
        var reqDelBmBtn = e.target.closest('.cnm-drawer-request-delete-bm-btn');
        if (reqDelBmBtn) {
            var dCard0 = reqDelBmBtn.closest('.cnm-drawer-moment-card');
            if (dCard0) {
                var confBox = dCard0.querySelector('.cnm-drawer-delete-confirm');
                if (confBox) confBox.style.display = 'flex';
            }
            return;
        }

        var cancelDelBmBtn = e.target.closest('.cnm-drawer-cancel-delete-bm-btn');
        if (cancelDelBmBtn) {
            var dCard1 = cancelDelBmBtn.closest('.cnm-drawer-moment-card');
            if (dCard1) {
                var confBox1 = dCard1.querySelector('.cnm-drawer-delete-confirm');
                if (confBox1) confBox1.style.display = 'none';
            }
            return;
        }

        var confirmDelBmBtn = e.target.closest('.cnm-drawer-confirm-delete-bm-btn');
        if (confirmDelBmBtn) {
            var delBmId = parseInt(confirmDelBmBtn.getAttribute('data-bookmark-id') || '0', 10);
            var delCard = confirmDelBmBtn.closest('.cnm-drawer-moment-card');
            if (!delBmId) return;
            confirmDelBmBtn.disabled = true;
            confirmDelBmBtn.textContent = 'Removing...';
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/bookmarks/' + delBmId, {
                method: 'DELETE',
                headers: { 'X-WP-Nonce': restNonce }
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                if (d && d.success) {
                    if (delCard) delCard.remove();
                    var chip = document.querySelector('.cnm-moment-chip[data-bookmark-id="' + delBmId + '"]');
                    if (chip) chip.remove();
                    syncSavedDoubtsCounts();
                    showSavedStatusMessage('✓ Saved reference removed.', false);
                } else {
                    confirmDelBmBtn.disabled = false;
                    confirmDelBmBtn.textContent = 'Confirm remove';
                    showSavedStatusMessage('Could not remove reference.', true);
                }
            })
            .catch(function() {
                confirmDelBmBtn.disabled = false;
                confirmDelBmBtn.textContent = 'Confirm remove';
                showSavedStatusMessage('Network error while removing reference.', true);
            });
            return;
        }

        // Resume or delete a saved private draft
        var resumeDraftBtn = e.target.closest('.cnm-btn-resume-draft');
        if (resumeDraftBtn) {
            var drCardEl = resumeDraftBtn.closest('.cnm-drawer-draft-card');
            if (!drCardEl) return;
            openDrawerDoubtComposer({
                draft_uid: drCardEl.getAttribute('data-draft-uid') || '',
                reference_type: drCardEl.getAttribute('data-reference-type') || 'video_moment',
                source_id: drCardEl.getAttribute('data-source-id') || 't_0',
                source_title: drCardEl.getAttribute('data-source-title') || '',
                source_context: drCardEl.getAttribute('data-source-context') || '',
                timestamp_seconds: parseInt(drCardEl.getAttribute('data-timestamp') || '0', 10) || 0,
                title: drCardEl.getAttribute('data-title') || '',
                context_note: drCardEl.getAttribute('data-context-note') || '',
                forceLoadDraft: true
            });
            return;
        }

        var delDraftBtn = e.target.closest('.cnm-btn-delete-draft');
        if (delDraftBtn) {
            var delUid = delDraftBtn.getAttribute('data-draft-uid') || '';
            var delDrCard = delDraftBtn.closest('.cnm-drawer-draft-card');
            if (!delUid) return;
            delDraftBtn.disabled = true;
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/doubt-drafts/' + encodeURIComponent(delUid), {
                method: 'DELETE',
                headers: { 'X-WP-Nonce': restNonce }
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                if (d && d.success) {
                    safeRemoveRecoveryStorage('draft_' + delUid);
                    if (delDrCard) delDrCard.remove();
                    if (activeComposerDraft.draft_uid === delUid) {
                        closeDrawerDoubtComposer(true);
                    }
                    syncSavedDoubtsCounts();
                } else {
                    delDraftBtn.disabled = false;
                }
            })
            .catch(function() {
                delDraftBtn.disabled = false;
            });
            return;
        }

        // Main-column thread toggle & Open in Drawer
        var toggleMainThreadBtn = e.target.closest('.cnm-btn-toggle-student-thread');
        if (toggleMainThreadBtn) {
            var tDoubtId = toggleMainThreadBtn.getAttribute('data-doubt-id') || '';
            var tBox = document.getElementById('student-thread-' + tDoubtId);
            if (tBox) {
                tBox.style.display = (tBox.style.display === 'none' || !tBox.style.display) ? 'block' : 'none';
            }
            return;
        }

        var openDoubtInDrawerBtn = e.target.closest('.cnm-btn-open-doubt-in-drawer');
        if (openDoubtInDrawerBtn) {
            openReconnectDrawer('doubts', openDoubtInDrawerBtn);
            return;
        }

        // Follow-up in Drawer doubt thread
        var toggleFollowBtn = e.target.closest('.cnm-drawer-toggle-followup-btn');
        if (toggleFollowBtn) {
            var fCard = toggleFollowBtn.closest('.cnm-drawer-doubt-card');
            if (fCard) {
                var fBox = fCard.querySelector('.cnm-drawer-followup-box');
                if (fBox) {
                    var showF = (fBox.style.display !== 'flex');
                    fBox.style.display = showF ? 'flex' : 'none';
                    if (showF) {
                        var fInput = fBox.querySelector('.cnm-drawer-followup-input');
                        if (fInput) fInput.focus();
                    }
                }
            }
            return;
        }

        var cancelFollowBtn = e.target.closest('.cnm-drawer-cancel-followup-btn');
        if (cancelFollowBtn) {
            var fcCard = cancelFollowBtn.closest('.cnm-drawer-doubt-card');
            if (fcCard) {
                var fcBox = fcCard.querySelector('.cnm-drawer-followup-box');
                if (fcBox) fcBox.style.display = 'none';
            }
            return;
        }

        var sendFollowBtn = e.target.closest('.cnm-drawer-send-followup-btn');
        if (sendFollowBtn) {
            var fDoubtId = parseInt(sendFollowBtn.getAttribute('data-doubt-id') || '0', 10);
            var fsCard = sendFollowBtn.closest('.cnm-drawer-doubt-card');
            var fsInput = fsCard ? fsCard.querySelector('.cnm-drawer-followup-input') : null;
            var followText = fsInput ? fsInput.value.trim() : '';
            if (!fDoubtId || !followText) return;
            sendFollowBtn.disabled = true;
            sendFollowBtn.textContent = 'Sending...';
            fetch('/wp-json/cnm-dashboard/v1/courses/doubts/' + fDoubtId + '/reply', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    content: followText,
                    action_id: 'rep_dbt_' + fDoubtId + '_' + studentId + '_' + Date.now()
                })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                sendFollowBtn.disabled = false;
                sendFollowBtn.textContent = 'Send follow-up';
                if (d && d.success && d.doubt) {
                    upsertDrawerDoubtCard(d.doubt);
                    upsertMainColumnDoubtCard(d.doubt);
                }
            })
            .catch(function() {
                sendFollowBtn.disabled = false;
                sendFollowBtn.textContent = 'Send follow-up';
            });
            return;
        }

        // Student-controlled doubt resolution (both Drawer and Main Column)
        var resolveBtn = e.target.closest('.cnm-drawer-resolve-doubt-btn, .cnm-btn-student-resolve');
        if (resolveBtn) {
            var dId = parseInt(resolveBtn.getAttribute('data-doubt-id') || '0', 10);
            if (!dId) return;
            resolveBtn.disabled = true;
            resolveBtn.textContent = 'Resolving...';
            fetch('/wp-json/cnm-dashboard/v1/courses/doubts/' + dId + '/resolve', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ action_id: 'res_dbt_' + dId + '_' + studentId + '_' + Date.now() })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                resolveBtn.disabled = false;
                if (d && d.success) {
                    if (d.doubt) {
                        upsertDrawerDoubtCard(d.doubt);
                        upsertMainColumnDoubtCard(d.doubt);
                    } else {
                        var mainCard = document.getElementById('student-doubt-' + dId);
                        if (mainCard) {
                            var mainPill = mainCard.querySelector('.cnm-doubt-status-pill');
                            if (mainPill) { mainPill.textContent = 'RESOLVED'; mainPill.classList.remove('gold'); }
                        }
                        var drCard2 = document.querySelector('.cnm-drawer-doubt-card[data-doubt-id="' + dId + '"]');
                        if (drCard2) {
                            var drTag = drCard2.querySelector('.cnm-drawer-doubt-status-tag');
                            if (drTag) { drTag.textContent = 'Resolved by student'; drTag.classList.remove('gold'); }
                        }
                    }
                } else {
                    resolveBtn.textContent = '✓ Mark resolved';
                }
            })
            .catch(function() {
                resolveBtn.disabled = false;
                resolveBtn.textContent = '✓ Mark resolved';
            });
            return;
        }

        var reopenBtn = e.target.closest('.cnm-drawer-reopen-doubt-btn');
        if (reopenBtn) {
            var rId = parseInt(reopenBtn.getAttribute('data-doubt-id') || '0', 10);
            if (!rId) return;
            reopenBtn.disabled = true;
            reopenBtn.textContent = 'Reopening...';
            fetch('/wp-json/cnm-dashboard/v1/courses/doubts/' + rId + '/reopen', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ action_id: 'reop_dbt_' + rId + '_' + studentId + '_' + Date.now() })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                reopenBtn.disabled = false;
                if (d && d.success && d.doubt) {
                    upsertDrawerDoubtCard(d.doubt);
                    upsertMainColumnDoubtCard(d.doubt);
                } else {
                    reopenBtn.textContent = '↻ Reopen';
                }
            })
            .catch(function() {
                reopenBtn.disabled = false;
                reopenBtn.textContent = '↻ Reopen';
            });
            return;
        }
    });

    // Auto-open drawer if ?open_drawer=doubts or ?open_drawer=moments (or ?drawer=) is in URL
    try {
        var urlParams = new URLSearchParams(window.location.search);
        var drawerParam = urlParams.get('open_drawer') || urlParams.get('drawer');
        if (drawerParam === 'doubts' || drawerParam === 'moments') {
            openReconnectDrawer(drawerParam, btnOpenDrawer);
        }
        // Highlight and scroll to specific formula entry card if ?formula_id= is present
        var reqFormulaId = urlParams.get('formula_id');
        if (reqFormulaId && reqFormulaId !== 'formula_chart') {
            var frmTargetCard = document.getElementById('formula-card-' + reqFormulaId);
            if (frmTargetCard) {
                if (urlParams.get('tab') === 'formula-chart' && typeof switchLessonTab === 'function') {
                    switchLessonTab('formula-chart', false);
                }
                frmTargetCard.style.boxShadow = '0 0 0 2px rgba(242, 184, 75, 0.7)';
                setTimeout(function() {
                    try { frmTargetCard.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {}
                }, 80);
            }
        }
        // Highlight and scroll to recorded checkpoint question feedback if #checkpoint-q-{id} is present
        if (window.location.hash && /^#checkpoint-q-\d+$/.test(window.location.hash)) {
            var chkTargetCard = document.getElementById(window.location.hash.substring(1));
            if (chkTargetCard) {
                if (urlParams.get('tab') === 'checkpoint' && typeof switchLessonTab === 'function') {
                    switchLessonTab('checkpoint', false);
                }
                chkTargetCard.style.boxShadow = '0 0 0 2px rgba(242, 184, 75, 0.7)';
                setTimeout(function() {
                    try { chkTargetCard.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {}
                }, 80);
            }
        }
    } catch (e) {}

    // ------------------------------------------------------------------
    // RECONNECT v1 Slice 5B: Personal Concept Understanding Self-Report
    // ------------------------------------------------------------------
    (function initLessonUnderstandingControls() {
        var undCard = document.getElementById('cnm-lesson-understanding-card');
        if (!undCard) return;

        var badgeEl = document.getElementById('cnm-lesson-understanding-badge');
        var btnUnclear = document.getElementById('cnm-btn-mark-still-unclear');
        var btnClear = document.getElementById('cnm-btn-mark-clear-to-me');
        var feedbackEl = document.getElementById('cnm-lesson-understanding-feedback');
        var recoveryBox = document.getElementById('cnm-lesson-understanding-recovery');
        var errMsgEl = document.getElementById('cnm-lesson-understanding-error-msg');
        var btnRetryUnd = document.getElementById('cnm-btn-retry-understanding');
        var btnReconcileUnd = document.getElementById('cnm-btn-reconcile-understanding');

        var pendingUndStorageKey = 'cnm_pending_und_v1_' + String(studentId) + '_' + String(lessonId);
        var pendingUndOp = null;
        var inFlightUndOp = false;

        function applyConfirmedUnderstandingUI(confirmedState, statusNote) {
            var st = (confirmedState === 'still_unclear' || confirmedState === 'clear_to_me') ? confirmedState : '';
            undCard.setAttribute('data-understanding-state', st);
            if (badgeEl) {
                badgeEl.setAttribute('data-state', st);
                badgeEl.classList.toggle('gold', st === 'still_unclear');
                if (st === 'still_unclear') {
                    badgeEl.style.borderColor = '';
                    badgeEl.style.color = '';
                    badgeEl.textContent = 'Marked: Still unclear';
                } else if (st === 'clear_to_me') {
                    badgeEl.style.borderColor = 'rgba(16,185,129,0.5)';
                    badgeEl.style.color = '#34D399';
                    badgeEl.textContent = '✓ Marked: Clear to me';
                } else {
                    badgeEl.style.borderColor = '';
                    badgeEl.style.color = '';
                    badgeEl.textContent = 'Not marked yet';
                }
            }
            if (btnUnclear) {
                btnUnclear.classList.toggle('primary', st === 'still_unclear');
                btnUnclear.setAttribute('aria-pressed', st === 'still_unclear' ? 'true' : 'false');
            }
            if (btnClear) {
                btnClear.classList.toggle('primary', st === 'clear_to_me');
                btnClear.setAttribute('aria-pressed', st === 'clear_to_me' ? 'true' : 'false');
            }
            if (recoveryBox) recoveryBox.style.display = 'none';
            if (feedbackEl) {
                if (statusNote) {
                    feedbackEl.textContent = statusNote;
                    feedbackEl.style.display = 'block';
                } else {
                    feedbackEl.style.display = 'none';
                }
            }
        }

        function savePendingUnd(op) {
            pendingUndOp = op;
            try {
                if (op) {
                    localStorage.setItem(pendingUndStorageKey, JSON.stringify(op));
                } else {
                    localStorage.removeItem(pendingUndStorageKey);
                }
            } catch (e) {}
        }

        function showUndRecovery(msg) {
            if (errMsgEl) errMsgEl.textContent = msg;
            if (recoveryBox) recoveryBox.style.display = 'block';
            if (feedbackEl) feedbackEl.style.display = 'none';
        }

        function setUndButtonsBusy(busy) {
            if (btnUnclear) btnUnclear.disabled = busy;
            if (btnClear) btnClear.disabled = busy;
            if (btnRetryUnd) btnRetryUnd.disabled = busy;
            if (btnReconcileUnd) btnReconcileUnd.disabled = busy;
        }

        function submitUnderstandingUpdate(targetState, reusePending) {
            if (inFlightUndOp) return;
            var op = reusePending && pendingUndOp ? pendingUndOp : {
                action_id: 'und_' + String(studentId) + '_' + String(lessonId) + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7),
                state: targetState
            };
            savePendingUnd(op);
            inFlightUndOp = true;
            setUndButtonsBusy(true);
            if (feedbackEl) {
                feedbackEl.textContent = 'Saving personal understanding update...';
                feedbackEl.style.display = 'block';
            }

            var url = '/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/understanding' + (isPreviewMode ? '?preview=1' : '');
            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    state: op.state,
                    action_id: op.action_id
                })
            })
            .then(function(res) {
                return res.json().catch(function() { return {}; }).then(function(d) {
                    return { ok: res.ok, status: res.status, data: d };
                });
            })
            .then(function(r) {
                inFlightUndOp = false;
                setUndButtonsBusy(false);
                if (r.ok && r.data && r.data.success && r.data.understanding) {
                    savePendingUnd(null);
                    var st = r.data.understanding.state || op.state;
                    var wasSuperseded = !!(r.data.superseded || r.data.understanding.superseded || (r.data.idempotent_replay && st !== op.state));
                    var noteMsg = wasSuperseded
                        ? ('✓ Reconciled: your earlier update was superseded; current status is ' + (st === 'still_unclear' ? 'Still unclear.' : 'Clear to me.'))
                        : (st === 'still_unclear'
                            ? '✓ Added to My Revisit List under Still unclear.'
                            : '✓ Updated to Clear to me.');
                    applyConfirmedUnderstandingUI(st, noteMsg);
                } else {
                    var m = (r.data && r.data.message) ? r.data.message : 'Could not confirm understanding update. Retry or reconcile status.';
                    showUndRecovery(m);
                }
            })
            .catch(function() {
                inFlightUndOp = false;
                setUndButtonsBusy(false);
                showUndRecovery('Network interruption while updating understanding. Your original request is preserved — retry or reconcile status.');
            });
        }

        function reconcileUnderstandingStatus() {
            if (inFlightUndOp) return;
            inFlightUndOp = true;
            setUndButtonsBusy(true);
            var aid = pendingUndOp && pendingUndOp.action_id ? encodeURIComponent(pendingUndOp.action_id) : '';
            var url = '/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/understanding?reconcile_action_id=' + aid + (isPreviewMode ? '&preview=1' : '') + '&_t=' + Date.now();
            fetch(url, {
                method: 'GET',
                headers: { 'X-WP-Nonce': restNonce }
            })
            .then(function(res) {
                return res.json().catch(function() { return {}; }).then(function(d) {
                    return { ok: res.ok, status: res.status, data: d };
                });
            })
            .then(function(r) {
                inFlightUndOp = false;
                setUndButtonsBusy(false);
                if (r.ok && r.data && r.data.success && r.data.understanding) {
                    var u = r.data.understanding;
                    var rec = u.reconciled_action;
                    if (rec && rec.reconciled) {
                        savePendingUnd(null);
                        var isSuperseded = !!(rec.superseded || rec.is_current === false || (pendingUndOp && u.state && u.state !== pendingUndOp.state));
                        var recMsg = isSuperseded
                            ? ('✓ Reconciled: your earlier update was superseded; current status is ' + (u.state === 'still_unclear' ? 'Still unclear.' : 'Clear to me.'))
                            : '✓ Reconciled: your understanding update was already saved.';
                        applyConfirmedUnderstandingUI(u.state || '', recMsg);
                    } else if (pendingUndOp && u.state === pendingUndOp.state) {
                        savePendingUnd(null);
                        applyConfirmedUnderstandingUI(u.state || '', '✓ Reconciled with server status.');
                    } else {
                        applyConfirmedUnderstandingUI(u.state || '', '');
                        if (pendingUndOp) {
                            showUndRecovery('Server status checked: your pending update has not been saved yet. Click Retry update to send it.');
                        }
                    }
                } else {
                    showUndRecovery('Could not verify server status right now. Your pending update is preserved.');
                }
            })
            .catch(function() {
                inFlightUndOp = false;
                setUndButtonsBusy(false);
                showUndRecovery('Network error while checking status. Your pending update is preserved.');
            });
        }

        try {
            var rawStored = localStorage.getItem(pendingUndStorageKey);
            if (rawStored) {
                var parsed = JSON.parse(rawStored);
                if (parsed && parsed.action_id && (parsed.state === 'still_unclear' || parsed.state === 'clear_to_me')) {
                    pendingUndOp = parsed;
                    showUndRecovery('An unconfirmed understanding update (' + (parsed.state === 'still_unclear' ? 'Still unclear' : 'Clear to me') + ') is pending recovery.');
                }
            }
        } catch (e) {}

        if (btnUnclear) {
            btnUnclear.addEventListener('click', function() {
                submitUnderstandingUpdate('still_unclear', false);
            });
        }
        if (btnClear) {
            btnClear.addEventListener('click', function() {
                submitUnderstandingUpdate('clear_to_me', false);
            });
        }
        if (btnRetryUnd) {
            btnRetryUnd.addEventListener('click', function() {
                if (pendingUndOp) {
                    submitUnderstandingUpdate(pendingUndOp.state, true);
                }
            });
        }
        if (btnReconcileUnd) {
            btnReconcileUnd.addEventListener('click', function() {
                reconcileUnderstandingStatus();
            });
        }
    })();

    // ------------------------------------------------------------------
    // Wave 3: 1-Click "Lock into Spaced Recall" Bridge (Pro HUD & Formula Cards)
    // ------------------------------------------------------------------
    (function initSpacedRecallBridge() {
        var rootWrap = document.querySelector('.cnm-lms-player-container');
        if (!rootWrap || rootWrap.getAttribute('data-parent-readonly') === '1') {
            return;
        }

        var sendBtn = document.getElementById('cnmSendToRecallBtn');
        var popover = document.getElementById('cnmRecallBridgePopover');
        var closeBtn = document.getElementById('cnmRecallCloseBtn');
        var cancelBtn = document.getElementById('cnmRecallCancelBtn');
        var submitBtn = document.getElementById('cnmRecallSubmitBtn');
        var titleInput = document.getElementById('cnmRecallConceptTitle');
        var subjectInput = document.getElementById('cnmRecallSubject');
        var promptInput = document.getElementById('cnmRecallPrompt');
        var noteInput = document.getElementById('cnmRecallShortNote');
        var linkInput = document.getElementById('cnmRecallChapterLink');
        var linkPreview = document.getElementById('cnmRecallDeepLinkPreview');
        var errBox = document.getElementById('cnmRecallErrorMsg');
        var toastEl = document.getElementById('cnmRecallConfirmToast');
        var toastTextEl = document.getElementById('cnmRecallConfirmToastText');
        var videoEl = document.getElementById('cnm-lms-video-element');
        var shortcutsPop = document.getElementById('cnm-shortcuts-hud-popover');
        var shortcutsBtnEl = document.getElementById('cnm-btn-shortcuts-hud');

        var defaultLessonTitle = rootWrap.getAttribute('data-lesson-title') || 'Concept Lesson';
        var defaultSubject = rootWrap.getAttribute('data-lesson-subject') || 'General';
        var baseLessonUrl = rootWrap.getAttribute('data-lesson-base-url') || window.location.pathname;
        var toastTimer = null;
        var isSubmittingPopover = false;

        function fmtTimeSec(sec) {
            var s = Math.max(0, Math.floor(sec || 0));
            var m = Math.floor(s / 60);
            var rem = s % 60;
            return (m < 10 ? '0' : '') + m + ':' + (rem < 10 ? '0' : '') + rem;
        }

        function showRecallConfirmToast(message) {
            if (!toastEl) return;
            if (toastTextEl) {
                toastTextEl.textContent = message || 'Locked into Spaced Recall Queue ✓';
            }
            toastEl.removeAttribute('hidden');
            if (toastTimer) clearTimeout(toastTimer);
            toastTimer = setTimeout(function() {
                toastEl.setAttribute('hidden', 'hidden');
            }, 4200);
        }

        function setRecallError(msg) {
            if (!errBox) return;
            if (msg) {
                errBox.textContent = msg;
                errBox.removeAttribute('hidden');
            } else {
                errBox.textContent = '';
                errBox.setAttribute('hidden', 'hidden');
            }
        }

        function setRecallPopoverOpen(open) {
            if (!popover || !sendBtn) return;
            if (open) {
                if (shortcutsPop && !shortcutsPop.hasAttribute('hidden')) {
                    shortcutsPop.setAttribute('hidden', 'hidden');
                    if (shortcutsBtnEl) {
                        shortcutsBtnEl.classList.remove('is-active');
                        shortcutsBtnEl.setAttribute('aria-expanded', 'false');
                    }
                }
                var curSec = (videoEl && typeof videoEl.currentTime === 'number' && !isNaN(videoEl.currentTime))
                    ? Math.floor(videoEl.currentTime)
                    : 0;
                var computedLink = curSec > 3
                    ? (baseLessonUrl + (baseLessonUrl.indexOf('?') === -1 ? '?' : '&') + 't=' + curSec)
                    : baseLessonUrl;
                computedLink = computedLink.slice(0, 250);
                if (linkInput) linkInput.value = computedLink;
                if (linkPreview) {
                    linkPreview.textContent = curSec > 3
                        ? ('🔗 Deep link: Lesson @ ' + fmtTimeSec(curSec))
                        : '🔗 Deep link: Lesson Workspace';
                    linkPreview.setAttribute('title', computedLink);
                }
                setRecallError('');
                popover.removeAttribute('hidden');
                sendBtn.classList.add('is-active');
                sendBtn.setAttribute('aria-expanded', 'true');
                if (promptInput) {
                    try { promptInput.focus({ preventScroll: true }); } catch (e) {}
                }
            } else {
                popover.setAttribute('hidden', 'hidden');
                sendBtn.classList.remove('is-active');
                sendBtn.setAttribute('aria-expanded', 'false');
            }
        }

        function postReviewQueueItem(payload) {
            var activeNonce = (typeof restNonce === 'string' && restNonce)
                ? restNonce
                : ((window.cnm_rest && window.cnm_rest.nonce) ? window.cnm_rest.nonce : '');
            return fetch('/wp-json/cnm-dashboard/v1/review-queue/items', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': activeNonce
                },
                body: JSON.stringify(payload)
            }).then(function(res) {
                return res.json().catch(function() { return {}; }).then(function(body) {
                    return { ok: res.ok, status: res.status, body: body };
                });
            });
        }

        if (sendBtn && popover) {
            sendBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                var isOpen = !popover.hasAttribute('hidden');
                setRecallPopoverOpen(!isOpen);
            });
        }

        if (closeBtn) {
            closeBtn.addEventListener('click', function() {
                setRecallPopoverOpen(false);
            });
        }
        if (cancelBtn) {
            cancelBtn.addEventListener('click', function() {
                setRecallPopoverOpen(false);
            });
        }

        document.addEventListener('click', function(e) {
            if (popover && !popover.hasAttribute('hidden')) {
                if (!popover.contains(e.target) && e.target !== sendBtn && (!sendBtn || !sendBtn.contains(e.target))) {
                    setRecallPopoverOpen(false);
                }
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && popover && !popover.hasAttribute('hidden')) {
                e.stopPropagation();
                setRecallPopoverOpen(false);
            }
        });

        if (submitBtn) {
            submitBtn.addEventListener('click', function() {
                if (isSubmittingPopover) return;
                var cTitle = titleInput ? titleInput.value.trim() : '';
                var cSubj = subjectInput ? subjectInput.value.trim() : '';
                var cPrompt = promptInput ? promptInput.value.trim() : '';
                var cNote = noteInput ? noteInput.value.trim() : '';
                var cLink = linkInput ? linkInput.value.trim() : baseLessonUrl;

                if (!cTitle) {
                    setRecallError('Please enter a concept or formula title.');
                    if (titleInput) titleInput.focus();
                    return;
                }

                isSubmittingPopover = true;
                submitBtn.disabled = true;
                var origLabel = submitBtn.textContent;
                submitBtn.textContent = '⏳ Locking...';
                setRecallError('');

                postReviewQueueItem({
                    concept_title: cTitle.slice(0, 220),
                    subject: (cSubj || defaultSubject || 'General').slice(0, 80),
                    chapter_link: cLink.slice(0, 250),
                    recall_prompt: cPrompt,
                    short_note: cNote
                }).then(function(res) {
                    isSubmittingPopover = false;
                    submitBtn.disabled = false;
                    submitBtn.textContent = origLabel;
                    if (res.ok && res.body && res.body.success) {
                        setRecallPopoverOpen(false);
                        if (sendBtn) sendBtn.classList.add('is-queued');
                        showRecallConfirmToast('Locked into Spaced Recall Queue ✓');
                    } else {
                        var errTxt = (res.body && (res.body.error || res.body.message))
                            ? String(res.body.error || res.body.message)
                            : 'Unable to save right now. Please try again.';
                        setRecallError(errTxt);
                    }
                }).catch(function() {
                    isSubmittingPopover = false;
                    submitBtn.disabled = false;
                    submitBtn.textContent = origLabel;
                    setRecallError('Network error while saving to Spaced Recall. Your draft is preserved.');
                });
            });
        }

        // 1-Tap Formula Card Queue Recall Micro-Action (SSR + Dynamic Formula Cards)
        document.addEventListener('click', function(e) {
            var fBtn = e.target && e.target.closest ? e.target.closest('.cnm-btn-queue-formula-recall') : null;
            if (!fBtn || fBtn.disabled) return;
            if (fBtn.classList.contains('is-queued')) {
                showRecallConfirmToast('Locked into Spaced Recall Queue ✓');
                return;
            }

            var fId = fBtn.getAttribute('data-formula-id') || 'formula_0';
            var fName = (fBtn.getAttribute('data-formula-name') || 'Formula').trim();
            var fExpr = (fBtn.getAttribute('data-formula-expr') || '').trim();
            var fUnits = (fBtn.getAttribute('data-formula-units') || '').trim();
            var fCond = (fBtn.getAttribute('data-formula-cond') || '').trim();

            var sep = baseLessonUrl.indexOf('?') === -1 ? '?' : '&';
            var formulaDeepLink = (baseLessonUrl + sep + 'tab=formula-chart&formula_id=' + encodeURIComponent(fId) + '#formula-card-' + encodeURIComponent(fId)).slice(0, 250);
            var noteParts = [];
            if (fExpr) noteParts.push(fExpr);
            if (fUnits) noteParts.push('SI Unit: ' + fUnits);
            if (fCond) noteParts.push('Validity: ' + fCond);

            fBtn.disabled = true;
            fBtn.textContent = '⏳ Locking...';

            postReviewQueueItem({
                concept_title: (defaultLessonTitle + ' — ' + fName).slice(0, 220),
                subject: (defaultSubject || 'General').slice(0, 80),
                chapter_link: formulaDeepLink,
                recall_prompt: 'State the exact formula, SI units, and validity conditions for ' + fName + '.',
                short_note: noteParts.join(' | ')
            }).then(function(res) {
                fBtn.disabled = false;
                if (res.ok && res.body && res.body.success) {
                    fBtn.classList.add('is-queued');
                    fBtn.textContent = '✓ Queued Recall';
                    showRecallConfirmToast('Locked into Spaced Recall Queue ✓');
                } else {
                    fBtn.textContent = '🧠 Queue Recall';
                    if (typeof showHudToast === 'function') {
                        showHudToast('Could not queue formula right now');
                    }
                }
            }).catch(function() {
                fBtn.disabled = false;
                fBtn.textContent = '🧠 Queue Recall';
                if (typeof showHudToast === 'function') {
                    showHudToast('Network error — please retry');
                }
            });
        });
    })();

    // Phase A Wave 1 & 2: 3-Dot Lesson Finish Bar, PEE Starter Chips & Low-Score Decompression Card
    (function() {
        function markStepDone(stepId) {
            var el = document.getElementById(stepId);
            if (!el || el.classList.contains("is-done")) return;
            el.classList.add("is-done");
            var dot = el.querySelector(".cnm-finish-dot");
            if (dot) { dot.textContent = "\u2713"; }
        }

        ["tab-visuals", "tab-formula-chart"].forEach(function(tid) {
            var tBtn = document.getElementById(tid);
            if (tBtn) {
                tBtn.addEventListener("click", function() { markStepDone("cnmFinishStepVisuals"); });
            }
        });

        var peeChipsWrap = document.getElementById("cnmPeeStarterChips");
        var explainTextarea = document.getElementById("cnm-student-explain-text");
        if (peeChipsWrap && explainTextarea) {
            peeChipsWrap.addEventListener("click", function(e) {
                var chip = e.target && e.target.closest ? e.target.closest(".cnm-starter-chip") : null;
                if (!chip || explainTextarea.disabled) return;
                var starter = chip.getAttribute("data-pee-starter") || "";
                if (!starter) return;
                var cur = explainTextarea.value.trim();
                explainTextarea.value = cur ? (cur + " " + starter) : (starter + " ");
                explainTextarea.focus();
                explainTextarea.dispatchEvent(new Event("input", { bubbles: true }));
            });
        }

        var resultsPanel = document.getElementById("cnm-checkpoint-results-panel");
        var scoreSpan = document.getElementById("cnm-result-score-percent");
        var decompHost = document.getElementById("cnmConceptCheckDecompressionHost");

        function syncCheckpointDecompression() {
            if (!resultsPanel) return;
            var isVisible = resultsPanel.style.display !== "none";
            if (isVisible) { markStepDone("cnmFinishStepCheck"); }
            if (!decompHost || !scoreSpan) return;
            while (decompHost.firstChild) { decompHost.removeChild(decompHost.firstChild); }
            if (!isVisible) return;
            var scoreVal = parseFloat(scoreSpan.textContent || "0");
            if (isNaN(scoreVal) || scoreVal >= 50) return;

            var card = document.createElement("section");
            card.id = "cnmConceptCheckDecompressionCard";
            card.className = "cnm-low-score-decompression";
            card.setAttribute("role", "status");

            var h3 = document.createElement("h3");
            h3.className = "cnm-low-score-decompression__title";
            h3.textContent = "You finished the concept check \u2014 and uncovered fixable gaps worth locking in.";
            card.appendChild(h3);

            var p = document.createElement("p");
            p.className = "cnm-low-score-decompression__copy";
            p.textContent = "A tough first attempt is simply clear diagnostic feedback. Pick one calm next step below:";
            card.appendChild(p);

            var actions = document.createElement("div");
            actions.className = "cnm-low-score-decompression__actions";

            var reviewBtn = document.createElement("button");
            reviewBtn.type = "button";
            reviewBtn.className = "btn primary";
            reviewBtn.style.minHeight = "44px";
            reviewBtn.textContent = "Review 1 Missed Question";
            reviewBtn.addEventListener("click", function() {
                var listEl = document.getElementById("cnm-checkpoint-results-list");
                if (listEl && typeof listEl.scrollIntoView === "function") {
                    listEl.scrollIntoView({ behavior: "smooth", block: "start" });
                }
            });
            actions.appendChild(reviewBtn);

            var resetLink = document.createElement("a");
            resetLink.className = "btn";
            resetLink.style.minHeight = "44px";
            resetLink.style.display = "inline-flex";
            resetLink.style.alignItems = "center";
            resetLink.href = decompHost.getAttribute("data-reset-url") || "/dashboard/rewire/reset";
            resetLink.textContent = "Take a 60-Second Reset First";
            actions.appendChild(resetLink);

            card.appendChild(actions);
            decompHost.appendChild(card);
        }

        if (resultsPanel && typeof MutationObserver === "function") {
            var chkObs = new MutationObserver(syncCheckpointDecompression);
            chkObs.observe(resultsPanel, { attributes: true, attributeFilter: ["style"] });
            if (scoreSpan) { chkObs.observe(scoreSpan, { childList: true, characterData: true, subtree: true }); }
        }
        var celebratedSubmit = (resultsPanel && resultsPanel.style.display !== "none");
        function maybeCelebrateCheckpointSubmit() {
            if (!resultsPanel) return;
            var vis = resultsPanel.style.display !== "none";
            if (vis && !celebratedSubmit) {
                celebratedSubmit = true;
                if (typeof window.cnmCelebrateWin === "function") {
                    window.cnmCelebrateWin({ title: "Checkpoint completed \u2713", subtext: "Checkpoint completed.", tone: "emerald" });
                }
            }
        }
        if (resultsPanel && typeof MutationObserver === "function") {
            new MutationObserver(maybeCelebrateCheckpointSubmit).observe(resultsPanel, { attributes: true, attributeFilter: ["style"] });
        }

        // Optional Practice Pace Pacer & Calm Untimed Mode toggle
        var pacerEl = document.getElementById("cnmPracticePacePacer");
        var elapsedEl = document.getElementById("cnmPracticeElapsedSec");
        var paceReadout = document.getElementById("cnmPracticePaceReadout");
        var calmBtn = document.getElementById("cnmToggleCalmPaceBtn");
        var comboCountEl = document.getElementById("cnmPracticeComboCount");
        if (pacerEl && elapsedEl && calmBtn) {
            var calmMode = false;
            if (window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs && window.CNM_STUDENT_PREFS.prefs.tools && window.CNM_STUDENT_PREFS.prefs.tools.calm_timers) {
                calmMode = true;
                calmBtn.setAttribute("aria-pressed", "true");
                calmBtn.textContent = "Show Pace Pacer";
                if (paceReadout) { paceReadout.style.visibility = "hidden"; }
            }
            var qSecs = 0;
            var combo = 0;
            var pacerTimer = setInterval(function() {
                var pane = document.getElementById("pane-checkpoint");
                if (calmMode || !pane || pane.style.display === "none") return;
                qSecs++;
                elapsedEl.textContent = String(qSecs) + "s";
            }, 1000);
            window.addEventListener("pagehide", function() { clearInterval(pacerTimer); });
            calmBtn.addEventListener("click", function() {
                calmMode = !calmMode;
                calmBtn.setAttribute("aria-pressed", calmMode ? "true" : "false");
                calmBtn.textContent = calmMode ? "Show Pace Pacer" : "Calm Untimed Mode";
                if (paceReadout) { paceReadout.style.visibility = calmMode ? "hidden" : "visible"; }
            });
            window.addEventListener("cnm:prefs-changed", function(ev) {
                var p = ev.detail && ev.detail.prefs ? ev.detail.prefs : null;
                if (!p) return;
                if (p.tools && typeof p.tools.playback_speed !== "undefined") {
                    applyPlaybackSpeed(p.tools.playback_speed, false, "");
                }
                if (p.tools && typeof p.tools.calm_timers !== "undefined" && calmBtn && paceReadout) {
                    calmMode = !!p.tools.calm_timers;
                    calmBtn.setAttribute("aria-pressed", calmMode ? "true" : "false");
                    calmBtn.textContent = calmMode ? "Show Pace Pacer" : "Calm Untimed Mode";
                    paceReadout.style.visibility = calmMode ? "hidden" : "visible";
                }
            });
            var chkPane = document.getElementById("pane-checkpoint");
            if (chkPane) {
                chkPane.addEventListener("change", function(e) {
                    if (e.target && e.target.type === "radio") {
                        qSecs = 0;
                        elapsedEl.textContent = "0s";
                        combo++;
                        if (comboCountEl) { comboCountEl.textContent = String(combo); }
                    }
                });
            }
        }

        syncCheckpointDecompression();
    })();

    // Udemy-Style Chapter Engagement & Resources Bar Handlers
    (function initUdemyChapterEngagementBar() {
        var btnUdemyBm = document.getElementById('cnm-btn-udemy-bookmark-chapter');
        var btnUdemyDbt = document.getElementById('cnm-btn-udemy-ask-doubt-chapter');
        var contentPills = document.querySelectorAll('.cnm-udemy-content-pill');

        if (btnUdemyBm) {
            btnUdemyBm.addEventListener('click', function() {
                var saveMomentBtn = document.getElementById('cnm-btn-save-moment');
                if (saveMomentBtn && !saveMomentBtn.disabled) {
                    saveMomentBtn.click();
                    try { saveMomentBtn.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (e) {}
                } else {
                    var openDrawerBtn = document.getElementById('cnm-btn-open-reconnect-drawer');
                    if (openDrawerBtn) openDrawerBtn.click();
                }
            });
        }

        if (btnUdemyDbt) {
            btnUdemyDbt.addEventListener('click', function() {
                var doubtCard = document.getElementById('cnm-doubt-card');
                var doubtFormBox = document.getElementById('cnm-doubt-form-box');
                var toggleDoubtBtn = document.getElementById('cnm-btn-toggle-ask-doubt');
                var doubtTitleInp = document.getElementById('cnm-doubt-title-input');

                if (doubtFormBox && doubtFormBox.style.display === 'none' && toggleDoubtBtn) {
                    toggleDoubtBtn.click();
                } else if (doubtFormBox) {
                    doubtFormBox.style.display = 'block';
                }
                if (doubtCard && typeof doubtCard.scrollIntoView === 'function') {
                    doubtCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                if (doubtTitleInp && typeof doubtTitleInp.focus === 'function') {
                    setTimeout(function() {
                        try { doubtTitleInp.focus({ preventScroll: true }); } catch (e) {}
                    }, 120);
                }
            });
        }

        contentPills.forEach(function(pill) {
            pill.addEventListener('click', function() {
                var resKey = pill.getAttribute('data-jump-resource') || 'video';
                contentPills.forEach(function(p) { p.classList.toggle('is-active', p === pill); });

                if (resKey === 'video') {
                    if (typeof switchLessonTab === 'function') {
                        switchLessonTab('key-idea', false);
                    }
                    var vidCard = document.getElementById('cnm-rcx-video-player-card') || document.getElementById('cnm-video-container');
                    if (vidCard && typeof vidCard.scrollIntoView === 'function') {
                        vidCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                    return;
                }

                if (resKey === 'handbook') {
                    var tabHb = document.getElementById('tab-handbook');
                    if (tabHb) tabHb.click();
                    var suppCard = document.getElementById('cnm-lesson-supplements-card');
                    if (suppCard && typeof suppCard.scrollIntoView === 'function') {
                        suppCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                    return;
                }

                if (resKey === 'formula-chart') {
                    var tabFc = document.getElementById('tab-formula-chart');
                    if (tabFc) tabFc.click();
                    var suppCard2 = document.getElementById('cnm-lesson-supplements-card');
                    if (suppCard2 && typeof suppCard2.scrollIntoView === 'function') {
                        suppCard2.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                    return;
                }

                if (resKey === 'checkpoint') {
                    var tabChk = document.getElementById('tab-checkpoint');
                    if (tabChk) tabChk.click();
                    var suppCard3 = document.getElementById('cnm-lesson-supplements-card');
                    if (suppCard3 && typeof suppCard3.scrollIntoView === 'function') {
                        suppCard3.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                    return;
                }

                if (resKey === 'practice-exercise') {
                    var handoffCard = document.getElementById('cnm-practice-handoff-card') || document.getElementById('cnm-practice-not-published-card');
                    if (handoffCard && typeof handoffCard.scrollIntoView === 'function') {
                        handoffCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return;
                    }
                    var tabChkFallback = document.getElementById('tab-checkpoint');
                    if (tabChkFallback) tabChkFallback.click();
                    var suppCard4 = document.getElementById('cnm-lesson-supplements-card');
                    if (suppCard4 && typeof suppCard4.scrollIntoView === 'function') {
                        suppCard4.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                }
            });
        });
    })();
});
</script>
