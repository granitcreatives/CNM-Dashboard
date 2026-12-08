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

<div class="cnm-rise-wrapper cnm-u-x8ba4c0 cnm-u-xce8ec9 cnm-u-x452328 cnm-u-x9da40e" id="riseCardGeneratorWrapper">

    <!-- ═══════════════════════════════════════
         1. CLEAN TOP HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-rise-header cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-4 cnm-u-mb-5">
        <div class="cnm-rise-header-left">
            <h1 class="cnm-rise-title cnm-u-x264028 cnm-u-x6b1af0 cnm-u-xbbd2b8 cnm-u-m-0">RISE Card Generator™</h1>
            <p class="cnm-rise-subtitle cnm-u-xe055ae cnm-u-xdf6710 cnm-u-xbd940d">
                Your personal exam-day operating system. Always with you under pressure.
            </p>
        </div>

        <div class="cnm-rise-header-right cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-flex-wrap">
            <!-- Auto-save status -->
            <div class="cnm-u-flex cnm-u-items-center cnm-u-x63af93 cnm-u-x5660d9 cnm-u-xd11d5c cnm-u-xb08f71 cnm-u-x82d3c8">
                <span id="draftStatusDot" class="cnm-u-xea8b39 cnm-u-xbafe50 cnm-u-x30e897 cnm-u-x5213f5 cnm-u-ib"></span>
                <span id="riseCardDraftStatusText" class="cnm-u-x7a4594 cnm-u-x87b3d2 cnm-u-font-semi">Auto-Saved</span>
            </div>

            <!-- Version History Switcher -->
            <select id="riseCardVersionHistorySelect" onchange="handleVersionSelect(this.value);" class="cnm-u-xae08fe cnm-u-x965037 cnm-u-xce8662 cnm-u-x7a4594 cnm-u-font-bold cnm-u-xd11d5c cnm-u-xb08f71 cnm-u-x8410c9">
                <option value="draft">Active Draft</option>
            </select>
        </div>
    </div>

    <!-- RECOVERABLE ERROR BANNER -->
    <div id="riseCardErrorBanner" class="cnm-tool-error-state cnm-u-hidden cnm-u-x155aa5 cnm-u-x5aa588 cnm-u-x8b328e cnm-u-xfb77ce cnm-u-x76ed9a cnm-u-mb-5 cnm-u-items-center cnm-u-justify-between cnm-u-gap-3">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-xa6798b">
            <span class="cnm-u-x35868d">⚠️</span>
            <span id="riseCardErrorMsg" class="cnm-u-xeefff2 cnm-u-font-semi">Failed to load RISE Card data.</span>
        </div>
        <button type="button" id="riseCardRetryBtn" onclick="window.loadRiseCardData()" class="cnm-btn-sm cnm-u-xe51076 cnm-u-xbbd2b8 cnm-u-x067d8a cnm-u-xc53472 cnm-u-xb08f71 cnm-u-font-bold cnm-u-x8410c9">
            Retry
        </button>
    </div>

    <!-- READ-ONLY HISTORICAL BANNER (Hidden by default) -->
    <div id="riseCardReadonlyBanner" class="cnm-alert cnm-alert-warning cnm-u-hidden cnm-u-x09272e cnm-u-x5c5439 cnm-u-x8d8b4c cnm-u-xb5edc1 cnm-u-x76ed9a cnm-u-mb-5 cnm-u-xeefff2 cnm-u-justify-between cnm-u-items-center">
        <div>
            <strong>🔒 READ-ONLY CARD:</strong> Viewing saved historical snapshot (<span id="lblReadonlyVersion">v1</span>). Historical cards are preserved and never recalculated.
        </div>
        <button type="button" class="cnm-btn-sm btn-gold cnm-u-x3e057c cnm-u-x0f094d cnm-u-x067d8a cnm-u-xd11d5c cnm-u-xb08f71 cnm-u-font-bold cnm-u-x8410c9" onclick="switchCardToDraft();">
            ✏️ Return to Edit Draft
        </button>
    </div>

    <!-- SUCCESS TOAST BANNER (Hidden by default) -->
    <div id="riseCardSuccessBanner" class="cnm-alert cnm-alert-success cnm-u-hidden cnm-u-x83b80b cnm-u-x5bfcc6 cnm-u-xf2aefd cnm-u-xb5edc1 cnm-u-x76ed9a cnm-u-mb-5 cnm-u-xeefff2 cnm-u-justify-between cnm-u-items-center">
        <span id="riseCardSuccessMessage">🎉 Success! Your RISE Card is saved and ready.</span>
        <button type="button" onclick="document.getElementById('riseCardSuccessBanner').style.display='none';" class="cnm-u-x44a448 cnm-u-x067d8a cnm-u-xf2aefd cnm-u-xb87efa cnm-u-x8410c9">✕</button>
    </div>

    <!-- ═══════════════════════════════════════
         2. CLEAN 3-STEP WORKFLOW BAR
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-rise-steps-bar cnm-u-grid cnm-u-xa89407 cnm-u-gap-3 cnm-u-x3e43f6 cnm-u-xe850a7 cnm-u-x128e5b cnm-u-x82d3c8 cnm-u-xf9fa07">
        <div class="cnm-step-item active cnm-u-x8410c9 cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-x8ebf6e cnm-u-x76ed9a cnm-u-x5625f5 cnm-u-x09272e cnm-u-x5c5439" id="stepBar1" onclick="navigateToWorkflowStage(1);">
            <span class="cnm-step-num cnm-u-xc1d2cc cnm-u-x8eb967 cnm-u-x30e897 cnm-u-x3e057c cnm-u-x0f094d cnm-u-x6b1af0 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-x7a4594">1</span>
            <div class="cnm-step-info">
                <div class="cnm-step-title cnm-u-font-bold cnm-u-xbbd2b8 cnm-u-xeefff2">Fill Your Details</div>
                <div class="cnm-step-sub cnm-u-xe9e0e4 cnm-u-xd8f0f0">Personalize Card</div>
            </div>
        </div>

        <div class="cnm-step-item cnm-u-x8410c9 cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-x8ebf6e cnm-u-x76ed9a cnm-u-x5625f5" id="stepBar2" onclick="navigateToWorkflowStage(2);">
            <span class="cnm-step-num cnm-u-xc1d2cc cnm-u-x8eb967 cnm-u-x30e897 cnm-u-x04b2a5 cnm-u-xbbd2b8 cnm-u-x6b1af0 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-x7a4594">2</span>
            <div class="cnm-step-info">
                <div class="cnm-step-title cnm-u-font-bold cnm-u-xbbd2b8 cnm-u-xeefff2">Preview Card</div>
                <div class="cnm-step-sub cnm-u-xe9e0e4 cnm-u-xd8f0f0">Review Front & Back</div>
            </div>
        </div>

        <div class="cnm-step-item cnm-u-x8410c9 cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-x8ebf6e cnm-u-x76ed9a cnm-u-x5625f5" id="stepBar3" onclick="navigateToWorkflowStage(3);">
            <span class="cnm-step-num cnm-u-xc1d2cc cnm-u-x8eb967 cnm-u-x30e897 cnm-u-x04b2a5 cnm-u-xbbd2b8 cnm-u-x6b1af0 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-x7a4594">3</span>
            <div class="cnm-step-info">
                <div class="cnm-step-title cnm-u-font-bold cnm-u-xbbd2b8 cnm-u-xeefff2">Save & Download</div>
                <div class="cnm-step-sub cnm-u-xe9e0e4 cnm-u-xd8f0f0">Print Pocket Card</div>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         3. FULL-WIDTH PERSONALIZATION FORM
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-u-x263cc9 cnm-u-xe67cfd cnm-u-x82d3c8 cnm-u-x41655f cnm-u-x4827bf" id="colDetailsSection">
        
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-mb-5 cnm-u-xa497bb cnm-u-x3ac866">
            <div>
                <h2 class="cnm-u-x35868d cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-xa238d6 cnm-u-x5db9ed">
                    PERSONALIZE YOUR RISE CARD
                </h2>
                <p class="cnm-u-xeefff2 cnm-u-xe055ae cnm-u-m-0">
                    Build the simple system you will carry into your exam.
                </p>
            </div>
            <button type="button" onclick="prefillFromIntelligence();" class="cnm-u-x09272e cnm-u-x5c5439 cnm-u-xce8662 cnm-u-x7a4594 cnm-u-font-bold cnm-u-xc53472 cnm-u-xb08f71 cnm-u-x8410c9">
                ⚡ Auto-Fill from Intelligence
            </button>
        </div>

        <!-- FORM GRID (DESKTOP: 2 COLUMNS, MOBILE: 1 COLUMN) -->
        <div class="cnm-rise-form-grid cnm-u-grid cnm-u-x60f38a cnm-u-gap-5">
            
            <!-- ROW 1 -->
            <div class="cnm-form-group">
                <label class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-x1fd7aa cnm-u-block cnm-u-x4feedf">Your Name</label>
                <input type="text" id="riseCardNameInput" class="cnm-input cnm-u-w-full cnm-u-x87bbc0 cnm-u-x50a0db cnm-u-xbbd2b8 cnm-u-x8ebf6e cnm-u-x76ed9a cnm-u-xeefff2 cnm-u-x9da40e" value="<?php echo esc_attr($studentNameRaw); ?>">
            </div>

            <div class="cnm-form-group">
                <label class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-x1fd7aa cnm-u-block cnm-u-x4feedf">Target Exam</label>
                <input type="text" id="riseCardExamInput" class="cnm-input cnm-u-w-full cnm-u-x87bbc0 cnm-u-x50a0db cnm-u-xbbd2b8 cnm-u-x8ebf6e cnm-u-x76ed9a cnm-u-xeefff2 cnm-u-x9da40e" value="<?php echo esc_attr($targetExam); ?>">
            </div>

            <!-- ROW 2 -->
            <div class="cnm-form-group">
                <label class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-x1fd7aa cnm-u-block cnm-u-x4feedf">Target Score / Rank</label>
                <input type="text" id="riseCardTargetInput" class="cnm-input cnm-u-w-full cnm-u-x87bbc0 cnm-u-x50a0db cnm-u-xbbd2b8 cnm-u-x8ebf6e cnm-u-x76ed9a cnm-u-xeefff2 cnm-u-x9da40e" value="Top 1% Rank (99.0+ Percentile)">
            </div>

            <div class="cnm-form-group">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x4feedf">
                    <label class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-x1fd7aa">Biggest Trigger</label>
                    <span id="lblTriggerSourceBadge" class="cnm-u-xcdc34a cnm-u-xebf01a cnm-u-x903ce3 cnm-u-x24b0e2 cnm-u-x1b1142 cnm-u-font-bold">Derived</span>
                </div>
                <input type="text" id="riseCardTriggerInput" class="cnm-input cnm-u-w-full cnm-u-x87bbc0 cnm-u-x50a0db cnm-u-xbbd2b8 cnm-u-x8ebf6e cnm-u-x76ed9a cnm-u-xeefff2 cnm-u-x9da40e" value="Difficult Questions in Test">
            </div>

            <!-- ROW 3 -->
            <div class="cnm-form-group">
                <label class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-x1fd7aa cnm-u-block cnm-u-x4feedf">Anchor Breath</label>
                <select id="riseCardBreathInput" class="cnm-input cnm-u-w-full cnm-u-xe9c6ee cnm-u-x50a0db cnm-u-xbbd2b8 cnm-u-x8ebf6e cnm-u-x76ed9a cnm-u-xeefff2 cnm-u-x9da40e">
                    <option value="4-4-4 Box Breathing" selected>4-4-4 Box Breathing</option>
                    <option value="Deep Physiological Sigh">Deep Physiological Sigh</option>
                    <option value="5-Second Hold Reset">5-Second Hold Reset</option>
                    <option value="Tactical Grounding 5-4-3-2-1">Tactical Grounding 5-4-3-2-1</option>
                </select>
            </div>

            <div class="cnm-form-group">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x4feedf">
                    <label class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-x1fd7aa">Performance Mantra</label>
                    <span id="mantraCharCounter" class="cnm-u-xe9e0e4 cnm-u-x175d91">0/120</span>
                </div>
                <textarea id="riseCardMantraInput" class="cnm-input cnm-u-w-full cnm-u-x6c4e6d cnm-u-xe83667 cnm-u-x87bbc0 cnm-u-x50a0db cnm-u-xbbd2b8 cnm-u-x966836 cnm-u-x76ed9a cnm-u-xeefff2 cnm-u-x9da40e" maxlength="120">One Question At A Time. Stay Calm. Stay Logical. Keep Moving.</textarea>
            </div>

            <!-- ROW 4: RECOVERY PLAN (FULL WIDTH) -->
            <div class="cnm-form-group cnm-u-xd5b433">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x4feedf">
                    <label class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-x1fd7aa">Recovery Plan Sequence</label>
                    <span id="lblRecoverySourceBadge" class="cnm-u-xcdc34a cnm-u-xebf01a cnm-u-x903ce3 cnm-u-x24b0e2 cnm-u-x1b1142 cnm-u-font-bold">Derived</span>
                </div>
                <textarea id="riseCardRecoveryInput" class="cnm-input cnm-u-w-full cnm-u-xa51f7f cnm-u-xe83667 cnm-u-x87bbc0 cnm-u-x50a0db cnm-u-xbbd2b8 cnm-u-x8ebf6e cnm-u-x76ed9a cnm-u-xeefff2 cnm-u-x9da40e">Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.</textarea>
                
                <!-- CUSTOM OVERWRITE OPTION PROMPT (Hidden by default) -->
                <div id="recoveryUpdatePrompt" class="cnm-u-hidden cnm-u-xfae91f cnm-u-x675301 cnm-u-xb08f71 cnm-u-x966836 cnm-u-mt-2 cnm-u-justify-between cnm-u-items-center">
                    <span class="cnm-u-xe9e0e4 cnm-u-x8d8b4c">Update recovery plan for this breathing technique?</span>
                    <div class="cnm-u-flex cnm-u-gap-2">
                        <button type="button" onclick="applyAnchorRecoveryUpdate();" class="cnm-u-x3e057c cnm-u-x0f094d cnm-u-x067d8a cnm-u-x348ff7 cnm-u-x903ce3 cnm-u-xe9e0e4 cnm-u-x6b1af0 cnm-u-x8410c9">Update Plan</button>
                        <button type="button" onclick="dismissAnchorRecoveryPrompt();" class="cnm-u-x78a854 cnm-u-xbbd2b8 cnm-u-x067d8a cnm-u-x348ff7 cnm-u-x903ce3 cnm-u-xe9e0e4 cnm-u-x8410c9">Keep My Plan</button>
                    </div>
                </div>
            </div>

        </div>

        <!-- FORM BOTTOM FOOTER WITH AUTOSAVE INDICATOR -->
        <div class="cnm-u-flex cnm-u-justify-end cnm-u-items-center cnm-u-mt-4 cnm-u-x87dc2b">
            <span class="cnm-u-x7a4594 cnm-u-xd8f0f0 cnm-u-iflex cnm-u-items-center cnm-u-x63af93">
                <span class="cnm-u-xb5950c cnm-u-x327a0c cnm-u-x30e897 cnm-u-x5213f5 cnm-u-ib"></span>
                ✓ All changes auto-saved to draft
            </span>
        </div>

    </div>

    <!-- ═══════════════════════════════════════
         4. DEDICATED CARD PREVIEW SECTION (FRONT & BACK SIDE-BY-SIDE)
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-u-x263cc9 cnm-u-xe67cfd cnm-u-x82d3c8 cnm-u-x41655f cnm-u-x4827bf" id="colPreviewSection">
        
        <div class="cnm-u-text-center cnm-u-x3e43f6">
            <h2 class="cnm-u-x4ef9d2 cnm-u-x6b1af0 cnm-u-xbbd2b8 cnm-u-xa238d6 cnm-u-x5db9ed">
                YOUR RISE CARD
            </h2>
            <p class="cnm-u-xeefff2 cnm-u-xe055ae cnm-u-m-0">
                Preview the card you will carry into your exam.
            </p>
        </div>

        <!-- FRONT + BACK CARDS SIDE BY SIDE -->
        <div class="cnm-u-flex cnm-u-justify-center cnm-u-items-center cnm-u-x3442df cnm-u-flex-wrap cnm-u-x7316ba">

            <!-- FRONT OF CARD CONTAINER (3.5" x 2" Ratio) -->
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-items-center">
                <div class="cnm-u-xe9e0e4 cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-x2ecb57 cnm-u-mb-2 cnm-u-x4342a5">
                    FRONT OF CARD
                </div>
                <div id="pocketCardFrontContainer" class="cnm-pocket-card front cnm-u-x949ee7 cnm-u-xeef7ea cnm-u-xe4d8c2 cnm-u-x7178af cnm-u-xdf3fc7 cnm-u-xf9fa07 cnm-u-xf8d354 cnm-u-x393323 cnm-u-xbbd2b8 cnm-u-xb6c20a cnm-u-x9da40e">
                    
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-xa497bb cnm-u-xa2525a cnm-u-x390758">
                        <span class="cnm-u-xa7b54d cnm-u-x6b1af0 cnm-u-x1d24cb cnm-u-xce8662">CNM STUDENT OS</span>
                        <span class="cnm-u-xe9e0e4 cnm-u-x1b959d cnm-u-x2ecb57 cnm-u-xbbd2b8">— RISE PROTOCOL —</span>
                    </div>

                    <div class="cnm-rise-letters-grid cnm-u-flex cnm-u-flex-col cnm-u-xa6798b">
                        <div class="cnm-letter-row cnm-u-flex cnm-u-items-start cnm-u-xa6798b">
                            <span class="cnm-letter-badge cnm-u-xca63c2 cnm-u-xde3f80 cnm-u-x903ce3 cnm-u-x3e057c cnm-u-x0f094d cnm-u-x1b959d cnm-u-xeefff2 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-xc2bafe">R</span>
                            <div class="cnm-u-x556be5 cnm-u-x0c84f6 cnm-u-x26772f">
                                <strong class="cnm-u-xce8662 cnm-u-x6b1af0">REST:</strong> <span id="previewFrontR">Trust your preparation. Let go of perfection.</span>
                            </div>
                        </div>
                        <div class="cnm-letter-row cnm-u-flex cnm-u-items-start cnm-u-xa6798b">
                            <span class="cnm-letter-badge cnm-u-xca63c2 cnm-u-xde3f80 cnm-u-x903ce3 cnm-u-x3e057c cnm-u-x0f094d cnm-u-x1b959d cnm-u-xeefff2 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-xc2bafe">I</span>
                            <div class="cnm-u-x556be5 cnm-u-x0c84f6 cnm-u-x26772f">
                                <strong class="cnm-u-xce8662 cnm-u-x6b1af0">INTENTION:</strong> <span id="previewFrontI">I will stay calm. I will stay logical. I will keep moving.</span>
                            </div>
                        </div>
                        <div class="cnm-letter-row cnm-u-flex cnm-u-items-start cnm-u-xa6798b">
                            <span class="cnm-letter-badge cnm-u-xca63c2 cnm-u-xde3f80 cnm-u-x903ce3 cnm-u-x3e057c cnm-u-x0f094d cnm-u-x1b959d cnm-u-xeefff2 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-xc2bafe">S</span>
                            <div class="cnm-u-x556be5 cnm-u-x0c84f6 cnm-u-x26772f">
                                <strong class="cnm-u-xce8662 cnm-u-x6b1af0">STRATEGY:</strong> <span id="previewFrontS">Easy questions first. Use TQ protocol. Manage time.</span>
                            </div>
                        </div>
                        <div class="cnm-letter-row cnm-u-flex cnm-u-items-start cnm-u-xa6798b">
                            <span class="cnm-letter-badge cnm-u-xca63c2 cnm-u-xde3f80 cnm-u-x903ce3 cnm-u-x3e057c cnm-u-x0f094d cnm-u-x1b959d cnm-u-xeefff2 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-xc2bafe">E</span>
                            <div class="cnm-u-x556be5 cnm-u-x0c84f6 cnm-u-x26772f">
                                <strong class="cnm-u-xce8662 cnm-u-x6b1af0">EXECUTE:</strong> <span id="previewFrontE">One question at a time. Focus on what I can control.</span>
                            </div>
                        </div>
                    </div>

                    <div class="cnm-u-xb26aec cnm-u-x810e5d cnm-u-xd8852e cnm-u-text-center cnm-u-xcdc34a cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-x5db9ed">
                        "I DON'T RISE TO THE OCCASION. I FOLLOW MY SYSTEM."
                    </div>
                </div>
            </div>

            <!-- BACK OF CARD CONTAINER (3.5" x 2" Ratio) -->
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-items-center">
                <div class="cnm-u-xe9e0e4 cnm-u-x6b1af0 cnm-u-xe055ae cnm-u-x2ecb57 cnm-u-mb-2 cnm-u-x4342a5">
                    BACK OF CARD
                </div>
                <div id="pocketCardBackContainer" class="cnm-pocket-card back cnm-u-x949ee7 cnm-u-xeef7ea cnm-u-xe4d8c2 cnm-u-x7178af cnm-u-xd2e637 cnm-u-xf9fa07 cnm-u-x0af041 cnm-u-x393323 cnm-u-xbbd2b8 cnm-u-xb6c20a cnm-u-x9da40e">
                    
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-xa497bb cnm-u-xab6d56 cnm-u-x2d98ad">
                        <span id="previewCardName" class="cnm-u-x7a4594 cnm-u-x6b1af0 cnm-u-xce8662"><?php echo esc_html($studentNameRaw); ?></span>
                        <span id="previewCardExam" class="cnm-u-xe9e0e4 cnm-u-font-semi cnm-u-xd8f0f0"><?php echo esc_html($targetExam); ?></span>
                    </div>

                    <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                        <div>
                            <span class="cnm-u-x900fb8 cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-x5db9ed cnm-u-block">💬 MY MANTRA</span>
                            <div id="previewCardMantra" class="cnm-u-xe9e0e4 cnm-u-xbbd2b8 cnm-u-font-semi cnm-u-x116212">One Question At A Time. Stay Calm. Stay Logical. Keep Moving.</div>
                        </div>
                        <div>
                            <span class="cnm-u-x900fb8 cnm-u-x6b1af0 cnm-u-xe8f3aa cnm-u-x5db9ed cnm-u-block">⚠️ MY TRIGGER</span>
                            <div id="previewCardTrigger" class="cnm-u-xe9e0e4 cnm-u-xbbd2b8 cnm-u-font-semi">Difficult Questions in Test</div>
                        </div>
                        <div>
                            <span class="cnm-u-x900fb8 cnm-u-x6b1af0 cnm-u-x9952b5 cnm-u-x5db9ed cnm-u-block">🫁 ANCHOR BREATH</span>
                            <div id="previewCardBreath" class="cnm-u-xe9e0e4 cnm-u-xbbd2b8 cnm-u-font-semi">4-4-4 Box Breathing</div>
                        </div>
                        <div>
                            <span class="cnm-u-x900fb8 cnm-u-x6b1af0 cnm-u-x1b1142 cnm-u-x5db9ed cnm-u-block">🔄 RECOVERY PLAN</span>
                            <div id="previewCardRecovery" class="cnm-u-xe9e0e4 cnm-u-xbbd2b8 cnm-u-font-semi cnm-u-x116212">Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.</div>
                        </div>
                    </div>

                    <div class="cnm-u-x54d32d cnm-u-x810e5d cnm-u-x443c60 cnm-u-text-center cnm-u-x900fb8 cnm-u-font-bold cnm-u-xd8f0f0">
                        I TRUST MY PREPARATION. I EXECUTE MY PLAN. I EARN MY RESULT.
                    </div>
                </div>
            </div>

        </div>

        <!-- ═══════════════════════════════════════
             5. CARD ACTIONS (DIRECTLY BELOW CARDS)
        ════════════════════════════════════════ -->
        <div id="colActionsSection" class="cnm-u-xffa089 cnm-u-xce8ec9 cnm-u-text-center">
            
            <!-- ONE PRIMARY ACTION BUTTON -->
            <button type="button" id="btnFinalizeCard" onclick="finalizeCardVersion();" class="cnm-u-w-full cnm-u-xaf3354 cnm-u-x1a1048 cnm-u-x067d8a cnm-u-xbb27b9 cnm-u-x420aab cnm-u-x6b1af0 cnm-u-xf11276 cnm-u-x8410c9 cnm-u-x390758 cnm-u-x113584 cnm-u-x5625f5">
                🚀 Save My RISE Card
            </button>

            <!-- SECONDARY ACTION BUTTONS -->
            <div class="cnm-u-flex cnm-u-xa6798b cnm-u-mb-5">
                <button type="button" onclick="downloadPDFCard();" class="cnm-u-xee3d55 cnm-u-x0881c5 cnm-u-xbbd2b8 cnm-u-x20f19d cnm-u-x801160 cnm-u-x76ed9a cnm-u-xad2a2a cnm-u-font-semi cnm-u-x8410c9">
                    📥 Download PDF
                </button>
                <button type="button" onclick="window.print();" class="cnm-u-xee3d55 cnm-u-x0881c5 cnm-u-xbbd2b8 cnm-u-x20f19d cnm-u-x801160 cnm-u-x76ed9a cnm-u-xad2a2a cnm-u-font-semi cnm-u-x8410c9">
                    🖨️ Print Card
                </button>
                <button type="button" onclick="openShareModal();" class="cnm-u-xee3d55 cnm-u-x0881c5 cnm-u-xbbd2b8 cnm-u-x20f19d cnm-u-x801160 cnm-u-x76ed9a cnm-u-xad2a2a cnm-u-font-semi cnm-u-x8410c9">
                    🔗 Share Link
                </button>
            </div>

            <!-- EXPANDABLE RECOMMENDATION RATIONALE -->
            <div class="cnm-u-mb-4">
                <a href="#" onclick="toggleExplainability(); return false;" class="cnm-u-x7a4594 cnm-u-xce8662 cnm-u-xbc605c cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-u-gap-1">
                    🧠 Why this was recommended <span id="explainIcon">▼</span>
                </a>
                <div id="explainContent" class="cnm-u-hidden cnm-u-x54d32d cnm-u-x7a4594 cnm-u-xcb8d41 cnm-u-xc09af2 cnm-u-x87bbc0 cnm-u-xbb27b9 cnm-u-x76ed9a cnm-u-x82d3c8 cnm-u-x26cef2">
                    <div id="explainTriggerText">Derived from your Panic Trigger Detector assessment.</div>
                    <div id="explainRecoveryText" class="cnm-u-x082f6e">Based on your 5-step Panic Reset Protocol.</div>
                </div>
            </div>

        </div>

    </div>

    <!-- ═══════════════════════════════════════
         6. YOUR RISE CARD HISTORY (PERMANENT SERVER-BACKED SNAPSHOTS)
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-u-x263cc9 cnm-u-xe67cfd cnm-u-x82d3c8 cnm-u-x41655f cnm-u-x0540b6 cnm-u-xbf952b">
        <div class="cnm-u-xa497bb cnm-u-x3ac866 cnm-u-mb-5 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-3">
            <div>
                <h3 class="cnm-u-x35868d cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-xa238d6 cnm-u-x5db9ed">YOUR RISE CARD HISTORY</h3>
                <p class="cnm-u-xeefff2 cnm-u-xe055ae cnm-u-m-0">
                    Persistent history of all your finalized exam-day card snapshots.
                </p>
            </div>
            <span id="riseCardHistoryCountBadge" class="cnm-u-xe9e0e4 cnm-u-x2be79f cnm-u-xf9fa07 cnm-u-x09272e cnm-u-x965037 cnm-u-xce8662 cnm-u-font-bold">
                0 Saved Cards
            </span>
        </div>

        <div id="riseCardHistoryContainer" class="cnm-u-xaa6c3d cnm-u-xdb6e0e cnm-u-xb41964 cnm-u-x9d37a2">
            <div id="riseCardHistoryGrid" class="cnm-u-grid cnm-u-x2c0dfe cnm-u-gap-4">
                <div class="cnm-u-x90e9d2 cnm-u-text-center cnm-u-x0acd09 cnm-u-x175d91 cnm-u-xeefff2">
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
        <div class="cnm-pocket-card front cnm-u-x9de4d9 cnm-u-x872b66 cnm-u-x3e542b cnm-u-x0d755c">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x6284fa cnm-u-xab6d56 cnm-u-x2d98ad">
                <span class="cnm-u-xcdc34a cnm-u-x6b1af0 cnm-u-x0d755c">CNM STUDENT OS</span>
                <span class="cnm-u-xe9e0e4 cnm-u-x1b959d cnm-u-x0d755c">— RISE PROTOCOL —</span>
            </div>
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-u-xe9e0e4 cnm-u-x0d755c">
                <div><strong class="cnm-u-x0d755c">R — REST:</strong> <span id="printFrontR">Trust your preparation. Let go of perfection.</span></div>
                <div><strong class="cnm-u-x0d755c">I — INTENTION:</strong> <span id="printFrontI">I will stay calm. I will stay logical. I will keep moving.</span></div>
                <div><strong class="cnm-u-x0d755c">S — STRATEGY:</strong> <span id="printFrontS">Easy questions first. Use TQ protocol. Manage time.</span></div>
                <div><strong class="cnm-u-x0d755c">E — EXECUTE:</strong> <span id="printFrontE">One question at a time. Focus on what I can control.</span></div>
            </div>
            <div class="cnm-u-mt-3 cnm-u-xadcd5c cnm-u-x443c60 cnm-u-text-center cnm-u-xa7b54d cnm-u-x6b1af0 cnm-u-x0d755c">
                "I DON'T RISE TO THE OCCASION. I FOLLOW MY SYSTEM."
            </div>
        </div>
    </div>

    <div class="cnm-print-card-box cnm-u-mt-5">
        <div class="cnm-print-card-header">RISE CARD — BACK OPERATING SYSTEM</div>
        <div class="cnm-pocket-card back cnm-u-x9de4d9 cnm-u-x872b66 cnm-u-x3e542b cnm-u-x0d755c">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x6284fa cnm-u-xab6d56 cnm-u-x2d98ad">
                <span id="printCardName" class="cnm-u-x7a4594 cnm-u-x6b1af0 cnm-u-x0d755c"><?php echo esc_html($studentNameRaw); ?></span>
                <span id="printCardExam" class="cnm-u-xe9e0e4 cnm-u-font-semi cnm-u-x0d755c"><?php echo esc_html($targetExam); ?></span>
            </div>
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-x63af93 cnm-u-x05998e cnm-u-x0d755c">
                <div><strong class="cnm-u-x0d755c">MY MANTRA:</strong> <span id="printCardMantra">One Question At A Time. Stay Calm. Stay Logical. Keep Moving.</span></div>
                <div><strong class="cnm-u-x0d755c">MY TRIGGER:</strong> <span id="printCardTrigger">Difficult Questions in Test</span></div>
                <div><strong class="cnm-u-x0d755c">MY ANCHOR BREATH:</strong> <span id="printCardBreath">4-4-4 Box Breathing</span></div>
                <div><strong class="cnm-u-x0d755c">MY RECOVERY PLAN:</strong> <span id="printCardRecovery">Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.</span></div>
            </div>
            <div class="cnm-u-x54d32d cnm-u-xadcd5c cnm-u-x443c60 cnm-u-text-center cnm-u-x900fb8 cnm-u-x6b1af0 cnm-u-x0d755c">
                I TRUST MY PREPARATION. I EXECUTE MY PLAN. I EARN MY RESULT.
            </div>
        </div>
    </div>
</div>

<!-- SHARE MODAL -->
<div id="riseCardShareModal" class="cnm-u-hidden cnm-u-x8c08ae cnm-u-x6ff034 cnm-u-x818d7f cnm-u-w-full cnm-u-x5e11b4 cnm-u-x7e211f cnm-u-x865a05 cnm-u-justify-center cnm-u-items-center">
    <div class="cnm-u-xb3d20e cnm-u-x3ab049 cnm-u-xf9fa07 cnm-u-x0acd09 cnm-u-x1f985d cnm-u-x950cc1 cnm-u-xbbd2b8">
        <h3 class="cnm-u-xee3d77 cnm-u-xb87efa cnm-u-xce8662">🔗 Share RISE Card</h3>
        <p class="cnm-u-x7a4594 cnm-u-xe055ae cnm-u-mb-4">
            This sanitized link allows viewing only your card design (Front & Back). Private telemetry and scores are strictly hidden.
        </p>
        <input type="text" id="shareCardUrlInput" readonly class="cnm-u-w-full cnm-u-xb2255a cnm-u-x20f19d cnm-u-xbbd2b8 cnm-u-x966836 cnm-u-xb08f71 cnm-u-x7a4594 cnm-u-mb-4">
        <div class="cnm-u-flex cnm-u-justify-end cnm-u-xa6798b">
            <button type="button" class="cnm-btn-sm cnm-u-x78a854 cnm-u-xbbd2b8 cnm-u-x067d8a cnm-u-x4d580a cnm-u-xb08f71 cnm-u-x8410c9" onclick="closeShareModal();">Close</button>
            <button type="button" class="cnm-btn-sm btn-gold cnm-u-x3e057c cnm-u-x0f094d cnm-u-x067d8a cnm-u-x4d580a cnm-u-xb08f71 cnm-u-x6b1af0 cnm-u-x8410c9" onclick="copyShareUrl();">Copy Link</button>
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
                <div class="cnm-u-x90e9d2 cnm-u-text-center cnm-u-x0acd09 cnm-u-x175d91 cnm-u-xeefff2">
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
                <div class="cnm-history-card-item cnm-u-xee57c9 cnm-u-x675301 cnm-u-x420aab cnm-u-x72286c cnm-u-flex cnm-u-flex-col cnm-u-justify-between cnm-u-x5625f5 cnm-u-x2f6205">
                    <div>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2 cnm-u-xad0718 cnm-u-xa2525a">
                            <span class="cnm-u-x7a4594 cnm-u-x6b1af0 cnm-u-xce8662">RISE CARD • ${versionLabel}</span>
                            <span class="cnm-u-xe9e0e4 cnm-u-x175d91">${dateStr}</span>
                        </div>
                        <div class="cnm-u-xeefff2 cnm-u-font-bold cnm-u-xbbd2b8 cnm-u-mb-1">${exam}</div>
                        ${target ? `<div class="cnm-u-xe9e0e4 cnm-u-xe055ae cnm-u-mb-2">Target: ${target}</div>` : ''}
                        <div class="cnm-u-xe9e0e4 cnm-u-x1fd7aa cnm-u-mb-1">
                            <strong class="cnm-u-xe8f3aa">Trigger:</strong> ${trigger}
                        </div>
                        <div class="cnm-u-xe9e0e4 cnm-u-x1fd7aa">
                            <strong class="cnm-u-x9952b5">Anchor:</strong> ${breath}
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
