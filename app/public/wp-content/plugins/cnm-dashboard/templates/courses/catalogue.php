<?php
/**
 * Student RECONNECT Home & Enrolled Courses Template
 *
 * Implements the approved RECONNECT v1 First-Visit and Returning-Student states (Boards 1 & 2),
 * honest availability states (Board 4), and unified navy-and-gold visual shell.
 *
 * @var array      $courses           List of accessible published courses.
 * @var array      $courseOutlines    Detailed course outlines keyed by course ID.
 * @var array|null $summary           Student overall learning summary.
 * @var string     $activity_status   'ok' or 'unavailable'.
 * @var bool       $is_first_visit    Deduce whether student has 0 recorded activity.
 * @var bool       $is_returning      Deduce whether student has genuine recorded activity.
 * @var array|null $continue_learning Most recently accessed lesson across accessible courses.
 * @var array|null $linked_mission    Linked today's mission in canonical power_planner (if any).
 * @var array      $subject_map       Truthful academic subject map.
 * @var array      $unmapped_courses  Courses awaiting academic mapping.
 * @var string     $catalogue_status  'ok' or 'unavailable'.
 * @var array      $recentBookmarks   Recent saved video moments.
 * @var string     $bookmarks_status  'ok' or 'unavailable'.
 * @var array      $recentDoubts      Recent timestamped doubts.
 * @var string     $doubts_status     'ok' or 'unavailable'.
 * @var string     $chapter_map_url   URL to the primary course chapter map.
 * @var int        $studentId         Target student identifier.
 */

$courses = $courses ?? [];
$courseOutlines = $courseOutlines ?? [];
$activityStatus = $activity_status ?? 'ok';
$catalogueStatus = $catalogue_status ?? 'ok';
$isFirstVisit = !empty($is_first_visit) && ($activityStatus === 'ok') && ($catalogueStatus === 'ok');
$isReturning = !empty($is_returning) && ($activityStatus === 'ok') && ($catalogueStatus === 'ok');
$continueLesson = $continue_learning ?? null;
$subjectMap = $subject_map ?? [];
$unmappedCourses = $unmapped_courses ?? [];
$recentBookmarks = $recentBookmarks ?? [];
$recentDoubts = $recentDoubts ?? [];
$bookmarksStatus = $bookmarks_status ?? 'ok';
$doubtsStatus = $doubts_status ?? 'ok';
$catCurrentUser = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
$catRoles = ($catCurrentUser && isset($catCurrentUser->roles)) ? (array) $catCurrentUser->roles : [];
$isParentReadOnly = !empty($isParentReadOnly)
    || !empty($is_parent_read_only)
    || !empty($isParentView)
    || (!current_user_can('manage_options') && (
        in_array('parent', $catRoles, true)
        || in_array('cnm_parent', $catRoles, true)
        || current_user_can('cnm_view_parent_dashboard')
    ));
$firstCourseId = !empty($courses) ? (int) $courses[0]['id'] : 0;
$chapterMapUrl = !empty($chapter_map_url)
    ? $chapter_map_url
    : ($firstCourseId > 0 ? site_url('/dashboard/courses/' . $firstCourseId) : site_url('/dashboard/courses'));

// Build flat searchable concept library AND truthful Concept Mastery Constellation nodes from accessible courses
$allConcepts = [];
$constellationChapters = [];
$subjectTelemetry = [];

foreach ($courses as $c) {
    $cid = (int) ($c['id'] ?? 0);
    $outline = $courseOutlines[$cid] ?? $c;
    $subjName = trim((string) ($outline['subject_name'] ?? $c['subject_name'] ?? 'General'));
    $subjFilterKey = strtolower($subjName);
    if (!isset($subjectTelemetry[$subjFilterKey])) {
        $subjectTelemetry[$subjFilterKey] = [
            'total_lessons'  => 0,
            'viewed_lessons' => 0,
            'total_seconds'  => 0,
            'chapters'       => 0,
        ];
    }

    foreach ($outline['sections'] ?? [] as $secIdx => $sec) {
        $secLessons = $sec['lessons'] ?? [];
        $secViewed = 0;
        $secInProgress = 0;
        $secDurationSec = 0;

        foreach ($secLessons as $les) {
            $lDur = (int) ($les['duration_seconds'] ?? 0);
            $lRes = (int) ($les['resume_position_seconds'] ?? $les['last_position_seconds'] ?? 0);
            $lDone = !empty($les['is_completed']);
            if ($lDone) {
                $secViewed++;
            } elseif ($lRes > 0) {
                $secInProgress++;
            }
            $secDurationSec += max(0, $lDur);

            $allConcepts[] = [
                'lesson_id'     => (int) $les['id'],
                'lesson_title'  => $les['title'] ?? 'Lesson',
                'chapter_title' => $sec['title'] ?? $c['title'],
                'course_id'     => $cid,
                'course_title'  => $c['title'],
                'subject_name'  => $subjName,
                'duration'      => $lDur,
                'resume_sec'    => $lRes,
                'is_completed'  => $lDone,
            ];
        }

        $secTotal = max((int) ($sec['total_lessons_count'] ?? count($secLessons)), count($secLessons));
        $secViewedFinal = max((int) ($sec['viewed_lessons_count'] ?? 0), $secViewed);
        $secPct = $secTotal > 0 ? min(100, (int) round(($secViewedFinal / $secTotal) * 100)) : 0;
        $hasChk = !empty($sec['chapter_check']['has_checkpoint']);
        $estMins = $secDurationSec > 0 ? max(1, (int) ceil($secDurationSec / 60)) : 0;

        $roiTier = 'Core Concept';
        $roiClass = 'is-cyan';
        if (!empty($sec['exam_weightage'])) {
            $roiTier = (string) $sec['exam_weightage'];
            $roiClass = '';
        } elseif ($hasChk && $secTotal >= 2) {
            $roiTier = '⚡ High-Yield Multi-Concept';
            $roiClass = '';
        } elseif ($hasChk) {
            $roiTier = '🎯 Checkpoint Verified';
            $roiClass = 'is-emerald';
        }

        $subjectTelemetry[$subjFilterKey]['total_lessons'] += $secTotal;
        $subjectTelemetry[$subjFilterKey]['viewed_lessons'] += $secViewedFinal;
        $subjectTelemetry[$subjFilterKey]['total_seconds'] += $secDurationSec;
        $subjectTelemetry[$subjFilterKey]['chapters']++;

        $constellationChapters[] = [
            'course_id'      => $cid,
            'section_id'     => $sec['id'] ?? $secIdx,
            'chapter_title'  => (string) ($sec['title'] ?? $c['title']),
            'subject_name'   => $subjName,
            'subject_filter' => $subjFilterKey,
            'total_lessons'  => $secTotal,
            'viewed_lessons' => $secViewedFinal,
            'in_progress'    => $secInProgress > 0 || ($secViewedFinal > 0 && $secViewedFinal < $secTotal),
            'progress_pct'   => $secPct,
            'est_minutes'    => $estMins,
            'roi_label'      => $roiTier,
            'roi_class'      => $roiClass,
            'has_checkpoint' => $hasChk,
            'chapter_url'    => site_url('/dashboard/courses/' . $cid),
        ];
    }

    foreach ($outline['unsectioned_lessons'] ?? [] as $uLes) {
        $uDur = (int) ($uLes['duration_seconds'] ?? 0);
        $uDone = !empty($uLes['is_completed']);
        $subjectTelemetry[$subjFilterKey]['total_lessons']++;
        if ($uDone) {
            $subjectTelemetry[$subjFilterKey]['viewed_lessons']++;
        }
        $subjectTelemetry[$subjFilterKey]['total_seconds'] += max(0, $uDur);

        $allConcepts[] = [
            'lesson_id'     => (int) $uLes['id'],
            'lesson_title'  => $uLes['title'] ?? 'Lesson',
            'chapter_title' => $c['title'],
            'course_id'     => $cid,
            'course_title'  => $c['title'],
            'subject_name'  => $subjName,
            'duration'      => $uDur,
            'resume_sec'    => (int) ($uLes['resume_position_seconds'] ?? $uLes['last_position_seconds'] ?? 0),
            'is_completed'  => $uDone,
        ];
    }
}

$totalConceptCount = count($allConcepts);
$completedConceptCount = 0;
$inProgressConceptCount = 0;
$totalConceptSeconds = 0;
$masteredConceptSeconds = 0;
$quickWinConceptCount = 0;

foreach ($allConcepts as $cItem) {
    $cDur = max(0, (int) ($cItem['duration'] ?? 0));
    $cRes = max(0, (int) ($cItem['resume_sec'] ?? 0));
    $cDone = !empty($cItem['is_completed']);
    $totalConceptSeconds += $cDur;
    if ($cDone) {
        $completedConceptCount++;
        $masteredConceptSeconds += $cDur;
    } else {
        if ($cRes > 0) {
            $inProgressConceptCount++;
            $masteredConceptSeconds += ($cDur > 0 ? min($cDur, $cRes) : $cRes);
        }
        $cRem = $cDur > 0 ? max(0, $cDur - $cRes) : 0;
        if ($cDur > 0 && $cRem <= 1200) {
            $quickWinConceptCount++;
        }
    }
}

$overallConceptMasteryPct = $totalConceptCount > 0
    ? min(100, (int) round(($completedConceptCount / $totalConceptCount) * 100))
    : 0;

$formatConceptHours = static function (int $sec): string {
    if ($sec <= 0) {
        return '0.0 hrs';
    }
    if ($sec < 3600) {
        return max(1, (int) round($sec / 60)) . ' mins';
    }
    return number_format($sec / 3600, 1) . ' hrs';
};

$masteredChaptersCount = 0;
$activeChaptersCount = 0;
foreach ($constellationChapters as $ccNode) {
    if ((int) ($ccNode['progress_pct'] ?? 0) >= 100 && (int) ($ccNode['total_lessons'] ?? 0) > 0) {
        $masteredChaptersCount++;
    } elseif (!empty($ccNode['in_progress'])) {
        $activeChaptersCount++;
    }
}

$renderMomentumStrip = static function () use (
    $totalConceptCount,
    $completedConceptCount,
    $inProgressConceptCount,
    $totalConceptSeconds,
    $masteredConceptSeconds,
    $quickWinConceptCount,
    $overallConceptMasteryPct,
    $formatConceptHours,
    $masteredChaptersCount,
    $activeChaptersCount,
    $constellationChapters
): void {
    $totalChaptersCount = count($constellationChapters);
    ?>
    <section id="cnmCatalogueMomentumStrip" class="cnm-rcx-momentum-strip" aria-label="Total Concept Hours and Mastery Momentum Summary">
        <div class="cnm-rcx-momentum-head">
            <span class="eyebrow" style="color: #F2B84B; font-size: 11px; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; margin: 0;">
                ⚡ CONCEPT HOURS &amp; MASTERY MOMENTUM
            </span>
            <span class="cnm-rcx-roi-badge <?php echo ($overallConceptMasteryPct >= 100 && $totalConceptCount > 0) ? 'is-emerald' : ''; ?>">
                <?php echo (int) $overallConceptMasteryPct; ?>% Syllabus Viewed
            </span>
        </div>
        <div class="cnm-rcx-momentum-grid">
            <div class="cnm-rcx-momentum-stat">
                <span class="cnm-rcx-momentum-stat-label">Total Concept Hours</span>
                <strong class="cnm-rcx-momentum-stat-val">
                    <?php echo esc_html($totalConceptSeconds > 0 ? $formatConceptHours($totalConceptSeconds) : ($totalConceptCount . ' lecture' . ($totalConceptCount === 1 ? '' : 's'))); ?>
                </strong>
                <span class="cnm-rcx-momentum-stat-sub">
                    <?php echo esc_html($totalConceptSeconds > 0 ? ($formatConceptHours($masteredConceptSeconds) . ' covered so far') : 'Duration calibrating'); ?>
                </span>
            </div>
            <div class="cnm-rcx-momentum-stat">
                <span class="cnm-rcx-momentum-stat-label">Mastery Momentum</span>
                <strong class="cnm-rcx-momentum-stat-val"><?php echo esc_html($completedConceptCount . ' / ' . $totalConceptCount); ?></strong>
                <span class="cnm-rcx-momentum-stat-sub">
                    <?php echo esc_html($inProgressConceptCount > 0 ? ($inProgressConceptCount . ' lecture' . ($inProgressConceptCount === 1 ? '' : 's') . ' in flight') : ($completedConceptCount > 0 ? 'Steady completion pace' : 'Ready for first lecture')); ?>
                </span>
            </div>
            <div class="cnm-rcx-momentum-stat">
                <span class="cnm-rcx-momentum-stat-label">⚡ Quick Wins (&le;20m)</span>
                <strong class="cnm-rcx-momentum-stat-val" style="color: #6EE7B7;"><?php echo (int) $quickWinConceptCount; ?></strong>
                <span class="cnm-rcx-momentum-stat-sub">
                    <?php echo esc_html($quickWinConceptCount > 0 ? 'Bite-sized concepts ready' : ($totalConceptCount > 0 ? 'All ≤20m concepts cleared' : 'No ≤20m concepts yet')); ?>
                </span>
            </div>
            <div class="cnm-rcx-momentum-stat">
                <span class="cnm-rcx-momentum-stat-label">Chapter Coverage</span>
                <strong class="cnm-rcx-momentum-stat-val"><?php echo esc_html($masteredChaptersCount . ' / ' . $totalChaptersCount); ?></strong>
                <span class="cnm-rcx-momentum-stat-sub">
                    <?php echo esc_html($activeChaptersCount > 0 ? ($activeChaptersCount . ' active chapter' . ($activeChaptersCount === 1 ? '' : 's')) : 'Chapters mapped'); ?>
                </span>
            </div>
        </div>
        <div class="cnm-rcx-momentum-bar" role="progressbar" aria-valuenow="<?php echo (int) $overallConceptMasteryPct; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Overall concept lecture mastery percentage">
            <div class="cnm-rcx-momentum-bar-fill" style="width: <?php echo (int) $overallConceptMasteryPct; ?>%;"></div>
        </div>
    </section>
    <?php
};

$renderProgressRingSvg = static function (int $pct, string $strokeColor = '#F2B84B'): string {
    $pct = max(0, min(100, $pct));
    $circ = 113.1;
    $offset = round($circ - ($pct / 100) * $circ, 2);
    return '<span class="cnm-rcx-ring-wrap" aria-hidden="true">'
        . '<svg width="46" height="46" viewBox="0 0 44 44" style="transform: rotate(-90deg);">'
        . '<circle cx="22" cy="22" r="18" fill="none" stroke="rgba(255,255,255,0.09)" stroke-width="3.5"></circle>'
        . '<circle cx="22" cy="22" r="18" fill="none" stroke="' . esc_attr($strokeColor) . '" stroke-width="3.5" stroke-linecap="round" stroke-dasharray="113.1" stroke-dashoffset="' . esc_attr((string) $offset) . '"></circle>'
        . '</svg>'
        . '<span class="cnm-rcx-ring-label">' . esc_html((string) $pct) . '%</span>'
        . '</span>';
};

$formatMmSs = static function (int $seconds): string {
    $seconds = max(0, $seconds);
    $m = floor($seconds / 60);
    $s = $seconds % 60;
    return sprintf('%02d:%02d', $m, $s);
};

$renderReconnectSvg = static function (string $name): string {
    return match ($name) {
        'physics' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="2"/><ellipse cx="12" cy="12" rx="10" ry="4.5" transform="rotate(30 12 12)"/><ellipse cx="12" cy="12" rx="10" ry="4.5" transform="rotate(-30 12 12)"/></svg>',
        'chemistry' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 2v7.31L4.2 19.34A2 2 0 0 0 5.92 22h12.16a2 2 0 0 0 1.72-2.66L14 9.31V2"/><line x1="8.5" y1="2" x2="15.5" y2="2"/><line x1="7" y1="15" x2="17" y2="15"/></svg>',
        'mathematics', 'math' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7v13"/><path d="M16 7c0 4.5-1.5 9-4 13"/></svg>',
        'biology' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2 15 20-6"/><path d="m2 9 20 6"/><circle cx="12" cy="12" r="3"/><circle cx="6" cy="10.2" r="2"/><circle cx="18" cy="13.8" r="2"/></svg>',
        'unmapped' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="2"/><path d="M9 9h6"/><path d="M9 13h6"/><path d="M9 17h4"/></svg>',
        'play' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="5 3 19 12 5 21 5 3"/></svg>',
        'calendar' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
        'question' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
        'info' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
        'search' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>',
        'focus' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/></svg>',
        default => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/></svg>',
    };
};

$renderConstellationSection = static function (string $instanceSuffix = 'main') use ($subjectMap, $constellationChapters, $renderProgressRingSvg): void {
    if (empty($subjectMap) && empty($constellationChapters)) {
        return;
    }
    ?>
    <section class="cnm-rcx-constellation-shell" id="cnm-rcx-constellation-<?php echo esc_attr($instanceSuffix); ?>" aria-label="Concept Mastery Constellation and Subject Filter">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; margin-bottom: 14px;">
            <div style="min-width: 0;">
                <div class="eyebrow" style="color: #F2B84B; font-size: 11px; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; margin-bottom: 4px;">
                    ✦ CONCEPT MASTERY CONSTELLATION
                </div>
                <h2 style="margin: 0; font-size: 19px; font-weight: 800; color: #F4F7FC;">
                    High-ROI Chapter Trajectory &amp; Mastery Rings
                </h2>
                <p class="mini" style="margin: 4px 0 0; color: #9FB0C7; font-size: 13px;">
                    Filter by subject to inspect chapter coverage rings, conceptual ROI tier, and estimated study minutes.
                </p>
            </div>
            <span class="cnm-rcx-roi-badge" style="font-size: 11.5px; padding: 5px 10px;">
                <?php echo esc_html((string) count($constellationChapters)); ?> <?php echo count($constellationChapters) === 1 ? 'chapter node' : 'chapter nodes'; ?>
            </span>
        </div>

        <?php if (!empty($subjectMap)): ?>
            <div class="cnm-rcx-subject-pills" role="group" aria-label="Filter chapters and subjects">
                <button type="button" class="cnm-rcx-subject-pill is-active" data-rcx-subj-filter="all" aria-pressed="true">
                    <span>All Subjects</span>
                    <span class="cnm-rcx-pill-count"><?php echo esc_html((string) count($constellationChapters)); ?></span>
                </button>
                <?php foreach ($subjectMap as $sKey => $sInfo):
                    $sLabel = (string) ($sInfo['name'] ?? 'Subject');
                    $sFilterVal = strtolower($sLabel);
                    $sChapCount = (int) ($sInfo['chapters_count'] ?? 0);
                ?>
                    <button type="button" class="cnm-rcx-subject-pill" data-rcx-subj-filter="<?php echo esc_attr($sFilterVal); ?>" aria-pressed="false">
                        <span><?php echo esc_html($sLabel); ?></span>
                        <span class="cnm-rcx-pill-count"><?php echo esc_html((string) $sChapCount); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($constellationChapters)): ?>
            <div class="cnm-rcx-constellation-rail">
                <?php foreach (array_slice($constellationChapters, 0, 8) as $cNode):
                    $cPct = (int) $cNode['progress_pct'];
                    $isMastered = ($cPct >= 100 && $cNode['total_lessons'] > 0);
                    $isActiveProg = (!$isMastered && !empty($cNode['in_progress']));
                    $ringCol = $isMastered ? '#34D399' : ($isActiveProg ? '#F2B84B' : '#38BDF8');
                    $stateCls = $isMastered ? 'is-mastered' : ($isActiveProg ? 'is-active-progress' : '');
                ?>
                    <a href="<?php echo esc_url($cNode['chapter_url']); ?>"
                       class="cnm-rcx-constellation-node <?php echo esc_attr($stateCls); ?>"
                       data-rcx-subj="<?php echo esc_attr($cNode['subject_filter']); ?>">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px;">
                            <div style="min-width: 0; flex: 1;">
                                <div style="font-size: 11px; font-weight: 700; color: #38BDF8; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px;">
                                    <?php echo esc_html($cNode['subject_name']); ?>
                                </div>
                                <strong style="display: block; font-size: 14.5px; font-weight: 700; color: #F4F7FC; line-height: 1.35; word-break: break-word;">
                                    <?php echo esc_html($cNode['chapter_title']); ?>
                                </strong>
                            </div>
                            <?php echo $renderProgressRingSvg($cPct, $ringCol); ?>
                        </div>
                        <div class="cnm-rcx-roi-row">
                            <span class="cnm-rcx-roi-badge <?php echo esc_attr($cNode['roi_class']); ?>">
                                <?php echo esc_html($cNode['roi_label']); ?>
                            </span>
                            <span class="cnm-rcx-roi-badge is-cyan">
                                <?php echo $cNode['est_minutes'] > 0 ? esc_html('~' . $cNode['est_minutes'] . 'm') : 'Self-paced'; ?>
                            </span>
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; font-size: 12px; color: #9FB0C7; padding-top: 6px; border-top: 1px solid rgba(255,255,255,0.06);">
                            <span><?php echo esc_html($cNode['viewed_lessons'] . '/' . $cNode['total_lessons'] . ' viewed'); ?></span>
                            <span style="color: #F2B84B; font-weight: 700;">Open map &rsaquo;</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="cnm-rcx-constellation-empty mini" style="display: none; text-align: center; padding: 18px; color: #BBC7D8;">
                No published chapter nodes in this subject yet — curriculum in preparation.
            </div>
        <?php else: ?>
            <div class="mini" style="padding: 14px 16px; background: #070E1B; border: 1px solid #2B3B52; border-radius: 10px; color: #BBC7D8;">
                Chapter mastery rings calibrate automatically once published chapters are assigned to your accessible courses.
            </div>
        <?php endif; ?>
    </section>
    <?php
};
?>
<div class="cnm-lms-catalogue-container" data-reconnect-state="<?php echo $isReturning ? 'returning' : ($isFirstVisit ? 'first_visit' : 'unavailable'); ?>" style="max-width: 1140px; margin: 0 auto; color: #F4F7FC;">

    <?php if ($activityStatus === 'unavailable'): ?>
        <div class="card" role="alert" style="margin-bottom: 24px; background: rgba(239,68,68,0.1); border: 1px solid rgba(239,68,68,0.4); border-radius: 10px; padding: 18px 22px;">
            <strong style="color: #fca5a5; font-size: 15px;">Learning activity is temporarily unavailable.</strong>
            <p class="mini" style="margin: 6px 0 0; color: #BBC7D8;">We were unable to load your recent progress records right now. Your saved study progress is safe. Please refresh the page or try again shortly.</p>
        </div>
    <?php elseif ($catalogueStatus === 'unavailable'): ?>
        <div class="card" role="alert" style="margin-bottom: 24px; background: rgba(239,68,68,0.1); border: 1px solid rgba(239,68,68,0.4); border-radius: 10px; padding: 18px 22px;">
            <strong style="color: #fca5a5; font-size: 15px;">Course catalogue is temporarily unavailable.</strong>
            <p class="mini" style="margin: 6px 0 0; color: #BBC7D8;">We were unable to load all course details right now. Your saved study progress and test records are safe. Please refresh the page or try again shortly.</p>
        </div>
    <?php endif; ?>

    <!-- TAB 1: RECONNECT HOME -->
    <div id="cnm-reconnect-tab-home" class="cnm-reconnect-tab-panel">
        <?php if ($activityStatus === 'unavailable' || $catalogueStatus === 'unavailable'): ?>
            <!-- Fallback View when DB activity read fails (Preserves truthful state, never fakes first visit) -->
            <div class="title-row" style="margin-bottom: 24px;">
                <div>
                    <div class="eyebrow" style="color: #F2B84B; font-size: 12px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; margin-bottom: 6px;">CNM RECONNECT · CONCEPT LEARNING</div>
                    <h1 style="font-size: 28px; font-weight: 800; margin: 0 0 6px 0; color: #F4F7FC;">Concept Learning Workspace</h1>
                    <p style="font-size: 15px; color: #BBC7D8; margin: 0;">Connection to study records is currently recovering. You can continue with accessible courses below.</p>
                </div>
            </div>
            <?php if (!empty($courses)): ?>
                <div class="card" style="padding: 20px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 12px; margin-bottom: 24px;">
                    <h2 style="font-size: 18px; margin: 0 0 12px 0;">Available Courses</h2>
                    <div style="display: flex; flex-direction: column; gap: 10px;">
                        <?php foreach ($courses as $c): ?>
                            <a href="<?php echo esc_url(site_url('/dashboard/courses/' . (int)$c['id'])); ?>" class="btn" style="justify-content: space-between; min-height: 44px; text-decoration: none;">
                                <span><?php echo esc_html($c['title']); ?></span>
                                <span>&rsaquo;</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

        <?php elseif ($isFirstVisit): ?>
            <!-- First-Visit State (Matches Approved Board 1) -->
            <div class="title-row" style="margin-bottom: 24px;">
                <div>
                    <div class="eyebrow" style="color: #F2B84B; font-size: 12px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; margin-bottom: 6px;">CNM RECONNECT · CONCEPT LEARNING</div>
                    <h1 style="font-size: 28px; font-weight: 800; margin: 0 0 6px 0; color: #F4F7FC;">Choose where to begin</h1>
                    <p style="font-size: 15px; color: #BBC7D8; margin: 0;">Start with one subject and one concept. You can explore before rating your topics.</p>
                </div>
            </div>

            <?php $renderMomentumStrip(); ?>

            <div class="card" style="margin-bottom: 24px; padding: 24px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px;">
                <h2 style="margin: 0 0 16px 0; font-size: 20px; font-weight: 700;">What would you like to understand?</h2>
                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <?php if (empty($subjectMap)): ?>
                        <div style="padding: 18px; text-align: center; color: #BBC7D8;">
                            No subjects currently assigned to your account.
                        </div>
                    <?php else: ?>
                        <?php foreach ($subjectMap as $subjKey => $subjInfo):
                            $subjName = $subjInfo['name'] ?? 'Subject';
                            $iconKey = $subjInfo['icon_key'] ?? 'physics';
                            $targetCourse = $subjInfo['primary_course'] ?? null;
                            $targetCourseId = $targetCourse ? (int) $targetCourse['id'] : 0;
                            $subjUrl = $targetCourseId > 0
                                ? site_url('/dashboard/courses/' . $targetCourseId)
                                : site_url('/dashboard/courses?subject=' . rawurlencode($subjInfo['key'] ?? ''));

                            $isPublished = !empty($subjInfo['content_published']);
                            $borderCol = match ($iconKey) {
                                'chemistry' => 'rgba(192,132,252,0.35)',
                                'mathematics', 'math' => 'rgba(96,165,250,0.35)',
                                'biology' => 'rgba(74,222,128,0.35)',
                                default => 'rgba(56,189,248,0.35)',
                            };
                            $bgTint = match ($iconKey) {
                                'chemistry' => 'rgba(192,132,252,0.08)',
                                'mathematics', 'math' => 'rgba(96,165,250,0.08)',
                                'biology' => 'rgba(74,222,128,0.08)',
                                default => 'rgba(56,189,248,0.08)',
                            };
                            $textCol = match ($iconKey) {
                                'chemistry' => '#c084fc',
                                'mathematics', 'math' => '#60a5fa',
                                'biology' => '#4ade80',
                                default => '#38bdf8',
                            };
                        ?>
                            <a href="<?php echo esc_url($subjUrl); ?>" class="cnm-subject-start-row cnm-fv-subject-card" data-rcx-subj="<?php echo esc_attr(strtolower((string) $subjName)); ?>" style="display: flex; justify-content: space-between; align-items: center; padding: 16px 20px; background: #070E1B; border: 1px solid <?php echo esc_attr($borderCol); ?>; border-radius: 10px; text-decoration: none; color: #F4F7FC; min-height: 56px; transition: border-color 0.2s ease;">
                                <span style="display: flex; align-items: center; gap: 14px; font-weight: 600; font-size: 16px;">
                                    <span style="width: 36px; height: 36px; border-radius: 8px; background: <?php echo esc_attr($bgTint); ?>; color: <?php echo esc_attr($textCol); ?>; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                        <?php echo $renderReconnectSvg($iconKey); ?>
                                    </span>
                                    <span>
                                        <span><?php echo esc_html($subjName); ?></span>
                                        <?php if (!$isPublished): ?>
                                            <span style="display: block; font-size: 12px; color: #fbbf24; font-weight: 400; margin-top: 2px;">Curriculum in preparation · Published lessons coming soon</span>
                                        <?php endif; ?>
                                    </span>
                                </span>
                                <span style="color: #BBC7D8; font-size: 20px;">&rsaquo;</span>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <?php if (!empty($has_reconnect_entitlement) && in_array($target_exam ?? '', ['JEE', 'NEET'], true)): ?>
                    <p class="mini" style="margin: 14px 0 0 0; color: #BBC7D8; font-size: 13px;">Showing subjects included in your access.</p>
                <?php elseif (!empty($has_reconnect_entitlement)): ?>
                    <p class="mini" style="margin: 14px 0 0 0; color: #BBC7D8; font-size: 13px;">Target exam not configured. Showing available subjects.</p>
                <?php elseif (!empty($courses)): ?>
                    <p class="mini" style="margin: 14px 0 0 0; color: #BBC7D8; font-size: 13px;">Showing subjects for your enrolled courses.</p>
                <?php else: ?>
                    <p class="mini" style="margin: 14px 0 0 0; color: #BBC7D8; font-size: 13px;">No active course entitlements found.</p>
                <?php endif; ?>
            </div>

            <?php $renderConstellationSection('fv'); ?>

            <?php if (!empty($unmappedCourses)): ?>
                <!-- Courses awaiting academic mapping (Honest distinct section) -->
                <div class="cnm-unmapped-courses-area" style="margin-bottom: 24px;">
                    <h3 style="font-size: 15px; font-weight: 700; color: #BBC7D8; margin: 0 0 10px 0;">Courses awaiting academic mapping</h3>
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <?php foreach ($unmappedCourses as $uc): ?>
                            <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: #0B1220; border: 1px dashed #3B4F6B; border-radius: 8px; gap: 12px; flex-wrap: wrap;">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <span style="width: 30px; height: 30px; border-radius: 6px; background: rgba(255,255,255,0.05); color: #BBC7D8; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                        <?php echo $renderReconnectSvg('unmapped'); ?>
                                    </span>
                                    <div>
                                        <strong style="color: #F4F7FC; font-size: 14px;"><?php echo esc_html($uc['title']); ?></strong>
                                        <div style="font-size: 11.5px; color: #fbbf24; margin-top: 2px;">Academic mapping pending · <?php echo (int) $uc['chapters_count']; ?> chapter<?php echo (int) $uc['chapters_count'] === 1 ? '' : 's'; ?></div>
                                    </div>
                                </div>
                                <a href="<?php echo esc_url($uc['course_url']); ?>" class="btn" style="min-height: 40px; padding: 8px 14px; font-size: 13px; color: #F4F7FC; border: 1px solid #2B3B52; text-decoration: none; border-radius: 6px; display: inline-flex; align-items: center;">
                                    View outline &rsaquo;
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card" style="margin-bottom: 24px; padding: 22px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
                <div>
                    <h2 style="margin: 0 0 6px 0; font-size: 18px; font-weight: 700;">Need help choosing?</h2>
                    <p class="mini" style="margin: 0; color: #BBC7D8; font-size: 13.5px;">Your topic ratings and study plan can help you choose a starting point.</p>
                </div>
                <div style="display: flex; gap: 14px; align-items: center; flex-wrap: wrap;">
                    <a href="<?php echo esc_url(site_url('/dashboard/refocus/rank-snapshot')); ?>" class="btn" style="min-height: 44px; padding: 10px 18px; font-size: 14px;">Open Rank Snapshot</a>
                    <?php if (!empty($chapterMapUrl)): ?>
                        <a href="<?php echo esc_url($chapterMapUrl); ?>" style="color: #38bdf8; font-size: 13.5px; text-decoration: underline;">Browse all available chapters</a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- How a Lesson Works (Desktop Grid / Mobile Details) -->
            <div class="card" style="margin-bottom: 28px; padding: 24px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px;">
                <h2 style="margin: 0 0 16px 0; font-size: 18px; font-weight: 700;">How a lesson works</h2>
                <div class="cnm-desktop-how-works" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px;">
                    <div style="display: flex; align-items: center; gap: 12px; background: #070E1B; padding: 14px; border-radius: 10px; border: 1px solid #2B3B52;">
                        <span style="width: 32px; height: 32px; border-radius: 50%; border: 2px solid #F2B84B; color: #F2B84B; display: inline-flex; align-items: center; justify-content: center; font-weight: 800; font-size: 14px; flex-shrink: 0;">1</span>
                        <span style="color: #F4F7FC; font-size: 14px; font-weight: 500;">Watch the animated explanation</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 12px; background: #070E1B; padding: 14px; border-radius: 10px; border: 1px solid #2B3B52;">
                        <span style="width: 32px; height: 32px; border-radius: 50%; border: 2px solid #F2B84B; color: #F2B84B; display: inline-flex; align-items: center; justify-content: center; font-weight: 800; font-size: 14px; flex-shrink: 0;">2</span>
                        <span style="color: #F4F7FC; font-size: 14px; font-weight: 500;">Explore the visual</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 12px; background: #070E1B; padding: 14px; border-radius: 10px; border: 1px solid #2B3B52;">
                        <span style="width: 32px; height: 32px; border-radius: 50%; border: 2px solid #F2B84B; color: #F2B84B; display: inline-flex; align-items: center; justify-content: center; font-weight: 800; font-size: 14px; flex-shrink: 0;">3</span>
                        <span style="color: #F4F7FC; font-size: 14px; font-weight: 500;">Check the concept</span>
                    </div>
                </div>
            </div>

        <?php else: ?>
            <!-- Returning-Student State (Matches Approved Board 2) -->
            <div class="title-row" style="margin-bottom: 20px;">
                <div>
                    <div class="eyebrow" style="color: #F2B84B; font-size: 12px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; margin-bottom: 6px;">CNM RECONNECT · CONCEPT LEARNING</div>
                    <h1 style="font-size: 28px; font-weight: 800; margin: 0 0 6px 0; color: #F4F7FC;">Build a clear understanding</h1>
                    <p style="font-size: 15px; color: #BBC7D8; margin: 0;">Animated lessons, visual explanations and checks that help ideas make sense.</p>
                </div>
            </div>

            <?php $renderMomentumStrip(); ?>

            <!-- Quick Concept Search Bar -->
            <div style="margin-bottom: 24px;">
                <div style="position: relative; display: flex; align-items: center;">
                    <span style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: #8A99AD; pointer-events: none;">
                        <?php echo $renderReconnectSvg('search'); ?>
                    </span>
                    <input type="search" id="cnm-home-concept-search" placeholder="Find a concept or chapter..." aria-label="Find a concept or chapter" style="width: 100%; box-sizing: border-box; background: #111A2B; color: #F4F7FC; border: 1px solid #2B3B52; border-radius: 10px; padding: 12px 18px 12px 44px; font-size: 14.5px; min-height: 48px;">
                </div>
            </div>

            <?php if (($resume_status ?? 'ok') === 'unavailable'): ?>
                <!-- Resume Selection Unavailable Banner (Honest failure state) -->
                <section class="card cnm-resume-unavailable-card" style="margin-bottom: 28px; padding: 20px; background: #111A2B; border: 1px solid rgba(239,68,68,0.3); border-radius: 14px;">
                    <div style="display: flex; align-items: center; gap: 14px;">
                        <span style="color: #F87171; display: inline-flex; align-items: center; font-size: 20px;"><?php echo $renderReconnectSvg('info'); ?></span>
                        <div>
                            <strong style="color: #F4F7FC; font-size: 15px;">Continue Learning is temporarily unavailable.</strong>
                            <p style="margin: 4px 0 0; color: #BBC7D8; font-size: 13px;">Your saved learning progress is safe and will reappear shortly. You can continue exploring your subjects below.</p>
                        </div>
                    </div>
                </section>
            <?php elseif ($continueLesson):
                $resumeSec = (int) ($continueLesson['resume_position_seconds'] ?? $continueLesson['last_position_seconds'] ?? 0);
                $durSec = max(1, (int) ($continueLesson['duration_seconds'] ?? 600));
                $resumePct = $durSec > 0 ? min(100, max($resumeSec > 0 ? 3 : 0, (int) round(($resumeSec / $durSec) * 100))) : 0;
                $lessonUrl = site_url('/dashboard/courses/lesson/' . (int) $continueLesson['id']);
                $exactMomentUrl = $resumeSec > 0 ? add_query_arg('t', $resumeSec, $lessonUrl) : $lessonUrl;
                $focusBlockUrl = add_query_arg([
                    'lesson_id'   => (int) $continueLesson['id'],
                    'topic_title' => rawurlencode((string) ($continueLesson['title'] ?? 'Concept Study')),
                    'return_to'   => 'reconnect_home',
                ], site_url('/dashboard/refocus/focus-blocks'));
            ?>
                <!-- CONTINUE LEARNING Glassmorphic "Resume Exact Moment" Hero Banner (Approved Board 2 + Wave 1 Upgrade) -->
                <section class="card cnm-rcx-hero-glass" id="cnm-reconnect-continue-card" style="margin-bottom: 28px; padding: 24px;">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 24px; align-items: center;">
                        <div class="cnm-concept-stage-visual" style="background: #070E1B; border: 1px solid #2B3B52; border-radius: 10px; padding: 20px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 128px;">
                            <?php if (!empty($continueLesson['thumbnail_url'])): ?>
                                <img src="<?php echo esc_url($continueLesson['thumbnail_url']); ?>" alt="<?php echo esc_attr($continueLesson['title']); ?>" style="max-width: 100%; border-radius: 8px; max-height: 140px; object-fit: cover;">
                            <?php else: ?>
                                <div style="width: 44px; height: 44px; border-radius: 10px; background: rgba(242,184,75,0.14); border: 1px solid rgba(242,184,75,0.35); color: #F2B84B; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 8px;">
                                    <?php echo $renderReconnectSvg('play'); ?>
                                </div>
                                <div style="color: #F2B84B; font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 4px;">Exact Moment Saved</div>
                                <div style="font-size: 12.5px; color: #BBC7D8;">Deep-linked at <?php echo esc_html($formatMmSs($resumeSec)); ?> · <?php echo (int) $resumePct; ?>% elapsed</div>
                            <?php endif; ?>
                        </div>
                        <div>
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 10px;">
                                <span class="tag gold" style="display: inline-block; font-size: 11px; padding: 3px 8px; font-weight: 700; letter-spacing: 0.06em;">CONTINUE LEARNING</span>
                                <span class="cnm-rcx-roi-badge is-cyan">⚡ Resume Exact Moment · <?php echo esc_html($formatMmSs($resumeSec)); ?></span>
                            </div>
                            <h2 id="cnm-reconnect-hero-title" style="margin: 0 0 6px 0; font-size: 22px; font-weight: 800; color: #F4F7FC;"><?php echo esc_html($continueLesson['title']); ?></h2>
                            <p class="mini" style="margin: 0 0 12px 0; color: #BBC7D8; font-size: 14px;">
                                <?php echo esc_html(($continueLesson['subject_name'] ?? 'Physics') . ' · ' . $continueLesson['section_title']); ?>
                            </p>
                            <div style="font-size: 13.5px; color: #F4F7FC; margin-bottom: 6px; display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                                <span style="display: inline-flex; align-items: center; gap: 6px;">
                                    <span style="color: #F2B84B; display: inline-flex; align-items: center;"><?php echo $renderReconnectSvg('play'); ?></span>
                                    <span>Resume at <strong><?php echo esc_html($formatMmSs($resumeSec)); ?></strong> of <?php echo esc_html($formatMmSs($durSec)); ?></span>
                                </span>
                                <span style="font-size: 12px; color: #9FB0C7; font-weight: 700;"><?php echo (int) $resumePct; ?>% through lecture</span>
                            </div>
                            <div class="cnm-rcx-moment-track" role="progressbar" aria-valuenow="<?php echo (int) $resumePct; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Lecture playback progress" style="margin-bottom: 14px;">
                                <div class="cnm-rcx-moment-fill" style="width: <?php echo (int) $resumePct; ?>%;"></div>
                            </div>
                            <?php if (!empty($linked_mission)): ?>
                                <div style="font-size: 13.5px; color: #BBC7D8; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                                    <span style="color: #38BDF8; display: inline-flex; align-items: center;"><?php echo $renderReconnectSvg('calendar'); ?></span>
                                    <span>Linked to today's mission</span>
                                    <a href="<?php echo esc_url($linked_mission['view_url']); ?>" style="color: #38bdf8; text-decoration: underline; margin-left: 4px;">View mission</a>
                                </div>
                            <?php else: ?>
                                <div style="margin-bottom: 14px;"></div>
                            <?php endif; ?>
                            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                                <a href="<?php echo esc_url($exactMomentUrl); ?>" id="cnm-btn-resume-exact-moment" class="btn primary" style="min-height: 44px; padding: 10px 20px; font-size: 14px; font-weight: 800; display: inline-flex; align-items: center; gap: 8px;">
                                    <?php echo $renderReconnectSvg('play'); ?> Resume Exact Moment (<?php echo esc_html($formatMmSs($resumeSec)); ?>)
                                </a>
                                <a href="<?php echo esc_url($lessonUrl); ?>" class="btn" style="min-height: 44px; padding: 10px 16px; font-size: 13.5px; display: inline-flex; align-items: center; gap: 8px;">
                                    Open lesson
                                </a>
                                <a href="<?php echo esc_url($focusBlockUrl); ?>" class="btn" style="min-height: 44px; padding: 10px 16px; font-size: 13.5px; display: inline-flex; align-items: center; gap: 8px;">
                                    <?php echo $renderReconnectSvg('focus'); ?> Study in a Focus Block
                                </a>
                            </div>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <?php $renderConstellationSection('returning'); ?>

            <!-- Your Subjects Section (Canonical Subjects) -->
            <div class="section-head" style="margin-bottom: 14px;">
                <h2 style="font-size: 20px; font-weight: 700;">Your subjects</h2>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; margin-bottom: 28px;">
                <?php foreach ($subjectMap as $subjKey => $subjInfo):
                    $subjName = $subjInfo['name'] ?? 'Subject';
                    $subjFilterKey = strtolower((string) $subjName);
                    $iconKey = $subjInfo['icon_key'] ?? 'physics';
                    $targetCourse = $subjInfo['primary_course'] ?? null;
                    $targetCourseId = $targetCourse ? (int) $targetCourse['id'] : 0;
                    $subjUrl = $targetCourseId > 0
                        ? site_url('/dashboard/courses/' . $targetCourseId)
                        : site_url('/dashboard/courses?subject=' . rawurlencode($subjInfo['key'] ?? ''));
                    $isPublished = !empty($subjInfo['content_published']);
                    $sTel = $subjectTelemetry[$subjFilterKey] ?? ['total_lessons' => 0, 'viewed_lessons' => 0, 'total_seconds' => 0];
                    $sTotalLessons = (int) ($sTel['total_lessons'] ?? 0);
                    $sViewedLessons = (int) ($sTel['viewed_lessons'] ?? 0);
                    $sPct = $sTotalLessons > 0 ? min(100, (int) round(($sViewedLessons / $sTotalLessons) * 100)) : 0;
                    $sEstMin = (int) ($sTel['total_seconds'] ?? 0) > 0 ? max(1, (int) ceil(((int) $sTel['total_seconds']) / 60)) : 0;
                    $sRingCol = ($sPct >= 100 && $sTotalLessons > 0) ? '#34D399' : ($sPct > 0 ? '#F2B84B' : '#38BDF8');
                ?>
                    <div class="card cnm-rcx-subject-card" data-rcx-subj="<?php echo esc_attr($subjFilterKey); ?>" style="padding: 18px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 12px; display: flex; flex-direction: column; justify-content: space-between; gap: 14px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                            <div style="min-width: 0;">
                                <span style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
                                    <span style="display: inline-flex; align-items: center; justify-content: center; color: #38bdf8;"><?php echo $renderReconnectSvg($iconKey); ?></span>
                                    <strong style="font-size: 16px; color: #F4F7FC;"><?php echo esc_html($subjName); ?></strong>
                                </span>
                                <span class="mini" style="color: #BBC7D8; display: block;">
                                    <?php if ($isPublished): ?>
                                        <?php echo (int) $subjInfo['chapters_count']; ?> chapter<?php echo (int) $subjInfo['chapters_count'] === 1 ? '' : 's'; ?> · <?php echo esc_html($sViewedLessons . '/' . $sTotalLessons . ' viewed'); ?>
                                    <?php else: ?>
                                        <span style="color: #fbbf24;">Coming soon</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <?php if ($isPublished): ?>
                                <?php echo $renderProgressRingSvg($sPct, $sRingCol); ?>
                            <?php endif; ?>
                        </div>
                        <?php if ($isPublished): ?>
                            <div class="cnm-rcx-roi-row">
                                <span class="cnm-rcx-roi-badge">⚡ High-Yield Core</span>
                                <span class="cnm-rcx-roi-badge is-cyan"><?php echo $sEstMin > 0 ? esc_html('~' . $sEstMin . 'm total') : 'Self-paced'; ?></span>
                            </div>
                        <?php endif; ?>
                        <a href="<?php echo esc_url($subjUrl); ?>" class="btn" style="width: 100%; justify-content: center; min-height: 44px; font-size: 13.5px;">
                            Browse chapters &rsaquo;
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (!empty($unmappedCourses)): ?>
                <!-- Courses awaiting academic mapping (Honest distinct section) -->
                <div class="cnm-unmapped-courses-area" style="margin-bottom: 28px;">
                    <h3 style="font-size: 15px; font-weight: 700; color: #BBC7D8; margin: 0 0 10px 0;">Courses awaiting academic mapping</h3>
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <?php foreach ($unmappedCourses as $uc): ?>
                            <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: #0B1220; border: 1px dashed #3B4F6B; border-radius: 8px; gap: 12px; flex-wrap: wrap;">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <span style="width: 30px; height: 30px; border-radius: 6px; background: rgba(255,255,255,0.05); color: #BBC7D8; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                        <?php echo $renderReconnectSvg('unmapped'); ?>
                                    </span>
                                    <div>
                                        <strong style="color: #F4F7FC; font-size: 14px;"><?php echo esc_html($uc['title']); ?></strong>
                                        <div style="font-size: 11.5px; color: #fbbf24; margin-top: 2px;">Academic mapping pending · <?php echo (int) $uc['chapters_count']; ?> chapter<?php echo (int) $uc['chapters_count'] === 1 ? '' : 's'; ?></div>
                                    </div>
                                </div>
                                <a href="<?php echo esc_url($uc['course_url']); ?>" class="btn" style="min-height: 40px; padding: 8px 14px; font-size: 13px; color: #F4F7FC; border: 1px solid #2B3B52; text-decoration: none; border-radius: 6px; display: inline-flex; align-items: center;">
                                    View outline &rsaquo;
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Revisit with a Purpose Section -->
            <div class="section-head" style="margin-bottom: 14px;">
                <h2 style="font-size: 20px; font-weight: 700;">Revisit with a purpose</h2>
            </div>
            <div class="card" style="padding: 18px; margin-bottom: 28px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px; display: flex; flex-direction: column; gap: 12px;">
                <?php if ($bookmarksStatus === 'unavailable'): ?>
                    <div style="padding: 12px 14px; background: rgba(245,158,11,0.1); border: 1px solid rgba(245,158,11,0.3); border-radius: 8px; color: #fbbf24; font-size: 13px;">
                        Saved moments temporarily unavailable.
                    </div>
                <?php elseif (!empty($recentBookmarks)): ?>
                    <?php foreach (array_slice($recentBookmarks, 0, 2) as $bm):
                        $bmSec = (int) ($bm['timestamp_seconds'] ?? 0);
                        $bmUrl = site_url('/dashboard/courses/lesson/' . (int) $bm['lesson_id'] . '?t=' . $bmSec);
                    ?>
                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; gap: 12px; flex-wrap: wrap;">
                            <div>
                                <span style="color: #F2B84B; margin-right: 8px; display: inline-flex; align-items: center; vertical-align: middle;"><?php echo $renderReconnectSvg('play'); ?></span>
                                <strong style="color: #F4F7FC; font-size: 14px;"><?php echo esc_html($bm['title'] ?? 'Saved moment'); ?></strong>
                                <span class="mini" style="margin-left: 8px; color: #BBC7D8;">Saved video moment · <?php echo esc_html($formatMmSs($bmSec)); ?></span>
                            </div>
                            <a href="<?php echo esc_url($bmUrl); ?>" class="btn" style="min-height: 40px; padding: 8px 14px; font-size: 13px;">Open moment &rsaquo;</a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <?php if (empty($isParentReadOnly)): ?>
                    <?php if ($doubtsStatus === 'unavailable'): ?>
                        <div style="padding: 12px 14px; background: rgba(245,158,11,0.1); border: 1px solid rgba(245,158,11,0.3); border-radius: 8px; color: #fbbf24; font-size: 13px;">
                            Recent doubts temporarily unavailable.
                        </div>
                    <?php elseif (!empty($recentDoubts)): ?>
                        <?php foreach (array_slice($recentDoubts, 0, 2) as $dt):
                            $dtSec = (int) ($dt['timestamp_seconds'] ?? 0);
                            $dtUrl = site_url('/dashboard/courses/lesson/' . (int) $dt['lesson_id'] . '?t=' . $dtSec . '&open_drawer=doubts');
                        ?>
                            <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; gap: 12px; flex-wrap: wrap;">
                                <div>
                                    <span style="color: #38bdf8; margin-right: 8px; display: inline-flex; align-items: center; vertical-align: middle;"><?php echo $renderReconnectSvg('question'); ?></span>
                                    <strong style="color: #F4F7FC; font-size: 14px;"><?php echo esc_html(wp_trim_words((string) ($dt['question_text'] ?? 'Concept doubt'), 8)); ?></strong>
                                    <span class="mini" style="margin-left: 8px; color: #F2B84B;">You marked Still unclear · <?php echo esc_html($formatMmSs($dtSec)); ?></span>
                                </div>
                                <a href="<?php echo esc_url($dtUrl); ?>" class="btn" style="min-height: 44px; padding: 8px 14px; font-size: 13px;">Revisit concept &rsaquo;</a>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($bookmarksStatus === 'ok' && $doubtsStatus === 'ok' && empty($recentBookmarks) && empty($recentDoubts)): ?>
                    <p class="mini" style="margin: 0; color: #BBC7D8;">No saved moments or doubts recorded yet. Star video moments while watching lessons to save them here.</p>
                <?php endif; ?>

                <div style="margin-top: 6px;">
                    <a href="<?php echo esc_url(site_url('/dashboard/courses/revisit')); ?>" id="cnm-home-view-revisit-list-link" style="min-height: 44px; min-width: 44px; padding: 6px 8px; margin-left: -8px; border-radius: 8px; color: #38bdf8; font-size: 13.5px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; box-sizing: border-box;">
                        View My Revisit List &rsaquo;
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- TAB 2: CONCEPT LIBRARY (With Honest No-Results State per Board 4) -->
    <div id="cnm-reconnect-tab-library" class="cnm-reconnect-tab-panel" style="display: none;">
        <div class="title-row" style="margin-bottom: 20px;">
            <div>
                <div class="eyebrow" style="color: #F2B84B; font-size: 12px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; margin-bottom: 4px;">CNM RECONNECT</div>
                <h2 style="font-size: 24px; font-weight: 800; margin: 0 0 6px 0;">Concept Library</h2>
                <p style="color: #BBC7D8; margin: 0; font-size: 14.5px;">Find an explanation across your accessible subjects and chapters.</p>
            </div>
        </div>
        <div style="display: flex; gap: 12px; margin-bottom: 20px; flex-wrap: wrap;">
            <div style="position: relative; flex: 1; min-width: 220px;">
                <span style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #8A99AD; pointer-events: none;">
                    <?php echo $renderReconnectSvg('search'); ?>
                </span>
                <input type="search" id="cnm-library-search-input" placeholder="Search concept or chapter..." aria-label="Search concept library" style="width: 100%; box-sizing: border-box; background: #111A2B; color: #F4F7FC; border: 1px solid #2B3B52; border-radius: 10px; padding: 12px 16px 12px 42px; font-size: 14px; min-height: 48px;">
            </div>
            <select id="cnm-library-subject-filter" aria-label="Filter by subject" style="background: #111A2B; color: #F4F7FC; border: 1px solid #2B3B52; border-radius: 10px; padding: 12px 16px; font-size: 14px; min-height: 48px;">
                <option value="all">All subjects</option>
                <?php foreach ($subjectMap as $sKey => $sInfo): ?>
                    <option value="<?php echo esc_attr(strtolower($sInfo['name'] ?? '')); ?>"><?php echo esc_html($sInfo['name'] ?? ''); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div id="cnm-library-results-list" style="display: flex; flex-direction: column; gap: 12px;">
            <?php foreach ($allConcepts as $concept): ?>
                <div class="card cnm-library-concept-row" data-title="<?php echo esc_attr(strtolower($concept['lesson_title'] . ' ' . $concept['chapter_title'])); ?>" data-subject="<?php echo esc_attr(strtolower($concept['subject_name'])); ?>" style="padding: 16px 20px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 10px; display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap;">
                    <div>
                        <div style="font-size: 12px; color: #F2B84B; font-weight: 600; margin-bottom: 4px;"><?php echo esc_html($concept['subject_name'] . ' · ' . $concept['chapter_title']); ?></div>
                        <strong style="font-size: 16px; color: #F4F7FC;"><?php echo esc_html($concept['lesson_title']); ?></strong>
                        <span class="mini" style="margin-left: 8px; color: #BBC7D8;"><?php echo esc_html($formatMmSs($concept['duration'])); ?></span>
                    </div>
                    <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $concept['lesson_id'])); ?>" class="btn primary" style="min-height: 44px; padding: 8px 18px; display: inline-flex; align-items: center; gap: 6px;">
                        <?php echo $renderReconnectSvg('play'); ?> Open lesson
                    </a>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Honest No-Results State (Matches Approved Board 4) -->
        <div id="cnm-library-no-results" class="card" style="display: <?php echo empty($allConcepts) ? 'block' : 'none'; ?>; text-align: center; padding: 48px 24px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px; margin-top: 14px;">
            <div style="font-size: 32px; margin-bottom: 10px; color: #38BDF8; display: inline-flex; align-items: center; justify-content: center;">
                <?php echo $renderReconnectSvg('search'); ?>
            </div>
            <h3 style="margin: 0 0 6px 0; color: #F4F7FC; font-size: 18px;">No resources match.</h3>
            <p class="mini" style="margin: 0 0 20px 0; color: #BBC7D8;">Try a different keyword or clear the filters.</p>
            <div style="display: flex; flex-direction: column; gap: 10px; max-width: 280px; margin: 0 auto;">
                <button type="button" id="cnm-btn-clear-library-filters" class="btn primary" style="width: 100%; justify-content: center; min-height: 44px; font-weight: 700;">Clear filters</button>
                <button type="button" id="cnm-btn-edit-library-search" class="btn" style="width: 100%; justify-content: center; min-height: 44px;">Edit search</button>
                <?php if (!empty($chapterMapUrl)): ?>
                    <a href="<?php echo esc_url($chapterMapUrl); ?>" style="color: #38bdf8; font-size: 13.5px; text-decoration: none; margin-top: 6px;">Browse chapters &rarr;</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TAB 3: MY REVISIT LIST -->
    <div id="cnm-reconnect-tab-revisit" class="cnm-reconnect-tab-panel" style="display: none;">
        <div class="title-row" style="margin-bottom: 20px;">
            <div>
                <div class="eyebrow" style="color: #F2B84B; font-size: 12px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; margin-bottom: 4px;">CNM RECONNECT</div>
                <h2 style="font-size: 24px; font-weight: 800; margin: 0 0 6px 0;">My Revisit List</h2>
                <p style="color: #BBC7D8; margin: 0; font-size: 14.5px;">Timestamped moments and concept references you saved for revision.</p>
            </div>
        </div>
        <?php if ($bookmarksStatus === 'unavailable'): ?>
            <div class="card" style="padding: 24px; background: rgba(245,158,11,0.1); border: 1px solid rgba(245,158,11,0.3); border-radius: 12px; color: #fbbf24;">
                Saved revisit moments temporarily unavailable.
            </div>
        <?php elseif (empty($recentBookmarks)): ?>
            <div class="card" style="padding: 48px 24px; text-align: center; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px;">
                <h3 style="margin: 0 0 6px 0;">No saved moments yet</h3>
                <p class="mini" style="margin: 0; color: #BBC7D8;">Use "Save moment" while watching any concept lesson to bookmark exact timestamps for quick revision.</p>
            </div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <?php foreach ($recentBookmarks as $bm):
                    $bmSec = (int) ($bm['timestamp_seconds'] ?? 0);
                    $bmUrl = site_url('/dashboard/courses/lesson/' . (int) $bm['lesson_id'] . '?t=' . $bmSec);
                ?>
                    <div class="card" style="padding: 16px 20px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 10px; display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap;">
                        <div>
                            <div style="font-size: 12px; color: #F2B84B; font-weight: 600; margin-bottom: 4px;"><?php echo esc_html(($bm['course_title'] ?? 'Course') . ' · ' . ($bm['lesson_title'] ?? 'Lesson')); ?></div>
                            <strong style="font-size: 16px; color: #F4F7FC;"><?php echo esc_html($bm['title'] ?? 'Saved moment'); ?></strong>
                            <span class="tag gold" style="margin-left: 8px;"><?php echo esc_html($formatMmSs($bmSec)); ?></span>
                        </div>
                        <a href="<?php echo esc_url($bmUrl); ?>" class="btn primary" style="min-height: 44px; padding: 8px 18px; display: inline-flex; align-items: center; gap: 6px;">
                            <?php echo $renderReconnectSvg('play'); ?> Open at <?php echo esc_html($formatMmSs($bmSec)); ?> &rsaquo;
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- TAB 4: DOUBTS -->
    <div id="cnm-reconnect-tab-doubts" class="cnm-reconnect-tab-panel" style="display: none;">
        <div class="title-row" style="margin-bottom: 20px;">
            <div>
                <div class="eyebrow" style="color: #F2B84B; font-size: 12px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; margin-bottom: 4px;">CNM RECONNECT</div>
                <h2 style="font-size: 24px; font-weight: 800; margin: 0 0 6px 0;">Your Timestamped Doubts</h2>
                <p style="color: #BBC7D8; margin: 0; font-size: 14.5px;">Questions linked to exact moments in your concept lectures.</p>
            </div>
        </div>
        <?php if ($doubtsStatus === 'unavailable'): ?>
            <div class="card" style="padding: 24px; background: rgba(245,158,11,0.1); border: 1px solid rgba(245,158,11,0.3); border-radius: 12px; color: #fbbf24;">
                Recent doubts temporarily unavailable.
            </div>
        <?php elseif (empty($recentDoubts)): ?>
            <div class="card" style="padding: 48px 24px; text-align: center; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px;">
                <h3 style="margin: 0 0 6px 0;">No doubts recorded yet</h3>
                <p class="mini" style="margin: 0; color: #BBC7D8;">Click "Ask about this moment" in any concept lecture to capture the exact video timestamp with your question.</p>
            </div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <?php foreach ($recentDoubts as $dt):
                    $dtSec = (int) ($dt['timestamp_seconds'] ?? 0);
                    $dtUrl = site_url('/dashboard/courses/lesson/' . (int) $dt['lesson_id'] . '?t=' . $dtSec . '&open_drawer=doubts');
                    $dtStatus = strtolower((string) ($dt['status'] ?? 'submitted'));
                ?>
                    <div class="card" style="padding: 16px 20px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 10px; display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap;">
                        <div>
                            <div style="font-size: 12px; color: #BBC7D8; margin-bottom: 4px;"><?php echo esc_html(($dt['course_title'] ?? 'Course') . ' · ' . ($dt['lesson_title'] ?? 'Lesson')); ?> · <strong style="color: #F2B84B;"><?php echo esc_html($formatMmSs($dtSec)); ?></strong></div>
                            <strong style="font-size: 15px; color: #F4F7FC;"><?php echo esc_html($dt['question_text'] ?? ''); ?></strong>
                            <span class="tag <?php echo $dtStatus === 'resolved' ? 'green' : ($dtStatus === 'answered' ? 'gold' : ''); ?>" style="margin-left: 8px;"><?php echo esc_html(ucfirst($dtStatus)); ?></span>
                        </div>
                        <a href="<?php echo esc_url($dtUrl); ?>" class="btn" style="min-height: 44px; padding: 8px 18px;">Open in lesson &rsaquo;</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var panels = {
        home: document.getElementById('cnm-reconnect-tab-home'),
        library: document.getElementById('cnm-reconnect-tab-library'),
        revisit: document.getElementById('cnm-reconnect-tab-revisit'),
        doubts: document.getElementById('cnm-reconnect-tab-doubts')
    };

    function activateTab(tabKey) {
        Object.keys(panels).forEach(function(k) {
            if (panels[k]) {
                panels[k].style.display = (k === tabKey) ? 'block' : 'none';
            }
        });
    }

    // Auto-switch to view specified in URL query (e.g. ?view=library)
    var urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('view')) {
        var v = urlParams.get('view');
        if (panels[v]) {
            activateTab(v);
        }
    }

    var tabLinks = document.querySelectorAll('.cnm-reconnect-tab-btn');
    tabLinks.forEach(function(link) {
        link.addEventListener('click', function(e) {
            var targetTab = this.getAttribute('data-tab');
            if (targetTab && panels[targetTab]) {
                e.preventDefault();
                activateTab(targetTab);
                window.history.pushState(null, '', '?view=' + targetTab);
            }
        });
    });

    var homeSearch = document.getElementById('cnm-home-concept-search');
    var libSearch = document.getElementById('cnm-library-search-input');
    var libSubj = document.getElementById('cnm-library-subject-filter');
    var rows = document.querySelectorAll('.cnm-library-concept-row');
    var noRes = document.getElementById('cnm-library-no-results');

    function filterConceptLibrary() {
        var q = (libSearch ? libSearch.value : '').trim().toLowerCase();
        var s = libSubj ? libSubj.value : 'all';
        var visibleCount = 0;
        rows.forEach(function(r) {
            var rTitle = r.getAttribute('data-title') || '';
            var rSubj = r.getAttribute('data-subject') || '';
            var matchQ = !q || rTitle.indexOf(q) !== -1;
            var matchS = (s === 'all') || (rSubj === s);
            if (matchQ && matchS) {
                r.style.display = 'flex';
                visibleCount++;
            } else {
                r.style.display = 'none';
            }
        });
        if (noRes) {
            noRes.style.display = (visibleCount === 0) ? 'block' : 'none';
        }
    }

    if (homeSearch) {
        homeSearch.addEventListener('input', function() {
            if (this.value.trim() !== '') {
                activateTab('library');
                if (libSearch) {
                    libSearch.value = this.value;
                    libSearch.focus();
                    filterConceptLibrary();
                }
            }
        });
    }

    if (libSearch) libSearch.addEventListener('input', filterConceptLibrary);
    if (libSubj) libSubj.addEventListener('change', filterConceptLibrary);

    var clearBtn = document.getElementById('cnm-btn-clear-library-filters');
    if (clearBtn) {
        clearBtn.addEventListener('click', function() {
            if (libSearch) libSearch.value = '';
            if (libSubj) libSubj.value = 'all';
            filterConceptLibrary();
        });
    }
    var editBtn = document.getElementById('cnm-btn-edit-library-search');
    if (editBtn) {
        editBtn.addEventListener('click', function() {
            if (libSearch) libSearch.focus();
        });
    }

    // Interactive Subject Filter Pills for Concept Mastery Constellation & Subject Cards
    document.addEventListener('click', function(e) {
        var pill = e.target.closest('.cnm-rcx-subject-pill');
        if (!pill) return;
        var filterVal = (pill.getAttribute('data-rcx-subj-filter') || 'all').toLowerCase();
        var homePanel = document.getElementById('cnm-reconnect-tab-home');
        if (!homePanel) return;

        homePanel.querySelectorAll('.cnm-rcx-subject-pill').forEach(function(btn) {
            var active = (btn.getAttribute('data-rcx-subj-filter') || 'all').toLowerCase() === filterVal;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        homePanel.querySelectorAll('.cnm-rcx-constellation-shell').forEach(function(shell) {
            var nodes = shell.querySelectorAll('.cnm-rcx-constellation-node');
            var visibleNodes = 0;
            nodes.forEach(function(node) {
                var nSubj = (node.getAttribute('data-rcx-subj') || '').toLowerCase();
                var show = (filterVal === 'all' || nSubj === filterVal);
                node.style.display = show ? 'flex' : 'none';
                if (show) visibleNodes++;
            });
            var emptyNotice = shell.querySelector('.cnm-rcx-constellation-empty');
            if (emptyNotice && nodes.length > 0) {
                emptyNotice.style.display = (visibleNodes === 0) ? 'block' : 'none';
            }
        });

        homePanel.querySelectorAll('.cnm-rcx-subject-card, .cnm-fv-subject-card').forEach(function(card) {
            var cSubj = (card.getAttribute('data-rcx-subj') || '').toLowerCase();
            var show = (filterVal === 'all' || cSubj === filterVal);
            card.style.display = show ? 'flex' : 'none';
        });
    });
});
</script>
