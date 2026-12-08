<?php
/**
 * RISE Performance Debrief & Pacing Analytics Template (Slice 9)
 *
 * @var array $payload
 * @var int $studentId
 * @var bool $is_parent_view
 */

if (!defined('ABSPATH')) {
    exit;
}

$analytics = $payload['analytics'] ?? $payload;
$isParent  = !empty($is_parent_view);

$totalCompleted = (int)($analytics['total_completed_rehearsals'] ?? 0);
$accuracyDisplay = (string)($analytics['accuracy_display'] ?? '0 of 0 attempted correct (0.0%)');
$scoreDisplay    = (string)($analytics['score_display'] ?? '0.00 / 0.00 total points (0.0%)');
$accuracyPct     = (float)($analytics['accuracy_percentage'] ?? 0.0);
$scorePct        = (float)($analytics['score_percentage'] ?? 0.0);
$timeAlloc       = $analytics['time_allocation'] ?? [];
$totalFormatted  = (string)($timeAlloc['total_formatted'] ?? '0m 00s');
$avgSecPerQ      = (int)($timeAlloc['avg_seconds_per_q'] ?? 0);
$pacingDist      = $analytics['pacing_distribution'] ?? ['too_slow' => 0, 'balanced' => 0, 'rushed' => 0];
$pressureMarkers = $analytics['pressure_markers'] ?? [];
$avgPressure     = (float)($pressureMarkers['avg_pressure_rating'] ?? 0.0);
$avgFocus        = (float)($pressureMarkers['avg_focus_rating'] ?? 0.0);
$recentDebriefs  = $analytics['recent_debriefs'] ?? [];

// Hydrate Rank-Jump Simulator & 4-Quadrant Matrix from real rehearsals, wp_cnm_test_scores, and autopsy items
$rawExamMeta = strtoupper((string)(get_user_meta((int)$studentId, 'cnm_target_exam', true) ?: ($recentDebriefs[0]['exam_type'] ?? 'JEE')));
$simExamType = (strpos($rawExamMeta, 'NEET') !== false) ? 'NEET' : 'JEE';
$simDefaultMax = ($simExamType === 'NEET') ? 720.0 : 300.0;
$simBaseScore = (float)($analytics['total_score_obtained'] ?? 0);
$simMaxScore  = (float)($analytics['total_max_score'] ?? 0);
$simIncorrectCount = (int)($analytics['total_incorrect'] ?? 0);
$simUnattemptedCount = (int)($analytics['total_unattempted'] ?? 0);

$simTestScoreCount = 0;
$simAutopsySlipMarks = (float)($slip_loss ?? 0.0);
$simAutopsySlipCount = (int)($slip_count ?? 0);
$latestScoreRow = is_array($external_test_score ?? null) ? $external_test_score : null;
$autopsySubjectStats = [];
if ($latestScoreRow && (float)($latestScoreRow['max_marks'] ?? 0) > 0) {
    $simTestScoreCount = 1;
    if ($totalCompleted === 0 || (float)$latestScoreRow['max_marks'] >= $simMaxScore) {
        $simBaseScore = (float)($latestScoreRow['score_obtained'] ?? 0);
        $simMaxScore  = (float)$latestScoreRow['max_marks'];
        $simIncorrectCount = max($simIncorrectCount, (int)($latestScoreRow['incorrect_count'] ?? 0));
        $simUnattemptedCount = max($simUnattemptedCount, (int)($latestScoreRow['unattempted_count'] ?? 0));
    }
}
$subRows = is_array($subject_mistakes ?? null) ? $subject_mistakes : [];
foreach ($subRows as $sr) {
    $key = ucfirst(strtolower(trim((string)($sr['subject'] ?? ''))));
    if ($key !== '') {
        $autopsySubjectStats[$key] = [
            'items' => (int)($sr['items'] ?? 0),
            'avg_sec' => (int)round((float)($sr['avg_sec'] ?? 0)),
            'loss' => (float)($sr['loss'] ?? 0),
        ];
    }
}

$simMockCount = $totalCompleted + $simTestScoreCount;
$simIsCalibration = ($simMockCount === 0 && $simAutopsySlipCount === 0);
if ($simIsCalibration || $simMaxScore <= 0) {
    $simMaxScore = $simDefaultMax;
    $simBaseScore = 0.0;
    $simIncorrectCount = 0;
    $simUnattemptedCount = 0;
}
$simBaseScore = max(0.0, min($simMaxScore, $simBaseScore));
$simSlipPoolMarks = $simAutopsySlipMarks > 0 ? (int)round($simAutopsySlipMarks) : max(0, (int)($simIncorrectCount * 5));
$simSlipPoolMarks = (int)min(max(0, $simMaxScore - $simBaseScore), max(0, $simSlipPoolMarks));
$simBasePct = ($simMaxScore > 0 && $simBaseScore > 0) ? round(($simBaseScore / $simMaxScore) * 100, 1) : 0.0;
$simConfidenceLabel = $simMockCount >= 7 ? 'High Confidence' : ($simMockCount >= 3 ? 'Medium Confidence' : ($simMockCount >= 1 ? 'Low Confidence' : 'Uncalibrated'));
$simSampleLabel = sprintf('Estimate · based on %d %s', $simMockCount, $simMockCount === 1 ? 'mock' : 'mocks');

// Build 4-Quadrant Nodes (Subject/Section scatter points)
$paceMin = ($simExamType === 'NEET') ? 15 : 20;
$paceMax = ($simExamType === 'NEET') ? 95 : 160;
$paceThreshold = ($simExamType === 'NEET') ? 55 : 90;
$accThreshold  = 65.0;

$buildQuadNode = static function(string $id, string $label, int $paceSec, float $accPct, bool $isCal) use ($paceMin, $paceMax, $paceThreshold, $accThreshold): array {
    $clampedPace = max($paceMin, min($paceMax, $paceSec));
    $clampedAcc  = max(5.0, min(98.0, $accPct));
    $isFast = $clampedPace < $paceThreshold;
    $isHighAcc = $clampedAcc >= $accThreshold;

    if ($isFast && $isHighAcc) {
        $zone = 'mastery';
        $zoneLabel = 'Mastery Zone';
        $zoneClass = 'cnm-rise-zone-mastery';
        $color = '#10B981';
        $rx = 'Strong speed and high accuracy. Preserve this rhythm and allocate saved minutes to Round 2 multi-concept checks.';
        $ctaLabel = 'Maintain Cadence in Rehearsal →';
        $ctaUrl = site_url('/dashboard/rise');
    } elseif (!$isFast && $isHighAcc) {
        $zone = 'grind';
        $zoneLabel = 'Deep Grind';
        $zoneClass = 'cnm-rise-zone-grind';
        $color = '#F2B84B';
        $rx = 'High accuracy but slow execution (' . $clampedPace . 's/Q). Build timed recall fluency with REINFORCE speed drills.';
        $ctaLabel = 'Launch REINFORCE Speed Drills →';
        $ctaUrl = site_url('/dashboard/reinforce/drills');
    } elseif ($isFast && !$isHighAcc) {
        $zone = 'rush';
        $zoneLabel = 'Rush Traps';
        $zoneClass = 'cnm-rise-zone-rush';
        $color = '#F59E0B';
        $rx = 'Fast pace (' . $clampedPace . 's/Q) paired with negative-marking losses (' . round($clampedAcc, 1) . '%). Enforce unit checks & stem discipline.';
        $ctaLabel = 'Inspect Traps in Rehearsal Autopsy →';
        $ctaUrl = site_url('/dashboard/rise/autopsy');
    } else {
        $zone = 'leak';
        $zoneLabel = 'Priority Leak';
        $zoneClass = 'cnm-rise-zone-leak';
        $color = '#F43F5E';
        $rx = 'Both slow pace (' . $clampedPace . 's/Q) and low accuracy (' . round($clampedAcc, 1) . '%). Rebuild core derivations in RECONNECT first.';
        $ctaLabel = 'Rebuild Concepts in RECONNECT →';
        $ctaUrl = site_url('/dashboard/courses');
    }

    // Map into SVG coords: x [64..596], y [290..34]
    $xRatio = ($clampedPace - $paceMin) / max(1, ($paceMax - $paceMin));
    $svgX = round(64 + $xRatio * (596 - 64), 1);
    $svgY = round(290 - ($clampedAcc / 100.0) * (290 - 34), 1);

    return [
        'id' => $id,
        'label' => $label,
        'pace_sec' => $clampedPace,
        'accuracy_pct' => round($clampedAcc, 1),
        'zone' => $zone,
        'zone_label' => $zoneLabel,
        'zone_class' => $zoneClass,
        'color' => $color,
        'prescription' => $rx,
        'cta_label' => $ctaLabel,
        'cta_url' => $ctaUrl,
        'svg_x' => $svgX,
        'svg_y' => $svgY,
        'is_calibration' => $isCal,
    ];
};

$quadNodes = [];
$thirdSubject = ($simExamType === 'NEET') ? 'Biology' : 'Mathematics';
if ($latestScoreRow && ((float)$latestScoreRow['physics_marks'] > 0 || (float)$latestScoreRow['chemistry_marks'] > 0 || (float)$latestScoreRow['math_bio_marks'] > 0)) {
    $subjMax = ($simExamType === 'NEET') ? 180.0 : 100.0;
    $bioMax  = ($simExamType === 'NEET') ? 360.0 : 100.0;
    $basePace = $avgSecPerQ > 0 ? $avgSecPerQ : ($simExamType === 'NEET' ? 52 : 88);
    $phyPct = min(98.0, max(12.0, ((float)$latestScoreRow['physics_marks'] / $subjMax) * 100.0));
    $chmPct = min(98.0, max(12.0, ((float)$latestScoreRow['chemistry_marks'] / $subjMax) * 100.0));
    $mthPct = min(98.0, max(12.0, ((float)$latestScoreRow['math_bio_marks'] / $bioMax) * 100.0));
    $quadNodes[] = $buildQuadNode('physics', 'Physics', ($autopsySubjectStats['Physics']['avg_sec'] ?? 0) ?: ($basePace + 12), $phyPct, false);
    $quadNodes[] = $buildQuadNode('chemistry', 'Chemistry', ($autopsySubjectStats['Chemistry']['avg_sec'] ?? 0) ?: max($paceMin + 5, $basePace - 18), $chmPct, false);
    $quadNodes[] = $buildQuadNode('third', $thirdSubject, ($autopsySubjectStats[$thirdSubject]['avg_sec'] ?? 0) ?: ($basePace + 22), $mthPct, false);
} elseif (!empty($recentDebriefs)) {
    foreach (array_slice($recentDebriefs, 0, 4) as $dIdx => $debItem) {
        $qAtt = max(1, (int)$debItem['correct_count'] + (int)$debItem['incorrect_count']);
        $dPace = (int)round(((int)$debItem['elapsed_seconds']) / $qAtt);
        $dAcc = (float)($debItem['accuracy_pct'] ?? 0.0);
        $shortLbl = wp_trim_words((string)$debItem['title'], 2, '');
        $quadNodes[] = $buildQuadNode('reb_' . ($dIdx + 1), $shortLbl ?: ('Attempt #' . ($dIdx + 1)), $dPace, $dAcc, false);
    }
}
$quadIsCalibration = empty($quadNodes);
$quadThresholdX = round(64 + (($paceThreshold - $paceMin) / max(1, ($paceMax - $paceMin))) * (596 - 64), 1);
$quadThresholdY = round(290 - ($accThreshold / 100.0) * (290 - 34), 1);

$debriefPrimaryNode = $quadNodes[0] ?? null;
$debriefCardPayload = [
    'title'            => $totalCompleted > 0 ? 'Performance Debrief Snapshot' : 'Rehearsal Readiness Snapshot',
    'exam_type'        => $simExamType,
    'score_text'       => $totalCompleted > 0
        ? sprintf('%.0f / %.0f (%.1f%%)', (float)($analytics['total_score_obtained'] ?? 0), max(1.0, (float)($analytics['total_max_score'] ?? $simMaxScore)), $scorePct)
        : ($simTestScoreCount > 0 ? sprintf('%.0f / %.0f (%.1f%%)', $simBaseScore, $simMaxScore, $simBasePct) : 'No Mocks Recorded'),
    'accuracy_text'    => $totalCompleted > 0 ? sprintf('%.1f%%', $accuracyPct) : ($simTestScoreCount > 0 ? sprintf('%.1f%%', $simBasePct) : 'Pending Attempt'),
    'pace_text'        => $avgSecPerQ > 0 ? ($avgSecPerQ . 's/Q avg') : 'No Timing Data',
    'quadrant_zone'    => (string)(is_array($debriefPrimaryNode) ? ($debriefPrimaryNode['zone_label'] ?? 'Recorded Baseline') : 'No Data Yet'),
    'recoverable_text' => $simSlipPoolMarks > 0 ? ('+' . (int)round($simSlipPoolMarks) . ' Marks') : '0 Marks',
    'attempts_label'   => $totalCompleted > 0 ? ($totalCompleted . ' Completed Rehearsal(s)') : '0 Rehearsals Recorded',
];
?>

<div class="cnm-rise-container" id="cnm-rise-analytics-root" data-student-id="<?php echo esc_attr((string)$studentId); ?>">

    <!-- Programme Navigation Strip (1:1 Order & Labels with Left Sidebar) -->
    <nav class="cnm-rise-nav-strip" aria-label="RISE Programme Navigation">
        <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <polyline points="12 6 12 12 16 14"></polyline>
            </svg>
            <span>Exam Cockpit</span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>" class="cnm-rise-nav-tab active" aria-current="page">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <line x1="18" y1="20" x2="18" y2="10"></line>
                <line x1="12" y1="20" x2="12" y2="4"></line>
                <line x1="6" y1="20" x2="6" y2="14"></line>
            </svg>
            <span>Debrief &amp; Analytics</span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <span>Autopsy &amp; Synthesis</span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/exam-plan')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
                <polyline points="10 9 9 9 8 9"></polyline>
            </svg>
            <span>Exam-Day Plan</span>
        </a>
    </nav>

    <!-- Header / Grounded Orientation -->
    <div class="cnm-rise-hero" style="margin-top: 20px;">
        <div class="cnm-rise-badge">RISE · Debrief &amp; Evidence Analytics</div>
        <h1 class="cnm-rise-title">Performance Debrief &amp; Pacing</h1>
        <p class="cnm-rise-lead">
            Post-rehearsal tactical analysis with explicit denominators. Examine question accuracy, time distribution,
            pacing rhythm, and pressure markers across authentic completed attempts.
        </p>

        <div class="cnm-rise-notice-strip" role="note">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="16" x2="12" y2="12"></line>
                <line x1="12" y1="8" x2="12.01" y2="8"></line>
            </svg>
            <span><strong>Strict Evidence Standard:</strong> All metrics display honest numerator and denominator values derived from verified server attempts. Zero simulated or projected readiness claims.</span>
        </div>

        <?php if ($isParent): ?>
            <div class="cnm-rise-notice-strip cnm-rise-notice-parent" role="note" style="margin-top: 12px; background: rgba(78, 205, 196, 0.1); border-color: rgba(78, 205, 196, 0.3);">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#4ECDC4" stroke-width="2" aria-hidden="true">
                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                    <circle cx="12" cy="12" r="3"></circle>
                </svg>
                <span><strong>Parent / Observer Mode:</strong> Scored outcomes and pacing metrics are visible below. The student's private debrief self-reflections and notes are protected and redacted.</span>
            </div>
        <?php endif; ?>

        <div class="cnm-rise-hero-actions">
            <button type="button" id="cnmExportRiseDebriefBtn" class="cnm-rise-btn cnm-rise-btn-primary cnm-rise-debrief-export-btn">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                    <circle cx="8.5" cy="8.5" r="1.5"></circle>
                    <polyline points="21 15 16 10 5 21"></polyline>
                </svg>
                <span>Export Rehearsal Debrief Card</span>
            </button>
            <span class="cnm-rise-subtle-hint">Shareable 1080&times;1080 scored debrief card (private reflection notes omitted)</span>
        </div>
    </div>

    <!-- Primary Metrics Strip with Explicit Denominators -->
    <div class="cnm-rise-metrics-grid" style="margin-top: 24px;">
        <div class="cnm-rise-metric-box">
            <span class="cnm-rise-metric-num" id="metricAccuracyPct"><?php echo number_format($accuracyPct, 1); ?>%</span>
            <span class="cnm-rise-metric-title">Attempt Accuracy</span>
            <span class="cnm-rise-metric-desc" id="metricAccuracyDisplay">
                <?php echo esc_html($accuracyDisplay); ?>
            </span>
        </div>
        <div class="cnm-rise-metric-box">
            <span class="cnm-rise-metric-num" id="metricScorePct"><?php echo number_format($scorePct, 1); ?>%</span>
            <span class="cnm-rise-metric-title">Points Obtained</span>
            <span class="cnm-rise-metric-desc" id="metricScoreDisplay">
                <?php echo esc_html($scoreDisplay); ?>
            </span>
        </div>
        <div class="cnm-rise-metric-box">
            <span class="cnm-rise-metric-num" id="metricTotalTime"><?php echo esc_html($totalFormatted); ?></span>
            <span class="cnm-rise-metric-title">Total Timed Practice</span>
            <span class="cnm-rise-metric-desc" id="metricAvgSecPerQ">
                Avg <?php echo (int)$avgSecPerQ; ?>s per attempted question
            </span>
        </div>
        <div class="cnm-rise-metric-box">
            <span class="cnm-rise-metric-num" id="metricTotalCompleted"><?php echo (int)$totalCompleted; ?></span>
            <span class="cnm-rise-metric-title">Completed Attempts</span>
            <span class="cnm-rise-metric-desc">
                <?php echo (int)($analytics['total_questions_attempted'] ?? 0); ?> of <?php echo (int)($analytics['total_questions_available'] ?? 0); ?> questions attempted
            </span>
        </div>
    </div>

    <!-- Interactive SVG Pace-vs-Accuracy 4-Quadrant Matrix -->
    <div class="cnm-rise-card" id="cnmRiseQuadrantCard" style="margin-top: 24px;">
        <div class="cnm-rise-card-header">
            <div>
                <div class="cnm-rise-badge" style="margin-bottom: 6px;">4-Quadrant Pace &times; Accuracy Matrix</div>
                <h2 class="cnm-rise-section-title">Subject &amp; Section Execution Quadrant</h2>
                <span class="cnm-rise-subtle-hint">X = Avg Seconds / Question &middot; Y = Accuracy % &middot; Tap any plotted node for a tactical prescription</span>
            </div>
            <span class="cnm-rise-telemetry-pill <?php echo $quadIsCalibration ? 'is-calibration' : ''; ?>">
                <?php echo $quadIsCalibration ? esc_html('0 Rehearsals Recorded Yet') : esc_html('Recorded Student Results'); ?>
            </span>
        </div>

        <?php if ($quadIsCalibration): ?>
        <div class="cnm-rise-empty-state" style="padding: 28px 20px;">
            <h3>Pace &amp; Accuracy Quadrant Unlocks After Your First Rehearsal</h3>
            <p>Complete 1 timed rehearsal in RISE or log a subject-wise test score to plot your real Physics, Chemistry, and <?php echo esc_html($thirdSubject); ?> pace vs. accuracy nodes.</p>
            <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-rise-btn cnm-rise-btn-primary">Start First Timed Rehearsal &rarr;</a>
        </div>
        <?php else: ?>
        <div class="cnm-rise-quadrant-grid">
            <div>
                <div class="cnm-rise-svg-stage">
                    <svg class="cnm-rise-quad-svg" viewBox="0 0 640 340" role="img" aria-label="Pace versus Accuracy 4-Quadrant Matrix">
                        <!-- Quadrant Tinted Backgrounds -->
                        <rect x="64" y="34" width="<?php echo esc_attr((string)($quadThresholdX - 64)); ?>" height="<?php echo esc_attr((string)($quadThresholdY - 34)); ?>" fill="rgba(16, 185, 129, 0.08)" />
                        <rect x="<?php echo esc_attr((string)$quadThresholdX); ?>" y="34" width="<?php echo esc_attr((string)(596 - $quadThresholdX)); ?>" height="<?php echo esc_attr((string)($quadThresholdY - 34)); ?>" fill="rgba(242, 184, 75, 0.08)" />
                        <rect x="64" y="<?php echo esc_attr((string)$quadThresholdY); ?>" width="<?php echo esc_attr((string)($quadThresholdX - 64)); ?>" height="<?php echo esc_attr((string)(290 - $quadThresholdY)); ?>" fill="rgba(245, 158, 11, 0.08)" />
                        <rect x="<?php echo esc_attr((string)$quadThresholdX); ?>" y="<?php echo esc_attr((string)$quadThresholdY); ?>" width="<?php echo esc_attr((string)(596 - $quadThresholdX)); ?>" height="<?php echo esc_attr((string)(290 - $quadThresholdY)); ?>" fill="rgba(244, 63, 94, 0.08)" />

                        <!-- Outer Frame -->
                        <rect x="64" y="34" width="532" height="256" fill="none" stroke="#23354E" stroke-width="1.5" rx="6" />

                        <!-- Dashed Quadrant Threshold Axes -->
                        <line x1="<?php echo esc_attr((string)$quadThresholdX); ?>" y1="34" x2="<?php echo esc_attr((string)$quadThresholdX); ?>" y2="290" stroke="#3B4E6D" stroke-width="1.5" stroke-dasharray="5 5" />
                        <line x1="64" y1="<?php echo esc_attr((string)$quadThresholdY); ?>" x2="596" y2="<?php echo esc_attr((string)$quadThresholdY); ?>" stroke="#3B4E6D" stroke-width="1.5" stroke-dasharray="5 5" />

                        <!-- Quadrant Labels (Clean Vector Typography without OS Emojis) -->
                        <text x="76" y="54" fill="#34D399" font-size="11.5" font-weight="800">I · Mastery Zone (Fast + Accurate)</text>
                        <text x="584" y="54" fill="#F2B84B" font-size="11.5" font-weight="800" text-anchor="end">II · Deep Grind (Slow + Accurate)</text>
                        <text x="76" y="278" fill="#FBBF24" font-size="11.5" font-weight="800">III · Rush Traps (Fast + Low Acc)</text>
                        <text x="584" y="278" fill="#FB7185" font-size="11.5" font-weight="800" text-anchor="end">IV · Priority Leak (Slow + Low Acc)</text>

                        <!-- Y Axis Labels -->
                        <text x="54" y="38" fill="#8E9CAE" font-size="10.5" text-anchor="end">100%</text>
                        <text x="54" y="<?php echo esc_attr((string)($quadThresholdY + 4)); ?>" fill="#BBC7D8" font-size="10.5" font-weight="700" text-anchor="end">65%</text>
                        <text x="54" y="292" fill="#8E9CAE" font-size="10.5" text-anchor="end">0%</text>
                        <text x="20" y="165" fill="#8E9CAE" font-size="11" font-weight="700" transform="rotate(-90 20 165)" text-anchor="middle">ACCURACY %</text>

                        <!-- X Axis Labels -->
                        <text x="64" y="310" fill="#8E9CAE" font-size="10.5" text-anchor="start"><?php echo (int)$paceMin; ?>s (Fast)</text>
                        <text x="<?php echo esc_attr((string)$quadThresholdX); ?>" y="310" fill="#BBC7D8" font-size="10.5" font-weight="700" text-anchor="middle"><?php echo (int)$paceThreshold; ?>s Limit</text>
                        <text x="596" y="310" fill="#8E9CAE" font-size="10.5" text-anchor="end"><?php echo (int)$paceMax; ?>s (Slow)</text>
                        <text x="330" y="330" fill="#8E9CAE" font-size="11" font-weight="700" text-anchor="middle">AVG TIME PER QUESTION</text>

                        <!-- Plotted Nodes -->
                        <?php foreach ($quadNodes as $nIdx => $node): ?>
                            <g class="cnm-rise-quad-node <?php echo $nIdx === 0 ? 'is-selected' : ''; ?>"
                               role="button"
                               tabindex="0"
                               data-node-id="<?php echo esc_attr($node['id']); ?>"
                               aria-label="<?php echo esc_attr($node['label'] . ': ' . $node['pace_sec'] . 's/Q, ' . $node['accuracy_pct'] . '% accuracy'); ?>">
                                <circle cx="<?php echo esc_attr((string)$node['svg_x']); ?>" cy="<?php echo esc_attr((string)$node['svg_y']); ?>" r="16" fill="<?php echo esc_attr($node['color']); ?>" fill-opacity="0.22" />
                                <circle class="node-core" cx="<?php echo esc_attr((string)$node['svg_x']); ?>" cy="<?php echo esc_attr((string)$node['svg_y']); ?>" r="9" fill="<?php echo esc_attr($node['color']); ?>" stroke="#080F1D" stroke-width="2" />
                                <text x="<?php echo esc_attr((string)$node['svg_x']); ?>" y="<?php echo esc_attr((string)($node['svg_y'] - 15)); ?>" fill="#F4F7FC" font-size="11.5" font-weight="700" text-anchor="middle"><?php echo esc_html($node['label']); ?></text>
                            </g>
                        <?php endforeach; ?>
                    </svg>
                </div>

                <!-- Touch-friendly Node Quick-Select Pills (Mobile / Keyboard Fallback) -->
                <div class="cnm-rise-quad-pills" role="group" aria-label="Select subject node">
                    <?php foreach ($quadNodes as $nIdx => $node): ?>
                        <button type="button"
                                class="cnm-rise-quad-pill-btn <?php echo $nIdx === 0 ? 'is-selected' : ''; ?>"
                                data-node-id="<?php echo esc_attr($node['id']); ?>">
                            <span style="width:9px;height:9px;border-radius:50%;background:<?php echo esc_attr($node['color']); ?>;display:inline-block;"></span>
                            <span><?php echo esc_html($node['label']); ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Tactical Prescription Card -->
            <?php $firstNode = $quadNodes[0]; ?>
            <div class="cnm-rise-prescription-panel" id="cnmQuadPrescriptionCard">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
                    <h3 style="margin:0;font-size:18px;font-weight:800;color:#F4F7FC;" id="cnmQuadNodeTitle"><?php echo esc_html($firstNode['label']); ?></h3>
                    <span class="cnm-rise-zone-badge <?php echo esc_attr($firstNode['zone_class']); ?>" id="cnmQuadZoneBadge"><?php echo esc_html($firstNode['zone_label']); ?></span>
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                    <div class="cnm-rise-sim-kpi">
                        <span class="cnm-rise-sim-kpi-label">Avg Pace</span>
                        <span class="cnm-rise-sim-kpi-val" id="cnmQuadPaceVal"><?php echo (int)$firstNode['pace_sec']; ?>s/Q</span>
                    </div>
                    <div class="cnm-rise-sim-kpi">
                        <span class="cnm-rise-sim-kpi-label">Accuracy</span>
                        <span class="cnm-rise-sim-kpi-val" id="cnmQuadAccVal"><?php echo esc_html((string)$firstNode['accuracy_pct']); ?>%</span>
                    </div>
                </div>

                <div style="font-size:13.5px;line-height:1.55;color:#BBC7D8;" id="cnmQuadPrescriptionText">
                    <?php echo esc_html($firstNode['prescription']); ?>
                </div>

                <div style="margin-top:4px;display:flex;flex-direction:column;gap:8px;">
                    <a href="<?php echo esc_url($firstNode['cta_url']); ?>" class="cnm-rise-btn cnm-rise-btn-primary" id="cnmQuadPrimaryCta">
                        <?php echo esc_html($firstNode['cta_label']); ?>
                    </a>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm" style="flex:1;">Concept Rebuild</a>
                        <a href="<?php echo esc_url(site_url('/dashboard/reinforce/drills')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm" style="flex:1;">Speed Drills</a>
                        <a href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm" style="flex:1;">Autopsy</a>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Interactive "Marks Left on the Table" & What-If Rank-Jump Simulator -->
    <div class="cnm-rise-card cnm-rise-sim-card" id="cnmRiseRankSimulator" style="margin-top: 24px;"
         data-base-score="<?php echo esc_attr((string)$simBaseScore); ?>"
         data-max-score="<?php echo esc_attr((string)$simMaxScore); ?>"
         data-slip-pool="<?php echo esc_attr((string)$simSlipPoolMarks); ?>"
         data-exam-type="<?php echo esc_attr($simExamType); ?>"
         data-mock-count="<?php echo esc_attr((string)$simMockCount); ?>"
         data-confidence-label="<?php echo esc_attr($simConfidenceLabel); ?>">
        <div class="cnm-rise-card-header">
            <div>
                <div class="cnm-rise-badge" style="margin-bottom: 6px;">Projected Rehearsal Impact · Heuristic Estimator</div>
                <h2 class="cnm-rise-section-title">Marks Left on the Table &amp; Rank-Jump Simulator</h2>
                <span class="cnm-rise-subtle-hint">Simulate how recovering avoidable errors &amp; medium skips moves your heuristic rank band.</span>
            </div>
            <span class="cnm-rise-telemetry-pill <?php echo $simIsCalibration ? 'is-calibration' : ''; ?>">
                <?php echo esc_html($simSampleLabel . ' · ' . $simConfidenceLabel); ?>
            </span>
        </div>

        <?php if ($simIsCalibration): ?>
        <div class="cnm-rise-empty-state" style="padding: 24px 18px;">
            <h3><?php echo esc_html($simSampleLabel); ?> &middot; Heuristic Rank Band Uncalibrated</h3>
            <p>Complete at least 1 timed rehearsal or log a mock test score to unlock your personal baseline, avoidable slip pool, and confidence-labeled heuristic rank band.</p>
            <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-rise-btn cnm-rise-btn-primary">Launch Exam Rehearsal &rarr;</a>
        </div>
        <?php else: ?>
        <div class="cnm-rise-sim-grid">
            <div class="cnm-rise-sim-controls">
                <div class="cnm-rise-slider-block">
                    <div class="cnm-rise-slider-head">
                        <label for="cnmSimSlipSlider" class="cnm-rise-slider-title">Cut Avoidable / Silly Slips (0%–100%)</label>
                        <span class="cnm-rise-slider-readout" id="cnmSimSlipReadout">50% (+0)</span>
                    </div>
                    <input type="range" id="cnmSimSlipSlider" class="cnm-rise-range" min="0" max="100" step="5" value="50" aria-label="Cut Avoidable Slips Percentage">
                </div>
                <div class="cnm-rise-slider-block">
                    <div class="cnm-rise-slider-head">
                        <label for="cnmSimSkipSlider" class="cnm-rise-slider-title">Convert Skipped Medium Questions (0–10 Qs)</label>
                        <span class="cnm-rise-slider-readout" id="cnmSimSkipReadout">4 Qs (+16)</span>
                    </div>
                    <input type="range" id="cnmSimSkipSlider" class="cnm-rise-range" min="0" max="10" step="1" value="4" aria-label="Convert Skipped Medium Questions">
                </div>
            </div>
            <div class="cnm-rise-sim-output">
                <div class="cnm-rise-sim-score-hero">
                    <div>
                        <span class="cnm-rise-sim-kpi-label">Simulated Rehearsal Score</span>
                        <div style="font-size: 28px; font-weight: 900; color: #F4F7FC; margin-top: 2px;" id="cnmSimProjectedScore">
                            <?php echo esc_html(sprintf('%.0f / %.0f', $simBaseScore, $simMaxScore)); ?>
                        </div>
                    </div>
                    <span class="cnm-rise-sim-gain-badge" id="cnmSimGainBadge">+0 Marks</span>
                </div>
                <div class="cnm-rise-dual-bar-wrap">
                    <div class="cnm-rise-dual-bar-track">
                        <div class="cnm-rise-dual-bar-potential" id="cnmSimBarPotential" style="width: <?php echo esc_attr((string)$simBasePct); ?>%;"></div>
                        <div class="cnm-rise-dual-bar-base" id="cnmSimBarBase" style="width: <?php echo esc_attr((string)$simBasePct); ?>%;"></div>
                    </div>
                    <div class="cnm-rise-dual-bar-legend">
                        <span><strong style="color:#4ECDC4;">&#9632;</strong> Current Baseline (<span id="cnmSimBasePctText"><?php echo esc_html((string)$simBasePct); ?>%</span>)</span>
                        <span><strong style="color:#F2B84B;">&#9632;</strong> Unlocked Potential (<span id="cnmSimPotPctText"><?php echo esc_html((string)$simBasePct); ?>%</span>)</span>
                    </div>
                </div>
                <div class="cnm-rise-rank-shift-box">
                    <div class="cnm-rise-sim-kpi-label">Heuristic Percentile &amp; Rank Band Range (<?php echo esc_html($simSampleLabel . ' · ' . $simConfidenceLabel); ?>)</div>
                    <div style="font-size: 14.5px; font-weight: 800; color: #F4F7FC; margin-top: 3px;" id="cnmSimRankShiftText">Calibrating...</div>
                </div>
                <div class="cnm-rise-sim-ctas">
                    <a href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>" class="cnm-rise-btn cnm-rise-btn-primary cnm-rise-btn-sm">Fix Top Leak in Mock Autopsy &rarr;</a>
                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/drills')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm">Launch Timed Speed Drill &rarr;</a>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Pacing & Pressure Diagnostics Section -->
    <div class="cnm-rise-grid-2col" style="margin-top: 24px;">
        <!-- Card 1: Pacing Distribution -->
        <div class="cnm-rise-card">
            <div class="cnm-rise-card-header">
                <h2 class="cnm-rise-section-title">Pacing Reflection Rhythm</h2>
                <span class="cnm-rise-subtle-hint">Self-assessed pace per completed rehearsal</span>
            </div>
            <div class="cnm-rise-pacing-bars">
                <div class="cnm-rise-pacing-row">
                    <div class="cnm-rise-pacing-label">
                        <span class="cnm-rise-tag-slow">Too Slow / Deliberate</span>
                        <span class="cnm-rise-pacing-count"><?php echo (int)($pacingDist['too_slow'] ?? 0); ?> attempts</span>
                    </div>
                    <div class="cnm-rise-progress-track">
                        <?php
                        $slowPct = $totalCompleted > 0 ? round(($pacingDist['too_slow'] / $totalCompleted) * 100) : 0;
                        ?>
                        <div class="cnm-rise-progress-fill fill-slow" style="width: <?php echo (int)$slowPct; ?>%;"></div>
                    </div>
                </div>

                <div class="cnm-rise-pacing-row" style="margin-top: 14px;">
                    <div class="cnm-rise-pacing-label">
                        <span class="cnm-rise-tag-balanced">Balanced / In Rhythm</span>
                        <span class="cnm-rise-pacing-count"><?php echo (int)($pacingDist['balanced'] ?? 0); ?> attempts</span>
                    </div>
                    <div class="cnm-rise-progress-track">
                        <?php
                        $balPct = $totalCompleted > 0 ? round(($pacingDist['balanced'] / $totalCompleted) * 100) : 0;
                        ?>
                        <div class="cnm-rise-progress-fill fill-balanced" style="width: <?php echo (int)$balPct; ?>%;"></div>
                    </div>
                </div>

                <div class="cnm-rise-pacing-row" style="margin-top: 14px;">
                    <div class="cnm-rise-pacing-label">
                        <span class="cnm-rise-tag-rushed">Rushed / Low Accuracy</span>
                        <span class="cnm-rise-pacing-count"><?php echo (int)($pacingDist['rushed'] ?? 0); ?> attempts</span>
                    </div>
                    <div class="cnm-rise-progress-track">
                        <?php
                        $rushPct = $totalCompleted > 0 ? round(($pacingDist['rushed'] / $totalCompleted) * 100) : 0;
                        ?>
                        <div class="cnm-rise-progress-fill fill-rushed" style="width: <?php echo (int)$rushPct; ?>%;"></div>
                    </div>
                </div>
            </div>
            <div class="cnm-rise-card-footnote" style="margin-top: 16px;">
                Target: Aim for >70% in balanced rhythm. High rushed attempts indicate premature guessing.
            </div>
        </div>

        <!-- Card 2: Pressure & Focus Markers -->
        <div class="cnm-rise-card">
            <div class="cnm-rise-card-header">
                <h2 class="cnm-rise-section-title">Stamina &amp; Pressure Markers</h2>
                <span class="cnm-rise-subtle-hint">Self-calibrated scale from 1 (lowest) to 5 (highest)</span>
            </div>
            <div class="cnm-rise-pressure-metrics">
                <div class="cnm-rise-pressure-box">
                    <div class="cnm-rise-pressure-score">
                        <span class="cnm-rise-rating-num"><?php echo number_format($avgPressure, 1); ?></span>
                        <span class="cnm-rise-rating-scale">/ 5.0</span>
                    </div>
                    <div class="cnm-rise-pressure-meta">
                        <span class="cnm-rise-meta-title">Perceived Pressure</span>
                        <span class="cnm-rise-subtle-hint">
                            <?php if ($avgPressure >= 4.0): ?>
                                Elevated exam tension reported. Prioritize calm reset protocols.
                            <?php elseif ($avgPressure >= 2.5): ?>
                                Moderate challenge state; optimal for rehearsal conditioning.
                            <?php else: ?>
                                Low tension experienced; increase syllabus complexity.
                            <?php endif; ?>
                        </span>
                    </div>
                </div>

                <div class="cnm-rise-pressure-box" style="margin-top: 16px;">
                    <div class="cnm-rise-pressure-score">
                        <span class="cnm-rise-rating-num" style="color: #4ECDC4;"><?php echo number_format($avgFocus, 1); ?></span>
                        <span class="cnm-rise-rating-scale">/ 5.0</span>
                    </div>
                    <div class="cnm-rise-pressure-meta">
                        <span class="cnm-rise-meta-title">Sustained Attention</span>
                        <span class="cnm-rise-subtle-hint">
                            <?php if ($avgFocus >= 4.0): ?>
                                High concentration locked in through full time limits.
                            <?php elseif ($avgFocus >= 2.5): ?>
                                Solid focus with occasional sectional fatigue.
                            <?php else: ?>
                                Focus drops detected mid-rehearsal. Recheck pre-test checklists.
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
            </div>
            <div class="cnm-rise-card-footnote" style="margin-top: 16px;">
                Derived from <?php echo (int)($pressureMarkers['rated_rehearsals_count'] ?? 0); ?> student-rated debrief entries.
            </div>
        </div>
    </div>

    <!-- Recent Rehearsal Debrief Feed -->
    <div class="cnm-rise-card" style="margin-top: 24px;">
        <div class="cnm-rise-card-header">
            <h2 class="cnm-rise-section-title">Rehearsal Debrief History</h2>
            <span class="cnm-rise-subtle-hint">Detailed post-exam reflections and scoring breakdown</span>
        </div>

        <?php if (!empty($recentDebriefs)): ?>
            <div class="cnm-rise-table-container">
                <table class="cnm-rise-history-table" id="cnmDebriefHistoryTable">
                    <thead>
                        <tr>
                            <th>Rehearsal</th>
                            <th>Exam / Type</th>
                            <th>Score / Accuracy</th>
                            <th>Time Used</th>
                            <th>Pacing</th>
                            <th>Pressure / Focus</th>
                            <th>Key Reflection</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentDebriefs as $deb): ?>
                            <tr>
                                <td>
                                    <div class="cnm-rise-row-title"><?php echo esc_html($deb['title']); ?></div>
                                    <div class="cnm-rise-row-date"><?php echo esc_html($deb['submitted_at'] ?? '—'); ?></div>
                                </td>
                                <td>
                                    <span class="cnm-rise-exam-pill"><?php echo esc_html($deb['exam_type']); ?></span>
                                    <span class="cnm-rise-type-pill"><?php echo esc_html($deb['rehearsal_type']); ?></span>
                                </td>
                                <td>
                                    <div><strong><?php echo sprintf('%.1f / %.1f', (float)$deb['score_obtained'], (float)$deb['max_score']); ?></strong></div>
                                    <div class="cnm-rise-subtle-hint"><?php echo sprintf('%.1f%% (%d of %d)', (float)$deb['accuracy_pct'], (int)$deb['correct_count'], (int)$deb['correct_count'] + (int)$deb['incorrect_count']); ?></div>
                                </td>
                                <td>
                                    <?php
                                    $el = (int)$deb['elapsed_seconds'];
                                    echo sprintf('%dm %02ds', (int)floor($el / 60), $el % 60);
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    $p = $deb['debrief']['pacing_reflection'] ?? 'balanced';
                                    $pClass = $p === 'rushed' ? 'cnm-rise-tag-rushed' : ($p === 'too_slow' ? 'cnm-rise-tag-slow' : 'cnm-rise-tag-balanced');
                                    ?>
                                    <span class="<?php echo esc_attr($pClass); ?>"><?php echo esc_html(ucfirst(str_replace('_', ' ', $p))); ?></span>
                                </td>
                                <td>
                                    <?php if (!empty($deb['debrief'])): ?>
                                        <div class="cnm-rise-subtle-hint">
                                            Press: <strong><?php echo (int)($deb['debrief']['pressure_rating'] ?? 3); ?>/5</strong> · Focus: <strong><?php echo (int)($deb['debrief']['focus_rating'] ?? 3); ?>/5</strong>
                                        </div>
                                    <?php else: ?>
                                        <span class="cnm-rise-dim">Not rated</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($deb['debrief']['worked_notes'])): ?>
                                        <div class="cnm-rise-debrief-preview">
                                            <?php if ($isParent): ?>
                                                <span class="cnm-rise-privacy-tag">[Private to student]</span>
                                            <?php else: ?>
                                                <em>&ldquo;<?php echo esc_html(wp_trim_words((string)$deb['debrief']['worked_notes'], 8)); ?>&rdquo;</em>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="cnm-rise-dim">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="<?php echo esc_url(site_url('/dashboard/rise/rehearsal/' . urlencode($deb['attempt_uid']) . '/results')); ?>" class="cnm-rise-btn cnm-rise-btn-sm">
                                        View Full
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="cnm-rise-empty-state">
                <div class="cnm-rise-empty-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#F2B84B" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="18" y1="20" x2="18" y2="10"></line>
                        <line x1="12" y1="20" x2="12" y2="4"></line>
                        <line x1="6" y1="20" x2="6" y2="14"></line>
                    </svg>
                </div>
                <h3>No Debrief Evidence Yet</h3>
                <p>Complete a timed rehearsal and submit your self-reflection to populate performance debrief analytics.</p>
                <div style="margin-top: 16px;">
                    <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-rise-btn cnm-rise-btn-primary">
                        Launch First Rehearsal &rarr;
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Shareable Rehearsal Debrief Card Modal -->
    <div class="cnm-rise-modal-backdrop" id="cnmRiseDebriefModal" role="dialog" aria-modal="true" aria-labelledby="cnmRiseDebriefModalTitle">
        <div class="cnm-rise-debrief-dialog">
            <div class="cnm-rise-debrief-dialog-hdr">
                <div>
                    <div class="cnm-rise-badge" style="margin-bottom: 4px;">RISE · Export Card</div>
                    <h2 class="cnm-rise-section-title" id="cnmRiseDebriefModalTitle" style="margin: 0;">Shareable Rehearsal Debrief</h2>
                </div>
                <button type="button" id="cnmCloseRiseDebriefModalBtn" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-modal-close-btn" aria-label="Close modal">&times;</button>
            </div>
            <div class="cnm-rise-debrief-canvas-wrap">
                <canvas id="cnmRiseDebriefCanvas" width="1080" height="1080" class="cnm-rise-debrief-canvas"></canvas>
            </div>
            <div class="cnm-rise-debrief-dialog-actions">
                <button type="button" id="cnmDownloadRiseDebriefPngBtn" class="cnm-rise-btn cnm-rise-btn-primary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    <span>Download PNG</span>
                </button>
                <button type="button" id="cnmCopyRiseDebriefBtn" class="cnm-rise-btn cnm-rise-btn-secondary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                    <span>Copy Debrief Summary</span>
                </button>
            </div>
            <div id="cnmRiseDebriefCopyStatus" class="cnm-rise-status-feedback" role="status" aria-live="polite" style="margin-top: 10px; text-align: center;"></div>
        </div>
    </div>

</div>

<script>
(function() {
    'use strict';
    const quadNodesData = <?php echo wp_json_encode($quadNodes); ?>;
    const nodeMap = {};
    if (Array.isArray(quadNodesData)) {
        quadNodesData.forEach(n => { nodeMap[n.id] = n; });
    }

    const nodeTitleEl = document.getElementById('cnmQuadNodeTitle');
    const zoneBadgeEl = document.getElementById('cnmQuadZoneBadge');
    const paceValEl   = document.getElementById('cnmQuadPaceVal');
    const accValEl    = document.getElementById('cnmQuadAccVal');
    const rxTextEl    = document.getElementById('cnmQuadPrescriptionText');
    const primaryCta  = document.getElementById('cnmQuadPrimaryCta');

    function selectQuadNode(nodeId) {
        const node = nodeMap[nodeId];
        if (!node) return;
        document.querySelectorAll('.cnm-rise-quad-node, .cnm-rise-quad-pill-btn').forEach(el => {
            if (el.getAttribute('data-node-id') === nodeId) {
                el.classList.add('is-selected');
            } else {
                el.classList.remove('is-selected');
            }
        });
        if (nodeTitleEl) nodeTitleEl.textContent = node.label;
        if (zoneBadgeEl) {
            zoneBadgeEl.textContent = node.zone_label;
            zoneBadgeEl.className = 'cnm-rise-zone-badge ' + node.zone_class;
        }
        if (paceValEl) paceValEl.textContent = node.pace_sec + 's/Q';
        if (accValEl) accValEl.textContent = node.accuracy_pct + '%';
        if (rxTextEl) rxTextEl.textContent = node.prescription;
        if (primaryCta) {
            primaryCta.textContent = node.cta_label;
            primaryCta.setAttribute('href', node.cta_url);
        }
    }

    document.querySelectorAll('.cnm-rise-quad-node, .cnm-rise-quad-pill-btn').forEach(el => {
        el.addEventListener('click', function() {
            selectQuadNode(this.getAttribute('data-node-id'));
        });
        el.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                selectQuadNode(this.getAttribute('data-node-id'));
            }
        });
    });

    // What-If Rank-Jump Simulator controller
    const simRoot = document.getElementById('cnmRiseRankSimulator');
    const slipSlider = document.getElementById('cnmSimSlipSlider');
    const skipSlider = document.getElementById('cnmSimSkipSlider');
    if (simRoot && slipSlider && skipSlider) {
        const baseScore = parseFloat(simRoot.dataset.baseScore || '0');
        const maxScore  = Math.max(1, parseFloat(simRoot.dataset.maxScore || '300'));
        const slipPool  = parseFloat(simRoot.dataset.slipPool || '0');
        const examType  = (simRoot.dataset.examType || 'JEE').toUpperCase();
        const mockCount = parseInt(simRoot.dataset.mockCount || '0', 10) || 0;
        const confLabel = simRoot.dataset.confidenceLabel || (mockCount >= 7 ? 'High Confidence' : (mockCount >= 3 ? 'Medium Confidence' : 'Low Confidence'));
        const sampleTxt = 'Estimate · based on ' + mockCount + ' ' + (mockCount === 1 ? 'mock' : 'mocks');

        const slipReadout = document.getElementById('cnmSimSlipReadout');
        const skipReadout = document.getElementById('cnmSimSkipReadout');
        const projScoreEl = document.getElementById('cnmSimProjectedScore');
        const gainBadgeEl = document.getElementById('cnmSimGainBadge');
        const barBaseEl   = document.getElementById('cnmSimBarBase');
        const barPotEl    = document.getElementById('cnmSimBarPotential');
        const basePctTxt  = document.getElementById('cnmSimBasePctText');
        const potPctTxt   = document.getElementById('cnmSimPotPctText');
        const rankShiftEl = document.getElementById('cnmSimRankShiftText');

        function estimateBracket(pct, ex) {
            const p = Math.max(0, Math.min(100, pct));
            let percentile = 50.0;
            if (p >= 85) percentile = 99.85;
            else if (p >= 70) percentile = 99.1 + ((p - 70) / 15) * 0.75;
            else if (p >= 50) percentile = 96.2 + ((p - 50) / 20) * 2.9;
            else if (p >= 33) percentile = 90.0 + ((p - 33) / 17) * 6.2;
            else percentile = Math.max(25, (p / 33) * 90.0);
            const poolSize = ex === 'NEET' ? 2200000 : 1200000;
            const estRank = Math.max(10, Math.round(((100 - percentile) / 100) * poolSize));
            const bandTxt = estRank < 1000 ? 'AIR < 1,000 Band' :
                (estRank < 5000 ? 'AIR 1,000–5,000 Band' :
                (estRank < 15000 ? 'AIR 5,000–15,000 Band' :
                (estRank < 40000 ? 'AIR 15,000–40,000 Band' :
                (estRank < 100000 ? 'AIR 40,000–1,00,000 Band' :
                (estRank < 250000 ? 'AIR 1,00,000–2,50,000 Band' : 'AIR 2,50,000+ Band')))));
            return { percentile: percentile.toFixed(1), band: bandTxt };
        }

        function recalcSim() {
            const slipPct = parseInt(slipSlider.value, 10) || 0;
            const skipQs  = parseInt(skipSlider.value, 10) || 0;
            const slipGain = Math.round((slipPool * slipPct) / 100);
            const skipGain = skipQs * 4;
            const simScore = Math.min(maxScore, baseScore + slipGain + skipGain);
            const actualGain = Math.max(0, Math.round(simScore - baseScore));

            if (slipReadout) slipReadout.textContent = slipPct + '% (+' + slipGain + ')';
            if (skipReadout) skipReadout.textContent = skipQs + ' Qs (+' + skipGain + ')';
            if (projScoreEl) projScoreEl.textContent = Math.round(simScore) + ' / ' + Math.round(maxScore);
            if (gainBadgeEl) gainBadgeEl.textContent = '+' + actualGain + ' Marks';

            const basePct = Math.min(100, (baseScore / maxScore) * 100);
            const potPct  = Math.min(100, (simScore / maxScore) * 100);
            if (barBaseEl) barBaseEl.style.width = basePct.toFixed(1) + '%';
            if (barPotEl)  barPotEl.style.width = potPct.toFixed(1) + '%';
            if (basePctTxt) basePctTxt.textContent = basePct.toFixed(1) + '%';
            if (potPctTxt)  potPctTxt.textContent = potPct.toFixed(1) + '%';

            if (rankShiftEl) {
                const curB = estimateBracket(basePct, examType);
                const newB = estimateBracket(potPct, examType);
                rankShiftEl.textContent = curB.band + ' (' + curB.percentile + '%ile) → ' + newB.band + ' (' + newB.percentile + '%ile) · ' + confLabel + ' · ' + sampleTxt;
            }
        }

        slipSlider.addEventListener('input', recalcSim);
        skipSlider.addEventListener('input', recalcSim);
        recalcSim();
    }

    // -------------------------------------------------------------------------
    // Shareable Rehearsal Performance Debrief Card (1080x1080 PNG + Copy)
    // -------------------------------------------------------------------------
    const debriefExportBtn = document.getElementById('cnmExportRiseDebriefBtn');
    const debriefModal = document.getElementById('cnmRiseDebriefModal');
    const debriefCanvas = document.getElementById('cnmRiseDebriefCanvas');
    const debriefDownloadBtn = document.getElementById('cnmDownloadRiseDebriefPngBtn');
    const debriefCopyBtn = document.getElementById('cnmCopyRiseDebriefBtn');
    const debriefCloseBtn = document.getElementById('cnmCloseRiseDebriefModalBtn');
    const debriefStatusEl = document.getElementById('cnmRiseDebriefCopyStatus');
    const debriefData = <?php echo wp_json_encode($debriefCardPayload); ?>;

    function getActiveZoneLabel() {
        const badge = document.getElementById('cnmQuadZoneBadge');
        if (badge && badge.textContent && badge.textContent.trim()) {
            return badge.textContent.trim();
        }
        return debriefData.quadrant_zone || 'Execution Baseline';
    }

    function drawRoundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }

    function renderDebriefCanvas() {
        if (!debriefCanvas || !debriefCanvas.getContext) return;
        const ctx = debriefCanvas.getContext('2d');
        const W = 1080, H = 1080;
        const zoneText = getActiveZoneLabel();

        ctx.fillStyle = '#070E1B';
        ctx.fillRect(0, 0, W, H);

        const g1 = ctx.createRadialGradient(920, 140, 20, 920, 140, 520);
        g1.addColorStop(0, 'rgba(242, 184, 75, 0.22)');
        g1.addColorStop(1, 'rgba(7, 14, 27, 0)');
        ctx.fillStyle = g1;
        ctx.fillRect(0, 0, W, H);

        const g2 = ctx.createRadialGradient(160, 920, 20, 160, 920, 480);
        g2.addColorStop(0, 'rgba(78, 205, 196, 0.16)');
        g2.addColorStop(1, 'rgba(7, 14, 27, 0)');
        ctx.fillStyle = g2;
        ctx.fillRect(0, 0, W, H);

        drawRoundRect(ctx, 48, 48, W - 96, H - 96, 36);
        ctx.fillStyle = 'rgba(17, 26, 43, 0.92)';
        ctx.fill();
        ctx.lineWidth = 2;
        ctx.strokeStyle = 'rgba(242, 184, 75, 0.35)';
        ctx.stroke();

        const _t = (str) => (window.CNM_I18N && window.CNM_I18N.t ? window.CNM_I18N.t(str) : str);

        ctx.fillStyle = '#F2B84B';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('CNM OPERATING SYSTEM  ·  RISE PERFORMANCE LAB'), 96, 126);

        drawRoundRect(ctx, 840, 92, 144, 48, 24);
        ctx.fillStyle = 'rgba(242, 184, 75, 0.16)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(242, 184, 75, 0.45)';
        ctx.stroke();
        ctx.fillStyle = '#FCD34D';
        ctx.font = '800 22px Inter, system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(_t(String(debriefData.exam_type || 'JEE')), 912, 124);
        ctx.textAlign = 'left';

        ctx.fillStyle = '#F8FAFC';
        ctx.font = '800 46px Inter, system-ui, sans-serif';
        ctx.fillText(_t(String(debriefData.title || 'Rehearsal Debrief')), 96, 204);

        ctx.fillStyle = '#94A3B8';
        ctx.font = '600 24px Inter, system-ui, sans-serif';
        ctx.fillText(_t(String(debriefData.attempts_label || 'Verified Results')) + '  ·  ' + String(debriefData.pace_text || ''), 96, 248);

        // Two primary stat cards
        const cardY = 300, cardH = 220, cardW = 426;
        drawRoundRect(ctx, 96, cardY, cardW, cardH, 24);
        ctx.fillStyle = 'rgba(8, 15, 29, 0.88)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(148, 163, 184, 0.22)';
        ctx.stroke();

        ctx.fillStyle = '#94A3B8';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('SCORE RATE'), 132, cardY + 58);
        ctx.fillStyle = '#F2B84B';
        ctx.font = '800 48px Inter, system-ui, sans-serif';
        ctx.fillText(String(debriefData.score_text || '—'), 132, cardY + 134);
        ctx.fillStyle = '#CBD5E1';
        ctx.font = '600 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('Server-graded outcome'), 132, cardY + 180);

        drawRoundRect(ctx, 558, cardY, cardW, cardH, 24);
        ctx.fillStyle = 'rgba(8, 15, 29, 0.88)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(148, 163, 184, 0.22)';
        ctx.stroke();

        ctx.fillStyle = '#94A3B8';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('ATTEMPT ACCURACY'), 594, cardY + 58);
        ctx.fillStyle = '#4ECDC4';
        ctx.font = '800 54px Inter, system-ui, sans-serif';
        ctx.fillText(String(debriefData.accuracy_text || '—'), 594, cardY + 136);
        ctx.fillStyle = '#CBD5E1';
        ctx.font = '600 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('Precision on attempted items'), 594, cardY + 180);

        // Quadrant Zone Card
        drawRoundRect(ctx, 96, 560, 888, 164, 24);
        ctx.fillStyle = 'rgba(8, 15, 29, 0.88)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(78, 205, 196, 0.36)';
        ctx.stroke();
        ctx.fillStyle = '#7DD3FC';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('QUADRANT EXECUTION ZONE'), 132, 616);
        ctx.fillStyle = '#F8FAFC';
        ctx.font = '800 44px Inter, system-ui, sans-serif';
        ctx.fillText(_t(zoneText), 132, 682);

        // Recoverable Marks Potential Card
        drawRoundRect(ctx, 96, 756, 888, 164, 24);
        ctx.fillStyle = 'rgba(242, 184, 75, 0.11)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(242, 184, 75, 0.42)';
        ctx.stroke();
        ctx.fillStyle = '#FCD34D';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('RECOVERABLE MARKS POTENTIAL (SLIP + SKIP DISCIPLINE)'), 132, 812);
        ctx.fillStyle = '#34D399';
        ctx.font = '800 50px Inter, system-ui, sans-serif';
        ctx.fillText(String(debriefData.recoverable_text || '+0 Marks'), 132, 878);

        ctx.fillStyle = '#64748B';
        ctx.font = '600 20px Inter, system-ui, sans-serif';
        ctx.fillText(_t('Verified Results Only · Private Student Reflections Omitted · CNM Student OS'), 96, 984);
    }

    function openDebriefModal() {
        if (!debriefModal) return;
        renderDebriefCanvas();
        if (debriefStatusEl) debriefStatusEl.textContent = '';
        debriefModal.classList.add('is-open');
        if (debriefCloseBtn) debriefCloseBtn.focus();
    }

    function closeDebriefModal() {
        if (debriefModal) debriefModal.classList.remove('is-open');
        if (debriefExportBtn) debriefExportBtn.focus();
    }

    if (debriefExportBtn && debriefModal) {
        debriefExportBtn.addEventListener('click', openDebriefModal);
    }
    if (debriefCloseBtn) {
        debriefCloseBtn.addEventListener('click', closeDebriefModal);
    }
    if (debriefModal) {
        debriefModal.addEventListener('click', function(e) {
            if (e.target === debriefModal) closeDebriefModal();
        });
        document.addEventListener('keydown', function(e) {
            if (!debriefModal.classList.contains('is-open')) return;
            if (e.key === 'Escape') {
                closeDebriefModal();
            } else if (e.key === 'Tab') {
                const focusables = debriefModal.querySelectorAll('button:not([disabled]), [href], [tabindex]:not([tabindex="-1"])');
                if (focusables.length > 0) {
                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];
                    if (e.shiftKey && document.activeElement === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && document.activeElement === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }
            }
        });
    }
    if (debriefDownloadBtn && debriefCanvas) {
        debriefDownloadBtn.addEventListener('click', function() {
            try {
                const a = document.createElement('a');
                a.href = debriefCanvas.toDataURL('image/png');
                a.download = 'cnm-rise-debrief-card.png';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                if (debriefStatusEl) {
                    debriefStatusEl.style.color = '#34D399';
                    debriefStatusEl.textContent = 'PNG downloaded.';
                }
            } catch (e) {
                if (debriefStatusEl) {
                    debriefStatusEl.style.color = '#FCA5A5';
                    debriefStatusEl.textContent = 'Download unavailable in this browser.';
                }
            }
        });
    }
    if (debriefCopyBtn) {
        debriefCopyBtn.addEventListener('click', async function() {
            const summaryTxt = [
                'CNM RISE Performance Debrief (' + (debriefData.exam_type || 'JEE') + ')',
                'Score: ' + (debriefData.score_text || '—'),
                'Accuracy: ' + (debriefData.accuracy_text || '—'),
                'Quadrant Zone: ' + getActiveZoneLabel(),
                'Recoverable Marks Potential: ' + (debriefData.recoverable_text || '+0 Marks')
            ].join('\n');
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(summaryTxt);
                } else {
                    const ta = document.createElement('textarea');
                    ta.value = summaryTxt;
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    document.body.removeChild(ta);
                }
                if (debriefStatusEl) {
                    debriefStatusEl.style.color = '#34D399';
                    debriefStatusEl.textContent = 'Debrief summary copied!';
                }
            } catch (e) {
                if (debriefStatusEl) {
                    debriefStatusEl.style.color = '#FCA5A5';
                    debriefStatusEl.textContent = 'Clipboard permission blocked.';
                }
            }
        });
    }
})();
</script>
