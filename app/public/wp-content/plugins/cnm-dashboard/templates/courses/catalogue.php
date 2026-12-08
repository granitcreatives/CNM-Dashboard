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
    <section id="cnmConceptForgeCharts" class="cnm-gchart-grid cnm-gamified-only cnm-u-mb-5" aria-label="Concept Forge Visual Telemetry">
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
            <p class="cnm-gchart-sub cnm-mt-2 cnm-fs-sm cnm-opacity-85">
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
            <span class="eyebrow cnm-u-text-gold cnm-fs-xs cnm-fw-extrabold cnm-tracking-widest cnm-uppercase cnm-u-m-0">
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
                <strong class="cnm-rcx-momentum-stat-val cnm-u-color-emerald"><?php echo (int) $unwatchedQuickWins; ?></strong>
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
        . '<svg width="46" height="46" viewBox="0 0 44 44" class="cnm-u-rot-neg90">'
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
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-gap-3 cnm-u-flex-wrap cnm-mb-3">
            <div class="cnm-min-w-0">
                <div class="eyebrow cnm-u-text-gold cnm-fs-xs cnm-fw-extrabold cnm-tracking-widest cnm-uppercase cnm-u-mb-1">
                    ✦ CONCEPT MASTERY CONSTELLATION
                </div>
                <h2 class="cnm-u-m-0 cnm-fs-xl cnm-fw-extrabold cnm-u-color-primary">
                    High-ROI Chapter Trajectory &amp; Mastery Rings
                </h2>
                <p class="mini cnm-mt-1 cnm-text-muted cnm-fs-md">
                    Filter by subject to inspect chapter coverage rings, conceptual ROI tier, and estimated study minutes.
                </p>
            </div>
            <span class="cnm-rcx-roi-badge cnm-fs-xs cnm-pad-chip">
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
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-gap-2">
                            <div class="cnm-min-w-0 cnm-flex-1">
                                <div class="cnm-fs-xs cnm-u-font-bold cnm-u-text-info cnm-uppercase cnm-tracking-wider cnm-u-mb-1">
                                    <?php echo esc_html($cNode['subject_display'] ?? $cNode['subject_name']); ?>
                                </div>
                                <strong class="cnm-u-block cnm-fs-base cnm-u-font-bold cnm-u-color-primary cnm-leading-snug cnm-break-all">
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
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-fs-sm cnm-text-muted cnm-pt-2 cnm-border-t">
                            <span><?php echo esc_html($cNode['viewed_lessons'] . '/' . $cNode['total_lessons'] . ' viewed'); ?></span>
                            <span class="cnm-u-text-gold cnm-u-font-bold">Open map &rsaquo;</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="cnm-rcx-constellation-empty mini cnm-u-hidden cnm-u-text-center cnm-p-4 cnm-text-secondary">
                No published chapter nodes in this subject yet — curriculum in preparation.
            </div>
        <?php else: ?>
            <div class="mini cnm-pad-card-sm cnm-bg-page cnm-border cnm-radius-md cnm-text-secondary">
                Chapter mastery rings calibrate automatically once published chapters are assigned to your accessible courses.
            </div>
        <?php endif; ?>
    </section>
    <?php
};
?>
<div class="cnm-lms-catalogue-container cnm-max-w-2xl cnm-mx-auto cnm-u-color-primary" data-reconnect-state="<?php echo $isReturning ? 'returning' : ($isFirstVisit ? 'first_visit' : 'unavailable'); ?>">

    <?php if ($activityStatus === 'unavailable'): ?>
        <div class="card cnm-u-mb-6 cnm-bg-error-soft cnm-border-error cnm-radius-md cnm-pad-card" role="alert">
            <strong class="cnm-text-error cnm-fs-body">Learning activity is temporarily unavailable.</strong>
            <p class="mini cnm-mt-2 cnm-text-secondary">We were unable to load your recent progress records right now. Your saved study progress is safe. Please refresh the page or try again shortly.</p>
        </div>
    <?php elseif ($catalogueStatus === 'unavailable'): ?>
        <div class="card cnm-u-mb-6 cnm-bg-error-soft cnm-border-error cnm-radius-md cnm-pad-card" role="alert">
            <strong class="cnm-text-error cnm-fs-body">Course catalogue is temporarily unavailable.</strong>
            <p class="mini cnm-mt-2 cnm-text-secondary">We were unable to load all course details right now. Your saved study progress and test records are safe. Please refresh the page or try again shortly.</p>
        </div>
    <?php endif; ?>

    <?php require __DIR__ . '/partials/catalogue-home-tab.php'; ?>

    <?php require __DIR__ . '/partials/catalogue-secondary-tabs.php'; ?>
</div>

<?php cnm_enqueue_print_script('js/courses-catalogue.js', 'cnm-courses-catalogue', [], true); ?>
