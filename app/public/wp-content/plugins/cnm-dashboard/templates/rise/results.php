<?php
/**
 * RISE Rehearsal Results & Post-Exam Debrief Template
 *
 * Cleanly separates objective scored outcomes from student self-reflection.
 *
 * @var array $rehearsal
 * @var int $studentId
 * @var bool $is_parent_view
 */

if (!defined('ABSPATH')) {
    exit;
}

$uid         = (string)$rehearsal['attempt_uid'];
$title       = (string)$rehearsal['title'];
$examType    = (string)$rehearsal['exam_type'];
$scoreObtained = (float)$rehearsal['score_obtained'];
$maxScore    = (float)$rehearsal['max_score'];
$summary     = (array)($rehearsal['score_summary'] ?? []);
$debrief     = (array)($rehearsal['debrief_reflection'] ?? []);
$questions   = (array)($rehearsal['questions'] ?? []);
$elapsed     = (int)$rehearsal['elapsed_seconds'];
$duration    = (int)$rehearsal['duration_seconds'];
$version     = (int)$rehearsal['version'];
$isParent    = !empty($is_parent_view);

$correctCount   = (int)($summary['correct_count'] ?? 0);
$incorrectCount = (int)($summary['incorrect_count'] ?? 0);
$unattemptedCount = (int)($summary['unattempted_count'] ?? 0);
$attemptedCount = (int)($summary['attempted_count'] ?? ($correctCount + $incorrectCount));
$accuracyPct    = (float)($summary['accuracy_pct'] ?? 0.0);
$scorePct       = (float)($summary['percentage'] ?? 0.0);

// Executive Score Breakdown & Attempt Confidence Metrics
$rules         = (array)($rehearsal['marking_rules'] ?? []);
$posPerQ       = (float)($rules['correct'] ?? 4);
$negPerQ       = abs((float)($rules['incorrect'] ?? -1));
$positiveMarks = $correctCount * $posPerQ;
$negativeBleed = $incorrectCount * $negPerQ;
$unattOppMarks = $unattemptedCount * $posPerQ;
$breakdownSum  = max(1.0, $positiveMarks + $negativeBleed + $unattOppMarks);
$posSharePct   = round(($positiveMarks / $breakdownSum) * 100, 1);
$negSharePct   = round(($negativeBleed / $breakdownSum) * 100, 1);
$unattSharePct = max(0.0, round(100.0 - $posSharePct - $negSharePct, 1));

$flagsArr = array_map('intval', (array)($rehearsal['flags'] ?? []));
$confAttempted = 0;
$confCorrect   = 0;
$flagAttempted = 0;
$flagCorrect   = 0;
foreach ($questions as $qItem) {
    if (empty($qItem['selected_choice_id'])) {
        continue;
    }
    $qid = (int)($qItem['id'] ?? 0);
    $isFlagged = in_array($qid, $flagsArr, true) || !empty($qItem['is_flagged']);
    $isRight   = !empty($qItem['is_correct']);
    if ($isFlagged) {
        $flagAttempted++;
        if ($isRight) $flagCorrect++;
    } else {
        $confAttempted++;
        if ($isRight) $confCorrect++;
    }
}
$confAccPct = $confAttempted > 0 ? round(($confCorrect / $confAttempted) * 100, 1) : 0.0;
$flagAccPct = $flagAttempted > 0 ? round(($flagCorrect / $flagAttempted) * 100, 1) : 0.0;
$avgPaceSec = $attemptedCount > 0 ? (int)round($elapsed / $attemptedCount) : 0;
$speedTierLabel = $avgPaceSec === 0 ? 'Unmeasured' : ($avgPaceSec <= 60 ? 'Sprint Pace (<=60s/Q)' : ($avgPaceSec <= 105 ? 'Balanced Pace (61–105s/Q)' : 'Deliberate Pace (>105s/Q)'));

$resPaceThresh = strtoupper($examType) === 'NEET' ? 55 : 90;
if ($attemptedCount === 0) {
    $resQuadZone = '⚡ Calibration Baseline';
} elseif (($avgPaceSec > 0 ? $avgPaceSec : $resPaceThresh) < $resPaceThresh && $accuracyPct >= 65.0) {
    $resQuadZone = '⚡ Mastery Zone';
} elseif ($accuracyPct >= 65.0) {
    $resQuadZone = '🧱 Deep Grind';
} elseif (($avgPaceSec > 0 ? $avgPaceSec : $resPaceThresh) < $resPaceThresh) {
    $resQuadZone = '⚠️ Rush Traps';
} else {
    $resQuadZone = '🚨 Priority Leak';
}
$resRecoverableMarks = max(0, (int)round($negativeBleed + ($incorrectCount * $posPerQ) + ($unattemptedCount > 0 ? min($unattOppMarks, 2 * $posPerQ) : 0)));
$debriefCardPayload = [
    'title'            => $title,
    'exam_type'        => $examType,
    'score_text'       => sprintf('%.1f / %.1f (%.1f%%)', $scoreObtained, $maxScore, $scorePct),
    'accuracy_text'    => sprintf('%.1f%%', $accuracyPct),
    'pace_text'        => $avgPaceSec > 0 ? ($avgPaceSec . 's/Q avg') : 'Untimed/Pending',
    'quadrant_zone'    => $resQuadZone,
    'recoverable_text' => '+' . $resRecoverableMarks . ' Marks',
    'attempts_label'   => sprintf('%d of %d attempted', $correctCount, $attemptedCount),
];
?>

<div class="cnm-rise-container cnm-rise-results-container" id="cnm-rise-results-root"
     data-uid="<?php echo esc_attr($uid); ?>"
     data-version="<?php echo esc_attr((string)$version); ?>"
     data-student-id="<?php echo esc_attr((string)$studentId); ?>">

    <!-- Top Navigation Header -->
    <div class="cnm-rise-results-top-nav">
        <div class="cnm-u-flex cnm-s-g-10px cnm-u-items-center cnm-u-flex-wrap">
            <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary">
                &larr; Rehearsals
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary">
                Debrief Analytics &rarr;
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/rise/exam-plan')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary">
                Exam Plan &rarr;
            </a>
        </div>
        <div class="cnm-rise-submission-meta">
            <button type="button" id="cnmExportRiseDebriefBtn" class="cnm-rise-btn cnm-rise-btn-primary cnm-rise-debrief-export-btn">
                📸 Export Rehearsal Debrief Card
            </button>
            <span class="cnm-rise-status-badge cnm-rise-status-submitted">Exam Completed &amp; Graded</span>
            <span class="cnm-rise-subtle-hint">Submitted: <?php echo esc_html($rehearsal['submitted_at'] ?? current_time('mysql')); ?></span>
        </div>
    </div>

    <?php if (!$isParent): ?>
        <!-- RISE → 2-Min Autopsy Momentum Relay -->
        <div class="cnm-relay-card cnm-rise-relay-banner cnm-s-bg-grad-135deg-rgba-16-185-129-0p15-0pct-rg cnm-s-b-1px-solid-rgba-16-185-129-0p35 cnm-s-rad-12px cnm-s-p-16px-20px cnm-u-mb-5 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-4 cnm-u-flex-wrap" id="cnmRiseAutopsyRelay">
            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3">
                <span aria-hidden="true" class="cnm-s-fs-24px">🔁</span>
                <div>
                    <span class="cnm-s-fs-11px cnm-s-fw-800 cnm-s-ls-0p08em cnm-s-tt-uppercase cnm-u-color-emerald cnm-u-block">CLOSED-LOOP MOMENTUM RELAY</span>
                    <strong class="cnm-s-fs-15px cnm-u-color-primary">Turn 1 Avoidable Slip Into +4 Marks with a 2-Minute Autopsy</strong>
                </div>
            </div>
            <a href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>" class="cnm-rise-btn cnm-rise-btn-primary cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-font-bold cnm-s-td-none cnm-s-p-0-20px" id="cnmBtnRiseAutopsyRelay">
                Momentum Relay: Turn 1 Avoidable Slip Into +4 Marks (2-Min Autopsy) &rarr;
            </a>
        </div>
    <?php endif; ?>

    <?php
    $speedAccuracy = is_array($cbt_time_analytics ?? null) ? $cbt_time_analytics : [];
    $speedPanelFile = __DIR__ . '/partials/speed-accuracy-panel.php';
    if (file_exists($speedPanelFile)) {
        include $speedPanelFile;
    }
    ?>

    <!-- ===================================================================== -->
    <!-- SECTION 1: OBJECTIVE SCORED OUTCOMES (Server Graded)                  -->
    <!-- ===================================================================== -->
    <div class="cnm-rise-card cnm-rise-score-card" id="cnmScoredOutcomesSection">
        <div class="cnm-rise-card-header">
            <div>
                <span class="cnm-rise-badge">Section 1 · Scored Outcomes</span>
                <h1 class="cnm-rise-section-title cnm-s-mt-6px"><?php echo esc_html($title); ?></h1>
            </div>
            <span class="cnm-rise-exam-pill"><?php echo esc_html($examType); ?></span>
        </div>

        <!-- Overall Score Hero Banner -->
        <?php
        $calibratedBand = class_exists(\CNM\Dashboard\Services\Rise\CbtExamEngineService::class)
            ? \CNM\Dashboard\Services\Rise\CbtExamEngineService::estimateEmpiricalPercentile($examType, $scoreObtained, $maxScore)
            : null;
        ?>
        <div class="cnm-rise-score-hero">
            <div class="cnm-rise-score-primary">
                <span class="cnm-rise-score-label">FINAL SCORE</span>
                <div class="cnm-rise-score-numbers">
                    <span class="cnm-rise-score-val"><?php echo sprintf('%.2f', $scoreObtained); ?></span>
                    <span class="cnm-rise-score-sep">/</span>
                    <span class="cnm-rise-score-max"><?php echo sprintf('%.2f', $maxScore); ?></span>
                </div>
                <div class="cnm-rise-score-pct"><?php echo sprintf('%.1f%% of total possible points', $scorePct); ?></div>
                <?php if ($calibratedBand !== null): ?>
                    <div class="cnm-rise-calibrated-band cnm-s-mt-10px cnm-s-p-8px-12px cnm-s-rad-10px cnm-s-bg-rgba-56-189-248-0p14 cnm-s-b-1px-solid-rgba-56-189-248-0p35 cnm-s-fs-0p84rem" id="cnmRiseCalibratedPercentile">
                        <strong data-no-i18n="1" class="cnm-u-text-info"><?php echo esc_html(sprintf('%.2f %%ile', (float) $calibratedBand['estimated_percentile'])); ?></strong>
                        <span>&middot; <?php echo esc_html((string) $calibratedBand['estimated_air_band']); ?></span>
                        <div class="cnm-s-fs-0p76rem cnm-s-op-0p85 cnm-s-mt-2px">
                            <?php echo esc_html((string) $calibratedBand['tier_label']); ?> (Calibrated <?php echo esc_html(str_replace('_', ' ', (string) $calibratedBand['exam_stream'])); ?> curve, scaled to <?php echo (int) $calibratedBand['canonical_max_marks']; ?>)
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Performance Metrics Grid -->
            <div class="cnm-rise-metrics-grid cnm-rise-metrics-results">
                <div class="cnm-rise-metric-box">
                    <span class="cnm-rise-metric-num cnm-u-color-emerald"><?php echo (int) $correctCount; ?></span>
                    <span class="cnm-rise-metric-title">Correct Answers</span>
                    <span class="cnm-rise-metric-desc">+4.00 marks each</span>
                </div>
                <div class="cnm-rise-metric-box">
                    <span class="cnm-rise-metric-num cnm-s-c-rose-text"><?php echo (int) $incorrectCount; ?></span>
                    <span class="cnm-rise-metric-title">Incorrect Answers</span>
                    <span class="cnm-rise-metric-desc">-1.00 marks each</span>
                </div>
                <div class="cnm-rise-metric-box">
                    <span class="cnm-rise-metric-num cnm-u-color-muted"><?php echo (int) $unattemptedCount; ?></span>
                    <span class="cnm-rise-metric-title">Unattempted</span>
                    <span class="cnm-rise-metric-desc">0.00 marks</span>
                </div>
                <div class="cnm-rise-metric-box">
                    <span class="cnm-rise-metric-num cnm-u-text-gold"><?php echo sprintf('%.1f%%', $accuracyPct); ?></span>
                    <span class="cnm-rise-metric-title">Accuracy Rate</span>
                    <span class="cnm-rise-metric-desc"><?php echo sprintf('%d of %d attempted', $correctCount, $attemptedCount); ?></span>
                </div>
            </div>
        </div>

        <?php if (!$isParent && $attemptedCount > 0 && $accuracyPct < 50.0): ?>
            <div class="cnm-decompression-card cnm-rise-decompression-card" id="cnmRiseDecompressionCard">
                <div class="cnm-decompression-head">
                    <span class="cnm-decompression-icon" aria-hidden="true">🛡️</span>
                    <span class="cnm-decompression-eyebrow">NEXT PRACTICE STEP</span>
                </div>
                <h3 class="cnm-decompression-title">
                    You finished the timed exam rehearsal — and mapped +<?php echo (int) ($incorrectCount * 4); ?> Recoverable Marks.
                </h3>
                <p class="cnm-decompression-desc">
                    Low rehearsal scores are high-value diagnostic maps, never final verdicts. Pick one calm next step:
                </p>
                <div class="cnm-decompression-actions">
                    <a href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>" class="cnm-rise-btn cnm-rise-btn-primary cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-s-td-none" id="cnmBtnRiseAutopsyStep">
                        Fix Just 1 Slip in Autopsy (2 min) →
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-s-td-none" id="cnmBtnRiseResetStep">
                        Take a 60-Second Bio-Reset First →
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <!-- Pacing & Time Allocation Bar -->
        <div class="cnm-rise-time-bar-box">
            <div class="cnm-rise-time-header">
                <span>Time Allocation:</span>
                <strong><?php echo sprintf('%dm %02ds used out of %dm 00s allocated', (int)floor($elapsed / 60), $elapsed % 60, (int)floor($duration / 60)); ?></strong>
            </div>
            <div class="cnm-rise-progress-track">
                <?php
                $timePct = min(100, max(0, ($duration > 0 ? ($elapsed / $duration) * 100 : 0)));
                ?>
                <div class="cnm-rise-progress-fill" style="width: <?php echo esc_attr(sprintf('%.1f%%', $timePct)); ?>;"></div>
            </div>
        </div>

        <!-- Executive Score Breakdown Donut, Segmented Bar & Confidence/Speed Tiers -->
        <div class="cnm-rise-results-intel-grid" id="cnmResultsBreakdownCard">
            <!-- Left: Score Breakdown Donut + Segmented Bar -->
            <div class="cnm-rise-intel-panel">
                <div class="cnm-rise-sim-kpi-label cnm-s-mb-10px">Score Composition Breakdown</div>
                <div class="cnm-rise-donut-row">
                    <div class="cnm-rise-score-donut"
                         style="background: conic-gradient(#10B981 0% <?php echo esc_attr((string)$posSharePct); ?>%, #F43F5E <?php echo esc_attr((string)$posSharePct); ?>% <?php echo esc_attr((string)($posSharePct + $negSharePct)); ?>%, #334155 <?php echo esc_attr((string)($posSharePct + $negSharePct)); ?>% 100%);"
                         aria-label="Score composition donut chart">
                        <div class="cnm-rise-score-donut-hole">
                            <span class="cnm-s-fs-16px cnm-s-fw-900 cnm-u-color-primary"><?php echo esc_html(sprintf('%.0f%%', $scorePct)); ?></span>
                            <span class="cnm-u-text-10 cnm-u-color-muted cnm-s-tt-uppercase">Net</span>
                        </div>
                    </div>
                    <div class="cnm-s-fx-1 cnm-s-minw-180px cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                        <div class="cnm-rise-stat-line">
                            <span><strong class="cnm-u-color-emerald">&#9679;</strong> Positive Marks Earned</span>
                            <strong class="cnm-u-color-emerald">+<?php echo esc_html(sprintf('%.1f', $positiveMarks)); ?></strong>
                        </div>
                        <div class="cnm-rise-stat-line">
                            <span><strong class="cnm-s-c-rose-text">&#9679;</strong> Negative Marks Bleed</span>
                            <strong class="cnm-s-c-rose-text">-<?php echo esc_html(sprintf('%.1f', $negativeBleed)); ?></strong>
                        </div>
                        <div class="cnm-rise-stat-line">
                            <span><strong class="cnm-u-color-muted">&#9679;</strong> Unattempted Opportunity</span>
                            <strong class="cnm-s-c-ink-soft"><?php echo esc_html(sprintf('%.1f pts', $unattOppMarks)); ?></strong>
                        </div>
                    </div>
                </div>
                <div class="cnm-rise-rounds-bar cnm-s-h-12px cnm-s-m-14px-0-6px" aria-label="Score segmented composition bar">
                    <div class="cnm-rise-round-seg" style="width: <?php echo esc_attr((string)$posSharePct); ?>%; background: #10B981;"></div>
                    <div class="cnm-rise-round-seg" style="width: <?php echo esc_attr((string)$negSharePct); ?>%; background: #F43F5E;"></div>
                    <div class="cnm-rise-round-seg" style="width: <?php echo esc_attr((string)$unattSharePct); ?>%; background: #334155;"></div>
                </div>
            </div>

            <!-- Right: Attempt Confidence / Speed Tier & Autopsy Recovery CTA -->
            <div class="cnm-rise-intel-panel cnm-u-justify-between">
                <div>
                    <div class="cnm-rise-sim-kpi-label cnm-s-mb-10px">Accuracy by Attempt Confidence &amp; Speed Tier</div>
                    <div class="cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-130px-1fr cnm-s-g-10px cnm-s-mb-14px">
                        <div class="cnm-rise-sim-kpi">
                            <span class="cnm-rise-sim-kpi-label">Direct / Unflagged</span>
                            <span class="cnm-rise-sim-kpi-val cnm-s-c-teal cnm-s-fs-18px"><?php echo esc_html($confAttempted > 0 ? sprintf('%.0f%%', $confAccPct) : '—'); ?></span>
                            <span class="cnm-rise-subtle-hint"><?php echo (int)$confCorrect; ?> / <?php echo (int)$confAttempted; ?> Qs</span>
                        </div>
                        <div class="cnm-rise-sim-kpi">
                            <span class="cnm-rise-sim-kpi-label">Flagged / Reviewed</span>
                            <span class="cnm-rise-sim-kpi-val cnm-u-text-gold cnm-s-fs-18px"><?php echo esc_html($flagAttempted > 0 ? sprintf('%.0f%%', $flagAccPct) : '0 Qs'); ?></span>
                            <span class="cnm-rise-subtle-hint"><?php echo (int)$flagCorrect; ?> / <?php echo (int)$flagAttempted; ?> Qs</span>
                        </div>
                        <div class="cnm-rise-sim-kpi">
                            <span class="cnm-rise-sim-kpi-label">Avg Speed Tier</span>
                            <span class="cnm-rise-sim-kpi-val cnm-s-c-violet cnm-s-fs-14px cnm-s-lh-1p3"><?php echo esc_html($speedTierLabel); ?></span>
                            <span class="cnm-rise-subtle-hint"><?php echo (int)$avgPaceSec; ?>s / attempted Q</span>
                        </div>
                    </div>
                </div>

                <a href="<?php echo esc_url(site_url('/dashboard/refocus/mock-autopsy?rise_uid=' . rawurlencode($uid))); ?>" class="cnm-rise-btn cnm-rise-btn-primary cnm-rise-autopsy-glow-cta" id="cnmRunMockAutopsyCta">
                    &#128300; Run 3-Minute Mock Autopsy to Recover Lost Marks &rarr;
                </a>
            </div>
        </div>

        <!-- Detailed Question Review List -->
        <div class="cnm-rise-q-review-block">
            <h3 class="cnm-rise-subheading">Detailed Question Review &amp; Explanations</h3>
            
            <div class="cnm-rise-review-list">
                <?php foreach ($questions as $idx => $q): ?>
                    <?php
                    $isCorrect = !empty($q['is_correct']);
                    $hasAnswered = !empty($q['selected_choice_id']);
                    $statusClass = $hasAnswered ? ($isCorrect ? 'q-correct' : 'q-incorrect') : 'q-unattempted';
                    ?>
                    <article class="cnm-rise-review-item <?php echo esc_attr($statusClass); ?>">
                        <div class="cnm-rise-review-item-header">
                            <span class="cnm-rise-review-q-num">Question <?php echo (int)($idx + 1); ?></span>
                            <div class="cnm-rise-review-badges">
                                <span class="cnm-rise-topic-pill"><?php echo esc_html($q['topic'] ?? $q['subject']); ?></span>
                                <?php if ($isCorrect): ?>
                                    <span class="cnm-rise-tag cnm-rise-tag-correct">Correct (+4.00)</span>
                                <?php elseif ($hasAnswered): ?>
                                    <span class="cnm-rise-tag cnm-rise-tag-incorrect">Incorrect (-1.00)</span>
                                <?php else: ?>
                                    <span class="cnm-rise-tag cnm-rise-tag-unattempted">Unattempted (0.00)</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="cnm-rise-review-q-text" data-no-i18n="1">
                            <?php echo esc_html($q['question_text']); ?>
                        </div>

                        <!-- Choices comparison -->
                        <div class="cnm-rise-review-choices">
                            <?php foreach ($q['choices'] as $c): ?>
                                <?php
                                $isChosen = ($q['selected_choice_id'] === $c['id']);
                                $isRight = ($q['correct_choice_id'] === $c['id']);
                                $choiceCls = 'cnm-rise-review-choice';
                                if ($isRight) $choiceCls .= ' is-correct-choice';
                                if ($isChosen && !$isRight) $choiceCls .= ' is-incorrect-choice';
                                ?>
                                <div class="<?php echo esc_attr($choiceCls); ?>">
                                    <span class="cnm-rise-choice-bullet"><?php echo esc_html(strtoupper($c['id'])); ?></span>
                                    <span class="cnm-rise-choice-text" data-no-i18n="1"><?php echo esc_html($c['text']); ?></span>
                                    <?php if ($isChosen && $isRight): ?>
                                        <span class="cnm-rise-choice-mark cnm-u-color-emerald">&#10003; Your Answer (Correct)</span>
                                    <?php elseif ($isChosen && !$isRight): ?>
                                        <span class="cnm-rise-choice-mark cnm-s-c-rose-text">&#10007; Your Answer</span>
                                    <?php elseif ($isRight): ?>
                                        <span class="cnm-rise-choice-mark cnm-u-color-emerald">&#10003; Correct Answer</span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Authoritative Solution Explanation -->
                        <?php if (!empty($q['explanation'])): ?>
                            <div class="cnm-rise-explanation-box">
                                <strong>Solution &amp; Rationale:</strong>
                                <p data-no-i18n="1"><?php echo esc_html($q['explanation']); ?></p>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- SECTION 2: STUDENT SELF-REFLECTION & DEBRIEF (Student Reported)       -->
    <!-- Cleanly separated boundary preserving honest reflection               -->
    <!-- ===================================================================== -->
    <div class="cnm-rise-card cnm-rise-debrief-card" id="cnmSelfReflectionSection">
        <div class="cnm-rise-card-header">
            <div>
                <span class="cnm-rise-badge cnm-s-bg-rgba-244-63-94-0p15 cnm-s-c-rose-text cnm-s-bc-rgba-244-63-94-0p3">
                    Section 2 · Self-Reflection
                </span>
                <h2 class="cnm-rise-section-title cnm-s-mt-6px">Post-Exam Debrief &amp; Pacing Reflection</h2>
            </div>
            <span class="cnm-rise-subtle-hint">Student-reported internal state (non-clinical)</span>
        </div>

        <p class="cnm-rise-lead cnm-s-fs-14px cnm-u-mb-5">
            Reflect on your exam state, pacing friction, and pressure triggers.
            All ratings below are self-reported for reflective insight and deliberately separated from your objective test score.
        </p>

        <?php if ($isParent): ?>
            <!-- Parent read-only view: private self-reflection ratings & notes are redacted -->
            <?php
                $hasDebriefSubmission = !empty($debrief) && (
                    !empty($debrief['submitted_at']) ||
                    !empty($debrief['updated_at']) ||
                    (isset($debrief['pressure_rating']) && $debrief['pressure_rating'] !== null && $debrief['pressure_rating'] !== '') ||
                    (isset($debrief['focus_rating']) && $debrief['focus_rating'] !== null && $debrief['focus_rating'] !== '') ||
                    (!empty($debrief['pacing_reflection']))
                );
            ?>
            <div class="cnm-rise-debrief-parent-view cnm-s-p-16px cnm-s-rad-10px cnm-s-bg-rgba-15-23-42-0p55 cnm-s-b-1px-solid-rgba-148-163-184-0p2">
                <div class="cnm-u-font-bold cnm-u-color-primary cnm-s-mb-6px">
                    <?php echo $hasDebriefSubmission ? 'Student Debrief Status: Submitted (Private)' : 'Student Debrief Status: Not submitted yet'; ?>
                </div>
                <p class="cnm-u-m-0 cnm-s-fs-13p5px cnm-u-color-muted cnm-s-lh-1p5">
                    Personal pressure ratings, focus ratings, and pacing reflections are private to the student in parent read-only view.
                </p>
            </div>
        <?php else: ?>
            <!-- Interactive Student Reflection Form -->
            <form id="cnmDebriefForm" onsubmit="return false;">
                <div class="cnm-rise-form-row">
                    <!-- Pressure Level -->
                    <div class="cnm-rise-form-group cnm-rise-col-half">
                        <label for="cnmPressureRange" class="cnm-rise-label">
                            Reported Pressure / Anxiety Level (1 = Completely Calm, 5 = Intense Pressure)
                        </label>
                        <div class="cnm-rise-range-wrapper">
                            <input type="range" min="1" max="5" step="1"
                                   id="cnmPressureRange" name="pressure_rating"
                                   value="<?php echo (int)($debrief['pressure_rating'] ?? 3); ?>"
                                   class="cnm-rise-slider">
                            <span class="cnm-rise-range-badge" id="cnmPressureBadge">
                                <?php echo (int)($debrief['pressure_rating'] ?? 3); ?> / 5
                            </span>
                        </div>
                    </div>

                    <!-- Focus Level -->
                    <div class="cnm-rise-form-group cnm-rise-col-half">
                        <label for="cnmFocusRange" class="cnm-rise-label">
                            Reported Focus &amp; Immersion (1 = Scattered / Distracted, 5 = Deep Flow)
                        </label>
                        <div class="cnm-rise-range-wrapper">
                            <input type="range" min="1" max="5" step="1"
                                   id="cnmFocusRange" name="focus_rating"
                                   value="<?php echo (int)($debrief['focus_rating'] ?? 3); ?>"
                                   class="cnm-rise-slider">
                            <span class="cnm-rise-range-badge" id="cnmFocusBadge">
                                <?php echo (int)($debrief['focus_rating'] ?? 3); ?> / 5
                            </span>
                        </div>
                    </div>
                </div>

                <div class="cnm-rise-form-group">
                    <label class="cnm-rise-label">Exam Pacing Reflection</label>
                    <div class="cnm-rise-radio-chips" role="radiogroup" aria-label="Exam pacing reflection">
                        <?php
                        $curPacing = $debrief['pacing_reflection'] ?? 'balanced';
                        $pacingOptions = [
                            'too_slow' => 'Too Slow (Ran short on time / rushed ending)',
                            'balanced' => 'Balanced (Distributed time evenly)',
                            'rushed'   => 'Rushed (Answered too quickly / careless mistakes)',
                        ];
                        foreach ($pacingOptions as $optVal => $optLabel):
                        ?>
                            <label class="cnm-rise-chip-label <?php echo $curPacing === $optVal ? 'selected' : ''; ?>" for="pacing_<?php echo esc_attr($optVal); ?>">
                                <input type="radio" name="pacing_reflection" id="pacing_<?php echo esc_attr($optVal); ?>" value="<?php echo esc_attr($optVal); ?>" <?php checked($curPacing, $optVal); ?> class="cnm-rise-chip-radio">
                                <span><?php echo esc_html($optLabel); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="cnm-rise-form-group">
                    <label for="cnmWorkedNotes" class="cnm-rise-label">What worked well during this rehearsal?</label>
                    <textarea id="cnmWorkedNotes" name="worked_notes" rows="3" class="cnm-rise-textarea" placeholder="E.g., Flagged difficult mechanics questions early and tackled calculus problems smoothly..."><?php echo esc_textarea($debrief['worked_notes'] ?? ''); ?></textarea>
                </div>

                <div class="cnm-rise-form-group">
                    <label for="cnmBlockerNotes" class="cnm-rise-label">What friction or triggers occurred? What will you adjust next time?</label>
                    <textarea id="cnmBlockerNotes" name="blocker_notes" rows="3" class="cnm-rise-textarea" placeholder="E.g., Felt panic around question 4; should take 3 deep breaths and move to familiar topics..."><?php echo esc_textarea($debrief['blocker_notes'] ?? ''); ?></textarea>
                </div>

                <div class="cnm-rise-form-actions">
                    <button type="button" class="cnm-rise-btn cnm-rise-btn-primary" id="cnmSaveDebriefBtn">
                        Save Debrief Reflection
                    </button>
                    <span id="cnmDebriefStatus" class="cnm-rise-status-feedback" role="status" aria-live="polite"></span>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <!-- Shareable Rehearsal Debrief Card Modal -->
    <div class="cnm-rise-modal-backdrop" id="cnmRiseDebriefModal" role="dialog" aria-modal="true" aria-labelledby="cnmRiseDebriefModalTitle">
        <div class="cnm-rise-debrief-dialog">
            <div class="cnm-rise-debrief-dialog-hdr">
                <div>
                    <div class="cnm-rise-badge cnm-u-mb-1">RISE · Export Card</div>
                    <h2 class="cnm-rise-section-title cnm-u-m-0" id="cnmRiseDebriefModalTitle">Shareable Rehearsal Debrief</h2>
                </div>
                <button type="button" id="cnmCloseRiseDebriefModalBtn" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-modal-close-btn" aria-label="Close modal">&times;</button>
            </div>
            <div class="cnm-rise-debrief-canvas-wrap">
                <canvas id="cnmRiseDebriefCanvas" width="1080" height="1080" class="cnm-rise-debrief-canvas"></canvas>
            </div>
            <div class="cnm-rise-debrief-dialog-actions">
                <button type="button" id="cnmDownloadRiseDebriefPngBtn" class="cnm-rise-btn cnm-rise-btn-primary">
                    &#11015; Download PNG
                </button>
                <button type="button" id="cnmCopyRiseDebriefBtn" class="cnm-rise-btn cnm-rise-btn-secondary">
                    &#128203; Copy Debrief Summary
                </button>
            </div>
            <div id="cnmRiseDebriefCopyStatus" class="cnm-rise-status-feedback cnm-s-mt-10px cnm-u-text-center" role="status" aria-live="polite"></div>
        </div>
    </div>

</div>

<!-- Client Debrief Form Controller -->
<script>
(function() {
    'use strict';
    const root = document.getElementById('cnm-rise-results-root');
    if (!root) return;

    const uid = root.dataset.uid;
    let version = parseInt(root.dataset.version || '1', 10);
    const saveBtn = document.getElementById('cnmSaveDebriefBtn');
    const statusEl = document.getElementById('cnmDebriefStatus');

    // Range badges live sync
    const pressRange = document.getElementById('cnmPressureRange');
    const pressBadge = document.getElementById('cnmPressureBadge');
    if (pressRange && pressBadge) {
        pressRange.addEventListener('input', () => {
            pressBadge.textContent = pressRange.value + ' / 5';
        });
    }

    const focusRange = document.getElementById('cnmFocusRange');
    const focusBadge = document.getElementById('cnmFocusBadge');
    if (focusRange && focusBadge) {
        focusRange.addEventListener('input', () => {
            focusBadge.textContent = focusRange.value + ' / 5';
        });
    }

    // Radio chips highlight
    document.querySelectorAll('.cnm-rise-chip-label').forEach(label => {
        label.addEventListener('click', function() {
            document.querySelectorAll('.cnm-rise-chip-label').forEach(l => l.classList.remove('selected'));
            this.classList.add('selected');
        });
    });

    if (saveBtn) {
        saveBtn.addEventListener('click', async function() {
            saveBtn.disabled = true;
            statusEl.textContent = 'Saving debrief...';
            statusEl.style.color = '#F2B84B';

            const form = document.getElementById('cnmDebriefForm');
            const pacingInput = form.querySelector('input[name="pacing_reflection"]:checked');
            const reflection = {
                pressure_rating: parseInt(pressRange.value, 10),
                focus_rating: parseInt(focusRange.value, 10),
                pacing_reflection: pacingInput ? pacingInput.value : 'balanced',
                worked_notes: document.getElementById('cnmWorkedNotes').value,
                blocker_notes: document.getElementById('cnmBlockerNotes').value
            };

            const actionId = 'act_deb_' + uid + '_' + Date.now();
            try {
                const restUrl = (window.wpApiSettings && window.wpApiSettings.root) ?
                    window.wpApiSettings.root + 'cnm-dashboard/v1/rise/rehearsal/' + encodeURIComponent(uid) + '/debrief' :
                    '/wp-json/cnm-dashboard/v1/rise/rehearsal/' + encodeURIComponent(uid) + '/debrief';

                const headers = {
                    'Content-Type': 'application/json',
                    'X-Action-ID': actionId,
                    'X-Expected-Revision': String(version)
                };
                if (window.wpApiSettings && window.wpApiSettings.nonce) {
                    headers['X-WP-Nonce'] = window.wpApiSettings.nonce;
                }

                const res = await fetch(restUrl, {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify({
                        reflection: reflection,
                        action_id: actionId,
                        expected_revision: version
                    })
                });

                const data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || 'Failed to save debrief.');
                }

                if (data.data && data.data.rehearsal && data.data.rehearsal.version) {
                    version = data.data.rehearsal.version;
                }

                statusEl.textContent = 'Debrief reflection saved successfully.';
                statusEl.style.color = '#10B981';
            } catch (err) {
                statusEl.textContent = err.message || 'Error saving debrief.';
                statusEl.style.color = '#F43F5E';
            } finally {
                saveBtn.disabled = false;
            }
        });
    }

    // Shareable Rehearsal Performance Debrief Card (1080x1080 PNG + Copy; scored outcomes only)
    const debriefExportBtn = document.getElementById('cnmExportRiseDebriefBtn');
    const debriefModal = document.getElementById('cnmRiseDebriefModal');
    const debriefCanvas = document.getElementById('cnmRiseDebriefCanvas');
    const debriefDownloadBtn = document.getElementById('cnmDownloadRiseDebriefPngBtn');
    const debriefCopyBtn = document.getElementById('cnmCopyRiseDebriefBtn');
    const debriefCloseBtn = document.getElementById('cnmCloseRiseDebriefModalBtn');
    const debriefStatusEl = document.getElementById('cnmRiseDebriefCopyStatus');
    const debriefData = <?php echo wp_json_encode($debriefCardPayload); ?>;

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
        ctx.font = '800 44px Inter, system-ui, sans-serif';
        ctx.fillText(_t(String(debriefData.title || 'Rehearsal Debrief').slice(0, 34)), 96, 204);

        ctx.fillStyle = '#94A3B8';
        ctx.font = '600 24px Inter, system-ui, sans-serif';
        ctx.fillText(_t(String(debriefData.attempts_label || 'Verified Results')) + '  ·  ' + String(debriefData.pace_text || ''), 96, 248);

        const cardY = 300, cardH = 220, cardW = 426;
        drawRoundRect(ctx, 96, cardY, cardW, cardH, 24);
        ctx.fillStyle = 'rgba(8, 15, 29, 0.88)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(148, 163, 184, 0.22)';
        ctx.stroke();

        ctx.fillStyle = '#94A3B8';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('FINAL SCORE'), 132, cardY + 58);
        ctx.fillStyle = '#F2B84B';
        ctx.font = '800 44px Inter, system-ui, sans-serif';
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
        ctx.fillText(_t(String(debriefData.quadrant_zone || 'Execution Baseline')), 132, 682);

        drawRoundRect(ctx, 96, 756, 888, 164, 24);
        ctx.fillStyle = 'rgba(242, 184, 75, 0.11)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(242, 184, 75, 0.42)';
        ctx.stroke();
        ctx.fillStyle = '#FCD34D';
        ctx.font = '700 22px Inter, system-ui, sans-serif';
        ctx.fillText(_t('RECOVERABLE MARKS POTENTIAL'), 132, 812);
        ctx.fillStyle = '#34D399';
        ctx.font = '800 50px Inter, system-ui, sans-serif';
        ctx.fillText(String(debriefData.recoverable_text || '+0 Marks'), 132, 878);

        ctx.fillStyle = '#64748B';
        ctx.font = '600 20px Inter, system-ui, sans-serif';
        ctx.fillText(_t('Objective Scored Outcomes Only · Private Self-Reflection Redacted · CNM Student OS'), 96, 984);
    }

    function openDebriefModal() {
        if (!debriefModal) return;
        renderDebriefCanvas();
        if (debriefStatusEl) debriefStatusEl.textContent = '';
        debriefModal.classList.add('is-open');
    }

    function closeDebriefModal() {
        if (debriefModal) debriefModal.classList.remove('is-open');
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
            if (e.key === 'Escape' && debriefModal.classList.contains('is-open')) {
                closeDebriefModal();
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
                'CNM RISE Rehearsal Debrief (' + (debriefData.exam_type || 'JEE') + ')',
                'Title: ' + (debriefData.title || 'Rehearsal'),
                'Score: ' + (debriefData.score_text || '—'),
                'Accuracy: ' + (debriefData.accuracy_text || '—'),
                'Quadrant Zone: ' + (debriefData.quadrant_zone || 'Execution Baseline'),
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

    // Trigger celebration toast on finished rehearsal
    if (typeof window.cnmCelebrateWin === 'function') {
        window.cnmCelebrateWin({
            title: 'Timed Rehearsal Completed ✓',
            subtext: 'Mock attempt saved.',
            tone: 'emerald'
        });
    }
})();
</script>
