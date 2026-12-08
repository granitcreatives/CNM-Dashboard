<?php if (!defined('ABSPATH')) { exit; } ?>
<?php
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
        $weightageDisplay = $yieldShort !== '' ? ($prefixedW . ' Â· ' . $yieldShort) : $prefixedW;
    } else {
        $weightageDisplay = '~4.00% Â· Core';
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
?>
