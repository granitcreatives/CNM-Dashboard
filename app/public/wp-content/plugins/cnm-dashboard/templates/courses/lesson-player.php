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
 *
 * Decomposed Architecture (M07):
 *  - Stylesheet : assets/css/lesson-player.css
 *  - Partials   : partials/player-header.php, partials/player-video-stage.php (#cnmLessonFinishBar,
 *                 #cnm-parent-readonly-solution-notice), partials/player-tabs-workspace.php
 *                 (#cnm-parent-private-note-notice, #cnmPeeStarterChips, #cnmPracticePacePacer,
 *                 #cnmReconnectMomentumRelay), partials/player-sidebar.php, partials/player-modals.php
 *  - Scripts    : assets/js/lesson-player-core.js, assets/js/lesson-player-tabs.js,
 *                 assets/js/lesson-player-checkpoint.js (branches practiceReveal on d.preserved_first_attempt_independent)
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
$isSamplePlaceholderVideo = !empty($lesson['is_sample_placeholder_video'])
    || ($lessonMediaRefRaw !== '' && (basename($lessonMediaRefRaw) === 'sample_lecture.mp4' || str_contains(strtolower($lessonMediaRefRaw), 'sample_lecture')));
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


// Checkpoint & Predict->Explore->Explain view-model prep (shared by partials & JSON bootstrap)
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

// Cache-busted external asset URL resolver (AssetManifest::url() when available, else filemtime())
$lpPluginDir = defined('CNM_DASHBOARD_DIR')
    ? rtrim((string) CNM_DASHBOARD_DIR, '/\\')
    : dirname(__DIR__, 2);
$lpPluginMainFile = $lpPluginDir . '/cnm-dashboard.php';
$lpAssetUrl = static function (string $relPath) use ($lpPluginDir, $lpPluginMainFile): string {
    $cleanRel = ltrim($relPath, '/');
    $manifestRel = str_starts_with($cleanRel, 'assets/') ? substr($cleanRel, 7) : $cleanRel;
    if (class_exists('\\CNM\\Dashboard\\Services\\Assets\\AssetManifest')) {
        return (string) \CNM\Dashboard\Services\Assets\AssetManifest::url($manifestRel);
    }
    $assetRel = str_starts_with($cleanRel, 'assets/') ? $cleanRel : ('assets/' . $cleanRel);
    $diskPath = $lpPluginDir . '/' . $assetRel;
    $ver = file_exists($diskPath) ? (string) filemtime($diskPath) : '1.0.0';
    $baseUrl = function_exists('plugins_url')
        ? plugins_url($assetRel, $lpPluginMainFile)
        : ('/wp-content/plugins/cnm-dashboard/' . $assetRel);
    return $baseUrl . '?ver=' . rawurlencode($ver);
};

$lpRestNonce = (string) ($rest_nonce ?? (function_exists('wp_create_nonce') ? wp_create_nonce('wp_rest') : ''));
$playerConfig = [
    'lessonId'      => (int) ($lesson['id'] ?? 0),
    'courseId'      => (int) ($lesson['course_id'] ?? 0),
    'studentId'     => (int) ($studentId ?? 0),
    'restNonce'     => $lpRestNonce,
    'lessonTitle'   => (string) ($lesson['title'] ?? 'Lesson'),
    'subjectName'   => (string) ($subjectName ?: 'General'),
    'planTaskType'  => $isReinforce ? 'Practice' : 'Theory',
    'isReinforce'   => (bool) $isReinforce,
    'isPreview'     => (bool) $isAdminPreview,
    'hlsMimeType'   => 'application/vnd.apple.mpegurl',
    'videoAttachFn' => 'attachCnmVideoSource',
    'exploration'   => [
        'isPredictionLocked'       => (bool) $isPredictionLocked,
        'isExplainUnlocked'        => (bool) $isExplainUnlocked,
        'isKeyPointsRevealed'      => (bool) $isKeyPointsRevealed,
        'clientSeq'                => (int) ($expState['client_seq'] ?? ($expState['last_client_seq'] ?? ($expState['exploration_model']['client_seq'] ?? 0))),
        'committedExplanationText' => (string) ($expState['student_explanation'] ?? ''),
    ],
];
?>
<link rel="stylesheet" href="<?php echo esc_url($lpAssetUrl('assets/css/lesson-player.css')); ?>">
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
    <?php require __DIR__ . '/partials/player-header.php'; ?>

    <!-- Main Grid Layout -->
    <div class="grid cnm-lesson-workspace-grid">
        <!-- Left Column: Dominant Video Viewport & Interaction Tabs -->
        <div class="stack">
            <?php require __DIR__ . '/partials/player-video-stage.php'; ?>
            <?php require __DIR__ . '/partials/player-tabs-workspace.php'; ?>
        </div>

        <?php require __DIR__ . '/partials/player-sidebar.php'; ?>
    </div>
    <div class="cnm-lesson-stem-anchor" data-no-i18n="1" hidden></div>
    </div><!-- /#cnm-lesson-workspace-main -->

    <?php require __DIR__ . '/partials/player-modals.php'; ?>
</div>

<script>
window.cnm_rest = { nonce: <?php echo wp_json_encode($lpRestNonce, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?> };
window.CNM_LESSON_PLAYER_CONFIG = <?php echo wp_json_encode($playerConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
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
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
<?php endif; ?>
</script>
<script src="<?php echo esc_url($lpAssetUrl('assets/js/lesson-player-core.js')); ?>"></script>
<script src="<?php echo esc_url($lpAssetUrl('assets/js/lesson-player-tabs.js')); ?>"></script>
<script src="<?php echo esc_url($lpAssetUrl('assets/js/lesson-player-checkpoint.js')); ?>"></script>
