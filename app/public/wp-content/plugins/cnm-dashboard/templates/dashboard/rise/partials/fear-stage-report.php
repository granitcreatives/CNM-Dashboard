<?php
/**
 * Partial: Fear Deconstructor — Stage 3 Dynamic Explainable Fear Report
 */
if (!defined('ABSPATH')) {
    exit;
}
?>

    <!-- ═══════════════════════════════════════
         STAGE 3: DYNAMIC EXPLAINABLE FEAR REPORT (70/30 GRID)
    ════════════════════════════════════════ -->
    <div class="cnm-fear-stage" id="fearStage3" style="display:<?php echo $hasCompletedAssessment ? 'block' : 'none'; ?>;">

        <!-- SECTION 1: HERO SUMMARY CARD -->
        <div class="cnm-card cnm-glass-card cnm-rise-hero-card cnm-u-mb-4">
            <div class="cnm-u-grid cnm-grid-4 cnm-u-gap-4 cnm-u-items-center">
                <div>
                    <span class="cnm-stat-lbl">PRIMARY FEAR</span>
                    <div class="cnm-fs-2xl cnm-fw-extrabold cnm-text-orange cnm-mt-1"><?php echo esc_html($primaryFear); ?></div>
                    <span class="cnm-fs-xs cnm-text-muted">Dominant psychological blocker</span>
                </div>
                <div class="cnm-border-l cnm-pl-4">
                    <span class="cnm-stat-lbl">FEAR SCORE</span>
                    <div style="font-size:24px; font-weight:800; color:<?php echo esc_attr($fearColor); ?>; margin-top:2px;">
                        <?php echo (int) $fearScore; ?> <span class="cnm-fs-md cnm-text-muted">/ 100</span>
                    </div>
                    <span style="font-size:11px; font-weight:700; color:<?php echo esc_attr($fearColor); ?>;"><?php echo esc_html((string) $fearStatus); ?></span>
                </div>
                <div class="cnm-border-l cnm-pl-4">
                    <span class="cnm-stat-lbl">MENTAL ENERGY LOST</span>
                    <div class="cnm-fs-3xl cnm-fw-extrabold cnm-text-error cnm-mt-1"><?php echo (int) $mentalEnergyLost; ?>%</div>
                    <span class="cnm-fs-xs cnm-text-muted">Estimated energy spent overthinking</span>
                </div>
                <div class="cnm-border-l cnm-pl-4">
                    <span class="cnm-stat-lbl">CONFIDENCE LOSS</span>
                    <div class="cnm-fs-3xl cnm-fw-extrabold cnm-text-error cnm-mt-1">−<?php echo (int) $confidenceLoss; ?>%</div>
                    <span class="cnm-fs-xs cnm-text-muted">Pattern-induced confidence drop</span>
                </div>
            </div>
        </div>

        <!-- MAIN 70/30 GRID -->
        <div class="cnm-u-grid cnm-grid-split cnm-u-gap-4 cnm-items-start">

            <!-- LEFT COLUMN (70%) -->
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-4">

                <!-- SECTION 2: DYNAMIC FEAR MAP RADAR CHART -->
                <div class="cnm-card cnm-glass-card cnm-rise-card">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3">
                        <div>
                            <h3 class="cnm-rise-card-title">SECTION 2 • DYNAMIC FEAR MAP</h3>
                            <p class="cnm-rise-card-sub">Calculated using Adaptive Weighting (<?php echo (int) $weightAssessment; ?>% Questionnaire + <?php echo (int) $weightTelemetry; ?>% Telemetry).</p>
                        </div>
                        <span class="cnm-rise-badge gold">6 Categories</span>
                    </div>

                    <!-- Dynamic SVG Radar Chart -->
                    <?php 
                    $fFail = $dimensions['Fear of Failure']['final'] ?? 50;
                    $fComp = $dimensions['Comparison Anxiety']['final'] ?? 50;
                    $fDbt  = $dimensions['Preparation Doubt']['final'] ?? 50;
                    $fMem  = $dimensions['Memory Anxiety']['final'] ?? 50;
                    $fFut  = $dimensions['Future Uncertainty']['final'] ?? 50;
                    $fJudg = $dimensions['Judgment & Expectations']['final'] ?? 50;
                    ?>
                    <div class="cnm-relative cnm-u-w-full cnm-h-chart cnm-u-flex cnm-u-items-center cnm-u-justify-center">
                        <svg viewBox="0 0 300 240" class="cnm-u-w-full cnm-h-full cnm-max-h-sm">
                            <polygon points="150,20 236,70 236,170 150,220 64,170 64,70" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="1.5"/>
                            <polygon points="150,55 210,90 210,150 150,185 90,150 90,90" fill="none" stroke="rgba(255,255,255,0.08)" stroke-width="1.5"/>
                            <polygon points="150,90 184,110 184,130 150,150 116,130 116,110" fill="none" stroke="rgba(255,255,255,0.1)" stroke-width="1.5"/>

                            <line x1="150" y1="120" x2="150" y2="20" stroke="rgba(255,255,255,0.1)" stroke-width="1"/>
                            <line x1="150" y1="120" x2="236" y2="70" stroke="rgba(255,255,255,0.1)" stroke-width="1"/>
                            <line x1="150" y1="120" x2="236" y2="170" stroke="rgba(255,255,255,0.1)" stroke-width="1"/>
                            <line x1="150" y1="120" x2="150" y2="220" stroke="rgba(255,255,255,0.1)" stroke-width="1"/>
                            <line x1="150" y1="120" x2="64" y2="170" stroke="rgba(255,255,255,0.1)" stroke-width="1"/>
                            <line x1="150" y1="120" x2="64" y2="70" stroke="rgba(255,255,255,0.1)" stroke-width="1"/>

                            <?php 
                            $p1 = [150, 120 - (($fFail/100)*100)];
                            $p2 = [150 + (($fComp/100)*86), 120 - (($fComp/100)*50)];
                            $p3 = [150 + (($fDbt/100)*86), 120 + (($fDbt/100)*50)];
                            $p4 = [150, 120 + (($fMem/100)*100)];
                            $p5 = [150 - (($fFut/100)*86), 120 + (($fFut/100)*50)];
                            $p6 = [150 - (($fJudg/100)*86), 120 - (($fJudg/100)*50)];
                            $ptsStr = "{$p1[0]},{$p1[1]} {$p2[0]},{$p2[1]} {$p3[0]},{$p3[1]} {$p4[0]},{$p4[1]} {$p5[0]},{$p5[1]} {$p6[0]},{$p6[1]}";
                            ?>
                            <polygon points="<?php echo esc_attr($ptsStr); ?>" fill="rgba(249, 115, 22, 0.25)" stroke="#F97316" stroke-width="2.5" stroke-linejoin="round"/>
                            <circle cx="<?php echo (float) $p1[0]; ?>" cy="<?php echo (float) $p1[1]; ?>" r="4.5" fill="#F97316"/>
                            <circle cx="<?php echo (float) $p2[0]; ?>" cy="<?php echo (float) $p2[1]; ?>" r="4.5" fill="#F97316"/>
                            <circle cx="<?php echo (float) $p3[0]; ?>" cy="<?php echo (float) $p3[1]; ?>" r="4.5" fill="#F97316"/>
                            <circle cx="<?php echo (float) $p4[0]; ?>" cy="<?php echo (float) $p4[1]; ?>" r="4.5" fill="#F97316"/>
                            <circle cx="<?php echo (float) $p5[0]; ?>" cy="<?php echo (float) $p5[1]; ?>" r="4.5" fill="#F97316"/>
                            <circle cx="<?php echo (float) $p6[0]; ?>" cy="<?php echo (float) $p6[1]; ?>" r="4.5" fill="#F97316"/>
                        </svg>
                    </div>

                    <div class="cnm-u-grid cnm-grid-3 cnm-u-gap-2 cnm-mt-2 cnm-fs-xs">
                        <?php foreach ($dimensions as $catName => $cArr): ?>
                        <div class="cnm-bg-subtle cnm-pad-btn-sm cnm-radius-sm cnm-border cnm-u-flex cnm-u-justify-between">
                            <span class="cnm-text-muted"><?php echo esc_html($catName); ?></span>
                            <strong class="cnm-text-orange"><?php echo (int)($cArr['final'] ?? 50); ?>%</strong>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- FULLY EXPLAINABLE SCORE CALCULATION PANEL -->
                <div class="cnm-card cnm-glass-card cnm-rise-card">
                    <div onclick="toggleAccordion('accWhyResult', this);" class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-cursor-pointer">
                        <h3 class="cnm-rise-card-title cnm-u-m-0">🔍 Why did I receive this result? (Calculation Breakdown)</h3>
                        <span class="cnm-fs-md cnm-u-font-bold cnm-text-gold">Expand Formula ↓</span>
                    </div>

                    <div id="accWhyResult" class="cnm-u-hidden cnm-mt-3">
                        <div class="cnm-p-3 cnm-radius-md cnm-bg-subtle cnm-border">
                            <h4 class="cnm-mb-2 cnm-fs-md cnm-text-gold">Category Calculation Model (Adaptive: <?php echo (int) $weightAssessment; ?>% Questionnaire / <?php echo (int) $weightTelemetry; ?>% Activity Signal)</h4>
                            <div class="cnm-u-flex cnm-u-flex-col cnm-gap-2 cnm-fs-xs">
                                <?php foreach ($dimensions as $catName => $cArr): 
                                    $qScore   = $cArr['q_score'] ?? 50;
                                    $qContrib = $cArr['q_contrib'] ?? round($qScore * ($weightAssessment/100));
                                    $bScore   = $cArr['b_score'] ?? 50;
                                    $bContrib = $cArr['b_contrib'] ?? round($bScore * ($weightTelemetry/100));
                                    $finalVal = $cArr['final'] ?? 50;
                                ?>
                                <div class="cnm-p-2 cnm-bg-inset cnm-border cnm-radius-ctrl">
                                    <div class="cnm-fw-extrabold cnm-text-primary cnm-u-mb-1"><?php echo esc_html($catName); ?></div>
                                    <div class="cnm-text-secondary cnm-u-leading-14">
                                        Assessment: <strong><?php echo (int) $qScore; ?>%</strong> × <?php echo (int) $weightAssessment; ?>% = <strong><?php echo (float) $qContrib; ?> pts</strong> | 
                                        Behavior: <strong><?php echo (int) $bScore; ?>%</strong> × <?php echo (int) $weightTelemetry; ?>% = <strong><?php echo (float) $bContrib; ?> pts</strong>
                                    </div>
                                    <div class="cnm-u-mt-1 cnm-fw-extrabold cnm-text-orange">
                                        ↓ Final Fear Score: <?php echo (int) $finalVal; ?> / 100
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SECTION 3: EXPLAINABLE PERFORMANCE IMPACT -->
                <div class="cnm-card cnm-glass-card cnm-rise-card">
                    <h3 class="cnm-rise-card-title">SECTION 3 • PERFORMANCE IMPACT</h3>
                    <div class="cnm-u-flex cnm-u-flex-col cnm-gap-3 cnm-u-mt-3">
                        <?php 
                        $focusImpact = min(90, max(15, round($fearScore * 0.75)));
                        $confImpact  = min(90, max(15, round($fearScore * 0.70)));
                        $decImpact   = min(90, max(15, round($fearScore * 0.62)));
                        ?>
                        
                        <!-- Focus Impact -->
                        <div class="cnm-bg-subtle cnm-p-3 cnm-radius-ctrl cnm-border">
                            <div onclick="toggleAccordion('expFocusImpact', this);" class="cnm-u-flex cnm-u-justify-between cnm-fs-sm cnm-u-font-bold cnm-u-mb-1 cnm-u-cursor-pointer">
                                <span>Focus Impact — <?php echo (int) $focusImpact; ?>%</span>
                                <span class="text-red">Expand Reason ↓</span>
                            </div>
                            <div class="cnm-progress-bar cnm-h-bar"><div class="cnm-progress-fill red" style="width:<?php echo (int) $focusImpact; ?>%;"></div></div>
                            <div id="expFocusImpact" class="cnm-u-hidden cnm-u-mt-2 cnm-fs-xs cnm-text-muted cnm-u-leading-14 cnm-border-t cnm-pt-2">
                                <strong>Because:</strong> Focus Block consistency dropped 18%, <?php echo esc_html($primaryFear); ?> score is elevated, and student frequently context-switches after mock tests.
                            </div>
                        </div>

                        <!-- Confidence Impact -->
                        <div class="cnm-bg-subtle cnm-p-3 cnm-radius-ctrl cnm-border">
                            <div onclick="toggleAccordion('expConfImpact', this);" class="cnm-u-flex cnm-u-justify-between cnm-fs-sm cnm-u-font-bold cnm-u-mb-1 cnm-u-cursor-pointer">
                                <span>Confidence Impact — −<?php echo (int) $confImpact; ?>%</span>
                                <span class="font-gold">Expand Reason ↓</span>
                            </div>
                            <div class="cnm-progress-bar cnm-h-bar"><div class="cnm-progress-fill gold" style="width:<?php echo (int) $confImpact; ?>%;"></div></div>
                            <div id="expConfImpact" class="cnm-u-hidden cnm-u-mt-2 cnm-fs-xs cnm-text-muted cnm-u-leading-14 cnm-border-t cnm-pt-2">
                                <strong>Because:</strong> High score in <?php echo esc_html($primaryFear); ?>, low recovery intervention completion, and recent mock performance anxiety.
                            </div>
                        </div>

                        <!-- Decision Making Impact -->
                        <div class="cnm-bg-subtle cnm-p-3 cnm-radius-ctrl cnm-border">
                            <div onclick="toggleAccordion('expDecImpact', this);" class="cnm-u-flex cnm-u-justify-between cnm-fs-sm cnm-u-font-bold cnm-u-mb-1 cnm-u-cursor-pointer">
                                <span>Decision Making Impact — <?php echo (int) $decImpact; ?>%</span>
                                <span class="text-purple">Expand Reason ↓</span>
                            </div>
                            <div class="cnm-progress-bar cnm-h-bar"><div class="cnm-progress-fill purple" style="width:<?php echo (int) $decImpact; ?>%;"></div></div>
                            <div id="expDecImpact" class="cnm-u-hidden cnm-u-mt-2 cnm-fs-xs cnm-text-muted cnm-u-leading-14 cnm-border-t cnm-pt-2">
                                <strong>Because:</strong> Excessive pre-test overthinking, second-guessing correct options under timer pressure, and high future rank uncertainty.
                            </div>
                        </div>
                    </div>

                    <div class="cnm-bg-error-tint cnm-border cnm-radius-md cnm-p-3 cnm-u-mt-4">
                        <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-fs-xs cnm-fw-extrabold cnm-text-orange cnm-mb-2">
                            <span>💡 STUDY SUPPORT INSIGHT</span>
                        </div>
                        <p class="cnm-u-m-0 cnm-fs-sm cnm-text-secondary cnm-leading-normal">
                            "<?php echo esc_html($aiDiagnosis); ?>"
                        </p>
                    </div>
                </div>

                <!-- DIAGNOSIS CONFIDENCE CARD -->
                <div class="cnm-card cnm-glass-card cnm-rise-card cnm-border-success">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center">
                        <div>
                            <span class="cnm-u-text-10 cnm-text-muted cnm-u-font-bold cnm-uppercase cnm-tracking-wide">ASSESSMENT CONFIDENCE</span>
                            <div class="cnm-fs-2xl cnm-fw-extrabold cnm-u-color-emerald cnm-mt-1">
                                <?php echo (int) $diagnosisConfidencePct; ?>% <span class="cnm-fs-sm cnm-u-font-bold">High Confidence</span>
                            </div>
                        </div>
                        <div class="cnm-fs-xs cnm-text-secondary cnm-u-leading-14 cnm-u-text-right">
                            Based On:<br>
                            <span class="cnm-u-color-emerald">✓ 20 Assessment Responses</span><br>
                            <span class="cnm-u-color-emerald">✓ <?php echo count($activeTelemetrySources); ?> Active Telemetry Signals</span><br>
                            <span class="cnm-u-color-emerald">✓ <?php echo count($history); ?> Historical Assessments</span>
                        </div>
                    </div>
                </div>

            </div>

            <!-- RIGHT COLUMN SIDEBAR (30%) -->
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-4">

                <!-- SECTION 4: TOP FEAR TRIGGERS -->
                <div class="cnm-card cnm-glass-card cnm-rise-card">
                    <h3 class="cnm-rise-card-title">SECTION 4 • TOP FEAR TRIGGERS</h3>
                    <div class="cnm-u-flex cnm-u-flex-col cnm-gap-2 cnm-u-mt-3">
                        <?php if (empty($triggers)): ?>
                        <div class="cnm-p-3 cnm-u-text-center cnm-fs-sm cnm-text-muted">
                            No triggers detected.
                        </div>
                        <?php else: ?>
                        <?php $tIdx = 1; foreach ($triggers as $trg): ?>
                        <div class="cnm-trigger-item cnm-pad-input cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-u-flex cnm-u-justify-between cnm-u-items-center">
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                <span class="cnm-fw-extrabold cnm-text-gold cnm-fs-sm"><?php echo $tIdx++; ?>.</span>
                                <div>
                                    <div class="cnm-fs-sm cnm-u-font-bold cnm-text-primary"><?php echo esc_html($trg['trigger'] ?? 'Trigger'); ?></div>
                                    <div class="cnm-fs-2xs cnm-text-muted">Impact: <?php echo esc_html($trg['impact'] ?? 'High'); ?></div>
                                </div>
                            </div>
                            <span class="cnm-pill gold cnm-u-text-10"><?php echo esc_html($trg['impact'] ?? 'High'); ?></span>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- SECTION 5: TAILORED DYNAMIC RECOVERY PLAN SUMMARY -->
                <div class="cnm-card cnm-glass-card cnm-rise-card cnm-bg-gold-soft cnm-bc-warning">
                    <span class="cnm-rise-badge gold cnm-u-text-10 cnm-u-mb-2">SECTION 5 • DYNAMIC RECOVERY PLAN</span>
                    <h4 class="cnm-mt-1 cnm-mb-2 cnm-fs-body cnm-fw-extrabold cnm-text-primary">
                        <?php echo esc_html($protocolMeta['title'] ?? "Targeted Protocol: {$primaryFear}"); ?>
                    </h4>
                    <p class="cnm-fs-xs cnm-text-secondary cnm-u-mb-3 cnm-u-leading-14">
                        <?php echo esc_html($protocolMeta['desc'] ?? "Targeted study support protocol generated from your latest assessment."); ?>
                    </p>
                    <div class="cnm-fs-xs cnm-text-secondary cnm-u-mb-3">
                        Progress: <strong class="text-gold" id="lblSummaryProgressPct"><?php echo (int) $overallRecoveryPct; ?>% Completed (<?php echo (int) $doneRecoveryTasks; ?>/<?php echo (int) $totalRecoveryTasks; ?>)</strong>
                    </div>

                    <button type="button" class="cnm-btn cnm-btn-primary cnm-u-w-full cnm-u-justify-center" onclick="switchFearStage(4);">
                        Execute Recovery Interventions →
                    </button>
                </div>

                <!-- FEAR HISTORY TIMELINE CARD (v6.4) -->
                <div class="cnm-card cnm-glass-card cnm-rise-card">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                        <h3 class="cnm-rise-card-title cnm-u-m-0">FEAR HISTORY TIMELINE</h3>
                        <span class="cnm-rise-badge gold cnm-u-text-95"><?php echo count($history); ?> Snapshots</span>
                    </div>
                    <p class="cnm-rise-card-sub cnm-mb-2">Track how your psychological blockers evolve over time.</p>

                    <div id="historyScrollContainer" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-max-h-sm cnm-overflow-y-auto cnm-pr-2">
                        <?php if (empty($history)): ?>
                        <div class="cnm-p-3 cnm-u-text-center cnm-fs-xs cnm-text-muted">
                            No historical snapshots logged yet.
                        </div>
                        <?php else: ?>
                        <?php
                        $hIndex = 0;
                        $prevScore = null;
                        foreach ($history as $h):
                            $isCurrent = ($hIndex === 0);
                            $hRecStatus = !empty($h['recovery_status']) ? json_decode($h['recovery_status'], true) : [];
                            $hMeta  = $hRecStatus['_protocol_meta'] ?? [];
                            $hTitle = $hMeta['title'] ?? 'Targeted Protocol';

                            $hTotal = 0; $hDone = 0; $hAvgRating = 0;
                            $hRatings = [];
                            foreach ($hRecStatus as $hk => $ht) {
                                if (strpos($hk, 'task') === 0 && is_array($ht)) {
                                    $hTotal++;
                                    if (($ht['status'] ?? '') === 'Completed') $hDone++;
                                    if (isset($ht['rating'])) $hRatings[] = (int)$ht['rating'];
                                }
                            }
                            $hPct = $hTotal > 0 ? round(($hDone / $hTotal) * 100) : 0;
                            if (!empty($hRatings)) $hAvgRating = round(array_sum($hRatings) / count($hRatings), 1);

                            // Fear reduction vs NEXT snapshot (older entry = higher index in desc order)
                            $nextRow     = $history[$hIndex + 1] ?? null;
                            $nextScore   = isset($nextRow['fear_score']) ? (int)$nextRow['fear_score'] : null;
                            $currentHScore = (int)$h['fear_score'];
                            $hReduction  = ($nextScore !== null) ? ($nextScore - $currentHScore) : null;

                            // Completion report for this snapshot
                            $hReport = $hRecStatus['_completion_report'] ?? null;

                            $borderStyle = $isCurrent ? '1.5px solid var(--primary-gold)' : '1px solid var(--border-color)';
                            $bgStyle = $isCurrent ? 'rgba(245, 158, 11, 0.08)' : 'rgba(255,255,255,0.02)';
                            $hIndex++;
                        ?>
                        <div style="padding:10px 12px; border-radius:8px; background:<?php echo esc_attr($bgStyle); ?>; border:<?php echo esc_attr($borderStyle); ?>;">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start">
                                <div>
                                    <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                                        <span class="cnm-fs-xs cnm-u-font-bold cnm-text-primary"><?php echo date('d M Y', strtotime($h['created_at'])); ?></span>
                                        <?php if ($isCurrent): ?><span class="cnm-rise-badge gold cnm-fs-2xs cnm-pad-badge">CURRENT</span><?php endif; ?>
                                        <?php if ($hPct === 100): ?><span class="cnm-rise-badge green cnm-fs-2xs cnm-pad-badge">✓ Completed</span><?php endif; ?>
                                    </div>
                                    <div class="cnm-fs-2xs cnm-u-font-bold cnm-text-orange cnm-mt-1"><?php echo esc_html($h['primary_fear']); ?> — Score: <?php echo (int) $currentHScore; ?></div>
                                    <div class="cnm-u-text-10 cnm-text-muted cnm-mt-1"><?php echo esc_html($hTitle); ?> • <?php echo (int) $hDone; ?>/<?php echo (int) $hTotal; ?> done (<?php echo (int) $hPct; ?>%)</div>
                                    <?php if ($hReduction !== null): ?>
                                    <div style="font-size:10px; margin-top:3px; color:<?php echo $hReduction > 0 ? '#10B981' : ($hReduction < 0 ? '#EF4444' : 'var(--text-muted)'); ?>; font-weight:700;">
                                        <?php echo $hReduction > 0 ? "▼ −{$hReduction} pts fear reduced" : ($hReduction < 0 ? "▲ +".abs($hReduction)." pts increase" : "→ No change"); ?>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($hAvgRating > 0): ?>
                                    <div class="cnm-u-text-10 cnm-text-gold cnm-mt-1">⭐ Avg Rating: <?php echo (float) $hAvgRating; ?>/5</div>
                                    <?php endif; ?>
                                </div>
                                <div class="cnm-u-flex cnm-u-flex-col cnm-items-end cnm-gap-1">
                                    <span class="cnm-rise-badge <?php echo $hPct === 100 ? 'green' : 'gold'; ?> cnm-u-text-95"><?php echo (int) $hPct; ?>%</span>
                                    <?php if (!empty($hReport)): ?>
                                    <button type="button" onclick="toggleHistoryReport('hreport_<?php echo (int) $h['id']; ?>')" class="cnm-u-text-95 cnm-text-gold cnm-bg-transparent cnm-border-warning cnm-radius-sm cnm-u-cursor-pointer cnm-pad-badge cnm-u-font-bold cnm-nowrap">View Report →</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php if (!empty($hReport)): ?>
                            <div id="hreport_<?php echo (int) $h['id']; ?>" class="cnm-u-hidden cnm-u-mt-2 cnm-pad-btn-sm cnm-bg-success-soft cnm-radius-sm cnm-border-success cnm-fs-xs">
                                <div class="cnm-u-grid cnm-grid-2 cnm-gap-1">
                                    <span class="cnm-text-muted">Starting Score</span><strong class="cnm-text-error"><?php echo (int)($hReport['starting_score'] ?? 0); ?></strong>
                                    <span class="cnm-text-muted">Ending Score</span><strong class="cnm-u-color-emerald"><?php echo (int)($hReport['ending_score'] ?? 0); ?></strong>
                                    <span class="cnm-text-muted">Fear Reduction</span><strong class="cnm-u-color-emerald">−<?php echo (int)($hReport['fear_reduction'] ?? 0); ?> pts</strong>
                                    <?php if (!empty($hReport['most_effective']) && $hReport['most_effective'] !== '-'): ?>
                                    <span class="cnm-text-muted">Best Task</span><strong class="cnm-text-gold"><?php echo esc_html(substr($hReport['most_effective'], 0, 28)); ?>&hellip;</strong>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($hReport['recommended_next'])): ?>
                                <div class="cnm-mt-1 cnm-text-secondary cnm-italic"><?php echo esc_html($hReport['recommended_next']); ?></div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

        </div>

    </div>

