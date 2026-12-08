<?php
/**
 * Partial: Fear Deconstructor — Stage 4 Recovery Plan
 */
if (!defined('ABSPATH')) {
    exit;
}
?>

    <!-- ═══════════════════════════════════════
         STAGE 4: RECOVERY PLAN PAGE (v5.1 ENHANCED CARD DESIGN & NULL-SAFE RENDERING)
    ════════════════════════════════════════ -->
    <div class="cnm-fear-stage cnm-u-hidden" id="fearStage4">

        <!-- 65/35 TWO-COLUMN DASHBOARD -->
        <div class="cnm-u-grid cnm-grid-split cnm-u-gap-4 cnm-items-start">

            <!-- LEFT COLUMN (65%) — PRIMARY DAILY REFLECTION AREA -->
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-4">

                <!-- My Biggest Fear + AI Recommendation (Primary Activity Hero Card) -->
                <div class="cnm-card cnm-glass-card cnm-p-5">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-b cnm-pb-3 cnm-u-mb-4">
                        <div>
                            <span class="cnm-rise-eyebrow">DAILY REFLECTION ACTIVITY</span>
                            <h3 class="cnm-mt-1 cnm-text-gold cnm-fs-lg">MY BIGGEST FEAR</h3>
                            <p class="cnm-mt-1 cnm-fs-xs cnm-text-muted">
                                Reflect on today's study blocker or concern. Practical recommendations will adapt to your input.
                            </p>
                        </div>
                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                            <span id="lblFearCharCount" class="cnm-fs-2xs cnm-text-muted"><?php echo strlen($customFearText); ?> / 250</span>
                            <span class="cnm-rise-badge green cnm-fs-2xs cnm-pad-badge" id="lblAutosaveBadge">Saved ✓</span>
                            <button type="button" class="cnm-btn-sm btn-ghost cnm-ml-2" onclick="switchFearStage(3);">← Back to Report</button>
                        </div>
                    </div>

                    <textarea id="txtCustomFear" class="cnm-input cnm-u-w-full cnm-fs-sm cnm-u-leading-14 cnm-mb-2" rows="3" maxlength="250" placeholder="e.g. I panic during Physics numericals when timer is running..." oninput="onCustomFearInput(this);"><?php echo esc_html($customFearText); ?></textarea>

                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-4">
                        <span id="lblLastSavedTime" class="cnm-u-text-10 cnm-text-muted">Last saved: <?php echo esc_html($lastSavedTime); ?></span>
                        <button type="button" class="cnm-btn-sm btn-gold" id="btnSaveCustomFear" onclick="triggerManualSaveFear();">Save Fear 💾</button>
                    </div>

                    <div style="background:linear-gradient(135deg, rgba(245, 158, 11, 0.12) 0%, rgba(15, 23, 42, 0.9) 100%); border:1.5px solid var(--primary-gold); border-radius:10px; padding:16px; box-shadow:0 0 14px rgba(245,158,11,0.2); display:<?php echo !empty($customFearText) ? 'block' : 'none'; ?>;" id="boxAiRecommendation">
                        <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-fs-xs cnm-fw-extrabold cnm-text-gold cnm-mb-2">
                            <span>💡 STUDY SUPPORT RECOMMENDATION</span>
                        </div>
                        <div id="wrapRecommendationContent">
                            <div class="cnm-u-mb-2">
                                <span class="cnm-u-text-10 cnm-text-muted cnm-u-font-bold cnm-uppercase cnm-tracking-wide">YOUR BIGGEST FEAR</span>
                                <div id="lblDisplayCustomFear" class="cnm-fs-sm cnm-u-font-bold cnm-text-primary cnm-mt-1">"<?php echo esc_html($customFearText); ?>"</div>
                            </div>
                            <div class="cnm-u-mb-3">
                                <span class="cnm-u-text-10 cnm-text-gold cnm-u-font-bold cnm-uppercase cnm-tracking-wide">RECOMMENDED STRATEGY</span>
                                <p id="txtAiRecommendation" class="cnm-mt-1 cnm-fs-sm cnm-text-secondary cnm-leading-normal"><?php echo esc_html($aiRecommendationText); ?></p>
                            </div>
                        </div>
                        <div class="cnm-u-mt-3 cnm-border-t cnm-pt-2 cnm-u-flex cnm-u-justify-between cnm-u-items-center">
                            <span class="cnm-fs-2xs cnm-text-muted cnm-u-font-bold cnm-uppercase cnm-tracking-wide">RECOMMENDED CNM TOOL</span>
                            <span class="cnm-rise-badge gold cnm-fs-xs cnm-fw-extrabold" id="lblRecToolBadge"><?php echo esc_html($recommendedToolName); ?></span>
                        </div>
                    </div>
                </div>

                <!-- Detected Hidden Beliefs Accordion -->
                <div class="cnm-card cnm-glass-card cnm-pulse-accordion cnm-p-4 cnm-radius-md" id="boxHiddenBeliefsAccent">
                    <div onclick="toggleAccordionFixed('accRelocatedBeliefs', 'lblChevronBeliefs');" class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-cursor-pointer">
                        <div>
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                <h4 class="cnm-u-m-0 cnm-fs-md cnm-text-gold cnm-fw-extrabold">🧠 Detected Hidden Beliefs (<?php echo count($hiddenBeliefs); ?>)</h4>
                            </div>
                            <p class="cnm-mt-1 cnm-fs-xs cnm-text-muted">Thinking patterns detected from your assessment.</p>
                        </div>
                        <span id="lblChevronBeliefs" class="cnm-fs-base cnm-fw-extrabold cnm-text-gold">▼</span>
                    </div>
                    <div id="accRelocatedBeliefs" class="cnm-u-hidden cnm-mt-3 cnm-border-t cnm-pt-3">
                        <div class="cnm-u-flex cnm-u-flex-col cnm-gap-2">
                            <?php foreach ($hiddenBeliefs as $bText):
                                $evQ = $beliefEvidenceMap[$bText] ?? 'Questions 2, 8, 17';
                            ?>
                            <div class="cnm-pad-input cnm-bg-gold-tint cnm-border-warning cnm-radius-ctrl">
                                <div class="cnm-fs-sm cnm-u-font-bold cnm-text-primary">💭 <?php echo esc_html($bText); ?></div>
                                <div class="cnm-fs-2xs cnm-text-gold cnm-u-mt-1 cnm-u-font-semi">Evidence: <span class="cnm-text-muted cnm-fw-normal"><?php echo esc_html($evQ); ?></span></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

            </div>

            <!-- RIGHT COLUMN SIDEBAR (35%) — METRICS & HISTORY -->
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-4">

                <!-- Protocol Completion Report (shown at 100%) -->
                <?php if ($overallRecoveryPct === 100 && !empty($completionReport)): ?>
                <div class="cnm-card cnm-glass-card cnm-p-4 cnm-bg-success-soft cnm-border-success">
                    <div class="cnm-fs-xs cnm-fw-extrabold cnm-u-color-emerald cnm-tracking-wider cnm-uppercase cnm-u-mb-3">🏆 PROTOCOL EFFECTIVENESS SUMMARY</div>
                    <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                        <div class="cnm-u-flex cnm-u-justify-between cnm-fs-sm cnm-border-b cnm-pb-2">
                            <span class="cnm-text-muted">Primary Fear</span>
                            <span class="cnm-u-font-bold cnm-text-orange"><?php echo esc_html($completionReport['primary_fear'] ?? $primaryFear); ?></span>
                        </div>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-fs-sm">
                            <span class="cnm-text-muted">Starting Score</span>
                            <span class="cnm-u-font-bold cnm-text-error"><?php echo (int)($completionReport['starting_score'] ?? $fearScore); ?></span>
                        </div>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-fs-sm">
                            <span class="cnm-text-muted">Current Score</span>
                            <span class="cnm-u-font-bold cnm-u-color-emerald"><?php echo (int)($completionReport['ending_score'] ?? max(0, $fearScore - 10)); ?></span>
                        </div>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-fs-sm cnm-fw-extrabold">
                            <span class="cnm-text-muted">Fear Reduction</span>
                            <span class="cnm-u-color-emerald">−<?php echo (int)($completionReport['fear_reduction'] ?? 0); ?> pts</span>
                        </div>
                        <?php if (!empty($completionReport['recommended_next'])): ?>
                        <div class="cnm-fs-xs cnm-pad-btn-sm cnm-bg-gold-tint cnm-radius-sm cnm-border-warning cnm-u-mt-1">
                            <div class="cnm-text-gold cnm-u-font-bold cnm-mb-1">→ Recommended Next Step</div>
                            <div class="cnm-text-secondary"><?php echo esc_html($completionReport['recommended_next']); ?></div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Recovery Statistics Card -->
                <div class="cnm-card cnm-glass-card cnm-p-4">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3">
                        <div>
                            <h4 class="cnm-mb-1 cnm-fs-md cnm-text-gold">RECOVERY STATS</h4>
                            <?php if ($recoveryStage): ?>
                            <span class="cnm-u-text-10 cnm-text-muted">Stage: <strong class="cnm-text-gold"><?php echo esc_html($recoveryStage); ?></strong></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-2 cnm-u-text-center">
                        <div class="cnm-p-2 cnm-radius-ctrl cnm-bg-subtle cnm-border">
                            <span class="cnm-u-text-10 cnm-text-muted">PROGRESS</span>
                            <div style="font-size:16px; font-weight:800; color:<?php echo $overallRecoveryPct === 100 ? '#10B981' : 'var(--primary-gold)'; ?>; margin-top:2px;" id="hdrRecoveryPct"><?php echo (int) $overallRecoveryPct; ?>%</div>
                        </div>
                        <div class="cnm-p-2 cnm-radius-ctrl cnm-bg-subtle cnm-border">
                            <span class="cnm-u-text-10 cnm-text-muted">ASSESSMENTS</span>
                            <div class="cnm-fs-lg cnm-fw-extrabold cnm-u-color-emerald cnm-mt-1"><?php echo count($history); ?></div>
                        </div>
                        <div class="cnm-p-2 cnm-radius-ctrl cnm-bg-subtle cnm-border">
                            <span class="cnm-u-text-10 cnm-text-muted">FEAR SCORE</span>
                            <div class="cnm-fs-lg cnm-fw-extrabold cnm-text-orange cnm-mt-1"><?php echo (int) $fearScore; ?> / 100</div>
                        </div>
                        <div class="cnm-p-2 cnm-radius-ctrl cnm-bg-subtle cnm-border">
                            <span class="cnm-u-text-10 cnm-text-muted">STATUS</span>
                            <div style="font-size:11.5px; font-weight:800; color:<?php echo $overallRecoveryPct === 100 ? '#10B981' : ($overallRecoveryPct > 0 ? 'var(--primary-gold)' : 'var(--text-muted)'); ?>; margin-top:4px;" id="hdrProtocolStatus"><?php echo esc_html($protocolStatus); ?></div>
                        </div>
                    </div>
                    <?php if ($treatmentConfidence > 0): ?>
                    <div class="cnm-u-mt-3 cnm-pad-btn-sm cnm-bg-gold-tint cnm-radius-ctrl cnm-border-warning cnm-u-flex cnm-u-justify-between cnm-u-items-center">
                        <span class="cnm-fs-2xs cnm-text-muted">Treatment Confidence</span>
                        <span class="cnm-fs-base cnm-fw-extrabold cnm-text-gold"><?php echo (int) $treatmentConfidence; ?>%</span>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Recovery History Timeline Card (Stage 4) -->
                <div class="cnm-card cnm-glass-card cnm-rise-card cnm-p-4">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3">
                        <h4 class="cnm-u-m-0 cnm-fs-md cnm-text-gold">RECOVERY HISTORY</h4>
                        <span class="cnm-u-text-10 cnm-text-muted"><?php echo count($history); ?> Sessions</span>
                    </div>
                    <div id="historyScrollContainerStage4" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-max-h-sm cnm-overflow-y-auto cnm-pr-2">
                        <?php if (empty($history)): ?>
                        <div class="cnm-u-text-center cnm-p-4 cnm-text-muted cnm-fs-sm">
                            No history recorded yet. Complete your first assessment!
                        </div>
                        <?php else: ?>
                        <?php foreach ($history as $hIdx => $hRow):
                            $hId     = $hRow['id'];
                            $hFear   = $hRow['primary_fear'] ?? 'Fear of Failure';
                            $hScore  = (int)($hRow['fear_score'] ?? 50);
                            $hDate   = date('M j, Y', strtotime($hRow['created_at']));
                            $hReport = !empty($hRow['recovery_status']) ? json_decode($hRow['recovery_status'], true)['_completion_report'] ?? null : null;
                        ?>
                        <div class="cnm-pad-input cnm-radius-ctrl cnm-bg-subtle cnm-border cnm-fs-xs">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-1">
                                <span class="cnm-u-font-bold cnm-text-primary"><?php echo esc_html($hFear); ?></span>
                                <span style="font-weight:800; color:<?php echo $hScore > 65 ? '#EF4444' : ($hScore > 40 ? '#F59E0B' : '#10B981'); ?>;"><?php echo (int) $hScore; ?>/100</span>
                            </div>
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-fs-2xs cnm-text-muted">
                                <span><?php echo esc_html((string) $hDate); ?></span>
                                <?php if ($hReport): ?>
                                <button type="button" class="cnm-btn-sm btn-ghost cnm-u-text-95 cnm-pad-badge" onclick="toggleHistoryReport('hReport4_<?php echo (int) $hId; ?>')">View Report →</button>
                                <?php endif; ?>
                            </div>
                            <?php if ($hReport): ?>
                            <div id="hReport4_<?php echo (int) $hId; ?>" class="cnm-u-hidden cnm-u-mt-2 cnm-p-2 cnm-bg-success-soft cnm-border-success cnm-radius-sm cnm-fs-2xs">
                                <div class="cnm-u-color-emerald cnm-u-font-bold cnm-u-mb-1">Report: <?php echo esc_html($hReport['protocol_title'] ?? ''); ?></div>
                                <div>Starting: <strong><?php echo $hReport['starting_score'] ?? '-'; ?></strong> | Ending: <strong><?php echo $hReport['ending_score'] ?? '-'; ?></strong></div>
                                <div class="cnm-u-color-emerald cnm-u-font-bold">Reduction: −<?php echo $hReport['fear_reduction'] ?? 0; ?> pts</div>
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
