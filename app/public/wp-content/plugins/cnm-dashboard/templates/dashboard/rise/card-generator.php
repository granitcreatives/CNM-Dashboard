<?php
/**
 * Component: RISE -> RISE Card Generator™ (Production Architecture v2.0)
 *
 * Your personal exam-day operating system. Always with you under pressure.
 *
 * @var object $dto DashboardDTO
 */

$studentId   = $dto->studentId ?? get_current_user_id() ?: 1;
$studentNameRaw = (string) ($dto->userName ?? 'Arjun Sharma');
$targetExam  = get_user_meta($studentId, 'cnm_target_exam', true) ?: 'JEE Main 2025';
$restNonce   = wp_create_nonce('wp_rest');
?>

<div class="cnm-rise-wrapper cnm-max-w-2xl cnm-mx-auto cnm-px-4 cnm-box-border" id="riseCardGeneratorWrapper">

    <!-- ═══════════════════════════════════════
         1. CLEAN TOP HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-rise-header cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-4 cnm-u-mb-5">
        <div class="cnm-rise-header-left">
            <h1 class="cnm-rise-title cnm-fs-4xl cnm-fw-extrabold cnm-text-white cnm-u-m-0">RISE Card Generator™</h1>
            <p class="cnm-rise-subtitle cnm-text-primary cnm-fs-base cnm-mt-1">
                Your personal exam-day operating system. Always with you under pressure.
            </p>
        </div>

        <div class="cnm-rise-header-right cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-flex-wrap">
            <!-- Auto-save status -->
            <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-bg-subtle cnm-pad-btn-sm cnm-radius-sm cnm-border">
                <span id="draftStatusDot" class="cnm-w-dot cnm-h-bar cnm-radius-full cnm-bg-success-cta cnm-u-ib"></span>
                <span id="riseCardDraftStatusText" class="cnm-fs-sm cnm-text-primary cnm-u-font-semi">Auto-Saved</span>
            </div>

            <!-- Version History Switcher -->
            <select id="riseCardVersionHistorySelect" onchange="handleVersionSelect(this.value);" class="cnm-bg-backdrop cnm-border-warning cnm-text-gold cnm-fs-sm cnm-u-font-bold cnm-pad-btn-sm cnm-radius-sm cnm-u-cursor-pointer">
                <option value="draft">Active Draft</option>
            </select>
        </div>
    </div>

    <!-- RECOVERABLE ERROR BANNER -->
    <div id="riseCardErrorBanner" class="cnm-tool-error-state cnm-u-hidden cnm-bg-error-soft cnm-border-error cnm-text-error cnm-pad-card-sm cnm-radius-ctrl cnm-u-mb-5 cnm-u-items-center cnm-u-justify-between cnm-u-gap-3">
        <div class="cnm-u-flex cnm-u-items-center cnm-gap-2">
            <span class="cnm-fs-xl">⚠️</span>
            <span id="riseCardErrorMsg" class="cnm-fs-md cnm-u-font-semi">Failed to load RISE Card data.</span>
        </div>
        <button type="button" id="riseCardRetryBtn" onclick="window.loadRiseCardData()" class="cnm-btn-sm cnm-bg-danger-cta cnm-text-white cnm-border-none cnm-pad-btn-sm cnm-radius-sm cnm-u-font-bold cnm-u-cursor-pointer">
            Retry
        </button>
    </div>

    <!-- READ-ONLY HISTORICAL BANNER (Hidden by default) -->
    <div id="riseCardReadonlyBanner" class="cnm-alert cnm-alert-warning cnm-u-hidden cnm-bg-gold-soft cnm-border-warning cnm-text-gold-strong cnm-pad-card-sm cnm-radius-ctrl cnm-u-mb-5 cnm-fs-md cnm-u-justify-between cnm-u-items-center">
        <div>
            <strong>🔒 READ-ONLY CARD:</strong> Viewing saved historical snapshot (<span id="lblReadonlyVersion">v1</span>). Historical cards are preserved and never recalculated.
        </div>
        <button type="button" class="cnm-btn-sm btn-gold cnm-bg-card cnm-text-gold-ink cnm-border-none cnm-pad-btn-sm cnm-radius-sm cnm-u-font-bold cnm-u-cursor-pointer" onclick="switchCardToDraft();">
            ✏️ Return to Edit Draft
        </button>
    </div>

    <!-- SUCCESS TOAST BANNER (Hidden by default) -->
    <div id="riseCardSuccessBanner" class="cnm-alert cnm-alert-success cnm-u-hidden cnm-bg-success-soft cnm-border-success cnm-u-color-emerald cnm-pad-card-sm cnm-radius-ctrl cnm-u-mb-5 cnm-fs-md cnm-u-justify-between cnm-u-items-center">
        <span id="riseCardSuccessMessage">🎉 Success! Your RISE Card is saved and ready.</span>
        <button type="button" onclick="document.getElementById('riseCardSuccessBanner').style.display='none';" class="cnm-bg-transparent cnm-border-none cnm-u-color-emerald cnm-fs-lg cnm-u-cursor-pointer">✕</button>
    </div>

    <!-- ═══════════════════════════════════════
         2. CLEAN 3-STEP WORKFLOW BAR
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-rise-steps-bar cnm-u-grid cnm-grid-3 cnm-u-gap-3 cnm-mb-6 cnm-p-3 cnm-bg-inset cnm-border cnm-radius-md">
        <div class="cnm-step-item active cnm-u-cursor-pointer cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-pad-input cnm-radius-ctrl cnm-transition cnm-bg-gold-soft cnm-border-warning" id="stepBar1" onclick="navigateToWorkflowStage(1);">
            <span class="cnm-step-num cnm-w-icon cnm-h-icon cnm-radius-full cnm-bg-card cnm-text-gold-ink cnm-fw-extrabold cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-fs-sm">1</span>
            <div class="cnm-step-info">
                <div class="cnm-step-title cnm-u-font-bold cnm-text-white cnm-fs-md">Fill Your Details</div>
                <div class="cnm-step-sub cnm-fs-xs cnm-text-primary">Personalize Card</div>
            </div>
        </div>

        <div class="cnm-step-item cnm-u-cursor-pointer cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-pad-input cnm-radius-ctrl cnm-transition" id="stepBar2" onclick="navigateToWorkflowStage(2);">
            <span class="cnm-step-num cnm-w-icon cnm-h-icon cnm-radius-full cnm-bg-subtle cnm-text-white cnm-fw-extrabold cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-fs-sm">2</span>
            <div class="cnm-step-info">
                <div class="cnm-step-title cnm-u-font-bold cnm-text-white cnm-fs-md">Preview Card</div>
                <div class="cnm-step-sub cnm-fs-xs cnm-text-primary">Review Front & Back</div>
            </div>
        </div>

        <div class="cnm-step-item cnm-u-cursor-pointer cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-pad-input cnm-radius-ctrl cnm-transition" id="stepBar3" onclick="navigateToWorkflowStage(3);">
            <span class="cnm-step-num cnm-w-icon cnm-h-icon cnm-radius-full cnm-bg-subtle cnm-text-white cnm-fw-extrabold cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-fs-sm">3</span>
            <div class="cnm-step-info">
                <div class="cnm-step-title cnm-u-font-bold cnm-text-white cnm-fs-md">Save & Download</div>
                <div class="cnm-step-sub cnm-fs-xs cnm-text-primary">Print Pocket Card</div>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         3. FULL-WIDTH PERSONALIZATION FORM
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-p-6 cnm-bg-backdrop cnm-border cnm-radius-lg cnm-mb-8" id="colDetailsSection">
        
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-mb-5 cnm-border-b cnm-pb-3">
            <div>
                <h2 class="cnm-fs-xl cnm-fw-extrabold cnm-text-gold cnm-mb-1 cnm-tracking-wide">
                    PERSONALIZE YOUR RISE CARD
                </h2>
                <p class="cnm-fs-md cnm-text-primary cnm-u-m-0">
                    Build the simple system you will carry into your exam.
                </p>
            </div>
            <button type="button" onclick="prefillFromIntelligence();" class="cnm-bg-gold-soft cnm-border-warning cnm-text-gold cnm-fs-sm cnm-u-font-bold cnm-pad-btn-sm cnm-radius-sm cnm-u-cursor-pointer">
                ⚡ Auto-Fill from Intelligence
            </button>
        </div>

        <!-- FORM GRID (DESKTOP: 2 COLUMNS, MOBILE: 1 COLUMN) -->
        <div class="cnm-rise-form-grid cnm-u-grid cnm-grid-2 cnm-u-gap-5">
            
            <!-- ROW 1 -->
            <div class="cnm-form-group">
                <label class="cnm-fs-sm cnm-u-font-bold cnm-text-primary cnm-u-block cnm-mb-2">Your Name</label>
                <input type="text" id="riseCardNameInput" class="cnm-input cnm-u-w-full cnm-bg-inset cnm-border cnm-text-white cnm-pad-input cnm-radius-ctrl cnm-fs-md cnm-box-border" value="<?php echo esc_attr($studentNameRaw); ?>">
            </div>

            <div class="cnm-form-group">
                <label class="cnm-fs-sm cnm-u-font-bold cnm-text-primary cnm-u-block cnm-mb-2">Target Exam</label>
                <input type="text" id="riseCardExamInput" class="cnm-input cnm-u-w-full cnm-bg-inset cnm-border cnm-text-white cnm-pad-input cnm-radius-ctrl cnm-fs-md cnm-box-border" value="<?php echo esc_attr($targetExam); ?>">
            </div>

            <!-- ROW 2 -->
            <div class="cnm-form-group">
                <label class="cnm-fs-sm cnm-u-font-bold cnm-text-primary cnm-u-block cnm-mb-2">Target Score / Rank</label>
                <input type="text" id="riseCardTargetInput" class="cnm-input cnm-u-w-full cnm-bg-inset cnm-border cnm-text-white cnm-pad-input cnm-radius-ctrl cnm-fs-md cnm-box-border" value="Top 1% Rank (99.0+ Percentile)">
            </div>

            <div class="cnm-form-group">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                    <label class="cnm-fs-sm cnm-u-font-bold cnm-text-primary">Biggest Trigger</label>
                    <span id="lblTriggerSourceBadge" class="cnm-u-text-10 cnm-pad-badge cnm-radius-xs cnm-bg-success-strong cnm-u-color-emerald cnm-u-font-bold">Derived</span>
                </div>
                <input type="text" id="riseCardTriggerInput" class="cnm-input cnm-u-w-full cnm-bg-inset cnm-border cnm-text-white cnm-pad-input cnm-radius-ctrl cnm-fs-md cnm-box-border" value="Difficult Questions in Test">
            </div>

            <!-- ROW 3 -->
            <div class="cnm-form-group">
                <label class="cnm-fs-sm cnm-u-font-bold cnm-text-primary cnm-u-block cnm-mb-2">Anchor Breath</label>
                <select id="riseCardBreathInput" class="cnm-input cnm-u-w-full cnm-bg-backdrop cnm-border cnm-text-white cnm-pad-input cnm-radius-ctrl cnm-fs-md cnm-box-border">
                    <option value="4-4-4 Box Breathing" selected>4-4-4 Box Breathing</option>
                    <option value="Deep Physiological Sigh">Deep Physiological Sigh</option>
                    <option value="5-Second Hold Reset">5-Second Hold Reset</option>
                    <option value="Tactical Grounding 5-4-3-2-1">Tactical Grounding 5-4-3-2-1</option>
                </select>
            </div>

            <div class="cnm-form-group">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                    <label class="cnm-fs-sm cnm-u-font-bold cnm-text-primary">Performance Mantra</label>
                    <span id="mantraCharCounter" class="cnm-fs-xs cnm-text-primary">0/120</span>
                </div>
                <textarea id="riseCardMantraInput" class="cnm-input cnm-u-w-full cnm-h-avatar cnm-resize-none cnm-bg-inset cnm-border cnm-text-white cnm-pad-btn-sm cnm-radius-ctrl cnm-fs-md cnm-box-border" maxlength="120">One Question At A Time. Stay Calm. Stay Logical. Keep Moving.</textarea>
            </div>

            <!-- ROW 4: RECOVERY PLAN (FULL WIDTH) -->
            <div class="cnm-form-group cnm-col-span-full">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                    <label class="cnm-fs-sm cnm-u-font-bold cnm-text-primary">Recovery Plan Sequence</label>
                    <span id="lblRecoverySourceBadge" class="cnm-u-text-10 cnm-pad-badge cnm-radius-xs cnm-bg-success-strong cnm-u-color-emerald cnm-u-font-bold">Derived</span>
                </div>
                <textarea id="riseCardRecoveryInput" class="cnm-input cnm-u-w-full cnm-h-avatar-lg cnm-resize-none cnm-bg-inset cnm-border cnm-text-white cnm-pad-input cnm-radius-ctrl cnm-fs-md cnm-box-border">Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.</textarea>
                
                <!-- CUSTOM OVERWRITE OPTION PROMPT (Hidden by default) -->
                <div id="recoveryUpdatePrompt" class="cnm-u-hidden cnm-bg-gold-soft cnm-border-warning cnm-radius-sm cnm-pad-btn-sm cnm-u-mt-2 cnm-u-justify-between cnm-u-items-center">
                    <span class="cnm-fs-xs cnm-text-gold-strong">Update recovery plan for this breathing technique?</span>
                    <div class="cnm-u-flex cnm-u-gap-2">
                        <button type="button" onclick="applyAnchorRecoveryUpdate();" class="cnm-bg-card cnm-text-gold-ink cnm-border-none cnm-pad-chip cnm-radius-xs cnm-fs-xs cnm-fw-extrabold cnm-u-cursor-pointer">Update Plan</button>
                        <button type="button" onclick="dismissAnchorRecoveryPrompt();" class="cnm-bg-subtle cnm-text-white cnm-border-none cnm-pad-chip cnm-radius-xs cnm-fs-xs cnm-u-cursor-pointer">Keep My Plan</button>
                    </div>
                </div>
            </div>

        </div>

        <!-- FORM BOTTOM FOOTER WITH AUTOSAVE INDICATOR -->
        <div class="cnm-u-flex cnm-u-justify-end cnm-u-items-center cnm-u-mt-4 cnm-border-t">
            <span class="cnm-fs-sm cnm-text-primary cnm-u-iflex cnm-u-items-center cnm-gap-2">
                <span class="cnm-w-dot cnm-h-bar cnm-radius-full cnm-bg-success-cta cnm-u-ib"></span>
                ✓ All changes auto-saved to draft
            </span>
        </div>

    </div>

    <!-- ═══════════════════════════════════════
         4. DEDICATED CARD PREVIEW SECTION (FRONT & BACK SIDE-BY-SIDE)
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-p-6 cnm-bg-backdrop cnm-border cnm-radius-lg cnm-mb-8" id="colPreviewSection">
        
        <div class="cnm-u-text-center cnm-mb-6">
            <h2 class="cnm-fs-2xl cnm-fw-extrabold cnm-text-white cnm-mb-1 cnm-tracking-wide">
                YOUR RISE CARD
            </h2>
            <p class="cnm-fs-md cnm-text-primary cnm-u-m-0">
                Preview the card you will carry into your exam.
            </p>
        </div>

        <!-- FRONT + BACK CARDS SIDE BY SIDE -->
        <div class="cnm-u-flex cnm-u-justify-center cnm-u-items-center cnm-gap-8 cnm-u-flex-wrap cnm-mb-8">

            <!-- FRONT OF CARD CONTAINER (3.5" x 2" Ratio) -->
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-items-center">
                <div class="cnm-fs-xs cnm-fw-extrabold cnm-text-gold cnm-tracking-wider cnm-u-mb-2 cnm-uppercase">
                    FRONT OF CARD
                </div>
                <div id="pocketCardFrontContainer" class="cnm-pocket-card front cnm-w-lg cnm-max-w-full cnm-min-h-panel cnm-bg-hero-gradient cnm-border-warning cnm-radius-md cnm-p-5 cnm-shadow-lg cnm-text-white cnm-font-sans cnm-box-border">
                    
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-b cnm-pb-2 cnm-mb-3">
                        <span class="cnm-u-text-95 cnm-fw-extrabold cnm-tracking-widest cnm-text-gold">CNM STUDENT OS</span>
                        <span class="cnm-fs-xs cnm-fw-black cnm-tracking-wider cnm-text-white">— RISE PROTOCOL —</span>
                    </div>

                    <div class="cnm-rise-letters-grid cnm-u-flex cnm-u-flex-col cnm-gap-2">
                        <div class="cnm-letter-row cnm-u-flex cnm-u-items-start cnm-gap-2">
                            <span class="cnm-letter-badge cnm-w-icon cnm-h-icon cnm-radius-xs cnm-bg-card cnm-text-gold-ink cnm-fw-black cnm-fs-md cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-shrink-0">R</span>
                            <div class="cnm-fs-xs cnm-u-leading-14 cnm-text-primary">
                                <strong class="cnm-text-gold cnm-fw-extrabold">REST:</strong> <span id="previewFrontR">Trust your preparation. Let go of perfection.</span>
                            </div>
                        </div>
                        <div class="cnm-letter-row cnm-u-flex cnm-u-items-start cnm-gap-2">
                            <span class="cnm-letter-badge cnm-w-icon cnm-h-icon cnm-radius-xs cnm-bg-card cnm-text-gold-ink cnm-fw-black cnm-fs-md cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-shrink-0">I</span>
                            <div class="cnm-fs-xs cnm-u-leading-14 cnm-text-primary">
                                <strong class="cnm-text-gold cnm-fw-extrabold">INTENTION:</strong> <span id="previewFrontI">I will stay calm. I will stay logical. I will keep moving.</span>
                            </div>
                        </div>
                        <div class="cnm-letter-row cnm-u-flex cnm-u-items-start cnm-gap-2">
                            <span class="cnm-letter-badge cnm-w-icon cnm-h-icon cnm-radius-xs cnm-bg-card cnm-text-gold-ink cnm-fw-black cnm-fs-md cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-shrink-0">S</span>
                            <div class="cnm-fs-xs cnm-u-leading-14 cnm-text-primary">
                                <strong class="cnm-text-gold cnm-fw-extrabold">STRATEGY:</strong> <span id="previewFrontS">Easy questions first. Use TQ protocol. Manage time.</span>
                            </div>
                        </div>
                        <div class="cnm-letter-row cnm-u-flex cnm-u-items-start cnm-gap-2">
                            <span class="cnm-letter-badge cnm-w-icon cnm-h-icon cnm-radius-xs cnm-bg-card cnm-text-gold-ink cnm-fw-black cnm-fs-md cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-shrink-0">E</span>
                            <div class="cnm-fs-xs cnm-u-leading-14 cnm-text-primary">
                                <strong class="cnm-text-gold cnm-fw-extrabold">EXECUTE:</strong> <span id="previewFrontE">One question at a time. Focus on what I can control.</span>
                            </div>
                        </div>
                    </div>

                    <div class="cnm-mt-3 cnm-border-t-dashed cnm-pt-2 cnm-u-text-center cnm-u-text-10 cnm-fw-extrabold cnm-text-gold cnm-tracking-wide">
                        "I DON'T RISE TO THE OCCASION. I FOLLOW MY SYSTEM."
                    </div>
                </div>
            </div>

            <!-- BACK OF CARD CONTAINER (3.5" x 2" Ratio) -->
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-items-center">
                <div class="cnm-fs-xs cnm-fw-extrabold cnm-text-primary cnm-tracking-wider cnm-u-mb-2 cnm-uppercase">
                    BACK OF CARD
                </div>
                <div id="pocketCardBackContainer" class="cnm-pocket-card back cnm-w-lg cnm-max-w-full cnm-min-h-panel cnm-bg-hero-gradient cnm-border cnm-radius-md cnm-p-4 cnm-shadow-lg cnm-text-white cnm-font-sans cnm-box-border">
                    
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-b cnm-pb-2 cnm-mb-2">
                        <span id="previewCardName" class="cnm-fs-sm cnm-fw-extrabold cnm-text-gold"><?php echo esc_html($studentNameRaw); ?></span>
                        <span id="previewCardExam" class="cnm-fs-xs cnm-u-font-semi cnm-text-primary"><?php echo esc_html($targetExam); ?></span>
                    </div>

                    <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                        <div>
                            <span class="cnm-fs-2xs cnm-fw-extrabold cnm-text-gold cnm-tracking-wide cnm-u-block">💬 MY MANTRA</span>
                            <div id="previewCardMantra" class="cnm-fs-xs cnm-text-white cnm-u-font-semi cnm-leading-tight">One Question At A Time. Stay Calm. Stay Logical. Keep Moving.</div>
                        </div>
                        <div>
                            <span class="cnm-fs-2xs cnm-fw-extrabold cnm-text-error cnm-tracking-wide cnm-u-block">⚠️ MY TRIGGER</span>
                            <div id="previewCardTrigger" class="cnm-fs-xs cnm-text-white cnm-u-font-semi">Difficult Questions in Test</div>
                        </div>
                        <div>
                            <span class="cnm-fs-2xs cnm-fw-extrabold cnm-text-info cnm-tracking-wide cnm-u-block">🫁 ANCHOR BREATH</span>
                            <div id="previewCardBreath" class="cnm-fs-xs cnm-text-white cnm-u-font-semi">4-4-4 Box Breathing</div>
                        </div>
                        <div>
                            <span class="cnm-fs-2xs cnm-fw-extrabold cnm-u-color-emerald cnm-tracking-wide cnm-u-block">🔄 RECOVERY PLAN</span>
                            <div id="previewCardRecovery" class="cnm-fs-xs cnm-text-white cnm-u-font-semi cnm-leading-tight">Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.</div>
                        </div>
                    </div>

                    <div class="cnm-mt-2 cnm-border-t-dashed cnm-pt-2 cnm-u-text-center cnm-fs-2xs cnm-u-font-bold cnm-text-primary">
                        I TRUST MY PREPARATION. I EXECUTE MY PLAN. I EARN MY RESULT.
                    </div>
                </div>
            </div>

        </div>

        <!-- ═══════════════════════════════════════
             5. CARD ACTIONS (DIRECTLY BELOW CARDS)
        ════════════════════════════════════════ -->
        <div id="colActionsSection" class="cnm-max-w-sm cnm-mx-auto cnm-u-text-center">
            
            <!-- ONE PRIMARY ACTION BUTTON -->
            <button type="button" id="btnFinalizeCard" onclick="finalizeCardVersion();" class="cnm-u-w-full cnm-bg-gold-soft cnm-u-color-primary cnm-border-none cnm-p-3 cnm-radius-md cnm-fw-extrabold cnm-fs-body cnm-u-cursor-pointer cnm-mb-3 cnm-shadow-md cnm-transition">
                🚀 Save My RISE Card
            </button>

            <!-- SECONDARY ACTION BUTTONS -->
            <div class="cnm-u-flex cnm-gap-2 cnm-u-mb-5">
                <button type="button" onclick="downloadPDFCard();" class="cnm-flex-1 cnm-bg-subtle cnm-text-white cnm-border cnm-p-2 cnm-radius-ctrl cnm-fs-sm cnm-u-font-semi cnm-u-cursor-pointer">
                    📥 Download PDF
                </button>
                <button type="button" onclick="window.print();" class="cnm-flex-1 cnm-bg-subtle cnm-text-white cnm-border cnm-p-2 cnm-radius-ctrl cnm-fs-sm cnm-u-font-semi cnm-u-cursor-pointer">
                    🖨️ Print Card
                </button>
                <button type="button" onclick="openShareModal();" class="cnm-flex-1 cnm-bg-subtle cnm-text-white cnm-border cnm-p-2 cnm-radius-ctrl cnm-fs-sm cnm-u-font-semi cnm-u-cursor-pointer">
                    🔗 Share Link
                </button>
            </div>

            <!-- EXPANDABLE RECOMMENDATION RATIONALE -->
            <div class="cnm-u-mb-4">
                <a href="#" onclick="toggleExplainability(); return false;" class="cnm-fs-sm cnm-text-gold cnm-no-underline cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-u-gap-1">
                    🧠 Why this was recommended <span id="explainIcon">▼</span>
                </a>
                <div id="explainContent" class="cnm-u-hidden cnm-mt-2 cnm-fs-sm cnm-text-primary cnm-leading-normal cnm-bg-inset cnm-p-3 cnm-radius-ctrl cnm-border cnm-text-left">
                    <div id="explainTriggerText">Derived from your Panic Trigger Detector assessment.</div>
                    <div id="explainRecoveryText" class="cnm-mt-2">Based on your 5-step Panic Reset Protocol.</div>
                </div>
            </div>

        </div>

    </div>

    <!-- ═══════════════════════════════════════
         6. YOUR RISE CARD HISTORY (PERMANENT SERVER-BACKED SNAPSHOTS)
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-p-6 cnm-bg-backdrop cnm-border cnm-radius-lg cnm-mt-8 cnm-mb-8">
        <div class="cnm-border-b cnm-pb-3 cnm-u-mb-5 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-3">
            <div>
                <h3 class="cnm-fs-xl cnm-fw-extrabold cnm-text-gold cnm-mb-1 cnm-tracking-wide">YOUR RISE CARD HISTORY</h3>
                <p class="cnm-fs-md cnm-text-primary cnm-u-m-0">
                    Persistent history of all your finalized exam-day card snapshots.
                </p>
            </div>
            <span id="riseCardHistoryCountBadge" class="cnm-fs-xs cnm-pad-chip cnm-radius-md cnm-bg-gold-soft cnm-border-warning cnm-text-gold cnm-u-font-bold">
                0 Saved Cards
            </span>
        </div>

        <div id="riseCardHistoryContainer" class="cnm-max-h-sm cnm-overflow-y-auto cnm-overflow-x-hidden cnm-pr-2">
            <div id="riseCardHistoryGrid" class="cnm-u-grid cnm-grid-auto-xl cnm-u-gap-4">
                <div class="cnm-col-span-full cnm-u-text-center cnm-p-6 cnm-text-primary cnm-fs-md">
                    🎯 No finalized RISE cards saved yet. Complete your details above and click "Save My RISE Card" to create your v1 history record.
                </div>
            </div>
        </div>
    </div>

</div>

<!-- ═══════════════════════════════════════
     7. DEDICATED PRINT / PDF SHEET (HIDDEN IN BROWSER, VISIBLE ON PRINT)
════════════════════════════════════════ -->
<div id="riseCardPrintSheet" class="cnm-print-sheet cnm-u-hidden">
    <div class="cnm-print-card-box">
        <div class="cnm-print-card-header">RISE CARD — FRONT PROTOCOL</div>
        <div class="cnm-pocket-card front cnm-border cnm-p-4 cnm-bg-card cnm-text-gold-ink">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-b cnm-pb-2 cnm-mb-2">
                <span class="cnm-u-text-10 cnm-fw-extrabold cnm-text-gold-ink">CNM STUDENT OS</span>
                <span class="cnm-fs-xs cnm-fw-black cnm-text-gold-ink">— RISE PROTOCOL —</span>
            </div>
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-fs-xs cnm-text-gold-ink">
                <div><strong class="cnm-text-gold-ink">R — REST:</strong> <span id="printFrontR">Trust your preparation. Let go of perfection.</span></div>
                <div><strong class="cnm-text-gold-ink">I — INTENTION:</strong> <span id="printFrontI">I will stay calm. I will stay logical. I will keep moving.</span></div>
                <div><strong class="cnm-text-gold-ink">S — STRATEGY:</strong> <span id="printFrontS">Easy questions first. Use TQ protocol. Manage time.</span></div>
                <div><strong class="cnm-text-gold-ink">E — EXECUTE:</strong> <span id="printFrontE">One question at a time. Focus on what I can control.</span></div>
            </div>
            <div class="cnm-u-mt-3 cnm-border-t-dashed cnm-pt-2 cnm-u-text-center cnm-u-text-95 cnm-fw-extrabold cnm-text-gold-ink">
                "I DON'T RISE TO THE OCCASION. I FOLLOW MY SYSTEM."
            </div>
        </div>
    </div>

    <div class="cnm-print-card-box cnm-u-mt-5">
        <div class="cnm-print-card-header">RISE CARD — BACK OPERATING SYSTEM</div>
        <div class="cnm-pocket-card back cnm-border cnm-p-4 cnm-bg-card cnm-text-gold-ink">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-b cnm-pb-2 cnm-mb-2">
                <span id="printCardName" class="cnm-fs-sm cnm-fw-extrabold cnm-text-gold-ink"><?php echo esc_html($studentNameRaw); ?></span>
                <span id="printCardExam" class="cnm-fs-xs cnm-u-font-semi cnm-text-gold-ink"><?php echo esc_html($targetExam); ?></span>
            </div>
            <div class="cnm-u-flex cnm-u-flex-col cnm-gap-2 cnm-fs-2xs cnm-text-gold-ink">
                <div><strong class="cnm-text-gold-ink">MY MANTRA:</strong> <span id="printCardMantra">One Question At A Time. Stay Calm. Stay Logical. Keep Moving.</span></div>
                <div><strong class="cnm-text-gold-ink">MY TRIGGER:</strong> <span id="printCardTrigger">Difficult Questions in Test</span></div>
                <div><strong class="cnm-text-gold-ink">MY ANCHOR BREATH:</strong> <span id="printCardBreath">4-4-4 Box Breathing</span></div>
                <div><strong class="cnm-text-gold-ink">MY RECOVERY PLAN:</strong> <span id="printCardRecovery">Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.</span></div>
            </div>
            <div class="cnm-mt-2 cnm-border-t-dashed cnm-pt-2 cnm-u-text-center cnm-fs-2xs cnm-fw-extrabold cnm-text-gold-ink">
                I TRUST MY PREPARATION. I EXECUTE MY PLAN. I EARN MY RESULT.
            </div>
        </div>
    </div>
</div>

<!-- SHARE MODAL -->
<div id="riseCardShareModal" class="cnm-u-hidden cnm-fixed cnm-top-0 cnm-left-0 cnm-u-w-full cnm-h-full cnm-bg-backdrop cnm-z-modal cnm-u-justify-center cnm-u-items-center">
    <div class="cnm-bg-card cnm-border-warning cnm-radius-md cnm-p-6 cnm-max-w-sm cnm-w-full cnm-text-white">
        <h3 class="cnm-mb-2 cnm-fs-lg cnm-text-gold">🔗 Share RISE Card</h3>
        <p class="cnm-fs-sm cnm-text-primary cnm-u-mb-4">
            This sanitized link allows viewing only your card design (Front & Back). Private telemetry and scores are strictly hidden.
        </p>
        <input type="text" id="shareCardUrlInput" readonly class="cnm-u-w-full cnm-bg-inset cnm-border cnm-text-white cnm-pad-btn-sm cnm-radius-sm cnm-fs-sm cnm-u-mb-4">
        <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2">
            <button type="button" class="cnm-btn-sm cnm-bg-subtle cnm-text-white cnm-border-none cnm-pad-btn-sm cnm-radius-sm cnm-u-cursor-pointer" onclick="closeShareModal();">Close</button>
            <button type="button" class="cnm-btn-sm btn-gold cnm-bg-card cnm-text-gold-ink cnm-border-none cnm-pad-btn-sm cnm-radius-sm cnm-fw-extrabold cnm-u-cursor-pointer" onclick="copyShareUrl();">Copy Link</button>
        </div>
    </div>
</div>

<!-- RESPONSIVE MOBILE & HIGH QUALITY PRINT STYLESHEET -->
<style>
.cnm-pocket-card {
    width: 380px;
    max-width: 100% !important;
    box-sizing: border-box !important;
}
@media (max-width: 768px) {
    .cnm-rise-form-grid {
        grid-template-columns: 1fr !important;
        gap: 14px !important;
    }
    .cnm-rise-steps-bar {
        grid-template-columns: 1fr !important;
        gap: 8px !important;
    }
}
@media (max-width: 480px) {
    .cnm-pocket-card {
        width: 100% !important;
        max-width: 100% !important;
        padding: 14px !important;
    }
}
@media print {
    @page {
        size: A4 portrait;
        margin: 0.5in;
    }
    body * {
        visibility: hidden !important;
    }
    #riseCardPrintSheet, #riseCardPrintSheet * {
        visibility: visible !important;
    }
    #riseCardPrintSheet {
        display: block !important;
        position: absolute !important;
        left: 0 !important;
        top: 0 !important;
        width: 100% !important;
        background: #FFFFFF !important;
        color: #000000 !important;
    }
    .cnm-print-card-box {
        margin-bottom: 24px;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const restNonce = <?php echo wp_json_encode((string) $restNonce, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    let currentDraftRevision = 1;
    let activeCardState = null;
    let activeIntelligence = null;
    let isReadonlyMode = false;
    let isFormDirty = false;

    // Track field source types
    let sourceTypes = {
        mantra: 'default',
        trigger: 'derived',
        anchor_breath: 'default',
        recovery_plan: 'derived'
    };

    const nameInput     = document.getElementById('riseCardNameInput');
    const examInput     = document.getElementById('riseCardExamInput');
    const targetInput   = document.getElementById('riseCardTargetInput');
    const mantraInput   = document.getElementById('riseCardMantraInput');
    const triggerInput  = document.getElementById('riseCardTriggerInput');
    const breathInput   = document.getElementById('riseCardBreathInput');
    const recoveryInput = document.getElementById('riseCardRecoveryInput');

    function getRecoveryPlanForAnchorBreath(breathVal) {
        switch (breathVal) {
            case 'Deep Physiological Sigh':
                return 'Pause pen (15–30s) → 2–3 Physiological Sighs → Exhale fully → Execute TQ Protocol → Move to next question.';
            case '5-Second Hold Reset':
                return 'Pause → Inhale → 5-second controlled hold → Slow exhale → Execute TQ Protocol → Move to next question.';
            case 'Tactical Grounding 5-4-3-2-1':
                return 'Pause → Ground attention on immediate surroundings → Controlled breath → Execute TQ Protocol → Move to next question.';
            case '4-4-4 Box Breathing':
            default:
                return 'Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.';
        }
    }

    function syncCardPreview() {
        const nameVal   = nameInput ? nameInput.value : 'Student';
        const examVal   = examInput ? examInput.value : 'Target Exam';
        const mantraVal = mantraInput ? mantraInput.value : '';
        const trigVal   = triggerInput ? triggerInput.value : '';
        const breathVal = breathInput ? breathInput.value : '4-4-4 Box Breathing';
        const recVal    = recoveryInput ? recoveryInput.value : '';

        // Live Card Preview
        if (document.getElementById('previewCardName')) document.getElementById('previewCardName').textContent = nameVal;
        if (document.getElementById('previewCardExam')) document.getElementById('previewCardExam').textContent = examVal;
        if (document.getElementById('previewCardMantra')) document.getElementById('previewCardMantra').textContent = mantraVal;
        if (document.getElementById('previewCardTrigger')) document.getElementById('previewCardTrigger').textContent = trigVal;
        if (document.getElementById('previewCardBreath')) document.getElementById('previewCardBreath').textContent = breathVal;
        if (document.getElementById('previewCardRecovery')) document.getElementById('previewCardRecovery').textContent = recVal;

        if (mantraInput) {
            const charLen = mantraInput.value.length;
            const counterEl = document.getElementById('mantraCharCounter');
            if (counterEl) counterEl.textContent = charLen + '/120';
        }

        // Print Copy Sync
        if (document.getElementById('printCardName')) document.getElementById('printCardName').textContent = nameVal;
        if (document.getElementById('printCardExam')) document.getElementById('printCardExam').textContent = examVal;
        if (document.getElementById('printCardMantra')) document.getElementById('printCardMantra').textContent = mantraVal;
        if (document.getElementById('printCardTrigger')) document.getElementById('printCardTrigger').textContent = trigVal;
        if (document.getElementById('printCardBreath')) document.getElementById('printCardBreath').textContent = breathVal;
        if (document.getElementById('printCardRecovery')) document.getElementById('printCardRecovery').textContent = recVal;

        const frontR = document.getElementById('previewFrontR') ? document.getElementById('previewFrontR').textContent : '';
        const frontI = document.getElementById('previewFrontI') ? document.getElementById('previewFrontI').textContent : '';
        const frontS = document.getElementById('previewFrontS') ? document.getElementById('previewFrontS').textContent : '';
        const frontE = document.getElementById('previewFrontE') ? document.getElementById('previewFrontE').textContent : '';

        if (document.getElementById('printFrontR')) document.getElementById('printFrontR').textContent = frontR;
        if (document.getElementById('printFrontI')) document.getElementById('printFrontI').textContent = frontI;
        if (document.getElementById('printFrontS')) document.getElementById('printFrontS').textContent = frontS;
        if (document.getElementById('printFrontE')) document.getElementById('printFrontE').textContent = frontE;
    }
    window.syncCardPreview = syncCardPreview;

    // ANCHOR BREATH DEPENDENCY LISTENER
    if (breathInput) {
        breathInput.addEventListener('change', function() {
            const selectedBreath = breathInput.value;
            isFormDirty = true;
            
            if (sourceTypes.recovery_plan !== 'student_input') {
                if (recoveryInput) recoveryInput.value = getRecoveryPlanForAnchorBreath(selectedBreath);
                sourceTypes.recovery_plan = 'derived';
                updateSourceBadge('lblRecoverySourceBadge', 'Derived', '#10B981');
                syncCardPreview();
                if (!isReadonlyMode) debouncedDraftSave();
            } else {
                // Show subtle prompt to offer updating plan for new breath technique
                const prompt = document.getElementById('recoveryUpdatePrompt');
                if (prompt) prompt.style.display = 'flex';
            }
        });
    }

    window.applyAnchorRecoveryUpdate = function() {
        const selectedBreath = breathInput ? breathInput.value : '4-4-4 Box Breathing';
        if (recoveryInput) recoveryInput.value = getRecoveryPlanForAnchorBreath(selectedBreath);
        sourceTypes.recovery_plan = 'derived';
        updateSourceBadge('lblRecoverySourceBadge', 'Derived', '#10B981');
        const prompt = document.getElementById('recoveryUpdatePrompt');
        if (prompt) prompt.style.display = 'none';
        syncCardPreview();
        if (!isReadonlyMode) debouncedDraftSave();
    };

    window.dismissAnchorRecoveryPrompt = function() {
        const prompt = document.getElementById('recoveryUpdatePrompt');
        if (prompt) prompt.style.display = 'none';
    };

    // MANUAL INPUT LISTENERS (Preserve student_input source status)
    if (recoveryInput) {
        recoveryInput.addEventListener('input', function() {
            sourceTypes.recovery_plan = 'student_input';
            updateSourceBadge('lblRecoverySourceBadge', 'Student Input', '#F59E0B');
        });
    }
    if (mantraInput) {
        mantraInput.addEventListener('input', function() {
            sourceTypes.mantra = 'student_input';
        });
    }

    function updateSourceBadge(elemId, text, color) {
        const el = document.getElementById(elemId);
        if (el) {
            el.textContent = text;
            el.style.color = color;
        }
    }

    [nameInput, examInput, targetInput, mantraInput, triggerInput, breathInput, recoveryInput].forEach(el => {
        if (el) el.addEventListener('input', function() {
            isFormDirty = true;
            syncCardPreview();
            if (!isReadonlyMode) {
                debouncedDraftSave();
            }
        });
    });

    let saveTimeout = null;
    function debouncedDraftSave() {
        const statusText = document.getElementById('riseCardDraftStatusText');
        const statusDot  = document.getElementById('draftStatusDot');
        if (statusText) statusText.textContent = 'Saving...';
        if (statusDot) statusDot.style.background = '#F59E0B';

        clearTimeout(saveTimeout);
        saveTimeout = setTimeout(function() {
            saveDraftToServer();
        }, 1000);
    }

    function getFetchNonce() {
        if (restNonce) return restNonce;
        if (window.cnmApiSettings && window.cnmApiSettings.nonce) return window.cnmApiSettings.nonce;
        if (window.wpApiSettings && window.wpApiSettings.nonce) return window.wpApiSettings.nonce;
        return '';
    }

    function saveDraftToServer() {
        const payload = {
            draft_revision: currentDraftRevision,
            student_name: nameInput ? nameInput.value : '',
            exam: examInput ? examInput.value : '',
            target: targetInput ? targetInput.value : '',
            mantra: mantraInput ? mantraInput.value : '',
            trigger_name: triggerInput ? triggerInput.value : '',
            anchor_breath: breathInput ? breathInput.value : '',
            recovery_plan: recoveryInput ? recoveryInput.value : '',
            source_types: sourceTypes
        };

        fetch('/wp-json/cnm-dashboard/v1/dashboard/rise-card/draft', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getFetchNonce()
            },
            body: JSON.stringify(payload)
        })
        .then(res => res.json())
        .then(data => {
            const statusText = document.getElementById('riseCardDraftStatusText');
            const statusDot  = document.getElementById('draftStatusDot');

            if (data.success) {
                currentDraftRevision = data.draft_revision;
                isFormDirty = false;
                if (statusText) statusText.textContent = 'Auto-Saved';
                if (statusDot) statusDot.style.background = '#10B981';
            } else if (data.status === 409) {
                if (statusText) statusText.textContent = 'Conflict: Newer draft saved elsewhere';
                if (statusDot) statusDot.style.background = '#EF4444';
            }
        })
        .catch(err => {
            console.error('[RISE Card Draft Save Error]', {
                error: err.message || String(err),
                timestamp: new Date().toISOString()
            });
            const statusText = document.getElementById('riseCardDraftStatusText');
            const statusDot  = document.getElementById('draftStatusDot');
            if (statusText) statusText.textContent = 'Save Failed';
            if (statusDot) statusDot.style.background = '#EF4444';
        });
    }

    window.addEventListener('beforeunload', function(e) {
        if (isFormDirty) {
            e.preventDefault();
            e.returnValue = 'You have unsaved changes in your RISE Card draft.';
            return e.returnValue;
        }
    });

    function renderRiseCardHistoryGrid(history) {
        const grid = document.getElementById('riseCardHistoryGrid');
        const countBadge = document.getElementById('riseCardHistoryCountBadge');
        if (!grid) return;

        if (!history || !Array.isArray(history) || history.length === 0) {
            grid.innerHTML = `
                <div class="cnm-col-span-full cnm-u-text-center cnm-p-6 cnm-text-primary cnm-fs-md">
                    🎯 No finalized RISE cards saved yet. Complete your details above and click "Save My RISE Card" to create your v1 history record.
                </div>`;
            if (countBadge) countBadge.textContent = '0 Saved Cards';
            return;
        }

        if (countBadge) countBadge.textContent = history.length + (history.length === 1 ? ' Saved Card' : ' Saved Cards');

        let html = '';
        history.forEach(item => {
            const dateStr = item.created_at ? item.created_at.substring(0, 10) : 'Recent';
            const versionLabel = 'v' + (item.card_version || 1);
            const trigger = item.trigger_name || 'Exam Pressure';
            const breath  = item.anchor_breath || '4-4-4 Box Breathing';
            const exam    = item.exam || 'Target Exam';
            const target  = item.target || '';

            html += `
                <div class="cnm-history-card-item cnm-bg-hero-gradient cnm-border-warning cnm-radius-md cnm-pad-card-sm cnm-u-flex cnm-u-flex-col cnm-u-justify-between cnm-transition cnm-shadow-md">
                    <div>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2 cnm-border-b cnm-pb-2">
                            <span class="cnm-fs-sm cnm-fw-extrabold cnm-text-gold">RISE CARD • ${versionLabel}</span>
                            <span class="cnm-fs-xs cnm-text-primary">${dateStr}</span>
                        </div>
                        <div class="cnm-fs-md cnm-u-font-bold cnm-text-white cnm-u-mb-1">${exam}</div>
                        ${target ? `<div class="cnm-fs-xs cnm-text-primary cnm-u-mb-2">Target: ${target}</div>` : ''}
                        <div class="cnm-fs-xs cnm-text-primary cnm-u-mb-1">
                            <strong class="cnm-text-error">Trigger:</strong> ${trigger}
                        </div>
                        <div class="cnm-fs-xs cnm-text-primary">
                            <strong class="cnm-text-info">Anchor:</strong> ${breath}
                        </div>
                    </div>
                </div>`;
        });

        grid.innerHTML = html;
    }

    window.loadRiseCardData = function(cardId = '', version = 0) {
        const errorBanner = document.getElementById('riseCardErrorBanner');
        const errorMsg = document.getElementById('riseCardErrorMsg');
        if (errorBanner) errorBanner.style.display = 'none';

        let url = '/wp-json/cnm-dashboard/v1/dashboard/rise-card/data';
        if (cardId) {
            url += '?card_id=' + encodeURIComponent(cardId);
        } else if (version > 0) {
            url += '?version=' + version;
        }

        fetch(url, {
            credentials: 'same-origin',
            headers: {
                'X-WP-Nonce': getFetchNonce()
            }
        })
        .then(res => {
            if (!res.ok) {
                throw new Error('HTTP ' + res.status + ' ' + (res.statusText || 'Error'));
            }
            return res.json();
        })
        .then(data => {
            if (!data || !data.success || !data.card) {
                throw new Error((data && data.message) ? data.message : 'Invalid response payload from server');
            }
            if (errorBanner) errorBanner.style.display = 'none';
            
            activeCardState = data.card;
            activeIntelligence = data.intelligence || null;
            isReadonlyMode = !!data.is_readonly;

            // Update UI elements
            const card = data.card;
            if (nameInput) nameInput.value = card.student_name || '';
            if (examInput) examInput.value = card.exam || '';
            if (targetInput) targetInput.value = card.target || '';
            if (mantraInput) mantraInput.value = card.mantra || '';
            if (triggerInput) triggerInput.value = card.trigger_name || '';
            if (breathInput) breathInput.value = card.anchor_breath || '4-4-4 Box Breathing';
            if (recoveryInput) recoveryInput.value = card.recovery_plan || '';

            if (card.source_types && typeof card.source_types === 'object') {
                sourceTypes = Object.assign(sourceTypes, card.source_types);
            }

            if (card.rise_front_r) document.getElementById('previewFrontR').textContent = card.rise_front_r;
            if (card.rise_front_i) document.getElementById('previewFrontI').textContent = card.rise_front_i;
            if (card.rise_front_s) document.getElementById('previewFrontS').textContent = card.rise_front_s;
            if (card.rise_front_e) document.getElementById('previewFrontE').textContent = card.rise_front_e;

            currentDraftRevision = card.draft_revision || 1;

            // Form readonly toggle
            [nameInput, examInput, targetInput, mantraInput, triggerInput, breathInput, recoveryInput].forEach(el => {
                if (el) el.disabled = isReadonlyMode;
            });

            // Banner toggle
            const banner = document.getElementById('riseCardReadonlyBanner');
            if (banner) {
                banner.style.display = isReadonlyMode ? 'flex' : 'none';
                document.getElementById('lblReadonlyVersion').textContent = 'v' + (card.card_version || 1);
            }

            // Populate Version Selector
            if (data.history && Array.isArray(data.history)) {
                const historySelect = document.getElementById('riseCardVersionHistorySelect');
                if (historySelect) {
                    historySelect.innerHTML = '<option value="draft">Active Draft</option>';
                    data.history.forEach(item => {
                        const opt = document.createElement('option');
                        opt.value = item.card_id;
                        opt.textContent = 'RISE Card v' + item.card_version;
                        if (cardId === item.card_id || version === item.card_version) {
                            opt.selected = true;
                        }
                        historySelect.appendChild(opt);
                    });
                }
                renderRiseCardHistoryGrid(data.history);
            }

            syncCardPreview();
        })
        .catch(err => {
            console.error('[RISE Card Diagnostic Error]', {
                endpoint: url,
                error: err.message || String(err),
                timestamp: new Date().toISOString()
            });
            if (errorBanner) {
                if (errorMsg) {
                    errorMsg.textContent = 'Unable to load RISE Card: ' + (err.message || 'Network error') + '. Please try again.';
                }
                errorBanner.style.display = 'flex';
            }
        });
    };

    window.finalizeCardVersion = function() {
        const btn = document.getElementById('btnFinalizeCard');
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Saving Your RISE Card...';
        }

        const payload = {
            student_name: nameInput ? nameInput.value : '',
            exam: examInput ? examInput.value : '',
            target: targetInput ? targetInput.value : '',
            mantra: mantraInput ? mantraInput.value : '',
            trigger_name: triggerInput ? triggerInput.value : '',
            anchor_breath: breathInput ? breathInput.value : '',
            recovery_plan: recoveryInput ? recoveryInput.value : '',
            source_types: sourceTypes
        };

        fetch('/wp-json/cnm-dashboard/v1/dashboard/rise-card/finalize', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getFetchNonce()
            },
            body: JSON.stringify(payload)
        })
        .then(res => {
            if (res.status === 401 || res.status === 403) {
                if (btn) {
                    btn.disabled = false;
                    btn.textContent = '🚀 Save My RISE Card';
                }
                if (window.CNMUI) window.CNMUI.toast('Your session has expired. Please refresh the page and try again.', 'warning');
                return null;
            }
            return res.json();
        })
        .then(data => {
            if (!data) return;

            if (btn) {
                btn.disabled = false;
                btn.textContent = '🚀 Save My RISE Card';
            }

            if (data.success && data.card) {
                isFormDirty = false;
                const toast = document.getElementById('riseCardSuccessBanner');
                const msg   = document.getElementById('riseCardSuccessMessage');
                if (msg) msg.textContent = '✓ RISE Card v' + data.card.card_version + ' saved to your history.';
                if (toast) toast.style.display = 'flex';

                if (data.history && Array.isArray(data.history)) {
                    renderRiseCardHistoryGrid(data.history);
                }
                window.loadRiseCardData(data.card.card_id);
            } else {
                if (window.CNMUI) window.CNMUI.toast(data.error || data.message || "We couldn't save your RISE Card. Your current details are still safe in the draft. Please try again.", 'error');
            }
        })
        .catch(err => {
            if (btn) {
                btn.disabled = false;
                btn.textContent = '🚀 Save My RISE Card';
            }
            console.error('Finalize error:', err);
            if (window.CNMUI) window.CNMUI.toast("We couldn't save your RISE Card. Your current details are still safe in the draft. Please try again.", 'error');
        });
    };

    window.handleVersionSelect = function(val) {
        if (val === 'draft') {
            window.loadRiseCardData();
        } else {
            window.loadRiseCardData(val);
        }
    };

    window.switchCardToDraft = function() {
        window.loadRiseCardData();
    };

    window.prefillFromIntelligence = function() {
        if (activeIntelligence) {
            if (triggerInput && activeIntelligence.trigger_name) triggerInput.value = activeIntelligence.trigger_name;
            if (recoveryInput && activeIntelligence.recovery_plan) recoveryInput.value = activeIntelligence.recovery_plan;
            if (mantraInput && activeIntelligence.mantra) mantraInput.value = activeIntelligence.mantra;
            syncCardPreview();
            debouncedDraftSave();
        } else {
            window.loadRiseCardData();
        }
    };

    // Clean 3-Stage Workflow Navigation
    window.navigateToWorkflowStage = function(stageNum) {
        for (let i = 1; i <= 3; i++) {
            const el = document.getElementById('stepBar' + i);
            if (el) {
                if (i === stageNum) {
                    el.style.background = 'rgba(245,158,11,0.15)';
                    el.style.border = '1px solid #F59E0B';
                    el.querySelector('.cnm-step-num').style.background = '#F59E0B';
                    el.querySelector('.cnm-step-num').style.color = '#0F172A';
                } else {
                    el.style.background = 'transparent';
                    el.style.border = 'none';
                    el.querySelector('.cnm-step-num').style.background = 'rgba(255,255,255,0.15)';
                    el.querySelector('.cnm-step-num').style.color = '#FFFFFF';
                }
            }
        }

        if (stageNum === 1) {
            document.getElementById('colDetailsSection').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            if (nameInput) nameInput.focus();
        } else if (stageNum === 2) {
            document.getElementById('colPreviewSection').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } else if (stageNum === 3) {
            document.getElementById('colActionsSection').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    };

    window.toggleExplainability = function() {
        const content = document.getElementById('explainContent');
        const icon    = document.getElementById('explainIcon');
        if (content.style.display === 'none') {
            content.style.display = 'block';
            icon.textContent = '▲';
        } else {
            content.style.display = 'none';
            icon.textContent = '▼';
        }
    };

    window.openShareModal = function() {
        const token  = activeCardState ? activeCardState.share_token : '';
        const shareUrl = window.location.origin + '/dashboard#rise-card-share?token=' + (token || 'sample');
        document.getElementById('shareCardUrlInput').value = shareUrl;
        document.getElementById('riseCardShareModal').style.display = 'flex';
    };

    window.closeShareModal = function() {
        document.getElementById('riseCardShareModal').style.display = 'none';
    };

    window.copyShareUrl = function() {
        const input = document.getElementById('shareCardUrlInput');
        input.select();
        document.execCommand('copy');
        if (window.CNMUI) window.CNMUI.toast('Copied share link to clipboard!', 'success');
    };

    window.downloadPDFCard = function() {
        window.print();
    };

    // Initial Load
    window.loadRiseCardData();
});
</script>
