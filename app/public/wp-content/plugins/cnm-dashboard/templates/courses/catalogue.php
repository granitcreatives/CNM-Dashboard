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

// Student-facing label sanitizer (strips internal QA/code prefixes without mutating DB)
$cleanRcxLabel = static function (string $raw, string $fallback = '', bool $stripSec = false): string {
    $clean = trim(strip_tags($raw));
    $clean = preg_replace('/\s*[\(\[]\s*(?:Founder\s+Demo|All\s+\d+\s+Programs|Demo|QA|Test)[^)\]]*[\)\]]\s*/i', ' ', $clean) ?? $clean;
    $clean = preg_replace('/^(?:RF\d+[A-Z]?|QA\d*|TEST[-_\s]*\d*)[\s:._-]+/i', '', $clean) ?? $clean;
    if ($stripSec) {
        $clean = preg_replace('/^Section\s+\d+\s*:\s*/i', '', $clean) ?? $clean;
    }
    $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);
    if ($clean === '' || preg_match('/^(?:P\d+|C\d+|B\d+|M\d+)$/i', $clean)) {
        return $fallback !== '' ? $fallback : $clean;
    }
    return $clean;
};

// Build flat searchable concept library AND truthful Concept Mastery Constellation nodes from accessible courses
$allConcepts = [];
$constellationChapters = [];
$subjectTelemetry = [];
$reconciledExtraViewed = 0;

foreach ($courses as $c) {
    $cid = (int) ($c['id'] ?? 0);
    $outline = $courseOutlines[$cid] ?? $c;
    $subjName = trim((string) ($outline['subject_name'] ?? $c['subject_name'] ?? 'General'));
    $subjDisplay = ($subjName === '' || strcasecmp($subjName, 'General') === 0) ? 'Concept Module' : $subjName;
    $subjFilterKey = strtolower($subjName !== '' ? $subjName : 'general');
    $cleanCourseTitle = $cleanRcxLabel((string) ($c['title'] ?? ''), 'Concept Course');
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
        $cleanSecTitle = $cleanRcxLabel((string) ($sec['title'] ?? $cleanCourseTitle), 'Concept Chapter', true);

        foreach ($secLessons as $les) {
            $lDur = (int) ($les['duration_seconds'] ?? 0);
            $lRes = (int) ($les['resume_position_seconds'] ?? $les['last_position_seconds'] ?? 0);
            $lWatched = (float) ($les['watched_seconds'] ?? 0);
            $lDone = !empty($les['is_completed']);
            $lViewed = !empty($les['is_viewed']) || $lDone || $lWatched > 0;
            if ($lViewed) {
                $secViewed++;
            } elseif ($lRes > 0) {
                $secInProgress++;
            }
            $secDurationSec += max(0, $lDur);

            $allConcepts[] = [
                'lesson_id'       => (int) $les['id'],
                'lesson_title'    => $cleanRcxLabel((string) ($les['title'] ?? 'Lesson'), 'Concept Lesson'),
                'chapter_title'   => $cleanSecTitle,
                'course_id'       => $cid,
                'course_title'    => $cleanCourseTitle,
                'subject_name'    => $subjDisplay,
                'subject_filter'  => $subjFilterKey,
                'duration'        => $lDur,
                'resume_sec'      => $lRes,
                'watched_seconds' => $lWatched,
                'is_completed'    => $lDone,
                'is_viewed'       => $lViewed,
            ];
        }

        $secTotal = max((int) ($sec['total_lessons_count'] ?? count($secLessons)), count($secLessons));
        $secViewedFinal = max((int) ($sec['viewed_lessons_count'] ?? 0), $secViewed);
        if ($secViewedFinal > $secViewed) {
            $reconciledExtraViewed += ($secViewedFinal - $secViewed);
        }
        $secPct = $secTotal > 0 ? min(100, (int) round(($secViewedFinal / $secTotal) * 100)) : 0;
        $hasChk = !empty($sec['chapter_check']['has_checkpoint']);
        $estMins = $secDurationSec > 0 ? max(1, (int) ceil($secDurationSec / 60)) : 0;

        $isSecViewedFull = ($secPct >= 100 && $secTotal > 0);
        $isSecActive = (!$isSecViewedFull && ($secInProgress > 0 || ($secViewedFinal > 0 && $secViewedFinal < $secTotal)));
        if ($isSecViewedFull) {
            $roiTier = '✓ Chapter Viewed';
            $roiClass = 'is-emerald';
        } elseif ($isSecActive) {
            $roiTier = '⚡ In Progress';
            $roiClass = '';
        } elseif (!empty($sec['exam_weightage'])) {
            $roiTier = (string) $sec['exam_weightage'];
            $roiClass = '';
        } elseif ($hasChk) {
            $roiTier = '🎯 Checkpoint Ready';
            $roiClass = 'is-emerald';
        } else {
            $roiTier = 'Core Concept';
            $roiClass = 'is-cyan';
        }

        $subjectTelemetry[$subjFilterKey]['total_lessons'] += $secTotal;
        $subjectTelemetry[$subjFilterKey]['viewed_lessons'] += $secViewedFinal;
        $subjectTelemetry[$subjFilterKey]['total_seconds'] += $secDurationSec;
        $subjectTelemetry[$subjFilterKey]['chapters']++;

        $constellationChapters[] = [
            'course_id'       => $cid,
            'section_id'      => $sec['id'] ?? $secIdx,
            'chapter_title'   => $cleanSecTitle,
            'subject_name'    => $subjName,
            'subject_display' => $subjDisplay,
            'subject_filter'  => $subjFilterKey,
            'total_lessons'   => $secTotal,
            'viewed_lessons'  => $secViewedFinal,
            'in_progress'     => $isSecActive,
            'progress_pct'    => $secPct,
            'est_minutes'     => $estMins,
            'roi_label'       => $roiTier,
            'roi_class'       => $roiClass,
            'has_checkpoint'  => $hasChk,
            'chapter_url'     => site_url('/dashboard/courses/' . $cid),
        ];
    }

    foreach ($outline['unsectioned_lessons'] ?? [] as $uLes) {
        $uDur = (int) ($uLes['duration_seconds'] ?? 0);
        $uRes = (int) ($uLes['resume_position_seconds'] ?? $uLes['last_position_seconds'] ?? 0);
        $uWatched = (float) ($uLes['watched_seconds'] ?? 0);
        $uDone = !empty($uLes['is_completed']);
        $uViewed = !empty($uLes['is_viewed']) || $uDone || $uWatched > 0;
        $subjectTelemetry[$subjFilterKey]['total_lessons']++;
        if ($uViewed) {
            $subjectTelemetry[$subjFilterKey]['viewed_lessons']++;
        }
        $subjectTelemetry[$subjFilterKey]['total_seconds'] += max(0, $uDur);

        $allConcepts[] = [
            'lesson_id'       => (int) $uLes['id'],
            'lesson_title'    => $cleanRcxLabel((string) ($uLes['title'] ?? 'Lesson'), 'Concept Lesson'),
            'chapter_title'   => $cleanCourseTitle,
            'course_id'       => $cid,
            'course_title'    => $cleanCourseTitle,
            'subject_name'    => $subjDisplay,
            'subject_filter'  => $subjFilterKey,
            'duration'        => $uDur,
            'resume_sec'      => $uRes,
            'watched_seconds' => $uWatched,
            'is_completed'    => $uDone,
            'is_viewed'       => $uViewed,
        ];
    }
}

$totalConceptCount = count($allConcepts);
$totalViewedConcepts = 0;
$inProgressConceptCount = 0;
$totalConceptSeconds = 0;
$watchedConceptSeconds = 0;
$quickWinConceptCount = 0;
$unwatchedQuickWins = 0;

foreach ($allConcepts as $cItem) {
    $cDur = max(0, (int) ($cItem['duration'] ?? 0));
    $cRes = max(0, (int) ($cItem['resume_sec'] ?? 0));
    $cWatched = max(0.0, (float) ($cItem['watched_seconds'] ?? 0));
    $cDone = !empty($cItem['is_completed']);
    $cViewed = !empty($cItem['is_viewed']);
    $totalConceptSeconds += $cDur;

    if ($cWatched > 0) {
        $watchedConceptSeconds += (int) round($cWatched);
    } elseif ($cDone) {
        $watchedConceptSeconds += $cDur;
    } elseif ($cRes > 0) {
        $watchedConceptSeconds += ($cDur > 0 ? min($cDur, $cRes) : $cRes);
    }

    if ($cViewed) {
        $totalViewedConcepts++;
    } elseif ($cRes > 0) {
        $inProgressConceptCount++;
    }

    if ($cDur > 0 && $cDur <= 1200) {
        $quickWinConceptCount++;
        if (!$cViewed) {
            $unwatchedQuickWins++;
        }
    }
}

if ($reconciledExtraViewed > 0) {
    $totalViewedConcepts = min($totalConceptCount, $totalViewedConcepts + $reconciledExtraViewed);
}

$overallConceptViewedPct = $totalConceptCount > 0
    ? min(100, (int) round(($totalViewedConcepts / $totalConceptCount) * 100))
    : 0;

$formatConceptHours = static function (int $sec): string {
    if ($sec <= 0) {
        return '0 mins';
    }
    if ($sec < 3600) {
        $mins = max(1, (int) round($sec / 60));
        return $mins . ($mins === 1 ? ' min' : ' mins');
    }
    $hrs = round($sec / 3600, 1);
    return number_format($hrs, 1) . ($hrs == 1.0 ? ' hr' : ' hrs');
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

$renderConceptForgeCharts = static function () use (
    $constellationChapters,
    $subjectMap,
    $overallConceptViewedPct,
    $totalViewedConcepts,
    $totalConceptCount,
    $masteredChaptersCount,
    $activeChaptersCount
): void {
    $truncateLabel = static function (string $text, int $maxLen = 18): string {
        $text = trim($text);
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            return mb_strlen($text) > $maxLen ? (rtrim(mb_substr($text, 0, $maxLen - 1)) . '...') : $text;
        }
        return strlen($text) > $maxLen ? (rtrim(substr($text, 0, $maxLen - 1)) . '...') : $text;
    };

    $forgeNodes = [];
    $selectedChapters = [];
    if (!empty($constellationChapters)) {
        // Prioritize started/mastered chapters while preserving up to 6 key curriculum nodes
        $prioritized = [];
        $remaining = [];
        foreach ($constellationChapters as $idx => $chNode) {
            $pct = (int) ($chNode['progress_pct'] ?? 0);
            $viewed = (int) ($chNode['viewed_lessons'] ?? 0);
            if ($pct >= 100 || !empty($chNode['in_progress']) || $viewed > 0) {
                $prioritized[$idx] = $chNode;
            } else {
                $remaining[$idx] = $chNode;
            }
        }
        $merged = array_slice($prioritized, 0, 6, true);
        if (count($merged) < 6) {
            $merged += array_slice($remaining, 0, 6 - count($merged), true);
        }
        ksort($merged);
        $selectedChapters = array_values($merged);
    }

    $hasActiveOrb = false;
    foreach ($selectedChapters as $chNode) {
        $cTotal = max(0, (int) ($chNode['total_lessons'] ?? 0));
        $cViewed = max(0, (int) ($chNode['viewed_lessons'] ?? 0));
        $cPct = max(0, min(100, (int) ($chNode['progress_pct'] ?? 0)));
        if ($cPct >= 100 && $cTotal > 0) {
            $state = 'done';
            $meta = 'Mastered';
        } elseif (!empty($chNode['in_progress']) || $cViewed > 0) {
            $state = 'active';
            $meta = $cPct . '% viewed';
            $hasActiveOrb = true;
        } else {
            $state = 'locked';
            $meta = $cTotal > 0 ? ($cTotal . ' lessons') : 'Queued';
        }
        $forgeNodes[] = [
            'label' => $truncateLabel((string) ($chNode['chapter_title'] ?? 'Chapter'), 18),
            'state' => $state,
            'meta'  => $meta,
        ];
    }

    if (empty($forgeNodes) && !empty($subjectMap)) {
        foreach (array_slice(array_values($subjectMap), 0, 6) as $sIdx => $sInfo) {
            $sName = (string) ($sInfo['name'] ?? 'Subject');
            $sChaps = max(0, (int) ($sInfo['chapters_count'] ?? 0));
            $forgeNodes[] = [
                'label' => $truncateLabel($sName, 18),
                'state' => $sIdx === 0 ? 'active' : 'locked',
                'meta'  => $sChaps > 0 ? ($sChaps . ' chapters') : 'Ready',
            ];
            if ($sIdx === 0) {
                $hasActiveOrb = true;
            }
        }
    }

    if (empty($forgeNodes)) {
        $forgeNodes = [
            ['label' => 'Core Mechanics', 'state' => 'active', 'meta' => 'Start here'],
            ['label' => 'Thermodynamics', 'state' => 'locked', 'meta' => 'Queued'],
            ['label' => 'Atomic Structure', 'state' => 'locked', 'meta' => 'Queued'],
            ['label' => 'Organic Basics', 'state' => 'locked', 'meta' => 'Queued'],
        ];
        $hasActiveOrb = true;
    }

    if (!$hasActiveOrb) {
        foreach ($forgeNodes as $nIdx => $nItem) {
            if (($nItem['state'] ?? '') === 'locked') {
                $forgeNodes[$nIdx]['state'] = 'active';
                $forgeNodes[$nIdx]['meta'] = 'Up next';
                break;
            }
        }
    }

    $constellationPayload = [
        'nodes' => $forgeNodes,
    ];
    $constellationJson = wp_json_encode($constellationPayload);
    if (!is_string($constellationJson) || $constellationJson === '') {
        $constellationJson = '{"nodes":[]}';
    }

    $forgePct = max(0, min(100, (int) $overallConceptViewedPct));
    $energyPayload = [
        'value'    => $forgePct,
        'max'      => 100,
        'segments' => 12,
        'label'    => 'Syllabus Forge Charge',
        'unit'     => '%',
        'accent'   => 'cyan',
    ];
    $energyJson = wp_json_encode($energyPayload);
    if (!is_string($energyJson) || $energyJson === '') {
        $energyJson = '{"value":0,"max":100,"segments":12,"label":"Syllabus Forge Charge","unit":"%","accent":"cyan"}';
    }

    $totalChaps = count($constellationChapters);
    $constellationBadge = $totalChaps > 0
        ? ($masteredChaptersCount . '/' . $totalChaps . ' Mastered')
        : (count($forgeNodes) . ' Core Nodes');
    $energyBadge = $totalConceptCount > 0
        ? ($totalViewedConcepts . '/' . $totalConceptCount . ' Concepts')
        : ($forgePct . '% Forged');
    ?>
    <section id="cnmConceptForgeCharts" class="cnm-gchart-grid cnm-gamified-only" aria-label="Concept Forge Visual Telemetry" style="margin-bottom: 20px;">
        <div class="cnm-gchart-card">
            <div class="cnm-gchart-head">
                <span class="cnm-gchart-eyebrow">CHAPTER SKILL CONSTELLATION</span>
                <span class="cnm-gchart-badge"><?php echo esc_html($constellationBadge); ?></span>
            </div>
            <div class="cnm-gchart-mount"
                 data-cnm-chart="skill-constellation"
                 data-cnm-chart-data="<?php echo esc_attr($constellationJson); ?>">
            </div>
        </div>
        <div class="cnm-gchart-card">
            <div class="cnm-gchart-head">
                <span class="cnm-gchart-eyebrow">SUBJECT FORGE ENERGY PROGRESS</span>
                <span class="cnm-gchart-badge"><?php echo esc_html($energyBadge); ?></span>
            </div>
            <div class="cnm-gchart-mount"
                 data-cnm-chart="segmented-xp-bar"
                 data-cnm-chart-data="<?php echo esc_attr($energyJson); ?>">
            </div>
            <p class="cnm-gchart-sub" style="margin: 8px 0 0; font-size: 12px; opacity: 0.82;">
                <?php
                if ($activeChaptersCount > 0) {
                    echo esc_html($activeChaptersCount . ' active ' . ($activeChaptersCount === 1 ? 'chapter' : 'chapters') . ' in progress · Complete lesson + check to charge forge.');
                } elseif ($masteredChaptersCount > 0) {
                    echo esc_html($masteredChaptersCount . ' ' . ($masteredChaptersCount === 1 ? 'chapter' : 'chapters') . ' cleared · Pick your next skill node to keep momentum.');
                } else {
                    echo esc_html('Watch animated lessons and complete concept checks to ignite chapter nodes.');
                }
                ?>
            </p>
        </div>
    </section>
    <?php
};

$renderMomentumStrip = static function () use (
    $totalConceptCount,
    $totalViewedConcepts,
    $inProgressConceptCount,
    $totalConceptSeconds,
    $watchedConceptSeconds,
    $quickWinConceptCount,
    $unwatchedQuickWins,
    $overallConceptViewedPct,
    $formatConceptHours,
    $masteredChaptersCount,
    $activeChaptersCount,
    $constellationChapters
): void {
    $totalChaptersCount = count($constellationChapters);
    $watchedFormatted = $formatConceptHours($watchedConceptSeconds);
    ?>
    <section id="cnmCatalogueMomentumStrip" class="cnm-rcx-momentum-strip" aria-label="Concept Library Time and Viewing Progress Summary">
        <div class="cnm-rcx-momentum-head">
<?php if (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) { if (function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'reconnect', 'is_readonly_banner' => true]); } } ?>
            <span class="eyebrow" style="color: #F2B84B; font-size: 11px; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; margin: 0;">
                ⚡ CONCEPT HOURS &amp; MASTERY MOMENTUM
            </span>
            <span class="cnm-rcx-roi-badge <?php echo ($overallConceptViewedPct >= 100 && $totalConceptCount > 0) ? 'is-emerald' : ''; ?>">
                <?php echo (int) $overallConceptViewedPct; ?>% Syllabus Viewed
            </span>
        </div>
        <div class="cnm-rcx-momentum-grid">
            <div class="cnm-rcx-momentum-stat">
                <span class="cnm-rcx-momentum-stat-label">Concept Library Time</span>
                <strong class="cnm-rcx-momentum-stat-val">
                    <?php echo esc_html($totalConceptSeconds > 0 ? $formatConceptHours($totalConceptSeconds) : ($totalConceptCount . ' lecture' . ($totalConceptCount === 1 ? '' : 's'))); ?>
                </strong>
                <span class="cnm-rcx-momentum-stat-sub">
                    <?php echo esc_html($watchedConceptSeconds > 0 ? ($watchedFormatted . ' covered so far') : 'Ready to start'); ?>
                </span>
            </div>
            <div class="cnm-rcx-momentum-stat">
                <span class="cnm-rcx-momentum-stat-label">Concepts Viewed</span>
                <strong class="cnm-rcx-momentum-stat-val"><?php echo esc_html($totalViewedConcepts . ' / ' . $totalConceptCount); ?></strong>
                <span class="cnm-rcx-momentum-stat-sub">
                    <?php echo esc_html($inProgressConceptCount > 0 ? ($inProgressConceptCount . ' lecture' . ($inProgressConceptCount === 1 ? '' : 's') . ' in progress') : ($totalViewedConcepts > 0 ? 'Steady viewing momentum' : 'Ready for first lecture')); ?>
                </span>
            </div>
            <div class="cnm-rcx-momentum-stat">
                <span class="cnm-rcx-momentum-stat-label">Bite-Sized (&le;20m)</span>
                <strong class="cnm-rcx-momentum-stat-val" style="color: #6EE7B7;"><?php echo (int) $unwatchedQuickWins; ?></strong>
                <span class="cnm-rcx-momentum-stat-sub">
                    <?php echo esc_html($quickWinConceptCount > 0 ? ($unwatchedQuickWins > 0 ? 'Quick wins under 20 min' : 'All ≤20m concepts viewed') : 'No ≤20m concepts yet'); ?>
                </span>
            </div>
            <div class="cnm-rcx-momentum-stat">
                <span class="cnm-rcx-momentum-stat-label">Chapter Progress</span>
                <strong class="cnm-rcx-momentum-stat-val"><?php echo esc_html($masteredChaptersCount . ' / ' . $totalChaptersCount); ?></strong>
                <span class="cnm-rcx-momentum-stat-sub">
                    <?php
                    if ($activeChaptersCount > 0) {
                        echo esc_html($activeChaptersCount . ' chapter' . ($activeChaptersCount === 1 ? '' : 's') . ' in progress');
                    } elseif ($masteredChaptersCount > 0) {
                        echo esc_html($masteredChaptersCount . ' chapter' . ($masteredChaptersCount === 1 ? '' : 's') . ' viewed');
                    } else {
                        echo esc_html('Ready to explore');
                    }
                    ?>
                </span>
            </div>
        </div>
        <div class="cnm-rcx-momentum-bar" role="progressbar" aria-valuenow="<?php echo (int) $overallConceptViewedPct; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Overall concept syllabus viewed percentage">
            <div class="cnm-rcx-momentum-bar-fill" style="width: <?php echo (int) $overallConceptViewedPct; ?>%;"></div>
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
                       data-rcx-subj="<?php echo esc_attr($cNode['subject_filter']); ?>"
                       data-rcx-search="<?php echo esc_attr(strtolower(($cNode['subject_display'] ?? $cNode['subject_name']) . ' ' . $cNode['chapter_title'])); ?>">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px;">
                            <div style="min-width: 0; flex: 1;">
                                <div style="font-size: 11px; font-weight: 700; color: #38BDF8; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px;">
                                    <?php echo esc_html($cNode['subject_display'] ?? $cNode['subject_name']); ?>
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
                    <div class="eyebrow" style="color: #F2B84B; font-size: 12px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; margin-bottom: 6px;" data-cnm-lex="shell.reconnect_label"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('shell.reconnect_label', (int) ($studentId ?? 0), 'LEARN · CHAPTERS & LESSONS') : 'CNM RECONNECT · CONCEPT LEARNING'); ?></div>
                    <h1 style="font-size: 28px; font-weight: 800; margin: 0 0 6px 0; color: #F4F7FC;" data-cnm-lex="reconnect.hero.title"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reconnect.hero.title', (int) ($studentId ?? 0), 'Learn Chapters Clearly') : 'Choose where to begin'); ?></h1>
                    <p style="font-size: 15px; color: #BBC7D8; margin: 0;" data-cnm-lex="reconnect.hero.sub"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reconnect.hero.sub', (int) ($studentId ?? 0), 'Pick a subject and continue right where you stopped.') : 'Start with one subject and one concept. You can explore before rating your topics.'); ?></p>
                </div>
            </div>

            <?php $renderConceptForgeCharts(); ?>

            <div class="card" style="margin-bottom: 24px; padding: 24px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px;">
                <h2 style="margin: 0 0 12px 0; font-size: 20px; font-weight: 700;">What would you like to understand?</h2>
                <p style="font-size: 14px; color: #94A3B8; margin: 0 0 16px;">Starting from a foundational chapter builds clean conceptual understanding before timed practice.</p>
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

            <div class="cnm-progressive-drawer" id="cnmRcxFvExploreDrawer" data-drawer-id="rcx-fv-explore">
                <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" aria-controls="cnmRcxFvExploreDrawerBody">
                    <span class="cnm-progressive-drawer__label">Explore Chapter Mastery Constellation &amp; Syllabus Overview</span>
                    <span class="cnm-progressive-drawer__caret" aria-hidden="true">Expand &#9662;</span>
                </button>
                <div class="cnm-progressive-drawer__body" id="cnmRcxFvExploreDrawerBody">
                    <?php $renderMomentumStrip(); ?>

                    <?php $renderConstellationSection('fv'); ?>

                    <?php if (!empty($unmappedCourses)): ?>
                        <!-- Foundational Concept Modules -->
                        <div class="cnm-unmapped-courses-area" style="margin-bottom: 24px;">
                            <h3 style="font-size: 15px; font-weight: 700; color: #BBC7D8; margin: 0 0 10px 0;">Foundational Concept Modules</h3>
                            <div style="display: flex; flex-direction: column; gap: 8px;">
                                <?php foreach ($unmappedCourses as $uc):
                                    $ucCleanTitle = $cleanRcxLabel((string) ($uc['title'] ?? ''), 'Concept Module');
                                ?>
                                    <div class="cnm-rcx-module-row" data-rcx-search="<?php echo esc_attr(strtolower($ucCleanTitle)); ?>" style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: #0B1220; border: 1px solid #2B3B52; border-radius: 10px; gap: 12px; flex-wrap: wrap;">
                                        <div style="display: flex; align-items: center; gap: 10px;">
                                            <span style="width: 30px; height: 30px; border-radius: 6px; background: rgba(56,189,248,0.1); color: #38BDF8; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                                <?php echo $renderReconnectSvg('unmapped'); ?>
                                            </span>
                                            <div>
                                                <strong style="color: #F4F7FC; font-size: 14px;"><?php echo esc_html($ucCleanTitle); ?></strong>
                                                <div style="font-size: 11.5px; color: #9FB0C7; margin-top: 2px;">Concept module &middot; <?php echo (int) $uc['chapters_count']; ?> chapter<?php echo (int) $uc['chapters_count'] === 1 ? '' : 's'; ?></div>
                                            </div>
                                        </div>
                                        <a href="<?php echo esc_url($uc['course_url']); ?>" class="btn" style="min-height: 44px; padding: 8px 14px; font-size: 13px; color: #F4F7FC; border: 1px solid #2B3B52; text-decoration: none; border-radius: 8px; display: inline-flex; align-items: center;">
                                            Explore module &rsaquo;
                                        </a>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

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

            <?php $renderConceptForgeCharts(); ?>

            <?php if (($resume_status ?? 'ok') === 'unavailable'): ?>
                <!-- Resume Selection Unavailable Banner (Honest failure state) -->
                <section class="card cnm-resume-unavailable-card" style="margin-bottom: 24px; padding: 20px; background: #111A2B; border: 1px solid rgba(239,68,68,0.3); border-radius: 14px;">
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
                $heroLessonTitle = $cleanRcxLabel((string) ($continueLesson['title'] ?? 'Concept Lesson'), 'Concept Lesson');
                $heroSectionTitle = $cleanRcxLabel((string) ($continueLesson['section_title'] ?? ''), 'Concept Chapter', true);
                $heroSubjectRaw = trim((string) ($continueLesson['subject_name'] ?? 'Physics'));
                $heroSubjectName = ($heroSubjectRaw === '' || strcasecmp($heroSubjectRaw, 'General') === 0) ? 'Concept Module' : $heroSubjectRaw;
                $lessonUrl = site_url('/dashboard/courses/lesson/' . (int) $continueLesson['id']);
                $exactMomentUrl = $resumeSec > 0 ? add_query_arg('t', $resumeSec, $lessonUrl) : $lessonUrl;
                $focusBlockArgs = [
                    'preset'    => 25,
                    'lesson_id' => (int) $continueLesson['id'],
                    'return_to' => 'reconnect_home',
                ];
                if (empty($isParentReadOnly)) {
                    $focusBlockArgs['topic'] = function_exists('mb_substr') ? mb_substr($heroLessonTitle, 0, 80) : substr($heroLessonTitle, 0, 80);
                }
                $focusBlockUrl = add_query_arg($focusBlockArgs, site_url('/dashboard/refocus/focus-blocks'));
            ?>
                <!-- CONTINUE LEARNING Glassmorphic "Resume Exact Moment" Hero Banner (#1 Concept Step) -->
                <section class="card cnm-rcx-hero-glass" id="cnm-reconnect-continue-card" style="margin-bottom: 24px; padding: 24px;">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 24px; align-items: center;">
                        <div class="cnm-concept-stage-visual cnm-rcx-stage-preview">
                            <?php if (!empty($continueLesson['thumbnail_url'])): ?>
                                <img src="<?php echo esc_url($continueLesson['thumbnail_url']); ?>" alt="Concept stage preview" style="max-width: 100%; border-radius: 8px; max-height: 152px; object-fit: cover;">
                            <?php else: ?>
                                <span class="cnm-rcx-stage-pill"><?php echo esc_html(strtoupper($heroSubjectName) . ' · CONCEPT STAGE'); ?></span>
                                <svg class="cnm-rcx-stage-wave" viewBox="0 0 240 64" fill="none" aria-hidden="true">
                                    <ellipse cx="120" cy="32" rx="92" ry="18" stroke="rgba(56,189,248,0.22)" stroke-width="1.2" transform="rotate(-8 120 32)"/>
                                    <ellipse cx="120" cy="32" rx="76" ry="14" stroke="rgba(242,184,75,0.22)" stroke-width="1.2" transform="rotate(10 120 32)"/>
                                    <path d="M12 44 C 52 14, 98 54, 144 26 S 208 42, 228 20" stroke="rgba(56,189,248,0.34)" stroke-width="1.5" stroke-linecap="round"/>
                                </svg>
                                <div class="cnm-rcx-stage-play" aria-hidden="true">
                                    <?php echo $renderReconnectSvg('play'); ?>
                                </div>
                                <div class="cnm-rcx-stage-eyebrow">EXACT MOMENT SAVED</div>
                                <div class="cnm-rcx-stage-sub">Deep-linked at <?php echo esc_html($formatMmSs($resumeSec)); ?> &middot; <?php echo (int) $resumePct; ?>% elapsed</div>
                                <div class="cnm-rcx-stage-timeline" aria-hidden="true">
                                    <div class="cnm-rcx-stage-timeline-fill" style="width: <?php echo (int) $resumePct; ?>%;"></div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div>
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 10px;">
                                <span class="tag gold" style="display: inline-block; font-size: 11px; padding: 3px 8px; font-weight: 700; letter-spacing: 0.06em;">CONTINUE LEARNING</span>
                                <span class="cnm-rcx-roi-badge is-cyan">⚡ Resume Exact Moment · <?php echo esc_html($formatMmSs($resumeSec)); ?></span>
                            </div>
                            <h2 id="cnm-reconnect-hero-title" style="margin: 0 0 6px 0; font-size: 22px; font-weight: 800; color: #F4F7FC;"><?php echo esc_html($heroLessonTitle); ?></h2>
                            <p class="mini" style="margin: 0 0 12px 0; color: #BBC7D8; font-size: 14px;">
                                <?php echo esc_html($heroSubjectName . ($heroSectionTitle !== '' ? (' · ' . $heroSectionTitle) : '')); ?>
                            </p>
                            <div style="font-size: 13.5px; color: #F4F7FC; margin-bottom: 6px; display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                                <span style="display: inline-flex; align-items: center; gap: 6px;">
                                    <span style="color: #F2B84B; display: inline-flex; align-items: center;"><?php echo $renderReconnectSvg('play'); ?></span>
                                    <span class="cnm-rcx-tabular" style="font-weight: 600;">Resume at <?php echo esc_html($formatMmSs($resumeSec)); ?> of <?php echo esc_html($formatMmSs($durSec)); ?></span>
                                </span>
                                <span class="cnm-rcx-tabular" style="font-size: 12px; color: #9FB0C7; font-weight: 700;"><?php echo (int) $resumePct; ?>% through lecture</span>
                            </div>
                            <div class="cnm-rcx-moment-track" role="progressbar" aria-valuenow="<?php echo (int) $resumePct; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Lecture playback progress" style="margin-bottom: 12px;">
                                <div class="cnm-rcx-moment-fill" style="width: <?php echo (int) $resumePct; ?>%;"></div>
                            </div>
                            <p style="font-size: 13px; color: #94A3B8; margin: 0 0 12px;">Saved at <?php echo esc_html($formatMmSs($resumeSec)); ?> (<?php echo (int) $resumePct; ?>% covered) &middot; complete this lesson to unlock the concept check.</p>
                            <?php if (!empty($linked_mission)): ?>
                                <div style="font-size: 13.5px; color: #BBC7D8; margin-bottom: 14px; display: flex; align-items: center; gap: 8px;">
                                    <span style="color: #38BDF8; display: inline-flex; align-items: center;"><?php echo $renderReconnectSvg('calendar'); ?></span>
                                    <span>Linked to today's mission</span>
                                    <a href="<?php echo esc_url($linked_mission['view_url']); ?>" style="color: #38bdf8; text-decoration: underline; margin-left: 4px;">View mission</a>
                                </div>
                            <?php else: ?>
                                <div style="margin-bottom: 12px;"></div>
                            <?php endif; ?>
                            <div class="cnm-rcx-hero-actions">
                                <a href="<?php echo esc_url($exactMomentUrl); ?>" id="cnm-btn-resume-exact-moment" class="btn primary cnm-rcx-primary-cta" style="min-height: 44px; padding: 10px 20px; font-size: 14px; font-weight: 800; display: inline-flex; align-items: center; gap: 8px;">
                                    ▶ <?php echo $resumeSec > 0 ? ('Open lesson · Resume ' . esc_html($formatMmSs($resumeSec))) : 'Open lesson'; ?>
                                </a>
                                <a href="<?php echo esc_url($focusBlockUrl); ?>" class="btn" style="min-height: 44px; padding: 10px 16px; font-size: 13.5px; display: inline-flex; align-items: center; gap: 8px;">
                                    <?php echo $renderReconnectSvg('focus'); ?> Study in a Focus Block
                                </a>
                                <?php if ($resumeSec > 0): ?>
                                    <a href="<?php echo esc_url($lessonUrl); ?>" class="cnm-rcx-restart-link">Start from 00:00</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Quick Concept Search Bar -->
            <div style="margin-bottom: 20px;">
                <div style="position: relative; display: flex; align-items: center;">
                    <span style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: #8A99AD; pointer-events: none;">
                        <?php echo $renderReconnectSvg('search'); ?>
                    </span>
                    <input type="search" id="cnm-home-concept-search" placeholder="Find a concept or chapter..." aria-label="Find a concept or chapter" style="width: 100%; box-sizing: border-box; background: #111A2B; color: #F4F7FC; border: 1px solid #2B3B52; border-radius: 10px; padding: 12px 18px 12px 44px; font-size: 14.5px; min-height: 48px;">
                </div>
                <div id="cnm-home-search-status" class="cnm-home-search-bar-status" aria-live="polite" style="display: none;">
                    <span id="cnm-home-search-count"></span>
                    <button type="button" id="cnm-home-search-open-lib" class="cnm-home-search-lib-btn">Search full Concept Library &rarr;</button>
                </div>
            </div>

            <!-- Drawer 1: Momentum, Mastery Constellation, Your Subjects & Foundational Modules -->
            <div class="cnm-progressive-drawer" id="cnmRcxExploreSubjectsDrawer" data-drawer-id="rcx-explore-subjects">
                <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" aria-controls="cnmRcxExploreSubjectsDrawerBody">
                    <span class="cnm-progressive-drawer__label">Explore All Subjects, Chapter Mastery Constellation &amp; Momentum (<?php echo count($subjectMap); ?> subjects)</span>
                    <span class="cnm-progressive-drawer__caret" aria-hidden="true">Expand &#9662;</span>
                </button>
                <div class="cnm-progressive-drawer__body" id="cnmRcxExploreSubjectsDrawerBody">
                    <?php $renderMomentumStrip(); ?>

                    <?php $renderConstellationSection('returning'); ?>

                    <!-- Your Subjects Section (Canonical Subjects) -->
            <?php
            $subjCount = count($subjectMap);
            $subjColsClass = $subjCount >= 3 ? 'is-3col' : ($subjCount === 2 ? 'is-2col' : 'is-1col');
            ?>
            <div class="section-head" style="margin-bottom: 14px;">
                <h2 style="font-size: 20px; font-weight: 700;">Your subjects</h2>
            </div>
            <div class="cnm-rcx-subjects-grid <?php echo esc_attr($subjColsClass); ?>" style="margin-bottom: 28px;">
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
                    <div class="card cnm-rcx-subject-card" data-rcx-subj="<?php echo esc_attr($subjFilterKey); ?>" data-rcx-search="<?php echo esc_attr($subjFilterKey); ?>" style="padding: 18px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 12px; display: flex; flex-direction: column; justify-content: space-between; gap: 14px;">
                        <div>
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                                <div style="min-width: 0;">
                                    <span style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
                                        <span style="display: inline-flex; align-items: center; justify-content: center; color: #38bdf8;"><?php echo $renderReconnectSvg($iconKey); ?></span>
                                        <strong style="font-size: 16px; color: #F4F7FC;"><?php echo esc_html($subjName); ?></strong>
                                    </span>
                                    <span class="mini cnm-rcx-tabular" style="color: #BBC7D8; display: block;">
                                        <?php if ($isPublished): ?>
                                            <?php echo (int) $subjInfo['chapters_count']; ?> chapter<?php echo (int) $subjInfo['chapters_count'] === 1 ? '' : 's'; ?> &middot; <?php echo esc_html($sViewedLessons . '/' . $sTotalLessons . ' viewed'); ?>
                                        <?php else: ?>
                                            <span style="color: #9FB0C7;">Upcoming subject track</span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <?php if ($isPublished): ?>
                                    <?php echo $renderProgressRingSvg($sPct, $sRingCol); ?>
                                <?php endif; ?>
                            </div>
                            <div class="cnm-rcx-roi-row" style="margin-top: 12px;">
                                <?php if ($isPublished): ?>
                                    <span class="cnm-rcx-roi-badge">⚡ High-Yield Core</span>
                                    <span class="cnm-rcx-roi-badge is-cyan"><?php echo $sEstMin > 0 ? esc_html('~' . $sEstMin . 'm total') : 'Self-paced'; ?></span>
                                <?php else: ?>
                                    <span class="cnm-rcx-roi-badge is-muted">Curriculum in preparation</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <a href="<?php echo esc_url($subjUrl); ?>" class="btn" style="width: 100%; justify-content: center; min-height: 44px; font-size: 13.5px; box-sizing: border-box;">
                            <?php echo $isPublished ? 'Browse chapters &rsaquo;' : 'View subject status &rsaquo;'; ?>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (!empty($unmappedCourses)): ?>
                <!-- Foundational Concept Modules -->
                <div class="cnm-unmapped-courses-area" style="margin-bottom: 28px;">
                    <h3 style="font-size: 15px; font-weight: 700; color: #BBC7D8; margin: 0 0 10px 0;">Foundational Concept Modules</h3>
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <?php foreach ($unmappedCourses as $uc):
                            $ucCleanTitle = $cleanRcxLabel((string) ($uc['title'] ?? ''), 'Concept Module');
                        ?>
                            <div class="cnm-rcx-module-row" data-rcx-search="<?php echo esc_attr(strtolower($ucCleanTitle)); ?>" style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: #0B1220; border: 1px solid #2B3B52; border-radius: 10px; gap: 12px; flex-wrap: wrap;">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <span style="width: 30px; height: 30px; border-radius: 6px; background: rgba(56,189,248,0.1); color: #38BDF8; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                        <?php echo $renderReconnectSvg('unmapped'); ?>
                                    </span>
                                    <div>
                                        <strong style="color: #F4F7FC; font-size: 14px;"><?php echo esc_html($ucCleanTitle); ?></strong>
                                        <div style="font-size: 11.5px; color: #9FB0C7; margin-top: 2px;">Concept module &middot; <?php echo (int) $uc['chapters_count']; ?> chapter<?php echo (int) $uc['chapters_count'] === 1 ? '' : 's'; ?></div>
                                    </div>
                                </div>
                                <a href="<?php echo esc_url($uc['course_url']); ?>" class="btn" style="min-height: 44px; padding: 8px 14px; font-size: 13px; color: #F4F7FC; border: 1px solid #2B3B52; text-decoration: none; border-radius: 8px; display: inline-flex; align-items: center;">
                                    Explore module &rsaquo;
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
                </div>
            </div>

            <!-- Drawer 2: Revisit with a Purpose Section -->
            <div class="cnm-progressive-drawer" id="cnmRcxRevisitDrawer" data-drawer-id="rcx-revisit">
                <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" aria-controls="cnmRcxRevisitDrawerBody">
                    <span class="cnm-progressive-drawer__label">Revisit with a Purpose (Saved Moments &amp; Doubts)</span>
                    <span class="cnm-progressive-drawer__caret" aria-hidden="true">Expand &#9662;</span>
                </button>
                <div class="cnm-progressive-drawer__body" id="cnmRcxRevisitDrawerBody">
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
                        $bmDisplayTitle = trim((string) ($bm['display_title'] ?? ''));
                        if ($bmDisplayTitle === '') {
                            $bmDisplayTitle = $cleanRcxLabel((string) ($bm['title'] ?? ''), 'Saved moment');
                        }
                        $bmTimeStr = $formatMmSs($bmSec);
                        $bmTitleEndsWithTime = ($bmTimeStr !== '' && substr($bmDisplayTitle, -strlen($bmTimeStr)) === $bmTimeStr);
                        $isUpNextAbove = ($continueLesson && (int) ($bm['lesson_id'] ?? 0) === (int) ($continueLesson['id'] ?? 0) && $bmSec === ($resumeSec ?? -1));
                    ?>
                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; gap: 12px; flex-wrap: wrap;">
                            <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 8px;">
                                <span style="color: #F2B84B; display: inline-flex; align-items: center;"><?php echo $renderReconnectSvg('play'); ?></span>
                                <strong style="color: #F4F7FC; font-size: 14px;"><?php echo esc_html($bmDisplayTitle); ?></strong>
                                <span class="mini cnm-rcx-tabular" style="color: #BBC7D8;"><?php echo $bmTitleEndsWithTime ? 'Saved video moment' : ('Saved video moment &middot; ' . esc_html($bmTimeStr)); ?></span>
                                <?php if ($isUpNextAbove): ?>
                                    <span class="cnm-rcx-roi-badge is-cyan">Up next above</span>
                                <?php endif; ?>
                            </div>
                            <a href="<?php echo esc_url($bmUrl); ?>" class="btn" style="min-height: 44px; padding: 8px 14px; font-size: 13px; display: inline-flex; align-items: center;">Open moment &rsaquo;</a>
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
                            $dtRawText = trim((string) ($dt['title'] ?? ''));
                            if ($dtRawText === '') {
                                $dtRawText = trim((string) ($dt['content'] ?? ''));
                            }
                            if ($dtRawText === '') {
                                $dtRawText = trim((string) ($dt['question_text'] ?? ''));
                            }
                            $dtDisplayText = $cleanRcxLabel($dtRawText, 'Concept doubt');
                            $dtStatusRaw = strtolower(trim((string) ($dt['status'] ?? 'open')));
                            if ($dtStatusRaw === 'resolved') {
                                $dtBadgeLabel = 'Resolved';
                                $dtBadgeClass = 'is-emerald';
                            } elseif ($dtStatusRaw === 'answered') {
                                $dtBadgeLabel = 'Answered';
                                $dtBadgeClass = '';
                            } else {
                                $dtBadgeLabel = 'Open';
                                $dtBadgeClass = 'is-cyan';
                            }
                        ?>
                            <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; gap: 12px; flex-wrap: wrap;">
                                <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 8px;">
                                    <span style="color: #38bdf8; display: inline-flex; align-items: center;"><?php echo $renderReconnectSvg('question'); ?></span>
                                    <strong style="color: #F4F7FC; font-size: 14px;"><?php echo esc_html(wp_trim_words($dtDisplayText, 10)); ?></strong>
                                    <span class="cnm-rcx-roi-badge <?php echo esc_attr($dtBadgeClass); ?>"><?php echo esc_html($dtBadgeLabel); ?></span>
                                    <span class="mini cnm-rcx-tabular" style="color: #9FB0C7;"><?php echo esc_html($formatMmSs($dtSec)); ?></span>
                                </div>
                                <a href="<?php echo esc_url($dtUrl); ?>" class="btn" style="min-height: 44px; padding: 8px 14px; font-size: 13px; display: inline-flex; align-items: center;">Revisit concept &rsaquo;</a>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($bookmarksStatus === 'ok' && (!empty($isParentReadOnly) || $doubtsStatus === 'ok') && empty($recentBookmarks) && (!empty($isParentReadOnly) || empty($recentDoubts))): ?>
                    <p class="mini" style="margin: 0; color: #BBC7D8;">
                        <?php echo !empty($isParentReadOnly)
                            ? 'No saved moments recorded yet. Starred video moments appear here.'
                            : 'No saved moments or doubts recorded yet. Star video moments while watching lessons to save them here.'; ?>
                    </p>
                <?php endif; ?>

                <div style="margin-top: 6px;">
                    <a href="<?php echo esc_url(site_url('/dashboard/courses/revisit')); ?>" id="cnm-home-view-revisit-list-link" style="min-height: 44px; min-width: 44px; padding: 6px 8px; margin-left: -8px; border-radius: 8px; color: #38bdf8; font-size: 13.5px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; box-sizing: border-box;">
                        View My Revisit List &rsaquo;
                    </a>
                </div>
            </div>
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
                    $bmDisplayTitle = trim((string) ($bm['display_title'] ?? ''));
                    if ($bmDisplayTitle === '') {
                        $bmDisplayTitle = $cleanRcxLabel((string) ($bm['title'] ?? ''), 'Saved moment');
                    }
                    $bmCourseClean = $cleanRcxLabel((string) ($bm['course_title'] ?? 'Course'), 'Concept Course');
                    $bmLessonClean = $cleanRcxLabel((string) ($bm['lesson_title'] ?? 'Lesson'), 'Concept Lesson');
                ?>
                    <div class="card" style="padding: 16px 20px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 10px; display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap;">
                        <div>
                            <div style="font-size: 12px; color: #F2B84B; font-weight: 600; margin-bottom: 4px;"><?php echo esc_html($bmCourseClean . ' · ' . $bmLessonClean); ?></div>
                            <strong style="font-size: 16px; color: #F4F7FC;"><?php echo esc_html($bmDisplayTitle); ?></strong>
                            <span class="tag gold cnm-rcx-tabular" style="margin-left: 8px;"><?php echo esc_html($formatMmSs($bmSec)); ?></span>
                        </div>
                        <a href="<?php echo esc_url($bmUrl); ?>" class="btn primary" style="min-height: 44px; padding: 8px 18px; display: inline-flex; align-items: center; gap: 6px;">
                            <?php echo $renderReconnectSvg('play'); ?> Open at <?php echo esc_html($formatMmSs($bmSec)); ?> &rsaquo;
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (empty($isParentReadOnly)): ?>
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
                    $dtRawText = trim((string) ($dt['title'] ?? ''));
                    if ($dtRawText === '') {
                        $dtRawText = trim((string) ($dt['content'] ?? ''));
                    }
                    if ($dtRawText === '') {
                        $dtRawText = trim((string) ($dt['question_text'] ?? ''));
                    }
                    $dtDisplayText = $cleanRcxLabel($dtRawText, 'Concept doubt');
                    $dtCourseClean = $cleanRcxLabel((string) ($dt['course_title'] ?? 'Course'), 'Concept Course');
                    $dtLessonClean = $cleanRcxLabel((string) ($dt['lesson_title'] ?? 'Lesson'), 'Concept Lesson');
                ?>
                    <div class="card" style="padding: 16px 20px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 10px; display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap;">
                        <div>
                            <div style="font-size: 12px; color: #BBC7D8; margin-bottom: 4px;"><?php echo esc_html($dtCourseClean . ' · ' . $dtLessonClean); ?> &middot; <strong class="cnm-rcx-tabular" style="color: #F2B84B;"><?php echo esc_html($formatMmSs($dtSec)); ?></strong></div>
                            <strong style="font-size: 15px; color: #F4F7FC;"><?php echo esc_html($dtDisplayText); ?></strong>
                            <span class="tag <?php echo $dtStatus === 'resolved' ? 'green' : ($dtStatus === 'answered' ? 'gold' : ''); ?>" style="margin-left: 8px;"><?php echo esc_html(ucfirst($dtStatus)); ?></span>
                        </div>
                        <a href="<?php echo esc_url($dtUrl); ?>" class="btn" style="min-height: 44px; padding: 8px 18px;">Open in lesson &rsaquo;</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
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

    var homeSearchStatus = document.getElementById('cnm-home-search-status');
    var homeSearchCount = document.getElementById('cnm-home-search-count');
    var homeSearchOpenLib = document.getElementById('cnm-home-search-open-lib');

    function openLibraryWithHomeQuery() {
        var q = homeSearch ? homeSearch.value.trim() : '';
        activateTab('library');
        if (libSearch) {
            libSearch.value = q;
            libSearch.focus();
            filterConceptLibrary();
        }
    }

    function setDrawerState(drawer, open) {
        if (!drawer) return;
        drawer.classList.toggle('is-open', !!open);
        var btn = drawer.querySelector('.cnm-progressive-drawer__toggle');
        if (btn) {
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            var caret = btn.querySelector('.cnm-progressive-drawer__caret');
            if (caret) { caret.textContent = open ? 'Collapse \u25B4' : 'Expand \u25BE'; }
        }
    }

    document.querySelectorAll('.cnm-progressive-drawer__toggle').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var drawer = btn.closest('.cnm-progressive-drawer');
            if (!drawer) return;
            setDrawerState(drawer, !drawer.classList.contains('is-open'));
        });
    });

    function filterHomeInline() {
        if (!homeSearch) return;
        var q = homeSearch.value.trim().toLowerCase();
        var homePanel = document.getElementById('cnm-reconnect-tab-home');
        if (q) {
            setDrawerState(document.getElementById('cnmRcxExploreSubjectsDrawer'), true);
        }
        if (!homePanel) return;

        var totalMatches = 0;
        var items = homePanel.querySelectorAll('.cnm-rcx-constellation-node, .cnm-rcx-subject-card, .cnm-rcx-module-row');
        items.forEach(function(el) {
            var hay = (el.getAttribute('data-rcx-search') || el.textContent || '').toLowerCase();
            var match = !q || hay.indexOf(q) !== -1;
            el.style.display = match ? 'flex' : 'none';
            if (match && q) {
                totalMatches++;
            }
        });

        homePanel.querySelectorAll('.cnm-rcx-constellation-shell').forEach(function(shell) {
            var nodes = shell.querySelectorAll('.cnm-rcx-constellation-node');
            var visibleNodes = 0;
            nodes.forEach(function(node) {
                if (node.style.display !== 'none') visibleNodes++;
            });
            var emptyNotice = shell.querySelector('.cnm-rcx-constellation-empty');
            if (emptyNotice && nodes.length > 0) {
                emptyNotice.style.display = (visibleNodes === 0) ? 'block' : 'none';
            }
        });

        if (homeSearchStatus && homeSearchCount) {
            if (!q) {
                homeSearchStatus.style.display = 'none';
                homeSearchCount.textContent = '';
            } else {
                homeSearchCount.textContent = totalMatches + (totalMatches === 1 ? ' match on Home' : ' matches on Home');
                homeSearchStatus.style.display = 'flex';
            }
        }
    }

    if (homeSearch) {
        homeSearch.addEventListener('input', filterHomeInline);
        homeSearch.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                openLibraryWithHomeQuery();
            }
        });
    }
    if (homeSearchOpenLib) {
        homeSearchOpenLib.addEventListener('click', openLibraryWithHomeQuery);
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
