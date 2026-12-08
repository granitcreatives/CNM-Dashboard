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

<div class="cnm-rise-wrapper cnm-s-maxw-1500px cnm-s-m-0-auto cnm-s-p-0-20px cnm-s-bs-border-box" id="riseCardGeneratorWrapper">

    <!-- ═══════════════════════════════════════
         1. CLEAN TOP HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-rise-header cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-4 cnm-u-mb-5">
        <div class="cnm-rise-header-left">
            <h1 class="cnm-rise-title cnm-s-fs-28px cnm-s-fw-800 cnm-s-c-white cnm-u-m-0">RISE Card Generator™</h1>
            <p class="cnm-rise-subtitle cnm-s-c-rgba-255-255-255-0p7 cnm-s-fs-14px cnm-s-m-4px-0-0-0">
                Your personal exam-day operating system. Always with you under pressure.
            </p>
        </div>

        <div class="cnm-rise-header-right cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-flex-wrap">
            <!-- Auto-save status -->
            <div class="cnm-u-flex cnm-u-items-center cnm-s-g-6px cnm-s-bg-rgba-255-255-255-0p05 cnm-s-p-6px-12px cnm-s-rad-6px cnm-s-b-1px-solid-rgba-255-255-255-0p1">
                <span id="draftStatusDot" class="cnm-s-w-8px cnm-s-h-8px cnm-s-rad-50pct cnm-s-bg-emerald cnm-u-ib"></span>
                <span id="riseCardDraftStatusText" class="cnm-s-fs-12px cnm-s-c-rgba-255-255-255-0p8 cnm-u-font-semi">Auto-Saved</span>
            </div>

            <!-- Version History Switcher -->
            <select id="riseCardVersionHistorySelect" onchange="handleVersionSelect(this.value);" class="cnm-s-bg-rgba-15-23-42-0p9 cnm-s-b-1px-solid-rgba-245-158-11-0p4 cnm-s-c-amber cnm-s-fs-12px cnm-u-font-bold cnm-s-p-6px-12px cnm-s-rad-6px cnm-u-cursor-pointer">
                <option value="draft">Active Draft</option>
            </select>
        </div>
    </div>

    <!-- RECOVERABLE ERROR BANNER -->
    <div id="riseCardErrorBanner" class="cnm-tool-error-state cnm-u-hidden cnm-s-bg-rgba-239-68-68-0p15 cnm-s-b-1px-solid-danger cnm-s-c-error-text cnm-s-p-14px-18px cnm-s-rad-8px cnm-u-mb-5 cnm-u-items-center cnm-u-justify-between cnm-u-gap-3">
        <div class="cnm-u-flex cnm-u-items-center cnm-s-g-10px">
            <span class="cnm-s-fs-18px">⚠️</span>
            <span id="riseCardErrorMsg" class="cnm-s-fs-13px cnm-u-font-semi">Failed to load RISE Card data.</span>
        </div>
        <button type="button" id="riseCardRetryBtn" onclick="window.loadRiseCardData()" class="cnm-btn-sm cnm-s-bg-danger-cta cnm-s-c-white cnm-s-b-none cnm-s-p-6px-14px cnm-s-rad-6px cnm-u-font-bold cnm-u-cursor-pointer">
            Retry
        </button>
    </div>

    <!-- READ-ONLY HISTORICAL BANNER (Hidden by default) -->
    <div id="riseCardReadonlyBanner" class="cnm-alert cnm-alert-warning cnm-u-hidden cnm-s-bg-rgba-245-158-11-0p15 cnm-s-b-1px-solid-amber cnm-s-c-gold-text-strong cnm-s-p-12px-16px cnm-s-rad-8px cnm-u-mb-5 cnm-s-fs-13px cnm-u-justify-between cnm-u-items-center">
        <div>
            <strong>🔒 READ-ONLY CARD:</strong> Viewing saved historical snapshot (<span id="lblReadonlyVersion">v1</span>). Historical cards are preserved and never recalculated.
        </div>
        <button type="button" class="cnm-btn-sm btn-gold cnm-s-bg-amber cnm-s-c-gold-ink cnm-s-b-none cnm-s-p-6px-12px cnm-s-rad-6px cnm-u-font-bold cnm-u-cursor-pointer" onclick="switchCardToDraft();">
            ✏️ Return to Edit Draft
        </button>
    </div>

    <!-- SUCCESS TOAST BANNER (Hidden by default) -->
    <div id="riseCardSuccessBanner" class="cnm-alert cnm-alert-success cnm-u-hidden cnm-s-bg-rgba-16-185-129-0p15 cnm-s-b-1px-solid-emerald cnm-u-color-emerald cnm-s-p-12px-16px cnm-s-rad-8px cnm-u-mb-5 cnm-s-fs-13px cnm-u-justify-between cnm-u-items-center">
        <span id="riseCardSuccessMessage">🎉 Success! Your RISE Card is saved and ready.</span>
        <button type="button" onclick="document.getElementById('riseCardSuccessBanner').style.display='none';" class="cnm-s-bg-none cnm-s-b-none cnm-u-color-emerald cnm-s-fs-16px cnm-u-cursor-pointer">✕</button>
    </div>

    <!-- ═══════════════════════════════════════
         2. CLEAN 3-STEP WORKFLOW BAR
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-rise-steps-bar cnm-u-grid cnm-s-gtc-rep-3-1fr cnm-u-gap-3 cnm-s-mb-28px cnm-s-p-12px cnm-s-bg-rgba-15-23-42-0p6 cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-rad-12px">
        <div class="cnm-step-item active cnm-u-cursor-pointer cnm-u-flex cnm-u-items-center cnm-s-g-10px cnm-s-p-10px-14px cnm-s-rad-8px cnm-s-tr-all-0p2s cnm-s-bg-rgba-245-158-11-0p15 cnm-s-b-1px-solid-amber" id="stepBar1" onclick="navigateToWorkflowStage(1);">
            <span class="cnm-step-num cnm-s-w-26px cnm-s-h-26px cnm-s-rad-50pct cnm-s-bg-amber cnm-s-c-gold-ink cnm-s-fw-800 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-s-fs-12px">1</span>
            <div class="cnm-step-info">
                <div class="cnm-step-title cnm-u-font-bold cnm-s-c-white cnm-s-fs-13px">Fill Your Details</div>
                <div class="cnm-step-sub cnm-s-fs-11px cnm-s-c-rgba-255-255-255-0p6">Personalize Card</div>
            </div>
        </div>

        <div class="cnm-step-item cnm-u-cursor-pointer cnm-u-flex cnm-u-items-center cnm-s-g-10px cnm-s-p-10px-14px cnm-s-rad-8px cnm-s-tr-all-0p2s" id="stepBar2" onclick="navigateToWorkflowStage(2);">
            <span class="cnm-step-num cnm-s-w-26px cnm-s-h-26px cnm-s-rad-50pct cnm-s-bg-rgba-255-255-255-0p15 cnm-s-c-white cnm-s-fw-800 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-s-fs-12px">2</span>
            <div class="cnm-step-info">
                <div class="cnm-step-title cnm-u-font-bold cnm-s-c-white cnm-s-fs-13px">Preview Card</div>
                <div class="cnm-step-sub cnm-s-fs-11px cnm-s-c-rgba-255-255-255-0p6">Review Front & Back</div>
            </div>
        </div>

        <div class="cnm-step-item cnm-u-cursor-pointer cnm-u-flex cnm-u-items-center cnm-s-g-10px cnm-s-p-10px-14px cnm-s-rad-8px cnm-s-tr-all-0p2s" id="stepBar3" onclick="navigateToWorkflowStage(3);">
            <span class="cnm-step-num cnm-s-w-26px cnm-s-h-26px cnm-s-rad-50pct cnm-s-bg-rgba-255-255-255-0p15 cnm-s-c-white cnm-s-fw-800 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-s-fs-12px">3</span>
            <div class="cnm-step-info">
                <div class="cnm-step-title cnm-u-font-bold cnm-s-c-white cnm-s-fs-13px">Save & Download</div>
                <div class="cnm-step-sub cnm-s-fs-11px cnm-s-c-rgba-255-255-255-0p6">Print Pocket Card</div>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         3. FULL-WIDTH PERSONALIZATION FORM
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-s-p-28px cnm-s-bg-rgba-15-23-42-0p85 cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-rad-14px cnm-s-mb-36px" id="colDetailsSection">
        
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-mb-5 cnm-s-bb-1px-solid-rgba-255-255-255-0p1 cnm-s-pb-14px">
            <div>
                <h2 class="cnm-s-fs-18px cnm-s-fw-800 cnm-s-c-amber cnm-s-m-0-0-4px-0 cnm-s-ls-0p5px-2">
                    PERSONALIZE YOUR RISE CARD
                </h2>
                <p class="cnm-s-fs-13px cnm-s-c-rgba-255-255-255-0p7 cnm-u-m-0">
                    Build the simple system you will carry into your exam.
                </p>
            </div>
            <button type="button" onclick="prefillFromIntelligence();" class="cnm-s-bg-rgba-245-158-11-0p15 cnm-s-b-1px-solid-amber cnm-s-c-amber cnm-s-fs-12px cnm-u-font-bold cnm-s-p-6px-14px cnm-s-rad-6px cnm-u-cursor-pointer">
                ⚡ Auto-Fill from Intelligence
            </button>
        </div>

        <!-- FORM GRID (DESKTOP: 2 COLUMNS, MOBILE: 1 COLUMN) -->
        <div class="cnm-rise-form-grid cnm-u-grid cnm-s-gtc-rep-2-1fr cnm-u-gap-5">
            
            <!-- ROW 1 -->
            <div class="cnm-form-group">
                <label class="cnm-s-fs-12px cnm-u-font-bold cnm-s-c-rgba-255-255-255-0p85 cnm-u-block cnm-s-mb-6px">Your Name</label>
                <input type="text" id="riseCardNameInput" class="cnm-input cnm-u-w-full cnm-s-bg-rgba-0-0-0-0p4 cnm-s-b-1px-solid-rgba-255-255-255-0p15 cnm-s-c-white cnm-s-p-10px-14px cnm-s-rad-8px cnm-s-fs-13px cnm-s-bs-border-box" value="<?php echo esc_attr($studentNameRaw); ?>">
            </div>

            <div class="cnm-form-group">
                <label class="cnm-s-fs-12px cnm-u-font-bold cnm-s-c-rgba-255-255-255-0p85 cnm-u-block cnm-s-mb-6px">Target Exam</label>
                <input type="text" id="riseCardExamInput" class="cnm-input cnm-u-w-full cnm-s-bg-rgba-0-0-0-0p4 cnm-s-b-1px-solid-rgba-255-255-255-0p15 cnm-s-c-white cnm-s-p-10px-14px cnm-s-rad-8px cnm-s-fs-13px cnm-s-bs-border-box" value="<?php echo esc_attr($targetExam); ?>">
            </div>

            <!-- ROW 2 -->
            <div class="cnm-form-group">
                <label class="cnm-s-fs-12px cnm-u-font-bold cnm-s-c-rgba-255-255-255-0p85 cnm-u-block cnm-s-mb-6px">Target Score / Rank</label>
                <input type="text" id="riseCardTargetInput" class="cnm-input cnm-u-w-full cnm-s-bg-rgba-0-0-0-0p4 cnm-s-b-1px-solid-rgba-255-255-255-0p15 cnm-s-c-white cnm-s-p-10px-14px cnm-s-rad-8px cnm-s-fs-13px cnm-s-bs-border-box" value="Top 1% Rank (99.0+ Percentile)">
            </div>

            <div class="cnm-form-group">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-mb-6px">
                    <label class="cnm-s-fs-12px cnm-u-font-bold cnm-s-c-rgba-255-255-255-0p85">Biggest Trigger</label>
                    <span id="lblTriggerSourceBadge" class="cnm-u-text-10 cnm-s-p-2px-8px cnm-s-rad-4px cnm-s-bg-rgba-16-185-129-0p2 cnm-u-color-emerald cnm-u-font-bold">Derived</span>
                </div>
                <input type="text" id="riseCardTriggerInput" class="cnm-input cnm-u-w-full cnm-s-bg-rgba-0-0-0-0p4 cnm-s-b-1px-solid-rgba-255-255-255-0p15 cnm-s-c-white cnm-s-p-10px-14px cnm-s-rad-8px cnm-s-fs-13px cnm-s-bs-border-box" value="Difficult Questions in Test">
            </div>

            <!-- ROW 3 -->
            <div class="cnm-form-group">
                <label class="cnm-s-fs-12px cnm-u-font-bold cnm-s-c-rgba-255-255-255-0p85 cnm-u-block cnm-s-mb-6px">Anchor Breath</label>
                <select id="riseCardBreathInput" class="cnm-input cnm-u-w-full cnm-s-bg-rgba-15-23-42-0p95 cnm-s-b-1px-solid-rgba-255-255-255-0p15 cnm-s-c-white cnm-s-p-10px-14px cnm-s-rad-8px cnm-s-fs-13px cnm-s-bs-border-box">
                    <option value="4-4-4 Box Breathing" selected>4-4-4 Box Breathing</option>
                    <option value="Deep Physiological Sigh">Deep Physiological Sigh</option>
                    <option value="5-Second Hold Reset">5-Second Hold Reset</option>
                    <option value="Tactical Grounding 5-4-3-2-1">Tactical Grounding 5-4-3-2-1</option>
                </select>
            </div>

            <div class="cnm-form-group">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-mb-6px">
                    <label class="cnm-s-fs-12px cnm-u-font-bold cnm-s-c-rgba-255-255-255-0p85">Performance Mantra</label>
                    <span id="mantraCharCounter" class="cnm-s-fs-11px cnm-s-c-rgba-255-255-255-0p5">0/120</span>
                </div>
                <textarea id="riseCardMantraInput" class="cnm-input cnm-u-w-full cnm-s-h-45px cnm-s-resize-none cnm-s-bg-rgba-0-0-0-0p4 cnm-s-b-1px-solid-rgba-255-255-255-0p15 cnm-s-c-white cnm-s-p-8px-12px cnm-s-rad-8px cnm-s-fs-13px cnm-s-bs-border-box" maxlength="120">One Question At A Time. Stay Calm. Stay Logical. Keep Moving.</textarea>
            </div>

            <!-- ROW 4: RECOVERY PLAN (FULL WIDTH) -->
            <div class="cnm-form-group cnm-s-gc-1-1">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-mb-6px">
                    <label class="cnm-s-fs-12px cnm-u-font-bold cnm-s-c-rgba-255-255-255-0p85">Recovery Plan Sequence</label>
                    <span id="lblRecoverySourceBadge" class="cnm-u-text-10 cnm-s-p-2px-8px cnm-s-rad-4px cnm-s-bg-rgba-16-185-129-0p2 cnm-u-color-emerald cnm-u-font-bold">Derived</span>
                </div>
                <textarea id="riseCardRecoveryInput" class="cnm-input cnm-u-w-full cnm-s-h-55px cnm-s-resize-none cnm-s-bg-rgba-0-0-0-0p4 cnm-s-b-1px-solid-rgba-255-255-255-0p15 cnm-s-c-white cnm-s-p-10px-14px cnm-s-rad-8px cnm-s-fs-13px cnm-s-bs-border-box">Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.</textarea>
                
                <!-- CUSTOM OVERWRITE OPTION PROMPT (Hidden by default) -->
                <div id="recoveryUpdatePrompt" class="cnm-u-hidden cnm-s-bg-rgba-245-158-11-0p1 cnm-s-b-1px-solid-rgba-245-158-11-0p3 cnm-s-rad-6px cnm-s-p-8px-12px cnm-u-mt-2 cnm-u-justify-between cnm-u-items-center">
                    <span class="cnm-s-fs-11px cnm-s-c-gold-text-strong">Update recovery plan for this breathing technique?</span>
                    <div class="cnm-u-flex cnm-u-gap-2">
                        <button type="button" onclick="applyAnchorRecoveryUpdate();" class="cnm-s-bg-amber cnm-s-c-gold-ink cnm-s-b-none cnm-s-p-4px-10px cnm-s-rad-4px cnm-s-fs-11px cnm-s-fw-800 cnm-u-cursor-pointer">Update Plan</button>
                        <button type="button" onclick="dismissAnchorRecoveryPrompt();" class="cnm-s-bg-rgba-255-255-255-0p1 cnm-s-c-white cnm-s-b-none cnm-s-p-4px-10px cnm-s-rad-4px cnm-s-fs-11px cnm-u-cursor-pointer">Keep My Plan</button>
                    </div>
                </div>
            </div>

        </div>

        <!-- FORM BOTTOM FOOTER WITH AUTOSAVE INDICATOR -->
        <div class="cnm-u-flex cnm-u-justify-end cnm-u-items-center cnm-u-mt-4 cnm-s-bt-1px-solid-rgba-255-255-255-0p08">
            <span class="cnm-s-fs-12px cnm-s-c-rgba-255-255-255-0p6 cnm-u-iflex cnm-u-items-center cnm-s-g-6px">
                <span class="cnm-s-w-7px cnm-s-h-7px cnm-s-rad-50pct cnm-s-bg-emerald cnm-u-ib"></span>
                ✓ All changes auto-saved to draft
            </span>
        </div>

    </div>

    <!-- ═══════════════════════════════════════
         4. DEDICATED CARD PREVIEW SECTION (FRONT & BACK SIDE-BY-SIDE)
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-s-p-28px cnm-s-bg-rgba-15-23-42-0p85 cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-rad-14px cnm-s-mb-36px" id="colPreviewSection">
        
        <div class="cnm-u-text-center cnm-s-mb-28px">
            <h2 class="cnm-s-fs-20px cnm-s-fw-800 cnm-s-c-white cnm-s-m-0-0-4px-0 cnm-s-ls-0p5px-2">
                YOUR RISE CARD
            </h2>
            <p class="cnm-s-fs-13px cnm-s-c-rgba-255-255-255-0p7 cnm-u-m-0">
                Preview the card you will carry into your exam.
            </p>
        </div>

        <!-- FRONT + BACK CARDS SIDE BY SIDE -->
        <div class="cnm-u-flex cnm-u-justify-center cnm-u-items-center cnm-s-g-36px cnm-u-flex-wrap cnm-s-mb-32px">

            <!-- FRONT OF CARD CONTAINER (3.5" x 2" Ratio) -->
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-items-center">
                <div class="cnm-s-fs-11px cnm-s-fw-800 cnm-s-c-amber cnm-s-ls-1px-2 cnm-u-mb-2 cnm-s-tt-uppercase">
                    FRONT OF CARD
                </div>
                <div id="pocketCardFrontContainer" class="cnm-pocket-card front cnm-s-w-380px cnm-s-maxw-100pct cnm-s-minh-230px cnm-s-bg-grad-145deg-surface-rail-0pct-surface-el cnm-s-b-1p5px-solid-rgba-245-158-11-0p6 cnm-s-rad-12px cnm-s-p-20px cnm-s-sh-0-12px-32px-rgba-0-0-0-0p5 cnm-s-c-white cnm-s-ff-apple-system-blinkmacsystemfont-segoe-ui-2 cnm-s-bs-border-box">
                    
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-bb-1px-solid-rgba-255-255-255-0p1 cnm-s-pb-8px cnm-s-mb-14px">
                        <span class="cnm-u-text-95 cnm-s-fw-800 cnm-s-ls-1p5px cnm-s-c-amber">CNM STUDENT OS</span>
                        <span class="cnm-s-fs-11px cnm-s-fw-900 cnm-s-ls-1px-2 cnm-s-c-white">— RISE PROTOCOL —</span>
                    </div>

                    <div class="cnm-rise-letters-grid cnm-u-flex cnm-u-flex-col cnm-s-g-10px">
                        <div class="cnm-letter-row cnm-u-flex cnm-u-items-start cnm-s-g-10px">
                            <span class="cnm-letter-badge cnm-s-w-24px cnm-s-h-24px cnm-s-rad-4px cnm-s-bg-amber cnm-s-c-gold-ink cnm-s-fw-900 cnm-s-fs-13px cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-shrink-0">R</span>
                            <div class="cnm-s-fs-11p5px cnm-u-leading-14 cnm-s-c-rgba-255-255-255-0p95">
                                <strong class="cnm-s-c-amber cnm-s-fw-800">REST:</strong> <span id="previewFrontR">Trust your preparation. Let go of perfection.</span>
                            </div>
                        </div>
                        <div class="cnm-letter-row cnm-u-flex cnm-u-items-start cnm-s-g-10px">
                            <span class="cnm-letter-badge cnm-s-w-24px cnm-s-h-24px cnm-s-rad-4px cnm-s-bg-amber cnm-s-c-gold-ink cnm-s-fw-900 cnm-s-fs-13px cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-shrink-0">I</span>
                            <div class="cnm-s-fs-11p5px cnm-u-leading-14 cnm-s-c-rgba-255-255-255-0p95">
                                <strong class="cnm-s-c-amber cnm-s-fw-800">INTENTION:</strong> <span id="previewFrontI">I will stay calm. I will stay logical. I will keep moving.</span>
                            </div>
                        </div>
                        <div class="cnm-letter-row cnm-u-flex cnm-u-items-start cnm-s-g-10px">
                            <span class="cnm-letter-badge cnm-s-w-24px cnm-s-h-24px cnm-s-rad-4px cnm-s-bg-amber cnm-s-c-gold-ink cnm-s-fw-900 cnm-s-fs-13px cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-shrink-0">S</span>
                            <div class="cnm-s-fs-11p5px cnm-u-leading-14 cnm-s-c-rgba-255-255-255-0p95">
                                <strong class="cnm-s-c-amber cnm-s-fw-800">STRATEGY:</strong> <span id="previewFrontS">Easy questions first. Use TQ protocol. Manage time.</span>
                            </div>
                        </div>
                        <div class="cnm-letter-row cnm-u-flex cnm-u-items-start cnm-s-g-10px">
                            <span class="cnm-letter-badge cnm-s-w-24px cnm-s-h-24px cnm-s-rad-4px cnm-s-bg-amber cnm-s-c-gold-ink cnm-s-fw-900 cnm-s-fs-13px cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-shrink-0">E</span>
                            <div class="cnm-s-fs-11p5px cnm-u-leading-14 cnm-s-c-rgba-255-255-255-0p95">
                                <strong class="cnm-s-c-amber cnm-s-fw-800">EXECUTE:</strong> <span id="previewFrontE">One question at a time. Focus on what I can control.</span>
                            </div>
                        </div>
                    </div>

                    <div class="cnm-s-mt-14px cnm-s-bt-1px-dashed-rgba-255-255-255-0p15 cnm-s-pt-8px cnm-u-text-center cnm-u-text-10 cnm-s-fw-800 cnm-s-c-amber cnm-s-ls-0p5px-2">
                        "I DON'T RISE TO THE OCCASION. I FOLLOW MY SYSTEM."
                    </div>
                </div>
            </div>

            <!-- BACK OF CARD CONTAINER (3.5" x 2" Ratio) -->
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-items-center">
                <div class="cnm-s-fs-11px cnm-s-fw-800 cnm-s-c-rgba-255-255-255-0p7 cnm-s-ls-1px-2 cnm-u-mb-2 cnm-s-tt-uppercase">
                    BACK OF CARD
                </div>
                <div id="pocketCardBackContainer" class="cnm-pocket-card back cnm-s-w-380px cnm-s-maxw-100pct cnm-s-minh-230px cnm-s-bg-grad-145deg-surface-rail-0pct-surface-el cnm-s-b-1p5px-solid-rgba-255-255-255-0p2 cnm-s-rad-12px cnm-s-p-18px cnm-s-sh-0-12px-32px-rgba-0-0-0-0p5 cnm-s-c-white cnm-s-ff-apple-system-blinkmacsystemfont-segoe-ui-2 cnm-s-bs-border-box">
                    
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-bb-1px-solid-rgba-255-255-255-0p1 cnm-s-pb-6px cnm-s-mb-10px">
                        <span id="previewCardName" class="cnm-s-fs-12px cnm-s-fw-800 cnm-s-c-amber"><?php echo esc_html($studentNameRaw); ?></span>
                        <span id="previewCardExam" class="cnm-s-fs-11px cnm-u-font-semi cnm-s-c-rgba-255-255-255-0p6"><?php echo esc_html($targetExam); ?></span>
                    </div>

                    <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                        <div>
                            <span class="cnm-s-fs-9px cnm-s-fw-800 cnm-s-c-amber cnm-s-ls-0p5px-2 cnm-u-block">💬 MY MANTRA</span>
                            <div id="previewCardMantra" class="cnm-s-fs-11px cnm-s-c-white cnm-u-font-semi cnm-s-lh-1p3">One Question At A Time. Stay Calm. Stay Logical. Keep Moving.</div>
                        </div>
                        <div>
                            <span class="cnm-s-fs-9px cnm-s-fw-800 cnm-s-c-error-text cnm-s-ls-0p5px-2 cnm-u-block">⚠️ MY TRIGGER</span>
                            <div id="previewCardTrigger" class="cnm-s-fs-11px cnm-s-c-white cnm-u-font-semi">Difficult Questions in Test</div>
                        </div>
                        <div>
                            <span class="cnm-s-fs-9px cnm-s-fw-800 cnm-s-c-status-info-text cnm-s-ls-0p5px-2 cnm-u-block">🫁 ANCHOR BREATH</span>
                            <div id="previewCardBreath" class="cnm-s-fs-11px cnm-s-c-white cnm-u-font-semi">4-4-4 Box Breathing</div>
                        </div>
                        <div>
                            <span class="cnm-s-fs-9px cnm-s-fw-800 cnm-u-color-emerald cnm-s-ls-0p5px-2 cnm-u-block">🔄 RECOVERY PLAN</span>
                            <div id="previewCardRecovery" class="cnm-s-fs-11px cnm-s-c-white cnm-u-font-semi cnm-s-lh-1p3">Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.</div>
                        </div>
                    </div>

                    <div class="cnm-s-mt-10px cnm-s-bt-1px-dashed-rgba-255-255-255-0p15 cnm-s-pt-6px cnm-u-text-center cnm-s-fs-9px cnm-u-font-bold cnm-s-c-rgba-255-255-255-0p6">
                        I TRUST MY PREPARATION. I EXECUTE MY PLAN. I EARN MY RESULT.
                    </div>
                </div>
            </div>

        </div>

        <!-- ═══════════════════════════════════════
             5. CARD ACTIONS (DIRECTLY BELOW CARDS)
        ════════════════════════════════════════ -->
        <div id="colActionsSection" class="cnm-s-maxw-520px cnm-s-m-0-auto cnm-u-text-center">
            
            <!-- ONE PRIMARY ACTION BUTTON -->
            <button type="button" id="btnFinalizeCard" onclick="finalizeCardVersion();" class="cnm-u-w-full cnm-s-bg-grad-135deg-amber-0pct-gold-border-100pc cnm-u-color-primary cnm-s-b-none cnm-s-p-14px cnm-s-rad-10px cnm-s-fw-800 cnm-s-fs-15px cnm-u-cursor-pointer cnm-s-mb-14px cnm-s-sh-0-6px-20px-rgba-245-158-11-0p35 cnm-s-tr-all-0p2s">
                🚀 Save My RISE Card
            </button>

            <!-- SECONDARY ACTION BUTTONS -->
            <div class="cnm-u-flex cnm-s-g-10px cnm-u-mb-5">
                <button type="button" onclick="downloadPDFCard();" class="cnm-s-fx-1 cnm-s-bg-rgba-255-255-255-0p08 cnm-s-c-white cnm-s-b-1px-solid-rgba-255-255-255-0p2 cnm-s-p-10px cnm-s-rad-8px cnm-s-fs-12p5px cnm-u-font-semi cnm-u-cursor-pointer">
                    📥 Download PDF
                </button>
                <button type="button" onclick="window.print();" class="cnm-s-fx-1 cnm-s-bg-rgba-255-255-255-0p08 cnm-s-c-white cnm-s-b-1px-solid-rgba-255-255-255-0p2 cnm-s-p-10px cnm-s-rad-8px cnm-s-fs-12p5px cnm-u-font-semi cnm-u-cursor-pointer">
                    🖨️ Print Card
                </button>
                <button type="button" onclick="openShareModal();" class="cnm-s-fx-1 cnm-s-bg-rgba-255-255-255-0p08 cnm-s-c-white cnm-s-b-1px-solid-rgba-255-255-255-0p2 cnm-s-p-10px cnm-s-rad-8px cnm-s-fs-12p5px cnm-u-font-semi cnm-u-cursor-pointer">
                    🔗 Share Link
                </button>
            </div>

            <!-- EXPANDABLE RECOMMENDATION RATIONALE -->
            <div class="cnm-u-mb-4">
                <a href="#" onclick="toggleExplainability(); return false;" class="cnm-s-fs-12px cnm-s-c-amber cnm-s-td-none cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-u-gap-1">
                    🧠 Why this was recommended <span id="explainIcon">▼</span>
                </a>
                <div id="explainContent" class="cnm-u-hidden cnm-s-mt-10px cnm-s-fs-12px cnm-s-c-rgba-255-255-255-0p75 cnm-s-lh-1p5 cnm-s-bg-rgba-0-0-0-0p4 cnm-s-p-14px cnm-s-rad-8px cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-ta-left">
                    <div id="explainTriggerText">Derived from your Panic Trigger Detector assessment.</div>
                    <div id="explainRecoveryText" class="cnm-s-mt-6px">Based on your 5-step Panic Reset Protocol.</div>
                </div>
            </div>

        </div>

    </div>

    <!-- ═══════════════════════════════════════
         6. YOUR RISE CARD HISTORY (PERMANENT SERVER-BACKED SNAPSHOTS)
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-s-p-28px cnm-s-bg-rgba-15-23-42-0p85 cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-rad-14px cnm-s-mt-36px cnm-s-mb-40px">
        <div class="cnm-s-bb-1px-solid-rgba-255-255-255-0p1 cnm-s-pb-14px cnm-u-mb-5 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-3">
            <div>
                <h3 class="cnm-s-fs-18px cnm-s-fw-800 cnm-s-c-amber cnm-s-m-0-0-4px-0 cnm-s-ls-0p5px-2">YOUR RISE CARD HISTORY</h3>
                <p class="cnm-s-fs-13px cnm-s-c-rgba-255-255-255-0p7 cnm-u-m-0">
                    Persistent history of all your finalized exam-day card snapshots.
                </p>
            </div>
            <span id="riseCardHistoryCountBadge" class="cnm-s-fs-11px cnm-s-p-4px-12px cnm-s-rad-12px cnm-s-bg-rgba-245-158-11-0p15 cnm-s-b-1px-solid-rgba-245-158-11-0p4 cnm-s-c-amber cnm-u-font-bold">
                0 Saved Cards
            </span>
        </div>

        <div id="riseCardHistoryContainer" class="cnm-s-maxh-280px cnm-s-ovy-auto cnm-s-ovx-hidden cnm-s-pr-6px">
            <div id="riseCardHistoryGrid" class="cnm-u-grid cnm-s-gtc-rep-auto-fill-mm-320px-1fr cnm-u-gap-4">
                <div class="cnm-s-gc-1-1-2 cnm-u-text-center cnm-s-p-24px cnm-s-c-rgba-255-255-255-0p5 cnm-s-fs-13px">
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
        <div class="cnm-pocket-card front cnm-s-b-2px-solid-black cnm-s-p-16px cnm-s-bg-surface-card cnm-s-c-black">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-bb-1px-solid-black cnm-s-pb-6px cnm-s-mb-10px">
                <span class="cnm-u-text-10 cnm-s-fw-800 cnm-s-c-black">CNM STUDENT OS</span>
                <span class="cnm-s-fs-11px cnm-s-fw-900 cnm-s-c-black">— RISE PROTOCOL —</span>
            </div>
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-s-fs-11px cnm-s-c-black">
                <div><strong class="cnm-s-c-black">R — REST:</strong> <span id="printFrontR">Trust your preparation. Let go of perfection.</span></div>
                <div><strong class="cnm-s-c-black">I — INTENTION:</strong> <span id="printFrontI">I will stay calm. I will stay logical. I will keep moving.</span></div>
                <div><strong class="cnm-s-c-black">S — STRATEGY:</strong> <span id="printFrontS">Easy questions first. Use TQ protocol. Manage time.</span></div>
                <div><strong class="cnm-s-c-black">E — EXECUTE:</strong> <span id="printFrontE">One question at a time. Focus on what I can control.</span></div>
            </div>
            <div class="cnm-u-mt-3 cnm-s-bt-1px-dashed-black cnm-s-pt-6px cnm-u-text-center cnm-u-text-95 cnm-s-fw-800 cnm-s-c-black">
                "I DON'T RISE TO THE OCCASION. I FOLLOW MY SYSTEM."
            </div>
        </div>
    </div>

    <div class="cnm-print-card-box cnm-u-mt-5">
        <div class="cnm-print-card-header">RISE CARD — BACK OPERATING SYSTEM</div>
        <div class="cnm-pocket-card back cnm-s-b-2px-solid-black cnm-s-p-16px cnm-s-bg-surface-card cnm-s-c-black">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-bb-1px-solid-black cnm-s-pb-6px cnm-s-mb-10px">
                <span id="printCardName" class="cnm-s-fs-12px cnm-s-fw-800 cnm-s-c-black"><?php echo esc_html($studentNameRaw); ?></span>
                <span id="printCardExam" class="cnm-s-fs-11px cnm-u-font-semi cnm-s-c-black"><?php echo esc_html($targetExam); ?></span>
            </div>
            <div class="cnm-u-flex cnm-u-flex-col cnm-s-g-6px cnm-s-fs-10p5px cnm-s-c-black">
                <div><strong class="cnm-s-c-black">MY MANTRA:</strong> <span id="printCardMantra">One Question At A Time. Stay Calm. Stay Logical. Keep Moving.</span></div>
                <div><strong class="cnm-s-c-black">MY TRIGGER:</strong> <span id="printCardTrigger">Difficult Questions in Test</span></div>
                <div><strong class="cnm-s-c-black">MY ANCHOR BREATH:</strong> <span id="printCardBreath">4-4-4 Box Breathing</span></div>
                <div><strong class="cnm-s-c-black">MY RECOVERY PLAN:</strong> <span id="printCardRecovery">Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.</span></div>
            </div>
            <div class="cnm-s-mt-10px cnm-s-bt-1px-dashed-black cnm-s-pt-6px cnm-u-text-center cnm-s-fs-9px cnm-s-fw-800 cnm-s-c-black">
                I TRUST MY PREPARATION. I EXECUTE MY PLAN. I EARN MY RESULT.
            </div>
        </div>
    </div>
</div>

<!-- SHARE MODAL -->
<div id="riseCardShareModal" class="cnm-u-hidden cnm-s-pos-fixed cnm-s-top-0 cnm-s-left-0 cnm-u-w-full cnm-s-h-100pct cnm-s-bg-rgba-0-0-0-0p8 cnm-s-z-99999 cnm-u-justify-center cnm-u-items-center">
    <div class="cnm-s-bg-surface-card cnm-s-b-1px-solid-rgba-245-158-11-0p5 cnm-s-rad-12px cnm-s-p-24px cnm-s-maxw-450px cnm-s-w-90pct cnm-s-c-white">
        <h3 class="cnm-s-m-0-0-8px-0 cnm-s-fs-16px cnm-s-c-amber">🔗 Share RISE Card</h3>
        <p class="cnm-s-fs-12px cnm-s-c-rgba-255-255-255-0p7 cnm-u-mb-4">
            This sanitized link allows viewing only your card design (Front & Back). Private telemetry and scores are strictly hidden.
        </p>
        <input type="text" id="shareCardUrlInput" readonly class="cnm-u-w-full cnm-s-bg-rgba-0-0-0-0p5 cnm-s-b-1px-solid-rgba-255-255-255-0p2 cnm-s-c-white cnm-s-p-8px-12px cnm-s-rad-6px cnm-s-fs-12px cnm-u-mb-4">
        <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px">
            <button type="button" class="cnm-btn-sm cnm-s-bg-rgba-255-255-255-0p1 cnm-s-c-white cnm-s-b-none cnm-s-p-8px-14px cnm-s-rad-6px cnm-u-cursor-pointer" onclick="closeShareModal();">Close</button>
            <button type="button" class="cnm-btn-sm btn-gold cnm-s-bg-amber cnm-s-c-gold-ink cnm-s-b-none cnm-s-p-8px-14px cnm-s-rad-6px cnm-s-fw-800 cnm-u-cursor-pointer" onclick="copyShareUrl();">Copy Link</button>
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
                <div class="cnm-s-gc-1-1-2 cnm-u-text-center cnm-s-p-24px cnm-s-c-rgba-255-255-255-0p5 cnm-s-fs-13px">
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
                <div class="cnm-history-card-item cnm-s-bg-grad-145deg-rgba-15-23-42-0p9-rgba-30-41 cnm-s-b-1px-solid-rgba-245-158-11-0p3 cnm-s-rad-10px cnm-s-p-16px-18px cnm-u-flex cnm-u-flex-col cnm-u-justify-between cnm-s-tr-all-0p2s cnm-s-sh-0-4px-16px-rgba-0-0-0-0p3">
                    <div>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2 cnm-s-bb-1px-solid-rgba-255-255-255-0p08 cnm-s-pb-8px">
                            <span class="cnm-s-fs-12px cnm-s-fw-800 cnm-s-c-amber">RISE CARD • ${versionLabel}</span>
                            <span class="cnm-s-fs-11px cnm-s-c-rgba-255-255-255-0p5">${dateStr}</span>
                        </div>
                        <div class="cnm-s-fs-13px cnm-u-font-bold cnm-s-c-white cnm-u-mb-1">${exam}</div>
                        ${target ? `<div class="cnm-s-fs-11px cnm-s-c-rgba-255-255-255-0p7 cnm-u-mb-2">Target: ${target}</div>` : ''}
                        <div class="cnm-s-fs-11px cnm-s-c-rgba-255-255-255-0p85 cnm-u-mb-1">
                            <strong class="cnm-s-c-error-text">Trigger:</strong> ${trigger}
                        </div>
                        <div class="cnm-s-fs-11px cnm-s-c-rgba-255-255-255-0p85">
                            <strong class="cnm-s-c-status-info-text">Anchor:</strong> ${breath}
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
